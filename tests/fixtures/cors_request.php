<?php
/**
 * CORS allowlist és OPTIONS preflight egy gyerekfolyamatban.
 * Argv: allow|preflight|post, majd az Origin.
 * Az env-et (APP_ENV, CORS_*) a szülő adja, a config nem írja felül.
 */

$mode = $argv[1] ?? '';
$origin = $argv[2] ?? '';

if ($mode === 'preflight' || $mode === 'post') {
    $_SERVER['REQUEST_METHOD'] = $mode === 'preflight' ? 'OPTIONS' : 'POST';
    $_SERVER['HTTP_ORIGIN'] = $origin;
    unset($_SERVER['HTTP_X_API_KEY']);
    define('MGW2_TEST_CAPTURE', true);
}

require __DIR__ . '/../../config.inc.php';
require __DIR__ . '/../../library.inc.php';

if ($mode === 'allow') {
    echo cors_origin_allowed($origin) ? "yes\n" : "no\n";
    exit(0);
}

try {
    require_api_key();
    echo "status=continued\n";
} catch (ApiResponseException $e) {
    echo 'status=' . $e->status . "\n";
}

foreach (cors_header_lines() as $line) {
    echo $line . "\n";
}
