<?php
/**
 * Értesítés, ha egy hibernált tag visszatér. Egy néző egy partnerre
 * egy sort kap.
 */

require_once __DIR__ . '/system_mail.php';
require_once __DIR__ . '/profile.php';

/**
 * @return array{error: string, status: int}|array{member_id: int}
 */
function hibernated_alert_parse(?array $json): array
{
    $bad = array('error' => 'bad_request', 'status' => 400);
    if (!is_array($json) || !array_key_exists('member_id', $json)) {
        return $bad;
    }
    $memberId = profile_parse_id($json['member_id']);
    if ($memberId === null) {
        return $bad;
    }
    return array('member_id' => $memberId);
}

/**
 * @param array{member_id: int} $parsed
 */
function hibernated_alert_deliver(int $viewerId, array $parsed): void
{
    $partnerId = $parsed['member_id'];
    if ($viewerId === $partnerId) {
        json_response(array('success' => false, 'error' => 'self'), 400);
    }
    $row = system_mail_one(
        'hibernated_alert',
        'status',
        'SELECT status FROM members WHERE id = ? LIMIT 1',
        'i',
        array($partnerId)
    );
    if ($row === null) {
        json_response(array('success' => false, 'error' => 'partner_missing'), 404);
    }
    if ((string) $row['status'] !== 'hibernated') {
        json_response(array('success' => false, 'error' => 'not_hibernated'), 400);
    }
    $existing = system_mail_one(
        'hibernated_alert',
        'exists',
        'SELECT id FROM hibernated_return_alert WHERE hibernated_member_id = ? AND member_id = ? LIMIT 1',
        'ii',
        array($partnerId, $viewerId)
    );
    if ($existing !== null) {
        json_response(array('success' => true, 'already' => true));
    }
    system_mail_exec(
        'hibernated_alert',
        'insert',
        'INSERT INTO hibernated_return_alert (hibernated_member_id, member_id, datum) VALUES (?, ?, ?)',
        'iis',
        array($partnerId, $viewerId, date('Y-m-d H:i:s'))
    );
    json_response(array('success' => true, 'already' => false));
}
