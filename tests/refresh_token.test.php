<?php
/**
 * A refresh token hash formátuma, adatbázis nélkül.
 * Futtatás: php tests/refresh_token.test.php
 */

if (!defined('API_KEY')) {
    putenv('API_KEY=irrelevant-for-this-test');
    putenv('SESSION_ENC_KEY=' . base64_encode(random_bytes(32)));
}

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
require_once __DIR__ . '/../lib/refresh_token.php';

$failures = 0;

function check(string $label, bool $condition, int &$failures): void
{
    if ($condition) {
        echo "PASS: $label\n";
    } else {
        echo "FAIL: $label\n";
        $failures++;
    }
}

check('a lejarat 30 nap', REFRESH_TOKEN_TTL === 30 * 24 * 60 * 60, $failures);

$hash = refresh_token_hash('a');
check('a hash 32 bajt', strlen($hash) === 32, $failures);
check('ugyanaz a bemenet ugyanaz a hash', $hash === refresh_token_hash('a'), $failures);
check('mas bemenet mas hash', $hash !== refresh_token_hash('b'), $failures);

$wellFormed = refresh_token_is_well_formed(bin2hex(random_bytes(32)));
check('64 kisbetus hex ervenyes forma', $wellFormed, $failures);
check('rovid token ervenytelen', !refresh_token_is_well_formed('abcd'), $failures);
check('nagybetu hex ervenytelen', !refresh_token_is_well_formed(str_repeat('A', 64)), $failures);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
