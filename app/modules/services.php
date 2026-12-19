<?php
declare(strict_types=1);

// Module 2: Records Management – Service Management (Table 15, Figure 60).
// Each service can list the supplies it uses (service_items, Table 41); billing deducts them from stock.

function service_rules(): array
{
    return [
        'service_name' => ['service name', 'required|max:100'],
        'category' => ['category', 'required|max:100'],
        'price' => ['price', 'required|money|max_value:999999.99'],
        'duration' => ['duration', 'required|int|min_value:5|max_value:480'],
        'status' => ['status', 'required|in:active,inactive'],
        'description' => ['description', 'max:2000'],
        'special_instructions' => ['special instructions', 'max:2000'],
    ];
}

function resolve_service_category(string $name): int
{
    $id = q_value('SELECT category_id FROM service_categories WHERE LOWER(category_name) = LOWER(?)', [trim($name)]);
    return $id ? (int) $id : insert('service_categories', ['category_name' => trim($name)]);
}

/**
 * Read the "required supplies" rows from the form: item_med[] and item_qty[].
 * Empty rows are ignored; the same item twice is merged into one error.
 * @return array<int,int> medication_id => quantity
 */
function parse_service_items(array $input): array
{
    $meds = (array) ($input['item_med'] ?? []);
    $qtys = (array) ($input['item_qty'] ?? []);
    $items = [];
    $errors = [];
    foreach ($meds as $i => $med) {
        $med = trim((string) $med);
        $qty = trim((string) ($qtys[$i] ?? ''));
        if ($med === '' && $qty === '') {
            continue;
        }
        if ($med === '' || !exists_check('medications.medication_id', $med)) {
            $errors['item_med'] = 'Choose each supply from the list, or remove the empty row.';
            continue;
        }
        if (!preg_match('/^\d{1,5}$/', $qty) || (int) $qty < 1) {
            $errors['item_qty'] = 'Enter how many of each supply the service uses, as a whole number of 1 or more.';
            continue;
        }
        if (isset($items[(int) $med])) {
            $errors['item_med'] = 'The same supply is listed twice. Put the total quantity on one row.';
            continue;
        }
        $items[(int) $med] = (int) $qty;
    }
    if ($errors) {
        throw new UserError('Please fix the highlighted fields.', $errors);
    }
    return $items;
}

function save_service(array $input, ?int $id = null): int
{
    $v = validate($input, service_rules());
    $items = parse_service_items($input);
    if (q_value('SELECT 1 FROM services WHERE LOWER(service_name) = LOWER(?) AND service_id <> ?', [$v['service_name'], $id ?? 0])) {
        throw new UserError('Please fix the highlighted fields.', ['service_name' => 'A service with this name already exists. Edit that one instead.']);
    }
    return transaction(function () use ($v, $items, $id) {
        $data = [
            'category_id' => resolve_service_category($v['category']),
            'service_name' => $v['service_name'],
            'price' => $v['price'],
            'duration' => (int) $v['duration'],
            'status' => $v['status'],
            'description' => $v['description'],
            'special_instructions' => $v['special_instructions'],
        ];
        if ($id === null) {
            $id = insert('services', $data);
        } else {
            update('services', $data, 'service_id = ?', [$id]);
            q('DELETE FROM service_items WHERE service_id = ?', [$id]);
        }
        foreach ($items as $med => $qty) {
            insert('service_items', ['service_id' => $id, 'medication_id' => $med, 'quantity' => $qty]);
        }
        return $id;
    });
}

function find_service(int $id): array
{
    $s = q_row('SELECT s.*, c.category_name FROM services s JOIN service_categories c ON c.category_id = s.category_id WHERE s.service_id = ?', [$id]);
    if (!$s) {
        abort(404, 'That service was not found.');
    }
    $s['items'] = q_all('SELECT si.medication_id, si.quantity, m.medication_name, m.unit_of_measure FROM service_items si JOIN medications m ON m.medication_id = si.medication_id WHERE si.service_id = ? ORDER BY m.medication_name', [$id]);
    return $s;
}

function service_list(string $term = '', string $status = ''): array
{
    $rows = q_all("SELECT s.*, c.category_name,
                          (SELECT GROUP_CONCAT(CONCAT(si.quantity, ' × ', m.medication_name) ORDER BY m.medication_name SEPARATOR ', ')
                             FROM service_items si JOIN medications m ON m.medication_id = si.medication_id WHERE si.service_id = s.service_id) AS supplies
                   FROM services s JOIN service_categories c ON c.category_id = s.category_id"
                   . (in_array($status, ['active', 'inactive'], true) ? ' WHERE s.status = ?' : '') . '
                   ORDER BY c.category_name, s.service_name', in_array($status, ['active', 'inactive'], true) ? [$status] : []);
    return search_rank($rows, $term, fn($r) => [$r['service_name'], $r['category_name'], (string) $r['description']], 5000);
}

/** Active services for booking and billing, grouped by category: [category => [id => "name · ₱price"]]. */
function service_options(bool $withPrice = true): array
{
    $out = [];
    foreach (q_all("SELECT s.service_id, s.service_name, s.price, s.duration, c.category_name FROM services s JOIN service_categories c ON c.category_id = s.category_id WHERE s.status = 'active' ORDER BY c.category_name, s.service_name") as $r) {
        $out[$r['category_name']][$r['service_id']] = $r['service_name'] . ($withPrice ? ' · ' . peso($r['price']) : '');
    }
    return $out;
}

function delete_service(int $id): void
{
    find_service($id);
    $used = (int) q_value('SELECT COUNT(*) FROM appointment_services WHERE service_id = ?', [$id]) + (int) q_value('SELECT COUNT(*) FROM bill_items WHERE service_id = ?', [$id]);
    if ($used) {
        throw new UserError('This service is on past appointments or bills, so it cannot be deleted. Set its status to "Not offered" instead.');
    }
    q('DELETE FROM services WHERE service_id = ?', [$id]);
}

function medication_choice_options(): array
{
    $out = [];
    foreach (q_all("SELECT m.medication_id, m.medication_name, m.unit_of_measure, c.category_name FROM medications m JOIN medication_categories c ON c.med_category_id = m.med_category_id WHERE m.status = 'active' ORDER BY c.category_name, m.medication_name") as $r) {
        $out[$r['category_name']][$r['medication_id']] = $r['medication_name'] . ' (' . $r['unit_of_measure'] . ')';
    }
    return $out;
}

// ---------------- Routes ----------------

route('GET', '/services', function () {
    require_staff();
    $term = query_param('q');
    $status = query_param('status');
    [$rows, $page, $pages, $total] = paginate(service_list($term, $status), 50);
    return render('services/index', compact('rows', 'page', 'pages', 'total', 'term', 'status') + ['title' => 'Services']);
});

$serviceForm = function (?int $id = null) {
    require_staff();
    $service = $id ? find_service($id) : null;
    return with_form(
        function () use ($id) {
            $newId = save_service($_POST, $id);
            flash('success', $id ? 'Service saved.' : 'Service added.');
            redirect('services/' . $newId . '/edit');
        },
        fn($errors, $state) => render('services/form', [
            'title' => $id ? 'Edit service' : 'Add service', 'service' => $service, 'errors' => $errors, 'state' => $state,
            'categories' => q_all('SELECT category_name FROM service_categories ORDER BY category_name'),
            'medications' => medication_choice_options(), 'scripts' => ['item-rows'],
        ])
    );
};
route('GET', '/services/new', fn() => $serviceForm());
route('POST', '/services/new', fn() => $serviceForm());
route('GET', '/services/{id}/edit', fn($id) => $serviceForm((int) $id));
route('POST', '/services/{id}/edit', fn($id) => $serviceForm((int) $id));

route('POST', '/services/{id}/delete', function ($id) {
    require_staff();
    try {
        delete_service((int) $id);
        flash('success', 'Service deleted.');
        redirect('services');
    } catch (UserError $e) {
        flash('error', $e->getMessage());
        redirect('services/' . (int) $id . '/edit');
    }
});
