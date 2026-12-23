<?php
declare(strict_types=1);

use App\Http\Controllers\Api\ApiEventController;
use App\Http\Controllers\Api\ApiSaleController;
use App\Models\Event;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class HotRocksDatedNativeGuard
{
    public function handle(Request $request, Closure $next)
    {
        if (!datedInventoryEnabled()) {
            return $next($request);
        }

        $route = $request->route();
        $name = $route->getName();
        $action = $route->getActionName();
        if (in_array($name, ['event.checkout', 'event.rsvp'], true) || $action === ApiSaleController::class.'@store') {
            $ids = [$request->input('event_id')];
            foreach ((array) $request->input('legs', []) as $leg) {
                if (is_array($leg)) {
                    $ids[] = $leg['event_id'] ?? null;
                }
            }
            $ids = array_filter($ids, 'is_string');
            $numericIds = array_map(static fn (string $id) => UrlUtils::decodeId($id), $ids);
            if ($route->parameter('subdomain') === SHARED_SCHEDULE
                || Event::query()->whereIn('id', $numericIds)->where('creator_role_id', bookingSchedule(SHARED_SCHEDULE)->id)->exists()) {
                abort(409, 'Use the booking page for The Hot Rocks Sauna to reserve sauna tickets.');
            }

            return $next($request);
        }

        $hash = $route->parameter('hash') ?? $route->parameter('id');
        if (!is_string($hash)) {
            return $next($request);
        }
        $id = UrlUtils::decodeId($hash);
        $event = Event::query()->where('creator_role_id', bookingSchedule(SHARED_SCHEDULE)->id)->find($id);
        if (!$event) {
            return $next($request);
        }
        if (isset(finalSeries()[$event->slug])) {
            abort(409, 'This recurring entry stores the original bookings. Edit its dated entries in Manage bookings.');
        }
        $entry = datedEntries(includeClosed: true)->where('events.id', $id)->first();
        if (!$entry) {
            return $next($request);
        }
        if ($name !== 'event.update' && $action !== ApiEventController::class.'@update') {
            abort(409, 'Use Manage bookings to close or reopen this session.');
        }

        return DB::transaction(static function () use ($request, $next, $id) {
            lockDatedSchedule();
            $query = datedEntries(includeClosed: true)->where('events.id', $id);
            $previous = (clone $query)->firstOrFail();
            $date = datedEventDay($previous)->toDateString();
            $sold = datedSold($previous, $date);
            $response = $next($request);
            $updated = $query->firstOrFail();
            $ticket = $updated->tickets->count() === 1 ? $updated->tickets->first() : null;
            if (!$ticket || $ticket->id !== $previous->tickets->sole()->id || $ticket->is_pass
                || $updated->hasAllocatedSeating() || $updated->addons->isNotEmpty()
                || !$updated->is_private || !$updated->tickets_enabled || $updated->rsvp_enabled
                || $updated->is_cancelled || $updated->is_draft || $updated->days_of_week || $updated->recurring_frequency
                || $updated->ticket_currency_code !== 'GBP' || (int) $updated->expire_unpaid_tickets < 1
                || (float) $ticket->price < 0.30 || (int) $ticket->quantity < max(1, $sold)) {
                throw ValidationException::withMessages([
                    'tickets' => 'Keep one paid GBP ticket with automatic hold expiry and enough tickets for all existing bookings and holds.',
                ]);
            }
            $start = $updated->getStartDateTime(null, true, BOOKING_TIMEZONE);
            $day = datedEventDay($updated);
            $changedTime = $updated->starts_at !== $previous->starts_at
                || $updated->durationInMinutes() !== $previous->durationInMinutes();
            if ($changedTime && ($sold > 0 || $start->isPast()
                || $start->copy()->addMinutes($updated->durationInMinutes())->gt($day->addDay())
                || datedEntriesBetween($day, $day->addDay(), $updated->dated_service, includeClosed: true)
                    ->where('events.starts_at', $updated->starts_at)->where('events.id', '!=', $id)->exists())) {
                throw ValidationException::withMessages([
                    'starts_at' => 'Choose an unused future time ending by midnight. Booked sessions keep their original time.',
                ]);
            }

            $type = datedTicketTypes()[$updated->dated_service] ?? null;
            abort_unless($type, 422);
            validateSlotCapacity($type, (int) $ticket->quantity);
            if ($changedTime) {
                checkSessionConflicts(Carbon\CarbonImmutable::instance($start), $updated->durationInMinutes(), $type, $id);
            }
            return $response;
        });
    }
}
