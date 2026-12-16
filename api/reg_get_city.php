<?php
/**
 * POST /reg_get_city
 *
 * Települések vagy budapesti kerületek egy vármegye vagy ország id-jához.
 * Bejelentkezés nem kell. Az id ugyanaz a szabály, mint a /reg_get_county-nál.
 * A nevek UTF-8-ban mennek ki.
 *
 * Towns or Budapest districts for a county or country id. No login.
 * id uses the same rules as /reg_get_county. Names are returned as UTF-8.
 *
 * Fejlécek / Headers: X-API-KEY
 * Body: { id } — vármegye vagy ország id / county or country id
 * 200: { success, items: [{ id, nev }] }
 *
 * id = 5: a 23 budapesti kerület PHP-ból, adatbázis nélkül. Az id "-1"…" -23",
 *         a név "I. kerület"…"XXIII. kerület".
 *         The 23 Budapest districts come from PHP, with no database.
 *         ids are "-1"…" -23", names are "I. kerület"…"XXIII. kerület".
 * id < 255: city sorok, ahol megye = id. Slave.
 *         city rows where megye = id. Replica.
 * id >= 255: ugyanaz, de az id = megye ország- vagy régiósor nélkül
 *         (AND id <> megye, oszlop az oszloppal, nem a kért számmal).
 *         the same, excluding the country or region row where id = megye
 *         (column compared with column, not with the requested number).
 *
 * Rendezés / Order: nev COLLATE latin1_General_CS.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('reg_get_city');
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

    if ($id === 5) {
        json_response(array('success' => true, 'items' => reg_budapest_districts()));
    }

    if ($id < 255) {
        $sql = 'SELECT id, nev FROM city WHERE megye = ? ORDER BY nev COLLATE latin1_General_CS';
    } else {
        $sql = 'SELECT id, nev FROM city WHERE megye = ? AND id <> megye ORDER BY nev COLLATE latin1_General_CS';
    }
    json_response(array('success' => true, 'items' => reg_get_city_rows($sql, $id)));
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('reg_get_city', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * Településlista a slave-ről. A név from_db_charset-tel UTF-8-ra fordul.
 * Town list from the replica. The name is converted to UTF-8 with from_db_charset.
 *
 * @return list<array{id: string, nev: string}>
 */
function reg_get_city_rows(string $sql, int $id): array
{
    $stmt = db(true)->prepare($sql);
    if ($stmt === false) {
        reg_get_city_fail('prepare errno=' . db(true)->errno);
    }
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        reg_get_city_fail('execute errno=' . $errno);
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
function reg_get_city_fail(string $detail): void
{
    app_log('reg_get_city', $detail);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}
