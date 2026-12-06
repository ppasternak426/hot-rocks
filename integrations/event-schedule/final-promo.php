<?php
declare(strict_types=1);

use App\Models\Event;
use App\Models\PromoCode;
use App\Models\Sale;
use App\Models\SaleTicket;

final class FinalPromoUnavailable extends RuntimeException {}

function finalPromoCode(Event $event, string $code, bool $reserve = false): PromoCode
{
    $query = $event->promoCodes()->whereRaw('LOWER(code) = ?', [strtolower($code)]);
    $promo = ($reserve ? $query->lockForUpdate() : $query)->first();
    if ($promo) {
        $promo->setRelation('event', $event);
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

function finalPromoQuote(Event $event, string $service, int $guests, string $code): array
{
    $ticket = $event->tickets->first();
    $quantity = finalTicketsPerOrder($service, $guests);
    $line = new SaleTicket(['ticket_id' => $ticket->id, 'quantity' => $quantity]);
    $line->setRelation('ticket', $ticket->setRelation('event', $event));
    $subtotal = (int) round($ticket->lineSubtotalAfterVolumeDiscount($quantity) * 100);
    $discount = (int) round(finalPromoCode($event, $code)->calculateDiscount([$line]) * 100);

    return finalDiscountedTotal($subtotal, $discount);
}

function applyFinalPromo(Sale $sale, string $code, int $subtotal): array
{
    $promo = finalPromoCode($sale->event, $code, reserve: true);
    $sale->loadMissing('saleTickets.ticket');
    foreach ($sale->saleTickets as $line) {
        $line->ticket->setRelation('event', $sale->event);
    }
    $discount = (int) round($promo->calculateDiscount($sale->saleTickets) * 100);
    $price = finalDiscountedTotal($subtotal, $discount);
    $promo->increment('times_used');
    $sale->promo_code_id = $promo->id;
    $sale->discount_amount = $price['discount'] / 100;
    $sale->payment_amount = $price['amount'] / 100;

    return $price;
}
