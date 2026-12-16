<?php
/**
 * POST /badge_push_thread
 *
 * A www.ducitars.hu hívja, miután a néző elolvasta a szálat. X-API-KEY kell,
 * X-USER-AUTH nincs. member_id: akinek az appja frissít. partner_id: aki
 * olvasott, a navigáció /uzeneteim/{partner_id}. Nincs notification és nincs hang.
 * Siker akkor is, ha nincs token vagy az FCM hibázik.
 *
 * Fejlécek: X-API-KEY
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('badge_push_thread');
require_once __DIR__ . '/../lib/badge_push.php';

ignore_user_abort(true);

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$ids = badge_thread_ids_from_body(true);
badge_push_thread($ids['member_id'], $ids['partner_id'], false);

json_response(array('success' => true));
