<?php
/**
 * Futtató a play_rtdn.php-hoz. A szülő teszt subprocess-ben indítja.
 *
 * Env: TEST_METHOD, TEST_BODY (JSON, php://input helyett $_POST),
 * TEST_PLAY_TOKEN, TEST_QUERY_TOKEN.
 */

putenv('API_KEY=test-api-key-123');
putenv('SESSION_ENC_KEY=test-session-key-32-bytes-long!!');
$playToken = getenv('TEST_PLAY_TOKEN');
putenv('PLAY_RTDN_TOKEN=' . (is_string($playToken) ? $playToken : ''));

$_SERVER['REQUEST_METHOD'] = getenv('TEST_METHOD') !== false && getenv('TEST_METHOD') !== '' ? getenv('TEST_METHOD') : 'POST';
$_SERVER['REMOTE_ADDR'] = '203.0.113.50';
$queryToken = getenv('TEST_QUERY_TOKEN');
if (is_string($queryToken) && $queryToken !== '') {
    $_GET['token'] = $queryToken;
}

$bodyRaw = getenv('TEST_BODY');
if (is_string($bodyRaw) && $bodyRaw !== '') {
    $decoded = json_decode($bodyRaw, true);
    if (is_array($decoded)) {
        $_POST = $decoded;
    }
}

require __DIR__ . '/../../api/play_rtdn.php';
