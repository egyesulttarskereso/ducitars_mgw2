<?php
/**
 * load_env() a már beállított környezeti változót nem írja felül.
 * Futtatás: php tests/load_env.test.php
 */

$php_bin = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/load_env_request.php';
$failures = 0;

$descriptors = array(
    0 => array('pipe', 'r'),
    1 => array('pipe', 'w'),
    2 => array('pipe', 'w'),
);
$env = array_merge($_ENV, getenv() ?: array());
unset($env['MGW2_ENV_OVERRIDE_PROBE'], $env['MGW2_ENV_NEW_PROBE']);
$proc = proc_open(escapeshellarg($php_bin) . ' ' . escapeshellarg($fixture), $descriptors, $pipes, null, $env);
fclose($pipes[0]);
$stdout = trim((string) stream_get_contents($pipes[1]));
$stderr = (string) stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
proc_close($proc);

$lines = explode("\n", $stdout);
$ok = isset($lines[0], $lines[1]) && $lines[0] === 'from-process' && $lines[1] === 'from-file';
if ($ok) {
    echo "PASS: meglevo env marad, uj kulcs betoltodik\n";
} else {
    echo "FAIL: meglevo env marad, uj kulcs betoltodik (stdout=$stdout stderr=$stderr)\n";
    $failures++;
}

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
