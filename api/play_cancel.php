<?php
/**
 * POST /play_cancel
 *
 * A belépett tag Play-előfizetésének megújulását mondja le. A már kifizetett
 * idő megmarad, a subscription_time nem rövidül. Ha a megújulás már ki van
 * kapcsolva, a jelenlegi állapotot adja vissza. A purchase tokent nem adja ki.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('play_cancel');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/play_billing.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();
$result = play_subscription_response((int) $_SESSION['sess_member_id'], true);
json_response($result['body'], $result['status']);
