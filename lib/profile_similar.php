<?php
/**
 * Hozzá hasonló tagok. A megnyitott tag neme, megyéje és korévtizede
 * a kosár. A pont a testalkat, a családi állapot, a végzettség, a
 * magasság és a friss belépés. Legfeljebb 12 publikus fotós kártya.
 * Minden olvasás a masteren megy. A szerver nem tárolja a listát.
 */

require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/messages_search.php';

const PROFILE_SIMILAR_LIMIT = 12;
const PROFILE_SIMILAR_POOL = 80;
const PROFILE_SIMILAR_LOGIN_DAYS = 90;

/**
 * @return array{0: int, 1: int}|null
 */
function profile_similar_band(int $age): ?array
{
    if ($age < 18) {
        return null;
    }
    if ($age < 20) {
        return array(18, 19);
    }
    if ($age < 30) {
        return array(20, 29);
    }
    if ($age < 40) {
        return array(30, 39);
    }
    if ($age < 50) {
        return array(40, 49);
    }
    if ($age < 60) {
        return array(50, 59);
    }
    return array(60, 100);
}

function profile_similar_text(string $value): string
{
    $text = trim(profile_utf($value));
    if ($text === '' || $text === PROFILE_EMPTY) {
        return '';
    }
    return $text;
}

function profile_similar_login_ts(string $value): int
{
    $value = trim($value);
    if ($value === '' || str_starts_with($value, '0000-00-00')) {
        return 0;
    }
    $ts = strtotime($value);
    return $ts === false ? 0 : $ts;
}

function profile_similar_login_days(int $ts, int $now): ?int
{
    if ($ts < 1) {
        return null;
    }
    $delta = $now - $ts;
    if ($delta < 0) {
        return 0;
    }
    return (int) floor($delta / 86400);
}

/**
 * @param array<string, mixed> $source
 * @param array<string, mixed> $candidate
 */
function profile_similar_points(array $source, array $candidate, int $now): int
{
    $score = 0;
    foreach (array('build' => 40, 'marital_status' => 30, 'school' => 30) as $field => $weight) {
        $left = profile_similar_text((string) ($source[$field] ?? ''));
        $right = profile_similar_text((string) ($candidate[$field] ?? ''));
        if ($left !== '' && $left === $right) {
            $score += $weight;
        }
    }
    $leftHeight = profile_measure($source['height'] ?? 0);
    $rightHeight = profile_measure($candidate['height'] ?? 0);
    if ($leftHeight >= 1 && $leftHeight <= 250 && $rightHeight >= 1 && $rightHeight <= 250) {
        $diff = abs($leftHeight - $rightHeight);
        if ($diff <= 2) {
            $score += 40;
        } elseif ($diff <= 5) {
            $score += 25;
        } elseif ($diff <= 10) {
            $score += 10;
        }
    }
    $days = profile_similar_login_days(
        profile_similar_login_ts((string) ($candidate['last_login_time'] ?? '')),
        $now
    );
    if ($days !== null) {
        if ($days <= 7) {
            $score += 40;
        } elseif ($days <= 30) {
            $score += 25;
        } elseif ($days <= 90) {
            $score += 10;
        }
    }
    return $score;
}

/**
 * @param list<array<string, mixed>> $rows
 * @return list<array<string, mixed>>
 */
function profile_similar_sort(array $rows): array
{
    usort($rows, static function (array $left, array $right): int {
        $score = ((int) $right['score']) <=> ((int) $left['score']);
        if ($score !== 0) {
            return $score;
        }
        $login = ((int) $right['login_ts']) <=> ((int) $left['login_ts']);
        if ($login !== 0) {
            return $login;
        }
        return ((int) $right['user_id']) <=> ((int) $left['user_id']);
    });
    return $rows;
}

/**
 * @param list<array<string, mixed>> $rows
 * @param array<int, int> $photos
 * @return list<array<string, mixed>>
 */
function profile_similar_take(array $rows, array $photos, int $limit): array
{
    $kept = array();
    foreach ($rows as $row) {
        $id = (int) ($row['user_id'] ?? 0);
        if ($id < 1 || !isset($photos[$id]) || $photos[$id] < 1) {
            continue;
        }
        $row['photo_id'] = $photos[$id];
        $kept[] = $row;
        if (count($kept) >= $limit) {
            break;
        }
    }
    return $kept;
}

/**
 * @param list<int> $ids
 * @return list<int>
 */
function profile_similar_ids(array $ids): array
{
    $unique = array();
    foreach ($ids as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $unique[$id] = $id;
        }
    }
    return array_values($unique);
}

/**
 * @param list<int> $excludeIds
 * @return array{sql: string, types: string, params: list<int|string>}
 */
function profile_similar_pool_query(
    int $countyId,
    string $genderDb,
    int $ageMin,
    int $ageMax,
    array $excludeIds,
    bool $recentOnly,
    bool $diplomaOnly
): array {
    $excludeIds = profile_similar_ids($excludeIds);
    $join = $recentOnly
        ? 'JOIN members_last_login_time ml ON m.id = ml.id '
        : 'LEFT JOIN members_last_login_time ml ON m.id = ml.id ';
    $sql = 'SELECT
        m.id AS user_id,
        m.name AS name,
        m.gender AS gender,
        EXTRACT(YEAR FROM (FROM_DAYS(TO_DAYS(NOW()) - TO_DAYS(md.birthday)))) AS age,
        city.nev AS city,
        IF(city.mn <> \'\', city.mn, CONCAT(city.nev, \'-i\')) AS city_adj,
        md.marital_status AS marital_status,
        md.height AS height,
        md.build AS build,
        md.school AS school,
        IF(md.subscription_time > NOW(), 1, 0) AS is_vip,
        IF(md.subscription_time > NOW() AND md.pay_vipplus_mode = \'yes\', 1, 0) AS is_vip_plus,
        ml.last_login_time AS last_login_time
        FROM members m
        JOIN members_datas md ON m.id = md.id
        JOIN city ON city.id = md.residence2
        ' . $join . '
        WHERE m.status = \'active\'
        AND m.gender = ?
        AND city.megye = ?
        AND m.id > 100009
        AND md.visibility <> \'contacted\'
        AND md.has_photo = \'yes\'
        AND (NOW() BETWEEN DATE_ADD(md.birthday, INTERVAL ? YEAR)
            AND DATE_ADD(md.birthday, INTERVAL ? YEAR)) ';
    $types = 'siii';
    $params = array($genderDb, $countyId, $ageMin, $ageMax + 1);
    if ($excludeIds !== array()) {
        $sql .= 'AND m.id NOT IN (' . implode(',', array_fill(0, count($excludeIds), '?')) . ') ';
        $types .= str_repeat('i', count($excludeIds));
        foreach ($excludeIds as $id) {
            $params[] = $id;
        }
    }
    if ($recentOnly) {
        $sql .= 'AND ml.last_login_time >= DATE_SUB(NOW(), INTERVAL ' . PROFILE_SIMILAR_LOGIN_DAYS . ' DAY) ';
    }
    if ($diplomaOnly) {
        $sql .= "AND (md.school = 'f&#337;iskola' OR md.school = ?) ";
        $types .= 's';
        $params[] = to_db_charset('egyetem');
    }
    $order = $recentOnly
        ? 'ORDER BY ml.last_login_time DESC '
        : 'ORDER BY ml.last_login_time IS NULL, ml.last_login_time DESC ';
    $sql .= $order . 'LIMIT ' . PROFILE_SIMILAR_POOL;
    return array('sql' => $sql, 'types' => $types, 'params' => $params);
}

function profile_similar_source_sql(): string
{
    return 'SELECT
        m.gender AS gender,
        md.height AS height,
        md.build AS build,
        md.marital_status AS marital_status,
        md.school AS school,
        md.visibility AS visibility,
        md.diploma_mode AS diploma_mode,
        city.megye AS county_id,
        EXTRACT(YEAR FROM (FROM_DAYS(TO_DAYS(NOW()) - TO_DAYS(md.birthday)))) AS age
        FROM members m
        JOIN members_datas md ON m.id = md.id
        LEFT JOIN city ON city.id = md.residence2
        WHERE m.id = ?
        LIMIT 1';
}

function profile_similar_skipped_sql(string $db, string $table): string
{
    return 'SELECT contact_id FROM `' . $db . '`.`' . $table . '`
        WHERE owner_id = ? AND (contact_type = ? OR contact_type = ?)';
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function profile_similar_card(array $row, int $photoId): array
{
    $userId = (int) ($row['user_id'] ?? 0);
    $subscription = 'free';
    if ((int) ($row['is_vip_plus'] ?? 0) === 1) {
        $subscription = 'vip_plus';
    } elseif ((int) ($row['is_vip'] ?? 0) === 1) {
        $subscription = 'vip';
    }
    $suffix = shard_photos_suffix($userId);
    $photo = photo_missing_url();
    $large = photo_missing_url();
    if ($photoId > 0 && $suffix !== null) {
        $photo = photo_file_url($suffix, $photoId, 'thumb250');
        $large = photo_file_url($suffix, $photoId, 'thumb400');
    }
    $age = $row['age'] ?? null;
    $marital = profile_similar_text((string) ($row['marital_status'] ?? ''));
    return array(
        'user_id' => $userId,
        'name' => profile_utf((string) ($row['name'] ?? '')),
        'gender' => profile_api_gender(profile_utf((string) ($row['gender'] ?? ''))),
        'age' => is_numeric($age) ? (int) $age : null,
        'city' => profile_utf((string) ($row['city'] ?? '')),
        'city_adj' => profile_utf((string) ($row['city_adj'] ?? '')),
        'marital_status' => $marital === '' ? null : $marital,
        'subscription' => $subscription,
        'photo' => $photo,
        'photo_large' => $large,
    );
}

function profile_similar_fail(string $message): never
{
    app_log('profile_similar', $message);
    json_response(array('success' => false, 'error' => 'server'), 500);
}

/**
 * @param list<int|string> $params
 * @return list<array<string, mixed>>
 */
function profile_similar_rows(string $label, string $sql, string $types, array $params): array
{
    $db = db(true);
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        profile_similar_fail($label . ' prepare errno=' . $db->errno);
    }
    if (!profile_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        profile_similar_fail($label . ' exec errno=' . $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        profile_similar_fail($label . ' result errno=' . $errno);
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

/**
 * @param list<int> $partnerIds
 * @return array<int, int>
 */
function profile_similar_public_photos(array $partnerIds): array
{
    $partnerIds = profile_similar_ids($partnerIds);
    $map = array();
    if ($partnerIds === array()) {
        return $map;
    }
    $photosDb = shard_safe_db_name((string) DB_PHOTOS_DBNAME);
    if ($photosDb === null) {
        profile_similar_fail('photo db');
    }
    $byShard = array();
    foreach ($partnerIds as $partnerId) {
        $table = shard_photos_table($partnerId);
        if ($table === null) {
            continue;
        }
        $byShard[$table][] = $partnerId;
    }
    foreach ($byShard as $table => $owners) {
        $sql = messages_search_profile_photo_sql($photosDb, $table, count($owners), 0);
        $rows = profile_similar_rows('similar photo', $sql, str_repeat('i', count($owners)), $owners);
        foreach ($rows as $row) {
            $owner = (int) ($row['owner_id'] ?? 0);
            if ($owner > 0 && !isset($map[$owner])) {
                $map[$owner] = (int) ($row['id'] ?? 0);
            }
        }
    }
    return $map;
}

/**
 * @return list<int>
 */
function profile_similar_skipped(int $viewerId): array
{
    $dbName = shard_safe_db_name((string) DB_CONTACTS_DBNAME);
    $table = shard_contacts_table($viewerId);
    if ($dbName === null || $table === null) {
        profile_similar_fail('contacts shard');
    }
    $rows = profile_similar_rows(
        'similar skip',
        profile_similar_skipped_sql($dbName, $table),
        'iss',
        array($viewerId, 'tiltott', to_db_charset('érdektelen'))
    );
    $ids = array();
    foreach ($rows as $row) {
        $ids[] = (int) ($row['contact_id'] ?? 0);
    }
    return profile_similar_ids($ids);
}

/**
 * @param array<string, mixed> $source
 * @param list<int> $excludeIds
 * @return list<array<string, mixed>>
 */
function profile_similar_round(array $source, array $excludeIds, bool $recentOnly, bool $diplomaOnly): array
{
    $band = $source['band'];
    $query = profile_similar_pool_query(
        (int) $source['county_id'],
        (string) $source['gender_db'],
        (int) $band[0],
        (int) $band[1],
        $excludeIds,
        $recentOnly,
        $diplomaOnly
    );
    return profile_similar_rows('similar pool', $query['sql'], $query['types'], $query['params']);
}

/**
 * @param list<array<string, mixed>> $rows
 * @param array<string, mixed> $source
 * @return list<array<string, mixed>>
 */
function profile_similar_rank(array $source, array $rows, int $now): array
{
    $ranked = array();
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $row['score'] = profile_similar_points($source, $row, $now);
        $row['login_ts'] = profile_similar_login_ts((string) ($row['last_login_time'] ?? ''));
        $ranked[] = $row;
    }
    return profile_similar_sort($ranked);
}

/**
 * @param array<string, mixed> $source
 * @param list<int> $excludeIds
 * @return list<array<string, mixed>>
 */
function profile_similar_members(array $source, array $excludeIds, int $now): array
{
    $diplomaOnly = !empty($_SESSION['diplomas']);
    $first = profile_similar_round($source, $excludeIds, true, $diplomaOnly);
    $photos = profile_similar_public_photos(array_map(
        static fn (array $row): int => (int) ($row['user_id'] ?? 0),
        $first
    ));
    $kept = profile_similar_take(profile_similar_rank($source, $first, $now), $photos, PROFILE_SIMILAR_LIMIT);
    if (count($kept) >= PROFILE_SIMILAR_LIMIT) {
        return $kept;
    }
    $seen = $excludeIds;
    foreach ($first as $row) {
        $seen[] = (int) ($row['user_id'] ?? 0);
    }
    $second = profile_similar_round($source, $seen, false, $diplomaOnly);
    $morePhotos = profile_similar_public_photos(array_map(
        static fn (array $row): int => (int) ($row['user_id'] ?? 0),
        $second
    ));
    $rest = profile_similar_take(
        profile_similar_rank($source, $second, $now),
        $morePhotos,
        PROFILE_SIMILAR_LIMIT - count($kept)
    );
    return array_merge($kept, $rest);
}

/**
 * @param array{member_id: int} $parsed
 */
function profile_similar_deliver(int $viewerId, array $parsed): void
{
    $profileId = $parsed['member_id'];
    $self = $viewerId === $profileId;

    $member = profile_one('similar member', profile_member_sql(), 'i', array($profileId), true);
    $status = is_array($member) ? (string) $member['status'] : '';
    if (!is_array($member) || ($status !== 'active' && $status !== 'hibernated')) {
        profile_error('not_found', 404);
    }
    if ($status === 'hibernated' && !$self) {
        $alert = profile_one('similar alert', profile_alert_sql(), 'ii', array($profileId, $viewerId), true);
        json_response(array(
            'success' => true,
            'blocked' => 'hibernated',
            'user_id' => $profileId,
            'alert_set' => $alert !== null,
        ));
    }

    $rows = profile_similar_rows('similar source', profile_similar_source_sql(), 'i', array($profileId));
    $row = $rows[0] ?? null;
    $partnerContacts = profile_contact_types($profileId, $viewerId, true);
    $banned = profile_has_type($partnerContacts, 'tiltott');
    $diplomaMode = is_array($row) && (string) $row['diploma_mode'] === 'yes';
    $viewerDiploma = !empty($_SESSION['diplomas']);
    $visibility = is_array($row) ? (string) $row['visibility'] : '';
    $contacted = false;
    if ($visibility === 'contacted' && !$banned && (profile_system_bypass($viewerId) || $viewerDiploma || !$diplomaMode)) {
        $contacted = profile_count('similar contacted', profile_contacted_sql(), 'ii', array($profileId, $viewerId), true) > 0;
    }
    $block = profile_block(
        true,
        'active',
        is_array($row),
        $banned,
        $diplomaMode,
        $viewerDiploma,
        $visibility,
        $contacted,
        $self,
        $viewerId
    );
    if ($block === 'not_found' || !is_array($row)) {
        if ($self) {
            json_response(array('success' => true, 'members' => array()));
        }
        profile_error('not_found', 404);
    }
    if ($block !== null) {
        profile_error($block, 403);
    }

    $gender = profile_utf((string) $row['gender']);
    $age = is_numeric($row['age'] ?? null) ? (int) $row['age'] : 0;
    $band = ($gender === 'férfi' || $gender === 'nő') ? profile_similar_band($age) : null;
    $countyId = (int) ($row['county_id'] ?? 0);
    if ($band === null || $countyId < 1) {
        json_response(array('success' => true, 'members' => array()));
    }

    $source = array(
        'build' => (string) $row['build'],
        'marital_status' => (string) $row['marital_status'],
        'school' => (string) $row['school'],
        'height' => $row['height'],
        'county_id' => $countyId,
        'gender_db' => to_db_charset($gender),
        'band' => $band,
    );
    $exclude = profile_similar_ids(array_merge(
        array($viewerId, $profileId),
        profile_similar_skipped($viewerId)
    ));
    $ranked = profile_similar_members($source, $exclude, time());
    $members = array();
    foreach ($ranked as $candidate) {
        $members[] = profile_similar_card($candidate, (int) $candidate['photo_id']);
    }
    json_response(array('success' => true, 'members' => $members));
}
