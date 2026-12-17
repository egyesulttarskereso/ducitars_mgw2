<?php
/**
 * A bejelentkezett tag levélsablonjai.
 * A sorrend id szerint csökkenő: a date_added-en nincs index.
 * A subject legacy, nem megy ki. Minden olvasás a masteren megy.
 * A slave késése elrejtené a frissen mentett sablont.
 */

require_once __DIR__ . '/messages_thread.php';

/**
 * A $mailDb már ellenőrzött azonosító. Kötés: a session user_id, típus i.
 */
function message_templates_sql(string $mailDb): string
{
    $table = '`' . $mailDb . '`.`templates`';
    return "SELECT
    id,
    txt,
    attachments,
    is_ai
FROM {$table}
WHERE user_id = ?
ORDER BY id DESC";
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function message_templates_row(array $row): array
{
    $text = $row['txt'] ?? '';
    $attachments = $row['attachments'] ?? '';
    return array(
        'id' => (int) $row['id'],
        'text' => mail_text_plain((string) $text),
        'attachments' => messages_thread_attachment_urls((string) $attachments),
        'is_ai' => (string) ($row['is_ai'] ?? 'no') === 'yes',
    );
}

function message_templates_fail(int $memberId, string $step, int $errno): never
{
    app_log('message_templates', $step . ' member=' . $memberId . ' errno=' . $errno);
    json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
}

/**
 * @return array{success: true, results: list<array<string, mixed>>}
 */
function message_templates_for_member(int $memberId): array
{
    $mailDb = defined('DB_MAIL_DBNAME') ? shard_safe_db_name((string) DB_MAIL_DBNAME) : null;
    if ($mailDb === null) {
        app_log('message_templates', 'db member=' . $memberId);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }

    $db = db();
    $sql = message_templates_sql($mailDb);
    $stmt = $db->prepare($sql);
    if ($stmt === false && str_contains($sql, 'is_ai')) {
        app_log('message_templates', 'prepare without is_ai member=' . $memberId . ' errno=' . $db->errno);
        $sql = str_replace("\n    is_ai", '', $sql);
        $stmt = $db->prepare($sql);
    }
    if ($stmt === false) {
        message_templates_fail($memberId, 'prepare', $db->errno);
    }
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        $errno = $stmt->errno;
        $stmt->close();
        message_templates_fail($memberId, 'execute', $errno);
    }
    $result = $stmt->get_result();
    if ($result === false) {
        $errno = $stmt->errno;
        $stmt->close();
        message_templates_fail($memberId, 'result', $errno);
    }
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $rows[] = message_templates_row($row);
    }
    $stmt->close();

    return array(
        'success' => true,
        'results' => $rows,
    );
}
