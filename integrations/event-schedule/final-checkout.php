<?php
declare(strict_types=1);

use App\Models\Role;
use App\Models\Sale;
use App\Services\SaleSettlementService;
use App\Utils\UrlUtils;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Stripe\Checkout\Session;
use Stripe\Exception\InvalidRequestException;
use Stripe\PaymentIntent;
use Stripe\StripeClient;

const FINAL_CHECKOUT_TABLE = 'hot_rocks_checkouts';

function finalCheckoutLock(string $attempt)
{
    return Cache::store('database')->lock('hot-rocks-final-checkout:'.$attempt, 180);
}

function finalCheckoutRecord(string $attempt): ?object
{
    $record = DB::table(FINAL_CHECKOUT_TABLE)->where('attempt', $attempt)->first();
    if ($record) {
        $visit = json_decode($record->visit, true, flags: JSON_THROW_ON_ERROR);
        if (($visit['live'] ?? false) !== (liveSettings() !== null)) {
            throw new RuntimeException('Checkout belongs to a different payment environment');
        }
    }
    return $record;
}

function verifyFinalSession(Session $session, object $record): void
{
    $visit = json_decode($record->visit, true, flags: JSON_THROW_ON_ERROR);
    if ($session->livemode !== (liveSettings() !== null) || $session->currency !== 'gbp' || $session->amount_total !== $visit['amount']
        || ($session->metadata->hot_rocks_attempt ?? null) !== $record->attempt
        || ($session->metadata->hot_rocks_sale ?? null) !== UrlUtils::encodeId($record->sale_id)
        || ($record->session_id && $record->session_id !== $session->id)) {
        throw new RuntimeException('Unexpected final checkout session');
    }
}

function reserveFinalCheckout(array $booking, int $guests, string $slot, string $name, string $email, string $attempt, int $expectedAmount, string $fingerprint, string $promo): ?object
{
    return DB::transaction(static function () use ($booking, $guests, $slot, $name, $email, $attempt, $expectedAmount, $fingerprint, $promo) {
        $forest = $booking['kind'] === 'appointment';
        // All tickets for the shared sauna serialize on the same row. The stock snapshot is read after locking.
        Role::query()->where('subdomain', $forest ? FOREST_SCHEDULE : SHARED_SCHEDULE)
            ->where('is_deleted', false)->lockForUpdate()->firstOrFail();
        if (!$forest && function_exists('datedInventoryEnabled')
            && (bool) ($booking['dated'] ?? false) !== datedInventoryEnabled(fresh: true)) {
            return null;
        }
        $sale = reservePreviewSale($booking, $guests, $slot, $name, $email, $attempt);
        if (!$sale) {
            return null;
        }
        $event = $sale->event;
        $amount = (int) round((float) $sale->payment_amount * 100);
        if ($sale->status !== 'unpaid' || $amount <= 0 || strtoupper($event->ticket_currency_code) !== 'GBP') {
            throw new RuntimeException('Final checkout must use an unpaid GBP sale');
        }
        $pricing = $promo === '' ? ['amount' => $amount, 'discount' => 0] : applyFinalPromo($sale, $promo, $amount, $guests);
        $amount = $pricing['amount'];
        if ($amount !== $expectedAmount) {
            throw new PreviewPriceChanged($amount, $pricing['discount']);
        }
        $date = $sale->event_date;
        $start = $event->getStartDateTime($date, true, BOOKING_TIMEZONE);
        $created = time();
        $deadline = isset($booking['notice'])
            ? $start->getTimestamp() - $booking['notice'] * 60
            : finalBookingDeadline($start->getTimestamp(), $forest);
        $end = min($deadline, $created + 15 * 60);
        if ($end <= $created) {
            throw new FinalCheckoutClosed();
        }
        $sale->payment_method = 'stripe';
        $sale->save();

        DB::table(FINAL_CHECKOUT_TABLE)->insert([
            'attempt' => $attempt,
            'sale_id' => $sale->id,
            'fingerprint' => $fingerprint,
            'created_at' => $created,
            'expires_at' => $end,
            'visit' => json_encode([
                'live' => liveSettings() !== null,
                'service' => $booking['service'], 'slot' => $slot, 'date' => $date,
                'time' => $start->format('H:i'), 'guests' => $guests, 'amount' => $amount,
            ], JSON_THROW_ON_ERROR),
        ]);

        return finalCheckoutRecord($attempt);
    });
}

final class FinalCheckoutClosed extends RuntimeException {}

function startFinalCheckout(array $booking, int $guests, string $slot, string $name, string $email, string $attempt, int $expectedAmount, string $origin, string $promo = ''): array
{
    requireSalesReady();
    $stripe = previewStripe();
    $parameters = [$booking['service'], $guests, $slot, $name, $email, $expectedAmount];
    if ($promo !== '') {
        $parameters[] = strtolower($promo);
    }
    $fingerprint = hash('sha256', json_encode($parameters, JSON_THROW_ON_ERROR));

    return finalCheckoutLock($attempt)->block(5, static function () use ($stripe, $booking, $guests, $slot, $name, $email, $attempt, $expectedAmount, $origin, $fingerprint, $promo) {
        try {
            $record = finalCheckoutRecord($attempt) ?? reserveFinalCheckout($booking, $guests, $slot, $name, $email, $attempt, $expectedAmount, $fingerprint, $promo);
        } catch (PreviewPriceChanged $error) {
            return [409, ['amount' => $error->amount, 'discount' => $error->discount]];
        } catch (FinalCheckoutClosed) {
            return [409, ['checkoutExpired' => true]];
        }
        if (!$record) {
            return [409, []];
        }
        if (!hash_equals($record->fingerprint, $fingerprint)) {
            return [422, []];
        }
        if ($expectedAmount === 0) {
            if (!$record->finished) {
                settleFinalFreeCheckout($record, Sale::query()->findOrFail($record->sale_id));
            }
            return [200, ['checkStatus' => true]];
        }
        if ($record->finished || $record->cancel_requested || $record->expires_at <= time()) {
            return [200, ['checkStatus' => true]];
        }

        if ($record->session_id) {
            $session = $stripe->checkout->sessions->retrieve($record->session_id);
        } else {
            $return = $origin.'/book/?booking='.$attempt.'&checkout=';
            $session = $stripe->checkout->sessions->create([
                'mode' => 'payment',
                'payment_method_types' => ['card'],
                'adaptive_pricing' => ['enabled' => false],
                'customer_email' => $email,
                // Stripe requires at least 30 minutes at creation. Reconciliation explicitly closes sooner when needed.
                'expires_at' => $record->created_at + CHECKOUT_WINDOW_MINUTES * 60,
                'success_url' => $return.'return',
                'cancel_url' => $return.'cancel',
                'metadata' => ['hot_rocks_attempt' => $attempt, 'hot_rocks_sale' => UrlUtils::encodeId($record->sale_id)],
                'payment_intent_data' => ['capture_method' => 'manual', 'metadata' => ['hot_rocks_attempt' => $attempt]]
                    + (liveSettings() !== null ? ['receipt_email' => $email] : []),
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'gbp',
                        'unit_amount' => $expectedAmount,
                        'product_data' => ['name' => $booking['label'].(liveSettings() === null ? ' (test booking)' : '')],
                    ],
                    'quantity' => 1,
                ]],
            ], ['idempotency_key' => 'hot-rocks-final-'.$attempt]);
            verifyFinalSession($session, $record);
            DB::table(FINAL_CHECKOUT_TABLE)->where('attempt', $attempt)->update(['session_id' => $session->id]);
        }
        verifyFinalSession($session, $record);

        return $session->status === 'open' && $session->url && $record->expires_at > time()
            ? [201, ['checkoutUrl' => $session->url]]
            : [200, ['checkStatus' => true]];
    });
}

function finishFinalCheckout(object $record, Sale $sale, string $status): void
{
    DB::transaction(static function () use ($record, $sale, $status): void {
        $sale = Sale::query()->lockForUpdate()->findOrFail($sale->id);
        if ($status !== 'paid' && $sale->status === 'unpaid') {
            $sale->status = $status;
            $sale->save();
        }
        DB::table(FINAL_CHECKOUT_TABLE)->where('attempt', $record->attempt)->update(['finished' => true]);
    });
}

function isFinalFreeCheckout(Sale $sale): bool
{
    if (!is_numeric($sale->payment_amount) || (float) $sale->payment_amount !== 0.0) {
        return false;
    }
    return $sale->promo_code_id || ((float) $sale->discount_amount > 0
        && DB::table('hot_rocks_redemptions')->where('sale_id', $sale->id)->exists());
}

function settleFinalFreeCheckout(object $record, Sale $sale): void
{
    if (!isFinalFreeCheckout($sale)) {
        throw new RuntimeException('Unexpected free booking');
    }
    $settled = app(SaleSettlementService::class)->settle($sale, null, 0.0, 'hot_rocks_promo', onlyWhenUnpaid: true);
    if (!in_array($settled, ['paid', 'already_paid'], true)) {
        throw new RuntimeException('Free booking needs reconciliation: '.$settled);
    }
    finishFinalCheckout($record, $sale, 'paid');
}

function reconcileFinalSession(StripeClient $stripe, object $record, Sale $sale, ?int $completedAt): void
{
    $shouldClose = $record->cancel_requested || time() >= $record->expires_at;
    $closedStatus = $record->cancel_requested ? 'cancelled' : 'expired';
    if (!$record->session_id) {
        // A timed-out Stripe create may have succeeded. Hold stock until any such session has expired.
        if ($shouldClose && time() > $record->created_at + CHECKOUT_WINDOW_MINUTES * 60) {
            finishFinalCheckout($record, $sale, $closedStatus);
        }
        return;
    }

    $sessions = $stripe->checkout->sessions;
    $session = $sessions->retrieve($record->session_id, ['expand' => ['payment_intent']]);
    verifyFinalSession($session, $record);
    if ($session->status === 'open' && $shouldClose) {
        try {
            $sessions->expire($session->id);
        } catch (InvalidRequestException) {
            // The customer may have completed authorization while expiry was sent.
        }
        $session = $sessions->retrieve($record->session_id, ['expand' => ['payment_intent']]);
        verifyFinalSession($session, $record);
    }
    if ($session->status === 'expired') {
        finishFinalCheckout($record, $sale, $closedStatus);
        return;
    }
    $intent = $session->payment_intent;
    if ($session->status !== 'complete' || !$intent instanceof PaymentIntent) {
        return;
    }
    $visit = json_decode($record->visit, true, flags: JSON_THROW_ON_ERROR);
    if ($intent->livemode !== (liveSettings() !== null) || $intent->currency !== 'gbp' || $intent->amount !== $visit['amount'] || $intent->capture_method !== 'manual') {
        throw new RuntimeException('Unexpected final payment authorization');
    }
    if ($intent->status === 'requires_capture' && !$record->cancel_requested && ($completedAt ?? time()) < $record->expires_at) {
        $intent = $stripe->paymentIntents->capture($intent->id, [], ['idempotency_key' => 'hot-rocks-final-capture-'.$record->attempt]);
    }
    if ($intent->status === 'succeeded') {
        if ($intent->amount_received !== $visit['amount']) {
            throw new RuntimeException('Final checkout captured an incorrect amount');
        }
        $settled = app(SaleSettlementService::class)->settle($sale, $intent->id, $intent->amount_received / 100, 'hot_rocks_preview', onlyWhenUnpaid: true);
        if (!in_array($settled, ['paid', 'already_paid'], true)) {
            throw new RuntimeException('Captured payment needs reconciliation: '.$settled);
        }
        finishFinalCheckout($record, $sale, 'paid');
        return;
    }
    // Let a signed completion timestamp arrive before canceling an authorization at the cutoff.
    if ($intent->status === 'requires_capture' && ($record->cancel_requested || ($shouldClose && ($completedAt !== null || time() >= $record->expires_at + 120)))) {
        $intent = $stripe->paymentIntents->cancel($intent->id, [], ['idempotency_key' => 'hot-rocks-final-release-'.$record->attempt]);
    }
    if ($intent->status === 'canceled') {
        finishFinalCheckout($record, $sale, $closedStatus);
    }
}

function finalPaymentStatus(string $attempt, bool $cancel = false, ?Session $notice = null, ?int $completedAt = null): array
{
    return finalCheckoutLock($attempt)->block(5, static function () use ($attempt, $cancel, $notice, $completedAt) {
        $record = finalCheckoutRecord($attempt);
        if (!$record) {
            return [404, []];
        }
        $sale = Sale::query()->findOrFail($record->sale_id);
        if (!$record->finished) {
            if ($notice) {
                verifyFinalSession($notice, $record);
                if (!$record->session_id) {
                    DB::table(FINAL_CHECKOUT_TABLE)->where('attempt', $attempt)->update(['session_id' => $notice->id]);
                    $record->session_id = $notice->id;
                }
            }
            if ($cancel && !$record->cancel_requested) {
                DB::table(FINAL_CHECKOUT_TABLE)->where('attempt', $attempt)->update(['cancel_requested' => true]);
                $record->cancel_requested = true;
            }
            if (isFinalFreeCheckout($sale)) {
                settleFinalFreeCheckout($record, $sale);
            } else {
                reconcileFinalSession(previewStripe(), $record, $sale, $completedAt);
            }
            $sale->refresh();
        }
        $status = match ($sale->status) {
            'paid' => isFinalFreeCheckout($sale) || str_starts_with((string) $sale->transaction_reference, 'pi_') ? 'paid' : 'review',
            'unpaid' => 'pending',
            'cancelled', 'expired', 'refunded' => $sale->status,
            default => 'review',
        };

        $visit = json_decode($record->visit, true, flags: JSON_THROW_ON_ERROR);
        if (isset($visit['refund'])) {
            $status = $visit['refund']['state'] === 'full' ? 'refunded' : 'review';
        }
        unset($visit['ownerHistory'], $visit['refundRequested'], $visit['retainVoucher']);
        return [200, ['status' => $status, 'reference' => UrlUtils::encodeId($sale->id), 'visit' => $visit]];
    });
}

// Rebuild from Stripe on every notification, including duplicates and late failures.
// The booking remains allocated until separately cancelled by the operator.
function finalRefundSummary(iterable $refunds, string $intent, int $total): array
{
    $paidBack = 0;
    $pending = 0;
    $failed = 0;
    $seen = [];
    foreach ($refunds as $refund) {
        if ($refund->payment_intent !== $intent || $refund->currency !== 'gbp'
            || !is_int($refund->amount) || $refund->amount <= 0 || !$refund->id) {
            throw new RuntimeException('Unexpected Stripe refund');
        }
        if (isset($seen[$refund->id])) {
            continue;
        }
        $seen[$refund->id] = true;
        match ($refund->status) {
            'succeeded' => $paidBack += $refund->amount,
            'pending', 'requires_action' => $pending += $refund->amount,
            'failed', 'canceled' => $failed += $refund->amount,
            default => throw new RuntimeException('Unknown refund status'),
        };
    }
    if (!$seen || $paidBack + $pending > $total) {
        throw new RuntimeException('Inconsistent Stripe refunds');
    }
    $state = match (true) {
        $paidBack === $total => 'full',
        $pending > 0 => 'pending',
        $failed > 0 => 'failed',
        default => 'partial',
    };
    return compact('state', 'paidBack', 'pending', 'failed');
}

function syncFinalRefund(mixed $intent, mixed $hint): void
{
    if (!is_string($intent) || !str_starts_with($intent, 'pi_')) {
        return;
    }
    $attempt = DB::table(FINAL_CHECKOUT_TABLE.' as c')->join('sales as s', 's.id', '=', 'c.sale_id')
        ->where('s.transaction_reference', $intent)->value('c.attempt');
    if (!$attempt) {
        // A charge notice may race the local settlement. Ask Stripe to retry that notice.
        if (validBookingAttempt($hint) && ($record = finalCheckoutRecord($hint)) && !$record->finished) {
            throw new RuntimeException('Settlement pending');
        }
        return;
    }
    finalCheckoutLock($attempt)->block(5, static function () use ($attempt, $intent): void {
        $record = finalCheckoutRecord($attempt);
        $sale = Sale::query()->findOrFail($record->sale_id);
        if (!$record->finished || $sale->transaction_reference !== $intent) {
            throw new RuntimeException('Refund requires settled checkout');
        }
        $visit = json_decode($record->visit, true, flags: JSON_THROW_ON_ERROR);
        $refunds = previewStripe()->refunds->all(['payment_intent' => $intent, 'limit' => 100]);
        $visit['refund'] = finalRefundSummary($refunds->autoPagingIterator(), $intent, $visit['amount']);
        DB::table(FINAL_CHECKOUT_TABLE)->where('attempt', $attempt)
            ->update(['visit' => json_encode($visit, JSON_THROW_ON_ERROR)]);
    });
}
