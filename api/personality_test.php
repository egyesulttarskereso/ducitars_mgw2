<?php
/**
 * POST /personality_test
 *
 * A bejelentkezett tag ps_test sora. completed igaz, ha t1–t4
 * mind érvényes betű. A type a négy betű. Az answers a mentett
 * a/b válaszok, kulcs "1"–"70".
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: {}
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('personality_test');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/personality_test.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();
personality_test_body();
personality_test_deliver((int) $_SESSION['sess_member_id']);
