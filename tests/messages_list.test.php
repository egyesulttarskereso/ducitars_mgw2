<?php
/**
 * Üzenetlista: offset, lapméret, has_more, SQL alak.
 * Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/messages_list.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/messages_list.php';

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

check('hianyzo offset', messages_list_parse_offset(null, false) === 0, $failures);
check('ures offset', messages_list_parse_offset('', true) === 0, $failures);
check('szokozos offset', messages_list_parse_offset('  10 ', true) === 10, $failures);
check('szam offset', messages_list_parse_offset(20, true) === 20, $failures);
check('nulla offset', messages_list_parse_offset(0, true) === 0, $failures);
check('szoveges nulla', messages_list_parse_offset('0', true) === 0, $failures);
check('max offset', messages_list_parse_offset((string) MESSAGES_LIST_OFFSET_MAX, true) === MESSAGES_LIST_OFFSET_MAX, $failures);
check('tul nagy offset', messages_list_parse_offset((string) (MESSAGES_LIST_OFFSET_MAX + 1), true) === null, $failures);
check('negativ offset', messages_list_parse_offset(-1, true) === null, $failures);
check('tort offset', messages_list_parse_offset('10.5', true) === null, $failures);
check('szoveg offset', messages_list_parse_offset('abc', true) === null, $failures);
check('vezeto nulla', messages_list_parse_offset('010', true) === null, $failures);
check('logikai offset', messages_list_parse_offset(true, true) === null, $failures);

check('hianyzo trash', messages_list_parse_trash(null, false) === false, $failures);
check('ures trash', messages_list_parse_trash('', true) === false, $failures);
check('hamis trash', messages_list_parse_trash(false, true) === false, $failures);
check('nulla trash', messages_list_parse_trash(0, true) === false, $failures);
check('szoveges nulla trash', messages_list_parse_trash('0', true) === false, $failures);
check('false szoveg trash', messages_list_parse_trash('false', true) === false, $failures);
check('igaz trash', messages_list_parse_trash(true, true) === true, $failures);
check('egyes trash', messages_list_parse_trash(1, true) === true, $failures);
check('egyes szoveg trash', messages_list_parse_trash('1', true) === true, $failures);
check('true szoveg trash', messages_list_parse_trash(' true ', true) === true, $failures);
check('szoveg trash', messages_list_parse_trash('abc', true) === null, $failures);
check('kettes trash', messages_list_parse_trash(2, true) === null, $failures);

$empty = messages_list_page(array());
check('ures lap', $empty['has_more'] === false && $empty['results'] === array(), $failures);
$exact = messages_list_page(range(1, MESSAGES_LIST_PAGE_SIZE));
check('pont tiz', $exact['has_more'] === false && count($exact['results']) === MESSAGES_LIST_PAGE_SIZE, $failures);
$more = messages_list_page(range(1, MESSAGES_LIST_PAGE_SIZE + 1));
check('tizenegybol tiz', $more['has_more'] === true && count($more['results']) === MESSAGES_LIST_PAGE_SIZE, $failures);
check('a tizenegyedik kimarad', $more['results'][MESSAGES_LIST_PAGE_SIZE - 1] === MESSAGES_LIST_PAGE_SIZE, $failures);

$sql = messages_list_sql('ducitars_mail', 'mail_0870', 20);
check('mail shard a sqlben', str_contains($sql, '`ducitars_mail`.`mail_0870`'), $failures);
check('szemetes kimarad', str_contains($sql, "folder_name <> 'Szemetes'"), $failures);
check('24 perc', str_contains($sql, 'UNIX_TIMESTAMP() - 1440'), $failures);
check('elonezet 80', str_contains($sql, 'LEFT(lm.txt, 80)'), $failures);
check('active datas', str_contains($sql, "m.status = 'active'"), $failures);
check('archive', str_contains($sql, 'members_datas_archive'), $failures);
check('hibernated', str_contains($sql, 'members_datas_hibernated'), $failures);
check('harom statusz', str_contains($sql, "m.status IN ('active', 'deleted', 'hibernated')"), $failures);
check('sajat kizart', str_contains($sql, 'lm.partner_id <> ?'), $failures);
check('nulla partner kizart', str_contains($sql, 'lm.partner_id <> 0'), $failures);
check('nincs gold', !str_contains($sql, 'gold'), $failures);
check('nincs registered', !str_contains($sql, 'registered'), $failures);
check('nincs ablakfuggveny', !str_contains($sql, 'ROW_NUMBER') && !str_contains($sql, 'PARTITION BY'), $failures);
check('nincs utf8mb4', !str_contains($sql, 'utf8mb4'), $failures);
check('nincs CONVERT', !str_contains($sql, 'CONVERT'), $failures);
check('limit 11', str_contains($sql, 'LIMIT 11 OFFSET 20'), $failures);
check('het kotott parameter', substr_count($sql, '?') === 7, $failures, (string) substr_count($sql, '?'));
mgw2_api('messages');
$marked = mgw2_sql($sql);
check('api komment', str_starts_with($marked, "-- mgw2 API messages\n"), $failures, substr($marked, 0, 32));
check('egy api komment', substr_count($marked, '-- mgw2 API ') === 1, $failures);
check('a szemetes nem egyenlo', !str_contains($sql, "folder_name = 'Szemetes'"), $failures);

$trashSql = messages_list_sql('ducitars_mail', 'mail_0870', 0, true);
check('szemetes egyenlo', substr_count($trashSql, "folder_name = 'Szemetes'") === 2, $failures, (string) substr_count($trashSql, "folder_name = 'Szemetes'"));
check('szemetesnel nincs kizart', !str_contains($trashSql, "folder_name <> 'Szemetes'"), $failures);
check('szemetes limit', str_contains($trashSql, 'LIMIT 11 OFFSET 0'), $failures);

$endpoint = file_get_contents(__DIR__ . '/../api/messages.php');
check('a vegpont ellenorzi az offsetet', is_string($endpoint) && str_contains($endpoint, 'messages_list_request_offset'), $failures);
check('a valaszban has_more', is_string($endpoint) && str_contains($endpoint, 'has_more'), $failures);
$lib = file_get_contents(__DIR__ . '/../lib/messages_list.php');
check('a lekerdezes a masteren megy', is_string($lib) && str_contains($lib, 'db()') && !str_contains($lib, 'db(true)'), $failures);
check('a lista fotoja is a masteren megy', is_string($lib) && str_contains($lib, 'messages_search_photo_urls($memberId, $pageIds, false)'), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
