<?php
declare(strict_types=1);

// Module 4, integration: bills, stock deduction (earliest expiry first), payments, and the books balancing.

/** Staff, owner, a consultation service that uses 2 syringes, and two stocked items. */
function m4_world(): array
{
    $staff = make_user(ROLE_STAFF);
    $owner = make_owner(['first_name' => 'Lorna']);
    $pet = make_pet($owner['user_id'], ['pet_name' => 'Bruno']);
    $amox = make_medication(['medication_name' => 'Amoxicillin 250mg', 'unit_price' => '15.00', 'unit_of_measure' => 'tablet'], 50, date('Y-m-d', strtotime('+1 year')), 10);
    $syringe = make_medication(['medication_name' => 'Syringe 3ml', 'unit_price' => '10.00', 'unit_of_measure' => 'piece'], 20, null, 5);
    $consult = make_service(['service_name' => 'Wound care', 'price' => '450.00']);
    insert('service_items', ['service_id' => $consult['service_id'], 'medication_id' => $syringe['medication_id'], 'quantity' => 2]);
    return compact('staff', 'owner', 'pet', 'amox', 'syringe', 'consult');
}

function m4_bill(array $w, array $items, array $over = []): int
{
    $refs = $qtys = [];
    foreach ($items as [$ref, $qty]) {
        $refs[] = $ref;
        $qtys[] = (string) $qty;
    }
    return create_bill($over + ['owner_id' => $w['owner']['user_id'], 'billing_date' => date('Y-m-d'), 'item_ref' => $refs, 'item_qty' => $qtys], $w['staff']);
}

function usable(int $medId): int
{
    return (int) q_value('SELECT COALESCE(SUM(stock_quantity), 0) FROM inventory WHERE medication_id = ? AND (expiry_date IS NULL OR expiry_date >= CURDATE())', [$medId]);
}

function table_counts(): array
{
    $out = [];
    foreach (['bills', 'bill_items', 'payment_transactions', 'inventory_transactions'] as $t) {
        $out[$t] = (int) q_value("SELECT COUNT(*) FROM $t");
    }
    $out['stock'] = (int) q_value('SELECT SUM(stock_quantity) FROM inventory');
    return $out;
}

// ---- Creating a bill ----

test('bill: totals, discount, price snapshot, stock and statement email in one go', function () {
    clear_sink();
    $w = m4_world();
    $id = m4_bill($w, [['service:' . $w['consult']['service_id'], 1], ['medication:' . $w['amox']['medication_id'], 14]], ['discount_amount' => '50', 'due_date' => date('Y-m-d', strtotime('+7 days'))]);
    $b = find_bill($id);
    assert_same('660.00', $b['subtotal'], 'subtotal = 450 + 14 × 15');
    assert_same('50.00', $b['discount_amount']);
    assert_same('610.00', $b['total_amount']);
    assert_same('610.00', $b['balance']);
    assert_same('unpaid', $b['payment_status']);
    assert_eq(['Wound care' => '450.00', 'Amoxicillin 250mg' => '210.00'], array_column($b['items'], 'total_amount', 'name'), 'lines');
    assert_eq(36, usable((int) $w['amox']['medication_id']), 'amoxicillin 50 − 14');
    assert_eq(18, usable((int) $w['syringe']['medication_id']), 'syringes 20 − 2 used by the service');
    $tx = q_all("SELECT transaction_type, quantity_change, reason FROM inventory_transactions WHERE transaction_type = 'billing' ORDER BY transaction_id");
    assert_eq(2, count($tx), 'two stock movements');
    assert_contains(invoice_code($id), $tx[0]['reason']);
    $mail = sink_messages();
    assert_contains('Billing statement ' . invoice_code($id), $mail[0]['subject']);
    assert_contains('Amoxicillin 250mg × 14: ₱210.00', $mail[0]['body']);
    assert_contains('Discount: −₱50.00', $mail[0]['body']);
    // Later price changes do not touch the bill.
    q('UPDATE services SET price = 999 WHERE service_id = ?', [$w['consult']['service_id']]);
    assert_same('610.00', find_bill($id)['total_amount']);
});

test('stock: earliest expiry first, expired batches never used, no-expiry batches last', function () {
    $w = m4_world();
    $med = make_medication(['medication_name' => 'Vitamin B'], 0);
    $mid = (int) $med['medication_id'];
    q('DELETE FROM inventory WHERE medication_id = ?', [$mid]);
    $mk = fn($batch, $qty, $exp) => insert('inventory', ['medication_id' => $mid, 'batch_number' => $batch, 'stock_quantity' => $qty, 'reorder_level' => 1, 'expiry_date' => $exp]);
    $expired = $mk('OLD', 5, date('Y-m-d', strtotime('-3 days')));
    $soon = $mk('SOON', 3, date('Y-m-d', strtotime('+10 days')));
    $later = $mk('LATER', 10, date('Y-m-d', strtotime('+200 days')));
    $never = $mk('NOEXP', 4, null);
    m4_bill($w, [["medication:$mid", 5]]);
    $q = fn($id) => (int) q_value('SELECT stock_quantity FROM inventory WHERE inventory_id = ?', [$id]);
    assert_eq([5, 0, 8, 4], [$q($expired), $q($soon), $q($later), $q($never)], 'OLD untouched, SOON emptied, LATER −2, NOEXP untouched');
    m4_bill($w, [["medication:$mid", 10]]);
    assert_eq([5, 0, 0, 2], [$q($expired), $q($soon), $q($later), $q($never)], 'then LATER, then the no-expiry batch');
});

test('stock: a shortage refuses the whole bill and writes nothing', function () {
    $w = m4_world();
    $before = table_counts();
    $e = assert_throws(UserError::class, fn() => m4_bill($w, [['service:' . $w['consult']['service_id'], 1], ['medication:' . $w['amox']['medication_id'], 51]]), 'items');
    assert_contains('Not enough stock of Amoxicillin 250mg: this needs 51 tablets, and only 50', $e->fieldErrors['items']);
    assert_contains('Nothing has been saved', $e->fieldErrors['items']);
    assert_eq($before, table_counts(), 'no bill, no items, no stock change');
    $last = (int) q_value('SELECT COALESCE(MAX(bill_id), 0) FROM bills');
    $a = m4_bill($w, [['service:' . $w['consult']['service_id'], 1]]);
    try {
        m4_bill($w, [['medication:' . $w['amox']['medication_id'], 500]]);
    } catch (UserError) {
    }
    $b = m4_bill($w, [['service:' . $w['consult']['service_id'], 1]]);
    assert_eq($a + 1, $b, 'invoice numbers have no gap after a refused bill');
});

test('stock: supplies used by services count too (2 syringes × 11 visits > 20)', function () {
    $w = m4_world();
    $before = table_counts();
    assert_throws(UserError::class, fn() => m4_bill($w, [['service:' . $w['consult']['service_id'], 11]]), 'items', 'Syringe 3ml: this needs 22 pieces, and only 20');
    assert_eq($before, table_counts(), 'nothing written');
    m4_bill($w, [['service:' . $w['consult']['service_id'], 10]]);
    assert_eq(0, usable((int) $w['syringe']['medication_id']), 'exactly used up');
});

test('stock: expired units do not count as available', function () {
    $w = m4_world();
    q('UPDATE inventory SET expiry_date = ? WHERE medication_id = ?', [date('Y-m-d', strtotime('-1 day')), $w['amox']['medication_id']]);
    assert_throws(UserError::class, fn() => m4_bill($w, [['medication:' . $w['amox']['medication_id'], 1]]), 'items', 'only 0 usable');
});

test('bill: the same item on two rows is merged; empty and bad rows are handled', function () {
    $w = m4_world();
    $ref = 'medication:' . $w['amox']['medication_id'];
    $id = m4_bill($w, [[$ref, 2], ['', 1], [$ref, 3]]);
    $items = find_bill($id)['items'];
    assert_eq(1, count($items), 'one line');
    assert_eq(5, $items[0]['quantity'], 'quantities added');
    assert_throws(UserError::class, fn() => m4_bill($w, [['', 1]]), 'items', 'at least one');
    assert_throws(UserError::class, fn() => m4_bill($w, [[$ref, 0]]), 'items', 'whole number');
    assert_throws(UserError::class, fn() => m4_bill($w, [['service:99999', 1]]), 'items', 'no longer offered');
    assert_throws(UserError::class, fn() => m4_bill($w, [["bogus:1'; DROP TABLE bills;--", 1]]), 'items');
});

test('bill: discount limits, a ₱0 bill counts as paid, due date after invoice date', function () {
    $w = m4_world();
    $ref = 'service:' . $w['consult']['service_id'];
    assert_throws(UserError::class, fn() => m4_bill($w, [[$ref, 1]], ['discount_amount' => '450.01']), 'discount_amount', 'more than the subtotal of ₱450.00');
    assert_throws(UserError::class, fn() => m4_bill($w, [[$ref, 1]], ['due_date' => date('Y-m-d', strtotime('-1 day'))]), 'due_date');
    $free = m4_bill($w, [[$ref, 1]], ['discount_amount' => '450']);
    assert_same('paid', find_bill($free)['payment_status']);
    assert_same('0.00', find_bill($free)['balance']);
});

test('bill: cash received at billing makes a receipt; more than the total is refused', function () {
    clear_sink();
    $w = m4_world();
    $ref = 'service:' . $w['consult']['service_id'];
    assert_throws(UserError::class, fn() => m4_bill($w, [[$ref, 1]], ['cash_received' => '500']), 'cash_received', 'Give the change back');
    $part = m4_bill($w, [[$ref, 1]], ['cash_received' => '200']);
    $b = find_bill($part);
    assert_same('partially_paid', $b['payment_status']);
    assert_same('250.00', $b['balance']);
    assert_true((bool) preg_match('/^OR-\d{4}-\d{6}$/', $b['payments'][0]['receipt_number']), 'receipt number format: ' . $b['payments'][0]['receipt_number']);
    $full = m4_bill($w, [[$ref, 1]], ['cash_received' => '450']);
    assert_same('paid', find_bill($full)['payment_status']);
    $subjects = array_column(sink_messages(), 'subject');
    assert_eq(4, count($subjects), 'statement and receipt for each paid bill');
    assert_contains('Receipt OR-', $subjects[1]);
});

test('bill: an appointment can be billed once, only when completed, only for its owner', function () {
    $w = m4_world();
    $done = make_appointment($w['pet'], ['status_id' => status_id('completed'), 'appointment_date' => date('Y-m-d')]);
    $open = make_appointment($w['pet'], ['status_id' => status_id('confirmed')]);
    $ref = 'service:' . $w['consult']['service_id'];
    assert_throws(UserError::class, fn() => m4_bill($w, [[$ref, 1]], ['appointment_id' => $open['appointment_id']]), 'appointment_id', 'Mark the visit completed first');
    $other = make_owner();
    assert_throws(UserError::class, fn() => m4_bill($w, [[$ref, 1]], ['appointment_id' => $done['appointment_id'], 'owner_id' => $other['user_id']]), 'appointment_id', 'another owner');
    $id = m4_bill($w, [[$ref, 1]], ['appointment_id' => $done['appointment_id']]);
    assert_eq($id, bill_for_appointment((int) $done['appointment_id']), 'linked');
    assert_same('Bruno', find_bill($id)['pet_name']);
    assert_throws(UserError::class, fn() => m4_bill($w, [[$ref, 1]], ['appointment_id' => $done['appointment_id']]), 'appointment_id', 'already has a bill');
});

test('auto bill: completing a visit bills its booked services once, with their supplies taken from stock', function () {
    $w = m4_world();
    $a = make_appointment($w['pet'], ['status_id' => status_id('completed'), 'appointment_date' => date('Y-m-d')]);
    insert('appointment_services', ['appointment_id' => $a['appointment_id'], 'service_id' => $w['consult']['service_id']]);
    [$id, $why] = auto_bill_appointment((int) $a['appointment_id'], $w['staff']);
    assert_same(null, $why);
    $bill = find_bill($id);
    assert_eq($id, bill_for_appointment((int) $a['appointment_id']), 'linked to the visit');
    assert_same('Bruno', $bill['pet_name']);
    assert_same('450.00', $bill['total_amount']);
    assert_same('0.00', $bill['discount_amount']);
    assert_same('unpaid', $bill['payment_status']);
    assert_eq(18, usable((int) $w['syringe']['medication_id']), 'the service\'s 2 syringes were used');
    assert_eq([$id, null], auto_bill_appointment((int) $a['appointment_id'], $w['staff']), 'a second call finds the same bill');
    assert_eq(1, (int) q_value('SELECT COUNT(*) FROM bills WHERE appointment_id = ?', [$a['appointment_id']]), 'still one bill');
});

test('auto bill: a visit with no services, or not enough stock, is left unbilled with the reason', function () {
    $w = m4_world();
    $bare = make_appointment($w['pet'], ['status_id' => status_id('completed'), 'appointment_date' => date('Y-m-d')]);
    [$id, $why] = auto_bill_appointment((int) $bare['appointment_id'], $w['staff']);
    assert_same(null, $id);
    assert_contains('no services booked', $why);
    q('UPDATE inventory SET stock_quantity = 1 WHERE medication_id = ?', [$w['syringe']['medication_id']]);
    $short = make_appointment($w['pet'], ['status_id' => status_id('completed'), 'appointment_date' => date('Y-m-d'), 'appointment_time' => '10:00:00']);
    insert('appointment_services', ['appointment_id' => $short['appointment_id'], 'service_id' => $w['consult']['service_id']]);
    [$id, $why] = auto_bill_appointment((int) $short['appointment_id'], $w['staff']);
    assert_same(null, $id);
    assert_contains('Nothing has been saved', $why);
    assert_same(null, bill_for_appointment((int) $short['appointment_id']));
});

test('HTTP: Mark completed creates the bill and opens it', function () {
    $w = m4_http_world();
    $a = on_e2e_db(function () use ($w) {
        $a = make_appointment($w['pet'], ['appointment_date' => date('Y-m-d'), 'appointment_time' => '08:00:00', 'veterinarian_id' => null]);
        insert('appointment_services', ['appointment_id' => $a['appointment_id'], 'service_id' => $w['consult']['service_id']]);
        return $a;
    });
    $c = (new TestClient())->login($w['staff']['email']);
    $c->get('appointments/' . $a['appointment_id']);
    $c->post('appointments/' . $a['appointment_id'] . '/status', ['to' => 'completed']);
    assert_eq(303, $c->status, 'redirected');
    $billId = on_e2e_db(fn() => bill_for_appointment((int) $a['appointment_id']));
    assert_true($billId !== null, 'bill created');
    assert_contains('/billing/' . $billId, $c->location());
    $c->get('billing/' . $billId);
    assert_contains('Marked as completed. Bill ' . invoice_code($billId) . ' was created for this visit.', $c->body);
    assert_contains('₱450.00', $c->body);
});

// ---- Editing an unpaid bill ----

function m4_edit(int $billId, array $w, array $items, array $over = []): void
{
    $refs = $qtys = [];
    foreach ($items as [$ref, $qty]) {
        $refs[] = $ref;
        $qtys[] = (string) $qty;
    }
    update_bill($billId, $over + ['item_ref' => $refs, 'item_qty' => $qtys], $w['staff']);
}

test('edit bill: medicine added to an auto-created visit bill is taken from stock; the owner gets the new statement', function () {
    $w = m4_world();
    $a = make_appointment($w['pet'], ['status_id' => status_id('completed'), 'appointment_date' => date('Y-m-d')]);
    insert('appointment_services', ['appointment_id' => $a['appointment_id'], 'service_id' => $w['consult']['service_id']]);
    [$id] = auto_bill_appointment((int) $a['appointment_id'], $w['staff']);
    clear_sink();
    $consult = 'service:' . $w['consult']['service_id'];
    $amox = 'medication:' . $w['amox']['medication_id'];
    m4_edit($id, $w, [[$consult, 1], [$amox, 4]], ['discount_amount' => '10']);
    $b = find_bill($id);
    assert_same('510.00', $b['subtotal'], '450 + 4 × 15');
    assert_same('500.00', $b['total_amount']);
    assert_same('unpaid', $b['payment_status']);
    assert_eq($a['appointment_id'], $b['appointment_id'], 'still the visit\'s bill');
    assert_eq(46, usable((int) $w['amox']['medication_id']), '4 tablets taken');
    assert_eq(18, usable((int) $w['syringe']['medication_id']), 'the service\'s syringes were not taken twice');
    assert_contains('Billed on ' . invoice_code($id) . ' (bill edited)', (string) q_value("SELECT reason FROM inventory_transactions ORDER BY transaction_id DESC LIMIT 1"));
    $mail = sink_messages();
    assert_eq(1, count($mail), 'one updated statement');
    assert_contains('Amoxicillin 250mg × 4: ₱60.00', $mail[0]['body']);
});

test('edit bill: removing items puts the stock back into the batches it came from; the report nets it out', function () {
    $w = m4_world();
    $mid = (int) $w['amox']['medication_id'];
    q('DELETE FROM inventory WHERE medication_id = ?', [$mid]);
    $mk = fn($batch, $qty, $exp) => insert('inventory', ['medication_id' => $mid, 'batch_number' => $batch, 'stock_quantity' => $qty, 'reorder_level' => 1, 'expiry_date' => $exp]);
    $soon = $mk('SOON', 3, date('Y-m-d', strtotime('+10 days')));
    $later = $mk('LATER', 10, date('Y-m-d', strtotime('+200 days')));
    $q = fn($id) => (int) q_value('SELECT stock_quantity FROM inventory WHERE inventory_id = ?', [$id]);
    $consult = 'service:' . $w['consult']['service_id'];
    $id = m4_bill($w, [[$consult, 2], ["medication:$mid", 5]]);
    assert_eq([0, 8], [$q($soon), $q($later)], 'billed: SOON emptied, LATER −2');
    assert_eq(16, usable((int) $w['syringe']['medication_id']));
    m4_edit($id, $w, [[$consult, 1], ["medication:$mid", 1]]);
    assert_eq([2, 10], [$q($soon), $q($later)], '4 back: LATER (taken last) refilled first with its 2, then 2 into SOON');
    assert_eq(18, usable((int) $w['syringe']['medication_id']), 'one visit\'s 2 syringes back');
    m4_edit($id, $w, [[$consult, 1]]);
    assert_eq([3, 10], [$q($soon), $q($later)], 'all amoxicillin back');
    $net = (int) q_value("SELECT -SUM(t.quantity_change) FROM inventory_transactions t JOIN inventory i ON i.inventory_id = t.inventory_id WHERE i.medication_id = ? AND t.transaction_type = 'billing'", [$mid]);
    assert_eq(0, $net, 'used-for-bills nets to zero');
    assert_same('450.00', find_bill($id)['total_amount']);
    assert_eq(1, count(find_bill($id)['items']));
});

test('edit bill: not enough stock refuses the whole edit and changes nothing', function () {
    $w = m4_world();
    $consult = 'service:' . $w['consult']['service_id'];
    $id = m4_bill($w, [[$consult, 1], ['medication:' . $w['amox']['medication_id'], 2]]);
    $before = table_counts();
    $bill = find_bill($id);
    clear_sink();
    $e = assert_throws(UserError::class, fn() => m4_edit($id, $w, [[$consult, 1], ['medication:' . $w['amox']['medication_id'], 53]]), 'items');
    assert_contains('Not enough stock of Amoxicillin 250mg: this needs 51 tablets, and only 48', $e->fieldErrors['items']);
    assert_contains('Nothing has been saved', $e->fieldErrors['items']);
    assert_eq($before, table_counts(), 'no stock moved, items unchanged');
    assert_eq($bill['items'], find_bill($id)['items']);
    assert_eq([], sink_messages(), 'no email');
    // Expired stock does not count for an edit either.
    q('UPDATE inventory SET expiry_date = ? WHERE medication_id = ?', [date('Y-m-d', strtotime('-1 day')), $w['amox']['medication_id']]);
    assert_throws(UserError::class, fn() => m4_edit($id, $w, [[$consult, 1], ['medication:' . $w['amox']['medication_id'], 3]]), 'items', 'only 0 usable');
});

test('edit bill: a partly paid bill stays editable, but its total cannot go below what was paid', function () {
    $w = m4_world();
    $consult = 'service:' . $w['consult']['service_id'];
    $amox = 'medication:' . $w['amox']['medication_id'];
    $id = m4_bill($w, [[$consult, 1], [$amox, 10]]);   // 450 + 150 = 600
    record_payment($id, ['amount_paid' => '500', 'payment_date' => date('Y-m-d')], $w['staff']);
    assert_true(bill_items_editable(find_bill($id)), 'partly paid: still editable');
    // Medicine added after a part payment: still part paid, the balance grows.
    m4_edit($id, $w, [[$consult, 1], [$amox, 12]]);
    $b = find_bill($id);
    assert_same('630.00', $b['total_amount']);
    assert_same('partially_paid', $b['payment_status']);
    assert_same('130.00', $b['balance']);
    // Removing too much would leave the total under the ₱500 paid: refused, nothing changes.
    $before = table_counts();
    clear_sink();
    assert_throws(UserError::class, fn() => m4_edit($id, $w, [[$consult, 1]]), 'items', '₱500.00 has already been paid on this bill, so its total cannot go below ₱500.00. With these changes it would be ₱450.00');
    assert_throws(UserError::class, fn() => m4_edit($id, $w, [[$consult, 1], [$amox, 12]], ['discount_amount' => '131']), 'items', 'cannot go below ₱500.00');
    assert_eq($before, table_counts(), 'no stock moved');
    assert_same('630.00', find_bill($id)['total_amount']);
    assert_eq([], sink_messages());
    // Exactly the amount paid is allowed, and settles the bill, which then locks.
    m4_edit($id, $w, [[$consult, 1], [$amox, 12]], ['discount_amount' => '130']);
    $b = find_bill($id);
    assert_same('500.00', $b['total_amount']);
    assert_same('paid', $b['payment_status']);
    assert_same('0.00', $b['balance']);
    assert_false(bill_items_editable($b), 'fully paid: locked');
    assert_eq(38, usable((int) $w['amox']['medication_id']), '50 − 12 tablets; refused edits returned nothing');
});

test('edit bill: full payment locks the items; items on the bill keep the price charged', function () {
    $w = m4_world();
    $consult = 'service:' . $w['consult']['service_id'];
    $id = m4_bill($w, [[$consult, 1]]);
    q('UPDATE services SET price = 999 WHERE service_id = ?', [$w['consult']['service_id']]);
    m4_edit($id, $w, [[$consult, 2]]);
    assert_same('900.00', find_bill($id)['total_amount'], '2 × the ₱450 charged, not the new ₱999');
    q("UPDATE services SET status = 'inactive' WHERE service_id = ?", [$w['consult']['service_id']]);
    m4_edit($id, $w, [[$consult, 1]]);
    assert_same('450.00', find_bill($id)['total_amount'], 'a retired item already on the bill can stay');
    record_payment($id, ['amount_paid' => '450', 'payment_date' => date('Y-m-d')], $w['staff']);
    assert_false(bill_items_editable(find_bill($id)), 'paid');
    $before = table_counts();
    assert_throws(UserError::class, fn() => m4_edit($id, $w, [[$consult, 1], ['medication:' . $w['amox']['medication_id'], 1]]), null, 'fully paid, so its items can no longer be changed');
    assert_eq($before, table_counts());
});

test('edit bill: changing only the due date or notes moves no stock and sends no email', function () {
    $w = m4_world();
    $consult = 'service:' . $w['consult']['service_id'];
    $id = m4_bill($w, [[$consult, 1]]);
    $before = table_counts();
    clear_sink();
    m4_edit($id, $w, [[$consult, 1]], ['due_date' => date('Y-m-d', strtotime('+5 days')), 'notes' => 'Pays on Friday']);
    $b = find_bill($id);
    assert_same('Pays on Friday', $b['notes']);
    assert_same(date('Y-m-d', strtotime('+5 days')), $b['due_date']);
    assert_eq($before, table_counts());
    assert_eq([], sink_messages());
});

test('HTTP: an unpaid bill opens the item editor and saves; a paid bill only offers due date and notes', function () {
    $w = m4_http_world();
    $consult = 'service:' . $w['consult']['service_id'];
    $amox = 'medication:' . $w['amox']['medication_id'];
    $id = on_e2e_db(fn() => m4_bill($w, [[$consult, 1]]));
    $c = (new TestClient())->login($w['staff']['email']);
    $c->get("billing/$id");
    assert_contains('Edit bill', $c->body);
    $c->get("billing/$id/edit");
    assert_eq(200, $c->status);
    assert_contains('name="item_ref[]"', $c->body);
    assert_contains('Wound care · ₱450.00 · on this bill', $c->body);
    $c->post("billing/$id/edit", ['item_ref' => [$consult, $amox], 'item_qty' => ['1', '3'], 'discount_amount' => '', 'due_date' => '', 'notes' => '']);
    assert_eq(303, $c->status, 'saved');
    $c->get("billing/$id");
    assert_contains('saved and stock updated.', $c->body);
    assert_contains('₱495.00', $c->body);
    assert_eq(47, on_e2e_db(fn() => usable((int) $w['amox']['medication_id'])));
    on_e2e_db(fn() => record_payment($id, ['amount_paid' => '495', 'payment_date' => date('Y-m-d')], $w['staff']));
    $c->get("billing/$id");
    assert_not_contains('>Edit bill<', $c->body);
    assert_contains('The items are locked because the bill is fully paid.', $c->body);
    $c->get("billing/$id/edit");
    assert_not_contains('name="item_ref[]"', $c->body);
    $c->post("billing/$id/edit", ['item_ref' => [$consult], 'item_qty' => ['5'], 'due_date' => '', 'notes' => 'Thanks']);
    assert_eq(303, $c->status);
    assert_same('495.00', on_e2e_db(fn() => find_bill($id)['total_amount']), 'items ignored on a paid bill');
    assert_eq(47, on_e2e_db(fn() => usable((int) $w['amox']['medication_id'])));
});

// ---- Payments ----

test('payments: partial then the rest; overpaying, paying a paid bill and back-dating are refused', function () {
    $w = m4_world();
    $id = m4_bill($w, [['service:' . $w['consult']['service_id'], 1]]);
    $pay = fn($amt, $date = null) => record_payment($id, ['amount_paid' => $amt, 'payment_date' => $date ?? date('Y-m-d')], $w['staff']);
    $pay('100.50');
    assert_same('partially_paid', find_bill($id)['payment_status']);
    assert_same('349.50', find_bill($id)['balance']);
    assert_throws(UserError::class, fn() => $pay('349.51'), 'amount_paid', 'The balance is only ₱349.50');
    assert_throws(UserError::class, fn() => $pay('0'), 'amount_paid');
    assert_throws(UserError::class, fn() => $pay('10', date('Y-m-d', strtotime('-1 day'))), 'payment_date', 'before the invoice date');
    $pay('349.50');
    $b = find_bill($id);
    assert_same('paid', $b['payment_status']);
    assert_same('0.00', $b['balance']);
    assert_eq(2, count($b['payments']), 'two receipts');
    assert_throws(UserError::class, fn() => $pay('1'), null, 'already fully paid');
});

test('payments: the receipt email names the receipt, the amount and the balance', function () {
    clear_sink();
    $w = m4_world();
    $id = m4_bill($w, [['service:' . $w['consult']['service_id'], 1]]);
    $pid = record_payment($id, ['amount_paid' => '200', 'payment_date' => date('Y-m-d')], $w['staff']);
    $mail = sink_messages();
    $r = end($mail);
    $no = q_value('SELECT receipt_number FROM payment_transactions WHERE transaction_id = ?', [$pid]);
    assert_contains("Receipt $no for ₱200.00", $r['subject']);
    assert_contains('Balance: ₱250.00', $r['body']);
    assert_same('payment_receipt', q_value("SELECT email_type FROM email_logs WHERE reference_id = ? AND email_type = 'payment_receipt'", [$pid]));
});

// ---- The books balance ----

test('reconciliation: stock, bills, payments and receivables all agree after a busy day', function () {
    $w = m4_world();
    $cs = 'service:' . $w['consult']['service_id'];
    $am = 'medication:' . $w['amox']['medication_id'];
    $sy = 'medication:' . $w['syringe']['medication_id'];
    $owners = [$w['owner'], make_owner(), make_owner()];
    $plan = [
        [[$cs, 1], [$am, 7]], [[$sy, 3]], [[$cs, 2], [$am, 1], [$sy, 1]], [[$am, 20]], [[$cs, 1]], [[$am, 3], [$sy, 2]],
    ];
    $billIds = [];
    foreach ($plan as $i => $items) {
        $billIds[] = m4_bill(['owner' => $owners[$i % 3]] + $w, $items, ['discount_amount' => $i % 2 ? '5.25' : '', 'cash_received' => $i === 4 ? '450' : '']);
    }
    record_payment($billIds[0], ['amount_paid' => '100', 'payment_date' => date('Y-m-d')], $w['staff']);
    record_payment($billIds[2], ['amount_paid' => find_bill($billIds[2])['balance'], 'payment_date' => date('Y-m-d')], $w['staff']);
    try {
        m4_bill($w, [[$am, 1000]]);   // refused, must leave no trace
    } catch (UserError) {
    }

    // 1. Each bill: lines add up, total = subtotal − discount, status matches payments.
    foreach ($billIds as $id) {
        $b = find_bill($id);
        $lines = array_sum(array_map(fn($i) => to_cents($i['total_amount']), $b['items']));
        assert_eq($lines, to_cents($b['subtotal']), "subtotal of $id");
        assert_eq(to_cents($b['subtotal']) - to_cents($b['discount_amount']), to_cents($b['total_amount']), "total of $id");
        foreach ($b['items'] as $it) {
            assert_eq(to_cents($it['unit_price']) * (int) $it['quantity'], to_cents($it['total_amount']), "line of $id");
        }
        $expect = to_cents($b['balance']) === 0 ? 'paid' : (to_cents($b['paid']) > 0 ? 'partially_paid' : 'unpaid');
        assert_same($expect, $b['payment_status'], "status of $id");
    }
    // 2. Stock: units deducted for billing = units the bills needed; batches = opening + all movements.
    $needed = [];
    foreach (q_all('SELECT item_type, service_id, medication_id, quantity FROM bill_items') as $it) {
        if ($it['item_type'] === 'medication') {
            $needed[$it['medication_id']] = ($needed[$it['medication_id']] ?? 0) + (int) $it['quantity'];
        } else {
            foreach (q_all('SELECT medication_id, quantity FROM service_items WHERE service_id = ?', [$it['service_id']]) as $si) {
                $needed[$si['medication_id']] = ($needed[$si['medication_id']] ?? 0) + (int) $si['quantity'] * (int) $it['quantity'];
            }
        }
    }
    foreach ([$w['amox'], $w['syringe']] as $m) {
        $mid = (int) $m['medication_id'];
        $billed = -(int) q_value("SELECT COALESCE(SUM(t.quantity_change), 0) FROM inventory_transactions t JOIN inventory i ON i.inventory_id = t.inventory_id WHERE i.medication_id = ? AND t.transaction_type = 'billing'", [$mid]);
        assert_eq($needed[$mid] ?? 0, $billed, "units billed for {$m['medication_name']}");
        $opening = $mid === (int) $w['amox']['medication_id'] ? 50 : 20;
        assert_eq($opening - $billed, usable($mid), "stock left of {$m['medication_name']}");
    }
    $bad = (int) q_value('SELECT COUNT(*) FROM inventory_transactions WHERE new_quantity <> previous_quantity + quantity_change OR new_quantity < 0');
    assert_eq(0, $bad, 'every stock movement adds up');
    // 3. Money: what is owed = billed − received; the dashboard and billing page agree.
    $billed = to_cents((string) q_value('SELECT SUM(total_amount) FROM bills'));
    $received = to_cents((string) q_value('SELECT SUM(amount_paid) FROM payment_transactions'));
    assert_eq($billed - $received, to_cents(outstanding_total()), 'receivables');
    assert_eq($received, to_cents(billing_summary(date('Y-m-01'), date('Y-m-d'))['collected']), 'collected this month');
    assert_eq($received, to_cents((string) dashboard_metrics()['total_revenue']), 'dashboard revenue');
    assert_eq(to_cents(outstanding_total()), array_sum(array_map(fn($a) => to_cents($a['amount']), receivables_aging())), 'aging buckets add up to what is owed');
    assert_eq(count($plan), q_value('SELECT COUNT(*) FROM bills'), 'the refused bill left no row');
});

test('aging: bills are grouped by days past their due date', function () {
    $w = m4_world();
    $ref = 'service:' . $w['consult']['service_id'];
    $a = m4_bill($w, [[$ref, 1]], ['due_date' => date('Y-m-d', strtotime('+5 days'))]);
    $b = m4_bill($w, [[$ref, 1]]);
    q('UPDATE bills SET billing_date = ?, due_date = ? WHERE bill_id = ?', [date('Y-m-d', strtotime('-50 days')), date('Y-m-d', strtotime('-45 days')), $b]);
    $aging = array_column(receivables_aging(), 'amount', 'label');
    assert_same('450.00', $aging['Not yet due']);
    assert_same('450.00', $aging['31–60 days']);
    assert_eq(1, count(bill_list('2000-01-01', date('Y-m-d'), 'overdue')), 'one overdue');
    assert_true(find_bill($b)['overdue'], 'flagged overdue');
    assert_false(find_bill($a)['overdue'], 'not overdue');
});

// ---- Through Apache ----

function m4_http_world(): array
{
    reset_test_db('paws_e2e');
    return on_e2e_db(fn() => m4_world());
}

test('HTTP: owners cannot open billing; another owner cannot open a receipt', function () {
    $w = m4_http_world();
    $pid = on_e2e_db(function () use ($w) {
        $id = m4_bill($w, [['service:' . $w['consult']['service_id'], 1]], ['cash_received' => '100']);
        return (int) q_value('SELECT transaction_id FROM payment_transactions WHERE bill_id = ?', [$id]);
    });
    $stranger = on_e2e_db(fn() => make_owner(['password' => password_hash(TEST_PASSWORD, PASSWORD_DEFAULT)]));
    $c = (new TestClient())->login($stranger['email']);
    foreach (['billing', 'billing/new'] as $p) {
        $c->get($p);
        assert_eq(403, $c->status, $p);
    }
    $c->get("billing/receipts/$pid");
    assert_eq(404, $c->status, 'someone else\'s receipt');
    on_e2e_db(fn() => q('UPDATE users SET password = ? WHERE user_id = ?', [password_hash(TEST_PASSWORD, PASSWORD_DEFAULT), $w['owner']['user_id']]));
    $o = (new TestClient())->login($w['owner']['email']);
    $o->get("billing/receipts/$pid");
    assert_eq(200, $o->status, 'own receipt');
    assert_contains('₱100.00 in cash', $o->body);
});

test('HTTP: creating a bill through the form, then paying it, shows the right numbers', function () {
    $w = m4_http_world();
    $c = (new TestClient())->login($w['staff']['email']);
    $c->get('billing/new');
    $c->post('billing/new', ['owner_id' => $w['owner']['user_id'], 'billing_date' => date('Y-m-d'), 'item_ref' => ['service:' . $w['consult']['service_id'], 'medication:' . $w['amox']['medication_id']], 'item_qty' => ['1', '2'], 'discount_amount' => '30']);
    assert_eq(303, $c->status, 'created');
    $path = substr(parse_url($c->location(), PHP_URL_PATH), strlen('/paws-e2e/'));
    $c->get($path);
    assert_contains('created and stock updated. An email was sent to the owner.', $c->body);
    assert_contains('₱450.00', $c->body);
    $c->post($path . '/payments', ['amount_paid' => '450', 'payment_date' => date('Y-m-d')]);
    assert_eq(303, $c->status, 'payment saved');
    $c->get($path);
    assert_contains('Payment recorded. Receipt OR-', $c->body);
    assert_contains('Balance</dt><dd>₱0.00', $c->body);
});

test('HTTP: two cashiers paying the same balance at once cannot overpay', function () {
    $w = m4_http_world();
    $id = on_e2e_db(fn() => m4_bill($w, [['service:' . $w['consult']['service_id'], 1]]));
    $staff2 = on_e2e_db(fn() => make_user(ROLE_STAFF));
    $clients = [(new TestClient())->login($w['staff']['email']), (new TestClient())->login($staff2['email'])];
    $mh = curl_multi_init();
    $handles = [];
    foreach ($clients as $c) {
        $c->get("billing/$id");
        $h = curl_init($c->base . "/billing/$id/payments");
        curl_setopt_array($h, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Cookie: ' . $c->cookieHeader()],
            CURLOPT_POSTFIELDS => http_build_query(['_csrf' => $c->csrf(), 'amount_paid' => '450', 'payment_date' => date('Y-m-d')])]);
        curl_multi_add_handle($mh, $h);
        $handles[] = $h;
    }
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh, 0.2);
    } while ($running);
    $codes = array_map(fn($h) => curl_getinfo($h, CURLINFO_RESPONSE_CODE), $handles);
    sort($codes);
    assert_eq([303, 422], $codes, 'one payment saved, one refused');
    assert_same('450.00', on_e2e_db(fn() => (string) q_value('SELECT SUM(amount_paid) FROM payment_transactions WHERE bill_id = ?', [$id])));
});

test('bill PDFs: the invoice and the receipt carry the same content as the print view, on portrait A4, black and white', function () {
    $w = m4_world();
    $id = m4_bill($w, [['service:' . $w['consult']['service_id'], 1], ['medication:' . $w['amox']['medication_id'], 3]], ['pet_id' => $w['pet']['pet_id'], 'discount_amount' => '45', 'notes' => 'Recheck in (two) weeks', 'due_date' => date('Y-m-d', strtotime('+7 days'))]);
    $pid = record_payment($id, ['amount_paid' => '200', 'payment_date' => date('Y-m-d'), 'payment_notes' => 'Partial'], $w['staff']);
    $bill = find_bill($id);

    $pdf = bill_invoice_pdf($bill);
    assert_eq(1, assert_pdf_well_formed($pdf));
    assert_contains('/MediaBox [0 0 595.28 841.89]', $pdf, 'portrait A4');
    $t = pdf_page_text($pdf);
    foreach (['Invoice ' . invoice_code($id), 'Lorna', 'Bruno', 'Wound care', 'Amoxicillin 250mg', '3 tablets', 'PHP 15.00', 'PHP 45.00',
              'Subtotal', 'PHP 495.00', 'Discount', '-PHP 45.00', 'Total', 'PHP 450.00', 'Paid', 'PHP 200.00', 'Balance', 'PHP 250.00',
              'Recheck in (two) weeks', 'Due: ' . fmt_date(date('Y-m-d', strtotime('+7 days'))), 'Page 1 of 1'] as $s) {
        assert_contains($s, $t);
    }
    assert_contains('Prepared by ' . $w['staff']['first_name'], $t);
    preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $streams);
    preg_match_all('/([0-9.]+) ([0-9.]+) ([0-9.]+) (?:rg|RG)\b/', implode("\n", array_map('gzuncompress', $streams[1])), $colours, PREG_SET_ORDER);
    assert_true(count($colours) > 0, 'colours were found to check');
    foreach ($colours as $c) {
        assert_true($c[1] === $c[2] && $c[2] === $c[3], "black, white or grey only: {$c[0]}");
    }

    $p = q_row('SELECT pt.*, u.first_name AS staff_first_name, u.last_name AS staff_last_name FROM payment_transactions pt JOIN users u ON u.user_id = pt.processed_by WHERE pt.transaction_id = ?', [$pid]);
    $r = bill_receipt_pdf($p, $bill);
    assert_eq(1, assert_pdf_well_formed($r));
    $rt = pdf_page_text($r);
    foreach (['Official receipt', 'No. ' . $p['receipt_number'], 'Received from', 'Lorna', 'PHP 200.00 in cash', 'Invoice ' . invoice_code($id), 'PHP 450.00', 'PHP 250.00', 'Partial', 'Received by'] as $s) {
        assert_contains($s, $rt);
    }
});

test('bill PDFs: a bill with many items runs over pages with the table heading repeated', function () {
    $w = m4_world();
    $refs = [];
    for ($i = 0; $i < 70; $i++) {
        $refs[] = ['service:' . make_service(['service_name' => "Line item $i", 'price' => '10.00'])['service_id'], 1];
    }
    $pdf = bill_invoice_pdf(find_bill(m4_bill($w, $refs)));
    $pages = assert_pdf_well_formed($pdf);
    assert_true($pages >= 2, "70 lines need more than one page ($pages)");
    $t = pdf_page_text($pdf);
    assert_contains('Line item 69', $t);
    assert_contains('Items (continued)', $t);
    assert_contains("Page $pages of $pages", $t);
    assert_contains('PHP 700.00', $t);
});

test('HTTP: Download PDF gives the invoice and the receipt as files; owners get only their own', function () {
    $w = m4_http_world();
    [$id, $pid] = on_e2e_db(function () use ($w) {
        $id = m4_bill($w, [['service:' . $w['consult']['service_id'], 1]], ['cash_received' => '100']);
        return [$id, (int) q_value('SELECT transaction_id FROM payment_transactions WHERE bill_id = ?', [$id])];
    });
    $c = (new TestClient())->login($w['staff']['email']);
    $c->get("billing/$id");
    assert_contains('href="/paws-e2e/billing/' . $id . '/pdf"', $c->body, 'the bill page links to the PDF');
    assert_contains('Print invoice', $c->body, 'printing is kept');
    $c->get("billing/$id/pdf");
    assert_eq(200, $c->status);
    assert_same('application/pdf', $c->headers['content-type']);
    assert_same('attachment; filename="invoice-' . invoice_code($id) . '.pdf"', $c->headers['content-disposition']);
    assert_contains('Invoice ' . invoice_code($id), pdf_page_text($c->body));
    $c->get("billing/receipts/$pid");
    assert_contains('href="/paws-e2e/billing/receipts/' . $pid . '/pdf"', $c->body);
    $c->get("billing/receipts/$pid/pdf");
    assert_eq(200, $c->status);
    assert_contains('attachment; filename="receipt-OR-', $c->headers['content-disposition']);
    assert_contains('PHP 100.00 in cash', pdf_page_text($c->body));

    on_e2e_db(fn() => q('UPDATE users SET password = ? WHERE user_id = ?', [password_hash(TEST_PASSWORD, PASSWORD_DEFAULT), $w['owner']['user_id']]));
    $o = (new TestClient())->login($w['owner']['email']);
    $o->get("portal/bills/$id");
    assert_contains('href="/paws-e2e/billing/' . $id . '/pdf"', $o->body, 'the portal bill links to the PDF');
    foreach (["billing/$id/pdf", "billing/receipts/$pid/pdf"] as $path) {
        $o->get($path);
        assert_eq(200, $o->status, "own $path");
    }
    $stranger = on_e2e_db(fn() => make_owner(['password' => password_hash(TEST_PASSWORD, PASSWORD_DEFAULT)]));
    $s = (new TestClient())->login($stranger['email']);
    foreach (["billing/$id/pdf", "billing/receipts/$pid/pdf", 'billing/999999/pdf'] as $path) {
        $s->get($path);
        assert_eq(404, $s->status, "someone else's $path");
    }
});
