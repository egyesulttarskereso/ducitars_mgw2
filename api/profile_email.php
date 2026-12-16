<?php
/**
 * POST /profile_email
 *
 * Email-váltási kérelem. A cím a webes jóváhagyó linken cserélődik.
 * Sikeres kérelem után a session megszűnik, és a refresh token is,
 * ha a törzsben megjött.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { email, email_confirm, refresh_token? }
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('profile_email');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/profile_edit.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();
profile_edit_save_email((int) $_SESSION['sess_member_id'], profile_edit_body());
