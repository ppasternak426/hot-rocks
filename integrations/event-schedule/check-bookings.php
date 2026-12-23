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
verifyBookingRule(BOOKING_SENDER === 'no-reply@thehotrockssauna.co.uk', 'reservation sender');
verifyBookingRule(BOOKING_REPLY_TO === 'contact@thehotrockssauna.co.uk', 'monitored reservation replies');
$smtp = ['host' => 'example.invalid', 'username' => BOOKING_SENDER];
verifyBookingRule(!liveApproved($settings, $smtp), 'no automatic approval');
$settings['verified_digest'] = activationDigest($settings, $smtp);
$settings['sales_open'] = true;
verifyBookingRule(liveApproved($settings, $smtp), 'explicit activation');
verifyBookingRule(!liveApproved($settings, ['username' => 'old@example.invalid'] + $smtp), 'sender change invalidates approval');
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

require_once __DIR__.'/final-checkout.php';
$endpoint = ['status' => 'disabled', 'livemode' => true, 'enabled_events' => FINAL_STRIPE_EVENTS,
    'url' => 'https://schedule.thehotrockssauna.co.uk/hot-rocks-booking-webhook.php'];
verifyStripeDestination($endpoint, true);
verifyStripeDestination(['status' => 'enabled'] + $endpoint, false);
foreach ([[], ['livemode' => false], ['enabled_events' => ['checkout.session.completed']], ['url' => 'https://example.invalid']] as $override) {
    try {
        verifyStripeDestination($override + $endpoint, (bool) $override);
    } catch (RuntimeException) {
        continue;
    }
    throw new RuntimeException('Invalid destination accepted');
}
$refund = static fn ($id, $status) => (object) ['id' => $id, 'status' => $status, 'currency' => 'gbp', 'payment_intent' => 'pi_example', 'amount' => 500];
$summary = static fn ($items) => finalRefundSummary($items, 'pi_example', 1000);
$a = $refund('a', 'succeeded');
$b = $refund('b', 'succeeded');
verifyBookingRule($summary([$a, $a])['state'] === 'partial', 'duplicate refund');
verifyBookingRule($summary([$b, $a])['state'] === 'full', 'multiple partial refunds');
verifyBookingRule($summary([$a, $refund('b', 'pending')])['pending'] === 500, 'pending refund');
verifyBookingRule($summary([$refund('b', 'failed'), $a]) === ['state' => 'failed', 'paidBack' => 500, 'pending' => 0, 'failed' => 500], 'late refund failure');
foreach ([[], [$a, $b, $refund('c', 'succeeded')], [(object) (['currency' => 'usd'] + (array) $a)], [(object) (['payment_intent' => 'pi_other'] + (array) $a)]] as $invalid) {
    try {
        $summary($invalid);
    } catch (RuntimeException) {
        continue;
    }
    throw new RuntimeException('Invalid refund accepted');
}
echo "Stripe destination and refund rules passed.\n";

$voucher = (object) ['kind'=>'fixed', 'amount'=>31, 'service'=>'communal,textile-free-sauna',
    'expires'=>'2027-01-31', 'previous_uses'=>1, 'max_uses'=>2];
$quote = static fn ($rule, $service='communal', $used=0, $today='2027-01-31') =>
    ownerPromoPrice($rule, $service, 4650, $used, $today);
verifyBookingRule($quote($voucher)['amount'] === 1550, 'fixed amount once per basket');
verifyBookingRule($quote($voucher, 'textile-free-sauna')['amount'] === 1550, 'second service');
verifyBookingRule(ownerPromoPrice($voucher, 'communal', 1550, 0, '2027-01-31')['amount'] === 0, 'no residual balance');
$percent = (object) ['kind'=>'percentage','amount'=>100,'service'=>null,'expires'=>null,'max_uses'=>null];
verifyBookingRule($quote($percent, 'slow-sauna', 500)['amount'] === 0, 'unlimited percentage');
$internal = clone $percent;
$internal->kind = 'internal';
foreach ([[$voucher,'slow-sauna'],[$voucher,'communal',1],[$voucher,'communal',0,'2027-02-01'],[$internal]] as $args) {
    try {
        $quote(...$args);
    } catch (FinalPromoUnavailable) {
        continue;
    }
    throw new RuntimeException('Ineligible voucher accepted');
}
$single = clone $percent;
$single->kind = 'single_percent';
foreach ([1, 2, 15] as $guests) {
    $price = ownerPromoPrice($single, 'communal', 1550 * $guests, 100, '2027-01-31', $guests);
    verifyBookingRule($price['discount'] === 1550, 'only one guest free');
}
echo "Voucher rules passed.\n";

verifyBookingRule(ownerFreeWindow(86400,0) && !ownerFreeWindow(86399,0), 'exact 24-hour boundary');
$api = new class {
    public array $data = [];
    public int $calls = 0;
    public function retrieve($intent) {
        return (object)['id'=>$intent,'amount_received'=>1550,'currency'=>'gbp','livemode'=>false,'status'=>'succeeded'];
    }
    public function all($filter) { return $this; }
    public function autoPagingIterator() { yield from $this->data; }
    public function create($args,$options) {
        verifyBookingRule($options['idempotency_key']==='schedule-full-pi_test' && $args['amount']===1550, 'exact card amount');
        ++$this->calls;
        return $this->data[] = (object)($args+['currency'=>'gbp','id'=>'re_example','status'=>'pending']);
    }
};
$client = (object)['paymentIntents'=>$api,'refunds'=>$api];
verifyBookingRule(ownerStripeRefund($client,'pi_test',1550,false,true)['state']==='pending','hold places');
$api->data[0]->status='succeeded';
verifyBookingRule(ownerStripeRefund($client,'pi_test',1550,false,false)['state']==='full' && $api->calls===1,'check without second refund');
echo "Owner refund and timing checks passed.\n";
