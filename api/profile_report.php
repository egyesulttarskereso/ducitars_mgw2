<?php
/**
 * POST /profile_report
 *
 * Profil visszaélés jelentése. A jelentő a session tagja. Az indoklás
 * kötelező. Ugyanaz a pár 24 órán belül nem jelenthető újra.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { member_id, reason }
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('profile_report');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/profile_report.php';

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

$parsed = profile_report_parse($json);
if (isset($parsed['error'])) {
    json_response(array('success' => false, 'error' => $parsed['error']), (int) $parsed['status']);
}

profile_report_deliver((int) $_SESSION['sess_member_id'], $parsed);
