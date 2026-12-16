<?php
/**
 * Önálló teszt a lib/session_token.php AES-256-GCM alapú
 * encode/decode-jára. DB-kapcsolat NEM szükséges (a config.inc.php
 * betöltése csak konstansokat definiál, nem csatlakozik adatbázishoz).
 *
 * Futtatás: php tests/session_token.test.php
 */

if (!defined('SESSION_ENC_KEY')) {
    putenv('SESSION_ENC_KEY=' . base64_encode(random_bytes(32)));
    putenv('API_KEY=irrelevant-for-this-test');
}

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../lib/session_token.php';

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

// --- 1. Round-trip: encode -> decode ugyanazt a session_id-t adja vissza ---
$sessionId = 'abc123def456ghi789';
$token = session_token_encode($sessionId);
$decoded = session_token_decode($token);
check('round-trip encode/decode ugyanazt a session_id-t adja', $decoded === $sessionId, $failures, "decoded=" . var_export($decoded, true));

// --- 2. Két encode ugyanarra a session_id-re KÜLÖNBÖZŐ tokent ad (random IV) ---
$token2 = session_token_encode($sessionId);
check('ket encode kulonbozo tokent ad (random IV)', $token !== $token2, $failures);
check('a masodik token is ugyanarra a session_id-re decode-olodik', session_token_decode($token2) === $sessionId, $failures);

// --- 3. Manipulált token (bitflip a cipher/tag reszen) -> decode false ---
$tamperedToken = substr($token, 0, -2) . (substr($token, -2) === '00' ? '01' : '00');
check('manipulalt token decode-ja false-t ad', session_token_decode($tamperedToken) === false, $failures);

// --- 4. Tul rovid / hibas formatumu token -> false, nem hibaz ---
check('ures string token decode-ja false', session_token_decode('') === false, $failures);
check('tul rovid hex token decode-ja false', session_token_decode('aabbcc') === false, $failures);
check('nem-hex token decode-ja false', session_token_decode('this-is-not-hex!!') === false, $failures);

// --- 5. Rossz kulccsal titkositott token nem decode-olodik ---
$otherKeyToken = null;
putenv('SESSION_ENC_KEY_BACKUP=' . SESSION_ENC_KEY);
// Új kulcs szimulálása: közvetlenül más kulccsal titkosítunk (a konstans
// nem redefinálható, ezért egy kis trükk: közvetlenül openssl-lel).
$otherKey = base64_encode(random_bytes(32));
$iv = random_bytes(12);
$tag = '';
$cipher = openssl_encrypt($sessionId, 'aes-256-gcm', $otherKey, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
$otherKeyToken = bin2hex($iv . $tag . $cipher);
check('mas kulccsal titkositott token decode-ja false', session_token_decode($otherKeyToken) === false, $failures);

echo "\n" . ($failures === 0 ? 'ALL PASS' : "$failures FAILURE(S)") . "\n";
exit($failures === 0 ? 0 : 1);
