<?php
/**
 * Badge végpont hívása a DB előtt. A TEST_SCRIPT a fájl neve az api/ alatt.
 * A TEST_BODY $_POST-ba kerül, ha a php://input üres.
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

$script = getenv('TEST_SCRIPT');
$script = is_string($script) ? $script : '';
$allowed = array('badge_counts', 'badge_cursors', 'badge_push_mail', 'badge_push_event', 'badge_push_thread', 'badge_push_board', 'badge_push_board_online', 'badge_push_hibernate', 'badge_push_wink', 'badge_push_board_reply', 'badge_push_new_pic', 'badge_push_seen');
if (!in_array($script, $allowed, true)) {
    fwrite(STDERR, 'ismeretlen script');
    exit(1);
}

require __DIR__ . '/../../api/' . $script . '.php';
