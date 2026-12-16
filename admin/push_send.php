<?php
/**
 * Egy push próbaküldése. Basic Auth. Nem ír levelet és nem naplóz eseményt.
 * A fogadó tokenje érvénytelenül törlődhet, ahogy éles küldéskor is.
 */

$raw = file_get_contents('php://input');
$meta = json_decode(is_string($raw) ? $raw : '', true);
if (!is_array($meta)) {
    $meta = array();
}

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('push_send');
require_once __DIR__ . '/../lib/push_test.php';
require_once __DIR__ . '/../lib/badge_push.php';

require_admin_basic_auth();

header('Content-Type: application/json; charset=utf-8');

/**
 * @param array<string, mixed> $payload
 */
function push_send_out(int $status, array $payload): void
{
    echo json_encode(array(
        'status' => $status,
        'body' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

$catalog = require __DIR__ . '/catalog.php';
$push = isset($catalog['push']) && is_array($catalog['push']) ? $catalog['push'] : array();
$tool = isset($meta['tool']) ? (string) $meta['tool'] : '';
$spec = push_test_spec();
if (!isset($push[$tool], $spec[$tool])) {
    push_send_out(404, array('success' => false, 'error' => 'Ismeretlen push'));
}

$fields = isset($meta['fields']) && is_array($meta['fields']) ? $meta['fields'] : array();
$form = $push[$tool];
$values = array();
foreach ($form['fields'] as $field) {
    $name = (string) $field['name'];
    $values[$name] = isset($fields[$name]) ? trim((string) $fields[$name]) : '';
    if ($values[$name] === '') {
        push_send_out(400, array('success' => false, 'error' => 'Hiányzó mező: ' . (string) $field['label']));
    }
}

$recipient = badge_parse_id($values['recipient_id'] ?? '');
if ($recipient === null) {
    push_send_out(400, array('success' => false, 'error' => 'Érvénytelen fogadó'));
}
$sender = 0;
if ($spec[$tool]['sender']) {
    $sender = badge_parse_id($values['sender_id'] ?? '');
    if ($sender === null) {
        push_send_out(400, array('success' => false, 'error' => 'Érvénytelen küldő'));
    }
}
$extra = push_test_extra($tool, $values[$spec[$tool]['extra']] ?? '');
if (isset($extra['error'])) {
    push_send_out(400, array('success' => false, 'error' => $extra['error']));
}

$storedName = '';
if ($spec[$tool]['name']) {
    $storedName = push_send_member_name($sender);
    if ($storedName === false) {
        push_send_out(500, array('success' => false, 'error' => 'A küldő nem olvasható'));
    }
    if ($storedName === null) {
        push_send_out(400, array('success' => false, 'error' => 'Nincs ilyen küldő'));
    }
}

$subscription = '';
if ($spec[$tool]['subscription']) {
    $subscription = push_send_subscription($recipient);
    if ($subscription === false) {
        push_send_out(500, array('success' => false, 'error' => 'A fogadó előfizetése nem olvasható'));
    }
}

$alertOn = true;
$column = push_test_column($tool);
if ($column !== null) {
    $flag = push_send_push_flag($recipient, $column);
    if ($flag === false) {
        push_send_out(500, array('success' => false, 'error' => 'A fogadó kapcsolója nem olvasható'));
    }
    if ($flag === null) {
        push_send_out(400, array('success' => false, 'error' => 'Nincs ilyen fogadó'));
    }
    $alertOn = $flag === 'yes';
}

$now = (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Y-m-d H:i:s');
$planned = push_test_steps(
    $tool,
    $recipient,
    $sender,
    push_test_display_name($tool, $storedName),
    $subscription,
    $now,
    $extra['value'],
    $alertOn
);
if (isset($planned['error'])) {
    push_send_out(400, array('success' => false, 'error' => $planned['error']));
}

$token = badge_push_read_token($recipient);
foreach ($planned['steps'] as $step) {
    if ($step['silent']) {
        badge_push_silent($recipient, $step['navigation']);
    } else {
        badge_push_deliver($recipient, $step['navigation'], $step['alert'], $step['title'], $step['body']);
    }
}

$tokenState = 'nincs';
if ($token === null) {
    $tokenState = 'hiba';
} elseif ($token !== '') {
    $tokenState = 'van';
}

push_send_out(200, array(
    'success' => true,
    'token' => $tokenState,
    'steps' => $planned['steps'],
));

function push_send_member_name(int $id): string|null|false
{
    $stmt = db()->prepare('SELECT name FROM members WHERE id = ? LIMIT 1');
    if ($stmt === false) {
        app_log('push_send', 'name prepare errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) {
        app_log('push_send', 'name execute errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!is_array($row)) {
        return null;
    }
    return (string) ($row['name'] ?? '');
}

/** A members_datas nagy tábla, a replikán. Üres sor: nincs előfizetés. */
function push_send_subscription(int $id): string|false
{
    $stmt = db(true)->prepare('SELECT subscription_time FROM members_datas WHERE id = ? LIMIT 1');
    if ($stmt === false) {
        app_log('push_send', 'subscription prepare errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) {
        app_log('push_send', 'subscription execute errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!is_array($row)) {
        return '';
    }
    return (string) ($row['subscription_time'] ?? '');
}

/**
 * A fogadó push kapcsolója. false: olvasási hiba. null: nincs ilyen tag.
 * Hiányzó adattábla vagy ismeretlen státusz: no, látható értesítés nélkül.
 */
function push_send_push_flag(int $id, string $column): string|null|false
{
    $stmt = db()->prepare('SELECT status FROM members WHERE id = ? LIMIT 1');
    if ($stmt === false) {
        app_log('push_send', 'status prepare errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) {
        app_log('push_send', 'status execute errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $member = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!is_array($member)) {
        return null;
    }
    $table = push_test_datas_table((string) ($member['status'] ?? ''));
    if ($table === null) {
        return 'no';
    }
    $flag = db(true)->prepare('SELECT ' . $column . ' AS flag FROM ' . $table . ' WHERE id = ? LIMIT 1');
    if ($flag === false) {
        app_log('push_send', 'flag prepare errno=' . db()->errno);
        return false;
    }
    $flag->bind_param('i', $id);
    if (!$flag->execute()) {
        app_log('push_send', 'flag execute errno=' . $flag->errno);
        $flag->close();
        return false;
    }
    $row = $flag->get_result()->fetch_assoc();
    $flag->close();
    if (!is_array($row)) {
        return 'no';
    }
    return (string) ($row['flag'] ?? '') === 'yes' ? 'yes' : 'no';
}
