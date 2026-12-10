<?php
declare(strict_types=1);

use App\Http\Controllers\Api\ApiEventController;
use App\Http\Controllers\Api\ApiSaleController;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

// Include from Event Schedule's routes/web.php, before the schedule catch-all routes.
defined('HOT_ROCKS_FINAL_SCHEDULE') || define('HOT_ROCKS_FINAL_SCHEDULE', true);
require_once __DIR__.'/application.php';
require_once __DIR__.'/booking-source.php';
require_once __DIR__.'/final-inventory.php';
require_once __DIR__.'/dated-types.php';
require_once __DIR__.'/dated-inventory.php';
require_once __DIR__.'/dated-entries.php';
require_once __DIR__.'/manage-bookings.php';
require_once __DIR__.'/dated-native-guard.php';

View::addNamespace('hot-rocks-bookings', __DIR__.'/views');
Route::middleware(['auth', 'verified'])->group(static function (): void {
    Route::get('/manage-bookings', static fn (Request $request) => showManageBookings($request))
        ->name('hot-rocks.manage');
    Route::post('/manage-bookings', static fn (Request $request) => updateManageBookings($request))
        ->middleware('throttle:30,1')->name('hot-rocks.manage.update');
});

app('events')->listen(RouteMatched::class, static function (RouteMatched $match): void {
    $route = $match->route;
    $name = $route->getName();
    $action = $route->getActionName();
    if (in_array($name, ['event.checkout', 'event.rsvp', 'event.update', 'event.delete', 'event.cancel', 'event.restore', 'event.publish'], true)
        || in_array($action, [ApiSaleController::class.'@store', ApiEventController::class.'@update',
            ApiEventController::class.'@cancel', ApiEventController::class.'@restore', ApiEventController::class.'@destroy'], true)) {
        $route->middleware(HotRocksDatedNativeGuard::class);
    }
});
