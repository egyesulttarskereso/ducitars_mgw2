<?php
/**
 * Badge határ, levél-shard, eseményszámláló SQL és FCM payload.
 * Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/badge.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/badge_push.php';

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

check(
    'offsetes ISO-8601 budapesti nyari idore valt',
    badge_parse_time('2026-09-28T11:50:00+02:00') === '2026-09-28 11:50:00',
    $failures,
    (string) badge_parse_time('2026-09-28T11:50:00+02:00')
);
check(
    'UTC nyaron ket oraval kesobb van Budapesten',
    badge_parse_time('2026-09-28T09:50:00Z') === '2026-09-28 11:50:00',
    $failures,
    (string) badge_parse_time('2026-09-28T09:50:00Z')
);
check(
    'UTC telen egy oraval kesobb van Budapesten',
    badge_parse_time('2026-01-15T10:00:00Z') === '2026-01-15 11:00:00',
    $failures,
    (string) badge_parse_time('2026-01-15T10:00:00Z')
);
check(
    'offset nelkuli ido budapesti marad',
    badge_parse_time('2026-09-28 11:50:00') === '2026-09-28 11:50:00',
    $failures
);
check('szemet ido null', badge_parse_time('nem-ido') === null, $failures);
check('ures ido null', badge_parse_time('') === null, $failures);

check('mail shard 100567', badge_mail_table(100567) === 'mail_0567', $failures, (string) badge_mail_table(100567));
check('rovid tag id nem ad tablanevet', badge_mail_table(7) === null, $failures);
check('nulla tag id nem ad tablanevet', badge_mail_table(0) === null, $failures);

check('mindket hatar hianyzik', badge_later_cutoff(null, null) === null, $failures);
check('ures hatarok hianyoznak', badge_later_cutoff('', '0000-00-00 00:00:00') === null, $failures);
check(
    'egy hatar onmaga',
    badge_later_cutoff('2026-09-01 08:00:00', null) === '2026-09-01 08:00:00',
    $failures
);
check(
    'a kesobbi hatar szamit',
    badge_later_cutoff('2026-09-01 08:00:00', '2026-09-28 12:00:00') === '2026-09-28 12:00:00',
    $failures
);

$eventFn = new ReflectionFunction('badge_new_event_count');
$eventLines = file($eventFn->getFileName());
$eventBody = implode('', array_slice(
    $eventLines,
    $eventFn->getStartLine() - 1,
    $eventFn->getEndLine() - $eventFn->getStartLine() + 1
));
check(
    'hianyzo hatarnal a new_events 0, lekerdezes elott',
    str_contains($eventBody, 'if ($cutoff === null)') && str_contains($eventBody, 'return 0'),
    $failures
);

$eventSql = badge_event_count_sql();
check('az esemeny who szerint csoportosit', str_contains($eventSql, 'GROUP BY who'), $failures);
check('az esemeny nem szuri a what mezot', !str_contains($eventSql, 'what'), $failures);

$badgeLib = file_get_contents(__DIR__ . '/../lib/badge_counts.php');
check('a badge a masteren megy', is_string($badgeLib) && str_contains($badgeLib, 'db()') && !str_contains($badgeLib, 'db(true)'), $failures);

$mailSql = badge_unread_sql('ducitars_mail', 'mail_0567');
check('az olvasatlan status Unread', str_contains($mailSql, "status = 'Unread'"), $failures);
check('a szemetes kimarad', str_contains($mailSql, "folder_name <> 'Szemetes'"), $failures);
check('a mail shard a ducitars_mail.mail_0567', str_contains($mailSql, '`ducitars_mail`.`mail_0567`'), $failures);

$remainingSql = badge_remaining_sql();
check('a keret a members_counters pk', str_contains($remainingSql, 'subscription_remaining_mails') && str_contains($remainingSql, 'WHERE id = ?'), $failures);

$counts = array('unread_messages' => 2, 'new_events' => 3, 'remaining_mails' => 4);
$message = fcm_badge_message('device-token-secret', $counts, '/uzeneteim', 'Cím', 'Szöveg');
$data = $message['message']['data'];
check('data.unread_messages string', $data['unread_messages'] === '2', $failures);
check('data.new_events string', $data['new_events'] === '3', $failures);
check('data.remaining_mails string', $data['remaining_mails'] === '4', $failures);
check('data.navigation', $data['navigation'] === '/uzeneteim', $failures);
check('android jelveny a ket szam osszege', $message['message']['android']['notification']['notification_count'] === 5, $failures);
check('ios jelveny a ket szam osszege', $message['message']['apns']['payload']['aps']['badge'] === 5, $failures);
check('lathato hang', ($message['message']['apns']['payload']['aps']['sound'] ?? '') === 'default', $failures);

$silent = fcm_badge_message('device-token-secret', $counts, '/uzeneteim/100567', '', '', false);
$silentAps = $silent['message']['apns']['payload']['aps'];
check('csendesben nincs notification', !array_key_exists('notification', $silent['message']), $failures);
check('csendesben nincs hang', !array_key_exists('sound', $silentAps), $failures);
check('csendes content-available', ($silentAps['content-available'] ?? 0) === 1, $failures);
check('csendes jelveny', ($silentAps['badge'] ?? 0) === 5, $failures);
check('csendes navigation', $silent['message']['data']['navigation'] === '/uzeneteim/100567', $failures);
check('csendes szamlalo string', $silent['message']['data']['unread_messages'] === '2' && $silent['message']['data']['remaining_mails'] === '4', $failures);
check('csendes android priority', ($silent['message']['android']['priority'] ?? '') === 'HIGH', $failures);
check('csendes collapse', ($silent['message']['android']['collapse_key'] ?? '') === 't100567', $failures);
check('csendes apns collapse', ($silent['message']['apns']['headers']['apns-collapse-id'] ?? '') === 't100567', $failures);
check('lista navigacio nem szal', fcm_thread_navigation('/uzeneteim') === false, $failures);
check('szal navigacio', fcm_thread_navigation('/uzeneteim/100567') === true, $failures);

$wall = fcm_silent_message('device-token-secret', '/profilom/uzenofal');
$wallData = $wall['message']['data'];
$wallAps = $wall['message']['apns']['payload']['aps'];
check('fal data csak navigation', array_keys($wallData) === array('navigation') && $wallData['navigation'] === '/profilom/uzenofal', $failures);
check('fal nincs notification', !array_key_exists('notification', $wall['message']), $failures);
check('fal nincs hang', !array_key_exists('sound', $wallAps), $failures);
check('fal nincs jelveny', !array_key_exists('badge', $wallAps), $failures);
check('fal content-available', ($wallAps['content-available'] ?? 0) === 1, $failures);
check('fal collapse', ($wall['message']['android']['collapse_key'] ?? '') === 'uzenofal', $failures);
$onlinePush = fcm_silent_message('device-token-secret', '/profilom/uzenofal/online');
check('jelenlet navigation', ($onlinePush['message']['data']['navigation'] ?? '') === '/profilom/uzenofal/online', $failures);
check('jelenlet collapse', ($onlinePush['message']['android']['collapse_key'] ?? '') === 'uzenofal-online', $failures);
check('jelenlet nincs jelveny', !array_key_exists('badge', $onlinePush['message']['apns']['payload']['aps']), $failures);

$rawError = '{"error":{"status":"UNREGISTERED","message":"device-token-secret"}}';
check('UNREGISTERED felismerese', fcm_error_is_unregistered($rawError), $failures);
check(
    'firebase hiba roviden',
    fcm_error_text($rawError, 'device-token-secret', '') === 'UNREGISTERED [token]',
    $failures
);
check('ures firebase valasz', fcm_error_text(false, 'device-token-secret', 'timed out') === 'curl timed out', $failures);
check('mas hiba nem UNREGISTERED', !fcm_error_is_unregistered('INVALID_ARGUMENT'), $failures);

$log = badge_fcm_log_message(
    100567,
    $counts,
    array('ok' => false, 'status' => 404, 'message_id' => '', 'error' => $rawError, 'unregistered' => true),
    'device-token-secret'
);
check('a naplosorban benne van a tag es a ket szam', str_contains($log, 'member=100567') && str_contains($log, 'unread=2') && str_contains($log, 'events=3') && str_contains($log, 'remaining=4') && str_contains($log, 'status=404'), $failures, $log);
check('a naplosorbol hianyzik a push token', !str_contains($log, 'device-token-secret'), $failures, $log);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
