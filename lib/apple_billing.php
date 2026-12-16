<?php
/**
 * App Store előfizetés. Az 1-es értesítés jelszava a shared secret, a
 * nyugtát a verifyReceipt ellenőrzi. A 2-es értesítés signedPayload, az
 * Apple Root CA-G3 lánccal. A napok és a jelzők a Play képletét követik.
 * A bundle hu.ducitars.app. Üres APPLE_SHARED_SECRET mellett az IPN 401.
 */

require_once __DIR__ . '/apple_subscription.php';
require_once __DIR__ . '/play_billing.php';

function apple_secret(): string
{
    if (defined('APPLE_SHARED_SECRET')) {
        return APPLE_SHARED_SECRET;
    }
    $fromEnv = getenv('APPLE_SHARED_SECRET');
    return is_string($fromEnv) ? $fromEnv : '';
}

function apple_bundle_id(): string
{
    return defined('APPLE_BUNDLE_ID') ? APPLE_BUNDLE_ID : '';
}

/**
 * A teszt a saját gyökerét adja. null: a repóban lévő Apple Root CA-G3.
 */
function apple_root_override(?string $pem = null, bool $set = false): ?string
{
    static $value = null;
    if ($set) {
        $value = $pem;
    }
    return $value;
}

function apple_root_pem(): string
{
    $override = apple_root_override();
    if (is_string($override) && $override !== '') {
        return $override;
    }
    $path = __DIR__ . '/certs/AppleRootCA-G3.pem';
    $pem = is_file($path) ? file_get_contents($path) : false;
    return is_string($pem) ? $pem : '';
}

/**
 * A teszt a verifyReceipt helyett kész választ ad. A második argumentum
 * true, ha cserélni kell a kezelőt.
 *
 * @param (callable(string, string): array<string, mixed>|false)|null $handler
 * @return (callable(string, string): array<string, mixed>|false)|null
 */
function apple_verify_handler(?callable $handler = null, bool $replace = false): ?callable
{
    static $current = null;
    if ($replace) {
        $current = $handler;
    }
    return $current;
}

/** production, sandbox, vagy üres, ha a mező ismeretlen. */
function apple_environment_code(string $raw): string
{
    $raw = strtolower(trim($raw));
    if ($raw === 'prod' || $raw === 'production') {
        return 'production';
    }
    if ($raw === 'sandbox') {
        return 'sandbox';
    }
    return '';
}

/**
 * init: első vásárlás. renew: megújítás. revoke: visszatérítés.
 * A többi típus nem mozgatja az órát.
 */
function apple_clock_action(string $type, string $subtype): string
{
    if ($type === 'INITIAL_BUY') {
        return 'init';
    }
    if ($type === 'SUBSCRIBED' && ($subtype === 'INITIAL_BUY' || $subtype === 'RESUBSCRIBE')) {
        return 'init';
    }
    if ($type === 'DID_RENEW' || $type === 'INTERACTIVE_RENEWAL' || $type === 'DID_RECOVER') {
        return 'renew';
    }
    if ($type === 'CANCEL' || $type === 'REFUND' || $type === 'REVOKE') {
        return 'revoke';
    }
    return '';
}

/** Az App Store ár milliunit. A könyvelt összeg ennek ezredrésze. */
function apple_price_units(int $milliunits): int
{
    if ($milliunits <= 0) {
        return 0;
    }
    $units = intdiv($milliunits, 1000);
    return $units > 2000000000 ? 2000000000 : $units;
}

function apple_ms(mixed $raw): int
{
    if (is_int($raw)) {
        return $raw > 0 ? $raw : 0;
    }
    if (!is_string($raw) || $raw === '' || !ctype_digit($raw) || strlen($raw) > 18) {
        return 0;
    }
    return (int) $raw;
}

/** A milliszekundum Europe/Budapest fali idő. Túl rövid vagy túl hosszú érték: null. */
function apple_ms_local(int $ms): ?string
{
    if ($ms < 1000000000000 || $ms > 100000000000000) {
        return null;
    }
    $when = new DateTimeImmutable('@' . intdiv($ms, 1000));
    return $when->setTimezone(new DateTimeZone('Europe/Budapest'))->format('Y-m-d H:i:s');
}

/**
 * A visszavonás ideje nem lehet a vásárlás ideje, mert a VIP-sor
 * egyedi kulcsa a vásárlás és az eseményidő.
 */
function apple_event_time(string $action, int $purchaseMs, int $revocationMs, int $signedMs): int
{
    if ($action === 'revoke') {
        if ($revocationMs > 0) {
            return $revocationMs;
        }
        if ($signedMs > 0 && $signedMs !== $purchaseMs) {
            return $signedMs;
        }
        return $purchaseMs > 0 ? $purchaseMs + 1 : 0;
    }
    if ($purchaseMs > 0) {
        return $purchaseMs;
    }
    return $signedMs > 0 ? $signedMs : 0;
}

function apple_store_state(string $type, string $action, bool $autoRenew, string $expiry, string $now): string
{
    if ($action === 'revoke') {
        return 'revoked';
    }
    if ($type === 'DID_FAIL_TO_RENEW' || $type === 'GRACE_PERIOD') {
        return 'grace';
    }
    if ($type === 'EXPIRED' || $type === 'GRACE_PERIOD_EXPIRED' || ($expiry !== '' && $expiry <= $now)) {
        return 'expired';
    }
    if (!$autoRenew) {
        return 'canceled';
    }
    return 'active';
}

function apple_flag_on(mixed $value): bool
{
    return $value === 1 || $value === '1' || $value === true;
}

function apple_id_ok(string $value): bool
{
    return preg_match('/^[0-9]{1,64}$/', $value) === 1;
}

function apple_type_ok(string $value): bool
{
    return preg_match('/^[A-Z_]{1,32}$/', $value) === 1;
}

function apple_b64url_decode(string $data): ?string
{
    if ($data === '' || preg_match('/^[A-Za-z0-9_-]+$/', $data) !== 1) {
        return null;
    }
    $data = strtr($data, '-_', '+/');
    $pad = strlen($data) % 4;
    if ($pad > 0) {
        $data .= str_repeat('=', 4 - $pad);
    }
    $raw = base64_decode($data, true);
    return is_string($raw) ? $raw : null;
}

function apple_b64url_encode(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

function apple_asn1_len(int $length): string
{
    if ($length < 128) {
        return chr($length);
    }
    return "\x81" . chr($length);
}

function apple_asn1_int(string $part): string
{
    $part = ltrim($part, "\x00");
    if ($part === '') {
        $part = "\x00";
    }
    if ((ord($part[0]) & 0x80) !== 0) {
        $part = "\x00" . $part;
    }
    return "\x02" . apple_asn1_len(strlen($part)) . $part;
}

/** Az OpenSSL DER aláírása nyers R||S, mert a JWT ES256 így utazik. */
function apple_der_to_raw(string $der): ?string
{
    if (strlen($der) < 8 || ord($der[0]) !== 0x30) {
        return null;
    }
    $offset = 2;
    if ((ord($der[1]) & 0x80) !== 0) {
        $count = ord($der[1]) & 0x7f;
        if ($count < 1 || $count > 2) {
            return null;
        }
        $offset = 2 + $count;
    }
    $parts = array();
    for ($n = 0; $n < 2; $n++) {
        if ($offset >= strlen($der) || ord($der[$offset]) !== 0x02) {
            return null;
        }
        $offset++;
        if ($offset >= strlen($der)) {
            return null;
        }
        $len = ord($der[$offset]);
        $offset++;
        if (($len & 0x80) !== 0) {
            $count = $len & 0x7f;
            if ($count < 1 || $count > 2) {
                return null;
            }
            $len = 0;
            for ($i = 0; $i < $count; $i++) {
                if ($offset >= strlen($der)) {
                    return null;
                }
                $len = ($len << 8) | ord($der[$offset]);
                $offset++;
            }
        }
        if ($len < 1 || $offset + $len > strlen($der)) {
            return null;
        }
        $int = ltrim(substr($der, $offset, $len), "\x00");
        $offset += $len;
        if (strlen($int) > 32) {
            return null;
        }
        $parts[] = str_pad($int, 32, "\x00", STR_PAD_LEFT);
    }
    return $parts[0] . $parts[1];
}

/** A JWS nyers R||S aláírása DER, mert az OpenSSL így ellenőriz. */
function apple_es256_der(string $raw): ?string
{
    if (strlen($raw) !== 64) {
        return null;
    }
    $body = apple_asn1_int(substr($raw, 0, 32)) . apple_asn1_int(substr($raw, 32, 32));
    return "\x30" . apple_asn1_len(strlen($body)) . $body;
}

function apple_pem_cert(string $derOrB64): ?string
{
    $padded = strtr($derOrB64, '-_', '+/');
    $mod = strlen($padded) % 4;
    if ($mod > 0) {
        $padded .= str_repeat('=', 4 - $mod);
    }
    $der = base64_decode($padded, true);
    if (!is_string($der) || $der === '') {
        $der = $derOrB64;
    }
    if ($der === '' || strlen($der) > 20000) {
        return null;
    }
    $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END CERTIFICATE-----\n";
    return openssl_x509_read($pem) !== false ? $pem : null;
}

/**
 * Az x5c levél tanúsítványa, ha a lánc a megadott gyökérig ér.
 *
 * @param list<mixed> $x5c
 */
function apple_chain_leaf(array $x5c, string $rootPem): ?string
{
    if ($x5c === array() || count($x5c) > 5 || $rootPem === '' || openssl_x509_read($rootPem) === false) {
        return null;
    }
    $certs = array();
    foreach ($x5c as $item) {
        if (!is_string($item) || $item === '') {
            return null;
        }
        $pem = apple_pem_cert($item);
        if ($pem === null) {
            return null;
        }
        $certs[] = $pem;
    }
    $last = count($certs) - 1;
    for ($i = 0; $i < $last; $i++) {
        $linked = openssl_x509_verify($certs[$i], $certs[$i + 1]);
        if ($linked !== 1) {
            return null;
        }
    }
    $anchored = openssl_x509_verify($certs[$last], $rootPem);
    if ($anchored !== 1) {
        return null;
    }
    return $certs[0];
}

/**
 * @return array{ok: true, payload: array<string, mixed>}|array{ok: false, error: string}
 */
function apple_jws_decode(string $jws, string $rootPem): array
{
    $parts = explode('.', $jws);
    if (count($parts) !== 3) {
        return array('ok' => false, 'error' => 'format');
    }
    $headerRaw = apple_b64url_decode($parts[0]);
    $payloadRaw = apple_b64url_decode($parts[1]);
    $signature = apple_b64url_decode($parts[2]);
    if ($headerRaw === null || $payloadRaw === null || $signature === null) {
        return array('ok' => false, 'error' => 'format');
    }
    $header = json_decode($headerRaw, true);
    $payload = json_decode($payloadRaw, true);
    if (!is_array($header) || !is_array($payload)) {
        return array('ok' => false, 'error' => 'format');
    }
    $alg = isset($header['alg']) && is_string($header['alg']) ? $header['alg'] : '';
    if ($alg !== 'ES256' || !isset($header['x5c']) || !is_array($header['x5c'])) {
        return array('ok' => false, 'error' => 'format');
    }
    if (!function_exists('openssl_verify')) {
        return array('ok' => false, 'error' => 'signature');
    }
    $leaf = apple_chain_leaf($header['x5c'], $rootPem);
    $der = apple_es256_der($signature);
    if ($leaf === null || $der === null) {
        return array('ok' => false, 'error' => 'signature');
    }
    $key = openssl_pkey_get_public($leaf);
    if ($key === false) {
        return array('ok' => false, 'error' => 'signature');
    }
    $verified = openssl_verify($parts[0] . '.' . $parts[1], $der, $key, OPENSSL_ALGO_SHA256);
    if ($verified !== 1) {
        return array('ok' => false, 'error' => 'signature');
    }
    return array('ok' => true, 'payload' => $payload);
}

/**
 * @param array<string, mixed>|false $verified
 * @return array<string, mixed>|null
 */
function apple_notice_from_v1(array $body, array|false $verified, string $now): ?array
{
    if (!is_array($verified)) {
        return null;
    }
    $rows = $verified['latest_receipt_info'] ?? null;
    if (!is_array($rows)) {
        return null;
    }
    $best = null;
    $bestExpiry = 0;
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $product = isset($row['product_id']) ? (string) $row['product_id'] : '';
        if (apple_subscription_parse($product) === null) {
            continue;
        }
        $expiryMs = apple_ms($row['expires_date_ms'] ?? 0);
        if ($expiryMs >= $bestExpiry) {
            $best = $row;
            $bestExpiry = $expiryMs;
        }
    }
    if ($best === null) {
        return null;
    }
    $type = isset($body['notification_type']) ? (string) $body['notification_type'] : '';
    if (!apple_type_ok($type)) {
        return null;
    }
    $productId = (string) $best['product_id'];
    $original = isset($best['original_transaction_id']) ? (string) $best['original_transaction_id'] : '';
    if (!apple_id_ok($original)) {
        return null;
    }
    $expiry = apple_ms_local($bestExpiry);
    if ($expiry === null) {
        return null;
    }
    $purchaseMs = apple_ms($best['purchase_date_ms'] ?? 0);
    $revocationMs = apple_ms($best['cancellation_date_ms'] ?? 0);
    $action = apple_clock_action($type, '');
    $autoRenew = false;
    $pending = $verified['pending_renewal_info'] ?? null;
    if (is_array($pending)) {
        foreach ($pending as $item) {
            if (!is_array($item)) {
                continue;
            }
            $pendingId = isset($item['original_transaction_id']) ? (string) $item['original_transaction_id'] : '';
            if ($pendingId === $original) {
                $autoRenew = apple_flag_on($item['auto_renew_status'] ?? 0);
            }
        }
    }
    $account = isset($best['app_account_token']) ? strtoupper((string) $best['app_account_token']) : '';
    return array(
        'notification_type' => $type,
        'action' => $action,
        'product_id' => $productId,
        'original_transaction_id' => $original,
        'account_token' => $account,
        'expiry' => $expiry,
        'event_time' => apple_event_time($action, $purchaseMs, $revocationMs, 0),
        'auto_renew' => $autoRenew,
        'price_units' => 0,
        'currency' => '',
        'state' => apple_store_state($type, $action, $autoRenew, $expiry, $now),
    );
}

/**
 * @param array<string, mixed> $outer
 * @param array<string, mixed> $transaction
 * @param array<string, mixed>|null $renewal
 * @return array<string, mixed>|null
 */
function apple_notice_from_v2(array $outer, array $transaction, ?array $renewal, string $now): ?array
{
    $type = isset($outer['notificationType']) ? (string) $outer['notificationType'] : '';
    $subtype = isset($outer['subtype']) ? (string) $outer['subtype'] : '';
    if (!apple_type_ok($type) || ($subtype !== '' && !apple_type_ok($subtype))) {
        return null;
    }
    $productId = isset($transaction['productId']) ? (string) $transaction['productId'] : '';
    if (apple_subscription_parse($productId) === null) {
        return null;
    }
    $original = isset($transaction['originalTransactionId']) ? (string) $transaction['originalTransactionId'] : '';
    if (!apple_id_ok($original)) {
        return null;
    }
    $expiryMs = apple_ms($transaction['expiresDate'] ?? 0);
    $expiry = apple_ms_local($expiryMs);
    if ($expiry === null) {
        return null;
    }
    $action = apple_clock_action($type, $subtype);
    $autoRenew = is_array($renewal) && apple_flag_on($renewal['autoRenewStatus'] ?? 0);
    $account = isset($transaction['appAccountToken']) ? strtoupper((string) $transaction['appAccountToken']) : '';
    $currency = isset($transaction['currency']) ? strtoupper((string) $transaction['currency']) : '';
    if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
        $currency = '';
    }
    $price = apple_ms($transaction['price'] ?? 0);
    return array(
        'notification_type' => $type,
        'action' => $action,
        'product_id' => $productId,
        'original_transaction_id' => $original,
        'account_token' => $account,
        'expiry' => $expiry,
        'event_time' => apple_event_time(
            $action,
            apple_ms($transaction['purchaseDate'] ?? 0),
            apple_ms($transaction['revocationDate'] ?? 0),
            apple_ms($outer['signedDate'] ?? 0)
        ),
        'auto_renew' => $autoRenew,
        'price_units' => apple_price_units($price),
        'currency' => $currency,
        'state' => apple_store_state($type, $action, $autoRenew, $expiry, $now),
    );
}

/**
 * @return array<string, mixed>|false false: átmeneti hiba, az Apple újrapróbálja
 */
function apple_verify_receipt(string $environment, string $receipt): array|false
{
    $hook = apple_verify_handler();
    if ($hook !== null) {
        return $hook($environment, $receipt);
    }
    $url = $environment === 'sandbox'
        ? 'https://sandbox.itunes.apple.com/verifyReceipt'
        : 'https://buy.itunes.apple.com/verifyReceipt';
    $body = json_encode(array(
        'receipt-data' => $receipt,
        'password' => apple_secret(),
        'exclude-old-transactions' => true,
    ));
    $ch = curl_init($url);
    if ($ch === false) {
        app_log('apple', 'verify transport');
        return false;
    }
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_TIMEOUT => 15,
    ));
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($raw) || $status !== 200) {
        app_log('apple', 'verify http ' . $status);
        return false;
    }
    $json = json_decode($raw, true);
    if (!is_array($json)) {
        app_log('apple', 'verify unreadable');
        return false;
    }
    return $json;
}

function apple_receipt_ok(string $receipt): bool
{
    return strlen($receipt) >= 20
        && strlen($receipt) <= 200000
        && preg_match('/^[A-Za-z0-9+\/=]+$/', $receipt) === 1;
}

/**
 * @return array{status: int, body: array{success: bool, error?: string}}
 */
function apple_done(int $status, bool $success, string $error = ''): array
{
    $body = array('success' => $success);
    if ($error !== '') {
        $body['error'] = $error;
    }
    return array('status' => $status, 'body' => $body);
}

/**
 * @param array<string, mixed> $json
 * @return array{status: int, body: array{success: bool, error?: string}}
 */
function apple_v1_accept(array $json, string $endpoint): array
{
    $password = isset($json['password']) && is_string($json['password']) ? $json['password'] : '';
    if ($password === '' || !hash_equals(apple_secret(), $password)) {
        return apple_done(401, false, 'Érvénytelen titok');
    }
    $environment = apple_environment_code(isset($json['environment']) ? (string) $json['environment'] : '');
    if ($environment === '' || $environment !== $endpoint) {
        app_log('apple', 'environment mismatch');
        return apple_done(200, true);
    }
    $bundle = isset($json['bid']) ? (string) $json['bid'] : '';
    if ($bundle !== '' && $bundle !== apple_bundle_id()) {
        app_log('apple', 'unexpected bundle');
        return apple_done(200, true);
    }
    $type = isset($json['notification_type']) ? (string) $json['notification_type'] : '';
    if (!apple_type_ok($type)) {
        return apple_done(400, false, 'Hibás üzenet');
    }
    $receipt = '';
    if (isset($json['unified_receipt']) && is_array($json['unified_receipt'])) {
        $latest = $json['unified_receipt']['latest_receipt'] ?? '';
        if (is_string($latest)) {
            $receipt = preg_replace('/\s+/', '', $latest) ?? '';
        }
    }
    if (!apple_receipt_ok($receipt)) {
        return apple_done(400, false, 'Hibás üzenet');
    }
    $verified = apple_verify_receipt($endpoint, $receipt);
    if ($verified === false) {
        return apple_done(500, false, 'Átmeneti hiba');
    }
    $status = isset($verified['status']) ? (int) $verified['status'] : -1;
    if ($status === 21005 || $status === 21009) {
        app_log('apple', 'verify status ' . $status);
        return apple_done(500, false, 'Átmeneti hiba');
    }
    if ($status === 21007 || $status === 21008) {
        app_log('apple', 'verify status ' . $status);
        return apple_done(200, true);
    }
    if ($status !== 0) {
        app_log('apple', 'verify status ' . $status);
        return apple_done(200, true);
    }
    $receiptBundle = '';
    if (isset($verified['receipt']) && is_array($verified['receipt'])) {
        $receiptBundle = isset($verified['receipt']['bundle_id']) ? (string) $verified['receipt']['bundle_id'] : '';
    }
    if ($receiptBundle !== '' && $receiptBundle !== apple_bundle_id()) {
        app_log('apple', 'unexpected bundle');
        return apple_done(200, true);
    }
    $verifiedEnvironment = apple_environment_code(isset($verified['environment']) ? (string) $verified['environment'] : '');
    if ($verifiedEnvironment !== $endpoint) {
        app_log('apple', 'environment mismatch');
        return apple_done(200, true);
    }
    $notice = apple_notice_from_v1($json, $verified, play_now());
    if ($notice === null) {
        app_log('apple', 'purchase unreadable type=' . $type);
        return apple_done(200, true);
    }
    if ((int) $notice['price_units'] === 0) {
        app_log('apple', 'price missing product=' . $notice['product_id']);
    }
    $notice['environment'] = $endpoint;
    if (!apple_apply($notice)) {
        return apple_done(500, false, 'Átmeneti hiba');
    }
    return apple_done(200, true);
}

/**
 * @return array{status: int, body: array{success: bool, error?: string}}
 */
function apple_v2_accept(string $signedPayload, string $endpoint): array
{
    $outer = apple_jws_decode($signedPayload, apple_root_pem());
    if (!$outer['ok']) {
        if ($outer['error'] === 'format') {
            return apple_done(400, false, 'Hibás üzenet');
        }
        return apple_done(401, false, 'Érvénytelen aláírás');
    }
    $payload = $outer['payload'];
    $type = isset($payload['notificationType']) ? (string) $payload['notificationType'] : '';
    if (!apple_type_ok($type)) {
        return apple_done(400, false, 'Hibás üzenet');
    }
    $data = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : array();
    $environment = apple_environment_code(isset($data['environment']) ? (string) $data['environment'] : '');
    $bundle = isset($data['bundleId']) ? (string) $data['bundleId'] : '';
    if ($environment === '' || $environment !== $endpoint || $bundle !== apple_bundle_id()) {
        app_log('apple', $environment !== $endpoint ? 'environment mismatch' : 'unexpected bundle');
        return apple_done(200, true);
    }
    if ($type === 'TEST') {
        return apple_done(200, true);
    }
    $transactionJws = isset($data['signedTransactionInfo']) ? (string) $data['signedTransactionInfo'] : '';
    if ($transactionJws === '') {
        return apple_done(400, false, 'Hibás üzenet');
    }
    $transaction = apple_jws_decode($transactionJws, apple_root_pem());
    if (!$transaction['ok']) {
        return $transaction['error'] === 'format'
            ? apple_done(400, false, 'Hibás üzenet')
            : apple_done(401, false, 'Érvénytelen aláírás');
    }
    $renewal = null;
    $renewalJws = isset($data['signedRenewalInfo']) ? (string) $data['signedRenewalInfo'] : '';
    if ($renewalJws !== '') {
        $decodedRenewal = apple_jws_decode($renewalJws, apple_root_pem());
        if (!$decodedRenewal['ok']) {
            return $decodedRenewal['error'] === 'format'
                ? apple_done(400, false, 'Hibás üzenet')
                : apple_done(401, false, 'Érvénytelen aláírás');
        }
        $renewal = $decodedRenewal['payload'];
    }
    $transactionEnvironment = apple_environment_code(
        isset($transaction['payload']['environment']) ? (string) $transaction['payload']['environment'] : ''
    );
    $transactionBundle = isset($transaction['payload']['bundleId']) ? (string) $transaction['payload']['bundleId'] : '';
    if ($transactionEnvironment !== $endpoint || ($transactionBundle !== '' && $transactionBundle !== apple_bundle_id())) {
        app_log('apple', 'environment mismatch');
        return apple_done(200, true);
    }
    $notice = apple_notice_from_v2($payload, $transaction['payload'], $renewal, play_now());
    if ($notice === null) {
        app_log('apple', 'purchase unreadable type=' . $type);
        return apple_done(200, true);
    }
    $notice['environment'] = $endpoint;
    if (!apple_apply($notice)) {
        return apple_done(500, false, 'Átmeneti hiba');
    }
    return apple_done(200, true);
}

/**
 * @param array<string, mixed> $json
 * @return array{status: int, body: array{success: bool, error?: string}}
 */
function apple_ipn_accept(array $json, string $endpoint): array
{
    if (apple_secret() === '' || ($endpoint !== 'production' && $endpoint !== 'sandbox')) {
        return apple_done(401, false, 'Érvénytelen titok');
    }
    if (isset($json['signedPayload']) && is_string($json['signedPayload']) && $json['signedPayload'] !== '') {
        return apple_v2_accept($json['signedPayload'], $endpoint);
    }
    if (isset($json['password']) || isset($json['notification_type']) || isset($json['unified_receipt'])) {
        return apple_v1_accept($json, $endpoint);
    }
    return apple_done(400, false, 'Hibás üzenet');
}

/**
 * @param array<string, mixed> $notice
 */
function apple_apply(array $notice): bool
{
    $parsed = apple_subscription_parse((string) $notice['product_id']);
    if ($parsed === null) {
        app_log('apple', 'unknown product');
        return true;
    }
    if (!apple_id_ok((string) $notice['original_transaction_id']) || (int) $notice['event_time'] < 1) {
        app_log('apple', 'bad transaction product=' . $parsed['product_id']);
        return true;
    }
    $member = null;
    $account = (string) $notice['account_token'];
    if (!play_account_token_ok($account)) {
        app_log('apple', 'account missing product=' . $parsed['product_id']);
    } else {
        $member = play_member_by_account($account);
        if ($member === false) {
            return false;
        }
        if ($member === null) {
            app_log('apple', 'account unknown product=' . $parsed['product_id']);
        }
    }
    $userId = is_array($member) ? $member['user_id'] : 0;
    $current = null;
    if (is_array($member)) {
        $current = play_member_row($member['table'], $member['user_id']);
        if ($current === null) {
            return false;
        }
    }
    $environment = (string) ($notice['environment'] ?? '');
    if ($environment !== 'production' && $environment !== 'sandbox') {
        app_log('apple', 'environment mismatch');
        return true;
    }
    $now = play_now();
    $state = (string) $notice['state'];
    if (!in_array($state, array('active', 'canceled', 'expired', 'grace', 'revoked', 'other'), true)) {
        $state = 'other';
    }
    $purchaseId = apple_purchase_save(
        (string) $notice['original_transaction_id'],
        $userId,
        $parsed['product_id'],
        $environment,
        $state,
        !empty($notice['auto_renew']),
        (string) $notice['expiry'],
        $now
    );
    if ($purchaseId === false) {
        return false;
    }
    $noticeFresh = false;
    if (!apple_notification_save($purchaseId, (int) $notice['event_time'], (string) $notice['notification_type'], $now, $noticeFresh)) {
        return false;
    }
    if (
        $noticeFresh
        && $userId > 0
        && (string) $notice['notification_type'] === 'DID_CHANGE_RENEWAL_STATUS'
        && empty($notice['auto_renew'])
    ) {
        ga4_subscription_cancel($userId, (string) $notice['product_id'], 'app_store');
    }
    $action = (string) $notice['action'];
    $priceUnits = (int) $notice['price_units'];
    $currency = (string) $notice['currency'];
    if (($action === 'init' || $action === 'renew') && $current !== null && $userId > 0) {
        $doubled = false;
        if ($action === 'init') {
            $flag = play_two_for_one($userId, $now);
            if ($flag === null) {
                return false;
            }
            $doubled = $flag;
        }
        $christmas = $action === 'init' && play_is_christmas($now);
        $days = play_grant_days($parsed['months'], $doubled, $christmas);
        $valentine = $action === 'init' && play_is_valentine($now);
        $update = play_grant_update($current, $parsed, $days, $now, $valentine);
        $inserted = apple_vip_save(
            $purchaseId,
            $userId,
            $parsed['product_id'],
            $action,
            $update['subscription_time'],
            (int) $notice['event_time'],
            $now,
            $priceUnits
        );
        if ($inserted === null) {
            return false;
        }
        if ($inserted) {
            if (!play_member_write($member['table'], $userId, $update)) {
                apple_vip_delete($purchaseId, (int) $notice['event_time']);
                return false;
            }
            $incomeType = $action === 'init' ? 'ios_init' : 'ios_rec';
            $ledgerType = $action === 'init' ? 'appstore_init' : 'appstore_rec';
            if (!apple_income_save($userId, $priceUnits, $incomeType, $now) || !apple_ledger_save($userId, $ledgerType, $now)) {
                app_log('apple', 'ledger failed user=' . $userId);
                return false;
            }
            apple_currency_note($userId, $parsed['product_id'], $currency, $priceUnits);
            if (function_exists('ga4_purchase')) {
                ga4_purchase(
                    $userId,
                    $parsed['product_id'],
                    $currency,
                    $priceUnits,
                    (string) $notice['original_transaction_id'] . '.' . (string) $notice['event_time'],
                    'app_store',
                    $action
                );
            }
            if ($action === 'init' && !apple_campaigns($userId, $parsed['product_id'], $days, $now, $doubled, $valentine)) {
                return false;
            }
        }
    }
    if ($action === 'revoke' && $current !== null && $userId > 0) {
        $rows = apple_vip_rows($purchaseId);
        if ($rows === false) {
            return false;
        }
        $hasRevoke = false;
        $initAt = '';
        foreach ($rows as $row) {
            if ($row['kind'] === 'revoke') {
                $hasRevoke = true;
            }
            if ($row['kind'] === 'init' && ($initAt === '' || $row['logged_at'] < $initAt)) {
                $initAt = $row['logged_at'];
            }
        }
        if (!$hasRevoke) {
            $doubled = false;
            if ($initAt !== '') {
                $flag = play_two_for_one($userId, $initAt);
                if ($flag === null) {
                    return false;
                }
                $doubled = $flag;
            }
            $christmas = $initAt !== '' && play_is_christmas($initAt);
            $days = play_revoke_days($rows, $parsed['months'], $doubled, $christmas);
            if ($days > 0) {
                $update = play_revoke_update($current, $days);
                $inserted = apple_vip_save(
                    $purchaseId,
                    $userId,
                    $parsed['product_id'],
                    'revoke',
                    $update['subscription_time'],
                    (int) $notice['event_time'],
                    $now,
                    0
                );
                if ($inserted === null) {
                    return false;
                }
                if ($inserted && !play_member_write($member['table'], $userId, $update)) {
                    apple_vip_delete($purchaseId, (int) $notice['event_time']);
                    return false;
                }
                if ($inserted) {
                    ga4_refund(
                        $userId,
                        $parsed['product_id'],
                        (string) $notice['currency'],
                        (int) $notice['price_units'],
                        (string) $notice['original_transaction_id'] . '.' . (string) $notice['event_time'],
                        'app_store'
                    );
                }
            }
        }
    }
    return true;
}

function apple_purchase_save(
    string $originalTransactionId,
    int $userId,
    string $productId,
    string $environment,
    string $state,
    bool $autoRenew,
    string $expiry,
    string $now
): int|false {
    $logs = play_logs_db();
    if ($logs === null) {
        app_log('apple', 'logs db missing');
        return false;
    }
    $renew = $autoRenew ? 1 : 0;
    $sql = 'INSERT INTO ' . $logs . '.mgw2_apple_purchase
        (original_transaction_id, member_id, product_id, environment, state, auto_renew, expiry, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        member_id = IF(? = 0, member_id, ?),
        product_id = ?,
        environment = ?,
        state = ?,
        auto_renew = ?,
        expiry = ?,
        updated_at = ?,
        id = LAST_INSERT_ID(id)';
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('apple', 'purchase write errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param(
        'sisssisssiisssiss',
        $originalTransactionId,
        $userId,
        $productId,
        $environment,
        $state,
        $renew,
        $expiry,
        $now,
        $now,
        $userId,
        $userId,
        $productId,
        $environment,
        $state,
        $renew,
        $expiry,
        $now
    );
    $ok = $stmt->execute();
    $id = $ok ? (int) db()->insert_id : 0;
    $stmt->close();
    if (!$ok || $id < 1) {
        app_log('apple', 'purchase execute errno=' . db()->errno);
        return false;
    }
    return $id;
}

function apple_notification_save(int $purchaseId, int $eventTime, string $notificationType, string $now, ?bool &$fresh = null): bool
{
    $fresh = false;
    if ($purchaseId < 1 || $eventTime < 1 || !apple_type_ok($notificationType)) {
        return true;
    }
    $logs = play_logs_db();
    if ($logs === null) {
        return false;
    }
    $sql = 'INSERT IGNORE INTO ' . $logs . '.mgw2_apple_notification
        (purchase_id, event_time, notification_type, received_at) VALUES (?, ?, ?, ?)';
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('apple', 'notification write errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('iiss', $purchaseId, $eventTime, $notificationType, $now);
    $ok = $stmt->execute();
    $fresh = $ok && $stmt->affected_rows === 1;
    $stmt->close();
    if (!$ok) {
        app_log('apple', 'notification execute errno=' . db()->errno);
    }
    return $ok;
}

/**
 * true: új sor. false: ez az esemény már megvan. null: adatbázishiba.
 */
function apple_vip_save(
    int $purchaseId,
    int $memberId,
    string $productId,
    string $kind,
    string $newExpire,
    int $eventTime,
    string $now,
    int $amount
): ?bool {
    if ($purchaseId < 1 || $memberId < 1 || $eventTime < 1) {
        return false;
    }
    if ($kind !== 'init' && $kind !== 'renew' && $kind !== 'revoke') {
        return false;
    }
    $logs = play_logs_db();
    if ($logs === null) {
        return null;
    }
    $sql = 'INSERT IGNORE INTO ' . $logs . '.mgw2_apple_vip
        (purchase_id, member_id, product_id, kind, amount, new_expire, event_time, logged_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('apple', 'vip write errno=' . db()->errno);
        return null;
    }
    $stmt->bind_param('iissisis', $purchaseId, $memberId, $productId, $kind, $amount, $newExpire, $eventTime, $now);
    $ok = $stmt->execute();
    $inserted = $ok && db()->affected_rows === 1;
    $stmt->close();
    if (!$ok) {
        app_log('apple', 'vip execute errno=' . db()->errno);
        return null;
    }
    return $inserted;
}

function apple_vip_delete(int $purchaseId, int $eventTime): void
{
    $logs = play_logs_db();
    if ($logs === null || $purchaseId < 1 || $eventTime < 1) {
        return;
    }
    $stmt = db()->prepare('DELETE FROM ' . $logs . '.mgw2_apple_vip WHERE purchase_id = ? AND event_time = ?');
    if ($stmt === false) {
        return;
    }
    $stmt->bind_param('ii', $purchaseId, $eventTime);
    $stmt->execute();
    $stmt->close();
}

/**
 * @return list<array{kind: string, logged_at: string}>|false
 */
function apple_vip_rows(int $purchaseId): array|false
{
    $logs = play_logs_db();
    if ($logs === null) {
        return false;
    }
    $stmt = db()->prepare('SELECT kind, logged_at FROM ' . $logs . '.mgw2_apple_vip WHERE purchase_id = ?');
    if ($stmt === false) {
        app_log('apple', 'vip read errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('i', $purchaseId);
    if (!$stmt->execute()) {
        app_log('apple', 'vip read errno=' . db()->errno);
        $stmt->close();
        return false;
    }
    $stmt->bind_result($kind, $loggedAt);
    $rows = array();
    while ($stmt->fetch()) {
        $rows[] = array('kind' => (string) $kind, 'logged_at' => (string) $loggedAt);
    }
    $stmt->close();
    return $rows;
}

function apple_income_save(int $userId, int $amount, string $type, string $now): bool
{
    if ($type !== 'ios_init' && $type !== 'ios_rec') {
        return false;
    }
    if (!subscription_income_log_enabled(defined('APP_ENV') ? APP_ENV : '')) {
        return true;
    }
    if ($amount < 0) {
        $amount = 0;
    }
    $logs = play_logs_db();
    if ($logs === null) {
        return false;
    }
    $skin = 'ducitars';
    $sql = 'INSERT INTO ' . $logs . '.recurring_income_log (income_date, amount, type, skin, userid) VALUES (?, ?, ?, ?, ?)';
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('apple', 'income write errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('sissi', $now, $amount, $type, $skin, $userId);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        app_log('apple', 'income execute errno=' . db()->errno);
    }
    return $ok;
}

function apple_ledger_save(int $userId, string $type, string $now): bool
{
    if ($type !== 'appstore_init' && $type !== 'appstore_rec') {
        return false;
    }
    $stmt = db()->prepare('INSERT INTO vip (userid, vipdate, type) VALUES (?, ?, ?)');
    if ($stmt === false) {
        app_log('apple', 'vip ledger errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('iss', $userId, $now, $type);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        app_log('apple', 'vip ledger errno=' . db()->errno);
    }
    return $ok;
}

function apple_currency_note(int $userId, string $productId, string $currency, int $units): void
{
    if ($currency === '' || $currency === 'HUF') {
        return;
    }
    app_log(
        'apple_currency',
        'user=' . $userId . ' product=' . $productId . ' currency=' . $currency . ' units=' . $units
    );
}

/**
 * Az első vásárlás levelei. A pénztárca-jóváírás ki van kapcsolva.
 * A levél hibája nem kér újrapróbát.
 */
function apple_campaigns(int $userId, string $productId, int $days, string $now, bool $doubled, bool $valentine): bool
{
    $contact = play_member_contact($userId);
    $name = is_array($contact) ? $contact['name'] : '';
    $email = is_array($contact) ? $contact['email'] : '';
    $who = trim($name) === '' ? '[' . $userId . ']' : $name . ' [' . $userId . ']';
    if ($doubled) {
        play_mail(
            'gattila@ducitars.hu',
            'VIP_2for1 előfizetési akció (Apple app)',
            "user:  [$userId]!\n\nnapok:$days"
        );
    }
    if ($valentine) {
        $text = "Kedves $who!\n\nKöszönjük hogy akciónk keretében előfizettél, ígéretünkhöz híven adunk neked grátisz VIP+-t, így bárki korlátlanul írhat neked!\n\nÜdvözlettel:\nEgyesült Társkereső Kft.";
        if ($email !== '') {
            play_mail($email, 'Előfizetési akció', $text);
            $text = "Kedves $who ($email)!\n\nKöszönjük hogy akciónk keretében előfizettél, ígéretünkhöz híven adunk neked grátisz VIP+-t, így bárki korlátlanul írhat neked!\n\nÜdvözlettel:\nEgyesült Társkereső Kft.";
        }
        play_mail('marketing@ducitars.hu', 'Előfizetési akció (Ducitárs App Store - ' . $productId . ')', $text);
    }
    if (!play_is_christmas($now)) {
        return true;
    }
    $text = "Kedves $who!\n\nKöszönjük hogy akciónk keretében előfizettél, ígéretünkhöz híven a neked járó napokat megdupláztuk!\n\nBoldog Karácsonyt:\nEgyesült Társkereső Kft.";
    if ($email !== '') {
        play_mail($email, 'Karácsonyi előfizetési akció', $text);
    }
    play_mail('marketing@ducitars.hu', 'Karácsonyi előfizetési akció (Ducitárs App Store - ' . $productId . ')', $text);
    return true;
}

/**
 * @return array{linked: bool, state: string, auto_renewing: bool, product_id: string, expires_at: string, kind: string, label: string, environment: string}
 */
function apple_store_empty(): array
{
    return array(
        'linked' => false,
        'state' => 'none',
        'auto_renewing' => false,
        'product_id' => '',
        'expires_at' => '',
        'kind' => 'none',
        'label' => '',
        'environment' => '',
    );
}

/**
 * @param array{product_id: string, state: string, expiry: string, auto_renew: bool, environment: string} $stored
 * @return array{linked: bool, state: string, auto_renewing: bool, product_id: string, expires_at: string, kind: string, label: string, environment: string}
 */
function apple_store_from_stored(array $stored): array
{
    $parsed = apple_subscription_parse($stored['product_id']);
    $kind = play_kind_code(
        $parsed !== null,
        $parsed !== null && $parsed['vip_plus'],
        $parsed !== null && $parsed['diploma']
    );
    $state = $stored['state'] !== '' ? $stored['state'] : 'other';
    $environment = $stored['environment'] === 'production' || $stored['environment'] === 'sandbox'
        ? $stored['environment']
        : '';
    return array(
        'linked' => true,
        'state' => $state,
        'auto_renewing' => $stored['auto_renew'],
        'product_id' => $stored['product_id'],
        'expires_at' => $stored['expiry'],
        'kind' => $kind['kind'],
        'label' => $kind['label'],
        'environment' => $environment,
    );
}

/**
 * @param array{active: bool, expires_at: string, kind: string, label: string, vip_plus: bool, diploma: bool, diplomas: bool} $membership
 * @param array{linked: bool, state: string, auto_renewing: bool, product_id: string, expires_at: string, kind: string, label: string, environment: string} $apple
 * @return array<string, mixed>
 */
function apple_subscription_body(array $membership, array $apple): array
{
    return array(
        'success' => true,
        'active' => $membership['active'],
        'expires_at' => $membership['expires_at'],
        'kind' => $membership['kind'],
        'label' => $membership['label'],
        'vip_plus' => $membership['vip_plus'],
        'diploma' => $membership['diploma'],
        'diplomas' => $membership['diplomas'],
        'apple' => $apple,
    );
}

/**
 * A tag legkésőbb lejáró Apple-sora, a tranzakcióazonosítóval. Az azonosító
 * nem megy ki a válaszban.
 *
 * @return array{original_transaction_id: string, product_id: string, state: string, expiry: string, auto_renew: bool, environment: string, updated_at: string}|null|false
 */
function apple_purchase_record(int $userId): array|null|false
{
    $logs = play_logs_db();
    if ($logs === null) {
        app_log('apple', 'logs db missing');
        return false;
    }
    $sql = 'SELECT original_transaction_id, product_id, state, expiry, auto_renew, environment, updated_at FROM ' . $logs
        . '.mgw2_apple_purchase WHERE member_id = ? ORDER BY expiry DESC, id DESC LIMIT 1';
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('apple', 'purchase list errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('i', $userId);
    if (!$stmt->execute()) {
        app_log('apple', 'purchase list errno=' . db()->errno);
        $stmt->close();
        return false;
    }
    $stmt->bind_result($originalTransactionId, $productId, $state, $expiry, $autoRenew, $environment, $updatedAt);
    $found = $stmt->fetch();
    $stmt->close();
    if (!$found) {
        return null;
    }
    return array(
        'original_transaction_id' => (string) $originalTransactionId,
        'product_id' => (string) $productId,
        'state' => (string) $state,
        'expiry' => (string) $expiry,
        'auto_renew' => (int) $autoRenew === 1,
        'environment' => (string) $environment,
        'updated_at' => (string) $updatedAt,
    );
}

/**
 * A tag legkésőbb lejáró Apple-sora. Az azonosító nem megy ki.
 *
 * @return array{product_id: string, state: string, expiry: string, auto_renew: bool, environment: string}|null|false
 */
function apple_latest_purchase(int $userId): array|null|false
{
    $record = apple_purchase_record($userId);
    if (!is_array($record)) {
        return $record;
    }
    unset($record['original_transaction_id'], $record['updated_at']);
    return $record;
}

/**
 * @return array{status: int, body: array<string, mixed>}
 */
function apple_subscription_response(int $userId, string $sessionAccount = ''): array
{
    if ($sessionAccount !== '') {
        apple_purchase_refresh($userId, $sessionAccount);
    }
    $membership = play_membership_for_user($userId);
    if ($membership === false) {
        return array('status' => 500, 'body' => array('success' => false, 'error' => 'Átmeneti hiba'));
    }
    $stored = apple_latest_purchase($userId);
    if ($stored === false) {
        return array('status' => 500, 'body' => array('success' => false, 'error' => 'Átmeneti hiba'));
    }
    $apple = $stored === null ? apple_store_empty() : apple_store_from_stored($stored);
    return array('status' => 200, 'body' => apple_subscription_body($membership, $apple));
}

function apple_iap_issuer(): string
{
    $value = defined('APPLE_IAP_ISSUER_ID') ? APPLE_IAP_ISSUER_ID : '';
    return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value) === 1 ? $value : '';
}

function apple_iap_key_id(): string
{
    $value = defined('APPLE_IAP_KEY_ID') ? APPLE_IAP_KEY_ID : '';
    return preg_match('/^[A-Z0-9]{10}$/', $value) === 1 ? $value : '';
}

/**
 * Üres út: secrets/SubscriptionKey_<APPLE_IAP_KEY_ID>.p8 a megadott gyökérben.
 * A relatív út a mgw2 gyökeréhez képest értendő, nem a munkakönyvtárhoz.
 * Az api/*.php futtatásakor a munkakönyvtár az api mappa.
 */
function apple_key_file(string $configured, string $root): string
{
    $root = rtrim(str_replace('\\', '/', $root), '/');
    $configured = trim(str_replace('\\', '/', $configured));
    $keyId = apple_iap_key_id();
    $fallback = $root . '/secrets/SubscriptionKey_' . ($keyId !== '' ? $keyId : 'missing') . '.p8';
    if ($configured === '') {
        return $fallback;
    }
    $windows = strlen($configured) >= 3
        && ctype_alpha($configured[0])
        && $configured[1] === ':'
        && $configured[2] === '/';
    if ($configured[0] === '/' || $windows) {
        return $configured;
    }
    return $root . '/' . ltrim($configured, '/');
}

/** A teszt saját kulcsot ad. null: a secrets mappában lévő .p8. */
function apple_iap_key_override(?string $pem = null, bool $set = false): ?string
{
    static $value = null;
    if ($set) {
        $value = $pem;
    }
    return $value;
}

function apple_iap_key_pem(): string
{
    $override = apple_iap_key_override();
    if (is_string($override) && $override !== '') {
        return $override;
    }
    $path = apple_key_file(
        defined('APPLE_IAP_KEY_FILE') ? (string) APPLE_IAP_KEY_FILE : '',
        dirname(__DIR__)
    );
    if (!is_file($path)) {
        return '';
    }
    $pem = file_get_contents($path);
    return is_string($pem) ? $pem : '';
}

function apple_iap_jwt(): ?string
{
    $issuer = apple_iap_issuer();
    $keyId = apple_iap_key_id();
    $pem = apple_iap_key_pem();
    if ($issuer === '' || $keyId === '' || !function_exists('openssl_sign')) {
        app_log('apple', 'store key config');
        return null;
    }
    if ($pem === '') {
        app_log('apple', 'store key file');
        return null;
    }
    $key = openssl_pkey_get_private($pem);
    if ($key === false) {
        app_log('apple', 'store key invalid');
        return null;
    }
    $now = time();
    $header = apple_b64url_encode((string) json_encode(array('alg' => 'ES256', 'kid' => $keyId, 'typ' => 'JWT')));
    $payload = apple_b64url_encode((string) json_encode(array(
        'iss' => $issuer,
        'iat' => $now,
        'exp' => $now + 1200,
        'aud' => 'appstoreconnect-v1',
        'bid' => apple_bundle_id(),
    )));
    $input = $header . '.' . $payload;
    $der = '';
    if (!openssl_sign($input, $der, $key, OPENSSL_ALGO_SHA256)) {
        app_log('apple', 'store key sign');
        return null;
    }
    $raw = apple_der_to_raw($der);
    if ($raw === null) {
        app_log('apple', 'store key sign');
        return null;
    }
    return $input . '.' . apple_b64url_encode($raw);
}

/**
 * A teszt az Apple helyett kész választ ad. Az argumentum az URL és a JWT.
 *
 * @param (callable(string, string): array{status: int, body: string}|false)|null $transport
 * @return (callable(string, string): array{status: int, body: string}|false)|null
 */
function apple_store_transport(?callable $transport = null, bool $set = false): ?callable
{
    static $current = null;
    if ($set) {
        $current = $transport;
    }
    return $current;
}

/**
 * @return array{status: int, body: string}|false
 */
function apple_store_http(string $url, string $jwt): array|false
{
    $transport = apple_store_transport();
    if ($transport !== null) {
        return $transport($url, $jwt);
    }
    $ch = curl_init($url);
    if ($ch === false) {
        return false;
    }
    curl_setopt_array($ch, array(
        CURLOPT_HTTPGET => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array('Authorization: Bearer ' . $jwt, 'Accept: application/json'),
        CURLOPT_TIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => false,
    ));
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($raw)) {
        return false;
    }
    return array('status' => $status, 'body' => $raw);
}

/**
 * @return array{ok: true, json: array<string, mixed>}|array{ok: false, status: int, error: string}
 */
function apple_store_query(string $transactionId): array
{
    if (!apple_id_ok($transactionId)) {
        return array('ok' => false, 'status' => 400, 'error' => 'Hibás üzenet');
    }
    $jwt = apple_iap_jwt();
    if ($jwt === null) {
        return array('ok' => false, 'status' => 500, 'error' => 'Átmeneti hiba');
    }
    $urls = array(
        'https://api.storekit.itunes.apple.com/inApps/v1/subscriptions/' . $transactionId,
        'https://api.storekit-sandbox.itunes.apple.com/inApps/v1/subscriptions/' . $transactionId,
    );
    $lastStatus = 0;
    foreach ($urls as $url) {
        $response = apple_store_http($url, $jwt);
        if ($response === false) {
            app_log('apple', 'store transport');
            return array('ok' => false, 'status' => 500, 'error' => 'Átmeneti hiba');
        }
        $lastStatus = $response['status'];
        $json = json_decode($response['body'], true);
        if ($response['status'] === 200 && is_array($json)) {
            return array('ok' => true, 'json' => $json);
        }
        $errorCode = is_array($json) && isset($json['errorCode']) ? (int) $json['errorCode'] : 0;
        $sandboxNext = $response['status'] === 401 || ($response['status'] === 404 && $errorCode === 4040010);
        if ($sandboxNext) {
            continue;
        }
        if ($response['status'] === 404) {
            return array('ok' => false, 'status' => 404, 'error' => 'A vásárlás nem található');
        }
        app_log('apple', 'store http ' . $response['status']);
        return array('ok' => false, 'status' => 500, 'error' => 'Átmeneti hiba');
    }
    if ($lastStatus === 401) {
        app_log('apple', 'store http 401');
        return array('ok' => false, 'status' => 500, 'error' => 'Átmeneti hiba');
    }
    app_log('apple', 'store http ' . $lastStatus);
    return array('ok' => false, 'status' => 404, 'error' => 'A vásárlás nem található');
}

/**
 * @param array<string, mixed> $json
 * @return array<string, mixed>|null
 */
function apple_store_item(array $json, string $transactionId): ?array
{
    $groups = $json['data'] ?? null;
    if (!is_array($groups)) {
        return null;
    }
    $fallback = null;
    foreach ($groups as $group) {
        if (!is_array($group) || !isset($group['lastTransactions']) || !is_array($group['lastTransactions'])) {
            continue;
        }
        foreach ($group['lastTransactions'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $original = isset($row['originalTransactionId']) ? (string) $row['originalTransactionId'] : '';
            if ($original === $transactionId) {
                return $row;
            }
            if ($fallback === null || (int) ($row['status'] ?? 0) === 1) {
                $fallback = $row;
            }
        }
    }
    return $fallback;
}

/**
 * @param array<string, mixed> $transaction
 * @param array<string, mixed>|null $renewal
 * @return array{ok: true, notice: array<string, mixed>}|array{ok: false, status: int, error: string}
 */
function apple_purchase_notice(array $transaction, ?array $renewal, int $storeStatus, string $sessionAccount, string $transactionId, string $now): array
{
    if ($storeStatus !== 1 && $storeStatus !== 4) {
        app_log('apple', 'store inactive status=' . $storeStatus);
        return array('ok' => false, 'status' => 400, 'error' => 'A vásárlás nem aktív');
    }
    $bundle = isset($transaction['bundleId']) ? (string) $transaction['bundleId'] : '';
    if ($bundle !== apple_bundle_id()) {
        app_log('apple', 'unexpected bundle');
        return array('ok' => false, 'status' => 400, 'error' => 'Hibás üzenet');
    }
    $account = isset($transaction['appAccountToken']) ? strtoupper((string) $transaction['appAccountToken']) : '';
    $sessionAccount = strtoupper($sessionAccount);
    if (!play_account_token_ok($account) || !play_account_token_ok($sessionAccount) || !hash_equals($sessionAccount, $account)) {
        app_log('apple', 'store account mismatch');
        return array('ok' => false, 'status' => 403, 'error' => 'A vásárlás nem ehhez a fiókhoz tartozik');
    }
    $productId = isset($transaction['productId']) ? (string) $transaction['productId'] : '';
    if (apple_subscription_parse($productId) === null) {
        app_log('apple', 'unknown product');
        return array('ok' => false, 'status' => 400, 'error' => 'Hibás üzenet');
    }
    $original = isset($transaction['originalTransactionId']) ? (string) $transaction['originalTransactionId'] : '';
    $current = isset($transaction['transactionId']) ? (string) $transaction['transactionId'] : '';
    if (!apple_id_ok($original) || ($current !== $transactionId && $original !== $transactionId)) {
        app_log('apple', 'store transaction mismatch');
        return array('ok' => false, 'status' => 400, 'error' => 'Hibás üzenet');
    }
    $environment = apple_environment_code(isset($transaction['environment']) ? (string) $transaction['environment'] : '');
    $expiry = apple_ms_local(apple_ms($transaction['expiresDate'] ?? 0));
    if ($environment === '' || $expiry === null) {
        app_log('apple', 'store purchase unreadable');
        return array('ok' => false, 'status' => 400, 'error' => 'Hibás üzenet');
    }
    $autoRenew = $renewal === null || apple_flag_on($renewal['autoRenewStatus'] ?? 0);
    $currency = isset($transaction['currency']) ? strtoupper((string) $transaction['currency']) : '';
    if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
        $currency = '';
    }
    $price = 0;
    if (isset($transaction['price']) && (is_int($transaction['price']) || (is_string($transaction['price']) && ctype_digit($transaction['price'])))) {
        $price = apple_price_units((int) $transaction['price']);
    }
    return array('ok' => true, 'notice' => array(
        'notification_type' => 'SUBSCRIBED',
        'action' => 'init',
        'product_id' => $productId,
        'original_transaction_id' => $original,
        'account_token' => $account,
        'expiry' => $expiry,
        'event_time' => apple_event_time('init', apple_ms($transaction['purchaseDate'] ?? 0), 0, 0),
        'auto_renew' => $autoRenew,
        'price_units' => $price,
        'currency' => $currency,
        'state' => apple_store_state('SUBSCRIBED', 'init', $autoRenew, $expiry, $now),
        'environment' => $environment,
    ));
}

/**
 * @return array{status: int, body: array<string, mixed>}
 */
function apple_purchase_accept(string $transactionId, string $sessionAccount, int $userId): array
{
    $queried = apple_store_query($transactionId);
    if (!$queried['ok']) {
        return array('status' => $queried['status'], 'body' => array('success' => false, 'error' => $queried['error']));
    }
    $item = apple_store_item($queried['json'], $transactionId);
    $signed = is_array($item) && isset($item['signedTransactionInfo']) ? (string) $item['signedTransactionInfo'] : '';
    if ($signed === '') {
        app_log('apple', 'store purchase unreadable');
        return array('status' => 400, 'body' => array('success' => false, 'error' => 'Hibás üzenet'));
    }
    $transaction = apple_jws_decode($signed, apple_root_pem());
    if (!$transaction['ok']) {
        app_log('apple', 'store jws ' . $transaction['error']);
        $error = $transaction['error'] === 'format' ? 'Hibás üzenet' : 'Érvénytelen aláírás';
        return array('status' => $transaction['error'] === 'format' ? 400 : 401, 'body' => array('success' => false, 'error' => $error));
    }
    $renewal = null;
    $renewalJws = is_array($item) && isset($item['signedRenewalInfo']) ? (string) $item['signedRenewalInfo'] : '';
    if ($renewalJws !== '') {
        $decodedRenewal = apple_jws_decode($renewalJws, apple_root_pem());
        if (!$decodedRenewal['ok']) {
            app_log('apple', 'store renewal ' . $decodedRenewal['error']);
            $error = $decodedRenewal['error'] === 'format' ? 'Hibás üzenet' : 'Érvénytelen aláírás';
            return array('status' => $decodedRenewal['error'] === 'format' ? 400 : 401, 'body' => array('success' => false, 'error' => $error));
        }
        $renewal = $decodedRenewal['payload'];
    }
    $built = apple_purchase_notice(
        $transaction['payload'],
        $renewal,
        is_array($item) ? (int) ($item['status'] ?? 0) : 0,
        $sessionAccount,
        $transactionId,
        play_now()
    );
    if (!$built['ok']) {
        return array('status' => $built['status'], 'body' => array('success' => false, 'error' => $built['error']));
    }
    if (!apple_apply($built['notice'])) {
        return array('status' => 500, 'body' => array('success' => false, 'error' => 'Átmeneti hiba'));
    }
    return apple_subscription_response($userId);
}

/**
 * A tárolt vásárlás újraolvasása. A lemondás nem von napot. Új sor csak
 * akkor kerül a notification táblába, ha a megújulás, az állapot vagy a
 * csomag változott.
 *
 * @param array<string, mixed> $transaction
 * @param array<string, mixed>|null $renewal
 * @return array{ok: true, notice: array<string, mixed>}|array{ok: false, status: int, error: string}
 */
function apple_follow_notice(array $transaction, ?array $renewal, int $storeStatus, string $sessionAccount, string $transactionId, string $now): array
{
    if (!in_array($storeStatus, array(1, 2, 4, 5), true)) {
        return array('ok' => false, 'status' => 400, 'error' => 'A vásárlás nem aktív');
    }
    $acceptStatus = $storeStatus === 2 || $storeStatus === 5 ? 1 : $storeStatus;
    $built = apple_purchase_notice($transaction, $renewal, $acceptStatus, $sessionAccount, $transactionId, $now);
    if (!$built['ok']) {
        return $built;
    }
    $notice = $built['notice'];
    $action = '';
    $type = 'DID_CHANGE_RENEWAL_STATUS';
    if ($storeStatus === 5) {
        $action = 'revoke';
        $type = 'REVOKE';
    } elseif ($storeStatus === 2) {
        $type = 'EXPIRED';
    } elseif ($storeStatus === 4) {
        $type = 'GRACE_PERIOD';
    }
    $purchaseMs = apple_ms($transaction['purchaseDate'] ?? 0);
    $signedMs = apple_ms(is_array($renewal) ? ($renewal['signedDate'] ?? 0) : ($transaction['signedDate'] ?? 0));
    $event = $action === 'revoke'
        ? apple_event_time('revoke', $purchaseMs, apple_ms($transaction['revocationDate'] ?? 0), $signedMs)
        : ($signedMs > 0 ? $signedMs : $purchaseMs);
    if ($action === '' && $event === $purchaseMs && $event > 0) {
        $event++;
    }
    $autoRenew = $storeStatus !== 2 && $storeStatus !== 5 && ($renewal === null || apple_flag_on($renewal['autoRenewStatus'] ?? 0));
    $notice['notification_type'] = $type;
    $notice['action'] = $action;
    $notice['event_time'] = $event;
    $notice['auto_renew'] = $autoRenew;
    $notice['state'] = apple_store_state($type, $action, $autoRenew, (string) $notice['expiry'], $now);
    return array('ok' => true, 'notice' => $notice);
}

function apple_purchase_refresh(int $userId, string $sessionAccount): void
{
    $record = apple_purchase_record($userId);
    if (!is_array($record) || !apple_id_ok($record['original_transaction_id'])) {
        return;
    }
    $updated = DateTimeImmutable::createFromFormat(
        'Y-m-d H:i:s',
        $record['updated_at'],
        new DateTimeZone('Europe/Budapest')
    );
    if ($updated instanceof DateTimeImmutable && (time() - $updated->getTimestamp()) < 60) {
        return;
    }
    $queried = apple_store_query($record['original_transaction_id']);
    if (!$queried['ok']) {
        return;
    }
    $transactionId = $record['original_transaction_id'];
    $item = apple_store_item($queried['json'], $transactionId);
    $signed = is_array($item) && isset($item['signedTransactionInfo']) ? (string) $item['signedTransactionInfo'] : '';
    if ($signed === '') {
        app_log('apple', 'store purchase unreadable');
        return;
    }
    $transaction = apple_jws_decode($signed, apple_root_pem());
    if (!$transaction['ok']) {
        app_log('apple', 'store jws ' . $transaction['error']);
        return;
    }
    $renewal = null;
    $renewalJws = is_array($item) && isset($item['signedRenewalInfo']) ? (string) $item['signedRenewalInfo'] : '';
    if ($renewalJws !== '') {
        $decodedRenewal = apple_jws_decode($renewalJws, apple_root_pem());
        if (!$decodedRenewal['ok']) {
            app_log('apple', 'store renewal ' . $decodedRenewal['error']);
            return;
        }
        $renewal = $decodedRenewal['payload'];
    }
    $built = apple_follow_notice(
        $transaction['payload'],
        $renewal,
        is_array($item) ? (int) ($item['status'] ?? 0) : 0,
        $sessionAccount,
        $transactionId,
        play_now()
    );
    if (!$built['ok']) {
        return;
    }
    $notice = $built['notice'];
    $changed = $notice['auto_renew'] !== $record['auto_renew']
        || $notice['state'] !== $record['state']
        || $notice['product_id'] !== $record['product_id'];
    if (!$changed) {
        apple_purchase_save(
            (string) $notice['original_transaction_id'],
            $userId,
            (string) $notice['product_id'],
            (string) $notice['environment'],
            (string) $notice['state'],
            !empty($notice['auto_renew']),
            (string) $notice['expiry'],
            play_now()
        );
        return;
    }
    apple_apply($notice);
}
