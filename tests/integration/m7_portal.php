<?php
declare(strict_types=1);

// Module 7, integration: registration (Table 27), confirming and claiming accounts, the portal's own-data-only rule,
// owner bookings and cancellations (Table 28), records and bills (Table 29), and My account.

function m7_reg(array $over = []): array
{
    return $over + ['first_name' => 'Liza', 'last_name' => 'Moreno', 'email' => 'liza.' . bin2hex(random_bytes(3)) . '@example.test',
        'contact_number' => '0917 555 0101', 'password' => 'kulot2026', 'password_confirm' => 'kulot2026'];
}

/** The link in the last email to $to. */
function m7_link(string $to, string $path): string
{
    $body = (string) q_value('SELECT message FROM email_logs WHERE recipient_email = ? ORDER BY email_log_id DESC LIMIT 1', [$to]);
    if (!preg_match('#' . preg_quote($path, '#') . '/([A-Za-z0-9_\-\.]+)#', $body, $m)) {
        fail("No $path link in the last email to $to:\n$body");
    }
    return $m[1];
}

// ---- Registration ----

test('register: a new owner is pending, with a hashed password, and gets a confirmation link', function () {
    clear_sink();
    $in = m7_reg(['email' => 'Liza.New@Example.test']);
    assert_same('created', register_owner($in, '10.0.0.1'));
    $u = q_row('SELECT * FROM users WHERE email = ?', ['liza.new@example.test']);
    assert_same('owner', $u['role']);
    assert_same('pending', $u['status']);
    assert_true(password_verify('kulot2026', $u['password']), 'password hashed');
    assert_false(str_contains($u['password'], 'kulot2026'), 'not stored in plain text');
    $mail = sink_messages();
    assert_eq(1, count($mail), 'emails');
    assert_contains('Confirm your email', $mail[0]['subject']);
    assert_contains('/verify/', $mail[0]['body']);
    assert_throws(UserError::class, fn() => attempt_login('liza.new@example.test', 'kulot2026', '10.0.0.1'), null, 'Confirm your email address first');
});

test('register: required fields, email format, phone and password rules give field errors', function () {
    $e = assert_throws(UserError::class, fn() => register_owner(['email' => 'not-an-email', 'contact_number' => 'abc', 'password' => 'short'], '10.0.0.2'));
    foreach (['first_name', 'last_name', 'email', 'contact_number', 'password'] as $f) {
        assert_true(isset($e->fieldErrors[$f]), "error for $f");
    }
    assert_throws(UserError::class, fn() => register_owner(m7_reg(['password_confirm' => 'other2026']), '10.0.0.2'), 'password_confirm');
    assert_eq(0, (int) q_value("SELECT COUNT(*) FROM users WHERE first_name = 'Liza'"), 'nothing saved');
});

test('register: an email already registered gets no second account, only a reminder email', function () {
    $o = make_owner(['email' => 'taken@example.test']);
    clear_sink();
    assert_same('exists', register_owner(m7_reg(['email' => 'TAKEN@example.test']), '10.0.0.3'));
    assert_eq(1, (int) q_value('SELECT COUNT(*) FROM users WHERE email = ?', ['taken@example.test']), 'still one account');
    assert_true(password_verify(TEST_PASSWORD, (string) q_value('SELECT password FROM users WHERE user_id = ?', [$o['user_id']])), 'password unchanged');
    $mail = sink_messages();
    assert_contains('already have', $mail[0]['subject']);
    // Staff accounts too: no owner account can take a staff member's email.
    make_user(ROLE_STAFF, ['email' => 'staff.x@example.test']);
    assert_same('exists', register_owner(m7_reg(['email' => 'staff.x@example.test']), '10.0.0.3'));
    assert_same('staff', q_value('SELECT role FROM users WHERE email = ?', ['staff.x@example.test']));
});

test('register: signing up again while pending resends the link and keeps the first password', function () {
    register_owner(m7_reg(['email' => 'again@example.test']), '10.0.0.4');
    assert_same('resent', register_owner(m7_reg(['email' => 'again@example.test', 'password' => 'other2026', 'password_confirm' => 'other2026']), '10.0.0.4'));
    assert_true(password_verify('kulot2026', (string) q_value('SELECT password FROM users WHERE email = ?', ['again@example.test'])), 'first password kept');
    assert_eq(2, (int) q_value("SELECT COUNT(*) FROM email_logs WHERE recipient_email = 'again@example.test'"), 'two links sent');
});

test('register: confirming the link activates the account once, sends a welcome, and login works', function () {
    clear_sink();
    register_owner(m7_reg(['email' => 'confirm@example.test']), '10.0.0.5');
    $token = m7_link('confirm@example.test', '/verify');
    $u = confirm_email($token);
    assert_same('confirm@example.test', $u['email']);
    assert_same('active', q_value('SELECT status FROM users WHERE email = ?', ['confirm@example.test']));
    assert_same(null, confirm_email($token), 'second use');
    assert_contains('Welcome', sink_messages()[1]['subject']);
    assert_same('confirm@example.test', attempt_login('confirm@example.test', 'kulot2026', '10.0.0.5')['email']);
});

test('register: an owner the clinic added claims the record by email link, keeping their pets', function () {
    $o = make_owner(['email' => 'walkin@example.test', 'password' => null, 'first_name' => 'Rosa']);
    $pet = make_pet($o['user_id'], ['pet_name' => 'Kulot']);
    assert_same('claim', register_owner(m7_reg(['email' => 'walkin@example.test', 'first_name' => 'Someone']), '10.0.0.6'));
    $row = q_row('SELECT * FROM users WHERE email = ?', ['walkin@example.test']);
    assert_same(null, $row['password'], 'no password until the link is used');
    assert_same('Rosa', $row['first_name'], 'typed name does not overwrite the clinic record');
    $token = m7_link('walkin@example.test', '/account/setup');
    assert_same((int) $o['user_id'], (int) read_link_token('setup', $token)['user_id']);
    assert_eq(1, (int) q_value('SELECT COUNT(*) FROM users WHERE email = ?', ['walkin@example.test']), 'no duplicate owner');
    assert_eq((int) $o['user_id'], (int) q_value('SELECT owner_id FROM pets WHERE pet_id = ?', [$pet['pet_id']]));
});

test('register: sign-ups are limited per connection and do not count as failed logins', function () {
    for ($i = 0; $i < REGISTER_MAX_PER_IP; $i++) {
        register_owner(m7_reg(), '10.9.9.9');
    }
    assert_throws(UserError::class, fn() => register_owner(m7_reg(), '10.9.9.9'), null, 'Too many sign-ups');
    $o = make_owner();
    assert_same((int) $o['user_id'], (int) attempt_login($o['email'], TEST_PASSWORD, '10.9.9.9')['user_id'], 'login from that IP still works');
});

test('staff can activate a pending owner by hand, only once', function () {
    register_owner(m7_reg(['email' => 'manual@example.test']), '10.0.0.7');
    $id = (int) q_value('SELECT user_id FROM users WHERE email = ?', ['manual@example.test']);
    activate_owner_account($id);
    assert_same('active', q_value('SELECT status FROM users WHERE user_id = ?', [$id]));
    assert_throws(UserError::class, fn() => activate_owner_account($id), null, 'not waiting');
    $staff = make_user(ROLE_STAFF, ['status' => 'pending']);
    assert_throws(UserError::class, fn() => activate_owner_account((int) $staff['user_id']), null, 'not waiting');
});

// ---- Portal data ----

test('portal: appointments split into upcoming and history; only future active ones can be cancelled', function () {
    $o = make_owner();
    $pet = make_pet($o['user_id'], ['pet_name' => 'Kulot']);
    $other = make_owner();
    make_appointment(make_pet($other['user_id']));
    make_appointment($pet, ['appointment_date' => date('Y-m-d', strtotime('+3 days')), 'status_id' => status_id('pending')]);
    make_appointment($pet, ['appointment_date' => date('Y-m-d', strtotime('+1 day'))]);
    make_appointment($pet, ['appointment_date' => date('Y-m-d', strtotime('-5 days')), 'status_id' => status_id('completed')]);
    make_appointment($pet, ['appointment_date' => date('Y-m-d', strtotime('+2 days')), 'status_id' => status_id('cancelled')]);
    [$up, $past] = portal_appointments((int) $o['user_id']);
    assert_eq(2, count($up), 'upcoming');
    assert_same(date('Y-m-d', strtotime('+1 day')), $up[0]['appointment_date'], 'soonest first');
    assert_true($up[0]['can_cancel'] && $up[1]['can_cancel'], 'upcoming can be cancelled');
    assert_eq(2, count($past), 'history: completed and cancelled');
    assert_false($past[0]['can_cancel'] || $past[1]['can_cancel'], 'history cannot be cancelled');
});

test('portal: bills show the balance and overdue flag for this owner only', function () {
    $o = make_owner();
    $staff = make_user(ROLE_STAFF);
    insert('bills', ['owner_id' => $o['user_id'], 'billing_date' => date('Y-m-d', strtotime('-20 days')), 'due_date' => date('Y-m-d', strtotime('-5 days')), 'subtotal' => '800.00', 'discount_amount' => '0.00', 'total_amount' => '800.00', 'payment_status' => 'unpaid', 'created_by' => $staff['user_id']]);
    insert('bills', ['owner_id' => make_owner()['user_id'], 'billing_date' => date('Y-m-d'), 'subtotal' => '100.00', 'discount_amount' => '0.00', 'total_amount' => '100.00', 'payment_status' => 'unpaid', 'created_by' => $staff['user_id']]);
    $bills = portal_bills((int) $o['user_id']);
    assert_eq(1, count($bills), 'own bills only');
    assert_same('800.00', $bills[0]['balance']);
    assert_true($bills[0]['overdue'], 'past due');
});

test('portal: owners book pending requests for their own pets only; cancelling emails the owner', function () {
    $o = make_owner();
    $pet = make_pet($o['user_id'], ['pet_name' => 'Kulot']);
    $stranger = make_pet(make_owner()['user_id'], ['pet_name' => 'Other']);
    make_user(ROLE_VET);
    $svc = make_service(['duration' => 30]);
    $day = date('Y-m-d', strtotime('+1 day'));
    while (!in_array((int) date('N', strtotime($day)), clinic_hours()['days'], true)) {
        $day = date('Y-m-d', strtotime("$day +1 day"));
    }
    $in = ['pet_id' => $pet['pet_id'], 'appointment_date' => $day, 'appointment_time' => '10:00', 'services' => [$svc['service_id']], 'notes' => 'Limping', 'status' => 'confirmed', 'owner_id' => 999999];
    $id = save_appointment($in, $o);
    $a = find_appointment($id);
    assert_same('pending', $a['status_name'], 'owners cannot confirm');
    assert_eq((int) $o['user_id'], (int) $a['owner_id'], 'owner_id from the session, not the form');
    assert_throws(UserError::class, fn() => save_appointment(['pet_id' => $stranger['pet_id'], 'appointment_time' => '11:00'] + $in, $o), 'pet_id');
    clear_sink();
    change_appointment_status($id, 'cancelled', $o);
    assert_same('cancelled', find_appointment($id)['status_name']);
    assert_contains('cancelled', mb_strtolower(sink_messages()[0]['subject']));
});

test('my account: details save; the password needs the current one and the new rules', function () {
    $o = make_owner();
    update_profile($o, ['first_name' => 'Rosa', 'last_name' => 'Lim', 'contact_number' => '0918 000 1111', 'address' => 'Purok 2', 'city' => 'GenSan', 'province' => 'South Cotabato', 'role' => 'veterinarian', 'email' => 'x@y.test']);
    $row = q_row('SELECT * FROM users WHERE user_id = ?', [$o['user_id']]);
    assert_same('Rosa', $row['first_name']);
    assert_same('owner', $row['role'], 'role not changeable');
    assert_same($o['email'], $row['email'], 'email not changeable here');
    assert_throws(UserError::class, fn() => change_own_password($o, ['current_password' => 'wrong', 'new_password' => 'newpass2026', 'new_password_confirm' => 'newpass2026']), 'current_password');
    assert_throws(UserError::class, fn() => change_own_password($o, ['current_password' => TEST_PASSWORD, 'new_password' => 'short', 'new_password_confirm' => 'short']), 'new_password');
    assert_throws(UserError::class, fn() => change_own_password($o, ['current_password' => TEST_PASSWORD, 'new_password' => TEST_PASSWORD, 'new_password_confirm' => TEST_PASSWORD]), 'new_password');
    change_own_password($o, ['current_password' => TEST_PASSWORD, 'new_password' => 'newpass2026', 'new_password_confirm' => 'newpass2026']);
    assert_true(password_verify('newpass2026', (string) q_value('SELECT password FROM users WHERE user_id = ?', [$o['user_id']])), 'changed');
});

// ---- Through Apache ----

function m7_http_world(): array
{
    return on_e2e_db(function () {
        $o = make_owner(['first_name' => 'Rosa']);
        $pet = make_pet($o['user_id'], ['pet_name' => 'Kulot' . bin2hex(random_bytes(2))]);
        $vet = make_user(ROLE_VET);
        insert('medical_records', ['pet_id' => $pet['pet_id'], 'veterinarian_id' => $vet['user_id'], 'visit_date' => date('Y-m-d', strtotime('-10 days')), 'record_type' => 'vaccination', 'diagnosis' => 'Healthy', 'treatment' => 'Rabies booster given', 'status' => 'completed']);
        $other = make_owner();
        $otherPet = make_pet($other['user_id'], ['pet_name' => 'Secret' . bin2hex(random_bytes(2))]);
        $staff = make_user(ROLE_STAFF);
        $bill = insert('bills', ['owner_id' => $other['user_id'], 'billing_date' => date('Y-m-d'), 'subtotal' => '100.00', 'discount_amount' => '0.00', 'total_amount' => '100.00', 'payment_status' => 'unpaid', 'created_by' => $staff['user_id']]);
        $otherAppt = make_appointment($otherPet, ['appointment_date' => date('Y-m-d', strtotime('+2 days'))]);
        return compact('o', 'pet', 'other', 'otherPet', 'staff', 'bill', 'otherAppt');
    });
}

test('HTTP: owners see only the portal, and only their own pets, bills and appointments', function () {
    $w = m7_http_world();
    $c = (new TestClient())->login($w['o']['email']);
    assert_contains('/portal', $c->location(), 'owner lands on the portal');
    foreach (['portal', 'portal/pets', 'portal/appointments', 'portal/bills', 'portal/profile', 'portal/pets/new', 'portal/pets/' . $w['pet']['pet_id']] as $p) {
        $c->get($p);
        assert_eq(200, $c->status, $p);
    }
    $c->get('portal/pets/' . $w['pet']['pet_id']);
    assert_contains('Rabies booster given', $c->body, 'own medical record');
    foreach (['portal/pets/' . $w['otherPet']['pet_id'], 'portal/pets/' . $w['otherPet']['pet_id'] . '/edit', 'portal/bills/' . $w['bill']] as $p) {
        $c->get($p);
        assert_eq(404, $c->status, "someone else's: $p");
        assert_not_contains($w['otherPet']['pet_name'], $c->body, $p);
    }
    foreach (['dashboard', 'pets', 'owners', 'reports', 'billing', 'medical-records', 'pets/' . $w['otherPet']['pet_id']] as $p) {
        $c->get($p);
        assert_eq(403, $c->status, "staff page $p");
    }
    $c->get('portal');
    $c->post('portal/appointments/' . $w['otherAppt']['appointment_id'] . '/cancel');
    assert_eq(404, $c->status, "cancelling someone else's appointment");
    assert_same('confirmed', on_e2e_db(fn() => q_value('SELECT s.status_name FROM appointments a JOIN appointment_status s ON s.status_id = a.status_id WHERE a.appointment_id = ?', [$w['otherAppt']['appointment_id']])));
    $s = (new TestClient())->login($w['staff']['email']);
    $s->get('portal');
    assert_eq(403, $s->status, 'staff cannot open the portal');
    $anon = new TestClient();
    $anon->get('portal/pets');
    assert_eq(303, $anon->status, 'not signed in');
    assert_contains('/login', $anon->location());
});

test('HTTP: an owner adds a pet, which stays unverified and is tied to them whatever the form says', function () {
    $w = m7_http_world();
    $c = (new TestClient())->login($w['o']['email']);
    $c->get('portal/pets/new');
    $name = 'Mingming' . bin2hex(random_bytes(2));
    $c->post('portal/pets/new', ['pet_name' => $name, 'pet_type_id' => on_e2e_db(fn() => pet_type_id('Cat')), 'gender' => 'female', 'owner_id' => $w['other']['user_id']]);
    assert_eq(303, $c->status, 'saved');
    $pet = on_e2e_db(fn() => q_row('SELECT * FROM pets WHERE pet_name = ?', [$name]));
    assert_eq((int) $w['o']['user_id'], (int) $pet['owner_id'], 'owner from the session');
    assert_same('unverified', $pet['verification_status']);
    assert_contains('portal/pets/' . $pet['pet_id'], $c->location());
});

test('HTTP: register, confirm by link, log in; staff can see and activate a pending account', function () {
    $email = 'web.' . bin2hex(random_bytes(3)) . '@example.test';
    $c = new TestClient();
    $c->get('register');
    assert_eq(200, $c->status);
    $c->post('register', m7_reg(['email' => $email]));
    assert_eq(303, $c->status);
    assert_contains('register/check-email', $c->location());
    $c->get('register/check-email');
    assert_contains($email, $c->body);
    $c->post('register', m7_reg(['email' => 'bad', 'password' => 'x']));
    assert_eq(422, $c->status, 'errors shown again');
    assert_not_contains('value="x"', $c->body, 'password not echoed back');
    $c->get('verify/not.valid');
    assert_contains('This link does not work', $c->body);
    $token = on_e2e_db(fn() => m7_link($email, '/verify'));
    $c->get('verify/' . $token);
    assert_eq(303, $c->status);
    $c->login($email, 'kulot2026');
    assert_contains('/portal', $c->location(), 'logged in');

    $email2 = 'web2.' . bin2hex(random_bytes(3)) . '@example.test';
    (new TestClient())->get('register')->post('register', m7_reg(['email' => $email2]));
    $id = on_e2e_db(fn() => (int) q_value('SELECT user_id FROM users WHERE email = ?', [$email2]));
    $w = m7_http_world();
    $s = (new TestClient())->login($w['staff']['email']);
    $s->get("owners/$id");
    assert_contains('Waiting for email confirmation', $s->body);
    $s->post("owners/$id/activate");
    assert_eq(303, $s->status);
    assert_same('active', on_e2e_db(fn() => q_value('SELECT status FROM users WHERE user_id = ?', [$id])));
});
