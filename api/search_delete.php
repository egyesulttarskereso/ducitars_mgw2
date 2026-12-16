<?php
/**
 * POST /search_delete
 *
 * A belépett tag egy mentett keresését törli. A tag a sessionből jön.
 * Az id a search_menu saved tömbjének id mezője, hand típus. Az auto
 * sor (previous) nem törölhető. Az ellenőrzés a session előtt fut.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { id }
 * 200: { success: true }
 * 404: saved_search_invalid
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('search_delete');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/search_delete.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$id = search_delete_parse_id(search_delete_request_id());
if ($id === null) {
    json_response(array('success' => false, 'error' => 'Érvénytelen kérés'), 400);
}

require_user_auth();

search_delete_run((int) $_SESSION['sess_member_id'], $id);
