<?php
/**
 * Admin push-próba lépései. Ugyanaz a cím, szöveg és navigáció, mint az
 * éles küldés, levél és eseménynapló nélkül. Az FCM-et a hívó indítja.
 */

require_once __DIR__ . '/wink.php';
require_once __DIR__ . '/contacts_add.php';
require_once __DIR__ . '/message_board.php';
require_once __DIR__ . '/pair_quiz.php';
require_once __DIR__ . '/badge_push.php';

/**
 * A látható próba ezekhez a fogadói oszlopokhoz kötött. null: nincs kapcsoló.
 */
function push_test_column(string $tool): ?string
{
    return match ($tool) {
        'mail_text', 'mail_photo', 'wink', 'pair_quiz', 'pair_quiz_reply', 'board_reply' => 'alert_push_mail',
        'favourite' => 'alert_push_favourite',
        'seen' => 'alert_push_seen_me',
        default => null,
    };
}

/** A státusz adattáblája. Ismeretlen státusznál a látható push nem mehet ki. */
function push_test_datas_table(string $status): ?string
{
    return badge_push_datas_table($status);
}

/** A próba tálcán megjelenik-e, ha a fogadó kapcsolója engedi. */
function push_test_is_visible(string $tool): bool
{
    $plan = push_test_steps($tool, 1, 2, 'Anna', '2099-01-01 00:00:00', '2026-01-01 00:00:00', 1);
    foreach ($plan['steps'] ?? array() as $step) {
        if ($step['alert'] === true) {
            return true;
        }
    }
    return false;
}

/**
 * sender: kell küldő azonosító. name: a neve a szövegbe kerül.
 * subscription: a fogadó előfizetése választ szöveget.
 * extra: type (flört 1–7), különben üres.
 *
 * @return array<string, array{sender: bool, name: bool, subscription: bool, extra: string}>
 */
function push_test_spec(): array
{
    $person = array('sender' => true, 'name' => true, 'subscription' => false, 'extra' => '');
    $alone = array('sender' => false, 'name' => false, 'subscription' => false, 'extra' => '');
    return array(
        'mail_text' => $person,
        'mail_photo' => $person,
        'wink' => array('sender' => true, 'name' => true, 'subscription' => false, 'extra' => 'type'),
        'favourite' => array('sender' => true, 'name' => true, 'subscription' => true, 'extra' => ''),
        'seen' => array('sender' => true, 'name' => true, 'subscription' => true, 'extra' => ''),
        'pair_quiz' => $person,
        'pair_quiz_reply' => $person,
        'hibernate' => $person,
        'board_reply' => $person,
        'new_pic' => $person,
        'inbox' => $alone,
        'contacts_event' => $alone,
        'thread_silent' => array('sender' => true, 'name' => false, 'subscription' => false, 'extra' => ''),
        'menu_silent' => $alone,
        'board' => $alone,
        'board_online' => $alone,
        'contacts_silent' => $alone,
    );
}

/**
 * A tárolt név úgy kerül a szövegbe, ahogy az éles ág olvassa.
 * A levél és a kedvenc nem dekódol HTML-entitást, a többi igen.
 */
function push_test_display_name(string $tool, string $stored): string
{
    $utf = from_db_charset($stored);
    $spec = push_test_spec();
    if (!isset($spec[$tool]) || $spec[$tool]['name'] !== true) {
        return '';
    }
    if ($tool === 'mail_text' || $tool === 'mail_photo' || $tool === 'favourite') {
        return $utf;
    }
    return profile_plain($utf);
}

/**
 * @return array{error: string}|array{value: int}
 */
function push_test_extra(string $tool, string $raw): array
{
    $spec = push_test_spec();
    $kind = $spec[$tool]['extra'] ?? '';
    if ($kind === '') {
        return array('value' => 0);
    }
    $text = trim($raw);
    if ($kind === 'type') {
        if (preg_match('/^[1-7]$/', $text) !== 1) {
            return array('error' => 'Érvénytelen típus');
        }
        return array('value' => (int) $text);
    }
    return array('error' => 'Érvénytelen mező');
}

/**
 * @return array{alert: bool, silent: bool, navigation: string, title: string, body: string}
 */
function push_test_step(bool $alert, bool $silent, string $navigation, string $title, string $body): array
{
    return array(
        'alert' => $alert,
        'silent' => $silent,
        'navigation' => $navigation,
        'title' => $title,
        'body' => $body,
    );
}

function push_test_person(string $name): string
{
    $name = trim($name);
    return $name === '' ? 'Valaki' : $name;
}

/**
 * $alertOn hamis: a kapcsolóhoz kötött látható lépés csendes marad,
 * ahogy az éles küldés is teszi, ha az oszlop nem yes.
 *
 * @return array{error: string}|array{steps: list<array{alert: bool, silent: bool, navigation: string, title: string, body: string}>}
 */
function push_test_steps(
    string $tool,
    int $recipientId,
    int $senderId,
    string $senderName,
    string $subscriptionTime,
    string $now,
    int $extra,
    bool $alertOn = true
): array {
    $spec = push_test_spec();
    if (!isset($spec[$tool])) {
        return array('error' => 'Ismeretlen push');
    }
    if ($recipientId < 1 || $recipientId > 16777215) {
        return array('error' => 'Érvénytelen fogadó');
    }
    $row = $spec[$tool];
    if ($row['sender']) {
        if ($senderId < 1 || $senderId > 16777215 || $senderId === $recipientId) {
            return array('error' => 'Érvénytelen küldő');
        }
    }
    $menu = push_test_step(false, false, '/menu', '', '');
    $steps = array();
    if ($tool === 'mail_text' || $tool === 'mail_photo') {
        $copy = mail_send_alert_copy($senderName, $tool === 'mail_photo');
        $steps[] = push_test_step(true, false, '/uzeneteim/' . $senderId, $copy[0], $copy[1]);
        $steps[] = $menu;
    } elseif ($tool === 'wink') {
        if ($extra < WINK_TYPE_MIN || $extra > WINK_TYPE_MAX) {
            return array('error' => 'Érvénytelen típus');
        }
        $name = push_test_person($senderName);
        $steps[] = push_test_step(true, false, '/uzeneteim/' . $senderId, $name, wink_push_body($extra));
        $steps[] = $menu;
    } elseif ($tool === 'favourite') {
        $copy = contacts_add_push_copy(mail_send_is_subscribed($subscriptionTime, $now), $senderName, $senderId);
        $steps[] = push_test_step(true, false, $copy[2], $copy[0], $copy[1]);
    } elseif ($tool === 'seen') {
        $copy = profile_seen_push_copy($subscriptionTime > $now, $senderName, $senderId);
        $steps[] = push_test_step(true, false, $copy[2], $copy[0], $copy[1]);
        $steps[] = $menu;
    } elseif ($tool === 'pair_quiz' || $tool === 'pair_quiz_reply') {
        $copy = pair_quiz_push_copy($senderName, $tool === 'pair_quiz_reply');
        $steps[] = push_test_step(true, false, '/uzeneteim/' . $senderId, $copy[0], $copy[1]);
        $steps[] = $menu;
    } elseif ($tool === 'hibernate') {
        $copy = badge_push_hibernate_copy($senderName, $senderId);
        $steps[] = push_test_step(true, false, $copy[2], $copy[0], $copy[1]);
    } elseif ($tool === 'board_reply') {
        $copy = badge_push_board_reply_copy($senderName);
        $steps[] = push_test_step(true, false, $copy[2], $copy[0], $copy[1]);
    } elseif ($tool === 'new_pic') {
        $copy = badge_push_new_pic_copy($senderName, $senderId);
        $steps[] = push_test_step(true, false, $copy[2], $copy[0], $copy[1]);
    } elseif ($tool === 'inbox') {
        $steps[] = push_test_step(true, false, '/uzeneteim', 'Új üzeneted érkezett', 'Nyisd meg az üzeneteidet.');
    } elseif ($tool === 'contacts_event') {
        $steps[] = push_test_step(true, false, '/kapcsolataim', 'Új a Kapcsolataimban', 'Valaki kapcsolatba lépett veled.');
    } elseif ($tool === 'thread_silent') {
        $steps[] = push_test_step(false, false, '/uzeneteim/' . $senderId, '', '');
    } elseif ($tool === 'menu_silent') {
        $steps[] = $menu;
    } elseif ($tool === 'board') {
        $steps[] = push_test_step(false, true, MESSAGE_BOARD_NAV_WALL, '', '');
    } elseif ($tool === 'board_online') {
        $steps[] = push_test_step(false, true, MESSAGE_BOARD_NAV_ONLINE, '', '');
    } else {
        $steps[] = push_test_step(false, false, '/kapcsolataim', '', '');
    }
    if (!$alertOn && push_test_column($tool) !== null) {
        $steps = push_test_muted($tool, $steps);
    }
    return array('steps' => $steps);
}

/**
 * Kikapcsolt kapcsolónál a tálca kimarad. A levél, a flört, a párkérdés
 * és az üzenőfali válasz csendes adatot hagy, a kedvenc a kapcsolatlistát,
 * a megtekintés csak a menüt.
 *
 * @param list<array{alert: bool, silent: bool, navigation: string, title: string, body: string}> $steps
 * @return list<array{alert: bool, silent: bool, navigation: string, title: string, body: string}>
 */
function push_test_muted(string $tool, array $steps): array
{
    if ($tool === 'favourite') {
        return array(push_test_step(false, false, '/kapcsolataim', '', ''));
    }
    if ($tool === 'seen') {
        return array(push_test_step(false, false, '/menu', '', ''));
    }
    if (isset($steps[0]) && $steps[0]['alert'] === true) {
        $steps[0]['alert'] = false;
        $steps[0]['title'] = '';
        $steps[0]['body'] = '';
    }
    return $steps;
}
