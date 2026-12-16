<?php
/**
 * Személyiségteszt a ps_test táblán. A kiértékelés a legacy
 * ps_test.inc.php subpage=6 hurkai: 7-es blokk, a válasz a vagy b.
 * EI a 1. kérdés, SN a 2–3., TF a 4–5., JP a 6–7. Döntetlennél
 * a kliens betűje kerül a t1–t4 mezőbe. A tipus a négy betű.
 * Kész teszt: mind a négy betű ki van töltve. A részleges sor
 * nem kész, és a beküldés csak kész típusnál ír.
 */

require_once __DIR__ . '/personality_match.php';

/**
 * @return array<string, array{a: string, b: string, column: string, offsets: list<int>}>
 */
function personality_test_dimensions(): array
{
    return array(
        'EI' => array('a' => 'E', 'b' => 'I', 'column' => 't1', 'offsets' => array(1)),
        'SN' => array('a' => 'S', 'b' => 'N', 'column' => 't2', 'offsets' => array(2, 3)),
        'TF' => array('a' => 'T', 'b' => 'F', 'column' => 't3', 'offsets' => array(4, 5)),
        'JP' => array('a' => 'J', 'b' => 'P', 'column' => 't4', 'offsets' => array(6, 7)),
    );
}

/**
 * @return array<string, list<int>>
 */
function personality_test_question_ids(): array
{
    $out = array();
    foreach (personality_test_dimensions() as $dim => $meta) {
        $ids = array();
        for ($block = 0; $block < 10; $block++) {
            foreach ($meta['offsets'] as $offset) {
                $ids[] = ($block * 7) + $offset;
            }
        }
        $out[$dim] = $ids;
    }
    return $out;
}

/**
 * @param array<int, string> $answers
 * @return array<string, array{a: int, b: int}>
 */
function personality_test_scores(array $answers): array
{
    $scores = array();
    foreach (personality_test_question_ids() as $dim => $ids) {
        $countA = 0;
        $countB = 0;
        foreach ($ids as $id) {
            if (($answers[$id] ?? '') === 'a') {
                $countA++;
            } elseif (($answers[$id] ?? '') === 'b') {
                $countB++;
            }
        }
        $scores[$dim] = array('a' => $countA, 'b' => $countB);
    }
    return $scores;
}

/**
 * @param mixed $raw
 * @return array<int, string>|null
 */
function personality_test_answers(mixed $raw): ?array
{
    if (is_string($raw)) {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }
        $raw = $decoded;
    }
    if (!is_array($raw) || count($raw) !== 70) {
        return null;
    }
    $out = array();
    if (array_is_list($raw)) {
        foreach ($raw as $index => $value) {
            if ($value !== 'a' && $value !== 'b') {
                return null;
            }
            $out[$index + 1] = $value;
        }
        return $out;
    }
    for ($id = 1; $id <= 70; $id++) {
        if (!array_key_exists($id, $raw)) {
            return null;
        }
        $value = $raw[$id];
        if ($value !== 'a' && $value !== 'b') {
            return null;
        }
        $out[$id] = $value;
    }
    return $out;
}

/**
 * @param array<string, mixed>|null $json
 * @return array{error: string, status: int}|array{answers: array<int, string>, ties: array<string, string>}
 */
function personality_test_parse_submit(?array $json): array
{
    $bad = array('error' => 'bad_request', 'status' => 400);
    if (!is_array($json) || !array_key_exists('answers', $json)) {
        return $bad;
    }
    $answers = personality_test_answers($json['answers']);
    if ($answers === null) {
        return $bad;
    }
    $ties = array();
    if (array_key_exists('ties', $json) && $json['ties'] !== null && $json['ties'] !== '') {
        $raw = $json['ties'];
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return $bad;
            }
            $raw = $decoded;
        }
        if (!is_array($raw) || array_is_list($raw)) {
            return $bad;
        }
        $dims = personality_test_dimensions();
        foreach ($raw as $dim => $letter) {
            if (!is_string($dim) || !isset($dims[$dim]) || !is_string($letter)) {
                return $bad;
            }
            $letter = strtoupper(trim($letter));
            if ($letter !== $dims[$dim]['a'] && $letter !== $dims[$dim]['b']) {
                return $bad;
            }
            $ties[$dim] = $letter;
        }
    }
    return array('answers' => $answers, 'ties' => $ties);
}

/**
 * @param array<int, string> $answers
 * @param array<string, string> $ties
 * @return array{letters: array<string, string>, needs_tie: list<string>, type: string|null, completed: bool}
 */
function personality_test_resolve(array $answers, array $ties): array
{
    $letters = array('t1' => '', 't2' => '', 't3' => '', 't4' => '');
    $needs = array();
    $dims = personality_test_dimensions();
    foreach (personality_test_scores($answers) as $dim => $score) {
        $meta = $dims[$dim];
        if ($score['a'] === $score['b']) {
            $pick = $ties[$dim] ?? '';
            if ($pick !== $meta['a'] && $pick !== $meta['b']) {
                $needs[] = $dim;
            } else {
                $letters[$meta['column']] = $pick;
            }
        } else {
            $letters[$meta['column']] = $score['a'] > $score['b'] ? $meta['a'] : $meta['b'];
        }
    }
    $type = $letters['t1'] . $letters['t2'] . $letters['t3'] . $letters['t4'];
    $code = $needs === array() ? personality_code($type) : null;
    return array(
        'letters' => $letters,
        'needs_tie' => $needs,
        'type' => $code,
        'completed' => $code !== null,
    );
}

/**
 * @param array<string, mixed>|null $row
 * @return array{completed: bool, type: string|null, answers: array<string, string>|stdClass}
 */
function personality_test_public(?array $row): array
{
    $answers = array();
    $type = null;
    if (is_array($row)) {
        $raw = '';
        foreach (array('t1', 't2', 't3', 't4') as $column) {
            $raw .= strtoupper(trim((string) ($row[$column] ?? '')));
        }
        $type = personality_code($raw);
        for ($id = 1; $id <= 70; $id++) {
            $value = strtolower(trim((string) ($row['kerd_' . $id] ?? '')));
            if ($value === 'a' || $value === 'b') {
                $answers[(string) $id] = $value;
            }
        }
    }
    return array(
        'completed' => $type !== null,
        'type' => $type,
        'answers' => $answers === array() ? new stdClass() : $answers,
    );
}

function personality_test_select_sql(): string
{
    $columns = array('id', 't1', 't2', 't3', 't4', 'tipus');
    for ($id = 1; $id <= 70; $id++) {
        $columns[] = 'kerd_' . $id;
    }
    return 'SELECT ' . implode(', ', $columns) . ' FROM ps_test WHERE member_id = ? ORDER BY id DESC LIMIT 1';
}

function personality_test_update_sql(): string
{
    $sets = array();
    for ($id = 1; $id <= 70; $id++) {
        $sets[] = 'kerd_' . $id . ' = ?';
    }
    $sets[] = 't1 = ?';
    $sets[] = 't2 = ?';
    $sets[] = 't3 = ?';
    $sets[] = 't4 = ?';
    $sets[] = 'tipus = ?';
    $sets[] = 'testdate = NOW()';
    return 'UPDATE ps_test SET ' . implode(', ', $sets) . ' WHERE member_id = ?';
}

function personality_test_insert_sql(): string
{
    $columns = array('member_id', 't1', 't2', 't3', 't4', 'tipus');
    $marks = array('?', '?', '?', '?', '?', '?');
    for ($id = 1; $id <= 70; $id++) {
        $columns[] = 'kerd_' . $id;
        $marks[] = '?';
    }
    return 'INSERT INTO ps_test (' . implode(', ', $columns) . ', testdate) VALUES (' . implode(', ', $marks) . ', NOW())';
}

function personality_test_delete_sql(): string
{
    return 'DELETE FROM ps_test WHERE member_id = ?';
}

/**
 * @param array<int, string> $answers
 * @param array<string, string> $letters
 * @return array{types: string, values: list<int|string>}
 */
function personality_test_update_bind(int $memberId, array $answers, array $letters, string $type): array
{
    $values = array();
    for ($id = 1; $id <= 70; $id++) {
        $values[] = $answers[$id];
    }
    $values[] = $letters['t1'];
    $values[] = $letters['t2'];
    $values[] = $letters['t3'];
    $values[] = $letters['t4'];
    $values[] = $type;
    $values[] = $memberId;
    return array('types' => str_repeat('s', 75) . 'i', 'values' => $values);
}

/**
 * @param array<int, string> $answers
 * @param array<string, string> $letters
 * @return array{types: string, values: list<int|string>}
 */
function personality_test_insert_bind(int $memberId, array $answers, array $letters, string $type): array
{
    $values = array($memberId, $letters['t1'], $letters['t2'], $letters['t3'], $letters['t4'], $type);
    for ($id = 1; $id <= 70; $id++) {
        $values[] = $answers[$id];
    }
    return array('types' => 'i' . str_repeat('s', 75), 'values' => $values);
}

function personality_test_remember(string $type): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    if (!isset($_SESSION['sess_member_all_data']) || !is_array($_SESSION['sess_member_all_data'])) {
        return;
    }
    $_SESSION['sess_member_all_data']['ps'] = $type;
}

function personality_test_fail(string $channel, string $step, int $errno = 0): never
{
    app_log($channel, $step . ($errno !== 0 ? ' errno=' . $errno : ''));
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * @param list<int|string> $values
 */
function personality_test_bind(mysqli_stmt $stmt, string $types, array $values): bool
{
    $bind = array($types);
    foreach ($values as $index => $value) {
        $bind[] = &$values[$index];
    }
    return call_user_func_array(array($stmt, 'bind_param'), $bind);
}

function personality_test_stmt(string $channel, string $sql, string $types, array $values): mysqli_stmt
{
    $db = db();
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        personality_test_fail($channel, 'prepare', (int) $db->errno);
    }
    if ($types !== '' && !personality_test_bind($stmt, $types, $values)) {
        $errno = (int) $stmt->errno;
        $stmt->close();
        personality_test_fail($channel, 'bind', $errno);
    }
    if (!$stmt->execute()) {
        $errno = (int) $stmt->errno;
        $stmt->close();
        personality_test_fail($channel, 'exec', $errno);
    }
    return $stmt;
}

/**
 * @return array<string, mixed>|null
 */
function personality_test_fetch(string $channel, int $memberId): ?array
{
    $stmt = personality_test_stmt($channel, personality_test_select_sql(), 'i', array($memberId));
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return is_array($row) ? $row : null;
}

/**
 * @return array<string, mixed>
 */
function personality_test_body(): array
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && $raw !== '') {
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            json_response(array('success' => false, 'error' => 'bad_request'), 400);
        }
        return $json;
    }
    return is_array($_POST) ? $_POST : array();
}

function personality_test_deliver(int $memberId): never
{
    $row = personality_test_fetch('personality_test', $memberId);
    json_response(array_merge(array('success' => true), personality_test_public($row)));
}

/**
 * @param array{answers: array<int, string>, ties: array<string, string>} $parsed
 */
function personality_test_submit(int $memberId, array $parsed): never
{
    $resolved = personality_test_resolve($parsed['answers'], $parsed['ties']);
    if (!$resolved['completed'] || $resolved['type'] === null) {
        json_response(array(
            'success' => true,
            'completed' => false,
            'type' => null,
            'needs_tie' => $resolved['needs_tie'],
        ));
    }
    $type = $resolved['type'];
    $existing = personality_test_fetch('personality_test_submit', $memberId);
    if ($existing === null) {
        $bind = personality_test_insert_bind($memberId, $parsed['answers'], $resolved['letters'], $type);
        $stmt = personality_test_stmt('personality_test_submit', personality_test_insert_sql(), $bind['types'], $bind['values']);
    } else {
        $bind = personality_test_update_bind($memberId, $parsed['answers'], $resolved['letters'], $type);
        $stmt = personality_test_stmt('personality_test_submit', personality_test_update_sql(), $bind['types'], $bind['values']);
    }
    $stmt->close();
    personality_test_remember($type);
    json_response(array(
        'success' => true,
        'completed' => true,
        'type' => $type,
        'needs_tie' => array(),
    ));
}

function personality_test_reset(int $memberId): never
{
    $stmt = personality_test_stmt('personality_test_reset', personality_test_delete_sql(), 'i', array($memberId));
    $stmt->close();
    personality_test_remember('');
    json_response(array(
        'success' => true,
        'completed' => false,
        'type' => null,
    ));
}
