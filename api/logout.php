<?php
/**
 * POST /logout
 *
 * A belépett session lezárása, és ha a törzsben refresh_token van, annak
 * az egy sornak a törlése a mgw2_refresh_tokens táblából. Élő X-USER-AUTH
 * nélkül is sikeres, ha a refresh token még érvényes. Sem session, sem
 * érvényes refresh token: 401. Siker előtt a kilépő tag push tokenje
 * kiürül (push_token_id = '', push_token_platform = NULL). Ha a session
 * és a refresh token más tagé, mindkét sor ürül. Sikertelen kijelentkezés
 * tokent nem módosít.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH (opcionális, ha a session még él)
 * Body: { refresh_token? }
 * 200: { success: true }
 * 401: hiányzó kulcs, vagy sem session, sem érvényes refresh token
 * 405: nem POST
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('logout');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/refresh_token.php';
require_once __DIR__ . '/../lib/badge_push.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$refreshToken = request_field('refresh_token');
$refreshMemberId = null;
$refreshOk = false;
if ($refreshToken !== '') {
    $refreshMemberId = refresh_token_row_member_id($refreshToken);
    $refreshOk = refresh_token_revoke($refreshToken);
}

$sessionOk = resume_user_session();
$sessionMemberId = 0;
if ($sessionOk) {
    $sessionMemberId = (int) $_SESSION['sess_member_id'];
    $_SESSION = array();
    session_destroy();
}

if (!$sessionOk && !$refreshOk) {
    json_response(array('success' => false, 'error' => 'Érvénytelen vagy hiányzó token'), 401);
}

$clearIds = array();
if ($sessionOk && $sessionMemberId > 0) {
    $clearIds[$sessionMemberId] = $sessionMemberId;
}
if ($refreshOk && $refreshMemberId !== null && $refreshMemberId > 0) {
    $clearIds[$refreshMemberId] = $refreshMemberId;
}
foreach ($clearIds as $clearId) {
    badge_push_forget_token($clearId);
}

json_response(array('success' => true));
