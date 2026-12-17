<?php
/**
 * Elfelejtett jelszó. A cím a members és a members_datas, majd ha ott
 * nincs sor, a members_datas_hibernated táblában kereshető. A levél
 * linkje a tárolt email HEX(AES_ENCRYPT) értéke. Az új jelszó a
 * password_enc oszlopba a webes sha1 + 8 karakteres só formában kerül
 * (password_enc_from_password), nem HEX(AES_ENCRYPT).
 */

require_once __DIR__ . '/password_enc.php';

/** Üres vagy használhatatlan cím. A legacy ugyanazt a mondatot írta ki. */
function password_reset_email_error(string $email): ?string
{
    if ($email === '' || strlen($email) > 100) {
        return 'Nincs ilyen élő e-mail cím az adatbázisban! Ellenőrizd, hogy jó emailcímet írtál-e be.';
    }
    if (preg_match('/[\x00-\x20]/', $email) === 1 || substr_count($email, '@') !== 1) {
        return 'Nincs ilyen élő e-mail cím az adatbázisban! Ellenőrizd, hogy jó emailcímet írtál-e be.';
    }
    $at = strpos($email, '@');
    if ($at === false || $at < 1 || $at >= strlen($email) - 1) {
        return 'Nincs ilyen élő e-mail cím az adatbázisban! Ellenőrizd, hogy jó emailcímet írtál-e be.';
    }
    return null;
}

/** A két ismert adattábla. Más név nem kerül a JOIN-ba. */
function password_reset_sql(string $dataTable): ?string
{
    if ($dataTable !== 'members_datas' && $dataTable !== 'members_datas_hibernated') {
        return null;
    }
    return 'SELECT m.id, m.name, m.email, HEX(AES_ENCRYPT(m.email, ?)) AS token'
        . ' FROM members m INNER JOIN ' . $dataTable . ' mb ON m.id = mb.id'
        . " WHERE m.email = ? AND m.status <> 'deleted' LIMIT 1";
}

function password_reset_token_ok(string $token): bool
{
    return preg_match('/^[0-9A-F]{32,256}$/', $token) === 1;
}

/** A két jelszó és a legacy minta. null = mehet. */
function password_reset_password_error(string $password, string $confirm): ?string
{
    if ($password !== $confirm) {
        return 'Nem egyezik a két jelszó.';
    }
    if (preg_match('/^[0-9A-Za-z!@#$%]{4,20}$/', $password) !== 1) {
        return 'Hibás jelszó. Legalább 4, legfeljebb 20 karakteres legyen, és ékezet nélküli betűket, számokat és !@#$% karaktereket használhatsz.';
    }
    return null;
}

/** A token a tárolt email HEX(AES_ENCRYPT) értéke. A státusz szűkebb, mint a levélküldés. */
function password_reset_member_sql(): string
{
    return 'SELECT m.id, m.status FROM members m'
        . ' WHERE HEX(AES_ENCRYPT(m.email, ?)) = ?'
        . " AND m.status IN ('active', 'hibernated', 'registered') LIMIT 1";
}

/** Hibernált a hibernált táblába ír. Az active és a registered a members_datas-ba. */
function password_reset_update_sql(string $status): ?string
{
    if ($status === 'hibernated') {
        $table = 'members_datas_hibernated';
    } elseif ($status === 'active' || $status === 'registered') {
        $table = 'members_datas';
    } else {
        return null;
    }
    return 'UPDATE ' . $table . ' SET password_enc = ? WHERE id = ?';
}

/**
 * A levél szövege. A link a weboldal /elfelejtett_jelszo/{token} oldala.
 * A token a tárolt email titkosított hexje, nem a jelszó. A mondat után
 * a gomb viszi a linket. A kék az app brand-blue színe (oklch 0.56 0.16 250).
 *
 * @return array{subject: string, body: string}
 */
function password_reset_mail(string $name, string $token, string $siteUrl): array
{
    $name = trim(str_replace(array("\r", "\n"), ' ', $name));
    $site = rtrim($siteUrl, '/');
    $url = $site . '/elfelejtett_jelszo/' . $token;
    $nameHtml = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $urlHtml = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $siteHtml = htmlspecialchars($site, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $titleHtml = htmlspecialchars(HEAD_TITLE, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return array(
        'subject' => HEAD_TITLE . ' - Elfelejtett jelszó',
        'body' => 'Kedves ' . $nameHtml . '!<br><br>'
            . 'Itt tudod megváltoztatni a régi jelszavadat.<br><br>'
            . password_reset_button($urlHtml)
            . '<br><br>Üdvözlettel:<br>' . $titleHtml . ' - <a href="' . $siteHtml . '" target="_blank">' . $siteHtml . '</a>',
    );
}

/**
 * Levélgomb. Táblázat és VML, mert az Outlook a sima gombot nem rajzolja ki.
 * A href már HTML-ékezetes.
 */
function password_reset_button(string $urlHtml): string
{
    $label = 'Kattints ide';
    $blue = '#0077CD';
    return '<table role="presentation" border="0" cellpadding="0" cellspacing="0" align="center"'
        . ' style="border-collapse:separate;margin:0 auto;">'
        . '<tr><td align="center" bgcolor="' . $blue . '" style="border-radius:12px;background-color:' . $blue . ';mso-padding-alt:16px 40px;">'
        . '<!--[if mso]>'
        . '<v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word"'
        . ' href="' . $urlHtml . '" style="height:52px;v-text-anchor:middle;width:220px;" arcsize="23%"'
        . ' strokecolor="' . $blue . '" fillcolor="' . $blue . '">'
        . '<w:anchorlock/>'
        . '<center style="color:#ffffff;font-family:Arial,Helvetica,sans-serif;font-size:18px;font-weight:bold;">'
        . $label . '</center></v:roundrect>'
        . '<![endif]-->'
        . '<a href="' . $urlHtml . '" target="_blank"'
        . ' style="display:inline-block;padding:16px 40px;font-family:Arial,Helvetica,sans-serif;font-size:18px;'
        . 'font-weight:bold;line-height:20px;color:#ffffff;text-decoration:none;border-radius:12px;'
        . 'background-color:' . $blue . ';mso-hide:all;">' . $label . '</a>'
        . '</td></tr></table>';
}
