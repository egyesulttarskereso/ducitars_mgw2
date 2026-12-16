<?php
/**
 * POST /reg_resend_email
 *
 * Már létező, nem törölt tag regisztrációs levelének újraküldése.
 * Bejelentkezés nem kell. A members és members_datas JOIN a masteren fut:
 * a sor frissen jöhetett létre, a slave késhet. Előtte törli a címet a
 * rejected_emails táblából. A küldés SES, helyi sendmail tartalékkal.
 * A @citromail.hu és @vipmail.hu cím eleve helyi.
 *
 * Resends the registration mail for an existing, non-deleted member.
 * No login. The members/members_datas JOIN runs on the master: the row may
 * have just been created and the replica can lag. The address is removed
 * from rejected_emails first. Delivery is SES, with local sendmail as
 * fallback. @citromail.hu and @vipmail.hu always use the local transport.
 *
 * Fejlécek / Headers: X-API-KEY
 * Body: { email }
 * 200: a levél kiment / the message was sent
 * 400: hibás cím, vagy nincs ilyen regisztráció / bad address, or no such registration
 * 429: túl sok próbálkozás egy IP-ről / too many attempts from one IP
 *
 * TODO: a levél szövege később cserélendő.
 * TODO: az előfizetés-linkek (###elofizeteslink1-4###) és a leiratkozó
 *       link (###leiratkozaslink###) URL-je még nincs eldöntve.
 * TODO: the letter body will be replaced later. The subscription and
 *       unsubscribe placeholder URLs are not decided yet.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('reg_resend_email');

try {
    require_api_key();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    $email = strtolower(to_db_charset(request_field('email')));
    if ($email === '' || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_response(array('success' => false, 'error' => 'Érvénytelen email cím'), 400);
    }

    $clientIp = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
    if (!rate_limit_check('reg_resend_email:' . $clientIp, 30, 300)) {
        app_log('reg_resend_email', 'ratelimit block: ' . $clientIp);
        json_response(array('success' => false, 'error' => 'Túl sok próbálkozás, próbáld később'), 429);
    }

    $logsDb = DB_LOGS_DBNAME;
    if (preg_match('/^[A-Za-z0-9_]+$/', $logsDb) !== 1) {
        app_log('reg_resend_email', 'invalid logs db name');
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    // JOIN van, mégis master: a friss tag sora a slave-en még nem biztos, hogy látszik.
    // There is a JOIN, but this stays on the master: the new member row may not be on the replica yet.
    $stmt = db()->prepare(
        "SELECT m.name FROM members m INNER JOIN members_datas mb ON m.id = mb.id
         WHERE m.email = ? AND m.status <> 'deleted' LIMIT 1"
    );
    if ($stmt === false) {
        app_log('reg_resend_email', 'prepare fail errno=' . db()->errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->bind_param('s', $email);
    if (!$stmt->execute()) {
        app_log('reg_resend_email', 'execute fail errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $memberName = null;
    $stmt->bind_result($memberName);
    $found = $stmt->fetch();
    $stmt->close();
    if (!$found || !is_string($memberName)) {
        json_response(array('success' => false, 'error' => 'Nincs ilyen regisztráció'), 400);
    }

    $del = db()->prepare('DELETE FROM `' . $logsDb . '`.rejected_emails WHERE email = ?');
    if ($del === false) {
        app_log('reg_resend_email', 'delete prepare fail errno=' . db()->errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $del->bind_param('s', $email);
    if (!$del->execute()) {
        app_log('reg_resend_email', 'delete execute fail errno=' . $del->errno);
        $del->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $del->close();

    $name = htmlspecialchars(from_db_charset($memberName), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $emailHtml = htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $site = htmlspecialchars(SITE_URL, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $title = htmlspecialchars(HEAD_TITLE, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $subject = HEAD_TITLE . ' - Regisztráció';
    $body = 'Kedves ' . $name . '!<br><br>'
        . 'A regisztrációd rögzítettük. A belépéshez ezt az e-mail címet használd: ' . $emailHtml . '.<br><br>'
        . 'A belépéshez <a href="' . $site . '">kattints ide</a>.<br><br>'
        . 'Üdvözlettel:<br>' . $title;

    if (!send_site_mail($email, $subject, $body, true)) {
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    json_response(array('success' => true));
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('reg_resend_email', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}
