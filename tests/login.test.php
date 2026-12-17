<?php
/**
 * Önálló (framework nélküli) teszt a login.php input-validációs / API-key /
 * rate-limit rétegére. Valós MySQL-kapcsolat NEM szükséges — a legtöbb
 * tesztelt eset a db() hívás előtt tér vissza a scriptből; a rate-limit
 * tesztek (amik túljutnak a validáción) egy minimális stub mysqli-t
 * használnak (lásd tests/fixtures/login_request.php), ami mindig "nincs
 * találat"-ot szimulál, így biztonságosan 401-re futnak ki.
 *
 * A valódi (nem stub-bal szimulált) DB-üzleti logikát (sikeres bejelentkezés
 * helyes hitelesítő adatokkal, hibernált tag reaktiválása, newbie-queue,
 * stb.) EZ a teszt NEM fedi le — egy ehhez elég részletes mock aránytalanul
 * nagy erőfeszítés lenne, és nem is validálná a valós SQL-t/oszlopneveket a
 * valódi séma ellen. Lásd a fájl végén a manuális tesztlépéseket.
 *
 * Futtatás: php tests/login.test.php
 * Kilépési kód: 0 = minden PASS, 1 = van FAIL.
 */

$php_bin = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/login_request.php';
$failures = 0;

// Tiszta lappal induljunk — töröljük a rate-limit ÉS a lockout ideiglenes
// fájlokat, hogy a teszt ismételt futtatásai ne zavarják egymást. A
// login_lockout_*() SZÁNDÉKOSAN nem évül el időben (lásd library.inc.php),
// ezért ezt is törölni kell minden futás elején, különben egy korábbi
// futásból megmaradt zárolás hamis FAIL-t adna.
$rateLimitDir = sys_get_temp_dir() . '/mgw2_ratelimit';
if (is_dir($rateLimitDir)) {
    foreach (glob($rateLimitDir . '/*.json') as $f) {
        @unlink($f);
    }
}
$lockoutDir = sys_get_temp_dir() . '/mgw2_lockout';
if (is_dir($lockoutDir)) {
    foreach (glob($lockoutDir . '/*.json') as $f) {
        @unlink($f);
    }
}

function run_login($php_bin, $fixture, $envOverrides, $bodyJson)
{
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    if ($bodyJson !== '') {
        $envOverrides = array_merge($envOverrides, array('TEST_BODY' => $bodyJson));
    }
    $env = array_merge($_ENV, getenv() ?: array(), $envOverrides);
    $proc = proc_open(escapeshellarg($php_bin) . ' ' . escapeshellarg($fixture), $descriptors, $pipes, null, $env);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    return array('stdout' => $stdout, 'stderr' => $stderr);
}

function check($label, $condition, &$failures, $detail = '')
{
    if ($condition) {
        echo "PASS: $label\n";
    } else {
        echo "FAIL: $label" . ($detail !== '' ? " ($detail)" : '') . "\n";
        $failures++;
    }
}

function assert_error($php_bin, $fixture, $label, $envOverrides, $stdinBody, $expectedError, &$failures)
{
    $r = run_login($php_bin, $fixture, $envOverrides, $stdinBody);
    $json = json_decode(trim($r['stdout']), true);
    check(
        $label,
        is_array($json) && isset($json['success']) && $json['success'] === false && isset($json['error']) && $json['error'] === $expectedError,
        $failures,
        'stdout=' . $r['stdout'] . ' stderr=' . $r['stderr']
    );
}

// --- 1. Hiányzó X-API-KEY -> 401 ---
assert_error(
    $php_bin, $fixture, 'hianyzo X-API-KEY eseten "Érvénytelen API kulcs"',
    array('TEST_API_KEY' => '', 'TEST_REMOTE_ADDR' => '203.0.113.11'),
    '{}',
    'Érvénytelen API kulcs',
    $failures
);

// --- 2. Nem POST metodus -> 405 ---
assert_error(
    $php_bin, $fixture, 'GET metodus eseten "Nem engedélyezett metódus"',
    array('TEST_API_KEY' => 'test-api-key-123', 'TEST_METHOD' => 'GET', 'TEST_REMOTE_ADDR' => '203.0.113.12'),
    '',
    'Nem engedélyezett metódus',
    $failures
);

// --- 3. Hianyzo email/jelszo -> 400 ---
assert_error(
    $php_bin, $fixture, 'hianyzo email/jelszo eseten "Email es jelszo szukseges"',
    array('TEST_API_KEY' => 'test-api-key-123', 'TEST_REMOTE_ADDR' => '203.0.113.13'),
    json_encode(array('email' => '', 'password' => '')),
    'Email és jelszó szükséges',
    $failures
);

// --- 4. Ervenytelen email formatum -> 400 ---
assert_error(
    $php_bin, $fixture, 'ervenytelen email formatum eseten "Ervenytelen email formatum"',
    array('TEST_API_KEY' => 'test-api-key-123', 'TEST_REMOTE_ADDR' => '203.0.113.14'),
    json_encode(array('email' => 'nemvalidemail', 'password' => 'valami')),
    'Érvénytelen email formátum',
    $failures
);

// --- 5. Tul hosszu jelszo -> 400 ---
assert_error(
    $php_bin, $fixture, 'tul hosszu jelszo eseten "Ervenytelen jelszo"',
    array('TEST_API_KEY' => 'test-api-key-123', 'TEST_REMOTE_ADDR' => '203.0.113.15'),
    json_encode(array('email' => 'teszt@example.com', 'password' => str_repeat('a', 1025))),
    'Érvénytelen jelszó',
    $failures
);

// --- 6. Tul hosszu push_token -> 400 ---
assert_error(
    $php_bin, $fixture, 'tul hosszu push_token eseten "Ervenytelen push token"',
    array('TEST_API_KEY' => 'test-api-key-123', 'TEST_REMOTE_ADDR' => '203.0.113.16'),
    json_encode(array('email' => 'teszt@example.com', 'password' => 'valami', 'push_token' => str_repeat('a', 513))),
    'Érvénytelen push token',
    $failures
);

// --- 7. Ervenytelen push_token_platform -> 400 ---
assert_error(
    $php_bin, $fixture, 'ervenytelen push_token_platform eseten "Ervenytelen push_token_platform"',
    array('TEST_API_KEY' => 'test-api-key-123', 'TEST_REMOTE_ADDR' => '203.0.113.17'),
    json_encode(array('email' => 'teszt@example.com', 'password' => 'valami', 'push_token' => 'abc', 'push_token_platform' => 'windows')),
    'Érvénytelen push_token_platform',
    $failures
);

$logDay = (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Y-m-d');
$loginLog = __DIR__ . '/../logs/login-' . $logDay . '.log';
$loginLogBefore = is_file($loginLog) ? (string) file_get_contents($loginLog) : '';

// --- 8. Rate limit: EMAIL-alapu kulcs, 10 probalkozas engedelt, ---
// --- a 11. mar 429-et ad. A body-nak ervenyes email+jelszot kell ---
// --- tartalmaznia, hogy tulejusson a validacion es elerje a rate ---
// --- limitert (a stub mysqli, lasd fixtures/login_request.php, ---
// --- "nincs talalat"-ot szimulal, igy 401-re fut ki DB nelkul). ---
$rateLimitBody = json_encode(array('email' => 'ratelimit-test@example.com', 'password' => 'valami-jelszo'));
$rateLimitEnv = array('TEST_API_KEY' => 'test-api-key-123', 'TEST_REMOTE_ADDR' => '203.0.113.18');
for ($i = 1; $i <= 10; $i++) {
    $r = run_login($php_bin, $fixture, $rateLimitEnv, $rateLimitBody);
    $json = json_decode(trim($r['stdout']), true);
    check(
        "rate limit: {$i}. probalkozas meg athalad (401, nem 429)",
        is_array($json) && isset($json['error']) && $json['error'] === 'Sikertelen bejelentkezés',
        $failures,
        'stdout=' . $r['stdout'] . ' stderr=' . $r['stderr']
    );
}
$r = run_login($php_bin, $fixture, $rateLimitEnv, $rateLimitBody);
$json = json_decode(trim($r['stdout']), true);
check(
    'rate limit: 11. probalkozas mar 429-et ad',
    is_array($json) && isset($json['error']) && $json['error'] === 'Túl sok próbálkozás, próbáld később',
    $failures,
    'stdout=' . $r['stdout']
);

// --- 9. Rate limit email-alapu, nem IP-alapu: masik IP, UGYANAZ az ---
// --- email, meg mar 429-et kell adnia (mert a limit mar kimerult). ---
$r = run_login($php_bin, $fixture, array('TEST_API_KEY' => 'test-api-key-123', 'TEST_REMOTE_ADDR' => '203.0.113.99'), $rateLimitBody);
$json = json_decode(trim($r['stdout']), true);
check(
    'rate limit email-alapu: mas IP-rol is 429-et ad ugyanarra az emailre',
    is_array($json) && isset($json['error']) && $json['error'] === 'Túl sok próbálkozás, próbáld később',
    $failures,
    'stdout=' . $r['stdout']
);

// --- 10. Masik email, ugyanaz az IP -> NEM rate limitelt (kulon kulcs) ---
$otherEmailBody = json_encode(array('email' => 'masik-user@example.com', 'password' => 'valami-jelszo'));
$r = run_login($php_bin, $fixture, array('TEST_API_KEY' => 'test-api-key-123', 'TEST_REMOTE_ADDR' => '203.0.113.99'), $otherEmailBody);
$json = json_decode(trim($r['stdout']), true);
check(
    'rate limit email-alapu: masik email nincs korlatozva (ugyanazon IP-rol)',
    is_array($json) && isset($json['error']) && $json['error'] === 'Sikertelen bejelentkezés',
    $failures,
    'stdout=' . $r['stdout']
);

$loginLogAfter = is_file($loginLog) ? (string) file_get_contents($loginLog) : '';
$loginLogAdded = substr($loginLogAfter, strlen($loginLogBefore));
check(
    'sikertelen belepes nem ir login fail sort a naplofajlba',
    !str_contains($loginLogAdded, 'login fail:'),
    $failures,
    $loginLogAdded
);

$loginSrc = (string) file_get_contents(dirname(__DIR__) . '/api/login.php');
require_once dirname(__DIR__) . '/lib/password_enc.php';
$loginSalt = 'oQ8wb2Vx';
$loginPlain = password_enc_web_password(urldecode('6360'));
$loginStored = sha1($loginPlain . $loginSalt) . $loginSalt;
check('login a do_login sojaval egyezik', password_enc_same($loginStored, password_enc_expected($loginPlain, $loginStored)), $failures);
check('login masik jelszo nem egyezik', password_enc_same($loginStored, password_enc_expected('masik', $loginStored)) === false, $failures);
check('login html specialis a sha1 elott', password_enc_web_password('a<b') === 'a&lt;b', $failures);
check('login rovid tarolt nem egyezik', password_enc_same('abc', $loginStored) === false, $failures);
check(
    'login a do_login sorrendjet koveti es a jelszo nincs az SQL-ben',
    str_contains($loginSrc, 'password_enc_web_password(db()->real_escape_string(urldecode($password)))')
        && str_contains($loginSrc, 'login_first_password_enc(')
        && str_contains($loginSrc, "bind_param('s', \$emailDb)")
        && !str_contains($loginSrc, 'legacy_aes_encrypt_hex')
        && !str_contains($loginSrc, 'AES_ENCRYPT'),
    $failures
);
$mailPos = strpos($loginSrc, "send_site_mail(\$email, \$mail['subject'], \$mail['body'], true)");
$pushPos = strpos($loginSrc, 'badge_push_hibernate($alertMemberId, $memberId)');
$continuePos = strpos($loginSrc, "hibernate alert mail fail member_id=");
check(
    'hibernalt visszateres: a push a sikeres level utan indul',
    $mailPos !== false
        && $pushPos !== false
        && $continuePos !== false
        && $mailPos < $continuePos
        && $continuePos < $pushPos
        && str_contains($loginSrc, "require_once __DIR__ . '/../lib/badge_push.php'"),
    $failures,
    'mail=' . (string) $mailPos . ' push=' . (string) $pushPos
);

$sessionSrc = (string) file_get_contents(dirname(__DIR__) . '/lib/member_session.php');
check(
    'push token igenyles csak nem ures parnal indul',
    str_contains($sessionSrc, "if (\$pushToken !== '' && \$pushTokenPlatform !== '') {\n        member_push_token_claim(\$memberId, \$pushToken, \$pushTokenPlatform);"),
    $failures
);

$claim = run_login($php_bin, __DIR__ . '/fixtures/push_token_claim.php', array(), '');
$claimed = json_decode(trim((string) $claim['stdout']), true);
$releaseSql = 'UPDATE members_datas SET push_token_id = ?, push_token_platform = NULL WHERE push_token_id = ? AND id <> ?';
$saveSql = 'UPDATE members_datas SET push_token_id = ?, push_token_platform = ? WHERE id = ?';
check(
    'elobb a tobbi tagrol kerul le a token, utana az aktualis kapja meg',
    is_array($claimed) && ($claimed['sql'] ?? null) === array($releaseSql, $saveSql, $releaseSql, $saveSql),
    $failures,
    (string) $claim['stdout'] . $claim['stderr']
);

function push_row_is(array $claimed, string $when, string $id, string $token, ?string $platform): bool
{
    $row = $claimed[$when][$id] ?? null;
    return is_array($row)
        && array_key_exists('push_token_id', $row)
        && array_key_exists('push_token_platform', $row)
        && $row['push_token_id'] === $token
        && $row['push_token_platform'] === $platform;
}

check(
    '1-es belepes elmenti a tokent',
    is_array($claimed)
        && push_row_is($claimed, 'after_m1', '1', 'device-token', 'android')
        && push_row_is($claimed, 'after_m1', '2', '', null)
        && push_row_is($claimed, 'after_m1', '3', 'other-device', 'android'),
    $failures,
    (string) $claim['stdout']
);
check(
    '2-es belepes ugyanazzal a tokennel kiuriti az 1-est',
    is_array($claimed)
        && push_row_is($claimed, 'after_m2', '1', '', null)
        && push_row_is($claimed, 'after_m2', '2', 'device-token', 'ios')
        && push_row_is($claimed, 'after_m2', '3', 'other-device', 'android'),
    $failures,
    (string) $claim['stdout']
);
check(
    'ures token nem ir es nem torol',
    is_array($claimed) && ($claimed['after_empty'] ?? null) === ($claimed['after_m2'] ?? null),
    $failures,
    (string) $claim['stdout']
);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";

echo "\n--- Manualis tesztlepesek (DB-t igenylo reszekhez, stagingen) ---\n";
echo "1. Sikeres login: POST /login { email, password } egy valos, aktiv tag\n";
echo "   adataival -> 200, success:true, token+token_id+session_token_id+\n";
echo "   user_id+user_name+photo+vip_status+app_account_token+refresh_token+
   last_login_time mezokkel. A last_login_time a frissites elotti belepes.\n";
echo "2. Hibas jelszo/email -> 401 'Sikertelen bejelentkezes', es a login_log\n";
echo "   tablaban egy uj sor kerul be success='no'-val.\n";
echo "3. Hibernalt tag bejelentkezese -> a members_datas_hibernated sor\n";
echo "   atmozgatasra kerul members_datas-ba, a members.status 'active'-ra\n";
echo "   valt, es a valasz sikeres. A hibernated_return_alert cimzettjei\n";
echo "   levelet kapnak az adatlap linkjevel, jelszo nelkul. Sikeres\n";
echo "   level utan lathato push is megy: cim a visszatero neve, szoveg\n";
echo "   Visszatert a hibernalasbol!, koppintas az adatlapja. Utana a\n";
echo "   sor torlodik. Sikertelen levelnel nincs push, a sor marad, a\n";
echo "   belepes ettol meg 200. Ujabb belepes mindkettot ujraprobalja.\n";
echo "   Token nelkul a push csak naploz, a sor igy is torlodik.\n";
echo "4. Elso bejelentkezes (m_status='registered') -> a members.status\n";
echo "   'active'-ra valt, bekerul egy udvozlo belso uzenet a mail_NNN\n";
echo "   tablaba, es a newbieq tabla feltoltodik a megfelelo jelolt\n";
echo "   tagokkal.\n";
echo "5. push_token/push_token_platform megadasaval -> a token az aktualis\n";
echo "   tag members_datas sora. Ugyanez a nem ures token a tobbi tagrol\n";
echo "   lekerul (push_token_id ures, platform NULL). Ures token nem ir.\n";
echo "6. Ismetelt sikeres login -> az app_account_token nem valtozik meg\n";
echo "   (csak az elso alkalommal generalodik).\n";
echo "7. Charset: ekezetes user_name (pl. 'Kőváry Éva') a valaszban helyesen\n";
echo "   jelenjen meg UTF-8-ban.\n";

exit($failures === 0 ? 0 : 1);
