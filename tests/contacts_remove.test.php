<?php
/**
 * Kapcsolat törlés: parse és a két DELETE. Adatbázis nélkül.
 *
 * Futtatás: php tests/contacts_remove.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('contacts_remove');
require_once __DIR__ . '/../lib/contacts_remove.php';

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

$me = 100501;
check('hianyzo tipus', isset(contacts_remove_parse(array('partner_ids' => array(2)), $me)['error']), $failures);
check('level tipus', isset(contacts_remove_parse(array('type' => 'levél', 'partner_ids' => array(2)), $me)['error']), $failures);
check('forum tipus', isset(contacts_remove_parse(array('type' => 'fórum', 'partner_ids' => array(2)), $me)['error']), $failures);
check('ures lista', isset(contacts_remove_parse(array('type' => 'kedvenc', 'partner_ids' => array()), $me)['error']), $failures);
check('sajat id', isset(contacts_remove_parse(array('type' => 'tiltott', 'partner_ids' => array(2, $me)), $me)['error']), $failures);
check('szoveg id', isset(contacts_remove_parse(array('type' => 'kedvenc', 'partner_ids' => array('abc')), $me)['error']), $failures);
$tooMany = array();
for ($i = 1; $i <= 21; $i++) {
    $tooMany[] = $i + 10;
}
check('huszonegy', isset(contacts_remove_parse(array('type' => 'kedvenc', 'partner_ids' => $tooMany), $me)['error']), $failures);

$parsed = contacts_remove_parse(array('type' => ' érdektelen ', 'partner_ids' => array(12, '12', 13)), $me);
check('osszevonas', !isset($parsed['error']) && $parsed['type'] === 'érdektelen' && $parsed['partner_ids'] === array(12, 13), $failures);
$csv = contacts_remove_parse(array('type' => 'kedvenc', 'partner_ids' => '20, 21,20'), $me);
check('vesszo', !isset($csv['error']) && $csv['partner_ids'] === array(20, 21), $failures);

$stored = contacts_add_stored_type('érdektelen');
$shard = contacts_remove_delete_sql('ducitars_contacts', 'contacts_0501', 2);
$central = contacts_remove_delete_sql('ducitars_contacts', 'contacts', 2);
check('shard sql', is_string($shard) && str_contains($shard, 'DELETE FROM `ducitars_contacts`.`contacts_0501`') && str_contains($shard, 'owner_id = ? AND contact_type = ? AND contact_id IN (?,?)'), $failures);
check('kozponti sql', is_string($central) && str_contains($central, 'DELETE FROM `ducitars_contacts`.`contacts`') && substr_count((string) $central, '?') === 4, $failures);
check('nincs beszuras', is_string($shard) && !str_contains($shard, 'INSERT') && !str_contains((string) $central, 'INSERT'), $failures);
check('rossz tabla', contacts_remove_delete_sql('ducitars_contacts', 'contacts_501', 1) === null, $failures);
check('api komment', is_string($shard) && str_starts_with(mgw2_sql($shard), "-- mgw2 API contacts_remove\n"), $failures);
check('erdektelen bajt', $stored === to_db_charset('érdektelen'), $failures);

$lib = file_get_contents(__DIR__ . '/../lib/contacts_remove.php');
$api = file_get_contents(__DIR__ . '/../api/contacts_remove.php');
check('forras', is_string($lib) && is_string($api), $failures);
check('master', is_string($lib) && str_contains($lib, 'db()') && !str_contains($lib, 'db(true)'), $failures);
check('csendes push', is_string($lib) && str_contains($lib, "badge_push_deliver(\$memberId, '/kapcsolataim', false, '', '')"), $failures);
check('nincs level', is_string($lib) && !str_contains($lib, 'send_site_mail') && !str_contains($lib, 'INSERT'), $failures);
check('nincs sleep', is_string($lib) && !str_contains($lib, 'sleep('), $failures);
$deliver = is_string($lib) ? strstr($lib, 'function contacts_remove_deliver') : false;
check('csak a sajat shard', is_string($deliver) && substr_count($deliver, 'shard_contacts_table') === 1, $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
