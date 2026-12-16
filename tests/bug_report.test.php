<?php
/**
 * Hibajelentés mezői, levéltörzse és a beszúrás SQL-je.
 * Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/bug_report.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('bug_report');
require_once __DIR__ . '/../lib/bug_report.php';

$failures = 0;

function check(string $label, bool $condition, int &$failures, string $detail = ''): void
{
    if ($condition) {
        echo "PASS: $label\n";
    } else {
        echo "FAIL: $label" . ($detail !== '' ? " ($detail)" : '') . "\n";
        $failures++;
    }
}

function bug_report_error(array $json): ?string
{
    $parsed = bug_report_parse($json);
    return $parsed['error'] ?? null;
}

check('ures', bug_report_error(array('message' => '   ')) === BUG_REPORT_MESSAGE_ERROR, $failures);
check('hiany', bug_report_error(array()) === BUG_REPORT_MESSAGE_ERROR, $failures);
check('pont', bug_report_error(array('message' => '.....')) === BUG_REPORT_MESSAGE_ERROR, $failures);
check('szam', bug_report_error(array('message' => '1234567890')) === BUG_REPORT_MESSAGE_ERROR, $failures);
check('nem szoveg', bug_report_error(array('message' => 12)) === BUG_REPORT_FIELD_ERROR, $failures);
check('egy betu', bug_report_parse(array('message' => '  a  '))['message'] === 'a', $failures);
check('ekezet', bug_report_parse(array('message' => 'árvíztűrő'))['message'] === 'árvíztűrő', $failures);
check('ketezer', bug_report_parse(array('message' => str_repeat('á', 2000)))['message'] === str_repeat('á', 2000), $failures);
check('tul hosszu', bug_report_error(array('message' => str_repeat('a', 2001))) === BUG_REPORT_MESSAGE_LENGTH_ERROR, $failures);

$ok = bug_report_parse(array(
    'message' => '  A gomb nem működik.  ',
    'platform' => ' android ',
    'battery_level' => '0.50',
    'mem_used' => '0',
    'logged_in' => 'false',
    'user_id' => ' 42 ',
    'page' => '/hiba',
    'is_virtual' => '',
    'extra' => array('nope'),
));
check('trim', $ok['message'] === 'A gomb nem működik.', $failures);
check('platform', $ok['fields']['platform'] === 'android', $failures);
check('user', $ok['user_id'] === 42, $failures);
check('ures virtual', $ok['fields']['is_virtual'] === '', $failures);
check('hianyzo ios', $ok['fields']['ios_version'] === '', $failures);
check('nincs extra', !array_key_exists('extra', $ok['fields']), $failures);
check('mezok', count($ok['fields']) === 36, $failures, (string) count($ok['fields']));

check('user ures', bug_report_parse(array('message' => 'hiba'))['user_id'] === null, $failures);
check('user null', bug_report_parse(array('message' => 'hiba', 'user_id' => null))['user_id'] === null, $failures);
check('user max', bug_report_parse(array('message' => 'hiba', 'user_id' => '16777215'))['user_id'] === 16777215, $failures);
check('user nulla', bug_report_error(array('message' => 'hiba', 'user_id' => '0')) === BUG_REPORT_USER_ERROR, $failures);
check('user szo', bug_report_error(array('message' => 'hiba', 'user_id' => 'abc')) === BUG_REPORT_USER_ERROR, $failures);
check('user tul', bug_report_error(array('message' => 'hiba', 'user_id' => '16777216')) === BUG_REPORT_USER_ERROR, $failures);
check('user szam', bug_report_error(array('message' => 'hiba', 'user_id' => 42)) === BUG_REPORT_USER_ERROR, $failures);

check('platform rossz', bug_report_error(array('message' => 'hiba', 'platform' => 'windows')) === BUG_REPORT_FIELD_ERROR, $failures);
check('web', bug_report_parse(array('message' => 'hiba', 'platform' => 'web'))['fields']['platform'] === 'web', $failures);
check('ios', bug_report_parse(array('message' => 'hiba', 'platform' => 'ios'))['fields']['platform'] === 'ios', $failures);
check('flag', bug_report_error(array('message' => 'hiba', 'logged_in' => 'yes')) === BUG_REPORT_FIELD_ERROR, $failures);
check('flag ures', bug_report_parse(array('message' => 'hiba', 'online' => ''))['fields']['online'] === '', $failures);
check('true', bug_report_parse(array('message' => 'hiba', 'save_data' => 'true'))['fields']['save_data'] === 'true', $failures);
check('akku', bug_report_parse(array('message' => 'hiba', 'battery_level' => '1.00'))['fields']['battery_level'] === '1.00', $failures);
check('akku ures', bug_report_parse(array('message' => 'hiba', 'battery_level' => ''))['fields']['battery_level'] === '', $failures);
check('akku rossz', bug_report_error(array('message' => 'hiba', 'battery_level' => '1.01')) === BUG_REPORT_FIELD_ERROR, $failures);
check('bajt', bug_report_parse(array('message' => 'hiba', 'mem_used' => '1024'))['fields']['mem_used'] === '1024', $failures);
check('bajt rossz', bug_report_error(array('message' => 'hiba', 'mem_used' => '00')) === BUG_REPORT_FIELD_ERROR, $failures);
check('query', bug_report_error(array('message' => 'hiba', 'page' => '/hiba?token=1')) === BUG_REPORT_FIELD_ERROR, $failures);
check('oldal hosszu', bug_report_error(array('message' => 'hiba', 'page' => str_repeat('a', 256))) === BUG_REPORT_FIELD_ERROR, $failures);
check('hibak', bug_report_parse(array('message' => 'hiba', 'recent_errors' => str_repeat('e', 4000)))['fields']['recent_errors'] === str_repeat('e', 4000), $failures);
check('hibak hosszu', bug_report_error(array('message' => 'hiba', 'recent_errors' => str_repeat('e', 4001))) === BUG_REPORT_FIELD_ERROR, $failures);

$badJson = bug_report_decode_body('{', array());
check('rossz json', ($badJson['error'] ?? '') === BUG_REPORT_REQUEST_ERROR, $failures);
$fromPost = bug_report_decode_body('', array('message' => 'Űrlap hiba'));
check('post', bug_report_parse($fromPost['json'])['message'] === 'Űrlap hiba', $failures);
$list = bug_report_decode_body('[1]', array());
check('tomb', ($list['error'] ?? '') === BUG_REPORT_REQUEST_ERROR, $failures);

$mail = bug_report_mail('2026-11-11 17:16:00', 42, "Sor1\n<script>", array('platform' => 'android') + array_fill_keys(bug_report_field_names(), ''));
check('targy', $mail['subject'] === 'Hibajelentés – android – 42', $failures);
check('tabla', str_contains($mail['body'], '<table') && str_contains($mail['body'], '>Mező<') && str_contains($mail['body'], '>Érték<'), $failures);
check('ido', str_contains($mail['body'], '2026-11-11 17:16:00'), $failures);
check('sor', str_contains($mail['body'], 'Sor1<br>'), $failures);
check('escape', str_contains($mail['body'], '&lt;script&gt;') && !str_contains($mail['body'], '<script>'), $failures);
check('ures cella', str_contains($mail['body'], '—'), $failures);
check('json a vegen', strpos($mail['body'], '</table>') < strpos($mail['body'], '<pre'), $failures);
$jsonRaw = '';
if (preg_match('/<pre[^>]*>(.*)<\/pre>/s', $mail['body'], $jsonMatch) === 1) {
    $jsonRaw = html_entity_decode($jsonMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
$payload = json_decode($jsonRaw, true);
check('json platform', is_array($payload) && ($payload['platform'] ?? '') === 'android', $failures);
check('json user', is_array($payload) && ($payload['user_id'] ?? null) === '42', $failures);
check('json uzenet', is_array($payload) && ($payload['message'] ?? '') === "Sor1\n<script>", $failures);
check('json kep nelkul', is_array($payload) && ($payload['screenshot'] ?? null) === '', $failures);

$jpeg = base64_encode("\xFF\xD8\xFF\xD9");
$withShot = bug_report_parse(array('message' => 'hiba', 'screenshot' => $jpeg));
check('jpeg', ($withShot['screenshot'] ?? '') === $jpeg, $failures);
check('kep ures', bug_report_parse(array('message' => 'hiba', 'screenshot' => '  '))['screenshot'] === '', $failures);
check('kep hiany', bug_report_parse(array('message' => 'hiba'))['screenshot'] === '', $failures);
check('kep data url', bug_report_error(array('message' => 'hiba', 'screenshot' => 'data:image/jpeg;base64,' . $jpeg)) === BUG_REPORT_FIELD_ERROR, $failures);
check('kep nem jpeg', bug_report_error(array('message' => 'hiba', 'screenshot' => base64_encode('hello'))) === BUG_REPORT_FIELD_ERROR, $failures);
check('kep hosszu', bug_report_error(array('message' => 'hiba', 'screenshot' => str_repeat('A', BUG_REPORT_SCREENSHOT_MAX + 1))) === BUG_REPORT_FIELD_ERROR, $failures);
$shotMail = bug_report_mail('2026-11-11 17:16:00', null, 'hiba', array_fill_keys(bug_report_field_names(), ''), $jpeg);
check('kep jeloles', str_contains($shotMail['body'], 'csatolva') && !str_contains($shotMail['body'], $jpeg), $failures);

$stored = to_db_charset('árvíztűrő tükörfúrógép');
check('latin', $stored !== 'árvíztűrő tükörfúrógép' && $stored === to_db_charset('árvíztűrő tükörfúrógép'), $failures);

$sql = bug_report_insert_sql('ducitars_logs');
check('tabla neve', str_contains($sql, '`ducitars_logs`.`mgw2_bug_report`'), $failures);
check('nincs ddl', !str_contains($sql, 'CREATE') && !str_contains($sql, 'DROP'), $failures);
check('helyek', substr_count($sql, '?') === count(bug_report_field_names()) + 3, $failures);

$lib = file_get_contents(__DIR__ . '/../lib/bug_report.php');
$api = file_get_contents(__DIR__ . '/../api/bug_report.php');
check('forras', is_string($lib) && is_string($api), $failures);
check('charset hivas', is_string($lib) && str_contains($lib, 'to_db_charset'), $failures);
check('level', is_string($lib) && str_contains($lib, 'SPAM_ALERT_EMAIL') && str_contains($lib, 'send_site_mail'), $failures);
$deliver = is_string($lib) ? substr($lib, (int) strpos($lib, 'function bug_report_deliver')) : '';
check('elobb a sor', str_contains($deliver, 'bug_report_exec(') && strpos($deliver, 'bug_report_exec(') < strpos($deliver, 'send_site_mail('), $failures);
check('nincs ddl a libben', is_string($lib) && !str_contains($lib, 'CREATE TABLE'), $failures);
check('kep nincs a tablaban', is_string($sql) && !str_contains($sql, 'screenshot'), $failures);
check('kep nincs a lemezen', is_string($lib) && !str_contains($lib, 'file_put_contents') && str_contains($lib, 'screenshot.jpg'), $failures);
$mailer = file_get_contents(__DIR__ . '/../library.inc.php');
check('csatolmany', is_string($mailer) && str_contains($mailer, 'addStringAttachment'), $failures);
check('nincs session', is_string($api) && !str_contains($api, 'USER_AUTH') && !str_contains($api, 'require_user_auth') && !str_contains($api, 'sess_'), $failures);

$yaml = file_get_contents(__DIR__ . '/../.docs/openapi.yaml');
check('openapi', is_string($yaml) && str_contains($yaml, '/bug_report:') && str_contains($yaml, 'BUG-REPORT.md') && str_contains($yaml, 'ErrorResponse'), $failures);
$schema = file_get_contents(__DIR__ . '/../.docs/schema/README.md');
check('sema', is_string($schema) && str_contains($schema, 'mgw2_bug_report') && str_contains($schema, 'ENGINE=MyISAM'), $failures);

if ($failures > 0) {
    echo $failures . " failed\n";
    exit(1);
}
echo "ok\n";
