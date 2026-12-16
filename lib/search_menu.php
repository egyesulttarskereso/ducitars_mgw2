<?php
/**
 * A Keresés menü: a tag mentett keresései és a legutóbbi keresés.
 * Egy olvasás a saved_searches táblából, a slave-ről. A type enumja
 * auto vagy hand. Élesben tagonként egy auto sor van. Ha mégis több
 * jön, a search_date és id szerint első marad. A vars nem megy ki.
 */

/**
 * A session member_id a kötés, típus i.
 */
function search_menu_sql(): string
{
    return "SELECT id, name, page, type
FROM saved_searches
WHERE member_id = ?
ORDER BY search_date DESC, id DESC";
}

/**
 * @param array<string, mixed> $row
 * @return array{id: int, name: string, page: int}
 */
function search_menu_item(array $row): array
{
    return array(
        'id' => (int) $row['id'],
        'name' => from_db_charset((string) ($row['name'] ?? '')),
        'page' => (int) $row['page'],
    );
}

/**
 * A sorok search_date és id szerint csökkenőek. Az első auto a previous.
 *
 * @param list<array<string, mixed>> $rows
 * @return array{success: true, previous: array{id: int, name: string, page: int}|null, saved: list<array{id: int, name: string, page: int}>}
 */
function search_menu_from_rows(array $rows): array
{
    $previous = null;
    $saved = array();
    foreach ($rows as $row) {
        $type = (string) ($row['type'] ?? '');
        if ($type === 'auto') {
            if ($previous === null) {
                $previous = search_menu_item($row);
            }
            continue;
        }
        if ($type === 'hand') {
            $saved[] = search_menu_item($row);
        }
    }

    return array(
        'success' => true,
        'previous' => $previous,
        'saved' => $saved,
    );
}

function search_menu_fail(int $memberId, string $step, int $errno): never
{
    app_log('search_menu', $step . ' member=' . $memberId . ' errno=' . $errno);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * @return array{success: true, previous: array{id: int, name: string, page: int}|null, saved: list<array{id: int, name: string, page: int}>}
 */
function search_menu_for_member(int $memberId): array
{
    $db = db(true);
    $stmt = $db->prepare(search_menu_sql());
    if ($stmt === false) {
        search_menu_fail($memberId, 'prepare', $db->errno);
    }
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        search_menu_fail($memberId, 'execute', $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        search_menu_fail($memberId, 'result', $errno);
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();

    return search_menu_from_rows($rows);
}
