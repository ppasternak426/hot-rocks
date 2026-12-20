<?php
declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

// Run only under the single-worker flock. Sandbox records never invoke SMTP.
function processBookingMessages(): void
{
    if (parse_url((string) config('app.url'), PHP_URL_HOST) !== PREVIEW_HOST) {
        throw new RuntimeException('Unexpected preview host');
    }
    $live = liveSettings();
    if ($live !== null && !liveApproved($live, liveMailConfig($live))) {
        return;
    }
    $now = CarbonImmutable::now(BOOKING_TIMEZONE);
    $sales = DB::table('hot_rocks_checkouts as c')->join('sales as s', 's.id', '=', 'c.sale_id')
        ->whereIn('s.status', ['paid', 'cancelled', 'refunded'])
        ->select('s.id', 's.event_id', 's.status', 's.email', 'c.visit')->get();
    foreach ($sales as $sale) {
        $visit = json_decode($sale->visit, true, flags: JSON_THROW_ON_ERROR);
        if (($visit['live'] ?? false) !== ($live !== null)) {
            continue;
        }
        previewMessage('sale-'.$sale->id, $sale->event_id, $sale->email, $visit['guests'], $sale->status !== 'paid', $now);
    }
    foreach (DB::table('hot_rocks_manual')->where('payment', '!=', 'block')->get() as $row) {
        if (str_starts_with($row->reference, 'live-manual-') !== ($live !== null)) {
            continue;
        }
        previewMessage($row->reference, $row->event_id, $row->email, $row->guests, (bool) $row->cancelled, $now);
    }
}

function previewMessage(string $ref, int $eventId, string $email, int $guests, bool $cancelled, CarbonImmutable $now): void
{
    $event = datedEntries(includeClosed: true)->where('events.id', $eventId)->first();
    if (!$event) {
        return;
    }
    $start = $event->getStartDateTime(null, true, BOOKING_TIMEZONE);
    $details = $event->name.' · '.$start->format('j M Y H:i T').' · '.$guests.' guest(s)';
    $history = DB::table('hot_rocks_preview_mail')->where('reference', $ref);
    $confirmed = (clone $history)->where('kind', 'Confirmed')->exists();
    if ($cancelled && !$confirmed) {
        return;
    }
    $kinds = [];
    if ($cancelled) {
        $kinds[] = 'Cancelled';
    } elseif (!$confirmed) {
        $kinds[] = 'Confirmed';
    } elseif (!(clone $history)->whereIn('kind', ['Confirmed','Changed'])->where('message', $details)->exists()) {
        $kinds[] = 'Changed';
    }
    if (!$cancelled && $start->gt($now) && $start->lte($now->addHours(24))) {
        $kinds[] = 'Reminder';
    }
    foreach ($kinds as $kind) {
        $fingerprint = hash('sha256', json_encode([$ref, $kind, $details], JSON_THROW_ON_ERROR));
        if (($live = liveSettings()) !== null) {
            if (DB::table('hot_rocks_preview_mail')->where('fingerprint', $fingerprint)->exists()) {
                continue;
            }
            try {
                sendBookingMessage($live, $email, $kind, $kind."\n".$details."\nReference: ".$ref);
            } catch (Throwable $error) {
                error_log('Booking delivery failed for '.$fingerprint.' ('.get_class($error).')');
                continue;
            }
        }
        DB::table('hot_rocks_preview_mail')->insertOrIgnore([
            'fingerprint' => $fingerprint,
            'reference' => $ref, 'kind' => $kind, 'recipient' => $email, 'message' => $details, 'created_at' => $now->utc(),
        ]);
    }
}
