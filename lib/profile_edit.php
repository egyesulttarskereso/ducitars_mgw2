<?php
/**
 * Profilszerkesztés: olvasás és a három fül mentése, plusz az email-kérelem.
 * A választólisták a members_datas enum/set értékei. Az ő és ű a sémában
 * &#337; és &#369; literál, nem ISO bájt. A szabad szöveg to_db_charset.
 */

require_once __DIR__ . '/profile.php';

const PROFILE_EDIT_EMPTY = '- nincs kitöltve -';

/**
 * @return list<string>
 */
function profile_edit_languages_allowed(): array
{
    return array('német', 'angol', 'olasz', 'francia', 'spanyol', 'egyéb');
}

/**
 * @return list<string>
 */
function profile_edit_sexuality_allowed(): array
{
    return array('heteroszexuális', 'homoszexuális', 'biszexuális');
}

/**
 * @return list<int>
 */
function profile_edit_radii(): array
{
    return array(0, 10, 20, 30, 40, 50, 60, 70, 80, 90, 100, 150, 200, 250, 300, 600);
}

/**
 * @return list<int>
 */
function profile_edit_continents(): array
{
    return array(0, 5000, 5001, 5003, 5004, 5005, 5006, 5007);
}

function profile_edit_datas_table(string $status): ?string
{
    return match ($status) {
        'active', 'registered', 'gold' => 'members_datas',
        'hibernated' => 'members_datas_hibernated',
        default => null,
    };
}

function profile_edit_entities(string $utf8): string
{
    return str_replace(
        array('ő', 'Ő', 'ű', 'Ű', 'õ', 'Õ'),
        array('&#337;', '&#336;', '&#369;', '&#368;', '&#337;', '&#336;'),
        $utf8
    );
}

function profile_edit_show(string $stored): string
{
    return profile_utf($stored);
}

/**
 * A webes születésnap-küszöbök. A members_datas.zodiac a jel neve.
 */
function profile_edit_zodiac(int $month, int $day): string
{
    $index = match ($month) {
        1 => $day < 21 ? 1 : 2,
        2 => $day < 20 ? 2 : 3,
        3 => $day < 21 ? 3 : 4,
        4 => $day < 21 ? 4 : 5,
        5 => $day < 22 ? 5 : 6,
        6 => $day < 22 ? 6 : 7,
        7 => $day < 23 ? 7 : 8,
        8 => $day < 24 ? 8 : 9,
        9 => $day < 23 ? 9 : 10,
        10 => $day < 24 ? 10 : 11,
        11 => $day < 23 ? 11 : 12,
        12 => $day < 22 ? 12 : 1,
        default => 1,
    };
    $signs = array(
        1 => 'bak',
        2 => 'vízönt&#337;',
        3 => 'halak',
        4 => 'kos',
        5 => 'bika',
        6 => 'ikrek',
        7 => 'rák',
        8 => 'oroszlán',
        9 => 'sz&#369;z',
        10 => 'mérleg',
        11 => 'skorpió',
        12 => 'nyilas',
    );
    return to_db_charset($signs[$index]);
}

function profile_edit_password_ok(string $password): bool
{
    return preg_match('/^[0-9A-Za-z!@#$%]{4,20}$/', $password) === 1;
}

function profile_edit_favourite_spam(string $text): bool
{
    foreach (array('www', 'gmail', 'citromail', 'yahoo', 'freemail', 'mailbox', '.com', '@', 'kukac', '.hu') as $word) {
        if (stripos($text, $word) !== false) {
            return true;
        }
    }
    return false;
}

/**
 * @param list<string> $picked
 */
function profile_edit_languages(array $picked): ?string
{
    return profile_edit_set($picked, profile_edit_languages_allowed());
}

/**
 * A hobbi nevek a profile_hobbies() sorrendje. Tárolás 1–27.
 *
 * @param list<string> $picked
 */
function profile_edit_interests(array $picked): ?string
{
    $names = profile_hobbies();
    $have = array();
    foreach ($picked as $item) {
        if (!is_string($item)) {
            return null;
        }
        $index = array_search($item, $names, true);
        if ($index === false) {
            return null;
        }
        $have[(int) $index + 1] = true;
    }
    $stored = array();
    for ($i = 1; $i <= 27; $i++) {
        if (isset($have[$i])) {
            $stored[] = (string) $i;
        }
    }
    return implode(',', $stored);
}

/**
 * @param list<string> $picked
 * @param list<string> $allowedUtf8
 */
function profile_edit_set(array $picked, array $allowedUtf8): ?string
{
    $have = array();
    foreach ($picked as $item) {
        if (!is_string($item)) {
            return null;
        }
        $item = trim($item);
        if (!in_array($item, $allowedUtf8, true)) {
            return null;
        }
        $have[$item] = true;
    }
    $stored = array();
    foreach ($allowedUtf8 as $label) {
        if (isset($have[$label])) {
            $stored[] = to_db_charset(profile_edit_entities($label));
        }
    }
    return implode(',', $stored);
}

function profile_edit_choice(string $utf8, array $allowedUtf8): ?string
{
    $utf8 = trim($utf8);
    if (!in_array($utf8, $allowedUtf8, true)) {
        return null;
    }
    return to_db_charset(profile_edit_entities($utf8));
}

/**
 * @return list<string>
 */
function profile_edit_split(string $stored): array
{
    $stored = trim($stored);
    if ($stored === '') {
        return array();
    }
    $parts = array();
    foreach (explode(',', $stored) as $part) {
        $part = profile_edit_show(trim($part));
        if ($part !== '') {
            $parts[] = $part;
        }
    }
    return $parts;
}

function profile_edit_mod_type(string $current, string $flag): string
{
    $parts = $current === '' ? array() : explode(',', $current);
    if (!in_array($flag, $parts, true)) {
        $parts[] = $flag;
    }
    $kept = array();
    foreach (array('name', 'about', 's_about') as $name) {
        if (in_array($name, $parts, true)) {
            $kept[] = $name;
        }
    }
    return implode(',', $kept);
}

/**
 * @return array{error: string}|array{text: string}
 */
function profile_edit_plain(string $text, int $min, int $max): array
{
    $text = trim($text);
    $text = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $text = profile_edit_emojis($text);
    $iso = to_db_charset($text);
    $iso = str_replace(array('\\\\r', '\\\\n'), array("\r", "\n"), $iso);
    $collapsed = preg_replace('{( ?.)\1{4,}}', '$1$1$1', $iso);
    if (is_string($collapsed)) {
        $iso = $collapsed;
    }
    $length = strlen($iso);
    if ($min > 0 && ($iso === '' || $length < $min)) {
        return array('error' => 'Nem írtál magadról leírást');
    }
    if ($max > 0 && $length > $max) {
        return array('error' => 'A leírás legfeljebb 1000 karakter lehet');
    }
    return array('text' => $iso);
}

function profile_edit_emojis(string $text): string
{
    return latin2_emoji_runs($text, 'reg_emoji_to_entity');
}

/**
 * @return array{error: string}|array{city: int, district: string}
 */
function profile_edit_residence(string $continent, string $county, string $city): array
{
    if (preg_match('/^(0|[1-9][0-9]*)$/', $continent) !== 1) {
        return array('error' => 'Válassz lakóhelyet!');
    }
    $continentNum = (int) $continent;
    if (!in_array($continentNum, profile_edit_continents(), true)) {
        return array('error' => 'Válassz lakóhelyet!');
    }
    $countyNum = null;
    if ($county !== '') {
        if (preg_match('/^(0|[1-9][0-9]*)$/', $county) !== 1) {
            return array('error' => 'Válassz megyét!');
        }
        $countyNum = (int) $county;
    }
    $cityNum = null;
    if ($city !== '') {
        if (preg_match('/^-?(0|[1-9][0-9]*)$/', $city) !== 1) {
            return array('error' => 'Hibás település!');
        }
        $cityNum = (int) $city;
    }
    if ($continentNum === 5000 && $countyNum === 255) {
        $cityNum = 5000;
        $city = '5000';
    }
    $district = '';
    if ($cityNum !== null && $cityNum < 0) {
        $abs = abs($cityNum);
        if ($abs < 1 || $abs > 23) {
            return array('error' => 'Hibás kerület!');
        }
        $district = reg_integer_to_roman($abs);
        $cityNum = 501;
        $city = '501';
    }
    if ($continentNum === 0 && $countyNum === null) {
        return array('error' => 'Válassz megyét!');
    }
    if ($continentNum < 5000) {
        if ($countyNum === 5 && $cityNum === null) {
            return array('error' => 'Válassz kerületet!');
        }
        if ($cityNum === null) {
            return array('error' => 'Hibás település!');
        }
    } elseif ($continentNum === 5000 && $countyNum !== 5000) {
        if ($countyNum === null) {
            return array('error' => 'Válassz országot!');
        }
        if ($cityNum === null) {
            return array('error' => 'Válassz országrészt!');
        }
    }
    if ($continentNum === 5000 && $countyNum === 5000) {
        $cityNum = 5000;
    } elseif ($continentNum > 5000) {
        $cityNum = $continentNum;
        $district = '';
    }
    if ($cityNum === null || $cityNum < 0 || $cityNum > 65535) {
        return array('error' => 'Hibás település!');
    }
    $districts = array('', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII', 'XIII', 'XIV', 'XV', 'XVI', 'XVII', 'XVIII', 'XIX', 'XX', 'XXI', 'XXII', 'XXIII');
    if (!in_array($district, $districts, true)) {
        return array('error' => 'Hibás kerület!');
    }
    return array('city' => $cityNum, 'district' => $district);
}

/**
 * A tárolt residence2 és kerület vissza a reg_get_county / reg_get_city id-kra.
 *
 * @return array{continent: string, county: string, city: string}
 */
function profile_edit_place(int $residence, string $district, int $megye): array
{
    if ($residence >= 5001 && $residence <= 5007) {
        return array('continent' => (string) $residence, 'county' => '', 'city' => '');
    }
    if ($residence === 5000) {
        return array('continent' => '5000', 'county' => '5000', 'city' => '5000');
    }
    if ($residence > 5007) {
        return array(
            'continent' => '5000',
            'county' => $megye > 0 ? (string) $megye : '',
            'city' => (string) $residence,
        );
    }
    $city = $residence > 0 ? (string) $residence : '';
    if ($residence === 501 && $district !== '') {
        $number = profile_edit_roman_number($district);
        if ($number > 0) {
            $city = '-' . $number;
        }
    }
    return array(
        'continent' => '0',
        'county' => $megye > 0 ? (string) $megye : '',
        'city' => $city,
    );
}

function profile_edit_roman_number(string $roman): int
{
    for ($i = 1; $i <= 23; $i++) {
        if (reg_integer_to_roman($i) === $roman) {
            return $i;
        }
    }
    return 0;
}

function profile_edit_auth_code(int $userId, int $time, string $email): string
{
    return md5((string) $userId) . '-' . md5((string) $time) . '-' . md5($email);
}

function profile_edit_mail_inner(string $name, string $oldEmail, string $newEmail, string $code): string
{
    $url = SITE_URL . '/do_email_change_approve.tars?auth_code=' . rawurlencode($code);
    $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeOld = htmlspecialchars($oldEmail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeNew = htmlspecialchars($newEmail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return 'Kedves ' . $safeName . '!<br><br>'
        . 'Ahhoz, hogy társkereső profilod mostani email címét (' . $safeOld . ') megváltoztasd az alábbira: '
        . $safeNew . ', a következő linkre szükséges kattintanod:<br><br>'
        . '<a href="' . $safeUrl . '"><b>JÓVÁHAGYÁS</b></a><br><br>'
        . 'vagy másold be a böngésződ címsorába az alábbi URL-t: ' . $safeUrl . '<br><br>'
        . 'A jóváhagyó link mostantól számítva 1 órán keresztül érvényes. '
        . 'A sikeres jóváhagyás után legközelebb már az új email címmel (és a régi jelszóval) tudsz majd belépni.<br><br>'
        . 'Ha nem te kezdeményezted ezt az email cím váltást, kérjük ne kattints a jóváhagyó linkre '
        . 'és vedd fel a kapcsolatot ügyfélszolgálatunkkal az '
        . htmlspecialchars(INFO_MAIL_ADDRESS, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' címen.';
}

/**
 * @return list<string>
 */
function profile_edit_filled_choices(string $kind, bool $allowEmpty = false): array
{
    $empty = array(PROFILE_EDIT_EMPTY);
    $lists = array(
        'children' => array('nincsenek', 'velem élnek', 'részben velem élnek', 'nem velem élnek'),
        'children_want' => array('nem', 'igen', 'nem tudom'),
        'marital_status' => array('egyedülálló', 'elvált', 'válófélben', 'különélő', 'özvegy'),
        's_marital_status' => array('egyedülálló', 'elvált', 'külön él házastársától', 'házas', 'özvegy'),
        'build' => array('telt', 'mackós', 'átlagos', 'sportos'),
        'hair_color' => array('fekete', 'barna', 'világosbarna', 'szőke', 'vörös', 'egyéb'),
        'eye_color' => array('barna', 'fekete', 'zöld', 'kék', 'szürke', 'egyéb'),
        'school' => array('főiskola', 'egyetem', 'középiskola', 'egyéb'),
        'job_type' => array('teljes munkaidőben', 'részmunkaidőben', 'home office', 'visszavonult', 'munkanélküli', 'vállalkozó'),
        'job' => array(
            'pénzügy', 'adminisztráció', 'IT', 'kétkezi', 'pedagógia', 'média', 'menedzsment',
            'egészségügy', 'jog', 'gyártás', 'állami szféra', 'marketing', 'tudomány',
            'közlekedés', 'vendéglátás', 'vállalkozó', 'egyéb',
        ),
        'humor' => array('sziporkázó', 'szarkasztikus', 'bolondos', 'átlagos'),
        'smoking' => array('nem', 'igen', 'alkalmanként'),
        'drinking' => array('nem', 'igen', 'ritkán'),
        'horoscope' => array('nem hiszek a horoszkópokban', 'kicsit hiszek a horoszkópokban', 'nagyon hiszek a horoszkópokban'),
        'zodiac' => array('bak', 'vízöntő', 'halak', 'kos', 'bika', 'ikrek', 'rák', 'oroszlán', 'szűz', 'mérleg', 'skorpió', 'nyilas'),
    );
    $filled = $lists[$kind] ?? array();
    if ($allowEmpty && in_array($kind, array('smoking', 'drinking'), true)) {
        return array_merge($empty, $filled);
    }
    return $filled;
}

function profile_edit_yes(bool $on, string $yes = 'yes', string $no = 'no'): string
{
    return $on ? $yes : $no;
}

function profile_edit_body(): array
{
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '') {
        return array();
    }
    $json = json_decode($raw, true);
    if (!is_array($json)) {
        json_response(array('success' => false, 'error' => 'bad_request'), 400);
    }
    return $json;
}

function profile_edit_string(array $json, string $key): ?string
{
    if (!array_key_exists($key, $json) || !is_string($json[$key])) {
        return null;
    }
    return $json[$key];
}

function profile_edit_int(mixed $value): ?int
{
    if (is_int($value)) {
        return $value;
    }
    if (is_string($value) && preg_match('/^-?[0-9]+$/', $value) === 1) {
        return (int) $value;
    }
    return null;
}

/**
 * @return list<string>|null
 */
function profile_edit_string_list(mixed $value): ?array
{
    if (!is_array($value)) {
        return null;
    }
    $list = array();
    foreach ($value as $item) {
        if (!is_string($item)) {
            return null;
        }
        $list[] = $item;
    }
    return $list;
}

function profile_edit_fail(string $channel, string $message): never
{
    app_log($channel, $message);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * @param list<mixed> $params
 */
function profile_edit_exec(string $channel, string $sql, string $types, array $params): void
{
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        profile_edit_fail($channel, 'prepare fail errno=' . db()->errno);
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        profile_edit_fail($channel, 'execute fail errno=' . $errno);
    }
    $stmt->close();
}

/**
 * @param list<mixed> $params
 * @return array<string, mixed>|null
 */
function profile_edit_one(string $channel, string $sql, string $types, array $params): ?array
{
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        profile_edit_fail($channel, 'prepare fail errno=' . db()->errno);
    }
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        profile_edit_fail($channel, 'execute fail errno=' . $errno);
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!is_array($row)) {
        return null;
    }
    return $row;
}

function profile_edit_logs_table(string $channel): string
{
    $db = DB_LOGS_DBNAME;
    if (preg_match('/^[A-Za-z0-9_]+$/', $db) !== 1) {
        profile_edit_fail($channel, 'logs db name');
    }
    return '`' . $db . '`.`email_change_log`';
}

/**
 * @return array{table: string, row: array<string, mixed>}
 */
function profile_edit_fetch(string $channel, int $memberId): array
{
    $statusRow = profile_edit_one($channel, 'SELECT status, email, name, gender FROM members WHERE id = ? LIMIT 1', 'i', array($memberId));
    if ($statusRow === null) {
        json_response(array('success' => false, 'error' => 'A profil nem található'), 404);
    }
    $table = profile_edit_datas_table((string) $statusRow['status']);
    if ($table === null) {
        json_response(array('success' => false, 'error' => 'A profil nem szerkeszthető'), 403);
    }
    $sql = 'SELECT md.birthday, md.mobile_num, md.sexuality, md.residence2, md.residence_district,'
        . ' md.children, md.children_want, md.marital_status, md.height, md.build,'
        . ' md.hair_color, md.eye_color, md.school, md.job, md.job_type, md.humor, md.smoking, md.drinking,'
        . ' md.about_me, md.language, md.interests,'
        . ' md.favourite_book, md.favourite_food, md.favourite_drink, md.favourite_film, md.favourite_music,'
        . ' md.favourite_hobby, md.favourite_actor, md.favourite_picture, md.favourite_place, md.favourite_season,'
        . ' md.s_sexuality_female, md.s_sexuality_male, md.sexuality_female, md.sexuality_male,'
        . ' md.min_age, md.max_age, md.s_min_age, md.s_max_age, md.s_min_height, md.s_max_height,'
        . ' md.s_residence2, md.s_build, md.s_children, md.s_children_want, md.s_zodiac,'
        . ' md.s_hair_color, md.s_eye_color, md.s_marital_status,'
        . ' md.s_school, md.s_job, md.s_job_type, md.s_humor, md.s_smoking, md.s_drinking, md.s_horoscope,'
        . ' md.s_about, md.visibility, md.adverts, md.subscription_time,'
        . ' md.alert_mail, md.alert_newbie, md.alert_member_offer, md.alert_moderation, md.alert_favourite,'
        . ' md.alert_seen_me, md.alert_new_pic, md.alert_ask_photo, md.alert_mail_counter, md.alert_sunday,'
        . ' md.newsletter, md.edm, md.ivr, md.alert_sound,'
        . ' md.alert_push_mail, md.alert_push_favourite, md.alert_push_seen_me, md.alert_push_newsletter,'
        . ' c.megye AS city_megye'
        . ' FROM ' . $table . ' md'
        . ' LEFT JOIN city c ON c.id = md.residence2'
        . ' WHERE md.id = ? LIMIT 1';
    $row = profile_edit_one($channel, $sql, 'i', array($memberId));
    if ($row === null) {
        json_response(array('success' => false, 'error' => 'A profil nem található'), 404);
    }
    $row['email'] = $statusRow['email'];
    $row['name'] = $statusRow['name'];
    $row['gender'] = $statusRow['gender'];
    $row['status'] = $statusRow['status'];
    return array('table' => $table, 'row' => $row);
}

function profile_edit_pending(string $channel, int $memberId): bool
{
    $table = profile_edit_logs_table($channel);
    $row = profile_edit_one(
        $channel,
        'SELECT COUNT(id) AS cnt FROM ' . $table . ' WHERE userid = ? AND success = \'no\' AND log_date >= DATE_SUB(NOW(), INTERVAL 1 HOUR)',
        'i',
        array($memberId)
    );
    return $row !== null && (int) $row['cnt'] > 0;
}

function profile_edit_flag(string $stored, string $yes = 'yes'): bool
{
    return (string) $stored === $yes;
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function profile_edit_payload(array $row, bool $pending): array
{
    // A sor nyers latin2. A szöveg profile_edit_show-n megy át, az egyszer
    // vált charsetet és feloldja az entitást. Második from_db_charset tilos.
    $birthday = (string) ($row['birthday'] ?? '');
    $year = 0;
    $month = 0;
    $day = 0;
    if (preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $birthday, $match) === 1) {
        $year = (int) $match[1];
        $month = (int) $match[2];
        $day = (int) $match[3];
    }
    $mobile = (string) ($row['mobile_num'] ?? '');
    $prefix = '';
    $postfix = '';
    if (strlen($mobile) === 11 && in_array(substr($mobile, 0, 4), array('3620', '3630', '3631', '3650', '3670'), true)) {
        $prefix = substr($mobile, 0, 4);
        $postfix = substr($mobile, 4, 7);
    }
    $place = profile_edit_place(
        (int) ($row['residence2'] ?? 0),
        profile_edit_show((string) ($row['residence_district'] ?? '')),
        (int) ($row['city_megye'] ?? 0)
    );
    $show = static function (string $key) use ($row): string {
        return profile_edit_show((string) ($row[$key] ?? ''));
    };
    $vip = (string) ($row['subscription_time'] ?? '') >= date('Y-m-d H:i:s');
    return array(
        'success' => true,
        'myself' => array(
            'name' => $show('name'),
            'gender' => $show('gender'),
            'birth_year' => $year,
            'birth_month' => $month,
            'birth_day' => $day,
            'mobile_prefix' => $prefix,
            'mobile_postfix' => $postfix,
            'sexuality' => $show('sexuality'),
            'continent' => $place['continent'],
            'county' => $place['county'],
            'city' => $place['city'],
            'children' => $show('children'),
            'children_want' => $show('children_want'),
            'marital_status' => $show('marital_status'),
            'height' => (int) ($row['height'] ?? 0),
            'build' => $show('build'),
            'hair_color' => $show('hair_color'),
            'eye_color' => $show('eye_color'),
            'school' => $show('school'),
            'job' => $show('job'),
            'job_type' => $show('job_type'),
            'humor' => profile_edit_split((string) ($row['humor'] ?? '')),
            'smoking' => $show('smoking'),
            'drinking' => $show('drinking'),
            'languages' => profile_edit_split((string) ($row['language'] ?? '')),
            'interests' => profile_hobby_names((string) ($row['interests'] ?? '')),
            'favourites' => array(
                'book' => $show('favourite_book'),
                'food' => $show('favourite_food'),
                'drink' => $show('favourite_drink'),
                'film' => $show('favourite_film'),
                'music' => $show('favourite_music'),
                'hobby' => $show('favourite_hobby'),
                'actor' => $show('favourite_actor'),
                'picture' => $show('favourite_picture'),
                'place' => $show('favourite_place'),
                'season' => $show('favourite_season'),
            ),
            'about_me' => $show('about_me'),
        ),
        'ideal' => array(
            'seen_by' => array(
                'female' => profile_edit_split((string) ($row['s_sexuality_female'] ?? '')),
                'male' => profile_edit_split((string) ($row['s_sexuality_male'] ?? '')),
            ),
            'look_for' => array(
                'female' => profile_edit_split((string) ($row['sexuality_female'] ?? '')),
                'male' => profile_edit_split((string) ($row['sexuality_male'] ?? '')),
            ),
            'age_min' => (int) ($row['min_age'] ?? 0),
            'age_max' => (int) ($row['max_age'] ?? 0),
            'seen_age_min' => (int) ($row['s_min_age'] ?? 0),
            'seen_age_max' => (int) ($row['s_max_age'] ?? 0),
            'height_min' => (int) ($row['s_min_height'] ?? 0),
            'height_max' => (int) ($row['s_max_height'] ?? 0),
            'radius' => (int) ($row['s_residence2'] ?? 0),
            'build' => profile_edit_split((string) ($row['s_build'] ?? '')),
            'children' => profile_edit_split((string) ($row['s_children'] ?? '')),
            'children_want' => profile_edit_split((string) ($row['s_children_want'] ?? '')),
            'zodiac' => profile_edit_split((string) ($row['s_zodiac'] ?? '')),
            'hair_color' => profile_edit_split((string) ($row['s_hair_color'] ?? '')),
            'eye_color' => profile_edit_split((string) ($row['s_eye_color'] ?? '')),
            'marital_status' => profile_edit_split((string) ($row['s_marital_status'] ?? '')),
            'school' => profile_edit_split((string) ($row['s_school'] ?? '')),
            'job' => profile_edit_split((string) ($row['s_job'] ?? '')),
            'job_type' => profile_edit_split((string) ($row['s_job_type'] ?? '')),
            'humor' => profile_edit_split((string) ($row['s_humor'] ?? '')),
            'smoking' => profile_edit_split((string) ($row['s_smoking'] ?? '')),
            'drinking' => profile_edit_split((string) ($row['s_drinking'] ?? '')),
            'horoscope' => profile_edit_split((string) ($row['s_horoscope'] ?? '')),
            'about' => $show('s_about'),
        ),
        'settings' => array(
            'email' => $show('email'),
            'change_pending' => $pending,
            'vip' => $vip,
            'visibility' => (string) ($row['visibility'] ?? 'full'),
            'adverts' => (string) ($row['adverts'] ?? 'yes'),
            'alert_mail' => profile_edit_flag((string) ($row['alert_mail'] ?? '')),
            'alert_moderation' => profile_edit_flag((string) ($row['alert_moderation'] ?? ''), 'on'),
            'alert_favourite' => profile_edit_flag((string) ($row['alert_favourite'] ?? '')),
            'alert_newbie' => profile_edit_flag((string) ($row['alert_newbie'] ?? ''), '1'),
            'alert_member_offer' => profile_edit_flag((string) ($row['alert_member_offer'] ?? '')),
            'alert_seen_me' => profile_edit_flag((string) ($row['alert_seen_me'] ?? '')),
            'alert_new_pic' => profile_edit_flag((string) ($row['alert_new_pic'] ?? '')),
            'alert_mail_counter' => profile_edit_flag((string) ($row['alert_mail_counter'] ?? '')),
            'alert_ask_photo' => profile_edit_flag((string) ($row['alert_ask_photo'] ?? '')),
            'newsletter' => profile_edit_flag((string) ($row['newsletter'] ?? '')),
            'edm' => profile_edit_flag((string) ($row['edm'] ?? '')),
            'alert_sunday' => profile_edit_flag((string) ($row['alert_sunday'] ?? '')),
            'ivr' => profile_edit_flag((string) ($row['ivr'] ?? '')),
            'alert_sound' => profile_edit_flag((string) ($row['alert_sound'] ?? '')),
            'push_mail' => profile_edit_flag((string) ($row['alert_push_mail'] ?? '')),
            'push_favourite' => profile_edit_flag((string) ($row['alert_push_favourite'] ?? '')),
            'push_seen_me' => profile_edit_flag((string) ($row['alert_push_seen_me'] ?? '')),
            'push_newsletter' => profile_edit_flag((string) ($row['alert_push_newsletter'] ?? '')),
        ),
    );
}

function profile_edit_read(int $memberId): void
{
    $loaded = profile_edit_fetch('profile_edit', $memberId);
    $pending = profile_edit_pending('profile_edit', $memberId);
    json_response(profile_edit_payload($loaded['row'], $pending));
}

/**
 * @param array<string, mixed> $values
 */
function profile_edit_session(array $values): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    if (!isset($_SESSION['sess_member_all_data']) || !is_array($_SESSION['sess_member_all_data'])) {
        $_SESSION['sess_member_all_data'] = array();
    }
    foreach ($values as $key => $value) {
        $_SESSION['sess_member_all_data'][$key] = $value;
    }
}

function profile_edit_touch_place(int $cityId): void
{
    $row = profile_edit_one('profile_myself', 'SELECT megye, nev FROM city WHERE id = ? LIMIT 1', 'i', array($cityId));
    if ($row === null) {
        $_SESSION['sess_megye'] = null;
        $_SESSION['sess_varos'] = null;
        return;
    }
    $_SESSION['sess_megye'] = from_db_charset((string) $row['megye']);
    $_SESSION['sess_varos'] = from_db_charset((string) $row['nev']);
}

function profile_edit_moderate(string $channel, int $memberId, string $flag): void
{
    if (($_SESSION['sess_referrer'] ?? '') === 'vipurl') {
        return;
    }
    $row = profile_edit_one($channel, 'SELECT mod_type FROM moderator WHERE user_id = ? LIMIT 1', 'i', array($memberId));
    if ($row === null) {
        profile_edit_exec(
            $channel,
            'INSERT INTO moderator SET user_id = ?, mod_type = ?, modify_date = NOW()',
            'is',
            array($memberId, $flag)
        );
        return;
    }
    $next = profile_edit_mod_type((string) $row['mod_type'], $flag);
    profile_edit_exec(
        $channel,
        'UPDATE moderator SET mod_type = ?, modify_date = NOW() WHERE user_id = ?',
        'si',
        array($next, $memberId)
    );
}

function profile_edit_bad(string $error): never
{
    json_response(array('success' => false, 'error' => $error), 400);
}

/**
 * @return array<string, mixed>
 */
function profile_edit_parse_myself(array $json): array
{
    $name = profile_edit_string($json, 'name');
    if ($name === null) {
        profile_edit_bad('Üres vagy fenntartott név, válassz másikat!');
    }
    $name = str_replace(array('\\', '$'), '', trim($name));
    if ($name === '') {
        profile_edit_bad('Üres vagy fenntartott név, válassz másikat!');
    }
    $nameIso = to_db_charset(htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    if ($nameIso === '' || strlen($nameIso) > 50) {
        profile_edit_bad('Üres vagy fenntartott név, válassz másikat!');
    }
    $gender = profile_edit_string($json, 'gender');
    if ($gender !== 'férfi' && $gender !== 'nő') {
        profile_edit_bad('Hibás nem');
    }
    $year = profile_edit_int($json['birth_year'] ?? null);
    $month = profile_edit_int($json['birth_month'] ?? null);
    $day = profile_edit_int($json['birth_day'] ?? null);
    if ($year === null || $month === null || $day === null) {
        profile_edit_bad('Helytelen születési dátum');
    }
    $age = reg_age_years((string) $year, (string) $month, (string) $day);
    if ($age === null || $age < 18) {
        profile_edit_bad('Helytelen születési dátum');
    }
    $prefix = profile_edit_string($json, 'mobile_prefix');
    $postfix = profile_edit_string($json, 'mobile_postfix');
    if ($prefix === null || $postfix === null) {
        profile_edit_bad('Helytelen mobilszám!');
    }
    $prefix = trim($prefix);
    $postfix = trim($postfix);
    $mobile = '';
    if ($postfix !== '') {
        $prefixes = array('3620', '3630', '3631', '3650', '3670');
        if (!in_array($prefix, $prefixes, true) || preg_match('/^[0-9]{7}$/', $postfix) !== 1) {
            profile_edit_bad('Helytelen mobilszám!');
        }
        $mobile = $prefix . $postfix;
    }
    $sexualityRaw = profile_edit_string($json, 'sexuality');
    $sexuality = $sexualityRaw === null ? null : profile_edit_choice($sexualityRaw, profile_edit_sexuality_allowed());
    if ($sexuality === null) {
        profile_edit_bad('Nincs kitöltve a szexuális beállítottságod');
    }
    $continent = $json['continent'] ?? null;
    $county = $json['county'] ?? '';
    $city = $json['city'] ?? '';
    if (is_int($continent)) {
        $continent = (string) $continent;
    }
    if (is_int($county)) {
        $county = (string) $county;
    }
    if (is_int($city)) {
        $city = (string) $city;
    }
    if (!is_string($continent) || !is_string($county) || !is_string($city)) {
        profile_edit_bad('Válassz lakóhelyet!');
    }
    $place = profile_edit_residence($continent, $county, $city);
    if (isset($place['error'])) {
        profile_edit_bad($place['error']);
    }
    $choices = array();
    $labels = array(
        'children' => 'Nincs kitöltve a gyermekeid mező',
        'children_want' => 'Nincs kitöltve, hogy szeretnél-e gyermeket',
        'marital_status' => 'Nincs kitöltve a családi állapotod',
        'build' => 'Nincs kitöltve a testalkatod',
        'hair_color' => 'Nincs kitöltve a hajszíned',
        'eye_color' => 'Nincs kitöltve a szemed színe',
        'school' => 'Nincs kitöltve az iskola végzettséged',
        'job' => 'Nincs kitöltve a munkád',
        'job_type' => 'Nincs kitöltve a munkavégzés formája',
        'smoking' => 'Nincs kitöltve a dohányzás',
        'drinking' => 'Nincs kitöltve az alkohol',
    );
    foreach ($labels as $key => $message) {
        $raw = profile_edit_string($json, $key);
        if ($raw === null) {
            profile_edit_bad($message);
        }
        $allowEmpty = in_array($key, array('smoking', 'drinking'), true);
        $stored = profile_edit_choice($raw, profile_edit_filled_choices($key, $allowEmpty));
        if ($stored === null || ($stored === PROFILE_EDIT_EMPTY && !in_array($key, array('smoking', 'drinking'), true))) {
            profile_edit_bad($message);
        }
        $choices[$key] = $stored;
    }
    $humorIn = profile_edit_string_list($json['humor'] ?? null);
    $humor = $humorIn === null ? null : profile_edit_set($humorIn, profile_edit_filled_choices('humor'));
    if ($humor === null) {
        profile_edit_bad('Nincs kitöltve a humorod');
    }
    $choices['humor'] = $humor;
    $height = profile_edit_int($json['height'] ?? null);
    if ($height === null || $height < 100 || $height > 250) {
        profile_edit_bad('Nincs kitöltve a magasságod');
    }
    $languages = profile_edit_string_list($json['languages'] ?? null);
    $language = $languages === null ? null : profile_edit_languages($languages);
    if ($language === null) {
        profile_edit_bad('Hibás nyelvtudás');
    }
    $interestsIn = profile_edit_string_list($json['interests'] ?? null);
    $interests = $interestsIn === null ? null : profile_edit_interests($interestsIn);
    if ($interests === null) {
        profile_edit_bad('Hibás hobbi');
    }
    $favouritesIn = $json['favourites'] ?? null;
    if (!is_array($favouritesIn)) {
        profile_edit_bad('Hibás kedvencek');
    }
    $favouriteKeys = array('book', 'food', 'drink', 'film', 'music', 'hobby', 'actor', 'picture', 'place', 'season');
    $favourites = array();
    foreach ($favouriteKeys as $key) {
        if (!isset($favouritesIn[$key]) || !is_string($favouritesIn[$key])) {
            profile_edit_bad('Hibás kedvencek');
        }
        if (profile_edit_favourite_spam($favouritesIn[$key])) {
            profile_edit_bad('Hibás kedvencek');
        }
        $plain = profile_edit_plain($favouritesIn[$key], 0, 255);
        if (isset($plain['error'])) {
            profile_edit_bad('Hibás kedvencek');
        }
        $favourites[$key] = $plain['text'];
    }
    $aboutRaw = profile_edit_string($json, 'about_me');
    if ($aboutRaw === null) {
        profile_edit_bad('Nem írtál magadról leírást');
    }
    $about = profile_edit_plain($aboutRaw, 100, 1000);
    if (isset($about['error'])) {
        profile_edit_bad($about['error']);
    }
    return array(
        'name' => $nameIso,
        'gender' => to_db_charset($gender),
        'birthday' => sprintf('%04d-%02d-%02d', $year, $month, $day),
        'zodiac' => profile_edit_zodiac($month, $day),
        'mobile' => $mobile,
        'sexuality' => $sexuality,
        'city' => $place['city'],
        'district' => $place['district'],
        'choices' => $choices,
        'height' => $height,
        'language' => $language,
        'interests' => $interests,
        'favourites' => $favourites,
        'about' => $about['text'],
    );
}

function profile_edit_mobile_taken(int $memberId, string $mobile): bool
{
    foreach (array('members_datas', 'members_datas_hibernated') as $table) {
        $row = profile_edit_one(
            'profile_myself',
            'SELECT m.id FROM members m INNER JOIN ' . $table . ' md ON md.id = m.id'
            . ' WHERE md.mobile_num = ? AND m.status <> \'deleted\' AND m.id <> ? LIMIT 1',
            'si',
            array($mobile, $memberId)
        );
        if ($row !== null) {
            return true;
        }
    }
    return false;
}

function profile_edit_save_myself(int $memberId, array $json): void
{
    $parsed = profile_edit_parse_myself($json);
    if ($parsed['mobile'] !== '' && profile_edit_mobile_taken($memberId, $parsed['mobile'])) {
        profile_edit_bad('Már van ilyen mobilszám az adatbázisban!');
    }
    $loaded = profile_edit_fetch('profile_myself', $memberId);
    $table = $loaded['table'];
    $row = $loaded['row'];
    $choices = $parsed['choices'];
    profile_edit_exec(
        'profile_myself',
        'UPDATE ' . $table . ' SET birthday = ?, zodiac = ?, mobile_num = ?, sexuality = ?, residence2 = ?,'
        . ' residence_district = ?, children = ?, children_want = ?, marital_status = ?, height = ?,'
        . ' build = ?, hair_color = ?, eye_color = ?, school = ?, job = ?, job_type = ?, humor = ?, smoking = ?,'
        . ' drinking = ?, about_me = ?, language = ?, interests = ?,'
        . ' favourite_book = ?, favourite_food = ?, favourite_drink = ?, favourite_film = ?, favourite_music = ?,'
        . ' favourite_hobby = ?, favourite_actor = ?, favourite_picture = ?, favourite_place = ?, favourite_season = ?'
        . ' WHERE id = ?',
        'ssssissssi' . str_repeat('s', 22) . 'i',
        array(
            $parsed['birthday'], $parsed['zodiac'], $parsed['mobile'], $parsed['sexuality'], $parsed['city'],
            $parsed['district'], $choices['children'], $choices['children_want'], $choices['marital_status'],
            $parsed['height'], $choices['build'], $choices['hair_color'],
            $choices['eye_color'], $choices['school'], $choices['job'], $choices['job_type'], $choices['humor'],
            $choices['smoking'], $choices['drinking'], $parsed['about'], $parsed['language'],
            $parsed['interests'], $parsed['favourites']['book'], $parsed['favourites']['food'],
            $parsed['favourites']['drink'], $parsed['favourites']['film'], $parsed['favourites']['music'],
            $parsed['favourites']['hobby'], $parsed['favourites']['actor'], $parsed['favourites']['picture'],
            $parsed['favourites']['place'], $parsed['favourites']['season'], $memberId,
        )
    );
    profile_edit_exec(
        'profile_myself',
        'UPDATE members SET name = ?, gender = ? WHERE id = ?',
        'ssi',
        array($parsed['name'], $parsed['gender'], $memberId)
    );
    if ((string) $row['about_me'] !== $parsed['about']) {
        profile_edit_moderate('profile_myself', $memberId, 'about');
    }
    if ((string) $row['name'] !== $parsed['name']) {
        profile_edit_moderate('profile_myself', $memberId, 'name');
    }
    $schools = array('f&#337;iskola', 'egyetem');
    $_SESSION['diplomas'] = in_array($choices['school'], $schools, true);
    profile_edit_touch_place($parsed['city']);
    if (function_exists('ga4_profile_complete')) {
        ga4_profile_complete($memberId);
    }
    profile_edit_session(array(
        'm_name' => from_db_charset($parsed['name']),
        'm_gender' => from_db_charset($parsed['gender']),
        'md_birthday' => $parsed['birthday'],
        'md_zodiac' => from_db_charset($parsed['zodiac']),
        'md_mobile_num' => $parsed['mobile'],
        'md_sexuality' => from_db_charset($parsed['sexuality']),
        'md_residence2' => $parsed['city'],
        'md_residence_district' => $parsed['district'],
        'md_children' => from_db_charset($choices['children']),
        'md_children_want' => from_db_charset($choices['children_want']),
        'md_marital_status' => from_db_charset($choices['marital_status']),
        'md_height' => $parsed['height'],
        'md_build' => from_db_charset($choices['build']),
        'md_hair_color' => from_db_charset($choices['hair_color']),
        'md_eye_color' => from_db_charset($choices['eye_color']),
        'md_school' => from_db_charset($choices['school']),
        'md_job' => from_db_charset($choices['job']),
        'md_job_type' => from_db_charset($choices['job_type']),
        'md_humor' => from_db_charset($choices['humor']),
        'md_smoking' => from_db_charset($choices['smoking']),
        'md_drinking' => from_db_charset($choices['drinking']),
        'md_about_me' => from_db_charset($parsed['about']),
        'md_language' => from_db_charset($parsed['language']),
        'md_interests' => $parsed['interests'],
        'md_favourite_book' => from_db_charset($parsed['favourites']['book']),
        'md_favourite_food' => from_db_charset($parsed['favourites']['food']),
        'md_favourite_drink' => from_db_charset($parsed['favourites']['drink']),
        'md_favourite_film' => from_db_charset($parsed['favourites']['film']),
        'md_favourite_music' => from_db_charset($parsed['favourites']['music']),
        'md_favourite_hobby' => from_db_charset($parsed['favourites']['hobby']),
        'md_favourite_actor' => from_db_charset($parsed['favourites']['actor']),
        'md_favourite_picture' => from_db_charset($parsed['favourites']['picture']),
        'md_favourite_place' => from_db_charset($parsed['favourites']['place']),
        'md_favourite_season' => from_db_charset($parsed['favourites']['season']),
    ));
    json_response(array('success' => true));
}

function profile_edit_span(int $min, int $max): array
{
    if ($max < $min) {
        return array($max, $min);
    }
    return array($min, $max);
}

function profile_edit_measure(mixed $value, int $low, int $high): ?int
{
    $number = profile_edit_int($value);
    if ($number === null) {
        return null;
    }
    if ($number === 0 || ($number >= $low && $number <= $high)) {
        return $number;
    }
    return null;
}

/**
 * @return array<string, mixed>
 */
function profile_edit_parse_ideal(array $json): array
{
    $groups = array();
    foreach (array('seen_by' => 's_', 'look_for' => '') as $key => $prefix) {
        $group = $json[$key] ?? null;
        if (!is_array($group)) {
            profile_edit_bad('Hibás láthatóság');
        }
        foreach (array('female', 'male') as $side) {
            $list = profile_edit_string_list($group[$side] ?? null);
            $stored = $list === null ? null : profile_edit_set($list, profile_edit_sexuality_allowed());
            if ($stored === null) {
                profile_edit_bad('Hibás láthatóság');
            }
            $groups[$prefix . $side] = $stored;
        }
    }
    $ageMin = profile_edit_int($json['age_min'] ?? null);
    $ageMax = profile_edit_int($json['age_max'] ?? null);
    $seenMin = profile_edit_int($json['seen_age_min'] ?? null);
    $seenMax = profile_edit_int($json['seen_age_max'] ?? null);
    foreach (array($ageMin, $ageMax, $seenMin, $seenMax) as $age) {
        if ($age === null || $age < 18 || $age > 99) {
            profile_edit_bad('Hibás életkor');
        }
    }
    list($ageMin, $ageMax) = profile_edit_span($ageMin, $ageMax);
    list($seenMin, $seenMax) = profile_edit_span($seenMin, $seenMax);
    $heightMin = profile_edit_measure($json['height_min'] ?? null, 100, 250);
    $heightMax = profile_edit_measure($json['height_max'] ?? null, 100, 250);
    if ($heightMin === null || $heightMax === null) {
        profile_edit_bad('Hibás magasság');
    }
    list($heightMin, $heightMax) = profile_edit_span($heightMin, $heightMax);
    $lists = array();
    $listKeys = array(
        'build', 'children', 'children_want', 'zodiac', 'hair_color', 'eye_color',
        'marital_status', 'school', 'job', 'job_type', 'humor', 'smoking', 'drinking', 'horoscope',
    );
    foreach ($listKeys as $key) {
        $picked = profile_edit_string_list($json[$key] ?? null);
        $choiceKind = $key === 'marital_status' ? 's_marital_status' : $key;
        $stored = $picked === null ? null : profile_edit_set($picked, profile_edit_filled_choices($choiceKind));
        if ($stored === null) {
            profile_edit_bad('Hibás ' . $key);
        }
        $lists[$key] = $stored;
    }
    $aboutRaw = profile_edit_string($json, 'about');
    if ($aboutRaw === null) {
        profile_edit_bad('Hibás leírás');
    }
    $about = profile_edit_plain($aboutRaw, 0, 1000);
    if (isset($about['error'])) {
        profile_edit_bad($about['error'] === 'Nem írtál magadról leírást' ? 'Hibás leírás' : $about['error']);
    }
    $optional = array();
    if (array_key_exists('radius', $json)) {
        $radius = profile_edit_int($json['radius']);
        if ($radius === null || !in_array($radius, profile_edit_radii(), true)) {
            profile_edit_bad('Hibás lakóhely');
        }
        $optional['radius'] = $radius;
    }
    return array(
        'groups' => $groups,
        'age_min' => $ageMin,
        'age_max' => $ageMax,
        'seen_age_min' => $seenMin,
        'seen_age_max' => $seenMax,
        'height_min' => $heightMin,
        'height_max' => $heightMax,
        'lists' => $lists,
        'about' => $about['text'],
        'optional' => $optional,
    );
}

function profile_edit_save_ideal(int $memberId, array $json): void
{
    $parsed = profile_edit_parse_ideal($json);
    $loaded = profile_edit_fetch('profile_ideal', $memberId);
    $table = $loaded['table'];
    $sets = 's_sexuality_female = ?, s_sexuality_male = ?, sexuality_female = ?, sexuality_male = ?,'
        . ' min_age = ?, max_age = ?, s_min_age = ?, s_max_age = ?, s_min_height = ?, s_max_height = ?,'
        . ' s_build = ?, s_children = ?, s_children_want = ?, s_zodiac = ?, s_hair_color = ?, s_eye_color = ?,'
        . ' s_marital_status = ?, s_school = ?, s_job = ?, s_job_type = ?, s_humor = ?, s_smoking = ?, s_drinking = ?,'
        . ' s_horoscope = ?, s_about = ?';
    $types = 'ssss' . 'iiiiii' . str_repeat('s', 15);
    $groups = $parsed['groups'];
    $lists = $parsed['lists'];
    $params = array(
        $groups['s_female'], $groups['s_male'], $groups['female'], $groups['male'],
        $parsed['age_min'], $parsed['age_max'], $parsed['seen_age_min'], $parsed['seen_age_max'],
        $parsed['height_min'], $parsed['height_max'],
        $lists['build'], $lists['children'], $lists['children_want'], $lists['zodiac'], $lists['hair_color'],
        $lists['eye_color'], $lists['marital_status'], $lists['school'], $lists['job'], $lists['job_type'],
        $lists['humor'], $lists['smoking'], $lists['drinking'], $lists['horoscope'],
        $parsed['about'],
    );
    if (isset($parsed['optional']['radius'])) {
        $sets .= ', s_residence2 = ?';
        $types .= 'i';
        $params[] = $parsed['optional']['radius'];
    }
    $types .= 'i';
    $params[] = $memberId;
    profile_edit_exec('profile_ideal', 'UPDATE ' . $table . ' SET ' . $sets . ' WHERE id = ?', $types, $params);
    if ((string) $loaded['row']['s_about'] !== $parsed['about']) {
        profile_edit_moderate('profile_ideal', $memberId, 's_about');
    }
    $shown = static function (string $stored): string {
        return from_db_charset($stored);
    };
    $session = array(
        'md_s_sexuality_female' => $shown($groups['s_female']),
        'md_s_sexuality_male' => $shown($groups['s_male']),
        'md_sexuality_female' => $shown($groups['female']),
        'md_sexuality_male' => $shown($groups['male']),
        'md_min_age' => $parsed['age_min'],
        'md_max_age' => $parsed['age_max'],
        'md_s_min_age' => $parsed['seen_age_min'],
        'md_s_max_age' => $parsed['seen_age_max'],
        'md_s_min_height' => $parsed['height_min'],
        'md_s_max_height' => $parsed['height_max'],
        'md_s_build' => $shown($lists['build']),
        'md_s_children' => $shown($lists['children']),
        'md_s_children_want' => $shown($lists['children_want']),
        'md_s_zodiac' => $shown($lists['zodiac']),
        'md_s_hair_color' => $shown($lists['hair_color']),
        'md_s_eye_color' => $shown($lists['eye_color']),
        'md_s_marital_status' => $shown($lists['marital_status']),
        'md_s_school' => $shown($lists['school']),
        'md_s_job' => $shown($lists['job']),
        'md_s_job_type' => $shown($lists['job_type']),
        'md_s_humor' => $shown($lists['humor']),
        'md_s_smoking' => $shown($lists['smoking']),
        'md_s_drinking' => $shown($lists['drinking']),
        'md_s_horoscope' => $shown($lists['horoscope']),
        'md_s_about' => from_db_charset($parsed['about']),
    );
    if (isset($parsed['optional']['radius'])) {
        $session['md_s_residence2'] = $parsed['optional']['radius'];
    }
    profile_edit_session($session);
    json_response(array('success' => true));
}

/**
 * @return array<string, string>
 */
function profile_edit_setting_flags(): array
{
    return array(
        'alert_mail' => 'yes',
        'alert_favourite' => 'yes',
        'alert_member_offer' => 'yes',
        'alert_seen_me' => 'yes',
        'alert_new_pic' => 'yes',
        'alert_ask_photo' => 'yes',
        'alert_mail_counter' => 'yes',
        'alert_sunday' => 'yes',
        'newsletter' => 'yes',
        'edm' => 'yes',
        'ivr' => 'yes',
        'alert_sound' => 'yes',
    );
}

/**
 * @return array<string, mixed>
 */
function profile_edit_parse_settings(array $json): array
{
    $flags = array();
    foreach (profile_edit_setting_flags() as $key => $yes) {
        if (!array_key_exists($key, $json) || !is_bool($json[$key])) {
            profile_edit_bad('Hibás kapcsoló');
        }
        $flags[$key] = profile_edit_yes($json[$key], $yes, 'no');
    }
    if (!array_key_exists('alert_moderation', $json) || !is_bool($json['alert_moderation'])) {
        profile_edit_bad('Hibás kapcsoló');
    }
    $flags['alert_moderation'] = profile_edit_yes($json['alert_moderation'], 'on', 'off');
    if (!array_key_exists('alert_newbie', $json) || !is_bool($json['alert_newbie'])) {
        profile_edit_bad('Hibás kapcsoló');
    }
    $flags['alert_newbie'] = profile_edit_yes($json['alert_newbie'], '1', 'no');
    $password = '';
    if (array_key_exists('password', $json) || array_key_exists('password_confirm', $json)) {
        $one = $json['password'] ?? '';
        $two = $json['password_confirm'] ?? '';
        if (!is_string($one) || !is_string($two)) {
            profile_edit_bad('Hibás jelszó. Legalább 4, legfeljebb 20 karakteres legyen, és ékezet nélküli betűket, számokat és !@#$% karaktereket használhatsz.');
        }
        if ($one !== '' || $two !== '') {
            if ($one !== $two) {
                profile_edit_bad('A két jelszó nem egyezik.');
            }
            if (!profile_edit_password_ok($one)) {
                profile_edit_bad('Hibás jelszó. Legalább 4, legfeljebb 20 karakteres legyen, és ékezet nélküli betűket, számokat és !@#$% karaktereket használhatsz.');
            }
            $password = $one;
        }
    }
    $visibility = null;
    if (array_key_exists('visibility', $json)) {
        $visibility = profile_edit_string($json, 'visibility');
        $allowed = array('full', 'no_photo', 'no_about', 'no_photo_about', 'no', 'contacted');
        if ($visibility === null || !in_array($visibility, $allowed, true)) {
            profile_edit_bad('Hibás láthatóság');
        }
    }
    $adverts = null;
    if (array_key_exists('adverts', $json)) {
        $adverts = profile_edit_string($json, 'adverts');
        if ($adverts !== 'yes' && $adverts !== 'no') {
            profile_edit_bad('Hibás reklámbeállítás');
        }
    }
    $push = array();
    foreach (array('push_mail', 'push_favourite', 'push_seen_me', 'push_newsletter') as $key) {
        if (!array_key_exists($key, $json)) {
            continue;
        }
        if (!is_bool($json[$key])) {
            profile_edit_bad('Hibás kapcsoló');
        }
        $push[$key] = profile_edit_yes($json[$key]);
    }
    return array(
        'flags' => $flags,
        'password' => $password,
        'visibility' => $visibility,
        'adverts' => $adverts,
        'push' => $push,
    );
}

function profile_edit_save_settings(int $memberId, array $json): void
{
    $parsed = profile_edit_parse_settings($json);
    $loaded = profile_edit_fetch('profile_settings', $memberId);
    $table = $loaded['table'];
    $vip = (string) $loaded['row']['subscription_time'] >= date('Y-m-d H:i:s');
    $columns = array(
        'alert_mail', 'alert_newbie', 'alert_member_offer', 'alert_moderation', 'alert_favourite',
        'alert_ask_photo', 'alert_seen_me', 'alert_new_pic', 'newsletter', 'edm', 'ivr',
        'alert_sound', 'alert_mail_counter', 'alert_sunday',
    );
    $sets = array();
    $types = '';
    $params = array();
    foreach ($columns as $column) {
        $sets[] = $column . ' = ?';
        $types .= 's';
        $params[] = $parsed['flags'][$column];
    }
    if ($vip && $parsed['visibility'] !== null) {
        $sets[] = 'visibility = ?';
        $types .= 's';
        $params[] = $parsed['visibility'];
    }
    if ($vip && $parsed['adverts'] !== null) {
        $sets[] = 'adverts = ?';
        $types .= 's';
        $params[] = $parsed['adverts'];
    }
    $pushColumns = array(
        'push_mail' => 'alert_push_mail',
        'push_favourite' => 'alert_push_favourite',
        'push_seen_me' => 'alert_push_seen_me',
        'push_newsletter' => 'alert_push_newsletter',
    );
    foreach ($pushColumns as $key => $column) {
        if (!isset($parsed['push'][$key])) {
            continue;
        }
        $sets[] = $column . ' = ?';
        $types .= 's';
        $params[] = $parsed['push'][$key];
    }
    $passwordHex = null;
    if ($parsed['password'] !== '') {
        $passwordHex = legacy_aes_encrypt_hex($parsed['password']);
        if ($passwordHex === null || $passwordHex === '') {
            profile_edit_fail('profile_settings', 'password encrypt empty');
        }
        $sets[] = 'password_enc = ?';
        $types .= 's';
        $params[] = $passwordHex;
    }
    $types .= 'i';
    $params[] = $memberId;
    profile_edit_exec('profile_settings', 'UPDATE ' . $table . ' SET ' . implode(', ', $sets) . ' WHERE id = ?', $types, $params);
    $session = array(
        'md_alert_mail' => $parsed['flags']['alert_mail'],
        'md_alert_newbie' => $parsed['flags']['alert_newbie'],
        'md_alert_member_offer' => $parsed['flags']['alert_member_offer'],
        'md_alert_moderation' => $parsed['flags']['alert_moderation'],
        'md_alert_favourite' => $parsed['flags']['alert_favourite'],
        'md_alert_seen_me' => $parsed['flags']['alert_seen_me'],
        'md_alert_ask_photo' => $parsed['flags']['alert_ask_photo'],
        'md_alert_new_pic' => $parsed['flags']['alert_new_pic'],
        'md_alert_mail_counter' => $parsed['flags']['alert_mail_counter'],
        'md_alert_sunday' => $parsed['flags']['alert_sunday'],
        'md_newsletter' => $parsed['flags']['newsletter'],
        'md_edm' => $parsed['flags']['edm'],
        'md_ivr' => $parsed['flags']['ivr'],
        'md_alert_sound' => $parsed['flags']['alert_sound'],
    );
    if ($vip && $parsed['visibility'] !== null) {
        $session['md_visibility'] = $parsed['visibility'];
    }
    if ($vip && $parsed['adverts'] !== null) {
        $session['md_adverts'] = $parsed['adverts'];
    }
    if ($passwordHex !== null) {
        $session['md_password'] = $passwordHex;
    }
    profile_edit_session($session);
    json_response(array('success' => true));
}

function profile_edit_client_ip(): string
{
    $raw = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
    $ip = filter_var($raw, FILTER_VALIDATE_IP);
    return $ip === false ? '' : $ip;
}

function profile_edit_save_email(int $memberId, array $json): void
{
    require_once __DIR__ . '/refresh_token.php';
    $email = profile_edit_string($json, 'email');
    $confirm = profile_edit_string($json, 'email_confirm');
    if ($email === null || $confirm === null || trim($email) === '' || trim($confirm) === '') {
        profile_edit_bad('Üres email cím.');
    }
    $email = strtolower(trim($email));
    $confirm = strtolower(trim($confirm));
    if ($email !== $confirm) {
        profile_edit_bad('Nem egyezik a két beírt email cím.');
    }
    if (!reg_email_is_valid($email)) {
        profile_edit_bad('Hibás email cím.');
    }
    $loaded = profile_edit_fetch('profile_email', $memberId);
    $current = strtolower(profile_edit_show((string) $loaded['row']['email']));
    if ($email === $current) {
        profile_edit_bad('Ez a régi email cím.');
    }
    $emailDb = to_db_charset($email);
    $taken = profile_edit_one(
        'profile_email',
        'SELECT id FROM members WHERE email = ? AND status <> \'deleted\' LIMIT 1',
        's',
        array($emailDb)
    );
    if ($taken !== null) {
        profile_edit_bad('Hibás email cím, már létezik az adatbázisban ilyen.');
    }
    if (profile_edit_pending('profile_email', $memberId)) {
        profile_edit_bad('Már folyamatban van egy email cím váltás, kérjük nézd meg az új email címed leveleit, a levélszemét, promóció, közösségi mappákat is, vagy próbálkozz újra 1 óra múlva.');
    }
    $code = profile_edit_auth_code($memberId, time(), $email);
    $table = profile_edit_logs_table('profile_email');
    $oldDb = to_db_charset($current);
    $ip = profile_edit_client_ip();
    profile_edit_exec(
        'profile_email',
        'INSERT INTO ' . $table . ' SET userid = ?, old_email = ?, new_email = ?, log_date = NOW(), auth_code = ?, success = \'no\', remote_addr = ?',
        'issss',
        array($memberId, $oldDb, $emailDb, $code, $ip)
    );
    $insertId = db()->insert_id;
    $name = profile_edit_show((string) $loaded['row']['name']);
    $sent = send_site_mail($email, 'Email cím váltási kérelem', profile_edit_mail_inner($name, $current, $email, $code), true);
    if (!$sent) {
        if ($insertId > 0) {
            profile_edit_exec('profile_email', 'DELETE FROM ' . $table . ' WHERE id = ?', 'i', array($insertId));
        }
        profile_edit_fail('profile_email', 'mail fail');
    }
    $refresh = profile_edit_string($json, 'refresh_token');
    if ($refresh !== null && $refresh !== '') {
        refresh_token_revoke($refresh);
    }
    $_SESSION = array();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    json_response(array('success' => true));
}
