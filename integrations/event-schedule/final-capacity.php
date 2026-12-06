<?php
declare(strict_types=1);

use App\Models\Event;
use Carbon\CarbonImmutable;

function finalBookingSource(string $service, array $document): ?array
{
    $booking = ['service' => $service, 'label' => $document['title'], 'legacy' => false, 'addonName' => null];
    if ($service === FOREST_SERVICE) {
        return $booking + ['kind' => 'appointment', 'appointment' => 'forest-view-private', 'min' => 1, 'max' => 8];
    }
    if (!isset(FINAL_OFFERS[$service])) {
        return null;
    }
    $events = array_filter(finalSeries(), static fn (array $series) => $series['service'] === $service);

    return $booking + [
        'kind' => 'tickets',
        'events' => array_keys($events),
        'min' => FINAL_OFFERS[$service][3],
        'max' => FINAL_OFFERS[$service][4],
    ];
}

function finalSharedSeries(): iterable
{
    $schedule = bookingSchedule(SHARED_SCHEDULE);
    $series = array_filter(finalSeries(), static fn (array $series) => $series['service'] !== 'rituals');

    return Event::query()->where('creator_role_id', $schedule->id)
        ->where('is_cancelled', false)->where('is_draft', false)
        ->whereIn('slug', array_keys($series))->with(['tickets', 'roles', 'creatorRole'])->get();
}

function finalSharedOccupancy(iterable $events, CarbonImmutable $day): array
{
    $date = $day->toDateString();
    $series = finalSeries();
    $occupancy = [];
    foreach ($events as $event) {
        if (!$event->matchesDate($day, BOOKING_TIMEZONE)) {
            continue;
        }
        $start = $event->getStartDateTime($date, true, BOOKING_TIMEZONE);
        $ticket = $event->tickets->first();
        if (!$start || !$ticket || $event->tickets->count() !== 1 || !isset($series[$event->slug])) {
            throw new RuntimeException('Unexpected shared sauna inventory');
        }
        $people = $ticket->soldCountFor($date) * FINAL_OFFERS[$series[$event->slug]['service']][3];
        foreach (finalOccupiedHours($start, $event->durationInMinutes()) as $hour) {
            $occupancy[$hour] = ($occupancy[$hour] ?? 0) + $people;
        }
    }

    return $occupancy;
}

function finalSlotRemaining(Event $event, array $booking, CarbonImmutable $day, ?int $nativeRemaining, array $occupancy): int
{
    $service = $booking['service'];
    $date = $day->toDateString();
    $ticket = $event->tickets->first();
    $configuredRemaining = finalInventoryPerOccurrence($service) - $ticket->soldCountFor($date);
    $remaining = max(0, min($nativeRemaining ?? $configuredRemaining, $configuredRemaining)) * FINAL_OFFERS[$service][3];
    if ($service === 'rituals') {
        return $remaining;
    }
    $start = $event->getStartDateTime($date, true, BOOKING_TIMEZONE);
    foreach (finalOccupiedHours($start, $event->durationInMinutes()) as $hour) {
        $remaining = min($remaining, FINAL_SAUNA_CAPACITY - ($occupancy[$hour] ?? 0));
    }

    return max(0, $remaining);
}

function finalForestStartAllowed(DateTimeInterface $start, int $now): bool
{
    $local = DateTimeImmutable::createFromInterface($start)->setTimezone(new DateTimeZone(BOOKING_TIMEZONE));

    return $local->format('Y-m-d') >= FINAL_OPENING_DATE
        && $local->format('w H:i') === '0 '.FINAL_FOREST_TIME
        && $now <= finalBookingDeadline($start->getTimestamp(), true);
}
