<?php
/**
 * Welcome: gyorskeresés vars, kiszámolt alap, lista SQL.
 * Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/welcome.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/welcome.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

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

function welcome_blob(array $fields): string
{
    return serialize($fields);
}

$withPhoto = welcome_blob(array(
    'preload' => 'no',
    'age' => '25,43',
    'sexuality' => to_db_charset('heteroszexuális'),
    'gender' => to_db_charset('nő'),
    'distance' => '100',
    'orderby' => 'rnd',
    'chk_fenykeppel' => 'on',
    'height' => '100,250',
    'weight' => '30,200',
    'ver' => 2020,
));
$parsed = welcome_quick_search_saved($withPhoto);
check('fotoval kor', $parsed !== null && $parsed['min_age'] === 25 && $parsed['max_age'] === 43, $failures);
check('fotoval nem', $parsed !== null && $parsed['gender'] === 'female', $failures);
check('fotoval pipa', $parsed !== null && $parsed['with_photo'] === true, $failures);
check('gender ket bajt', str_contains($withPhoto, 's:2:"' . to_db_charset('nő') . '"'), $failures);

$noPhoto = welcome_blob(array(
    'age' => '65,65',
    'gender' => to_db_charset('nő'),
    'sexuality' => to_db_charset('heteroszexuális'),
    'distance' => '500',
    'city' => '501',
    'order_by' => 'rnd',
    'saved_searches' => '-2',
));
$plain = welcome_quick_search_saved($noPhoto);
check('azonos kor', $plain !== null && $plain['min_age'] === 65 && $plain['max_age'] === 65, $failures);
check('hianyzo pipa', $plain !== null && $plain['with_photo'] === false, $failures);

$male = welcome_quick_search_saved(welcome_blob(array(
    'age' => '27,42',
    'gender' => to_db_charset('férfi'),
)));
check('ferfi', $male !== null && $male['gender'] === 'male' && $male['with_photo'] === false, $failures);

check('tul fiatal kor', welcome_quick_search_saved(welcome_blob(array('age' => '17,30', 'gender' => to_db_charset('nő')))) === null, $failures);
check('tul magas kor', welcome_quick_search_saved(welcome_blob(array('age' => '25,100', 'gender' => to_db_charset('nő')))) === null, $failures);
check('forditott kor', welcome_quick_search_saved(welcome_blob(array('age' => '40,30', 'gender' => to_db_charset('nő')))) === null, $failures);
check('nincs nem', welcome_quick_search_saved(welcome_blob(array('age' => '25,40'))) === null, $failures);
check('ures vars', welcome_quick_search_saved('') === null, $failures);
check('rossz serialize', welcome_quick_search_saved('nem-serialize') === null, $failures);

$young = welcome_quick_search_default(22, 'nő', 'biszexuális');
check('bi no ellentet', $young['gender'] === 'male' && $young['min_age'] === 18 && $young['max_age'] === 32 && $young['with_photo'] === false, $failures);
$homo = welcome_quick_search_default(40, 'férfi', 'homoszexuális');
check('homo ferfi', $homo['gender'] === 'male' && $homo['min_age'] === 30 && $homo['max_age'] === 50, $failures);
$hetero = welcome_quick_search_default(40, 'férfi', 'heteroszexuális');
check('hetero ferfi', $hetero['gender'] === 'female', $failures);
$homoWoman = welcome_quick_search_default(40, 'nő', 'homoszexuális');
check('homo no', $homoWoman['gender'] === 'female', $failures);
$missingAge = welcome_quick_search_default(null, 'nő', 'heteroszexuális');
check('ures szuletesnap', $missingAge['min_age'] === 30 && $missingAge['max_age'] === 45 && $missingAge['gender'] === 'male', $failures);
$old = welcome_default_ages(95);
check('oreg vagas', $old === array(85, 99), $failures);
$child = welcome_default_ages(5);
check('fiatal vagas', $child === array(18, 18), $failures);

$profile = array(
    'gender' => 'férfi',
    'sexuality' => 'heteroszexuális',
    'sexuality_male' => '',
    'sexuality_female' => 'heteroszexuális,biszexuális',
    'min_age' => 25,
    'max_age' => 45,
    'residence2' => 501,
    's_residence2' => 60,
);
$near = welcome_recommend_query(100870, $profile, 2, 'ducitars_contacts', 'contacts_0870', 'parom_distances');
check('ajanlas letezik', $near !== null, $failures);
if ($near !== null) {
    check('tavolsag join', str_contains($near['sql'], '`parom_distances`.`from_501`') && str_contains($near['sql'], 'd.distance < 60'), $failures);
    check('foto es 14 nap', str_contains($near['sql'], "md.has_photo = 'yes'") && str_contains($near['sql'], '<= 14'), $failures);
    check('limit 12', str_contains($near['sql'], 'LIMIT 12'), $failures);
    check('login rendezes', str_contains($near['sql'], 'ORDER BY ml.last_login_time DESC'), $failures);
    check('ferfi befogadas', str_contains($near['sql'], 'md.s_sexuality_male'), $failures);
    check('no kereses', str_contains($near['sql'], 'm.gender <> ?'), $failures);
    check('kor plusz egy', in_array(25, $near['params'], true) && in_array(46, $near['params'], true), $failures);
    check('placeholder szam', substr_count($near['sql'], '?') === strlen($near['types']) && strlen($near['types']) === count($near['params']), $failures, (string) count($near['params']));
    check('nincs fake szuro', !str_contains($near['sql'], 'fake'), $failures);
}

$abroad = welcome_recommend_query(100870, array(
    'gender' => 'nő',
    'sexuality' => 'homoszexuális',
    'sexuality_male' => '',
    'sexuality_female' => 'homoszexuális,biszexuális',
    'min_age' => 0,
    'max_age' => 0,
    'residence2' => 5000,
    's_residence2' => 0,
), 1, 'ducitars_contacts', 'contacts_0870', 'parom_distances');
check('kulfold', $abroad !== null && str_contains($abroad['sql'], 'md.residence2 = ?') && !str_contains($abroad['sql'], 'from_'), $failures);
check('no befogadas', $abroad !== null && str_contains($abroad['sql'], 'md.s_sexuality_female'), $failures);
check('ures kor is szuro', $abroad !== null && str_contains($abroad['sql'], 'DATE_ADD') && in_array(25, $abroad['params'], true) && in_array(56, $abroad['params'], true), $failures);

$man45 = welcome_recommend_age_window(45, 'férfi', 'heteroszexuális', '', 'heteroszexuális,biszexuális', 0, 0);
check('45 ferfi ablak', $man45 === array(29, 57), $failures);
$youngMan = welcome_recommend_age_window(18, 'férfi', 'heteroszexuális', '', 'heteroszexuális', 0, 0);
check('18 ferfi also vagas', $youngMan === array(18, 30), $failures);
$oldMan = welcome_recommend_age_window(95, 'férfi', 'heteroszexuális', '', 'heteroszexuális', 0, 0);
check('95 ferfi felso vagas', $oldMan === array(54, 99), $failures);
$stated = welcome_recommend_age_window(45, 'férfi', 'heteroszexuális', '', 'heteroszexuális', 16, 106);
check('kitoltott kor vagas', $stated === array(18, 99), $failures);
$woman45 = welcome_recommend_age_window(45, 'nő', 'heteroszexuális', 'heteroszexuális,biszexuális', '', 0, 0);
check('45 no ferfit keres', $woman45 === array(35, 60), $failures);

$aged = welcome_recommend_query(100870, array(
    'gender' => 'férfi',
    'sexuality' => 'heteroszexuális',
    'sexuality_male' => '',
    'sexuality_female' => 'heteroszexuális,biszexuális',
    'min_age' => 0,
    'max_age' => 0,
    'age' => 45,
    'residence2' => 501,
    's_residence2' => 0,
), 10, 'ducitars_contacts', 'contacts_0870', 'parom_distances');
check('45 ferfi a lekerdezesben', $aged !== null && in_array(29, $aged['params'], true) && in_array(58, $aged['params'], true) && in_array(45, $aged['params'], true), $failures);
check('kolcsonos kor', $aged !== null && str_contains($aged['sql'], 'md.min_age = 0 OR md.max_age = 0'), $failures);

$wideAge = welcome_recommend_wide_window(array(29, 57));
check('45 ferfi tagabb kor', $wideAge === array(21, 65), $failures);
check('also vagas tagitva', welcome_recommend_wide_window(array(18, 30)) === array(18, 38), $failures);
check('felso vagas tagitva', welcome_recommend_wide_window(array(54, 99)) === array(46, 99), $failures);
check('teli ablak nem no', welcome_recommend_can_widen(array(
    'min_age' => 18,
    'max_age' => 99,
    'residence2' => 501,
    's_residence2' => 0,
)) === false, $failures);
check('belfold tagithato', welcome_recommend_can_widen($profile) === true, $failures);

check('belepes 14 30 90', welcome_recommend_login_days(14) === 14 && welcome_recommend_login_days(30) === 30 && welcome_recommend_login_days(90) === 90 && welcome_recommend_login_days(7) === 14, $failures);
$month = welcome_recommend_query(100870, $profile, 2, 'ducitars_contacts', 'contacts_0870', 'parom_distances', 5, false, array(100871), 30);
check('30 nap ugyanaz a szures', $month !== null && str_contains($month['sql'], '<= 30') && str_contains($month['sql'], 'd.distance < 60') && !str_contains($month['sql'], 'd.distance < 80') && str_contains($month['sql'], 'LIMIT 5') && in_array(100871, $month['params'], true), $failures);

$fill = welcome_recommend_query(100870, $profile, 2, 'ducitars_contacts', 'contacts_0870', 'parom_distances', 4, true, array(100871, 100871, 0), 90);
check('tagabb tav', $fill !== null && str_contains($fill['sql'], 'd.distance < 80') && !str_contains($fill['sql'], 'd.distance < 60'), $failures);
check('tagabb 90 nap', $fill !== null && str_contains($fill['sql'], '<= 90'), $failures);
check('hianyzo limit', $fill !== null && str_contains($fill['sql'], 'LIMIT 4') && !str_contains($fill['sql'], 'LIMIT 12'), $failures);
check('mar kivalasztott kimarad', $fill !== null && str_contains($fill['sql'], 'm.id NOT IN (?)') && in_array(100871, $fill['params'], true) && substr_count($fill['sql'], '?') === strlen($fill['types']), $failures);
$wideStated = 25 - 8;
check('kitoltott kor is tagul', $fill !== null && in_array(max(18, $wideStated), $fill['params'], true) && in_array(45 + 8 + 1, $fill['params'], true), $failures);

$merged = welcome_recommend_merge(
    array(array('user_id' => 1, 'name' => 'A'), array('user_id' => 2, 'name' => 'B')),
    array(array('user_id' => 2, 'name' => 'B'), array('user_id' => 3, 'name' => 'C'))
);
check('nincs ismetles', count($merged) === 3 && $merged[0]['user_id'] === 1 && $merged[2]['user_id'] === 3, $failures);

$savedSql = welcome_saved_search_sql();
check('mentett kereses', str_contains($savedSql, "type = 'auto'") && str_contains($savedSql, 'ORDER BY search_date DESC, id DESC') && str_contains($savedSql, 'LIMIT 1'), $failures);

$events = welcome_events_sql();
check('ket esemeny', str_contains($events, 'LIMIT 2') && !str_contains($events, 'LIMIT 6') && str_contains($events, 'GROUP BY what, who, DATE(`when`)') && str_contains($events, 'city.mn AS locality'), $failures);

$seenUnseen = welcome_seen_unseen_sql('ducitars_contacts', 'contacts_0870');
check('meg nem latta', $seenUnseen !== null && str_contains($seenUnseen, 'NOT IN') && str_contains($seenUnseen, 'LIMIT 12') && substr_count($seenUnseen, '?') === 6, $failures);

$favorites = welcome_favorites_sql('ducitars_contacts', 'contacts_0870');
check('kedvenc', $favorites !== null && str_contains($favorites, 'LIMIT 12') && str_contains($favorites, 'last_login_time DESC'), $failures);
check('rossz shard', welcome_favorites_sql('ducitars_contacts', 'contacts_87') === null, $failures);

$hidden = welcome_person(array(
    'user_id' => 55,
    'name' => to_db_charset('Anna'),
    'gender' => to_db_charset('nő'),
    'age' => 31,
    'city' => to_db_charset('Pécs'),
    'county' => to_db_charset('Baranya'),
    'locality' => to_db_charset('pécsi'),
    'seen_at' => '2026-10-01 12:00:00',
    'what' => 'megnez',
), array(55 => 'http://secret'), true);
check('kartya mindig nyilt', $hidden['revealed'] === true && $hidden['user_id'] === 55 && $hidden['name'] === 'Anna' && $hidden['photo'] === 'http://secret' && $hidden['city'] === 'Pécs', $failures);
check('esemeny mezok', $hidden['age'] === 31 && $hidden['gender'] === 'female' && $hidden['county'] === 'Baranya' && $hidden['locality'] === 'pécsi' && $hidden['what'] === 'profile_view', $failures);

$shown = welcome_person(array(
    'user_id' => 55,
    'name' => to_db_charset('Anna'),
    'gender' => to_db_charset('férfi'),
    'age' => 31,
    'city' => to_db_charset('Pécs'),
    'what' => 'levelet_ir',
), array(55 => 'http://photo'), false);
check('nyilt kartya', $shown['user_id'] === 55 && $shown['name'] === 'Anna' && $shown['photo'] === 'http://photo' && $shown['city'] === 'Pécs' && $shown['gender'] === 'male' && !array_key_exists('what', $shown), $failures);
check('level fajta', welcome_event_kind('levelet_ir') === 'message' && welcome_event_kind('parkerdest_ir') === 'greeting', $failures);

unset($_SESSION['welcome_neked_ajanljuk_v2']);
check('nincs ajanlo cache', welcome_session_recommended() === null, $failures);
welcome_session_recommended_store(array(array('user_id' => 7, 'name' => 'A')));
$cachedRecommend = welcome_session_recommended();
check('ajanlo cache megmarad', is_array($cachedRecommend) && ($cachedRecommend[0]['user_id'] ?? 0) === 7, $failures);
welcome_session_recommended_store(array());
check('ures ajanlo is cache', welcome_session_recommended() === array(), $failures);
unset($_SESSION['welcome_neked_ajanljuk_v2']);

mgw2_api('welcome');
$moderatorSql = welcome_moderator_sql();
check('moderator szamlalo', str_contains($moderatorSql, 'COUNT(id)') && str_contains($moderatorSql, 'FROM moderator') && str_contains($moderatorSql, 'user_id = ?') && substr_count($moderatorSql, '?') === 1, $failures);
check('ures moderator sor moderalt', welcome_is_moderated(0) === true, $failures);
check('van moderator sor nem moderalt', welcome_is_moderated(1) === false && welcome_is_moderated(3) === false, $failures);

check('api komment', str_starts_with(mgw2_sql($savedSql), "-- mgw2 API welcome\n"), $failures);
check('moderator komment', str_starts_with(mgw2_sql($moderatorSql), "-- mgw2 API welcome\n"), $failures);

$lib = file_get_contents(__DIR__ . '/../lib/welcome.php');
$endpoint = file_get_contents(__DIR__ . '/../api/welcome.php');
check('nincs iras', is_string($lib) && !str_contains($lib, 'INSERT') && !str_contains($lib, 'UPDATE') && !str_contains($lib, 'DELETE'), $failures);
check('ajanlas slave', is_string($lib) && str_contains($lib, "welcome_select('recommend', \$recommend['sql'], \$recommend['types'], \$recommend['params'], true)"), $failures);
check('30 napos potlas', is_string($lib) && str_contains($lib, "welcome_select('recommend 30', \$month['sql'], \$month['types'], \$month['params'], true)"), $failures);
check('90 napos tagitas', is_string($lib) && str_contains($lib, "welcome_select('recommend wide', \$wide['sql'], \$wide['types'], \$wide['params'], true)"), $failures);
check('olvasatlan master', is_string($lib) && str_contains($lib, "welcome_select(\n        'unread',"), $failures);
check('moderator master', is_string($lib) && str_contains($lib, "welcome_select('moderator', welcome_moderator_sql(), 'i', array(\$memberId), false)"), $failures);
check('is_moderated a profilban', is_string($lib) && str_contains($lib, "'is_moderated' => \$isModerated"), $failures);
$activeVip = welcome_vip('2026-12-01 10:00:00', 'no', '2026-11-06 15:00:00');
check('aktiv vip', $activeVip['vip'] === 'vip' && $activeVip['vip_until'] === '2026-12-01 10:00:00', $failures);
$plusVip = welcome_vip('2026-12-01 10:00:00', 'yes', '2026-11-06 15:00:00');
check('aktiv vip plus', $plusVip['vip'] === 'vip_plus' && $plusVip['vip_until'] === '2026-12-01 10:00:00', $failures);
$expiredPlus = welcome_vip('2026-01-01 00:00:00', 'yes', '2026-11-06 15:00:00');
check('lejart vip plus', $expiredPlus['vip'] === 'none' && $expiredPlus['vip_until'] === '2026-01-01 00:00:00', $failures);
$sameSecond = welcome_vip('2026-11-06 15:00:00', 'no', '2026-11-06 15:00:00');
check('lejart pillanat meg vip', $sameSecond['vip'] === 'vip' && $sameSecond['vip_until'] === '2026-11-06 15:00:00', $failures);
$emptyVip = welcome_vip(null, 'yes', '2026-11-06 15:00:00');
$zeroVip = welcome_vip('0000-00-00 00:00:00', 'no', '2026-11-06 15:00:00');
check('nincs vip', $emptyVip['vip'] === 'none' && $emptyVip['vip_until'] === null && $zeroVip['vip'] === 'none' && $zeroVip['vip_until'] === null, $failures);
$eve = '2026-12-24 15:00:00';
$eveEnd = '2026-12-24 23:59:59';
$gift = welcome_vip('2026-01-01 00:00:00', 'yes', $eve);
check('szenteste lejart sima vip', $gift['vip'] === 'vip' && $gift['vip_until'] === $eveEnd, $failures);
$giftEmpty = welcome_vip(null, 'yes', '2026-12-24 00:00:00');
$giftZero = welcome_vip('0000-00-00 00:00:00', 'no', $eveEnd);
check('szenteste hianyzo lejarat', $giftEmpty['vip'] === 'vip' && $giftEmpty['vip_until'] === $eveEnd && $giftZero['vip'] === 'vip' && $giftZero['vip_until'] === $eveEnd, $failures);
$stillPlus = welcome_vip('2026-12-31 00:00:00', 'yes', $eve);
check('szenteste elo vip plus marad', $stillPlus['vip'] === 'vip_plus' && $stillPlus['vip_until'] === '2026-12-31 00:00:00', $failures);
$stillToday = welcome_vip('2026-12-24 18:00:00', 'no', $eve);
check('szenteste kesobbi mai lejarat marad', $stillToday['vip'] === 'vip' && $stillToday['vip_until'] === '2026-12-24 18:00:00', $failures);
$after = welcome_vip('2026-01-01 00:00:00', 'yes', '2026-12-25 00:00:00');
check('karacsony elso napja nincs ajandek', $after['vip'] === 'none' && $after['vip_until'] === '2026-01-01 00:00:00', $failures);
check('login szenteste vip', vip_status_session('2020-01-01 00:00:00', $eve) === 'vip', $failures);
check('login elo normal nelkul vip', vip_status_session('2026-12-31 00:00:00', $eve) === 'vip', $failures);
check('login masnap normal', vip_status_session('2020-01-01 00:00:00', '2026-12-25 00:00:00') === 'normal', $failures);
$_SESSION['sess_member_all_data'] = array('md_subscription_time' => '2020-01-01 00:00:00');
$_SESSION['vipstatus'] = 'normal';
vip_status_apply_session($eve);
check(
    'session vipstatus frissul, a lejarat nem',
    ($_SESSION['vipstatus'] ?? '') === 'vip'
        && ($_SESSION['sess_member_all_data']['md_subscription_time'] ?? '') === '2020-01-01 00:00:00',
    $failures
);
unset($_SESSION['sess_member_all_data'], $_SESSION['vipstatus']);
check('vip_until a profilban', is_string($lib) && str_contains($lib, "'vip_until' => \$vipState['vip_until']"), $failures);
check('budapesti vip ora', is_string($lib) && str_contains($lib, 'vip_status_now()'), $failures);
check('a lista nem fugg a viptol', is_string($lib) && !str_contains($lib, 'if ($vip)'), $failures);
check('session kell', is_string($endpoint) && str_contains($endpoint, 'require_user_auth'), $failures);
check('a kliens nem ad userid-t', is_string($endpoint) && !str_contains($endpoint, 'partner_id'), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
