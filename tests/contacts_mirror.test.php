<?php
/**
 * Contacts tükrözés: shardnév, kurzor, a pótló INSERT. Adatbázis nélkül.
 *
 * Futtatás: php tests/contacts_mirror.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('contacts_mirror');
require_once __DIR__ . '/../lib/contacts_mirror.php';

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

check('elso shard', contacts_mirror_table(0) === 'contacts_0000', $failures, (string) contacts_mirror_table(0));
check('kozepso shard', contacts_mirror_table(567) === 'contacts_0567', $failures, (string) contacts_mirror_table(567));
check('utolso shard', contacts_mirror_table(999) === 'contacts_0999', $failures, (string) contacts_mirror_table(999));
check('shard hataron tul', contacts_mirror_table(1000) === null && contacts_mirror_table(-1) === null, $failures);

$insert = contacts_mirror_missing_sql('ducitars_contacts', 'contacts_0567', true);
$count = contacts_mirror_missing_sql('ducitars_contacts', 'contacts_0567', false);
check('beszuras oszlopok', str_contains($insert, 'INSERT INTO `ducitars_contacts`.`contacts` (owner_id, contact_id, contact_type)'), $failures);
check('nincs id masolas', !str_contains($insert, '(id,') && !str_contains($insert, 's.id,'), $failures);
check('hiany vizsgalat', str_contains($insert, 'NOT EXISTS') && str_contains($insert, 'FORCE INDEX (`owner_id`)'), $failures);
check('ures tipus kimarad', str_contains($insert, 's.contact_type IS NOT NULL') && str_contains($insert, "s.contact_type <> ''"), $failures);
check('distinct', str_contains($insert, 'SELECT DISTINCT s.owner_id, s.contact_id, s.contact_type'), $failures);
check('szamlalas nem ir', str_starts_with($count, 'SELECT COUNT(*) AS missing') && !str_contains($count, 'INSERT'), $failures);
check('ablak a sajat id-n', str_contains(contacts_mirror_window_sql('ducitars_contacts', 'contacts_0000'), 'WHERE id >= ?') && str_contains(contacts_mirror_window_sql('ducitars_contacts', 'contacts_0000'), 'LIMIT 2000'), $failures);
check('kovetkezo id', contacts_mirror_next_id('0') === '1' && contacts_mirror_next_id('1999') === '2000', $failures);
check('tartomany', str_contains($insert, 's.id >= ? AND s.id <= ?'), $failures);
check('api komment', str_starts_with(mgw2_sql($insert), "-- mgw2 API contacts_mirror\n"), $failures);
$stepSrc = strstr((string) file_get_contents(__DIR__ . '/../lib/contacts_mirror.php'), 'function contacts_mirror_step');
check('csak master', is_string($stepSrc) && str_contains($stepSrc, 'db()') && !str_contains($stepSrc, 'db(true)') && !str_contains($stepSrc, 'db($apply'), $failures);
check('szelet keret', CONTACTS_MIRROR_BUDGET_SEC === 25.0 && CONTACTS_MIRROR_MAX_SCAN === 50000, $failures);

$ok = contacts_mirror_parse(array('shard' => 12, 'after_id' => '00015', 'apply' => false));
check('parse kurzor', !isset($ok['error']) && $ok['shard'] === 12 && $ok['after_id'] === '15' && $ok['apply'] === false, $failures);
$apply = contacts_mirror_parse(array('shard' => '0', 'after_id' => 0, 'apply' => 1));
check('parse potlas', !isset($apply['error']) && $apply['shard'] === 0 && $apply['after_id'] === '0' && $apply['apply'] === true, $failures);
check('rossz shard', isset(contacts_mirror_parse(array('shard' => 1000, 'after_id' => '0', 'apply' => false))['error']), $failures);
check('rossz kurzor', isset(contacts_mirror_parse(array('shard' => 1, 'after_id' => '-1', 'apply' => false))['error']), $failures);
check('hianyzo apply', isset(contacts_mirror_parse(array('shard' => 1, 'after_id' => '0'))['error']), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
