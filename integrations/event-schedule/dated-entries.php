<?php
declare(strict_types=1);

use App\Http\Controllers\Api\ApiEventController;
use App\Models\Event;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

function defaultWeekendTemplate(): array
{
    $template = [];
    foreach (finalSeries() as $series) {
        $service = $series['service'];
        [, $price, $minutes] = FINAL_OFFERS[$service];
        $template[] = [
            'day' => $series['weekday'], 'time' => $series['time'], 'service' => $service,
            'price' => $price, 'minutes' => $minutes, 'quantity' => finalInventoryPerOccurrence($service),
        ];
    }

    $template[] = ['day' => 0, 'time' => FINAL_FOREST_TIME, 'service' => FOREST_SERVICE,
        'price' => FINAL_FOREST_PRICE, 'minutes' => 60, 'quantity' => 1];
    return $template;
}

function datedCreateEntry(Role $schedule, CarbonImmutable $start, array $slot, array $type, ?Event $source = null, bool $closed = false): Event
{
    $date = $start->toDateString();
    $service = $slot['service'];
    $time = $start->format('Hi');
    $externalId = $source
        ? 'hot-rocks-dated-'.$source->id.'-'.$date
        : 'hot-rocks-dated-'.substr(hash('sha256', $service), 0, 20).'-'.$date.'-'.$time;
    $sourceTicket = $source?->tickets->sole();
    $request = bookingRequest('POST', '/api/events/'.$schedule->subdomain, [
        'external_id' => $externalId,
        'name' => $source?->name ?? $type['name'],
        'description' => $source?->description,
        'short_description' => $source?->short_description,
        'starts_at' => $start->utc()->toDateTimeString(),
        'duration' => $slot['minutes'] / 60,
        'is_private' => true,
        'is_draft' => false,
        'tickets_enabled' => true,
        'ticket_currency_code' => 'GBP',
        'schedule_type' => 'single',
        'tickets' => [[
            'type' => $sourceTicket?->type ?? ($type['peoplePerTicket'] === 1 ? 'Sauna ticket' : 'Ticket for '.$type['peoplePerTicket']),
            'description' => $sourceTicket?->description,
            'quantity' => $slot['quantity'],
            'price' => $slot['price'] / 100,
        ]],
    ], $schedule);

    $response = app(ApiEventController::class)->store($request, $schedule->subdomain);
    if ($response->getStatusCode() !== 201) {
        throw new RuntimeException('Event Schedule could not create '.$externalId.' (HTTP '.$response->getStatusCode().')');
    }
    $event = Event::query()->where('creator_role_id', $schedule->id)->where('external_id', $externalId)->sole();
    if ($event->days_of_week || $event->recurring_frequency
        || $event->getStartDateTime(null, true, BOOKING_TIMEZONE)->format('Y-m-d H:i') !== $start->format('Y-m-d H:i')
        || $event->durationInMinutes() !== $slot['minutes']) {
        throw new RuntimeException('Event Schedule saved an unexpected date, time or duration for '.$externalId);
    }
    $event->expire_unpaid_tickets = max(1, (int) ($source?->expire_unpaid_tickets ?? 2));
    $event->save();
    $ticket = $event->tickets()->sole();
    $ticket->max_per_order = $sourceTicket?->max_per_order ?? $type['maxTickets'];
    if ($sourceTicket) {
        foreach (['sales_start_at', 'sales_end_at', 'volume_discounts'] as $name) {
            if (array_key_exists($name, $sourceTicket->getAttributes())) {
                $ticket->setAttribute($name, $sourceTicket->getAttribute($name));
            }
        }
    }
    $ticket->save();

    DB::table(DATED_SESSIONS)->insert([
        'event_id' => $event->id, 'service' => $service,
        'resource' => $type['resource'], 'capacity_mode' => $type['capacityMode'], 'fixed_group' => $type['fixedGroup'], 'closed' => $closed,
        'legacy_event_id' => $source?->id, 'legacy_ticket_id' => $sourceTicket?->id,
        'legacy_date' => $source ? $date : null,
        'people_per_ticket' => $type['peoplePerTicket'], 'shares_capacity' => $type['sharesSaunaCapacity'],
    ]);

    return $event;
}
