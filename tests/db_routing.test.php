<?php
/**
 * A db() mindig a mastert adja, a db(true) is. Nincs második SQL-szerver.
 *
 * Futtatás: php tests/db_routing.test.php
 * Kilépési kód: 0 = minden teszt PASS, 1 = legalább egy FAIL.
 */

$php_bin = PHP_BINARY;
$fixtures_dir = __DIR__ . '/fixtures';
$failures = 0;

function run_fixture($php_bin, $path)
{
    $cmd = escapeshellarg($php_bin) . ' ' . escapeshellarg($path);
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    $proc = proc_open($cmd, $descriptors, $pipes);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit_code = proc_close($proc);
    return array('stdout' => $stdout, 'stderr' => $stderr, 'exit_code' => $exit_code);
}

function check($label, $condition, &$failures, $detail = '')
{
    if ($condition) {
        echo "PASS: $label\n";
    } else {
        echo "FAIL: $label" . ($detail !== '' ? " ($detail)" : '') . "\n";
        $failures++;
    }
}

$r = run_fixture($php_bin, $fixtures_dir . '/db_master_only.php');
if (strpos($r['stdout'], 'SKIP:') === 0) {
    echo "SKIP: " . trim($r['stdout']) . " (valódi mysqli kiterjesztés van betöltve ezen a PHP-n)\n";
} else {
    $json = json_decode(trim($r['stdout']), true);
    if (!is_array($json)) {
        check('db() csak master', false, $failures, 'stdout=' . $r['stdout'] . ' stderr=' . $r['stderr']);
    } else {
        foreach ($json as $key => $value) {
            check('db() csak master: ' . $key, $value === true, $failures);
        }
    }
}

echo "\n" . ($failures === 0 ? "ALL PASS" : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
