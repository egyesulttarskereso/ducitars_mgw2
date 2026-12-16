<?php
/**
 * POST /photo_delete
 *
 * A saját fotó sora, a moderátor- és ajánlatsor, és a négy fájl.
 * A photo_num csökken. Ha nem marad jóváhagyott kép, a has_photo no
 * lesz, és a photo_users is csökken.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { photo_id }
 * 200: { success }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('photo_delete');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/photo_album.php';

try {
    require_api_key();

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    require_user_auth();
    photo_album_delete(photo_album_member(), photo_album_json_body());
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('photo_delete', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}
