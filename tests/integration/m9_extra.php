<?php
declare(strict_types=1);

// requests waiting to be confirmed sit at the top of the Dashboard
// and Appointments; the clinic's earnings and totals are for the veterinarian only; staff keep medical records.

/** A clinic day on or after tomorrow. */
function r2_open_day(): string
{
    $day = date('Y-m-d', strtotime('+1 day'));
    while (!in_array((int) date('N', strtotime($day)), clinic_hours()['days'], true)) {
        $day = date('Y-m-d', strtotime("$day +1 day"));
    }
    return $day;
}

test('requests: pending visits from today on, soonest first; past, confirmed and cancelled are left out', function () {
    $o = make_owner();
    $pet = make_pet($o['user_id']);
    $staff = make_user(ROLE_STAFF);
    $later = make_appointment($pet, ['appointment_date' => date('Y-m-d', strtotime('+3 days')), 'status_id' => status_id('pending')]);
    $soon = make_appointment($pet, ['appointment_date' => date('Y-m-d'), 'appointment_time' => '16:00:00', 'status_id' => status_id('pending'), 'created_by' => $staff['user_id']]);
    make_appointment($pet, ['appointment_date' => date('Y-m-d', strtotime('-1 day')), 'status_id' => status_id('pending')]);
    make_appointment($pet, ['appointment_date' => date('Y-m-d', strtotime('+1 day')), 'status_id' => status_id('confirmed')]);
    make_appointment($pet, ['appointment_date' => date('Y-m-d', strtotime('+1 day')), 'appointment_time' => '11:00:00', 'status_id' => status_id('cancelled')]);
    $rows = appointment_requests();
    assert_eq([$soon['appointment_id'], $later['appointment_id']], array_map(fn($r) => (int) $r['appointment_id'], $rows), 'pending, in order');
    assert_eq(0, (int) $rows[0]['online'], 'booked by staff');
    assert_eq(1, (int) $rows[1]['online'], 'requested by the owner');
    assert_eq(count($rows), dashboard_metrics()['pending_appointments'], 'same count as the dashboard figure');
});

test('HTTP: a new owner request shows at the top of the Dashboard and Appointments for staff and the veterinarian', function () {
    reset_test_db('paws_e2e');
    $w = on_e2e_db(function () {
        $o = make_owner();
        $pet = make_pet($o['user_id'], ['pet_name' => 'Kulot']);
        $vet = make_user(ROLE_VET);
        $svc = make_service(['duration' => 30, 'service_name' => 'Checkup']);
        return ['o' => $o, 'pet' => $pet, 'vet' => $vet, 'staff' => make_user(ROLE_STAFF), 'svc' => $svc];
    });
    $staff = (new TestClient())->login($w['staff']['email']);
    $staff->get('dashboard');
    assert_not_contains('data-requests', $staff->body, 'no block while nothing is waiting');

    // The owner requests a visit in the portal (the same code the portal form runs).
    $id = on_e2e_db(fn() => save_appointment(['pet_id' => $w['pet']['pet_id'], 'appointment_date' => r2_open_day(), 'appointment_time' => '10:00', 'services' => [$w['svc']['service_id']]], $w['o']));

    foreach (['staff' => $staff, 'vet' => (new TestClient())->login($w['vet']['email'])] as $who => $c) {
        foreach (['dashboard', 'appointments'] as $page) {
            $c->get($page);
            assert_eq(200, $c->status, "$who: $page");
            assert_contains('1 appointment is waiting to be confirmed', $c->body, "$who: $page");
            $block = strpos($c->body, 'data-requests');
            $main = strpos($c->body, $page === 'dashboard' ? 'class="dash"' : 'data-schedule-stamp');
            assert_true($block !== false && $block < $main, "$who: $page: the block comes first");
            assert_contains('appointments/' . $id, substr($c->body, $block, 3000), "$who: $page: links to the request");
            assert_contains('Kulot', substr($c->body, $block, 3000), 'pet name');
            assert_contains('Requested online', substr($c->body, $block, 3000), 'online mark');
        }
    }

    // Once confirmed it leaves the block.
    on_e2e_db(fn() => change_appointment_status($id, 'confirmed', $w['vet'], (int) $w['vet']['user_id']));
    $staff->get('appointments');
    assert_not_contains('data-requests', $staff->body, 'gone once confirmed');
});

test('HTTP: staff see no earnings: dashboard revenue and amounts owed, live figures, billing totals; each bill still opens', function () {
    reset_test_db('paws_e2e');
    $w = on_e2e_db(function () {
        $o = make_owner();
        $staff = make_user(ROLE_STAFF);
        $bill = insert('bills', ['owner_id' => $o['user_id'], 'created_by' => $staff['user_id'], 'billing_date' => date('Y-m-d'),
            'subtotal' => '1234.00', 'discount_amount' => '0.00', 'total_amount' => '1234.00', 'payment_status' => 'unpaid']);
        return ['staff' => $staff, 'vet' => make_user(ROLE_VET), 'bill' => $bill];
    });
    $s = (new TestClient())->login($w['staff']['email']);
    $s->get('dashboard');
    assert_not_contains('Total revenue', $s->body);
    assert_not_contains('Pending payments', $s->body);
    assert_contains('Appointments this month', $s->body, 'appointment figures stay');
    $s->get('dashboard/metrics');
    $live = json_decode($s->body, true);
    assert_false(isset($live['total_revenue']) || isset($live['pending_payments']), 'live figures leave out money');
    assert_true(isset($live['pending_appointments']), 'appointment figures stay live');
    $s->get('billing');
    assert_eq(200, $s->status);
    foreach (['Still owed', 'Cash collected', 'Accounts receivable by age'] as $hidden) {
        assert_not_contains($hidden, $s->body, "staff billing: $hidden");
    }
    assert_contains('data-label="Total"', $s->body, 'the bill list keeps each bill');
    $s->get('billing/' . $w['bill']);
    assert_eq(200, $s->status, 'staff still open a bill');

    $v = (new TestClient())->login($w['vet']['email']);
    $v->get('dashboard');
    assert_contains('Total revenue', $v->body);
    assert_contains('Pending payments', $v->body);
    $v->get('dashboard/metrics');
    assert_true(isset(json_decode($v->body, true)['total_revenue']), 'vet live figures');
});

test('HTTP: staff still open medical records', function () {
    reset_test_db('paws_e2e');
    $staff = on_e2e_db(fn() => make_user(ROLE_STAFF));
    $c = (new TestClient())->login($staff['email']);
    $c->get('medical-records');
    assert_eq(200, $c->status);
    $c->get('dashboard');
    assert_contains('/medical-records', $c->body, 'menu link stays');
});

test('HTTP: billing summary for the veterinarian: Still owed leads, the period totals sit under the filters', function () {
    reset_test_db('paws_e2e');
    $w = on_e2e_db(function () {
        $o = make_owner();
        $vet = make_user(ROLE_VET);
        foreach ([['800.00', 'unpaid'], ['450.00', 'paid']] as [$total, $status]) {
            $id = insert('bills', ['owner_id' => $o['user_id'], 'created_by' => $vet['user_id'], 'billing_date' => date('Y-m-d'),
                'subtotal' => $total, 'discount_amount' => '0.00', 'total_amount' => $total, 'payment_status' => $status]);
            if ($status === 'paid') {
                insert('payment_transactions', ['bill_id' => $id, 'processed_by' => $vet['user_id'], 'payment_date' => date('Y-m-d'), 'amount_paid' => $total, 'receipt_number' => "OR-R2-$id"]);
            }
        }
        return ['vet' => $vet];
    });
    $c = (new TestClient())->login($w['vet']['email']);
    $c->get('billing');
    assert_eq(200, $c->status);
    assert_not_contains('metric-value', $c->body, 'no stat cards');
    assert_not_contains('in this period', $c->body, 'filler caption gone');
    $owed = strpos($c->body, 'class="owed-value"');
    $filters = strpos($c->body, 'id="billing-filters"');
    $totals = strpos($c->body, 'class="period-totals"');
    assert_true($owed !== false && $owed < $filters && $filters < $totals, 'owed first, totals after the filters');
    assert_contains(e(peso('800.00')), substr($c->body, $owed, 200), 'still owed amount');
    assert_contains('1 bill not fully paid', $c->body);
    $line = substr($c->body, $totals, 600);
    assert_contains(e(peso('1250.00')), $line, 'billed');
    assert_contains('on 2 invoices', $line);
    assert_contains(e(peso('450.00')), $line, 'cash collected');
});
