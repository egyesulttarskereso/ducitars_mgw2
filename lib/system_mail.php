<?php
/**
 * Kacsintás és pár-kérdés levele a két mail shardba, tárgy mezővel.
 * A levél kapcsolat a shardba és a központi contacts táblába is bekerül.
 */

require_once __DIR__ . '/shard_tables.php';

function system_mail_fail(string $channel, string $message): never
{
    app_log($channel, $message);
    json_response(array('success' => false, 'error' => 'server'), 500);
}

/**
 * @param list<int|string> $values
 */
function system_mail_bind(mysqli_stmt $stmt, string $types, array $values): bool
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
 * @return array<string, mixed>|null
 */
function system_mail_one(string $channel, string $label, string $sql, string $types, array $params): ?array
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        system_mail_fail($channel, $label . ' prepare errno=' . $db->errno);
    }
    if (!system_mail_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        system_mail_fail($channel, $label . ' exec errno=' . $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        system_mail_fail($channel, $label . ' result errno=' . $errno);
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    return is_array($row) ? $row : null;
}

/**
 * @param list<int|string> $params
 * @return list<array<string, mixed>>
 */
function system_mail_rows(string $channel, string $label, string $sql, string $types, array $params): array
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        system_mail_fail($channel, $label . ' prepare errno=' . $db->errno);
    }
    if (!system_mail_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        system_mail_fail($channel, $label . ' exec errno=' . $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        system_mail_fail($channel, $label . ' result errno=' . $errno);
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
function system_mail_exec(string $channel, string $label, string $sql, string $types, array $params): void
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        system_mail_fail($channel, $label . ' prepare errno=' . $db->errno);
    }
    if (!system_mail_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        system_mail_fail($channel, $label . ' exec errno=' . $errno);
    }
    $stmt->close();
}

function system_mail_cut(string $text, int $max): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $max, 'UTF-8');
    }
    if (preg_match('/^.{0,' . $max . '}/u', $text, $match) === 1) {
        return $match[0];
    }
    return substr($text, 0, $max);
}

function system_mail_insert_sql(string $db, string $table): string
{
    return 'INSERT INTO `' . $db . '`.`' . $table . '`
        (txt, subject, sender_id, recipient_id, owner_id, send_time, folder_name, status, thread_id, attachments)
        VALUES (\'\', ?, ?, ?, ?, ?, ?, \'Unread\', ?, \'\')';
}

function system_mail_insert(
    string $channel,
    string $db,
    string $table,
    int $senderId,
    int $recipientId,
    int $ownerId,
    string $subject,
    string $folder,
    string $threadId,
    string $now
): void {
    $subjectDb = to_db_charset(system_mail_cut($subject, 50));
    $folderDb = to_db_charset(system_mail_cut($folder, 50));
    system_mail_exec(
        $channel,
        'mail insert',
        system_mail_insert_sql($db, $table),
        'siiisss',
        array($subjectDb, $senderId, $recipientId, $ownerId, $now, $folderDb, $threadId)
    );
}

function system_mail_letter_read_sql(string $db, string $table): string
{
    return 'SELECT id FROM `' . $db . '`.`' . $table . '`
        WHERE owner_id = ? AND contact_id = ? AND contact_type = ? LIMIT 1';
}

function system_mail_letter_write_sql(string $db, string $table): string
{
    return 'INSERT INTO `' . $db . '`.`' . $table . '` (owner_id, contact_id, contact_type) VALUES (?, ?, ?)';
}

function system_mail_ensure_letter(string $channel, string $db, string $table, int $ownerId, int $contactId): void
{
    $letter = to_db_charset('levél');
    $row = system_mail_one(
        $channel,
        'letter read',
        system_mail_letter_read_sql($db, $table),
        'iis',
        array($ownerId, $contactId, $letter)
    );
    if ($row !== null) {
        return;
    }
    system_mail_exec(
        $channel,
        'letter write',
        system_mail_letter_write_sql($db, $table),
        'iis',
        array($ownerId, $contactId, $letter)
    );
}

function system_mail_link_pair(string $channel, int $senderId, int $recipientId): void
{
    $dbName = shard_safe_db_name((string) DB_CONTACTS_DBNAME);
    $senderTable = shard_contacts_table($senderId);
    $recipientTable = shard_contacts_table($recipientId);
    if ($dbName === null || $senderTable === null || $recipientTable === null) {
        system_mail_fail($channel, 'contacts shard');
    }
    system_mail_ensure_letter($channel, $dbName, $senderTable, $senderId, $recipientId);
    system_mail_ensure_letter($channel, $dbName, 'contacts', $senderId, $recipientId);
    system_mail_ensure_letter($channel, $dbName, $recipientTable, $recipientId, $senderId);
    system_mail_ensure_letter($channel, $dbName, 'contacts', $recipientId, $senderId);
}
