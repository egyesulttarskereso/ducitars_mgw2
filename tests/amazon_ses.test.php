<?php
/**
 * AMAZON_SES=true engedi a SES próbát, minden más érték helyben küld.
 * Futtatás: php tests/amazon_ses.test.php
 */

$php_bin = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/amazon_ses_request.php';
$failures = 0;

function run_case(string $php_bin, string $fixture, string $flag): array
{
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    $env = array_merge($_ENV, getenv() ?: array(), array('TEST_AMAZON_SES' => $flag));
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
    $json = json_decode($stdout, true);
    return array('code' => $code, 'json' => $json, 'stdout' => $stdout, 'stderr' => $stderr);
}

function check(string $label, bool $condition, int &$failures, string $detail = ''): void
{
    if ($condition) {
        echo "PASS: $label\n";
    } else {
        echo "FAIL: $label" . ($detail !== '' ? " ($detail)" : '') . "\n";
        $failures++;
    }
}

foreach (array('true', 'TRUE') as $flag) {
    $r = run_case($php_bin, $fixture, $flag);
    $j = $r['json'];
    $ok = $r['code'] === 0
        && is_array($j)
        && $j['enabled'] === true
        && $j['sent'] === true
        && $j['calls'] === array(true, false);
    check("AMAZON_SES=$flag SES majd helyi", $ok, $failures, 'stdout=' . $r['stdout'] . ' stderr=' . $r['stderr']);
}

foreach (array('false', 'FALSE', '', 'yes') as $flag) {
    $r = run_case($php_bin, $fixture, $flag);
    $j = $r['json'];
    $label = $flag === '' ? 'ures' : $flag;
    $ok = $r['code'] === 0
        && is_array($j)
        && $j['enabled'] === false
        && $j['direct_blocked'] === false
        && $j['sent'] === true
        && $j['calls'] === array(false);
    check("AMAZON_SES=$label nem hiv SES-t", $ok, $failures, 'stdout=' . $r['stdout'] . ' stderr=' . $r['stderr']);
}

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
