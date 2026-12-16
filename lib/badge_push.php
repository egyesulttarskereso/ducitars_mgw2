<?php
/**
 * Badge push. Új levél vagy kapcsolati esemény beszúrása után:
 *   badge_push_member($memberId, '/uzeneteim');
 *   badge_push_member($memberId, '/kapcsolataim');
 * Szálfrissítés, a partner id-ja a navigációban:
 *   badge_push_thread($memberId, $partnerId, false);
 * Online tagnak is megy. Nincs napszakhoz kötött némítás.
 * A látható magyar mondatok a *_copy függvényekben vannak.
 * A www.ducitars.hu a mgw2_badge_push($url, $apiKey, $memberId, $partnerId)
 * hívással választ végpontot. A member_id a címzett, a partner_id a másik tag.
 */

require_once __DIR__ . '/badge_counts.php';
require_once __DIR__ . '/fcm_v1.php';

/**
 * @param array{unread_messages: int, new_events: int, remaining_mails?: int} $counts
 * @param array{ok: bool, status: int, message_id: string, error: string, unregistered: bool} $result
 */
function badge_fcm_log_message(int $memberId, array $counts, array $result, string $token): string
{
    $detail = $result['ok']
        ? 'id=' . $result['message_id']
        : 'error=' . str_replace(array("\r", "\n"), ' ', $result['error']);
    $line = 'member=' . $memberId
        . ' unread=' . $counts['unread_messages']
        . ' events=' . $counts['new_events']
        . ' remaining=' . ($counts['remaining_mails'] ?? 0)
        . ' status=' . $result['status']
        . ' ' . $detail;
    return fcm_redact_token($line, $token);
}

/** @return array<string, mixed> */
function badge_body_array(): array
{
    $raw = file_get_contents('php://input');
    $json = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    if (is_array($json)) {
        return $json;
    }
    return is_array($_POST) ? $_POST : array();
}

/** JSON szám vagy számjegy-sztring. Hibás érték: null. */
function badge_parse_id(mixed $value): ?int
{
    if (is_int($value)) {
        $text = (string) $value;
    } elseif (is_string($value)) {
        $text = trim($value);
    } else {
        $text = '';
    }
    if (preg_match('/^[1-9][0-9]{0,7}$/', $text) !== 1) {
        return null;
    }
    $id = (int) $text;
    if ($id > 16777215) {
        return null;
    }
    return $id;
}

/** JSON szám vagy számjegy-sztring. Hibás értéknél 400-at küld. */
function badge_member_id_from_body(): int
{
    $body = badge_body_array();
    $id = badge_parse_id($body['member_id'] ?? null);
    if ($id === null) {
        json_response(array('success' => false, 'error' => 'Érvénytelen member_id'), 400);
    }
    return $id;
}

/**
 * A member_id kötelező. A partner_id a szál másik tagja.
 * $partnerRequired hamisnál a hiányzó partner 0.
 *
 * @return array{member_id: int, partner_id: int}
 */
function badge_thread_ids_from_body(bool $partnerRequired): array
{
    $body = badge_body_array();
    $memberId = badge_parse_id($body['member_id'] ?? null);
    if ($memberId === null) {
        json_response(array('success' => false, 'error' => 'Érvénytelen member_id'), 400);
    }
    $hasPartner = array_key_exists('partner_id', $body) && $body['partner_id'] !== '' && $body['partner_id'] !== null;
    if (!$hasPartner) {
        if ($partnerRequired) {
            json_response(array('success' => false, 'error' => 'Érvénytelen partner_id'), 400);
        }
        return array('member_id' => $memberId, 'partner_id' => 0);
    }
    $partnerId = badge_parse_id($body['partner_id']);
    if ($partnerId === null || $partnerId === $memberId) {
        json_response(array('success' => false, 'error' => 'Érvénytelen partner_id'), 400);
    }
    return array('member_id' => $memberId, 'partner_id' => $partnerId);
}

function badge_push_read_token(int $memberId): ?string
{
    $stmt = db()->prepare('SELECT push_token_id FROM members_datas WHERE id = ?');
    if ($stmt === false) {
        app_log('fcm', 'member=' . $memberId . ' token read errno=' . db()->errno);
        return null;
    }
    $stmt->bind_param('i', $memberId);
    if (!$stmt->execute()) {
        app_log('fcm', 'member=' . $memberId . ' token read errno=' . $stmt->errno);
        $stmt->close();
        return null;
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!is_array($row) || !isset($row['push_token_id'])) {
        return '';
    }
    return trim((string) $row['push_token_id']);
}

function badge_push_forget_token(int $memberId): void
{
    $empty = '';
    $clear = db()->prepare('UPDATE members_datas SET push_token_id = ?, push_token_platform = NULL WHERE id = ?');
    if ($clear === false) {
        app_log('fcm', 'member=' . $memberId . ' token clear errno=' . db()->errno);
        return;
    }
    $clear->bind_param('si', $empty, $memberId);
    if (!$clear->execute()) {
        app_log('fcm', 'member=' . $memberId . ' token clear errno=' . $clear->errno);
    }
    $clear->close();
}

function badge_push_deliver(int $memberId, string $navigation, bool $alert, string $title, string $body): void
{
    $token = badge_push_read_token($memberId);
    if ($token === null) {
        return;
    }
    if ($token === '') {
        app_log('fcm', 'member=' . $memberId . ' skip no token');
        return;
    }

    // A számláló és a Google-hívás előtt. Ha a webes hívó közben bont, ez a sor megmarad.
    app_log('fcm', 'member=' . $memberId . ' begin alert=' . ($alert ? '1' : '0') . ' nav=' . $navigation);

    $counts = badge_counts_for_member($memberId, false);
    if ($counts === null) {
        app_log('fcm', 'member=' . $memberId . ' skip counts');
        return;
    }

    $result = fcm_send_badge($token, $counts, $navigation, $title, $body, $alert);
    app_log('fcm', badge_fcm_log_message($memberId, $counts, $result, $token));

    if ($result['unregistered']) {
        badge_push_forget_token($memberId);
    }
}

function badge_push_member(int $memberId, string $navigation): void
{
    if ($navigation !== '/uzeneteim' && $navigation !== '/kapcsolataim') {
        return;
    }

    $copy = $navigation === '/uzeneteim'
        ? array('Új üzeneted érkezett', 'Nyisd meg az üzeneteidet.')
        : array('Új a Kapcsolataimban', 'Valaki kapcsolatba lépett veled.');
    badge_push_deliver($memberId, $navigation, true, $copy[0], $copy[1]);
}

/**
 * A $memberId appja frissíti a $partnerId szálát, ha az nyitva van.
 * $alert hamis: nincs tálcaértesítés. A data ugyanaz, mint a látható levélnél.
 */
function badge_push_thread(int $memberId, int $partnerId, bool $alert, string $title = '', string $body = ''): void
{
    if ($memberId < 1 || $partnerId < 1 || $memberId > 16777215 || $partnerId > 16777215 || $memberId === $partnerId) {
        return;
    }
    badge_push_deliver($memberId, '/uzeneteim/' . $partnerId, $alert, $title, $body);
}

/**
 * Üzenőfal csendes push. $online hamis: a fal lapja. Igaz: a jelenlévők.
 * Nincs jelvényszám. A hívó választja ki a címzetteket.
 */
function badge_push_board(int $memberId, bool $online): void
{
    if ($memberId < 1 || $memberId > 16777215) {
        return;
    }
    $navigation = $online ? '/profilom/uzenofal/online' : '/profilom/uzenofal';
    badge_push_silent($memberId, $navigation);
}

/**
 * Csendes data push. Nincs jelvény, nincs tálca. A sikertelen küldés
 * nem dob hibát a hívónak. Üres tokennél nincs napló: a webes tag így jár.
 */
function badge_push_silent(int $memberId, string $navigation): void
{
    if ($memberId < 1 || $navigation === '') {
        return;
    }
    $token = badge_push_read_token($memberId);
    if ($token === null || $token === '') {
        return;
    }
    $result = fcm_send_silent($token, $navigation);
    if (!$result['ok']) {
        app_log('fcm', 'member=' . $memberId . ' silent status=' . $result['status']);
    }
    if ($result['unregistered']) {
        badge_push_forget_token($memberId);
    }
}

/** Egy sor, elsődleges kulcsra. Hiba vagy üres találat: null. A kérés nem áll meg. */
function badge_push_one(string $sql, int $id, bool $slave): ?array
{
    $db = db($slave);
    $stmt = $db->prepare($sql);
    if ($stmt === false) {
        app_log('fcm', 'id=' . $id . ' prepare errno=' . $db->errno);
        return null;
    }
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) {
        app_log('fcm', 'id=' . $id . ' exec errno=' . $stmt->errno);
        $stmt->close();
        return null;
    }
    $result = $stmt->get_result();
    if ($result === false) {
        app_log('fcm', 'id=' . $id . ' result errno=' . $stmt->errno);
        $stmt->close();
        return null;
    }
    $row = $result->fetch_assoc();
    $stmt->close();
    return is_array($row) ? $row : null;
}

/** A members.name latin1. Üres és hibás olvasás üres sztring, a cím ilyenkor Valaki. */
function badge_push_plain_name(int $memberId): string
{
    $row = badge_push_one('SELECT name FROM members WHERE id = ? LIMIT 1', $memberId, false);
    if ($row === null) {
        return '';
    }
    return html_entity_decode(from_db_charset((string) $row['name']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function badge_push_title(string $plainName): string
{
    $name = trim($plainName);
    return $name === '' ? 'Valaki' : $name;
}

/**
 * Az alert_new_pic csak active és hibernated adattáblán él.
 * Más státusz, hiányzó sor vagy nem yes: a push nem megy.
 */
function badge_push_flag_yes(string $status, ?string $flag): bool
{
    if ($status !== 'active' && $status !== 'hibernated') {
        return false;
    }
    return $flag === 'yes';
}

/** A státusz adattáblája. Az alert_push_mail mind a háromban él. */
function badge_push_datas_table(string $status): ?string
{
    return match ($status) {
        'active', 'registered', 'gold' => 'members_datas',
        'hibernated' => 'members_datas_hibernated',
        'deleted' => 'members_datas_archive',
        default => null,
    };
}

/**
 * Látható levél, flört, párkérdés és üzenőfali válasz.
 * Ismeretlen státusz, hiányzó sor vagy nem yes: nem megy ki.
 */
function badge_push_mail_allowed(int $memberId): bool
{
    $member = badge_push_one('SELECT status FROM members WHERE id = ? LIMIT 1', $memberId, false);
    if ($member === null) {
        return false;
    }
    $table = badge_push_datas_table((string) $member['status']);
    if ($table === null) {
        return false;
    }
    $row = badge_push_one(
        'SELECT alert_push_mail FROM ' . $table . ' WHERE id = ? LIMIT 1',
        $memberId,
        true
    );
    if ($row === null) {
        return false;
    }
    return (string) $row['alert_push_mail'] === 'yes';
}

function badge_push_new_pic_allowed(int $memberId): bool
{
    $member = badge_push_one('SELECT status FROM members WHERE id = ? LIMIT 1', $memberId, false);
    if ($member === null) {
        return false;
    }
    $status = (string) $member['status'];
    if ($status === 'active') {
        $table = 'members_datas';
    } elseif ($status === 'hibernated') {
        $table = 'members_datas_hibernated';
    } else {
        return false;
    }
    $row = badge_push_one(
        'SELECT alert_new_pic FROM ' . $table . ' WHERE id = ? LIMIT 1',
        $memberId,
        true
    );
    if ($row === null) {
        return false;
    }
    return badge_push_flag_yes($status, (string) $row['alert_new_pic']);
}

/**
 * Látható push a partner adatlapjára. A cím a partner neve.
 *
 * @return array{0: string, 1: string, 2: string}
 */
function badge_push_hibernate_copy(string $plainName, int $partnerId): array
{
    return array(badge_push_title($plainName), 'Visszatért a hibernálásból!', '/adatlap/' . $partnerId . '/');
}

/**
 * Látható push a megszólított hozzászólás szerzőjének. A cím a válaszoló neve.
 *
 * @return array{0: string, 1: string, 2: string}
 */
function badge_push_board_reply_copy(string $plainName): array
{
    return array(badge_push_title($plainName), 'Válaszolt neked az üzenőfalon.', '/profilom/uzenofal');
}

/**
 * Látható push új profilképről. A cím a feltöltő neve.
 *
 * @return array{0: string, 1: string, 2: string}
 */
function badge_push_new_pic_copy(string $plainName, int $partnerId): array
{
    return array(
        badge_push_title($plainName),
        'Az imént új képe(ke)t töltött fel magáról.',
        '/adatlap/' . $partnerId . '/',
    );
}

/** @param array{0: string, 1: string, 2: string} $copy */
function badge_push_named(int $memberId, int $partnerId, array $copy): void
{
    if ($memberId < 1 || $partnerId < 1 || $memberId > 16777215 || $partnerId > 16777215 || $memberId === $partnerId) {
        return;
    }
    badge_push_deliver($memberId, $copy[2], true, $copy[0], $copy[1]);
}

function badge_push_hibernate(int $memberId, int $partnerId): void
{
    badge_push_named($memberId, $partnerId, badge_push_hibernate_copy(badge_push_plain_name($partnerId), $partnerId));
}

function badge_push_board_reply(int $memberId, int $partnerId): void
{
    if (!badge_push_mail_allowed($memberId)) {
        return;
    }
    badge_push_named($memberId, $partnerId, badge_push_board_reply_copy(badge_push_plain_name($partnerId)));
}

function badge_push_new_pic(int $memberId, int $partnerId): void
{
    if (!badge_push_new_pic_allowed($memberId)) {
        return;
    }
    badge_push_named($memberId, $partnerId, badge_push_new_pic_copy(badge_push_plain_name($partnerId), $partnerId));
}

/**
 * Látható megtekintés-push a web és az app adatlapja után.
 * Nem ír naplót. A néző a partner_id. Rendszer-néző, saját magát
 * néző hívás, ismeretlen státusz vagy hiányzó sor: nincs FCM.
 * A kapcsoló yes és 5 percen belül legfeljebb 10 megnez: látható
 * értesítés. Utána, és a kikapcsolt kapcsolónál vagy a plafon felett
 * is, csendes /menu.
 */
function badge_push_seen(int $memberId, int $partnerId): void
{
    if ($memberId < 1 || $partnerId < 1 || $memberId > 16777215 || $partnerId > 16777215 || $memberId === $partnerId) {
        return;
    }
    require_once __DIR__ . '/profile.php';
    if (profile_view_exempt($partnerId)) {
        return;
    }
    $member = badge_push_one('SELECT status FROM members WHERE id = ? LIMIT 1', $memberId, false);
    if ($member === null) {
        return;
    }
    $table = badge_push_datas_table((string) $member['status']);
    if ($table === null) {
        return;
    }
    $row = badge_push_one(
        'SELECT alert_push_seen_me, subscription_time FROM ' . $table . ' WHERE id = ? LIMIT 1',
        $memberId,
        false
    );
    if ($row === null) {
        return;
    }
    if ((string) $row['alert_push_seen_me'] === 'yes') {
        $recent = badge_push_one(profile_seen_push_sql(), $memberId, false);
        // Olvasási hiba: a látható push kimarad, a csendes menü megmarad.
        $count = is_array($recent) ? (int) $recent['c'] : 11;
        if ($count <= 10) {
            $vip = (string) $row['subscription_time'] > date('Y-m-d H:i:s');
            $copy = profile_seen_push_copy($vip, badge_push_plain_name($partnerId), $partnerId);
            badge_push_deliver($memberId, $copy[2], true, $copy[0], $copy[1]);
        }
    }
    badge_push_deliver($memberId, '/menu', false, '', '');
}
