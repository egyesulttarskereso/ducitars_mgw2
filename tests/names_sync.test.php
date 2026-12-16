<?php
/**
 * A names karbantartó script jegyzék- és tervellenőrzése. Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/names_sync.test.php
 *
 * Éles futás: /admin → Karbantartás → „Utónevek (names)”.
 * A táblanév a budapesti mai nap. Második aznapi futás a meglévő
 * names_backup_ táblát hagyja.
 */

require_once __DIR__ . '/../scripts/names_sync.php';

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

check('backup nev', names_sync_backup_table('20261111') === 'names_backup_20261111', $failures);
check('changed nev', names_sync_changed_table('20261111') === 'names_changed_20261111', $failures);
check('mai nap', preg_match('/^[0-9]{8}$/', names_sync_today()) === 1, $failures, names_sync_today());
check('ures masolat toltendo', names_sync_should_copy_backup(0), $failures);
check('meglevo masolat marad', !names_sync_should_copy_backup(1200), $failures);
check('tabla minta', names_sync_table_ok('names_backup_20261111') && names_sync_table_ok('names_changed_20261111'), $failures);
check('regi backup nev', !names_sync_table_ok('names_backup20261111'), $failures);
check('idegen tabla', !names_sync_table_ok('names'), $failures);

try {
    names_sync_backup_table('2026');
    check('rovid datum dob', false, $failures);
} catch (InvalidArgumentException $e) {
    check('rovid datum dob', true, $failures);
}

$backupSql = names_sync_create_backup_sql('names_backup_20261111');
check('backup motor', str_contains($backupSql, 'ENGINE=MyISAM') && str_contains($backupSql, 'latin1'), $failures);
check('backup nem inno', !str_contains($backupSql, 'InnoDB'), $failures);

$changedSql = names_sync_create_changed_sql('names_changed_20261111');
check(
    'changed action',
    str_contains($changedSql, "enum('added','deleted','modified')"),
    $failures,
    $changedSql
);
check('masolat sql', names_sync_copy_sql('names_backup_20261111') === 'INSERT INTO `names_backup_20261111` (`name`, `gender`) SELECT `name`, `gender` FROM `names`', $failures);

try {
    names_sync_create_changed_sql('names_backup20261111');
    check('rossz changed dob', false, $failures);
} catch (InvalidArgumentException $e) {
    check('rossz changed dob', true, $failures);
}

$parsed = names_sync_parse_official("fejléc mondat a jegyzékről\nAnna\nÁgnes\nA\n\n");
check('jegyzek parsolas', $parsed === array('Anna', 'Ágnes'), $failures, implode(',', $parsed));
check('kisbetu', names_sync_fold('ÁRON') === 'áron' && names_sync_fold('Őrs') === 'őrs', $failures, names_sync_fold('ÁRON') . '/' . names_sync_fold('Őrs'));
check('arkad egy kulcs', names_sync_ci('Árkád') === names_sync_ci('Arkád') && names_sync_ci('Árkád') === names_sync_ci('arkad'), $failures, names_sync_ci('Árkád') . '/' . names_sync_ci('Arkád'));
check('odon kulon', names_sync_ci('Ödön') !== names_sync_ci('Odon'), $failures, names_sync_ci('Ödön') . '/' . names_sync_ci('Odon'));
check('uveg es y', names_sync_ci('Üveg') === names_sync_ci('Yveg'), $failures, names_sync_ci('Üveg') . '/' . names_sync_ci('Yveg'));
check('ors egy kulcs', names_sync_ci('Őrs') === names_sync_ci('Ors'), $failures, names_sync_ci('Őrs') . '/' . names_sync_ci('Ors'));

$male = array();
$female = array();
for ($i = 0; $i < 2000; $i++) {
    $male[] = 'Ferfi' . $i;
}
for ($i = 0; $i < 2600; $i++) {
    $female[] = 'Noi' . $i;
}
$male[] = 'István';
$female[] = 'Anna';
check('jegyzek kuszob', names_sync_official_ok($male, $female), $failures);
$female[] = 'István';
check('atfedes tiltva', !names_sync_official_ok($male, $female), $failures);

$html = '<meta charset="utf-8"><span class="bec">Pisti</span>'
    . '<a href="http://corpus.nytud.hu/utonevportal/html/Istv%C3%A1n.html" class="nev_span">István</a>';
check('becenev alap', names_sync_parse_diminutive($html, 'Pisti') === array('István'), $failures);
check('becenev mas nev', names_sync_parse_diminutive($html, 'Pista') === array(), $failures);
check('sajat nev nem alap', names_sync_parse_diminutive(
    '<span class="bec">Anna</span><a href="Anna.html" class="nev_span">Anna</a>',
    'Anna'
) === array(), $failures);

$iso = iconv('UTF-8', 'ISO-8859-2', '<meta charset="iso-8859-2"><span class="bec">Pisti</span><a href="x" class="nev_span">István</a>');
check('latin2 lap', names_sync_parse_diminutive($iso, 'Pisti') === array('István'), $failures);
check('404 ures', names_sync_diminutive_from_response(404, 'missing', 'Pisti') === array(), $failures);
check('500 bizonytalan', names_sync_diminutive_from_response(500, '', 'Pisti') === null, $failures);
check('misc fajta', names_sync_misc_kind(array('István')) === 'nickname' && names_sync_misc_kind(array()) === 'manual' && names_sync_misc_kind(null) === 'unknown', $failures);

$plan = names_sync_plan(
    array(
        array('name' => 'Anna', 'gender' => 'female'),
        array('name' => 'istván', 'gender' => 'misc'),
        array('name' => 'Pisti', 'gender' => 'male'),
        array('name' => 'Kézi', 'gender' => 'misc'),
        array('name' => '12', 'gender' => 'misc'),
        array('name' => 'Áron', 'gender' => 'male'),
    ),
    array('István', 'Áron'),
    array('Anna', 'Zorka'),
    array(
        'Pisti' => array('István'),
        'Kézi' => array(),
    )
);

$byWhere = array();
foreach ($plan as $item) {
    $byWhere[$item['action'] . ':' . $item['name']] = $item;
}
check('anna marad', !isset($byWhere['modified:Anna']) && !isset($byWhere['added:Anna']), $failures);
check('aron marad', !isset($byWhere['modified:Áron']), $failures);
check('zorka uj', ($byWhere['added:Zorka']['gender'] ?? '') === 'female', $failures);
check(
    'istvan javitva',
    ($byWhere['modified:István']['gender'] ?? '') === 'male' && ($byWhere['modified:István']['where'] ?? '') === 'istván',
    $failures
);
check('pisti becezes', ($byWhere['modified:Pisti']['gender'] ?? '') === 'misc', $failures);
check('kezi misc marad', !isset($byWhere['deleted:Kézi']) && !isset($byWhere['modified:Kézi']), $failures);
check('szam torolve', ($byWhere['deleted:12']['action'] ?? '') === 'deleted', $failures);

$uncertain = names_sync_plan(
    array(array('name' => 'Pisti', 'gender' => 'male')),
    array('István'),
    array('Anna'),
    array('Pisti' => null)
);
$touchedPisti = false;
foreach ($uncertain as $item) {
    if ($item['name'] === 'Pisti') {
        $touchedPisti = true;
    }
}
check('bizonytalan becenev nem ir', !$touchedPisti, $failures);

$targets = names_sync_lookup_targets(
    array(
        array('name' => 'Anna', 'gender' => 'female'),
        array('name' => 'Pisti', 'gender' => 'male'),
        array('name' => 'Kézi', 'gender' => 'misc'),
        array('name' => '12', 'gender' => 'misc'),
    ),
    array('István'),
    array('Anna')
);
check('lekerdezes cel', $targets === array('Pisti', 'Kézi'), $failures, implode(',', $targets));
$spaced = names_sync_lookup_targets(
    array(array('name' => ' Pisti ', 'gender' => 'male')),
    array('István'),
    array('Anna')
);
check('szokoz nelkul kerdez', $spaced === array('Pisti'), $failures, implode(',', $spaced));

$collapsed = names_sync_plan(
    array(array('name' => 'Arkád', 'gender' => 'male')),
    array('Aravind', 'Arkád', 'Árkád'),
    array(),
    array()
);
$collapsedNames = array();
foreach ($collapsed as $item) {
    $collapsedNames[] = $item['action'] . ':' . $item['name'];
}
check('arkad marad', $collapsedNames === array('added:Aravind'), $failures, implode(',', $collapsedNames));

$bothNew = names_sync_plan(
    array(),
    array('Arkád', 'Árkád'),
    array(),
    array()
);
check('egy irasmod kerul be', count($bothNew) === 1 && $bothNew[0]['name'] === 'Arkád' && $bothNew[0]['action'] === 'added', $failures);

if ($failures > 0) {
    echo "HIBA: $failures\n";
    exit(1);
}
echo "OK\n";
