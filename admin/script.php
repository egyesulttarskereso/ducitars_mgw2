<?php
/**
 * Egybefüggő tesztfájl futtatása ugyanebben a webes folyamatban.
 * Ezek a fájlok nem indítanak CLI-t. Az exit csak ezt a kérést zárja.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_admin_basic_auth();

$allowed = array(
    'app_log' => __DIR__ . '/../tests/app_log.test.php',
    'ga4' => __DIR__ . '/../tests/ga4.test.php',
    'bug_report_rules' => __DIR__ . '/../tests/bug_report.test.php',
    'badge' => __DIR__ . '/../tests/badge.test.php',
    'push_test' => __DIR__ . '/../tests/push_test.test.php',
    'welcome_rules' => __DIR__ . '/../tests/welcome.test.php',
    'account_rules' => __DIR__ . '/../tests/account.test.php',
    'account_delete_rules' => __DIR__ . '/../tests/account_delete.test.php',
    'hibernate_rules' => __DIR__ . '/../tests/hibernate.test.php',
    'diploma_mode_rules' => __DIR__ . '/../tests/diploma_mode.test.php',
    'search_menu_rules' => __DIR__ . '/../tests/search_menu.test.php',
    'search_delete_rules' => __DIR__ . '/../tests/search_delete.test.php',
    'search_results_rules' => __DIR__ . '/../tests/search_results.test.php',
    'search_count_rules' => __DIR__ . '/../tests/search_count.test.php',
    'messages_rules' => __DIR__ . '/../tests/messages_list.test.php',
    'messages_search_rules' => __DIR__ . '/../tests/messages_search.test.php',
    'messages_thread_rules' => __DIR__ . '/../tests/messages_thread.test.php',
    'message_templates_rules' => __DIR__ . '/../tests/message_templates.test.php',
    'messages_send_rules' => __DIR__ . '/../tests/messages_send.test.php',
    'messages_report_rules' => __DIR__ . '/../tests/messages_report.test.php',
    'message_board_rules' => __DIR__ . '/../tests/message_board.test.php',
    'messages_folder_rules' => __DIR__ . '/../tests/messages_folder.test.php',
    'contacts_add_rules' => __DIR__ . '/../tests/contacts_add.test.php',
    'contacts_rules' => __DIR__ . '/../tests/contacts_lists.test.php',
    'contacts_remove_rules' => __DIR__ . '/../tests/contacts_remove.test.php',
    'photo_album_rules' => __DIR__ . '/../tests/photo_album.test.php',
    'profile_rules' => __DIR__ . '/../tests/profile.test.php',
    'personality_test_rules' => __DIR__ . '/../tests/personality_test.test.php',
    'profile_similar_rules' => __DIR__ . '/../tests/profile_similar.test.php',
    'profile_edit_rules' => __DIR__ . '/../tests/profile_edit.test.php',
    'profile_ai_bio_rules' => __DIR__ . '/../tests/profile_ai_bio.test.php',
    'login_lockout' => __DIR__ . '/../tests/login_lockout.test.php',
    'session_token' => __DIR__ . '/../tests/session_token.test.php',
    'refresh_token' => __DIR__ . '/../tests/refresh_token.test.php',
    'reg_helpers' => __DIR__ . '/../tests/reg_helpers.test.php',
    'password_reset_rules' => __DIR__ . '/../tests/password_reset.test.php',
    'reg_handler_rules' => __DIR__ . '/../tests/reg_handler.test.php',
    'reg_places' => __DIR__ . '/../tests/reg_places.test.php',
    'play_billing' => __DIR__ . '/../tests/play_billing.test.php',
    'play_subscription' => __DIR__ . '/../tests/play_subscription.test.php',
    'apple_billing' => __DIR__ . '/../tests/apple_billing.test.php',
    'apple_store' => __DIR__ . '/../tests/apple_store.test.php',
    'apple_subscription' => __DIR__ . '/../tests/apple_subscription.test.php',
    'tmp_mail_is_ai_check' => __DIR__ . '/../tests/tmp_add_mail_is_ai_run.test.php',
    'tmp_mail_is_ai' => __DIR__ . '/../tests/tmp_add_mail_is_ai_run.test.php',
    'ducitars_schema_check' => __DIR__ . '/../tests/ducitars_schema_apply_run.test.php',
    'ducitars_schema' => __DIR__ . '/../tests/ducitars_schema_apply_run.test.php',
    'names_sync' => __DIR__ . '/../tests/names_sync_run.test.php',
    'mail_probe' => __DIR__ . '/mail_probe.php',
);
$name = isset($_GET['name']) ? (string) $_GET['name'] : '';
if (!isset($allowed[$name])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Ismeretlen teszt';
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
if ($name === 'tmp_mail_is_ai_check') {
    $GLOBALS['tmp_mail_is_ai_check_only'] = true;
}
if ($name === 'ducitars_schema_check') {
    $GLOBALS['ducitars_schema_check_only'] = true;
}
require $allowed[$name];
