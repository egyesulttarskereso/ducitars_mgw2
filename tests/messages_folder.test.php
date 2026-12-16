<?php
/**
 * Csevegés mappa: parse és SQL. Adatbázis nélkül.
 *
 * Futtatás: php tests/messages_folder.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('messages_folder');
require_once __DIR__ . '/../lib/messages_folder.php';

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

check('hianyzo partner', messages_folder_parse(array('action' => 'trash'))['error'] === 'Sikertelen', $failures);
check('hianyzo action', messages_folder_parse(array('partner_id' => 1911285))['error'] === 'Sikertelen', $failures);
check('nulla partner', messages_folder_parse(array('partner_id' => 0, 'action' => 'trash'))['error'] === 'Sikertelen', $failures);
check('szoveg partner', messages_folder_parse(array('partner_id' => 'abc', 'action' => 'trash'))['error'] === 'Sikertelen', $failures);
check('tul nagy partner', messages_folder_parse(array('partner_id' => MESSAGES_THREAD_MEMBER_MAX + 1, 'action' => 'trash'))['error'] === 'Sikertelen', $failures);
check('idegen action', messages_folder_parse(array('partner_id' => 1911285, 'action' => 'archive'))['error'] === 'Sikertelen', $failures);
check('ures action', messages_folder_parse(array('partner_id' => 1911285, 'action' => ''))['error'] === 'Sikertelen', $failures);
$parsed = messages_folder_parse(array('partner_id' => 1911285, 'action' => 'trash'));
check('szemet', !isset($parsed['error']) && $parsed['partner_id'] === 1911285 && $parsed['action'] === 'trash', $failures);
check('szoveges partner', messages_folder_parse(array('partner_id' => '1915011', 'action' => 'restore'))['action'] === 'restore', $failures);
check('torles', messages_folder_parse(array('partner_id' => 100001, 'action' => 'delete'))['action'] === 'delete', $failures);

$trash = messages_folder_sql('ducitars_mail', 'mail_0870', 'trash');
check('szemetes update', str_contains($trash, 'UPDATE `ducitars_mail`.`mail_0870`') && str_contains($trash, "folder_name = 'Szemetes'"), $failures);
check('szemetes feltetel', str_contains($trash, 'sender_id = ?') && str_contains($trash, 'recipient_id = ?') && str_contains($trash, 'owner_id = ?'), $failures);
check('szemetes harom kotes', substr_count($trash, '?') === 3, $failures);
$restore = messages_folder_sql('ducitars_mail', 'mail_0870', 'restore');
check('visszaallitas ures', str_contains($restore, "folder_name = ''") && !str_contains($restore, 'Szemetes'), $failures);
$delete = messages_folder_sql('ducitars_mail', 'mail_0870', 'delete');
check('torles delete', str_starts_with($delete, 'DELETE FROM `ducitars_mail`.`mail_0870`') && !str_contains($delete, 'UPDATE'), $failures);
check('torles feltetel', str_contains($delete, 'sender_id = ?') && substr_count($delete, '?') === 3, $failures);

$marked = mgw2_sql($trash);
check('api komment', str_starts_with($marked, "-- mgw2 API messages_folder\n"), $failures, substr($marked, 0, 40));

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
