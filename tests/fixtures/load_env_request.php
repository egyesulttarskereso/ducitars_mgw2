<?php
/**
 * load_env() nem írja felül a már beállított változót, az üreset viszont betölti.
 */

putenv('MGW2_ENV_OVERRIDE_PROBE=from-process');

require __DIR__ . '/../../config.inc.php';

$tmp = tempnam(sys_get_temp_dir(), 'mgw2env');
file_put_contents($tmp, "MGW2_ENV_OVERRIDE_PROBE=from-file\nMGW2_ENV_NEW_PROBE=from-file\n");
load_env($tmp);
unlink($tmp);

echo getenv('MGW2_ENV_OVERRIDE_PROBE') . "\n";
echo getenv('MGW2_ENV_NEW_PROBE') . "\n";
