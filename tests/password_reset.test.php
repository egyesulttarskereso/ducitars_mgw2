<?php
/**
 * Elfelejtett jelszó: címellenőrzés, SQL és a levél linkje. Adatbázis nélkül.
 *
 * Futtatás: php tests/password_reset.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/password_reset.php';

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

$missing = 'Nincs ilyen élő e-mail cím az adatbázisban! Ellenőrizd, hogy jó emailcímet írtál-e be.';
check('ures', password_reset_email_error('') === $missing, $failures);
check('jo cim', password_reset_email_error('anna@example.com') === null, $failures);
check('nincs kukac', password_reset_email_error('anna.example.com') === $missing, $failures);
check('sorvege', password_reset_email_error("anna@example.com\n") === $missing, $failures);
check('tul hosszu', password_reset_email_error(str_repeat('a', 96) . '@b.hu') === $missing, $failures);

$active = password_reset_sql('members_datas');
$hibernated = password_reset_sql('members_datas_hibernated');
check('aktiv sql', is_string($active) && str_contains($active, 'members_datas mb') && str_contains($active, "status <> 'deleted'"), $failures);
check('hibernalt sql', is_string($hibernated) && str_contains($hibernated, 'members_datas_hibernated mb'), $failures);
check('idegen tabla', password_reset_sql('members') === null, $failures);
check('token rovid', password_reset_token_ok('AB') === false, $failures);
check('token hex', password_reset_token_ok(str_repeat('A1', 16)), $failures);

$badPassword = 'Hibás jelszó. Legalább 4, legfeljebb 20 karakteres legyen, és ékezet nélküli betűket, számokat és !@#$% karaktereket használhatsz.';
check('jelszo elter', password_reset_password_error('Ab12', 'Ab13') === 'Nem egyezik a két jelszó.', $failures);
check('jelszo rovid', password_reset_password_error('Ab1', 'Ab1') === $badPassword, $failures);
check('jelszo ekezet', password_reset_password_error('áéíó', 'áéíó') === $badPassword, $failures);
check('jelszo jo', password_reset_password_error('Ab1!', 'Ab1!') === null, $failures);
check('csere aktiv', password_reset_update_sql('active') === 'UPDATE members_datas SET password_enc = ? WHERE id = ?', $failures);
check('csere registered', password_reset_update_sql('registered') === 'UPDATE members_datas SET password_enc = ? WHERE id = ?', $failures);
check('csere hibernalt', password_reset_update_sql('hibernated') === 'UPDATE members_datas_hibernated SET password_enc = ? WHERE id = ?', $failures);
check('csere torolt', password_reset_update_sql('deleted') === null, $failures);
check('kereses statusz', str_contains(password_reset_member_sql(), "status IN ('active', 'hibernated', 'registered')"), $failures);

$token = str_repeat('AB', 16);
$mail = password_reset_mail('Anna <script>', $token, 'https://www.ducitars.hu/');
$link = 'https://www.ducitars.hu/elfelejtett_jelszo/' . $token;
check('targy', $mail['subject'] === HEAD_TITLE . ' - Elfelejtett jelszó', $failures, $mail['subject']);
check('mondat', str_contains($mail['body'], 'Itt tudod megváltoztatni a régi jelszavadat.'), $failures, $mail['body']);
check('gomb', str_contains($mail['body'], '<a href="' . $link . '" target="_blank"') && str_contains($mail['body'], '>Kattints ide</a>'), $failures, $mail['body']);
check('nincs szoveges link', !str_contains($mail['body'], '>Kattints ide</a> hogy'), $failures);
check('kek', str_contains($mail['body'], 'bgcolor="#0077CD"') && str_contains($mail['body'], 'v:roundrect'), $failures);
check('jelszo nincs a linkben', !str_contains($mail['body'], 'edt_password'), $failures);
check('nev kiemelve', str_contains($mail['body'], 'Anna &lt;script&gt;'), $failures, $mail['body']);
check('site link', str_contains($mail['body'], 'href="https://www.ducitars.hu"'), $failures);

$resetSalt = '0123abcd';
$resetStored = password_enc_from_password('Ab1!', $resetSalt);
check('csere sha1+so', $resetStored === sha1('Ab1!' . $resetSalt) . $resetSalt && strlen($resetStored) === 48, $failures);
check('csere egyezes', password_enc_matches('Ab1!', $resetStored) && password_enc_matches('Ab12', $resetStored) === false, $failures);
$resetFresh = password_enc_from_password('Ab1!');
$resetFreshSalt = substr($resetFresh, -8);
check(
    'uj so a regisztracio mintaja',
    strlen($resetFreshSalt) === 8
        && ctype_xdigit($resetFreshSalt)
        && $resetFresh === sha1('Ab1!' . $resetFreshSalt) . $resetFreshSalt,
    $failures
);
$confirmSrc = (string) file_get_contents(__DIR__ . '/../api/password_reset_confirm.php');
check(
    'confirm a sha1 formatumot irja',
    str_contains($confirmSrc, 'password_enc_from_password(request_field(\'password\'))')
        && !str_contains($confirmSrc, 'legacy_aes_encrypt_hex'),
    $failures
);

exit($failures === 0 ? 0 : 1);
