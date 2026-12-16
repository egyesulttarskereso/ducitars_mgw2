<?php
/**
 * ATTACHE_DIR a config betöltése előtt beállított env-ből jön.
 * A load_env() a már létező kulcsot nem írja felül.
 */

$path = getenv('TEST_ATTACHE_DIR');
putenv('ATTACHE_DIR=' . ($path !== false ? $path : ''));

require __DIR__ . '/../../config.inc.php';

echo ATTACHE_DIR . "\n";
