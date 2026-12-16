<?php
/**
 * POST /messages
 *
 * A bejelentkezett tag beszélgetései, 10-es lapokban.
 * A trash hiányzik vagy hamis: a Szemetes kimarad. A trash igaz: csak a Szemetes.
 * A registered és a gold kimarad. A törölt és a hibernált partner benne marad.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { offset?, trash? }
 * 200: { success, results[], has_more }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('messages');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/messages_list.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$offset = messages_list_request_offset();
if ($offset === null) {
    json_response(array('success' => false, 'error' => 'Érvénytelen offset'), 400);
}

$trash = messages_list_request_trash();
if ($trash === null) {
    json_response(array('success' => false, 'error' => 'Érvénytelen trash'), 400);
}

require_user_auth();

$memberId = (int) $_SESSION['sess_member_id'];
$page = messages_list_for_member($memberId, $offset, $trash);

json_response(array(
    'success' => true,
    'results' => $page['results'],
    'has_more' => $page['has_more'],
));
