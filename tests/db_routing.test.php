<?php
/**
 * Önálló (framework nélküli) teszt a library.inc.php db($use_slave)
 * routing-logikájára — lásd .cursor/rules/db-read-write-routing.mdc.
 *
 * Nincs PHPUnit a repóban, ezért minden esetet külön PHP CLI subprocess-ben
 * futtatunk (tests/fixtures/*.php), és a kimenetüket/kilépési kódjukat
 * ellenőrizzük itt. Ez azért szükséges, mert a vizsgált kódútvonalak egy
 * része json_response()-on keresztül exit()-tel zár, amit nem lehet
 * ugyanabban a processzben "elkapni".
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

// --- Eset 1: hiányzó DB_SLAVE_* config -> fallback a masterre ---
$r1 = run_fixture($php_bin, $fixtures_dir . '/db_slave_missing_config.php');
if (strpos($r1['stdout'], 'SKIP:') === 0) {
    echo "SKIP: " . trim($r1['stdout']) . " (valódi mysqli kiterjesztés van betöltve ezen a PHP-n)\n";
} else {
    $json1 = json_decode(trim($r1['stdout']), true);
    check(
        'db(true) a masterre esik vissza, ha DB_SLAVE_* hiányzik',
        is_array($json1) && isset($json1['fell_back_to_master']) && $json1['fell_back_to_master'] === true,
        $failures,
        'stdout=' . $r1['stdout'] . ' stderr=' . $r1['stderr']
    );
}

// --- Eset 2: master+slave konfigurálva -> külön, cache-elt kapcsolatok ---
$r2 = run_fixture($php_bin, $fixtures_dir . '/db_slave_configured_success.php');
if (strpos($r2['stdout'], 'SKIP:') === 0) {
    echo "SKIP: " . trim($r2['stdout']) . " (valódi mysqli kiterjesztés van betöltve ezen a PHP-n)\n";
} else {
    $json2 = json_decode(trim($r2['stdout']), true);
    if (!is_array($json2)) {
        check('db()/db(true) master-slave szétválasztás', false, $failures, 'stdout=' . $r2['stdout'] . ' stderr=' . $r2['stderr']);
    } else {
        foreach ($json2 as $key => $value) {
            check('db()/db(true): ' . $key, $value === true, $failures);
        }
    }
}

// --- Eset 3: DB_SLAVE_ENABLED=false -> slave konfigurálva sem kapcsolódunk ---
$rOff = run_fixture($php_bin, $fixtures_dir . '/db_slave_disabled.php');
if (strpos($rOff['stdout'], 'SKIP:') === 0) {
    echo "SKIP: " . trim($rOff['stdout']) . " (valódi mysqli kiterjesztés van betöltve ezen a PHP-n)\n";
} else {
    $jsonOff = json_decode(trim($rOff['stdout']), true);
    if (!is_array($jsonOff)) {
        check('DB_SLAVE_ENABLED=false csak master', false, $failures, 'stdout=' . $rOff['stdout'] . ' stderr=' . $rOff['stderr']);
    } else {
        foreach ($jsonOff as $key => $value) {
            check('DB_SLAVE_ENABLED=false: ' . $key, $value === true, $failures);
        }
    }
}

// --- Eset 4: slave configurálva, de a kapcsolódás hibázik -> fallback ---
$r3 = run_fixture($php_bin, $fixtures_dir . '/db_slave_connect_error.php');
if (strpos($r3['stdout'], 'SKIP:') === 0) {
    echo "SKIP: " . trim($r3['stdout']) . " (valódi mysqli kiterjesztés van betöltve ezen a PHP-n)\n";
} else {
    $json3 = json_decode(trim($r3['stdout']), true);
    if (!is_array($json3)) {
        check('db(true) fallback slave connect_error esetén', false, $failures, 'stdout=' . $r3['stdout'] . ' stderr=' . $r3['stderr']);
    } else {
        foreach ($json3 as $key => $value) {
            check('db(true) slave-hiba fallback: ' . $key, $value === true, $failures);
        }
    }
}

echo "\n" . ($failures === 0 ? "ALL PASS" : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
