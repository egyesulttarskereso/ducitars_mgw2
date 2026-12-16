<?php
/**
 * live_endpoint.php: fehérlista és egy valódi /ver hívás DB nélkül.
 * Futtatás: php tests/live_endpoint.test.php
 */

$php_bin = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/live_endpoint.php';
$failures = 0;

function run_live($php_bin, $fixture, $envOverrides)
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
    $json = json_decode(trim((string) $stdout), true);
    return array('json' => $json, 'stdout' => (string) $stdout, 'stderr' => (string) $stderr);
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

$base = array(
    'API_KEY' => 'test-live-key',
    'MIN_APP_VERSION_IOS' => '1',
    'MIN_APP_VERSION_ANDROID' => '1',
);

$r = run_live($php_bin, $fixture, array_merge($base, array('LIVE_SCRIPT' => 'nincs-ilyen')));
check(
    'ismeretlen script',
    is_array($r['json']) && isset($r['json']['status']) && $r['json']['status'] === 400,
    $failures,
    $r['stdout'] . $r['stderr']
);

$r = run_live($php_bin, $fixture, array_merge($base, array(
    'LIVE_SCRIPT' => 'ver',
    'LIVE_METHOD' => 'POST',
    'LIVE_API_KEY' => 'test-live-key',
    'LIVE_BODY' => '{"version":3,"platform":"ios"}',
)));
$body = is_array($r['json']) && isset($r['json']['body']) ? json_decode($r['json']['body'], true) : null;
check(
    'ver eleri a minimumot',
    is_array($r['json']) && $r['json']['status'] === 200 && is_array($body) && isset($body['success']) && $body['success'] === true,
    $failures,
    $r['stdout'] . $r['stderr']
);

$r = run_live($php_bin, $fixture, array_merge($base, array(
    'LIVE_SCRIPT' => 'ver',
    'LIVE_METHOD' => 'POST',
    'LIVE_API_KEY' => 'rossz',
    'LIVE_BODY' => '{"version":3,"platform":"ios"}',
)));
$body = is_array($r['json']) && isset($r['json']['body']) ? json_decode($r['json']['body'], true) : null;
check(
    'hibas api kulcs',
    is_array($body) && isset($body['error']) && $body['error'] === 'Érvénytelen API kulcs',
    $failures,
    $r['stdout'] . $r['stderr']
);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
