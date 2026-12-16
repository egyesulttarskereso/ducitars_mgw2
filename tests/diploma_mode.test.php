<?php
/**
 * Diplomás mód: jogosultság, SQL, session mező, belépési SELECT.
 * Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/diploma_mode.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/diploma_mode.php';
require_once __DIR__ . '/../lib/member_session.php';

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

$on = diploma_mode_decide('yes', 'yes');
$off = diploma_mode_decide('yes', 'no');
$exitWithoutPay = diploma_mode_decide('no', 'no');
$blocked = diploma_mode_decide('no', 'yes');
$badPay = diploma_mode_decide('YES', 'yes');
$badRequest = diploma_mode_decide('yes', 'YES');

check('bekapcsolas joggal', $on['ok'] === true && $on['mode'] === 'yes', $failures);
check('kikapcsolas joggal', $off['ok'] === true && $off['mode'] === 'no', $failures);
check('kilepes jog nelkul', $exitWithoutPay['ok'] === true && $exitWithoutPay['mode'] === 'no', $failures);
check(
    'bekapcsolas jog nelkul',
    $blocked['ok'] === false && $blocked['status'] === 403 && $blocked['error'] === 'A diplomás módhoz előfizetés kell',
    $failures
);
check('rossz pay literal', $badPay['ok'] === false && $badPay['status'] === 403, $failures);
check('rossz keress', $badRequest['ok'] === false && $badRequest['status'] === 400, $failures);

check('parse yes', diploma_mode_parse('yes') === 'yes', $failures);
check('parse no', diploma_mode_parse('no') === 'no', $failures);
check('parse ures', diploma_mode_parse('') === null, $failures);
check('parse true szo', diploma_mode_parse('true') === null, $failures);
check('parse nagybetu', diploma_mode_parse('Yes') === null, $failures);

$payload = diploma_mode_payload('yes', 'yes');
$payloadOff = diploma_mode_payload('no', 'no');
check(
    'valasz be',
    $payload['success'] === true && $payload['diploma_mode'] === true && $payload['pay_diploma_mode'] === true,
    $failures
);
check(
    'valasz ki',
    $payloadOff['success'] === true && $payloadOff['diploma_mode'] === false && $payloadOff['pay_diploma_mode'] === false,
    $failures
);

$_SESSION['sess_member_all_data'] = array('md_diploma_mode' => 'no', 'md_pay_diploma_mode' => 'yes');
diploma_mode_remember('yes');
check(
    'session koveti',
    ($_SESSION['sess_member_all_data']['md_diploma_mode'] ?? '') === 'yes'
        && ($_SESSION['sess_member_all_data']['md_pay_diploma_mode'] ?? '') === 'yes',
    $failures
);

$select = diploma_mode_select_sql();
$update = diploma_mode_update_sql();
check('olvasas egy sor', $select === 'SELECT pay_diploma_mode, diploma_mode FROM members_datas WHERE id = ? LIMIT 1', $failures);
check('iras placeholder', $update === 'UPDATE members_datas SET diploma_mode = ? WHERE id = ?', $failures);
check('nincs idegen tabla', !str_contains($select . $update, 'hibernated') && !str_contains($select . $update, 'archive'), $failures);
check('nincs slave minta', !str_contains(file_get_contents(__DIR__ . '/../lib/diploma_mode.php') ?: '', 'db(true)'), $failures);

mgw2_api('diploma_mode');
check('api komment olvasas', str_starts_with(mgw2_sql($select), "-- mgw2 API diploma_mode\n"), $failures);
check('api komment iras', str_starts_with(mgw2_sql($update), "-- mgw2 API diploma_mode\n"), $failures);

$loginSql = member_profile_select_sql('members_datas', 'WHERE m.id = ?');
check('belepes diploma_mode', str_contains($loginSql, 'md.diploma_mode AS md_diploma_mode'), $failures);
check('belepes pay_diploma_mode', str_contains($loginSql, 'md.pay_diploma_mode AS md_pay_diploma_mode'), $failures);

$endpoint = file_get_contents(__DIR__ . '/../api/diploma_mode.php');
check('session kell', is_string($endpoint) && str_contains($endpoint, 'require_user_auth'), $failures);
check(
    'a kliens nem ad userid-t',
    is_string($endpoint) && !str_contains($endpoint, 'userid') && !str_contains($endpoint, '$_POST'),
    $failures
);
check('mezo a torzsbol', is_string($endpoint) && str_contains($endpoint, "request_field('diploma_mode')"), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
