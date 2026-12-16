<?php
/**
 * POST /badge_counts
 *
 * Olvasatlan levelek és új kapcsolati események. Ugyanaz a számoló,
 * mint a push. A mentett keresések listája nem része a válasznak.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: {}
 * 200: { success, unread_messages, new_events, remaining_mails }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('badge_counts');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/badge_counts.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

$memberId = (int) $_SESSION['sess_member_id'];
$counts = badge_counts_for_member($memberId);
if ($counts === null) {
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

json_response(array(
    'success' => true,
    'unread_messages' => $counts['unread_messages'],
    'new_events' => $counts['new_events'],
    'remaining_mails' => $counts['remaining_mails'],
));
