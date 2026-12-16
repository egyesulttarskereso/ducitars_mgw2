<?php

/**
 * A PDF-ből készült adatvédelmi HTML.
 * Futtatás: php tests/privacy_html.test.php
 */

require dirname(__DIR__) . '/scripts/php2html.php';

$failures = 0;

function check($label, $condition, &$failures, $detail = '')
{
    if ($condition) {
        echo "PASS: $label\n";
        return;
    }
    echo "FAIL: $label" . ($detail !== '' ? " ($detail)" : '') . "\n";
    $failures++;
}

function pdf_objects(array $bodies)
{
    $pdf = "%PDF-1.4\n";
    $offsets = array();
    foreach ($bodies as $num => $body) {
        $offsets[$num] = strlen($pdf);
        $pdf .= $num . " 0 obj\n" . $body . "\nendobj\n";
    }
    $xrefPos = strlen($pdf);
    $size = max(array_keys($bodies)) + 1;
    $pdf .= "xref\n0 $size\n";
    $pdf .= sprintf("%010d 65535 f \n", 0);
    for ($i = 1; $i < $size; $i++) {
        $off = isset($offsets[$i]) ? $offsets[$i] : 0;
        $flag = isset($offsets[$i]) ? 'n' : 'f';
        $pdf .= sprintf("%010d 00000 %s \n", $off, $flag);
    }
    $pdf .= "trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$xrefPos\n%%EOF\n";
    return $pdf;
}

function sample_pdf()
{
    $cmap = "begincmap\n2 beginbfchar\n<41><0050>\n<42><00E1>\nendbfchar\n"
        . "3 beginbfrange\n<43><44><0072>\n<45><45><006D>\nendbfrange\nendcmap\n";
    $cmapRaw = gzcompress($cmap);
    $content = "BT /F1 20 Tf 72 700 Td (AB) Tj ET\n"
        . "BT /F1 12 Tf 72 670 Td [(CD) -20 (E)] TJ ET\n"
        . "q 0.24 0 0 0.24 0 100 cm BT /F1 1 Tf 50 0 0 50 80 200 Tm (AB) Tj ET Q\n";
    $contentRaw = gzcompress($content);
    $bodies = array(
        1 => '<< /Type /Catalog /Pages 2 0 R >>',
        2 => '<< /Type /Pages /Count 1 /Kids [3 0 R] >>',
        3 => '<< /Type /Page /Parent 2 0 R /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R /MediaBox [0 0 300 800] >>',
        4 => '<< /Type /Font /Subtype /TrueType /BaseFont /AAAA+Cambria-Bold /ToUnicode 6 0 R /FirstChar 65 /LastChar 69 /Widths [600 600 500 500 500] >>',
        5 => '<< /Length ' . strlen($contentRaw) . " /Filter /FlateDecode >>\nstream\n" . $contentRaw . "\nendstream",
        6 => '<< /Length ' . strlen($cmapRaw) . " /Filter /FlateDecode >>\nstream\n" . $cmapRaw . "\nendstream",
    );
    return pdf_objects($bodies);
}

$before = ob_get_contents();
check('include nem ir a kimenetre', $before === false || $before === '', $failures);

try {
    privacy_pdf_to_html('');
    check('ures bemenet kivetel', false, $failures);
} catch (RuntimeException $e) {
    check('ures bemenet kivetel', strpos($e->getMessage(), 'nem PDF') !== false, $failures, $e->getMessage());
}

$html = privacy_pdf_to_html(sample_pdf());
$text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
check('doctype', strpos($html, '<!DOCTYPE html>') === 0, $failures);
check('charset', strpos($html, 'charset="utf-8"') !== false || strpos($html, 'charset=utf-8') !== false, $failures);
check('cim', strpos($html, 'Adatvédelmi szabályzat') !== false, $failures);
check('to unicode pa', strpos($text, 'Pá') !== false, $failures, $text);
check('bfrange rsm', strpos($text, 'rsm') !== false, $failures, $text);
check('flate es cm masodik pa', substr_count($text, 'Pá') >= 2, $failures, $text);
check('nagyobb betu cimke', strpos($html, '<h1>') !== false, $failures, $html);
check('nincs nyers pdf', strpos($html, '%PDF') === false, $failures);

$badNames = array(
    'https://evil.example/a.pdf',
    'http://www.ducitars.hu/a.pdf',
    '//evil.example/a.pdf',
    '../a.pdf',
    '/etc/passwd.pdf',
    'a/b.pdf',
    'a.pdf/b',
    'a.txt',
    '.pdf',
    'a.PDF',
    "a.pdf\n.php",
    'a pdf.pdf',
    'foo.pdf?x=1',
    'foo.pdf#x',
    '%2e%2e/a.pdf',
    'a..b.pdf',
);
foreach ($badNames as $badName) {
    try {
        php2html_pdf_url($badName);
        check('elutasit ' . json_encode($badName), false, $failures);
    } catch (RuntimeException $e) {
        check(
            'elutasit ' . json_encode($badName),
            strpos($e->getMessage(), 'fájlnév') !== false,
            $failures,
            $e->getMessage()
        );
    }
}
$goodUrl = php2html_pdf_url('adatvedelmi_szabalyzat.pdf');
check(
    'jo url',
    $goodUrl === 'https://www.ducitars.hu/adatvedelmi_szabalyzat.pdf',
    $failures,
    $goodUrl
);

$live = privacy_pdf_to_html(privacy_pdf_fetch($goodUrl));
$liveText = html_entity_decode(strip_tags($live), ENT_QUOTES, 'UTF-8');
$liveText = preg_replace('/\s+/u', ' ', $liveText);
check('letoltott ducitars', strpos($liveText, 'Ducitárs') !== false, $failures, substr((string) $liveText, 0, 500));
check('letoltott adatvedelem', preg_match('/adatvédel/iu', (string) $liveText) === 1, $failures, substr((string) $liveText, 0, 800));
check('letoltott szemelyes', preg_match('/személyes/iu', (string) $liveText) === 1, $failures, substr((string) $liveText, 0, 800));
check('letoltott hosszu', strlen((string) $liveText) > 8000, $failures, 'len=' . strlen((string) $liveText));
check('letoltott nincs pdf fejlec', strpos($live, '%PDF') === false, $failures);

echo "\n" . ($failures === 0 ? 'ALL PASS' : $failures . ' FAILURE(S)') . "\n";
exit($failures === 0 ? 0 : 1);
