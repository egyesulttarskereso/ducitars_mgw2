<?php
/**
 * Shard-táblanevek. A képlet a .cursor/rules/db-sharding.mdc szabályban van.
 * A visszaadott név csak számjegyekből áll, SQL-be illeszthető.
 */

/** mail_0567 / contacts_0567 utótag, vezető nullával. Rövid azonosítóra null. */
function shard_suffix3(int $memberId): ?string
{
    if ($memberId < 1) {
        return null;
    }
    $suffix = '0' . substr((string) $memberId, -3);
    if (preg_match('/^0[0-9]{3}$/', $suffix) !== 1) {
        return null;
    }
    return $suffix;
}

function shard_mail_table(int $memberId): ?string
{
    $suffix = shard_suffix3($memberId);
    if ($suffix === null) {
        return null;
    }
    return 'mail_' . $suffix;
}

function shard_contacts_table(int $memberId): ?string
{
    $suffix = shard_suffix3($memberId);
    if ($suffix === null) {
        return null;
    }
    return 'contacts_' . $suffix;
}

/** photos_67, egyjegyű azonosítónál photos_07. */
function shard_photos_table(int $memberId): ?string
{
    if ($memberId < 1) {
        return null;
    }
    $suffix = str_pad(substr((string) $memberId, -2), 2, '0', STR_PAD_LEFT);
    if (preg_match('/^[0-9]{2}$/', $suffix) !== 1) {
        return null;
    }
    return 'photos_' . $suffix;
}

/** A photos_67 tábla útvonal-darabja: 67. */
function shard_photos_suffix(int $memberId): ?string
{
    $table = shard_photos_table($memberId);
    if ($table === null) {
        return null;
    }
    return substr($table, strlen('photos_'));
}

function shard_safe_db_name(string $name): ?string
{
    if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
        return null;
    }
    return $name;
}
