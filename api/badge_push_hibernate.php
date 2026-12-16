<?php
/**
 * POST /badge_push_hibernate
 *
 * A www.ducitars.hu hívja, amikor a hibernált tag visszatér, és valaki
 * kérte az értesítést. X-API-KEY kell, X-USER-AUTH nincs.
 * mgw2_badge_push($url, $apiKey, $memberId, $partnerId): a member_id
 * a címzett, a partner_id a visszatérő. Látható push, koppintásra
 * /adatlap/{partner_id}/. Cím a visszatérő neve, szöveg:
 * Visszatért a hibernálásból!
 * Siker akkor is, ha nincs token vagy az FCM hibázik.
 *
 * Fejlécek: X-API-KEY
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('badge_push_hibernate');
require_once __DIR__ . '/../lib/badge_push.php';

ignore_user_abort(true);

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$ids = badge_thread_ids_from_body(true);
badge_push_hibernate($ids['member_id'], $ids['partner_id']);

json_response(array('success' => true));
