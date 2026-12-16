<?php
/**
 * A központi contacts pótlása a contacts_0000–contacts_0999 shardokból.
 * A shard saját id-je nem kerül át: minden shard 1-től számoz, a központi
 * tábla pedig új BIGINT id-t kap. A hiány a (owner_id, contact_id,
 * contact_type) hármas. A NULL vagy üres típus kimarad, a központi oszlop
 * NOT NULL.
 */

require_once __DIR__ . '/shard_tables.php';

const CONTACTS_MIRROR_SHARD_LAST = 999;
const CONTACTS_MIRROR_WINDOW = 2000;
const CONTACTS_MIRROR_BUDGET_SEC = 25.0;
const CONTACTS_MIRROR_MAX_SCAN = 50000;

/**
 * @return array{error: string}|array{shard: int, after_id: string, apply: bool}
 */
function contacts_mirror_parse(mixed $json): array
{
    if (!is_array($json)) {
        return array('error' => 'bad_request');
    }
    if (!array_key_exists('shard', $json) || !array_key_exists('after_id', $json) || !array_key_exists('apply', $json)) {
        return array('error' => 'bad_request');
    }
    $shard = $json['shard'];
    if (is_string($shard) && preg_match('/^[0-9]{1,3}$/', $shard) === 1) {
        $shard = (int) $shard;
    }
    if (!is_int($shard) || $shard < 0 || $shard > CONTACTS_MIRROR_SHARD_LAST) {
        return array('error' => 'bad_request');
    }
    $afterId = contacts_mirror_id($json['after_id']);
    if ($afterId === null) {
        return array('error' => 'bad_request');
    }
    $apply = $json['apply'];
    if ($apply !== true && $apply !== false && $apply !== 0 && $apply !== 1) {
        return array('error' => 'bad_request');
    }
    return array(
        'shard' => $shard,
        'after_id' => $afterId,
        'apply' => $apply === true || $apply === 1,
    );
}

function contacts_mirror_next_id(string $id): string
{
    if (extension_loaded('bcmath')) {
        return bcadd($id, '1', 0);
    }
    return (string) ((int) $id + 1);
}

function contacts_mirror_id(mixed $value): ?string
{
    if (is_int($value)) {
        if ($value < 0) {
            return null;
        }
        return (string) $value;
    }
    if (!is_string($value) || preg_match('/^[0-9]{1,18}$/', $value) !== 1) {
        return null;
    }
    $trimmed = ltrim($value, '0');
    return $trimmed === '' ? '0' : $trimmed;
}

function contacts_mirror_table(int $shard): ?string
{
    if ($shard < 0 || $shard > CONTACTS_MIRROR_SHARD_LAST) {
        return null;
    }
    return 'contacts_' . str_pad((string) $shard, 4, '0', STR_PAD_LEFT);
}

function contacts_mirror_window_sql(string $db, string $table): string
{
    $limit = CONTACTS_MIRROR_WINDOW;
    return 'SELECT COUNT(*) AS n,
SUM(CASE WHEN contact_type IS NULL OR contact_type = \'\' THEN 1 ELSE 0 END) AS nulls,
MAX(id) AS hi
FROM (
    SELECT id, contact_type
    FROM `' . $db . '`.`' . $table . '`
    WHERE id >= ?
    ORDER BY id
    LIMIT ' . $limit . '
) w';
}

function contacts_mirror_missing_sql(string $db, string $table, bool $insert): string
{
    $head = $insert
        ? 'INSERT INTO `' . $db . '`.`contacts` (owner_id, contact_id, contact_type)
SELECT DISTINCT s.owner_id, s.contact_id, s.contact_type'
        : 'SELECT COUNT(*) AS missing FROM (
    SELECT DISTINCT s.owner_id, s.contact_id, s.contact_type';
    $tail = $insert
        ? ''
        : '
) d';
    return $head . '
FROM `' . $db . '`.`' . $table . '` s
WHERE s.id >= ? AND s.id <= ?
  AND s.contact_type IS NOT NULL
  AND s.contact_type <> \'\'
  AND NOT EXISTS (
    SELECT 1
    FROM `' . $db . '`.`contacts` c FORCE INDEX (`owner_id`)
    WHERE c.owner_id = s.owner_id
      AND c.contact_id = s.contact_id
      AND c.contact_type = s.contact_type
  )' . $tail;
}

/**
 * @param list<mixed> $params
 */
function contacts_mirror_bind(mysqli_stmt $stmt, string $types, array $params): bool
{
    $refs = array();
    foreach ($params as $i => $value) {
        $refs[$i] = &$params[$i];
    }
    return $stmt->bind_param($types, ...$refs);
}

/**
 * @return array{n: int, nulls: int, hi: string}|array{empty: true}|null
 */
function contacts_mirror_window(Mgw2Db $conn, string $dbName, string $table, string $afterId): ?array
{
    $stmt = $conn->prepare(contacts_mirror_window_sql($dbName, $table));
    if ($stmt === false) {
        app_log('contacts_mirror', 'window prepare ' . $table . ' errno=' . $conn->errno);
        return null;
    }
    if (!contacts_mirror_bind($stmt, 's', array($afterId))) {
        $stmt->close();
        app_log('contacts_mirror', 'window bind ' . $table);
        return null;
    }
    if (!$stmt->execute()) {
        app_log('contacts_mirror', 'window exec ' . $table . ' errno=' . $stmt->errno);
        $stmt->close();
        return null;
    }
    $result = $stmt->get_result();
    if ($result === false) {
        app_log('contacts_mirror', 'window result ' . $table . ' errno=' . $stmt->errno);
        $stmt->close();
        return null;
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    if (!is_array($row)) {
        app_log('contacts_mirror', 'window empty result ' . $table);
        return null;
    }
    $n = (int) $row['n'];
    if ($n < 1) {
        return array('empty' => true);
    }
    $hi = contacts_mirror_id((string) $row['hi']);
    if ($hi === null || $hi === '0') {
        app_log('contacts_mirror', 'window hi ' . $table);
        return null;
    }
    return array(
        'n' => $n,
        'nulls' => (int) $row['nulls'],
        'hi' => $hi,
    );
}

function contacts_mirror_count_window(Mgw2Db $conn, string $dbName, string $table, string $afterId, string $hi): ?int
{
    $stmt = $conn->prepare(contacts_mirror_missing_sql($dbName, $table, false));
    if ($stmt === false) {
        app_log('contacts_mirror', 'count prepare ' . $table . ' errno=' . $conn->errno);
        return null;
    }
    if (!contacts_mirror_bind($stmt, 'ss', array($afterId, $hi))) {
        $stmt->close();
        app_log('contacts_mirror', 'count bind ' . $table);
        return null;
    }
    if (!$stmt->execute()) {
        app_log('contacts_mirror', 'count exec ' . $table . ' errno=' . $stmt->errno);
        $stmt->close();
        return null;
    }
    $result = $stmt->get_result();
    if ($result === false) {
        app_log('contacts_mirror', 'count result ' . $table . ' errno=' . $stmt->errno);
        $stmt->close();
        return null;
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    if (!is_array($row)) {
        app_log('contacts_mirror', 'count empty ' . $table);
        return null;
    }
    return (int) $row['missing'];
}

function contacts_mirror_insert_window(Mgw2Db $conn, string $dbName, string $table, string $afterId, string $hi): ?int
{
    $stmt = $conn->prepare(contacts_mirror_missing_sql($dbName, $table, true));
    if ($stmt === false) {
        app_log('contacts_mirror', 'insert prepare ' . $table . ' errno=' . $conn->errno);
        return null;
    }
    if (!contacts_mirror_bind($stmt, 'ss', array($afterId, $hi))) {
        $stmt->close();
        app_log('contacts_mirror', 'insert bind ' . $table);
        return null;
    }
    if (!$stmt->execute()) {
        app_log('contacts_mirror', 'insert exec ' . $table . ' errno=' . $stmt->errno);
        $stmt->close();
        return null;
    }
    $inserted = (int) $stmt->affected_rows;
    $stmt->close();
    if ($inserted < 0) {
        app_log('contacts_mirror', 'insert rows ' . $table);
        return null;
    }
    return $inserted;
}

/**
 * Egy időkeretes szelet. A kurzor csak sikeres ablak után lép.
 * Olvasás és írás is a masteren megy. Az INSERT nem ad id-t: a
 * contacts.id AUTO_INCREMENT osztja ki.
 *
 * @param array{shard: int, after_id: string, apply: bool} $input
 * @return array<string, mixed>
 */
function contacts_mirror_step(array $input): array
{
    $shard = $input['shard'];
    $afterId = $input['after_id'];
    $apply = $input['apply'];
    $dbName = defined('DB_CONTACTS_DBNAME') ? shard_safe_db_name((string) DB_CONTACTS_DBNAME) : null;
    if ($dbName === null) {
        app_log('contacts_mirror', 'db name');
        return array('ok' => false, 'error' => 'server', 'shard' => $shard, 'after_id' => $afterId);
    }
    $conn = db();
    $started = microtime(true);
    $fromShard = $shard;
    $fromAfter = $afterId;
    $scanned = 0;
    $missing = 0;
    $inserted = 0;
    $skippedNull = 0;
    $done = false;

    while ((microtime(true) - $started) < CONTACTS_MIRROR_BUDGET_SEC && $scanned < CONTACTS_MIRROR_MAX_SCAN) {
        $table = contacts_mirror_table($shard);
        if ($table === null) {
            app_log('contacts_mirror', 'table shard=' . $shard);
            return array('ok' => false, 'error' => 'server', 'shard' => $shard, 'after_id' => $afterId);
        }
        $window = contacts_mirror_window($conn, $dbName, $table, $afterId);
        if ($window === null) {
            return array('ok' => false, 'error' => 'server', 'shard' => $shard, 'after_id' => $afterId);
        }
        if (isset($window['empty'])) {
            if ($shard >= CONTACTS_MIRROR_SHARD_LAST) {
                $done = true;
                break;
            }
            $shard++;
            $afterId = '0';
            continue;
        }
        $found = $apply
            ? contacts_mirror_insert_window($conn, $dbName, $table, $afterId, $window['hi'])
            : contacts_mirror_count_window($conn, $dbName, $table, $afterId, $window['hi']);
        if ($found === null) {
            return array('ok' => false, 'error' => 'server', 'shard' => $shard, 'after_id' => $afterId);
        }
        $scanned += $window['n'];
        $skippedNull += $window['nulls'];
        if ($apply) {
            $inserted += $found;
        } else {
            $missing += $found;
        }
        $afterId = contacts_mirror_next_id($window['hi']);
    }

    return array(
        'ok' => true,
        'apply' => $apply,
        'shard_from' => $fromShard,
        'after_from' => $fromAfter,
        'next_shard' => $shard,
        'next_after_id' => $afterId,
        'scanned' => $scanned,
        'missing' => $missing,
        'inserted' => $inserted,
        'skipped_null' => $skippedNull,
        'done' => $done,
        'elapsed_ms' => (int) round((microtime(true) - $started) * 1000),
    );
}
