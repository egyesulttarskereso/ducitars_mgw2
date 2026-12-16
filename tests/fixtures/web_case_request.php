<?php
/**
 * A böngészős case.php egy esetének futtatása CLI-ból, fejlesztői ellenőrzésre.
 * Env: TEST_SUITE, TEST_INDEX (üres index = csak a darabszám).
 */

putenv('ADMIN_USER=admin');
putenv('ADMIN_PASSWORD=secret');
$_GET['suite'] = getenv('TEST_SUITE') !== false ? (string) getenv('TEST_SUITE') : '';
$index = getenv('TEST_INDEX');
if (is_string($index) && $index !== '') {
    $_GET['i'] = $index;
}
$_SERVER['PHP_AUTH_USER'] = 'admin';
$_SERVER['PHP_AUTH_PW'] = 'secret';
$_SERVER['REQUEST_METHOD'] = 'GET';

require __DIR__ . '/../../admin/case.php';
