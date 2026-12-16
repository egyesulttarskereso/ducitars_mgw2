<?php
/**
 * Profil visszaélés jelentése. A ducitars_logs.profile_report táblát
 * kézzel kell létrehozni. A kód nem futtat DDL-t. Minden olvasás és
 * írás a masteren megy.
 */

require_once __DIR__ . '/profile.php';
require_once __DIR__ . '/reg_profile.php';

const PROFILE_REPORT_REASON_ERROR = 'Írd le röviden, miért jelented a profilt.';
const PROFILE_REPORT_REPEAT_ERROR = 'Ezt a profilt az elmúlt 24 órában már jelentetted. Megkaptuk a bejelentésedet, és dolgozunk rajta.';

/**
 * @return array{error: string, status: int}|array{member_id: int, reason: string}
 */
function profile_report_parse(?array $json): array
{
    $bad = array('error' => 'bad_request', 'status' => 400);
    if (!is_array($json) || !array_key_exists('member_id', $json) || !array_key_exists('reason', $json)) {
        return $bad;
    }
    $memberId = profile_parse_id($json['member_id']);
    if ($memberId === null || !is_string($json['reason'])) {
        return $bad;
    }
    $reason = profile_report_reason($json['reason']);
    if ($reason === null) {
        return array('error' => PROFILE_REPORT_REASON_ERROR, 'status' => 400);
    }
    return array('member_id' => $memberId, 'reason' => $reason);
}

function profile_report_reason(string $value): ?string
{
    $text = trim($value);
    $length = profile_len($text);
    if ($length < 10 || $length > 500 || preg_match('/\p{L}/u', $text) !== 1) {
        return null;
    }
    return $text;
}

function profile_report_now(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Y-m-d H:i:s');
}

function profile_report_recent(string $previous, string $now): bool
{
    $zone = new DateTimeZone('Europe/Budapest');
    $prev = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $previous, $zone);
    $nowDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $now, $zone);
    if ($prev === false || $nowDt === false) {
        return false;
    }
    return $prev > $nowDt->modify('-24 hours');
}

function profile_report_slug(string $name): string
{
    $name = reg_strip_accents(trim($name));
    $name = preg_replace('/\s+/u', '-', $name);
    if (!is_string($name)) {
        return 'tag';
    }
    $name = preg_replace('/[^A-Za-z0-9-]+/', '-', $name);
    if (!is_string($name)) {
        return 'tag';
    }
    $name = trim($name, '-');
    return $name === '' ? 'tag' : $name;
}

function profile_report_url(string $name, int $memberId): string
{
    $site = rtrim((string) SITE_URL, '/');
    return $site . '/adatlap-' . profile_report_slug($name) . '-c' . $memberId . '.html';
}

function profile_report_h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * @return array{subject: string, body: string}
 */
function profile_report_mail(
    int $reporterId,
    string $reporterName,
    int $reportedId,
    string $reportedName,
    string $when,
    string $reason
): array {
    $reporterUrl = profile_report_url($reporterName, $reporterId);
    $reportedUrl = profile_report_url($reportedName, $reportedId);
    $reporterHref = profile_report_h($reporterUrl);
    $reportedHref = profile_report_h($reportedUrl);
    $body = 'Bejelentő: <a href="' . $reporterHref . '">' . $reporterHref . '</a><br><br>'
        . 'Bejelentett: <a href="' . $reportedHref . '">' . $reportedHref . '</a><br><br>'
        . 'Időpont: ' . profile_report_h($when) . '<br><br>'
        . 'Indoklás:<br>' . nl2br(profile_report_h($reason), false);
    return array(
        'subject' => 'Profil jelentése: ' . $reportedId,
        'body' => $body,
    );
}

function profile_report_member_sql(): string
{
    return 'SELECT name FROM members WHERE id = ? LIMIT 1';
}

function profile_report_recent_sql(string $logsDb): string
{
    return 'SELECT reported_at FROM `' . $logsDb . '`.`profile_report` WHERE reporter_id = ? AND reported_id = ? ORDER BY reported_at DESC LIMIT 1';
}

function profile_report_insert_sql(string $logsDb): string
{
    return 'INSERT INTO `' . $logsDb . '`.`profile_report` (reporter_id, reported_id, reported_at, reason) VALUES (?, ?, ?, ?)';
}

/**
 * @param array{member_id: int, reason: string} $parsed
 */
function profile_report_deliver(int $reporterId, array $parsed): void
{
    $reportedId = $parsed['member_id'];
    if ($reporterId === $reportedId) {
        json_response(array('success' => false, 'error' => 'self'), 400);
    }
    $logsDb = defined('DB_LOGS_DBNAME') ? shard_safe_db_name((string) DB_LOGS_DBNAME) : null;
    if ($logsDb === null) {
        app_log('profile_report', 'logs db member=' . $reporterId);
        json_response(array('success' => false, 'error' => 'server'), 500);
    }
    $reported = profile_one('profile report member', profile_report_member_sql(), 'i', array($reportedId), false);
    if ($reported === null) {
        json_response(array('success' => false, 'error' => 'not_found'), 404);
    }
    $reporter = profile_one('profile report sender', profile_report_member_sql(), 'i', array($reporterId), false);
    $reporterName = is_array($reporter) ? profile_utf((string) $reporter['name']) : '';
    $reportedName = profile_utf((string) $reported['name']);
    $now = profile_report_now();
    $prior = profile_one(
        'profile report recent',
        profile_report_recent_sql($logsDb),
        'ii',
        array($reporterId, $reportedId),
        false
    );
    if (is_array($prior) && profile_report_recent((string) $prior['reported_at'], $now)) {
        json_response(array('success' => false, 'error' => PROFILE_REPORT_REPEAT_ERROR), 409);
    }
    profile_exec(
        'profile report insert',
        profile_report_insert_sql($logsDb),
        'iiss',
        array($reporterId, $reportedId, $now, to_db_charset($parsed['reason']))
    );
    $mail = profile_report_mail($reporterId, $reporterName, $reportedId, $reportedName, $now, $parsed['reason']);
    $to = defined('SPAM_ALERT_EMAIL') ? trim((string) SPAM_ALERT_EMAIL) : '';
    if ($to === '' || !send_site_mail($to, $mail['subject'], $mail['body'], true)) {
        app_log('profile_report', 'mail member=' . $reporterId);
    }
    json_response(array('success' => true), 200);
}
