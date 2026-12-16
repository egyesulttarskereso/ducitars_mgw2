<?php
/**
 * POST /profile_ai_bio
 *
 * Bejelentkezett VIP tag bemutatkozó vagy ideális-jelölt szövege.
 * A tényeket a kliens küldi, a promptot a szerver írja. Fülönként
 * három sikeres generálás naptári naponként (Europe/Budapest, 0:00).
 * A modell hibája nem fogyaszt keretet. A siker sora menti a promptot
 * és a három szöveget.
 *
 * Fejlécek: X-API-KEY, X-USER-AUTH
 * Body: { vip, kind: myself|ideal, facts: { ... }, previous?: { friendly?, concise?, humorous? } }
 * A previous csak újrageneráláskor jön. Üres vagy hiányzó kulcs nem kerül a promptba.
 * A vip boolt a kliens adja, a szerver nem nézi az előfizetést.
 * 200: { success, friendly, concise, humorous, suggestions }
 * 200: { success, exhausted: true }
 * 400: hibás kind, hiányzó vip, vagy üres myself facts
 * 401: token
 * 403: a kliens vip mezője false (vip_required), a keret nem fogy
 * 500: Az AI segítő most nem elérhető.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('profile_ai_bio');
require_once __DIR__ . '/../lib/session_token.php';
require_once __DIR__ . '/../lib/shard_tables.php';
require_once __DIR__ . '/../lib/profile_ai_bio.php';

try {
    require_api_key();

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_response(array('success' => false, 'error' => 'Nem engedélyezett metódus'), 405);
    }

    require_user_auth();
    $memberId = (int) $_SESSION['sess_member_id'];
    if ($memberId <= 0) {
        json_response(array('success' => false, 'error' => 'A munkamenet lejárt'), 401);
    }

    $prepared = profile_ai_prepare(profile_ai_body());
    if (isset($prepared['error'])) {
        json_response(array('success' => false, 'error' => $prepared['error']), 400);
    }

    if ($prepared['vip'] !== true) {
        json_response(array('success' => false, 'error' => 'vip_required'), 403);
    }

    $kind = $prepared['kind'];
    $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest'));
    $day = profile_ai_day_bounds($now);
    if (profile_ai_used($memberId, $kind, $day['from'], $day['until']) >= PROFILE_AI_BIO_LIMIT) {
        json_response(array('success' => true, 'exhausted' => true));
    }

    $prompt = profile_ai_prompt($kind, $prepared['facts'], $prepared['previous']);
    $parsed = reg_ai_generate($prompt, GEMINI_HELPER_MODEL, 'profile_ai_bio');
    if ($parsed === null && GEMINI_HELPER_MODEL_FALLBACK !== '' && GEMINI_HELPER_MODEL_FALLBACK !== GEMINI_HELPER_MODEL) {
        $parsed = reg_ai_generate($prompt, GEMINI_HELPER_MODEL_FALLBACK, 'profile_ai_bio');
    }
    if ($parsed === null) {
        json_response(array('success' => false, 'error' => 'Az AI segítő most nem elérhető.'), 500);
    }

    profile_ai_save($memberId, $kind, $now->format('Y-m-d H:i:s'), $prompt, profile_ai_stored_response($parsed));
    json_response(profile_ai_response($parsed));
} catch (ApiResponseException $e) {
    throw $e;
} catch (Throwable $e) {
    reg_ai_log_throwable('profile_ai_bio', 'uncaught', $e);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * @return array<string, mixed>
 */
function profile_ai_body(): array
{
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '') {
        return array();
    }
    $json = json_decode($raw, true);
    if (!is_array($json)) {
        json_response(array('success' => false, 'error' => 'Hibás kérés'), 400);
    }
    return $json;
}

function profile_ai_logs_db(): string
{
    $logsDb = defined('DB_LOGS_DBNAME') ? shard_safe_db_name((string) DB_LOGS_DBNAME) : null;
    if ($logsDb === null) {
        app_log('profile_ai_bio', 'logs db');
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    return $logsDb;
}

function profile_ai_used(int $memberId, string $kind, string $from, string $until): int
{
    // A keret a saját friss sorait számolja. A slave késése egy negyedik
    // hívást is átengedne, ezért a masterről olvas.
    $row = profile_ai_count($memberId, $kind, $from, $until, true);
    if ($row === null) {
        return 0;
    }
    return (int) $row['used'];
}

/**
 * Hiányzó tábla vagy a régi számláló alak (nincs id/prompt) 500-at adna
 * még a modell előtt. Ilyenkor a naplóalak létrejön, a régi számláló elvész.
 *
 * @return array<string, mixed>|null
 */
function profile_ai_count(int $memberId, string $kind, string $from, string $until, bool $repair): ?array
{
    $logsDb = profile_ai_logs_db();
    $sql = profile_ai_quota_read_sql($logsDb);
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        $errno = db()->errno;
        if ($repair && profile_ai_schema_errno($errno) && profile_ai_repair_table($logsDb, $errno)) {
            return profile_ai_count($memberId, $kind, $from, $until, false);
        }
        app_log('profile_ai_bio', 'prepare errno=' . $errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->bind_param('isss', $memberId, $kind, $from, $until);
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        if ($repair && profile_ai_schema_errno($errno) && profile_ai_repair_table($logsDb, $errno)) {
            return profile_ai_count($memberId, $kind, $from, $until, false);
        }
        app_log('profile_ai_bio', 'execute errno=' . $errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        app_log('profile_ai_bio', 'result errno=' . $errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    if (!is_array($row)) {
        return null;
    }
    return $row;
}

function profile_ai_repair_table(string $logsDb, int $errno): bool
{
    if ($errno === 1054) {
        $dropped = db()->query(profile_ai_drop_sql($logsDb));
        if ($dropped === false) {
            app_log('profile_ai_bio', 'drop errno=' . db()->errno);
            return false;
        }
    }
    $created = db()->query(profile_ai_create_sql($logsDb));
    if ($created === false) {
        app_log('profile_ai_bio', 'create errno=' . db()->errno);
        return false;
    }
    return true;
}

function profile_ai_save(int $memberId, string $kind, string $at, string $prompt, string $response): void
{
    $sql = profile_ai_insert_sql(profile_ai_logs_db());
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('profile_ai_bio', 'insert prepare errno=' . db()->errno);
        return;
    }
    $promptDb = to_db_charset($prompt);
    $responseDb = to_db_charset($response);
    $stmt->bind_param('issss', $memberId, $kind, $at, $promptDb, $responseDb);
    if (!$stmt->execute()) {
        app_log('profile_ai_bio', 'insert execute errno=' . $stmt->errno);
    }
    $stmt->close();
}
