<?php
/**
 * Személyiség-összhang a ps_test négy betűjéből. A tábla a néző
 * kódja, azon belül a partner kódja, az érték 2 vagy 3. Hiányzó
 * páros 1, ha mindkét teszt megvan. Azonos nemnél nincs pont.
 */

/**
 * @return array<string, array<string, int>>
 */
function personality_pairs(): array
{
    return array(
        'ESTP' => array('ISFJ' => 3, 'ISTJ' => 2),
        'ISTP' => array('ESFJ' => 3, 'ESTJ' => 2, 'ENTJ' => 2),
        'ESFP' => array('ISTJ' => 3, 'ISFJ' => 2),
        'ISFP' => array('ESTJ' => 3, 'ESFJ' => 3, 'ENFJ' => 2),
        'ESTJ' => array('ISTP' => 3, 'ISFP' => 3, 'INTP' => 2),
        'ISTJ' => array('ESFP' => 3, 'ESTP' => 2),
        'ESFJ' => array('ISFP' => 3, 'ISTP' => 3, 'INFP' => 2),
        'ISFJ' => array('ESTP' => 3, 'ESFP' => 2),
        'ENFJ' => array('INFP' => 3, 'INTP' => 3, 'ISFP' => 2),
        'INFJ' => array('ENTP' => 3, 'ENFP' => 2),
        'ENFP' => array('INTJ' => 3, 'INFJ' => 2),
        'INFP' => array('ENFJ' => 3, 'ENTJ' => 3, 'ESFJ' => 2),
        'ENTJ' => array('INTP' => 3, 'INFP' => 3, 'ISTP' => 2),
        'INTJ' => array('ENFP' => 3, 'ENTP' => 2),
        'ENTP' => array('INFJ' => 3, 'INTJ' => 2),
        'INTP' => array('ENTJ' => 3, 'ENFJ' => 3, 'ESTJ' => 2),
    );
}

function personality_code(string $raw): ?string
{
    $code = strtoupper(trim($raw));
    if (preg_match('/^[EI][NS][TF][JP]$/', $code) !== 1) {
        return null;
    }
    return $code;
}

/**
 * A néző kódja az első. Azonos nem, vagy hiányzó teszt: null.
 * Mindkét teszt megvan, de a páros nincs a táblában: 1.
 */
function personality_score(?string $viewer, ?string $partner, bool $differentGender): ?int
{
    if (!$differentGender) {
        return null;
    }
    $left = $viewer === null ? null : personality_code($viewer);
    $right = $partner === null ? null : personality_code($partner);
    if ($left === null || $right === null) {
        return null;
    }
    $pairs = personality_pairs();
    if (isset($pairs[$left][$right])) {
        return $pairs[$left][$right];
    }
    return 1;
}
