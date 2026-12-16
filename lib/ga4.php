<?php
/**
 * GA4 Measurement Protocol a Firebase app streamre (Android és iOS).
 * A végpont a sikeres művelet után hívja: ga4_event('login', array('method' => 'password'), $userId).
 * A küldés a JSON válasz után fut, a kérést nem állítja meg.
 *
 * A kliens fejlécei, különben nincs mit összekötni a natív screen_view-val:
 * X-GA-PLATFORM android|ios, X-GA-APP-INSTANCE 32 hex (Firebase app instance id),
 * X-GA-SESSION a natív session_id. Üres konfig vagy hiányzó fejléc: csendes kihagyás.
 * Titok, jelszó, email és a nyers URL nem kerül az app_log ga4 csatornájára.
 */

/** @return array{android_app_id: string, ios_app_id: string, android_secret: string, ios_secret: string, debug: bool} */
function ga4_config(): array
{
    return array(
        'android_app_id' => defined('GA4_FIREBASE_APP_ID_ANDROID') ? (string) GA4_FIREBASE_APP_ID_ANDROID : '',
        'ios_app_id' => defined('GA4_FIREBASE_APP_ID_IOS') ? (string) GA4_FIREBASE_APP_ID_IOS : '',
        'android_secret' => defined('GA4_API_SECRET_ANDROID') ? (string) GA4_API_SECRET_ANDROID : '',
        'ios_secret' => defined('GA4_API_SECRET_IOS') ? (string) GA4_API_SECRET_IOS : '',
        'debug' => defined('GA4_DEBUG') && GA4_DEBUG,
    );
}

function ga4_event_name_ok(string $name): bool
{
    if (preg_match('/^[A-Za-z][A-Za-z0-9_]{0,39}$/', $name) !== 1) {
        return false;
    }
    $lower = strtolower($name);
    return !str_starts_with($lower, 'firebase_')
        && !str_starts_with($lower, 'google_')
        && !str_starts_with($lower, 'ga_');
}

function ga4_param_key_ok(string $key): bool
{
    if (preg_match('/^[A-Za-z][A-Za-z0-9_]{0,39}$/', $key) !== 1) {
        return false;
    }
    $blocked = array(
        'password', 'passwd', 'token', 'secret', 'email', 'phone',
        'authorization', 'api_secret', 'refresh_token', 'client_secret',
    );
    return !in_array(strtolower($key), $blocked, true);
}

function ga4_param_value(mixed $value): string|int|float|null
{
    if (is_bool($value)) {
        return $value ? 1 : 0;
    }
    if (is_int($value)) {
        return $value;
    }
    if (is_float($value)) {
        return is_finite($value) ? $value : null;
    }
    if (!is_string($value)) {
        return null;
    }
    $value = trim(str_replace(array("\r", "\n"), ' ', $value));
    if ($value === '' || str_contains($value, '@')) {
        return null;
    }
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, 100, 'UTF-8');
    }
    return substr($value, 0, 100);
}

/**
 * A hívó paraméterei, plusz engagement_time_msec és ha van, session_id.
 * Legfeljebb 25 mező.
 *
 * @param array<mixed> $raw
 * @return array<string, string|int|float>
 */
function ga4_params(array $raw, int $sessionId): array
{
    $out = array();
    foreach ($raw as $key => $value) {
        if (count($out) >= 23) {
            break;
        }
        if (!is_string($key) || !ga4_param_key_ok($key)) {
            continue;
        }
        $clean = ga4_param_value($value);
        if ($clean === null) {
            continue;
        }
        $out[$key] = $clean;
    }
    $engagement = $out['engagement_time_msec'] ?? null;
    if (!is_int($engagement) || $engagement < 1) {
        $out['engagement_time_msec'] = 1;
    }
    if ($sessionId > 0) {
        $out['session_id'] = $sessionId;
    }
    return $out;
}

function ga4_request_platform(): string
{
    $raw = strtolower(trim((string) ($_SERVER['HTTP_X_GA_PLATFORM'] ?? '')));
    return in_array($raw, array('android', 'ios'), true) ? $raw : '';
}

function ga4_request_instance(): string
{
    $raw = strtolower(trim((string) ($_SERVER['HTTP_X_GA_APP_INSTANCE'] ?? '')));
    return preg_match('/^[0-9a-f]{32}$/', $raw) === 1 ? $raw : '';
}

function ga4_logs_table(string $table): ?string
{
    if (!defined('DB_LOGS_DBNAME') || !function_exists('shard_safe_db_name')) {
        return null;
    }
    if ($table !== 'mgw2_ga_client' && $table !== 'mgw2_ga_once') {
        return null;
    }
    $db = shard_safe_db_name((string) DB_LOGS_DBNAME);
    if ($db === null) {
        return null;
    }
    return '`' . $db . '`.`' . $table . '`';
}

function ga4_now(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Y-m-d H:i:s');
}

function ga4_table_problem(int $errno): void
{
    if ($errno === 1146) {
        static $logged = false;
        if ($logged) {
            return;
        }
        $logged = true;
        app_log('ga4', 'table missing');
        return;
    }
    if ($errno !== 0) {
        app_log('ga4', 'client errno=' . $errno);
    }
}

/**
 * @return array{platform: string, instance: string}|null
 */
function ga4_client_load(int $userId): ?array
{
    if ($userId < 1 || !function_exists('db')) {
        return null;
    }
    $table = ga4_logs_table('mgw2_ga_client');
    if ($table === null) {
        return null;
    }
    try {
        $stmt = db()->prepare('SELECT platform, app_instance_id FROM ' . $table . ' WHERE member_id = ? LIMIT 1');
    } catch (Throwable $e) {
        return null;
    }
    if ($stmt === false) {
        ga4_table_problem(db()->errno);
        return null;
    }
    try {
        $stmt->bind_param('i', $userId);
        if (!$stmt->execute()) {
            ga4_table_problem($stmt->errno);
            $stmt->close();
            return null;
        }
        $platform = '';
        $instance = '';
        $stmt->bind_result($platform, $instance);
        $found = $stmt->fetch();
        $stmt->close();
    } catch (Throwable $e) {
        return null;
    }
    if ($found !== true) {
        return null;
    }
    $platform = strtolower((string) $platform);
    $instance = strtolower((string) $instance);
    if (!in_array($platform, array('android', 'ios'), true) || preg_match('/^[0-9a-f]{32}$/', $instance) !== 1) {
        return null;
    }
    return array('platform' => $platform, 'instance' => $instance);
}

/** A sessionben már ismert párt nem írja újra. Hiányzó tábla: a kérés megy tovább. */
function ga4_client_remember(int $userId): void
{
    if ($userId < 1) {
        return;
    }
    $platform = ga4_request_platform();
    $instance = ga4_request_instance();
    if ($platform === '' || $instance === '') {
        return;
    }
    $key = $platform . ':' . $instance;
    if (isset($_SESSION['ga4_client']) && (string) $_SESSION['ga4_client'] === $key) {
        return;
    }
    $table = ga4_logs_table('mgw2_ga_client');
    if ($table === null || !function_exists('db')) {
        return;
    }
    $now = ga4_now();
    try {
        $stmt = db()->prepare(
            'INSERT INTO ' . $table . ' (member_id, platform, app_instance_id, updated_at) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE platform = VALUES(platform), app_instance_id = VALUES(app_instance_id), updated_at = VALUES(updated_at)'
        );
    } catch (Throwable $e) {
        return;
    }
    if ($stmt === false) {
        ga4_table_problem(db()->errno);
        return;
    }
    try {
        $stmt->bind_param('isss', $userId, $platform, $instance, $now);
        $ok = $stmt->execute();
        $errno = $stmt->errno;
        $stmt->close();
    } catch (Throwable $e) {
        return;
    }
    if (!$ok) {
        ga4_table_problem($errno);
        return;
    }
    $_SESSION['ga4_client'] = $key;
}

/**
 * Igaz, ha ez az első ilyen esemény ennél a tagnál. Nincs eszközazonosító: hamis, a sor nem készül el.
 */
function ga4_once_claim(int $userId, string $event): bool
{
    if ($userId < 1 || !in_array($event, array('profile_complete', 'first_message', 'conversation_started'), true)) {
        return false;
    }
    $platform = ga4_request_platform();
    $instance = ga4_request_instance();
    if (($platform === '' || $instance === '') && ga4_client_load($userId) === null) {
        return false;
    }
    $table = ga4_logs_table('mgw2_ga_once');
    if ($table === null || !function_exists('db')) {
        return false;
    }
    $now = ga4_now();
    try {
        $stmt = db()->prepare('INSERT IGNORE INTO ' . $table . ' (member_id, event_name, logged_at) VALUES (?, ?, ?)');
    } catch (Throwable $e) {
        return false;
    }
    if ($stmt === false) {
        ga4_table_problem(db()->errno);
        return false;
    }
    try {
        $stmt->bind_param('iss', $userId, $event, $now);
        $ok = $stmt->execute();
        $fresh = $ok && $stmt->affected_rows === 1;
        if (!$ok) {
            ga4_table_problem($stmt->errno);
        }
        $stmt->close();
    } catch (Throwable $e) {
        return false;
    }
    return $fresh;
}

function ga4_about_filled(int $userId): bool
{
    if ($userId < 1 || !function_exists('db')) {
        return false;
    }
    foreach (array('members_datas', 'members_datas_hibernated') as $table) {
        try {
            $stmt = db()->prepare('SELECT about_me FROM ' . $table . ' WHERE id = ? LIMIT 1');
        } catch (Throwable $e) {
            return false;
        }
        if ($stmt === false) {
            return false;
        }
        $stmt->bind_param('i', $userId);
        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }
        $about = '';
        $stmt->bind_result($about);
        $found = $stmt->fetch();
        $stmt->close();
        if ($found === true && trim((string) $about) !== '') {
            return true;
        }
    }
    return false;
}

function ga4_visible_photo(int $userId): bool
{
    if ($userId < 1 || !defined('DB_PHOTOS_DBNAME') || !function_exists('shard_photos_table') || !function_exists('db')) {
        return false;
    }
    $db = shard_safe_db_name((string) DB_PHOTOS_DBNAME);
    $table = shard_photos_table($userId);
    if ($db === null || $table === null) {
        return false;
    }
    $sql = 'SELECT p.id FROM `' . $db . '`.`' . $table . '` p
        LEFT JOIN `' . $db . '`.photo_moderator pm ON p.id = pm.photo_id AND p.owner_id = pm.user_id
        WHERE p.owner_id = ? AND pm.user_id IS NULL AND p.visible IN (\'public\', \'private\')
        LIMIT 1';
    try {
        $stmt = db(true)->prepare($sql);
    } catch (Throwable $e) {
        return false;
    }
    if ($stmt === false) {
        return false;
    }
    $stmt->bind_param('i', $userId);
    if (!$stmt->execute()) {
        $stmt->close();
        return false;
    }
    $id = 0;
    $stmt->bind_result($id);
    $found = $stmt->fetch();
    $stmt->close();
    return $found === true && $id > 0;
}

function ga4_profile_complete(int $userId): void
{
    try {
        if (!ga4_about_filled($userId) || !ga4_visible_photo($userId) || !ga4_once_claim($userId, 'profile_complete')) {
            return;
        }
        ga4_track('profile_complete', array(), $userId);
    } catch (Throwable $e) {
        app_log('ga4', 'profile complete failed');
    }
}

function ga4_request_session(): int
{
    $raw = trim((string) ($_SERVER['HTTP_X_GA_SESSION'] ?? ''));
    if (preg_match('/^[1-9][0-9]{0,18}$/', $raw) !== 1) {
        return 0;
    }
    return (int) $raw;
}

function ga4_app_id_ok(string $appId, string $platform): bool
{
    return preg_match('/^1:\d{6,20}:' . $platform . ':[0-9a-fA-F]{8,64}$/', $appId) === 1;
}

function ga4_secret_ok(string $secret): bool
{
    return preg_match('/^[A-Za-z0-9_-]{10,128}$/', $secret) === 1;
}

/**
 * @param array<string, mixed> $config
 * @return array{app_id: string, secret: string}|null
 */
function ga4_stream(string $platform, array $config): ?array
{
    if ($platform !== 'android' && $platform !== 'ios') {
        return null;
    }
    $appId = (string) ($config[$platform . '_app_id'] ?? '');
    $secret = (string) ($config[$platform . '_secret'] ?? '');
    if (!ga4_app_id_ok($appId, $platform) || !ga4_secret_ok($secret)) {
        return null;
    }
    return array('app_id' => $appId, 'secret' => $secret);
}

/**
 * Egy platform + instance + user csoport egy HTTP-teste. Null: nincs érvényes stream.
 *
 * @param list<array<string, mixed>> $chunk
 * @param array<string, mixed> $config
 * @return array{url: string, body: string}|null
 */
function ga4_http_request(array $chunk, array $config): ?array
{
    $first = $chunk[0] ?? null;
    if (!is_array($first)) {
        return null;
    }
    $platform = (string) ($first['platform'] ?? '');
    $instance = (string) ($first['instance'] ?? '');
    $userId = (int) ($first['user_id'] ?? 0);
    if (preg_match('/^[0-9a-f]{32}$/', $instance) !== 1) {
        return null;
    }
    $stream = ga4_stream($platform, $config);
    if ($stream === null) {
        return null;
    }
    $events = array();
    foreach ($chunk as $item) {
        if (!is_array($item) || !ga4_event_name_ok((string) ($item['name'] ?? ''))) {
            continue;
        }
        $params = $item['params'] ?? array();
        if (!is_array($params)) {
            $params = array();
        }
        $event = array(
            'name' => (string) $item['name'],
            'params' => $params === array() ? new stdClass() : $params,
        );
        $stamp = (int) ($item['timestamp_micros'] ?? 0);
        if ($stamp > 0) {
            $event['timestamp_micros'] = $stamp;
        }
        $events[] = $event;
        if (count($events) >= 25) {
            break;
        }
    }
    if ($events === array()) {
        return null;
    }
    $payload = array(
        'app_instance_id' => $instance,
        'events' => $events,
    );
    if ($userId > 0) {
        $payload['user_id'] = (string) $userId;
    }
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($body)) {
        return null;
    }
    $base = !empty($config['debug'])
        ? 'https://www.google-analytics.com/debug/mp/collect'
        : 'https://www.google-analytics.com/mp/collect';
    $url = $base
        . '?firebase_app_id=' . rawurlencode($stream['app_id'])
        . '&api_secret=' . rawurlencode($stream['secret']);
    return array('url' => $url, 'body' => $body);
}

function ga4_redact(string $text): string
{
    $text = preg_replace('/api_secret=[^&\s]+/', 'api_secret=redacted', $text) ?? $text;
    $text = preg_replace('/https?:\/\/\S+/', '[url]', $text) ?? $text;
    $text = str_replace(array("\r", "\n"), ' ', $text);
    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, 180, 'UTF-8');
    }
    return substr($text, 0, 180);
}

function ga4_problem_text(int $status, string $body, bool $debug): string
{
    if ($debug && $status === 200) {
        $json = json_decode($body, true);
        if (!is_array($json)) {
            return 'debug response unreadable';
        }
        $messages = $json['validationMessages'] ?? array();
        if (!is_array($messages) || $messages === array()) {
            return '';
        }
        $first = $messages[0];
        if (!is_array($first)) {
            return 'validation';
        }
        $text = (string) ($first['description'] ?? $first['validationCode'] ?? 'validation');
        return ga4_redact($text);
    }
    if ($status === 200 || $status === 204) {
        return '';
    }
    return 'http=' . $status;
}

/**
 * @return array{status: int, errno: int, body: string}
 */
function ga4_post(string $url, string $body): array
{
    if (!function_exists('curl_init')) {
        return array('status' => 0, 'errno' => -1, 'body' => '');
    }
    $ch = curl_init($url);
    if ($ch === false) {
        return array('status' => 0, 'errno' => -1, 'body' => '');
    }
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
    curl_setopt($ch, CURLOPT_TIMEOUT, 2);
    curl_setopt($ch, CURLOPT_USERAGENT, 'mgw2');
    $response = curl_exec($ch);
    $errno = curl_errno($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return array(
        'status' => $status,
        'errno' => $errno,
        'body' => is_string($response) ? $response : '',
    );
}

/**
 * @param list<array<string, mixed>> $queue
 * @param array<string, mixed> $config
 */
function ga4_deliver(array $queue, array $config, ?callable $post = null): void
{
    if ($post === null) {
        $post = 'ga4_post';
    }
    $groups = array();
    foreach ($queue as $item) {
        if (!is_array($item)) {
            continue;
        }
        $key = (string) ($item['platform'] ?? '') . "\n"
            . (string) ($item['instance'] ?? '') . "\n"
            . (string) ($item['user_id'] ?? 0);
        $groups[$key][] = $item;
    }
    foreach ($groups as $items) {
        foreach (array_chunk($items, 25) as $chunk) {
            $built = ga4_http_request($chunk, $config);
            if ($built === null) {
                $platform = (string) ($chunk[0]['platform'] ?? '');
                app_log('ga4', 'skip unconfigured platform=' . $platform);
                continue;
            }
            try {
                $result = $post($built['url'], $built['body']);
            } catch (Throwable $e) {
                app_log('ga4', 'post failed exception');
                continue;
            }
            $status = is_array($result) ? (int) ($result['status'] ?? 0) : 0;
            $errno = is_array($result) ? (int) ($result['errno'] ?? 0) : 0;
            $responseBody = is_array($result) ? (string) ($result['body'] ?? '') : '';
            $problem = ga4_problem_text($status, $responseBody, !empty($config['debug']));
            if ($problem === '' && $errno === 0 && $status !== 0) {
                continue;
            }
            if ($problem === '') {
                $problem = 'http=' . $status . ' errno=' . $errno;
            }
            app_log('ga4', 'post failed ' . ga4_redact($problem));
        }
    }
}

/**
 * Esemény a kérés végére. $userId 0: nincs user_id a payloadban.
 * Hibás név naplóz. Hiányzó GA fejléc nem.
 *
 * @param array<mixed> $params
 */
function ga4_event(string $name, array $params = array(), int $userId = 0): void
{
    if (!ga4_event_name_ok($name)) {
        app_log('ga4', 'invalid event name');
        return;
    }
    $platform = ga4_request_platform();
    $instance = ga4_request_instance();
    if (($platform === '' || $instance === '') && $userId > 0) {
        $stored = ga4_client_load($userId);
        if ($stored !== null) {
            $platform = $stored['platform'];
            $instance = $stored['instance'];
        }
    }
    if ($platform === '' || $instance === '') {
        return;
    }
    if (!isset($GLOBALS['ga4_queue']) || !is_array($GLOBALS['ga4_queue'])) {
        $GLOBALS['ga4_queue'] = array();
    }
    if (count($GLOBALS['ga4_queue']) >= 100) {
        app_log('ga4', 'queue full');
        return;
    }
    $GLOBALS['ga4_queue'][] = array(
        'platform' => $platform,
        'instance' => $instance,
        'user_id' => $userId > 0 ? $userId : 0,
        'name' => $name,
        'params' => ga4_params($params, ga4_request_session()),
        'timestamp_micros' => (int) floor(microtime(true) * 1000000),
    );
}

/**
 * Esemény, ami a kérést nem döntheti el. Hibás név, hiányzó fejléc és
 * a küldés hibája is itt marad.
 *
 * @param array<mixed> $params
 */
function ga4_track(string $name, array $params = array(), int $userId = 0): void
{
    try {
        ga4_event($name, $params, $userId);
    } catch (Throwable $e) {
        app_log('ga4', 'track failed');
    }
}

/** Bevétel. A value a pénznem egész egysége, az Apple-nél a milliunit ezredrésze. */
function ga4_money(string $name, int $userId, string $productId, string $currency, int|float $value, string $transactionId, string $store, bool $withValue): void
{
    try {
        ga4_money_queue($name, $userId, $productId, $currency, $value, $transactionId, $store, $withValue);
    } catch (Throwable $e) {
        app_log('ga4', 'money failed');
    }
}

function ga4_money_queue(string $name, int $userId, string $productId, string $currency, int|float $value, string $transactionId, string $store, bool $withValue): void
{
    if ($userId < 1 || $productId === '' || !ga4_event_name_ok($name)) {
        return;
    }
    $params = array(
        'item_id' => $productId,
        'store' => $store,
    );
    if ($withValue) {
        $params['value'] = $value;
    }
    $currency = strtoupper($currency);
    if (preg_match('/^[A-Z]{3}$/', $currency) === 1) {
        $params['currency'] = $currency;
    }
    if ($transactionId !== '') {
        $params['transaction_id'] = $transactionId;
    }
    ga4_track($name, $params, $userId);
}

/** Az init díj purchase, a megújítás renewal. A könyvelés ettől független. */
function ga4_purchase(int $userId, string $productId, string $currency, int|float $value, string $transactionId, string $store, string $kind = 'init'): void
{
    ga4_money($kind === 'renew' ? 'renewal' : 'purchase', $userId, $productId, $currency, $value, $transactionId, $store, true);
}

function ga4_refund(int $userId, string $productId, string $currency, int|float $value, string $transactionId, string $store): void
{
    ga4_money('refund', $userId, $productId, $currency, $value, $transactionId, $store, $value > 0);
}

function ga4_subscription_cancel(int $userId, string $productId, string $store): void
{
    try {
        if ($userId < 1) {
            return;
        }
        $params = array('store' => $store);
        if ($productId !== '') {
            $params['item_id'] = $productId;
        }
        ga4_track('subscription_cancel', $params, $userId);
    } catch (Throwable $e) {
        app_log('ga4', 'cancel failed');
    }
}

function ga4_flush(?callable $post = null): void
{
    try {
        if ($post === null && defined('MGW2_TEST_CAPTURE') && MGW2_TEST_CAPTURE) {
            $GLOBALS['ga4_queue'] = array();
            return;
        }
        $queue = $GLOBALS['ga4_queue'] ?? array();
        $GLOBALS['ga4_queue'] = array();
        if (!is_array($queue) || $queue === array()) {
            return;
        }
        ga4_deliver($queue, ga4_config(), $post);
    } catch (Throwable $e) {
        $GLOBALS['ga4_queue'] = array();
        app_log('ga4', 'flush failed');
    }
}

register_shutdown_function(static function (): void {
    ga4_flush();
});
