<?php
/**
 * POST /login_refresh
 *
 * Lejárt PHP session pótlása a tárolt refresh tokennel. X-API-KEY kell,
 * X-USER-AUTH nem. A törzs: { refresh_token, push_token?, push_token_platform? }.
 * Siker: ugyanaz a JSON, mint a login, új token és új refresh_token.
 * Hibás, lejárt vagy már felhasznált token: 401, a login zárolás nélkül.
 *
 * A 200-as válasz a login.php mezőit adja, plusz az új refresh_token.
 * A members_last_login_time sort nem írja, és last_login_time nincs a válaszban.
 * A következő bejelentkezett kérés írja az oszlopot, ha a tárolt nap korábbi.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('login_refresh');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/member_session.php';
require_once __DIR__ . '/../lib/refresh_token.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$refreshToken = request_field('refresh_token');
$pushToken = request_field('push_token');
$pushTokenPlatform = strtolower(request_field('push_token_platform'));

if ($pushToken !== '' && strlen($pushToken) > 512) {
    json_response(array('success' => false, 'error' => 'Érvénytelen push token'), 400);
}
if ($pushTokenPlatform !== '' && !in_array($pushTokenPlatform, array('ios', 'android'), true)) {
    json_response(array('success' => false, 'error' => 'Érvénytelen push_token_platform'), 400);
}

$fail = array('success' => false, 'error' => 'Sikertelen munkamenet-megújítás');

if (!refresh_token_is_well_formed($refreshToken)) {
    json_response($fail, 401);
}

$memberId = refresh_token_member_id($refreshToken);
if ($memberId === null) {
    json_response($fail, 401);
}

$memberAllData = fetch_live_member_by_id($memberId);
if ($memberAllData === null) {
    refresh_token_revoke($refreshToken);
    json_response($fail, 401);
}

$clientIp = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
$remoteAddrValid = filter_var($clientIp, FILTER_VALIDATE_IP);
$remoteAddr = $remoteAddrValid !== false ? $remoteAddrValid : '';

session_start();
$response = start_member_session($memberAllData, $remoteAddr, $pushToken, $pushTokenPlatform, false);
$newRefresh = refresh_token_replace($refreshToken, $memberId);
if ($newRefresh === null) {
    json_response($fail, 401);
}
$response['refresh_token'] = $newRefresh;
json_response($response);
