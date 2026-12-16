<?php
/**
 * Az SQL végpont-komment: mgw2_sql(), Mgw2Db, és minden api/*.php hívja a mgw2_api()-t.
 * Adatbázis nélkül.
 *
 * Futtatás: php tests/mgw2_sql.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';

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

class Mgw2SqlProbe
{
    public string $sql = '';

    public function prepare(string $sql): bool
    {
        $this->sql = $sql;
        return true;
    }

    public function query(string $sql): bool
    {
        $this->sql = $sql;
        return true;
    }
}

$unknown = mgw2_sql('SELECT 1');
check('nev nelkul unknown', $unknown === "-- mgw2 API unknown\nSELECT 1", $failures, $unknown);

mgw2_api('messages_search');
$marked = mgw2_sql("  SELECT id FROM members");
check('prefix', $marked === "-- mgw2 API messages_search\nSELECT id FROM members", $failures, $marked);
check('nem duplaz', mgw2_sql($marked) === $marked, $failures);

mgw2_api('Rossz nev');
$kept = mgw2_sql('SELECT 2');
check('ervenytelen nev nem irja felul', str_starts_with($kept, "-- mgw2 API messages_search\n"), $failures, $kept);

mgw2_api('messages');
$probe = new Mgw2SqlProbe();
$db = new Mgw2Db($probe);
$db->prepare('SELECT 3');
check('prepare komment', $probe->sql === "-- mgw2 API messages\nSELECT 3", $failures, $probe->sql);
$db->query('DELETE FROM t WHERE id = 1');
check('query komment', $probe->sql === "-- mgw2 API messages\nDELETE FROM t WHERE id = 1", $failures, $probe->sql);

$apiDir = __DIR__ . '/../api';
$scripts = glob($apiDir . '/*.php');
check('van api szkript', is_array($scripts) && $scripts !== array(), $failures);
foreach ($scripts ?: array() as $script) {
    $base = basename($script, '.php');
    $src = file_get_contents($script);
    $needle = "mgw2_api('" . $base . "')";
    check('mgw2_api ' . $base, is_string($src) && str_contains($src, $needle), $failures);
}

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
