<?php
declare(strict_types=1);

const FINAL_OPENING_DATE = '2026-12-11';
const FINAL_SAUNA_CAPACITY = 15;
const FINAL_GUIDED_CAPACITY = 8;
const FINAL_TICKET_NOTICE_MINUTES = 10;
const FINAL_FOREST_NOTICE_HOURS = 24;
const FINAL_FOREST_TIME = '12:00';
const FINAL_FOREST_PRICE = 12500;

// Price in pence, duration in minutes, people per ticket and maximum guests per order.
const FINAL_OFFERS = [
    'communal' => ['Communal sauna', 1550, 60, 1, FINAL_SAUNA_CAPACITY],
    'slow-sauna' => ['Slow Sauna', 2550, 120, 1, FINAL_SAUNA_CAPACITY],
    'textile-free-sauna' => ['Textile Free Sauna', 1550, 60, 1, FINAL_SAUNA_CAPACITY],
    'slow-sauna-textile-free' => ['Slow Sauna Textile Free', 2550, 120, 1, FINAL_SAUNA_CAPACITY],
    'sauna-and-steak-for-two' => ['Sauna and Steak for Two', 7700, 60, 2, 2],
    'rituals' => ['Guided Sauna Ritual', 5600, 180, 1, FINAL_GUIDED_CAPACITY],
];

const FINAL_TIMETABLE = [
    5 => [
        '17:00' => ['communal', 'slow-sauna'],
        '18:00' => ['communal', 'slow-sauna'],
        '19:00' => ['communal'],
        '20:00' => ['textile-free-sauna'],
    ],
    6 => [
        '09:00' => ['textile-free-sauna', 'slow-sauna-textile-free'],
        '10:00' => ['textile-free-sauna'],
        '11:00' => ['communal', 'slow-sauna'],
        '12:00' => ['communal', 'slow-sauna'],
        '13:00' => ['communal', 'slow-sauna'],
        '14:00' => ['communal', 'slow-sauna'],
        '15:00' => ['communal'],
    ],
    0 => [
        '12:00' => ['communal', 'slow-sauna', 'sauna-and-steak-for-two'],
        '13:00' => ['communal', 'slow-sauna', 'sauna-and-steak-for-two'],
        '14:00' => ['communal', 'slow-sauna', 'sauna-and-steak-for-two'],
        '15:00' => ['communal', 'sauna-and-steak-for-two'],
        '16:30' => ['rituals'],
    ],
];

function finalSeries(): array
{
    $series = [];
    foreach (FINAL_TIMETABLE as $weekday => $starts) {
        foreach ($starts as $time => $services) {
            foreach ($services as $service) {
                $slug = 'hot-rocks-'.$service.'-'.$weekday.'-'.str_replace(':', '', $time);
                $series[$slug] = ['service' => $service, 'weekday' => $weekday, 'time' => $time];
            }
        }
    }

    return $series;
}

function finalTicketsPerOrder(array|string $booking, int $guests): int
{
    if (is_array($booking) && !empty($booking['fixedGroup'])) {
        return 1;
    }
    return intdiv($guests, is_array($booking) ? ($booking['peoplePerTicket'] ?? $booking['min']) : FINAL_OFFERS[$booking][3]);
}

function finalInventoryPerOccurrence(string $service): int
{
    return match ($service) {
        'rituals' => FINAL_GUIDED_CAPACITY,
        'sauna-and-steak-for-two' => 2,
        default => FINAL_SAUNA_CAPACITY,
    };
}

function finalOccupiedHours(DateTimeInterface $start, int $minutes): array
{
    $hour = DateTimeImmutable::createFromInterface($start)->setTime((int) $start->format('G'), 0);
    $end = $start->getTimestamp() + $minutes * 60;
    $hours = [];
    while ($hour->getTimestamp() < $end) {
        $hours[] = $hour->getTimestamp();
        $hour = $hour->add(new DateInterval('PT1H'));
    }

    return $hours;
}

function finalBookingDeadline(int $start, bool $isForest): int
{
    return $start - ($isForest ? FINAL_FOREST_NOTICE_HOURS * 3600 : FINAL_TICKET_NOTICE_MINUTES * 60);
}
