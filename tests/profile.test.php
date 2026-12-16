<?php
/**
 * Profil adatlap, kacsintás, pár-kérdés és SMS tiszta döntései.
 * Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/profile.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('profile');
require_once __DIR__ . '/../lib/wink.php';
require_once __DIR__ . '/../lib/pair_quiz.php';
require_once __DIR__ . '/../lib/sms_send.php';
require_once __DIR__ . '/../lib/hibernated_alert.php';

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

check('vip mezok', profile_vip_only_fields() === array('reg_time', 'last_login', 'unread_messages'), $failures);
check('sms ar', SMS_PRICE === 50 || SMS_PRICE > 0, $failures);
check('ivr szam', IVR_NUMBER === '06-90-602-560', $failures);
check('ivr ar', IVR_PRICE === 305, $failures);
check('ivr ugyfelszolgalat', IVR_SUPPORT_NUMBER === '06-1-455-7284', $failures);
check('nem', profile_api_gender('férfi') === 'male' && profile_api_gender('nő') === 'female', $failures);
check('hobbi', profile_hobby_names('1,3') === array('autók', 'divat, szépségápolás'), $failures);
check('mertek', profile_measure('180 cm') === 180 && profile_measure('70 kg') === 70 && profile_measure('x') === 0, $failures);

$open = array(true, 'active', true, false, false, false, 'public', false, false, 5);
check('nyilt adatlap', profile_block(...$open) === null, $failures);
check('hibernalt', profile_block(true, 'hibernated', true, false, false, false, 'public', false, false, 5) === 'hibernated', $failures);
check('torolt', profile_block(true, 'deleted', false, false, false, false, 'public', false, false, 5) === 'not_found', $failures);
check('tiltott rendszer is', profile_block(true, 'active', true, true, false, false, 'public', false, false, 100000) === 'banned', $failures);
check('sajat diploma', profile_block(true, 'active', true, false, true, false, 'contacted', false, true, 5) === null, $failures);
check('diploma kapu', profile_block(true, 'active', true, false, true, false, 'public', false, false, 5) === 'diploma_only', $failures);
check('rendszer atlep', profile_block(true, 'active', true, false, true, false, 'contacted', false, false, 100001) === null, $failures);
check('contacted', profile_block(true, 'active', true, false, false, false, 'contacted', false, false, 5) === 'contacted_only', $failures);
check('contacted esemeny', profile_block(true, 'active', true, false, false, false, 'contacted', true, false, 5) === null, $failures);
check('nezzuk', profile_should_record(5, 9, null) === true, $failures);
check('sajat nezet', profile_should_record(5, 5, null) === false, $failures);
check('kivetel', profile_should_record(1000000, 9, null) === false && profile_should_record(100000, 9, null) === false && profile_should_record(100001, 9, null) === false, $failures);
check('volt kivetel', profile_should_record(100870, 9, null) === true && profile_should_record(100498, 9, null) === true, $failures);
check('budapest', profile_county_name(5, 12) === null, $failures);
check('varmegye', profile_county_name(2, 20) === 'Baranya megye', $failures);
check('egyeb', profile_county_name(255, 10) === 'Egyéb' && profile_distance_allowed('Egyéb', 10, 20) === false, $failures);
check('tavolsag', profile_distance_allowed(null, 0, 20) === true && profile_viewer_residence(0) === 501, $failures);

function match_body(array $over = array()): array
{
    return array_merge(array(
        'gender' => 'férfi',
        'sexuality' => 'heteroszexuális',
        'age' => 30,
        'height' => 180,
        'weight' => 80,
        'build' => '',
        'children' => '1 gyermek',
        'hair_color' => 'barna',
        'hair_style' => 'rövid',
        'eye_color' => 'zöld',
        'school' => 'egyetem',
        'smoking' => 'nem dohányzom',
        'drinking' => '',
        'marital_status' => '',
    ), $over);
}

function match_ideal(array $over = array()): array
{
    return array_merge(array(
        'min_age' => 0,
        'max_age' => 0,
        'min_height' => 0,
        'max_height' => 0,
        'min_weight' => 0,
        'max_weight' => 0,
        'radius' => 0,
        'children' => '',
        'school' => '',
        'smoking' => '',
        'drinking' => '',
        'marital_status' => '',
        'build' => '',
        'hair_color' => '',
        'hair_style' => '',
        'eye_color' => '',
    ), $over);
}

function match_pair(array $viewerOver, array $viewerIdeal, array $partnerOver, array $partnerIdeal, ?int $km): array
{
    return profile_match_directions(
        match_body($viewerOver),
        match_ideal($viewerIdeal),
        match_body($partnerOver),
        match_ideal($partnerIdeal),
        $km
    );
}

check('km 0', profile_match_distance_milli(0) === 1000, $failures);
check('km 10', profile_match_distance_milli(10) === 1000, $failures);
check('km 25', profile_match_distance_milli(25) === 850, $failures);
check('km 80', profile_match_distance_milli(80) === 200, $failures);
check('km 200 pont', profile_match_distance_milli(200) === 0, $failures);
check('azonos varos', profile_match_km(null, 12, 12, null) === 0, $failures);
check('ismeretlen km', profile_match_km(null, 12, 40, null) === null, $failures);
check('egyeb nem kapu', profile_match_km(null, 12, 40, 'Egyéb') === null, $failures);

$filled = array('children' => '1 gyermek', 'school' => 'egyetem');
$close = match_pair(array(), $filled, array('gender' => 'nő'), $filled, 5);
check('ket irany jol', $close['you_match_them'] === 'high' && $close['they_match_you'] === 'high', $failures, $close['you_match_them'] . '/' . $close['they_match_you']);
$emptyIdeal = match_pair(array(), array(), array('gender' => 'nő'), array(), 5);
check('ures ideal', $emptyIdeal['you_match_them'] === 'insufficient' && $emptyIdeal['they_match_you'] === 'insufficient', $failures);
$oneWay = match_pair(array(), array(), array('gender' => 'nő'), $filled, null);
check('csak az o keresese', $oneWay['you_match_them'] === 'high' && $oneWay['they_match_you'] === 'insufficient', $failures, $oneWay['you_match_them'] . '/' . $oneWay['they_match_you']);
$sameGender = match_pair(array(), $filled, array(), $filled, 5);
check('hetero azonos nem', $sameGender['you_match_them'] === 'incompatible' && $sameGender['they_match_you'] === 'incompatible', $failures);
$biSame = match_pair(array('sexuality' => 'biszexuális'), $filled, array('sexuality' => 'biszexuális'), $filled, 5);
check('bi azonos nem', $biSame['you_match_them'] === 'incompatible', $failures);
$biOpposite = match_pair(array('sexuality' => 'biszexuális'), $filled, array('gender' => 'nő', 'sexuality' => 'biszexuális'), $filled, 5);
check('bi ellentetes', $biOpposite['you_match_them'] === 'high', $failures, $biOpposite['you_match_them']);
$homoSame = match_pair(array('gender' => 'nő', 'sexuality' => 'homoszexuális'), $filled, array('gender' => 'nő', 'sexuality' => 'homoszexuális'), $filled, 5);
check('homo azonos', $homoSame['you_match_them'] === 'high', $failures, $homoSame['you_match_them']);
$homoOpposite = match_pair(array('sexuality' => 'homoszexuális'), $filled, array('gender' => 'nő', 'sexuality' => 'homoszexuális'), $filled, 5);
check('homo ellentetes', $homoOpposite['you_match_them'] === 'incompatible', $failures);
$far = match_pair(array(), $filled, array('gender' => 'nő'), $filled, 200);
check('200 km', $far['you_match_them'] === 'incompatible' && $far['they_match_you'] === 'incompatible', $failures);
$unknownFar = match_pair(array(), $filled, array('gender' => 'nő'), $filled, null);
check('ismeretlen tav nem kapu', $unknownFar['you_match_them'] === 'high', $failures, $unknownFar['you_match_them']);

$colors = array('hair_color' => 'barna', 'hair_style' => 'rövid', 'eye_color' => 'zöld');
$childMiss = profile_match_grade(match_body(array('children' => 'nem szeretnék')), match_ideal(array('children' => '1 gyermek') + $colors), null);
check('szin egy szempont', $childMiss === 'low', $failures, $childMiss);
$childHit = profile_match_grade(match_body(), match_ideal(array('children' => '1 gyermek', 'hair_color' => 'szőke')), null);
check('gyerek nyomas', $childHit === 'high', $failures, $childHit);
$anyAge = profile_match_grade(match_body(), match_ideal(array('min_age' => 18, 'max_age' => 99, 'children' => '1 gyermek')), null);
check('18-99 kimarad', $anyAge === 'insufficient', $failures, $anyAge);
$zeroHeight = profile_match_grade(match_body(), match_ideal(array('min_height' => 0, 'max_height' => 0, 'children' => '1 gyermek')), null);
check('0-0 magas kimarad', $zeroHeight === 'insufficient', $failures, $zeroHeight);
$missingHair = profile_match_grade(match_body(array('hair_color' => '')), match_ideal(array('hair_color' => 'szőke', 'children' => '1 gyermek')), null);
check('hianyzo haj nem bukas', $missingHair === 'insufficient', $failures, $missingHair);
$emptySentinel = profile_match_grade(match_body(), match_ideal(array('hair_color' => '- nincs kitöltve -', 'children' => '1 gyermek', 'school' => 'egyetem')), null);
check('ures haj mindegy', $emptySentinel === 'high', $failures, $emptySentinel);
$smokeIgnored = profile_match_grade(match_body(array('smoking' => 'dohányzom')), match_ideal($filled), null);
check('kitoltetlen dohany mindegy', $smokeIgnored === 'high', $failures, $smokeIgnored);
$half = profile_match_grade(match_body(), match_ideal(array('school' => 'egyetem', 'smoking' => 'dohányzom')), null);
check('fele kozepes', $half === 'mid', $failures, $half);
$near = profile_match_grade(match_body(), match_ideal(array('min_height' => 160, 'max_height' => 190, 'smoking' => 'nem dohányzom')), 10);
$break = profile_match_grade(match_body(), match_ideal(array('min_height' => 160, 'max_height' => 190, 'smoking' => 'nem dohányzom')), 80);
check('kozeli magas', $near === 'high', $failures, $near);
check('80 km lehúz', $break === 'mid', $failures, $break);
$measures = array('min_height' => 160, 'max_height' => 190, 'smoking' => 'nem dohányzom');
$bothBreak = match_pair(array(), $measures, array('gender' => 'nő'), $measures, 80);
check('80 mindket irany', $bothBreak['you_match_them'] === 'mid' && $bothBreak['they_match_you'] === 'mid', $failures, $bothBreak['you_match_them'] . '/' . $bothBreak['they_match_you']);
$strongFar = profile_match_grade(match_body(), match_ideal($filled), 80);
check('eros par 80-nal meg magas', $strongFar === 'high', $failures, $strongFar);
$inside = profile_match_grade(match_body(), match_ideal($filled + array('radius' => 40)), 30);
$outside = profile_match_grade(match_body(), match_ideal($filled + array('radius' => 40)), 60);
check('koron belul', $inside === 'high', $failures, $inside);
check('koron kivul nem incompatible', $outside === 'mid', $failures, $outside);

$session = array(
    'm_gender' => 'férfi',
    'md_sexuality' => 'heteroszexuális',
    'md_age' => 30,
    'md_children' => '1 gyermek',
    'md_school' => 'egyetem',
    'md_min_age' => 25,
    'md_max_age' => 35,
    'md_s_children' => '1 gyermek',
    'md_s_school' => 'egyetem',
);
$profileRow = array(
    'gender' => 'nő',
    'sexuality' => 'heteroszexuális',
    'age' => 28,
    'children' => '1 gyermek',
    'school' => 'egyetem',
    's_min_age' => 25,
    's_max_age' => 40,
    's_children' => '1 gyermek',
    's_school' => 'egyetem',
);
$wired = profile_match_pair($profileRow, $session, 8);
check('session par', $wired['you_match_them'] === 'high' && $wired['they_match_you'] === 'high', $failures, $wired['you_match_them'] . '/' . $wired['they_match_you']);
$quote = 'a &#x0000201EMit csinaljunk ma?&#x0000201D kerdes';
check('profil idézőjel', profile_utf($quote) === 'a „Mit csinaljunk ma?” kerdes', $failures, profile_utf($quote));
check('profil gondolatjel', profile_utf('egy &#x00002014nap') === 'egy —nap', $failures, profile_utf('egy &#x00002014nap'));
check('profil emoji', profile_utf('&#x1F600') === '😀', $failures, profile_utf('&#x1F600'));
check('rovid bemutatkozas', str_contains(profile_about_text('Szia', 'Anna', 30, 'nő', 'Pécs', false), 'rendszerüzenet'), $failures);
$long = str_repeat('a', 100);
check('hosszu bemutatkozas', profile_about_text($long, 'Anna', 30, 'nő', 'Pécs', false) === $long, $failures);
check('moderalt', profile_about_text($long, 'Anna', 30, 'nő', 'Pécs', true) === '--- moderálás alatt ---', $failures);
check('sajat lathato', profile_text_hidden(true, true) === false && profile_text_hidden(true, false) === true && profile_text_hidden(false, true) === false, $failures);

check('szemelyiseg', personality_score('ESTP', 'ISFJ', true) === 3, $failures);
check('hianyzo par', personality_score('ESTP', 'ENFP', true) === 1, $failures);
check('azonos nem pont', personality_score('ESTP', 'ISFJ', false) === null, $failures);
check('nincs teszt', personality_score('ESTP', null, true) === null, $failures);

check('kacsintas keret', wink_can_send('0000-00-00 00:00:00', 0, '2026-10-12 12:00:00', false, 'A') === false, $failures);
check('maradekkal mehet', wink_can_send('0000-00-00 00:00:00', 3, '2026-10-12 12:00:00', false, 'A') === true, $failures);
check('lejart ures', wink_can_send('2020-01-01 00:00:00', 0, '2026-10-12 12:00:00', false, 'B') === false, $failures);
check('vip plus kinyit', wink_can_send('2020-01-01 00:00:00', 0, '2026-10-12 12:00:00', true, 'A') === true, $failures);
check('cd nem nyilik', wink_can_send('2020-01-01 00:00:00', 0, '2026-10-12 12:00:00', true, 'D') === false, $failures);
check('elofizeto', wink_can_send('2027-01-01 00:00:00', 0, '2026-10-12 12:00:00', false, 'A') === true, $failures);
check('csokken', wink_decrements('2020-01-01 00:00:00', '2026-10-12 12:00:00', false, 2) === true, $failures);
check('elofizeto nem csokken', wink_decrements('2027-01-01 00:00:00', '2026-10-12 12:00:00', false, 2) === false, $failures);
$seenVip = profile_seen_push_copy(true, 'Anna', 100501);
$seenAnon = profile_seen_push_copy(false, 'Anna', 100501);
$seenBlank = profile_seen_push_copy(true, '  ', 100501);
check('megnez vip', $seenVip[0] === 'Anna' && $seenVip[1] === 'Megnézte az adatlapodat.' && $seenVip[2] === '/adatlap/100501/', $failures);
check('megnez szabad', $seenAnon[0] === 'Megnéztek' && $seenAnon[1] === 'Valaki megnézett téged.' && $seenAnon[2] === '/elofizetesem', $failures);
check('megnez ures nev', $seenBlank[0] === 'Valaki' && $seenBlank[1] === 'Megnézte az adatlapodat.' && $seenBlank[2] === '/adatlap/100501/', $failures);
check('targy', wink_subject(3) === '###wink3###', $failures);
check('csok push', wink_push_body(1) === 'Csókot küldött neked.', $failures);
check('virag push', wink_push_body(2) === 'Virágot küldött neked.', $failures);
check('kacsintas push', wink_push_body(3) === 'Kacsintást küldött neked.', $failures);
check('ital push', wink_push_body(4) === 'Italt küldött neked.', $failures);
check('tojas push', wink_push_body(5) === 'Húsvéti tojást küldött neked.', $failures);
check('koszontes push', wink_push_body(6) === 'Húsvéti köszöntést küldött neked.', $failures);
check('oleles push', wink_push_body(7) === 'Ölelést küldött neked.', $failures);
check('ismeretlen flort', wink_push_body(0) === 'Üzenetet küldött neked.', $failures);
check('instant tipus', wink_push_type(1) === 1 && wink_push_type('7') === 7, $failures);
check('instant tipus rossz', wink_push_type(0) === null && wink_push_type('8') === null && wink_push_type('01') === null, $failures);
$wink = wink_parse(array('member_id' => '12', 'type' => '7'));
check('wink parse', isset($wink['type']) && $wink['type'] === 7, $failures);
check('wink tipus', isset(wink_parse(array('member_id' => 12, 'type' => 8))['error']), $failures);

$now = '2026-10-12 12:00:00';
$fresh = pair_quiz_gate(5, 9, 'active', true, 'active', '0000-00-00 00:00:00', 5, $now, true, 'C', 'yes');
check('tul friss', !$fresh['ok'] && $fresh['error'] === 'account_too_fresh', $failures);
$system = pair_quiz_gate(5, 100000, 'active', true, 'active', '0000-00-00 00:00:00', 5, $now, true, 'C', 'yes');
check('rendszernek mehet', $system['ok'] === true && $system['decrement'] === false, $failures);
$cd = pair_quiz_gate(5, 9, 'active', true, 'active', '2020-01-01 00:00:00', 8, $now, false, 'D', 'yes');
check('cd keret', !$cd['ok'] && $cd['error'] === 'quota_empty', $failures);
$cdVip = pair_quiz_gate(5, 9, 'active', true, 'hibernated', '2020-01-01 00:00:00', 8, $now, true, 'D', 'no');
check('cd vip plus', $cdVip['ok'] === true, $failures);
$photo = pair_quiz_gate(5, 9, 'active', true, 'active', '2020-01-01 00:00:00', 8, $now, false, 'A', 'no');
check('foto kell', !$photo['ok'] && $photo['error'] === 'photo_required', $failures);
$send = pair_quiz_gate(5, 9, 'active', true, 'active', '2020-01-01 00:00:00', 8, $now, false, 'A', 'yes');
check('csokken a keret', $send['ok'] === true && $send['decrement'] === true, $failures);
check('allapot', pair_quiz_state(false, false) === 'form' && pair_quiz_state(true, false) === 'waiting' && pair_quiz_state(true, true) === 'complete', $failures);
$weekday = pair_quiz_rate_limits('2026-10-12 12:00:00');
$weekend = pair_quiz_rate_limits('2026-10-10 12:00:00');
check('hetkoznap limit', $weekday[0]['max'] === 160 && $weekday[1]['max'] === 10 && $weekday[2]['max'] === 2, $failures);
check('hetvege limit', $weekend[0]['max'] === 200 && $weekend[1]['max'] === 30 && $weekend[1]['interval'] === '30 MINUTE', $failures);
check('limit hatar', pair_quiz_over_limit(160, 160) === false && pair_quiz_over_limit(161, 160) === true, $failures);
$mine = array(
    array('question_id' => 1, 'choice' => 2),
    array('question_id' => 2, 'choice' => 1),
);
$theirs = array(
    array('question_id' => 1, 'choice' => 2),
    array('question_id' => 2, 'choice' => 4),
);
check('egyezes', pair_quiz_match_count($mine, $theirs) === 1, $failures);
$questions = array(array('id' => 1, 'text' => 'Kérdés', 'choices' => array('a', 'b', 'c', 'd')));
$form = pair_quiz_form_payload($questions);
check('urlap nem arul', $form['state'] === 'form' && !isset($form['answers']), $failures);
$done = pair_quiz_complete_payload($questions, array(array('question_id' => 1, 'choice' => 2)), array(array('question_id' => 1, 'choice' => 2)));
check('kesz egyezes', $done['matches'] === 1 && $done['answers'][0]['match'] === true, $failures);
check('ot valasz', !isset(pair_quiz_parse_submit(array('member_id' => 9, 'answers' => array(array('question_id' => 1, 'choice' => 1))))['answers']), $failures);
$five = array();
for ($i = 1; $i <= 5; $i++) {
    $five[] = array('question_id' => $i, 'choice' => 1);
}
$parsedQuiz = pair_quiz_parse_submit(array('member_id' => '9', 'answers' => json_encode($five)));
check('json valasz', isset($parsedQuiz['answers']) && count($parsedQuiz['answers']) === 5, $failures);
check('targy hossz', profile_len(PAIR_QUIZ_SUBJECT) <= 50, $failures, (string) profile_len(PAIR_QUIZ_SUBJECT));

check('sms ekezet', sms_send_text('Árvíztűrő') === 'arvizturo', $failures);
check('sms 140', sms_send_text(str_repeat('a', 140)) !== null && sms_send_text(str_repeat('a', 141)) === null, $failures);
check('sms ures', sms_send_text('   ') === null, $failures);
check('egyenleg', sms_send_can_pay(50, 50) === true && sms_send_can_pay(49, 50) === false && sms_send_can_pay(50, 0) === false, $failures);
check('hibernalt parse', isset(hibernated_alert_parse(array())['error']) && hibernated_alert_parse(array('member_id' => 9))['member_id'] === 9, $failures);
$mailNone = profile_mail_directions(false, false);
$mailOut = profile_mail_directions(true, false);
$mailIn = profile_mail_directions(false, true);
$mailBoth = profile_mail_directions(true, true);
check('level nincs', $mailNone === array('wrote' => false, 'wrote_me' => false, 'corresponded' => false), $failures);
check('level irtam', $mailOut['wrote'] === true && $mailOut['wrote_me'] === false && $mailOut['corresponded'] === true, $failures);
check('level irt', $mailIn['wrote'] === false && $mailIn['wrote_me'] === true && $mailIn['corresponded'] === true, $failures);
check('level mindketto', $mailBoth['wrote'] === true && $mailBoth['wrote_me'] === true && $mailBoth['corresponded'] === true, $failures);
check('level sql', profile_event_sql('levelet_ir') === 'SELECT COUNT(id) AS c FROM event_log WHERE who = ? AND whom = ? AND what = \'levelet_ir\'', $failures);

if ($failures > 0) {
    echo $failures . " failed\n";
    exit(1);
}
echo "ok\n";
