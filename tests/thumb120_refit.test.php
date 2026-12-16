<?php
/**
 * A _thumb120 90×120-as kerete, és a karbantartó szelet temp könyvtáron.
 * Az éles PHOTO_DIR-hez nem nyúl.
 *
 * Futtatás: php tests/thumb120_refit.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../scripts/thumb120_refit.php';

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

function remove_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if (is_array($items)) {
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                remove_tree($path);
            } else {
                unlink($path);
            }
        }
    }
    rmdir($dir);
}

function write_jpeg(string $path, int $width, int $height, int $red = 40, int $green = 80, int $blue = 120): bool
{
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
        return false;
    }
    $image = imagecreatetruecolor($width, $height);
    if ($image === false) {
        return false;
    }
    $color = imagecolorallocate($image, $red, $green, $blue);
    imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $color);
    $ok = imagejpeg($image, $path, 95);
    imagedestroy($image);
    return $ok;
}

/** @return array{0:int,1:int,2:int}|null */
function jpeg_pixel(string $path, int $x, int $y): ?array
{
    $image = @imagecreatefromjpeg($path);
    if ($image === false) {
        return null;
    }
    $color = imagecolorat($image, $x, $y);
    imagedestroy($image);
    return array(($color >> 16) & 255, ($color >> 8) & 255, $color & 255);
}

$parsed = thumb120_refit_parse(array('shard' => 7, 'after' => ''));
check('shard szam', $parsed === array('shard' => 7, 'after' => ''), $failures);
$parsedText = thumb120_refit_parse(array('shard' => '42', 'after' => '15_thumb120.jpg'));
check('shard szoveg', $parsedText === array('shard' => 42, 'after' => '15_thumb120.jpg'), $failures);
check('shard hataron tul', isset(thumb120_refit_parse(array('shard' => 100, 'after' => ''))['error']), $failures);
check('rossz kurzor', isset(thumb120_refit_parse(array('shard' => 1, 'after' => '../x'))['error']), $failures);
check('ures keret', thumb120_refit_step('', 0, '')['error'] === 'PHOTO_DIR üres', $failures);
check('ezres blokk', THUMB120_REFIT_BATCH === 1000, $failures);
check('eredeti nev', thumb120_refit_original_name('26539_thumb120.jpg') === '26539.jpg', $failures);
check('89 csendes', thumb120_refit_quiet(array(89, 120), array(90, 120)), $failures);
check('mas meret latszik', !thumb120_refit_quiet(array(120, 90), array(90, 120)) && !thumb120_refit_quiet(array(88, 120), array(90, 120)), $failures);

$index = file_get_contents(__DIR__ . '/../admin/index.php');
check('karbantartas link', is_string($index) && str_contains($index, 'href="thumb120_refit.php"'), $failures);
$admin = file_get_contents(__DIR__ . '/../admin/thumb120_refit.php');
check('admin hivas', is_string($admin) && str_contains($admin, 'thumb120_refit_step'), $failures);
check('admin ezer', is_string($admin) && str_contains($admin, 'set_time_limit(0)'), $failures);

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mgw2_thumb120_' . bin2hex(random_bytes(4));
mkdir($root);
$shard = $root . DIRECTORY_SEPARATOR . '07';
mkdir($shard);

$gd = write_jpeg($shard . DIRECTORY_SEPARATOR . '15_thumb120.jpg', 120, 160)
    && write_jpeg($shard . DIRECTORY_SEPARATOR . '15.jpg', 600, 800, 20, 40, 200)
    && write_jpeg($shard . DIRECTORY_SEPARATOR . '16_thumb120.jpg', 80, 100)
    && write_jpeg($shard . DIRECTORY_SEPARATOR . '16.jpg', 800, 600, 200, 30, 30)
    && write_jpeg($shard . DIRECTORY_SEPARATOR . '18_thumb120.jpg', 80, 130)
    && write_jpeg($shard . DIRECTORY_SEPARATOR . '18.jpg', 300, 800, 20, 40, 200)
    && write_jpeg($shard . DIRECTORY_SEPARATOR . '2_thumb120.jpg', 120, 90)
    && write_jpeg($shard . DIRECTORY_SEPARATOR . '2.jpg', 800, 600, 200, 30, 30)
    && write_jpeg($shard . DIRECTORY_SEPARATOR . '3_thumb120.jpg', 90, 120)
    && write_jpeg($shard . DIRECTORY_SEPARATOR . '4_thumb120.jpg', 100, 80)
    && write_jpeg($shard . DIRECTORY_SEPARATOR . '5_thumb120.jpg', 89, 120)
    && write_jpeg($shard . DIRECTORY_SEPARATOR . '5.jpg', 600, 800, 20, 40, 200)
    && write_jpeg($shard . DIRECTORY_SEPARATOR . '6.jpg', 600, 800, 20, 40, 200)
    && file_put_contents($shard . DIRECTORY_SEPARATOR . '6_thumb120.jpg', '') !== false
    && write_jpeg($root . DIRECTORY_SEPARATOR . 'crop.jpg', 600, 800);
file_put_contents($shard . DIRECTORY_SEPARATOR . '17_thumb250.jpg', 'nem-thumb120');
file_put_contents($shard . DIRECTORY_SEPARATOR . 'foo_thumb120.jpg', 'rossz-nev');
file_put_contents($shard . DIRECTORY_SEPARATOR . '9_thumb120.jpg', 'nem-jpeg');

if (!$gd) {
    echo "SKIP: GD JPEG nincs, a fajlmeret teszt kimarad\n";
} else {
    $exactBefore = md5_file($shard . DIRECTORY_SEPARATOR . '3_thumb120.jpg');
    $missingBefore = md5_file($shard . DIRECTORY_SEPARATOR . '4_thumb120.jpg');
    $originalBefore = md5_file($shard . DIRECTORY_SEPARATOR . '2.jpg');
    $otherBefore = md5_file($shard . DIRECTORY_SEPARATOR . '17_thumb250.jpg');
    $cropDir = $root . DIRECTORY_SEPARATOR . 'crop';
    mkdir($cropDir);
    $crop = $cropDir . DIRECTORY_SEPARATOR . 'stem_final.jpg';
    check('crop masolat', copy($root . DIRECTORY_SEPARATOR . 'crop.jpg', $crop), $failures);
    $thumbs = reg_photo_write_final_thumbs($cropDir, 'stem_final', $crop);
    $made120 = is_array($thumbs) ? @getimagesize($cropDir . DIRECTORY_SEPARATOR . $thumbs['120']) : false;
    $made250 = is_array($thumbs) ? @getimagesize($cropDir . DIRECTORY_SEPARATOR . $thumbs['250']) : false;
    $made400 = is_array($thumbs) ? @getimagesize($cropDir . DIRECTORY_SEPARATOR . $thumbs['400']) : false;
    check(
        'uj thumb120',
        is_array($made120) && (int) $made120[0] === 90 && (int) $made120[1] === 120,
        $failures,
        is_array($made120) ? $made120[0] . 'x' . $made120[1] : 'nincs'
    );
    check(
        'uj thumb250',
        is_array($made250) && (int) $made250[0] === 250 && (int) $made250[1] === 333,
        $failures,
        is_array($made250) ? $made250[0] . 'x' . $made250[1] : 'nincs'
    );
    check(
        'uj thumb400',
        is_array($made400) && (int) $made400[0] === 400 && (int) $made400[1] === 533,
        $failures,
        is_array($made400) ? $made400[0] . 'x' . $made400[1] : 'nincs'
    );

    $first = thumb120_refit_step($root, 7, '', 2);
    check('elso szelet', $first['ok'] === true && $first['done'] === false && $first['examined'] === 2 && $first['resized'] === 2, $failures, json_encode($first));
    $firstText = implode("\n", $first['lines']);
    check('elso fajl', str_contains($firstText, '07/15_thumb120.jpg 120x160 -> 90x120'), $failures, $firstText);
    check('kisebb is', str_contains($firstText, '07/16_thumb120.jpg 80x100 -> 90x120'), $failures, $firstText);
    $size15 = @getimagesize($shard . DIRECTORY_SEPARATOR . '15_thumb120.jpg');
    $size16 = @getimagesize($shard . DIRECTORY_SEPARATOR . '16_thumb120.jpg');
    check('15 meret', is_array($size15) && (int) $size15[0] === 90 && (int) $size15[1] === 120, $failures);
    check('16 meret', is_array($size16) && (int) $size16[0] === 90 && (int) $size16[1] === 120, $failures);

    $second = thumb120_refit_step($root, 7, $first['after'], 10);
    check('masodik szelet kesz', $second['ok'] === true && $second['done'] === true, $failures);
    $joined = implode("\n", $second['lines']);
    check('magas atmeretezve', str_contains($joined, '07/18_thumb120.jpg 80x130 -> 90x120'), $failures, $joined);
    check('fekvo atmeretezve', str_contains($joined, '07/2_thumb120.jpg 120x90 -> 90x120'), $failures, $joined);
    check('89 nincs sor', !str_contains($joined, '5_thumb120') && !str_contains($joined, '89x120'), $failures, $joined);
    check('89 beleszamit', $second['resized'] === 4, $failures, (string) $second['resized']);
    check('ures belyeg', str_contains($joined, '07/6_thumb120.jpg üres -> 90x120'), $failures, $joined);
    $size6 = @getimagesize($shard . DIRECTORY_SEPARATOR . '6_thumb120.jpg');
    check('ures meglett', is_array($size6) && (int) $size6[0] === 90 && (int) $size6[1] === 120, $failures);
    $size5 = @getimagesize($shard . DIRECTORY_SEPARATOR . '5_thumb120.jpg');
    check('89 meglett', is_array($size5) && (int) $size5[0] === 90 && (int) $size5[1] === 120, $failures);
    check('nincs eredeti', str_contains($joined, '07/4_thumb120.jpg hiba: nincs eredeti'), $failures, $joined);
    check('hibas jpeg', str_contains($joined, '07/9_thumb120.jpg hiba: bélyeg'), $failures, $joined);
    check('kesz sor', str_contains($joined, '07: kész'), $failures, $joined);
    $size18 = @getimagesize($shard . DIRECTORY_SEPARATOR . '18_thumb120.jpg');
    $size2 = @getimagesize($shard . DIRECTORY_SEPARATOR . '2_thumb120.jpg');
    $size3 = @getimagesize($shard . DIRECTORY_SEPARATOR . '3_thumb120.jpg');
    $corner = jpeg_pixel($shard . DIRECTORY_SEPARATOR . '2_thumb120.jpg', 0, 0);
    $ink = jpeg_pixel($shard . DIRECTORY_SEPARATOR . '2_thumb120.jpg', 45, 60);
    check('18 meret', is_array($size18) && (int) $size18[0] === 90 && (int) $size18[1] === 120, $failures);
    check('2 meret', is_array($size2) && (int) $size2[0] === 90 && (int) $size2[1] === 120, $failures);
    check(
        'feher sav',
        is_array($corner) && $corner[0] > 240 && $corner[1] > 240 && $corner[2] > 240,
        $failures,
        is_array($corner) ? implode(',', $corner) : 'nincs'
    );
    check(
        'nagy kepbol',
        is_array($ink) && $ink[0] > 150 && $ink[0] > $ink[1] && $ink[0] > $ink[2],
        $failures,
        is_array($ink) ? implode(',', $ink) : 'nincs'
    );
    check('3 valtozatlan', is_array($size3) && (int) $size3[0] === 90 && (int) $size3[1] === 120 && md5_file($shard . DIRECTORY_SEPARATOR . '3_thumb120.jpg') === $exactBefore, $failures);
    check('hianyzo eredeti marad', md5_file($shard . DIRECTORY_SEPARATOR . '4_thumb120.jpg') === $missingBefore, $failures);
    check('nagy kep marad', md5_file($shard . DIRECTORY_SEPARATOR . '2.jpg') === $originalBefore, $failures);
    check('250 valtozatlan', md5_file($shard . DIRECTORY_SEPARATOR . '17_thumb250.jpg') === $otherBefore, $failures);
    check('rossz nev marad', is_file($shard . DIRECTORY_SEPARATOR . 'foo_thumb120.jpg'), $failures);
}

$missing = thumb120_refit_step($root, 8, '');
check('hianyzo konyvtar', $missing['ok'] === true && $missing['done'] === true && in_array('08: nincs könyvtár', $missing['lines'], true), $failures);

remove_tree($root);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
