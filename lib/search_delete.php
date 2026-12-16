<?php
/**
 * Mentett keresés törlése. A session tag saját hand sora. Az auto
 * (legutóbbi keresés) nem törölhető. Írás a masteren. A 0 találat
 * 404, a kliens nem tudja meg, hogy a sor másé vagy nincs.
 */

function search_delete_fail(int $memberId, string $step, int $errno): never
{
    app_log('search_delete', $step . ' member=' . $memberId . ' errno=' . $errno);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * A php://input JSON id mezője, különben a $_POST azonos kulcsa.
 * Érvénytelen JSON: 400. Hiányzó mező: null.
 */
function search_delete_request_id(): mixed
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || array_is_list($decoded)) {
            json_response(array('success' => false, 'error' => 'Érvénytelen kérés'), 400);
        }
        return array_key_exists('id', $decoded) ? $decoded['id'] : null;
    }
    if (is_array($_POST) && array_key_exists('id', $_POST)) {
        return $_POST['id'];
    }
    return null;
}

/** Pozitív egész, legfeljebb 10 számjegy. A 0, a vezető nulla és a tört hibás. */
function search_delete_parse_id(mixed $value): ?int
{
    if (is_int($value)) {
        $text = (string) $value;
    } elseif (is_string($value)) {
        $text = trim($value);
    } else {
        return null;
    }
    if (preg_match('/^[1-9][0-9]{0,9}$/', $text) !== 1) {
        return null;
    }
    $id = (int) $text;
    if ($id < 1) {
        return null;
    }
    return $id;
}

function search_delete_sql(): string
{
    return "DELETE FROM saved_searches WHERE member_id = ? AND id = ? AND type = 'hand'";
}

function search_delete_run(int $memberId, int $id): void
{
    $db = db();
    $stmt = $db->prepare(search_delete_sql());
    if ($stmt === false) {
        search_delete_fail($memberId, 'prepare', (int) $db->errno);
    }
    $stmt->bind_param('ii', $memberId, $id);
    if (!$stmt->execute()) {
        $errno = (int) $stmt->errno;
        $stmt->close();
        search_delete_fail($memberId, 'execute', $errno);
    }
    $affected = (int) $stmt->affected_rows;
    $stmt->close();
    if ($affected !== 1) {
        json_response(array('success' => false, 'error' => 'saved_search_invalid'), 404);
    }
    json_response(array('success' => true));
}
