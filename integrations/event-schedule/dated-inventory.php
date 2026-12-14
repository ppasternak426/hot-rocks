<?php
declare(strict_types=1);

use App\Models\Event;
use App\Models\Role;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

const DATED_SESSIONS = 'hot_rocks_dated_sessions';
const DATED_SETTINGS = 'hot_rocks_dated_settings';

function datedInventoryEnabled(bool $fresh = false): bool
{
    static $enabled;

    if ($fresh) {
        $enabled = null;
    }

    return $enabled ??= Schema::hasTable(DATED_SETTINGS)
        && DB::table(DATED_SETTINGS)->where('id', 1)->where('enabled', true)->exists();
}

function lockDatedSchedule(): Role
{
    return Role::query()->where('subdomain', SHARED_SCHEDULE)
        ->where('is_deleted', false)->lockForUpdate()->firstOrFail();
}

function datedEntries(?string $service = null, bool $includeClosed = false)
{
    $schedule = bookingSchedule(SHARED_SCHEDULE);
    $query = Event::query()->where('events.creator_role_id', $schedule->id)
        ->join(DATED_SESSIONS.' as hr', 'hr.event_id', '=', 'events.id')
        ->select('events.*', 'hr.service as dated_service', 'hr.closed as dated_closed',
            'hr.legacy_event_id as dated_legacy_event_id', 'hr.legacy_ticket_id as dated_legacy_ticket_id',
            'hr.resource as dated_resource', 'hr.capacity_mode as dated_mode', 'hr.fixed_group as dated_fixed',
            'hr.people_per_ticket as dated_people', 'hr.shares_capacity as dated_shared')
        ->with(['tickets', 'addons', 'roles', 'creatorRole']);
    if (!$includeClosed) {
        $query->where('hr.closed', false)->where('events.is_cancelled', false)
            ->where('events.is_draft', false)->whereNull('events.recurring_frequency');
    }
    if ($service !== null) {
        $query->where('hr.service', $service);
    }

    return $query;
}

function datedEventDay(Event $event): CarbonImmutable
{
    return CarbonImmutable::instance($event->getStartDateTime(null, true, BOOKING_TIMEZONE))
        ->setTimezone(BOOKING_TIMEZONE)->startOfDay();
}

function datedEntriesBetween(CarbonImmutable $from, CarbonImmutable $until, ?string $service = null, bool $includeClosed = false)
{
    return datedEntries($service, $includeClosed)
        ->where('events.starts_at', '>=', $from->utc()->toDateTimeString())
        ->where('events.starts_at', '<', $until->utc()->toDateTimeString())
        ->orderBy('events.starts_at')->orderBy('events.id');
}

function datedLegacySold(Event $event, string $date): int
{
    if (!$event->dated_legacy_ticket_id) {
        return 0;
    }

    return Ticket::query()->findOrFail($event->dated_legacy_ticket_id)->soldCountFor($date);
}

function manualTickets(Event $event): int
{
    return (int) DB::table('hot_rocks_manual')->where('event_id', $event->id)->where('cancelled', false)->sum('quantity');
}

function datedSold(Event $event, string $date): int
{
    return $event->tickets->sole()->soldCountFor($date) + datedLegacySold($event, $date) + manualTickets($event);
}

function datedSharedOccupancy(CarbonImmutable $day): array
{
    static $byDate = [];
    $date = $day->toDateString();
    if (isset($byDate[$date])) {
        return $byDate[$date];
    }

    $occupancy = [];
    // Closing a session to sales leaves its guests on the sauna's timetable.
    $events = datedEntriesBetween($day, $day->addDay(), includeClosed: true)->where('hr.shares_capacity', true)->get();
    $legacy = Ticket::query()->whereIn('id', $events->pluck('dated_legacy_ticket_id')->filter()->unique())->get()->keyBy('id');
    foreach ($events as $event) {
        $original = $event->dated_legacy_ticket_id ? $legacy[$event->dated_legacy_ticket_id] : null;
        $tickets = $event->tickets->sole()->soldCountFor($date) + ($original?->soldCountFor($date) ?? 0) + manualTickets($event);
        $people = $tickets * (int) $event->dated_people;
        if ($people < 1) {
            continue;
        }
        $start = $event->getStartDateTime(null, true, BOOKING_TIMEZONE);
        $from = $start->getTimestamp();
        $until = $from + $event->durationInMinutes() * 60;
        $resource = $event->dated_resource;
        foreach ([$from => $people, $until => -$people] as $at => $delta) {
            $occupancy[$resource][$at] = ($occupancy[$resource][$at] ?? 0) + $delta;
        }
    }

    return $byDate[$date] = $occupancy;
}

function datedSlotRemaining(Event $event, CarbonImmutable $day, ?int $nativeRemaining, array $occupancy): int
{
    $people = (int) $event->dated_people;
    $ticket = $event->tickets->sole();
    $remaining = min($nativeRemaining ?? PHP_INT_MAX, (int) $ticket->quantity - datedSold($event, $day->toDateString())) * $people;
    if ($event->dated_shared) {
        $start = $event->getStartDateTime(null, true, BOOKING_TIMEZONE);
        $type = datedTicketTypes()[$event->dated_service];
        $peak = peakBookedPlaces($occupancy[$event->dated_resource] ?? [], $start->getTimestamp(), $event->durationInMinutes());
        $remaining = min($remaining, $type['capacity'] - $peak);
    }

    return max(0, intdiv(max(0, $remaining), $people) * $people);
}

// Aggregate simultaneous arrivals and departures before measuring the peak.
function peakBookedPlaces(array $changes, int $start, int $minutes): int
{
    $end = $start + $minutes * 60;
    $changes[$start] ??= 0;
    ksort($changes, SORT_NUMERIC);
    $active = $peak = 0;
    foreach ($changes as $at => $delta) {
        if ($at >= $end) {
            break;
        }
        $active += $delta;
        if ($at >= $start) {
            $peak = max($peak, $active);
        }
    }
    return $peak;
}
