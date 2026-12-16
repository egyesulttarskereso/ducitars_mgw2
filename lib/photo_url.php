<?php
/**
 * Publikus fotó URL. A NO_IMAGE vezető perjellel van tárolva, ezért a
 * nincs-kép cím a SITE_URL és a NO_IMAGE egymás után írása.
 */

function photo_missing_url(): string
{
    return rtrim(SITE_URL, '/') . (string) NO_IMAGE;
}

/**
 * $variant: thumb120, thumb250, thumb400, vagy üres string a nagy képre.
 * Hibás bemenetre a nincs-kép URL.
 */
function photo_file_url(string $shardSuffix, int $photoId, string $variant): string
{
    if (preg_match('/^[0-9]{2}$/', $shardSuffix) !== 1 || $photoId < 1) {
        return photo_missing_url();
    }
    $file = (string) $photoId;
    if ($variant === 'thumb120' || $variant === 'thumb250' || $variant === 'thumb400') {
        $file .= '_' . $variant . '.jpg';
    } elseif ($variant === '') {
        $file .= '.jpg';
    } else {
        return photo_missing_url();
    }
    return rtrim(SITE_URL, '/') . '/' . trim(PHOTO_URL, '/') . '/' . $shardSuffix . '/' . $file;
}
