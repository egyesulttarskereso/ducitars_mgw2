<?php
/**
 * Kapcsolat jelölés: parse, írásterv, kedvenc levél. Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/contacts_add.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('contacts_add');
require_once __DIR__ . '/../lib/contacts_add.php';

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

check('hianyzo partner', contacts_add_parse(array('type' => 'kedvenc'))['error'] === 'bad_request', $failures);
check('hianyzo tipus', contacts_add_parse(array('partner_id' => 1))['error'] === 'bad_request', $failures);
check('nulla partner', contacts_add_parse(array('partner_id' => 0, 'type' => 'kedvenc'))['error'] === 'bad_request', $failures);
check('szoveg partner', contacts_add_parse(array('partner_id' => 'abc', 'type' => 'kedvenc'))['error'] === 'bad_request', $failures);
check('tul nagy partner', contacts_add_parse(array('partner_id' => CONTACTS_ADD_MEMBER_MAX + 1, 'type' => 'tiltott'))['error'] === 'bad_request', $failures);
check('rossz tipus', contacts_add_parse(array('partner_id' => 12, 'type' => 'favorite'))['error'] === 'bad_request', $failures);
$trimmed = contacts_add_parse(array('partner_id' => 12, 'type' => ' kedvenc '));
check('szokozos tipus', !isset($trimmed['error']) && $trimmed['type'] === 'kedvenc', $failures);
$parsed = contacts_add_parse(array('partner_id' => '1915011', 'type' => 'érdektelen'));
check('szoveges partner', !isset($parsed['error']) && $parsed['partner_id'] === 1915011 && $parsed['type'] === 'érdektelen', $failures);

$stored = contacts_add_stored_type('érdektelen');
check('erdektelen bajt', $stored === to_db_charset('érdektelen') && strlen($stored) === 10, $failures, (string) strlen($stored));
check('kedvenc bajt', contacts_add_stored_type('kedvenc') === 'kedvenc', $failures);
check('kedvenc plafon', contacts_add_cap('kedvenc') === 200 && contacts_add_over_cap('kedvenc', 200) && !contacts_add_over_cap('kedvenc', 199), $failures);
check('tiltas plafon', contacts_add_cap('tiltott') === 100 && contacts_add_limit_error('tiltott') === 'ban_limit', $failures);
check('erdektelen plafon nelkul', contacts_add_cap('érdektelen') === null && !contacts_add_over_cap('érdektelen', 500), $failures);

$now = new DateTimeImmutable('2026-10-08', new DateTimeZone('Europe/Budapest'));
check('kor a szulinapon', contacts_add_age('1990-10-08', $now) === 36, $failures);
check('kor szulinap elott', contacts_add_age('1990-10-09', $now) === 35, $failures);
check('ures szulinap', contacts_add_age('0000-00-00', $now) === null, $failures);
check('ki vagy', contacts_add_public_who(36, 'nő', 'Budapest') === '36 éves nő, Budapest', $failures);
check('ki vagy nev nelkul', contacts_add_public_who(null, '', '') === 'Valaki', $failures);

$vip = contacts_add_favorite_mail(mail_send_brand('p'), true, 'Anna', 36, 'nő', 'Budapest', 100501);
check('vip targy', $vip['subject'] === 'Ducitárs.hu társkereső - Kedvencnek jelöltek téged!', $failures, $vip['subject']);
check('vip adatlap', str_contains($vip['body'], 'https://www.ducitars.hu/adatlap/100501/'), $failures);
check('vip nev', str_contains($vip['body'], 'Anna kedvencnek jelölt téged!'), $failures);
check('vip ses', $vip['ses'] === true, $failures);
check('nincs jelszo', !str_contains($vip['body'], 'password') && !str_contains($vip['body'], 'edt_'), $failures);

$free = contacts_add_favorite_mail(mail_send_brand('szenakazal'), false, 'Anna', 36, 'nő', 'Budapest', 100501);
check('ingyenes ki', str_contains($free['body'], '36 éves nő, Budapest kedvencnek jelölt téged!'), $failures);
check('ingyenes link', str_contains($free['body'], 'https://www.szenakazal.hu/elofizetesem?') && str_contains($free['body'], 'utm_content=nonVIPlink'), $failures);
check('ingyenes nem arul', !str_contains($free['body'], 'Anna') && !str_contains($free['body'], 'adatlap') && !str_contains($free['body'], '@'), $failures);
check('ingyenes nem ses', $free['ses'] === false, $failures);

$named = contacts_add_push_copy(true, 'Anna', 100501);
$anon = contacts_add_push_copy(false, 'Anna', 100501);
$blank = contacts_add_push_copy(true, '  ', 100501);
check('push nev', $named[0] === 'Anna' && $named[1] === 'Kedvencnek jelölt téged.' && $named[2] === '/adatlap/100501/', $failures);
check('push valaki', $anon[0] === 'Kedvencnek jelöltek' && $anon[1] === 'Valaki kedvencnek jelölt téged.' && $anon[2] === '/elofizetesem', $failures);
check('push ures nev', $blank[0] === 'Valaki' && $blank[1] === 'Kedvencnek jelölt téged.' && $blank[2] === '/adatlap/100501/', $failures);

$ban = contacts_add_write_plan(100501, 200567, 'tiltott', 'contacts_0501', 'contacts_0567');
$banText = '';
foreach ($ban as $step) {
    $banText .= $step['action'] . ' ' . $step['table'] . ' ' . $step['owner'] . ' ' . $step['contact'] . ' ' . $step['type'] . "\n";
}
check('tiltas torli a sajat kedvencet', str_contains($banText, 'delete contacts_0501 100501 200567 kedvenc'), $failures);
check('tiltas torli a sajat tiltast', str_contains($banText, 'delete contacts 100501 200567 tiltott'), $failures);
check('tiltas torli a partner kedvencet', str_contains($banText, 'delete contacts_0567 200567 100501 kedvenc'), $failures);
check('tiltas beszuras', str_contains($banText, 'insert contacts_0501 100501 200567 tiltott') && str_contains($banText, 'insert contacts 100501 200567 tiltott'), $failures);
check('tiltas nem erdektelen', !str_contains($banText, 'érdektelen') && !str_contains($banText, $stored), $failures);

$fav = contacts_add_write_plan(100501, 200567, 'kedvenc', 'contacts_0501', 'contacts_0567');
$favText = '';
foreach ($fav as $step) {
    $favText .= $step['action'] . ' ' . $step['table'] . ' ' . $step['owner'] . ' ' . $step['contact'] . ' ' . $step['type'] . "\n";
}
check('kedvenc nem nyul a partnerhez', !str_contains($favText, 'contacts_0567'), $failures);
check('kedvenc beszuras', str_contains($favText, 'insert contacts_0501 100501 200567 kedvenc'), $failures);

$un = contacts_add_write_plan(100501, 200567, 'érdektelen', 'contacts_0501', 'contacts_0567');
$unText = '';
foreach ($un as $step) {
    $unText .= $step['action'] . ' ' . $step['table'] . ' ' . $step['owner'] . ' ' . $step['contact'] . ' ' . $step['type'] . "\n";
}
check('erdektelen nem torol kedvencet', !str_contains($unText, 'kedvenc') && !str_contains($unText, 'tiltott') && !str_contains($unText, 'contacts_0567'), $failures);
check('erdektelen beszurja a bajtot', str_contains($unText, 'insert contacts_0501 100501 200567 ' . $stored), $failures);

$deleteSql = contacts_add_delete_sql('ducitars_contacts', 'contacts_0501');
$countSql = contacts_add_count_sql('ducitars_contacts');
$insertSql = contacts_add_insert_sql('ducitars_contacts', 'contacts');
check('torles harom parameter', substr_count($deleteSql, '?') === 3 && str_contains($deleteSql, '`ducitars_contacts`.`contacts_0501`'), $failures);
check('plafon active', str_contains($countSql, "m.status = 'active'") && str_contains($countSql, '`ducitars_contacts`.`contacts`'), $failures);
check('beszuras', str_contains($insertSql, 'INSERT') && substr_count($insertSql, '?') === 3, $failures);
check('api komment', str_starts_with(mgw2_sql($insertSql), "-- mgw2 API contacts_add\n"), $failures);

$lib = file_get_contents(__DIR__ . '/../lib/contacts_add.php');
$api = file_get_contents(__DIR__ . '/../api/contacts_add.php');
check('forras', is_string($lib) && is_string($api), $failures);
$deliver = is_string($lib) ? strstr($lib, 'function contacts_add_deliver') : false;
$notify = is_string($lib) ? strstr($lib, 'function contacts_add_notify') : false;
check(
    'tiltas ellenorzes iras elott',
    is_string($deliver) && strpos($deliver, "'banned'") !== false && strpos($deliver, 'contacts_add_write_plan') !== false && strpos($deliver, "'banned'") < strpos($deliver, 'contacts_add_write_plan'),
    $failures
);
check('lathato push', is_string($notify) && str_contains($notify, 'badge_push_deliver($partnerId, $copy[2], true'), $failures);
check('csendes push', is_string($deliver) && str_contains($deliver, "badge_push_deliver(\$partnerId, '/kapcsolataim', false"), $failures);
check('level', is_string($notify) && str_contains($notify, 'send_site_mail'), $failures);
check('nincs badge_push_member', is_string($lib) && !str_contains($lib, 'badge_push_member'), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
