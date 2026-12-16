<?php
/**
 * A belépett tag státusza és VIP-je. Nem ír, kupont nem vált be, a Play-t
 * nem hívja, és a welcome ajánlólistáját nem olvassa és nem írja.
 *
 * A members egy sor az elsődleges kulcson, a masterről. Az active tag
 * lejárata, a pay_diploma_mode és a diploma_mode a members_datas egy
 * sora, szintén a masterről: a welcome fejléc a VIP mezőt onnan olvassa,
 * a replika késése ne mutasson másik VIP-t.
 */

require_once __DIR__ . '/welcome.php';

function account_fail(string $message): never
{
    app_log('account', $message);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

function account_now(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Y-m-d H:i:s');
}

function account_status_sql(): string
{
    return 'SELECT status FROM members WHERE id = ? LIMIT 1';
}

function account_subscription_sql(): string
{
    return 'SELECT subscription_time, pay_vipplus_mode, pay_diploma_mode, diploma_mode FROM members_datas WHERE id = ? LIMIT 1';
}

/**
 * A diplomás jelzők csak élő tagnál jönnek a members_datas sorból.
 * A pay_diploma_mode a módváltás joga, a diploma_mode a mostani állás.
 *
 * @return array{pay_diploma_mode: bool, diploma_mode: bool}
 */
function account_diploma_flags(string $status, string $payDiplomaMode, string $diplomaMode): array
{
    $active = $status === 'active';
    return array(
        'pay_diploma_mode' => $active && $payDiplomaMode === 'yes',
        'diploma_mode' => $active && $diplomaMode === 'yes',
    );
}

/**
 * A négy ismert státusz. A gold és minden más null: a válaszba nem kerül.
 *
 * Active: a welcome_vip szabálya. Más ismert státusz: vip none, a lejárat null,
 * a diplomás jelzők hamisak.
 *
 * @return array{success: true, status: string, vip: string, vip_until: string|null, pay_diploma_mode: bool, diploma_mode: bool}|null
 */
function account_view(string $status, ?string $subscriptionTime, string $vipPlusMode, string $now, string $payDiplomaMode = 'no', string $diplomaMode = 'no'): ?array
{
    if ($status !== 'active' && $status !== 'hibernated' && $status !== 'deleted' && $status !== 'registered') {
        return null;
    }
    $diploma = account_diploma_flags($status, $payDiplomaMode, $diplomaMode);
    if ($status !== 'active') {
        return array(
            'success' => true,
            'status' => $status,
            'vip' => 'none',
            'vip_until' => null,
            'pay_diploma_mode' => $diploma['pay_diploma_mode'],
            'diploma_mode' => $diploma['diploma_mode'],
        );
    }
    $vip = welcome_vip($subscriptionTime, $vipPlusMode, $now);
    return array(
        'success' => true,
        'status' => 'active',
        'vip' => $vip['vip'],
        'vip_until' => $vip['vip_until'],
        'pay_diploma_mode' => $diploma['pay_diploma_mode'],
        'diploma_mode' => $diploma['diploma_mode'],
    );
}

/**
 * @return array<string, mixed>|null
 */
function account_one(string $label, string $sql, int $memberId): ?array
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        account_fail($label . ' prepare errno=' . $db->errno);
    }
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        account_fail($label . ' exec errno=' . $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        account_fail($label . ' result errno=' . $errno);
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    if (!is_array($row)) {
        return null;
    }
    return $row;
}

/**
 * @return array{success: true, status: string, vip: string, vip_until: string|null, pay_diploma_mode: bool, diploma_mode: bool}
 */
function account_load(int $memberId): array
{
    if ($memberId < 1) {
        account_fail('member id');
    }
    $statusRow = account_one('status', account_status_sql(), $memberId);
    if ($statusRow === null) {
        account_fail('member missing id=' . $memberId);
    }
    $status = (string) ($statusRow['status'] ?? '');
    $subscription = null;
    $plus = '';
    $payDiploma = '';
    $diplomaMode = '';
    if ($status === 'active') {
        $data = account_one('subscription', account_subscription_sql(), $memberId);
        if ($data !== null) {
            $subscription = isset($data['subscription_time']) ? (string) $data['subscription_time'] : null;
            $plus = (string) ($data['pay_vipplus_mode'] ?? '');
            $payDiploma = (string) ($data['pay_diploma_mode'] ?? '');
            $diplomaMode = (string) ($data['diploma_mode'] ?? '');
        }
    }
    $view = account_view($status, $subscription, $plus, account_now(), $payDiploma, $diplomaMode);
    if ($view === null) {
        $shown = preg_match('/^[a-z]{1,20}$/', $status) === 1 ? $status : 'invalid';
        account_fail('status member=' . $memberId . ' value=' . $shown);
    }
    return $view;
}
