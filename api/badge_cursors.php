<?php
/**
 * POST /badge_cursors
 *
 * A kliens két határa. Csak a kapott mező íródik.
 * previous_login_at: az előző valódi belépés ideje, nem a mostani.
 * kapcsolataim_seen_at: a Kapcsolataim oldal megnyitása.
 * A login_refresh ezt a végpontot nem hívja.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { previous_login_at?, kapcsolataim_seen_at? } ISO-8601
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('badge_cursors');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/badge_counts.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

$memberId = (int) $_SESSION['sess_member_id'];
$wrote = false;

foreach (array('previous_login_at', 'kapcsolataim_seen_at') as $column) {
    $raw = request_field($column);
    if ($raw === '') {
        continue;
    }
    $mysqlDt = badge_parse_time($raw);
    if ($mysqlDt === null) {
        json_response(array('success' => false, 'error' => 'Érvénytelen időbélyeg'), 400);
    }
    badge_cursor_set($memberId, $column, $mysqlDt);
    $wrote = true;
}

if (!$wrote) {
    json_response(array('success' => false, 'error' => 'Nincs mit menteni'), 400);
}

json_response(array('success' => true));
