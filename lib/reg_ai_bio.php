<?php
/**
 * Regisztrációs bemutatkozás AI: tények, lakhely, Gemini-hívás és a válasz.
 * A település nevét a hívó adja át. A kulcs a configból jön, híváskor.
 */

require_once __DIR__ . '/reg_places.php';

const REG_AI_BIO_LIMIT = 3;

const REG_AI_BIO_TITLES = array(
    'friendly' => 'Barátságos hangvétel',
    'concise' => 'Tömör, lényegre törő',
    'humorous' => 'Könnyed, humoros',
);

/**
 * Földrész vagy régió, ahol nincs ország és település.
 *
 * @return array<string, string>
 */
function reg_ai_continent_labels(): array
{
    return array(
        '5001' => 'Ázsia',
        '5002' => 'Ausztrália',
        '5003' => 'Észak-Amerika (USA)',
        '5004' => 'Észak-Amerika (Kanada)',
        '5005' => 'Dél-Amerika',
        '5006' => 'Közép-Amerika',
        '5007' => 'Afrika',
    );
}

function reg_ai_strlen(string $text): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($text, 'UTF-8');
    }
    $count = preg_match_all('/./u', $text, $unused);
    return $count === false ? 0 : $count;
}

function reg_ai_model_name_ok(string $model): bool
{
    return preg_match('/^[A-Za-z0-9._-]{1,80}$/', $model) === 1;
}

/** A .env idézőjelet a kulcs és a modellnév körül nem viszi tovább. */
function reg_ai_env_value(string $value): string
{
    $value = trim($value);
    if (strlen($value) >= 2) {
        $quote = $value[0];
        if (($quote === '"' || $quote === "'") && $value[strlen($value) - 1] === $quote) {
            return trim(substr($value, 1, -1));
        }
    }
    return $value;
}

/**
 * Lakhely egy sorban. $cityName a city tábla neve (település vagy országrész).
 * Üres vármegyét nem talál ki.
 */
function reg_ai_place_label(string $continent, string $county, string $city, ?string $cityName): string
{
    $continents = reg_ai_continent_labels();
    if (isset($continents[$continent])) {
        return $continents[$continent];
    }

    if ($continent === '0') {
        $countyId = ctype_digit($county) ? (int) $county : 0;
        if ($countyId === 5) {
            $district = reg_ai_budapest_district_name($city);
            return $district !== '' ? $district . ', Budapest' : 'Budapest';
        }
        $countyName = $countyId > 0 ? reg_county_name($countyId) : null;
        $parts = array();
        if (is_string($cityName) && $cityName !== '') {
            $parts[] = $cityName;
        }
        if (is_string($countyName) && $countyName !== '' && $countyName !== 'Egyéb') {
            $parts[] = $countyName;
        }
        return implode(', ', $parts);
    }

    if ($continent === '5000') {
        if ($county === '' || $county === '5000') {
            return 'Egyéb európai ország';
        }
        $countryId = ctype_digit($county) ? (int) $county : 0;
        $country = $countryId > 0 ? reg_county_name($countryId) : null;
        if ($country === 'Egyéb') {
            $country = null;
        }
        $parts = array();
        if (is_string($cityName) && $cityName !== '') {
            $parts[] = $cityName;
        }
        if (is_string($country) && $country !== '') {
            $parts[] = $country;
        }
        return implode(', ', $parts);
    }

    return '';
}

function reg_ai_budapest_district_name(string $city): string
{
    if (preg_match('/^-([1-9]|1[0-9]|2[0-3])$/', $city, $match) !== 1) {
        return '';
    }
    return reg_integer_to_roman((int) $match[1]) . '. kerület';
}

/**
 * @param array<int|string, mixed> $reg
 * @return array<string, string>
 */
function reg_ai_bio_facts(array $reg, ?string $cityName): array
{
    $step1 = reg_ai_step($reg, 1);
    $step3 = reg_ai_step($reg, 3);
    $step5 = reg_ai_step($reg, 5);
    $step6 = reg_ai_step($reg, 6);
    $step7 = reg_ai_step($reg, 7);

    $facts = array();
    $name = trim((string) ($step3['name'] ?? ''));
    if ($name !== '') {
        $facts['Keresztnév'] = $name;
    }

    $who = reg_ai_person((string) ($step1['gender'] ?? ''));
    $seek = reg_ai_sought((string) ($step1['searched_gender'] ?? ''));
    if ($who !== '' && $seek !== '') {
        $facts['Bemutatkozó'] = $who . ' vagyok, ' . $seek . ' keresek';
    } elseif ($who !== '') {
        $facts['Bemutatkozó'] = $who . ' vagyok';
    }

    $age = reg_age_years(
        (string) ($step3['birth_y'] ?? ''),
        (string) ($step3['birth_m'] ?? ''),
        (string) ($step3['birth_d'] ?? '')
    );
    if ($age !== null) {
        $facts['Életkor'] = $age . ' éves';
    }

    $place = reg_ai_place_label(
        (string) ($step3['continent'] ?? ''),
        (string) ($step3['county'] ?? ''),
        (string) ($step3['city'] ?? ''),
        $cityName
    );
    if ($place !== '') {
        $facts['Lakhely'] = $place;
    }

    reg_ai_put($facts, 'Családi állapot', (string) ($step5['marital_status'] ?? ''));
    reg_ai_put($facts, 'Gyerekek', (string) ($step5['children'] ?? ''));
    reg_ai_put($facts, 'Végzettség', (string) ($step6['school'] ?? ''));
    reg_ai_put($facts, 'Foglalkozás', (string) ($step6['job'] ?? ''));
    $height = trim((string) ($step7['height'] ?? ''));
    if ($height !== '') {
        $facts['Magasság'] = $height . ' cm';
    }
    reg_ai_put($facts, 'Gyermeket szeretne', (string) ($step5['children_want'] ?? ''));
    reg_ai_put($facts, 'Munkavégzés', (string) ($step6['job_type'] ?? ''));
    reg_ai_put($facts, 'Alkat', (string) ($step7['build'] ?? ''));
    reg_ai_put($facts, 'Humor', (string) ($step7['humor'] ?? ''));
    reg_ai_put($facts, 'Hajszín', (string) ($step7['hair_color'] ?? ''));
    reg_ai_put($facts, 'Dohányzás', (string) ($step7['smoking'] ?? ''));

    return $facts;
}

/**
 * @param array<int|string, mixed> $reg
 * @return array<string, string>
 */
function reg_ai_step(array $reg, int $step): array
{
    if (isset($reg[$step]) && is_array($reg[$step])) {
        return $reg[$step];
    }
    $key = (string) $step;
    if (isset($reg[$key]) && is_array($reg[$key])) {
        return $reg[$key];
    }
    return array();
}

/**
 * @param array<string, string> $facts
 */
function reg_ai_put(array &$facts, string $label, string $value): void
{
    $value = trim($value);
    if ($value !== '') {
        $facts[$label] = $value;
    }
}

function reg_ai_person(string $gender): string
{
    if ($gender === 'male') {
        return 'férfi';
    }
    if ($gender === 'female') {
        return 'nő';
    }
    return '';
}

function reg_ai_sought(string $gender): string
{
    if ($gender === 'male') {
        return 'férfit';
    }
    if ($gender === 'female') {
        return 'nőt';
    }
    return '';
}

/**
 * @param array<string, string> $facts
 */
function reg_ai_bio_prompt(array $facts): string
{
    $lines = array();
    foreach ($facts as $label => $value) {
        $lines[] = $label . ': ' . $value;
    }
    $block = implode("\n", $lines);

    return <<<PROMPT
Írj három magyar bemutatkozó szöveget egy társkereső profilra. A szövegek egyes szám első személyben legyenek.

Csak az alábbi tényeket használd. Ne találj ki hobbit, munkát, családi állapotot, lakóhelyet vagy más adatot. Ne írj telefonszámot, email címet, linket vagy közösségi profilt. Ha egy adat nincs megadva, hagyd ki, ne írj róla.

A három szöveg stílusa:
- friendly: barátságos, meleg hang
- concise: tömör, lényegre törő
- humorous: könnyed, finom humor, nem gúnyos

Mindegyik szöveg 100 és 900 karakter között legyen. A válasz kizárólag JSON, a kulcsok: friendly, concise, humorous. A kulcsok értéke csak a bemutatkozó szöveg.

Tények:
{$block}
PROMPT;
}

/**
 * @return array{friendly: string, concise: string, humorous: string}|null
 */
function reg_ai_parse_suggestions(string $raw): ?array
{
    $raw = trim($raw);
    if (str_starts_with($raw, '```')) {
        $raw = preg_replace('/^```(?:json)?\s*/', '', $raw) ?? $raw;
        $raw = preg_replace('/\s*```$/', '', $raw) ?? $raw;
        $raw = trim($raw);
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');
        if ($start === false || $end === false || $end <= $start) {
            return null;
        }
        $decoded = json_decode(substr($raw, $start, $end - $start + 1), true);
    }
    if (!is_array($decoded)) {
        return null;
    }
    $out = array();
    foreach (array('friendly', 'concise', 'humorous') as $key) {
        if (!isset($decoded[$key]) || !is_string($decoded[$key])) {
            return null;
        }
        $text = trim($decoded[$key]);
        $length = reg_ai_strlen($text);
        // A prompt 100–900 karaktert kér. Kevés tényből a modell rövidebbet
        // ad, a hosszú változat pedig átlépheti a 900-at. 40 alatt nem szöveg.
        if ($length < 40 || $length > 1600) {
            return null;
        }
        $out[$key] = $text;
    }
    return $out;
}

/**
 * A gondolat-részt kihagyja. A kész szöveg nem mindig a parts[0].
 *
 * @param array<string, mixed> $decoded
 */
function reg_ai_response_text(array $decoded): string
{
    $parts = $decoded['candidates'][0]['content']['parts'] ?? null;
    if (!is_array($parts)) {
        return '';
    }
    $chunks = array();
    foreach ($parts as $part) {
        if (!is_array($part) || !empty($part['thought'])) {
            continue;
        }
        if (isset($part['text']) && is_string($part['text']) && $part['text'] !== '') {
            $chunks[] = $part['text'];
        }
    }
    return implode("\n", $chunks);
}

/**
 * @param array{friendly: string, concise: string, humorous: string} $parsed
 * @return list<array{title: string, body: string}>
 */
function reg_ai_suggestion_payload(array $parsed): array
{
    $rows = array();
    foreach (REG_AI_BIO_TITLES as $key => $title) {
        $rows[] = array('title' => $title, 'body' => $parsed[$key]);
    }
    return $rows;
}

/**
 * @return array{friendly: string, concise: string, humorous: string}|null
 */
function reg_ai_generate(string $prompt, string $model, string $channel = 'reg_ai_bio'): ?array
{
    $model = reg_ai_env_value($model);
    $apiKey = defined('GEMINI_API_KEY') ? reg_ai_env_value((string) GEMINI_API_KEY) : '';
    if ($apiKey === '' || $model === '') {
        app_log($channel, 'missing api key or model');
        return null;
    }
    if (!reg_ai_model_name_ok($model)) {
        app_log($channel, 'rejected model name');
        return null;
    }

    $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
        . rawurlencode($model)
        . ':generateContent?key='
        . rawurlencode($apiKey);

    $body = json_encode(array(
        'contents' => array(
            array('parts' => array(array('text' => $prompt))),
        ),
        'generationConfig' => array(
            'temperature' => 0.8,
            'maxOutputTokens' => 4096,
            'responseMimeType' => 'application/json',
        ),
    ), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($body) || $body === '') {
        app_log($channel, 'request encode failed model=' . $model);
        return null;
    }

    // Kikapcsolt set_time_limit() PHP 8-on Error, abból Belső szerverhiba lesz.
    if (function_exists('set_time_limit')) {
        @set_time_limit(80);
    }
    try {
        $posted = reg_ai_post($url, $body);
    } catch (Throwable $e) {
        reg_ai_log_throwable($channel, 'post', $e);
        return null;
    }
    $raw = $posted['raw'];
    $status = $posted['status'];
    $curlError = $posted['error'];

    if (!is_string($raw) || $raw === '') {
        app_log($channel, 'empty response model=' . $model . ' curl=' . $curlError);
        return null;
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        app_log($channel, 'non-json response model=' . $model . ' http=' . $status);
        return null;
    }
    if ($status !== 200 || isset($decoded['error'])) {
        $message = '';
        if (isset($decoded['error']['message']) && is_string($decoded['error']['message'])) {
            $message = $decoded['error']['message'];
        }
        app_log($channel, 'model error model=' . $model . ' http=' . $status . ' ' . reg_ai_log_clip($message));
        return null;
    }

    $block = '';
    if (isset($decoded['promptFeedback']['blockReason']) && is_string($decoded['promptFeedback']['blockReason'])) {
        $block = $decoded['promptFeedback']['blockReason'];
    }
    $finish = '';
    if (isset($decoded['candidates'][0]['finishReason']) && is_string($decoded['candidates'][0]['finishReason'])) {
        $finish = $decoded['candidates'][0]['finishReason'];
    }
    if ($block !== '' || $finish === 'SAFETY' || $finish === 'RECITATION' || $finish === 'BLOCKLIST') {
        app_log($channel, 'blocked model=' . $model . ' finish=' . $finish . ' block=' . $block);
        return null;
    }

    $text = reg_ai_response_text($decoded);
    $parsed = reg_ai_parse_suggestions($text);
    if ($parsed === null) {
        app_log(
            $channel,
            'unusable text model=' . $model . ' finish=' . $finish
            . ' rawlen=' . strlen($text) . ' head=' . reg_ai_log_clip($text)
        );
        return null;
    }
    return $parsed;
}

/**
 * @return array{raw: string, status: int, error: string}
 */
function reg_ai_post(string $url, string $body): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch === false) {
            return array('raw' => '', 'status' => 0, 'error' => 'curl init');
        }
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
        ));
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        return array('raw' => is_string($raw) ? $raw : '', 'status' => $status, 'error' => $error);
    }

    if (!ini_get('allow_url_fopen')) {
        return array('raw' => '', 'status' => 0, 'error' => 'curl missing');
    }
    $context = stream_context_create(array(
        'http' => array(
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => $body,
            'timeout' => 60,
            'ignore_errors' => true,
        ),
    ));
    $raw = @file_get_contents($url, false, $context);
    $status = 0;
    if (isset($http_response_header[0]) && is_string($http_response_header[0])
        && preg_match('/\s(\d{3})\s/', $http_response_header[0], $match) === 1) {
        $status = (int) $match[1];
    }
    if (!is_string($raw)) {
        return array('raw' => '', 'status' => $status, 'error' => 'stream');
    }
    return array('raw' => $raw, 'status' => $status, 'error' => '');
}

function reg_ai_throwable_line(string $step, Throwable $e): string
{
    return $step . ' ' . $e::class . ' ' . basename($e->getFile()) . ':' . $e->getLine()
        . ' ' . reg_ai_log_clip($e->getMessage());
}

function reg_ai_log_throwable(string $channel, string $step, Throwable $e): void
{
    app_log($channel, reg_ai_throwable_line($step, $e));
}

function reg_ai_log_clip(string $message): string
{
    $message = preg_replace('/\s+/', ' ', $message) ?? $message;
    if (strlen($message) > 300) {
        return substr($message, 0, 300);
    }
    return $message;
}
