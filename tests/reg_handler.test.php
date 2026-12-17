<?php
/**
 * Regisztrációs profil szabályok DB nélkül.
 * Futtatás: php tests/reg_handler.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/reg_profile.php';
require_once __DIR__ . '/../lib/password_enc.php';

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

check('bak január 20', reg_zodiac(1, 20) === 'bak', $failures);
check('vizonto január 21', reg_zodiac(1, 21) === 'vízönt&#337;', $failures);
check('nyilas december 21', reg_zodiac(12, 21) === 'nyilas', $failures);
check('bak december 22', reg_zodiac(12, 22) === 'bak', $failures);
check('szuz augusztus 23', reg_zodiac(8, 23) === 'sz&#369;z', $failures);
check('merleg szeptember 23', reg_zodiac(9, 23) === 'mérleg', $failures);

check('ures prefix 7 jegy', reg_mobile_number('', '1234567') === '36201234567', $failures);
check('rovid szam ures', reg_mobile_number('3620', '123') === '', $failures);
check('szokoz a prefixben', reg_mobile_number('36 20', '1234567') === '36201234567', $failures);

$hetero = reg_sexuality('male', 'female');
check('ferfi not keres', $hetero['gender'] === 'férfi' && $hetero['sexuality'] === 'heteroszexuális' && $hetero['sexuality_female'] !== '', $failures);
$homo = reg_sexuality('female', 'female');
check('no not keres', $homo['gender'] === 'nő' && $homo['sexuality'] === 'homoszexuális', $failures);

check('dohanyzas nem', reg_smoking('nem') === 'nem', $failures);
check('dohanyzas regi szo', reg_smoking('nem dohányzom') === '- nincs kitöltve -', $failures);
check('dohanyzas ismeretlen', reg_smoking('pipa') === '- nincs kitöltve -', $failures);
check('csaladi allapot', reg_marital_status('hajadon / nőtlen') === 'egyedülálló', $failures);
check('hajszin entitas', reg_hair_color('szőke') === 'sz&#337;ke', $failures);
check('iskola entitas', reg_school('főiskola') === 'f&#337;iskola', $failures);
check('munka', reg_job('IT') === 'IT', $failures);
check('ures testalkat', reg_build('') === '- nincs kitöltve -', $failures);
check('gyerek', reg_children('nincsenek') === 'nincsenek', $failures);
check('magassag', reg_body_measure('180') === 180, $failures);
check('magassag ures', reg_body_measure('') === 0, $failures);
check('magassag plafon', reg_body_measure('999') === 255, $failures);
check('kerulet', reg_integer_to_roman(4) === 'IV', $failures);

$home = reg_residence('0', '5', '-4');
check('negativ varos kerulet', $home['city'] === '501' && $home['district'] === 'IV', $failures);
$farDistrict = reg_residence('0', '5', '-30');
check('kerulet a listan kivul', $farDistrict['city'] === '501' && $farDistrict['district'] === '', $failures);
$abroad = reg_residence('5001', '', '');
check('kontinens varos', $abroad['city'] === '5001', $failures);
$junkCity = reg_residence('0', '1', 'abc');
check('nem szam varos', $junkCity['city'] === '0', $failures);

check('spam bemutatkozas ures', reg_about_me('Gondoltam megíratom másokkal, ami nem azt jelenti, hogy...') === '', $failures);
check('reg idezojel', utf8_numeric_entities(reg_about_me('„Szia”')) === '„Szia”', $failures, reg_about_me('„Szia”'));
$regEmoji = reg_about_me('Szia 😀');
check('reg emoji', str_contains($regEmoji, '&#x1F600'), $failures, $regEmoji);
check('jelszo 4 jegy', preg_match('/^[0-9]{4}$/', reg_new_password()) === 1, $failures);
check('eletkor', reg_age_years('2000', '1', '1') !== null && reg_age_years('2000', '1', '1') >= 18, $failures);
check('hibas datum', reg_age_years('2000', '2', '31') === null, $failures);

$mail = reg_welcome_mail(1, 5, 'Anna', 'a@b.hu', '1234', 'Ducitárs.hu', 'https://www.ducitars.hu', 'info@ducitars.hu');
check('levelben jelszo', str_contains($mail['body'], '1234') && str_contains($mail['subject'], 'jelszavad'), $failures);
check('level torzs 13pt', str_contains($mail['body'], 'font-size:13pt'), $failures);
check(
    'jelszo uj sor es kiemeles',
    str_contains($mail['body'], 'font-size:16pt;font-weight:bold;line-height:140%">Jelszó: 1234</span><br>(a Profilszerkesztésben megváltoztathatod)')
        && str_contains($mail['body'], 'font-size:16pt;font-weight:bold;line-height:140%">E-mail: a@b.hu</span>'),
    $failures
);
check('segitseg info', str_contains($mail['body'], 'info@ducitars.hu'), $failures);
$mailAlt = reg_welcome_mail(2, 1, 'Anna', 'a@b.hu', '1234', 'Ducitárs.hu', 'https://www.ducitars.hu', 'info@ducitars.hu');
check(
    'masik valtozat ugyanaz a jelszosor',
    str_contains($mailAlt['body'], 'Jelszó: 1234</span><br>(a Profilszerkesztésben megváltoztathatod)'),
    $failures
);

$regSalt = 'deadbeef';
$regStored = password_enc_from_password('1234', $regSalt);
check('reg sha1+so', $regStored === sha1('1234' . $regSalt) . $regSalt && password_enc_matches('1234', $regStored), $failures);
$regSrc = (string) file_get_contents(__DIR__ . '/../api/reg_handler.php');
check(
    'reg a sha1 formatumot irja',
    str_contains($regSrc, 'password_enc_from_password($password)')
        && str_contains($regSrc, 'password_enc = ?')
        && !str_contains($regSrc, 'password_enc = HEX(AES_ENCRYPT'),
    $failures
);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
