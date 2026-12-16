<?php
/**
 * Száz új pár-kérdés a gemini-4-hydrogennel. A példák a
 * parkerdes_kerdesek active=yes sorai. A táblát nem írja.
 *
 * A szöveg: logs/pair_quiz_new.txt
 * Az INSERT: logs/pair_quiz_new_insert.txt
 * Mindkettő ISO-8859-2. Az SQL-ben az ő, Ő, ű, Ű HTML-kód.
 * A folytatás a logs/pair_quiz_new.json fájlból indul.
 */

require_once __DIR__ . '/pair_quiz_outdated.php';

const PAIR_QUIZ_NEW_TOTAL = 100;
const PAIR_QUIZ_NEW_BATCH = 10;
const PAIR_QUIZ_NEW_MAX_TOKENS = 16384;

function pair_quiz_new_active_sql(): string
{
    return 'SELECT id, kerdes, v1, v2, v3, v4 FROM parkerdes_kerdesek WHERE active = \'yes\' ORDER BY id';
}

function pair_quiz_new_store_path(): string
{
    return __DIR__ . '/../logs/pair_quiz_new.json';
}

function pair_quiz_new_plain_path(): string
{
    return __DIR__ . '/../logs/pair_quiz_new.txt';
}

function pair_quiz_new_insert_path(): string
{
    return __DIR__ . '/../logs/pair_quiz_new_insert.txt';
}

function pair_quiz_new_fold(string $text): string
{
    $text = strtr($text, array(
        'á' => 'a', 'Á' => 'a',
        'é' => 'e', 'É' => 'e',
        'í' => 'i', 'Í' => 'i',
        'ó' => 'o', 'Ó' => 'o',
        'ö' => 'o', 'Ö' => 'o',
        'ő' => 'o', 'Ő' => 'o',
        'ú' => 'u', 'Ú' => 'u',
        'ü' => 'u', 'Ü' => 'u',
        'ű' => 'u', 'Ű' => 'u',
    ));
    return strtolower($text);
}

/**
 * @param list<array{kerdes: string, v1: string, v2: string, v3: string, v4: string}> $examples
 * @param list<array{kerdes: string, v1: string, v2: string, v3: string, v4: string}> $already
 */
function pair_quiz_new_prompt(array $examples, array $already, int $count): string
{
    $sample = array();
    foreach ($examples as $row) {
        $sample[] = trim($row['kerdes'])
            . ' | ' . trim($row['v1'])
            . ' | ' . trim($row['v2'])
            . ' | ' . trim($row['v3'])
            . ' | ' . trim($row['v4']);
    }
    $done = array();
    foreach ($already as $row) {
        $done[] = trim($row['kerdes'])
            . ' | ' . trim($row['v1'])
            . ' | ' . trim($row['v2'])
            . ' | ' . trim($row['v3'])
            . ' | ' . trim($row['v4']);
    }
    $sampleText = $sample === array() ? '(nincs aktív kérdés)' : implode("\n", $sample);
    $doneText = $done === array() ? '(még nincs)' : implode("\n", $done);

    return "Te a Ducitárs.hu szerkesztője vagy. A Ducitárs.hu magyar társkereső, a tagok jellemzően 40–60 évesek. "
        . "A pár-kérdés egy játékos kérdőív két ismerkedő között: mindketten ugyanazokra a kérdésekre választanak a négy lehetőség közül, "
        . "és ebből könnyedén, játékosan megismerhetik a másik felet. Nem vizsga, nem önéletrajz, nem orvosi vagy anyagi felmérés.\n\n"
        . "Készíts pontosan " . $count . " új kérdést. Minden kérdéshez pontosan négy rövid válasz tartozik. "
        . "A tag a négy közül választ egyet.\n\n"
        . "A kérdés és a válaszok ne évüljenek el. 2026-ban és tíz év múlva is ugyanúgy érthetőek legyenek. "
        . "Ne legyen bennük márka, alkalmazás, közösségi oldal, ár, pénznem, divat, politikai aktualitás, "
        . "híresség, műsor, vagy olyan technika, ami megszűnhet. A hétköznapi emberi szokás, figyelem, humor, "
        . "közös idő, otthon, főzés, utazás, család, barátság és értékek időtállóak.\n\n"
        . "A hangnem felnőtt és meleg, 40–60 évesekhez szól. Nem gyerekes, nem trágár, nem leckéztető. "
        . "A négy válasz valódi választás: ne ismétlődjön, és ne legyen köztük egyetlen nyilvánvalóan helyes válasz. "
        . "Egy kérdés és egy válasz legfeljebb 80 karakter.\n\n"
        . "Ne másold és ne fogalmazd újra a meglévő aktív kérdéseket. "
        . "A már megírt új kérdéseket se ismételd: ezek még nincsenek az adatbázisban, de a négy válaszukkal együtt lent vannak.\n\n"
        . "A válaszod kizárólag ez a JSON legyen, más szöveg nélkül. Pontosan " . $count . " elem:\n"
        . "{\"questions\":[{\"kerdes\":\"...\",\"v1\":\"...\",\"v2\":\"...\",\"v3\":\"...\",\"v4\":\"...\"}]}\n"
        . "Rendes magyar betűkkel írj.\n\n"
        . "Meglévő aktív kérdések, ezeket ne ismételd. A sor: kérdés | 1. válasz | 2. válasz | 3. válasz | 4. válasz\n"
        . $sampleText . "\n\n"
        . "Már elkészült új kérdések, ezek még nincsenek az adatbázisban. Ezeket se ismételd. A sor: kérdés | 1. válasz | 2. válasz | 3. válasz | 4. válasz\n"
        . $doneText . "\n";
}

/**
 * @return list<array{kerdes: string, v1: string, v2: string, v3: string, v4: string}>|null
 */
function pair_quiz_new_parse(string $text): ?array
{
    $text = trim($text);
    if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/su', $text, $fenced) === 1) {
        $text = trim($fenced[1]);
    }
    $decoded = json_decode($text, true);
    if (!is_array($decoded)) {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end <= $start) {
            return null;
        }
        $decoded = json_decode(substr($text, $start, $end - $start + 1), true);
    }
    if (!is_array($decoded) || !isset($decoded['questions']) || !is_array($decoded['questions'])) {
        return null;
    }
    $out = array();
    foreach ($decoded['questions'] as $item) {
        if (!is_array($item)) {
            continue;
        }
        $row = array();
        foreach (array('kerdes', 'v1', 'v2', 'v3', 'v4') as $key) {
            if (!isset($item[$key]) || !is_string($item[$key])) {
                $row = array();
                break;
            }
            $value = trim((string) (preg_replace('/\s+/u', ' ', trim($item[$key])) ?? trim($item[$key])));
            if ($value === '') {
                $row = array();
                break;
            }
            $row[$key] = $value;
        }
        if ($row !== array()) {
            $out[] = $row;
        }
    }
    return $out;
}

function pair_quiz_new_latin2(string $utf8): string
{
    $converted = @iconv('UTF-8', 'ISO-8859-2//IGNORE', $utf8);
    return $converted === false ? '' : $converted;
}

function pair_quiz_new_fits(string $utf8): bool
{
    $stored = pair_quiz_new_latin2(pair_quiz_outdated_escape_hu($utf8));
    return $stored !== '' && strlen($stored) <= 255;
}

/**
 * @param list<array{kerdes: string, v1: string, v2: string, v3: string, v4: string}> $rows
 * @return array<string, true>
 */
function pair_quiz_new_seen(array $rows): array
{
    $seen = array();
    foreach ($rows as $row) {
        $seen[pair_quiz_new_fold($row['kerdes'])] = true;
    }
    return $seen;
}

/**
 * @param list<array{kerdes: string, v1: string, v2: string, v3: string, v4: string}> $parsed
 * @param list<array{kerdes: string, v1: string, v2: string, v3: string, v4: string}> $examples
 * @param list<array{kerdes: string, v1: string, v2: string, v3: string, v4: string}> $already
 * @return list<array{kerdes: string, v1: string, v2: string, v3: string, v4: string}>
 */
function pair_quiz_new_take(array $parsed, array $examples, array $already, int $count): array
{
    $seen = pair_quiz_new_seen(array_merge($examples, $already));
    $out = array();
    foreach ($parsed as $row) {
        if (count($out) >= $count) {
            break;
        }
        $key = pair_quiz_new_fold($row['kerdes']);
        if (isset($seen[$key])) {
            continue;
        }
        $ok = true;
        foreach (array('kerdes', 'v1', 'v2', 'v3', 'v4') as $field) {
            if (!pair_quiz_new_fits($row[$field])) {
                $ok = false;
                break;
            }
        }
        $answers = array();
        foreach (array('v1', 'v2', 'v3', 'v4') as $field) {
            $answer = pair_quiz_new_fold($row[$field]);
            if (isset($answers[$answer])) {
                $ok = false;
                break;
            }
            $answers[$answer] = true;
        }
        if (!$ok) {
            continue;
        }
        $seen[$key] = true;
        $out[] = $row;
    }
    return $out;
}

/**
 * @param list<array{kerdes: string, v1: string, v2: string, v3: string, v4: string}> $questions
 */
function pair_quiz_new_plain(array $questions): string
{
    $lines = array(
        'Új pár-kérdések, ' . count($questions) . ' darab',
        '40-60 éves társkeresőknek. A táblát ez a fájl nem módosítja.',
        '',
    );
    $n = 1;
    foreach ($questions as $row) {
        $lines[] = $n . '. ' . $row['kerdes'];
        $lines[] = '1. ' . $row['v1'];
        $lines[] = '2. ' . $row['v2'];
        $lines[] = '3. ' . $row['v3'];
        $lines[] = '4. ' . $row['v4'];
        $lines[] = '';
        $n++;
    }
    return implode("\n", $lines);
}

function pair_quiz_new_sql_literal(string $utf8): string
{
    $text = pair_quiz_outdated_escape_hu($utf8);
    $text = str_replace('\\', '\\\\', $text);
    $text = str_replace("'", "''", $text);
    return "'" . $text . "'";
}

/**
 * @param list<array{kerdes: string, v1: string, v2: string, v3: string, v4: string}> $questions
 */
function pair_quiz_new_insert_text(array $questions): string
{
    $lines = array(
        '-- Új pár-kérdések. Kézzel futtatandó. A hosszú o és u HTML-kód.',
        '',
    );
    foreach ($questions as $row) {
        $lines[] = 'INSERT INTO parkerdes_kerdesek (kerdes, v1, v2, v3, v4, active) VALUES ('
            . pair_quiz_new_sql_literal($row['kerdes']) . ', '
            . pair_quiz_new_sql_literal($row['v1']) . ', '
            . pair_quiz_new_sql_literal($row['v2']) . ', '
            . pair_quiz_new_sql_literal($row['v3']) . ', '
            . pair_quiz_new_sql_literal($row['v4']) . ", 'yes');";
    }
    $lines[] = '';
    return implode("\n", $lines);
}

/**
 * @return array{ok: bool, questions: list<array{kerdes: string, v1: string, v2: string, v3: string, v4: string}>}
 */
function pair_quiz_new_read(string $path): array
{
    if (!is_file($path)) {
        return array('ok' => true, 'questions' => array());
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || trim($raw) === '') {
        return array('ok' => true, 'questions' => array());
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || !isset($decoded['questions']) || !is_array($decoded['questions'])) {
        return array('ok' => false, 'questions' => array());
    }
    $parsed = pair_quiz_new_parse(json_encode(array('questions' => $decoded['questions']), JSON_UNESCAPED_UNICODE));
    if ($parsed === null) {
        return array('ok' => false, 'questions' => array());
    }
    return array('ok' => true, 'questions' => $parsed);
}

/**
 * @param list<array{kerdes: string, v1: string, v2: string, v3: string, v4: string}> $questions
 */
function pair_quiz_new_store(string $path, array $questions, ?string $plainPath = null, ?string $insertPath = null): bool
{
    $plainPath = $plainPath ?? pair_quiz_new_plain_path();
    $insertPath = $insertPath ?? pair_quiz_new_insert_path();
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 02775, true) && !is_dir($dir)) {
        return false;
    }
    $json = json_encode(
        array('questions' => $questions),
        JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE
    );
    if (!is_string($json)) {
        return false;
    }
    if (@file_put_contents($path, $json . "\n") === false) {
        return false;
    }
    @chmod($path, 0664);
    $plain = pair_quiz_new_latin2(pair_quiz_new_plain($questions));
    $insert = pair_quiz_new_latin2(pair_quiz_new_insert_text($questions));
    $plainOk = @file_put_contents($plainPath, $plain) !== false;
    $insertOk = @file_put_contents($insertPath, $insert) !== false;
    if ($plainOk) {
        @chmod($plainPath, 0664);
    }
    if ($insertOk) {
        @chmod($insertPath, 0664);
    }
    return $plainOk && $insertOk;
}

/**
 * @return list<array{id: int, kerdes: string, v1: string, v2: string, v3: string, v4: string}>|null
 */
function pair_quiz_new_load(): ?array
{
    $result = db()->query(pair_quiz_new_active_sql());
    if ($result === false) {
        if (function_exists('app_log')) {
            app_log('pair_quiz_outdated', 'new questions select failed');
        }
        return null;
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = array(
            'id' => (int) $row['id'],
            'kerdes' => pair_quiz_outdated_text((string) $row['kerdes']),
            'v1' => pair_quiz_outdated_text((string) $row['v1']),
            'v2' => pair_quiz_outdated_text((string) $row['v2']),
            'v3' => pair_quiz_outdated_text((string) $row['v3']),
            'v4' => pair_quiz_outdated_text((string) $row['v4']),
        );
    }
    $result->free();
    return $rows;
}

/**
 * @param list<array{kerdes: string, v1: string, v2: string, v3: string, v4: string}> $added
 * @return list<string>
 */
function pair_quiz_new_lines(array $added, int $total): array
{
    $lines = array('Új kérdések: +' . count($added) . ', összesen ' . $total . '/' . PAIR_QUIZ_NEW_TOTAL);
    $n = $total - count($added) + 1;
    foreach ($added as $row) {
        $lines[] = $n . '. ' . $row['kerdes'];
        $n++;
    }
    return $lines;
}

/**
 * @return array{ok: bool, done?: bool, failed?: bool, config?: bool, total?: int, added?: int, lines?: list<string>, error?: string}
 */
function pair_quiz_new_step(): array
{
    require_once __DIR__ . '/../lib/reg_ai_bio.php';

    $examples = pair_quiz_new_load();
    if ($examples === null) {
        return array('ok' => false, 'error' => 'read_failed');
    }
    $path = pair_quiz_new_store_path();
    $read = pair_quiz_new_read($path);
    if (!$read['ok']) {
        return array('ok' => false, 'error' => 'read_failed');
    }
    $have = $read['questions'];
    if (count($have) >= PAIR_QUIZ_NEW_TOTAL) {
        pair_quiz_new_store($path, $have);
        return array(
            'ok' => true,
            'done' => true,
            'failed' => false,
            'config' => false,
            'total' => count($have),
            'added' => 0,
            'lines' => array('Megvan a ' . PAIR_QUIZ_NEW_TOTAL . ' kérdés. A txt és az INSERT fájl friss.'),
        );
    }

    $apiKey = defined('GEMINI_API_KEY') ? reg_ai_env_value((string) GEMINI_API_KEY) : '';
    if ($apiKey === '' || !reg_ai_model_name_ok(PAIR_QUIZ_OUTDATED_MODEL)) {
        return array(
            'ok' => true,
            'done' => false,
            'failed' => true,
            'config' => true,
            'total' => count($have),
            'added' => 0,
            'lines' => array('A Gemini kulcs vagy a modell nincs beállítva.'),
        );
    }

    $need = min(PAIR_QUIZ_NEW_BATCH, PAIR_QUIZ_NEW_TOTAL - count($have));
    $prompt = pair_quiz_new_prompt($examples, $have, $need);
    $text = pair_quiz_outdated_complete($prompt, PAIR_QUIZ_OUTDATED_MODEL, PAIR_QUIZ_NEW_MAX_TOKENS, 0.7);
    $parsed = $text === null ? null : pair_quiz_new_parse($text);
    $added = $parsed === null ? array() : pair_quiz_new_take($parsed, $examples, $have, $need);
    if ($added === array()) {
        return array(
            'ok' => true,
            'done' => false,
            'failed' => true,
            'config' => false,
            'total' => count($have),
            'added' => 0,
            'lines' => array('A modell nem adott használható új kérdést. Megállítva, eddig ' . count($have) . ' van.'),
        );
    }

    $all = array_merge($have, $added);
    if (!pair_quiz_new_store($path, $all)) {
        return array('ok' => false, 'error' => 'write_failed', 'total' => count($have));
    }
    return array(
        'ok' => true,
        'done' => count($all) >= PAIR_QUIZ_NEW_TOTAL,
        'failed' => false,
        'config' => false,
        'total' => count($all),
        'added' => count($added),
        'lines' => pair_quiz_new_lines($added, count($all)),
    );
}
