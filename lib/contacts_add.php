<?php
/**
 * Kedvenc, tiltott és érdektelen kapcsolat. A kedvenc és a tiltott
 * egymást váltja a saját oldalon. Az érdektelen melléjük kerül.
 * A levél és a fórum sor megmarad. Minden olvasás és írás a masteren
 * megy: a plafon a beszúrás előtti kapu.
 */

require_once __DIR__ . '/messages_send.php';

const CONTACTS_ADD_MEMBER_MAX = 16777215;
const CONTACTS_ADD_FAVORITE_CAP = 200;
const CONTACTS_ADD_BAN_CAP = 100;

/**
 * @return array{error: string, status: int}|array{partner_id: int, type: string}
 */
function contacts_add_parse(?array $json): array
{
    $bad = array('error' => 'bad_request', 'status' => 400);
    if (!is_array($json) || !array_key_exists('partner_id', $json) || !array_key_exists('type', $json)) {
        return $bad;
    }
    $partnerId = messages_thread_parse_id($json['partner_id'], CONTACTS_ADD_MEMBER_MAX);
    if ($partnerId === null || !is_string($json['type'])) {
        return $bad;
    }
    $type = trim($json['type']);
    if ($type !== 'kedvenc' && $type !== 'tiltott' && $type !== 'érdektelen') {
        return $bad;
    }
    return array('partner_id' => $partnerId, 'type' => $type);
}

function contacts_add_stored_type(string $type): string
{
    if ($type === 'érdektelen') {
        return to_db_charset('érdektelen');
    }
    return $type;
}

function contacts_add_cap(string $type): ?int
{
    if ($type === 'kedvenc') {
        return CONTACTS_ADD_FAVORITE_CAP;
    }
    if ($type === 'tiltott') {
        return CONTACTS_ADD_BAN_CAP;
    }
    return null;
}

function contacts_add_over_cap(string $type, int $count): bool
{
    $cap = contacts_add_cap($type);
    return $cap !== null && $count >= $cap;
}

function contacts_add_limit_error(string $type): string
{
    return $type === 'tiltott' ? 'ban_limit' : 'favorite_limit';
}

function contacts_add_age(string $birthday, DateTimeImmutable $now): ?int
{
    if ($birthday === '' || str_starts_with($birthday, '0000-00-00')) {
        return null;
    }
    $born = DateTimeImmutable::createFromFormat('!Y-m-d', substr($birthday, 0, 10), $now->getTimezone());
    if ($born === false) {
        return null;
    }
    $age = $now->diff($born)->y;
    if ($age < 0 || $age > 120) {
        return null;
    }
    return $age;
}

function contacts_add_public_who(?int $age, string $gender, string $city): string
{
    $bits = array();
    if ($age !== null) {
        $bits[] = $age . ' éves';
    }
    if ($gender !== '') {
        $bits[] = $gender;
    }
    $who = implode(' ', $bits);
    if ($city !== '') {
        $who = $who === '' ? $city : $who . ', ' . $city;
    }
    if ($who === '') {
        return 'Valaki';
    }
    return $who;
}

/**
 * @param array{title: string, url: string, skin: string} $brand
 * @return array{subject: string, body: string, ses: bool}
 */
function contacts_add_favorite_mail(
    array $brand,
    bool $subscribed,
    string $actorName,
    ?int $actorAge,
    string $actorGender,
    string $actorCity,
    int $actorId
): array {
    $site = rtrim($brand['url'], '/');
    $footer = 'Üdvözlettel:<br>' . mail_send_h($brand['title']) . ' — <a href="' . mail_send_h($site) . '">'
        . mail_send_h($site) . '</a><br><br>'
        . 'U.i.: Ezt az értesítőt azért kaptad, mert társkeresőnk tagja vagy és a Rendszerbeállítások alatt be van kapcsolva a kedvenc-levélértesítés e-mailben. Erről az értesítőről bármikor le tudsz iratkozni, ha belépsz a társkeresőbe, a Rendszerbeállításoknál.';
    if ($subscribed) {
        $name = trim($actorName);
        if ($name === '') {
            $name = 'Valaki';
        }
        $profile = $site . '/adatlap/' . $actorId . '/';
        $safeName = mail_send_h($name);
        $href = mail_send_h($profile);
        $body = 'Kedves Társkereső!<br><br>' . $safeName . ' kedvencnek jelölt téged! '
            . 'Kattints ide ' . $safeName . ' adatlapjához: <a href="' . $href . '">' . $href . '</a><br><br>' . $footer;
    } else {
        $who = mail_send_h(contacts_add_public_who($actorAge, $actorGender, $actorCity));
        $offer = $site . '/elofizetesem?' . http_build_query(array(
            'utm_source' => 'kedvencertesito',
            'utm_medium' => 'email',
            'utm_campaign' => $brand['skin'],
            'utm_content' => 'nonVIPlink',
        ), '', '&', PHP_QUERY_RFC3986);
        $body = 'Kedves Társkereső!<br><br>' . $who . ' kedvencnek jelölt téged! Ha szeretnéd tudni ki az, '
            . '<a href="' . mail_send_h($offer) . '">lépj be és kövesd az utasításokat</a>.<br><br>' . $footer;
    }
    return array(
        'subject' => $brand['title'] . ' - Kedvencnek jelöltek téged!',
        'body' => $body,
        'ses' => $brand['skin'] === 'ducitars',
    );
}

/**
 * Látható kedvencpush. Élő előfizető (VIP és VIP+): név, adatlap.
 * Aki nem előfizető: név nélkül, az előfizetés lapja.
 *
 * @return array{0: string, 1: string, 2: string}
 */
function contacts_add_push_copy(bool $subscribed, string $actorName, int $actorId): array
{
    $name = trim($actorName);
    if ($subscribed) {
        if ($name === '') {
            $name = 'Valaki';
        }
        return array($name, 'Kedvencnek jelölt téged.', '/adatlap/' . $actorId . '/');
    }
    return array('Kedvencnek jelöltek', 'Valaki kedvencnek jelölt téged.', '/elofizetesem');
}

function contacts_add_partner_sql(): string
{
    return 'SELECT m.status, m.email, m.referrer, md.alert_favourite, md.alert_push_favourite, md.subscription_time
FROM members m
JOIN members_datas md ON m.id = md.id
WHERE m.id = ? LIMIT 1';
}

function contacts_add_actor_sql(): string
{
    return 'SELECT m.name, m.gender, md.birthday, c.nev AS city
FROM members m
JOIN members_datas md ON m.id = md.id
LEFT JOIN city c ON c.id = md.residence2
WHERE m.id = ? LIMIT 1';
}

function contacts_add_exists_sql(string $db, string $table): string
{
    return 'SELECT id FROM `' . $db . '`.`' . $table . '`
WHERE owner_id = ? AND contact_id = ? AND contact_type = ? LIMIT 1';
}

function contacts_add_count_sql(string $db): string
{
    return 'SELECT COUNT(c.id) AS c FROM `' . $db . '`.`contacts` c
JOIN members m ON c.contact_id = m.id
WHERE c.owner_id = ? AND c.contact_type = ? AND m.status = \'active\'';
}

function contacts_add_delete_sql(string $db, string $table): string
{
    return 'DELETE FROM `' . $db . '`.`' . $table . '`
WHERE owner_id = ? AND contact_id = ? AND contact_type = ?';
}

function contacts_add_insert_sql(string $db, string $table): string
{
    return 'INSERT INTO `' . $db . '`.`' . $table . '` (owner_id, contact_id, contact_type) VALUES (?, ?, ?)';
}

/**
 * A már meglévő sor nem kerül ide. Kedvencnél és tiltásnál a két típus
 * törlődik, aztán egy beszúrás jön. Tiltásnál a partner kedvence rólam is.
 * Érdektelennél csak az érdektelen sor cserélődik.
 *
 * @return list<array{action: string, table: string, owner: int, contact: int, type: string}>
 */
function contacts_add_write_plan(
    int $memberId,
    int $partnerId,
    string $type,
    string $ownerTable,
    string $partnerTable
): array {
    $stored = contacts_add_stored_type($type);
    if ($type === 'érdektelen') {
        return array(
            array('action' => 'delete', 'table' => $ownerTable, 'owner' => $memberId, 'contact' => $partnerId, 'type' => $stored),
            array('action' => 'delete', 'table' => 'contacts', 'owner' => $memberId, 'contact' => $partnerId, 'type' => $stored),
            array('action' => 'insert', 'table' => $ownerTable, 'owner' => $memberId, 'contact' => $partnerId, 'type' => $stored),
            array('action' => 'insert', 'table' => 'contacts', 'owner' => $memberId, 'contact' => $partnerId, 'type' => $stored),
        );
    }
    $steps = array();
    foreach (array('kedvenc', 'tiltott') as $drop) {
        $steps[] = array('action' => 'delete', 'table' => $ownerTable, 'owner' => $memberId, 'contact' => $partnerId, 'type' => $drop);
        $steps[] = array('action' => 'delete', 'table' => 'contacts', 'owner' => $memberId, 'contact' => $partnerId, 'type' => $drop);
    }
    if ($type === 'tiltott') {
        $steps[] = array('action' => 'delete', 'table' => $partnerTable, 'owner' => $partnerId, 'contact' => $memberId, 'type' => 'kedvenc');
        $steps[] = array('action' => 'delete', 'table' => 'contacts', 'owner' => $partnerId, 'contact' => $memberId, 'type' => 'kedvenc');
    }
    $steps[] = array('action' => 'insert', 'table' => $ownerTable, 'owner' => $memberId, 'contact' => $partnerId, 'type' => $stored);
    $steps[] = array('action' => 'insert', 'table' => 'contacts', 'owner' => $memberId, 'contact' => $partnerId, 'type' => $stored);
    return $steps;
}

function contacts_add_fail(int $memberId, string $step, int $errno): never
{
    app_log('contacts_add', $step . ' member=' . $memberId . ' errno=' . $errno);
    json_response(array('success' => false, 'error' => 'server'), 500);
}

function contacts_add_error(string $code, int $status): never
{
    json_response(array('success' => false, 'error' => $code), $status);
}

/**
 * @param list<mixed> $params
 */
function contacts_add_bind(mysqli_stmt $stmt, string $types, array $params): bool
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
 * @return array<string, mixed>|null|false
 */
function contacts_add_row(int $memberId, string $step, string $sql, string $types, array $params): array|null|false
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        app_log('contacts_add', $step . ' member=' . $memberId . ' errno=' . $db->errno);
        return false;
    }
    if ($types !== '' && !contacts_add_bind($stmt, $types, $params)) {
        $stmt->close();
        app_log('contacts_add', $step . ' bind member=' . $memberId);
        return false;
    }
    if (!$stmt->execute()) {
        app_log('contacts_add', $step . ' member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $result = $stmt->get_result();
    if ($result === false) {
        app_log('contacts_add', $step . ' member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    return is_array($row) ? $row : null;
}

/**
 * @param list<mixed> $params
 */
function contacts_add_exec(int $memberId, string $step, string $sql, string $types, array $params): bool
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        app_log('contacts_add', $step . ' member=' . $memberId . ' errno=' . $db->errno);
        return false;
    }
    if ($types !== '' && !contacts_add_bind($stmt, $types, $params)) {
        $stmt->close();
        app_log('contacts_add', $step . ' bind member=' . $memberId);
        return false;
    }
    if (!$stmt->execute()) {
        app_log('contacts_add', $step . ' member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $stmt->close();
    return true;
}

function contacts_add_has(int $memberId, string $db, string $table, int $ownerId, int $contactId, string $storedType): bool|null
{
    $row = contacts_add_row(
        $memberId,
        'exists',
        contacts_add_exists_sql($db, $table),
        'iis',
        array($ownerId, $contactId, $storedType)
    );
    if ($row === false) {
        return null;
    }
    return $row !== null;
}

/**
 * @param array{email: string, referrer: string, alert_favourite: string, alert_push_favourite: string, subscription_time: string} $partner
 */
function contacts_add_notify(int $memberId, int $partnerId, array $partner): void
{
    $nowDt = new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest'));
    $now = $nowDt->format('Y-m-d H:i:s');
    $subscribed = mail_send_is_subscribed((string) $partner['subscription_time'], $now);
    $mailOn = (string) $partner['alert_favourite'] === 'yes';
    $pushOn = (string) $partner['alert_push_favourite'] === 'yes';
    $name = '';
    $gender = '';
    $city = '';
    $age = null;
    if ($mailOn || ($pushOn && $subscribed)) {
        $actor = contacts_add_row($memberId, 'actor', contacts_add_actor_sql(), 'i', array($memberId));
        if (is_array($actor)) {
            $name = trim(from_db_charset((string) $actor['name']));
            $gender = trim(from_db_charset((string) $actor['gender']));
            $city = trim(from_db_charset((string) ($actor['city'] ?? '')));
            $age = contacts_add_age((string) $actor['birthday'], $nowDt);
        }
    }
    if ($mailOn) {
        $brand = mail_send_brand(from_db_charset((string) $partner['referrer']));
        $built = contacts_add_favorite_mail($brand, $subscribed, $name, $age, $gender, $city, $memberId);
        $email = trim(from_db_charset((string) $partner['email']));
        if ($email !== '' && !send_site_mail($email, $built['subject'], $built['body'], $built['ses'])) {
            app_log('contacts_add', 'mail fail member=' . $memberId);
        }
    }
    if ($pushOn) {
        $copy = contacts_add_push_copy($subscribed, $name, $memberId);
        badge_push_deliver($partnerId, $copy[2], true, $copy[0], $copy[1]);
        return;
    }
    badge_push_deliver($partnerId, '/kapcsolataim', false, '', '');
}

/**
 * @param array{partner_id: int, type: string} $input
 */
function contacts_add_deliver(int $memberId, array $input): void
{
    $partnerId = $input['partner_id'];
    $type = $input['type'];
    if ($memberId === $partnerId) {
        contacts_add_error('self', 400);
    }
    $contactsDb = defined('DB_CONTACTS_DBNAME') ? shard_safe_db_name((string) DB_CONTACTS_DBNAME) : null;
    $ownerTable = shard_contacts_table($memberId);
    $partnerTable = shard_contacts_table($partnerId);
    if ($contactsDb === null || $ownerTable === null || $partnerTable === null) {
        contacts_add_fail($memberId, 'shard', 0);
    }
    $partner = contacts_add_row($memberId, 'partner', contacts_add_partner_sql(), 'i', array($partnerId));
    if ($partner === false) {
        contacts_add_fail($memberId, 'partner', 0);
    }
    if ($partner === null || (string) $partner['status'] !== 'active') {
        contacts_add_error('partner_missing', 404);
    }
    $stored = contacts_add_stored_type($type);
    if ($type === 'kedvenc') {
        $banned = contacts_add_has($memberId, $contactsDb, $partnerTable, $partnerId, $memberId, 'tiltott');
        if ($banned === null) {
            contacts_add_fail($memberId, 'banned', 0);
        }
        if ($banned) {
            contacts_add_error('banned', 403);
        }
    }
    $mine = contacts_add_has($memberId, $contactsDb, $ownerTable, $memberId, $partnerId, $stored);
    if ($mine === null) {
        contacts_add_fail($memberId, 'exists', 0);
    }
    if (!$mine) {
        $central = contacts_add_has($memberId, $contactsDb, 'contacts', $memberId, $partnerId, $stored);
        if ($central === null) {
            contacts_add_fail($memberId, 'exists central', 0);
        }
        $mine = $central;
    }
    if ($mine) {
        json_response(array('success' => true, 'contact_type' => $type), 200);
    }
    if (contacts_add_cap($type) !== null) {
        $countRow = contacts_add_row(
            $memberId,
            'count',
            contacts_add_count_sql($contactsDb),
            'is',
            array($memberId, $stored)
        );
        if ($countRow === false) {
            contacts_add_fail($memberId, 'count', 0);
        }
        $count = is_array($countRow) ? (int) $countRow['c'] : 0;
        if (contacts_add_over_cap($type, $count)) {
            contacts_add_error(contacts_add_limit_error($type), 409);
        }
    }
    $plan = contacts_add_write_plan($memberId, $partnerId, $type, $ownerTable, $partnerTable);
    foreach ($plan as $step) {
        $sql = $step['action'] === 'delete'
            ? contacts_add_delete_sql($contactsDb, $step['table'])
            : contacts_add_insert_sql($contactsDb, $step['table']);
        if (!contacts_add_exec(
            $memberId,
            $step['action'],
            $sql,
            'iis',
            array($step['owner'], $step['contact'], $step['type'])
        )) {
            contacts_add_fail($memberId, $step['action'], 0);
        }
    }
    if ($type === 'kedvenc') {
        contacts_add_notify($memberId, $partnerId, array(
            'email' => (string) $partner['email'],
            'referrer' => (string) $partner['referrer'],
            'alert_favourite' => (string) $partner['alert_favourite'],
            'alert_push_favourite' => (string) $partner['alert_push_favourite'],
            'subscription_time' => (string) $partner['subscription_time'],
        ));
    } else {
        badge_push_deliver($partnerId, '/kapcsolataim', false, '', '');
    }
    json_response(array('success' => true, 'contact_type' => $type), 200);
}
