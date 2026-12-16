<?php
/**
 * Pipálható kapcsolatok törlése. Kedvenc, tiltott vagy érdektelen,
 * legfeljebb egy lap (20) partner. A saját shard és a központi contacts
 * ugyanazzal a törléssel megy, mint a contacts_add egy sora, IN listával.
 * A partner shardját nem nyitja meg, értesítést nem küld. Írás a masteren.
 */

require_once __DIR__ . '/contacts_add.php';
require_once __DIR__ . '/badge_push.php';

const CONTACTS_REMOVE_MAX = 20;
const CONTACTS_REMOVE_MEMBER_MAX = 16777215;

function contacts_remove_fail(int $memberId, string $step, int $errno): never
{
    app_log('contacts_remove', $step . ' member=' . $memberId . ' errno=' . $errno);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

function contacts_remove_error(string $code, int $status): never
{
    json_response(array('success' => false, 'error' => $code), $status);
}

/**
 * @return array{error: string}|array{type: string, partner_ids: list<int>}
 */
function contacts_remove_parse(?array $json, int $memberId): array
{
    $bad = array('error' => 'bad_request');
    if (!is_array($json) || !isset($json['type']) || !is_string($json['type']) || !isset($json['partner_ids'])) {
        return $bad;
    }
    $type = trim($json['type']);
    if ($type !== 'kedvenc' && $type !== 'tiltott' && $type !== 'érdektelen') {
        return $bad;
    }
    $rawIds = $json['partner_ids'];
    if (is_string($rawIds)) {
        $rawIds = trim($rawIds) === '' ? array() : explode(',', $rawIds);
    }
    if (!is_array($rawIds) || $rawIds === array()) {
        return $bad;
    }
    $ids = array();
    foreach ($rawIds as $value) {
        $id = messages_thread_parse_id($value, CONTACTS_REMOVE_MEMBER_MAX);
        if ($id === null || $id === $memberId) {
            return $bad;
        }
        $ids[$id] = $id;
    }
    $ids = array_values($ids);
    if (count($ids) < 1 || count($ids) > CONTACTS_REMOVE_MAX) {
        return $bad;
    }
    return array('type' => $type, 'partner_ids' => $ids);
}

function contacts_remove_delete_sql(string $db, string $table, int $count): ?string
{
    if (shard_safe_db_name($db) === null || $count < 1 || $count > CONTACTS_REMOVE_MAX) {
        return null;
    }
    if ($table !== 'contacts' && preg_match('/^contacts_0[0-9]{3}$/', $table) !== 1) {
        return null;
    }
    $marks = implode(',', array_fill(0, $count, '?'));
    return 'DELETE FROM `' . $db . '`.`' . $table . '`
WHERE owner_id = ? AND contact_type = ? AND contact_id IN (' . $marks . ')';
}

/**
 * @param list<mixed> $params
 */
function contacts_remove_exec(int $memberId, string $step, string $sql, string $types, array $params): bool
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        app_log('contacts_remove', $step . ' prepare member=' . $memberId . ' errno=' . $db->errno);
        return false;
    }
    if (!contacts_add_bind($stmt, $types, $params) || !$stmt->execute()) {
        app_log('contacts_remove', $step . ' member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $stmt->close();
    return true;
}

/**
 * @param array{type: string, partner_ids: list<int>} $input
 */
function contacts_remove_deliver(int $memberId, array $input): void
{
    $ids = $input['partner_ids'];
    $contactsDb = defined('DB_CONTACTS_DBNAME') ? shard_safe_db_name((string) DB_CONTACTS_DBNAME) : null;
    $ownerTable = shard_contacts_table($memberId);
    $shardSql = $contactsDb === null || $ownerTable === null
        ? null
        : contacts_remove_delete_sql($contactsDb, $ownerTable, count($ids));
    $centralSql = $contactsDb === null
        ? null
        : contacts_remove_delete_sql($contactsDb, 'contacts', count($ids));
    if ($shardSql === null || $centralSql === null) {
        contacts_remove_fail($memberId, 'sql', 0);
    }
    $stored = contacts_add_stored_type($input['type']);
    $types = 'is' . str_repeat('i', count($ids));
    $params = array_merge(array($memberId, $stored), $ids);
    if (!contacts_remove_exec($memberId, 'shard', $shardSql, $types, $params)) {
        contacts_remove_fail($memberId, 'shard', 0);
    }
    if (!contacts_remove_exec($memberId, 'central', $centralSql, $types, $params)) {
        contacts_remove_fail($memberId, 'central', 0);
    }
    badge_push_deliver($memberId, '/kapcsolataim', false, '', '');
    json_response(array(
        'success' => true,
        'contact_type' => $input['type'],
        'removed' => count($ids),
    ), 200);
}
