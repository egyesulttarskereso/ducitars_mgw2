<?php
/**
 * Fejlesztői ellenőrzés: a böngészős case.php esetlistája CLI nélkül is
 * ugyanazt adja, ha egy friss folyamat include-olja. Ezt a felhasználó
 * nem futtatja; a /admin a szerveren fut.
 */

$php_bin = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/web_case_request.php';
$failures = 0;

function run_case($php_bin, $fixture, $suite, $index)
{
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    $env = array_merge($_ENV, getenv() ?: array(), array(
        'TEST_SUITE' => $suite,
        'TEST_INDEX' => $index,
    ));
    $proc = proc_open(escapeshellarg($php_bin) . ' ' . escapeshellarg($fixture), $descriptors, $pipes, null, $env);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    return array('json' => json_decode(trim((string) $stdout), true), 'stdout' => (string) $stdout, 'stderr' => (string) $stderr);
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

$count = run_case($php_bin, $fixture, 'ver', '');
check('ver suite darabszam', is_array($count['json']) && isset($count['json']['count']) && $count['json']['count'] === 15, $failures, $count['stdout'] . $count['stderr']);

$missing = run_case($php_bin, $fixture, 'ver', '0');
check('ver hianyzo kulcs', is_array($missing['json']) && !empty($missing['json']['pass']), $failures, $missing['stdout'] . $missing['stderr']);

$ok = run_case($php_bin, $fixture, 'ver', '12');
check('ver pont a minimum', is_array($ok['json']) && !empty($ok['json']['pass']), $failures, $ok['stdout'] . $ok['stderr']);

$login = run_case($php_bin, $fixture, 'login', '2');
check('login hianyzo jelszo', is_array($login['json']) && !empty($login['json']['pass']), $failures, $login['stdout'] . $login['stderr']);

$auth = run_case($php_bin, $fixture, 'admin_auth', '2');
check('admin helyes jelszo', is_array($auth['json']) && !empty($auth['json']['pass']), $failures, $auth['stdout'] . $auth['stderr']);

$env = run_case($php_bin, $fixture, 'load_env', '0');
check('load_env', is_array($env['json']) && !empty($env['json']['pass']), $failures, $env['stdout'] . $env['stderr']);

$unknown = run_case($php_bin, $fixture, 'live_endpoint', '0');
check('ismeretlen script', is_array($unknown['json']) && !empty($unknown['json']['pass']), $failures, $unknown['stdout'] . $unknown['stderr']);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
