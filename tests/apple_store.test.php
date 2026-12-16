<?php
/**
 * App Store Server API hívás adatbázis és Apple-hálózat nélkül.
 * Futtatás: php tests/apple_store.test.php
 */

putenv('API_KEY=test-api-key-123');
putenv('SESSION_ENC_KEY=test-session-key-32-bytes-long!!');
putenv('APPLE_SHARED_SECRET=test-apple-secret');
putenv('APPLE_IAP_ISSUER_ID=8e5fe611-b61b-4e12-a723-3417977c3719');
putenv('APPLE_IAP_KEY_ID=TUS28G493S');
putenv('APPLE_BUNDLE_ID=hu.ducitars.app');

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

$root = 'C:/mgw2';
check(
    'ures kulcsut',
    apple_key_file('', $root) === $root . '/secrets/SubscriptionKey_TUS28G493S.p8',
    $failures
);
check(
    'relativ kulcsut',
    apple_key_file('secrets/SubscriptionKey_TUS28G493S.p8', $root) === $root . '/secrets/SubscriptionKey_TUS28G493S.p8',
    $failures
);
check(
    'abszolut kulcsut',
    apple_key_file('/var/mgw2/secrets/SubscriptionKey_TUS28G493S.p8', $root) === '/var/mgw2/secrets/SubscriptionKey_TUS28G493S.p8'
        && apple_key_file('D:\\keys\\SubscriptionKey_TUS28G493S.p8', $root) === 'D:/keys/SubscriptionKey_TUS28G493S.p8',
    $failures
);

$account = 'CDEF88A5-33C7-4206-9897-4B7E52F6CDF4';
$transaction = array(
    'transactionId' => '2000001270303790',
    'originalTransactionId' => '2000001270303790',
    'productId' => '1ho.VIP',
    'bundleId' => 'hu.ducitars.app',
    'environment' => 'Sandbox',
    'appAccountToken' => strtolower($account),
    'purchaseDate' => 1780000000000,
    'expiresDate' => 1790000000000,
    'price' => 4990000,
    'currency' => 'HUF',
);
$built = apple_purchase_notice($transaction, array('autoRenewStatus' => 1), 1, $account, '2000001270303790', '2026-06-01 12:00:00');
check(
    'sandbox vasarlas',
    $built['ok'] === true
        && $built['notice']['action'] === 'init'
        && $built['notice']['product_id'] === '1ho.VIP'
        && $built['notice']['environment'] === 'sandbox'
        && $built['notice']['price_units'] === 4990
        && $built['notice']['account_token'] === $account
        && $built['notice']['state'] === 'active',
    $failures,
    (string) json_encode($built)
);
$stopped = apple_follow_notice($transaction, array('autoRenewStatus' => 0, 'signedDate' => 1795509932547), 1, $account, '2000001270303790', '2026-06-01 12:00:00');
check(
    'lemondas',
    $stopped['ok'] === true
        && $stopped['notice']['action'] === ''
        && $stopped['notice']['notification_type'] === 'DID_CHANGE_RENEWAL_STATUS'
        && $stopped['notice']['auto_renew'] === false
        && $stopped['notice']['state'] === 'canceled'
        && $stopped['notice']['event_time'] === 1795509932547,
    $failures,
    (string) json_encode($stopped)
);
$foreign = apple_purchase_notice($transaction, null, 1, 'AAAAAAAA-BBBB-4CCC-8DDD-EEEEEEEEEEEE', '2000001270303790', '2026-06-01 12:00:00');
check('masik fiok', $foreign['ok'] === false && $foreign['status'] === 403, $failures);
$inactive = apple_purchase_notice($transaction, null, 2, $account, '2000001270303790', '2026-06-01 12:00:00');
check('nem aktiv', $inactive['ok'] === false && $inactive['status'] === 400, $failures);
$other = $transaction;
$other['transactionId'] = '2000000000000002';
$other['originalTransactionId'] = '2000000000000002';
$mismatch = apple_purchase_notice($other, null, 1, $account, '2000001270303790', '2026-06-01 12:00:00');
check('masik tranzakcio', $mismatch['ok'] === false && $mismatch['status'] === 400, $failures);

$signingKey = false;
$signingPem = '';
if (function_exists('openssl_pkey_new')) {
    $cnf = tempnam(sys_get_temp_dir(), 'applekey');
    file_put_contents((string) $cnf, "[req]\ndistinguished_name = dn\nprompt = no\n[dn]\n");
    $signingKey = openssl_pkey_new(array(
        'digest_alg' => 'sha256',
        'private_key_type' => OPENSSL_KEYTYPE_EC,
        'curve_name' => 'prime256v1',
        'config' => $cnf,
    ));
    if ($signingKey !== false) {
        openssl_pkey_export($signingKey, $signingPem, null, array('config' => $cnf));
    }
    @unlink((string) $cnf);
}
apple_iap_key_override($signingPem !== '' ? $signingPem : null, true);

$calls = array();
apple_store_transport(function (string $url, string $jwt) use (&$calls): array {
    $calls[] = $url;
    if (str_contains($url, 'api.storekit.itunes.apple.com')) {
        return array('status' => 404, 'body' => '{"errorCode":4040010,"errorMessage":"Transaction id not found."}');
    }
    return array('status' => 200, 'body' => '{"environment":"Sandbox","data":[]}');
}, true);
$queried = apple_store_query('2000001270303790');
$calls401 = array();
apple_store_transport(function (string $url, string $jwt) use (&$calls401): array {
    $calls401[] = $url;
    if (str_contains($url, 'api.storekit.itunes.apple.com')) {
        return array('status' => 401, 'body' => '');
    }
    return array('status' => 200, 'body' => '{"environment":"Sandbox","data":[]}');
}, true);
$queried401 = apple_store_query('2000001270303790');
apple_store_transport(null, true);
check(
    'sandbox ujraprobalas',
    $queried['ok'] === true
        && count($calls) === 2
        && str_contains($calls[0], 'https://api.storekit.itunes.apple.com/inApps/v1/subscriptions/2000001270303790')
        && str_contains($calls[1], 'https://api.storekit-sandbox.itunes.apple.com/inApps/v1/subscriptions/2000001270303790')
        && !str_contains(implode(' ', $calls), 'Bearer'),
    $failures,
    (string) json_encode($calls)
);
check(
    'eles 401 utan sandbox',
    $queried401['ok'] === true
        && count($calls401) === 2
        && str_contains($calls401[1], 'api.storekit-sandbox.itunes.apple.com'),
    $failures,
    (string) json_encode($calls401)
);

if ($signingKey === false || $signingPem === '') {
    check('jwt', false, $failures, 'openssl');
} else {
    $jwt = apple_iap_jwt();
    apple_iap_key_override(null, true);
    $parts = is_string($jwt) ? explode('.', $jwt) : array();
    $header = count($parts) === 3 ? json_decode((string) apple_b64url_decode($parts[0]), true) : null;
    $payload = count($parts) === 3 ? json_decode((string) apple_b64url_decode($parts[1]), true) : null;
    $signature = count($parts) === 3 ? apple_b64url_decode($parts[2]) : null;
    $der = is_string($signature) ? apple_es256_der($signature) : null;
    $details = openssl_pkey_get_details($signingKey);
    $public = is_array($details) ? openssl_pkey_get_public($details['key']) : false;
    $verified = $der !== null && $public !== false && openssl_verify($parts[0] . '.' . $parts[1], $der, $public, OPENSSL_ALGO_SHA256) === 1;
    check(
        'jwt',
        is_array($header)
            && ($header['kid'] ?? '') === 'TUS28G493S'
            && is_array($payload)
            && ($payload['iss'] ?? '') === '8e5fe611-b61b-4e12-a723-3417977c3719'
            && ($payload['aud'] ?? '') === 'appstoreconnect-v1'
            && ($payload['bid'] ?? '') === 'hu.ducitars.app'
            && $verified
            && !str_contains((string) $jwt, 'BEGIN PRIVATE KEY'),
        $failures
    );
}

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
