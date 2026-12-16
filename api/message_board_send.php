<?php
/**
 * POST /message_board_send
 *
 * Hozzászólás az üzenőfalra. Szöveg és emoji. A parent_id a válaszolt sor.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { text, parent_id? }
 * 200: { success, id }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('message_board_send');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/message_board.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$json = message_board_json();
if (!array_key_exists('text', $json) || !is_string($json['text']) || message_board_store_text($json['text']) === null) {
    json_response(array('success' => false, 'error' => MESSAGE_BOARD_EMPTY_ERROR), 400);
}
$parentId = message_board_parse_before(
    array_key_exists('parent_id', $json) ? $json['parent_id'] : null,
    array_key_exists('parent_id', $json)
);
if ($parentId === null) {
    json_response(array('success' => false, 'error' => 'Érvénytelen parent_id'), 400);
}

require_user_auth();

message_board_send((int) $_SESSION['sess_member_id'], $json['text'], $parentId);
