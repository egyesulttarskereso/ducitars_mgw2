<?php
/**
 * Karbantartás, nem API. A PHOTO_DIR 00–99 könyvtáraiban a
 * {photo_id}_thumb120.jpg fájlokat nézi, ezres blokkokban. Ami nem
 * pontosan 90×120, azt a mellette lévő {photo_id}.jpg nagy képből
 * írja újra: a kép a keretbe fér, a kimaradó rész fehér, a vászon
 * mindig 90×120. A pontosan 90×120-as fájlt nem írja újra. A
 * _thumb250 és a _thumb400 kimarad.
 *
 * Indítás: /admin → Karbantartás → Thumb120 javítás.
 */

const THUMB120_REFIT_BATCH = 1000;

/**
 * @param mixed $json
 * @return array{shard:int,after:string}|array{error:string}
 */
function thumb120_refit_parse($json): array
{
    if (!is_array($json)) {
        return array('error' => 'bad_request');
    }
    $shard = $json['shard'] ?? null;
    if (is_string($shard) && preg_match('/^(?:0|[1-9][0-9]?)$/', $shard) === 1) {
        $shard = (int) $shard;
    }
    if (!is_int($shard) || $shard < 0 || $shard > 99) {
        return array('error' => 'bad_request');
    }
    $after = $json['after'] ?? '';
    if (!is_string($after) || ($after !== '' && preg_match('/^[0-9]+_thumb120\.jpg$/', $after) !== 1)) {
        return array('error' => 'bad_request');
    }
    return array('shard' => $shard, 'after' => $after);
}

function thumb120_refit_shard_name(int $shard): string
{
    return str_pad((string) $shard, 2, '0', STR_PAD_LEFT);
}

function thumb120_refit_name_ok(string $name): bool
{
    return preg_match('/^[0-9]+_thumb120\.jpg$/', $name) === 1;
}

/**
 * @return array{0:int,1:int}|null
 */
function thumb120_refit_jpeg_size(string $path): ?array
{
    $info = @getimagesize($path);
    if (!is_array($info) || (int) $info[2] !== IMAGETYPE_JPEG) {
        return null;
    }
    $width = (int) $info[0];
    $height = (int) $info[1];
    if ($width < 1 || $height < 1) {
        return null;
    }
    return array($width, $height);
}

function thumb120_refit_inside(string $dir, string $path): bool
{
    $root = realpath($dir);
    $file = realpath($path);
    if ($root === false || $file === false) {
        return false;
    }
    $prefix = rtrim($root, '/\\') . DIRECTORY_SEPARATOR;
    return str_starts_with($file, $prefix);
}

/** 26539_thumb120.jpg mellé a nagy kép: 26539.jpg. */
function thumb120_refit_original_name(string $thumbName): ?string
{
    if (preg_match('/^([0-9]+)_thumb120\.jpg$/', $thumbName, $match) !== 1) {
        return null;
    }
    return $match[1] . '.jpg';
}

function thumb120_refit_exact(int $width, int $height): bool
{
    $box = reg_photo_thumb120_box();
    return $width === $box[0] && $height === $box[1];
}

/**
 * A bélyeg nem olvasható JPEG. Üres fájlnál ez a pontos ok.
 */
function thumb120_refit_thumb_problem(string $path): string
{
    if (!is_file($path)) {
        return 'nincs bélyeg';
    }
    $bytes = @filesize($path);
    if ($bytes === 0 || $bytes === false) {
        return 'bélyeg üres';
    }
    return 'bélyeg';
}

/**
 * A 89×120-ról 90×120-ra növő bélyeg elkészül, de nem kap saját sort.
 * @param array{0:int,1:int} $from
 * @param array{0:int,1:int} $to
 */
function thumb120_refit_quiet(array $from, array $to): bool
{
    return $from === array(89, 120) && $to === array(90, 120);
}

/**
 * A kész JPEG a bélyeg helyére kerül. A nagy kép megmarad.
 * Linuxon a rename felülír. Windowson a cél előbb törlődik.
 */
function thumb120_refit_replace(string $original, string $thumb): bool
{
    $box = reg_photo_thumb120_box();
    $tmp = $thumb . '.refit.jpg';
    if (!reg_photo_write_padded_box($original, $tmp, $box[0], $box[1], 'thumb120_refit')) {
        @unlink($tmp);
        return false;
    }
    if (@rename($tmp, $thumb)) {
        return true;
    }
    if (PHP_OS_FAMILY === 'Windows') {
        @unlink($thumb);
        if (@rename($tmp, $thumb)) {
            return true;
        }
    }
    @unlink($tmp);
    return false;
}

/**
 * @return array{status:string,from:array{0:int,1:int}|null,to:array{0:int,1:int}|null,detail:string}
 */
function thumb120_refit_one(string $dir, string $name): array
{
    $none = array('status' => 'error', 'from' => null, 'to' => null, 'detail' => 'olvasás');
    if (!thumb120_refit_name_ok($name)) {
        return $none;
    }
    $base = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR;
    $path = $base . $name;
    $present = is_file($path);
    if ($present && !thumb120_refit_inside($dir, $path)) {
        return $none;
    }
    $size = $present ? thumb120_refit_jpeg_size($path) : null;
    if ($size !== null && thumb120_refit_exact($size[0], $size[1])) {
        return array('status' => 'fit', 'from' => $size, 'to' => $size, 'detail' => '');
    }
    $originalName = thumb120_refit_original_name($name);
    $original = $originalName === null ? '' : $base . $originalName;
    if ($original === '' || !is_file($original) || !thumb120_refit_inside($dir, $original)) {
        $detail = $size === null ? thumb120_refit_thumb_problem($path) : 'nincs eredeti';
        return array('status' => 'error', 'from' => $size, 'to' => null, 'detail' => $detail);
    }
    if (thumb120_refit_jpeg_size($original) === null) {
        $detail = $size === null ? thumb120_refit_thumb_problem($path) : 'eredeti';
        return array('status' => 'error', 'from' => $size, 'to' => null, 'detail' => $detail);
    }
    if (!thumb120_refit_replace($original, $path)) {
        return array('status' => 'error', 'from' => $size, 'to' => null, 'detail' => 'írás');
    }
    $written = thumb120_refit_jpeg_size($path);
    if ($written === null || !thumb120_refit_exact($written[0], $written[1])) {
        return array('status' => 'error', 'from' => $size, 'to' => null, 'detail' => 'írás');
    }
    return array('status' => 'resized', 'from' => $size, 'to' => $written, 'detail' => '');
}

/**
 * null: a könyvtár nem olvasható. Üres tömb: nincs _thumb120.jpg.
 * @return list<string>|null
 */
function thumb120_refit_names(string $dir): ?array
{
    $list = @scandir($dir);
    if (!is_array($list)) {
        return null;
    }
    $names = array();
    foreach ($list as $name) {
        if (thumb120_refit_name_ok($name)) {
            $names[] = $name;
        }
    }
    sort($names, SORT_STRING);
    return $names;
}

/**
 * Egy könyvtár következő szelete, legfeljebb ezer fájl. A $after az
 * utoljára megnézett fájlnév, üresen az elejétől. A sorok a nem
 * 90×120-as bélyegek: a nagy képből készült új méret, vagy a hiba.
 *
 * @return array{ok:bool,error?:string,shard:int,after:string,done:bool,examined:int,resized:int,errors:int,lines:list<string>}
 */
function thumb120_refit_step(string $root, int $shard, string $after, int $limit = THUMB120_REFIT_BATCH): array
{
    $empty = array(
        'ok' => false,
        'error' => 'bad_request',
        'shard' => $shard,
        'after' => $after,
        'done' => true,
        'examined' => 0,
        'resized' => 0,
        'errors' => 0,
        'lines' => array(),
    );
    if ($shard < 0 || $shard > 99 || ($after !== '' && !thumb120_refit_name_ok($after))) {
        return $empty;
    }
    $limit = max(1, min(THUMB120_REFIT_BATCH, $limit));
    $root = rtrim($root, "/\\");
    if ($root === '') {
        $empty['error'] = 'PHOTO_DIR üres';
        return $empty;
    }
    $label = thumb120_refit_shard_name($shard);
    $dir = $root . DIRECTORY_SEPARATOR . $label;
    $base = array(
        'ok' => true,
        'shard' => $shard,
        'after' => $after,
        'done' => true,
        'examined' => 0,
        'resized' => 0,
        'errors' => 0,
        'lines' => array(),
    );
    if (!is_dir($dir)) {
        $base['lines'][] = $label . ': nincs könyvtár';
        return $base;
    }
    $names = thumb120_refit_names($dir);
    if ($names === null) {
        $base['errors'] = 1;
        $base['lines'][] = $label . ': a könyvtár nem olvasható';
        return $base;
    }
    $pending = array();
    foreach ($names as $name) {
        if ($after !== '' && strcmp($name, $after) <= 0) {
            continue;
        }
        $pending[] = $name;
    }
    $slice = array_slice($pending, 0, $limit);
    $lines = array();
    $resized = 0;
    $errors = 0;
    $last = $after;
    foreach ($slice as $name) {
        $last = $name;
        $result = thumb120_refit_one($dir, $name);
        if ($result['status'] === 'resized' && $result['to'] !== null) {
            $resized++;
            $quiet = $result['from'] !== null && thumb120_refit_quiet($result['from'], $result['to']);
            if (!$quiet) {
                $fromText = $result['from'] === null ? 'üres' : ($result['from'][0] . 'x' . $result['from'][1]);
                $lines[] = $label . '/' . $name
                    . ' ' . $fromText
                    . ' -> ' . $result['to'][0] . 'x' . $result['to'][1];
            }
            continue;
        }
        if ($result['status'] === 'error') {
            $errors++;
            $detail = $result['detail'] !== '' ? $result['detail'] : 'olvasás';
            $lines[] = $label . '/' . $name . ' hiba: ' . $detail;
        }
    }
    $base['after'] = $last;
    $base['done'] = count($pending) <= $limit;
    $base['examined'] = count($slice);
    $base['resized'] = $resized;
    $base['errors'] = $errors;
    $base['lines'] = $lines;
    if ($base['done']) {
        $base['lines'][] = $label . ': kész';
    }
    return $base;
}
