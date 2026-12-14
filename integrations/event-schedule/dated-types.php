<?php
declare(strict_types=1);

use Illuminate\Support\Facades\Http;

function datedCatalog(): array
{
    static $catalog;
    if ($catalog !== null) {
        return $catalog;
    }

    $query = <<<'GROQ'
    {
      "settings": *[_id == "bookingSettings"][0]{daysAhead, notice},
      "offers": *[_type in ["saunaSession", "event"] && salesMode == "online"]
        | order(offer.order asc, title asc) {
          ...offer, "id": slug.current, "name": title,
          "group": select(_type == "event" => "events", offer.group),
          "resource": offer.resource._ref, "capacity": offer.resource->capacity,
          "paused": coalesce(bookingPaused, false)
        }
    }
    GROQ;
    $data = Http::acceptJson()->connectTimeout(2)->timeout(5)
        ->get('https://mdwbejwr.api.sanity.io/v2026-03-01/data/query/production', [
            'perspective' => 'published', 'query' => $query,
        ])->throw()->json('result');
    $days = $data['settings']['daysAhead'] ?? 90;
    $notice = $data['settings']['notice'] ?? 10;
    if (!is_int($days) || $days < 1 || $days > 365 || !is_int($notice) || $notice < 0
        || !is_array($data['offers'] ?? null)) {
        throw new RuntimeException('Invalid booking settings');
    }
    $types = [];
    foreach ($data['offers'] as $offer) {
        $type = normaliseOffer($offer, $notice);
        if (isset($types[$type['id']])) {
            throw new RuntimeException('Each bookable event and session needs its own slug.');
        }
        $types[$type['id']] = $type;
    }

    return $catalog = ['days' => $days, 'types' => $types];
}

function normaliseOffer(array $type, int $defaultNotice): array
{
    $unit = match ($type['pricing'] ?? null) {
        'person', 'group' => 1,
        'couple' => 2,
        'ticket' => $type['peoplePerTicket'] ?? 1,
        default => throw new RuntimeException('Choose a ticket price model.'),
    };
    $fixed = $type['pricing'] === 'group';
    $mode = $type['capacityMode'] ?? null;
    $type['notice'] ??= $defaultNotice;
    foreach (['minutes', 'minGuests', 'maxGuests', 'quantity', 'notice'] as $field) {
        if (!is_int($type[$field] ?? null) || $type[$field] < ($field === 'notice' ? 0 : 1)) {
            throw new RuntimeException('Invalid booking field: '.$field);
        }
    }
    if (!isBookingSlug($type['id'] ?? null) || trim($type['name'] ?? '') === ''
        || !in_array($type['group'] ?? null, ['shared', 'guided', 'private', 'events'], true)
        || !in_array($mode, ['shared', 'exclusive', 'independent'], true)
        || !is_int($unit) || $unit < 1 || $type['minGuests'] % $unit || $type['maxGuests'] % $unit
        || $type['minGuests'] > $type['maxGuests'] || $type['maxGuests'] > 500
        || $type['minutes'] < 15 || $type['minutes'] > 480 || $type['quantity'] > 500
        || !is_numeric($type['price'] ?? null) || $type['price'] < 0.30 || $type['price'] > 10000
        || ($fixed && ($type['quantity'] !== 1 || $mode === 'shared'))
        || ($mode !== 'independent' && (empty($type['resource']) || !is_int($type['capacity'] ?? null)
            || $type['maxGuests'] > $type['capacity']))) {
        throw new RuntimeException('Invalid booking settings for '.($type['id'] ?? 'unnamed offer'));
    }
    $type['peoplePerTicket'] = $unit;
    $type['fixedGroup'] = $fixed;
    $type['maxTickets'] = $fixed ? 1 : intdiv($type['maxGuests'], $unit);
    $type['sharesSaunaCapacity'] = $mode === 'shared';
    $type['resource'] = $mode === 'independent' ? null : $type['resource'];
    $type['paused'] ??= false;
    return $type;
}

function datedTicketTypes(): array
{
    return datedCatalog()['types'];
}

function datedBookingSource(string $service): ?array
{
    $type = datedTicketTypes()[$service] ?? null;
    if (!$type || $type['paused']) {
        return null;
    }

    return [
        'service' => $service, 'label' => $type['name'], 'legacy' => false, 'addonName' => null,
        'kind' => 'tickets', 'min' => $type['minGuests'], 'max' => $type['maxGuests'],
        'peoplePerTicket' => $type['peoplePerTicket'], 'fixedGroup' => $type['fixedGroup'],
        'notice' => $type['notice'], 'sharesSaunaCapacity' => $type['sharesSaunaCapacity'],
        'resource' => $type['resource'], 'capacityMode' => $type['capacityMode'], 'dated' => true,
    ];
}
