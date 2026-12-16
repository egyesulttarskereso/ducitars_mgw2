<?php
/**
 * Jelentem: küszöb, levél sablon, SQL irány. Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/messages_report.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('messages_report');
require_once __DIR__ . '/../lib/messages_report.php';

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

check('hianyzo partner', messages_report_parse(array())['error'] === 'bad_request', $failures);
check('nulla partner', messages_report_parse(array('partner_id' => 0))['error'] === 'bad_request', $failures);
check('szoveg partner', messages_report_parse(array('partner_id' => 'abc'))['error'] === 'bad_request', $failures);
check('tul nagy partner', messages_report_parse(array('partner_id' => MESSAGES_THREAD_MEMBER_MAX + 1))['error'] === 'bad_request', $failures);
$parsed = messages_report_parse(array('partner_id' => 1911285));
check('partner', !isset($parsed['error']) && $parsed['partner_id'] === 1911285, $failures);
check('szoveges partner', messages_report_parse(array('partner_id' => '1915011'))['partner_id'] === 1915011, $failures);

$now = '2026-10-08 15:00:00';
$hour = array(array('reporter_id' => 200, 'report_date' => '2026-10-08 14:00:00'));
$old = array(array('reporter_id' => 200, 'report_date' => '2026-10-08 02:00:00'));
$exact = array(array('reporter_id' => 200, 'report_date' => '2026-10-08 03:00:00'));
$two = array(
    array('reporter_id' => 200, 'report_date' => '2026-01-01 00:00:00'),
    array('reporter_id' => 201, 'report_date' => '2026-02-01 00:00:00'),
);
$repeat = array(
    array('reporter_id' => 100, 'report_date' => '2026-10-08 14:00:00'),
    array('reporter_id' => 200, 'report_date' => '2026-10-08 14:00:00'),
    array('reporter_id' => 201, 'report_date' => '2026-10-08 14:00:00'),
);
$ten = array();
for ($i = 0; $i < 10; $i++) {
    $ten[] = array('reporter_id' => 200, 'report_date' => '2026-10-08 14:00:00');
}
check('elso feljelento', messages_report_should_mail(100, $now, array()) === false, $failures);
check('masodik 12 oran belul', messages_report_should_mail(100, $now, $hour) === true, $failures);
check('masodik 12 oran tul', messages_report_should_mail(100, $now, $old) === false, $failures);
check('pontosan 12 ora', messages_report_should_mail(100, $now, $exact) === true, $failures);
check('harmadik regrol', messages_report_should_mail(100, $now, $two) === true, $failures);
check('ismetles nem kuld', messages_report_should_mail(100, $now, $repeat) === false, $failures);
check('tiz sor egy feljelento', messages_report_should_mail(100, $now, $ten) === true, $failures);

$attachment = rtrim(SITE_URL, '/') . '/attache_pic/6c13c56c7cb2d14a10002f86d7819677_27809ff887727882c380c843b6e4cda2.jpg';
$mail = mail_send_spam_mail(1911285, 1915011, 'blablabla', $attachment);
check('targy', $mail['subject'] === 'Kéretlen levélküldő jelzés! 1911285', $failures, $mail['subject']);
check('feljelento', str_contains($mail['body'], 'Feljelentő: ' . rtrim(SITE_URL, '/') . '/adatlap/1915011/'), $failures);
check('spammer', str_contains($mail['body'], 'Spammer: ' . rtrim(SITE_URL, '/') . '/adatlap/1911285/'), $failures);
check('admin kuldo', str_contains($mail['body'], 'p_sender_id=1911285'), $failures);
check('admin cimzett', str_contains($mail['body'], 'p_recipient_id=1915011') && str_contains($mail['body'], 'p_owner_id=1915011'), $failures);
check('level', str_contains($mail['body'], 'Levél:<br>blablabla'), $failures);
check('csatolmany', str_contains($mail['body'], 'Csatolmány:<br>' . htmlspecialchars($attachment, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')), $failures);
check('ures sorok', str_contains($mail['body'], '<br><br>'), $failures);
$twoFiles = mail_send_spam_mail(1, 2, "sor1\nsor2", "https://www.ducitars.hu/a.jpg\nhttps://www.ducitars.hu/b.jpg");
check('tobb csatolmany', str_contains($twoFiles['body'], 'a.jpg<br>') && str_contains($twoFiles['body'], 'https://www.ducitars.hu/b.jpg'), $failures);

$mailSql = messages_report_mail_sql('ducitars_mail', 'mail_0501');
check('utolso bejovo', str_contains($mailSql, 'sender_id = ?') && str_contains($mailSql, 'recipient_id = ?') && str_contains($mailSql, 'owner_id = ?') && str_contains($mailSql, 'ORDER BY id DESC'), $failures);
$logSql = messages_report_log_sql('ducitars_mail');
check('naplo', str_contains($logSql, '`ducitars_mail`.`spammer_log`') && substr_count($logSql, '?') === 6, $failures);
$fav = messages_report_favorite_sql('ducitars_contacts', 'contacts_0501');
check('kedvenc', str_contains($fav, 'DELETE') && str_contains($fav, "contact_type = 'kedvenc'") && str_contains($fav, 'contacts_0501'), $failures);
$ban = messages_report_ban_insert_sql('ducitars_contacts', 'contacts');
check('tiltott irany', str_contains($ban, 'INSERT') && str_contains($ban, "contact_type") && str_contains($ban, '`ducitars_contacts`.`contacts`') && str_contains($ban, "'tiltott'"), $failures);
check('tiltott nem ket irany', substr_count($ban, '?') === 2, $failures);

$marked = mgw2_sql($logSql);
check('api komment', str_starts_with($marked, "-- mgw2 API messages_report\n"), $failures, substr($marked, 0, 40));

$lib = file_get_contents(__DIR__ . '/../lib/messages_report.php');
$api = file_get_contents(__DIR__ . '/../api/messages_report.php');
check('forras', is_string($lib) && is_string($api), $failures);
check('ses', is_string($lib) && str_contains($lib, 'send_site_mail($to, $built[\'subject\'], $built[\'body\'], true)'), $failures);
$deliver = is_string($lib) ? strstr($lib, 'function messages_report_deliver') : false;
check(
    'naplo a tiltas elott',
    is_string($deliver) && strpos($deliver, "'log'") !== false && strpos($deliver, "'favorite'") !== false && strpos($deliver, "'log'") < strpos($deliver, "'favorite'"),
    $failures
);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
