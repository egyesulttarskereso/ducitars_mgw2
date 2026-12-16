<?php
/**
 * Fizetős SMS. Az ár a SMS_PRICE. Levonás csak sikeres átjáró-hívás után.
 * A telefonszám és az URL nem megy ki a kliensnek és a naplóba sem.
 */

require_once __DIR__ . '/system_mail.php';
require_once __DIR__ . '/messages_send.php';
require_once __DIR__ . '/profile.php';

const SMS_TEXT_MAX = 140;

/**
 * @return array{error: string, status: int}|array{member_id: int, text: string}
 */
function sms_send_parse(?array $json): array
{
    $bad = array('error' => 'bad_request', 'status' => 400);
    if (!is_array($json) || !array_key_exists('member_id', $json) || !isset($json['text']) || !is_string($json['text'])) {
        return $bad;
    }
    $memberId = profile_parse_id($json['member_id']);
    $text = sms_send_text($json['text']);
    if ($memberId === null || $text === null) {
        return $bad;
    }
    return array('member_id' => $memberId, 'text' => $text);
}

function sms_send_text(string $raw): ?string
{
    $text = mail_send_strip_hu(trim($raw));
    $length = profile_len($text);
    if ($length < 1 || $length > SMS_TEXT_MAX) {
        return null;
    }
    return $text;
}

function sms_send_can_pay(int $balance, int $price): bool
{
    return $price > 0 && $balance >= $price;
}

/**
 * @param array{member_id: int, text: string} $parsed
 */
function sms_send_deliver(int $senderId, array $parsed): void
{
    $partnerId = $parsed['member_id'];
    if ($senderId === $partnerId) {
        json_response(array('success' => false, 'error' => 'self'), 400);
    }
    $mobile = sms_send_mobile($partnerId);
    if ($mobile === null) {
        json_response(array('success' => false, 'error' => 'partner_missing'), 404);
    }
    if ($mobile === '') {
        json_response(array('success' => false, 'error' => 'no_mobile'), 404);
    }
    $price = (int) SMS_PRICE;
    $balance = sms_send_balance($senderId);
    if (!sms_send_can_pay($balance, $price)) {
        json_response(array('success' => false, 'error' => 'insufficient_balance'), 403);
    }
    if (!sms_send_call($mobile, $parsed['text'])) {
        json_response(array('success' => false, 'error' => 'gateway'), 502);
    }
    system_mail_exec(
        'sms_send',
        'debit',
        'INSERT INTO penztarca_actions (user_id, osszeg, megjegyzes, datum) VALUES (?, ?, ?, ?)',
        'iiss',
        array($senderId, -$price, to_db_charset('SMS'), date('Y-m-d H:i:s'))
    );
    json_response(array('success' => true, 'charged' => $price, 'balance' => $balance - $price));
}

function sms_send_datas_table(string $status): ?string
{
    if ($status === 'active') {
        return 'members_datas';
    }
    if ($status === 'hibernated') {
        return 'members_datas_hibernated';
    }
    return null;
}

function sms_send_mobile(int $partnerId): ?string
{
    $status = system_mail_one(
        'sms_send',
        'partner',
        'SELECT status FROM members WHERE id = ? LIMIT 1',
        'i',
        array($partnerId)
    );
    if ($status === null) {
        return null;
    }
    $table = sms_send_datas_table((string) $status['status']);
    if ($table === null) {
        return null;
    }
    $row = system_mail_one(
        'sms_send',
        'mobile',
        'SELECT mobile_num FROM ' . $table . ' WHERE id = ? LIMIT 1',
        'i',
        array($partnerId)
    );
    if ($row === null) {
        return null;
    }
    return trim((string) $row['mobile_num']);
}

function sms_send_balance(int $memberId): int
{
    $row = system_mail_one(
        'sms_send',
        'balance',
        'SELECT COALESCE(SUM(osszeg), 0) AS c FROM penztarca_actions WHERE user_id = ?',
        'i',
        array($memberId)
    );
    return $row === null ? 0 : (int) $row['c'];
}

function sms_send_call(string $mobile, string $text): bool
{
    if (SMS_URL === '') {
        app_log('sms_send', 'url empty');
        return false;
    }
    $url = SMS_URL . '&dest=' . urlencode($mobile) . '&text=' . urlencode($text) . '&sender=ducitars.hu';
    if (!function_exists('curl_init')) {
        app_log('sms_send', 'curl missing');
        return false;
    }
    $ch = curl_init($url);
    if ($ch === false) {
        app_log('sms_send', 'curl init');
        return false;
    }
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $errno !== 0 || $http < 200 || $http >= 300) {
        app_log('sms_send', 'call failed http=' . $http . ' errno=' . $errno);
        return false;
    }
    return true;
}
