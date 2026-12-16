<?php
/**
 * POST /sms_send
 *
 * SMS a partner mobilszámára. Az ár a SMS_PRICE. Levonás csak
 * sikeres átjáró után. A szám nem kerül a válaszba.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { member_id, text }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('sms_send');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/sms_send.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

$raw = file_get_contents('php://input');
if (!is_string($raw) || $raw === '') {
    $json = array();
} else {
    $json = json_decode($raw, true);
    if (!is_array($json)) {
        json_response(array('success' => false, 'error' => 'bad_request'), 400);
    }
}

$parsed = sms_send_parse($json);
if (isset($parsed['error'])) {
    json_response(array('success' => false, 'error' => $parsed['error']), (int) $parsed['status']);
}

sms_send_deliver((int) $_SESSION['sess_member_id'], $parsed);
