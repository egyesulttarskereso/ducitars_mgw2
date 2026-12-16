<?php
/**
 * Üzenetek lista: egy sor egy partner, az utolsó levéllel.
 * A trash hamis: a Szemetes kimarad. A trash igaz: csak a Szemetes.
 * A lap 10 sor. A szerver 11-et kér, a 11. csak a has_more jelzéshez kell.
 * A SQL a kézzel lefuttatott, MySQL 5.1-en működő alak: nincs ablakfüggvény.
 * Minden olvasás a masteren megy. A slave késése elrejtené az új levelet.
 */

require_once __DIR__ . '/messages_search.php';

const MESSAGES_LIST_PAGE_SIZE = 10;

/** Az offset felső határa. Ennél nagyobb lapot nem kérünk. */
const MESSAGES_LIST_OFFSET_MAX = 999999;

/**
 * Hiányzó offset: 0. Üres string is 0. Hibás érték: null.
 * A $present hamis, ha a mező nem szerepel a kérésben.
 */
function messages_list_parse_offset(mixed $value, bool $present): ?int
{
    if (!$present) {
        return 0;
    }
    if (is_int($value)) {
        $text = (string) $value;
    } elseif (is_string($value)) {
        $text = trim($value);
        if ($text === '') {
            return 0;
        }
    } else {
        return null;
    }
    if (preg_match('/^(0|[1-9][0-9]*)$/', $text) !== 1) {
        return null;
    }
    $offset = (int) $text;
    if ($offset > MESSAGES_LIST_OFFSET_MAX) {
        return null;
    }
    return $offset;
}

/** A body offset mezője. Hibás érték: null, a hívó 400-at ad. */
function messages_list_request_offset(): ?int
{
    $present = false;
    return messages_list_parse_offset(
        messages_list_request_value('offset', $present),
        $present
    );
}

/**
 * Hiányzó trash: hamis, a Szemetes kimarad. Üres string is hamis.
 * Igaz: true, 1, "1", "true". Hibás érték: null.
 */
function messages_list_parse_trash(mixed $value, bool $present): ?bool
{
    if (!$present) {
        return false;
    }
    if ($value === true || $value === 1) {
        return true;
    }
    if ($value === false || $value === 0 || $value === null) {
        return false;
    }
    if (is_string($value)) {
        $text = strtolower(trim($value));
        if ($text === '' || $text === '0' || $text === 'false') {
            return false;
        }
        if ($text === '1' || $text === 'true') {
            return true;
        }
    }
    return null;
}

/** A body trash mezője. Hibás érték: null, a hívó 400-at ad. */
function messages_list_request_trash(): ?bool
{
    $present = false;
    return messages_list_parse_trash(
        messages_list_request_value('trash', $present),
        $present
    );
}

/** A JSON body nyer, utána a POST. A $present hamis, ha a mező hiányzik. */
function messages_list_request_value(string $key, ?bool &$present): mixed
{
    $raw = file_get_contents('php://input');
    $json = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    if (is_array($json) && array_key_exists($key, $json)) {
        $present = true;
        return $json[$key];
    }
    if (isset($_POST[$key])) {
        $present = true;
        return $_POST[$key];
    }
    $present = false;
    return null;
}

/**
 * A $mailDb és a $mailTable már ellenőrzött azonosító.
 * Kötés: a partner-kifejezés és az owner_id hatszor, majd a saját azonosító
 * kizárása. Típus: iiiiiii. A LIMIT 11, az OFFSET a lap kezdete.
 */
function messages_list_sql(string $mailDb, string $mailTable, int $offset, bool $trash = false): string
{
    $mail = '`' . $mailDb . '`.`' . $mailTable . '`';
    $online = (string) MESSAGES_SEARCH_ONLINE_SECONDS;
    $preview = (string) MESSAGES_SEARCH_PREVIEW_CHARS;
    $limit = (string) (MESSAGES_LIST_PAGE_SIZE + 1);
    $offsetSql = (string) $offset;
    $partner = 'IF(sender_id = ?, recipient_id, sender_id)';
    $folder = $trash ? "folder_name = 'Szemetes'" : "folder_name <> 'Szemetes'";

    return "SELECT
        m.id AS user_id,
        m.name AS name,
        m.status AS status,
        CASE
            WHEN COALESCE(md.has_photo, mda.has_photo, mdh.has_photo) = 'yes' THEN 1
            ELSE 0
        END AS has_photo,
        CASE
            WHEN ol.sess_member_id IS NOT NULL OR olmgw.sess_member_id IS NOT NULL THEN 1
            ELSE 0
        END AS is_online,
        LEFT(lm.txt, {$preview}) AS last_message_preview,
        lm.subject AS last_message_subject,
        lm.attachments AS last_message_attachments,
        lm.status AS last_message_status,
        lm.send_time AS last_message_time
        FROM (
            SELECT
                latest.partner_id,
                ml.txt,
                ml.subject,
                ml.attachments,
                ml.status,
                ml.send_time
            FROM (
                SELECT
                    {$partner} AS partner_id,
                    MAX(send_time) AS send_time
                FROM {$mail}
                WHERE owner_id = ?
                  AND {$folder}
                GROUP BY {$partner}
            ) latest
            JOIN (
                SELECT
                    {$partner} AS partner_id,
                    send_time,
                    MAX(id) AS id
                FROM {$mail}
                WHERE owner_id = ?
                  AND {$folder}
                GROUP BY {$partner}, send_time
            ) tie
                ON tie.partner_id = latest.partner_id
               AND tie.send_time = latest.send_time
            JOIN {$mail} ml ON ml.id = tie.id
        ) lm
        JOIN members m ON m.id = lm.partner_id
        LEFT JOIN members_datas md
            ON md.id = m.id AND m.status = 'active'
        LEFT JOIN members_datas_archive mda
            ON mda.id = m.id AND m.status = 'deleted'
        LEFT JOIN members_datas_hibernated mdh
            ON mdh.id = m.id AND m.status = 'hibernated'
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
        WHERE m.status IN ('active', 'deleted', 'hibernated')
          AND lm.partner_id <> ?
          AND lm.partner_id <> 0
        ORDER BY lm.send_time DESC
        LIMIT {$limit} OFFSET {$offsetSql}";
}

/**
 * A 11. sor csak jelzés. 11 sorból 10 megy ki, has_more igaz.
 *
 * @param list<mixed> $rows
 * @return array{results: list<mixed>, has_more: bool}
 */
function messages_list_page(array $rows): array
{
    $hasMore = count($rows) > MESSAGES_LIST_PAGE_SIZE;
    if ($hasMore) {
        $rows = array_slice($rows, 0, MESSAGES_LIST_PAGE_SIZE);
    }
    return array(
        'results' => array_values($rows),
        'has_more' => $hasMore,
    );
}

/**
 * @return array{results: list<array<string, mixed>>, has_more: bool}
 */
function messages_list_for_member(int $memberId, int $offset, bool $trash = false): array
{
    $mailTable = shard_mail_table($memberId);
    $mailDb = defined('DB_MAIL_DBNAME') ? shard_safe_db_name((string) DB_MAIL_DBNAME) : null;
    if ($mailTable === null || $mailDb === null) {
        app_log('messages_list', 'shard member=' . $memberId);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $sql = messages_list_sql($mailDb, $mailTable, $offset, $trash);
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('messages_list', 'prepare member=' . $memberId . ' errno=' . db()->errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $senderLatest = $memberId;
    $ownerLatest = $memberId;
    $senderLatestGroup = $memberId;
    $senderTie = $memberId;
    $ownerTie = $memberId;
    $senderTieGroup = $memberId;
    $excludeSelf = $memberId;
    $stmt->bind_param(
        'iiiiiii',
        $senderLatest,
        $ownerLatest,
        $senderLatestGroup,
        $senderTie,
        $ownerTie,
        $senderTieGroup,
        $excludeSelf
    );
    if (!$stmt->execute()) {
        app_log('messages_list', 'execute member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $result = $stmt->get_result();
    if ($result === false) {
        app_log('messages_list', 'result member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $preview = $row['last_message_preview'];
        $subject = $row['last_message_subject'];
        $attachments = $row['last_message_attachments'];
        $mailStatus = $row['last_message_status'];
        $mailTime = $row['last_message_time'];
        $partnerId = (int) $row['user_id'];
        $rows[] = array(
            'user_id' => $partnerId,
            'name' => from_db_charset((string) $row['name']),
            'status' => (string) $row['status'],
            'online' => (int) $row['is_online'] === 1,
            'has_photo' => (int) $row['has_photo'] === 1,
            'photo' => photo_missing_url(),
            'last_message_preview' => $preview === null ? null : mail_text_preview((string) $preview),
            'last_message_subject' => $subject === null ? null : from_db_charset((string) $subject),
            'last_message_attachments' => $attachments === null ? null : from_db_charset((string) $attachments),
            'last_message_status' => $mailStatus === null ? null : (string) $mailStatus,
            'last_message_time' => $mailTime === null ? null : (string) $mailTime,
        );
    }
    $stmt->close();

    $page = messages_list_page($rows);
    $pageIds = array();
    foreach ($page['results'] as $row) {
        $pageIds[] = $row['user_id'];
    }
    $photos = messages_search_photo_urls($memberId, $pageIds, false);
    foreach ($page['results'] as $index => $row) {
        $partnerId = $row['user_id'];
        if (isset($photos[$partnerId])) {
            $page['results'][$index]['photo'] = $photos[$partnerId];
        }
    }
    return $page;
}
