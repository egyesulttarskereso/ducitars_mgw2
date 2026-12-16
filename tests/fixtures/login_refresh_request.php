<?php
/**
 * login_refresh.php hívása DB előtt. A TEST_BODY $_POST-ba kerül,
 * a request_field() onnan olvassa, ha a php://input üres.
 */

putenv('API_KEY=test-api-key-123');

$_SERVER['REQUEST_METHOD'] = getenv('TEST_METHOD') !== false && getenv('TEST_METHOD') !== ''
    ? (string) getenv('TEST_METHOD')
    : 'POST';
$_SERVER['REMOTE_ADDR'] = '203.0.113.40';

$apiKey = getenv('TEST_API_KEY');
if ($apiKey !== false && $apiKey !== '') {
    $_SERVER['HTTP_X_API_KEY'] = $apiKey;
}

$bodyRaw = getenv('TEST_BODY');
if ($bodyRaw !== false && $bodyRaw !== '') {
    $decoded = json_decode($bodyRaw, true);
    if (is_array($decoded)) {
        $_POST = $decoded;
    }
}

require __DIR__ . '/../../api/login_refresh.php';
