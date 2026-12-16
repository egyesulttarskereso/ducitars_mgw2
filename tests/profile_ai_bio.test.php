<?php
/**
 * Profil AI-segítő DB és HTTP nélkül: tények, prompt, keret SQL, VIP jelző.
 * Futtatás: php tests/profile_ai_bio.test.php
 */

require_once __DIR__ . '/../lib/profile_ai_bio.php';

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

$myself = profile_ai_prepare(array(
    'vip' => true,
    'kind' => 'myself',
    'facts' => array(
        'Keresztnév' => 'Anna',
        'gender' => 'female',
        'age' => 34,
        'Szexualitás' => 'heteroszexuális',
        'lakóhely' => 'Szeged',
        'magasság' => '168 cm',
        'humor' => 'átlagos',
        'dohányzás' => '- nincs kitöltve -',
        'munka' => 'mindegy',
        'email' => 'anna@example.com',
        'telefon' => '36301234567',
        'about_me' => 'Már megírt bemutatkozás, ne használd.',
        'kedvenc szín' => 'kék',
        'nyelvek' => array('angol', 'német', ''),
        'favourites' => array(
            'book' => 'A Pál utcai fiúk',
            'place' => 'https://example.com/hely',
            'food' => '- nincs kitöltve -',
            'hobby' => 'sütés',
        ),
        'favourite_film' => 'Casablanca',
    ),
));
check('myself kész', isset($myself['facts']), $failures);
$facts = $myself['facts'] ?? array();
check('nev', ($facts['Keresztnév'] ?? '') === 'Anna', $failures);
check('nem', ($facts['Nem'] ?? '') === 'nő', $failures);
check('kor', ($facts['Kor'] ?? '') === '34 éves', $failures);
check('lakohly', ($facts['Lakóhely'] ?? '') === 'Szeged', $failures);
check('magassag marad', ($facts['Magasság'] ?? '') === '168 cm', $failures);
check('humor', ($facts['Humor'] ?? '') === 'átlagos', $failures);
check('nyelvek', ($facts['Nyelvek'] ?? '') === 'angol, német', $failures);
check('konyv', ($facts['Kedvenc könyv'] ?? '') === 'A Pál utcai fiúk', $failures);
check('film', ($facts['Kedvenc film'] ?? '') === 'Casablanca', $failures);
check('hobbi kedvenc', ($facts['Kedvenc hobbi'] ?? '') === 'sütés', $failures);
check('ures dohanyzas kint', !isset($facts['Dohányzás']), $failures);
check('mindegy munka kint', !isset($facts['Munka']), $failures);
check('ismeretlen kint', !in_array('kék', $facts, true), $failures);
check('email kint', !in_array('anna@example.com', $facts, true), $failures);
check('telefon kint', !in_array('36301234567', $facts, true), $failures);
check('leiras kint', !in_array('Már megírt bemutatkozás, ne használd.', $facts, true), $failures);
check('link kint', !isset($facts['Kedvenc hely']), $failures);

$prompt = profile_ai_prompt('myself', $facts);
check('myself prompt eleje', str_starts_with($prompt, 'Írj három magyar bemutatkozó szöveget egy társkereső profilra (komoly kapcsolat, felnőtt korosztály).'), $failures);
check('hianyra nem utal', str_contains($prompt, 'ne utalj arra, hogy hiányzik'), $failures);
check('promptbol kint az email', !str_contains($prompt, 'anna@example.com'), $failures);
check('promptbol kint a leiras', !str_contains($prompt, 'Már megírt bemutatkozás'), $failures);
check('promptbol kint a sentinel', !str_contains($prompt, 'nincs kitöltve'), $failures);
check('promptbol kint a link', !str_contains($prompt, 'example.com'), $failures);
check('teny a promptban', str_contains($prompt, 'Keresztnév: Anna'), $failures);
check('elso hivas nem kerul', !str_contains($prompt, 'előző, nem tetsző'), $failures);
$again = profile_ai_prompt('myself', $facts, array(
    'friendly' => 'Régi barátságos mondat, ezt ne másold.',
    'concise' => '   ',
));
check('elozo blokk', str_contains($again, 'előző, nem tetsző') && str_contains($again, 'friendly: Régi barátságos mondat, ezt ne másold.'), $failures);
check('ures stilus kint', preg_match('/^concise:/m', $again) !== 1, $failures);
check('elozo nem teny', !str_contains(substr($again, 0, (int) strpos($again, 'előző, nem tetsző')), 'Régi barátságos mondat'), $failures);
$withPrevious = profile_ai_prepare(array(
    'vip' => true,
    'kind' => 'myself',
    'facts' => array('name' => 'Anna'),
    'previous' => array('humorous' => 'Régi humoros mondat.'),
));
check('previous kulon', ($withPrevious['facts']['Keresztnév'] ?? '') === 'Anna' && ($withPrevious['previous']['humorous'] ?? '') === 'Régi humoros mondat.' && !isset($withPrevious['previous']['friendly']), $failures);
check('previous lista', (profile_ai_prepare(array('vip' => true, 'kind' => 'myself', 'facts' => array('name' => 'Anna'), 'previous' => array('egy')))['error'] ?? '') === 'Hibás kérés', $failures);
check('previous nem szoveg', (profile_ai_prepare(array('vip' => true, 'kind' => 'myself', 'facts' => array('name' => 'Anna'), 'previous' => array('friendly' => 12)))['error'] ?? '') === 'Hibás kérés', $failures);

$same = profile_ai_facts('myself', array('name' => 'Anna', 'Nem' => 'nő'));
check('angol es magyar kulcs', ($same['Keresztnév'] ?? '') === 'Anna' && ($same['Nem'] ?? '') === 'nő', $failures);

$empty = profile_ai_prepare(array('vip' => true, 'kind' => 'myself', 'facts' => array('email' => 'a@b.hu', 'about' => 'szöveg')));
check('ures myself', ($empty['error'] ?? '') === 'Nincs elég kitöltött adat', $failures);
check('rossz kind', (profile_ai_prepare(array('vip' => true, 'kind' => 'bio', 'facts' => array('name' => 'Anna')))['error'] ?? '') === 'Hibás kérés', $failures);
check('facts lista', (profile_ai_prepare(array('vip' => true, 'kind' => 'myself', 'facts' => array('Anna')))['error'] ?? '') === 'Hibás kérés', $failures);
check('hianyzo vip', (profile_ai_prepare(array('kind' => 'myself', 'facts' => array('name' => 'Anna')))['error'] ?? '') === 'Hibás kérés', $failures);
$notVip = profile_ai_prepare(array('vip' => false, 'kind' => 'myself', 'facts' => array('name' => 'Anna')));
check('app vip false', isset($notVip['vip']) && $notVip['vip'] === false && ($notVip['facts']['Keresztnév'] ?? '') === 'Anna', $failures);

$ideal = profile_ai_prepare(array(
    'vip' => true,
    'kind' => 'ideal',
    'facts' => array(
        'kiket keresek' => array('heteroszexuális nő'),
        'keresett életkor' => '18–99',
        'magasság' => '0',
        'testalkat' => array('sportos', 'átlagos'),
        'családi állapot' => 'mindegy',
        'email' => 'a@b.hu',
        'about' => 'már megírt ideál',
        'ismeretlen' => 'titok',
    ),
));
$idealFacts = $ideal['facts'] ?? array();
check('ideal blokkszam', count($idealFacts) === count(profile_ai_ideal_labels()) - 1, $failures);
check('lakohely nincs', !isset($idealFacts['Lakóhelye legyen']), $failures);
check('kiket keresek', ($idealFacts['Kiket keresek'] ?? '') === 'heteroszexuális nő', $failures);
check('kor mindegy', ($idealFacts['Keresett életkor'] ?? '') === 'mindegy', $failures);
check('magassag 0', ($idealFacts['Magasság'] ?? '') === 'mindegy', $failures);
check('testalkat', ($idealFacts['Testalkat'] ?? '') === 'sportos, átlagos', $failures);
check('csalad mindegy', ($idealFacts['Családi állapot'] ?? '') === 'mindegy', $failures);
check('hianyzo blokk mindegy', ($idealFacts['Horoszkóp'] ?? '') === 'mindegy', $failures);
check('ideal email kint', !str_contains(implode("\n", $idealFacts), 'a@b.hu'), $failures);
check('ideal leiras kint', !str_contains(implode("\n", $idealFacts), 'már megírt ideál'), $failures);

$idealPrompt = profile_ai_prompt('ideal', $idealFacts);
check('ideal prompt', str_contains($idealPrompt, 'Olyan társat keresek, aki') && str_contains($idealPrompt, 'kik lássanak engem'), $failures);
check('lathatosag teny', str_contains($idealPrompt, 'Kik láthatnak engem a keresőben: mindegy'), $failures);
check('ideal telefon nelkul', !str_contains($idealPrompt, 'a@b.hu'), $failures);

$allAny = profile_ai_prepare(array('vip' => true, 'kind' => 'ideal', 'facts' => array()));
check('ures ideal meg megvan', isset($allAny['facts']) && count($allAny['facts']) === count(profile_ai_ideal_labels()) - 1 && !isset($allAny['facts']['Lakóhelye legyen']), $failures);
$near = profile_ai_prepare(array('vip' => true, 'kind' => 'ideal', 'facts' => array('radius' => 'lakóhelyem 20 km-es körzetében')));
check('lakohely szoveg', ($near['facts']['Lakóhelye legyen'] ?? '') === 'lakóhelyem 20 km-es körzetében', $failures);
$anywhere = profile_ai_prepare(array('vip' => true, 'kind' => 'ideal', 'facts' => array('Lakóhelye legyen' => '-- bárhol --')));
check('lakohely barhol', ($anywhere['facts']['Lakóhelye legyen'] ?? '') === 'mindegy', $failures);

$jsonFacts = profile_ai_prepare(array('vip' => true, 'kind' => 'myself', 'facts' => '{"name":"Béla"}'));
check('facts json szoveg', ($jsonFacts['facts']['Keresztnév'] ?? '') === 'Béla', $failures);

$zone = new DateTimeZone('Europe/Budapest');
$midnight = profile_ai_day_bounds(new DateTimeImmutable('2026-11-02 00:00:00', $zone));
$evening = profile_ai_day_bounds(new DateTimeImmutable('2026-11-02 23:59:59', $zone));
$next = profile_ai_day_bounds(new DateTimeImmutable('2026-11-03 00:00:00', $zone));
check('nap eleje', $midnight['from'] === '2026-11-02 00:00:00' && $midnight['until'] === '2026-11-03 00:00:00', $failures);
check('nap vege ugyanaz', $evening === $midnight, $failures);
check('kovetkezo nap', $next['from'] === '2026-11-03 00:00:00' && $next['until'] === '2026-11-04 00:00:00', $failures);

check('hianyzo tabla', profile_ai_schema_errno(1146), $failures);
check('regi oszlop', profile_ai_schema_errno(1054) && !profile_ai_schema_errno(1064), $failures);
check('naplo oszlopok', profile_ai_columns_ok(array('id', 'user_id', 'kind', 'created_at', 'prompt', 'response')), $failures);
check('regi alak hianyos', !profile_ai_columns_ok(array('user_id', 'kind', 'used')), $failures);
$create = profile_ai_create_sql('ducitars_logs');
check('letrehozas', str_contains($create, 'ENGINE=MyISAM') && str_contains($create, 'prompt') && str_contains($create, 'response') && !str_contains($create, 'InnoDB'), $failures);

$read = profile_ai_quota_read_sql('ducitars_logs');
$insert = profile_ai_insert_sql('ducitars_logs');
check('olvasas sql', str_contains($read, 'COUNT(id) AS used') && str_contains($read, 'created_at >= ?') && str_contains($read, 'created_at < ?') && !str_contains($read, 'CREATE'), $failures);
check('iras sql', str_contains($insert, 'prompt, response') && !str_contains($insert, 'used') && !str_contains($insert, 'CREATE'), $failures);

$body = str_repeat('á', 120);
$parsed = array('friendly' => $body, 'concise' => $body . '!', 'humorous' => $body . '?');
$response = profile_ai_response($parsed);
check('valasz kulcsok', $response['friendly'] === $body && $response['concise'] === $body . '!' && $response['humorous'] === $body . '?', $failures);
$stored = profile_ai_stored_response($parsed);
check('naplozott szoveg', str_contains($stored, $body) && str_contains($stored, $body . '!') && str_contains($stored, $body . '?'), $failures);
$endpoint = file_get_contents(__DIR__ . '/../api/profile_ai_bio.php');
check('shard lib', is_string($endpoint) && str_contains($endpoint, 'lib/shard_tables.php'), $failures);
require_once __DIR__ . '/../lib/shard_tables.php';
check('logs db nev', shard_safe_db_name('ducitars_logs') === 'ducitars_logs', $failures);
check('kliens cimek', ($response['suggestions'][0]['title'] ?? '') === 'Barátságos hangvétel'
    && ($response['suggestions'][1]['title'] ?? '') === 'Tömör, lényegre törő'
    && ($response['suggestions'][2]['title'] ?? '') === 'Könnyed, humoros', $failures);

if ($failures > 0) {
    fwrite(STDERR, $failures . " failed\n");
    exit(1);
}
echo "OK\n";
