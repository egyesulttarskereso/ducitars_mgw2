<?php
/**
 * Pár-kérdés olvasása és beküldése. A keret a do_parkerdes.php szabálya,
 * karácsonyi limit és beégetett kivétel nélkül. A jelszó nem változik
 * és nem kerül linkbe.
 */

require_once __DIR__ . '/system_mail.php';
require_once __DIR__ . '/messages_send.php';
require_once __DIR__ . '/badge_push.php';
require_once __DIR__ . '/profile.php';

const PAIR_QUIZ_SUBJECT = '###parkerdes### Új párkérdésed jött';

/**
 * @return array{error: string, status: int}|array{member_id: int, mail_id: int}
 */
function pair_quiz_parse(?array $json): array
{
    $bad = array('error' => 'bad_request', 'status' => 400);
    if (!is_array($json) || !array_key_exists('member_id', $json)) {
        return $bad;
    }
    $memberId = profile_parse_id($json['member_id']);
    if ($memberId === null) {
        return $bad;
    }
    $mailId = 0;
    if (array_key_exists('mail_id', $json) && $json['mail_id'] !== null && $json['mail_id'] !== '') {
        $mailId = profile_parse_id($json['mail_id']);
        if ($mailId === null) {
            return $bad;
        }
    }
    return array('member_id' => $memberId, 'mail_id' => $mailId);
}

/**
 * @return array{error: string, status: int}|array{member_id: int, answers: list<array{question_id: int, choice: int}>}
 */
function pair_quiz_parse_submit(?array $json): array
{
    $bad = array('error' => 'bad_request', 'status' => 400);
    if (!is_array($json) || !array_key_exists('member_id', $json) || !isset($json['answers'])) {
        return $bad;
    }
    $answersIn = $json['answers'];
    if (is_string($answersIn)) {
        $decoded = json_decode($answersIn, true);
        $answersIn = is_array($decoded) ? $decoded : null;
    }
    if (!is_array($answersIn)) {
        return $bad;
    }
    $memberId = profile_parse_id($json['member_id']);
    if ($memberId === null || count($answersIn) !== 5) {
        return $bad;
    }
    $answers = array();
    $seen = array();
    foreach ($answersIn as $row) {
        if (!is_array($row) || !array_key_exists('question_id', $row) || !array_key_exists('choice', $row)) {
            return $bad;
        }
        $questionId = profile_parse_id($row['question_id']);
        $choice = $row['choice'];
        if (is_string($choice) && preg_match('/^[1-4]$/', trim($choice)) === 1) {
            $choice = (int) trim($choice);
        }
        if ($questionId === null || !is_int($choice) || $choice < 1 || $choice > 4) {
            return $bad;
        }
        if (isset($seen[$questionId])) {
            return $bad;
        }
        $seen[$questionId] = true;
        $answers[] = array('question_id' => $questionId, 'choice' => $choice);
    }
    return array('member_id' => $memberId, 'answers' => $answers);
}

function pair_quiz_state(bool $mine, bool $theirs): string
{
    if ($mine && $theirs) {
        return 'complete';
    }
    if ($mine) {
        return 'waiting';
    }
    return 'form';
}

/**
 * Hétköznap 160 / 10 perc / 2 perc, hétvégén 200 / 30 perc / 2 perc.
 * A count > max az első tiltott darab, tehát a max+1. esemény még mehet.
 *
 * @return list<array{interval: string, max: int}>
 */
function pair_quiz_rate_limits(string $now): array
{
    $stamp = strtotime($now);
    $weekend = $stamp !== false && (int) date('N', $stamp) >= 6;
    if ($weekend) {
        return array(
            array('interval' => '1 DAY', 'max' => 200),
            array('interval' => '30 MINUTE', 'max' => 30),
            array('interval' => '2 MINUTE', 'max' => 2),
        );
    }
    return array(
        array('interval' => '1 DAY', 'max' => 160),
        array('interval' => '10 MINUTE', 'max' => 10),
        array('interval' => '2 MINUTE', 'max' => 2),
    );
}

function pair_quiz_over_limit(int $count, int $max): bool
{
    return $count > $max;
}

/**
 * @return array{ok: bool, error?: string, status?: int, decrement: bool}
 */
function pair_quiz_gate(
    int $senderId,
    int $partnerId,
    string $senderStatus,
    bool $partnerFound,
    string $partnerStatus,
    string $subscription,
    int $remaining,
    string $now,
    bool $partnerVipPlus,
    string $abcd,
    string $hasPhoto
): array {
    $fail = static function (string $error, int $status): array {
        return array('ok' => false, 'error' => $error, 'status' => $status, 'decrement' => false);
    };
    if ($senderId === $partnerId) {
        return $fail('self', 400);
    }
    if (!$partnerFound || ($partnerStatus !== 'active' && $partnerStatus !== 'hibernated')) {
        return $fail('partner_missing', 404);
    }
    if ($senderStatus !== 'active') {
        return $fail('sender_inactive', 403);
    }
    $zero = $subscription === '' || str_starts_with($subscription, '0000-00-00');
    $vip = profile_subscribed($subscription, $now);
    $fresh = !$vip && ($abcd === 'C' || $abcd === 'D') && $zero && $partnerVipPlus
        && $partnerId !== 100000 && $partnerId !== 100001;
    if ($fresh) {
        return $fail('account_too_fresh', 403);
    }
    $can = true;
    if ($zero && $remaining <= 0) {
        $can = false;
    } elseif (!$zero && !$vip && $remaining <= 0) {
        $can = false;
    }
    if (!$vip && ($abcd === 'C' || $abcd === 'D')) {
        $can = false;
    }
    if ($partnerVipPlus) {
        $can = true;
    }
    if (!$can) {
        return $fail('quota_empty', 403);
    }
    if ($hasPhoto !== 'yes' && !$vip && !$partnerVipPlus) {
        return $fail('photo_required', 403);
    }
    $decrement = !$vip && !$partnerVipPlus && $remaining > 0
        && $partnerId !== 100000
        && $partnerId !== 100001;
    return array('ok' => true, 'decrement' => $decrement);
}

/**
 * @param list<array{question_id: int, choice: int}> $mine
 * @param list<array{question_id: int, choice: int}> $theirs
 */
function pair_quiz_match_count(array $mine, array $theirs): int
{
    $byQuestion = array();
    foreach ($theirs as $row) {
        $byQuestion[$row['question_id']] = $row['choice'];
    }
    $matches = 0;
    foreach ($mine as $row) {
        if (isset($byQuestion[$row['question_id']]) && $byQuestion[$row['question_id']] === $row['choice']) {
            $matches++;
        }
    }
    return $matches;
}

/**
 * @param list<array{id: int, text: string, choices: list<string>}> $questions
 * @return array{success: bool, state: string, questions: list<array{id: int, text: string, choices: list<string>}>}
 */
function pair_quiz_form_payload(array $questions): array
{
    return array('success' => true, 'state' => 'form', 'questions' => $questions);
}

/**
 * @param list<array{id: int, text: string, choices: list<string>}> $questions
 * @param list<array{question_id: int, choice: int}> $answers
 * @return array{success: bool, state: string, answers: list<array<string, mixed>>}
 */
function pair_quiz_waiting_payload(array $questions, array $answers): array
{
    $choice = array();
    foreach ($answers as $row) {
        $choice[$row['question_id']] = $row['choice'];
    }
    $out = array();
    foreach ($questions as $question) {
        $out[] = array(
            'question_id' => $question['id'],
            'text' => $question['text'],
            'choices' => $question['choices'],
            'choice' => $choice[$question['id']] ?? null,
        );
    }
    return array('success' => true, 'state' => 'waiting', 'answers' => $out);
}

/**
 * @param list<array{id: int, text: string, choices: list<string>}> $questions
 * @param list<array{question_id: int, choice: int}> $mine
 * @param list<array{question_id: int, choice: int}> $theirs
 * @return array{success: bool, state: string, matches: int, answers: list<array<string, mixed>>}
 */
function pair_quiz_complete_payload(array $questions, array $mine, array $theirs): array
{
    $mineBy = array();
    foreach ($mine as $row) {
        $mineBy[$row['question_id']] = $row['choice'];
    }
    $theirBy = array();
    foreach ($theirs as $row) {
        $theirBy[$row['question_id']] = $row['choice'];
    }
    $out = array();
    foreach ($questions as $question) {
        $myChoice = $mineBy[$question['id']] ?? null;
        $theirChoice = $theirBy[$question['id']] ?? null;
        $out[] = array(
            'question_id' => $question['id'],
            'text' => $question['text'],
            'choices' => $question['choices'],
            'mine' => $myChoice,
            'theirs' => $theirChoice,
            'match' => $myChoice !== null && $myChoice === $theirChoice,
        );
    }
    return array(
        'success' => true,
        'state' => 'complete',
        'matches' => pair_quiz_match_count($mine, $theirs),
        'answers' => $out,
    );
}

/**
 * @param array{member_id: int, mail_id: int} $parsed
 */
function pair_quiz_deliver(int $viewerId, array $parsed): void
{
    $partnerId = $parsed['member_id'];
    if ($viewerId === $partnerId) {
        json_response(array('success' => false, 'error' => 'self'), 400);
    }
    $partner = pair_quiz_partner($partnerId);
    if ($partner === null) {
        json_response(array('success' => false, 'error' => 'partner_missing'), 404);
    }
    if ($parsed['mail_id'] > 0) {
        pair_quiz_mark_read($viewerId, $parsed['mail_id']);
    }
    $mine = pair_quiz_answers($viewerId, $partnerId);
    $theirs = pair_quiz_answers($partnerId, $viewerId);
    $state = pair_quiz_state($mine !== array(), $theirs !== array());
    if ($state === 'form') {
        $questions = $theirs === array()
            ? pair_quiz_random_questions()
            : pair_quiz_questions_for(pair_quiz_ids($theirs));
        json_response(pair_quiz_form_payload($questions));
    }
    if ($state === 'waiting') {
        json_response(pair_quiz_waiting_payload(pair_quiz_questions_for(pair_quiz_ids($mine)), $mine));
    }
    json_response(pair_quiz_complete_payload(pair_quiz_questions_for(pair_quiz_ids($mine)), $mine, $theirs));
}

/**
 * @param array{member_id: int, answers: list<array{question_id: int, choice: int}>} $parsed
 */
function pair_quiz_submit(int $senderId, array $parsed): void
{
    $partnerId = $parsed['member_id'];
    $answers = $parsed['answers'];
    $now = date('Y-m-d H:i:s');
    if ($senderId === $partnerId) {
        json_response(array('success' => false, 'error' => 'self'), 400);
    }
    $partner = pair_quiz_partner($partnerId);
    if ($partner === null) {
        json_response(array('success' => false, 'error' => 'partner_missing'), 404);
    }
    $existing = pair_quiz_answers($senderId, $partnerId);
    if ($existing !== array()) {
        json_response(array('success' => false, 'error' => 'already_filled'), 409);
    }
    $sender = pair_quiz_sender($senderId);
    $gate = pair_quiz_gate(
        $senderId,
        $partnerId,
        $sender === null ? '' : (string) $sender['status'],
        $partner !== null,
        $partner === null ? '' : (string) $partner['status'],
        $sender === null ? '' : (string) $sender['subscription_time'],
        $sender === null ? 0 : (int) $sender['remaining'],
        $now,
        $partner !== null && (string) $partner['pay_vipplus_mode'] === 'yes',
        $sender === null ? '' : (string) $sender['abcd'],
        $sender === null ? 'no' : (string) $sender['has_photo']
    );
    if (!$gate['ok']) {
        json_response(array('success' => false, 'error' => $gate['error']), (int) $gate['status']);
    }
    $theirs = pair_quiz_answers($partnerId, $senderId);
    $reply = $theirs !== array();
    if ($reply) {
        $expected = pair_quiz_ids($theirs);
        $got = pair_quiz_ids($answers);
        sort($expected);
        sort($got);
        if ($expected !== $got) {
            json_response(array('success' => false, 'error' => 'bad_request'), 400);
        }
    } elseif (!pair_quiz_questions_exist(pair_quiz_ids($answers))) {
        json_response(array('success' => false, 'error' => 'bad_request'), 400);
    }
    if (pair_quiz_rate_blocked($senderId, $now)) {
        app_log('pair_quiz', 'rate member=' . $senderId);
        json_response(array('success' => false, 'error' => 'rate_limit'), 429);
    }
    $thread = $reply ? pair_quiz_thread($theirs) : bin2hex(random_bytes(16));
    foreach ($answers as $row) {
        system_mail_exec(
            'pair_quiz_submit',
            'answer',
            'INSERT INTO parkerdes_valaszok (kitolto_userid, cel_userid, kerdesid, valasz, mail_thread_id, datum)
                VALUES (?, ?, ?, ?, ?, ?)',
            'iiiiss',
            array($senderId, $partnerId, $row['question_id'], $row['choice'], $thread, $now)
        );
    }
    pair_quiz_store_mail($senderId, $partnerId, $thread, $now);
    if (!$reply) {
        system_mail_exec(
            'pair_quiz_submit',
            'event',
            'INSERT INTO event_log (`who`, `whom`, `what`, `when`) VALUES (?, ?, \'parkerdest_ir\', ?)',
            'iis',
            array($senderId, $partnerId, $now)
        );
    }
    if ($gate['decrement']) {
        system_mail_exec(
            'pair_quiz_submit',
            'quota',
            'UPDATE members_counters SET subscription_remaining_mails = subscription_remaining_mails - 1 WHERE id = ? AND subscription_remaining_mails > 0',
            'i',
            array($senderId)
        );
        $left = system_mail_one(
            'pair_quiz_submit',
            'remaining',
            'SELECT subscription_remaining_mails AS c FROM members_counters WHERE id = ? LIMIT 1',
            'i',
            array($senderId)
        );
        if ($left !== null && (int) $left['c'] === 0 && $sender !== null) {
            mail_send_quota_mail($senderId, (string) $sender['email'], (string) $sender['name']);
        }
    }
    $matches = $reply ? pair_quiz_match_count($answers, $theirs) : null;
    pair_quiz_notify($senderId, $partnerId, $sender, $partner, $reply, $matches);
    json_response(array('success' => true, 'replied' => $reply, 'matches' => $matches));
}

/**
 * @return array<string, mixed>|null
 */
function pair_quiz_sender(int $senderId): ?array
{
    return system_mail_one(
        'pair_quiz_submit',
        'sender',
        'SELECT m.status AS status, m.name AS name, m.email AS email,
            md.subscription_time AS subscription_time, md.abcd AS abcd, md.has_photo AS has_photo,
            mc.subscription_remaining_mails AS remaining
            FROM members m
            JOIN members_datas md ON m.id = md.id
            LEFT JOIN members_counters mc ON m.id = mc.id
            WHERE m.id = ? LIMIT 1',
        'i',
        array($senderId)
    );
}

/**
 * @return array<string, mixed>|null
 */
function pair_quiz_partner(int $partnerId): ?array
{
    $status = system_mail_one(
        'pair_quiz',
        'partner status',
        'SELECT status, name, email, referrer FROM members WHERE id = ? LIMIT 1',
        'i',
        array($partnerId)
    );
    if ($status === null) {
        return null;
    }
    $table = pair_quiz_datas_table((string) $status['status']);
    if ($table === null) {
        return null;
    }
    $row = system_mail_one(
        'pair_quiz',
        'partner datas',
        'SELECT pay_vipplus_mode, alert_mail, alert_push_mail
            FROM ' . $table . ' WHERE id = ? LIMIT 1',
        'i',
        array($partnerId)
    );
    if ($row === null) {
        return null;
    }
    return array(
        'status' => (string) $status['status'],
        'name' => (string) $status['name'],
        'email' => (string) $status['email'],
        'referrer' => (string) $status['referrer'],
        'pay_vipplus_mode' => (string) $row['pay_vipplus_mode'],
        'alert_mail' => (string) $row['alert_mail'],
        'alert_push_mail' => (string) $row['alert_push_mail'],
    );
}

function pair_quiz_datas_table(string $status): ?string
{
    if ($status === 'active') {
        return 'members_datas';
    }
    if ($status === 'hibernated') {
        return 'members_datas_hibernated';
    }
    return null;
}

/**
 * @return list<array{question_id: int, choice: int, thread: string}>
 */
function pair_quiz_answers(int $fromId, int $toId): array
{
    $rows = system_mail_rows(
        'pair_quiz',
        'answers',
        'SELECT kerdesid, valasz, mail_thread_id FROM parkerdes_valaszok
            WHERE kitolto_userid = ? AND cel_userid = ? ORDER BY id',
        'ii',
        array($fromId, $toId)
    );
    $out = array();
    foreach ($rows as $row) {
        $out[] = array(
            'question_id' => (int) $row['kerdesid'],
            'choice' => (int) $row['valasz'],
            'thread' => (string) $row['mail_thread_id'],
        );
    }
    return $out;
}

/**
 * @param list<array{question_id: int, choice: int, thread?: string}> $rows
 * @return list<int>
 */
function pair_quiz_ids(array $rows): array
{
    $ids = array();
    foreach ($rows as $row) {
        $ids[] = $row['question_id'];
    }
    return $ids;
}

/**
 * @param list<array{question_id: int, choice: int, thread?: string}> $rows
 */
function pair_quiz_thread(array $rows): string
{
    foreach ($rows as $row) {
        if (isset($row['thread']) && $row['thread'] !== '') {
            return $row['thread'];
        }
    }
    return bin2hex(random_bytes(16));
}

/**
 * Új kitöltés: a beküldött öt azonosító mind active=yes. A már kitöltött
 * ív kérdéseit a pair_quiz_questions_for kéri, active nélkül.
 *
 * @param list<int> $ids
 */
function pair_quiz_questions_exist(array $ids): bool
{
    if (count($ids) !== 5) {
        return false;
    }
    $rows = pair_quiz_question_rows($ids, true);
    return count($rows) === 5;
}

/**
 * @param list<int> $ids
 * @return list<array{id: int, text: string, choices: list<string>}>
 */
function pair_quiz_questions_for(array $ids): array
{
    if ($ids === array()) {
        return array();
    }
    $byId = array();
    foreach (pair_quiz_question_rows($ids) as $row) {
        $byId[(int) $row['id']] = pair_quiz_question_text($row);
    }
    $out = array();
    foreach ($ids as $id) {
        if (isset($byId[$id])) {
            $out[] = $byId[$id];
        }
    }
    return $out;
}

/**
 * @return list<array{id: int, text: string, choices: list<string>}>
 */
function pair_quiz_random_questions(): array
{
    $rows = system_mail_rows(
        'pair_quiz',
        'random',
        pair_quiz_random_sql(),
        '',
        array()
    );
    $out = array();
    foreach ($rows as $row) {
        $out[] = pair_quiz_question_text($row);
    }
    return $out;
}

/**
 * @param list<int> $ids
 * @return list<array<string, mixed>>
 */
function pair_quiz_question_rows(array $ids, bool $activeOnly = false): array
{
    return system_mail_rows(
        'pair_quiz',
        'questions',
        pair_quiz_question_sql(count($ids), $activeOnly),
        str_repeat('i', count($ids)),
        $ids
    );
}

function pair_quiz_random_sql(): string
{
    return 'SELECT id, kerdes, v1, v2, v3, v4 FROM parkerdes_kerdesek WHERE active = \'yes\' ORDER BY RAND() LIMIT 5';
}

function pair_quiz_question_sql(int $count, bool $activeOnly): string
{
    $placeholders = implode(',', array_fill(0, $count, '?'));
    $sql = 'SELECT id, kerdes, v1, v2, v3, v4 FROM parkerdes_kerdesek WHERE id IN (' . $placeholders . ')';
    if ($activeOnly) {
        $sql .= ' AND active = \'yes\'';
    }
    return $sql;
}

/**
 * @param array<string, mixed> $row
 * @return array{id: int, text: string, choices: list<string>}
 */
function pair_quiz_question_text(array $row): array
{
    return array(
        'id' => (int) $row['id'],
        'text' => profile_plain(profile_utf((string) $row['kerdes'])),
        'choices' => array(
            profile_plain(profile_utf((string) $row['v1'])),
            profile_plain(profile_utf((string) $row['v2'])),
            profile_plain(profile_utf((string) $row['v3'])),
            profile_plain(profile_utf((string) $row['v4'])),
        ),
    );
}

function pair_quiz_mark_read(int $viewerId, int $mailId): void
{
    $dbName = shard_safe_db_name((string) DB_MAIL_DBNAME);
    $table = shard_mail_table($viewerId);
    if ($dbName === null || $table === null) {
        system_mail_fail('pair_quiz', 'mail shard');
    }
    system_mail_exec(
        'pair_quiz',
        'mark read',
        'UPDATE `' . $dbName . '`.`' . $table . '` SET status = \'Read\' WHERE id = ? AND owner_id = ?',
        'ii',
        array($mailId, $viewerId)
    );
}

function pair_quiz_store_mail(int $senderId, int $partnerId, string $thread, string $now): void
{
    $mailDb = shard_safe_db_name((string) DB_MAIL_DBNAME);
    $senderTable = shard_mail_table($senderId);
    $partnerTable = shard_mail_table($partnerId);
    if ($mailDb === null || $senderTable === null || $partnerTable === null) {
        system_mail_fail('pair_quiz_submit', 'mail shard');
    }
    system_mail_insert(
        'pair_quiz_submit',
        $mailDb,
        $partnerTable,
        $senderId,
        $partnerId,
        $partnerId,
        PAIR_QUIZ_SUBJECT,
        'Bejövő',
        $thread,
        $now
    );
    system_mail_insert(
        'pair_quiz_submit',
        $mailDb,
        $senderTable,
        $senderId,
        $partnerId,
        $senderId,
        PAIR_QUIZ_SUBJECT,
        'Kimenő',
        $thread,
        $now
    );
    system_mail_link_pair('pair_quiz_submit', $senderId, $partnerId);
}

function pair_quiz_rate_blocked(int $senderId, string $now): bool
{
    foreach (pair_quiz_rate_limits($now) as $limit) {
        $row = system_mail_one(
            'pair_quiz_submit',
            'rate',
            'SELECT COUNT(id) AS c FROM event_log
                WHERE `who` = ? AND `what` = \'parkerdest_ir\' AND `when` > DATE_SUB(?, INTERVAL ' . $limit['interval'] . ')',
            'is',
            array($senderId, $now)
        );
        $count = $row === null ? 0 : (int) $row['c'];
        if (pair_quiz_over_limit($count, $limit['max'])) {
            return true;
        }
    }
    return false;
}

/**
 * A látható párkérdés-push címe és törzse. A cím a küldő neve.
 *
 * @return array{0: string, 1: string}
 */
function pair_quiz_push_copy(string $senderName, bool $reply): array
{
    $name = trim($senderName);
    if ($name === '') {
        $name = 'Valaki';
    }
    $body = $reply ? 'Megválaszolta a Pár-kérdésedet.' : 'Pár-kérdést küldött neked.';
    return array($name, $body);
}

/**
 * @param array<string, mixed>|null $sender
 * @param array<string, mixed>|null $partner
 */
function pair_quiz_notify(int $senderId, int $partnerId, ?array $sender, ?array $partner, bool $reply, ?int $matches): void
{
    if ($partner === null || $sender === null) {
        return;
    }
    $name = trim(profile_plain(from_db_charset((string) $sender['name'])));
    if ($name === '') {
        $name = 'Valaki';
    }
    $brand = mail_send_brand((string) $partner['referrer']);
    $url = rtrim($brand['url'], '/') . '/uzeneteim/' . $senderId;
    if ((string) $partner['alert_mail'] === 'yes' && (string) $partner['email'] !== '') {
        $partnerName = trim(from_db_charset((string) $partner['name']));
        if ($reply) {
            $line = mail_send_h($name) . ' megválaszolta a párkérdésedet. Egyező válaszok: ' . (int) $matches . '.';
        } else {
            $line = mail_send_h($name) . ' párkérdést küldött neked.';
        }
        $body = 'Kedves ' . mail_send_h($partnerName) . '!<br><br>'
            . $line . '<br><br><a href="' . mail_send_h($url) . '">Direkt link a levelekhez</a><br><br>'
            . 'Üdvözlettel:<br>' . mail_send_h($brand['title']);
        if (!send_site_mail((string) $partner['email'], $brand['title'] . ' - Párkérdés', $body, $brand['skin'] === 'ducitars')) {
            app_log('pair_quiz_submit', 'alert mail fail member=' . $senderId);
        }
    }
    if ($reply && (string) $sender['email'] !== '') {
        $senderName = trim(from_db_charset((string) $sender['name']));
        $body = 'Szia ' . mail_send_h($senderName) . '!<br><br>A párkérdésre ' . (int) $matches
            . ' egyező válasz született.<br><br>'
            . '<a href="' . mail_send_h($url) . '">Direkt link a levelekhez</a>';
        if (!send_site_mail((string) $sender['email'], 'Párkérdés eredménye', $body, false)) {
            app_log('pair_quiz_submit', 'result mail fail member=' . $senderId);
        }
    }
    $push = pair_quiz_push_copy($name, $reply);
    if ((string) $partner['alert_push_mail'] === 'yes') {
        badge_push_thread($partnerId, $senderId, true, $push[0], $push[1]);
    } else {
        badge_push_thread($partnerId, $senderId, false);
    }
    badge_push_deliver($partnerId, '/menu', false, '', '');
}
