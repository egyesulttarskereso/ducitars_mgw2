<?php
/**
 * POST /account_delete
 *
 * A belépett tag törlése. A tag a sessionből jön. A reason JSON
 * egész szám, 0–255. Az ellenőrzés a session előtt fut, hibás ok
 * adatbázist nem ér. Az 1 és a 2 ok levelet küld, értékelés nélkül.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { reason }
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('account_delete');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/account_delete.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$reason = account_delete_reason(account_delete_request_reason());
if ($reason === null) {
    json_response(array('success' => false, 'error' => 'Az ok 0 és 255 közötti egész szám'), 400);
}

require_user_auth();

account_delete_run((int) $_SESSION['sess_member_id'], $reason);
