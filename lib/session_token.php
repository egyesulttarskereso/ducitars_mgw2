<?php
/**
 * X-USER-AUTH token: encrypts/decrypts a PHP session_id() so that
 * $_SESSION-reliant code (pl. api/login.php) keeps working unchanged
 * across API requests. Full background/decision rationale: see AUTH.md.
 *
 * Replaces the old MySQL AES_ENCRYPT()/AES_PASSWD approach:
 * - AES-256-GCM (random 12-byte IV/nonce per token, beépített 16 byte
 *   authentication tag) — natívan hitelesített titkosítás, nincs szükség
 *   külön HMAC-lépésre (encrypt-then-MAC helyett natív AEAD).
 * - Done natively in PHP — no extra DB round-trip just for crypto.
 *
 * Target: PHP 8.5 (lásd .cursor/rules/php-environment.mdc). Korábban
 * (PHP 5.6 cél alatt) AES-256-CBC + különálló HMAC-SHA256-ot használtunk,
 * mert a GCM AEAD `$tag` paramétere csak PHP 7.1+-tól elérhető — ez a
 * korlátozás megszűnt, ezért GCM-re egyszerűsítve (2026-09-21).
 */

require_once __DIR__ . '/vip_status.php';
require_once __DIR__ . '/member_session.php';

/**
 * Encrypts a PHP session_id() into an opaque hex token to send back to the
 * client as the X-USER-AUTH value.
 */
function session_token_encode(string $sessionId): string
{
    $iv = random_bytes(12); // GCM-hez ajánlott IV/nonce hossz
    $tag = '';
    $cipher = openssl_encrypt($sessionId, 'aes-256-gcm', SESSION_ENC_KEY, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    return bin2hex($iv . $tag . $cipher);
}

/**
 * Decrypts a X-USER-AUTH token back into the original session_id().
 * Returns false if the token is malformed or the auth tag doesn't match
 * (sérült/hamisított token).
 */
function session_token_decode(string $token): string|false
{
    $raw = @hex2bin($token);
    if ($raw === false || strlen($raw) <= 28) { // 12 (iv) + 16 (tag) minimum
        return false;
    }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);

    $sessionId = openssl_decrypt($cipher, 'aes-256-gcm', SESSION_ENC_KEY, OPENSSL_RAW_DATA, $iv, $tag);
    if ($sessionId === false) {
        return false;
    }
    return $sessionId;
}

/**
 * Resumes the PHP session identified by the X-USER-AUTH header.
 * Sends a 401 JSON response and exits if the token is missing/invalid or
 * the resumed session has no logged-in user. On success, $_SESSION is
 * populated exactly as it was at login time.
 *
 * A bejelentkezett állapot kulcsa $_SESSION['sess_member_id'] — ez a régi
 * (legacy) $_SESSION-konvenció, amit a login.php is ezért használ (nem egy
 * kitalált 'user_id' mező), hogy a jövőben átemelt, $_SESSION-re támaszkodó
 * legacy kód változatlanul tovább működjön. Lásd AUTH.md.
 */
/**
 * Megpróbálja folytatni a belépett sessiont. Hamis, ha nincs érvényes
 * X-USER-AUTH vagy nincs sess_member_id. Nem küld választ.
 */
function resume_user_session(): bool
{
    $token = isset($_SERVER['HTTP_X_USER_AUTH']) ? (string) $_SERVER['HTTP_X_USER_AUTH'] : '';
    $sessionId = $token !== '' ? session_token_decode($token) : false;
    if ($sessionId === false || $sessionId === '') {
        return false;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    session_id($sessionId);
    if (!session_start()) {
        return false;
    }
    return isset($_SESSION['sess_member_id']);
}

function require_user_auth(): void
{
    $token = isset($_SERVER['HTTP_X_USER_AUTH']) ? $_SERVER['HTTP_X_USER_AUTH'] : '';
    $sessionId = $token !== '' ? session_token_decode($token) : false;

    if ($sessionId === false) {
        json_response(array('success' => false, 'error' => 'Érvénytelen vagy hiányzó token'), 401);
    }

    session_id($sessionId);
    session_start();

    if (!isset($_SESSION['sess_member_id'])) {
        json_response(array('success' => false, 'error' => 'A munkamenet lejárt'), 401);
    }
    vip_status_apply_session(vip_status_now());
    $memberId = (int) $_SESSION['sess_member_id'];
    try {
        member_touch_last_login($memberId);
    } catch (Throwable $e) {
        app_log('login', 'last_login touch member=' . $memberId);
    }
    if (function_exists('ga4_client_remember')) {
        try {
            ga4_client_remember($memberId);
        } catch (Throwable $e) {
            app_log('ga4', 'client remember failed');
        }
    }
}

/**
 * Regisztrációs session folytatása. Az X-USER-AUTH tokent dekódolja és
 * elindítja a PHP sessiont, de NEM követel bejelentkezett tagot
 * (sess_member_id). A sessiont a fő regisztrációs végpont indítja;
 * ez csak folytatja. Hibás vagy hiányzó token: 401 JSON.
 */
function require_reg_session(): void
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
}

/**
 * Regisztrációs session: érvényes X-USER-AUTH esetén folytatja, különben
 * újat indít. A kliensnek visszaadandó tokent adja vissza.
 */
function open_reg_session(): string
{
    $token = isset($_SERVER['HTTP_X_USER_AUTH']) ? (string) $_SERVER['HTTP_X_USER_AUTH'] : '';
    $sessionId = $token !== '' ? session_token_decode($token) : false;

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    if ($sessionId === false || $sessionId === '') {
        session_start();
    } else {
        session_id($sessionId);
        if (!session_start()) {
            session_write_close();
            session_id(bin2hex(random_bytes(16)));
            session_start();
        }
    }

    $sid = session_id();
    if ($sid === '' || $sid === false) {
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    return session_token_encode($sid);
}
