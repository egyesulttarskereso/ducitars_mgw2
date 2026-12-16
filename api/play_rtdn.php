<?php
/**
 * POST /play_rtdn
 * A Play Console Real-time developer notifications Pub/Sub push fogadója.
 * Nincs X-API-KEY: a hívó a Google. A titok a ?token= vagy a JSON token
 * mező, a PLAY_RTDN_TOKEN.env értéke. Üres titoknál minden hívás 401.
 *
 * A testNotification 200. Az új vásárlás és a megújítás a csomag napjait
 * a tag meglévő subscription_time-jához adja. A visszavonás és a
 * visszatérítés ugyanennyit von le. A hiba a logs/play naplóba kerül.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('play_rtdn');
require_once __DIR__ . '/../lib/play_billing.php';

$method = isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : '';
if ($method !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$raw = file_get_contents('php://input');
$json = json_decode(is_string($raw) ? $raw : '', true);
if (!is_array($json)) {
    $json = $_POST !== array() ? $_POST : null;
}

if (!play_rtdn_token_ok(is_array($json) ? $json : null)) {
    json_response(array('success' => false, 'error' => 'Érvénytelen token'), 401);
}
if (!is_array($json)) {
    json_response(array('success' => false, 'error' => 'Hibás üzenet'), 400);
}

$result = play_rtdn_accept($json);
json_response($result['body'], $result['status']);
