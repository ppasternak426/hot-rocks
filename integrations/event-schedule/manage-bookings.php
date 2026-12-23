<?php
declare(strict_types=1);

use App\Models\Event;
use App\Models\Role;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/owner-online.php';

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
    $data = json_decode(DB::table(DATED_SETTINGS)->where('id', 1)->value('template'), true, flags: JSON_THROW_ON_ERROR);
    return isset($data['templates']) ? $data : ['default' => 'Standard Weekend', 'templates' => ['Standard Weekend' => $data]];
}

function saveTemplates(array $data): void
{
    DB::table(DATED_SETTINGS)->where('id', 1)->update(['template' => json_encode($data, JSON_THROW_ON_ERROR)]);
}

function validateSlotCapacity(array $type, int $tickets): void
{
    if (($type['fixedGroup'] && $tickets !== 1)
        || ($type['id'] === 'rituals' && $tickets > FINAL_GUIDED_CAPACITY)
        || ($type['resource'] && $tickets * $type['peoplePerTicket'] > $type['capacity'])
        || (!$type['fixedGroup'] && $tickets * $type['peoplePerTicket'] < $type['minGuests'])) {
        throw ValidationException::withMessages(['quantity' => 'Check ticket count against the group size and resource capacity.']);
    }
}

function checkSessionConflicts(CarbonImmutable $start, int $minutes, array $type, ?int $except = null): void
{
    $day = $start->startOfDay();
    $end = $start->addMinutes($minutes);
    if ($start->isPast() || $end->gt($day->addDay())) {
        throw ValidationException::withMessages(['time' => 'Choose a future time ending by midnight.']);
    }
    foreach (datedEntriesBetween($day, $day->addDay(), includeClosed: true)->get() as $existing) {
        if ($existing->id === $except) {
            continue;
        }
        $other = CarbonImmutable::instance($existing->getStartDateTime(null, true, BOOKING_TIMEZONE));
        $duplicate = $existing->dated_service === $type['id'] && $start->equalTo($other);
        $exclusive = $type['resource'] && $type['resource'] === $existing->dated_resource
            && ($type['capacityMode'] === 'exclusive' || $existing->dated_mode === 'exclusive');
        if ($duplicate || ($exclusive && $other->lt($end) && $start->lt($other->addMinutes($existing->durationInMinutes())))) {
            throw ValidationException::withMessages(['time' => 'Conflicts with '.$existing->name.' on '.$other->format('j M H:i').'.']);
        }
    }
}

function manageSlot(Request $request): array
{
    $service = $request->input('service');
    $defaults = is_string($service) ? datedTicketTypes()[$service] ?? null : null;
    if ($defaults) {
        foreach (['minutes', 'price', 'quantity'] as $field) {
            if (!$request->filled($field)) {
                $request->merge([$field => $defaults[$field]]);
            }
        }
    }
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
    $type = datedTicketTypes()[$slot['service']] ?? null;
    if (!$type || $type['paused'] || $start->format('H:i') !== $slot['time']) {
        throw ValidationException::withMessages(['service' => 'Check the start time and published availability in Sanity.']);
    }
    validateSlotCapacity($type, $slot['quantity']);
    checkSessionConflicts($start, $slot['minutes'], $type);
    datedCreateEntry($schedule, $start, $slot, $type);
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
    $friday = match ($day->dayOfWeek) {
        5 => $day,
        6, 0 => $day->previous(CarbonImmutable::FRIDAY),
        default => $day->next(CarbonImmutable::FRIDAY),
    };
    $last = $day->dayOfWeek === 0 ? $day : $day->next(CarbonImmutable::SUNDAY);
    $days = [];
    for ($cursor = $day; $cursor->lte($last) && count($days) < 3; $cursor = $cursor->addDay()) {
        $days[$cursor->toDateString()] = [];
    }
    foreach (datedEntriesBetween($day, $cursor, includeClosed: true)->get() as $event) {
        $date = datedEventDay($event)->toDateString();
        $days[$date][] = [$event, datedSold($event, $date)];
    }
    $library = manageTemplate();
    $selected = $request->query('template', $library['default']);
    abort_unless(is_string($selected) && isset($library['templates'][$selected]), 404);
    $panel = $request->query('panel');
    $panel = in_array($panel, ['templates', 'discounts'], true) ? $panel : 'schedule';
    $scheduled = [];
    if ($panel === 'schedule') {
        $month = $day->startOfMonth();
        $starts = datedEntriesBetween($month, $month->addMonth(), includeClosed: true)
            ->select('events.starts_at')->toBase()->pluck('events.starts_at');
        foreach ($starts as $start) {
            $scheduled[CarbonImmutable::parse($start, 'UTC')->setTimezone(BOOKING_TIMEZONE)->toDateString()] = true;
        }
    }

    return response()
        ->view('hot-rocks-bookings::manage', [
            ...ownerOrders($days),
            'panel' => $panel, 'scheduled' => $scheduled,
            'day' => $day, 'days' => $days, 'friday' => $friday, 'today' => $today,
            'canCreateWeekend' => $friday->gte($today) && !manageWeekendHasEntries($friday),
            'manual' => DB::table('hot_rocks_manual')->whereIn('event_id', collect($days)->flatten(1)->map(fn ($row) => $row[0]->id))
                ->where('cancelled', false)->get()->groupBy('event_id'),
            'types' => datedTicketTypes(), 'library' => $library, 'selected' => $selected, 'template' => $library['templates'][$selected],
        ])
        ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
}

function updateManageBookings(Request $request)
{
    abort_unless(canManageDatedBookings($request->user()), 403);
    abort_unless(datedInventoryEnabled(), 503);
    $action = $request->validate(['action' => ['required', 'in:online,block,release,manual,received,cancel-manual,remove,discount,weekend,create,close-date,open-date,close-weekend,open-weekend,edit,visibility,template-save,template-remove,copy-template,default-template']])['action'];
    $day = manageDate('date', $request->input('date'));
    // Read Sanity before the lock so a network timeout cannot hold up checkout.
    datedTicketTypes();

    if ($action === 'online') {
        require_once __DIR__.'/checkout.php';
        require_once __DIR__.'/final-checkout.php';
        $message = ownerOnlineAction($request);
        return redirect()->route('hot-rocks.manage', ['date'=>$day->toDateString()])->with('hot-rocks-status', $message);
    }

    try {
        $message = DB::transaction(static function () use ($request, $action, $day): string {
            $schedule = lockDatedSchedule();
            $library = manageTemplate();
            $selected = $request->input('template', $library['default']);
            if (!is_string($selected) || !isset($library['templates'][$selected])) {
                throw ValidationException::withMessages(['template' => 'Select an existing template.']);
            }
            $template = $library['templates'][$selected];
            if ($action === 'copy-template') {
                $name = $request->validate(['name' => ['required','string','max:60','regex:/^[A-Za-z][A-Za-z0-9 _-]*$/']])['name'];
                if (isset($library['templates'][$name])) {
                    throw ValidationException::withMessages(['name' => 'Choose a different template name.']);
                }
                $library['templates'][$name] = $template;
                saveTemplates($library);
                return 'Template copied.';
            }
            if ($action === 'default-template') {
                $library['default'] = $selected;
                saveTemplates($library);
                return 'Default template saved.';
            }
            if ($action === 'discount') {
                return createOwnerDiscount($request);
            }
            if ($action === 'weekend') {
                if ($day->dayOfWeek !== CarbonImmutable::FRIDAY || manageWeekendHasEntries($day)) {
                    throw ValidationException::withMessages(['date' => 'Choose an empty weekend starting on a Friday.']);
                }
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
                $key = $request->validate(['key' => ['nullable', 'integer', 'min:0']])['key'] ?? null;
                if ($key !== null && !array_key_exists($key, $template)) {
                    throw ValidationException::withMessages(['key' => 'The template has changed. Reload the page.']);
                }
                if ($action === 'template-remove') {
                    unset($template[$key]);
                } else {
                    $slot = manageSlot($request);
                    validateSlotCapacity(datedTicketTypes()[$slot['service']], $slot['quantity']);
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
                $library['templates'][$selected] = array_values($template);
                saveTemplates($library);
                return 'Weekend template saved.';
            }

            $events = datedEntriesBetween($day, $day->addDay(), includeClosed: true);
            if (in_array($action, ['close-date', 'open-date', 'close-weekend', 'open-weekend'], true)) {
                if (str_ends_with($action, 'weekend')) {
                    abort_unless($day->dayOfWeek === 5, 422);
                    $events = datedEntriesBetween($day, $day->addDays(3), includeClosed: true);
                }
                $closed = str_starts_with($action, 'close');
                DB::table(DATED_SESSIONS)->whereIn('event_id', $events->get()->modelKeys())->update(['closed' => $closed]);
                return $closed ? 'Sales closed.' : 'Sales reopened.';
            }

            $id = $request->validate(['event' => ['required', 'integer']])['event'];
            $event = $events->where('events.id', $id)->firstOrFail();
            if ($action === 'manual' || $action === 'block') {
                return addOwnerBooking($request, $event, $day, $action === 'block');
            }
            if (in_array($action, ['received','cancel-manual','release'], true)) {
                $reference = $request->validate(['reference' => ['required','string']])['reference'];
                $reservation = DB::table('hot_rocks_manual')->where('reference', $reference)
                    ->where('event_id', $id)->where('cancelled', false);
                $reservation->where('payment', $action === 'release' ? '=' : '!=', 'block');
                abort_unless($reservation->exists(), 404);
                $reservation->update([$action === 'received' ? 'paid' : 'cancelled' => true]);
                if ($action === 'release') {
                    return 'Places released.';
                }
                return $action === 'received' ? 'Payment recorded.' : 'Booking cancelled. No refund was issued.';
            }
            if ($action === 'remove') {
                if (datedSold($event, $day->toDateString()) || $event->dated_legacy_event_id
                    || DB::table('sales')->where('event_id', $id)->exists()
                    || DB::table('hot_rocks_manual')->where('event_id', $id)->exists()) {
                    throw ValidationException::withMessages(['event' => 'Booking history exists. Close sales instead.']);
                }
                DB::table(DATED_SESSIONS)->where('event_id', $id)->delete();
                $event->external_id = null;
                $event->is_draft = true;
                $event->save();
                $event->delete();
                return 'Session removed.';
            }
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
            $type = datedTicketTypes()[$event->dated_service] ?? null;
            abort_unless($type, 422);
            validateSlotCapacity($type, (int) $values['quantity']);
            if ($request->has('time')) {
                if ($sold) {
                    throw ValidationException::withMessages(['time' => 'Existing bookings prevent a time change.']);
                }
                $timing = $request->validate(['time' => ['required','date_format:H:i'], 'minutes' => ['required','integer','between:15,480']]);
                $start = $day->setTimeFromTimeString($timing['time']);
                checkSessionConflicts($start, (int) $timing['minutes'], $type, $event->id);
                $event->starts_at = $start->utc()->toDateTimeString();
                $event->duration = (int) $timing['minutes'] / 60;
                $event->save();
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

    $editingTemplate = in_array($action, ['template-save', 'template-remove', 'copy-template', 'default-template'], true);
    return redirect()->route('hot-rocks.manage', [
        'date' => $day->toDateString(),
        'template' => $action === 'copy-template' ? $request->input('name') : $request->input('template'),
        'panel' => $editingTemplate ? 'templates' : ($action === 'discount' ? 'discounts' : 'schedule'),
    ])->with('hot-rocks-status', $message);
}
