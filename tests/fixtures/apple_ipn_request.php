<?php
/**
 * Futtató az apple_ipn.php és az apple_ipn_sandbox.php kapujához.
 *
 * Env: TEST_SCRIPT, TEST_METHOD, TEST_BODY (JSON, php://input helyett $_POST),
 * TEST_APPLE_SECRET.
 */

putenv('API_KEY=test-api-key-123');
putenv('SESSION_ENC_KEY=test-session-key-32-bytes-long!!');
$secret = getenv('TEST_APPLE_SECRET');
putenv('APPLE_SHARED_SECRET=' . (is_string($secret) ? $secret : ''));

$script = getenv('TEST_SCRIPT');
if ($script !== 'apple_ipn' && $script !== 'apple_ipn_sandbox') {
    fwrite(STDERR, 'bad script');
    exit(1);
}

$_SERVER['REQUEST_METHOD'] = getenv('TEST_METHOD') !== false && getenv('TEST_METHOD') !== '' ? getenv('TEST_METHOD') : 'POST';
$_SERVER['REMOTE_ADDR'] = '203.0.113.50';

$bodyRaw = getenv('TEST_BODY');
if (is_string($bodyRaw) && $bodyRaw !== '') {
    $decoded = json_decode($bodyRaw, true);
    if (is_array($decoded)) {
        $_POST = $decoded;
    }
}

require __DIR__ . '/../../api/' . $script . '.php';
