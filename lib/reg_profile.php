<?php
/**
 * Regisztrációs profil tiszta függvényei (nincs DB, nincs session).
 * A mezőértékek a legacy reg_handler.php szabályai.
 */

function reg_new_password(): string
{
    $password = '';
    for ($i = 0; $i < 4; $i++) {
        $password .= (string) random_int(0, 9);
    }
    return $password;
}

function reg_zodiac(int $month, int $day): string
{
    // A members_datas.zodiac enum sorrendje: 1 bak … 12 nyilas.
    // A tárolt érték a felirat, a &#337; / &#369; entitás a séma szerint literál.
    $index = match ($month) {
        1 => $day < 21 ? 1 : 2,
        2 => $day < 19 ? 2 : 3,
        3 => $day < 21 ? 3 : 4,
        4 => $day < 20 ? 4 : 5,
        5 => $day < 21 ? 5 : 6,
        6 => $day < 22 ? 6 : 7,
        7 => $day < 23 ? 7 : 8,
        8 => $day < 23 ? 8 : 9,
        9 => $day < 23 ? 9 : 10,
        10 => $day < 23 ? 10 : 11,
        11 => $day < 22 ? 11 : 12,
        12 => $day < 22 ? 12 : 1,
        default => 1,
    };
    $signs = array(
        1 => 'bak',
        2 => 'vízönt&#337;',
        3 => 'halak',
        4 => 'kos',
        5 => 'bika',
        6 => 'ikrek',
        7 => 'rák',
        8 => 'oroszlán',
        9 => 'sz&#369;z',
        10 => 'mérleg',
        11 => 'skorpió',
        12 => 'nyilas',
    );
    return $signs[$index];
}

/** Érvényes dátum életkora ma, különben null. */
function reg_age_years(string $year, string $month, string $day): ?int
{
    if (!ctype_digit($year) || !ctype_digit($month) || !ctype_digit($day)) {
        return null;
    }
    $y = (int) $year;
    $m = (int) $month;
    $d = (int) $day;
    if (!checkdate($m, $d, $y)) {
        return null;
    }
    $born = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $m, $d));
    return $born->diff(new DateTimeImmutable('today'))->y;
}

/**
 * Prefix + postfix, szóköz nélkül. Üres prefix helyett 3620.
 * Csak a pontosan 11 számjegyű eredmény marad meg.
 */
function reg_mobile_number(string $prefix, string $postfix): string
{
    if ($prefix === '') {
        $prefix = '3620';
    }
    if ($postfix === '' || $prefix === '') {
        return '';
    }
    $number = str_replace(' ', '', $prefix) . $postfix;
    if (!ctype_digit($number) || strlen($number) !== 11) {
        return '';
    }
    return $number;
}

/**
 * @return array{gender: string, sexuality: string, sexuality_male: string, sexuality_female: string}
 */
function reg_sexuality(string $gender, string $searched): array
{
    if ($gender === 'male' && $searched === 'female') {
        return array(
            'gender' => 'férfi',
            'sexuality' => 'heteroszexuális',
            'sexuality_male' => '',
            'sexuality_female' => 'heteroszexuális,biszexuális',
        );
    }
    if ($gender === 'male' && $searched === 'male') {
        return array(
            'gender' => 'férfi',
            'sexuality' => 'homoszexuális',
            'sexuality_male' => 'homoszexuális,biszexuális',
            'sexuality_female' => '',
        );
    }
    if ($gender === 'female' && $searched === 'male') {
        return array(
            'gender' => 'nő',
            'sexuality' => 'heteroszexuális',
            'sexuality_male' => 'heteroszexuális,biszexuális',
            'sexuality_female' => '',
        );
    }
    return array(
        'gender' => 'nő',
        'sexuality' => 'homoszexuális',
        'sexuality_male' => '',
        'sexuality_female' => 'homoszexuális,biszexuális',
    );
}

function reg_integer_to_roman(int $integer): string
{
    $integer = abs($integer);
    $result = '';
    $lookup = array(
        'M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400,
        'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40,
        'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1,
    );
    foreach ($lookup as $roman => $value) {
        $matches = intdiv($integer, $value);
        $result .= str_repeat($roman, $matches);
        $integer %= $value;
    }
    return $result;
}

/**
 * @return array{city: string, district: string}
 */
function reg_residence(string $continent, string $county, string $city): array
{
    $continentNum = (int) $continent;
    $countyNum = (int) $county;
    if ($continentNum === 5000 && $countyNum === 255) {
        $city = '5000';
    }
    if ($continentNum >= 5000 && $continentNum < 6000) {
        $city = (string) $continentNum;
    }
    if ($city === '') {
        $city = '501';
    }
    $district = '';
    $cityNum = (int) $city;
    if ($cityNum < 0) {
        $abs = abs($cityNum);
        // residence_district csak I–XXIII, azon kívül üres (az üres szerepel az enumban).
        $district = ($abs >= 1 && $abs <= 23) ? reg_integer_to_roman($abs) : '';
        $cityNum = 501;
    }
    if ($cityNum > 65535) {
        $cityNum = 65535;
    }
    return array('city' => (string) $cityNum, 'district' => $district);
}

/** tinyint unsigned: nem szám → 0, 255 fölött 255. */
function reg_body_measure(string $value): int
{
    if ($value === '' || !ctype_digit($value)) {
        return 0;
    }
    $number = (int) $value;
    return $number > 255 ? 255 : $number;
}

/**
 * Ha az érték nincs a members_datas enum listájában, a default
 * „- nincs kitöltve -” kerül be. Az üres string ezekben az enumokban érvénytelen.
 *
 * @param list<string> $allowed
 */
function reg_filled_choice(string $value, array $allowed): string
{
    if (in_array($value, $allowed, true)) {
        return $value;
    }
    return '- nincs kitöltve -';
}

function reg_oe_entity(string $text): string
{
    return str_replace(array('ő', 'õ'), '&#337;', $text);
}

function reg_marital_status(string $status): string
{
    $plain = str_replace(array('ő', 'õ'), 'ő', $status);
    $map = array(
        'hajadon' => 'egyedülálló',
        'nőtlen' => 'egyedülálló',
        'hajadon / nőtlen' => 'egyedülálló',
        'külön él házastársától' => 'különélő',
    );
    if (isset($map[$plain])) {
        $status = $map[$plain];
    }
    return reg_filled_choice(reg_oe_entity($status), array(
        '- nincs kitöltve -',
        'egyedülálló',
        'elvált',
        'válófélben',
        'különél&#337;',
        'özvegy',
    ));
}

function reg_smoking(string $smoking): string
{
    return reg_filled_choice($smoking, array(
        '- nincs kitöltve -',
        'nem',
        'igen',
        'alkalmanként',
    ));
}

function reg_children(string $children): string
{
    return reg_filled_choice($children, array(
        '- nincs kitöltve -',
        'nincsenek',
        'velem élnek',
        'részben velem élnek',
        'nem velem élnek',
    ));
}

function reg_children_want(string $value): string
{
    return reg_filled_choice($value, array(
        '- nincs kitöltve -',
        'nem',
        'igen',
        'nem tudom',
    ));
}

function reg_build(string $build): string
{
    return reg_filled_choice(reg_oe_entity($build), array(
        '- nincs kitöltve -',
        'telt',
        'mackós',
        'átlagos',
        'sportos',
    ));
}

function reg_hair_color(string $color): string
{
    return reg_filled_choice(reg_oe_entity($color), array(
        '- nincs kitöltve -',
        'fekete',
        'barna',
        'világosbarna',
        'sz&#337;ke',
        'vörös',
        'egyéb',
    ));
}

function reg_school(string $school): string
{
    return reg_filled_choice(reg_oe_entity($school), array(
        '- nincs kitöltve -',
        'f&#337;iskola',
        'egyetem',
        'középiskola',
        'egyéb',
    ));
}

function reg_job(string $job): string
{
    return reg_filled_choice(reg_oe_entity($job), array(
        '- nincs kitöltve -',
        'pénzügy',
        'adminisztráció',
        'IT',
        'kétkezi',
        'pedagógia',
        'média',
        'menedzsment',
        'egészségügy',
        'jog',
        'gyártás',
        'állami szféra',
        'marketing',
        'tudomány',
        'közlekedés',
        'vendéglátás',
        'vállalkozó',
        'egyéb',
    ));
}

function reg_job_type(string $jobType): string
{
    return reg_filled_choice(reg_oe_entity($jobType), array(
        '- nincs kitöltve -',
        'teljes munkaid&#337;ben',
        'részmunkaid&#337;ben',
        'home office',
        'visszavonult',
        'munkanélküli',
        'vállalkozó',
    ));
}

function reg_humor(string $humor): string
{
    $allowed = array('sziporkázó', 'szarkasztikus', 'bolondos', 'átlagos');
    $parts = array();
    foreach (preg_split('/\s*,\s*/', $humor) ?: array() as $part) {
        $part = trim((string) $part);
        if (in_array($part, $allowed, true)) {
            $parts[] = $part;
        }
    }
    return implode(',', $parts);
}

/** Az emoji és a „ ” hexa entitása. A böngésző a 8 jegyű formát idézőjelként rajzolja. */
function reg_emoji_to_entity(string $emoji): string
{
    $out = '';
    foreach (utf8_chars($emoji) as $char) {
        $cp = utf8_cp($char);
        if ($cp >= 0x1F3FB && $cp <= 0x1F3FF) {
            continue;
        }
        if ($cp === 0x200D || $cp === 0xFE0F || $cp === 0xFE0E) {
            continue;
        }
        if ($cp >= 0x10000 && $cp < 0x20000) {
            $out .= ' &#x' . strtoupper(dechex($cp));
            continue;
        }
        $out .= '&#x' . strtoupper(str_pad(dechex($cp), 8, '0', STR_PAD_LEFT));
    }
    return $out;
}

/** Bemutatkozás UTF-8-ban, a legacy szűréssel. A hosszvágás ISO bájton a hívó dolga. */
function reg_about_me(string $about): string
{
    $about = latin2_emoji_runs($about, 'reg_emoji_to_entity');
    $about = str_replace(array("\\\\r", "\\\\n"), array("\r", "\n"), $about);
    if (stripos($about, 'Gondoltam megíratom másokkal, ami nem azt jelenti,') !== false) {
        return '';
    }
    return $about;
}

/** ISO-8859-2 bájtokon: ismétlődés összevonása és a legacy 1100-as vágás. */
function reg_about_me_limit(string $iso): string
{
    $collapsed = preg_replace('{( ?.)\1{4,}}', '$1$1$1', $iso);
    if (is_string($collapsed)) {
        $iso = $collapsed;
    }
    if (strlen($iso) > 1000) {
        $iso = substr($iso, 0, 1100);
    }
    return $iso;
}

function reg_strip_accents(string $text): string
{
    return strtr($text, array(
        'á' => 'a', 'Á' => 'A', 'é' => 'e', 'É' => 'E', 'í' => 'i', 'Í' => 'I',
        'ó' => 'o', 'Ó' => 'O', 'ö' => 'o', 'Ö' => 'O', 'ő' => 'o', 'Ő' => 'O',
        'ú' => 'u', 'Ú' => 'U', 'ü' => 'u', 'Ü' => 'U', 'ű' => 'u', 'Ű' => 'U',
    ));
}

/**
 * @return array{subject: string, body: string}
 */
function reg_welcome_mail(
    int $bodyVariant,
    int $subjectVariant,
    string $name,
    string $email,
    string $password,
    string $title,
    string $siteUrl,
    string $helpEmail
): array {
    $name = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $email = htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $password = htmlspecialchars($password, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $titleHtml = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $site = htmlspecialchars($siteUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $help = htmlspecialchars($helpEmail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $sign = '<br><br>Üdvözlettel:<br>' . $titleHtml . ' - <a href="' . $site . '" target="_blank">' . $site . '</a>';
    $row = 'font-size:16pt;font-weight:bold;line-height:140%';
    $credentials = '<span style="' . $row . '">E-mail: ' . $email . '</span><br>'
        . '<span style="' . $row . '">Jelszó: ' . $password . '</span><br>'
        . '(a Profilszerkesztésben megváltoztathatod)<br><br>';

    if ($bodyVariant === 1) {
        $body = 'Kedves ' . $name . '!<br><br>Örömmel fogadtuk jelentkezésed!<br><br>'
            . 'A belépéshez, és egyúttal a regisztrációd aktivizálásához szükséges adatok a következők:<br><br>'
            . $credentials
            . 'Lépj be az applikációba és használd ezeket az adatokat a belépéshez!<br><br>'
            . 'Ha később bármiben elakadnál, ezen az e-mail címen (' . $help . ') kaphatsz segítséget.'
            . $sign;
    } else {
        $body = 'Kedves ' . $name . '!<br><br>Az első lépést megtetted egy sikeres és boldog párkapcsolat felé! '
            . 'A következő pedig hogy aktiváld profilod az alábbi adatokkal:<br><br>'
            . $credentials
            . 'Mi azért vagyunk hogy sikeres párkapcsolatra lelj, így ha bármi problémád lenne, ne szégyellősködj, '
            . 'keresd bátran ügyfélszolgálatunkat az ' . $help . ' email címen!<br><br>'
            . 'Jó böngészést és sikeres pártalálást kívánunk!<br>' . $titleHtml
            . ' - <a href="' . $site . '" target="_blank">' . $site . '</a>';
    }

    $subjects = array(
        1 => $title . ' - Üdvözlünk tagjaink között!',
        2 => 'Üdvözlünk tagjaink között!',
        3 => $title . ' - Regisztrációd aktiválásra készen áll',
        4 => 'Regisztrációd aktiválásra készen áll',
        5 => $title . ' - itt küldjük a belépéshez szükséges jelszavad',
        6 => 'Itt küldjük a belépéshez szükséges jelszavad',
        7 => $title . ' - Már csak egy kattintás és készen is vagyunk',
        8 => 'Már csak egy kattintás és készen is vagyunk',
        9 => $title . ' - Fontos információk a regisztrációd aktiválásához',
        10 => 'Fontos információk a regisztrációd aktiválásához',
        11 => $title . ' - Regisztrációdat elfogadtuk - Aktiválj!',
        12 => 'Regisztrációdat elfogadtuk - Aktiválj!',
    );
    $subject = $subjects[$subjectVariant] ?? $subjects[1];
    return array(
        'subject' => $subject,
        'body' => '<div style="font-size:13pt;line-height:150%">' . $body . '</div>',
    );
}
