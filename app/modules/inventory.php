<?php
declare(strict_types=1);

// Module 5: Inventory Management (Tables 23–24; Figures 5, 25, 37, 49 and 59).
// Stock lives in batches. Every change (restock, adjustment, billing) is one inventory_transactions row
// with the quantity before and after, who made it and why: the audit trail Table 24 asks for.

const ADJUST_REASONS = [
    'expired' => 'Expired',
    'damaged' => 'Damaged or spoiled',
    'used' => 'Used in the clinic, not billed',
    'lost' => 'Lost or missing',
    'count' => 'Stock count correction',
    'other' => 'Other',
];

function inventory_enabled(): bool
{
    return true;
}

/** Items with stock figures, filtered (Figure 37). $stock: in, low, out, expiring. */
function inventory_list(string $term = '', string $stock = '', string $category = ''): array
{
    $rows = stock_levels();
    $soon = date('Y-m-d', strtotime('+' . EXPIRY_WARNING_DAYS . ' days'));
    // Average unit cost of the stock on hand, for every item in one query (not one query per item).
    $costs = array_column(q_all('SELECT medication_id, COALESCE(ROUND(SUM(stock_quantity * unit_cost) / NULLIF(SUM(stock_quantity), 0), 2), 0) AS cost FROM inventory WHERE stock_quantity > 0 GROUP BY medication_id'), 'cost', 'medication_id');
    foreach ($rows as &$r) {
        $r['cost'] = (string) ($costs[$r['medication_id']] ?? '0');
        $r['expiring'] = $r['expired'] > 0 || ($r['next_expiry'] !== null && $r['next_expiry'] <= $soon);
    }
    unset($r);
    $rows = array_values(array_filter($rows, function ($r) use ($stock, $category) {
        if ($category !== '' && $r['category_name'] !== $category) {
            return false;
        }
        return match ($stock) {
            'in' => $r['stock_status'] === 'in stock',
            'low' => $r['stock_status'] !== 'in stock',
            'out' => $r['stock_status'] === 'out of stock',
            'expiring' => $r['expiring'],
            default => true,
        };
    }));
    return search_rank($rows, $term, fn($r) => [$r['medication_name'], $r['category_name']], 5000);
}

function inventory_summary(): array
{
    $all = stock_levels();
    $count = fn($s) => count(array_filter($all, fn($r) => $r['stock_status'] === $s));
    return ['items' => count($all), 'in' => $count('in stock'), 'low' => $count('low stock'), 'out' => $count('out of stock'),
        'value' => number_format(array_sum(array_map(fn($r) => (float) $r['stock_value'], $all)), 2, '.', '')];
}

function find_stock_item(int $medicationId): array
{
    $levels = stock_levels($medicationId);
    if (!$levels) {
        $m = q_row('SELECT medication_id, status FROM medications WHERE medication_id = ?', [$medicationId]);
        if (!$m) {
            abort(404, 'That item was not found.');
        }
        throw new HttpError('This item is marked as no longer used. Set it back to "In use" on its Medications page to manage its stock.', 409);
    }
    $item = $levels[0];
    $item['batches'] = q_all('SELECT * FROM inventory WHERE medication_id = ? ORDER BY stock_quantity = 0, expiry_date IS NULL, expiry_date, inventory_id', [$medicationId]);
    $item['history'] = q_all('SELECT t.*, i.batch_number, u.first_name, u.last_name FROM inventory_transactions t JOIN inventory i ON i.inventory_id = t.inventory_id JOIN users u ON u.user_id = t.user_id
                              WHERE i.medication_id = ? ORDER BY t.created_at DESC, t.transaction_id DESC LIMIT 200', [$medicationId]);
    return $item;
}

/** Add a delivery (Table 24 "add"): to an existing batch, or as a new batch. Returns the inventory id. */
function restock(int $medicationId, array $input, array $actor): int
{
    $v = validate($input, [
        'quantity' => ['quantity received', 'required|int|min_value:1|max_value:1000000'],
        'batch_number' => ['batch or lot number', 'max:50'],
        'expiry_date' => ['expiration date', 'date'],
        'unit_cost' => ['unit cost', 'money'],
        'storage_location' => ['storage location', 'max:100'],
        'reason' => ['note', 'max:255'],
    ]);
    if ($v['expiry_date'] !== null && $v['expiry_date'] < date('Y-m-d')) {
        throw new UserError('Please fix the highlighted fields.', ['expiry_date' => 'This date has already passed. Expired stock cannot be added.']);
    }
    $batchNo = $v['batch_number'] ?: 'DEL-' . date('Ymd');
    $id = transaction(function () use ($medicationId, $v, $batchNo, $actor) {
        $reorder = (int) q_value('SELECT COALESCE(MAX(reorder_level), 0) FROM inventory WHERE medication_id = ?', [$medicationId]);
        $batch = q_row('SELECT * FROM inventory WHERE medication_id = ? AND batch_number = ? FOR UPDATE', [$medicationId, $batchNo]);
        $qty = (int) $v['quantity'];
        if ($batch) {
            if ($v['expiry_date'] !== null && $batch['expiry_date'] !== null && $batch['expiry_date'] !== $v['expiry_date']) {
                throw new UserError('Please fix the highlighted fields.', ['batch_number' => "Batch $batchNo is already on file with expiry " . fmt_date($batch['expiry_date']) . '. Use a different batch number for stock with another expiry date.']);
            }
            $before = (int) $batch['stock_quantity'];
            $data = ['stock_quantity' => $before + $qty];
            if ($batch['expiry_date'] === null && $v['expiry_date'] !== null) {
                $data['expiry_date'] = $v['expiry_date'];
            }
            if ($v['storage_location'] !== null) {
                $data['storage_location'] = $v['storage_location'];
            }
            if ($v['unit_cost'] !== null) {
                $data['unit_cost'] = $v['unit_cost'];
            }
            update('inventory', $data, 'inventory_id = ?', [$batch['inventory_id']]);
            $inventoryId = (int) $batch['inventory_id'];
        } else {
            $before = 0;
            $inventoryId = insert('inventory', [
                'medication_id' => $medicationId, 'batch_number' => $batchNo, 'stock_quantity' => $qty, 'reorder_level' => $reorder,
                'unit_cost' => $v['unit_cost'] ?? '0.00', 'expiry_date' => $v['expiry_date'], 'storage_location' => $v['storage_location'],
            ]);
        }
        insert('inventory_transactions', [
            'inventory_id' => $inventoryId, 'user_id' => (int) $actor['user_id'], 'transaction_type' => 'addition',
            'quantity_change' => $qty, 'previous_quantity' => $before, 'new_quantity' => $before + $qty,
            'reason' => 'Delivery received' . ($v['reason'] ? ': ' . $v['reason'] : ''),
        ]);
        return $inventoryId;
    });
    return $id;
}

/** Correct one batch (Table 24 "add/subtract") with a required reason. Returns the new batch quantity. */
function adjust_stock(int $medicationId, array $input, array $actor): int
{
    $v = validate($input, [
        'inventory_id' => ['batch', 'required|int'],
        'direction' => ['adjustment', 'required|in:add,subtract'],
        'adjust_quantity' => ['quantity', 'required|int|min_value:1|max_value:1000000'],
        'reason_code' => ['reason', 'required|in:' . implode(',', array_keys(ADJUST_REASONS))],
        'reason_details' => ['details', 'max:255'],
    ]);
    if ($v['reason_code'] === 'other' && $v['reason_details'] === null) {
        throw new UserError('Please fix the highlighted fields.', ['reason_details' => 'Enter what happened. It is kept in the stock history.']);
    }
    if ($v['direction'] === 'add' && in_array($v['reason_code'], ['expired', 'damaged', 'used', 'lost'], true)) {
        throw new UserError('Please fix the highlighted fields.', ['reason_code' => 'This reason only takes stock away. To add stock, choose "Stock count correction" or "Other", or use Restock for a delivery.']);
    }
    $newQty = transaction(function () use ($medicationId, $v, $actor) {
        $batch = q_row('SELECT * FROM inventory WHERE inventory_id = ? AND medication_id = ? FOR UPDATE', [(int) $v['inventory_id'], $medicationId]);
        if (!$batch) {
            throw new UserError('Please fix the highlighted fields.', ['inventory_id' => 'Choose a batch of this item.']);
        }
        $qty = (int) $v['adjust_quantity'];
        $before = (int) $batch['stock_quantity'];
        $change = $v['direction'] === 'add' ? $qty : -$qty;
        if ($before + $change < 0) {
            throw new UserError('Please fix the highlighted fields.', ['adjust_quantity' => "Batch {$batch['batch_number']} has only $before left, so you can take away at most $before."]);
        }
        q('UPDATE inventory SET stock_quantity = ? WHERE inventory_id = ?', [$before + $change, $batch['inventory_id']]);
        insert('inventory_transactions', [
            'inventory_id' => (int) $batch['inventory_id'], 'user_id' => (int) $actor['user_id'],
            'transaction_type' => $change > 0 ? 'addition' : 'deduction',
            'quantity_change' => $change, 'previous_quantity' => $before, 'new_quantity' => $before + $change,
            'reason' => ADJUST_REASONS[$v['reason_code']] . ($v['reason_details'] ? ': ' . $v['reason_details'] : ''),
        ]);
        return $before + $change;
    });
    if ($v['direction'] === 'subtract') {
        check_low_stock([$medicationId => (int) $v['adjust_quantity']]);
    }
    return $newQty;
}

/**
 * Low stock alert (Table 23, Figure 5): email the veterinarians (administrators) when a stock change takes an item
 * down to its reorder level, and again when it runs out. Each crossing alerts once; restocking re-arms it.
 * $taken: medication_id => units just taken out. Returns the number of items alerted.
 */
function check_low_stock(array $taken): int
{
    if (setting('notify_low_stock', '1') !== '1') {
        return 0;
    }
    $alerted = 0;
    foreach ($taken as $mid => $qty) {
        $level = stock_levels((int) $mid)[0] ?? null;
        if (!$level || $qty <= 0) {
            continue;
        }
        $after = $level['usable'];
        $before = $after + (int) $qty;
        $reorder = $level['reorder_level'];
        $crossedLow = $after <= $reorder && $before > $reorder;
        $ranOut = $after === 0 && $before > 0;
        if (!$crossedLow && !$ranOut) {
            continue;
        }
        $what = $after === 0 ? 'is out of stock' : 'is low: ' . stock_qty($after, $level['unit_of_measure']) . ' left';
        $subject = "Low stock: {$level['medication_name']} $what";
        foreach (q_all("SELECT user_id, first_name, email FROM users WHERE role = 'veterinarian' AND status = 'active'") as $vet) {
            send_email('low_stock_alert', (int) $vet['user_id'], $vet['email'], $subject, email_body($vet['first_name'], [
                "{$level['medication_name']} $what. The reorder level is $reorder.",
                'Restock it from the Inventory page: ' . absolute_url('inventory/' . (int) $mid),
            ]), (int) $mid);
        }
        $alerted++;
    }
    return $alerted;
}

/** Medication categories that have items, for the filter. */
function inventory_categories(): array
{
    $names = array_column(q_all("SELECT DISTINCT c.category_name FROM medication_categories c JOIN medications m ON m.med_category_id = c.med_category_id WHERE m.status = 'active' ORDER BY c.category_name"), 'category_name');
    return array_combine($names, $names);
}

// ---------------- Routes ----------------

route('GET', '/inventory', function () {
    require_staff();
    $term = query_param('q');
    $stock = query_param('stock');
    $category = query_param('category');
    [$rows, $page, $pages, $total] = paginate(inventory_list($term, $stock, $category), 50);
    return render('inventory/index', compact('rows', 'page', 'pages', 'total', 'term', 'stock', 'category') + [
        'title' => 'Inventory', 'summary' => inventory_summary(), 'categories' => inventory_categories(),
    ]);
});

$stockPage = function (int $id, array $errors = [], array $state = [], string $open = '') {
    $user = require_staff();
    $item = find_stock_item($id);
    return render('inventory/show', ['title' => $item['medication_name'] . ' stock', 'item' => $item, 'user' => $user, 'errors' => $errors, 'state' => $state, 'open' => $open]);
};

route('GET', '/inventory/{id}', fn($id) => $stockPage((int) $id, [], [], query_param('action')));

route('POST', '/inventory/{id}/restock', function ($id) use ($stockPage) {
    $user = require_staff();
    find_stock_item((int) $id);
    try {
        restock((int) $id, $_POST, $user);
        flash('success', 'Stock added. ' . stock_levels((int) $id)[0]['usable'] . ' now in stock.');
        redirect('inventory/' . (int) $id);
    } catch (UserError $e) {
        $GLOBALS['__old'] = $_POST;
        http_response_code(422);
        return $stockPage((int) $id, $e->fieldErrors, ['message' => $e->getMessage()], 'restock');
    }
});

route('POST', '/inventory/{id}/adjust', function ($id) use ($stockPage) {
    $user = require_staff();
    find_stock_item((int) $id);
    try {
        $before = last_email_id();
        adjust_stock((int) $id, $_POST, $user);
        $lvl = stock_levels((int) $id)[0];
        $msg = 'Stock adjusted. ' . $lvl['usable'] . ' now in stock.';
        if ($lvl['stock_status'] !== 'in stock') {
            $msg .= ' This item is now ' . $lvl['stock_status'] . '.' . email_note($before, 'the veterinarian');
        }
        flash('success', $msg);
        redirect('inventory/' . (int) $id);
    } catch (UserError $e) {
        $GLOBALS['__old'] = $_POST;
        http_response_code(422);
        return $stockPage((int) $id, $e->fieldErrors, ['message' => $e->getMessage()], 'adjust');
    }
});
