<?php
/**
 * A megjegyzett session napi belépésideje. DB nélkül: a napellenőrzés
 * és a két SQL. Futtatás: php tests/member_last_login.test.php
 */

require_once __DIR__ . '/../lib/member_session.php';

$failures = 0;

function check(string $label, bool $condition, int &$failures, string $detail = ''): void
{
    if ($condition) {
        echo "PASS: $label\n";
        return;
    }
    echo "FAIL: $label" . ($detail !== '' ? " ($detail)" : '') . "\n";
    $failures++;
}

check('ma mar megvolt', member_last_login_due('2026-11-23', '2026-11-23') === false, $failures);
check('masik nap', member_last_login_due('2026-11-22', '2026-11-23'), $failures);
check('hianyzo nap', member_last_login_due(null, '2026-11-23'), $failures);
check('ures nap', member_last_login_due('', '2026-11-23'), $failures);

$advance = member_last_login_advance_sql();
check('frissites regi nap', str_contains($advance, 'last_login_time < CURDATE()'), $failures);
check('frissites nulla datum', str_contains($advance, "last_login_time = '0000-00-00 00:00:00'"), $failures);
check('frissites egy parameter', substr_count($advance, '?') === 1, $failures);

$find = member_last_login_find_sql();
check('meglevo sor', str_contains($find, 'SELECT id FROM members_last_login_time') && substr_count($find, '?') === 1, $failures);

$insert = member_last_login_insert_sql();
check('beszuras hianyzo sor', str_contains($insert, 'INSERT INTO members_last_login_time'), $failures);
check('beszuras egy parameter', substr_count($insert, '?') === 1, $failures);

$source = file_get_contents(__DIR__ . '/../lib/member_session.php');
check('a regi session hianya nem direkt olvasas', str_contains($source, "\$_SESSION['last_login_day'] ?? null"), $failures);
$touch = '';
if (preg_match('/function member_touch_last_login\(.*?\n\}/s', $source, $match) === 1) {
    $touch = $match[0];
}
check('a napi iras nem irja a session elozo belepeset', $touch !== '' && !str_contains($touch, "['last_login_time']"), $failures);
check('a jelszavas belepes jelzi a napot', str_contains($source, "if (\$advanceLastLogin) {\n        \$_SESSION['last_login_day'] = member_last_login_day();"), $failures);

$auth = file_get_contents(__DIR__ . '/../lib/session_token.php');
check('a vedett keres meghivja', str_contains($auth, 'member_touch_last_login((int) $_SESSION[\'sess_member_id\']);'), $failures);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
