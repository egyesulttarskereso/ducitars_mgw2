<?php
/**
 * Üzenet névkeresés: shard, levél típus, LIKE minta, SQL alak.
 * Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/messages_search.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/badge_counts.php';
require_once __DIR__ . '/../lib/messages_search.php';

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

check('mail shard 1234567', shard_mail_table(1234567) === 'mail_0567', $failures, (string) shard_mail_table(1234567));
check('contacts shard 1234567', shard_contacts_table(1234567) === 'contacts_0567', $failures, (string) shard_contacts_table(1234567));
check('photos shard 1234567', shard_photos_table(1234567) === 'photos_67', $failures, (string) shard_photos_table(1234567));
check('photos shard 100001', shard_photos_table(100001) === 'photos_01', $failures, (string) shard_photos_table(100001));
check('photos egyjegyu', shard_photos_table(7) === 'photos_07', $failures, (string) shard_photos_table(7));
check('rovid mail shard ures', shard_mail_table(7) === null, $failures);
check('nulla contacts shard ures', shard_contacts_table(0) === null, $failures);
check('badge mail ugyanaz', badge_mail_table(1234567) === 'mail_0567', $failures);

$expectedContactsDb = getenv('DB_CONTACTS_DBNAME') ? getenv('DB_CONTACTS_DBNAME') : 'ducitars_contacts';
check('contacts db', DB_CONTACTS_DBNAME === $expectedContactsDb, $failures, DB_CONTACTS_DBNAME);

$letter = messages_search_letter_type();
check('level bajt', $letter === "lev\xE9l", $failures, bin2hex($letter));

check('ures q', messages_search_query_error('') === 'Keresőszó szükséges', $failures);
check('rovid q jo', messages_search_query_error('ma') === null, $failures);
check('otven karakter jo', messages_search_query_error(str_repeat('á', 50)) === null, $failures);
check('tul hosszu q', messages_search_query_error(str_repeat('á', 51)) === 'A keresőszó legfeljebb 50 karakter', $failures);

$plain = messages_search_like_pattern('ma');
check('ma prefix', $plain === 'ma%', $failures, $plain);
$percent = messages_search_like_pattern('100%');
check('szazalek escape', $percent === "100\\%%", $failures, $percent);
$underscore = messages_search_like_pattern('a_b');
check('alahuzas escape', $underscore === "a\\_b%", $failures, $underscore);
$accent = messages_search_like_pattern('Á');
check('A akut prefix bajt', $accent === "\xC1%", $failures, bin2hex($accent));

$sql = messages_search_sql('ducitars_contacts', 'contacts_0567', 'ducitars_mail', 'mail_0567');
check('contacts shard a sqlben', str_contains($sql, '`ducitars_contacts`.`contacts_0567`'), $failures);
check('mail shard a sqlben', str_contains($sql, '`ducitars_mail`.`mail_0567`'), $failures);
check('szemetes kimarad', str_contains($sql, "folder_name <> 'Szemetes'"), $failures);
check('24 perc', str_contains($sql, 'UNIX_TIMESTAMP() - 1440'), $failures);
check('active datas', str_contains($sql, "m.status = 'active'"), $failures);
check('archive', str_contains($sql, 'members_datas_archive'), $failures);
check('hibernated', str_contains($sql, 'members_datas_hibernated'), $failures);
check('harom statusz', str_contains($sql, "m.status IN ('active', 'deleted', 'hibernated')"), $failures);
check('a level nem csak active partnerre jon', str_contains($sql, 'lm ON lm.partner_id = c.contact_id'), $failures);
check('nincs gold', !str_contains($sql, 'gold'), $failures);
check('nincs registered', !str_contains($sql, 'registered'), $failures);
check('nincs ablakfuggveny', !str_contains($sql, 'ROW_NUMBER') && !str_contains($sql, 'PARTITION BY'), $failures);
check('nincs utf8mb4', !str_contains($sql, 'utf8mb4'), $failures);
check('nincs COLLATE a literalon', !str_contains($sql, 'COLLATE'), $failures);
check('kilenc kotott parameter', substr_count($sql, '?') === 9, $failures, (string) substr_count($sql, '?'));
mgw2_api('messages_search');
$marked = mgw2_sql($sql);
check('api komment', str_starts_with($marked, "-- mgw2 API messages_search\n"), $failures, substr($marked, 0, 40));
check('egy api komment', substr_count($marked, '-- mgw2 API ') === 1, $failures);

$endpoint = file_get_contents(__DIR__ . '/../api/messages_search.php');
check('a vegpont ellenorzi a q-t', is_string($endpoint) && str_contains($endpoint, 'messages_search_query_error'), $failures);
$lib = file_get_contents(__DIR__ . '/../lib/messages_search.php');
check('a lekerdezes a slave-en megy', is_string($lib) && str_contains($lib, 'db(true)'), $failures);

check('photos utotag 67', shard_photos_suffix(1234567) === '67', $failures, (string) shard_photos_suffix(1234567));
check('photos utotag 01', shard_photos_suffix(100001) === '01', $failures, (string) shard_photos_suffix(100001));

$thumb120 = photo_file_url('67', 6, 'thumb120');
check('thumb120 url', $thumb120 === rtrim(SITE_URL, '/') . '/' . trim(PHOTO_URL, '/') . '/67/6_thumb120.jpg', $failures, $thumb120);
check('thumb250 url', photo_file_url('01', 9, 'thumb250') === rtrim(SITE_URL, '/') . '/' . trim(PHOTO_URL, '/') . '/01/9_thumb250.jpg', $failures);
check('thumb400 url', str_ends_with(photo_file_url('67', 6, 'thumb400'), '/67/6_thumb400.jpg'), $failures);
check('nagy kep url', str_ends_with(photo_file_url('67', 6, ''), '/67/6.jpg'), $failures);
check('nincs kep url', photo_missing_url() === rtrim(SITE_URL, '/') . NO_IMAGE, $failures, photo_missing_url());
check('hibas suffix nincs kep', photo_file_url('7', 6, 'thumb120') === photo_missing_url(), $failures);

$favoriteSql = messages_search_favorite_sql('ducitars_contacts', 'contacts_0567', 2);
check('kedvenc a partner shardjan', str_contains($favoriteSql, '`ducitars_contacts`.`contacts_0567`'), $failures);
check('kedvenc contact type', str_contains($favoriteSql, "contact_type = 'kedvenc'"), $failures);
check('kedvenc harom parameter', substr_count($favoriteSql, '?') === 3, $failures, (string) substr_count($favoriteSql, '?'));
check('kedvenc api komment', str_starts_with(mgw2_sql($favoriteSql), "-- mgw2 API messages_search\n"), $failures);

$publicOnly = messages_search_profile_photo_sql('ducitars_photos', 'photos_67', 2, 0);
check('public foto', str_contains($publicOnly, "p.visible = 'public'") && !str_contains($publicOnly, 'OR p.owner_id'), $failures);
check('moderator szuro', str_contains($publicOnly, 'photo_moderator') && str_contains($publicOnly, 'pm.user_id IS NULL'), $failures);
check('order id csokkeno', str_contains($publicOnly, 'ORDER BY p.order_id DESC, p.id DESC'), $failures);
check('public ket parameter', substr_count($publicOnly, '?') === 2, $failures, (string) substr_count($publicOnly, '?'));

$withFavorite = messages_search_profile_photo_sql('ducitars_photos', 'photos_67', 2, 1);
check('kedvenc latja a privatot is', str_contains($withFavorite, "OR p.owner_id IN (?)"), $failures);
check('kedvenccel harom parameter', substr_count($withFavorite, '?') === 3, $failures, (string) substr_count($withFavorite, '?'));

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
