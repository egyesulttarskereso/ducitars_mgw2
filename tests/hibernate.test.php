<?php
/**
 * Hibernálás: státusz, levél, SQL. Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/hibernate.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/hibernate.php';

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

check('active mehet', hibernate_status_error('active') === null, $failures);
check('hibernalt tiltva', hibernate_status_error('hibernated') === 'A profil nem hibernálható', $failures);
check('torolt tiltva', hibernate_status_error('deleted') === 'A profil nem hibernálható', $failures);
check('registered tiltva', hibernate_status_error('registered') === 'A profil nem hibernálható', $failures);

check(
    'athelyez',
    hibernate_insert_sql() === 'INSERT INTO members_datas_hibernated SELECT * FROM members_datas WHERE id = ?',
    $failures
);
check(
    'forras torles',
    hibernate_delete_source_sql() === 'DELETE FROM members_datas WHERE id = ?',
    $failures
);
check('refresh sql', hibernate_refresh_sql() === 'DELETE FROM mgw2_refresh_tokens WHERE member_id = ?', $failures);
check(
    'online mgw',
    hibernate_online_mgw_sql() === 'DELETE FROM users_online_mgw WHERE sess_member_id = ?',
    $failures
);
$side = hibernate_photo_side_sql('ducitars_photos', 'photo_moderator');
check('moderator sql', $side === 'DELETE FROM `ducitars_photos`.`photo_moderator` WHERE user_id = ?', $failures);
check('idegen oldal', hibernate_photo_side_sql('ducitars_photos', 'photos_01') === null, $failures);

$mail = hibernate_mail("Anna\n");
check('targy', $mail['subject'] === HEAD_TITLE . ' - Tagságod hibernálása sikeres', $failures);
check('nev', str_contains($mail['body'], 'Kedves Anna!'), $failures);
check('vip marad', str_contains($mail['body'], 'VIP tagságod lejárata nem változik'), $failures);
check('sorvege nincs', !str_contains($mail['body'], "\n"), $failures);

$lib = file_get_contents(__DIR__ . '/../lib/hibernate.php');
check('nincs slave', is_string($lib) && !str_contains($lib, 'db(true)'), $failures);
check('nincs badge', is_string($lib) && !str_contains($lib, 'mgw2_badge_cursors'), $failures);
check('nincs fotofajl', is_string($lib) && !str_contains($lib, 'photo_album_unlink') && !str_contains($lib, 'contacts_'), $failures);
check('van refresh', is_string($lib) && str_contains($lib, 'mgw2_refresh_tokens'), $failures);
check('van athelyez', is_string($lib) && str_contains($lib, 'members_datas_hibernated'), $failures);

mgw2_api('hibernate');
check('api komment', str_starts_with(mgw2_sql(hibernate_insert_sql()), "-- mgw2 API hibernate\n"), $failures);

$endpoint = file_get_contents(__DIR__ . '/../api/hibernate.php');
check('session kell', is_string($endpoint) && str_contains($endpoint, 'require_user_auth'), $failures);
check('nincs userid a kliensnek', is_string($endpoint) && !str_contains($endpoint, 'userid'), $failures);
check('nincs body mezo', is_string($endpoint) && !str_contains($endpoint, 'request_field'), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
