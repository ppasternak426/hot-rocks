<?php
declare(strict_types=1);

use App\Models\Event;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

function canManageDatedBookings(?object $user): bool
{
    return $user !== null && Role::query()->where('subdomain', SHARED_SCHEDULE)
        ->where('is_deleted', false)->where('user_id', $user->id)->exists();
}

function manageDate(string $key, mixed $value): CarbonImmutable
{
    if (!is_string($value) || !Event::isOccurrenceDate($value)) {
        throw ValidationException::withMessages([$key => 'Choose a valid date.']);
    }
    $day = CarbonImmutable::parse($value, BOOKING_TIMEZONE);
    $today = CarbonImmutable::today(BOOKING_TIMEZONE);
    if ($day->lt($today) || $day->gt($today->addYear())) {
        throw ValidationException::withMessages([$key => 'Choose a date in the next year.']);
    }

    return $day;
}

function manageTemplate(): array
{
    return json_decode(DB::table(DATED_SETTINGS)->where('id', 1)->value('template'), true, flags: JSON_THROW_ON_ERROR);
}

function manageSlot(Request $request): array
{
    $values = $request->validate([
        'service' => ['required', 'string', 'max:160'],
        'time' => ['required', 'date_format:H:i'],
        'price' => ['required', 'numeric', 'min:0.30', 'max:10000', 'decimal:0,2'],
        'quantity' => ['required', 'integer', 'min:1', 'max:500'],
        'minutes' => ['required', 'integer', 'min:15', 'max:480'],
    ]);
    if (!isset(datedTicketTypes()[$values['service']])) {
        throw ValidationException::withMessages(['service' => 'Choose a published ticketed session type.']);
    }
    $values['price'] = (int) round((float) $values['price'] * 100);
    $values['quantity'] = (int) $values['quantity'];
    $values['minutes'] = (int) $values['minutes'];

    return $values;
}

function manageCreateSession(Role $schedule, CarbonImmutable $day, array $slot): void
{
    $start = $day->setTimeFromTimeString($slot['time']);
    if ($start->isPast() || $start->addMinutes($slot['minutes'])->gt($day->addDay())) {
        throw ValidationException::withMessages(['time' => 'A session must start in the future and finish by midnight.']);
    }
    $duplicate = datedEntriesBetween($day, $day->addDay(), $slot['service'], includeClosed: true)
        ->where('events.starts_at', $start->utc()->toDateTimeString())->exists();
    if ($duplicate) {
        throw ValidationException::withMessages(['time' => 'This session already exists at that time. Edit or reopen the existing entry.']);
    }

    datedCreateEntry($schedule, $start, $slot, datedTicketTypes()[$slot['service']]);
}

function manageWeekendHasEntries(CarbonImmutable $friday): bool
{
    $end = $friday->addDays(3);
    return Event::query()->where('creator_role_id', bookingSchedule(SHARED_SCHEDULE)->id)
        ->where('tickets_enabled', true)->whereNull('recurring_frequency')
        ->where('starts_at', '>=', $friday->utc()->toDateTimeString())->where('starts_at', '<', $end->utc()->toDateTimeString())
        ->exists();
}

function showManageBookings(Request $request)
{
    abort_unless(canManageDatedBookings($request->user()), 403);
    abort_unless(datedInventoryEnabled(), 503, 'Dated booking inventory is not enabled.');
    $today = CarbonImmutable::today(BOOKING_TIMEZONE);
    $defaultFriday = $today->dayOfWeek === 5 ? $today : $today->next(CarbonImmutable::FRIDAY);
    $day = manageDate('date', $request->query('date', $defaultFriday->toDateString()));
    $friday = $day->dayOfWeek === 5 ? $day : $day->previous(CarbonImmutable::FRIDAY);
    if ($friday->lt($today) && $day->dayOfWeek !== 0 && $day->dayOfWeek !== 6) {
        $friday = $defaultFriday;
    }
    $last = $day->dayOfWeek === 0 ? $day : $day->next(CarbonImmutable::SUNDAY);
    $days = [];
    for ($cursor = $day; $cursor->lte($last) && count($days) < 3; $cursor = $cursor->addDay()) {
        $days[$cursor->toDateString()] = [];
    }
    foreach (datedEntriesBetween($day, $cursor, includeClosed: true)->get() as $event) {
        $date = datedEventDay($event)->toDateString();
        $days[$date][] = [$event, datedSold($event, $date)];
    }
    return response()
        ->view('hot-rocks-bookings::manage', [
            'day' => $day, 'days' => $days, 'friday' => $friday, 'today' => $today,
            'canCreateWeekend' => $friday->gte($today) && !manageWeekendHasEntries($friday),
            'types' => datedTicketTypes(), 'template' => manageTemplate(),
        ])
        ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
}

function updateManageBookings(Request $request)
{
    abort_unless(canManageDatedBookings($request->user()), 403);
    abort_unless(datedInventoryEnabled(), 503);
    $action = $request->validate(['action' => ['required', 'in:weekend,create,close-date,edit,visibility,template-save,template-remove']])['action'];
    $day = manageDate('date', $request->input('date'));
    // Read Sanity before the lock so a network timeout cannot hold up checkout.
    datedTicketTypes();

    try {
        $message = DB::transaction(static function () use ($request, $action, $day): string {
            $schedule = lockDatedSchedule();
            if ($action === 'weekend') {
                if ($day->dayOfWeek !== CarbonImmutable::FRIDAY || manageWeekendHasEntries($day)) {
                    throw ValidationException::withMessages(['date' => 'Choose an empty weekend starting on a Friday.']);
                }
                $template = manageTemplate();
                if (!$template) {
                    throw ValidationException::withMessages(['date' => 'Add sessions to the weekend template first.']);
                }
                foreach ($template as $slot) {
                    $offset = ($slot['day'] - 5 + 7) % 7;
                    manageCreateSession($schedule, $day->addDays($offset), $slot);
                }
                return count($template).' sessions published.';
            }

            if ($action === 'create') {
                manageCreateSession($schedule, $day, manageSlot($request));
                return 'Session published.';
            }

            if ($action === 'template-save' || $action === 'template-remove') {
                $template = manageTemplate();
                $key = $request->validate(['key' => ['nullable', 'integer', 'min:0']])['key'] ?? null;
                if ($key !== null && !array_key_exists($key, $template)) {
                    throw ValidationException::withMessages(['key' => 'The template has changed. Reload the page.']);
                }
                if ($action === 'template-remove') {
                    unset($template[$key]);
                } else {
                    $slot = manageSlot($request);
                    $slot['day'] = (int) $request->validate(['weekday' => ['required', 'in:5,6,0']])['weekday'];
                    $start = $day->setTimeFromTimeString($slot['time']);
                    if ($start->addMinutes($slot['minutes'])->gt($day->addDay())) {
                        throw ValidationException::withMessages(['time' => 'A template session must finish by midnight.']);
                    }
                    foreach ($template as $index => $existing) {
                        if ($index !== (int) ($key ?? -1) && $slot['day'] === $existing['day']
                            && $slot['time'] === $existing['time'] && $slot['service'] === $existing['service']) {
                            throw ValidationException::withMessages(['time' => 'The template already has this session at that time.']);
                        }
                    }
                    $template[$key ?? count($template)] = $slot;
                }
                DB::table(DATED_SETTINGS)->where('id', 1)->update([
                    'template' => json_encode(array_values($template), JSON_THROW_ON_ERROR),
                ]);
                return 'Weekend template saved.';
            }

            $events = datedEntriesBetween($day, $day->addDay(), includeClosed: true);
            if ($action === 'close-date') {
                DB::table(DATED_SESSIONS)->whereIn('event_id', $events->get()->modelKeys())->update(['closed' => true]);
                return 'Date closed to new bookings.';
            }

            $id = $request->validate(['event' => ['required', 'integer']])['event'];
            $event = $events->where('events.id', $id)->firstOrFail();
            if ($action === 'visibility') {
                DB::table(DATED_SESSIONS)->where('event_id', $event->id)->update(['closed' => !$event->dated_closed]);
                return $event->dated_closed ? 'Session reopened.' : 'Session closed to new bookings.';
            }

            $values = $request->validate([
                'price' => ['required', 'numeric', 'min:0.30', 'max:10000', 'decimal:0,2'],
                'quantity' => ['required', 'integer', 'min:1', 'max:500'],
            ]);
            $sold = datedSold($event, $day->toDateString());
            if ((int) $values['quantity'] < $sold) {
                throw ValidationException::withMessages(['quantity' => 'Enter at least '.$sold.' tickets to cover existing bookings and holds.']);
            }
            $ticket = $event->tickets()->sole();
            $ticket->price = $values['price'];
            $ticket->quantity = $values['quantity'];
            $ticket->save();

            return 'Session updated.';
        });
    } finally {
        // The Event Schedule API controller uses Laravel's current request when creating an entry.
        app()->instance('request', $request);
        Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
    }

    return redirect()->route('hot-rocks.manage', ['date' => $day->toDateString()])->with('hot-rocks-status', $message);
}
