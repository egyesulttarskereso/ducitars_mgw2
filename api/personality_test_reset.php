<?php
/**
 * POST /personality_test_reset
 *
 * Törli a tag ps_test sorát, a legacy subpage=-1 szerint.
 * A session ps mezője üres lesz.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: {}
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('personality_test_reset');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/personality_test.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();
personality_test_body();
personality_test_reset((int) $_SESSION['sess_member_id']);
