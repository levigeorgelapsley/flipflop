<?php
declare(strict_types=1);

// Reading back PDFs made by app/lib/pdf.php, for the report tests.

/** Text inside every page stream of a PDF (streams are compressed). */
function pdf_page_text(string $pdf): string
{
    preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $m);
    $out = '';
    foreach ($m[1] as $s) {
        $raw = @gzuncompress($s);
        $raw = $raw === false ? $s : $raw;
        preg_match_all('/\((.*?)(?<!\\\\)\) Tj/s', $raw, $t);
        $out .= implode("\n", array_map(fn($x) => mb_convert_encoding(stripcslashes($x), 'UTF-8', 'Windows-1252'), $t[1])) . "\n";
    }
    return $out;
}

/** Check a PDF's cross-reference table: every offset must point at the start of its object. */
function assert_pdf_well_formed(string $pdf): int
{
    assert_true(str_starts_with($pdf, '%PDF-1.4'), 'starts with the PDF header');
    assert_true(str_ends_with($pdf, "%%EOF\n"), 'ends with %%EOF');
    preg_match('/startxref\n(\d+)\n/', $pdf, $sx);
    $xref = (int) $sx[1];
    assert_same('xref', substr($pdf, $xref, 4), 'startxref points at the xref table');
    preg_match('/xref\n0 (\d+)\n/', $pdf, $c);
    $lines = explode("\n", substr($pdf, $xref + strlen("xref\n0 {$c[1]}\n")));
    for ($i = 1; $i < (int) $c[1]; $i++) {
        $off = (int) substr($lines[$i], 0, 10);
        assert_true(str_starts_with(substr($pdf, $off, 20), "$i 0 obj"), "object $i is at its xref offset");
    }
    preg_match('/\/Type \/Pages \/Kids \[[^\]]*\] \/Count (\d+)/', $pdf, $pc);
    return (int) $pc[1];
}
