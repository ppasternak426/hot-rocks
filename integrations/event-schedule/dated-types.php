<?php
declare(strict_types=1);

use Illuminate\Support\Facades\Http;

function datedTicketTypes(): array
{
    static $types;
    if ($types !== null) {
        return $types;
    }

    $documents = Http::acceptJson()->connectTimeout(2)->timeout(5)
        ->get('https://mdwbejwr.api.sanity.io/v2026-03-01/data/query/production', [
            'perspective' => 'published',
            'query' => '*[_type == "ticketedSessionType"]{
                "id": slug.current, "name": title, group, peoplePerTicket, minutes, maxTickets,
                sharesSaunaCapacity, note,
                "paused": coalesce(bookingPaused, *[_type == "saunaSession" && slug.current == ^.slug.current][0].bookingPaused, slug.current == "whisking-it-up")
            }',
        ])->throw()->json('result');
    if (!is_array($documents)) {
        throw new RuntimeException('Invalid Sanity ticket types');
    }

    $result = [];
    foreach ($documents as $type) {
        $id = $type['id'] ?? null;
        if (!isBookingSlug($id) || in_array($id, [FOREST_SERVICE, 'private-sauna-lough-view'], true)
            || isset($result[$id]) || !is_string($type['name'] ?? null) || trim($type['name']) === ''
            || !in_array($type['group'] ?? null, ['shared', 'guided', 'private'], true)
            || !is_int($type['peoplePerTicket'] ?? null) || $type['peoplePerTicket'] < 1 || $type['peoplePerTicket'] > 15
            || !is_int($type['maxTickets'] ?? null) || $type['maxTickets'] < 1 || $type['maxTickets'] > 15
            || !is_int($type['minutes'] ?? null) || $type['minutes'] < 15 || $type['minutes'] > 480
            || !is_bool($type['sharesSaunaCapacity'] ?? null) || !is_bool($type['paused'] ?? null)) {
            throw new RuntimeException('Invalid or duplicate Sanity ticket type');
        }
        $result[$id] = $type;
    }

    return $types = $result;
}

function datedBookingSource(string $service): ?array
{
    $type = datedTicketTypes()[$service] ?? null;
    if (!$type || $type['paused']) {
        return null;
    }

    return [
        'service' => $service, 'label' => $type['name'], 'legacy' => false, 'addonName' => null,
        'kind' => 'tickets', 'min' => $type['peoplePerTicket'],
        'max' => $type['peoplePerTicket'] * $type['maxTickets'],
        'peoplePerTicket' => $type['peoplePerTicket'],
        'sharesSaunaCapacity' => $type['sharesSaunaCapacity'],
        'dated' => true,
    ];
}
