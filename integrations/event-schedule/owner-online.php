<?php
declare(strict_types=1);

use App\Models\Sale;
use App\Utils\UrlUtils;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

function ownerRequire(bool $valid, string $reason = 'Booking changed. Reload and check the booking before continuing.'): void
{
    if (!$valid) {
        throw ValidationException::withMessages(['order' => $reason]);
    }
}

function ownerFreeWindow(int $start, int $now): bool
{
    return $start - $now >= 86400;
}

function ownerOrders(array $days): array
{
    $ids = collect($days)->flatten(1)->map(fn ($pair) => $pair[0]->id);
    $orders = DB::table('hot_rocks_checkouts as c')->join('sales as s', 's.id', '=', 'c.sale_id')
        ->whereIn('s.event_id', $ids)->where('c.finished', true)->whereIn('s.status', ['paid','cancelled','refunded'])
        ->get(['s.id','s.event_id','s.name','s.email','s.status','s.discount_amount','c.visit'])
        ->each(function ($row) {
            $row->visit = json_decode($row->visit, true, flags: JSON_THROW_ON_ERROR);
        })->filter(fn ($row) => ($row->visit['live'] ?? false) === (liveSettings() !== null));
    $targets = [];
    if ($orders->isNotEmpty()) {
        $services = $orders->pluck('visit.service')->unique();
        foreach (datedEntries()->whereIn('hr.service', $services)->where('events.starts_at', '>', now()->utc())
            ->orderBy('events.starts_at')->get() as $target) {
            $targets[$target->dated_service][] = $target;
        }
    }
    return ['online' => $orders->groupBy('event_id'), 'targets' => $targets];
}

function moveOnlineOrder(Sale $sale, object $source, array &$visit, int $targetId): void
{
    $service = $source->dated_service;
    $type = datedBookingSource($service);
    $target = datedEntries($service)->where('events.id', $targetId)->first();
    ownerRequire($type && $target && $targetId !== (int) $source->id, 'Choose another open start for the same service.');
    $ticket = $target->tickets->sole();
    $line = $sale->saleTickets()->lockForUpdate()->sole();
    $day = datedEventDay($target);
    $start = $target->getStartDateTime(null, true, BOOKING_TIMEZONE);
    $today = CarbonImmutable::today(BOOKING_TIMEZONE);
    $guests = $visit['guests'];
    $quantity = finalTicketsPerOrder($type, $guests);
    $remaining = datedSlotRemaining($target, $day, null, $target->dated_shared ? datedSharedOccupancy($day) : []);
    ownerRequire($day->lt(min($today->addMonthsNoOverflow(4), $today->addDays(datedCatalog()['days'])))
        && $start->getTimestamp() > time() + 60 * $type['notice']
        && $guests >= $type['min'] && $guests <= $type['max']
        && $guests % $type['peoplePerTicket'] === 0 && (int) $target->dated_people === $type['peoplePerTicket']
        && (bool) $target->dated_fixed === $type['fixedGroup'] && $target->dated_resource === $type['resource']
        && $target->dated_mode === $type['capacityMode'] && $source->durationInMinutes() === $target->durationInMinutes()
        && $remaining >= $quantity * $type['peoplePerTicket']
        && (!$ticket->max_per_order || $quantity <= $ticket->max_per_order)
        && (int) $line->ticket_id === (int) $source->tickets->sole()->id && (int) $line->quantity === $quantity
        && strtoupper($target->ticket_currency_code) === 'GBP'
        && (int) round($ticket->lineSubtotalAfterVolumeDiscount($quantity) * 100) === $visit['amount'] + (int) round($sale->discount_amount * 100),
        'Check availability, group size, price and booking deadline. No changes were made.');
    $rule = DB::table('hot_rocks_redemptions as r')->join('hot_rocks_codes as c','c.code','=','r.code')
        ->where('r.sale_id',$sale->id)->first();
    $date = $day->toDateString();
    ownerRequire(!$sale->promo_code_id && (!$rule || (!$rule->event_id && (!$rule->starts_on || $date >= $rule->starts_on)
        && (!$rule->ends_on || $date <= $rule->ends_on))), 'The original discount is restricted to another date.');
    $original = $source->tickets->sole();
    ownerRequire($original->soldCountFor($sale->event_date) >= $quantity, 'Check the original ticket count.');
    $original->updateSold($sale->event_date, -$quantity);
    $ticket->updateSold($date, $quantity);
    DB::table($line->getTable())->where('id', $line->id)->update(['ticket_id' => $ticket->id]);
    DB::table('sales')->where('id', $sale->id)->update(['event_id' => $targetId, 'event_date' => $date]);
    $visit['slot'] = UrlUtils::encodeId($targetId).':'.$date;
    $visit['date'] = $date;
    $visit['time'] = $start->format('H:i');
}

// A retry always checks Stripe first. Never send another refund after an ambiguous response.
function ownerStripeRefund(object $stripe, string $intent, int $amount, bool $live, bool $create): array
{
    $payment = $stripe->paymentIntents->retrieve($intent);
    ownerRequire($payment->id === $intent && $payment->livemode === $live && $payment->currency === 'gbp'
        && $payment->status === 'succeeded' && $payment->amount_received === $amount, 'Check the original payment in Stripe.');
    $list = $stripe->refunds->all(['payment_intent' => $intent,'limit' => 100]);
    if ($list->data) {
        return finalRefundSummary($list->autoPagingIterator(), $intent, $amount);
    }
    ownerRequire($create, 'No refund found yet. Check Stripe before making any further changes.');
    $refund = $stripe->refunds->create(['payment_intent' => $intent,'amount' => $amount],
        ['idempotency_key' => 'schedule-full-'.$intent]);
    return finalRefundSummary([$refund], $intent, $amount);
}

function ownerOnlineAction(Request $request): string
{
    $input = $request->validate([
        'order'=>['required','integer'], 'event'=>['required','integer'], 'confirm'=>['accepted'],
        'operation'=>['required','in:move,refund,keep,check'], 'target'=>['required_if:operation,move','nullable','integer'],
        'version'=>['required','integer'], 'amount'=>['required','integer','min:0'],
    ]);
    $attempt = DB::table(FINAL_CHECKOUT_TABLE)->where('sale_id',$input['order'])->value('attempt');
    ownerRequire(is_string($attempt));
    return finalCheckoutLock($attempt)->block(5, static function () use ($attempt, $input, $request) {
        $operation = $input['operation'];
        $actor = $request->user()->getAuthIdentifier();
        $change = static function (?array $summary = null) use ($attempt, $input, $operation, $actor) {
            lockDatedSchedule();
            $record = DB::table(FINAL_CHECKOUT_TABLE)->where('attempt',$attempt)->lockForUpdate()->first();
            $sale = Sale::query()->lockForUpdate()->findOrFail($record->sale_id);
            $visit = json_decode($record->visit,true,flags:JSON_THROW_ON_ERROR);
            $history = $visit['ownerHistory'] ?? [];
            $pending = !empty($visit['refundRequested']);
            $event = datedEntries(includeClosed:true)->where('events.id',$sale->event_id)->firstOrFail();
            $start = $event->getStartDateTime(null,true,BOOKING_TIMEZONE)->getTimestamp();
            $amount = $visit['amount'];
            ownerRequire($record->finished && $sale->status === 'paid' && (int)$sale->event_id === (int)$input['event']
                && $visit['live'] === (liveSettings() !== null) && $visit['service'] === $event->dated_service
                && $amount === (int)$input['amount'] && $amount === (int)round($sale->payment_amount * 100)
                && count($history) === (int)$input['version'] + ($summary && $operation === 'refund' ? 1 : 0));
            $save = static function () use (&$visit,$attempt) {
                DB::table(FINAL_CHECKOUT_TABLE)->where('attempt',$attempt)->update(['visit'=>json_encode($visit,JSON_THROW_ON_ERROR)]);
            };
            $entry = ['by'=>$actor,'at'=>gmdate('c'),'from'=>$visit['slot'],'action'=>$operation];
            if (!$summary) {
                ownerRequire($operation === 'check' ? ($pending || isset($visit['refund'])) : (!$pending && !isset($visit['refund'])));
                if ($operation !== 'check') {
                    ownerRequire($start > time() && ownerFreeWindow($start,time()) === ($operation !== 'keep'),
                        'Check the 24-hour cancellation deadline. Late requests require an owner decision.');
                }
                if (($operation === 'refund' || $operation === 'check') && $amount > 0) {
                    $intent = (string)$sale->transaction_reference;
                    ownerRequire(str_starts_with($intent,'pi_'));
                    if ($operation === 'refund') {
                        $visit['refundRequested'] = true;
                        $visit['ownerHistory'][] = $entry;
                        $save();
                    }
                    return [$intent,$amount];
                }
            }
            if ($summary) {
                $visit['refund'] = $summary;
                if ($summary['state'] !== 'full') {
                    $save();
                    return 'Refund not complete. Places remain reserved. Check Stripe and refresh the refund status.';
                }
                unset($visit['refundRequested']);
                $entry['action'] = 'refunded';
            }
            if ($operation === 'move') {
                moveOnlineOrder($sale,$event,$visit,(int)$input['target']);
                $entry['to'] = $visit['slot'];
                $message = 'Booking moved. Check the new start in the calendar.';
            } else {
                $visit['retainVoucher'] = $operation === 'keep';
                // The native Sale observer releases inventory. Do not decrement it twice.
                $sale->status = $summary ? 'refunded' : 'cancelled';
                $sale->saveOrFail();
                $message = 'Booking cancelled. Places released.';
            }
            $visit['ownerHistory'][] = $entry;
            $save();
            return $message;
        };
        $result = DB::transaction(fn () => $change());
        if (is_string($result)) {
            return $result;
        }
        try {
            $live = liveSettings();
            $stripe = $live ? new Stripe\StripeClient($live['secret']) : previewStripe();
            $summary = ownerStripeRefund($stripe,$result[0],$result[1],$live !== null,$operation === 'refund');
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['order'=>'Refund not verified. Places remain reserved. Check Stripe and refresh the refund status.']);
        }
        return DB::transaction(fn () => $change($summary));
    });
}
