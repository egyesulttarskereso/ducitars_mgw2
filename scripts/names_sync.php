<?php
/**
 * Karbantartás, nem API. A names tábla másolata, majd a hivatalos
 * anyakönyvezhető utónevek és a becézések összevetése.
 *
 * Forrás, csak olvasható:
 * - férfi: https://file.nytud.hu/osszesffi.txt
 * - női:   https://file.nytud.hu/osszesnoi.txt
 *   (HUN-REN Nyelvtudományi Kutatóközpont, 2025. július 31., a 10/2025. KIM rendelet jegyzéke)
 * - becézés: http://corpus.nytud.hu/utonevportal/html/bec_{név}.html
 *   A lap akkor igazol, ha a becézés mező pontosan ez a név, és legalább
 *   egy másik utónévhez van kötve.
 *
 * Csak a names és a names_* táblákba ír. A másolat names_backup_ÉÉÉÉHHNN.
 * A változásnapló names_changed_ÉÉÉÉHHNN, plusz action mező:
 * added (új hivatalos név), modified (nem vagy írásmód), deleted
 * (nem utónév alakú sor). A gender=misc kézi név vagy becézés: ha a
 * portál nem igazolja a becézést, a kézi név megmarad. Hivatalos név
 * misc helyett male vagy female lesz. Ami nincs a jegyzékben, de
 * szabályos név, és nem igazolt becézés, az is megmarad.
 * A names egyedi indexe a latin2 bájtot latin1_swedish_ci szerint nézi:
 * az Árkád és az Arkád egy sor. Ilyen párból a meglévő írásmód marad.
 *
 * Indítás: /admin, a Karbantartás blokk „Utónevek (names)” gombja.
 * A dátum mindig a mai Europe/Budapest nap. Ugyanazon a napon a második
 * futás nem készít új names_backup táblát, a meglévőt hagyja.
 * CLI, írás nélkül: php scripts/names_sync.php --check
 */

const NAMES_SYNC_MALE_URL = 'https://file.nytud.hu/osszesffi.txt';
const NAMES_SYNC_FEMALE_URL = 'https://file.nytud.hu/osszesnoi.txt';
const NAMES_SYNC_DIMINUTIVE_URL = 'http://corpus.nytud.hu/utonevportal/html/bec_';

/**
 * names_backup_ÉÉÉÉHHNN. A dátum nyolc számjegy.
 */
function names_sync_backup_table(string $ymd): string
{
    if (preg_match('/^[0-9]{8}$/', $ymd) !== 1) {
        throw new InvalidArgumentException('ervenytelen datum');
    }
    return 'names_backup_' . $ymd;
}

/**
 * names_changed_ÉÉÉÉHHNN. A dátum nyolc számjegy.
 */
function names_sync_changed_table(string $ymd): string
{
    if (preg_match('/^[0-9]{8}$/', $ymd) !== 1) {
        throw new InvalidArgumentException('ervenytelen datum');
    }
    return 'names_changed_' . $ymd;
}

/**
 * A futás napja. Nem paraméter: mindig a budapesti naptári nap.
 */
function names_sync_today(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Ymd');
}

/**
 * Új másolat csak üres (még nem létező sorú) táblába kerül.
 * Aznapi második futásnál a tábla már töltve van, azt nem írjuk felül.
 */
function names_sync_should_copy_backup(int $existingRows): bool
{
    return $existingRows === 0;
}

/**
 * A táblanév csak a két várt minta egyike lehet.
 */
function names_sync_table_ok(string $table): bool
{
    return preg_match('/^names_backup_[0-9]{8}$/', $table) === 1
        || preg_match('/^names_changed_[0-9]{8}$/', $table) === 1;
}

function names_sync_create_backup_sql(string $table): string
{
    if (!names_sync_table_ok($table) || !str_starts_with($table, 'names_backup')) {
        throw new InvalidArgumentException('ervenytelen backup tabla');
    }
    return 'CREATE TABLE IF NOT EXISTS `' . $table . '` ('
        . "`name` varchar(255) NOT NULL DEFAULT '',"
        . " `gender` enum('male','female','misc') NOT NULL DEFAULT 'male',"
        . ' UNIQUE KEY `name` (`name`),'
        . ' KEY `gender` (`gender`)'
        . ') ENGINE=MyISAM DEFAULT CHARSET=latin1';
}

function names_sync_create_changed_sql(string $table): string
{
    if (!names_sync_table_ok($table) || !str_starts_with($table, 'names_changed_')) {
        throw new InvalidArgumentException('ervenytelen changed tabla');
    }
    return 'CREATE TABLE IF NOT EXISTS `' . $table . '` ('
        . "`name` varchar(255) NOT NULL DEFAULT '',"
        . " `gender` enum('male','female','misc') NOT NULL DEFAULT 'male',"
        . " `action` enum('added','deleted','modified') NOT NULL,"
        . ' UNIQUE KEY `name` (`name`),'
        . ' KEY `gender` (`gender`)'
        . ') ENGINE=MyISAM DEFAULT CHARSET=latin1';
}

function names_sync_copy_sql(string $table): string
{
    if (!names_sync_table_ok($table) || !str_starts_with($table, 'names_backup')) {
        throw new InvalidArgumentException('ervenytelen backup tabla');
    }
    return 'INSERT INTO `' . $table . '` (`name`, `gender`) SELECT `name`, `gender` FROM `names`';
}

/**
 * Összehasonlító kulcs. A names egyedi indexe kis-nagybetűre érzéketlen.
 */
function names_sync_fold(string $name): string
{
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($name, 'UTF-8');
    }
    $upper = array(
        'Á' => 'á', 'Â' => 'â', 'Ä' => 'ä', 'Ă' => 'ă', 'Ą' => 'ą',
        'Ć' => 'ć', 'Ç' => 'ç', 'Č' => 'č', 'Ď' => 'ď', 'Đ' => 'đ',
        'É' => 'é', 'Ę' => 'ę', 'Ë' => 'ë', 'Ě' => 'ě', 'Í' => 'í',
        'Ĺ' => 'ĺ', 'Ľ' => 'ľ', 'Ł' => 'ł', 'Ń' => 'ń', 'Ň' => 'ň',
        'Ó' => 'ó', 'Ô' => 'ô', 'Ö' => 'ö', 'Ő' => 'ő', 'Ŕ' => 'ŕ',
        'Ř' => 'ř', 'Ś' => 'ś', 'Ş' => 'ş', 'Š' => 'š', 'Ţ' => 'ţ',
        'Ť' => 'ť', 'Ú' => 'ú', 'Ů' => 'ů', 'Ü' => 'ü', 'Ű' => 'ű',
        'Ý' => 'ý', 'Ź' => 'ź', 'Ż' => 'ż', 'Ž' => 'ž',
    );
    return strtolower(strtr($name, $upper));
}

/**
 * A latin1_swedish_ci súly, ahogy a MariaDB a latin1 bájtot rendezi.
 * A 0xC0–0xFF tartomány a szerver ctype-latin1 táblája.
 */
function names_sync_swedish_weight(int $byte): int
{
    static $high = array(
        65, 65, 65, 65, 92, 91, 92, 67, 69, 69, 69, 69, 73, 73, 73, 73,
        68, 78, 79, 79, 79, 79, 93, 215, 216, 85, 85, 85, 89, 89, 222, 223,
        65, 65, 65, 65, 92, 91, 92, 67, 69, 69, 69, 69, 73, 73, 73, 73,
        68, 78, 79, 79, 79, 79, 93, 247, 216, 85, 85, 85, 89, 89, 222, 255,
    );
    if ($byte >= 0xC0) {
        return $high[$byte - 0xC0];
    }
    if ($byte >= 0x61 && $byte <= 0x7A) {
        return $byte - 32;
    }
    return $byte;
}

/**
 * A names egyedi indexének kulcsa. A szöveg ISO-8859-2 bájtja latin1
 * swedish ci szerint esik egybe: Árkád és Arkád ugyanaz, Ödön és Odon nem.
 */
function names_sync_ci(string $name): string
{
    $latin = iconv('UTF-8', 'ISO-8859-2//IGNORE', $name);
    if (!is_string($latin)) {
        return '';
    }
    $key = '';
    $length = strlen($latin);
    for ($i = 0; $i < $length; $i++) {
        $weight = names_sync_swedish_weight(ord($latin[$i]));
        $key .= ($weight >= 65 && $weight <= 90) ? chr($weight + 32) : '{' . $weight . '}';
    }
    return $key;
}

/**
 * Kézileg felvett név még elfogadható alakja: betű, kötőjel, legalább két karakter.
 */
function names_sync_plausible(string $name): bool
{
    $length = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : iconv_strlen($name, 'UTF-8');
    return $length !== false
        && $length >= 2
        && $length <= 40
        && preg_match('/^\p{L}+(?:-\p{L}+){0,2}$/u', $name) === 1;
}

/**
 * A txt egy név soronként. A fejléc mondat kimarad.
 *
 * @return list<string>
 */
function names_sync_parse_official(string $text): array
{
    $names = array();
    foreach (preg_split('/\R/u', $text) ?: array() as $line) {
        $line = trim($line);
        if (preg_match('/^\p{L}{2,40}$/u', $line) !== 1) {
            continue;
        }
        $names[] = $line;
    }
    return $names;
}

/**
 * A letöltés a teljes 2025-ös jegyzék, István és Anna benne van, a két nem nem ütközik.
 *
 * @param list<string> $male
 * @param list<string> $female
 */
function names_sync_official_ok(array $male, array $female): bool
{
    $maleSet = array_fill_keys($male, true);
    $femaleSet = array_fill_keys($female, true);
    return count($male) >= 2000
        && count($female) >= 2600
        && isset($maleSet['István'], $femaleSet['Anna'])
        && array_intersect_key($maleSet, $femaleSet) === array();
}

/**
 * A becézés-lap törzse. Üres lista: ez a név nincs másik név becézéseként igazolva.
 *
 * @return list<string> az alapnevek
 */
function names_sync_parse_diminutive(string $body, string $expected): array
{
    if (stripos($body, 'iso-8859-2') !== false) {
        $converted = iconv('ISO-8859-2', 'UTF-8//IGNORE', $body);
        $body = $converted === false ? '' : $converted;
    }
    $body = html_entity_decode($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (preg_match('/<span class="bec">([^<]*)<\/span>/u', $body, $span) !== 1) {
        return array();
    }
    if (trim($span[1]) !== $expected) {
        return array();
    }
    if (preg_match_all('/<a href="[^"]+" class="nev_span">([^<]+)<\/a>/u', $body, $links) < 1) {
        return array();
    }
    $bases = array();
    $fold = names_sync_fold($expected);
    foreach ($links[1] as $base) {
        $base = trim($base);
        if ($base !== '' && names_sync_fold($base) !== $fold) {
            $bases[] = $base;
        }
    }
    return $bases;
}

/**
 * HTTP válaszból becézés. null: a lekérés nem bizonyít semmit (nem 200 és nem 404).
 *
 * @return list<string>|null
 */
function names_sync_diminutive_from_response(int $code, ?string $body, string $expected): ?array
{
    if ($code === 404) {
        return array();
    }
    if ($code !== 200 || $body === null) {
        return null;
    }
    return names_sync_parse_diminutive($body, $expected);
}

/**
 * @param list<array{name: string, gender: string}> $rows a tábla, UTF-8, nyers név
 * @param list<string> $male
 * @param list<string> $female
 * @param array<string, list<string>|null> $diminutives
 *   Kulcs a táblában lévő nyers név. null: a portál nem válaszolt.
 * @return list<array{name: string, where: string, gender: string, action: string}>
 */
function names_sync_plan(array $rows, array $male, array $female, array $diminutives): array
{
    $official = array();
    foreach ($male as $name) {
        $official[names_sync_ci($name)][] = array('name' => $name, 'gender' => 'male');
    }
    foreach ($female as $name) {
        $official[names_sync_ci($name)][] = array('name' => $name, 'gender' => 'female');
    }

    $existing = array();
    $changes = array();
    foreach ($rows as $row) {
        $raw = (string) $row['name'];
        $gender = (string) $row['gender'];
        $trimmed = trim($raw);
        if (!names_sync_plausible($trimmed) || ($gender !== 'male' && $gender !== 'female' && $gender !== 'misc')) {
            $changes[] = array(
                'name' => $raw,
                'where' => $raw,
                'gender' => $gender === 'female' || $gender === 'misc' ? $gender : 'male',
                'action' => 'deleted',
            );
            continue;
        }
        $ci = names_sync_ci($trimmed);
        if (isset($existing[$ci])) {
            $changes[] = array(
                'name' => $raw,
                'where' => $raw,
                'gender' => $gender,
                'action' => 'deleted',
            );
            continue;
        }
        $existing[$ci] = array(
            'name' => $trimmed,
            'where' => $raw,
            'gender' => $gender,
        );
    }

    foreach ($official as $ci => $spellings) {
        $chosen = names_sync_official_spelling($spellings, $existing[$ci]['name'] ?? null);
        if (!isset($existing[$ci])) {
            $changes[] = array(
                'name' => $chosen['name'],
                'where' => '',
                'gender' => $chosen['gender'],
                'action' => 'added',
            );
            continue;
        }
        $row = $existing[$ci];
        if ($row['name'] !== $chosen['name'] || $row['gender'] !== $chosen['gender']) {
            $changes[] = array(
                'name' => $chosen['name'],
                'where' => $row['where'],
                'gender' => $chosen['gender'],
                'action' => 'modified',
            );
        }
    }

    foreach ($existing as $ci => $row) {
        if (isset($official[$ci])) {
            continue;
        }
        $gender = $row['gender'];
        if ($gender !== 'misc') {
            $bases = $diminutives[$row['name']] ?? null;
            if (is_array($bases) && $bases !== array()) {
                $gender = 'misc';
            }
        }
        if ($gender === $row['gender'] && $row['name'] === $row['where']) {
            continue;
        }
        $changes[] = array(
            'name' => $row['name'],
            'where' => $row['where'],
            'gender' => $gender,
            'action' => 'modified',
        );
    }

    return $changes;
}

/**
 * A táblában lévő írásmód marad, ha az is hivatalos. Különben a jegyzék első alakja.
 *
 * @param list<array{name: string, gender: string}> $spellings
 * @return array{name: string, gender: string}
 */
function names_sync_official_spelling(array $spellings, ?string $stored): array
{
    if ($stored !== null) {
        $storedFold = names_sync_fold($stored);
        foreach ($spellings as $spelling) {
            if (names_sync_fold($spelling['name']) === $storedFold) {
                return $spelling;
            }
        }
    }
    return $spellings[0];
}

/**
 * A misc sorok osztálya a portál válasza után. nickname, manual vagy unknown.
 *
 * @param list<string>|null $bases
 */
function names_sync_misc_kind(?array $bases): string
{
    if ($bases === null) {
        return 'unknown';
    }
    return $bases === array() ? 'manual' : 'nickname';
}

/**
 * @return array{0: int, 1: string}|null
 */
function names_sync_http_get(string $url): ?array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => 'ducitars-mgw2-names-sync',
        ));
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!is_string($body)) {
            return null;
        }
        return array($code, $body);
    }

    $context = stream_context_create(array(
        'http' => array(
            'timeout' => 25,
            'ignore_errors' => true,
            'header' => "User-Agent: ducitars-mgw2-names-sync\r\n",
        ),
    ));
    $body = @file_get_contents($url, false, $context);
    $headers = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : array();
    if (!is_string($body) || !isset($headers[0])) {
        return null;
    }
    if (preg_match('/\s(\d{3})\b/', (string) $headers[0], $code) !== 1) {
        return null;
    }
    return array((int) $code[1], $body);
}

function names_sync_log(string $line, bool $stderr = false): void
{
    if ($stderr && PHP_SAPI === 'cli') {
        fwrite(STDERR, $line);
        return;
    }
    echo $line;
    if (PHP_SAPI !== 'cli') {
        flush();
    }
}

/**
 * @return list<string>|null
 */
function names_sync_load_official(string $url): ?array
{
    $response = names_sync_http_get($url);
    if ($response === null || $response[0] !== 200 || str_contains($response[1], '<html')) {
        return null;
    }
    return names_sync_parse_official($response[1]);
}

/**
 * @param list<array{name: string, gender: string}> $rows
 * @param list<string> $male
 * @param list<string> $female
 * @return list<string> nyers nevek, amelyeknél a portált meg kell kérdezni
 */
function names_sync_lookup_targets(array $rows, array $male, array $female): array
{
    $official = array();
    foreach (array_merge($male, $female) as $name) {
        $official[names_sync_ci($name)] = true;
    }
    $targets = array();
    $seen = array();
    foreach ($rows as $row) {
        $raw = (string) $row['name'];
        $trimmed = trim($raw);
        if (!names_sync_plausible($trimmed) || isset($official[names_sync_ci($trimmed)])) {
            continue;
        }
        if (isset($seen[$trimmed])) {
            continue;
        }
        $seen[$trimmed] = true;
        $targets[] = $trimmed;
    }
    return $targets;
}

/**
 * @param array{check_only?: bool, pause_us?: int} $options
 */
function names_sync_run(array $options = array()): int
{
    $checkOnly = !empty($options['check_only']);
    $pauseUs = array_key_exists('pause_us', $options) ? (int) $options['pause_us'] : 100000;
    $ymd = names_sync_today();
    $backup = names_sync_backup_table($ymd);
    $changed = names_sync_changed_table($ymd);

    set_time_limit(0);
    ignore_user_abort(true);
    ini_set('default_socket_timeout', '3600');
    if (PHP_SAPI !== 'cli') {
        @ini_set('output_buffering', 'off');
        @ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        ob_implicit_flush(true);
    }

    $lock = names_sync_one("SELECT GET_LOCK('names_sync', 0) AS locked");
    if ($lock === null) {
        return 1;
    }
    if ((int) $lock['locked'] !== 1) {
        names_sync_log("Mar fut egy masik futas, ez nem indul.\n", true);
        return 2;
    }

    try {
        return names_sync_run_locked($checkOnly, $pauseUs, $backup, $changed);
    } finally {
        db()->query("SELECT RELEASE_LOCK('names_sync')");
    }
}

function names_sync_run_locked(bool $checkOnly, int $pauseUs, string $backup, string $changed): int
{
    foreach (array(
        'SET SESSION net_read_timeout = 3600',
        'SET SESSION net_write_timeout = 3600',
        'SET SESSION wait_timeout = 28800',
    ) as $sessionSql) {
        if (!names_sync_statement($sessionSql)) {
            return 1;
        }
    }

    $countRow = names_sync_one('SELECT COUNT(*) AS c FROM `names`');
    if ($countRow === null) {
        return 1;
    }
    $namesCount = (int) $countRow['c'];
    if ($namesCount < 100) {
        app_log('names_sync', 'names count too small: ' . $namesCount);
        names_sync_log("A names tabla tul kicsi ($namesCount), nincs iras.\n", true);
        return 2;
    }

    if (!$checkOnly) {
        if (!names_sync_statement(names_sync_create_backup_sql($backup))) {
            return 1;
        }
        $backupCount = names_sync_count($backup);
        if ($backupCount === null) {
            return 1;
        }
        if (names_sync_should_copy_backup($backupCount)) {
            if (!names_sync_statement(names_sync_copy_sql($backup))) {
                return 1;
            }
            $backupCount = names_sync_count($backup);
            if ($backupCount !== $namesCount) {
                app_log('names_sync', 'backup count mismatch ' . (string) $backupCount);
                names_sync_log("A masolat sorai nem egyeznek a names tablaval.\n", true);
                return 2;
            }
            names_sync_log('mentes uj=' . $backup . ' sor=' . $backupCount . "\n");
        } else {
            names_sync_log('mentes megvan=' . $backup . ' sor=' . $backupCount . " nincs uj masolat\n");
        }
    }

    $male = names_sync_load_official(NAMES_SYNC_MALE_URL);
    $female = names_sync_load_official(NAMES_SYNC_FEMALE_URL);
    if ($male === null || $female === null || !names_sync_official_ok($male, $female)) {
        app_log('names_sync', 'official list rejected');
        names_sync_log("A hivatalos jegyzek nem hasznalhato, a names nem valtozik.\n", true);
        return 2;
    }
    names_sync_log('jegyzek ferfi=' . count($male) . ' noi=' . count($female) . "\n");

    $rows = names_sync_rows();
    if ($rows === null) {
        return 1;
    }
    $targets = names_sync_lookup_targets($rows, $male, $female);
    $diminutives = array();
    $nickname = 0;
    $manual = 0;
    $unknown = 0;
    $total = count($targets);
    $index = 0;
    foreach ($targets as $raw) {
        $index++;
        if ($index === 1 || $index === $total || $index % 50 === 0) {
            names_sync_log('becenev ' . $index . '/' . $total . "\n");
        }
        $url = NAMES_SYNC_DIMINUTIVE_URL . rawurlencode($raw) . '.html';
        $response = names_sync_http_get($url);
        if ($response === null) {
            $diminutives[$raw] = null;
        } else {
            $diminutives[$raw] = names_sync_diminutive_from_response($response[0], $response[1], $raw);
        }
        if ($pauseUs > 0 && $index < $total) {
            usleep($pauseUs);
        }
    }
    $maleCi = array();
    foreach ($male as $officialName) {
        $maleCi[names_sync_ci($officialName)] = true;
    }
    $femaleCi = array();
    foreach ($female as $officialName) {
        $femaleCi[names_sync_ci($officialName)] = true;
    }
    foreach ($rows as $row) {
        if ($row['gender'] !== 'misc') {
            continue;
        }
        $trimmed = trim($row['name']);
        if (!names_sync_plausible($trimmed)) {
            continue;
        }
        $ci = names_sync_ci($trimmed);
        if (isset($maleCi[$ci]) || isset($femaleCi[$ci])) {
            continue;
        }
        $kind = names_sync_misc_kind($diminutives[$trimmed] ?? null);
        if ($kind === 'nickname') {
            $nickname++;
        } elseif ($kind === 'manual') {
            $manual++;
        } else {
            $unknown++;
        }
    }
    names_sync_log(
        'becenev igazolt=' . $nickname
        . ' kezi_vagy_nem_becenev=' . $manual
        . ' bizonytalan=' . $unknown . "\n"
    );
    if ($unknown > 0) {
        app_log('names_sync', 'diminutive lookup failed count=' . $unknown);
    }

    $plan = names_sync_plan($rows, $male, $female, $diminutives);
    $added = 0;
    $modified = 0;
    $deleted = 0;
    foreach ($plan as $item) {
        if ($item['action'] === 'added') {
            $added++;
        } elseif ($item['action'] === 'modified') {
            $modified++;
        } else {
            $deleted++;
        }
    }
    names_sync_log('terv hozzaadva=' . $added . ' modositva=' . $modified . ' torolve=' . $deleted . "\n");
    if ($checkOnly) {
        names_sync_log("ellenorzes, nincs iras\n");
        return 0;
    }

    if (!names_sync_statement(names_sync_create_changed_sql($changed))) {
        return 1;
    }
    if (!names_sync_drop_false_adds($changed)) {
        return 1;
    }
    foreach ($plan as $item) {
        if (!names_sync_apply($changed, $item)) {
            names_sync_log('SIKERTELEN: ' . $item['action'] . ' ' . $item['name'] . "\n", true);
            return 1;
        }
    }
    names_sync_log('kesz valtozas=' . $changed . "\n");
    return 0;
}

/**
 * @return array<string, string>|null
 */
function names_sync_one(string $sql): ?array
{
    $result = db()->query($sql);
    if ($result === false) {
        app_log('names_sync', 'query fail errno=' . db()->errno);
        names_sync_log("Lekerdezes sikertelen.\n", true);
        return null;
    }
    $row = $result->fetch_assoc();
    return is_array($row) ? $row : null;
}

function names_sync_count(string $table): ?int
{
    if (!names_sync_table_ok($table)) {
        return null;
    }
    $row = names_sync_one('SELECT COUNT(*) AS c FROM `' . $table . '`');
    if ($row === null) {
        return null;
    }
    return (int) $row['c'];
}

function names_sync_statement(string $sql): bool
{
    if (db()->query($sql) === false) {
        app_log('names_sync', 'statement fail errno=' . db()->errno);
        names_sync_log("Utasitas sikertelen.\n", true);
        return false;
    }
    return true;
}

/**
 * @return list<array{name: string, gender: string}>|null
 */
function names_sync_rows(): ?array
{
    $result = db()->query('SELECT `name`, `gender` FROM `names`');
    if ($result === false) {
        app_log('names_sync', 'names read fail errno=' . db()->errno);
        names_sync_log("A names olvasasa sikertelen.\n", true);
        return null;
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = array(
            'name' => from_db_charset((string) $row['name']),
            'gender' => (string) $row['gender'],
        );
    }
    return $rows;
}

/**
 * @param array{name: string, where: string, gender: string, action: string} $item
 */
function names_sync_apply(string $changed, array $item): bool
{
    if (!names_sync_table_ok($changed) || !str_starts_with($changed, 'names_changed_')) {
        return false;
    }
    $action = $item['action'];
    $gender = $item['gender'];
    if ($action !== 'added' && $action !== 'deleted' && $action !== 'modified') {
        return false;
    }
    if ($gender !== 'male' && $gender !== 'female' && $gender !== 'misc') {
        return false;
    }
    $name = to_db_charset($item['name']);
    if (from_db_charset($name) !== $item['name']) {
        app_log('names_sync', 'charset loss on apply');
        return false;
    }
    $where = $item['where'] === '' ? '' : to_db_charset($item['where']);
    if ($item['where'] !== '' && from_db_charset($where) !== $item['where']) {
        app_log('names_sync', 'charset loss on where');
        return false;
    }

    if ($action === 'added') {
        $stmt = db()->prepare('INSERT INTO `names` (`name`, `gender`) VALUES (?, ?)');
        if ($stmt === false) {
            app_log('names_sync', 'insert prepare errno=' . db()->errno);
            return false;
        }
        $stmt->bind_param('ss', $name, $gender);
    } elseif ($action === 'deleted') {
        $stmt = db()->prepare('DELETE FROM `names` WHERE `name` = ?');
        if ($stmt === false) {
            app_log('names_sync', 'delete prepare errno=' . db()->errno);
            return false;
        }
        $stmt->bind_param('s', $where);
    } else {
        $stmt = db()->prepare('UPDATE `names` SET `name` = ?, `gender` = ? WHERE `name` = ?');
        if ($stmt === false) {
            app_log('names_sync', 'update prepare errno=' . db()->errno);
            return false;
        }
        $stmt->bind_param('sss', $name, $gender, $where);
    }
    if (!$stmt->execute()) {
        $errno = (int) $stmt->errno;
        $stmt->close();
        if ($action === 'added' && $errno === 1062) {
            names_sync_log('mar megvan, kihagyva: ' . $item['name'] . "\n");
            return true;
        }
        app_log('names_sync', 'names write errno=' . $errno);
        return false;
    }
    $wrote = $stmt->affected_rows;
    $stmt->close();
    if ($wrote < 1 && !names_sync_written($action, $action === 'deleted' ? $where : $name, $gender)) {
        app_log('names_sync', 'names write affected=0 action=' . $action);
        return false;
    }

    $record = db()->prepare(
        'INSERT IGNORE INTO `' . $changed . '` (`name`, `gender`, `action`) VALUES (?, ?, ?)'
    );
    if ($record === false) {
        app_log('names_sync', 'changed prepare errno=' . db()->errno);
        return false;
    }
    $record->bind_param('sss', $name, $gender, $action);
    if (!$record->execute()) {
        app_log('names_sync', 'changed insert errno=' . $record->errno);
        $record->close();
        return false;
    }
    $record->close();
    return true;
}

/**
 * Az added sor csak akkor marad, ha a names-ben bájtra ugyanaz a név van.
 * Az Árkád jelölés törlődik, ha a sor valójában az Arkád miatt nem jött létre.
 */
function names_sync_drop_false_adds(string $changed): bool
{
    if (!names_sync_table_ok($changed) || !str_starts_with($changed, 'names_changed_')) {
        return false;
    }
    $sql = 'DELETE c FROM `' . $changed . '` c'
        . ' LEFT JOIN `names` n ON n.`name` = c.`name` COLLATE latin1_bin'
        . " WHERE c.`action` = 'added' AND n.`name` IS NULL";
    return names_sync_statement($sql);
}

/**
 * A kis-nagybetűs egyezésnél az UPDATE 0 sort jelezhet, pedig a név megvan.
 */
function names_sync_written(string $action, string $dbName, string $gender): bool
{
    $stmt = db()->prepare('SELECT `gender` FROM `names` WHERE `name` = ? LIMIT 1');
    if ($stmt === false) {
        return false;
    }
    $stmt->bind_param('s', $dbName);
    if (!$stmt->execute()) {
        $stmt->close();
        return false;
    }
    $stmt->store_result();
    $found = $stmt->num_rows > 0;
    $got = '';
    if ($found) {
        $stmt->bind_result($got);
        $stmt->fetch();
    }
    $stmt->close();
    if ($action === 'deleted') {
        return !$found;
    }
    return $found && $got === $gender;
}

$namesSyncScript = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
if ($namesSyncScript !== false && $namesSyncScript === realpath(__FILE__)) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(404);
        exit;
    }
    require_once __DIR__ . '/../config.inc.php';
    require_once __DIR__ . '/../library.inc.php';
    mgw2_api('names_sync');
    $checkOnly = in_array('--check', $argv ?? array(), true);
    exit(names_sync_run(array('check_only' => $checkOnly)));
}
