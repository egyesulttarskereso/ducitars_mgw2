<?php
/**
 * POST /photo_upload
 *
 * Kivágott kép, ugyanazzal a méret- és formátumszabállyal, mint a
 * /reg_photo_upload. A nagy kép legfeljebb 1300 px széles. A _thumb120
 * a 90×120-as keretbe fér, a 250 és a 400 px széles. Új sor a photos
 * shardban, és a kép a photo_moderator sorba kerül. A has_photo mező
 * nem változik.
 *
 * Ha már van fotó, a set_as_profile kötelező: 1 az elejére teszi
 * (ez lesz a profilkép), 0 a második helyre. Üres albumnál a mező
 * kihagyható, a kép profilkép lesz.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: multipart, fileName, set_as_profile?
 * 200: { success, photo_id, profile, pending, visible, thumb120, thumb250, thumb400, url }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('photo_upload');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/photo_album.php';

try {
    require_api_key();

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    require_user_auth();
    photo_album_upload(photo_album_member());
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('photo_upload', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}
