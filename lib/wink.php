<?php
/**
 * Instant kacsintás. A keret a do_wink_compose_ajax.php szabálya,
 * a dátumos ingyen-napok nélkül. A tárgy ###winkN###.
 */

require_once __DIR__ . '/system_mail.php';
require_once __DIR__ . '/messages_send.php';
require_once __DIR__ . '/badge_push.php';
require_once __DIR__ . '/profile.php';

const WINK_TYPE_MIN = 1;
const WINK_TYPE_MAX = 7;

/**
 * @return array{error: string, status: int}|array{member_id: int, type: int}
 */
function wink_parse(?array $json): array
{
    $bad = array('error' => 'bad_request', 'status' => 400);
    if (!is_array($json) || !array_key_exists('member_id', $json) || !array_key_exists('type', $json)) {
        return $bad;
    }
    $memberId = profile_parse_id($json['member_id']);
    $type = $json['type'];
    if (is_string($type) && preg_match('/^[1-9]$/', trim($type)) === 1) {
        $type = (int) trim($type);
    }
    if ($memberId === null || !is_int($type) || $type < WINK_TYPE_MIN || $type > WINK_TYPE_MAX) {
        return $bad;
    }
    return array('member_id' => $memberId, 'type' => $type);
}

function wink_subject(int $type): string
{
    return '###wink' . $type . '###';
}

/** A látható flört push törzse. Ismeretlen típusnál általános üzenet. */
function wink_push_body(int $type): string
{
    $word = array(
        1 => 'Csókot',
        2 => 'Virágot',
        3 => 'Kacsintást',
        4 => 'Italt',
        5 => 'Húsvéti tojást',
        6 => 'Húsvéti köszöntést',
        7 => 'Ölelést',
    );
    return ($word[$type] ?? 'Üzenetet') . ' küldött neked.';
}

function wink_zero_subscription(string $subscription): bool
{
    return $subscription === '' || str_starts_with($subscription, '0000-00-00');
}

/**
 * Lejárt próba vagy lejárt előfizetés és 0 maradék: nem mehet.
 * VIP+ partner kinyitja, kivéve a C és D csoportot.
 */
function wink_can_send(string $subscription, int $remaining, string $now, bool $partnerVipPlus, string $abcd): bool
{
    $zero = wink_zero_subscription($subscription);
    $subscribed = !$zero && $subscription >= $now;
    $can = true;
    if ($zero && $remaining <= 0) {
        $can = false;
    } elseif (!$zero && !$subscribed && $remaining <= 0) {
        $can = false;
    }
    if ($partnerVipPlus && $abcd !== 'C' && $abcd !== 'D') {
        $can = true;
    }
    return $can;
}

function wink_decrements(string $subscription, string $now, bool $partnerVipPlus, int $remaining): bool
{
    if (wink_zero_subscription($subscription)) {
        $subscribed = false;
    } else {
        $subscribed = $subscription >= $now;
    }
    return !$subscribed && !$partnerVipPlus && $remaining > 0;
}

/**
 * @param array{member_id: int, type: int} $parsed
 */
function wink_deliver(int $senderId, array $parsed): void
{
    $partnerId = $parsed['member_id'];
    $type = $parsed['type'];
    if ($senderId === $partnerId) {
        json_response(array('success' => false, 'error' => 'self'), 400);
    }
    $now = date('Y-m-d H:i:s');
    $sender = wink_sender($senderId);
    if ($sender === null || (string) $sender['status'] !== 'active') {
        json_response(array('success' => false, 'error' => 'sender_inactive'), 403);
    }
    $partner = wink_partner($partnerId);
    if ($partner === null || (string) $partner['status'] !== 'active') {
        json_response(array('success' => false, 'error' => 'partner_missing'), 404);
    }
    if (wink_banned($senderId, $partnerId)) {
        json_response(array('success' => false, 'error' => 'banned'), 403);
    }
    $remaining = (int) $sender['remaining'];
    $partnerVip = (string) $partner['pay_vipplus_mode'] === 'yes';
    $abcd = (string) $sender['abcd'];
    if (!wink_can_send((string) $sender['subscription_time'], $remaining, $now, $partnerVip, $abcd)) {
        json_response(array('success' => false, 'error' => 'quota_empty'), 403);
    }

    $mailDb = shard_safe_db_name((string) DB_MAIL_DBNAME);
    $senderTable = shard_mail_table($senderId);
    $partnerTable = shard_mail_table($partnerId);
    if ($mailDb === null || $senderTable === null || $partnerTable === null) {
        system_mail_fail('wink', 'mail shard');
    }
    $subject = wink_subject($type);
    $thread = '';
    system_mail_insert('wink', $mailDb, $partnerTable, $senderId, $partnerId, $partnerId, $subject, '', $thread, $now);
    system_mail_insert('wink', $mailDb, $senderTable, $senderId, $partnerId, $senderId, $subject, '', $thread, $now);
    system_mail_link_pair('wink', $senderId, $partnerId);
    system_mail_exec(
        'wink',
        'event',
        'INSERT INTO event_log (`who`, `whom`, `what`, `when`) VALUES (?, ?, \'levelet_ir\', ?)',
        'iis',
        array($senderId, $partnerId, $now)
    );
    if (wink_decrements((string) $sender['subscription_time'], $now, $partnerVip, $remaining)) {
        system_mail_exec(
            'wink',
            'quota',
            'UPDATE members_counters SET subscription_remaining_mails = subscription_remaining_mails - 1 WHERE id = ? AND subscription_remaining_mails > 0',
            'i',
            array($senderId)
        );
    }
    system_mail_exec(
        'wink',
        'instant counter',
        'UPDATE counters SET counter = counter + 1 WHERE name = \'instant_msg_num\'',
        '',
        array()
    );
    wink_notify($senderId, $partnerId, $sender, $partner, $type);
    json_response(array('success' => true));
}

/**
 * @return array<string, mixed>|null
 */
function wink_sender(int $senderId): ?array
{
    return system_mail_one(
        'wink',
        'sender',
        'SELECT m.status AS status, m.name AS name, m.email AS email,
            md.subscription_time AS subscription_time, md.abcd AS abcd,
            mc.subscription_remaining_mails AS remaining
            FROM members m
            JOIN members_datas md ON m.id = md.id
            LEFT JOIN members_counters mc ON m.id = mc.id
            WHERE m.id = ? LIMIT 1',
        'i',
        array($senderId)
    );
}

/**
 * @return array<string, mixed>|null
 */
function wink_partner(int $partnerId): ?array
{
    return system_mail_one(
        'wink',
        'partner',
        'SELECT m.status AS status, m.name AS name, m.email AS email, m.referrer AS referrer,
            md.pay_vipplus_mode AS pay_vipplus_mode, md.alert_mail AS alert_mail,
            md.alert_push_mail AS alert_push_mail
            FROM members m
            JOIN members_datas md ON m.id = md.id
            WHERE m.id = ? LIMIT 1',
        'i',
        array($partnerId)
    );
}

function wink_banned(int $senderId, int $partnerId): bool
{
    $dbName = shard_safe_db_name((string) DB_CONTACTS_DBNAME);
    if ($dbName === null) {
        system_mail_fail('wink', 'contacts db');
    }
    $type = to_db_charset('tiltott');
    $sql = 'SELECT id FROM `' . $dbName . '`.`contacts`
        WHERE owner_id = ? AND contact_id = ? AND contact_type = ? LIMIT 1';
    $them = system_mail_one('wink', 'ban them', $sql, 'iis', array($partnerId, $senderId, $type));
    if ($them !== null) {
        return true;
    }
    $me = system_mail_one('wink', 'ban me', $sql, 'iis', array($senderId, $partnerId, $type));
    return $me !== null;
}

/**
 * @param array<string, mixed> $sender
 * @param array<string, mixed> $partner
 */
function wink_notify(int $senderId, int $partnerId, array $sender, array $partner, int $type): void
{
    $name = trim(profile_plain(from_db_charset((string) $sender['name'])));
    if ($name === '') {
        $name = 'Valaki';
    }
    if ((string) $partner['alert_mail'] === 'yes' && (string) $partner['status'] === 'active') {
        $brand = mail_send_brand((string) $partner['referrer']);
        $partnerName = trim(from_db_charset((string) $partner['name']));
        $url = rtrim($brand['url'], '/') . '/uzeneteim/' . $senderId;
        $body = 'Kedves ' . mail_send_h($partnerName) . '!<br><br>'
            . mail_send_h($name) . ' flörtölne veled. '
            . '<a href="' . mail_send_h($url) . '">Direkt link a levelekhez</a><br><br>'
            . 'Üdvözlettel:<br>' . mail_send_h($brand['title']);
        if (!send_site_mail((string) $partner['email'], $brand['title'] . ' - ' . $name . ' flörtölne veled', $body, $brand['skin'] === 'ducitars')) {
            app_log('wink', 'alert mail fail member=' . $senderId);
        }
    }
    wink_push_to($partnerId, $senderId, $name, $type);
}

function wink_push_type(mixed $value): ?int
{
    if (is_int($value) && $value >= WINK_TYPE_MIN && $value <= WINK_TYPE_MAX) {
        return $value;
    }
    if (is_string($value) && preg_match('/^[1-7]$/', trim($value)) === 1) {
        return (int) trim($value);
    }
    return null;
}

function wink_sender_push_name(int $senderId): string
{
    $row = badge_push_one('SELECT name FROM members WHERE id = ? LIMIT 1', $senderId, false);
    if ($row === null) {
        return 'Valaki';
    }
    $name = trim(profile_plain(from_db_charset((string) ($row['name'] ?? ''))));
    return $name === '' ? 'Valaki' : $name;
}

/**
 * A webes instant üzenet és a POST /wink ugyanazt a két lépést küldi.
 * yes: látható szál. Különben csendes szál. Mindkettő után csendes menü.
 */
function wink_push_to(int $recipientId, int $senderId, string $senderName, int $type): void
{
    if ($recipientId < 1 || $senderId < 1 || $recipientId === $senderId) {
        return;
    }
    if ($type < WINK_TYPE_MIN || $type > WINK_TYPE_MAX) {
        return;
    }
    if (badge_push_mail_allowed($recipientId)) {
        badge_push_thread($recipientId, $senderId, true, $senderName, wink_push_body($type));
    } else {
        badge_push_thread($recipientId, $senderId, false);
    }
    badge_push_deliver($recipientId, '/menu', false, '', '');
}
