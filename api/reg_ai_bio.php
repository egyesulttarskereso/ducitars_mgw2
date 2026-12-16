<?php
/**
 * POST /reg_ai_bio
 *
 * Három bemutatkozó stílus egy Gemini-hívással, a regisztrációs session
 * 1–7. lépésének tényei alapján. A kulcs a szerver .env-jében van.
 * Három sikeres generálás után exhausted, Gemini nélkül.
 *
 * Three about-me styles in one Gemini call, from registration steps 1–7.
 * The key stays in the server .env. After three successes the response is
 * exhausted and Gemini is not called.
 *
 * Fejlécek / Headers: X-API-KEY, X-USER-AUTH (regisztrációs session, nem tag).
 * Body: {} 
 * 200: { success, suggestions: [{ title, body }] }
 * 200: { success, exhausted: true }
 * 401: hiányzó vagy érvénytelen session
 * 500: mindkét modell hibázott, vagy a kulcs/modell nincs beállítva
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('reg_ai_bio');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/reg_ai_bio.php';

try {
    require_api_key();

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    reg_ai_resume_session();

    $used = isset($_SESSION['reg_ai_bio_ok']) ? (int) $_SESSION['reg_ai_bio_ok'] : 0;
    if ($used >= REG_AI_BIO_LIMIT) {
        json_response(array('success' => true, 'exhausted' => true));
    }

    $reg = $_SESSION['reg2019'];
    $step3 = reg_ai_step($reg, 3);
    $cityName = reg_ai_lookup_city_name((string) ($step3['city'] ?? ''));
    $facts = reg_ai_bio_facts($reg, $cityName);
    if (!isset($facts['Keresztnév'])) {
        json_response(array('success' => false, 'error' => 'A regisztráció adatai hiányoznak'), 400);
    }

    $prompt = reg_ai_bio_prompt($facts);
    $parsed = reg_ai_generate($prompt, GEMINI_HELPER_MODEL, 'reg_ai_bio');
    if ($parsed === null && GEMINI_HELPER_MODEL_FALLBACK !== '' && GEMINI_HELPER_MODEL_FALLBACK !== GEMINI_HELPER_MODEL) {
        $parsed = reg_ai_generate($prompt, GEMINI_HELPER_MODEL_FALLBACK, 'reg_ai_bio');
    }
    if ($parsed === null) {
        json_response(array(
            'success' => false,
            'error' => 'Az AI segítő most nem elérhető. Próbáld újra, vagy írd meg a szöveget magad.',
        ), 500);
    }

    $_SESSION['reg_ai_bio_ok'] = $used + 1;
    json_response(array(
        'success' => true,
        'suggestions' => reg_ai_suggestion_payload($parsed),
    ));
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    reg_ai_log_throwable('reg_ai_bio', 'uncaught', $e);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * Meglévő regisztrációs session. Érvénytelen tokennél nem indul új.
 * Resumes a registration session. An invalid token does not start a new one.
 */
function reg_ai_resume_session(): void
{
    $token = isset($_SERVER['HTTP_X_USER_AUTH']) ? (string) $_SERVER['HTTP_X_USER_AUTH'] : '';
    $sessionId = $token !== '' ? session_token_decode($token) : false;
    if ($sessionId === false || $sessionId === '') {
        json_response(array('success' => false, 'error' => 'Érvénytelen vagy hiányzó token'), 401);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    session_id($sessionId);
    if (!session_start()) {
        json_response(array('success' => false, 'error' => 'Érvénytelen vagy hiányzó token'), 401);
    }
    if (!isset($_SESSION['reg2019']) || !is_array($_SESSION['reg2019'])) {
        json_response(array('success' => false, 'error' => 'A regisztráció adatai hiányoznak'), 400);
    }
}

function reg_ai_lookup_city_name(string $cityId): ?string
{
    if (preg_match('/^[1-9][0-9]*$/', $cityId) !== 1) {
        return null;
    }
    $id = (int) $cityId;
    try {
        $stmt = db(true)->prepare('SELECT nev FROM city WHERE id = ? LIMIT 1');
    } catch (Throwable $e) {
        app_log('reg_ai_bio', 'city lookup: ' . $e->getMessage());
        return null;
    }
    if ($stmt === false) {
        app_log('reg_ai_bio', 'city lookup prepare failed');
        return null;
    }
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        app_log('reg_ai_bio', 'city lookup execute errno=' . $errno);
        return null;
    }
    $name = '';
    $stmt->bind_result($name);
    $found = $stmt->fetch();
    $stmt->close();
    if (!$found || $name === '') {
        return null;
    }
    return from_db_charset($name);
}

