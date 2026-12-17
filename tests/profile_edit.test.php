<?php
/**
 * Profilszerkesztés tiszta döntései. Adatbázis és levél nélkül.
 *
 * Futtatás: php tests/profile_edit.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('profile_edit');
require_once __DIR__ . '/../lib/profile_edit.php';

if (!defined('MGW2_TEST_CAPTURE')) {
    define('MGW2_TEST_CAPTURE', true);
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

function capture(callable $call): ApiResponseException
{
    try {
        $call();
    } catch (ApiResponseException $e) {
        return $e;
    }
    throw new RuntimeException('nem dobott választ');
}

check('tabla active', profile_edit_datas_table('active') === 'members_datas', $failures);
check('tabla gold', profile_edit_datas_table('gold') === 'members_datas', $failures);
check('tabla hibernated', profile_edit_datas_table('hibernated') === 'members_datas_hibernated', $failures);
check('tabla deleted', profile_edit_datas_table('deleted') === null, $failures);

check('bak', profile_edit_zodiac(1, 20) === to_db_charset('bak'), $failures);
check('vizonto', profile_edit_zodiac(1, 21) === to_db_charset('vízönt&#337;'), $failures);
check('februar 19', profile_edit_zodiac(2, 19) === to_db_charset('vízönt&#337;'), $failures);
check('februar 20', profile_edit_zodiac(2, 20) === to_db_charset('halak'), $failures);
check('szuz', profile_edit_zodiac(9, 10) === to_db_charset('sz&#369;z'), $failures);

$district = profile_edit_residence('0', '5', '-1');
check('kerulet', ($district['city'] ?? 0) === 501 && ($district['district'] ?? '') === 'I', $failures);
$asia = profile_edit_residence('5001', '', '');
check('azsia', ($asia['city'] ?? 0) === 5001 && ($asia['district'] ?? '') === '', $failures);
$europe = profile_edit_residence('5000', '5000', '');
check('europa egyeb', ($europe['city'] ?? 0) === 5000, $failures);
$needRegion = profile_edit_residence('5000', '6000', '');
check('orszagresz', ($needRegion['error'] ?? '') === 'Válassz országrészt!', $failures);
$needCounty = profile_edit_residence('0', '', '10');
check('megye', ($needCounty['error'] ?? '') === 'Válassz megyét!', $failures);
$otherEu = profile_edit_residence('5000', '255', '9');
check('europa 255', ($otherEu['city'] ?? 0) === 5000, $failures);

$place = profile_edit_place(501, 'I', 5);
check('vissza kerulet', $place['continent'] === '0' && $place['county'] === '5' && $place['city'] === '-1', $failures);
$continent = profile_edit_place(5003, '', 0);
check('vissza kontinens', $continent['continent'] === '5003' && $continent['city'] === '', $failures);

$settingsSalt = 'cafebabe';
$settingsStored = password_enc_from_password('Ab1!', $settingsSalt);
check('beallitas sha1+so', $settingsStored === sha1('Ab1!' . $settingsSalt) . $settingsSalt && password_enc_matches('Ab1!', $settingsStored), $failures);
$settingsSrc = (string) file_get_contents(__DIR__ . '/../lib/profile_edit.php');
check(
    'beallitas a sha1 formatumot irja',
    str_contains($settingsSrc, 'password_enc_from_password($parsed[\'password\'])')
        && !str_contains($settingsSrc, 'legacy_aes_encrypt_hex'),
    $failures
);
check('jelszo jo', profile_edit_password_ok('Ab1!'), $failures);
check('jelszo rovid', profile_edit_password_ok('ab1') === false, $failures);
check('jelszo ekezet', profile_edit_password_ok('áéíó') === false, $failures);
check('spam', profile_edit_favourite_spam('nézd a www.pelda.hu oldalt'), $failures);
check('nem spam', profile_edit_favourite_spam('Büszkeség és balítélet') === false, $failures);

$langs = profile_edit_languages(array('angol', 'német'));
check('nyelv sorrend', $langs === to_db_charset('német,angol'), $failures);
check('nyelv hibas', profile_edit_languages(array('orosz')) === null, $failures);
$hobbies = profile_hobbies();
check('hobbi', profile_edit_interests(array($hobbies[2], $hobbies[0])) === '1,3', $failures);

check('szoke tarolas', profile_edit_choice('szőke', profile_edit_filled_choices('hair_color')) === to_db_charset('sz&#337;ke'), $failures);
check('mod', profile_edit_mod_type('about', 'name') === 'name,about', $failures);
check('mod dupla', profile_edit_mod_type('name,about', 'about') === 'name,about', $failures);

$short = profile_edit_plain('rövid', 100, 1000);
check('rovid leiras', isset($short['error']), $failures);
$long = profile_edit_plain(str_repeat('abcde ', 200), 0, 1000);
check('hosszu leiras', ($long['error'] ?? '') === 'A leírás legfeljebb 1000 karakter lehet', $failures);
$okAbout = profile_edit_plain(str_repeat('abcde.', 20), 100, 1000);
check('szaz karakter', isset($okAbout['text']) && strlen($okAbout['text']) === 120, $failures);
$quoted = profile_edit_plain(str_repeat('abcde.', 18) . ' „Mit?” – vár…', 100, 1000);
$quotedShown = isset($quoted['text']) ? profile_utf($quoted['text']) : '';
check(
    'leiras idezojel',
    str_contains($quotedShown, '„Mit?”') && str_contains($quotedShown, '–') && str_contains($quotedShown, '…'),
    $failures,
    $quotedShown
);

list($swappedMin, $swappedMax) = profile_edit_span(40, 18);
check('csere', $swappedMin === 18 && $swappedMax === 40, $failures);
check('kod', substr_count(profile_edit_auth_code(7, 10, 'a@b.hu'), '-') === 2, $failures);
$mail = profile_edit_mail_inner('Anna', 'regi@pelda.hu', 'uj@pelda.hu', 'abc');
check('level link', str_contains($mail, 'do_email_change_approve.tars?auth_code=abc'), $failures);
check('level ugyfelszolgalat', str_contains($mail, INFO_MAIL_ADDRESS), $failures);

$emptyName = capture(static function (): void {
    profile_edit_parse_myself(array('name' => '   '));
});
check('ures nev', $emptyName->status === 400 && $emptyName->payload['error'] === 'Üres vagy fenntartott név, válassz másikat!', $failures);

$myself = array(
    'name' => 'Anna',
    'gender' => 'nő',
    'birth_year' => 1990,
    'birth_month' => 1,
    'birth_day' => 20,
    'mobile_prefix' => '3620',
    'mobile_postfix' => '',
    'sexuality' => 'heteroszexuális',
    'continent' => 0,
    'county' => 5,
    'city' => -2,
    'children' => 'nincsenek',
    'children_want' => 'nem',
    'marital_status' => 'egyedülálló',
    'height' => 170,
    'build' => 'átlagos',
    'hair_color' => 'szőke',
    'eye_color' => 'zöld',
    'school' => 'egyetem',
    'job' => 'IT',
    'job_type' => 'teljes munkaidőben',
    'humor' => array('átlagos'),
    'smoking' => '- nincs kitöltve -',
    'drinking' => 'nem',
    'languages' => array('angol'),
    'interests' => array($hobbies[0]),
    'favourites' => array(
        'book' => '', 'food' => '', 'drink' => '', 'film' => '', 'music' => '',
        'hobby' => '', 'actor' => '', 'picture' => '', 'place' => '', 'season' => '',
    ),
    'about_me' => str_repeat('abcde.', 20),
);
$parsed = profile_edit_parse_myself($myself);
check('mentes nev', $parsed['name'] === to_db_charset('Anna'), $failures);
check('mentes kerulet', $parsed['city'] === 501 && $parsed['district'] === 'II', $failures);
check('mentes csillag', $parsed['zodiac'] === to_db_charset('bak'), $failures);
check('mentes haj', $parsed['choices']['hair_color'] === to_db_charset('sz&#337;ke'), $failures);
check('mentes dohany', $parsed['choices']['smoking'] === to_db_charset('- nincs kitöltve -'), $failures);

$flags = array();
foreach (array_keys(profile_edit_setting_flags()) as $key) {
    $flags[$key] = true;
}
$flags['alert_moderation'] = false;
$flags['alert_newbie'] = true;
$flags['password'] = '';
$flags['password_confirm'] = '';
$settings = profile_edit_parse_settings($flags);
check('moderálas ki', $settings['flags']['alert_moderation'] === 'off', $failures);
check('uj tag', $settings['flags']['alert_newbie'] === '1', $failures);
check('jelszo ures', $settings['password'] === '', $failures);
$flags['password'] = 'Abcd1';
$flags['password_confirm'] = 'Abcd2';
$mismatch = capture(static function () use ($flags): void {
    profile_edit_parse_settings($flags);
});
check('jelszo elter', $mismatch->status === 400, $failures);
check('push hiany', $settings['push'] === array(), $failures);
$flags['password'] = '';
$flags['password_confirm'] = '';
$flags['push_mail'] = true;
$flags['push_favourite'] = false;
$flags['push_seen_me'] = true;
$flags['push_newsletter'] = false;
$withPush = profile_edit_parse_settings($flags);
check(
    'push yes no',
    $withPush['push'] === array(
        'push_mail' => 'yes',
        'push_favourite' => 'no',
        'push_seen_me' => 'yes',
        'push_newsletter' => 'no',
    ),
    $failures
);
$flags['push_mail'] = 'yes';
$badPush = capture(static function () use ($flags): void {
    profile_edit_parse_settings($flags);
});
check('push nem bool', $badPush->status === 400 && $badPush->payload['error'] === 'Hibás kapcsoló', $failures);

$ideal = array(
    'seen_by' => array('female' => array('heteroszexuális'), 'male' => array()),
    'look_for' => array('female' => array(), 'male' => array('biszexuális')),
    'age_min' => 40,
    'age_max' => 25,
    'seen_age_min' => 18,
    'seen_age_max' => 90,
    'height_min' => 0,
    'height_max' => 180,
    'build' => array('telt'),
    'children' => array(),
    'children_want' => array(),
    'zodiac' => array('szűz'),
    'hair_color' => array(),
    'eye_color' => array(),
    'marital_status' => array('külön él házastársától'),
    'school' => array(),
    'job' => array(),
    'job_type' => array(),
    'humor' => array(),
    'smoking' => array(),
    'drinking' => array(),
    'horoscope' => array(),
    'about' => '',
);
$idealParsed = profile_edit_parse_ideal($ideal);
check('kor csere', $idealParsed['age_min'] === 25 && $idealParsed['age_max'] === 40, $failures);
check('szuz set', $idealParsed['lists']['zodiac'] === to_db_charset('sz&#369;z'), $failures);
$ideal['radius'] = 50;
$withOptional = profile_edit_parse_ideal($ideal);
check('sugar', $withOptional['optional']['radius'] === 50, $failures);

$storedLetters = to_db_charset('áéíóöúü');
$storedOe = to_db_charset(profile_edit_entities('ő ű'));
$rawRow = array(
    'name' => to_db_charset('Felhasználó'),
    'gender' => to_db_charset('nő'),
    'sexuality' => to_db_charset('heteroszexuális'),
    'smoking' => to_db_charset('nem dohányzom'),
    'drinking' => to_db_charset('csak módjával iszom'),
    'children' => to_db_charset('még nincsenek'),
    'school' => 'f&#337;iskola',
    'marital_status' => 'hajadon / n&#337;tlen',
    'build' => 'sportos',
    'piercing' => 'nincs',
    'about_me' => $storedLetters . ' ' . $storedOe,
    'favourite_book' => to_db_charset('Árvíztűrő'),
    'language' => to_db_charset('német') . ',angol',
    's_children' => to_db_charset('még nincsenek'),
    's_zodiac' => 'sz&#369;z',
    's_school' => 'f&#337;iskola',
    's_about' => $storedLetters . ' ' . $storedOe,
    'interests' => '1',
    'email' => 'anna@example.com',
    'alert_push_mail' => 'yes',
    'alert_push_favourite' => 'no',
    'alert_push_seen_me' => 'yes',
    'alert_push_newsletter' => 'no',
);
$shown = profile_edit_payload($rawRow, false);
$json = json_encode($shown, JSON_UNESCAPED_UNICODE);
check('json nev', is_string($json) && str_contains($json, 'Felhasználó') && !str_contains($json, 'Ă'), $failures);
check('json nem', $shown['myself']['gender'] === 'nő', $failures);
check('json irany', $shown['myself']['sexuality'] === 'heteroszexuális', $failures);
check('json dohany', $shown['myself']['smoking'] === 'nem dohányzom', $failures);
check('json ital', $shown['myself']['drinking'] === 'csak módjával iszom', $failures);
check('json gyerek', $shown['myself']['children'] === 'még nincsenek', $failures);
check('json iskola', $shown['myself']['school'] === 'főiskola', $failures);
check('json csalad', $shown['myself']['marital_status'] === 'hajadon / nőtlen', $failures);
check('json ekezet', $shown['myself']['about_me'] === 'áéíóöúü ő ű', $failures);
check('json kedvenc', $shown['myself']['favourites']['book'] === 'Árvíztűrő', $failures);
check('json nyelv', $shown['myself']['languages'] === array('német', 'angol'), $failures);
check('json ideal gyerek', $shown['ideal']['children'] === array('még nincsenek'), $failures);
check('json ideal szuz', $shown['ideal']['zodiac'] === array('szűz'), $failures);
check('json ideal iskola', $shown['ideal']['school'] === array('főiskola'), $failures);
check('json ideal about', $shown['ideal']['about'] === 'áéíóöúü ő ű', $failures);
check('json hobbi', $shown['myself']['interests'] === array(profile_hobbies()[0]), $failures);
check('json push level', $shown['settings']['push_mail'] === true, $failures);
check('json push kedvenc', $shown['settings']['push_favourite'] === false, $failures);
check('json push latta', $shown['settings']['push_seen_me'] === true, $failures);
check('json push hirlevel', $shown['settings']['push_newsletter'] === false, $failures);

if ($failures > 0) {
    echo "FAILED: $failures\n";
    exit(1);
}
echo "OK\n";
