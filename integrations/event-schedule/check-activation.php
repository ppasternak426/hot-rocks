<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('HOT_ROCKS_FINAL_SCHEDULE', true);
require __DIR__.'/application.php';
require __DIR__.'/dated-inventory.php';

try {
    eventScheduleApp();
    $settings = liveSettings();
    if (!$settings || ($settings['sales_open'] ?? null) !== false
        || !filter_var($argv[1] ?? '', FILTER_VALIDATE_EMAIL)
        || !preg_match('/^acct_[a-zA-Z0-9]+$/D', $settings['account'] ?? '')
        || !preg_match('/^we_[a-zA-Z0-9]+$/D', $settings['endpoint'] ?? '')) {
        throw new RuntimeException('Check settings and operator email');
    }
    $smtp = liveMailConfig($settings);
    $api = Illuminate\Support\Facades\Http::withToken($settings['secret'])->withoutRedirecting()->timeout(10);
    $account = $api->get('https://api.stripe.com/v1/account')->throw()->json();
    $endpoint = $api->get('https://api.stripe.com/v1/webhook_endpoints/'.$settings['endpoint'])->throw()->json();
    $events = $endpoint['enabled_events'] ?? [];
    if (($account['id'] ?? null) !== $settings['account'] || empty($account['charges_enabled']) || empty($account['payouts_enabled'])
        || ($endpoint['livemode'] ?? false) !== true || ($endpoint['status'] ?? '') !== 'enabled'
        || ($endpoint['url'] ?? '') !== 'https://'.PREVIEW_HOST.'/hot-rocks-booking-webhook.php'
        || (!in_array('*', $events, true) && array_diff(['checkout.session.completed', 'checkout.session.expired'], $events))) {
        throw new RuntimeException('Check account and endpoint');
    }
    sendBookingMessage($settings, $argv[1], 'Delivery check', 'Confirm receipt before enabling online bookings. No booking was created.');
    echo "Confirm inbox delivery and independently match the signing secret to the live endpoint before copying verified_digest:\n";
    echo activationDigest($settings, $smtp)."\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Activation check failed. Check private settings, Stripe permissions, endpoint, database and SMTP. ".get_class($error)."\n");
    exit(1);
}
