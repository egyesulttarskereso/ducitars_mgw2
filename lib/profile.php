<?php
/**
 * Profil adatlap. A viselkedés a member_data.inc.php lapé.
 * A VIP-es mezők értéke kimegy; a vip_only_fields mondja meg,
 * melyiket rejtse el a kliens, amíg a néző nem VIP.
 */

require_once __DIR__ . '/shard_tables.php';
require_once __DIR__ . '/photo_url.php';
require_once __DIR__ . '/reg_places.php';
require_once __DIR__ . '/personality_match.php';
require_once __DIR__ . '/badge_push.php';

const PROFILE_MEMBER_MAX = 16777215;
const PROFILE_EMPTY = '- nincs kitöltve -';
const PROFILE_MODERATED = '--- moderálás alatt ---';

/**
 * @return list<string>
 */
function profile_vip_only_fields(): array
{
    return array('reg_time', 'last_login', 'unread_messages');
}

/**
 * @return list<string>
 */
function profile_hobbies(): array
{
    return array(
        'autók',
        'barkácsolás, kézimunka',
        'divat, szépségápolás',
        'egészséges táplálkozás (natúr-, reformkonyha stb.)',
        'ezotéria, misztikum, okkult tudományok',
        'filmek, sztárok, média',
        'gourmet (ínyenc: finom ételek, borok, szivarok stb.)',
        'kert, szobanövények, virágok',
        'konyhaművészet, receptek',
        'könnyűzene, bulik, pubok',
        'kultúra (irodalom, színház, komolyzene stb.)',
        'különleges hobbik (gyűjtés, modellezés stb.)',
        'lakberendezés, belsőépítészet, enteriőr',
        'művészetek (képző-, tánc- és fotóművészet stb.)',
        'szabad(idő)sportok (biciklizés, hegymászás, vitorlázás stb.)',
        'számítástechnika, internet, computer, webdesign',
        'társadalomtudományok, politika',
        'természet, állatok, növények',
        'természettudományok',
        'utazás',
        'üzlet, pénz, gazdaság',
        'vallás, filozófia, nemzetek kultúrája',
        'versenysportok',
        'alternatív gyógymódok, homeopátia',
        'testkultúra (fitness, jóga, tai-chi stb.)',
        'extrém sportok',
        'háziállatok (kutya, macska, hörcsög, papagáj stb.)',
    );
}

/**
 * @return array{error: string, status: int}|array{member_id: int}
 */
function profile_parse(?array $json): array
{
    $bad = array('error' => 'bad_request', 'status' => 400);
    if (!is_array($json) || !array_key_exists('member_id', $json)) {
        return $bad;
    }
    $id = profile_parse_id($json['member_id']);
    if ($id === null) {
        return $bad;
    }
    return array('member_id' => $id);
}

function profile_parse_id(mixed $value): ?int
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
    if ($id < 1 || $id > PROFILE_MEMBER_MAX) {
        return null;
    }
    return $id;
}

function profile_utf(string $value): string
{
    $text = utf8_numeric_entities(from_db_charset($value));
    return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function profile_plain(string $utf8): string
{
    return html_entity_decode($utf8, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function profile_or_null(string $text): ?string
{
    $text = trim($text);
    if ($text === '' || $text === PROFILE_EMPTY) {
        return null;
    }
    return $text;
}

function profile_api_gender(string $word): ?string
{
    if ($word === 'férfi') {
        return 'male';
    }
    if ($word === 'nő') {
        return 'female';
    }
    return null;
}

function profile_system_bypass(int $viewerId): bool
{
    return $viewerId === 100000 || $viewerId === 100001;
}

function profile_view_exempt(int $viewerId): bool
{
    return in_array($viewerId, array(1000000, 100000, 100001), true);
}

/**
 * null: az adatlap nyitható. Hibernáltnál a hívó az alert_set választ adja.
 */
function profile_block(
    bool $memberFound,
    string $status,
    bool $datasFound,
    bool $banned,
    bool $diplomaMode,
    bool $viewerDiploma,
    string $visibility,
    bool $contacted,
    bool $self,
    int $viewerId
): ?string {
    if (!$memberFound || ($status !== 'active' && $status !== 'hibernated')) {
        return 'not_found';
    }
    if ($status === 'hibernated') {
        return 'hibernated';
    }
    if (!$datasFound) {
        return 'not_found';
    }
    if ($banned) {
        return 'banned';
    }
    if ($self || profile_system_bypass($viewerId)) {
        return null;
    }
    if ($diplomaMode && !$viewerDiploma) {
        return 'diploma_only';
    }
    if ($visibility === 'contacted' && !$contacted) {
        return 'contacted_only';
    }
    return null;
}

function profile_should_record(int $viewerId, int $profileId, ?string $block): bool
{
    return $block === null && $viewerId !== $profileId && !profile_view_exempt($viewerId);
}

function profile_county_name(int $countyId, int $residenceId): ?string
{
    $counties = reg_counties();
    if (!isset($counties[$countyId])) {
        return null;
    }
    $name = $counties[$countyId];
    if ($name === 'Budapest') {
        return null;
    }
    if ($name !== 'Egyéb' && $residenceId < 5000) {
        return $name . ' megye';
    }
    return $name;
}

function profile_distance_allowed(?string $countyName, int $viewerResidence, int $profileResidence): bool
{
    if ($viewerResidence < 1) {
        $viewerResidence = 501;
    }
    if ($countyName === 'Egyéb') {
        return false;
    }
    return $viewerResidence < 5000 && $profileResidence > 0 && $profileResidence < 5000;
}

function profile_viewer_residence(int $residenceId): int
{
    if ($residenceId < 1) {
        return 501;
    }
    return $residenceId;
}

function profile_match_km(?int $distanceKm, int $viewerResidence, int $profileResidence, ?string $countyName): ?int
{
    if (!profile_distance_allowed($countyName, $viewerResidence, $profileResidence)) {
        return null;
    }
    $viewerResidence = profile_viewer_residence($viewerResidence);
    if ($viewerResidence === $profileResidence) {
        return 0;
    }
    return $distanceKm;
}

/**
 * A kereső szexualitása és a két nem. Homoszexuálisnál azonos nem,
 * minden másnál ellentétes. Üres nemnél nem döntünk.
 */
function profile_match_orientation_fits(string $mine, string $theirs, string $mySexuality): bool
{
    if ($mine === '' || $theirs === '') {
        return true;
    }
    $same = $mine === $theirs;
    if ($mySexuality === 'homoszexuális') {
        return $same;
    }
    return !$same;
}

function profile_match_genders_ok(string $viewerGender, string $viewerSexuality, string $partnerGender, string $partnerSexuality): bool
{
    return profile_match_orientation_fits($viewerGender, $partnerGender, $viewerSexuality)
        && profile_match_orientation_fits($partnerGender, $viewerGender, $partnerSexuality);
}

/**
 * A tudományos km-sáv ezrelékben. 0–10 teljes, 10–25-ig a bónusz elfogy,
 * 25–80 egyenletesen csökken, 80-nál a törés, 200-tól a hívó incompatible.
 */
function profile_match_distance_milli(int $km): int
{
    if ($km <= 10) {
        return 1000;
    }
    if ($km <= 25) {
        return (int) round(1000 - (($km - 10) / 15) * 150);
    }
    if ($km < 80) {
        return (int) round(850 - (($km - 25) / 55) * 400);
    }
    if ($km < 200) {
        return (int) round(200 - (($km - 80) / 120) * 150);
    }
    return 0;
}

/**
 * @return list<string>
 */
function profile_match_list(string $stored): array
{
    $labels = array();
    foreach (profile_set_parts($stored) as $part) {
        $label = profile_or_null(profile_plain($part));
        if ($label !== null) {
            $labels[] = $label;
        }
    }
    return $labels;
}

function profile_match_age_active(int $min, int $max): bool
{
    if ($min < 1 || $max < $min) {
        return false;
    }
    return !($min === 18 && $max === 99);
}

function profile_match_range_score(int $value, int $min, int $max, bool $age): ?int
{
    $active = $age ? profile_match_age_active($min, $max) : ($min >= 1 && $max >= $min);
    if (!$active || $value < 1) {
        return null;
    }
    return ($value >= $min && $value <= $max) ? 1000 : 0;
}

function profile_match_list_score(string $personValue, string $wanted): ?int
{
    $list = profile_match_list($wanted);
    if ($list === array()) {
        return null;
    }
    $value = profile_or_null(profile_plain($personValue));
    if ($value === null) {
        return null;
    }
    return in_array($value, $list, true) ? 1000 : 0;
}

function profile_match_radius_score(int $radius, ?int $km): ?int
{
    if ($radius < 1 || $km === null) {
        return null;
    }
    return $km <= $radius ? 1000 : 0;
}

/**
 * Hajszín és szemszín együtt egy szempont. A ki nem töltött
 * rész kimarad. Ha a kereső kért valamit, de a másiknak nincs adata, az is kimarad.
 */
function profile_match_appearance(array $person, array $ideal): ?int
{
    $asked = false;
    $checked = 0;
    $hits = 0;
    foreach (array('hair_color', 'eye_color') as $key) {
        $wanted = profile_match_list((string) ($ideal[$key] ?? ''));
        if ($wanted === array()) {
            continue;
        }
        $asked = true;
        $value = profile_or_null(profile_plain((string) ($person[$key] ?? '')));
        if ($value === null) {
            continue;
        }
        $checked++;
        if (in_array($value, $wanted, true)) {
            $hits++;
        }
    }
    if (!$asked || $checked === 0) {
        return null;
    }
    return (int) round($hits / $checked * 1000);
}

function profile_match_band(int $earned, int $weightSum): string
{
    if ($weightSum < 1) {
        return 'insufficient';
    }
    if ($earned >= $weightSum * 750) {
        return 'high';
    }
    if ($earned >= $weightSum * 400) {
        return 'mid';
    }
    return 'low';
}

/**
 * A kereső kitöltött szempontjainak súlyozott aránya. Kettőnél kevesebb
 * összevethető szempont insufficient. A km-sáv csak akkor módosít, ha már
 * van fokozat. Ismeretlen km kimarad.
 *
 * @param array<string, mixed> $person
 * @param array<string, mixed> $ideal
 */
function profile_match_grade(array $person, array $ideal, ?int $km): string
{
    $items = array();
    $add = function (?int $score, int $weight) use (&$items): void {
        if ($score === null) {
            return;
        }
        $items[] = array($weight, $score);
    };
    $add(profile_match_range_score((int) ($person['age'] ?? 0), (int) ($ideal['min_age'] ?? 0), (int) ($ideal['max_age'] ?? 0), true), 3);
    $add(profile_match_list_score((string) ($person['children'] ?? ''), (string) ($ideal['children'] ?? '')), 3);
    $add(profile_match_list_score((string) ($person['school'] ?? ''), (string) ($ideal['school'] ?? '')), 2);
    $add(profile_match_list_score((string) ($person['smoking'] ?? ''), (string) ($ideal['smoking'] ?? '')), 2);
    $add(profile_match_list_score((string) ($person['drinking'] ?? ''), (string) ($ideal['drinking'] ?? '')), 2);
    $add(profile_match_list_score((string) ($person['marital_status'] ?? ''), (string) ($ideal['marital_status'] ?? '')), 2);
    $add(profile_match_radius_score((int) ($ideal['radius'] ?? 0), $km), 2);
    $add(profile_match_range_score((int) ($person['height'] ?? 0), (int) ($ideal['min_height'] ?? 0), (int) ($ideal['max_height'] ?? 0), false), 1);
    $add(profile_match_list_score((string) ($person['build'] ?? ''), (string) ($ideal['build'] ?? '')), 1);
    $add(profile_match_list_score((string) ($person['children_want'] ?? ''), (string) ($ideal['children_want'] ?? '')), 1);
    $add(profile_match_list_score((string) ($person['job_type'] ?? ''), (string) ($ideal['job_type'] ?? '')), 1);
    $add(profile_match_list_score((string) ($person['humor'] ?? ''), (string) ($ideal['humor'] ?? '')), 1);
    $add(profile_match_appearance($person, $ideal), 1);
    if (count($items) < 2) {
        return 'insufficient';
    }
    $weightSum = 0;
    $earned = 0;
    foreach ($items as $item) {
        $weightSum += $item[0];
        $earned += $item[0] * $item[1];
    }
    if ($km !== null && $km < 200) {
        $weightSum += 2;
        $earned += 2 * profile_match_distance_milli($km);
    }
    return profile_match_band($earned, $weightSum);
}

/**
 * Közös kapu a nem és a 200 km. A két fokozat külön arány.
 *
 * @param array<string, mixed> $viewer
 * @param array<string, mixed> $viewerIdeal
 * @param array<string, mixed> $partner
 * @param array<string, mixed> $partnerIdeal
 * @return array{you_match_them: string, they_match_you: string}
 */
function profile_match_directions(array $viewer, array $viewerIdeal, array $partner, array $partnerIdeal, ?int $km): array
{
    $genderOk = profile_match_genders_ok(
        profile_plain((string) ($viewer['gender'] ?? '')),
        profile_plain((string) ($viewer['sexuality'] ?? '')),
        profile_plain((string) ($partner['gender'] ?? '')),
        profile_plain((string) ($partner['sexuality'] ?? ''))
    );
    if (!$genderOk || ($km !== null && $km >= 200)) {
        return array('you_match_them' => 'incompatible', 'they_match_you' => 'incompatible');
    }
    return array(
        'you_match_them' => profile_match_grade($viewer, $partnerIdeal, $km),
        'they_match_you' => profile_match_grade($partner, $viewerIdeal, $km),
    );
}

function profile_measure(int|string $value): int
{
    if (is_int($value)) {
        return $value;
    }
    $text = str_replace(array(' kg', ' cm'), '', trim((string) $value));
    if ($text !== '' && preg_match('/^-?[0-9]+$/', $text) === 1) {
        return (int) $text;
    }
    return 0;
}

function profile_len(string $text): int
{
    if (function_exists('mb_strlen')) {
        $length = mb_strlen($text, 'UTF-8');
        return $length === false ? strlen($text) : $length;
    }
    $count = preg_match_all('/./u', $text);
    return $count === false ? strlen($text) : $count;
}

/** Más néző a moderátor sor idejére a helyettesítő szöveget kapja. A tulajdonos a tárolt szöveget. */
function profile_text_hidden(bool $moderated, bool $self): bool
{
    return $moderated && !$self;
}

function profile_about_text(string $about, string $name, int $age, string $genderWord, string $city, bool $moderated): string
{
    $text = $about;
    if (profile_len($text) < 100) {
        $text = 'Szia! ' . $name . ' vagyok. ' . $age . ' éves ' . $genderWord
            . ', lakhelyem ' . $city . '. Egyelőre nem volt időm többet írni, de hamarosan pótolom. '
            . 'Örülök, hogy megnézted az adatlapom, ha felkeltettem az érdeklődésed, kérlek vedd fel velem a kapcsolatot!'
            . "\n\nEz egy rendszerüzenet, tagunk egyelőre nem töltötte ki a bemutatkozását.";
    }
    if ($moderated) {
        return PROFILE_MODERATED;
    }
    return $text;
}

/**
 * @return list<string>
 */
function profile_hobby_names(string $stored): array
{
    $list = profile_hobbies();
    $names = array();
    foreach (profile_set_parts($stored) as $part) {
        if (preg_match('/^[0-9]+$/', $part) !== 1) {
            continue;
        }
        $index = (int) $part - 1;
        if ($index >= 0 && isset($list[$index])) {
            $names[] = $list[$index];
        }
    }
    return $names;
}

/**
 * @return list<string>
 */
function profile_set_parts(string $stored): array
{
    $stored = trim($stored);
    if ($stored === '') {
        return array();
    }
    $parts = array();
    foreach (explode(',', $stored) as $part) {
        $part = trim($part);
        if ($part !== '') {
            $parts[] = $part;
        }
    }
    return $parts;
}

/**
 * @return list<string>
 */
function profile_label_list(string $stored): array
{
    $labels = array();
    foreach (profile_set_parts($stored) as $part) {
        $label = profile_or_null(profile_utf($part));
        if ($label !== null) {
            $labels[] = $label;
        }
    }
    return $labels;
}

function profile_positive(int $value): ?int
{
    return $value > 0 ? $value : null;
}

/**
 * @return array{min: int, max: int}|null
 */
function profile_span(int $min, int $max): ?array
{
    if ($min < 1 || $max < 1) {
        return null;
    }
    return array('min' => $min, 'max' => $max);
}

function profile_datetime(?string $value): ?string
{
    if ($value === null || $value === '' || str_starts_with($value, '0000-00-00')) {
        return null;
    }
    return $value;
}

function profile_subscribed(string $subscriptionTime, string $now): bool
{
    return $subscriptionTime !== ''
        && !str_starts_with($subscriptionTime, '0000-00-00')
        && $subscriptionTime >= $now;
}

function profile_fail(string $message): never
{
    app_log('profile', $message);
    json_response(array('success' => false, 'error' => 'server'), 500);
}

function profile_error(string $code, int $status): never
{
    json_response(array('success' => false, 'error' => $code), $status);
}

/**
 * @param list<int|string> $values
 */
function profile_bind(mysqli_stmt $stmt, string $types, array $values): bool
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
function profile_select(string $label, string $sql, string $types, array $params, bool $slave): array
{
    $db = db($slave);
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        profile_fail($label . ' prepare errno=' . $db->errno);
    }
    if (!profile_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        profile_fail($label . ' exec errno=' . $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        profile_fail($label . ' result errno=' . $errno);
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
 * @return array<string, mixed>|null
 */
function profile_one(string $label, string $sql, string $types, array $params, bool $slave): ?array
{
    $rows = profile_select($label, $sql, $types, $params, $slave);
    return $rows[0] ?? null;
}

/**
 * Kiegészítő olvasás. A hiba naplóz, a lap ettől még megnyílik.
 *
 * @param list<int|string> $params
 * @return array<string, mixed>|null
 */
function profile_try_one(string $label, string $sql, string $types, array $params, bool $slave): ?array
{
    $db = db($slave);
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        app_log('profile', $label . ' prepare errno=' . $db->errno);
        return null;
    }
    if (!profile_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        app_log('profile', $label . ' exec errno=' . $errno);
        return null;
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        app_log('profile', $label . ' result errno=' . $errno);
        return null;
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    return is_array($row) ? $row : null;
}

/**
 * @param list<int|string> $params
 */
function profile_exec(string $label, string $sql, string $types, array $params): void
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        profile_fail($label . ' prepare errno=' . $db->errno);
    }
    if (!profile_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        profile_fail($label . ' exec errno=' . $errno);
    }
    $stmt->close();
}

function profile_member_sql(): string
{
    return 'SELECT status FROM members WHERE id = ? LIMIT 1';
}

function profile_data_sql(): string
{
    return 'SELECT
        m.id AS user_id,
        m.name AS name,
        m.gender AS gender,
        md.reg_time AS reg_time,
        md.subscription_time AS subscription_time,
        md.birthday AS birthday,
        md.residence2 AS residence2,
        md.zodiac AS zodiac,
        md.sexuality AS sexuality,
        md.height AS height,
        md.build AS build,
        md.marital_status AS marital_status,
        md.children AS children,
        md.children_want AS children_want,
        md.hair_color AS hair_color,
        md.eye_color AS eye_color,
        md.school AS school,
        md.job AS job,
        md.job_type AS job_type,
        md.humor AS humor,
        md.smoking AS smoking,
        md.drinking AS drinking,
        md.about_me AS about_me,
        md.s_about AS s_about,
        md.language AS language,
        md.interests AS interests,
        md.favourite_book AS favourite_book,
        md.favourite_food AS favourite_food,
        md.favourite_drink AS favourite_drink,
        md.favourite_film AS favourite_film,
        md.favourite_music AS favourite_music,
        md.favourite_hobby AS favourite_hobby,
        md.favourite_actor AS favourite_actor,
        md.favourite_picture AS favourite_picture,
        md.favourite_place AS favourite_place,
        md.favourite_season AS favourite_season,
        md.min_age AS min_age,
        md.max_age AS max_age,
        md.s_min_height AS s_min_height,
        md.s_max_height AS s_max_height,
        md.s_build AS s_build,
        md.s_children AS s_children,
        md.s_children_want AS s_children_want,
        md.s_zodiac AS s_zodiac,
        md.s_hair_color AS s_hair_color,
        md.s_eye_color AS s_eye_color,
        md.s_marital_status AS s_marital_status,
        md.s_school AS s_school,
        md.s_job AS s_job,
        md.s_job_type AS s_job_type,
        md.s_humor AS s_humor,
        md.s_smoking AS s_smoking,
        md.s_drinking AS s_drinking,
        md.s_horoscope AS s_horoscope,
        md.s_residence2 AS s_residence2,
        md.visibility AS visibility,
        md.diploma_mode AS diploma_mode,
        md.pay_vipplus_mode AS pay_vipplus_mode,
        md.ivr AS ivr,
        IF(md.mobile_num <> \'\', \'yes\', \'no\') AS has_mobile,
        ml.last_login_time AS last_login_time,
        city.nev AS city_name,
        city.megye AS county_id,
        EXTRACT(YEAR FROM (FROM_DAYS(TO_DAYS(NOW()) - TO_DAYS(md.birthday)))) AS age
        FROM members m
        JOIN members_datas md ON m.id = md.id
        LEFT JOIN members_last_login_time ml ON m.id = ml.id
        LEFT JOIN city ON city.id = md.residence2
        WHERE m.id = ?
        LIMIT 1';
}

function profile_contacts_sql(string $db, string $table): string
{
    return 'SELECT contact_type FROM `' . $db . '`.`' . $table . '`
        WHERE owner_id = ? AND contact_id = ?';
}

function profile_event_sql(string $what): string
{
    return 'SELECT COUNT(id) AS c FROM event_log WHERE who = ? AND whom = ? AND what = \'' . $what . '\'';
}

/**
 * A két levélirány. A corresponded igaz, ha bármelyik irányban volt levél.
 *
 * @return array{wrote: bool, wrote_me: bool, corresponded: bool}
 */
function profile_mail_directions(bool $wrote, bool $wroteMe): array
{
    return array(
        'wrote' => $wrote,
        'wrote_me' => $wroteMe,
        'corresponded' => $wrote || $wroteMe,
    );
}

function profile_contacted_sql(): string
{
    return 'SELECT COUNT(id) AS c FROM event_log WHERE who = ? AND whom = ?';
}

function profile_online_sql(): string
{
    return 'SELECT sess_member_id FROM users_online WHERE sess_member_id = ? LIMIT 1';
}

function profile_moderator_sql(): string
{
    return 'SELECT user_id FROM moderator WHERE user_id = ? LIMIT 1';
}

function profile_unread_sql(string $db, string $table): string
{
    return 'SELECT COUNT(id) AS c FROM `' . $db . '`.`' . $table . '`
        WHERE recipient_id = ? AND owner_id = ? AND status = \'Unread\'';
}

function profile_photos_sql(string $db, string $table): string
{
    return 'SELECT p.id AS id, p.description AS description, p.order_id AS order_id, p.visible AS visible
        FROM `' . $db . '`.`' . $table . '` p
        LEFT JOIN `' . $db . '`.photo_moderator pm ON p.id = pm.photo_id AND p.owner_id = pm.user_id
        WHERE p.owner_id = ? AND pm.user_id IS NULL AND (p.visible = \'public\' OR ? = 1)
        ORDER BY p.order_id DESC';
}

function profile_distance_sql(string $db, int $fromId): string
{
    return 'SELECT distance FROM `' . $db . '`.`from_' . $fromId . '` WHERE `to` = ? LIMIT 1';
}

function profile_wallet_sql(): string
{
    return 'SELECT COALESCE(SUM(osszeg), 0) AS balance FROM penztarca_actions WHERE user_id = ?';
}

function profile_alert_sql(): string
{
    return 'SELECT id FROM hibernated_return_alert WHERE hibernated_member_id = ? AND member_id = ? LIMIT 1';
}

function profile_seen_due_sql(): string
{
    return 'SELECT DATE_SUB(NOW(), INTERVAL 1 MINUTE) AS cutoff, last_seen_time
        FROM members_counters WHERE id = ? LIMIT 1';
}

function profile_seen_push_sql(): string
{
    return 'SELECT COUNT(id) AS c FROM event_log
        WHERE whom = ? AND what = \'megnez\' AND `when` >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)';
}

/**
 * Látható megtekintés-push. Élő előfizető (VIP és VIP+): a néző neve és adatlapja.
 * Aki nem előfizető: név nélkül, az előfizetés lapja.
 *
 * @return array{0: string, 1: string, 2: string}
 */
function profile_seen_push_copy(bool $vip, string $viewerName, int $viewerId): array
{
    if ($vip) {
        $name = trim($viewerName);
        if ($name === '') {
            $name = 'Valaki';
        }
        return array($name, 'Megnézte az adatlapodat.', '/adatlap/' . $viewerId . '/');
    }
    return array('Megnéztek', 'Valaki megnézett téged.', '/elofizetesem');
}

function profile_ps_sql(): string
{
    return 'SELECT t1, t2, t3, t4 FROM ps_test
        WHERE member_id = ? AND t1 <> \'\' AND t2 <> \'\' AND t3 <> \'\' AND t4 <> \'\'
        LIMIT 1';
}

/**
 * @param array<string, mixed> $row
 * @return list<string>
 */
function profile_type_list(array $rows): array
{
    $types = array();
    foreach ($rows as $row) {
        $types[] = profile_utf((string) ($row['contact_type'] ?? ''));
    }
    return $types;
}

function profile_has_type(array $types, string $type): bool
{
    return in_array($type, $types, true);
}

/**
 * @param array<string, mixed> $source
 * @return array<string, mixed>
 */
function profile_match_body(array $source, string $prefix): array
{
    $read = function (string $key) use ($source, $prefix): string {
        return profile_plain((string) ($source[$prefix . $key] ?? ''));
    };
    return array(
        'gender' => $read('gender'),
        'sexuality' => $read('sexuality'),
        'age' => (int) ($source[$prefix . 'age'] ?? 0),
        'height' => profile_measure($source[$prefix . 'height'] ?? 0),
        'build' => $read('build'),
        'children' => $read('children'),
        'children_want' => $read('children_want'),
        'hair_color' => $read('hair_color'),
        'eye_color' => $read('eye_color'),
        'job_type' => $read('job_type'),
        'humor' => $read('humor'),
        'school' => $read('school'),
        'smoking' => $read('smoking'),
        'drinking' => $read('drinking'),
        'marital_status' => $read('marital_status'),
    );
}

/**
 * @param array<string, mixed> $source
 * @return array<string, mixed>
 */
function profile_match_ideal_from(array $source, string $prefix): array
{
    $read = function (string $key) use ($source, $prefix): string {
        return profile_plain((string) ($source[$prefix . $key] ?? ''));
    };
    return array(
        'min_age' => (int) ($source[$prefix . 'min_age'] ?? 0),
        'max_age' => (int) ($source[$prefix . 'max_age'] ?? 0),
        'min_height' => (int) ($source[$prefix . 'min_height'] ?? 0),
        'max_height' => (int) ($source[$prefix . 'max_height'] ?? 0),
        'radius' => (int) ($source[$prefix . 'radius'] ?? 0),
        'children' => $read('children'),
        'children_want' => $read('children_want'),
        'school' => $read('school'),
        'smoking' => $read('smoking'),
        'drinking' => $read('drinking'),
        'marital_status' => $read('marital_status'),
        'build' => $read('build'),
        'hair_color' => $read('hair_color'),
        'eye_color' => $read('eye_color'),
        'job_type' => $read('job_type'),
        'humor' => $read('humor'),
    );
}

/**
 * @param array<string, mixed> $profile
 * @param array<string, mixed> $session
 * @return array{you_match_them: string, they_match_you: string}
 */
function profile_match_pair(array $profile, array $session, ?int $km): array
{
    $viewer = profile_match_body(array(
        'gender' => $session['m_gender'] ?? '',
        'sexuality' => $session['md_sexuality'] ?? '',
        'age' => $session['md_age'] ?? 0,
        'height' => $session['md_height'] ?? 0,
        'build' => $session['md_build'] ?? '',
        'children' => $session['md_children'] ?? '',
        'children_want' => $session['md_children_want'] ?? '',
        'hair_color' => $session['md_hair_color'] ?? '',
        'eye_color' => $session['md_eye_color'] ?? '',
        'job_type' => $session['md_job_type'] ?? '',
        'humor' => $session['md_humor'] ?? '',
        'school' => $session['md_school'] ?? '',
        'smoking' => $session['md_smoking'] ?? '',
        'drinking' => $session['md_drinking'] ?? '',
        'marital_status' => $session['md_marital_status'] ?? '',
    ), '');
    $viewerIdeal = profile_match_ideal_from(array(
        'min_age' => $session['md_min_age'] ?? 0,
        'max_age' => $session['md_max_age'] ?? 0,
        'min_height' => $session['md_s_min_height'] ?? 0,
        'max_height' => $session['md_s_max_height'] ?? 0,
        'radius' => $session['md_s_residence2'] ?? 0,
        'children' => $session['md_s_children'] ?? '',
        'children_want' => $session['md_s_children_want'] ?? '',
        'school' => $session['md_s_school'] ?? '',
        'smoking' => $session['md_s_smoking'] ?? '',
        'drinking' => $session['md_s_drinking'] ?? '',
        'marital_status' => $session['md_s_marital_status'] ?? '',
        'build' => $session['md_s_build'] ?? '',
        'hair_color' => $session['md_s_hair_color'] ?? '',
        'eye_color' => $session['md_s_eye_color'] ?? '',
        'job_type' => $session['md_s_job_type'] ?? '',
        'humor' => $session['md_s_humor'] ?? '',
    ), '');
    $partner = profile_match_body($profile, '');
    $partnerIdeal = profile_match_ideal_from($profile, 's_');
    return profile_match_directions($viewer, $viewerIdeal, $partner, $partnerIdeal, $km);
}

/**
 * @param array{member_id: int} $parsed
 */
function profile_deliver(int $viewerId, array $parsed): void
{
    $profileId = $parsed['member_id'];
    $member = profile_one('member', profile_member_sql(), 'i', array($profileId), false);
    $status = is_array($member) ? (string) $member['status'] : '';
    if (!is_array($member) || ($status !== 'active' && $status !== 'hibernated')) {
        profile_error('not_found', 404);
    }
    if ($status === 'hibernated') {
        $alert = profile_one('alert', profile_alert_sql(), 'ii', array($profileId, $viewerId), false);
        json_response(array(
            'success' => true,
            'blocked' => 'hibernated',
            'user_id' => $profileId,
            'alert_set' => $alert !== null,
        ));
    }

    $row = profile_try_one('data', profile_data_sql(), 'i', array($profileId), true);
    if (!is_array($row)) {
        $row = profile_one('data', profile_data_sql(), 'i', array($profileId), false);
    }
    $self = $viewerId === $profileId;
    $viewerContacts = profile_contact_types($viewerId, $profileId, false);
    $partnerContacts = profile_contact_types($profileId, $viewerId, true);
    $banned = profile_has_type($partnerContacts, 'tiltott');
    $diplomaMode = is_array($row) && (string) $row['diploma_mode'] === 'yes';
    $viewerDiploma = !empty($_SESSION['diplomas']);
    $visibility = is_array($row) ? (string) $row['visibility'] : '';
    $contacted = false;
    if (!$self && $visibility === 'contacted' && !$banned && (profile_system_bypass($viewerId) || $viewerDiploma || !$diplomaMode)) {
        $contacted = profile_count('contacted', profile_contacted_sql(), 'ii', array($profileId, $viewerId), true) > 0;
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
    if ($block === 'not_found') {
        profile_error('not_found', 404);
    }
    if ($block !== null) {
        profile_error($block, 403);
    }
    if (!is_array($row)) {
        profile_error('not_found', 404);
    }

    $now = date('Y-m-d H:i:s');
    $payload = profile_payload($viewerId, $row, $viewerContacts, $partnerContacts, $self, $now);
    profile_record_view($viewerId, $profileId);
    if (!$self) {
        ga4_track('view_profile', array('profile_id' => (string) $profileId), $viewerId);
    }
    json_response($payload);
}

/**
 * @return list<string>
 */
function profile_contact_types(int $ownerId, int $contactId, bool $ownerIsProfile): array
{
    $dbName = shard_safe_db_name((string) DB_CONTACTS_DBNAME);
    $table = shard_contacts_table($ownerId);
    if ($dbName === null || $table === null) {
        profile_fail('contacts shard');
    }
    $rows = profile_select(
        $ownerIsProfile ? 'partner contacts' : 'viewer contacts',
        profile_contacts_sql($dbName, $table),
        'ii',
        array($ownerId, $contactId),
        true
    );
    return profile_type_list($rows);
}

function profile_count(string $label, string $sql, string $types, array $params, bool $slave): int
{
    $row = profile_one($label, $sql, $types, $params, $slave);
    return is_array($row) ? (int) $row['c'] : 0;
}

/**
 * @param array<string, mixed> $row
 * @param list<string> $viewerContacts
 * @param list<string> $partnerContacts
 * @return array<string, mixed>
 */
function profile_payload(int $viewerId, array $row, array $viewerContacts, array $partnerContacts, bool $self, string $now): array
{
    $profileId = (int) $row['user_id'];
    $name = profile_utf((string) $row['name']);
    $genderWord = profile_utf((string) $row['gender']);
    $city = profile_utf((string) ($row['city_name'] ?? ''));
    $age = (int) ($row['age'] ?? 0);
    $residence = (int) $row['residence2'];
    $countyId = (int) ($row['county_id'] ?? 0);
    $countyName = profile_county_name($countyId, $residence);
    $session = isset($_SESSION['sess_member_all_data']) && is_array($_SESSION['sess_member_all_data'])
        ? $_SESSION['sess_member_all_data']
        : array();
    $viewerResidence = profile_viewer_residence((int) ($session['md_residence2'] ?? 0));
    $distance = null;
    if (profile_distance_allowed($countyName, $viewerResidence, $residence)) {
        $distance = profile_distance_km($viewerResidence, $residence);
    }
    $favoriteOf = profile_has_type($partnerContacts, 'kedvenc');
    $moderated = profile_try_one('moderator', profile_moderator_sql(), 'i', array($profileId), false) !== null;
    $hideText = profile_text_hidden($moderated, $self);
    $about = profile_about_text(profile_utf((string) $row['about_me']), $name, $age, $genderWord, $city, $hideText);
    $looking = $hideText ? PROFILE_MODERATED : profile_or_null(profile_utf((string) $row['s_about']));
    $mailDb = shard_safe_db_name((string) DB_MAIL_DBNAME);
    $mailTable = shard_mail_table($profileId);
    $unread = 0;
    if ($mailDb !== null && $mailTable !== null) {
        $unreadRow = profile_try_one('unread', profile_unread_sql($mailDb, $mailTable), 'ii', array($profileId, $profileId), false);
        $unread = is_array($unreadRow) ? (int) $unreadRow['c'] : 0;
    }
    $seen = $self || profile_count('seen', profile_event_sql('megnez'), 'ii', array($viewerId, $profileId), true) > 0;
    $seenBy = $self || profile_count('seen by', profile_event_sql('megnez'), 'ii', array($profileId, $viewerId), true) > 0;
    $mail = profile_mail_directions(
        profile_count('wrote', profile_event_sql('levelet_ir'), 'ii', array($viewerId, $profileId), true) > 0,
        profile_count('wrote me', profile_event_sql('levelet_ir'), 'ii', array($profileId, $viewerId), true) > 0
    );
    $photos = profile_photos($profileId, $favoriteOf);
    $matchKm = profile_match_km($distance, $viewerResidence, $residence, $countyName);
    $text = function (string $key) use ($row): string {
        return profile_utf((string) ($row[$key] ?? ''));
    };
    $matchProfile = array(
        'gender' => $genderWord,
        'sexuality' => $text('sexuality'),
        'age' => $age,
        'height' => (int) $row['height'],
        'build' => $text('build'),
        'children' => $text('children'),
        'children_want' => $text('children_want'),
        'hair_color' => $text('hair_color'),
        'eye_color' => $text('eye_color'),
        'job_type' => $text('job_type'),
        'humor' => $text('humor'),
        'school' => $text('school'),
        'smoking' => $text('smoking'),
        'drinking' => $text('drinking'),
        'marital_status' => $text('marital_status'),
        's_min_age' => (int) $row['min_age'],
        's_max_age' => (int) $row['max_age'],
        's_min_height' => (int) $row['s_min_height'],
        's_max_height' => (int) $row['s_max_height'],
        's_radius' => (int) $row['s_residence2'],
        's_children' => $text('s_children'),
        's_children_want' => $text('s_children_want'),
        's_school' => $text('s_school'),
        's_smoking' => $text('s_smoking'),
        's_drinking' => $text('s_drinking'),
        's_marital_status' => $text('s_marital_status'),
        's_build' => $text('s_build'),
        's_hair_color' => $text('s_hair_color'),
        's_eye_color' => $text('s_eye_color'),
        's_job_type' => $text('s_job_type'),
        's_humor' => $text('s_humor'),
    );
    $match = $self ? null : profile_match_pair($matchProfile, $session, $matchKm);
    $viewerGender = profile_plain((string) ($session['m_gender'] ?? ''));
    $viewerPs = personality_code(profile_plain((string) ($session['ps'] ?? '')));
    $partnerPs = profile_ps_code($profileId);
    $personality = personality_score(
        $viewerPs,
        $partnerPs,
        $viewerGender !== '' && $genderWord !== '' && $viewerGender !== $genderWord
    );
    $wallet = profile_try_one('wallet', profile_wallet_sql(), 'i', array($viewerId), false);
    $balance = is_array($wallet) ? (int) $wallet['balance'] : 0;

    return array(
        'success' => true,
        'vip_only_fields' => profile_vip_only_fields(),
        'sms_price' => (int) SMS_PRICE,
        'ivr_number' => IVR_NUMBER,
        'ivr_price' => (int) IVR_PRICE,
        'ivr_support_number' => IVR_SUPPORT_NUMBER,
        'wallet_balance' => $balance,
        'profile' => array(
            'user_id' => $profileId,
            'name' => $name,
            'age' => $age,
            'gender' => profile_api_gender($genderWord),
            'city' => profile_or_null($city),
            'county_id' => $countyId > 0 ? $countyId : null,
            'county_name' => $countyName,
            'distance_km' => $distance,
            'online' => profile_try_one('online', profile_online_sql(), 'i', array($profileId), false) !== null,
            'vip' => profile_subscribed((string) $row['subscription_time'], $now),
            'vip_plus' => (string) $row['pay_vipplus_mode'] === 'yes',
            'reg_time' => profile_datetime((string) $row['reg_time']),
            'last_login' => profile_datetime(isset($row['last_login_time']) ? (string) $row['last_login_time'] : null),
            'unread_messages' => $unread,
            'favorite' => profile_has_type($viewerContacts, 'kedvenc'),
            'favorite_of' => $favoriteOf,
            'blocked_by_me' => profile_has_type($viewerContacts, 'tiltott'),
            'uninteresting' => profile_has_type($viewerContacts, 'érdektelen'),
            'seen' => $seen,
            'seen_by' => $seenBy,
            'corresponded' => $mail['corresponded'],
            'wrote' => $mail['wrote'],
            'wrote_me' => $mail['wrote_me'],
            'about_me' => $about,
            'looking_for' => $looking,
            'about_moderated' => $moderated,
            'details' => profile_details($row),
            'ideal' => profile_ideal($row),
            'photos' => $photos,
            'match' => $match,
            'personality' => $personality,
            'has_mobile' => (string) $row['has_mobile'] === 'yes',
            'ivr' => (string) $row['ivr'] === 'yes',
        ),
    );
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function profile_details(array $row): array
{
    $birthday = profile_datetime((string) $row['birthday']);
    return array(
        'birthday' => $birthday === null ? null : substr($birthday, 0, 10),
        'height' => profile_positive((int) $row['height']),
        'build' => profile_or_null(profile_utf((string) $row['build'])),
        'marital_status' => profile_or_null(profile_utf((string) $row['marital_status'])),
        'children' => profile_or_null(profile_utf((string) $row['children'])),
        'children_want' => profile_or_null(profile_utf((string) $row['children_want'])),
        'hair_color' => profile_or_null(profile_utf((string) $row['hair_color'])),
        'eye_color' => profile_or_null(profile_utf((string) $row['eye_color'])),
        'school' => profile_or_null(profile_utf((string) $row['school'])),
        'job' => profile_or_null(profile_utf((string) $row['job'])),
        'job_type' => profile_or_null(profile_utf((string) $row['job_type'])),
        'humor' => profile_label_list((string) $row['humor']),
        'smoking' => profile_or_null(profile_utf((string) $row['smoking'])),
        'drinking' => profile_or_null(profile_utf((string) $row['drinking'])),
        'zodiac' => profile_or_null(profile_utf((string) $row['zodiac'])),
        'sexuality' => profile_or_null(profile_utf((string) $row['sexuality'])),
        'languages' => profile_label_list((string) $row['language']),
        'hobbies' => profile_hobby_names((string) $row['interests']),
        'favourite_book' => profile_or_null(profile_utf((string) $row['favourite_book'])),
        'favourite_food' => profile_or_null(profile_utf((string) $row['favourite_food'])),
        'favourite_drink' => profile_or_null(profile_utf((string) $row['favourite_drink'])),
        'favourite_film' => profile_or_null(profile_utf((string) $row['favourite_film'])),
        'favourite_music' => profile_or_null(profile_utf((string) $row['favourite_music'])),
        'favourite_hobby' => profile_or_null(profile_utf((string) $row['favourite_hobby'])),
        'favourite_actor' => profile_or_null(profile_utf((string) $row['favourite_actor'])),
        'favourite_picture' => profile_or_null(profile_utf((string) $row['favourite_picture'])),
        'favourite_place' => profile_or_null(profile_utf((string) $row['favourite_place'])),
        'favourite_season' => profile_or_null(profile_utf((string) $row['favourite_season'])),
    );
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function profile_ideal(array $row): array
{
    $residence = (int) $row['s_residence2'];
    return array(
        'min_age' => (int) $row['min_age'],
        'max_age' => (int) $row['max_age'],
        'residence_km' => $residence > 0 ? $residence : null,
        'height' => profile_span((int) $row['s_min_height'], (int) $row['s_max_height']),
        'build' => profile_label_list((string) $row['s_build']),
        'children' => profile_label_list((string) $row['s_children']),
        'children_want' => profile_label_list((string) $row['s_children_want']),
        'zodiac' => profile_label_list((string) $row['s_zodiac']),
        'hair_color' => profile_label_list((string) $row['s_hair_color']),
        'eye_color' => profile_label_list((string) $row['s_eye_color']),
        'marital_status' => profile_label_list((string) $row['s_marital_status']),
        'school' => profile_label_list((string) $row['s_school']),
        'job' => profile_label_list((string) $row['s_job']),
        'job_type' => profile_label_list((string) $row['s_job_type']),
        'humor' => profile_label_list((string) $row['s_humor']),
        'smoking' => profile_label_list((string) $row['s_smoking']),
        'drinking' => profile_label_list((string) $row['s_drinking']),
        'horoscope' => profile_label_list((string) $row['s_horoscope']),
    );
}

function profile_distance_km(int $fromId, int $toId): ?int
{
    $fromId = profile_viewer_residence($fromId);
    if ($fromId < 1 || $fromId >= 5000 || $toId < 1 || $toId >= 5000) {
        return null;
    }
    $dbName = shard_safe_db_name((string) DB_DISTANCES_DBNAME);
    if ($dbName === null) {
        return null;
    }
    $row = profile_try_one('distance', profile_distance_sql($dbName, $fromId), 'i', array($toId), false);
    if (!is_array($row)) {
        return null;
    }
    $km = (int) $row['distance'];
    return $km > 0 ? $km : null;
}

/**
 * @return list<array<string, mixed>>
 */
function profile_photos(int $profileId, bool $includePrivate): array
{
    $dbName = shard_safe_db_name((string) DB_PHOTOS_DBNAME);
    $table = shard_photos_table($profileId);
    $suffix = shard_photos_suffix($profileId);
    if ($dbName === null || $table === null || $suffix === null) {
        return array();
    }
    $rows = profile_select(
        'photos',
        profile_photos_sql($dbName, $table),
        'ii',
        array($profileId, $includePrivate ? 1 : 0),
        true
    );
    $photos = array();
    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $photos[] = array(
            'id' => $id,
            'visible' => (string) $row['visible'] === 'private' ? 'private' : 'public',
            'description' => profile_or_null(profile_utf((string) $row['description'])),
            'order_id' => (int) $row['order_id'],
            'thumb120' => photo_file_url($suffix, $id, 'thumb120'),
            'thumb250' => photo_file_url($suffix, $id, 'thumb250'),
            'thumb400' => photo_file_url($suffix, $id, 'thumb400'),
            'full' => photo_file_url($suffix, $id, ''),
        );
    }
    return $photos;
}

function profile_ps_code(int $profileId): ?string
{
    $row = profile_try_one('ps', profile_ps_sql(), 'i', array($profileId), false);
    if (!is_array($row)) {
        return null;
    }
    return personality_code($row['t1'] . $row['t2'] . $row['t3'] . $row['t4']);
}

function profile_record_view(int $viewerId, int $profileId): void
{
    if (!profile_should_record($viewerId, $profileId, null)) {
        return;
    }
    $now = date('Y-m-d H:i:s');
    $due = profile_one('seen due', profile_seen_due_sql(), 'i', array($profileId), false);
    if (is_array($due) && (string) $due['cutoff'] > (string) $due['last_seen_time']) {
        profile_exec(
            'seen update',
            'UPDATE members_counters SET last_seen_id = ?, last_seen_time = ?, seen_counter = seen_counter + 1 WHERE id = ?',
            'isi',
            array($viewerId, $now, $profileId)
        );
        profile_exec(
            'seen insert',
            'INSERT INTO event_log (`who`, `whom`, `what`, `when`) VALUES (?, ?, \'megnez\', ?)',
            'iis',
            array($viewerId, $profileId, $now)
        );
    }
    badge_push_seen($profileId, $viewerId);
}
