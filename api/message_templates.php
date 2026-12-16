<?php
/**
 * POST /message_templates
 *
 * A bejelentkezett tag levélsablonjai, id szerint csökkenő sorrendben.
 * A subject nem megy ki. Az is_ai yes értéke igaz.
 * A user_id a sessionből jön, a kliens nem adja meg.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * 200: { success, results[] }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('message_templates');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/message_templates.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

$memberId = (int) $_SESSION['sess_member_id'];
json_response(message_templates_for_member($memberId));
