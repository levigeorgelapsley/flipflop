<?php
declare(strict_types=1);

// Module 2: Records Management – Pet Records (Table 13, Figure 54).
// Pets added by staff are verified at once; pets added by owners online stay unverified until staff check them.

function pet_rules(bool $ownerChooses = true): array
{
    $rules = [
        'pet_name' => ['pet name', 'required|max:50'],
        'pet_type_id' => ['animal type', 'required|exists:pet_types.pet_type_id'],
        'breed' => ['breed', 'max:50'],
        'gender' => ['sex', 'required|in:male,female,unknown'],
        'birth_date' => ['birth date', 'date|not_future'],
        'weight' => ['weight', 'decimal|max_value:999.99'],
        'color' => ['color or markings', 'max:30'],
        'medical_history' => ['medical history', 'max:5000'],
        'notes' => ['notes', 'max:2000'],
    ];
    if ($ownerChooses) {
        $rules = ['owner_id' => ['owner', 'required|exists:users.user_id,role=owner']] + $rules;
    }
    return $rules;
}

/** Find a breed for the animal type by name (any capitalisation), creating it the first time. */
function resolve_breed(int $petTypeId, ?string $name): ?int
{
    $name = trim((string) $name);
    if ($name === '') {
        return null;
    }
    $id = q_value('SELECT breed_id FROM breeds WHERE pet_type_id = ? AND LOWER(breed_name) = LOWER(?)', [$petTypeId, $name]);
    return $id ? (int) $id : insert('breeds', ['pet_type_id' => $petTypeId, 'breed_name' => mb_convert_case($name, MB_CASE_TITLE)]);
}

/**
 * Create or update a pet. $actor is the signed-in user: staff create verified pets,
 * owners create unverified pets for themselves only.
 */
function save_pet(array $input, array $actor, ?int $id = null, ?string $photo = null): int
{
    $isOwner = $actor['role'] === ROLE_OWNER;
    $v = validate($input, pet_rules(!$isOwner));
    $ownerId = $isOwner ? (int) $actor['user_id'] : (int) $v['owner_id'];

    $dup = q_value('SELECT pet_id FROM pets WHERE owner_id = ? AND pet_type_id = ? AND LOWER(pet_name) = LOWER(?) AND pet_id <> ?',
        [$ownerId, $v['pet_type_id'], $v['pet_name'], $id ?? 0]);
    if ($dup) {
        $type = mb_strtolower((string) q_value('SELECT type_name FROM pet_types WHERE pet_type_id = ?', [$v['pet_type_id']]));
        throw new UserError('Please fix the highlighted fields.', ['pet_name' => "This owner already has a $type named {$v['pet_name']}. Open that record instead of adding it again."]);
    }

    $data = [
        'owner_id' => $ownerId,
        'pet_type_id' => (int) $v['pet_type_id'],
        'breed_id' => resolve_breed((int) $v['pet_type_id'], $v['breed']),
        'pet_name' => $v['pet_name'],
        'gender' => $v['gender'],
        'birth_date' => $v['birth_date'],
        'weight' => $v['weight'],
        'color' => $v['color'],
        'medical_history' => $v['medical_history'],
        'notes' => $v['notes'],
    ];
    if ($photo !== null) {
        $data['photo'] = $photo;
    }
    if ($id === null) {
        $data['verification_status'] = $isOwner ? 'unverified' : 'verified';
        $data['verified_by'] = $isOwner ? null : (int) $actor['user_id'];
        return insert('pets', $data);
    }
    if ($isOwner) {
        // Owners may edit only their own pets, and cannot change who owns them.
        unset($data['owner_id']);
        update('pets', $data, 'pet_id = ? AND owner_id = ?', [$id, $actor['user_id']]);
    } else {
        update('pets', $data, 'pet_id = ?', [$id]);
    }
    return $id;
}

function verify_pet(int $petId, array $staff): void
{
    $n = update('pets', ['verification_status' => 'verified', 'verified_by' => (int) $staff['user_id']], "pet_id = ? AND verification_status = 'unverified'", [$petId]);
    if ($n === 0) {
        throw new UserError('This pet is already verified.');
    }
}

function find_pet(int $id): array
{
    $p = q_row('SELECT p.*, pt.type_name, b.breed_name, o.first_name AS owner_first_name, o.last_name AS owner_last_name,
                       o.contact_number AS owner_contact, o.email AS owner_email,
                       vb.first_name AS verifier_first_name, vb.last_name AS verifier_last_name
                FROM pets p
                JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id
                LEFT JOIN breeds b ON b.breed_id = p.breed_id
                JOIN users o ON o.user_id = p.owner_id
                LEFT JOIN users vb ON vb.user_id = p.verified_by
                WHERE p.pet_id = ?', [$id]);
    if (!$p) {
        abort(404, 'That pet record was not found.');
    }
    return $p;
}

function pet_list(string $term = '', ?int $typeId = null, string $verification = ''): array
{
    $where = ['1 = 1'];
    $params = [];
    if ($typeId) {
        $where[] = 'p.pet_type_id = ?';
        $params[] = $typeId;
    }
    if (in_array($verification, ['verified', 'unverified'], true)) {
        $where[] = 'p.verification_status = ?';
        $params[] = $verification;
    }
    $rows = q_all('SELECT p.pet_id, p.pet_name, p.gender, p.birth_date, p.verification_status, p.photo, pt.type_name, b.breed_name,
                          o.user_id AS owner_id, o.first_name, o.last_name, o.contact_number
                   FROM pets p JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id LEFT JOIN breeds b ON b.breed_id = p.breed_id
                   JOIN users o ON o.user_id = p.owner_id
                   WHERE ' . implode(' AND ', $where) . ' ORDER BY p.pet_name, o.last_name', $params);
    return search_rank($rows, $term, fn($r) => [$r['pet_name'], $r['first_name'] . ' ' . $r['last_name'], (string) $r['breed_name'], $r['type_name'], (string) $r['contact_number']], 5000);
}

function pet_type_options(): array
{
    return array_column(q_all('SELECT pet_type_id, type_name FROM pet_types ORDER BY type_name = \'Other\', type_name'), 'type_name', 'pet_type_id');
}

/** Breeds grouped by animal type, for the breed suggestions in the pet form. */
function breeds_by_type(): array
{
    $out = [];
    foreach (q_all('SELECT pet_type_id, breed_name FROM breeds ORDER BY breed_name') as $b) {
        $out[$b['pet_type_id']][] = $b['breed_name'];
    }
    return $out;
}

function delete_pet(int $id): void
{
    find_pet($id);
    $uses = array_filter([
        'medical records' => (int) q_value('SELECT COUNT(*) FROM medical_records WHERE pet_id = ?', [$id]),
        'appointments' => (int) q_value('SELECT COUNT(*) FROM appointments WHERE pet_id = ?', [$id]),
        'bills' => (int) q_value('SELECT COUNT(*) FROM bills WHERE pet_id = ?', [$id]),
    ]);
    if ($uses) {
        $what = implode(' and ', array_map(fn($k, $n) => "$n $k", array_keys($uses), $uses));
        throw new UserError("This pet has $what, so the record is kept for its health history.");
    }
    q('DELETE FROM pets WHERE pet_id = ?', [$id]);
}

/** May this user see this pet (and its photo)? Staff: any pet. Owners: their own. */
function can_view_pet(array $user, array $pet): bool
{
    return in_array($user['role'], [ROLE_VET, ROLE_STAFF], true) || (int) $pet['owner_id'] === (int) $user['user_id'];
}

function pet_medical_history(int $petId): array
{
    $records = q_all('SELECT mr.*, v.first_name AS vet_first_name, v.last_name AS vet_last_name
                      FROM medical_records mr JOIN users v ON v.user_id = mr.veterinarian_id
                      WHERE mr.pet_id = ? ORDER BY mr.visit_date DESC, mr.record_id DESC', [$petId]);
    if ($records) {
        $ids = array_column($records, 'record_id');
        $rx = q_all('SELECT record_id, prescription_details FROM prescriptions WHERE record_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY prescription_id', $ids);
        $byRecord = [];
        foreach ($rx as $r) {
            $byRecord[$r['record_id']][] = $r['prescription_details'];
        }
        foreach ($records as &$r) {
            $r['prescriptions'] = $byRecord[$r['record_id']] ?? [];
        }
    }
    return $records;
}

// ---------------- Routes ----------------

route('GET', '/pets', function () {
    require_staff();
    $term = query_param('q');
    $typeId = (int) query_param('type') ?: null;
    $verification = query_param('verification');
    [$rows, $page, $pages, $total] = paginate(pet_list($term, $typeId, $verification));
    return render('pets/index', compact('rows', 'page', 'pages', 'total', 'term', 'typeId', 'verification') + ['title' => 'Pets', 'types' => pet_type_options()]);
});

$petForm = function (?int $id = null) {
    $user = require_staff();
    $pet = $id ? find_pet($id) : null;
    return with_form(
        function () use ($id, $user) {
            validate($_POST, pet_rules());          // check the form before storing any photo
            $photo = save_photo('photo', 'pets');
            $newId = save_pet($_POST, $user, $id, $photo);
            flash('success', $id ? 'Pet details saved.' : 'Pet added.');
            redirect('pets/' . $newId);
        },
        fn($errors, $state) => render('pets/form', [
            'title' => $id ? 'Edit pet' : 'Add pet', 'pet' => $pet, 'errors' => $errors, 'state' => $state,
            'owners' => owner_options(), 'types' => pet_type_options(), 'breeds' => breeds_by_type(),
            'presetOwner' => (int) query_param('owner_id'), 'action' => $id ? url("pets/$id/edit") : url('pets/new'),
            'cancel' => $id ? url("pets/$id") : url('pets'), 'chooseOwner' => true, 'scripts' => ['pet-form'],
        ])
    );
};
route('GET', '/pets/new', fn() => $petForm());
route('POST', '/pets/new', fn() => $petForm());
route('GET', '/pets/{id}/edit', fn($id) => $petForm((int) $id));
route('POST', '/pets/{id}/edit', fn($id) => $petForm((int) $id));

route('GET', '/pets/{id}', function ($id) {
    $user = require_staff();
    $pet = find_pet((int) $id);
    $history = pet_medical_history($pet['pet_id']);
    $appointments = q_all("SELECT a.appointment_id, a.appointment_date, a.appointment_time, s.status_name
                           FROM appointments a JOIN appointment_status s ON s.status_id = a.status_id
                           WHERE a.pet_id = ? ORDER BY a.appointment_date DESC, a.appointment_time DESC LIMIT 10", [$pet['pet_id']]);
    return render('pets/show', compact('pet', 'history', 'appointments', 'user') + ['title' => $pet['pet_name']]);
});

route('POST', '/pets/{id}/verify', function ($id) {
    $user = require_staff();
    try {
        verify_pet((int) $id, $user);
        flash('success', 'Pet details verified.');
    } catch (UserError $e) {
        flash('error', $e->getMessage());
    }
    redirect('pets/' . (int) $id);
});

route('POST', '/pets/{id}/delete', function ($id) {
    require_staff();
    try {
        delete_pet((int) $id);
        flash('success', 'Pet record deleted.');
        redirect('pets');
    } catch (UserError $e) {
        flash('error', $e->getMessage());
        redirect('pets/' . (int) $id);
    }
});

route('GET', '/pets/{id}/photo', function ($id) {
    $user = require_login();
    $pet = q_row('SELECT pet_id, owner_id, photo FROM pets WHERE pet_id = ?', [(int) $id]);
    if (!$pet || !can_view_pet($user, $pet)) {
        abort(404, 'Photo not found.');
    }
    send_photo('pets', $pet['photo']);
});
