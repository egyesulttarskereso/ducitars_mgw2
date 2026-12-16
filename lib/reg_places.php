<?php
/**
 * Regisztrációs helylista: vármegyék, országok, ragozott és rövid nevek,
 * megyeszékhelyek, budapesti kerületek.
 * A nevek a legacy $megyek / $megyek_raggal / $megyek_rov / $megyeszekhely tömbök.
 */

require_once __DIR__ . '/reg_profile.php';

/**
 * Legacy $megyek. Az 1–20 a magyar vármegye, a többi ország vagy „Egyéb”.
 *
 * @return array<int, string>
 */
function reg_counties(): array
{
    return array(
        1 => 'Bács-Kiskun',
        2 => 'Baranya',
        3 => 'Békés',
        4 => 'Borsod-Abaúj-Zemplén',
        5 => 'Budapest',
        6 => 'Csongrád-Csanád',
        7 => 'Fejér',
        8 => 'Győr-Moson-Sopron',
        9 => 'Hajdú-Bihar',
        10 => 'Heves',
        11 => 'Jász-Nagykun-Szolnok',
        12 => 'Komárom-Esztergom',
        13 => 'Nógrád',
        14 => 'Pest',
        15 => 'Somogy',
        16 => 'Szabolcs-Szatmár-Bereg',
        17 => 'Tolna',
        18 => 'Vas',
        19 => 'Veszprém',
        20 => 'Zala',
        255 => 'Egyéb',
        5000 => 'Egyéb',
        6000 => 'Németország',
        7000 => 'Egyesült Királyság',
        8000 => 'Írország',
        9000 => 'Ausztria',
        10000 => 'Szlovákia',
        11000 => 'Románia',
        12000 => 'Szerbia',
        13000 => 'Hollandia',
        14000 => 'Olaszország',
        15000 => 'Spanyolország',
        16000 => 'Norvégia',
        17000 => 'Svédország',
        18000 => 'Finnország',
        19000 => 'Svájc',
        20000 => 'Dánia',
        21000 => 'Franciaország',
        22000 => 'Portugália',
        23000 => 'Belgium',
    );
}

/**
 * Legacy $megyek_raggal.
 *
 * @return array<int, string>
 */
function reg_counties_from(): array
{
    return array(
        1 => 'Bács-Kiskun megyéből',
        2 => 'Baranya megyéből',
        3 => 'Békés megyéből',
        4 => 'Borsod-Abaúj-Zemplén megyéből',
        5 => 'Budapestről',
        6 => 'Csongrád-Csanád megyéből',
        7 => 'Fejér megyéből',
        8 => 'Győr-Moson-Sopron megyéből',
        9 => 'Hajdú-Bihar megyéből',
        10 => 'Heves megyéből',
        11 => 'Jász-Nagykun-Szolnok megyéből',
        12 => 'Komárom-Esztergom megyéből',
        13 => 'Nógrád megyéből',
        14 => 'Pest megyéből',
        15 => 'Somogy megyéből',
        16 => 'Szabolcs-Szatmár-Bereg megyéből',
        17 => 'Tolna megyéből',
        18 => 'Vas megyéből',
        19 => 'Veszprém megyéből',
        20 => 'Zala megyéből',
        255 => 'Egyéb lakóhelyről',
        5000 => 'Egyéb lakóhelyről',
        6000 => 'Németországból',
        7000 => 'Egyesült Királyságból',
        8000 => 'Írországból',
        9000 => 'Ausztriából',
        10000 => 'Szlovákiából',
        11000 => 'Romániából',
        12000 => 'Szerbiából',
        13000 => 'Hollandiából',
        14000 => 'Olaszországból',
        15000 => 'Spanyolországból',
        16000 => 'Norvégiából',
        17000 => 'Svédországból',
        18000 => 'Finnországból',
        19000 => 'Svájcból',
        20000 => 'Dániából',
        21000 => 'Franciaországból',
        22000 => 'Portugáliából',
        23000 => 'Belgiumból',
    );
}

/**
 * Legacy $megyek_rov.
 *
 * @return array<int, string>
 */
function reg_counties_short(): array
{
    return array(
        1 => 'Bács-Kiskun megye',
        2 => 'Baranya megye',
        3 => 'Békés megye',
        4 => 'B-A-Z. megye',
        5 => 'Budapest',
        6 => 'Csongrád-Cs. megye',
        7 => 'Fejér megye',
        8 => 'Gy-M-S. megye',
        9 => 'Hajdú-Bihar',
        10 => 'Heves megye',
        11 => 'Jász-N-Sz. megye',
        12 => 'Komárom-E. megye',
        13 => 'Nógrád megye',
        14 => 'Pest megye',
        15 => 'Somogy megye',
        16 => 'Sz-Sz-B. megye',
        17 => 'Tolna megye',
        18 => 'Vas megye',
        19 => 'Veszprém megye',
        20 => 'Zala megye',
        255 => 'Egyéb',
        5000 => 'Egyéb',
        6000 => 'Németország',
        7000 => 'Egyesült Királyság',
        8000 => 'Írország',
        9000 => 'Ausztria',
        10000 => 'Szlovákia',
        11000 => 'Románia',
        12000 => 'Szerbia',
        13000 => 'Hollandia',
        14000 => 'Olaszország',
        15000 => 'Spanyolország',
        16000 => 'Norvégia',
        17000 => 'Svédország',
        18000 => 'Finnország',
        19000 => 'Svájc',
        20000 => 'Dánia',
        21000 => 'Franciaország',
        22000 => 'Portugália',
        23000 => 'Belgium',
    );
}

/**
 * Legacy $megyeszekhely. A 5000-es „Egyéb” nincs a tömbben.
 *
 * @return array<int, array{id: int, name_from: string}>
 */
function reg_county_seats(): array
{
    $from = array(
        1 => 'Kecskeméttől',
        2 => 'Pécstől',
        3 => 'Békéscsabától',
        4 => 'Miskolctól',
        5 => 'Budapesttől',
        6 => 'Szegedtől',
        7 => 'Székesfehérvártól',
        8 => 'Győrtől',
        9 => 'Debrecentől',
        10 => 'Egertől',
        11 => 'Szolnoktól',
        12 => 'Tatabányától',
        13 => 'Salgótarjántól',
        14 => 'Budapesttől',
        15 => 'Kaposvártól',
        16 => 'Nyíregyházától',
        17 => 'Szekszárdtól',
        18 => 'Szombathelytől',
        19 => 'Veszprémtől',
        20 => 'Zalaegerszegtől',
    );
    $ids = array(
        1 => 1525,
        2 => 2624,
        3 => 330,
        4 => 2155,
        5 => 501,
        6 => 3137,
        7 => 3146,
        8 => 1141,
        9 => 693,
        10 => 814,
        11 => 3244,
        12 => 3346,
        13 => 2900,
        14 => 501,
        15 => 1479,
        16 => 2426,
        17 => 3148,
        18 => 3245,
        19 => 3711,
        20 => 3774,
    );
    $seats = array();
    foreach ($ids as $countyId => $cityId) {
        $seats[$countyId] = array('id' => $cityId, 'name_from' => $from[$countyId]);
    }
    foreach (array(255, 6000, 7000, 8000, 9000, 10000, 11000, 12000, 13000, 14000, 15000, 16000, 17000, 18000, 19000, 20000, 21000, 22000, 23000) as $countyId) {
        $seats[$countyId] = array('id' => 501, 'name_from' => 'Budapesttől');
    }
    return $seats;
}

/** A regisztrációs vármegye-lista: csak az 1–20. */
function reg_hungarian_counties(): array
{
    $counties = reg_counties();
    $hungarian = array();
    for ($id = 1; $id <= 20; $id++) {
        $hungarian[$id] = $counties[$id];
    }
    return $hungarian;
}

function reg_county_name(int $id): ?string
{
    $counties = reg_counties();
    return $counties[$id] ?? null;
}

function reg_hungarian_county_name(int $id): ?string
{
    return reg_county_name($id);
}

function reg_county_from(int $id): ?string
{
    $counties = reg_counties_from();
    return $counties[$id] ?? null;
}

function reg_county_short(int $id): ?string
{
    $counties = reg_counties_short();
    return $counties[$id] ?? null;
}

/**
 * @return array{id: int, name_from: string}|null
 */
function reg_county_seat(int $id): ?array
{
    $seats = reg_county_seats();
    return $seats[$id] ?? null;
}

/**
 * Budapest: a city tábla helyett I–XXIII. kerület, negatív id-vel.
 *
 * @return list<array{id: string, nev: string}>
 */
function reg_budapest_districts(): array
{
    $rows = array();
    for ($i = 1; $i <= 23; $i++) {
        $rows[] = array(
            'id' => '-' . $i,
            'nev' => reg_integer_to_roman($i) . '. kerület',
        );
    }
    return $rows;
}

/**
 * JSON vagy űrlap id. Nem negatív egész, legfeljebb 1000000, vezető nulla nélkül.
 * Hibás vagy hiányzó érték: null.
 */
function reg_place_request_id(): ?int
{
    $raw = file_get_contents('php://input');
    $json = is_string($raw) ? json_decode($raw, true) : null;
    $value = null;
    if (is_array($json) && array_key_exists('id', $json)) {
        $value = $json['id'];
    } elseif (isset($_POST['id'])) {
        $value = $_POST['id'];
    }
    if (is_int($value)) {
        $id = $value;
    } elseif (is_string($value) && preg_match('/^(0|[1-9][0-9]*)$/', $value) === 1) {
        $id = (int) $value;
    } else {
        return null;
    }
    if ($id < 0 || $id > 1000000) {
        return null;
    }
    return $id;
}
