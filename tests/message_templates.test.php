<?php
/**
 * Levélsablonok: SQL alak, subject nélkül, id szerint csökkenő.
 * Adatbázis és hálózat nélkül.
 *
 * Futtatás: php tests/message_templates.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/message_templates.php';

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

$sql = message_templates_sql('ducitars_mail');
check('templates tabla', str_contains($sql, '`ducitars_mail`.`templates`'), $failures);
check('user_id szuro', str_contains($sql, 'WHERE user_id = ?'), $failures);
check('id csokkeno', str_contains($sql, 'ORDER BY id DESC'), $failures);
check('nincs date_added', !str_contains($sql, 'date_added'), $failures);
check('nincs subject', !str_contains($sql, 'subject'), $failures);
check('is_ai', str_contains($sql, 'is_ai'), $failures);
check('txt', str_contains($sql, 'txt'), $failures);
check('egy kotott', substr_count($sql, '?') === 1, $failures, (string) substr_count($sql, '?'));
check('nincs ablakfuggveny', !str_contains($sql, 'ROW_NUMBER'), $failures);

mgw2_api('message_templates');
$marked = mgw2_sql($sql);
check('api komment', str_starts_with($marked, "-- mgw2 API message_templates\n"), $failures, substr($marked, 0, 40));

$row = message_templates_row(array(
    'id' => '15',
    'txt' => 'Szia',
    'attachments' => 'kep.jpg',
    'is_ai' => 'yes',
));
check('azonosito szam', $row['id'] === 15, $failures);
check('szoveg', $row['text'] === 'Szia', $failures);
check('ai igaz', $row['is_ai'] === true, $failures);
check('csatolmany url', isset($row['attachments'][0]) && str_contains($row['attachments'][0], '/attache_pic/kep.jpg'), $failures, $row['attachments'][0] ?? '');

$plain = message_templates_row(array(
    'id' => 2,
    'txt' => '',
    'attachments' => '',
    'is_ai' => 'no',
));
check('ai hamis', $plain['is_ai'] === false, $failures);
check('ures csatolmany', $plain['attachments'] === array(), $failures);
check('a sorban nincs subject', !array_key_exists('subject', $row), $failures);

$lib = file_get_contents(__DIR__ . '/../lib/message_templates.php');
check('a lekerdezes a masteren megy', is_string($lib) && str_contains($lib, 'db()') && !str_contains($lib, 'db(true)'), $failures);
check('a keses indoka a kommentben van', is_string($lib) && str_contains($lib, 'A slave késése'), $failures);

$endpoint = file_get_contents(__DIR__ . '/../api/message_templates.php');
check('session kell', is_string($endpoint) && str_contains($endpoint, 'require_user_auth'), $failures);
check('a valasz a taghoz kotott', is_string($endpoint) && str_contains($endpoint, 'message_templates_for_member'), $failures);
check('a kliens nem ad userid-t', is_string($endpoint) && !str_contains($endpoint, 'partner_id') && !str_contains($endpoint, "body['user"), $failures);

echo $failures === 0 ? "OK\n" : "FAILURES: $failures\n";
exit($failures === 0 ? 0 : 1);
