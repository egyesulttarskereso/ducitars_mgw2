<?php
/**
 * Kapcsolataim kilenc listája. Minden olvasás a masteren megy: lista,
 * darabszám és a thumb120 fotó. A 500. sornál a lap megáll, a total
 * a szűrés utáni teljes darab. A VIP-et nem nézi: a kártyán a valódi
 * név, kor, város és fotó van. Csak a contacted visibility adja a nincs-fotó képet.
 */

require_once __DIR__ . '/shard_tables.php';
require_once __DIR__ . '/photo_url.php';
require_once __DIR__ . '/messages_search.php';

const CONTACTS_LIST_CAP = 500;
const CONTACTS_LIST_LIMIT_MAX = 20;

/**
 * @return array<string, int>
 */
function contacts_lists_defaults(): array
{
    return array(
        'events' => 20,
        'favorited_by' => 10,
        'favorites' => 20,
        'blocked' => 20,
        'uninteresting' => 20,
        'seen_me' => 10,
        'seen_unseen' => 10,
        'correspondents' => 10,
        'seen' => 10,
    );
}

function contacts_lists_fail(int $memberId, string $message): never
{
    app_log('contacts', $message . ' member=' . $memberId);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

function contacts_lists_parse_int(mixed $value, int $min, int $max): ?int
{
    if (is_int($value)) {
        $number = $value;
    } elseif (is_string($value) && preg_match('/^(0|[1-9][0-9]*)$/', trim($value)) === 1) {
        $number = (int) trim($value);
    } else {
        return null;
    }
    if ($number < $min || $number > $max) {
        return null;
    }
    return $number;
}

/**
 * Üres tömb: mind a kilenc első lap. section: csak az a lista.
 * offset vagy limit section nélkül: hiba.
 *
 * @return array{error: string}|array{sections: array<string, array{offset: int, limit: int}>}
 */
function contacts_lists_blank(mixed $value): bool
{
    return $value === null || (is_string($value) && trim($value) === '');
}

function contacts_lists_parse(?array $json): array
{
    $bad = array('error' => 'bad_request');
    if ($json === null) {
        $json = array();
    }
    $defaults = contacts_lists_defaults();
    $hasSection = array_key_exists('section', $json) && !contacts_lists_blank($json['section']);
    $hasOffset = array_key_exists('offset', $json) && !contacts_lists_blank($json['offset']);
    $hasLimit = array_key_exists('limit', $json) && !contacts_lists_blank($json['limit']);
    if (!$hasSection) {
        if ($hasOffset || $hasLimit) {
            return $bad;
        }
        $sections = array();
        foreach ($defaults as $name => $limit) {
            $sections[$name] = array('offset' => 0, 'limit' => $limit);
        }
        return array('sections' => $sections);
    }
    if (!is_string($json['section']) || !isset($defaults[$json['section']])) {
        return $bad;
    }
    $name = $json['section'];
    $offset = 0;
    if ($hasOffset) {
        $offset = contacts_lists_parse_int($json['offset'], 0, CONTACTS_LIST_CAP - 1);
        if ($offset === null) {
            return $bad;
        }
    }
    $limit = $defaults[$name];
    if ($hasLimit) {
        $parsedLimit = contacts_lists_parse_int($json['limit'], 1, CONTACTS_LIST_LIMIT_MAX);
        if ($parsedLimit === null) {
            return $bad;
        }
        $limit = $parsedLimit;
    }
    return array('sections' => array($name => array('offset' => $offset, 'limit' => $limit)));
}

/**
 * A 500-as ablakon belül hány sort adunk vissza, és hányat kérünk a has_more-hoz.
 *
 * @return array{take: int, probe: int}
 */
function contacts_lists_fetch_size(int $offset, int $limit): array
{
    $room = CONTACTS_LIST_CAP - $offset;
    if ($room < 1) {
        return array('take' => 0, 'probe' => 0);
    }
    $take = min($limit, $room);
    $probe = $offset + $take < CONTACTS_LIST_CAP ? $take + 1 : $take;
    return array('take' => $take, 'probe' => $probe);
}

/**
 * @param list<array<string, mixed>> $rows
 * @return array{results: list<array<string, mixed>>, has_more: bool}
 */
function contacts_lists_page(array $rows, int $take): array
{
    $hasMore = count($rows) > $take;
    if ($hasMore) {
        $rows = array_slice($rows, 0, $take);
    }
    return array('results' => array_values($rows), 'has_more' => $hasMore);
}

function contacts_lists_age_sql(string $birthday): string
{
    return "IF({$birthday} IS NULL OR {$birthday} = '0000-00-00', NULL, "
        . "EXTRACT(YEAR FROM (FROM_DAYS(TO_DAYS(NOW()) - TO_DAYS({$birthday})))))";
}

function contacts_lists_gender(string $utf8): ?string
{
    if ($utf8 === 'férfi') {
        return 'male';
    }
    if ($utf8 === 'nő') {
        return 'female';
    }
    return null;
}

function contacts_lists_what(string $what): string
{
    if ($what === 'megnez') {
        return 'profile_view';
    }
    if ($what === 'parkerdest_ir') {
        return 'greeting';
    }
    return 'message';
}

function contacts_lists_photo_hidden(string $visibility): bool
{
    return $visibility === 'contacted';
}

function contacts_lists_time(mixed $value): ?string
{
    if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value) !== 1) {
        return null;
    }
    if ($value === '0000-00-00 00:00:00') {
        return null;
    }
    return $value;
}

function contacts_lists_window(int $offset, int $probe): bool
{
    return $offset >= 0 && $offset < CONTACTS_LIST_CAP && $probe >= 1 && $probe <= CONTACTS_LIST_LIMIT_MAX + 1;
}

function contacts_lists_safe_table(string $db, string $table): bool
{
    return shard_safe_db_name($db) !== null && preg_match('/^contacts_0[0-9]{3}$/', $table) === 1;
}

/**
 * @param list<int|string> $params
 * @return list<array<string, mixed>>
 */
function contacts_lists_select(int $memberId, string $label, string $sql, string $types, array $params): array
{
    $db = db(true);
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        contacts_lists_fail($memberId, $label . ' prepare errno=' . $db->errno);
    }
    if ($types !== '' && !messages_search_bind($stmt, $types, $params)) {
        $stmt->close();
        contacts_lists_fail($memberId, $label . ' bind');
    }
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        contacts_lists_fail($memberId, $label . ' exec errno=' . $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        contacts_lists_fail($memberId, $label . ' result errno=' . $errno);
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

function contacts_lists_events_sql(int $offset, int $probe, bool $count): ?string
{
    $inner = "SELECT who AS user_id, what, MAX(`when`) AS seen_at
        FROM event_log
        WHERE whom = ? AND who <> ?
        GROUP BY what, who, DATE(`when`)";
    if ($count) {
        return "SELECT COUNT(*) AS cnt FROM (
            SELECT e.user_id FROM ({$inner}) e
            JOIN members m ON m.id = e.user_id AND m.status = 'active'
        ) t";
    }
    if (!contacts_lists_window($offset, $probe)) {
        return null;
    }
    $age = contacts_lists_age_sql('md.birthday');
    return "SELECT e.user_id AS user_id, e.what AS what, e.seen_at AS at,
            m.name AS name, m.gender AS gender, m.status AS status,
            {$age} AS age, city.nev AS city, city.mn AS locality, md.visibility AS visibility
        FROM ({$inner}) e
        JOIN members m ON m.id = e.user_id AND m.status = 'active'
        JOIN members_datas md ON md.id = m.id
        LEFT JOIN city ON city.id = md.residence2
        ORDER BY e.seen_at DESC, e.user_id DESC, e.what DESC
        LIMIT {$probe} OFFSET {$offset}";
}

function contacts_lists_favorited_by_sql(string $db, int $offset, int $probe, bool $count): ?string
{
    if (shard_safe_db_name($db) === null) {
        return null;
    }
    $from = "FROM (
            SELECT owner_id
            FROM `{$db}`.`contacts`
            WHERE contact_id = ? AND contact_type = ? AND owner_id <> ?
            GROUP BY owner_id
        ) c
        JOIN members m ON m.id = c.owner_id AND m.status = 'active'
        JOIN members_datas md ON md.id = m.id
        LEFT JOIN members_last_login_time ml ON ml.id = m.id
        LEFT JOIN city ON city.id = md.residence2";
    if ($count) {
        return "SELECT COUNT(*) AS cnt {$from}";
    }
    if (!contacts_lists_window($offset, $probe)) {
        return null;
    }
    $age = contacts_lists_age_sql('md.birthday');
    return "SELECT m.id AS user_id, m.name AS name, m.gender AS gender, m.status AS status,
            {$age} AS age, city.nev AS city, city.mn AS locality, md.visibility AS visibility,
            ml.last_login_time AS at
        {$from}
        ORDER BY ml.last_login_time DESC, m.id DESC
        LIMIT {$probe} OFFSET {$offset}";
}

function contacts_lists_owned_sql(string $db, string $table, bool $mixed, int $offset, int $probe, bool $count): ?string
{
    if (!contacts_lists_safe_table($db, $table)) {
        return null;
    }
    $status = $mixed
        ? "m.status IN ('active', 'deleted', 'hibernated')"
        : "m.status = 'active'";
    $datas = $mixed
        ? "LEFT JOIN members_datas md ON md.id = m.id AND m.status = 'active'
        LEFT JOIN members_datas_archive mda ON mda.id = m.id AND m.status = 'deleted'
        LEFT JOIN members_datas_hibernated mdh ON mdh.id = m.id AND m.status = 'hibernated'
        LEFT JOIN city ON city.id = CASE m.status
            WHEN 'deleted' THEN mda.residence2
            WHEN 'hibernated' THEN mdh.residence2
            ELSE md.residence2 END"
        : "JOIN members_datas md ON md.id = m.id
        LEFT JOIN city ON city.id = md.residence2";
    $from = "FROM (
            SELECT contact_id
            FROM `{$db}`.`{$table}`
            WHERE owner_id = ? AND contact_type = ? AND contact_id <> ?
            GROUP BY contact_id
        ) c
        JOIN members m ON m.id = c.contact_id AND {$status}
        {$datas}
        LEFT JOIN members_last_login_time ml ON ml.id = m.id";
    if ($count) {
        return "SELECT COUNT(*) AS cnt {$from}";
    }
    if (!contacts_lists_window($offset, $probe)) {
        return null;
    }
    if ($mixed) {
        $birthday = "CASE m.status WHEN 'deleted' THEN mda.birthday WHEN 'hibernated' THEN mdh.birthday ELSE md.birthday END";
        $visibility = "CASE m.status WHEN 'deleted' THEN mda.visibility WHEN 'hibernated' THEN mdh.visibility ELSE md.visibility END";
    } else {
        $birthday = 'md.birthday';
        $visibility = 'md.visibility';
    }
    $age = contacts_lists_age_sql($birthday);
    return "SELECT m.id AS user_id, m.name AS name, m.gender AS gender, m.status AS status,
            {$age} AS age, city.nev AS city, city.mn AS locality, {$visibility} AS visibility,
            ml.last_login_time AS at
        {$from}
        ORDER BY ml.last_login_time DESC, m.id DESC
        LIMIT {$probe} OFFSET {$offset}";
}

function contacts_lists_seen_sql(string $direction, bool $unseen, bool $hibernated, int $offset, int $probe, bool $count): ?string
{
    if ($direction === 'me') {
        $inner = "SELECT who AS user_id, MAX(`when`) AS seen_at
            FROM event_log
            WHERE whom = ? AND who <> ? AND what = 'megnez'";
        if ($unseen) {
            $inner .= "
              AND who NOT IN (SELECT whom FROM event_log WHERE who = ? AND what = 'megnez')";
        }
        $inner .= '
            GROUP BY who';
    } elseif ($direction === 'them') {
        $inner = "SELECT whom AS user_id, MAX(`when`) AS seen_at
            FROM event_log
            WHERE who = ? AND whom <> ? AND what = 'megnez'
            GROUP BY whom";
    } else {
        return null;
    }
    $status = $hibernated ? "m.status IN ('active', 'hibernated')" : "m.status = 'active'";
    $datas = $hibernated
        ? "LEFT JOIN members_datas md ON md.id = m.id AND m.status = 'active'
        LEFT JOIN members_datas_hibernated mdh ON mdh.id = m.id AND m.status = 'hibernated'
        LEFT JOIN city ON city.id = CASE m.status WHEN 'hibernated' THEN mdh.residence2 ELSE md.residence2 END"
        : "JOIN members_datas md ON md.id = m.id
        LEFT JOIN city ON city.id = md.residence2";
    $from = "FROM ({$inner}) e
        JOIN members m ON m.id = e.user_id AND {$status}
        {$datas}";
    if ($count) {
        return "SELECT COUNT(*) AS cnt {$from}";
    }
    if (!contacts_lists_window($offset, $probe)) {
        return null;
    }
    if ($hibernated) {
        $birthday = "CASE m.status WHEN 'hibernated' THEN mdh.birthday ELSE md.birthday END";
        $visibility = "CASE m.status WHEN 'hibernated' THEN mdh.visibility ELSE md.visibility END";
    } else {
        $birthday = 'md.birthday';
        $visibility = 'md.visibility';
    }
    $age = contacts_lists_age_sql($birthday);
    return "SELECT e.user_id AS user_id, e.seen_at AS at, m.name AS name, m.gender AS gender, m.status AS status,
            {$age} AS age, city.nev AS city, city.mn AS locality, {$visibility} AS visibility
        {$from}
        ORDER BY e.seen_at DESC, e.user_id DESC
        LIMIT {$probe} OFFSET {$offset}";
}

/**
 * @return array{list: array{sql: string, types: string, params: list<int|string>}, count: array{sql: string, types: string, params: list<int|string>}}|null
 */
function contacts_lists_statements(
    string $section,
    int $memberId,
    string $contactsDb,
    string $contactsTable,
    int $offset,
    int $probe
): ?array {
    $list = null;
    $count = null;
    $types = '';
    $params = array();
    if ($section === 'events') {
        $list = contacts_lists_events_sql($offset, $probe, false);
        $count = contacts_lists_events_sql($offset, $probe, true);
        $types = 'ii';
        $params = array($memberId, $memberId);
    } elseif ($section === 'favorited_by') {
        $list = contacts_lists_favorited_by_sql($contactsDb, $offset, $probe, false);
        $count = contacts_lists_favorited_by_sql($contactsDb, $offset, $probe, true);
        $types = 'isi';
        $params = array($memberId, 'kedvenc', $memberId);
    } elseif ($section === 'favorites' || $section === 'blocked' || $section === 'uninteresting' || $section === 'correspondents') {
        $mixed = $section === 'correspondents';
        $list = contacts_lists_owned_sql($contactsDb, $contactsTable, $mixed, $offset, $probe, false);
        $count = contacts_lists_owned_sql($contactsDb, $contactsTable, $mixed, $offset, $probe, true);
        $type = 'kedvenc';
        if ($section === 'blocked') {
            $type = 'tiltott';
        } elseif ($section === 'uninteresting') {
            $type = to_db_charset('érdektelen');
        } elseif ($section === 'correspondents') {
            $type = to_db_charset('levél');
        }
        $types = 'isi';
        $params = array($memberId, $type, $memberId);
    } elseif ($section === 'seen_me' || $section === 'seen_unseen' || $section === 'seen') {
        $direction = $section === 'seen' ? 'them' : 'me';
        $unseen = $section === 'seen_unseen';
        $hibernated = $section === 'seen_me';
        $list = contacts_lists_seen_sql($direction, $unseen, $hibernated, $offset, $probe, false);
        $count = contacts_lists_seen_sql($direction, $unseen, $hibernated, $offset, $probe, true);
        $types = $unseen ? 'iii' : 'ii';
        $params = $unseen ? array($memberId, $memberId, $memberId) : array($memberId, $memberId);
    }
    if (!is_string($list) || !is_string($count)) {
        return null;
    }
    return array(
        'list' => array('sql' => $list, 'types' => $types, 'params' => $params),
        'count' => array('sql' => $count, 'types' => $types, 'params' => $params),
    );
}

/**
 * @param array<string, mixed> $row
 * @param array<int, string> $photos
 * @return array<string, mixed>
 */
function contacts_lists_card(array $row, array $photos, bool $event): array
{
    $userId = (int) ($row['user_id'] ?? 0);
    $age = null;
    if (isset($row['age']) && $row['age'] !== null && $row['age'] !== '') {
        $parsed = (int) $row['age'];
        if ($parsed >= 0 && $parsed <= 120) {
            $age = $parsed;
        }
    }
    $visibility = (string) ($row['visibility'] ?? '');
    $photo = $photos[$userId] ?? photo_missing_url();
    if (contacts_lists_photo_hidden($visibility)) {
        $photo = photo_missing_url();
    }
    $city = from_db_charset((string) ($row['city'] ?? ''));
    $locality = from_db_charset((string) ($row['locality'] ?? ''));
    $status = (string) ($row['status'] ?? '');
    if ($status !== 'active' && $status !== 'hibernated' && $status !== 'deleted') {
        $status = null;
    }
    $card = array(
        'user_id' => $userId > 0 ? $userId : null,
        'name' => from_db_charset((string) ($row['name'] ?? '')),
        'age' => $age,
        'gender' => contacts_lists_gender(from_db_charset((string) ($row['gender'] ?? ''))),
        'city' => $city === '' ? null : $city,
        'locality' => $locality === '' ? null : $locality,
        'photo' => $photo,
        'status' => $status,
        'at' => contacts_lists_time($row['at'] ?? null),
    );
    if ($event) {
        $card['what'] = contacts_lists_what((string) ($row['what'] ?? ''));
    }
    return $card;
}

/**
 * @param array<string, array{offset: int, limit: int}> $sections
 * @return array<string, mixed>
 */
function contacts_lists_payload(int $memberId, array $sections): array
{
    if ($memberId < 1) {
        contacts_lists_fail($memberId, 'member');
    }
    $contactsDb = defined('DB_CONTACTS_DBNAME') ? shard_safe_db_name((string) DB_CONTACTS_DBNAME) : null;
    $contactsTable = shard_contacts_table($memberId);
    if ($contactsDb === null || $contactsTable === null) {
        contacts_lists_fail($memberId, 'shard');
    }
    $loaded = array();
    foreach ($sections as $name => $page) {
        $fetch = contacts_lists_fetch_size($page['offset'], $page['limit']);
        if ($fetch['probe'] < 1) {
            $loaded[$name] = array(
                'total' => 0,
                'offset' => $page['offset'],
                'limit' => $page['limit'],
                'has_more' => false,
                'rows' => array(),
            );
            continue;
        }
        $statements = contacts_lists_statements(
            $name,
            $memberId,
            $contactsDb,
            $contactsTable,
            $page['offset'],
            $fetch['probe']
        );
        if ($statements === null) {
            contacts_lists_fail($memberId, 'sql ' . $name);
        }
        $countRows = contacts_lists_select(
            $memberId,
            $name . ' count',
            $statements['count']['sql'],
            $statements['count']['types'],
            $statements['count']['params']
        );
        $rows = contacts_lists_select(
            $memberId,
            $name,
            $statements['list']['sql'],
            $statements['list']['types'],
            $statements['list']['params']
        );
        $paged = contacts_lists_page($rows, $fetch['take']);
        $loaded[$name] = array(
            'total' => (int) ($countRows[0]['cnt'] ?? 0),
            'offset' => $page['offset'],
            'limit' => $page['limit'],
            'has_more' => $paged['has_more'],
            'rows' => $paged['results'],
        );
    }
    $ids = array();
    foreach ($loaded as $block) {
        foreach ($block['rows'] as $row) {
            $id = (int) ($row['user_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
    }
    $photos = $ids === array() ? array() : messages_search_photo_urls($memberId, $ids, true, 'thumb120');
    $out = array('success' => true);
    foreach ($loaded as $name => $block) {
        $cards = array();
        foreach ($block['rows'] as $row) {
            $cards[] = contacts_lists_card($row, $photos, $name === 'events');
        }
        $out[$name] = array(
            'total' => $block['total'],
            'offset' => $block['offset'],
            'limit' => $block['limit'],
            'has_more' => $block['has_more'],
            'results' => $cards,
        );
    }
    return $out;
}
