<?php
/**
 * Fixture: DB_SLAVE_* nincs kitöltve a .env-ben -> a config.inc.php szintjén
 * a master adatokra kell esnie, és db(true)-nak egy MŰKÖDŐ (master)
 * kapcsolatot kell visszaadnia, nem szabad hibával leállnia.
 * Lásd tests/db_routing.test.php.
 *
 * A stub "mysqli" osztályt (lásd db_slave_configured_success.php
 * megjegyzését az early-binding csapdáról) csak akkor deklaráljuk, ha a
 * valódi kiterjesztés nincs betöltve.
 */

if (extension_loaded('mysqli')) {
    echo "SKIP: real mysqli extension is loaded, cannot stub\n";
    exit(2);
}

if (!class_exists('mysqli')) {
    class mysqli
    {
        public $connect_error = null;
        public $host;
        public $charset;

        public function __construct($host, $user, $pass, $db)
        {
            $this->host = $host;
        }

        public function set_charset($charset)
        {
            $this->charset = $charset;
        }
    }
}

putenv('DB_HOST=master-host');
putenv('DB_NAME=master_db');
putenv('DB_USER=master_user');
putenv('DB_PASS=master_pass');
putenv('DB_SLAVE_ENABLED=true');
// DB_SLAVE_* szándékosan nincs beállítva.

require __DIR__ . '/../../config.inc.php';
require __DIR__ . '/../../library.inc.php';

$conn = db(true);

echo json_encode(array(
    'fell_back_to_master' => ($conn->host === 'master-host'),
)) . "\n";
