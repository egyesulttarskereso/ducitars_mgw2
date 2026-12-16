<?php
/**
 * Eszközönkénti refresh token a mgw2_refresh_tokens táblában.
 * A kliens 64 hex karaktert kap. A táblában csak a SHA-256 hash van.
 * A nyers tokent nem naplózzuk.
 */

function refresh_token_is_well_formed(string $token): bool
{
    return preg_match('/^[0-9a-f]{64}$/', $token) === 1;
}

function refresh_token_hash(string $token): string
{
    return hash('sha256', $token, true);
}

function refresh_token_prepare(string $sql): mysqli_stmt
{
    $stmt = db()->prepare($sql);
    if ($stmt === false) {
        app_log('login', 'refresh token prepare fail errno=' . db()->errno);
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    return $stmt;
}

function refresh_token_delete_expired(int $memberId): void
{
    $now = time();
    $stmt = refresh_token_prepare('DELETE FROM mgw2_refresh_tokens WHERE member_id = ? AND expires_at < ?');
    $stmt->bind_param('ii', $memberId, $now);
    if (!$stmt->execute()) {
        app_log('login', 'refresh token expire delete fail errno=' . $stmt->errno);
    }
    $stmt->close();
}

/**
 * Új tokent szúr be, és törli a tag lejárt sorait. A többi élő sor marad.
 * A kliensnek szánt 64 hex karaktert adja vissza.
 */
function refresh_token_issue(int $memberId): string
{
    refresh_token_delete_expired($memberId);
    $token = bin2hex(random_bytes(32));
    $hash = refresh_token_hash($token);
    $expiresAt = time() + REFRESH_TOKEN_TTL;
    $stmt = refresh_token_prepare('INSERT INTO mgw2_refresh_tokens (token_hash, member_id, expires_at) VALUES (?, ?, ?)');
    $stmt->bind_param('sii', $hash, $memberId, $expiresAt);
    if (!$stmt->execute()) {
        app_log('login', 'refresh token insert fail errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->close();
    return $token;
}

/**
 * Érvényes tokenhez a member_id. Lejárt sort töröl. Ismeretlen token: null.
 */
function refresh_token_member_id(string $token): ?int
{
    if (!refresh_token_is_well_formed($token)) {
        return null;
    }
    $hash = refresh_token_hash($token);
    $stmt = refresh_token_prepare('SELECT member_id, expires_at FROM mgw2_refresh_tokens WHERE token_hash = ? LIMIT 1');
    $stmt->bind_param('s', $hash);
    if (!$stmt->execute()) {
        app_log('login', 'refresh token select fail errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }
    $memberId = (int) $row['member_id'];
    if ((int) $row['expires_at'] < time()) {
        refresh_token_revoke($token);
        return null;
    }
    return $memberId;
}

/**
 * Session felépítése után: új sor, majd a régi törlése. Ha a régi sort
 * közben egy másik hívás már törölte, az új sort is töröljük és null.
 */
function refresh_token_replace(string $oldToken, int $memberId): ?string
{
    if (!refresh_token_is_well_formed($oldToken)) {
        return null;
    }
    refresh_token_delete_expired($memberId);
    $newToken = bin2hex(random_bytes(32));
    $newHash = refresh_token_hash($newToken);
    $oldHash = refresh_token_hash($oldToken);
    $expiresAt = time() + REFRESH_TOKEN_TTL;
    $stmt = refresh_token_prepare('INSERT INTO mgw2_refresh_tokens (token_hash, member_id, expires_at) VALUES (?, ?, ?)');
    $stmt->bind_param('sii', $newHash, $memberId, $expiresAt);
    if (!$stmt->execute()) {
        app_log('login', 'refresh token replace insert fail errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $stmt->close();

    $stmt = refresh_token_prepare('DELETE FROM mgw2_refresh_tokens WHERE token_hash = ?');
    $stmt->bind_param('s', $oldHash);
    if (!$stmt->execute()) {
        app_log('login', 'refresh token replace delete fail errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $deleted = $stmt->affected_rows;
    $stmt->close();
    if ($deleted !== 1) {
        $stmt = refresh_token_prepare('DELETE FROM mgw2_refresh_tokens WHERE token_hash = ?');
        $stmt->bind_param('s', $newHash);
        $stmt->execute();
        $stmt->close();
        return null;
    }
    return $newToken;
}

/**
 * A sor member_id-ja, törlés nélkül. A lejárt sor is megmarad. Ismeretlen token: null.
 */
function refresh_token_row_member_id(string $token): ?int
{
    if (!refresh_token_is_well_formed($token)) {
        return null;
    }
    $hash = refresh_token_hash($token);
    $stmt = refresh_token_prepare('SELECT member_id FROM mgw2_refresh_tokens WHERE token_hash = ? LIMIT 1');
    $stmt->bind_param('s', $hash);
    if (!$stmt->execute()) {
        app_log('login', 'refresh token select fail errno=' . $stmt->errno);
        $stmt->close();
        json_response(array('success' => false, 'error' => 'Belső szerverhiba'), 500);
    }
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }
    return (int) $row['member_id'];
}

/**
 * Egy eszköz tokenjének törlése. Igaz, ha volt ilyen sor.
 */
function refresh_token_revoke(string $token): bool
{
    if (!refresh_token_is_well_formed($token)) {
        return false;
    }
    $hash = refresh_token_hash($token);
    $stmt = refresh_token_prepare('DELETE FROM mgw2_refresh_tokens WHERE token_hash = ?');
    $stmt->bind_param('s', $hash);
    if (!$stmt->execute()) {
        app_log('login', 'refresh token revoke fail errno=' . $stmt->errno);
        $stmt->close();
        return false;
    }
    $deleted = $stmt->affected_rows;
    $stmt->close();
    return $deleted === 1;
}
