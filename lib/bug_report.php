<?php
/**
 * Hibajelentés. A ducitars_logs.mgw2_bug_report táblát kézzel kell
 * létrehozni. A kód nem futtat DDL-t. Az írás a masteren megy.
 * A session tokent nem olvassa. A user_id csak tárolt mező.
 */

require_once __DIR__ . '/shard_tables.php';

const BUG_REPORT_MESSAGE_ERROR = 'Írd le röviden, mi történt.';
const BUG_REPORT_MESSAGE_LENGTH_ERROR = 'A leírás legfeljebb 2000 karakter lehet.';
const BUG_REPORT_USER_ERROR = 'Érvénytelen felhasználóazonosító.';
const BUG_REPORT_FIELD_ERROR = 'Érvénytelen hibajelentés.';
const BUG_REPORT_REQUEST_ERROR = 'Érvénytelen kérés.';
const BUG_REPORT_SERVER_ERROR = 'A hibajelentést most nem sikerült elküldeni.';
const BUG_REPORT_SCREENSHOT_MAX = 7000000;

/**
 * A mezők sorrendje a tábla és a levél sorrendje. A message és a
 * user_id külön van: a message TEXT, a user_id mediumint vagy NULL.
 *
 * @return array<string, array{max: int, text?: bool, enum?: list<string>, bytes?: bool, battery?: bool, path?: bool}>
 */
function bug_report_specs(): array
{
    $flag = array('true', 'false');
    return array(
        'platform' => array('max' => 16, 'enum' => array('android', 'ios', 'web')),
        'app_build' => array('max' => 16),
        'app_version' => array('max' => 32),
        'native_build' => array('max' => 16),
        'app_id' => array('max' => 128),
        'built_at' => array('max' => 64),
        'manufacturer' => array('max' => 64),
        'model' => array('max' => 64),
        'os_version' => array('max' => 32),
        'android_sdk' => array('max' => 8),
        'ios_version' => array('max' => 8),
        'is_virtual' => array('max' => 8, 'enum' => $flag),
        'webview_version' => array('max' => 32),
        'mem_used' => array('max' => 16, 'bytes' => true),
        'battery_level' => array('max' => 8, 'battery' => true),
        'is_charging' => array('max' => 8, 'enum' => $flag),
        'device_id' => array('max' => 64),
        'language_tag' => array('max' => 32),
        'page' => array('max' => 255, 'path' => true),
        'user_agent' => array('max' => 512),
        'language' => array('max' => 32),
        'timezone' => array('max' => 64),
        'screen' => array('max' => 32),
        'viewport' => array('max' => 32),
        'orientation' => array('max' => 32),
        'online' => array('max' => 8, 'enum' => $flag),
        'visibility' => array('max' => 16),
        'cpu_cores' => array('max' => 8),
        'device_memory' => array('max' => 8),
        'touch_points' => array('max' => 8),
        'network_type' => array('max' => 16),
        'network_downlink' => array('max' => 16),
        'network_rtt' => array('max' => 16),
        'save_data' => array('max' => 8, 'enum' => $flag),
        'logged_in' => array('max' => 8, 'enum' => $flag),
        'recent_errors' => array('max' => 4000, 'text' => true),
    );
}

/**
 * @return list<string>
 */
function bug_report_field_names(): array
{
    return array_keys(bug_report_specs());
}

function bug_report_len(string $text): int
{
    if (function_exists('mb_strlen')) {
        $length = mb_strlen($text, 'UTF-8');
        return $length === false ? strlen($text) : $length;
    }
    $count = preg_match_all('/./u', $text);
    return $count === false ? strlen($text) : $count;
}

function bug_report_has_letter(string $text): bool
{
    return preg_match('/\p{L}/u', $text) === 1;
}

function bug_report_fits(string $text, int $max, bool $varchar): bool
{
    if (bug_report_len($text) > $max) {
        return false;
    }
    if ($varchar && strlen(to_db_charset($text)) > $max) {
        return false;
    }
    return true;
}

function bug_report_bytes(string $value): bool
{
    return preg_match('/^(?:0|[1-9][0-9]{0,15})$/', $value) === 1;
}

function bug_report_battery(string $value): bool
{
    return preg_match('/^(?:0(?:\.[0-9]{1,2})?|1(?:\.0{1,2})?)$/', $value) === 1;
}

/**
 * Üres string: null. Hibás, nem üres érték: false.
 */
function bug_report_user_id(string $value): int|false|null
{
    if ($value === '') {
        return null;
    }
    if (preg_match('/^[1-9][0-9]{0,7}$/', $value) !== 1) {
        return false;
    }
    $id = (int) $value;
    if ($id < 1 || $id > 16777215) {
        return false;
    }
    return $id;
}

/**
 * Üres nyers törzs helyett a $_POST (az admin űrlap már kiolvasta a bemenetet).
 * Hibás JSON vagy JSON-tömb: 400.
 *
 * @param array<mixed> $post
 * @return array{error: string, status: int}|array{json: array<mixed>}
 */
function bug_report_decode_body(string $raw, array $post): array
{
    if ($raw !== '') {
        $json = json_decode($raw, true);
        if (!is_array($json) || (array_is_list($json) && $json !== array())) {
            return array('error' => BUG_REPORT_REQUEST_ERROR, 'status' => 400);
        }
        return array('json' => $json);
    }
    return array('json' => $post);
}

/**
 * @param array<mixed> $json
 * @return array{error: string, status: int}|array{value: string}
 */
function bug_report_message(array $json): array
{
    if (!array_key_exists('message', $json) || $json['message'] === null) {
        return array('error' => BUG_REPORT_MESSAGE_ERROR, 'status' => 400);
    }
    if (!is_string($json['message'])) {
        return array('error' => BUG_REPORT_FIELD_ERROR, 'status' => 400);
    }
    $text = trim($json['message']);
    if ($text === '' || !bug_report_has_letter($text)) {
        return array('error' => BUG_REPORT_MESSAGE_ERROR, 'status' => 400);
    }
    if (!bug_report_fits($text, 2000, false)) {
        return array('error' => BUG_REPORT_MESSAGE_LENGTH_ERROR, 'status' => 400);
    }
    return array('value' => $text);
}

/**
 * @param array<mixed> $json
 * @return array{error: string, status: int}|array{value: ?int}
 */
function bug_report_take_user(array $json): array
{
    if (!array_key_exists('user_id', $json) || $json['user_id'] === null) {
        return array('value' => null);
    }
    if (!is_string($json['user_id'])) {
        return array('error' => BUG_REPORT_USER_ERROR, 'status' => 400);
    }
    $id = bug_report_user_id(trim($json['user_id']));
    if ($id === false) {
        return array('error' => BUG_REPORT_USER_ERROR, 'status' => 400);
    }
    return array('value' => $id);
}

/**
 * @param array<mixed> $json
 * @param array{max: int, text?: bool, enum?: list<string>, bytes?: bool, battery?: bool, path?: bool} $spec
 * @return array{error: string, status: int}|array{value: string}
 */
function bug_report_take(array $json, string $key, array $spec): array
{
    if (!array_key_exists($key, $json) || $json[$key] === null) {
        return array('value' => '');
    }
    if (!is_string($json[$key])) {
        return array('error' => BUG_REPORT_FIELD_ERROR, 'status' => 400);
    }
    $text = trim($json[$key]);
    if (!bug_report_fits($text, (int) $spec['max'], empty($spec['text']))) {
        return array('error' => BUG_REPORT_FIELD_ERROR, 'status' => 400);
    }
    if ($text === '') {
        return array('value' => '');
    }
    if (isset($spec['enum']) && !in_array($text, $spec['enum'], true)) {
        return array('error' => BUG_REPORT_FIELD_ERROR, 'status' => 400);
    }
    if (!empty($spec['bytes']) && !bug_report_bytes($text)) {
        return array('error' => BUG_REPORT_FIELD_ERROR, 'status' => 400);
    }
    if (!empty($spec['battery']) && !bug_report_battery($text)) {
        return array('error' => BUG_REPORT_FIELD_ERROR, 'status' => 400);
    }
    if (!empty($spec['path']) && str_contains($text, '?')) {
        return array('error' => BUG_REPORT_FIELD_ERROR, 'status' => 400);
    }
    return array('value' => $text);
}

/**
 * Üres: nincs kép. JPEG nyers base64, data-URL és sortörés nélkül.
 * A bájtok nem kerülnek táblába és nem íródnak lemezre.
 *
 * @param array<mixed> $json
 * @return array{error: string, status: int}|array{value: string}
 */
function bug_report_screenshot(array $json): array
{
    if (!array_key_exists('screenshot', $json) || $json['screenshot'] === null) {
        return array('value' => '');
    }
    if (!is_string($json['screenshot'])) {
        return array('error' => BUG_REPORT_FIELD_ERROR, 'status' => 400);
    }
    $text = trim($json['screenshot']);
    if ($text === '') {
        return array('value' => '');
    }
    if (strlen($text) > BUG_REPORT_SCREENSHOT_MAX || preg_match('#^[A-Za-z0-9+/]+=*$#', $text) !== 1) {
        return array('error' => BUG_REPORT_FIELD_ERROR, 'status' => 400);
    }
    $bytes = base64_decode($text, true);
    if ($bytes === false || !str_starts_with($bytes, "\xFF\xD8\xFF")) {
        return array('error' => BUG_REPORT_FIELD_ERROR, 'status' => 400);
    }
    return array('value' => $text);
}

/**
 * Ismeretlen kulcs kimarad. A hiányzó opcionális mező üres string.
 *
 * @param array<mixed> $json
 * @return array{error: string, status: int}|array{user_id: ?int, message: string, fields: array<string, string>, screenshot: string}
 */
function bug_report_parse(array $json): array
{
    $message = bug_report_message($json);
    if (isset($message['error'])) {
        return $message;
    }
    $user = bug_report_take_user($json);
    if (isset($user['error'])) {
        return $user;
    }
    $fields = array();
    foreach (bug_report_specs() as $key => $spec) {
        $taken = bug_report_take($json, $key, $spec);
        if (isset($taken['error'])) {
            return $taken;
        }
        $fields[$key] = $taken['value'];
    }
    $shot = bug_report_screenshot($json);
    if (isset($shot['error'])) {
        return $shot;
    }
    return array(
        'user_id' => $user['value'],
        'message' => $message['value'],
        'fields' => $fields,
        'screenshot' => $shot['value'],
    );
}

function bug_report_now(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Y-m-d H:i:s');
}

function bug_report_h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * A táblázat mezői egy objektumban, a levél végén másoláshoz.
 *
 * @param array<string, string> $fields
 * @return array<string, string>
 */
function bug_report_payload(string $when, ?int $userId, string $message, array $fields, string $screenshot = ''): array
{
    $payload = array(
        'reported_at' => $when,
        'user_id' => $userId === null ? '' : (string) $userId,
        'message' => $message,
    );
    foreach (bug_report_field_names() as $name) {
        $payload[$name] = $fields[$name] ?? '';
    }
    $payload['screenshot'] = $screenshot === '' ? '' : 'csatolva';
    return $payload;
}

/**
 * @param array<string, string> $fields
 */
function bug_report_json(string $when, ?int $userId, string $message, array $fields, string $screenshot = ''): string
{
    $json = json_encode(
        bug_report_payload($when, $userId, $message, $fields, $screenshot),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    return is_string($json) ? $json : '{}';
}

/**
 * @param array<string, string> $fields
 * @return array{subject: string, body: string}
 */
function bug_report_mail(string $when, ?int $userId, string $message, array $fields, string $screenshot = ''): array
{
    $rows = array(
        array('reported_at', $when, false),
        array('user_id', $userId === null ? '' : (string) $userId, false),
        array('message', $message, true),
    );
    foreach (bug_report_field_names() as $name) {
        $rows[] = array($name, $fields[$name] ?? '', $name === 'recent_errors');
    }
    $rows[] = array('screenshot', $screenshot === '' ? '' : 'csatolva', false);
    $html = '<p>Új hibajelentés érkezett.</p>'
        . '<table cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;font-size:14px;line-height:1.45;">'
        . '<thead><tr>'
        . '<th align="left" style="padding:8px 10px;border-bottom:2px solid #1f4b99;width:180px;">Mező</th>'
        . '<th align="left" style="padding:8px 10px;border-bottom:2px solid #1f4b99;">Érték</th>'
        . '</tr></thead><tbody>';
    foreach ($rows as $row) {
        $value = $row[1];
        $cell = $value === ''
            ? '<span style="color:#999;">—</span>'
            : ($row[2] ? nl2br(bug_report_h($value), false) : bug_report_h($value));
        $html .= '<tr>'
            . '<td style="padding:8px 10px;border-bottom:1px solid #e6e6e6;vertical-align:top;color:#555;">' . bug_report_h($row[0]) . '</td>'
            . '<td style="padding:8px 10px;border-bottom:1px solid #e6e6e6;vertical-align:top;">' . $cell . '</td>'
            . '</tr>';
    }
    $html .= '</tbody></table>'
        . '<p style="margin:16px 0 8px;">JSON:</p>'
        . '<pre style="white-space:pre-wrap;font-family:Consolas,monospace;font-size:12px;line-height:1.4;background:#f6f8fb;padding:12px;border:1px solid #e6e6e6;">'
        . bug_report_h(bug_report_json($when, $userId, $message, $fields, $screenshot))
        . '</pre>';
    $subject = 'Hibajelentés';
    $platform = $fields['platform'] ?? '';
    if ($platform !== '') {
        $subject .= ' – ' . $platform;
    }
    if ($userId !== null) {
        $subject .= ' – ' . $userId;
    }
    return array(
        'subject' => str_replace(array("\r", "\n"), '', $subject),
        'body' => $html,
    );
}

function bug_report_insert_sql(string $logsDb): string
{
    $columns = array_merge(array('reported_at', 'user_id', 'message'), bug_report_field_names());
    $quoted = array();
    foreach ($columns as $column) {
        $quoted[] = '`' . $column . '`';
    }
    $marks = implode(', ', array_fill(0, count($columns), '?'));
    return 'INSERT INTO `' . $logsDb . '`.`mgw2_bug_report` (' . implode(', ', $quoted) . ') VALUES (' . $marks . ')';
}

/**
 * @param list<int|string|null> $values
 */
function bug_report_bind(mysqli_stmt $stmt, string $types, array $values): bool
{
    if ($types === '') {
        return true;
    }
    $bind = array($types);
    foreach ($values as $index => $value) {
        $bind[] = &$values[$index];
    }
    return call_user_func_array(array($stmt, 'bind_param'), $bind);
}

/**
 * @param list<int|string|null> $params
 */
function bug_report_exec(string $sql, string $types, array $params): void
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        app_log('bug_report', 'prepare errno=' . $db->errno);
        json_response(array('success' => false, 'error' => BUG_REPORT_SERVER_ERROR), 500);
    }
    if (!bug_report_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        app_log('bug_report', 'exec errno=' . $errno);
        json_response(array('success' => false, 'error' => BUG_REPORT_SERVER_ERROR), 500);
    }
    $stmt->close();
}

/**
 * @param array{user_id: ?int, message: string, fields: array<string, string>, screenshot: string} $parsed
 */
function bug_report_deliver(array $parsed): void
{
    $logsDb = defined('DB_LOGS_DBNAME') ? shard_safe_db_name((string) DB_LOGS_DBNAME) : null;
    if ($logsDb === null) {
        app_log('bug_report', 'logs db');
        json_response(array('success' => false, 'error' => BUG_REPORT_SERVER_ERROR), 500);
    }
    $when = bug_report_now();
    $params = array($when, $parsed['user_id'], to_db_charset($parsed['message']));
    $types = 'sis';
    foreach (bug_report_field_names() as $name) {
        $params[] = to_db_charset($parsed['fields'][$name]);
        $types .= 's';
    }
    bug_report_exec(bug_report_insert_sql($logsDb), $types, $params);
    $shot = $parsed['screenshot'];
    $mail = bug_report_mail($when, $parsed['user_id'], $parsed['message'], $parsed['fields'], $shot);
    $to = defined('SPAM_ALERT_EMAIL') ? trim((string) SPAM_ALERT_EMAIL) : '';
    $sent = false;
    if ($to !== '') {
        if ($shot === '') {
            $sent = send_site_mail($to, $mail['subject'], $mail['body'], true);
        } else {
            $decoded = base64_decode($shot, true);
            $bytes = is_string($decoded) ? $decoded : '';
            $sent = $bytes !== '' && send_site_mail($to, $mail['subject'], $mail['body'], true, '', $bytes, 'screenshot.jpg', 'image/jpeg');
        }
    }
    if (!$sent) {
        app_log('bug_report', 'mail');
    }
    json_response(array('success' => true), 200);
}
