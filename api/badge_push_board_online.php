<?php
/**
 * POST /badge_push_board_online
 *
 * A www.ducitars.hu hívja, ha az üzenőfal jelenlévőinek halmaza változott.
 * X-API-KEY kell, X-USER-AUTH nincs. A member_id a még jelen lévő tag.
 * Csendes FCM, navigation /profilom/uzenofal/online. Nincs jelvényszám.
 * Siker akkor is, ha nincs token vagy az FCM hibázik.
 *
 * Fejlécek: X-API-KEY
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('badge_push_board_online');
require_once __DIR__ . '/../lib/badge_push.php';

ignore_user_abort(true);

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

badge_push_board(badge_member_id_from_body(), true);

json_response(array('success' => true));
