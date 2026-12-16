<?php
/**
 * Fixture: DB_SLAVE_* ki van töltve, de a kapcsolódás futásidőben
 * sikertelen (connect_error) -> db(true)-nak a masterre kell esnie, NEM
 * szabad hibát adnia a kliens felé. Emellett azt is ellenőrizzük, hogy egy
 * ismételt db(true) hívás nem próbálja meg újra a (tudottan elérhetetlen)
 * slave-et minden request-en belül. Lásd tests/db_routing.test.php.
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
        public static $construct_count = array();

        public function __construct($host, $user, $pass, $db)
        {
            $this->host = $host;
            if (!isset(self::$construct_count[$host])) {
                self::$construct_count[$host] = 0;
            }
            self::$construct_count[$host]++;

            if ($host === 'slave-host') {
                $this->connect_error = 'simulated connect failure';
            }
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
putenv('DB_SLAVE_HOST=slave-host');
putenv('DB_SLAVE_NAME=slave_db');
putenv('DB_SLAVE_USER=slave_user');
putenv('DB_SLAVE_PASS=slave_pass');

require __DIR__ . '/../../config.inc.php';
require __DIR__ . '/../../library.inc.php';

$first = db(true);
$second = db(true); // ismételt hívás egy "request" alatt

echo json_encode(array(
    'fell_back_to_master' => ($first->host === 'master-host'),
    'slave_tried_only_once' => (isset(mysqli::$construct_count['slave-host']) && mysqli::$construct_count['slave-host'] === 1),
    'master_connected_once' => (isset(mysqli::$construct_count['master-host']) && mysqli::$construct_count['master-host'] === 1),
    'second_call_also_master' => ($second->host === 'master-host'),
)) . "\n";
