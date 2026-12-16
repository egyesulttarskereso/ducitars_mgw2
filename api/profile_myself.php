<?php
/**
 * POST /profile_myself
 *
 * Saját adataim mentése. Belépés kell. A név és a bemutatkozás
 * változása moderátor sort nyit.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('profile_myself');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/profile_edit.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();
profile_edit_save_myself((int) $_SESSION['sess_member_id'], profile_edit_body());
