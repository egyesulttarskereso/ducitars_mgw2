<?php
/**
 * ATTACHE_DIR az env-ből töltődik, üresen üres string.
 * Futtatás: php tests/attache_dir.test.php
 */

$php_bin = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/attache_dir_request.php';
$failures = 0;

function run_case($php_bin, $fixture, $path)
{
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    $env = array_merge($_ENV, getenv() ?: array(), array('TEST_ATTACHE_DIR' => $path));
    $proc = proc_open(
        escapeshellarg($php_bin) . ' ' . escapeshellarg($fixture),
        $descriptors,
        $pipes,
        null,
        $env
    );
    fclose($pipes[0]);
    $stdout = trim((string) stream_get_contents($pipes[1]));
    $stderr = trim((string) stream_get_contents($pipes[2]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    return array('stdout' => $stdout, 'stderr' => $stderr, 'exit_code' => $code);
}

$set = run_case($php_bin, $fixture, '/var/attache');
if ($set['exit_code'] === 0 && $set['stdout'] === '/var/attache') {
    echo "PASS: ATTACHE_DIR a megadott utvonal\n";
} else {
    echo "FAIL: ATTACHE_DIR a megadott utvonal (stdout={$set['stdout']} stderr={$set['stderr']})\n";
    $failures++;
}

$empty = run_case($php_bin, $fixture, '');
if ($empty['exit_code'] === 0 && $empty['stdout'] === '') {
    echo "PASS: ures ATTACHE_DIR ures string\n";
} else {
    echo "FAIL: ures ATTACHE_DIR ures string (stdout={$empty['stdout']} stderr={$empty['stderr']})\n";
    $failures++;
}

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
