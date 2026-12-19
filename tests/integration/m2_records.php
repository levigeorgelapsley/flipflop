<?php
declare(strict_types=1);

// Module 2, integration: records saved to MySQL, duplicate prevention, delete rules, and access over HTTP.

function m2_owner_input(array $over = []): array
{
    return $over + ['first_name' => 'Carlo', 'last_name' => 'Reyes', 'email' => 'carlo.' . bin2hex(random_bytes(3)) . '@example.test', 'contact_number' => '0917 555 0101', 'city' => 'General Santos City'];
}

// ---- Owners ----

test('owners: adding an owner creates a user with the owner role and no password', function () {
    $id = save_owner(m2_owner_input());
    $u = q_row('SELECT role, password, status, username FROM users WHERE user_id = ?', [$id]);
    assert_same('owner', $u['role']);
    assert_same(null, $u['password']);
    assert_same('active', $u['status']);
    assert_true($u['username'] !== '', 'username generated');
});

test('owners: the same email cannot be used twice', function () {
    save_owner(m2_owner_input(['email' => 'dup@example.test']));
    assert_throws(UserError::class, fn() => save_owner(m2_owner_input(['email' => 'DUP@example.test'])), 'email');
});

test('owners: editing keeps the same email without a duplicate error', function () {
    $id = save_owner(m2_owner_input(['email' => 'keep@example.test']));
    save_owner(m2_owner_input(['email' => 'keep@example.test', 'first_name' => 'Carlos']), $id);
    assert_same('Carlos', q_value('SELECT first_name FROM users WHERE user_id = ?', [$id]));
});

test('owners: search finds by pet name, partial name and misspelling', function () {
    $id = save_owner(m2_owner_input(['first_name' => 'Rosalinda', 'last_name' => 'Villanueva']));
    make_pet($id, ['pet_name' => 'Kulot']);
    save_owner(m2_owner_input(['first_name' => 'Ben', 'last_name' => 'Tan']));
    foreach (['kulot', 'rosa', 'Vilanueva', 'villanueva rosalinda'] as $term) {
        $names = array_column(owner_list($term), 'last_name');
        assert_true(in_array('Villanueva', $names, true), "\"$term\" finds Villanueva");
        assert_false(in_array('Tan', $names, true), "\"$term\" does not return Tan");
    }
});

test('owners: an owner with pets cannot be deleted; one without can', function () {
    $keep = save_owner(m2_owner_input());
    make_pet($keep);
    assert_throws(UserError::class, fn() => delete_owner($keep), null, '1 pets');
    $gone = save_owner(m2_owner_input());
    delete_owner($gone);
    assert_same(null, q_value('SELECT user_id FROM users WHERE user_id = ?', [$gone]));
});

// ---- Pets ----

test('pets: staff-added pets are verified by that staff member', function () {
    $staff = make_user(ROLE_STAFF);
    $owner = make_owner();
    $id = save_pet(['owner_id' => $owner['user_id'], 'pet_name' => 'Bantay', 'pet_type_id' => pet_type_id('Dog'), 'gender' => 'male', 'breed' => 'aspin'], $staff);
    $p = q_row('SELECT verification_status, verified_by, owner_id FROM pets WHERE pet_id = ?', [$id]);
    assert_same('verified', $p['verification_status']);
    assert_eq($staff['user_id'], $p['verified_by'], 'verified by');
});

test('pets: owner-added pets are unverified and always belong to that owner', function () {
    $owner = make_owner();
    $other = make_owner();
    $id = save_pet(['owner_id' => $other['user_id'], 'pet_name' => 'Ming', 'pet_type_id' => pet_type_id('Cat'), 'gender' => 'female'], $owner);
    $p = q_row('SELECT verification_status, verified_by, owner_id FROM pets WHERE pet_id = ?', [$id]);
    assert_same('unverified', $p['verification_status']);
    assert_same(null, $p['verified_by']);
    assert_eq($owner['user_id'], $p['owner_id'], 'owner cannot register a pet to someone else');
});

test('pets: owners cannot edit another owner\'s pet', function () {
    $a = make_owner();
    $b = make_owner();
    $pet = make_pet($b['user_id'], ['pet_name' => 'Choco']);
    save_pet(['pet_name' => 'Hacked', 'pet_type_id' => pet_type_id('Dog'), 'gender' => 'male'], $a, $pet['pet_id']);
    assert_same('Choco', q_value('SELECT pet_name FROM pets WHERE pet_id = ?', [$pet['pet_id']]), 'name unchanged');
});

test('pets: the same owner cannot register two dogs with the same name', function () {
    $staff = make_user(ROLE_STAFF);
    $owner = make_owner();
    $in = ['owner_id' => $owner['user_id'], 'pet_name' => 'Bantay', 'pet_type_id' => pet_type_id('Dog'), 'gender' => 'male'];
    save_pet($in, $staff);
    assert_throws(UserError::class, fn() => save_pet(['pet_name' => 'bantay'] + $in, $staff), 'pet_name', 'already has a dog named');
    save_pet(['pet_type_id' => pet_type_id('Cat')] + $in, $staff);   // a cat called Bantay is a different pet
    assert_eq(2, q_value('SELECT COUNT(*) FROM pets WHERE owner_id = ?', [$owner['user_id']]), 'pets');
});

test('pets: breeds are reused whatever the capitalisation', function () {
    $a = resolve_breed(pet_type_id('Dog'), 'shih tzu');
    $b = resolve_breed(pet_type_id('Dog'), 'Shih Tzu');
    assert_same($a, $b);
    assert_same('Shih Tzu', q_value('SELECT breed_name FROM breeds WHERE breed_id = ?', [$a]));
    assert_true(resolve_breed(pet_type_id('Cat'), 'Shih Tzu') !== $a, 'breeds are per animal type');
    assert_same(null, resolve_breed(pet_type_id('Dog'), '  '));
});

test('pets: staff verify an owner-added pet once', function () {
    $owner = make_owner();
    $staff = make_user(ROLE_STAFF);
    $id = save_pet(['pet_name' => 'Ming', 'pet_type_id' => pet_type_id('Cat'), 'gender' => 'female'], $owner);
    verify_pet($id, $staff);
    assert_same('verified', q_value('SELECT verification_status FROM pets WHERE pet_id = ?', [$id]));
    assert_throws(UserError::class, fn() => verify_pet($id, $staff), null, 'already verified');
});

test('pets: a pet with medical records cannot be deleted', function () {
    $vet = make_user(ROLE_VET);
    $pet = make_pet(make_owner()['user_id']);
    save_medical_record(['pet_id' => $pet['pet_id'], 'veterinarian_id' => $vet['user_id'], 'visit_date' => date('Y-m-d'), 'record_type' => 'checkup', 'symptoms' => 'Limping', 'status' => 'completed']);
    assert_throws(UserError::class, fn() => delete_pet($pet['pet_id']), null, 'medical records');
});

test('pets: search by owner phone and misspelled pet name', function () {
    $o = make_owner(['contact_number' => '0999 888 7777']);
    make_pet($o['user_id'], ['pet_name' => 'Princess']);
    assert_eq(1, count(pet_list('0999 888')), 'by phone');
    assert_eq(1, count(pet_list('prinses')), 'misspelled');
    assert_eq(0, count(pet_list('zzz')), 'no match');
    assert_eq(1, count(pet_list('', pet_type_id('Dog'))), 'by type');
    assert_eq(0, count(pet_list('', pet_type_id('Cat'))), 'other type');
});

// ---- Services ----

test('services: saved with category and supplies; category reused by name', function () {
    $vaccine = make_medication(['medication_name' => '5-in-1 vaccine']);
    $syringe = make_medication(['medication_name' => 'Syringe 3ml']);
    $id = save_service(['service_name' => 'Puppy vaccination', 'category' => 'Vaccination', 'price' => '850', 'duration' => '20', 'status' => 'active',
        'item_med' => [$vaccine['medication_id'], $syringe['medication_id'], ''], 'item_qty' => ['1', '2', '']]);
    $id2 = save_service(['service_name' => 'Kitten vaccination', 'category' => 'vaccination', 'price' => '800', 'duration' => '20', 'status' => 'active']);
    $s = find_service($id);
    assert_same('850.00', $s['price']);
    assert_eq(2, count($s['items']), 'supplies');
    assert_eq(['5-in-1 vaccine' => 1, 'Syringe 3ml' => 2], array_column($s['items'], 'quantity', 'medication_name'), 'quantities');
    assert_eq($s['category_id'], find_service($id2)['category_id'], 'same category');
});

test('services: editing replaces the supply list', function () {
    $a = make_medication();
    $b = make_medication();
    $in = ['service_name' => 'Wound care', 'category' => 'Treatment', 'price' => '400', 'duration' => '30', 'status' => 'active'];
    $id = save_service($in + ['item_med' => [$a['medication_id']], 'item_qty' => ['1']]);
    save_service($in + ['item_med' => [$b['medication_id']], 'item_qty' => ['3']], $id);
    assert_eq([$b['medication_id'] => 3], array_column(find_service($id)['items'], 'quantity', 'medication_id'), 'supplies after edit');
});

test('services: duplicate names, the same supply twice and zero quantities are refused', function () {
    $m = make_medication();
    $in = ['service_name' => 'Deworming', 'category' => 'Treatment', 'price' => '300', 'duration' => '15', 'status' => 'active'];
    save_service($in);
    assert_throws(UserError::class, fn() => save_service($in), 'service_name');
    assert_throws(UserError::class, fn() => save_service(['service_name' => 'X'] + $in + ['item_med' => [$m['medication_id'], $m['medication_id']], 'item_qty' => ['1', '1']]), 'item_med', 'listed twice');
    assert_throws(UserError::class, fn() => save_service(['service_name' => 'Y'] + $in + ['item_med' => [$m['medication_id']], 'item_qty' => ['0']]), 'item_qty');
    assert_eq(1, q_value('SELECT COUNT(*) FROM services'), 'nothing extra saved');
});

test('services: a service already booked cannot be deleted', function () {
    $svc = make_service();
    $appt = make_appointment(make_pet(make_owner()['user_id']));
    insert('appointment_services', ['appointment_id' => $appt['appointment_id'], 'service_id' => $svc['service_id']]);
    assert_throws(UserError::class, fn() => delete_service($svc['service_id']), null, 'Not offered');
    $free = make_service();
    delete_service($free['service_id']);
    assert_same(null, q_value('SELECT 1 FROM services WHERE service_id = ?', [$free['service_id']]));
});

// ---- Medications ----

test('medications: opening stock becomes a batch and is logged as a stock addition', function () {
    $staff = make_user(ROLE_STAFF);
    $id = save_medication(['medication_name' => 'Doxycycline 100mg', 'category' => 'Antibiotics', 'unit_of_measure' => 'tablet', 'unit_price' => '25',
        'reorder_level' => '20', 'status' => 'active', 'initial_stock' => '100', 'unit_cost' => '12.5', 'expiry_date' => date('Y-m-d', strtotime('+1 year')), 'storage_location' => 'Cabinet B'], $staff);
    $batch = q_row('SELECT * FROM inventory WHERE medication_id = ?', [$id]);
    assert_eq(100, $batch['stock_quantity'], 'stock');
    assert_eq(20, $batch['reorder_level'], 'reorder level');
    $tx = q_row('SELECT * FROM inventory_transactions WHERE inventory_id = ?', [$batch['inventory_id']]);
    assert_same('addition', $tx['transaction_type']);
    assert_eq([0, 100, 100], [$tx['previous_quantity'], $tx['quantity_change'], $tx['new_quantity']], 'transaction numbers');
    assert_eq($staff['user_id'], $tx['user_id'], 'who added it');
});

test('medications: expired opening stock is refused and nothing is saved', function () {
    $staff = make_user(ROLE_STAFF);
    assert_throws(UserError::class, fn() => save_medication(['medication_name' => 'Old vaccine', 'category' => 'Vaccines', 'unit_of_measure' => 'vial', 'unit_price' => '100',
        'reorder_level' => '5', 'status' => 'active', 'initial_stock' => '10', 'expiry_date' => date('Y-m-d', strtotime('-1 day'))], $staff), 'expiry_date');
    assert_eq(0, q_value('SELECT COUNT(*) FROM medications'), 'medications');
});

test('medications: editing changes the reorder level on every batch', function () {
    $staff = make_user(ROLE_STAFF);
    $m = make_medication(['medication_name' => 'Gauze'], 50, null, 5);
    insert('inventory', ['medication_id' => $m['medication_id'], 'batch_number' => 'B2', 'stock_quantity' => 5, 'reorder_level' => 5]);
    save_medication(['medication_name' => 'Gauze', 'category' => 'Supplies', 'unit_of_measure' => 'pack', 'unit_price' => '30', 'reorder_level' => '12', 'status' => 'active'], $staff, $m['medication_id']);
    assert_eq([12, 12], array_map('intval', array_column(q_all('SELECT reorder_level FROM inventory WHERE medication_id = ?', [$m['medication_id']]), 'reorder_level')), 'reorder levels');
});

test('medications: items with stock history cannot be deleted; a fresh one can', function () {
    $staff = make_user(ROLE_STAFF);
    $id = save_medication(['medication_name' => 'Cotton', 'category' => 'Supplies', 'unit_of_measure' => 'pack', 'unit_price' => '10', 'reorder_level' => '2', 'status' => 'active', 'initial_stock' => '5'], $staff);
    assert_throws(UserError::class, fn() => delete_medication($id), null, 'No longer used');
    $fresh = save_medication(['medication_name' => 'Unused', 'category' => 'Supplies', 'unit_of_measure' => 'pc', 'unit_price' => '10', 'reorder_level' => '2', 'status' => 'active', 'initial_stock' => '0'], $staff);
    delete_medication($fresh);
    assert_same(null, q_value('SELECT 1 FROM medications WHERE medication_id = ?', [$fresh]));
});

test('medications: low-stock filter and search', function () {
    make_medication(['medication_name' => 'Ivermectin'], 2, null, 5);
    make_medication(['medication_name' => 'Cefalexin'], 80, null, 5);
    assert_eq(['Ivermectin'], array_column(medication_list('', 'low'), 'medication_name'), 'low stock');
    assert_eq(['Cefalexin'], array_column(medication_list('cefalexn'), 'medication_name'), 'misspelled search');
});

// ---- Medical records ----

test('medical records: saved with prescriptions; editing replaces them', function () {
    $vet = make_user(ROLE_VET);
    $pet = make_pet(make_owner()['user_id']);
    $in = ['pet_id' => $pet['pet_id'], 'veterinarian_id' => $vet['user_id'], 'visit_date' => date('Y-m-d'), 'record_type' => 'treatment',
        'symptoms' => 'Itchy skin', 'diagnosis' => 'Flea allergy dermatitis', 'treatment' => 'Medicated bath', 'status' => 'follow-up',
        'prescriptions' => ['Cetirizine 5 mg once a day for 7 days', '', 'Flea spray weekly']];
    $id = save_medical_record($in);
    assert_eq(2, count(find_medical_record($id)['prescriptions']), 'prescriptions');
    save_medical_record(['prescriptions' => ['Cetirizine 5 mg once a day for 14 days']] + $in, $id);
    assert_same(['Cetirizine 5 mg once a day for 14 days'], find_medical_record($id)['prescriptions']);
    $hist = pet_medical_history($pet['pet_id']);
    assert_same('Flea allergy dermatitis', $hist[0]['diagnosis']);
    assert_same(['Cetirizine 5 mg once a day for 14 days'], $hist[0]['prescriptions']);
});

test('medical records: only a veterinarian can be the attending vet; visit date not in the future', function () {
    $staff = make_user(ROLE_STAFF);
    $vet = make_user(ROLE_VET);
    $pet = make_pet(make_owner()['user_id']);
    $in = ['pet_id' => $pet['pet_id'], 'veterinarian_id' => $staff['user_id'], 'visit_date' => date('Y-m-d'), 'record_type' => 'checkup', 'symptoms' => 'Annual check', 'status' => 'completed'];
    assert_throws(UserError::class, fn() => save_medical_record($in), 'veterinarian_id');
    assert_throws(UserError::class, fn() => save_medical_record(['veterinarian_id' => $vet['user_id'], 'visit_date' => date('Y-m-d', strtotime('+1 day'))] + $in), 'visit_date');
});

// ---- Through Apache ----

test('HTTP: clinic staff can read medical records but not write them', function () {
    [$staff, $vet] = on_e2e_db(fn() => [make_user(ROLE_STAFF), make_user(ROLE_VET)]);
    $c = (new TestClient())->login($staff['email']);
    $c->get('medical-records');
    assert_eq(200, $c->status, 'list');
    $c->get('medical-records/new');
    assert_eq(403, $c->status, 'staff open the form');
    $c->post('medical-records/new', ['pet_id' => '1', 'symptoms' => 'x']);
    assert_eq(403, $c->status, 'staff post the form');
    $v = (new TestClient())->login($vet['email']);
    $v->get('medical-records/new');
    assert_eq(200, $v->status, 'vet opens the form');
});

test('HTTP: pet owners cannot open any staff records page', function () {
    $o = on_e2e_db(fn() => make_owner(['password' => password_hash(TEST_PASSWORD, PASSWORD_DEFAULT)]));
    $c = (new TestClient())->login($o['email']);
    foreach (['owners', 'pets', 'services', 'medications', 'medical-records', 'owners/new', 'pets/new'] as $path) {
        $c->get($path);
        assert_eq(403, $c->status, $path);
    }
});

test('HTTP: an owner cannot see another owner\'s pet photo', function () {
    [$a, $petB] = on_e2e_db(function () {
        $a = make_owner(['password' => password_hash(TEST_PASSWORD, PASSWORD_DEFAULT)]);
        $b = make_owner();
        return [$a, make_pet($b['user_id'], ['photo' => str_repeat('a', 32) . '.jpg'])];
    });
    $c = (new TestClient())->login($a['email']);
    $c->get('pets/' . $petB['pet_id'] . '/photo');
    assert_eq(404, $c->status, 'photo status');
});

test('HTTP: adding an owner through the form saves it and shows the page', function () {
    $staff = on_e2e_db(fn() => make_user(ROLE_STAFF));
    $c = (new TestClient())->login($staff['email']);
    $c->get('owners/new');
    $c->post('owners/new', m2_owner_input(['first_name' => 'Imelda', 'last_name' => '<i>Santos</i>', 'email' => 'imelda@example.test']));
    assert_eq(303, $c->status, 'redirect after save');
    $c->get(parse_url($c->location(), PHP_URL_PATH) ? substr(parse_url($c->location(), PHP_URL_PATH), strlen('/paws-e2e/')) : '');
    assert_contains('Owner added', $c->body);
    assert_contains('&lt;i&gt;Santos&lt;/i&gt;', $c->body, 'name escaped');
    assert_eq(1, on_e2e_db(fn() => q_value("SELECT COUNT(*) FROM users WHERE email = 'imelda@example.test'")), 'saved once');
});

test('HTTP: a form error keeps what was typed and marks the field', function () {
    $staff = on_e2e_db(fn() => make_user(ROLE_STAFF));
    $c = (new TestClient())->login($staff['email']);
    $c->get('owners/new');
    $c->post('owners/new', m2_owner_input(['first_name' => 'Juana', 'contact_number' => 'not a number']));
    assert_eq(422, $c->status, 'status');
    assert_contains('value="Juana"', $c->body, 'typed name kept');
    assert_contains('Enter a phone number using digits', $c->body);
    assert_contains('aria-invalid="true"', $c->body, 'field marked');
});

test('HTTP: uploading a file that is not an image is refused', function () {
    [$staff, $owner, $typeId] = on_e2e_db(fn() => [make_user(ROLE_STAFF), make_owner(), (string) q_value('SELECT MIN(pet_type_id) FROM pet_types')]);   // not a fixed id: a reset keeps the id counter
    $c = (new TestClient())->login($staff['email']);
    $c->get('pets/new');
    $token = $c->csrf();
    $tmp = tempnam(sys_get_temp_dir(), 'up');
    file_put_contents($tmp, '<?php echo "not an image"; ?>');
    $ch = curl_init($c->base . '/pets/new');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Cookie: ' . $c->cookieHeader()],
        CURLOPT_POSTFIELDS => ['_csrf' => $token, 'owner_id' => $owner['user_id'], 'pet_name' => 'Upload', 'pet_type_id' => $typeId, 'gender' => 'male', 'photo' => new CURLFile($tmp, 'image/jpeg', 'evil.jpg')]]);
    $body = (string) curl_exec($ch);
    unlink($tmp);
    assert_contains('not a JPG, PNG or WebP image', $body);
    assert_eq(0, on_e2e_db(fn() => q_value("SELECT COUNT(*) FROM pets WHERE pet_name = 'Upload'")), 'pet not saved');
});
