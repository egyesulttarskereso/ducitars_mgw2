<?php
/**
 * require_admin_basic_auth() futtatása. A szülő TEST_* env-et ad.
 * Sikernél "OK", egyébként "Unauthorized" és 401.
 */

if (getenv('TEST_EMPTY_PASSWORD') === '1') {
    putenv('ADMIN_USER=admin');
    putenv('ADMIN_PASSWORD=');
} else {
    putenv('ADMIN_USER=admin');
    putenv('ADMIN_PASSWORD=secret');
}

$header = getenv('TEST_AUTH_HEADER');
if (is_string($header) && $header !== '') {
    $_SERVER['HTTP_AUTHORIZATION'] = $header;
} else {
    $user = getenv('TEST_AUTH_USER');
    if (is_string($user) && $user !== '') {
        $_SERVER['PHP_AUTH_USER'] = $user;
        $pass = getenv('TEST_AUTH_PW');
        $_SERVER['PHP_AUTH_PW'] = is_string($pass) ? $pass : '';
    }
}

require __DIR__ . '/../../config.inc.php';
require __DIR__ . '/../../library.inc.php';

require_admin_basic_auth();
echo 'OK';
