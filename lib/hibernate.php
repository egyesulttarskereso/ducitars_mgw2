<?php
/**
 * Hibernálás. Az active tag members_datas sora a hibernált táblába megy,
 * a státusz hibernated. A fotófájl, a posta és a kapcsolat marad.
 * A refresh tokenek törlődnek. A badge kurzor marad.
 */

require_once __DIR__ . '/shard_tables.php';

function hibernate_fail(int $memberId, string $step, int $errno): never
{
    app_log('hibernate', $step . ' errno=' . $errno . ' member=' . $memberId);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

function hibernate_error(string $message, int $status): never
{
    json_response(array('success' => false, 'error' => $message), $status);
}

/** Csak az active tag hibernálható. */
function hibernate_status_error(string $status): ?string
{
    if ($status === 'active') {
        return null;
    }
    return 'A profil nem hibernálható';
}

function hibernate_member_sql(): string
{
    return 'SELECT status FROM members WHERE id = ? LIMIT 1';
}

function hibernate_insert_sql(): string
{
    return 'INSERT INTO members_datas_hibernated SELECT * FROM members_datas WHERE id = ?';
}

function hibernate_delete_source_sql(): string
{
    return 'DELETE FROM members_datas WHERE id = ?';
}

function hibernate_newbie_sql(string $column): ?string
{
    if ($column !== 'recipient_id' && $column !== 'newbie_id') {
        return null;
    }
    return 'DELETE FROM newbieq WHERE ' . $column . ' = ?';
}

function hibernate_qualified(string $database, string $table): ?string
{
    if (shard_safe_db_name($database) === null || preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1) {
        return null;
    }
    return '`' . $database . '`.`' . $table . '`';
}

function hibernate_photo_side_sql(string $database, string $table): ?string
{
    if ($table !== 'photo_moderator' && $table !== 'photo_offer') {
        return null;
    }
    $qualified = hibernate_qualified($database, $table);
    if ($qualified === null) {
        return null;
    }
    return 'DELETE FROM ' . $qualified . ' WHERE user_id = ?';
}

function hibernate_status_sql(): string
{
    return "UPDATE members SET status = 'hibernated' WHERE id = ?";
}

function hibernate_moderator_sql(): string
{
    return 'DELETE FROM moderator WHERE user_id = ?';
}

function hibernate_online_sql(): string
{
    return 'DELETE FROM users_online WHERE sess_member_id = ?';
}

function hibernate_online_mgw_sql(): string
{
    return 'DELETE FROM users_online_mgw WHERE sess_member_id = ?';
}

function hibernate_refresh_sql(): string
{
    return 'DELETE FROM mgw2_refresh_tokens WHERE member_id = ?';
}

/**
 * @return array{subject: string, body: string}
 */
function hibernate_mail(string $name): array
{
    $name = trim(str_replace(array("\r", "\n"), ' ', $name));
    $nameHtml = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $site = rtrim((string) SITE_URL, '/');
    $siteHtml = htmlspecialchars($site, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $title = htmlspecialchars((string) HEAD_TITLE, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $body = 'Kedves ' . $nameHtml . '!<br><br>'
        . 'Sikeresen hibernáltad állapotodat, így mostantól az adatlapod senki sem láthatja, valamint nem szerepelsz a keresési találatok között sem, azonban esetleges VIP tagságod lejárata nem változik. '
        . 'Mivel nem törölted magad, így ha ismét szükséged lenne szolgáltatásunkra, akkor egész egyszerűen csak újra be kell jelentkezned eddig használt e-mail címeddel és jelszavaddal a társkeresőbe, ezzel újra aktiválod adatlapod.<br><br>'
        . 'Köszönjük, hogy minket választottál!<br><br>'
        . $title . ' - <a href="' . $siteHtml . '" target="_blank">' . $siteHtml . '</a>';
    return array(
        'subject' => HEAD_TITLE . ' - Tagságod hibernálása sikeres',
        'body' => $body,
    );
}

/**
 * @param list<mixed> $params
 */
function hibernate_bind(mysqli_stmt $stmt, string $types, array $params): bool
{
    if ($types === '') {
        return true;
    }
    $refs = array();
    foreach ($params as $i => $value) {
        $refs[$i] = &$params[$i];
    }
    return $stmt->bind_param($types, ...$refs);
}

/**
 * @param list<mixed> $params
 */
function hibernate_exec(int $memberId, string $step, string $sql, string $types, array $params, bool $required): int
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        if ($required) {
            hibernate_fail($memberId, $step . ' prepare', $db->errno);
        }
        app_log('hibernate', $step . ' prepare errno=' . $db->errno . ' member=' . $memberId);
        return -1;
    }
    if (!hibernate_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        if ($required) {
            hibernate_fail($memberId, $step, $errno);
        }
        app_log('hibernate', $step . ' errno=' . $errno . ' member=' . $memberId);
        return -1;
    }
    $affected = $stmt->affected_rows;
    $stmt->close();
    return $affected;
}

/**
 * @return list<array<string, mixed>>
 */
function hibernate_rows(int $memberId, string $step, string $sql, string $types, array $params): array
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        hibernate_fail($memberId, $step . ' prepare', $db->errno);
    }
    if (!hibernate_bind($stmt, $types, $params) || !$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        hibernate_fail($memberId, $step, $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        hibernate_fail($memberId, $step . ' result', $errno);
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

function hibernate_sql(int $memberId, string $step, ?string $sql): string
{
    if ($sql === null) {
        hibernate_fail($memberId, $step . ' sql', 0);
    }
    return $sql;
}

function hibernate_send(int $memberId, string $email, string $name): void
{
    $mail = hibernate_mail($name);
    if ($email === '' || !send_site_mail($email, $mail['subject'], $mail['body'], true)) {
        app_log('hibernate', 'level member=' . $memberId);
    }
}

function hibernate_run(int $memberId): void
{
    if ($memberId < 1) {
        hibernate_fail($memberId, 'bemenet', 0);
    }

    $member = hibernate_rows($memberId, 'members', hibernate_member_sql(), 'i', array($memberId));
    if (!isset($member[0]['status'])) {
        hibernate_fail($memberId, 'nincs members', 0);
    }
    $blocked = hibernate_status_error((string) $member[0]['status']);
    if ($blocked !== null) {
        hibernate_error($blocked, 409);
    }

    foreach (array('recipient_id', 'newbie_id') as $column) {
        $sql = hibernate_sql($memberId, 'newbieq', hibernate_newbie_sql($column));
        hibernate_exec($memberId, 'newbieq', $sql, 'i', array($memberId), true);
    }

    $copied = hibernate_exec($memberId, 'athelyez', hibernate_insert_sql(), 'i', array($memberId), true);
    if ($copied < 1) {
        hibernate_fail($memberId, 'athelyez ures', 0);
    }
    hibernate_exec($memberId, 'forras', hibernate_delete_source_sql(), 'i', array($memberId), true);

    $photosDb = (string) DB_PHOTOS_DBNAME;
    foreach (array('photo_moderator', 'photo_offer') as $side) {
        $sql = hibernate_sql($memberId, $side, hibernate_photo_side_sql($photosDb, $side));
        hibernate_exec($memberId, $side, $sql, 'i', array($memberId), true);
    }

    hibernate_exec($memberId, 'status', hibernate_status_sql(), 'i', array($memberId), true);
    hibernate_exec($memberId, 'moderator', hibernate_moderator_sql(), 'i', array($memberId), true);
    hibernate_exec($memberId, 'online', hibernate_online_sql(), 'i', array($memberId), false);
    hibernate_exec($memberId, 'online mgw', hibernate_online_mgw_sql(), 'i', array($memberId), false);
    hibernate_exec($memberId, 'refresh', hibernate_refresh_sql(), 'i', array($memberId), true);

    $email = '';
    $name = '';
    if (isset($_SESSION['sess_member_all_data']) && is_array($_SESSION['sess_member_all_data'])) {
        $email = trim((string) ($_SESSION['sess_member_all_data']['m_email'] ?? ''));
        $name = (string) ($_SESSION['sess_member_all_data']['m_name'] ?? '');
    }
    hibernate_send($memberId, $email, $name);

    $_SESSION = array();
    session_destroy();
    json_response(array('success' => true));
}
