<?php
/**
 * POST /messages_thread
 *
 * Egy partnerrel folytatott csevegés, 40-es lapokban, a masterről.
 * Megnyitás: partner_id, a legutóbbi lap és a fejléc.
 * Visszafelé: before_id + before_time. Frissítés: after_id + after_time.
 * A kettő együtt hibás. A trash hiányzik vagy hamis: a Szemetes kimarad.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * 200: { success, has_more, oldest_*, newest_*, messages[], header? }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('messages_thread');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/messages_thread.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$body = messages_thread_read_body();
if ($body === null) {
    json_response(array('success' => false, 'error' => 'Érvénytelen kérés'), 400);
}

$parsed = messages_thread_parse($body);
if (isset($parsed['error'])) {
    json_response(array('success' => false, 'error' => $parsed['error']), 400);
}

require_user_auth();

$memberId = (int) $_SESSION['sess_member_id'];
$partnerId = $parsed['partner_id'];
if (messages_thread_is_self($memberId, $partnerId)) {
    json_response(array('success' => false, 'error' => 'Érvénytelen partner'), 400);
}

json_response(messages_thread_for_member(
    $memberId,
    $partnerId,
    $parsed['before'],
    $parsed['after'],
    $parsed['trash']
));
