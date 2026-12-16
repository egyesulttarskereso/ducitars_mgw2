<?php
/**
 * Valódi api/{script}.php hívás subprocessben, mysqli stub nélkül.
 * Csak CLI. A szülő (admin vagy teszt) env-ben adja a paramétereket:
 *   LIVE_SCRIPT, LIVE_METHOD, LIVE_BODY (JSON), LIVE_API_KEY, LIVE_USER_AUTH
 * Stdout: {"status":int,"body":string}
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    echo 'Not found';
    exit;
}

$allowed = array('ver', 'login', 'verify', 'logout');
$script = getenv('LIVE_SCRIPT');
$script = is_string($script) ? $script : '';

$emitted = false;

function live_emit(int $status, string $body): void
{
    global $emitted;
    $emitted = true;
    echo json_encode(array('status' => $status, 'body' => $body), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!in_array($script, $allowed, true)) {
    live_emit(400, 'Ismeretlen végpont');
}

$path = __DIR__ . '/../../api/' . $script . '.php';
if (!is_file($path)) {
    live_emit(400, 'Ismeretlen végpont');
}

$method = getenv('LIVE_METHOD');
$_SERVER['REQUEST_METHOD'] = (is_string($method) && $method !== '') ? $method : 'POST';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

$apiKey = getenv('LIVE_API_KEY');
if (is_string($apiKey) && $apiKey !== '') {
    $_SERVER['HTTP_X_API_KEY'] = $apiKey;
}
$userAuth = getenv('LIVE_USER_AUTH');
if (is_string($userAuth) && $userAuth !== '') {
    $_SERVER['HTTP_X_USER_AUTH'] = $userAuth;
}

$bodyRaw = getenv('LIVE_BODY');
if (is_string($bodyRaw) && $bodyRaw !== '') {
    $decoded = json_decode($bodyRaw, true);
    if (is_array($decoded)) {
        $_POST = $decoded;
    }
}

ob_start();
register_shutdown_function(function () {
    global $emitted;
    if ($emitted) {
        return;
    }
    $body = '';
    if (ob_get_level() > 0) {
        $body = (string) ob_get_clean();
    }
    $status = http_response_code();
    $emitted = true;
    echo json_encode(array(
        'status' => $status === false ? 0 : $status,
        'body' => $body,
    ), JSON_UNESCAPED_UNICODE);
});

require $path;
