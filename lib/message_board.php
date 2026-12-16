<?php
/**
 * Üzenőfal: a legfrissebb lap, a jelenlévők, a hozzászólás és a jelentés.
 * A lap 20 sor. A szerver 21-et kér, a 21. csak a has_more.
 * Minden olvasás és írás a masteren megy. A replika késése elrejtené
 * a friss hozzászólást és a friss jelenlétet.
 */

require_once __DIR__ . '/messages_send.php';
require_once __DIR__ . '/messages_search.php';
require_once __DIR__ . '/profile_report.php';
require_once __DIR__ . '/photo_url.php';
require_once __DIR__ . '/badge_push.php';

const MESSAGE_BOARD_PAGE_SIZE = 20;

/** A tárolt szöveg felső határa, bájtban, latin2 után. */
const MESSAGE_BOARD_TEXT_MAX = 10000;

/** A mysqli 'i' kötés felső határa. A fal id-i bőven alatta vannak. */
const MESSAGE_BOARD_ID_MAX = 2147483647;

const MESSAGE_BOARD_ADMIN_ID = 100001;

const MESSAGE_BOARD_EMPTY_ERROR = 'Üres a hozzászólás!';

const MESSAGE_BOARD_WRITE_BLOCKED_ERROR = 'Sajnos jelenleg nem írhatsz az üzenőfalra.';

const MESSAGE_BOARD_REASON_ERROR = 'Írd le röviden, miért jelented a hozzászólást.';

const MESSAGE_BOARD_PARENT_MISSING = 'A válaszolt hozzászólás nem található';

const MESSAGE_BOARD_MISSING = 'A hozzászólás nem található';

const MESSAGE_BOARD_NAV_WALL = '/profilom/uzenofal';

const MESSAGE_BOARD_NAV_ONLINE = '/profilom/uzenofal/online';

/**
 * @return list<int>
 */
function message_board_blocked_writers(): array
{
    return array(1840082, 1753370);
}

function message_board_writer_blocked(int $memberId): bool
{
    return in_array($memberId, message_board_blocked_writers(), true);
}

function message_board_fail(string $message): never
{
    app_log('message_board', $message);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * @return array<string, mixed>
 */
function message_board_json(): array
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && $raw !== '') {
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            json_response(array('success' => false, 'error' => 'Érvénytelen kérés'), 400);
        }
        return $json;
    }
    return is_array($_POST) ? $_POST : array();
}

function message_board_now(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest'));
}

/** Pozitív egész a mysqli kötés határáig. A 0 és a vezető nulla hibás. */
function message_board_parse_id(mixed $value): ?int
{
    if (is_int($value)) {
        $text = (string) $value;
    } elseif (is_string($value)) {
        $text = trim($value);
    } else {
        return null;
    }
    if (preg_match('/^[1-9][0-9]*$/', $text) !== 1) {
        return null;
    }
    if (strlen($text) > 10) {
        return null;
    }
    $id = (int) $text;
    if ($id < 1 || $id > MESSAGE_BOARD_ID_MAX) {
        return null;
    }
    return $id;
}

/**
 * Hiányzó, üres vagy 0: a legfrissebb lap. Hibás érték: null.
 */
function message_board_parse_before(mixed $value, bool $present): ?int
{
    if (!$present || $value === null) {
        return 0;
    }
    if (is_string($value)) {
        $value = trim($value);
    }
    if ($value === '' || $value === 0 || $value === '0') {
        return 0;
    }
    return message_board_parse_id($value);
}

/** Smiley, HTML-escape, ékezet, majd az emoji entitás. Üres szöveg: null. */
function message_board_store_text(string $text): ?string
{
    $text = trim($text);
    if ($text === '') {
        return null;
    }
    $text = htmlspecialchars(mail_text_smileys($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $text = mail_send_entities(mail_send_hungarian($text));
    if (strlen($text) >= 2 && substr($text, -2) === '\\\\') {
        $text = substr($text, 0, -2);
    }
    $latin = to_db_charset($text);
    if ($latin === '') {
        return null;
    }
    if (strlen($latin) > MESSAGE_BOARD_TEXT_MAX) {
        $latin = substr($latin, 0, MESSAGE_BOARD_TEXT_MAX);
    }
    return $latin;
}

function message_board_linkify(string $text): string
{
    $linked = preg_replace(
        '~https?://[^\s<"]+~i',
        '<a href="$0" target="_blank" rel="nofollow">$0</a>',
        $text
    );
    return is_string($linked) ? $linked : $text;
}

/** Emoji, [b] [u] [i], link és sortörés. A [url] jelölésnél nincs automatikus link. */
function message_board_display_text(string $latin): string
{
    $text = mail_text_body($latin);
    if (stripos($latin, '[url') === false) {
        $text = message_board_linkify($text);
    }
    return nl2br($text, false);
}

function message_board_marital(string $status, string $gender): string
{
    $status = messages_thread_marital_status($status, $gender);
    if ($status === 'külön él házastársától') {
        return 'külön élő';
    }
    return $status;
}

function message_board_time(mixed $value): ?string
{
    if (!is_string($value) || $value === '' || str_starts_with($value, '0000-00-00')) {
        return null;
    }
    return $value;
}

/**
 * A tiltott szülő nem látszik: a parent_id 0, a név és az idő null.
 *
 * @param array<string, mixed> $row
 * @param array<int, true> $banned
 * @return array{parent_id: int, parent_name: string|null, parent_date: string|null}
 */
function message_board_parent(array $row, array $banned): array
{
    $hidden = array('parent_id' => 0, 'parent_name' => null, 'parent_date' => null);
    $parentId = (int) ($row['pre_id'] ?? 0);
    $parentUser = (int) ($row['parent_user_id'] ?? 0);
    if ($parentId < 1 || $parentUser < 1 || isset($banned[$parentUser])) {
        return $hidden;
    }
    $name = $row['parent_name'] ?? null;
    return array(
        'parent_id' => $parentId,
        'parent_name' => $name === null || $name === '' ? null : from_db_charset((string) $name),
        'parent_date' => message_board_time($row['parent_date'] ?? null),
    );
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function message_board_person(array $row): array
{
    $userId = (int) ($row['user_id'] ?? 0);
    $gender = from_db_charset((string) ($row['gender'] ?? ''));
    $marital = from_db_charset((string) ($row['marital_status'] ?? ''));
    $city = $row['city'] ?? null;
    $cityIn = $row['city_in'] ?? null;
    return array(
        'user_id' => $userId,
        'name' => from_db_charset((string) ($row['name'] ?? '')),
        'status' => (string) ($row['status'] ?? ''),
        'gender' => $gender,
        'age' => messages_thread_age($row['age'] ?? null),
        'marital_status' => message_board_marital($marital, $gender),
        'city' => $city === null || $city === '' ? null : from_db_charset((string) $city),
        'city_in' => $cityIn === null || $cityIn === '' ? null : from_db_charset((string) $cityIn),
        'is_vip' => (int) ($row['is_vip'] ?? 0) === 1,
        'is_vip_plus' => (int) ($row['is_vip_plus'] ?? 0) === 1,
        'system_admin' => $userId === MESSAGE_BOARD_ADMIN_ID,
    );
}

/**
 * @param array<string, mixed> $row
 * @param array<int, true> $banned
 * @return array<string, mixed>
 */
function message_board_card(array $row, int $viewerId, array $banned): array
{
    $person = message_board_person($row);
    $parent = message_board_parent($row, $banned);
    return array(
        'id' => (int) ($row['id'] ?? 0),
        'user_id' => $person['user_id'],
        'name' => $person['name'],
        'status' => $person['status'],
        'gender' => $person['gender'],
        'age' => $person['age'],
        'marital_status' => $person['marital_status'],
        'city' => $person['city'],
        'city_in' => $person['city_in'],
        'online' => (int) ($row['is_online'] ?? 0) === 1,
        'has_photo' => (int) ($row['has_photo'] ?? 0) === 1,
        'photo' => photo_missing_url(),
        'is_vip' => $person['is_vip'],
        'is_vip_plus' => $person['is_vip_plus'],
        'system_admin' => $person['system_admin'],
        'text' => message_board_display_text((string) ($row['message'] ?? '')),
        'date_added' => message_board_time(isset($row['date_added']) ? (string) $row['date_added'] : null),
        'parent_id' => $parent['parent_id'],
        'parent_name' => $parent['parent_name'],
        'parent_date' => $parent['parent_date'],
        'mine' => (int) ($row['user_id'] ?? 0) === $viewerId,
    );
}

/**
 * @param list<array<string, mixed>> $rows
 * @return array{results: list<array<string, mixed>>, has_more: bool}
 */
function message_board_page(array $rows): array
{
    $more = count($rows) > MESSAGE_BOARD_PAGE_SIZE;
    if ($more) {
        $rows = array_slice($rows, 0, MESSAGE_BOARD_PAGE_SIZE);
    }
    return array('results' => $rows, 'has_more' => $more);
}

function message_board_h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * @return array{subject: string, body: string}
 */
function message_board_report_mail(
    int $reporterId,
    int $authorId,
    int $messageId,
    string $when,
    string $latin,
    string $reason
): array {
    $site = rtrim((string) SITE_URL, '/');
    $reporterUrl = $site . '/adatlap/' . $reporterId . '/';
    $authorUrl = $site . '/adatlap/' . $authorId . '/';
    $text = mail_text_plain($latin);
    $body = 'Jelentő: ' . message_board_h($reporterUrl) . '<br><br>'
        . 'Jelentett: ' . message_board_h($authorUrl) . '<br><br>'
        . 'Sorszám: ' . $messageId . '<br><br>'
        . 'Dátum: ' . message_board_h($when) . '<br><br>'
        . 'Üzenet:<br>' . nl2br(message_board_h($text), false) . '<br><br>'
        . 'Indoklás:<br>' . nl2br(message_board_h($reason), false);
    return array(
        'subject' => 'Üzenőfal jelentés: ' . $messageId,
        'body' => $body,
    );
}

function message_board_logs_db(): string
{
    $logs = defined('DB_LOGS_DBNAME') ? shard_safe_db_name((string) DB_LOGS_DBNAME) : null;
    if ($logs === null) {
        message_board_fail('logs db');
    }
    return $logs;
}

/**
 * @return array{0: string, 1: string}
 */
function message_board_contacts(int $memberId): array
{
    $db = defined('DB_CONTACTS_DBNAME') ? shard_safe_db_name((string) DB_CONTACTS_DBNAME) : null;
    $table = shard_contacts_table($memberId);
    if ($db === null || $table === null) {
        message_board_fail('contacts shard member=' . $memberId);
    }
    return array($db, $table);
}

function message_board_banned_sql(string $db, string $table): string
{
    return 'SELECT contact_id FROM `' . $db . '`.`' . $table . '` WHERE owner_id = ? AND contact_type = \'tiltott\'';
}

/**
 * A belső SELECT a lap. A tiltott szerző még a LIMIT előtt kimarad.
 * A $before igaz: csak a before_id-nál kisebb sorok.
 */
function message_board_list_sql(int $bannedCount, bool $before): string
{
    $online = (string) MESSAGES_SEARCH_ONLINE_SECONDS;
    $limit = (string) (MESSAGE_BOARD_PAGE_SIZE + 1);
    $where = '1 = 1';
    if ($bannedCount > 0) {
        $marks = implode(',', array_fill(0, $bannedCount, '?'));
        $where .= ' AND user_id NOT IN (' . $marks . ')';
    }
    if ($before) {
        $where .= ' AND id < ?';
    }
    return "SELECT
        mb.id AS id,
        mb.user_id AS user_id,
        mb.message AS message,
        mb.date_added AS date_added,
        mb.pre_id AS pre_id,
        m.name AS name,
        m.status AS status,
        m.gender AS gender,
        EXTRACT(YEAR FROM (FROM_DAYS(TO_DAYS(NOW()) - TO_DAYS(
            COALESCE(md.birthday, mda.birthday, mdh.birthday)
        )))) AS age,
        COALESCE(md.marital_status, mda.marital_status, mdh.marital_status) AS marital_status,
        CASE
            WHEN COALESCE(md.has_photo, mda.has_photo, mdh.has_photo) = 'yes' THEN 1
            ELSE 0
        END AS has_photo,
        city.nev AS city,
        IF(city.mn <> '', city.mn, CONCAT(city.nev, '-i')) AS city_in,
        CASE
            WHEN ol.sess_member_id IS NOT NULL OR olmgw.sess_member_id IS NOT NULL THEN 1
            ELSE 0
        END AS is_online,
        IF(COALESCE(md.subscription_time, mda.subscription_time, mdh.subscription_time) > NOW(), 1, 0) AS is_vip,
        IF(
            COALESCE(md.subscription_time, mda.subscription_time, mdh.subscription_time) > NOW()
            AND COALESCE(md.pay_vipplus_mode, mda.pay_vipplus_mode, mdh.pay_vipplus_mode) = 'yes',
            1, 0
        ) AS is_vip_plus,
        pre.user_id AS parent_user_id,
        pre.date_added AS parent_date,
        pm.name AS parent_name
    FROM (
        SELECT id, user_id, message, date_added, pre_id
        FROM message_board
        WHERE {$where}
        ORDER BY id DESC
        LIMIT {$limit}
    ) mb
    LEFT JOIN members m ON m.id = mb.user_id
    LEFT JOIN members_datas md ON md.id = m.id AND m.status = 'active'
    LEFT JOIN members_datas_archive mda ON mda.id = m.id AND m.status = 'deleted'
    LEFT JOIN members_datas_hibernated mdh ON mdh.id = m.id AND m.status = 'hibernated'
    LEFT JOIN city ON city.id = COALESCE(md.residence2, mda.residence2, mdh.residence2)
    LEFT JOIN (
        SELECT sess_member_id
        FROM users_online
        WHERE last_click_time > UNIX_TIMESTAMP() - {$online}
        GROUP BY sess_member_id
    ) ol ON ol.sess_member_id = m.id
    LEFT JOIN (
        SELECT sess_member_id
        FROM users_online_mgw
        WHERE last_click_time > UNIX_TIMESTAMP() - {$online}
        GROUP BY sess_member_id
    ) olmgw ON olmgw.sess_member_id = m.id
    LEFT JOIN message_board pre ON mb.pre_id <> 0 AND pre.id = mb.pre_id
    LEFT JOIN members pm ON pm.id = pre.user_id
    ORDER BY mb.id DESC";
}

function message_board_online_sql(string $logsDb): string
{
    $table = '`' . $logsDb . '`.`message_board_online`';
    return "SELECT
        mem.id AS user_id,
        mem.name AS name,
        mem.status AS status,
        mem.gender AS gender,
        EXTRACT(YEAR FROM (FROM_DAYS(TO_DAYS(NOW()) - TO_DAYS(
            COALESCE(md.birthday, mda.birthday, mdh.birthday)
        )))) AS age,
        COALESCE(md.marital_status, mda.marital_status, mdh.marital_status) AS marital_status,
        city.nev AS city,
        IF(city.mn <> '', city.mn, CONCAT(city.nev, '-i')) AS city_in,
        IF(COALESCE(md.subscription_time, mda.subscription_time, mdh.subscription_time) > NOW(), 1, 0) AS is_vip,
        IF(
            COALESCE(md.subscription_time, mda.subscription_time, mdh.subscription_time) > NOW()
            AND COALESCE(md.pay_vipplus_mode, mda.pay_vipplus_mode, mdh.pay_vipplus_mode) = 'yes',
            1, 0
        ) AS is_vip_plus
    FROM {$table} mbo
    JOIN members mem ON mem.id = mbo.member_id
    LEFT JOIN members_datas md ON md.id = mem.id AND mem.status = 'active'
    LEFT JOIN members_datas_archive mda ON mda.id = mem.id AND mem.status = 'deleted'
    LEFT JOIN members_datas_hibernated mdh ON mdh.id = mem.id AND mem.status = 'hibernated'
    LEFT JOIN city ON city.id = COALESCE(md.residence2, mda.residence2, mdh.residence2)
    WHERE mbo.last_update >= ?
    ORDER BY mbo.last_update DESC";
}

function message_board_presence_sql(string $logsDb): string
{
    return 'REPLACE INTO `' . $logsDb . '`.`message_board_online` (member_id, last_update) VALUES (?, ?)';
}

function message_board_presence_delete_sql(string $logsDb): string
{
    return 'DELETE FROM `' . $logsDb . '`.`message_board_online` WHERE last_update < ?';
}

/**
 * A két halmaz azonosító szerint. A sorrend nem számít.
 *
 * @param list<int> $before
 * @param list<int> $after
 */
function message_board_id_set_changed(array $before, array $after): bool
{
    $left = array_values(array_unique(array_map(static fn (int $id): int => $id, $before)));
    $right = array_values(array_unique(array_map(static fn (int $id): int => $id, $after)));
    sort($left);
    sort($right);
    return $left !== $right;
}

/**
 * A falon lévők, a küldő nélkül. A küldő a saját siker után tölti újra a lapot.
 *
 * @param list<int> $memberIds
 * @return list<int>
 */
function message_board_wall_targets(array $memberIds, int $senderId): array
{
    $targets = array();
    foreach ($memberIds as $memberId) {
        $id = (int) $memberId;
        if ($id < 1 || $id === $senderId || isset($targets[$id])) {
            continue;
        }
        $targets[$id] = $id;
    }
    return array_values($targets);
}

function message_board_present_sql(string $logsDb): string
{
    return 'SELECT member_id FROM `' . $logsDb . '`.`message_board_online` WHERE last_update >= ?';
}

function message_board_insert_sql(): string
{
    return 'INSERT INTO message_board (date_added, message, user_id, pre_id) VALUES (?, ?, ?, ?)';
}

function message_board_exists_sql(): string
{
    return 'SELECT id, user_id FROM message_board WHERE id = ? LIMIT 1';
}

function message_board_sender_name_sql(): string
{
    return 'SELECT name FROM members WHERE id = ? LIMIT 1';
}

/**
 * Látható válaszpush. A cím a válaszoló neve, a szöveg a saját hozzászólás.
 *
 * @return array{0: string, 1: string}
 */
function message_board_reply_copy(string $senderName): array
{
    $name = trim(from_db_charset($senderName));
    if ($name === '') {
        $name = 'Valaki';
    }
    return array($name, 'Válasz érkezett a saját üzenőfali hozzászólásra');
}

function message_board_report_sql(): string
{
    return 'SELECT id, user_id, message, date_added FROM message_board WHERE id = ? LIMIT 1';
}

/**
 * @param list<int|string> $values
 */
function message_board_bind(mysqli_stmt $stmt, string $types, array $values): bool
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
 * @param list<int|string> $params
 * @return list<array<string, mixed>>
 */
function message_board_rows(string $label, string $sql, string $types, array $params): array
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        message_board_fail($label . ' prepare errno=' . $db->errno);
    }
    if (!message_board_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        message_board_fail($label . ' exec errno=' . $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        message_board_fail($label . ' result errno=' . $errno);
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

/**
 * A push címzettlistája. Hiba esetén null, a hívó kihagyja a küldést,
 * a hozzászólás válasza ettől még sikeres marad.
 *
 * @param list<int|string> $params
 * @return list<array<string, mixed>>|null
 */
function message_board_rows_quiet(string $label, string $sql, string $types, array $params): ?array
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        app_log('message_board', $label . ' prepare errno=' . $db->errno);
        return null;
    }
    if (!message_board_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        app_log('message_board', $label . ' exec errno=' . $errno);
        return null;
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        app_log('message_board', $label . ' result errno=' . $errno);
        return null;
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

/**
 * @param list<int|string> $params
 */
function message_board_exec(string $label, string $sql, string $types, array $params): void
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        message_board_fail($label . ' prepare errno=' . $db->errno);
    }
    if (!message_board_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        message_board_fail($label . ' exec errno=' . $errno);
    }
    $stmt->close();
}

/**
 * @param list<int|string> $params
 */
function message_board_insert_id(string $label, string $sql, string $types, array $params): int
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        message_board_fail($label . ' prepare errno=' . $db->errno);
    }
    if (!message_board_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        message_board_fail($label . ' exec errno=' . $errno);
    }
    $id = (int) $stmt->insert_id;
    $stmt->close();
    if ($id < 1) {
        message_board_fail($label . ' insert id');
    }
    return $id;
}

function message_board_touch(int $memberId): void
{
    $logs = message_board_logs_db();
    $now = message_board_now();
    $stamp = $now->format('Y-m-d H:i:s');
    $cutoff = $now->modify('-5 minutes')->format('Y-m-d H:i:s');
    $before = message_board_present_ids($logs, $cutoff);
    message_board_exec('presence', message_board_presence_sql($logs), 'is', array($memberId, $stamp));
    message_board_exec('presence cleanup', message_board_presence_delete_sql($logs), 's', array($cutoff));
    $after = message_board_present_ids($logs, $cutoff);
    if (is_array($before) && is_array($after) && message_board_id_set_changed($before, $after)) {
        message_board_push_ids($after, MESSAGE_BOARD_NAV_ONLINE);
    }
}

/**
 * @return list<int>|null
 */
function message_board_present_ids(string $logsDb, string $cutoff): ?array
{
    $rows = message_board_rows_quiet('present', message_board_present_sql($logsDb), 's', array($cutoff));
    if ($rows === null) {
        return null;
    }
    $ids = array();
    foreach ($rows as $row) {
        $id = (int) ($row['member_id'] ?? 0);
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    return $ids;
}

/**
 * @param list<int> $memberIds
 */
function message_board_push_ids(array $memberIds, string $navigation): void
{
    $seen = array();
    foreach ($memberIds as $memberId) {
        $id = (int) $memberId;
        if ($id < 1 || isset($seen[$id])) {
            continue;
        }
        $seen[$id] = true;
        badge_push_silent($id, $navigation);
    }
}

function message_board_push_wall(int $senderId): void
{
    $logs = defined('DB_LOGS_DBNAME') ? shard_safe_db_name((string) DB_LOGS_DBNAME) : null;
    if ($logs === null) {
        app_log('message_board', 'wall push logs');
        return;
    }
    $cutoff = message_board_now()->modify('-5 minutes')->format('Y-m-d H:i:s');
    $ids = message_board_present_ids($logs, $cutoff);
    if ($ids === null) {
        return;
    }
    message_board_push_ids(message_board_wall_targets($ids, $senderId), MESSAGE_BOARD_NAV_WALL);
}

/** A megszólított hozzászólás szerzője. Saját válaszra és hibára nem megy ki. */
function message_board_push_reply(int $senderId, int $parentAuthorId): void
{
    if ($parentAuthorId < 1 || $parentAuthorId === $senderId) {
        return;
    }
    if (!badge_push_mail_allowed($parentAuthorId)) {
        return;
    }
    $rows = message_board_rows_quiet('reply name', message_board_sender_name_sql(), 'i', array($senderId));
    $raw = is_array($rows) && isset($rows[0]['name']) ? (string) $rows[0]['name'] : '';
    $copy = message_board_reply_copy($raw);
    badge_push_deliver($parentAuthorId, MESSAGE_BOARD_NAV_WALL, true, $copy[0], $copy[1]);
}

/**
 * @return array<int, true>
 */
function message_board_banned(int $memberId): array
{
    [$db, $table] = message_board_contacts($memberId);
    $rows = message_board_rows('banned', message_board_banned_sql($db, $table), 'i', array($memberId));
    $banned = array();
    foreach ($rows as $row) {
        $id = (int) ($row['contact_id'] ?? 0);
        if ($id > 0) {
            $banned[$id] = true;
        }
    }
    return $banned;
}

function message_board_list(int $memberId, int $beforeId): void
{
    message_board_touch($memberId);
    $banned = message_board_banned($memberId);
    $ids = array_keys($banned);
    $params = $ids;
    $types = str_repeat('i', count($ids));
    if ($beforeId > 0) {
        $params[] = $beforeId;
        $types .= 'i';
    }
    $rows = message_board_rows(
        'list',
        message_board_list_sql(count($ids), $beforeId > 0),
        $types,
        $params
    );
    $page = message_board_page($rows);
    $cards = array();
    $photoIds = array();
    foreach ($page['results'] as $row) {
        $cards[] = message_board_card($row, $memberId, $banned);
        $photoIds[] = (int) $row['user_id'];
    }
    $photos = messages_search_photo_urls($memberId, $photoIds, false, 'thumb250');
    foreach ($cards as $index => $card) {
        $userId = (int) $card['user_id'];
        if (isset($photos[$userId])) {
            $cards[$index]['photo'] = $photos[$userId];
        }
    }
    json_response(array(
        'success' => true,
        'results' => $cards,
        'has_more' => $page['has_more'],
    ));
}

function message_board_online_list(): void
{
    $logs = message_board_logs_db();
    $cutoff = message_board_now()->modify('-5 minutes')->format('Y-m-d H:i:s');
    $rows = message_board_rows('online', message_board_online_sql($logs), 's', array($cutoff));
    $results = array();
    foreach ($rows as $row) {
        if ((int) ($row['user_id'] ?? 0) < 1) {
            continue;
        }
        $results[] = message_board_person($row);
    }
    json_response(array('success' => true, 'results' => $results));
}

function message_board_send(int $memberId, string $text, int $parentId): void
{
    if (message_board_writer_blocked($memberId)) {
        json_response(array('success' => false, 'error' => MESSAGE_BOARD_WRITE_BLOCKED_ERROR), 403);
    }
    $stored = message_board_store_text($text);
    if ($stored === null) {
        json_response(array('success' => false, 'error' => MESSAGE_BOARD_EMPTY_ERROR), 400);
    }
    $parentAuthor = 0;
    if ($parentId > 0) {
        $found = message_board_rows('parent', message_board_exists_sql(), 'i', array($parentId));
        if ($found === array()) {
            json_response(array('success' => false, 'error' => MESSAGE_BOARD_PARENT_MISSING), 404);
        }
        $parentAuthor = (int) ($found[0]['user_id'] ?? 0);
    }
    $now = message_board_now()->format('Y-m-d H:i:s');
    $id = message_board_insert_id(
        'send',
        message_board_insert_sql(),
        'ssii',
        array($now, $stored, $memberId, $parentId)
    );
    message_board_push_wall($memberId);
    if ($parentAuthor > 0) {
        message_board_push_reply($memberId, $parentAuthor);
    }
    json_response(array('success' => true, 'id' => $id));
}

function message_board_report(int $reporterId, int $messageId, string $reason): void
{
    $rows = message_board_rows('report', message_board_report_sql(), 'i', array($messageId));
    if ($rows === array()) {
        json_response(array('success' => false, 'error' => MESSAGE_BOARD_MISSING), 404);
    }
    $row = $rows[0];
    $mail = message_board_report_mail(
        $reporterId,
        (int) $row['user_id'],
        (int) $row['id'],
        (string) $row['date_added'],
        (string) $row['message'],
        $reason
    );
    $to = defined('SPAM_ALERT_EMAIL') ? trim((string) SPAM_ALERT_EMAIL) : '';
    if ($to === '' || !send_site_mail($to, $mail['subject'], $mail['body'], true)) {
        app_log('message_board', 'report mail member=' . $reporterId);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    json_response(array('success' => true));
}
