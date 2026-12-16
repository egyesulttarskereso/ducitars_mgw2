<?php
/**
 * Pár-kérdés kérdésválasztás: új ívnél active=yes, mentett ívnél nincs szűrés.
 * Adatbázis nélkül.
 *
 * Futtatás: php tests/pair_quiz.test.php
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('pair_quiz');
require_once __DIR__ . '/../lib/pair_quiz.php';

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

$random = pair_quiz_random_sql();
check('uj veletlen', str_contains($random, "active = 'yes'") && str_contains($random, 'ORDER BY RAND() LIMIT 5'), $failures, $random);

$stored = pair_quiz_question_sql(5, false);
check('mentett iv', str_contains($stored, 'id IN (?,?,?,?,?)') && !str_contains($stored, 'active'), $failures, $stored);

$fresh = pair_quiz_question_sql(5, true);
check('uj bekuldes', str_contains($fresh, 'id IN (?,?,?,?,?)') && str_contains($fresh, "AND active = 'yes'"), $failures, $fresh);
check('nem ir', !preg_match('#\b(UPDATE|DELETE|INSERT|ALTER)\b#i', $random . $stored . $fresh), $failures);

if ($failures > 0) {
    echo "HIBA: $failures\n";
    exit(1);
}
echo "OK\n";
