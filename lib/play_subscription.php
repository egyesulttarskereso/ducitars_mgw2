<?php
/**
 * Google Play előfizetési csomagok. A fajta a belső termékkód, a csomag
 * a fajta és a hónap két jegyen: diplomás VIP 6 hó = 3606. A Play Console
 * product ID-ja ugyanez a négy jegy. A 34-es csomagok így vannak felvéve.
 */

/** Sima VIP, VIP+, diplomás VIP, diplomás VIP+. */
const PLAY_SUBSCRIPTION_KINDS = array(34, 35, 36, 37);

/** Előfizethető hosszok hónapban. */
const PLAY_SUBSCRIPTION_MONTHS = array(1, 3, 6, 12);

/**
 * @return array{label: string, vip_plus: bool, diploma: bool}|null
 */
function play_subscription_kind(int $kind): ?array
{
    $kinds = array(
        34 => array('label' => 'VIP', 'vip_plus' => false, 'diploma' => false),
        35 => array('label' => 'VIP+', 'vip_plus' => true, 'diploma' => false),
        36 => array('label' => 'Diplomás VIP', 'vip_plus' => false, 'diploma' => true),
        37 => array('label' => 'Diplomás VIP+', 'vip_plus' => true, 'diploma' => true),
    );
    return $kinds[$kind] ?? null;
}

/**
 * Négyjegyű csomagkód. Ismeretlen fajta vagy hónap: null.
 */
function play_subscription_code(int $kind, int $months): ?int
{
    if (play_subscription_kind($kind) === null || !in_array($months, PLAY_SUBSCRIPTION_MONTHS, true)) {
        return null;
    }
    return ($kind * 100) + $months;
}

/**
 * @return array{kind: int, months: int, label: string, vip_plus: bool, diploma: bool, product_id: string}|null
 */
function play_subscription_parse(int $code): ?array
{
    if ($code < 3401 || $code > 3712) {
        return null;
    }
    $kind = intdiv($code, 100);
    $months = $code % 100;
    $info = play_subscription_kind($kind);
    if ($info === null || play_subscription_code($kind, $months) !== $code) {
        return null;
    }
    return array(
        'kind' => $kind,
        'months' => $months,
        'label' => $info['label'],
        'vip_plus' => $info['vip_plus'],
        'diploma' => $info['diploma'],
        'product_id' => (string) $code,
    );
}
