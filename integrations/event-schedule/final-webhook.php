<?php
declare(strict_types=1);

use Stripe\Checkout\Session;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;

define('HOT_ROCKS_FINAL_SCHEDULE', true);
$bookingDirectory = dirname(__DIR__).'/hot-rocks-schedule-booking';
require $bookingDirectory.'/application.php';
require $bookingDirectory.'/checkout.php';
require $bookingDirectory.'/final-checkout.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit;
}

try {
    eventScheduleApp();
    $secret = (string) config('services.stripe_platform.webhook_secret');
    if (!str_starts_with($secret, 'whsec_')) {
        throw new RuntimeException('Final webhook is not configured');
    }
    $event = Webhook::constructEvent(
        file_get_contents('php://input', false, null, 0, 262144) ?: '',
        $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '',
        $secret,
    );
    $session = $event->data->object;
    $attempt = $session->metadata->hot_rocks_attempt ?? null;
    if ($event->livemode !== (liveSettings() !== null)) {
        http_response_code(400);
        exit;
    }
    if (in_array($event->type, FINAL_REFUND_EVENTS, true)) {
        syncFinalRefund($session->payment_intent ?? null, $attempt);
    } elseif ($session instanceof Session && validBookingAttempt($attempt)) {
        if (in_array($event->type, ['checkout.session.completed', 'checkout.session.expired'], true)) {
            finalPaymentStatus($attempt, false, $session, $event->type === 'checkout.session.completed' ? $event->created : null);
        }
    }
    http_response_code(204);
} catch (UnexpectedValueException | SignatureVerificationException) {
    http_response_code(400);
} catch (Throwable $error) {
    error_log('Hot Rocks final webhook: '.$error::class);
    http_response_code(503);
}
