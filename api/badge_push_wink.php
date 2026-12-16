<?php
/**
 * POST /badge_push_wink
 *
 * A www.ducitars.hu hívja, miután az instant üzenetet beírta.
 * X-API-KEY kell, X-USER-AUTH nincs. Nem ír levelet.
 * mgw2_badge_push($url, $apiKey, $memberId, $partnerId, $type):
 * a member_id a címzett, a partner_id a küldő, a type 1–7.
 * Ha alert_push_mail yes, látható szálpush, különben csendes szál.
 * Mindkét ág után csendes /menu. Siker akkor is, ha nincs token.
 *
 * Fejlécek: X-API-KEY
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('badge_push_wink');
require_once __DIR__ . '/../lib/wink.php';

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
if ($partnerId === null || $partnerId === $memberId) {
    json_response(array('success' => false, 'error' => 'Érvénytelen partner_id'), 400);
}
$type = wink_push_type($body['type'] ?? null);
if ($type === null) {
    json_response(array('success' => false, 'error' => 'Érvénytelen típus'), 400);
}

wink_push_to($memberId, $partnerId, wink_sender_push_name($partnerId), $type);

json_response(array('success' => true));
