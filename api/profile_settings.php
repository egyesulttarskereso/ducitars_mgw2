<?php
/**
 * POST /profile_settings
 *
 * Rendszerbeállítások és a mobil push kapcsolók. Üres jelszó nem cserél.
 * Láthatóság és reklám csak élő VIP-nél íródik. Hiányzó push kulcs megmarad.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('profile_settings');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/profile_edit.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();
profile_edit_save_settings((int) $_SESSION['sess_member_id'], profile_edit_body());
