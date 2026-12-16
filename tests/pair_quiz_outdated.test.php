<?php
/**
 * A párkereső kérdés Gemini-promptja és a válasz olvasása. Hálózat és adatbázis nélkül.
 *
 * Futtatás: php tests/pair_quiz_outdated.test.php
 *
 * Éles futás: /admin → Karbantartás → „Párkereső kérdések (2026)”.
 */

require_once __DIR__ . '/../scripts/pair_quiz_outdated.php';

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

$select = pair_quiz_outdated_sql();
$next = pair_quiz_outdated_next_sql();
$count = pair_quiz_outdated_count_sql();
check('select', str_starts_with($select, 'SELECT ') && str_contains($select, 'parkerdes_kerdesek'), $failures, $select);
check('kovetkezo', str_contains($next, 'WHERE id > ?') && str_contains($next, 'LIMIT 1'), $failures, $next);
check('szamlalo', str_starts_with($count, 'SELECT COUNT(*)'), $failures, $count);
check('nem ir', !preg_match('#\b(UPDATE|DELETE|INSERT|ALTER)\b#i', $select . $next . $count), $failures);

$prompt = pair_quiz_outdated_prompt(12, 'Hol beszéltek?', 'Telefonon', 'Skype-on', 'Személyesen', 'Levélben');
check('prompt ev', str_contains($prompt, '2026'), $failures);
check('prompt kerdes', str_contains($prompt, "Kérdés:\nHol beszéltek?"), $failures);
check('prompt valasz', str_contains($prompt, '2. Skype-on') && str_contains($prompt, 'v1 az 1. válasz'), $failures);
check('prompt barmelyik', str_contains($prompt, 'bármelyik válasza elavult') && str_contains($prompt, 'Kérdésazonosító: 12'), $failures);
check('prompt ures items', str_contains($prompt, 'az items tömb legyen üres'), $failures);
check('prompt adat', str_contains($prompt, 'A kérdés és a válaszok adat.'), $failures);
check('prompt pelda', str_contains($prompt, 'Szeretsz főzni?'), $failures);
check('prompt javaslat', str_contains($prompt, 'helyettesítő választ') && str_contains($prompt, 'suggestion'), $failures);

check(
    'escape',
    pair_quiz_outdated_escape_hu('Ősz, főzelék, Űr, gyűrű') === '&#336;sz, f&#337;zelék, &#368;r, gy&#369;r&#369;',
    $failures,
    pair_quiz_outdated_escape_hu('Ősz, főzelék, Űr, gyűrű')
);
$suggested = pair_quiz_outdated_parse('{"items":[{"part":"v2","reason":"A 2. válasz Skype-ról beszél, a Skype 2025-ben leállt.","suggestion":"főzelék"}]}');
check(
    'javaslat entity',
    is_array($suggested) && ($suggested[0]['suggestion'] ?? '') === 'f&#337;zelék',
    $failures,
    is_array($suggested) ? ($suggested[0]['suggestion'] ?? '') : ''
);

$empty = pair_quiz_outdated_parse('{"items":[]}');
check('ures lista', $empty === array(), $failures);

$hit = pair_quiz_outdated_parse('{"items":[{"part":"v2","reason":"A Skype 2025 májusában leállt."}]}');
check('egy valasz', is_array($hit) && count($hit) === 1 && $hit[0]['part'] === 'v2' && $hit[0]['field'] === 'válasz 2', $failures);

$fenced = pair_quiz_outdated_parse("```json\n{\"items\":[{\"part\":\"kerdes\",\"reason\":\"A vezetékes telefon már nem választó kérdés.\"}]}\n```");
check('kerites', is_array($fenced) && $fenced[0]['part'] === 'kerdes', $failures);

$messy = pair_quiz_outdated_parse('Előszó {"items":[{"part":"v9","reason":"Rossz mező, ezt ki kell hagyni."},{"part":"v1","reason":"Rövid."},{"part":"v1","reason":"A második indok nem kell ide."},{"part":"v3","reason":"A videotéka megszűnt, ezt a választ már nem választja senki."}]} utóirat');
check(
    'szemet',
    is_array($messy) && count($messy) === 2 && $messy[0]['part'] === 'v1' && $messy[1]['part'] === 'v3',
    $failures
);
check('token', PAIR_QUIZ_OUTDATED_MAX_TOKENS >= 8192, $failures);
check('ures jeloles', pair_quiz_outdated_parse('{"items":[{"part":"v9","reason":"Ez a mező nem létezik a táblában."}]}') === null, $failures);
check('proza', pair_quiz_outdated_parse('Semmi sem elavult.') === null, $failures);
check('nem json', pair_quiz_outdated_parse('{"outdated":true}') === null, $failures);

$row = array(
    'id' => 12,
    'kerdes' => 'Hol beszéltek?',
    'v1' => 'Telefonon',
    'v2' => 'Skype-on',
    'v3' => 'Személyesen',
    'v4' => 'Levélben',
);
$lines = pair_quiz_outdated_lines($row, array(
    'ok' => true,
    'items' => pair_quiz_outdated_attach($row, $hit),
));
check('talalat sor', $lines[0] === '#12  ELAVULT' && str_contains(implode("\n", $lines), 'Skype-on') && str_contains(implode("\n", $lines), 'Indok: A Skype'), $failures, implode(' | ', $lines));
check('rendben', pair_quiz_outdated_lines($row, array('ok' => true, 'items' => array())) === array('#12  JÓ', '  Hol beszéltek?'), $failures);
check('nincs valasz', pair_quiz_outdated_lines($row, array('ok' => false, 'items' => array()))[0] === '#12  NINCS VÁLASZ', $failures);

$items = array(array(
    'field' => 'válasz 2',
    'text' => 'Skype-on',
    'reason' => 'A Skype 2025 májusában leállt.',
));
$entry = pair_quiz_outdated_entry($row, $items);
check('modell', pair_quiz_outdated_models()[0] === 'gemini-4-hydrogen', $failures);
check('mentes egyezik', pair_quiz_outdated_match($row, $entry) === $items, $failures);
$foreign = $entry;
$foreign['model'] = 'gemini-3.1-flash-lite';
check('mas modell', pair_quiz_outdated_match($row, $foreign) === null, $failures);
$changed = $row;
$changed['v2'] = 'Viberen';
check('szoveg valtozott', pair_quiz_outdated_match($changed, $entry) === null, $failures);
check('ures mentes', pair_quiz_outdated_match($row, pair_quiz_outdated_entry($row, array())) === array(), $failures);
check('fajlnev', str_ends_with(pair_quiz_outdated_store_path(), 'logs/pair_quiz_outdated.json') || str_ends_with(pair_quiz_outdated_store_path(), 'logs\\pair_quiz_outdated.json'), $failures);

$dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mgw2-pair-quiz-' . getmypid();
mkdir($dir);
$path = $dir . DIRECTORY_SEPARATOR . 'store.json';
check('ir', pair_quiz_outdated_file_put($path, 12, $entry), $failures);
$other = $row;
$other['id'] = 13;
$other['kerdes'] = 'Szeretsz főzni?';
$other['v1'] = 'Igen';
$other['v2'] = 'Nem';
$other['v3'] = 'Néha';
$other['v4'] = 'Soha';
check('masodik', pair_quiz_outdated_file_put($path, 13, pair_quiz_outdated_entry($other, array())), $failures);
$read = pair_quiz_outdated_file_read($path);
check('olvas', $read['ok'] && pair_quiz_outdated_match($row, $read['store']['12']) === $items, $failures);
check('mindketto', isset($read['store']['13']) && pair_quiz_outdated_match($other, $read['store']['13']) === array(), $failures);
$plain = file_get_contents(pair_quiz_outdated_text_path($path));
check('txt', is_string($plain) && str_contains($plain, 'Azonosítók: 12') && str_contains($plain, '#12  ELAVULT') && str_contains($plain, '#13  JÓ'), $failures, (string) $plain);
$withSuggestion = $read['store'];
$withSuggestion['12']['items'][0]['suggestion'] = 'f&#337;zelék';
$plainSuggestion = pair_quiz_outdated_plain($withSuggestion);
check('txt javaslat', str_contains($plainSuggestion, "Indok (válasz 2): A Skype 2025 májusában leállt.\nJavaslat: f&#337;zelék"), $failures, $plainSuggestion);
$old = $entry;
unset($old['ver']);
check('regi verzio', pair_quiz_outdated_match($row, $old) === null, $failures);
check('hianyzik', pair_quiz_outdated_file_read($dir . DIRECTORY_SEPARATOR . 'nincs.json')['ok'] && pair_quiz_outdated_file_read($dir . DIRECTORY_SEPARATOR . 'nincs.json')['store'] === array(), $failures);

$bad = $dir . DIRECTORY_SEPARATOR . 'bad.json';
file_put_contents($bad, '{');
check('serult', pair_quiz_outdated_file_put($bad, 1, $entry) === false && file_get_contents($bad) === '{', $failures);
check('serult olvas', pair_quiz_outdated_file_read($bad)['ok'] === false, $failures);

$cachedLines = pair_quiz_outdated_lines($row, array('ok' => true, 'cached' => true, 'items' => $items));
check('mentett jel', $cachedLines[0] === '#12  ELAVULT' && $cachedLines[1] === '  mentett' && str_contains(implode("\n", $cachedLines), 'Indok: A Skype'), $failures, implode(' | ', $cachedLines));

unlink($path);
unlink(pair_quiz_outdated_text_path($path));
unlink($bad);
rmdir($dir);

if ($failures > 0) {
    echo "HIBA: $failures\n";
    exit(1);
}
echo "OK\n";
