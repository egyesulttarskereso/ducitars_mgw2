<?php
/**
 * POST /reg_get_county
 *
 * A varázsló helylistája. Bejelentkezés nem kell. Az id JSON-ban vagy
 * űrlapmezőben jön, 0 vagy pozitív egész, vezető nulla nélkül, legfeljebb
 * 1000000. A nevek UTF-8-ban mennek ki; az adatbázisból from_db_charset.
 *
 * Location list for the wizard. No login. id arrives as JSON or a form
 * field: 0 or a positive integer, no leading zeros, at most 1000000.
 * Names are returned as UTF-8; database text goes through from_db_charset.
 *
 * Fejlécek / Headers: X-API-KEY
 * Body: { id }
 * 200: { success, items: [{ id, nev }] }
 *
 * id = 0: magyar vármegyék. A city.megye < 255 értékek a slave-ről jönnek,
 *         a megjelenő név a PHP-beli vármegye-térképből (nem az adatbázisból).
 *         Hungarian counties. megye ids below 255 come from the replica;
 *         the label comes from the PHP county map, not from the database.
 * id = 5000: európai országok (city id osztható 1000-rel és nagyobb 5000-nél),
 *         a lista végére téve { id: "5000", nev: "Egyéb európai ország" }.
 *         European countries, plus "Egyéb európai ország" appended.
 * egyéb / other: city sorok, ahol megye = id és a sor id-ja nem maga a kért id.
 *         Rendezés: nev COLLATE latin1_General_CS. Slave.
 *         city rows with megye = id, excluding the row whose id equals the request.
 *
 * A lekérdezések slave-re mennek (db(true)): lista, GROUP BY, több sor.
 * Queries use the replica (db(true)): listings, GROUP BY, many rows.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('reg_get_county');
require_once __DIR__ . '/../lib/reg_places.php';

try {
    require_api_key();

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    $id = reg_place_request_id();
    if ($id === null) {
        json_response(array('success' => false, 'error' => 'Hibás paraméter.'), 400);
    }

    if ($id === 0) {
        json_response(array('success' => true, 'items' => reg_get_county_hungary()));
    }
    if ($id === 5000) {
        json_response(array('success' => true, 'items' => reg_get_county_europe()));
    }

    $rows = reg_place_id_name_rows(
        'SELECT id, nev FROM city WHERE megye = ? AND id <> ? ORDER BY nev COLLATE latin1_General_CS',
        $id,
        true
    );
    json_response(array('success' => true, 'items' => $rows));
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('reg_get_county', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * Magyar vármegye-id-k a city táblából, nevek a PHP térképből.
 * Hungarian county ids from city; names from the PHP map.
 *
 * @return list<array{id: string, nev: string}>
 */
function reg_get_county_hungary(): array
{
    $stmt = db(true)->prepare('SELECT megye FROM city WHERE megye < 255 GROUP BY megye ORDER BY megye');
    if ($stmt === false) {
        reg_place_fail('county hungary prepare errno=' . db(true)->errno);
    }
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        reg_place_fail('county hungary execute errno=' . $errno);
    }
    $megye = 0;
    $stmt->bind_result($megye);
    $rows = array();
    while ($stmt->fetch()) {
        $name = reg_county_name((int) $megye);
        if ($name === null) {
            app_log('reg_get_county', 'unknown county id=' . $megye);
            continue;
        }
        $rows[] = array('id' => (string) $megye, 'nev' => $name);
    }
    $stmt->close();
    return $rows;
}

/**
 * Európai országok, plusz a rögzített „Egyéb európai ország” sor.
 * European countries, plus the fixed "Egyéb európai ország" row.
 *
 * @return list<array{id: string, nev: string}>
 */
function reg_get_county_europe(): array
{
    $rows = reg_place_id_name_rows(
        'SELECT id, nev FROM city WHERE id % 1000 = 0 AND id > 5000 ORDER BY nev',
        null,
        false
    );
    $rows[] = array('id' => '5000', 'nev' => 'Egyéb európai ország');
    return $rows;
}

/**
 * Két oszlopos city lista a slave-ről. $repeatId igaz, ha ugyanaz az id
 * kétszer kötődik (megye = ? AND id <> ?): a bind_param referencia, ezért
 * a második érték külön változó.
 * Two-column city list from the replica. $repeatId is true when the same id
 * is bound twice (megye = ? AND id <> ?): bind_param is by reference, so
 * the second value is a separate variable.
 *
 * @return list<array{id: string, nev: string}>
 */
function reg_place_id_name_rows(string $sql, ?int $id, bool $repeatId): array
{
    $stmt = db(true)->prepare($sql);
    if ($stmt === false) {
        reg_place_fail('prepare errno=' . db(true)->errno);
    }
    if ($id !== null) {
        if ($repeatId) {
            $idAgain = $id;
            $stmt->bind_param('ii', $id, $idAgain);
        } else {
            $stmt->bind_param('i', $id);
        }
    }
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        reg_place_fail('execute errno=' . $errno);
    }
    $rowId = 0;
    $name = '';
    $stmt->bind_result($rowId, $name);
    $rows = array();
    while ($stmt->fetch()) {
        $rows[] = array(
            'id' => (string) $rowId,
            'nev' => from_db_charset($name),
        );
    }
    $stmt->close();
    return $rows;
}

/**
 * Adatbázishiba: a részlet a naplóba megy, a kliens általános 500-at kap.
 * Database error: the detail is logged, the client gets a generic 500.
 */
function reg_place_fail(string $detail): void
{
    app_log('reg_get_county', $detail);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}
