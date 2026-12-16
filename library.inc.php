<?php
/**
 * Általános, több endpoint által is használt segédfüggvények (DB-kapcsolat,
 * JSON válasz, charset-konverzió, rate limiting, API-kulcs ellenőrzés).
 *
 * Ez a fájl NEM tartalmaz konfigurációs értéket — azok a config.inc.php-ban
 * vannak. A használó endpointnak mindkettőt be kell húznia, ebben a
 * sorrendben (a config.inc.php-ban definiált konstansokra támaszkodunk):
 *
 *   require __DIR__ . '/../config.inc.php';
 *   require __DIR__ . '/../library.inc.php';
 *
 * Target: PHP 8.5 + MariaDB (lásd .cursor/rules/php-environment.mdc).
 */

/**
 * ⚠️ FONTOS: PHP 8.1 óta a mysqli alapértelmezésben KIVÉTELT dob (nem csak
 * a ->connect_error/->error property-t állítja be) kapcsolódási/lekérdezési
 * hibánál. Ez a fájl mindenhol a régi, property-alapú hibakezelést
 * használja (pl. db() slave->master fallback a ->connect_error alapján) —
 * ezért itt globálisan visszaállítjuk a klasszikus (nem kivétel-dobó)
 * viselkedést. Ha ezt eltávolítod, a db(true) slave-fallback logikája
 * elszállna egy kezeletlen mysqli_sql_exception-nel, amint a slave nem
 * elérhető.
 *
 * function_exists() védelem: ha a mysqli kiterjesztés valamiért nincs
 * betöltve (pl. teszt-környezet stub mysqli osztállyal, lásd tests/), ez a
 * függvény sem létezik — ne dobjunk emiatt fatal errort.
 */
if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_OFF);
}

/**
 * A kérés végpontja. Az api/*.php a fájlnevet adja, a közös lib nem.
 * Csak [a-z0-9_] kerülhet bele, mert a név SQL-kommentbe megy.
 */
function mgw2_api(string $endpoint): void
{
    if (preg_match('/^[a-z0-9_]+$/', $endpoint) !== 1) {
        app_log('db', 'invalid mgw2_api name');
        return;
    }
    $GLOBALS['mgw2_api_name'] = $endpoint;
}

/**
 * Az utasítás első sora: "-- mgw2 API {végpont}". Már jelölt SQL-t nem
 * jelöl még egyszer. Név nélkül "unknown", és egyszer naplóz.
 */
function mgw2_sql(string $sql): string
{
    $sql = ltrim($sql);
    if (str_starts_with($sql, '-- mgw2 API ')) {
        return $sql;
    }
    $name = $GLOBALS['mgw2_api_name'] ?? '';
    if (!is_string($name) || $name === '') {
        $name = 'unknown';
        static $logged = false;
        if (!$logged) {
            $logged = true;
            app_log('db', 'SQL without mgw2_api()');
        }
    }
    return '-- mgw2 API ' . $name . "\n" . $sql;
}

/**
 * A db() ezt adja vissza. A prepare, a query és a multi_query a kiküldött
 * utasítás elejére teszi az mgw2 API kommentet.
 */
class Mgw2Db
{
    public function __construct(private object $conn)
    {
    }

    public function prepare(string $query): mixed
    {
        return $this->conn->prepare(mgw2_sql($query));
    }

    public function query(string $query, int $resultMode = 0): mixed
    {
        $sql = mgw2_sql($query);
        if ($resultMode === 0) {
            return $this->conn->query($sql);
        }
        return $this->conn->query($sql, $resultMode);
    }

    public function multi_query(string $query): mixed
    {
        return $this->conn->multi_query(mgw2_sql($query));
    }

    public function __get(string $name): mixed
    {
        return $this->conn->$name;
    }

    public function __call(string $name, array $args): mixed
    {
        return $this->conn->$name(...$args);
    }
}

/**
 * Egyszeri (per-request statikus) mysqli kapcsolat, Mgw2Db burkolóban.
 *
 * @param bool $use_slave Ha true, az olvasási replikára (slave) csatlakozik
 *   a master helyett. SOHA nem szabad true-val hívni írási (INSERT/UPDATE/
 *   DELETE) művelethez — csak nehezebb, tisztán olvasási lekérdezésekhez.
 *   A döntési szabályt lásd: .cursor/rules/db-read-write-routing.mdc.
 *   DB_SLAVE_ENABLED=false esetén a kérés a masteren marad.
 */
function db(bool $use_slave = false): Mgw2Db
{
    static $mysqli_master = null;
    static $mysqli_slave = null;
    static $slave_unavailable = false;
    static $wrap_master = null;
    static $wrap_slave = null;

    $slaveOn = defined('DB_SLAVE_ENABLED') && DB_SLAVE_ENABLED;
    if ($use_slave && $slaveOn && !$slave_unavailable) {
        if ($mysqli_slave === null) {
            // @: a mysqli_report(MYSQLI_REPORT_OFF) miatt itt már nem
            // dobódik kivétel, de sikertelen kapcsolódásnál egy E_WARNING-ot
            // még kiírhat — ezt szándékosan elnyeljük, mert a connect_error
            // mezőből amúgy kezeljük a hibát.
            $candidate = @new mysqli(DB_SLAVE_HOST, DB_SLAVE_USER, DB_SLAVE_PASS, DB_SLAVE_NAME);
            if ($candidate->connect_error) {
                // A slave csak optimalizáció — ha nem érhető el, essünk
                // vissza a masterre, ne dobjunk hibát a kliens felé.
                app_log('db', 'slave connect fail, fallback master: ' . $candidate->connect_error);
                $slave_unavailable = true;
            } else {
                $candidate->set_charset('latin1');
                $mysqli_slave = $candidate;
            }
        }
        if ($mysqli_slave !== null) {
            if ($wrap_slave === null) {
                $wrap_slave = new Mgw2Db($mysqli_slave);
            }
            return $wrap_slave;
        }
        // Slave elérhetetlen -> lent a master-ágra esünk át.
    }

    if ($mysqli_master === null) {
        $mysqli_master = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($mysqli_master->connect_error) {
            json_response(array('success' => false, 'error' => 'Az adatbázis-kapcsolat sikertelen'), 500);
        }
        // Az adatbázis mezők ISO-8859-2 bájtokat tárolnak (latin1_swedish_ci
        // kolláció, de valójában ISO-8859-2 tartalommal — legacy setup),
        // ezért a kapcsolat charsetje is 'latin1', hogy MySQL ne konvertálja
        // / validálja a bájtokat. A tényleges UTF-8 <-> ISO-8859-2 konverziót
        // a to_db_charset()/from_db_charset() végzi a be-/kimeneti határon.
        $mysqli_master->set_charset('latin1');
    }
    if ($wrap_master === null) {
        $wrap_master = new Mgw2Db($mysqli_master);
    }
    return $wrap_master;
}

/**
 * UTF-8 (kliens/JSON oldal) -> ISO-8859-2 (DB-ben tárolt bájtok) konverzió.
 * A //TRANSLIT azért kell, hogy az ISO-8859-2-ben nem létező karakterek
 * (pl. emoji) ne dobjanak hibát, hanem legjobb közelítésre cserélődjenek.
 */
function to_db_charset(string $str): string
{
    $converted = @iconv('UTF-8', 'ISO-8859-2//TRANSLIT', $str);
    return $converted === false ? $str : $converted;
}

/**
 * ISO-8859-2 (DB-ből olvasott bájtok) -> UTF-8 (JSON válaszhoz kötelező)
 * konverzió.
 */
function from_db_charset(string $str): string
{
    // //IGNORE: a latin2-ben érvénytelen bájt (emoji, windows-1250) ne
    // ejtse el az egész JSON választ. A nyers bájt visszaadása json_encode-ot
    // false-ra futtat, a kliens pedig üres 200-at kap.
    $converted = @iconv('ISO-8859-2', 'UTF-8//IGNORE', $str);
    return $converted === false ? '' : $converted;
}

/**
 * @return list<string>
 */
function utf8_chars(string $text): array
{
    $chars = array();
    $len = strlen($text);
    for ($i = 0; $i < $len; $i++) {
        $byte = ord($text[$i]);
        $need = 1;
        if ($byte >= 0xF0) {
            $need = 4;
        } elseif ($byte >= 0xE0) {
            $need = 3;
        } elseif ($byte >= 0xC0) {
            $need = 2;
        }
        if ($i + $need > $len) {
            break;
        }
        $chars[] = substr($text, $i, $need);
        $i += $need - 1;
    }
    return $chars;
}

function utf8_cp(string $char): int
{
    $byte = ord($char[0]);
    if ($byte < 0x80) {
        return $byte;
    }
    if (($byte & 0xE0) === 0xC0) {
        return (($byte & 0x1F) << 6) | (ord($char[1]) & 0x3F);
    }
    if (($byte & 0xF0) === 0xE0) {
        return (($byte & 0x0F) << 12) | ((ord($char[1]) & 0x3F) << 6) | (ord($char[2]) & 0x3F);
    }
    return (($byte & 0x07) << 18)
        | ((ord($char[1]) & 0x3F) << 12)
        | ((ord($char[2]) & 0x3F) << 6)
        | (ord($char[3]) & 0x3F);
}

/** A karakter bájtja ISO-8859-2, és visszafelé ugyanaz a jel. */
function db_latin2_char(string $char): bool
{
    if ($char === "\n" || $char === "\r" || $char === "\t") {
        return true;
    }
    $converted = @iconv('UTF-8', 'ISO-8859-2//IGNORE', $char);
    if (!is_string($converted) || $converted === '') {
        return false;
    }
    $back = @iconv('ISO-8859-2', 'UTF-8//IGNORE', $converted);
    return $back === $char;
}

function utf8_from_cp(int $cp): string
{
    if ($cp < 0x80) {
        return chr($cp);
    }
    if ($cp < 0x800) {
        return chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F));
    }
    if ($cp < 0x10000) {
        return chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
    }
    return chr(0xF0 | ($cp >> 18))
        . chr(0x80 | (($cp >> 12) & 0x3F))
        . chr(0x80 | (($cp >> 6) & 0x3F))
        . chr(0x80 | ($cp & 0x3F));
}

/** A tárolt &#xHEX; és &#DEC; jel. A 8 jegyű, pontosvessző nélküli forma is. */
function utf8_numeric_entities(string $text): string
{
    if ($text === '' || !str_contains($text, '&#')) {
        return $text;
    }
    $decoded = preg_replace_callback(
        '/&#x([0-9A-Fa-f]{8});?|&#x([0-9A-Fa-f]{2,6})(;|(?![0-9A-Fa-f]))|&#([0-9]{2,7})(;|(?![0-9]))/',
        static function (array $match): string {
            if (($match[1] ?? '') !== '') {
                $cp = (int) hexdec($match[1]);
            } elseif (($match[2] ?? '') !== '') {
                $cp = (int) hexdec($match[2]);
            } else {
                $cp = (int) ($match[4] ?? 0);
            }
            if ($cp < 1 || $cp > 0x10FFFF || ($cp >= 0xD800 && $cp <= 0xDFFF)) {
                return $match[0];
            }
            return utf8_from_cp($cp);
        },
        $text
    );
    return is_string($decoded) ? $decoded : $text;
}

/**
 * A nem-betű, nem-ASCII futásból a latin2 jel megmarad.
 * A többi (emoji, „ ”) a $toEntity eredménye, egy futás együtt marad.
 */
function latin2_emoji_runs(string $text, callable $toEntity): string
{
    if ($text === '') {
        return '';
    }
    $out = preg_replace_callback(
        '/([^-\p{L}\x00-\x7F]+)/u',
        static function (array $match) use ($toEntity): string {
            $run = '';
            $emoji = '';
            foreach (utf8_chars($match[0]) as $char) {
                if (db_latin2_char($char)) {
                    if ($emoji !== '') {
                        $entity = $toEntity($emoji);
                        $run .= is_string($entity) ? $entity : $emoji;
                        $emoji = '';
                    }
                    $run .= $char;
                    continue;
                }
                $emoji .= $char;
            }
            if ($emoji !== '') {
                $entity = $toEntity($emoji);
                $run .= is_string($entity) ? $entity : $emoji;
            }
            return $run;
        },
        $text
    );
    return is_string($out) ? $out : $text;
}

/**
 * Levél szöveg a kliensnek. A tárolt &#x1F600; (pontosvessző nélkül is) UTF-8 emoji lesz.
 * A &#x0000201E forma a böngészőhöz hasonlóan a valódi karakter, például „ és ”.
 */
function mail_text_from_db(string $latin): string
{
    return utf8_numeric_entities(from_db_charset($latin));
}

/**
 * Begépelt smiley emojira. A legacy UBB standardjai és a szokásosak is,
 * például =) xD <3 :/ :'( . A :szia féle nevessmiley betűje megmarad.
 */
function mail_text_smileys(string $text): string
{
    if ($text === '') {
        return '';
    }
    $text = strtr($text, array(
        ':-&gt;' => "\u{1F608}",
        ':&gt;' => "\u{1F608}",
    ));
    $rules = array(
        "/:'-\\)/u" => "\u{1F972}",
        "/:'\\)/u" => "\u{1F972}",
        "/:'-\\(/u" => "\u{1F622}",
        "/:'\\(/u" => "\u{1F622}",
        '/>:-D(?![0-9A-Za-z])/iu' => "\u{1F608}",
        '/>:D(?![0-9A-Za-z])/iu' => "\u{1F608}",
        '/>:-\\(/u' => "\u{1F620}",
        '/>:\\(/u' => "\u{1F620}",
        '/O:-\\)/u' => "\u{1F607}",
        '/O:\\)/u' => "\u{1F607}",
        '/0:-\\)/u' => "\u{1F607}",
        '/0:\\)/u' => "\u{1F607}",
        '/(?<![0-9A-Za-z])B-\\)/u' => "\u{1F60E}",
        '/(?<![0-9A-Za-z])B\\)/u' => "\u{1F60E}",
        '/<\\/3(?![0-9])/u' => "\u{1F494}",
        '/<3(?![0-9])/u' => "\u{2764}",
        '/\\^_\\^/u' => "\u{1F60A}",
        '/\\^-\\^/u' => "\u{1F60A}",
        '/(?<!\\^)\\^\\^(?!\\^)/u' => "\u{1F60A}",
        '/T_T/u' => "\u{1F62D}",
        '/T\\.T/iu' => "\u{1F62D}",
        '/>_</u' => "\u{1F623}",
        '/>\\.</u' => "\u{1F623}",
        '/-_-/u' => "\u{1F611}",
        '/-\\.-/u' => "\u{1F611}",
        '/O_O/u' => "\u{1F633}",
        '/o_o/u' => "\u{1F633}",
        '/O\\.O/u' => "\u{1F633}",
        '/o\\.o/u' => "\u{1F633}",
        '/(?<![0-9A-Za-z])xD(?![0-9A-Za-z])/iu' => "\u{1F606}",
        '/(?<![0-9A-Za-z])xP(?![0-9A-Za-z])/iu' => "\u{1F61C}",
        '/(?<![0-9A-Za-z])D:(?![0-9A-Za-z])/u' => "\u{1F627}",
        '/(?<![0-9A-Za-z])c:(?![0-9A-Za-z\\/])/iu' => "\u{1F642}",
        '/:-?o(?![0-9A-Za-z])/iu' => "\u{1F62E}",
        '/:-?e(?![0-9A-Za-z])/iu' => "\u{1F600}",
        '/:-?d(?![0-9A-Za-z])/iu' => "\u{1F600}",
        '/:-?p(?![0-9A-Za-z])/iu' => "\u{1F61B}",
        '/:-?b(?![0-9A-Za-z])/iu' => "\u{1F61B}",
        '/:-?s(?![0-9A-Za-z])/iu' => "\u{1F616}",
        '/:-?x(?![0-9A-Za-z])/iu' => "\u{1F910}",
        '/:-?#(?![0-9A-Za-z])/u' => "\u{1F910}",
        '/:-?\\$(?![0-9])/u' => "\u{1F633}",
        '/:-?\\*(?![0-9A-Za-z])/u' => "\u{1F618}",
        '/:-?@(?![0-9A-Za-z])/u' => "\u{1F620}",
        '/:-?3(?![0-9])/u' => "\u{1F63A}",
        '/:-?\\|(?![0-9A-Za-z])/u' => "\u{1F610}",
        '/:-?[\\/\\\\](?![\\/\\\\0-9A-Za-z])/u' => "\u{1F615}",
        '/:-?>/u' => "\u{1F608}",
        '/(?<!&quot);-?d(?![0-9A-Za-z])/iu' => "\u{1F604}",
        '/(?<!&quot);-?p(?![0-9A-Za-z])/iu' => "\u{1F61C}",
        '/(?<!&quot);-?\\*/u' => "\u{1F618}",
        '/(?<!&quot);-?\\)+/iu' => "\u{1F609}",
        '/(?<!&quot);-?\\]+/iu' => "\u{1F609}",
        '/(?<!&quot);-?\\(+/iu' => "\u{1F622}",
        '/=-?d(?![0-9A-Za-z])/iu' => "\u{1F600}",
        '/=-?p(?![0-9A-Za-z])/iu' => "\u{1F61B}",
        '/=-?o(?![0-9A-Za-z])/iu' => "\u{1F62E}",
        '/=-?\\)+/u' => "\u{1F642}",
        '/=-?\\(+/u' => "\u{1F641}",
        '/=-?\\]+/u' => "\u{1F642}",
        '/=-?\\[+/u' => "\u{1F641}",
        '/:-?\\)+/u' => "\u{1F642}",
        '/:-?\\(+/u' => "\u{1F641}",
        '/:-?\\]+/u' => "\u{1F642}",
        '/:-?\\[+/u' => "\u{1F641}",
    );
    foreach ($rules as $pattern => $emoji) {
        $next = preg_replace($pattern, $emoji, $text);
        if (is_string($next)) {
            $text = $next;
        }
    }
    return $text;
}

/** A [b] [u] [i] pár HTML. A nyitott jelölés szöveg marad. */
function mail_text_marks(string $text): string
{
    if ($text === '') {
        return '';
    }
    $out = preg_replace(
        array(
            '/\[b\](.*?)\[\/b\]/si',
            '/\[u\](.*?)\[\/u\]/si',
            '/\[i\](.*?)\[\/i\]/si',
        ),
        array('<b>$1</b>', '<u>$1</u>', '<i>$1</i>'),
        $text
    );
    return is_string($out) ? $out : $text;
}

function mail_text_strip_marks(string $text): string
{
    $out = preg_replace('/\[\/?[biu]\]/i', '', $text);
    return is_string($out) ? $out : $text;
}

function mail_text_plain(string $latin): string
{
    return mail_text_smileys(mail_text_from_db($latin));
}

function mail_text_body(string $latin): string
{
    return mail_text_marks(mail_text_plain($latin));
}

function mail_text_preview(string $latin): string
{
    return mail_text_strip_marks(mail_text_plain($latin));
}

/**
 * from_db_charset() egy teljes lekérdezés-sorra (fetch_assoc()/fetch_array()
 * eredménye) — minden string mezőt konvertál. Akkor használd, ha egy teljes
 * sort $_SESSION-be vagy JSON válaszba teszel (pl. login.php a teljes
 * profil-pillanatképet $_SESSION['sess_member_all_data']-ba menti).
 *
 * ⚠️ KONVENCIÓ: ha egy sor már ezen a függvényen átment (pl. már
 * $_SESSION-ben van), a mezőin NE hívj még egyszer from_db_charset()-et —
 * a dupla konverzió hibás ("garbled") szöveget adna. Lásd api/login.php és
 * api/verify.php.
 */
function from_db_charset_row(array $row): array
{
    foreach ($row as $key => $value) {
        if (is_string($value)) {
            $row[$key] = from_db_charset($value);
        }
    }
    return $row;
}

/**
 * Alkalmazás-szintű naplózás a repo `logs/` mappájába, NEM a szerver
 * általános PHP error_log()-jába (ami sok más alkalmazással osztott,
 * nehezen kereshető lehet).
 *
 * ⚠️ SZABÁLY (mindig, minden hívónál): KIZÁRÓLAG hibát/problémát naplózz
 * (soha ne sikeres/normál eseményt) — és a $message legyen KOMPAKT
 * (egy sor, a legszükségesebb infó: mi történt + a releváns azonosító,
 * pl. email/kulcs), de önmagában is ÉRTHETŐ legyen (ne csak egy kód).
 * Ne írj le olyat, ami már máshonnan (pl. a hívó függvény nevéből) amúgy
 * is triviálisan következik.
 *
 * Fájlnév: `logs/{channel}-{ÉÉÉÉ-HH-NN}.log` — naponta külön fájl
 * csatornánként, hogy a fájlok ne nőjenek a végtelenségig, és könnyű
 * legyen egy cron-nal takarítani a régieket (lásd README.md). Nincs
 * automatikus törlés: a fájl addig marad, amíg valaki le nem törli.
 *
 * Az időbélyeg és a fájlnév napja Europe/Budapest fali óra. A PHP
 * date() a szerver időzónáját használná (UTC), az nyáron 2 órával
 * hátrébb jár.
 *
 * ⚠️ SOHA ne logolj jelszót vagy más titkos adatot (API-kulcs, session-
 * token, AES_PASSWD stb.) — lásd security-standards.mdc. Email cím
 * naplózása elfogadott (ugyanúgy, mint a login_log DB táblában).
 *
 * Ha a logs/ mappa nem írható, csendben visszaesik a PHP natív
 * error_log()-jára — a naplózás sosem szabad, hogy megállítsa/hibáztassa
 * a kérést.
 */
function app_log(string $channel, string $message): void
{
    $dir = __DIR__ . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $channel = preg_replace('/[^a-z0-9_-]/i', '_', $channel);
    $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest'));
    $file = $dir . '/' . $channel . '-' . $now->format('Y-m-d') . '.log';
    $line = '[' . $now->format('Y-m-d H:i:s') . '] ' . $message . "\n";

    if (@file_put_contents($file, $line, FILE_APPEND | LOCK_EX) === false) {
        error_log("app_log({$channel}) fallback: {$message}");
    }
}

/**
 * A /admin tesztfuttató ezzel kapja el a választ egy friss webes kérésben,
 * exit helyett. Éles híváskor a konstans nincs definiálva.
 */
class ApiResponseException extends RuntimeException
{
    public function __construct(public array $payload, public int $status)
    {
        parent::__construct('api response');
    }
}

/**
 * Egységes JSON API válasz és kilépés.
 * MGW2_TEST_CAPTURE mellett kivételt dob, hogy a futtató ugyanabban a
 * kérésben össze tudja hasonlítani az elvárt választ.
 */
function json_response(mixed $data, int $status = 200): never
{
    if (defined('MGW2_TEST_CAPTURE') && MGW2_TEST_CAPTURE) {
        $payload = is_array($data) ? $data : array('value' => $data);
        throw new ApiResponseException($payload, $status);
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    $json = json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        http_response_code(500);
        $json = '{"success":false,"error":"Belső szerverhiba"}';
    }
    echo $json;
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    if (function_exists('ga4_flush')) {
        try {
            ga4_flush();
        } catch (Throwable $e) {
            app_log('ga4', 'flush failed');
        }
    }
    exit;
}

/**
 * Egyszerű, fájl-alapú rate limiting (nincs szükség plusz DB táblára vagy
 * külső szolgáltatásra). Legfeljebb $max_attempts próbálkozást enged meg
 * $window_seconds ablakban egy adott kulcsra (pl. IP+endpoint).
 * flock()-kal védett fájlos számláló.
 */
function rate_limit_check(string $key, int $max_attempts, int $window_seconds): bool
{
    $dir = sys_get_temp_dir() . '/mgw2_ratelimit';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $file = $dir . '/' . md5($key) . '.json';
    $fp = @fopen($file, 'c+');
    if (!$fp) {
        // Ha a fájl nem írható, ne blokkoljuk a felhasználót emiatt —
        // de ezt logoljuk, mert a rate limiting így nem működik.
        app_log('ratelimit', 'file open fail: ' . $file);
        return true;
    }
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $attempts = $raw ? json_decode($raw, true) : array();
    if (!is_array($attempts)) {
        $attempts = array();
    }
    $now = time();
    $attempts = array_values(array_filter($attempts, function ($ts) use ($now, $window_seconds) {
        return ($now - $ts) < $window_seconds;
    }));
    $allowed = count($attempts) < $max_attempts;
    if ($allowed) {
        $attempts[] = $now;
    }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($attempts));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $allowed;
}

/**
 * Kumulatív, IDŐBELI LECSENGÉS NÉLKÜLI sikertelen-próbálkozás számláló +
 * zárolás — ez KIEGÉSZÍTI (nem helyettesíti) a rate_limit_check() rövid
 * sliding-window-os throttle-ját. A cél: egy türelmes támadó, aki
 * szándékosan a rate_limit_check() ablakán belül marad (pl. 5 percenként
 * 1 próbálkozás), a rate_limit_check()-et sosem érné el, de EZT a
 * mechanizmust igen, mert itt a hibaszámláló nem "évül el" — csak siker
 * vagy a zárolás lejárta nullázza.
 *
 * Lásd config.inc.php-t/api/login.php-t a konkrét paraméterekért (jelenleg:
 * 10 sikertelen próbálkozás -> 2 óra zárolás, lásd chat 2026-09-21 —
 * a brute-force időigény kalkulációja miatt).
 *
 * A zárolás alatt MINDEN próbálkozást el kell utasítani, akár helyes lenne
 * a jelszó, akár nem — ezt a hívó kódnak (api/login.php) kell
 * biztosítania: login_lockout_status()-t ELLENŐRIZNI kell, MIELŐTT
 * bármilyen jelszó-ellenőrzés megtörténne.
 */
function login_lockout_file(string $key): string
{
    $dir = sys_get_temp_dir() . '/mgw2_lockout';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir . '/' . md5($key) . '.json';
}

/**
 * @return array{locked: bool, remaining_seconds: int}
 */
function login_lockout_status(string $key): array
{
    $fp = @fopen(login_lockout_file($key), 'c+');
    if (!$fp) {
        app_log('login', 'lockout status file open fail');
        return array('locked' => false, 'remaining_seconds' => 0);
    }
    flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    $data = $raw ? json_decode($raw, true) : array();
    $lockedUntil = is_array($data) && isset($data['locked_until']) ? (int) $data['locked_until'] : 0;
    $remaining = $lockedUntil - time();

    return $remaining > 0
        ? array('locked' => true, 'remaining_seconds' => $remaining)
        : array('locked' => false, 'remaining_seconds' => 0);
}

/**
 * Egy sikertelen próbálkozást rögzít. Ha ez eléri a $max_failures-t,
 * $lockout_seconds-ra zárolja a kulcsot, és nullázza a számlálót (hogy a
 * zárolás lejárta után újra induljon a 10-es "életciklus").
 */
function login_lockout_record_failure(string $key, int $max_failures, int $lockout_seconds): void
{
    $fp = @fopen(login_lockout_file($key), 'c+');
    if (!$fp) {
        app_log('login', 'lockout record file open fail');
        return;
    }
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $data = $raw ? json_decode($raw, true) : array();
    if (!is_array($data)) {
        $data = array();
    }

    $now = time();
    $lockedUntil = isset($data['locked_until']) ? (int) $data['locked_until'] : 0;
    if ($lockedUntil > $now) {
        // Már zárolva van — a hívó kódnak ide nem kellett volna eljutnia
        // (előbb login_lockout_status()-t kellett volna ellenőriznie), de
        // védekezésből itt nem növelünk tovább, csak visszaírjuk, ami volt.
        flock($fp, LOCK_UN);
        fclose($fp);
        return;
    }

    $failCount = (isset($data['fail_count']) ? (int) $data['fail_count'] : 0) + 1;
    $triggersLockout = $failCount >= $max_failures;
    $newData = $triggersLockout
        ? array('fail_count' => 0, 'locked_until' => $now + $lockout_seconds)
        : array('fail_count' => $failCount, 'locked_until' => 0);

    if ($triggersLockout) {
        // Fontos üzemeltetési esemény — mindig naplózzuk, hogy nyomon
        // követhető legyen egy célzott brute-force próbálkozás.
        app_log('login', "lockout aktivalva: {$key} ({$lockout_seconds}s)");
    }

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($newData));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

/**
 * Sikeres bejelentkezés után hívandó — nullázza a hibaszámlálót/zárolást
 * (a sikeres login bizonyítja, hogy a jelenlegi jelszó ismert, a korábbi
 * elgépelések irrelevánsak a jövőre nézve).
 */
function login_lockout_record_success(string $key): void
{
    $fp = @fopen(login_lockout_file($key), 'c+');
    if (!$fp) {
        return;
    }
    flock($fp, LOCK_EX);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode(array('fail_count' => 0, 'locked_until' => 0)));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

/**
 * A CORS allowlist egy vesszős mezője, üres darabok nélkül.
 *
 * @return list<string>
 */
function cors_list(string $raw): array
{
    $items = array();
    foreach (explode(',', $raw) as $item) {
        $item = trim($item);
        if ($item !== '') {
            $items[] = $item;
        }
    }
    return $items;
}

/**
 * Az Origin biztonságosan visszírható-e egy válaszfejlécbe.
 * Séma, host, opcionális port; nincs userinfo, path, query, szóköz vagy sortörés.
 */
function cors_origin_shape_ok(string $origin): bool
{
    return preg_match('#\A[a-zA-Z][a-zA-Z0-9+.-]*://[A-Za-z0-9.-]+(?::\d+)?\z#', $origin) === 1;
}

/**
 * Engedett-e a bejövő Origin.
 * development és staging: minden biztonságosan tükrözhető Origin.
 * production: csak a pontos CORS_ALLOWED_ORIGINS lista, csillag nélkül.
 */
function cors_origin_allowed(string $origin): bool
{
    if (!cors_origin_shape_ok($origin)) {
        return false;
    }
    if (APP_ENV === 'development' || APP_ENV === 'staging') {
        return true;
    }
    foreach (cors_list(CORS_ALLOWED_ORIGINS) as $allowed) {
        if ($allowed !== '*' && $allowed === $origin) {
            return true;
        }
    }
    return false;
}

/**
 * A kéréshez tartozó CORS-fejlécek. Allow-Origin csak engedett Originnél,
 * és akkor a bejövő értéket tükrözi, nem csillagot és nem fix domaint.
 *
 * @return list<string>
 */
function cors_header_lines(): array
{
    $lines = array(
        'Access-Control-Allow-Methods: GET, POST, OPTIONS',
        'Access-Control-Allow-Headers: Content-Type, X-API-KEY, X-USER-AUTH, X-GA-PLATFORM, X-GA-APP-INSTANCE, X-GA-SESSION',
    );
    $origin = isset($_SERVER['HTTP_ORIGIN']) ? trim((string) $_SERVER['HTTP_ORIGIN']) : '';
    if ($origin !== '' && cors_origin_allowed($origin)) {
        array_unshift($lines, 'Vary: Origin');
        array_unshift($lines, 'Access-Control-Allow-Origin: ' . $origin);
    }
    return $lines;
}

/**
 * CORS-fejlécek kiküldése. OPTIONS-nál a hívó 204-et ad, auth nélkül.
 */
function apply_cors_headers(): void
{
    foreach (cors_header_lines() as $line) {
        header($line);
    }
}

/**
 * X-API-KEY ellenőrzés — MINDEN endpoint (védett és publikus is) elején
 * hívandó. Ez egy app-azonosító szűrő, nem felhasználó-hitelesítés —
 * lásd AUTH.md.
 *
 * Az OPTIONS preflight itt, a kulcsellenőrzés előtt 204-et kap: a böngésző
 * ezen a kérésen nem küldi az X-API-KEY és az X-USER-AUTH értékét.
 */
function require_api_key(): void
{
    apply_cors_headers();
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : '';
    if ($method === 'OPTIONS') {
        if (defined('MGW2_TEST_CAPTURE') && MGW2_TEST_CAPTURE) {
            throw new ApiResponseException(array(), 204);
        }
        http_response_code(204);
        exit;
    }

    $provided = isset($_SERVER['HTTP_X_API_KEY']) ? $_SERVER['HTTP_X_API_KEY'] : '';
    if ($provided === '' || API_KEY === '' || !hash_equals(API_KEY, $provided)) {
        json_response(array('success' => false, 'error' => 'Érvénytelen API kulcs'), 401);
    }
}

/**
 * Fejlesztés alatti /admin belépés: HTTP Basic Auth, sima .env jelszó.
 * Nincs lockout és nincs session. Üres ADMIN_PASSWORD esetén mindig 401.
 */
/**
 * Basic fejlécből felhasználó és jelszó. Üres fejlécnél üres pár.
 *
 * @return array{0: string, 1: string}
 */
function admin_credentials_from_header(string $header): array
{
    if (str_starts_with($header, 'Basic ')) {
        $decoded = base64_decode(substr($header, 6), true);
        if (is_string($decoded) && str_contains($decoded, ':')) {
            $parts = explode(':', $decoded, 2);
            return array($parts[0], $parts[1]);
        }
    }
    return array('', '');
}

function admin_credentials_accept(string $user, string $pass, string $expectedUser, string $expectedPass): bool
{
    return $expectedUser !== '' && $expectedPass !== ''
        && hash_equals($expectedUser, $user)
        && hash_equals($expectedPass, $pass);
}

function require_admin_basic_auth(): void
{
    // php-fpm alatt a PHP_AUTH_* gyakran üres; az Authorization fejlécből olvassuk.
    if (!isset($_SERVER['PHP_AUTH_USER'])) {
        $header = '';
        if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
            $header = (string) $_SERVER['HTTP_AUTHORIZATION'];
        } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $header = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        $parsed = admin_credentials_from_header($header);
        if ($parsed[0] !== '' || $parsed[1] !== '') {
            $_SERVER['PHP_AUTH_USER'] = $parsed[0];
            $_SERVER['PHP_AUTH_PW'] = $parsed[1];
        }
    }

    $user = isset($_SERVER['PHP_AUTH_USER']) ? (string) $_SERVER['PHP_AUTH_USER'] : '';
    $pass = isset($_SERVER['PHP_AUTH_PW']) ? (string) $_SERVER['PHP_AUTH_PW'] : '';
    $ok = admin_credentials_accept($user, $pass, ADMIN_USER, ADMIN_PASSWORD);
    if (!$ok) {
        header('WWW-Authenticate: Basic realm="MGW2 admin"');
        http_response_code(401);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Unauthorized';
        exit;
    }
}

/**
 * ⚠️ LEGACY-KOMPATIBILITÁSI SEGÉDFÜGGVÉNY, NEM saját auth-hoz való.
 *
 * MySQL AES_ENCRYPT()-tel titkosít egy értéket (HEX kódolással), az
 * AES_PASSWD kulccsal — ugyanaz a mechanizmus, mint a régi
 * (www.ducitars.hu/mgw.ducitars.hu) rendszerben. Ez SZÁNDÉKOSAN reverzibilis
 * titkosítás, NEM hash — csak azért létezik, hogy a login.php a meglévő
 * members_datas.password_enc oszloppal (és egyéb legacy AES-tokenekkel,
 * pl. deep linkekhez) kompatibilis maradjon. Lásd config.inc.php AES_PASSWD
 * megjegyzését és AUTH.md-t a tudatosan vállalt security debt indoklásáért.
 *
 * SOHA ne használd ezt saját X-USER-AUTH tokenhez — arra a
 * session_token_encode() (AES-256-GCM) van, lásd lib/session_token.php.
 *
 * Mindig a masterre megy (nem "nehéz" lekérdezés, és amúgy is egy
 * request-en belül csak néhányszor hívjuk).
 */
function legacy_aes_encrypt_hex(string $plaintext): ?string
{
    // AES_PASSWD egy konstans — a bind_param() referenciaként várja a
    // paramétereit, konstanst nem lehet referenciaként átadni ("could not
    // be passed by reference"), ezért előbb egy változóba kell másolni.
    $key = AES_PASSWD;
    $stmt = db()->prepare('SELECT HEX(AES_ENCRYPT(?, ?))');
    $stmt->bind_param('ss', $plaintext, $key);
    $stmt->execute();
    $stmt->bind_result($result);
    $stmt->fetch();
    $stmt->close();
    return $result;
}

/**
 * Legacy: a tag "ABCD" csoportját adja vissza (régi A/B teszt maradvány,
 * a members_datas.abcd oszlopból). Egyszerű PK-lookup -> master.
 */
function get_abcd(mixed $member_id): string
{
    if ($member_id === '' || $member_id === null) {
        return 'A';
    }
    if ((int) $member_id <= 1307283) {
        return 'A';
    }
    if (isset($_SESSION['vipstatus']) && $_SESSION['vipstatus'] === 'vip') {
        return 'A';
    }

    $stmt = db()->prepare('SELECT abcd FROM members_datas WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $member_id);
    $stmt->execute();
    $stmt->bind_result($abcd);
    $found = $stmt->fetch();
    $stmt->close();

    if (!$found || !$abcd) {
        return 'A';
    }
    return $abcd;
}

/**
 * Kriptográfiailag erős, RFC4122 v4-szerű UUID (nagybetűs, kötőjeles).
 * Legacy port (mgw_library.inc.php uuidSecure()) — pl. appAccountToken-hez
 * (App Store / Google Play előfizetés-receipt összekapcsoláshoz).
 */
function uuid_secure(): string
{
    $bits = random_bytes(16);

    $time_low = bin2hex(substr($bits, 0, 4));
    $time_mid = bin2hex(substr($bits, 4, 2));
    $time_hi_and_version = hexdec(bin2hex(substr($bits, 6, 2)));
    $time_hi_and_version = ($time_hi_and_version >> 4) | 0x4000;
    $clock_seq_hi_and_reserved = hexdec(bin2hex(substr($bits, 8, 2)));
    $clock_seq_hi_and_reserved = ($clock_seq_hi_and_reserved >> 2) | 0x8000;
    $node = bin2hex(substr($bits, 10, 6));

    return strtoupper(sprintf(
        '%08s-%04s-%04x-%04x-%012s',
        $time_low,
        $time_mid,
        $time_hi_and_version,
        $clock_seq_hi_and_reserved,
        $node
    ));
}

/**
 * JSON body mező, ha nincs, a $_POST azonos kulcsa. Nem string érték üres.
 * A php://input-ot kérésenként egyszer olvassa.
 */
function request_field(string $key): string
{
    static $json = null;
    static $loaded = false;
    if (!$loaded) {
        $loaded = true;
        $raw = file_get_contents('php://input');
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        $json = is_array($decoded) ? $decoded : null;
    }
    $value = null;
    if (is_array($json) && array_key_exists($key, $json)) {
        $value = $json[$key];
    } elseif (isset($_POST[$key])) {
        $value = $_POST[$key];
    }
    if (!is_string($value)) {
        return '';
    }
    return trim($value);
}

/**
 * Regisztrációs fotó méretellenőrzése. null = rendben.
 */
function reg_photo_problem(int $width, int $height): ?string
{
    if ($width < 1 || $height < 1) {
        return 'A fotó formátuma nem támogatott';
    }
    if ($width * $height > 40 * 1024 * 1024) {
        return 'A fotó túl nagy';
    }
    if ($width < 650 || $height < 867) {
        return 'A fotó túl kicsi';
    }
    return null;
}

/**
 * Kivágott kép méretellenőrzése. A 650×867 minimum csak az eredeti feltöltésre vonatkozik.
 */
function reg_photo_crop_problem(int $width, int $height): ?string
{
    if ($width < 1 || $height < 1) {
        return 'A fotó formátuma nem támogatott';
    }
    if ($width * $height > 40 * 1024 * 1024) {
        return 'A fotó túl nagy';
    }
    return null;
}

/**
 * Elfogadott állókép-formátum. null = mehet JPEG-be. A WebP és az AVIF csak GD-vel.
 */
function reg_photo_format_error(int $type, ?bool $webp = null, ?bool $avif = null): ?string
{
    $webpOk = $webp ?? function_exists('imagecreatefromwebp');
    $avifOk = $avif ?? function_exists('imagecreatefromavif');
    $webpType = defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : 18;
    $avifType = defined('IMAGETYPE_AVIF') ? IMAGETYPE_AVIF : 19;
    $bmpType = defined('IMAGETYPE_BMP') ? IMAGETYPE_BMP : 6;

    if ($type === IMAGETYPE_JPEG) {
        return null;
    }
    if ($type === IMAGETYPE_PNG) {
        return function_exists('imagecreatefrompng') ? null : 'A PNG formátum ezen a szerveren nem támogatott';
    }
    if ($type === IMAGETYPE_GIF) {
        return function_exists('imagecreatefromgif') ? null : 'A GIF formátum ezen a szerveren nem támogatott';
    }
    if ($type === $bmpType) {
        return function_exists('imagecreatefrombmp') ? null : 'A BMP formátum ezen a szerveren nem támogatott';
    }
    if ($type === $webpType) {
        return $webpOk ? null : 'A WebP formátum ezen a szerveren nem támogatott';
    }
    if ($type === $avifType) {
        return $avifOk ? null : 'Az AVIF formátum ezen a szerveren nem támogatott';
    }
    return 'A fotó formátuma nem támogatott';
}

/**
 * Ha a getimagesize nem ismeri a fájlt, a fejlécből WebP vagy AVIF hiányt jelez.
 */
function reg_photo_unreadable_error(string $head, ?bool $webp = null, ?bool $avif = null): string
{
    $webpOk = $webp ?? function_exists('imagecreatefromwebp');
    $avifOk = $avif ?? function_exists('imagecreatefromavif');
    $box = substr($head, 0, 64);
    if (strlen($head) >= 12 && str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP' && !$webpOk) {
        return 'A WebP formátum ezen a szerveren nem támogatott';
    }
    if (str_contains($box, 'ftyp') && (str_contains($box, 'avif') || str_contains($box, 'avis')) && !$avifOk) {
        return 'Az AVIF formátum ezen a szerveren nem támogatott';
    }
    return 'A fotó formátuma nem támogatott';
}

/**
 * Animált GIF, APNG, animált WebP vagy AVIF. Ezekből nem készül JPEG.
 */
function reg_photo_bytes_animated(string $bytes): bool
{
    if (str_starts_with($bytes, 'GIF87a') || str_starts_with($bytes, 'GIF89a')) {
        return substr_count($bytes, "\x21\xF9\x04") > 1;
    }
    if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
        return str_contains($bytes, 'acTL');
    }
    if (strlen($bytes) >= 12 && str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
        return str_contains($bytes, 'ANIM') || str_contains($bytes, 'ANMF');
    }
    $box = substr($bytes, 0, 64);
    return str_contains($box, 'ftyp') && str_contains($box, 'avis');
}

function reg_photo_file_animated(string $path): bool
{
    $bytes = file_get_contents($path);
    if (!is_string($bytes)) {
        return false;
    }
    return reg_photo_bytes_animated($bytes);
}

/**
 * PNG, GIF, BMP, WebP vagy AVIF állóképből JPEG. Az átlátszó rész fehér lesz.
 */
function reg_photo_convert_to_jpeg(string $src, string $dest, int $type): bool
{
    if (!function_exists('imagejpeg')) {
        app_log('reg_photo_upload', 'gd jpeg missing');
        return false;
    }
    $webpType = defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : 18;
    $avifType = defined('IMAGETYPE_AVIF') ? IMAGETYPE_AVIF : 19;
    $bmpType = defined('IMAGETYPE_BMP') ? IMAGETYPE_BMP : 6;
    $image = false;
    if ($type === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) {
        $image = @imagecreatefrompng($src);
    } elseif ($type === IMAGETYPE_GIF && function_exists('imagecreatefromgif')) {
        $image = @imagecreatefromgif($src);
    } elseif ($type === $bmpType && function_exists('imagecreatefrombmp')) {
        $image = @imagecreatefrombmp($src);
    } elseif ($type === $webpType && function_exists('imagecreatefromwebp')) {
        $image = @imagecreatefromwebp($src);
    } elseif ($type === $avifType && function_exists('imagecreatefromavif')) {
        $image = @imagecreatefromavif($src);
    }
    if ($image === false) {
        app_log('reg_photo_upload', 'convert read failed type=' . $type);
        return false;
    }
    $width = imagesx($image);
    $height = imagesy($image);
    $flat = imagecreatetruecolor($width, $height);
    if ($flat === false) {
        imagedestroy($image);
        return false;
    }
    $white = imagecolorallocate($flat, 255, 255, 255);
    imagefilledrectangle($flat, 0, 0, $width, $height, $white);
    imagealphablending($flat, true);
    imagecopy($flat, $image, 0, 0, 0, 0, $width, $height);
    imagedestroy($image);
    $ok = @imagejpeg($flat, $dest, 95);
    imagedestroy($flat);
    if (!$ok) {
        app_log('reg_photo_upload', 'convert write failed');
    }
    return $ok;
}

/**
 * Félbeszakadt feltöltés. true = ismert kép, a tároló a vége előtt megszakad.
 * Ismeretlen vagy olvashatatlan fájlnál false.
 */
function image_file_is_truncated(string $path): bool
{
    $bytes = @file_get_contents($path);
    if (!is_string($bytes) || $bytes === '') {
        return false;
    }
    if (isset($bytes[1]) && $bytes[0] === "\xFF" && $bytes[1] === "\xD8") {
        return !jpeg_file_is_complete($bytes);
    }
    if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
        return !png_file_is_complete($bytes);
    }
    if (str_starts_with($bytes, 'GIF87a') || str_starts_with($bytes, 'GIF89a')) {
        return !gif_file_is_complete($bytes);
    }
    if (strlen($bytes) >= 12 && str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
        return !webp_file_is_complete($bytes);
    }
    if (str_starts_with($bytes, 'BM')) {
        return !bmp_file_is_complete($bytes);
    }
    if (avif_file_is_brand($bytes)) {
        return !isobmff_file_is_complete($bytes);
    }
    return false;
}

/**
 * JPEG: a SOI után a markerek végig megvannak, és van EOI (FF D9).
 * Az EXIF-bélyeg az APP szegmensben ül, a hossza miatt átugorjuk.
 */
function jpeg_file_is_complete(string $bytes): bool
{
    $n = strlen($bytes);
    if ($n < 4) {
        return false;
    }
    $i = 2;
    while ($i < $n) {
        if ($bytes[$i] !== "\xFF") {
            return false;
        }
        while ($i < $n && $bytes[$i] === "\xFF") {
            $i++;
        }
        if ($i >= $n) {
            return false;
        }
        $marker = ord($bytes[$i]);
        $i++;
        if ($marker === 0xD9) {
            return true;
        }
        if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD8)) {
            continue;
        }
        if ($marker === 0x00 || $i + 2 > $n) {
            return false;
        }
        $segLen = (ord($bytes[$i]) << 8) | ord($bytes[$i + 1]);
        if ($segLen < 2 || $i + $segLen > $n) {
            return false;
        }
        $i += $segLen;
        if ($marker !== 0xDA) {
            continue;
        }
        while ($i < $n) {
            if ($bytes[$i] !== "\xFF") {
                $i++;
                continue;
            }
            $j = $i + 1;
            while ($j < $n && $bytes[$j] === "\xFF") {
                $j++;
            }
            if ($j >= $n) {
                return false;
            }
            $next = ord($bytes[$j]);
            if ($next === 0x00 || ($next >= 0xD0 && $next <= 0xD7)) {
                $i = $j + 1;
                continue;
            }
            break;
        }
    }
    return false;
}

function png_file_is_complete(string $bytes): bool
{
    $n = strlen($bytes);
    $i = 8;
    while ($i + 12 <= $n) {
        $len = unpack('N', substr($bytes, $i, 4))[1];
        $type = substr($bytes, $i + 4, 4);
        if ($i + 12 + $len > $n) {
            return false;
        }
        $i += 12 + $len;
        if ($type === 'IEND') {
            return true;
        }
    }
    return false;
}

function gif_file_is_complete(string $bytes): bool
{
    $n = strlen($bytes);
    if ($n < 13) {
        return false;
    }
    $i = 13;
    if ((ord($bytes[10]) & 0x80) !== 0) {
        $gct = 3 * (1 << ((ord($bytes[10]) & 0x07) + 1));
        if ($i + $gct > $n) {
            return false;
        }
        $i += $gct;
    }
    while ($i < $n) {
        $sep = ord($bytes[$i]);
        $i++;
        if ($sep === 0x3B) {
            return true;
        }
        if ($sep === 0x21) {
            if ($i >= $n || !gif_skip_subblocks($bytes, $i, $n)) {
                return false;
            }
            continue;
        }
        if ($sep === 0x2C) {
            if ($i + 9 > $n) {
                return false;
            }
            $packed = ord($bytes[$i + 8]);
            $i += 9;
            if (($packed & 0x80) !== 0) {
                $lct = 3 * (1 << (($packed & 0x07) + 1));
                if ($i + $lct > $n) {
                    return false;
                }
                $i += $lct;
            }
            if ($i >= $n || !gif_skip_subblocks($bytes, $i, $n)) {
                return false;
            }
            continue;
        }
        return false;
    }
    return false;
}

/**
 * Az első bájt a kiterjesztés címkéje vagy az LZW-kódméret, utána méret-prefixelt blokkok.
 */
function gif_skip_subblocks(string $bytes, int &$i, int $n): bool
{
    if ($i >= $n) {
        return false;
    }
    $i++;
    while (true) {
        if ($i >= $n) {
            return false;
        }
        $size = ord($bytes[$i]);
        $i++;
        if ($size === 0) {
            return true;
        }
        if ($i + $size > $n) {
            return false;
        }
        $i += $size;
    }
}

function webp_file_is_complete(string $bytes): bool
{
    $n = strlen($bytes);
    $declared = unpack('V', substr($bytes, 4, 4))[1];
    if ($n < $declared + 8) {
        return false;
    }
    $i = 12;
    $end = 8 + $declared;
    while ($i + 8 <= $end) {
        $size = unpack('V', substr($bytes, $i + 4, 4))[1];
        $payloadEnd = $i + 8 + $size;
        if ($payloadEnd > $n) {
            return false;
        }
        $padded = $payloadEnd + ($size & 1);
        $i = $padded <= $n ? $padded : $payloadEnd;
    }
    return true;
}

function bmp_file_is_complete(string $bytes): bool
{
    $n = strlen($bytes);
    if ($n < 26) {
        return false;
    }
    $off = unpack('V', substr($bytes, 10, 4))[1];
    $dib = unpack('V', substr($bytes, 14, 4))[1];
    if ($off < 14 || $off > $n) {
        return false;
    }
    if ($dib === 12) {
        $width = unpack('v', substr($bytes, 18, 2))[1];
        $height = unpack('v', substr($bytes, 20, 2))[1];
        $bpp = unpack('v', substr($bytes, 24, 2))[1];
        $compression = 0;
        $imageSize = 0;
    } elseif ($n >= 34 && $dib >= 16) {
        $width = unpack('V', substr($bytes, 18, 4))[1];
        $heightRaw = unpack('V', substr($bytes, 22, 4))[1];
        $height = $heightRaw > 0x7FFFFFFF ? (0x100000000 - $heightRaw) : $heightRaw;
        $bpp = unpack('v', substr($bytes, 28, 2))[1];
        $compression = unpack('V', substr($bytes, 30, 4))[1];
        $imageSize = $n >= 38 ? unpack('V', substr($bytes, 34, 4))[1] : 0;
    } else {
        return false;
    }
    if ($width < 1 || $height < 1 || $bpp < 1) {
        return false;
    }
    if ($compression === 1 || $compression === 2) {
        return $imageSize > 0 && $n >= $off + $imageSize;
    }
    $row = intdiv($bpp * $width + 31, 32) * 4;
    return $n >= $off + $row * $height;
}

function avif_file_is_brand(string $bytes): bool
{
    if (strlen($bytes) < 16 || substr($bytes, 4, 4) !== 'ftyp') {
        return false;
    }
    $box = substr($bytes, 0, 64);
    return str_contains($box, 'avif') || str_contains($box, 'avis');
}

/**
 * ISO BMFF. A 0 méretű doboz a fájl végéig tart; ilyen mdatnál a csonkítás nem látszik.
 */
function isobmff_file_is_complete(string $bytes): bool
{
    $n = strlen($bytes);
    $i = 0;
    $boxes = 0;
    while ($i + 8 <= $n) {
        $size32 = unpack('N', substr($bytes, $i, 4))[1];
        $header = 8;
        $size = $size32;
        if ($size32 === 1) {
            if ($i + 16 > $n) {
                return false;
            }
            $hi = unpack('N', substr($bytes, $i + 8, 4))[1];
            $lo = unpack('N', substr($bytes, $i + 12, 4))[1];
            $size = $hi * 4294967296 + $lo;
            $header = 16;
        } elseif ($size32 === 0) {
            return $boxes > 0;
        }
        if ($size < $header || $i + $size > $n) {
            return false;
        }
        $i += $size;
        $boxes++;
    }
    return $boxes > 0 && ($n - $i) < 8;
}

/**
 * Feltöltött kép ellenőrzése. null = JPEG-ként menthető. $minSize a 650×867 szabály.
 */
function reg_photo_source_error(string $path, bool $minSize): ?string
{
    if (image_file_is_truncated($path)) {
        return 'A fotó nem teljes';
    }
    if (reg_photo_file_animated($path)) {
        return 'Animált kép nem tölthető fel';
    }
    $head = file_get_contents($path, false, null, 0, 64);
    $info = @getimagesize($path);
    if (!is_array($info)) {
        return reg_photo_unreadable_error(is_string($head) ? $head : '');
    }
    $format = reg_photo_format_error((int) $info[2]);
    if ($format !== null) {
        return $format;
    }
    if ($minSize) {
        return reg_photo_problem((int) $info[0], (int) $info[1]);
    }
    return reg_photo_crop_problem((int) $info[0], (int) $info[1]);
}

/**
 * A regisztrációs temp fotó publikus címe: SITE_URL/photos/reg_temp/{fájl}.
 */
function reg_photo_temp_url(string $filename): string
{
    return rtrim(SITE_URL, '/') . '/' . trim(PHOTO_URL, '/') . '/reg_temp/' . $filename;
}

/**
 * Temp fájlnév. $thumbWidth null = a kivágott kép, különben 120, 250 vagy 400.
 */
function reg_photo_temp_name_ok(string $filename, ?string $thumbWidth = null): bool
{
    if ($thumbWidth === null) {
        if (preg_match('/^[A-Za-z0-9,-]+_[a-f0-9]{32}_final\.jpg$/', $filename) === 1) {
            return true;
        }
        return preg_match('/^[A-Za-z0-9,-]+_[a-f0-9]+\.jpg$/', $filename) === 1;
    }
    if ($thumbWidth !== '120' && $thumbWidth !== '250' && $thumbWidth !== '400') {
        return false;
    }
    if (preg_match('/^[A-Za-z0-9,-]+_[a-f0-9]{32}_final_thumb' . $thumbWidth . '\.jpg$/', $filename) === 1) {
        return true;
    }
    return preg_match('/^[A-Za-z0-9,-]+_[a-f0-9]+_thumb' . $thumbWidth . '\.jpg$/', $filename) === 1;
}

/**
 * Temp előtag: session id és md5(microtime()), a régi feltöltő szerint.
 */
function reg_photo_temp_prefix(string $sid): string
{
    return $sid . '_' . md5(microtime());
}

/**
 * Fix szélesség, arányos magasság. A célnál keskenyebb képet felméretezi.
 * @return array{0:int,1:int}
 */
function reg_photo_thumb_size(int $width, int $height, int $targetWidth): array
{
    if ($width < 1 || $height < 1 || $targetWidth < 1) {
        return array(0, 0);
    }
    return array($targetWidth, max(1, (int) round($height * $targetWidth / $width)));
}

/**
 * A _thumb120 befogadó kerete. A fájlnévben a 120 a magasság, a szélesség 90.
 * @return array{0:int,1:int}
 */
function reg_photo_thumb120_box(): array
{
    return array(90, 120);
}

/**
 * A kép mindkét éle a keretbe fér.
 */
function reg_photo_fits_box(int $width, int $height, int $maxWidth, int $maxHeight): bool
{
    return $width >= 1 && $height >= 1 && $width <= $maxWidth && $height <= $maxHeight;
}

/**
 * A keretbe illesztett méret. A szűkebb él a kerethez ér, a kisebb képet fel is nagyítja.
 * @return array{0:int,1:int}
 */
function reg_photo_box_size(int $width, int $height, int $maxWidth, int $maxHeight): array
{
    if ($width < 1 || $height < 1 || $maxWidth < 1 || $maxHeight < 1) {
        return array(0, 0);
    }
    if ($height * $maxWidth <= $width * $maxHeight) {
        $targetWidth = $maxWidth;
        $targetHeight = max(1, (int) round($height * $maxWidth / $width));
        if ($targetHeight > $maxHeight) {
            $targetHeight = $maxHeight;
        }
        return array($targetWidth, $targetHeight);
    }
    $targetHeight = $maxHeight;
    $targetWidth = max(1, (int) round($width * $maxHeight / $height));
    if ($targetWidth > $maxWidth) {
        $targetWidth = $maxWidth;
    }
    return array($targetWidth, $targetHeight);
}

/**
 * JPEG a megadott képpontméretre, 95-ös minőséggel.
 */
function reg_photo_write_scaled_jpeg(string $src, string $dest, int $targetWidth, int $targetHeight, string $channel = 'reg_photo_crop'): bool
{
    if (!function_exists('imagecreatefromjpeg') || !function_exists('imagejpeg')) {
        app_log($channel, 'gd missing');
        return false;
    }
    if ($targetWidth < 1 || $targetHeight < 1) {
        return false;
    }
    $info = @getimagesize($src);
    if (!is_array($info) || (int) $info[2] !== IMAGETYPE_JPEG) {
        app_log($channel, 'thumb source not jpeg');
        return false;
    }
    $image = @imagecreatefromjpeg($src);
    if ($image === false) {
        app_log($channel, 'thumb read failed');
        return false;
    }
    $thumb = imagecreatetruecolor($targetWidth, $targetHeight);
    if ($thumb === false) {
        imagedestroy($image);
        return false;
    }
    imagecopyresampled($thumb, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, (int) $info[0], (int) $info[1]);
    $ok = @imagejpeg($thumb, $dest, 95);
    imagedestroy($thumb);
    imagedestroy($image);
    if (!$ok) {
        app_log($channel, 'thumb write failed ' . $targetWidth . 'x' . $targetHeight);
    }
    return $ok;
}

/**
 * JPEG bélyegkép a megadott szélességre, 95-ös minőséggel. A magasság arányos marad.
 */
function reg_photo_write_width_thumb(string $src, string $dest, int $targetWidth): bool
{
    $info = @getimagesize($src);
    if (!is_array($info) || (int) $info[2] !== IMAGETYPE_JPEG) {
        app_log('reg_photo_crop', 'thumb source not jpeg');
        return false;
    }
    $size = reg_photo_thumb_size((int) $info[0], (int) $info[1], $targetWidth);
    return reg_photo_write_scaled_jpeg($src, $dest, $size[0], $size[1]);
}

/**
 * JPEG bélyegkép, ami a megadott keretbe fér. A kisebb képet fel is nagyítja.
 */
function reg_photo_write_box_thumb(string $src, string $dest, int $maxWidth, int $maxHeight, string $channel = 'reg_photo_crop'): bool
{
    $info = @getimagesize($src);
    if (!is_array($info) || (int) $info[2] !== IMAGETYPE_JPEG) {
        app_log($channel, 'thumb source not jpeg');
        return false;
    }
    $size = reg_photo_box_size((int) $info[0], (int) $info[1], $maxWidth, $maxHeight);
    return reg_photo_write_scaled_jpeg($src, $dest, $size[0], $size[1], $channel);
}

/**
 * Pontosan $canvasWidth × $canvasHeight JPEG. A forrás a keretbe fér, középen,
 * a kimaradó rész fehér. A forrás a nagy kép, nem a régi bélyeg.
 */
function reg_photo_write_padded_box(string $src, string $dest, int $canvasWidth, int $canvasHeight, string $channel = 'thumb120_refit'): bool
{
    if (!function_exists('imagecreatefromjpeg') || !function_exists('imagejpeg') || !function_exists('imagecreatetruecolor')) {
        app_log($channel, 'gd missing');
        return false;
    }
    if ($canvasWidth < 1 || $canvasHeight < 1) {
        return false;
    }
    $info = @getimagesize($src);
    if (!is_array($info) || (int) $info[2] !== IMAGETYPE_JPEG) {
        app_log($channel, 'thumb source not jpeg');
        return false;
    }
    $size = reg_photo_box_size((int) $info[0], (int) $info[1], $canvasWidth, $canvasHeight);
    if ($size[0] < 1 || $size[1] < 1 || $size[0] > $canvasWidth || $size[1] > $canvasHeight) {
        return false;
    }
    $image = @imagecreatefromjpeg($src);
    if ($image === false) {
        app_log($channel, 'thumb read failed');
        return false;
    }
    $canvas = imagecreatetruecolor($canvasWidth, $canvasHeight);
    if ($canvas === false) {
        imagedestroy($image);
        return false;
    }
    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefilledrectangle($canvas, 0, 0, $canvasWidth - 1, $canvasHeight - 1, $white);
    $x = intdiv($canvasWidth - $size[0], 2);
    $y = intdiv($canvasHeight - $size[1], 2);
    imagecopyresampled($canvas, $image, $x, $y, 0, 0, $size[0], $size[1], (int) $info[0], (int) $info[1]);
    $ok = @imagejpeg($canvas, $dest, 95);
    imagedestroy($canvas);
    imagedestroy($image);
    if (!$ok) {
        app_log($channel, 'thumb write failed ' . $canvasWidth . 'x' . $canvasHeight);
    }
    return $ok;
}

/**
 * Ha a kép szélesebb a plafonnál, a célméretet adja. Különben null: nincs nagyítás.
 * @return array{0:int,1:int}|null
 */
function reg_photo_capped_size(int $width, int $height, int $maxWidth): ?array
{
    if ($width < 1 || $height < 1 || $maxWidth < 1 || $width <= $maxWidth) {
        return null;
    }
    return reg_photo_thumb_size($width, $height, $maxWidth);
}

/**
 * A kivágott JPEG-ből bélyegképeket ír, majd a 1300 px-nél szélesebb fájlt leméretezi.
 * A _thumb120 a 90×120-as keretbe kerül. A 250 és a 400 fix szélesség, arányos magasság.
 * Hiba esetén törli a kész fájlokat.
 * @return array{120:string,250:string,400:string}|null
 */
function reg_photo_write_final_thumbs(string $dir, string $stem, string $croppedPath): ?array
{
    $thumbs = array();
    $written = array();
    $base = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR;
    $box120 = reg_photo_thumb120_box();
    foreach (array('120', '250', '400') as $width) {
        $name = $stem . '_thumb' . $width . '.jpg';
        $path = $base . $name;
        $ok = $width === '120'
            ? reg_photo_write_box_thumb($croppedPath, $path, $box120[0], $box120[1])
            : reg_photo_write_width_thumb($croppedPath, $path, (int) $width);
        if (!$ok) {
            foreach ($written as $old) {
                @unlink($old);
            }
            @unlink($croppedPath);
            return null;
        }
        $written[] = $path;
        $thumbs[$width] = $name;
    }

    $info = @getimagesize($croppedPath);
    $capped = is_array($info) ? reg_photo_capped_size((int) $info[0], (int) $info[1], 1300) : null;
    if ($capped === null) {
        return $thumbs;
    }

    $scaled = $croppedPath . '.1300.jpg';
    if (!reg_photo_write_width_thumb($croppedPath, $scaled, 1300)) {
        foreach ($written as $old) {
            @unlink($old);
        }
        @unlink($croppedPath);
        return null;
    }
    @unlink($croppedPath);
    if (!@rename($scaled, $croppedPath)) {
        foreach ($written as $old) {
            @unlink($old);
        }
        @unlink($scaled);
        return null;
    }
    return $thumbs;
}

/**
 * Email formai + MX ellenőrzés. A normanclassics.com domain MX nélkül is jó.
 */
function reg_email_is_valid(string $email): bool
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $at = strrpos($email, '@');
    if ($at === false) {
        return false;
    }
    $domain = substr($email, $at + 1);
    if (strcasecmp($domain, 'normanclassics.com') === 0) {
        return true;
    }
    return @checkdnsrr($domain, 'MX');
}

/**
 * A legacy reg_check_email szöveges tiltásai, a régi sorrendben.
 * null = egyik szabály sem talált. A 409 a gmail.hu figyelmeztetés.
 *
 * @return array{status: int, error: string}|null
 */
function reg_email_text_rule(string $email): ?array
{
    $rules = array(
        array('fremail', 400, 'Freemail cím nem használható'),
        array('freamail', 400, 'Freemail cím nem használható'),
        array('citrommail', 400, 'Citromail cím nem használható'),
        array('ciromail', 400, 'Citromail cím nem használható'),
        array('cirtomail', 400, 'Citromail cím nem használható'),
        array('gmail.hu', 409, 'A cím gmail.hu végződésű, ellenőrizd'),
        array('qmail', 400, 'Érvénytelen Gmail cím'),
        array('g-mail', 400, 'Érvénytelen Gmail cím'),
        array('.nu', 400, 'Ez a domain nem fogadható el'),
        array('www.', 400, 'Az email cím nem tartalmazhat www.-t'),
        array(',', 400, 'Az email cím nem tartalmazhat vesszőt'),
        array('+', 400, 'Érvénytelen email cím'),
        array(' ', 400, 'Érvénytelen email cím'),
    );
    foreach ($rules as $rule) {
        if (stripos($email, $rule[0]) !== false) {
            return array('status' => $rule[1], 'error' => $rule[2]);
        }
    }
    return null;
}

/**
 * A parom hírlevél-sablon kitöltése. Az előfizetés-blokk kikerül.
 * A leiratkozó mondat bent marad, href nélkül.
 * TODO: ###elofizeteslink1-4### és ###leiratkozaslink### URL később.
 */
function render_parom_email(string $subject, string $bodyHtml): string
{
    $path = __DIR__ . '/templates/ducitars-email-hirlevel.html';
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        app_log('mail', 'email template missing');
        return '';
    }
    $html = from_db_charset($raw);
    $greeting = trim(str_replace(HEAD_TITLE . ' -', '', $subject));
    $html = str_replace(
        '<!-- megszolitas -->',
        htmlspecialchars($greeting, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        $html
    );
    $html = str_replace('<!-- szoveg -->', $bodyHtml, $html);
    $stripped = preg_replace('/<!-- pricing row-->.*?<!-- footer row-->/is', '<!-- footer row-->', $html);
    if (is_string($stripped)) {
        $html = $stripped;
    }
    $unlinked = preg_replace(
        '/<a\s+href="###leiratkozaslink###"[^>]*>(.*?)<\/a>/is',
        '$1',
        $html
    );
    if (is_string($unlinked)) {
        $html = $unlinked;
    }
    return $html;
}

/**
 * Teszt helyettesítheti a tényleges küldést. Argumentum nélkül a mostani
 * helyettesítőt adja vissza; callable vagy null felülírja.
 */
function site_mail_transport_override(?callable $fn = null): ?callable
{
    static $override = null;
    if (func_num_args() > 0) {
        $override = $fn;
    }
    return $override;
}

/** Citromail és vipmail a legacy szerint nem mehet SES-re. */
function site_mail_force_local(string $to): bool
{
    $to = strtolower($to);
    return str_ends_with($to, '@citromail.hu') || str_ends_with($to, '@vipmail.hu');
}

function site_mail_ses_ready(): bool
{
    return AMAZON_SES_SMTP_SERVER !== ''
        && AMAZON_SES_USERNAME !== ''
        && AMAZON_SES_PW !== ''
        && ctype_digit(AMAZON_SES_SMTP_PORT)
        && (int) AMAZON_SES_SMTP_PORT > 0;
}

/**
 * Egy kézbesítési próba. $ses true: Amazon SES SMTP. false: a PHP mail().
 * $from üres: NOREPLY_MAIL_ADDRESS, boríték nélkül. Külön feladónál a From és
 * a boríték is az; ha a sendmail a -f borítékot eldobja, boríték nélkül
 * még egyszer elmegy. A helyettesítő (teszt) alatt nem töltődik be a PHPMailer.
 */
function site_mail_delivery(
    string $to,
    string $subject,
    string $html,
    bool $ses,
    string $from = '',
    string $attachment = '',
    string $attachmentName = '',
    string $attachmentType = ''
): bool {
    $override = site_mail_transport_override();
    if ($override !== null) {
        return $override($to, $subject, $html, $ses);
    }
    if ($ses && !AMAZON_SES) {
        return false;
    }
    if ($ses && !site_mail_ses_ready()) {
        app_log('mail', 'ses config missing: ' . $to);
        return false;
    }

    $customFrom = trim($from);
    if (!filter_var($customFrom, FILTER_VALIDATE_EMAIL)) {
        $customFrom = '';
    }
    $fromAddress = $customFrom !== '' ? $customFrom : NOREPLY_MAIL_ADDRESS;
    $withEnvelope = $ses || $customFrom !== '';
    $error = '';
    if (site_mail_send_once($to, $subject, $html, $ses, $fromAddress, $withEnvelope, $error, $attachment, $attachmentName, $attachmentType)) {
        return true;
    }
    if (!$ses && $withEnvelope && site_mail_send_once($to, $subject, $html, false, $fromAddress, false, $error, $attachment, $attachmentName, $attachmentType)) {
        return true;
    }
    app_log('mail', ($ses ? 'ses' : 'local') . ' fail: ' . $to . ($error !== '' ? ' ' . $error : ''));
    return false;
}

function site_mail_send_once(
    string $to,
    string $subject,
    string $html,
    bool $ses,
    string $fromAddress,
    bool $envelope,
    string &$error,
    string $attachment = '',
    string $attachmentName = '',
    string $attachmentType = ''
): bool {
    try {
        require_once __DIR__ . '/lib/PHPMailer/src/Exception.php';
        require_once __DIR__ . '/lib/PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/lib/PHPMailer/src/SMTP.php';

        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        if ($ses) {
            $mail->isSMTP();
            $mail->Host = AMAZON_SES_SMTP_SERVER;
            $mail->SMTPAuth = true;
            $mail->Username = AMAZON_SES_USERNAME;
            $mail->Password = AMAZON_SES_PW;
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = (int) AMAZON_SES_SMTP_PORT;
        } else {
            $mail->isMail();
        }
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($fromAddress, $fromAddress === NOREPLY_MAIL_ADDRESS ? HEAD_TITLE : $fromAddress, $envelope);
        $mail->addAddress($to);
        if ($envelope) {
            $mail->Sender = $fromAddress;
        }
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        if ($attachment !== '') {
            $name = $attachmentName !== '' ? $attachmentName : 'csatolmany.bin';
            $type = $attachmentType !== '' ? $attachmentType : 'application/octet-stream';
            $mail->addStringAttachment($attachment, $name, PHPMailer\PHPMailer\PHPMailer::ENCODING_BASE64, $type);
        }
        $mail->AltBody = trim(html_entity_decode(strip_tags(str_replace(
            array('<br>', '<br/>', '<br />'),
            "\n",
            $html
        )), ENT_QUOTES, 'UTF-8'));
        return $mail->send();
    } catch (Throwable $e) {
        $error = $e->getMessage();
        return false;
    }
}

/**
 * Hibernált tag visszatérésekor kimenő levél. A link az adatlap,
 * belépési adatok nélkül.
 *
 * @return array{subject: string, body: string}
 */
function hibernated_return_alert_mail(string $recipientName, string $returnedName, int $returnedMemberId): array
{
    $recipientName = trim(str_replace(array("\r", "\n"), ' ', $recipientName));
    $returnedName = trim(str_replace(array("\r", "\n"), ' ', $returnedName));
    $recipientHtml = htmlspecialchars($recipientName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $returnedHtml = htmlspecialchars($returnedName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $profileUrl = rtrim(SITE_URL, '/') . '/main.tars?' . http_build_query(array(
        'page' => 'member_data',
        'member_id' => $returnedMemberId,
        'utm_source' => 'hibernaltvisszateres',
        'utm_medium' => 'email',
        'utm_campaign' => SESS_SKIN,
        'utm_content' => 'level',
    ), '', '&', PHP_QUERY_RFC3986);
    $profileHref = htmlspecialchars($profileUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $siteHref = htmlspecialchars(rtrim(SITE_URL, '/'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $titleHtml = htmlspecialchars(HEAD_TITLE, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    return array(
        'subject' => HEAD_TITLE . ' - ' . $returnedName . ' újra társat keres',
        'body' => 'Kedves ' . $recipientHtml . '!<br><br>'
            . 'Jó hírünk van számodra! Korábban érdeklődtél ' . $returnedHtml
            . ' iránt, aki akkor hibernált tagunk volt, de most ismét aktuálissá vált számára a társkeresés. '
            . 'Ha szeretnél kapcsolatba lépni vele, <a href="' . $profileHref . '">kattints ide és tekintsd meg ismét az adatlapját</a>, és írj neki!<br><br>'
            . 'Üdvözlettel:<br><a href="' . $siteHref . '">' . $titleHtml . '</a>',
    );
}

/**
 * HTML levél a parom sablonban. $useSes alapból false (helyi sendmail).
 * AMAZON_SES=false mellett a SES ág kimarad akkor is, ha a hívó kéri.
 * Ha a SES-t kérik és az nem megy, ugyanaz a levél a helyi ágon próbálkozik.
 * Siker: true. Mindkét ág sikertelen, vagy nincs sablon: false.
 */
function send_site_mail(
    string $to,
    string $subject,
    string $innerHtml,
    bool $useSes = false,
    string $from = '',
    string $attachment = '',
    string $attachmentName = '',
    string $attachmentType = ''
): bool
{
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        app_log('mail', 'invalid recipient');
        return false;
    }
    $html = render_parom_email($subject, $innerHtml);
    if ($html === '') {
        return false;
    }
    if ($useSes && AMAZON_SES && !site_mail_force_local($to)) {
        if (site_mail_delivery($to, $subject, $html, true, $from, $attachment, $attachmentName, $attachmentType)) {
            return true;
        }
        app_log('mail', 'ses fail, local fallback: ' . $to);
    }
    return site_mail_delivery($to, $subject, $html, false, $from, $attachment, $attachmentName, $attachmentType);
}

require_once __DIR__ . '/lib/ga4.php';
