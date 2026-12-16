<?php
/**
 * GA4 Measurement Protocol payload. Nem hívja a Google-t.
 * Futtatás: php tests/ga4.test.php
 */

$failures = 0;

function check(string $label, bool $condition, int &$failures, string $detail = ''): void
{
    if ($condition) {
        echo "PASS: $label\n";
        return;
    }
    echo "FAIL: $label" . ($detail !== '' ? " ($detail)" : '') . "\n";
    $failures++;
}

if (!function_exists('ga4_event')) {
    require_once __DIR__ . '/../config.inc.php';
    require_once __DIR__ . '/../library.inc.php';
}

function ga4_test_config(bool $debug = false): array
{
    return array(
        'android_app_id' => '1:1234567890:android:abcdef0123456789',
        'ios_app_id' => '1:1234567890:ios:abcdef0123456789',
        'android_secret' => 'androidsecretvalue',
        'ios_secret' => 'iossecretvalue123',
        'debug' => $debug,
    );
}

$instance = '0123456789abcdef0123456789abcdef';

check('esemenynev', ga4_event_name_ok('login') && ga4_event_name_ok('sign_up'), $failures);
check('foglalt nev', !ga4_event_name_ok('firebase_campaign') && !ga4_event_name_ok('google_x') && !ga4_event_name_ok('ga_x'), $failures);
check('rossz nev', !ga4_event_name_ok('1login') && !ga4_event_name_ok(''), $failures);
check(
    'hosszu nev',
    !ga4_event_name_ok(str_repeat('a', 41)) && ga4_event_name_ok(str_repeat('a', 40)),
    $failures
);

$params = ga4_params(array(
    'method' => 'password',
    'email' => 'a@b.hu',
    'password' => 'titok',
    'note' => "sor\nveg",
    'flag' => true,
    'empty' => '',
    'nested' => array(1),
    7 => 'no',
), 1700000000);
check('method megmarad', ($params['method'] ?? '') === 'password', $failures);
check('email es jelszo kimarad', !isset($params['email']) && !isset($params['password']), $failures);
check('sortores helyett szokoz', ($params['note'] ?? '') === 'sor veg', $failures);
check('bool 1', ($params['flag'] ?? 0) === 1, $failures);
check('session', ($params['session_id'] ?? 0) === 1700000000, $failures);
check('engagement', ($params['engagement_time_msec'] ?? 0) === 1, $failures);
check(
    'sajat engagement',
    (ga4_params(array('engagement_time_msec' => 15), 0)['engagement_time_msec'] ?? 0) === 15,
    $failures
);
check('ures session nincs benne', !isset(ga4_params(array('method' => 'x'), 0)['session_id']), $failures);

$long = ga4_param_value(str_repeat('a', 120));
check('szoveg 100 karakter', is_string($long) && strlen($long) === 100, $failures);

$_SERVER['HTTP_X_GA_PLATFORM'] = 'Android';
$_SERVER['HTTP_X_GA_APP_INSTANCE'] = strtoupper($instance);
$_SERVER['HTTP_X_GA_SESSION'] = '1700000001';
$GLOBALS['ga4_queue'] = array();
ga4_event('login', array('method' => 'password', 'email' => 'a@b.hu'), 42);
ga4_event('firebase_campaign', array('method' => 'x'), 42);
unset($_SERVER['HTTP_X_GA_PLATFORM']);
ga4_event('sign_up', array('method' => 'password'), 42);

$queue = $GLOBALS['ga4_queue'];
check('egy ervenyes esemeny a sorban', is_array($queue) && count($queue) === 1, $failures, (string) count($queue));
$item = is_array($queue) ? ($queue[0] ?? array()) : array();
check('platform kisbetu', ($item['platform'] ?? '') === 'android', $failures);
check('instance kisbetu', ($item['instance'] ?? '') === $instance, $failures);
check('user', ($item['user_id'] ?? 0) === 42, $failures);
check('sor session', ($item['params']['session_id'] ?? 0) === 1700000001, $failures);
check('sor email nelkul', !isset($item['params']['email']), $failures);

$built = ga4_http_request($queue, ga4_test_config());
check('url stream', is_array($built) && str_starts_with($built['url'], 'https://www.google-analytics.com/mp/collect?'), $failures);
check(
    'app id kodolva',
    is_array($built) && str_contains($built['url'], 'firebase_app_id=1%3A1234567890%3Aandroid%3Aabcdef0123456789'),
    $failures
);
check('titok a queryben', is_array($built) && str_contains($built['url'], 'api_secret=androidsecretvalue'), $failures);
$body = is_array($built) ? $built['body'] : '';
check('titok nincs a torzsben', !str_contains($body, 'androidsecretvalue'), $failures);
check('user_id szoveg', str_contains($body, '"user_id":"42"'), $failures);
check('app instance a torzsben', str_contains($body, '"app_instance_id":"' . $instance . '"'), $failures);
check('email nincs a torzsben', !str_contains($body, 'a@b.hu'), $failures);
$decoded = json_decode($body, true);
check(
    'login nev',
    is_array($decoded) && ($decoded['events'][0]['name'] ?? '') === 'login',
    $failures
);

$debug = ga4_http_request($queue, ga4_test_config(true));
check(
    'debug url',
    is_array($debug) && str_starts_with($debug['url'], 'https://www.google-analytics.com/debug/mp/collect?'),
    $failures
);

$iosConfig = ga4_test_config();
$iosConfig['android_app_id'] = $iosConfig['ios_app_id'];
check('mas platform app id elutasitva', ga4_http_request($queue, $iosConfig) === null, $failures);

$anon = $item;
$anon['user_id'] = 0;
$anonBuilt = ga4_http_request(array($anon), ga4_test_config());
check(
    'nulla user nincs a torzsben',
    is_array($anonBuilt) && !str_contains($anonBuilt['body'], 'user_id'),
    $failures
);

$many = array();
for ($i = 0; $i < 26; $i++) {
    $copy = $item;
    $copy['name'] = 'login';
    $many[] = $copy;
}
$posts = array();
ga4_deliver($many, ga4_test_config(), function (string $url, string $payload) use (&$posts): array {
    $posts[] = $payload;
    return array('status' => 204, 'errno' => 0, 'body' => '');
});
check('25-os csomagok', count($posts) === 2, $failures, (string) count($posts));
$firstEvents = json_decode($posts[0] ?? '', true);
$secondEvents = json_decode($posts[1] ?? '', true);
check(
    '25 plusz 1',
    is_array($firstEvents) && count($firstEvents['events']) === 25
        && is_array($secondEvents) && count($secondEvents['events']) === 1,
    $failures
);

$other = $item;
$other['user_id'] = 7;
$split = array();
ga4_deliver(array($item, $other), ga4_test_config(), function (string $url, string $payload) use (&$split): array {
    $split[] = $payload;
    return array('status' => 204, 'errno' => 0, 'body' => '');
});
check('kulon user kulon hivas', count($split) === 2, $failures);

$redacted = ga4_redact("hiba api_secret=androidsecretvalue https://www.google-analytics.com/mp/collect?x=1\nvege");
check('titok es url takarva', str_contains($redacted, 'api_secret=redacted') && str_contains($redacted, '[url]') && !str_contains($redacted, 'androidsecretvalue'), $failures);
check('204 csend', ga4_problem_text(204, '', false) === '', $failures);
check('http hiba', ga4_problem_text(400, '', false) === 'http=400', $failures);
$validation = ga4_problem_text(200, '{"validationMessages":[{"description":"bad api_secret=androidsecretvalue"}]}', true);
check('debug uzenet takarva', str_contains($validation, 'bad api_secret=redacted') && !str_contains($validation, 'androidsecretvalue'), $failures);
check('ures debug ok', ga4_problem_text(200, '{"validationMessages":[]}', true) === '', $failures);

$GLOBALS['ga4_queue'] = array($item);
ga4_flush(function (): array {
    return array('status' => 204, 'errno' => 0, 'body' => '');
});
check('flush uriti a sort', ($GLOBALS['ga4_queue'] ?? null) === array(), $failures);

$_SERVER['HTTP_X_GA_PLATFORM'] = 'android';
$_SERVER['HTTP_X_GA_APP_INSTANCE'] = $instance;
$GLOBALS['ga4_queue'] = array();
for ($i = 0; $i < 101; $i++) {
    ga4_event('login', array('method' => 'password'), 1);
}
check('sor plafon 100', count($GLOBALS['ga4_queue']) === 100, $failures);

$_SERVER['HTTP_X_GA_PLATFORM'] = 'ios';
$_SERVER['HTTP_X_GA_APP_INSTANCE'] = $instance;
unset($_SERVER['HTTP_X_GA_SESSION']);
$GLOBALS['ga4_queue'] = array();
ga4_track('sign_up', array('method' => 'password'), 9);
ga4_track('not a name', array(), 9);
ga4_purchase(9, 'vip.1', 'huf', 4990, '200000.1700000000', 'app_store');
ga4_purchase(0, 'vip.1', 'HUF', 4990, 'tx', 'play');
$tracked = $GLOBALS['ga4_queue'];
check('track sign_up es purchase', is_array($tracked) && count($tracked) === 2, $failures, (string) count($tracked));
check('sign_up method', ($tracked[0]['name'] ?? '') === 'sign_up' && ($tracked[0]['params']['method'] ?? '') === 'password', $failures);
check('purchase ar', ($tracked[1]['name'] ?? '') === 'purchase' && ($tracked[1]['params']['value'] ?? 0) === 4990 && ($tracked[1]['params']['currency'] ?? '') === 'HUF', $failures);
check('purchase termek', ($tracked[1]['params']['item_id'] ?? '') === 'vip.1' && ($tracked[1]['params']['store'] ?? '') === 'app_store', $failures);
check('purchase tranzakcio', ($tracked[1]['params']['transaction_id'] ?? '') === '200000.1700000000', $failures);

unset($_SERVER['HTTP_X_GA_PLATFORM'], $_SERVER['HTTP_X_GA_APP_INSTANCE']);
$GLOBALS['ga4_queue'] = array();
ga4_track('login', array('method' => 'password'), 9);
ga4_purchase(9, 'vip.1', 'HUF', 1, 'tx', 'play');
check('hianyzo fejlec nem sorol', ($GLOBALS['ga4_queue'] ?? null) === array(), $failures);
check('tarolt kliens hiba nelkul', ga4_client_load(1) === null || is_array(ga4_client_load(1)), $failures);

$_SERVER['HTTP_X_GA_PLATFORM'] = 'android';
$_SERVER['HTTP_X_GA_APP_INSTANCE'] = $instance;
$GLOBALS['ga4_queue'] = array();
ga4_purchase(3, 'vip.1', 'HUF', 1000, 'order.1', 'play', 'renew');
ga4_refund(3, 'vip.1', 'HUF', 0, 'order.1', 'play');
$named = $GLOBALS['ga4_queue'];
check('megujitas renewal', ($named[0]['name'] ?? '') === 'renewal' && ($named[0]['params']['value'] ?? 0) === 1000, $failures);
check('refund ertek nelkul', ($named[1]['name'] ?? '') === 'refund' && !isset($named[1]['params']['value']) && ($named[1]['params']['store'] ?? '') === 'play', $failures);
$threw = false;
try {
    ga4_flush(function (): array {
        throw new RuntimeException('ga');
    });
} catch (Throwable $e) {
    $threw = true;
}
check('flush nem dob', $threw === false, $failures);

$GLOBALS['ga4_queue'] = array();
unset($_SERVER['HTTP_X_GA_PLATFORM'], $_SERVER['HTTP_X_GA_APP_INSTANCE'], $_SERVER['HTTP_X_GA_SESSION']);

if ($failures > 0) {
    echo "FAIL: $failures\n";
    exit(1);
}
echo "OK\n";
