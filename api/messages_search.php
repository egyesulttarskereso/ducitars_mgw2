<?php
/**
 * POST /messages_search
 *
 * A bejelentkezett tag levelezőpartnerei között keres név elejére.
 * A registered és a gold kimarad. A törölt és a hibernált partner benne marad.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { q }
 * 200: { success, results[] }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('messages_search');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/messages_search.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

$q = request_field('q');
$queryError = messages_search_query_error($q);
if ($queryError !== null) {
    json_response(array('success' => false, 'error' => $queryError), 400);
}

$memberId = (int) $_SESSION['sess_member_id'];
$results = messages_search_for_member($memberId, $q);

json_response(array(
    'success' => true,
    'results' => $results,
));
