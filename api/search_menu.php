<?php
/**
 * POST /search_menu
 *
 * A Keresés menü adatai. A previous a legutóbbi auto keresés, a saved
 * a mentett hand keresések. A user_id a sessionből jön, a kliens nem adja meg.
 * Üres previous és üres saved nem hiba.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: {}
 * 200: { success, previous, saved[] }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('search_menu');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/search_menu.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

$memberId = (int) $_SESSION['sess_member_id'];
json_response(search_menu_for_member($memberId));
