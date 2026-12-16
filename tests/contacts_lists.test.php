<?php
/**
 * Kapcsolataim listák: lapablak, SQL-szűrés, kártya. Adatbázis nélkül.
 *
 * Futtatás: php tests/contacts_lists.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('contacts');
require_once __DIR__ . '/../lib/contacts_lists.php';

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

$all = contacts_lists_parse(array());
check('ures body kilenc', isset($all['sections']) && count($all['sections']) === 9, $failures);
check('ures events lap', isset($all['sections']['events']) && $all['sections']['events']['limit'] === 20 && $all['sections']['events']['offset'] === 0, $failures);
check('ures seen lap', isset($all['sections']['seen_me']) && $all['sections']['seen_me']['limit'] === 10, $failures);
check('ures favorited lap', isset($all['sections']['favorited_by']) && $all['sections']['favorited_by']['limit'] === 10, $failures);
$blank = contacts_lists_parse(array('section' => '', 'offset' => '', 'limit' => '  '));
check('ures mezok mind', isset($blank['sections']) && count($blank['sections']) === 9, $failures);
check('offset section nelkul', isset(contacts_lists_parse(array('offset' => 0))['error']), $failures);
check('limit section nelkul', isset(contacts_lists_parse(array('limit' => 10))['error']), $failures);
check('rossz section', isset(contacts_lists_parse(array('section' => 'kedvenc'))['error']), $failures);
check('offset 500', isset(contacts_lists_parse(array('section' => 'favorites', 'offset' => 500))['error']), $failures);
check('offset szo', isset(contacts_lists_parse(array('section' => 'favorites', 'offset' => '20a'))['error']), $failures);
check('limit 0', isset(contacts_lists_parse(array('section' => 'events', 'limit' => 0))['error']), $failures);
check('limit 21', isset(contacts_lists_parse(array('section' => 'events', 'limit' => 21))['error']), $failures);
$page = contacts_lists_parse(array('section' => 'favorites', 'offset' => '20', 'limit' => 15));
check(
    'egy section',
    isset($page['sections']['favorites']) && count($page['sections']) === 1
        && $page['sections']['favorites']['offset'] === 20
        && $page['sections']['favorites']['limit'] === 15,
    $failures
);
$eventPage = contacts_lists_parse(array('section' => 'events'));
check('events alap limit', isset($eventPage['sections']['events']) && $eventPage['sections']['events']['limit'] === 20 && $eventPage['sections']['events']['offset'] === 0, $failures);

$first = contacts_lists_fetch_size(0, 20);
check('elso lap probe', $first['take'] === 20 && $first['probe'] === 21, $failures);
$edge = contacts_lists_fetch_size(490, 20);
check('500-as ablak', $edge['take'] === 10 && $edge['probe'] === 10, $failures);
$last = contacts_lists_fetch_size(499, 1);
check('utolso sor', $last['take'] === 1 && $last['probe'] === 1, $failures);
$paged = contacts_lists_page(array(array('id' => 1), array('id' => 2), array('id' => 3)), 2);
check('has more', $paged['has_more'] === true && count($paged['results']) === 2, $failures);
$end = contacts_lists_page(array(array('id' => 1)), 10);
check('nincs tobb', $end['has_more'] === false && count($end['results']) === 1, $failures);

$memberId = 100501;
$db = 'ducitars_contacts';
$table = 'contacts_0501';
$events = contacts_lists_statements('events', $memberId, $db, $table, 0, 21);
$favorited = contacts_lists_statements('favorited_by', $memberId, $db, $table, 0, 11);
$favorites = contacts_lists_statements('favorites', $memberId, $db, $table, 20, 21);
$blocked = contacts_lists_statements('blocked', $memberId, $db, $table, 0, 21);
$uninteresting = contacts_lists_statements('uninteresting', $memberId, $db, $table, 0, 21);
$seenMe = contacts_lists_statements('seen_me', $memberId, $db, $table, 0, 11);
$unseen = contacts_lists_statements('seen_unseen', $memberId, $db, $table, 0, 11);
$letters = contacts_lists_statements('correspondents', $memberId, $db, $table, 0, 11);
$seen = contacts_lists_statements('seen', $memberId, $db, $table, 0, 11);
check('sql ok', $events !== null && $favorited !== null && $favorites !== null && $blocked !== null && $uninteresting !== null && $seenMe !== null && $unseen !== null && $letters !== null && $seen !== null, $failures);

$eventSql = $events['list']['sql'];
check('esemeny active', str_contains($eventSql, "m.status = 'active'") && !str_contains($eventSql, 'hibernated'), $failures);
check('esemeny nap', str_contains($eventSql, 'GROUP BY what, who, DATE(`when`)') && str_contains($eventSql, 'LIMIT 21 OFFSET 0'), $failures);
check('esemeny nincs forum', !str_contains($eventSql, 'topics'), $failures);
check('esemeny parameter', $events['list']['types'] === 'ii' && $events['list']['params'] === array($memberId, $memberId), $failures);
check('esemeny szamlalo', !str_contains($events['count']['sql'], 'LIMIT') && str_contains($events['count']['sql'], "m.status = 'active'"), $failures);

$favBy = $favorited['list']['sql'];
check('naluk kozponti', str_contains($favBy, '`ducitars_contacts`.`contacts`') && !str_contains($favBy, 'contacts_0501'), $failures);
check('naluk sorrend', str_contains($favBy, 'contact_id = ?') && str_contains($favBy, 'ORDER BY ml.last_login_time DESC'), $failures);
check('naluk tipus', $favorited['list']['params'][1] === 'kedvenc', $failures);

$favSql = $favorites['list']['sql'];
check('kedvenc shard', str_contains($favSql, '`ducitars_contacts`.`contacts_0501`') && str_contains($favSql, 'owner_id = ?') && $favorites['list']['params'][1] === 'kedvenc', $failures);
check('kedvenc active', str_contains($favSql, "m.status = 'active'") && str_contains($favSql, 'LIMIT 21 OFFSET 20'), $failures);
check('tiltott tipus', $blocked['list']['params'][1] === 'tiltott', $failures);
check('erdektelen bajt', $uninteresting['list']['params'][1] === to_db_charset('érdektelen'), $failures);

$letterSql = $letters['list']['sql'];
check('level tipus', $letters['list']['params'][1] === to_db_charset('levél'), $failures);
check('level harom statusz', str_contains($letterSql, "'deleted'") && str_contains($letterSql, "'hibernated'") && str_contains($letterSql, 'members_datas_archive') && str_contains($letterSql, 'members_datas_hibernated'), $failures);
check('level nincs registered', !str_contains($letterSql, 'registered') && !str_contains($letterSql, 'gold'), $failures);

$seenMeSql = $seenMe['list']['sql'];
check('lattak hibernalt', str_contains($seenMeSql, "m.status IN ('active', 'hibernated')") && str_contains($seenMeSql, 'members_datas_hibernated') && str_contains($seenMeSql, "what = 'megnez'"), $failures);
check('lattak nincs torolt', !str_contains($seenMeSql, 'members_datas_archive'), $failures);

$unseenSql = $unseen['list']['sql'];
check('nem latta', str_contains($unseenSql, 'NOT IN') && str_contains($unseenSql, "m.status = 'active'") && $unseen['list']['types'] === 'iii', $failures);
check('nem latta nem szuri a tiltast', !str_contains($unseenSql, 'érdektelen') && !str_contains($unseenSql, 'tiltott') && !str_contains($unseenSql, 'kedvenc'), $failures);

$seenSql = $seen['list']['sql'];
check('lattad', str_contains($seenSql, 'whom AS user_id') && str_contains($seenSql, 'who = ?') && str_contains($seenSql, "m.status = 'active'"), $failures);
check('varos left', str_contains($eventSql, 'LEFT JOIN city') && str_contains($favSql, 'LEFT JOIN city') && str_contains($seenMeSql, 'LEFT JOIN city'), $failures);
check('nulla szulinap', str_contains($eventSql, "md.birthday = '0000-00-00'") && str_contains($seenMeSql, '0000-00-00'), $failures);
check('api komment', str_starts_with(mgw2_sql($eventSql), "-- mgw2 API contacts\n"), $failures);

$photo = 'https://example.test/photo.jpg';
$missing = photo_missing_url();
$hidden = contacts_lists_card(array(
    'user_id' => 12,
    'name' => to_db_charset('Anna'),
    'age' => '34',
    'gender' => to_db_charset('nő'),
    'city' => to_db_charset('Budapest'),
    'locality' => to_db_charset('Bp.'),
    'visibility' => 'no_photo',
    'status' => 'active',
    'at' => '2026-10-01 12:00:00',
), array(12 => $photo), false);
check('no_photo latszik', $hidden['photo'] === $photo && $hidden['name'] === 'Anna' && $hidden['gender'] === 'female' && $hidden['locality'] === 'Bp.', $failures);
$contacted = contacts_lists_card(array(
    'user_id' => 12,
    'name' => to_db_charset('Anna'),
    'age' => '34',
    'gender' => to_db_charset('nő'),
    'city' => to_db_charset('Budapest'),
    'locality' => to_db_charset('Bp.'),
    'visibility' => 'contacted',
    'status' => 'active',
    'at' => '2026-10-01 12:00:00',
), array(12 => $photo), false);
check('contacted foto rejtett', $contacted['photo'] === $missing, $failures);
$shown = contacts_lists_card(array(
    'user_id' => 12,
    'name' => to_db_charset('Béla'),
    'age' => 0,
    'gender' => to_db_charset('férfi'),
    'city' => '',
    'locality' => '',
    'visibility' => 'no_about',
    'status' => 'hibernated',
    'at' => '0000-00-00 00:00:00',
    'what' => 'parkerdest_ir',
), array(12 => $photo), true);
check('lathato foto', $shown['photo'] === $photo && $shown['gender'] === 'male' && $shown['status'] === 'hibernated', $failures);
check('ures ido', $shown['at'] === null && $shown['city'] === null && $shown['what'] === 'greeting', $failures);
check('uzenet', contacts_lists_what('levelet_ir') === 'message' && contacts_lists_what('megnez') === 'profile_view', $failures);
check('orosias kor', contacts_lists_card(array('user_id' => 3, 'age' => 200, 'visibility' => 'full', 'status' => 'active', 'at' => '2026-01-01 00:00:00'), array(), false)['age'] === null, $failures);

$lib = file_get_contents(__DIR__ . '/../lib/contacts_lists.php');
check('forras', is_string($lib), $failures);
check('slave', is_string($lib) && str_contains($lib, 'db(true)') && !preg_match('/db\(\s*\)/', $lib), $failures);
check('thumb120', is_string($lib) && str_contains($lib, "messages_search_photo_urls(\$memberId, \$ids, true, 'thumb120')"), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
