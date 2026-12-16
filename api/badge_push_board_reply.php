<?php
/**
 * POST /badge_push_board_reply
 *
 * A www.ducitars.hu hívja, ha egy üzenőfali hozzászólás válasz egy másikra.
 * Csak a megszólított hozzászólás szerzőjének. X-API-KEY kell, X-USER-AUTH nincs.
 * mgw2_badge_push($url, $apiKey, $memberId, $partnerId): a member_id
 * a megszólított szerző, a partner_id a válaszoló. Látható push,
 * koppintásra /profilom/uzenofal. Cím a válaszoló neve, szöveg:
 * Válaszolt neked az üzenőfalon.
 * Siker akkor is, ha nincs token vagy az FCM hibázik.
 *
 * Fejlécek: X-API-KEY
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('badge_push_board_reply');
require_once __DIR__ . '/../lib/badge_push.php';

ignore_user_abort(true);

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$ids = badge_thread_ids_from_body(true);
badge_push_board_reply($ids['member_id'], $ids['partner_id']);

json_response(array('success' => true));
