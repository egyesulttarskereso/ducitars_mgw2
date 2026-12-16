<?php
/**
 * POST /badge_push_event
 *
 * A www.ducitars.hu hívja event_log beszúrása után. X-API-KEY kell, X-USER-AUTH nem.
 * Body: { member_id } a whom. A push navigációja /kapcsolataim.
 * Siker akkor is, ha nincs token vagy az FCM hibázik.
 *
 * Fejlécek: X-API-KEY
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('badge_push_event');
require_once __DIR__ . '/../lib/badge_push.php';

ignore_user_abort(true);

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$memberId = badge_member_id_from_body();
badge_push_member($memberId, '/kapcsolataim');

json_response(array('success' => true));
