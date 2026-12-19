<?php
declare(strict_types=1);

// Module 6, unit: the PDF writer, report cell formatting, the spreadsheet file and the date filters.

test('PDF writer: a valid file with correct cross-references, page count and text', function () {
    $p = new Pdf();
    $p->setTitle('Test (1)');
    $p->addPage();
    $p->setFont(true, 12);
    $p->text(40, 40, 'Hello (clinic) \\ ₱1,500.00 — Señor Café');
    $p->addPage();
    $p->setFont(false, 9);
    $p->text(40, 40, 'Second page');
    $p->eachPage(fn(Pdf $pdf, int $n, int $of) => $pdf->text(40, 800, "Page $n of $of"));
    $bytes = $p->output();
    assert_eq(2, assert_pdf_well_formed($bytes), 'two pages');
    $text = pdf_page_text($bytes);
    assert_contains('Hello (clinic) \\ PHP 1,500.00 — Señor Café', $text, 'parentheses and backslash escaped, peso spelled out, accents kept');
    assert_contains('Page 1 of 2', $text);
    assert_contains('Page 2 of 2', $text);
    assert_contains('/Title (Test \\(1\\))', $bytes);
});

test('PDF writer: widths follow Helvetica metrics; wrapping and shortening respect the width', function () {
    $p = new Pdf();
    assert_eq(13.34, round($p->width('AB', false, 10), 2), 'A is 667/1000 em in Helvetica');
    assert_eq(14.44, round($p->width('AB', true, 10), 2), 'A is 722/1000 em in Helvetica Bold');
    $p->setFont(false, 10);
    $lines = $p->wrap('The quick brown fox jumps over the lazy dog again and again', 100);
    assert_true(count($lines) > 1, 'long text wraps');
    foreach ($lines as $l) {
        assert_true($p->width($l) <= 100, "line \"$l\" fits");
    }
    assert_same('The quick brown fox jumps over the lazy dog again and again', implode(' ', $lines), 'no words lost');
    $long = $p->wrap(str_repeat('W', 60), 50);
    assert_true(count($long) > 3, 'a word longer than the line is broken');
    assert_same(str_repeat('W', 60), implode('', $long));
    $fit = $p->fit('Amoxicillin 500 mg capsules, box of 100', 60);
    assert_true(str_ends_with($fit, '…') && $p->width($fit) <= 60, 'shortened with an ellipsis');
    assert_same('Short', $p->fit('Short', 60));
});

test('PDF text encoding: characters outside Windows-1252 become ? instead of breaking the file', function () {
    assert_same('PHP 25.00', pdf_encode('₱25.00'));
    assert_same('a -> b', pdf_encode('a → b'));
    assert_same('?', pdf_encode('猫'));
    assert_same("caf\xE9", pdf_encode('café'));
    assert_same('a b', pdf_encode("a\tb"), 'control characters become spaces');
    assert_same('\\(x\\) \\\\', pdf_escape('(x) \\'));
});

test('report cells: the same value reads the same on screen, in the PDF and in the spreadsheet', function () {
    assert_same('₱1,500.50', report_cell_text(rcol('a', 'A', 'money'), '1500.5'));
    assert_same('1500.50', report_cell_raw(rcol('a', 'A', 'money'), '1500.5'));
    assert_same('33.3%', report_cell_text(rcol('a', 'A', 'pct'), 33.3333));
    assert_same('25%', report_cell_text(rcol('a', 'A', 'pct'), 25.0));
    assert_same('—', report_cell_text(rcol('a', 'A', 'pct'), null), 'no rate when nothing came due');
    assert_same('Partially paid', report_cell_text(rcol('a', 'A', 'status'), 'partially_paid'));
    assert_same('Dec 1, 2026', report_cell_text(rcol('a', 'A', 'date'), '2026-12-01'));
    assert_same('Nov 2026', report_cell_text(rcol('a', 'A', 'month'), '2026-11'));
    assert_same('1,234', report_cell_text(rcol('a', 'A', 'int'), '1234'));
    assert_same('', report_cell_text(rcol('a', 'A'), null));
    assert_same(null, pct(1, 0));
    assert_same(25.0, pct(1, 4));
    assert_same('1 bill', plural(1, 'bill'));
    assert_same('2 batches', plural(2, 'batch', 'batches'));
});

test('report periods and aging buckets', function () {
    assert_same('Dec 1 – Dec 15, 2026', fmt_period('2026-12-01', '2026-12-15'));
    assert_same('Dec 15, 2026', fmt_period('2026-12-15', '2026-12-15'));
    assert_same('Dec 20, 2025 – Jan 5, 2026', fmt_period('2025-12-20', '2026-01-05'));
    $cases = [-5 => 'Not yet due', 0 => 'Not yet due', 1 => '1–30 days', 30 => '1–30 days', 31 => '31–60 days', 60 => '31–60 days', 61 => '61–90 days', 90 => '61–90 days', 91 => 'Over 90 days'];
    foreach ($cases as $days => $bucket) {
        assert_same($bucket, aging_bucket($days), "$days days");
    }
});

test('report filters: plain-word errors for a bad or backwards range; defaults to this month', function () {
    $f = report_filters('medical-records', []);
    assert_same([date('Y-m-01'), date('Y-m-d'), []], [$f['from'], $f['to'], $f['errors']]);
    $f = report_filters('appointments', ['view' => 'weird']);
    assert_same('daily', $f['view'], 'unknown view falls back to the first');
    $f = report_filters('billing', ['from' => '2026-12-10', 'to' => '2026-12-01']);
    assert_contains('before the first day', $f['errors']['to']);
    $f = report_filters('billing', ['from' => '2026-02-30', 'to' => 'soon']);
    assert_true(isset($f['errors']['from'], $f['errors']['to']), 'both bad dates flagged');
    $f = report_filters('inventory', ['from' => '2015-01-01', 'to' => '2026-12-01']);
    assert_contains('up to five years', $f['errors']['from']);
});

test('spreadsheet file: BOM, raw numbers, and no formula injection from typed text', function () {
    $r = [
        'heading' => 'Billing report — Sales', 'from' => '2026-12-01', 'to' => '2026-12-15', 'generated_at' => '2026-12-15 10:00:00',
        'cards' => [rcard('Total billed', '₱1,000.00')],
        'sections' => [rsection('Invoices', [rcol('client', 'Client'), rcol('amount', 'Amount', 'money'), rcol('net', 'Net', 'int')],
            [['client' => '=HYPERLINK("http://x")', 'amount' => '1000', 'net' => '-3'], ['client' => '@SUM(A1)', 'amount' => '5.5', 'net' => '2']], '', ['client' => 'Total', 'amount' => '1005.5'])],
        'insights' => ['+1 more thing'],
    ];
    $csv = report_csv($r);
    assert_true(str_starts_with($csv, "\xEF\xBB\xBF"), 'UTF-8 byte-order mark for Excel');
    $rows = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));
    $flat = array_merge(...$rows);
    assert_true(in_array("'=HYPERLINK(\"http://x\")", $flat, true), 'formula neutralised');
    assert_true(in_array("'@SUM(A1)", $flat, true), '@ neutralised');
    assert_true(in_array("'+1 more thing", $flat, true), '+ neutralised');
    assert_true(in_array('-3', $flat, true), 'negative numbers stay numbers');
    assert_true(in_array('1000.00', $flat, true) && in_array('1005.50', $flat, true), 'money as plain numbers');
    assert_true(in_array(['Client', 'Amount', 'Net'], $rows, true), 'header row');
});
