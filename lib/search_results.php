<?php
/**
 * Keresés találati lista. A preset, a mentett vars és a kliens szűrő
 * ugyanabba az alakra áll össze. A SELECT, a mentés és a napló
 * a masteren fut.
 *
 * A 2000 lapos számláló és a spam-riasztás nincs benne.
 *
 * A találatszám (POST /search_count) és a találati lista ugyanazt a
 * search_results_match() FROM/JOIN/WHERE darabot használja. A szűrés
 * csak ott változhat. A kettőnek ugyanannyi tagot kell adnia.
 */

require_once __DIR__ . '/messages_search.php';
require_once __DIR__ . '/reg_places.php';

const SEARCH_RESULTS_PAGE_SIZE_DEFAULT = 30;

const SEARCH_RESULTS_PAGE_SIZE_MIN = 11;

const SEARCH_RESULTS_PAGE_SIZE_MAX = 99;

const SEARCH_RESULTS_MAX_PAGE = 100;

const SEARCH_RESULTS_MAX_DISTANCE = 600;

/** @return array<string, bool> */
function search_results_flags(): array
{
    return array(
        'matches_me' => false,
        'i_match' => false,
        'online' => false,
        'diploma' => false,
        'photo' => false,
        'nonsmoker' => false,
        'favorite' => false,
        'favorite_of' => false,
        'corresponded' => false,
        'not_corresponded' => false,
        'seen' => false,
        'not_seen' => false,
        'seen_me' => false,
        'not_seen_me' => false,
        'uninteresting' => false,
        'birthday' => false,
        'newbie' => false,
        'callable' => false,
        'personality' => false,
        'vip_member' => false,
    );
}

/** Üres szűrő: semmi nincs bekapcsolva, a sorrend véletlen. */
function search_results_blank(): array
{
    return array(
        'age' => null,
        'gender' => '',
        'sexuality' => '',
        'place' => null,
        'resolve' => null,
        'height' => null,
        'weight' => null,
        'lists' => array(),
        'children_groups' => array('may' => false, 'not_with' => false, 'none' => false),
        'alcohol_none' => false,
        'flags' => search_results_flags(),
        'sort' => 'random',
    );
}

function search_results_span(int $min, int $max, int $fallbackMin, int $fallbackMax, int $low, int $high): array
{
    if ($min <= 0) {
        $min = $fallbackMin;
    }
    if ($max <= 0) {
        $max = $fallbackMax;
    }
    if ($min > $max) {
        $swap = $min;
        $min = $max;
        $max = $swap;
    }
    if ($min < $low) {
        $min = $low;
    }
    if ($max > $high) {
        $max = $high;
    }
    if ($min > $max) {
        return array($low, $high);
    }
    return array($min, $max);
}

/**
 * Homo: saját nem. Bi: csak az orientáció, a nem üresen marad
 * (a régi SQL a üres nemet is beírta, és a találat üres lett).
 * Hetero: ellentétes nem. Ha a néző neme se férfi, se nő, nincs szűrő.
 *
 * @return array{gender: string, sexuality: string}
 */
function search_results_seek(string $gender, string $sexuality): array
{
    if ($gender !== 'férfi' && $gender !== 'nő') {
        return array('gender' => '', 'sexuality' => '');
    }
    if ($sexuality === 'homoszexuális') {
        return array('gender' => $gender, 'sexuality' => 'homoszexuális');
    }
    if ($sexuality === 'biszexuális') {
        return array('gender' => '', 'sexuality' => 'biszexuális');
    }
    $opposite = $gender === 'férfi' ? 'nő' : 'férfi';
    return array('gender' => $opposite, 'sexuality' => 'heteroszexuális');
}

function search_results_clamp_distance(int $distance): int
{
    if ($distance < 0) {
        return 0;
    }
    if ($distance > SEARCH_RESULTS_MAX_DISTANCE) {
        return SEARCH_RESULTS_MAX_DISTANCE;
    }
    return $distance;
}

/**
 * A form lakóhelye. Magyarországon a 0 vagy 5000+ város Budapest,
 * 0 km. A távolság-tábla csak 1–3845.
 *
 * @return array{mode: string, city: int, county: int, continent: int, distance: int}|null
 */
function search_results_place(int $continent, int $county, int $city, int $distance): ?array
{
    $distance = search_results_clamp_distance($distance);
    if ($continent === 0) {
        if ($county === 5) {
            $city = 501;
        }
        if ($city >= 5000 || $city <= 0) {
            $city = 501;
            $distance = 0;
        }
        if ($city < 1 || $city > 3845) {
            return null;
        }
        return array(
            'mode' => 'hungary',
            'city' => $city,
            'county' => $county,
            'continent' => 0,
            'distance' => $distance,
        );
    }
    if ($continent === 5000) {
        if ($county === 5000) {
            return array('mode' => 'europe_other', 'city' => 0, 'county' => 5000, 'continent' => 5000, 'distance' => 0);
        }
        if ($county === 0) {
            return array('mode' => 'europe_all', 'city' => 0, 'county' => 0, 'continent' => 5000, 'distance' => 0);
        }
        if ($county < 6000) {
            return null;
        }
        return array('mode' => 'europe_band', 'city' => 0, 'county' => $county, 'continent' => 5000, 'distance' => 0);
    }
    if ($continent >= 5001 && $continent <= 5007) {
        return array('mode' => 'continent', 'city' => 0, 'county' => 0, 'continent' => $continent, 'distance' => 0);
    }
    return null;
}

/** A néző saját városa. Külföldön a km nem számít. */
function search_results_place_from_member(int $id, int $county, int $distance): ?array
{
    if ($id < 1) {
        return null;
    }
    if ($id < 5000) {
        $city = $county === 5 ? 501 : $id;
        return search_results_place(0, $county, $city, $distance);
    }
    return search_results_place_from_city($id, $county, 0);
}

/** get_residence_id kontinens-ága, már ismert városazonosítóval. */
function search_results_place_from_city(int $id, int $county, int $distance): ?array
{
    if ($id < 1) {
        return null;
    }
    if ($id < 5000) {
        return search_results_place(0, $county, $id, $distance);
    }
    if ($id < 6000) {
        return search_results_place($id, $id === 5000 ? 5000 : 0, 0, 0);
    }
    $band = $county >= 6000 ? $county : (int) (floor($id / 1000) * 1000);
    if ($band < 6000) {
        $band = (int) (floor($id / 1000) * 1000);
    }
    return search_results_place(5000, $band, 0, 0);
}

function search_results_lower(string $text): string
{
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($text, 'UTF-8');
    }
    return strtolower($text);
}

function search_results_entity(string $text): string
{
    return str_replace(
        array('ő', 'õ', 'ű', 'û', 'Ő', 'Ű'),
        array('&#337;', '&#337;', '&#369;', '&#369;', '&#337;', '&#369;'),
        $text
    );
}

/**
 * A séma szerinti tárolt alak. Ismeretlen érték null, nem kerül a SQL-be.
 *
 * @param list<string> $allowed
 */
function search_results_choice(string $value, array $allowed): ?string
{
    $value = trim($value);
    if ($value === '' || $value === '- nincs kitöltve -') {
        return null;
    }
    $direct = search_results_entity($value);
    $lower = search_results_lower($direct);
    foreach ($allowed as $item) {
        $stored = search_results_entity($item);
        if ($stored === $direct || search_results_lower($stored) === $lower) {
            return $stored;
        }
    }
    return null;
}

/** @return list<string> */
function search_results_allowed(string $column): array
{
    $lists = array(
        'eye_color' => array('barna', 'fekete', 'zöld', 'kék', 'szürke', 'egyéb'),
        'hair_color' => array('fekete', 'barna', 'világosbarna', 'szőke', 'vörös', 'egyéb'),
        'marital_status' => array('egyedülálló', 'elvált', 'válófélben', 'különélő', 'özvegy'),
        'zodiac' => array('bak', 'vízöntő', 'halak', 'kos', 'bika', 'ikrek', 'rák', 'oroszlán', 'szűz', 'mérleg', 'skorpió', 'nyilas'),
        'children' => array('nincsenek', 'velem élnek', 'részben velem élnek', 'nem velem élnek'),
        'children_want' => array('nem', 'igen', 'nem tudom'),
        'smoking' => array('nem', 'igen', 'alkalmanként'),
        'drinking' => array('nem', 'igen', 'ritkán'),
        'build' => array('telt', 'mackós', 'átlagos', 'sportos'),
        'school' => array('főiskola', 'egyetem', 'középiskola', 'egyéb'),
        'job_type' => array('teljes munkaidőben', 'részmunkaidőben', 'home office', 'visszavonult', 'munkanélküli', 'vállalkozó'),
        'job' => array(
            'pénzügy', 'adminisztráció', 'IT', 'kétkezi', 'pedagógia', 'média', 'menedzsment',
            'egészségügy', 'jog', 'gyártás', 'állami szféra', 'marketing', 'tudomány',
            'közlekedés', 'vendéglátás', 'vállalkozó', 'egyéb',
        ),
        'humor' => array('sziporkázó', 'szarkasztikus', 'bolondos', 'átlagos'),
    );
    return $lists[$column] ?? array();
}

/** @return list<string> */
function search_results_list_columns(): array
{
    return array(
        'smoking', 'drinking', 'build', 'eye_color', 'hair_color',
        'marital_status', 'zodiac', 'school', 'job', 'job_type', 'children', 'children_want', 'humor',
    );
}

function search_results_alias(string $column, string $value): string
{
    $value = trim($value);
    $lower = search_results_lower($value);
    if ($column === 'marital_status' && in_array($lower, array('hajadon', 'nőtlen', 'hajadon / nőtlen'), true)) {
        return 'egyedülálló';
    }
    if ($column === 'gender') {
        if ($lower === 'male' || $value === 'férfi') {
            return 'férfi';
        }
        if ($lower === 'female' || $value === 'nő') {
            return 'nő';
        }
    }
    if ($column === 'sexuality') {
        $map = array(
            'heterosexual' => 'heteroszexuális',
            'homosexual' => 'homoszexuális',
            'bisexual' => 'biszexuális',
            'heteroszexuális' => 'heteroszexuális',
            'homoszexuális' => 'homoszexuális',
            'biszexuális' => 'biszexuális',
        );
        return $map[$lower] ?? $value;
    }
    return $value;
}

/**
 * @param array<string, mixed> $profile
 */
function search_results_sought(array $profile, int $county, int $distance, bool $withPlace): array
{
    $filter = search_results_blank();
    $filter['age'] = search_results_span(
        (int) ($profile['md_min_age'] ?? 0),
        (int) ($profile['md_max_age'] ?? 0),
        18,
        99,
        18,
        99
    );
    $seek = search_results_seek(
        (string) ($profile['m_gender'] ?? ''),
        (string) ($profile['md_sexuality'] ?? '')
    );
    $filter['gender'] = $seek['gender'];
    $filter['sexuality'] = $seek['sexuality'];
    $filter['height'] = search_results_span(
        (int) ($profile['md_s_min_height'] ?? 0),
        (int) ($profile['md_s_max_height'] ?? 0),
        100,
        250,
        100,
        250
    );
    if ($withPlace) {
        $filter['place'] = search_results_place_from_member(
            (int) ($profile['md_residence2'] ?? 0),
            $county,
            $distance
        );
    }
    return $filter;
}

function search_results_wide(): array
{
    $filter = search_results_blank();
    $filter['age'] = array(18, 99);
    $filter['height'] = array(100, 250);
    return $filter;
}

/**
 * Mínuszos gyakori keresés. A -4 kora a min_age oszlop, nem az s_min_age.
 * Ismeretlen azonosítóra null.
 *
 * @param array<string, mixed> $profile
 */
function search_results_preset(int $id, array $profile, int $county): ?array
{
    if ($id === -2) {
        return search_results_sought($profile, $county, 50, true);
    }
    if ($id === -3) {
        $filter = search_results_sought($profile, $county, 30, true);
        $filter['flags']['matches_me'] = true;
        return $filter;
    }
    if ($id === -4) {
        $filter = search_results_sought($profile, $county, 0, false);
        $filter['flags']['i_match'] = true;
        return $filter;
    }
    if ($id === -5) {
        $filter = search_results_sought($profile, $county, 30, true);
        $filter['flags']['matches_me'] = true;
        $filter['flags']['i_match'] = true;
        return $filter;
    }
    if ($id === -6) {
        $filter = search_results_wide();
        $filter['flags']['seen_me'] = true;
        $filter['flags']['not_seen'] = true;
        return $filter;
    }
    if ($id === -7) {
        $filter = search_results_wide();
        $filter['flags']['seen_me'] = true;
        return $filter;
    }
    if ($id === -8) {
        $filter = search_results_sought($profile, $county, 30, true);
        $filter['flags']['not_seen'] = true;
        return $filter;
    }
    if ($id === -9) {
        $filter = search_results_wide();
        $filter['flags']['corresponded'] = true;
        return $filter;
    }
    if ($id === -10) {
        $filter = search_results_sought($profile, $county, 30, true);
        $filter['flags']['matches_me'] = true;
        $filter['flags']['not_corresponded'] = true;
        return $filter;
    }
    if ($id === -11) {
        $filter = search_results_wide();
        $filter['flags']['favorite'] = true;
        return $filter;
    }
    if ($id === -12) {
        $filter = search_results_wide();
        $filter['flags']['favorite_of'] = true;
        return $filter;
    }
    return null;
}

function search_results_preset_needs_vip(int $id): bool
{
    return $id === -6 || $id === -7 || $id === -12;
}

/**
 * Nem VIP-nél a -6, -7, -12 és a nem véletlen sorrend 403.
 * Az egyedi VIP jelölők leesnek, a preset nem cserélődik le másik keresésre.
 *
 * @return array{filter: array}|array{error: string, status: int}
 */
function search_results_guard(array $filter, bool $vip, ?int $presetId): array
{
    if ($presetId !== null && search_results_preset_needs_vip($presetId) && !$vip) {
        return array('error' => 'vip_required', 'status' => 403);
    }
    $sort = (string) ($filter['sort'] ?? 'random');
    if ($sort !== 'random' && !$vip) {
        return array('error' => 'vip_required', 'status' => 403);
    }
    if (!$vip) {
        $filter['flags']['seen_me'] = false;
        $filter['flags']['not_seen_me'] = false;
        $filter['flags']['favorite_of'] = false;
        $filter['flags']['personality'] = false;
    }
    return array('filter' => $filter);
}

/** @return list<string> */
function search_results_filter_keys(): array
{
    return array(
        'age', 'gender', 'sexuality', 'residence', 'height',
        'eye_color', 'hair_color', 'marital_status', 'children', 'children_want',
        'job_type', 'humor',
        'alcohol', 'zodiac',
        'matches_me', 'i_match', 'online', 'diploma', 'photo', 'nonsmoker',
        'favorite', 'favorite_of', 'corresponded', 'not_corresponded',
        'seen', 'not_seen', 'seen_me', 'not_seen_me', 'uninteresting',
        'birthday', 'newbie', 'callable', 'personality', 'vip_member',
    );
}

/** @return list<string> */
function search_results_sorts(): array
{
    return array('random', 'last_login', 'name', 'age', 'distance', 'registered');
}

function search_results_sort_from_orderby(string $orderby): string
{
    $map = array(
        'rnd' => 'random',
        'random' => 'random',
        'md_last_login_time' => 'last_login',
        'last_login' => 'last_login',
        'm_name' => 'name',
        'name' => 'name',
        'md_birthday' => 'age',
        'age' => 'age',
        'd_distance' => 'distance',
        'distance' => 'distance',
        'md_reg_time' => 'registered',
        'registered' => 'registered',
    );
    return $map[$orderby] ?? 'random';
}

function search_results_orderby(string $sort): string
{
    $map = array(
        'random' => 'rnd',
        'last_login' => 'md_last_login_time',
        'name' => 'm_name',
        'age' => 'md_birthday',
        'distance' => 'd_distance',
        'registered' => 'md_reg_time',
    );
    return $map[$sort] ?? 'rnd';
}

/**
 * A lap találatszáma. 11–99 között a kért egész, különben 30.
 *
 * @param array<string, mixed> $body
 */
function search_results_page_size(array $body): int
{
    if (!array_key_exists('page_size', $body) || $body['page_size'] === '' || $body['page_size'] === null) {
        return SEARCH_RESULTS_PAGE_SIZE_DEFAULT;
    }
    $size = search_results_int($body['page_size']);
    if ($size === null || $size < SEARCH_RESULTS_PAGE_SIZE_MIN || $size > SEARCH_RESULTS_PAGE_SIZE_MAX) {
        return SEARCH_RESULTS_PAGE_SIZE_DEFAULT;
    }
    return $size;
}

function search_results_int(mixed $value): ?int
{
    if (is_int($value)) {
        return $value;
    }
    if (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
        $trim = trim($value);
        if (strlen(ltrim($trim, '-')) > 15) {
            return null;
        }
        return (int) $trim;
    }
    return null;
}

function search_results_bool(mixed $value): ?bool
{
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value)) {
        if ($value === 0 || $value === 1) {
            return $value === 1;
        }
        return null;
    }
    if (is_string($value)) {
        $text = strtolower(trim($value));
        if (in_array($text, array('1', 'true', 'on', 'yes'), true)) {
            return true;
        }
        if (in_array($text, array('', '0', 'false', 'off', 'no'), true)) {
            return false;
        }
    }
    return null;
}

/**
 * Üres body a -2. A search_id erősebb a szűrőmezőknél.
 *
 * @param array<string, mixed> $body
 * @return array<string, mixed>
 */
function search_results_intent(array $body): array
{
    $hasFilter = false;
    foreach (search_results_filter_keys() as $key) {
        if (array_key_exists($key, $body)) {
            $hasFilter = true;
            break;
        }
    }

    $searchId = null;
    if (array_key_exists('search_id', $body) && $body['search_id'] !== '' && $body['search_id'] !== null) {
        $searchId = search_results_int($body['search_id']);
        if ($searchId === null || $searchId === 0 || $searchId < -12 || $searchId === -1) {
            return array('error' => 'Érvénytelen keresés', 'status' => 400);
        }
    }

    $page = null;
    if (array_key_exists('page', $body) && $body['page'] !== '' && $body['page'] !== null) {
        $page = search_results_int($body['page']);
        if ($page === null || $page < 1 || $page > SEARCH_RESULTS_MAX_PAGE) {
            return array('error' => 'Érvénytelen lap', 'status' => 400);
        }
    }

    $sort = null;
    if (array_key_exists('sort', $body) && $body['sort'] !== '' && $body['sort'] !== null) {
        $sort = (string) $body['sort'];
        if (!in_array($sort, search_results_sorts(), true)) {
            return array('error' => 'Érvénytelen sorrend', 'status' => 400);
        }
    }

    $saveName = null;
    if (array_key_exists('save_name', $body) && $body['save_name'] !== null) {
        $saveName = trim((string) $body['save_name']);
        if ($saveName === '') {
            $saveName = null;
        } elseif (strlen(to_db_charset($saveName)) > 255) {
            return array('error' => 'Érvénytelen név', 'status' => 400);
        }
    }

    if ($searchId !== null && $searchId < 0) {
        return array(
            'mode' => 'preset',
            'preset' => $searchId,
            'saved_id' => null,
            'page' => $page,
            'sort' => $sort,
            'save_name' => null,
        );
    }
    if ($searchId !== null && $searchId > 0) {
        return array(
            'mode' => 'saved',
            'preset' => null,
            'saved_id' => $searchId,
            'page' => $page,
            'sort' => $sort,
            'save_name' => null,
        );
    }
    if (!$hasFilter && $saveName === null) {
        return array(
            'mode' => 'preset',
            'preset' => -2,
            'saved_id' => null,
            'page' => $page,
            'sort' => $sort,
            'save_name' => null,
        );
    }

    $built = search_results_filter_from_client($body);
    if (isset($built['error'])) {
        return $built;
    }
    return array(
        'mode' => 'custom',
        'preset' => null,
        'saved_id' => null,
        'page' => $page,
        'sort' => $sort,
        'save_name' => $saveName,
        'filter' => $built['filter'],
    );
}

/**
 * @param array<string, mixed> $body
 * @return array{filter: array}|array{error: string, status: int}
 */
function search_results_filter_from_client(array $body): array
{
    $filter = search_results_blank();
    if (array_key_exists('age', $body)) {
        $range = search_results_client_range($body['age'], 0, 99);
        if ($range === false) {
            return array('error' => 'Érvénytelen kor', 'status' => 400);
        }
        $filter['age'] = $range;
    }
    if (array_key_exists('height', $body)) {
        $range = search_results_client_range($body['height'], 0, 300);
        if ($range === false) {
            return array('error' => 'Érvénytelen magasság', 'status' => 400);
        }
        $filter['height'] = $range;
    }
    if (array_key_exists('gender', $body) && $body['gender'] !== '' && $body['gender'] !== null) {
        $gender = search_results_alias('gender', (string) $body['gender']);
        if ($gender !== 'férfi' && $gender !== 'nő') {
            return array('error' => 'Érvénytelen nem', 'status' => 400);
        }
        $filter['gender'] = $gender;
    }
    if (array_key_exists('sexuality', $body) && $body['sexuality'] !== '' && $body['sexuality'] !== null) {
        $sexuality = search_results_alias('sexuality', (string) $body['sexuality']);
        if (!in_array($sexuality, array('heteroszexuális', 'homoszexuális', 'biszexuális'), true)) {
            return array('error' => 'Érvénytelen orientáció', 'status' => 400);
        }
        $filter['sexuality'] = $sexuality;
    }
    if (array_key_exists('residence', $body) && $body['residence'] !== null) {
        if (!is_array($body['residence'])) {
            return array('error' => 'Érvénytelen lakóhely', 'status' => 400);
        }
        $residence = $body['residence'];
        $continent = search_results_int($residence['continent'] ?? 0);
        $county = search_results_int($residence['county'] ?? 0);
        $city = search_results_int($residence['city'] ?? 0);
        $distance = search_results_int($residence['distance'] ?? $residence['km'] ?? 0);
        if ($continent === null || $county === null || $city === null || $distance === null) {
            return array('error' => 'Érvénytelen lakóhely', 'status' => 400);
        }
        $place = search_results_place($continent, $county, $city, $distance);
        if ($place === null) {
            return array('error' => 'Érvénytelen lakóhely', 'status' => 400);
        }
        $filter['place'] = $place;
    }
    foreach (array('eye_color', 'hair_color', 'marital_status', 'zodiac', 'children_want', 'job_type', 'humor') as $column) {
        if (!array_key_exists($column, $body) || $body[$column] === null || $body[$column] === '') {
            continue;
        }
        $picked = search_results_client_tokens($column, $body[$column]);
        if ($picked === null) {
            return array('error' => 'Érvénytelen szűrő', 'status' => 400);
        }
        if ($picked !== array()) {
            $filter['lists'][$column] = $picked;
        }
    }
    if (array_key_exists('children', $body) && $body['children'] !== null && $body['children'] !== '') {
        $parsed = search_results_client_children($body['children']);
        if ($parsed === null) {
            return array('error' => 'Érvénytelen gyermek', 'status' => 400);
        }
        $filter['children_groups'] = $parsed['groups'];
        if ($parsed['exact'] !== array()) {
            $filter['lists']['children'] = $parsed['exact'];
        }
    }
    if (array_key_exists('alcohol', $body) && $body['alcohol'] !== null && $body['alcohol'] !== '') {
        $alcohol = search_results_lower(trim((string) $body['alcohol']));
        if (in_array($alcohol, array('none', 'nem ihat'), true)) {
            $filter['alcohol_none'] = true;
        } elseif (!in_array($alcohol, array('any', 'ihat'), true)) {
            return array('error' => 'Érvénytelen alkohol', 'status' => 400);
        }
    }
    foreach (array_keys(search_results_flags()) as $flag) {
        if (!array_key_exists($flag, $body)) {
            continue;
        }
        $on = search_results_bool($body[$flag]);
        if ($on === null) {
            return array('error' => 'Érvénytelen szűrő', 'status' => 400);
        }
        $filter['flags'][$flag] = $on;
    }
    return array('filter' => $filter);
}

/**
 * @return array{0: int, 1: int}|null|false
 */
function search_results_client_range(mixed $value, int $low, int $high): array|null|false
{
    if ($value === null || $value === '') {
        return null;
    }
    if (!is_array($value)) {
        return false;
    }
    if (!array_key_exists('min', $value) && !array_key_exists('max', $value)) {
        return null;
    }
    $min = search_results_int($value['min'] ?? null);
    $max = search_results_int($value['max'] ?? null);
    if ($min === null || $max === null || $min < $low || $max > $high) {
        return false;
    }
    if ($min > $max) {
        $swap = $min;
        $min = $max;
        $max = $swap;
    }
    if ($min <= 0 && $max <= 0) {
        return null;
    }
    return array($min, $max);
}

/**
 * @return list<string>|null
 */
function search_results_client_tokens(string $column, mixed $value): ?array
{
    if (is_string($value)) {
        $value = array($value);
    }
    if (!is_array($value)) {
        return null;
    }
    $picked = array();
    foreach ($value as $item) {
        if (!is_string($item) && !is_int($item)) {
            return null;
        }
        $known = search_results_choice(search_results_alias($column, (string) $item), search_results_allowed($column));
        if ($known !== null && !in_array($known, $picked, true)) {
            $picked[] = $known;
        }
    }
    return $picked;
}

/**
 * @return array{groups: array{may: bool, not_with: bool, none: bool}, exact: list<string>}|null
 */
function search_results_client_children(mixed $value): ?array
{
    if (is_string($value)) {
        $value = array($value);
    }
    if (!is_array($value)) {
        return null;
    }
    $groups = array('may' => false, 'not_with' => false, 'none' => false);
    $exact = array();
    foreach ($value as $item) {
        if (!is_string($item)) {
            return null;
        }
        $text = trim($item);
        if ($text === 'lehetnek') {
            $groups['may'] = true;
            continue;
        }
        if ($text === 'ne vele éljenek') {
            $groups['not_with'] = true;
            continue;
        }
        if ($text === 'nem lehetnek') {
            $groups['none'] = true;
            continue;
        }
        $known = search_results_choice($text, search_results_allowed('children'));
        if ($known !== null && !in_array($known, $exact, true)) {
            $exact[] = $known;
        }
    }
    return array('groups' => $groups, 'exact' => $exact);
}

/**
 * @param array<string, mixed> $vars
 * @return array<string, mixed>
 */
function search_results_vars_utf8(array $vars): array
{
    $out = array();
    foreach ($vars as $key => $value) {
        $name = is_string($key) ? from_db_charset($key) : (string) $key;
        if (is_string($value)) {
            $out[$name] = from_db_charset($value);
        } else {
            $out[$name] = $value;
        }
    }
    return $out;
}

function search_results_is_2020(array $vars): bool
{
    return isset($vars['ver']) && (string) $vars['ver'] === '2020';
}

function search_results_flag_on(mixed $value): bool
{
    return $value === 'on' || $value === '1' || $value === 1 || $value === true || $value === 'yes';
}

/**
 * @return array<int, string>
 */
function search_results_numbered(array $vars, string $prefix): array
{
    $out = array();
    $pattern = '/^' . preg_quote($prefix, '/') . '_(\d+)$/';
    foreach ($vars as $key => $value) {
        if (!is_string($key) || preg_match($pattern, $key, $match) !== 1) {
            continue;
        }
        $out[(int) $match[1]] = is_string($value) ? $value : (string) $value;
    }
    ksort($out);
    return $out;
}

/**
 * @return array{0: int, 1: int}|null
 */
function search_results_checked_range(array $vars, string $check, string $minKey, string $maxKey, ?string $combined): ?array
{
    if (!search_results_flag_on($vars[$check] ?? null)) {
        return null;
    }
    $min = 0;
    $max = 0;
    if ($combined !== null && isset($vars[$combined]) && is_string($vars[$combined]) && str_contains($vars[$combined], ',')) {
        $parts = explode(',', $vars[$combined], 2);
        $min = (int) trim($parts[0]);
        $max = (int) trim($parts[1] ?? '0');
    } else {
        $min = (int) ($vars[$minKey] ?? 0);
        $max = (int) ($vars[$maxKey] ?? 0);
    }
    if ($min <= 0 && $max <= 0) {
        return null;
    }
    if ($min > $max) {
        $swap = $min;
        $min = $max;
        $max = $swap;
    }
    return array($min, $max);
}

function search_results_county_code(string $name): ?int
{
    $name = trim($name);
    foreach (reg_counties() as $id => $label) {
        if ($label === $name) {
            return (int) $id;
        }
    }
    return null;
}

/**
 * Város, vagy Város [Megye]. Ismeretlen megyénél a lakóhely később ki.
 *
 * @return array{city: string, county: int|null, invalid_county: bool}
 */
function search_results_split_place_name(string $name): array
{
    $name = trim($name);
    if (preg_match('/^(.*?)\s\[([^]]*)\]\s*$/u', $name, $match) === 1) {
        $city = trim($match[1]);
        $code = search_results_county_code(trim($match[2]));
        if ($code === null) {
            return array('city' => $city, 'county' => null, 'invalid_county' => true);
        }
        return array('city' => $city, 'county' => $code, 'invalid_county' => false);
    }
    return array('city' => $name, 'county' => null, 'invalid_county' => false);
}

/**
 * A ver nélküli sor lakóhelye. A városfeloldás a hívó dolga.
 *
 * @param array<string, mixed> $vars
 * @return array<string, mixed>|null
 */
function search_results_legacy_resolve(array $vars): ?array
{
    $has = isset($vars['r_residence'])
        || isset($vars['residence_from2'])
        || isset($vars['residence_from3'])
        || isset($vars['residence_from4']);
    if (!$has) {
        return null;
    }
    $mode = isset($vars['r_residence']) ? (string) $vars['r_residence'] : '2';
    $distance1 = search_results_clamp_distance((int) ($vars['residence_distance1'] ?? 0));
    $distance2 = search_results_clamp_distance((int) ($vars['residence_distance2'] ?? 0));
    if ($mode === '1') {
        return array('kind' => 'viewer', 'distance' => $distance1);
    }
    if ($mode === '2') {
        $name = trim((string) ($vars['residence_from2'] ?? ''));
        if (search_results_lower($name) === 'külföld') {
            return array('kind' => 'abroad', 'distance' => 0);
        }
        return array('kind' => 'name', 'name' => $name, 'distance' => $distance2);
    }
    if ($mode === '3') {
        return array(
            'kind' => 'name',
            'name' => trim((string) ($vars['residence_from3'] ?? '')),
            'distance' => 0,
        );
    }
    if ($mode === '4') {
        return array('kind' => 'id', 'id' => (int) ($vars['residence_from4'] ?? 0), 'distance' => 0);
    }
    return array('kind' => 'name', 'name' => 'Budapest', 'distance' => 30);
}

/**
 * Mentett vars, 2020-as és anélküli. A szöveg a hívás előtt latin2.
 *
 * @param array<string, mixed> $raw
 */
function search_results_filter_from_vars(array $raw): array
{
    $vars = search_results_vars_utf8($raw);
    $filter = search_results_blank();
    $filter['age'] = search_results_checked_range($vars, 'chk_age', 'min_age', 'max_age', 'age');
    $filter['height'] = search_results_checked_range($vars, 'chk_height', 'min_height', 'max_height', 'height');
    if (search_results_flag_on($vars['chk_sexuality'] ?? null)) {
        $gender = (string) ($vars['gender'] ?? '');
        if ($gender === 'férfi' || $gender === 'nő') {
            $filter['gender'] = $gender;
        }
        $sexuality = (string) ($vars['sexuality'] ?? '');
        if (in_array($sexuality, array('heteroszexuális', 'homoszexuális', 'biszexuális'), true)) {
            $filter['sexuality'] = $sexuality;
        }
    }

    if (search_results_is_2020($vars)) {
        if (search_results_flag_on($vars['chk_residence'] ?? null)) {
            $filter['place'] = search_results_place(
                (int) ($vars['continent'] ?? 0),
                (int) ($vars['county'] ?? 0),
                (int) ($vars['city'] ?? 0),
                (int) ($vars['distance'] ?? 0)
            );
        }
    } else {
        $filter['resolve'] = search_results_legacy_resolve($vars);
    }

    $flagMap = array(
        'chk_megfelel_neked' => 'matches_me',
        'chk_megfelelsz_neki' => 'i_match',
        'chk_epp_belepett' => 'online',
        'chk_diplomas' => 'diploma',
        'chk_fenykeppel' => 'photo',
        'chk_nemdohanyzo' => 'nonsmoker',
        'chk_kedvencem' => 'favorite',
        'chk_kedvence' => 'favorite',
        'chk_kedvence_vagyok' => 'favorite_of',
        'chk_leveleztunk' => 'corresponded',
        'chk_nem_leveleztunk' => 'not_corresponded',
        'chk_nemleveleztunk' => 'not_corresponded',
        'chk_lattam' => 'seen',
        'chk_nem_lattam' => 'not_seen',
        'chk_latott' => 'seen_me',
        'chk_nem_latott' => 'not_seen_me',
        'chk_erdektelen' => 'uninteresting',
        'chk_szuletesnapos' => 'birthday',
        'chk_ujonc' => 'newbie',
        'chk_felhivhato' => 'callable',
        'chk_ps_1' => 'personality',
        'chk_ps_2' => 'personality',
        'chk_vip_tag' => 'vip_member',
    );
    foreach ($flagMap as $key => $flag) {
        if (search_results_flag_on($vars[$key] ?? null)) {
            $filter['flags'][$flag] = true;
        }
    }

    if (search_results_flag_on($vars['chk_children'] ?? null)) {
        if (array_key_exists('chk_children_1', $vars)) {
            $filter['children_groups']['may'] = true;
        }
        if (array_key_exists('chk_children_2', $vars)) {
            $filter['children_groups']['not_with'] = true;
        }
        if (array_key_exists('chk_children_3', $vars)) {
            $filter['children_groups']['none'] = true;
        }
        $exact = array();
        foreach (search_results_numbered($vars, 's_children') as $value) {
            $known = search_results_choice($value, search_results_allowed('children'));
            if ($known !== null && !in_array($known, $exact, true)) {
                $exact[] = $known;
            }
        }
        if ($exact !== array()) {
            $filter['lists']['children'] = $exact;
        }
    }

    $alcohol1 = (string) ($vars['chk_alkohol_1'] ?? '');
    $alcohol2 = (string) ($vars['chk_alkohol_2'] ?? '');
    if ($alcohol2 === 'nem ihat' && $alcohol1 !== 'ihat') {
        $filter['alcohol_none'] = true;
    }

    foreach (search_results_list_columns() as $column) {
        if ($column === 'children') {
            continue;
        }
        if (!search_results_flag_on($vars['chk_' . $column] ?? null)) {
            continue;
        }
        $picked = array();
        $numbered = search_results_numbered($vars, 's_' . $column) + search_results_numbered($vars, 'chk_' . $column);
        ksort($numbered);
        foreach ($numbered as $value) {
            $known = search_results_choice(search_results_alias($column, $value), search_results_allowed($column));
            if ($known !== null && !in_array($known, $picked, true)) {
                $picked[] = $known;
            }
        }
        if ($picked !== array()) {
            $filter['lists'][$column] = $picked;
        }
    }

    if (isset($vars['orderby']) && is_string($vars['orderby'])) {
        $filter['sort'] = search_results_sort_from_orderby($vars['orderby']);
    }
    return $filter;
}

/**
 * A néző saját városa és a 0-s r_residence=4 adatbázis nélkül feloldható.
 *
 * @param array<string, mixed> $filter
 */
function search_results_resolve_local(array $filter, int $residenceId, int $county): array
{
    $resolve = $filter['resolve'] ?? null;
    if (!is_array($resolve)) {
        return $filter;
    }
    $kind = (string) ($resolve['kind'] ?? '');
    if ($kind === 'viewer') {
        $filter['place'] = search_results_place_from_member($residenceId, $county, (int) ($resolve['distance'] ?? 0));
        $filter['resolve'] = null;
    } elseif ($kind === 'abroad') {
        $filter['place'] = array(
            'mode' => 'abroad',
            'city' => 0,
            'county' => 0,
            'continent' => 5000,
            'distance' => 0,
        );
        $filter['resolve'] = null;
    } elseif ($kind === 'id' && (int) ($resolve['id'] ?? 0) === 0) {
        $filter['place'] = search_results_place_from_city(5000, 5000, 0);
        $filter['resolve'] = null;
    }
    return $filter;
}

/** @return list<string> */
function search_results_children_values(array $groups): array
{
    if (!empty($groups['not_with'])) {
        return array(
            '- nincs kitöltve -',
            'nincsenek',
            'nem velem élnek',
        );
    }
    if (!empty($groups['may']) && empty($groups['none'])) {
        return array(
            '- nincs kitöltve -',
            'velem élnek',
            'részben velem élnek',
            'nem velem élnek',
        );
    }
    if (!empty($groups['none']) && empty($groups['may'])) {
        return array(
            '- nincs kitöltve -',
            'nincsenek',
        );
    }
    return array();
}

/** @return list<string> */
function search_results_alcohol_values(): array
{
    return array('- nincs kitöltve -', 'nem');
}

/**
 * A találati SELECT. Hibás adatbázisnévnél null.
 * A kötés sorrendje a kérdőjelek sorrendje.
 *
 * @return array{sql: string, types: string, params: list<int|string>}|null
 */
/**
 * A találati lista és a POST /search_count közös szűrése.
 * A FROM, a JOIN és a WHERE csak itt áll össze. Ha a szűrés változik,
 * mindkét végpont innen kapja, és a találatszámnak egyeznie kell
 * a lista total mezőjével. A kártya alatti allekérdezések és a sorrend
 * nem szűrnek, azok a listánál vannak.
 *
 * @param array<string, mixed> $filter
 * @param array<string, mixed> $profile
 * @return array{from: string, types: string, params: list<int|string>}|null
 */
function search_results_match(array $filter, int $viewerId, array $profile, bool $diplomas): ?array
{
    $contactsDb = shard_safe_db_name((string) DB_CONTACTS_DBNAME);
    $contactsTable = shard_contacts_table($viewerId);
    if ($contactsDb === null || $contactsTable === null || $viewerId < 1) {
        return null;
    }
    $shard = '`' . $contactsDb . '`.`' . $contactsTable . '`';
    $central = '`' . $contactsDb . '`.`contacts`';
    $place = $filter['place'] ?? null;
    $distancesSql = '';
    $distanceParam = null;
    if (is_array($place) && ($place['mode'] ?? '') === 'hungary') {
        $distancesDb = shard_safe_db_name((string) DB_DISTANCES_DBNAME);
        $city = (int) ($place['city'] ?? 0);
        if ($distancesDb === null || $city < 1 || $city > 3845) {
            return null;
        }
        $distancesSql = 'JOIN `' . $distancesDb . '`.`from_' . $city . '` d ON d.`to` = md.residence2 AND d.distance <= ? ';
        $distanceParam = (int) ($place['distance'] ?? 0);
    }

    $types = '';
    $params = array();
    $add = static function (string $type, int|string $value) use (&$types, &$params): void {
        $types .= $type;
        $params[] = $value;
    };

    $online = (string) (int) MESSAGES_SEARCH_ONLINE_SECONDS;
    $joins = '';
    if ($distancesSql !== '') {
        $joins .= $distancesSql;
        $add('i', (int) $distanceParam);
    }
    $flags = is_array($filter['flags'] ?? null) ? $filter['flags'] : search_results_flags();
    if (!empty($flags['seen'])) {
        $joins .= 'JOIN event_log ON event_log.who = ? AND event_log.`what` = \'megnez\' AND event_log.whom = m.id ';
        $add('i', $viewerId);
    }
    if (!empty($flags['seen_me'])) {
        $joins .= 'JOIN event_log AS event_log2 ON event_log2.whom = ? AND event_log2.`what` = \'megnez\' AND event_log2.who = m.id ';
        $add('i', $viewerId);
    }
    if (!empty($flags['favorite'])) {
        $joins .= 'JOIN ' . $shard . ' AS c ON c.owner_id = ? AND c.contact_type = \'kedvenc\' AND c.contact_id = m.id ';
        $add('i', $viewerId);
    }
    if (!empty($flags['corresponded'])) {
        $joins .= 'JOIN ' . $shard . ' AS c2 ON c2.owner_id = ? AND c2.contact_type = ? AND c2.contact_id = m.id ';
        $add('i', $viewerId);
        $add('s', to_db_charset('levél'));
    }
    if (!empty($flags['favorite_of'])) {
        $joins .= 'JOIN ' . $central . ' AS c3 ON c3.owner_id = m.id AND c3.contact_type = \'kedvenc\' AND c3.contact_id = ? ';
        $add('i', $viewerId);
    }
    if (!empty($flags['personality'])) {
        $joins .= 'JOIN ps_test ps ON ps.member_id = m.id ';
    }

    $where = "WHERE m.status = 'active'
        AND m.id NOT IN (100000, 100001, 1000000, 100870, 1060360)
        AND md.visibility <> 'contacted'
        AND m.id <> ? ";
    $add('i', $viewerId);

    if (!$diplomas) {
        $where .= "AND md.diploma_mode = 'no' ";
    }
    if (is_array($place)) {
        $mode = (string) $place['mode'];
        if ($mode === 'europe_other') {
            $where .= 'AND md.residence2 = 5000 ';
        } elseif ($mode === 'europe_all') {
            $where .= 'AND (md.residence2 = 5000 OR md.residence2 >= 6000) ';
        } elseif ($mode === 'europe_band') {
            $county = (int) $place['county'];
            $where .= 'AND md.residence2 > ? AND md.residence2 < ? ';
            $add('i', $county);
            $add('i', $county + 1000);
        } elseif ($mode === 'continent') {
            $where .= 'AND md.residence2 = ? ';
            $add('i', (int) $place['continent']);
        } elseif ($mode === 'abroad') {
            $where .= 'AND md.residence2 >= 5000 ';
        }
    }

    $age = $filter['age'] ?? null;
    if (is_array($age)) {
        $min = (int) $age[0];
        $max = (int) $age[1];
        $where .= 'AND NOW() BETWEEN DATE_ADD(md.birthday, INTERVAL ' . $min . ' YEAR) AND DATE_ADD(md.birthday, INTERVAL ' . ($max + 1) . ' YEAR) ';
    }
    $gender = (string) ($filter['gender'] ?? '');
    $sexuality = (string) ($filter['sexuality'] ?? '');
    if ($gender === 'férfi' || $gender === 'nő') {
        $where .= 'AND m.gender = ? ';
        $add('s', to_db_charset($gender));
    }
    if ($sexuality !== '') {
        $where .= 'AND md.sexuality = ? ';
        $add('s', to_db_charset($sexuality));
    }
    $height = $filter['height'] ?? null;
    if (is_array($height)) {
        $where .= 'AND md.height >= ' . (int) $height[0] . ' AND md.height <= ' . (int) $height[1] . ' ';
    }
    if (!empty($flags['diploma'])) {
        $where .= "AND (md.school = 'f&#337;iskola' OR md.school = ?) ";
        $add('s', to_db_charset('egyetem'));
    }
    if (!empty($flags['callable'])) {
        $where .= "AND md.mobile_num <> '' AND md.ivr = 'yes' ";
    }
    if (!empty($flags['vip_member'])) {
        $where .= 'AND md.subscription_time > NOW() ';
    }
    if (!empty($flags['nonsmoker'])) {
        $where .= 'AND md.smoking = ? ';
        $add('s', to_db_charset('nem'));
    }
    if (!empty($flags['photo'])) {
        $where .= "AND md.has_photo = 'yes' ";
    }
    if (!empty($flags['online'])) {
        $where .= 'AND (ol.sess_member_id IS NOT NULL OR olmgw.sess_member_id IS NOT NULL) ';
    }
    if (!empty($flags['newbie'])) {
        $where .= 'AND (TO_DAYS(NOW()) - TO_DAYS(md.reg_time)) <= 14 ';
    }
    if (!empty($flags['birthday'])) {
        $where .= 'AND MONTH(NOW()) = MONTH(md.birthday) AND DAYOFMONTH(NOW()) = DAYOFMONTH(md.birthday) ';
    }
    if (!empty($flags['not_seen'])) {
        $where .= 'AND m.id NOT IN (SELECT whom FROM event_log WHERE who = ? AND `what` = \'megnez\') ';
        $add('i', $viewerId);
    }
    if (!empty($flags['not_seen_me'])) {
        $where .= 'AND m.id NOT IN (SELECT who FROM event_log WHERE whom = ? AND `what` = \'megnez\') ';
        $add('i', $viewerId);
    }
    if (!empty($flags['not_corresponded'])) {
        $where .= 'AND m.id NOT IN (SELECT contact_id FROM ' . $shard . ' WHERE owner_id = ? AND contact_type = ?) ';
        $add('i', $viewerId);
        $add('s', to_db_charset('levél'));
    }

    $lists = is_array($filter['lists'] ?? null) ? $filter['lists'] : array();
    foreach (search_results_list_columns() as $column) {
        $values = $lists[$column] ?? null;
        if (!is_array($values) || $values === array()) {
            continue;
        }
        $marks = implode(',', array_fill(0, count($values), '?'));
        $where .= 'AND md.`' . $column . '` IN (' . $marks . ') ';
        foreach ($values as $value) {
            $add('s', to_db_charset((string) $value));
        }
    }
    $childValues = search_results_children_values(is_array($filter['children_groups'] ?? null) ? $filter['children_groups'] : array());
    if ($childValues !== array()) {
        $marks = implode(',', array_fill(0, count($childValues), '?'));
        $where .= 'AND md.children IN (' . $marks . ') ';
        foreach ($childValues as $value) {
            $add('s', to_db_charset($value));
        }
    }
    if (!empty($filter['alcohol_none'])) {
        $alcohol = search_results_alcohol_values();
        $marks = implode(',', array_fill(0, count($alcohol), '?'));
        $where .= 'AND md.drinking IN (' . $marks . ') ';
        foreach ($alcohol as $value) {
            $add('s', to_db_charset($value));
        }
    }

    if (!empty($flags['matches_me'])) {
        $where .= search_results_matches_me_sql($profile, $add);
    }
    if (!empty($flags['i_match'])) {
        $where .= search_results_i_match_sql($profile, $add);
    }

    if (!empty($flags['uninteresting'])) {
        $where .= 'AND m.id IN (SELECT contact_id FROM ' . $shard . ' WHERE owner_id = ? AND contact_type = ?) ';
    } else {
        $where .= 'AND m.id NOT IN (SELECT contact_id FROM ' . $shard . ' WHERE owner_id = ? AND contact_type = ?) ';
    }
    $add('i', $viewerId);
    $add('s', to_db_charset('érdektelen'));
    $where .= 'AND m.id NOT IN (SELECT contact_id FROM ' . $shard . ' WHERE owner_id = ? AND contact_type = ?) ';
    $add('i', $viewerId);
    $add('s', to_db_charset('tiltott'));

    $from = 'FROM members m
        JOIN members_datas md ON m.id = md.id
        JOIN members_last_login_time ml ON m.id = ml.id
        LEFT JOIN (
            SELECT sess_member_id
            FROM users_online
            WHERE last_click_time > UNIX_TIMESTAMP() - ' . $online . '
            GROUP BY sess_member_id
        ) ol ON ol.sess_member_id = m.id
        LEFT JOIN (
            SELECT sess_member_id
            FROM users_online_mgw
            WHERE last_click_time > UNIX_TIMESTAMP() - ' . $online . '
            GROUP BY sess_member_id
        ) olmgw ON olmgw.sess_member_id = m.id
        LEFT JOIN city ON md.residence2 = city.id
        ' . $joins . '
        ' . $where;

    if (substr_count($from, '?') !== count($params) || strlen($types) !== count($params)) {
        return null;
    }
    return array('from' => $from, 'types' => $types, 'params' => $params);
}

/**
 * @param array<string, mixed> $filter
 * @param array<string, mixed> $profile
 * @return array{sql: string, types: string, params: list<int|string>}|null
 */
function search_results_query(array $filter, int $viewerId, array $profile, bool $diplomas, int $seed, int $offset, int $limit): ?array
{
    $match = search_results_match($filter, $viewerId, $profile, $diplomas);
    if ($match === null) {
        return null;
    }
    $contactsDb = shard_safe_db_name((string) DB_CONTACTS_DBNAME);
    $contactsTable = shard_contacts_table($viewerId);
    if ($contactsDb === null || $contactsTable === null) {
        return null;
    }
    $shard = '`' . $contactsDb . '`.`' . $contactsTable . '`';
    $central = '`' . $contactsDb . '`.`contacts`';
    $place = $filter['place'] ?? null;
    $distanceSelect = is_array($place) && ($place['mode'] ?? '') === 'hungary' ? 'd.distance' : '0';

    $selectTypes = '';
    $selectParams = array();
    $addSelect = static function (string $type, int|string $value) use (&$selectTypes, &$selectParams): void {
        $selectTypes .= $type;
        $selectParams[] = $value;
    };
    $flagSql = static function (string $expr) use ($addSelect, $viewerId): string {
        $addSelect('i', $viewerId);
        return $expr;
    };
    $seen = $flagSql('IF((SELECT COUNT(id) FROM event_log WHERE who = ? AND whom = m.id AND `what` = \'megnez\') > 0, 1, 0) AS seen');
    $seenMe = $flagSql('IF((SELECT COUNT(id) FROM event_log WHERE whom = ? AND who = m.id AND `what` = \'megnez\') > 0, 1, 0) AS seen_me');
    $wroteMe = $flagSql('IF((SELECT COUNT(id) FROM event_log WHERE whom = ? AND who = m.id AND `what` = \'levelet_ir\') > 0, 1, 0) AS wrote_me');
    $wrote = $flagSql('IF((SELECT COUNT(id) FROM event_log WHERE who = ? AND whom = m.id AND `what` = \'levelet_ir\') > 0, 1, 0) AS wrote');
    $favoriteOf = $flagSql('IF((SELECT COUNT(id) FROM ' . $central . ' WHERE owner_id = m.id AND contact_type = \'kedvenc\' AND contact_id = ?) > 0, 1, 0) AS favorite_of');
    $favorite = $flagSql('IF((SELECT COUNT(id) FROM ' . $shard . ' WHERE owner_id = ? AND contact_id = m.id AND contact_type = \'kedvenc\') > 0, 1, 0) AS favorite');

    $sort = (string) ($filter['sort'] ?? 'random');
    $orderTypes = '';
    $orderParams = array();
    if ($sort === 'name') {
        $order = 'ORDER BY m_name ASC';
    } elseif ($sort === 'last_login') {
        $order = 'ORDER BY md_last_login_time DESC';
    } elseif ($sort === 'age') {
        $order = 'ORDER BY md_birthday DESC';
    } elseif ($sort === 'distance') {
        $order = 'ORDER BY d_distance ASC';
    } elseif ($sort === 'registered') {
        $order = 'ORDER BY md_reg_time DESC';
    } else {
        $order = 'ORDER BY ev DESC, RAND(?)';
        $orderTypes = 'i';
        $orderParams[] = $seed > 0 ? $seed : 1;
    }

    $offset = max(0, $offset);
    $limit = max(1, $limit);
    $sql = 'SELECT SQL_CALC_FOUND_ROWS DISTINCT
        m.id AS user_id,
        m.name AS name,
        m.gender AS gender,
        EXTRACT(YEAR FROM (FROM_DAYS(TO_DAYS(NOW()) - TO_DAYS(md.birthday)))) AS age,
        city.nev AS city,
        IF(city.mn <> \'\', city.mn, CONCAT(city.nev, \'-i\')) AS city_adj,
        CASE WHEN ol.sess_member_id IS NOT NULL OR olmgw.sess_member_id IS NOT NULL THEN 1 ELSE 0 END AS is_online,
        IF(md.subscription_time > NOW(), 1, 0) AS is_vip,
        IF(md.subscription_time > NOW() AND md.pay_vipplus_mode = \'yes\', 1, 0) AS is_vip_plus,
        ' . $seen . ',
        ' . $seenMe . ',
        ' . $wroteMe . ',
        ' . $wrote . ',
        ' . $favorite . ',
        ' . $favoriteOf . ',
        EXTRACT(YEAR_MONTH FROM ml.last_login_time) AS ev,
        m.name AS m_name,
        md.birthday AS md_birthday,
        ml.last_login_time AS md_last_login_time,
        md.reg_time AS md_reg_time,
        ' . $distanceSelect . ' AS d_distance
        ' . $match['from'] . '
        ' . $order . '
        LIMIT ' . $offset . ', ' . $limit;

    $types = $selectTypes . $match['types'] . $orderTypes;
    $params = array_merge($selectParams, $match['params'], $orderParams);
    if (substr_count($sql, '?') !== count($params) || strlen($types) !== count($params)) {
        return null;
    }
    return array('sql' => $sql, 'types' => $types, 'params' => $params);
}

/**
 * Ugyanaz a szűrés, mint a lista, DISTINCT tagokra számolva.
 * Nincs sorrend, lapozás és kártya-allekérdezés. A SELECT a masteren fut.
 *
 * @param array<string, mixed> $filter
 * @param array<string, mixed> $profile
 * @return array{sql: string, types: string, params: list<int|string>}|null
 */
function search_results_count_query(array $filter, int $viewerId, array $profile, bool $diplomas): ?array
{
    $match = search_results_match($filter, $viewerId, $profile, $diplomas);
    if ($match === null) {
        return null;
    }
    $sql = 'SELECT COUNT(DISTINCT m.id) AS total ' . $match['from'];
    if (substr_count($sql, '?') !== count($match['params']) || strlen($match['types']) !== count($match['params'])) {
        return null;
    }
    return array('sql' => $sql, 'types' => $match['types'], 'params' => $match['params']);
}

/**
 * @param callable(string, int|string): void $add
 */
function search_results_matches_me_sql(array $profile, callable $add): string
{
    $sql = '';
    $male = trim((string) ($profile['md_sexuality_male'] ?? ''));
    $female = trim((string) ($profile['md_sexuality_female'] ?? ''));
    if ($male !== '' && $female !== '') {
        $sql .= "AND (
            CASE WHEN m.gender = ?
            THEN FIND_IN_SET(md.sexuality, ?) > 0
            ELSE FIND_IN_SET(md.sexuality, ?) > 0
            END
        ) ";
        $add('s', to_db_charset('férfi'));
        $add('s', to_db_charset($male));
        $add('s', to_db_charset($female));
    } elseif ($male !== '') {
        $sql .= "AND (
            CASE WHEN m.gender = ?
            THEN FIND_IN_SET(md.sexuality, ?) > 0
            END
        ) ";
        $add('s', to_db_charset('férfi'));
        $add('s', to_db_charset($male));
    } elseif ($female !== '') {
        $sql .= "AND (
            CASE WHEN m.gender <> ?
            THEN FIND_IN_SET(md.sexuality, ?) > 0
            END
        ) ";
        $add('s', to_db_charset('férfi'));
        $add('s', to_db_charset($female));
    }
    $minAge = (int) ($profile['md_min_age'] ?? 0);
    $maxAge = (int) ($profile['md_max_age'] ?? 0);
    if ($minAge > 0 && $maxAge > 0) {
        $sql .= 'AND NOW() BETWEEN DATE_ADD(md.birthday, INTERVAL ' . $minAge . ' YEAR) AND DATE_ADD(md.birthday, INTERVAL ' . ($maxAge + 1) . ' YEAR) ';
    }
    $build = trim((string) ($profile['md_s_build'] ?? ''));
    if ($build !== '') {
        $sql .= 'AND FIND_IN_SET(md.build, ?) > 0 ';
        $add('s', to_db_charset($build));
    }
    $minHeight = (int) ($profile['md_s_min_height'] ?? 0);
    $maxHeight = (int) ($profile['md_s_max_height'] ?? 0);
    if ($minHeight > 0 && $maxHeight > 0) {
        $sql .= 'AND md.height >= ' . $minHeight . ' AND md.height <= ' . $maxHeight . ' ';
    }
    $hair = trim((string) ($profile['md_s_hair_color'] ?? ''));
    if ($hair !== '') {
        $sql .= 'AND FIND_IN_SET(md.hair_color, ?) > 0 ';
        $add('s', to_db_charset($hair));
    }
    $eye = trim((string) ($profile['md_s_eye_color'] ?? ''));
    if ($eye !== '') {
        $sql .= 'AND FIND_IN_SET(md.eye_color, ?) > 0 ';
        $add('s', to_db_charset($eye));
    }
    return $sql;
}

/**
 * @param callable(string, int|string): void $add
 */
function search_results_i_match_sql(array $profile, callable $add): string
{
    $sql = '';
    $sexuality = (string) ($profile['md_sexuality'] ?? '');
    if ((string) ($profile['m_gender'] ?? '') === 'férfi') {
        $sql .= "AND (FIND_IN_SET(?, md.s_sexuality_male) > 0 OR md.s_sexuality_male = '') ";
    } else {
        $sql .= "AND (FIND_IN_SET(?, md.s_sexuality_female) > 0 OR md.s_sexuality_female = '') ";
    }
    $add('s', to_db_charset($sexuality));
    $age = (int) ($profile['md_age'] ?? 0);
    $height = (int) ($profile['md_height'] ?? 0);
    $sql .= 'AND ((md.min_age = 0 OR md.min_age <= ' . $age . ') AND (md.max_age = 0 OR md.max_age >= ' . $age . ')) ';
    $sql .= "AND (md.s_build = '' OR FIND_IN_SET(?, md.s_build) > 0) ";
    $add('s', to_db_charset((string) ($profile['md_build'] ?? '')));
    $sql .= 'AND ((md.s_min_height = 0 OR md.s_min_height <= ' . $height . ') AND (md.s_max_height = 0 OR md.s_max_height >= ' . $height . ')) ';
    $sql .= "AND (md.s_hair_color = '' OR FIND_IN_SET(?, md.s_hair_color) > 0) ";
    $add('s', to_db_charset((string) ($profile['md_hair_color'] ?? '')));
    $sql .= "AND (md.s_eye_color = '' OR FIND_IN_SET(?, md.s_eye_color) > 0) ";
    $add('s', to_db_charset((string) ($profile['md_eye_color'] ?? '')));
    return $sql;
}

function search_results_api_gender(string $utf8): ?string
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
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function search_results_card(array $row, ?int $photoId, int $photoCount): array
{
    $userId = (int) ($row['user_id'] ?? 0);
    $subscription = 'free';
    if ((int) ($row['is_vip_plus'] ?? 0) === 1) {
        $subscription = 'vip_plus';
    } elseif ((int) ($row['is_vip'] ?? 0) === 1) {
        $subscription = 'vip';
    }
    $photo = photo_missing_url();
    $large = photo_missing_url();
    $suffix = shard_photos_suffix($userId);
    if ($photoId !== null && $photoId > 0 && $suffix !== null) {
        $photo = photo_file_url($suffix, $photoId, 'thumb250');
        $large = photo_file_url($suffix, $photoId, 'thumb400');
    } else {
        $photoCount = 0;
    }
    $age = $row['age'] ?? null;
    return array(
        'user_id' => $userId,
        'name' => from_db_charset((string) ($row['name'] ?? '')),
        'gender' => search_results_api_gender(from_db_charset((string) ($row['gender'] ?? ''))),
        'age' => is_numeric($age) ? (int) $age : null,
        'city' => from_db_charset((string) ($row['city'] ?? '')),
        'city_adj' => from_db_charset((string) ($row['city_adj'] ?? '')),
        'online' => (int) ($row['is_online'] ?? 0) === 1,
        'subscription' => $subscription,
        'photo' => $photo,
        'photo_large' => $large,
        'photo_count' => $photoCount,
        'seen' => (int) ($row['seen'] ?? 0) === 1,
        'seen_me' => (int) ($row['seen_me'] ?? 0) === 1,
        'wrote_me' => (int) ($row['wrote_me'] ?? 0) === 1,
        'wrote' => (int) ($row['wrote'] ?? 0) === 1,
        'favorite' => (int) ($row['favorite'] ?? 0) === 1,
        'favorite_of' => (int) ($row['favorite_of'] ?? 0) === 1,
    );
}

/**
 * A 2020-as POST alak, hogy a web és ez a végpont is olvassa.
 *
 * @return array<string, int|string>
 */
function search_results_export_post(array $filter): array
{
    $post = array('ver' => 2020, 'orderby' => search_results_orderby((string) ($filter['sort'] ?? 'random')));
    if (is_array($filter['age'] ?? null)) {
        $post['chk_age'] = 'on';
        $post['age'] = (int) $filter['age'][0] . ',' . (int) $filter['age'][1];
    }
    if (is_array($filter['height'] ?? null)) {
        $post['chk_height'] = 'on';
        $post['height'] = (int) $filter['height'][0] . ',' . (int) $filter['height'][1];
    }
    if (($filter['gender'] ?? '') !== '' || ($filter['sexuality'] ?? '') !== '') {
        $post['chk_sexuality'] = 'on';
        $post['gender'] = (string) ($filter['gender'] ?? '');
        $post['sexuality'] = (string) ($filter['sexuality'] ?? '');
    }
    $place = $filter['place'] ?? null;
    if (is_array($place) && ($place['mode'] ?? '') !== 'abroad') {
        $post['chk_residence'] = 'on';
        $post['continent'] = (string) (int) ($place['continent'] ?? 0);
        $post['county'] = (string) (int) ($place['county'] ?? 0);
        $post['city'] = (string) (int) ($place['city'] ?? 0);
        $post['distance'] = (string) (int) ($place['distance'] ?? 0);
    }
    $reverse = array(
        'matches_me' => 'chk_megfelel_neked',
        'i_match' => 'chk_megfelelsz_neki',
        'online' => 'chk_epp_belepett',
        'diploma' => 'chk_diplomas',
        'photo' => 'chk_fenykeppel',
        'nonsmoker' => 'chk_nemdohanyzo',
        'favorite' => 'chk_kedvencem',
        'favorite_of' => 'chk_kedvence_vagyok',
        'corresponded' => 'chk_leveleztunk',
        'not_corresponded' => 'chk_nem_leveleztunk',
        'seen' => 'chk_lattam',
        'not_seen' => 'chk_nem_lattam',
        'seen_me' => 'chk_latott',
        'not_seen_me' => 'chk_nem_latott',
        'uninteresting' => 'chk_erdektelen',
        'birthday' => 'chk_szuletesnapos',
        'newbie' => 'chk_ujonc',
        'callable' => 'chk_felhivhato',
        'personality' => 'chk_ps_1',
        'vip_member' => 'chk_vip_tag',
    );
    foreach ($reverse as $flag => $key) {
        if (!empty($filter['flags'][$flag])) {
            $post[$key] = 'on';
        }
    }
    $lists = is_array($filter['lists'] ?? null) ? $filter['lists'] : array();
    foreach ($lists as $column => $values) {
        if (!is_string($column) || !is_array($values) || $values === array()) {
            continue;
        }
        if (!in_array($column, search_results_list_columns(), true)) {
            continue;
        }
        $post['chk_' . $column] = 'on';
        $index = 1;
        $prefix = $column === 'children' ? 's_children_' : 'chk_' . $column . '_';
        foreach ($values as $value) {
            $post[$prefix . $index] = (string) $value;
            $index++;
        }
    }
    $groups = is_array($filter['children_groups'] ?? null) ? $filter['children_groups'] : array();
    if (!empty($groups['may']) || !empty($groups['not_with']) || !empty($groups['none']) || isset($lists['children'])) {
        $post['chk_children'] = 'on';
    }
    if (!empty($groups['may'])) {
        $post['chk_children_1'] = 'lehetnek';
    }
    if (!empty($groups['not_with'])) {
        $post['chk_children_2'] = 'ne vele éljenek';
    }
    if (!empty($groups['none'])) {
        $post['chk_children_3'] = 'nem lehetnek';
    }
    if (!empty($filter['alcohol_none'])) {
        $post['chk_alkohol'] = 'on';
        $post['chk_alkohol_2'] = 'nem ihat';
    }
    return $post;
}

function search_results_store_vars(array $filter): string
{
    $stored = array();
    foreach (search_results_export_post($filter) as $key => $value) {
        $stored[$key] = is_string($value) ? to_db_charset($value) : $value;
    }
    return serialize($stored);
}

function search_results_client_text(string $stored): string
{
    return str_replace(array('&#337;', '&#369;'), array('ő', 'ű'), $stored);
}

/** A séma szerinti tárolt értékből az űrlap felirata. */
function search_results_client_label(string $column, string $stored): string
{
    $text = search_results_client_text($stored);
    if ($column === 'marital_status' && ($text === 'hajadon / nőtlen' || $text === 'hajadon' || $text === 'nőtlen')) {
        return 'Egyedülálló';
    }
    if ($text === '') {
        return '';
    }
    return ucfirst($text);
}

/**
 * A feloldott belső szűrő abban a JSON-ban, amit a kliens search_id nélkül küldene.
 * A nem VIP jelzők itt még benne vannak. A search_id, a lap, a sorrend és a member_id nem.
 *
 * @param array<string, mixed> $filter
 * @return array<string, mixed>
 */
function search_results_client_filter(array $filter): array
{
    $age = is_array($filter['age'] ?? null) ? $filter['age'] : array(18, 99);
    $out = array(
        'age' => array('min' => (int) $age[0], 'max' => (int) $age[1]),
    );
    if (is_array($filter['height'] ?? null)) {
        $out['height'] = array('min' => (int) $filter['height'][0], 'max' => (int) $filter['height'][1]);
    }
    $gender = (string) ($filter['gender'] ?? '');
    if ($gender === 'férfi') {
        $out['gender'] = 'male';
    } elseif ($gender === 'nő') {
        $out['gender'] = 'female';
    }
    $sexuality = array(
        'heteroszexuális' => 'heterosexual',
        'homoszexuális' => 'homosexual',
        'biszexuális' => 'bisexual',
    );
    $sex = (string) ($filter['sexuality'] ?? '');
    if (isset($sexuality[$sex])) {
        $out['sexuality'] = $sexuality[$sex];
    }
    $place = $filter['place'] ?? null;
    if (is_array($place) && ($place['mode'] ?? '') !== 'abroad' && ($place['mode'] ?? '') !== '') {
        $residence = array(
            'continent' => (int) ($place['continent'] ?? 0),
            'county' => (int) ($place['county'] ?? 0),
            'city' => (int) ($place['city'] ?? 0),
        );
        if (($place['mode'] ?? '') === 'hungary') {
            $residence['distance'] = (int) ($place['distance'] ?? 0);
        }
        $out['residence'] = $residence;
    }
    $listColumns = array('eye_color', 'hair_color', 'marital_status', 'zodiac', 'children_want', 'job_type', 'humor');
    $lists = is_array($filter['lists'] ?? null) ? $filter['lists'] : array();
    foreach ($listColumns as $column) {
        $values = $lists[$column] ?? null;
        if (!is_array($values) || $values === array()) {
            continue;
        }
        $labels = array();
        foreach ($values as $value) {
            $label = search_results_client_label($column, (string) $value);
            if ($label !== '' && !in_array($label, $labels, true)) {
                $labels[] = $label;
            }
        }
        if ($labels !== array()) {
            $out[$column] = $labels;
        }
    }
    $children = array();
    $groups = is_array($filter['children_groups'] ?? null) ? $filter['children_groups'] : array();
    if (!empty($groups['may'])) {
        $children[] = 'lehetnek';
    }
    if (!empty($groups['not_with'])) {
        $children[] = 'ne vele éljenek';
    }
    if (!empty($groups['none'])) {
        $children[] = 'nem lehetnek';
    }
    foreach ($lists['children'] ?? array() as $value) {
        $label = search_results_client_text((string) $value);
        if ($label !== '' && !in_array($label, $children, true)) {
            $children[] = $label;
        }
    }
    if ($children !== array()) {
        $out['children'] = $children;
    }
    if (!empty($filter['alcohol_none'])) {
        $out['alcohol'] = 'nem ihat';
    }
    $flagKeys = array(
        'matches_me', 'i_match', 'online', 'diploma', 'photo', 'nonsmoker',
        'favorite', 'favorite_of', 'uninteresting', 'seen_me', 'not_seen_me',
        'corresponded', 'not_corresponded', 'seen', 'not_seen', 'birthday',
        'newbie', 'callable', 'personality',
    );
    $flags = is_array($filter['flags'] ?? null) ? $filter['flags'] : array();
    foreach ($flagKeys as $flag) {
        if (!empty($flags[$flag])) {
            $out[$flag] = true;
        }
    }
    return $out;
}

function search_results_fail(string $step, int $errno = 0): never
{
    app_log('search_results', $step . ($errno !== 0 ? ' errno=' . $errno : ''));
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/** A from_N join is a masteren fut. A régi jelölés a hívó bool. */
function search_results_on_slave(string $sql): bool
{
    return !str_contains($sql, '`.`from_');
}

/**
 * @param list<int|string> $params
 * @return array{rows: list<array<string, mixed>>, total: int}
 */
function search_results_select(string $sql, string $types, array $params, bool $slave = true): array
{
    $db = $slave ? db(true) : db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        search_results_fail('select prepare', (int) $db->errno);
    }
    if ($types !== '' && (!messages_search_bind($stmt, $types, $params) || !$stmt->execute())) {
        $errno = (int) $stmt->errno;
        $stmt->close();
        search_results_fail('select exec', $errno);
    }
    if ($types === '' && !$stmt->execute()) {
        $errno = (int) $stmt->errno;
        $stmt->close();
        search_results_fail('select exec', $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = (int) $stmt->errno;
        $stmt->close();
        search_results_fail('select result', $errno);
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();

    $found = $db->query('SELECT FOUND_ROWS() AS found_rows');
    if ($found === false) {
        search_results_fail('found rows', (int) $db->errno);
    }
    $count = $found->fetch_assoc();
    $found->free();
    return array('rows' => $rows, 'total' => (int) ($count['found_rows'] ?? 0));
}

/**
 * @return array{id: int, county: int}|null|false
 */
function search_results_city_by_id(int $id): array|null|false
{
    $db = db();
    $stmt = $db->prepare('SELECT id, megye FROM city WHERE id = ?');
    if ($stmt === false) {
        return false;
    }
    $types = 'i';
    $values = array($id);
    if (!messages_search_bind($stmt, $types, $values) || !$stmt->execute()) {
        $stmt->close();
        return false;
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $stmt->close();
        return false;
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    if (!is_array($row)) {
        return null;
    }
    return array('id' => (int) $row['id'], 'county' => (int) $row['megye']);
}

/**
 * @return array{id: int, county: int}|null|false
 */
function search_results_city_by_name(string $name, ?int $county): array|null|false
{
    $name = trim($name);
    if ($name === '') {
        return null;
    }
    $db = db(true);
    if ($county === null) {
        $sql = 'SELECT id, megye FROM city WHERE nev = ? ORDER BY id LIMIT 1';
        $types = 's';
        $values = array(to_db_charset($name));
    } else {
        $sql = 'SELECT id, megye FROM city WHERE nev = ? AND megye = ? ORDER BY id LIMIT 1';
        $types = 'si';
        $values = array(to_db_charset($name), $county);
    }
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        return false;
    }
    if (!messages_search_bind($stmt, $types, $values) || !$stmt->execute()) {
        $stmt->close();
        return false;
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $stmt->close();
        return false;
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    if (!is_array($row)) {
        return null;
    }
    return array('id' => (int) $row['id'], 'county' => (int) $row['megye']);
}

function search_results_resolve(array $filter, int $residenceId, int $county): array
{
    $filter = search_results_resolve_local($filter, $residenceId, $county);
    $resolve = $filter['resolve'] ?? null;
    if (!is_array($resolve)) {
        return $filter;
    }
    $kind = (string) ($resolve['kind'] ?? '');
    $distance = (int) ($resolve['distance'] ?? 0);
    if ($kind === 'name') {
        $split = search_results_split_place_name((string) ($resolve['name'] ?? ''));
        if ($split['invalid_county'] || $split['city'] === '') {
            $filter['place'] = null;
        } else {
            $row = search_results_city_by_name($split['city'], $split['county']);
            if ($row === false) {
                search_results_fail('city name');
            }
            $filter['place'] = is_array($row)
                ? search_results_place_from_city($row['id'], $row['county'], $distance)
                : null;
        }
    } elseif ($kind === 'id') {
        $row = search_results_city_by_id((int) ($resolve['id'] ?? 0));
        if ($row === false) {
            search_results_fail('city id');
        }
        $filter['place'] = is_array($row)
            ? search_results_place_from_city($row['id'], $row['county'], $distance)
            : null;
    }
    $filter['resolve'] = null;
    return $filter;
}

/**
 * @param list<int> $partnerIds
 * @return array<int, array{photo_id: int|null, count: int}>
 */
function search_results_photo_map(int $viewerId, array $partnerIds): array
{
    $partnerIds = array_values(array_unique(array_filter(
        array_map(static fn (int $id): int => $id, $partnerIds),
        static fn (int $id): bool => $id > 0
    )));
    $map = array();
    foreach ($partnerIds as $partnerId) {
        $map[$partnerId] = array('photo_id' => null, 'count' => 0);
    }
    if ($partnerIds === array()) {
        return $map;
    }
    $contactsDb = shard_safe_db_name((string) DB_CONTACTS_DBNAME);
    $photosDb = shard_safe_db_name((string) DB_PHOTOS_DBNAME);
    if ($contactsDb === null || $photosDb === null) {
        search_results_fail('photo db');
    }
    $favorites = messages_search_favorite_ids($viewerId, $contactsDb, $partnerIds, true);
    $byShard = array();
    foreach ($partnerIds as $partnerId) {
        $table = shard_photos_table($partnerId);
        if ($table === null) {
            continue;
        }
        $byShard[$table][] = $partnerId;
    }
    foreach ($byShard as $table => $owners) {
        $favoriteOwners = array();
        foreach ($owners as $ownerId) {
            if (isset($favorites[$ownerId])) {
                $favoriteOwners[] = $ownerId;
            }
        }
        $sql = messages_search_profile_photo_sql($photosDb, $table, count($owners), count($favoriteOwners));
        $values = $favoriteOwners === array() ? $owners : array_merge($owners, $favoriteOwners);
        $stmt = db(true)->prepare($sql);
        if ($stmt === false) {
            search_results_fail('photo prepare', (int) db(true)->errno);
        }
        $bindTypes = str_repeat('i', count($values));
        if (!messages_search_bind($stmt, $bindTypes, $values) || !$stmt->execute()) {
            $errno = (int) $stmt->errno;
            $stmt->close();
            search_results_fail('photo exec', $errno);
        }
        $result = $stmt->get_result();
        if ($result === false) {
            $errno = (int) $stmt->errno;
            $stmt->close();
            search_results_fail('photo result', $errno);
        }
        while ($row = $result->fetch_assoc()) {
            $owner = (int) $row['owner_id'];
            if (!isset($map[$owner])) {
                continue;
            }
            $map[$owner]['count']++;
            if ($map[$owner]['photo_id'] === null) {
                $map[$owner]['photo_id'] = (int) $row['id'];
            }
        }
        $stmt->close();
    }
    return $map;
}

function search_results_insert_id(): int
{
    return (int) db()->insert_id;
}

/**
 * @param list<int|string> $params
 */
function search_results_master(string $sql, string $types, array $params, string $step): void
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        search_results_fail($step . ' prepare', (int) $db->errno);
    }
    if ($types !== '' && !messages_search_bind($stmt, $types, $params)) {
        $stmt->close();
        search_results_fail($step . ' bind');
    }
    if (!$stmt->execute()) {
        $errno = (int) $stmt->errno;
        $stmt->close();
        search_results_fail($step . ' exec', $errno);
    }
    $stmt->close();
}

function search_results_replace_auto(int $memberId, string $vars, int $page): int
{
    search_results_master(
        'DELETE FROM saved_searches WHERE member_id = ? AND type = \'auto\'',
        'i',
        array($memberId),
        'auto delete'
    );
    search_results_master(
        'INSERT INTO saved_searches (vars, member_id, name, type, page, search_date) VALUES (?, ?, ?, \'auto\', ?, NOW())',
        'sisi',
        array($vars, $memberId, to_db_charset('Előző keresésem'), $page),
        'auto insert'
    );
    return search_results_insert_id();
}

function search_results_save_hand(int $memberId, string $vars, string $name, int $page): int
{
    $storedName = to_db_charset($name);
    search_results_master(
        'DELETE FROM saved_searches WHERE member_id = ? AND type = \'hand\' AND vars = ?',
        'is',
        array($memberId, $vars),
        'hand vars'
    );
    search_results_master(
        'DELETE FROM saved_searches WHERE member_id = ? AND name = ?',
        'is',
        array($memberId, $storedName),
        'hand name'
    );
    search_results_master(
        'INSERT INTO saved_searches (vars, member_id, name, type, page, search_date) VALUES (?, ?, ?, \'hand\', ?, NOW())',
        'sisi',
        array($vars, $memberId, $storedName, $page),
        'hand insert'
    );
    return search_results_insert_id();
}

function search_results_write_search_log(int $memberId, array $filter): void
{
    $logsDb = shard_safe_db_name((string) DB_LOGS_DBNAME);
    if ($logsDb === null) {
        app_log('search_results', 'search_log db member=' . $memberId);
        return;
    }
    $age = is_array($filter['age'] ?? null) ? $filter['age'] : array(0, 0);
    $height = is_array($filter['height'] ?? null) ? $filter['height'] : array(0, 0);
    $weight = array(0, 0);
    $logGender = 'mindegy';
    if (($filter['gender'] ?? '') === 'férfi') {
        $logGender = 'f';
    } elseif (($filter['gender'] ?? '') === 'nő') {
        $logGender = 'n';
    }
    $sexuality = (string) ($filter['sexuality'] ?? '');
    if (!in_array($sexuality, array('heteroszexuális', 'biszexuális', 'homoszexuális'), true)) {
        $sexuality = 'mindegy';
    }
    $place = $filter['place'] ?? null;
    $residence = 0;
    $distance = 0;
    if (is_array($place)) {
        $distance = (int) ($place['distance'] ?? 0);
        $mode = (string) ($place['mode'] ?? '');
        if ($mode === 'hungary') {
            $residence = (int) ($place['city'] ?? 0);
        } elseif ($mode === 'europe_band' || $mode === 'europe_all' || $mode === 'europe_other') {
            $residence = (int) ($place['county'] ?? 0);
        } elseif ($mode === 'continent') {
            $residence = (int) ($place['continent'] ?? 0);
        }
    }
    $sql = 'INSERT INTO `' . $logsDb . '`.search_log
        (member_id, min_age, max_age, gender, pic, photo, searchdate, search_type,
         min_weight, max_weight, min_height, max_height, sexuality, residence_distance, residence)
        VALUES (?, ?, ?, ?, ?, \'album\', NOW(), \'2020\', ?, ?, ?, ?, ?, ?, ?)';
    $params = array(
        $memberId,
        (int) $age[0],
        (int) $age[1],
        $logGender,
        !empty($filter['flags']['photo']) ? 'yes' : 'no',
        (int) $weight[0],
        (int) $weight[1],
        (int) $height[0],
        (int) $height[1],
        to_db_charset($sexuality),
        $distance,
        $residence,
    );
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false || !messages_search_bind($stmt, 'iiissiiiisii', $params) || !$stmt->execute()) {
        $errno = $stmt === false ? (int) $db->errno : (int) $stmt->errno;
        if ($stmt !== false) {
            $stmt->close();
        }
        app_log('search_results', 'search_log member=' . $memberId . ' errno=' . $errno);
        return;
    }
    $stmt->close();
}

/**
 * @param list<int> $userIds
 */
function search_results_write_matches_log(array $userIds, int $offset): void
{
    if ($userIds === array()) {
        return;
    }
    $logsDb = shard_safe_db_name((string) DB_LOGS_DBNAME);
    if ($logsDb === null) {
        app_log('search_results', 'matches_log db');
        return;
    }
    $marks = array();
    $types = '';
    $params = array();
    $place = $offset;
    foreach ($userIds as $userId) {
        $place++;
        $marks[] = '(?, ?, CURDATE())';
        $types .= 'ii';
        $params[] = $userId;
        $params[] = $place;
    }
    $sql = 'INSERT INTO `' . $logsDb . '`.search_matches_log (`who`, `place`, `showndate`) VALUES ' . implode(', ', $marks);
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false || !messages_search_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt === false ? (int) $db->errno : (int) $stmt->errno;
        if ($stmt !== false) {
            $stmt->close();
        }
        app_log('search_results', 'matches_log errno=' . $errno);
        return;
    }
    $stmt->close();
}

function search_results_order_seed(): int
{
    $seed = isset($_SESSION['search_order_rand']) ? (int) $_SESSION['search_order_rand'] : 0;
    if ($seed < 1 || $seed > 2147483646) {
        $seed = random_int(1, 2147483646);
    }
    $_SESSION['search_order_rand'] = $seed;
    return $seed;
}

/**
 * @return array<string, mixed>|null
 */
function search_results_load_saved(int $memberId, int $savedId): ?array
{
    $db = db();
    $stmt = $db->prepare('SELECT vars, page FROM saved_searches WHERE id = ? AND member_id = ?');
    if ($stmt === false) {
        search_results_fail('saved prepare', (int) $db->errno);
    }
    $values = array($savedId, $memberId);
    if (!messages_search_bind($stmt, 'ii', $values) || !$stmt->execute()) {
        $errno = (int) $stmt->errno;
        $stmt->close();
        search_results_fail('saved exec', $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = (int) $stmt->errno;
        $stmt->close();
        search_results_fail('saved result', $errno);
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    if (!is_array($row)) {
        return null;
    }
    $raw = $row['vars'];
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    $vars = @unserialize($raw, array('allowed_classes' => false));
    if (!is_array($vars) || array_key_exists('member_id_to_load', $vars)) {
        return null;
    }
    $page = (int) ($row['page'] ?? 1);
    if ($page < 1) {
        $page = 1;
    }
    if ($page > SEARCH_RESULTS_MAX_PAGE) {
        $page = SEARCH_RESULTS_MAX_PAGE;
    }
    return array('filter' => search_results_filter_from_vars($vars), 'page' => $page);
}

function search_results_body(): array
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        // A {} üres tömb, és az array_is_list azt listának látja. Az üres kérés a -2.
        if (!is_array($decoded) || (array_is_list($decoded) && $decoded !== array())) {
            json_response(array('success' => false, 'error' => 'Érvénytelen kérés'), 400);
        }
        return $decoded;
    }
    return is_array($_POST) ? $_POST : array();
}

/**
 * @param array<string, mixed> $profile
 * @param array<string, mixed> $body
 * @return array<string, mixed>
 */
/**
 * A lista és a találatszám ugyanerre a feloldott, őrzött szűrőre fut.
 *
 * @param array<string, mixed> $profile
 * @param array<string, mixed> $body
 * @return array{filter: array<string, mixed>, page: int, preset_id: int|null, saved_id: int|null, client_filter: array<string, mixed>, mode: string, save_name: string|null}
 */
function search_results_prepare(int $memberId, array $profile, int $county, bool $vip, array $body): array
{
    $intent = search_results_intent($body);
    if (isset($intent['error'])) {
        json_response(array('success' => false, 'error' => $intent['error']), (int) $intent['status']);
    }

    $presetId = null;
    $savedId = null;
    $page = $intent['page'] ?? null;
    if ($intent['mode'] === 'preset') {
        $presetId = (int) $intent['preset'];
        $filter = search_results_preset($presetId, $profile, $county);
        if ($filter === null) {
            json_response(array('success' => false, 'error' => 'Érvénytelen keresés'), 400);
        }
        if ($page === null) {
            $page = 1;
        }
    } elseif ($intent['mode'] === 'saved') {
        $savedId = (int) $intent['saved_id'];
        $loaded = search_results_load_saved($memberId, $savedId);
        if ($loaded === null) {
            json_response(array('success' => false, 'error' => 'saved_search_invalid'), 404);
        }
        $filter = $loaded['filter'];
        if ($page === null) {
            $page = (int) $loaded['page'];
        }
    } else {
        $filter = $intent['filter'];
        if ($page === null) {
            $page = 1;
        }
    }

    $filter['sort'] = $intent['sort'] !== null ? (string) $intent['sort'] : (string) ($filter['sort'] ?? 'random');
    $shownFlags = is_array($filter['flags'] ?? null) ? $filter['flags'] : search_results_flags();
    $guarded = search_results_guard($filter, $vip, $presetId);
    if (isset($guarded['error'])) {
        json_response(array('success' => false, 'error' => $guarded['error']), (int) $guarded['status']);
    }
    $filter = search_results_resolve($guarded['filter'], (int) ($profile['md_residence2'] ?? 0), $county);
    $shown = $filter;
    $shown['flags'] = $shownFlags;

    return array(
        'filter' => $filter,
        'page' => (int) $page,
        'preset_id' => $presetId,
        'saved_id' => $savedId,
        'client_filter' => search_results_client_filter($shown),
        'mode' => (string) $intent['mode'],
        'save_name' => $intent['save_name'],
    );
}

function search_results_count_fail(string $step, int $errno = 0): never
{
    app_log('search_count', $step . ($errno !== 0 ? ' errno=' . $errno : ''));
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * @param list<int|string> $params
 */
function search_results_count_select(string $sql, string $types, array $params, bool $slave = true): int
{
    if ($slave) {
        $db = db(true);
    } else {
        $db = db();
    }
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        search_results_count_fail('count prepare', (int) $db->errno);
    }
    if ($types !== '' && (!messages_search_bind($stmt, $types, $params) || !$stmt->execute())) {
        $errno = (int) $stmt->errno;
        $stmt->close();
        search_results_count_fail('count exec', $errno);
    }
    if ($types === '' && !$stmt->execute()) {
        $errno = (int) $stmt->errno;
        $stmt->close();
        search_results_count_fail('count exec', $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = (int) $stmt->errno;
        $stmt->close();
        search_results_count_fail('count result', $errno);
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    return (int) ($row['total'] ?? 0);
}

/**
 * @param array<string, mixed> $profile
 * @param array<string, mixed> $body
 * @return array{success: true, total: int}
 */
function search_results_count_for_member(int $memberId, array $profile, int $county, bool $vip, bool $diplomas, array $body): array
{
    $ready = search_results_prepare($memberId, $profile, $county, $vip, $body);
    $built = search_results_count_query($ready['filter'], $memberId, $profile, $diplomas);
    if ($built === null) {
        search_results_count_fail('query');
    }
    return array(
        'success' => true,
        'total' => search_results_count_select($built['sql'], $built['types'], $built['params'], search_results_on_slave($built['sql'])),
    );
}

function search_results_for_member(int $memberId, array $profile, int $county, bool $vip, bool $diplomas, array $body): array
{
    $ready = search_results_prepare($memberId, $profile, $county, $vip, $body);
    $filter = $ready['filter'];
    $page = $ready['page'];
    $pageSize = search_results_page_size($body);
    $seed = $filter['sort'] === 'random' ? search_results_order_seed() : 1;
    $built = search_results_query(
        $filter,
        $memberId,
        $profile,
        $diplomas,
        $seed,
        ((int) $page - 1) * $pageSize,
        $pageSize
    );
    if ($built === null) {
        search_results_fail('query');
    }
    $selected = search_results_select($built['sql'], $built['types'], $built['params'], search_results_on_slave($built['sql']));
    $ids = array();
    foreach ($selected['rows'] as $row) {
        $ids[] = (int) $row['user_id'];
    }
    $photos = search_results_photo_map($memberId, $ids);
    $results = array();
    foreach ($selected['rows'] as $row) {
        $userId = (int) $row['user_id'];
        $photo = $photos[$userId] ?? array('photo_id' => null, 'count' => 0);
        $results[] = search_results_card($row, $photo['photo_id'], (int) $photo['count']);
    }

    $previousId = null;
    $namedId = null;
    $namedName = null;
    if ($ready['mode'] === 'custom') {
        $vars = search_results_store_vars($filter);
        $saveName = $ready['save_name'];
        if (is_string($saveName) && $saveName !== '') {
            $namedId = search_results_save_hand($memberId, $vars, $saveName, (int) $page);
            $namedName = $saveName;
        }
        $previousId = search_results_replace_auto($memberId, $vars, (int) $page);
    }

    if ((int) $page === 1 && $selected['total'] > 0) {
        search_results_write_search_log($memberId, $filter);
    }
    if ((int) $page <= 10 && $ids !== array()) {
        search_results_write_matches_log($ids, ((int) $page - 1) * $pageSize);
    }

    $responseId = $ready['preset_id'] ?? $ready['saved_id'];
    return array(
        'success' => true,
        'total' => $selected['total'],
        'page' => (int) $page,
        'page_size' => $pageSize,
        'search_id' => $responseId,
        'previous_id' => $previousId,
        'saved_id' => $namedId,
        'saved_name' => $namedName,
        'filter' => $ready['client_filter'],
        'results' => $results,
    );
}
