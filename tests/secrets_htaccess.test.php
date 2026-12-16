<?php
/**
 * A secrets/ mappa webről tiltott, a service account JSON pedig nincs a repóban.
 * Futtatás: php tests/secrets_htaccess.test.php
 */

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

$root = dirname(__DIR__);
$htaccess = (string) file_get_contents($root . '/.htaccess');
$deny = (string) file_get_contents($root . '/secrets/.htaccess');
$ignore = (string) file_get_contents($root . '/.gitignore');

check(
    'gyoker .htaccess 404-et ad a /secrets utra',
    str_contains($htaccess, 'RedirectMatch 404 ^/secrets(/|$)')
        && str_contains($htaccess, 'RewriteRule ^/?secrets(/|$) - [F,L]')
        && str_contains($htaccess, '<Files "ducitars-fcm.json">')
        && str_contains($htaccess, '<Files "ducitars-play.json">'),
    $failures
);
check(
    'secrets/.htaccess mindent tilt',
    str_contains($deny, 'Require all denied')
        && str_contains($deny, 'RewriteRule .* - [F,L]')
        && str_contains($deny, '<Files "*">'),
    $failures
);
check(
    'a service account json kimarad a repobol',
    str_contains($ignore, 'secrets/*'),
    $failures
);
check(
    'a secrets/.htaccess bekerul a repoba',
    str_contains($ignore, '!secrets/.htaccess'),
    $failures
);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
