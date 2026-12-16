<?php
/**
 * POST /contacts_remove
 *
 * A bejelentkezett tag kedvenc, tiltott vagy érdektelen kapcsolataiból
 * töröl, legfeljebb 20 partnert. A saját shard és a központi contacts
 * tábla frissül. A partner nem kap értesítést.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { type, partner_ids }
 * 200: { success, contact_type, removed }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('contacts_remove');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/contacts_remove.php';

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

$parsed = contacts_remove_parse($json, (int) $_SESSION['sess_member_id']);
if (isset($parsed['error'])) {
    json_response(array('success' => false, 'error' => $parsed['error']), (int) ($parsed['status'] ?? 400));
}

contacts_remove_deliver((int) $_SESSION['sess_member_id'], $parsed);
