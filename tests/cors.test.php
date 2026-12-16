<?php
/**
 * CORS allowlist és az OPTIONS preflight auth előtt.
 * Futtatás: php tests/cors.test.php
 */

$php_bin = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/cors_request.php';
$failures = 0;

$baseEnv = array(
    'APP_ENV' => 'development',
    'CORS_ALLOWED_ORIGINS' => 'https://localhost,capacitor://localhost,http://localhost:3000',
    'CORS_ORIGIN_SUFFIXES' => '.vusercontent.net',
    'API_KEY' => 'cors-test-key',
);

/**
 * @param array<string, string> $env
 * @param list<string> $args
 */
function cors_run(string $php_bin, string $fixture, array $env, array $args): string
{
    $procEnv = array_merge($_ENV, getenv() ?: array(), $env);
    $cmd = escapeshellarg($php_bin) . ' ' . escapeshellarg($fixture);
    foreach ($args as $arg) {
        $cmd .= ' ' . escapeshellarg($arg);
    }
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    $proc = proc_open($cmd, $descriptors, $pipes, null, $procEnv);
    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    if ($stderr !== '') {
        $stdout .= "\nSTDERR:" . $stderr;
    }
    return $stdout;
}

function cors_check(string $label, bool $ok, string $detail = ''): void
{
    global $failures;
    if ($ok) {
        echo "PASS: $label\n";
        return;
    }
    echo "FAIL: $label" . ($detail !== '' ? " ($detail)" : '') . "\n";
    $failures++;
}

$cases = array(
    array('development', 'https://localhost', 'yes'),
    array('development', 'capacitor://localhost', 'yes'),
    array('development', 'http://localhost:3000', 'yes'),
    array('development', 'https://evil.example', 'yes'),
    array('development', 'https://preview-abc.vusercontent.net', 'yes'),
    array('development', 'https://random.v0.build', 'yes'),
    array('staging', 'https://preview-abc.vercel.app', 'yes'),
    array('production', 'https://preview-abc.vusercontent.net', 'no'),
    array('production', 'https://evil.example', 'no'),
    array('production', 'https://localhost', 'yes'),
    array('development', 'https://vusercontent.net', 'yes'),
    array('development', 'http://preview-abc.vusercontent.net', 'yes'),
    array('development', 'https://notvusercontent.net', 'yes'),
    array('development', 'https://preview-abc.vusercontent.net.evil.com', 'yes'),
    array('development', 'https://user@preview-abc.vusercontent.net', 'no'),
    array('development', 'https://preview-abc.vusercontent.net/path', 'no'),
    array('development', 'https://preview-abc.vusercontent.net:443', 'yes'),
    array('development', '', 'no'),
);

foreach ($cases as $case) {
    $env = $baseEnv;
    $env['APP_ENV'] = $case[0];
    $out = trim(cors_run($php_bin, $fixture, $env, array('allow', $case[1])));
    $label = $case[0] . ' ' . ($case[1] === '' ? '(üres origin)' : $case[1]);
    cors_check($label . ' -> ' . $case[2], $out === $case[2], $out);
}

$preflight = cors_run($php_bin, $fixture, $baseEnv, array('preflight', 'https://localhost'));
cors_check(
    'OPTIONS engedett origin, üres kulcs: 204',
    str_contains($preflight, 'status=204') && !str_contains($preflight, 'Érvénytelen API kulcs'),
    trim($preflight)
);
cors_check(
    'OPTIONS tükrözi az origint és az X-USER-AUTH fejlécet',
    str_contains($preflight, 'Access-Control-Allow-Origin: https://localhost')
        && str_contains($preflight, 'Access-Control-Allow-Headers: Content-Type, X-API-KEY, X-USER-AUTH, X-GA-PLATFORM, X-GA-APP-INSTANCE, X-GA-SESSION')
        && str_contains($preflight, 'Access-Control-Allow-Methods: GET, POST, OPTIONS')
        && str_contains($preflight, 'Vary: Origin'),
    trim($preflight)
);

$open = cors_run($php_bin, $fixture, $baseEnv, array('preflight', 'https://evil.example'));
cors_check(
    'OPTIONS development idegen origin is tükröződik',
    str_contains($open, 'status=204')
        && str_contains($open, 'Access-Control-Allow-Origin: https://evil.example'),
    trim($open)
);

$prodEnv = $baseEnv;
$prodEnv['APP_ENV'] = 'production';
$blocked = cors_run($php_bin, $fixture, $prodEnv, array('preflight', 'https://evil.example'));
cors_check(
    'OPTIONS production idegen origin: 204, Allow-Origin nélkül',
    str_contains($blocked, 'status=204') && !str_contains($blocked, 'Access-Control-Allow-Origin:'),
    trim($blocked)
);

$post = cors_run($php_bin, $fixture, $baseEnv, array('post', 'https://localhost'));
cors_check(
    'POST válasz is tükrözi az engedett origint',
    str_contains($post, 'status=401')
        && str_contains($post, 'Access-Control-Allow-Origin: https://localhost'),
    trim($post)
);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
