<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage bookings · The Hot Rocks Sauna</title>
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
        .month { display: grid; grid-template-columns: repeat(7,minmax(0,1fr)); gap: .25rem; margin-block: 1rem; text-align:center; }
        .month a { padding-block: .6rem; background: white; }
        .month [aria-current] { color:white; background:#205342; }
        .month span { color:#666; }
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
        <h2 id="bookings-date">{{ $day->format('F Y') }}</h2>
        <div class="month" aria-label="Calendar">
            @foreach (['Mo','Tu','We','Th','Fr','Sa','Su'] as $label)<strong>{{ $label }}</strong>@endforeach
            @for ($i = 1; $i < $day->startOfMonth()->isoWeekday(); $i++)<span></span>@endfor
            @for ($i = 1; $i <= $day->daysInMonth; $i++)
                @php($cell = $day->startOfMonth()->addDays($i - 1))
                @if ($cell->lt($today) || $cell->gt($today->addYear()))
                    <span>{{ $i }}</span>
                @else
                    <a href="?date={{ $cell->toDateString() }}&amp;template={{ urlencode($selected) }}" @if($cell->isSameDay($day)) aria-current="date" @endif>{{ $i }}</a>
                @endif
            @endfor
        </div>
        <div class="line">
            <form method="get" action="{{ route('hot-rocks.manage') }}" class="actions">
                <label>Date <input name="date" type="date" value="{{ $day->toDateString() }}" min="{{ $today->toDateString() }}" required></label>
                <label>Weekend template
                    <select name="template">
                        @foreach (array_keys($library['templates']) as $name)
                            <option @selected($selected === $name)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <button>View date</button>
            </form>
            <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                @csrf
                <input type="hidden" name="template" value="{{ $selected }}">
                <input type="hidden" name="date" value="{{ $friday->toDateString() }}">
                <button class="primary" name="action" value="weekend" @disabled(!$canCreateWeekend || !$template)>
                    Create weekend · {{ $friday->format('j M') }}
                </button>
            </form>
        </div>
        @if (!$canCreateWeekend && $friday->gte($today))
            <form method="post" class="actions" action="{{ route('hot-rocks.manage.update') }}">
                @csrf
                <input type="hidden" name="template" value="{{ $selected }}">
                <input type="hidden" name="date" value="{{ $friday->toDateString() }}">
                <button name="action" value="close-weekend">Close weekend sales</button>
                <button name="action" value="open-weekend">Reopen all weekend sales</button>
            </form>
        @endif
        @if (!$canCreateWeekend)
            <p class="muted">Choose an empty Friday–Sunday to create a weekend. You can add individual sessions below.</p>
        @endif
    </section>

    @foreach ($days as $date => $entries)
        <section aria-labelledby="day-{{ $date }}">
            <div class="line">
                <h2 id="day-{{ $date }}">{{ \Carbon\CarbonImmutable::parse($date)->format('l j F') }}</h2>
                @if ($entries)
                    <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                        @csrf
                <input type="hidden" name="template" value="{{ $selected }}">
                        <input type="hidden" name="date" value="{{ $date }}">
                        <button name="action" value="close-date">Close date to new bookings</button>
                        <button name="action" value="open-date">Reopen all sales for this date</button>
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
                <input type="hidden" name="template" value="{{ $selected }}">
                                    <input type="hidden" name="date" value="{{ $date }}">
                                    <input type="hidden" name="event" value="{{ $event->id }}">
                                    <button name="action" value="visibility" aria-label="{{ $event->dated_closed ? 'Reopen' : 'Close sales for' }} {{ $event->name }}">
                                        {{ $event->dated_closed ? 'Reopen' : 'Close sales' }}
                                    </button>
                                </form>
                            </div>
                            @foreach ($online->get($event->id, collect()) as $order)
                                @php($visit = $order->visit)
                                @php($history = $visit['ownerHistory'] ?? [])
                                @php($start = $event->getStartDateTime(null, true, BOOKING_TIMEZONE))
                                @php($free = ownerFreeWindow($start->getTimestamp(), time()))
                                @php($review = isset($visit['refund']) || !empty($visit['refundRequested']))
                                <details style="overflow-wrap:anywhere">
                                    <summary>{{ $order->name }} · {{ $visit['guests'] }} guest(s) · £{{ number_format($visit['amount']/100, 2) }} · {{ ucfirst($order->status) }}</summary>
                                    <p>{{ $order->email }} · Reference {{ App\Utils\UrlUtils::encodeId($order->id) }}</p>
                                    @if ($order->discount_amount > 0)
                                        <p>Discount £{{ number_format($order->discount_amount, 2) }}</p>
                                    @endif
                                    @foreach ($history as $change)
                                        <p class="muted">{{ $change['at'] }} · {{ $change['action'] }} · {{ $change['from'] }} {{ $change['to'] ?? '' }}</p>
                                    @endforeach
                                    @if ($order->status === 'paid' && ($review || $start->isFuture()))
                                        <p>Free cancellation until {{ $start->copy()->utc()->subHours(24)->setTimezone(BOOKING_TIMEZONE)->format('j M Y H:i T') }}</p>
                                        @if ($review)
                                            <p>Refund status: {{ $visit['refund']['state'] ?? 'unverified' }}. A confirmed full refund releases the places.</p>
                                        @endif
                                        @foreach ($review ? ['check'] : ($free ? ['move','refund'] : ['keep']) as $operation)
                                            <details>
                                                @php($label = match ($operation) { 'move'=>'Change booking', 'refund'=>$visit['amount'] ? 'Cancel and refund £'.number_format($visit['amount']/100,2) : 'Cancel free booking', 'keep'=>'Cancel without refund', default=>'Check refund and complete cancellation' })
                                                <summary>{{ $label }}</summary>
                                                <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                                                    @csrf
                                                    <input type="hidden" name="date" value="{{ $date }}">
                                                    <input type="hidden" name="event" value="{{ $event->id }}">
                                                    <input type="hidden" name="order" value="{{ $order->id }}">
                                                    <input type="hidden" name="version" value="{{ count($history) }}">
                                                    <input type="hidden" name="amount" value="{{ $visit['amount'] }}">
                                                    <input type="hidden" name="operation" value="{{ $operation }}">
                                                    @if ($operation === 'move')
                                                        <label>New start · same service and price
                                                            <select required name="target">
                                                                <option value="">Choose a start</option>
                                                                @foreach ($targets[$event->dated_service] ?? [] as $target)
                                                                    @if ($target->id != $event->id && $target->tickets->sole()->price == $ticket->price)
                                                                        <option value="{{ $target->id }}">{{ $target->getStartDateTime(null,true,BOOKING_TIMEZONE)->format('D j M Y H:i T') }}</option>
                                                                    @endif
                                                                @endforeach
                                                            </select>
                                                        </label>
                                                        <p>Availability is checked when you confirm. The original payment stays with the booking.</p>
                                                    @elseif ($operation === 'keep')
                                                        <p>Late cancellation. No money or voucher use will be returned.</p>
                                                    @else
                                                        <p>Any fixed voucher use will be restored with the original expiry. Card refunds are limited to the amount paid.</p>
                                                    @endif
                                                    <label><input style="width:auto;min-height:auto" type="checkbox" name="confirm" required value="1"> I confirm this action for {{ $order->name }}.</label>
                                                    <button name="action" value="online">{{ $label }}</button>
                                                </form>
                                            </details>
                                        @endforeach
                                    @endif
                                </details>
                            @endforeach
                            @php($reservations = $manual->get($event->id, collect()))
                            @php($blocks = $reservations->where('payment', 'block'))
                            <details>
                                <summary>Reserve places @if($blocks->isNotEmpty()) · {{ $blocks->sum('guests') }} reserved @endif</summary>
                                <p>For guests booked elsewhere. These places count towards shared capacity until released. No payment or email.</p>
                                @foreach ($blocks as $block)
                                    <form method="post" class="actions" action="{{ route('hot-rocks.manage.update') }}">
                                        @csrf
                                        <input type="hidden" name="date" value="{{ $date }}">
                                        <input type="hidden" name="event" value="{{ $event->id }}">
                                        <input type="hidden" name="reference" value="{{ $block->reference }}">
                                        <span style="overflow-wrap:anywhere">{{ $block->guests }} {{ (int) $block->guests === 1 ? 'guest' : 'guests' }} {{ $block->name }}</span>
                                        <button name="action" value="release">Release places</button>
                                    </form>
                                @endforeach
                                <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                                    @csrf
                                    <input type="hidden" name="date" value="{{ $date }}">
                                    <input type="hidden" name="event" value="{{ $event->id }}">
                                    <input type="hidden" name="reference" value="{{ Illuminate\Support\Str::uuid() }}">
                                    <div class="fields">
                                        <label>Guests <input type="number" name="guests" min="1" max="500" required></label>
                                        <label>Reference (optional) <input name="label" maxlength="80" placeholder="Excel row"></label>
                                    </div>
                                    <button name="action" value="block">Reserve places</button>
                                </form>
                            </details>
                            <details>
                                <summary>Manual bookings</summary>
                                @foreach ($reservations->where('payment', '!=', 'block') as $reservation)
                                    <form method="post" class="actions" action="{{ route('hot-rocks.manage.update') }}">
                                        @csrf
                                        <input type="hidden" name="date" value="{{ $date }}">
                                        <input type="hidden" name="event" value="{{ $event->id }}">
                                        <input type="hidden" name="reference" value="{{ $reservation->reference }}">
                                        <span>{{ $reservation->name }} · {{ $reservation->guests }} guests · £{{ number_format($reservation->amount / 100, 2) }} · {{ $reservation->paid ? 'Paid' : 'Due' }} ({{ $reservation->payment }})</span>
                                        @unless ($reservation->paid)<button name="action" value="received">Mark paid</button>@endunless
                                        <button name="action" value="cancel-manual">Cancel without refund</button>
                                    </form>
                                @endforeach
                                @unless ($event->dated_closed)
                                    <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                                        @csrf
                                        <input type="hidden" name="date" value="{{ $date }}">
                                        <input type="hidden" name="event" value="{{ $event->id }}">
                                        <input type="hidden" name="reference" value="{{ Illuminate\Support\Str::uuid() }}">
                                        <div class="fields">
                                            <label>Name <input name="name" required maxlength="100"></label>
                                            <label>Email <input type="email" name="email" required maxlength="200"></label>
                                            <label>Guests <input type="number" min="1" name="guests" required></label>
                                            <label>Payment <select name="payment"><option value="on-site">Due on site</option><option value="cash">Cash received</option><option value="transfer">Transfer received</option></select></label>
                                        </div>
                                        <button name="action" value="manual">Record booking</button>
                                    </form>
                                @endunless
                                <a href="{{ route('sales', ['event_id' => $event->hashedId()]) }}">Online sales</a>
                            </details>
                            <details>
                                <summary>Edit session</summary>
                                <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                                    @csrf
                <input type="hidden" name="template" value="{{ $selected }}">
                                    <input type="hidden" name="date" value="{{ $date }}">
                                    <input type="hidden" name="event" value="{{ $event->id }}">
                                    <div class="fields">
                                        @if (!$sold)
                                            <label>Start time <input type="time" name="time" required value="{{ $event->getStartDateTime(null, true, BOOKING_TIMEZONE)->format('H:i') }}"></label>
                                            <label>Minutes <input type="number" name="minutes" required min="15" max="480" value="{{ $event->durationInMinutes() }}"></label>
                                        @endif
                                        <label>Price (£) <input name="price" type="number" min="0.30" max="10000" step="0.01" value="{{ number_format($ticket->price, 2, '.', '') }}" required></label>
                                        <label>Tickets <input name="quantity" type="number" min="{{ max(1, $sold) }}" max="500" value="{{ $ticket->quantity }}" required></label>
                                    </div>
                                    <div class="actions">
                                        <button name="action" value="edit">Save session</button>
                                        @if (!$sold && $event->dated_closed)<button name="action" value="remove" formnovalidate>Delete unused session</button>@endif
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
                <summary>Add session or event</summary>
                <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                    @csrf
                <input type="hidden" name="template" value="{{ $selected }}">
                    <input type="hidden" name="date" value="{{ $date }}">
                    @include('hot-rocks-bookings::slot-fields', ['slot' => [], 'isTemplate' => false])
                    <button class="primary" name="action" value="create">Publish session</button>
                </form>
            </details>
        </section>
    @endforeach

    <details>
        <summary>Create discount</summary>
        <form method="post" action="{{ route('hot-rocks.manage.update') }}">
            @csrf
            <input type="hidden" name="date" value="{{ $day->toDateString() }}">
            <div class="fields">
                <label>Code <input name="code" required maxlength="50"></label>
                <label>Type <select name="kind"><option value="percentage">Percentage</option><option value="fixed">GBP off order</option></select></label>
                <label>Amount <input name="amount" type="number" min="0.01" step="0.01" required></label>
                <label>GBP voucher uses (default 1, percentages unlimited) <input name="limit" type="number" min="1" max="100000"></label>
                <label>Expiry <input name="expires" type="date"></label>
            </div>
            <label>Apply to <select name="scope"><option value="all">All bookings</option><option value="service">Session type</option><option value="entry">One start</option><option value="range">Visit date range</option></select></label>
            <div class="fields">
                <label>Session types (choose one or more) <select name="service[]" multiple>@foreach ($types as $id => $type)<option value="{{ $id }}">{{ $type['name'] }}</option>@endforeach</select></label>
                <label>One start <select name="entry"><option value="">Choose start</option>
                    @foreach ($days as $date => $entries)
                        @foreach ($entries as [$event])
                            <option value="{{ $event->id }}">{{ $date }} {{ $event->getStartDateTime(null, true, BOOKING_TIMEZONE)->format('H:i') }} {{ $event->name }}</option>
                        @endforeach
                    @endforeach
                </select></label>
                <label>From <input type="date" name="from"></label>
                <label>Through <input type="date" name="until"></label>
            </div>
            <button name="action" value="discount">Save discount</button>
        </form>
    </details>
    <section aria-labelledby="template-heading">
        <h2 id="template-heading">Weekend templates · {{ $selected }}</h2>
        <form class="actions" method="post" action="{{ route('hot-rocks.manage.update') }}">
            @csrf
                <input type="hidden" name="template" value="{{ $selected }}">
            <input type="hidden" name="date" value="{{ $day->toDateString() }}">
            <label>New template name <input name="name" maxlength="60" required></label>
            <button name="action" value="copy-template">Save a copy</button>
            @if ($selected !== $library['default'])
                <button name="action" value="default-template" formnovalidate>Make default</button>
            @endif
        </form>
        <p>Changes apply when you create a new weekend.</p>
        @foreach ($template as $index => $slot)
            <details>
                <summary>{{ [5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday'][$slot['day']] }} {{ $slot['time'] }} · {{ $types[$slot['service']]['name'] ?? $slot['service'] }}</summary>
                <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                    @csrf
                <input type="hidden" name="template" value="{{ $selected }}">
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
                <input type="hidden" name="template" value="{{ $selected }}">
                <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                @include('hot-rocks-bookings::slot-fields', ['slot' => [], 'isTemplate' => true])
                <button name="action" value="template-save">Add template session</button>
            </form>
        </details>
    </section>
</main>
<script src="{{ route('hot-rocks.defaults') }}" defer></script>
</body>
</html>
