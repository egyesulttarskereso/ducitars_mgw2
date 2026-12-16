<?php
/**
 * POST /diploma_mode
 *
 * A belépett tag diplomás módba lép, vagy kilép belőle. A tag a sessionből
 * jön. A törzs diploma_mode mezője yes vagy no.
 * yes csak akkor íródik, ha a members_datas.pay_diploma_mode yes.
 * no mindig íródik. A session md_diploma_mode mezője követi az új értéket.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { diploma_mode: "yes" | "no" }
 * 200: { success, diploma_mode, pay_diploma_mode }
 * A két mező bool. diploma_mode a mostani állás, pay_diploma_mode a jog.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('diploma_mode');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/diploma_mode.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

require_user_auth();

diploma_mode_save((int) $_SESSION['sess_member_id'], request_field('diploma_mode'));
