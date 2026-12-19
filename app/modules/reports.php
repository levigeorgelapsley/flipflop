<?php
declare(strict_types=1);

// Module 6: Report Generation (Tables 25–26; Figures 26, 39, 50 and 62–65).
//
// Four reports for a chosen date range: medical records, appointments (daily, monthly, summary),
// billing (sales, revenue, accounts receivable) and inventory. Each report is built once as plain
// data (summary figures, tables, insights) and then shown as a page, printed, or saved as a PDF or
// an Excel-readable CSV file. Saved files are listed under "Recently generated reports" (Figure 39).
//
// The figures use the same rules as the dashboard, billing and inventory screens (app/lib/stock.php),
// so a number means the same thing everywhere: revenue is cash received, stock is unexpired units.

const REPORT_TYPES = [
    'medical-records' => [
        'title' => 'Medical records report',
        'short' => 'Medical records',
        'icon' => 'record',
        'blurb' => 'Diagnoses, treatments, vaccinations and checkups written in the period.',
        'views' => [],
    ],
    'appointments' => [
        'title' => 'Appointment report',
        'short' => 'Appointments',
        'icon' => 'calendar',
        'blurb' => 'Bookings, completed visits, cancellations and the no-show rate.',
        'views' => ['daily' => 'Daily', 'monthly' => 'Monthly', 'summary' => 'Summary'],
    ],
    'billing' => [
        'title' => 'Billing report',
        'short' => 'Billing',
        'icon' => 'receipt',
        'blurb' => 'Sales, cash collected, and what owners still owe.',
        'views' => ['sales' => 'Sales', 'revenue' => 'Revenue', 'receivables' => 'Accounts receivable'],
    ],
    'inventory' => [
        'title' => 'Inventory report',
        'short' => 'Inventory',
        'icon' => 'box',
        'blurb' => 'Stock levels, items to reorder, and what was used in the period.',
        'views' => [],
    ],
];

const REPORT_HTML_ROW_LIMIT = 500;
const REPORT_MAX_DAYS = 1830;   // five years

// ---------------- Building blocks ----------------

/** A table column. $kind: text, int, money, date, month, status, pct. */
function rcol(string $key, string $label, string $kind = 'text', float $width = 1.0, ?Closure $href = null): array
{
    return ['key' => $key, 'label' => $label, 'kind' => $kind, 'w' => $width, 'href' => $href];
}

function rsection(string $title, array $cols, array $rows, string $empty, ?array $totals = null, string $note = ''): array
{
    return ['title' => $title, 'cols' => $cols, 'rows' => $rows, 'empty' => $empty, 'totals' => $totals, 'note' => $note];
}

function rcard(string $label, string $value, string $note = '', string $tone = ''): array
{
    return ['label' => $label, 'value' => $value, 'note' => $note, 'tone' => $tone];
}

/** A cell as plain text: the same wording on the page, in the PDF and in the CSV header rows. */
function report_cell_text(array $col, mixed $v): string
{
    if ($v === null || $v === '') {
        return $col['kind'] === 'text' ? '' : '—';
    }
    return match ($col['kind']) {
        'money' => peso($v),
        'int' => number_format((int) $v),
        'date' => fmt_date((string) $v),
        'month' => date('M Y', strtotime($v . '-01')),
        'status' => ucfirst(str_replace('_', ' ', (string) $v)),
        'pct' => rtrim(rtrim(number_format((float) $v, 1), '0'), '.') . '%',
        default => (string) $v,
    };
}

/** A cell for a spreadsheet: numbers stay numbers, dates stay sortable. */
function report_cell_raw(array $col, mixed $v): string
{
    if ($v === null) {
        return '';
    }
    return match ($col['kind']) {
        'money' => number_format((float) $v, 2, '.', ''),
        'int' => (string) (int) $v,
        'pct' => number_format((float) $v, 1, '.', ''),
        'status' => ucfirst(str_replace('_', ' ', (string) $v)),
        default => (string) $v,
    };
}

function pct(int|float $part, int|float $whole): ?float
{
    return $whole > 0 ? round($part * 100 / $whole, 1) : null;
}

function pct_text(?float $p): string
{
    return $p === null ? '—' : rtrim(rtrim(number_format($p, 1), '0'), '.') . '%';
}

function plural(int $n, string $one, ?string $many = null): string
{
    return number_format($n) . ' ' . ($n === 1 ? $one : ($many ?? $one . 's'));
}

function fmt_period(string $from, string $to): string
{
    if ($from === $to) {
        return fmt_date($from);
    }
    if (substr($from, 0, 4) === substr($to, 0, 4)) {
        return date('M j', strtotime($from)) . ' – ' . fmt_date($to);
    }
    return fmt_date($from) . ' – ' . fmt_date($to);
}

/**
 * Date range and view from the query string. Errors are returned per field so the page can show
 * them under the date boxes; the report is not built until they are fixed.
 */
function report_filters(string $type, array $q): array
{
    $views = REPORT_TYPES[$type]['views'];
    $view = (string) ($q['view'] ?? '');
    if (!isset($views[$view])) {
        $view = $views ? array_key_first($views) : '';
    }
    $defaultFrom = date('Y-m-01');
    if ($type === 'billing' && $view === 'receivables') {
        // What is owed is usually wanted in full: start from the oldest unpaid bill.
        $defaultFrom = (string) (q_value("SELECT MIN(billing_date) FROM bills WHERE payment_status <> 'paid'") ?: $defaultFrom);
        $defaultFrom = min($defaultFrom, date('Y-m-01'));
    }
    $from = trim((string) ($q['from'] ?? '')) ?: $defaultFrom;
    $to = trim((string) ($q['to'] ?? '')) ?: date('Y-m-d');
    $errors = [];
    if (!valid_date($from)) {
        $errors['from'] = 'Enter the first day as a date, for example ' . date('Y-m-01') . '.';
    }
    if (!valid_date($to)) {
        $errors['to'] = 'Enter the last day as a date, for example ' . date('Y-m-d') . '.';
    }
    if (!$errors && $to < $from) {
        $errors['to'] = 'The last day is before the first day. Pick a day on or after ' . fmt_date($from) . '.';
    }
    if (!$errors && (strtotime($to) - strtotime($from)) / 86400 > REPORT_MAX_DAYS) {
        $errors['from'] = 'A report can cover up to five years. Pick a later first day.';
    }
    return ['from' => $from, 'to' => $to, 'view' => $view, 'errors' => $errors];
}

/** Build one report as data. */
function build_report(string $type, string $from, string $to, string $view = ''): array
{
    $meta = REPORT_TYPES[$type] ?? abort(404, 'There is no report of that kind.');
    $report = match ($type) {
        'medical-records' => report_medical_records($from, $to),
        'appointments' => report_appointments($from, $to, $view ?: 'daily'),
        'billing' => report_billing($from, $to, $view ?: 'sales'),
        'inventory' => report_inventory($from, $to),
    };
    $viewLabel = $meta['views'][$view] ?? '';
    return $report + [
        'type' => $type,
        'view' => $view,
        'view_label' => $viewLabel,
        'title' => $meta['title'],
        'heading' => $meta['title'] . ($viewLabel !== '' ? ' — ' . $viewLabel : ''),
        'from' => $from,
        'to' => $to,
        'period' => fmt_period($from, $to),
        'generated_at' => date('Y-m-d H:i:s'),
        'notes' => [],
    ];
}

// ---------------- Medical records (Figure 62) ----------------

function report_medical_records(string $from, string $to): array
{
    $rows = q_all("SELECT mr.record_id, mr.visit_date, mr.record_type, mr.diagnosis, mr.treatment, mr.status,
                          p.pet_id, p.pet_name, pt.type_name, o.first_name, o.last_name, v.first_name AS vet_first_name, v.last_name AS vet_last_name
                   FROM medical_records mr
                   JOIN pets p ON p.pet_id = mr.pet_id
                   JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id
                   JOIN users o ON o.user_id = p.owner_id
                   JOIN users v ON v.user_id = mr.veterinarian_id
                   WHERE mr.visit_date BETWEEN ? AND ?
                   ORDER BY mr.visit_date, mr.record_id", [$from, $to]);
    $byType = array_fill_keys(['checkup', 'vaccination', 'treatment', 'surgery'], 0);
    $byStatus = array_fill_keys(['active', 'completed', 'follow-up'], 0);
    $animals = [];
    $diagnoses = [];
    foreach ($rows as &$r) {
        $byType[$r['record_type']]++;
        $byStatus[$r['status']]++;
        $animals[$r['type_name']] = ($animals[$r['type_name']] ?? 0) + 1;
        $d = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $r['diagnosis'])));
        if ($d !== '') {
            $diagnoses[$d] = ($diagnoses[$d] ?? 0) + 1;
        }
        $r['owner'] = full_name($r);
        $r['vet'] = 'Dr. ' . full_name($r, 'vet_');
        $r['kind'] = ucfirst($r['record_type']);
        $r['diagnosis_short'] = trim((string) $r['diagnosis']) !== '' ? mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $r['diagnosis'])), 0, 90, '…') : '';
        $r['pet'] = $r['pet_name'] . ' (' . $r['type_name'] . ')';
    }
    unset($r);
    $total = count($rows);

    $insights = [];
    if ($total === 0) {
        $insights[] = 'No medical records were written in this period.';
    } else {
        arsort($byType);
        $top = array_key_first($byType);
        $insights[] = sprintf('%s were the most common record: %d of %d (%s).', ucfirst($top === 'surgery' ? 'surgeries' : $top . 's'), $byType[$top], $total, pct_text(pct($byType[$top], $total)));
        arsort($animals);
        $animal = array_key_first($animals);
        $insights[] = sprintf('%s accounted for %d of the %d records (%s).', $animal === 'Other' ? 'Other animals' : $animal . 's', $animals[$animal], $total, pct_text(pct($animals[$animal], $total)));
        if ($byStatus['follow-up'] > 0) {
            $names = array_slice(array_unique(array_column(array_filter($rows, fn($r) => $r['status'] === 'follow-up'), 'pet_name')), 0, 5);
            $insights[] = sprintf('%s marked for follow-up (%s%s). Check that a return visit is booked.', plural($byStatus['follow-up'], 'record is', 'records are'), implode(', ', $names), $byStatus['follow-up'] > 5 ? ', and others' : '');
        }
        if ($byStatus['active'] > 0) {
            $insights[] = sprintf('%s still open (status "Active").', plural($byStatus['active'], 'record is', 'records are'));
        }
        arsort($diagnoses);
        $d = array_key_first($diagnoses);
        if ($d !== null && $diagnoses[$d] >= 2) {
            $insights[] = sprintf('The most frequent diagnosis was "%s" (%d records).', $d, $diagnoses[$d]);
        }
    }
    $treatments = $byType['treatment'] + $byType['surgery'];
    return [
        'cards' => [
            rcard('Total records', number_format($total)),
            rcard('Vaccinations', number_format($byType['vaccination'] ?? 0)),
            rcard('Checkups', number_format($byType['checkup'] ?? 0)),
            rcard('Treatments', number_format($treatments), $byType['surgery'] ? 'including ' . plural($byType['surgery'], 'surgery', 'surgeries') : ''),
        ],
        'sections' => [
            rsection('Records', [
                rcol('visit_date', 'Date', 'date', 0.8),
                rcol('pet', 'Pet', 'text', 1.1, fn($r) => url('pets/' . $r['pet_id'])),
                rcol('owner', 'Owner', 'text', 1.1),
                rcol('kind', 'Type', 'text', 0.8),
                rcol('diagnosis_short', 'Diagnosis', 'text', 2.0, fn($r) => url('medical-records/' . $r['record_id'])),
                rcol('vet', 'Veterinarian', 'text', 1.1),
                rcol('status', 'Status', 'status', 0.8),
            ], $rows, 'No medical records were written between these dates.'),
        ],
        'insights' => $insights,
        'counts' => ['total' => $total, 'by_type' => $byType, 'by_status' => $byStatus],
    ];
}

// ---------------- Appointments (Table 25, Figure 63) ----------------

function report_appointments(string $from, string $to, string $view): array
{
    $appts = q_all("SELECT a.appointment_id, a.appointment_date, a.appointment_time, s.status_name, a.veterinarian_id,
                           v.first_name AS vet_first_name, v.last_name AS vet_last_name
                    FROM appointments a
                    JOIN appointment_status s ON s.status_id = a.status_id
                    LEFT JOIN users v ON v.user_id = a.veterinarian_id
                    WHERE a.appointment_date BETWEEN ? AND ?
                    ORDER BY a.appointment_date, a.appointment_time", [$from, $to]);
    $blank = fn() => ['total' => 0, 'completed' => 0, 'upcoming' => 0, 'cancelled' => 0, 'no_show' => 0];
    $add = function (array &$b, string $status) {
        $b['total']++;
        match ($status) {
            'completed' => $b['completed']++,
            'cancelled' => $b['cancelled']++,
            'no-show' => $b['no_show']++,
            default => $b['upcoming']++,   // pending or confirmed
        };
    };
    $all = $blank();
    $groups = [];
    $weekday = [];
    $hours = [];
    foreach ($appts as $a) {
        $add($all, $a['status_name']);
        $key = match ($view) {
            'monthly' => substr($a['appointment_date'], 0, 7),
            'summary' => $a['veterinarian_id'] ? 'Dr. ' . full_name($a, 'vet_') : 'Not yet assigned',
            default => $a['appointment_date'],
        };
        $groups[$key] ??= $blank() + ['label' => $key];
        $add($groups[$key], $a['status_name']);
        if ($a['status_name'] !== 'cancelled') {
            $wd = date('l', strtotime($a['appointment_date']));
            $weekday[$wd] = ($weekday[$wd] ?? 0) + 1;
            $h = (int) substr($a['appointment_time'], 0, 2);
            $hours[$h] = ($hours[$h] ?? 0) + 1;
        }
    }
    $rate = fn(array $b) => pct($b['no_show'], $b['completed'] + $b['no_show']);
    foreach ($groups as &$g) {
        $g['no_show_rate'] = $rate($g);
    }
    unset($g);
    $totals = $all + ['label' => 'Total', 'no_show_rate' => $rate($all)];
    $countCols = [
        rcol('total', 'Booked', 'int', 0.7),
        rcol('completed', 'Completed', 'int', 0.8),
        rcol('upcoming', 'Pending or confirmed', 'int', 1.0),
        rcol('cancelled', 'Cancelled', 'int', 0.8),
        rcol('no_show', 'No-show', 'int', 0.7),
        rcol('no_show_rate', 'No-show rate', 'pct', 0.8),
    ];
    $sections = [];
    if ($view === 'monthly') {
        ksort($groups);
        $sections[] = rsection('Appointments per month', array_merge([rcol('label', 'Month', 'month', 1.1)], $countCols), array_values($groups), 'No appointments fall between these dates.', $totals);
    } elseif ($view === 'summary') {
        uasort($groups, fn($x, $y) => [$x['label'] === 'Not yet assigned', -$x['total']] <=> [$y['label'] === 'Not yet assigned', -$y['total']]);
        $sections[] = rsection('By veterinarian', array_merge([rcol('label', 'Veterinarian', 'text', 1.4)], $countCols), array_values($groups), 'No appointments fall between these dates.', $totals);
        $services = q_all("SELECT sv.service_name AS label, COUNT(*) AS total, SUM(s.status_name = 'completed') AS completed
                           FROM appointment_services aps
                           JOIN appointments a ON a.appointment_id = aps.appointment_id
                           JOIN appointment_status s ON s.status_id = a.status_id
                           JOIN services sv ON sv.service_id = aps.service_id
                           WHERE a.appointment_date BETWEEN ? AND ? AND s.status_name <> 'cancelled'
                           GROUP BY sv.service_id, sv.service_name ORDER BY total DESC, sv.service_name LIMIT 10", [$from, $to]);
        $sections[] = rsection('Most booked services', [rcol('label', 'Service', 'text', 2), rcol('total', 'Appointments', 'int'), rcol('completed', 'Completed', 'int')],
            $services, 'No services were booked between these dates.', null, 'Cancelled appointments are left out.');
        ksort($hours);
        $hourRows = [];
        foreach ($hours as $h => $n) {
            $hourRows[] = ['label' => date('g A', mktime($h, 0)) . ' – ' . date('g A', mktime($h + 1, 0)), 'total' => $n];
        }
        $sections[] = rsection('Appointments by time of day', [rcol('label', 'Time', 'text', 2), rcol('total', 'Appointments', 'int')], $hourRows,
            'No appointments fall between these dates.', null, 'Cancelled appointments are left out.');
    } else {
        $sections[] = rsection('Appointments per day', array_merge([rcol('label', 'Date', 'date', 1.1)], $countCols), array_values($groups), 'No appointments fall between these dates.', $totals);
    }

    $insights = [];
    if ($all['total'] === 0) {
        $insights[] = 'No appointments fall between these dates.';
    } else {
        $due = $all['completed'] + $all['no_show'];
        if ($due > 0) {
            $insights[] = sprintf('%d of %d visits that came due were completed (%s); %s.', $all['completed'], $due, pct_text(pct($all['completed'], $due)),
                $all['no_show'] ? plural($all['no_show'], 'owner') . ' did not come' : 'nobody missed an appointment');
        }
        if ($all['cancelled'] > 0) {
            $insights[] = sprintf('%s of %d bookings were cancelled (%s).', plural($all['cancelled'], 'booking'), $all['total'], pct_text(pct($all['cancelled'], $all['total'])));
        }
        if ($weekday) {
            arsort($weekday);
            $day = array_key_first($weekday);
            $insights[] = sprintf('%s was the busiest day of the week, with %s.', $day . 's', plural($weekday[$day], 'appointment'));
        }
        if ($hours) {
            arsort($hours);
            $h = array_key_first($hours);
            $insights[] = sprintf('The busiest hour was %s – %s (%s).', date('g A', mktime($h, 0)), date('g A', mktime($h + 1, 0)), plural($hours[$h], 'appointment'));
        }
        $waiting = (int) q_value("SELECT COUNT(*) FROM appointments a JOIN appointment_status s ON s.status_id = a.status_id
                                  WHERE s.status_name = 'pending' AND a.appointment_date BETWEEN GREATEST(?, CURDATE()) AND ?", [$from, $to]);
        if ($waiting > 0) {
            $insights[] = sprintf('%s waiting to be confirmed.', plural($waiting, 'appointment is', 'appointments are'));
        }
    }
    return [
        'cards' => [
            rcard('Total appointments', number_format($all['total'])),
            rcard('Completed', number_format($all['completed']), '', 'success'),
            rcard('Cancelled', number_format($all['cancelled'])),
            rcard('No-show rate', pct_text($rate($all)), plural($all['no_show'], 'no-show') . ' of ' . plural($all['completed'] + $all['no_show'], 'visit') . ' due', $all['no_show'] ? 'danger' : ''),
        ],
        'sections' => $sections,
        'insights' => $insights,
        'definitions' => ['No-show rate: no-shows divided by the visits that came due (completed plus no-shows). Pending, confirmed and cancelled appointments are not counted in it.'],
        'counts' => $all,
    ];
}

// ---------------- Billing (Table 26, Figure 64) ----------------

function report_billing(string $from, string $to, string $view): array
{
    return match ($view) {
        'revenue' => report_billing_revenue($from, $to),
        'receivables' => report_billing_receivables($from, $to),
        default => report_billing_sales($from, $to),
    };
}

/** Bills dated in the period with what has been paid on them so far. */
function report_bills(string $from, string $to, bool $unpaidOnly = false): array
{
    $rows = q_all('SELECT b.bill_id, b.billing_date, b.due_date, b.subtotal, b.discount_amount, b.total_amount, b.payment_status, ' . bill_balance_sql() . ' AS balance,
                          o.first_name, o.last_name, o.contact_number, p.pet_name
                   FROM bills b JOIN users o ON o.user_id = b.owner_id
                   LEFT JOIN pets p ON p.pet_id = b.pet_id
                   WHERE b.billing_date BETWEEN ? AND ?' . ($unpaidOnly ? " AND b.payment_status <> 'paid'" : '') . '
                   ORDER BY b.billing_date, b.bill_id', [$from, $to]);
    $today = date('Y-m-d');
    foreach ($rows as &$r) {
        $r['code'] = invoice_code((int) $r['bill_id']);
        $r['client'] = full_name($r);
        $r['pet_name'] ??= '—';   // a walk-in bill may name no pet
        $r['paid'] = from_cents(to_cents($r['total_amount']) - to_cents($r['balance']));
        $r['days_overdue'] = max(0, (int) ((strtotime($today) - strtotime($r['due_date'] ?? $r['billing_date'])) / 86400));
        $r['overdue'] = $r['payment_status'] !== 'paid' && $r['due_date'] !== null && $r['due_date'] < $today;
    }
    unset($r);
    return $rows;
}

function cents_sum(array $rows, string $key): int
{
    return array_sum(array_map(fn($r) => to_cents($r[$key]), $rows));
}

function report_billing_sales(string $from, string $to): array
{
    $bills = report_bills($from, $to);
    $billed = cents_sum($bills, 'total_amount');
    $discount = cents_sum($bills, 'discount_amount');
    $paidCount = count(array_filter($bills, fn($b) => $b['payment_status'] === 'paid'));
    $pending = array_filter($bills, fn($b) => $b['payment_status'] !== 'paid');
    $pendingCents = cents_sum($pending, 'balance');
    $items = q_all("SELECT COALESCE(s.service_name, m.medication_name) AS label, bi.item_type, SUM(bi.quantity) AS qty, SUM(bi.total_amount) AS amount
                    FROM bill_items bi JOIN bills b ON b.bill_id = bi.bill_id
                    LEFT JOIN services s ON s.service_id = bi.service_id LEFT JOIN medications m ON m.medication_id = bi.medication_id
                    WHERE b.billing_date BETWEEN ? AND ?
                    GROUP BY bi.item_type, bi.service_id, bi.medication_id, s.service_name, m.medication_name
                    ORDER BY amount DESC, label", [$from, $to]);
    foreach ($items as &$i) {
        $i['kind'] = $i['item_type'] === 'service' ? 'Service' : 'Medication or supply';
    }
    unset($i);

    $insights = [];
    if (!$bills) {
        $insights[] = 'No bills were made between these dates.';
    } else {
        $insights[] = sprintf('%s billed %s; %s paid in full (%s).', plural(count($bills), 'bill'), peso(from_cents($billed)), number_format($paidCount), pct_text(pct($paidCount, count($bills))));
        if ($pending) {
            $insights[] = sprintf('%s still %s %s. See the accounts receivable view to follow %s up.', plural(count($pending), 'bill'), count($pending) === 1 ? 'has' : 'have', peso(from_cents($pendingCents)) . ' unpaid', count($pending) === 1 ? 'it' : 'them');
        }
        if ($items) {
            $insights[] = sprintf('The highest sales were from %s: %s (%s of sales before discounts).', $items[0]['label'], peso($items[0]['amount']),
                pct_text(pct(to_cents($items[0]['amount']), $billed + $discount)));
        }
        if ($discount > 0) {
            $insights[] = sprintf('Discounts given: %s on %s.', peso(from_cents($discount)), plural(count(array_filter($bills, fn($b) => to_cents($b['discount_amount']) > 0)), 'bill'));
        }
    }
    return [
        'cards' => [
            rcard('Total billed', peso(from_cents($billed)), $discount ? 'after ' . peso(from_cents($discount)) . ' in discounts' : 'no discounts given'),
            rcard('Total invoices', number_format(count($bills))),
            rcard('Paid invoices', number_format($paidCount), '', 'success'),
            rcard('Pending payments', number_format(count($pending)), peso(from_cents($pendingCents)) . ' still owed', $pending ? 'attention' : ''),
        ],
        'sections' => [
            rsection('Invoices', [
                rcol('code', 'Invoice', 'text', 0.9, fn($r) => url('billing/' . $r['bill_id'])),
                rcol('billing_date', 'Date', 'date', 0.9),
                rcol('client', 'Owner', 'text', 1.4),
                rcol('pet_name', 'Pet', 'text', 0.9),
                rcol('total_amount', 'Amount', 'money', 1.0),
                rcol('paid', 'Paid', 'money', 1.0),
                rcol('balance', 'Balance', 'money', 1.0),
                rcol('payment_status', 'Status', 'status', 1.0),
            ], $bills, 'No bills were made between these dates.', [
                'code' => 'Total', 'total_amount' => from_cents($billed), 'paid' => from_cents($billed - cents_sum($bills, 'balance')), 'balance' => from_cents(cents_sum($bills, 'balance')),
            ]),
            rsection('Sales by service and item', [
                rcol('label', 'Service or item', 'text', 2.2), rcol('kind', 'Type', 'text', 1.2), rcol('qty', 'Quantity', 'int', 0.8), rcol('amount', 'Amount', 'money', 1.0),
            ], $items, 'Nothing was sold between these dates.', ['label' => 'Total before discounts', 'amount' => from_cents($billed + $discount)]),
        ],
        'insights' => $insights,
        'definitions' => ['Bills are counted by their invoice date. Paid and balance show the payments recorded up to now.'],
        'counts' => ['billed' => from_cents($billed), 'invoices' => count($bills), 'paid_invoices' => $paidCount, 'pending' => count($pending), 'pending_amount' => from_cents($pendingCents)],
    ];
}

function report_billing_revenue(string $from, string $to): array
{
    $payments = q_all('SELECT pt.transaction_id, pt.receipt_number, pt.payment_date, pt.amount_paid, b.bill_id,
                              o.first_name, o.last_name, u.first_name AS by_first_name, u.last_name AS by_last_name
                       FROM payment_transactions pt
                       JOIN bills b ON b.bill_id = pt.bill_id JOIN users o ON o.user_id = b.owner_id JOIN users u ON u.user_id = pt.processed_by
                       WHERE pt.payment_date BETWEEN ? AND ?
                       ORDER BY pt.payment_date, pt.transaction_id', [$from, $to]);
    $daily = [];
    foreach ($payments as &$p) {
        $p['code'] = invoice_code((int) $p['bill_id']);
        $p['client'] = full_name($p);
        $p['received_by'] = full_name($p, 'by_');
        $d = $p['payment_date'];
        $daily[$d] ??= ['label' => $d, 'count' => 0, 'cents' => 0];
        $daily[$d]['count']++;
        $daily[$d]['cents'] += to_cents($p['amount_paid']);
    }
    unset($p);
    foreach ($daily as &$d) {
        $d['amount'] = from_cents($d['cents']);
    }
    unset($d);
    $collected = cents_sum($payments, 'amount_paid');
    // Of the bills dated in the period, how much has been paid so far.
    $bills = report_bills($from, $to);
    $billed = cents_sum($bills, 'total_amount');
    $paidOnThem = $billed - cents_sum($bills, 'balance');
    $rate = pct($paidOnThem, $billed);

    $insights = [];
    if (!$payments) {
        $insights[] = 'No cash payments were recorded between these dates.';
    } else {
        $best = $daily;
        uasort($best, fn($x, $y) => $y['cents'] <=> $x['cents']);
        $top = reset($best);
        $insights[] = sprintf('%s collected from %s, an average of %s per payment.', peso(from_cents($collected)), plural(count($payments), 'payment'), peso(from_cents(intdiv($collected, count($payments)))));
        $insights[] = sprintf('The best day was %s, with %s collected.', fmt_date($top['label']), peso($top['amount']));
    }
    if ($billed > 0) {
        $insights[] = sprintf('Of the %s billed in this period, %s has been paid so far (%s).', peso(from_cents($billed)), peso(from_cents($paidOnThem)), pct_text($rate));
    }
    return [
        'cards' => [
            rcard('Total revenue', peso(from_cents($collected)), 'cash received', 'success'),
            rcard('Payments', number_format(count($payments))),
            rcard('Billed in period', peso(from_cents($billed)), plural(count($bills), 'bill')),
            rcard('Collection rate', pct_text($rate), 'of the amount billed in the period'),
        ],
        'sections' => [
            rsection('Cash collected per day', [rcol('label', 'Date', 'date', 1.2), rcol('count', 'Payments', 'int', 0.8), rcol('amount', 'Amount', 'money', 1.0)],
                array_values($daily), 'No cash payments were recorded between these dates.', ['label' => 'Total', 'count' => count($payments), 'amount' => from_cents($collected)]),
            rsection('Payments', [
                rcol('receipt_number', 'Receipt', 'text', 1.1, fn($r) => url('billing/receipts/' . $r['transaction_id'])),
                rcol('payment_date', 'Date', 'date', 0.9),
                rcol('code', 'Invoice', 'text', 0.9, fn($r) => url('billing/' . $r['bill_id'])),
                rcol('client', 'Owner', 'text', 1.3),
                rcol('received_by', 'Received by', 'text', 1.2),
                rcol('amount_paid', 'Amount', 'money', 1.0),
            ], $payments, 'No cash payments were recorded between these dates.', ['receipt_number' => 'Total', 'amount_paid' => from_cents($collected)]),
        ],
        'insights' => $insights,
        'definitions' => ['Revenue is cash actually received on the payment dates in this period, the same figure as on the dashboard. All payments are cash.'],
        'counts' => ['collected' => from_cents($collected), 'payments' => count($payments), 'billed' => from_cents($billed), 'paid_on_period_bills' => from_cents($paidOnThem)],
    ];
}

const AGING_BUCKETS = ['Not yet due', '1–30 days', '31–60 days', '61–90 days', 'Over 90 days'];

function aging_bucket(int $daysPastDue): string
{
    return $daysPastDue <= 0 ? 'Not yet due' : ($daysPastDue <= 30 ? '1–30 days' : ($daysPastDue <= 60 ? '31–60 days' : ($daysPastDue <= 90 ? '61–90 days' : 'Over 90 days')));
}

function report_billing_receivables(string $from, string $to): array
{
    $bills = report_bills($from, $to, true);
    usort($bills, fn($x, $y) => [$y['days_overdue'], $x['bill_id']] <=> [$x['days_overdue'], $y['bill_id']]);
    $aging = array_fill_keys(AGING_BUCKETS, ['count' => 0, 'cents' => 0]);
    foreach ($bills as &$b) {
        $b['age'] = aging_bucket($b['days_overdue']);
        $aging[$b['age']]['count']++;
        $aging[$b['age']]['cents'] += to_cents($b['balance']);
    }
    unset($b);
    $owed = cents_sum($bills, 'balance');
    // Overdue means past its due date, as on the billing screen; the aging table also counts bills with no due date from their invoice date.
    $overdue = array_filter($bills, fn($b) => $b['overdue']);
    $overdueCents = cents_sum($overdue, 'balance');
    $over60 = $aging['61–90 days']['cents'] + $aging['Over 90 days']['cents'];
    $agingRows = [];
    foreach ($aging as $label => $a) {
        $agingRows[] = ['label' => $label, 'count' => $a['count'], 'amount' => from_cents($a['cents']), 'share' => pct($a['cents'], $owed)];
    }
    $insights = [];
    if (!$bills) {
        $insights[] = 'Nothing is owed on bills dated between these dates.';
    } else {
        $insights[] = sprintf('%s owed on %s; %s.', peso(from_cents($owed)), plural(count($bills), 'bill'),
            $overdueCents ? sprintf('%s of it (%s) is past its due date', peso(from_cents($overdueCents)), pct_text(pct($overdueCents, $owed))) : 'none of it is past its due date');
        $oldest = $bills[0];
        if ($oldest['days_overdue'] > 0) {
            $insights[] = sprintf('The oldest is %s for %s, %s past due (%s left).', $oldest['code'], $oldest['client'], plural($oldest['days_overdue'], 'day'), peso($oldest['balance']));
        }
        $byClient = [];
        foreach ($bills as $b) {
            $byClient[$b['client']] = ($byClient[$b['client']] ?? 0) + to_cents($b['balance']);
        }
        arsort($byClient);
        $who = array_key_first($byClient);
        if (count($byClient) > 1) {
            $insights[] = sprintf('%s owes the most: %s.', $who, peso(from_cents($byClient[$who])));
        }
        if ($over60 > 0) {
            $insights[] = sprintf('%s is more than 60 days past due. Consider calling these owners.', peso(from_cents($over60)));
        }
    }
    return [
        'cards' => [
            rcard('Total owed', peso(from_cents($owed)), plural(count($bills), 'bill'), $owed ? 'attention' : ''),
            rcard('Overdue', peso(from_cents($overdueCents)), plural(count($overdue), 'bill') . ' past the due date', $overdue ? 'danger' : ''),
            rcard('Over 60 days', peso(from_cents($over60)), 'past due'),
            rcard('Not yet due', peso($agingRows[0]['amount']), plural($aging['Not yet due']['count'], 'bill')),
        ],
        'sections' => [
            rsection('Accounts receivable by age', [rcol('label', 'Days past due', 'text', 1.4), rcol('count', 'Bills', 'int', 0.7), rcol('amount', 'Amount owed', 'money', 1.0), rcol('share', 'Share', 'pct', 0.7)],
                $agingRows, '', ['label' => 'Total', 'count' => count($bills), 'amount' => from_cents($owed)]),
            rsection('Unpaid bills, oldest first', [
                rcol('code', 'Invoice', 'text', 0.9, fn($r) => url('billing/' . $r['bill_id'])),
                rcol('billing_date', 'Date', 'date', 0.9),
                rcol('due_date', 'Due', 'date', 0.9),
                rcol('client', 'Owner', 'text', 1.3),
                rcol('contact_number', 'Contact', 'text', 1.0),
                rcol('total_amount', 'Amount', 'money', 0.9),
                rcol('balance', 'Balance', 'money', 0.9),
                rcol('days_overdue', 'Days past due', 'int', 0.8),
            ], $bills, 'Nothing is owed on bills dated between these dates.', ['code' => 'Total', 'total_amount' => from_cents(cents_sum($bills, 'total_amount')), 'balance' => from_cents($owed)]),
        ],
        'insights' => $insights,
        'definitions' => ['Covers unpaid and partly paid bills with an invoice date in this period, as of today. Days past due count from the due date, or from the invoice date when a bill has no due date.'],
        'counts' => ['owed' => from_cents($owed), 'bills' => count($bills), 'overdue' => from_cents($overdueCents), 'aging' => $agingRows],
    ];
}

// ---------------- Inventory (Figure 65) ----------------

function report_inventory(string $from, string $to): array
{
    $levels = stock_levels();
    $summary = ['in stock' => 0, 'low stock' => 0, 'out of stock' => 0];
    $value = 0;
    foreach ($levels as &$l) {
        $summary[$l['stock_status']]++;
        $value += to_cents($l['stock_value']);
        $l['stock'] = stock_qty($l['usable'], $l['unit_of_measure']);
    }
    unset($l);
    $moves = q_all("SELECT m.medication_id, m.medication_name AS label, m.unit_of_measure,
                           SUM(CASE WHEN t.transaction_type = 'addition' THEN t.quantity_change ELSE 0 END) AS added,
                           -SUM(CASE WHEN t.transaction_type = 'billing' THEN t.quantity_change ELSE 0 END) AS billed,
                           -SUM(CASE WHEN t.transaction_type = 'deduction' THEN t.quantity_change ELSE 0 END) AS removed,
                           SUM(t.quantity_change) AS net
                    FROM inventory_transactions t JOIN inventory i ON i.inventory_id = t.inventory_id JOIN medications m ON m.medication_id = i.medication_id
                    WHERE t.created_at >= ? AND t.created_at < DATE_ADD(?, INTERVAL 1 DAY)
                    GROUP BY m.medication_id, m.medication_name, m.unit_of_measure ORDER BY billed DESC, m.medication_name", [$from, $to]);
    $expiring = expiring_batches();
    $low = array_values(array_filter($levels, fn($l) => $l['stock_status'] !== 'in stock'));

    $insights = [];
    if (!$levels) {
        $insights[] = 'There are no items in inventory yet.';
    }
    if ($low) {
        $names = array_map(fn($l) => $l['medication_name'] . ' (' . $l['usable'] . ' left)', array_slice($low, 0, 6));
        $insights[] = sprintf('Reorder soon: %s%s.', implode(', ', $names), count($low) > 6 ? ', and ' . (count($low) - 6) . ' more' : '');
    } elseif ($levels) {
        $insights[] = 'Every item is above its reorder level.';
    }
    if ($expiring) {
        $expired = array_filter($expiring, fn($b) => $b['expiry_date'] < date('Y-m-d'));
        $insights[] = sprintf('%s %s expired or expire within %d days%s.', plural(count($expiring), 'batch', 'batches'), count($expiring) === 1 ? 'has' : 'have', EXPIRY_WARNING_DAYS,
            $expired ? ' (' . count($expired) . ' already expired; take them off the shelf and adjust the stock)' : '');
    }
    $used = array_filter($moves, fn($m) => (int) $m['billed'] > 0);
    if ($used) {
        $top = reset($used);
        $insights[] = sprintf('The most used item in the period was %s: %s billed.', $top['label'], stock_qty((int) $top['billed'], $top['unit_of_measure']));
    }
    $removed = array_sum(array_map(fn($m) => (int) $m['removed'], $moves));
    if ($removed > 0) {
        $insights[] = sprintf('%s taken out of stock by adjustments (expired, damaged, lost or used without billing). The item pages show each reason.', plural($removed, 'unit'));
    }
    return [
        'cards' => [
            rcard('Total items', number_format(count($levels)), 'worth ' . peso(from_cents($value)) . ' at cost'),
            rcard('In stock', number_format($summary['in stock']), '', 'success'),
            rcard('Low stock', number_format($summary['low stock']), '', $summary['low stock'] ? 'attention' : ''),
            rcard('Out of stock', number_format($summary['out of stock']), '', $summary['out of stock'] ? 'danger' : ''),
        ],
        'sections' => [
            rsection('Stock levels now', [
                rcol('medication_name', 'Item', 'text', 1.8, fn($r) => url('inventory/' . $r['medication_id'])),
                rcol('category_name', 'Category', 'text', 1.2),
                rcol('stock', 'Current stock', 'text', 1.0),
                rcol('reorder_level', 'Reorder level', 'int', 0.8),
                rcol('stock_status', 'Status', 'status', 0.9),
                rcol('stock_value', 'Value at cost', 'money', 1.0),
            ], $levels, 'There are no items in inventory yet.', ['medication_name' => 'Total', 'stock_value' => from_cents($value)]),
            rsection('Stock movement in the period', [
                rcol('label', 'Item', 'text', 1.8, fn($r) => url('inventory/' . $r['medication_id'])),
                rcol('unit_of_measure', 'Unit', 'text', 0.7),
                rcol('added', 'Added', 'int', 0.8),
                rcol('billed', 'Used in billing', 'int', 0.9),
                rcol('removed', 'Taken out', 'int', 0.8),
                rcol('net', 'Net change', 'int', 0.8),
            ], $moves, 'No stock moved between these dates.', null, 'Added covers deliveries, opening stock and upward corrections. Taken out covers adjustments: expired, damaged, lost, used without billing, or count corrections.'),
        ],
        'insights' => $insights,
        'definitions' => ['Stock levels and the four figures are as of the moment the report was made; expired units are not counted as stock. The movement table covers the chosen dates.'],
        'counts' => ['items' => count($levels), 'in' => $summary['in stock'], 'low' => $summary['low stock'], 'out' => $summary['out of stock'], 'value' => from_cents($value), 'moves' => $moves],
    ];
}

// ---------------- Monthly summary (Figure 39) ----------------

function reports_month_summary(string $month): array
{
    $from = $month . '-01';
    $to = date('Y-m-t', strtotime($from));
    return [
        'month' => $month,
        'from' => $from,
        'to' => $to,
        'billed' => (string) q_value('SELECT COALESCE(SUM(total_amount), 0) FROM bills WHERE billing_date BETWEEN ? AND ?', [$from, $to]),
        'collected' => (string) q_value('SELECT COALESCE(SUM(amount_paid), 0) FROM payment_transactions WHERE payment_date BETWEEN ? AND ?', [$from, $to]),
        'appointments' => (int) q_value('SELECT COUNT(*) FROM appointments WHERE appointment_date BETWEEN ? AND ?', [$from, $to]),
        'records' => (int) q_value('SELECT COUNT(*) FROM medical_records WHERE visit_date BETWEEN ? AND ?', [$from, $to]),
        'low_stock' => count(low_stock_items()),
    ];
}

// ---------------- Files: PDF, CSV, and the list of generated reports ----------------

function report_file_name(array $r, string $ext): string
{
    $slug = $r['type'] . ($r['view'] !== '' ? '-' . $r['view'] : '');
    return "$slug-report-{$r['from']}-to-{$r['to']}.$ext";
}

/** Save a generated file and list it under "Recently generated reports". Returns the new id. */
function store_generated_report(array $r, string $format, string $bytes, int $userId): int
{
    $stored = bin2hex(random_bytes(16)) . '.' . $format;
    if (file_put_contents(storage_dir('reports') . '/' . $stored, $bytes, LOCK_EX) === false) {
        throw new RuntimeException('Could not save the report file.');
    }
    return insert('generated_reports', [
        'report_type' => $r['type'],
        'report_view' => $r['view'] !== '' ? $r['view'] : null,
        'title' => mb_substr($r['heading'], 0, 150),
        'period_from' => $r['from'],
        'period_to' => $r['to'],
        'file_format' => $format,
        'file_name' => report_file_name($r, $format),
        'stored_name' => $stored,
        'file_size' => strlen($bytes),
        'generated_by' => $userId,
    ]);
}

function recent_reports(int $limit = 15): array
{
    return q_all('SELECT g.*, u.first_name, u.last_name FROM generated_reports g JOIN users u ON u.user_id = g.generated_by
                  ORDER BY g.created_at DESC, g.report_id DESC LIMIT ' . max(1, min(100, $limit)));
}

function fmt_bytes(int $bytes): string
{
    return $bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : ($bytes >= 1024 ? number_format($bytes / 1024, 0) . ' KB' : $bytes . ' bytes');
}

function send_download(string $bytes, string $mime, string $fileName, bool $inline = false): never
{
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($bytes));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '-', $fileName) . '"');
    header('Cache-Control: private, no-store');
    echo $bytes;
    exit;
}

/** Spreadsheet file: UTF-8 CSV with a byte-order mark so Excel reads the peso sign and names correctly. */
function report_csv(array $r): string
{
    $out = fopen('php://temp', 'r+');
    $put = function (array $cells) use ($out) {
        // A cell that starts with = + - @ could run as a formula in Excel; a leading apostrophe stops that.
        fputcsv($out, array_map(fn($c) => preg_match('/^[=+\-@\t\r]/', (string) $c) && !is_numeric($c) ? "'" . $c : (string) $c, $cells), ',', '"', '');
    };
    $put([setting('clinic_name', 'Paws, Beaks & Hooves Veterinary Clinic')]);
    $put([$r['heading']]);
    $put(['Period', $r['from'], $r['to']]);
    $put(['Generated', $r['generated_at']]);
    $put([]);
    foreach ($r['cards'] as $c) {
        $put([$c['label'], $c['value'], $c['note']]);
    }
    foreach ($r['sections'] as $s) {
        $put([]);
        $put([$s['title']]);
        $put(array_map(fn($c) => $c['label'], $s['cols']));
        foreach ($s['rows'] as $row) {
            $put(array_map(fn($c) => report_cell_raw($c, $row[$c['key']] ?? null), $s['cols']));
        }
        if ($s['totals']) {
            $put(array_map(fn($c) => isset($s['totals'][$c['key']]) ? report_cell_raw($c['kind'] === 'date' || $c['kind'] === 'month' ? ['kind' => 'text'] : $c, $s['totals'][$c['key']]) : '', $s['cols']));
        }
    }
    if ($r['insights']) {
        $put([]);
        $put(['Insights']);
        foreach ($r['insights'] as $i) {
            $put([$i]);
        }
    }
    rewind($out);
    return "\xEF\xBB\xBF" . stream_get_contents($out);
}

/**
 * Lay out one or more reports in a PDF.
 * A plain working document: portrait A4, black and white safe (no colour carries
 * meaning, no filled blocks), clinic header, ruled tables, page numbers. Figures and totals are unchanged.
 */
function report_pdf(array $reports, string $docTitle, array $user): string
{
    $maxCols = 0;
    foreach ($reports as $r) {
        foreach ($r['sections'] as $s) {
            $maxCols = max($maxCols, count($s['cols']));
        }
    }
    $pdf = new Pdf('P');
    $pdf->setTitle($docTitle);
    $clinic = setting('clinic_name', 'Paws, Beaks & Hooves Veterinary Clinic');
    $contact = implode('  ·  ', array_filter([
        setting('clinic_address', 'General Santos City'), setting('clinic_contact_number', ''), setting('clinic_email', ''),
    ], fn($v) => trim((string) $v) !== ''));
    $m = 48;
    $bottom = $pdf->h - 56;
    $innerW = $pdf->w - 2 * $m;
    $ink = '#000000';
    $grey = '#444444';
    $rule = '#000000';
    $hair = '#9a9a9a';
    $cell = $maxCols > 7 ? 7.0 : 8.0;   // many columns: a smaller type size keeps the page portrait
    $y = 0.0;
    $newPage = function () use ($pdf, $m, &$y) {
        $pdf->addPage();
        $y = $m;
    };
    $need = function (float $h) use (&$y, $bottom, $newPage) {
        if ($y + $h > $bottom) {
            $newPage();
        }
    };

    foreach ($reports as $r) {
        $newPage();
        // Clinic header, then the report's title and period, then a rule.
        $pdf->setFont(true, 11);
        $pdf->text($m, $y, $clinic, $ink);
        $y += 15;
        if ($contact !== '') {
            $pdf->setFont(false, 8.5);
            $pdf->text($m, $y, $pdf->fit($contact, $innerW), $grey);
            $y += 13;
        }
        $pdf->line($m, $y, $pdf->w - $m, $y, $rule, 1);
        $y += 14;
        $pdf->setFont(true, 15);
        $pdf->text($m, $y, $r['heading'], $ink);
        $y += 21;
        $pdf->setFont(false, 9);
        $pdf->text($m, $y, 'Period: ' . $r['period'] . '   ·   Generated ' . fmt_datetime($r['generated_at']) . ' by ' . full_name($user), $grey);
        $y += 20;

        // Summary figures: a ruled row of label and value, no fills.
        $n = count($r['cards']);
        if ($n) {
            $per = $n > 4 ? (int) ceil($n / 2) : $n;
            $cw = $innerW / $per;
            $ch = 40;
            foreach (array_chunk($r['cards'], $per) as $line) {
                $pdf->line($m, $y, $m + $innerW, $y, $rule, 0.75);
                foreach ($line as $i => $c) {
                    $x = $m + $i * $cw;
                    if ($i > 0) {
                        $pdf->line($x, $y, $x, $y + $ch, $hair, 0.5);
                    }
                    $pdf->setFont(false, 7.5);
                    $pdf->text($x + 6, $y + 6, $pdf->fit($c['label'], $cw - 12), $grey);
                    $pdf->setFont(true, 12);
                    $pdf->text($x + 6, $y + 17, $pdf->fit($c['value'], $cw - 12), $ink);
                    if ($c['note'] !== '') {
                        $pdf->setFont(false, 7);
                        $pdf->text($x + 6, $y + 31, $pdf->fit($c['note'], $cw - 12), $grey);
                    }
                }
                $y += $ch;
                $pdf->line($m, $y, $m + $innerW, $y, $rule, 0.75);
            }
            $y += 20;
        }

        // Tables: a ruled header, a hairline under each row, a heavier rule above the total.
        foreach ($r['sections'] as $s) {
            $cols = $s['cols'];
            $totalW = array_sum(array_column($cols, 'w'));
            $widths = array_map(fn($c) => $innerW * $c['w'] / $totalW, $cols);
            $rowH = $cell + 7;
            $drawHead = function () use ($pdf, $cols, $widths, $m, $innerW, $rowH, $cell, $ink, $rule, &$y) {
                $pdf->line($m, $y, $m + $innerW, $y, $rule, 0.75);
                $pdf->setFont(true, $cell - 0.5);
                $x = $m;
                foreach ($cols as $i => $c) {
                    $right = report_col_right($c);
                    $pdf->text($right ? $x + $widths[$i] - 4 : $x + 4, $y + 4.5, $pdf->fit($c['label'], $widths[$i] - 8), $ink, $right ? 'R' : 'L');
                    $x += $widths[$i];
                }
                $y += $rowH + 1;
                $pdf->line($m, $y, $m + $innerW, $y, $rule, 0.75);
            };
            $need(20 + 2 * $rowH + 10);
            $pdf->setFont(true, 10.5);
            $pdf->text($m, $y, $s['title'], $ink);
            $y += 16;
            if (!$s['rows'] && $s['empty'] !== '') {
                $pdf->setFont(false, 9);
                $pdf->text($m, $y, $s['empty'], $grey);
                $y += 22;
                continue;
            }
            $drawHead();
            $rows = $s['rows'];
            if ($s['totals']) {
                $rows[] = $s['totals'] + ['__total' => true];
            }
            $last = count($rows) - 1;
            foreach ($rows as $ri => $row) {
                $isTotal = !empty($row['__total']);
                if ($y + $rowH > $bottom) {
                    $newPage();
                    $pdf->setFont(true, 9);
                    $pdf->text($m, $y, $s['title'] . ' (continued)', $grey);
                    $y += 14;
                    $drawHead();
                }
                if ($isTotal) {
                    $pdf->line($m, $y, $m + $innerW, $y, $rule, 1);
                }
                $pdf->setFont($isTotal, $cell);
                $x = $m;
                foreach ($cols as $i => $c) {
                    $v = $row[$c['key']] ?? null;
                    $text = $isTotal && in_array($c['kind'], ['date', 'month'], true) ? (string) $v : ($isTotal && $v === null ? '' : report_cell_text($c, $v));
                    $right = report_col_right($c);
                    $pdf->text($right ? $x + $widths[$i] - 4 : $x + 4, $y + 4, $pdf->fit($text, $widths[$i] - 8), $ink, $right ? 'R' : 'L');
                    $x += $widths[$i];
                }
                $y += $rowH;
                $pdf->line($m, $y, $m + $innerW, $y, $ri === $last ? $rule : $hair, $ri === $last ? 0.75 : 0.35);
            }
            $y += 8;
            if ($s['note'] !== '') {
                $pdf->setFont(false, 7.5);
                $need(12);
                $y += $pdf->paragraph($m, $y, $innerW, $s['note'], $grey);
            }
            $y += 12;
        }

        // Insights and definitions
        if ($r['insights']) {
            $need(40);
            $pdf->setFont(true, 10.5);
            $pdf->text($m, $y, 'Insights', $ink);
            $y += 16;
            $pdf->setFont(false, 9);
            foreach ($r['insights'] as $i) {
                $lines = $pdf->wrap($i, $innerW - 14);
                $need(count($lines) * 12.2 + 4);
                $pdf->text($m + 2, $y, '-', $ink);
                $y += $pdf->paragraph($m + 12, $y, $innerW - 14, $i, $ink) + 4;
            }
            $y += 8;
        }
        foreach (array_merge($r['definitions'] ?? [], $r['notes']) as $d) {
            $pdf->setFont(false, 7.5);
            $need(24);
            $y += $pdf->paragraph($m, $y, $innerW, $d, $grey) + 3;
        }
    }

    $pdf->eachPage(function (Pdf $p, int $page, int $count) use ($clinic, $docTitle, $m, $rule, $grey) {
        $p->setFont(false, 7.5);
        $p->line($m, $p->h - 40, $p->w - $m, $p->h - 40, $rule, 0.5);
        $p->text($m, $p->h - 34, $p->fit($clinic . ' · ' . $docTitle, $p->w - 2 * $m - 70), $grey);
        $p->text($p->w - $m, $p->h - 34, "Page $page of $count", $grey, 'R');
    });
    return $pdf->output();
}

function report_col_right(array $col): bool
{
    return in_array($col['kind'], ['int', 'money', 'pct'], true);
}

// ---------------- Routes ----------------

route('GET', '/reports', function () {
    $user = require_earnings_access();
    $month = query_param('month', date('Y-m'));
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        $month = date('Y-m');
    }
    return render('reports/index', [
        'title' => 'Reports',
        'user' => $user,
        'summary' => reports_month_summary($month),
        'recent' => recent_reports(),
    ]);
});

// Every report for one month in a single PDF ("Export all" in Figure 39).
route('GET', '/reports/month/pdf', function () {
    $user = require_earnings_access();
    $month = query_param('month', date('Y-m'));
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        abort(404, 'Pick a month to export.');
    }
    $from = $month . '-01';
    $to = min(date('Y-m-t', strtotime($from)), max($from, date('Y-m-d')));
    $reports = [
        build_report('medical-records', $from, $to),
        build_report('appointments', $from, $to, 'daily'),
        build_report('billing', $from, $to, 'sales'),
        build_report('billing', $from, $to, 'revenue'),
        build_report('inventory', $from, $to),
    ];
    $title = 'Monthly reports — ' . date('F Y', strtotime($from));
    $bytes = report_pdf($reports, $title, $user);
    $meta = ['type' => 'all', 'view' => '', 'heading' => $title, 'from' => $from, 'to' => $to];
    store_generated_report($meta, 'pdf', $bytes, (int) $user['user_id']);
    send_download($bytes, 'application/pdf', report_file_name($meta, 'pdf'));
});

route('GET', '/reports/files/{id}', function ($id) {
    require_earnings_access();
    $f = q_row('SELECT * FROM generated_reports WHERE report_id = ?', [(int) $id]) ?? abort(404, 'That report file was not found.');
    $path = storage_dir('reports') . '/' . $f['stored_name'];
    if (!preg_match('/^[a-f0-9]{32}\.(pdf|csv)$/', $f['stored_name']) || !is_file($path)) {
        abort(404, 'That report file is no longer on this computer. Open the report and download it again.');
    }
    $inline = query_param('view') === '1' && $f['file_format'] === 'pdf';
    send_download((string) file_get_contents($path), $f['file_format'] === 'pdf' ? 'application/pdf' : 'text/csv; charset=utf-8', $f['file_name'], $inline);
});

foreach (array_keys(REPORT_TYPES) as $slug) {
    route('GET', "/reports/$slug", function () use ($slug) {
        $user = require_earnings_access();
        $f = report_filters($slug, $_GET);
        $report = $f['errors'] ? null : build_report($slug, $f['from'], $f['to'], $f['view']);
        if ($f['errors']) {
            http_response_code(422);
        }
        return render('reports/show', [
            'title' => REPORT_TYPES[$slug]['title'],
            'user' => $user,
            'slug' => $slug,
            'meta' => REPORT_TYPES[$slug],
            'f' => $f,
            'r' => $report,
            'scripts' => ['reports'],
        ]);
    });
    foreach (['pdf' => 'application/pdf', 'csv' => 'text/csv; charset=utf-8'] as $ext => $mime) {
        route('GET', "/reports/$slug/" . ($ext === 'csv' ? 'excel' : 'pdf'), function () use ($slug, $ext, $mime) {
            $user = require_earnings_access();
            $f = report_filters($slug, $_GET);
            if ($f['errors']) {
                redirect('reports/' . $slug, $_GET);
            }
            $r = build_report($slug, $f['from'], $f['to'], $f['view']);
            $bytes = $ext === 'pdf' ? report_pdf([$r], $r['heading'], $user) : report_csv($r);
            store_generated_report($r, $ext, $bytes, (int) $user['user_id']);
            send_download($bytes, $mime, report_file_name($r, $ext));
        });
    }
}
