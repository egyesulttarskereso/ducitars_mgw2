<?php
/**
 * Öntörlés: ok, levél, SQL, státusz. Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/account_delete.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/account_delete.php';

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

check('ok 0', account_delete_reason(0) === 0, $failures);
check('ok 255', account_delete_reason(255) === 255, $failures);
check('ok 12', account_delete_reason(12) === 12, $failures);
check('negativ', account_delete_reason(-1) === null, $failures);
check('tul nagy', account_delete_reason(256) === null, $failures);
check('szoveg', account_delete_reason('12') === null, $failures);
check('tort', account_delete_reason(1.0) === null, $failures);
check('null', account_delete_reason(null) === null, $failures);
check('bool', account_delete_reason(true) === null, $failures);

check('level 1', account_delete_mail_needed(1), $failures);
check('level 2', account_delete_mail_needed(2), $failures);
check('level 0 nincs', !account_delete_mail_needed(0), $failures);
check('level 3 nincs', !account_delete_mail_needed(3), $failures);

$mail = account_delete_mail_inner();
check('level szoveg', str_contains($mail, 'megtaláltad az igazit'), $failures);
check('nincs ertekeles', !str_contains($mail, 'Értékelem') && !str_contains($mail, 'segítsd') && !str_contains($mail, 'click/147'), $failures);

check('active tabla', account_delete_datas_table('active') === 'members_datas', $failures);
check('hibernalt tabla', account_delete_datas_table('hibernated') === 'members_datas_hibernated', $failures);
check('torolt nincs', account_delete_datas_table('deleted') === null, $failures);
check('registered nincs', account_delete_datas_table('registered') === null, $failures);
check('active mehet', account_delete_status_error('active') === null, $failures);
check('hibernalt mehet', account_delete_status_error('hibernated') === null, $failures);
check('torolt tiltva', account_delete_status_error('deleted') === 'A profil nem törölhető', $failures);

check('ferfi szamlalo', account_delete_gender_counter('férfi') === 'members_males', $failures);
check('no szamlalo', account_delete_gender_counter('nő') === 'members_females', $failures);

$shards = account_delete_contact_shards();
check('ezer shard', count($shards) === 1000, $failures);
check('elso shard', ($shards[0] ?? '') === 'contacts_0000', $failures);
check('utolso shard', ($shards[999] ?? '') === 'contacts_0999', $failures);

$contactSql = account_delete_contact_id_sql('ducitars_contacts', 'contacts_0007');
check('contact id sql', $contactSql === 'DELETE FROM `ducitars_contacts`.`contacts_0007` WHERE contact_id = ?', $failures);
check('rossz tabla', account_delete_contact_id_sql('ducitars_contacts', 'contacts-x') === null, $failures);

$archive = account_delete_archive_sql('members_datas');
$archiveHib = account_delete_archive_sql('members_datas_hibernated');
check('archive active', $archive === 'REPLACE INTO members_datas_archive SELECT * FROM members_datas WHERE id = ?', $failures);
check('archive hibernalt', $archiveHib === 'REPLACE INTO members_datas_archive SELECT * FROM members_datas_hibernated WHERE id = ?', $failures);
check('archive idegen', account_delete_archive_sql('members') === null, $failures);

check('refresh sql', account_delete_refresh_sql() === 'DELETE FROM mgw2_refresh_tokens WHERE member_id = ?', $failures);
check('badge sql', account_delete_badge_sql() === 'DELETE FROM mgw2_badge_cursors WHERE member_id = ?', $failures);
check('photo szamlalo', account_delete_photo_counter_sql() === "UPDATE counters SET counter = counter - ? WHERE name = 'photo_num'", $failures);
check('ferfi update', account_delete_counter_sql('members_males') === "UPDATE counters SET counter = counter - 1 WHERE name = 'members_males'", $failures);
check('idegen szamlalo', account_delete_counter_sql('photo_users') === null, $failures);

$lib = file_get_contents(__DIR__ . '/../lib/account_delete.php');
check('nincs slave', is_string($lib) && !str_contains($lib, 'db(true)'), $failures);
check('libben mindket mgw2', is_string($lib) && str_contains($lib, 'mgw2_refresh_tokens') && str_contains($lib, 'mgw2_badge_cursors'), $failures);

mgw2_api('account_delete');
check('api komment', is_string($archive) && str_starts_with(mgw2_sql($archive), "-- mgw2 API account_delete\n"), $failures);

$endpoint = file_get_contents(__DIR__ . '/../api/account_delete.php');
check('session kell', is_string($endpoint) && str_contains($endpoint, 'require_user_auth'), $failures);
check('ok a jsonbol', is_string($endpoint) && str_contains($endpoint, 'account_delete_request_reason'), $failures);
check('nincs userid a kliensnek', is_string($endpoint) && !str_contains($endpoint, 'userid'), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
