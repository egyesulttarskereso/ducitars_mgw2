<?php
/**
 * Fixture: master ÉS slave is konfigurálva -> db() a masterre, db(true) a
 * slave-re kapcsolódik, külön (cache-elt) mysqli-objektumként. Mivel ezen a
 * gépen nincs se valódi MySQL szerver, se mysqli kiterjesztés betöltve, egy
 * stub "mysqli" osztályt definiálunk, ami csak a kapott paramétereket
 * jegyzi fel — így a db() ÜZLETI LOGIKÁJÁT (melyik konstansokkal, mikor,
 * hányszor hív "new mysqli(...)"-t) teszteljük valódi hálózati kapcsolat
 * nélkül. Lásd tests/db_routing.test.php.
 */

// FONTOS: extension_loaded()-et használunk, NEM class_exists()-et, mert egy
// feltétel nélküli "class mysqli {...}" deklarációt a PHP compile-time
// "early binding"-gel MÁR a fájl elején létrehozná (a class_exists() ekkor
// már igazat adna vissza, még a deklaráció textuális helyétől függetlenül
// is) -> ezért a stub osztályt is feltételesen (if-blokkban) deklaráljuk,
// hogy csak akkor kössön be, ha valóban nincs betöltve a valódi kiterjesztés.
if (extension_loaded('mysqli')) {
    // Ha véletlenül létezik a valódi mysqli kiterjesztés, ez a fixture nem
    // futtatható stub nélkül -> jelezzük hibaként a runnernek.
    echo "SKIP: real mysqli extension is loaded, cannot stub\n";
    exit(2);
}

if (!class_exists('mysqli')) {
    class mysqli
    {
        public $connect_error = null;
        public $host;
        public $user;
        public $pass;
        public $db;
        public $charset;

        public function __construct($host, $user, $pass, $db)
        {
            $this->host = $host;
            $this->user = $user;
            $this->pass = $pass;
            $this->db = $db;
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
$slave = db(true);
$master_again = db();
$slave_again = db(true);

$results = array();
$results['master_uses_master_host'] = ($master->host === 'master-host');
$results['slave_uses_slave_host'] = ($slave->host === 'slave-host');
$results['master_and_slave_are_different_objects'] = ($master !== $slave);
$results['master_is_cached'] = ($master === $master_again);
$results['slave_is_cached'] = ($slave === $slave_again);
$results['both_use_latin1_charset'] = ($master->charset === 'latin1' && $slave->charset === 'latin1');

echo json_encode($results) . "\n";
