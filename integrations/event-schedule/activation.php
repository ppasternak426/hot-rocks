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
    return hash('sha256', json_encode([$settings, $smtp], JSON_THROW_ON_ERROR));
}

function liveMailConfig(array $settings): array
{
    $smtp = config('mail.mailers.smtp');
    if (!is_array($smtp) || ($smtp['transport'] ?? null) !== 'smtp' || empty($smtp['host'])
        || empty($smtp['username']) || empty($smtp['password'])
        || !filter_var($settings['from'] ?? '', FILTER_VALIDATE_EMAIL)
        || empty($settings['database']) || $settings['database'] !== Illuminate\Support\Facades\DB::connection()->getDatabaseName()
        || !datedInventoryEnabled()) {
        throw new RuntimeException('Check SMTP and production inventory configuration');
    }
    return $smtp;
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

function sendBookingMessage(array $settings, string $recipient, string $subject, string $text): void
{
    // Use only the dedicated SMTP transport. Native Schedule notifications remain suppressed.
    $transport = app('mail.manager')->mailer('smtp')->getSymfonyTransport();
    $message = (new Symfony\Component\Mime\Email())
        ->from($settings['from'])->to($recipient)->subject('Hot Rocks Sauna · '.$subject)->text($text);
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
