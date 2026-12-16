<?php
/**
 * Futtató a coupon_redeem.php kapujához, adatbázis nélkül.
 *
 * Env: TEST_METHOD, TEST_API_KEY.
 */

putenv('API_KEY=test-api-key-123');
putenv('SESSION_ENC_KEY=test-session-key-32-bytes-long!!');

$_SERVER['REQUEST_METHOD'] = getenv('TEST_METHOD') !== false && getenv('TEST_METHOD') !== '' ? getenv('TEST_METHOD') : 'POST';
$_SERVER['REMOTE_ADDR'] = '203.0.113.50';

$apiKey = getenv('TEST_API_KEY');
if (is_string($apiKey) && $apiKey !== '') {
    $_SERVER['HTTP_X_API_KEY'] = $apiKey;
}

require __DIR__ . '/../../api/coupon_redeem.php';
