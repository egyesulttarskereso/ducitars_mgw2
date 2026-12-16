<?php
/**
 * POST /welcome
 *
 * A belépés utáni főoldal. Fejléc (VIP jelző és lejárat), értesítések,
 * fel nem használt VIP kupon, neked ajánljuk, két esemény, látogatók
 * és kedvencek.
 * A quick_search a legutóbbi saved_searches auto sor, különben a
 * kiszámolt kor és nem. Az API a saved_searches táblát nem írja.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: {}
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('welcome');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/welcome.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

$memberId = (int) $_SESSION['sess_member_id'];
$previousLogin = $_SESSION['last_login_time'] ?? null;
json_response(welcome_payload($memberId, is_string($previousLogin) ? $previousLogin : null));
