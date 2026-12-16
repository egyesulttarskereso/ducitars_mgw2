<?php
/**
 * Regisztrációs segédek DB nélkül: fotóméret, email szöveges szabály,
 * levélsablon, SES fallback a helyettesített küldőn.
 *
 * Futtatás: php tests/reg_helpers.test.php
 */

if (!defined('SESSION_ENC_KEY')) {
    putenv('API_KEY=test-api-key-123');
    putenv('SESSION_ENC_KEY=test-session-key-32-bytes-long!!');
    putenv('HEAD_TITLE=Ducitárs.hu');
    putenv('SITE_URL=https://www.ducitars.hu');
    putenv('AMAZON_SES=true');
}

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';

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

check('tul kicsi szeles', reg_photo_problem(649, 867) === 'A fotó túl kicsi', $failures);
check('tul kicsi magas', reg_photo_problem(650, 866) === 'A fotó túl kicsi', $failures);
check('pont jo meret', reg_photo_problem(650, 867) === null, $failures);
check('tul sok keppont', reg_photo_problem(8000, 6000) === 'A fotó túl nagy', $failures);
check('jpeg formatum', reg_photo_format_error(IMAGETYPE_JPEG) === null, $failures);
$pngExpected = function_exists('imagecreatefrompng') ? null : 'A PNG formátum ezen a szerveren nem támogatott';
check('png formatum', reg_photo_format_error(IMAGETYPE_PNG, false, false) === $pngExpected, $failures);
check('ismeretlen formatum', reg_photo_format_error(7, false, false) === 'A fotó formátuma nem támogatott', $failures);
check('webp nincs gd', reg_photo_format_error(defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : 18, false, false) === 'A WebP formátum ezen a szerveren nem támogatott', $failures);
check('webp van gd', reg_photo_format_error(defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : 18, true, false) === null, $failures);
check('avif nincs gd', reg_photo_format_error(defined('IMAGETYPE_AVIF') ? IMAGETYPE_AVIF : 19, false, false) === 'Az AVIF formátum ezen a szerveren nem támogatott', $failures);
check('webp fejlec', reg_photo_unreadable_error('RIFF' . 'xxxx' . 'WEBP', false, false) === 'A WebP formátum ezen a szerveren nem támogatott', $failures);
check('gif animalt', reg_photo_bytes_animated('GIF89a' . "\x21\xF9\x04" . 'a' . "\x21\xF9\x04") === true, $failures);
check('gif allokep', reg_photo_bytes_animated('GIF89a' . "\x21\xF9\x04" . 'a') === false, $failures);
check('apng animalt', reg_photo_bytes_animated("\x89PNG\r\n\x1a\n" . 'acTL') === true, $failures);
check('temp foto url', reg_photo_temp_url('a.jpg') === 'https://www.ducitars.hu/photos/reg_temp/a.jpg', $failures);
check('crop kis jpeg jo', reg_photo_crop_problem(100, 133) === null, $failures);
check('crop tul sok keppont', reg_photo_crop_problem(8000, 6000) === 'A fotó túl nagy', $failures);
$thumb250 = reg_photo_thumb_size(650, 867, 250);
check('250 szeles arany', $thumb250[0] === 250 && $thumb250[1] === 333, $failures);
$box120 = reg_photo_thumb120_box();
check('thumb120 keret', $box120 === array(90, 120), $failures);
$portrait = reg_photo_box_size(600, 800, $box120[0], $box120[1]);
check('thumb120 allokep', $portrait === array(90, 120), $failures);
$landscape = reg_photo_box_size(800, 600, $box120[0], $box120[1]);
check('thumb120 fekvo', $landscape === array(90, 68), $failures);
$tall = reg_photo_box_size(300, 800, $box120[0], $box120[1]);
check('thumb120 magas', $tall === array(45, 120), $failures);
$legacy = reg_photo_box_size(120, 160, $box120[0], $box120[1]);
check('thumb120 regi 120x160', $legacy === array(90, 120), $failures);
$wideShort = reg_photo_box_size(120, 90, $box120[0], $box120[1]);
check('thumb120 regi fekvo', $wideShort === array(90, 68), $failures);
check('thumb120 belefer', reg_photo_fits_box(90, 120, 90, 120) && reg_photo_fits_box(80, 100, 90, 120), $failures);
check('thumb120 tul nagy', !reg_photo_fits_box(91, 100, 90, 120) && !reg_photo_fits_box(80, 121, 90, 120), $failures);
$thumb400 = reg_photo_thumb_size(100, 150, 400);
check('400 szeles felmeretezes', $thumb400[0] === 400 && $thumb400[1] === 600, $failures);
$final1300 = reg_photo_thumb_size(1950, 2600, 1300);
check('1300 szeles kivagas', $final1300[0] === 1300 && $final1300[1] === 1733, $failures);
check('1300 plafon ala', reg_photo_capped_size(800, 1067, 1300) === null, $failures);
$capped = reg_photo_capped_size(1950, 2600, 1300);
check('1300 plafon folott', $capped === array(1300, 1733), $failures);
check('temp nev', reg_photo_temp_name_ok('abc_ab12.jpg') === true, $failures);
check('temp thumb nev', reg_photo_temp_name_ok('abc_ab12_thumb250.jpg', '250') === true, $failures);
check('temp thumb nem fo kep', reg_photo_temp_name_ok('abc_ab12_thumb250.jpg') === false, $failures);
$sample = '2d3711f26de49a29037be5259d872827_9734ee8e61ff5ff60e958b4ae3ce89c9_final.jpg';
check('final temp nev', reg_photo_temp_name_ok($sample) === true, $failures);
check('final thumb nev', reg_photo_temp_name_ok(str_replace('_final.jpg', '_final_thumb400.jpg', $sample), '400') === true, $failures);
check('final thumb nem fo kep', reg_photo_temp_name_ok(str_replace('_final.jpg', '_final_thumb120.jpg', $sample)) === false, $failures);
$stem = reg_photo_temp_prefix('2d3711f26de49a29037be5259d872827') . '_final';
check('crop stem minta', preg_match('/^2d3711f26de49a29037be5259d872827_[a-f0-9]{32}_final$/', $stem) === 1, $failures);
$gmail = reg_email_text_rule('valaki@gmail.hu');
check('gmail.hu 409', is_array($gmail) && $gmail['status'] === 409, $failures);
check('pluszjel', reg_email_text_rule('a+b@example.com')['error'] === 'Érvénytelen email cím', $failures);
check('freemail elobb mint gmail', reg_email_text_rule('a@fremail.gmail.hu')['error'] === 'Freemail cím nem használható', $failures);
check('normanclassics mx nelkul', reg_email_is_valid('user@normanclassics.com') === true, $failures);
check('ures forma ervenytelen', reg_email_is_valid('nem-email') === false, $failures);

$html = render_parom_email('Ducitárs.hu - Regisztráció', 'Kedves Anna!<br>szoveg-jel');
check('sablon nem ures', $html !== '', $failures);
check('megszolitas', str_contains($html, 'Regisztráció'), $failures);
check('torzs', str_contains($html, 'szoveg-jel'), $failures);
check('elofizetes blokk kint', !str_contains($html, 'elofizeteslink1'), $failures);
check('leiratkozo href kint', !str_contains($html, 'leiratkozaslink'), $failures);
check('leiratkozo mondat bent', str_contains($html, 'lemondásához'), $failures);

$calls = array();
site_mail_transport_override(function (string $to, string $subject, string $html, bool $ses) use (&$calls): bool {
    $calls[] = array($to, $ses);
    return $ses ? false : true;
});
$sent = send_site_mail('anna@example.com', 'Ducitárs.hu - Regisztráció', 'torzs', true);
if (AMAZON_SES) {
    check('ses utan helyi siker', $sent === true, $failures);
    check(
        'ses majd local hivas',
        count($calls) === 2 && $calls[0][1] === true && $calls[1][1] === false,
        $failures
    );
} else {
    check(
        'ses kikapcsolva csak helyi',
        $sent === true && count($calls) === 1 && $calls[0][1] === false,
        $failures
    );
}

$calls = array();
$sentLocal = send_site_mail('anna@citromail.hu', 'Ducitárs.hu - Regisztráció', 'torzs', true);
check('citromail csak helyi', $sentLocal === true && count($calls) === 1 && $calls[0][1] === false, $failures);

$calls = array();
$sentDefault = send_site_mail('anna@example.com', 'Ducitárs.hu - Regisztráció', 'torzs');
check('default helyi', $sentDefault === true && count($calls) === 1 && $calls[0][1] === false, $failures);

site_mail_transport_override(null);
check('ervenytelen cim nem kuld', send_site_mail('nem-email', 'targy', 'torzs', true) === false, $failures);

$alert = hibernated_return_alert_mail('Anna <script>', "Béla\nVarga", 42);
check('hibernalt targy', $alert['subject'] === 'Ducitárs.hu - Béla Varga újra társat keres', $failures);
check('hibernalt nev escape', str_contains($alert['body'], 'Anna &lt;script&gt;') && str_contains($alert['body'], 'Béla Varga'), $failures);
check(
    'hibernalt link jelszo nelkul',
    str_contains($alert['body'], 'https://www.ducitars.hu/main.tars?page=member_data&amp;member_id=42&amp;utm_source=hibernaltvisszateres')
        && !str_contains($alert['body'], 'password')
        && !str_contains($alert['body'], 'edt_email'),
    $failures
);

function write_temp_bytes(string $name, string $bytes): string
{
    $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mgw2-' . $name;
    file_put_contents($path, $bytes);
    return $path;
}

function png_chunk(string $type, string $data): string
{
    return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
}

$jpeg = "\xFF\xD8"
    . "\xFF\xDB\x00\x43\x00" . str_repeat("\x01", 64)
    . "\xFF\xC0\x00\x0B\x08\x00\x01\x00\x01\x01\x01\x11\x00"
    . "\xFF\xDA\x00\x08\x01\x01\x00\x00\x3F\x00\x7F"
    . "\xFF\xD9";
$jpegPath = write_temp_bytes('full.jpg', $jpeg);
$jpegCut = write_temp_bytes('cut.jpg', substr($jpeg, 0, (int) (strlen($jpeg) / 2)));
$jpegTail = write_temp_bytes('tail.jpg', $jpeg . "\x00\x00");
check('jpeg ep', image_file_is_truncated($jpegPath) === false, $failures);
check('jpeg fele csonka', image_file_is_truncated($jpegCut) === true, $failures);
check('jpeg eoi utan szemet', image_file_is_truncated($jpegTail) === false, $failures);
check('jpeg csak soi', image_file_is_truncated(write_temp_bytes('soi.jpg', "\xFF\xD8")) === true, $failures);
check('reg csonka foto', reg_photo_source_error($jpegCut, true) === 'A fotó nem teljes', $failures);
$jpegInfo = @getimagesize($jpegPath);
if (is_array($jpegInfo)) {
    check('reg ep jpeg meret', reg_photo_source_error($jpegPath, true) === 'A fotó túl kicsi', $failures);
    check('reg ep jpeg crop', reg_photo_source_error($jpegPath, false) === null, $failures);
}

$ihdr = pack('N', 1) . pack('N', 1) . "\x08\x02\x00\x00\x00";
$idat = gzcompress("\x00\xFF\x00\x00");
$png = "\x89PNG\r\n\x1a\n" . png_chunk('IHDR', $ihdr) . png_chunk('IDAT', $idat) . png_chunk('IEND', '');
$pngCut = "\x89PNG\r\n\x1a\n" . png_chunk('IHDR', $ihdr);
check('png ep', image_file_is_truncated(write_temp_bytes('full.png', $png)) === false, $failures);
check('png iend nelkul', image_file_is_truncated(write_temp_bytes('cut.png', $pngCut)) === true, $failures);

$gif = 'GIF89a' . "\x01\x00\x01\x00\x80\x00\x00" . "\x00\x00\x00\xFF\xFF\xFF"
    . "\x21\xF9\x04\x00\x00\x00\x00\x00"
    . "\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00"
    . "\x02\x02\x44\x01\x00;";
$gifAnim = 'GIF89a' . "\x01\x00\x01\x00\x80\x00\x00" . "\x00\x00\x00\xFF\xFF\xFF"
    . "\x21\xF9\x04\x00\x00\x00\x00\x00"
    . "\x21\xF9\x04\x00\x00\x00\x00\x00"
    . "\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00"
    . "\x02\x02\x44\x01\x00;";
check('gif ep', image_file_is_truncated(write_temp_bytes('full.gif', $gif)) === false, $failures);
check('gif trailer nelkul', image_file_is_truncated(write_temp_bytes('cut.gif', substr($gif, 0, -1))) === true, $failures);
check('gif animalt ep', reg_photo_source_error(write_temp_bytes('anim.gif', $gifAnim), false) === 'Animált kép nem tölthető fel', $failures);

$webpChunk = 'VP8 ' . pack('V', 4) . 'abcd';
$webp = 'RIFF' . pack('V', 4 + strlen($webpChunk)) . 'WEBP' . $webpChunk;
$webpCut = 'RIFF' . pack('V', 4 + strlen($webpChunk) + 40) . 'WEBP' . $webpChunk;
check('webp ep', image_file_is_truncated(write_temp_bytes('full.webp', $webp)) === false, $failures);
check('webp rovid', image_file_is_truncated(write_temp_bytes('cut.webp', $webpCut)) === true, $failures);

$bmpInfo = pack('V', 40) . pack('V', 1) . pack('V', 1) . pack('v', 1) . pack('v', 24)
    . pack('V', 0) . pack('V', 4) . pack('V', 2835) . pack('V', 2835) . pack('V', 0) . pack('V', 0);
$bmpHead = 'BM' . pack('V', 58) . pack('V', 0) . pack('V', 54) . $bmpInfo;
check('bmp ep', image_file_is_truncated(write_temp_bytes('full.bmp', $bmpHead . "\x00\x00\x00\x00")) === false, $failures);
check('bmp pixel nelkul', image_file_is_truncated(write_temp_bytes('cut.bmp', $bmpHead)) === true, $failures);

$avif = pack('N', 20) . 'ftyp' . 'avif' . pack('N', 0) . 'avif';
$avifCut = pack('N', 40) . 'ftyp' . 'avif' . pack('N', 0) . 'avif';
check('avif ep', image_file_is_truncated(write_temp_bytes('full.avif', $avif)) === false, $failures);
check('avif csonka', image_file_is_truncated(write_temp_bytes('cut.avif', $avifCut)) === true, $failures);
check('nem kep', image_file_is_truncated(write_temp_bytes('note.txt', 'hello')) === false, $failures);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
