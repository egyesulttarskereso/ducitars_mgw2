<?php
/**
 * POST /message_board
 *
 * A fal legfrissebb lapja, 20 sor. A before_id a régebbi lap.
 * A hívás frissíti a jelenlétet, és törli az 5 percnél régebbi sorokat.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { before_id? }
 * 200: { success, results[], has_more }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('message_board');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/message_board.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$json = message_board_json();
$beforeId = message_board_parse_before(
    array_key_exists('before_id', $json) ? $json['before_id'] : null,
    array_key_exists('before_id', $json)
);
if ($beforeId === null) {
    json_response(array('success' => false, 'error' => 'Érvénytelen before_id'), 400);
}

require_user_auth();

message_board_list((int) $_SESSION['sess_member_id'], $beforeId);
