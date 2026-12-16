<?php

declare(strict_types=1);

/**
 * Egy ducitars.hu-n lévő PDF HTML-ként.
 *
 * A fájlnév paraméter csak a fájl neve, .pdf véggel. A hoszt fix:
 * https://www.ducitars.hu — a paraméter nem tartalmazhatja.
 *
 * Web:  /scripts/php2html.php?file=adatvedelmi_szabalyzat.pdf
 * CLI:  php scripts/php2html.php adatvedelmi_szabalyzat.pdf
 *
 * A szkript önálló: nem tölti be az mgw2 könyvtárát. PHP 8.0+ (élesen 8.5).
 */

const PDF_ORIGIN = 'https://www.ducitars.hu';
const HTML_TITLE = 'Adatvédelmi szabályzat';

/**
 * A név egy útvonal nélküli fájl: betű, szám, pont, aláhúzás, kötőjel, .pdf vég.
 *
 * @throws RuntimeException
 */
function php2html_pdf_url(string $name): string
{
    if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,120}\.pdf$/', $name) !== 1 || str_contains($name, '..')) {
        throw new RuntimeException('Érvénytelen PDF fájlnév.');
    }
    return PDF_ORIGIN . '/' . $name;
}

/**
 * @throws RuntimeException
 */
function php2html_requested_name(): string
{
    if (PHP_SAPI === 'cli') {
        $argv = $_SERVER['argv'] ?? [];
        $name = $argv[1] ?? '';
    } else {
        $name = $_GET['file'] ?? '';
    }
    if (!is_string($name) || $name === '') {
        throw new RuntimeException('Hiányzó PDF fájlnév.');
    }
    return $name;
}

/**
 * @throws RuntimeException ha a bájtok nem PDF-ek vagy a szöveg nem olvasható
 */
function privacy_pdf_to_html(string $pdfBytes): string
{
    return (new PrivacyPdfHtml())->convert($pdfBytes);
}

/**
 * @throws RuntimeException ha a letöltés nem PDF-et ad
 */
function privacy_pdf_fetch(string $url): string
{
    $data = privacy_pdf_http_get($url);
    if (strlen($data) > 8 * 1024 * 1024 || !str_starts_with($data, '%PDF-')) {
        throw new RuntimeException('A letöltött fájl nem PDF.');
    }
    return $data;
}

function privacy_pdf_http_get(string $url): string
{
    if (function_exists('curl_init')) {
        return privacy_pdf_http_get_ext($url);
    }
    if (ini_get('allow_url_fopen') && in_array('https', stream_get_wrappers(), true)) {
        return privacy_pdf_http_get_fopen($url);
    }
    return privacy_pdf_http_get_cli($url);
}

function privacy_pdf_http_get_ext(string $url): string
{
    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('A PDF letöltése nem sikerült.');
    }
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_MAXREDIRS => 0,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_USERAGENT => 'ducitars-privacy-html/1',
    ];
    if (defined('CURLPROTO_HTTPS')) {
        $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        if (defined('CURLOPT_REDIR_PROTOCOLS')) {
            $opts[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
        }
    }
    curl_setopt_array($ch, $opts);
    $data = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if (!is_string($data) || $data === '' || $code !== 200) {
        error_log('php2html: letoltes HTTP ' . $code . ($err !== '' ? ' ' . $err : ''));
        throw new RuntimeException('A PDF letöltése nem sikerült.');
    }
    return $data;
}

function privacy_pdf_http_get_fopen(string $url): string
{
    $ctx = stream_context_create([
        'http' => [
            'timeout' => 30,
            'follow_location' => 0,
            'max_redirects' => 0,
            'header' => "User-Agent: ducitars-privacy-html/1\r\n",
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);
    $data = @file_get_contents($url, false, $ctx);
    if (!is_string($data) || $data === '') {
        throw new RuntimeException('A PDF letöltése nem sikerült.');
    }
    return $data;
}

function privacy_pdf_http_get_cli(string $url): string
{
    $bin = PHP_OS_FAMILY === 'Windows' ? 'curl.exe' : 'curl';
    $cmd = [
        $bin, '-fsS', '--max-time', '30', '--proto', '=https', '--max-redirs', '0',
        '-A', 'ducitars-privacy-html/1', $url,
    ];
    $pipes = [];
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($proc)) {
        throw new RuntimeException('A PDF letöltése nem sikerült.');
    }
    $data = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    if ($code !== 0 || !is_string($data) || $data === '') {
        error_log('php2html: curl ' . $code . (is_string($err) && $err !== '' ? ' ' . trim($err) : ''));
        throw new RuntimeException('A PDF letöltése nem sikerült.');
    }
    return $data;
}

function privacy_pdf_error_page(string $message): string
{
    $title = htmlspecialchars(HTML_TITLE, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $body = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    return '<!DOCTYPE html>' . "\n"
        . '<html lang="hu"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . $title . '</title></head><body><p>' . $body . '</p></body></html>';
}

function privacy_pdf_emit(): void
{
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: public, max-age=300');
        header('X-Content-Type-Options: nosniff');
    }
    try {
        $url = php2html_pdf_url(php2html_requested_name());
        echo privacy_pdf_to_html(privacy_pdf_fetch($url));
    } catch (Throwable $e) {
        error_log('php2html: ' . $e->getMessage());
        $badName = str_contains($e->getMessage(), 'fájlnév');
        if (PHP_SAPI !== 'cli') {
            http_response_code($badName ? 400 : 500);
        }
        echo privacy_pdf_error_page(
            $badName ? $e->getMessage() : 'A PDF most nem jeleníthető meg.'
        );
    }
}

$privacyScript = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
$privacySelf = realpath(__FILE__);
if ($privacyScript !== false && $privacySelf !== false && strcasecmp($privacyScript, $privacySelf) === 0) {
    privacy_pdf_emit();
}

final class PdfRef
{
    public function __construct(public int $obj, public int $gen)
    {
    }
}

/** PDF token olvasó. A pozíció bájtban értendő. */
final class PdfLexer
{
    public function __construct(private string $data, public int $pos = 0)
    {
    }

    public function source(): string
    {
        return $this->data;
    }

    public function skip(): void
    {
        $n = strlen($this->data);
        while ($this->pos < $n) {
            $c = $this->data[$this->pos];
            if ($c === ' ' || $c === "\n" || $c === "\r" || $c === "\t" || $c === "\f" || $c === "\0") {
                $this->pos++;
                continue;
            }
            if ($c === '%') {
                while ($this->pos < $n && $this->data[$this->pos] !== "\n" && $this->data[$this->pos] !== "\r") {
                    $this->pos++;
                }
                continue;
            }
            break;
        }
    }

    public function parseValue(): mixed
    {
        $this->skip();
        if ($this->pos >= strlen($this->data)) {
            throw new RuntimeException('A PDF objektum csonka.');
        }
        $c = $this->data[$this->pos];
        if ($c === '/') {
            return $this->parseName();
        }
        if ($c === '(') {
            return $this->parseLiteral();
        }
        if ($c === '[') {
            return $this->parseArray();
        }
        if ($c === '<') {
            if (($this->data[$this->pos + 1] ?? '') === '<') {
                return $this->parseDict();
            }
            return $this->parseHex();
        }
        if ($c === '+' || $c === '-' || $c === '.' || ($c >= '0' && $c <= '9')) {
            return $this->parseNumberOrRef();
        }
        $kw = $this->keyword();
        if ($kw === 'true') {
            return true;
        }
        if ($kw === 'false') {
            return false;
        }
        if ($kw === 'null') {
            return null;
        }
        throw new RuntimeException('Ismeretlen PDF token.');
    }

    public function keyword(): ?string
    {
        $this->skip();
        if ($this->pos >= strlen($this->data)) {
            return null;
        }
        $c = $this->data[$this->pos];
        if ($this->isWs($c) || $this->isDelim($c) || $this->isNumStart($c)) {
            return null;
        }
        $start = $this->pos;
        $n = strlen($this->data);
        while ($this->pos < $n) {
            $c = $this->data[$this->pos];
            if ($this->isWs($c) || $this->isDelim($c)) {
                break;
            }
            $this->pos++;
        }
        return substr($this->data, $start, $this->pos - $start);
    }

    private function parseNumberOrRef(): mixed
    {
        $num = $this->readNumber();
        if (!is_int($num)) {
            return $num;
        }
        $save = $this->pos;
        $this->skip();
        $c = $this->data[$this->pos] ?? '';
        if ($c === '+' || $c === '-' || ($c >= '0' && $c <= '9')) {
            $gen = $this->readNumber();
            if (is_int($gen)) {
                $saveGen = $this->pos;
                $this->skip();
                $r = $this->data[$this->pos] ?? '';
                $after = $this->data[$this->pos + 1] ?? ' ';
                if ($r === 'R' && ($this->isWs($after) || $this->isDelim($after))) {
                    $this->pos++;
                    return new PdfRef($num, $gen);
                }
                $this->pos = $saveGen;
            }
        }
        $this->pos = $save;
        return $num;
    }

    private function readNumber(): int|float
    {
        $start = $this->pos;
        $n = strlen($this->data);
        if (($this->data[$this->pos] ?? '') === '+' || ($this->data[$this->pos] ?? '') === '-') {
            $this->pos++;
        }
        $dot = false;
        $digits = 0;
        while ($this->pos < $n) {
            $c = $this->data[$this->pos];
            if ($c >= '0' && $c <= '9') {
                $digits++;
                $this->pos++;
                continue;
            }
            if ($c === '.' && !$dot) {
                $dot = true;
                $this->pos++;
                continue;
            }
            break;
        }
        if ($digits === 0) {
            throw new RuntimeException('Hibás PDF szám.');
        }
        $token = substr($this->data, $start, $this->pos - $start);
        if ($dot) {
            return (float) $token;
        }
        return (int) $token;
    }

    private function parseName(): string
    {
        $this->pos++;
        $out = '';
        $n = strlen($this->data);
        while ($this->pos < $n) {
            $c = $this->data[$this->pos];
            if ($this->isWs($c) || $this->isDelim($c)) {
                break;
            }
            if ($c === '#' && $this->pos + 2 < $n) {
                $out .= chr(hexdec(substr($this->data, $this->pos + 1, 2)));
                $this->pos += 3;
                continue;
            }
            $out .= $c;
            $this->pos++;
        }
        return $out;
    }

    private function parseLiteral(): string
    {
        $this->pos++;
        $out = '';
        $depth = 1;
        $n = strlen($this->data);
        while ($this->pos < $n && $depth > 0) {
            $c = $this->data[$this->pos];
            if ($c === '\\') {
                $this->pos++;
                $e = $this->data[$this->pos] ?? '';
                $map = [
                    'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08",
                    'f' => "\f", '(' => '(', ')' => ')', '\\' => '\\',
                ];
                if (isset($map[$e])) {
                    $out .= $map[$e];
                    $this->pos++;
                    continue;
                }
                if ($e === "\n") {
                    $this->pos++;
                    continue;
                }
                if ($e === "\r") {
                    $this->pos++;
                    if (($this->data[$this->pos] ?? '') === "\n") {
                        $this->pos++;
                    }
                    continue;
                }
                if ($e >= '0' && $e <= '7') {
                    $oct = $e;
                    $this->pos++;
                    for ($k = 0; $k < 2; $k++) {
                        $d = $this->data[$this->pos] ?? '';
                        if ($d < '0' || $d > '7') {
                            break;
                        }
                        $oct .= $d;
                        $this->pos++;
                    }
                    $out .= chr(octdec($oct));
                    continue;
                }
                $out .= $e;
                $this->pos++;
                continue;
            }
            if ($c === '(') {
                $depth++;
                $out .= '(';
                $this->pos++;
                continue;
            }
            if ($c === ')') {
                $depth--;
                if ($depth === 0) {
                    $this->pos++;
                    break;
                }
                $out .= ')';
                $this->pos++;
                continue;
            }
            $out .= $c;
            $this->pos++;
        }
        return $out;
    }

    private function parseHex(): string
    {
        $this->pos++;
        $hex = '';
        $n = strlen($this->data);
        while ($this->pos < $n) {
            $c = $this->data[$this->pos];
            if ($c === '>') {
                $this->pos++;
                break;
            }
            if (ctype_xdigit($c)) {
                $hex .= $c;
            }
            $this->pos++;
        }
        if (strlen($hex) % 2 === 1) {
            $hex .= '0';
        }
        $bin = hex2bin($hex);
        return $bin === false ? '' : $bin;
    }

    /** @return array<int|string, mixed> */
    private function parseArray(): array
    {
        $this->pos++;
        $arr = [];
        while (true) {
            $this->skip();
            if (($this->data[$this->pos] ?? '') === ']') {
                $this->pos++;
                return $arr;
            }
            $arr[] = $this->parseValue();
        }
    }

    /** @return array<string, mixed> */
    private function parseDict(): array
    {
        $this->pos += 2;
        $dict = [];
        while (true) {
            $this->skip();
            if (substr($this->data, $this->pos, 2) === '>>') {
                $this->pos += 2;
                return $dict;
            }
            if (($this->data[$this->pos] ?? '') !== '/') {
                throw new RuntimeException('Hibás PDF szótár.');
            }
            $key = $this->parseName();
            $dict[$key] = $this->parseValue();
        }
    }

    private function isWs(string $c): bool
    {
        return $c === ' ' || $c === "\n" || $c === "\r" || $c === "\t" || $c === "\f" || $c === "\0";
    }

    private function isDelim(string $c): bool
    {
        return $c === '(' || $c === ')' || $c === '<' || $c === '>' || $c === '[' || $c === ']'
            || $c === '{' || $c === '}' || $c === '/' || $c === '%';
    }

    private function isNumStart(string $c): bool
    {
        return $c === '+' || $c === '-' || $c === '.' || ($c >= '0' && $c <= '9');
    }
}

final class PrivacyPdfHtml
{
    private string $data = '';

    /** @var array<int, array{off?:int, gen?:int, stm?:int, idx?:int}> */
    private array $xref = [];

    /** @var array<int, mixed> */
    private array $cache = [];

    /** @var array<int, true> */
    private array $objStmLoaded = [];

    private int $root = 0;
    private ?int $infoRef = null;
    private bool $encrypted = false;

    /** @var list<array{page:int, x:float, y:float, size:float, width:float, text:string, bold:bool, italic:bool}> */
    private array $runs = [];

    private int $pageNo = 0;
    private float $pageHeight = 842.0;

    /** @var array{0:float,1:float,2:float,3:float,4:float,5:float} */
    private array $ctm = [1, 0, 0, 1, 0, 0];

    /** @var array{0:float,1:float,2:float,3:float,4:float,5:float} */
    private array $tm = [1, 0, 0, 1, 0, 0];

    /** @var array{0:float,1:float,2:float,3:float,4:float,5:float} */
    private array $tlm = [1, 0, 0, 1, 0, 0];

    /** @var list<array{ctm:array, fontName:string, fontSize:float, charSpace:float, wordSpace:float, hScale:float, leading:float, tm:array, tlm:array, inText:bool}> */
    private array $stack = [];

    private bool $inText = false;
    private string $fontName = '';
    private float $fontSize = 1.0;
    private float $charSpace = 0.0;
    private float $wordSpace = 0.0;
    private float $hScale = 1.0;
    private float $leading = 0.0;

    /** @var array<string, array{base:string, map:array<string, string>, mapBytes:int, widths:array<int, float>, defaultWidth:float, bold:bool, italic:bool}> */
    private array $fonts = [];

    /** @var array<string, mixed> */
    private array $xobjects = [];

    private int $formDepth = 0;

    public function convert(string $data): string
    {
        if ($data === '' || !str_starts_with($data, '%PDF-')) {
            throw new RuntimeException('A fájl nem PDF.');
        }
        $this->data = $data;
        $this->loadXref();
        if ($this->encrypted) {
            throw new RuntimeException('A titkosított PDF nem alakítható át.');
        }
        if ($this->root === 0) {
            throw new RuntimeException('A PDF-nek nincs katalógusa.');
        }
        $catalog = $this->resolve(new PdfRef($this->root, 0));
        if (!is_array($catalog) || !isset($catalog['Pages'])) {
            throw new RuntimeException('A PDF-nek nincs oldalfája.');
        }
        $this->walk($catalog['Pages'], null);
        return $this->buildHtml();
    }

    private function loadXref(): void
    {
        $pos = strrpos($this->data, 'startxref');
        if ($pos === false) {
            throw new RuntimeException('A PDF-ből hiányzik a startxref.');
        }
        $lex = new PdfLexer($this->data, $pos + 9);
        $off = $lex->parseValue();
        if (!is_int($off) && !is_float($off)) {
            throw new RuntimeException('Hibás startxref.');
        }
        $seen = [];
        $this->readXrefAt((int) $off, $seen);
    }

    /** @param array<int, true> $seen */
    private function readXrefAt(int $offset, array &$seen): void
    {
        if ($offset <= 0 || isset($seen[$offset])) {
            return;
        }
        $seen[$offset] = true;
        $n = strlen($this->data);
        while ($offset < $n && str_contains(" \t\r\n\f\0", $this->data[$offset])) {
            $offset++;
        }
        if (substr($this->data, $offset, 4) === 'xref') {
            $this->readClassic($offset, $seen);
            return;
        }
        $this->readXrefStream($offset, $seen);
    }

    /** @param array<int, true> $seen */
    private function readClassic(int $offset, array &$seen): void
    {
        $lex = new PdfLexer($this->data, $offset);
        if ($lex->keyword() !== 'xref') {
            throw new RuntimeException('Hibás xref.');
        }
        while (true) {
            $lex->skip();
            if ($lex->pos >= strlen($this->data)) {
                break;
            }
            if ($this->data[$lex->pos] === 't') {
                break;
            }
            $start = (int) $lex->parseValue();
            $count = (int) $lex->parseValue();
            for ($i = 0; $i < $count; $i++) {
                $off = (int) $lex->parseValue();
                $gen = (int) $lex->parseValue();
                $flag = $lex->keyword();
                $num = $start + $i;
                if ($flag === 'n' && !isset($this->xref[$num])) {
                    $this->xref[$num] = ['off' => $off, 'gen' => $gen];
                }
            }
        }
        if ($lex->keyword() !== 'trailer') {
            throw new RuntimeException('Hibás trailer.');
        }
        $trailer = $lex->parseValue();
        if (!is_array($trailer)) {
            throw new RuntimeException('Hibás trailer.');
        }
        $this->applyTrailer($trailer, $seen);
    }

    /** @param array<int, true> $seen */
    private function readXrefStream(int $offset, array &$seen): void
    {
        $parsed = $this->parseIndirect($offset);
        $dict = $parsed['value'];
        if (!is_array($dict) || !is_string($parsed['raw'])) {
            throw new RuntimeException('Hibás xref stream.');
        }
        $data = $this->decodeStream($parsed['raw'], $dict);
        $w = $dict['W'] ?? null;
        if (!is_array($w) || count($w) < 3) {
            throw new RuntimeException('Hibás xref W.');
        }
        $w0 = (int) $w[0];
        $w1 = (int) $w[1];
        $w2 = (int) $w[2];
        $width = $w0 + $w1 + $w2;
        $index = $dict['Index'] ?? [0, (int) ($dict['Size'] ?? 0)];
        if (!is_array($index)) {
            $index = [0, (int) ($dict['Size'] ?? 0)];
        }
        $pos = 0;
        $len = strlen($data);
        $pairs = count($index);
        for ($p = 0; $p + 1 < $pairs; $p += 2) {
            $startNum = (int) $index[$p];
            $count = (int) $index[$p + 1];
            for ($i = 0; $i < $count; $i++) {
                if ($pos + $width > $len) {
                    break 2;
                }
                $row = substr($data, $pos, $width);
                $pos += $width;
                $type = $w0 === 0 ? 1 : $this->beInt($row, 0, $w0);
                $f2 = $this->beInt($row, $w0, $w1);
                $f3 = $this->beInt($row, $w0 + $w1, $w2);
                $num = $startNum + $i;
                if (isset($this->xref[$num])) {
                    continue;
                }
                if ($type === 1) {
                    $this->xref[$num] = ['off' => $f2, 'gen' => $f3];
                } elseif ($type === 2) {
                    $this->xref[$num] = ['stm' => $f2, 'idx' => $f3];
                }
            }
        }
        $this->applyTrailer($dict, $seen);
    }

    /** @param array<string, mixed> $trailer
     * @param array<int, true> $seen */
    private function applyTrailer(array $trailer, array &$seen): void
    {
        if (isset($trailer['Encrypt'])) {
            $this->encrypted = true;
        }
        if ($this->root === 0 && ($trailer['Root'] ?? null) instanceof PdfRef) {
            $this->root = $trailer['Root']->obj;
        }
        if ($this->infoRef === null && ($trailer['Info'] ?? null) instanceof PdfRef) {
            $this->infoRef = $trailer['Info']->obj;
        }
        if (isset($trailer['XRefStm']) && (is_int($trailer['XRefStm']) || is_float($trailer['XRefStm']))) {
            $this->readXrefAt((int) $trailer['XRefStm'], $seen);
        }
        if (isset($trailer['Prev']) && (is_int($trailer['Prev']) || is_float($trailer['Prev']))) {
            $this->readXrefAt((int) $trailer['Prev'], $seen);
        }
    }

    private function get(int $num): mixed
    {
        if (array_key_exists($num, $this->cache)) {
            return $this->cache[$num];
        }
        if (!isset($this->xref[$num])) {
            throw new RuntimeException('Hiányzó PDF objektum.');
        }
        $x = $this->xref[$num];
        if (isset($x['stm'])) {
            $this->loadObjStm((int) $x['stm']);
            if (!array_key_exists($num, $this->cache)) {
                throw new RuntimeException('Hiányzó tömörített objektum.');
            }
            return $this->cache[$num];
        }
        $parsed = $this->parseIndirect((int) ($x['off'] ?? 0));
        $value = $parsed['value'];
        if (is_string($parsed['raw']) && is_array($value)) {
            $value = [
                '__stream' => true,
                'dict' => $value,
                'data' => $this->decodeStream($parsed['raw'], $value),
            ];
        }
        $this->cache[$num] = $value;
        return $value;
    }

    private function loadObjStm(int $num): void
    {
        if (isset($this->objStmLoaded[$num])) {
            return;
        }
        $this->objStmLoaded[$num] = true;
        $stm = $this->get($num);
        if (!is_array($stm) || !($stm['__stream'] ?? false)) {
            throw new RuntimeException('Hibás objektumstream.');
        }
        $dict = $stm['dict'];
        $count = (int) ($dict['N'] ?? 0);
        $first = (int) ($dict['First'] ?? 0);
        $data = $stm['data'];
        if (preg_match_all('/\d+/', substr($data, 0, $first), $m) !== 1 && $m[0] === []) {
            return;
        }
        $nums = $m[0];
        for ($i = 0; $i < $count; $i++) {
            if (!isset($nums[$i * 2], $nums[$i * 2 + 1])) {
                break;
            }
            $objNum = (int) $nums[$i * 2];
            $rel = (int) $nums[$i * 2 + 1];
            $entry = $this->xref[$objNum] ?? null;
            if ($entry === null || (int) ($entry['stm'] ?? -1) !== $num) {
                continue;
            }
            if (array_key_exists($objNum, $this->cache)) {
                continue;
            }
            $lex = new PdfLexer($data, $first + $rel);
            $this->cache[$objNum] = $lex->parseValue();
        }
    }

    private function resolve(mixed $value): mixed
    {
        $guard = 0;
        while ($value instanceof PdfRef) {
            if (++$guard > 30) {
                throw new RuntimeException('Körkörös PDF hivatkozás.');
            }
            $value = $this->get($value->obj);
        }
        return $value;
    }

    /** @return array{value:mixed, raw:?string} */
    private function parseIndirect(int $offset): array
    {
        $lex = new PdfLexer($this->data, $offset);
        $lex->parseValue();
        $lex->parseValue();
        if ($lex->keyword() !== 'obj') {
            throw new RuntimeException('Hibás PDF objektum.');
        }
        $value = $lex->parseValue();
        $save = $lex->pos;
        $lex->skip();
        $next = $lex->keyword();
        $raw = null;
        if ($next === 'stream' && is_array($value)) {
            if (($this->data[$lex->pos] ?? '') === "\r") {
                $lex->pos++;
            }
            if (($this->data[$lex->pos] ?? '') === "\n") {
                $lex->pos++;
            }
            $len = $value['Length'] ?? 0;
            if ($len instanceof PdfRef) {
                $len = $this->resolve($len);
            }
            $len = (int) $len;
            if ($len < 0) {
                $len = 0;
            }
            $raw = substr($this->data, $lex->pos, $len);
        } else {
            $lex->pos = $save;
        }
        return ['value' => $value, 'raw' => $raw];
    }

    /** @param array<string, mixed> $dict */
    private function decodeStream(string $raw, array $dict): string
    {
        $filters = [];
        if (isset($dict['Filter'])) {
            $f = $dict['Filter'] instanceof PdfRef ? $this->resolve($dict['Filter']) : $dict['Filter'];
            if (is_string($f)) {
                $filters = [$f];
            } elseif (is_array($f)) {
                foreach ($f as $one) {
                    if ($one instanceof PdfRef) {
                        $one = $this->resolve($one);
                    }
                    if (is_string($one)) {
                        $filters[] = $one;
                    }
                }
            }
        }
        $parms = [];
        if (isset($dict['DecodeParms']) || isset($dict['DP'])) {
            $p = $dict['DecodeParms'] ?? $dict['DP'];
            if ($p instanceof PdfRef) {
                $p = $this->resolve($p);
            }
            if (is_array($p) && array_is_list($p)) {
                $parms = $p;
            } elseif (is_array($p)) {
                $parms = [$p];
            }
        }
        foreach ($filters as $i => $name) {
            $parm = $parms[$i] ?? null;
            if ($parm instanceof PdfRef) {
                $parm = $this->resolve($parm);
            }
            $raw = $this->applyFilter($name, $raw, is_array($parm) ? $parm : null);
        }
        return $raw;
    }

    /** @param array<string, mixed>|null $parm */
    private function applyFilter(string $name, string $data, ?array $parm): string
    {
        if ($name === 'FlateDecode' || $name === 'Fl') {
            $data = $this->inflate($data);
        } elseif ($name === 'ASCIIHexDecode' || $name === 'AHx') {
            $data = $this->asciiHex($data);
        } elseif ($name === 'ASCII85Decode' || $name === 'A85') {
            $data = $this->ascii85($data);
        } elseif ($name === 'DCTDecode' || $name === 'JPXDecode' || $name === 'CCITTFaxDecode') {
            return '';
        } else {
            throw new RuntimeException('Nem támogatott PDF szűrő.');
        }
        if ($parm !== null && isset($parm['Predictor']) && (int) $parm['Predictor'] >= 10) {
            $cols = (int) ($parm['Columns'] ?? 1);
            $colors = (int) ($parm['Colors'] ?? 1);
            $bpc = (int) ($parm['BitsPerComponent'] ?? 8);
            $row = (int) max(1, (int) ceil($cols * $colors * $bpc / 8));
            $data = $this->pngPredict($data, $row);
        }
        return $data;
    }

    private function inflate(string $data): string
    {
        $out = @gzuncompress($data);
        if ($out === false) {
            $out = @gzuncompress(rtrim($data, "\r\n"));
        }
        if ($out === false) {
            $out = @gzinflate($data);
        }
        if ($out === false && strlen($data) > 6) {
            $out = @gzinflate(substr($data, 2, -4));
        }
        if (!is_string($out)) {
            throw new RuntimeException('A PDF adatfolyam nem bontható ki.');
        }
        return $out;
    }

    private function asciiHex(string $data): string
    {
        $end = strpos($data, '>');
        if ($end !== false) {
            $data = substr($data, 0, $end);
        }
        $hex = preg_replace('/\s+/', '', $data) ?? '';
        if (strlen($hex) % 2 === 1) {
            $hex .= '0';
        }
        $bin = hex2bin($hex);
        return $bin === false ? '' : $bin;
    }

    private function ascii85(string $data): string
    {
        $data = preg_replace('/\s+/', '', $data) ?? $data;
        if (str_starts_with($data, '<~')) {
            $data = substr($data, 2);
        }
        $end = strpos($data, '~>');
        if ($end !== false) {
            $data = substr($data, 0, $end);
        }
        $out = '';
        $n = strlen($data);
        $i = 0;
        while ($i < $n) {
            if ($data[$i] === 'z') {
                $out .= "\0\0\0\0";
                $i++;
                continue;
            }
            $chunk = substr($data, $i, 5);
            $len = strlen($chunk);
            if ($len === 0) {
                break;
            }
            $i += $len;
            $padded = $chunk . str_repeat('u', 5 - $len);
            $val = 0;
            for ($k = 0; $k < 5; $k++) {
                $val = $val * 85 + (ord($padded[$k]) - 33);
            }
            $bytes = chr(($val >> 24) & 255)
                . chr(($val >> 16) & 255)
                . chr(($val >> 8) & 255)
                . chr($val & 255);
            $out .= substr($bytes, 0, max(0, $len - 1));
        }
        return $out;
    }

    private function pngPredict(string $data, int $columns): string
    {
        $rowIn = $columns + 1;
        $out = '';
        $prev = array_fill(0, $columns, 0);
        $len = strlen($data);
        $pos = 0;
        while ($pos + $rowIn <= $len) {
            $filter = ord($data[$pos]);
            $pos++;
            $row = [];
            for ($i = 0; $i < $columns; $i++) {
                $x = ord($data[$pos]);
                $pos++;
                $left = $i > 0 ? $row[$i - 1] : 0;
                $up = $prev[$i];
                $ul = $i > 0 ? $prev[$i - 1] : 0;
                $v = $x;
                if ($filter === 1) {
                    $v = ($x + $left) & 255;
                } elseif ($filter === 2) {
                    $v = ($x + $up) & 255;
                } elseif ($filter === 3) {
                    $v = ($x + intdiv($left + $up, 2)) & 255;
                } elseif ($filter === 4) {
                    $v = ($x + $this->paeth($left, $up, $ul)) & 255;
                }
                $row[$i] = $v;
            }
            foreach ($row as $v) {
                $out .= chr($v);
            }
            $prev = $row;
        }
        return $out;
    }

    private function paeth(int $a, int $b, int $c): int
    {
        $p = $a + $b - $c;
        $pa = abs($p - $a);
        $pb = abs($p - $b);
        $pc = abs($p - $c);
        if ($pa <= $pb && $pa <= $pc) {
            return $a;
        }
        if ($pb <= $pc) {
            return $b;
        }
        return $c;
    }

    private function beInt(string $row, int $off, int $len): int
    {
        $n = 0;
        for ($i = 0; $i < $len; $i++) {
            $n = ($n << 8) | ord($row[$off + $i]);
        }
        return $n;
    }

    private function walk(mixed $node, mixed $inherited): void
    {
        $node = $this->resolve($node);
        if (!is_array($node) || ($node['__stream'] ?? false)) {
            return;
        }
        if (!isset($node['Resources']) && $inherited !== null) {
            $node['Resources'] = $inherited;
        }
        if (isset($node['Kids']) && is_array($node['Kids']) && !isset($node['Contents'])) {
            $res = $node['Resources'] ?? $inherited;
            foreach ($node['Kids'] as $kid) {
                $this->walk($kid, $res);
            }
            return;
        }
        if ($this->pageNo >= 200) {
            return;
        }
        $this->extractPage($node);
    }

    /** @param array<string, mixed> $page */
    private function extractPage(array $page): void
    {
        $this->pageNo++;
        $box = $page['MediaBox'] ?? null;
        if ($box instanceof PdfRef) {
            $box = $this->resolve($box);
        }
        if (is_array($box) && isset($box[3]) && (is_int($box[3]) || is_float($box[3]))) {
            $this->pageHeight = (float) $box[3];
        }
        $this->fonts = [];
        $this->xobjects = [];
        $this->ctm = [1, 0, 0, 1, 0, 0];
        $this->tm = [1, 0, 0, 1, 0, 0];
        $this->tlm = [1, 0, 0, 1, 0, 0];
        $this->stack = [];
        $this->inText = false;
        $this->fontName = '';
        $this->fontSize = 1.0;
        $this->charSpace = 0.0;
        $this->wordSpace = 0.0;
        $this->hScale = 1.0;
        $this->leading = 0.0;
        $this->formDepth = 0;
        if (isset($page['Resources'])) {
            $res = $this->resolve($page['Resources']);
            if (is_array($res)) {
                $this->applyResources($res);
            }
        }
        $this->parseContent($this->contentStrings($page['Contents'] ?? null));
    }

    /** @param array<string, mixed> $res */
    private function applyResources(array $res): void
    {
        if (isset($res['Font'])) {
            $fonts = $this->resolve($res['Font']);
            $this->fonts = [];
            if (is_array($fonts)) {
                foreach ($fonts as $name => $ref) {
                    if (!is_string($name)) {
                        continue;
                    }
                    $dict = $this->resolve($ref);
                    if (is_array($dict) && !($dict['__stream'] ?? false)) {
                        $this->fonts[$name] = $this->fontInfo($dict);
                    }
                }
            }
        }
        if (isset($res['XObject'])) {
            $xo = $this->resolve($res['XObject']);
            $this->xobjects = is_array($xo) ? $xo : [];
        }
    }

    private function contentStrings(mixed $contents): string
    {
        if ($contents === null) {
            return '';
        }
        $contents = $this->resolve($contents);
        if (!is_array($contents)) {
            return '';
        }
        if (($contents['__stream'] ?? false) === true) {
            return $contents['data'];
        }
        $text = '';
        foreach ($contents as $part) {
            $part = $this->resolve($part);
            if (is_array($part) && ($part['__stream'] ?? false)) {
                $text .= "\n" . $part['data'];
            }
        }
        return $text;
    }

    /**
     * @param array<string, mixed> $dict
     * @return array{base:string, map:array<string, string>, mapBytes:int, widths:array<int, float>, defaultWidth:float, bold:bool, italic:bool}
     */
    private function fontInfo(array $dict): array
    {
        $base = $dict['BaseFont'] ?? '';
        if ($base instanceof PdfRef) {
            $base = $this->resolve($base);
        }
        if (!is_string($base)) {
            $base = '';
        }
        $map = [];
        if (isset($dict['ToUnicode'])) {
            $uni = $this->resolve($dict['ToUnicode']);
            if (is_array($uni) && ($uni['__stream'] ?? false)) {
                $map = $this->parseCmap($uni['data']);
            } elseif (is_string($uni)) {
                $map = $this->parseCmap($uni);
            }
        }
        if ($map === [] && isset($dict['Encoding'])) {
            $map = $this->encodingMap($dict['Encoding']);
        }
        $widths = $this->simpleWidths($dict);
        $default = 500.0;
        if ($widths === [] && isset($dict['DescendantFonts'])) {
            $desc = $this->resolve($dict['DescendantFonts']);
            if (is_array($desc) && isset($desc[0])) {
                $d0 = $this->resolve($desc[0]);
                if (is_array($d0) && !($d0['__stream'] ?? false)) {
                    $widths = $this->cidWidths($d0);
                    $default = $widths['default'] ?? 1000.0;
                    unset($widths['default']);
                }
            }
        }
        $mapBytes = 1;
        foreach ($map as $key => $_) {
            $mapBytes = max($mapBytes, intdiv(strlen((string) $key), 2));
        }
        return [
            'base' => $base,
            'map' => $map,
            'mapBytes' => max(1, $mapBytes),
            'widths' => $widths,
            'defaultWidth' => $default,
            'bold' => preg_match('/Bold|Black|Heavy|Semibold|Demi/i', $base) === 1,
            'italic' => preg_match('/Italic|Oblique/i', $base) === 1,
        ];
    }

    /** @param array<string, mixed> $dict
     * @return array<int, float> */
    private function simpleWidths(array $dict): array
    {
        if (!isset($dict['Widths'])) {
            return [];
        }
        $arr = $this->resolve($dict['Widths']);
        if (!is_array($arr)) {
            return [];
        }
        $first = (int) ($dict['FirstChar'] ?? 0);
        $out = [];
        $i = 0;
        foreach ($arr as $w) {
            if (is_int($w) || is_float($w)) {
                $out[$first + $i] = (float) $w;
            }
            $i++;
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $dict
     * @return array<int|string, float>
     */
    private function cidWidths(array $dict): array
    {
        $default = (float) ($dict['DW'] ?? 1000);
        $out = ['default' => $default];
        if (!isset($dict['W'])) {
            return $out;
        }
        $w = $this->resolve($dict['W']);
        if (!is_array($w)) {
            return $out;
        }
        $n = count($w);
        for ($i = 0; $i < $n; $i++) {
            $c = $w[$i];
            if (!is_int($c) && !is_float($c)) {
                continue;
            }
            $c = (int) $c;
            $next = $w[$i + 1] ?? null;
            if (is_array($next)) {
                foreach ($next as $k => $width) {
                    if (is_int($width) || is_float($width)) {
                        $out[$c + (int) $k] = (float) $width;
                    }
                }
                $i++;
            } elseif ((is_int($next) || is_float($next)) && isset($w[$i + 2]) && (is_int($w[$i + 2]) || is_float($w[$i + 2]))) {
                $last = (int) $next;
                $width = (float) $w[$i + 2];
                for ($cid = $c; $cid <= $last; $cid++) {
                    $out[$cid] = $width;
                }
                $i += 2;
            }
        }
        return $out;
    }

    /** @return array<string, string> */
    private function encodingMap(mixed $encoding): array
    {
        $encoding = $this->resolve($encoding);
        if (!is_array($encoding) || !isset($encoding['Differences']) || !is_array($encoding['Differences'])) {
            return [];
        }
        $map = [];
        $code = 0;
        foreach ($encoding['Differences'] as $item) {
            if (is_int($item) || is_float($item)) {
                $code = (int) $item;
                continue;
            }
            if (!is_string($item)) {
                continue;
            }
            $utf = $this->glyphName($item);
            if ($utf !== null && $code >= 0 && $code <= 255) {
                $map[sprintf('%02X', $code)] = $utf;
            }
            $code++;
        }
        return $map;
    }

    private function glyphName(string $name): ?string
    {
        if (strlen($name) === 1) {
            return $name;
        }
        static $names = [
            'space' => ' ', 'hyphen' => '-', 'endash' => '–', 'emdash' => '—',
            'bullet' => '•', 'period' => '.', 'comma' => ',', 'colon' => ':',
            'semicolon' => ';', 'question' => '?', 'exclam' => '!',
            'parenleft' => '(', 'parenright' => ')', 'slash' => '/',
            'quotesingle' => "'", 'quotedbl' => '"', 'quoteleft' => '‘',
            'quoteright' => '’', 'quotedblleft' => '“', 'quotedblright' => '”',
            'fi' => 'fi', 'fl' => 'fl', 'ellipsis' => '…',
            'aacute' => 'á', 'Aacute' => 'Á', 'eacute' => 'é', 'Eacute' => 'É',
            'iacute' => 'í', 'Iacute' => 'Í', 'oacute' => 'ó', 'Oacute' => 'Ó',
            'ouml' => 'ö', 'Ouml' => 'Ö', 'odblacute' => 'ő', 'Odblacute' => 'Ő',
            'uacute' => 'ú', 'Uacute' => 'Ú', 'uuml' => 'ü', 'Uuml' => 'Ü',
            'udblacute' => 'ű', 'Udblacute' => 'Ű',
            'adieresis' => 'ä', 'Adieresis' => 'Ä', 'ntilde' => 'ñ',
        ];
        return $names[$name] ?? null;
    }

    /** @return array<string, string> */
    private function parseCmap(string $data): array
    {
        $map = [];
        if (preg_match_all('/beginbfchar\s*(.*?)\s*endbfchar/s', $data, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (!preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $m, PREG_SET_ORDER)) {
                    continue;
                }
                foreach ($m as $row) {
                    $map[strtoupper($row[1])] = $this->utf16hex($row[2]);
                }
            }
        }
        if (preg_match_all('/beginbfrange\s*(.*?)\s*endbfrange/s', $data, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (!preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(\[[^\]]*\]|<([0-9A-Fa-f]+)>)/', $block, $m, PREG_SET_ORDER)) {
                    continue;
                }
                foreach ($m as $row) {
                    $start = hexdec($row[1]);
                    $end = hexdec($row[2]);
                    $width = strlen($row[1]);
                    if (str_starts_with($row[3], '[')) {
                        preg_match_all('/<([0-9A-Fa-f]+)>/', $row[3], $dests);
                        $code = $start;
                        foreach ($dests[1] as $hex) {
                            if ($code > $end) {
                                break;
                            }
                            $map[sprintf('%0' . $width . 'X', $code)] = $this->utf16hex($hex);
                            $code++;
                        }
                        continue;
                    }
                    $units = $this->utf16units($row[4]);
                    if ($units === []) {
                        continue;
                    }
                    for ($code = $start; $code <= $end; $code++) {
                        $map[sprintf('%0' . $width . 'X', $code)] = $this->unitsToUtf8($units);
                        $units[count($units) - 1]++;
                    }
                }
            }
        }
        return $map;
    }

    private function utf16hex(string $hex): string
    {
        if (strlen($hex) % 2 === 1) {
            $hex .= '0';
        }
        $bin = hex2bin($hex);
        if ($bin === false) {
            return '';
        }
        return $this->utf16beToUtf8($bin);
    }

    /** @return list<int> */
    private function utf16units(string $hex): array
    {
        if (strlen($hex) % 2 === 1) {
            $hex .= '0';
        }
        $bin = hex2bin($hex);
        if ($bin === false || strlen($bin) < 2) {
            return [];
        }
        $units = [];
        $n = strlen($bin);
        for ($i = 0; $i + 1 < $n; $i += 2) {
            $units[] = (ord($bin[$i]) << 8) | ord($bin[$i + 1]);
        }
        return $units;
    }

    /** @param list<int> $units */
    private function unitsToUtf8(array $units): string
    {
        $bin = '';
        foreach ($units as $u) {
            $bin .= chr(($u >> 8) & 255) . chr($u & 255);
        }
        return $this->utf16beToUtf8($bin);
    }

    private function utf16beToUtf8(string $bin): string
    {
        if (strlen($bin) >= 2 && $bin[0] === "\xFE" && $bin[1] === "\xFF") {
            $bin = substr($bin, 2);
        }
        $out = '';
        $n = strlen($bin);
        for ($i = 0; $i + 1 < $n; $i += 2) {
            $u = (ord($bin[$i]) << 8) | ord($bin[$i + 1]);
            if ($u >= 0xD800 && $u <= 0xDBFF && $i + 3 < $n) {
                $u2 = (ord($bin[$i + 2]) << 8) | ord($bin[$i + 3]);
                if ($u2 >= 0xDC00 && $u2 <= 0xDFFF) {
                    $u = 0x10000 + (($u - 0xD800) << 10) + ($u2 - 0xDC00);
                    $i += 2;
                }
            }
            $out .= $this->cp($u);
        }
        return $out;
    }

    private function cp(int $cp): string
    {
        if ($cp < 0x80) {
            return chr($cp);
        }
        if ($cp < 0x800) {
            return chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F));
        }
        if ($cp < 0x10000) {
            return chr(0xE0 | ($cp >> 12))
                . chr(0x80 | (($cp >> 6) & 0x3F))
                . chr(0x80 | ($cp & 0x3F));
        }
        return chr(0xF0 | ($cp >> 18))
            . chr(0x80 | (($cp >> 12) & 0x3F))
            . chr(0x80 | (($cp >> 6) & 0x3F))
            . chr(0x80 | ($cp & 0x3F));
    }

    private function win1252(string $bytes): string
    {
        static $extra = [
            0x80 => 0x20AC, 0x82 => 0x201A, 0x83 => 0x0192, 0x84 => 0x201E,
            0x85 => 0x2026, 0x86 => 0x2020, 0x87 => 0x2021, 0x88 => 0x02C6,
            0x89 => 0x2030, 0x8A => 0x0160, 0x8B => 0x2039, 0x8C => 0x0152,
            0x8E => 0x017D, 0x91 => 0x2018, 0x92 => 0x2019, 0x93 => 0x201C,
            0x94 => 0x201D, 0x95 => 0x2022, 0x96 => 0x2013, 0x97 => 0x2014,
            0x98 => 0x02DC, 0x99 => 0x2122, 0x9A => 0x0161, 0x9B => 0x203A,
            0x9C => 0x0153, 0x9E => 0x017E, 0x9F => 0x0178,
        ];
        $out = '';
        $n = strlen($bytes);
        for ($i = 0; $i < $n; $i++) {
            $c = ord($bytes[$i]);
            $out .= $this->cp($extra[$c] ?? $c);
        }
        return $out;
    }

    private function parseContent(string $content): void
    {
        $lex = new PdfLexer($content);
        $n = strlen($content);
        $args = [];
        $guard = 0;
        while ($lex->pos < $n && $guard < 500000) {
            $guard++;
            $before = $lex->pos;
            $lex->skip();
            if ($lex->pos >= $n) {
                break;
            }
            $c = $content[$lex->pos];
            if (
                $c === '/' || $c === '(' || $c === '<' || $c === '['
                || $c === '+' || $c === '-' || $c === '.' || ($c >= '0' && $c <= '9')
            ) {
                try {
                    $args[] = $lex->parseValue();
                } catch (RuntimeException) {
                    $lex->pos = min($n, $before + 1);
                    $args = [];
                }
                continue;
            }
            $op = $lex->keyword();
            if ($op === null || $op === '') {
                $lex->pos++;
                continue;
            }
            if ($op === 'BI') {
                $this->skipInlineImage($lex);
                $args = [];
                continue;
            }
            $this->execOp($op, $args);
            $args = [];
            if ($lex->pos === $before) {
                $lex->pos++;
            }
        }
    }

    private function skipInlineImage(PdfLexer $lex): void
    {
        $data = $lex->source();
        $id = strpos($data, 'ID', $lex->pos);
        if ($id === false) {
            $lex->pos = strlen($data);
            return;
        }
        $id += 2;
        if (($data[$id] ?? '') === "\r") {
            $id++;
        }
        if (($data[$id] ?? '') === "\n") {
            $id++;
        }
        $ei = strpos($data, 'EI', $id);
        $lex->pos = $ei === false ? strlen($data) : $ei + 2;
    }

    /** @param list<mixed> $args */
    private function execOp(string $op, array $args): void
    {
        switch ($op) {
            case 'q':
                $this->stack[] = [
                    'ctm' => $this->ctm,
                    'fontName' => $this->fontName,
                    'fontSize' => $this->fontSize,
                    'charSpace' => $this->charSpace,
                    'wordSpace' => $this->wordSpace,
                    'hScale' => $this->hScale,
                    'leading' => $this->leading,
                    'tm' => $this->tm,
                    'tlm' => $this->tlm,
                    'inText' => $this->inText,
                ];
                break;
            case 'Q':
                $saved = array_pop($this->stack);
                if (!is_array($saved)) {
                    break;
                }
                $this->ctm = $saved['ctm'];
                $this->fontName = $saved['fontName'];
                $this->fontSize = $saved['fontSize'];
                $this->charSpace = $saved['charSpace'];
                $this->wordSpace = $saved['wordSpace'];
                $this->hScale = $saved['hScale'];
                $this->leading = $saved['leading'];
                $this->tm = $saved['tm'];
                $this->tlm = $saved['tlm'];
                $this->inText = $saved['inText'];
                break;
            case 'cm':
                if (count($args) >= 6) {
                    $this->ctm = $this->multiply(
                        [(float) $args[0], (float) $args[1], (float) $args[2], (float) $args[3], (float) $args[4], (float) $args[5]],
                        $this->ctm
                    );
                }
                break;
            case 'BT':
                $this->inText = true;
                $this->tm = [1, 0, 0, 1, 0, 0];
                $this->tlm = [1, 0, 0, 1, 0, 0];
                break;
            case 'ET':
                $this->inText = false;
                break;
            case 'Tm':
                if (count($args) >= 6) {
                    $this->tm = $this->tlm = [
                        (float) $args[0], (float) $args[1], (float) $args[2],
                        (float) $args[3], (float) $args[4], (float) $args[5],
                    ];
                }
                break;
            case 'Td':
                if (count($args) >= 2) {
                    $this->moveText((float) $args[0], (float) $args[1]);
                }
                break;
            case 'TD':
                if (count($args) >= 2) {
                    $this->leading = -((float) $args[1]);
                    $this->moveText((float) $args[0], (float) $args[1]);
                }
                break;
            case 'T*':
                $this->moveText(0.0, -$this->leading);
                break;
            case 'Tf':
                if (count($args) >= 2 && is_string($args[0])) {
                    $this->fontName = $args[0];
                    $this->fontSize = (float) $args[1];
                }
                break;
            case 'Tc':
                if (isset($args[0])) {
                    $this->charSpace = (float) $args[0];
                }
                break;
            case 'Tw':
                if (isset($args[0])) {
                    $this->wordSpace = (float) $args[0];
                }
                break;
            case 'Tz':
                if (isset($args[0])) {
                    $this->hScale = ((float) $args[0]) / 100;
                }
                break;
            case 'TL':
                if (isset($args[0])) {
                    $this->leading = (float) $args[0];
                }
                break;
            case 'Tj':
                if ($this->inText && isset($args[0]) && is_string($args[0])) {
                    $this->showString($args[0]);
                }
                break;
            case "'":
                if ($this->inText && isset($args[0]) && is_string($args[0])) {
                    $this->moveText(0.0, -$this->leading);
                    $this->showString($args[0]);
                }
                break;
            case '"':
                if ($this->inText && isset($args[2]) && is_string($args[2])) {
                    $this->wordSpace = (float) $args[0];
                    $this->charSpace = (float) $args[1];
                    $this->moveText(0.0, -$this->leading);
                    $this->showString($args[2]);
                }
                break;
            case 'TJ':
                if ($this->inText && isset($args[0]) && is_array($args[0])) {
                    $this->showArray($args[0]);
                }
                break;
            case 'Do':
                if (isset($args[0]) && is_string($args[0])) {
                    $this->paintXObject($args[0]);
                }
                break;
        }
    }

    /** @param array{0:float,1:float,2:float,3:float,4:float,5:float} $m
     * @param array{0:float,1:float,2:float,3:float,4:float,5:float} $c
     * @return array{0:float,1:float,2:float,3:float,4:float,5:float} */
    private function multiply(array $m, array $c): array
    {
        $a = $m[0];
        $b = $m[1];
        $c0 = $m[2];
        $d = $m[3];
        $e = $m[4];
        $f = $m[5];
        $A = $c[0];
        $B = $c[1];
        $C = $c[2];
        $D = $c[3];
        $E = $c[4];
        $F = $c[5];
        return [
            $A * $a + $C * $b,
            $B * $a + $D * $b,
            $A * $c0 + $C * $d,
            $B * $c0 + $D * $d,
            $A * $e + $C * $f + $E,
            $B * $e + $D * $f + $F,
        ];
    }

    private function moveText(float $tx, float $ty): void
    {
        $a = $this->tlm[0];
        $b = $this->tlm[1];
        $c = $this->tlm[2];
        $d = $this->tlm[3];
        $e = $this->tlm[4];
        $f = $this->tlm[5];
        $this->tlm = [$a, $b, $c, $d, $a * $tx + $c * $ty + $e, $b * $tx + $d * $ty + $f];
        $this->tm = $this->tlm;
    }

    private function advance(float $tx): void
    {
        $this->tm[4] = $this->tm[0] * $tx + $this->tm[4];
        $this->tm[5] = $this->tm[1] * $tx + $this->tm[5];
    }

    private function showString(string $raw): void
    {
        $font = $this->currentFont();
        $text = $this->cleanText($this->decodeBytes($raw, $font));
        $width = $this->textWidth($raw, $font);
        $this->emitRun($text, $font, $width);
        $this->advance($width);
    }

    /** @param list<mixed> $items */
    private function showArray(array $items): void
    {
        $font = $this->currentFont();
        $start = $this->tm;
        $text = '';
        $width = 0.0;
        $scale = $this->fontSize * $this->hScale;
        foreach ($items as $item) {
            if (is_string($item)) {
                $text .= $this->cleanText($this->decodeBytes($item, $font));
                $w = $this->textWidth($item, $font);
                $width += $w;
                $this->advance($w);
            } elseif (is_int($item) || is_float($item)) {
                $gap = -((float) $item) / 1000 * $scale;
                if ($gap > 0.12 * max(0.001, abs($scale))) {
                    $text .= ' ';
                }
                $width += $gap;
                $this->advance($gap);
            }
        }
        $end = $this->tm;
        $this->tm = $start;
        $this->emitRun($text, $font, $width);
        $this->tm = $end;
    }

    /**
     * @param array{base:string, map:array<string, string>, mapBytes:int, widths:array<int, float>, defaultWidth:float, bold:bool, italic:bool} $font
     */
    private function emitRun(string $text, array $font, float $textSpaceWidth): void
    {
        $text = preg_replace('/ {2,}/', ' ', $text) ?? $text;
        if (trim($text) === '') {
            return;
        }
        [$x, $y, $size] = $this->userPos();
        if ($size < 0.5) {
            $size = 12.0;
        }
        $this->runs[] = [
            'page' => $this->pageNo,
            'x' => $x,
            'y' => $y,
            'size' => $size,
            'width' => $this->pageLen($textSpaceWidth),
            'text' => $text,
            'bold' => $font['bold'],
            'italic' => $font['italic'],
        ];
    }

    /** @return array{0:float, 1:float, 2:float} */
    private function userPos(): array
    {
        $e = $this->tm[4];
        $f = $this->tm[5];
        $x = $this->ctm[0] * $e + $this->ctm[2] * $f + $this->ctm[4];
        $y = $this->ctm[1] * $e + $this->ctm[3] * $f + $this->ctm[5];
        $size = $this->pageLen(max(0.01, $this->fontSize * $this->hScale));
        return [$x, $y, $size];
    }

    private function pageLen(float $textSpace): float
    {
        $ux = $this->tm[0] * $textSpace;
        $uy = $this->tm[1] * $textSpace;
        $dx = $this->ctm[0] * $ux + $this->ctm[2] * $uy;
        $dy = $this->ctm[1] * $ux + $this->ctm[3] * $uy;
        return hypot($dx, $dy);
    }

    /**
     * @param array{base:string, map:array<string, string>, mapBytes:int, widths:array<int, float>, defaultWidth:float, bold:bool, italic:bool} $font
     */
    private function textWidth(string $bytes, array $font): float
    {
        $w = 0.0;
        $n = strlen($bytes);
        $step = max(1, $font['map'] === [] ? 1 : $font['mapBytes']);
        for ($i = 0; $i < $n; $i += $step) {
            $code = 0;
            for ($b = 0; $b < $step && $i + $b < $n; $b++) {
                $code = ($code << 8) | ord($bytes[$i + $b]);
            }
            $gw = $font['widths'][$code] ?? $font['defaultWidth'];
            $w += ($gw / 1000) * $this->fontSize + $this->charSpace;
            if ($code === 32) {
                $w += $this->wordSpace;
            }
        }
        return $w * $this->hScale;
    }

    /**
     * @return array{base:string, map:array<string, string>, mapBytes:int, widths:array<int, float>, defaultWidth:float, bold:bool, italic:bool}
     */
    private function currentFont(): array
    {
        if (isset($this->fonts[$this->fontName])) {
            return $this->fonts[$this->fontName];
        }
        return [
            'base' => '',
            'map' => [],
            'mapBytes' => 1,
            'widths' => [],
            'defaultWidth' => 500.0,
            'bold' => false,
            'italic' => false,
        ];
    }

    /**
     * @param array{base:string, map:array<string, string>, mapBytes:int, widths:array<int, float>, defaultWidth:float, bold:bool, italic:bool} $font
     */
    private function decodeBytes(string $bytes, array $font): string
    {
        if ($font['map'] === []) {
            return $this->win1252($bytes);
        }
        $out = '';
        $n = strlen($bytes);
        $max = $font['mapBytes'];
        $i = 0;
        while ($i < $n) {
            $hit = false;
            $len = min($max, $n - $i);
            for ($bl = $len; $bl >= 1; $bl--) {
                $key = strtoupper(bin2hex(substr($bytes, $i, $bl)));
                if (isset($font['map'][$key])) {
                    $out .= $font['map'][$key];
                    $i += $bl;
                    $hit = true;
                    break;
                }
            }
            if (!$hit) {
                $out .= $this->win1252($bytes[$i]);
                $i++;
            }
        }
        return $out;
    }

    private function cleanText(string $text): string
    {
        $text = str_replace(
            ["\t", "\r", "\n", "\0", "\f", "\u{00AD}", "\u{00A0}"],
            [' ', ' ', ' ', '', '', '', ' '],
            $text
        );
        $text = preg_replace('/ {2,}/', ' ', $text) ?? $text;
        return $text;
    }

    private function paintXObject(string $name): void
    {
        if ($this->formDepth > 3 || !isset($this->xobjects[$name])) {
            return;
        }
        $obj = $this->resolve($this->xobjects[$name]);
        if (!is_array($obj) || !($obj['__stream'] ?? false)) {
            return;
        }
        if (($obj['dict']['Subtype'] ?? '') !== 'Form') {
            return;
        }
        $saved = [
            $this->ctm, $this->fonts, $this->xobjects, $this->inText, $this->tm, $this->tlm,
            $this->fontName, $this->fontSize, $this->stack,
        ];
        $matrix = $obj['dict']['Matrix'] ?? null;
        if (is_array($matrix) && count($matrix) >= 6) {
            $this->ctm = $this->multiply(
                [(float) $matrix[0], (float) $matrix[1], (float) $matrix[2], (float) $matrix[3], (float) $matrix[4], (float) $matrix[5]],
                $this->ctm
            );
        }
        if (isset($obj['dict']['Resources'])) {
            $res = $this->resolve($obj['dict']['Resources']);
            if (is_array($res)) {
                $this->applyResources($res);
            }
        }
        $this->formDepth++;
        $this->parseContent($obj['data']);
        $this->formDepth--;
        [
            $this->ctm, $this->fonts, $this->xobjects, $this->inText, $this->tm, $this->tlm,
            $this->fontName, $this->fontSize, $this->stack,
        ] = $saved;
    }

    private function buildHtml(): string
    {
        $lines = $this->linesFromRuns();
        $sizes = [];
        foreach ($lines as $line) {
            $sizes[] = $line['size'];
        }
        sort($sizes);
        $median = $sizes === [] ? 12.0 : $sizes[(int) floor((count($sizes) - 1) / 2)];
        $blocks = [];
        $current = null;
        $prevY = null;
        $prevSize = $median;
        $prevPage = 0;
        foreach ($lines as $line) {
            $plain = trim($this->plain($line['spans']));
            if ($plain === '' || preg_match('/^\d{1,3}$/', $plain) === 1) {
                continue;
            }
            $head = $line['size'] >= $median * 1.2 && $line['size'] >= $median + 1.0;
            $gap = $prevY === null ? 999.0 : ($prevY - $line['y']);
            $new = $current === null
                || $head
                || $current['head']
                || $line['page'] !== $prevPage
                || $gap > max(8.0, $prevSize * 1.55);
            if ($new) {
                if ($current !== null) {
                    $blocks[] = $current;
                }
                $current = ['head' => $head, 'spans' => $line['spans']];
            } else {
                $current['spans'] = $this->glue($current['spans'], $line['spans']);
            }
            $prevY = $line['y'];
            $prevSize = $line['size'];
            $prevPage = $line['page'];
        }
        if ($current !== null) {
            $blocks[] = $current;
        }
        $html = '';
        $seenH1 = false;
        foreach ($blocks as $block) {
            $inner = trim($this->spansToHtml($block['spans']));
            if ($inner === '') {
                continue;
            }
            if ($block['head']) {
                $tag = $seenH1 ? 'h2' : 'h1';
                $seenH1 = true;
                $html .= '<' . $tag . '>' . $inner . '</' . $tag . ">\n";
            } else {
                $html .= '<p>' . $inner . "</p>\n";
            }
        }
        if ($html === '') {
            $html = "<p>A PDF-ben nincs kinyerhető szöveg.</p>\n";
        }
        $title = htmlspecialchars(HTML_TITLE, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<!DOCTYPE html>' . "\n"
            . '<html lang="hu">' . "\n"
            . '<head>' . "\n"
            . '<meta charset="utf-8">' . "\n"
            . '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
            . '<meta name="robots" content="index,follow">' . "\n"
            . '<title>' . $title . '</title>' . "\n"
            . '<style>'
            . 'body{margin:0;background:#f4f6f8;color:#1c2430;font:18px/1.55 "Segoe UI",Roboto,Helvetica,Arial,sans-serif}'
            . 'article{max-width:42rem;margin:0 auto;padding:1.5rem 1.2rem 3rem;background:#fff}'
            . 'h1,h2{line-height:1.25;font-weight:600}h1{font-size:1.7rem;margin:0 0 1rem}'
            . 'h2{font-size:1.25rem;margin:1.6rem 0 .6rem}p{margin:0 0 .9rem}a{color:#0b57d0}'
            . '</style>' . "\n"
            . '</head>' . "\n"
            . '<body><article>' . "\n"
            . $html
            . '</article></body></html>' . "\n";
    }

    /**
     * @return list<array{page:int, y:float, size:float, spans:list<array{text:string, bold:bool, italic:bool}>}>
     */
    private function linesFromRuns(): array
    {
        $runs = $this->runs;
        usort($runs, static function (array $a, array $b): int {
            if ($a['page'] !== $b['page']) {
                return $a['page'] <=> $b['page'];
            }
            if ($a['y'] != $b['y']) {
                return $a['y'] < $b['y'] ? 1 : -1;
            }
            return $a['x'] <=> $b['x'];
        });
        $lines = [];
        foreach ($runs as $run) {
            $collapsed = preg_replace('/[^\S\n]+/u', ' ', $run['text']) ?? $run['text'];
            if (trim($collapsed) === '') {
                continue;
            }
            $run['text'] = $collapsed;
            $placed = false;
            $lastIndex = count($lines) - 1;
            if ($lastIndex >= 0) {
                $tol = max(2.0, min($lines[$lastIndex]['size'], $run['size']) * 0.45);
                if ($lines[$lastIndex]['page'] === $run['page'] && abs($lines[$lastIndex]['y'] - $run['y']) <= $tol) {
                    $lines[$lastIndex]['runs'][] = $run;
                    $lines[$lastIndex]['size'] = max($lines[$lastIndex]['size'], $run['size']);
                    $placed = true;
                }
            }
            if (!$placed) {
                $lines[] = [
                    'page' => $run['page'],
                    'y' => $run['y'],
                    'size' => $run['size'],
                    'runs' => [$run],
                ];
            }
        }
        $out = [];
        foreach ($lines as $line) {
            $out[] = [
                'page' => $line['page'],
                'y' => $line['y'],
                'size' => $line['size'],
                'spans' => $this->lineSpans($line['runs']),
            ];
        }
        return $out;
    }

    /**
     * @param list<array{page:int, x:float, y:float, size:float, width:float, text:string, bold:bool, italic:bool}> $runs
     * @return list<array{text:string, bold:bool, italic:bool}>
     */
    private function lineSpans(array $runs): array
    {
        usort($runs, static fn (array $a, array $b): int => $a['x'] <=> $b['x']);
        $spans = [];
        $cursor = null;
        $prev = '';
        foreach ($runs as $run) {
            $text = $run['text'];
            if ($cursor !== null) {
                $gap = $run['x'] - $cursor;
                $noSpace = preg_match('/\s$/u', $prev) === 1
                    || preg_match('/^\s/u', $text) === 1
                    || preg_match('/^[,.\);:\]]/u', $text) === 1;
                $forced = $gap > -0.2 && (
                    (preg_match('/:$/u', rtrim($prev)) === 1 && preg_match('/^[\p{L}\p{N}]/u', ltrim($text)) === 1)
                    || (preg_match('/[.!?\x{201d})]$/u', rtrim($prev)) === 1 && preg_match('/^\p{Lu}/u', ltrim($text)) === 1)
                );
                if ((!$noSpace && $gap > 0.32) || $forced) {
                    $spans[] = ['text' => ' ', 'bold' => false, 'italic' => false];
                    $prev .= ' ';
                }
            }
            $spans[] = ['text' => $text, 'bold' => $run['bold'], 'italic' => $run['italic']];
            $prev .= $text;
            $cursor = $run['x'] + max(0.0, $run['width']);
        }
        return $this->tighten($spans);
    }

    /**
     * @param list<array{text:string, bold:bool, italic:bool}> $spans
     * @return list<array{text:string, bold:bool, italic:bool}>
     */
    private function tighten(array $spans): array
    {
        $out = [];
        foreach ($spans as $span) {
            $span['text'] = preg_replace('/ {2,}/', ' ', $span['text']) ?? $span['text'];
            if ($span['text'] === '') {
                continue;
            }
            if ($out !== []) {
                $last = $out[count($out) - 1]['text'];
                if (str_ends_with($last, ' ') && str_starts_with($span['text'], ' ')) {
                    $span['text'] = ltrim($span['text']);
                    if ($span['text'] === '') {
                        continue;
                    }
                }
            }
            $out[] = $span;
        }
        return $out;
    }

    /**
     * @param list<array{text:string, bold:bool, italic:bool}> $left
     * @param list<array{text:string, bold:bool, italic:bool}> $right
     * @return list<array{text:string, bold:bool, italic:bool}>
     */
    private function glue(array $left, array $right): array
    {
        $leftPlain = rtrim($this->plain($left));
        $rightPlain = ltrim($this->plain($right));
        $hyphen = $leftPlain !== ''
            && str_ends_with($leftPlain, '-')
            && $rightPlain !== ''
            && preg_match('/^\p{Ll}/u', $rightPlain) === 1;
        if ($hyphen) {
            $left = $this->trimEndHyphen($left);
        } elseif (
            $leftPlain !== ''
            && preg_match('/[\s\-\x{2013}(\[]$/u', $leftPlain) !== 1
            && preg_match('/^[,.\);:\]]/u', $rightPlain) !== 1
        ) {
            $left[] = ['text' => ' ', 'bold' => false, 'italic' => false];
        }
        foreach ($right as $span) {
            $left[] = $span;
        }
        return $this->tighten($left);
    }

    /**
     * @param list<array{text:string, bold:bool, italic:bool}> $spans
     * @return list<array{text:string, bold:bool, italic:bool}>
     */
    private function trimEndHyphen(array $spans): array
    {
        for ($i = count($spans) - 1; $i >= 0; $i--) {
            if ($spans[$i]['text'] === '') {
                continue;
            }
            if (str_ends_with($spans[$i]['text'], '-')) {
                $spans[$i]['text'] = substr($spans[$i]['text'], 0, -1);
            }
            break;
        }
        return $spans;
    }

    /** @param list<array{text:string, bold:bool, italic:bool}> $spans */
    private function plain(array $spans): string
    {
        $text = '';
        foreach ($spans as $span) {
            $text .= $span['text'];
        }
        return $text;
    }

    /** @param list<array{text:string, bold:bool, italic:bool}> $spans */
    private function spansToHtml(array $spans): string
    {
        $html = '';
        $buf = '';
        $style = null;
        $flush = static function () use (&$html, &$buf, &$style): void {
            if ($buf === '') {
                return;
            }
            $t = htmlspecialchars($buf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $t = preg_replace_callback(
                '/(https?:\/\/[^\s<]+|mailto:[^\s<]+)/',
                static function (array $m): string {
                    $url = rtrim($m[1], '.,);');
                    $tail = substr($m[1], strlen($url));
                    return '<a href="' . $url . '">' . $url . '</a>' . $tail;
                },
                $t
            ) ?? $t;
            $t = preg_replace_callback(
                '/\b([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})\b/i',
                static function (array $m): string {
                    return '<a href="mailto:' . $m[1] . '">' . $m[1] . '</a>';
                },
                $t
            ) ?? $t;
            if ($style === 'b') {
                $t = '<strong>' . $t . '</strong>';
            } elseif ($style === 'i') {
                $t = '<em>' . $t . '</em>';
            } elseif ($style === 'bi') {
                $t = '<strong><em>' . $t . '</em></strong>';
            }
            $html .= $t;
            $buf = '';
        };
        foreach ($spans as $span) {
            $st = ($span['bold'] ? 'b' : '') . ($span['italic'] ? 'i' : '');
            if ($style !== null && $st !== $style) {
                $flush();
            }
            $style = $st;
            $buf .= $span['text'];
        }
        $flush();
        return $html;
    }
}
