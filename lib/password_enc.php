<?php
/**
 * A webes password_enc. A só 8 karakter: új értéknél
 * substr(sha1(mt_rand(0, 65535)), -8), ahogy a ducitars regisztráció
 * írja. A tárolt érték sha1(jelszó + só) és a só: 40 kisbetűs hex, plusz
 * a 8 karakter. Ellenőrzéskor a só a sor saját password_enc végéről jön.
 * A jelszó nem kerül SQL-be és nem kerül naplóba.
 */

function password_enc_new_salt(): string
{
    return substr(sha1((string) mt_rand(0, 65535)), -8);
}

/** Új só, vagy a megadott 8 karakter. A visszatérés 48 karakter. */
function password_enc_from_password(string $password, ?string $salt = null): string
{
    if ($salt === null || strlen($salt) !== 8) {
        $salt = password_enc_new_salt();
    }
    return sha1($password . $salt) . $salt;
}

/**
 * A do_login a sha1 előtt htmlspecialchars()-t hív, ENT_QUOTES és
 * ISO-8859-1 mellett. Az urldecode és a real_escape_string a hívóé:
 * a JSON jelszón urldecode, a kapcsolat pedig a latin1 escape.
 */
function password_enc_web_password(string $password): string
{
    return htmlspecialchars($password, ENT_QUOTES, 'ISO-8859-1');
}

/** A só a tárolt érték utolsó 8 karaktere, ahogy a do_login substrje. */
function password_enc_expected(string $password, string $stored): string
{
    $salt = strlen($stored) >= 8 ? substr($stored, -8) : '';
    return sha1($password . $salt) . $salt;
}

function password_enc_same(string $stored, string $expected): bool
{
    if ($stored === '' || strlen($stored) !== strlen($expected)) {
        return false;
    }
    return hash_equals($stored, $expected);
}

/**
 * A tárolt érték a sor saját utolsó 8 karakterével számolt sha1.
 * Eltérő hossz nem hív hash_equals()-t: PHP 8 ott ValueError-t dobna.
 */
function password_enc_matches(string $password, string $stored): bool
{
    if (strlen($stored) < 8) {
        return false;
    }
    $salt = substr($stored, -8);
    $expected = sha1($password . $salt) . $salt;
    if (strlen($stored) !== strlen($expected)) {
        return false;
    }
    return hash_equals($stored, $expected);
}
