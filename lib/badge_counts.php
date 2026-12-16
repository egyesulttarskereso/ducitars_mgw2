<?php
/**
 * Badge számlálók. A push és a POST /badge_counts ugyanazt hívja.
 * Az idő Europe/Budapest fali óra, ahogy az event_log.when és a
 * members_last_login_time.last_login_time (MySQL NOW()).
 * Az olvasatlan levél és az eseményszám a masterről jön. A slave
 * késése elrejtené a friss levelet.
 */

require_once __DIR__ . '/shard_tables.php';

function badge_parse_time(string $value): ?string
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    $zone = new DateTimeZone('Europe/Budapest');
    try {
        if (preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/', $value) === 1) {
            $dt = new DateTimeImmutable($value);
        } else {
            $dt = new DateTimeImmutable($value, $zone);
        }
    } catch (Exception $e) {
        return null;
    }
    return $dt->setTimezone($zone)->format('Y-m-d H:i:s');
}

/**
 * A két tárolt határ közül a későbbi. Üres és a nulla dátum hiányzónak számít.
 * Mindkettő hiányzik: null, a hívó ilyenkor nem számolja a teljes történetet.
 */
function badge_later_cutoff(?string $previousLoginAt, ?string $kapcsolataimSeenAt): ?string
{
    $times = array();
    foreach (array($previousLoginAt, $kapcsolataimSeenAt) as $value) {
        if ($value === null) {
            continue;
        }
        $value = trim($value);
        if ($value === '' || $value === '0000-00-00 00:00:00') {
            continue;
        }
        $times[] = $value;
    }
    if ($times === array()) {
        return null;
    }
    return max($times);
}

/**
 * Csak a kapott oszlopot írja. $column allowlist: previous_login_at vagy kapcsolataim_seen_at.
 */
function badge_cursor_set(int $memberId, string $column, string $mysqlDt): void
{
    if ($column !== 'previous_login_at' && $column !== 'kapcsolataim_seen_at') {
        return;
    }
    $sql = "INSERT INTO mgw2_badge_cursors (member_id, {$column}) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE {$column} = VALUES({$column})";
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('badge', 'cursor set prepare member=' . $memberId . ' errno=' . db()->errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->bind_param('is', $memberId, $mysqlDt);
    if (!$stmt->execute()) {
        app_log('badge', 'cursor set fail member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->close();
}

/**
 * A két határ közül a későbbi, vagy null ha egyik sincs meg.
 * $failed igaz, ha a lekérdezés nem futott le. $fatal hamisnál nem állítja meg a kérést.
 */
function badge_cursor_cutoff(int $memberId, bool $fatal = true, ?bool &$failed = null): ?string
{
    $failed = false;
    $stmt = db()->prepare(
        'SELECT previous_login_at, kapcsolataim_seen_at FROM mgw2_badge_cursors WHERE member_id = ?'
    );
    if ($stmt === false) {
        $failed = true;
        app_log('badge', 'cursor read prepare member=' . $memberId . ' errno=' . db()->errno);
        if ($fatal) {
            json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
        }
        return null;
    }
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        $failed = true;
        app_log('badge', 'cursor read fail member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        if ($fatal) {
            json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
        }
        return null;
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!is_array($row)) {
        return null;
    }
    $previous = isset($row['previous_login_at']) ? (string) $row['previous_login_at'] : null;
    $seen = isset($row['kapcsolataim_seen_at']) ? (string) $row['kapcsolataim_seen_at'] : null;
    return badge_later_cutoff($previous, $seen);
}

/** mail_0567 alak. Nem illő név: null. A képlet a shard_mail_table()-ben van. */
function badge_mail_table(int $memberId): ?string
{
    return shard_mail_table($memberId);
}

function badge_mail_db_name(): ?string
{
    if (!defined('DB_MAIL_DBNAME')) {
        return null;
    }
    $name = (string) DB_MAIL_DBNAME;
    if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
        return null;
    }
    return $name;
}

function badge_unread_sql(string $dbName, string $table): string
{
    return 'SELECT COUNT(id) AS cnt FROM `' . $dbName . '`.`' . $table . '`
            WHERE recipient_id = ? AND sender_id <> ? AND owner_id = ?
              AND status = \'Unread\' AND folder_name <> \'Szemetes\'';
}

function badge_event_count_sql(): string
{
    return 'SELECT COUNT(*) AS cnt FROM (
                SELECT who FROM event_log
                WHERE whom = ? AND who <> ? AND `when` > ?
                GROUP BY who
            ) t';
}

function badge_count_row(mysqli_stmt $stmt): int
{
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    if (!is_array($row) || !isset($row['cnt'])) {
        return 0;
    }
    return (int) $row['cnt'];
}

/** Hiba és $fatal hamis: null. A push ilyenkor nem megy ki, a jelvény nem nullázódik. */
function badge_unread_message_count(int $memberId, bool $fatal = true): ?int
{
    $table = badge_mail_table($memberId);
    $dbName = badge_mail_db_name();
    if ($table === null || $dbName === null) {
        app_log('badge', 'mail table member=' . $memberId);
        return 0;
    }
    $stmt = db()->prepare(badge_unread_sql($dbName, $table));
    if ($stmt === false) {
        app_log('badge', 'mail count prepare member=' . $memberId . ' errno=' . db()->errno);
        if ($fatal) {
            json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
        }
        return null;
    }
    $stmt->bind_param('iii', $memberId, $memberId, $memberId);
    if (!$stmt->execute()) {
        app_log('badge', 'mail count fail member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        if ($fatal) {
            json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
        }
        return null;
    }
    return badge_count_row($stmt);
}

function badge_remaining_sql(): string
{
    return 'SELECT subscription_remaining_mails FROM members_counters WHERE id = ?';
}

/** Nincs sor: 0. A mező tinyint, 0–255. Hiba és $fatal hamis: null. */
function badge_remaining_mails(int $memberId, bool $fatal = true): ?int
{
    $stmt = db()->prepare(badge_remaining_sql());
    if ($stmt === false) {
        app_log('badge', 'remaining prepare member=' . $memberId . ' errno=' . db()->errno);
        if ($fatal) {
            json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
        }
        return null;
    }
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        app_log('badge', 'remaining fail member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        if ($fatal) {
            json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
        }
        return null;
    }
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    if (!is_array($row) || !isset($row['subscription_remaining_mails'])) {
        return 0;
    }
    return (int) $row['subscription_remaining_mails'];
}

function badge_new_event_count(int $memberId, bool $fatal = true): ?int
{
    $failed = false;
    $cutoff = badge_cursor_cutoff($memberId, $fatal, $failed);
    if ($failed) {
        return null;
    }
    if ($cutoff === null) {
        return 0;
    }
    $stmt = db()->prepare(badge_event_count_sql());
    if ($stmt === false) {
        app_log('badge', 'event count prepare member=' . $memberId . ' errno=' . db()->errno);
        if ($fatal) {
            json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
        }
        return null;
    }
    $stmt->bind_param('iis', $memberId, $memberId, $cutoff);
    if (!$stmt->execute()) {
        app_log('badge', 'event count fail member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        if ($fatal) {
            json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
        }
        return null;
    }
    return badge_count_row($stmt);
}

/**
 * $fatal hamis: lekérdezési hiba null, a hívó nem küld push-t.
 *
 * @return array{unread_messages: int, new_events: int, remaining_mails: int}|null
 */
function badge_counts_for_member(int $memberId, bool $fatal = true): ?array
{
    $unread = badge_unread_message_count($memberId, $fatal);
    $events = badge_new_event_count($memberId, $fatal);
    $remaining = badge_remaining_mails($memberId, $fatal);
    if ($unread === null || $events === null || $remaining === null) {
        return null;
    }
    return array(
        'unread_messages' => $unread,
        'new_events' => $events,
        'remaining_mails' => $remaining,
    );
}
