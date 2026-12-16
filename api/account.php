<?php
/**
 * POST /account
 *
 * A belépett tag státusza és VIP-je. Üres törzs. A tag a sessionből jön.
 * Törölt, hibernált és félkész tag is 200:
 * a 401 a hiányzó vagy érvénytelen token és a lejárt munkamenet.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: {}
 * 200: { success, status, vip, vip_until, pay_diploma_mode, diploma_mode }
 * A két diplomás mező bool. pay_diploma_mode: válthat-e módba.
 * diploma_mode: épp diplomás módban van-e. Csak active tagnál lehet igaz.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('account');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/account.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

$memberId = (int) $_SESSION['sess_member_id'];
json_response(account_load($memberId));
