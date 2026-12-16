<?php
/**
 * Apple előfizetési csomagkódok. Nincs adatbázis.
 * Futtatás: php tests/apple_subscription.test.php
 */

require_once __DIR__ . '/../lib/apple_subscription.php';

$failures = 0;

function check(string $label, bool $condition, int &$failures, string $detail = ''): void
{
    if ($condition) {
        echo "PASS: $label\n";
    } else {
        echo "FAIL: $label" . ($detail !== '' ? " ($detail)" : '') . "\n";
        $failures++;
    }
}

check('sima VIP 1 hó', apple_subscription_code(1, 'VIP') === '1ho.VIP', $failures);
check('VIP+ 3 hó', apple_subscription_code(3, 'VIPplus') === '3ho.VIPplus', $failures);
check('diplomás VIP 6 hó', apple_subscription_code(6, 'VIPdiploma') === '6ho.VIPdiploma', $failures);
check('diplomás VIP+ 12 hó', apple_subscription_code(12, 'VIPplusdiploma') === '12ho.VIPplusdiploma', $failures);
check('2 hó nincs', apple_subscription_code(2, 'VIP') === null, $failures);
check('idegen fajta', apple_subscription_code(1, 'vip') === null, $failures);

$parsed = apple_subscription_parse('6ho.VIPdiploma');
check(
    '6ho.VIPdiploma felbontás',
    $parsed !== null
        && $parsed['months'] === 6
        && $parsed['tier'] === 'VIPdiploma'
        && $parsed['label'] === 'Diplomás VIP'
        && $parsed['vip_plus'] === false
        && $parsed['diploma'] === true
        && $parsed['product_id'] === '6ho.VIPdiploma',
    $failures
);
check('VIP+ jelző', apple_subscription_parse('3ho.VIPplus')['vip_plus'] === true, $failures);
check('mindkét jelző', apple_subscription_parse('12ho.VIPplusdiploma')['vip_plus'] === true
    && apple_subscription_parse('12ho.VIPplusdiploma')['diploma'] === true, $failures);
check('kisbetű nem csomag', apple_subscription_parse('1ho.vip') === null, $failures);
check('Play-kód nem csomag', apple_subscription_parse('3401') === null, $failures);
check('üres', apple_subscription_parse('') === null, $failures);

$codes = array();
foreach (APPLE_SUBSCRIPTION_MONTHS as $months) {
    foreach (array('VIP', 'VIPplus', 'VIPdiploma', 'VIPplusdiploma') as $tier) {
        $codes[] = apple_subscription_code($months, $tier);
    }
}
$readable = true;
foreach ($codes as $code) {
    $row = apple_subscription_parse((string) $code);
    if ($row === null || $row['product_id'] !== $code) {
        $readable = false;
    }
}
check('tizenhat csomag', count($codes) === 16 && count(array_unique($codes)) === 16 && $readable, $failures);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
