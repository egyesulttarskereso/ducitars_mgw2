<?php
/**
 * POST /logout — a belépett session megszűnik, utána a verify 401.
 * Nincs adatbázis. Futtatás: php tests/logout.test.php
 */

$php_bin = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/logout_request.php';
$php_prefix = escapeshellarg($php_bin);
$bare = proc_open($php_prefix . ' -r ' . escapeshellarg('echo extension_loaded("openssl") ? "1" : "0";'), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $probePipes);
$bareOut = stream_get_contents($probePipes[1]);
fclose($probePipes[1]);
fclose($probePipes[2]);
proc_close($bare);
if (trim((string) $bareOut) !== '1' && extension_loaded('openssl')) {
    $php_prefix .= ' -d ' . escapeshellarg('extension_dir=' . ini_get('extension_dir')) . ' -d extension=openssl';
}
$failures = 0;
$sessionPath = sys_get_temp_dir() . '/mgw2_logout_' . bin2hex(random_bytes(4));
mkdir($sessionPath, 0700);

function run_logout(string $php_bin, string $fixture, array $envOverrides): array
{
    global $php_prefix;
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    $env = array_merge($_ENV, getenv() ?: array(), $envOverrides);
    $proc = proc_open($php_prefix . ' ' . escapeshellarg($fixture), $descriptors, $pipes, null, $env);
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

function call_endpoint(string $php_bin, string $fixture, string $sessionPath, string $action, string $token, array $extra = array()): array
{
    $env = array_merge(array(
        'TEST_ACTION' => $action,
        'TEST_SESSION_PATH' => $sessionPath,
        'TEST_USER_AUTH' => $token,
    ), $extra);
    $result = run_logout($php_bin, $fixture, $env);
    $json = json_decode(trim($result['stdout']), true);
    return array('json' => $json, 'stdout' => $result['stdout'], 'stderr' => $result['stderr']);
}

$seed = run_logout($php_bin, $fixture, array(
    'TEST_ACTION' => 'seed',
    'TEST_SESSION_PATH' => $sessionPath,
));
$token = trim($seed['stdout']);
check(
    'seed token',
    preg_match('/^[0-9a-f]+$/', $token) === 1 && $seed['stderr'] === '',
    $failures,
    $seed['stdout'] . $seed['stderr']
);

$before = call_endpoint($php_bin, $fixture, $sessionPath, 'verify', $token);
check(
    'logout elott a verify be van jelentkezve',
    is_array($before['json']) && !empty($before['json']['authenticated']) && ($before['json']['user']['id'] ?? null) === 42,
    $failures,
    $before['stdout'] . $before['stderr']
);

$missingKey = call_endpoint($php_bin, $fixture, $sessionPath, 'logout', $token, array('TEST_API_KEY' => 'omit'));
check(
    'hianyzo X-API-KEY',
    is_array($missingKey['json']) && ($missingKey['json']['error'] ?? '') === 'Érvénytelen API kulcs',
    $failures,
    $missingKey['stdout'] . $missingKey['stderr']
);

$get = call_endpoint($php_bin, $fixture, $sessionPath, 'logout', $token, array('TEST_METHOD' => 'GET'));
check(
    'GET metodus',
    is_array($get['json']) && ($get['json']['error'] ?? '') === 'Nem engedélyezett metódus',
    $failures,
    $get['stdout'] . $get['stderr']
);

$noToken = call_endpoint($php_bin, $fixture, $sessionPath, 'logout', '');
check(
    'token nelkul',
    is_array($noToken['json']) && ($noToken['json']['error'] ?? '') === 'Érvénytelen vagy hiányzó token',
    $failures,
    $noToken['stdout'] . $noToken['stderr']
);

$stillIn = call_endpoint($php_bin, $fixture, $sessionPath, 'verify', $token);
check(
    'sikertelen logout nem bontja a sessiont',
    is_array($stillIn['json']) && !empty($stillIn['json']['authenticated']),
    $failures,
    $stillIn['stdout'] . $stillIn['stderr']
);

$out = call_endpoint($php_bin, $fixture, $sessionPath, 'logout', $token);
check(
    'sikeres logout',
    is_array($out['json']) && ($out['json']['success'] ?? false) === true && !isset($out['json']['error']),
    $failures,
    $out['stdout'] . $out['stderr']
);

$after = call_endpoint($php_bin, $fixture, $sessionPath, 'verify', $token);
check(
    'logout utan a verify 401',
    is_array($after['json']) && empty($after['json']['authenticated']) && ($after['json']['error'] ?? '') === 'A munkamenet lejárt',
    $failures,
    $after['stdout'] . $after['stderr']
);

$again = call_endpoint($php_bin, $fixture, $sessionPath, 'logout', $token);
check(
    'masodik logout ugyanazzal a tokennel 401',
    is_array($again['json']) && ($again['json']['error'] ?? '') === 'Érvénytelen vagy hiányzó token',
    $failures,
    $again['stdout'] . $again['stderr']
);

function push_members(): array
{
    return array(
        '42' => array('push_token_id' => 'phone-a', 'push_token_platform' => 'android'),
        '77' => array('push_token_id' => 'phone-a', 'push_token_platform' => 'android'),
        '99' => array('push_token_id' => 'phone-b', 'push_token_platform' => 'ios'),
    );
}

function write_push_state(string $file, array $refresh): void
{
    file_put_contents($file, json_encode(array(
        'members' => push_members(),
        'refresh' => $refresh,
        'updates' => 0,
    )));
}

function read_push_state(string $file): array
{
    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) ? $data : array();
}

function token_cleared(array $state, string $id): bool
{
    $row = $state['members'][$id] ?? null;
    return is_array($row)
        && ($row['push_token_id'] ?? null) === ''
        && array_key_exists('push_token_platform', $row)
        && $row['push_token_platform'] === null;
}

function token_kept(array $state, string $id, string $token, string $platform): bool
{
    $row = $state['members'][$id] ?? null;
    return is_array($row)
        && ($row['push_token_id'] ?? null) === $token
        && ($row['push_token_platform'] ?? null) === $platform;
}

$pushPath = sys_get_temp_dir() . '/mgw2_logout_push_' . bin2hex(random_bytes(4));
mkdir($pushPath, 0700);
$stateFile = $pushPath . '/push_state.json';
$refresh77 = bin2hex(random_bytes(32));
$refresh42 = bin2hex(random_bytes(32));

write_push_state($stateFile, array($refresh77 => 77));
$unknown = call_endpoint($php_bin, $fixture, $pushPath, 'logout', '', array(
    'TEST_STATE_FILE' => $stateFile,
    'TEST_BODY' => json_encode(array('refresh_token' => str_repeat('ab', 32))),
));
$unknownState = read_push_state($stateFile);
check(
    'sikertelen logout nem uriti a tokent',
    is_array($unknown['json'])
        && ($unknown['json']['error'] ?? '') === 'Érvénytelen vagy hiányzó token'
        && (int) ($unknownState['updates'] ?? -1) === 0
        && token_kept($unknownState, '42', 'phone-a', 'android')
        && token_kept($unknownState, '77', 'phone-a', 'android')
        && token_kept($unknownState, '99', 'phone-b', 'ios'),
    $failures,
    $unknown['stdout'] . $unknown['stderr'] . json_encode($unknownState)
);

$pushSeed = run_logout($php_bin, $fixture, array(
    'TEST_ACTION' => 'seed',
    'TEST_SESSION_PATH' => $pushPath,
));
$pushToken = trim($pushSeed['stdout']);
$cleared = call_endpoint($php_bin, $fixture, $pushPath, 'logout', $pushToken, array(
    'TEST_STATE_FILE' => $stateFile,
));
$clearedState = read_push_state($stateFile);
check(
    'kijelentkezes a kilépő tag tokenjet uriti',
    is_array($cleared['json']) && ($cleared['json']['success'] ?? false) === true
        && token_cleared($clearedState, '42')
        && token_kept($clearedState, '77', 'phone-a', 'android')
        && token_kept($clearedState, '99', 'phone-b', 'ios')
        && (int) ($clearedState['updates'] ?? 0) === 1,
    $failures,
    $cleared['stdout'] . json_encode($clearedState)
);

$bothPath = sys_get_temp_dir() . '/mgw2_logout_both_' . bin2hex(random_bytes(4));
mkdir($bothPath, 0700);
$bothState = $bothPath . '/push_state.json';
write_push_state($bothState, array($refresh77 => 77));
$bothSeed = run_logout($php_bin, $fixture, array(
    'TEST_ACTION' => 'seed',
    'TEST_SESSION_PATH' => $bothPath,
));
$bothOut = call_endpoint($php_bin, $fixture, $bothPath, 'logout', trim($bothSeed['stdout']), array(
    'TEST_STATE_FILE' => $bothState,
    'TEST_BODY' => json_encode(array('refresh_token' => $refresh77)),
));
$bothRows = read_push_state($bothState);
check(
    'eltero session es refresh mindket tag tokenjet uriti',
    is_array($bothOut['json']) && ($bothOut['json']['success'] ?? false) === true
        && token_cleared($bothRows, '42')
        && token_cleared($bothRows, '77')
        && token_kept($bothRows, '99', 'phone-b', 'ios')
        && (int) ($bothRows['updates'] ?? 0) === 2
        && !isset($bothRows['refresh'][$refresh77]),
    $failures,
    $bothOut['stdout'] . json_encode($bothRows)
);

$samePath = sys_get_temp_dir() . '/mgw2_logout_same_' . bin2hex(random_bytes(4));
mkdir($samePath, 0700);
$sameState = $samePath . '/push_state.json';
write_push_state($sameState, array($refresh42 => 42));
$sameSeed = run_logout($php_bin, $fixture, array(
    'TEST_ACTION' => 'seed',
    'TEST_SESSION_PATH' => $samePath,
));
$sameOut = call_endpoint($php_bin, $fixture, $samePath, 'logout', trim($sameSeed['stdout']), array(
    'TEST_STATE_FILE' => $sameState,
    'TEST_BODY' => json_encode(array('refresh_token' => $refresh42)),
));
$sameRows = read_push_state($sameState);
check(
    'azonos tag sessionje es refresh tokenje egyszer urul',
    is_array($sameOut['json']) && ($sameOut['json']['success'] ?? false) === true
        && token_cleared($sameRows, '42')
        && token_kept($sameRows, '77', 'phone-a', 'android')
        && token_kept($sameRows, '99', 'phone-b', 'ios')
        && (int) ($sameRows['updates'] ?? 0) === 1,
    $failures,
    $sameOut['stdout'] . json_encode($sameRows)
);

$refreshOnlyPath = sys_get_temp_dir() . '/mgw2_logout_refresh_' . bin2hex(random_bytes(4));
mkdir($refreshOnlyPath, 0700);
$refreshOnlyState = $refreshOnlyPath . '/push_state.json';
write_push_state($refreshOnlyState, array($refresh77 => 77));
$refreshOnly = call_endpoint($php_bin, $fixture, $refreshOnlyPath, 'logout', '', array(
    'TEST_STATE_FILE' => $refreshOnlyState,
    'TEST_BODY' => json_encode(array('refresh_token' => $refresh77)),
));
$refreshOnlyRows = read_push_state($refreshOnlyState);
check(
    'refresh tokennel a sajat sor urul, mas tage nem',
    is_array($refreshOnly['json']) && ($refreshOnly['json']['success'] ?? false) === true
        && token_kept($refreshOnlyRows, '42', 'phone-a', 'android')
        && token_cleared($refreshOnlyRows, '77')
        && token_kept($refreshOnlyRows, '99', 'phone-b', 'ios')
        && (int) ($refreshOnlyRows['updates'] ?? 0) === 1,
    $failures,
    $refreshOnly['stdout'] . json_encode($refreshOnlyRows)
);

foreach (array($pushPath, $bothPath, $samePath, $refreshOnlyPath) as $dir) {
    foreach (glob($dir . '/*') ?: array() as $file) {
        @unlink($file);
    }
    @rmdir($dir);
}

foreach (glob($sessionPath . '/*') ?: array() as $file) {
    @unlink($file);
}
@rmdir($sessionPath);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
