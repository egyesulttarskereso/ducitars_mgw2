<?php
/**
 * Push próba szövege és az admin űrlapok illeszkedése. FCM és adatbázis nélkül.
 *
 * Futtatás: php tests/push_test.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('push_test');
require_once __DIR__ . '/../lib/push_test.php';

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

/**
 * @param array{error: string}|array{steps: list<array{alert: bool, silent: bool, navigation: string, title: string, body: string}>} $plan
 * @return list<array{alert: bool, silent: bool, navigation: string, title: string, body: string}>
 */
function steps_of(array $plan, int &$failures, string $label): array
{
    check($label . ' terv', !isset($plan['error']), $failures, $plan['error'] ?? '');
    return $plan['steps'] ?? array();
}

$now = '2026-06-01 12:00:00';
$vip = '2026-06-01 12:00:01';
$same = '2026-06-01 12:00:00';
$past = '2020-01-01 00:00:00';

check('nev level', push_test_display_name('mail_text', '&#39;') === '&#39;', $failures);
check('nev kedvenc', push_test_display_name('favourite', '&#39;') === '&#39;', $failures);
check('nev flort', push_test_display_name('wink', '&#39;') === "'", $failures);
check('nev megtekintes', push_test_display_name('seen', '&#39;') === "'", $failures);

$mail = steps_of(push_test_steps('mail_text', 10, 20, 'Anna', '', $now, 0), $failures, 'level');
check('level cim', ($mail[0]['title'] ?? '') === 'Anna' && ($mail[0]['body'] ?? '') === 'Üzenetet küldött.', $failures);
check('level nav', ($mail[0]['navigation'] ?? '') === '/uzeneteim/20' && ($mail[0]['alert'] ?? false) === true, $failures);
check('level menu', ($mail[1]['navigation'] ?? '') === '/menu' && ($mail[1]['alert'] ?? true) === false && ($mail[1]['silent'] ?? true) === false, $failures);

$photo = steps_of(push_test_steps('mail_photo', 10, 20, '  ', '', $now, 0), $failures, 'foto');
check('foto szoveg', ($photo[0]['title'] ?? '') === 'Valaki' && ($photo[0]['body'] ?? '') === 'Fényképet küldött.', $failures);

$wink = steps_of(push_test_steps('wink', 10, 20, 'Anna', '', $now, 1), $failures, 'flort');
check('flort szoveg', ($wink[0]['title'] ?? '') === 'Anna' && ($wink[0]['body'] ?? '') === 'Csókot küldött neked.', $failures);
check('flort tipus', isset(push_test_steps('wink', 10, 20, 'Anna', '', $now, 0)['error']), $failures);
check('flort mezo', (push_test_extra('wink', '8')['error'] ?? '') === 'Érvénytelen típus', $failures);
check('flort hetes', (push_test_extra('wink', '7')['value'] ?? 0) === 7, $failures);

$favVip = steps_of(push_test_steps('favourite', 10, 20, 'Anna', $vip, $now, 0), $failures, 'kedvenc vip');
check(
    'kedvenc nev',
    ($favVip[0]['title'] ?? '') === 'Anna'
        && ($favVip[0]['body'] ?? '') === 'Kedvencnek jelölt téged.'
        && ($favVip[0]['navigation'] ?? '') === '/adatlap/20/'
        && count($favVip) === 1,
    $failures
);
$favSame = steps_of(push_test_steps('favourite', 10, 20, 'Anna', $same, $now, 0), $failures, 'kedvenc azonos perc');
check('kedvenc el', ($favSame[0]['navigation'] ?? '') === '/adatlap/20/', $failures);
$favPast = steps_of(push_test_steps('favourite', 10, 20, 'Anna', $past, $now, 0), $failures, 'kedvenc regi');
check('kedvenc valaki', ($favPast[0]['title'] ?? '') === 'Kedvencnek jelöltek' && ($favPast[0]['navigation'] ?? '') === '/elofizetesem', $failures);

$seenVip = steps_of(push_test_steps('seen', 10, 20, 'Anna', $vip, $now, 0), $failures, 'megnez vip');
check('megnez nev', ($seenVip[0]['body'] ?? '') === 'Megnézte az adatlapodat.' && ($seenVip[0]['navigation'] ?? '') === '/adatlap/20/', $failures);
check('megnez menu', ($seenVip[1]['navigation'] ?? '') === '/menu', $failures);
$seenSame = steps_of(push_test_steps('seen', 10, 20, 'Anna', $same, $now, 0), $failures, 'megnez azonos perc');
check('megnez nem vip', ($seenSame[0]['title'] ?? '') === 'Megnéztek' && ($seenSame[0]['navigation'] ?? '') === '/elofizetesem', $failures);

$quiz = steps_of(push_test_steps('pair_quiz', 10, 20, '', '', $now, 0), $failures, 'parkerdes');
check('parkerdes szoveg', ($quiz[0]['title'] ?? '') === 'Valaki' && ($quiz[0]['body'] ?? '') === 'Pár-kérdést küldött neked.', $failures);
$reply = steps_of(push_test_steps('pair_quiz_reply', 10, 20, 'Anna', '', $now, 0), $failures, 'valasz');
check('valasz szoveg', ($reply[0]['title'] ?? '') === 'Anna' && ($reply[0]['body'] ?? '') === 'Megválaszolta a Pár-kérdésedet.', $failures);

$wake = steps_of(push_test_steps('hibernate', 10, 20, 'Anna', '', $now, 0), $failures, 'ebredes');
check(
    'ebredes szoveg',
    ($wake[0]['title'] ?? '') === 'Anna'
        && ($wake[0]['body'] ?? '') === 'Visszatért a hibernálásból!'
        && ($wake[0]['navigation'] ?? '') === '/adatlap/20/'
        && count($wake) === 1,
    $failures
);
$wakeBlank = steps_of(push_test_steps('hibernate', 10, 20, '', '', $now, 0), $failures, 'ebredes ures');
check('ebredes valaki', ($wakeBlank[0]['title'] ?? '') === 'Valaki', $failures);
$boardReply = steps_of(push_test_steps('board_reply', 10, 20, 'Anna', '', $now, 0), $failures, 'falvalasz');
check(
    'falvalasz szoveg',
    ($boardReply[0]['title'] ?? '') === 'Anna'
        && ($boardReply[0]['body'] ?? '') === 'Válaszolt neked az üzenőfalon.'
        && ($boardReply[0]['navigation'] ?? '') === '/profilom/uzenofal'
        && ($boardReply[0]['alert'] ?? false) === true,
    $failures
);
$pic = steps_of(push_test_steps('new_pic', 10, 20, 'Anna', '', $now, 0), $failures, 'ujkep');
check(
    'ujkep szoveg',
    ($pic[0]['title'] ?? '') === 'Anna'
        && ($pic[0]['body'] ?? '') === 'Az imént új képe(ke)t töltött fel magáról.'
        && ($pic[0]['navigation'] ?? '') === '/adatlap/20/',
    $failures
);
check(
    'ujkep kapcsolo',
    badge_push_flag_yes('active', 'yes')
        && badge_push_flag_yes('hibernated', 'yes')
        && !badge_push_flag_yes('active', 'no')
        && !badge_push_flag_yes('deleted', 'yes')
        && !badge_push_flag_yes('active', null),
    $failures
);

$inbox = steps_of(push_test_steps('inbox', 10, 0, '', '', $now, 0), $failures, 'lista');
check('lista', ($inbox[0]['navigation'] ?? '') === '/uzeneteim' && ($inbox[0]['title'] ?? '') === 'Új üzeneted érkezett', $failures);
$event = steps_of(push_test_steps('contacts_event', 10, 0, '', '', $now, 0), $failures, 'esemeny');
check('esemeny', ($event[0]['navigation'] ?? '') === '/kapcsolataim' && ($event[0]['alert'] ?? false) === true, $failures);
$menu = steps_of(push_test_steps('menu_silent', 10, 0, '', '', $now, 0), $failures, 'menu');
check('menu', ($menu[0]['navigation'] ?? '') === '/menu' && ($menu[0]['silent'] ?? true) === false && count($menu) === 1, $failures);
$thread = steps_of(push_test_steps('thread_silent', 10, 20, '', '', $now, 0), $failures, 'szal');
check('szal', ($thread[0]['alert'] ?? true) === false && ($thread[0]['silent'] ?? true) === false && ($thread[0]['navigation'] ?? '') === '/uzeneteim/20', $failures);
$board = steps_of(push_test_steps('board', 10, 0, '', '', $now, 0), $failures, 'fal');
check('fal', ($board[0]['silent'] ?? false) === true && ($board[0]['navigation'] ?? '') === '/profilom/uzenofal', $failures);
$online = steps_of(push_test_steps('board_online', 10, 0, '', '', $now, 0), $failures, 'jelenlet');
check('jelenlet', ($online[0]['silent'] ?? false) === true && ($online[0]['navigation'] ?? '') === '/profilom/uzenofal/online', $failures);
$contacts = steps_of(push_test_steps('contacts_silent', 10, 0, '', '', $now, 0), $failures, 'kapcsolat');
check('kapcsolat', ($contacts[0]['alert'] ?? true) === false && ($contacts[0]['silent'] ?? true) === false && ($contacts[0]['navigation'] ?? '') === '/kapcsolataim', $failures);

$mailOff = steps_of(push_test_steps('mail_text', 10, 20, 'Anna', '', $now, 0, false), $failures, 'level ki');
check('level ki csend', ($mailOff[0]['alert'] ?? true) === false && ($mailOff[0]['title'] ?? 'x') === '' && ($mailOff[0]['navigation'] ?? '') === '/uzeneteim/20', $failures);
check('level ki menu', ($mailOff[1]['navigation'] ?? '') === '/menu' && ($mailOff[1]['alert'] ?? true) === false, $failures);
$favOff = steps_of(push_test_steps('favourite', 10, 20, 'Anna', $vip, $now, 0, false), $failures, 'kedvenc ki');
check('kedvenc ki', count($favOff) === 1 && ($favOff[0]['alert'] ?? true) === false && ($favOff[0]['navigation'] ?? '') === '/kapcsolataim', $failures);
$seenOff = steps_of(push_test_steps('seen', 10, 20, 'Anna', $vip, $now, 0, false), $failures, 'megnez ki');
check('megnez ki', count($seenOff) === 1 && ($seenOff[0]['alert'] ?? true) === false && ($seenOff[0]['navigation'] ?? '') === '/menu', $failures);
$wakeOn = steps_of(push_test_steps('hibernate', 10, 20, 'Anna', '', $now, 0, false), $failures, 'ebredes kapcsolo nelkul');
check('ebredes marad', ($wakeOn[0]['alert'] ?? false) === true, $failures);
$replyOff = steps_of(push_test_steps('board_reply', 10, 20, 'Anna', '', $now, 0, false), $failures, 'falvalasz ki');
check('falvalasz ki', ($replyOff[0]['alert'] ?? true) === false && ($replyOff[0]['title'] ?? 'x') === '' && ($replyOff[0]['navigation'] ?? '') === '/profilom/uzenofal', $failures);
check('oszlop level', push_test_column('mail_photo') === 'alert_push_mail', $failures);
check('oszlop parkerdes', push_test_column('pair_quiz') === 'alert_push_mail' && push_test_column('pair_quiz_reply') === 'alert_push_mail', $failures);
check('oszlop fal', push_test_column('board_reply') === 'alert_push_mail', $failures);
check('oszlop kedvenc', push_test_column('favourite') === 'alert_push_favourite', $failures);
check('oszlop latta', push_test_column('seen') === 'alert_push_seen_me', $failures);
check('oszlop nincs', push_test_column('inbox') === null, $failures);
check('tabla aktiv', push_test_datas_table('active') === 'members_datas', $failures);
check('tabla hibernalt', push_test_datas_table('hibernated') === 'members_datas_hibernated', $failures);
check('tabla torolt', push_test_datas_table('deleted') === 'members_datas_archive', $failures);
check('tabla idegen', push_test_datas_table('registeredx') === null, $failures);

check('azonos id', isset(push_test_steps('mail_text', 10, 10, 'Anna', '', $now, 0)['error']), $failures);
check('ismeretlen', (push_test_steps('nincs', 10, 20, '', '', $now, 0)['error'] ?? '') === 'Ismeretlen push', $failures);

$catalog = require __DIR__ . '/../admin/catalog.php';
$spec = push_test_spec();
$push = $catalog['push'] ?? array();
$forms = $catalog['forms'] ?? array();
check('katalogus kulcs', array_keys($push) === array_keys($spec), $failures);
foreach ($spec as $tool => $row) {
    $names = array();
    foreach ($push[$tool]['fields'] as $field) {
        $names[] = $field['name'];
    }
    $expect = array('recipient_id');
    if ($row['sender']) {
        $expect[] = 'sender_id';
    }
    if ($row['extra'] !== '') {
        $expect[] = $row['extra'];
    }
    check('mezok ' . $tool, $names === $expect, $failures, implode(',', $names));
}
foreach (array('badge_push_mail', 'badge_push_thread', 'badge_push_board', 'badge_push_board_online', 'badge_push_event', 'badge_push_hibernate', 'badge_push_wink', 'badge_push_board_reply', 'badge_push_new_pic', 'badge_push_seen') as $old) {
    check('kezi nelkul ' . $old, !isset($forms[$old]), $failures);
}

$index = (string) file_get_contents(__DIR__ . '/../admin/index.php');
check('suti kulcs', str_contains($index, "input.name === 'bad_api_key'"), $failures);
check('suti path', str_contains($index, 'Max-Age=31536000'), $failures);
check('push blokk', str_contains($index, 'id="push-lathato"') && str_contains($index, 'id="push-csendes"') && str_contains($index, 'push_test_is_visible') && str_contains($index, 'push_send.php'), $failures);
check('menu', str_contains($index, 'href="#automatikus"') && str_contains($index, 'href="#kezi"') && str_contains($index, 'href="#push-lathato"') && str_contains($index, 'href="#push-csendes"') && str_contains($index, 'href="#karbantartas"'), $failures);
$visibleTools = array();
$silentTools = array();
foreach (array_keys($spec) as $tool) {
    if (push_test_is_visible($tool)) {
        $visibleTools[] = $tool;
    } else {
        $silentTools[] = $tool;
    }
}
check(
    'lathato blokk',
    $visibleTools === array('mail_text', 'mail_photo', 'wink', 'favourite', 'seen', 'pair_quiz', 'pair_quiz_reply', 'hibernate', 'board_reply', 'new_pic', 'inbox', 'contacts_event'),
    $failures,
    implode(',', $visibleTools)
);
check(
    'csendes blokk',
    $silentTools === array('thread_silent', 'menu_silent', 'board', 'board_online', 'contacts_silent'),
    $failures,
    implode(',', $silentTools)
);
$badgeLib = file_get_contents(__DIR__ . '/../lib/badge_push.php');
check('fal vegpont kapcsolo', is_string($badgeLib) && str_contains($badgeLib, 'badge_push_mail_allowed($memberId)'), $failures);
check('eredmeny gomb', str_contains($index, 'Eredményre ugrás') && str_contains($index, 'href="#eredmeny"'), $failures);
check('nincs auto ugras', !str_contains($index, "location.hash"), $failures);

if ($failures > 0) {
    echo $failures . " failed\n";
    exit(1);
}
echo "ok\n";
