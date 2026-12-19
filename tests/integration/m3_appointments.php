<?php
declare(strict_types=1);

// Module 3, integration: booking rules, double-booking prevention, the status workflow, emails and reminders.

/** The first day the clinic is open, at least $ahead days from today. */
function open_day(int $ahead = 1): string
{
    $open = array_map('intval', explode(',', setting('open_days', '1,2,3,4,5,6')));
    $d = strtotime("+$ahead day");
    while (!in_array((int) date('N', $d), $open, true)) {
        $d = strtotime('+1 day', $d);
    }
    return date('Y-m-d', $d);
}

function next_sunday(): string
{
    return date('Y-m-d', strtotime('next sunday'));
}

/** Staff member, vet, owner, pet and a 60-minute service, ready to book. */
function m3_world(): array
{
    $staff = make_user(ROLE_STAFF);
    $vet = make_user(ROLE_VET, ['first_name' => 'Maria', 'last_name' => 'Dela Cruz']);
    $owner = make_owner(['first_name' => 'Rosa', 'email' => 'rosa.' . bin2hex(random_bytes(2)) . '@example.test']);
    $pet = make_pet($owner['user_id'], ['pet_name' => 'Kulot']);
    $svc = make_service(['service_name' => 'Full checkup', 'duration' => 60, 'price' => '650.00']);
    return compact('staff', 'vet', 'owner', 'pet', 'svc');
}

function m3_book(array $w, array $over = [], ?array $actor = null): int
{
    return save_appointment($over + [
        'owner_id' => $w['owner']['user_id'], 'pet_id' => $w['pet']['pet_id'], 'appointment_date' => open_day(),
        'appointment_time' => '09:00', 'veterinarian_id' => $w['vet']['user_id'], 'status' => 'confirmed',
        'services' => [$w['svc']['service_id']], 'notes' => '',
    ], $actor ?? $w['staff']);
}

// ---- Booking ----

test('booking: a confirmed booking is saved with its services and the owner is emailed', function () {
    clear_sink();
    $w = m3_world();
    $id = m3_book($w);
    $a = find_appointment($id);
    assert_same('confirmed', $a['status_name']);
    assert_same('09:00:00', $a['appointment_time']);
    assert_eq([$w['svc']['service_id']], array_column($a['services'], 'service_id'), 'services');
    assert_same('650.00', $a['estimate']);
    assert_eq(60, $a['length'], 'length from the service');
    $log = q_row('SELECT * FROM email_logs WHERE reference_id = ?', [$id]);
    assert_same('appointment_confirmation', $log['email_type']);
    assert_same('sent', $log['status']);
    $mail = sink_messages();
    assert_eq(1, count($mail), 'emails received');
    assert_same($w['owner']['email'], $mail[0]['to']);
    assert_contains('Appointment confirmed: Kulot', $mail[0]['subject']);
    assert_contains('Hello Rosa', $mail[0]['body']);
    assert_contains('Full checkup', $mail[0]['body']);
    assert_contains('Dr. Maria Dela Cruz', $mail[0]['body']);
    assert_contains('₱650.00', $mail[0]['body']);
});

test('booking: a confirmed appointment needs a veterinarian; a pending one does not', function () {
    $w = m3_world();
    assert_throws(UserError::class, fn() => m3_book($w, ['veterinarian_id' => '']), 'veterinarian_id');
    $id = m3_book($w, ['veterinarian_id' => '', 'status' => 'pending']);
    assert_same('pending', find_appointment($id)['status_name']);
    assert_contains('We received your appointment request', (string) q_value('SELECT subject FROM email_logs WHERE reference_id = ?', [$id]));
});

test('booking: the same veterinarian cannot be double-booked; the next free time works', function () {
    $w = m3_world();
    $other = make_pet(make_owner()['user_id']);
    m3_book($w);                                            // 9:00–10:00
    $e = assert_throws(UserError::class, fn() => m3_book($w, ['owner_id' => $other['owner_id'], 'pet_id' => $other['pet_id'], 'appointment_time' => '09:30']), 'appointment_time');
    assert_contains('already has an appointment from 9:00 AM to 10:00 AM', $e->fieldErrors['appointment_time']);
    m3_book($w, ['owner_id' => $other['owner_id'], 'pet_id' => $other['pet_id'], 'appointment_time' => '10:00']);
    $vet2 = make_user(ROLE_VET);
    $third = make_pet(make_owner()['user_id']);
    m3_book($w, ['owner_id' => $third['owner_id'], 'pet_id' => $third['pet_id'], 'appointment_time' => '09:30', 'veterinarian_id' => $vet2['user_id']]);
    assert_eq(3, q_value('SELECT COUNT(*) FROM appointments'), 'appointments');
});

test('booking: the same pet cannot be in two places at once', function () {
    $w = m3_world();
    $vet2 = make_user(ROLE_VET);
    m3_book($w);
    assert_throws(UserError::class, fn() => m3_book($w, ['veterinarian_id' => $vet2['user_id'], 'appointment_time' => '09:30']), 'appointment_time', 'Kulot already has an appointment');
});

test('booking: unassigned requests count against the number of veterinarians', function () {
    $w = m3_world();
    $p2 = make_pet(make_owner()['user_id']);
    m3_book($w, ['veterinarian_id' => '', 'status' => 'pending']);
    assert_throws(UserError::class, fn() => m3_book($w, ['owner_id' => $p2['owner_id'], 'pet_id' => $p2['pet_id'], 'veterinarian_id' => '', 'status' => 'pending']), 'appointment_time', 'Every veterinarian is booked');
    make_user(ROLE_VET);   // a second vet frees up capacity
    m3_book($w, ['owner_id' => $p2['owner_id'], 'pet_id' => $p2['pet_id'], 'veterinarian_id' => '', 'status' => 'pending']);
});

test('booking: clinic hours, closed days and past dates are enforced', function () {
    $w = m3_world();
    assert_throws(UserError::class, fn() => m3_book($w, ['appointment_time' => '16:30']), 'appointment_time', 'ends by 5:00 PM');   // 60 min → 17:30
    assert_throws(UserError::class, fn() => m3_book($w, ['appointment_time' => '07:30']), 'appointment_time');
    assert_throws(UserError::class, fn() => m3_book($w, ['appointment_date' => next_sunday()]), 'appointment_time', 'closed on Sundays');
    assert_throws(UserError::class, fn() => m3_book($w, ['appointment_date' => date('Y-m-d', strtotime('-1 day'))]), 'appointment_date');
    m3_book($w, ['appointment_time' => '16:00']);   // ends exactly at closing
});

test('booking: the pet must belong to the chosen owner; services must be chosen and offered', function () {
    $w = m3_world();
    $someoneElse = make_pet(make_owner()['user_id']);
    assert_throws(UserError::class, fn() => m3_book($w, ['pet_id' => $someoneElse['pet_id']]), 'pet_id', 'belongs to another owner');
    assert_throws(UserError::class, fn() => m3_book($w, ['services' => []]), 'services', 'at least one');
    $old = make_service(['status' => 'inactive']);
    assert_throws(UserError::class, fn() => m3_book($w, ['services' => [$old['service_id']]]), 'services', 'no longer offered');
    assert_eq(0, q_value('SELECT COUNT(*) FROM appointments'), 'nothing saved');
});

test('free times: busy periods and the visit length are taken into account', function () {
    $w = m3_world();
    $day = open_day();
    m3_book($w, ['appointment_date' => $day]);   // vet busy 9:00–10:00
    $slots = available_slots($day, 30, (int) $w['vet']['user_id']);
    assert_true(in_array('08:30', $slots, true), '8:30 still free (ends at 9:00)');
    assert_false(in_array('09:00', $slots, true), '9:00 taken');
    assert_false(in_array('09:30', $slots, true), '9:30 taken');
    assert_true(in_array('10:00', $slots, true), '10:00 free');
    $long = available_slots($day, 90, (int) $w['vet']['user_id']);
    assert_false(in_array('08:00', $long, true), '90 minutes from 8:00 runs into 9:00');
    assert_same('15:30', end($long), 'last 90-minute start ends at 17:00');
    assert_same([], available_slots(next_sunday(), 30), 'closed day');
});

// ---- Status workflow ----

test('status: confirming a request assigns the vet, checks the time and emails the owner', function () {
    clear_sink();
    $w = m3_world();
    $id = m3_book($w, ['veterinarian_id' => '', 'status' => 'pending']);
    assert_throws(UserError::class, fn() => change_appointment_status($id, 'confirmed', $w['staff']), 'veterinarian_id');
    change_appointment_status($id, 'confirmed', $w['staff'], (int) $w['vet']['user_id']);
    $a = find_appointment($id);
    assert_same('confirmed', $a['status_name']);
    assert_eq($w['vet']['user_id'], $a['veterinarian_id'], 'vet assigned');
    $subjects = array_column(sink_messages(), 'subject');
    assert_eq(2, count($subjects), 'request email then confirmation email');
    assert_contains('Appointment confirmed', $subjects[1]);
});

test('status: confirming refuses a vet who is already busy then', function () {
    $w = m3_world();
    m3_book($w);   // vet busy 9:00–10:00
    $p2 = make_pet(make_owner()['user_id']);
    make_user(ROLE_VET);
    $id = m3_book($w, ['owner_id' => $p2['owner_id'], 'pet_id' => $p2['pet_id'], 'veterinarian_id' => '', 'status' => 'pending', 'appointment_time' => '09:30']);
    assert_throws(UserError::class, fn() => change_appointment_status($id, 'confirmed', $w['staff'], (int) $w['vet']['user_id']), 'veterinarian_id', 'already has an appointment');
    assert_same('pending', find_appointment($id)['status_name']);
});

test('status: cancelling records who and why, and emails the reason', function () {
    clear_sink();
    $w = m3_world();
    $id = m3_book($w);
    change_appointment_status($id, 'cancelled', $w['staff'], null, 'The veterinarian is away for a seminar.');
    $a = find_appointment($id);
    assert_same('cancelled', $a['status_name']);
    assert_contains('cancelled by ' . full_name($w['staff']) . '] The veterinarian is away for a seminar.', $a['notes']);
    $mail = sink_messages();
    assert_contains('Appointment cancelled', end($mail)['subject']);
    assert_contains('Reason: The veterinarian is away for a seminar.', end($mail)['body']);
    assert_same('appointment_status', q_value("SELECT email_type FROM email_logs WHERE reference_id = ? ORDER BY email_log_id DESC LIMIT 1", [$id]));
});

test('status: steps outside the workflow, early completion and early no-shows are refused', function () {
    $w = m3_world();
    $id = m3_book($w);   // a future day
    assert_throws(UserError::class, fn() => change_appointment_status($id, 'completed', $w['staff']), null, 'on the day of the visit');
    assert_throws(UserError::class, fn() => change_appointment_status($id, 'no-show', $w['staff']), null, 'has not come yet');
    assert_throws(UserError::class, fn() => change_appointment_status($id, 'pending', $w['staff']), null, 'cannot be marked pending');
    change_appointment_status($id, 'cancelled', $w['staff']);
    assert_throws(UserError::class, fn() => change_appointment_status($id, 'confirmed', $w['staff']), null, 'cancelled appointment cannot');
});

test('status: past appointments can be completed or marked no-show', function () {
    $w = m3_world();
    $a = make_appointment($w['pet'], ['appointment_date' => date('Y-m-d', strtotime('-1 day')), 'veterinarian_id' => $w['vet']['user_id']]);
    $b = make_appointment($w['pet'], ['appointment_date' => date('Y-m-d', strtotime('-2 days')), 'veterinarian_id' => $w['vet']['user_id']]);
    change_appointment_status((int) $a['appointment_id'], 'completed', $w['staff']);
    change_appointment_status((int) $b['appointment_id'], 'no-show', $w['staff']);
    assert_same('completed', find_appointment((int) $a['appointment_id'])['status_name']);
    assert_same('no-show', find_appointment((int) $b['appointment_id'])['status_name']);
});

test('emails: confirmed, new time proposed, rescheduled, cancelled and no-show tell the owner; completed does not', function () {
    clear_sink();
    $w = m3_world();
    $mine = fn() => array_column(array_values(array_filter(sink_messages(), fn($m) => $m['to'] === $w['owner']['email'])), 'subject');
    $pending = m3_book($w, ['status' => 'pending', 'veterinarian_id' => '']);
    clear_sink();
    change_appointment_status($pending, 'confirmed', $w['staff'], (int) $w['vet']['user_id']);
    save_appointment(['owner_id' => $w['owner']['user_id'], 'pet_id' => $w['pet']['pet_id'], 'appointment_date' => open_day(2), 'appointment_time' => '10:00',
        'veterinarian_id' => $w['vet']['user_id'], 'status' => 'confirmed', 'services' => [$w['svc']['service_id']], 'notes' => ''], $w['staff'], $pending);
    answer_proposed_time($pending, true, $w['owner']);   // the owner approves the new time first
    change_appointment_status($pending, 'cancelled', $w['staff'], null, 'Vet called away');
    $done = make_appointment($w['pet'], ['appointment_date' => date('Y-m-d', strtotime('-1 day')), 'veterinarian_id' => $w['vet']['user_id']]);
    $missed = make_appointment($w['pet'], ['appointment_date' => date('Y-m-d', strtotime('-2 days')), 'veterinarian_id' => $w['vet']['user_id']]);
    change_appointment_status((int) $done['appointment_id'], 'completed', $w['staff']);
    change_appointment_status((int) $missed['appointment_id'], 'no-show', $w['staff']);
    $subjects = $mine();
    assert_eq(5, count($subjects), 'five emails: ' . implode(' | ', $subjects));
    foreach (['Appointment confirmed', 'New time proposed for Kulot', 'Appointment moved', 'Appointment cancelled', 'We missed Kulot'] as $i => $start) {
        assert_contains($start, $subjects[$i]);
    }
    $noShow = array_values(array_filter(sink_messages(), fn($m) => str_starts_with($m['subject'], 'We missed')))[0]['body'];
    assert_contains('marked Kulot', $noShow);
    assert_contains('as missed', $noShow);
    assert_contains('book a new time online', $noShow);
    assert_same('appointment_status', q_value("SELECT email_type FROM email_logs WHERE reference_id = ? ORDER BY email_log_id DESC LIMIT 1", [$missed['appointment_id']]));
    assert_eq(0, (int) q_value('SELECT COUNT(*) FROM email_logs WHERE reference_id = ?', [$done['appointment_id']]), 'nothing for the completed visit');
    save_setting('notify_status_changes', '0');
    $missed2 = make_appointment($w['pet'], ['appointment_date' => date('Y-m-d', strtotime('-3 days')), 'veterinarian_id' => $w['vet']['user_id']]);
    change_appointment_status((int) $missed2['appointment_id'], 'no-show', $w['staff']);
    assert_eq(0, (int) q_value('SELECT COUNT(*) FROM email_logs WHERE reference_id = ?', [$missed2['appointment_id']]), 'follows the status-change email switch');
    save_setting('notify_status_changes', '1');
});

test('reschedule: moving within its own time is fine once the owner approves, the owner is told, closed appointments cannot move', function () {
    clear_sink();
    $w = m3_world();
    $id = m3_book($w);                                       // 9:00–10:00
    $in = ['owner_id' => $w['owner']['user_id'], 'pet_id' => $w['pet']['pet_id'], 'appointment_date' => open_day(),
           'appointment_time' => '09:30', 'veterinarian_id' => $w['vet']['user_id'], 'services' => [$w['svc']['service_id']]];
    save_appointment($in, $w['staff'], $id);                 // overlaps only itself
    assert_contains('New time proposed', end(sink_messages())['subject']);
    answer_proposed_time($id, true, $w['owner']);
    assert_same('09:30:00', find_appointment($id)['appointment_time']);
    $mail = sink_messages();
    assert_contains('Appointment moved', end($mail)['subject']);
    $count = count(sink_messages());
    save_appointment(['notes' => 'Bring vaccination card'] + $in, $w['staff'], $id);   // same time: no email
    assert_eq($count, count(sink_messages()), 'no email when only the notes change');
    change_appointment_status($id, 'cancelled', $w['staff']);
    assert_throws(UserError::class, fn() => save_appointment($in, $w['staff'], $id), null, 'Only pending or confirmed');
});

// ---- Email delivery ----

test('email: if the mail server cannot be reached, the booking stands and the email is marked failed', function () {
    $GLOBALS['__config_override'] = ['mail' => ['port' => 2599, 'timeout' => 1]];
    $w = m3_world();
    $logged = capture_error_log(function () use ($w, &$id) {
        $id = m3_book($w);
    });
    assert_same('confirmed', find_appointment($id)['status_name']);
    $log = q_row('SELECT status, error_message FROM email_logs WHERE reference_id = ?', [$id]);
    assert_same('failed', $log['status']);
    assert_contains('Could not connect to the mail server', $log['error_message']);
    assert_contains('Could not connect to the mail server', $logged, 'PHP error log');
    $GLOBALS['__config_override'] = [];
    [$sent] = deliver_pending_emails();
    assert_eq(1, $sent, 'retry sends it');
    assert_same('sent', q_value('SELECT status FROM email_logs WHERE reference_id = ?', [$id]));
});

test('email: a rejected address is recorded with the server\'s answer', function () {
    $w = m3_world();
    q('UPDATE users SET email = ? WHERE user_id = ?', ['reject@example.test', $w['owner']['user_id']]);
    $logged = capture_error_log(function () use ($w, &$id) {
        $id = m3_book($w);
    });
    $log = q_row('SELECT status, error_message FROM email_logs WHERE reference_id = ?', [$id]);
    assert_same('failed', $log['status']);
    assert_contains('550', $log['error_message']);
    assert_contains('to reject@example.test failed: Mail server said: 550', $logged, 'PHP error log');
});

test('email: with no SMTP set up, emails wait in the queue and go out later', function () {
    $GLOBALS['__config_override'] = ['mail' => ['host' => '']];
    $w = m3_world();
    $id = m3_book($w);
    $log = q_row('SELECT status, error_message FROM email_logs WHERE reference_id = ?', [$id]);
    assert_same('queued', $log['status']);
    assert_contains('not set up yet', $log['error_message']);
    assert_contains('will be sent once outgoing email is set up', email_note(0));
    $GLOBALS['__config_override'] = [];
    deliver_pending_emails();
    assert_same('sent', q_value('SELECT status FROM email_logs WHERE reference_id = ?', [$id]));
});

test('email: turning confirmations off in settings stops them', function () {
    save_setting('notify_confirmations', '0');
    $w = m3_world();
    m3_book($w);
    assert_eq(0, q_value('SELECT COUNT(*) FROM email_logs'), 'emails');
});

test('email: no header injection through a pet name', function () {
    clear_sink();
    $w = m3_world();
    q('UPDATE pets SET pet_name = ? WHERE pet_id = ?', ["Max\r\nBcc: spy@example.test", $w['pet']['pet_id']]);
    m3_book($w);
    $raw = sink_messages()[0]['raw'];
    assert_false((bool) preg_match('/^Bcc:/mi', $raw), 'no Bcc header');
});

// ---- Reminders ----

test('reminders: sent once for confirmed appointments inside the window only', function () {
    save_setting('reminder_hours_before', (string) (24 * 8));   // a week ahead, so the test does not depend on the hour
    $w = m3_world();
    $soon = m3_book($w);
    $p2 = make_pet(make_owner()['user_id']);
    $pending = m3_book($w, ['owner_id' => $p2['owner_id'], 'pet_id' => $p2['pet_id'], 'status' => 'pending', 'veterinarian_id' => '', 'appointment_time' => '11:00']);
    $p3 = make_pet(make_owner()['user_id']);
    $later = m3_book($w, ['owner_id' => $p3['owner_id'], 'pet_id' => $p3['pet_id'], 'appointment_date' => open_day(12)]);
    assert_eq(1, send_due_reminders(), 'reminders created');
    assert_eq(0, send_due_reminders(), 'not repeated');
    $reminded = array_map('intval', array_column(q_all("SELECT reference_id FROM email_logs WHERE email_type = 'appointment_reminder'"), 'reference_id'));
    assert_eq([$soon], $reminded, 'only the confirmed one within the window');
    assert_false(in_array($pending, $reminded, true) || in_array($later, $reminded, true), 'others not reminded');
});

test('reminders: the command-line script runs and reports counts', function () {
    $out = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(APP_ROOT . '/bin/send-reminders.php') . ' 2>&1');
    assert_contains('reminders created:', (string) $out);
    assert_not_contains('@', (string) $out, 'no email addresses printed');
});

// ---- Owners (used by the customer portal) ----

test('owners: their bookings start as pending, for their own pets only', function () {
    $w = m3_world();
    $ownerUser = $w['owner'];
    $id = save_appointment(['pet_id' => $w['pet']['pet_id'], 'appointment_date' => open_day(), 'appointment_time' => '10:00',
        'services' => [$w['svc']['service_id']], 'status' => 'confirmed', 'veterinarian_id' => $w['vet']['user_id']], $ownerUser);
    assert_same('pending', find_appointment($id)['status_name'], 'owners cannot confirm their own booking');
    $other = make_pet(make_owner()['user_id']);
    assert_throws(UserError::class, fn() => save_appointment(['pet_id' => $other['pet_id'], 'appointment_date' => open_day(), 'appointment_time' => '11:00', 'services' => [$w['svc']['service_id']]], $ownerUser), 'pet_id', 'your own pets');
});

test('owners: can cancel their own future appointment, nothing else', function () {
    $w = m3_world();
    $id = m3_book($w);
    $stranger = make_owner();
    assert_throws(HttpError::class, fn() => change_appointment_status($id, 'cancelled', $stranger));
    assert_throws(HttpError::class, fn() => change_appointment_status($id, 'completed', $w['owner']));
    change_appointment_status($id, 'cancelled', $w['owner'], null, 'Pet is better now');
    assert_contains('cancelled by the owner] Pet is better now', find_appointment($id)['notes']);
});

// ---- Through Apache ----

function m3_http_world(): array
{
    reset_test_db('paws_e2e');
    return on_e2e_db(function () {
        $w = m3_world();
        $w['day'] = open_day();
        return $w;
    });
}

test('HTTP: owners cannot open the clinic schedule; staff see every view', function () {
    $w = m3_http_world();
    $o = on_e2e_db(fn() => make_owner(['password' => password_hash(TEST_PASSWORD, PASSWORD_DEFAULT)]));
    $c = (new TestClient())->login($o['email']);
    foreach (['appointments', 'appointments/new', 'appointments/stamp'] as $p) {
        $c->get($p);
        assert_eq(403, $c->status, $p);
    }
    $s = (new TestClient())->login($w['staff']['email']);
    foreach (['day', 'week', 'month', 'list'] as $view) {
        $s->get('appointments?view=' . $view . '&date=' . $w['day']);
        assert_eq(200, $s->status, $view);
    }
});

test('HTTP: free times come back as JSON and leave out taken slots', function () {
    $w = m3_http_world();
    on_e2e_db(fn() => m3_book($w, ['appointment_date' => $w['day']]));
    $c = (new TestClient())->login($w['staff']['email']);
    $c->get('appointments/slots?date=' . $w['day'] . '&vet=' . $w['vet']['user_id'] . '&services[]=' . $w['svc']['service_id']);
    $data = json_decode($c->body, true);
    $values = array_column($data['slots'], 'value');
    assert_eq(60, $data['length'], 'visit length');
    assert_false(in_array('09:00', $values, true) || in_array('09:30', $values, true) || in_array('08:30', $values, true), '8:30, 9:00 and 9:30 overlap the booking');
    assert_true(in_array('10:00', $values, true), '10:00 free');
    $c->get('appointments/slots?date=' . next_sunday());
    assert_contains('closed on Sundays', json_decode($c->body, true)['message']);
});

test('HTTP: booking through the form saves it and says whether the email went', function () {
    $w = m3_http_world();
    $c = (new TestClient())->login($w['staff']['email']);
    $c->get('appointments/new');
    $c->post('appointments/new', ['owner_id' => $w['owner']['user_id'], 'pet_id' => $w['pet']['pet_id'], 'appointment_date' => $w['day'],
        'appointment_time' => '13:00', 'veterinarian_id' => $w['vet']['user_id'], 'status' => 'confirmed', 'services' => [$w['svc']['service_id']], 'notes' => 'Limping']);
    assert_eq(303, $c->status, 'redirect');
    $c->get(substr(parse_url($c->location(), PHP_URL_PATH), strlen('/paws-e2e/')));
    assert_contains('Appointment added. An email was sent to the owner.', $c->body);
    assert_contains('Full checkup', $c->body);
});

test('HTTP: two people booking the same slot at the same moment get one booking', function () {
    $w = m3_http_world();
    $p2 = on_e2e_db(fn() => make_pet(make_owner()['user_id']));
    $staff2 = on_e2e_db(fn() => make_user(ROLE_STAFF));
    $clients = [(new TestClient())->login($w['staff']['email']), (new TestClient())->login($staff2['email'])];
    $pets = [$w['pet'], $p2];
    $mh = curl_multi_init();
    $handles = [];
    foreach ($clients as $i => $c) {
        $c->get('appointments/new');
        $fields = http_build_query(['_csrf' => $c->csrf(), 'owner_id' => $pets[$i]['owner_id'], 'pet_id' => $pets[$i]['pet_id'], 'appointment_date' => $w['day'],
            'appointment_time' => '14:00', 'veterinarian_id' => $w['vet']['user_id'], 'status' => 'confirmed', 'services' => [$w['svc']['service_id']]]);
        $h = curl_init($c->base . '/appointments/new');
        curl_setopt_array($h, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Cookie: ' . $c->cookieHeader()]]);
        curl_multi_add_handle($mh, $h);
        $handles[] = $h;
    }
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh, 0.2);
    } while ($running);
    $codes = array_map(fn($h) => curl_getinfo($h, CURLINFO_RESPONSE_CODE), $handles);
    sort($codes);
    assert_eq([303, 422], $codes, 'one saved, one refused');
    assert_eq(1, on_e2e_db(fn() => q_value("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND appointment_time = '14:00:00'", [$w['day']])), 'bookings at 2:00 PM');
});

test('HTTP: status changes go through POST with a valid token only', function () {
    $w = m3_http_world();
    $id = on_e2e_db(fn() => m3_book($w, ['appointment_date' => $w['day'], 'appointment_time' => '15:00']));
    $c = (new TestClient())->login($w['staff']['email']);
    $c->get("appointments/$id");
    $c->post("appointments/$id/status", ['to' => 'cancelled', '_csrf' => 'wrong'], false);
    assert_eq(403, $c->status, 'bad token');
    assert_same('confirmed', on_e2e_db(fn() => find_appointment($id)['status_name']), 'unchanged');
    $c->get("appointments/$id");
    $c->post("appointments/$id/status", ['to' => 'cancelled', 'reason' => '<b>Typhoon</b>']);
    $c->get("appointments/$id");
    assert_contains('Appointment cancelled.', $c->body);
    assert_contains('&lt;b&gt;Typhoon&lt;/b&gt;', $c->body, 'reason escaped');
});

test('free times: the veterinarians are read once, not once per time', function () {
    make_user(ROLE_VET);
    $day = date('Y-m-d', strtotime('next wednesday'));
    $slots = [];
    $n = count_queries(function () use ($day, &$slots) { $slots = available_slots($day, 30); });
    assert_true(count($slots) > 5, 'the day has free times: ' . count($slots));
    assert_true($n <= 4, "queries for the whole day: $n");
});

test('performance indexes exist for the columns the dashboard and open schedules read', function () {
    $has = fn($t, $i) => (bool) q_value('SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1', [$t, $i]);
    assert_true($has('pets', 'ix_pets_verification'), 'pets.verification_status');
    assert_true($has('appointments', 'ix_appt_updated'), 'appointments.updated_at');
});
