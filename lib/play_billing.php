<?php
/**
 * Google Play előfizetés: Pub/Sub értesítés, subscriptionsv2 lekérés,
 * és a tag subscription_time / VIP+ / diplomás jelzőinek igazítása.
 * Napot csak az új vásárlás (4) és a megújítás (2) ad, a csomag fix
 * napjaival, a meglévő lejárathoz. A visszavonás (12) és a visszatérítés
 * ugyanezt a napot vonja le. A service account a secrets/ducitars-play.json,
 * a csomag hu.ducitars.app.
 */

require_once __DIR__ . '/play_subscription.php';
require_once __DIR__ . '/shard_tables.php';

const PLAY_GRANT_STATES = array(
    'SUBSCRIPTION_STATE_ACTIVE',
    'SUBSCRIPTION_STATE_CANCELED',
    'SUBSCRIPTION_STATE_IN_GRACE_PERIOD',
);

function play_service_account_path(): ?string
{
    $candidates = array();
    if (defined('PLAY_SERVICE_ACCOUNT_JSON') && PLAY_SERVICE_ACCOUNT_JSON !== '') {
        $candidates[] = PLAY_SERVICE_ACCOUNT_JSON;
    }
    $fromEnv = getenv('PLAY_SERVICE_ACCOUNT_JSON');
    if (is_string($fromEnv) && $fromEnv !== '') {
        $candidates[] = $fromEnv;
    }
    $candidates[] = __DIR__ . '/../secrets/ducitars-play.json';
    foreach ($candidates as $path) {
        if (is_file($path)) {
            return $path;
        }
    }
    return null;
}

function play_b64(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

function play_now(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Y-m-d H:i:s');
}

function play_expiry_local(string $rfc3339): ?string
{
    if ($rfc3339 === '') {
        return null;
    }
    try {
        $dt = new DateTimeImmutable($rfc3339);
    } catch (Exception) {
        return null;
    }
    return $dt->setTimezone(new DateTimeZone('Europe/Budapest'))->format('Y-m-d H:i:s');
}

function play_purchase_token_ok(string $token): bool
{
    return strlen($token) >= 20
        && strlen($token) <= 512
        && preg_match('/^[A-Za-z0-9\-_.~+\/=]+$/', $token) === 1;
}

function play_account_token_ok(string $token): bool
{
    return preg_match('/^[0-9A-Fa-f]{8}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{4}-[0-9A-Fa-f]{12}$/', $token) === 1;
}

/**
 * @return array<string, mixed>|null
 */
function play_pubsub_payload(array $envelope): ?array
{
    $data = $envelope['message']['data'] ?? null;
    if (!is_string($data) || $data === '') {
        return null;
    }
    $data = strtr($data, '-_', '+/');
    $pad = strlen($data) % 4;
    if ($pad > 0) {
        $data .= str_repeat('=', 4 - $pad);
    }
    $json = base64_decode($data, true);
    if ($json === false) {
        return null;
    }
    $payload = json_decode($json, true);
    return is_array($payload) ? $payload : null;
}

/**
 * test, subscription, ignore vagy invalid.
 */
function play_rtdn_route(array $payload): string
{
    if (isset($payload['testNotification'])) {
        return 'test';
    }
    $package = isset($payload['packageName']) ? (string) $payload['packageName'] : '';
    if ($package !== PLAY_PACKAGE_NAME) {
        return 'invalid';
    }
    if (isset($payload['subscriptionNotification']) && is_array($payload['subscriptionNotification'])) {
        return 'subscription';
    }
    if (isset($payload['voidedPurchaseNotification']) && is_array($payload['voidedPurchaseNotification'])) {
        return 'voided';
    }
    return 'ignore';
}

function play_rtdn_purchase_token(array $payload, string $route): ?string
{
    $block = $route === 'voided' ? 'voidedPurchaseNotification' : 'subscriptionNotification';
    $token = $payload[$block]['purchaseToken'] ?? null;
    if (!is_string($token) || !play_purchase_token_ok($token)) {
        return null;
    }
    return $token;
}

/**
 * A Play-előfizetés a 34–37. A négyjegyű csomag (3401) a base plan.
 * A régi válasz a csomagot a productId mezőben hozta, az is érvényes.
 *
 * @param array<string, mixed> $line
 * @return array{kind: int, months: int, label: string, vip_plus: bool, diploma: bool, product_id: string}|null
 */
function play_line_package(array $line): ?array
{
    $candidates = array();
    if (isset($line['offerDetails']['basePlanId'])) {
        $candidates[] = (string) $line['offerDetails']['basePlanId'];
    }
    if (isset($line['productId'])) {
        $candidates[] = (string) $line['productId'];
    }
    foreach ($candidates as $candidate) {
        if ($candidate === '' || !ctype_digit($candidate)) {
            continue;
        }
        $parsed = play_subscription_parse((int) $candidate);
        if ($parsed !== null) {
            return $parsed;
        }
    }
    return null;
}

/** A purchases.subscriptions hívás a 34–37 előfizetést kéri, nem a base plant. */
function play_store_subscription_id(string $productId): string
{
    if ($productId === '' || !ctype_digit($productId)) {
        return '';
    }
    if (play_subscription_kind((int) $productId) !== null) {
        return (string) (int) $productId;
    }
    $parsed = play_subscription_parse((int) $productId);
    return is_array($parsed) ? (string) $parsed['kind'] : '';
}

/**
 * @param array<string, mixed> $line
 */
function play_line_subscription_id(array $line, string $packageId): string
{
    $product = isset($line['productId']) ? (string) $line['productId'] : '';
    if ($product !== '' && ctype_digit($product) && play_subscription_kind((int) $product) !== null) {
        return (string) (int) $product;
    }
    return play_store_subscription_id($packageId);
}

/**
 * A legkésőbb lejáró, ismert csomagú sor.
 *
 * @param array<string, mixed> $purchase
 * @return array<string, mixed>|null
 */
function play_entitlement_from_purchase(array $purchase): ?array
{
    if (!isset($purchase['lineItems']) || !is_array($purchase['lineItems'])) {
        return null;
    }
    $best = null;
    $bestExpiry = '';
    foreach ($purchase['lineItems'] as $line) {
        if (!is_array($line)) {
            continue;
        }
        $parsed = play_line_package($line);
        if ($parsed === null) {
            continue;
        }
        $expiry = isset($line['expiryTime']) ? play_expiry_local((string) $line['expiryTime']) : null;
        if ($expiry === null) {
            continue;
        }
        if ($best === null || $expiry > $bestExpiry) {
            $best = $parsed;
            $best['expiry'] = $expiry;
            $best['price'] = play_line_price($line);
            $best['auto_renewing'] = play_line_auto_renew($line);
            $best['subscription_id'] = play_line_subscription_id($line, $parsed['product_id']);
            $bestExpiry = $expiry;
        }
    }
    if ($best === null) {
        return null;
    }
    $state = isset($purchase['subscriptionState']) ? (string) $purchase['subscriptionState'] : '';
    $account = '';
    if (isset($purchase['externalAccountIdentifiers']['obfuscatedExternalAccountId'])) {
        $account = strtoupper((string) $purchase['externalAccountIdentifiers']['obfuscatedExternalAccountId']);
    }
    $ack = isset($purchase['acknowledgementState']) ? (string) $purchase['acknowledgementState'] : '';
    $best['state'] = $state;
    $best['grant'] = in_array($state, PLAY_GRANT_STATES, true);
    $best['account_token'] = $account;
    $best['acknowledge'] = $ack === 'ACKNOWLEDGEMENT_STATE_PENDING';
    return $best;
}

/**
 * A Play ára a sor autoRenewingPlan.recurringPrice mezője. A könyvelés
 * a units egészét használja. A nanos csak a nem forintos naplóba kerül.
 *
 * @param array<string, mixed> $line
 * @return array{currency: string, units: int, nanos: int}
 */
function play_line_auto_renew(array $line): bool
{
    $plan = $line['autoRenewingPlan'] ?? null;
    return is_array($plan) && ($plan['autoRenewEnabled'] ?? false) === true;
}

function play_line_price(array $line): array
{
    $price = $line['autoRenewingPlan']['recurringPrice'] ?? null;
    if (!is_array($price)) {
        return array('currency' => '', 'units' => 0, 'nanos' => 0);
    }
    $units = isset($price['units']) ? (int) $price['units'] : 0;
    if ($units < 0) {
        $units = 0;
    }
    $nanos = isset($price['nanos']) ? (int) $price['nanos'] : 0;
    $currency = isset($price['currencyCode']) ? strtoupper((string) $price['currencyCode']) : '';
    if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
        $currency = '';
    }
    return array('currency' => $currency, 'units' => $units, 'nanos' => $nanos);
}

/** 1 hó 30, 3 hó 93, 6 hó 186, 12 hó 365. Ismeretlen hónap: 0. */
function play_package_days(int $months): int
{
    return match ($months) {
        1 => 30,
        3 => 93,
        6 => 186,
        12 => 365,
        default => 0,
    };
}

function play_grant_days(int $months, bool $doubled, bool $christmas = false): int
{
    $days = play_package_days($months);
    if ($doubled) {
        $days *= 2;
    }
    if ($christmas) {
        $days *= 2;
    }
    return $days;
}

/**
 * Az init sor a 2-for-1-nél és december 25–26-án duplázott nap.
 * Minden renew a csomag napja, karácsonyi szorzó nélkül.
 *
 * @param list<array{kind: string}> $rows
 */
function play_revoke_days(array $rows, int $months, bool $initDoubled, bool $initChristmas = false): int
{
    $base = play_package_days($months);
    $days = 0;
    foreach ($rows as $row) {
        $kind = (string) $row['kind'];
        if ($kind === 'init') {
            $days += play_grant_days($months, $initDoubled, $initChristmas);
        } elseif ($kind === 'renew') {
            $days += $base;
        }
    }
    return $days;
}

/** Üres vagy már lejárt lejárat helyett a mostani idő a kiindulás. */
function play_clock_base(string $subscriptionTime, string $now): string
{
    if ($subscriptionTime === '' || $subscriptionTime === '0000-00-00 00:00:00' || $subscriptionTime < $now) {
        return $now;
    }
    return $subscriptionTime;
}

function play_shift_days(string $base, int $days): string
{
    $when = new DateTimeImmutable($base, new DateTimeZone('Europe/Budapest'));
    $sign = $days < 0 ? '' : '+';
    return $when->modify($sign . $days . ' days')->format('Y-m-d H:i:s');
}

function play_month_day(string $now): string
{
    return substr($now, 5, 5);
}

function play_is_valentine(string $now): bool
{
    return play_month_day($now) === '02-14';
}

function play_is_christmas(string $now): bool
{
    $day = play_month_day($now);
    return $day === '12-25' || $day === '12-26';
}

/**
 * init: új vásárlás, renew: megújítás, revoke: visszavonás vagy visszatérítés.
 * A voided útvonal akkor is revoke, ha a típus száma 0.
 */
function play_clock_action(int $notificationType, string $route): string
{
    if ($notificationType === 4) {
        return 'init';
    }
    if ($notificationType === 2) {
        return 'renew';
    }
    if ($notificationType === 12 || $route === 'voided') {
        return 'revoke';
    }
    return '';
}

/**
 * A VIP+ a pay_vipplus_mode. A vipplus_time nem számít, és nem is íródik.
 * Február 14-én a sima VIP és a diplomás VIP is plusz lesz.
 *
 * @param array{subscription_time: string, pay_vipplus_mode: string, pay_diploma_mode: string, diploma_mode: string} $current
 * @param array{vip_plus: bool, diploma: bool} $entitlement
 * @return array{subscription_time: string, pay_vipplus_mode: string, pay_diploma_mode: string, diploma_mode: string}
 */
function play_grant_update(array $current, array $entitlement, int $days, string $now, bool $valentine): array
{
    $sub = play_shift_days(play_clock_base((string) $current['subscription_time'], $now), $days);
    $plus = (string) $current['pay_vipplus_mode'] === 'yes' ? 'yes' : 'no';
    $payDiploma = (string) $current['pay_diploma_mode'] === 'yes' ? 'yes' : 'no';
    $diplomaMode = (string) $current['diploma_mode'] === 'yes' ? 'yes' : 'no';
    if ($entitlement['vip_plus'] || $valentine) {
        $plus = 'yes';
    }
    if ($entitlement['diploma']) {
        $payDiploma = 'yes';
        $diplomaMode = 'yes';
    }
    return array(
        'subscription_time' => $sub,
        'pay_vipplus_mode' => $plus,
        'pay_diploma_mode' => $payDiploma,
        'diploma_mode' => $diplomaMode,
    );
}

/**
 * A levonás a mostani subscription_time-ból megy. A jelzők és a vipplus_time maradnak.
 *
 * @param array{subscription_time: string, pay_vipplus_mode: string, pay_diploma_mode: string, diploma_mode: string} $current
 * @return array{subscription_time: string, pay_vipplus_mode: string, pay_diploma_mode: string, diploma_mode: string}
 */
function play_revoke_update(array $current, int $days): array
{
    $sub = (string) $current['subscription_time'];
    $newSub = $sub;
    if ($days > 0 && $sub !== '' && $sub !== '0000-00-00 00:00:00') {
        $newSub = play_shift_days($sub, -$days);
    }
    return array(
        'subscription_time' => $newSub,
        'pay_vipplus_mode' => (string) $current['pay_vipplus_mode'] === 'yes' ? 'yes' : 'no',
        'pay_diploma_mode' => (string) $current['pay_diploma_mode'] === 'yes' ? 'yes' : 'no',
        'diploma_mode' => (string) $current['diploma_mode'] === 'yes' ? 'yes' : 'no',
    );
}

/**
 * @return array{kind: string, label: string}
 */
function play_kind_code(bool $active, bool $plus, bool $diploma): array
{
    if (!$active) {
        return array('kind' => 'none', 'label' => '');
    }
    if ($plus && $diploma) {
        return array('kind' => 'diploma_vip_plus', 'label' => 'Diplomás VIP+');
    }
    if ($diploma) {
        return array('kind' => 'diploma_vip', 'label' => 'Diplomás VIP');
    }
    if ($plus) {
        return array('kind' => 'vip_plus', 'label' => 'VIP+');
    }
    return array('kind' => 'vip', 'label' => 'VIP');
}

/**
 * A school oszlop a &#337; entitást szövegként tárolja. Diplomas, ha a
 * végzettség főiskola vagy egyetem.
 */
function play_school_diplomas(string $stored): bool
{
    $text = html_entity_decode(from_db_charset($stored), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return in_array($text, array('főiskola', 'egyetem'), true);
}

/**
 * A tag órája. A lejárt időt visszaadjuk, a fajta ilyenkor none.
 *
 * @param array{subscription_time: string, pay_vipplus_mode: string, pay_diploma_mode: string, school: string} $current
 * @return array{active: bool, expires_at: string, kind: string, label: string, vip_plus: bool, diploma: bool, diplomas: bool}
 */
function play_membership_view(array $current, string $now): array
{
    $time = (string) $current['subscription_time'];
    $known = $time !== '' && $time !== '0000-00-00 00:00:00';
    $active = $known && $time > $now;
    $plus = $active && (string) $current['pay_vipplus_mode'] === 'yes';
    $diploma = $active && (string) $current['pay_diploma_mode'] === 'yes';
    $kind = play_kind_code($active, $plus, $diploma);
    return array(
        'active' => $active,
        'expires_at' => $known ? $time : '',
        'kind' => $kind['kind'],
        'label' => $kind['label'],
        'vip_plus' => $plus,
        'diploma' => $diploma,
        'diplomas' => play_school_diplomas((string) $current['school']),
    );
}

/**
 * @return array{linked: bool, state: string, auto_renewing: bool, product_id: string, expires_at: string, kind: string, label: string}
 */
function play_store_empty(): array
{
    return array(
        'linked' => false,
        'state' => 'none',
        'auto_renewing' => false,
        'product_id' => '',
        'expires_at' => '',
        'kind' => 'none',
        'label' => '',
    );
}

/**
 * @param array{state: string, auto_renewing?: bool, product_id: string, expiry: string, vip_plus: bool, diploma: bool} $entitlement
 * @return array{linked: bool, state: string, auto_renewing: bool, product_id: string, expires_at: string, kind: string, label: string}
 */
function play_store_from_entitlement(array $entitlement): array
{
    $kind = play_kind_code(true, $entitlement['vip_plus'], $entitlement['diploma']);
    return array(
        'linked' => true,
        'state' => play_state_code((string) $entitlement['state']),
        'auto_renewing' => !empty($entitlement['auto_renewing']),
        'product_id' => (string) $entitlement['product_id'],
        'expires_at' => (string) $entitlement['expiry'],
        'kind' => $kind['kind'],
        'label' => $kind['label'],
    );
}

/**
 * @param array<string, mixed> $purchase
 * @return array{linked: bool, state: string, auto_renewing: bool, product_id: string, expires_at: string, kind: string, label: string}
 */
function play_store_from_google(array $purchase): array
{
    $entitlement = play_entitlement_from_purchase($purchase);
    if ($entitlement === null) {
        $view = play_store_empty();
        $view['linked'] = true;
        $view['state'] = play_state_code(isset($purchase['subscriptionState']) ? (string) $purchase['subscriptionState'] : '');
        return $view;
    }
    return play_store_from_entitlement($entitlement);
}

function play_access_token(): ?string
{
    static $cached = null;
    static $exp = 0;
    if (is_string($cached) && $exp > time() + 60) {
        return $cached;
    }

    $path = play_service_account_path();
    if ($path === null) {
        app_log('play', 'missing service account');
        return null;
    }
    $json = json_decode((string) file_get_contents($path), true);
    if (!is_array($json) || empty($json['client_email']) || empty($json['private_key']) || empty($json['token_uri'])) {
        app_log('play', 'invalid service account json');
        return null;
    }

    $now = time();
    $header = play_b64((string) json_encode(array('alg' => 'RS256', 'typ' => 'JWT')));
    $claim = play_b64((string) json_encode(array(
        'iss' => $json['client_email'],
        'scope' => 'https://www.googleapis.com/auth/androidpublisher',
        'aud' => $json['token_uri'],
        'iat' => $now,
        'exp' => $now + 3600,
    )));
    $unsigned = $header . '.' . $claim;
    $signature = '';
    $signed = openssl_sign($unsigned, $signature, (string) $json['private_key'], OPENSSL_ALGO_SHA256);
    if (!$signed) {
        app_log('play', 'jwt sign failed');
        return null;
    }

    $jwt = $unsigned . '.' . play_b64($signature);
    $ch = curl_init((string) $json['token_uri']);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array('Content-Type: application/x-www-form-urlencoded'),
        CURLOPT_POSTFIELDS => http_build_query(array(
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        )),
        CURLOPT_TIMEOUT => 15,
    ));
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $body = is_string($raw) ? json_decode($raw, true) : null;
    if ($status !== 200 || !is_array($body) || empty($body['access_token'])) {
        app_log('play', 'oauth http ' . $status);
        return null;
    }
    $cached = (string) $body['access_token'];
    $exp = $now + (isset($body['expires_in']) ? (int) $body['expires_in'] : 3600);
    return $cached;
}

/**
 * @return array{status: int, json: array<string, mixed>|null}|null
 */
function play_api(string $method, string $url, ?string $body = null): ?array
{
    $token = play_access_token();
    if ($token === null) {
        return null;
    }
    $headers = array('Authorization: Bearer ' . $token);
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 15,
    ));
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($raw)) {
        app_log('play', 'api transport ' . $method);
        return null;
    }
    $json = json_decode($raw, true);
    return array('status' => $status, 'json' => is_array($json) ? $json : null);
}

function play_logs_db(): ?string
{
    if (!defined('DB_LOGS_DBNAME')) {
        return null;
    }
    return shard_safe_db_name((string) DB_LOGS_DBNAME);
}

function play_token_hash(string $purchaseToken): string
{
    return hash('sha256', $purchaseToken, true);
}

function play_state_code(string $state): string
{
    return match ($state) {
        'SUBSCRIPTION_STATE_ACTIVE' => 'active',
        'SUBSCRIPTION_STATE_CANCELED' => 'canceled',
        'SUBSCRIPTION_STATE_IN_GRACE_PERIOD' => 'grace',
        'SUBSCRIPTION_STATE_ON_HOLD' => 'hold',
        'SUBSCRIPTION_STATE_PAUSED' => 'paused',
        'SUBSCRIPTION_STATE_EXPIRED' => 'expired',
        'SUBSCRIPTION_STATE_PENDING', 'SUBSCRIPTION_STATE_PENDING_PURCHASE_CANCELED' => 'pending',
        default => 'other',
    };
}

function play_order_id(string $raw): string
{
    if (preg_match('/^[A-Za-z0-9._-]{1,40}$/', $raw) !== 1) {
        return '';
    }
    return $raw;
}

function play_event_time(array $payload): int
{
    $raw = isset($payload['eventTimeMillis']) ? (string) $payload['eventTimeMillis'] : '';
    if ($raw === '' || !ctype_digit($raw) || strlen($raw) > 18) {
        return 0;
    }
    return (int) $raw;
}

function play_notification_type(array $payload, string $route): int
{
    if ($route === 'voided') {
        return 0;
    }
    $type = $payload['subscriptionNotification']['notificationType'] ?? 0;
    if (is_string($type) && ctype_digit($type)) {
        $type = (int) $type;
    }
    if (!is_int($type) || $type < 1 || $type > 200) {
        return 0;
    }
    return $type;
}

/**
 * A táblában a Google neve áll. A voided útvonalnak nincs száma: VOIDED.
 * Ismeretlen szám TYPE_ és a szám, hogy a sor megmaradjon.
 */
function play_notification_label(int $notificationType, string $route): string
{
    if ($route === 'voided') {
        return 'VOIDED';
    }
    $names = array(
        1 => 'SUBSCRIPTION_RECOVERED',
        2 => 'SUBSCRIPTION_RENEWED',
        3 => 'SUBSCRIPTION_CANCELED',
        4 => 'SUBSCRIPTION_PURCHASED',
        5 => 'SUBSCRIPTION_ON_HOLD',
        6 => 'SUBSCRIPTION_IN_GRACE_PERIOD',
        7 => 'SUBSCRIPTION_RESTARTED',
        8 => 'SUBSCRIPTION_PRICE_CHANGE_CONFIRMED',
        9 => 'SUBSCRIPTION_DEFERRED',
        10 => 'SUBSCRIPTION_PAUSED',
        11 => 'SUBSCRIPTION_PAUSE_SCHEDULE_CHANGED',
        12 => 'SUBSCRIPTION_REVOKED',
        13 => 'SUBSCRIPTION_EXPIRED',
        14 => 'SUBSCRIPTION_PENDING_PURCHASE_CANCELED',
        17 => 'SUBSCRIPTION_ITEMS_CHANGED',
        18 => 'SUBSCRIPTION_CANCELLATION_SCHEDULED',
        19 => 'SUBSCRIPTION_PRICE_CHANGE_UPDATED',
        20 => 'SUBSCRIPTION_PENDING_PURCHASE_CANCELED',
        21 => 'SUBSCRIPTION_PLAN_TRANSITION_UPDATED',
        22 => 'SUBSCRIPTION_PRICE_STEP_UP_CONSENT_UPDATED',
    );
    if (isset($names[$notificationType])) {
        return $names[$notificationType];
    }
    return 'TYPE_' . $notificationType;
}

/**
 * false: adatbázishiba, újrapróba. null: nincs ilyen tag.
 *
 * @return array{table: string, user_id: int}|null|false
 */
function play_member_by_account(string $accountToken): array|false|null
{
    $tables = array('members_datas', 'members_datas_hibernated', 'members_datas_archive');
    foreach ($tables as $table) {
        $stmt = db()->prepare('SELECT id FROM ' . $table . ' WHERE appAccountToken = ? LIMIT 1');
        if ($stmt === false) {
            app_log('play', 'account prepare errno=' . db()->errno);
            return false;
        }
        $stmt->bind_param('s', $accountToken);
        if (!$stmt->execute()) {
            app_log('play', 'account execute errno=' . db()->errno);
            $stmt->close();
            return false;
        }
        $stmt->bind_result($userId);
        $found = $stmt->fetch();
        $stmt->close();
        if ($found) {
            return array('table' => $table, 'user_id' => (int) $userId);
        }
    }
    return null;
}

/**
 * @return array{subscription_time: string, pay_vipplus_mode: string, pay_diploma_mode: string, diploma_mode: string}|null
 */
function play_member_row(string $table, int $userId): ?array
{
    $stmt = db()->prepare(
        'SELECT subscription_time, pay_vipplus_mode, pay_diploma_mode, diploma_mode FROM ' . $table . ' WHERE id = ? LIMIT 1'
    );
    if ($stmt === false) {
        app_log('play', 'member read errno=' . db()->errno);
        return null;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $stmt->bind_result($sub, $plus, $diploma, $diplomaMode);
    $found = $stmt->fetch();
    $stmt->close();
    if (!$found) {
        return null;
    }
    return array(
        'subscription_time' => (string) $sub,
        'pay_vipplus_mode' => (string) $plus,
        'pay_diploma_mode' => (string) $diploma,
        'diploma_mode' => (string) $diplomaMode,
    );
}

/**
 * false: adatbázishiba. null: még nincs tárolt vásárlás.
 *
 * @return array{id: int, expiry: string, vip_plus: bool, diploma: bool}|null|false
 */
function play_stored_purchase(string $purchaseToken): array|false|null
{
    $logs = play_logs_db();
    if ($logs === null) {
        app_log('play', 'logs db missing');
        return false;
    }
    $hash = play_token_hash($purchaseToken);
    $stmt = db()->prepare('SELECT id, product_id, expiry FROM ' . $logs . '.mgw2_play_purchase WHERE token_hash = ? LIMIT 1');
    if ($stmt === false) {
        app_log('play', 'purchase read errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('s', $hash);
    if (!$stmt->execute()) {
        app_log('play', 'purchase read errno=' . db()->errno);
        $stmt->close();
        return false;
    }
    $stmt->bind_result($id, $productId, $expiry);
    $found = $stmt->fetch();
    $stmt->close();
    if (!$found) {
        return null;
    }
    $parsed = ctype_digit((string) $productId) ? play_subscription_parse((int) $productId) : null;
    if ($parsed === null) {
        return null;
    }
    return array(
        'id' => (int) $id,
        'expiry' => (string) $expiry,
        'vip_plus' => $parsed['vip_plus'],
        'diploma' => $parsed['diploma'],
    );
}

/**
 * @param array{subscription_time: string, pay_vipplus_mode: string, pay_diploma_mode: string, diploma_mode: string} $fields
 */
function play_member_write(string $table, int $userId, array $fields): bool
{
    $stmt = db()->prepare(
        'UPDATE ' . $table . ' SET subscription_time = ?, pay_vipplus_mode = ?, pay_diploma_mode = ?, diploma_mode = ? WHERE id = ?'
    );
    if ($stmt === false) {
        app_log('play', 'member write errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param(
        'ssssi',
        $fields['subscription_time'],
        $fields['pay_vipplus_mode'],
        $fields['pay_diploma_mode'],
        $fields['diploma_mode'],
        $userId
    );
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        app_log('play', 'member execute errno=' . db()->errno);
    }
    return $ok;
}

/**
 * A vásárlás egy sora. A token hash az egyedi kulcs. false: hiba.
 */
function play_purchase_save(
    string $purchaseToken,
    int $userId,
    string $productId,
    string $orderId,
    string $state,
    string $expiry,
    string $now
): int|false {
    $logs = play_logs_db();
    if ($logs === null) {
        app_log('play', 'logs db missing');
        return false;
    }
    $hash = play_token_hash($purchaseToken);
    $sql = 'INSERT INTO ' . $logs . '.mgw2_play_purchase
        (token_hash, purchase_token, member_id, product_id, order_id, state, expiry, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        member_id = IF(? = 0, member_id, ?),
        product_id = ?,
        order_id = IF(? = \'\', order_id, ?),
        state = ?,
        expiry = ?,
        updated_at = ?,
        id = LAST_INSERT_ID(id)';
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('play', 'purchase write errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param(
        'ssissssssiissssss',
        $hash,
        $purchaseToken,
        $userId,
        $productId,
        $orderId,
        $state,
        $expiry,
        $now,
        $now,
        $userId,
        $userId,
        $productId,
        $orderId,
        $orderId,
        $state,
        $expiry,
        $now
    );
    $ok = $stmt->execute();
    $id = $ok ? (int) db()->insert_id : 0;
    $stmt->close();
    if (!$ok || $id < 1) {
        app_log('play', 'purchase execute errno=' . db()->errno);
        return false;
    }
    return $id;
}

function play_notification_save(int $purchaseId, int $eventTime, string $notificationType, string $now, ?bool &$fresh = null): bool
{
    $fresh = false;
    if ($purchaseId < 1 || $eventTime < 1) {
        return true;
    }
    if (preg_match('/^[A-Z0-9_]{1,64}$/', $notificationType) !== 1) {
        app_log('play', 'notification type');
        return true;
    }
    $logs = play_logs_db();
    if ($logs === null) {
        return false;
    }
    $sql = 'INSERT IGNORE INTO ' . $logs . '.mgw2_play_notification
        (purchase_id, event_time, notification_type, received_at) VALUES (?, ?, ?, ?)';
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('play', 'notification write errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('isis', $purchaseId, $eventTime, $notificationType, $now);
    $ok = $stmt->execute();
    $fresh = $ok && $stmt->affected_rows === 1;
    $stmt->close();
    if (!$ok) {
        app_log('play', 'notification execute errno=' . db()->errno);
    }
    return $ok;
}

/**
 * true: új sor. false: ez az esemény már megvan. null: adatbázishiba.
 */
function play_vip_save(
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
    $logs = play_logs_db();
    if ($logs === null) {
        return null;
    }
    $sql = 'INSERT IGNORE INTO ' . $logs . '.mgw2_play_vip
        (purchase_id, member_id, product_id, kind, amount, new_expire, event_time, logged_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('play', 'vip write errno=' . db()->errno);
        return null;
    }
    $stmt->bind_param('iissisis', $purchaseId, $memberId, $productId, $kind, $amount, $newExpire, $eventTime, $now);
    $ok = $stmt->execute();
    $inserted = $ok && db()->affected_rows === 1;
    $stmt->close();
    if (!$ok) {
        app_log('play', 'vip execute errno=' . db()->errno);
        return null;
    }
    return $inserted;
}

function play_vip_delete(int $purchaseId, int $eventTime): void
{
    $logs = play_logs_db();
    if ($logs === null || $purchaseId < 1 || $eventTime < 1) {
        return;
    }
    $stmt = db()->prepare('DELETE FROM ' . $logs . '.mgw2_play_vip WHERE purchase_id = ? AND event_time = ?');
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
function play_vip_rows(int $purchaseId): array|false
{
    $logs = play_logs_db();
    if ($logs === null) {
        return false;
    }
    $stmt = db()->prepare('SELECT kind, logged_at FROM ' . $logs . '.mgw2_play_vip WHERE purchase_id = ?');
    if ($stmt === false) {
        app_log('play', 'vip read errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('i', $purchaseId);
    if (!$stmt->execute()) {
        app_log('play', 'vip read errno=' . db()->errno);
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

/** null: adatbázishiba. A 14 nap a régi to_days ablak. */
function play_two_for_one(int $memberId, string $at): ?bool
{
    $logs = play_logs_db();
    if ($logs === null) {
        return null;
    }
    $sql = 'SELECT id FROM ' . $logs . '.vip_2for1 WHERE member_id = ? AND (TO_DAYS(?) - TO_DAYS(datum)) BETWEEN 0 AND 14 LIMIT 1';
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('play', '2for1 read errno=' . db()->errno);
        return null;
    }
    $stmt->bind_param('is', $memberId, $at);
    if (!$stmt->execute()) {
        app_log('play', '2for1 read errno=' . db()->errno);
        $stmt->close();
        return null;
    }
    $stmt->bind_result($id);
    $found = $stmt->fetch();
    $stmt->close();
    return (bool) $found;
}

/** A recurring_income_log csak éles környezetben íródik. A vip tábla ettől független. */
function subscription_income_log_enabled(string $appEnv): bool
{
    return $appEnv === 'production';
}

function play_income_save(int $userId, int $amount, string $type, string $now): bool
{
    if ($type !== 'googleplay_init' && $type !== 'googleplay_rec') {
        return false;
    }
    if (!subscription_income_log_enabled(defined('APP_ENV') ? APP_ENV : '')) {
        return true;
    }
    $logs = play_logs_db();
    if ($logs === null) {
        return false;
    }
    $skin = 'ducitars';
    $sql = 'INSERT INTO ' . $logs . '.recurring_income_log (income_date, amount, type, skin, userid) VALUES (?, ?, ?, ?, ?)';
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('play', 'income write errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('sissi', $now, $amount, $type, $skin, $userId);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        app_log('play', 'income execute errno=' . db()->errno);
    }
    return $ok;
}

function play_vip_ledger_save(int $userId, string $type, string $now): bool
{
    if ($type !== 'googleplay_init' && $type !== 'googleplay_rec') {
        return false;
    }
    $stmt = db()->prepare('INSERT INTO vip (userid, vipdate, type) VALUES (?, ?, ?)');
    if ($stmt === false) {
        app_log('play', 'vip ledger errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('iss', $userId, $now, $type);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        app_log('play', 'vip ledger errno=' . db()->errno);
    }
    return $ok;
}

function play_wallet_save(int $userId, int $amount, string $note, string $now): bool
{
    $noteDb = to_db_charset($note);
    if (strlen($noteDb) > 255) {
        $noteDb = substr($noteDb, 0, 255);
    }
    $stmt = db()->prepare('INSERT INTO penztarca_actions (user_id, osszeg, megjegyzes, datum) VALUES (?, ?, ?, ?)');
    if ($stmt === false) {
        app_log('play', 'wallet errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('iiss', $userId, $amount, $noteDb, $now);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        app_log('play', 'wallet errno=' . db()->errno);
    }
    return $ok;
}

/**
 * @return array{name: string, email: string}|null
 */
function play_member_contact(int $userId): ?array
{
    $stmt = db()->prepare('SELECT name, email FROM members WHERE id = ? LIMIT 1');
    if ($stmt === false) {
        app_log('play', 'contact errno=' . db()->errno);
        return null;
    }
    $stmt->bind_param('i', $userId);
    if (!$stmt->execute()) {
        app_log('play', 'contact errno=' . db()->errno);
        $stmt->close();
        return null;
    }
    $stmt->bind_result($name, $email);
    $found = $stmt->fetch();
    $stmt->close();
    if (!$found) {
        return null;
    }
    return array(
        'name' => from_db_charset((string) $name),
        'email' => from_db_charset((string) $email),
    );
}

function play_mail(string $to, string $subject, string $text): void
{
    $html = nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
    send_site_mail($to, $subject, $html);
}

/**
 * @param array{currency: string, units: int, nanos: int} $price
 */
function play_currency_note(int $userId, string $productId, array $price): void
{
    if ($price['currency'] === '' || $price['currency'] === 'HUF') {
        return;
    }
    app_log(
        'play_currency',
        'user=' . $userId
        . ' product=' . $productId
        . ' currency=' . $price['currency']
        . ' units=' . $price['units']
        . ' nanos=' . $price['nanos']
    );
}

/**
 * Az első vásárlás akciói. December 25–26-án a napok a hívóban duplázódnak.
 * A pénztárca-jóváírás ki van kapcsolva. A levél hibája nem kér újrapróbát.
 *
 * @param array{currency: string, units: int, nanos: int} $price
 */
function play_campaigns(
    int $userId,
    string $productId,
    int $days,
    array $price,
    string $now,
    bool $doubled,
    bool $valentine
): bool {
    $contact = play_member_contact($userId);
    $name = is_array($contact) ? $contact['name'] : '';
    $email = is_array($contact) ? $contact['email'] : '';
    $who = trim($name) === '' ? '[' . $userId . ']' : $name . ' [' . $userId . ']';
    if ($doubled) {
        play_mail(
            'gattila@ducitars.hu',
            'VIP_2for1 előfizetési akció (Google app)',
            "user:  [$userId]!\n\nnapok:$days"
        );
    }
    if ($valentine) {
        $text = "Kedves $who!\n\nKöszönjük hogy akciónk keretében előfizettél, ígéretünkhöz híven adunk neked grátisz VIP+-t, így bárki korlátlanul írhat neked!\n\nÜdvözlettel:\nEgyesült Társkereső Kft.";
        if ($email !== '') {
            play_mail($email, 'Előfizetési akció', $text);
            $text = "Kedves $who ($email)!\n\nKöszönjük hogy akciónk keretében előfizettél, ígéretünkhöz híven adunk neked grátisz VIP+-t, így bárki korlátlanul írhat neked!\n\nÜdvözlettel:\nEgyesült Társkereső Kft.";
        }
        play_mail('marketing@ducitars.hu', 'Előfizetési akció (Ducitárs GooglePlay - ' . $productId . ')', $text);
    }
    if (!play_is_christmas($now)) {
        return true;
    }
    // A karácsonyi pénztárca-jóváírás ki van kapcsolva. A napok duplázva kerülnek jóváírásra.
    // $year = substr($now, 0, 4);
    // if (!play_wallet_save($userId, $price['units'], $year . '. karácsonyi akció', $now)) {
    //     return false;
    // }
    // $money = $price['currency'] === '' || $price['currency'] === 'HUF'
    //     ? $price['units'] . ' Ft'
    //     : $price['units'] . ' ' . $price['currency'];
    $text = "Kedves $who!\n\nKöszönjük hogy akciónk keretében előfizettél, ígéretünkhöz híven a neked járó napokat megdupláztuk!\n\nBoldog Karácsonyt:\nEgyesült Társkereső Kft.";
    if ($email !== '') {
        play_mail($email, 'Karácsonyi előfizetési akció', $text);
    }
    play_mail('marketing@ducitars.hu', 'Karácsonyi előfizetési akció (Ducitárs GooglePlay - ' . $productId . ')', $text);
    return true;
}

/**
 * A naplóba a csomag azonosítói kerülnek, a vásárlási token nem.
 *
 * @param array<string, mixed> $purchase
 */
function play_purchase_shape(array $purchase): string
{
    $lines = isset($purchase['lineItems']) && is_array($purchase['lineItems']) ? $purchase['lineItems'] : array();
    $parts = array();
    $shown = 0;
    foreach ($lines as $line) {
        if (!is_array($line) || $shown >= 4) {
            continue;
        }
        $shown++;
        $product = isset($line['productId']) ? preg_replace('/[^A-Za-z0-9_-]/', '', (string) $line['productId']) : '';
        $base = '';
        if (isset($line['offerDetails']['basePlanId'])) {
            $base = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $line['offerDetails']['basePlanId']);
        }
        $expiry = isset($line['expiryTime']) && is_string($line['expiryTime']) && $line['expiryTime'] !== '' ? 'yes' : 'no';
        $parts[] = 'product=' . $product . ' base=' . $base . ' expiry=' . $expiry;
    }
    $state = isset($purchase['subscriptionState']) ? preg_replace('/[^A-Z_]/', '', (string) $purchase['subscriptionState']) : '';
    $text = 'lines=' . count($lines) . ' state=' . $state;
    if ($parts !== array()) {
        $text .= ' ' . implode(' ', $parts);
    }
    return $text;
}

/**
 * A Play-vásárlás igazítása. true: kész, a Pub/Sub nem próbálja újra.
 * false: átmeneti hiba, a Pub/Sub újrapróbálja.
 * Napot a 4-es és a 2-es értesítés ad, eseményenként egyszer. A 12-es és a
 * voided ugyanannál a vásárlásnál csak egyszer von le.
 */
function play_sync_token(string $purchaseToken, int $eventTime, int $notificationType, string $route): bool
{
    $url = 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/'
        . rawurlencode(PLAY_PACKAGE_NAME)
        . '/purchases/subscriptionsv2/tokens/'
        . rawurlencode($purchaseToken);
    $fetched = play_api('GET', $url);
    if ($fetched === null) {
        return false;
    }
    if ($fetched['status'] === 404) {
        app_log('play', 'purchase missing http 404');
        return true;
    }
    if ($fetched['status'] !== 200 || $fetched['json'] === null) {
        app_log('play', 'purchase http ' . $fetched['status']);
        return false;
    }

    $entitlement = play_entitlement_from_purchase($fetched['json']);
    if ($entitlement === null) {
        app_log('play', 'purchase unreadable ' . play_purchase_shape($fetched['json']));
        return true;
    }
    $member = null;
    if (!play_account_token_ok($entitlement['account_token'])) {
        app_log('play', 'account missing product=' . $entitlement['product_id']);
    } else {
        $member = play_member_by_account($entitlement['account_token']);
        if ($member === false) {
            return false;
        }
        if ($member === null) {
            app_log('play', 'account unknown product=' . $entitlement['product_id']);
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
    $now = play_now();
    $orderId = '';
    if (isset($fetched['json']['latestOrderId']) && is_string($fetched['json']['latestOrderId'])) {
        $orderId = play_order_id($fetched['json']['latestOrderId']);
    }
    $purchaseId = play_purchase_save(
        $purchaseToken,
        $userId,
        $entitlement['product_id'],
        $orderId,
        play_state_code($entitlement['state']),
        $entitlement['expiry'],
        $now
    );
    if ($purchaseId === false) {
        return false;
    }
    $noticeFresh = false;
    $noticeLabel = play_notification_label($notificationType, $route);
    if (!play_notification_save($purchaseId, $eventTime, $noticeLabel, $now, $noticeFresh)) {
        return false;
    }
    if ($noticeFresh && $userId > 0 && ($noticeLabel === 'SUBSCRIPTION_CANCELED' || $noticeLabel === 'SUBSCRIPTION_CANCELLATION_SCHEDULED')) {
        ga4_subscription_cancel($userId, (string) $entitlement['product_id'], 'play');
    }
    $action = play_clock_action($notificationType, $route);
    $price = isset($entitlement['price']) && is_array($entitlement['price'])
        ? $entitlement['price']
        : array('currency' => '', 'units' => 0, 'nanos' => 0);
    if (($action === 'init' || $action === 'renew') && $current !== null && $userId > 0 && $eventTime > 0) {
        $doubled = false;
        if ($action === 'init') {
            $flag = play_two_for_one($userId, $now);
            if ($flag === null) {
                return false;
            }
            $doubled = $flag;
        }
        $christmas = $action === 'init' && play_is_christmas($now);
        $days = play_grant_days((int) $entitlement['months'], $doubled, $christmas);
        $valentine = $action === 'init' && play_is_valentine($now);
        $update = play_grant_update($current, $entitlement, $days, $now, $valentine);
        $inserted = play_vip_save(
            $purchaseId,
            $userId,
            $entitlement['product_id'],
            $action,
            $update['subscription_time'],
            $eventTime,
            $now,
            (int) $price['units']
        );
        if ($inserted === null) {
            return false;
        }
        if ($inserted) {
            if (!play_member_write($member['table'], $userId, $update)) {
                play_vip_delete($purchaseId, $eventTime);
                return false;
            }
            $ledger = $action === 'init' ? 'googleplay_init' : 'googleplay_rec';
            if (!play_income_save($userId, (int) $price['units'], $ledger, $now) || !play_vip_ledger_save($userId, $ledger, $now)) {
                app_log('play', 'ledger failed user=' . $userId);
                return false;
            }
            play_currency_note($userId, $entitlement['product_id'], $price);
            if (function_exists('ga4_purchase')) {
                $playValue = (int) $price['units'] + ((int) $price['nanos'] / 1000000000);
                $playTx = $orderId !== '' ? $orderId : ((string) $purchaseId . '.' . (string) $eventTime);
                ga4_purchase($userId, (string) $entitlement['product_id'], (string) $price['currency'], $playValue, $playTx, 'play', $action);
            }
            if ($action === 'init' && !play_campaigns($userId, $entitlement['product_id'], $days, $price, $now, $doubled, $valentine)) {
                return false;
            }
        }
    }
    if ($action === 'revoke' && $current !== null && $userId > 0 && $eventTime > 0) {
        $rows = play_vip_rows($purchaseId);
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
            $days = play_revoke_days($rows, (int) $entitlement['months'], $doubled, $christmas);
            if ($days > 0) {
                $update = play_revoke_update($current, $days);
                $inserted = play_vip_save(
                    $purchaseId,
                    $userId,
                    $entitlement['product_id'],
                    'revoke',
                    $update['subscription_time'],
                    $eventTime,
                    $now,
                    0
                );
                if ($inserted === null) {
                    return false;
                }
                if ($inserted && !play_member_write($member['table'], $userId, $update)) {
                    play_vip_delete($purchaseId, $eventTime);
                    return false;
                }
                if ($inserted) {
                    ga4_refund($userId, (string) $entitlement['product_id'], (string) $price['currency'], (int) $price['units'], $orderId !== '' ? $orderId : ((string) $purchaseId . '.' . (string) $eventTime), 'play');
                }
            }
        }
    }

    if (!$entitlement['acknowledge']) {
        return true;
    }
    $subscriptionId = isset($entitlement['subscription_id']) ? (string) $entitlement['subscription_id'] : '';
    if ($subscriptionId === '') {
        $subscriptionId = play_store_subscription_id((string) $entitlement['product_id']);
    }
    $ackUrl = 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/'
        . rawurlencode(PLAY_PACKAGE_NAME)
        . '/purchases/subscriptions/'
        . rawurlencode($subscriptionId)
        . '/tokens/'
        . rawurlencode($purchaseToken)
        . ':acknowledge';
    $ack = play_api('POST', $ackUrl, '{}');
    if ($ack === null || ($ack['status'] !== 204 && $ack['status'] !== 200)) {
        app_log('play', 'ack http ' . ($ack['status'] ?? 0));
        return false;
    }
    return true;
}

function play_subscription_v2_url(string $purchaseToken): string
{
    return 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/'
        . rawurlencode(PLAY_PACKAGE_NAME)
        . '/purchases/subscriptionsv2/tokens/'
        . rawurlencode($purchaseToken);
}

function play_cancel_url(string $productId, string $purchaseToken): string
{
    return 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/'
        . rawurlencode(PLAY_PACKAGE_NAME)
        . '/purchases/subscriptions/'
        . rawurlencode($productId)
        . '/tokens/'
        . rawurlencode($purchaseToken)
        . ':cancel';
}

/**
 * @return array<string, mixed>|null|false null: a Play nem ismeri a tokent
 */
function play_google_subscription(string $purchaseToken): array|null|false
{
    $fetched = play_api('GET', play_subscription_v2_url($purchaseToken));
    if ($fetched === null) {
        return false;
    }
    if ($fetched['status'] === 404) {
        return null;
    }
    if ($fetched['status'] !== 200 || $fetched['json'] === null) {
        app_log('play', 'subscription http ' . $fetched['status']);
        return false;
    }
    return $fetched['json'];
}

function play_google_cancel(string $productId, string $purchaseToken): bool
{
    $subscriptionId = play_store_subscription_id($productId);
    if ($subscriptionId === '') {
        app_log('play', 'cancel product=' . $productId);
        return false;
    }
    $fetched = play_api(
        'POST',
        play_cancel_url($subscriptionId, $purchaseToken),
        '{"cancellationType":"USER_REQUESTED_STOP_RENEWALS"}'
    );
    if ($fetched === null) {
        return false;
    }
    if ($fetched['status'] === 204 || $fetched['status'] === 200) {
        return true;
    }
    app_log('play', 'cancel http ' . $fetched['status']);
    return false;
}

function play_data_table(string $status): ?string
{
    return match ($status) {
        'active', 'gold', 'registered' => 'members_datas',
        'hibernated' => 'members_datas_hibernated',
        'deleted' => 'members_datas_archive',
        default => null,
    };
}

/**
 * @return array{active: bool, expires_at: string, kind: string, label: string, vip_plus: bool, diploma: bool, diplomas: bool}|false
 */
function play_membership_for_user(int $userId): array|false
{
    $stmt = db()->prepare('SELECT status FROM members WHERE id = ? LIMIT 1');
    if ($stmt === false) {
        app_log('play', 'member status errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('i', $userId);
    if (!$stmt->execute()) {
        app_log('play', 'member status errno=' . db()->errno);
        $stmt->close();
        return false;
    }
    $stmt->bind_result($status);
    $found = $stmt->fetch();
    $stmt->close();
    $blank = array(
        'subscription_time' => '',
        'pay_vipplus_mode' => 'no',
        'pay_diploma_mode' => 'no',
        'school' => '',
    );
    if (!$found) {
        return play_membership_view($blank, play_now());
    }
    $table = play_data_table((string) $status);
    if ($table === null) {
        return play_membership_view($blank, play_now());
    }
    $clock = db()->prepare(
        'SELECT subscription_time, pay_vipplus_mode, pay_diploma_mode, school FROM ' . $table . ' WHERE id = ? LIMIT 1'
    );
    if ($clock === false) {
        app_log('play', 'clock read errno=' . db()->errno);
        return false;
    }
    $clock->bind_param('i', $userId);
    if (!$clock->execute()) {
        app_log('play', 'clock read errno=' . db()->errno);
        $clock->close();
        return false;
    }
    $clock->bind_result($time, $plus, $diploma, $school);
    $row = $clock->fetch();
    $clock->close();
    if (!$row) {
        return play_membership_view($blank, play_now());
    }
    return play_membership_view(array(
        'subscription_time' => (string) $time,
        'pay_vipplus_mode' => (string) $plus,
        'pay_diploma_mode' => (string) $diploma,
        'school' => (string) $school,
    ), play_now());
}

/**
 * A tag legkésőbb lejáró Play-sora. A tokent a hívó nem adja ki.
 *
 * @return array{purchase_token: string, product_id: string, state: string, expiry: string}|null|false
 */
function play_latest_purchase(int $userId): array|null|false
{
    $logs = play_logs_db();
    if ($logs === null) {
        app_log('play', 'logs db missing');
        return false;
    }
    $sql = 'SELECT purchase_token, product_id, state, expiry FROM ' . $logs
        . '.mgw2_play_purchase WHERE member_id = ? ORDER BY expiry DESC, id DESC LIMIT 1';
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('play', 'purchase list errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('i', $userId);
    if (!$stmt->execute()) {
        app_log('play', 'purchase list errno=' . db()->errno);
        $stmt->close();
        return false;
    }
    $stmt->bind_result($token, $productId, $state, $expiry);
    $found = $stmt->fetch();
    $stmt->close();
    if (!$found) {
        return null;
    }
    return array(
        'purchase_token' => (string) $token,
        'product_id' => (string) $productId,
        'state' => (string) $state,
        'expiry' => (string) $expiry,
    );
}

/**
 * @param array{purchase_token: string, product_id: string, state: string, expiry: string} $stored
 * @return array{linked: bool, state: string, auto_renewing: bool, product_id: string, expires_at: string, kind: string, label: string}
 */
function play_store_from_stored(array $stored): array
{
    $parsed = ctype_digit($stored['product_id']) ? play_subscription_parse((int) $stored['product_id']) : null;
    $plus = is_array($parsed) && $parsed['vip_plus'];
    $diploma = is_array($parsed) && $parsed['diploma'];
    $kind = play_kind_code($parsed !== null, $plus, $diploma);
    $state = $stored['state'] !== '' ? $stored['state'] : 'expired';
    return array(
        'linked' => true,
        'state' => $state,
        'auto_renewing' => false,
        'product_id' => $stored['product_id'],
        'expires_at' => $stored['expiry'],
        'kind' => $kind['kind'],
        'label' => $kind['label'],
    );
}

/**
 * @param array{active: bool, expires_at: string, kind: string, label: string, vip_plus: bool, diploma: bool, diplomas: bool} $membership
 * @param array{linked: bool, state: string, auto_renewing: bool, product_id: string, expires_at: string, kind: string, label: string} $play
 * @return array{success: true, active: bool, expires_at: string, kind: string, label: string, vip_plus: bool, diploma: bool, diplomas: bool, play: array}
 */
function play_subscription_body(array $membership, array $play): array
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
        'play' => $play,
    );
}

/**
 * @param array{linked: bool, state: string, auto_renewing: bool, product_id: string, expires_at: string, kind: string, label: string} $play
 */
function play_remember_store(string $purchaseToken, int $userId, array $play): void
{
    if (!$play['linked'] || $play['product_id'] === '' || $play['expires_at'] === '' || $play['state'] === 'none') {
        return;
    }
    $saved = play_purchase_save(
        $purchaseToken,
        $userId,
        $play['product_id'],
        '',
        $play['state'],
        $play['expires_at'],
        play_now()
    );
    if ($saved === false) {
        app_log('play', 'store save failed user=' . $userId);
    }
}

/**
 * A belépett tag előfizetése. A lemondás csak a Play megújulását állítja le.
 *
 * @return array{status: int, body: array<string, mixed>}
 */
function play_subscription_response(int $userId, bool $cancel): array
{
    $membership = play_membership_for_user($userId);
    if ($membership === false) {
        return array('status' => 500, 'body' => array('success' => false, 'error' => 'Átmeneti hiba'));
    }
    $stored = play_latest_purchase($userId);
    if ($stored === false) {
        return array('status' => 500, 'body' => array('success' => false, 'error' => 'Átmeneti hiba'));
    }
    if ($stored === null) {
        if ($cancel) {
            return array('status' => 404, 'body' => array('success' => false, 'error' => 'Nincs Play-előfizetés'));
        }
        return array('status' => 200, 'body' => play_subscription_body($membership, play_store_empty()));
    }
    if (!play_purchase_token_ok($stored['purchase_token'])) {
        app_log('play', 'stored token rejected user=' . $userId);
        return array('status' => 500, 'body' => array('success' => false, 'error' => 'Átmeneti hiba'));
    }

    $remote = play_google_subscription($stored['purchase_token']);
    if ($remote === false) {
        return array('status' => 500, 'body' => array('success' => false, 'error' => 'Átmeneti hiba'));
    }
    $play = $remote === null ? play_store_from_stored($stored) : play_store_from_google($remote);
    if ($play['product_id'] === '') {
        $play['product_id'] = $stored['product_id'];
    }

    if ($cancel && $play['auto_renewing']) {
        $productId = $play['product_id'] !== '' ? $play['product_id'] : $stored['product_id'];
        $stopped = $productId !== '' && play_google_cancel($productId, $stored['purchase_token']);
        $again = play_google_subscription($stored['purchase_token']);
        if (is_array($again)) {
            $play = play_store_from_google($again);
        } elseif ($stopped) {
            $play['state'] = 'canceled';
            $play['auto_renewing'] = false;
        }
        if ($play['auto_renewing']) {
            return array('status' => 500, 'body' => array('success' => false, 'error' => 'Átmeneti hiba'));
        }
        ga4_subscription_cancel($userId, (string) $play['product_id'], 'play');
    }

    if ($remote !== null || $cancel) {
        play_remember_store($stored['purchase_token'], $userId, $play);
    }
    return array('status' => 200, 'body' => play_subscription_body($membership, $play));
}

/**
 * @param array<string, mixed>|null $body
 */
function play_rtdn_token_ok(?array $body): bool
{
    $expected = defined('PLAY_RTDN_TOKEN') ? PLAY_RTDN_TOKEN : '';
    if ($expected === '') {
        return false;
    }
    $given = '';
    if (isset($_GET['token']) && is_string($_GET['token']) && $_GET['token'] !== '') {
        $given = $_GET['token'];
    } elseif (isset($_SERVER['HTTP_X_PLAY_TOKEN']) && is_string($_SERVER['HTTP_X_PLAY_TOKEN']) && $_SERVER['HTTP_X_PLAY_TOKEN'] !== '') {
        $given = $_SERVER['HTTP_X_PLAY_TOKEN'];
    } elseif (is_array($body) && isset($body['token']) && is_string($body['token'])) {
        $given = $body['token'];
    }
    return hash_equals($expected, $given);
}

/**
 * @param array<string, mixed> $envelope
 * @return array{status: int, body: array{success: bool, error?: string}}
 */
function play_rtdn_accept(array $envelope): array
{
    $payload = play_pubsub_payload($envelope);
    if ($payload === null) {
        return array('status' => 400, 'body' => array('success' => false, 'error' => 'Hibás üzenet'));
    }
    $route = play_rtdn_route($payload);
    if ($route === 'test' || $route === 'ignore') {
        return array('status' => 200, 'body' => array('success' => true));
    }
    if ($route === 'invalid') {
        app_log('play', 'unexpected package');
        return array('status' => 200, 'body' => array('success' => true));
    }
    $token = play_rtdn_purchase_token($payload, $route);
    if ($token === null) {
        app_log('play', 'bad purchase token');
        return array('status' => 200, 'body' => array('success' => true));
    }
    if (!play_sync_token($token, play_event_time($payload), play_notification_type($payload, $route), $route)) {
        return array('status' => 500, 'body' => array('success' => false, 'error' => 'Átmeneti hiba'));
    }
    return array('status' => 200, 'body' => array('success' => true));
}
