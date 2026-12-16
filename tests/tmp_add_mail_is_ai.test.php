<?php
/**
 * Az ideiglenes mail is_ai script azonosító- és SQL-ellenőrzése.
 * Adatbázis nélkül.
 *
 * Futtatás: php tests/tmp_add_mail_is_ai.test.php
 */

require_once __DIR__ . '/../scripts/tmp_add_mail_is_ai.php';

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

check('mail shard nev', mail_is_ai_table_ok('mail_0567'), $failures);
check('rovid nev kizarva', !mail_is_ai_table_ok('mail_567'), $failures);
check('idegen tabla kizarva', !mail_is_ai_table_ok('templates'), $failures);
check('sema nev', mail_is_ai_ident_ok('ducitars_mail'), $failures);
check('sema idezojel kizarva', !mail_is_ai_ident_ok('ducitars_mail`; DROP'), $failures);

$templates = mail_is_ai_templates_sql('ducitars_mail');
check(
    'templates sql',
    $templates === "ALTER TABLE `ducitars_mail`.`templates` ADD COLUMN `is_ai` ENUM('no','yes') NOT NULL DEFAULT 'no'",
    $failures,
    $templates
);
check('templates nem shard', !mail_is_ai_table_ok('templates'), $failures);

$sql = mail_is_ai_alter_sql('ducitars_mail', 'mail_0000');
check(
    'alter sql',
    $sql === "ALTER TABLE `ducitars_mail`.`mail_0000` ADD COLUMN `is_ai` ENUM('no','yes') NOT NULL DEFAULT 'no'",
    $failures,
    $sql
);

try {
    mail_is_ai_alter_sql('ducitars_mail', 'mail_x');
    check('rossz tabla dob', false, $failures);
} catch (InvalidArgumentException $e) {
    check('rossz tabla dob', true, $failures);
}

if ($failures > 0) {
    echo "HIBA: $failures\n";
    exit(1);
}
echo "OK\n";
