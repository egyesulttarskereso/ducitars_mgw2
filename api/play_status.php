<?php
/**
 * POST /play_status
 *
 * A belépett tag előfizetésének lejárata és fajtája, plusz a Play-előfizetés
 * állapota. A lejárat a subscription_time. A Play állapot a Google-től jön:
 * a canceled azt jelenti, hogy a megújulás le van mondva, a jog a lejáratig él.
 * A purchase tokent nem adja ki.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('play_status');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/play_billing.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();
$result = play_subscription_response((int) $_SESSION['sess_member_id'], false);
json_response($result['body'], $result['status']);
