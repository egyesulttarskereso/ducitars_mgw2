<?php
/**
 * Badge végpontok validációja, adatbázis nélkül.
 *
 * Futtatás: php tests/badge_push.test.php
 */

$php_bin = PHP_BINARY;
$fixture = __DIR__ . '/fixtures/badge_request.php';
$failures = 0;

function run_badge(string $php_bin, string $fixture, string $script, array $envOverrides, string $bodyJson): array
{
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    $envOverrides['TEST_SCRIPT'] = $script;
    if ($bodyJson !== '') {
        $envOverrides['TEST_BODY'] = $bodyJson;
    }
    $env = array_merge($_ENV, getenv() ?: array(), $envOverrides);
    $proc = proc_open(escapeshellarg($php_bin) . ' ' . escapeshellarg($fixture), $descriptors, $pipes, null, $env);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    return array('stdout' => (string) $stdout, 'stderr' => (string) $stderr);
}

function check(string $label, bool $condition, int &$failures, string $detail = ''): void
{
    if ($condition) {
        echo "PASS: $label\n";
    } else {
        echo "FAIL: $label" . ($detail !== '' ? " ($detail)" : '') . "\n";
        $failures++;
    }
}

$cases = array(
    array('badge_push_mail', array('TEST_API_KEY' => ''), '{}', 'Érvénytelen API kulcs', 'levél hianyzo kulcs'),
    array('badge_push_mail', array('TEST_API_KEY' => 'rossz'), '{"member_id":123}', 'Érvénytelen API kulcs', 'levél hibas kulcs'),
    array('badge_push_mail', array('TEST_API_KEY' => 'test-api-key-123', 'TEST_METHOD' => 'GET'), '{"member_id":123}', 'Nem engedélyezett metódus', 'levél GET'),
    array('badge_push_mail', array('TEST_API_KEY' => 'test-api-key-123'), '{}', 'Érvénytelen member_id', 'levél hianyzo member_id'),
    array('badge_push_mail', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":"abc"}', 'Érvénytelen member_id', 'levél szoveges member_id'),
    array('badge_push_mail', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":"abc"}', 'Érvénytelen partner_id', 'levél hibas partner'),
    array('badge_push_mail', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":123}', 'Érvénytelen partner_id', 'levél azonos partner'),
    array('badge_push_thread', array('TEST_API_KEY' => ''), '{}', 'Érvénytelen API kulcs', 'szal hianyzo kulcs'),
    array('badge_push_thread', array('TEST_API_KEY' => 'rossz'), '{"member_id":123,"partner_id":456}', 'Érvénytelen API kulcs', 'szal hibas kulcs'),
    array('badge_push_thread', array('TEST_API_KEY' => 'test-api-key-123', 'TEST_METHOD' => 'GET'), '{"member_id":123,"partner_id":456}', 'Nem engedélyezett metódus', 'szal GET'),
    array('badge_push_thread', array('TEST_API_KEY' => 'test-api-key-123'), '{"partner_id":456}', 'Érvénytelen member_id', 'szal hianyzo member_id'),
    array('badge_push_thread', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123}', 'Érvénytelen partner_id', 'szal hianyzo partner_id'),
    array('badge_push_thread', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":123}', 'Érvénytelen partner_id', 'szal azonos partner'),
    array('badge_push_thread', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":"16777216"}', 'Érvénytelen partner_id', 'szal tul nagy partner'),
    array('badge_push_board', array('TEST_API_KEY' => ''), '{}', 'Érvénytelen API kulcs', 'fal hianyzo kulcs'),
    array('badge_push_board', array('TEST_API_KEY' => 'test-api-key-123', 'TEST_METHOD' => 'GET'), '{"member_id":123}', 'Nem engedélyezett metódus', 'fal GET'),
    array('badge_push_board', array('TEST_API_KEY' => 'test-api-key-123'), '{}', 'Érvénytelen member_id', 'fal hianyzo member_id'),
    array('badge_push_board_online', array('TEST_API_KEY' => ''), '{}', 'Érvénytelen API kulcs', 'jelenlet hianyzo kulcs'),
    array('badge_push_board_online', array('TEST_API_KEY' => 'test-api-key-123'), '{}', 'Érvénytelen member_id', 'jelenlet hianyzo member_id'),
    array('badge_push_hibernate', array('TEST_API_KEY' => ''), '{}', 'Érvénytelen API kulcs', 'ebredes hianyzo kulcs'),
    array('badge_push_hibernate', array('TEST_API_KEY' => 'test-api-key-123', 'TEST_METHOD' => 'GET'), '{"member_id":123,"partner_id":456}', 'Nem engedélyezett metódus', 'ebredes GET'),
    array('badge_push_hibernate', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123}', 'Érvénytelen partner_id', 'ebredes hianyzo partner'),
    array('badge_push_hibernate', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":123}', 'Érvénytelen partner_id', 'ebredes azonos partner'),
    array('badge_push_wink', array('TEST_API_KEY' => ''), '{}', 'Érvénytelen API kulcs', 'instant hianyzo kulcs'),
    array('badge_push_wink', array('TEST_API_KEY' => 'test-api-key-123', 'TEST_METHOD' => 'GET'), '{"member_id":123,"partner_id":456,"type":1}', 'Nem engedélyezett metódus', 'instant GET'),
    array('badge_push_wink', array('TEST_API_KEY' => 'test-api-key-123'), '{"partner_id":456,"type":1}', 'Érvénytelen member_id', 'instant hianyzo member'),
    array('badge_push_wink', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"type":1}', 'Érvénytelen partner_id', 'instant hianyzo partner'),
    array('badge_push_wink', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":123,"type":1}', 'Érvénytelen partner_id', 'instant azonos partner'),
    array('badge_push_wink', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":456}', 'Érvénytelen típus', 'instant hianyzo type'),
    array('badge_push_wink', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":456,"type":8}', 'Érvénytelen típus', 'instant type 8'),
    array('badge_push_wink', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":456,"type":"0"}', 'Érvénytelen típus', 'instant type 0'),
    array('badge_push_board_reply', array('TEST_API_KEY' => ''), '{}', 'Érvénytelen API kulcs', 'valasz hianyzo kulcs'),
    array('badge_push_board_reply', array('TEST_API_KEY' => 'test-api-key-123'), '{"partner_id":456}', 'Érvénytelen member_id', 'valasz hianyzo member'),
    array('badge_push_board_reply', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":"16777216"}', 'Érvénytelen partner_id', 'valasz tul nagy partner'),
    array('badge_push_new_pic', array('TEST_API_KEY' => ''), '{}', 'Érvénytelen API kulcs', 'kep hianyzo kulcs'),
    array('badge_push_new_pic', array('TEST_API_KEY' => 'test-api-key-123'), '{}', 'Érvénytelen member_id', 'kep hianyzo member'),
    array('badge_push_new_pic', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":"abc"}', 'Érvénytelen partner_id', 'kep hibas partner'),
    array('badge_push_seen', array('TEST_API_KEY' => ''), '{}', 'Érvénytelen API kulcs', 'latta hianyzo kulcs'),
    array('badge_push_seen', array('TEST_API_KEY' => 'rossz'), '{"member_id":123,"partner_id":456}', 'Érvénytelen API kulcs', 'latta hibas kulcs'),
    array('badge_push_seen', array('TEST_API_KEY' => 'test-api-key-123', 'TEST_METHOD' => 'GET'), '{"member_id":123,"partner_id":456}', 'Nem engedélyezett metódus', 'latta GET'),
    array('badge_push_seen', array('TEST_API_KEY' => 'test-api-key-123'), '{"partner_id":456}', 'Érvénytelen member_id', 'latta hianyzo member'),
    array('badge_push_seen', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123}', 'Érvénytelen partner_id', 'latta hianyzo partner'),
    array('badge_push_seen', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":"abc"}', 'Érvénytelen partner_id', 'latta hibas partner'),
    array('badge_push_seen', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":"16777216"}', 'Érvénytelen partner_id', 'latta tul nagy partner'),
    array('badge_push_seen', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":123}', '', 'latta azonos partner'),
    array('badge_push_seen', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":123,"partner_id":100000}', '', 'latta rendszer nezo'),
    array('badge_push_event', array('TEST_API_KEY' => ''), '{}', 'Érvénytelen API kulcs', 'esemeny hianyzo kulcs'),
    array('badge_push_event', array('TEST_API_KEY' => 'rossz'), '{"member_id":123}', 'Érvénytelen API kulcs', 'esemeny hibas kulcs'),
    array('badge_push_event', array('TEST_API_KEY' => 'test-api-key-123', 'TEST_METHOD' => 'GET'), '{"member_id":123}', 'Nem engedélyezett metódus', 'esemeny GET'),
    array('badge_push_event', array('TEST_API_KEY' => 'test-api-key-123'), '{"member_id":"16777216"}', 'Érvénytelen member_id', 'esemeny tul nagy member_id'),
    array('badge_counts', array('TEST_API_KEY' => 'test-api-key-123'), '{}', 'Érvénytelen vagy hiányzó token', 'szamlalo session nelkul'),
    array('badge_counts', array('TEST_API_KEY' => 'test-api-key-123', 'TEST_METHOD' => 'GET'), '{}', 'Nem engedélyezett metódus', 'szamlalo GET'),
    array('badge_cursors', array('TEST_API_KEY' => 'test-api-key-123'), '{"previous_login_at":"nem-ido"}', 'Érvénytelen vagy hiányzó token', 'kurzor session nelkul'),
    array('badge_cursors', array('TEST_API_KEY' => ''), '{}', 'Érvénytelen API kulcs', 'kurzor hianyzo kulcs'),
);

foreach ($cases as $case) {
    $out = run_badge($php_bin, $fixture, $case[0], $case[1], $case[2]);
    $json = json_decode($out['stdout'], true);
    $error = is_array($json) && isset($json['error']) ? (string) $json['error'] : '';
    $ok = $case[3] === ''
        ? is_array($json) && ($json['success'] ?? false) === true && !isset($json['error'])
        : $error === $case[3];
    check($case[4], $ok, $failures, $out['stdout'] . $out['stderr']);
}

echo "Kezi teszt: service account a secrets/ducitars-fcm.json alatt,\n";
echo "egy teszt tag push_token_id-jével POST /badge_push_mail, majd a\n";
echo "logs/fcm-*.log sora (tag, ket szam, status, message id, token nelkul).\n";

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
