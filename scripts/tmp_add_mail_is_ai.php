<?php
/**
 * Ideiglenes: is_ai oszlop a ducitars_mail.mail_0000 … mail_0999 shardokra
 * és a templates táblára. A meglévő sorok a DEFAULT miatt no értéket kapnak.
 * Újrafuttatható: ahol az oszlop már megvan, azt a táblát kihagyja.
 *
 * CLI: php scripts/tmp_add_mail_is_ai.php [--check]
 * Web: /admin → ideiglenes suite (script.php).
 */

/**
 * Séma- vagy táblanév, ami backtick közé tehető.
 */
function mail_is_ai_ident_ok(string $name): bool
{
    return preg_match('/^[a-z0-9_]+$/', $name) === 1;
}

/**
 * Shard tábla: mail_ és pontosan négy számjegy.
 */
function mail_is_ai_table_ok(string $name): bool
{
    return preg_match('/^mail_[0-9]{4}$/', $name) === 1;
}

/**
 * Egy tábla ALTER-je. A 'no' az első enum-érték, NOT NULL, alapból no.
 */
function mail_is_ai_alter_sql(string $schema, string $table): string
{
    if (!mail_is_ai_ident_ok($schema) || !mail_is_ai_table_ok($table)) {
        throw new InvalidArgumentException('ervenytelen mail azonosito');
    }
    return 'ALTER TABLE `' . $schema . '`.`' . $table . '`'
        . " ADD COLUMN `is_ai` ENUM('no','yes') NOT NULL DEFAULT 'no'";
}

/**
 * A templates nem shard. A mail_is_ai_table_ok('templates') hamis marad.
 */
function mail_is_ai_templates_sql(string $schema): string
{
    if (!mail_is_ai_ident_ok($schema)) {
        throw new InvalidArgumentException('ervenytelen mail azonosito');
    }
    return 'ALTER TABLE `' . $schema . '`.`templates` ADD COLUMN `is_ai` ENUM(\'no\',\'yes\') NOT NULL DEFAULT \'no\'';
}

function mail_is_ai_column_present(string $schema, string $table): bool
{
    if (!mail_is_ai_ident_ok($schema) || !mail_is_ai_ident_ok($table)) {
        throw new InvalidArgumentException('ervenytelen mail azonosito');
    }
    $stmt = db()->prepare(
        'SELECT 1 FROM information_schema.COLUMNS'
        . ' WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = \'is_ai\' LIMIT 1'
    );
    if ($stmt === false) {
        throw new RuntimeException('oszlop lista sikertelen');
    }
    $stmt->bind_param('ss', $schema, $table);
    if (!$stmt->execute()) {
        throw new RuntimeException('oszlop lista sikertelen');
    }
    $result = $stmt->get_result();
    $present = $result->fetch_row() !== null;
    $stmt->close();
    return $present;
}

function mail_is_ai_log(string $line, bool $stderr = false): void
{
    if ($stderr && PHP_SAPI === 'cli') {
        fwrite(STDERR, $line);
        return;
    }
    echo $line;
}

/**
 * @return list<array{table: string, has_col: bool}>
 */
function mail_is_ai_targets(string $schema): array
{
    $stmt = db()->prepare(
        'SELECT t.TABLE_NAME AS table_name,'
        . ' MAX(CASE WHEN c.COLUMN_NAME = \'is_ai\' THEN 1 ELSE 0 END) AS has_col'
        . ' FROM information_schema.TABLES t'
        . ' LEFT JOIN information_schema.COLUMNS c'
        . ' ON c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME'
        . ' WHERE t.TABLE_SCHEMA = ? AND t.TABLE_NAME REGEXP \'^mail_[0-9]{4}$\''
        . ' GROUP BY t.TABLE_NAME'
        . ' ORDER BY t.TABLE_NAME'
    );
    if ($stmt === false) {
        throw new RuntimeException('lista lekerdezes sikertelen');
    }
    $stmt->bind_param('s', $schema);
    if (!$stmt->execute()) {
        throw new RuntimeException('lista lekerdezes sikertelen');
    }
    $result = $stmt->get_result();
    $rows = array();
    while ($row = $result->fetch_assoc()) {
        $table = (string) $row['table_name'];
        if (!mail_is_ai_table_ok($table)) {
            continue;
        }
        $rows[] = array(
            'table' => $table,
            'has_col' => (int) $row['has_col'] === 1,
        );
    }
    $stmt->close();
    return $rows;
}

/**
 * @param array{check_only?: bool} $options
 */
function mail_is_ai_run(array $options = array()): int
{
    $checkOnly = !empty($options['check_only']);
    $schema = DB_MAIL_DBNAME;
    if (!mail_is_ai_ident_ok($schema)) {
        mail_is_ai_log("Ervenytelen DB_MAIL_DBNAME.\n", true);
        return 1;
    }

    set_time_limit(0);
    ini_set('default_socket_timeout', '3600');
    if (PHP_SAPI !== 'cli') {
        @ini_set('output_buffering', 'off');
        @ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        ob_implicit_flush(true);
    }

    foreach (array(
        'SET SESSION net_read_timeout = 3600',
        'SET SESSION net_write_timeout = 3600',
        'SET SESSION wait_timeout = 28800',
    ) as $sessionSql) {
        if (db()->query($sessionSql) === false) {
            mail_is_ai_log("Session beallitas sikertelen.\n", true);
            return 1;
        }
    }

    $targets = mail_is_ai_targets($schema);
    $pending = array();
    foreach ($targets as $target) {
        if (!$target['has_col']) {
            $pending[] = $target['table'];
        }
    }

    $templates = mail_is_ai_column_present($schema, 'templates');
    mail_is_ai_log(
        'schema=' . $schema
        . ' tables=' . count($targets)
        . ' already=' . (count($targets) - count($pending))
        . ' pending=' . count($pending)
        . ' templates=' . ($templates ? 'ok' : 'pending') . "\n"
    );

    if ($checkOnly) {
        return count($targets) === 1000 ? 0 : 2;
    }
    if (count($targets) !== 1000) {
        mail_is_ai_log("Nem 1000 mail shard, a modositas nem indul.\n", true);
        return 2;
    }

    $done = 0;
    $total = count($pending);
    foreach ($pending as $table) {
        $done++;
        mail_is_ai_log(date('H:i:s') . ' ' . $done . '/' . $total . ' ' . $table . "\n");
        if (db()->query(mail_is_ai_alter_sql($schema, $table)) === false) {
            mail_is_ai_log("SIKERTELEN: $table " . db()->error . "\n", true);
            return 1;
        }
        if (PHP_SAPI !== 'cli') {
            flush();
        }
    }

    if (!$templates) {
        mail_is_ai_log(date('H:i:s') . " templates\n");
        if (db()->query(mail_is_ai_templates_sql($schema)) === false) {
            mail_is_ai_log('SIKERTELEN: templates ' . db()->error . "\n", true);
            return 1;
        }
    }

    mail_is_ai_log("kesz pending_volt=$total templates=" . ($templates ? 'ok' : 'altered') . "\n");
    return 0;
}

$mailIsAiScript = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
if ($mailIsAiScript !== false && $mailIsAiScript === realpath(__FILE__) && PHP_SAPI === 'cli') {
    require_once __DIR__ . '/../config.inc.php';
    require_once __DIR__ . '/../library.inc.php';
    mgw2_api('tmp_add_mail_is_ai');
    $checkOnly = in_array('--check', $argv ?? array(), true);
    exit(mail_is_ai_run(array('check_only' => $checkOnly)));
}
