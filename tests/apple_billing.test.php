<?php
/**
 * Apple értesítés feldolgozása adatbázis és Apple-hálózat nélkül.
 * A végpont kapuja külön folyamatban fut.
 * Futtatás: php tests/apple_billing.test.php
 */

if (!defined('SESSION_ENC_KEY')) {
    putenv('API_KEY=test-api-key-123');
    putenv('SESSION_ENC_KEY=test-session-key-32-bytes-long!!');
    putenv('APPLE_SHARED_SECRET=test-apple-secret');
    putenv('APPLE_BUNDLE_ID=hu.ducitars.app');
}

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/apple_billing.php';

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

check('kornyezet', apple_environment_code('PROD') === 'production' && apple_environment_code('Sandbox') === 'sandbox' && apple_environment_code('Foo') === '', $failures);
check('init', apple_clock_action('INITIAL_BUY', '') === 'init', $failures);
check('ujrafizetes init', apple_clock_action('SUBSCRIBED', 'RESUBSCRIBE') === 'init', $failures);
check('elso v2 init', apple_clock_action('SUBSCRIBED', 'INITIAL_BUY') === 'init', $failures);
check('ures subtype nem init', apple_clock_action('SUBSCRIBED', '') === '', $failures);
check('renew', apple_clock_action('DID_RENEW', '') === 'renew' && apple_clock_action('INTERACTIVE_RENEWAL', '') === 'renew' && apple_clock_action('DID_RECOVER', '') === 'renew', $failures);
check('revoke', apple_clock_action('CANCEL', '') === 'revoke' && apple_clock_action('REFUND', '') === 'revoke' && apple_clock_action('REVOKE', '') === 'revoke', $failures);
check('visszairas nem ad napot', apple_clock_action('REFUND_REVERSED', '') === '', $failures);
check('milliunit', apple_price_units(4990000) === 4990 && apple_price_units(0) === 0 && apple_price_units(-5) === 0, $failures);

$revokeTime = apple_event_time('revoke', 1780000000000, 0, 0);
check('visszavonas ideje elter a vasarlastol', $revokeTime === 1780000000001, $failures);

$verified = array(
    'status' => 0,
    'environment' => 'Production',
    'latest_receipt_info' => array(
        array(
            'product_id' => '1ho.VIP',
            'original_transaction_id' => '1000000000000001',
            'expires_date_ms' => '1790000000000',
            'purchase_date_ms' => '1780000000000',
            'app_account_token' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
        ),
        array('product_id' => 'nem-csomag', 'expires_date_ms' => '1890000000000'),
    ),
    'pending_renewal_info' => array(
        array(
            'original_transaction_id' => '1000000000000001',
            'auto_renew_status' => '1',
        ),
    ),
);
$notice = apple_notice_from_v1(
    array('notification_type' => 'INITIAL_BUY'),
    $verified,
    '2026-06-01 12:00:00'
);
check(
    'v1 csomag',
    is_array($notice)
        && $notice['action'] === 'init'
        && $notice['product_id'] === '1ho.VIP'
        && $notice['auto_renew'] === true
        && $notice['state'] === 'active'
        && $notice['price_units'] === 0
        && $notice['account_token'] === 'AAAAAAAA-BBBB-4CCC-8DDD-EEEEEEEEEEEE'
        && $notice['event_time'] === 1780000000000,
    $failures,
    (string) json_encode($notice)
);

$renewal = apple_notice_from_v2(
    array('notificationType' => 'DID_RENEW', 'signedDate' => 1791000000000),
    array(
        'productId' => '12ho.VIPplusdiploma',
        'originalTransactionId' => '2000000000000002',
        'purchaseDate' => 1790500000000,
        'expiresDate' => 1820000000000,
        'appAccountToken' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
        'price' => 14990000,
        'currency' => 'HUF',
        'environment' => 'Sandbox',
    ),
    array('autoRenewStatus' => 0),
    '2026-06-01 12:00:00'
);
check(
    'v2 megujulas',
    is_array($renewal)
        && $renewal['action'] === 'renew'
        && $renewal['product_id'] === '12ho.VIPplusdiploma'
        && $renewal['auto_renew'] === false
        && $renewal['state'] === 'canceled'
        && $renewal['price_units'] === 14990
        && $renewal['currency'] === 'HUF',
    $failures,
    (string) json_encode($renewal)
);
check('ismeretlen termek', apple_notice_from_v1(array('notification_type' => 'INITIAL_BUY'), array(
    'latest_receipt_info' => array(array('product_id' => '3401', 'expires_date_ms' => '1790000000000')),
), '2026-06-01 12:00:00') === null, $failures);

$emptySecret = apple_ipn_accept(array('password' => ''), 'production');
check('ures jelszo', $emptySecret['status'] === 401 && $emptySecret['body']['error'] === 'Érvénytelen titok', $failures);
$wrong = apple_ipn_accept(array('password' => 'rossz', 'notification_type' => 'INITIAL_BUY', 'environment' => 'PROD'), 'production');
check('rossz titok', $wrong['status'] === 401, $failures);
$mismatch = apple_ipn_accept(array(
    'password' => 'test-apple-secret',
    'notification_type' => 'INITIAL_BUY',
    'environment' => 'Sandbox',
    'bid' => 'hu.ducitars.app',
), 'production');
check('sandbox az elesen', $mismatch['status'] === 200 && $mismatch['body']['success'] === true, $failures);
$noReceipt = apple_ipn_accept(array(
    'password' => 'test-apple-secret',
    'notification_type' => 'DID_RENEW',
    'environment' => 'PROD',
    'bid' => 'hu.ducitars.app',
), 'production');
check('hianyzo nyugta', $noReceipt['status'] === 400, $failures);
check('ures torzs', apple_ipn_accept(array(), 'production')['status'] === 400, $failures);

$stored = apple_store_from_stored(array(
    'product_id' => '6ho.VIPdiploma',
    'state' => 'active',
    'expiry' => '2027-01-01 00:00:00',
    'auto_renew' => true,
    'environment' => 'sandbox',
));
$membership = array(
    'active' => true,
    'expires_at' => '2027-01-02 00:00:00',
    'kind' => 'vip',
    'label' => 'VIP',
    'vip_plus' => false,
    'diploma' => false,
    'diplomas' => false,
);
$body = apple_subscription_body($membership, $stored);
check(
    'status torzs',
    $body['success'] === true
        && $body['apple']['linked'] === true
        && $body['apple']['product_id'] === '6ho.VIPdiploma'
        && $body['apple']['kind'] === 'diploma_vip'
        && $body['apple']['environment'] === 'sandbox'
        && $body['apple']['auto_renewing'] === true
        && !isset($body['apple']['original_transaction_id']),
    $failures
);
$blank = apple_subscription_body($membership, apple_store_empty());
check('nincs vasarlas', $blank['apple']['linked'] === false && $blank['apple']['state'] === 'none' && $blank['apple']['environment'] === '', $failures);

$rootPem = '';
$chain = test_chain();
if ($chain === null) {
    check('tesztlanc', false, $failures, 'openssl');
} else {
    $rootPem = $chain['root'];
    apple_root_override($rootPem, true);
    $parsedRoot = openssl_x509_parse(apple_root_pem());
    check('gyoker csere', is_array($parsedRoot), $failures);
    $testPayload = array(
        'notificationType' => 'TEST',
        'data' => array(
            'bundleId' => 'hu.ducitars.app',
            'environment' => 'Production',
        ),
    );
    $jws = test_jws($testPayload, $chain);
    $decoded = apple_jws_decode($jws, $rootPem);
    check('alairt payload', $decoded['ok'] === true && ($decoded['payload']['notificationType'] ?? '') === 'TEST', $failures, (string) json_encode($decoded));
    $accepted = apple_v2_accept($jws, 'production');
    check('teszt ertesites', $accepted['status'] === 200 && $accepted['body']['success'] === true, $failures, (string) json_encode($accepted));
    $tampered = substr($jws, 0, -2) . (substr($jws, -2) === 'aa' ? 'bb' : 'aa');
    $bad = apple_v2_accept($tampered, 'production');
    check('rossz alairas', $bad['status'] === 401 && $bad['body']['error'] === 'Érvénytelen aláírás', $failures, (string) json_encode($bad));
    $foreign = test_jws(array(
        'notificationType' => 'TEST',
        'data' => array('bundleId' => 'hu.other.app', 'environment' => 'Production'),
    ), $chain);
    $ignored = apple_v2_accept($foreign, 'production');
    check('idegen bundle', $ignored['status'] === 200 && $ignored['body']['success'] === true, $failures);
    apple_root_override(null, true);
    $shipped = openssl_x509_parse(apple_root_pem());
    check(
        'apple gyoker',
        is_array($shipped) && ($shipped['subject']['CN'] ?? '') === 'Apple Root CA - G3',
        $failures,
        is_array($shipped) ? (string) ($shipped['subject']['CN'] ?? '') : 'olvashatatlan'
    );
}

function test_cnf(): string
{
    $path = tempnam(sys_get_temp_dir(), 'applecnf');
    file_put_contents($path, "[req]\ndistinguished_name = dn\nprompt = no\n[dn]\n[v3_ca]\nbasicConstraints = critical,CA:TRUE\nkeyUsage = critical,keyCertSign\n[v3_leaf]\nbasicConstraints = CA:FALSE\nkeyUsage = digitalSignature\n");
    return (string) $path;
}

/**
 * @return array{root: string, intermediate: string, leaf: string, key: string}|null
 */
function test_chain(): ?array
{
    if (!function_exists('openssl_pkey_new')) {
        return null;
    }
    $cnf = test_cnf();
    $base = array(
        'digest_alg' => 'sha256',
        'private_key_type' => OPENSSL_KEYTYPE_EC,
        'curve_name' => 'prime256v1',
        'config' => $cnf,
    );
    $rootKey = openssl_pkey_new($base);
    $midKey = openssl_pkey_new($base);
    $leafKey = openssl_pkey_new($base);
    if ($rootKey === false || $midKey === false || $leafKey === false) {
        @unlink($cnf);
        return null;
    }
    $caArgs = $base;
    $caArgs['x509_extensions'] = 'v3_ca';
    $rootCsr = openssl_csr_new(array('commonName' => 'Test Root'), $rootKey, $base);
    $rootCert = $rootCsr === false ? false : openssl_csr_sign($rootCsr, null, $rootKey, 2, $caArgs, 1);
    $midCsr = openssl_csr_new(array('commonName' => 'Test Mid'), $midKey, $base);
    $midCert = ($midCsr === false || $rootCert === false) ? false : openssl_csr_sign($midCsr, $rootCert, $rootKey, 2, $caArgs, 2);
    $leafArgs = $base;
    $leafArgs['x509_extensions'] = 'v3_leaf';
    $leafCsr = openssl_csr_new(array('commonName' => 'Test Leaf'), $leafKey, $base);
    $leafCert = ($leafCsr === false || $midCert === false) ? false : openssl_csr_sign($leafCsr, $midCert, $midKey, 2, $leafArgs, 3);
    if ($rootCert === false || $midCert === false || $leafCert === false) {
        @unlink($cnf);
        return null;
    }
    $rootPem = '';
    $midPem = '';
    $leafPem = '';
    $keyPem = '';
    openssl_x509_export($rootCert, $rootPem);
    openssl_x509_export($midCert, $midPem);
    openssl_x509_export($leafCert, $leafPem);
    openssl_pkey_export($leafKey, $keyPem, null, $base);
    @unlink($cnf);
    if ($rootPem === '' || $midPem === '' || $leafPem === '' || $keyPem === '') {
        return null;
    }
    return array('root' => $rootPem, 'intermediate' => $midPem, 'leaf' => $leafPem, 'key' => $keyPem);
}

function test_cert_b64(string $pem): string
{
    $body = preg_replace('/-----BEGIN CERTIFICATE-----|-----END CERTIFICATE-----|\s+/', '', $pem);
    return is_string($body) ? $body : '';
}

function test_der_to_raw(string $der): string
{
    $offset = 2;
    if ((ord($der[1]) & 0x80) !== 0) {
        $offset = 2 + (ord($der[1]) & 0x7f);
    }
    $ints = array();
    for ($n = 0; $n < 2; $n++) {
        $offset++;
        $len = ord($der[$offset]);
        $offset++;
        if (($len & 0x80) !== 0) {
            $count = $len & 0x7f;
            $len = 0;
            for ($i = 0; $i < $count; $i++) {
                $len = ($len << 8) | ord($der[$offset]);
                $offset++;
            }
        }
        $int = substr($der, $offset, $len);
        $offset += $len;
        if ($int !== '' && ord($int[0]) === 0x00) {
            $int = substr($int, 1);
        }
        $ints[] = str_pad($int, 32, "\x00", STR_PAD_LEFT);
    }
    return $ints[0] . $ints[1];
}

/**
 * @param array<string, mixed> $payload
 * @param array{root: string, intermediate: string, leaf: string, key: string} $chain
 */
function test_jws(array $payload, array $chain): string
{
    $header = array(
        'alg' => 'ES256',
        'x5c' => array(test_cert_b64($chain['leaf']), test_cert_b64($chain['intermediate'])),
    );
    $input = apple_b64url_encode((string) json_encode($header)) . '.' . apple_b64url_encode((string) json_encode($payload));
    $signature = '';
    openssl_sign($input, $signature, $chain['key'], OPENSSL_ALGO_SHA256);
    return $input . '.' . apple_b64url_encode(test_der_to_raw($signature));
}

$php = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/apple_ipn_request.php';

function run_apple(string $php, string $fixture, array $env, string $body): array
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

$noSecret = run_apple($php, $fixture, array('TEST_SCRIPT' => 'apple_ipn', 'TEST_METHOD' => 'POST', 'TEST_APPLE_SECRET' => ''), '{}');
check('titok nelkul', isset($noSecret['error']) && $noSecret['error'] === 'Érvénytelen titok', $failures, (string) json_encode($noSecret));

$get = run_apple($php, $fixture, array(
    'TEST_SCRIPT' => 'apple_ipn',
    'TEST_METHOD' => 'GET',
    'TEST_APPLE_SECRET' => 'test-apple-secret',
), '');
check('get tiltva', isset($get['error']) && $get['error'] === 'Nem engedélyezett metódus', $failures);

$sandboxOnLive = run_apple($php, $fixture, array(
    'TEST_SCRIPT' => 'apple_ipn',
    'TEST_METHOD' => 'POST',
    'TEST_APPLE_SECRET' => 'test-apple-secret',
), (string) json_encode(array(
    'password' => 'test-apple-secret',
    'notification_type' => 'INITIAL_BUY',
    'environment' => 'Sandbox',
    'bid' => 'hu.ducitars.app',
)));
check('vegpont sandbox az elesen', isset($sandboxOnLive['success']) && $sandboxOnLive['success'] === true, $failures, (string) json_encode($sandboxOnLive));

$statusFixture = __DIR__ . '/fixtures/apple_status_request.php';
$noKey = run_apple($php, $statusFixture, array('TEST_METHOD' => 'POST'), '');
check('status kulcs nelkul', isset($noKey['error']) && $noKey['error'] === 'Érvénytelen API kulcs', $failures, (string) json_encode($noKey));
$getStatus = run_apple($php, $statusFixture, array('TEST_METHOD' => 'GET', 'TEST_API_KEY' => 'test-api-key-123'), '');
check('status get tiltva', isset($getStatus['error']) && $getStatus['error'] === 'Nem engedélyezett metódus', $failures);
$noSession = run_apple($php, $statusFixture, array('TEST_METHOD' => 'POST', 'TEST_API_KEY' => 'test-api-key-123'), '');
check('status session nelkul', isset($noSession['error']) && $noSession['error'] === 'Érvénytelen vagy hiányzó token', $failures, (string) json_encode($noSession));

$mismatch = run_apple($php, $fixture, array(
    'TEST_SCRIPT' => 'apple_ipn_sandbox',
    'TEST_METHOD' => 'POST',
    'TEST_APPLE_SECRET' => 'test-apple-secret',
), (string) json_encode(array(
    'password' => 'sandbox-secret-should-not-appear',
    'notification_type' => 'INITIAL_BUY',
    'environment' => 'Sandbox',
)));
check('sandbox rossz jelszo', isset($mismatch['error']) && $mismatch['error'] === 'Érvénytelen titok', $failures, (string) json_encode($mismatch));

$sandboxGet = run_apple($php, $fixture, array(
    'TEST_SCRIPT' => 'apple_ipn_sandbox',
    'TEST_METHOD' => 'GET',
    'TEST_APPLE_SECRET' => 'test-apple-secret',
), '');
check('sandbox get tiltva', isset($sandboxGet['error']) && $sandboxGet['error'] === 'Nem engedélyezett metódus', $failures);

$badShape = run_apple($php, $fixture, array(
    'TEST_SCRIPT' => 'apple_ipn_sandbox',
    'TEST_METHOD' => 'POST',
    'TEST_APPLE_SECRET' => 'test-apple-secret',
), (string) json_encode(array('signedPayload' => 'aa.bb.SIGNEDPAYLOADSECRETVALUE')));
check('sandbox hibas jws', isset($badShape['error']) && $badShape['error'] === 'Hibás üzenet', $failures, (string) json_encode($badShape));

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
