<?php
/**
 * A mobil séma SQL-jei adatbázis nélkül.
 * Futtatás: php tests/ducitars_schema_apply.test.php
 */

require_once __DIR__ . '/../scripts/ducitars_schema_apply.php';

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

$push = ducitars_schema_push_sql('ducitars', 'members_datas');
check('push vegere', str_contains($push, 'ADD COLUMN `alert_push_newsletter`'), $failures, $push);
check('vip uj ertek', str_contains(ducitars_schema_vip_to(), 'googleplay_rec') && str_contains(ducitars_schema_vip_to(), 'appstore_rec'), $failures);
check('vip regi nincs benne a cel elejen csak', str_starts_with(ducitars_schema_vip_from(), "enum(''"), $failures);

$creates = ducitars_schema_create_sql('ducitars', 'ducitars_logs');
check('refresh token', isset($creates['ducitars']['mgw2_refresh_tokens']), $failures);
check('badge', isset($creates['ducitars']['mgw2_badge_cursors']), $failures);
check('play vasarlas', isset($creates['ducitars_logs']['mgw2_play_purchase']), $failures);
check('apple vasarlas', isset($creates['ducitars_logs']['mgw2_apple_purchase']), $failures);
check('bug', isset($creates['ducitars_logs']['mgw2_bug_report']), $failures);
check('ai bio', isset($creates['ducitars_logs']['profile_ai_bio']), $failures);
check('tiz log tabla', count($creates['ducitars_logs']) === 10, $failures, (string) count($creates['ducitars_logs']));

try {
    ducitars_schema_push_sql('ducitars', 'vip');
    check('idegen tabla dob', false, $failures);
} catch (InvalidArgumentException $e) {
    check('idegen tabla dob', true, $failures);
}

if ($failures > 0) {
    echo "HIBA: $failures\n";
    exit(1);
}
echo "OK\n";
