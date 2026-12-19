<?php
declare(strict_types=1);

// Module 2: Records Management – Medication Records (Table 16, Figure 57).
// The medications table also holds equipment and pet food. Stock lives in inventory batches (Table 50);
// a new item's opening stock becomes its first batch and is logged as an inventory transaction.

function medication_rules(bool $isNew): array
{
    $rules = [
        'medication_name' => ['item name', 'required|max:100'],
        'category' => ['category', 'required|max:100'],
        'unit_of_measure' => ['unit', 'required|max:20'],
        'unit_price' => ['selling price', 'required|money|max_value:999999.99'],
        'reorder_level' => ['reorder level', 'required|int|min_value:0|max_value:100000'],
        'status' => ['status', 'required|in:active,inactive'],
        'description' => ['description', 'max:2000'],
    ];
    if ($isNew) {
        $rules += [
            'initial_stock' => ['opening stock', 'required|int|min_value:0|max_value:1000000'],
            'unit_cost' => ['unit cost', 'money|max_value:999999.99'],
            'batch_number' => ['batch or lot number', 'max:50'],
            'expiry_date' => ['expiration date', 'date'],
            'storage_location' => ['storage location', 'max:100'],
        ];
    }
    return $rules;
}

function resolve_med_category(string $name): int
{
    $id = q_value('SELECT med_category_id FROM medication_categories WHERE LOWER(category_name) = LOWER(?)', [trim($name)]);
    return $id ? (int) $id : insert('medication_categories', ['category_name' => trim($name)]);
}

function save_medication(array $input, array $actor, ?int $id = null): int
{
    $isNew = $id === null;
    $v = validate($input, medication_rules($isNew));
    if (q_value('SELECT 1 FROM medications WHERE LOWER(medication_name) = LOWER(?) AND medication_id <> ?', [$v['medication_name'], $id ?? 0])) {
        throw new UserError('Please fix the highlighted fields.', ['medication_name' => 'An item with this name already exists. Edit that one, or add stock to it from Inventory.']);
    }
    if ($isNew && (int) $v['initial_stock'] > 0 && $v['expiry_date'] !== null && $v['expiry_date'] < date('Y-m-d')) {
        throw new UserError('Please fix the highlighted fields.', ['expiry_date' => 'This date has already passed. Expired stock cannot be added.']);
    }

    return transaction(function () use ($v, $actor, $id, $isNew) {
        $data = [
            'med_category_id' => resolve_med_category($v['category']),
            'medication_name' => $v['medication_name'],
            'description' => $v['description'],
            'unit_price' => $v['unit_price'],
            'unit_of_measure' => $v['unit_of_measure'],
            'status' => $v['status'],
        ];
        if (!$isNew) {
            update('medications', $data, 'medication_id = ?', [$id]);
            q('UPDATE inventory SET reorder_level = ? WHERE medication_id = ?', [(int) $v['reorder_level'], $id]);
            if (!q_value('SELECT 1 FROM inventory WHERE medication_id = ?', [$id])) {
                insert('inventory', ['medication_id' => $id, 'batch_number' => 'MAIN', 'stock_quantity' => 0, 'reorder_level' => (int) $v['reorder_level']]);
            }
            return $id;
        }
        $id = insert('medications', $data);
        $qty = (int) $v['initial_stock'];
        $inventoryId = insert('inventory', [
            'medication_id' => $id,
            'batch_number' => $v['batch_number'] ?: 'OPENING-' . date('Ymd'),
            'stock_quantity' => $qty,
            'reorder_level' => (int) $v['reorder_level'],
            'unit_cost' => $v['unit_cost'] ?? '0.00',
            'expiry_date' => $v['expiry_date'],
            'storage_location' => $v['storage_location'],
        ]);
        if ($qty > 0) {
            insert('inventory_transactions', [
                'inventory_id' => $inventoryId, 'user_id' => (int) $actor['user_id'], 'transaction_type' => 'addition',
                'quantity_change' => $qty, 'previous_quantity' => 0, 'new_quantity' => $qty, 'reason' => 'Opening stock',
            ]);
        }
        return $id;
    });
}

function find_medication(int $id): array
{
    $m = q_row('SELECT m.*, c.category_name, (SELECT MAX(reorder_level) FROM inventory WHERE medication_id = m.medication_id) AS reorder_level
                FROM medications m JOIN medication_categories c ON c.med_category_id = m.med_category_id WHERE m.medication_id = ?', [$id]);
    if (!$m) {
        abort(404, 'That item was not found.');
    }
    return $m;
}

/** All items with stock figures; includes inactive items when asked. */
function medication_list(string $term = '', string $stock = '', bool $includeInactive = false): array
{
    $rows = q_all("SELECT m.medication_id, m.medication_name, m.unit_of_measure, m.unit_price, m.status, c.category_name,
                          COALESCE(SUM(CASE WHEN i.expiry_date IS NULL OR i.expiry_date >= CURDATE() THEN i.stock_quantity END), 0) AS usable,
                          COALESCE(SUM(CASE WHEN i.expiry_date < CURDATE() THEN i.stock_quantity END), 0) AS expired,
                          COALESCE(MAX(i.reorder_level), 0) AS reorder_level,
                          MIN(CASE WHEN i.stock_quantity > 0 AND i.expiry_date IS NOT NULL THEN i.expiry_date END) AS next_expiry
                   FROM medications m JOIN medication_categories c ON c.med_category_id = m.med_category_id
                   LEFT JOIN inventory i ON i.medication_id = m.medication_id"
                   . ($includeInactive ? '' : " WHERE m.status = 'active'") . '
                   GROUP BY m.medication_id ORDER BY m.medication_name');
    foreach ($rows as &$r) {
        $r['stock_status'] = stock_status((int) $r['usable'], (int) $r['reorder_level']);
        $r['expiry_flag'] = $r['next_expiry'] === null ? '' : ($r['next_expiry'] < date('Y-m-d') ? 'expired' : ($r['next_expiry'] <= date('Y-m-d', strtotime('+' . EXPIRY_WARNING_DAYS . ' days')) ? 'expiring' : ''));
    }
    unset($r);
    if ($stock === 'low') {
        $rows = array_values(array_filter($rows, fn($r) => $r['stock_status'] !== 'in stock'));
    } elseif ($stock === 'expiring') {
        $rows = array_values(array_filter($rows, fn($r) => $r['expiry_flag'] !== ''));
    }
    return search_rank($rows, $term, fn($r) => [$r['medication_name'], $r['category_name']], 5000);
}

function delete_medication(int $id): void
{
    find_medication($id);
    $used = (int) q_value('SELECT COUNT(*) FROM bill_items WHERE medication_id = ?', [$id])
          + (int) q_value('SELECT COUNT(*) FROM service_items WHERE medication_id = ?', [$id])
          + (int) q_value('SELECT COUNT(*) FROM inventory_transactions t JOIN inventory i ON i.inventory_id = t.inventory_id WHERE i.medication_id = ?', [$id]);
    if ($used) {
        throw new UserError('This item has stock history, bills or is linked to a service, so it cannot be deleted. Set its status to "No longer used" instead.');
    }
    transaction(function () use ($id) {
        q('DELETE FROM inventory WHERE medication_id = ?', [$id]);
        q('DELETE FROM medications WHERE medication_id = ?', [$id]);
    });
}

// ---------------- Routes ----------------

route('GET', '/medications', function () {
    require_staff();
    $term = query_param('q');
    $stock = query_param('stock');
    $showInactive = query_param('inactive') === '1';
    [$rows, $page, $pages, $total] = paginate(medication_list($term, $stock, $showInactive), 50);
    return render('medications/index', compact('rows', 'page', 'pages', 'total', 'term', 'stock', 'showInactive') + ['title' => 'Medications and supplies']);
});

$medForm = function (?int $id = null) {
    $user = require_staff();
    $med = $id ? find_medication($id) : null;
    return with_form(
        function () use ($id, $user) {
            $newId = save_medication($_POST, $user, $id);
            flash('success', $id ? 'Item saved.' : 'Item added to the medication list.');
            redirect('medications/' . $newId . '/edit');
        },
        fn($errors, $state) => render('medications/form', [
            'title' => $id ? 'Edit item' : 'Add medication or supply', 'med' => $med, 'errors' => $errors, 'state' => $state,
            'categories' => q_all('SELECT category_name FROM medication_categories ORDER BY category_name'),
            'batches' => $id ? q_all('SELECT * FROM inventory WHERE medication_id = ? ORDER BY expiry_date IS NULL, expiry_date', [$id]) : [],
        ])
    );
};
route('GET', '/medications/new', fn() => $medForm());
route('POST', '/medications/new', fn() => $medForm());
route('GET', '/medications/{id}/edit', fn($id) => $medForm((int) $id));
route('POST', '/medications/{id}/edit', fn($id) => $medForm((int) $id));

route('POST', '/medications/{id}/delete', function ($id) {
    require_staff();
    try {
        delete_medication((int) $id);
        flash('success', 'Item deleted.');
        redirect('medications');
    } catch (UserError $e) {
        flash('error', $e->getMessage());
        redirect('medications/' . (int) $id . '/edit');
    }
});
