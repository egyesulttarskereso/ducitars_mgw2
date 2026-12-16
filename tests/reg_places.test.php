<?php
/**
 * Helylista DB nélkül: vármegyenevek, budapesti kerületek, id ellenőrzés.
 * Futtatás: php tests/reg_places.test.php
 */

require_once __DIR__ . '/../lib/reg_places.php';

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

$counties = reg_hungarian_counties();
check('husz varmegye', count($counties) === 20, $failures);
check('budapest', reg_hungarian_county_name(5) === 'Budapest', $failures);
check('csongrad', reg_hungarian_county_name(6) === 'Csongrád-Csanád', $failures);
check('ismeretlen megye', reg_hungarian_county_name(21) === null, $failures);
check('egyeb', reg_county_name(255) === 'Egyéb', $failures);
check('nemetorszag', reg_county_name(6000) === 'Németország', $failures);
check('rag budapest', reg_county_from(5) === 'Budapestről', $failures);
check('rag zala', reg_county_from(20) === 'Zala megyéből', $failures);
check('rovid baz', reg_county_short(4) === 'B-A-Z. megye', $failures);
$seat = reg_county_seat(1);
check('szekhely kecskemet', $seat !== null && $seat['id'] === 1525 && $seat['name_from'] === 'Kecskeméttől', $failures);
check('szekhely egyeb nincs', reg_county_seat(5000) === null, $failures);

$districts = reg_budapest_districts();
check('23 kerulet', count($districts) === 23, $failures);
check('elso kerulet', $districts[0]['id'] === '-1' && $districts[0]['nev'] === 'I. kerület', $failures);
check('utolso kerulet', $districts[22]['id'] === '-23' && $districts[22]['nev'] === 'XXIII. kerület', $failures);

$_POST = array('id' => '0');
check('id nulla', reg_place_request_id() === 0, $failures);
$_POST = array('id' => '5000');
check('id 5000', reg_place_request_id() === 5000, $failures);
$_POST = array('id' => '-1');
check('negativ id', reg_place_request_id() === null, $failures);
$_POST = array('id' => '05');
check('vezeto nulla', reg_place_request_id() === null, $failures);
$_POST = array('id' => 'abc');
check('szoveges id', reg_place_request_id() === null, $failures);
$_POST = array();
check('hianyzo id', reg_place_request_id() === null, $failures);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
