<?php
/**
 * POST /personality_test_submit
 *
 * Hetven válasz, a vagy b. Döntetlen dimenziónál a ties betűje
 * (EI E/I, SN S/N, TF T/F, JP J/P). Hiányzó döntésnél needs_tie,
 * a tábla nem változik. Kész típusnál INSERT vagy UPDATE:
 * kerd_1–kerd_70, t1–t4, tipus, testdate. A session ps mezője
 * a négy betű.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { answers, ties? }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('personality_test_submit');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/personality_test.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

$parsed = personality_test_parse_submit(personality_test_body());
if (isset($parsed['error'])) {
    json_response(array('success' => false, 'error' => $parsed['error']), (int) $parsed['status']);
}

personality_test_submit((int) $_SESSION['sess_member_id'], $parsed);
