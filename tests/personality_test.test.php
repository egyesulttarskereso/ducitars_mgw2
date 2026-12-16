<?php
/**
 * Személyiségteszt pontszám, döntetlen és SQL.
 * Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/personality_test.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('personality_test');
require_once __DIR__ . '/../lib/personality_test.php';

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

/**
 * @param array<int, string> $answers
 */
function legacy_type(array $answers, string $picked = ''): string
{
    $letters = '';
    $pairs = array(
        array(array(1), array('E', 'I')),
        array(array(2, 3), array('S', 'N')),
        array(array(4, 5), array('T', 'F')),
        array(array(6, 7), array('J', 'P')),
    );
    foreach ($pairs as $pair) {
        $countA = 0;
        $countB = 0;
        for ($block = 0; $block < 10; $block++) {
            foreach ($pair[0] as $offset) {
                $id = ($block * 7) + $offset;
                if ($answers[$id] === 'a') {
                    $countA++;
                } elseif ($answers[$id] === 'b') {
                    $countB++;
                }
            }
        }
        if ($countA === $countB) {
            $letters .= $picked;
        } else {
            $letters .= $countA > $countB ? $pair[1][0] : $pair[1][1];
        }
    }
    return $letters;
}

/**
 * @return array<int, string>
 */
function fill_answers(string $value): array
{
    $answers = array();
    for ($id = 1; $id <= 70; $id++) {
        $answers[$id] = $value;
    }
    return $answers;
}

$ids = personality_test_question_ids();
$flat = array();
foreach ($ids as $dimIds) {
    foreach ($dimIds as $id) {
        $flat[] = $id;
    }
}
sort($flat);
$expected = range(1, 70);
check('70 kulonbozo kerdes', $flat === $expected, $failures);
check('EI elso es utolso', $ids['EI'][0] === 1 && $ids['EI'][9] === 64, $failures);
check('SN 20 kerdes', count($ids['SN']) === 20 && $ids['SN'][0] === 2 && $ids['SN'][19] === 66, $failures);
check('JP utolso', $ids['JP'][19] === 70, $failures);

$allA = fill_answers('a');
$allB = fill_answers('b');
$resolvedA = personality_test_resolve($allA, array());
$resolvedB = personality_test_resolve($allB, array());
check('minden a', $resolvedA['completed'] === true && $resolvedA['type'] === 'ESTJ' && $resolvedA['type'] === legacy_type($allA), $failures, (string) $resolvedA['type']);
check('minden b', $resolvedB['type'] === 'INFP' && $resolvedB['type'] === legacy_type($allB), $failures, (string) $resolvedB['type']);

$tied = $allA;
foreach ($ids['EI'] as $index => $id) {
    if ($index < 5) {
        $tied[$id] = 'b';
    }
}
$open = personality_test_resolve($tied, array());
check('EI dontetlen', $open['completed'] === false && $open['type'] === null && $open['needs_tie'] === array('EI'), $failures, implode(',', $open['needs_tie']));
$picked = personality_test_resolve($tied, array('EI' => 'I'));
check('EI valasztas', $picked['completed'] === true && $picked['type'] === 'ISTJ' && $picked['needs_tie'] === array(), $failures, (string) $picked['type']);
$ignored = personality_test_resolve($allA, array('EI' => 'I'));
check('nem dontetlen betu nem irja felul', $ignored['type'] === 'ESTJ', $failures, (string) $ignored['type']);

$parsed = personality_test_parse_submit(array('answers' => $allA, 'ties' => array('SN' => 'n')));
check('ties betu', !isset($parsed['error']) && ($parsed['ties']['SN'] ?? '') === 'N', $failures);
$asJson = personality_test_parse_submit(array('answers' => json_encode($allA), 'ties' => '{"JP":"P"}'));
check('json szoveg', !isset($asJson['error']) && count($asJson['answers']) === 70 && ($asJson['ties']['JP'] ?? '') === 'P', $failures);
$list = array_values($allA);
check('lista 70', personality_test_answers($list) === $allA, $failures);
check('hianyos', personality_test_parse_submit(array('answers' => array(1 => 'a')))['error'] === 'bad_request', $failures);
check('rossz betu', personality_test_parse_submit(array('answers' => $allA, 'ties' => array('EI' => 'S')))['error'] === 'bad_request', $failures);
check('ures', personality_test_parse_submit(array())['error'] === 'bad_request', $failures);

$row = array('t1' => 'e', 't2' => 'n', 't3' => 'f', 't4' => 'p', 'tipus' => 'XXXX', 'kerd_1' => 'A', 'kerd_2' => 'b', 'kerd_3' => '');
for ($id = 4; $id <= 70; $id++) {
    $row['kerd_' . $id] = 'a';
}
$public = personality_test_public($row);
check('kesz tipus a betukbol', $public['completed'] === true && $public['type'] === 'ENFP', $failures, (string) $public['type']);
check('valasz normalizalas', ($public['answers']['1'] ?? '') === 'a' && ($public['answers']['2'] ?? '') === 'b' && !isset($public['answers']['3']), $failures);
$empty = personality_test_public(null);
check('nincs sor', $empty['completed'] === false && $empty['type'] === null && $empty['answers'] instanceof stdClass, $failures);
$partial = personality_test_public(array('t1' => 'E', 't2' => '', 't3' => '', 't4' => ''));
check('reszleges nem kesz', $partial['completed'] === false && $partial['type'] === null, $failures);

$select = personality_test_select_sql();
$update = personality_test_update_sql();
$insert = personality_test_insert_sql();
check('olvasas', str_contains($select, 'kerd_1') && str_contains($select, 'kerd_70') && str_contains($select, 'ORDER BY id DESC LIMIT 1') && str_contains($select, 'member_id = ?'), $failures);
check('frissites', str_contains($update, 'testdate = NOW()') && str_contains($update, 'tipus = ?') && str_contains($update, 'WHERE member_id = ?'), $failures);
check('beszuras', str_contains($insert, 'INSERT INTO ps_test') && str_contains($insert, 'NOW()'), $failures);
check('torles', personality_test_delete_sql() === 'DELETE FROM ps_test WHERE member_id = ?', $failures);

$updateBind = personality_test_update_bind(42, $allA, $resolvedA['letters'], 'ESTJ');
$insertBind = personality_test_insert_bind(42, $allA, $resolvedA['letters'], 'ESTJ');
check('update bind', $updateBind['types'] === str_repeat('s', 75) . 'i' && count($updateBind['values']) === 76 && $updateBind['values'][75] === 42 && $updateBind['values'][74] === 'ESTJ', $failures);
check('insert bind', $insertBind['types'] === 'i' . str_repeat('s', 75) && $insertBind['values'][0] === 42 && $insertBind['values'][5] === 'ESTJ' && $insertBind['values'][6] === 'a', $failures);

if ($failures > 0) {
    echo "FAIL: $failures\n";
    exit(1);
}
echo "OK\n";
