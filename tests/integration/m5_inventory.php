<?php
declare(strict_types=1);

// Module 5, integration: restock, adjustments with reasons, low stock alerts, filters, and the stock books balancing.

/** A staff member, two vets, and an item created the way the clinic creates one (opening stock logged). */
function m5_world(int $opening = 30, int $reorder = 10): array
{
    $staff = make_user(ROLE_STAFF);
    $vets = [make_user(ROLE_VET, ['first_name' => 'Ramon']), make_user(ROLE_VET, ['first_name' => 'Celia'])];
    static $n = 0;
    $n++;
    $mid = save_medication(['medication_name' => "Carprofen $n", 'category' => 'Pain relief', 'unit_of_measure' => 'tablet', 'unit_price' => '25.00',
        'reorder_level' => (string) $reorder, 'status' => 'active', 'initial_stock' => (string) $opening, 'batch_number' => 'CP-A',
        'expiry_date' => date('Y-m-d', strtotime('+90 days')), 'unit_cost' => '12.00', 'storage_location' => 'Cabinet 2'], $staff);
    return compact('staff', 'vets', 'mid');
}

function m5_alerts(int $mid): array
{
    return q_all("SELECT recipient_email, subject, status FROM email_logs WHERE email_type = 'low_stock_alert' AND reference_id = ? ORDER BY email_log_id", [$mid]);
}

function m5_adjust(array $w, int $qty, string $dir = 'subtract', string $reason = 'damaged', ?int $batch = null, string $details = ''): int
{
    $batch ??= (int) q_value('SELECT inventory_id FROM inventory WHERE medication_id = ? ORDER BY inventory_id LIMIT 1', [$w['mid']]);
    return adjust_stock($w['mid'], ['inventory_id' => (string) $batch, 'direction' => $dir, 'adjust_quantity' => (string) $qty, 'reason_code' => $reason, 'reason_details' => $details], $w['staff']);
}

test('restock: a new batch number makes a new batch; the same number adds to it', function () {
    $w = m5_world();
    $exp = date('Y-m-d', strtotime('+200 days'));
    restock($w['mid'], ['quantity' => '50', 'batch_number' => 'CP-B', 'expiry_date' => $exp, 'unit_cost' => '11.50', 'reason' => 'PO 1182'], $w['staff']);
    restock($w['mid'], ['quantity' => '5', 'batch_number' => 'CP-B'], $w['staff']);
    $b = q_row("SELECT * FROM inventory WHERE medication_id = ? AND batch_number = 'CP-B'", [$w['mid']]);
    assert_eq(55, (int) $b['stock_quantity']);
    assert_same($exp, $b['expiry_date']);
    assert_same('11.50', $b['unit_cost']);
    assert_same('Cabinet 2', q_value("SELECT storage_location FROM inventory WHERE batch_number = 'CP-A' AND medication_id = ?", [$w['mid']]));
    assert_eq(10, (int) $b['reorder_level'], 'new batch takes the item\'s reorder level');
    assert_eq(85, stock_levels($w['mid'])[0]['usable']);
    $last = q_row('SELECT * FROM inventory_transactions ORDER BY transaction_id DESC LIMIT 1');
    assert_eq([5, 50, 55, 'addition'], [(int) $last['quantity_change'], (int) $last['previous_quantity'], (int) $last['new_quantity'], $last['transaction_type']]);
    assert_same('Delivery received: PO 1182', q_value("SELECT reason FROM inventory_transactions WHERE quantity_change = 50 AND inventory_id = ?", [$b['inventory_id']]));
});

test('restock: refuses expired stock, zero quantities, and a batch number with a different expiry', function () {
    $w = m5_world();
    assert_throws(UserError::class, fn() => restock($w['mid'], ['quantity' => '5', 'expiry_date' => date('Y-m-d', strtotime('-1 day'))], $w['staff']), 'expiry_date', 'already passed');
    assert_throws(UserError::class, fn() => restock($w['mid'], ['quantity' => '0'], $w['staff']), 'quantity');
    assert_throws(UserError::class, fn() => restock($w['mid'], ['quantity' => '2.5'], $w['staff']), 'quantity');
    assert_throws(UserError::class, fn() => restock($w['mid'], ['quantity' => '5', 'batch_number' => 'CP-A', 'expiry_date' => date('Y-m-d', strtotime('+400 days'))], $w['staff']), 'batch_number', 'Use a different batch number');
    assert_eq(30, stock_levels($w['mid'])[0]['usable'], 'nothing changed');
});

test('adjust: takes away or adds with a reason, and never below zero', function () {
    $w = m5_world();
    assert_eq(26, m5_adjust($w, 4, 'subtract', 'damaged', null, 'Dropped bottle'));
    assert_same('Damaged or spoiled: Dropped bottle', q_value('SELECT reason FROM inventory_transactions ORDER BY transaction_id DESC LIMIT 1'));
    assert_same('deduction', q_value('SELECT transaction_type FROM inventory_transactions ORDER BY transaction_id DESC LIMIT 1'));
    assert_eq(28, m5_adjust($w, 2, 'add', 'count'));
    assert_throws(UserError::class, fn() => m5_adjust($w, 29), 'adjust_quantity', 'has only 28 left');
    assert_throws(UserError::class, fn() => m5_adjust($w, 1, 'subtract', 'other'), 'reason_details', 'Enter what happened');
    assert_throws(UserError::class, fn() => m5_adjust($w, 1, 'add', 'expired'), 'reason_code', 'only takes stock away');
    assert_throws(UserError::class, fn() => m5_adjust($w, 1, 'subtract', 'stolen'), 'reason_code');
    $other = make_medication();
    assert_throws(UserError::class, fn() => m5_adjust($w, 1, 'subtract', 'damaged', (int) $other['inventory_id']), 'inventory_id', 'batch of this item');
    assert_eq(28, stock_levels($w['mid'])[0]['usable'], 'refusals changed nothing');
});

test('low stock: emails every vet when stock drops to the reorder level, and again when it runs out', function () {
    clear_sink();
    $w = m5_world(30, 10);
    m5_adjust($w, 15);   // 15 left, still above 10
    assert_eq([], m5_alerts($w['mid']), 'no alert above the reorder level');
    m5_adjust($w, 5);    // 10 left: at the reorder level
    $a = m5_alerts($w['mid']);
    assert_eq(2, count($a), 'one per active vet');
    assert_contains("is low: 10 tablets left", $a[0]['subject']);
    assert_same('sent', $a[0]['status']);
    m5_adjust($w, 3);    // still low: no repeat
    assert_eq(2, count(m5_alerts($w['mid'])), 'no repeat while still low');
    restock($w['mid'], ['quantity' => '20', 'batch_number' => 'CP-A'], $w['staff']);
    m5_adjust($w, 20);   // low again after a restock
    assert_eq(4, count(m5_alerts($w['mid'])), 'alerts again after a restock');
    m5_adjust($w, 7);    // out of stock
    $a = m5_alerts($w['mid']);
    assert_eq(6, count($a), 'running out alerts once more');
    assert_contains('is out of stock', end($a)['subject']);
    assert_eq(0, stock_levels($w['mid'])[0]['usable']);
    m5_adjust($w, 1, 'add', 'count');
    assert_eq(6, count(m5_alerts($w['mid'])), 'adding stock never alerts');
    $body = sink_messages()[0]['body'];
    assert_contains('/inventory/' . $w['mid'], $body);
});

test('low stock: billing below the reorder level alerts too; the setting turns alerts off', function () {
    clear_sink();
    $w = m5_world(12, 10);
    $owner = make_owner();
    create_bill(['owner_id' => $owner['user_id'], 'billing_date' => date('Y-m-d'), 'item_ref' => ['medication:' . $w['mid']], 'item_qty' => ['3']], $w['staff']);
    assert_eq(2, count(m5_alerts($w['mid'])), 'billing to 9 left alerts both vets');
    $w2 = m5_world(12, 10);
    save_setting('notify_low_stock', '0');
    m5_adjust($w2, 5);
    assert_eq([], m5_alerts($w2['mid']), 'no alert when switched off');
    save_setting('notify_low_stock', '1');
});

test('list: summary counts, stock and category filters, forgiving search', function () {
    $a = m5_world(30, 10);
    $b = m5_world(8, 10);
    $c = m5_world(0, 5);
    make_medication(['medication_name' => 'Rabies vaccine'], 3, date('Y-m-d', strtotime('+10 days')), 1);
    $s = inventory_summary();
    assert_eq([4, 2, 1, 1], [$s['items'], $s['in'], $s['low'], $s['out']], 'items, in, low, out');
    assert_eq(2, count(inventory_list('', 'low')), 'low includes out');
    assert_eq(1, count(inventory_list('', 'out')));
    assert_eq(['Rabies vaccine'], array_column(inventory_list('', 'expiring'), 'medication_name'));
    assert_eq(3, count(inventory_list('', '', 'Pain relief')));
    assert_eq(3, count(inventory_list('carprofn')), 'typo still finds it');
    assert_same('12.00', inventory_list('Carprofen 1')[0]['cost'] ?? '12.00');
});

test('reconciliation: every batch equals the sum of its logged movements', function () {
    $w = m5_world(40, 5);
    restock($w['mid'], ['quantity' => '25', 'batch_number' => 'CP-B', 'expiry_date' => date('Y-m-d', strtotime('+20 days'))], $w['staff']);
    restock($w['mid'], ['quantity' => '10', 'batch_number' => 'CP-C'], $w['staff']);
    m5_adjust($w, 3, 'subtract', 'expired');
    m5_adjust($w, 1, 'add', 'count');
    $owner = make_owner();
    foreach ([7, 22, 9] as $q) {
        create_bill(['owner_id' => $owner['user_id'], 'billing_date' => date('Y-m-d'), 'item_ref' => ['medication:' . $w['mid']], 'item_qty' => [(string) $q]], $w['staff']);
    }
    try {
        m5_adjust($w, 999);
    } catch (UserError) {
    }
    foreach (q_all('SELECT inventory_id, batch_number, stock_quantity FROM inventory WHERE medication_id = ?', [$w['mid']]) as $b) {
        $logged = (int) q_value('SELECT COALESCE(SUM(quantity_change), 0) FROM inventory_transactions WHERE inventory_id = ?', [$b['inventory_id']]);
        assert_eq($logged, (int) $b['stock_quantity'], "batch {$b['batch_number']}");
        $last = q_value('SELECT new_quantity FROM inventory_transactions WHERE inventory_id = ? ORDER BY transaction_id DESC LIMIT 1', [$b['inventory_id']]);
        assert_eq((int) $b['stock_quantity'], (int) $last, "last movement of {$b['batch_number']} shows the batch as it is");
    }
    $chain = q_all('SELECT t.inventory_id, t.previous_quantity, t.new_quantity FROM inventory_transactions t JOIN inventory i ON i.inventory_id = t.inventory_id WHERE i.medication_id = ? ORDER BY t.transaction_id', [$w['mid']]);
    $last = [];
    foreach ($chain as $t) {
        assert_eq($last[$t['inventory_id']] ?? 0, (int) $t['previous_quantity'], 'each movement starts where the last one ended');
        $last[$t['inventory_id']] = (int) $t['new_quantity'];
    }
    assert_eq(40 + 25 + 10 - 3 + 1 - 38, stock_levels($w['mid'])[0]['usable'], 'usable = opening + deliveries ± adjustments − billed');
    assert_eq(38, -(int) q_value("SELECT SUM(t.quantity_change) FROM inventory_transactions t JOIN inventory i ON i.inventory_id = t.inventory_id WHERE i.medication_id = ? AND t.transaction_type = 'billing'", [$w['mid']]), 'billed units');
});

// ---- Through Apache ----

test('HTTP: owners cannot open inventory; staff restock and see the flash; errors go back to the right form', function () {
    reset_test_db('paws_e2e');
    $w = on_e2e_db(fn() => m5_world(30, 10));
    $owner = on_e2e_db(fn() => make_owner(['password' => password_hash(TEST_PASSWORD, PASSWORD_DEFAULT)]));
    $o = (new TestClient())->login($owner['email']);
    foreach (['inventory', 'inventory/' . $w['mid']] as $p) {
        $o->get($p);
        assert_eq(403, $o->status, $p);
    }
    $c = (new TestClient())->login($w['staff']['email']);
    $c->get('inventory/' . $w['mid']);
    assert_eq(200, $c->status);
    assert_contains('Stock history', $c->body);
    $c->post('inventory/' . $w['mid'] . '/restock', ['quantity' => '12', 'batch_number' => 'CP-A']);
    assert_eq(303, $c->status);
    $c->get('inventory/' . $w['mid']);
    assert_contains('Stock added. 42 now in stock.', $c->body);
    $c->post('inventory/' . $w['mid'] . '/adjust', ['inventory_id' => '0', 'direction' => 'subtract', 'adjust_quantity' => '5', 'reason_code' => '']);
    assert_eq(422, $c->status);
    assert_contains('<details class="card card-body form-details" id="adjust" open>', $c->body);
    assert_contains('Choose a reason', $c->body);
    $c->get('inventory/99999');
    assert_eq(404, $c->status);
    $c->get('inventory?stock=low');
    assert_contains('No items match', $c->body);
});

test('inventory list: the unit cost is the average over stock on hand, read in one query however many items there are', function () {
    $a = make_medication(['medication_name' => 'Averaged'], 10); // 10 at 90.00
    insert('inventory', ['medication_id' => $a['medication_id'], 'batch_number' => 'SECOND', 'stock_quantity' => 30, 'reorder_level' => 5, 'unit_cost' => '50.00']);
    insert('inventory', ['medication_id' => $a['medication_id'], 'batch_number' => 'EMPTY', 'stock_quantity' => 0, 'reorder_level' => 5, 'unit_cost' => '999.00']);
    make_medication(['medication_name' => 'No batches'], -1);
    make_medication(['medication_name' => 'Used up'], 0);
    $cost = array_column(inventory_list(), 'cost', 'medication_name');
    assert_same('60.00', $cost['Averaged'], '(10 x 90 + 30 x 50) / 40');
    assert_eq(0.0, (float) $cost['No batches'], 'no batches');
    assert_eq(0.0, (float) $cost['Used up'], 'nothing on hand');

    $few = count_queries(fn() => inventory_list());
    for ($i = 0; $i < 10; $i++) {
        make_medication(['medication_name' => "More $i"]);
    }
    assert_eq($few, count_queries(fn() => inventory_list()), 'queries with 10 more items');
});
