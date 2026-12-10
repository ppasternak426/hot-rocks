<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage bookings · Hot Rocks Sauna</title>
    <style>
        :root { color-scheme: light; color: #242824; background: #f7f7f4; font: 1rem/1.5 system-ui, sans-serif; }
        body { margin: 0; }
        main { box-sizing: border-box; max-width: 60rem; margin: auto; padding: 1.5rem 1rem 4rem; }
        h1 { margin: 0.6rem 0 1.2rem; font-size: 2rem; }
        h2 { margin: 0 0 0.75rem; font-size: 1.25rem; }
        h3 { margin: 0; font-size: 1rem; }
        p { max-width: 65ch; margin: 0.4rem 0 0.8rem; }
        section { border-top: 1px solid #c0c5bf; padding: 1.4rem 0; }
        form { margin: 0; }
        label { display: grid; gap: 0.2rem; font-weight: 600; }
        a { color: #205342; text-underline-offset: 0.18em; }
        input, select, button { box-sizing: border-box; min-height: 2.75rem; max-width: 100%; padding: 0.35rem 0.6rem; border: 1px solid #737d75; border-radius: 0.25rem; font: inherit; }
        input, select { background: white; color: inherit; width: 100%; }
        button { background: white; color: #233b30; cursor: pointer; font-weight: 650; }
        button.primary { color: white; background: #254b3b; border-color: #254b3b; }
        button:hover:not(:disabled) { box-shadow: inset 0 0 0 1px currentColor; }
        button:disabled { opacity: 0.62; cursor: default; }
        :focus-visible { outline: 3px solid #177b60; outline-offset: 3px; }
        .line, .actions { display: flex; flex-wrap: wrap; align-items: end; gap: 0.6rem 1rem; }
        .line { justify-content: space-between; }
        .fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 8rem), 1fr)); gap: 0.75rem; margin: 0.75rem 0; }
        .entries { list-style: none; padding: 0; margin: 0.75rem 0 0; }
        .entry, details { padding: 0.75rem 0; border-top: 1px solid #d5dad3; }
        .entry details { border: 0; padding-bottom: 0; }
        summary { width: fit-content; padding: 0.3rem 0; cursor: pointer; font-weight: 600; }
        .status { padding: 0.7rem 0.85rem; background: #e3eee6; }
        .errors { padding: 0.7rem 0.85rem; background: #f5e6e2; color: #712b23; }
        .errors ul { margin: 0.3rem 0; padding-left: 1.4rem; }
        .muted { color: #4b554d; }
    </style>
</head>
<body>
<main>
    <nav aria-label="Event Schedule"><a href="{{ route('home') }}">Event Schedule dashboard</a></nav>
    <h1>Manage bookings</h1>
    @if (session('hot-rocks-status'))
        <p class="status" role="status">{{ session('hot-rocks-status') }}</p>
    @endif
    @if ($errors->any())
        <div class="errors" role="alert">
            <strong>Check the booking details</strong>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    <section aria-labelledby="bookings-date">
        <h2 id="bookings-date">Calendar</h2>
        <div class="line">
            <form method="get" action="{{ route('hot-rocks.manage') }}" class="actions">
                <label>Date <input name="date" type="date" value="{{ $day->toDateString() }}" min="{{ $today->toDateString() }}" required></label>
                <button>View date</button>
            </form>
            <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                @csrf
                <input type="hidden" name="date" value="{{ $friday->toDateString() }}">
                <button class="primary" name="action" value="weekend" @disabled(!$canCreateWeekend || !$template)>
                    Create weekend · {{ $friday->format('j M') }}
                </button>
            </form>
        </div>
        @if (!$canCreateWeekend)
            <p class="muted">Choose an empty Friday–Sunday to create a weekend. You can add individual sessions below.</p>
        @endif
    </section>

    @foreach ($days as $date => $entries)
        <section aria-labelledby="day-{{ $date }}">
            <div class="line">
                <h2 id="day-{{ $date }}">{{ \Carbon\CarbonImmutable::parse($date)->format('l j F') }}</h2>
                @if (collect($entries)->contains(fn ($entry) => !$entry[0]->dated_closed))
                    <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                        @csrf
                        <input type="hidden" name="date" value="{{ $date }}">
                        <button name="action" value="close-date">Close date to new bookings</button>
                    </form>
                @endif
            </div>
            @if ($entries)
                <ul class="entries">
                    @foreach ($entries as [$event, $sold])
                        @php($ticket = $event->tickets->sole())
                        <li class="entry">
                            <div class="line">
                                <div>
                                    <h3>{{ $event->getStartDateTime(null, true, BOOKING_TIMEZONE)->format('H:i') }} · {{ $event->name }}</h3>
                                    <p class="muted">
                                        £{{ number_format($ticket->price, 2) }} per ticket · {{ $sold }}/{{ $ticket->quantity }} booked or held
                                        @if ($event->dated_closed) · Closed to new bookings @endif
                                    </p>
                                </div>
                                <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                                    @csrf
                                    <input type="hidden" name="date" value="{{ $date }}">
                                    <input type="hidden" name="event" value="{{ $event->id }}">
                                    <button name="action" value="visibility" aria-label="{{ $event->dated_closed ? 'Reopen' : ($sold ? 'Close sales for' : 'Remove') }} {{ $event->name }}">
                                        {{ $event->dated_closed ? 'Reopen' : ($sold ? 'Close sales' : 'Remove from booking') }}
                                    </button>
                                </form>
                            </div>
                            <details>
                                <summary>Edit price and quantity</summary>
                                <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                                    @csrf
                                    <input type="hidden" name="date" value="{{ $date }}">
                                    <input type="hidden" name="event" value="{{ $event->id }}">
                                    <div class="fields">
                                        <label>Price (£) <input name="price" type="number" min="0.30" max="10000" step="0.01" value="{{ number_format($ticket->price, 2, '.', '') }}" required></label>
                                        <label>Tickets <input name="quantity" type="number" min="{{ max(1, $sold) }}" max="500" value="{{ $ticket->quantity }}" required></label>
                                    </div>
                                    <div class="actions">
                                        <button name="action" value="edit">Save session</button>
                                        <a href="{{ route('event.edit', ['subdomain' => SHARED_SCHEDULE, 'hash' => $event->hashedId()]) }}">Open Event Schedule editor</a>
                                        @if ($event->dated_legacy_event_id && $sold > 0)
                                            <a href="{{ route('sales', ['event_id' => \App\Utils\UrlUtils::encodeId($event->dated_legacy_event_id)]) }}">Original sales</a>
                                        @endif
                                    </div>
                                </form>
                            </details>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="muted">No ticketed sessions on this date.</p>
            @endif
            <details>
                <summary>Add a session</summary>
                <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                    @csrf
                    <input type="hidden" name="date" value="{{ $date }}">
                    @include('hot-rocks-bookings::slot-fields', ['slot' => [], 'isTemplate' => false])
                    <button class="primary" name="action" value="create">Publish session</button>
                </form>
            </details>
        </section>
    @endforeach

    <section aria-labelledby="template-heading">
        <h2 id="template-heading">Weekend template</h2>
        <p>Changes apply when you create a new weekend.</p>
        @foreach ($template as $index => $slot)
            <details>
                <summary>{{ [5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday'][$slot['day']] }} {{ $slot['time'] }} · {{ $types[$slot['service']]['name'] ?? $slot['service'] }}</summary>
                <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                    @csrf
                    <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                    <input type="hidden" name="key" value="{{ $index }}">
                    @include('hot-rocks-bookings::slot-fields', ['slot' => $slot, 'isTemplate' => true])
                    <div class="actions">
                        <button name="action" value="template-save">Save template session</button>
                        <button name="action" value="template-remove" formnovalidate>Remove from template</button>
                    </div>
                </form>
            </details>
        @endforeach
        <details>
            <summary>Add to template</summary>
            <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                @csrf
                <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                @include('hot-rocks-bookings::slot-fields', ['slot' => [], 'isTemplate' => true])
                <button name="action" value="template-save">Add template session</button>
            </form>
        </details>
    </section>
</main>
</body>
</html>
