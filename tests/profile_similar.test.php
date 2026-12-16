<?php
/**
 * Hozzá hasonló tagok: korévtized, pont, sorrend, 12-es vágás, slave SQL.
 * Adatbázis nélkül.
 *
 * Futtatás: php tests/profile_similar.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('profile_similar');
require_once __DIR__ . '/../lib/profile_similar.php';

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

check('kor 17', profile_similar_band(17) === null, $failures);
check('kor 18', profile_similar_band(18) === array(18, 19), $failures);
check('kor 19', profile_similar_band(19) === array(18, 19), $failures);
check('kor 20', profile_similar_band(20) === array(20, 29), $failures);
check('kor 39', profile_similar_band(39) === array(30, 39), $failures);
check('kor 59', profile_similar_band(59) === array(50, 59), $failures);
check('kor 60', profile_similar_band(60) === array(60, 100), $failures);
check('kor 100', profile_similar_band(100) === array(60, 100), $failures);

$source = array(
    'build' => 'sportos',
    'marital_status' => 'hajadon / nőtlen',
    'school' => 'f&#337;iskola',
    'height' => 180,
);
$same = array(
    'build' => 'sportos',
    'marital_status' => 'hajadon / nőtlen',
    'school' => 'f&#337;iskola',
    'height' => 180,
    'last_login_time' => date('Y-m-d H:i:s', time() - 86400),
);
$now = time();
check('teljes pont', profile_similar_points($source, $same, $now) === 180, $failures, (string) profile_similar_points($source, $same, $now));

$far = $same;
$far['height'] = 186;
$far['build'] = '';
$far['marital_status'] = '';
$far['school'] = '';
$far['last_login_time'] = date('Y-m-d H:i:s', $now - (20 * 86400));
check('magassag 6 cm', profile_similar_points($source, $far, $now) === 35, $failures, (string) profile_similar_points($source, $far, $now));

$edge = $same;
$edge['height'] = 185;
$edge['last_login_time'] = date('Y-m-d H:i:s', $now - (60 * 86400));
check('magassag 5 cm', profile_similar_points($source, $edge, $now) === 135, $failures, (string) profile_similar_points($source, $edge, $now));

$wide = $same;
$wide['height'] = 191;
$wide['last_login_time'] = date('Y-m-d H:i:s', $now - (100 * 86400));
check('magassag 11 cm regi', profile_similar_points($source, $wide, $now) === 100, $failures, (string) profile_similar_points($source, $wide, $now));

$empty = array('build' => '', 'marital_status' => '- nincs kitöltve -', 'school' => '', 'height' => 0, 'last_login_time' => '');
check('ures nem von', profile_similar_points($source, $empty, $now) === 0, $failures, (string) profile_similar_points($source, $empty, $now));

$zero = $empty;
$zero['height'] = 0;
$sourceShort = $source;
$sourceShort['height'] = 0;
check('nulla magassag', profile_similar_points($sourceShort, $zero, $now) === 0, $failures);

$ranked = profile_similar_sort(array(
    array('user_id' => 20, 'score' => 10, 'login_ts' => 500),
    array('user_id' => 30, 'score' => 40, 'login_ts' => 100),
    array('user_id' => 10, 'score' => 40, 'login_ts' => 100),
    array('user_id' => 40, 'score' => 40, 'login_ts' => 0),
));
$order = array();
foreach ($ranked as $row) {
    $order[] = (int) $row['user_id'];
}
check('sorrend', $order === array(30, 10, 40, 20), $failures, implode(',', $order));

$pool = array();
$photos = array();
for ($i = 1; $i <= 14; $i++) {
    $pool[] = array('user_id' => $i, 'score' => 100 - $i, 'login_ts' => 1000 - $i);
    if ($i !== 2) {
        $photos[$i] = 9000 + $i;
    }
}
$taken = profile_similar_take($pool, $photos, 12);
$takenIds = array();
foreach ($taken as $row) {
    $takenIds[] = (int) $row['user_id'];
}
check('tizenketto', count($taken) === 12 && $takenIds[0] === 1 && !in_array(2, $takenIds, true) && $takenIds[11] === 13, $failures, implode(',', $takenIds));

$card = profile_similar_card(array(
    'user_id' => 1234567,
    'name' => to_db_charset('Anna'),
    'gender' => to_db_charset('nő'),
    'age' => 31,
    'city' => to_db_charset('Pécs'),
    'city_adj' => to_db_charset('pécsi'),
    'marital_status' => '',
    'is_vip' => 1,
    'is_vip_plus' => 0,
), 55);
check('kartya', $card['user_id'] === 1234567 && $card['gender'] === 'female' && $card['subscription'] === 'vip' && $card['marital_status'] === null && str_contains($card['photo'], '67/55_thumb250.jpg') && str_contains($card['photo_large'], '67/55_thumb400.jpg'), $failures);

$plus = profile_similar_card(array('user_id' => 20, 'is_vip' => 1, 'is_vip_plus' => 1, 'gender' => to_db_charset('férfi')), 1);
check('vip plus', $plus['subscription'] === 'vip_plus' && $plus['gender'] === 'male', $failures);

$recent = profile_similar_pool_query(5, to_db_charset('nő'), 30, 39, array(7, 8, 9), true, false);
check('friss slave szures', str_contains($recent['sql'], "m.status = 'active'") && str_contains($recent['sql'], "md.has_photo = 'yes'") && str_contains($recent['sql'], "md.visibility <> 'contacted'") && str_contains($recent['sql'], 'city.megye = ?') && str_contains($recent['sql'], 'INTERVAL 90 DAY') && str_contains($recent['sql'], 'LIMIT 80') && !str_contains($recent['sql'], 'f&#337;iskola') && !str_contains($recent['sql'], 'RAND()'), $failures);
check('friss kizaras', substr_count($recent['sql'], '?') === count($recent['params']) && $recent['types'] === 'siiiiii' && $recent['params'][2] === 30 && $recent['params'][3] === 40, $failures, $recent['types']);

$wideQuery = profile_similar_pool_query(2, to_db_charset('férfi'), 60, 100, array(1), false, true);
check('tág kör', !str_contains($wideQuery['sql'], 'INTERVAL 90 DAY') && str_contains($wideQuery['sql'], 'last_login_time IS NULL') && str_contains($wideQuery['sql'], 'f&#337;iskola') && $wideQuery['params'][3] === 101 && substr_count($wideQuery['sql'], '?') === count($wideQuery['params']), $failures);

$lib = file_get_contents(__DIR__ . '/../lib/profile_similar.php');
$api = file_get_contents(__DIR__ . '/../api/profile_similar.php');
check('lib olvashato', is_string($lib) && is_string($api), $failures);
check('csak slave', is_string($lib) && str_contains($lib, 'db(true)') && !preg_match('/\bdb\(\s*\)/', $lib) && !str_contains($lib, 'db(false)'), $failures);
check('nincs megtekintes', is_string($lib) && !str_contains($lib, 'profile_record_view') && !str_contains($lib, 'INSERT') && !str_contains($lib, 'UPDATE') && !str_contains($lib, 'DELETE'), $failures);
$selfAt = is_string($lib) ? strpos($lib, '$viewerId === $profileId') : false;
$memberAt = is_string($lib) ? strpos($lib, "profile_one('similar member'") : false;
check('sajat adatlap elobb', $selfAt !== false && $memberAt !== false && $selfAt < $memberAt, $failures);
check('kapu slave', is_string($lib) && str_contains($lib, "profile_one('similar member'") && str_contains($lib, 'true);') && !str_contains($lib, ', false)'), $failures);
check('api nev', is_string($api) && str_contains($api, "mgw2_api('profile_similar')"), $failures);

if ($failures > 0) {
    echo "FAIL: $failures\n";
    exit(1);
}
echo "OK\n";
exit(0);
