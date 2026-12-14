<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

define('HOT_ROCKS_FINAL_SCHEDULE', true);
require_once __DIR__.'/application.php';
require_once __DIR__.'/booking-source.php';
require_once __DIR__.'/final-inventory.php';
require_once __DIR__.'/dated-types.php';
require_once __DIR__.'/dated-inventory.php';
require_once __DIR__.'/dated-entries.php';

eventScheduleApp();
if (parse_url((string) config('app.url'), PHP_URL_HOST) !== PREVIEW_HOST) {
    throw new RuntimeException('Unexpected Event Schedule installation');
}
$mode = $argv[1] ?? '--plan';
if (!in_array($mode, ['--plan', '--apply', '--sanity-seed', '--empty'], true)) {
    throw new InvalidArgumentException('Use --plan, --apply or --sanity-seed');
}

if ($mode === '--sanity-seed') {
    foreach (FINAL_OFFERS as $id => [, , $minutes, $people, $max]) {
        $booking = bookingSource($id);
        if (!$booking) {
            throw new RuntimeException('Cannot read current Sanity booking title for '.$id);
        }
        echo json_encode([
            '_id' => 'ticketedSessionType.'.$id, '_type' => 'ticketedSessionType',
            'title' => $booking['label'], 'slug' => ['_type' => 'slug', 'current' => $id],
            'group' => match ($id) {
                'rituals' => 'guided', PACKAGE_SERVICE => 'private', default => 'shared',
            },
            'minutes' => $minutes, 'peoplePerTicket' => $people,
            'maxTickets' => intdiv($max, $people), 'sharesSaunaCapacity' => $id !== 'rituals',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
    }
    exit;
}

$lock = fopen(__DIR__.'/migrate-dated.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    throw new RuntimeException('Dated inventory migration is already running');
}
if (datedInventoryEnabled()) {
    echo "Dated inventory is already enabled.\n";
    exit;
}
if (in_array($mode, ['--empty', '--apply'], true)) {
    if (!Schema::hasTable('hot_rocks_preview_mail')) {
        Schema::create('hot_rocks_preview_mail', static function (Blueprint $table): void {
            $table->string('fingerprint', 64)->primary();
            $table->string('reference', 60)->index();
            $table->string('kind', 24);
            $table->string('recipient');
            $table->text('message');
            $table->timestamp('created_at');
        });
    }
    if (!Schema::hasTable('hot_rocks_manual')) {
        Schema::create('hot_rocks_manual', static function (Blueprint $table): void {
            $table->string('reference', 50)->primary();
            $table->unsignedBigInteger('event_id')->index();
            $table->string('name');
            $table->string('email');
            $table->unsignedInteger('guests');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('amount');
            $table->string('payment', 16);
            $table->boolean('paid');
            $table->boolean('cancelled');
        });
    }
    if (!Schema::hasTable('hot_rocks_codes')) {
        Schema::create('hot_rocks_codes', static function (Blueprint $table): void {
            $table->string('code', 50)->primary();
            $table->string('kind', 16);
            $table->decimal('amount', 10, 2);
            $table->unsignedInteger('max_uses')->nullable();
            $table->date('expires')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('service', 160)->nullable();
            $table->unsignedBigInteger('event_id')->nullable();
        });
    }
    if (!Schema::hasTable('hot_rocks_redemptions')) {
        Schema::create('hot_rocks_redemptions', static function (Blueprint $table): void {
            $table->unsignedBigInteger('sale_id')->primary();
            $table->string('code', 50)->index();
        });
    }
    if (!Schema::hasTable(DATED_SETTINGS)) {
        Schema::create(DATED_SETTINGS, static function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('enabled');
            $table->json('template');
        });
    }
    if (!Schema::hasTable(DATED_SESSIONS)) {
        Schema::create(DATED_SESSIONS, static function (Blueprint $table): void {
            $table->unsignedBigInteger('event_id')->primary();
            $table->string('service', 160)->index();
            $table->boolean('closed');
            $table->string('resource')->nullable();
            $table->string('capacity_mode', 16);
            $table->boolean('fixed_group');
            $table->unsignedBigInteger('legacy_event_id')->nullable()->index();
            $table->unsignedBigInteger('legacy_ticket_id')->nullable();
            $table->date('legacy_date')->nullable();
            $table->unsignedSmallInteger('people_per_ticket');
            $table->boolean('shares_capacity');
            $table->unique(['legacy_event_id', 'legacy_date']);
        });
    }
}

$types = datedTicketTypes();
if ($mode === '--empty') {
    if (!app('router')->has('hot-rocks.manage')) {
        throw new RuntimeException('Register the owner route first.');
    }
    $template = defaultWeekendTemplate();
    foreach ($template as $slot) {
        if (!isset($types[$slot['service']])) {
            throw new RuntimeException('Missing online offer: '.$slot['service']);
        }
    }
    DB::transaction(static function () use ($template) {
        $schedule = lockDatedSchedule();
        if (Event::query()->where('creator_role_id', $schedule->id)->exists() || DB::table(DATED_SESSIONS)->exists()) {
            throw new RuntimeException('The schedule must be empty.');
        }
        DB::table(DATED_SETTINGS)->insert(['id' => 1, 'enabled' => true,
            'template' => json_encode(['default' => 'Standard Weekend', 'templates' => ['Standard Weekend' => $template]], JSON_THROW_ON_ERROR)]);
    });
    echo "Empty calendar ready. Standard Weekend contains ".count($template)." entries.\n";
    exit;
}
$today = CarbonImmutable::today(BOOKING_TIMEZONE);
$firstDay = $today->max(CarbonImmutable::parse(FINAL_OPENING_DATE, BOOKING_TIMEZONE));
$horizon = $today->addDays(BOOKING_HORIZON);
$legacy = finalSeries();

$run = static function () use ($mode, $types, $firstDay, $horizon, $legacy): void {
    $schedule = $mode === '--apply' ? lockDatedSchedule() : bookingSchedule(SHARED_SCHEDULE);
    $events = Event::query()->where('creator_role_id', $schedule->id)
        ->where(static fn ($query) => $query->where('tickets_enabled', true)->orWhereIn('slug', array_keys($legacy)))
        ->with(['creatorRole', 'roles', 'tickets', 'addons', 'promoCodes'])->get();
    $count = $closedCount = $reserved = 0;
    $template = [];
    $archive = [];
    foreach ($events as $event) {
        $series = $legacy[$event->slug] ?? null;
        if (!$series) {
            if (!$event->is_draft && !$event->is_cancelled
                && ($event->days_of_week || ($event->starts_at && datedEventDay($event)->gte($firstDay)))) {
                throw new RuntimeException('Unmapped ticketed entry '.$event->id.' in the shared schedule');
            }
            continue;
        }
        $archive[] = $event->id;
        $service = $series['service'];
        $type = $types[$service] ?? null;
        if (!$type || $type['peoplePerTicket'] !== FINAL_OFFERS[$service][3]
            || $type['sharesSaunaCapacity'] !== ($service !== 'rituals')) {
            throw new RuntimeException('Publish the matching Sanity booking type for '.$service);
        }
        $ticket = $event->tickets->sole();
        if ($ticket->is_pass || $event->hasAllocatedSeating() || $event->addons->isNotEmpty()
            || !$event->is_private || $event->ticket_currency_code !== 'GBP'
            || (int) $ticket->quantity < 1 || (float) $ticket->price < 0.30) {
            throw new RuntimeException('Unsupported ticket configuration on event '.$event->id);
        }
        $slot = [
            'service' => $service, 'price' => (int) round((float) $ticket->price * 100),
            'quantity' => (int) $ticket->quantity, 'minutes' => (int) $event->durationInMinutes(),
        ];
        if (!$event->is_cancelled && !$event->is_draft && $event->tickets_enabled) {
            $pattern = (string) $event->days_of_week;
            for ($weekday = 0; $weekday < 7; $weekday++) {
                if (($pattern[$weekday] ?? null) === '1') {
                    if (!in_array($weekday, [0, 5, 6], true)) {
                        continue;
                    }
                    $template[] = $slot + [
                        'day' => $weekday,
                        'time' => $event->getStartDateTime(null, true, BOOKING_TIMEZONE)->format('H:i'),
                    ];
                }
            }
        }

        // Processing paid tickets or holds beyond the selling window requires a separate plan.
        foreach (json_decode($ticket->sold ?: '{}', true, flags: JSON_THROW_ON_ERROR) as $date => $number) {
            if ($number > 0 && Event::isOccurrenceDate((string) $date) && $date >= $horizon->toDateString()) {
                throw new RuntimeException('An existing reservation falls beyond the migration horizon on event '.$event->id);
            }
        }
        for ($day = $firstDay; $day->lt($horizon); $day = $day->addDay()) {
            $sold = $ticket->soldCountFor($day->toDateString());
            $published = !$event->is_draft && !$event->is_cancelled && $event->tickets_enabled
                && $event->matchesDate($day, BOOKING_TIMEZONE);
            if (!$published && !$sold) {
                continue;
            }
            $start = CarbonImmutable::instance($event->getStartDateTime($day->toDateString(), true, BOOKING_TIMEZONE));
            if ($start->isPast() && !$sold) {
                continue;
            }
            if ($start->addMinutes($slot['minutes'])->gt($day->addDay())) {
                throw new RuntimeException('An overnight occurrence needs an explicit capacity migration');
            }
            if ($mode === '--apply') {
                datedCreateEntry($schedule, $start, $slot, $type, $event, !$published);
            }
            $count++;
            $closedCount += (int) !$published;
            $reserved += $sold;
        }
    }
    if (!$count || !$template) {
        throw new RuntimeException('No upcoming inventory or weekend template was found');
    }
    if ($mode === '--apply') {
        DB::table(DATED_SETTINGS)->insert([
            'id' => 1, 'enabled' => true, 'template' => json_encode($template, JSON_THROW_ON_ERROR),
        ]);
        // Keep the original recurrence, tickets, promo rows and links for existing sales.
        Event::query()->whereIn('id', $archive)->update(['is_draft' => true]);
    }

    echo sprintf("%s %d dated entries, including %d closed entries with reservations. %d existing tickets remain attached to their original sales. %d template sessions.\n",
        $mode === '--apply' ? 'Created' : 'Would create', $count, $closedCount, $reserved, count($template));
};

if ($mode === '--apply') {
    if (!app('router')->has('hot-rocks.manage')) {
        throw new RuntimeException('Register the owner route and native checkout guard before applying the migration');
    }
    DB::transaction($run);
} else {
    $run();
}
