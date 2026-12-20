<?php
declare(strict_types=1);

use App\Models\Role;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;

require_once __DIR__.'/config.php';

function eventScheduleApp(): void
{
    $root = dirname(__DIR__).'/event-schedule';
    require_once $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if (($live = liveSettings()) !== null) {
        if (parse_url((string) config('app.url'), PHP_URL_HOST) !== PREVIEW_HOST
            || !validStripeSettings($live['secret'] ?? '', $live['webhook_secret'] ?? '', true)) {
            throw new RuntimeException('Invalid production payment settings');
        }
        config([
            'services.stripe_platform.secret' => $live['secret'],
            'services.stripe_platform.webhook_secret' => $live['webhook_secret'],
        ]);
    } elseif (defined('HOT_ROCKS_FINAL_SCHEDULE') && is_file(__DIR__.'/sandbox.php')) {
        $sandbox = require __DIR__.'/sandbox.php';
        config([
            'services.stripe_platform.secret' => $sandbox['secret'],
            'services.stripe_platform.webhook_secret' => $sandbox['webhook_secret'],
        ]);
    }
}

function bookingSchedule(string $slug): Role
{
    return Role::query()->where('subdomain', $slug)->where('is_deleted', false)->firstOrFail();
}

function bookingRequest(string $method, string $path, array $values, ?Role $schedule = null): Request
{
    $request = Request::create('https://'.PREVIEW_HOST.$path, $method, $values, [], [], [
        'HTTP_ACCEPT' => 'application/json',
    ]);
    app()->instance('request', $request);
    Facade::clearResolvedInstance('request');
    if ($schedule !== null) {
        auth()->setUser($schedule->user);
    }

    return $request;
}
