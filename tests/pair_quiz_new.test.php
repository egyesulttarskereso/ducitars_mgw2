<?php
/**
 * Száz új pár-kérdés promptja, szűrése és a két kimeneti fájl. Hálózat és adatbázis nélkül.
 *
 * Futtatás: php tests/pair_quiz_new.test.php
 *
 * Éles futás: /admin → Karbantartás → „Párkereső kérdések (2026)” → Száz új kérdés.
 */

require_once __DIR__ . '/../scripts/pair_quiz_new.php';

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

$select = pair_quiz_new_active_sql();
check('aktiv select', str_contains($select, "active = 'yes'") && str_contains($select, 'ORDER BY id'), $failures, $select);
check('nem ir', !preg_match('#\b(UPDATE|DELETE|INSERT|ALTER)\b#i', $select), $failures);

$examples = array(
    array('kerdes' => 'Főzöl?', 'v1' => 'Igen', 'v2' => 'Néha', 'v3' => 'Ritkán', 'v4' => 'Nem'),
);
$already = array(
    array('kerdes' => 'Sétálnál?', 'v1' => 'Igen', 'v2' => 'Néha', 'v3' => 'Ritkán', 'v4' => 'Nem'),
);
$prompt = pair_quiz_new_prompt($examples, $already, PAIR_QUIZ_NEW_BATCH);
check('prompt kor', str_contains($prompt, '40–60'), $failures);
check('prompt jatek', str_contains($prompt, 'játékos') && str_contains($prompt, 'ne évüljenek el'), $failures);
check('prompt pelda', str_contains($prompt, 'Főzöl? | Igen | Néha | Ritkán | Nem'), $failures);
check('prompt kesz', str_contains($prompt, 'Sétálnál? | Igen | Néha | Ritkán | Nem') && str_contains($prompt, 'nincsenek az adatbázisban'), $failures);
check('prompt darab', str_contains($prompt, 'pontosan ' . PAIR_QUIZ_NEW_BATCH), $failures);
check('adag', PAIR_QUIZ_NEW_BATCH === 10 && PAIR_QUIZ_NEW_MAX_TOKENS >= 16384, $failures);

$parsed = pair_quiz_new_parse('{"questions":[{"kerdes":"Főzöl?","v1":"Igen","v2":"Néha","v3":"Ritkán","v4":"Nem"},{"kerdes":"Mit főzöl a legszívesebben?","v1":"főzelék","v2":"leves","v3":"leves","v4":"sült"},{"kerdes":"Hogyan töltöd a vasárnapot?","v1":"Otthon","v2":"Vendégségben","v3":"Kirándulva","v4":"Olvasva"}]}');
check('parse harom', is_array($parsed) && count($parsed) === 3, $failures);
$taken = $parsed === null ? array() : pair_quiz_new_take($parsed, $examples, $already, 10);
check('dupla kerdes kint', count($taken) === 1 && $taken[0]['kerdes'] === 'Hogyan töltöd a vasárnapot?', $failures);

$row = array(
    'kerdes' => "Ki főz nálatok, O'Brien?",
    'v1' => 'főzelék',
    'v2' => 'leves',
    'v3' => 'sült',
    'v4' => 'a\\b',
);
$sql = pair_quiz_new_insert_text(array($row));
check('sql insert', str_contains($sql, 'INSERT INTO parkerdes_kerdesek (kerdes, v1, v2, v3, v4, active) VALUES ('), $failures);
check('sql entity', str_contains($sql, 'Ki f&#337;z') && str_contains($sql, 'f&#337;zelék') && !str_contains($sql, 'főzelék'), $failures);
check('sql idezo', str_contains($sql, "O''Brien") && str_contains($sql, "a\\\\b") && str_contains($sql, "'yes'"), $failures);

$plain = pair_quiz_new_plain(array($row));
check('szoveg nem entity', str_contains($plain, 'főzelék') && !str_contains($plain, '&#337;'), $failures);

$plainBytes = pair_quiz_new_latin2($plain);
$sqlBytes = pair_quiz_new_latin2($sql);
check('szoveg latin2', str_contains($plainBytes, "\xF5") && !str_contains($plainBytes, '&#337;'), $failures);
check('sql latin2 entity', str_contains($sqlBytes, 'f&#337;zel') && !str_contains($sqlBytes, "\xF5") && !str_contains($sqlBytes, "\xFB"), $failures);

$dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pair_quiz_new_' . getmypid();
@mkdir($dir);
$jsonPath = $dir . DIRECTORY_SEPARATOR . 'new.json';
$plainPath = $dir . DIRECTORY_SEPARATOR . 'new.txt';
$insertPath = $dir . DIRECTORY_SEPARATOR . 'new_insert.txt';
$stored = pair_quiz_new_store($jsonPath, array($row), $plainPath, $insertPath);
$back = pair_quiz_new_read($jsonPath);
check('mentes', $stored && $back['ok'] && count($back['questions']) === 1 && $back['questions'][0]['v1'] === 'főzelék', $failures);
$fileSql = (string) file_get_contents($insertPath);
check('fajl sql', str_contains($fileSql, 'f&#337;zel') && !str_contains($fileSql, "\xF5") && !str_contains($fileSql, "\xFB"), $failures);
file_put_contents($jsonPath, '{');
$broken = pair_quiz_new_read($jsonPath);
check('rontott json', $broken['ok'] === false && $broken['questions'] === array(), $failures);
@unlink($jsonPath);
@unlink($plainPath);
@unlink($insertPath);
@rmdir($dir);

echo $failures === 0 ? "OK\n" : "FAILED $failures\n";
exit($failures === 0 ? 0 : 1);
