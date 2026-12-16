<?php
/**
 * Tisztán konfigurációs fájl: betölti a .env-et, és definiálja a projekt
 * összes konfigurációs konstansát. Nem tartalmaz általános felhasználású
 * függvényeket — azok a library.inc.php-ban vannak.
 *
 * Target: PHP 8.5 + MariaDB (lásd .cursor/rules/php-environment.mdc).
 * See AUTH.md for the full authentication scheme.
 */

/**
 * Egyszerű .env parser (nincs külső függőség). Csak a config betöltéséhez
 * szükséges, ezért marad itt, nem a library.inc.php-ban.
 */
function load_env(string $path): void
{
    if (!file_exists($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '#') === 0) {
            continue;
        }
        $parts = explode('=', $line, 2);
        $key = trim($parts[0]);
        $value = isset($parts[1]) ? trim($parts[1]) : '';
        // A folyamatban már beállított változót nem írjuk felül. A CLI-tesztek
        // putenv()-vel adnak tesztkulcsot, mielőtt ez a fájl betöltődne; a
        // szerver .env-je különben felülírná őket.
        if ($key === '' || getenv($key) !== false) {
            continue;
        }
        putenv($key . '=' . $value);
    }
}

load_env(__DIR__ . '/.env');

define('API_KEY', getenv('API_KEY') ? getenv('API_KEY') : '');
// SESSION_ENC_KEY: X-USER-AUTH token AES-256-GCM kulcsa (lásd lib/session_token.php).
// A GCM natívan hitelesített (nincs szükség külön SESSION_MAC_KEY-re, mint
// a korábbi, PHP 5.6 célból eredő AES-256-CBC+HMAC megoldásban).
define('SESSION_ENC_KEY', getenv('SESSION_ENC_KEY') ? getenv('SESSION_ENC_KEY') : '');
define('DB_HOST', getenv('DB_HOST') ? getenv('DB_HOST') : 'localhost');
define('DB_NAME', getenv('DB_NAME') ? getenv('DB_NAME') : '');
define('DB_USER', getenv('DB_USER') ? getenv('DB_USER') : '');
define('DB_PASS', getenv('DB_PASS') ? getenv('DB_PASS') : '');

/**
 * Egyetlen olvasási replika (slave) — a legacy kódban még db2/db3 néven volt
 * (két külön slave), de a valóságban már csak egy slave létezik. Ide csak
 * ÍRÁS NÉLKÜLI, "nehezebb" lekérdezések mehetnek — lásd
 * .cursor/rules/db-read-write-routing.mdc a döntési szabályért.
 *
 * Ha a DB_SLAVE_* env kulcsok nincsenek kitöltve, visszaesünk a master
 * kapcsolati adatokra (így lokális/dev környezetben slave-config nélkül is
 * működik minden). A db($use_slave = true) emellett futásidőben is
 * automatikusan a masterre esik vissza, ha a slave-hez való kapcsolódás
 * meghibásodna (lásd library.inc.php db()) — a slave csak optimalizáció,
 * sosem szabad miatta elérhetetlenné válnia egy endpointnak.
 *
 * DB_SLAVE_ENABLED=false: a slave ki van kapcsolva, db(true) a mastert
 * adja, és nem is próbál kapcsolódni. Üres vagy más érték: bekapcsolva.
 */
$slaveEnabled = getenv('DB_SLAVE_ENABLED');
define(
    'DB_SLAVE_ENABLED',
    !is_string($slaveEnabled) || !in_array(strtolower(trim($slaveEnabled)), array('0', 'false', 'no', 'off'), true)
);
define('DB_SLAVE_HOST', getenv('DB_SLAVE_HOST') ? getenv('DB_SLAVE_HOST') : DB_HOST);
define('DB_SLAVE_NAME', getenv('DB_SLAVE_NAME') ? getenv('DB_SLAVE_NAME') : DB_NAME);
define('DB_SLAVE_USER', getenv('DB_SLAVE_USER') ? getenv('DB_SLAVE_USER') : DB_USER);
define('DB_SLAVE_PASS', getenv('DB_SLAVE_PASS') ? getenv('DB_SLAVE_PASS') : DB_PASS);

/**
 * ⚠️ TUDATOSAN VÁLLALT SECURITY DEBT (felhasználói döntés, nem az AI
 * javaslata): a members_datas.password_enc oszlop MySQL AES_ENCRYPT()-tel
 * (reverzibilis titkosítás, NEM hash) van tárolva. Ez ütközik a
 * security-standards.mdc szabállyal (password_hash()/verify() lenne az
 * elvárt), de a jelszavakat más, még nem migrált endpointok is használják
 * ugyanígy, ezért most NEM váltunk password_hash()-re — ezt egy külön,
 * jövőbeli feladatként kell elvégezni (batch-migráció: AES_PASSWD-vel
 * visszafejtve + password_hash()-elve egy új oszlopba, a régi password_enc
 * érintése/törlése nélkül, hogy a legacy www.ducitars.hu tovább működjön).
 * Lásd AUTH.md.
 *
 * AES_PASSWD: a "fő config"-ból (../www3/config.inc.php) származó titkos
 * kulcs — PLACEHOLDER, amíg a valós értéket meg nem kapjuk.
 */
define('AES_PASSWD', getenv('AES_PASSWD') ? getenv('AES_PASSWD') : '');

/**
 * Legacy shard/logikai adatbázisnevek (a "fő config"-ból, ../www3/config.inc.php).
 * PLACEHOLDER-ek: amíg a valós értékeket meg nem kapjuk, mind a DB_NAME-re
 * (a fő adatbázisra) esnek vissza — ez a legacy rendszerben gyakran így is
 * volt (logikailag külön névvel hivatkozott, de fizikailag ugyanaz a DB).
 */
define('DB_PHOTOS_DBNAME', getenv('DB_PHOTOS_DBNAME') ? getenv('DB_PHOTOS_DBNAME') : 'ducitars_photos');
define('DB_MAIL_DBNAME', getenv('DB_MAIL_DBNAME') ? getenv('DB_MAIL_DBNAME') : 'ducitars_mail');
define('DB_CONTACTS_DBNAME', getenv('DB_CONTACTS_DBNAME') ? getenv('DB_CONTACTS_DBNAME') : 'ducitars_contacts');
define('DB_LOGS_DBNAME', getenv('DB_LOGS_DBNAME') ? getenv('DB_LOGS_DBNAME') : 'ducitars_logs');
define('DB_DISTANCES_DBNAME', getenv('DB_DISTANCES_DBNAME') ? getenv('DB_DISTANCES_DBNAME') : 'parom_distances');
// "Régi táblák" adatbázisa (pl. valamilyen archivált/legacy tábla-készlet,
// külön DB-ben — konkrét felhasználási helyet még nem ismerünk, ide csak
// felvesszük, hogy amikor egy jövőbeli migrált script hivatkozik rá, már
// definiálva legyen).
define('DB_OLD_TABLES_DBNAME', getenv('DB_OLD_TABLES_DBNAME') ? getenv('DB_OLD_TABLES_DBNAME') : 'ducitars_old_tables');

/**
 * Egyéb legacy konfig-értékek (fotó URL, "nincs kép" placeholder, skin,
 * site cím) — PLACEHOLDER-ek, amíg a valós "fő config" meg nem érkezik.
 */
define('SITE_URL', getenv('SITE_URL') ? getenv('SITE_URL') : 'https://www.ducitars.hu');
define('PHOTO_URL', getenv('PHOTO_URL') ? getenv('PHOTO_URL') : 'photos');
define('NO_IMAGE', getenv('NO_IMAGE') ? getenv('NO_IMAGE') : '/images/no_image.jpg');
define('SESS_SKIN', getenv('SESS_SKIN') ? getenv('SESS_SKIN') : 'ducitars');

/**
 * Refresh token élettartama másodpercben. Minden sikeres login_refresh
 * új tokent ad, a lejárat a kiadás pillanatától számít.
 */
define('REFRESH_TOKEN_TTL', 30 * 24 * 60 * 60);
define('HEAD_TITLE', getenv('HEAD_TITLE') ? getenv('HEAD_TITLE') : 'Ducitárs.hu');

/**
 * Regisztrációs fotó ideiglenes könyvtára (abszolút útvonal a szerveren).
 * Üresen a fotófeltöltés nem ír fájlt, JSON hibát ad.
 */
define('PHOTO_REG_TEMP_DIR', getenv('PHOTO_REG_TEMP_DIR') !== false ? (string) getenv('PHOTO_REG_TEMP_DIR') : '');

/**
 * Végleges fotókönyvtár gyökere. A regisztráció ide írja a
 * {tag utolsó két jegye}/{photos insert_id}.jpg, _thumb120.jpg,
 * _thumb250.jpg és _thumb400.jpg fájlokat. A bélyegképek a reg_temp-ben készülnek.
 */
define('PHOTO_DIR', getenv('PHOTO_DIR') !== false ? (string) getenv('PHOTO_DIR') : '');

/**
 * Üzenetekhez csatolt fájlok könyvtára (abszolút útvonal a szerveren).
 */
define('ATTACHE_DIR', getenv('ATTACHE_DIR') !== false ? (string) getenv('ATTACHE_DIR') : '');

/**
 * Regisztrációs SMS gateway. A teljes URL query-vel; a kód hozzáfűzi a
 * dest, text és sender paramétereket. Üresen nincs SMS.
 */
define('SMS_URL', getenv('SMS_URL') !== false ? (string) getenv('SMS_URL') : '');

/**
 * Egy SMS ára forintban. A profil ezt adja vissza, a küldés ennyit von le
 * a pénztárcából. Üres vagy nem szám: 50, a korábbi fix levonás.
 */
define(
    'SMS_PRICE',
    is_string(getenv('SMS_PRICE')) && ctype_digit((string) getenv('SMS_PRICE'))
        ? (int) getenv('SMS_PRICE')
        : 50
);

/**
 * Ismerkedő hívás. Az emelt díjas szám, amit a néző tárcsáz, a bruttó
 * percdíj forintban, és a szolgáltatáshoz tartozó ügyfélszolgálat.
 * Üres vagy hibás érték: a weboldal jelenlegi számai.
 */
$ivrNumber = getenv('IVR_NUMBER');
define('IVR_NUMBER', is_string($ivrNumber) && trim($ivrNumber) !== '' ? trim($ivrNumber) : '06-90-602-560');
define(
    'IVR_PRICE',
    is_string(getenv('IVR_PRICE')) && ctype_digit((string) getenv('IVR_PRICE'))
        ? (int) getenv('IVR_PRICE')
        : 305
);
$ivrSupport = getenv('IVR_SUPPORT_NUMBER');
define(
    'IVR_SUPPORT_NUMBER',
    is_string($ivrSupport) && trim($ivrSupport) !== '' ? trim($ivrSupport) : '06-1-455-7284'
);

/** Ügyfélszolgálati cím a levelek szövegében. A feladó a NOREPLY_MAIL_ADDRESS. */
define('INFO_MAIL_ADDRESS', getenv('INFO_MAIL_ADDRESS') ? getenv('INFO_MAIL_ADDRESS') : 'info@ducitars.hu');

/** Feladó cím a kimenő levelekhez. */
define('NOREPLY_MAIL_ADDRESS', getenv('NOREPLY_MAIL_ADDRESS') ? getenv('NOREPLY_MAIL_ADDRESS') : 'noreply@ducitars.hu');

/**
 * Amazon SES általános kapcsoló. Csak a "true" engedélyezi (kis- és
 * nagybetű mindegy). false, üres vagy hiányzó érték mellett a
 * send_site_mail() akkor sem hívja a SES-t, ha a hívó kéri.
 */
$amazonSes = getenv('AMAZON_SES');
define('AMAZON_SES', is_string($amazonSes) && strtolower(trim($amazonSes)) === 'true');

/**
 * Amazon SES SMTP. A hívó script a send_site_mail() $useSes argumentumával
 * kéri a SES-t, de csak ha AMAZON_SES igaz. Üres kulcsnál a SES próba
 * sikertelen, és a küldés a helyi sendmailre esik vissza.
 */
define('AMAZON_SES_SMTP_SERVER', getenv('AMAZON_SES_SMTP_SERVER') !== false ? (string) getenv('AMAZON_SES_SMTP_SERVER') : '');
define('AMAZON_SES_SMTP_PORT', getenv('AMAZON_SES_SMTP_PORT') !== false ? (string) getenv('AMAZON_SES_SMTP_PORT') : '');
define('AMAZON_SES_USERNAME', getenv('AMAZON_SES_USERNAME') !== false ? (string) getenv('AMAZON_SES_USERNAME') : '');
define('AMAZON_SES_PW', getenv('AMAZON_SES_PW') !== false ? (string) getenv('AMAZON_SES_PW') : '');

/**
 * Kötelező minimum app-build platformonként (POST /ver). Ha a kliens ennél
 * kisebb version-t küld, a válasz ERROR_UPDATE_REQUIRED, és az app
 * frissítést követel az áruházban. A számok placeholder-ek — emeld, amikor
 * egy minimum verziót tényleg kötelezővé kell tenni.
 * Env: MIN_APP_VERSION_IOS, MIN_APP_VERSION_ANDROID (pozitív egész).
 */
$minAppVersionIos = getenv('MIN_APP_VERSION_IOS');
$minAppVersionAndroid = getenv('MIN_APP_VERSION_ANDROID');
define(
    'MIN_APP_VERSION_IOS',
    (is_string($minAppVersionIos) && ctype_digit($minAppVersionIos)) ? (int) $minAppVersionIos : 1
);
define(
    'MIN_APP_VERSION_ANDROID',
    (is_string($minAppVersionAndroid) && ctype_digit($minAppVersionAndroid)) ? (int) $minAppVersionAndroid : 1
);

/**
 * Fejlesztés alatti /admin felület (HTTP Basic Auth). Sima szöveg, ugyanúgy
 * mint a DB_PASS. Üres jelszónál a felület 401-et ad.
 */
define('ADMIN_USER', getenv('ADMIN_USER') !== false ? (string) getenv('ADMIN_USER') : '');
define('ADMIN_PASSWORD', getenv('ADMIN_PASSWORD') !== false ? (string) getenv('ADMIN_PASSWORD') : '');

/**
 * CORS profil. development és staging minden biztonságos Origint
 * tükröz. Hiányzó vagy ismeretlen érték production: csak a pontos lista.
 */
$appEnv = getenv('APP_ENV');
$appEnv = is_string($appEnv) ? strtolower(trim($appEnv)) : '';
if (!in_array($appEnv, array('development', 'staging', 'production'), true)) {
    $appEnv = 'production';
}
define('APP_ENV', $appEnv);

/** production pontos Origin listája. Üresen productionben egy origin sem tükröződik. */
define('CORS_ALLOWED_ORIGINS', getenv('CORS_ALLOWED_ORIGINS') !== false ? (string) getenv('CORS_ALLOWED_ORIGINS') : '');

/**
 * Régebbi suffix lista. A development/staging profil már nem használja:
 * ott minden szabályos Origin engedett. A konstans megmarad, hogy a
 * meglévő .env sor ne legyen ismeretlen.
 */
define('CORS_ORIGIN_SUFFIXES', getenv('CORS_ORIGIN_SUFFIXES') !== false ? (string) getenv('CORS_ORIGIN_SUFFIXES') : '');

/**
 * FCM HTTP v1 service account JSON abszolút útja (ducitars). A fájl nincs
 * a repóban. Üresen a kód a secrets/ducitars-fcm.json fájlt próbálja.
 */
$fcmAccount = getenv('FCM_SERVICE_ACCOUNT_JSON');
define('FCM_SERVICE_ACCOUNT_JSON', is_string($fcmAccount) ? $fcmAccount : '');

/**
 * GA4 Measurement Protocol a Firebase app streamre. Android és iOS külön
 * adatfolyam: üres app id vagy titok mellett az adott platform nem küld.
 * GA4_DEBUG true, 1, yes vagy on: a debug végpont, a validációs hiba naplózódik.
 */
$ga4AndroidApp = getenv('GA4_FIREBASE_APP_ID_ANDROID');
$ga4IosApp = getenv('GA4_FIREBASE_APP_ID_IOS');
$ga4AndroidSecret = getenv('GA4_API_SECRET_ANDROID');
$ga4IosSecret = getenv('GA4_API_SECRET_IOS');
$ga4Debug = getenv('GA4_DEBUG');
define('GA4_FIREBASE_APP_ID_ANDROID', is_string($ga4AndroidApp) ? trim($ga4AndroidApp) : '');
define('GA4_FIREBASE_APP_ID_IOS', is_string($ga4IosApp) ? trim($ga4IosApp) : '');
define('GA4_API_SECRET_ANDROID', is_string($ga4AndroidSecret) ? trim($ga4AndroidSecret) : '');
define('GA4_API_SECRET_IOS', is_string($ga4IosSecret) ? trim($ga4IosSecret) : '');
define(
    'GA4_DEBUG',
    is_string($ga4Debug) && in_array(strtolower(trim($ga4Debug)), array('1', 'true', 'yes', 'on'), true)
);

/**
 * Google Play előfizetés. A JSON a ducitars mgw2-play service account.
 * Üres útnál a kód a secrets/ducitars-play.json fájlt keresi.
 * A PLAY_RTDN_TOKEN a Pub/Sub push URL titka. Üresen a fogadó minden
 * hívást elutasít.
 */
$playAccount = getenv('PLAY_SERVICE_ACCOUNT_JSON');
define('PLAY_SERVICE_ACCOUNT_JSON', is_string($playAccount) ? $playAccount : '');
$playRtdn = getenv('PLAY_RTDN_TOKEN');
define('PLAY_RTDN_TOKEN', is_string($playRtdn) ? $playRtdn : '');
$playPackage = getenv('PLAY_PACKAGE_NAME');
define('PLAY_PACKAGE_NAME', is_string($playPackage) ? trim($playPackage) : '');

/**
 * App Store előfizetés. Az APPLE_SHARED_SECRET az app-specific shared secret.
 * Üresen a POST /apple_ipn és a POST /apple_ipn_sandbox minden hívást elutasít.
 * A 2-es értesítést az Apple aláírása hitelesíti, a titok akkor is kell.
 */
$appleSecret = getenv('APPLE_SHARED_SECRET');
define('APPLE_SHARED_SECRET', is_string($appleSecret) ? $appleSecret : '');
$appleBundle = getenv('APPLE_BUNDLE_ID');
define('APPLE_BUNDLE_ID', is_string($appleBundle) ? trim($appleBundle) : '');

/**
 * App Store Server API. A .p8 privát kulcs a secrets mappában marad.
 * Üres azonosítónál a Store API hívás nem indul. Üres vagy relatív út
 * a mgw2 gyökeréhez képest értendő
 * (secrets/SubscriptionKey_<KEY_ID>.p8), nem a munkakönyvtárhoz.
 */
$appleIssuer = getenv('APPLE_IAP_ISSUER_ID');
$appleKeyId = getenv('APPLE_IAP_KEY_ID');
$appleKeyFile = getenv('APPLE_IAP_KEY_FILE');
define('APPLE_IAP_ISSUER_ID', is_string($appleIssuer) ? trim($appleIssuer) : '');
define('APPLE_IAP_KEY_ID', is_string($appleKeyId) ? trim($appleKeyId) : '');
define('APPLE_IAP_KEY_FILE', is_string($appleKeyFile) ? $appleKeyFile : '');

/**
 * Bemutatkozás-segítő (POST /reg_ai_bio és POST /profile_ai_bio).
 * A kulcs csak a szerveren van. Üres modellnév helyett a 3.1 lite megy.
 */
$geminiModel = getenv('GEMINI_HELPER_MODEL');
$geminiFallback = getenv('GEMINI_HELPER_MODEL_FALLBACK');
define('GEMINI_API_KEY', getenv('GEMINI_API_KEY') !== false ? (string) getenv('GEMINI_API_KEY') : '');
define('GEMINI_HELPER_MODEL', is_string($geminiModel) && trim($geminiModel) !== '' ? $geminiModel : 'gemini-3.1-flash-lite');
define('GEMINI_HELPER_MODEL_FALLBACK', is_string($geminiFallback) ? $geminiFallback : 'gemini-3.5-flash-lite');

/**
 * Üzenetküldés. A listák vesszővel vannak: hónap-nap minden évben, vagy
 * év-hónap-nap csak azon a napon. A tempó a webes tízes szorzó utáni szám.
 */
$mailMax = getenv('MAIL_MAX_LENGTH');
define('MAIL_MAX_LENGTH', is_string($mailMax) && ctype_digit($mailMax) ? (int) $mailMax : 20000);
$mailAlertHours = getenv('MAIL_LAST_ALERT_HOURS');
define('MAIL_LAST_ALERT_HOURS', is_string($mailAlertHours) && ctype_digit($mailAlertHours) ? (int) $mailAlertHours : 8);
$spamAlert = getenv('SPAM_ALERT_EMAIL');
define('SPAM_ALERT_EMAIL', is_string($spamAlert) && trim($spamAlert) !== '' ? trim($spamAlert) : 'amor@ducitars.hu');
$mailFree = getenv('MAIL_FREE_DAYS');
define('MAIL_FREE_DAYS', is_string($mailFree) && trim($mailFree) !== '' ? trim($mailFree) : '12-24');
$mailAction = getenv('MAIL_ACTION_DAYS');
define('MAIL_ACTION_DAYS', is_string($mailAction) && trim($mailAction) !== '' ? trim($mailAction) : '02-13,02-14,03-15,11-11,12-24,12-25,12-26');
$mailExempt = getenv('MAIL_RATE_EXEMPT_USERS');
define('MAIL_RATE_EXEMPT_USERS', is_string($mailExempt) ? trim($mailExempt) : '');
$mailL10 = getenv('MAIL_LIMIT_10MIN');
define('MAIL_LIMIT_10MIN', is_string($mailL10) && ctype_digit($mailL10) ? (int) $mailL10 : 300);
$mailL24 = getenv('MAIL_LIMIT_24H');
define('MAIL_LIMIT_24H', is_string($mailL24) && ctype_digit($mailL24) ? (int) $mailL24 : 2000);
$mailA10 = getenv('MAIL_LIMIT_ACTION_10MIN');
define('MAIL_LIMIT_ACTION_10MIN', is_string($mailA10) && ctype_digit($mailA10) ? (int) $mailA10 : 500);
$mailA24 = getenv('MAIL_LIMIT_ACTION_24H');
define('MAIL_LIMIT_ACTION_24H', is_string($mailA24) && ctype_digit($mailA24) ? (int) $mailA24 : 5000);
$mailC10 = getenv('MAIL_LIMIT_COUPON_10MIN');
define('MAIL_LIMIT_COUPON_10MIN', is_string($mailC10) && ctype_digit($mailC10) ? (int) $mailC10 : 20);
$mailC24 = getenv('MAIL_LIMIT_COUPON_24H');
define('MAIL_LIMIT_COUPON_24H', is_string($mailC24) && ctype_digit($mailC24) ? (int) $mailC24 : 200);
$mailN10 = getenv('MAIL_LIMIT_NEW_PAID_10MIN');
define('MAIL_LIMIT_NEW_PAID_10MIN', is_string($mailN10) && ctype_digit($mailN10) ? (int) $mailN10 : 50);
$mailN24 = getenv('MAIL_LIMIT_NEW_PAID_24H');
define('MAIL_LIMIT_NEW_PAID_24H', is_string($mailN24) && ctype_digit($mailN24) ? (int) $mailN24 : 500);
$mailTest = getenv('MAIL_TEST_KEYWORDS');
if (!is_string($mailTest) || trim($mailTest) === '') {
    $mailTestOn = true;
} else {
    $mailTestOn = !in_array(strtolower(trim($mailTest)), array('0', 'false', 'no', 'off'), true);
}
define('MAIL_TEST_KEYWORDS', $mailTestOn);
