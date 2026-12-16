<?php
/**
 * Belépés utáni welcome. A grafikon, a sikertörténet, a cikk és a
 * „legutóbb őket láttad” lista nincs benne. A saved_searches táblát
 * csak olvassa, a gyorskeresés utolsó értékét az app tárolja.
 *
 * A profil, a mentett keresés, a kupon, a moderátor-számláló és az
 * olvasatlan levél a masterről jön: egy sor, illetve a friss levél ne
 * maradjon le a replika késése miatt.
 * Az ajánlás, az esemény, a látogatók és a kedvencek listája a slave-en fut.
 * A Neked ajánljuk lista a sessionben marad: egy belépésen belül egyszer
 * kérdezzük le, a sorrenddel együtt. Először 14 napos belépés, ha nincs
 * meg a 12, ugyanazzal a szűréssel 30 nap, és ha még mindig hiányzik,
 * a tágabb kor és táv 90 nappal. Ismétlődő tag nem kerül be.
 */

require_once __DIR__ . '/shard_tables.php';
require_once __DIR__ . '/photo_url.php';
require_once __DIR__ . '/messages_search.php';
require_once __DIR__ . '/vip_status.php';

function welcome_fail(string $message): never
{
    app_log('welcome', $message);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * @param list<int|string> $values
 */
function welcome_bind(mysqli_stmt $stmt, string $types, array $values): bool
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
 * @return list<array<string, mixed>>
 */
function welcome_select(string $label, string $sql, string $types, array $params, bool $slave): array
{
    $db = db($slave);
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        welcome_fail($label . ' prepare errno=' . $db->errno);
    }
    if (!welcome_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        welcome_fail($label . ' exec errno=' . $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        welcome_fail($label . ' result errno=' . $errno);
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

function welcome_api_gender(string $utf8): ?string
{
    if ($utf8 === 'férfi') {
        return 'male';
    }
    if ($utf8 === 'nő') {
        return 'female';
    }
    return null;
}

/**
 * A vars nyers latin1 serialize. Előbb unserialize, utána a szöveg konverziója.
 * Használható age és gender nélkül null: a hívó a kiszámolt alapot adja.
 *
 * @return array{min_age: int, max_age: int, gender: string, with_photo: bool}|null
 */
function welcome_quick_search_saved(?string $raw): ?array
{
    if ($raw === null || $raw === '') {
        return null;
    }
    $data = @unserialize($raw, array('allowed_classes' => false));
    if (!is_array($data) || !isset($data['age'])) {
        return null;
    }
    $parts = explode(',', (string) $data['age'], 2);
    if (count($parts) !== 2 || !ctype_digit($parts[0]) || !ctype_digit($parts[1])) {
        return null;
    }
    $min = (int) $parts[0];
    $max = (int) $parts[1];
    if ($min < 18 || $max > 99 || $min > $max) {
        return null;
    }
    $gender = welcome_api_gender(from_db_charset((string) ($data['gender'] ?? '')));
    if ($gender === null) {
        return null;
    }
    $photo = isset($data['chk_fenykeppel']) && (string) $data['chk_fenykeppel'] === 'on';
    return array(
        'min_age' => $min,
        'max_age' => $max,
        'gender' => $gender,
        'with_photo' => $photo,
    );
}

/**
 * @return array{0: int, 1: int}
 */
function welcome_default_ages(?int $age): array
{
    if ($age === null || $age < 1) {
        return array(30, 45);
    }
    $min = max(18, min(99, $age - 10));
    $max = min(99, max($min, $age + 10));
    return array($min, $max);
}

/** Hetero és bi: ellentétes nem. Homo: saját nem. A nem férfi ág a nő. */
function welcome_default_gender(string $genderUtf8, string $sexualityUtf8): string
{
    $male = $genderUtf8 === 'férfi';
    $homo = $sexualityUtf8 === 'homoszexuális';
    if ($male && $homo) {
        return 'male';
    }
    if ($male) {
        return 'female';
    }
    if ($homo) {
        return 'female';
    }
    return 'male';
}

/**
 * @return array{min_age: int, max_age: int, gender: string, with_photo: bool}
 */
function welcome_quick_search_default(?int $age, string $genderUtf8, string $sexualityUtf8): array
{
    $bounds = welcome_default_ages($age);
    return array(
        'min_age' => $bounds[0],
        'max_age' => $bounds[1],
        'gender' => welcome_default_gender($genderUtf8, $sexualityUtf8),
        'with_photo' => false,
    );
}

function welcome_profile_sql(): string
{
    return "SELECT m.name AS name, m.gender AS gender,
            md.subscription_time AS subscription_time,
            md.pay_vipplus_mode AS pay_vipplus_mode,
            md.sexuality AS sexuality,
            md.sexuality_male AS sexuality_male,
            md.sexuality_female AS sexuality_female,
            md.min_age AS min_age, md.max_age AS max_age,
            md.residence2 AS residence2, md.s_residence2 AS s_residence2,
            IF(md.birthday IS NULL OR md.birthday = '0000-00-00', NULL,
               EXTRACT(YEAR FROM (FROM_DAYS(TO_DAYS(NOW()) - TO_DAYS(md.birthday))))) AS age
        FROM members m
        JOIN members_datas md ON md.id = m.id
        WHERE m.id = ?";
}

function welcome_saved_search_sql(): string
{
    return "SELECT vars FROM saved_searches
        WHERE member_id = ? AND type = 'auto'
        ORDER BY search_date DESC, id DESC
        LIMIT 1";
}

function welcome_unread_sql(string $dbName, string $table): string
{
    return 'SELECT COUNT(id) AS cnt FROM `' . $dbName . '`.`' . $table . '`
        WHERE recipient_id = ? AND status = \'Unread\' AND folder_name = ?';
}

function welcome_seen_since_sql(): string
{
    return "SELECT COUNT(*) AS cnt FROM (
            SELECT who FROM event_log
            WHERE whom = ? AND `when` > ? AND what = 'megnez'
            GROUP BY who
        ) t";
}

function welcome_personality_sql(): string
{
    return "SELECT COUNT(*) AS cnt FROM ps_test
        WHERE member_id = ? AND t1 <> '' AND t2 <> '' AND t3 <> '' AND t4 <> ''";
}

function welcome_coupons_sql(): string
{
    return "SELECT id, days, note FROM vip_coupons WHERE userid = ? AND used = 'no'";
}

/** Nincs sor a moderator táblában: a tag moderált. Van sor: még a sorban van. */
function welcome_moderator_sql(): string
{
    return 'SELECT COUNT(id) AS cnt FROM moderator WHERE user_id = ?';
}

function welcome_is_moderated(int $count): bool
{
    return $count === 0;
}

function welcome_own_photo_sql(string $dbName, string $table): string
{
    return 'SELECT p.id AS id
        FROM `' . $dbName . '`.`' . $table . '` AS p
        LEFT JOIN `' . $dbName . '`.photo_moderator AS pm
            ON p.id = pm.photo_id AND p.owner_id = pm.user_id
        WHERE p.owner_id = ? AND pm.user_id IS NULL
        ORDER BY p.order_id DESC, p.id DESC
        LIMIT 1';
}

/**
 * A végpontok 18 és 99 között maradnak. 16-ból 18, 106-ból 99.
 * Ha a vágás után a minimum nagyobb, a maximum feljön rá.
 *
 * @return array{0: int, 1: int}
 */
function welcome_recommend_clamp_span(int $min, int $max): array
{
    $min = max(18, min(99, $min));
    $max = max(18, min(99, $max));
    if ($min > $max) {
        $max = $min;
    }
    return array($min, $max);
}

/**
 * Kitöltött ideális kor, különben a néző neme és hogy kit keres.
 * Üres sexuality_male és sexuality_female: homo a saját nem, bi mindkettő,
 * minden más az ellentétes nem. Ismeretlen kor: 25–55.
 *
 * @return array{0: int, 1: int}
 */
function welcome_recommend_age_window(
    ?int $age,
    string $gender,
    string $sexuality,
    string $seekMale,
    string $seekFemale,
    int $statedMin,
    int $statedMax
): array {
    if ($statedMin > 0 && $statedMax > 0) {
        return welcome_recommend_clamp_span($statedMin, $statedMax);
    }
    if ($age === null || $age < 1) {
        return array(25, 55);
    }
    $seeksMale = $seekMale !== '';
    $seeksFemale = $seekFemale !== '';
    $viewerMale = $gender === 'férfi';
    if (!$seeksMale && !$seeksFemale) {
        if ($sexuality === 'biszexuális') {
            $seeksMale = true;
            $seeksFemale = true;
        } elseif ($sexuality === 'homoszexuális') {
            $seeksMale = $viewerMale;
            $seeksFemale = !$viewerMale;
        } else {
            $seeksMale = !$viewerMale;
            $seeksFemale = $viewerMale;
        }
    }
    $mins = array();
    $maxs = array();
    if ($viewerMale) {
        $mins[] = intdiv($age, 2) + 7;
        $maxs[] = $age + 12;
    } else {
        if ($seeksMale) {
            $mins[] = $age - 10;
            $maxs[] = $age + 15;
        }
        if ($seeksFemale) {
            $mins[] = $age - 12;
            $maxs[] = $age + 12;
        }
    }
    if ($mins === array()) {
        return array(25, 55);
    }
    return welcome_recommend_clamp_span(min($mins), max($maxs));
}

/**
 * A szűk ablak mindkét vége 8 évvel. A 18–99 vágás utána is érvényes.
 *
 * @param array{0: int, 1: int} $window
 * @return array{0: int, 1: int}
 */
function welcome_recommend_wide_window(array $window): array
{
    return welcome_recommend_clamp_span($window[0] - 8, $window[1] + 8);
}

/**
 * @param array<string, mixed> $profile
 */
function welcome_recommend_viewer_age(array $profile): ?int
{
    if (isset($profile['age']) && $profile['age'] !== null && $profile['age'] !== '' && (int) $profile['age'] > 0) {
        return (int) $profile['age'];
    }
    return null;
}

/**
 * @param array<string, mixed> $profile
 * @return array{0: int, 1: int}
 */
function welcome_recommend_span(array $profile): array
{
    return welcome_recommend_age_window(
        welcome_recommend_viewer_age($profile),
        (string) ($profile['gender'] ?? ''),
        (string) ($profile['sexuality'] ?? ''),
        (string) ($profile['sexuality_male'] ?? ''),
        (string) ($profile['sexuality_female'] ?? ''),
        (int) ($profile['min_age'] ?? 0),
        (int) ($profile['max_age'] ?? 0)
    );
}

/**
 * Belföldi távolság csak kitöltött, 1–3845 közötti preferenciánál van.
 *
 * @param array<string, mixed> $profile
 */
function welcome_recommend_distance_applies(array $profile): bool
{
    $residence = (int) ($profile['residence2'] ?? 0);
    $distancePref = (int) ($profile['s_residence2'] ?? 0);
    return $distancePref > 0 && $distancePref < 3846 && $residence > 0 && $residence < 3846;
}

/**
 * A tágítás akkor ér valamit, ha a korablak vagy a belföldi táv nő.
 *
 * @param array<string, mixed> $profile
 */
function welcome_recommend_can_widen(array $profile): bool
{
    if (welcome_recommend_distance_applies($profile)) {
        return true;
    }
    $tight = welcome_recommend_span($profile);
    $wide = welcome_recommend_wide_window($tight);
    return $wide[0] !== $tight[0] || $wide[1] !== $tight[1];
}

function welcome_recommend_order(int $roll, int $limit = 12): string
{
    $limit = max(1, min(12, $limit));
    $orders = array(
        1 => 'ml.last_login_time ASC',
        2 => 'ml.last_login_time DESC',
        3 => 'md.birthday ASC',
        4 => 'md.birthday DESC',
        5 => 'md.reg_time DESC',
        6 => 'md.reg_time ASC',
        7 => 'md.height DESC',
        8 => 'md.height ASC',
        9 => 'md.subscription_time DESC',
    );
    $order = $orders[$roll] ?? 'm.id DESC';
    return 'ORDER BY ' . $order . ' LIMIT ' . $limit;
}

/**
 * Az ajánló belépési ablaka: az első lekérdezés 14 nap, a második 30,
 * a tágított harmadik 90. Más érték 14 napra esik vissza.
 */
function welcome_recommend_login_days(int $days): int
{
    if ($days === 30 || $days === 90) {
        return $days;
    }
    return 14;
}

/**
 * A $wide ág a hiányzó helyekhez való: belföldön 80 km, a kor mindkét
 * vége 8 évvel tágabb. Az $excludeIds-ben lévő tagok kimaradnak.
 * A $loginDays az utolsó belépés felső határa, napban.
 *
 * @param array<string, mixed> $profile UTF-8 mezők
 * @param list<int> $excludeIds
 * @return array{sql: string, types: string, params: list<int|string>}|null
 */
function welcome_recommend_query(int $memberId, array $profile, int $roll, string $contactsDb, string $contactsTable, string $distancesDb, int $limit = 12, bool $wide = false, array $excludeIds = array(), int $loginDays = 14): ?array
{
    if (shard_safe_db_name($contactsDb) === null || shard_safe_db_name($distancesDb) === null) {
        return null;
    }
    if (preg_match('/^contacts_0[0-9]{3}$/', $contactsTable) !== 1) {
        return null;
    }
    $residence = (int) ($profile['residence2'] ?? 0);
    $distanceJoin = '';
    if (welcome_recommend_distance_applies($profile)) {
        $km = $wide ? 80 : 60;
        $distanceJoin = 'JOIN `' . $distancesDb . '`.`from_' . $residence . '` d
            ON d.`to` = md.residence2 AND d.distance < ' . $km . ' ';
    }

    $genderMale = to_db_charset('férfi');
    $blocked = to_db_charset('érdektelen');
    $params = array($memberId, $blocked, 'tiltott', $memberId);
    $types = 'issi';

    $where = "WHERE m.status = 'active'
        AND m.id <> ?
        AND m.id > 100009
        AND c.contact_type IS NULL
        AND md.visibility <> 'contacted'
        AND md.has_photo = 'yes'
        AND (TO_DAYS(NOW()) - TO_DAYS(ml.last_login_time)) <= " . welcome_recommend_login_days($loginDays) . ' ';

    if ($residence >= 5000) {
        $where .= 'AND md.residence2 = ? ';
        $params[] = $residence;
        $types .= 'i';
    }

    $sexuality = to_db_charset((string) ($profile['sexuality'] ?? ''));
    if (($profile['gender'] ?? '') === 'férfi') {
        $where .= "AND (FIND_IN_SET(?, md.s_sexuality_male) > 0 OR md.s_sexuality_male = '') ";
    } else {
        $where .= "AND (FIND_IN_SET(?, md.s_sexuality_female) > 0 OR md.s_sexuality_female = '') ";
    }
    $params[] = $sexuality;
    $types .= 's';

    $seekMale = to_db_charset((string) ($profile['sexuality_male'] ?? ''));
    $seekFemale = to_db_charset((string) ($profile['sexuality_female'] ?? ''));
    if ($seekMale !== '' && $seekFemale !== '') {
        $where .= "AND (CASE WHEN m.gender = ?
            THEN FIND_IN_SET(md.sexuality, ?) > 0
            ELSE FIND_IN_SET(md.sexuality, ?) > 0 END) ";
        $params[] = $genderMale;
        $params[] = $seekMale;
        $params[] = $seekFemale;
        $types .= 'sss';
    } elseif ($seekMale !== '') {
        $where .= "AND (CASE WHEN m.gender = ?
            THEN FIND_IN_SET(md.sexuality, ?) > 0 END) ";
        $params[] = $genderMale;
        $params[] = $seekMale;
        $types .= 'ss';
    } elseif ($seekFemale !== '') {
        $where .= "AND (CASE WHEN m.gender <> ?
            THEN FIND_IN_SET(md.sexuality, ?) > 0 END) ";
        $params[] = $genderMale;
        $params[] = $seekFemale;
        $types .= 'ss';
    }

    $viewerAge = welcome_recommend_viewer_age($profile);
    $window = welcome_recommend_span($profile);
    if ($wide) {
        $window = welcome_recommend_wide_window($window);
    }
    $exclude = array();
    foreach ($excludeIds as $excludedId) {
        $excludedId = (int) $excludedId;
        if ($excludedId > 0) {
            $exclude[$excludedId] = $excludedId;
        }
    }
    if ($exclude !== array()) {
        $where .= 'AND m.id NOT IN (' . implode(',', array_fill(0, count($exclude), '?')) . ') ';
        foreach ($exclude as $excludedId) {
            $params[] = $excludedId;
            $types .= 'i';
        }
    }
    $where .= 'AND (NOW() BETWEEN DATE_ADD(md.birthday, INTERVAL ? YEAR)
        AND DATE_ADD(md.birthday, INTERVAL ? YEAR)) ';
    $params[] = $window[0];
    $params[] = $window[1] + 1;
    $types .= 'ii';
    if ($viewerAge !== null) {
        $where .= 'AND (md.min_age = 0 OR md.max_age = 0 OR (? >= md.min_age AND ? <= md.max_age)) ';
        $params[] = $viewerAge;
        $params[] = $viewerAge;
        $types .= 'ii';
    }

    $sql = "SELECT m.id AS user_id, m.name AS name, m.gender AS gender,
            EXTRACT(YEAR FROM (FROM_DAYS(TO_DAYS(NOW()) - TO_DAYS(md.birthday)))) AS age,
            city.nev AS city
        FROM members m
        JOIN members_datas md ON m.id = md.id
        JOIN members_last_login_time ml ON m.id = ml.id
        JOIN city ON city.id = md.residence2
        {$distanceJoin}
        LEFT JOIN `{$contactsDb}`.`{$contactsTable}` c
            ON c.owner_id = ? AND c.contact_id = m.id
            AND (c.contact_type = ? OR c.contact_type = ?)
        {$where}
        " . welcome_recommend_order($roll, $limit);

    return array('sql' => $sql, 'types' => $types, 'params' => $params);
}

/**
 * A szűk lista elé kerül. Ismétlődő user_id kimarad, legfeljebb 12 sor.
 *
 * @param list<array<string, mixed>> $rows
 * @param list<array<string, mixed>> $extra
 * @return list<array<string, mixed>>
 */
function welcome_recommend_merge(array $rows, array $extra): array
{
    $seen = array();
    $out = array();
    foreach (array($rows, $extra) as $batch) {
        foreach ($batch as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['user_id'] ?? 0);
            if ($id < 1 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = $row;
            if (count($out) >= 12) {
                return $out;
            }
        }
    }
    return $out;
}

/**
 * A belépés sessionjében tárolt ajánlólista. Üres tömb is érvényes találat:
 * nincs új lekérdezés, ha senki sem felelt meg.
 *
 * @return list<array<string, mixed>>|null
 */
function welcome_session_recommended(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return null;
    }
    $cached = $_SESSION['welcome_neked_ajanljuk_v2'] ?? null;
    if (!is_array($cached)) {
        return null;
    }
    return $cached;
}

/**
 * @param list<array<string, mixed>> $rows
 */
function welcome_session_recommended_store(array $rows): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $_SESSION['welcome_neked_ajanljuk_v2'] = $rows;
}

function welcome_events_sql(): string
{
    return "SELECT e.user_id, e.what, e.seen_at, m.name AS name, m.gender AS gender,
            EXTRACT(YEAR FROM (FROM_DAYS(TO_DAYS(NOW()) - TO_DAYS(md.birthday)))) AS age,
            city.nev AS city, city.megye AS county, city.mn AS locality
        FROM (
            SELECT who AS user_id, what, MAX(`when`) AS seen_at
            FROM event_log
            WHERE whom = ? AND who <> ?
            GROUP BY what, who, DATE(`when`)
        ) e
        JOIN members m ON m.id = e.user_id AND m.status <> 'deleted'
        JOIN members_datas md ON md.id = m.id
        JOIN city ON city.id = md.residence2
        ORDER BY e.seen_at DESC
        LIMIT 2";
}

function welcome_seen_me_sql(): string
{
    return "SELECT e.user_id, e.seen_at, m.name AS name, m.gender AS gender,
            EXTRACT(YEAR FROM (FROM_DAYS(TO_DAYS(NOW()) - TO_DAYS(md.birthday)))) AS age,
            city.nev AS city
        FROM (
            SELECT who AS user_id, MAX(`when`) AS seen_at
            FROM event_log
            WHERE whom = ? AND who <> ? AND what = 'megnez'
            GROUP BY who
        ) e
        JOIN members m ON m.id = e.user_id AND m.status <> 'deleted'
        JOIN members_datas md ON md.id = m.id
        JOIN city ON city.id = md.residence2
        ORDER BY e.seen_at DESC
        LIMIT 12";
}

function welcome_seen_unseen_sql(string $contactsDb, string $contactsTable): ?string
{
    if (shard_safe_db_name($contactsDb) === null || preg_match('/^contacts_0[0-9]{3}$/', $contactsTable) !== 1) {
        return null;
    }
    return "SELECT e.user_id, e.seen_at, m.name AS name, m.gender AS gender,
            EXTRACT(YEAR FROM (FROM_DAYS(TO_DAYS(NOW()) - TO_DAYS(md.birthday)))) AS age,
            city.nev AS city
        FROM (
            SELECT event_log.who AS user_id, MAX(event_log.`when`) AS seen_at
            FROM event_log
            LEFT JOIN `{$contactsDb}`.`{$contactsTable}` c
                ON c.owner_id = ? AND c.contact_id = event_log.who
                AND (c.contact_type = ? OR c.contact_type = ?)
            WHERE event_log.whom = ? AND event_log.who <> ?
              AND event_log.what = 'megnez'
              AND c.contact_type IS NULL
              AND event_log.who NOT IN (
                  SELECT whom FROM event_log WHERE who = ? AND what = 'megnez'
              )
            GROUP BY event_log.who
        ) e
        JOIN members m ON m.id = e.user_id AND m.status <> 'deleted'
        JOIN members_datas md ON md.id = m.id
        JOIN city ON city.id = md.residence2
        ORDER BY e.seen_at DESC
        LIMIT 12";
}

function welcome_favorites_sql(string $contactsDb, string $contactsTable): ?string
{
    if (shard_safe_db_name($contactsDb) === null || preg_match('/^contacts_0[0-9]{3}$/', $contactsTable) !== 1) {
        return null;
    }
    return "SELECT c.contact_id AS user_id, m.name AS name, m.gender AS gender,
            EXTRACT(YEAR FROM (FROM_DAYS(TO_DAYS(NOW()) - TO_DAYS(md.birthday)))) AS age,
            city.nev AS city, ml.last_login_time AS seen_at
        FROM `{$contactsDb}`.`{$contactsTable}` c
        JOIN members m ON m.id = c.contact_id
        JOIN members_datas md ON md.id = m.id
        LEFT JOIN members_last_login_time ml ON ml.id = m.id
        JOIN city ON city.id = md.residence2
        WHERE c.owner_id = ? AND c.contact_type = ? AND m.status <> 'deleted'
        ORDER BY ml.last_login_time DESC
        LIMIT 12";
}

function welcome_event_kind(string $what): string
{
    if ($what === 'megnez') {
        return 'profile_view';
    }
    if ($what === 'parkerdest_ir') {
        return 'greeting';
    }
    return 'message';
}

/**
 * @param array<string, mixed> $row
 * @param array<int, string> $photos
 * @return array<string, mixed>
 */
function welcome_person(array $row, array $photos, bool $event): array
{
    $age = isset($row['age']) && $row['age'] !== null && $row['age'] !== '' ? (int) $row['age'] : null;
    $at = isset($row['seen_at']) && $row['seen_at'] !== null && $row['seen_at'] !== ''
        ? (string) $row['seen_at']
        : null;
    $userId = (int) ($row['user_id'] ?? 0);
    $city = from_db_charset((string) ($row['city'] ?? ''));
    $card = array(
        'user_id' => $userId > 0 ? $userId : null,
        'name' => from_db_charset((string) ($row['name'] ?? '')),
        'age' => $age,
        'gender' => welcome_api_gender(from_db_charset((string) ($row['gender'] ?? ''))),
        'city' => $city === '' ? null : $city,
        'photo' => $photos[$userId] ?? photo_missing_url(),
        'at' => $at,
        'revealed' => true,
    );
    if ($event) {
        $card['what'] = welcome_event_kind((string) ($row['what'] ?? ''));
        $county = from_db_charset((string) ($row['county'] ?? ''));
        $card['county'] = $county === '' ? null : $county;
        $locality = from_db_charset((string) ($row['locality'] ?? ''));
        $card['locality'] = $locality === '' ? null : $locality;
    }
    return $card;
}

/**
 * @param list<array<string, mixed>> $rows
 * @param array<int, string> $photos
 * @return list<array<string, mixed>>
 */
function welcome_people(array $rows, array $photos, bool $event): array
{
    $cards = array();
    foreach ($rows as $row) {
        $cards[] = welcome_person($row, $photos, $event);
    }
    return $cards;
}

function welcome_mysql_time(mixed $value): ?string
{
    if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value) !== 1) {
        return null;
    }
    if ($value === '0000-00-00 00:00:00') {
        return null;
    }
    return $value;
}

/**
 * A vip_status_resolve szabálya. A $now Y-m-d H:i:s, Europe/Budapest.
 *
 * @return array{vip: string, vip_until: string|null}
 */
function welcome_vip(?string $subscriptionTime, string $vipPlusMode, string $now): array
{
    return vip_status_resolve($subscriptionTime, $vipPlusMode, $now);
}

/**
 * @param list<array<string, mixed>> $rows
 * @return list<int>
 */
function welcome_ids(array $rows): array
{
    $ids = array();
    foreach ($rows as $row) {
        $id = (int) ($row['user_id'] ?? 0);
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    return $ids;
}

/**
 * @return array<string, mixed>
 */
function welcome_payload(int $memberId, ?string $previousLogin): array
{
    if ($memberId < 1) {
        welcome_fail('member id');
    }
    $contactsDb = defined('DB_CONTACTS_DBNAME') ? shard_safe_db_name((string) DB_CONTACTS_DBNAME) : null;
    $photosDb = defined('DB_PHOTOS_DBNAME') ? shard_safe_db_name((string) DB_PHOTOS_DBNAME) : null;
    $mailDb = defined('DB_MAIL_DBNAME') ? shard_safe_db_name((string) DB_MAIL_DBNAME) : null;
    $distancesDb = defined('DB_DISTANCES_DBNAME') ? shard_safe_db_name((string) DB_DISTANCES_DBNAME) : null;
    $contactsTable = shard_contacts_table($memberId);
    $photosTable = shard_photos_table($memberId);
    $mailTable = shard_mail_table($memberId);
    $photoSuffix = shard_photos_suffix($memberId);
    if ($contactsDb === null || $photosDb === null || $mailDb === null || $distancesDb === null
        || $contactsTable === null || $photosTable === null || $mailTable === null || $photoSuffix === null) {
        welcome_fail('shard member=' . $memberId);
    }

    $profileRows = welcome_select('profile', welcome_profile_sql(), 'i', array($memberId), false);
    if ($profileRows === array()) {
        welcome_fail('profile missing member=' . $memberId);
    }
    $profile = from_db_charset_row($profileRows[0]);
    $vipState = welcome_vip(
        isset($profile['subscription_time']) ? (string) $profile['subscription_time'] : null,
        (string) ($profile['pay_vipplus_mode'] ?? ''),
        vip_status_now()
    );

    $photoRows = welcome_select(
        'own photo',
        welcome_own_photo_sql($photosDb, $photosTable),
        'i',
        array($memberId),
        true
    );
    $ownPhoto = $photoRows === array()
        ? photo_missing_url()
        : photo_file_url($photoSuffix, (int) $photoRows[0]['id'], 'thumb250');

    $unreadRows = welcome_select(
        'unread',
        welcome_unread_sql($mailDb, $mailTable),
        'is',
        array($memberId, to_db_charset('Bejövő')),
        false
    );
    $unread = (int) ($unreadRows[0]['cnt'] ?? 0);

    $seenSince = 0;
    $previous = welcome_mysql_time($previousLogin);
    if ($previous !== null) {
        $seenRows = welcome_select('seen since', welcome_seen_since_sql(), 'is', array($memberId, $previous), true);
        $seenSince = (int) ($seenRows[0]['cnt'] ?? 0);
    }

    $psRows = welcome_select('personality', welcome_personality_sql(), 'i', array($memberId), false);
    $personalityMissing = (int) ($psRows[0]['cnt'] ?? 0) === 0;

    $moderatorRows = welcome_select('moderator', welcome_moderator_sql(), 'i', array($memberId), false);
    $isModerated = welcome_is_moderated((int) ($moderatorRows[0]['cnt'] ?? 0));

    $couponRows = welcome_select('coupons', welcome_coupons_sql(), 'i', array($memberId), false);
    $coupons = array();
    foreach ($couponRows as $coupon) {
        $note = from_db_charset((string) ($coupon['note'] ?? ''));
        $coupons[] = array(
            'id' => (int) $coupon['id'],
            'days' => (int) $coupon['days'],
            'note' => $note,
        );
    }

    $savedRows = welcome_select('saved search', welcome_saved_search_sql(), 'i', array($memberId), false);
    $savedRaw = $savedRows === array() ? null : (string) ($savedRows[0]['vars'] ?? '');
    $quick = welcome_quick_search_saved($savedRaw);
    if ($quick === null) {
        $age = isset($profile['age']) && $profile['age'] !== null && $profile['age'] !== ''
            ? (int) $profile['age']
            : null;
        $quick = welcome_quick_search_default(
            $age,
            (string) ($profile['gender'] ?? ''),
            (string) ($profile['sexuality'] ?? '')
        );
    }

    $recommendedRows = welcome_session_recommended();
    if ($recommendedRows === null) {
        $roll = random_int(1, 10);
        $recommend = welcome_recommend_query($memberId, $profile, $roll, $contactsDb, $contactsTable, $distancesDb);
        if ($recommend === null) {
            welcome_fail('list sql member=' . $memberId);
        }
        $recommendedRows = welcome_select('recommend', $recommend['sql'], $recommend['types'], $recommend['params'], true);
        $missing = 12 - count($recommendedRows);
        if ($missing > 0) {
            $month = welcome_recommend_query(
                $memberId,
                $profile,
                $roll,
                $contactsDb,
                $contactsTable,
                $distancesDb,
                $missing,
                false,
                welcome_ids($recommendedRows),
                30
            );
            if ($month === null) {
                welcome_fail('list sql member=' . $memberId);
            }
            $monthRows = welcome_select('recommend 30', $month['sql'], $month['types'], $month['params'], true);
            $recommendedRows = welcome_recommend_merge($recommendedRows, $monthRows);
        }
        $missing = 12 - count($recommendedRows);
        if ($missing > 0 && welcome_recommend_can_widen($profile)) {
            $wide = welcome_recommend_query(
                $memberId,
                $profile,
                $roll,
                $contactsDb,
                $contactsTable,
                $distancesDb,
                $missing,
                true,
                welcome_ids($recommendedRows),
                90
            );
            if ($wide === null) {
                welcome_fail('list sql member=' . $memberId);
            }
            $extra = welcome_select('recommend wide', $wide['sql'], $wide['types'], $wide['params'], true);
            $recommendedRows = welcome_recommend_merge($recommendedRows, $extra);
        }
        welcome_session_recommended_store($recommendedRows);
    }
    $seenUnseenSql = welcome_seen_unseen_sql($contactsDb, $contactsTable);
    $favoritesSql = welcome_favorites_sql($contactsDb, $contactsTable);
    if ($seenUnseenSql === null || $favoritesSql === null) {
        welcome_fail('list sql member=' . $memberId);
    }

    $eventRows = welcome_select('events', welcome_events_sql(), 'ii', array($memberId, $memberId), true);
    $seenMeRows = welcome_select('seen me', welcome_seen_me_sql(), 'ii', array($memberId, $memberId), true);
    $unseenParams = array(
        $memberId,
        to_db_charset('érdektelen'),
        'tiltott',
        $memberId,
        $memberId,
        $memberId,
    );
    $unseenRows = welcome_select('seen unseen', $seenUnseenSql, 'issiii', $unseenParams, true);
    $favoriteRows = welcome_select(
        'favorites',
        $favoritesSql,
        'is',
        array($memberId, to_db_charset('kedvenc')),
        true
    );

    $photoIds = array_merge(
        welcome_ids($recommendedRows),
        welcome_ids($favoriteRows),
        welcome_ids($eventRows),
        welcome_ids($seenMeRows),
        welcome_ids($unseenRows)
    );
    $photos = messages_search_photo_urls($memberId, $photoIds, true, 'thumb250');

    return array(
        'success' => true,
        'profile' => array(
            'user_id' => $memberId,
            'name' => (string) ($profile['name'] ?? ''),
            'photo' => $ownPhoto,
            'vip' => $vipState['vip'],
            'vip_until' => $vipState['vip_until'],
            'is_moderated' => $isModerated,
        ),
        'notifications' => array(
            'unread_messages' => $unread,
            'seen_since_last_login' => $seenSince,
            'no_photo' => $photoRows === array(),
            'personality_test_missing' => $personalityMissing,
        ),
        'vip_coupons' => $coupons,
        'recommended' => welcome_people($recommendedRows, $photos, false),
        'events' => welcome_people($eventRows, $photos, true),
        'seen_unseen' => welcome_people($unseenRows, $photos, false),
        'seen_me' => welcome_people($seenMeRows, $photos, false),
        'favorites' => welcome_people($favoriteRows, $photos, false),
        'quick_search' => $quick,
    );
}
