<?php
/**
 * Egy automata teszt-eset, egy webes kérés. Nem indít CLI-t.
 * GET ?suite=ver           → {"count":N}
 * GET ?suite=ver&i=0       → {"pass":bool,"label":"...","status":int,"body":"..."}
 */

$suite = isset($_GET['suite']) ? (string) $_GET['suite'] : '';
$all = require __DIR__ . '/web_cases.php';
if (!isset($all[$suite]) || !is_array($all[$suite])) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('error' => 'Ismeretlen suite'), JSON_UNESCAPED_UNICODE);
    exit;
}
$list = $all[$suite];

if (!isset($_GET['i'])) {
    require_once __DIR__ . '/../config.inc.php';
    require_once __DIR__ . '/../library.inc.php';
    require_admin_basic_auth();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('count' => count($list)));
    exit;
}

$index = (int) $_GET['i'];
if (!isset($list[$index]) || !is_array($list[$index])) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('error' => 'Ismeretlen eset'), JSON_UNESCAPED_UNICODE);
    exit;
}
$case = $list[$index];

if (isset($case['env']) && is_array($case['env'])) {
    foreach ($case['env'] as $key => $value) {
        putenv((string) $key . '=' . (string) $value);
    }
}

define('MGW2_TEST_CAPTURE', true);
require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_admin_basic_auth();

header('Content-Type: application/json; charset=utf-8');

$kind = isset($case['kind']) ? (string) $case['kind'] : 'endpoint';
$label = isset($case['label']) ? (string) $case['label'] : '';

if ($kind === 'auth') {
    $parsed = admin_credentials_from_header(isset($case['header']) ? (string) $case['header'] : '');
    $ok = admin_credentials_accept(
        $parsed[0],
        $parsed[1],
        isset($case['expected_user']) ? (string) $case['expected_user'] : '',
        isset($case['expected_pass']) ? (string) $case['expected_pass'] : ''
    );
    $expect = !empty($case['expect_ok']);
    echo json_encode(array(
        'pass' => $ok === $expect,
        'label' => $label,
        'status' => $ok ? 200 : 401,
        'body' => $ok ? 'OK' : 'Unauthorized',
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($kind === 'load_env') {
    $id = bin2hex(random_bytes(4));
    $keep = 'MGW2_ENV_KEEP_' . $id;
    $fresh = 'MGW2_ENV_FRESH_' . $id;
    putenv($keep . '=from-process');
    $tmp = tempnam(sys_get_temp_dir(), 'mgw2env');
    file_put_contents($tmp, $keep . "=from-file\n" . $fresh . "=from-file\n");
    load_env((string) $tmp);
    unlink((string) $tmp);
    $pass = getenv($keep) === 'from-process' && getenv($fresh) === 'from-file';
    echo json_encode(array(
        'pass' => $pass,
        'label' => $label,
        'status' => 200,
        'body' => $pass ? 'from-process / from-file' : 'env nem stimmelt',
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

$allowed = array('ver', 'bug_report', 'login', 'login_refresh', 'verify', 'logout', 'reg_check_name', 'reg_check_email', 'reg_photo_upload', 'reg_photo_crop', 'reg_resend_email', 'password_reset', 'password_reset_confirm', 'reg_handler', 'reg_get_county', 'reg_get_city', 'badge_cursors', 'badge_counts', 'welcome', 'account', 'account_delete', 'hibernate', 'diploma_mode', 'search_menu', 'search_delete', 'search_results', 'search_count', 'badge_push_mail', 'badge_push_event', 'badge_push_thread', 'badge_push_board', 'badge_push_board_online', 'badge_push_hibernate', 'badge_push_wink', 'badge_push_board_reply', 'badge_push_new_pic', 'badge_push_seen', 'messages', 'messages_search', 'messages_thread', 'message_templates', 'messages_send', 'messages_report', 'message_board', 'message_board_online', 'message_board_send', 'message_board_report', 'messages_folder', 'contacts_add', 'contacts', 'contacts_remove', 'profile', 'profile_similar', 'profile_edit', 'profile_myself', 'profile_ideal', 'profile_ai_bio', 'profile_settings', 'profile_email', 'profile_report', 'wink', 'pair_quiz', 'pair_quiz_submit', 'personality_test', 'personality_test_submit', 'personality_test_reset', 'sms_send', 'hibernated_alert', 'photo_album', 'photo_upload', 'photo_delete', 'photo_visibility', 'photo_order', 'coupon_redeem', 'play_rtdn', 'play_status', 'play_cancel', 'apple_ipn', 'apple_ipn_sandbox', 'apple_status', 'apple_purchase');
$script = isset($case['script']) ? (string) $case['script'] : '';
$method = isset($case['method']) ? (string) $case['method'] : 'POST';
$_SERVER['REQUEST_METHOD'] = $method;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
unset($_SERVER['HTTP_X_API_KEY'], $_SERVER['HTTP_X_USER_AUTH']);
if (isset($case['api_key']) && $case['api_key'] !== null && $case['api_key'] !== '') {
    $_SERVER['HTTP_X_API_KEY'] = (string) $case['api_key'];
}
$_POST = isset($case['body']) && is_array($case['body']) ? $case['body'] : array();
if (!empty($case['reg_session'])) {
    require_once __DIR__ . '/../lib/session_token.php';
    $_SERVER['HTTP_X_USER_AUTH'] = session_token_encode(bin2hex(random_bytes(16)));
}

$status = 400;
$payload = array('error' => 'Ismeretlen végpont');
if (in_array($script, $allowed, true)) {
    $path = __DIR__ . '/../api/' . $script . '.php';
    try {
        require $path;
        $status = 200;
        $payload = array('error' => 'az endpoint nem válaszolt');
    } catch (ApiResponseException $e) {
        $status = $e->status;
        $payload = $e->payload;
    }
}

$pass = true;
if (isset($case['expect_error'])) {
    $pass = isset($payload['error']) && $payload['error'] === $case['expect_error'];
}
if (!empty($case['expect_success'])) {
    $pass = isset($payload['success']) && $payload['success'] === true && !isset($payload['error']);
}
if (isset($case['expect_status'])) {
    $pass = $pass && $status === (int) $case['expect_status'];
}

echo json_encode(array(
    'pass' => $pass,
    'label' => $label,
    'status' => $status,
    'body' => json_encode($payload, JSON_UNESCAPED_UNICODE),
), JSON_UNESCAPED_UNICODE);
