<?php
/**
 * Ducitárs mobil séma böngészőből (/admin script suite).
 * A config és a library már betöltve van (admin/script.php).
 */

require_once __DIR__ . '/../scripts/ducitars_schema_apply.php';

mgw2_api('ducitars_schema_apply');

$checkOnly = !empty($GLOBALS['ducitars_schema_check_only']);
$code = ducitars_schema_run(array('check_only' => $checkOnly));
ducitars_schema_log("\nexit=$code\n");
if ($code !== 0) {
    http_response_code(500);
}
