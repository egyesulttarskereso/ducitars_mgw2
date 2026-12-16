<?php
/**
 * A belépett tag VIP-je a kliens felé. December 24-én a lejárt vagy
 * hiányzó előfizetés sima VIP, a lejárat aznap 23:59:59. Az adatbázis
 * és a sessionben tárolt subscription_time nem változik.
 */

function vip_status_now(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Y-m-d H:i:s');
}

function vip_status_time(mixed $value): ?string
{
    if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value) !== 1) {
        return null;
    }
    if ($value === '0000-00-00 00:00:00') {
        return null;
    }
    return $value;
}

function vip_status_christmas_eve(string $now): bool
{
    return preg_match('/^\d{4}-12-24 \d{2}:\d{2}:\d{2}$/', $now) === 1;
}

/**
 * none: nincs érvényes lejárat, vagy már elmúlt. vip: a lejárat még nem
 * múlt el. vip_plus: ugyanez, és a pay_vipplus_mode yes. Lejárt VIP+ is
 * none, a dátum a vip_until-ben megmarad. December 24-én a nem élő
 * előfizetés vip, a vip_until aznap 23:59:59. A $now Y-m-d H:i:s.
 *
 * @return array{vip: string, vip_until: string|null}
 */
function vip_status_resolve(?string $subscriptionTime, string $vipPlusMode, string $now): array
{
    $until = vip_status_time($subscriptionTime);
    $active = $until !== null && $until >= $now;
    if (!$active && vip_status_christmas_eve($now)) {
        return array(
            'vip' => 'vip',
            'vip_until' => substr($now, 0, 10) . ' 23:59:59',
        );
    }
    $level = 'none';
    if ($active && $vipPlusMode === 'yes') {
        $level = 'vip_plus';
    } elseif ($active) {
        $level = 'vip';
    }
    return array(
        'vip' => $level,
        'vip_until' => $until,
    );
}

/** A login vip_status és a session vipstatus: vip vagy normal. */
function vip_status_session(?string $subscriptionTime, string $now): string
{
    $vip = vip_status_resolve($subscriptionTime, 'no', $now);
    return $vip['vip'] === 'none' ? 'normal' : 'vip';
}

/**
 * Minden belépett kérés a tárolt lejáratból frissíti a vipstatus mezőt.
 * A md_subscription_time a sessionben a tárolt érték marad.
 */
function vip_status_apply_session(string $now): void
{
    if (!isset($_SESSION['sess_member_all_data']) || !is_array($_SESSION['sess_member_all_data'])) {
        return;
    }
    if (!array_key_exists('md_subscription_time', $_SESSION['sess_member_all_data'])) {
        return;
    }
    $stored = $_SESSION['sess_member_all_data']['md_subscription_time'];
    $_SESSION['vipstatus'] = vip_status_session(is_string($stored) ? $stored : null, $now);
}
