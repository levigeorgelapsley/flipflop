<?php
declare(strict_types=1);

// Module 2: Records Management – Owner Records (Table 14, Figure 55).
// Owners are users with the role "owner". One added by staff has no password until they register online.

function owner_rules(): array
{
    return [
        'first_name' => ['first name', 'required|max:50'],
        'last_name' => ['last name', 'required|max:50'],
        'email' => ['email address', 'required|email|max:100'],
        'contact_number' => ['phone number', 'required|phone|max:20'],
        'address' => ['address', 'max:255'],
        'city' => ['city', 'max:50'],
        'province' => ['province', 'max:50'],
        'notes' => ['notes', 'max:2000'],
    ];
}

/** Create or update an owner. Returns the owner's user id. */
function save_owner(array $input, ?int $id = null): int
{
    $v = validate($input, owner_rules());
    $taken = q_value('SELECT user_id FROM users WHERE email = ? AND user_id <> ?', [$v['email'], $id ?? 0]);
    if ($taken) {
        throw new UserError('Please fix the highlighted fields.', ['email' => 'Another account already uses this email address. Search for that owner instead of adding them again.']);
    }
    if ($id === null) {
        return insert('users', $v + ['username' => unique_username($v['email']), 'password' => null, 'role' => ROLE_OWNER, 'status' => 'active']);
    }
    update('users', $v, "user_id = ? AND role = 'owner'", [$id]);
    return $id;
}

function find_owner(int $id): array
{
    $o = q_row("SELECT * FROM users WHERE user_id = ? AND role = 'owner'", [$id]);
    if (!$o) {
        abort(404, 'That owner record was not found.');
    }
    return $o;
}

/** Owners with their pets' names (so searching "Bantay" finds the owner too). */
function owner_list(string $term = ''): array
{
    $rows = q_all("SELECT u.user_id, u.first_name, u.last_name, u.email, u.contact_number, u.city, u.status, u.password IS NOT NULL AS has_login,
                          GROUP_CONCAT(p.pet_name ORDER BY p.pet_name SEPARATOR ', ') AS pet_names, COUNT(p.pet_id) AS pet_count
                   FROM users u LEFT JOIN pets p ON p.owner_id = u.user_id
                   WHERE u.role = 'owner'
                   GROUP BY u.user_id
                   ORDER BY u.last_name, u.first_name");
    return search_rank($rows, $term, fn($r) => [$r['first_name'] . ' ' . $r['last_name'], $r['email'], (string) $r['contact_number'], (string) $r['pet_names']], 5000);
}

function owner_options(): array
{
    $o = [];
    foreach (q_all("SELECT user_id, first_name, last_name, contact_number FROM users WHERE role = 'owner' AND status <> 'inactive' ORDER BY last_name, first_name") as $r) {
        $o[$r['user_id']] = $r['last_name'] . ', ' . $r['first_name'] . ($r['contact_number'] ? ' · ' . $r['contact_number'] : '');
    }
    return $o;
}

/** Owners may only be deleted when nothing refers to them; otherwise keep the history. */
function delete_owner(int $id): void
{
    find_owner($id);
    $uses = [
        'pets' => (int) q_value('SELECT COUNT(*) FROM pets WHERE owner_id = ?', [$id]),
        'appointments' => (int) q_value('SELECT COUNT(*) FROM appointments WHERE owner_id = ?', [$id]),
        'bills' => (int) q_value('SELECT COUNT(*) FROM bills WHERE owner_id = ?', [$id]),
    ];
    $blocking = array_filter($uses);
    if ($blocking) {
        $what = implode(' and ', array_map(fn($k, $n) => "$n $k", array_keys($blocking), $blocking));
        throw new UserError("This owner has $what on file, so the record is kept for the clinic's history.");
    }
    q("DELETE FROM users WHERE user_id = ? AND role = 'owner'", [$id]);
}

// ---------------- Routes ----------------

route('GET', '/owners', function () {
    require_staff();
    $term = query_param('q');
    [$rows, $page, $pages, $total] = paginate(owner_list($term));
    return render('owners/index', compact('rows', 'page', 'pages', 'total', 'term') + ['title' => 'Owners']);
});

$ownerForm = function (?int $id = null) {
    require_staff();
    $owner = $id ? find_owner($id) : null;
    return with_form(
        function () use ($id) {
            $newId = save_owner($_POST, $id);
            flash('success', $id ? 'Owner details saved.' : 'Owner added. You can now add their pets.');
            redirect('owners/' . $newId);
        },
        fn($errors, $state) => render('owners/form', ['title' => $id ? 'Edit owner' : 'Add owner', 'owner' => $owner, 'errors' => $errors, 'state' => $state])
    );
};
route('GET', '/owners/new', fn() => $ownerForm());
route('POST', '/owners/new', fn() => $ownerForm());
route('GET', '/owners/{id}/edit', fn($id) => $ownerForm((int) $id));
route('POST', '/owners/{id}/edit', fn($id) => $ownerForm((int) $id));

route('GET', '/owners/{id}', function ($id) {
    require_staff();
    $owner = find_owner((int) $id);
    $pets = q_all('SELECT p.*, pt.type_name, b.breed_name FROM pets p JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id LEFT JOIN breeds b ON b.breed_id = p.breed_id WHERE p.owner_id = ? ORDER BY p.pet_name', [$owner['user_id']]);
    $appointments = q_all("SELECT a.appointment_id, a.appointment_date, a.appointment_time, s.status_name, p.pet_name
                           FROM appointments a JOIN appointment_status s ON s.status_id = a.status_id JOIN pets p ON p.pet_id = a.pet_id
                           WHERE a.owner_id = ? ORDER BY a.appointment_date DESC, a.appointment_time DESC LIMIT 10", [$owner['user_id']]);
    $balance = (string) q_value('SELECT COALESCE(SUM(' . bill_balance_sql() . "), 0) FROM bills b WHERE b.owner_id = ? AND b.payment_status <> 'paid'", [$owner['user_id']]);
    return render('owners/show', compact('owner', 'pets', 'appointments', 'balance') + ['title' => full_name($owner)]);
});

route('POST', '/owners/{id}/delete', function ($id) {
    require_staff();
    try {
        delete_owner((int) $id);
        flash('success', 'Owner record deleted.');
        redirect('owners');
    } catch (UserError $e) {
        flash('error', $e->getMessage());
        redirect('owners/' . (int) $id);
    }
});
