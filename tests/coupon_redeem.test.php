<?php
/**
 * Kupon nap-számítás és a végpont kapuja, adatbázis nélkül.
 * Futtatás: php tests/coupon_redeem.test.php
 */

if (!defined('SESSION_ENC_KEY')) {
    putenv('API_KEY=test-api-key-123');
    putenv('SESSION_ENC_KEY=test-session-key-32-bytes-long!!');
}

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/coupon_redeem.php';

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

function run_gate(string $php, string $fixture, array $env): array
{
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    $env = array_merge($_ENV, getenv() ?: array(), $env);
    $proc = proc_open(escapeshellarg($php) . ' ' . escapeshellarg($fixture), $descriptors, $pipes, null, $env);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $decoded = json_decode((string) $stdout, true);
    return is_array($decoded) ? $decoded : array('raw' => $stdout);
}

$bad = coupon_parse(array());
check('hianyzo id', isset($bad['error']) && $bad['status'] === 400, $failures);
check('szoveges id', coupon_parse(array('id' => '12')) === array('id' => 12), $failures);
check('nulla id', isset(coupon_parse(array('id' => 0))['error']), $failures);
check('tizedes id', isset(coupon_parse(array('id' => '1.5'))['error']), $failures);
check('max id', coupon_parse_id('4294967295') === 4294967295, $failures);
check('tul nagy id', coupon_parse_id('4294967296') === null, $failures);

$now = '2026-11-06 14:00:00';
check(
    'lejart ora a mostantol megy',
    coupon_extend('2026-11-06 08:00:00', 7, $now) === '2026-11-13 14:00:00',
    $failures
);
check(
    'meglevo lejarathoz ad',
    coupon_extend('2027-01-01 00:00:00', 30, $now) === '2027-01-31 00:00:00',
    $failures
);
check(
    'nulla datum',
    coupon_extend('0000-00-00 00:00:00', 3, $now) === '2026-11-09 14:00:00',
    $failures
);
check('ures ido', coupon_extend('', 1, $now) === '2026-11-07 14:00:00', $failures);
check('nulla nap', coupon_extend('2027-01-01 00:00:00', 0, $now) === '2027-01-01 00:00:00', $failures);

$_SESSION['vipstatus'] = 'normal';
$_SESSION['sess_member_all_data'] = array('md_subscription_time' => '2020-01-01 00:00:00');
coupon_remember('2026-12-01 10:00:00', $now);
check(
    'session vip',
    ($_SESSION['vipstatus'] ?? '') === 'vip'
        && ($_SESSION['sess_member_all_data']['md_subscription_time'] ?? '') === '2026-12-01 10:00:00',
    $failures
);

$php = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/coupon_redeem_request.php';
$noKey = run_gate($php, $fixture, array('TEST_METHOD' => 'POST'));
check('kulcs nelkul', isset($noKey['error']) && $noKey['error'] === 'Érvénytelen API kulcs', $failures, (string) json_encode($noKey));
$get = run_gate($php, $fixture, array('TEST_METHOD' => 'GET', 'TEST_API_KEY' => 'test-api-key-123'));
check('get tiltva', isset($get['error']) && $get['error'] === 'Nem engedélyezett metódus', $failures, (string) json_encode($get));
$noSession = run_gate($php, $fixture, array('TEST_METHOD' => 'POST', 'TEST_API_KEY' => 'test-api-key-123'));
check('session nelkul', isset($noSession['error']) && $noSession['error'] === 'Érvénytelen vagy hiányzó token', $failures, (string) json_encode($noSession));

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
