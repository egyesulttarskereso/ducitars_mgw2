<?php
/**
 * POST /pair_quiz_submit
 *
 * Öt válasz beküldése. Már kitöltött pár: 409. A limit túllépése 429,
 * a jelszó nem változik.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { member_id, answers: [{ question_id, choice }] }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('pair_quiz_submit');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/pair_quiz.php';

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

$parsed = pair_quiz_parse_submit($json);
if (isset($parsed['error'])) {
    json_response(array('success' => false, 'error' => $parsed['error']), (int) $parsed['status']);
}

pair_quiz_submit((int) $_SESSION['sess_member_id'], $parsed);
