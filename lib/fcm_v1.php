<?php
/**
 * FCM HTTP v1. A project id a service account JSON project_id mezője.
 * A fájl nincs a repóban: FCM_SERVICE_ACCOUNT_JSON környezeti változó,
 * vagy secrets/ducitars-fcm.json a mgw2 gyökerében.
 */

function fcm_service_account_path(): ?string
{
    $candidates = array();
    if (defined('FCM_SERVICE_ACCOUNT_JSON') && FCM_SERVICE_ACCOUNT_JSON !== '') {
        $candidates[] = FCM_SERVICE_ACCOUNT_JSON;
    }
    $fromEnv = getenv('FCM_SERVICE_ACCOUNT_JSON');
    if (is_string($fromEnv) && $fromEnv !== '') {
        $candidates[] = $fromEnv;
    }
    $candidates[] = __DIR__ . '/../secrets/ducitars-fcm.json';
    foreach ($candidates as $path) {
        if (is_file($path)) {
            return $path;
        }
    }
    return null;
}

function fcm_project_id(): string
{
    $path = fcm_service_account_path();
    if ($path === null) {
        return '';
    }
    $json = json_decode((string) file_get_contents($path), true);
    if (!is_array($json) || !isset($json['project_id']) || !is_string($json['project_id'])) {
        return '';
    }
    if (preg_match('/^[a-z0-9-]{1,80}$/', $json['project_id']) !== 1) {
        return '';
    }
    return $json['project_id'];
}

function fcm_redact_token(string $text, string $token): string
{
    if ($token === '') {
        return $text;
    }
    return str_replace($token, '[token]', $text);
}

function fcm_error_is_unregistered(string $raw): bool
{
    return str_contains($raw, 'UNREGISTERED');
}

/** Egy soros Firebase-hiba. A token nem marad benne. Üres válasz: curl hiba vagy empty body. */
function fcm_error_text(mixed $raw, string $token, string $curlError): string
{
    if (!is_string($raw) || $raw === '') {
        $text = $curlError !== '' ? 'curl ' . $curlError : 'empty body';
    } else {
        $decoded = json_decode($raw, true);
        $error = is_array($decoded) ? ($decoded['error'] ?? null) : null;
        if (is_array($error)) {
            $text = trim((string) ($error['status'] ?? '') . ' ' . (string) ($error['message'] ?? ''));
        } else {
            $text = '';
        }
        if ($text === '') {
            $text = $raw;
        }
    }
    $text = str_replace(array("\r", "\n"), ' ', $text);
    if (strlen($text) > 300) {
        $text = substr($text, 0, 300);
    }
    return fcm_redact_token($text, $token);
}

function fcm_thread_navigation(string $navigation): bool
{
    return preg_match('#^/uzeneteim/[1-9][0-9]{0,7}$#', $navigation) === 1;
}

/**
 * A data mindkét ágon ugyanaz. $alert hamis: nincs notification és nincs hang.
 * A csendes üzenet a nyitott szál újraolvasására való. A számlálók abszolútak.
 *
 * @param array{unread_messages: int, new_events: int, remaining_mails?: int} $counts
 * @return array<string, mixed>
 */
function fcm_badge_message(
    string $deviceToken,
    array $counts,
    string $navigation,
    string $title,
    string $body,
    bool $alert = true
): array {
    $badge = $counts['unread_messages'] + $counts['new_events'];
    $remaining = $counts['remaining_mails'] ?? 0;
    $message = array(
        'token' => $deviceToken,
        'data' => array(
            'unread_messages' => (string) $counts['unread_messages'],
            'new_events' => (string) $counts['new_events'],
            'remaining_mails' => (string) $remaining,
            'navigation' => $navigation,
        ),
    );
    if ($alert) {
        $message['notification'] = array(
            'title' => $title,
            'body' => $body,
        );
        $message['android'] = array(
            'priority' => 'HIGH',
            'notification' => array(
                'notification_count' => $badge,
            ),
        );
        $message['apns'] = array(
            'payload' => array(
                'aps' => array(
                    'badge' => $badge,
                    'sound' => 'default',
                ),
            ),
        );
        return array('message' => $message);
    }

    $android = array('priority' => 'HIGH');
    $headers = array(
        'apns-push-type' => 'background',
        'apns-priority' => '5',
    );
    if (fcm_thread_navigation($navigation)) {
        $key = 't' . substr($navigation, strlen('/uzeneteim/'));
        $android['collapse_key'] = $key;
        $headers['apns-collapse-id'] = $key;
    }
    $message['android'] = $android;
    $message['apns'] = array(
        'headers' => $headers,
        'payload' => array(
            'aps' => array(
                'content-available' => 1,
                'badge' => $badge,
            ),
        ),
    );
    return array('message' => $message);
}

/**
 * Csendes data üzenet, jelvényszám nélkül. Nincs notification, nincs hang,
 * nincs tálca. A navigation mondja meg, mit olvasson újra az app.
 *
 * @return array<string, mixed>
 */
function fcm_silent_message(string $deviceToken, string $navigation): array
{
    $key = $navigation === '/profilom/uzenofal/online' ? 'uzenofal-online' : 'uzenofal';
    return array(
        'message' => array(
            'token' => $deviceToken,
            'data' => array(
                'navigation' => $navigation,
            ),
            'android' => array(
                'priority' => 'HIGH',
                'collapse_key' => $key,
            ),
            'apns' => array(
                'headers' => array(
                    'apns-push-type' => 'background',
                    'apns-priority' => '5',
                    'apns-collapse-id' => $key,
                ),
                'payload' => array(
                    'aps' => array(
                        'content-available' => 1,
                    ),
                ),
            ),
        ),
    );
}

function fcm_b64(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

function fcm_access_token(): ?string
{
    static $cached = null;
    static $exp = 0;
    if (is_string($cached) && $exp > time() + 60) {
        return $cached;
    }

    $path = fcm_service_account_path();
    if ($path === null) {
        app_log('fcm', 'missing service account');
        return null;
    }
    $json = json_decode((string) file_get_contents($path), true);
    if (!is_array($json) || empty($json['client_email']) || empty($json['private_key']) || empty($json['token_uri'])) {
        app_log('fcm', 'invalid service account json');
        return null;
    }

    $now = time();
    $header = fcm_b64((string) json_encode(array('alg' => 'RS256', 'typ' => 'JWT')));
    $claim = fcm_b64((string) json_encode(array(
        'iss' => $json['client_email'],
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => $json['token_uri'],
        'iat' => $now,
        'exp' => $now + 3600,
    )));
    $unsigned = $header . '.' . $claim;
    $signature = '';
    $signed = openssl_sign($unsigned, $signature, (string) $json['private_key'], OPENSSL_ALGO_SHA256);
    if (!$signed) {
        app_log('fcm', 'jwt sign failed');
        return null;
    }

    $jwt = $unsigned . '.' . fcm_b64($signature);
    $ch = curl_init((string) $json['token_uri']);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array('Content-Type: application/x-www-form-urlencoded'),
        CURLOPT_POSTFIELDS => http_build_query(array(
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        )),
        CURLOPT_TIMEOUT => 15,
    ));
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    $body = is_string($raw) ? json_decode($raw, true) : null;
    if ($status !== 200 || !is_array($body) || empty($body['access_token'])) {
        $reason = is_array($body) && isset($body['error']) && is_string($body['error']) ? $body['error'] : '';
        if ($reason === '' && $curlError !== '') {
            $reason = 'curl ' . $curlError;
        }
        app_log('fcm', 'oauth http ' . $status . ($reason !== '' ? ' ' . str_replace(array("\r", "\n"), ' ', $reason) : ''));
        return null;
    }
    $cached = (string) $body['access_token'];
    $exp = $now + (isset($body['expires_in']) ? (int) $body['expires_in'] : 3600);
    return $cached;
}

/**
 * @param array<string, mixed> $payload
 * @return array{ok: bool, status: int, message_id: string, error: string, unregistered: bool}
 */
function fcm_post(array $payload, string $deviceToken): array
{
    $fail = array('ok' => false, 'status' => 0, 'message_id' => '', 'error' => '', 'unregistered' => false);
    $access = fcm_access_token();
    if ($access === null) {
        $fail['error'] = 'no access token';
        return $fail;
    }

    $project = fcm_project_id();
    if ($project === '') {
        $fail['error'] = 'no project';
        return $fail;
    }
    $url = 'https://fcm.googleapis.com/v1/projects/' . $project . '/messages:send';
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array(
            'Authorization: Bearer ' . $access,
            'Content-Type: application/json',
        ),
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 15,
    ));
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    $messageId = is_array($decoded) && isset($decoded['name']) ? (string) $decoded['name'] : '';
    $error = $status === 200 ? '' : fcm_error_text($raw, $deviceToken, $curlError);
    $unregistered = is_string($raw) && fcm_error_is_unregistered($raw);

    return array(
        'ok' => $status === 200 && $messageId !== '',
        'status' => $status,
        'message_id' => fcm_redact_token($messageId, $deviceToken),
        'error' => $error,
        'unregistered' => $unregistered,
    );
}

/**
 * @param array{unread_messages: int, new_events: int, remaining_mails?: int} $counts
 * @return array{ok: bool, status: int, message_id: string, error: string, unregistered: bool}
 */
function fcm_send_badge(
    string $deviceToken,
    array $counts,
    string $navigation,
    string $title,
    string $body,
    bool $alert = true
): array {
    return fcm_post(
        fcm_badge_message($deviceToken, $counts, $navigation, $title, $body, $alert),
        $deviceToken
    );
}

/**
 * @return array{ok: bool, status: int, message_id: string, error: string, unregistered: bool}
 */
function fcm_send_silent(string $deviceToken, string $navigation): array
{
    return fcm_post(fcm_silent_message($deviceToken, $navigation), $deviceToken);
}
