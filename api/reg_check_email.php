<?php
/**
 * POST /reg_check_email
 *
 * Elfogadható-e a regisztrációs email. Bejelentkezés nem kell. A cím
 * kisbetűs ISO-8859-2 bájtokként kerül az adatbázisba. Sorrend:
 * forma és hossz, IP-nkénti limit, eldobható domain (csak érvényes címnél),
 * szöveges szabályok (freemail, gmail.hu), foglalt members sor, tiltólista,
 * végül MX. A gmail.hu 409: a kliens figyelmeztet, de továbbengedhet.
 *
 * Decides whether a registration email can be used. No login. The address
 * is stored as lowercase ISO-8859-2 bytes. Order: shape and length, per-IP
 * limit, disposable domain (only for an otherwise valid address), text rules
 * (freemail, gmail.hu), an existing members row, the block list, then MX.
 * gmail.hu is 409: the client warns and may still continue.
 *
 * Fejlécek / Headers: X-API-KEY
 * Body: { email }
 * 200: a cím használható / the address can be used
 * 409: gmail.hu figyelmeztetés / gmail.hu warning
 * 400: a cím nem fogadható el / the address is rejected
 * 429: túl sok próbálkozás egy IP-ről / too many attempts from one IP
 *
 * Az olvasások masteren mennek, hogy egy friss foglalás ne maradjon le a slave miatt.
 * Reads use the master so a just-taken address is not missed on the replica.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('reg_check_email');

try {
    require_api_key();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    $email = strtolower(to_db_charset(request_field('email')));
    if ($email === '' || strlen($email) > 254) {
        json_response(array('success' => false, 'error' => 'Érvénytelen email cím'), 400);
    }

    $clientIp = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
    if (!rate_limit_check('reg_check_email:' . $clientIp, 30, 300)) {
        app_log('reg_check_email', 'ratelimit block: ' . $clientIp);
        json_response(array('success' => false, 'error' => 'Túl sok próbálkozás, próbáld később'), 429);
    }

    if (reg_email_is_valid($email)) {
        $logsDb = DB_LOGS_DBNAME;
        if (preg_match('/^[A-Za-z0-9_]+$/', $logsDb) !== 1) {
            app_log('reg_check_email', 'invalid logs db name');
            json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
        }
        $at = strrpos($email, '@');
        $domain = $at === false ? '' : substr($email, $at + 1);
        $sql = 'SELECT domain FROM `' . $logsDb . '`.disposable_email_domains WHERE domain = ? LIMIT 1';
        $stmt = db()->prepare($sql);
        if ($stmt === false) {
            app_log('reg_check_email', 'disposable prepare fail errno=' . db()->errno);
            json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
        }
        $stmt->bind_param('s', $domain);
        if (!$stmt->execute()) {
            app_log('reg_check_email', 'disposable execute fail errno=' . $stmt->errno);
            $stmt->close();
            json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
        }
        $stmt->store_result();
        $disposable = $stmt->num_rows > 0;
        $stmt->close();
        if ($disposable) {
            json_response(array('success' => false, 'error' => 'Eldobható email cím'), 400);
        }
    }

    $rule = reg_email_text_rule($email);
    if ($rule !== null) {
        json_response(array('success' => false, 'error' => $rule['error']), $rule['status']);
    }

    $stmt = db()->prepare("SELECT email FROM members WHERE email = ? AND status <> 'deleted' LIMIT 1");
    if ($stmt === false) {
        app_log('reg_check_email', 'members prepare fail errno=' . db()->errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->bind_param('s', $email);
    if (!$stmt->execute()) {
        app_log('reg_check_email', 'members execute fail errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->store_result();
    $taken = $stmt->num_rows > 0;
    $stmt->close();
    if ($taken) {
        json_response(array('success' => false, 'error' => 'Ez az email cím már foglalt'), 400);
    }

    $stmt = db()->prepare('SELECT id FROM blocked_emails WHERE email = ? LIMIT 1');
    if ($stmt === false) {
        app_log('reg_check_email', 'blocked prepare fail errno=' . db()->errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->bind_param('s', $email);
    if (!$stmt->execute()) {
        app_log('reg_check_email', 'blocked execute fail errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->store_result();
    $blocked = $stmt->num_rows > 0;
    $stmt->close();
    if ($blocked) {
        json_response(array('success' => false, 'error' => 'Érvénytelen email cím'), 400);
    }

    if (!reg_email_is_valid($email)) {
        json_response(array('success' => false, 'error' => 'Érvénytelen email cím'), 400);
    }
    json_response(array('success' => true));
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('reg_check_email', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}
