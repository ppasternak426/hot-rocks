<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Both anchors must match the installed Event Schedule release before either file changes.
$root = dirname(__DIR__).'/event-schedule';
$routes = $root.'/routes/web.php';
$dashboard = $root.'/resources/views/home.blade.php';
$routeLine = "require dirname(__DIR__, 2).'/hot-rocks-schedule-booking/dated-web-routes.php';";
$dashboardLink = <<<'BLADE'
@if (function_exists('canManageDatedBookings') && auth()->check() && canManageDatedBookings(auth()->user()) && datedInventoryEnabled())
    <p class="mb-4"><a class="underline" href="{{ route('hot-rocks.manage') }}">Manage bookings</a></p>
@endif
BLADE;

$updates = [
    [$routes, "Route::get('/robots.txt'", $routeLine."\n\n", true],
    [$dashboard, "@include('home._header')", "\n".$dashboardLink, false],
];
$files = [];
foreach ($updates as [$file, $anchor, $insertion, $before]) {
    $text = file_get_contents($file);
    if ($text === false || substr_count($text, $anchor) !== 1) {
        throw new RuntimeException('Unexpected Event Schedule file '.$file);
    }
    if (!str_contains($text, trim($insertion))) {
        $files[$file] = str_replace($anchor, $before ? $insertion.$anchor : $anchor.$insertion, $text);
    }
}

foreach ($files as $file => $text) {
    $backup = $file.'.before-hot-rocks-dated';
    if (!is_file($backup) && !copy($file, $backup)) {
        throw new RuntimeException('Could not back up '.$file);
    }
    $temporary = tempnam(dirname($file), 'hot-rocks-');
    if ($temporary === false || file_put_contents($temporary, $text) !== strlen($text)
        || !chmod($temporary, fileperms($file) & 0777) || !rename($temporary, $file)) {
        throw new RuntimeException('Could not update '.$file);
    }
}

echo "Registered Manage bookings and the native editor guard. Clear Event Schedule's route and view caches.\n";
