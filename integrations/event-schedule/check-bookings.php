<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
define('HOT_ROCKS_FINAL_SCHEDULE', true);
foreach (['config', 'booking-source','final-inventory','dated-types','dated-inventory','dated-entries','final-promo','manage-bookings'] as $name) {
    require_once __DIR__.'/'.$name.'.php';
}
function verifyBookingRule(bool $condition, string $rule): void
{
    if (!$condition) {
        throw new RuntimeException($rule);
    }
}
verifyBookingRule(validStripeSettings('rk_test_example', 'whsec_example', false), 'sandbox credentials');
verifyBookingRule(!validStripeSettings('rk_test_example', 'whsec_example', true), 'reject test credentials in live');
verifyBookingRule(!validStripeSettings('sk_live_example', 'whsec_example', false), 'reject live credentials in sandbox');
verifyBookingRule(!validStripeSettings('rk_live_example', '', true), 'require signing secret');
$settings = ['sales_open' => false, 'secret' => 'example'];
$smtp = ['host' => 'example.invalid'];
verifyBookingRule(!liveApproved($settings, $smtp), 'no automatic approval');
$settings['verified_digest'] = activationDigest($settings, $smtp);
$settings['sales_open'] = true;
verifyBookingRule(liveApproved($settings, $smtp), 'explicit activation');
verifyBookingRule(!liveApproved($settings, ['host' => 'changed']), 'mail change invalidates approval');
$settings['secret'] = 'changed';
verifyBookingRule(!liveApproved($settings, $smtp), 'key change invalidates approval');
verifyBookingRule(finalTicketsPerOrder(['fixedGroup' => true], 6) === 1, 'private group block');
verifyBookingRule(finalTicketsPerOrder(['peoplePerTicket' => 2], 2) === 1, 'two-person block');
verifyBookingRule(15 - peakBookedPlaces([0 => 2, 7200 => -2], 3600, 60) === 13, 'Excel guests on overlapping start');
$weekend = defaultWeekendTemplate();
verifyBookingRule(count($weekend) === 31, 'weekend size');
verifyBookingRule(peakBookedPlaces([0=>6,3600=>-2,7200=>-4], 0, 120) === 6, 'peak');
verifyBookingRule(peakBookedPlaces([0=>6,3600=>-2,7200=>-4], 3600, 60) === 4, 'departure boundary');
verifyBookingRule(peakBookedPlaces([0=>6,3600=>-6,4000=>7,4200=>-7], 1800, 60) === 7, 'partial overlap');
verifyBookingRule(peakBookedPlaces([3600=>15], 0, 60) === 0, 'next start');
verifyBookingRule(finalDiscountedTotal(7700, 7700)['amount'] === 0, 'free booking');
verifyBookingRule(finalDiscountedTotal(7700, 770)['amount'] === 6930, 'discount');
if (isset($argv[1])) {
    $data = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    $types = [];
    foreach ($data['offers'] as $offer) {
        $types[$offer['id']] = normaliseOffer($offer, $data['settings']['notice']);
    }
    foreach ($weekend as $slot) {
        $type = $types[$slot['service']];
        validateSlotCapacity($type, $slot['quantity']);
        verifyBookingRule((int) round($type['price'] * 100) === $slot['price'] && $type['quantity'] === $slot['quantity']
            && $type['minutes'] === $slot['minutes'], 'Sanity mismatch '.$slot['service']);
    }
    verifyBookingRule(finalTicketsPerOrder($types['private'], 8) === 1 && $types['private']['notice'] === 1440, 'Forest View');
    verifyBookingRule(finalTicketsPerOrder($types[PACKAGE_SERVICE], 2) === 1, 'couple');
    verifyBookingRule($types['rituals']['max'] ?? $types['rituals']['maxGuests'] === 8, 'Ritual');
    echo count($types)." published types verified.\n";
}
echo count($weekend)." template entries, capacity and promo checks passed.\n";
