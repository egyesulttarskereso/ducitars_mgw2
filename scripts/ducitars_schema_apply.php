<?php
/**
 * A ducitars és ducitars_logs mobil-oszlopai és üres táblái.
 * Újrafuttatható: a meglevő oszlopot és táblát kihagyja.
 * A vip.type csak a dump értékkészletéről bővül.
 *
 * CLI: php scripts/ducitars_schema_apply.php [--check]
 * Web: /admin → Ideiglenes: Ducitárs séma.
 */

function ducitars_schema_ident_ok(string $name): bool
{
    return preg_match('/^[a-z0-9_]+$/', $name) === 1;
}

function ducitars_schema_vip_from(): string
{
    return "enum('','dropcharge','card','legtobbismeros.hu - 5nap','coupon','igazabolszerelem.hu - 5nap','parkapcsolatklinika.hu - 5nap','coupon_code','kuponvilag.hu - 5nap','vatera.hu - 3nap','mobilvasarlas','paypal_rec','otp_rec','proaktivdirekt.com - 1nap','fundamenta - 1nap','appstore','appstore_init')";
}

function ducitars_schema_vip_to(): string
{
    return "enum('','dropcharge','card','legtobbismeros.hu - 5nap','coupon','igazabolszerelem.hu - 5nap','parkapcsolatklinika.hu - 5nap','coupon_code','kuponvilag.hu - 5nap','vatera.hu - 3nap','mobilvasarlas','paypal_rec','otp_rec','proaktivdirekt.com - 1nap','fundamenta - 1nap','appstore','appstore_init','appstore_rec','googleplay_init','googleplay_rec')";
}

function ducitars_schema_push_sql(string $schema, string $table): string
{
    if (!ducitars_schema_ident_ok($schema) || !in_array($table, array('members_datas', 'members_datas_archive', 'members_datas_hibernated'), true)) {
        throw new InvalidArgumentException('ervenytelen adattabla');
    }
    return 'ALTER TABLE `' . $schema . '`.`' . $table . '`'
        . " ADD COLUMN `alert_push_mail` enum('yes','no') NOT NULL DEFAULT 'yes',"
        . " ADD COLUMN `alert_push_favourite` enum('yes','no') NOT NULL DEFAULT 'yes',"
        . " ADD COLUMN `alert_push_seen_me` enum('yes','no') NOT NULL DEFAULT 'yes',"
        . " ADD COLUMN `alert_push_newsletter` enum('yes','no') NOT NULL DEFAULT 'yes'";
}

function ducitars_schema_log(string $line, bool $stderr = false): void
{
    if ($stderr && PHP_SAPI === 'cli') {
        fwrite(STDERR, $line);
        return;
    }
    echo $line;
}

/**
 * @param list<string> $names
 * @return array<string, true>
 */
function ducitars_schema_columns(string $schema, string $table, array $names): array
{
    if (!ducitars_schema_ident_ok($schema) || !ducitars_schema_ident_ok($table)) {
        throw new InvalidArgumentException('ervenytelen azonosito');
    }
    $stmt = db()->prepare(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS'
        . ' WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?'
    );
    if ($stmt === false) {
        throw new RuntimeException('oszlop lista sikertelen');
    }
    $stmt->bind_param('ss', $schema, $table);
    if (!$stmt->execute()) {
        throw new RuntimeException('oszlop lista sikertelen');
    }
    $result = $stmt->get_result();
    $found = array();
    while ($row = $result->fetch_assoc()) {
        $found[(string) $row['COLUMN_NAME']] = true;
    }
    $stmt->close();
    return $found;
}

function ducitars_schema_table_exists(string $schema, string $table): bool
{
    $stmt = db()->prepare(
        'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? LIMIT 1'
    );
    if ($stmt === false) {
        throw new RuntimeException('tabla lista sikertelen');
    }
    $stmt->bind_param('ss', $schema, $table);
    if (!$stmt->execute()) {
        throw new RuntimeException('tabla lista sikertelen');
    }
    $result = $stmt->get_result();
    $exists = $result->fetch_row() !== null;
    $stmt->close();
    return $exists;
}

function ducitars_schema_vip_type(string $schema): ?string
{
    $stmt = db()->prepare(
        'SELECT COLUMN_TYPE FROM information_schema.COLUMNS'
        . ' WHERE TABLE_SCHEMA = ? AND TABLE_NAME = \'vip\' AND COLUMN_NAME = \'type\' LIMIT 1'
    );
    if ($stmt === false) {
        throw new RuntimeException('vip type olvasas sikertelen');
    }
    $stmt->bind_param('s', $schema);
    if (!$stmt->execute()) {
        throw new RuntimeException('vip type olvasas sikertelen');
    }
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    return is_array($row) ? (string) $row['COLUMN_TYPE'] : null;
}

/**
 * @param array{check_only?: bool} $options
 */
function ducitars_schema_run(array $options = array()): int
{
    $checkOnly = !empty($options['check_only']);
    $main = DB_NAME;
    $logs = DB_LOGS_DBNAME;
    if (!ducitars_schema_ident_ok($main) || !ducitars_schema_ident_ok($logs)) {
        ducitars_schema_log("Ervenytelen adatbazisnev.\n", true);
        return 1;
    }

    $push = array('alert_push_mail', 'alert_push_favourite', 'alert_push_seen_me', 'alert_push_newsletter');
    $tables = array('members_datas', 'members_datas_archive', 'members_datas_hibernated');
    $pendingPush = array();
    foreach ($tables as $table) {
        $have = ducitars_schema_columns($main, $table, $push);
        $missing = array();
        foreach ($push as $column) {
            if (!isset($have[$column])) {
                $missing[] = $column;
            }
        }
        if ($missing !== array() && count($missing) !== 4) {
            ducitars_schema_log("Reszleges push oszlop: $table\n", true);
            return 2;
        }
        if (count($missing) === 4) {
            $pendingPush[] = $table;
        }
    }

    $vip = ducitars_schema_vip_type($main);
    $vipFrom = ducitars_schema_vip_from();
    $vipTo = ducitars_schema_vip_to();
    $vipPending = false;
    if ($vip === $vipFrom) {
        $vipPending = true;
    } elseif ($vip !== $vipTo) {
        ducitars_schema_log("A vip.type nem a dump es nem a bovitett ertekkeszlet.\n", true);
        return 2;
    }

    $creates = ducitars_schema_create_sql($main, $logs);
    $pendingCreate = array();
    foreach ($creates as $schema => $statements) {
        foreach ($statements as $table => $sql) {
            if (!ducitars_schema_table_exists($schema, $table)) {
                $pendingCreate[] = $table;
            }
        }
    }

    ducitars_schema_log(
        'push=' . count($pendingPush)
        . ' vip=' . ($vipPending ? 'pending' : 'ok')
        . ' create=' . count($pendingCreate) . "\n"
    );
    if ($checkOnly) {
        return 0;
    }

    foreach ($pendingPush as $table) {
        ducitars_schema_log('push ' . $table . "\n");
        if (db()->query(ducitars_schema_push_sql($main, $table)) === false) {
            ducitars_schema_log("SIKERTELEN push $table " . db()->error . "\n", true);
            return 1;
        }
    }
    if ($vipPending) {
        $sql = 'ALTER TABLE `' . $main . '`.`vip` MODIFY `type` ' . $vipTo . " NOT NULL DEFAULT ''";
        ducitars_schema_log("vip type\n");
        if (db()->query($sql) === false) {
            ducitars_schema_log('SIKERTELEN vip ' . db()->error . "\n", true);
            return 1;
        }
    }
    foreach ($creates as $schema => $statements) {
        foreach ($statements as $table => $sql) {
            if (ducitars_schema_table_exists($schema, $table)) {
                continue;
            }
            ducitars_schema_log('create ' . $schema . '.' . $table . "\n");
            if (db()->query($sql) === false) {
                ducitars_schema_log("SIKERTELEN $table " . db()->error . "\n", true);
                return 1;
            }
        }
    }
    ducitars_schema_log("kesz\n");
    return 0;
}

/**
 * @return array<string, array<string, string>>
 */
function ducitars_schema_create_sql(string $main, string $logs): array
{
    if (!ducitars_schema_ident_ok($main) || !ducitars_schema_ident_ok($logs)) {
        throw new InvalidArgumentException('ervenytelen adatbazisnev');
    }
    $file = dirname(__DIR__) . '/.docs/schema/ducitars_mgw2_additive.sql';
    $text = (string) file_get_contents($file);
    $out = array($main => array(), $logs => array());
    if (preg_match_all('/CREATE TABLE IF NOT EXISTS `([a-z0-9_]+)`\.`([a-z0-9_]+)` \((.*?)\) ENGINE=MyISAM[^;]*;/s', $text, $matches, PREG_SET_ORDER) !== false) {
        foreach ($matches as $match) {
            $named = $match[1];
            $table = $match[2];
            if ($named === 'ducitars') {
                $schema = $main;
            } elseif ($named === 'ducitars_logs') {
                $schema = $logs;
            } else {
                continue;
            }
            $out[$schema][$table] = 'CREATE TABLE IF NOT EXISTS `' . $schema . '`.`' . $table . '` (' . $match[3] . ') ENGINE=MyISAM DEFAULT CHARSET=latin1';
        }
    }
    return $out;
}

$ducitarsSchemaScript = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
if ($ducitarsSchemaScript !== false && $ducitarsSchemaScript === realpath(__FILE__) && PHP_SAPI === 'cli') {
    require_once __DIR__ . '/../config.inc.php';
    require_once __DIR__ . '/../library.inc.php';
    mgw2_api('ducitars_schema_apply');
    $checkOnly = in_array('--check', $argv ?? array(), true);
    exit(ducitars_schema_run(array('check_only' => $checkOnly)));
}
