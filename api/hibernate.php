<?php
/**
 * POST /hibernate
 *
 * A belépett active tag hibernálása. A tag a sessionből jön.
 * Body nincs. A fotók megmaradnak, a refresh tokenek törlődnek.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('hibernate');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/hibernate.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

hibernate_run((int) $_SESSION['sess_member_id']);
