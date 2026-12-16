<?php
/**
 * Csevegés szál: kurzor, lap, SQL alak. Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/messages_thread.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/messages_thread.php';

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

check('mail shard 100870', shard_mail_table(100870) === 'mail_0870', $failures, (string) shard_mail_table(100870));
check('mail shard 100001', shard_mail_table(100001) === 'mail_0001', $failures, (string) shard_mail_table(100001));
check('contacts shard 100001', shard_contacts_table(100001) === 'contacts_0001', $failures, (string) shard_contacts_table(100001));
check('photos shard 100001', shard_photos_table(100001) === 'photos_01', $failures, (string) shard_photos_table(100001));

check('hianyzo partner', messages_thread_parse(array())['error'] === 'Érvénytelen partner', $failures);
check('ures partner', messages_thread_parse(array('partner_id' => ''))['error'] === 'Érvénytelen partner', $failures);
check('nulla partner', messages_thread_parse(array('partner_id' => 0))['error'] === 'Érvénytelen partner', $failures);
check('negativ partner', messages_thread_parse(array('partner_id' => -1))['error'] === 'Érvénytelen partner', $failures);
check('szoveg partner', messages_thread_parse(array('partner_id' => 'abc'))['error'] === 'Érvénytelen partner', $failures);
check('vezeto nulla partner', messages_thread_parse(array('partner_id' => '0100001'))['error'] === 'Érvénytelen partner', $failures);
check('tul nagy partner', messages_thread_parse(array('partner_id' => MESSAGES_THREAD_MEMBER_MAX + 1))['error'] === 'Érvénytelen partner', $failures);
$open = messages_thread_parse(array('partner_id' => 100001));
check('partner 100001', !isset($open['error']) && $open['partner_id'] === 100001 && $open['before'] === null && $open['after'] === null && $open['trash'] === false, $failures);
check('szoveges partner', messages_thread_parse(array('partner_id' => '100001'))['partner_id'] === 100001, $failures);
check('sajat azonosito', messages_thread_is_self(100870, 100870) === true, $failures);
check('masik azonosito', messages_thread_is_self(100870, 100001) === false, $failures);

check('trash hiba', messages_thread_parse(array('partner_id' => 100001, 'trash' => 'abc'))['error'] === 'Érvénytelen trash', $failures);
$trashBody = messages_thread_parse(array('partner_id' => 100001, 'trash' => '1'));
check('trash igaz', !isset($trashBody['error']) && $trashBody['trash'] === true, $failures);

$beforeOnly = messages_thread_parse(array('partner_id' => 100001, 'before_id' => 5));
check('felkurzor', $beforeOnly['error'] === 'Érvénytelen kurzor', $failures);
$badTime = messages_thread_parse(array(
    'partner_id' => 100001,
    'before_id' => 5,
    'before_time' => '2026-02-30 00:00:00',
));
check('ervenytelen ido', $badTime['error'] === 'Érvénytelen kurzor', $failures);
$both = messages_thread_parse(array(
    'partner_id' => 100001,
    'before_id' => 5,
    'before_time' => '2026-09-01 12:00:00',
    'after_id' => 9,
    'after_time' => '2026-09-02 12:00:00',
));
check('ket kurzor', $both['error'] === 'Érvénytelen kurzor', $failures);
$before = messages_thread_parse(array(
    'partner_id' => '100001',
    'before_id' => '15',
    'before_time' => ' 2026-09-01 08:05:06 ',
));
check(
    'before kurzor',
    !isset($before['error']) && $before['before'] === array('id' => 15, 'time' => '2026-09-01 08:05:06') && $before['after'] === null,
    $failures
);

check('active lathato', messages_thread_partner_visible('active'), $failures);
check('torolt lathato', messages_thread_partner_visible('deleted'), $failures);
check('hibernalt lathato', messages_thread_partner_visible('hibernated'), $failures);
check('registered rejtett', !messages_thread_partner_visible('registered'), $failures);
check('gold rejtett', !messages_thread_partner_visible('gold'), $failures);

check('hajadon', messages_thread_marital_status('hajadon / n&#337;tlen', 'nő') === 'hajadon', $failures);
check('notlen', messages_thread_marital_status('hajadon / nőtlen', 'férfi') === 'nőtlen', $failures);
check('elvalt marad', messages_thread_marital_status('elvált', 'nő') === 'elvált', $failures);
check('kor nulla', messages_thread_age(0) === null, $failures);
check('kor 30', messages_thread_age('30') === 30, $failures);
check('kor tul nagy', messages_thread_age(121) === null, $failures);
check('nulla latas', messages_thread_seen('0000-00-00 00:00:00') === null, $failures);
check('latas megmarad', messages_thread_seen('2026-09-01 10:00:00') === '2026-09-01 10:00:00', $failures);

$urls = messages_thread_attachment_urls('kep.jpg  masik.jpg');
check('ket csatolmany', count($urls) === 2, $failures, (string) count($urls));
check('csatolmany utvonala', isset($urls[0]) && str_contains($urls[0], '/attache_pic/kep.jpg'), $failures, $urls[0] ?? '');
check('ures csatolmany', messages_thread_attachment_urls('  ') === array(), $failures);

$empty = messages_thread_page(array(), true);
check('ures lap', $empty['has_more'] === false && $empty['messages'] === array() && $empty['oldest_id'] === null && $empty['newest_id'] === null, $failures);

$pageSize = MESSAGES_THREAD_PAGE_SIZE;
$probed = $pageSize + 1;
$desc = array();
for ($id = $probed; $id >= 1; $id--) {
    $desc[] = array('id' => $id, 'send_time' => '2026-09-01 12:00:' . str_pad((string) $id, 2, '0', STR_PAD_LEFT));
}
$opened = messages_thread_page($desc, true);
check('megnyitas has_more', $opened['has_more'] === true && count($opened['messages']) === $pageSize, $failures);
check('megnyitas legregebbi', $opened['oldest_id'] === 2, $failures, (string) $opened['oldest_id']);
check('megnyitas legujabb', $opened['newest_id'] === $probed, $failures, (string) $opened['newest_id']);
check('megnyitas novekvo', $opened['messages'][0]['id'] === 2 && $opened['messages'][$pageSize - 1]['id'] === $probed, $failures);

$asc = array();
for ($id = 1; $id <= $probed; $id++) {
    $asc[] = array('id' => $id, 'send_time' => '2026-09-01 12:00:' . str_pad((string) $id, 2, '0', STR_PAD_LEFT));
}
$newer = messages_thread_page($asc, false);
check('frissites has_more', $newer['has_more'] === true && count($newer['messages']) === $pageSize, $failures);
check('frissites eleje', $newer['oldest_id'] === 1 && $newer['newest_id'] === $pageSize, $failures, (string) $newer['newest_id']);

$exact = array();
for ($id = 3; $id >= 1; $id--) {
    $exact[] = array('id' => $id, 'send_time' => '2026-09-0' . $id . ' 00:00:00');
}
$exactPage = messages_thread_page($exact, true);
check('pontos lap', $exactPage['has_more'] === false && $exactPage['oldest_id'] === 1 && $exactPage['newest_id'] === 3, $failures);

$openSql = messages_thread_sql('ducitars_mail', 'mail_0870', 'open', false);
check('mail 0870', str_contains($openSql, '`ducitars_mail`.`mail_0870`'), $failures);
check('szemetes kimarad', str_contains($openSql, "folder_name <> 'Szemetes'"), $failures);
check('partner kifejezes', str_contains($openSql, 'IF(sender_id = ?, recipient_id, sender_id) = ?'), $failures);
check('csokkeno', str_contains($openSql, 'ORDER BY send_time DESC, id DESC'), $failures);
check('limit 41', str_contains($openSql, 'LIMIT ' . (MESSAGES_THREAD_PAGE_SIZE + 1)), $failures);
check('harom kotott', substr_count($openSql, '?') === 3, $failures, (string) substr_count($openSql, '?'));
check('nincs ablakfuggveny', !str_contains($openSql, 'ROW_NUMBER'), $failures);
check('is_ai', str_contains($openSql, 'is_ai'), $failures);

$beforeSql = messages_thread_sql('ducitars_mail', 'mail_0870', 'before', false);
check('before hatar', str_contains($beforeSql, 'send_time < ?') && str_contains($beforeSql, 'id < ?'), $failures);
check('before hat kotott', substr_count($beforeSql, '?') === 6, $failures, (string) substr_count($beforeSql, '?'));

$afterSql = messages_thread_sql('ducitars_mail', 'mail_0870', 'after', false);
check('after hatar', str_contains($afterSql, 'send_time > ?') && str_contains($afterSql, 'id > ?'), $failures);
check('after novekvo', str_contains($afterSql, 'ORDER BY send_time ASC, id ASC'), $failures);

$trashSql = messages_thread_sql('ducitars_mail', 'mail_0870', 'open', true);
check('szemetes egyenlo', str_contains($trashSql, "folder_name = 'Szemetes'"), $failures);
check('szemetesnel nincs kizart', !str_contains($trashSql, "folder_name <> 'Szemetes'"), $failures);

$mark = messages_thread_mark_sql('ducitars_mail', 'mail_0870', false);
check('olvasott update', str_contains($mark, "SET status = 'Read'") && str_contains($mark, "status = 'Unread'"), $failures);
check('olvasott nem irja a repliedet', !str_contains($mark, 'Replied'), $failures);
check('bejovo irany', str_contains($mark, "recipient_id = ?\n  AND sender_id = ?"), $failures);

$markOut = messages_thread_mark_outgoing_sql('ducitars_mail', 'mail_0870', false);
check('sajat kimenő olvasott', str_contains($markOut, "SET status = 'Read'") && str_contains($markOut, "sender_id = ?\n  AND recipient_id = ?"), $failures);

$markIds = messages_thread_mark_ids_sql('ducitars_mail', 'mail_0870', false, 2);
check('ket id', substr_count($markIds, '?') === 5, $failures, (string) substr_count($markIds, '?'));

$read = messages_thread_read_sql('ducitars_mail', 'mail_0001', false);
check('partner shard', str_contains($read, '`ducitars_mail`.`mail_0001`'), $failures);
check('olvasottsag limit', str_contains($read, 'LIMIT 1'), $failures);

$partnerStatus = messages_thread_partner_status_sql('ducitars_mail', 'mail_0001', 2);
check('kimenő státusz a partner shardján', str_contains($partnerStatus, '`ducitars_mail`.`mail_0001`') && str_contains($partnerStatus, 'send_time IN (?,?)'), $failures);
check('kimenő státusz owner küldő címzett', substr_count($partnerStatus, '?') === 5, $failures, (string) substr_count($partnerStatus, '?'));

$header = messages_thread_header_sql();
check('harom adattabla', str_contains($header, 'members_datas_archive') && str_contains($header, 'members_datas_hibernated'), $failures);
check('24 perc', str_contains($header, 'UNIX_TIMESTAMP() - 1440'), $failures);
check('varos', str_contains($header, 'city.nev'), $failures);
check('vip plusz a sajat tablabol', str_contains($header, 'pay_vipplus_mode'), $failures);
check('lathato statusz', str_contains($header, "m.status IN ('active', 'deleted', 'hibernated')"), $failures);
check('nincs gold', !str_contains($header, 'gold'), $failures);
check('nincs registered', !str_contains($header, 'registered'), $failures);
check('fejlec ot kotott', substr_count($header, '?') === 5, $failures, (string) substr_count($header, '?'));
check('fejlec last_seen regi kattintas', str_contains($header, 'seen.seen_unix') && str_contains($header, 'last_click_time > 0'), $failures);
check('fejlec online ablak ket helyen', substr_count($header, 'UNIX_TIMESTAMP() - 1440') === 2, $failures);

$presence = messages_thread_presence_sql();
check('jelenlet 24 perc', substr_count($presence, 'UNIX_TIMESTAMP() - 1440') === 2, $failures);
check('jelenlet last_login', str_contains($presence, 'll.last_login_time'), $failures);
check('jelenlet regi kattintas', str_contains($presence, 'seen.seen_unix') && str_contains($presence, 'last_click_time > 0'), $failures);
check('jelenlet ot kotott', substr_count($presence, '?') === 5, $failures, (string) substr_count($presence, '?'));
check('nulla datum ures', messages_thread_seen('0000-00-00 00:00:00') === null, $failures);

$ban = messages_thread_ban_sql('ducitars_contacts', 'contacts_0001');
check('tiltott', str_contains($ban, "contact_type = 'tiltott'") && str_contains($ban, '`ducitars_contacts`.`contacts_0001`'), $failures);

mgw2_api('messages_thread');
$marked = mgw2_sql($openSql);
check('api komment', str_starts_with($marked, "-- mgw2 API messages_thread\n"), $failures, substr($marked, 0, 40));

$lib = file_get_contents(__DIR__ . '/../lib/messages_thread.php');
check('a lekerdezes a masteren megy', is_string($lib) && str_contains($lib, 'db()') && !str_contains($lib, 'db(true)'), $failures);
check('a keses indoka a kommentben van', is_string($lib) && str_contains($lib, 'A slave másodperces késése'), $failures);
check('thumb250', is_string($lib) && str_contains($lib, "'thumb250'"), $failures);

$contract = file_get_contents(__DIR__ . '/../.docs/openapi.yaml');
$threadContract = '';
if (is_string($contract)) {
    $threadStart = strpos($contract, '  /messages_thread:');
    $threadEnd = $threadStart === false ? false : strpos($contract, '  /message_templates:', $threadStart);
    if ($threadStart !== false && $threadEnd !== false) {
        $threadContract = substr($contract, $threadStart, $threadEnd - $threadStart);
    }
}
check('openapi messages max 40', str_contains($threadContract, "messages:\n                    type: array\n                    maxItems: 40"), $failures);

$endpoint = file_get_contents(__DIR__ . '/../api/messages_thread.php');
check('a vegpont ellenorzi a partnert', is_string($endpoint) && str_contains($endpoint, 'messages_thread_parse'), $failures);
check('a sajat partner tiltott', is_string($endpoint) && str_contains($endpoint, 'messages_thread_is_self'), $failures);
check('a valaszban has_more', is_string($endpoint) && str_contains($endpoint, 'messages_thread_for_member'), $failures);

$threadFn = new ReflectionFunction('messages_thread_for_member');
$threadFile = file($threadFn->getFileName());
$threadBody = is_array($threadFile)
    ? implode('', array_slice($threadFile, $threadFn->getStartLine() - 1, $threadFn->getEndLine() - $threadFn->getStartLine() + 1))
    : '';
check('a valasz tetejen remaining_mails', str_contains($threadBody, "'remaining_mails' => badge_remaining_mails(\$memberId)"), $failures);
check('a valasz tetejen online', str_contains($threadBody, "'online' => \$presence['online']"), $failures);
check('a valasz tetejen last_seen', str_contains($threadBody, "'last_seen' => \$presence['last_seen']"), $failures);
check('a kimenő státusz a partner példánya', str_contains($threadBody, 'messages_thread_apply_partner_read($memberId, $partnerId'), $failures);
check(
    'a jelenlet a partner sorat olvassa',
    str_contains($threadBody, 'messages_thread_presence($memberId, $partnerId)')
        && !str_contains($threadBody, 'messages_thread_presence($partnerId, $memberId)'),
    $failures
);
check('megnyitaskor a partner kap csendes pusht', str_contains($threadBody, 'messages_thread_notify_read($memberId, $partnerId, $marked)'), $failures);

$markFn = new ReflectionFunction('messages_thread_mark_returned');
$markFile = file($markFn->getFileName());
$markBody = is_array($markFile)
    ? implode('', array_slice($markFile, $markFn->getStartLine() - 1, $markFn->getEndLine() - $markFn->getStartLine() + 1))
    : '';
check('frissiteskor a bejovo valtozas kuld pusht', str_contains($markBody, 'messages_thread_notify_read($memberId, $partnerId, $affected)'), $failures);

$outFn = new ReflectionFunction('messages_thread_mark_outgoing_returned');
$outFile = file($outFn->getFileName());
$outBody = is_array($outFile)
    ? implode('', array_slice($outFile, $outFn->getStartLine() - 1, $outFn->getEndLine() - $outFn->getStartLine() + 1))
    : '';
check('a sajat kimeno nem kuld pusht', !str_contains($outBody, 'messages_thread_notify_read'), $failures);
check(
    'a csendes push a partnernek megy, a szal a nezo',
    is_string($lib) && str_contains($lib, 'badge_push_thread($partnerId, $readerId, false)'),
    $failures
);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
