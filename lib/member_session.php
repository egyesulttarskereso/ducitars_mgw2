<?php
/**
 * A jelszavas belépés és a login_refresh közös része: a tag betöltése
 * azonosító alapján, majd a PHP session és a login JSON mezők.
 * A sor már UTF-8 (from_db_charset_row), a sessionbe így kerül.
 */

require_once __DIR__ . '/vip_status.php';

/**
 * A login SELECT törzse. A $whereSql fix literál, nem felhasználói input.
 * A $dataTable csak members_datas vagy members_datas_hibernated lehet.
 */
function member_profile_select_sql(string $dataTable, string $whereSql): string
{
    return "SELECT
        m.id AS m_id,
        m.email AS m_email,
        m.status AS m_status,
        m.name AS m_name,
        m.gender AS m_gender,
        m.referrer AS m_referrer,
        md.password_enc AS md_password,
        md.reg_time AS md_reg_time,
        ml.last_login_time AS md_last_login_time,
        md.subscription_time AS md_subscription_time,
        mc.subscription_remaining_mails AS mc_subscription_remaining_mails,
        md.newsletter AS md_newsletter,
        md.edm AS md_edm,
        md.ivr AS md_ivr,
        md.alert_mail AS md_alert_mail,
        md.alert_newbie AS md_alert_newbie,
        md.alert_member_offer AS md_alert_member_offer,
        md.alert_moderation AS md_alert_moderation,
        md.alert_favourite AS md_alert_favourite,
        md.alert_seen_me AS md_alert_seen_me,
        md.alert_new_pic AS md_alert_new_pic,
        md.alert_ask_photo AS md_alert_ask_photo,
        md.alert_mail_counter AS md_alert_mail_counter,
        md.birthday AS md_birthday,
        md.zodiac AS md_zodiac,
        md.has_photo AS md_has_photo,
        md.sexuality AS md_sexuality,
        md.residence2 AS md_residence2,
        md.residence_district AS md_residence_district,
        md.mobile_num AS md_mobile_num,
        md.sexuality_female AS md_sexuality_female,
        md.sexuality_male AS md_sexuality_male,
        md.height AS md_height,
        md.build AS md_build,
        md.children AS md_children,
        md.children_want AS md_children_want,
        md.hair_color AS md_hair_color,
        md.eye_color AS md_eye_color,
        md.marital_status AS md_marital_status,
        md.school AS md_school,
        md.job AS md_job,
        md.job_type AS md_job_type,
        md.humor AS md_humor,
        md.smoking AS md_smoking,
        md.drinking AS md_drinking,
        md.about_me AS md_about_me,
        md.s_about AS md_s_about,
        md.s_residence2 AS md_s_residence2,
        md.s_sexuality_female AS md_s_sexuality_female,
        md.s_sexuality_male AS md_s_sexuality_male,
        md.min_age AS md_min_age,
        md.max_age AS md_max_age,
        md.s_min_age AS md_s_min_age,
        md.s_max_age AS md_s_max_age,
        md.s_min_height AS md_s_min_height,
        md.s_max_height AS md_s_max_height,
        md.s_build AS md_s_build,
        md.s_children AS md_s_children,
        md.s_children_want AS md_s_children_want,
        md.s_zodiac AS md_s_zodiac,
        md.s_hair_color AS md_s_hair_color,
        md.s_eye_color AS md_s_eye_color,
        md.s_marital_status AS md_s_marital_status,
        md.s_school AS md_s_school,
        md.s_job AS md_s_job,
        md.s_job_type AS md_s_job_type,
        md.s_humor AS md_s_humor,
        md.s_smoking AS md_s_smoking,
        md.s_drinking AS md_s_drinking,
        md.s_horoscope AS md_s_horoscope,
        md.visibility AS md_visibility,
        md.adverts AS md_adverts,
        md.floating_ad AS md_floating_ad,
        md.alert_sound AS md_alert_sound,
        md.favourite_book AS md_favourite_book,
        md.favourite_food AS md_favourite_food,
        md.favourite_drink AS md_favourite_drink,
        md.favourite_film AS md_favourite_film,
        md.favourite_music AS md_favourite_music,
        md.favourite_hobby AS md_favourite_hobby,
        md.favourite_actor AS md_favourite_actor,
        md.favourite_picture AS md_favourite_picture,
        md.favourite_place AS md_favourite_place,
        md.favourite_season AS md_favourite_season,
        md.language AS md_language,
        md.interests AS md_interests,
        md.s_language AS md_s_language,
        md.s_interests AS md_s_interests,
        md.diploma_mode AS md_diploma_mode,
        md.pay_diploma_mode AS md_pay_diploma_mode,
        md.pay_vipplus_mode AS md_pay_vipplus_mode,
        EXTRACT(YEAR FROM (FROM_DAYS(TO_DAYS(NOW())-TO_DAYS(md.birthday)))) AS md_age,
        (TO_DAYS(NOW())-TO_DAYS(md.reg_time)) AS md_reg_days_from,
        DAYOFMONTH(md.reg_time)-DAYOFMONTH(NOW()) AS md_reg_days_to,
        c.nev AS c_nev,
        md.appAccountToken AS md_appAccountToken
        FROM members m
        LEFT JOIN {$dataTable} md ON md.id = m.id
        LEFT JOIN members_last_login_time ml ON ml.id = m.id
        LEFT JOIN members_counters mc ON mc.id = m.id
        LEFT JOIN city c ON c.id = md.residence2
        {$whereSql}";
}

/**
 * Élő adatlap azonosító alapján. Törölt és hibernált tag null.
 * A sor UTF-8-ban jön vissza.
 */
function fetch_live_member_by_id(int $memberId): ?array
{
    $sql = member_profile_select_sql(
        'members_datas',
        "WHERE m.id = ? AND m.status <> 'deleted' AND m.status <> 'hibernated'"
    );
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('login', 'member by id prepare fail errno=' . db()->errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        app_log('login', 'member by id select fail errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row || $row['md_reg_time'] === null) {
        return null;
    }
    return from_db_charset_row($row);
}

/**
 * A token egy eszközé, egyszerre egy tagé. Üres tokenre nem fut: a '' a
 * kijelentkezett sorok értéke, egy üres egyezés minden ilyen sort levonna.
 * Előbb a többi tagról kerül le, utána az aktuális tag kapja meg.
 */
function member_push_token_claim(int $memberId, string $pushToken, string $pushTokenPlatform): void
{
    if ($pushToken === '' || $pushTokenPlatform === '') {
        return;
    }
    $empty = '';
    $release = db()->prepare(
        'UPDATE members_datas SET push_token_id = ?, push_token_platform = NULL WHERE push_token_id = ? AND id <> ?'
    );
    $release->bind_param('ssi', $empty, $pushToken, $memberId);
    $release->execute();
    $release->close();

    $save = db()->prepare('UPDATE members_datas SET push_token_id = ?, push_token_platform = ? WHERE id = ?');
    $save->bind_param('ssi', $pushToken, $pushTokenPlatform, $memberId);
    $save->execute();
    $save->close();
}

/**
 * Session mezők és a login válasz törzse, refresh_token nélkül.
 * A sessionnek már futnia kell. A $memberAllData UTF-8.
 *
 * $advanceLastLogin igaz a valódi belépésen: a válasz last_login_time
 * mezője a frissítés előtti érték, utána a sor NOW(). A login_refresh
 * hamisat ad, a members_last_login_time sort nem írja, és a válaszban
 * nincs last_login_time. A megjegyzett session napi első kérése a
 * member_touch_last_login(): az oszlopot írja, a session előző
 * belépését nem.
 *
 * @param array<string, mixed> $memberAllData
 * @return array<string, mixed>
 */
function start_member_session(array $memberAllData, string $remoteAddr, string $pushToken, string $pushTokenPlatform, bool $advanceLastLogin = true): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $memberId = (int) $memberAllData['m_id'];
    $memberId100 = substr((string) $memberId, -2);

    foreach (array('md_s_min_height', 'md_s_max_height') as $numericField) {
        if (!is_numeric($memberAllData[$numericField])) {
            $memberAllData[$numericField] = 0;
        }
    }

    $stmt = db()->prepare(
        'SELECT p.id AS p_id
         FROM ' . DB_PHOTOS_DBNAME . '.photos_' . $memberId100 . ' AS p
         LEFT JOIN ' . DB_PHOTOS_DBNAME . '.photo_moderator AS pm
            ON (p.id = pm.photo_id AND p.owner_id = pm.user_id)
         WHERE p.owner_id = ? AND pm.user_id IS NULL
         ORDER BY p.order_id DESC
         LIMIT 1'
    );
    $stmt->bind_param('i', $memberId);
    $stmt->execute();
    $photoRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $photo = $photoRow
        ? SITE_URL . '/' . PHOTO_URL . '/' . $memberId100 . '/' . $photoRow['p_id'] . '_thumb250.jpg'
        : SITE_URL . NO_IMAGE;

    $stmt = db()->prepare(
        "SELECT t1, t2, t3, t4 FROM ps_test WHERE member_id = ? AND t1 <> '' AND t2 <> '' AND t3 <> '' AND t4 <> ''"
    );
    $stmt->bind_param('i', $memberId);
    $stmt->execute();
    $psRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $myPs = $psRow ? $psRow['t1'] . $psRow['t2'] . $psRow['t3'] . $psRow['t4'] : '';

    $stmt = db()->prepare('SELECT last_login_time FROM members_last_login_time WHERE id = ?');
    $stmt->bind_param('i', $memberId);
    $stmt->execute();
    $lastLoginRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $lastLoginTime = ($lastLoginRow && $lastLoginRow['last_login_time'] !== null)
        ? (string) $lastLoginRow['last_login_time']
        : '';
    if ($advanceLastLogin) {
        if (!$lastLoginRow) {
            $stmt = db()->prepare('INSERT INTO members_last_login_time SET last_login_time = NOW(), id = ?');
            $stmt->bind_param('i', $memberId);
            $stmt->execute();
            $stmt->close();
            $lastLoginTime = date('Y-m-d H:i:s');
        }
        $stmt = db()->prepare('UPDATE members_last_login_time SET last_login_time = NOW() WHERE id = ?');
        $stmt->bind_param('i', $memberId);
        $stmt->execute();
        $stmt->close();
    }

    $residence2ForCity = (int) $memberAllData['md_residence2'];
    $stmt = db()->prepare('SELECT megye, nev FROM city WHERE id = ?');
    $stmt->bind_param('i', $residence2ForCity);
    $stmt->execute();
    $cityRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $_SESSION['sess_megye'] = $cityRow ? from_db_charset($cityRow['megye']) : null;
    $_SESSION['sess_varos'] = $cityRow ? from_db_charset($cityRow['nev']) : null;

    $_SESSION['abcd'] = get_abcd($memberId);
    $_SESSION['last_login_time'] = $lastLoginTime;
    if ($advanceLastLogin) {
        $_SESSION['last_login_day'] = member_last_login_day();
    }
    $_SESSION['sess_member_id'] = $memberId;
    $_SESSION['sess_member_id_100'] = $memberId100;
    if ($remoteAddr !== '') {
        $_SESSION['sess_remote_addr'] = $remoteAddr;
    }
    $_SESSION['sess_member_all_data'] = $memberAllData;
    $_SESSION['sess_member_all_data']['m_status'] = 'active';
    $_SESSION['sess_member_all_data']['ps'] = $myPs;
    $_SESSION['sess_member_all_data']['main_photo'] = $photo;

    $storedSubscription = isset($memberAllData['md_subscription_time']) ? (string) $memberAllData['md_subscription_time'] : null;
    $_SESSION['vipstatus'] = vip_status_session($storedSubscription, vip_status_now());

    $diplomaSchools = array('f&#337;iskola', 'egyetem');
    $_SESSION['diplomas'] = in_array($memberAllData['md_school'], $diplomaSchools, true);

    $_SESSION['sess_referrer'] = ($memberId === 1000000) ? 'ga' : 'pm';

    if ($memberAllData['md_reg_days_to'] <= 0) {
        $_SESSION['sess_member_all_data']['md_reg_days_to'] = 30 + $memberAllData['md_reg_days_to'];
    }

    $stmt = db()->prepare('DELETE FROM users_online_mgw WHERE sess_member_id = ?');
    $stmt->bind_param('i', $memberId);
    $stmt->execute();
    $stmt->close();

    $sessionIdRaw = session_id();
    $sessionIdEnc = legacy_aes_encrypt_hex($sessionIdRaw);
    $nowTs = time();
    $sessSkin = SESS_SKIN;

    $stmt = db()->prepare(
        'INSERT INTO users_online_mgw
            (first_click_time, last_click_time, host, sess_skin, sess_member_id, session_id, session_id_enc, platform)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('iississs', $nowTs, $nowTs, $remoteAddr, $sessSkin, $memberId, $sessionIdRaw, $sessionIdEnc, $pushTokenPlatform);
    $stmt->execute();
    $stmt->close();

    $stmt = db()->prepare('SELECT COUNT(id) AS cnt FROM members_counters WHERE id = ?');
    $stmt->bind_param('i', $memberId);
    $stmt->execute();
    $countersRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ((int) $countersRow['cnt'] === 0) {
        $stmt = db()->prepare('INSERT INTO members_counters (id) VALUES (?)');
        $stmt->bind_param('i', $memberId);
        $stmt->execute();
        $stmt->close();
    }

    if ($pushToken !== '' && $pushTokenPlatform !== '') {
        member_push_token_claim($memberId, $pushToken, $pushTokenPlatform);
    }

    if (empty($_SESSION['sess_member_all_data']['md_appAccountToken'])) {
        $appAccountToken = uuid_secure();
        $_SESSION['sess_member_all_data']['md_appAccountToken'] = $appAccountToken;
        $stmt = db()->prepare('UPDATE members_datas SET appAccountToken = ? WHERE id = ?');
        $stmt->bind_param('si', $appAccountToken, $memberId);
        $stmt->execute();
        $stmt->close();
    }

    $token = session_token_encode(session_id());
    $memberIdEnc = legacy_aes_encrypt_hex((string) $memberId);

    $response = array(
        'success' => true,
        'token' => $token,
        'token_id' => $memberIdEnc,
        'session_token_id' => $sessionIdEnc,
        'user_id' => $memberId,
        'user_name' => $memberAllData['m_name'],
        'photo' => $photo,
        'vip_status' => $_SESSION['vipstatus'],
        'app_account_token' => $_SESSION['sess_member_all_data']['md_appAccountToken'],
    );
    if ($advanceLastLogin) {
        $response['last_login_time'] = $lastLoginTime;
    }
    return $response;
}

/** Europe/Budapest naptári nap. A members_last_login_time ehhez a naphoz igazodik. */
function member_last_login_day(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Y-m-d');
}

/** Igaz, ha ezen a sessionön ma még nem néztük meg az oszlopot. */
function member_last_login_due(?string $storedDay, string $today): bool
{
    return $storedDay !== $today;
}

function member_last_login_advance_sql(): string
{
    return "UPDATE members_last_login_time SET last_login_time = NOW() "
        . "WHERE id = ? AND (last_login_time < CURDATE() OR last_login_time = '0000-00-00 00:00:00')";
}

function member_last_login_find_sql(): string
{
    return 'SELECT id FROM members_last_login_time WHERE id = ?';
}

function member_last_login_insert_sql(): string
{
    return 'INSERT INTO members_last_login_time SET last_login_time = NOW(), id = ?';
}

/**
 * A megjegyzett session első kérése egy új naptári napon. Az oszlop NOW()
 * lesz, ha a tárolt nap korábbi. A régi sessionben nincs last_login_day:
 * az nem hiba, és a választ nem töri el. A $_SESSION['last_login_time']
 * marad a jelszavas belépés előtti érték. Hiba esetén a kérés megy tovább,
 * a jelző nem áll be, a következő kérés újrapróbálja.
 */
function member_touch_last_login(int $memberId): void
{
    if ($memberId < 1 || session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    try {
        $today = member_last_login_day();
        $stored = $_SESSION['last_login_day'] ?? null;
        if (!member_last_login_due(is_string($stored) ? $stored : null, $today)) {
            return;
        }
        if (!member_last_login_write($memberId)) {
            return;
        }
        $_SESSION['last_login_day'] = $today;
    } catch (Throwable $e) {
        app_log('login', 'last_login touch member=' . $memberId);
    }
}

function member_last_login_write(int $memberId): bool
{
    $stmt = db()->prepare(member_last_login_advance_sql());
    if ($stmt === false) {
        app_log('login', 'last_login advance prepare errno=' . db()->errno . ' member=' . $memberId);
        return false;
    }
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        app_log('login', 'last_login advance exec errno=' . $errno . ' member=' . $memberId);
        return false;
    }
    $changed = $stmt->affected_rows;
    $stmt->close();
    if ($changed > 0) {
        return true;
    }

    $stmt = db()->prepare(member_last_login_find_sql());
    if ($stmt === false) {
        app_log('login', 'last_login find prepare errno=' . db()->errno . ' member=' . $memberId);
        return false;
    }
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        app_log('login', 'last_login find exec errno=' . $errno . ' member=' . $memberId);
        return false;
    }
    $found = $stmt->get_result();
    $existing = $found === false ? false : $found->fetch_assoc();
    $stmt->close();
    if ($found === false) {
        app_log('login', 'last_login find result member=' . $memberId);
        return false;
    }
    if ($existing) {
        return true;
    }

    $stmt = db()->prepare(member_last_login_insert_sql());
    if ($stmt === false) {
        app_log('login', 'last_login insert prepare errno=' . db()->errno . ' member=' . $memberId);
        return false;
    }
    $stmt->bind_param('i', $memberId);
    $ok = $stmt->execute();
    $errno = $stmt->errno;
    $stmt->close();
    if ($ok || $errno === 1062) {
        return true;
    }
    app_log('login', 'last_login insert exec errno=' . $errno . ' member=' . $memberId);
    return false;
}
