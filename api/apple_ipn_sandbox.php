<?php
/**
 * POST /apple_ipn_sandbox
 * Az App Store sandbox szerverértesítése. Ugyanaz a feldolgozás, mint az
 * éles /apple_ipn, a környezet sandbox. Üres titoknál minden hívás 401.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('apple_ipn_sandbox');
require_once __DIR__ . '/../lib/apple_billing.php';

$method = isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : '';
if ($method !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}
if (apple_secret() === '') {
    json_response(array('success' => false, 'error' => 'Érvénytelen titok'), 401);
}

$raw = file_get_contents('php://input');
$json = json_decode(is_string($raw) ? $raw : '', true);
if (!is_array($json)) {
    $json = $_POST !== array() ? $_POST : null;
}
if (!is_array($json)) {
    json_response(array('success' => false, 'error' => 'Hibás üzenet'), 400);
}

$result = apple_ipn_accept($json, 'sandbox');
json_response($result['body'], $result['status']);
