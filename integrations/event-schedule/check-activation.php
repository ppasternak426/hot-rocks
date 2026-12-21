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
    $stripeOnly = ($argv[1] ?? '') === '--stripe-only';
    $settings = $stripeOnly
        ? json_decode(file_get_contents(dirname(__DIR__).'/hot-rocks-stripe-check.json'), true, flags: JSON_THROW_ON_ERROR)
        : liveSettings();
    if (!$settings || (!$stripeOnly && ($settings['sales_open'] ?? null) !== false)
        || (!$stripeOnly && !filter_var($argv[1] ?? '', FILTER_VALIDATE_EMAIL))
        || !preg_match('/^rk_live_[a-zA-Z0-9]+$/D', $settings['secret'] ?? '')
        || !preg_match('/^acct_[a-zA-Z0-9]+$/D', $settings['account'] ?? '')
        || !preg_match('/^we_[a-zA-Z0-9]+$/D', $settings['endpoint'] ?? '')) {
        throw new RuntimeException('Check settings and operator email');
    }
    $api = Illuminate\Support\Facades\Http::withToken($settings['secret'])->withoutRedirecting()->timeout(10);
    $account = $api->get('https://api.stripe.com/v1/account')->throw()->json();
    $endpoint = $api->get('https://api.stripe.com/v1/webhook_endpoints/'.$settings['endpoint'])->throw()->json();
    if (($account['id'] ?? null) !== $settings['account'] || empty($account['charges_enabled']) || empty($account['payouts_enabled'])
        || ($endpoint['id'] ?? null) !== $settings['endpoint']) {
        throw new RuntimeException('Check account and endpoint');
    }
    verifyStripeDestination($endpoint, $stripeOnly);
    foreach (['refunds', 'payment_intents', 'checkout/sessions'] as $resource) {
        $api->get('https://api.stripe.com/v1/'.$resource, ['limit' => 1])->throw();
    }
    if ($stripeOnly) {
        echo "Stripe reads OK. Endpoint ".$endpoint['status'].". Signature and writes untested. No activation.\n";
        exit(0);
    }
    $smtp = liveMailConfig($settings);
    sendBookingMessage($settings, $argv[1], 'Delivery check', 'Confirm receipt before enabling online bookings. No booking was created.');
    echo "Confirm inbox delivery and independently match the signing secret to the live endpoint before copying verified_digest:\n";
    echo activationDigest($settings, $smtp)."\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Check failed. Verify private settings, Stripe permissions and endpoint. Full activation also requires database and SMTP. ".get_class($error)."\n");
    exit(1);
}
