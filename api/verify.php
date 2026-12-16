<?php
/**
 * GET /verify
 *
 * Ellenőrzi, hogy az X-USER-AUTH még élő belépett session-e. Kell
 * X-API-KEY és require_user_auth. A válasz a login.php által UTF-8-ban
 * elmentett sess_member_all_data néhány mezője. Itt nincs adatbázis-olvasás,
 * és a mezőkön nem szabad újra from_db_charset-et hívni.
 *
 * Checks that X-USER-AUTH is still a live logged-in session. Requires
 * X-API-KEY and require_user_auth. The response is a few fields from
 * sess_member_all_data, which login.php already stored as UTF-8. There is
 * no database read, and from_db_charset must not be applied again.
 *
 * Fejlécek / Headers: X-API-KEY, X-USER-AUTH
 * 200: { authenticated: true, user: { id, email, name } }
 * 401: { authenticated: false, error } — hiányzó vagy érvénytelen session
 *      missing or invalid session
 *
 * A teljes séma: AUTH.md. The full scheme is in AUTH.md.
 */

require_once __DIR__ . '/../config.inc.php';
require_once __DIR__ . '/../library.inc.php';
mgw2_api('verify');
require_once __DIR__ . '/../lib/session_token.php';

require_api_key();
require_user_auth();

// A profil a login.php sess_member_all_data tömbjében van, már UTF-8-ban.
// Második from_db_charset kettős konverzió lenne.
// The profile is in login.php's sess_member_all_data array, already UTF-8.
// A second from_db_charset would double-convert the text.
$memberData = isset($_SESSION['sess_member_all_data']) ? $_SESSION['sess_member_all_data'] : array();

json_response(array(
    'authenticated' => true,
    'user' => array(
        'id' => $_SESSION['sess_member_id'],
        'email' => isset($memberData['m_email']) ? $memberData['m_email'] : null,
        'name' => isset($memberData['m_name']) ? $memberData['m_name'] : null,
    ),
));
