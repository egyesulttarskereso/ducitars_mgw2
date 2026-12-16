<?php
/**
 * Mentett keresés törlése: az id és a hand DELETE. Adatbázis nélkül.
 *
 * Futtatás: php tests/search_delete.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('search_delete');
require_once __DIR__ . '/../lib/search_delete.php';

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

check('null', search_delete_parse_id(null) === null, $failures);
check('ures', search_delete_parse_id('') === null, $failures);
check('nulla', search_delete_parse_id(0) === null, $failures);
check('nulla szoveg', search_delete_parse_id('0') === null, $failures);
check('negativ', search_delete_parse_id(-3) === null, $failures);
check('tort', search_delete_parse_id(1.5) === null, $failures);
check('szoveg', search_delete_parse_id('abc') === null, $failures);
check('kevert', search_delete_parse_id('12abc') === null, $failures);
check('vezeto nulla', search_delete_parse_id('012') === null, $failures);
check('tul hosszu', search_delete_parse_id('12345678901') === null, $failures);
check('tomb', search_delete_parse_id(array(4)) === null, $failures);
check('bool', search_delete_parse_id(true) === null, $failures);

check('egesz', search_delete_parse_id(42) === 42, $failures);
check('szam szoveg', search_delete_parse_id(' 7 ') === 7, $failures);
check('tiz szamjegy', search_delete_parse_id('9999999999') === 9999999999, $failures);

$sql = search_delete_sql();
check('delete', str_starts_with($sql, 'DELETE FROM saved_searches'), $failures);
check('sajat tag', str_contains($sql, 'member_id = ?'), $failures);
check('sajat id', str_contains($sql, 'id = ?'), $failures);
check('csak hand', str_contains($sql, "type = 'hand'"), $failures);
check('nincs auto', !str_contains($sql, 'auto'), $failures);
check('ket kotott', substr_count($sql, '?') === 2, $failures, (string) substr_count($sql, '?'));
check('nincs vars', !str_contains($sql, 'vars'), $failures);
check('api komment', str_starts_with(mgw2_sql($sql), "-- mgw2 API search_delete\n"), $failures);

$lib = file_get_contents(__DIR__ . '/../lib/search_delete.php');
$api = file_get_contents(__DIR__ . '/../api/search_delete.php');
check('forras', is_string($lib) && is_string($api), $failures);
check('master', is_string($lib) && str_contains($lib, 'db()') && !str_contains($lib, 'db(true)'), $failures);
check('404 ha nem a sajate', is_string($lib) && str_contains($lib, 'saved_search_invalid') && str_contains($lib, 'affected'), $failures);
check('session a torles elott', is_string($api) && str_contains($api, 'require_user_auth') && str_contains($api, 'sess_member_id'), $failures);
check('az id a session elott', is_string($api) && strpos((string) $api, 'search_delete_parse_id') < strpos((string) $api, 'require_user_auth'), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
