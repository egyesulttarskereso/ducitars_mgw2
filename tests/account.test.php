<?php
/**
 * Account: státusz, VIP a welcome szabályával, SQL.
 * Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/account.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/account.php';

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

$now = '2026-11-06 15:00:00';

$activeVip = account_view('active', '2026-12-01 10:00:00', 'no', $now);
$welcomeVip = welcome_vip('2026-12-01 10:00:00', 'no', $now);
check(
    'aktiv vip',
    $activeVip !== null
        && $activeVip['success'] === true
        && $activeVip['status'] === 'active'
        && $activeVip['vip'] === $welcomeVip['vip']
        && $activeVip['vip_until'] === $welcomeVip['vip_until']
        && $activeVip['vip'] === 'vip',
    $failures
);

$plus = account_view('active', '2026-12-01 10:00:00', 'yes', $now);
check('aktiv vip plus', $plus !== null && $plus['vip'] === 'vip_plus' && $plus['vip_until'] === '2026-12-01 10:00:00', $failures);

$expired = account_view('active', '2026-01-01 00:00:00', 'yes', $now);
check('lejart vip plus', $expired !== null && $expired['vip'] === 'none' && $expired['vip_until'] === '2026-01-01 00:00:00', $failures);

$sameSecond = account_view('active', $now, 'no', $now);
check('lejart pillanat meg vip', $sameSecond !== null && $sameSecond['vip'] === 'vip' && $sameSecond['vip_until'] === $now, $failures);

$empty = account_view('active', null, 'yes', $now);
$zero = account_view('active', '0000-00-00 00:00:00', 'no', $now);
$bad = account_view('active', 'nem-ido', 'yes', $now);
check(
    'nincs vip',
    $empty !== null && $empty['vip'] === 'none' && $empty['vip_until'] === null
        && $zero !== null && $zero['vip'] === 'none' && $zero['vip_until'] === null
        && $bad !== null && $bad['vip'] === 'none' && $bad['vip_until'] === null,
    $failures
);

check('rossz plusz jelzo', account_view('active', '2026-12-01 10:00:00', 'YES', $now)['vip'] === 'vip', $failures);

$diploma = account_view('active', '2026-12-01 10:00:00', 'no', $now, 'yes', 'yes');
check(
    'aktiv diplomás mód',
    $diploma !== null && $diploma['pay_diploma_mode'] === true && $diploma['diploma_mode'] === true && $diploma['vip'] === 'vip',
    $failures
);
$diplomaOff = account_view('active', '2026-12-01 10:00:00', 'yes', $now, 'no', 'yes');
check(
    'pay nelkul a bekapcsolt mod meg latszik',
    $diplomaOff !== null && $diplomaOff['pay_diploma_mode'] === false && $diplomaOff['diploma_mode'] === true,
    $failures
);
check(
    'alapbol nincs diplomás jelzo',
    $activeVip !== null && $activeVip['pay_diploma_mode'] === false && $activeVip['diploma_mode'] === false,
    $failures
);
check('rossz diplomás literal', account_view('active', '2026-12-01 10:00:00', 'no', $now, 'YES', 'YES')['diploma_mode'] === false, $failures);

foreach (array('hibernated', 'deleted', 'registered') as $status) {
    $row = account_view($status, '2026-12-01 10:00:00', 'yes', $now, 'yes', 'yes');
    check(
        $status . ' none',
        $row !== null && $row['status'] === $status && $row['vip'] === 'none' && $row['vip_until'] === null && $row['success'] === true
            && $row['pay_diploma_mode'] === false && $row['diploma_mode'] === false,
        $failures
    );
}

$eve = '2026-12-24 15:00:00';
$eveGift = account_view('active', '2026-01-01 00:00:00', 'yes', $eve);
check(
    'szenteste lejart sima vip',
    $eveGift !== null && $eveGift['vip'] === 'vip' && $eveGift['vip_until'] === '2026-12-24 23:59:59',
    $failures
);
$eveLive = account_view('active', '2026-12-31 00:00:00', 'yes', $eve);
check('szenteste elo vip plus marad', $eveLive !== null && $eveLive['vip'] === 'vip_plus' && $eveLive['vip_until'] === '2026-12-31 00:00:00', $failures);
$eveHibernated = account_view('hibernated', null, 'yes', $eve);
check('szenteste hibernalt none', $eveHibernated !== null && $eveHibernated['vip'] === 'none' && $eveHibernated['vip_until'] === null, $failures);
check('gold nem megy ki', account_view('gold', '2026-12-01 10:00:00', 'yes', $now) === null, $failures);
check('ures statusz', account_view('', null, 'no', $now) === null, $failures);

$statusSql = account_status_sql();
$subSql = account_subscription_sql();
check('statusz sql', $statusSql === 'SELECT status FROM members WHERE id = ? LIMIT 1', $failures);
check(
    'csak members_datas',
    $subSql === 'SELECT subscription_time, pay_vipplus_mode, pay_diploma_mode, diploma_mode FROM members_datas WHERE id = ? LIMIT 1',
    $failures
);
check('nincs mas adattabla', !str_contains($statusSql . $subSql, 'archive') && !str_contains($statusSql . $subSql, 'hibernated'), $failures);

mgw2_api('account');
check('api komment', str_starts_with(mgw2_sql($statusSql), "-- mgw2 API account\n"), $failures);
check('lejarat komment', str_starts_with(mgw2_sql($subSql), "-- mgw2 API account\n"), $failures);

$lib = file_get_contents(__DIR__ . '/../lib/account.php');
$endpoint = file_get_contents(__DIR__ . '/../api/account.php');
check('nincs iras', is_string($lib) && !str_contains($lib, 'INSERT') && !str_contains($lib, 'UPDATE') && !str_contains($lib, 'DELETE'), $failures);
check('nincs kupon', is_string($lib) && !str_contains($lib, 'coupon') && !str_contains($lib, 'vip_coupons'), $failures);
check('nincs play', is_string($lib) && !str_contains($lib, 'play'), $failures);
check('ajanlo lista erintetlen', is_string($lib) && !str_contains($lib, 'welcome_session') && !str_contains($lib, 'welcome_payload'), $failures);
check('active utan a lejarat', is_string($lib) && str_contains($lib, "if (\$status === 'active')"), $failures);
check('master', is_string($lib) && str_contains($lib, '$db = db();') && !str_contains($lib, 'db(true)'), $failures);
check('session kell', is_string($endpoint) && str_contains($endpoint, 'require_user_auth'), $failures);
check('a kliens nem ad userid-t', is_string($endpoint) && !str_contains($endpoint, 'userid') && !str_contains($endpoint, 'php://input') && !str_contains($endpoint, '$_POST'), $failures);
check('budapesti ido', is_string($lib) && str_contains($lib, 'Europe/Budapest'), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
