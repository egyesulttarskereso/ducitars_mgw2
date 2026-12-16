<?php
/**
 * POST /bug_report
 *
 * Hibajelentés belépés nélkül. Csak az X-API-KEY kell.
 * A session tokent nem olvassa. A body user_id csak tárolt adat.
 *
 * Body: application/json, minden érték string. Kötelező a message.
 * 200: { success: true }
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('bug_report');
require_once __DIR__ . '/../lib/bug_report.php';

require_api_key();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
}

$raw = file_get_contents('php://input');
$decoded = bug_report_decode_body(is_string($raw) ? $raw : '', is_array($_POST) ? $_POST : array());
if (isset($decoded['error'])) {
    json_response(array('success' => false, 'error' => $decoded['error']), (int) $decoded['status']);
}

$parsed = bug_report_parse($decoded['json']);
if (isset($parsed['error'])) {
    json_response(array('success' => false, 'error' => $parsed['error']), (int) $parsed['status']);
}

bug_report_deliver($parsed);
