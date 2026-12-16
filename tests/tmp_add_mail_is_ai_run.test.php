<?php
/**
 * Ideiglenes: mail is_ai oszlop felvétele böngészőből (/admin script suite).
 * A config és a library már betöltve van (admin/script.php).
 */

require_once __DIR__ . '/../scripts/tmp_add_mail_is_ai.php';

mgw2_api('tmp_add_mail_is_ai');

$checkOnly = !empty($GLOBALS['tmp_mail_is_ai_check_only']);
$code = mail_is_ai_run(array('check_only' => $checkOnly));
mail_is_ai_log("\nexit=$code\n");
if ($code !== 0) {
    http_response_code(500);
}
