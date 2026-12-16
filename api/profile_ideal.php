<?php
/**
 * POST /profile_ideal
 *
 * Ideális jelölt mentése. A radius kulcs hiánya a tárolt kört hagyja.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('profile_ideal');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/profile_edit.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();
profile_edit_save_ideal((int) $_SESSION['sess_member_id'], profile_edit_body());
