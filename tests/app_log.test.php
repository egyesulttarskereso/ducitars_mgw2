<?php
/**
 * Önálló teszt a library.inc.php app_log() naplózó függvényére.
 * DB-kapcsolat NEM szükséges.
 *
 * Futtatás: php tests/app_log.test.php
 */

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

$logsDir = __DIR__ . '/../logs';
$channel = 'test-applog-' . bin2hex(random_bytes(6));
$zone = new DateTimeZone('Europe/Budapest');
$before = new DateTimeImmutable('now', $zone);
$expectedFile = $logsDir . '/' . $channel . '-' . $before->format('Y-m-d') . '.log';

// --- 1. app_log() letrehozza a logs/ mappat es a csatorna-fajlt ---
if (file_exists($expectedFile)) {
    unlink($expectedFile); // korabbi futas maradvanya, ha lenne
}
app_log($channel, 'elso uzenet');
check('logs/ mappa letezik app_log() utan', is_dir($logsDir), $failures);
check('a csatorna-fajl letrejon a vart neven', file_exists($expectedFile), $failures, "expected={$expectedFile}");

// --- 2. A fajl tartalmazza az uzenetet, idobelyeggel ---
$contents = file_get_contents($expectedFile);
check('a naplo tartalmazza az uzenetet', str_contains($contents, 'elso uzenet'), $failures, "contents={$contents}");
check(
    'a naplosor tartalmaz [EVE-HO-NAP ORA:PERC:MP] formatumu idobelyeget',
    (bool) preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] elso uzenet$/m', $contents, $stampMatch),
    $failures,
    "contents={$contents}"
);
$loggedAt = isset($stampMatch[1]) ? DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $stampMatch[1], $zone) : false;
$after = new DateTimeImmutable('now', $zone);
check(
    'az idobelyeg Europe/Budapest fali ora, nem a szerver UTC-je',
    $loggedAt instanceof DateTimeImmutable && $loggedAt >= $before->modify('-1 second') && $loggedAt <= $after->modify('+1 second'),
    $failures,
    'logged=' . ($stampMatch[1] ?? '') . ' before=' . $before->format('Y-m-d H:i:s') . ' after=' . $after->format('Y-m-d H:i:s')
);

// --- 3. Tobb hivas ugyanabba a fajlba appendel (nem irja felul) ---
app_log($channel, 'masodik uzenet');
$contents = file_get_contents($expectedFile);
check('a masodik uzenet is bekerul, az elso megmarad', str_contains($contents, 'elso uzenet') && str_contains($contents, 'masodik uzenet'), $failures);

// --- 4. Kulonbozo csatorna -> kulon fajl ---
$otherChannel = 'test-applog-' . bin2hex(random_bytes(6));
$day = (new DateTimeImmutable('now', $zone))->format('Y-m-d');
$otherFile = $logsDir . '/' . $otherChannel . '-' . $day . '.log';
app_log($otherChannel, 'masik csatorna uzenete');
check('kulonbozo csatorna kulon fajlba ir', file_exists($otherFile), $failures);
check('az eredeti csatorna fajlja nem tartalmazza a masik csatorna uzenetet', !str_contains(file_get_contents($expectedFile), 'masik csatorna uzenete'), $failures);

// --- 5. A csatornanev normalizalodik (nem enged path traversal-t) ---
$dangerousChannel = '../../evil';
app_log($dangerousChannel, 'ne szokjon ki a logs/ mappabol');
check(
    'veszelyes csatornanev NEM general fajlt a logs/ mappan kivul (2 szinttel feljebb)',
    !file_exists(dirname($logsDir, 3) . '/evil-' . $day . '.log'),
    $failures
);
check(
    'veszelyes csatornanev szanitizalva, de a logs/ mappan BELUL letrejon egy fajl',
    count(glob($logsDir . '/*evil-' . $day . '.log')) > 0,
    $failures
);

// --- Takaritas ---
@unlink($expectedFile);
@unlink($otherFile);
foreach (glob($logsDir . '/*evil*.log') as $f) {
    @unlink($f);
}

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
