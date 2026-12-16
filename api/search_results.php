<?php
/**
 * POST /search_results
 *
 * Találati lista. Üres body a -2 (Nekem ajánlottak). A search_id a
 * -2…-12 preset vagy a saját saved_searches.id. Szűrő csak search_id nélkül.
 * A nehéz olvasás a slave-en, a mentés és a napló a masteren.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * 200: { success, total, page, page_size, search_id, previous_id, saved_id, saved_name, filter, results[] }
 * 403: vip_required
 * 404: saved_search_invalid
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('search_results');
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

json_response(search_results_for_member(
    $memberId,
    $profile,
    $county,
    $vip,
    $diplomas,
    search_results_body()
));
