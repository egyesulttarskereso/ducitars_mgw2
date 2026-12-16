<?php
/**
 * A names karbantartás böngészőből, az /admin gombról.
 * A config és a library már be van töltve (admin/script.php).
 * Közvetlenül futtatva nem nyúl az adatbázishoz.
 */

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {
    echo "Ez a fajl az /admin utonev gombja.\n";
    exit(0);
}

require_once __DIR__ . '/../scripts/names_sync.php';

mgw2_api('names_sync');
$code = names_sync_run();
names_sync_log("\nexit=$code\n");
if ($code !== 0) {
    http_response_code(500);
}
