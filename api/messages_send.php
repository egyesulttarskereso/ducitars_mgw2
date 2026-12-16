<?php
/**
 * POST /messages_send
 *
 * Egy hívás vagy szöveget küld (JSON: partner_id, text, save_template, is_ai),
 * vagy egy fotót (multipart: partner_id, file). A kettő együtt, vagy egyik
 * sem, 400. A siker a küldő shardjának levélazonosítója.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('messages_send');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/messages_send.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

$contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
$file = isset($_FILES['file']) && is_array($_FILES['file']) ? $_FILES['file'] : null;
$multipart = str_contains($contentType, 'multipart/form-data') || $file !== null;
if ($multipart) {
    $parsed = messages_send_parse(null, $_POST, $file, true);
} else {
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '') {
        $json = array();
    } else {
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            mail_send_error('bad_request', 400);
        }
    }
    $parsed = messages_send_parse($json, array(), null, false);
}
if (isset($parsed['error'])) {
    mail_send_error((string) $parsed['error'], (int) $parsed['status']);
}

messages_send_deliver((int) $_SESSION['sess_member_id'], $parsed);
