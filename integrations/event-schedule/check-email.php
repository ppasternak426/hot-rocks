<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__.'/booking-email.php';
$example = [
    'name' => 'Alex Example', 'reference' => 'DEMO-123',
    'service' => 'Communal sauna', 'guests' => 1, 'minutes' => 60,
    'start' => new DateTimeImmutable('2027-01-16 11:00', new DateTimeZone('Europe/London')),
    'total' => 1550, 'paid' => 1550, 'method' => 'Card',
];
foreach (['Confirmed', 'Changed', 'Reminder', 'Cancelled'] as $kind) {
    $data = $example;
    if ($kind !== 'Confirmed') {
        $data['start'] = $data['start']->modify('+1 hour');
    }
    $mail = bookingEmail($kind, $data, true);
    foreach (['text', 'html'] as $part) {
        foreach (['contact@thehotrockssauna.co.uk', 'TEST ONLY', 'The Hot Rocks Sauna', 'DEMO-123', '£15.50', 'Alex Example', $data['start']->format('H:i')] as $value) {
            if (!str_contains($mail[$part], $value)) {
                throw new RuntimeException("Missing $value in $kind $part");
            }
        }
        if (str_contains($mail[$part], 'Three towels') === ($kind === 'Cancelled')) {
            throw new RuntimeException('Unexpected packing list');
        }
    }
    if (($argv[1] ?? '') === $kind) {
        echo $mail['html'];
    }
}
foreach ([[0, 0, 'No payment required', '£0.00'], [3100, 0, 'Pay on arrival', '£31.00']] as [$total, $paid, $method, $due]) {
    $mail = bookingEmail('Confirmed', compact('total', 'paid', 'method') + ['name' => '<img>', 'discount' => 1550] + $example);
    if (!str_contains($mail['text'], 'Left to pay: '.$due) || !str_contains($mail['html'], '&lt;img&gt;')
        || str_contains($mail['html'], 'TEST ONLY') || !str_contains($mail['text'], 'Discount: −£15.50')) {
        throw new RuntimeException('Payment or escaping check failed');
    }
}
