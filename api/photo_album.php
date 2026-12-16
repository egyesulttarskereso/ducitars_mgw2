<?php
/**
 * POST /photo_album
 *
 * A bejelentkezett tag saját albuma, 12 fotó oldalanként, order_id szerint
 * csökkenő. Az első a profilkép. A pending kép a tulajdonosnak látszik.
 * A leírás nem megy ki. Olvasás a slave-ről.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { offset? }
 * 200: { success, total, photos }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('photo_album');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/photo_album.php';

try {
    require_api_key();

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    require_user_auth();
    photo_album_list(photo_album_member(), photo_album_json_body());
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('photo_album', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}
