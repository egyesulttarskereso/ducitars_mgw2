<?php
/**
 * Keresés találati lista adatbázis nélkül: preset, mentett vars, SQL.
 *
 * Futtatás: php tests/search_results.test.php
 */

if (getenv('DB_NAME') === false || getenv('DB_NAME') === '') {
    putenv('DB_NAME=ducitars');
}
if (getenv('DB_DISTANCES_DBNAME') === false || getenv('DB_DISTANCES_DBNAME') === '') {
    putenv('DB_DISTANCES_DBNAME=parom_distances');
}
if (getenv('DB_PHOTOS_DBNAME') === false || getenv('DB_PHOTOS_DBNAME') === '') {
    putenv('DB_PHOTOS_DBNAME=ducitars_photos');
}
if (getenv('DB_LOGS_DBNAME') === false || getenv('DB_LOGS_DBNAME') === '') {
    putenv('DB_LOGS_DBNAME=ducitars_logs');
}

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/search_results.php';

$failures = 0;

function check(string $label, bool $condition, int &$failures, string $detail = ''): void
{
    if ($condition) {
        echo "PASS: $label\n";
    } else {
        echo "FAIL: $label" . ($detail !== '' ? " ($detail)" : '') . "\n";
        $failures++;
    }
}

function profile_bi(): array
{
    return array(
        'm_gender' => 'férfi',
        'md_sexuality' => 'biszexuális',
        'md_min_age' => 0,
        'md_max_age' => 0,
        'md_s_min_age' => 1,
        'md_s_max_age' => 2,
        'md_s_min_height' => 0,
        'md_s_max_height' => 0,
        'md_s_min_weight' => 0,
        'md_s_max_weight' => 0,
        'md_residence2' => 120,
    );
}

function profile_hetero_woman(): array
{
    return array(
        'm_gender' => 'nő',
        'md_sexuality' => 'heteroszexuális',
        'md_min_age' => 30,
        'md_max_age' => 40,
        'md_s_min_age' => 1,
        'md_s_max_age' => 2,
        'md_s_min_height' => 160,
        'md_s_max_height' => 180,
        'md_s_min_weight' => 50,
        'md_s_max_weight' => 70,
        'md_residence2' => 80,
    );
}

function query_of(array $filter, int $viewer = 1234567, array $profile = array()): array
{
    $built = search_results_query($filter, $viewer, $profile, false, 42, 0, 20);
    if ($built === null) {
        return array('sql' => '', 'types' => '', 'params' => array());
    }
    return $built;
}

$bi = search_results_preset(-3, profile_bi(), 14);
check('bi nem ures', $bi !== null && $bi['gender'] === '', $failures);
check('bi orientacio', $bi !== null && $bi['sexuality'] === 'biszexuális', $failures);
check('bi nulla kor', $bi !== null && $bi['age'] === array(18, 99), $failures);
check('bi nulla magassag', $bi !== null && $bi['height'] === array(100, 250), $failures);
check('bi 30 km', $bi !== null && is_array($bi['place']) && $bi['place']['distance'] === 30 && $bi['place']['city'] === 120, $failures);
check('bi megfelel', $bi !== null && $bi['flags']['matches_me'] === true, $failures);

$none = search_results_preset(-2, array('m_gender' => '', 'md_sexuality' => 'heteroszexuális', 'md_residence2' => 10), 1);
check('ismeretlen nem nem szur', $none !== null && $none['gender'] === '' && $none['sexuality'] === '', $failures);

$offer = search_results_preset(-2, profile_hetero_woman(), 5);
check('ajanlott 50 km', $offer !== null && is_array($offer['place']) && $offer['place']['distance'] === 50 && $offer['place']['city'] === 501, $failures);
check('ajanlott nem megfelel', $offer !== null && $offer['flags']['matches_me'] === false, $failures);
check('ajanlott hetero ferfi', $offer !== null && $offer['gender'] === 'férfi' && $offer['sexuality'] === 'heteroszexuális', $failures);

$seekMe = search_results_preset(-4, profile_hetero_woman(), 5);
check('4-es kor a min_age', $seekMe !== null && $seekMe['age'] === array(30, 40), $failures);
check('4-es nincs lakhely', $seekMe !== null && $seekMe['place'] === null, $failures);
check('4-es megfelelek', $seekMe !== null && $seekMe['flags']['i_match'] === true, $failures);

$both = search_results_preset(-5, profile_hetero_woman(), 14);
check('5-os mindket jelzo', $both !== null && $both['flags']['matches_me'] && $both['flags']['i_match'], $failures);

$seen = search_results_preset(-6, profile_bi(), 14);
check('6-os latott es nem lattam', $seen !== null && $seen['flags']['seen_me'] && $seen['flags']['not_seen'] && $seen['place'] === null, $failures);
check('6-os teljes sav', $seen !== null && $seen['height'] === array(100, 250), $failures);

$notSeen = search_results_preset(-8, profile_hetero_woman(), 14);
check('8-as nem lattam, megfelel nelkul', $notSeen !== null && $notSeen['flags']['not_seen'] && $notSeen['flags']['matches_me'] === false, $failures);
check('8-as 30 km', $notSeen !== null && is_array($notSeen['place']) && $notSeen['place']['distance'] === 30, $failures);

$mail = search_results_preset(-10, profile_bi(), 14);
check('10-es nem leveleztunk', $mail !== null && $mail['flags']['not_corresponded'] && $mail['flags']['seen'] === false, $failures);
check('10-es megfelel', $mail !== null && $mail['flags']['matches_me'] === true, $failures);

$vipGate = search_results_guard($seen ?? search_results_blank(), false, -6);
check('6-os nem VIP', isset($vipGate['error']) && $vipGate['error'] === 'vip_required' && $vipGate['status'] === 403, $failures);
$vipOk = search_results_guard($seen ?? search_results_blank(), true, -6);
check('6-os VIP mehet', isset($vipOk['filter']) && $vipOk['filter']['flags']['seen_me'] === true, $failures);

$custom = search_results_blank();
$custom['flags']['seen_me'] = true;
$custom['flags']['personality'] = true;
$custom['sort'] = 'name';
$stripped = search_results_guard($custom, false, null);
check('nem VIP sorrend', isset($stripped['error']) && $stripped['error'] === 'vip_required', $failures);
$custom['sort'] = 'random';
$stripped = search_results_guard($custom, false, null);
check('VIP jelzo leesik', isset($stripped['filter']) && $stripped['filter']['flags']['seen_me'] === false && $stripped['filter']['flags']['personality'] === false, $failures);

$emptyIntent = search_results_intent(array());
check('ures body -2', ($emptyIntent['mode'] ?? '') === 'preset' && ($emptyIntent['preset'] ?? 0) === -2, $failures);
$paged = search_results_intent(array('page' => '2'));
check('lap a preseten', ($paged['mode'] ?? '') === 'preset' && ($paged['page'] ?? 0) === 2, $failures);
$badPage = search_results_intent(array('page' => 0));
check('nulla lap', ($badPage['error'] ?? '') === 'Érvénytelen lap', $failures);
check('lapmeret hiany', search_results_page_size(array()) === 30, $failures);
check('lapmeret ures', search_results_page_size(array('page_size' => '')) === 30, $failures);
check('lapmeret null', search_results_page_size(array('page_size' => null)) === 30, $failures);
check('lapmeret szo', search_results_page_size(array('page_size' => 'harminc')) === 30, $failures);
check('lapmeret tort', search_results_page_size(array('page_size' => 20.5)) === 30, $failures);
check('lapmeret logikai', search_results_page_size(array('page_size' => true)) === 30, $failures);
check('lapmeret also hatar', search_results_page_size(array('page_size' => 10)) === 30, $failures);
check('lapmeret felso hatar', search_results_page_size(array('page_size' => 100)) === 30, $failures);
check('lapmeret 11', search_results_page_size(array('page_size' => 11)) === 11, $failures);
check('lapmeret 99', search_results_page_size(array('page_size' => '99')) === 99, $failures);
check('lapmeret 30', search_results_page_size(array('page_size' => 30)) === 30, $failures);
$sizeOnly = search_results_intent(array('page_size' => 40));
check('lapmeret nem szuro', ($sizeOnly['mode'] ?? '') === 'preset' && ($sizeOnly['preset'] ?? 0) === -2, $failures);
$sizeSql = search_results_query(search_results_blank(), 1234567, array(), false, 42, 40, 40);
check('lapmeret limit', is_array($sizeSql) && str_contains($sizeSql['sql'], 'LIMIT 40, 40'), $failures);
$badSort = search_results_intent(array('sort' => 'foo'));
check('rossz sorrend', ($badSort['error'] ?? '') === 'Érvénytelen sorrend', $failures);
$presetWins = search_results_intent(array('search_id' => -3, 'age' => array('min' => 20, 'max' => 30)));
check('search_id erosebb', ($presetWins['mode'] ?? '') === 'preset' && ($presetWins['preset'] ?? 0) === -3, $failures);
$savedIntent = search_results_intent(array('search_id' => '12'));
check('mentett id', ($savedIntent['mode'] ?? '') === 'saved' && ($savedIntent['saved_id'] ?? 0) === 12, $failures);
$badId = search_results_intent(array('search_id' => -1));
check('rossz id', ($badId['error'] ?? '') === 'Érvénytelen keresés', $failures);
$customIntent = search_results_intent(array(
    'gender' => 'female',
    'sexuality' => 'bisexual',
    'age' => array('min' => 25, 'max' => 40),
    'residence' => array('continent' => 0, 'county' => 14, 'city' => 80, 'distance' => 25),
    'eye_color' => array('Zöld', 'nincs ilyen'),
    'children' => array('lehetnek', 'ne vele éljenek'),
    'alcohol' => 'ihat',
    'photo' => true,
    'sort' => 'distance',
));
check('egyedi szuro', ($customIntent['mode'] ?? '') === 'custom', $failures);
$customFilter = $customIntent['filter'] ?? array();
check('angol nem', ($customFilter['gender'] ?? '') === 'nő' && ($customFilter['sexuality'] ?? '') === 'biszexuális', $failures);
check('ismeretlen szem kiesik', ($customFilter['lists']['eye_color'] ?? array()) === array('zöld'), $failures);
check('ihat nem szur', ($customFilter['alcohol_none'] ?? true) === false, $failures);
check('gyermek csoport', !empty($customFilter['children_groups']['may']) && !empty($customFilter['children_groups']['not_with']), $failures);

$biOnly = search_results_blank();
$biOnly['sexuality'] = 'biszexuális';
$biOnly['place'] = search_results_place(0, 14, 120, 30);
$biSql = query_of($biOnly);
check('bi sql megvan', $biSql['sql'] !== '', $failures, 'q=' . substr_count($biSql['sql'], '?') . ' p=' . count($biSql['params']));
check('bi nincs ures nem', $biSql['sql'] !== '' && !str_contains($biSql['sql'], 'm.gender ='), $failures);
check('bi orientacio sql', str_contains($biSql['sql'], 'md.sexuality = ?'), $failures);
check('online mindket tabla', str_contains($biSql['sql'], 'users_online') && str_contains($biSql['sql'], 'users_online_mgw'), $failures);
check('veletlen mag', str_contains($biSql['sql'], 'RAND(?)') && str_contains($biSql['sql'], 'EXTRACT(YEAR_MONTH FROM ml.last_login_time) AS ev'), $failures);
check('found rows', str_contains($biSql['sql'], 'SQL_CALC_FOUND_ROWS'), $failures);
check('tavolsag tabla', str_contains($biSql['sql'], 'from_120') && !str_contains($biSql['sql'], 'from_9999'), $failures);

$bp = search_results_blank();
$bp['place'] = search_results_place(0, 5, 80, 20);
$bpSql = query_of($bp);
check('budapest 501', str_contains($bpSql['sql'], 'from_501'), $failures);

$abroad = search_results_blank();
$abroad['place'] = array('mode' => 'abroad', 'city' => 0, 'county' => 0, 'continent' => 5000, 'distance' => 0);
$abroadSql = query_of($abroad);
check('kulfold sav', str_contains($abroadSql['sql'], 'md.residence2 >= 5000') && !str_contains($abroadSql['sql'], 'from_'), $failures);

$wide = search_results_blank();
$wide['flags']['diploma'] = true;
$wide['flags']['favorite'] = true;
$wide['flags']['personality'] = true;
$wide['children_groups'] = array('may' => false, 'not_with' => true, 'none' => false);
$wide['lists'] = array('humor' => array(search_results_choice('átlagos', search_results_allowed('humor'))));
$wide['alcohol_none'] = true;
$wideSql = query_of($wide);
check('diploma entity', str_contains($wideSql['sql'], 'f&#337;iskola'), $failures);
check('kedvenc shard', str_contains($wideSql['sql'], 'contacts_0567'), $failures);
check('szemelyiseg join', str_contains($wideSql['sql'], 'JOIN ps_test'), $failures);
check('gyermek van', in_array(to_db_charset('nem velem élnek'), $wideSql['params'], true), $failures);
check('humor', in_array(to_db_charset('átlagos'), $wideSql['params'], true), $failures);
check('alkohol', in_array(to_db_charset('nem'), $wideSql['params'], true), $failures);

$onlyNone = search_results_blank();
$onlyNone['children_groups'] = array('may' => false, 'not_with' => false, 'none' => true);
$noneSql = query_of($onlyNone);
check('gyermek rovid lista', $noneSql['sql'] !== '' && !in_array(to_db_charset('nem velem élnek'), $noneSql['params'], true), $failures);
check('gyermek nincsenek', in_array(to_db_charset('nincsenek'), $noneSql['params'], true), $failures);

$onlyMay = search_results_blank();
$onlyMay['children_groups'] = array('may' => true, 'not_with' => false, 'none' => false);
$maySql = query_of($onlyMay);
check('gyermek lehetnek', in_array(to_db_charset('velem élnek'), $maySql['params'], true)
    && in_array(to_db_charset('részben velem élnek'), $maySql['params'], true)
    && !in_array(to_db_charset('nincsenek'), $maySql['params'], true), $failures);

$presetSql = query_of($bi ?? search_results_blank(), 1234567, profile_bi());
check('preset sql megvan', $presetSql['sql'] !== '', $failures);
$matchSql = query_of($both ?? search_results_blank(), 1234567, profile_hetero_woman());
check('egymas sql megvan', $matchSql['sql'] !== '', $failures);
$nameSort = search_results_blank();
$nameSort['sort'] = 'name';
$nameSql = query_of($nameSort);
check('nev novekvo', str_contains($nameSql['sql'], 'ORDER BY m_name ASC') && !str_contains($nameSql['sql'], 'RAND('), $failures);

$sample = array(
    'chk_age' => 'on',
    'min_age' => '18',
    'max_age' => '27',
    'chk_sexuality' => 'on',
    'sexuality' => to_db_charset('heteroszexuális'),
    'gender' => to_db_charset('nő'),
    'r_residence' => '2',
    'residence_distance1' => '600',
    'residence_distance2' => '20',
    'residence_from2' => to_db_charset('Budapest'),
);
$parsed = search_results_filter_from_vars($sample);
check('regi 20 km', is_array($parsed['resolve']) && $parsed['resolve']['kind'] === 'name' && $parsed['resolve']['distance'] === 20, $failures);
check('regi nem a distance1', is_array($parsed['resolve']) && $parsed['resolve']['name'] === 'Budapest', $failures);
check('regi kor', $parsed['age'] === array(18, 27), $failures);
check('regi no', $parsed['gender'] === 'nő', $failures);

$foreign = search_results_filter_from_vars(array(
    'r_residence' => '2',
    'residence_distance2' => '600',
    'residence_from2' => to_db_charset('külföld'),
    'chk_nemleveleztunk' => 'on',
    'chk_height' => 'on',
    'min_height' => '170',
    'max_height' => '200',
));
$foreign = search_results_resolve_local($foreign, 10, 14);
check('kulfold nem varos', is_array($foreign['place']) && $foreign['place']['mode'] === 'abroad', $failures);
check('kulfold 600', $foreign['height'] === array(170, 200), $failures);
check('nemleveleztunk alias', $foreign['flags']['not_corresponded'] === true, $failures);

$favoriteOnly = search_results_filter_from_vars(array('chk_kedvence' => 'on', 'min_age' => '18', 'max_age' => '99'));
check('csak kedvenc nincs kor', $favoriteOnly['age'] === null && $favoriteOnly['flags']['favorite'] === true && $favoriteOnly['resolve'] === null, $failures);

$children = search_results_filter_from_vars(array(
    'chk_children' => 'on',
    's_children_1' => to_db_charset('nincsenek'),
    'chk_humor' => 'on',
    's_humor_1' => to_db_charset('átlagos'),
    'chk_height' => 'on',
    'min_height' => '160',
    'max_height' => '175',
    'r_residence' => '2',
    'residence_from2' => to_db_charset('Gödöllő'),
    'residence_distance2' => '40',
    'chk_foo' => 'on',
));
check('regi gyermek', ($children['lists']['children'] ?? array()) === array('nincsenek'), $failures);
check('humor lista', ($children['lists']['humor'] ?? array()) === array('átlagos'), $failures);
check('ismeretlen chk', !isset($children['lists']['foo']) && $children['flags']['matches_me'] === false, $failures);

$town = search_results_filter_from_vars(array(
    'r_residence' => '3',
    'residence_from3' => to_db_charset('Dunakeszi'),
    'residence_distance2' => '50',
    'chk_fenykeppel' => 'on',
));
check('r3 tavolsag 0', is_array($town['resolve']) && $town['resolve']['distance'] === 0 && $town['resolve']['name'] === 'Dunakeszi', $failures);
check('fenykep', $town['flags']['photo'] === true, $failures);

$viewerPlace = search_results_filter_from_vars(array(
    'r_residence' => '1',
    'residence_distance1' => '150',
    'residence_distance2' => '600',
    'chk_nemdohanyzo' => 'on',
    'chk_smoking' => 'on',
    'chk_age' => 'on',
    'min_age' => '23',
    'max_age' => '27',
));
$viewerPlace = search_results_resolve_local($viewerPlace, 80, 14);
check('r1 a sajat tavolsag', is_array($viewerPlace['place']) && $viewerPlace['place']['distance'] === 150 && $viewerPlace['place']['city'] === 80, $failures);
check('dohanyzas ertek nelkul', !isset($viewerPlace['lists']['smoking']) && $viewerPlace['flags']['nonsmoker'] === true, $failures);

$bracket = search_results_split_place_name('Érd [Pest]');
check('zarojejes megye', $bracket['city'] === 'Érd' && $bracket['county'] === 14 && $bracket['invalid_county'] === false, $failures);
$unknownCounty = search_results_split_place_name('Érd [Nincs]');
check('ismeretlen megye', $unknownCounty['invalid_county'] === true, $failures);

$zeroId = search_results_filter_from_vars(array('r_residence' => '4', 'residence_from4' => '0'));
$zeroId = search_results_resolve_local($zeroId, 1, 1);
check('r4 nulla az egyeb europa', is_array($zeroId['place']) && $zeroId['place']['mode'] === 'europe_other', $failures);

$clamped = search_results_filter_from_vars(array(
    'r_residence' => '2',
    'residence_from2' => to_db_charset('Budapest'),
    'residence_distance2' => '900',
));
check('600 km a plafon', is_array($clamped['resolve']) && $clamped['resolve']['distance'] === 600, $failures);

$modern = array(
    'ver' => 2020,
    'chk_age' => 'on',
    'age' => '25,40',
    'chk_residence' => 'on',
    'continent' => '0',
    'county' => '5',
    'city' => '120',
    'distance' => '20',
    'chk_sexuality' => 'on',
    'gender' => to_db_charset('nő'),
    'sexuality' => to_db_charset('heteroszexuális'),
    'orderby' => 'md_birthday',
);
$modernParsed = search_results_filter_from_vars($modern);
check('2020 kor', $modernParsed['age'] === array(25, 40), $failures);
check('2020 budapest', is_array($modernParsed['place']) && $modernParsed['place']['city'] === 501 && $modernParsed['place']['distance'] === 20, $failures);
check('2020 sorrend', $modernParsed['sort'] === 'age', $failures);
check('2020 nincs resolve', $modernParsed['resolve'] === null, $failures);

$noAge = search_results_filter_from_vars(array('ver' => 2020, 'min_age' => '18', 'max_age' => '99', 'chk_kedvencem' => 'on'));
check('hianyzo chk_age nem potol', $noAge['age'] === null && $noAge['flags']['favorite'] === true, $failures);

$round = search_results_blank();
$round['age'] = array(25, 40);
$round['gender'] = 'nő';
$round['sexuality'] = 'heteroszexuális';
$round['place'] = search_results_place(0, 14, 80, 40);
$round['flags']['photo'] = true;
$round['lists']['eye_color'] = array(search_results_choice('zöld', search_results_allowed('eye_color')));
$stored = unserialize(search_results_store_vars($round), array('allowed_classes' => false));
$back = search_results_filter_from_vars(is_array($stored) ? $stored : array());
check('korforgatas kor', $back['age'] === array(25, 40) && $back['gender'] === 'nő', $failures);
check('korforgatas hely', is_array($back['place']) && $back['place']['city'] === 80 && $back['place']['distance'] === 40, $failures);
check('korforgatas szem', ($back['lists']['eye_color'] ?? array()) === array('zöld'), $failures);
check('korforgatas foto', $back['flags']['photo'] === true, $failures);

$card = search_results_card(array(
    'user_id' => '1234567',
    'name' => to_db_charset('Áron'),
    'gender' => to_db_charset('nő'),
    'age' => '31',
    'city' => to_db_charset('Gödöllő'),
    'city_adj' => to_db_charset('gödöllői'),
    'is_online' => '1',
    'is_vip' => '1',
    'is_vip_plus' => '0',
    'seen' => '1',
    'seen_me' => '0',
    'wrote_me' => '0',
    'wrote' => '1',
    'favorite' => '1',
    'favorite_of' => '0',
), null, 0);
check('kartya no', $card['gender'] === 'female' && $card['name'] === 'Áron', $failures);
check('noi VIP nem plus', $card['subscription'] === 'vip', $failures);
check('nincs foto', $card['photo'] === photo_missing_url() && $card['photo_count'] === 0, $failures);
check('kapcsolat', $card['seen'] === true && $card['wrote'] === true && $card['favorite_of'] === false && $card['online'] === true, $failures);

$plus = search_results_card(array(
    'user_id' => '100',
    'name' => 'B',
    'gender' => to_db_charset('férfi'),
    'age' => '40',
    'city' => '',
    'city_adj' => '',
    'is_online' => '0',
    'is_vip' => '1',
    'is_vip_plus' => '1',
    'seen' => '0',
    'seen_me' => '0',
    'wrote_me' => '0',
    'wrote' => '0',
    'favorite' => '0',
    'favorite_of' => '0',
), 9, 2);
check('vip plus', $plus['subscription'] === 'vip_plus' && $plus['gender'] === 'male', $failures);
check('foto 250 es 400', str_contains($plus['photo'], '9_thumb250.jpg') && str_contains($plus['photo_large'], '9_thumb400.jpg') && $plus['photo_count'] === 2, $failures);

mgw2_api('search_results');
$marked = mgw2_sql($biSql['sql']);
check('api komment', str_starts_with($marked, "-- mgw2 API search_results\n"), $failures, substr($marked, 0, 40));

$lib = file_get_contents(__DIR__ . '/../lib/search_results.php');
check('slave olvasas', is_string($lib) && str_contains($lib, 'db(true)'), $failures);
check('master iras', is_string($lib) && str_contains($lib, '$db = db();'), $failures);
check('nincs lassitas', is_string($lib) && !str_contains($lib, '1674806'), $failures);
check('nincs spam level', is_string($lib) && !str_contains($lib, 'SPAM_ALERT'), $failures);
check('nincs sandbox', is_string($lib) && !str_contains($lib, 'sandbox'), $failures);

$endpoint = file_get_contents(__DIR__ . '/../api/search_results.php');
check('session kell', is_string($endpoint) && str_contains($endpoint, 'require_user_auth'), $failures);
check('api nev', is_string($endpoint) && str_contains($endpoint, "mgw2_api('search_results')"), $failures);
check('a valasz a taghoz kotott', is_string($endpoint) && str_contains($endpoint, 'search_results_for_member'), $failures);
check('a 200-as filter', is_string($lib) && str_contains($lib, "'filter' => \$ready['client_filter']"), $failures);

$offerClient = search_results_client_filter($offer ?? search_results_blank());
check('preset -2 kor', $offerClient['age'] === array('min' => 30, 'max' => 40), $failures);
check('preset -2 nem', ($offerClient['gender'] ?? '') === 'male' && ($offerClient['sexuality'] ?? '') === 'heterosexual', $failures);
check('preset -2 budapest', ($offerClient['residence'] ?? null) === array('continent' => 0, 'county' => 5, 'city' => 501, 'distance' => 50), $failures);
check('preset -2 magassag', ($offerClient['height'] ?? null) === array('min' => 160, 'max' => 180), $failures);
check('preset -2 nem csak id', !array_key_exists('search_id', $offerClient) && count($offerClient) > 1, $failures);

$biClient = search_results_client_filter($bi ?? search_results_blank());
check('bi nincs gender kulcs', $biClient !== array() && !array_key_exists('gender', $biClient) && ($biClient['sexuality'] ?? '') === 'bisexual', $failures);

$seekClient = search_results_client_filter($seekMe ?? search_results_blank());
check('4-es nincs residence', !array_key_exists('residence', $seekClient) && ($seekClient['i_match'] ?? false) === true, $failures);

$bare = search_results_blank();
$bare['flags']['favorite'] = true;
$bareClient = search_results_client_filter($bare);
check('kor mindig megvan', $bareClient['age'] === array('min' => 18, 'max' => 99) && ($bareClient['favorite'] ?? false) === true, $failures);
$vipOnly = search_results_blank();
$vipOnly['flags']['vip_member'] = true;
check('hamis jelzo kimarad', !array_key_exists('photo', $bareClient) && !array_key_exists('vip_member', search_results_client_filter($vipOnly)), $failures);

$savedRaw = array(
    'ver' => '2020',
    'chk_age' => 'on',
    'age' => '25,40',
    'chk_sexuality' => 'on',
    'gender' => to_db_charset('nő'),
    'sexuality' => to_db_charset('heteroszexuális'),
    'chk_residence' => 'on',
    'continent' => '0',
    'county' => '5',
    'city' => '80',
    'distance' => '20',
    'chk_height' => 'on',
    'height' => '160,180',
    'chk_marital_status' => 'on',
    'chk_marital_status_1' => to_db_charset('egyedülálló'),
    'chk_eye_color' => 'on',
    'chk_eye_color_1' => to_db_charset('zöld'),
    'chk_latott' => 'on',
    'chk_nem_latott' => 'on',
    'chk_kedvence_vagyok' => 'on',
    'chk_ps_1' => 'on',
    'chk_fenykeppel' => 'on',
    'chk_children' => 'on',
    'chk_children_2' => 'ne vele éljenek',
    'chk_alkohol_2' => 'nem ihat',
    's_children_1' => to_db_charset('nincsenek'),
);
$saved = search_results_resolve_local(search_results_filter_from_vars($savedRaw), 1, 1);
$savedClient = search_results_client_filter($saved);
check('mentett filter nem', ($savedClient['gender'] ?? '') === 'female' && ($savedClient['sexuality'] ?? '') === 'heterosexual', $failures);
check('mentett filter kor', ($savedClient['age'] ?? null) === array('min' => 25, 'max' => 40), $failures);
check('mentett filter budapest', ($savedClient['residence'] ?? null) === array('continent' => 0, 'county' => 5, 'city' => 501, 'distance' => 20), $failures);
check('mentett egyedulallo', ($savedClient['marital_status'] ?? null) === array('Egyedülálló'), $failures);
check('mentett szem', ($savedClient['eye_color'] ?? null) === array('Zöld'), $failures);
check('mentett gyerek es alkohol', ($savedClient['children'] ?? null) === array('ne vele éljenek', 'nincsenek') && ($savedClient['alcohol'] ?? '') === 'nem ihat', $failures);
check('mentett vip jelzok a formon', ($savedClient['seen_me'] ?? false) === true && ($savedClient['not_seen_me'] ?? false) === true && ($savedClient['favorite_of'] ?? false) === true && ($savedClient['personality'] ?? false) === true, $failures);
check('vip tag pipa nincs', !array_key_exists('vip_member', $savedClient), $failures);
$forbidden = array('search_id', 'page', 'sort', 'save_name', 'member_id', 'place', 'flags', 'lists', 'resolve', 'children_groups', 'alcohol_none');
$leaked = array();
foreach ($forbidden as $key) {
    if (array_key_exists($key, $savedClient)) {
        $leaked[] = $key;
    }
}
foreach (array_keys($savedClient) as $key) {
    if (str_starts_with((string) $key, 'chk_')) {
        $leaked[] = (string) $key;
    }
}
check('nincs belso alak', $leaked === array(), $failures, implode(',', $leaked));

$parsed = search_results_filter_from_client($savedClient);
check('a filter visszarhato', isset($parsed['filter']) && !isset($parsed['error']), $failures);
$again = $parsed['filter'] ?? null;
if (is_array($again)) {
    $saved['sort'] = 'random';
    $again['sort'] = 'random';
    $plain = search_results_guard($saved, false, null);
    $replay = search_results_guard($again, false, null);
    $left = query_of($plain['filter'], 1234567, profile_hetero_woman());
    $right = query_of($replay['filter'], 1234567, profile_hetero_woman());
    check('ujrakuldes ugyanaz a talalat', $left['sql'] === $right['sql'] && $left['params'] === $right['params'] && $left['sql'] !== '', $failures);
    check('nem vip lekerdezes eldobja', !str_contains($left['sql'], 'event_log2') && !str_contains($left['sql'], 'JOIN ps_test'), $failures);
    $vipLeft = query_of(search_results_guard($saved, true, null)['filter'], 1234567, profile_hetero_woman());
    $vipRight = query_of(search_results_guard($again, true, null)['filter'], 1234567, profile_hetero_woman());
    check('vip ujra ugyanaz', $vipLeft['sql'] === $vipRight['sql'] && $vipLeft['params'] === $vipRight['params'] && str_contains($vipLeft['sql'], 'event_log2'), $failures);
}

$offer['sort'] = 'random';
$offerParsed = search_results_filter_from_client($offerClient);
$offerAgain = $offerParsed['filter'] ?? null;
if (is_array($offerAgain)) {
    $offerAgain['sort'] = 'random';
    $offerSql = query_of($offer, 1234567, profile_hetero_woman());
    $offerReplay = query_of($offerAgain, 1234567, profile_hetero_woman());
    check('preset -2 ujra ugyanaz', $offerSql['sql'] === $offerReplay['sql'] && $offerSql['params'] === $offerReplay['params'], $failures);
}

require_once __DIR__ . '/../lib/search_menu.php';
$menu = search_menu_from_rows(array(
    array('id' => 4, 'name' => 'Reggeli', 'page' => 2, 'type' => 'hand', 'vars' => 'secret'),
));
$menuItem = $menu['saved'][0] ?? array();
check('a menu valasza valtozatlan', array_keys($menuItem) === array('id', 'name', 'page') && !array_key_exists('filter', $menu) && !array_key_exists('vars', $menuItem), $failures);

$contract = file_get_contents(__DIR__ . '/../.docs/openapi.yaml');
check('openapi filter kotelezo', is_string($contract) && str_contains($contract, 'required: [success, total, page, page_size, search_id, previous_id, saved_id, saved_name, filter, results]'), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
