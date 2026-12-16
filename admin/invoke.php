<?php
/**
 * Kézi végpont-hívás, egy webes kérés. A böngésző JSON-t küld,
 * php://input-ot itt olvassuk ki, az endpoint utána a $_POST-ot látja.
 */

$raw = file_get_contents('php://input');
$meta = json_decode(is_string($raw) ? $raw : '', true);
if (!is_array($meta)) {
    $meta = array();
}

define('MGW2_TEST_CAPTURE', true);
require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_admin_basic_auth();

header('Content-Type: application/json; charset=utf-8');

$catalog = require __DIR__ . '/catalog.php';
$forms = isset($catalog['forms']) && is_array($catalog['forms']) ? $catalog['forms'] : array();
$tool = isset($meta['tool']) ? (string) $meta['tool'] : '';
if (!isset($forms[$tool])) {
    echo json_encode(array('status' => 404, 'body' => 'Ismeretlen űrlap'), JSON_UNESCAPED_UNICODE);
    exit;
}
$form = $forms[$tool];
$fields = isset($meta['fields']) && is_array($meta['fields']) ? $meta['fields'] : array();

$body = array();
$userAuth = '';
foreach ($form['fields'] as $field) {
    $name = (string) $field['name'];
    $value = isset($fields[$name]) ? (string) $fields[$name] : '';
    if (($field['in'] ?? 'body') === 'header') {
        $userAuth = $value;
    } elseif ($value !== '') {
        if (($field['type'] ?? '') === 'int' && preg_match('/^-?(0|[1-9][0-9]*)$/', $value) === 1) {
            $body[$name] = (int) $value;
        } else {
            $body[$name] = $value;
        }
    }
}

$allowed = array('ver', 'bug_report', 'login', 'login_refresh', 'verify', 'logout', 'reg_check_name', 'reg_check_email', 'reg_photo_upload', 'reg_photo_crop', 'reg_resend_email', 'password_reset', 'password_reset_confirm', 'reg_handler', 'reg_get_county', 'reg_get_city', 'badge_cursors', 'badge_counts', 'welcome', 'account', 'account_delete', 'hibernate', 'diploma_mode', 'search_menu', 'search_delete', 'search_results', 'search_count', 'badge_push_mail', 'badge_push_event', 'badge_push_thread', 'badge_push_board', 'badge_push_board_online', 'badge_push_hibernate', 'badge_push_wink', 'badge_push_board_reply', 'badge_push_new_pic', 'badge_push_seen', 'messages', 'messages_search', 'messages_thread', 'message_templates', 'messages_send', 'messages_report', 'message_board', 'message_board_online', 'message_board_send', 'message_board_report', 'messages_folder', 'contacts_add', 'contacts', 'contacts_remove', 'profile', 'profile_similar', 'profile_edit', 'profile_myself', 'profile_ideal', 'profile_ai_bio', 'profile_settings', 'profile_email', 'profile_report', 'wink', 'pair_quiz', 'pair_quiz_submit', 'personality_test', 'personality_test_submit', 'personality_test_reset', 'sms_send', 'hibernated_alert', 'photo_album', 'photo_upload', 'photo_delete', 'photo_visibility', 'photo_order', 'coupon_redeem', 'play_rtdn', 'play_status', 'play_cancel', 'apple_ipn', 'apple_ipn_sandbox', 'apple_status', 'apple_purchase');
$script = (string) $form['script'];
if (!in_array($script, $allowed, true)) {
    echo json_encode(array('status' => 400, 'body' => 'Ismeretlen végpont'), JSON_UNESCAPED_UNICODE);
    exit;
}

$_SERVER['REQUEST_METHOD'] = (string) $form['method'];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_X_API_KEY'] = !empty($meta['bad_api_key']) ? 'invalid-on-purpose' : API_KEY;
if ($userAuth !== '') {
    $_SERVER['HTTP_X_USER_AUTH'] = $userAuth;
} else {
    unset($_SERVER['HTTP_X_USER_AUTH']);
}
$_POST = $body;

try {
    require __DIR__ . '/../api/' . $script . '.php';
    $status = 200;
    $payload = array('error' => 'az endpoint nem válaszolt');
} catch (ApiResponseException $e) {
    $status = $e->status;
    $payload = $e->payload;
}

echo json_encode(array(
    'status' => $status,
    'body' => json_encode($payload, JSON_UNESCAPED_UNICODE),
), JSON_UNESCAPED_UNICODE);
