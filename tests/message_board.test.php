<?php
/**
 * Üzenőfal: lap, szöveg, tiltás, jelentéslevél. Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/message_board.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/message_board.php';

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

check('hianyzo before', message_board_parse_before(null, false) === 0, $failures);
check('ures before', message_board_parse_before('', true) === 0, $failures);
check('nulla before', message_board_parse_before(0, true) === 0, $failures);
check('szoveges nulla before', message_board_parse_before('0', true) === 0, $failures);
check('szam before', message_board_parse_before(20, true) === 20, $failures);
check('szoveges before', message_board_parse_before(' 15 ', true) === 15, $failures);
check('negativ before', message_board_parse_before(-1, true) === null, $failures);
check('abc before', message_board_parse_before('abc', true) === null, $failures);
check('vezeto nulla before', message_board_parse_before('08', true) === null, $failures);
check('tul nagy before', message_board_parse_before(MESSAGE_BOARD_ID_MAX + 1, true) === null, $failures);

check('ures szoveg', message_board_store_text('   ') === null, $failures);
$emoji = message_board_store_text('Szia 😀!');
check('emoji entitas', is_string($emoji) && str_contains($emoji, '&#x1F600;') && !str_contains($emoji, '&amp;#x'), $failures, (string) $emoji);
check('emoji vissza', is_string($emoji) && str_contains(message_board_display_text($emoji), '😀'), $failures);
$amp = message_board_store_text('a & b');
check('et escape', is_string($amp) && str_contains($amp, '&amp;'), $failures, (string) $amp);
$smile = message_board_store_text(':)');
check('smiley', is_string($smile) && str_contains($smile, '&#x1F642;'), $failures, (string) $smile);
$mark = message_board_store_text('[b]x[/b]');
check('jeloles megmarad', is_string($mark) && str_contains($mark, '[b]x[/b]'), $failures, (string) $mark);
check('jeloles html', is_string($mark) && str_contains(message_board_display_text($mark), '<b>x</b>'), $failures);
$link = message_board_store_text('Nézd http://ducitars.hu/a');
$linked = is_string($link) ? message_board_display_text($link) : '';
check('link', str_contains($linked, '<a href="http://ducitars.hu/a"') && str_contains($linked, 'rel="nofollow"'), $failures, $linked);
$urlMark = message_board_store_text('lásd [url]http://ducitars.hu[/url]');
$urlShown = is_string($urlMark) ? message_board_display_text($urlMark) : '';
check('url jeloles nelkul nincs link', $urlShown !== '' && !str_contains($urlShown, '<a '), $failures, $urlShown);
$break = message_board_store_text("a\nb");
check('sortores', is_string($break) && str_contains(message_board_display_text($break), '<br>'), $failures);
$long = message_board_store_text(str_repeat('á', MESSAGE_BOARD_TEXT_MAX + 1));
check('vagas', is_string($long) && strlen($long) === MESSAGE_BOARD_TEXT_MAX, $failures, (string) (is_string($long) ? strlen($long) : 0));

check('iro tiltott', message_board_writer_blocked(1840082) && message_board_writer_blocked(1753370), $failures);
check('iro szabad', !message_board_writer_blocked(100001), $failures);

$parent = array(
    'pre_id' => 5,
    'parent_user_id' => 9,
    'parent_name' => to_db_charset('Anna'),
    'parent_date' => '2026-11-03 18:00:00',
);
$shown = message_board_parent($parent, array());
check('szulo latszik', $shown['parent_id'] === 5 && $shown['parent_name'] === 'Anna' && $shown['parent_date'] === '2026-11-03 18:00:00', $failures);
$hidden = message_board_parent($parent, array(9 => true));
check('tiltott szulo rejtett', $hidden['parent_id'] === 0 && $hidden['parent_name'] === null && $hidden['parent_date'] === null, $failures);
$none = message_board_parent(array('pre_id' => 0, 'parent_user_id' => 0), array());
check('nincs szulo', $none['parent_id'] === 0, $failures);

$person = message_board_person(array(
    'user_id' => MESSAGE_BOARD_ADMIN_ID,
    'name' => to_db_charset('Admin'),
    'status' => 'active',
    'gender' => to_db_charset('férfi'),
    'age' => 40,
    'marital_status' => to_db_charset('külön él házastársától'),
    'city' => to_db_charset('Pécs'),
    'city_in' => to_db_charset('pécsi'),
    'is_vip' => 1,
    'is_vip_plus' => 0,
));
check('admin', $person['system_admin'] === true, $failures);
check('kulon elo', $person['marital_status'] === 'külön élő', $failures);
$other = message_board_person(array('user_id' => 5, 'name' => '', 'status' => 'active', 'gender' => '', 'age' => 0, 'marital_status' => '', 'city' => '', 'city_in' => null, 'is_vip' => 0, 'is_vip_plus' => 0));
check('nem admin', $other['system_admin'] === false && $other['age'] === null && $other['city'] === null, $failures);

$exact = message_board_page(range(1, MESSAGE_BOARD_PAGE_SIZE));
check('pont husz', $exact['has_more'] === false && count($exact['results']) === MESSAGE_BOARD_PAGE_SIZE, $failures);
$more = message_board_page(range(1, MESSAGE_BOARD_PAGE_SIZE + 1));
check('huszonegybol husz', $more['has_more'] === true && count($more['results']) === MESSAGE_BOARD_PAGE_SIZE, $failures);

$sql = message_board_list_sql(0, false);
check('limit 21', str_contains($sql, 'LIMIT 21'), $failures);
check('id csokkeno', substr_count($sql, 'ORDER BY id DESC') === 1 && str_contains($sql, 'ORDER BY mb.id DESC'), $failures);
check('nincs not in', !str_contains($sql, 'NOT IN'), $failures);
check('nincs before', !str_contains($sql, 'id < ?'), $failures);
check('vip sajat tabla', str_contains($sql, 'mdh.pay_vipplus_mode'), $failures);
check('24 perc', str_contains($sql, 'UNIX_TIMESTAMP() - 1440'), $failures);
check('nincs ablakfuggveny', !str_contains($sql, 'ROW_NUMBER'), $failures);
check('nincs utf8mb4', !str_contains($sql, 'utf8mb4'), $failures);

$filtered = message_board_list_sql(2, true);
check('ket tiltott', substr_count($filtered, '?') === 3 && str_contains($filtered, 'user_id NOT IN (?,?)'), $failures, (string) substr_count($filtered, '?'));
check('before kotott', str_contains($filtered, 'AND id < ?'), $failures);

$online = message_board_online_sql('ducitars_logs');
check('online tabla', str_contains($online, '`ducitars_logs`.`message_board_online`'), $failures);
check('ot perc szuro', str_contains($online, 'last_update >= ?'), $failures);
check('online sorrend', str_contains($online, 'ORDER BY mbo.last_update DESC'), $failures);
check('online nincs foto', !str_contains($online, 'has_photo'), $failures);

$presence = message_board_presence_sql('ducitars_logs');
$cleanup = message_board_presence_delete_sql('ducitars_logs');
check('replace', str_contains($presence, 'REPLACE INTO `ducitars_logs`.`message_board_online`'), $failures);
check('torles', str_contains($cleanup, 'DELETE FROM `ducitars_logs`.`message_board_online`') && str_contains($cleanup, 'last_update < ?'), $failures);
$present = message_board_present_sql('ducitars_logs');
check('jelenlevok', str_contains($present, 'SELECT member_id') && str_contains($present, 'last_update >= ?'), $failures);

check('azonos halmaz', !message_board_id_set_changed(array(2, 1), array(1, 2, 1)), $failures);
check('belepes', message_board_id_set_changed(array(1), array(1, 2)), $failures);
check('kilepes', message_board_id_set_changed(array(1, 2), array(1)), $failures);
check('ures halmaz', !message_board_id_set_changed(array(), array()), $failures);
$targets = message_board_wall_targets(array(4, 5, 4), 5);
check('kuldo kimarad', $targets === array(4), $failures);

$insert = message_board_insert_sql();
check('beszuras', str_contains($insert, 'INSERT INTO message_board'), $failures);
$reportSql = message_board_report_sql();
check('jelentes olvas', str_starts_with(ltrim($reportSql), 'SELECT') && !str_contains($reportSql, 'INSERT'), $failures);

$short = profile_report_reason('rövid');
$okReason = profile_report_reason('Ez egy indoklás a falon');
$longReason = profile_report_reason(str_repeat('a', 501));
check('rovid indok', $short === null, $failures);
check('jo indok', $okReason === 'Ez egy indoklás a falon', $failures);
check('hosszu indok', $longReason === null, $failures);

$mail = message_board_report_mail(10, 20, 30, '2026-11-03 18:00:00', (string) $emoji, 'Ez egy indoklás a falon');
check('targy', $mail['subject'] === 'Üzenőfal jelentés: 30', $failures);
check('jelento link', str_contains($mail['body'], '/adatlap/10/'), $failures);
check('jelentett link', str_contains($mail['body'], '/adatlap/20/'), $failures);
check('sorszam', str_contains($mail['body'], 'Sorszám: 30'), $failures);
check('datum', str_contains($mail['body'], '2026-11-03 18:00:00'), $failures);
check('uzenet', str_contains($mail['body'], '😀'), $failures);
check('indoklas', str_contains($mail['body'], 'Ez egy indoklás a falon'), $failures);

mgw2_api('message_board');
$marked = mgw2_sql($sql);
check('api komment', str_starts_with($marked, "-- mgw2 API message_board\n"), $failures, substr($marked, 0, 40));

$lib = file_get_contents(__DIR__ . '/../lib/message_board.php');
check('master', is_string($lib) && str_contains($lib, 'db()') && !str_contains($lib, 'db(true)'), $failures);
check('thumb250', is_string($lib) && str_contains($lib, "'thumb250'"), $failures);
check('fal push a beszuras utan', is_string($lib) && str_contains($lib, 'message_board_push_wall($memberId)'), $failures);
$reply = message_board_reply_copy('Anna');
$replyBlank = message_board_reply_copy('  ');
check('valasz cim', $reply[0] === 'Anna' && $reply[1] === 'Válasz érkezett a saját üzenőfali hozzászólásra', $failures);
check('valasz ures nev', $replyBlank[0] === 'Valaki', $failures);
check('valasz push', is_string($lib) && str_contains($lib, 'message_board_push_reply($memberId, $parentAuthor)'), $failures);
check('valasz kapcsolo', is_string($lib) && str_contains($lib, 'badge_push_mail_allowed($parentAuthorId)'), $failures);
check('jelenlet push csak valtozasra', is_string($lib) && str_contains($lib, 'message_board_id_set_changed($before, $after)') && str_contains($lib, 'MESSAGE_BOARD_NAV_ONLINE'), $failures);
check('nincs 1640854', is_string($lib) && !str_contains($lib, '1640854'), $failures);

$send = file_get_contents(__DIR__ . '/../api/message_board_send.php');
check('ures szoveg a vegponton', is_string($send) && str_contains($send, 'MESSAGE_BOARD_EMPTY_ERROR'), $failures);
$report = file_get_contents(__DIR__ . '/../api/message_board_report.php');
check('indoklas a vegponton', is_string($report) && str_contains($report, 'MESSAGE_BOARD_REASON_ERROR'), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
