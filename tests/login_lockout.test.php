<?php
/**
 * Önálló teszt a library.inc.php login_lockout_*() kumulatív,
 * időbeli-lecsengés-nélküli zárolási mechanizmusára. DB-kapcsolat NEM
 * szükséges — ezek pure fájl-alapú függvények.
 *
 * Direktben (nem login.php-n keresztül) teszteljük, mert a login.php-ban
 * a rövid rate_limit_check() ÉS a login_lockout_*() jelenleg ugyanazt a
 * "10" küszöböt használja — egy gyors automatizált teszt (ami mindig egy
 * pár másodperces időintervallumon belül fut) sosem tudná elkülöníteni a
 * kettő hatását integrációs szinten, mert a rövid limiter mindig előbb
 * tüzelne. A login_lockout_*() valódi hozzáadott értéke (lassú, "türelmes"
 * brute-force elleni védelem) csak percek/órák alatt, VALÓDI időmúlással
 * figyelhető meg — ezért itt a library függvényeit direktben teszteljük.
 *
 * Futtatás: php tests/login_lockout.test.php
 */

if (!defined('API_KEY')) {
    putenv('API_KEY=irrelevant-for-this-test');
}

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';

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

// Egyedi kulcs, hogy a teszt ismételt futtatásai ne zavarják egymást.
$key = 'test-lockout-' . bin2hex(random_bytes(8));

// --- 1. Friss kulcs -> nincs zárolva ---
$status = login_lockout_status($key);
check('friss kulcs nincs zarolva', $status['locked'] === false, $failures);

// --- 2. 9 sikertelen probalkozas -> meg nincs zarolva ---
for ($i = 1; $i <= 9; $i++) {
    login_lockout_record_failure($key, 10, 7200);
}
$status = login_lockout_status($key);
check('9 hiba utan meg nincs zarolva', $status['locked'] === false, $failures, 'status=' . json_encode($status));

// --- 3. 10. sikertelen probalkozas -> zarolva, kb. 2 orara ---
login_lockout_record_failure($key, 10, 7200);
$status = login_lockout_status($key);
check('10. hiba utan zarolva van', $status['locked'] === true, $failures, 'status=' . json_encode($status));
check(
    '2 ora korul van a hatralevo ido (7195-7200s koze esik)',
    $status['locked'] && $status['remaining_seconds'] >= 7195 && $status['remaining_seconds'] <= 7200,
    $failures,
    'remaining_seconds=' . ($status['remaining_seconds'] ?? 'n/a')
);

// --- 4. Zarolas alatt tovabbi hiba rogzitese NEM novel/hosszabbit (a
// hivo kodnak elobb a status-t kellene ellenoriznie, de igy sem szabad
// hibaznia/tovabb novelnie a zarolast) ---
$statusBefore = login_lockout_status($key);
login_lockout_record_failure($key, 10, 7200);
$statusAfter = login_lockout_status($key);
check(
    'zarolas alatt egy tovabbi hiba nem hosszabbitja a zarolast',
    abs($statusAfter['remaining_seconds'] - $statusBefore['remaining_seconds']) <= 1,
    $failures,
    "before={$statusBefore['remaining_seconds']} after={$statusAfter['remaining_seconds']}"
);

// --- 5. Sikeres login nullazza a zarolast/szamlalot ---
login_lockout_record_success($key);
$status = login_lockout_status($key);
check('sikeres login utan nincs zarolva', $status['locked'] === false, $failures, 'status=' . json_encode($status));

// --- 6. Nullazas utan ujra 0-rol indul a szamlalo (9 hiba meg nem zarol) ---
for ($i = 1; $i <= 9; $i++) {
    login_lockout_record_failure($key, 10, 7200);
}
$status = login_lockout_status($key);
check('nullazas utan 9 uj hiba meg nem zarol', $status['locked'] === false, $failures, 'status=' . json_encode($status));

// --- 7. Kulon kulcs (mas email) fuggetlen szamlalot kap ---
$otherKey = 'test-lockout-' . bin2hex(random_bytes(8));
for ($i = 1; $i <= 10; $i++) {
    login_lockout_record_failure($otherKey, 10, 7200);
}
$statusOther = login_lockout_status($otherKey);
$statusOriginal = login_lockout_status($key);
check('a masik kulcs zarolasa fuggetlen az eredetitol', $statusOther['locked'] === true, $failures);
check('az eredeti kulcs nem zarolt a masik kulcs miatt', $statusOriginal['locked'] === false, $failures);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
