<?php
/**
 * POST /login (handler: api/login.php)
 * Headers: X-API-KEY (required)
 * Body (JSON vagy x-www-form-urlencoded): { email, password, push_token?,
 *   push_token_platform? }
 * Response 200: { success: true, token, refresh_token, token_id,
 *   session_token_id, user_id, user_name, photo, vip_status,
 *   app_account_token, last_login_time }
 * last_login_time a frissítés előtti belépés (Y-m-d H:i:s). A kliens
 * ezt küldi a POST /badge_cursors previous_login_at mezőjében.
 * Későbbi naptári napon az első bejelentkezett kérés az oszlopot
 * NOW()-ra írja. Ez a válaszmező és a session előző belépése marad.
 * Response 4xx/5xx: { success: false, error: "..." }
 *
 * MGW2-re átírt legacy login.php (eredeti: www3/mgw/login.php).
 * Lásd AUTH.md a teljes auth-sémáért, .docs/openapi.yaml a válasz-
 * sémáért, .cursor/rules/db-read-write-routing.mdc a DB routing
 * döntésekért.
 *
 * A jelszó a webes do_login.php szerint megy: urldecode, latin1
 * real_escape_string, htmlspecialchars ENT_QUOTES ISO-8859-1, aztán
 * sha1(jelszó + só) . só. A só az első élő password_enc utolsó 8
 * karaktere, élő sor nélkül a hibernálté. A sha1() 40 kisbetűs hex.
 * A jelszó nem kerül SQL-be. Az AES kulcs ehhez a mezőhöz nem kell.
 *
 * ⚠️ ELTÉRÉS a legacy scripttől (tudatos döntés, lásd chat):
 *   - Nincs edt_password_cr (email-linkes, jelszó nélküli) belépési mód —
 *     a mobil app csak email+jelszóval jelentkezik be.
 *   - A HTTP válasz csak a legacy ret_data pár mezőjét adja vissza (nem a
 *     teljes 100+ mezős profilt) — a teljes profil-pillanatkép továbbra is
 *     $_SESSION['sess_member_all_data']-ba kerül, ahogy a legacy is tette.
 *   - A ">10 sikertelen login/óra/IP" DB-alapú (login_log COUNT-os) tiltás
 *     NEM került át 1:1 — helyette KÉT, egymást kiegészítő, saját
 *     fájl-alapú mechanizmus van (lásd lent és library.inc.php):
 *       1) rate_limit_check(): rövid, sliding-window throttle (10
 *          próbálkozás / 5 perc / EMAIL — nem IP-alapú).
 *       2) login_lockout_*(): kumulatív, időbeli lecsengés NÉLKÜLI
 *          hibaszámláló — 10 SIKERTELEN próbálkozás után 2 óra teljes
 *          zárolás (a legacy "10 hiba -> 1 óra" ötlete alapján, de a
 *          brute-force időigény kalkulációja miatt 2 órára szigorítva —
 *          lásd chat 2026-09-21: 4 jegyű PIN esetén 1 óránál az átlagos
 *          feltörési idő ~20,8 nap lenne, 2 óránál ~41,7 nap).
 *     A login_log tábla viszont továbbra is kap egy sort minden
 *     kísérletnél (audit trail, nem enforcement).
 *   - A hibernated_return_alert levél kimegy, de a linkben nincs jelszó
 *     és nincs email: az adatlap címére mutat. Sikeres levél után
 *     ugyanannak a címzettnek látható push is megy
 *     (badge_push_hibernate): a cím a visszatérő neve, a szöveg
 *     „Visszatért a hibernálásból!”, a koppintás az adatlapja. A
 *     sikeresen kézbesített sor törlődik. A levél hibája nem küld
 *     push-t és nem állítja meg a belépést; a sor marad, a következő
 *     belépés mindkettőt újrapróbálja. Token nélkül a push csak naplóz.
 *   - Két nyilvánvaló legacy bug JAVÍTVA (lásd lejjebb, jelölve): a
 *     "0000-00-00" születésnap és "residence2=0" javító UPDATE-ek az
 *     eredetiben WHERE id nélkül futottak (MINDEN érintett tagot
 *     módosítottak volna) — itt a jelenlegi tagra szűkítve.
 *
 * FONTOS charset-konvenció: $_SESSION['sess_member_all_data'] itt MÁR
 * UTF-8-ra konvertálva kerül elmentésre (from_db_charset_row()) — a jövőben
 * ezt olvasó endpointok (pl. verify.php) NE hívjanak rá még egyszer
 * from_db_charset()-et.
 *
 * English summary. POST /login needs X-API-KEY and { email, password }.
 * Optional push_token and push_token_platform. 200 returns token,
 * refresh_token, token_id, session_token_id, user_id, user_name, photo,
 * vip_status, app_account_token, and last_login_time (the previous login,
 * before this one updates the column).
 * The password follows do_login.php: urldecode, latin1 real_escape_string,
 * htmlspecialchars ENT_QUOTES ISO-8859-1, then sha1(password + salt) plus
 * that salt. The salt is the last 8 characters of the first live
 * password_enc, or the hibernated one when no live row exists. The
 * password stays out of SQL.
 * There is no password-less email-link login. The HTTP body is a small
 * slice of the legacy profile; the full snapshot stays in
 * $_SESSION['sess_member_all_data'], already converted to UTF-8.
 * verify.php must not convert those fields again.
 * Two limits stack: rate_limit_check is 10 attempts / 5 minutes / email,
 * and login_lockout locks the account for 2 hours after 10 failures.
 * login_log still records every attempt. A hibernated-return mail may go
 * out without a password or email in the link. After that mail is
 * accepted, the same recipient gets the visible hibernate push. A mail
 * failure skips the push, keeps the alert row, and does not block the
 * login. Birthday and residence repair updates are limited to the
 * current member.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('login');
require_once __DIR__ . '/../lib/password_enc.php';
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/member_session.php';
require_once __DIR__ . '/../lib/refresh_token.php';
require_once __DIR__ . '/../lib/badge_push.php';

require_api_key();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$clientIp = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown';

// --- Bemenet beolvasása ---
$raw = file_get_contents('php://input');
$json = json_decode($raw, true);
if (!is_array($json)) {
    // json_decode() nem csak tömböt adhat vissza (pl. egy skalár JSON body
    // esetén) — a login_input() ?array paramétere miatt itt normalizálunk.
    $json = null;
}

function login_input(?array $json, string $key): mixed
{
    if (isset($json[$key])) {
        return $json[$key];
    }
    return isset($_POST[$key]) ? $_POST[$key] : '';
}

$email = trim((string) login_input($json, 'email'));
$password = (string) login_input($json, 'password');
$pushToken = trim((string) login_input($json, 'push_token'));
$pushTokenPlatform = strtolower(trim((string) login_input($json, 'push_token_platform')));

// --- Bemenet-validáció (minden mezőt ellenőrzünk, mielőtt használnánk) ---
if ($email === '' || $password === '') {
    json_response(array('success' => false, 'error' => 'Email és jelszó szükséges'), 400);
}
if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_response(array('success' => false, 'error' => 'Érvénytelen email formátum'), 400);
}
if (strlen($password) > 1024) {
    json_response(array('success' => false, 'error' => 'Érvénytelen jelszó'), 400);
}
if ($pushToken !== '' && strlen($pushToken) > 512) {
    json_response(array('success' => false, 'error' => 'Érvénytelen push token'), 400);
}
if ($pushTokenPlatform !== '' && !in_array($pushTokenPlatform, array('ios', 'android'), true)) {
    json_response(array('success' => false, 'error' => 'Érvénytelen push_token_platform'), 400);
}

// Rate limiting / brute-force védelem: max 10 próbálkozás / 5 perc /
// EMAIL (nem IP-alapú — lásd chat 2026-09-21). Az email-alapú kulcs azért
// jobb, mint az IP-alapú, mert egy közös nyilvános IP mögött (céges
// hálózat, mobilnet CGNAT) sok felhasználó van, akik így egymás limitjét
// fogyasztanák; email-alapúval mindenki saját limitet kap, és egy
// brute-force támadás pontosan azt a fiókot lassítja, amit céloz.
// Kisbetűssé alakítva a kulcshoz, hogy a "Teszt@X.hu" / "teszt@x.hu"
// eltérő írásmódok ne kerülhessék meg a limitet.
$rateLimitKey = 'login:' . strtolower($email);
if (!rate_limit_check($rateLimitKey, 10, 300)) {
    app_log('login', 'ratelimit block: ' . strtolower($email) . ' ' . $clientIp);
    json_response(array('success' => false, 'error' => 'Túl sok próbálkozás, próbáld később'), 429);
}

// Kumulatív, hosszú-távú zárolás (KIEGÉSZÍTVE a fenti rövid rate limitet,
// nem helyettesítve): 10 SIKERTELEN próbálkozás után 2 óra zárolás, akkor
// is, ha a próbálkozások lassan, a rövid rate limit ablakán (5 perc)
// kívül adagolva érkeznek — pontosan az ilyen "türelmes" brute-force
// próbálkozások ellen, amiket a rövid ablak nem fogna el. Számítás (4
// jegyű numerikus PIN, 10 000 kombináció, 10 próba/2 óra ütemben):
// legrosszabb eset ~83,3 nap, átlagos eset ~41,7 nap — mindkettő jóval a
// 30 napos elvárt küszöb felett. Lásd library.inc.php login_lockout_*().
$loginLockoutMaxFailures = 10;
$loginLockoutSeconds = 2 * 60 * 60; // 2 óra
$lockoutKey = 'login-lockout:' . strtolower($email);
$lockoutStatus = login_lockout_status($lockoutKey);
if ($lockoutStatus['locked']) {
    $minutesLeft = (int) ceil($lockoutStatus['remaining_seconds'] / 60);
    app_log('login', 'lockout block: ' . strtolower($email) . " {$minutesLeft}min " . $clientIp);
    json_response(array('success' => false, 'error' => "Túl sok sikertelen próbálkozás, próbáld újra {$minutesLeft} perc múlva"), 429);
}

$remoteAddrValid = filter_var($clientIp, FILTER_VALIDATE_IP);
$remoteAddr = $remoteAddrValid !== false ? $remoteAddrValid : '';
$forwardedForRaw = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? $_SERVER['HTTP_X_FORWARDED_FOR'] : '';
$forwardedForValid = filter_var($forwardedForRaw, FILTER_VALIDATE_IP);
$forwardedFor = $forwardedForValid !== false ? $forwardedForValid : '';

session_start();
// Legacy konvenció: minden bejelentkezési kísérletnél (siker előtt is)
// beállítjuk — a legacy script is a legelején, feltétel nélkül csinálta.
$_SESSION['sess_referrer'] = 'pm';

$emailDb = to_db_charset($email);

/**
 * A teljes legacy SELECT (members + members_datas[_hibernated] + last
 * login + counters + city JOIN) — $dataTable csak a két ismert, fix
 * literál egyike lehet ('members_datas' vagy 'members_datas_hibernated'),
 * SOHA nem felhasználói input, ezért biztonságos a közvetlen interpoláció.
 */
function build_login_select_sql(string $dataTable): string
{
    return member_profile_select_sql($dataTable, "WHERE m.email = ? AND m.status <> 'deleted'");
}

/**
 * Az első password_enc, INNER JOIN, ahogy a do_login a sót kiolvassa.
 * Nincs sor: null. Üres oszlop: üres string, a só ettől még ez marad.
 */
function login_first_password_enc(string $dataTable, string $emailDb): ?string
{
    if ($dataTable !== 'members_datas' && $dataTable !== 'members_datas_hibernated') {
        return null;
    }
    $sql = 'SELECT md.password_enc AS password_enc FROM members m INNER JOIN ' . $dataTable
        . " md ON md.id = m.id WHERE m.email = ? AND m.status <> 'deleted'";
    $stmt = db()->prepare($sql);
    $stmt->bind_param('s', $emailDb);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    if (!is_array($row)) {
        return null;
    }
    return is_string($row['password_enc']) ? $row['password_enc'] : '';
}

/**
 * Lekéri az email-re illő sor(oka)t egy adott táblából, és a már kiszámolt
 * teljes password_enc értékhez hasonlít (hash_equals). A jelszó nem kerül
 * az SQL-be (prepared statement). A só a do_login szerint egy érték,
 * nem soronként új.
 * Visszaadja: array($talalt_sor_vagy_null, $talalatok_szama).
 * A $talalatok_szama pontosan 1 kell legyen a sikeres bejelentkezéshez —
 * ezzel replikáljuk a legacy "num_rows!=1 -> failure" viselkedést (pl.
 * duplikált email esetén szándékosan NEM léptet be).
 */
function fetch_matching_member(string $dataTable, string $emailDb, string $expectedPasswordEnc): array
{
    $stmt = db()->prepare(build_login_select_sql($dataTable));
    $stmt->bind_param('s', $emailDb);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    $matchedRow = null;
    $matchCount = 0;
    while ($row = $result->fetch_array(MYSQLI_ASSOC)) {
        $stored = isset($row['md_password']) && is_string($row['md_password']) ? $row['md_password'] : '';
        if (password_enc_same($stored, $expectedPasswordEnc)) {
            $matchCount++;
            $matchedRow = $row;
        }
    }
    return array($matchedRow, $matchCount);
}

function insert_login_log(int $memberId, string $emailDb, string $success, string $forwardedFor, string $remoteAddr): void
{
    $stmt = db()->prepare(
        "INSERT INTO login_log
            (userid, email, password, success, login_date, http_x_forwarded_for, http_client_ip, remote_addr)
         VALUES (?, ?, '', ?, NOW(), ?, '', ?)"
    );
    $stmt->bind_param('issss', $memberId, $emailDb, $success, $forwardedFor, $remoteAddr);
    $stmt->execute();
    $stmt->close();
}

// --- Élő tag keresése, majd (ha nincs) hibernált tag keresése ---
// A do_login sorrendje: urldecode, real_escape_string, htmlspecialchars,
// só az első élő password_enc végéről, élő sor nélkül a hibernáltéról.
// Ugyanez a kész hash megy a hibernált SELECT-re is, ha az élő nulla sor.
$passwordForHash = password_enc_web_password(db()->real_escape_string(urldecode($password)));
$saltSource = login_first_password_enc('members_datas', $emailDb);
if ($saltSource === null) {
    $saltSource = login_first_password_enc('members_datas_hibernated', $emailDb);
}
$expectedPasswordEnc = password_enc_expected($passwordForHash, $saltSource ?? '');

[$memberAllData, $liveMatchCount] = fetch_matching_member('members_datas', $emailDb, $expectedPasswordEnc);
$hibernated = false;

if ($liveMatchCount !== 1) {
    $memberAllData = null;
    if ($liveMatchCount === 0) {
        [$hibRow, $hibMatchCount] = fetch_matching_member('members_datas_hibernated', $emailDb, $expectedPasswordEnc);
        if ($hibMatchCount === 1) {
            $memberAllData = $hibRow;
            $hibernated = true;
        }
    }
}

if ($memberAllData === null) {
    insert_login_log(0, $emailDb, 'no', $forwardedFor, $remoteAddr);
    login_lockout_record_failure($lockoutKey, $loginLockoutMaxFailures, $loginLockoutSeconds);
    json_response(array('success' => false, 'error' => 'Sikertelen bejelentkezés'), 401);
}

// Sikeres azonosítás -> a hosszú-távú lockout-számláló nullázódik (a
// korábbi elgépelések innentől irrelevánsak).
login_lockout_record_success($lockoutKey);

// Innentől sikeres azonosítás — a teljes sort UTF-8-ra konvertáljuk, hogy
// minden további PHP-oldali összehasonlítás/válasz UTF-8-ban dolgozzon.
$memberAllData = from_db_charset_row($memberAllData);

$memberId = (int) $memberAllData['m_id'];
$memberId100 = substr((string) $memberId, -2);
$memberId1000 = '0' . substr((string) $memberId, -3);

/**
 * Hibernált tag reaktiválása bejelentkezéskor (adatmozgatás
 * members_datas_hibernated -> members_datas, státusz visszaállítás).
 */
function reactivate_hibernated_member(int $memberId, string $returnedName): void
{
    $db = db();

    $stmt = $db->prepare("UPDATE members SET status = 'active' WHERE id = ?");
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        app_log('login', 'hibernate reactivate UPDATE fail: ' . $db->error);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->close();

    $stmt = $db->prepare('INSERT INTO members_datas SELECT * FROM members_datas_hibernated WHERE id = ?');
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        app_log('login', 'hibernate reactivate INSERT fail: ' . $db->error);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->close();

    $stmt = $db->prepare('DELETE FROM members_datas_hibernated WHERE id = ?');
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        app_log('login', 'hibernate reactivate DELETE fail: ' . $db->error);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->close();

    $stmt = $db->prepare('INSERT INTO ' . DB_LOGS_DBNAME . '.hibernate_temp SET userid = ?, unhib_date = NOW()');
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        // Nem kritikus (csak statisztika), nem állítjuk meg a bejelentkezést.
        app_log('login', 'hibernate_temp insert fail: ' . $db->error);
    }
    $stmt->close();

    notify_hibernated_return_alerts($memberId, $returnedName);
}

/**
 * A hibernated_return_alert sorok címzettjeinek levele és pushja.
 * Masteren olvasunk: a sikeres levél után ugyanazt a sort töröljük,
 * slave-késés kihagyna címzettet. A jelszó oszlopot nem kérdezzük le.
 * A push a levél után megy, a címzett az alert tag, a partner a
 * visszatérő. Levélhiba esetén a push kimarad, a sor marad.
 */
function notify_hibernated_return_alerts(int $memberId, string $returnedName): void
{
    $db = db();
    $stmt = $db->prepare(
        'SELECT DISTINCT m.id AS m_id, m.name AS m_name, m.email AS m_email
         FROM hibernated_return_alert h
         INNER JOIN members m ON m.id = h.member_id
         INNER JOIN members_datas md ON md.id = m.id
         WHERE h.hibernated_member_id = ?'
    );
    if ($stmt === false) {
        app_log('login', 'hibernate alert prepare fail errno=' . $db->errno);
        return;
    }
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        app_log('login', 'hibernate alert select fail errno=' . $stmt->errno);
        $stmt->close();
        return;
    }
    $rows = array();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();

    foreach ($rows as $row) {
        $alertMemberId = (int) $row['m_id'];
        $email = from_db_charset((string) $row['m_email']);
        $mail = hibernated_return_alert_mail(
            from_db_charset((string) $row['m_name']),
            $returnedName,
            $memberId
        );
        if (!send_site_mail($email, $mail['subject'], $mail['body'], true)) {
            app_log('login', 'hibernate alert mail fail member_id=' . $memberId . ' alert_member=' . $alertMemberId);
            continue;
        }
        badge_push_hibernate($alertMemberId, $memberId);
        $del = $db->prepare(
            'DELETE FROM hibernated_return_alert WHERE hibernated_member_id = ? AND member_id = ?'
        );
        if ($del === false) {
            app_log('login', 'hibernate alert delete prepare fail errno=' . $db->errno);
            continue;
        }
        $del->bind_param('ii', $memberId, $alertMemberId);
        if (!$del->execute()) {
            app_log('login', 'hibernate alert delete fail errno=' . $del->errno . ' member_id=' . $memberId . ' alert_member=' . $alertMemberId);
        }
        $del->close();
    }
}

if ($hibernated) {
    reactivate_hibernated_member($memberId, (string) $memberAllData['m_name']);
}

// --- Első bejelentkezés (m_status == 'registered' -> 'active') ---
$ga4FirstLogin = false;
if ($memberAllData['m_status'] === 'registered') {
    $ga4FirstLogin = true;
    $_SESSION['first_login'] = 'yes';

    // "0000-00-00" születésnap fix.
    // JAVÍTVA a legacy scripthez képest: az eredeti WHERE id nélkül futott,
    // ami MINDEN "0000-00-00" születésnapú tagot módosított volna minden
    // első bejelentkezésnél — nyilvánvaló legacy bug, itt a jelenlegi
    // tagra szűkítve.
    if ($memberAllData['md_age'] === '' || !is_numeric($memberAllData['md_age'])) {
        $stmt = db()->prepare("UPDATE members_datas SET birthday = '1970-01-01' WHERE birthday = '0000-00-00' AND id = ?");
        $stmt->bind_param('i', $memberId);
        $stmt->execute();
        $stmt->close();
        $memberAllData['md_age'] = 40;
    }

    // "residence2 = 0" fix — ugyanaz a javítás (lásd fent).
    if ($memberAllData['md_residence2'] === '' || $memberAllData['md_residence2'] === '0') {
        $stmt = db()->prepare("UPDATE members_datas SET residence2 = '501' WHERE residence2 = '0' AND id = ?");
        $stmt->bind_param('i', $memberId);
        $stmt->execute();
        $stmt->close();
        $memberAllData['md_residence2'] = 501;
    }

    // --- Newbie-queue feltöltés ---
    // A beágyazott értékek (residence2/age/sexuality/gender) a MOST már
    // UTF-8-ra konvertált, DB-ből származó $memberAllData-ból jönnek, nem
    // közvetlen felhasználói inputból — de a gender-literálokat (amik a
    // SQL SZÖVEGBE kerülnek, az adatbázis oldalán ISO-8859-2 bájtokkal
    // összehasonlítva) to_db_charset()-tel kell visszaalakítani a helyes
    // DB-kódolásra, különben a MySQL oldali string-egyezés hibázna.
    $residence2 = (int) $memberAllData['md_residence2'];
    $age = (int) $memberAllData['md_age'];
    $sexuality = (int) $memberAllData['md_sexuality'];
    $sexualityMale = (string) $memberAllData['md_sexuality_male'];
    $sexualityFemale = (string) $memberAllData['md_sexuality_female'];

    $newbieSql = "SELECT m.id AS m_id
                  FROM members m
                  LEFT JOIN members_datas md ON m.id = md.id
                  LEFT JOIN members_last_login_time ml ON ml.id = m.id ";

    if ($residence2 > 0 && $residence2 < 5000) {
        $newbieSql .= 'JOIN ' . DB_DISTANCES_DBNAME . '.from_' . $residence2 . ' d ON d.to = md.residence2 AND d.distance < md.s_residence2 ';
    }

    $newbieSql .= "WHERE m.status = 'active'
                    AND m.id <> {$memberId}
                    AND md.alert_newbie <> 'no'
                    AND (({$age} >= md.min_age AND {$age} <= md.max_age) OR md.min_age = '0' OR md.max_age = '0')
                    AND (TO_DAYS(NOW()) - TO_DAYS(ml.last_login_time) <= 180) ";

    if ($residence2 >= 5000) {
        $newbieSql .= "AND md.residence2 = {$residence2} ";
    }

    $genderMaleDb = db()->real_escape_string(to_db_charset('férfi'));
    $genderFemaleDb = db()->real_escape_string(to_db_charset('nõ'));

    if ($memberAllData['m_gender'] === 'férfi') {
        $newbieSql .= "AND (FIND_IN_SET({$sexuality}, md.s_sexuality_male) > 0 OR md.s_sexuality_male = '') ";
    } else {
        $newbieSql .= "AND (FIND_IN_SET({$sexuality}, md.s_sexuality_female) > 0 OR md.s_sexuality_female = '') ";
    }

    if ($sexualityMale !== '' && $sexualityFemale !== '') {
        $newbieSql .= "AND (CASE WHEN m.gender = '{$genderMaleDb}'
                              THEN (FIND_IN_SET(md.sexuality, '" . db()->real_escape_string($sexualityMale) . "') > 0)
                              ELSE (FIND_IN_SET(md.sexuality, '" . db()->real_escape_string($sexualityFemale) . "') > 0)
                              END) ";
    } elseif ($sexualityMale !== '') {
        $newbieSql .= "AND (CASE WHEN m.gender = '{$genderMaleDb}'
                              THEN (FIND_IN_SET(md.sexuality, '" . db()->real_escape_string($sexualityMale) . "') > 0)
                              END) ";
    } elseif ($sexualityFemale !== '') {
        $newbieSql .= "AND (CASE WHEN m.gender = '{$genderFemaleDb}'
                              THEN (FIND_IN_SET(md.sexuality, '" . db()->real_escape_string($sexualityFemale) . "') > 0)
                              END) ";
    }

    $newbieResult = db()->query($newbieSql);
    if ($newbieResult) {
        $stmtNewbieInsert = db()->prepare('INSERT INTO newbieq (newbie_id, recipient_id, date_added) VALUES (?, ?, NOW())');
        while ($newbieRow = $newbieResult->fetch_assoc()) {
            $recipientId = (int) $newbieRow['m_id'];
            $stmtNewbieInsert->bind_param('ii', $memberId, $recipientId);
            $stmtNewbieInsert->execute();
        }
        $stmtNewbieInsert->close();
    } else {
        app_log('login', 'newbieq select fail: ' . db()->error);
    }

    // --- Üdvözlő belső üzenet ("Vénusz") — DB insert, NEM SMTP email ---
    $mailSubject = 'Üdvözöllek tagjaink között!';
    $mailText = "Kedves Regisztráltunk!\n\nEngedd meg, hogy röviden bemutatkozzam: Vénusz vagyok, a társkeresõ rendszer kapcsolattartó házigazdája.\n\nHa bármiben elakadtál, kérlek ne habozz hozzám fordulni! Ne feledd, hogy én nem társat keresni vagyok itt, hanem Érted, így kérlek csak technikai jellegû kérdéseket tegyél fel nekem. Köszönöm.\n\nÜdvözlettel:\n Vénusz\n\nU.i.: Ez egy automatikus üdvözlõüzenet volt, úgy veszem, hogy megköszönted, kérlek ne növeld tovább a postafiókom méretét ezzel.";
    $threadId = md5(mt_rand(1, 999999) . uniqid('', true));
    $folderName = 'Bejövõ';
    $senderId = 100000;

    $mailTextDb = to_db_charset($mailText);
    $mailSubjectDb = to_db_charset($mailSubject);
    $folderNameDb = to_db_charset($folderName);

    $stmt = db()->prepare(
        'INSERT INTO ' . DB_MAIL_DBNAME . '.mail_' . $memberId1000 . '
            (txt, subject, sender_id, recipient_id, owner_id, folder_name, send_time, priority, thread_id)
         VALUES (?, ?, ?, ?, ?, ?, NOW(), 0, ?)'
    );
    $stmt->bind_param('ssiiiss', $mailTextDb, $mailSubjectDb, $senderId, $memberId, $memberId, $folderNameDb, $threadId);
    $stmt->execute();
    $stmt->close();

    db()->query("UPDATE counters SET counter = counter + 1 WHERE name = 'mail_num'");

    $mailLen = strlen($mailTextDb);
    $stmt = db()->prepare("UPDATE counters SET counter = counter + ? WHERE name = 'mail_chars'");
    $stmt->bind_param('i', $mailLen);
    $stmt->execute();
    $stmt->close();

    $stmt = db()->prepare("UPDATE members SET status = 'active' WHERE id = ?");
    $stmt->bind_param('i', $memberId);
    $stmt->execute();
    $stmt->close();

    $stmt = db()->prepare('INSERT IGNORE INTO ' . DB_LOGS_DBNAME . '.members_first_login SET userid = ?, login_date = NOW()');
    $stmt->bind_param('i', $memberId);
    $stmt->execute();
    $stmt->close();
}

// --- login_log (siker, audit trail) ---
insert_login_log($memberId, $emailDb, 'yes', $forwardedFor, $remoteAddr);

$response = start_member_session($memberAllData, $remoteAddr, $pushToken, $pushTokenPlatform, true);
$response['refresh_token'] = refresh_token_issue($memberId);
ga4_track('login', array('method' => 'password'), $memberId);
if ($ga4FirstLogin) {
    ga4_track('first_login', array('method' => 'password'), $memberId);
}
json_response($response);
