<?php
/**
 * Üzenetküldés: ékezet, kapu, spam, képkeret, tesztkulcsszó. Adatbázis nélkül.
 *
 * Futtatás: php tests/messages_send.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/messages_send.php';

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

check('à á', mail_send_hungarian('à') === 'á', $failures, mail_send_hungarian('à'));
check('â á', mail_send_hungarian('â') === 'á', $failures, mail_send_hungarian('â'));
check('û ű', mail_send_hungarian('û') === 'ű', $failures, mail_send_hungarian('û'));
check('ù ú', mail_send_hungarian('ù') === 'ú', $failures, mail_send_hungarian('ù'));
check('ô ő', mail_send_hungarian('ô') === 'ő', $failures, mail_send_hungarian('ô'));
check('ü marad', mail_send_hungarian('ü') === 'ü', $failures);
check('ő marad', mail_send_hungarian('ő') === 'ő', $failures);
check('ö marad', mail_send_hungarian('ö') === 'ö', $failures);
check('č c', mail_send_hungarian('č') === 'c', $failures, mail_send_hungarian('č'));
check('ł l', mail_send_hungarian('ł') === 'l', $failures, mail_send_hungarian('ł'));
check('ß ss', mail_send_hungarian('ß') === 'ss', $failures, mail_send_hungarian('ß'));
check('æ á', mail_send_hungarian('æ') === 'á', $failures, mail_send_hungarian('æ'));
check('bontott à', mail_send_hungarian("a\u{0300}") === 'á', $failures, mail_send_hungarian("a\u{0300}"));
$emoji = mail_send_prepare_text('😀');
check('emoji entitás', $emoji === '&#x1F600;', $failures, $emoji);
$mixed = mail_send_prepare_text('Szia 😀!');
check('szöveg és emoji', $mixed === 'Szia &#x1F600;!', $failures, $mixed);
$stored = to_db_charset($mixed);
check('latin2 megtartja', str_contains($stored, '&#x1F600;') && str_contains($stored, 'Szia'), $failures, $stored);
check('visszaolvasás', mail_text_from_db($stored) === 'Szia 😀!', $failures, mail_text_from_db($stored));
check('régi entitás', mail_text_from_db('&#x1F600') === '😀', $failures, mail_text_from_db('&#x1F600'));
$quote = 'Keresem azt a ferfit, akivel a &#x0000201EMit csinaljunk ma?&#x0000201D kerdesbol';
$shownQuote = 'Keresem azt a ferfit, akivel a „Mit csinaljunk ma?” kerdesbol';
check('idézőjel entitás', mail_text_from_db($quote) === $shownQuote, $failures, mail_text_from_db($quote));
check('aposztróf', mail_text_from_db('&#x2019;') === '’', $failures, mail_text_from_db('&#x2019;'));
check('gondolatjel', mail_text_from_db('&#x2014;') === '—', $failures, mail_text_from_db('&#x2014;'));
check('három pont', mail_text_from_db('&#x2026;') === '…', $failures, mail_text_from_db('&#x2026;'));
check('lista jel', mail_text_from_db('&#x2022;') === '•', $failures, mail_text_from_db('&#x2022;'));
$storedQuote = mail_send_prepare_text('„Mit csináljunk ma?”');
check(
    'idézőjel mentés',
    str_contains($storedQuote, '&#x201E;') && str_contains($storedQuote, '&#x201D;'),
    $failures,
    $storedQuote
);
$smile = static function (string $text): string {
    return mail_send_prepare_text($text);
};
check('smiley :)', $smile(':)') === '&#x1F642;', $failures, $smile(':)'));
check('smiley :-)', $smile(':-)') === '&#x1F642;', $failures, $smile(':-)'));
check('smiley :D', $smile(':D') === '&#x1F600;', $failures, $smile(':D'));
check('smiley :P', $smile(':P') === '&#x1F61B;', $failures, $smile(':P'));
check('smiley :(', $smile(':(') === '&#x1F641;', $failures, $smile(':('));
check('smiley ;)', $smile(';)') === '&#x1F609;', $failures, $smile(';)'));
check('smiley xD', $smile('xD') === '&#x1F606;', $failures, $smile('xD'));
check('smiley <3', $smile('<3') === '&#x2764;', $failures, $smile('<3'));
check('smiley </3', $smile('</3') === '&#x1F494;', $failures, $smile('</3'));
check('smiley =)', $smile('=)') === '&#x1F642;', $failures, $smile('=)'));
check('smiley :/', $smile(':/') === '&#x1F615;', $failures, $smile(':/'));
check('url marad', $smile('http://pelda.hu') === 'http://pelda.hu', $failures, $smile('http://pelda.hu'));
check('nevessmiley marad', $smile(':otlet') === ':otlet' && $smile(':puszi') === ':puszi', $failures);
check('jelölés marad tároláskor', $smile('[b]Szia[/b]') === '[b]Szia[/b]', $failures, $smile('[b]Szia[/b]'));
$storedSmile = to_db_charset($smile('Szia :) [b]bold[/b]'));
check('szál formázás', mail_text_body($storedSmile) === 'Szia 🙂 <b>bold</b>', $failures, mail_text_body($storedSmile));
check('előnézet jelölés nélkül', mail_text_preview($storedSmile) === 'Szia 🙂 bold', $failures, mail_text_preview($storedSmile));
check('régi smiley', mail_text_body('Szia :D') === 'Szia 😀', $failures, mail_text_body('Szia :D'));
check('nyitott jelölés', mail_text_body('[b]Szia') === '[b]Szia', $failures, mail_text_body('[b]Szia'));
check('nagybetűs jelölés', mail_text_body('[B]x[/B]') === '<b>x</b>', $failures, mail_text_body('[B]x[/B]'));

$day = new DateTimeImmutable('2026-12-24');
check('12-24 igen', mail_send_day_matches('12-24,2027-01-01', $day), $failures);
check('12-24 nem', !mail_send_day_matches('12-24', new DateTimeImmutable('2026-12-25')), $failures);
check('év nap igen', mail_send_day_matches('2027-01-01', new DateTimeImmutable('2027-01-01')), $failures);
check('év nap nem', !mail_send_day_matches('2027-01-01', new DateTimeImmutable('2026-01-01')), $failures);
check('felmentett', mail_send_id_exempt(1863444, '1863444,1832277') && mail_send_id_exempt(1832277, '1863444,1832277'), $failures);
check('nincs felmentve', !mail_send_id_exempt(1855308, '1863444,1832277'), $failures);

$limits = mail_send_limits(false, false, true, 10, 0);
check('kupon tempó', $limits === array(20, 200), $failures, json_encode($limits));
$limits = mail_send_limits(false, false, true, 1, 2);
check('új fizetős tempó', $limits === array(50, 500), $failures, json_encode($limits));
$limits = mail_send_limits(true, false, false, 400, 1);
check('akció tempó', $limits === array(500, 5000), $failures, json_encode($limits));
$limits = mail_send_limits(false, true, true, 1, 0);
check('felmentett akció', $limits === array(500, 5000), $failures, json_encode($limits));

/**
 * @param array<string, mixed> $over
 * @return array<string, mixed>
 */
function gate(array $over = array()): array
{
    return mail_send_gate($over + array(
        'sender_id' => 2000000,
        'partner_id' => 2000001,
        'text_mode' => true,
        'text_empty' => false,
        'text_bytes' => 4,
        'sender_status' => 'active',
        'partner_found' => true,
        'partner_status' => 'active',
        'subscription_time' => '0000-00-00 00:00:00',
        'remaining' => 7,
        'abcd' => 'A',
        'free_day' => false,
        'partner_vip_plus' => false,
        'has_photo' => 'yes',
        'now' => '2026-06-01 12:00:00',
        'banned' => false,
        'duplicate' => false,
        'count_10' => 0,
        'count_24' => 0,
        'reg_days' => 400,
        'paid_rows' => 1,
        'action_day' => false,
        'exempt' => false,
    ));
}

$ok = gate();
check('keret csökken', $ok['ok'] === true && $ok['decrement'] === true, $failures);
$vipText = gate(array('has_photo' => 'no', 'partner_vip_plus' => true, 'remaining' => 0));
check('VIP+ szöveg fotó nélkül', $vipText['ok'] === true && $vipText['decrement'] === false, $failures);
$photoVip = gate(array('text_mode' => false, 'has_photo' => 'no', 'partner_vip_plus' => true, 'remaining' => 7));
check('képnél a VIP+ nem elég', !$photoVip['ok'] && $photoVip['error'] === 'photo_required_subscription', $failures);
$freePhoto = gate(array('text_mode' => false, 'has_photo' => 'no', 'free_day' => true, 'remaining' => 0));
check('ingyenes nap kép', $freePhoto['ok'] === true && $freePhoto['decrement'] === false, $failures);
$fresh = gate(array('abcd' => 'C', 'partner_vip_plus' => true, 'has_photo' => 'no'));
check('túl friss', !$fresh['ok'] && $fresh['error'] === 'account_too_fresh', $failures);
$system = gate(array('partner_id' => 100001, 'abcd' => 'C', 'partner_vip_plus' => true, 'has_photo' => 'no'));
check('100001 kivétel', $system['ok'] === true, $failures, (string) ($system['error'] ?? ''));
$freeFresh = gate(array('abcd' => 'C', 'partner_vip_plus' => true, 'has_photo' => 'no', 'free_day' => true));
check('ingyenes nap felold', $freeFresh['ok'] === true, $failures);
$long = gate(array('text_bytes' => 20001));
check('20000 fölött', !$long['ok'] && $long['error'] === 'too_long', $failures);
$old = gate(array('sender_id' => 100010, 'text_bytes' => 20001));
check('rendszerazonosító hossz', $old['ok'] === true, $failures);
$atLimit = gate(array('count_10' => 300));
check('300 még mehet', $atLimit['ok'] === true, $failures);
$overLimit = gate(array('count_10' => 301));
check('301 tempó', !$overLimit['ok'] && $overLimit['error'] === 'rate_10min' && $overLimit['status'] === 429, $failures);
$dayLimit = gate(array('count_24' => 2001));
check('24 óra', !$dayLimit['ok'] && $dayLimit['error'] === 'rate_24h', $failures);
$dup = gate(array('duplicate' => true));
check('duplikátum', !$dup['ok'] && $dup['error'] === 'duplicate' && $dup['status'] === 409, $failures);
$dupPhoto = gate(array('text_mode' => false, 'duplicate' => true));
check('képnél nincs duplikátum', $dupPhoto['ok'] === true, $failures);
check('saját', !gate(array('partner_id' => 2000000))['ok'] && gate(array('partner_id' => 2000000))['error'] === 'self', $failures);
check('tiltás', gate(array('banned' => true))['error'] === 'banned', $failures);
check('hibernált küldő', gate(array('sender_status' => 'hibernated'))['error'] === 'sender_hibernated', $failures);
check('törölt partner', gate(array('partner_status' => 'deleted'))['error'] === 'partner_gone', $failures);
check('ismeretlen', gate(array('partner_found' => false))['error'] === 'partner_missing', $failures);
$subscribed = gate(array('subscription_time' => '2026-12-01 00:00:00'));
check('előfizető nem fogyaszt', $subscribed['ok'] === true && $subscribed['decrement'] === false, $failures);
$group = gate(array('abcd' => 'D', 'remaining' => 7));
check('C/D keret', !$group['ok'] && $group['error'] === 'quota_empty', $failures);
$noPhoto = gate(array('has_photo' => 'no', 'remaining' => 7));
check('szöveg fotó kell', $noPhoto['error'] === 'photo_required', $failures);

$body = 'nagyon orulok hogy irtal es remélem hamarosan talalkozunk a varosban';
$a = mail_send_spam_norm('Szia Kata, ' . $body);
$b = mail_send_spam_norm('Helló Anna ' . $body);
check('megszólítás egyezik', $a === $b && $a !== '', $failures, $a . ' | ' . $b);
check('rövid nem sablon', mail_send_spam_key('Szia, hogy vagy?') === null, $failures);
$strangers = array();
for ($i = 0; $i < 6; $i++) {
    $strangers[] = array('partner' => 3000000 + $i, 'text' => 'Szia Valaki, ' . $body, 'replied' => false);
}
$seven = mail_send_spam_crowd('Kedves Petra, ' . $body, 3001000, false, $strangers);
check('7 idegen még nem', $seven === 7, $failures, (string) $seven);
$strangers[] = array('partner' => 3000006, 'text' => 'Hello Bela, ' . $body, 'replied' => false);
$eight = mail_send_spam_crowd('Kedves Petra, ' . $body, 3001000, false, $strangers);
check('8. idegen igen', $eight === 8, $failures, (string) $eight);
check('válasz nem körlevél', mail_send_spam_crowd('Kedves Petra, ' . $body, 3001000, true, $strangers) === 0, $failures);
$strangers[0]['replied'] = true;
check('válaszoló kiesik', mail_send_spam_crowd('Kedves Petra, ' . $body, 3001000, false, $strangers) === 7, $failures);

$hash = '0123456789abcdef0123456789abcdef';
$name = mail_send_photo_name(42, $hash);
check('fájlnév', $name === md5('42') . '_' . $hash . '.jpg', $failures, (string) $name);
$images = array();
for ($i = 0; $i < 6; $i++) {
    $images[] = array('partner' => 4000000 + $i, 'file' => mail_send_photo_name(42, $hash), 'replied' => false);
}
check('7 kép még nem', mail_send_image_crowd($hash, 4001000, false, $images) === 7, $failures);
$images[] = array('partner' => 4000006, 'file' => (string) $name, 'replied' => false);
check('8. kép igen', mail_send_image_crowd($hash, 4001000, false, $images) === 8, $failures);
check('kép válasz nem', mail_send_image_crowd($hash, 4001000, true, $images) === 0, $failures);
check('gyenge magyar', mail_send_weak_hungarian(str_repeat('hello friend ', 10)), $failures);
check('van kötőszó', !mail_send_weak_hungarian(str_repeat('azt mondom hogy ', 8)), $failures);

check('511 kicsi', mail_send_photo_dimension_error(511, 600) === 'photo_too_small', $failures);
check('512 elég', mail_send_photo_dimension_error(512, 512) === null, $failures);
$cutPhoto = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mgw2-mail-cut.jpg';
$animPhoto = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mgw2-mail-anim.gif';
file_put_contents($cutPhoto, "\xFF\xD8\xFF");
file_put_contents(
    $animPhoto,
    'GIF89a' . "\x01\x00\x01\x00\x80\x00\x00" . "\x00\x00\x00\xFF\xFF\xFF"
        . "\x21\xF9\x04\x00\x00\x00\x00\x00"
        . "\x21\xF9\x04\x00\x00\x00\x00\x00"
        . "\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00"
        . "\x02\x02\x44\x01\x00;"
);
$closedPhoto = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mgw2-mail-closed.jpg';
file_put_contents($closedPhoto, "\xFF\xD8\xFF\xD9");
check('cseveges csonka foto', mail_send_photo_reject_code($cutPhoto) === 'photo_incomplete', $failures);
check('cseveges animalt foto', mail_send_photo_reject_code($animPhoto) === 'photo_animated', $failures);
check('cseveges zart jpeg', mail_send_photo_reject_code($closedPhoto) === null, $failures);
check('arány', mail_send_fit_box(2000, 1000) === array(1024, 512), $failures, json_encode(mail_send_fit_box(2000, 1000)));
check('nem nagyít', mail_send_fit_box(600, 600) === array(600, 600), $failures);
check('magas kép', mail_send_fit_box(1500, 1500) === array(768, 768), $failures, json_encode(mail_send_fit_box(1500, 1500)));

$letilt = mail_send_test_keyword('LETILTOTTAK', true);
check('LETILTOTTAK', is_array($letilt) && $letilt['error'] === 'banned' && $letilt['status'] === 403, $failures);
check('kikapcsolva', mail_send_test_keyword('LETILTOTTAK', false) === null, $failures);
check('kisbetű nem kulcs', mail_send_test_keyword('letiltottak', true) === null, $failures);
$spamKey = mail_send_test_keyword(' SPAMMER ', true);
check('SPAMMER', is_array($spamKey) && !empty($spamKey['spam']), $failures);
$utolso = mail_send_test_keyword('UTOLSO', true);
check('UTOLSO', is_array($utolso) && !empty($utolso['success']) && $utolso['remaining_mails'] === 0, $failures);
check('minden kulcs', count(mail_send_keyword_map()) === 18, $failures);

$both = messages_send_parse(array('partner_id' => 5, 'text' => 'Szia'), array(), array('error' => UPLOAD_ERR_OK, 'tmp_name' => '', 'size' => 1), false);
check('szöveg és fájl', isset($both['error']) && $both['error'] === 'text_or_photo', $failures);
$none = messages_send_parse(array('partner_id' => 5), array(), null, false);
check('egyik sem', isset($none['error']) && $none['error'] === 'text_or_photo', $failures);
$empty = messages_send_parse(array('partner_id' => 5, 'text' => '  '), array(), null, false);
check('üres szöveg', isset($empty['error']) && $empty['error'] === 'empty_text', $failures);
$okParse = messages_send_parse(array('partner_id' => 5, 'text' => 'Szia', 'save_template' => true, 'is_ai' => 1), array(), null, false);
check('json partner', !isset($okParse['error']) && $okParse['partner_id'] === 5 && $okParse['save_template'] === true && $okParse['is_ai'] === true, $failures);

$sql = mail_send_insert_sql('ducitars_mail', 'mail_0567');
check('insert is_ai', str_contains($sql, 'is_ai'), $failures);
check('insert státusz', str_contains($sql, 'status'), $failures);
check('nyolc kötés', substr_count($sql, '?') === 8, $failures, (string) substr_count($sql, '?'));
$history = mail_send_history_sql('ducitars_mail', 'mail_0567');
check('24 óra ablak', str_contains($history, 'INTERVAL 1 DAY') && str_contains($history, 'LIMIT 300'), $failures);
$alert = mail_send_alert_sql('ducitars_logs', 8);
check('riasztás pár', str_contains($alert, 'partner_id = ?') && str_contains($alert, 'INTERVAL 8 HOUR'), $failures);
check('nincs DDL', !str_contains(mail_send_spam_day_sql('ducitars_logs'), 'CREATE') && str_contains(mail_send_spam_day_write_sql('ducitars_logs'), 'spam_alert_day'), $failures);
check('tempó szigorú', str_contains(mail_send_rate_sql(10), '`when` > DATE_SUB'), $failures);

mgw2_api('messages_send');
$marked = mgw2_sql($sql);
check('api komment', str_starts_with($marked, "-- mgw2 API messages_send\n"), $failures, substr($marked, 0, 40));

$lib = file_get_contents(__DIR__ . '/../lib/messages_send.php');
$api = file_get_contents(__DIR__ . '/../api/messages_send.php');
check('forrás', is_string($lib) && is_string($api), $failures);
check('spam jelzés SES', is_string($lib) && str_contains($lib, "send_site_mail(\$to, 'Spamjelzés: ' . \$memberId, \$body, true)"), $failures);
check('küldő adatlap', is_string($lib) && str_contains($lib, "'/adatlap/' . \$memberId"), $failures);
check('spam szöveg teljes', is_string($lib) && str_contains($lib, "\$detail = 'Szöveg: ' . mail_send_h(\$prepared);"), $failures);
check('nincs spammer log', is_string($lib) && !str_contains($lib, 'spammer_log'), $failures);
$oneUrl = mail_send_spam_mail(1911285, 1915011, 'blablabla', 'https://www.ducitars.hu/attache_pic/kep.jpg');
check('egy csatolmany egy sor', $oneUrl['subject'] === 'Kéretlen levélküldő jelzés! 1911285' && str_contains($oneUrl['body'], 'Csatolmány:<br>https://www.ducitars.hu/attache_pic/kep.jpg') && !str_contains($oneUrl['body'], 'kep.jpg<br>'), $failures);
$manyUrl = mail_send_spam_mail(1, 2, 'szoveg', "https://www.ducitars.hu/a.jpg\nhttps://www.ducitars.hu/b.jpg");
check('tobb csatolmany sor', str_contains($manyUrl['body'], 'a.jpg<br>'), $failures);
$mailer = file_get_contents(__DIR__ . '/../library.inc.php');
check('helyi küldés mail()', is_string($mailer) && str_contains($mailer, '$mail->isMail()'), $failures);
$probe = file_get_contents(__DIR__ . '/../admin/mail_probe.php');
$scriptList = file_get_contents(__DIR__ . '/../admin/script.php');
check(
    'admin mail próba',
    is_string($probe) && str_contains($probe, 'tarhelyem@gmail.com') && str_contains($probe, 'NOREPLY_MAIL_ADDRESS')
        && str_contains($probe, 'SPAM_ALERT_EMAIL') && str_contains($probe, 'send_site_mail')
        && !str_contains($probe, 'From: {$to}')
        && is_string($scriptList) && str_contains($scriptList, "'mail_probe'"),
    $failures
);
check('nincs slave', is_string($lib) && !str_contains($lib, 'db(true)'), $failures);
check('küldő példány Read', is_string($lib) && str_contains($lib, "'Read'"), $failures);
check('partner példány Unread', is_string($lib) && str_contains($lib, "'Unread'"), $failures);
check('nincs sandbox', is_string($api) && !str_contains($api, 'sandbox') && is_string($lib) && !str_contains($lib, 'sandbox'), $failures);
check('session', is_string($api) && str_contains($api, 'require_user_auth'), $failures);
check('végpont név', is_string($api) && str_contains($api, "mgw2_api('messages_send')"), $failures);
check('egy szalpush', is_string($lib) && str_contains($lib, 'mail_send_thread_push('), $failures);
$letter = mail_send_alert_copy('Anna', false);
$photoPush = mail_send_alert_copy('Anna', true);
$blankPush = mail_send_alert_copy('  ', false);
check('level push', $letter[0] === 'Anna' && $letter[1] === 'Üzenetet küldött.', $failures);
check('foto push', $photoPush[0] === 'Anna' && $photoPush[1] === 'Fényképet küldött.', $failures);
check('ures nev push', $blankPush[0] === 'Valaki' && $blankPush[1] === 'Üzenetet küldött.', $failures);
check('level utan menu', is_string($lib) && str_contains($lib, "badge_push_deliver(\$recipientId, '/menu', false, '', '')"), $failures);
check('nincs altalanos levelpush a kuldesben', is_string($lib) && !str_contains($lib, 'badge_push_member('), $failures);
check('nincs fix olvasatlan', is_string($lib) && !str_contains($lib, "'unread_messages' => 1"), $failures);
check(
    'a valasz a keret fuggvenybol',
    is_string($lib)
        && str_contains($lib, 'mail_send_quota_remaining($memberId, $remaining)')
        && str_contains($lib, 'mail_send_ok($mailId, $now, $left, $urls)')
        && !str_contains($lib, 'db()->affected_rows'),
    $failures
);

/**
 * A kapcsolat affected_rows értéke végig -1. A statementé a close() előtt a
 * beállított találat, utána -1. A régi megoldás a kapcsolatról olvas, ezért
 * a fogyó keretet nem csökkenti.
 */
final class MailSendQuotaConn
{
    public int $affected_rows = -1;
    public int $errno = 0;
    public string $error = '';
    public int $hit = 1;
    public string $sql = '';

    public function prepare(string $sql): MailSendQuotaStmt
    {
        $this->sql = $sql;
        return new MailSendQuotaStmt($this);
    }
}

final class MailSendQuotaStmt
{
    public int $affected_rows = 0;
    public int $errno = 0;

    public function __construct(private MailSendQuotaConn $conn)
    {
    }

    public function bind_param(string $types, mixed &...$vars): bool
    {
        return true;
    }

    public function execute(): bool
    {
        $this->affected_rows = $this->conn->hit;
        return true;
    }

    public function close(): bool
    {
        $this->affected_rows = -1;
        $this->conn->affected_rows = -1;
        return true;
    }
}

$conn = new MailSendQuotaConn();
$quotaDb = new Mgw2Db($conn);
$left = mail_send_quota_remaining(2000000, 7, $quotaDb);
if (!defined('MGW2_TEST_CAPTURE')) {
    define('MGW2_TEST_CAPTURE', true);
}
$payload = null;
try {
    mail_send_ok(91, '2026-06-01 12:00:00', $left, array());
} catch (ApiResponseException $caught) {
    $payload = $caught->payload;
}
check(
    'fogyó keret a válaszban',
    $left === 6
        && is_array($payload)
        && $payload['success'] === true
        && $payload['id'] === 91
        && $payload['send_time'] === '2026-06-01 12:00:00'
        && $payload['remaining_mails'] === 6
        && $payload['attachments'] === array()
        && $conn->affected_rows === -1
        && str_contains($conn->sql, 'UPDATE members_counters SET subscription_remaining_mails = subscription_remaining_mails - 1 WHERE id = ? AND subscription_remaining_mails > 0'),
    $failures,
    json_encode($payload) . ' left=' . $left . ' conn=' . $conn->affected_rows
);
$conn->hit = 0;
$kept = mail_send_quota_remaining(2000000, 7, $quotaDb);
check('érintetlen keret marad', $kept === 7, $failures, (string) $kept);
$conn->hit = 1;
$last = mail_send_quota_remaining(2000000, 1, $quotaDb);
check('utolsó keret nulla', $last === 0, $failures, (string) $last);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
