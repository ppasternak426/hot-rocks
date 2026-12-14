<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

use Illuminate\Support\Facades\DB;

define('HOT_ROCKS_FINAL_SCHEDULE', true);
require __DIR__.'/application.php';
require __DIR__.'/checkout.php';
require __DIR__.'/final-checkout.php';
eventScheduleApp();

$pending = DB::table(FINAL_CHECKOUT_TABLE)->where('finished', false)
    ->where(static fn ($query) => $query->where('expires_at', '<=', time())->orWhere('cancel_requested', true))
    ->orderBy('expires_at')->limit(50)->pluck('attempt');
$errors = 0;
foreach ($pending as $attempt) {
    try {
        finalPaymentStatus($attempt);
    } catch (Throwable $error) {
        $errors++;
        error_log('Hot Rocks final sandbox reconciliation: '.$error::class.' for '.$attempt);
    }
}

require_once __DIR__.'/dated-inventory.php';
require_once __DIR__.'/preview-messages.php';
if (datedInventoryEnabled()) {
    logPreviewMessages();
}

exit($errors > 0 ? 1 : 0);
