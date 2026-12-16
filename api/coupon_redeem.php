<?php
/**
 * POST /coupon_redeem
 *
 * A welcome vip_coupons listájából egy még fel nem használt kupon.
 * A napok az active tag members_datas.subscription_time mezőjére kerülnek.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { id }
 * 200: { success, id, days, subscription_time, vip }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('coupon_redeem');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/coupon_redeem.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

$raw = file_get_contents('php://input');
if (!is_string($raw) || $raw === '') {
    $json = array();
} else {
    $json = json_decode($raw, true);
    if (!is_array($json)) {
        json_response(array('success' => false, 'error' => 'bad_request'), 400);
    }
}

$parsed = coupon_parse($json);
if (isset($parsed['error'])) {
    json_response(array('success' => false, 'error' => $parsed['error']), (int) $parsed['status']);
}

coupon_deliver((int) $_SESSION['sess_member_id'], $parsed);
