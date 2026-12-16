<?php
/**
 * POST /badge_push_seen
 *
 * A www.ducitars.hu hívja, miután a megnez sort beírta az event_logba.
 * X-API-KEY kell, X-USER-AUTH nincs. Nem ír naplót.
 * mgw2_badge_push($url, $apiKey, $memberId, $partnerId): a member_id
 * a megtekintett tag, a partner_id a néző. Azonos azonosító, a
 * 100000, 100001 és 1000000 néző, ismeretlen státusz vagy hiányzó
 * sor: nincs FCM. A címzett alert_push_seen_me kapcsolója yes, és
 * 5 percen belül legfeljebb 10 megnez sor: látható push. Élő
 * előfizetőnél a néző neve és adatlapja, különben név nélkül az
 * előfizetés lapja. Utána, és a kapcsoló vagy a plafon miatt
 * kimaradó tálca után is, csendes /menu.
 * Siker akkor is, ha nincs token vagy az FCM hibázik.
 *
 * Fejlécek: X-API-KEY
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('badge_push_seen');
require_once __DIR__ . '/../lib/badge_push.php';

ignore_user_abort(true);

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$body = badge_body_array();
$memberId = badge_parse_id($body['member_id'] ?? null);
if ($memberId === null) {
    json_response(array('success' => false, 'error' => 'Érvénytelen member_id'), 400);
}
$partnerId = badge_parse_id($body['partner_id'] ?? null);
if ($partnerId === null) {
    json_response(array('success' => false, 'error' => 'Érvénytelen partner_id'), 400);
}

badge_push_seen($memberId, $partnerId);

json_response(array('success' => true));
