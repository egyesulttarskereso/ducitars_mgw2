<?php
/**
 * Saját fotóalbum: sorrend, lap, láthatóság. Adatbázis nélkül.
 *
 * Futtatás: php tests/photo_album.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('photo_album');
require_once __DIR__ . '/../lib/photo_album.php';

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

function slice_fn(string $src, string $from, string $to): string
{
    $start = strpos($src, $from);
    $end = strpos($src, $to, ($start === false ? 0 : $start) + 1);
    if ($start === false || $end === false) {
        return '';
    }
    return substr($src, $start, $end - $start);
}

$empty = photo_album_place(0, 0, null);
$emptyNo = photo_album_place(0, 0, false);
check('ures album profil', is_array($empty) && $empty['new_order_id'] === 1 && $empty['bump_to'] === null && $empty['profile'] === true, $failures);
check('ures album nem jelzo is profil', is_array($emptyNo) && $emptyNo['profile'] === true && $emptyNo['new_order_id'] === 1, $failures);

$front = photo_album_place(3, 10, true);
check('elejere', is_array($front) && $front['new_order_id'] === 11 && $front['bump_to'] === null && $front['profile'] === true, $failures);
$second = photo_album_place(3, 10, false);
check('masodik hely', is_array($second) && $second['new_order_id'] === 10 && $second['bump_to'] === 11 && $second['profile'] === false, $failures);
check('hianyzo jelzo', photo_album_place(3, 10, null) === null, $failures);

$map = photo_album_order_map(array(30, 10, 20), array(10, 20, 30));
check('sorrend', is_array($map) && $map[30] === 3 && $map[10] === 2 && $map[20] === 1, $failures);
check('hianyzo id', photo_album_order_map(array(30, 10), array(10, 20, 30)) === null, $failures);
check('idegen id', photo_album_order_map(array(30, 10, 99), array(10, 20, 30)) === null, $failures);
check('ismetles', photo_album_order_map(array(10, 10), array(10, 10)) === null, $failures);
check('ures sorrend', photo_album_order_map(array(), array()) === array(), $failures);

$csv = photo_album_order_parse(array('photo_ids' => '30, 10, 20'));
check('vesszo', !isset($csv['error']) && $csv['photo_ids'] === array(30, 10, 20), $failures);
$dup = photo_album_order_parse(array('photo_ids' => array(10, 20, 10)));
check('ismetelt lista', isset($dup['error']) && $dup['status'] === 400, $failures);
check('nincs photo_ids', isset(photo_album_order_parse(array())['error']), $failures);

$hidden = photo_album_visibility_parse(array('photo_id' => 4, 'visible' => 'private', 'vip' => true));
check('vip true', !isset($hidden['error']) && $hidden['visible'] === 'private' && $hidden['photo_id'] === 4, $failures);
$free = photo_album_visibility_parse(array('photo_id' => 4, 'visible' => 'public', 'vip' => false));
check('vip false', isset($free['error']) && $free['error'] === 'vip_required' && $free['status'] === 403, $failures);
$word = photo_album_visibility_parse(array('photo_id' => 4, 'visible' => 'public', 'vip' => 'true'));
check('vip szo true', !isset($word['error']) && $word['visible'] === 'public', $failures);
$wordNo = photo_album_visibility_parse(array('photo_id' => 4, 'visible' => 'public', 'vip' => 'false'));
check('vip szo false', isset($wordNo['error']) && $wordNo['error'] === 'vip_required', $failures);
check('vip szemet', photo_album_visibility_parse(array('photo_id' => 4, 'visible' => 'public', 'vip' => 'yes'))['error'] === 'bad_request', $failures);
check('vip hianyzik', photo_album_visibility_parse(array('photo_id' => 4, 'visible' => 'public'))['error'] === 'bad_request', $failures);
check('rossz visible', photo_album_visibility_parse(array('photo_id' => 4, 'visible' => 'hidden', 'vip' => true))['error'] === 'bad_request', $failures);

check('offset ures', photo_album_offset(array()) === 0, $failures);
check('offset 12', photo_album_offset(array('offset' => '12')) === 12, $failures);
check('offset negativ', photo_album_offset(array('offset' => -1)) === null, $failures);
check('offset tort', photo_album_offset(array('offset' => 12.5)) === null, $failures);

check('jelzo 1', photo_album_profile_flag(' 1 ') === true, $failures);
check('jelzo 0', photo_album_profile_flag('0') === false, $failures);
check('jelzo ures', photo_album_profile_flag('') === null && photo_album_profile_flag_given('') === false, $failures);
check('jelzo szemet', photo_album_profile_flag('yes') === null && photo_album_profile_flag_given('yes') === true, $failures);

check('torles id', photo_album_delete_parse(array('photo_id' => '15')) === array('photo_id' => 15), $failures);
check('torles hianyzik', isset(photo_album_delete_parse(array())['error']), $failures);

check('aktiv tabla', photo_album_datas_table('active') === 'members_datas', $failures);
check('hibernalt tabla', photo_album_datas_table('hibernated') === 'members_datas_hibernated', $failures);
check('torolt tabla', photo_album_datas_table('deleted') === 'members_datas_archive', $failures);
check('ismeretlen statusz', photo_album_datas_table('registered') === 'members_datas' && photo_album_datas_table('foo') === null, $failures);

$page = photo_album_page_sql('ducitars_photos', 'photos_67');
$summary = photo_album_summary_sql('ducitars_photos', 'photos_67');
$lock = photo_album_lock_sql('ducitars_photos', 'photos_67');
$insert = photo_album_insert_sql('ducitars_photos', 'photos_67');
$counter = photo_album_counter_sql('photo_num', 1);
$hasPhoto = photo_album_has_photo_sql('members_datas_archive');
check('lap 12', is_string($page) && str_contains($page, 'LIMIT ' . PHOTO_ALBUM_PAGE . ' OFFSET ?') && !str_contains($page, 'description'), $failures);
check('slave osszegzes', is_string($summary) && str_contains($summary, 'COUNT(p.id)') && str_contains($summary, 'MAX(p.order_id)'), $failures);
check('zar', is_string($lock) && str_starts_with((string) $lock, 'LOCK TABLES `ducitars_photos`.`photos_67` WRITE'), $failures);
check('beszuras leiras nelkul', is_string($insert) && !str_contains((string) $insert, 'description'), $failures);
check('rossz shard', photo_album_page_sql('ducitars_photos', 'photos_7') === null, $failures);
check('szamlalo', $counter === "UPDATE counters SET counter = counter + 1 WHERE name = 'photo_num'", $failures);
check('szamlalo irany', photo_album_counter_sql('photo_users', -1) === "UPDATE counters SET counter = counter - 1 WHERE name = 'photo_users'", $failures);
check('szamlalo nev', photo_album_counter_sql('egyeb', 1) === null, $failures);
check('has_photo', is_string($hasPhoto) && str_contains((string) $hasPhoto, 'members_datas_archive') && photo_album_has_photo_sql('members') === null, $failures);
check('api komment', is_string($page) && str_starts_with(mgw2_sql($page), "-- mgw2 API photo_album\n"), $failures);
$lockedInsert = photo_album_insert_locked_sql('ducitars_photos', 'photos_70', 100870, 11);
$lockedRead = photo_album_summary_locked_sql('ducitars_photos', 'photos_70', 100870);
check('zart beszuras', $lockedInsert === 'INSERT INTO `ducitars_photos`.`photos_70` (owner_id, order_id, upload_date) VALUES (100870, 11, NOW())', $failures);
check('zart olvasas', is_string($lockedRead) && !str_contains((string) $lockedRead, '?') && !str_contains((string) $lockedRead, ' p') && str_contains((string) $lockedRead, 'owner_id = 100870'), $failures);
check('zart rossz id', photo_album_insert_locked_sql('ducitars_photos', 'photos_70', 0, 1) === null, $failures);

$item = photo_album_item(9, 4, 4, 'private', 1, '2026-11-03 12:00:00', '67');
check('tetel', $item['id'] === 9 && $item['pending'] === true && $item['visible'] === 'private' && $item['profile'] === true && !array_key_exists('description', $item), $failures);
check('nem profil', photo_album_item(8, 3, 4, 'public', 0, '', '67')['profile'] === false, $failures);
check('thumb', str_contains($item['thumb250'], '/67/9_thumb250.jpg') && str_ends_with($item['url'], '/67/9.jpg'), $failures);

$lib = file_get_contents(__DIR__ . '/../lib/photo_album.php');
check('forras', is_string($lib), $failures);
$lib = is_string($lib) ? $lib : '';
$list = slice_fn($lib, 'function photo_album_list(', 'function photo_album_insert(');
$upload = slice_fn($lib, 'function photo_album_upload(', 'function photo_album_clear_has_photo(');
$delete = slice_fn($lib, 'function photo_album_delete(', 'function photo_album_visibility(');
$insertFn = slice_fn($lib, 'function photo_album_insert(', 'function photo_album_rollback(');
$reorderAt = strpos($lib, 'function photo_album_reorder(');
$reorderFn = $reorderAt === false ? '' : substr($lib, $reorderAt);
check('lista slave', str_contains($list, 'photo_album_one(true') && str_contains($list, 'photo_album_rows(true') && !str_contains($list, 'INSERT'), $failures);
check('feltoltes master', str_contains($upload, 'reg_photo_source_error($tmp, true)') && str_contains($upload, 'reg_photo_write_final_thumbs') && str_contains($upload, 'fileName') && !str_contains($upload, 'photo_album_one(true'), $failures);
check('torles offer', str_contains($delete, 'photo_offer') && str_contains($delete, 'photo_album_clear_has_photo') && str_contains($delete, 'photo_num'), $failures);
check('nincs leiras mezo', !str_contains($list, 'description') && !str_contains($upload, 'description'), $failures);
check('zarban nincs prepare', str_contains($insertFn, 'photo_album_locked_query') && !str_contains($insertFn, 'photo_album_exec(') && str_contains($reorderFn, 'photo_album_locked_query') && !str_contains($reorderFn, 'photo_album_rows('), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
