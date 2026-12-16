<?php
/**
 * POST /photo_visibility
 *
 * A saját fotó public vagy private állapota. A vip boolt a kliens adja,
 * a subscription_time nem számít. vip false: 403, a sor nem változik.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { photo_id, visible, vip }
 * 200: { success, visible }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('photo_visibility');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/photo_album.php';

try {
    require_api_key();

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    require_user_auth();
    photo_album_visibility(photo_album_member(), photo_album_json_body());
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('photo_visibility', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}
