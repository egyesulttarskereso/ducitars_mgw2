<?php
/**
 * Bemutatkozás-segítő DB és HTTP nélkül: lakhely, tények, válaszfeldolgozás.
 * Futtatás: php tests/reg_ai_bio.test.php
 */

require_once __DIR__ . '/../lib/reg_ai_bio.php';

$failures = 0;

function check(string $label, bool $condition, int &$failures): void
{
    if ($condition) {
        echo "PASS: $label\n";
    } else {
        echo "FAIL: $label\n";
        $failures++;
    }
}

check(
    'magyar varos',
    reg_ai_place_label('0', '6', '3137', 'Szeged') === 'Szeged, Csongrád-Csanád',
    $failures
);
check(
    'budapest kerulet',
    reg_ai_place_label('0', '5', '-13', null) === 'XIII. kerület, Budapest',
    $failures
);
check(
    'europa orszagresz',
    reg_ai_place_label('5000', '6000', '1', 'Bajorország') === 'Bajorország, Németország',
    $failures
);
check(
    'egyeb europa',
    reg_ai_place_label('5000', '5000', '', null) === 'Egyéb európai ország',
    $failures
);
check(
    'foldresz',
    reg_ai_place_label('5003', '', '', null) === 'Észak-Amerika (USA)',
    $failures
);
check(
    'nincs ures varmegye',
    reg_ai_place_label('5005', '', '', null) === 'Dél-Amerika',
    $failures
);

$reg = array(
    1 => array('gender' => 'female', 'searched_gender' => 'male'),
    3 => array(
        'name' => 'Éva',
        'birth_y' => '1990',
        'birth_m' => '5',
        'birth_d' => '2',
        'continent' => '5001',
        'email' => 'eva@example.com',
        'mobile_postfix' => '1234567',
    ),
    5 => array('marital_status' => 'elvált', 'children' => 'még nincsenek'),
    6 => array('school' => 'egyetem', 'job' => 'irodai'),
    7 => array('height' => '168', 'build' => 'átlagos', 'hair_color' => 'barna', 'smoking' => 'nem', 'humor' => 'átlagos'),
);
$facts = reg_ai_bio_facts($reg, null);
check('nev', ($facts['Keresztnév'] ?? '') === 'Éva', $failures);
check('azsia', ($facts['Lakhely'] ?? '') === 'Ázsia', $failures);
check('nincs email a tenyekben', !in_array('eva@example.com', $facts, true), $failures);
check('magassag', ($facts['Magasság'] ?? '') === '168 cm', $failures);
$prompt = reg_ai_bio_prompt($facts);
check('prompt nem tartalmaz emailt', !str_contains($prompt, 'eva@example.com'), $failures);

$body = str_repeat('á', 120);
$json = json_encode(array(
    'friendly' => $body,
    'concise' => $body . '!',
    'humorous' => $body . '?',
));
$parsed = reg_ai_parse_suggestions("```json\n" . $json . "\n```");
check('parse keretes json', $parsed !== null && $parsed['friendly'] === $body, $failures);
check('rovid elutasitva', reg_ai_parse_suggestions('{"friendly":"rövid","concise":"rövid","humorous":"rövid"}') === null, $failures);
$short = str_repeat('á', 40);
check('negyven karakter meg marad', reg_ai_parse_suggestions(json_encode(array(
    'friendly' => $short,
    'concise' => $short,
    'humorous' => $short,
))) !== null, $failures);
$wrapped = reg_ai_parse_suggestions('A valasz: {"friendly":"' . $body . '","concise":"' . $body . '","humorous":"' . $body . '"} kesz');
check('korulirt json', $wrapped !== null && $wrapped['friendly'] === $body, $failures);
$fromParts = reg_ai_response_text(array(
    'candidates' => array(array('content' => array('parts' => array(
        array('text' => 'gondolat', 'thought' => true),
        array('text' => '{"friendly":"x"}'),
    )))),
));
check('gondolat resz kint', $fromParts === '{"friendly":"x"}', $failures);
check('modellnev', reg_ai_model_name_ok('gemini-3.1-flash-lite') && !reg_ai_model_name_ok('gemini/../x'), $failures);
check('idezojel nelkul', reg_ai_env_value('"gemini-2.5-flash-lite"') === 'gemini-2.5-flash-lite' && reg_ai_env_value('  gemini-2.5-flash-lite  ') === 'gemini-2.5-flash-lite', $failures);
$thrown = new RuntimeException('curl timeout');
$thrownLine = reg_ai_throwable_line('post', $thrown);
check('kivetel naplo', str_contains($thrownLine, 'post RuntimeException') && str_contains($thrownLine, 'curl timeout') && str_contains($thrownLine, '.php:'), $failures);

$payload = reg_ai_suggestion_payload($parsed);
check('harom cim', count($payload) === 3 && $payload[0]['title'] === 'Barátságos hangvétel', $failures);

if ($failures > 0) {
    fwrite(STDERR, $failures . " failed\n");
    exit(1);
}
echo "OK\n";
