<?php
/**
 * POST /reg_photo_crop
 *
 * Ugyanazt csinálja, mint a /reg_photo_upload, egy eltéréssel: a 650×867
 * minimumot nem kéri újra, mert az az eredeti feltöltésre vonatkozik.
 * A varázsló jelenleg a kivágott képet a /reg_photo_upload végpontra küldi;
 * ez a végpont ugyanazt a temp fájlkészletet állítja elő, ha külön hívják.
 *
 * Same work as /reg_photo_upload, except the 650×867 minimum is not applied
 * again: that limit belongs to the original upload. The wizard currently
 * posts the cropped image to /reg_photo_upload. This endpoint produces the
 * same temp file set when called on its own.
 *
 * Fejlécek / Headers: X-API-KEY, X-USER-AUTH (regisztrációs session, belépés nélkül)
 * Registration session, no logged-in member.
 * Body: multipart, mező / field fileName
 *
 * Formátum, temp nevek, bélyegképek és a photo_id jelentése megegyezik
 * a /reg_photo_upload leírásával. Ismételt híváskor a korábbi kivágás
 * temp fájljai törlődnek, az eredeti feltöltés (photo_original) megmarad.
 * Format, temp names, thumbs and the meaning of photo_id match
 * /reg_photo_upload. A repeat call deletes the previous crop temp files
 * and keeps the original upload (photo_original).
 *
 * 200: { success: true, photo_id } — a photo_id temp URL, nem insert_id.
 * photo_id is a temp URL, not an insert_id.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('reg_photo_crop');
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

    // Nincs 650×867 minimum. A képpontplafon és a formátumszabály igen.
    // No 650×867 minimum. The pixel cap and the format rules still apply.
    $problem = reg_photo_source_error($tmp, false);
    if ($problem !== null) {
        json_response(array('success' => false, 'error' => $problem), 400);
    }
    $info = @getimagesize($tmp);
    $type = is_array($info) ? (int) $info[2] : 0;

    $dir = PHOTO_REG_TEMP_DIR;
    if ($dir === '') {
        app_log('reg_photo_crop', 'PHOTO_REG_TEMP_DIR üres');
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $sid = session_id();
    if (preg_match('/^[A-Za-z0-9,-]+$/', $sid) !== 1) {
        app_log('reg_photo_crop', 'váratlan session id');
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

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
        app_log('reg_photo_crop', $detail);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $thumbs = reg_photo_write_final_thumbs($dir, $stem, $dest);
    if ($thumbs === null) {
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    // Új kivágás előtt a régi _final és bélyegképek törlődnek. Az eredeti fájl neve megmarad.
    // Before a new crop, the old _final file and thumbs are deleted. The original filename is kept.
    $original = isset($_SESSION['reg2019']['photo_original']) ? basename((string) $_SESSION['reg2019']['photo_original']) : '';
    $previous = isset($_SESSION['reg2019']['photo']) ? basename((string) $_SESSION['reg2019']['photo']) : '';
    if ($original === '' && $previous !== '' && reg_photo_temp_name_ok($previous)) {
        $_SESSION['reg2019']['photo_original'] = $previous;
        $original = $previous;
    }
    if ($previous !== '' && $previous !== $filename && $previous !== $original) {
        @unlink(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $previous);
    }
    foreach (array('120', '250', '400') as $width) {
        $old = isset($_SESSION['reg2019']['photo_thumb' . $width]) ? basename((string) $_SESSION['reg2019']['photo_thumb' . $width]) : '';
        if ($old !== '' && $old !== $thumbs[$width]) {
            @unlink(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $old);
        }
    }

    $_SESSION['reg2019']['photo'] = $filename;
    $_SESSION['reg2019']['photo_thumb120'] = $thumbs['120'];
    $_SESSION['reg2019']['photo_thumb250'] = $thumbs['250'];
    $_SESSION['reg2019']['photo_thumb400'] = $thumbs['400'];
    json_response(array('success' => true, 'photo_id' => reg_photo_temp_url($filename)));
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('reg_photo_crop', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}
