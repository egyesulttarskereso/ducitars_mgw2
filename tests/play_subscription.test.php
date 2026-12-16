<?php
/**
 * Play előfizetési csomagkódok. Nincs adatbázis.
 * Futtatás: php tests/play_subscription.test.php
 */

require_once __DIR__ . '/../lib/play_subscription.php';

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

check('diplomás VIP 6 hó', play_subscription_code(36, 6) === 3606, $failures);
check('sima VIP 1 hó', play_subscription_code(34, 1) === 3401, $failures);
check('VIP+ 12 hó', play_subscription_code(35, 12) === 3512, $failures);
check('diplomás VIP+ 3 hó', play_subscription_code(37, 3) === 3703, $failures);
check('2 hó nincs', play_subscription_code(34, 2) === null, $failures);
check('idegen fajta', play_subscription_code(33, 6) === null, $failures);

$parsed = play_subscription_parse(3606);
check(
    '3606 felbontás',
    $parsed !== null
        && $parsed['kind'] === 36
        && $parsed['months'] === 6
        && $parsed['label'] === 'Diplomás VIP'
        && $parsed['vip_plus'] === false
        && $parsed['diploma'] === true
        && $parsed['product_id'] === '3606',
    $failures
);
check('VIP+ jelző', play_subscription_parse(3512)['vip_plus'] === true, $failures);
check('3402 nem csomag', play_subscription_parse(3402) === null, $failures);
check('rövid kód', play_subscription_parse(36) === null, $failures);

$codes = array();
foreach (PLAY_SUBSCRIPTION_KINDS as $kind) {
    foreach (PLAY_SUBSCRIPTION_MONTHS as $months) {
        $codes[] = play_subscription_code($kind, $months);
    }
}
check('tizenhat csomag', count($codes) === 16 && count(array_unique($codes)) === 16, $failures);

exit($failures === 0 ? 0 : 1);
