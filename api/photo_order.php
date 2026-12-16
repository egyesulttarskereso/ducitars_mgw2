<?php
/**
 * POST /photo_order
 *
 * A saját összes fotó azonosítója az új megjelenési sorrendben.
 * Az első a profilkép, az kapja a legnagyobb order_id-t. Hiányzó,
 * idegen vagy ismétlődő id: 400. Írás a masteren, LOCK TABLES alatt.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { photo_ids }
 * 200: { success }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('photo_order');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/photo_album.php';

try {
    require_api_key();

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    require_user_auth();
    photo_album_reorder(photo_album_member(), photo_album_json_body());
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('photo_order', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}
