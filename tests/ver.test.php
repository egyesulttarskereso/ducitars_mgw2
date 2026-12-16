<?php
/**
 * POST /ver — API-kulcs, bemenet, és a platformonkénti minimum build.
 * Nincs adatbázis. Futtatás: php tests/ver.test.php
 */

$php_bin = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/ver_request.php';
$failures = 0;

function run_ver($php_bin, $fixture, $envOverrides, $bodyJson)
{
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    if ($bodyJson !== '') {
        $envOverrides = array_merge($envOverrides, array('TEST_BODY' => $bodyJson));
    }
    $env = array_merge($_ENV, getenv() ?: array(), $envOverrides);
    $proc = proc_open(escapeshellarg($php_bin) . ' ' . escapeshellarg($fixture), $descriptors, $pipes, null, $env);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    return array('stdout' => $stdout, 'stderr' => $stderr);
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

function assert_error($php_bin, $fixture, $label, $envOverrides, $body, $expectedError, &$failures)
{
    $r = run_ver($php_bin, $fixture, $envOverrides, $body);
    $json = json_decode(trim($r['stdout']), true);
    check(
        $label,
        is_array($json) && isset($json['success']) && $json['success'] === false && isset($json['error']) && $json['error'] === $expectedError,
        $failures,
        'stdout=' . $r['stdout'] . ' stderr=' . $r['stderr']
    );
}

function assert_ok($php_bin, $fixture, $label, $envOverrides, $body, &$failures)
{
    $r = run_ver($php_bin, $fixture, $envOverrides, $body);
    $json = json_decode(trim($r['stdout']), true);
    check(
        $label,
        is_array($json) && isset($json['success']) && $json['success'] === true && !isset($json['error']),
        $failures,
        'stdout=' . $r['stdout'] . ' stderr=' . $r['stderr']
    );
}

$base = array('TEST_API_KEY' => 'test-api-key-123', 'TEST_MIN_IOS' => '23', 'TEST_MIN_ANDROID' => '25');

assert_error($php_bin, $fixture, 'hianyzo X-API-KEY', array('TEST_API_KEY' => ''), '{"version":30,"platform":"ios"}', 'Érvénytelen API kulcs', $failures);
assert_error($php_bin, $fixture, 'hibas X-API-KEY', array('TEST_API_KEY' => 'rossz'), '{"version":30,"platform":"ios"}', 'Érvénytelen API kulcs', $failures);
assert_error($php_bin, $fixture, 'GET metodus', array_merge($base, array('TEST_METHOD' => 'GET')), '', 'Nem engedélyezett metódus', $failures);
assert_error($php_bin, $fixture, 'hianyzo verzio', $base, '{"platform":"ios"}', 'Verziószám szükséges', $failures);
assert_error($php_bin, $fixture, 'ures verzio', $base, '{"version":"","platform":"ios"}', 'Verziószám szükséges', $failures);
assert_error($php_bin, $fixture, 'nem egesz verzio', $base, '{"version":"23.5","platform":"ios"}', 'Érvénytelen verziószám', $failures);
assert_error($php_bin, $fixture, 'nulla verzio', $base, '{"version":0,"platform":"ios"}', 'Érvénytelen verziószám', $failures);
assert_error($php_bin, $fixture, 'negativ verzio', $base, '{"version":-1,"platform":"android"}', 'Érvénytelen verziószám', $failures);
assert_error($php_bin, $fixture, 'hianyzo platform', $base, '{"version":30}', 'Platform szükséges', $failures);
assert_error($php_bin, $fixture, 'ervenytelen platform', $base, '{"version":30,"platform":"windows"}', 'Érvénytelen platform', $failures);

assert_error($php_bin, $fixture, 'ios a minimum alatt', $base, '{"version":22,"platform":"ios"}', 'ERROR_UPDATE_REQUIRED', $failures);
assert_error($php_bin, $fixture, 'android a minimum alatt', $base, '{"version":24,"platform":"Android"}', 'ERROR_UPDATE_REQUIRED', $failures);
assert_ok($php_bin, $fixture, 'ios pont a minimum', $base, '{"version":23,"platform":"ios"}', $failures);
assert_ok($php_bin, $fixture, 'android a minimum felett', $base, '{"version":"26","platform":"android"}', $failures);
assert_ok($php_bin, $fixture, 'ios ujabb, android minimum nem szamit', $base, '{"version":24,"platform":"IOS"}', $failures);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
