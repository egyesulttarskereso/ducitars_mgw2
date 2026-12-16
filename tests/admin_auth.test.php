<?php
/**
 * HTTP Basic Auth az admin felülethez. Nincs lockout.
 * Futtatás: php tests/admin_auth.test.php
 */

$php_bin = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/admin_auth_request.php';
$failures = 0;

function run_auth($php_bin, $fixture, $envOverrides)
{
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    $env = array_merge($_ENV, getenv() ?: array(), $envOverrides);
    $proc = proc_open(escapeshellarg($php_bin) . ' ' . escapeshellarg($fixture), $descriptors, $pipes, null, $env);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    return array('stdout' => trim((string) $stdout), 'stderr' => (string) $stderr);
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

$r = run_auth($php_bin, $fixture, array());
check('hianyzo fejléc 401', $r['stdout'] === 'Unauthorized', $failures, $r['stdout'] . $r['stderr']);

$r = run_auth($php_bin, $fixture, array('TEST_AUTH_USER' => 'admin', 'TEST_AUTH_PW' => 'rossz'));
check('hibas jelszo 401', $r['stdout'] === 'Unauthorized', $failures, $r['stdout']);

$r = run_auth($php_bin, $fixture, array('TEST_AUTH_USER' => 'admin', 'TEST_AUTH_PW' => 'secret'));
check('helyes jelszo', $r['stdout'] === 'OK', $failures, $r['stdout'] . $r['stderr']);

$header = 'Basic ' . base64_encode('admin:secret');
$r = run_auth($php_bin, $fixture, array('TEST_AUTH_HEADER' => $header));
check('Authorization fejlécből is belép', $r['stdout'] === 'OK', $failures, $r['stdout'] . $r['stderr']);

$r = run_auth($php_bin, $fixture, array('TEST_EMPTY_PASSWORD' => '1', 'TEST_AUTH_USER' => 'admin', 'TEST_AUTH_PW' => ''));
check('ures .env jelszo mindig 401', $r['stdout'] === 'Unauthorized', $failures, $r['stdout']);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
