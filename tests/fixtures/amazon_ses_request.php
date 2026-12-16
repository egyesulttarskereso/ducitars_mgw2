<?php
/**
 * AMAZON_SES a config betöltése előtt beállított env-ből jön.
 * false mellett a SES kézbesítés és a send_site_mail SES ága is kimarad.
 */

$flag = getenv('TEST_AMAZON_SES');
putenv('AMAZON_SES=' . ($flag !== false ? $flag : ''));

require __DIR__ . '/../../config.inc.php';
require __DIR__ . '/../../library.inc.php';

$directBlocked = null;
if (!AMAZON_SES) {
    $directBlocked = site_mail_delivery('anna@example.com', 'Ducitárs.hu - Regisztráció', '<p>x</p>', true);
}

$calls = array();
site_mail_transport_override(function (string $to, string $subject, string $html, bool $ses) use (&$calls): bool {
    $calls[] = $ses;
    return $ses ? false : true;
});
$sent = send_site_mail('anna@example.com', 'Ducitárs.hu - Regisztráció', 'torzs', true);

echo json_encode(array(
    'enabled' => AMAZON_SES,
    'direct_blocked' => $directBlocked,
    'sent' => $sent,
    'calls' => $calls,
)) . "\n";
