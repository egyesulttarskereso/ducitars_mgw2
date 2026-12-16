<?php
/**
 * POST /reg_photo_upload
 *
 * A varázsló ide küldi a kivágott képet. A felhasználó még nincs belépve:
 * az X-USER-AUTH a regisztrációs session tokenje (require_reg_session),
 * nem egy tag sess_member_id-ja. Ugyanez a session kell a 8. lépéshez,
 * mert a reg_handler innen olvassa a fájlneveket.
 *
 * The wizard posts the cropped image here. The user is not logged in:
 * X-USER-AUTH is the registration session token (require_reg_session),
 * not a member sess_member_id. The same session is required at step 8,
 * because reg_handler reads the filenames from it.
 *
 * Fejlécek / Headers: X-API-KEY, X-USER-AUTH
 * Body: multipart, mező / field fileName
 *
 * Elfogadott állókép / Accepted still images: JPEG, PNG, BMP, statikus GIF.
 * WebP és AVIF csak akkor, ha a GD dekódolja; különben konkrét hibaüzenet.
 * Animált GIF, APNG, animált WebP és AVIF elutasított. A félbeszakadt,
 * a saját tárolója szerint csonka fájl is elutasított. Az átlátszó PNG/GIF
 * fehér háttérre kerül, a kimenet mindig JPEG.
 * WebP and AVIF are accepted only when GD can decode them; otherwise a
 * specific error is returned. Animated GIF, APNG, animated WebP and AVIF
 * are rejected. A file cut off before its container ends is rejected too.
 * Transparent PNG/GIF is flattened onto white. Output is JPEG.
 *
 * Méret / Size: legalább 650×867, legfeljebb 40×1024×1024 képpont.
 * At least 650×867, at most 40×1024×1024 pixels.
 *
 * Temp fájlok a PHOTO_REG_TEMP_DIR-ben. Előtag: session id + md5(microtime()).
 *   {előtag}_final.jpg           kivágott kép, legfeljebb 1300 px széles, nincs nagyítás
 *   {előtag}_final_thumb120.jpg  a 90×120-as keretbe fér (a 120 a magasság)
 *   {előtag}_final_thumb250.jpg  fix 250 px széles, arányos magasság
 *   {előtag}_final_thumb400.jpg  fix 400 px széles, arányos magasság
 * Bélyegkép JPEG minősége 95. A keretnél kisebb bélyegkép fel van nagyítva;
 * a _final.jpg nincs.
 * Temp files live in PHOTO_REG_TEMP_DIR. Prefix: session id + md5(microtime()).
 * The cropped file is at most 1300 px wide and is never upscaled.
 * _thumb120 fits inside 90×120 (the 120 in the name is the height).
 * The 250 and 400 thumbs have a fixed width. JPEG quality is 95.
 * A thumb smaller than its target is upscaled; _final.jpg is not.
 *
 * Session kulcsok / Session keys: photo, photo_thumb120, photo_thumb250, photo_thumb400.
 * A photo_id a publikus temp URL (SITE_URL/photos/reg_temp/...), nem a
 * photos tábla insert_id-ja. Az csak a reg_handler 8. lépésében születik.
 * photo_id is the public temp URL, not the photos-table insert_id.
 * That id is created only in reg_handler step 8.
 *
 * 200: { success: true, photo_id }
 * Hibaüzenet csak valódi hiba esetén megy vissza.
 * An error is returned only when the upload actually fails.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('reg_photo_upload');
require_once __DIR__ . '/../lib/session_token.php';

try {
    require_api_key();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    require_reg_session();
    if (!isset($_SESSION['reg2019']) || !is_array($_SESSION['reg2019'])) {
        $_SESSION['reg2019'] = array();
    }
    $_SESSION['reg2019']['sid'] = session_id();

    $upload = isset($_FILES['fileName']) && is_array($_FILES['fileName']) ? $_FILES['fileName'] : null;
    $error = is_array($upload) && isset($upload['error']) ? (int) $upload['error'] : UPLOAD_ERR_NO_FILE;
    if ($upload === null || $error === UPLOAD_ERR_NO_FILE) {
        json_response(array('success' => false, 'error' => 'Nincs feltöltött fotó'), 400);
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        json_response(array('success' => false, 'error' => 'A fotó túl nagy'), 400);
    }
    if ($error !== UPLOAD_ERR_OK) {
        json_response(array('success' => false, 'error' => 'A fotó feltöltése nem sikerült'), 400);
    }

    $tmp = isset($upload['tmp_name']) ? (string) $upload['tmp_name'] : '';
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        json_response(array('success' => false, 'error' => 'A fotó feltöltése nem sikerült'), 400);
    }

    // A 650×867 minimum itt érvényes. JPEG marad, minden más JPEG-re konvertálódik.
    // The 650×867 minimum applies here. JPEG is kept; every other type is converted to JPEG.
    $problem = reg_photo_source_error($tmp, true);
    if ($problem !== null) {
        json_response(array('success' => false, 'error' => $problem), 400);
    }
    $info = @getimagesize($tmp);
    $type = is_array($info) ? (int) $info[2] : 0;

    $dir = PHOTO_REG_TEMP_DIR;
    if ($dir === '') {
        app_log('reg_photo_upload', 'PHOTO_REG_TEMP_DIR üres');
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $sid = session_id();
    if (preg_match('/^[A-Za-z0-9,-]+$/', $sid) !== 1) {
        app_log('reg_photo_upload', 'váratlan session id');
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    // Példa: {session}_{md5}_final.jpg és _final_thumb120/250/400.jpg
    // Example: {session}_{md5}_final.jpg plus the three _final_thumb files.
    $stem = reg_photo_temp_prefix($sid) . '_final';
    $filename = $stem . '.jpg';
    $dest = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $filename;
    $stored = $type === IMAGETYPE_JPEG
        ? @move_uploaded_file($tmp, $dest)
        : reg_photo_convert_to_jpeg($tmp, $dest, $type);
    if (!$stored) {
        $last = error_get_last();
        $detail = 'írás sikertelen';
        if (is_array($last) && isset($last['message']) && $last['message'] !== '') {
            $detail .= ': ' . $last['message'];
        }
        app_log('reg_photo_upload', $detail);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $thumbs = reg_photo_write_final_thumbs($dir, $stem, $dest);
    if ($thumbs === null) {
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $_SESSION['reg2019']['photo'] = $filename;
    $_SESSION['reg2019']['photo_thumb120'] = $thumbs['120'];
    $_SESSION['reg2019']['photo_thumb250'] = $thumbs['250'];
    $_SESSION['reg2019']['photo_thumb400'] = $thumbs['400'];
    json_response(array('success' => true, 'photo_id' => reg_photo_temp_url($filename)));
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('reg_photo_upload', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}
