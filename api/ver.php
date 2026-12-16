<?php
/**
 * POST /ver
 * Headers: X-API-KEY (required)
 * Body (JSON vagy x-www-form-urlencoded): { version, platform }
 * Response 200: { success: true }
 *   — az app build-je eléri a platform minimumát (egyenlő vagy újabb)
 * Response 400: { success: false, error: "ERROR_UPDATE_REQUIRED" }
 *   — az app régebbi, a kliens áruházi frissítést követel
 * Response 400: { success: false, error: "..." } — hibás bemenet
 * Response 401: { success: false, error: "Érvénytelen API kulcs" }
 *
 * Az app indulásakor ezt hívja meg először, bejelentkezés nélkül.
 * Nincs session, nincs adatbázis. A minimumok a config.inc.php
 * MIN_APP_VERSION_IOS / MIN_APP_VERSION_ANDROID konstansai.
 *
 * Called first when the app starts, with no login. No session and no
 * database. The floors are MIN_APP_VERSION_IOS and MIN_APP_VERSION_ANDROID
 * in config.inc.php. version is a positive integer build number, at most
 * 7 digits, not a dotted semver string. platform is ios or android.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('ver');

require_api_key();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$raw = file_get_contents('php://input');
$json = json_decode($raw, true);
if (!is_array($json)) {
    $json = null;
}

/**
 * JSON törzs, ennek hiányában űrlapmező. A hiányzó kulcs null.
 * JSON body, or a form field when the body is not JSON. A missing key is null.
 */
function ver_input(?array $json, string $key): mixed
{
    if (is_array($json) && array_key_exists($key, $json)) {
        return $json[$key];
    }
    return array_key_exists($key, $_POST) ? $_POST[$key] : null;
}

$versionRaw = ver_input($json, 'version');
$platformRaw = ver_input($json, 'platform');

if ($versionRaw === null || $versionRaw === '' || is_bool($versionRaw) || is_array($versionRaw)) {
    json_response(array('success' => false, 'error' => 'Verziószám szükséges'), 400);
}

if (is_int($versionRaw)) {
    $versionString = (string) $versionRaw;
} elseif (is_string($versionRaw)) {
    $versionString = trim($versionRaw);
} else {
    $versionString = '';
}

// Pozitív egész, legfeljebb 7 számjegy. Build-szám, nem szemver.
// A positive integer, at most 7 digits. A build number, not a semver string.
if (!preg_match('/^[1-9][0-9]{0,6}$/', $versionString)) {
    json_response(array('success' => false, 'error' => 'Érvénytelen verziószám'), 400);
}
$version = (int) $versionString;

if ($platformRaw === null || $platformRaw === '' || is_bool($platformRaw) || is_array($platformRaw)) {
    json_response(array('success' => false, 'error' => 'Platform szükséges'), 400);
}
if (!is_string($platformRaw)) {
    json_response(array('success' => false, 'error' => 'Érvénytelen platform'), 400);
}

$platform = strtolower(trim($platformRaw));
if (!in_array($platform, array('ios', 'android'), true)) {
    json_response(array('success' => false, 'error' => 'Érvénytelen platform'), 400);
}

$minVersion = $platform === 'ios' ? MIN_APP_VERSION_IOS : MIN_APP_VERSION_ANDROID;
if ($version < $minVersion) {
    json_response(array('success' => false, 'error' => 'ERROR_UPDATE_REQUIRED'), 400);
}

json_response(array('success' => true));
