<?php
declare(strict_types=1);

use App\Http\Controllers\Api\ApiAppointmentController;
use App\Http\Controllers\Api\ApiSaleController;
use App\Models\AppointmentType;
use App\Models\Event;
use App\Models\Sale;
use App\Services\AppointmentService;
use App\Utils\UrlUtils;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

$bookingDirectory = defined('HOT_ROCKS_FINAL_SCHEDULE') ? __DIR__ : dirname(__DIR__).'/hot-rocks-booking';
require $bookingDirectory.'/application.php';
require $bookingDirectory.'/booking-source.php';
require $bookingDirectory.'/checkout.php';
if (defined('HOT_ROCKS_FINAL_SCHEDULE')) {
    require __DIR__.'/final-inventory.php';
    require __DIR__.'/dated-types.php';
    require __DIR__.'/dated-inventory.php';
    require __DIR__.'/final-capacity.php';
    require __DIR__.'/final-promo.php';
    require __DIR__.'/final-checkout.php';
}

function sendJson(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
}

function findSeries(array $booking): iterable
{
    $schedule = bookingSchedule(SHARED_SCHEDULE);
    $events = Event::query()->where('creator_role_id', $schedule->id)
        ->where('is_cancelled', false)->where('is_draft', false)
        ->with(['tickets', 'addons', 'roles', 'creatorRole']);
    if ($booking['legacy']) {
        $service = $booking['service'] === PACKAGE_SERVICE ? 'communal' : $booking['service'];
        return $events->where('external_id', 'like', 'hot-rocks-preview-'.$service.'-____')->get();
    }

    return $events->whereIn('slug', $booking['events'])->get()
        ->groupBy('slug')->filter(static fn ($matches) => $matches->count() === 1)
        ->map(static fn ($matches) => $matches->first());
}

function bookingAppointment(array $booking): ?AppointmentType
{
    $type = AppointmentType::query()->where('role_id', bookingSchedule(FOREST_SCHEDULE)->id)
        ->where('slug', $booking['appointment'] ?? 'forest-view-private')
        ->where('is_active', true)->where('is_deleted', false)->first();
    if (!$type || $type->requires_approval || (float) $type->price <= 0 || $type->currency_code !== 'GBP') {
        return null;
    }
    if (!$booking['legacy'] && ((int) $type->capacity !== 1 || $type->require_phone
        || array_filter($type->custom_fields ?? [], static fn ($field) => !empty($field['required'])))) {
        return null;
    }

    return $type;
}

function occurrence(Event $event, CarbonImmutable $day, array $booking, int $noticeMinutes = 0): ?array
{
    $addonName = $booking['addonName'];
    $date = $day->toDateString();
    $ticket = $event->tickets->first();
    if (!$ticket || !$event->matchesDate($day, BOOKING_TIMEZONE) || !$event->canSellTickets($date)) {
        return null;
    }
    $start = $event->getStartDateTime($date, true, BOOKING_TIMEZONE);
    if (!$start || $start->lte(CarbonImmutable::now(BOOKING_TIMEZONE)->addMinutes($noticeMinutes))) {
        return null;
    }

    if (($booking['dated'] ?? false) && ((int) $event->dated_people !== $booking['peoplePerTicket']
        || (bool) $event->dated_fixed !== $booking['fixedGroup']
        || $event->dated_mode !== $booking['capacityMode'] || $event->dated_resource !== $booking['resource'])) {
        return null;
    }
    if ((!$booking['legacy'] && $event->tickets->count() !== 1) || $ticket->is_pass || (float) $ticket->price <= 0 || $event->ticket_currency_code !== 'GBP'
        || (int) $event->expire_unpaid_tickets < 1 || $ticket->isAllocated($date)) {
        return null;
    }
    if ($addonName !== null) {
        $addon = $event->addons->firstWhere('type', $addonName);
        if (!$addon || $addon->availableQuantity($date) < 1) {
            return null;
        }
    }

    return [
        'id' => UrlUtils::encodeId($event->id).':'.$date,
        'date' => $date,
        'minutes' => $event->durationInMinutes(),
        'time' => $start->copy()->setTimezone(BOOKING_TIMEZONE)->format('H:i'),
        // The native ticket picker caps availableQuantity() per order.
        'remaining' => defined('HOT_ROCKS_FINAL_SCHEDULE')
            ? $event->occurrenceSeatsRemaining($date)
            : $ticket->availableQuantity($date),
    ];
}

// Exclusive end in local calendar time. Sanity may shorten the four-month window.
function bookingHorizonEnd(CarbonImmutable $today): CarbonImmutable
{
    if (!defined('HOT_ROCKS_FINAL_SCHEDULE') || !datedInventoryEnabled()) {
        return $today->addDays(BOOKING_HORIZON);
    }

    return min($today->addMonthsNoOverflow(4), $today->addDays(datedCatalog()['days']));
}

function availability(array $booking, int $guests, bool $includeSoldOut = false): array
{
    $final = defined('HOT_ROCKS_FINAL_SCHEDULE');
    $today = CarbonImmutable::today(BOOKING_TIMEZONE);
    $horizon = bookingHorizonEnd($today);
    if ($booking['kind'] === 'appointment') {
        $slots = [];
        $earliest = CarbonImmutable::now(BOOKING_TIMEZONE)->addMinutes(CHECKOUT_WINDOW_MINUTES);
        $type = bookingAppointment($booking);
        if (!$type) {
            return [];
        }
        for ($day = $today; $day->lt($horizon); $day = $day->addDays(30)) {
            $result = app(AppointmentService::class)->availableSlots($type, $day->toDateString(), 30, withNextAvailable: false);
            foreach ($result['days'] as $date => $windows) {
                foreach ($windows as $window) {
                    $start = CarbonImmutable::parse($window['utc'])->setTimezone(BOOKING_TIMEZONE);
                    if ($final ? !finalForestStartAllowed($start, time()) : $start->lte($earliest)) {
                        continue;
                    }
                    $slots[] = [
                        'id' => $window['utc'],
                        'date' => $date,
                        'time' => $start->format('H:i'),
                        'remaining' => $booking['max'],
                        'maxGuests' => $booking['max'],
                        'amount' => (int) round(100 * (float) $type->price),
                    ];
                }
            }
        }

        return $slots;
    }

    $slots = [];
    $dated = $booking['dated'] ?? false;
    $sharedSeries = $final && !$dated && $booking['service'] !== 'rituals' ? finalSharedSeries() : [];
    $occupancyByDate = [];
    $events = $dated ? datedEntriesBetween($today, $horizon, $booking['service'])->get() : findSeries($booking);
    foreach ($events as $event) {
        $firstDay = $dated ? datedEventDay($event) : $today;
        $lastDay = $dated ? $firstDay->addDay() : $horizon;
        for ($day = $firstDay; $day->lt($lastDay); $day = $day->addDay()) {
            if ($final && $day->toDateString() < FINAL_OPENING_DATE) {
                continue;
            }
            $slot = occurrence($event, $day, $booking, $booking['notice'] ?? ($final ? FINAL_TICKET_NOTICE_MINUTES : CHECKOUT_WINDOW_MINUTES));
            if ($slot && $final) {
                $shares = $dated ? $event->dated_shared : $booking['service'] !== 'rituals';
                $occupancy = $shares ? ($occupancyByDate[$slot['date']] ??= $dated
                    ? datedSharedOccupancy($day) : finalSharedOccupancy($sharedSeries, $day)) : [];
                $slot['remaining'] = $dated
                    ? datedSlotRemaining($event, $day, $slot['remaining'], $occupancy)
                    : finalSlotRemaining($event, $booking, $day, $slot['remaining'], $occupancy);
            }
            $max = $booking['max'];
            if ($slot && !empty($booking['fixedGroup'])) {
                $slot['remaining'] = $slot['remaining'] > 0 ? $max : 0;
            } elseif ($dated && $slot && (int) $event->tickets->first()->max_per_order > 0) {
                $max = min($max, (int) $event->dated_people * (int) $event->tickets->first()->max_per_order);
            }
            if ($slot && (($slot['remaining'] >= $guests && $max >= $guests) || $includeSoldOut)) {
                $quantity = $final ? finalTicketsPerOrder($booking, $guests) : $guests;
                $ticketTotal = $event->tickets->first()->lineSubtotalAfterVolumeDiscount($quantity);
                $addon = $booking['addonName'] === null ? null : $event->addons->firstWhere('type', $booking['addonName']);
                $slot['amount'] = (int) round(100 * ($ticketTotal + (float) ($addon?->price ?? 0)));
                if ($slot['amount'] > 0) {
                    $slot['maxGuests'] = min($max, $slot['remaining']);
                    $slots[] = $slot;
                }
            }
        }
    }
    usort($slots, static fn (array $a, array $b) => [$a['date'], $a['time']] <=> [$b['date'], $b['time']]);

    return $slots;
}

function findBookableTicketEvent(array $booking, int $guests, string $slot, int $noticeMinutes): ?Event
{
    [$eventId, $date] = array_pad(explode(':', $slot, 2), 2, '');
    if (!Event::isOccurrenceDate($date)) {
        return null;
    }
    $day = CarbonImmutable::parse($date, BOOKING_TIMEZONE);
    $today = CarbonImmutable::today(BOOKING_TIMEZONE);
    $final = defined('HOT_ROCKS_FINAL_SCHEDULE');
    if ($day->toDateString() !== $date || $day->lt($today) || $day->gte(bookingHorizonEnd($today))
        || ($final && $date < FINAL_OPENING_DATE)) {
        return null;
    }
    $dated = $booking['dated'] ?? false;
    $events = $dated ? datedEntriesBetween($day, $day->addDay(), $booking['service'])->get() : findSeries($booking);
    $event = collect($events)->first(static fn (Event $event) => UrlUtils::encodeId($event->id) === $eventId);
    $current = $event ? occurrence($event, $day, $booking, $booking['notice'] ?? $noticeMinutes) : null;
    if (!$current) {
        return null;
    }
    if ($dated) {
        $ticket = $event->tickets->sole();
        if ((int) $ticket->max_per_order > 0 && finalTicketsPerOrder($booking, $guests) > (int) $ticket->max_per_order) {
            return null;
        }
        $occupancy = $event->dated_shared ? datedSharedOccupancy($day) : [];
        $current['remaining'] = datedSlotRemaining($event, $day, $current['remaining'], $occupancy);
    } elseif ($final) {
        $occupancy = $booking['service'] === 'rituals' ? [] : finalSharedOccupancy(finalSharedSeries(), $day);
        $current['remaining'] = finalSlotRemaining($event, $booking, $day, $current['remaining'], $occupancy);
    }

    return $current['remaining'] >= (!empty($booking['fixedGroup']) ? 1 : $guests) ? $event : null;
}

function reserve(array $booking, int $guests, string $slot, string $name, string $email, string $attempt, int $noticeMinutes = 0): array
{
    if ($booking['kind'] === 'appointment') {
        $type = bookingAppointment($booking);
        if (!$type) {
            return [409, []];
        }
        $path = '/api/appointment-types/'.UrlUtils::encodeId($type->id).'/bookings';
        $request = bookingRequest('POST', $path, [
            'slot' => $slot,
            'name' => $name,
            'email' => $email,
            'answers' => ['0' => $guests],
        ], $type->role);
        $request->headers->set('Idempotency-Key', $attempt);
        $response = app(ApiAppointmentController::class)->book($request, UrlUtils::encodeId($type->id));
    } else {
        $final = defined('HOT_ROCKS_FINAL_SCHEDULE');
        $addonName = $booking['addonName'];
        $event = findBookableTicketEvent($booking, $guests, $slot, $noticeMinutes);
        if (!$event) {
            return [409, []];
        }
        [$eventId, $date] = explode(':', $slot, 2);

        $fields = [
            'event_id' => $eventId,
            'event_date' => $date,
            'name' => $name,
            'email' => $email,
            'tickets' => [UrlUtils::encodeId($event->tickets->first()->id) => $final ? finalTicketsPerOrder($booking, $guests) : $guests],
        ];
        if ($addonName !== null) {
            $fields['addons'] = [UrlUtils::encodeId($event->addons->firstWhere('type', $addonName)->id) => 1];
        }
        $request = bookingRequest('POST', '/api/sales', $fields, bookingSchedule(SHARED_SCHEDULE));
        $response = app(ApiSaleController::class)->store($request);
    }

    $data = $response->getData(true);
    $status = $response->getStatusCode();
    if (in_array($status, [409, 422], true)) {
        return [409, []];
    }
    if ($status !== 201 || empty($data['data']['id'])) {
        throw new RuntimeException('Event Schedule returned an unexpected response with status '.$status);
    }

    if ($booking['kind'] === 'appointment') {
        $sale = Sale::query()->with('event')->findOrFail(UrlUtils::decodeId($data['data']['id']));
        labelAppointmentBooking($sale, $type, $guests);
    }

    return [201, ['reference' => $data['data']['id']]];
}

function labelAppointmentBooking(Sale $sale, AppointmentType $type, int $guests): void
{
    // Sales counts one exclusive booking. Show group size alongside it for the operator.
    $event = $sale->event;
    $suffix = ' · '.$guests.($guests === 1 ? ' guest' : ' guests');
    if (!str_ends_with($event->name, $suffix)) {
        $event->name .= $suffix;
    }
    $event->custom_fields = $type->custom_fields;
    $event->save();
}

header('Content-Type: application/json');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Vary: Origin');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (!in_array($origin, PREVIEW_ORIGINS, true)) {
    sendJson(['error' => 'Open the booking page for The Hot Rocks Sauna to continue.'], 403);
}
header('Access-Control-Allow-Origin: '.$origin);
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if (!in_array($method, ['GET', 'POST'], true)) {
    sendJson(['error' => 'Method not allowed.'], 405);
}

try {
    $data = $_GET;
    if ($method === 'POST') {
        $data = json_decode(file_get_contents('php://input', false, null, 0, 4096), true);
    }
    $action = $data['action'] ?? 'reserve';
    if ($method === 'POST' && in_array($action, ['payment_status', 'cancel_checkout'], true)) {
        $attempt = $data['attempt'] ?? null;
        if (!validBookingAttempt($attempt)) {
            sendJson(['error' => 'Invalid booking reference.'], 422);
        }
        eventScheduleApp();
        [$status, $result] = defined('HOT_ROCKS_FINAL_SCHEDULE')
            ? finalPaymentStatus($attempt, $action === 'cancel_checkout')
            : previewPaymentStatus($attempt, $action === 'cancel_checkout');
        sendJson($result, $status);
    }
    // Keep scheduled inventory private during a pause. Existing payments above still reconcile.
    if (($live = liveSettings()) !== null && ($live['sales_open'] ?? false) !== true) {
        if ($method === 'GET') {
            sendJson($action === 'catalog' ? ['mode' => 'dated', 'services' => []] : []);
        }
        sendJson(['error' => 'Online bookings are currently closed.'], 403);
    }
    if ($method === 'GET' && $action === 'catalog' && defined('HOT_ROCKS_FINAL_SCHEDULE')) {
        eventScheduleApp();
        if (!datedInventoryEnabled()) {
            sendJson(['mode' => 'legacy']);
        }
        $today = CarbonImmutable::today(BOOKING_TIMEZONE);
        $active = datedEntriesBetween($today, bookingHorizonEnd($today))->reorder()->select('hr.service')->distinct()->toBase()->pluck('hr.service');
        $services = [];
        foreach (array_intersect(array_keys(datedTicketTypes()), $active->all()) as $id) {
            $type = datedTicketTypes()[$id] ?? null;
            $booking = $type ? datedBookingSource($id) : null;
            if (!$booking) {
                continue;
            }
            $slots = availability($booking, $booking['min'], includeSoldOut: true);
            if (!$slots) {
                continue;
            }
            $services[] = [
                'id' => $id, 'name' => $type['name'], 'group' => $type['group'], 'minutes' => $type['minutes'],
                'bookingMode' => 'tickets', 'minGuests' => $booking['min'], 'maxGuests' => $booking['max'],
                'fixedGroup' => $booking['fixedGroup'], 'peoplePerTicket' => $booking['peoplePerTicket'], 'note' => (string) ($type['note'] ?? ''),
                'firstDate' => $slots[0]['date'], 'firstTime' => $slots[0]['time'],
                'soldOut' => !array_filter($slots, static fn (array $slot) => $slot['maxGuests'] >= $booking['min']),
            ];
        }
        sendJson(['mode' => 'dated', 'services' => $services]);
    }
    $service = $data['service'] ?? null;
    $guests = filter_var($data['guests'] ?? null, FILTER_VALIDATE_INT);
    if (!isBookingSlug($service) || !$guests || $guests < 1) {
        sendJson(['error' => 'Invalid session or guest count.'], 422);
    }
    eventScheduleApp();
    $booking = bookingSource($service);
    if (!$booking) {
        sendJson(['error' => 'Online booking is unavailable for this session. Contact us to enquire.'], 404);
    }
    if ($guests < $booking['min'] || $guests > $booking['max']
        || ($guests % ($booking['peoplePerTicket'] ?? 1)) !== 0) {
        sendJson(['error' => 'Invalid guest count for this session.'], 422);
    }
    if ($method === 'GET') {
        $showFull = ($data['includeSoldOut'] ?? '') === '1' && $guests === $booking['min'];
        sendJson(availability($booking, $guests, includeSoldOut: $showFull));
    }

    $slot = $data['slot'] ?? null;
    $promo = $data['promoCode'] ?? '';
    $final = defined('HOT_ROCKS_FINAL_SCHEDULE');
    if (!is_string($promo) || mb_strlen($promo) > 50) {
        sendJson(['error' => 'Enter a promo code of up to 50 characters.'], 422);
    }
    $promo = trim($promo);
    if ($action === 'promo_quote' || $promo !== '') {
        if (!$final || $booking['kind'] !== 'tickets') {
            sendJson(['error' => 'Promo codes are available for ticketed sessions.'], 422);
        }
    }
    if ($action === 'promo_quote') {
        $promoRateKey = 'hot-rocks-promo:'.hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
        if (RateLimiter::tooManyAttempts($promoRateKey, 20)) {
            sendJson(['error' => 'Too many promo code checks. Try again in a minute.'], 429);
        }
        RateLimiter::hit($promoRateKey, 60);
        if ($promo === '' || !is_string($slot) || strlen($slot) > 80) {
            sendJson(['error' => 'Enter a promo code and choose a time.'], 422);
        }
        $event = findBookableTicketEvent($booking, $guests, $slot, FINAL_TICKET_NOTICE_MINUTES);
        if (!$event) {
            sendJson(['error' => 'This time is no longer available. Choose another time.'], 409);
        }
        sendJson(finalPromoQuote($event, $booking, $guests, $promo));
    }
    $name = $data['name'] ?? null;
    $email = $data['email'] ?? null;
    $attempt = $data['attempt'] ?? null;
    if (!is_string($slot) || strlen($slot) > 80 || !is_string($name) || trim($name) === '' || mb_strlen($name) > 100
        || !is_string($email) || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || !validBookingAttempt($attempt)) {
        sendJson(['error' => 'Check your booking details and try again.'], 422);
    }

    $rateKey = 'hot-rocks-preview:'.hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
    if (RateLimiter::tooManyAttempts($rateKey, 20)) {
        sendJson(['error' => liveSettings() ? 'Too many requests. Try again in a minute.' : 'Too many test requests. Try again in a minute.'], 429);
    }
    RateLimiter::hit($rateKey, 60);

    if ($action === 'checkout') {
        $amount = $data['amount'] ?? null;
        if (!is_int($amount) || $amount < 0) {
            sendJson(['error' => liveSettings() ? 'Invalid checkout.' : 'Invalid test checkout.'], 422);
        }
        [$status, $result] = $final
            ? startFinalCheckout($booking, $guests, $slot, $name, $email, $attempt, $amount, $origin, $promo)
            : startPreviewCheckout($booking, $guests, $slot, $name, $email, $attempt, $amount, $origin);
        sendJson($result, $status);
    }
    if ($final || $action !== 'reserve' || !$booking['legacy']) {
        sendJson(['error' => 'Invalid booking action.'], 422);
    }

    $fingerprint = hash('sha256', json_encode([$service, $guests, $slot, $name, $email], JSON_THROW_ON_ERROR));
    $cacheKey = 'hot-rocks-attempt:'.$attempt;
    [$status, $result] = Cache::store('file')->lock($cacheKey.':lock', 60)->block(5, function () use ($cacheKey, $fingerprint, $booking, $guests, $slot, $name, $email, $attempt) {
        $cache = Cache::store('file');
        $previous = $cache->get($cacheKey);
        if ($previous) {
            return $previous['fingerprint'] === $fingerprint ? $previous['result'] : [422, []];
        }

        $cache->put($cacheKey, ['fingerprint' => $fingerprint, 'result' => [503, []]], now()->addDay());
        $outcome = reserve($booking, $guests, $slot, $name, $email, $attempt);
        $cache->put($cacheKey, ['fingerprint' => $fingerprint, 'result' => $outcome], now()->addDay());

        return $outcome;
    });
    sendJson($result, $status);
} catch (FinalPromoUnavailable $error) {
    sendJson(['promoUnavailable' => true, 'error' => $error->getMessage()], 422);
} catch (Throwable $error) {
    error_log('Hot Rocks booking preview: '.$error::class);
    sendJson(['error' => 'Booking is temporarily unavailable.'], 503);
}
