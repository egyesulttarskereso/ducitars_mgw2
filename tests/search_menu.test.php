<?php
/**
 * Keresés menü: egy SQL, az első auto a previous, a hand a saved.
 * Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/search_menu.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/search_menu.php';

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

$sql = search_menu_sql();
check('saved_searches', str_contains($sql, 'FROM saved_searches'), $failures);
check('member_id szuro', str_contains($sql, 'WHERE member_id = ?'), $failures);
check('csokkeno sorrend', str_contains($sql, 'ORDER BY search_date DESC, id DESC'), $failures);
check('id name page type', str_contains($sql, 'SELECT id, name, page, type'), $failures);
check('egy kotott', substr_count($sql, '?') === 1, $failures, (string) substr_count($sql, '?'));
check('nincs vars', !str_contains($sql, 'vars'), $failures);
check('nincs limit', !str_contains(strtolower($sql), 'limit'), $failures);
check('nincs tipus szuro', !str_contains($sql, 'type =') && !str_contains($sql, 'type IN'), $failures);
check('nincs ablakfuggveny', !str_contains($sql, 'ROW_NUMBER'), $failures);

mgw2_api('search_menu');
$marked = mgw2_sql($sql);
check('api komment', str_starts_with($marked, "-- mgw2 API search_menu\n"), $failures, substr($marked, 0, 40));

$empty = search_menu_from_rows(array());
check('ures previous', $empty['previous'] === null, $failures);
check('ures saved', $empty['saved'] === array(), $failures);
check('ures is siker', $empty['success'] === true, $failures);

$latinName = "Budapest, \xE1";
$split = search_menu_from_rows(array(
    array('id' => '9', 'name' => $latinName, 'page' => '3', 'type' => 'auto'),
    array('id' => '4', 'name' => 'Regi', 'page' => '1', 'type' => 'auto'),
    array('id' => '7', 'name' => 'Mentes', 'page' => '2', 'type' => 'hand'),
    array('id' => '2', 'name' => 'Masik', 'page' => '1', 'type' => 'hand'),
));
check('elso auto', is_array($split['previous']) && $split['previous']['id'] === 9, $failures);
check('auto lap', is_array($split['previous']) && $split['previous']['page'] === 3, $failures);
check('nev utf8', is_array($split['previous']) && $split['previous']['name'] === from_db_charset($latinName), $failures);
check('ket hand', count($split['saved']) === 2, $failures, (string) count($split['saved']));
check('hand sorrend', $split['saved'][0]['id'] === 7 && $split['saved'][1]['id'] === 2, $failures);
check('a valaszban nincs type', is_array($split['previous']) && !array_key_exists('type', $split['previous']) && !array_key_exists('type', $split['saved'][0]), $failures);
check('a valaszban nincs vars', is_array($split['previous']) && !array_key_exists('vars', $split['previous']), $failures);

$handOnly = search_menu_from_rows(array(
    array('id' => 5, 'name' => 'Csak mentes', 'page' => 1, 'type' => 'hand'),
));
check('hand nelkul auto', $handOnly['previous'] === null, $failures);
check('egy mentes', count($handOnly['saved']) === 1 && $handOnly['saved'][0]['name'] === 'Csak mentes', $failures);

$autoOnly = search_menu_from_rows(array(
    array('id' => 8, 'name' => 'Csak auto', 'page' => 0, 'type' => 'auto'),
));
check('auto nelkul mentes', $autoOnly['saved'] === array(), $failures);
check('nulla lap', is_array($autoOnly['previous']) && $autoOnly['previous']['page'] === 0, $failures);

$lib = file_get_contents(__DIR__ . '/../lib/search_menu.php');
check('a lekerdezes a slave-en megy', is_string($lib) && str_contains($lib, 'db(true)'), $failures);

$endpoint = file_get_contents(__DIR__ . '/../api/search_menu.php');
check('session kell', is_string($endpoint) && str_contains($endpoint, 'require_user_auth'), $failures);
check('a valasz a taghoz kotott', is_string($endpoint) && str_contains($endpoint, 'search_menu_for_member'), $failures);
check('a kliens nem ad userid-t', is_string($endpoint) && str_contains($endpoint, 'sess_member_id') && !str_contains($endpoint, '$_POST') && !str_contains($endpoint, 'php://input'), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
