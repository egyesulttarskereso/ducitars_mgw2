<?php
/**
 * POST /apple_purchase
 *
 * A belépett tag elküldi a StoreKit transactionId-t. A szerver az App Store
 * Server API-n kéri le az előfizetést, a .p8 kulccsal. Előbb az éles címet
 * hívja, 4040010-nál a sandboxot. A signedTransactionInfo aláírását az
 * Apple Root CA-G3 lánc ellenőrzi. A shared secret nem kell.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Törzs: transaction_id
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('apple_purchase');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/apple_billing.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

$raw = file_get_contents('php://input');
$json = json_decode(is_string($raw) ? $raw : '', true);
if (!is_array($json)) {
    $json = $_POST !== array() ? $_POST : null;
}
$transactionId = is_array($json) && isset($json['transaction_id']) ? (string) $json['transaction_id'] : '';
if (!apple_id_ok($transactionId)) {
    json_response(array('success' => false, 'error' => 'Hibás üzenet'), 400);
}

$account = '';
if (isset($_SESSION['sess_member_all_data']['md_appAccountToken'])) {
    $account = (string) $_SESSION['sess_member_all_data']['md_appAccountToken'];
}
$result = apple_purchase_accept($transactionId, $account, (int) $_SESSION['sess_member_id']);
json_response($result['body'], $result['status']);
