<?php
/**
 * POST /contacts
 *
 * A Kapcsolataim kilenc listája. Üres body: minden szekció első lapja.
 * section, offset és limit: egy szekció lapja. Olvasás a masterről,
 * a fotó thumb120.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('contacts');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/contacts_lists.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

$raw = file_get_contents('php://input');
if (!is_string($raw) || trim($raw) === '') {
    $json = array();
} else {
    $json = json_decode($raw, true);
    if (!is_array($json)) {
        json_response(array('success' => false, 'error' => 'bad_request'), 400);
    }
}

$parsed = contacts_lists_parse($json);
if (isset($parsed['error'])) {
    json_response(array('success' => false, 'error' => $parsed['error']), 400);
}

json_response(contacts_lists_payload((int) $_SESSION['sess_member_id'], $parsed['sections']));
