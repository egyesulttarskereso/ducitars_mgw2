<?php
/**
 * POST /reg_check_name
 *
 * A keresztnév szerepel-e a names táblában. Bejelentkezés nem kell, csak
 * X-API-KEY. A név a kérésben UTF-8, a tábla ISO-8859-2, ezért to_db_charset
 * a keresés előtt. Az olvasás masteren megy: egyetlen sor, elsődleges feltétel.
 *
 * Checks whether the given first name exists in the names table. No login,
 * only X-API-KEY. The request is UTF-8 and the table is ISO-8859-2, so the
 * value is converted with to_db_charset before the lookup. The read uses the
 * master: one row, a simple equality match.
 *
 * Fejlécek / Headers: X-API-KEY
 * Body: { name }
 * 200: { success: true } ha a név megvan / when the name exists
 * 400: 3 bájtnál rövidebb, 80 bájtnál hosszabb, vagy nincs a listában
 *       shorter than 3 bytes, longer than 80 bytes, or not in the list
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('reg_check_name');

try {
    require_api_key();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    // A hossz az ISO-8859-2 bájthossz, nem a karakterek száma.
    // The length is the ISO-8859-2 byte length, not the character count.
    $name = to_db_charset(request_field('name'));
    if (strlen($name) < 3) {
        json_response(array('success' => false, 'error' => 'A keresztnév túl rövid'), 400);
    }
    if (strlen($name) > 80) {
        json_response(array('success' => false, 'error' => 'Ismeretlen keresztnév'), 400);
    }

    $stmt = db()->prepare('SELECT name FROM names WHERE name = ? LIMIT 1');
    if ($stmt === false) {
        app_log('reg_check_name', 'prepare fail errno=' . db()->errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->bind_param('s', $name);
    if (!$stmt->execute()) {
        app_log('reg_check_name', 'execute fail errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->store_result();
    $found = $stmt->num_rows > 0;
    $stmt->close();

    if (!$found) {
        json_response(array('success' => false, 'error' => 'Ismeretlen keresztnév'), 400);
    }
    json_response(array('success' => true));
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    app_log('reg_check_name', 'uncaught: ' . $e->getMessage());
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}
