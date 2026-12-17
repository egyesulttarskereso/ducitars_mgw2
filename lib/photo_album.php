<?php
/**
 * Saját fotóalbum. A legnagyobb order_id a profilkép. A lista 12-es lap,
 * a masterről. Az írás is a masteren megy, a photos shard MyISAM, ezért a
 * sorrend és az új sor LOCK TABLES alatt készül. A leírás nem megy ki
 * és nem jön be. A láthatóság vip mezőjét a kliens adja.
 */

require_once __DIR__ . '/shard_tables.php';
require_once __DIR__ . '/photo_url.php';

const PHOTO_ALBUM_PAGE = 12;
const PHOTO_ALBUM_ID_MAX = 9999999999;
const PHOTO_ALBUM_ORDER_MAX = 2000;

function photo_album_channel(): string
{
    $name = $GLOBALS['mgw2_api_name'] ?? '';
    if (!is_string($name) || preg_match('/^[a-z0-9_]+$/', $name) !== 1) {
        return 'photo_album';
    }
    return $name;
}

function photo_album_fail(string $step, int $memberId): never
{
    app_log(photo_album_channel(), $step . ' member=' . $memberId);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

function photo_album_error(string $code, int $status): never
{
    json_response(array('success' => false, 'error' => $code), $status);
}

function photo_album_member(): int
{
    $memberId = (int) ($_SESSION['sess_member_id'] ?? 0);
    if ($memberId <= 0) {
        photo_album_error('A munkamenet lejárt', 401);
    }
    return $memberId;
}

/**
 * @return array<string, mixed>
 */
function photo_album_json_body(): array
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && $raw !== '') {
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            photo_album_error('bad_request', 400);
        }
        return $json;
    }
    return $_POST;
}

function photo_album_photos_db(): ?string
{
    if (!defined('DB_PHOTOS_DBNAME')) {
        return null;
    }
    return shard_safe_db_name((string) DB_PHOTOS_DBNAME);
}

function photo_album_qualified(string $db, string $table): ?string
{
    if (shard_safe_db_name($db) === null || preg_match('/^photos_[0-9]{2}$/', $table) !== 1) {
        return null;
    }
    return '`' . $db . '`.`' . $table . '`';
}

function photo_album_side_table(string $db, string $table): ?string
{
    if (shard_safe_db_name($db) === null || ($table !== 'photo_moderator' && $table !== 'photo_offer')) {
        return null;
    }
    return '`' . $db . '`.`' . $table . '`';
}

/** active és a legacy gold/registered a members_datas. A törölt és a hibernált a saját táblája. */
function photo_album_datas_table(string $status): ?string
{
    return match ($status) {
        'active', 'registered', 'gold' => 'members_datas',
        'hibernated' => 'members_datas_hibernated',
        'deleted' => 'members_datas_archive',
        default => null,
    };
}

function photo_album_dir(int $memberId): ?string
{
    $suffix = shard_photos_suffix($memberId);
    $root = defined('PHOTO_DIR') ? rtrim((string) PHOTO_DIR, '/\\') : '';
    if ($suffix === null || $root === '') {
        return null;
    }
    return $root . DIRECTORY_SEPARATOR . $suffix;
}

/**
 * @param list<mixed> $params
 */
function photo_album_bind(mysqli_stmt $stmt, string $types, array $params): bool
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
function photo_album_stmt(bool $slave, string $sql, string $types, array $params): mysqli_stmt|false
{
    $db = db($slave);
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        photo_album_log_db('prepare', $db->errno, (string) $db->error, $sql);
        return false;
    }
    if (!photo_album_bind($stmt, $types, $params) || !$stmt->execute()) {
        photo_album_log_db('exec', $stmt->errno, (string) $stmt->error, $sql);
        $stmt->close();
        return false;
    }
    return $stmt;
}

/**
 * @param list<mixed> $params
 * @return array<string, mixed>|null|false
 */
function photo_album_one(bool $slave, string $sql, string $types, array $params): array|null|false
{
    $stmt = photo_album_stmt($slave, $sql, $types, $params);
    if ($stmt === false) {
        return false;
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $stmt->close();
        return false;
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    return is_array($row) ? $row : null;
}

/**
 * @param list<mixed> $params
 * @return list<array<string, mixed>>|null
 */
function photo_album_rows(bool $slave, string $sql, string $types, array $params): ?array
{
    $stmt = photo_album_stmt($slave, $sql, $types, $params);
    if ($stmt === false) {
        return null;
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $stmt->close();
        return null;
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        if (is_array($row)) {
            $rows[] = $row;
        }
    }
    $stmt->close();
    return $rows;
}

/**
 * @param list<mixed> $params
 */
function photo_album_exec(string $sql, string $types, array $params): ?int
{
    $stmt = photo_album_stmt(false, $sql, $types, $params);
    if ($stmt === false) {
        return null;
    }
    $affected = $stmt->affected_rows;
    $stmt->close();
    return $affected;
}

function photo_album_summary_sql(string $db, string $table): ?string
{
    $qualified = photo_album_qualified($db, $table);
    if ($qualified === null) {
        return null;
    }
    return 'SELECT COUNT(p.id) AS total, MAX(p.order_id) AS max_order FROM ' . $qualified . ' p WHERE p.owner_id = ?';
}

function photo_album_page_sql(string $db, string $table): ?string
{
    $qualified = photo_album_qualified($db, $table);
    $moderator = photo_album_side_table($db, 'photo_moderator');
    if ($qualified === null || $moderator === null) {
        return null;
    }
    return 'SELECT p.id AS id, p.order_id AS order_id, p.upload_date AS upload_date, p.visible AS visible,
        IF(pm.user_id IS NULL, 0, 1) AS pending
        FROM ' . $qualified . ' p
        LEFT JOIN ' . $moderator . ' pm ON p.id = pm.photo_id AND p.owner_id = pm.user_id
        WHERE p.owner_id = ?
        ORDER BY p.order_id DESC
        LIMIT ' . PHOTO_ALBUM_PAGE . ' OFFSET ?';
}

function photo_album_ids_sql(string $db, string $table): ?string
{
    $qualified = photo_album_qualified($db, $table);
    if ($qualified === null) {
        return null;
    }
    return 'SELECT p.id AS id FROM ' . $qualified . ' p WHERE p.owner_id = ?';
}

function photo_album_insert_sql(string $db, string $table): ?string
{
    $qualified = photo_album_qualified($db, $table);
    if ($qualified === null) {
        return null;
    }
    return 'INSERT INTO ' . $qualified . ' (owner_id, order_id, upload_date) VALUES (?, ?, NOW())';
}

/**
 * LOCK TABLES alatt a lekérdezés nem használhat táblaálnevet: a p
 * a szervernek másik, nem zárolt tábla, és 1100-at ad.
 */
function photo_album_summary_locked_sql(string $db, string $table, int $memberId): ?string
{
    $qualified = photo_album_qualified($db, $table);
    if ($qualified === null || $memberId < 1) {
        return null;
    }
    return 'SELECT COUNT(id) AS total, MAX(order_id) AS max_order FROM ' . $qualified . ' WHERE owner_id = ' . $memberId;
}

function photo_album_ids_locked_sql(string $db, string $table, int $memberId): ?string
{
    $qualified = photo_album_qualified($db, $table);
    if ($qualified === null || $memberId < 1) {
        return null;
    }
    return 'SELECT id AS id FROM ' . $qualified . ' WHERE owner_id = ' . $memberId;
}

function photo_album_insert_locked_sql(string $db, string $table, int $memberId, int $orderId): ?string
{
    $qualified = photo_album_qualified($db, $table);
    if ($qualified === null || $memberId < 1 || $orderId < 0) {
        return null;
    }
    return 'INSERT INTO ' . $qualified . ' (owner_id, order_id, upload_date) VALUES (' . $memberId . ', ' . $orderId . ', NOW())';
}

function photo_album_bump_locked_sql(string $db, string $table, int $newOrder, int $memberId, int $oldOrder): ?string
{
    $qualified = photo_album_qualified($db, $table);
    if ($qualified === null || $memberId < 1 || $newOrder < 0 || $oldOrder < 0) {
        return null;
    }
    return 'UPDATE ' . $qualified . ' SET order_id = ' . $newOrder . ' WHERE owner_id = ' . $memberId . ' AND order_id = ' . $oldOrder;
}

function photo_album_order_locked_sql(string $db, string $table, int $orderId, int $memberId, int $photoId): ?string
{
    $qualified = photo_album_qualified($db, $table);
    if ($qualified === null || $memberId < 1 || $orderId < 1 || $photoId < 1) {
        return null;
    }
    return 'UPDATE ' . $qualified . ' SET order_id = ' . $orderId . ' WHERE owner_id = ' . $memberId . ' AND id = ' . $photoId;
}

function photo_album_bump_sql(string $db, string $table): ?string
{
    $qualified = photo_album_qualified($db, $table);
    if ($qualified === null) {
        return null;
    }
    return 'UPDATE ' . $qualified . ' SET order_id = ? WHERE owner_id = ? AND order_id = ?';
}

function photo_album_order_sql(string $db, string $table): ?string
{
    $qualified = photo_album_qualified($db, $table);
    if ($qualified === null) {
        return null;
    }
    return 'UPDATE ' . $qualified . ' SET order_id = ? WHERE owner_id = ? AND id = ?';
}

function photo_album_delete_sql(string $db, string $table): ?string
{
    $qualified = photo_album_qualified($db, $table);
    if ($qualified === null) {
        return null;
    }
    return 'DELETE FROM ' . $qualified . ' WHERE owner_id = ? AND id = ?';
}

function photo_album_visible_sql(string $db, string $table): ?string
{
    $qualified = photo_album_qualified($db, $table);
    if ($qualified === null) {
        return null;
    }
    return 'UPDATE ' . $qualified . ' SET visible = ? WHERE owner_id = ? AND id = ?';
}

function photo_album_exists_sql(string $db, string $table): ?string
{
    $qualified = photo_album_qualified($db, $table);
    if ($qualified === null) {
        return null;
    }
    return 'SELECT p.id AS id FROM ' . $qualified . ' p WHERE p.owner_id = ? AND p.id = ? LIMIT 1';
}

function photo_album_approved_sql(string $db, string $table): ?string
{
    $qualified = photo_album_qualified($db, $table);
    $moderator = photo_album_side_table($db, 'photo_moderator');
    if ($qualified === null || $moderator === null) {
        return null;
    }
    return 'SELECT COUNT(p.id) AS total FROM ' . $qualified . ' p
        LEFT JOIN ' . $moderator . ' pm ON p.id = pm.photo_id AND p.owner_id = pm.user_id
        WHERE p.owner_id = ? AND pm.user_id IS NULL';
}

function photo_album_moderator_insert_sql(string $db): ?string
{
    $table = photo_album_side_table($db, 'photo_moderator');
    if ($table === null) {
        return null;
    }
    return 'INSERT INTO ' . $table . ' (user_id, photo_id, upload_date) VALUES (?, ?, NOW())';
}

function photo_album_side_delete_sql(string $db, string $table): ?string
{
    $qualified = photo_album_side_table($db, $table);
    if ($qualified === null) {
        return null;
    }
    return 'DELETE FROM ' . $qualified . ' WHERE user_id = ? AND photo_id = ?';
}

function photo_album_lock_sql(string $db, string $table): ?string
{
    $qualified = photo_album_qualified($db, $table);
    if ($qualified === null) {
        return null;
    }
    return 'LOCK TABLES ' . $qualified . ' WRITE';
}

function photo_album_counter_sql(string $name, int $delta): ?string
{
    if (($name !== 'photo_num' && $name !== 'photo_users') || ($delta !== 1 && $delta !== -1)) {
        return null;
    }
    $op = $delta === 1 ? '+' : '-';
    return 'UPDATE counters SET counter = counter ' . $op . ' 1 WHERE name = \'' . $name . '\'';
}

function photo_album_has_photo_sql(string $table): ?string
{
    if ($table !== 'members_datas' && $table !== 'members_datas_hibernated' && $table !== 'members_datas_archive') {
        return null;
    }
    return 'UPDATE ' . $table . ' SET has_photo = \'no\' WHERE id = ?';
}

/** Pozitív egész, legfeljebb 10 számjegy. A 0 és a vezető nulla hibás. */
function photo_album_parse_id(mixed $value): ?int
{
    if (is_int($value)) {
        $text = (string) $value;
    } elseif (is_string($value)) {
        $text = trim($value);
    } else {
        return null;
    }
    if (preg_match('/^[1-9][0-9]*$/', $text) !== 1 || strlen($text) > 10) {
        return null;
    }
    $id = (int) $text;
    if ($id < 1 || $id > PHOTO_ALBUM_ID_MAX) {
        return null;
    }
    return $id;
}

function photo_album_offset(?array $json): ?int
{
    if ($json === null || !array_key_exists('offset', $json) || $json['offset'] === null || $json['offset'] === '') {
        return 0;
    }
    $value = $json['offset'];
    if (is_int($value)) {
        $text = (string) $value;
    } elseif (is_string($value)) {
        $text = trim($value);
    } else {
        return null;
    }
    if (preg_match('/^(0|[1-9][0-9]*)$/', $text) !== 1 || strlen($text) > 6) {
        return null;
    }
    return (int) $text;
}

/** null: üres vagy hiányzó. true/false: 1 vagy 0. A többi hibás. */
function photo_album_profile_flag(mixed $value): ?bool
{
    if (is_string($value)) {
        $value = trim($value);
    }
    if ($value === null || $value === '') {
        return null;
    }
    if ($value === true || $value === 1 || $value === '1') {
        return true;
    }
    if ($value === false || $value === 0 || $value === '0') {
        return false;
    }
    return null;
}

function photo_album_profile_flag_given(mixed $value): bool
{
    if (is_string($value)) {
        $value = trim($value);
    }
    return !($value === null || $value === '');
}

/**
 * Üres albumnál a jelzőtől függetlenül profilkép, order_id = max+1.
 * Igen: max+1, a régi profil marad mögötte. Nem: a régi profil max+1 lesz,
 * az új kép a régi maximumot kapja, tehát a második.
 *
 * @return array{new_order_id: int, bump_to: int|null, profile: bool}|null
 */
function photo_album_place(int $photoCount, int $currentMax, ?bool $setAsProfile): ?array
{
    if ($photoCount < 0 || $currentMax < 0 || $currentMax >= PHP_INT_MAX) {
        return null;
    }
    if ($photoCount === 0) {
        return array('new_order_id' => $currentMax + 1, 'bump_to' => null, 'profile' => true);
    }
    if ($setAsProfile === null) {
        return null;
    }
    if ($setAsProfile) {
        return array('new_order_id' => $currentMax + 1, 'bump_to' => null, 'profile' => true);
    }
    return array('new_order_id' => $currentMax, 'bump_to' => $currentMax + 1, 'profile' => false);
}

/**
 * Az első id a legnagyobb order_id. A halmaznak egyeznie kell.
 *
 * @param list<int> $requested
 * @param list<int> $stored
 * @return array<int, int>|null
 */
function photo_album_order_map(array $requested, array $stored): ?array
{
    if (count($requested) !== count($stored) || count($requested) > PHOTO_ALBUM_ORDER_MAX) {
        return null;
    }
    $seen = array();
    foreach ($requested as $id) {
        if (!is_int($id) || $id < 1 || isset($seen[$id])) {
            return null;
        }
        $seen[$id] = true;
    }
    $have = array();
    foreach ($stored as $id) {
        if (!is_int($id) || $id < 1 || isset($have[$id])) {
            return null;
        }
        $have[$id] = true;
    }
    foreach ($seen as $id => $unused) {
        if (!isset($have[$id])) {
            return null;
        }
    }
    $map = array();
    $n = count($requested);
    foreach ($requested as $index => $id) {
        $map[$id] = $n - $index;
    }
    return $map;
}

/**
 * @return array{error: string, status: int}|array{photo_ids: list<int>}
 */
function photo_album_order_parse(?array $json): array
{
    $bad = array('error' => 'bad_request', 'status' => 400);
    if (!is_array($json) || !array_key_exists('photo_ids', $json)) {
        return $bad;
    }
    $raw = $json['photo_ids'];
    if (is_string($raw)) {
        $raw = trim($raw) === '' ? array() : explode(',', $raw);
    }
    if (!is_array($raw) || count($raw) > PHOTO_ALBUM_ORDER_MAX) {
        return $bad;
    }
    $ids = array();
    foreach ($raw as $value) {
        $id = photo_album_parse_id($value);
        if ($id === null || isset($ids[$id])) {
            return $bad;
        }
        $ids[$id] = $id;
    }
    return array('photo_ids' => array_values($ids));
}

/**
 * @return array{error: string, status: int}|array{photo_id: int}
 */
function photo_album_delete_parse(?array $json): array
{
    $bad = array('error' => 'bad_request', 'status' => 400);
    if (!is_array($json) || !array_key_exists('photo_id', $json)) {
        return $bad;
    }
    $photoId = photo_album_parse_id($json['photo_id']);
    if ($photoId === null) {
        return $bad;
    }
    return array('photo_id' => $photoId);
}

/**
 * @return array{error: string, status: int}|array{photo_id: int, visible: string}
 */
function photo_album_visibility_parse(?array $json): array
{
    $bad = array('error' => 'bad_request', 'status' => 400);
    if (!is_array($json) || !isset($json['visible']) || !is_string($json['visible'])) {
        return $bad;
    }
    if ($json['visible'] !== 'public' && $json['visible'] !== 'private') {
        return $bad;
    }
    if (!array_key_exists('vip', $json)) {
        return $bad;
    }
    $vip = $json['vip'];
    if (is_string($vip)) {
        $vip = match (trim($vip)) {
            'true' => true,
            'false' => false,
            default => $vip,
        };
    }
    if (!is_bool($vip)) {
        return $bad;
    }
    $photoId = photo_album_parse_id($json['photo_id'] ?? null);
    if ($photoId === null) {
        return $bad;
    }
    if ($vip !== true) {
        return array('error' => 'vip_required', 'status' => 403);
    }
    return array('photo_id' => $photoId, 'visible' => $json['visible']);
}

function photo_album_order_value(mixed $value): ?int
{
    if ($value === null) {
        return 0;
    }
    if (is_int($value)) {
        return $value >= 0 ? $value : null;
    }
    if (is_string($value) && preg_match('/^[0-9]+$/', $value) === 1 && strlen($value) <= 18) {
        return (int) $value;
    }
    return null;
}

/**
 * @return array<string, mixed>
 */
function photo_album_item(int $id, int $orderId, int $maxOrder, string $visible, int $pending, string $uploadDate, string $suffix): array
{
    return array(
        'id' => $id,
        'pending' => $pending === 1,
        'visible' => $visible === 'private' ? 'private' : 'public',
        'profile' => $maxOrder > 0 && $orderId === $maxOrder,
        'upload_date' => $uploadDate,
        'thumb120' => photo_file_url($suffix, $id, 'thumb120'),
        'thumb250' => photo_file_url($suffix, $id, 'thumb250'),
        'thumb400' => photo_file_url($suffix, $id, 'thumb400'),
        'url' => photo_file_url($suffix, $id, ''),
    );
}

/**
 * @return array{db: string, table: string, suffix: string}
 */
function photo_album_target(int $memberId): array
{
    $dbName = photo_album_photos_db();
    $table = shard_photos_table($memberId);
    $suffix = shard_photos_suffix($memberId);
    if ($dbName === null || $table === null || $suffix === null) {
        photo_album_fail('shard', $memberId);
    }
    return array('db' => $dbName, 'table' => $table, 'suffix' => $suffix);
}

/** Egy soros napló: hibakód, a szerver szövege és a lekérdezés. */
function photo_album_log_db(string $step, int $errno, string $error, string $sql = ''): void
{
    $error = preg_replace('/\s+/', ' ', trim($error));
    $sql = preg_replace('/\s+/', ' ', trim($sql));
    $error = is_string($error) ? $error : '';
    $sql = is_string($sql) ? $sql : '';
    if (strlen($sql) > 400) {
        $sql = substr($sql, 0, 400);
    }
    app_log(photo_album_channel(), $step . ' errno=' . $errno . ' error=' . $error . ($sql !== '' ? ' sql=' . $sql : ''));
}

/**
 * LOCK TABLES mellett a prepare 1100-at ad. Csak query() mehet,
 * egész szám a literálban, táblaálnév nélkül.
 *
 * @return mysqli_result|bool
 */
function photo_album_locked_query(string $sql): mysqli_result|bool
{
    $db = db();
    $result = $db->query($sql);
    if ($result === false) {
        photo_album_log_db('locked query', $db->errno, (string) $db->error, $sql);
    }
    return $result;
}

/**
 * @return array<string, mixed>|null|false
 */
function photo_album_locked_row(string $sql): array|null|false
{
    $result = photo_album_locked_query($sql);
    if ($result === false) {
        return false;
    }
    if ($result === true) {
        return null;
    }
    $row = $result->fetch_assoc();
    $result->free();
    return is_array($row) ? $row : null;
}

/**
 * @return list<array<string, mixed>>|null
 */
function photo_album_locked_rows(string $sql): ?array
{
    $result = photo_album_locked_query($sql);
    if ($result === false || $result === true) {
        return null;
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        if (is_array($row)) {
            $rows[] = $row;
        }
    }
    $result->free();
    return $rows;
}

/**
 * @template T
 * @param callable(): T $work
 * @return T|false
 */
function photo_album_with_lock(int $memberId, string $db, string $table, callable $work): mixed
{
    $lock = photo_album_lock_sql($db, $table);
    if ($lock === null) {
        return false;
    }
    $conn = db();
    if ($conn->query($lock) === false) {
        app_log(photo_album_channel(), 'lock member=' . $memberId . ' errno=' . $conn->errno);
        return false;
    }
    try {
        return $work();
    } finally {
        $conn->query('UNLOCK TABLES');
    }
}

function photo_album_list(int $memberId, ?array $json): void
{
    $offset = photo_album_offset($json);
    if ($offset === null) {
        photo_album_error('bad_request', 400);
    }
    $target = photo_album_target($memberId);
    $summarySql = photo_album_summary_sql($target['db'], $target['table']);
    $pageSql = photo_album_page_sql($target['db'], $target['table']);
    if ($summarySql === null || $pageSql === null) {
        photo_album_fail('sql', $memberId);
    }
    $summary = photo_album_one(true, $summarySql, 'i', array($memberId));
    if ($summary === false || $summary === null) {
        photo_album_fail('list', $memberId);
    }
    $total = (int) ($summary['total'] ?? 0);
    $maxOrder = photo_album_order_value($summary['max_order'] ?? null);
    if ($maxOrder === null) {
        photo_album_fail('max', $memberId);
    }
    $rows = $total === 0 ? array() : photo_album_rows(true, $pageSql, 'ii', array($memberId, $offset));
    if ($rows === null) {
        photo_album_fail('page', $memberId);
    }
    $photos = array();
    foreach ($rows as $row) {
        $id = photo_album_order_value($row['id'] ?? null);
        $orderId = photo_album_order_value($row['order_id'] ?? null);
        if ($id === null || $id < 1 || $orderId === null) {
            continue;
        }
        $photos[] = photo_album_item(
            $id,
            $orderId,
            $maxOrder,
            (string) ($row['visible'] ?? ''),
            (int) ($row['pending'] ?? 0),
            (string) ($row['upload_date'] ?? ''),
            $target['suffix']
        );
    }
    json_response(array('success' => true, 'total' => $total, 'photos' => $photos));
}

/**
 * @return array{id: int, profile: bool, bump_to: int|null, old_max: int, was_empty: bool}|array{error: string}
 */
function photo_album_insert(int $memberId, string $db, string $table, ?bool $flag): array
{
    if (photo_album_summary_locked_sql($db, $table, $memberId) === null) {
        return array('error' => 'sql');
    }
    $locked = photo_album_with_lock($memberId, $db, $table, function () use ($memberId, $db, $table, $flag): array {
        $summarySql = photo_album_summary_locked_sql($db, $table, $memberId);
        if ($summarySql === null) {
            return array('error' => 'sql');
        }
        $summary = photo_album_locked_row($summarySql);
        if ($summary === false || $summary === null) {
            return array('error' => 'read');
        }
        $count = (int) ($summary['total'] ?? 0);
        $maxOrder = photo_album_order_value($summary['max_order'] ?? null);
        if ($maxOrder === null) {
            return array('error' => 'max');
        }
        $place = photo_album_place($count, $maxOrder, $count === 0 ? true : $flag);
        if ($place === null) {
            return array('error' => 'set_as_profile');
        }
        if ($place['bump_to'] !== null) {
            $bumpSql = photo_album_bump_locked_sql($db, $table, $place['bump_to'], $memberId, $maxOrder);
            if ($bumpSql === null || photo_album_locked_query($bumpSql) !== true) {
                return array('error' => 'bump');
            }
        }
        $insertSql = photo_album_insert_locked_sql($db, $table, $memberId, $place['new_order_id']);
        $photoId = 0;
        if ($insertSql !== null && photo_album_locked_query($insertSql) === true) {
            $photoId = (int) db()->insert_id;
        }
        if ($photoId < 1) {
            return array('error' => 'insert', 'bump_to' => $place['bump_to'], 'old_max' => $maxOrder);
        }
        return array(
            'id' => $photoId,
            'profile' => $place['profile'],
            'bump_to' => $place['bump_to'],
            'old_max' => $maxOrder,
            'was_empty' => $count === 0,
        );
    });
    if ($locked === false) {
        return array('error' => 'lock');
    }
    return $locked;
}

/**
 * @param array{bump_to?: int|null, old_max?: int} $created
 */
function photo_album_rollback(int $memberId, string $db, string $table, int $photoId, array $created): void
{
    $deleteSql = photo_album_delete_sql($db, $table);
    $bumpSql = photo_album_bump_sql($db, $table);
    $moderatorSql = photo_album_side_delete_sql($db, 'photo_moderator');
    if ($deleteSql !== null && $photoId > 0) {
        photo_album_exec($deleteSql, 'ii', array($memberId, $photoId));
    }
    $bumpTo = $created['bump_to'] ?? null;
    $oldMax = $created['old_max'] ?? null;
    if ($bumpSql !== null && is_int($bumpTo) && is_int($oldMax)) {
        photo_album_exec($bumpSql, 'iii', array($oldMax, $memberId, $bumpTo));
    }
    if ($moderatorSql !== null && $photoId > 0) {
        photo_album_exec($moderatorSql, 'ii', array($memberId, $photoId));
    }
}

function photo_album_unlink(string $dir, int $photoId): void
{
    @unlink($dir . DIRECTORY_SEPARATOR . $photoId . '.jpg');
    foreach (array('120', '250', '400') as $width) {
        @unlink($dir . DIRECTORY_SEPARATOR . $photoId . '_thumb' . $width . '.jpg');
    }
}

function photo_album_counter(int $memberId, string $name, int $delta): void
{
    $sql = photo_album_counter_sql($name, $delta);
    if ($sql === null || db()->query($sql) === false) {
        app_log(photo_album_channel(), 'counter ' . $name . ' member=' . $memberId);
    }
}

function photo_album_upload(int $memberId): void
{
    $rawFlag = array_key_exists('set_as_profile', $_POST) ? $_POST['set_as_profile'] : null;
    if (photo_album_profile_flag_given($rawFlag) && photo_album_profile_flag($rawFlag) === null) {
        photo_album_error('bad_request', 400);
    }
    $flag = photo_album_profile_flag_given($rawFlag) ? photo_album_profile_flag($rawFlag) : null;

    $upload = isset($_FILES['fileName']) && is_array($_FILES['fileName']) ? $_FILES['fileName'] : null;
    $error = is_array($upload) && isset($upload['error']) ? (int) $upload['error'] : UPLOAD_ERR_NO_FILE;
    if ($upload === null || $error === UPLOAD_ERR_NO_FILE) {
        photo_album_error('Nincs feltöltött fotó', 400);
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        photo_album_error('A fotó túl nagy', 400);
    }
    if ($error !== UPLOAD_ERR_OK) {
        photo_album_error('A fotó feltöltése nem sikerült', 400);
    }
    $tmp = isset($upload['tmp_name']) ? (string) $upload['tmp_name'] : '';
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        photo_album_error('A fotó feltöltése nem sikerült', 400);
    }
    $problem = reg_photo_source_error($tmp, true);
    if ($problem !== null) {
        photo_album_error($problem, 400);
    }
    $info = @getimagesize($tmp);
    $type = is_array($info) ? (int) $info[2] : 0;

    $dir = photo_album_dir($memberId);
    if ($dir === null) {
        app_log(photo_album_channel(), 'PHOTO_DIR ures member=' . $memberId);
        photo_album_error('Belső szerverhiba', 500);
    }
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        app_log(photo_album_channel(), 'konyvtar member=' . $memberId);
        photo_album_error('Belső szerverhiba', 500);
    }

    $temp = $dir . DIRECTORY_SEPARATOR . 'up_' . $memberId . '_' . bin2hex(random_bytes(8)) . '.jpg';
    $stored = $type === IMAGETYPE_JPEG
        ? @move_uploaded_file($tmp, $temp)
        : reg_photo_convert_to_jpeg($tmp, $temp, $type);
    if (!$stored) {
        @unlink($temp);
        app_log(photo_album_channel(), 'iras member=' . $memberId);
        photo_album_error('Belső szerverhiba', 500);
    }

    $target = photo_album_target($memberId);
    $created = photo_album_insert($memberId, $target['db'], $target['table'], $flag);
    if (isset($created['error'])) {
        @unlink($temp);
        if ($created['error'] === 'set_as_profile') {
            photo_album_error('set_as_profile', 400);
        }
        if (isset($created['bump_to']) || isset($created['old_max'])) {
            photo_album_rollback($memberId, $target['db'], $target['table'], 0, $created);
        }
        photo_album_fail($created['error'], $memberId);
    }

    $photoId = $created['id'];
    $dest = $dir . DIRECTORY_SEPARATOR . $photoId . '.jpg';
    if (!@rename($temp, $dest)) {
        @unlink($temp);
        photo_album_rollback($memberId, $target['db'], $target['table'], $photoId, $created);
        photo_album_fail('rename', $memberId);
    }
    $thumbs = reg_photo_write_final_thumbs($dir, (string) $photoId, $dest);
    if ($thumbs === null) {
        photo_album_unlink($dir, $photoId);
        photo_album_rollback($memberId, $target['db'], $target['table'], $photoId, $created);
        photo_album_error('Belső szerverhiba', 500);
    }

    $moderatorSql = photo_album_moderator_insert_sql($target['db']);
    if ($moderatorSql === null || photo_album_exec($moderatorSql, 'ii', array($memberId, $photoId)) === null) {
        photo_album_unlink($dir, $photoId);
        photo_album_rollback($memberId, $target['db'], $target['table'], $photoId, $created);
        photo_album_fail('moderator', $memberId);
    }

    photo_album_counter($memberId, 'photo_num', 1);
    if (function_exists('ga4_profile_complete')) {
        ga4_profile_complete($memberId);
    }
    if ($created['was_empty']) {
        photo_album_counter($memberId, 'photo_users', 1);
    }

    $item = photo_album_item($photoId, 1, 1, 'public', 1, '', $target['suffix']);
    json_response(array(
        'success' => true,
        'photo_id' => $photoId,
        'profile' => $created['profile'],
        'pending' => true,
        'visible' => 'public',
        'thumb120' => $item['thumb120'],
        'thumb250' => $item['thumb250'],
        'thumb400' => $item['thumb400'],
        'url' => $item['url'],
    ));
}

function photo_album_clear_has_photo(int $memberId): void
{
    $row = photo_album_one(false, 'SELECT status FROM members WHERE id = ? LIMIT 1', 'i', array($memberId));
    if ($row === false || $row === null) {
        app_log(photo_album_channel(), 'status member=' . $memberId);
        return;
    }
    $table = photo_album_datas_table((string) ($row['status'] ?? ''));
    $sql = $table === null ? null : photo_album_has_photo_sql($table);
    if ($sql === null || photo_album_exec($sql, 'i', array($memberId)) === null) {
        app_log(photo_album_channel(), 'has_photo member=' . $memberId);
    }
}

function photo_album_delete(int $memberId, ?array $json): void
{
    $parsed = photo_album_delete_parse($json);
    if (isset($parsed['error'])) {
        photo_album_error($parsed['error'], $parsed['status']);
    }
    $photoId = $parsed['photo_id'];
    $target = photo_album_target($memberId);
    $existsSql = photo_album_exists_sql($target['db'], $target['table']);
    $deleteSql = photo_album_delete_sql($target['db'], $target['table']);
    $approvedSql = photo_album_approved_sql($target['db'], $target['table']);
    $moderatorSql = photo_album_side_delete_sql($target['db'], 'photo_moderator');
    $offerSql = photo_album_side_delete_sql($target['db'], 'photo_offer');
    if ($existsSql === null || $deleteSql === null || $approvedSql === null || $moderatorSql === null || $offerSql === null) {
        photo_album_fail('sql', $memberId);
    }
    $exists = photo_album_one(false, $existsSql, 'ii', array($memberId, $photoId));
    if ($exists === false) {
        photo_album_fail('exists', $memberId);
    }
    if ($exists === null) {
        photo_album_error('not_found', 404);
    }
    if (photo_album_exec($deleteSql, 'ii', array($memberId, $photoId)) === null) {
        photo_album_fail('delete', $memberId);
    }
    if (photo_album_exec($moderatorSql, 'ii', array($memberId, $photoId)) === null) {
        photo_album_fail('moderator', $memberId);
    }
    if (photo_album_exec($offerSql, 'ii', array($memberId, $photoId)) === null) {
        photo_album_fail('offer', $memberId);
    }
    $dir = photo_album_dir($memberId);
    if ($dir === null) {
        app_log(photo_album_channel(), 'PHOTO_DIR ures member=' . $memberId);
    } else {
        photo_album_unlink($dir, $photoId);
    }
    photo_album_counter($memberId, 'photo_num', -1);
    $approved = photo_album_one(false, $approvedSql, 'i', array($memberId));
    if ($approved === false || $approved === null) {
        photo_album_fail('approved', $memberId);
    }
    if ((int) ($approved['total'] ?? 0) === 0) {
        photo_album_clear_has_photo($memberId);
        photo_album_counter($memberId, 'photo_users', -1);
    }
    json_response(array('success' => true));
}

function photo_album_visibility(int $memberId, ?array $json): void
{
    $parsed = photo_album_visibility_parse($json);
    if (isset($parsed['error'])) {
        photo_album_error($parsed['error'], $parsed['status']);
    }
    $target = photo_album_target($memberId);
    $existsSql = photo_album_exists_sql($target['db'], $target['table']);
    $sql = photo_album_visible_sql($target['db'], $target['table']);
    if ($existsSql === null || $sql === null) {
        photo_album_fail('sql', $memberId);
    }
    $exists = photo_album_one(false, $existsSql, 'ii', array($memberId, $parsed['photo_id']));
    if ($exists === false) {
        photo_album_fail('exists', $memberId);
    }
    if ($exists === null) {
        photo_album_error('not_found', 404);
    }
    if (photo_album_exec($sql, 'sii', array($parsed['visible'], $memberId, $parsed['photo_id'])) === null) {
        photo_album_fail('visible', $memberId);
    }
    json_response(array('success' => true, 'visible' => $parsed['visible']));
}

function photo_album_reorder(int $memberId, ?array $json): void
{
    $parsed = photo_album_order_parse($json);
    if (isset($parsed['error'])) {
        photo_album_error($parsed['error'], $parsed['status']);
    }
    $target = photo_album_target($memberId);
    if (photo_album_ids_locked_sql($target['db'], $target['table'], $memberId) === null) {
        photo_album_fail('sql', $memberId);
    }
    $applied = photo_album_with_lock($memberId, $target['db'], $target['table'], function () use ($memberId, $target, $parsed): ?string {
        $idsSql = photo_album_ids_locked_sql($target['db'], $target['table'], $memberId);
        if ($idsSql === null) {
            return 'sql';
        }
        $rows = photo_album_locked_rows($idsSql);
        if ($rows === null) {
            return 'read';
        }
        $stored = array();
        foreach ($rows as $row) {
            $id = photo_album_order_value($row['id'] ?? null);
            if ($id === null || $id < 1) {
                return 'id';
            }
            $stored[] = $id;
        }
        $map = photo_album_order_map($parsed['photo_ids'], $stored);
        if ($map === null) {
            return 'bad_request';
        }
        foreach ($map as $photoId => $orderId) {
            $orderSql = photo_album_order_locked_sql($target['db'], $target['table'], $orderId, $memberId, $photoId);
            if ($orderSql === null || photo_album_locked_query($orderSql) !== true) {
                return 'update';
            }
        }
        return null;
    });
    if ($applied === false) {
        photo_album_fail('lock', $memberId);
    }
    if ($applied === 'bad_request') {
        photo_album_error('bad_request', 400);
    }
    if ($applied !== null) {
        photo_album_fail($applied, $memberId);
    }
    json_response(array('success' => true));
}
