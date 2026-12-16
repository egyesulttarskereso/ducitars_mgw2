<?php
/**
 * Play értesítés feldolgozása DB és Google nélkül.
 * A végpont kapuja külön folyamatban fut.
 * Futtatás: php tests/play_billing.test.php
 */

if (!defined('SESSION_ENC_KEY')) {
    putenv('API_KEY=test-api-key-123');
    putenv('SESSION_ENC_KEY=test-session-key-32-bytes-long!!');
    putenv('PLAY_RTDN_TOKEN=test-play-token');
    putenv('PLAY_PACKAGE_NAME=hu.ducitars.app');
}

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/play_billing.php';

$failures = 0;

function check(string $label, bool $condition, int &$failures, string $detail = ''): void
{
    if ($condition) {
        echo "PASS: $label\n";
    } else {
        echo "FAIL: $label" . ($detail !== '' ? " ($detail)" : '') . "\n";
        $failures++;
    }
}

function envelope(array $payload): array
{
    return array('message' => array('data' => base64_encode((string) json_encode($payload))));
}

check(
    'bevetel naplo csak production',
    subscription_income_log_enabled('production')
        && !subscription_income_log_enabled('development')
        && !subscription_income_log_enabled('staging')
        && !subscription_income_log_enabled(''),
    $failures
);

$plain = array('vip_plus' => false, 'diploma' => false);
$plusPack = array('vip_plus' => true, 'diploma' => true);
$current = array(
    'subscription_time' => '2026-01-01 00:00:00',
    'pay_vipplus_mode' => 'no',
    'pay_diploma_mode' => 'no',
    'diploma_mode' => 'no',
);

$grant = play_grant_update($current, $plain, 30, '2026-06-01 12:00:00', false);
check(
    'lejart lejarathoz a mostani ido',
    $grant['subscription_time'] === '2026-07-01 12:00:00' && $grant['pay_vipplus_mode'] === 'no' && $grant['diploma_mode'] === 'no',
    $failures
);

$kept = play_grant_update(array(
    'subscription_time' => '2027-01-01 00:00:00',
    'pay_vipplus_mode' => 'yes',
    'pay_diploma_mode' => 'no',
    'diploma_mode' => 'yes',
), $plain, 30, '2026-06-01 12:00:00', false);
check(
    'meglevo lejarathoz ad',
    $kept['subscription_time'] === '2027-01-31 00:00:00' && $kept['pay_vipplus_mode'] === 'yes' && $kept['diploma_mode'] === 'yes',
    $failures
);

$plus = play_grant_update($current, $plusPack, 186, '2026-06-01 12:00:00', false);
check(
    'VIP+ es diploma kapcsolo',
    $plus['pay_vipplus_mode'] === 'yes'
        && $plus['pay_diploma_mode'] === 'yes'
        && $plus['diploma_mode'] === 'yes'
        && !array_key_exists('vipplus_time', $plus),
    $failures
);

$valentine = play_grant_update($current, $plain, 30, '2026-02-14 09:00:00', true);
check(
    'februar 14 sima VIP bol VIP+',
    $valentine['pay_vipplus_mode'] === 'yes'
        && $valentine['pay_diploma_mode'] === 'no'
        && $valentine['diploma_mode'] === 'no'
        && $valentine['subscription_time'] === '2026-03-16 09:00:00',
    $failures
);
$valentineDiploma = play_grant_update($current, array('vip_plus' => false, 'diploma' => true), 30, '2026-02-14 09:00:00', true);
check(
    'februar 14 diplomas VIP bol diplomas VIP+',
    $valentineDiploma['pay_vipplus_mode'] === 'yes'
        && $valentineDiploma['pay_diploma_mode'] === 'yes'
        && $valentineDiploma['diploma_mode'] === 'yes',
    $failures
);
$extendedPlus = play_grant_update(array(
    'subscription_time' => '2027-01-01 12:00:00',
    'pay_vipplus_mode' => 'no',
    'pay_diploma_mode' => 'no',
    'diploma_mode' => 'no',
), array('vip_plus' => true, 'diploma' => false), 30, '2026-11-09 12:00:00', false);
check(
    'elo VIP-re a VIP+ nap hozzaad',
    $extendedPlus['subscription_time'] === '2027-01-31 12:00:00'
        && $extendedPlus['pay_vipplus_mode'] === 'yes'
        && $extendedPlus['pay_diploma_mode'] === 'no',
    $failures
);

$revoked = play_revoke_update(array(
    'subscription_time' => '2027-03-02 00:00:00',
    'pay_vipplus_mode' => 'yes',
    'pay_diploma_mode' => 'yes',
    'diploma_mode' => 'yes',
), 30);
check(
    'levonas a megmaradt napot hagyja',
    $revoked['subscription_time'] === '2027-01-31 00:00:00'
        && !array_key_exists('vipplus_time', $revoked)
        && $revoked['diploma_mode'] === 'yes'
        && $revoked['pay_vipplus_mode'] === 'yes',
    $failures
);

check('napok', play_package_days(1) === 30 && play_package_days(3) === 93 && play_package_days(6) === 186 && play_package_days(12) === 365, $failures);
check('2for1 nap', play_grant_days(1, true) === 60 && play_grant_days(12, false) === 365, $failures);
check('karacsony nap', play_grant_days(1, false, true) === 60 && play_grant_days(1, true, true) === 120 && play_grant_days(12, false, true) === 730, $failures);
check(
    'karacsony visszavont nap',
    play_revoke_days(
        array(array('kind' => 'init'), array('kind' => 'renew')),
        1,
        false,
        true
    ) === 90,
    $failures
);
check(
    'visszavont nap osszeg',
    play_revoke_days(
        array(array('kind' => 'init'), array('kind' => 'renew'), array('kind' => 'revoke')),
        1,
        true
    ) === 90,
    $failures
);
check('csak vetel es hosszabbitas', play_clock_action(4, 'subscription') === 'init' && play_clock_action(2, 'subscription') === 'renew' && play_clock_action(3, 'subscription') === '' && play_clock_action(12, 'subscription') === 'revoke' && play_clock_action(0, 'voided') === 'revoke', $failures);
check('akcio napok', play_is_valentine('2026-02-14 00:00:00') && play_is_christmas('2026-12-25 23:00:00') && play_is_christmas('2026-12-26 01:00:00') && !play_is_christmas('2026-12-24 12:00:00'), $failures);
$priced = play_line_price(array(
    'autoRenewingPlan' => array('recurringPrice' => array('currencyCode' => 'eur', 'units' => '12', 'nanos' => 500000000)),
));
check('ar units', $priced['currency'] === 'EUR' && $priced['units'] === 12 && $priced['nanos'] === 500000000, $failures);

$livePlus = play_membership_view(array(
    'subscription_time' => '2027-03-02 00:00:00',
    'pay_vipplus_mode' => 'yes',
    'pay_diploma_mode' => 'yes',
    'school' => 'f&#337;iskola',
), '2026-11-04 12:00:00');
check(
    'elo diploma plusz',
    $livePlus['active'] === true && $livePlus['kind'] === 'diploma_vip_plus' && $livePlus['label'] === 'Diplomás VIP+' && $livePlus['expires_at'] === '2027-03-02 00:00:00' && $livePlus['diplomas'] === true,
    $failures
);
$endedKind = play_membership_view(array(
    'subscription_time' => '2026-01-01 00:00:00',
    'pay_vipplus_mode' => 'yes',
    'pay_diploma_mode' => 'yes',
    'school' => 'érettségi',
), '2026-11-04 12:00:00');
check('lejart fajta none', $endedKind['active'] === false && $endedKind['kind'] === 'none' && $endedKind['expires_at'] === '2026-01-01 00:00:00' && $endedKind['vip_plus'] === false && $endedKind['diplomas'] === false, $failures);
check(
    'vegzettseg',
    play_school_diplomas('f&#337;iskola')
        && play_school_diplomas('egyetem')
        && !play_school_diplomas(to_db_charset('posztgraduális'))
        && !play_school_diplomas('érettségi')
        && !play_school_diplomas(''),
    $failures
);

$canceledPlay = play_store_from_google(array(
    'subscriptionState' => 'SUBSCRIPTION_STATE_CANCELED',
    'lineItems' => array(array(
        'productId' => '3512',
        'expiryTime' => '2027-06-01T22:00:00Z',
        'autoRenewingPlan' => array('autoRenewEnabled' => false),
    )),
));
check(
    'lemondott megujulas',
    $canceledPlay['linked'] === true
        && $canceledPlay['state'] === 'canceled'
        && $canceledPlay['auto_renewing'] === false
        && $canceledPlay['kind'] === 'vip_plus'
        && $canceledPlay['product_id'] === '3512',
    $failures
);
$renewing = play_store_from_google(array(
    'subscriptionState' => 'SUBSCRIPTION_STATE_ACTIVE',
    'lineItems' => array(array(
        'productId' => '3606',
        'expiryTime' => '2027-01-01T22:00:00Z',
        'autoRenewingPlan' => array('autoRenewEnabled' => true),
    )),
));
check('aktiv diplomás megujul', $renewing['state'] === 'active' && $renewing['auto_renewing'] === true && $renewing['kind'] === 'diploma_vip', $failures);
check('nincs play', play_store_empty()['linked'] === false && play_store_empty()['state'] === 'none', $failures);

$purchase = array(
    'subscriptionState' => 'SUBSCRIPTION_STATE_ACTIVE',
    'acknowledgementState' => 'ACKNOWLEDGEMENT_STATE_PENDING',
    'externalAccountIdentifiers' => array(
        'obfuscatedExternalAccountId' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
    ),
    'lineItems' => array(
        array('productId' => '3406', 'expiryTime' => '2026-12-01T22:00:00Z'),
        array('productId' => '3512', 'expiryTime' => '2027-06-01T22:00:00Z'),
    ),
);
$ent = play_entitlement_from_purchase($purchase);
check(
    'kesobbi csomag',
    $ent !== null
        && $ent['product_id'] === '3512'
        && $ent['vip_plus'] === true
        && $ent['grant'] === true
        && $ent['acknowledge'] === true
        && $ent['account_token'] === 'AAAAAAAA-BBBB-4CCC-8DDD-EEEEEEEEEEEE'
        && $ent['expiry'] === '2027-06-02 00:00:00'
        && $ent['subscription_id'] === '35',
    $failures
);
$basePlan = play_entitlement_from_purchase(array(
    'subscriptionState' => 'SUBSCRIPTION_STATE_ACTIVE',
    'lineItems' => array(array(
        'productId' => '35',
        'expiryTime' => '2027-06-01T22:00:00Z',
        'offerDetails' => array('basePlanId' => '3512'),
        'autoRenewingPlan' => array('autoRenewEnabled' => true),
    )),
));
check(
    'base plan a csomag',
    is_array($basePlan)
        && $basePlan['product_id'] === '3512'
        && $basePlan['subscription_id'] === '35'
        && $basePlan['months'] === 12
        && $basePlan['vip_plus'] === true,
    $failures
);
check(
    'play termek az elofizetes',
    play_store_subscription_id('3512') === '35'
        && play_store_subscription_id('35') === '35'
        && play_store_subscription_id('9999') === '',
    $failures
);
check('ismeretlen csomag', play_entitlement_from_purchase(array(
    'subscriptionState' => 'SUBSCRIPTION_STATE_ACTIVE',
    'lineItems' => array(array('productId' => '9999', 'expiryTime' => '2026-12-01T00:00:00Z')),
)) === null, $failures);

$payload = play_pubsub_payload(envelope(array(
    'packageName' => 'hu.ducitars.app',
    'testNotification' => array('version' => '1.0'),
)));
check('teszt ut', $payload !== null && play_rtdn_route($payload) === 'test', $failures);

$subPayload = array(
    'packageName' => 'hu.ducitars.app',
    'subscriptionNotification' => array(
        'notificationType' => 4,
        'purchaseToken' => 'abcdefghijklmnopqrstuv',
        'subscriptionId' => '3401',
    ),
);
check('elofizetes ut', play_rtdn_route($subPayload) === 'subscription', $failures);
check('masik app', play_rtdn_route(array('packageName' => 'other.app', 'subscriptionNotification' => array())) === 'invalid', $failures);
check('rovid token', play_rtdn_purchase_token($subPayload, 'subscription') === 'abcdefghijklmnopqrstuv', $failures);
check('allapot rovid', play_state_code('SUBSCRIPTION_STATE_IN_GRACE_PERIOD') === 'grace' && play_state_code('SUBSCRIPTION_STATE_CANCELED') === 'canceled', $failures);
check('rendeles', play_order_id('GPA.1234-5678-9012-34567') === 'GPA.1234-5678-9012-34567' && play_order_id('rossz order') === '', $failures);
$eventPayload = array(
    'eventTimeMillis' => '1730700000000',
    'subscriptionNotification' => array('notificationType' => 2),
);
check('esemeny ido', play_event_time($eventPayload) === 1730700000000, $failures);
check('ertesites tipus', play_notification_type($eventPayload, 'subscription') === 2 && play_notification_type($eventPayload, 'voided') === 0, $failures);
check(
    'ertesites nev',
    play_notification_label(4, 'subscription') === 'SUBSCRIPTION_PURCHASED'
        && play_notification_label(2, 'subscription') === 'SUBSCRIPTION_RENEWED'
        && play_notification_label(12, 'subscription') === 'SUBSCRIPTION_REVOKED'
        && play_notification_label(0, 'voided') === 'VOIDED'
        && play_notification_label(20, 'subscription') === 'SUBSCRIPTION_PENDING_PURCHASE_CANCELED'
        && play_notification_label(99, 'subscription') === 'TYPE_99',
    $failures
);

check('ures token', play_rtdn_purchase_token(array(
    'subscriptionNotification' => array('purchaseToken' => 'short'),
), 'subscription') === null, $failures);

$accepted = play_rtdn_accept(envelope(array(
    'packageName' => 'hu.ducitars.app',
    'testNotification' => array('version' => '1.0'),
)));
check('teszt valasz', $accepted['status'] === 200 && $accepted['body']['success'] === true, $failures);
check('rossz boritek', play_rtdn_accept(array('message' => array('data' => '%%%')))['status'] === 400, $failures);

$php = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/play_rtdn_request.php';

function run_rtdn(string $php, string $fixture, array $env, string $body): array
{
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    $env = array_merge($_ENV, getenv() ?: array(), $env);
    if ($body !== '') {
        $env['TEST_BODY'] = $body;
    }
    $proc = proc_open(escapeshellarg($php) . ' ' . escapeshellarg($fixture), $descriptors, $pipes, null, $env);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $decoded = json_decode((string) $stdout, true);
    return is_array($decoded) ? $decoded : array('raw' => $stdout);
}

$missing = run_rtdn($php, $fixture, array('TEST_METHOD' => 'POST', 'TEST_PLAY_TOKEN' => 'test-play-token'), '{}');
check('token nelkul', isset($missing['error']) && $missing['error'] === 'Érvénytelen token', $failures, (string) json_encode($missing));

$testNote = json_encode(envelope(array(
    'packageName' => 'hu.ducitars.app',
    'testNotification' => array('version' => '1.0'),
)));
$ok = run_rtdn($php, $fixture, array(
    'TEST_METHOD' => 'POST',
    'TEST_PLAY_TOKEN' => 'test-play-token',
    'TEST_QUERY_TOKEN' => 'test-play-token',
), (string) $testNote);
check('teszt ertesites', isset($ok['success']) && $ok['success'] === true, $failures, (string) json_encode($ok));

$get = run_rtdn($php, $fixture, array(
    'TEST_METHOD' => 'GET',
    'TEST_PLAY_TOKEN' => 'test-play-token',
    'TEST_QUERY_TOKEN' => 'test-play-token',
), '');
check('get tiltva', isset($get['error']) && $get['error'] === 'Nem engedélyezett metódus', $failures);

$memberFixture = __DIR__ . '/fixtures/play_member_request.php';
foreach (array('play_status', 'play_cancel') as $script) {
    $noKey = run_rtdn($php, $memberFixture, array('TEST_SCRIPT' => $script, 'TEST_METHOD' => 'POST'), '');
    check($script . ' kulcs nelkul', isset($noKey['error']) && $noKey['error'] === 'Érvénytelen API kulcs', $failures, (string) json_encode($noKey));
    $getMember = run_rtdn($php, $memberFixture, array(
        'TEST_SCRIPT' => $script,
        'TEST_METHOD' => 'GET',
        'TEST_API_KEY' => 'test-api-key-123',
    ), '');
    check($script . ' get tiltva', isset($getMember['error']) && $getMember['error'] === 'Nem engedélyezett metódus', $failures, (string) json_encode($getMember));
    $noSession = run_rtdn($php, $memberFixture, array(
        'TEST_SCRIPT' => $script,
        'TEST_METHOD' => 'POST',
        'TEST_API_KEY' => 'test-api-key-123',
    ), '');
    check($script . ' session nelkul', isset($noSession['error']) && $noSession['error'] === 'Érvénytelen vagy hiányzó token', $failures, (string) json_encode($noSession));
}

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
