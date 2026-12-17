<?php
/**
 * Egy partnerrel folytatott csevegés a néző saját mail shardjából.
 * A lap 40 levél. A szerver 41-et kér, a 41. csak a has_more.
 * Megnyitás: a legutóbbi lap és a fejléc. before: régebbi lap.
 * after: csak az ennél újabb levelek, nem a már látott 40.
 * Minden olvasás a masteren megy. A slave másodperces késése
 * elrejtené az épp most érkezett levelet és a friss olvasottságot.
 */

require_once __DIR__ . '/messages_list.php';
require_once __DIR__ . '/badge_counts.php';
require_once __DIR__ . '/badge_push.php';

const MESSAGES_THREAD_PAGE_SIZE = 40;

/** A members.id mediumint unsigned felső határa. */
const MESSAGES_THREAD_MEMBER_MAX = 16777215;

/** A mail.id int unsigned felső határa. */
const MESSAGES_THREAD_MAIL_MAX = 4294967295;

/**
 * Üres bemenet: üres tömb, a POST mezőkkel. Hibás JSON: null.
 *
 * @return array<string, mixed>|null
 */
function messages_thread_read_body(): ?array
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && $raw !== '') {
        $json = json_decode($raw, true);
        return is_array($json) ? $json : null;
    }
    return $_POST;
}

/**
 * A partner és a kurzor. Hibás kérésnél error kulcs.
 * A before és az after együtt hibás. Egy párból csak az egyik mező is hibás.
 *
 * @param array<string, mixed> $body
 * @return array{error: string}|array{
 *   partner_id: int,
 *   before: array{id: int, time: string}|null,
 *   after: array{id: int, time: string}|null,
 *   trash: bool
 * }
 */
function messages_thread_parse(array $body): array
{
    if (!array_key_exists('partner_id', $body)) {
        return array('error' => 'Érvénytelen partner');
    }
    $partnerId = messages_thread_parse_id($body['partner_id'], MESSAGES_THREAD_MEMBER_MAX);
    if ($partnerId === null) {
        return array('error' => 'Érvénytelen partner');
    }

    $trashPresent = array_key_exists('trash', $body);
    $trash = messages_list_parse_trash(
        $trashPresent ? $body['trash'] : null,
        $trashPresent
    );
    if ($trash === null) {
        return array('error' => 'Érvénytelen trash');
    }

    $before = messages_thread_parse_cursor($body, 'before_id', 'before_time');
    if ($before === false) {
        return array('error' => 'Érvénytelen kurzor');
    }
    $after = messages_thread_parse_cursor($body, 'after_id', 'after_time');
    if ($after === false) {
        return array('error' => 'Érvénytelen kurzor');
    }
    if ($before !== null && $after !== null) {
        return array('error' => 'Érvénytelen kurzor');
    }

    return array(
        'partner_id' => $partnerId,
        'before' => $before,
        'after' => $after,
        'trash' => $trash,
    );
}

function messages_thread_is_self(int $memberId, int $partnerId): bool
{
    return $memberId === $partnerId;
}

/** Pozitív egész a felső határig. Hibás érték: null. A 0 és a vezető nulla is hibás. */
function messages_thread_parse_id(mixed $value, int $max): ?int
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
    if ($id < 1 || $id > $max) {
        return null;
    }
    return $id;
}

/**
 * MySQL datetime. Hibás érték: null. A visszaadott alak mindig
 * ÉÉÉÉ-HH-NN ÓÓ:PP:MM.
 */
function messages_thread_parse_time(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $text = trim($value);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})$/', $text, $match) !== 1) {
        return null;
    }
    $year = (int) $match[1];
    $month = (int) $match[2];
    $day = (int) $match[3];
    $hour = (int) $match[4];
    $minute = (int) $match[5];
    $second = (int) $match[6];
    if ($year < 1000 || !checkdate($month, $day, $year)) {
        return null;
    }
    if ($hour > 23 || $minute > 59 || $second > 59) {
        return null;
    }
    return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second);
}

/**
 * Mindkét mező hiányzik: null. Mindkettő megvan és jó: a kurzor.
 * Csak az egyik, vagy hibás érték: false.
 *
 * @param array<string, mixed> $body
 * @return array{id: int, time: string}|null|false
 */
function messages_thread_parse_cursor(array $body, string $idKey, string $timeKey): array|null|false
{
    $idPresent = array_key_exists($idKey, $body);
    $timePresent = array_key_exists($timeKey, $body);
    if (!$idPresent && !$timePresent) {
        return null;
    }
    if (!$idPresent || !$timePresent) {
        return false;
    }
    $id = messages_thread_parse_id($body[$idKey], MESSAGES_THREAD_MAIL_MAX);
    $time = messages_thread_parse_time($body[$timeKey]);
    if ($id === null || $time === null) {
        return false;
    }
    return array('id' => $id, 'time' => $time);
}

function messages_thread_partner_visible(string $status): bool
{
    return $status === 'active' || $status === 'deleted' || $status === 'hibernated';
}

/**
 * A hajadon / nőtlen közös érték a nem szerint válik szét.
 * A tárolt alak a HTML-entitás, a karakteres alak is elfogadott.
 */
function messages_thread_marital_status(string $status, string $gender): string
{
    $combined = array('hajadon / n&#337;tlen', 'hajadon / nőtlen');
    if (!in_array($status, $combined, true)) {
        return $status;
    }
    return $gender === 'nő' ? 'hajadon' : 'nőtlen';
}

/** Üres, 0000-00-00 vagy hiányzó idő: null. */
function messages_thread_seen(?string $value): ?string
{
    if ($value === null || $value === '' || str_starts_with($value, '0000-00-00')) {
        return null;
    }
    return $value;
}

/** 1–120 év. A nulla dátum és a hibás szám null. */
function messages_thread_age(mixed $value): ?int
{
    if ($value === null || $value === '' || !is_numeric($value)) {
        return null;
    }
    $age = (int) $value;
    if ($age < 1 || $age > 120) {
        return null;
    }
    return $age;
}

/**
 * Szóközzel elválasztott fájlnevek. A válasz URL-lista.
 *
 * @return list<string>
 */
function messages_thread_attachment_urls(string $raw): array
{
    $raw = trim(from_db_charset($raw));
    if ($raw === '') {
        return array();
    }
    $base = rtrim(SITE_URL, '/') . '/attache_pic/';
    $urls = array();
    foreach (explode(' ', $raw) as $name) {
        if ($name === '') {
            continue;
        }
        $urls[] = $base . rawurlencode($name);
    }
    return $urls;
}

function messages_thread_folder_sql(bool $trash): string
{
    return $trash ? "folder_name = 'Szemetes'" : "folder_name <> 'Szemetes'";
}

/**
 * A $mode: open, before vagy after. A $mailDb és a $mailTable már
 * ellenőrzött azonosító. Kötés open-nél: owner, saját, partner (iii).
 * before és after: ugyanez, majd az idő kétszer és az id (iiissi).
 */
function messages_thread_sql(string $mailDb, string $mailTable, string $mode, bool $trash): string
{
    $mail = '`' . $mailDb . '`.`' . $mailTable . '`';
    $folder = messages_thread_folder_sql($trash);
    $limit = (string) (MESSAGES_THREAD_PAGE_SIZE + 1);
    $cursor = '';
    $order = 'ORDER BY send_time DESC, id DESC';
    if ($mode === 'before') {
        $cursor = "
  AND (
        send_time < ?
        OR (send_time = ? AND id < ?)
      )";
    } elseif ($mode === 'after') {
        $cursor = "
  AND (
        send_time > ?
        OR (send_time = ? AND id > ?)
      )";
        $order = 'ORDER BY send_time ASC, id ASC';
    }

    return "SELECT
    id,
    sender_id,
    recipient_id,
    subject,
    txt,
    attachments,
    status,
    send_time,
    is_ai
FROM {$mail}
WHERE owner_id = ?
  AND {$folder}
  AND IF(sender_id = ?, recipient_id, sender_id) = ?{$cursor}
{$order}
LIMIT {$limit}";
}

/** Megnyitáskor minden saját kimenő olvasatlan. Kötés: owner, küldő, címzett. */
function messages_thread_mark_outgoing_sql(string $mailDb, string $mailTable, bool $trash): string
{
    $mail = '`' . $mailDb . '`.`' . $mailTable . '`';
    $folder = messages_thread_folder_sql($trash);
    return "UPDATE {$mail}
SET status = 'Read'
WHERE owner_id = ?
  AND {$folder}
  AND sender_id = ?
  AND recipient_id = ?
  AND status = 'Unread'";
}

/** Megnyitáskor minden bejövő olvasatlan levél. Kötés: owner, címzett, küldő. */
function messages_thread_mark_sql(string $mailDb, string $mailTable, bool $trash): string
{
    $mail = '`' . $mailDb . '`.`' . $mailTable . '`';
    $folder = messages_thread_folder_sql($trash);
    return "UPDATE {$mail}
SET status = 'Read'
WHERE owner_id = ?
  AND {$folder}
  AND recipient_id = ?
  AND sender_id = ?
  AND status = 'Unread'";
}

/** Frissítéskor a visszaadott saját kimenő olvasatlanok. Az IN hossza a $count. */
function messages_thread_mark_outgoing_ids_sql(string $mailDb, string $mailTable, bool $trash, int $count): string
{
    $mail = '`' . $mailDb . '`.`' . $mailTable . '`';
    $folder = messages_thread_folder_sql($trash);
    $ids = messages_search_in_placeholders($count);
    return "UPDATE {$mail}
SET status = 'Read'
WHERE owner_id = ?
  AND {$folder}
  AND sender_id = ?
  AND recipient_id = ?
  AND status = 'Unread'
  AND id IN ({$ids})";
}

/** Frissítéskor csak a visszaadott levelek. Az IN hossza a $count. */
function messages_thread_mark_ids_sql(string $mailDb, string $mailTable, bool $trash, int $count): string
{
    $mail = '`' . $mailDb . '`.`' . $mailTable . '`';
    $folder = messages_thread_folder_sql($trash);
    $ids = messages_search_in_placeholders($count);
    return "UPDATE {$mail}
SET status = 'Read'
WHERE owner_id = ?
  AND {$folder}
  AND recipient_id = ?
  AND sender_id = ?
  AND status = 'Unread'
  AND id IN ({$ids})";
}

/**
 * A partner shardján a néző kimenő leveleinek státusza, send_time szerint.
 * Ugyanahhoz az időhöz több sor is tartozhat: a legnagyobb id számít.
 * Kötés: owner, küldő, címzett, majd a send_time lista.
 */
function messages_thread_partner_status_sql(string $mailDb, string $mailTable, int $count): string
{
    $mail = '`' . $mailDb . '`.`' . $mailTable . '`';
    $times = messages_search_in_placeholders($count);
    return "SELECT id, send_time, status
FROM {$mail}
WHERE owner_id = ?
  AND sender_id = ?
  AND recipient_id = ?
  AND send_time IN ({$times})";
}

/** A partner shardján a néző utolsó kimenő levelének státusza. */
function messages_thread_read_sql(string $mailDb, string $mailTable, bool $trash): string
{
    $mail = '`' . $mailDb . '`.`' . $mailTable . '`';
    $folder = messages_thread_folder_sql($trash);
    return "SELECT status
FROM {$mail}
WHERE owner_id = ?
  AND sender_id = ?
  AND recipient_id = ?
  AND {$folder}
ORDER BY send_time DESC, id DESC
LIMIT 1";
}

function messages_thread_partner_sql(): string
{
    return 'SELECT status FROM members WHERE id = ? LIMIT 1';
}

function messages_thread_ban_sql(string $db, string $table): string
{
    $contacts = '`' . $db . '`.`' . $table . '`';
    return "SELECT id FROM {$contacts}
WHERE owner_id = ?
  AND contact_id = ?
  AND contact_type = 'tiltott'
LIMIT 1";
}

/**
 * Egy partner fejléce. Kötés: két online allekérdezés, két kattintás, members.id.
 * A COALESCE azért elég, mert státuszonként csak egy adattábla csatlakozik.
 */
function messages_thread_header_sql(): string
{
    $online = (string) MESSAGES_SEARCH_ONLINE_SECONDS;
    return "SELECT
    m.id AS user_id,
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
    CASE
        WHEN seen.seen_unix IS NOT NULL THEN FROM_UNIXTIME(seen.seen_unix)
        ELSE ll.last_login_time
    END AS last_seen,
    IF(COALESCE(md.subscription_time, mda.subscription_time, mdh.subscription_time) > NOW(), 1, 0) AS is_vip,
    IF(
        COALESCE(md.subscription_time, mda.subscription_time, mdh.subscription_time) > NOW()
        AND COALESCE(md.pay_vipplus_mode, mda.pay_vipplus_mode, mdh.pay_vipplus_mode) = 'yes',
        1, 0
    ) AS is_vip_plus
FROM members m
LEFT JOIN members_datas md
    ON md.id = m.id AND m.status = 'active'
LEFT JOIN members_datas_archive mda
    ON mda.id = m.id AND m.status = 'deleted'
LEFT JOIN members_datas_hibernated mdh
    ON mdh.id = m.id AND m.status = 'hibernated'
LEFT JOIN city
    ON city.id = COALESCE(md.residence2, mda.residence2, mdh.residence2)
LEFT JOIN (
    SELECT sess_member_id, MAX(last_click_time) AS last_click_time
    FROM users_online
    WHERE sess_member_id = ?
      AND last_click_time > UNIX_TIMESTAMP() - {$online}
    GROUP BY sess_member_id
) ol ON ol.sess_member_id = m.id
LEFT JOIN (
    SELECT sess_member_id, MAX(last_click_time) AS last_click_time
    FROM users_online_mgw
    WHERE sess_member_id = ?
      AND last_click_time > UNIX_TIMESTAMP() - {$online}
    GROUP BY sess_member_id
) olmgw ON olmgw.sess_member_id = m.id
LEFT JOIN (
    SELECT MAX(last_click_time) AS seen_unix
    FROM (
        SELECT MAX(last_click_time) AS last_click_time
        FROM users_online
        WHERE sess_member_id = ?
          AND last_click_time > 0
        UNION ALL
        SELECT MAX(last_click_time) AS last_click_time
        FROM users_online_mgw
        WHERE sess_member_id = ?
          AND last_click_time > 0
    ) clicks
) seen ON 1 = 1
LEFT JOIN members_last_login_time ll ON ll.id = m.id
WHERE m.id = ?
  AND m.status IN ('active', 'deleted', 'hibernated')";
}

/**
 * Az online a 24 perces kattintás. A last_seen a két tábla legutóbbi
 * kattintása akkor is, ha az már régebbi; belépés csak sor hiányában.
 * Kötés: a két online allekérdezés, a két kattintás, majd a members.id.
 */
function messages_thread_presence_sql(): string
{
    $online = (string) MESSAGES_SEARCH_ONLINE_SECONDS;
    return "SELECT
    CASE
        WHEN ol.sess_member_id IS NOT NULL OR olmgw.sess_member_id IS NOT NULL THEN 1
        ELSE 0
    END AS is_online,
    CASE
        WHEN seen.seen_unix IS NOT NULL THEN FROM_UNIXTIME(seen.seen_unix)
        ELSE ll.last_login_time
    END AS last_seen
FROM members m
LEFT JOIN (
    SELECT sess_member_id, MAX(last_click_time) AS last_click_time
    FROM users_online
    WHERE sess_member_id = ?
      AND last_click_time > UNIX_TIMESTAMP() - {$online}
    GROUP BY sess_member_id
) ol ON ol.sess_member_id = m.id
LEFT JOIN (
    SELECT sess_member_id, MAX(last_click_time) AS last_click_time
    FROM users_online_mgw
    WHERE sess_member_id = ?
      AND last_click_time > UNIX_TIMESTAMP() - {$online}
    GROUP BY sess_member_id
) olmgw ON olmgw.sess_member_id = m.id
LEFT JOIN (
    SELECT MAX(last_click_time) AS seen_unix
    FROM (
        SELECT MAX(last_click_time) AS last_click_time
        FROM users_online
        WHERE sess_member_id = ?
          AND last_click_time > 0
        UNION ALL
        SELECT MAX(last_click_time) AS last_click_time
        FROM users_online_mgw
        WHERE sess_member_id = ?
          AND last_click_time > 0
    ) clicks
) seen ON 1 = 1
LEFT JOIN members_last_login_time ll ON ll.id = m.id
WHERE m.id = ?
  AND m.status IN ('active', 'deleted', 'hibernated')";
}

/**
 * @return array{online: bool, last_seen: string|null}
 */
function messages_thread_presence(int $memberId, int $partnerId): array
{
    $rows = messages_thread_select(
        messages_thread_presence_sql(),
        'iiiii',
        array($partnerId, $partnerId, $partnerId, $partnerId, $partnerId),
        $memberId
    );
    $row = $rows[0] ?? null;
    $seen = is_array($row) ? $row['last_seen'] : null;
    return array(
        'online' => is_array($row) && (int) ($row['is_online'] ?? 0) === 1,
        'last_seen' => messages_thread_seen($seen === null ? null : (string) $seen),
    );
}

/**
 * A $rows a lekérdezés sorrendje. A $descending igaz a megnyitásnál és
 * a visszafelé lapnál: a 41. a legrégebbi, azt eldobjuk, a maradékot
 * megfordítjuk. Az after növekvő, a 41. a legújabb, azt eldobjuk.
 *
 * @param list<array<string, mixed>> $rows
 * @return array{
 *   messages: list<array<string, mixed>>,
 *   has_more: bool,
 *   oldest_id: int|null,
 *   oldest_time: string|null,
 *   newest_id: int|null,
 *   newest_time: string|null
 * }
 */
function messages_thread_page(array $rows, bool $descending): array
{
    $empty = array(
        'messages' => array(),
        'has_more' => false,
        'oldest_id' => null,
        'oldest_time' => null,
        'newest_id' => null,
        'newest_time' => null,
    );
    if ($rows === array()) {
        return $empty;
    }
    $hasMore = count($rows) > MESSAGES_THREAD_PAGE_SIZE;
    if ($hasMore) {
        $rows = array_slice($rows, 0, MESSAGES_THREAD_PAGE_SIZE);
    }
    if ($descending) {
        $rows = array_reverse($rows);
    }
    $rows = array_values($rows);
    $oldest = $rows[0];
    $newest = $rows[count($rows) - 1];
    return array(
        'messages' => $rows,
        'has_more' => $hasMore,
        'oldest_id' => (int) $oldest['id'],
        'oldest_time' => (string) $oldest['send_time'],
        'newest_id' => (int) $newest['id'],
        'newest_time' => (string) $newest['send_time'],
    );
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function messages_thread_message(array $row, int $memberId): array
{
    $senderId = (int) $row['sender_id'];
    $subject = $row['subject'] ?? '';
    $text = $row['txt'] ?? '';
    $attachments = $row['attachments'] ?? '';
    return array(
        'id' => (int) $row['id'],
        'sender_id' => $senderId,
        'recipient_id' => (int) $row['recipient_id'],
        'subject' => from_db_charset((string) $subject),
        'text' => mail_text_body((string) $text),
        'attachments' => messages_thread_attachment_urls((string) $attachments),
        'status' => (string) ($row['status'] ?? ''),
        'send_time' => (string) ($row['send_time'] ?? ''),
        'is_ai' => (string) ($row['is_ai'] ?? 'no') === 'yes',
        'mine' => $senderId === $memberId,
    );
}

function messages_thread_fail(int $memberId, string $step, int $errno): never
{
    app_log('messages_thread', $step . ' member=' . $memberId . ' errno=' . $errno);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * @param list<int|string> $values
 * @return list<array<string, mixed>>
 */
function messages_thread_select(string $sql, string $types, array $values, int $memberId): array
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false && str_contains($sql, 'is_ai')) {
        app_log('messages_thread', 'prepare without is_ai errno=' . $db->errno);
        $sql = str_replace("\n    is_ai", '', $sql);
        $stmt = $db->prepare($sql);
    }
    if ($stmt === false) {
        messages_thread_fail($memberId, 'prepare', $db->errno);
    }
    if ($types !== '' && !messages_search_bind($stmt, $types, $values)) {
        $errno = $stmt->errno;
        $stmt->close();
        messages_thread_fail($memberId, 'bind', $errno);
    }
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        messages_thread_fail($memberId, 'execute', $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        messages_thread_fail($memberId, 'result', $errno);
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

/**
 * A megváltozott sorok száma. A partner csak akkor kap csendes push-t, ha ez pozitív.
 *
 * @param list<int|string> $values
 */
function messages_thread_write(string $sql, string $types, array $values, int $memberId): int
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        messages_thread_fail($memberId, 'prepare', $db->errno);
    }
    if ($types !== '' && !messages_search_bind($stmt, $types, $values)) {
        $errno = $stmt->errno;
        $stmt->close();
        messages_thread_fail($memberId, 'bind', $errno);
    }
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        messages_thread_fail($memberId, 'execute', $errno);
    }
    $affected = $stmt->affected_rows;
    $stmt->close();
    return $affected;
}

/** Bejövő Unread vált Read-re. A partner appja a néző szálát olvassa újra, értesítés nélkül. */
function messages_thread_notify_read(int $readerId, int $partnerId, int $affected): void
{
    if ($affected < 1) {
        return;
    }
    badge_push_thread($partnerId, $readerId, false);
}

/**
 * @param array{id: int, time: string}|null $before
 * @param array{id: int, time: string}|null $after
 * @return array<string, mixed>
 */
function messages_thread_for_member(
    int $memberId,
    int $partnerId,
    ?array $before,
    ?array $after,
    bool $trash
): array {
    $mailTable = shard_mail_table($memberId);
    $partnerMail = shard_mail_table($partnerId);
    $mailDb = defined('DB_MAIL_DBNAME') ? shard_safe_db_name((string) DB_MAIL_DBNAME) : null;
    if ($mailTable === null || $partnerMail === null || $mailDb === null) {
        app_log('messages_thread', 'shard member=' . $memberId);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $partnerRows = messages_thread_select(
        messages_thread_partner_sql(),
        'i',
        array($partnerId),
        $memberId
    );
    $partnerStatus = $partnerRows[0]['status'] ?? '';
    if ($partnerRows === array() || !messages_thread_partner_visible((string) $partnerStatus)) {
        json_response(array('success' => false, 'error' => 'A partner nem található'), 404);
    }

    $mode = 'open';
    if ($before !== null) {
        $mode = 'before';
    } elseif ($after !== null) {
        $mode = 'after';
    }

    if ($mode === 'open') {
        $marked = messages_thread_write(
            messages_thread_mark_sql($mailDb, $mailTable, $trash),
            'iii',
            array($memberId, $memberId, $partnerId),
            $memberId
        );
        messages_thread_write(
            messages_thread_mark_outgoing_sql($mailDb, $mailTable, $trash),
            'iii',
            array($memberId, $memberId, $partnerId),
            $memberId
        );
        messages_thread_notify_read($memberId, $partnerId, $marked);
    }

    $values = array($memberId, $memberId, $partnerId);
    $types = 'iii';
    if ($mode === 'before' && $before !== null) {
        $values[] = $before['time'];
        $values[] = $before['time'];
        $values[] = $before['id'];
        $types .= 'ssi';
    } elseif ($mode === 'after' && $after !== null) {
        $values[] = $after['time'];
        $values[] = $after['time'];
        $values[] = $after['id'];
        $types .= 'ssi';
    }
    $selected = messages_thread_select(
        messages_thread_sql($mailDb, $mailTable, $mode, $trash),
        $types,
        $values,
        $memberId
    );
    $messages = array();
    foreach ($selected as $row) {
        $messages[] = messages_thread_message($row, $memberId);
    }
    $page = messages_thread_page($messages, $mode !== 'after');
    if ($mode === 'after') {
        messages_thread_mark_returned($memberId, $partnerId, $mailDb, $mailTable, $trash, $page['messages']);
        messages_thread_mark_outgoing_returned($memberId, $partnerId, $mailDb, $mailTable, $trash, $page['messages']);
    }
    messages_thread_apply_partner_read($memberId, $partnerId, $mailDb, $partnerMail, $page['messages']);

    $presence = messages_thread_presence($memberId, $partnerId);
    $response = array(
        'success' => true,
        'remaining_mails' => badge_remaining_mails($memberId),
        'online' => $presence['online'],
        'last_seen' => $presence['last_seen'],
        'has_more' => $page['has_more'],
        'oldest_id' => $page['oldest_id'],
        'oldest_time' => $page['oldest_time'],
        'newest_id' => $page['newest_id'],
        'newest_time' => $page['newest_time'],
        'messages' => $page['messages'],
    );
    if ($mode === 'open') {
        $response['header'] = messages_thread_header($memberId, $partnerId, $mailDb, $partnerMail, $trash);
    }
    return $response;
}

/**
 * A visszaadott bejövő olvasatlanok Read lesznek a masteren és a válaszban.
 *
 * @param list<array<string, mixed>> $messages
 */
function messages_thread_mark_returned(
    int $memberId,
    int $partnerId,
    string $mailDb,
    string $mailTable,
    bool $trash,
    array &$messages
): void {
    $ids = array();
    foreach ($messages as $message) {
        if (
            (int) $message['sender_id'] === $partnerId
            && (int) $message['recipient_id'] === $memberId
            && (string) $message['status'] === 'Unread'
        ) {
            $ids[] = (int) $message['id'];
        }
    }
    if ($ids === array()) {
        return;
    }
    $values = array_merge(array($memberId, $memberId, $partnerId), $ids);
    $types = 'iii' . str_repeat('i', count($ids));
    $affected = messages_thread_write(
        messages_thread_mark_ids_sql($mailDb, $mailTable, $trash, count($ids)),
        $types,
        $values,
        $memberId
    );
    messages_thread_notify_read($memberId, $partnerId, $affected);
    foreach ($messages as $index => $message) {
        if (in_array((int) $message['id'], $ids, true)) {
            $messages[$index]['status'] = 'Read';
        }
    }
}

/**
 * A visszaadott saját kimenő olvasatlanok Read lesznek a saját shardban.
 * A válasz státuszát nem írja: azt a partner példánya adja.
 *
 * @param list<array<string, mixed>> $messages
 */
function messages_thread_mark_outgoing_returned(
    int $memberId,
    int $partnerId,
    string $mailDb,
    string $mailTable,
    bool $trash,
    array $messages
): void {
    $ids = array();
    foreach ($messages as $message) {
        if (
            (int) $message['sender_id'] === $memberId
            && (int) $message['recipient_id'] === $partnerId
            && (string) $message['status'] === 'Unread'
        ) {
            $ids[] = (int) $message['id'];
        }
    }
    if ($ids === array()) {
        return;
    }
    $values = array_merge(array($memberId, $memberId, $partnerId), $ids);
    $types = 'iii' . str_repeat('i', count($ids));
    messages_thread_write(
        messages_thread_mark_outgoing_ids_sql($mailDb, $mailTable, $trash, count($ids)),
        $types,
        $values,
        $memberId
    );
}

/**
 * A kimenő levél státusza a partner példánya. A saját sor Read, mert a néző írta.
 *
 * @param list<array<string, mixed>> $messages
 */
function messages_thread_apply_partner_read(
    int $memberId,
    int $partnerId,
    string $mailDb,
    string $partnerMail,
    array &$messages
): void {
    $times = array();
    foreach ($messages as $message) {
        if ((int) $message['sender_id'] !== $memberId || (int) $message['recipient_id'] !== $partnerId) {
            continue;
        }
        $times[(string) $message['send_time']] = true;
    }
    if ($times === array()) {
        return;
    }
    $timeList = array_keys($times);
    $rows = messages_thread_select(
        messages_thread_partner_status_sql($mailDb, $partnerMail, count($timeList)),
        'iii' . str_repeat('s', count($timeList)),
        array_merge(array($partnerId, $memberId, $partnerId), $timeList),
        $memberId
    );
    $statusByTime = array();
    foreach ($rows as $row) {
        $time = (string) $row['send_time'];
        $id = (int) $row['id'];
        if (!isset($statusByTime[$time]) || $id > $statusByTime[$time]['id']) {
            $statusByTime[$time] = array(
                'id' => $id,
                'status' => (string) $row['status'],
            );
        }
    }
    foreach ($messages as $index => $message) {
        if ((int) $message['sender_id'] !== $memberId) {
            continue;
        }
        $time = (string) $message['send_time'];
        if (isset($statusByTime[$time])) {
            $messages[$index]['status'] = $statusByTime[$time]['status'];
        }
    }
}

/**
 * @return array<string, mixed>
 */
function messages_thread_header(
    int $memberId,
    int $partnerId,
    string $mailDb,
    string $partnerMail,
    bool $trash
): array {
    $rows = messages_thread_select(
        messages_thread_header_sql(),
        'iiiii',
        array($partnerId, $partnerId, $partnerId, $partnerId, $partnerId),
        $memberId
    );
    if ($rows === array()) {
        json_response(array('success' => false, 'error' => 'A partner nem található'), 404);
    }
    $row = $rows[0];
    $gender = from_db_charset((string) ($row['gender'] ?? ''));
    $marital = from_db_charset((string) ($row['marital_status'] ?? ''));
    $city = $row['city'];
    $cityIn = $row['city_in'];
    $seen = $row['last_seen'];
    $readRows = messages_thread_select(
        messages_thread_read_sql($mailDb, $partnerMail, $trash),
        'iii',
        array($partnerId, $memberId, $partnerId),
        $memberId
    );
    $hasRead = $readRows[0]['status'] ?? null;

    return array(
        'user_id' => (int) $row['user_id'],
        'name' => from_db_charset((string) ($row['name'] ?? '')),
        'status' => (string) ($row['status'] ?? ''),
        'gender' => $gender,
        'age' => messages_thread_age($row['age'] ?? null),
        'marital_status' => messages_thread_marital_status($marital, $gender),
        'city' => $city === null || $city === '' ? null : from_db_charset((string) $city),
        'city_in' => $cityIn === null || $cityIn === '' ? null : from_db_charset((string) $cityIn),
        'online' => (int) ($row['is_online'] ?? 0) === 1,
        'last_seen' => messages_thread_seen($seen === null ? null : (string) $seen),
        'has_photo' => (int) ($row['has_photo'] ?? 0) === 1,
        'photo' => messages_thread_photo_url($memberId, $partnerId),
        'is_vip' => (int) ($row['is_vip'] ?? 0) === 1,
        'is_vip_plus' => (int) ($row['is_vip_plus'] ?? 0) === 1,
        'banned' => messages_thread_banned($memberId, $partnerId),
        'has_read' => $hasRead === null ? null : (string) $hasRead,
    );
}

function messages_thread_photo_url(int $viewerId, int $partnerId): string
{
    $contactsDb = defined('DB_CONTACTS_DBNAME') ? shard_safe_db_name((string) DB_CONTACTS_DBNAME) : null;
    $photosDb = defined('DB_PHOTOS_DBNAME') ? shard_safe_db_name((string) DB_PHOTOS_DBNAME) : null;
    $contactsTable = shard_contacts_table($partnerId);
    $photosTable = shard_photos_table($partnerId);
    $suffix = shard_photos_suffix($partnerId);
    if ($contactsDb === null || $photosDb === null || $contactsTable === null || $photosTable === null || $suffix === null) {
        app_log('messages_thread', 'photo shard member=' . $viewerId);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $favoriteRows = messages_thread_select(
        messages_search_favorite_sql($contactsDb, $contactsTable, 1),
        'ii',
        array($viewerId, $partnerId),
        $viewerId
    );
    $favoriteOwners = $favoriteRows === array() ? array() : array($partnerId);
    $photoRows = messages_thread_select(
        messages_search_profile_photo_sql($photosDb, $photosTable, 1, count($favoriteOwners)),
        str_repeat('i', 1 + count($favoriteOwners)),
        array_merge(array($partnerId), $favoriteOwners),
        $viewerId
    );
    if ($photoRows === array()) {
        return photo_missing_url();
    }
    return photo_file_url($suffix, (int) $photoRows[0]['id'], 'thumb250');
}

function messages_thread_banned(int $viewerId, int $partnerId): bool
{
    $contactsDb = defined('DB_CONTACTS_DBNAME') ? shard_safe_db_name((string) DB_CONTACTS_DBNAME) : null;
    $partnerTable = shard_contacts_table($partnerId);
    $viewerTable = shard_contacts_table($viewerId);
    if ($contactsDb === null || $partnerTable === null || $viewerTable === null) {
        app_log('messages_thread', 'ban shard member=' . $viewerId);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $byPartner = messages_thread_select(
        messages_thread_ban_sql($contactsDb, $partnerTable),
        'ii',
        array($partnerId, $viewerId),
        $viewerId
    );
    if ($byPartner !== array()) {
        return true;
    }
    $byViewer = messages_thread_select(
        messages_thread_ban_sql($contactsDb, $viewerTable),
        'ii',
        array($viewerId, $partnerId),
        $viewerId
    );
    return $byViewer !== array();
}
