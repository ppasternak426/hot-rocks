<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage bookings · The Hot Rocks Sauna</title>
    <style>
        :root {
          font:
            1rem/1.45 system-ui,
            sans-serif;
          color: #202e27;
          background: #f5f6f2;
          --ink: #174b3c;
          --rule: #d6ded7;
          --soft: #edf3ee;
          font-variant-numeric: tabular-nums;
        }
        * {
          box-sizing: border-box;
          min-width: 0;
          overflow-wrap: anywhere;
          scroll-margin-top: 7rem;
        }
        body,
        h1,
        h2,
        h3,
        h4,
        ul {
          margin: 0;
        }
        main {
          max-width: 79rem;
          margin: auto;
          padding: 1.75rem clamp(1rem, 3vw, 2.5rem) 5rem;
        }
        h1 {
          font-size: clamp(1.6rem, 3vw, 2.1rem);
          letter-spacing: -0.03em;
        }
        h2 {
          font-size: 1.4rem;
          letter-spacing: -0.02em;
        }
        h3 {
          font-size: 1.06rem;
        }
        h4 {
          margin: 0.85rem 0 0.4rem;
          font-size: 0.92rem;
        }
        a,
        summary {
          color: var(--ink);
          font-weight: 620;
          text-underline-offset: 0.2em;
        }
        a:hover,
        summary:hover {
          color: #08634c;
        }
        p {
          max-width: 65ch;
          margin: 0.7rem 0;
        }
        nav,
        .line,
        .actions,
        .choices {
          display: flex;
          gap: 0.6rem 1rem;
          align-items: center;
          flex-wrap: wrap;
        }
        .line {
          justify-content: space-between;
        }
        nav {
          margin: 1rem 0 1.5rem;
          border-bottom: 1px solid #bac8c0;
          gap: 1.65rem;
        }
        nav a,
        .choices a {
          display: flex;
          align-items: center;
          min-height: 48px;
          text-decoration: none;
          border-bottom: 3px solid transparent;
          color: #4b5c53;
        }
        nav [aria-current],
        nav a:hover {
          color: var(--ink);
          border-color: currentColor;
        }
        .workspace {
          display: grid;
          grid-template-columns: 21rem minmax(0, 1fr);
          gap: clamp(1rem, 3vw, 2.5rem);
          align-items: start;
        }
        aside,
        .library,
        .entry,
        .tools details[open] {
          background: white;
          border: 1px solid var(--rule);
          border-radius: 12px;
          padding: 1.1rem;
        }
        aside {
          padding-block: 0.75rem;
        }
        .months,
        .month {
          display: grid;
          grid-template-columns: repeat(7, 1fr);
          text-align: center;
          align-items: center;
        }
        .months {
          grid-template-columns: 44px 1fr 44px;
          margin-bottom: 0.6rem;
        }
        .months h2 {
          font-size: 1.1rem;
        }
        .months a {
          font-size: 1.65rem;
        }
        .month strong,
        .muted,
        .legend,
        .history,
        .capacity,
        .slot span {
          font-size: 0.89rem;
          color: #526159;
        }
        .month strong {
          margin-bottom: 0.4rem;
        }
        .month a,
        .months a,
        .month span {
          display: grid;
          place-items: center;
          position: relative;
          text-decoration: none;
          height: 44px;
          border-radius: 8px;
        }
        .month span {
          color: #838982;
        }
        .month a:hover,
        .months a:hover,
        summary:hover,
        .choices a:hover {
          background: var(--soft);
        }
        .scheduled:after {
          content: "";
          position: absolute;
          bottom: 4px;
          width: 5px;
          height: 5px;
          border-radius: 50%;
          background: currentColor;
        }
        .today {
          border: 1px solid var(--ink);
        }
        .month [aria-current],
        .choices [aria-current] {
          background: var(--ink);
          color: white;
        }
        .legend {
          margin: 0.6rem 0;
        }
        aside details,
        .slot,
        .person {
          border-top: 1px solid var(--rule);
        }
        .day {
          position: sticky;
          top: 0;
          z-index: 2;
          background: #f5f6f2;
          padding: 0.65rem 0;
          border-bottom: 1px solid var(--rule);
        }
        .day span {
          font-size: 0.9rem;
          color: #45574e;
        }
        .tools,
        .controls {
          display: flex;
          gap: 0 1.2rem;
          align-items: center;
          flex-wrap: wrap;
        }
        .tools {
          margin: 0.4rem 0 0.7rem;
        }
        .tools details:first-child:not([open]) summary {
          background: var(--ink);
          color: white;
          padding-inline: 0.85rem;
          border-radius: 7px;
        }
        .entries {
          padding: 0;
          list-style: none;
        }
        .entry {
          margin-bottom: 1rem;
          padding-bottom: 0.5rem;
        }
        .session {
          display: grid;
          grid-template-columns: 4rem 1fr auto;
          gap: 0.25rem 0.8rem;
        }
        time {
          white-space: nowrap;
          font-size: 1.15rem;
          font-weight: 720;
          color: var(--ink);
        }
        .capacity {
          text-align: right;
        }
        .capacity strong,
        .capacity b {
          display: block;
          color: var(--ink);
        }
        .capacity strong {
          font-size: 1.02rem;
        }
        summary {
          cursor: pointer;
          min-height: 44px;
          padding: 0.65rem 0;
        }
        details[open] {
          padding-bottom: 0.8rem;
        }
        .controls {
          margin-top: 0.75rem;
          border-top: 1px solid var(--rule);
          font-size: 0.91rem;
        }
        .controls > form {
          margin-left: auto;
        }
        .controls button[value="visibility"] {
          border: 0;
        }
        .controls details[open],
        .tools details[open] {
          width: 100%;
        }
        .person > summary,
        .slot summary {
          display: grid;
          grid-template-columns: 1rem minmax(0, 1fr) 10rem 5rem 8rem;
          align-items: center;
          gap: 0.55rem;
          font-weight: 450;
          font-size: 0.92rem;
          color: inherit;
        }
        .person > summary::-webkit-details-marker,
        .slot summary::-webkit-details-marker {
          display: none;
        }
        .person > summary:before,
        .slot summary:before {
          content: "›";
          font-size: 1.25rem;
          line-height: 1;
          text-align: center;
        }
        .person[open] > summary:before,
        .slot[open] summary:before {
          transform: rotate(90deg);
        }
        .person > summary b {
          text-align: right;
        }
        .person > summary strong {
          overflow-wrap: anywhere;
        }
        .person .reference {
          display: block;
          font-weight: 500;
          font-size: 0.875rem;
          user-select: all;
        }
        .history > summary strong {
          font-weight: 500;
        }
        .person[open] {
          background: #f6f9f6;
          padding-inline: 0.75rem;
        }
        .paid {
          color: #106240;
        }
        .warning,
        .capacity .warning,
        button:is(
          [value="remove"],
          [value="cancel-manual"],
          [value="template-remove"],
          [value="release"]
        ) {
          color: #943b24;
        }
        .status,
        .errors {
          padding: 0.8rem;
          background: #dceee1;
          margin-bottom: 1rem;
        }
        .errors {
          background: #ffebe5;
          color: #742716;
        }
        label {
          display: grid;
          gap: 0.3rem;
          font-weight: 600;
        }
        label:has([type="checkbox"]) {
          display: flex;
          gap: 0.75rem;
          align-items: center;
          margin: 0.75rem 0;
        }
        input,
        select,
        button {
          font: inherit;
          min-height: 44px;
          max-width: 100%;
          border: 1px solid #819187;
          background: white;
          color: inherit;
          border-radius: 6px;
          padding: 0.5rem 0.7rem;
        }
        input,
        select {
          width: 100%;
          font-size: 1rem;
          accent-color: var(--ink);
        }
        input[type="checkbox"] {
          min-height: 22px;
          width: 22px !important;
          height: 22px;
          flex-shrink: 0;
        }
        button {
          color: var(--ink);
          cursor: pointer;
          font-weight: 620;
        }
        button:hover:not(:disabled) {
          background: var(--soft);
        }
        button:disabled {
          opacity: 0.62;
          cursor: default;
        }
        button.primary,
        button[value="discount"],
        button[value="edit"],
        button[value="template-save"],
        button[value="manual"] {
          background: var(--ink);
          color: white;
          border-color: var(--ink);
        }
        button.primary:hover:not(:disabled),
        button:is(
            [value="discount"],
            [value="edit"],
            [value="template-save"],
            [value="manual"]
          ):hover {
          background: #103328;
        }
        :focus-visible {
          outline: 3px solid #147253;
          outline-offset: 3px;
        }
        .fields {
          display: grid;
          grid-template-columns: repeat(2, minmax(0, 1fr));
          gap: 1rem;
          margin: 1rem 0;
          align-items: end;
        }
        .actions {
          align-items: end;
          margin-block: 0.6rem;
        }
        .library {
          max-width: 58rem;
          margin: auto;
          padding: clamp(1rem, 3vw, 2rem);
        }
        .library .actions {
          margin: 1.2rem 0;
        }
        .choices {
          margin: 1rem 0 2rem;
          gap: 0.5rem;
        }
        .choices a {
          border: 1px solid var(--rule);
          padding: 0.6rem 0.9rem;
          border-radius: 6px;
        }
        .weekday {
          background: var(--soft);
          padding: 0.65rem;
          margin-top: 1.4rem;
        }
        .slot summary {
          grid-template-columns: 1rem 4rem 1fr auto;
        }
        @media (min-width: 64rem) and (min-height: 45rem) {
          aside:not(:has(details[open])) {
            position: sticky;
            top: 1rem;
          }
        }
        @media (max-width: 68rem) {
          .person > summary {
            grid-template-columns: 1rem 1fr auto;
          }
          .person > summary b {
            grid-area: 1/3;
          }
          .person > summary span:first-of-type {
            grid-column: 2;
          }
          .session {
            grid-template-columns: 4rem 1fr;
          }
          .capacity {
            grid-column: 2;
            text-align: left;
          }
          .capacity strong,
          .capacity b {
            display: inline;
            margin-right: 0.3rem;
          }
        }
        .calendar-link {
          display: none;
        }
        .archive > summary {
          font-size: 0.9rem;
          color: #526159;
        }
        .archive {
          border-top: 1px solid var(--rule);
        }
        @media (max-width: 57rem) {
          .calendar-link {
            display: flex;
            align-items: center;
            min-height: 44px;
            font-size: 0.9rem;
          }
          .day .line {
            gap: 0 0.5rem;
          }
          .workspace {
            display: block;
          }
          aside {
            margin-bottom: 1rem;
          }
          .month,
          .months,
          .legend {
            max-width: 28rem;
            margin-inline: auto;
          }
        }
        @media (max-width: 40rem) {
          main {
            padding: 0.9rem 0.8rem 3rem;
          }
          header.line {
            gap: 0;
            font-size: 0.9rem;
          }
          nav {
            justify-content: space-between;
            gap: 0.2rem;
            font-size: clamp(0.77rem, 3.55vw, 0.93rem);
            margin: 0.55rem 0 0.8rem;
          }
          .entry,
          aside,
          .library {
            padding: 0.8rem;
          }
          .day h2 {
            font-size: 1.17rem;
          }
          .tools,
          .controls {
            gap: 0 0.7rem;
            font-size: 0.875rem;
          }
          .session {
            grid-template-columns: 4rem 1fr;
            column-gap: 0.45rem;
          }
          .slot summary {
            grid-template-columns: 1rem 4rem 1fr;
          }
          .slot span {
            grid-column: 2/-1;
          }
          .fields {
            grid-template-columns: 1fr;
          }
          .person > summary {
            font-size: 0.855rem;
            gap: 0.4rem;
          }
          .controls > form {
            margin-left: 0;
          }
          .controls summary,
          .tools summary {
            display: flex;
            align-items: center;
            gap: 0.35rem;
          }
          .controls summary:before,
          .tools summary:before {
            content: "+";
          }
          .controls details[open] > summary:before,
          .tools details[open] > summary:before {
            content: "−";
          }
        }
        .adjacent {
            display: flex;
            justify-content: space-between;
            font-size: .9rem;
        }
        .adjacent a {
            display: flex;
            align-items: center;
            min-height: 44px;
        }
        .adjacent a[rel="next"] { margin-left: auto; }
        #agenda { scroll-margin-top: 0; }
    </style>
</head>
<body>
<main>
    <header class="line"><h1>Manage bookings</h1><a href="{{ route('home') }}">Event Schedule dashboard</a></header>
    @php($context = ['date' => $day->toDateString(), 'template' => $selected])
    <nav aria-label="Booking tools">
        @foreach (['schedule'=>'Schedule', 'templates'=>'Weekend templates', 'discounts'=>'Discounts'] as $key => $title)
            <a href="?{{ http_build_query($context + ['panel'=>$key]) }}" @if ($panel === $key) aria-current="page" @endif>{{ $title }}</a>
        @endforeach
    </nav>
    @if (session('hot-rocks-status'))
        <p class="status" role="status">{{ session('hot-rocks-status') }}</p>
    @endif
    @if ($errors->any())
        <div class="errors" role="alert">
            <strong>Check the booking details</strong>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @if ($panel === 'schedule')
    <div class="workspace">
    <aside tabindex="-1" id="calendar" aria-label="Select a date">
        @php($prev = $day->startOfMonth()->subMonth())
        @php($next = $day->startOfMonth()->addMonth())
        <div class="months">
            @if ($prev->endOfMonth()->gte($today))
                <a aria-label="Previous month" href="?date={{ $prev->max($today)->toDateString() }}&amp;template={{ urlencode($selected) }}">‹</a>
            @else
                <span></span>
            @endif
            <h2>{{ $day->format('F Y') }}</h2>
            @if ($next->lte($today->addYear()))
                <a aria-label="Next month" href="?date={{ $next->toDateString() }}&amp;template={{ urlencode($selected) }}">›</a>
            @endif
        </div>
        <div class="month" aria-label="Calendar">
            @foreach (['Mo','Tu','We','Th','Fr','Sa','Su'] as $label)<strong>{{ $label }}</strong>@endforeach
            @for ($i = 1; $i < $day->startOfMonth()->isoWeekday(); $i++)<span></span>@endfor
            @for ($i = 1; $i <= $day->daysInMonth; $i++)
                @php($cell = $day->startOfMonth()->addDays($i - 1))
                @if ($cell->lt($today) || $cell->gt($today->addYear()))
                    <span>{{ $i }}</span>
                @else

                    @php($marked = isset($scheduled[$cell->toDateString()]))
                    <a href="?date={{ $cell->toDateString() }}&amp;template={{ urlencode($selected) }}#agenda"
                       class="{{ $marked ? 'scheduled' : '' }} {{ $cell->isSameDay($today) ? 'today' : '' }}"
                       aria-label="{{ $cell->format('l j F Y') }}{{ $marked ? ', sessions scheduled' : '' }}"
                       @if($cell->isSameDay($day)) aria-current="date" @endif>{{ $i }}</a>
                @endif
            @endfor
        </div>

        <div class="line legend"><span>● Sessions scheduled</span><a href="?date={{ $today->toDateString() }}&amp;template={{ urlencode($selected) }}#agenda">Today</a></div>
        <details><summary>Jump to date</summary>
            <form method="get" action="{{ route('hot-rocks.manage') }}" class="actions">
                <label>Date <input name="date" type="date" value="{{ $day->toDateString() }}" min="{{ $today->toDateString() }}" max="{{ $today->addYear()->toDateString() }}" required></label>

                <input type="hidden" name="template" value="{{ $selected }}">
                <button>View date</button>
            </form>

        </details>
        <details class="weekend">
            <summary>Weekend · {{ $friday->format('j M') }} – {{ $friday->addDays(2)->format('j M') }}</summary>
            <p>Friday to Sunday · {{ $friday->format('j M Y') }} – {{ $friday->addDays(2)->format('j M Y') }}</p>
            <p>Template: <strong>{{ $selected }}</strong> · <a href="?{{ http_build_query($context + ['panel'=>'templates']) }}">Change</a></p>
            <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                @csrf
                <input type="hidden" name="template" value="{{ $selected }}">
                <input type="hidden" name="date" value="{{ $friday->toDateString() }}">
                <button class="primary" name="action" value="weekend" @disabled(!$canCreateWeekend || !$template)>
                    Create weekend · {{ $friday->format('j M') }}
                </button>
            </form>
        @if (!$canCreateWeekend && $friday->gte($today))
            <p class="warning">Reopening includes individually closed sessions.</p>
            <form method="post" class="actions" action="{{ route('hot-rocks.manage.update') }}">
                @csrf
                <input type="hidden" name="template" value="{{ $selected }}">
                <input type="hidden" name="date" value="{{ $friday->toDateString() }}">
                <button name="action" value="close-weekend">Close weekend sales</button>
                <button name="action" value="open-weekend">Reopen all weekend sales</button>
            </form>
        @endif
        @if (!$canCreateWeekend)
            <p class="muted">Choose an empty Friday–Sunday to create a weekend. Use Add session or event for individual starts.</p>
        @endif

        </details>
    </aside>
    @php($date = $day->toDateString())
    @php($entries = $days[$date])
    <section id="agenda" tabindex="-1" aria-labelledby="day-{{ $date }}">
        <div class="day">
            <div class="line"><h2 id="day-{{ $date }}">{{ $day->format('l j F Y') }}</h2><a class="calendar-link" href="#calendar">Change date</a></div>
            <span>{{ count($entries) }} {{ count($entries) === 1 ? 'session' : 'sessions' }} · Local time in Northern Ireland</span>
        </div>
        <div class="adjacent">
            @if ($day->gt($today))
                <a rel="prev" href="?date={{ $day->subDay()->toDateString() }}&amp;template={{ urlencode($selected) }}#agenda">← {{ $day->subDay()->format('D j M') }}</a>
            @endif
            @if ($day->lt($today->addYear()))
                <a rel="next" href="?date={{ $day->addDay()->toDateString() }}&amp;template={{ urlencode($selected) }}#agenda">{{ $day->addDay()->format('D j M') }} →</a>
            @endif
        </div>
        <div class="tools">
            <details>
                <summary>Add session or event · {{ $day->format('j M') }}</summary>
                <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                    @csrf
                <input type="hidden" name="template" value="{{ $selected }}">
                    <input type="hidden" name="date" value="{{ $date }}">
                    @include('hot-rocks-bookings::slot-fields', ['slot' => [], 'isTemplate' => false])
                    <button class="primary" name="action" value="create">Publish session</button>
                </form>
            </details>

            @if ($entries)
            <details>
                <summary>Day sales · {{ $day->format('j M') }}</summary>
                <p class="warning">Applies to every session on {{ $day->format('l j F Y') }}, including individually closed sessions.</p>
                    <form class="actions" method="post" action="{{ route('hot-rocks.manage.update') }}">
                        @csrf
                <input type="hidden" name="template" value="{{ $selected }}">
                        <input type="hidden" name="date" value="{{ $date }}">
                        <button name="action" value="close-date">Close date to new bookings</button>
                        <button name="action" value="open-date">Reopen all sales for this date</button>
                    </form>

            </details>
            @endif
        </div>
            @if ($entries)
                <ul class="entries">
                    @foreach ($entries as [$event, $sold])
                        @php($ticket = $event->tickets->sole())

                        @php($time = $event->getStartDateTime(null, true, BOOKING_TIMEZONE)->format('H:i'))
                        <li class="entry">
                            <div class="session">
                                <time>{{ $time }}</time>
                                <div>
                                    <h3>{{ $event->name }}</h3>
                                    <div class="muted">{{ $event->durationInMinutes() }} min · £{{ number_format($ticket->price, 2) }} per ticket</div>
                                </div>
                                <div class="capacity">
                                    <strong>{{ $sold }} / {{ $ticket->quantity }}</strong> booked or held
                                    @if ($event->dated_closed)<b class="warning">Sales closed</b>@endif
                                </div>
                            </div>
                            @php($reservations = $manual->get($event->id, collect()))
                            @php($blocks = $reservations->where('payment', 'block'))

                            @php($people = $reservations->where('payment', '!=', 'block'))
                            {{-- Abandoned checkouts have no owner cancellation or refund. --}}
                            @php([$active, $past] = $online->get($event->id, collect())->partition(fn ($item) => $item->status === 'paid'))
                            @php($past = $past->filter(fn ($item) => $item->status === 'refunded' || !empty($item->visit['ownerHistory']) || isset($item->visit['refund'])))
                            @if ($active->isNotEmpty() || $people->isNotEmpty())
                                <h4>Guest list · {{ $time }} · {{ $day->format('j M') }}</h4>
                            @endif
                            @foreach ($people as $reservation)
                                <details class="person">
                                    <summary><strong>{{ $reservation->name }}<small class="reference">Ref {{ $reservation->reference }}</small></strong><span>Manual · {{ $reservation->guests }} {{ (int) $reservation->guests === 1 ? 'guest' : 'guests' }}</span><span>£{{ number_format($reservation->amount / 100, 2) }}</span><b class="{{ $reservation->paid ? 'paid' : 'warning' }}">{{ $reservation->paid ? 'Paid' : 'Due' }}</b></summary>
                                    <form method="post" class="actions" action="{{ route('hot-rocks.manage.update') }}">
                                        @csrf
                                        <input type="hidden" name="date" value="{{ $date }}">
                                        <input type="hidden" name="event" value="{{ $event->id }}">
                                        <input type="hidden" name="reference" value="{{ $reservation->reference }}">
                                        <span>Payment · {{ $reservation->payment }}</span>
                                        @unless ($reservation->paid)<button name="action" value="received">Mark paid</button>@endunless
                                        <button name="action" value="cancel-manual">Cancel without refund</button>
                                    </form>

                                </details>
                            @endforeach
                            @foreach ([$active, $past] as $archived => $group)
                                @if ($archived && $group->isNotEmpty())
                                    <details class="archive">
                                        <summary>Booking history · Not attending · {{ $group->count() }}</summary>
                                @endif
                                @foreach ($group as $order)
                                @php($visit = $order->visit)
                                @php($history = $visit['ownerHistory'] ?? [])
                                @php($start = $event->getStartDateTime(null, true, BOOKING_TIMEZONE))
                                @php($free = ownerFreeWindow($start->getTimestamp(), time()))
                                @php($review = isset($visit['refund']) || !empty($visit['refundRequested']))

                                <details class="person {{ $order->status === 'paid' ? '' : 'history' }}">
                                    <summary>
                                        <strong>{{ $order->name }}<small class="reference">Ref {{ App\Utils\UrlUtils::encodeId($order->id) }}</small></strong>
                                        <span>Online · {{ $visit['guests'] }} {{ (int) $visit['guests'] === 1 ? 'guest' : 'guests' }}</span>
                                        <span>£{{ number_format($visit['amount']/100, 2) }}</span>
                                        <b class="{{ $order->status !== 'paid' ? 'muted' : ($review ? 'warning' : 'paid') }}">{{ $order->status === 'paid' && $review ? 'Check refund' : ucfirst($order->status) }}</b>
                                    </summary>
                                    <p>{{ $order->email }}</p>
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
                                @if ($archived && $group->isNotEmpty())
                                    </details>
                                @endif
                            @endforeach

                            <div class="controls">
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
                                <form method="post" action="{{ route('hot-rocks.manage.update') }}">
                                    @csrf
                <input type="hidden" name="template" value="{{ $selected }}">
                                    <input type="hidden" name="date" value="{{ $date }}">
                                    <input type="hidden" name="event" value="{{ $event->id }}">
                                    <button name="action" value="visibility" aria-label="{{ $event->dated_closed ? 'Reopen' : 'Close sales for' }} {{ $event->name }} · {{ $time }} · {{ $day->format('j M') }}">
                                        {{ $event->dated_closed ? 'Reopen' : 'Close sales' }}
                                    </button>
                                </form>

                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="muted">No ticketed sessions on this date.</p>
            @endif

    </section>
    </div>
    @elseif ($panel === 'discounts')
    <section class="library">
        <h2>Create discount</h2>
        <p>For a discount on one start, choose a session from {{ $day->format('j M Y') }} through {{ \Carbon\CarbonImmutable::parse(array_key_last($days))->format('j M Y') }}. Change the date in Schedule to see other starts.</p>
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

    </section>
    @else
    <section class="library">
        <h2>Weekend templates</h2>
        <p>Changes apply only to new weekends. Existing bookings and sessions stay unchanged.</p>
        <div class="choices">
            @foreach (array_keys($library['templates']) as $name)
                <a href="?panel=templates&amp;date={{ $day->toDateString() }}&amp;template={{ urlencode($name) }}" @if ($name === $selected) aria-current="true" @endif>{{ $name }}{{ $name === $library['default'] ? ' · Default' : '' }}</a>
            @endforeach
        </div>
        <div class="line"><h2>{{ $selected }}</h2><a href="?{{ http_build_query($context) }}">Use in schedule →</a></div>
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

        @foreach ([5=>'Friday',6=>'Saturday',0=>'Sunday'] as $weekday => $label)
            <h3 class="weekday">{{ $label }}</h3>
            @php($slots = collect($template)->where('day', $weekday)->sortBy('time'))
            @if ($slots->isEmpty())<p class="muted">No sessions</p>@endif
            @foreach ($slots as $index => $slot)
                <details class="slot">
                    <summary><time>{{ $slot['time'] }}</time><strong>{{ $types[$slot['service']]['name'] ?? $slot['service'] }}</strong><span>{{ $slot['minutes'] }} min · £{{ number_format($slot['price']/100, 2) }} · {{ $slot['quantity'] }} tickets</span></summary>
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

    @endif
</main>
<script src="{{ route('hot-rocks.defaults') }}" defer></script>
</body>
</html>
