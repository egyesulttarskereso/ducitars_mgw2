<?php
/**
 * POST /badge_push_mail
 *
 * A www.ducitars.hu hívja levél beszúrása után. X-API-KEY kell, X-USER-AUTH nem.
 * Body: { member_id, partner_id? }. A member_id a címzett.
 * partner_id nélkül a navigáció /uzeneteim. partner_id-val /uzeneteim/{partner_id},
 * a partner_id a küldő. Mindkettő látható értesítés.
 * Siker akkor is, ha nincs token vagy az FCM hibázik.
 *
 * Fejlécek: X-API-KEY
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('badge_push_mail');
require_once __DIR__ . '/../lib/badge_push.php';

ignore_user_abort(true);

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$ids = badge_thread_ids_from_body(false);
if ($ids['partner_id'] === 0) {
    badge_push_member($ids['member_id'], '/uzeneteim');
} else {
    badge_push_thread(
        $ids['member_id'],
        $ids['partner_id'],
        true,
        'Új üzeneted érkezett',
        'Nyisd meg az üzeneteidet.'
    );
}

json_response(array('success' => true));
