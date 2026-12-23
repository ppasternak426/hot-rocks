<?php
declare(strict_types=1);

// The private file lives beside the adapter directory, outside public_html and release uploads.
function liveSettings(): ?array
{
    static $settings;
    if (!defined('HOT_ROCKS_FINAL_SCHEDULE')) {
        return null;
    }
    $path = dirname(__DIR__).'/hot-rocks-live.json';
    if (!isset($settings)) {
        if (!is_file($path)) {
            $settings = false;
        } else {
            $settings = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($settings)) {
                throw new RuntimeException('Invalid live configuration');
            }
        }
    }
    return $settings === false ? null : $settings;
}

function validStripeSettings(string $secret, string $webhook, bool $live): bool
{
    $mode = $live ? 'live' : 'test';
    return preg_match('/^(sk|rk)_'.$mode.'_[a-zA-Z0-9]+$/D', $secret) === 1
        && preg_match('/^whsec_[a-zA-Z0-9]+$/D', $webhook) === 1;
}

// Approval applies only to the exact credentials, database and SMTP settings tested.
function activationDigest(array $settings, array $smtp): string
{
    unset($settings['sales_open'], $settings['verified_digest']);
    return hash('sha256', json_encode([$settings, $smtp, BOOKING_REPLY_TO], JSON_THROW_ON_ERROR));
}

const BOOKING_SENDER = 'no-reply@thehotrockssauna.co.uk';
const BOOKING_REPLY_TO = 'contact@thehotrockssauna.co.uk';

function bookingSmtpConfig(string $path): array
{
    if (!is_file($path) || is_link($path) || (fileperms($path) & 0777) !== 0600) {
        throw new RuntimeException('Check private booking SMTP file permissions');
    }
    $password = rtrim((string) file_get_contents($path), "\r\n");
    if ($password === '' || strpbrk($password, "\r\n\0") !== false) {
        throw new RuntimeException('Missing or invalid booking SMTP password');
    }
    return ['host' => 'smtp.hostinger.com', 'port' => 465, 'tls' => true,
        'username' => BOOKING_SENDER, 'password' => $password];
}

function liveMailConfig(array $settings): array
{
    if (($settings['from'] ?? '') !== BOOKING_SENDER
        || empty($settings['database']) || $settings['database'] !== Illuminate\Support\Facades\DB::connection()->getDatabaseName()
        || !datedInventoryEnabled()) {
        throw new RuntimeException('Check SMTP and production inventory configuration');
    }
    return bookingSmtpConfig(dirname(__DIR__).'/hot-rocks-no-reply-smtp.secret');
}

function liveApproved(array $settings, array $smtp): bool
{
    return is_string($settings['verified_digest'] ?? null)
        && hash_equals(activationDigest($settings, $smtp), $settings['verified_digest']);
}

function requireSalesReady(): void
{
    $settings = liveSettings();
    if ($settings === null) {
        return;
    }
    if (($settings['sales_open'] ?? false) !== true || !liveApproved($settings, liveMailConfig($settings))) {
        throw new RuntimeException('Live sales are closed');
    }
}

function sendBookingMessage(array $settings, string $recipient, string $subject, string $text, ?string $html = null): void
{
    // Use only the dedicated SMTP transport. Native Schedule notifications remain suppressed.
    $smtp = liveMailConfig($settings);
    $transport = new Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport($smtp['host'], $smtp['port'], $smtp['tls']);
    $transport->setUsername($smtp['username']);
    $transport->setPassword($smtp['password']);
    $message = (new Symfony\Component\Mime\Email())
        ->from(new Symfony\Component\Mime\Address(BOOKING_SENDER, 'The Hot Rocks Sauna'))->replyTo(BOOKING_REPLY_TO)->to($recipient)->subject($subject.' | The Hot Rocks Sauna')->text($text);
    if ($html !== null) {
        $message->html($html);
    }
    if (!$transport->send($message)) {
        throw new RuntimeException('SMTP did not accept the message');
    }
}

const FINAL_REFUND_EVENTS = ['charge.refunded', 'refund.created', 'refund.updated', 'refund.failed'];
const FINAL_STRIPE_EVENTS = ['checkout.session.completed', 'checkout.session.expired', ...FINAL_REFUND_EVENTS];

function verifyStripeDestination(array $endpoint, bool $allowDisabled): void
{
    if (($endpoint['livemode'] ?? false) !== true
        || !in_array($endpoint['status'] ?? '', $allowDisabled ? ['enabled', 'disabled'] : ['enabled'], true)
        || ($endpoint['url'] ?? '') !== 'https://'.PREVIEW_HOST.'/hot-rocks-booking-webhook.php'
        || array_diff(FINAL_STRIPE_EVENTS, $endpoint['enabled_events'] ?? [])) {
        throw new RuntimeException('Check live webhook URL, status and subscriptions');
    }
}
