<?php
declare(strict_types=1);

// Module 1, integration: dashboard figures against real data, and access through Apache.

function m1_bill(int $ownerId, int $staffId, string $total, string $status, array $payments = [], ?string $date = null): int
{
    $billId = insert('bills', [
        'owner_id' => $ownerId, 'created_by' => $staffId, 'billing_date' => $date ?? date('Y-m-d'),
        'subtotal' => $total, 'discount_amount' => '0.00', 'total_amount' => $total, 'payment_status' => $status,
    ]);
    foreach ($payments as $i => [$amount, $payDate]) {
        insert('payment_transactions', ['bill_id' => $billId, 'processed_by' => $staffId, 'payment_date' => $payDate,
            'amount_paid' => $amount, 'receipt_number' => "OR-T$billId-$i"]);
    }
    return $billId;
}

test('appointment counts cover this month; pending counts every upcoming request', function () {
    $owner = make_owner();
    $pet = make_pet($owner['user_id']);
    $first = date('Y-m-01');
    $nextMonth = date('Y-m-d', strtotime('first day of next month'));
    make_appointment($pet, ['appointment_date' => $first, 'status_id' => status_id('completed')]);
    make_appointment($pet, ['appointment_date' => $first, 'status_id' => status_id('cancelled')]);
    make_appointment($pet, ['appointment_date' => date('Y-m-d'), 'status_id' => status_id('pending')]);
    make_appointment($pet, ['appointment_date' => $nextMonth, 'status_id' => status_id('pending')]);
    $m = dashboard_metrics();
    assert_eq(3, $m['total_appointments'], 'appointments this month');
    assert_eq(1, $m['completed_appointments'], 'completed this month');
    assert_eq(2, $m['pending_appointments'], 'pending requests from today on');
});

test("today's count leaves out cancelled visits", function () {
    $pet = make_pet(make_owner()['user_id']);
    make_appointment($pet, ['appointment_date' => date('Y-m-d'), 'status_id' => status_id('confirmed')]);
    make_appointment($pet, ['appointment_date' => date('Y-m-d'), 'appointment_time' => '10:00:00', 'status_id' => status_id('cancelled')]);
    assert_eq(1, dashboard_metrics()['today_appointments'], 'today');
    assert_eq(1, count(array_filter(todays_schedule(), fn($a) => $a['status_name'] === 'confirmed')), 'schedule rows');
});

test('coming up: the next 3 visits after today, pending or confirmed only, in date and time order', function () {
    $pet = make_pet(make_owner()['user_id']);
    $day = fn(int $n) => date('Y-m-d', strtotime("+$n days"));
    assert_eq([], upcoming_appointments(), 'none booked');
    make_appointment($pet, ['appointment_date' => date('Y-m-d'), 'status_id' => status_id('confirmed')]);           // today: not "coming up"
    make_appointment($pet, ['appointment_date' => $day(1), 'appointment_time' => '08:00:00', 'status_id' => status_id('cancelled')]);
    make_appointment($pet, ['appointment_date' => $day(1), 'appointment_time' => '08:30:00', 'status_id' => status_id('no-show')]);
    $c = make_appointment($pet, ['appointment_date' => $day(3), 'appointment_time' => '09:00:00', 'status_id' => status_id('confirmed')]);
    $b = make_appointment($pet, ['appointment_date' => $day(1), 'appointment_time' => '15:00:00', 'status_id' => status_id('pending')]);
    $a = make_appointment($pet, ['appointment_date' => $day(1), 'appointment_time' => '09:30:00', 'status_id' => status_id('confirmed')]);
    make_appointment($pet, ['appointment_date' => $day(5), 'status_id' => status_id('confirmed')]);                    // the 4th: left out
    $rows = upcoming_appointments();
    assert_eq([$a['appointment_id'], $b['appointment_id'], $c['appointment_id']], array_map(fn($r) => (int) $r['appointment_id'], $rows), 'next three, in order');
    assert_same($day(1), $rows[0]['appointment_date']);
});

test('HTTP: the dashboard always shows Coming up, with one line when nothing is booked', function () {
    reset_test_db('paws_e2e');
    $staff = on_e2e_db(fn() => make_user(ROLE_STAFF));
    $c = (new TestClient())->login($staff['email']);
    $c->get('dashboard');
    assert_contains('Coming up', $c->body);
    assert_contains('No appointments booked after today.', $c->body);
    $a = on_e2e_db(function () {
        $pet = make_pet(make_owner()['user_id'], ['pet_name' => 'Mochi']);
        return make_appointment($pet, ['appointment_date' => date('Y-m-d', strtotime('+2 days')), 'appointment_time' => '10:30:00']);
    });
    $c->get('dashboard');
    assert_not_contains('No appointments booked after today.', $c->body);
    assert_contains('appointments/' . $a['appointment_id'], $c->body);
    assert_contains('Mochi', $c->body);
    assert_contains('10:30 AM', $c->body);
});

test('revenue counts cash received in the period, not bills issued', function () {
    $owner = make_owner();
    $staff = make_user(ROLE_STAFF);
    $lastMonth = date('Y-m-d', strtotime('last day of previous month'));
    m1_bill($owner['user_id'], $staff['user_id'], '1000.00', 'paid', [['1000.00', date('Y-m-d')]]);
    m1_bill($owner['user_id'], $staff['user_id'], '500.00', 'paid', [['500.00', $lastMonth]], $lastMonth);
    m1_bill($owner['user_id'], $staff['user_id'], '800.00', 'unpaid');
    assert_eq('1000.00', dashboard_metrics()['total_revenue'], 'revenue this month');
});

test('pending payments = what is still owed, after partial payments', function () {
    $owner = make_owner();
    $staff = make_user(ROLE_STAFF);
    m1_bill($owner['user_id'], $staff['user_id'], '800.00', 'unpaid');
    m1_bill($owner['user_id'], $staff['user_id'], '1000.00', 'partially_paid', [['300.00', date('Y-m-d')]]);
    m1_bill($owner['user_id'], $staff['user_id'], '450.00', 'paid', [['450.00', date('Y-m-d')]]);
    $m = dashboard_metrics();
    assert_eq('1500.00', $m['pending_payments'], 'outstanding');
    assert_eq(2, $m['unpaid_bills'], 'bills not fully paid');
});

test('low stock: expired units do not count as usable stock', function () {
    $ok = make_medication(['medication_name' => 'Amoxicillin'], 50, null, 10);
    $low = make_medication(['medication_name' => 'Rabies vaccine'], 3, null, 5);
    $expiredOnly = make_medication(['medication_name' => 'Deworming tablet'], 40, date('Y-m-d', strtotime('-1 day')), 5);
    $names = array_column(low_stock_items(), 'stock_status', 'medication_name');
    assert_false(isset($names['Amoxicillin']), 'Amoxicillin is fine');
    assert_same('low stock', $names['Rabies vaccine'] ?? null);
    assert_same('out of stock', $names['Deworming tablet'] ?? null);
    assert_eq(2, dashboard_metrics()['low_stock'], 'low stock count');
});

test('stock across batches is added up; inactive items are ignored', function () {
    $m = make_medication(['medication_name' => 'Syringe 3ml', 'unit_of_measure' => 'pc'], 4, null, 5);
    insert('inventory', ['medication_id' => $m['medication_id'], 'batch_number' => 'B-extra', 'stock_quantity' => 10, 'reorder_level' => 5, 'unit_cost' => '5.00', 'expiry_date' => null]);
    make_medication(['medication_name' => 'Old item', 'status' => 'inactive'], 0);
    $levels = array_column(stock_levels(), null, 'medication_name');
    assert_eq(14, $levels['Syringe 3ml']['usable'], 'usable units');
    assert_same('in stock', $levels['Syringe 3ml']['stock_status']);
    assert_false(isset($levels['Old item']), 'inactive item hidden');
});

test('batches expiring within 30 days are listed for attention', function () {
    make_medication(['medication_name' => 'Soon'], 5, date('Y-m-d', strtotime('+10 days')));
    make_medication(['medication_name' => 'Later'], 5, date('Y-m-d', strtotime('+90 days')));
    $names = array_column(expiring_batches(), 'medication_name');
    assert_eq(['Soon'], $names, 'expiring');
});

// ---- Through Apache ----

test('HTTP: logged-out visitors are sent to log in', function () {
    $c = (new TestClient())->get('dashboard');
    assert_eq(303, $c->status, 'status');
    assert_contains('/login', $c->location());
});

test('HTTP: pet owners cannot open the dashboard (403)', function () {
    $o = on_e2e_db(fn() => make_owner(['password' => password_hash(TEST_PASSWORD, PASSWORD_DEFAULT)]));
    $c = (new TestClient())->login($o['email']);
    $c->get('dashboard');
    assert_eq(403, $c->status, 'status');
    $c->get('dashboard/metrics');
    assert_eq(403, $c->status, 'metrics status');
});

test('HTTP: the veterinarian sees the six figures; the live endpoint returns JSON', function () {
    $s = on_e2e_db(fn() => make_user(ROLE_VET));
    $c = (new TestClient())->login($s['email']);
    $c->get('dashboard');
    assert_eq(200, $c->status, 'status');
    foreach (['Appointments this month', 'Pending appointments', 'Completed appointments', 'Total revenue', 'Pending payments', 'Low stock alerts'] as $label) {
        assert_contains($label, $c->body, 'dashboard');
    }
    $c->get('dashboard/metrics');
    assert_contains('application/json', $c->headers['content-type'] ?? '', 'content type');
    $data = json_decode($c->body, true);
    assert_true(isset($data['total_revenue'], $data['low_stock']), 'json has the figures');
});

test('HTTP: names typed by users are escaped on the dashboard', function () {
    [$s] = on_e2e_db(function () {
        $s = make_user(ROLE_STAFF);
        $owner = make_owner(['first_name' => '<b>Evil</b>']);
        $pet = make_pet($owner['user_id'], ['pet_name' => '<script>alert(1)</script>']);
        make_appointment($pet, ['appointment_date' => date('Y-m-d')]);
        return [$s];
    });
    $c = (new TestClient())->login($s['email']);
    $c->get('dashboard');
    assert_not_contains('<script>alert(1)</script>', $c->body, 'dashboard');
    assert_contains('&lt;script&gt;alert(1)&lt;/script&gt;', $c->body, 'dashboard');
    assert_not_contains('<b>Evil</b>', $c->body, 'dashboard');
});
