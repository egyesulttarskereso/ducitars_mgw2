<?php
/**
 * POST /login_refresh validáció, adatbázis nélkül. A 64 hexes token
 * már a táblát nézné, azt az admin űrlap ellenőrzi.
 *
 * Futtatás: php tests/login_refresh.test.php
 */

$php_bin = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/login_refresh_request.php';
$failures = 0;

function run_refresh(string $php_bin, string $fixture, array $envOverrides, string $bodyJson): array
{
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    if ($bodyJson !== '') {
        $envOverrides['TEST_BODY'] = $bodyJson;
    }
    $env = array_merge($_ENV, getenv() ?: array(), $envOverrides);
    $proc = proc_open(escapeshellarg($php_bin) . ' ' . escapeshellarg($fixture), $descriptors, $pipes, null, $env);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    return array('stdout' => (string) $stdout, 'stderr' => (string) $stderr);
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

function assert_error(string $php_bin, string $fixture, string $label, array $envOverrides, string $body, string $expectedError, int &$failures): void
{
    $r = run_refresh($php_bin, $fixture, $envOverrides, $body);
    $json = json_decode(trim($r['stdout']), true);
    check(
        $label,
        is_array($json) && ($json['success'] ?? null) === false && ($json['error'] ?? '') === $expectedError,
        $failures,
        'stdout=' . $r['stdout'] . ' stderr=' . $r['stderr']
    );
}

assert_error(
    $php_bin, $fixture, 'hianyzo X-API-KEY',
    array('TEST_API_KEY' => ''),
    '{}',
    'Érvénytelen API kulcs',
    $failures
);
assert_error(
    $php_bin, $fixture, 'GET metodus',
    array('TEST_API_KEY' => 'test-api-key-123', 'TEST_METHOD' => 'GET'),
    '',
    'Nem engedélyezett metódus',
    $failures
);
assert_error(
    $php_bin, $fixture, 'ures refresh token',
    array('TEST_API_KEY' => 'test-api-key-123'),
    json_encode(array('refresh_token' => '')),
    'Sikertelen munkamenet-megújítás',
    $failures
);
assert_error(
    $php_bin, $fixture, 'rovid refresh token',
    array('TEST_API_KEY' => 'test-api-key-123'),
    json_encode(array('refresh_token' => 'abcd')),
    'Sikertelen munkamenet-megújítás',
    $failures
);
assert_error(
    $php_bin, $fixture, 'nagybetus hex',
    array('TEST_API_KEY' => 'test-api-key-123'),
    json_encode(array('refresh_token' => str_repeat('A', 64))),
    'Sikertelen munkamenet-megújítás',
    $failures
);
assert_error(
    $php_bin, $fixture, 'ervenytelen push platform',
    array('TEST_API_KEY' => 'test-api-key-123'),
    json_encode(array('refresh_token' => 'abc', 'push_token_platform' => 'windows')),
    'Érvénytelen push_token_platform',
    $failures
);

$refreshSrc = (string) file_get_contents(dirname(__DIR__) . '/api/login_refresh.php');
check(
    'a push par a start_member_session-be megy',
    str_contains($refreshSrc, 'start_member_session($memberAllData, $remoteAddr, $pushToken, $pushTokenPlatform, false)')
        && !str_contains($refreshSrc, 'push_token_id'),
    $failures
);

$claim = run_refresh($php_bin, __DIR__ . '/fixtures/push_token_claim.php', array(), '');
$claimed = json_decode(trim($claim['stdout']), true);
$releaseSql = 'UPDATE members_datas SET push_token_id = ?, push_token_platform = NULL WHERE push_token_id = ? AND id <> ?';
$saveSql = 'UPDATE members_datas SET push_token_id = ?, push_token_platform = ? WHERE id = ?';
check(
    'login_refresh ugyanazt a token-atvetelt futtatja',
    is_array($claimed) && ($claimed['sql'] ?? null) === array($releaseSql, $saveSql, $releaseSql, $saveSql),
    $failures,
    $claim['stdout'] . $claim['stderr']
);

function push_row_is(array $claimed, string $when, string $id, string $token, ?string $platform): bool
{
    $row = $claimed[$when][$id] ?? null;
    return is_array($row)
        && array_key_exists('push_token_id', $row)
        && array_key_exists('push_token_platform', $row)
        && $row['push_token_id'] === $token
        && $row['push_token_platform'] === $platform;
}

check(
    '1-es frissites elmenti a tokent',
    is_array($claimed)
        && push_row_is($claimed, 'after_m1', '1', 'device-token', 'android')
        && push_row_is($claimed, 'after_m1', '2', '', null)
        && push_row_is($claimed, 'after_m1', '3', 'other-device', 'android'),
    $failures,
    $claim['stdout']
);
check(
    '2-es frissites ugyanazzal a tokennel kiuriti az 1-est',
    is_array($claimed)
        && push_row_is($claimed, 'after_m2', '1', '', null)
        && push_row_is($claimed, 'after_m2', '2', 'device-token', 'ios')
        && push_row_is($claimed, 'after_m2', '3', 'other-device', 'android'),
    $failures,
    $claim['stdout']
);
check(
    'ures token nem ir es nem torol',
    is_array($claimed) && ($claimed['after_empty'] ?? null) === ($claimed['after_m2'] ?? null),
    $failures,
    $claim['stdout']
);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
echo "Kezi teszt: admin POST /login_refresh egy friss login refresh_tokenjével.\n";
echo "A valasz uj token es uj refresh_token, last_login_time nelkul.\n";
echo "A members_last_login_time sor a refresh alatt nem valtozik. A regi token utana 401.\n";
echo "A kovetkezo bejelentkezett keres irja az oszlopot, ha a tarolt nap korabbi.\n";
echo "push_token + push_token_platform mellett a token csak az aktualis tagé:\n";
echo "a tobbi, ugyanilyen tokenes sor kiurul.\n";
exit($failures === 0 ? 0 : 1);
