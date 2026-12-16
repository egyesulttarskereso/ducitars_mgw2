<?php
/**
 * POST /apple_status
 *
 * A belépett tag előfizetésének lejárata és fajtája, plusz a nála tárolt
 * utolsó App Store vásárlás. Ha van tárolt tranzakció, és a sor egy
 * percnél régebbi, lekéri az Apple-től a megújulást. A lemondás a táblába
 * kerül, a már jóváírt nap megmarad. A tranzakcióazonosító nem megy ki.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('apple_status');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/apple_billing.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();
$account = '';
if (isset($_SESSION['sess_member_all_data']['md_appAccountToken'])) {
    $account = (string) $_SESSION['sess_member_all_data']['md_appAccountToken'];
}
$result = apple_subscription_response((int) $_SESSION['sess_member_id'], $account);
json_response($result['body'], $result['status']);
