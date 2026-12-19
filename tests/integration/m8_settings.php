<?php
declare(strict_types=1);

// Module 8, integration: user management (Table 30) with its safeguards, system preferences (Table 31)
// taking effect across the system, the email log, My account for clinic users, and vet-only access.

function m8_user(array $over = []): array
{
    $n = bin2hex(random_bytes(3));
    return $over + ['first_name' => 'Nora', 'last_name' => 'Diaz', 'email' => "nora.$n@example.test", 'username' => "nora$n",
        'contact_number' => '0917 111 2222', 'role' => ROLE_STAFF, 'status' => 'active', 'password' => 'clinic2026', 'password_confirm' => 'clinic2026'];
}

// ---- Users ----

test('users: a veterinarian adds a staff account that can log in with a hashed password', function () {
    $vet = make_user(ROLE_VET);
    $in = m8_user(['email' => 'Nora.New@Example.test']);
    $id = save_clinic_user($in, $vet);
    $u = q_row('SELECT * FROM users WHERE user_id = ?', [$id]);
    assert_same('nora.new@example.test', $u['email']);
    assert_same('staff', $u['role']);
    assert_true(password_verify('clinic2026', $u['password']), 'hashed');
    assert_same((int) $id, (int) attempt_login('nora.new@example.test', 'clinic2026', '10.1.0.1')['user_id']);
});

test('users: required fields, duplicate email and username, owner role and weak passwords are refused', function () {
    $vet = make_user(ROLE_VET);
    $taken = make_user(ROLE_STAFF, ['username' => 'takenname']);
    $e = assert_throws(UserError::class, fn() => save_clinic_user(['role' => 'owner', 'password' => 'abc'], $vet));
    foreach (['first_name', 'last_name', 'email', 'username', 'role', 'password'] as $f) {
        assert_true(isset($e->fieldErrors[$f]), "error for $f");
    }
    assert_throws(UserError::class, fn() => save_clinic_user(m8_user(['email' => $taken['email']]), $vet), 'email');
    assert_throws(UserError::class, fn() => save_clinic_user(m8_user(['username' => 'takenname']), $vet), 'username');
    assert_throws(UserError::class, fn() => save_clinic_user(m8_user(['password_confirm' => 'other2026']), $vet), 'password_confirm');
});

test('users: editing keeps the password unless a new one is given, and turning off signs them out', function () {
    $vet = make_user(ROLE_VET);
    $s = make_user(ROLE_STAFF);
    save_clinic_user(m8_user(['email' => $s['email'], 'username' => $s['username'], 'password' => '', 'password_confirm' => '', 'first_name' => 'Renamed']), $vet, (int) $s['user_id']);
    $row = q_row('SELECT * FROM users WHERE user_id = ?', [$s['user_id']]);
    assert_same('Renamed', $row['first_name']);
    assert_true(password_verify(TEST_PASSWORD, $row['password']), 'password kept');
    save_clinic_user(m8_user(['email' => $s['email'], 'username' => $s['username'], 'password' => 'reset2026x', 'password_confirm' => 'reset2026x', 'status' => 'inactive']), $vet, (int) $s['user_id']);
    assert_true(password_verify('reset2026x', (string) q_value('SELECT password FROM users WHERE user_id = ?', [$s['user_id']])), 'password reset');
    assert_throws(UserError::class, fn() => attempt_login($s['email'], 'reset2026x', '10.1.0.2'), null, 'turned off');
    $_SESSION['uid'] = (int) $s['user_id'];
    assert_same(null, current_user(), 'an open session ends once the account is off');
});

test('users: you cannot demote or turn off yourself, and the last active veterinarian is kept', function () {
    $vet = make_user(ROLE_VET);
    q("UPDATE users SET status = 'inactive' WHERE role = 'veterinarian' AND user_id <> ?", [$vet['user_id']]);
    $self = fn($over) => save_clinic_user(m8_user(['email' => $vet['email'], 'username' => $vet['username'], 'password' => '', 'password_confirm' => ''] + $over + ['role' => ROLE_VET]), $vet, (int) $vet['user_id']);
    assert_throws(UserError::class, fn() => $self(['role' => ROLE_STAFF]), 'role');
    assert_throws(UserError::class, fn() => $self(['status' => 'inactive']), 'status');
    $vet2 = make_user(ROLE_VET);
    $other = fn($over) => save_clinic_user(m8_user(['email' => $vet2['email'], 'username' => $vet2['username'], 'password' => '', 'password_confirm' => ''] + $over), $vet, (int) $vet2['user_id']);
    $other(['role' => ROLE_STAFF]);   // allowed: $vet is still an active veterinarian
    assert_same('staff', q_value('SELECT role FROM users WHERE user_id = ?', [$vet2['user_id']]));
    // Now $vet is the only active veterinarian; another vet cannot turn them off either.
    $vet3 = make_user(ROLE_VET, ['status' => 'inactive']);
    assert_eq(0, other_active_vets((int) $vet['user_id']), 'only one active vet');
    assert_throws(UserError::class, fn() => delete_clinic_user((int) $vet['user_id'], $vet3), null, 'at least one active veterinarian');
});

test('users: an account with no history can be removed; one with records is turned off instead', function () {
    $vet = make_user(ROLE_VET);
    $fresh = make_user(ROLE_STAFF);
    delete_clinic_user((int) $fresh['user_id'], $vet);
    assert_same(null, q_row('SELECT user_id FROM users WHERE user_id = ?', [$fresh['user_id']]), 'removed');
    $worked = make_user(ROLE_STAFF);
    make_appointment(make_pet(make_owner()['user_id']), ['created_by' => $worked['user_id']]);
    assert_throws(UserError::class, fn() => delete_clinic_user((int) $worked['user_id'], $vet), null, 'Turn it off instead');
    assert_true((bool) q_value('SELECT 1 FROM users WHERE user_id = ?', [$worked['user_id']]), 'still there');
    assert_throws(UserError::class, fn() => delete_clinic_user((int) $vet['user_id'], $vet), null, 'your own account');
    $owner = make_owner();
    try {
        delete_clinic_user((int) $owner['user_id'], $vet);
        fail('owners must not be removable here');
    } catch (HttpError $e) {
        assert_eq(404, $e->getCode(), 'owners are not clinic users');
    }
});

test('users: the list searches name, username and email, any word, and leaves owners out', function () {
    make_user(ROLE_STAFF, ['first_name' => 'Rosalinda', 'last_name' => 'Ong', 'username' => 'rong']);
    make_owner(['first_name' => 'Rosalinda', 'last_name' => 'Owner']);
    $rows = clinic_users('rosa ong');
    assert_eq(1, count($rows), 'one match');
    assert_same('rong', $rows[0]['username']);
    assert_eq(0, count(array_filter(clinic_users(), fn($r) => $r['role'] === 'owner')), 'no owners');
    assert_eq(1, count(clinic_users('RONG')), 'any case');
});

// ---- Preferences ----

test('clinic settings: saved, validated, and used by booking at once', function () {
    make_user(ROLE_VET);
    $e = assert_throws(UserError::class, fn() => save_clinic_settings(['clinic_name' => '', 'opening_time' => '17:00', 'closing_time' => '09:00', 'appointment_duration' => '25', 'clinic_email' => 'bad']));
    foreach (['clinic_name', 'appointment_duration', 'clinic_email', 'open_days'] as $f) {
        assert_true(isset($e->fieldErrors[$f]), "error for $f");
    }
    assert_throws(UserError::class, fn() => save_clinic_settings(['clinic_name' => 'X', 'opening_time' => '17:00', 'closing_time' => '09:00', 'appointment_duration' => '30', 'open_days' => [1]]), 'closing_time');
    save_clinic_settings(['clinic_name' => 'Paws GenSan', 'clinic_address' => 'Lagao', 'clinic_contact_number' => '083 552 0000', 'clinic_email' => 'Hello@Paws.test',
        'opening_time' => '09:00', 'closing_time' => '12:00', 'appointment_duration' => '60', 'open_days' => ['2', '4', '4', '9']]);
    $h = clinic_hours();
    assert_eq(['open' => 540, 'close' => 720, 'days' => [2, 4], 'slot' => 60], array_diff_key($h, ['by_day' => 1]));
    assert_same('hello@paws.test', setting('clinic_email'));
    assert_contains('Paws GenSan', email_body('Rosa', ['Hi.']), 'emails sign off with the new name');
    $tue = date('Y-m-d', strtotime('next tuesday'));
    assert_eq(['09:00', '10:00', '11:00'], available_slots($tue, 60, null, null), 'free times follow the new hours');
    assert_eq([], available_slots(date('Y-m-d', strtotime('next monday')), 60, null, null), 'closed days have none');
});

test('clinic settings: bookings already outside new hours are kept and counted', function () {
    make_user(ROLE_VET);
    $pet = make_pet(make_owner()['user_id']);
    make_appointment($pet, ['appointment_date' => date('Y-m-d', strtotime('next wednesday')), 'appointment_time' => '16:00:00']);
    $note = save_clinic_settings(['clinic_name' => 'Paws', 'opening_time' => '08:00', 'closing_time' => '12:00', 'appointment_duration' => '30', 'open_days' => [1, 2, 3, 4, 5, 6]]);
    assert_contains('1 upcoming appointment now falls outside', $note);
    assert_eq(1, appointments_outside_hours());
    assert_eq(1, (int) q_value('SELECT COUNT(*) FROM appointments WHERE pet_id = ?', [$pet['pet_id']]), 'not deleted');
});

test('notification switches turn each kind of email off, and the sender settings are used', function () {
    $e = assert_throws(UserError::class, fn() => save_notification_settings(['mail_from_name' => '', 'mail_from_email' => 'nope', 'reminder_hours_before' => '5']));
    assert_eq(['mail_from_name', 'mail_from_email', 'reminder_hours_before'], array_keys($e->fieldErrors));
    save_notification_settings(['mail_from_name' => 'Paws Clinic', 'mail_from_email' => 'Desk@Paws.test', 'reminder_hours_before' => '48', 'notify_reminders' => '1']);
    assert_same('desk@paws.test', setting('mail_from_email'));
    assert_same('48', setting('reminder_hours_before'));
    foreach (['notify_confirmations', 'notify_status_changes', 'notify_billing', 'notify_low_stock'] as $k) {
        assert_same('0', setting($k), "$k off");
    }
    $w = ['staff' => make_user(ROLE_STAFF), 'vet' => make_user(ROLE_VET)];
    $o = make_owner();
    $pet = make_pet($o['user_id']);
    $a = make_appointment($pet, ['status_id' => status_id('pending'), 'veterinarian_id' => $w['vet']['user_id']]);
    $before = last_email_id();
    change_appointment_status((int) $a['appointment_id'], 'confirmed', $w['staff'], (int) $w['vet']['user_id']);
    assert_eq($before, last_email_id(), 'no confirmation email when switched off');
    $svc = make_service(['price' => '300.00']);
    create_bill(['owner_id' => $o['user_id'], 'billing_date' => date('Y-m-d'), 'item_ref' => ['service:' . $svc['service_id']], 'item_qty' => ['1'], 'cash_received' => '300'], $w['staff']);
    assert_eq($before, last_email_id(), 'no statement or receipt when billing emails are off');
    save_notification_settings(['mail_from_name' => 'Paws Clinic', 'mail_from_email' => 'desk@paws.test', 'reminder_hours_before' => '24'] + array_fill_keys(array_keys(NOTIFY_SWITCHES), '1'));
    clear_sink();
    $a2 = make_appointment($pet, ['status_id' => status_id('pending'), 'veterinarian_id' => $w['vet']['user_id'], 'appointment_time' => '11:00:00']);
    change_appointment_status((int) $a2['appointment_id'], 'confirmed', $w['staff'], (int) $w['vet']['user_id']);
    $mail = sink_messages();
    assert_eq(1, count($mail), 'sent again when switched on');
    preg_match('/^From: (.*)$/m', $mail[0]['raw'], $from);
    assert_same('Paws Clinic <desk@paws.test>', iconv_mime_decode(trim($from[1] ?? ''), 0, 'UTF-8'), 'sender name and address from Settings');
});

test('email log: lists newest first and filters by status; sending is refused while SMTP is unset', function () {
    insert('email_logs', ['recipient_email' => 'a@example.test', 'email_type' => 'appointment_status', 'subject' => 'Old', 'message' => 'x', 'status' => 'sent']);
    insert('email_logs', ['recipient_email' => 'b@example.test', 'email_type' => 'verification', 'subject' => 'New', 'message' => 'x', 'status' => 'queued']);
    $rows = email_log();
    assert_same('New', $rows[0]['subject']);
    assert_eq(['queued'], array_values(array_unique(array_column(email_log('queued'), 'status'))));
    assert_eq(count(email_log()), count(email_log('bogus')), 'unknown filter shows all');
    $m = mail_status();
    assert_false(isset($m['password']) || isset($m['username']), 'no credentials exposed');
});

test('example.* addresses: recognised by domain, not by a look-alike name', function () {
    foreach (['a@example.com', 'owner.demo@example.sample', 'vet@example.test', 'x@mail.example.org', 'Ana@Example.COM'] as $yes) {
        assert_true(is_example_address($yes), $yes);
    }
    foreach (['mae@gmail.com', 'x@myexample.com', 'x@example-clinic.ph', 'example.com@gmail.com', 'x@example', ''] as $no) {
        assert_false(is_example_address($no), $no === '' ? 'empty' : $no);
    }
});

test('example.* addresses are skipped, logged as skipped, never sent; real addresses still go out', function () {
    clear_sink();
    $was = mail_skips_example_addresses(true);   // the test setup normally lets them through to the test mailbox
    try {
        $before = last_email_id();
        $skipped = send_email('billing_statement', null, 'owner.demo@example.sample', 'Billing statement INV-1', 'x');
        $note = email_note($before);
        $sent = send_email('billing_statement', null, 'mae.clinic.test@gmail.com', 'Billing statement INV-2', 'x');
    } finally {
        mail_skips_example_addresses($was);
    }
    $row = fn($id) => q_row('SELECT status, sent_at, error_message FROM email_logs WHERE email_log_id = ?', [$id]);
    assert_same('skipped', $row($skipped)['status']);
    assert_same(null, $row($skipped)['sent_at']);
    assert_contains('example', (string) $row($skipped)['error_message']);
    assert_same('sent', $row($sent)['status']);
    assert_eq(['mae.clinic.test@gmail.com'], array_column(sink_messages(), 'to'), 'only the real address reached the mail server');
    assert_contains('No email was sent: the owner has a sample (example.*) address.', $note);
    assert_eq(1, count(email_log('skipped')), 'the log filters by skipped');
    assert_same(0, deliver_pending_emails()[0], 'a skipped email is not retried');
});

test('my account for staff: username must be unique; email and role cannot be changed there', function () {
    $s = make_user(ROLE_STAFF);
    $other = make_user(ROLE_STAFF, ['username' => 'someone.else']);
    assert_throws(UserError::class, fn() => update_profile($s, ['first_name' => 'A', 'last_name' => 'B', 'username' => 'someone.else']), 'username');
    assert_throws(UserError::class, fn() => update_profile($s, ['first_name' => 'A', 'last_name' => 'B', 'username' => '']), 'username');
    update_profile($s, ['first_name' => 'Liza', 'last_name' => 'Cruz', 'username' => 'liza.c', 'contact_number' => '', 'role' => 'veterinarian', 'email' => 'x@y.test']);
    $row = q_row('SELECT * FROM users WHERE user_id = ?', [$s['user_id']]);
    assert_same('liza.c', $row['username']);
    assert_same('staff', $row['role']);
    assert_same($s['email'], $row['email']);
});

// ---- Through Apache ----

test('HTTP: only veterinarians open Settings; staff reach only My account; owners neither', function () {
    [$vet, $staff, $owner] = on_e2e_db(fn() => [make_user(ROLE_VET), make_user(ROLE_STAFF), make_owner()]);
    $v = (new TestClient())->login($vet['email']);
    foreach (['settings/users', 'settings/users/new', 'settings/users/' . $staff['user_id'] . '/edit', 'settings/clinic', 'settings/notifications', 'settings/email', 'settings/profile'] as $p) {
        $v->get($p);
        assert_eq(200, $v->status, "vet: $p");
    }
    $v->get('settings');
    assert_eq(303, $v->status);
    $v->get('settings/users/' . $owner['user_id'] . '/edit');
    assert_eq(404, $v->status, 'owners are not edited here');
    $s = (new TestClient())->login($staff['email']);
    foreach (['settings', 'settings/users', 'settings/users/new', 'settings/clinic', 'settings/notifications', 'settings/email'] as $p) {
        $s->get($p);
        assert_eq(403, $s->status, "staff: $p");
    }
    $s->get('settings/profile');
    assert_eq(200, $s->status, 'staff: My account');
    $s->post('settings/users/new', m8_user());
    assert_eq(403, $s->status, 'staff cannot add users by posting either');
    $s->post('settings/clinic', ['clinic_name' => 'Hacked', 'opening_time' => '00:00', 'closing_time' => '23:00', 'appointment_duration' => '15', 'open_days' => [1]]);
    assert_eq(403, $s->status);
    assert_false(on_e2e_db(fn() => setting('clinic_name')) === 'Hacked', 'unchanged');
    $o = (new TestClient())->login($owner['email']);
    foreach (['settings/users', 'settings/profile'] as $p) {
        $o->get($p);
        assert_eq(403, $o->status, "owner: $p");
    }
});

test('HTTP: a veterinarian adds a user through the form, then the new user logs in', function () {
    $vet = on_e2e_db(fn() => make_user(ROLE_VET));
    $v = (new TestClient())->login($vet['email']);
    $v->get('settings/users/new');
    $in = m8_user();
    $v->post('settings/users/new', $in);
    assert_eq(303, $v->status, 'saved');
    $n = (new TestClient())->login($in['email'], 'clinic2026');
    assert_contains('/dashboard', $n->location(), 'the new staff member is in');
    $v->get('settings/users?q=' . $in['username']);
    assert_contains(e($in['email']), $v->body);
    assert_not_contains('clinic2026', $v->body, 'password never shown');
});
