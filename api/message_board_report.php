<?php
/**
 * POST /message_board_report
 *
 * Egy hozzászólás jelentése. Nincs napló és nincs darabszám-plafon.
 * Minden hívás egy levelet küld a SPAM_ALERT_EMAIL címre.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { message_id, reason }
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('message_board_report');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/message_board.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$json = message_board_json();
$messageId = message_board_parse_id($json['message_id'] ?? null);
if ($messageId === null) {
    json_response(array('success' => false, 'error' => 'Érvénytelen azonosító'), 400);
}
$reason = array_key_exists('reason', $json) && is_string($json['reason'])
    ? profile_report_reason($json['reason'])
    : null;
if ($reason === null) {
    json_response(array('success' => false, 'error' => MESSAGE_BOARD_REASON_ERROR), 400);
}

require_user_auth();

message_board_report((int) $_SESSION['sess_member_id'], $messageId, $reason);
