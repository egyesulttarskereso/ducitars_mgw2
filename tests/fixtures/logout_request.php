<?php
/**
 * logout.php és verify.php hívása közös session-könyvtárral, DB nélkül.
 *
 * Env: TEST_ACTION (seed, logout, verify), TEST_SESSION_PATH, TEST_API_KEY,
 * TEST_METHOD, TEST_USER_AUTH, TEST_BODY (JSON, $_POST), TEST_STATE_FILE
 * (a push- és refresh-sorok JSON-ja; a folyamat végén visszaíródik).
 * seed stdout: a X-USER-AUTH token. logout/verify stdout: a JSON válasz.
 */

if (!extension_loaded('mysqli')) {
    if (!class_exists('mysqli_result', false)) {
        class mysqli_result
        {
            public ?array $row = null;

            public function fetch_assoc(): array|false
            {
                return $this->row ?? false;
            }
        }
    }
    if (!class_exists('mysqli_stmt', false)) {
        class mysqli_stmt
        {
            public string $sql = '';
            /** @var array<int, mixed> */
            public array $params = array();
            public int $affected_rows = 0;
            public int $errno = 0;
            public ?array $row = null;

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
                $sql = $this->sql;
                if (str_contains($sql, 'SELECT member_id FROM mgw2_refresh_tokens')) {
                    $memberId = $this->refreshMemberId();
                    $this->row = $memberId === null ? null : array('member_id' => $memberId);
                    return true;
                }
                if (str_contains($sql, 'DELETE FROM mgw2_refresh_tokens')) {
                    $this->affected_rows = $this->deleteRefresh() ? 1 : 0;
                    return true;
                }
                if (str_contains($sql, 'UPDATE members_datas SET push_token_id = ?')) {
                    $id = (string) (int) $this->params[1];
                    if (isset($GLOBALS['logout_state']['members'][$id])) {
                        $GLOBALS['logout_state']['members'][$id]['push_token_id'] = (string) $this->params[0];
                        $GLOBALS['logout_state']['members'][$id]['push_token_platform'] = null;
                    }
                    $GLOBALS['logout_state']['updates'] = (int) ($GLOBALS['logout_state']['updates'] ?? 0) + 1;
                    $this->affected_rows = 1;
                    return true;
                }
                return true;
            }

            public function get_result(): mysqli_result
            {
                $result = new mysqli_result();
                $result->row = $this->row;
                return $result;
            }

            public function close(): bool
            {
                return true;
            }

            private function refreshMemberId(): ?int
            {
                $hash = (string) ($this->params[0] ?? '');
                foreach ($GLOBALS['logout_state']['refresh'] as $token => $memberId) {
                    if (hash('sha256', (string) $token, true) === $hash) {
                        return (int) $memberId;
                    }
                }
                return null;
            }

            private function deleteRefresh(): bool
            {
                $hash = (string) ($this->params[0] ?? '');
                foreach ($GLOBALS['logout_state']['refresh'] as $token => $memberId) {
                    if (hash('sha256', (string) $token, true) === $hash) {
                        unset($GLOBALS['logout_state']['refresh'][$token]);
                        return true;
                    }
                }
                return false;
            }
        }
    }
    if (!class_exists('mysqli', false)) {
        class mysqli
        {
            public ?string $connect_error = null;
            public int $errno = 0;
            public string $error = '';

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

$GLOBALS['logout_state'] = array('members' => array(), 'refresh' => array(), 'updates' => 0);
$logoutStateFile = getenv('TEST_STATE_FILE');
if (is_string($logoutStateFile) && $logoutStateFile !== '' && is_file($logoutStateFile)) {
    $decodedState = json_decode((string) file_get_contents($logoutStateFile), true);
    if (is_array($decodedState)) {
        $GLOBALS['logout_state'] = $decodedState;
    }
    register_shutdown_function(static function () use ($logoutStateFile): void {
        file_put_contents($logoutStateFile, json_encode($GLOBALS['logout_state']));
    });
}

putenv('API_KEY=test-api-key-123');
putenv('SESSION_ENC_KEY=test-session-key-32-bytes-long!!');

$savePath = getenv('TEST_SESSION_PATH');
if (is_string($savePath) && $savePath !== '') {
    ini_set('session.save_path', $savePath);
}

$action = getenv('TEST_ACTION');
$action = is_string($action) ? $action : '';

if ($action === 'seed') {
    require_once __DIR__ . '/../../config.inc.php';
    require_once __DIR__ . '/../../lib/session_token.php';
    session_start();
    $_SESSION['sess_member_id'] = 42;
    $_SESSION['sess_member_all_data'] = array(
        'm_email' => 'a@b.hu',
        'm_name' => 'Anna',
    );
    $token = session_token_encode(session_id());
    session_write_close();
    echo $token;
    exit;
}

$_SERVER['REQUEST_METHOD'] = getenv('TEST_METHOD') !== false && getenv('TEST_METHOD') !== ''
    ? (string) getenv('TEST_METHOD')
    : 'POST';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

$apiKey = getenv('TEST_API_KEY');
if ($apiKey === false || $apiKey === '') {
    $apiKey = 'test-api-key-123';
}
if ($apiKey !== 'omit') {
    $_SERVER['HTTP_X_API_KEY'] = $apiKey;
}

$userAuth = getenv('TEST_USER_AUTH');
if (is_string($userAuth) && $userAuth !== '') {
    $_SERVER['HTTP_X_USER_AUTH'] = $userAuth;
}

$bodyRaw = getenv('TEST_BODY');
if (is_string($bodyRaw) && $bodyRaw !== '') {
    $decodedBody = json_decode($bodyRaw, true);
    if (is_array($decodedBody)) {
        $_POST = $decodedBody;
    }
}

$script = $action === 'verify' ? 'verify' : 'logout';
require __DIR__ . '/../../api/' . $script . '.php';
