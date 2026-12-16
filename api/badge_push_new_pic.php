<?php
/**
 * POST /badge_push_new_pic
 *
 * A www.ducitars.hu hívja, miután a tag új profilképet töltött fel.
 * X-API-KEY kell, X-USER-AUTH nincs.
 * mgw2_badge_push($url, $apiKey, $memberId, $partnerId): a member_id
 * a címzett, a partner_id a feltöltő. A címzett alert_new_pic kapcsolója
 * yes kell, active vagy hibernated adattáblán. Más esetben nincs FCM.
 * Látható push, koppintásra /adatlap/{partner_id}/. Cím a feltöltő neve,
 * szöveg: Az imént új képe(ke)t töltött fel magáról.
 * Siker akkor is, ha a kapcsoló ki van, nincs token, vagy az FCM hibázik.
 *
 * Fejlécek: X-API-KEY
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('badge_push_new_pic');
require_once __DIR__ . '/../lib/badge_push.php';

ignore_user_abort(true);

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$ids = badge_thread_ids_from_body(true);
badge_push_new_pic($ids['member_id'], $ids['partner_id']);

json_response(array('success' => true));
