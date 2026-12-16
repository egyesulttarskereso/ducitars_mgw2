<?php
/**
 * POST /message_board_online
 *
 * Kik vannak az üzenőfalon: az utolsó 5 perc jelenléte.
 * A hívás nem ír. A jelenlétet a fal lapja frissíti.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * 200: { success, results[] }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('message_board_online');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/message_board.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

message_board_online_list();
