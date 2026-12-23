<?php
declare(strict_types=1);

use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Called inside the same schedule lock as online checkout.
function addOwnerBooking(Request $request, Event $event, CarbonImmutable $day, bool $block = false): string
{
    $input = $request->validate($block ? [
        'label' => ['nullable','string','max:80'],
        'guests' => ['required','integer','between:1,500'],
        'reference' => ['required','uuid'],
    ] : [
        'name' => ['required','string','max:100'],
        'email' => ['required','email','max:200'],
        'guests' => ['required','integer','between:1,500'],
        'payment' => ['required','in:cash,transfer,on-site'],
        'reference' => ['required','uuid'],
    ]);
    $reference = ($block ? 'block-' : (liveSettings() === null ? 'manual-' : 'live-manual-')).$input['reference'];
    if (DB::table('hot_rocks_manual')->where('reference', $reference)->exists()) {
        return 'Booking already recorded.';
    }
    $guests = (int) $input['guests'];
    $type = datedBookingSource($event->dated_service);
    $start = $event->getStartDateTime(null, true, BOOKING_TIMEZONE);
    if (!$type || (!$block && $event->dated_closed) || $event->is_cancelled || $event->is_draft || $start->isPast()
        || $type['peoplePerTicket'] !== (int) $event->dated_people || $type['fixedGroup'] !== (bool) $event->dated_fixed
        || $type['resource'] !== $event->dated_resource || $type['capacityMode'] !== $event->dated_mode
        || $guests < $type['min'] || $guests > $type['max'] || $guests % $type['peoplePerTicket']) {
        throw ValidationException::withMessages(['guests' => 'Check availability and the permitted group size.']);
    }
    $ticket = $event->tickets->sole();
    $quantity = finalTicketsPerOrder($type, $guests);
    $remaining = datedSlotRemaining($event, $day, null, $event->dated_shared ? datedSharedOccupancy($day) : []);
    if ($remaining < $quantity * $type['peoplePerTicket'] || ($ticket->max_per_order && $quantity > $ticket->max_per_order)) {
        throw ValidationException::withMessages(['guests' => 'Too few places remain for this booking.']);
    }
    // A block occupies inventory like a manual order, without a customer or a balance.
    if ($block) {
        $label = trim($input['label'] ?? '');
        if ($label !== '' && DB::table('hot_rocks_manual')->where('event_id', $event->id)
            ->where('payment', 'block')->where('cancelled', false)->where('name', $label)->exists()) {
            throw ValidationException::withMessages(['label' => 'This reference already reserves places on this session.']);
        }
        $input += ['name' => $label, 'email' => '', 'payment' => 'block'];
    }
    DB::table('hot_rocks_manual')->insert([
        'reference' => $reference, 'event_id' => $event->id, 'name' => $input['name'],
        'email' => $input['email'], 'guests' => $guests, 'quantity' => $quantity,
        'payment' => $input['payment'], 'amount' => $block ? 0 : (int) round($ticket->price * 100) * $quantity,
        'paid' => !$block && $input['payment'] !== 'on-site', 'cancelled' => false,
    ]);
    return $block ? 'Places reserved. No payment or email.' : 'Manual booking recorded.';
}

function createOwnerDiscount(Request $request): string
{
    $values = $request->validate([
        'code' => ['required','string','regex:/^[a-zA-Z0-9_-]{1,50}$/'],
        'kind' => ['required','in:percentage,fixed'],
        'amount' => ['required','numeric','decimal:0,2','min:0.01','max:10000'],
        'limit' => ['nullable','integer','min:1','max:100000'],
        'expires' => ['nullable','date_format:Y-m-d'],
        'from' => ['nullable','date_format:Y-m-d'], 'until' => ['nullable','date_format:Y-m-d','after_or_equal:from'],
        'scope' => ['required','in:all,service,entry,range'],
        'service' => ['required_if:scope,service','nullable','array','min:1'],
        'service.*' => ['string','distinct'],
        'entry' => ['required_if:scope,entry','nullable','integer'],
    ]);
    $code = strtoupper($values['code']);
    $scope = $values['scope'];
    $services = $scope === 'service' ? $values['service'] : [];
    if (($values['kind'] === 'percentage' && $values['amount'] > 100)
        || ($services && (array_diff($services, array_keys(datedTicketTypes())) || strlen(implode(',', $services)) > 160))
        || ($scope === 'range' && (empty($values['from']) || empty($values['until'])))
        || ($scope === 'entry' && !datedEntries(includeClosed: true)->where('events.id', $values['entry'])->exists())
        || DB::table('hot_rocks_codes')->where('code', $code)->exists()) {
        throw ValidationException::withMessages(['code' => 'Check the discount amount, scope and unique code.']);
    }
    DB::table('hot_rocks_codes')->insert([
        'code' => $code, 'kind' => $values['kind'], 'amount' => $values['amount'], 'max_uses' => $values['kind'] === 'fixed' ? ($values['limit'] ?? 1) : null,
        'expires' => $values['expires'] ?? null, 'service' => $services ? implode(',', $services) : null,
        'event_id' => $scope === 'entry' ? $values['entry'] : null,
        'starts_on' => $scope === 'range' ? $values['from'] : null, 'ends_on' => $scope === 'range' ? $values['until'] : null,
    ]);
    return 'Discount code saved.';
}
