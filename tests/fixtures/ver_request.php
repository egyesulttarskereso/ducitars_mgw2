<?php
/**
 * Futtató a ver.php-hoz, DB nélkül. A szülő teszt subprocess-ben indítja.
 *
 * Env:
 *   TEST_API_KEY, TEST_METHOD, TEST_BODY (JSON, $_POST-ba dekódolva),
 *   TEST_MIN_IOS, TEST_MIN_ANDROID — a config a putenv értékeket olvassa.
 */

putenv('API_KEY=test-api-key-123');

$minIos = getenv('TEST_MIN_IOS');
putenv('MIN_APP_VERSION_IOS=' . (($minIos !== false && $minIos !== '') ? $minIos : '10'));
$minAndroid = getenv('TEST_MIN_ANDROID');
putenv('MIN_APP_VERSION_ANDROID=' . (($minAndroid !== false && $minAndroid !== '') ? $minAndroid : '10'));

$_SERVER['REQUEST_METHOD'] = getenv('TEST_METHOD') !== false && getenv('TEST_METHOD') !== '' ? getenv('TEST_METHOD') : 'POST';
$_SERVER['REMOTE_ADDR'] = '203.0.113.50';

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

require __DIR__ . '/../../api/ver.php';
