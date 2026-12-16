<?php
/**
 * POST /contacts_add
 *
 * A bejelentkezett tag kedvencnek, tiltottnak vagy érdektelennek
 * jelöl egy active partnert. A kedvenc és a tiltott egymást váltja.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * 200: { success: true, contact_type }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('contacts_add');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/contacts_add.php';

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

$parsed = contacts_add_parse($json);
if (isset($parsed['error'])) {
    json_response(array('success' => false, 'error' => $parsed['error']), (int) $parsed['status']);
}

contacts_add_deliver((int) $_SESSION['sess_member_id'], $parsed);
