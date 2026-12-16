<?php
/**
 * Profiljelentés indoklása, 24 órás ablaka és levéltörzse.
 * Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/profile_report.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('profile_report');
require_once __DIR__ . '/../lib/profile_report.php';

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

check('ures', profile_report_reason('   ') === null, $failures);
check('pont', profile_report_reason('.....') === null, $failures);
check('szam', profile_report_reason('1234567890') === null, $failures);
check('rovid', profile_report_reason('árvíztűrő') === null, $failures);
check('tiz', profile_report_reason('árvíztűrő!') === 'árvíztűrő!', $failures);
check('szoveg', profile_report_reason('  Ez egy rövid indoklás.  ') === 'Ez egy rövid indoklás.', $failures);
check('otven', profile_report_reason(str_repeat('a', 500)) === str_repeat('a', 500), $failures);
check('tul hosszu', profile_report_reason(str_repeat('a', 501)) === null, $failures);
check('nem szoveg', isset(profile_report_parse(array('member_id' => 9, 'reason' => 12))['error']), $failures);
check('hiany', profile_report_parse(array('member_id' => 9))['error'] === 'bad_request', $failures);

$now = '2026-10-29 12:00:00';
check('23 ora', profile_report_recent('2026-10-28 12:01:00', $now) === true, $failures);
check('24 ora', profile_report_recent('2026-10-28 12:00:00', $now) === false, $failures);

$site = rtrim(SITE_URL, '/');
check('boldika', profile_report_url('Boldika', 100498) === $site . '/adatlap-Boldika-c100498.html', $failures);
check('ekezet', profile_report_url('Kovács Anna', 100501) === $site . '/adatlap-Kovacs-Anna-c100501.html', $failures);

$mail = profile_report_mail(100498, 'Boldika', 100501, 'Kovács Anna', $now, 'Ez egy rövid indoklás.');
check('targy', $mail['subject'] === 'Profil jelentése: 100501', $failures);
check('jelento link', str_contains($mail['body'], '<a href="' . $site . '/adatlap-Boldika-c100498.html">'), $failures);
check('bejelentett link', str_contains($mail['body'], '<a href="' . $site . '/adatlap-Kovacs-Anna-c100501.html">'), $failures);

$insert = profile_report_insert_sql('ducitars_logs');
$recent = profile_report_recent_sql('ducitars_logs');
check('nincs ddl', !str_contains($insert, 'CREATE') && !str_contains($recent, 'CREATE') && str_contains($insert, 'profile_report'), $failures);

if ($failures > 0) {
    echo $failures . " failed\n";
    exit(1);
}
echo "ok\n";
