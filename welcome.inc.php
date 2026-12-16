<?php
require __DIR__ . '/config.inc.php';
require __DIR__ . '/library.inc.php';
apply_cors_headers();
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}
?>
