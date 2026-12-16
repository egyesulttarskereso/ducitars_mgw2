<?php
/**
 * A találatszám és a találati lista ugyanazt a szűrést használja.
 *
 * Futtatás: php tests/search_count.test.php
 */

if (getenv('DB_NAME') === false || getenv('DB_NAME') === '') {
    putenv('DB_NAME=ducitars');
}
if (getenv('DB_DISTANCES_DBNAME') === false || getenv('DB_DISTANCES_DBNAME') === '') {
    putenv('DB_DISTANCES_DBNAME=parom_distances');
}
if (getenv('DB_PHOTOS_DBNAME') === false || getenv('DB_PHOTOS_DBNAME') === '') {
    putenv('DB_PHOTOS_DBNAME=ducitars_photos');
}
if (getenv('DB_LOGS_DBNAME') === false || getenv('DB_LOGS_DBNAME') === '') {
    putenv('DB_LOGS_DBNAME=ducitars_logs');
}

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/search_results.php';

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

function match_from(string $sql): string
{
    $at = strpos($sql, 'FROM members m');
    if ($at === false) {
        return '';
    }
    $order = strpos($sql, "\n        ORDER BY", $at);
    $from = $order === false ? substr($sql, $at) : substr($sql, $at, $order - $at);
    return rtrim($from);
}

/**
 * @param array<string, mixed> $filter
 */
function same_filter(array $filter, int &$failures, string $label): void
{
    $page = search_results_query($filter, 1234567, array(), false, 42, 20, 20);
    $count = search_results_count_query($filter, 1234567, array(), false);
    check($label . ' sql', is_array($page) && is_array($count) && $page['sql'] !== '' && $count['sql'] !== '', $failures);
    if (!is_array($page) || !is_array($count)) {
        return;
    }
    check($label . ' from', match_from($page['sql']) === match_from($count['sql']) && str_starts_with(match_from($count['sql']), 'FROM members m'), $failures);
    check($label . ' szamolas', str_starts_with($count['sql'], 'SELECT COUNT(DISTINCT m.id) AS total '), $failures);
    check($label . ' nincs lap', !str_contains($count['sql'], 'ORDER BY') && !str_contains($count['sql'], 'LIMIT') && !str_contains($count['sql'], 'SQL_CALC_FOUND_ROWS') && !str_contains($count['sql'], 'RAND'), $failures);
    $rest = array_slice($page['params'], 6);
    if (($filter['sort'] ?? 'random') === 'random') {
        check($label . ' mag a vegen', array_pop($rest) === 42, $failures);
    }
    check($label . ' parameterek', $rest === $count['params'], $failures);
    check($label . ' tipusok', $count['types'] === '' || str_contains($page['types'], $count['types']), $failures);
}

$offer = search_results_preset(-2, array(
    'm_gender' => 'nő',
    'md_sexuality' => 'heteroszexuális',
    'md_min_age' => 30,
    'md_max_age' => 40,
    'md_s_min_height' => 160,
    'md_s_max_height' => 180,
    'md_s_min_weight' => 50,
    'md_s_max_weight' => 70,
    'md_residence2' => 80,
), 5);
check('preset megvan', $offer !== null, $failures);
if (is_array($offer)) {
    $offer['sort'] = 'random';
    same_filter($offer, $failures, 'preset -2');
    $offer['sort'] = 'name';
    same_filter($offer, $failures, 'preset nev');
}

$filtered = search_results_blank();
$filtered['age'] = array(25, 40);
$filtered['gender'] = 'nő';
$filtered['place'] = search_results_place(0, 5, 80, 20);
$filtered['flags']['seen'] = true;
$filtered['flags']['seen_me'] = true;
$filtered['flags']['favorite'] = true;
$filtered['flags']['online'] = true;
$filtered['sort'] = 'last_login';
same_filter($filtered, $failures, 'szurt');

$filtered['sort'] = 'random';
$guarded = search_results_guard($filtered, false, null);
check('nem vip kapu', isset($guarded['filter']), $failures);
if (isset($guarded['filter'])) {
    $dropped = search_results_count_query($guarded['filter'], 1234567, array(), false);
    check('nem vip eldobja a latott engemet', is_array($dropped) && !str_contains($dropped['sql'], 'event_log2'), $failures);
    $kept = search_results_count_query($filtered, 1234567, array(), false);
    check('vip jelzo a szuresben', is_array($kept) && str_contains($kept['sql'], 'event_log2'), $failures);
}

$lib = file_get_contents(__DIR__ . '/../lib/search_results.php');
check('a szures egy helyen', is_string($lib) && substr_count($lib, 'function search_results_match(') === 1 && substr_count($lib, 'search_results_match(') >= 3, $failures);
check('szamlalo slave', is_string($lib) && str_contains($lib, 'function search_results_count_select') && str_contains($lib, '$db = db(true);'), $failures);

$endpoint = file_get_contents(__DIR__ . '/../api/search_count.php');
check('szamlalo vegpont', is_string($endpoint) && str_contains($endpoint, "mgw2_api('search_count')") && str_contains($endpoint, 'require_user_auth') && str_contains($endpoint, 'search_results_count_for_member'), $failures);
check('a szamlalo nem ment', is_string($endpoint) && !str_contains($endpoint, 'search_results_replace_auto') && !str_contains($endpoint, 'search_results_write_'), $failures);

$contract = file_get_contents(__DIR__ . '/../.docs/openapi.yaml');
check('openapi szamlalo', is_string($contract) && str_contains($contract, "  /search_count:") && str_contains($contract, 'required: [success, total]'), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
