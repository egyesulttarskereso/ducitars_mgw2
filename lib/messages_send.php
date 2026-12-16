<?php
/**
 * Üzenetküldés: vagy szöveg, vagy egy fotó. A kapuk, a kép és a spamjelzés
 * itt van. Minden olvasás és írás a masteren megy: a replika elrejtené a
 * friss tiltást és az épp most beszúrt levelet.
 */

require_once __DIR__ . '/shard_tables.php';
require_once __DIR__ . '/messages_thread.php';
require_once __DIR__ . '/messages_search.php';
require_once __DIR__ . '/badge_push.php';

const MAIL_SEND_PHOTO_MIN = 512;
const MAIL_SEND_PHOTO_MAX_W = 1024;
const MAIL_SEND_PHOTO_MAX_H = 768;
const MAIL_SEND_PHOTO_QUALITY = 60;
const MAIL_SEND_SPAM_MIN = 8;
const MAIL_SEND_HISTORY_LIMIT = 300;

function mail_send_error(string $code, int $status): never
{
    json_response(array('success' => false, 'error' => $code), $status);
}

/**
 * @param list<string> $urls
 */
function mail_send_ok(?int $id, ?string $sendTime, int $remaining, array $urls): never
{
    json_response(array(
        'success' => true,
        'id' => $id,
        'send_time' => $sendTime,
        'remaining_mails' => $remaining,
        'attachments' => $urls,
    ), 200);
}

function mail_send_fail(int $memberId, string $step, int $errno): never
{
    app_log('messages_send', $step . ' member=' . $memberId . ' errno=' . $errno);
    mail_send_error('server', 500);
}

function mail_send_now(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest'));
}

function mail_send_is_subscribed(string $subscriptionTime, string $now): bool
{
    if ($subscriptionTime === '' || str_starts_with($subscriptionTime, '0000-00-00')) {
        return false;
    }
    return $subscriptionTime >= $now;
}

function mail_send_day_matches(string $list, DateTimeInterface $day): bool
{
    $md = $day->format('m-d');
    $ymd = $day->format('Y-m-d');
    foreach (explode(',', $list) as $token) {
        $token = trim($token);
        if ($token !== '' && ($token === $md || $token === $ymd)) {
            return true;
        }
    }
    return false;
}

/**
 * @return list<int>
 */
function mail_send_id_list(string $list): array
{
    $ids = array();
    foreach (explode(',', $list) as $token) {
        $token = trim($token);
        if (preg_match('/^[1-9][0-9]{0,7}$/', $token) === 1) {
            $ids[] = (int) $token;
        }
    }
    return $ids;
}

function mail_send_id_exempt(int $id, string $list): bool
{
    return in_array($id, mail_send_id_list($list), true);
}

/**
 * @return array{0: int, 1: int}
 */
function mail_send_limits(bool $action, bool $exempt, bool $subscribed, int $regDays, int $paidRows): array
{
    $limit10 = MAIL_LIMIT_10MIN;
    $limit24 = MAIL_LIMIT_24H;
    if ($action || $exempt) {
        $limit10 = MAIL_LIMIT_ACTION_10MIN;
        $limit24 = MAIL_LIMIT_ACTION_24H;
    }
    if ($regDays <= 30 && $subscribed && !$action && !$exempt) {
        if ($paidRows === 0) {
            return array(MAIL_LIMIT_COUPON_10MIN, MAIL_LIMIT_COUPON_24H);
        }
        if ($regDays <= 2) {
            return array(MAIL_LIMIT_NEW_PAID_10MIN, MAIL_LIMIT_NEW_PAID_24H);
        }
    }
    return array($limit10, $limit24);
}

function mail_send_reg_days(string $regTime, string $now): int
{
    if ($regTime === '' || str_starts_with($regTime, '0000-00-00')) {
        return 10000;
    }
    $reg = strtotime($regTime);
    $cur = strtotime($now);
    if ($reg === false || $cur === false || $cur < $reg) {
        return 10000;
    }
    return (int) floor(($cur - $reg) / 86400);
}

/**
 * A kapu tiszta: adatbázis nélkül eldönti, mehet-e a levél, és csökken-e a keret.
 * A $ctx mezői: sender_id, partner_id, text_mode, text_empty, text_bytes,
 * sender_status, partner_found, partner_status, subscription_time, remaining,
 * abcd, free_day, partner_vip_plus, has_photo, now, banned, duplicate,
 * count_10, count_24, reg_days, paid_rows, action_day, exempt.
 *
 * @param array<string, mixed> $ctx
 * @return array{ok: bool, error?: string, status?: int, decrement: bool, limit_10: int, limit_24: int}
 */
function mail_send_gate(array $ctx): array
{
    $senderId = (int) $ctx['sender_id'];
    $partnerId = (int) $ctx['partner_id'];
    $textMode = (bool) $ctx['text_mode'];
    $now = (string) $ctx['now'];
    $subscription = (string) $ctx['subscription_time'];
    $realVip = mail_send_is_subscribed($subscription, $now);
    $freeDay = (bool) $ctx['free_day'];
    $partnerVip = (bool) $ctx['partner_vip_plus'];
    $abcd = (string) $ctx['abcd'];
    $remaining = (int) $ctx['remaining'];
    $zero = $subscription === '' || str_starts_with($subscription, '0000-00-00');
    $limits = mail_send_limits(
        (bool) $ctx['action_day'],
        (bool) $ctx['exempt'],
        $realVip,
        (int) $ctx['reg_days'],
        (int) $ctx['paid_rows']
    );
    $base = array('decrement' => false, 'limit_10' => $limits[0], 'limit_24' => $limits[1]);

    $fail = static function (string $error, int $status) use ($base): array {
        return array('ok' => false, 'error' => $error, 'status' => $status) + $base;
    };

    if ($senderId === $partnerId) {
        return $fail('self', 400);
    }
    if (!(bool) $ctx['partner_found']) {
        return $fail('partner_missing', 404);
    }
    $partnerStatus = (string) $ctx['partner_status'];
    if ($partnerStatus !== 'active' && $partnerStatus !== 'hibernated') {
        return $fail('partner_gone', 404);
    }
    $senderStatus = (string) $ctx['sender_status'];
    if ($senderStatus === 'hibernated') {
        return $fail('sender_hibernated', 403);
    }
    if ($senderStatus !== 'active') {
        return $fail('sender_inactive', 403);
    }
    if ($textMode && (bool) $ctx['text_empty']) {
        return $fail('empty_text', 400);
    }
    if ($textMode && $senderId > 100010 && (int) $ctx['text_bytes'] > MAIL_MAX_LENGTH) {
        return $fail('too_long', 400);
    }

    $fresh = !$realVip && !$freeDay
        && ($abcd === 'C' || $abcd === 'D')
        && $zero
        && $partnerVip
        && $partnerId !== 100000
        && $partnerId !== 100001;
    if ($fresh) {
        return $fail('account_too_fresh', 403);
    }

    $can = true;
    if ($zero && $remaining <= 0) {
        $can = false;
    } elseif (!$zero && !$realVip && $remaining <= 0) {
        $can = false;
    }
    if (!$realVip && !$freeDay && ($abcd === 'C' || $abcd === 'D')) {
        $can = false;
    }
    if ($partnerVip || $freeDay) {
        $can = true;
    }
    if (!$can) {
        return $fail('quota_empty', 403);
    }

    $hasPhoto = (string) $ctx['has_photo'] === 'yes';
    if (!$hasPhoto && !$realVip && !$freeDay) {
        if (!$textMode) {
            return $fail('photo_required_subscription', 403);
        }
        if (!$partnerVip) {
            return $fail('photo_required', 403);
        }
    }

    if ((int) $ctx['count_10'] > $limits[0]) {
        return $fail('rate_10min', 429);
    }
    if ((int) $ctx['count_24'] > $limits[1]) {
        return $fail('rate_24h', 429);
    }
    if ((bool) $ctx['banned']) {
        return $fail('banned', 403);
    }
    if ($textMode && (bool) $ctx['duplicate']) {
        return $fail('duplicate', 409);
    }

    $decrement = !$partnerVip && !$freeDay && !$realVip && $partnerId > 100001 && $remaining > 0;
    return array('ok' => true, 'decrement' => $decrement) + $base;
}

/**
 * @return array<string, string>
 */
function mail_send_accent_map(): array
{
    return array(
        'à' => 'á', 'â' => 'á', 'ä' => 'á', 'å' => 'á', 'ă' => 'á', 'ą' => 'á', 'ã' => 'á',
        'À' => 'Á', 'Â' => 'Á', 'Ä' => 'Á', 'Å' => 'Á', 'Ă' => 'Á', 'Ą' => 'Á', 'Ã' => 'Á',
        'è' => 'é', 'ê' => 'é', 'ë' => 'é', 'È' => 'É', 'Ê' => 'É', 'Ë' => 'É',
        'ì' => 'í', 'î' => 'í', 'ï' => 'í', 'Ì' => 'Í', 'Î' => 'Í', 'Ï' => 'Í',
        'ò' => 'ó', 'Ò' => 'Ó', 'ô' => 'ő', 'õ' => 'ő', 'Ô' => 'Ő', 'Õ' => 'Ő',
        'ù' => 'ú', 'Ù' => 'Ú', 'û' => 'ű', 'Û' => 'Ű',
        'æ' => 'á', 'Æ' => 'Á', 'ø' => 'ő', 'Ø' => 'Ő', 'ß' => 'ss', 'ẞ' => 'SS',
        'ð' => 'd', 'Ð' => 'D', 'þ' => 't', 'Þ' => 'T', 'ł' => 'l', 'Ł' => 'L',
        'đ' => 'd', 'Đ' => 'D', 'č' => 'c', 'ć' => 'c', 'ç' => 'c',
        'Č' => 'C', 'Ć' => 'C', 'Ç' => 'C', 'š' => 's', 'ş' => 's', 'Š' => 'S', 'Ş' => 'S',
        'ñ' => 'n', 'Ñ' => 'N', 'ğ' => 'g', 'Ğ' => 'G', 'ž' => 'z', 'Ž' => 'Z',
        'ř' => 'r', 'Ř' => 'R', 'ď' => 'd', 'Ď' => 'D', 'ť' => 't', 'Ť' => 'T',
        'ň' => 'n', 'Ň' => 'N', 'ľ' => 'l', 'Ľ' => 'L', 'ý' => 'y', 'Ý' => 'Y', 'ÿ' => 'y',
    );
}

function mail_send_lower(string $text): string
{
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($text, 'UTF-8');
    }
    $text = strtr($text, array(
        'Á' => 'á', 'É' => 'é', 'Í' => 'í', 'Ó' => 'ó', 'Ö' => 'ö', 'Ő' => 'ő',
        'Ú' => 'ú', 'Ü' => 'ü', 'Ű' => 'ű',
    ));
    return strtolower($text);
}

function mail_send_len(string $text): int
{
    if (function_exists('mb_strlen')) {
        $len = mb_strlen($text, 'UTF-8');
        return $len === false ? strlen($text) : $len;
    }
    $count = preg_match_all('/./u', $text);
    return $count === false ? strlen($text) : $count;
}

function mail_send_fold_cluster(string $base, string $marks): string
{
    $lower = mail_send_lower($base);
    $upper = $base !== $lower;
    $pick = static function (string $lowerForm, string $upperForm) use ($upper): string {
        return $upper ? $upperForm : $lowerForm;
    };
    $has = static function (string $mark) use ($marks): bool {
        return str_contains($marks, $mark);
    };
    if ($lower === 'a') {
        return $pick('á', 'Á');
    }
    if ($lower === 'e') {
        return $pick('é', 'É');
    }
    if ($lower === 'i') {
        return $pick('í', 'Í');
    }
    if ($lower === 'o') {
        if ($has("\u{030B}") || $has("\u{0302}") || $has("\u{0303}")) {
            return $pick('ő', 'Ő');
        }
        if ($has("\u{0308}")) {
            return $pick('ö', 'Ö');
        }
        return $pick('ó', 'Ó');
    }
    if ($lower === 'u') {
        if ($has("\u{030B}") || $has("\u{0302}")) {
            return $pick('ű', 'Ű');
        }
        if ($has("\u{0308}")) {
            return $pick('ü', 'Ü');
        }
        return $pick('ú', 'Ú');
    }
    return $base;
}

function mail_send_fold_marks(string $text): string
{
    if ($text === '' || preg_match('/\p{M}/u', $text) !== 1) {
        return $text;
    }
    $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($chars)) {
        return $text;
    }
    $out = '';
    $count = count($chars);
    for ($i = 0; $i < $count; $i++) {
        $base = $chars[$i];
        if (preg_match('/\p{M}/u', $base) === 1) {
            continue;
        }
        $marks = '';
        while ($i + 1 < $count && preg_match('/\p{M}/u', $chars[$i + 1]) === 1) {
            $i++;
            $marks .= $chars[$i];
        }
        $out .= $marks === '' ? $base : mail_send_fold_cluster($base, $marks);
    }
    return $out;
}

/** Idegen ékezet magyar betűvé. A magyar áéíóöőúüű megmarad. */
function mail_send_hungarian(string $text): string
{
    if ($text === '') {
        return '';
    }
    $text = strtr($text, mail_send_accent_map());
    if (class_exists('Normalizer')) {
        $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);
        if (is_string($decomposed)) {
            $text = $decomposed;
        }
    }
    return mail_send_fold_marks($text);
}

/**
 * @return list<string>
 */
function mail_send_utf8_chars(string $text): array
{
    return utf8_chars($text);
}

function mail_send_char_cp(string $char): int
{
    return utf8_cp($char);
}

/** A latin2-ben megmaradó betű UTF-8-ban marad. A többi &#xHEX; lesz, pontosvesszővel. */
function mail_send_latin2_char(string $char): bool
{
    return db_latin2_char($char);
}

function mail_send_entities(string $text): string
{
    if ($text === '') {
        return '';
    }
    $out = '';
    foreach (mail_send_utf8_chars($text) as $char) {
        if (mail_send_latin2_char($char)) {
            $out .= $char;
            continue;
        }
        $cp = mail_send_char_cp($char);
        if ($cp < 32 || $cp > 0x10FFFF) {
            continue;
        }
        $out .= '&#x' . strtoupper(dechex($cp)) . ';';
    }
    return $out;
}

/** Smiley, ékezet, majd az emoji HTML-entitás. A latin2 konverzió már csak ezt látja. */
function mail_send_prepare_text(string $text): string
{
    $text = mail_send_entities(mail_send_hungarian(mail_text_smileys($text)));
    if (strlen($text) >= 2 && substr($text, -2) === "\\\\") {
        $text = substr($text, 0, -2);
    }
    return $text;
}

function mail_send_strip_hu(string $text): string
{
    return strtr($text, array(
        'á' => 'a', 'Á' => 'a', 'é' => 'e', 'É' => 'e', 'í' => 'i', 'Í' => 'i',
        'ó' => 'o', 'Ó' => 'o', 'ö' => 'o', 'Ö' => 'o', 'ő' => 'o', 'Ő' => 'o',
        'ú' => 'u', 'Ú' => 'u', 'ü' => 'u', 'Ü' => 'u', 'ű' => 'u', 'Ű' => 'u',
    ));
}

function mail_send_spam_norm(string $text): string
{
    $text = mail_send_lower($text);
    $text = mail_send_strip_hu($text);
    $collapsed = preg_replace('/\s+/u', ' ', trim($text));
    if (is_string($collapsed)) {
        $text = $collapsed;
    }
    $cut = preg_replace('/^(?:szia|hello|kedves|jo napot),?\s+\S+\s*/u', '', $text);
    if (is_string($cut)) {
        $text = trim($cut);
    }
    return $text;
}

function mail_send_spam_key(string $text): ?string
{
    $norm = mail_send_spam_norm($text);
    if (mail_send_len($norm) < 40) {
        return null;
    }
    return $norm;
}

function mail_send_spam_same(string $left, string $right): bool
{
    if ($left === $right) {
        return true;
    }
    if (mail_send_len($left) > 80 && mail_send_len($right) > 80) {
        $percent = 0.0;
        similar_text($left, $right, $percent);
        return $percent >= 90.0;
    }
    return false;
}

/**
 * Az aktuális küldés is benne van. Válaszra 0. A szám a külön idegen címzettek.
 *
 * @param list<array{partner: int, text: string, replied: bool}> $history
 */
function mail_send_spam_crowd(string $currentText, int $currentPartner, bool $currentReplied, array $history): int
{
    if ($currentReplied) {
        return 0;
    }
    $key = mail_send_spam_key($currentText);
    if ($key === null) {
        return 0;
    }
    $ids = array($currentPartner => true);
    foreach ($history as $row) {
        if ($row['replied']) {
            continue;
        }
        $other = mail_send_spam_key($row['text']);
        if ($other === null || !mail_send_spam_same($key, $other)) {
            continue;
        }
        $ids[$row['partner']] = true;
    }
    return count($ids);
}

function mail_send_image_hash(string $filename): ?string
{
    if (preg_match('/_([a-f0-9]{32})\.jpg$/i', $filename, $match) !== 1) {
        return null;
    }
    return strtolower($match[1]);
}

/**
 * @param list<array{partner: int, file: string, replied: bool}> $history
 */
function mail_send_image_crowd(string $hash, int $currentPartner, bool $currentReplied, array $history): int
{
    if ($currentReplied) {
        return 0;
    }
    $want = strtolower($hash);
    $ids = array($currentPartner => true);
    foreach ($history as $row) {
        if ($row['replied']) {
            continue;
        }
        if (mail_send_image_hash($row['file']) !== $want) {
            continue;
        }
        $ids[$row['partner']] = true;
    }
    return count($ids);
}

function mail_send_weak_hungarian(string $text): bool
{
    if (mail_send_len($text) <= 80) {
        return false;
    }
    $norm = mail_send_strip_hu(mail_send_lower($text));
    return preg_match('/(?<![a-z])(?:a|az|es|hogy|nem|van|egy|is)(?![a-z])/', $norm) !== 1;
}

function mail_send_photo_dimension_error(int $width, int $height): ?string
{
    if ($width < 1 || $height < 1) {
        return 'photo_format';
    }
    if ($width * $height > 40 * 1024 * 1024) {
        return 'photo_too_large';
    }
    if ($width < MAIL_SEND_PHOTO_MIN || $height < MAIL_SEND_PHOTO_MIN) {
        return 'photo_too_small';
    }
    return null;
}

/**
 * @return array{0: int, 1: int}
 */
function mail_send_fit_box(int $width, int $height): array
{
    if ($width <= MAIL_SEND_PHOTO_MAX_W && $height <= MAIL_SEND_PHOTO_MAX_H) {
        return array($width, $height);
    }
    $scale = min(MAIL_SEND_PHOTO_MAX_W / $width, MAIL_SEND_PHOTO_MAX_H / $height);
    return array(
        max(1, (int) floor($width * $scale)),
        max(1, (int) floor($height * $scale)),
    );
}

function mail_send_photo_name(int $senderId, string $hash): ?string
{
    if (preg_match('/^[a-f0-9]{32}$/', $hash) !== 1) {
        return null;
    }
    return md5((string) $senderId) . '_' . $hash . '.jpg';
}

/**
 * @return array<string, array{error?: string, status?: int, success?: bool, remaining_mails?: int, spam?: bool}>
 */
function mail_send_keyword_map(): array
{
    return array(
        'LETILTOTTAK' => array('error' => 'banned', 'status' => 403),
        'LETILTOTTAM' => array('error' => 'banned', 'status' => 403),
        'TOROLTEK' => array('error' => 'sender_inactive', 'status' => 403),
        'HIBERNALTAM' => array('error' => 'sender_hibernated', 'status' => 403),
        'TOROLTE' => array('error' => 'partner_gone', 'status' => 404),
        'ISMERETLEN' => array('error' => 'partner_missing', 'status' => 404),
        'ELFOGYOTT' => array('error' => 'quota_empty', 'status' => 403),
        'UTOLSO' => array('success' => true, 'remaining_mails' => 0),
        'NINCSFOTO' => array('error' => 'photo_required', 'status' => 403),
        'FOTONINCS' => array('error' => 'photo_required_subscription', 'status' => 403),
        'TULFRISS' => array('error' => 'account_too_fresh', 'status' => 403),
        'DUPLIKATUM' => array('error' => 'duplicate', 'status' => 409),
        'TULHOSSZU' => array('error' => 'too_long', 'status' => 400),
        'TULSOK10' => array('error' => 'rate_10min', 'status' => 429),
        'TULSOK24' => array('error' => 'rate_24h', 'status' => 429),
        'ONMAGAM' => array('error' => 'self', 'status' => 400),
        'SZERVERHIBA' => array('error' => 'server', 'status' => 500),
        'SPAMMER' => array('spam' => true),
    );
}

/**
 * @return array<string, mixed>|null
 */
function mail_send_test_keyword(string $text, ?bool $enabled = null): ?array
{
    $on = $enabled ?? (defined('MAIL_TEST_KEYWORDS') && MAIL_TEST_KEYWORDS === true);
    if (!$on) {
        return null;
    }
    $map = mail_send_keyword_map();
    $word = trim($text);
    return $map[$word] ?? null;
}

function mail_send_partner_id(mixed $value): ?int
{
    if (is_int($value)) {
        $text = (string) $value;
    } elseif (is_string($value) && preg_match('/^[1-9][0-9]{0,7}$/', trim($value)) === 1) {
        $text = trim($value);
    } else {
        return null;
    }
    $id = (int) $text;
    if ($id < 1 || $id > MESSAGES_THREAD_MEMBER_MAX) {
        return null;
    }
    return $id;
}

function mail_send_flag(mixed $value): bool
{
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value)) {
        return $value === 1;
    }
    if (is_string($value)) {
        return in_array(strtolower(trim($value)), array('1', 'true', 'yes'), true);
    }
    return false;
}

/**
 * @param array<string, mixed>|null $json
 * @param array<string, mixed> $post
 * @param array<string, mixed>|null $file
 * @return array<string, mixed>
 */
function messages_send_parse(?array $json, array $post, ?array $file, bool $multipart): array
{
    $bad = array('error' => 'bad_request', 'status' => 400);
    $fileOn = is_array($file) && isset($file['error']) && (int) $file['error'] !== UPLOAD_ERR_NO_FILE;
    if ($multipart) {
        $partner = $post['partner_id'] ?? null;
        $save = mail_send_flag($post['save_template'] ?? false);
        $ai = mail_send_flag($post['is_ai'] ?? false);
        $text = null;
        if (isset($post['text']) && is_string($post['text']) && trim($post['text']) !== '') {
            $text = $post['text'];
        }
        $textOn = $text !== null;
    } else {
        if (!is_array($json)) {
            return $bad;
        }
        $partner = $json['partner_id'] ?? null;
        $save = mail_send_flag($json['save_template'] ?? false);
        $ai = mail_send_flag($json['is_ai'] ?? false);
        $text = null;
        $textOn = false;
        if (array_key_exists('text', $json)) {
            if (!is_string($json['text'])) {
                return $bad;
            }
            $text = $json['text'];
            $textOn = trim($text) !== '';
        }
    }
    if ($textOn && $fileOn) {
        return array('error' => 'text_or_photo', 'status' => 400);
    }
    if (!$textOn && !$fileOn) {
        if (!$multipart && is_string($text) && trim($text) === '') {
            return array('error' => 'empty_text', 'status' => 400);
        }
        return array('error' => 'text_or_photo', 'status' => 400);
    }
    $partnerId = mail_send_partner_id($partner);
    if ($partnerId === null) {
        return $bad;
    }
    return array(
        'partner_id' => $partnerId,
        'text' => $textOn ? (string) $text : null,
        'file' => $fileOn ? $file : null,
        'save_template' => $textOn && $save,
        'is_ai' => $textOn && $ai,
    );
}

function mail_send_insert_sql(string $db, string $table): string
{
    return 'INSERT INTO `' . $db . '`.`' . $table . '`
(txt, sender_id, recipient_id, owner_id, send_time, attachments, is_ai, thread_id, status)
VALUES (?, ?, ?, ?, ?, ?, ?, \'\', ?)';
}

function mail_send_contact_exists_sql(string $db, string $table): string
{
    return 'SELECT id FROM `' . $db . '`.`' . $table . '`
WHERE owner_id = ? AND contact_id = ? AND contact_type = ? LIMIT 1';
}

function mail_send_contact_insert_sql(string $db, string $table): string
{
    return 'INSERT INTO `' . $db . '`.`' . $table . '` (owner_id, contact_id, contact_type) VALUES (?, ?, ?)';
}

function mail_send_history_sql(string $db, string $table): string
{
    $limit = (string) MAIL_SEND_HISTORY_LIMIT;
    return 'SELECT recipient_id, txt, attachments FROM `' . $db . '`.`' . $table . '`
WHERE owner_id = ? AND sender_id = ? AND send_time >= DATE_SUB(?, INTERVAL 1 DAY)
ORDER BY id DESC
LIMIT ' . $limit;
}

function mail_send_replied_sql(string $db, string $table, int $count): string
{
    $marks = implode(',', array_fill(0, $count, '?'));
    return 'SELECT DISTINCT sender_id FROM `' . $db . '`.`' . $table . '`
WHERE owner_id = ? AND recipient_id = ? AND sender_id IN (' . $marks . ')';
}

function mail_send_duplicate_sql(string $db, string $table): string
{
    return 'SELECT txt FROM `' . $db . '`.`' . $table . '`
WHERE owner_id = ? AND sender_id = ? AND recipient_id = ?
ORDER BY id DESC
LIMIT 1';
}

function mail_send_rate_sql(int $minutes): string
{
    $minutes = max(1, $minutes);
    return 'SELECT COUNT(id) AS c FROM event_log
WHERE `who` = ? AND what = \'levelet_ir\' AND `when` > DATE_SUB(?, INTERVAL ' . $minutes . ' MINUTE)';
}

function mail_send_alert_sql(string $logsDb, int $hours): string
{
    $hours = max(1, $hours);
    return 'SELECT member_id FROM `' . $logsDb . '`.`mail_last_alert_log`
WHERE member_id = ? AND partner_id = ? AND alerted >= DATE_SUB(?, INTERVAL ' . $hours . ' HOUR)
LIMIT 1';
}

function mail_send_spam_day_sql(string $logsDb): string
{
    return 'SELECT alert_date FROM `' . $logsDb . '`.`spam_alert_day` WHERE user_id = ? LIMIT 1';
}

function mail_send_spam_day_write_sql(string $logsDb): string
{
    return 'REPLACE INTO `' . $logsDb . '`.`spam_alert_day` (user_id, alert_date) VALUES (?, ?)';
}

function mail_send_paid_sql(): string
{
    return "SELECT COUNT(id) AS c FROM vip WHERE userid = ? AND `type` IN ('', 'dropcharge', 'card', 'mobilvasarlas', 'paypal_rec', 'otp_rec', 'appstore_init', 'appstore', 'googleplay_init', 'googleplay_rec')";
}

function mail_send_profile_sql(string $table): string
{
    if ($table !== 'members_datas' && $table !== 'members_datas_hibernated' && $table !== 'members_datas_archive') {
        return '';
    }
    return 'SELECT subscription_time, has_photo, pay_vipplus_mode, alert_mail, alert_push_mail, reg_time FROM ' . $table . ' WHERE id = ? LIMIT 1';
}

/**
 * @param list<mixed> $params
 */
function mail_send_bind(object $stmt, string $types, array $params): bool
{
    if ($types === '') {
        return true;
    }
    $refs = array();
    foreach ($params as $i => $value) {
        $refs[$i] = &$params[$i];
    }
    return $stmt->bind_param($types, ...$refs);
}

/**
 * @param list<mixed> $params
 * @return array<string, mixed>|null|false
 */
function mail_send_row(int $memberId, string $step, string $sql, string $types, array $params, bool $fatal): array|null|false
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        if ($fatal) {
            mail_send_fail($memberId, $step, $db->errno);
        }
        app_log('messages_send', $step . ' member=' . $memberId . ' errno=' . $db->errno);
        return false;
    }
    if ($types !== '' && !mail_send_bind($stmt, $types, $params)) {
        $stmt->close();
        if ($fatal) {
            mail_send_fail($memberId, $step . ' bind', $db->errno);
        }
        app_log('messages_send', $step . ' bind member=' . $memberId);
        return false;
    }
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        if ($fatal) {
            mail_send_fail($memberId, $step, $errno);
        }
        app_log('messages_send', $step . ' member=' . $memberId . ' errno=' . $errno);
        return false;
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        if ($fatal) {
            mail_send_fail($memberId, $step, $errno);
        }
        app_log('messages_send', $step . ' member=' . $memberId . ' errno=' . $errno);
        return false;
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    return is_array($row) ? $row : null;
}

/**
 * @param list<array<string, mixed>> $rows
 * @param list<mixed> $params
 */
function mail_send_rows(int $memberId, string $step, string $sql, string $types, array $params): array|false
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        app_log('messages_send', $step . ' member=' . $memberId . ' errno=' . $db->errno);
        return false;
    }
    if ($types !== '' && !mail_send_bind($stmt, $types, $params)) {
        $stmt->close();
        app_log('messages_send', $step . ' bind member=' . $memberId);
        return false;
    }
    if (!$stmt->execute()) {
        app_log('messages_send', $step . ' member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $result = $stmt->get_result();
    if ($result === false) {
        app_log('messages_send', $step . ' member=' . $memberId . ' errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
    return $rows;
}

/**
 * Az $affected a statement saját érintett sora, a close() előtt. A kapcsolat
 * affected_rows mezője a lezárás után már nem ezt az utasítást őrzi.
 *
 * @param list<mixed> $params
 */
function mail_send_exec(int $memberId, string $step, string $sql, string $types, array $params, bool $fatal, ?int &$affected = null, ?Mgw2Db $db = null): bool
{
    $db = $db ?? db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        if ($fatal) {
            mail_send_fail($memberId, $step, $db->errno);
        }
        app_log('messages_send', $step . ' member=' . $memberId . ' errno=' . $db->errno);
        return false;
    }
    if ($types !== '' && !mail_send_bind($stmt, $types, $params)) {
        $stmt->close();
        if ($fatal) {
            mail_send_fail($memberId, $step . ' bind', $db->errno);
        }
        app_log('messages_send', $step . ' bind member=' . $memberId);
        return false;
    }
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        if ($fatal) {
            mail_send_fail($memberId, $step, $errno);
        }
        app_log('messages_send', $step . ' member=' . $memberId . ' errno=' . $errno);
        return false;
    }
    $hit = (int) $stmt->affected_rows;
    $stmt->close();
    $affected = $hit;
    return true;
}

/**
 * A válasz remaining_mails értéke a keret UPDATE után. Egy érintett sor: a
 * kérés elején kiolvasott érték mínusz egy, de legalább 0. Nulla sor: a
 * kiolvasott érték. Az olvasás és az írás a masteren megy.
 */
function mail_send_quota_remaining(int $memberId, int $remaining, ?Mgw2Db $db = null): int
{
    $affected = 0;
    $updated = mail_send_exec(
        $memberId,
        'quota',
        'UPDATE members_counters SET subscription_remaining_mails = subscription_remaining_mails - 1 WHERE id = ? AND subscription_remaining_mails > 0',
        'i',
        array($memberId),
        false,
        $affected,
        $db
    );
    if ($updated && $affected > 0) {
        return max(0, $remaining - 1);
    }
    return $remaining;
}

/**
 * @return array{mail: string, contacts: string, logs: string}|null
 */
function mail_send_databases(int $memberId): ?array
{
    $mail = defined('DB_MAIL_DBNAME') ? shard_safe_db_name((string) DB_MAIL_DBNAME) : null;
    $contacts = defined('DB_CONTACTS_DBNAME') ? shard_safe_db_name((string) DB_CONTACTS_DBNAME) : null;
    $logs = defined('DB_LOGS_DBNAME') ? shard_safe_db_name((string) DB_LOGS_DBNAME) : null;
    if ($mail === null || $contacts === null || $logs === null) {
        app_log('messages_send', 'db member=' . $memberId);
        return null;
    }
    return array('mail' => $mail, 'contacts' => $contacts, 'logs' => $logs);
}

/**
 * @return array{status: string, email: string, name: string, referrer: string}|null
 */
function mail_send_member(int $memberId, int $id): ?array
{
    $row = mail_send_row($memberId, 'member', 'SELECT status, email, name, referrer FROM members WHERE id = ? LIMIT 1', 'i', array($id), true);
    if (!is_array($row)) {
        return null;
    }
    return array(
        'status' => (string) $row['status'],
        'email' => (string) $row['email'],
        'name' => (string) $row['name'],
        'referrer' => (string) $row['referrer'],
    );
}

/**
 * @return array<string, string>
 */
function mail_send_profile(int $memberId, string $status, int $id): array
{
    $table = $status === 'hibernated' ? 'members_datas_hibernated' : 'members_datas';
    if ($status === 'deleted') {
        $table = 'members_datas_archive';
    }
    $sql = mail_send_profile_sql($table);
    $row = mail_send_row($memberId, 'profile', $sql, 'i', array($id), true);
    if (!is_array($row)) {
        return array(
            'subscription_time' => '0000-00-00 00:00:00',
            'has_photo' => 'no',
            'pay_vipplus_mode' => 'no',
            'alert_mail' => 'no',
            'alert_push_mail' => 'no',
            'reg_time' => '0000-00-00 00:00:00',
        );
    }
    return array(
        'subscription_time' => (string) $row['subscription_time'],
        'has_photo' => (string) $row['has_photo'],
        'pay_vipplus_mode' => (string) $row['pay_vipplus_mode'],
        'alert_mail' => (string) $row['alert_mail'],
        'alert_push_mail' => (string) $row['alert_push_mail'],
        'reg_time' => (string) $row['reg_time'],
    );
}

function mail_send_banned(int $memberId, int $partnerId, string $contactsDb): bool
{
    $senderTable = shard_contacts_table($memberId);
    $partnerTable = shard_contacts_table($partnerId);
    if ($senderTable === null || $partnerTable === null) {
        mail_send_fail($memberId, 'ban shard', 0);
    }
    $byPartner = mail_send_row(
        $memberId,
        'ban partner',
        messages_thread_ban_sql($contactsDb, $partnerTable),
        'ii',
        array($partnerId, $memberId),
        true
    );
    if (is_array($byPartner)) {
        return true;
    }
    $bySender = mail_send_row(
        $memberId,
        'ban sender',
        messages_thread_ban_sql($contactsDb, $senderTable),
        'ii',
        array($memberId, $partnerId),
        true
    );
    return is_array($bySender);
}

function mail_send_count(int $memberId, string $step, string $sql, string $types, array $params, bool $fatal): int
{
    $row = mail_send_row($memberId, $step, $sql, $types, $params, $fatal);
    if (!is_array($row)) {
        return 0;
    }
    return (int) ($row['c'] ?? 0);
}

/**
 * @return array{title: string, url: string, skin: string}
 */
function mail_send_brand(string $referrer): array
{
    if ($referrer === 'szenakazal') {
        return array(
            'title' => 'Szénakazal társkereső',
            'url' => 'https://www.szenakazal.hu',
            'skin' => 'szenakazal',
        );
    }
    if ($referrer === 'pr') {
        return array(
            'title' => 'Prémiumtárskereső.hu',
            'url' => 'https://www.premiumtarskereso.hu',
            'skin' => 'premiumtarskereso',
        );
    }
    return array(
        'title' => 'Ducitárs.hu társkereső',
        'url' => 'https://www.ducitars.hu',
        'skin' => 'ducitars',
    );
}

function mail_send_h(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * A jelentés személyzeti levele. A $spammerId a bejelentett küldő,
 * a $reporterId a gombot megnyomó tag. Több csatolmány sortöréssel
 * külön sor. Egy URL egy sor marad.
 *
 * @return array{subject: string, body: string}
 */
function mail_send_spam_mail(int $spammerId, int $reporterId, string $letter, string $attachmentUrl): array
{
    $site = rtrim(SITE_URL, '/');
    $admin = 'https://admin.ducitars.hu/?' . http_build_query(array(
        'p' => 'mail_delete',
        'p_sender_id' => $spammerId,
        'p_recipient_id' => $reporterId,
        'p_owner_id' => $reporterId,
    ), '', '&', PHP_QUERY_RFC3986);
    $body = mail_send_h('Feljelentő: ' . $site . '/adatlap/' . $reporterId . '/') . '<br><br>'
        . mail_send_h('Spammer: ' . $site . '/adatlap/' . $spammerId . '/') . '<br><br>'
        . mail_send_h('Továbbiak: ' . $admin) . '<br><br>'
        . 'Levél:<br>' . nl2br(mail_send_h($letter), false) . '<br><br>'
        . 'Csatolmány:<br>' . nl2br(mail_send_h($attachmentUrl), false);
    return array(
        'subject' => 'Kéretlen levélküldő jelzés! ' . $spammerId,
        'body' => $body,
    );
}

function mail_send_rate_notice(int $memberId, string $senderEmail, string $which, int $limit, int $partnerId): void
{
    $window = $which === 'rate_10min' ? '10 perc' : '24 óra';
    $wait = $which === 'rate_10min' ? '5 perc' : 'egy óra';
    $body = '<b>Hiba a levélküldés során!</b><br><br>Nem küldhetsz ' . mail_send_h($window)
        . ' alatt ' . $limit . '-nál több levelet.<br><br>Ezt a kéretlen reklámlevél-küldők miatt vezettük be. '
        . 'Kérjük leghamarabb ' . mail_send_h($wait) . ' múlva próbálkozz.<br><br>'
        . 'Az esetről a rendszergazda is értesítve lett.';
    $subject = 'Túl sok levél miatti figyelmeztetés!';
    if ($senderEmail !== '' && !send_site_mail($senderEmail, $subject, $body, false)) {
        app_log('messages_send', 'rate mail fail member=' . $memberId);
    }
    $admin = mail_send_row($memberId, 'rate admin', 'SELECT email FROM members WHERE id = ? LIMIT 1', 'i', array(100001), false);
    $adminEmail = is_array($admin) ? trim((string) $admin['email']) : '';
    $note = 'Túl sok levél ' . $window . ' — küldő ' . $memberId . ', címzett ' . $partnerId . ', plafon ' . $limit . '.';
    if ($adminEmail !== '' && !send_site_mail($adminEmail, 'Túl sok levél alert — ' . $memberId, mail_send_h($note), false)) {
        app_log('messages_send', 'rate admin fail member=' . $memberId);
    }
}

function mail_send_quota_mail(int $memberId, string $email, string $name): void
{
    if ($email === '') {
        return;
    }
    $safeName = mail_send_h(from_db_charset($name));
    $href = mail_send_h(rtrim(SITE_URL, '/') . '/elofizetesem');
    $body = 'Szia ' . $safeName . '!<br><br>'
        . 'Sajnos elfogytak az e hónapban ingyenesen megírható üzeneteid. '
        . 'Használd ki a lehetőséget, és válj VIP taggá.<br><br>'
        . '<b>A VIP tagok korlátlan számú levelet írhatnak, megnézhetik, kik látták őket, '
        . 'és mindenki fotóját nagy felbontásban látják.</b><br><br>'
        . '<a href="' . $href . '">Érdekel az ajánlat!</a>';
    if (!send_site_mail($email, 'Ismerkedj korlátok nélkül!', $body, false)) {
        app_log('messages_send', 'quota mail fail member=' . $memberId);
    }
}

/**
 * @param array{status: string, email: string, name: string, referrer: string} $partner
 * @param array<string, string> $partnerProfile
 */
function mail_send_recipient_mail(
    int $memberId,
    int $partnerId,
    array $partner,
    array $partnerProfile,
    string $senderName,
    string $logsDb,
    string $now,
    bool $photo
): void {
    if ($partner['status'] !== 'active' || $partnerProfile['alert_mail'] !== 'yes') {
        return;
    }
    $hours = defined('MAIL_LAST_ALERT_HOURS') ? (int) MAIL_LAST_ALERT_HOURS : 8;
    $recent = mail_send_row(
        $memberId,
        'alert read',
        mail_send_alert_sql($logsDb, $hours),
        'iis',
        array($partnerId, $memberId, $now),
        false
    );
    if ($recent !== null) {
        return;
    }
    $brand = mail_send_brand($partner['referrer']);
    $name = trim(from_db_charset($partner['name']));
    $fromName = trim(from_db_charset($senderName));
    if ($fromName === '') {
        $fromName = 'Valaki';
    }
    $url = rtrim($brand['url'], '/') . '/uzeneteim/' . $memberId;
    $href = mail_send_h($url);
    $what = $photo ? 'fényképet' : 'üzenetet';
    $body = 'Kedves ' . mail_send_h($name) . '!<br><br>'
        . mail_send_h($fromName) . ' ' . $what . ' küldött neked, és arra kér, feltétlenül olvasd el.<br><br>'
        . '<a href="' . $href . '">Direkt link a levélolvasáshoz</a><br><br>'
        . 'Ilyen értesítő levelet ' . $hours . ' óránként küldünk maximum.<br><br>'
        . 'Üdvözlettel:<br>' . mail_send_h($brand['title']) . ' — <a href="' . mail_send_h($brand['url']) . '">'
        . mail_send_h($brand['url']) . '</a>';
    $subject = $brand['title'] . ' - ' . $fromName . ' ' . $what . ' küldött neked';
    if (!send_site_mail($partner['email'], $subject, $body, $brand['skin'] === 'ducitars')) {
        app_log('messages_send', 'alert mail fail member=' . $memberId);
        return;
    }
    mail_send_exec(
        $memberId,
        'alert write',
        'REPLACE INTO `' . $logsDb . '`.`mail_last_alert_log` (member_id, partner_id, alerted) VALUES (?, ?, ?)',
        'iis',
        array($partnerId, $memberId, $now),
        false
    );
}

/**
 * Egy push a címzettnek, navigáció /uzeneteim/{küldő}. A számláló a címzetté.
 * Értesítés csak akkor, ha kéri és egy perce nem kapott levelet.
 * Különben csendes: a nyitott szál és a jelvény ettől is frissül.
 */
function mail_send_thread_push(int $senderId, int $recipientId, string $senderName, bool $photo, string $now, bool $alert): void
{
    $show = false;
    if ($alert) {
        $recent = mail_send_row(
            $senderId,
            'push gate',
            'SELECT COUNT(id) AS c FROM event_log WHERE `whom` = ? AND what = \'levelet_ir\' AND `when` >= DATE_SUB(?, INTERVAL 1 MINUTE)',
            'is',
            array($recipientId, $now),
            false
        );
        $show = is_array($recent) && (int) $recent['c'] === 0;
    }
    if (!$show) {
        badge_push_thread($recipientId, $senderId, false);
    } else {
        $copy = mail_send_alert_copy(from_db_charset($senderName), $photo);
        badge_push_thread($recipientId, $senderId, true, $copy[0], $copy[1]);
    }
    badge_push_deliver($recipientId, '/menu', false, '', '');
}

/**
 * Látható levélpush. A cím a küldő neve, a szöveg a levél fajtája.
 *
 * @return array{0: string, 1: string}
 */
function mail_send_alert_copy(string $senderName, bool $photo): array
{
    $name = trim($senderName);
    if ($name === '') {
        $name = 'Valaki';
    }
    return array($name, $photo ? 'Fényképet küldött.' : 'Üzenetet küldött.');
}

function mail_send_ensure_letter(int $memberId, string $db, string $table, int $owner, int $contact, string $letter): void
{
    $row = mail_send_row(
        $memberId,
        'letter read',
        mail_send_contact_exists_sql($db, $table),
        'iis',
        array($owner, $contact, $letter),
        false
    );
    if ($row !== null) {
        return;
    }
    mail_send_exec(
        $memberId,
        'letter write',
        mail_send_contact_insert_sql($db, $table),
        'iis',
        array($owner, $contact, $letter),
        false
    );
}

/**
 * @param list<int> $ids
 * @return array<int, true>|false
 */
function mail_send_replied_set(int $memberId, string $mailDb, string $table, array $ids): array|false
{
    $ids = array_values(array_unique(array_filter($ids, static function (int $id): bool {
        return $id > 0;
    })));
    if ($ids === array()) {
        return array();
    }
    $types = 'ii' . str_repeat('i', count($ids));
    $params = array_merge(array($memberId, $memberId), $ids);
    $rows = mail_send_rows($memberId, 'replied', mail_send_replied_sql($mailDb, $table, count($ids)), $types, $params);
    if ($rows === false) {
        return false;
    }
    $set = array();
    foreach ($rows as $row) {
        $set[(int) $row['sender_id']] = true;
    }
    return $set;
}

function mail_send_spam_notify(int $memberId, int $people, int $vipPlus, string $detail, bool $weak, string $now): void
{
    $logs = mail_send_databases($memberId);
    if ($logs === null) {
        return;
    }
    $today = substr($now, 0, 10);
    $row = mail_send_row($memberId, 'spam day', mail_send_spam_day_sql($logs['logs']), 'i', array($memberId), false);
    if ($row === false) {
        return;
    }
    if (is_array($row) && (string) $row['alert_date'] === $today) {
        return;
    }
    $to = defined('SPAM_ALERT_EMAIL') ? trim((string) SPAM_ALERT_EMAIL) : '';
    $senderUrl = rtrim(SITE_URL, '/') . '/adatlap/' . $memberId;
    $body = 'Küldő: ' . mail_send_h($senderUrl) . '<br>Ennyi idegen: ' . $people . ', közülük VIP+: ' . $vipPlus
        . '<br>Idő: ' . mail_send_h($now) . '<br>' . $detail;
    if ($weak) {
        $body .= '<br>A szövegben alig van magyar kötőszó.';
    }
    if ($to === '' || !send_site_mail($to, 'Spamjelzés: ' . $memberId, $body, true)) {
        app_log('messages_send', 'spam mail fail member=' . $memberId);
        return;
    }
    // A napjelző csak sikeres küldés után íródik. Elutasított levél után a tábla üres marad, a következő próba újra küldhet.
    mail_send_exec(
        $memberId,
        'spam day write',
        mail_send_spam_day_write_sql($logs['logs']),
        'is',
        array($memberId, $today),
        false
    );
}

/**
 * @param list<array{partner: int, text: string, file: string}> $history
 * @param list<int> $matched
 */
function mail_send_vip_count(int $memberId, array $matched): int
{
    $matched = array_values(array_unique($matched));
    if ($matched === array()) {
        return 0;
    }
    $marks = implode(',', array_fill(0, count($matched), '?'));
    $types = str_repeat('i', count($matched));
    $sql = 'SELECT id FROM members_datas WHERE pay_vipplus_mode = \'yes\' AND id IN (' . $marks . ')
UNION
SELECT id FROM members_datas_hibernated WHERE pay_vipplus_mode = \'yes\' AND id IN (' . $marks . ')';
    $rows = mail_send_rows($memberId, 'spam vip', $sql, $types . $types, array_merge($matched, $matched));
    if ($rows === false) {
        return 0;
    }
    return count($rows);
}

/**
 * Csonka vagy animált feltöltés. null = a méret- és formátumellenőrzés jöhet.
 */
function mail_send_photo_reject_code(string $path): ?string
{
    if (image_file_is_truncated($path)) {
        return 'photo_incomplete';
    }
    if (reg_photo_file_animated($path)) {
        return 'photo_animated';
    }
    return null;
}

/**
 * @param array<string, mixed> $file
 * @return array<string, mixed>
 */
function mail_send_inspect_photo(array $file): array
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        return array('error' => 'photo_too_large', 'status' => 400);
    }
    if ($error !== UPLOAD_ERR_OK) {
        return array('error' => 'photo_failed', 'status' => 400);
    }
    $tmp = isset($file['tmp_name']) ? (string) $file['tmp_name'] : '';
    $size = isset($file['size']) ? (int) $file['size'] : 0;
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return array('error' => 'photo_failed', 'status' => 400);
    }
    if ($size > 20 * 1024 * 1024) {
        return array('error' => 'photo_too_large', 'status' => 400);
    }
    $reject = mail_send_photo_reject_code($tmp);
    if ($reject !== null) {
        return array('error' => $reject, 'status' => 400);
    }
    $info = @getimagesize($tmp);
    if (!is_array($info)) {
        return array('error' => 'photo_format', 'status' => 400);
    }
    if (reg_photo_format_error((int) $info[2]) !== null) {
        return array('error' => 'photo_format', 'status' => 400);
    }
    $dim = mail_send_photo_dimension_error((int) $info[0], (int) $info[1]);
    if ($dim !== null) {
        return array('error' => $dim, 'status' => 400);
    }
    $hash = md5_file($tmp);
    if (!is_string($hash) || preg_match('/^[a-f0-9]{32}$/', $hash) !== 1) {
        return array('error' => 'photo_failed', 'status' => 400);
    }
    return array(
        'tmp' => $tmp,
        'hash' => $hash,
        'type' => (int) $info[2],
        'width' => (int) $info[0],
        'height' => (int) $info[1],
    );
}

function mail_send_load_image(string $path, int $type): \GdImage|false
{
    $webp = defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : 18;
    $avif = defined('IMAGETYPE_AVIF') ? IMAGETYPE_AVIF : 19;
    $bmp = defined('IMAGETYPE_BMP') ? IMAGETYPE_BMP : 6;
    if ($type === IMAGETYPE_JPEG && function_exists('imagecreatefromjpeg')) {
        return @imagecreatefromjpeg($path) ?: false;
    }
    if ($type === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) {
        return @imagecreatefrompng($path) ?: false;
    }
    if ($type === IMAGETYPE_GIF && function_exists('imagecreatefromgif')) {
        return @imagecreatefromgif($path) ?: false;
    }
    if ($type === $bmp && function_exists('imagecreatefrombmp')) {
        return @imagecreatefrombmp($path) ?: false;
    }
    if ($type === $webp && function_exists('imagecreatefromwebp')) {
        return @imagecreatefromwebp($path) ?: false;
    }
    if ($type === $avif && function_exists('imagecreatefromavif')) {
        return @imagecreatefromavif($path) ?: false;
    }
    return false;
}

/**
 * @return array{name: string}|array{error: string, status: int}
 */
function mail_send_write_photo(int $senderId, string $tmp, string $hash, int $type, int $width, int $height): array
{
    $dir = defined('ATTACHE_DIR') ? trim((string) ATTACHE_DIR) : '';
    if ($dir === '' || !is_dir($dir)) {
        app_log('messages_send', 'attache dir member=' . $senderId);
        return array('error' => 'server', 'status' => 500);
    }
    $name = mail_send_photo_name($senderId, $hash);
    if ($name === null || !function_exists('imagejpeg')) {
        app_log('messages_send', 'photo name member=' . $senderId);
        return array('error' => 'server', 'status' => 500);
    }
    $src = mail_send_load_image($tmp, $type);
    if ($src === false) {
        return array('error' => 'photo_format', 'status' => 400);
    }
    $box = mail_send_fit_box($width, $height);
    $flat = imagecreatetruecolor($box[0], $box[1]);
    if ($flat === false) {
        return array('error' => 'server', 'status' => 500);
    }
    $white = imagecolorallocate($flat, 255, 255, 255);
    imagefilledrectangle($flat, 0, 0, $box[0], $box[1], $white);
    imagealphablending($flat, true);
    imagecopyresampled($flat, $src, 0, 0, 0, 0, $box[0], $box[1], $width, $height);
    $dest = rtrim($dir, "/\\") . DIRECTORY_SEPARATOR . $name;
    $ok = @imagejpeg($flat, $dest, MAIL_SEND_PHOTO_QUALITY);
    if (!$ok) {
        app_log('messages_send', 'photo write member=' . $senderId);
        return array('error' => 'server', 'status' => 500);
    }
    return array('name' => $name);
}

/**
 * @param array<string, mixed> $input
 */
function messages_send_deliver(int $memberId, array $input): void
{
    $partnerId = (int) $input['partner_id'];
    $text = $input['text'];
    $textMode = is_string($text);
    if ($textMode && $input['file'] === null) {
        $keyword = mail_send_test_keyword($text);
        if ($keyword !== null) {
            if (!empty($keyword['spam'])) {
                mail_send_spam_notify($memberId, MAIL_SEND_SPAM_MIN, 0, 'Teszt: SPAMMER', false, mail_send_now()->format('Y-m-d H:i:s'));
                mail_send_ok(null, null, 0, array());
            }
            if (!empty($keyword['success'])) {
                mail_send_ok(null, null, (int) $keyword['remaining_mails'], array());
            }
            mail_send_error((string) $keyword['error'], (int) $keyword['status']);
        }
    }

    $photo = null;
    if (is_array($input['file'])) {
        $photo = mail_send_inspect_photo($input['file']);
        if (isset($photo['error'])) {
            mail_send_error((string) $photo['error'], (int) $photo['status']);
        }
    }

    $dbs = mail_send_databases($memberId);
    if ($dbs === null) {
        mail_send_error('server', 500);
    }
    $senderTable = shard_mail_table($memberId);
    $partnerTable = shard_mail_table($partnerId);
    $senderContacts = shard_contacts_table($memberId);
    $partnerContacts = shard_contacts_table($partnerId);
    if ($senderTable === null || $partnerTable === null || $senderContacts === null || $partnerContacts === null) {
        mail_send_fail($memberId, 'shard', 0);
    }

    $nowDt = mail_send_now();
    $now = $nowDt->format('Y-m-d H:i:s');
    $sender = mail_send_member($memberId, $memberId);
    $partner = mail_send_member($memberId, $partnerId);
    $senderProfile = $sender === null
        ? mail_send_profile($memberId, '', $memberId)
        : mail_send_profile($memberId, $sender['status'], $memberId);
    $partnerProfile = $partner === null
        ? array('pay_vipplus_mode' => 'no', 'alert_mail' => 'no', 'alert_push_mail' => 'no')
        : mail_send_profile($memberId, $partner['status'], $partnerId);

    $prepared = '';
    $latin = '';
    if ($textMode) {
        $prepared = mail_send_prepare_text($text);
        $latin = to_db_charset($prepared);
        if (strlen($latin) >= 2 && substr($latin, -2) === "\\\\") {
            $latin = substr($latin, 0, -2);
        }
    }

    $counter = mail_send_row(
        $memberId,
        'counter',
        'SELECT subscription_remaining_mails AS c FROM members_counters WHERE id = ? LIMIT 1',
        'i',
        array($memberId),
        true
    );
    $remaining = is_array($counter) ? (int) $counter['c'] : 0;
    $banned = $partner !== null && mail_send_banned($memberId, $partnerId, $dbs['contacts']);
    $duplicate = false;
    if ($textMode && $partner !== null) {
        $last = mail_send_row(
            $memberId,
            'duplicate',
            mail_send_duplicate_sql($dbs['mail'], $senderTable),
            'iii',
            array($memberId, $memberId, $partnerId),
            true
        );
        $duplicate = is_array($last) && (string) $last['txt'] === $latin;
    }
    $count10 = mail_send_count($memberId, 'rate 10', mail_send_rate_sql(10), 'is', array($memberId, $now), true);
    $count24 = mail_send_count($memberId, 'rate 24', mail_send_rate_sql(24 * 60), 'is', array($memberId, $now), true);
    $paid = mail_send_count($memberId, 'paid', mail_send_paid_sql(), 'i', array($memberId), true);
    $gate = mail_send_gate(array(
        'sender_id' => $memberId,
        'partner_id' => $partnerId,
        'text_mode' => $textMode,
        'text_empty' => $textMode && trim($text) === '',
        'text_bytes' => strlen($latin),
        'sender_status' => $sender['status'] ?? '',
        'partner_found' => $partner !== null,
        'partner_status' => $partner['status'] ?? '',
        'subscription_time' => $senderProfile['subscription_time'],
        'remaining' => $remaining,
        'abcd' => get_abcd($memberId),
        'free_day' => mail_send_day_matches(MAIL_FREE_DAYS, $nowDt),
        'partner_vip_plus' => ($partnerProfile['pay_vipplus_mode'] ?? '') === 'yes',
        'has_photo' => $senderProfile['has_photo'],
        'now' => $now,
        'banned' => $banned,
        'duplicate' => $duplicate,
        'count_10' => $count10,
        'count_24' => $count24,
        'reg_days' => mail_send_reg_days($senderProfile['reg_time'], $now),
        'paid_rows' => $paid,
        'action_day' => mail_send_day_matches(MAIL_ACTION_DAYS, $nowDt),
        'exempt' => mail_send_id_exempt($memberId, MAIL_RATE_EXEMPT_USERS),
    ));
    if (!$gate['ok']) {
        if ($gate['error'] === 'rate_10min' || $gate['error'] === 'rate_24h') {
            $limit = $gate['error'] === 'rate_10min' ? $gate['limit_10'] : $gate['limit_24'];
            mail_send_rate_notice($memberId, $sender['email'] ?? '', (string) $gate['error'], $limit, $partnerId);
        }
        mail_send_error((string) $gate['error'], (int) $gate['status']);
    }

    $filename = '';
    $written = '';
    if ($photo !== null) {
        $stored = mail_send_write_photo($memberId, (string) $photo['tmp'], (string) $photo['hash'], (int) $photo['type'], (int) $photo['width'], (int) $photo['height']);
        if (isset($stored['error'])) {
            mail_send_error((string) $stored['error'], (int) $stored['status']);
        }
        $filename = (string) $stored['name'];
        $dir = rtrim((string) ATTACHE_DIR, "/\\");
        $written = $dir . DIRECTORY_SEPARATOR . $filename;
    }

    $isAi = !empty($input['is_ai']) ? 'yes' : 'no';
    $txt = $textMode ? $latin : '';
    $insertSql = mail_send_insert_sql($dbs['mail'], $partnerTable);
    $okPartner = mail_send_exec(
        $memberId,
        'insert partner',
        $insertSql,
        'siiissss',
        array($txt, $memberId, $partnerId, $partnerId, $now, $filename, $isAi, 'Unread'),
        false
    );
    if (!$okPartner) {
        if ($written !== '' && is_file($written)) {
            @unlink($written);
        }
        mail_send_fail($memberId, 'insert partner', db()->errno);
    }
    $partnerMailId = (int) db()->insert_id;
    $okSender = mail_send_exec(
        $memberId,
        'insert sender',
        mail_send_insert_sql($dbs['mail'], $senderTable),
        'siiissss',
        array($txt, $memberId, $partnerId, $memberId, $now, $filename, $isAi, 'Read'),
        false
    );
    if (!$okSender) {
        mail_send_exec(
            $memberId,
            'insert rollback',
            'DELETE FROM `' . $dbs['mail'] . '`.`' . $partnerTable . '` WHERE id = ? AND owner_id = ? LIMIT 1',
            'ii',
            array($partnerMailId, $partnerId),
            false
        );
        if ($written !== '' && is_file($written)) {
            @unlink($written);
        }
        mail_send_fail($memberId, 'insert sender', db()->errno);
    }
    $mailId = (int) db()->insert_id;

    $letter = messages_search_letter_type();
    mail_send_ensure_letter($memberId, $dbs['contacts'], $senderContacts, $memberId, $partnerId, $letter);
    mail_send_ensure_letter($memberId, $dbs['contacts'], 'contacts', $memberId, $partnerId, $letter);
    mail_send_ensure_letter($memberId, $dbs['contacts'], $partnerContacts, $partnerId, $memberId, $letter);
    mail_send_ensure_letter($memberId, $dbs['contacts'], 'contacts', $partnerId, $memberId, $letter);

    if ($partner !== null) {
        mail_send_recipient_mail($memberId, $partnerId, $partner, $partnerProfile, $sender['name'] ?? '', $dbs['logs'], $now, !$textMode);
    }
    mail_send_thread_push(
        $memberId,
        $partnerId,
        $sender['name'] ?? '',
        !$textMode,
        $now,
        ($partnerProfile['alert_push_mail'] ?? '') === 'yes'
    );

    if ($textMode && !empty($input['save_template'])) {
        mail_send_exec(
            $memberId,
            'template',
            'INSERT INTO `' . $dbs['mail'] . '`.`templates` (user_id, subject, txt, attachments, date_added, is_ai) VALUES (?, \'\', ?, \'\', NOW(), ?)',
            'iss',
            array($memberId, $latin, $isAi),
            false
        );
    }

    $chars = $textMode ? strlen($latin) : 0;
    mail_send_exec($memberId, 'mail_num', "UPDATE counters SET counter = counter + 1 WHERE name = 'mail_num'", '', array(), false);
    if ($chars > 0) {
        mail_send_exec($memberId, 'mail_chars', "UPDATE counters SET counter = counter + ? WHERE name = 'mail_chars'", 'i', array($chars), false);
        mail_send_exec(
            $memberId,
            'char counter',
            'UPDATE members_counters SET mail_char_counter = mail_char_counter + ? WHERE id = ?',
            'ii',
            array($chars, $memberId),
            false
        );
    }
    $left = $remaining;
    if ($gate['decrement']) {
        $left = mail_send_quota_remaining($memberId, $remaining);
        if ($left === 0 && $remaining > 0 && $sender !== null) {
            mail_send_quota_mail($memberId, $sender['email'], $sender['name']);
        }
    }
    $firstLetter = false;
    $firstToPartner = false;
    $partnerWrote = false;
    try {
        $firstLetter = !mail_send_letter_exists($memberId, 0);
        $firstToPartner = !mail_send_letter_exists($memberId, $partnerId);
        $partnerWrote = mail_send_letter_exists($partnerId, $memberId);
    } catch (Throwable $e) {
        app_log('ga4', 'letter lookup failed');
    }
    mail_send_exec(
        $memberId,
        'event',
        'INSERT INTO event_log (`who`, `whom`, `what`, `when`) VALUES (?, ?, \'levelet_ir\', ?)',
        'iis',
        array($memberId, $partnerId, $now),
        false
    );

    mail_send_maybe_spam($memberId, $partnerId, $dbs['mail'], $senderTable, $textMode, $prepared, $filename, $now);
    $urls = $filename === '' ? array() : messages_thread_attachment_urls($filename);
    $content = $filename === '' ? 'text' : 'photo';
    try {
        if (function_exists('ga4_track')) {
            ga4_track('message_sent', array('content' => $content), $memberId);
        }
        if ($firstLetter && function_exists('ga4_once_claim') && ga4_once_claim($memberId, 'first_message')) {
            ga4_track('first_message', array('content' => $content), $memberId);
        }
        if ($firstToPartner && $partnerWrote && function_exists('ga4_once_claim') && ga4_once_claim($memberId, 'conversation_started')) {
            ga4_track('conversation_started', array(), $memberId);
        }
    } catch (Throwable $e) {
        app_log('ga4', 'message failed');
    }
    mail_send_ok($mailId, $now, $left, $urls);
}

/** A küldő már írt-e. $whom 0: bárkinek. Hiba esetén igaz, hogy ne legyen hamis első levél. */
function mail_send_letter_exists(int $who, int $whom): bool
{
    try {
        return mail_send_letter_lookup($who, $whom);
    } catch (Throwable $e) {
        return true;
    }
}

function mail_send_letter_lookup(int $who, int $whom): bool
{
    if ($who < 1) {
        return true;
    }
    $sql = $whom > 0
        ? 'SELECT id FROM event_log WHERE who = ? AND whom = ? AND what = \'levelet_ir\' LIMIT 1'
        : 'SELECT id FROM event_log WHERE who = ? AND what = \'levelet_ir\' LIMIT 1';
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        return true;
    }
    if ($whom > 0) {
        $stmt->bind_param('ii', $who, $whom);
    } else {
        $stmt->bind_param('i', $who);
    }
    if (!$stmt->execute()) {
        $stmt->close();
        return true;
    }
    $id = 0;
    $stmt->bind_result($id);
    $found = $stmt->fetch();
    $stmt->close();
    return $found === true;
}

function mail_send_maybe_spam(
    int $memberId,
    int $partnerId,
    string $mailDb,
    string $senderTable,
    bool $textMode,
    string $prepared,
    string $filename,
    string $now
): void {
    $rows = mail_send_rows(
        $memberId,
        'spam history',
        mail_send_history_sql($mailDb, $senderTable),
        'iis',
        array($memberId, $memberId, $now)
    );
    if ($rows === false) {
        return;
    }
    $history = array();
    $ids = array($partnerId);
    foreach ($rows as $row) {
        $pid = (int) $row['recipient_id'];
        if ($pid < 1) {
            continue;
        }
        $ids[] = $pid;
        $history[] = array(
            'partner' => $pid,
            'text' => from_db_charset((string) $row['txt']),
            'file' => (string) $row['attachments'],
        );
    }
    $replied = mail_send_replied_set($memberId, $mailDb, $senderTable, $ids);
    if ($replied === false) {
        return;
    }
    $currentReplied = isset($replied[$partnerId]);
    $matched = array();
    if ($textMode) {
        $crowd = mail_send_spam_crowd($prepared, $partnerId, $currentReplied, array_map(static function (array $row) use ($replied): array {
            return array(
                'partner' => $row['partner'],
                'text' => $row['text'],
                'replied' => isset($replied[$row['partner']]),
            );
        }, $history));
        if ($crowd < MAIL_SEND_SPAM_MIN) {
            return;
        }
        $key = mail_send_spam_key($prepared);
        if ($key === null) {
            return;
        }
        if (!$currentReplied) {
            $matched[] = $partnerId;
        }
        foreach ($history as $row) {
            if (isset($replied[$row['partner']])) {
                continue;
            }
            $other = mail_send_spam_key($row['text']);
            if ($other !== null && mail_send_spam_same($key, $other)) {
                $matched[] = $row['partner'];
            }
        }
        $detail = 'Szöveg: ' . mail_send_h($prepared);
        $weak = mail_send_weak_hungarian($prepared);
    } else {
        $hash = mail_send_image_hash($filename);
        if ($hash === null) {
            return;
        }
        $crowd = mail_send_image_crowd($hash, $partnerId, $currentReplied, array_map(static function (array $row) use ($replied): array {
            return array(
                'partner' => $row['partner'],
                'file' => $row['file'],
                'replied' => isset($replied[$row['partner']]),
            );
        }, $history));
        if ($crowd < MAIL_SEND_SPAM_MIN) {
            return;
        }
        if (!$currentReplied) {
            $matched[] = $partnerId;
        }
        foreach ($history as $row) {
            if (isset($replied[$row['partner']])) {
                continue;
            }
            if (mail_send_image_hash($row['file']) === $hash) {
                $matched[] = $row['partner'];
            }
        }
        $url = messages_thread_attachment_urls($filename);
        $detail = 'Kép: ' . mail_send_h($url[0] ?? $filename);
        $weak = false;
    }
    $people = count(array_unique($matched));
    mail_send_spam_notify($memberId, $people, mail_send_vip_count($memberId, $matched), $detail, $weak, $now);
}
