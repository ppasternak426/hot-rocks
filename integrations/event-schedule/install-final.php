<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use App\Http\Controllers\Api\ApiEventController;
use App\Http\Controllers\Api\ApiScheduleController;
use App\Models\AppointmentType;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if ($argc !== 2 || !in_array($argv[1], ['--empty', '--recurring'], true)) {
    throw new InvalidArgumentException('Specify --empty or --recurring explicitly.');
}
define('HOT_ROCKS_FINAL_SCHEDULE', true);
require __DIR__.'/application.php';
require __DIR__.'/final-inventory.php';
eventScheduleApp();

if (parse_url((string) config('app.url'), PHP_URL_HOST) !== PREVIEW_HOST) {
    throw new RuntimeException('Unexpected Event Schedule installation');
}

function finalSchedule(string $slug, string $name, User $owner): Role
{
    $role = Role::query()->where('subdomain', $slug)->where('is_deleted', false)->first();
    if (!$role) {
        $request = bookingRequest('POST', '/api/schedules', [
            'name' => $name,
            'type' => 'venue',
            'timezone' => BOOKING_TIMEZONE,
        ]);
        auth()->setUser($owner);
        $created = app(ApiScheduleController::class)->store($request);
        if ($created->getStatusCode() !== 201) {
            throw new RuntimeException('Could not create '.$slug.': '.$created->getContent());
        }
        $role = bookingSchedule($created->getData(true)['data']['subdomain']);
        $role->subdomain = $slug;
        $role->save();
    }
    if ($role->user_id !== $owner->id) {
        throw new RuntimeException('Unexpected owner for '.$slug);
    }

    return $role;
}

$lock = fopen(__DIR__.'/install-final.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    throw new RuntimeException('Schedule installation is already running');
}

if (Schema::hasTable('hot_rocks_dated_settings')
    && DB::table('hot_rocks_dated_settings')->where('id', 1)->where('enabled', true)->exists()) {
    throw new RuntimeException('Dated inventory is already enabled');
}

if (!Schema::hasTable('hot_rocks_checkouts')) {
    Schema::create('hot_rocks_checkouts', static function (Blueprint $table): void {
        $table->uuid('attempt')->primary();
        $table->unsignedBigInteger('sale_id')->unique();
        $table->string('fingerprint', 64);
        $table->string('session_id')->nullable()->unique();
        $table->unsignedInteger('expires_at')->index();
        $table->unsignedInteger('created_at');
        $table->boolean('cancel_requested')->default(false);
        $table->boolean('finished')->default(false)->index();
        $table->json('visit');
    });
}

$empty = ($argv[1] ?? '') === '--empty';
DB::transaction(static function () use ($empty): void {
    $owner = User::query()->where('is_admin', true)->sole();
    if ($empty && (!$owner->email_verified_at || !app('router')->has('hot-rocks.manage'))) {
        throw new RuntimeException('Verify the owner account and register Manage bookings first.');
    }
    $shared = finalSchedule(SHARED_SCHEDULE, 'Hot Rocks Sauna', $owner);
    if ($empty) {
        return;
    }
    $forest = finalSchedule(FOREST_SCHEDULE, 'Hot Rocks Forest View', $owner);
    $firstDay = CarbonImmutable::parse(FINAL_OPENING_DATE, BOOKING_TIMEZONE);
    foreach (finalSeries() as $slug => $series) {
        $service = $series['service'];
        [$name, $price, $minutes] = FINAL_OFFERS[$service];
        $start = $firstDay->addDays(($series['weekday'] - $firstDay->dayOfWeek + 7) % 7)
            ->setTimeFromTimeString($series['time']);
        $days = substr_replace('0000000', '1', $series['weekday'], 1);
        $event = Event::query()->where('creator_role_id', $shared->id)->where('external_id', $slug)->first();
        if ($event) {
            if ($event->slug !== $slug || !$event->is_private) {
                throw new RuntimeException('Unexpected existing series: '.$slug);
            }
            continue;
        }

        $request = bookingRequest('POST', '/api/events/'.$shared->subdomain, [
            'external_id' => $slug,
            'name' => $name.' · '.$start->format('D H:i'),
            'starts_at' => $start->utc()->format('Y-m-d H:i:s'),
            'duration' => $minutes / 60,
            'is_private' => true,
            'tickets_enabled' => true,
            'ticket_currency_code' => 'GBP',
            'schedule_type' => 'recurring',
            'recurring_frequency' => 'weekly',
            'recurring_end_type' => 'never',
            'days_of_week' => $days,
            'tickets' => [[
                'type' => $service === 'sauna-and-steak-for-two' ? 'One couple' : 'Sauna place',
                'quantity' => finalInventoryPerOccurrence($service),
                'price' => $price / 100,
            ]],
        ], $shared);
        $created = app(ApiEventController::class)->store($request, $shared->subdomain);
        if ($created->getStatusCode() !== 201) {
            throw new RuntimeException('Could not create '.$slug.': '.$created->getContent());
        }
        $event = Event::query()->where('creator_role_id', $shared->id)->where('external_id', $slug)->sole();
        $event->slug = $slug;
        $event->is_private = true;
        $event->expire_unpaid_tickets = 2;
        $event->save();
        $event->tickets()->update(['max_per_order' => intdiv(FINAL_OFFERS[$service][4], FINAL_OFFERS[$service][3])]);
    }

    AppointmentType::query()->firstOrCreate(['role_id' => $forest->id, 'slug' => 'forest-view-private'], [
        'name' => 'Forest View private sauna',
        'description' => 'Exclusive one-hour booking for up to eight guests.',
        'duration_minutes' => 60,
        'slot_interval_minutes' => 60,
        'weekly_windows' => [0 => [['start' => FINAL_FOREST_TIME, 'end' => '13:00']]],
        'min_notice_hours' => FINAL_FOREST_NOTICE_HOURS,
        'max_advance_days' => BOOKING_HORIZON,
        'currency_code' => 'GBP',
        'price' => FINAL_FOREST_PRICE / 100,
        'requires_approval' => false,
        'capacity' => 1,
        'custom_fields' => [],
        'is_active' => true,
        'is_deleted' => false,
    ]);
});

echo $empty ? "Owner calendar ready.\n" : count(finalSeries())." recurring series and one appointment type ready\n";
