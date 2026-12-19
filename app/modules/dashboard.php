<?php
declare(strict_types=1);

// Module 1: Dashboard Management – System Overview (Table 12, Figure 30).

/**
 * The six figures from Table 12 for a period (default: this month), plus today's count.
 * Revenue counts cash actually received in the period; pending payments are all unpaid balances.
 */
function dashboard_metrics(?string $from = null, ?string $to = null): array
{
    $from ??= date('Y-m-01');
    $to ??= date('Y-m-t');
    $counts = q_row("SELECT COUNT(*) AS total,
                            SUM(s.status_name = 'pending') AS pending,
                            SUM(s.status_name = 'completed') AS completed
                     FROM appointments a JOIN appointment_status s ON s.status_id = a.status_id
                     WHERE a.appointment_date BETWEEN ? AND ?", [$from, $to]);
    return [
        'from' => $from,
        'to' => $to,
        'total_appointments' => (int) $counts['total'],
        'pending_appointments' => (int) q_value("SELECT COUNT(*) FROM appointments a JOIN appointment_status s ON s.status_id = a.status_id
                                                 WHERE s.status_name = 'pending' AND a.appointment_date >= CURDATE()"),
        'pending_in_period' => (int) $counts['pending'],
        'completed_appointments' => (int) $counts['completed'],
        'today_appointments' => (int) q_value("SELECT COUNT(*) FROM appointments a JOIN appointment_status s ON s.status_id = a.status_id
                                               WHERE a.appointment_date = CURDATE() AND s.status_name IN ('pending','confirmed','completed')"),
        'total_revenue' => (string) q_value('SELECT COALESCE(SUM(amount_paid), 0) FROM payment_transactions WHERE payment_date BETWEEN ? AND ?', [$from, $to]),
        'pending_payments' => outstanding_total(),
        'unpaid_bills' => (int) q_value("SELECT COUNT(*) FROM bills WHERE payment_status <> 'paid'"),
        'low_stock' => count(low_stock_items()),
    ];
}

function todays_schedule(): array
{
    return q_all("SELECT a.appointment_id, a.appointment_time, s.status_name, p.pet_name, pt.type_name,
                         o.first_name, o.last_name, v.first_name AS vet_first_name, v.last_name AS vet_last_name
                  FROM appointments a
                  JOIN appointment_status s ON s.status_id = a.status_id
                  JOIN pets p ON p.pet_id = a.pet_id
                  JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id
                  JOIN users o ON o.user_id = a.owner_id
                  LEFT JOIN users v ON v.user_id = a.veterinarian_id
                  WHERE a.appointment_date = CURDATE() AND s.status_name IN ('pending','confirmed','completed','no-show')
                  ORDER BY a.appointment_time");
}

/** "Coming up": the next 3 visits after today that are still on, pending or confirmed. */
function upcoming_appointments(int $limit = 3): array
{
    return q_all("SELECT a.appointment_id, a.appointment_date, a.appointment_time, s.status_name, p.pet_name, pt.type_name,
                         o.first_name, o.last_name, v.first_name AS vet_first_name, v.last_name AS vet_last_name
                  FROM appointments a
                  JOIN appointment_status s ON s.status_id = a.status_id
                  JOIN pets p ON p.pet_id = a.pet_id
                  JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id
                  JOIN users o ON o.user_id = a.owner_id
                  LEFT JOIN users v ON v.user_id = a.veterinarian_id
                  WHERE a.appointment_date > CURDATE() AND s.status_name IN ('pending','confirmed')
                  ORDER BY a.appointment_date, a.appointment_time, a.appointment_id
                  LIMIT " . (int) $limit);
}

function dashboard_attention(): array
{
    return [
        'low_stock' => low_stock_items(),
        'expiring' => expiring_batches(),
        'unverified_pets' => (int) q_value("SELECT COUNT(*) FROM pets WHERE verification_status = 'unverified'"),
    ];
}

route('GET', '/dashboard', function () {
    $user = require_staff();
    return render('dashboard/index', [
        'title' => 'Dashboard',
        'user' => $user,
        'm' => dashboard_metrics(),
        'money' => can_see_earnings($user),
        'today' => todays_schedule(),
        'upcoming' => upcoming_appointments(),
        'attention' => dashboard_attention(),
        'requests' => appointment_requests(),
        'stamp' => schedule_stamp(),
        'scripts' => ['dashboard', 'schedule'],
    ]);
});

// Live figures for the dashboard (refreshed by the page every minute).
route('GET', '/dashboard/metrics', function () {
    $user = require_staff();
    $m = dashboard_metrics();
    $out = [
        'total_appointments' => (string) $m['total_appointments'],
        'pending_appointments' => (string) $m['pending_appointments'],
        'completed_appointments' => (string) $m['completed_appointments'],
        'today_appointments' => (string) $m['today_appointments'],
        'low_stock' => (string) $m['low_stock'],
        'updated' => date('g:i A'),
    ];
    if (can_see_earnings($user)) {
        $out['total_revenue'] = peso($m['total_revenue']);
        $out['pending_payments'] = peso($m['pending_payments']);
    }
    json_response($out);
});
