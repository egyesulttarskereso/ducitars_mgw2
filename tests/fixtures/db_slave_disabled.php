<?php
/**
 * Fixture: a slave ki van töltve, de DB_SLAVE_ENABLED=false.
 * A db(true) a mastert adja, és a slave hosztra nem is próbál kapcsolódni.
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
putenv('DB_SLAVE_ENABLED=false');
putenv('DB_SLAVE_HOST=slave-host');
putenv('DB_SLAVE_NAME=slave_db');
putenv('DB_SLAVE_USER=slave_user');
putenv('DB_SLAVE_PASS=slave_pass');

require __DIR__ . '/../../config.inc.php';
require __DIR__ . '/../../library.inc.php';

$first = db(true);
$second = db(true);

echo json_encode(array(
    'flag_off' => DB_SLAVE_ENABLED === false,
    'fell_back_to_master' => ($first->host === 'master-host'),
    'second_call_also_master' => ($second->host === 'master-host'),
    'slave_not_contacted' => !isset(mysqli::$construct_count['slave-host']),
    'master_connected_once' => (isset(mysqli::$construct_count['master-host']) && mysqli::$construct_count['master-host'] === 1),
)) . "\n";
