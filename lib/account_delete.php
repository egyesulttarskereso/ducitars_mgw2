<?php
/**
 * Öntörlés. A belépett tag adata archívumba kerül, a státusz deleted.
 * A reason 0–255 egész. Az 1 és a 2 ok rövid levelet küld, értékelő
 * link nélkül. A refresh token és a badge kurzor is törlődik.
 */

require_once __DIR__ . '/shard_tables.php';
require_once __DIR__ . '/photo_album.php';

function account_delete_fail(int $memberId, string $step, int $errno): never
{
    app_log('account_delete', $step . ' errno=' . $errno . ' member=' . $memberId);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

function account_delete_error(string $message, int $status): never
{
    json_response(array('success' => false, 'error' => $message), $status);
}

/**
 * JSON szám, 0 és 255 között. Szöveg, tört és negatív szám null.
 */
function account_delete_reason(mixed $value): ?int
{
    if (!is_int($value) || $value < 0 || $value > 255) {
        return null;
    }
    return $value;
}

/**
 * A php://input JSON reason mezője, különben a $_POST azonos kulcsa.
 * A kulcs hiánya null. A webteszt a $_POST-ba tesz egész számot.
 */
function account_delete_request_reason(): mixed
{
    $raw = file_get_contents('php://input');
    $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    if (is_array($decoded) && array_key_exists('reason', $decoded)) {
        return $decoded['reason'];
    }
    if (is_array($_POST) && array_key_exists('reason', $_POST)) {
        return $_POST['reason'];
    }
    return null;
}

function account_delete_mail_needed(int $reason): bool
{
    return $reason === 1 || $reason === 2;
}

function account_delete_mail_inner(): string
{
    return 'Ezt a levelet azért kaptad, mert kezdeményezted regisztrációd törlését. '
        . 'Határtalan örömünkre szolgál, hogy megtaláltad az igazit, az új kapcsolathoz sok boldogságot kívánunk!<br><br>'
        . 'Üdvözlettel,<br> Egyesült Társkereső Szolgáltatások Kft.';
}

/** active és hibernated törölhető. Más státusz 409-es szöveg. */
function account_delete_status_error(string $status): ?string
{
    if ($status === 'active' || $status === 'hibernated') {
        return null;
    }
    return 'A profil nem törölhető';
}

function account_delete_datas_table(string $status): ?string
{
    return match ($status) {
        'active' => 'members_datas',
        'hibernated' => 'members_datas_hibernated',
        default => null,
    };
}

function account_delete_gender_counter(string $gender): string
{
    return $gender === 'férfi' ? 'members_males' : 'members_females';
}

/**
 * @return list<string>
 */
function account_delete_contact_shards(): array
{
    $names = array();
    for ($i = 0; $i < 1000; $i++) {
        $names[] = 'contacts_' . sprintf('%04d', $i);
    }
    return $names;
}

function account_delete_qualified(string $database, string $table): ?string
{
    if (shard_safe_db_name($database) === null || preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1) {
        return null;
    }
    return '`' . $database . '`.`' . $table . '`';
}

function account_delete_member_sql(): string
{
    return 'SELECT status, gender FROM members WHERE id = ? LIMIT 1';
}

function account_delete_archive_sql(string $source): ?string
{
    if ($source !== 'members_datas' && $source !== 'members_datas_hibernated') {
        return null;
    }
    return 'REPLACE INTO members_datas_archive SELECT * FROM ' . $source . ' WHERE id = ?';
}

function account_delete_source_delete_sql(string $source): ?string
{
    if ($source !== 'members_datas' && $source !== 'members_datas_hibernated') {
        return null;
    }
    return 'DELETE FROM ' . $source . ' WHERE id = ?';
}

function account_delete_online_sql(): string
{
    return "UPDATE users_online SET is_deleted = 'yes' WHERE sess_member_id = ?";
}

function account_delete_online_mgw_sql(): string
{
    return 'DELETE FROM users_online_mgw WHERE sess_member_id = ?';
}

function account_delete_refresh_sql(): string
{
    return 'DELETE FROM mgw2_refresh_tokens WHERE member_id = ?';
}

function account_delete_badge_sql(): string
{
    return 'DELETE FROM mgw2_badge_cursors WHERE member_id = ?';
}

function account_delete_contact_id_sql(string $database, string $table): ?string
{
    $qualified = account_delete_qualified($database, $table);
    if ($qualified === null) {
        return null;
    }
    return 'DELETE FROM ' . $qualified . ' WHERE contact_id = ?';
}

function account_delete_contact_owner_sql(string $database, string $table): ?string
{
    $qualified = account_delete_qualified($database, $table);
    if ($qualified === null) {
        return null;
    }
    return 'DELETE FROM ' . $qualified . ' WHERE owner_id = ?';
}

function account_delete_contacts_central_sql(string $database): ?string
{
    $qualified = account_delete_qualified($database, 'contacts');
    if ($qualified === null) {
        return null;
    }
    return 'DELETE FROM ' . $qualified . ' WHERE contact_id = ? OR owner_id = ?';
}

function account_delete_newbie_sql(string $column): ?string
{
    if ($column !== 'recipient_id' && $column !== 'newbie_id') {
        return null;
    }
    return 'DELETE FROM newbieq WHERE ' . $column . ' = ?';
}

function account_delete_by_id_sql(string $table): ?string
{
    if ($table !== 'members_counters' && $table !== 'members_last_login_time' && $table !== 'saved_vars') {
        return null;
    }
    $column = $table === 'saved_vars' ? 'member_id' : 'id';
    return 'DELETE FROM ' . $table . ' WHERE ' . $column . ' = ?';
}

function account_delete_mail_sql(string $database, string $table): ?string
{
    $qualified = account_delete_qualified($database, $table);
    if ($qualified === null) {
        return null;
    }
    return 'DELETE FROM ' . $qualified . ' WHERE owner_id = ?';
}

function account_delete_templates_sql(string $database): ?string
{
    $qualified = account_delete_qualified($database, 'templates');
    if ($qualified === null) {
        return null;
    }
    return 'DELETE FROM ' . $qualified . ' WHERE user_id = ?';
}

function account_delete_photo_ids_sql(string $database, string $table): ?string
{
    $qualified = account_delete_qualified($database, $table);
    if ($qualified === null) {
        return null;
    }
    return 'SELECT id FROM ' . $qualified . ' WHERE owner_id = ?';
}

function account_delete_photo_rows_sql(string $database, string $table): ?string
{
    $qualified = account_delete_qualified($database, $table);
    if ($qualified === null) {
        return null;
    }
    return 'DELETE FROM ' . $qualified . ' WHERE owner_id = ?';
}

function account_delete_photo_side_sql(string $database, string $table): ?string
{
    if ($table !== 'photo_moderator' && $table !== 'photo_offer') {
        return null;
    }
    $qualified = account_delete_qualified($database, $table);
    if ($qualified === null) {
        return null;
    }
    return 'DELETE FROM ' . $qualified . ' WHERE user_id = ?';
}

function account_delete_status_sql(): string
{
    return "UPDATE members SET status = 'deleted' WHERE id = ?";
}

function account_delete_moderator_sql(): string
{
    return 'DELETE FROM moderator WHERE user_id = ?';
}

function account_delete_reason_sql(): string
{
    return 'REPLACE INTO members_unreg_reasons (id, reason_id, unreg_date, unreg_address) VALUES (?, ?, NOW(), ?)';
}

function account_delete_first_login_sql(string $database): ?string
{
    $qualified = account_delete_qualified($database, 'members_first_login');
    if ($qualified === null) {
        return null;
    }
    return 'DELETE FROM ' . $qualified . ' WHERE userid = ?';
}

function account_delete_counter_sql(string $name): ?string
{
    if ($name !== 'members_males' && $name !== 'members_females') {
        return null;
    }
    return 'UPDATE counters SET counter = counter - 1 WHERE name = \'' . $name . '\'';
}

function account_delete_photo_counter_sql(): string
{
    return 'UPDATE counters SET counter = counter - ? WHERE name = \'photo_num\'';
}

/**
 * @param list<mixed> $params
 */
function account_delete_bind(mysqli_stmt $stmt, string $types, array $params): bool
{
    if ($types === '') {
        return true;
    }
    $refs = array();
    foreach ($params as $i => $value) {
        $refs[$i] = &$params[$i];
    }
    return $stmt->bind_param($types, ...$refs);
}

/**
 * @param list<mixed> $params
 */
function account_delete_exec(int $memberId, string $step, string $sql, string $types, array $params, bool $required): int
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        if ($required) {
            account_delete_fail($memberId, $step . ' prepare', $db->errno);
        }
        app_log('account_delete', $step . ' prepare errno=' . $db->errno . ' member=' . $memberId);
        return -1;
    }
    if (!account_delete_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        if ($required) {
            account_delete_fail($memberId, $step, $errno);
        }
        app_log('account_delete', $step . ' errno=' . $errno . ' member=' . $memberId);
        return -1;
    }
    $affected = $stmt->affected_rows;
    $stmt->close();
    return $affected;
}

/**
 * @return list<array<string, mixed>>
 */
function account_delete_rows(int $memberId, string $step, string $sql, string $types, array $params): array
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        account_delete_fail($memberId, $step . ' prepare', $db->errno);
    }
    if (!account_delete_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        account_delete_fail($memberId, $step, $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        account_delete_fail($memberId, $step . ' result', $errno);
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

function account_delete_sql(int $memberId, string $step, ?string $sql): string
{
    if ($sql === null) {
        account_delete_fail($memberId, $step . ' sql', 0);
    }
    return $sql;
}

function account_delete_send(int $memberId, string $email): void
{
    if ($email === '' || !send_site_mail($email, 'Regisztrációd törlése', account_delete_mail_inner(), true)) {
        app_log('account_delete', 'level member=' . $memberId);
    }
}

function account_delete_run(int $memberId, int $reason): void
{
    if ($memberId < 1 || account_delete_reason($reason) === null) {
        account_delete_fail($memberId, 'bemenet', 0);
    }

    $member = account_delete_rows($memberId, 'members', account_delete_member_sql(), 'i', array($memberId));
    if (!isset($member[0]['status'])) {
        account_delete_fail($memberId, 'nincs members', 0);
    }
    $status = (string) $member[0]['status'];
    $blocked = account_delete_status_error($status);
    if ($blocked !== null) {
        account_delete_error($blocked, 409);
    }
    $source = account_delete_datas_table($status);
    if ($source === null) {
        account_delete_fail($memberId, 'adattabla', 0);
    }
    $gender = from_db_charset((string) ($member[0]['gender'] ?? ''));

    if (account_delete_mail_needed($reason)) {
        $email = '';
        if (isset($_SESSION['sess_member_all_data']['m_email'])) {
            $email = trim((string) $_SESSION['sess_member_all_data']['m_email']);
        }
        account_delete_send($memberId, $email);
    }

    account_delete_exec($memberId, 'online', account_delete_online_sql(), 'i', array($memberId), true);
    account_delete_exec($memberId, 'online mgw', account_delete_online_mgw_sql(), 'i', array($memberId), true);
    account_delete_exec($memberId, 'refresh', account_delete_refresh_sql(), 'i', array($memberId), true);
    account_delete_exec($memberId, 'badge', account_delete_badge_sql(), 'i', array($memberId), true);

    $contactsDb = (string) DB_CONTACTS_DBNAME;
    foreach (account_delete_contact_shards() as $shard) {
        $sql = account_delete_sql($memberId, 'contact shard', account_delete_contact_id_sql($contactsDb, $shard));
        account_delete_exec($memberId, 'contact shard', $sql, 'i', array($memberId), true);
    }
    $ownContacts = shard_contacts_table($memberId);
    $ownerSql = account_delete_sql(
        $memberId,
        'contact owner',
        $ownContacts === null ? null : account_delete_contact_owner_sql($contactsDb, $ownContacts)
    );
    account_delete_exec($memberId, 'contact owner', $ownerSql, 'i', array($memberId), true);
    $central = account_delete_sql($memberId, 'contacts', account_delete_contacts_central_sql($contactsDb));
    account_delete_exec($memberId, 'contacts', $central, 'ii', array($memberId, $memberId), true);

    foreach (array('recipient_id', 'newbie_id') as $column) {
        $sql = account_delete_sql($memberId, 'newbieq', account_delete_newbie_sql($column));
        account_delete_exec($memberId, 'newbieq', $sql, 'i', array($memberId), true);
    }

    $archive = account_delete_sql($memberId, 'archive', account_delete_archive_sql($source));
    $copied = account_delete_exec($memberId, 'archive', $archive, 'i', array($memberId), true);
    if ($copied < 1) {
        account_delete_fail($memberId, 'archive ures', 0);
    }
    $dropSource = account_delete_sql($memberId, 'forras', account_delete_source_delete_sql($source));
    account_delete_exec($memberId, 'forras', $dropSource, 'i', array($memberId), true);

    foreach (array('members_counters', 'members_last_login_time') as $table) {
        $sql = account_delete_sql($memberId, $table, account_delete_by_id_sql($table));
        account_delete_exec($memberId, $table, $sql, 'i', array($memberId), true);
    }

    $mailDb = (string) DB_MAIL_DBNAME;
    $mailTable = shard_mail_table($memberId);
    $mailSql = account_delete_sql(
        $memberId,
        'mail',
        $mailTable === null ? null : account_delete_mail_sql($mailDb, $mailTable)
    );
    account_delete_exec($memberId, 'mail', $mailSql, 'i', array($memberId), true);
    $templates = account_delete_sql($memberId, 'templates', account_delete_templates_sql($mailDb));
    account_delete_exec($memberId, 'templates', $templates, 'i', array($memberId), true);

    $photosDb = (string) DB_PHOTOS_DBNAME;
    $photosTable = shard_photos_table($memberId);
    $photoSelect = account_delete_sql(
        $memberId,
        'photo ids',
        $photosTable === null ? null : account_delete_photo_ids_sql($photosDb, $photosTable)
    );
    $photos = account_delete_rows($memberId, 'photo ids', $photoSelect, 'i', array($memberId));
    $dir = photo_album_dir($memberId);
    if ($dir === null) {
        app_log('account_delete', 'PHOTO_DIR ures member=' . $memberId);
    }
    $photoCount = 0;
    foreach ($photos as $photo) {
        $photoId = isset($photo['id']) ? (int) $photo['id'] : 0;
        if ($photoId < 1) {
            continue;
        }
        $photoCount++;
        if ($dir !== null) {
            photo_album_unlink($dir, $photoId);
        }
    }
    if ($photoCount > 0) {
        account_delete_exec($memberId, 'photo_num', account_delete_photo_counter_sql(), 'i', array($photoCount), false);
    }
    $photoDelete = account_delete_sql(
        $memberId,
        'photos',
        $photosTable === null ? null : account_delete_photo_rows_sql($photosDb, $photosTable)
    );
    account_delete_exec($memberId, 'photos', $photoDelete, 'i', array($memberId), true);
    foreach (array('photo_moderator', 'photo_offer') as $side) {
        $sql = account_delete_sql($memberId, $side, account_delete_photo_side_sql($photosDb, $side));
        account_delete_exec($memberId, $side, $sql, 'i', array($memberId), true);
    }

    account_delete_exec($memberId, 'status', account_delete_status_sql(), 'i', array($memberId), true);
    account_delete_exec($memberId, 'moderator', account_delete_moderator_sql(), 'i', array($memberId), true);

    $ip = filter_var((string) ($_SERVER['REMOTE_ADDR'] ?? ''), FILTER_VALIDATE_IP);
    $address = $ip !== false ? $ip : '';
    account_delete_exec($memberId, 'reason', account_delete_reason_sql(), 'iis', array($memberId, $reason, $address), true);

    $saved = account_delete_sql($memberId, 'saved_vars', account_delete_by_id_sql('saved_vars'));
    account_delete_exec($memberId, 'saved_vars', $saved, 'i', array($memberId), true);

    $logsDb = (string) DB_LOGS_DBNAME;
    $firstLogin = account_delete_sql($memberId, 'first login', account_delete_first_login_sql($logsDb));
    account_delete_exec($memberId, 'first login', $firstLogin, 'i', array($memberId), true);

    $counter = account_delete_sql($memberId, 'counter', account_delete_counter_sql(account_delete_gender_counter($gender)));
    account_delete_exec($memberId, 'counter', $counter, '', array(), false);

    $_SESSION = array();
    session_destroy();
    ga4_track('account_delete', array('reason' => $reason), $memberId);
    json_response(array('success' => true));
}
