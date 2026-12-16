<?php
/**
 * POST /password_reset (handler: api/password_reset.php)
 * Headers: X-API-KEY (required)
 * Body: { email }
 *
 * Az email a legacy kódolásban érkezik (ISO-8859-2, ahogy a members.email
 * tárolva van). A végpont nem futtat UTF-8 konverziót a címen.
 * A $mode űrlapágak nincsenek benne. Törölt tag kimarad. Először a
 * members_datas, utána a members_datas_hibernated. A levél linkje
 * SITE_URL/elfelejtett_jelszo/{HEX(AES_ENCRYPT(email))}. A hex a tárolt
 * email, nem a jelszó. A rejected_emails törlés a legacy scriptben ki van
 * kommentezve, itt sincs. A számláló 30 kérés / 5 perc / IP.
 *
 * English summary. POST /password_reset needs X-API-KEY and { email }.
 * The address arrives as ISO-8859-2 and is not converted. Deleted members
 * are skipped. members_datas is tried first, then members_datas_hibernated.
 * The mail link is SITE_URL/elfelejtett_jelszo/ plus HEX(AES_ENCRYPT) of
 * the stored email. The rate limit is 30 requests / 5 minutes / IP.
 *
 * 200: { success: true, message }
 * 400: üres, hibás vagy ismeretlen cím
 * 401: API kulcs
 * 405: nem POST
 * 429: túl sok kérés
 * 500: adatbázis vagy levélküldés
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('password_reset');
require_once __DIR__ . '/../lib/password_reset.php';

try {
    require_api_key();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    // A bájtok maradnak: a hívó már ISO-8859-2 címet ad.
    $email = request_field('email');
    $emailError = password_reset_email_error($email);
    if ($emailError !== null) {
        json_response(array('success' => false, 'error' => $emailError), 400);
    }

    $clientIp = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
    if (!rate_limit_check('password_reset:' . $clientIp, 30, 300)) {
        app_log('password_reset', 'ratelimit block: ' . $clientIp);
        json_response(array(
            'success' => false,
            'error' => 'Elérted a maximális lekérdezésszámot, kérjük ismételd meg később.',
        ), 429);
    }

    if (AES_PASSWD === '') {
        app_log('password_reset', 'empty AES_PASSWD');
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $row = password_reset_find('members_datas', $email);
    if ($row === null) {
        $row = password_reset_find('members_datas_hibernated', $email);
    }
    if ($row === null) {
        json_response(array(
            'success' => false,
            'error' => 'Nincs ilyen élő e-mail cím az adatbázisban! Ellenőrizd, hogy jó emailcímet írtál-e be.',
        ), 400);
    }

    if (!password_reset_token_ok($row['token'])) {
        app_log('password_reset', 'bad token member=' . $row['id']);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $mail = password_reset_mail(from_db_charset($row['name']), $row['token'], (string) SITE_URL);
    if (!send_site_mail($row['email'], $mail['subject'], $mail['body'], true, (string) INFO_MAIL_ADDRESS)) {
        json_response(array(
            'success' => false,
            'error' => 'A levélküldés nem működik. Elnézést kérünk a hibáért, kérjük próbáld meg egy kicsit később.',
        ), 500);
    }

    json_response(array(
        'success' => true,
        'message' => 'A belépésedhez szükséges adatok a megadott e-mail címre postázva lettek.',
    ));
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('password_reset', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * Egy adattáblán keres. A JOIN miatt a slave-en fut. null = nincs sor.
 *
 * @return array{id: int, name: string, email: string, token: string}|null
 */
function password_reset_find(string $dataTable, string $email): ?array
{
    $sql = password_reset_sql($dataTable);
    if ($sql === null) {
        app_log('password_reset', 'bad table');
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt = db(true)->prepare($sql);
    if ($stmt === false) {
        app_log('password_reset', 'prepare fail errno=' . db(true)->errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $key = AES_PASSWD;
    $stmt->bind_param('ss', $key, $email);
    if (!$stmt->execute()) {
        app_log('password_reset', 'execute fail errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        app_log('password_reset', 'result fail errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $found = $result->fetch_assoc();
    $stmt->close();
    if (!is_array($found)) {
        return null;
    }
    $id = isset($found['id']) ? (int) $found['id'] : 0;
    $name = isset($found['name']) && is_string($found['name']) ? $found['name'] : '';
    $storedEmail = isset($found['email']) && is_string($found['email']) ? $found['email'] : '';
    $token = isset($found['token']) && is_string($found['token']) ? strtoupper($found['token']) : '';
    if ($id < 1 || $storedEmail === '') {
        return null;
    }
    return array(
        'id' => $id,
        'name' => $name,
        'email' => $storedEmail,
        'token' => $token,
    );
}
