<?php
/**
 * Generikus futtató a login.php input-validációs / API-key / rate-limit
 * rétegének teszteléséhez, VALÓS DB-kapcsolat nélkül — a tesztelt esetek
 * mindegyike a db() hívás ELŐTT tér vissza a scriptből (require_api_key(),
 * method-check, rate_limit_check(), bemenet-validáció).
 *
 * Env vezérlők (a szülő teszt-runner állítja be putenv()-vel az adott
 * subprocess elindítása előtt):
 *   TEST_API_KEY      - X-API-KEY header értéke ('' vagy hiányzó = nincs header)
 *   TEST_METHOD        - HTTP metódus (alapérték POST)
 *   TEST_REMOTE_ADDR   - $_SERVER['REMOTE_ADDR']
 *   TEST_BODY          - a kérés body-ja JSON-ként kódolva; a fixture ezt
 *                        dekódolja és $_POST-ba teszi (NEM php://input-on
 *                        keresztül — ezen a PHP CLI build-en a php://input
 *                        nem olvassa a STDIN-t, ez a build/környezet
 *                        sajátossága, nem a login.php hibája; a login.php
 *                        JSON body hiányában amúgy is $_POST-ra esik
 *                        vissza, tehát ez valós, támogatott útvonal).
 *
 * A valódi API_KEY konstanst is ez a wrapper állítja be putenv()-vel, MÉG
 * a config.inc.php betöltése előtt (a login.php require-olja).
 *
 * Ha egy teszteset túljut a validáción ÉS a rate limiten (pl. a
 * rate-limit teszt "még átmegy" próbálkozásai), a login.php tovább fut
 * DB-kódba (legacy_aes_encrypt_hex(), fetch_matching_member() stb.) — ehhez
 * itt egy minimális stub mysqli/mysqli_stmt/mysqli_result osztályt adunk,
 * ami mindig "nincs találat"-ot szimulál, így a script biztonságosan,
 * valódi DB nélkül is lefut egészen a 401-es "Sikertelen bejelentkezés"
 * válaszig. Lásd tests/fixtures/db_slave_configured_success.php a
 * class_exists() vs. extension_loaded() early-binding csapdájáról.
 */

if (!extension_loaded('mysqli')) {
    if (!defined('MYSQLI_ASSOC')) {
        define('MYSQLI_ASSOC', 1);
    }
    if (!class_exists('mysqli_result')) {
        class mysqli_result
        {
            public int $num_rows = 0;
            public function fetch_array($mode = null): array|false
            {
                return false;
            }
            public function fetch_assoc(): array|false
            {
                return false;
            }
        }
    }
    if (!class_exists('mysqli_stmt')) {
        class mysqli_stmt
        {
            private mixed $boundResultRef = null;

            public function bind_param(string $types, mixed &...$vars): bool
            {
                return true;
            }
            public function execute(): bool
            {
                return true;
            }
            public function get_result(): mysqli_result
            {
                return new mysqli_result();
            }
            public function bind_result(mixed &$var): bool
            {
                $this->boundResultRef = &$var;
                return true;
            }
            public function fetch(): bool
            {
                if ($this->boundResultRef !== null) {
                    $this->boundResultRef = 'stub-encrypted-value';
                }
                return true;
            }
            public function close(): bool
            {
                return true;
            }
        }
    }
    if (!class_exists('mysqli')) {
        class mysqli
        {
            public ?string $connect_error = null;
            public string $error = '';

            public function __construct($host = null, $user = null, $pass = null, $db = null)
            {
            }
            public function set_charset($charset): bool
            {
                return true;
            }
            public function prepare(string $sql): mysqli_stmt
            {
                return new mysqli_stmt();
            }
            public function query(string $sql): mysqli_result
            {
                return new mysqli_result();
            }
            public function real_escape_string(string $s): string
            {
                return $s;
            }
        }
    }
}

putenv('API_KEY=test-api-key-123');

$_SERVER['REQUEST_METHOD'] = getenv('TEST_METHOD') !== false && getenv('TEST_METHOD') !== '' ? getenv('TEST_METHOD') : 'POST';
$_SERVER['REMOTE_ADDR'] = getenv('TEST_REMOTE_ADDR') !== false && getenv('TEST_REMOTE_ADDR') !== '' ? getenv('TEST_REMOTE_ADDR') : '203.0.113.1';

$apiKey = getenv('TEST_API_KEY');
if ($apiKey !== false && $apiKey !== '') {
    $_SERVER['HTTP_X_API_KEY'] = $apiKey;
}

$bodyRaw = getenv('TEST_BODY');
if ($bodyRaw !== false && $bodyRaw !== '') {
    $decoded = json_decode($bodyRaw, true);
    if (is_array($decoded)) {
        $_POST = $decoded;
    }
}

require __DIR__ . '/../../api/login.php';
