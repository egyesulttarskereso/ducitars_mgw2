<?php
/**
 * App Store előfizetési csomagok. A kód {hossz}ho.{fajta}, a hossz 1, 3,
 * 6 vagy 12, a fajta VIP, VIPplus, VIPdiploma vagy VIPplusdiploma.
 * Ez a Play 34–37 × 1/3/6/12 tizenhat csomagja, más néven.
 */

const APPLE_SUBSCRIPTION_MONTHS = array(1, 3, 6, 12);

/**
 * @return array{label: string, vip_plus: bool, diploma: bool}|null
 */
function apple_subscription_tier(string $tier): ?array
{
    $tiers = array(
        'VIP' => array('label' => 'VIP', 'vip_plus' => false, 'diploma' => false),
        'VIPplus' => array('label' => 'VIP+', 'vip_plus' => true, 'diploma' => false),
        'VIPdiploma' => array('label' => 'Diplomás VIP', 'vip_plus' => false, 'diploma' => true),
        'VIPplusdiploma' => array('label' => 'Diplomás VIP+', 'vip_plus' => true, 'diploma' => true),
    );
    return $tiers[$tier] ?? null;
}

function apple_subscription_code(int $months, string $tier): ?string
{
    if (apple_subscription_tier($tier) === null || !in_array($months, APPLE_SUBSCRIPTION_MONTHS, true)) {
        return null;
    }
    return $months . 'ho.' . $tier;
}

/**
 * @return array{months: int, tier: string, label: string, vip_plus: bool, diploma: bool, product_id: string}|null
 */
function apple_subscription_parse(string $productId): ?array
{
    if (preg_match('/^(1|3|6|12)ho\.(VIP|VIPplus|VIPdiploma|VIPplusdiploma)$/', $productId, $match) !== 1) {
        return null;
    }
    $months = (int) $match[1];
    $tier = $match[2];
    $info = apple_subscription_tier($tier);
    if ($info === null || apple_subscription_code($months, $tier) !== $productId) {
        return null;
    }
    return array(
        'months' => $months,
        'tier' => $tier,
        'label' => $info['label'],
        'vip_plus' => $info['vip_plus'],
        'diploma' => $info['diploma'],
        'product_id' => $productId,
    );
}
