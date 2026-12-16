<?php
/**
 * Egy helyi mail() próba a /admin felületről. Nem SES.
 * A script.php tölti be a configot és a library-t. Közvetlen híváskor itt is
 * kell a Basic Auth, különben a próba auth nélkül is levelet küldene.
 */

if (!function_exists('send_site_mail')) {
    require_once __DIR__ . '/../config.inc.php';
    require_once __DIR__ . '/../library.inc.php';
}
require_admin_basic_auth();

$to = 'tarhelyem@gmail.com';
$from = NOREPLY_MAIL_ADDRESS;
$alert = defined('SPAM_ALERT_EMAIL') ? trim((string) SPAM_ALERT_EMAIL) : '';
$stamp = (new DateTimeImmutable('now', new DateTimeZone('Europe/Budapest')))->format('Y-m-d H:i:s');

echo "sendmail_path: " . (string) ini_get('sendmail_path') . "\n";
echo "sendmail_from: " . (string) ini_get('sendmail_from') . "\n";
echo "feladó: {$from}\n";
echo "címzett: {$to}\n";
echo "spamjelző cím: {$alert}\n";
echo "idő: {$stamp}\n\n";

$directSubject = 'MGW2 mail() próba ' . $stamp;
$directBody = "Közvetlen PHP mail(). Ha ez megjött, a szerver helyi útja él.\n";
$directHeaders = "From: {$from}\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8";
$direct = mail($to, $directSubject, $directBody, $directHeaders);
echo $direct ? "PASS: közvetlen mail() igaz\n" : "FAIL: közvetlen mail() hamis\n";

$wrapped = send_site_mail(
    $to,
    'MGW2 send_site_mail próba ' . $stamp,
    'A send_site_mail helyi ága, feladó a noreply. Ha ez megjött, a helyi út él.',
    false
);
echo $wrapped ? "PASS: send_site_mail helyi igaz\n" : "FAIL: send_site_mail helyi hamis\n";

$alertMail = $alert !== '' && send_site_mail(
    $alert,
    'MGW2 send_site_mail próba ' . $stamp,
    'A send_site_mail helyi ága a spamjelző címre, feladó a noreply.',
    false
);
echo $alert === '' ? "FAIL: SPAM_ALERT_EMAIL üres\n" : ($alertMail ? "PASS: spamjelző cím igaz\n" : "FAIL: spamjelző cím hamis\n");

$log = __DIR__ . '/../logs/mail-' . substr($stamp, 0, 10) . '.log';
echo "\nmail napló: {$log}\n";
if (is_file($log)) {
    $lines = file($log, FILE_IGNORE_NEW_LINES);
    if (is_array($lines)) {
        $tail = array_slice($lines, -8);
        echo $tail === array() ? "(üres)\n" : implode("\n", $tail) . "\n";
    }
} else {
    echo "(nincs mai mail napló)\n";
}
