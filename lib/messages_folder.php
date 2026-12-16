<?php
/**
 * Csevegés mappa a néző saját mail shardján.
 * trash: folder_name Szemetes. restore: üres mappa. delete: a sorok törlése.
 * A partner shardja nem változik. Nulla érintett sor is siker.
 * Minden írás a masteren megy.
 */

require_once __DIR__ . '/messages_thread.php';

/** A kliensnek adott szöveg. Az okot nem árulja el. */
const MESSAGES_FOLDER_ERROR = 'Sikertelen';

/**
 * @return array{error: string, status: int}|array{partner_id: int, action: string}
 */
function messages_folder_parse(?array $json): array
{
    if (!is_array($json) || !array_key_exists('partner_id', $json) || !array_key_exists('action', $json)) {
        return array('error' => MESSAGES_FOLDER_ERROR, 'status' => 400);
    }
    $partnerId = messages_thread_parse_id($json['partner_id'], MESSAGES_THREAD_MEMBER_MAX);
    if ($partnerId === null) {
        return array('error' => MESSAGES_FOLDER_ERROR, 'status' => 400);
    }
    $action = $json['action'];
    if ($action !== 'trash' && $action !== 'restore' && $action !== 'delete') {
        return array('error' => MESSAGES_FOLDER_ERROR, 'status' => 400);
    }
    return array('partner_id' => $partnerId, 'action' => $action);
}

function messages_folder_sql(string $mailDb, string $mailTable, string $action): string
{
    $table = '`' . $mailDb . '`.`' . $mailTable . '`';
    $where = 'WHERE (sender_id = ? OR recipient_id = ?) AND owner_id = ?';
    if ($action === 'delete') {
        return 'DELETE FROM ' . $table . "\n" . $where;
    }
    $folder = $action === 'trash' ? 'Szemetes' : '';
    return 'UPDATE ' . $table . "\nSET folder_name = '" . $folder . "'\n" . $where;
}

/**
 * @param list<mixed> $params
 */
function messages_folder_bind(mysqli_stmt $stmt, string $types, array $params): bool
{
    $refs = array();
    foreach ($params as $i => $value) {
        $refs[$i] = &$params[$i];
    }
    return $stmt->bind_param($types, ...$refs);
}

/**
 * @param list<mixed> $params
 */
function messages_folder_exec(int $memberId, string $step, string $sql, string $types, array $params): bool
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        app_log('messages_folder', $step . ' member=' . $memberId . ' errno=' . $db->errno);
        return false;
    }
    if (!messages_folder_bind($stmt, $types, $params)) {
        $stmt->close();
        app_log('messages_folder', $step . ' bind member=' . $memberId);
        return false;
    }
    if (!$stmt->execute()) {
        app_log('messages_folder', $step . ' member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $stmt->close();
    return true;
}

function messages_folder_error(string $code, int $status): never
{
    json_response(array('success' => false, 'error' => $code), $status);
}

function messages_folder_fail(int $memberId, string $step, int $errno): never
{
    app_log('messages_folder', $step . ' member=' . $memberId . ' errno=' . $errno);
    json_response(array('success' => false, 'error' => MESSAGES_FOLDER_ERROR), 500);
}

/**
 * @param array{partner_id: int, action: string} $input
 */
function messages_folder_deliver(int $memberId, array $input): void
{
    $partnerId = $input['partner_id'];
    $action = $input['action'];
    if ($memberId === $partnerId) {
        messages_folder_error(MESSAGES_FOLDER_ERROR, 400);
    }
    $mailDb = defined('DB_MAIL_DBNAME') ? shard_safe_db_name((string) DB_MAIL_DBNAME) : null;
    $mailTable = shard_mail_table($memberId);
    if ($mailDb === null || $mailTable === null) {
        messages_folder_fail($memberId, 'shard', 0);
    }
    if (!messages_folder_exec(
        $memberId,
        $action,
        messages_folder_sql($mailDb, $mailTable, $action),
        'iii',
        array($partnerId, $partnerId, $memberId)
    )) {
        messages_folder_fail($memberId, $action, 0);
    }
    json_response(array('success' => true), 200);
}
