<?php
/**
 * POST /password_reset_confirm (handler: api/password_reset_confirm.php)
 * Headers: X-API-KEY (required)
 * Body: { token, password, password_confirm }
 *
 * A token a levél /elfelejtett_jelszo/{token} értéke: a tárolt email
 * HEX(AES_ENCRYPT) alakja, nem a jelszó és nem a nyers cím. A keresés
 * ugyanezt számolja újra a members.email oszlopon. Státusz: active,
 * hibernated, registered. Hibernáltnál a members_datas_hibernated,
 * különben a members_datas password_enc mezője kapja az új
 * HEX(AES_ENCRYPT) jelszót. A jelszó nem kerül a naplóba.
 *
 * English summary. POST /password_reset_confirm needs X-API-KEY and
 * { token, password, password_confirm }. The token is HEX(AES_ENCRYPT)
 * of the stored email. Status must be active, hibernated, or registered.
 * Hibernated rows update members_datas_hibernated; the others update
 * members_datas.password_enc. The password is not logged.
 *
 * 200: { success: true, message }
 * 400: a két jelszó, a minta, vagy a token
 * 401: API kulcs
 * 405: nem POST
 * 429: túl sok kérés
 * 500: adatbázis
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('password_reset_confirm');
require_once __DIR__ . '/../lib/password_reset.php';

try {
    require_api_key();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    $token = strtoupper(request_field('token'));
    $passwordError = password_reset_password_error(request_field('password'), request_field('password_confirm'));
    if ($passwordError !== null) {
        json_response(array('success' => false, 'error' => $passwordError), 400);
    }
    if (!password_reset_token_ok($token)) {
        json_response(array('success' => false, 'error' => 'Sajnos ez az email cím nem található.'), 400);
    }

    $clientIp = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
    if (!rate_limit_check('password_reset_confirm:' . $clientIp, 10, 900)) {
        app_log('password_reset_confirm', 'ratelimit block: ' . $clientIp);
        json_response(array('success' => false, 'error' => 'Hiba: túl sok sikertelen próbálkozás.'), 429);
    }

    if (AES_PASSWD === '') {
        app_log('password_reset_confirm', 'empty AES_PASSWD');
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $member = password_reset_confirm_member($token);
    if ($member === null) {
        json_response(array('success' => false, 'error' => 'Sajnos ez az email cím nem található.'), 400);
    }

    $sql = password_reset_update_sql($member['status']);
    if ($sql === null) {
        app_log('password_reset_confirm', 'bad status member=' . $member['id']);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $passwordHex = legacy_aes_encrypt_hex(request_field('password'));
    if ($passwordHex === null || $passwordHex === '') {
        app_log('password_reset_confirm', 'encrypt empty member=' . $member['id']);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('password_reset_confirm', 'update prepare errno=' . db()->errno . ' member=' . $member['id']);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $memberId = $member['id'];
    $stmt->bind_param('si', $passwordHex, $memberId);
    if (!$stmt->execute()) {
        app_log('password_reset_confirm', 'update execute errno=' . $stmt->errno . ' member=' . $memberId);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->close();

    json_response(array(
        'success' => true,
        'message' => 'Sikeres jelszóváltoztatás. Most már beléphetsz az új jelszavaddal.',
    ));
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('password_reset_confirm', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * A tokenhez tartozó tag. A HEX(AES_ENCRYPT) az egész táblát nézi, ezért slave.
 *
 * @return array{id: int, status: string}|null
 */
function password_reset_confirm_member(string $token): ?array
{
    $stmt = db(true)->prepare(password_reset_member_sql());
    if ($stmt === false) {
        app_log('password_reset_confirm', 'prepare fail errno=' . db(true)->errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $key = AES_PASSWD;
    $stmt->bind_param('ss', $key, $token);
    if (!$stmt->execute()) {
        app_log('password_reset_confirm', 'execute fail errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        app_log('password_reset_confirm', 'result fail errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $found = $result->fetch_assoc();
    $stmt->close();
    if (!is_array($found)) {
        return null;
    }
    $id = isset($found['id']) ? (int) $found['id'] : 0;
    $status = isset($found['status']) && is_string($found['status']) ? $found['status'] : '';
    if ($id < 1 || $status === '') {
        return null;
    }
    return array('id' => $id, 'status' => $status);
}
