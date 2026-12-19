<?php
declare(strict_types=1);

// Client request (2026-12-15), integration: a walk-in bill can name one of the owner's pets.
// Appointment bills take the visit's pet. The pet shows wherever the bill does.
// Uses m4_world(), m4_bill() and m4_http_world() from m4_billing.php: run it with the "m4" filter, which loads both files.

test('walk-in pet: a walk-in bill can name one of the owner\'s pets, and it shows everywhere the bill does', function () {
    $w = m4_world();
    $ref = 'service:' . $w['consult']['service_id'];
    $id = m4_bill($w, [[$ref, 1]], ['pet_id' => $w['pet']['pet_id']]);
    assert_eq((int) $w['pet']['pet_id'], (int) q_value('SELECT pet_id FROM bills WHERE bill_id = ?', [$id]), 'stored');
    assert_same(null, q_value('SELECT appointment_id FROM bills WHERE bill_id = ?', [$id]), 'still a walk-in');
    assert_same('Bruno', find_bill($id)['pet_name'], 'bill page and receipt');
    $list = bill_list(date('Y-m-d'), date('Y-m-d'));
    assert_same('Bruno', $list[array_search($id, array_column($list, 'bill_id'))]['pet_name'], 'billing list');
    assert_same('Bruno', report_bills(date('Y-m-d'), date('Y-m-d'))[0]['pet_name'], 'reports');
    assert_same('Bruno', portal_bills((int) $w['owner']['user_id'])[0]['pet_name'], 'owner portal');
    $mail = q_value("SELECT subject FROM email_logs WHERE email_type = 'billing_statement' ORDER BY email_log_id DESC LIMIT 1");
    assert_contains('for Bruno', (string) $mail, 'statement email');
});

test('walk-in pet: optional; another owner\'s pet or an unknown pet is refused under the field', function () {
    $w = m4_world();
    $ref = 'service:' . $w['consult']['service_id'];
    $none = m4_bill($w, [[$ref, 1]]);
    assert_same(null, q_value('SELECT pet_id FROM bills WHERE bill_id = ?', [$none]), 'no pet named');
    assert_same('—', report_bills(date('Y-m-d'), date('Y-m-d'))[0]['pet_name'], 'reports show a dash');
    $stranger = make_pet(make_owner()['user_id'], ['pet_name' => 'Notmine']);
    $before = (int) q_value('SELECT COUNT(*) FROM bills');
    assert_throws(UserError::class, fn() => m4_bill($w, [[$ref, 1]], ['pet_id' => $stranger['pet_id']]), 'pet_id', 'another owner');
    assert_throws(UserError::class, fn() => m4_bill($w, [[$ref, 1]], ['pet_id' => 999999]), 'pet_id');
    assert_eq($before, (int) q_value('SELECT COUNT(*) FROM bills'), 'nothing saved');
});

test('walk-in pet: an appointment bill always takes the visit\'s pet, whatever the form says', function () {
    $w = m4_world();
    $other = make_pet($w['owner']['user_id'], ['pet_name' => 'Mimi', 'pet_type_id' => pet_type_id('Cat')]);
    $done = make_appointment($w['pet'], ['status_id' => status_id('completed'), 'appointment_date' => date('Y-m-d')]);
    $id = m4_bill($w, [['service:' . $w['consult']['service_id'], 1]], ['appointment_id' => $done['appointment_id'], 'pet_id' => $other['pet_id']]);
    assert_eq((int) $w['pet']['pet_id'], (int) q_value('SELECT pet_id FROM bills WHERE bill_id = ?', [$id]), 'the visit\'s pet');
});

test('walk-in pet: a pet named on a bill is kept, not deleted', function () {
    $w = m4_world();
    $cat = make_pet($w['owner']['user_id'], ['pet_name' => 'Billed', 'pet_type_id' => pet_type_id('Cat')]);
    m4_bill($w, [['service:' . $w['consult']['service_id'], 1]], ['pet_id' => $cat['pet_id']]);
    assert_throws(UserError::class, fn() => delete_pet((int) $cat['pet_id']), null, '1 bills');
});

test('walk-in pet: the upgrade fills in the pet of older appointment bills from their visit', function () {
    $w = m4_world();
    $done = make_appointment($w['pet'], ['status_id' => status_id('completed'), 'appointment_date' => date('Y-m-d')]);
    $id = m4_bill($w, [['service:' . $w['consult']['service_id'], 1]], ['appointment_id' => $done['appointment_id']]);
    q('UPDATE bills SET pet_id = NULL WHERE bill_id = ?', [$id]);   // as a bill made before the change
    $sql = file_get_contents(APP_ROOT . '/database/upgrade.sql');
    preg_match('/^UPDATE bills b JOIN appointments a .*;$/m', $sql, $m);
    q(rtrim($m[0], ';'));
    assert_eq((int) $w['pet']['pet_id'], (int) q_value('SELECT pet_id FROM bills WHERE bill_id = ?', [$id]), 'backfilled');
});

test('HTTP: a walk-in bill made through the form names the chosen pet on the bill and the receipt', function () {
    $w = m4_http_world();
    $c = (new TestClient())->login($w['staff']['email']);
    $c->get('billing/new?owner_id=' . $w['owner']['user_id']);
    assert_contains('name="pet_id"', $c->body, 'pet field on the form');
    assert_contains('>Bruno (Dog)</option>', $c->body, 'the owner\'s pets listed');
    $c->post('billing/new', ['owner_id' => $w['owner']['user_id'], 'pet_id' => $w['pet']['pet_id'], 'billing_date' => date('Y-m-d'),
        'item_ref' => ['service:' . $w['consult']['service_id']], 'item_qty' => ['1'], 'cash_received' => '450']);
    assert_eq(303, $c->status, 'created');
    preg_match('#billing/(\d+)#', $c->location(), $m);
    $c->get('billing/' . $m[1]);
    assert_contains('Bruno', $c->body, 'bill page');
    assert_contains('walk-in', $c->body);
    $tid = on_e2e_db(fn() => (int) q_value('SELECT MAX(transaction_id) FROM payment_transactions'));
    $c->get("billing/receipts/$tid");
    assert_contains('Bruno', $c->body, 'receipt');
});
