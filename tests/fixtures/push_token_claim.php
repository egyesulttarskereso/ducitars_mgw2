<?php
/**
 * member_push_token_claim memóriában: az 1-es tag megkapja a tokent, a 2-es
 * ugyanazzal átveszi (az 1-es sora kiürül), üres token nem ír. Nincs adatbázis.
 *
 * stdout: egy JSON objektum (after_m1, after_m2, after_empty, sql).
 */

if (!extension_loaded('mysqli')) {
    if (!class_exists('mysqli_stmt', false)) {
        class mysqli_stmt
        {
            public string $sql = '';
            /** @var array<int, mixed> */
            public array $params = array();

            public function bind_param(string $types, mixed &...$vars): bool
            {
                $this->params = array();
                foreach ($vars as $value) {
                    $this->params[] = $value;
                }
                return true;
            }

            public function execute(): bool
            {
                $bare = preg_replace('/^-- mgw2 API [a-z0-9_]+\r?\n/', '', $this->sql);
                if (!is_string($bare)) {
                    $bare = $this->sql;
                }
                $GLOBALS['push_sql'][] = $bare;
                $release = 'UPDATE members_datas SET push_token_id = ?, push_token_platform = NULL WHERE push_token_id = ? AND id <> ?';
                $save = 'UPDATE members_datas SET push_token_id = ?, push_token_platform = ? WHERE id = ?';
                if ($bare === $release) {
                    $token = (string) $this->params[1];
                    $memberId = (int) $this->params[2];
                    if ($token !== '') {
                        foreach ($GLOBALS['push_members'] as $id => &$row) {
                            if ($row['push_token_id'] === $token && (int) $id !== $memberId) {
                                $row['push_token_id'] = (string) $this->params[0];
                                $row['push_token_platform'] = null;
                            }
                        }
                        unset($row);
                    }
                } elseif ($bare === $save) {
                    $memberId = (int) $this->params[2];
                    if (isset($GLOBALS['push_members'][$memberId])) {
                        $GLOBALS['push_members'][$memberId]['push_token_id'] = (string) $this->params[0];
                        $GLOBALS['push_members'][$memberId]['push_token_platform'] = (string) $this->params[1];
                    }
                }
                return true;
            }

            public function close(): bool
            {
                return true;
            }
        }
    }
    if (!class_exists('mysqli', false)) {
        class mysqli
        {
            public ?string $connect_error = null;
            public int $errno = 0;

            public function __construct($host = null, $user = null, $pass = null, $db = null)
            {
            }

            public function set_charset($charset): bool
            {
                return true;
            }

            public function prepare(string $sql): mysqli_stmt
            {
                $stmt = new mysqli_stmt();
                $stmt->sql = $sql;
                return $stmt;
            }
        }
    }
}

putenv('API_KEY=test-api-key-123');
putenv('SESSION_ENC_KEY=test-session-key-32-bytes-long!!');

require_once __DIR__ . '/../../config.inc.php';
require_once __DIR__ . '/../../library.inc.php';
mgw2_api('login');
require_once __DIR__ . '/../../lib/member_session.php';

$GLOBALS['push_sql'] = array();
$GLOBALS['push_members'] = array(
    1 => array('push_token_id' => '', 'push_token_platform' => null),
    2 => array('push_token_id' => '', 'push_token_platform' => null),
    3 => array('push_token_id' => 'other-device', 'push_token_platform' => 'android'),
);

function push_snapshot(): array
{
    $out = array();
    foreach ($GLOBALS['push_members'] as $id => $row) {
        $out[(string) $id] = $row;
    }
    return $out;
}

member_push_token_claim(1, 'device-token', 'android');
$afterM1 = push_snapshot();
member_push_token_claim(2, 'device-token', 'ios');
$afterM2 = push_snapshot();
member_push_token_claim(1, '', 'android');
member_push_token_claim(2, 'device-token', '');
$afterEmpty = push_snapshot();

echo json_encode(array(
    'after_m1' => $afterM1,
    'after_m2' => $afterM2,
    'after_empty' => $afterEmpty,
    'sql' => $GLOBALS['push_sql'],
));
