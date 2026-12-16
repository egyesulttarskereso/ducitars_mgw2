<?php
/**
 * POST /messages_folder
 *
 * A bejelentkezett tag a partnerrel folytatott csevegést a saját
 * mail shardján szemétbe teszi, visszaállítja, vagy törli.
 * A partner példánya nem változik.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { partner_id, action: trash|restore|delete }
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('messages_folder');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/messages_folder.php';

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
        json_response(array('success' => false, 'error' => MESSAGES_FOLDER_ERROR), 400);
    }
}

$parsed = messages_folder_parse($json);
if (isset($parsed['error'])) {
    json_response(array('success' => false, 'error' => $parsed['error']), (int) $parsed['status']);
}

messages_folder_deliver((int) $_SESSION['sess_member_id'], $parsed);
