<?php
/**
 * Üzenetek névkeresése a levelezőpartnerek között.
 * A SQL a kézzel lefuttatott, MySQL 5.1-en működő alak: nincs ablakfüggvény,
 * nincs utf8mb4. A név a mező saját latin1_swedish_ci kollációjával hasonlít.
 */

require_once __DIR__ . '/shard_tables.php';
require_once __DIR__ . '/photo_url.php';

/** Online ablak: last_click_time az utolsó 24 percben. */
const MESSAGES_SEARCH_ONLINE_SECONDS = 1440;

const MESSAGES_SEARCH_LIMIT = 50;

const MESSAGES_SEARCH_PREVIEW_CHARS = 80;

/** Üres vagy 50 karakternél hosszabb keresőszó: hibaüzenet, különben null. */
function messages_search_query_error(string $q): ?string
{
    if ($q === '') {
        return 'Keresőszó szükséges';
    }
    $chars = function_exists('mb_strlen') ? mb_strlen($q, 'UTF-8') : strlen(to_db_charset($q));
    if ($chars > 50) {
        return 'A keresőszó legfeljebb 50 karakter';
    }
    return null;
}

/**
 * Prefix minta a LIKE-hoz. A % és _ literálként marad.
 * A kapcsolat latin1, ezért a bájtok mehetnek kötött paraméterként, CONVERT nélkül.
 */
function messages_search_like_pattern(string $q): string
{
    $db = to_db_charset($q);
    $escaped = str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $db);
    return $escaped . '%';
}

/** A contacts.contact_type 'levél' értéke ISO-8859-2 bájtként (é = 0xE9). */
function messages_search_letter_type(): string
{
    return to_db_charset('levél');
}

/**
 * A $contactsDb, $contactsTable, $mailDb, $mailTable már ellenőrzött azonosító.
 * Kötés sorrendje: owner, contact_type, majd a mail allekérdezés hat egész
 * azonosítója, végül a LIKE minta. Típus: isiiiiiss.
 */
function messages_search_sql(string $contactsDb, string $contactsTable, string $mailDb, string $mailTable): string
{
    $contacts = '`' . $contactsDb . '`.`' . $contactsTable . '`';
    $mail = '`' . $mailDb . '`.`' . $mailTable . '`';
    $online = (string) MESSAGES_SEARCH_ONLINE_SECONDS;
    $preview = (string) MESSAGES_SEARCH_PREVIEW_CHARS;
    $limit = (string) MESSAGES_SEARCH_LIMIT;
    $partner = 'IF(sender_id = ?, recipient_id, sender_id)';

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
            SELECT DISTINCT contact_id
            FROM {$contacts}
            WHERE owner_id = ?
              AND contact_type = ?
        ) c
        JOIN members m ON m.id = c.contact_id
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
        LEFT JOIN (
            -- A levél a kereső saját shardjában marad hibernálás és törlés után is.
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
                  AND folder_name <> 'Szemetes'
                GROUP BY {$partner}
            ) latest
            JOIN (
                SELECT
                    {$partner} AS partner_id,
                    send_time,
                    MAX(id) AS id
                FROM {$mail}
                WHERE owner_id = ?
                  AND folder_name <> 'Szemetes'
                GROUP BY {$partner}, send_time
            ) tie
                ON tie.partner_id = latest.partner_id
               AND tie.send_time = latest.send_time
            JOIN {$mail} ml ON ml.id = tie.id
        ) lm ON lm.partner_id = c.contact_id
        WHERE m.status IN ('active', 'deleted', 'hibernated')
          AND m.name LIKE ?
        ORDER BY lm.send_time IS NULL, lm.send_time DESC, m.name
        LIMIT {$limit}";
}

/**
 * @return list<array<string, mixed>>
 */
function messages_search_for_member(int $memberId, string $q): array
{
    $contactsTable = shard_contacts_table($memberId);
    $mailTable = shard_mail_table($memberId);
    $contactsDb = defined('DB_CONTACTS_DBNAME') ? shard_safe_db_name((string) DB_CONTACTS_DBNAME) : null;
    $mailDb = defined('DB_MAIL_DBNAME') ? shard_safe_db_name((string) DB_MAIL_DBNAME) : null;
    if ($contactsTable === null || $mailTable === null || $contactsDb === null || $mailDb === null) {
        app_log('messages_search', 'shard member=' . $memberId);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $sql = messages_search_sql($contactsDb, $contactsTable, $mailDb, $mailTable);
    $stmt = db(true)->prepare($sql);
    if ($stmt === false) {
        app_log('messages_search', 'prepare member=' . $memberId . ' errno=' . db(true)->errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $letterType = messages_search_letter_type();
    $like = messages_search_like_pattern($q);
    $ownerContacts = $memberId;
    $senderLatest = $memberId;
    $ownerLatest = $memberId;
    $senderLatestGroup = $memberId;
    $senderTie = $memberId;
    $ownerTie = $memberId;
    $senderTieGroup = $memberId;
    $stmt->bind_param(
        'isiiiiiss',
        $ownerContacts,
        $letterType,
        $senderLatest,
        $ownerLatest,
        $senderLatestGroup,
        $senderTie,
        $ownerTie,
        $senderTieGroup,
        $like
    );
    if (!$stmt->execute()) {
        app_log('messages_search', 'execute member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $result = $stmt->get_result();
    if ($result === false) {
        app_log('messages_search', 'result member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $rows = array();
    $partnerIds = array();
    while ($row = $result->fetch_assoc()) {
        $preview = $row['last_message_preview'];
        $subject = $row['last_message_subject'];
        $attachments = $row['last_message_attachments'];
        $mailStatus = $row['last_message_status'];
        $mailTime = $row['last_message_time'];
        $partnerId = (int) $row['user_id'];
        $partnerIds[] = $partnerId;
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

    $photos = messages_search_photo_urls($memberId, $partnerIds);
    foreach ($rows as $index => $row) {
        $partnerId = $row['user_id'];
        if (isset($photos[$partnerId])) {
            $rows[$index]['photo'] = $photos[$partnerId];
        }
    }
    return $rows;
}

function messages_search_in_placeholders(int $count): string
{
    return implode(',', array_fill(0, $count, '?'));
}

/** Kedvenc-e a néző: a partner contacts shardja, contact_type = kedvenc. */
function messages_search_favorite_sql(string $db, string $table, int $ownerCount): string
{
    $contacts = '`' . $db . '`.`' . $table . '`';
    $owners = messages_search_in_placeholders($ownerCount);
    return "SELECT owner_id FROM {$contacts}
        WHERE contact_id = ?
          AND contact_type = 'kedvenc'
          AND owner_id IN ({$owners})";
}

/**
 * Egy photos shard profilképei. A $favoriteCount 0, ha senki sem kedvenc:
 * akkor csak a public kép marad. Rendezés: legnagyobb order_id, azon belül id.
 */
function messages_search_profile_photo_sql(string $db, string $table, int $ownerCount, int $favoriteCount): string
{
    $photos = '`' . $db . '`.`' . $table . '`';
    $moderator = '`' . $db . '`.`photo_moderator`';
    $owners = messages_search_in_placeholders($ownerCount);
    $visible = "p.visible = 'public'";
    if ($favoriteCount > 0) {
        $favorites = messages_search_in_placeholders($favoriteCount);
        $visible = '(' . $visible . ' OR p.owner_id IN (' . $favorites . '))';
    }
    return "SELECT p.owner_id, p.id
        FROM {$photos} AS p
        LEFT JOIN {$moderator} AS pm ON p.id = pm.photo_id AND p.owner_id = pm.user_id
        WHERE pm.user_id IS NULL
          AND p.owner_id IN ({$owners})
          AND {$visible}
        ORDER BY p.order_id DESC, p.id DESC";
}

/**
 * @param list<int|string> $values
 */
function messages_search_bind(mysqli_stmt $stmt, string $types, array $values): bool
{
    $bind = array($types);
    foreach ($values as $index => $value) {
        $bind[] = &$values[$index];
    }
    return call_user_func_array(array($stmt, 'bind_param'), $bind);
}

/**
 * @param list<int> $partnerIds
 * @return array<int, string> partner id => bélyeg URL
 * A $useSlave hamis az üzenetlistánál: ott a master kell, a friss levél miatt.
 * A névkeresés az alapértelmezett slave-en marad. A $variant thumb120, thumb250 vagy thumb400.
 */
function messages_search_photo_urls(int $viewerId, array $partnerIds, bool $useSlave = true, string $variant = 'thumb120'): array
{
    $partnerIds = array_values(array_unique(array_filter(
        array_map(static fn (int $id): int => $id, $partnerIds),
        static fn (int $id): bool => $id > 0
    )));
    if ($partnerIds === array()) {
        return array();
    }

    $contactsDb = defined('DB_CONTACTS_DBNAME') ? shard_safe_db_name((string) DB_CONTACTS_DBNAME) : null;
    $photosDb = defined('DB_PHOTOS_DBNAME') ? shard_safe_db_name((string) DB_PHOTOS_DBNAME) : null;
    if ($contactsDb === null || $photosDb === null) {
        app_log('messages_search', 'photo db member=' . $viewerId);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $favorites = messages_search_favorite_ids($viewerId, $contactsDb, $partnerIds, $useSlave);
    $byShard = array();
    foreach ($partnerIds as $partnerId) {
        $table = shard_photos_table($partnerId);
        if ($table === null) {
            continue;
        }
        $byShard[$table][] = $partnerId;
    }

    $photoIds = array();
    foreach ($byShard as $table => $owners) {
        $favoriteOwners = array();
        foreach ($owners as $ownerId) {
            if (isset($favorites[$ownerId])) {
                $favoriteOwners[] = $ownerId;
            }
        }
        $found = messages_search_shard_photo_ids($photosDb, $table, $owners, $favoriteOwners, $viewerId, $useSlave);
        foreach ($found as $ownerId => $photoId) {
            $photoIds[$ownerId] = $photoId;
        }
    }

    if ($variant !== 'thumb120' && $variant !== 'thumb250' && $variant !== 'thumb400') {
        $variant = 'thumb120';
    }
    $urls = array();
    foreach ($partnerIds as $partnerId) {
        $suffix = shard_photos_suffix($partnerId);
        if ($suffix !== null && isset($photoIds[$partnerId])) {
            $urls[$partnerId] = photo_file_url($suffix, $photoIds[$partnerId], $variant);
        } else {
            $urls[$partnerId] = photo_missing_url();
        }
    }
    return $urls;
}

/**
 * @param list<int> $partnerIds
 * @return array<int, true>
 */
function messages_search_favorite_ids(int $viewerId, string $contactsDb, array $partnerIds, bool $useSlave = true): array
{
    $byShard = array();
    foreach ($partnerIds as $partnerId) {
        $table = shard_contacts_table($partnerId);
        if ($table === null) {
            continue;
        }
        $byShard[$table][] = $partnerId;
    }

    $favorites = array();
    foreach ($byShard as $table => $owners) {
        $sql = messages_search_favorite_sql($contactsDb, $table, count($owners));
        $stmt = db($useSlave)->prepare($sql);
        if ($stmt === false) {
            app_log('messages_search', 'favorite prepare member=' . $viewerId . ' errno=' . db($useSlave)->errno);
            json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
        }
        $values = array_merge(array($viewerId), $owners);
        $types = str_repeat('i', count($values));
        if (!messages_search_bind($stmt, $types, $values) || !$stmt->execute()) {
            app_log('messages_search', 'favorite exec member=' . $viewerId . ' errno=' . $stmt->errno);
            $stmt->close();
            json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
        }
        $result = $stmt->get_result();
        if ($result === false) {
            app_log('messages_search', 'favorite result member=' . $viewerId . ' errno=' . $stmt->errno);
            $stmt->close();
            json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
        }
        while ($row = $result->fetch_assoc()) {
            $favorites[(int) $row['owner_id']] = true;
        }
        $stmt->close();
    }
    return $favorites;
}

/**
 * @param list<int> $owners
 * @param list<int> $favoriteOwners
 * @return array<int, int> owner id => photo id
 */
function messages_search_shard_photo_ids(string $photosDb, string $table, array $owners, array $favoriteOwners, int $viewerId, bool $useSlave = true): array
{
    $sql = messages_search_profile_photo_sql($photosDb, $table, count($owners), count($favoriteOwners));
    $stmt = db($useSlave)->prepare($sql);
    if ($stmt === false) {
        app_log('messages_search', 'photo prepare member=' . $viewerId . ' errno=' . db($useSlave)->errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $values = array_merge($owners, $favoriteOwners);
    $types = str_repeat('i', count($values));
    if (!messages_search_bind($stmt, $types, $values) || !$stmt->execute()) {
        app_log('messages_search', 'photo exec member=' . $viewerId . ' errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        app_log('messages_search', 'photo result member=' . $viewerId . ' errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $found = array();
    while ($row = $result->fetch_assoc()) {
        $ownerId = (int) $row['owner_id'];
        if (!isset($found[$ownerId])) {
            $found[$ownerId] = (int) $row['id'];
        }
    }
    $stmt->close();
    return $found;
}
