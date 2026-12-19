<?php
declare(strict_types=1);

// "Add" for the clinic, the owner's preferred veterinarian, new times the owner approves,
// the clinic's real services, weight and temperature per visit, the clinic's details, and hours per day.

/** A future day the clinic is open on, $ahead days or more from today, optionally a given weekday (1 = Monday). */
function r3_day(int $ahead = 1, ?int $weekday = null): string
{
    $open = clinic_hours()['days'];
    $d = strtotime("+$ahead day");
    while (!in_array((int) date('N', $d), $open, true) || ($weekday !== null && (int) date('N', $d) !== $weekday)) {
        $d = strtotime('+1 day', $d);
    }
    return date('Y-m-d', $d);
}

function r3_world(): array
{
    $staff = make_user(ROLE_STAFF);
    $vet = make_user(ROLE_VET, ['first_name' => 'Maria', 'last_name' => 'Dela Cruz']);
    $vet2 = make_user(ROLE_VET, ['first_name' => 'Jose', 'last_name' => 'Rizal']);
    $owner = make_owner(['first_name' => 'Rosa']);
    $pet = make_pet($owner['user_id'], ['pet_name' => 'Kulot']);
    $svc = make_service(['service_name' => 'Checkup', 'duration' => 30, 'price' => '400.00']);
    return compact('staff', 'vet', 'vet2', 'owner', 'pet', 'svc');
}

function r3_request(array $w, string $date, string $time, array $over = []): int
{
    return save_appointment($over + ['pet_id' => $w['pet']['pet_id'], 'appointment_date' => $date, 'appointment_time' => $time, 'services' => [$w['svc']['service_id']]], $w['owner']);
}

function r3_load_clinic_data(): void
{
    db()->exec(file_get_contents(APP_ROOT . '/database/clinic.sql'));
    settings_all(true);
}

// ---- 2. Preferred veterinarian ----

test('preferred vet: stored as a preference, shown to staff, never assigned by the owner and never narrows the times', function () {
    $w = r3_world();
    $day = r3_day(2);
    // Dr. Rizal is busy at 10:00, but the clinic has another vet free, so 10:00 is still offered.
    $busy = make_pet(make_owner()['user_id']);
    make_appointment($busy, ['appointment_date' => $day, 'appointment_time' => '10:00:00', 'veterinarian_id' => $w['vet2']['user_id']]);
    assert_true(in_array('10:00', available_slots($day, 30), true), '10:00 is free with any vet');
    $id = r3_request($w, $day, '10:00', ['preferred_vet_id' => (string) $w['vet2']['user_id'], 'veterinarian_id' => (string) $w['vet2']['user_id']]);
    $a = find_appointment($id);
    assert_same('pending', $a['status_name']);
    assert_eq((int) $w['vet2']['user_id'], (int) $a['preferred_vet_id'], 'preference kept');
    assert_same(null, $a['veterinarian_id'], 'the owner cannot assign a veterinarian, even by posting one');
    assert_same('Rizal', appointment_requests()[0]['pref_last_name'], 'shown in the waiting block');
    // The clinic can assign someone else.
    change_appointment_status($id, 'confirmed', $w['staff'], (int) $w['vet']['user_id']);
    assert_eq((int) $w['vet']['user_id'], (int) find_appointment($id)['veterinarian_id']);
    // An inactive vet cannot be preferred.
    q("UPDATE users SET status = 'inactive' WHERE user_id = ?", [$w['vet2']['user_id']]);
    assert_throws(UserError::class, fn() => r3_request($w, r3_day(3), '11:00', ['preferred_vet_id' => (string) $w['vet2']['user_id']]), 'preferred_vet_id');
});

// ---- 3. A new time the owner approves ----

test('reschedule by the clinic: the new time is proposed, the old one stands, the new slot is held, the owner is emailed', function () {
    clear_sink();
    $w = r3_world();
    $day = r3_day(2);
    $id = save_appointment(['owner_id' => $w['owner']['user_id'], 'pet_id' => $w['pet']['pet_id'], 'appointment_date' => $day, 'appointment_time' => '09:00',
        'veterinarian_id' => $w['vet']['user_id'], 'status' => 'confirmed', 'services' => [$w['svc']['service_id']]], $w['staff']);
    $later = r3_day(4);
    save_appointment(['owner_id' => $w['owner']['user_id'], 'pet_id' => $w['pet']['pet_id'], 'appointment_date' => $later, 'appointment_time' => '14:00',
        'veterinarian_id' => $w['vet']['user_id'], 'services' => [$w['svc']['service_id']], 'notes' => 'Bring the card'], $w['staff'], $id);
    $a = find_appointment($id);
    assert_same($day, $a['appointment_date'], 'date unchanged until approved');
    assert_same('09:00:00', $a['appointment_time']);
    assert_same($later, $a['proposed_date']);
    assert_same('14:00:00', $a['proposed_time']);
    assert_same('Bring the card', $a['notes'], 'other changes apply at once');
    $mail = end(sink_messages());
    assert_contains('New time proposed for Kulot', $mail['subject']);
    assert_contains('stays on', $mail['body']);
    assert_contains('approve or decline', $mail['body']);
    // The proposed slot is held: with the other vet busy at 14:00 too, nobody else can take it.
    make_appointment(make_pet(make_owner()['user_id']), ['appointment_date' => $later, 'appointment_time' => '14:00:00', 'veterinarian_id' => $w['vet2']['user_id']]);
    assert_false(in_array('14:00', available_slots($later, 30), true), 'held for the owner');
});

test('reschedule: the owner approves (it moves, "moved" email) or declines (it stays); answers are noted; strangers get 404', function () {
    $w = r3_world();
    $book = fn(string $t) => save_appointment(['owner_id' => $w['owner']['user_id'], 'pet_id' => $w['pet']['pet_id'], 'appointment_date' => r3_day(2), 'appointment_time' => $t,
        'veterinarian_id' => $w['vet']['user_id'], 'status' => 'confirmed', 'services' => [$w['svc']['service_id']]], $w['staff']);
    $move = fn(int $id, string $t) => save_appointment(['owner_id' => $w['owner']['user_id'], 'pet_id' => $w['pet']['pet_id'], 'appointment_date' => r3_day(5), 'appointment_time' => $t,
        'veterinarian_id' => $w['vet']['user_id'], 'services' => [$w['svc']['service_id']]], $w['staff'], $id);
    $a = $book('09:00');
    $move($a, '11:00');
    $stranger = make_owner();
    assert_throws(HttpError::class, fn() => answer_proposed_time($a, true, $stranger));
    clear_sink();
    assert_same('approved', answer_proposed_time($a, true, $w['owner']));
    $r = find_appointment($a);
    assert_same(r3_day(5), $r['appointment_date']);
    assert_same('11:00:00', $r['appointment_time']);
    assert_same(null, $r['proposed_date'], 'proposal cleared');
    assert_contains('approved by the owner', $r['notes']);
    assert_contains('Appointment moved', end(sink_messages())['subject']);
    assert_throws(UserError::class, fn() => answer_proposed_time($a, true, $w['owner']), null, 'no new time waiting');

    $b = $book('10:00');
    $move($b, '13:00');
    clear_sink();
    assert_same('declined', answer_proposed_time($b, false, $w['owner']));
    $r = find_appointment($b);
    assert_same(r3_day(2), $r['appointment_date']);
    assert_same('10:00:00', $r['appointment_time']);
    assert_same(null, $r['proposed_date']);
    assert_contains('declined by the owner', $r['notes']);
    assert_eq(0, count(sink_messages()), 'no email for the owner\'s own answer');
});

test('reschedule: withdrawing or cancelling clears the proposal; other changes must still fit the current time', function () {
    $w = r3_world();
    $id = save_appointment(['owner_id' => $w['owner']['user_id'], 'pet_id' => $w['pet']['pet_id'], 'appointment_date' => r3_day(2), 'appointment_time' => '09:00',
        'veterinarian_id' => $w['vet']['user_id'], 'status' => 'confirmed', 'services' => [$w['svc']['service_id']]], $w['staff']);
    $in = ['owner_id' => $w['owner']['user_id'], 'pet_id' => $w['pet']['pet_id'], 'appointment_date' => r3_day(5), 'appointment_time' => '15:00',
        'veterinarian_id' => $w['vet']['user_id'], 'services' => [$w['svc']['service_id']]];
    save_appointment($in, $w['staff'], $id);
    withdraw_proposed_time($id, $w['staff']);
    assert_same(null, find_appointment($id)['proposed_date']);
    assert_contains('withdrawn', find_appointment($id)['notes']);
    save_appointment($in, $w['staff'], $id);
    change_appointment_status($id, 'cancelled', $w['staff']);
    assert_same(null, find_appointment($id)['proposed_date'], 'cleared on cancel');
    // Changing the vet along with the time: the vet must also be free at the current time, which still stands.
    $c = save_appointment(['owner_id' => $w['owner']['user_id'], 'pet_id' => $w['pet']['pet_id'], 'appointment_date' => r3_day(2), 'appointment_time' => '11:00',
        'veterinarian_id' => $w['vet']['user_id'], 'status' => 'confirmed', 'services' => [$w['svc']['service_id']]], $w['staff']);
    make_appointment(make_pet(make_owner()['user_id']), ['appointment_date' => r3_day(2), 'appointment_time' => '11:00:00', 'veterinarian_id' => $w['vet2']['user_id']]);
    $e = assert_throws(UserError::class, fn() => save_appointment(['veterinarian_id' => $w['vet2']['user_id']] + $in, $w['staff'], $c), 'veterinarian_id');
    assert_contains('stays at', $e->fieldErrors['veterinarian_id']);
});

test('HTTP: staff see the proposal and can withdraw it; the owner approves in the portal; the staff screens say "Add"', function () {
    reset_test_db('paws_e2e');
    $w = on_e2e_db(function () {
        $w = r3_world();
        $w['id'] = save_appointment(['owner_id' => $w['owner']['user_id'], 'pet_id' => $w['pet']['pet_id'], 'appointment_date' => r3_day(2), 'appointment_time' => '09:00',
            'veterinarian_id' => $w['vet']['user_id'], 'status' => 'confirmed', 'services' => [$w['svc']['service_id']]], $w['staff']);
        return $w;
    });
    $s = (new TestClient())->login($w['staff']['email']);
    foreach (['dashboard', 'appointments', 'pets/' . $w['pet']['pet_id']] as $p) {
        $s->get($p);
        assert_contains('Add appointment', $s->body, $p);
        assert_not_contains('Book appointment', $s->body, $p);
    }
    $s->get('appointments/new');
    assert_contains('<h1>Add appointment</h1>', $s->body);
    $s->get("appointments/{$w['id']}/edit");
    $s->post("appointments/{$w['id']}/edit", ['owner_id' => $w['owner']['user_id'], 'pet_id' => $w['pet']['pet_id'], 'appointment_date' => on_e2e_db(fn() => r3_day(4)),
        'appointment_time' => '14:00', 'veterinarian_id' => $w['vet']['user_id'], 'services' => [$w['svc']['service_id']], 'notes' => '']);
    assert_eq(303, $s->status, 'saved');
    $s->get("appointments/{$w['id']}");
    assert_contains('New time sent to the owner to approve', $s->body);
    assert_contains('New time proposed:', $s->body);
    assert_contains('Withdraw the new time', $s->body);

    $o = (new TestClient())->login($w['owner']['email']);
    $o->get('portal/appointments/new');
    assert_contains('Request an appointment', $o->body, 'the owner\'s wording is unchanged');
    assert_not_contains('Add appointment', $o->body, '"Add" is for the clinic only');
    assert_contains('Preferred veterinarian', $o->body);
    $o->get('portal/appointments');
    assert_contains('The clinic would like to move this to', $o->body);
    assert_contains('Approve new time', $o->body);
    $o->post("portal/appointments/{$w['id']}/proposal", ['answer' => 'approve']);
    $o->get('portal/appointments');
    assert_contains('New time approved', $o->body);
    assert_same('14:00:00', on_e2e_db(fn() => find_appointment($w['id'])['appointment_time']));
    $other = (new TestClient())->login(on_e2e_db(fn() => make_owner())['email']);
    $other->get('portal/profile');   // a page with a form, for this session's token
    $other->post("portal/appointments/{$w['id']}/proposal", ['answer' => 'decline']);
    assert_eq(404, $other->status, 'another owner cannot answer');
});

// ---- 4. The clinic's services ----

test('clinic data: the flyer\'s 14 services with placeholder prices; Confinement not offered yet; sample services retired; safe to run twice', function () {
    make_service(['service_name' => 'Wellness check-up']);
    make_service(['service_name' => 'Vaccine visit']);
    r3_load_clinic_data();
    r3_load_clinic_data();
    $names = array_column(q_all("SELECT service_name FROM services WHERE status = 'active'"), 'service_name');
    foreach (['CBC Check', 'Blood Chemistry', 'Dental Prophylaxis', 'Rapid Tests', 'Pet Wellness Check', 'Vaccination', 'Deworming', 'Nutrition consultation',
              'Surgery', 'Dog and Cat grooming', 'Home service/House Call', 'Pet pick up and drop off for vaccination & grooming', 'Veterinary Certificate Issuance'] as $n) {
        assert_true(in_array($n, $names, true), "offered: $n");
    }
    assert_eq(13, count($names), 'only the flyer\'s services are offered');
    assert_same('inactive', q_value("SELECT status FROM services WHERE service_name = 'Confinement'"), 'Confinement: soon');
    assert_eq(14, (int) q_value("SELECT COUNT(*) FROM services WHERE service_name NOT IN ('Wellness check-up', 'Vaccine visit')"), 'no duplicates after two runs');
    assert_eq(0, (int) q_value("SELECT COUNT(*) FROM services WHERE service_name LIKE '%food%' OR service_name LIKE 'Wellness product%'"), 'products and foods are not services');
    assert_eq(2, (int) q_value("SELECT COUNT(*) FROM medication_categories WHERE category_name IN ('Wellness products', 'Pet foods')"), 'they have item categories');
    // A price the clinic edits is not overwritten by a later run.
    q("UPDATE services SET price = 999.00 WHERE service_name = 'Deworming'");
    r3_load_clinic_data();
    assert_same('999.00', q_value("SELECT price FROM services WHERE service_name = 'Deworming'"));
});

// ---- 5. Weight and temperature ----

test('visit records: weight and temperature are saved, optional and checked for sense', function () {
    $w = r3_world();
    $in = ['pet_id' => $w['pet']['pet_id'], 'veterinarian_id' => $w['vet']['user_id'], 'visit_date' => date('Y-m-d'), 'record_type' => 'checkup',
           'symptoms' => 'Limping', 'status' => 'completed'];
    $id = save_medical_record($in + ['weight_kg' => '12.4', 'temperature_c' => '38.6']);
    $r = find_medical_record($id);
    assert_same('12.40', $r['weight_kg']);
    assert_same('38.6', $r['temperature_c']);
    assert_same('12.4 kg', fmt_weight($r['weight_kg']));
    assert_same('38.6 °C', fmt_temp($r['temperature_c']));
    $none = find_medical_record(save_medical_record($in));
    assert_same(null, $none['weight_kg'], 'optional');
    assert_same('—', fmt_weight($none['weight_kg']));
    assert_throws(UserError::class, fn() => save_medical_record($in + ['temperature_c' => '386']), 'temperature_c');
    assert_throws(UserError::class, fn() => save_medical_record($in + ['weight_kg' => '0']), 'weight_kg');
    assert_throws(UserError::class, fn() => save_medical_record($in + ['weight_kg' => 'heavy']), 'weight_kg');
});

test('HTTP: the pet page lists visits as one table: Date, Weight, Temp, Concerns, Working diagnosis, Prescribed action, Remarks', function () {
    reset_test_db('paws_e2e');
    $w = on_e2e_db(function () {
        $w = r3_world();
        save_medical_record(['pet_id' => $w['pet']['pet_id'], 'veterinarian_id' => $w['vet']['user_id'], 'visit_date' => date('Y-m-d'), 'record_type' => 'checkup',
            'symptoms' => 'Scratching ears', 'diagnosis' => 'Otitis', 'treatment' => 'Ear cleaning', 'notes' => 'Recheck in 2 weeks', 'status' => 'completed',
            'weight_kg' => '8.25', 'temperature_c' => '39.1', 'prescriptions' => ['Ear drops, twice a day']]);
        return $w;
    });
    $c = (new TestClient())->login($w['staff']['email']);
    $c->get('pets/' . $w['pet']['pet_id']);
    $heads = '<th>Date</th><th class="num text-end text-nowrap">Weight</th><th class="num text-end text-nowrap">Temp</th><th>Concerns / symptoms</th><th>Working diagnosis</th><th>Prescribed action</th><th>Remarks</th>';
    assert_contains($heads, $c->body);
    foreach (['8.25 kg', '39.1 °C', 'Scratching ears', 'Otitis', 'Ear cleaning', 'Ear drops, twice a day', 'Recheck in 2 weeks'] as $t) {
        assert_contains(e($t), $c->body, $t);
    }
});

// ---- 6 and 7. Clinic details and hours ----

test('hours: weekdays 9–6, Saturday 8–7, Sunday closed; times are offered only inside each day\'s hours', function () {
    make_user(ROLE_VET);
    save_setting('opening_time', '09:00');
    save_setting('closing_time', '18:00');
    save_setting('hours_6', '08:00-19:00');
    $mon = r3_day(1, 1);
    $sat = r3_day(1, 6);
    $mondaySlots = available_slots($mon, 30);
    assert_same('09:00', $mondaySlots[0]);
    assert_same('17:30', end($mondaySlots), 'last 30-minute visit ends at 6 PM');
    $saturdaySlots = available_slots($sat, 30);
    assert_same('08:00', $saturdaySlots[0]);
    assert_same('18:30', end($saturdaySlots), 'Saturday runs to 7 PM');
    assert_eq([], available_slots(date('Y-m-d', strtotime('next sunday')), 30), 'Sunday closed for booking (still, after it left the hours line)');
    assert_contains('On Mondays the clinic is open from 9:00 AM to 6:00 PM', (string) slot_problem($mon, 8 * 60, 30, null, null));
    assert_same('Mon–Fri 9 AM–6 PM · Sat 8 AM–7 PM', hours_summary(), 'closed days left out of the words');
});

test('clinic settings: a day can have its own hours; both empty uses the usual hours; half-filled or too short is refused', function () {
    $base = ['clinic_name' => 'Paws', 'opening_time' => '09:00', 'closing_time' => '18:00', 'appointment_duration' => '30', 'open_days' => ['1', '2', '3', '4', '5', '6']];
    save_clinic_settings($base + ['day_open_6' => '08:00', 'day_close_6' => '19:00']);
    assert_same('08:00-19:00', setting('hours_6'));
    assert_eq(['open' => 480, 'close' => 1140], clinic_hours()['by_day'][6]);
    assert_eq(['open' => 540, 'close' => 1080], clinic_hours()['by_day'][2], 'Tuesday uses the usual hours');
    assert_throws(UserError::class, fn() => save_clinic_settings($base + ['day_open_6' => '08:00']), 'day_close_6');
    assert_throws(UserError::class, fn() => save_clinic_settings($base + ['day_open_6' => '08:00', 'day_close_6' => '08:15']), 'day_close_6');
    save_clinic_settings($base);
    assert_same('', setting('hours_6'), 'cleared: back to the usual hours');
    assert_eq(['open' => 540, 'close' => 1080], clinic_hours()['by_day'][6]);
});

test('HTTP: the public page shows the clinic\'s address, phone and hours from settings', function () {
    reset_test_db('paws_e2e');
    on_e2e_db(fn() => r3_load_clinic_data());
    $c = (new TestClient())->get('login');
    assert_contains('Door 4 SG Bldg, NLSA Rd, San Isidro, General Santos City', $c->body);
    assert_contains('href="tel:09064747757"', $c->body);
    assert_contains('Mon–Fri 9 AM–6 PM · Sat 8 AM–7 PM<', $c->body);
    assert_false(str_contains($c->body, 'Sun closed'), 'closed days are not listed');
});

test('clinic identity: name, kind of practice and city come from Settings', function () {
    save_setting('clinic_name', 'Paws, Beaks & Hooves Veterinary Services');
    save_setting('clinic_address', 'Door 4 SG Bldg, NLSA Rd, San Isidro, General Santos City');
    assert_eq(['name' => 'Paws, Beaks & Hooves', 'kind' => 'Veterinary Services', 'city' => 'General Santos City'], clinic_identity());
    save_setting('clinic_name', 'Happy Tails');
    save_setting('clinic_address', '');
    assert_eq(['name' => 'Happy Tails', 'kind' => '', 'city' => ''], clinic_identity(), 'a name with no practice ending is all name');
    assert_same('Paws, Beaks &amp;&nbsp;Hooves', clinic_name_html('Paws, Beaks & Hooves'), '"&" never ends a line');
});

test('HTTP: the public hero is the clinic name from Settings, once; no tagline or sentence', function () {
    reset_test_db('paws_e2e');
    on_e2e_db(function () {
        r3_load_clinic_data();
        save_setting('clinic_name', 'Paws, Beaks & Hooves Veterinary Services');
    });
    $c = (new TestClient())->get('login');
    assert_contains('<h2 class="public-name">Paws, Beaks &amp;&nbsp;Hooves</h2>', $c->body);
    assert_contains('<p class="public-name-sub">Veterinary Services · General Santos City</p>', $c->body);
    assert_false(str_contains($c->body, 'medical records and billing'), 'the tagline is gone');
    assert_false(str_contains($c->body, 'Pet owners can book visits'), 'the supporting sentence is gone');
    assert_false(str_contains($c->body, '<h2>Appointments'), 'the feature list is no longer the headline');
});
