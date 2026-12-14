<?php
declare(strict_types=1);

use App\Models\Event;
use App\Models\PromoCode;
use App\Models\Sale;
use App\Models\SaleTicket;
use Illuminate\Support\Facades\DB;

final class FinalPromoUnavailable extends RuntimeException {}

function finalPromoCode(Event $event, string $code, bool $reserve = false): PromoCode
{
    $query = $event->promoCodes()->whereRaw('LOWER(code) = ?', [strtolower($code)]);
    $promo = ($reserve ? $query->lockForUpdate() : $query)->first();
    if (!$promo && $event->dated_legacy_event_id) {
        $source = Event::query()->with('tickets')->findOrFail($event->dated_legacy_event_id);
        $sourceQuery = $source->promoCodes()->whereRaw('LOWER(code) = ?', [strtolower($code)]);
        $promo = ($reserve ? $sourceQuery->lockForUpdate() : $sourceQuery)->first();
    }
    if ($promo) {
        if ($promo->isValid()) {
            return $promo;
        }
    }

    throw new FinalPromoUnavailable('This promo code is unavailable for the selected session.');
}

function finalDiscountedTotal(int $subtotal, int $discount): array
{
    if ($discount <= 0) {
        throw new FinalPromoUnavailable('This promo code does not apply to the selected tickets.');
    }
    $total = max(0, $subtotal - $discount);
    // Stripe's GBP minimum for a positive charge is 30 pence.
    if ($total > 0 && $total < 30) {
        throw new FinalPromoUnavailable('This promo code leaves less than Stripe’s minimum payment. Use another code or clear it.');
    }

    return ['amount' => $total, 'discount' => $subtotal - $total];
}

function finalPromoDiscount(PromoCode $promo, Event $event, iterable $lines): int
{
    if ((int) $promo->event_id !== (int) $event->id && !empty($promo->ticket_ids)) {
        $sourceTicket = $promo->event->tickets()->sole();
        if (!$promo->appliesToTicket($sourceTicket->id)) {
            return 0;
        }
        $promo = clone $promo;
        $promo->ticket_ids = [$event->tickets->sole()->id];
    }

    return (int) round($promo->calculateDiscount($lines) * 100);
}

function finalPromoQuote(Event $event, array|string $booking, int $guests, string $code): array
{
    $ticket = $event->tickets->first();
    $quantity = finalTicketsPerOrder($booking, $guests);
    $line = new SaleTicket(['ticket_id' => $ticket->id, 'quantity' => $quantity]);
    $line->setRelation('ticket', $ticket->setRelation('event', $event));
    $subtotal = (int) round($ticket->lineSubtotalAfterVolumeDiscount($quantity) * 100);
    $ownerPrice = ownerDiscount($event, $code, $subtotal);
    if ($ownerPrice) {
        return $ownerPrice;
    }
    $discount = finalPromoDiscount(finalPromoCode($event, $code), $event, [$line]);

    return finalDiscountedTotal($subtotal, $discount);
}

function applyFinalPromo(Sale $sale, string $code, int $subtotal): array
{
    $event = $sale->event;
    if (function_exists('datedInventoryEnabled') && datedInventoryEnabled()) {
        $event->dated_legacy_event_id = DB::table(DATED_SESSIONS)->where('event_id', $event->id)->value('legacy_event_id');
    }
    $ownerPrice = ownerDiscount($event, $code, $subtotal, $sale);
    if ($ownerPrice) {
        return $ownerPrice;
    }
    $promo = finalPromoCode($event, $code, reserve: true);
    $sale->loadMissing('saleTickets.ticket');
    foreach ($sale->saleTickets as $line) {
        $line->ticket->setRelation('event', $sale->event);
    }
    $discount = finalPromoDiscount($promo, $event, $sale->saleTickets);
    $price = finalDiscountedTotal($subtotal, $discount);
    $promo->increment('times_used');
    $sale->promo_code_id = $promo->id;
    $sale->discount_amount = $price['discount'] / 100;
    $sale->payment_amount = $price['amount'] / 100;

    return $price;
}

// One redemption per sale, with the schedule lock serialising concurrent checkouts.
function ownerDiscount(Event $event, string $code, int $subtotal, ?Sale $sale = null): ?array
{
    if (!datedInventoryEnabled()) {
        return null;
    }
    $rule = DB::table('hot_rocks_codes')->where('code', strtoupper($code))->first();
    if (!$rule) {
        return null;
    }
    $entry = DB::table(DATED_SESSIONS)->where('event_id', $event->id)->first();
    $date = datedEventDay($event)->toDateString();
    $used = DB::table('hot_rocks_redemptions')->join('sales', 'sales.id', '=', 'hot_rocks_redemptions.sale_id')
        ->where('code', $rule->code)->whereIn('sales.status', ['paid', 'unpaid'])->count();
    if (!$entry || ($rule->event_id && (int) $rule->event_id !== (int) $event->id)
        || ($rule->service && $rule->service !== $entry->service)
        || ($rule->starts_on && $date < $rule->starts_on) || ($rule->ends_on && $date > $rule->ends_on)
        || ($rule->expires && $rule->expires < now(BOOKING_TIMEZONE)->toDateString())
        || ($rule->max_uses && $used >= $rule->max_uses)) {
        throw new FinalPromoUnavailable('This code is unavailable for the selected time.');
    }
    $discount = $rule->kind === 'percentage' ? $subtotal * $rule->amount / 100 : $rule->amount * 100;
    $price = finalDiscountedTotal($subtotal, (int) round($discount));
    if ($sale) {
        DB::table('hot_rocks_redemptions')->insert(['sale_id' => $sale->id, 'code' => $rule->code]);
        $sale->discount_amount = $price['discount'] / 100;
        $sale->payment_amount = $price['amount'] / 100;
    }
    return $price;
}
