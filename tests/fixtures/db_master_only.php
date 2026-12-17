<?php
/**
 * A db() és a db(true) ugyanazt a master kapcsolatot adja. A DB_SLAVE_*
 * környezeti változók ki vannak töltve, és a kód nem nyit rájuk kapcsolatot.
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
putenv('DB_SLAVE_ENABLED=true');
putenv('DB_SLAVE_HOST=slave-host');
putenv('DB_SLAVE_NAME=slave_db');
putenv('DB_SLAVE_USER=slave_user');
putenv('DB_SLAVE_PASS=slave_pass');

require __DIR__ . '/../../config.inc.php';
require __DIR__ . '/../../library.inc.php';

$master = db();
$also = db(true);
$again = db(true);

echo json_encode(array(
    'no_slave_constant' => !defined('DB_SLAVE_HOST') && !defined('DB_SLAVE_ENABLED'),
    'master_host' => ($master->host === 'master-host'),
    'true_is_master' => ($also->host === 'master-host'),
    'same_object' => ($master === $also && $also === $again),
    'latin1' => ($master->charset === 'latin1'),
    'slave_not_contacted' => !isset(mysqli::$construct_count['slave-host']),
    'master_connected_once' => (isset(mysqli::$construct_count['master-host']) && mysqli::$construct_count['master-host'] === 1),
)) . "\n";
