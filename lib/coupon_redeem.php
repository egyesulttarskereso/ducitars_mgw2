<?php
/**
 * Fel nem használt vip_coupons sor beváltása. A napok a members_datas
 * subscription_time mezőjére kerülnek. Hibernált és törölt tag nem vált be.
 */

const COUPON_ID_MAX = 4294967295;

/**
 * @return array{error: string, status: int}|array{id: int}
 */
function coupon_parse(?array $json): array
{
    $bad = array('error' => 'bad_request', 'status' => 400);
    if (!is_array($json) || !array_key_exists('id', $json)) {
        return $bad;
    }
    $id = coupon_parse_id($json['id']);
    if ($id === null) {
        return $bad;
    }
    return array('id' => $id);
}

function coupon_parse_id(mixed $value): ?int
{
    if (is_int($value)) {
        $text = (string) $value;
    } elseif (is_string($value)) {
        $text = trim($value);
    } else {
        return null;
    }
    if (preg_match('/^[1-9][0-9]*$/', $text) !== 1 || strlen($text) > 10) {
        return null;
    }
    $id = (int) $text;
    if ($id < 1 || $id > COUPON_ID_MAX) {
        return null;
    }
    return $id;
}

/**
 * Üres, nulla vagy már elmúlt lejáratnál a mostani idő a kiindulás,
 * különben a meglévő subscription_time. A nap naptári nap, Budapest.
 */
function coupon_extend(string $subscriptionTime, int $days, string $now): string
{
    if ($days < 0) {
        $days = 0;
    }
    if ($days > 255) {
        $days = 255;
    }
    $base = $subscriptionTime;
    if ($base === '' || str_starts_with($base, '0000-00-00') || $base < $now) {
        $base = $now;
    }
    try {
        $when = new DateTimeImmutable($base, new DateTimeZone('Europe/Budapest'));
    } catch (Exception) {
        $when = new DateTimeImmutable($now, new DateTimeZone('Europe/Budapest'));
    }
    if ($days === 0) {
        return $when->format('Y-m-d H:i:s');
    }
    $shifted = $when->modify('+' . $days . ' days');
    if ($shifted === false) {
        return $when->format('Y-m-d H:i:s');
    }
    return $shifted->format('Y-m-d H:i:s');
}

function coupon_now(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Y-m-d H:i:s');
}

/**
 * A keresés a session vipstatus mezőjét olvassa. Beváltás után az új lejárat
 * ugyanebben a belépésben érvényes.
 */
function coupon_remember(string $subscriptionTime, string $now): void
{
    if ($subscriptionTime >= $now) {
        $_SESSION['vipstatus'] = 'vip';
    }
    if (isset($_SESSION['sess_member_all_data']) && is_array($_SESSION['sess_member_all_data'])) {
        $_SESSION['sess_member_all_data']['md_subscription_time'] = $subscriptionTime;
    }
}

/**
 * @param array{id: int} $parsed
 */
function coupon_deliver(int $userId, array $parsed): void
{
    $couponId = $parsed['id'];
    $now = coupon_now();
    $member = coupon_member($userId);
    if ($member === null) {
        json_response(array('success' => false, 'error' => 'not_active'), 403);
    }
    $days = coupon_days($userId, $couponId);
    if ($days === null) {
        json_response(array('success' => false, 'error' => 'coupon_missing'), 404);
    }
    $subscriptionTime = coupon_extend($member['subscription_time'], $days, $now);
    if (!coupon_claim($userId, $couponId, $now)) {
        json_response(array('success' => false, 'error' => 'coupon_missing'), 404);
    }
    if (!coupon_write_subscription($userId, $subscriptionTime)) {
        coupon_release($userId, $couponId);
        json_response(array('success' => false, 'error' => 'redeem_failed'), 500);
    }
    coupon_ledger($userId, $now);
    coupon_remember($subscriptionTime, $now);
    json_response(array(
        'success' => true,
        'id' => $couponId,
        'days' => $days,
        'subscription_time' => $subscriptionTime,
        'vip' => $subscriptionTime >= $now,
    ));
}

/**
 * @return array{subscription_time: string}|null
 */
function coupon_member(int $userId): ?array
{
    $status = coupon_one(
        'SELECT status FROM members WHERE id = ? LIMIT 1',
        'i',
        array($userId),
        'member status'
    );
    if ($status === null || $status !== 'active') {
        return null;
    }
    $time = coupon_one(
        'SELECT subscription_time FROM members_datas WHERE id = ? LIMIT 1',
        'i',
        array($userId),
        'member subscription'
    );
    if ($time === null) {
        return null;
    }
    return array('subscription_time' => $time);
}

function coupon_days(int $userId, int $couponId): ?int
{
    $days = coupon_one(
        'SELECT days FROM vip_coupons WHERE id = ? AND userid = ? AND used = \'no\' LIMIT 1',
        'ii',
        array($couponId, $userId),
        'coupon read'
    );
    if ($days === null) {
        return null;
    }
    return (int) $days;
}

function coupon_claim(int $userId, int $couponId, string $now): bool
{
    $stmt = db()->prepare(
        'UPDATE vip_coupons SET used = \'yes\', date_used = ? WHERE id = ? AND userid = ? AND used = \'no\''
    );
    if ($stmt === false) {
        coupon_db_fail('coupon claim');
    }
    $stmt->bind_param('sii', $now, $couponId, $userId);
    $ok = $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();
    if (!$ok) {
        coupon_db_fail('coupon claim execute');
    }
    return $affected === 1;
}

function coupon_write_subscription(int $userId, string $subscriptionTime): bool
{
    $stmt = db()->prepare('UPDATE members_datas SET subscription_time = ? WHERE id = ?');
    if ($stmt === false) {
        app_log('coupon', 'subscription prepare errno=' . db()->errno);
        return false;
    }
    $stmt->bind_param('si', $subscriptionTime, $userId);
    $ok = $stmt->execute();
    $stmt->close();
    if (!$ok) {
        app_log('coupon', 'subscription execute errno=' . db()->errno);
    }
    return $ok;
}

function coupon_release(int $userId, int $couponId): void
{
    $unused = '0000-00-00 00:00:00';
    $stmt = db()->prepare(
        'UPDATE vip_coupons SET used = \'no\', date_used = ? WHERE id = ? AND userid = ? AND used = \'yes\''
    );
    if ($stmt === false) {
        app_log('coupon', 'coupon release errno=' . db()->errno);
        return;
    }
    $stmt->bind_param('sii', $unused, $couponId, $userId);
    if (!$stmt->execute()) {
        app_log('coupon', 'coupon release execute errno=' . db()->errno);
    }
    $stmt->close();
}

/** A napló hibája nem vonja vissza a napokat: a kupon már felhasznált. */
function coupon_ledger(int $userId, string $now): void
{
    $type = 'coupon';
    $stmt = db()->prepare('INSERT INTO vip (userid, vipdate, type) VALUES (?, ?, ?)');
    if ($stmt === false) {
        app_log('coupon', 'vip ledger errno=' . db()->errno);
        return;
    }
    $stmt->bind_param('iss', $userId, $now, $type);
    if (!$stmt->execute()) {
        app_log('coupon', 'vip ledger execute errno=' . db()->errno);
    }
    $stmt->close();
}

/**
 * Egy oszlop, egy sor. Nincs sor: null. Adatbázishiba: 500.
 *
 * @param list<int|string> $params
 */
function coupon_one(string $sql, string $types, array $params, string $what): ?string
{
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        coupon_db_fail($what);
    }
    $refs = array();
    foreach ($params as $i => $value) {
        $refs[$i] = &$params[$i];
    }
    $stmt->bind_param($types, ...$refs);
    if (!$stmt->execute()) {
        $stmt->close();
        coupon_db_fail($what . ' execute');
    }
    $stmt->bind_result($value);
    $found = $stmt->fetch();
    $stmt->close();
    if ($found !== true) {
        return null;
    }
    return (string) $value;
}

function coupon_db_fail(string $what): never
{
    app_log('coupon', $what . ' errno=' . db()->errno);
    json_response(array('success' => false, 'error' => 'redeem_failed'), 500);
}
