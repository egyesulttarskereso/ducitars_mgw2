<?php
/**
 * POST /profile_edit
 *
 * A szerkesztő három fülének jelenlegi értéke. Belépés kell.
 * Üres törzs is elég. Minden lekérdezés a fő szerveren megy.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * 200: { success, myself, ideal, settings }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('profile_edit');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/profile_edit.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();
profile_edit_body();
profile_edit_read((int) $_SESSION['sess_member_id']);
