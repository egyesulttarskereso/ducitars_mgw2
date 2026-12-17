<?php
/**
 * POST /reg_handler
 *
 * A regisztrációs varázsló egy lépése. A step a mobilapp megjelenési
 * sorrendje (1 nem, 2 email és hozzájárulás, 3 személyes adatok, 4 fotó,
 * 5 család, 6 végzettség, 7 külső, 8 bemutatkozás), nem a régi 1–7 sorszám.
 * A mezőnevek és az értékek a legacy reg_handler szerintiek: male/female,
 * birth_y/m/d, mobile_prefix (3620), consent_modal_check_1/2 ("true").
 *
 * One step of the registration wizard. step is the mobile app display order
 * (1 gender, 2 email and consent, 3 personal data, 4 photo, 5 family,
 * 6 education, 7 appearance, 8 about), not the old 1–7 numbering.
 * Field names and values follow the legacy reg_handler: male/female,
 * birth_y/m/d, mobile_prefix (3620), consent_modal_check_1/2 ("true").
 *
 * Fejlécek / Headers: X-API-KEY. X-USER-AUTH ha van, folytatja a sessiont;
 * ha nincs vagy hibás, új regisztrációs session indul. Ez nem belépés:
 * sess_member_id nem kell. Minden 200-as válasz session_token_id-t ad.
 * X-USER-AUTH resumes the session when present. If it is missing or invalid,
 * a new registration session starts. This is not a login: sess_member_id
 * is not required. Every 200 response includes session_token_id.
 *
 * Body: { step: 1-8, data: { ... } } JSON vagy űrlap. A data lehet JSON szöveg is.
 * JSON or form body. data may itself be a JSON string.
 * Az rnd és a step kulcs nem kerül a sessionbe. A bool true "true" szöveg lesz.
 * A mezőnév legfeljebb 64 karakter, [A-Za-z0-9_]. Az érték 5000 bájtnál levágódik.
 * rnd and step are not stored. Boolean true becomes the string "true".
 * A field name is at most 64 characters, [A-Za-z0-9_]. Values are cut at 5000 bytes.
 *
 * Minden lépés REPLACE-eli a logs.reg_temp sort (sid = a nyers session id). Master.
 * Every step REPLACE-s the logs.reg_temp row (sid = the raw session id). Master.
 *
 * 1–7: { success, session_token_id }
 * 8: tag beszúrása a masteren, majd { success, session_token_id, user_id }.
 *    18 év alatti vagy foglalt email 400. Az insert hibája 500, a lock feloldódik.
 *    A levél, az SMS és a fotó másolása a beszúrás után best-effort: hiba napló,
 *    a válasz ettől még 200, nincs rollback.
 *    Inserts the member on the master, then returns user_id.
 *    Under 18 or a taken email is 400. An insert failure is 500 and unlocks.
 *    Mail, SMS and the photo copy are best-effort after the insert: failures
 *    are logged, the response stays 200, and nothing is rolled back.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('reg_handler');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/password_enc.php';
require_once __DIR__ . '/../lib/reg_profile.php';

try {
    require_api_key();

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    $input = reg_handler_input();
    $step = $input['step'];
    if ($step < 1 || $step > 8) {
        json_response(array('success' => false, 'error' => 'Érvénytelen lépés'), 400);
    }

    $token = open_reg_session();
    if (!isset($_SESSION['reg2019']) || !is_array($_SESSION['reg2019'])) {
        $_SESSION['reg2019'] = array();
    }
    $_SESSION['sess_referrer'] = 'pm';
    $_SESSION['reg2019']['sid'] = session_id();
    if (!isset($_SESSION['reg2019'][$step]) || !is_array($_SESSION['reg2019'][$step])) {
        $_SESSION['reg2019'][$step] = array();
    }
    foreach ($input['data'] as $key => $value) {
        if (!is_string($key) || $key === 'rnd' || $key === 'step') {
            continue;
        }
        if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $key) !== 1) {
            continue;
        }
        $scalar = reg_handler_scalar($value);
        if ($scalar === null) {
            continue;
        }
        if (strlen($scalar) > 5000) {
            $scalar = substr($scalar, 0, 5000);
        }
        $_SESSION['reg2019'][$step][$key] = $scalar;
    }

    reg_handler_save_temp();

    if ($step < 8) {
        json_response(array('success' => true, 'session_token_id' => $token));
    }

    $userId = reg_handler_insert_member();
    ga4_track('sign_up', array('method' => 'password'), $userId);
    if (function_exists('ga4_profile_complete')) {
        ga4_profile_complete($userId);
    }
    json_response(array(
        'success' => true,
        'session_token_id' => $token,
        'user_id' => $userId,
    ));
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('reg_handler', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * A lépés és a data mező kiolvasása JSON törzsből vagy űrlapból.
 * A php://input egyszer olvasható, ezért ez a függvény olvassa, nem a request_field.
 * Reads step and data from a JSON body or a form. php://input can be read
 * only once, so this function reads it instead of request_field.
 *
 * @return array{step: int, data: array<string, mixed>}
 */
function reg_handler_input(): array
{
    $raw = file_get_contents('php://input');
    $json = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($json)) {
        $json = null;
    }

    $stepRaw = '';
    if (is_array($json) && array_key_exists('step', $json)) {
        $stepRaw = $json['step'];
    } elseif (isset($_POST['step'])) {
        $stepRaw = $_POST['step'];
    }
    $step = is_int($stepRaw) ? $stepRaw : (is_string($stepRaw) && ctype_digit($stepRaw) ? (int) $stepRaw : 0);

    $data = array();
    $dataRaw = null;
    if (is_array($json) && array_key_exists('data', $json)) {
        $dataRaw = $json['data'];
    } elseif (isset($_POST['data'])) {
        $dataRaw = $_POST['data'];
    }
    if (is_string($dataRaw)) {
        $decoded = json_decode($dataRaw, true);
        $dataRaw = is_array($decoded) ? $decoded : array();
    }
    if (is_array($dataRaw)) {
        $data = $dataRaw;
    }
    return array('step' => $step, 'data' => $data);
}

/**
 * Sessionbe tehető skalár. A tömb és az objektum kimarad.
 * Scalar that can be stored in the session. Arrays and objects are skipped.
 */
function reg_handler_scalar(mixed $value): ?string
{
    if (is_string($value)) {
        return $value;
    }
    if (is_int($value) || is_float($value)) {
        return (string) $value;
    }
    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }
    return null;
}

/**
 * Egy korábbi lépés session értéke. Hiányzó kulcs üres string.
 * A session value from an earlier step. A missing key is an empty string.
 */
function reg_handler_field(int $step, string $key): string
{
    $bag = $_SESSION['reg2019'][$step] ?? null;
    if (!is_array($bag) || !isset($bag[$key]) || !is_string($bag[$key])) {
        return '';
    }
    return $bag[$key];
}

/**
 * Beszúrási hiba: a részlet csak a naplóba megy, a kliens általános 500-at kap.
 * Insert failure: the detail is logged only. The client gets a generic 500.
 */
function reg_handler_fail(string $detail): void
{
    app_log('reg_handler', $detail);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * Adatbázis- vagy táblanév, amit nem lehet placeholderrel kötni.
 * Csak betű, szám és aláhúzás mehet az SQL-be.
 * A database or table name that cannot be bound as a placeholder.
 * Only letters, digits and underscore are allowed in the SQL.
 */
function reg_handler_ident(string $name): string
{
    if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
        reg_handler_fail('invalid sql ident');
    }
    return $name;
}

/**
 * A teljes reg2019 session a logs.reg_temp táblába, masteren.
 * Writes the whole reg2019 session into logs.reg_temp, on the master.
 */
function reg_handler_save_temp(): void
{
    $logsDb = reg_handler_ident(DB_LOGS_DBNAME);
    $encoded = json_encode($_SESSION['reg2019'], JSON_UNESCAPED_UNICODE);
    if (!is_string($encoded)) {
        reg_handler_fail('session json encode');
    }
    $val = to_db_charset($encoded);
    $sid = session_id();
    $sql = 'REPLACE INTO `' . $logsDb . '`.reg_temp SET sid = ?, val = ?, last_update = NOW()';
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        reg_handler_fail('reg_temp prepare errno=' . db()->errno);
    }
    $stmt->bind_param('ss', $sid, $val);
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        reg_handler_fail('reg_temp execute errno=' . $errno);
    }
    $stmt->close();
}

/**
 * A 8. lépés beszúrása. LOCK TABLES, majd MAX(id)+1; ha 1 jönne ki, 100000.
 * A jelszó 4 számjegy, a webes sha1 + 8 karakteres só formában. A token_id
 * marad HEX(AES_ENCRYPT). A members_datas
 * kötelező, default nélküli oszlopai explicit értéket kapnak, abcd = 'D'.
 * A zárolás a finally-ban feloldódik. Utána a reg_handler_after_insert fut.
 *
 * Step 8 insert. LOCK TABLES, then MAX(id)+1; if that would be 1, use 100000.
 * The password is 4 digits, stored as sha1 plus an 8-character salt.
 * token_id stays HEX(AES_ENCRYPT).
 * members_datas columns that are NOT NULL without a default are set explicitly,
 * abcd = 'D'. The lock is released in finally. reg_handler_after_insert runs after.
 */
function reg_handler_insert_member(): int
{
    $birthY = reg_handler_field(3, 'birth_y');
    $birthM = reg_handler_field(3, 'birth_m');
    $birthD = reg_handler_field(3, 'birth_d');
    $age = reg_age_years($birthY, $birthM, $birthD);
    if ($age === null) {
        json_response(array('success' => false, 'error' => 'Érvénytelen születési dátum'), 400);
    }
    if ($age < 18) {
        json_response(array('success' => false, 'error' => 'A regisztrációhoz be kell töltened a 18. évet'), 400);
    }
    $birthday = sprintf('%04d-%02d-%02d', (int) $birthY, (int) $birthM, (int) $birthD);

    $email = strtolower(to_db_charset(trim(reg_handler_field(2, 'email'))));
    // members.email varchar(100)
    if ($email === '' || strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_response(array('success' => false, 'error' => 'Érvénytelen email cím'), 400);
    }
    $countStmt = db()->prepare("SELECT COUNT(id) FROM members WHERE email = ? AND status <> 'deleted'");
    if ($countStmt === false) {
        reg_handler_fail('email count prepare errno=' . db()->errno);
    }
    $countStmt->bind_param('s', $email);
    if (!$countStmt->execute()) {
        $errno = $countStmt->errno;
        $countStmt->close();
        reg_handler_fail('email count execute errno=' . $errno);
    }
    $emailCount = 0;
    $countStmt->bind_result($emailCount);
    $countStmt->fetch();
    $countStmt->close();
    if ((int) $emailCount !== 0) {
        json_response(array('success' => false, 'error' => 'Ez az email cím már foglalt'), 400);
    }

    $profile = reg_sexuality(reg_handler_field(1, 'gender'), reg_handler_field(1, 'searched_gender'));
    $residence = reg_residence(
        reg_handler_field(3, 'continent'),
        reg_handler_field(3, 'county'),
        reg_handler_field(3, 'city')
    );
    $name = to_db_charset(trim(reg_handler_field(3, 'name')));
    // members.name varchar(50), ISO-8859-2 bájtban.
    if (strlen($name) > 50) {
        $name = substr($name, 0, 50);
    }
    $gender = to_db_charset($profile['gender']);
    $sexuality = to_db_charset($profile['sexuality']);
    $sexualityMale = to_db_charset($profile['sexuality_male']);
    $sexualityFemale = to_db_charset($profile['sexuality_female']);
    $zodiac = reg_zodiac((int) $birthM, (int) $birthD);
    $about = reg_about_me_limit(to_db_charset(reg_about_me(reg_handler_field(8, 'about_me'))));
    $children = to_db_charset(reg_children(reg_handler_field(5, 'children')));
    $marital = to_db_charset(reg_marital_status(reg_handler_field(5, 'marital_status')));
    $height = (string) reg_body_measure(reg_handler_field(7, 'height'));
    $build = to_db_charset(reg_build(reg_handler_field(7, 'build')));
    $hair = to_db_charset(reg_hair_color(reg_handler_field(7, 'hair_color')));
    $school = to_db_charset(reg_school(reg_handler_field(6, 'school')));
    $job = to_db_charset(reg_job(reg_handler_field(6, 'job')));
    $jobType = to_db_charset(reg_job_type(reg_handler_field(6, 'job_type')));
    $childrenWant = to_db_charset(reg_children_want(reg_handler_field(5, 'children_want')));
    $humor = to_db_charset(reg_humor(reg_handler_field(7, 'humor')));
    $smoking = to_db_charset(reg_smoking(reg_handler_field(7, 'smoking')));
    $newsletter = reg_handler_field(2, 'consent_modal_check_1') === 'true' ? 'yes' : 'no';
    $edm = reg_handler_field(2, 'consent_modal_check_2') === 'true' ? 'yes' : 'no';
    $city = to_db_charset($residence['city']);
    $district = to_db_charset($residence['district']);
    $password = reg_new_password();
    $passwordEnc = password_enc_from_password($password);
    $referrer = 'pm';
    $aes = AES_PASSWD;

    $logsDb = reg_handler_ident(DB_LOGS_DBNAME);
    $lock = 'LOCK TABLES members WRITE, members_datas WRITE, members_counters WRITE, '
        . 'members_last_login_time WRITE, `' . $logsDb . '`.reg_ip WRITE';
    if (!db()->query($lock)) {
        reg_handler_fail('lock errno=' . db()->errno);
    }

    $nextId = 0;
    try {
        $maxStmt = db()->prepare('SELECT MAX(id) FROM members');
        if ($maxStmt === false) {
            reg_handler_fail('max id prepare errno=' . db()->errno);
        }
        if (!$maxStmt->execute()) {
            $errno = $maxStmt->errno;
            $maxStmt->close();
            reg_handler_fail('max id execute errno=' . $errno);
        }
        $maxId = null;
        $maxStmt->bind_result($maxId);
        $maxStmt->fetch();
        $maxStmt->close();
        $nextId = ((int) $maxId) + 1;
        if ($nextId === 1) {
            $nextId = 100000;
        }

        $memberStmt = db()->prepare('INSERT INTO members SET id = ?, email = ?, name = ?, gender = ?, referrer = ?');
        if ($memberStmt === false) {
            reg_handler_fail('members prepare errno=' . db()->errno);
        }
        $memberStmt->bind_param('issss', $nextId, $email, $name, $gender, $referrer);
        if (!$memberStmt->execute()) {
            $errno = $memberStmt->errno;
            $memberStmt->close();
            reg_handler_fail('members execute errno=' . $errno);
        }
        $memberStmt->close();

        $dataSql = 'INSERT INTO members_datas SET id = ?, password_enc = ?, '
            . 'reg_time = NOW(), birthday = ?, zodiac = ?, sexuality = ?, residence2 = ?, residence_district = ?, '
            . 'sexuality_male = ?, sexuality_female = ?, s_sexuality_male = ?, s_sexuality_female = ?, '
            . 'about_me = ?, children = ?, children_want = ?, marital_status = ?, height = ?, '
            . 'build = ?, hair_color = ?, school = ?, job = ?, job_type = ?, humor = ?, smoking = ?, edm = ?, newsletter = ?, '
            . 'token_id = HEX(AES_ENCRYPT(?, ?)), '
            // MariaDB strict: ezek NOT NULL és nincs DEFAULT-juk. Az üres érték a régi, nem szigorú MySQL implicit defaultja; az abcd a regisztráció 'D' ága.
            . "alert_new_pic = 'yes', s_about = '', s_children_want = '', s_job = '', s_humor = '', abcd = 'D', "
            . "favourite_book = '', favourite_food = '', favourite_drink = '', favourite_film = '', "
            . "favourite_music = '', favourite_hobby = '', favourite_actor = '', favourite_picture = '', "
            . "favourite_place = '', favourite_season = '', "
            . "language = '', interests = '', s_language = '', s_interests = '', "
            . "push_token_id = '', appAccountToken = '', facebook_id = 0, facebook_access_token = ''";
        $dataStmt = db()->prepare($dataSql);
        if ($dataStmt === false) {
            reg_handler_fail('members_datas prepare errno=' . db()->errno);
        }
        $idForToken = (string) $nextId;
        $dataStmt->bind_param(
            'i' . str_repeat('s', 26),
            $nextId,
            $passwordEnc,
            $birthday,
            $zodiac,
            $sexuality,
            $city,
            $district,
            $sexualityMale,
            $sexualityFemale,
            $sexualityMale,
            $sexualityFemale,
            $about,
            $children,
            $childrenWant,
            $marital,
            $height,
            $build,
            $hair,
            $school,
            $job,
            $jobType,
            $humor,
            $smoking,
            $edm,
            $newsletter,
            $idForToken,
            $aes
        );
        if (!$dataStmt->execute()) {
            $errno = $dataStmt->errno;
            $dataStmt->close();
            reg_handler_fail('members_datas execute errno=' . $errno);
        }
        $dataStmt->close();

        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        $ipStmt = db()->prepare('INSERT INTO `' . $logsDb . '`.reg_ip SET userid = ?, reg_time = NOW(), ip_address = ?');
        if ($ipStmt === false || !$ipStmt->bind_param('is', $nextId, $ip) || !$ipStmt->execute()) {
            if ($ipStmt !== false) {
                $errno = $ipStmt->errno;
                $ipStmt->close();
                reg_handler_fail('reg_ip errno=' . $errno);
            }
            reg_handler_fail('reg_ip prepare errno=' . db()->errno);
        }
        $ipStmt->close();

        $counterStmt = db()->prepare('INSERT INTO members_counters (id) VALUES (?)');
        if ($counterStmt === false || !$counterStmt->bind_param('i', $nextId) || !$counterStmt->execute()) {
            if ($counterStmt !== false) {
                $errno = $counterStmt->errno;
                $counterStmt->close();
                reg_handler_fail('members_counters errno=' . $errno);
            }
            reg_handler_fail('members_counters prepare errno=' . db()->errno);
        }
        $counterStmt->close();
    } finally {
        db()->query('UNLOCK TABLES');
    }

    reg_handler_after_insert(
        $nextId,
        $password,
        $email,
        reg_handler_field(3, 'name'),
        reg_handler_field(2, 'email'),
        $gender,
        reg_mobile_number(reg_handler_field(3, 'mobile_prefix'), reg_handler_field(3, 'mobile_postfix'))
    );
    return $nextId;
}

/**
 * Beszúrás utáni mellékhatások. Egyik sem görgeti vissza a tagot.
 * Sorrend: mobil törlése a többi sorról, SMS, fotó másolása, számlálók,
 * moderálás, üdvözlő levél SES-en, helyi tartalékkal.
 * Side effects after the insert. None of them rolls the member back.
 * Order: clear the mobile on other rows, SMS, copy the photo, counters,
 * moderation, welcome mail via SES with a local fallback.
 */
function reg_handler_after_insert(
    int $userId,
    string $password,
    string $emailDb,
    string $nameUtf8,
    string $emailUtf8,
    string $genderDb,
    string $mobile
): void {
    $logsDb = reg_handler_ident(DB_LOGS_DBNAME);

    if ($mobile !== '') {
        reg_handler_best_effort('UPDATE members_datas SET mobile_num = \'\' WHERE mobile_num = ?', 's', $mobile, 'mobile clear');
        reg_handler_best_effort('UPDATE members_datas_hibernated SET mobile_num = \'\' WHERE mobile_num = ?', 's', $mobile, 'mobile hibernated clear');
        $set = db()->prepare('UPDATE members_datas SET mobile_num = ? WHERE id = ?');
        if ($set !== false) {
            $set->bind_param('si', $mobile, $userId);
            if (!$set->execute()) {
                app_log('reg_handler', 'mobile set errno=' . $set->errno);
            }
            $set->close();
        } else {
            app_log('reg_handler', 'mobile set prepare errno=' . db()->errno);
        }
        $smsStmt = db()->prepare('INSERT INTO `' . $logsDb . '`.reg_sms SET msn = ?, msg = \'\', member_id = ?, smsdate = NOW()');
        if ($smsStmt !== false) {
            $smsStmt->bind_param('si', $mobile, $userId);
            if (!$smsStmt->execute()) {
                app_log('reg_handler', 'reg_sms errno=' . $smsStmt->errno);
            }
            $smsStmt->close();
        }
        reg_handler_send_sms($mobile, $password, $emailUtf8);
    }

    reg_handler_move_photo($userId);

    $counterName = $genderDb === to_db_charset('férfi') ? 'members_males' : 'members_females';
    reg_handler_best_effort('UPDATE counters SET counter = counter + 1 WHERE name = ?', 's', $counterName, 'gender counter');

    $mod = db()->prepare("INSERT INTO moderator SET user_id = ?, modify_date = NOW(), mod_type = 'name,about,s_about'");
    if ($mod !== false) {
        $mod->bind_param('i', $userId);
        if (!$mod->execute()) {
            app_log('reg_handler', 'moderator errno=' . $mod->errno);
        }
        $mod->close();
    }

    reg_handler_best_effort('UPDATE members_counters SET subscription_remaining_mails = 0 WHERE id = ?', 'i', $userId, 'mails');
    $abcd = 'D';
    $abcdStmt = db()->prepare('UPDATE members_datas SET abcd = ? WHERE id = ?');
    if ($abcdStmt !== false) {
        $abcdStmt->bind_param('si', $abcd, $userId);
        if (!$abcdStmt->execute()) {
            app_log('reg_handler', 'abcd errno=' . $abcdStmt->errno);
        }
        $abcdStmt->close();
    }

    $mail = reg_welcome_mail(
        random_int(1, 2),
        random_int(1, 12),
        $nameUtf8,
        $emailUtf8,
        $password,
        HEAD_TITLE,
        SITE_URL,
        INFO_MAIL_ADDRESS
    );
    if (!send_site_mail($emailDb, $mail['subject'], $mail['body'], true)) {
        app_log('reg_handler', 'welcome mail failed: ' . $emailDb);
    }
}

/**
 * Egy prepared utasítás, aminek a hibája csak napló. A kérés megy tovább.
 * One prepared statement whose failure is only logged. The request continues.
 */
function reg_handler_best_effort(string $sql, string $type, int|string $value, string $what): void
{
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('reg_handler', $what . ' prepare errno=' . db()->errno);
        return;
    }
    $stmt->bind_param($type, $value);
    if (!$stmt->execute()) {
        app_log('reg_handler', $what . ' errno=' . $stmt->errno);
    }
    $stmt->close();
}

/**
 * SMS a SMS_URL-re: dest, text (urlencode), sender=ducitars.hu. Az URL és a
 * jelszó nem kerül a naplóba. Üres SMS_URL vagy hálózati hiba csak napló.
 * SMS via SMS_URL: dest, text (urlencode), sender=ducitars.hu. The URL and the
 * password are not logged. An empty SMS_URL or a network error is only logged.
 */
function reg_handler_send_sms(string $mobile, string $password, string $email): void
{
    if (SMS_URL === '') {
        app_log('reg_handler', 'sms url empty');
        return;
    }
    $text = reg_strip_accents('A ' . HEAD_TITLE . ' regisztraciohoz tartozo jelszo: ' . $password . ' e-mail: ' . $email);
    $url = SMS_URL . '&dest=' . urlencode($mobile) . '&text=' . urlencode($text) . '&sender=ducitars.hu';
    $ok = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch !== false) {
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 8);
            $ok = curl_exec($ch) !== false;
            curl_close($ch);
        }
    } else {
        $ctx = stream_context_create(array('http' => array('timeout' => 8)));
        $ok = @file_get_contents($url, false, $ctx) !== false;
    }
    if (!$ok) {
        app_log('reg_handler', 'sms call failed: ' . $mobile);
    }
}

/**
 * A négy kész reg_temp fájl másolása a végleges helyre. Itt nincs újraméretezés.
 * A mappa a tag id utolsó két jegye (1234567 -> 67, photos_67).
 * A fájlnév a photos_{NN} INSERT insert_id-ja, például 66666.jpg és
 * 66666_thumb120.jpg, _thumb250.jpg, _thumb400.jpg.
 * Ha a kivágott fájl vagy bármelyik bélyegkép hiányzik, napló és return:
 * a tag ettől még megvan. Sikeres másolás után a temp fájlok törlődnek.
 *
 * Copies the four finished reg_temp files to their final place. No resize here.
 * The directory is the last two digits of the member id (1234567 -> 67, photos_67).
 * The filename is the photos_{NN} INSERT insert_id, for example 66666.jpg and
 * 66666_thumb120.jpg, _thumb250.jpg, _thumb400.jpg.
 * If the cropped file or any thumb is missing, this logs and returns:
 * the member still exists. After a successful copy the temp files are deleted.
 */
function reg_handler_move_photo(int $userId): void
{
    $photo = reg_handler_session_photo_name('photo', null);
    $thumb120 = reg_handler_session_photo_name('photo_thumb120', '120');
    $thumb250 = reg_handler_session_photo_name('photo_thumb250', '250');
    $thumb400 = reg_handler_session_photo_name('photo_thumb400', '400');
    $original = reg_handler_session_photo_name('photo_original', null);
    if ($photo === '' || $thumb120 === '' || $thumb250 === '' || $thumb400 === '') {
        if ($photo !== '' || $original !== '') {
            app_log('reg_handler', 'photo crop missing, member=' . $userId);
        }
        return;
    }
    if (PHOTO_REG_TEMP_DIR === '' || PHOTO_DIR === '') {
        app_log('reg_handler', 'photo dir unset, member=' . $userId);
        return;
    }

    $tempDir = rtrim(PHOTO_REG_TEMP_DIR, '/\\') . DIRECTORY_SEPARATOR;
    $sources = array(
        array($photo, '.jpg'),
        array($thumb120, '_thumb120.jpg'),
        array($thumb250, '_thumb250.jpg'),
        array($thumb400, '_thumb400.jpg'),
    );
    foreach ($sources as $pair) {
        if (!is_file($tempDir . $pair[0])) {
            app_log('reg_handler', 'photo temp missing, member=' . $userId);
            return;
        }
    }

    // A könyvtár és a tábla a tag id utolsó két jegye, nem a fotó insert_id-jáé.
    // The directory and the table are the member id's last two digits, not the photo insert_id's.
    $shard = sprintf('%02d', $userId % 100);
    $photosDb = reg_handler_ident(DB_PHOTOS_DBNAME);
    $table = 'photos_' . $shard;
    $sql = 'INSERT INTO `' . $photosDb . '`.`' . $table . '` SET owner_id = ?, order_id = 1, upload_date = NOW(), description = \'\'';
    $stmt = db()->prepare($sql);
    if ($stmt === false || !$stmt->bind_param('i', $userId) || !$stmt->execute()) {
        if ($stmt !== false) {
            app_log('reg_handler', 'photo insert errno=' . $stmt->errno);
            $stmt->close();
        } else {
            app_log('reg_handler', 'photo insert prepare errno=' . db()->errno);
        }
        return;
    }
    $photoId = (int) $stmt->insert_id;
    $stmt->close();
    if ($photoId < 1) {
        app_log('reg_handler', 'photo insert id missing, member=' . $userId);
        return;
    }

    $dir = rtrim(PHOTO_DIR, '/\\') . DIRECTORY_SEPARATOR . $shard;
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    // Másolás, nem átnevezés: a temp fájl a sikerig megmarad. Félbeszakadt másolásnál
    // a már átmásolt fájlok és a photos sor bent maradnak, a számláló nem nő.
    // Copy, not rename: the temp file stays until success. If a copy fails midway,
    // the photos row and the files already copied remain, and the counters are not incremented.
    foreach ($sources as $pair) {
        if (!@copy($tempDir . $pair[0], $dir . DIRECTORY_SEPARATOR . $photoId . $pair[1])) {
            app_log('reg_handler', 'photo copy failed, member=' . $userId);
            return;
        }
    }
    foreach ($sources as $pair) {
        @unlink($tempDir . $pair[0]);
    }
    if ($original !== '' && $original !== $photo) {
        @unlink($tempDir . $original);
    }

    reg_handler_best_effort('UPDATE counters SET counter = counter + 1 WHERE name = ?', 's', 'photo_num', 'photo_num');
    reg_handler_best_effort('UPDATE counters SET counter = counter + 1 WHERE name = ?', 's', 'photo_users', 'photo_users');
    $mod = db()->prepare('INSERT INTO `' . $photosDb . '`.photo_moderator SET user_id = ?, photo_id = ?, upload_date = NOW()');
    if ($mod !== false) {
        $mod->bind_param('ii', $userId, $photoId);
        if (!$mod->execute()) {
            app_log('reg_handler', 'photo_moderator errno=' . $mod->errno);
        }
        $mod->close();
    }
}

/**
 * Sessionből jövő temp fájlnév. Csak a várt minta mehet tovább, path nélkül.
 * Temp filename from the session. Only the expected pattern is accepted, with no path.
 */
function reg_handler_session_photo_name(string $key, ?string $thumbWidth): string
{
    if (!isset($_SESSION['reg2019']) || !is_array($_SESSION['reg2019']) || !isset($_SESSION['reg2019'][$key])) {
        return '';
    }
    $name = basename((string) $_SESSION['reg2019'][$key]);
    if (!reg_photo_temp_name_ok($name, $thumbWidth)) {
        return '';
    }
    return $name;
}
