<?php
/**
 * Jelentem: a partner legutóbbi bejövő levele, napló, kedvenc törlés,
 * egyirányú tiltás. A személyzeti levél SES-en megy, a 2/12 órás vagy
 * a 3 feljelentős küszöbnél. Minden olvasás és írás a masteren megy.
 */

require_once __DIR__ . '/messages_send.php';

/**
 * @return array{error: string, status: int}|array{partner_id: int}
 */
function messages_report_parse(?array $json): array
{
    if (!is_array($json) || !array_key_exists('partner_id', $json)) {
        return array('error' => 'bad_request', 'status' => 400);
    }
    $partnerId = messages_thread_parse_id($json['partner_id'], MESSAGES_THREAD_MEMBER_MAX);
    if ($partnerId === null) {
        return array('error' => 'bad_request', 'status' => 400);
    }
    return array('partner_id' => $partnerId);
}

function messages_report_now(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Y-m-d H:i:s');
}

/**
 * Új feljelentőnél igaz, ha már legalább 3 külön feljelentő van,
 * vagy pontosan 2 és a másiknak van jelentése az elmúlt 12 órában.
 * A $prior a mostani beszúrás előtti sorok.
 *
 * @param list<array{reporter_id: int, report_date: string}> $prior
 */
function messages_report_should_mail(int $reporterId, string $now, array $prior): bool
{
    $zone = new DateTimeZone('Europe/Budapest');
    $nowDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $now, $zone);
    if ($nowDt === false) {
        return false;
    }
    $seen = array();
    foreach ($prior as $row) {
        $id = (int) $row['reporter_id'];
        if ($id === $reporterId) {
            return false;
        }
        if ($id > 0) {
            $seen[$id] = true;
        }
    }
    $distinct = count($seen) + 1;
    if ($distinct >= 3) {
        return true;
    }
    if ($distinct < 2) {
        return false;
    }
    $limit = $nowDt->modify('-12 hours');
    foreach ($prior as $row) {
        $when = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $row['report_date'], $zone);
        if ($when !== false && $when >= $limit) {
            return true;
        }
    }
    return false;
}

function messages_report_mail_sql(string $mailDb, string $table): string
{
    return 'SELECT id, subject, txt, attachments FROM `' . $mailDb . '`.`' . $table . '`
WHERE sender_id = ? AND recipient_id = ? AND owner_id = ?
ORDER BY id DESC
LIMIT 1';
}

function messages_report_log_sql(string $mailDb): string
{
    return 'INSERT INTO `' . $mailDb . '`.`spammer_log` (spammer_id, reporter_id, mail_id, report_date, txt, subject) VALUES (?, ?, ?, ?, ?, ?)';
}

function messages_report_prior_sql(string $mailDb): string
{
    return 'SELECT reporter_id, report_date FROM `' . $mailDb . '`.`spammer_log` WHERE spammer_id = ?';
}

function messages_report_favorite_sql(string $db, string $table): string
{
    return 'DELETE FROM `' . $db . '`.`' . $table . '`
WHERE owner_id = ? AND contact_id = ? AND contact_type = \'kedvenc\'';
}

function messages_report_ban_sql(string $db, string $table): string
{
    return 'SELECT id FROM `' . $db . '`.`' . $table . '`
WHERE owner_id = ? AND contact_id = ? AND contact_type = \'tiltott\'
LIMIT 1';
}

function messages_report_ban_insert_sql(string $db, string $table): string
{
    return 'INSERT INTO `' . $db . '`.`' . $table . '` (owner_id, contact_id, contact_type) VALUES (?, ?, \'tiltott\')';
}

/**
 * @return array{mail: string, contacts: string}|null
 */
function messages_report_databases(int $memberId): ?array
{
    $mail = defined('DB_MAIL_DBNAME') ? shard_safe_db_name((string) DB_MAIL_DBNAME) : null;
    $contacts = defined('DB_CONTACTS_DBNAME') ? shard_safe_db_name((string) DB_CONTACTS_DBNAME) : null;
    if ($mail === null || $contacts === null) {
        app_log('messages_report', 'db member=' . $memberId);
        return null;
    }
    return array('mail' => $mail, 'contacts' => $contacts);
}

/**
 * @param list<mixed> $params
 */
function messages_report_bind(mysqli_stmt $stmt, string $types, array $params): bool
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

function messages_report_fail(int $memberId, string $step, int $errno): never
{
    app_log('messages_report', $step . ' member=' . $memberId . ' errno=' . $errno);
    json_response(array('success' => false, 'error' => 'server'), 500);
}

/**
 * @param list<mixed> $params
 * @return array<string, mixed>|null|false
 */
function messages_report_row(int $memberId, string $step, string $sql, string $types, array $params): array|null|false
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        app_log('messages_report', $step . ' member=' . $memberId . ' errno=' . $db->errno);
        return false;
    }
    if ($types !== '' && !messages_report_bind($stmt, $types, $params)) {
        $stmt->close();
        app_log('messages_report', $step . ' bind member=' . $memberId);
        return false;
    }
    if (!$stmt->execute()) {
        app_log('messages_report', $step . ' member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $result = $stmt->get_result();
    if ($result === false) {
        app_log('messages_report', $step . ' member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    return is_array($row) ? $row : null;
}

/**
 * @param list<mixed> $params
 * @return list<array<string, mixed>>|false
 */
function messages_report_rows(int $memberId, string $step, string $sql, string $types, array $params): array|false
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        app_log('messages_report', $step . ' member=' . $memberId . ' errno=' . $db->errno);
        return false;
    }
    if ($types !== '' && !messages_report_bind($stmt, $types, $params)) {
        $stmt->close();
        app_log('messages_report', $step . ' bind member=' . $memberId);
        return false;
    }
    if (!$stmt->execute()) {
        app_log('messages_report', $step . ' member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $result = $stmt->get_result();
    if ($result === false) {
        app_log('messages_report', $step . ' member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

/**
 * @param list<mixed> $params
 */
function messages_report_exec(int $memberId, string $step, string $sql, string $types, array $params): bool
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        app_log('messages_report', $step . ' member=' . $memberId . ' errno=' . $db->errno);
        return false;
    }
    if ($types !== '' && !messages_report_bind($stmt, $types, $params)) {
        $stmt->close();
        app_log('messages_report', $step . ' bind member=' . $memberId);
        return false;
    }
    if (!$stmt->execute()) {
        app_log('messages_report', $step . ' member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $stmt->close();
    return true;
}

function messages_report_error(string $code, int $status): never
{
    json_response(array('success' => false, 'error' => $code), $status);
}

/**
 * @param array{partner_id: int} $input
 */
function messages_report_deliver(int $memberId, array $input): void
{
    $partnerId = $input['partner_id'];
    if ($memberId === $partnerId) {
        messages_report_error('self', 400);
    }
    $dbs = messages_report_databases($memberId);
    $mailTable = shard_mail_table($memberId);
    $reporterContacts = shard_contacts_table($memberId);
    $partnerContacts = shard_contacts_table($partnerId);
    if ($dbs === null || $mailTable === null || $reporterContacts === null || $partnerContacts === null) {
        messages_report_fail($memberId, 'shard', 0);
    }
    $partner = messages_report_row($memberId, 'partner', 'SELECT status FROM members WHERE id = ? LIMIT 1', 'i', array($partnerId));
    if ($partner === false) {
        messages_report_fail($memberId, 'partner', 0);
    }
    if ($partner === null) {
        messages_report_error('partner_missing', 404);
    }
    if ((string) $partner['status'] === 'deleted') {
        messages_report_error('partner_gone', 404);
    }
    $mail = messages_report_row(
        $memberId,
        'mail',
        messages_report_mail_sql($dbs['mail'], $mailTable),
        'iii',
        array($partnerId, $memberId, $memberId)
    );
    if ($mail === false) {
        messages_report_fail($memberId, 'mail', 0);
    }
    if ($mail === null) {
        messages_report_error('no_message', 400);
    }
    $priorRows = messages_report_rows(
        $memberId,
        'prior',
        messages_report_prior_sql($dbs['mail']),
        'i',
        array($partnerId)
    );
    if ($priorRows === false) {
        messages_report_fail($memberId, 'prior', 0);
    }
    $prior = array();
    foreach ($priorRows as $row) {
        $prior[] = array(
            'reporter_id' => (int) $row['reporter_id'],
            'report_date' => (string) $row['report_date'],
        );
    }
    $now = messages_report_now();
    $txt = (string) $mail['txt'] . ' ' . (string) $mail['attachments'];
    if (!messages_report_exec(
        $memberId,
        'log',
        messages_report_log_sql($dbs['mail']),
        'iiisss',
        array($partnerId, $memberId, (int) $mail['id'], $now, $txt, (string) $mail['subject'])
    )) {
        messages_report_fail($memberId, 'log', 0);
    }
    $favorites = array(
        array($reporterContacts, $memberId, $partnerId),
        array($partnerContacts, $partnerId, $memberId),
        array('contacts', $memberId, $partnerId),
        array('contacts', $partnerId, $memberId),
    );
    foreach ($favorites as $pair) {
        if (!messages_report_exec(
            $memberId,
            'favorite',
            messages_report_favorite_sql($dbs['contacts'], $pair[0]),
            'ii',
            array($pair[1], $pair[2])
        )) {
            messages_report_fail($memberId, 'favorite', 0);
        }
    }
    $bans = array(
        array($reporterContacts, $memberId, $partnerId),
        array('contacts', $memberId, $partnerId),
    );
    foreach ($bans as $pair) {
        $exists = messages_report_row(
            $memberId,
            'ban',
            messages_report_ban_sql($dbs['contacts'], $pair[0]),
            'ii',
            array($pair[1], $pair[2])
        );
        if ($exists === false) {
            messages_report_fail($memberId, 'ban', 0);
        }
        if ($exists === null && !messages_report_exec(
            $memberId,
            'ban write',
            messages_report_ban_insert_sql($dbs['contacts'], $pair[0]),
            'ii',
            array($pair[1], $pair[2])
        )) {
            messages_report_fail($memberId, 'ban write', 0);
        }
    }
    if (messages_report_should_mail($memberId, $now, $prior)) {
        $urls = messages_thread_attachment_urls((string) $mail['attachments']);
        $built = mail_send_spam_mail($partnerId, $memberId, mail_text_from_db((string) $mail['txt']), implode("\n", $urls));
        $to = defined('SPAM_ALERT_EMAIL') ? trim((string) SPAM_ALERT_EMAIL) : '';
        if ($to === '' || !send_site_mail($to, $built['subject'], $built['body'], true)) {
            app_log('messages_report', 'spam mail fail member=' . $memberId);
        }
    }
    json_response(array('success' => true), 200);
}
