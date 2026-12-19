<?php
declare(strict_types=1);

// Module 6, integration: every report against MySQL, reconciled with the dashboard, billing and
// inventory screens; the PDF and CSV files; the list of generated files; and the routes over HTTP.

function m6_day(int $daysAgo): string
{
    return date('Y-m-d', strtotime("-$daysAgo days"));
}

/** Remove the report files a test made, so storage/reports holds only real ones. */
function m6_cleanup_files(): void
{
    foreach (q_all('SELECT stored_name FROM generated_reports') as $g) {
        @unlink(storage_dir('reports') . '/' . $g['stored_name']);
    }
}

function m6_section(array $r, string $title): array
{
    foreach ($r['sections'] as $s) {
        if ($s['title'] === $title) {
            return $s;
        }
    }
    fail("no section \"$title\"");
}

function m6_card(array $r, string $label): array
{
    foreach ($r['cards'] as $c) {
        if ($c['label'] === $label) {
            return $c;
        }
    }
    fail("no card \"$label\"");
}

function m6_record(array $pet, array $vet, string $date, string $type, string $status = 'completed', string $diagnosis = 'Healthy'): int
{
    return insert('medical_records', ['pet_id' => $pet['pet_id'], 'veterinarian_id' => $vet['user_id'], 'visit_date' => $date,
        'record_type' => $type, 'diagnosis' => $diagnosis, 'status' => $status]);
}

/** A small clinic: two vets, staff, two owners with pets, a service, a stocked medicine. */
function m6_world(): array
{
    $staff = make_user(ROLE_STAFF);
    $vet = make_user(ROLE_VET, ['first_name' => 'Ramon', 'last_name' => 'Dela Cruz']);
    $vet2 = make_user(ROLE_VET, ['first_name' => 'Celia', 'last_name' => 'Uy']);
    $o1 = make_owner(['first_name' => 'Maria', 'last_name' => 'Santos']);
    $o2 = make_owner(['first_name' => 'Jose', 'last_name' => 'Rizal']);
    $dog = make_pet($o1['user_id'], ['pet_name' => 'Bruno']);
    $cat = make_pet($o2['user_id'], ['pet_name' => 'Mingming', 'pet_type_id' => pet_type_id('Cat')]);
    $svc = make_service(['service_name' => 'Consultation', 'price' => '500.00']);
    $med = make_medication(['medication_name' => 'Rabies vaccine', 'unit_price' => '350.00'], 50, null, 10);
    return compact('staff', 'vet', 'vet2', 'o1', 'o2', 'dog', 'cat', 'svc', 'med');
}

// ---------------- Medical records ----------------

test('medical records report: counts by type, only the chosen dates, follow-ups called out', function () {
    $w = m6_world();
    m6_record($w['dog'], $w['vet'], m6_day(1), 'vaccination');
    m6_record($w['dog'], $w['vet'], m6_day(2), 'vaccination');
    m6_record($w['cat'], $w['vet2'], m6_day(2), 'checkup', 'follow-up', 'Ear mites');
    m6_record($w['cat'], $w['vet2'], m6_day(3), 'treatment', 'active', 'Ear mites');
    m6_record($w['dog'], $w['vet'], m6_day(3), 'surgery');
    m6_record($w['dog'], $w['vet'], m6_day(40), 'checkup');   // outside the range
    $r = build_report('medical-records', m6_day(10), date('Y-m-d'));
    assert_same(['5', '2', '1', '2'], array_map(fn($c) => $c['value'], $r['cards']), 'total, vaccinations, checkups, treatments incl. surgery');
    assert_same('including 1 surgery', m6_card($r, 'Treatments')['note']);
    $rows = m6_section($r, 'Records')['rows'];
    assert_eq(5, count($rows));
    assert_same(m6_day(3), $rows[0]['visit_date'], 'oldest first');
    assert_same(['Jose Rizal', 'Dr. Celia Uy', 'Mingming (Cat)'], [$rows[0]['owner'], $rows[0]['vet'], $rows[0]['pet']], 'same day: in the order written');
    $text = implode(' ', $r['insights']);
    assert_contains('Vaccinations were the most common record: 2 of 5 (40%)', $text);
    assert_contains('Dogs accounted for 3 of the 5 records', $text);
    assert_contains('1 record is marked for follow-up (Mingming)', $text);
    assert_contains('The most frequent diagnosis was "healthy" (3 records)', $text);
    $empty = build_report('medical-records', m6_day(100), m6_day(90));
    assert_same('0', $empty['cards'][0]['value']);
    assert_same(['No medical records were written in this period.'], $empty['insights']);
});

// ---------------- Appointments ----------------

test('appointment report: daily, monthly and summary views add up; no-show rate counts only visits that came due', function () {
    $w = m6_world();
    $mk = fn(array $pet, string $status, int $daysAgo, ?array $vet, string $time = '09:00:00') => make_appointment($pet, ['status_id' => status_id($status),
        'appointment_date' => m6_day($daysAgo), 'appointment_time' => $time, 'veterinarian_id' => $vet['user_id'] ?? null, 'created_by' => $w['staff']['user_id']]);
    $a1 = $mk($w['dog'], 'completed', 2, $w['vet']);
    $mk($w['cat'], 'completed', 2, $w['vet2'], '10:00:00');
    $mk($w['dog'], 'completed', 1, $w['vet'], '09:30:00');
    $mk($w['cat'], 'no-show', 1, $w['vet2'], '09:00:00');
    $mk($w['dog'], 'cancelled', 1, $w['vet'], '14:00:00');
    $mk($w['cat'], 'pending', 0, null, '15:00:00');
    $mk($w['dog'], 'completed', 60, $w['vet']);   // outside
    insert('appointment_services', ['appointment_id' => $a1['appointment_id'], 'service_id' => $w['svc']['service_id']]);

    $from = m6_day(5);
    $to = date('Y-m-d');
    $d = build_report('appointments', $from, $to, 'daily');
    assert_same(['6', '3', '1', '25%'], array_map(fn($c) => $c['value'], $d['cards']), 'total, completed, cancelled, no-show rate 1/(3+1)');
    assert_same('1 no-show of 4 visits due', m6_card($d, 'No-show rate')['note']);
    $days = m6_section($d, 'Appointments per day');
    assert_eq(3, count($days['rows']), 'one row per day with bookings');
    foreach (['total', 'completed', 'upcoming', 'cancelled', 'no_show'] as $k) {
        assert_eq($days['totals'][$k], array_sum(array_column($days['rows'], $k)), "daily rows add up to the total ($k)");
    }
    $yesterday = array_values(array_filter($days['rows'], fn($r) => $r['label'] === m6_day(1)))[0];
    assert_eq([3, 1, 1, 1], [$yesterday['total'], $yesterday['completed'], $yesterday['cancelled'], $yesterday['no_show']]);
    assert_eq(50.0, $yesterday['no_show_rate']);

    $m = build_report('appointments', $from, $to, 'monthly');
    $months = m6_section($m, 'Appointments per month');
    assert_eq(6, array_sum(array_column($months['rows'], 'total')), 'monthly view has the same total');

    $s = build_report('appointments', $from, $to, 'summary');
    $vets = m6_section($s, 'By veterinarian')['rows'];
    assert_same('Not yet assigned', end($vets)['label'], 'unassigned requests listed last');
    assert_eq(6, array_sum(array_column($vets, 'total')));
    $ramon = array_values(array_filter($vets, fn($r) => $r['label'] === 'Dr. Ramon Dela Cruz'))[0];
    assert_eq([3, 2, 1], [$ramon['total'], $ramon['completed'], $ramon['cancelled']]);
    assert_eq([['label' => 'Consultation', 'total' => 1, 'completed' => 1]], m6_section($s, 'Most booked services')['rows']);
    assert_eq(5, array_sum(array_column(m6_section($s, 'Appointments by time of day')['rows'], 'total')), 'busy hours leave out the cancelled one');
    $text = implode(' ', $d['insights']);
    assert_contains('3 of 4 visits that came due were completed (75%); 1 owner did not come', $text);
    assert_contains('1 appointment is waiting to be confirmed', $text);
    assert_contains('The busiest hour was 9 AM – 10 AM', $text);
    // Same counting as the dashboard.
    $dash = dashboard_metrics($from, $to);
    assert_eq($dash['total_appointments'], $d['counts']['total']);
    assert_eq($dash['completed_appointments'], $d['counts']['completed']);
});

// ---------------- Billing ----------------

/** Six bills over three weeks with a discount, partial and full payments. */
function m6_billing_world(): array
{
    $w = m6_world();
    $bill = fn(array $o, int $daysAgo, array $refs, array $qty, array $extra = []) => create_bill($extra + ['owner_id' => $o['user_id'], 'billing_date' => m6_day($daysAgo),
        'item_ref' => $refs, 'item_qty' => $qty], $w['staff']);
    $sv = 'service:' . $w['svc']['service_id'];
    $md = 'medication:' . $w['med']['medication_id'];
    $w['bills'] = [
        $bill($w['o1'], 20, [$sv], ['1'], ['due_date' => m6_day(15)]),                   // 500, unpaid, 15 days overdue
        $bill($w['o1'], 10, [$sv, $md], ['1', '2'], ['discount_amount' => '100']),        // 1100, paid in full
        $bill($w['o2'], 5, [$md], ['1']),                                                  // 350, partly paid
        $bill($w['o2'], 3, [$sv], ['2'], ['cash_received' => '1000']),                    // 1000, paid at billing
        $bill($w['o1'], 1, [$md], ['3'], ['due_date' => date('Y-m-d', strtotime('+7 days'))]), // 1050, not yet due
        $bill($w['o2'], 70, [$sv], ['1'], ['due_date' => m6_day(65)]),                    // 500, outside a 30-day range, 65 days overdue
    ];
    record_payment($w['bills'][1], ['amount_paid' => '1100', 'payment_date' => m6_day(9)], $w['staff']);
    record_payment($w['bills'][2], ['amount_paid' => '150', 'payment_date' => m6_day(4)], $w['staff']);
    return $w;
}

test('billing report, sales: invoice rows, items and cards reconcile with the bills and the billing screen', function () {
    $w = m6_billing_world();
    $from = m6_day(30);
    $to = date('Y-m-d');
    $r = build_report('billing', $from, $to, 'sales');
    $inv = m6_section($r, 'Invoices');
    assert_eq(5, count($inv['rows']));
    $billed = billing_summary($from, $to)['billed'];
    assert_same('4000.00', $billed, '500 + 1100 + 350 + 1000 + 1050');
    assert_same(peso($billed), m6_card($r, 'Total billed')['value'], 'same figure as the billing screen');
    assert_same('after ₱100.00 in discounts', m6_card($r, 'Total billed')['note']);
    assert_same(['5', '2', '3'], [m6_card($r, 'Total invoices')['value'], m6_card($r, 'Paid invoices')['value'], m6_card($r, 'Pending payments')['value']]);
    assert_same('₱1,750.00 still owed', m6_card($r, 'Pending payments')['note'], '500 + 200 + 1050');
    foreach ($inv['rows'] as $b) {
        assert_eq(to_cents($b['total_amount']), to_cents($b['paid']) + to_cents($b['balance']), "{$b['code']}: paid + balance = amount");
    }
    assert_same(['4000.00', '2250.00', '1750.00'], [$inv['totals']['total_amount'], $inv['totals']['paid'], $inv['totals']['balance']]);
    $items = m6_section($r, 'Sales by service and item');
    assert_eq(to_cents($billed) + 10000, array_sum(array_map(fn($i) => to_cents($i['amount']), $items['rows'])), 'items add up to sales before the discount');
    assert_same('4100.00', $items['totals']['amount']);
    $vac = array_values(array_filter($items['rows'], fn($i) => $i['label'] === 'Rabies vaccine'))[0];
    assert_eq(6, (int) $vac['qty'], '2 + 1 + 3 vaccines sold');
    assert_contains('The highest sales were from Rabies vaccine: ₱2,100.00 (51.2% of sales before discounts)', implode(' ', $r['insights']));
    assert_contains('Discounts given: ₱100.00 on 1 bill', implode(' ', $r['insights']));
});

test('billing report, revenue: cash collected matches the dashboard and the billing screen', function () {
    $w = m6_billing_world();
    $from = m6_day(30);
    $to = date('Y-m-d');
    $r = build_report('billing', $from, $to, 'revenue');
    $collected = dashboard_metrics($from, $to)['total_revenue'];
    assert_same('2250.00', $collected, '1100 + 150 + 1000 cash');
    assert_same($collected, billing_summary($from, $to)['collected']);
    assert_same(peso($collected), m6_card($r, 'Total revenue')['value']);
    assert_same('3', m6_card($r, 'Payments')['value']);
    $daily = m6_section($r, 'Cash collected per day');
    assert_eq(to_cents($collected), array_sum(array_map(fn($d) => to_cents($d['amount']), $daily['rows'])), 'per-day rows add up');
    $pay = m6_section($r, 'Payments');
    assert_same($collected, $pay['totals']['amount_paid']);
    assert_true((bool) preg_match('/^OR-\d{4}-\d+$/', $pay['rows'][0]['receipt_number']), 'receipt numbers listed');
    assert_same('56.3%', m6_card($r, 'Collection rate')['value'], '2250 paid of 4000 billed in the period');
    assert_contains('The best day was ' . fmt_date(m6_day(9)) . ', with ₱1,100.00 collected', implode(' ', $r['insights']));
});

test('billing report, receivables: over all dates it equals the billing screen aging and the dashboard', function () {
    $w = m6_billing_world();
    $r = build_report('billing', '2000-01-01', date('Y-m-d'), 'receivables');
    assert_same(outstanding_total(), $r['counts']['owed'], 'same as the dashboard pending payments');
    assert_same('2250.00', $r['counts']['owed'], '500 + 200 + 1050 + 500');
    $screen = receivables_aging();
    $aging = m6_section($r, 'Accounts receivable by age')['rows'];
    foreach ($screen as $i => $a) {
        assert_same([$a['label'], $a['count'], $a['amount']], [$aging[$i]['label'], $aging[$i]['count'], $aging[$i]['amount']], 'aging bucket ' . $a['label']);
    }
    $rows = m6_section($r, 'Unpaid bills, oldest first')['rows'];
    assert_same(invoice_code($w['bills'][5]), $rows[0]['code'], 'most overdue first');
    assert_eq(65, $rows[0]['days_overdue']);
    assert_same('₱1,000.00', m6_card($r, 'Overdue')['value'], '500 (15 days) + 500 (65 days): past the due date, as the billing screen counts overdue');
    assert_same('2 bills past the due date', m6_card($r, 'Overdue')['note']);
    $overdueOnScreen = array_sum(array_map(fn($b) => to_cents($b['balance']), bill_list('2000-01-01', date('Y-m-d'), 'overdue')));
    assert_eq($overdueOnScreen, to_cents('1000.00'), 'same as the billing screen overdue filter');
    assert_same('₱500.00', m6_card($r, 'Over 60 days')['value']);
    assert_contains('The oldest is ' . invoice_code($w['bills'][5]) . ' for Jose Rizal, 65 days past due', implode(' ', $r['insights']));
    // The default range for this view starts at the oldest unpaid bill.
    $f = report_filters('billing', ['view' => 'receivables']);
    assert_same(m6_day(70), $f['from']);
});

// ---------------- Inventory ----------------

test('inventory report: cards equal the inventory screen; movement in the period equals the stock history', function () {
    $w = m6_world();
    $low = make_medication(['medication_name' => 'Deworming syrup'], 4, null, 5);
    make_medication(['medication_name' => 'Gauze'], 0, null, 5);
    make_medication(['medication_name' => 'Old vaccine'], 8, date('Y-m-d', strtotime('+10 days')), 2);
    restock($w['med']['medication_id'], ['quantity' => '20', 'batch_number' => 'RV-2'], $w['staff']);
    create_bill(['owner_id' => $w['o1']['user_id'], 'billing_date' => date('Y-m-d'), 'item_ref' => ['medication:' . $w['med']['medication_id']], 'item_qty' => ['7']], $w['staff']);
    adjust_stock($w['med']['medication_id'], ['inventory_id' => (string) $w['med']['inventory_id'], 'direction' => 'subtract', 'adjust_quantity' => '2', 'reason_code' => 'damaged', 'reason_details' => ''], $w['staff']);
    $r = build_report('inventory', date('Y-m-01'), date('Y-m-d'));
    $screen = inventory_summary();
    assert_same([(string) $screen['items'], (string) $screen['in'], (string) $screen['low'], (string) $screen['out']], array_map(fn($c) => $c['value'], $r['cards']));
    assert_same('worth ' . peso($screen['value']) . ' at cost', $r['cards'][0]['note']);
    assert_same($screen['value'], m6_section($r, 'Stock levels now')['totals']['stock_value']);
    $moves = array_column(m6_section($r, 'Stock movement in the period')['rows'], null, 'label');
    $rv = $moves['Rabies vaccine'];
    assert_eq([20, 7, 2, 11], [(int) $rv['added'], (int) $rv['billed'], (int) $rv['removed'], (int) $rv['net']]);
    $logged = (int) q_value("SELECT SUM(t.quantity_change) FROM inventory_transactions t JOIN inventory i ON i.inventory_id = t.inventory_id
                             WHERE i.medication_id = ? AND DATE(t.created_at) BETWEEN ? AND ?", [$w['med']['medication_id'], date('Y-m-01'), date('Y-m-d')]);
    assert_eq($logged, (int) $rv['net'], 'net change = the stock history for the period');
    $text = implode(' ', $r['insights']);
    assert_contains('Reorder soon: Deworming syrup (4 left), Gauze (0 left)', $text);
    assert_contains('1 batch has expired or expire within 30 days', $text);
    assert_contains('The most used item in the period was Rabies vaccine: 7 vials billed', $text);
    $before = build_report('inventory', m6_day(60), m6_day(30));
    assert_same([], m6_section($before, 'Stock movement in the period')['rows'], 'nothing moved before the items existed');
});

// ---------------- Files ----------------

test('PDF and spreadsheet of a real report; saved files are listed and kept', function () {
    $w = m6_billing_world();
    $r = build_report('billing', m6_day(30), date('Y-m-d'), 'sales');
    $pdf = report_pdf([$r], $r['heading'], $w['staff']);
    assert_eq(1, assert_pdf_well_formed($pdf), 'one page');
    $text = pdf_page_text($pdf);
    foreach (['Billing report — Sales', 'Total billed', 'PHP 4,000.00', 'Invoices', 'Sales by service and item', 'Insights', 'Maria Santos', 'Partially paid', 'Page 1 of 1'] as $s) {
        assert_contains($s, $text, 'PDF text');
    }
    $csv = report_csv($r);
    assert_contains('"Billing report — Sales"', $csv);
    assert_contains(invoice_code($w['bills'][0]) . ',' . m6_day(20) . ',"Maria Santos"', str_replace("\r", '', $csv));
    $id = store_generated_report($r, 'pdf', $pdf, (int) $w['staff']['user_id']);
    $g = q_row('SELECT * FROM generated_reports WHERE report_id = ?', [$id]);
    assert_same(['billing', 'sales', 'pdf', strlen($pdf)], [$g['report_type'], $g['report_view'], $g['file_format'], (int) $g['file_size']]);
    assert_same('billing-sales-report-' . m6_day(30) . '-to-' . date('Y-m-d') . '.pdf', $g['file_name']);
    assert_same($pdf, file_get_contents(storage_dir('reports') . '/' . $g['stored_name']), 'the saved file is the one downloaded');
    store_generated_report($r, 'csv', $csv, (int) $w['staff']['user_id']);
    $recent = recent_reports();
    assert_eq(2, count($recent));
    assert_same('csv', $recent[0]['file_format'], 'newest first');
    m6_cleanup_files();
});

test('a long report runs over several pages with the table heading repeated and page numbers', function () {
    $w = m6_world();
    for ($i = 0; $i < 120; $i++) {
        create_bill(['owner_id' => $w['o1']['user_id'], 'billing_date' => m6_day($i % 25), 'item_ref' => ['service:' . $w['svc']['service_id']], 'item_qty' => ['1']], $w['staff']);
    }
    $r = build_report('billing', m6_day(30), date('Y-m-d'), 'sales');
    $pdf = report_pdf([$r], $r['heading'], $w['staff']);
    $pages = assert_pdf_well_formed($pdf);
    assert_true($pages >= 3, "120 invoices need several pages ($pages)");
    $text = pdf_page_text($pdf);
    assert_contains('Invoices (continued)', $text);
    assert_contains("Page $pages of $pages", $text);
    assert_eq($pages, substr_count($text, 'Page '), 'a footer on every page');
});

test('monthly summary on the reports page matches the dashboard for the same month', function () {
    $w = m6_billing_world();
    m6_record($w['dog'], $w['vet'], date('Y-m-d'), 'checkup');
    make_appointment($w['dog'], ['appointment_date' => date('Y-m-d'), 'created_by' => $w['staff']['user_id']]);
    $s = reports_month_summary(date('Y-m'));
    $dash = dashboard_metrics();
    assert_same($dash['total_revenue'], $s['collected']);
    assert_eq($dash['total_appointments'], $s['appointments']);
    assert_eq($dash['low_stock'], $s['low_stock']);
    assert_same((string) q_value('SELECT SUM(total_amount) FROM bills WHERE billing_date BETWEEN ? AND ?', [date('Y-m-01'), date('Y-m-t')]), $s['billed']);
    assert_eq(1, $s['records']);
});

// ---------------- Through Apache ----------------

test('HTTP: owners and clinic staff are refused every report page and file; logged-out visitors are sent to log in', function () {
    reset_test_db('paws_e2e');
    $w = on_e2e_db(fn() => m6_world());
    on_e2e_db(fn() => q('UPDATE users SET password = ? WHERE user_id = ?', [password_hash(TEST_PASSWORD, PASSWORD_DEFAULT), $w['o1']['user_id']]));
    $id = on_e2e_db(fn() => store_generated_report(build_report('inventory', date('Y-m-01'), date('Y-m-d')), 'csv', 'x', (int) $w['staff']['user_id']));
    $paths = ['reports', 'reports/medical-records', 'reports/appointments', 'reports/billing?view=receivables', 'reports/inventory',
        'reports/billing/pdf', 'reports/inventory/excel', 'reports/month/pdf', "reports/files/$id"];
    $anon = new TestClient();
    foreach ($paths as $p) {
        $anon->get($p);
        assert_eq(303, $anon->status, "logged out: $p");
        assert_contains('/login', $anon->location());
    }
    $o = (new TestClient())->login($w['o1']['email']);
    foreach ($paths as $p) {
        $o->get($p);
        assert_eq(403, $o->status, "owner: $p");
    }
    // the clinic's earnings are not for staff. Checked on the server, not only by hiding the menu link.
    $s = (new TestClient())->login($w['staff']['email']);
    foreach ($paths as $p) {
        $s->get($p);
        assert_eq(403, $s->status, "staff: $p");
    }
    $s->get('dashboard');
    assert_not_contains('/reports', $s->body, 'no link to Reports anywhere on the staff dashboard');
    on_e2e_db(fn() => m6_cleanup_files());
});

test('HTTP: the veterinarian views, downloads and reopens reports; bad dates are explained under the field; names are escaped', function () {
    reset_test_db('paws_e2e');
    $w = on_e2e_db(function () {
        $w = m6_billing_world();
        $evil = make_pet($w['o1']['user_id'], ['pet_name' => '<img src=x onerror=alert(1)>']);
        m6_record($evil, $w['vet'], date('Y-m-d'), 'checkup', 'completed', '<b>bold</b>');
        return $w;
    });
    $c = (new TestClient())->login($w['vet']['email']);
    foreach (['medical-records' => 'Medical records report', 'appointments' => 'Appointment report — Daily', 'billing' => 'Billing report — Sales', 'inventory' => 'Inventory report'] as $slug => $h) {
        $c->get("reports/$slug");
        assert_eq(200, $c->status, $slug);
        assert_contains('<h1>' . e($h) . '</h1>', $c->body, $slug);
        assert_contains('Insights', $c->body);
    }
    $c->get('reports/medical-records');
    assert_not_contains('<img src=x', $c->body, 'pet name escaped');
    assert_contains('&lt;img src=x onerror=alert(1)&gt;', $c->body);
    assert_not_contains('<b>bold</b>', $c->body, 'diagnosis escaped');

    $c->get('reports/billing?view=sales&from=2026-12-10&to=2026-12-01');
    assert_eq(422, $c->status);
    assert_contains('The last day is before the first day', $c->body);
    assert_contains('aria-invalid="true"', $c->body);

    $range = 'from=' . m6_day(30) . '&to=' . date('Y-m-d');
    $c->get("reports/billing/pdf?view=sales&$range");
    assert_eq(200, $c->status);
    assert_same('application/pdf', $c->headers['content-type']);
    assert_contains('attachment; filename="billing-sales-report-', $c->headers['content-disposition']);
    assert_true(str_starts_with($c->body, '%PDF-1.4'), 'a PDF file');
    $pdf = $c->body;
    $c->get("reports/appointments/excel?view=monthly&$range");
    assert_eq(200, $c->status);
    assert_contains('text/csv', $c->headers['content-type']);
    assert_true(str_starts_with($c->body, "\xEF\xBB\xBF"), 'CSV with BOM');
    $c->get('reports/month/pdf?month=' . date('Y-m'));
    assert_eq(200, $c->status);
    assert_contains('Medical records report', pdf_page_text($c->body), 'the monthly file has every report');
    assert_contains('Inventory report', pdf_page_text($c->body));
    $c->get('reports/billing/pdf?from=bad');
    assert_eq(303, $c->status, 'a bad range sends you back to the page to fix it');

    $c->get('reports');
    assert_eq(200, $c->status);
    assert_contains('Recently generated reports', $c->body);
    assert_contains('Billing report — Sales', $c->body);
    assert_contains('<td data-label="Format">CSV</td>', $c->body);
    $id = on_e2e_db(fn() => (int) q_value("SELECT report_id FROM generated_reports WHERE report_type = 'billing' AND file_format = 'pdf'"));
    $c->get("reports/files/$id");
    assert_same($pdf, $c->body, 'reopening gives the same file');
    $c->get("reports/files/$id?view=1");
    assert_contains('inline;', $c->headers['content-disposition']);
    $c->get('reports/files/99999');
    assert_eq(404, $c->status);
    $c->get('reports/nonsense');
    assert_eq(404, $c->status);
    on_e2e_db(fn() => m6_cleanup_files());
});
