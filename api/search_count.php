<?php
/**
 * POST /search_count
 *
 * Ugyanaz a bemenet, mint a POST /search_results. Csak a találatok
 * számát adja. A szűrés a search_results_match() darabja, a lista
 * total mezőjével egyeznie kell. A SELECT a masteren fut.
 * Nem ment és nem ír naplót.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * 200: { success, total }
 * 403: vip_required
 * 404: saved_search_invalid
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('search_count');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/search_results.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

$memberId = (int) $_SESSION['sess_member_id'];
$profile = isset($_SESSION['sess_member_all_data']) && is_array($_SESSION['sess_member_all_data'])
    ? $_SESSION['sess_member_all_data']
    : array();
$county = isset($_SESSION['sess_megye']) ? (int) $_SESSION['sess_megye'] : 0;
$vip = (($_SESSION['vipstatus'] ?? '') === 'vip');
$diplomas = !empty($_SESSION['diplomas']);

json_response(search_results_count_for_member(
    $memberId,
    $profile,
    $county,
    $vip,
    $diplomas,
    search_results_body()
));
