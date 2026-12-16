<?php
/**
 * Böngészős automata esetek. Egy HTTP-kérés egy esetet futtat.
 * A login suite csak a DB előtti validáció: a rate limit ág a szerveren
 * a valódi adatbázist érné.
 *
 * @return array<string, list<array<string, mixed>>>
 */

$verEnv = array(
    'API_KEY' => 'test-api-key-123',
    'MIN_APP_VERSION_IOS' => '23',
    'MIN_APP_VERSION_ANDROID' => '25',
);
$liveEnv = array(
    'API_KEY' => 'test-live-key',
    'MIN_APP_VERSION_IOS' => '1',
    'MIN_APP_VERSION_ANDROID' => '1',
);
$loginEnv = array('API_KEY' => 'test-api-key-123');

$endpoint = function (string $label, string $script, array $body, ?string $apiKey, array $env, string $expectError = '', bool $expectSuccess = false, string $method = 'POST'): array {
    $case = array(
        'kind' => 'endpoint',
        'label' => $label,
        'script' => $script,
        'method' => $method,
        'body' => $body,
        'api_key' => $apiKey,
        'env' => $env,
    );
    if ($expectError !== '') {
        $case['expect_error'] = $expectError;
    }
    if ($expectSuccess) {
        $case['expect_success'] = true;
    }
    return $case;
};

return array(
    'ver' => array(
        $endpoint('hianyzo X-API-KEY', 'ver', array('version' => 30, 'platform' => 'ios'), null, $verEnv, 'Érvénytelen API kulcs'),
        $endpoint('hibas X-API-KEY', 'ver', array('version' => 30, 'platform' => 'ios'), 'rossz', $verEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'ver', array(), 'test-api-key-123', $verEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo verzio', 'ver', array('platform' => 'ios'), 'test-api-key-123', $verEnv, 'Verziószám szükséges'),
        $endpoint('ures verzio', 'ver', array('version' => '', 'platform' => 'ios'), 'test-api-key-123', $verEnv, 'Verziószám szükséges'),
        $endpoint('nem egesz verzio', 'ver', array('version' => '23.5', 'platform' => 'ios'), 'test-api-key-123', $verEnv, 'Érvénytelen verziószám'),
        $endpoint('nulla verzio', 'ver', array('version' => 0, 'platform' => 'ios'), 'test-api-key-123', $verEnv, 'Érvénytelen verziószám'),
        $endpoint('negativ verzio', 'ver', array('version' => -1, 'platform' => 'android'), 'test-api-key-123', $verEnv, 'Érvénytelen verziószám'),
        $endpoint('hianyzo platform', 'ver', array('version' => 30), 'test-api-key-123', $verEnv, 'Platform szükséges'),
        $endpoint('ervenytelen platform', 'ver', array('version' => 30, 'platform' => 'windows'), 'test-api-key-123', $verEnv, 'Érvénytelen platform'),
        $endpoint('ios a minimum alatt', 'ver', array('version' => 22, 'platform' => 'ios'), 'test-api-key-123', $verEnv, 'ERROR_UPDATE_REQUIRED'),
        $endpoint('android a minimum alatt', 'ver', array('version' => 24, 'platform' => 'Android'), 'test-api-key-123', $verEnv, 'ERROR_UPDATE_REQUIRED'),
        $endpoint('ios pont a minimum', 'ver', array('version' => 23, 'platform' => 'ios'), 'test-api-key-123', $verEnv, '', true),
        $endpoint('android a minimum felett', 'ver', array('version' => '26', 'platform' => 'android'), 'test-api-key-123', $verEnv, '', true),
        $endpoint('ios ujabb, android minimum nem szamit', 'ver', array('version' => 24, 'platform' => 'IOS'), 'test-api-key-123', $verEnv, '', true),
    ),
    'bug_report' => array(
        $endpoint('hianyzo X-API-KEY', 'bug_report', array('message' => 'A gomb nem mukodik.'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('hibas X-API-KEY', 'bug_report', array('message' => 'A gomb nem mukodik.'), 'rossz', $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'bug_report', array('message' => 'A gomb nem mukodik.'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('ures leiras', 'bug_report', array('message' => '   '), 'test-api-key-123', $loginEnv, 'Írd le röviden, mi történt.'),
        $endpoint('betu nelkul', 'bug_report', array('message' => '12345'), 'test-api-key-123', $loginEnv, 'Írd le röviden, mi történt.'),
        $endpoint('tul hosszu leiras', 'bug_report', array('message' => str_repeat('a', 2001)), 'test-api-key-123', $loginEnv, 'A leírás legfeljebb 2000 karakter lehet.'),
        $endpoint('hibas user_id', 'bug_report', array('message' => 'A gomb nem mukodik.', 'user_id' => '0'), 'test-api-key-123', $loginEnv, 'Érvénytelen felhasználóazonosító.'),
        $endpoint('tul nagy user_id', 'bug_report', array('message' => 'A gomb nem mukodik.', 'user_id' => '16777216'), 'test-api-key-123', $loginEnv, 'Érvénytelen felhasználóazonosító.'),
        $endpoint('rossz platform', 'bug_report', array('message' => 'A gomb nem mukodik.', 'platform' => 'windows'), 'test-api-key-123', $loginEnv, 'Érvénytelen hibajelentés.'),
        $endpoint('rossz akku', 'bug_report', array('message' => 'A gomb nem mukodik.', 'battery_level' => '1.50'), 'test-api-key-123', $loginEnv, 'Érvénytelen hibajelentés.'),
        $endpoint('rossz kep', 'bug_report', array('message' => 'A gomb nem mukodik.', 'screenshot' => 'nem-kep'), 'test-api-key-123', $loginEnv, 'Érvénytelen hibajelentés.'),
    ),
    'logout' => array(
        $endpoint('hianyzo X-API-KEY', 'logout', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'logout', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('token nelkul', 'logout', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'login' => array(
        $endpoint('hianyzo X-API-KEY', 'login', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'login', array('email' => 'a@b.hu', 'password' => 'x'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo email/jelszo', 'login', array('email' => '', 'password' => ''), 'test-api-key-123', $loginEnv, 'Email és jelszó szükséges'),
        $endpoint('ervenytelen email', 'login', array('email' => 'nemvalidemail', 'password' => 'valami'), 'test-api-key-123', $loginEnv, 'Érvénytelen email formátum'),
        $endpoint('tul hosszu jelszo', 'login', array('email' => 'teszt@example.com', 'password' => str_repeat('a', 1025)), 'test-api-key-123', $loginEnv, 'Érvénytelen jelszó'),
        $endpoint('tul hosszu push_token', 'login', array('email' => 'teszt@example.com', 'password' => 'valami', 'push_token' => str_repeat('a', 513)), 'test-api-key-123', $loginEnv, 'Érvénytelen push token'),
        $endpoint('ervenytelen push_token_platform', 'login', array('email' => 'teszt@example.com', 'password' => 'valami', 'push_token' => 'abc', 'push_token_platform' => 'windows'), 'test-api-key-123', $loginEnv, 'Érvénytelen push_token_platform'),
    ),
    'badge_cursors' => array(
        $endpoint('hianyzo X-API-KEY', 'badge_cursors', array('previous_login_at' => '2026-09-28 10:00:00'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'badge_cursors', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'badge_cursors', array('previous_login_at' => '2026-09-28 10:00:00'), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'badge_counts' => array(
        $endpoint('hianyzo X-API-KEY', 'badge_counts', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'badge_counts', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'badge_counts', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'welcome' => array(
        $endpoint('hianyzo X-API-KEY', 'welcome', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'welcome', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'welcome', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'account' => array(
        $endpoint('hianyzo X-API-KEY', 'account', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'account', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'account', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'account_delete' => array(
        $endpoint('hianyzo X-API-KEY', 'account_delete', array('reason' => 1), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'account_delete', array('reason' => 1), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'account_delete', array('reason' => 1), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
        $endpoint('hianyzo ok', 'account_delete', array(), 'test-api-key-123', $loginEnv, 'Az ok 0 és 255 közötti egész szám'),
        $endpoint('szoveg ok', 'account_delete', array('reason' => '12'), 'test-api-key-123', $loginEnv, 'Az ok 0 és 255 közötti egész szám'),
        $endpoint('negativ ok', 'account_delete', array('reason' => -1), 'test-api-key-123', $loginEnv, 'Az ok 0 és 255 közötti egész szám'),
        $endpoint('tul nagy ok', 'account_delete', array('reason' => 256), 'test-api-key-123', $loginEnv, 'Az ok 0 és 255 közötti egész szám'),
    ),
    'hibernate' => array(
        $endpoint('hianyzo X-API-KEY', 'hibernate', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'hibernate', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'hibernate', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'diploma_mode' => array(
        $endpoint('hianyzo X-API-KEY', 'diploma_mode', array('diploma_mode' => 'yes'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'diploma_mode', array('diploma_mode' => 'yes'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'diploma_mode', array('diploma_mode' => 'yes'), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'search_menu' => array(
        $endpoint('hianyzo X-API-KEY', 'search_menu', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'search_menu', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'search_menu', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'search_delete' => array(
        $endpoint('hianyzo X-API-KEY', 'search_delete', array('id' => 1), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'search_delete', array('id' => 1), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'search_delete', array('id' => 1), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
        $endpoint('hianyzo id', 'search_delete', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen kérés'),
        $endpoint('szoveg id', 'search_delete', array('id' => 'abc'), 'test-api-key-123', $loginEnv, 'Érvénytelen kérés'),
        $endpoint('nulla id', 'search_delete', array('id' => 0), 'test-api-key-123', $loginEnv, 'Érvénytelen kérés'),
        $endpoint('negativ id', 'search_delete', array('id' => -4), 'test-api-key-123', $loginEnv, 'Érvénytelen kérés'),
    ),
    'search_results' => array(
        $endpoint('hianyzo X-API-KEY', 'search_results', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'search_results', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'search_results', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'search_count' => array(
        $endpoint('hianyzo X-API-KEY', 'search_count', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'search_count', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'search_count', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'messages' => array(
        $endpoint('hianyzo X-API-KEY', 'messages', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'messages', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('ervenytelen offset', 'messages', array('offset' => 'abc'), 'test-api-key-123', $loginEnv, 'Érvénytelen offset'),
        $endpoint('negativ offset', 'messages', array('offset' => -1), 'test-api-key-123', $loginEnv, 'Érvénytelen offset'),
        $endpoint('ervenytelen trash', 'messages', array('trash' => 'abc'), 'test-api-key-123', $loginEnv, 'Érvénytelen trash'),
        $endpoint('session nelkul', 'messages', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'messages_thread' => array(
        $endpoint('hianyzo X-API-KEY', 'messages_thread', array('partner_id' => 100001), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'messages_thread', array('partner_id' => 100001), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo partner', 'messages_thread', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen partner'),
        $endpoint('ervenytelen partner', 'messages_thread', array('partner_id' => 'abc'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner'),
        $endpoint('negativ partner', 'messages_thread', array('partner_id' => -1), 'test-api-key-123', $loginEnv, 'Érvénytelen partner'),
        $endpoint('felkurzor', 'messages_thread', array('partner_id' => 100001, 'before_id' => 5), 'test-api-key-123', $loginEnv, 'Érvénytelen kurzor'),
        $endpoint('ket kurzor', 'messages_thread', array('partner_id' => 100001, 'before_id' => 5, 'before_time' => '2026-09-01 12:00:00', 'after_id' => 9, 'after_time' => '2026-09-02 12:00:00'), 'test-api-key-123', $loginEnv, 'Érvénytelen kurzor'),
        $endpoint('ervenytelen trash', 'messages_thread', array('partner_id' => 100001, 'trash' => 'abc'), 'test-api-key-123', $loginEnv, 'Érvénytelen trash'),
        $endpoint('session nelkul', 'messages_thread', array('partner_id' => 100001), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'message_templates' => array(
        $endpoint('hianyzo X-API-KEY', 'message_templates', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'message_templates', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'message_templates', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'messages_send' => array(
        $endpoint('hianyzo X-API-KEY', 'messages_send', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'messages_send', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'messages_send', array('partner_id' => 1, 'text' => 'Szia'), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'message_board' => array(
        $endpoint('hianyzo X-API-KEY', 'message_board', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'message_board', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('ervenytelen before', 'message_board', array('before_id' => 'abc'), 'test-api-key-123', $loginEnv, 'Érvénytelen before_id'),
        $endpoint('session nelkul', 'message_board', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'message_board_online' => array(
        $endpoint('hianyzo X-API-KEY', 'message_board_online', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'message_board_online', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'message_board_online', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'message_board_send' => array(
        $endpoint('hianyzo X-API-KEY', 'message_board_send', array('text' => 'Szia'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'message_board_send', array('text' => 'Szia'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('ures szoveg', 'message_board_send', array('text' => '   '), 'test-api-key-123', $loginEnv, 'Üres a hozzászólás!'),
        $endpoint('ervenytelen parent', 'message_board_send', array('text' => 'Szia', 'parent_id' => 'abc'), 'test-api-key-123', $loginEnv, 'Érvénytelen parent_id'),
        $endpoint('session nelkul', 'message_board_send', array('text' => 'Szia'), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'message_board_report' => array(
        $endpoint('hianyzo X-API-KEY', 'message_board_report', array('message_id' => 1, 'reason' => 'Ez egy indoklás'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'message_board_report', array('message_id' => 1, 'reason' => 'Ez egy indoklás'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('ervenytelen azonosito', 'message_board_report', array('message_id' => 'abc', 'reason' => 'Ez egy indoklás'), 'test-api-key-123', $loginEnv, 'Érvénytelen azonosító'),
        $endpoint('rovid indok', 'message_board_report', array('message_id' => 1, 'reason' => 'rövid'), 'test-api-key-123', $loginEnv, 'Írd le röviden, miért jelented a hozzászólást.'),
        $endpoint('session nelkul', 'message_board_report', array('message_id' => 1, 'reason' => 'Ez egy indoklás'), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'messages_report' => array(
        $endpoint('hianyzo X-API-KEY', 'messages_report', array('partner_id' => 1), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'messages_report', array('partner_id' => 1), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'messages_report', array('partner_id' => 1), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'messages_folder' => array(
        $endpoint('hianyzo X-API-KEY', 'messages_folder', array('partner_id' => 1, 'action' => 'trash'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'messages_folder', array('partner_id' => 1, 'action' => 'trash'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'messages_folder', array('partner_id' => 1, 'action' => 'trash'), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'contacts_add' => array(
        $endpoint('hianyzo X-API-KEY', 'contacts_add', array('partner_id' => 1, 'type' => 'kedvenc'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'contacts_add', array('partner_id' => 1, 'type' => 'kedvenc'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'contacts_add', array('partner_id' => 1, 'type' => 'kedvenc'), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'contacts' => array(
        $endpoint('hianyzo X-API-KEY', 'contacts', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'contacts', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'contacts', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'contacts_remove' => array(
        $endpoint('hianyzo X-API-KEY', 'contacts_remove', array('type' => 'kedvenc', 'partner_ids' => array(2)), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'contacts_remove', array('type' => 'kedvenc', 'partner_ids' => array(2)), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'contacts_remove', array('type' => 'kedvenc', 'partner_ids' => array(2)), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'photo_album' => array(
        $endpoint('hianyzo X-API-KEY', 'photo_album', array('offset' => 0), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'photo_album', array('offset' => 0), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'photo_album', array('offset' => 0), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'photo_upload' => array(
        $endpoint('hianyzo X-API-KEY', 'photo_upload', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'photo_upload', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'photo_upload', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'photo_delete' => array(
        $endpoint('hianyzo X-API-KEY', 'photo_delete', array('photo_id' => 1), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'photo_delete', array('photo_id' => 1), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'photo_delete', array('photo_id' => 1), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'photo_visibility' => array(
        $endpoint('hianyzo X-API-KEY', 'photo_visibility', array('photo_id' => 1, 'visible' => 'private', 'vip' => true), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'photo_visibility', array('photo_id' => 1, 'visible' => 'private', 'vip' => true), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'photo_visibility', array('photo_id' => 1, 'visible' => 'private', 'vip' => true), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'photo_order' => array(
        $endpoint('hianyzo X-API-KEY', 'photo_order', array('photo_ids' => array(1)), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'photo_order', array('photo_ids' => array(1)), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'photo_order', array('photo_ids' => array(1)), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'profile' => array(
        $endpoint('hianyzo X-API-KEY', 'profile', array('member_id' => 1), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'profile', array('member_id' => 1), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'profile', array('member_id' => 1), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'profile_similar' => array(
        $endpoint('hianyzo X-API-KEY', 'profile_similar', array('member_id' => 1), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'profile_similar', array('member_id' => 1), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'profile_similar', array('member_id' => 1), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'profile_report' => array(
        $endpoint('hianyzo X-API-KEY', 'profile_report', array('member_id' => 1, 'reason' => 'Ez egy indoklas.'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'profile_report', array('member_id' => 1, 'reason' => 'Ez egy indoklas.'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'profile_report', array('member_id' => 1, 'reason' => 'Ez egy indoklas.'), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'profile_edit' => array(
        $endpoint('hianyzo X-API-KEY', 'profile_edit', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'profile_edit', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'profile_edit', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'profile_myself' => array(
        $endpoint('hianyzo X-API-KEY', 'profile_myself', array('name' => ''), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'profile_myself', array('name' => ''), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'profile_myself', array('name' => ''), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'profile_ai_bio' => array(
        $endpoint('hianyzo X-API-KEY', 'profile_ai_bio', array('kind' => 'myself', 'facts' => array('name' => 'Anna')), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'profile_ai_bio', array('kind' => 'myself', 'facts' => array('name' => 'Anna')), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'profile_ai_bio', array('kind' => 'myself', 'facts' => array('name' => 'Anna')), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'profile_ideal' => array(
        $endpoint('hianyzo X-API-KEY', 'profile_ideal', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'profile_ideal', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'profile_ideal', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'profile_settings' => array(
        $endpoint('hianyzo X-API-KEY', 'profile_settings', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'profile_settings', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'profile_settings', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'profile_email' => array(
        $endpoint('hianyzo X-API-KEY', 'profile_email', array('email' => 'a@b.hu', 'email_confirm' => 'a@b.hu'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'profile_email', array('email' => 'a@b.hu', 'email_confirm' => 'a@b.hu'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'profile_email', array('email' => 'a@b.hu', 'email_confirm' => 'a@b.hu'), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'wink' => array(
        $endpoint('hianyzo X-API-KEY', 'wink', array('member_id' => 1, 'type' => 1), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'wink', array('member_id' => 1, 'type' => 1), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'wink', array('member_id' => 1, 'type' => 1), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'pair_quiz' => array(
        $endpoint('hianyzo X-API-KEY', 'pair_quiz', array('member_id' => 1), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'pair_quiz', array('member_id' => 1), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'pair_quiz', array('member_id' => 1), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'pair_quiz_submit' => array(
        $endpoint('hianyzo X-API-KEY', 'pair_quiz_submit', array('member_id' => 1), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'pair_quiz_submit', array('member_id' => 1), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'pair_quiz_submit', array('member_id' => 1), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'personality_test' => array(
        $endpoint('hianyzo X-API-KEY', 'personality_test', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'personality_test', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'personality_test', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'personality_test_submit' => array(
        $endpoint('hianyzo X-API-KEY', 'personality_test_submit', array('answers' => array()), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'personality_test_submit', array('answers' => array()), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'personality_test_submit', array('answers' => array()), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'personality_test_reset' => array(
        $endpoint('hianyzo X-API-KEY', 'personality_test_reset', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'personality_test_reset', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'personality_test_reset', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'sms_send' => array(
        $endpoint('hianyzo X-API-KEY', 'sms_send', array('member_id' => 1, 'text' => 'Szia'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'sms_send', array('member_id' => 1, 'text' => 'Szia'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'sms_send', array('member_id' => 1, 'text' => 'Szia'), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'hibernated_alert' => array(
        $endpoint('hianyzo X-API-KEY', 'hibernated_alert', array('member_id' => 1), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'hibernated_alert', array('member_id' => 1), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'hibernated_alert', array('member_id' => 1), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'messages_search' => array(
        $endpoint('hianyzo X-API-KEY', 'messages_search', array('q' => 'ma'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'messages_search', array('q' => 'ma'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'messages_search', array('q' => 'ma'), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'badge_push_mail' => array(
        $endpoint('hianyzo X-API-KEY', 'badge_push_mail', array('member_id' => '123'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('hibas X-API-KEY', 'badge_push_mail', array('member_id' => '123'), 'rossz', $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'badge_push_mail', array('member_id' => '123'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo member_id', 'badge_push_mail', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen member_id'),
        $endpoint('szoveges member_id', 'badge_push_mail', array('member_id' => 'abc'), 'test-api-key-123', $loginEnv, 'Érvénytelen member_id'),
        $endpoint('tul nagy member_id', 'badge_push_mail', array('member_id' => '16777216'), 'test-api-key-123', $loginEnv, 'Érvénytelen member_id'),
        $endpoint('hibas partner_id', 'badge_push_mail', array('member_id' => '123', 'partner_id' => 'abc'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner_id'),
        $endpoint('azonos partner_id', 'badge_push_mail', array('member_id' => '123', 'partner_id' => '123'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner_id'),
    ),
    'badge_push_thread' => array(
        $endpoint('hianyzo X-API-KEY', 'badge_push_thread', array('member_id' => '123', 'partner_id' => '456'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('hibas X-API-KEY', 'badge_push_thread', array('member_id' => '123', 'partner_id' => '456'), 'rossz', $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'badge_push_thread', array('member_id' => '123', 'partner_id' => '456'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo member_id', 'badge_push_thread', array('partner_id' => '456'), 'test-api-key-123', $loginEnv, 'Érvénytelen member_id'),
        $endpoint('hianyzo partner_id', 'badge_push_thread', array('member_id' => '123'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner_id'),
        $endpoint('azonos partner_id', 'badge_push_thread', array('member_id' => '123', 'partner_id' => '123'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner_id'),
        $endpoint('tul nagy partner_id', 'badge_push_thread', array('member_id' => '123', 'partner_id' => '16777216'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner_id'),
    ),
    'badge_push_board' => array(
        $endpoint('hianyzo X-API-KEY', 'badge_push_board', array('member_id' => '123'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'badge_push_board', array('member_id' => '123'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo member_id', 'badge_push_board', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen member_id'),
    ),
    'badge_push_board_online' => array(
        $endpoint('hianyzo X-API-KEY', 'badge_push_board_online', array('member_id' => '123'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'badge_push_board_online', array('member_id' => '123'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo member_id', 'badge_push_board_online', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen member_id'),
    ),
    'badge_push_wink' => array(
        $endpoint('hianyzo X-API-KEY', 'badge_push_wink', array('member_id' => '123', 'partner_id' => '456', 'type' => '1'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'badge_push_wink', array('member_id' => '123', 'partner_id' => '456', 'type' => '1'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo member_id', 'badge_push_wink', array('partner_id' => '456', 'type' => '1'), 'test-api-key-123', $loginEnv, 'Érvénytelen member_id'),
        $endpoint('hianyzo partner_id', 'badge_push_wink', array('member_id' => '123', 'type' => '1'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner_id'),
        $endpoint('azonos partner_id', 'badge_push_wink', array('member_id' => '123', 'partner_id' => '123', 'type' => '1'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner_id'),
        $endpoint('hianyzo type', 'badge_push_wink', array('member_id' => '123', 'partner_id' => '456'), 'test-api-key-123', $loginEnv, 'Érvénytelen típus'),
        $endpoint('type 8', 'badge_push_wink', array('member_id' => '123', 'partner_id' => '456', 'type' => '8'), 'test-api-key-123', $loginEnv, 'Érvénytelen típus'),
    ),
    'badge_push_hibernate' => array(
        $endpoint('hianyzo X-API-KEY', 'badge_push_hibernate', array('member_id' => '123', 'partner_id' => '456'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'badge_push_hibernate', array('member_id' => '123', 'partner_id' => '456'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo member_id', 'badge_push_hibernate', array('partner_id' => '456'), 'test-api-key-123', $loginEnv, 'Érvénytelen member_id'),
        $endpoint('hianyzo partner_id', 'badge_push_hibernate', array('member_id' => '123'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner_id'),
        $endpoint('azonos partner_id', 'badge_push_hibernate', array('member_id' => '123', 'partner_id' => '123'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner_id'),
    ),
    'badge_push_board_reply' => array(
        $endpoint('hianyzo X-API-KEY', 'badge_push_board_reply', array('member_id' => '123', 'partner_id' => '456'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'badge_push_board_reply', array('member_id' => '123', 'partner_id' => '456'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo member_id', 'badge_push_board_reply', array('partner_id' => '456'), 'test-api-key-123', $loginEnv, 'Érvénytelen member_id'),
        $endpoint('hianyzo partner_id', 'badge_push_board_reply', array('member_id' => '123'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner_id'),
        $endpoint('azonos partner_id', 'badge_push_board_reply', array('member_id' => '123', 'partner_id' => '123'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner_id'),
    ),
    'badge_push_new_pic' => array(
        $endpoint('hianyzo X-API-KEY', 'badge_push_new_pic', array('member_id' => '123', 'partner_id' => '456'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'badge_push_new_pic', array('member_id' => '123', 'partner_id' => '456'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo member_id', 'badge_push_new_pic', array('partner_id' => '456'), 'test-api-key-123', $loginEnv, 'Érvénytelen member_id'),
        $endpoint('hianyzo partner_id', 'badge_push_new_pic', array('member_id' => '123'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner_id'),
        $endpoint('azonos partner_id', 'badge_push_new_pic', array('member_id' => '123', 'partner_id' => '123'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner_id'),
    ),
    'badge_push_seen' => array(
        $endpoint('hianyzo X-API-KEY', 'badge_push_seen', array('member_id' => '123', 'partner_id' => '456'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'badge_push_seen', array('member_id' => '123', 'partner_id' => '456'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo member_id', 'badge_push_seen', array('partner_id' => '456'), 'test-api-key-123', $loginEnv, 'Érvénytelen member_id'),
        $endpoint('hianyzo partner_id', 'badge_push_seen', array('member_id' => '123'), 'test-api-key-123', $loginEnv, 'Érvénytelen partner_id'),
        $endpoint('azonos partner_id', 'badge_push_seen', array('member_id' => '123', 'partner_id' => '123'), 'test-api-key-123', $loginEnv, '', true),
        $endpoint('rendszer nezo', 'badge_push_seen', array('member_id' => '123', 'partner_id' => '100000'), 'test-api-key-123', $loginEnv, '', true),
    ),
    'badge_push_event' => array(
        $endpoint('hianyzo X-API-KEY', 'badge_push_event', array('member_id' => '123'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('hibas X-API-KEY', 'badge_push_event', array('member_id' => '123'), 'rossz', $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'badge_push_event', array('member_id' => '123'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo member_id', 'badge_push_event', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen member_id'),
        $endpoint('szoveges member_id', 'badge_push_event', array('member_id' => 'abc'), 'test-api-key-123', $loginEnv, 'Érvénytelen member_id'),
        $endpoint('tul nagy member_id', 'badge_push_event', array('member_id' => '16777216'), 'test-api-key-123', $loginEnv, 'Érvénytelen member_id'),
    ),
    'login_refresh' => array(
        $endpoint('hianyzo X-API-KEY', 'login_refresh', array('refresh_token' => 'abc'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'login_refresh', array('refresh_token' => 'abc'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hibas token forma', 'login_refresh', array('refresh_token' => 'rovid'), 'test-api-key-123', $loginEnv, 'Sikertelen munkamenet-megújítás'),
        $endpoint('ervenytelen push_token_platform', 'login_refresh', array('refresh_token' => 'abc', 'push_token_platform' => 'windows'), 'test-api-key-123', $loginEnv, 'Érvénytelen push_token_platform'),
    ),
    'admin_auth' => array(
        array('kind' => 'auth', 'label' => 'hianyzo fejlec', 'header' => '', 'expected_user' => 'admin', 'expected_pass' => 'secret', 'expect_ok' => false),
        array('kind' => 'auth', 'label' => 'hibas jelszo', 'header' => 'Basic ' . base64_encode('admin:rossz'), 'expected_user' => 'admin', 'expected_pass' => 'secret', 'expect_ok' => false),
        array('kind' => 'auth', 'label' => 'helyes jelszo', 'header' => 'Basic ' . base64_encode('admin:secret'), 'expected_user' => 'admin', 'expected_pass' => 'secret', 'expect_ok' => true),
        array('kind' => 'auth', 'label' => 'Authorization fejlecbol', 'header' => 'Basic ' . base64_encode('admin:secret'), 'expected_user' => 'admin', 'expected_pass' => 'secret', 'expect_ok' => true),
        array('kind' => 'auth', 'label' => 'ures jelszo mindig elutasitva', 'header' => 'Basic ' . base64_encode('admin:'), 'expected_user' => 'admin', 'expected_pass' => '', 'expect_ok' => false),
    ),
    'load_env' => array(
        array('kind' => 'load_env', 'label' => 'meglevo env marad, uj kulcs betoltodik'),
    ),
    'live_endpoint' => array(
        $endpoint('ismeretlen script', 'nincs-ilyen', array(), 'test-live-key', $liveEnv, 'Ismeretlen végpont'),
        $endpoint('ver eleri a minimumot', 'ver', array('version' => 3, 'platform' => 'ios'), 'test-live-key', $liveEnv, '', true),
        $endpoint('hibas api kulcs', 'ver', array('version' => 3, 'platform' => 'ios'), 'rossz', $liveEnv, 'Érvénytelen API kulcs'),
    ),
    'reg_check_name' => array(
        $endpoint('hianyzo X-API-KEY', 'reg_check_name', array('name' => 'Anna'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'reg_check_name', array('name' => 'Anna'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('rovid nev', 'reg_check_name', array('name' => 'ab'), 'test-api-key-123', $loginEnv, 'A keresztnév túl rövid'),
        $endpoint('ures nev', 'reg_check_name', array('name' => ''), 'test-api-key-123', $loginEnv, 'A keresztnév túl rövid'),
    ),
    'reg_check_email' => array(
        $endpoint('hianyzo X-API-KEY', 'reg_check_email', array('email' => 'a@b.hu'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'reg_check_email', array('email' => 'a@b.hu'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('ures email', 'reg_check_email', array('email' => ''), 'test-api-key-123', $loginEnv, 'Érvénytelen email cím'),
        $endpoint('pluszjel a cimben', 'reg_check_email', array('email' => 'a+b'), 'test-api-key-123', $loginEnv, 'Érvénytelen email cím'),
        $endpoint('vesszo a cimben', 'reg_check_email', array('email' => 'a,b@example.com'), 'test-api-key-123', $loginEnv, 'Az email cím nem tartalmazhat vesszőt'),
        array(
            'kind' => 'endpoint',
            'label' => 'gmail.hu figyelmeztetes',
            'script' => 'reg_check_email',
            'method' => 'POST',
            'body' => array('email' => 'gmail.hu'),
            'api_key' => 'test-api-key-123',
            'env' => $loginEnv,
            'expect_error' => 'A cím gmail.hu végződésű, ellenőrizd',
            'expect_status' => 409,
        ),
    ),
    'reg_photo_upload' => array(
        $endpoint('hianyzo X-API-KEY', 'reg_photo_upload', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'reg_photo_upload', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('token nelkul', 'reg_photo_upload', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
        array(
            'kind' => 'endpoint',
            'label' => 'fajl nelkul',
            'script' => 'reg_photo_upload',
            'method' => 'POST',
            'body' => array(),
            'api_key' => 'test-api-key-123',
            'env' => array(
                'API_KEY' => 'test-api-key-123',
                'SESSION_ENC_KEY' => 'test-session-key-32-bytes-long!!',
            ),
            'reg_session' => true,
            'expect_error' => 'Nincs feltöltött fotó',
        ),
    ),
    'reg_photo_crop' => array(
        $endpoint('hianyzo X-API-KEY', 'reg_photo_crop', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'reg_photo_crop', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('token nelkul', 'reg_photo_crop', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
        array(
            'kind' => 'endpoint',
            'label' => 'fajl nelkul',
            'script' => 'reg_photo_crop',
            'method' => 'POST',
            'body' => array(),
            'api_key' => 'test-api-key-123',
            'env' => array(
                'API_KEY' => 'test-api-key-123',
                'SESSION_ENC_KEY' => 'test-session-key-32-bytes-long!!',
            ),
            'reg_session' => true,
            'expect_error' => 'Nincs feltöltött fotó',
        ),
    ),
    'password_reset_confirm' => array(
        $endpoint('hianyzo X-API-KEY', 'password_reset_confirm', array('token' => str_repeat('A1', 16), 'password' => 'Ab1!', 'password_confirm' => 'Ab1!'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'password_reset_confirm', array('token' => str_repeat('A1', 16), 'password' => 'Ab1!', 'password_confirm' => 'Ab1!'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('jelszo elter', 'password_reset_confirm', array('token' => str_repeat('A1', 16), 'password' => 'Ab12', 'password_confirm' => 'Ab13'), 'test-api-key-123', $loginEnv, 'Nem egyezik a két jelszó.'),
        $endpoint('jelszo rovid', 'password_reset_confirm', array('token' => str_repeat('A1', 16), 'password' => 'Ab1', 'password_confirm' => 'Ab1'), 'test-api-key-123', $loginEnv, 'Hibás jelszó. Legalább 4, legfeljebb 20 karakteres legyen, és ékezet nélküli betűket, számokat és !@#$% karaktereket használhatsz.'),
        $endpoint('rovid token', 'password_reset_confirm', array('token' => 'AB', 'password' => 'Ab1!', 'password_confirm' => 'Ab1!'), 'test-api-key-123', $loginEnv, 'Sajnos ez az email cím nem található.'),
    ),
    'password_reset' => array(
        $endpoint('hianyzo X-API-KEY', 'password_reset', array('email' => 'a@b.hu'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'password_reset', array('email' => 'a@b.hu'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('ures email', 'password_reset', array('email' => ''), 'test-api-key-123', $loginEnv, 'Nincs ilyen élő e-mail cím az adatbázisban! Ellenőrizd, hogy jó emailcímet írtál-e be.'),
        $endpoint('nem email', 'password_reset', array('email' => 'nem-email'), 'test-api-key-123', $loginEnv, 'Nincs ilyen élő e-mail cím az adatbázisban! Ellenőrizd, hogy jó emailcímet írtál-e be.'),
    ),
    'reg_resend_email' => array(
        $endpoint('hianyzo X-API-KEY', 'reg_resend_email', array('email' => 'a@b.hu'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'reg_resend_email', array('email' => 'a@b.hu'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('ures email', 'reg_resend_email', array('email' => ''), 'test-api-key-123', $loginEnv, 'Érvénytelen email cím'),
        $endpoint('nem email', 'reg_resend_email', array('email' => 'nem-email'), 'test-api-key-123', $loginEnv, 'Érvénytelen email cím'),
    ),
    'reg_get_county' => array(
        $endpoint('hianyzo X-API-KEY', 'reg_get_county', array('id' => '0'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'reg_get_county', array('id' => '0'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo id', 'reg_get_county', array(), 'test-api-key-123', $loginEnv, 'Hibás paraméter.'),
        $endpoint('szoveges id', 'reg_get_county', array('id' => 'abc'), 'test-api-key-123', $loginEnv, 'Hibás paraméter.'),
        $endpoint('negativ id', 'reg_get_county', array('id' => '-1'), 'test-api-key-123', $loginEnv, 'Hibás paraméter.'),
    ),
    'reg_get_city' => array(
        $endpoint('hianyzo X-API-KEY', 'reg_get_city', array('id' => '5'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'reg_get_city', array('id' => '5'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo id', 'reg_get_city', array(), 'test-api-key-123', $loginEnv, 'Hibás paraméter.'),
        $endpoint('szoveges id', 'reg_get_city', array('id' => 'abc'), 'test-api-key-123', $loginEnv, 'Hibás paraméter.'),
        $endpoint('budapest keruletek', 'reg_get_city', array('id' => '5'), 'test-api-key-123', $loginEnv, '', true),
    ),
    'coupon_redeem' => array(
        $endpoint('hianyzo X-API-KEY', 'coupon_redeem', array('id' => 1), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'coupon_redeem', array('id' => 1), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'coupon_redeem', array('id' => 1), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'play_status' => array(
        $endpoint('hianyzo X-API-KEY', 'play_status', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'play_status', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'play_status', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'play_cancel' => array(
        $endpoint('hianyzo X-API-KEY', 'play_cancel', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'play_cancel', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'play_cancel', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'play_rtdn' => array(
        $endpoint('GET metodus', 'play_rtdn', array(), null, array('PLAY_RTDN_TOKEN' => 'test-play-token'), 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('token nelkul', 'play_rtdn', array(), null, array('PLAY_RTDN_TOKEN' => 'test-play-token'), 'Érvénytelen token'),
        $endpoint('rossz token', 'play_rtdn', array('token' => 'rossz'), null, array('PLAY_RTDN_TOKEN' => 'test-play-token'), 'Érvénytelen token'),
        $endpoint('teszt ertesites', 'play_rtdn', array(
            'token' => 'test-play-token',
            'message' => array('data' => base64_encode('{"packageName":"hu.ducitars.app","testNotification":{"version":"1.0"}}')),
        ), null, array('PLAY_RTDN_TOKEN' => 'test-play-token', 'PLAY_PACKAGE_NAME' => 'hu.ducitars.app'), '', true),
    ),
    'apple_purchase' => array(
        $endpoint('hianyzo X-API-KEY', 'apple_purchase', array('transaction_id' => '2000001270303790'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'apple_purchase', array('transaction_id' => '2000001270303790'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'apple_purchase', array('transaction_id' => '2000001270303790'), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'apple_status' => array(
        $endpoint('hianyzo X-API-KEY', 'apple_status', array(), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'apple_status', array(), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('session nelkul', 'apple_status', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen vagy hiányzó token'),
    ),
    'apple_ipn' => array(
        $endpoint('GET metodus', 'apple_ipn', array(), null, array('APPLE_SHARED_SECRET' => 'test-apple-secret'), 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('titok nelkul', 'apple_ipn', array(), null, array('APPLE_SHARED_SECRET' => ''), 'Érvénytelen titok'),
        $endpoint('rossz titok', 'apple_ipn', array('password' => 'rossz'), null, array('APPLE_SHARED_SECRET' => 'test-apple-secret'), 'Érvénytelen titok'),
        $endpoint('sandbox az elesen', 'apple_ipn', array(
            'password' => 'test-apple-secret',
            'notification_type' => 'INITIAL_BUY',
            'environment' => 'Sandbox',
            'bid' => 'hu.ducitars.app',
        ), null, array('APPLE_SHARED_SECRET' => 'test-apple-secret', 'APPLE_BUNDLE_ID' => 'hu.ducitars.app'), '', true),
    ),
    'apple_ipn_sandbox' => array(
        $endpoint('GET metodus', 'apple_ipn_sandbox', array(), null, array('APPLE_SHARED_SECRET' => 'test-apple-secret'), 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('eles a sandboxon', 'apple_ipn_sandbox', array(
            'password' => 'test-apple-secret',
            'notification_type' => 'INITIAL_BUY',
            'environment' => 'PROD',
            'bid' => 'hu.ducitars.app',
        ), null, array('APPLE_SHARED_SECRET' => 'test-apple-secret', 'APPLE_BUNDLE_ID' => 'hu.ducitars.app'), '', true),
    ),
    'reg_handler' => array(
        $endpoint('hianyzo X-API-KEY', 'reg_handler', array('step' => '1'), null, $loginEnv, 'Érvénytelen API kulcs'),
        $endpoint('GET metodus', 'reg_handler', array('step' => '1'), 'test-api-key-123', $loginEnv, 'Nem engedélyezett metódus', false, 'GET'),
        $endpoint('hianyzo lepes', 'reg_handler', array(), 'test-api-key-123', $loginEnv, 'Érvénytelen lépés'),
        $endpoint('nulla lepes', 'reg_handler', array('step' => '0'), 'test-api-key-123', $loginEnv, 'Érvénytelen lépés'),
        $endpoint('kilences lepes', 'reg_handler', array('step' => '9'), 'test-api-key-123', $loginEnv, 'Érvénytelen lépés'),
    ),
);
