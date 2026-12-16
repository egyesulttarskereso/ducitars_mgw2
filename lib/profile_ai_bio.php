<?php
/**
 * Profilszerkesztő AI-segítő: a kliens tényeiből prompt, keret-SQL.
 * Nincs adatbázis és nincs Gemini-hívás. A VIP és a keret a végponté.
 */

require_once __DIR__ . '/reg_ai_bio.php';

const PROFILE_AI_BIO_LIMIT = 3;
const PROFILE_AI_EMPTY = '- nincs kitöltve -';

/**
 * @return array<string, string>
 */
function profile_ai_myself_labels(): array
{
    return array(
        'name' => 'Keresztnév',
        'gender' => 'Nem',
        'age' => 'Kor',
        'sexuality' => 'Szexualitás',
        'children' => 'Gyermekek',
        'children_want' => 'Szeretne gyermeket',
        'place' => 'Lakóhely',
        'marital' => 'Családi állapot',
        'height' => 'Magasság',
        'build' => 'Testalkat',
        'hair_color' => 'Hajszín',
        'eye_color' => 'Szemszín',
        'school' => 'Iskola',
        'job' => 'Munka',
        'job_type' => 'Munkavégzés',
        'humor' => 'Humor',
        'smoking' => 'Dohányzás',
        'drinking' => 'Alkohol',
        'languages' => 'Nyelvek',
        'interests' => 'Hobbik',
        'fav_book' => 'Kedvenc könyv',
        'fav_food' => 'Kedvenc étel',
        'fav_drink' => 'Kedvenc ital',
        'fav_film' => 'Kedvenc film',
        'fav_music' => 'Kedvenc zene',
        'fav_hobby' => 'Kedvenc hobbi',
        'fav_actor' => 'Kedvenc színész',
        'fav_picture' => 'Kedvenc kép',
        'fav_place' => 'Kedvenc hely',
        'fav_season' => 'Kedvenc évszak',
    );
}

/**
 * @return array<string, string>
 */
function profile_ai_ideal_labels(): array
{
    return array(
        'seen_by' => 'Kik láthatnak engem a keresőben',
        'look_for' => 'Kiket keresek',
        'sought_age' => 'Keresett életkor',
        'seen_age' => 'Akik engem láthatnak, azok életkora',
        'radius' => 'Lakóhelye legyen',
        'height' => 'Magasság',
        'build' => 'Testalkat',
        'children' => 'Gyermekek',
        'children_want' => 'Szeretne gyermeket',
        'zodiac' => 'Csillagjegy',
        'hair_color' => 'Hajszín',
        'eye_color' => 'Szemszín',
        'marital' => 'Családi állapot',
        'school' => 'Végzettség',
        'job' => 'Munka',
        'job_type' => 'Munkavégzés',
        'humor' => 'Humor',
        'smoking' => 'Dohányzás',
        'drinking' => 'Alkohol',
        'horoscope' => 'Horoszkóp',
    );
}

/**
 * @return array<string, string>
 */
function profile_ai_myself_keys(): array
{
    return array(
        'keresztnev' => 'name',
        'name' => 'name',
        'nem' => 'gender',
        'gender' => 'gender',
        'kor' => 'age',
        'eletkor' => 'age',
        'age' => 'age',
        'szexualitas' => 'sexuality',
        'sexuality' => 'sexuality',
        'szexualis_beallitottsag' => 'sexuality',
        'gyermekek' => 'children',
        'gyermeket_szeretne' => 'children_want',
        'children_want' => 'children_want',
        'gyerekek' => 'children',
        'children' => 'children',
        'lakohely' => 'place',
        'lakhely' => 'place',
        'residence' => 'place',
        'place' => 'place',
        'csaladi_allapot' => 'marital',
        'marital_status' => 'marital',
        'magassag' => 'height',
        'height' => 'height',
        'testalkat' => 'build',
        'alkat' => 'build',
        'build' => 'build',
        'hajszin' => 'hair_color',
        'hair_color' => 'hair_color',
        'szemszin' => 'eye_color',
        'eye_color' => 'eye_color',
        'iskola' => 'school',
        'school' => 'school',
        'vegzettseg' => 'school',
        'munka' => 'job',
        'job' => 'job',
        'foglalkozas' => 'job',
        'munkavegzes' => 'job_type',
        'job_type' => 'job_type',
        'humor' => 'humor',
        'dohanyzas' => 'smoking',
        'smoking' => 'smoking',
        'alkohol' => 'drinking',
        'drinking' => 'drinking',
        'nyelvek' => 'languages',
        'nyelv' => 'languages',
        'languages' => 'languages',
        'language' => 'languages',
        'hobbik' => 'interests',
        'hobbi' => 'interests',
        'interests' => 'interests',
        'kedvencek' => 'favourites',
        'favourites' => 'favourites',
        'favorites' => 'favourites',
    );
}

/**
 * @return array<string, string>
 */
function profile_ai_favourite_keys(): array
{
    return array(
        'konyv' => 'fav_book',
        'book' => 'fav_book',
        'kedvenc_konyv' => 'fav_book',
        'favourite_book' => 'fav_book',
        'favorite_book' => 'fav_book',
        'etel' => 'fav_food',
        'food' => 'fav_food',
        'kedvenc_etel' => 'fav_food',
        'favourite_food' => 'fav_food',
        'favorite_food' => 'fav_food',
        'ital' => 'fav_drink',
        'drink' => 'fav_drink',
        'kedvenc_ital' => 'fav_drink',
        'favourite_drink' => 'fav_drink',
        'favorite_drink' => 'fav_drink',
        'film' => 'fav_film',
        'kedvenc_film' => 'fav_film',
        'favourite_film' => 'fav_film',
        'favorite_film' => 'fav_film',
        'zene' => 'fav_music',
        'music' => 'fav_music',
        'kedvenc_zene' => 'fav_music',
        'favourite_music' => 'fav_music',
        'favorite_music' => 'fav_music',
        'hobbi' => 'fav_hobby',
        'hobby' => 'fav_hobby',
        'kedvenc_hobbi' => 'fav_hobby',
        'favourite_hobby' => 'fav_hobby',
        'favorite_hobby' => 'fav_hobby',
        'szinesz' => 'fav_actor',
        'actor' => 'fav_actor',
        'kedvenc_szinesz' => 'fav_actor',
        'favourite_actor' => 'fav_actor',
        'favorite_actor' => 'fav_actor',
        'kep' => 'fav_picture',
        'picture' => 'fav_picture',
        'kedvenc_kep' => 'fav_picture',
        'favourite_picture' => 'fav_picture',
        'favorite_picture' => 'fav_picture',
        'hely' => 'fav_place',
        'place' => 'fav_place',
        'kedvenc_hely' => 'fav_place',
        'favourite_place' => 'fav_place',
        'favorite_place' => 'fav_place',
        'evszak' => 'fav_season',
        'season' => 'fav_season',
        'kedvenc_evszak' => 'fav_season',
        'favourite_season' => 'fav_season',
        'favorite_season' => 'fav_season',
    );
}

/**
 * @return array<string, string>
 */
function profile_ai_ideal_keys(): array
{
    return array(
        'kik_lathatnak_engem_a_keresoben' => 'seen_by',
        'kik_lathatnak_engem' => 'seen_by',
        'kik_lathatnak' => 'seen_by',
        'kik_lassanak_engem' => 'seen_by',
        'seen_by' => 'seen_by',
        'kiket_keresek' => 'look_for',
        'look_for' => 'look_for',
        'keresett_eletkor' => 'sought_age',
        'sought_age' => 'sought_age',
        'age' => 'sought_age',
        'eletkor' => 'sought_age',
        'akik_engem_lathatnak_azok_eletkora' => 'seen_age',
        'seen_age' => 'seen_age',
        'lakohelye_legyen' => 'radius',
        'radius' => 'radius',
        'magassag' => 'height',
        'height' => 'height',
        'testalkat' => 'build',
        'build' => 'build',
        'gyermekek' => 'children',
        'gyerekek' => 'children',
        'children' => 'children',
        'gyermeket_szeretne' => 'children_want',
        'children_want' => 'children_want',
        'csillagjegy' => 'zodiac',
        'zodiac' => 'zodiac',
        'hajszin' => 'hair_color',
        'hair_color' => 'hair_color',
        'szemszin' => 'eye_color',
        'eye_color' => 'eye_color',
        'csaladi_allapot' => 'marital',
        'marital_status' => 'marital',
        'vegzettseg' => 'school',
        'school' => 'school',
        'munka' => 'job',
        'job' => 'job',
        'munkavegzes' => 'job_type',
        'job_type' => 'job_type',
        'humor' => 'humor',
        'dohanyzas' => 'smoking',
        'smoking' => 'smoking',
        'alkohol' => 'drinking',
        'drinking' => 'drinking',
        'horoszkop' => 'horoscope',
        'horoscope' => 'horoscope',
    );
}

function profile_ai_fold(string $key): string
{
    $key = trim($key);
    if (function_exists('mb_strtolower')) {
        $key = mb_strtolower($key, 'UTF-8');
    } else {
        $key = strtolower($key);
    }
    $key = strtr($key, array(
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ö' => 'o', 'ő' => 'o',
        'ú' => 'u', 'ü' => 'u', 'ű' => 'u', 'õ' => 'o', 'û' => 'u',
    ));
    $key = preg_replace('/[^a-z0-9]+/', '_', $key);
    if (!is_string($key)) {
        return '';
    }
    return trim($key, '_');
}

function profile_ai_blocked(string $fold): bool
{
    return in_array($fold, array(
        'email', 'e_mail', 'mail', 'email_cim', 'email_cime',
        'telefon', 'telefonszam', 'phone', 'mobile', 'mobile_num',
        'mobile_prefix', 'mobile_postfix', 'mobil', 'mobilszam',
        'link', 'url', 'website', 'web', 'facebook', 'instagram', 'skype', 'messenger',
        'about_me', 'about', 's_about', 'bemutatkozas', 'bemutatkozo',
        'leiras', 'description', 'bio', 'szoveg', 'intro',
    ), true);
}

function profile_ai_is_list(array $value): bool
{
    if ($value === array()) {
        return false;
    }
    $index = 0;
    foreach ($value as $key => $unused) {
        if ($key !== $index) {
            return false;
        }
        $index++;
    }
    return true;
}

function profile_ai_contact(string $text): bool
{
    if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text) === 1) {
        return true;
    }
    if (preg_match('#https?://|www\.#i', $text) === 1) {
        return true;
    }
    if (preg_match('/\d{7,}/', $text) === 1) {
        return true;
    }
    $digits = preg_replace('/\D+/', '', $text);
    return is_string($digits) && strlen($digits) >= 9;
}

function profile_ai_blank(string $value): bool
{
    if ($value === '' || $value === '-' || $value === PROFILE_AI_EMPTY) {
        return true;
    }
    return profile_ai_fold($value) === 'nincs_kitoltve';
}

/**
 * A mindegy: a szó, üres lista, magasság 0, kor 18–99.
 */
function profile_ai_whatever(string $id, string $value): bool
{
    if (profile_ai_fold($value) === 'mindegy') {
        return true;
    }
    $compact = str_replace(array('–', '—', ' '), array('-', '-', ''), $value);
    $compact = str_replace('_', '-', profile_ai_fold($compact));
    if ($id === 'height' && preg_match('/^0+(?:-0+)?(?:cm)?$/', $compact) === 1) {
        return true;
    }
    if ($id === 'radius' && ($compact === '0' || $compact === 'barhol')) {
        return true;
    }
    if (($id === 'sought_age' || $id === 'seen_age') && preg_match('/^18-99(?:ev|eves)?$/', $compact) === 1) {
        return true;
    }
    return false;
}

function profile_ai_measure(string $id, string $value): string
{
    if (preg_match('/^[0-9]{1,3}$/', $value) !== 1) {
        return $value;
    }
    if ($id === 'age') {
        return $value . ' éves';
    }
    if ($id === 'height') {
        return $value . ' cm';
    }
    return $value;
}

function profile_ai_gender(string $value): string
{
    $fold = profile_ai_fold($value);
    if ($fold === 'male' || $fold === 'ferfi') {
        return 'férfi';
    }
    if ($fold === 'female' || $fold === 'no') {
        return 'nő';
    }
    return $value;
}

function profile_ai_one_text(string $id, string $value, bool $ideal): ?string
{
    $value = trim(preg_replace('/\s+/u', ' ', $value) ?? trim($value));
    if (profile_ai_blank($value) || profile_ai_contact($value)) {
        return null;
    }
    if ($ideal && profile_ai_whatever($id, $value)) {
        return 'mindegy';
    }
    if (!$ideal && profile_ai_fold($value) === 'mindegy') {
        return null;
    }
    if (reg_ai_strlen($value) > 400) {
        return null;
    }
    if ($id === 'gender') {
        $value = profile_ai_gender($value);
    }
    return profile_ai_measure($id, $value);
}

/**
 * @param list<string> $items
 */
function profile_ai_list_text(string $id, array $items, bool $ideal): ?string
{
    $kept = array();
    foreach ($items as $item) {
        $text = profile_ai_one_text($id, $item, false);
        if ($text === null || profile_ai_fold($text) === 'mindegy') {
            continue;
        }
        $kept[] = $text;
        if (count($kept) >= 30) {
            break;
        }
    }
    if ($kept === array()) {
        return $ideal ? 'mindegy' : null;
    }
    return implode(', ', $kept);
}

/**
 * @param array<string, string> $out
 */
function profile_ai_put_value(array &$out, string $id, mixed $value, bool $ideal): void
{
    if (is_int($value) || is_float($value)) {
        if (is_float($value) && floor($value) !== $value) {
            return;
        }
        $value = (string) (int) $value;
    }
    if (is_string($value)) {
        $text = profile_ai_one_text($id, $value, $ideal);
        if ($text !== null) {
            $out[$id] = $text;
        }
        return;
    }
    if (!is_array($value) || !profile_ai_is_list($value)) {
        return;
    }
    $items = array();
    foreach ($value as $item) {
        if (is_string($item)) {
            $items[] = $item;
        } elseif (is_int($item)) {
            $items[] = (string) $item;
        }
    }
    $text = profile_ai_list_text($id, $items, $ideal);
    if ($text !== null) {
        $out[$id] = $text;
    }
}

/**
 * @param array<string, mixed> $input
 * @param array<string, string> $out
 */
function profile_ai_put_favourites(array &$out, array $input): void
{
    $keys = profile_ai_favourite_keys();
    foreach ($input as $key => $value) {
        if (!is_string($key)) {
            continue;
        }
        $fold = profile_ai_fold($key);
        if ($fold === '' || profile_ai_blocked($fold) || !isset($keys[$fold])) {
            continue;
        }
        profile_ai_put_value($out, $keys[$fold], $value, false);
    }
}

/**
 * @param array<string, mixed> $input
 * @return array<string, string>
 */
function profile_ai_facts(string $kind, array $input): array
{
    $ideal = $kind === 'ideal';
    $aliases = $ideal ? profile_ai_ideal_keys() : profile_ai_myself_keys();
    $picked = array();
    foreach ($input as $key => $value) {
        if (!is_string($key)) {
            continue;
        }
        $fold = profile_ai_fold($key);
        if ($fold === '' || profile_ai_blocked($fold)) {
            continue;
        }
        if (!$ideal && isset(profile_ai_favourite_keys()[$fold]) && !isset($aliases[$fold])) {
            profile_ai_put_value($picked, profile_ai_favourite_keys()[$fold], $value, false);
            continue;
        }
        if (!isset($aliases[$fold])) {
            continue;
        }
        $id = $aliases[$fold];
        if ($id === 'favourites' && is_array($value) && !profile_ai_is_list($value)) {
            profile_ai_put_favourites($picked, $value);
            continue;
        }
        profile_ai_put_value($picked, $id, $value, $ideal);
    }

    $labels = $ideal ? profile_ai_ideal_labels() : profile_ai_myself_labels();
    $facts = array();
    foreach ($labels as $id => $label) {
        if (isset($picked[$id])) {
            $facts[$label] = $picked[$id];
        } elseif ($ideal && $id !== 'radius') {
            $facts[$label] = 'mindegy';
        }
    }
    return $facts;
}

/**
 * @param array<string, mixed> $json
 * @return array{error: string}|array{kind: string, vip: bool, facts: array<string, string>, previous: array<string, string>}
 */
function profile_ai_prepare(array $json): array
{
    if (!array_key_exists('vip', $json) || !is_bool($json['vip'])) {
        return array('error' => 'Hibás kérés');
    }
    if (!isset($json['kind']) || !is_string($json['kind'])) {
        return array('error' => 'Hibás kérés');
    }
    $kind = $json['kind'];
    if ($kind !== 'myself' && $kind !== 'ideal') {
        return array('error' => 'Hibás kérés');
    }
    $factsIn = $json['facts'] ?? array();
    if (is_string($factsIn)) {
        $decoded = json_decode($factsIn, true);
        $factsIn = is_array($decoded) ? $decoded : null;
    }
    if (!is_array($factsIn) || profile_ai_is_list($factsIn)) {
        return array('error' => 'Hibás kérés');
    }
    $facts = profile_ai_facts($kind, $factsIn);
    if ($kind === 'myself' && $facts === array()) {
        return array('error' => 'Nincs elég kitöltött adat');
    }
    $previous = profile_ai_previous($json);
    if (isset($previous['error'])) {
        return $previous;
    }
    return array(
        'kind' => $kind,
        'vip' => $json['vip'],
        'facts' => $facts,
        'previous' => $previous['texts'],
    );
}

/**
 * Az előző, lecserélendő szövegek. Üres kulcs kimarad. Nem tény.
 *
 * @param array<string, mixed> $json
 * @return array{error: string}|array{texts: array<string, string>}
 */
function profile_ai_previous(array $json): array
{
    if (!array_key_exists('previous', $json)) {
        return array('texts' => array());
    }
    $previous = $json['previous'];
    if (!is_array($previous) || profile_ai_is_list($previous)) {
        return array('error' => 'Hibás kérés');
    }
    $texts = array();
    foreach (array('friendly', 'concise', 'humorous') as $key) {
        if (!array_key_exists($key, $previous)) {
            continue;
        }
        if (!is_string($previous[$key])) {
            return array('error' => 'Hibás kérés');
        }
        $text = trim($previous[$key]);
        if ($text !== '') {
            $texts[$key] = $text;
        }
    }
    return array('texts' => $texts);
}

/**
 * @param array<string, string> $facts
 */
function profile_ai_fact_block(array $facts): string
{
    $lines = array();
    foreach ($facts as $label => $value) {
        $lines[] = $label . ': ' . $value;
    }
    return implode("\n", $lines);
}

/**
 * @param array<string, string> $previous
 */
function profile_ai_previous_block(array $previous): string
{
    if ($previous === array()) {
        return '';
    }
    $lines = array(
        '',
        'Ezek a tag előző, nem tetsző szövegei, stílusonként. Az új hármas térjen el tőlük megfogalmazásban és nézőpontban, de ugyanazokat a tényeket használd, ne találj ki új adatot, és a stílusok maradjanak: friendly, concise, humorous. Ne másold át a régi mondatokat.',
    );
    foreach (array('friendly', 'concise', 'humorous') as $key) {
        if (!isset($previous[$key]) || !is_string($previous[$key])) {
            continue;
        }
        $text = trim($previous[$key]);
        if ($text !== '') {
            $lines[] = $key . ': ' . $text;
        }
    }
    return implode("\n", $lines);
}

/**
 * @param array<string, string> $facts
 * @param array<string, string> $previous
 */
function profile_ai_prompt(string $kind, array $facts, array $previous = array()): string
{
    $block = profile_ai_fact_block($facts);
    $tail = profile_ai_previous_block($previous);
    if ($kind === 'ideal') {
        return <<<PROMPT
Írj három magyar szöveget arról, milyen társat keres a tag. Egyes szám első személy, természetes mondatok (például „Olyan társat keresek, aki…”). Komoly kapcsolat, felnőtt korosztály.

A tények között a „mindegy” azt jelenti, hogy abban a tulajdonságban nincs elvárása, bármilyen érték megfelel. Ezt beleszőheted, ha természetes (például a családi állapot vagy a külső nem szempont), de ne sorold fel a lehetséges értékeket, és ne találj ki helyettük konkrét elvárást. Ne álljon a szöveg abból, hogy mindenből mindegy. A megkötött tulajdonságokat fogalmazd emberi mondatba. Emeld ki az összeillést és a kapcsolódást, ne csak a fizikai listát.

Ne írj telefonszámot, email címet, linket vagy közösségi profilt. Ne említsd a kereső láthatóságának technikai beállítását („kik lássanak engem”), kivéve ha a „kiket keresek” megmondja, milyen nemű és beállítottságú társat keres; azt igen, természetes mondatban.

A három szöveg stílusa:
- friendly: barátságos, meleg hang
- concise: tömör, lényegre törő
- humorous: könnyed, finom humor, nem gúnyos

Mindegyik szöveg 100 és 900 karakter között legyen. A válasz kizárólag JSON, a kulcsok: friendly, concise, humorous. A kulcsok értéke csak a szöveg.

Tények:
{$block}
PROMPT
        . $tail;
    }

    return <<<PROMPT
Írj három magyar bemutatkozó szöveget egy társkereső profilra (komoly kapcsolat, felnőtt korosztály). A szövegek egyes szám első személyben legyenek.

Csak az alábbi tényeket használd. Ne találj ki hobbit, munkát, családi állapotot, lakóhelyet, külsőt vagy más adatot. Ami nincs a tények között, arról ne írj, és ne utalj arra, hogy hiányzik. Ne írj telefonszámot, email címet, linket vagy közösségi profilt.

A három szöveg stílusa:
- friendly: barátságos, meleg hang
- concise: tömör, lényegre törő
- humorous: könnyed, finom humor, nem gúnyos

Mindegyik szöveg 100 és 900 karakter között legyen, folyó szöveg, ne nyers adatlista. A válasz kizárólag JSON, a kulcsok: friendly, concise, humorous. A kulcsok értéke csak a bemutatkozó szöveg.

Tények:
{$block}
PROMPT
        . $tail;
}

/**
 * @param array{friendly: string, concise: string, humorous: string} $parsed
 * @return array<string, mixed>
 */
function profile_ai_response(array $parsed): array
{
    return array(
        'success' => true,
        'friendly' => $parsed['friendly'],
        'concise' => $parsed['concise'],
        'humorous' => $parsed['humorous'],
        'suggestions' => reg_ai_suggestion_payload($parsed),
    );
}

/**
 * Naptári nap Europe/Budapest szerint, 0:00-tól a következő 0:00-ig.
 *
 * @return array{from: string, until: string}
 */
function profile_ai_day_bounds(DateTimeImmutable $now): array
{
    $start = $now->setTime(0, 0, 0);
    $end = $start->modify('+1 day');
    return array(
        'from' => $start->format('Y-m-d H:i:s'),
        'until' => $end->format('Y-m-d H:i:s'),
    );
}

/**
 * A három javaslat, ahogy a napló response oszlopába kerül.
 *
 * @param array{friendly: string, concise: string, humorous: string} $parsed
 */
function profile_ai_stored_response(array $parsed): string
{
    $json = json_encode(array(
        'friendly' => $parsed['friendly'],
        'concise' => $parsed['concise'],
        'humorous' => $parsed['humorous'],
    ), JSON_UNESCAPED_UNICODE);
    return is_string($json) ? $json : '';
}

function profile_ai_schema_errno(int $errno): bool
{
    return $errno === 1146 || $errno === 1054;
}

/**
 * @param list<string> $columns
 */
function profile_ai_columns_ok(array $columns): bool
{
    foreach (array('id', 'user_id', 'kind', 'created_at', 'prompt', 'response') as $name) {
        if (!in_array($name, $columns, true)) {
            return false;
        }
    }
    return true;
}

function profile_ai_create_sql(string $logsDb): string
{
    return 'CREATE TABLE IF NOT EXISTS `' . $logsDb . '`.`profile_ai_bio` ('
        . ' `id` int(10) unsigned NOT NULL AUTO_INCREMENT,'
        . ' `user_id` mediumint(8) unsigned NOT NULL,'
        . ' `kind` enum(\'myself\',\'ideal\') NOT NULL,'
        . ' `created_at` datetime NOT NULL,'
        . ' `prompt` text NOT NULL,'
        . ' `response` text NOT NULL,'
        . ' PRIMARY KEY (`id`),'
        . ' KEY `user_kind_day` (`user_id`, `kind`, `created_at`)'
        . ' ) ENGINE=MyISAM DEFAULT CHARSET=latin1';
}

function profile_ai_drop_sql(string $logsDb): string
{
    return 'DROP TABLE IF EXISTS `' . $logsDb . '`.`profile_ai_bio`';
}

function profile_ai_quota_read_sql(string $logsDb): string
{
    return 'SELECT COUNT(id) AS used FROM `' . $logsDb . '`.`profile_ai_bio`'
        . ' WHERE user_id = ? AND kind = ? AND created_at >= ? AND created_at < ?';
}

function profile_ai_insert_sql(string $logsDb): string
{
    return 'INSERT INTO `' . $logsDb . '`.`profile_ai_bio`'
        . ' (user_id, kind, created_at, prompt, response) VALUES (?, ?, ?, ?, ?)';
}
