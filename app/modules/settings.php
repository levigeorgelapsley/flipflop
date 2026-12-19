<?php
declare(strict_types=1);

// Module 8: Settings (Tables 30–31, Figures 40 and 51; Table 53 for clinic_settings).
// User management, clinic information and hours, notification switches and the email log are for the
// veterinarian (administrator) only. "My account" is open to every clinic user.
// SMTP host, user and password are never stored here: they live only in config/config.php.

const SETTINGS_TABS = [
    'users' => ['Users', 'users'],
    'clinic' => ['Clinic and hours', 'home'],
    'notifications' => ['Notifications', 'mail'],
    'email' => ['Email log', 'clock'],
    'profile' => ['My account', 'user'],
];
const SLOT_LENGTHS = [15, 20, 30, 45, 60];
const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

/** What each clinic role may do, shown beside the user list (Table 30: "show assigned roles and permissions"). */
const ROLE_PERMISSIONS = [
    ROLE_VET => ['Everything clinic staff can do', 'Reports and the clinic totals: earnings and amounts owed', 'Medical records: write diagnoses, treatments and prescriptions', 'Settings: users, clinic hours, notifications and the email log', 'Low stock alerts by email'],
    ROLE_STAFF => ['Appointments: add, confirm, reschedule, cancel', 'Pets and owners: add, edit, verify pets added online', 'Billing and payments, inventory (no clinic totals or reports)', 'Medical records: read only'],
];

// ---------------- User management (Table 30) ----------------

function clinic_users(string $term = '', string $role = '', string $status = ''): array
{
    $where = ["role IN ('veterinarian','staff')"];
    $params = [];
    if (in_array($role, [ROLE_VET, ROLE_STAFF], true)) {
        $where[] = 'role = ?';
        $params[] = $role;
    }
    if (in_array($status, ['active', 'inactive'], true)) {
        $where[] = 'status = ?';
        $params[] = $status;
    }
    if (($term = trim($term)) !== '') {
        // Forgiving search: any word may match any of the name, username or email.
        foreach (preg_split('/\s+/', $term) as $w) {
            $where[] = '(first_name LIKE ? OR last_name LIKE ? OR username LIKE ? OR email LIKE ?)';
            array_push($params, "%$w%", "%$w%", "%$w%", "%$w%");
        }
    }
    return q_all('SELECT user_id, username, first_name, last_name, email, contact_number, role, status, created_at FROM users WHERE '
        . implode(' AND ', $where) . " ORDER BY status = 'inactive', role = 'staff', last_name, first_name", $params);
}

function find_clinic_user(int $id): array
{
    $u = q_row("SELECT * FROM users WHERE user_id = ? AND role IN ('veterinarian','staff')", [$id]);
    if (!$u) {
        abort(404, 'That user was not found.');
    }
    return $u;
}

function clinic_user_rules(): array
{
    return [
        'first_name' => ['first name', 'required|max:50'],
        'last_name' => ['last name', 'required|max:50'],
        'email' => ['email address', 'required|email|max:100'],
        'username' => ['username', 'required|max:50'],
        'contact_number' => ['phone number', 'phone|max:20'],
        'role' => ['role', 'required|in:veterinarian,staff'],
        'status' => ['status', 'required|in:active,inactive'],
    ];
}

/** Field errors for a username: 3–50 letters, digits, dots, dashes or underscores, not taken. */
function username_errors(string $username, int $exceptId): array
{
    if ($username === '') {
        return [];
    }
    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        return ['username' => 'Use 3 to 50 letters, numbers, dots, dashes or underscores, with no spaces.'];
    }
    if (q_value('SELECT 1 FROM users WHERE username = ? AND user_id <> ?', [$username, $exceptId])) {
        return ['username' => 'Someone else already has this username. Try another.'];
    }
    return [];
}

/** Other active veterinarians besides $id: the clinic must always keep one administrator. */
function other_active_vets(int $id): int
{
    return (int) q_value("SELECT COUNT(*) FROM users WHERE role = 'veterinarian' AND status = 'active' AND user_id <> ?", [$id]);
}

/** Create or update a veterinarian or staff account. Returns the user id. */
function save_clinic_user(array $input, array $admin, ?int $id = null): int
{
    $existing = $id ? find_clinic_user($id) : null;
    $errors = [];
    try {
        $v = validate($input, clinic_user_rules());
    } catch (UserError $e) {
        $errors = $e->fieldErrors;
        $v = array_map(fn($x) => is_string($x) ? trim($x) : $x, $input);
    }
    $errors += username_errors((string) ($v['username'] ?? ''), $id ?? 0);
    if (!isset($errors['email']) && ($v['email'] ?? '') !== '' && q_value('SELECT 1 FROM users WHERE email = ? AND user_id <> ?', [mb_strtolower((string) $v['email']), $id ?? 0])) {
        $errors['email'] = 'Another account already uses this email address.';
    }
    $pw = (string) ($input['password'] ?? '');
    if ($id === null || $pw !== '' || (string) ($input['password_confirm'] ?? '') !== '') {
        $errors += new_password_errors($input);
    }
    if ($id !== null && $id === (int) $admin['user_id']) {
        if (($v['role'] ?? '') !== $existing['role']) {
            $errors['role'] = 'You cannot change your own role. Another veterinarian can.';
        }
        if (($v['status'] ?? '') !== 'active') {
            $errors['status'] = 'You cannot turn off your own account.';
        }
    }
    if ($existing && $existing['role'] === ROLE_VET && $existing['status'] === 'active'
        && (($v['role'] ?? '') !== ROLE_VET || ($v['status'] ?? '') !== 'active') && other_active_vets($id) === 0) {
        $errors['role'] ??= 'The clinic needs at least one active veterinarian to manage settings. Add another first.';
    }
    if ($errors) {
        throw new UserError('Please fix the highlighted fields.', $errors);
    }
    $data = [
        'first_name' => $v['first_name'], 'last_name' => $v['last_name'], 'email' => $v['email'], 'username' => $v['username'],
        'contact_number' => $v['contact_number'], 'role' => $v['role'], 'status' => $v['status'],
    ];
    if ($pw !== '') {
        $data['password'] = password_hash($pw, PASSWORD_DEFAULT);
    }
    if ($id === null) {
        return insert('users', $data);
    }
    update('users', $data, "user_id = ? AND role IN ('veterinarian','staff')", [$id]);
    return $id;
}

/** Remove an account with no history. Accounts that made records are turned off instead, to keep the records' authors. */
function delete_clinic_user(int $id, array $admin): void
{
    $u = find_clinic_user($id);
    if ($id === (int) $admin['user_id']) {
        throw new UserError('You cannot remove your own account.');
    }
    if ($u['role'] === ROLE_VET && $u['status'] === 'active' && other_active_vets($id) === 0) {
        throw new UserError('The clinic needs at least one active veterinarian.');
    }
    try {
        transaction(function () use ($id) {
            q('DELETE FROM login_attempts WHERE email = (SELECT email FROM users WHERE user_id = ?)', [$id]);
            q("DELETE FROM users WHERE user_id = ? AND role IN ('veterinarian','staff')", [$id]);
        });
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? 0) === 1451) {   // a foreign key still points at this user
            throw new UserError(full_name($u) . ' has records in the system (appointments, bills, medical records or stock changes), so the account cannot be removed. Turn it off instead: they will no longer be able to log in, and their name stays on those records.');
        }
        throw $e;
    }
}

// ---------------- System preferences (Table 31) ----------------

/** Validate and save the clinic information, hours and visit length. Returns a note on bookings now outside the hours. */
function save_clinic_settings(array $input): string
{
    $errors = [];
    try {
        $v = validate($input, [
            'clinic_name' => ['clinic name', 'required|max:150'],
            'clinic_address' => ['address', 'max:255'],
            'clinic_contact_number' => ['phone number', 'phone|max:20'],
            'clinic_email' => ['email address', 'email|max:100'],
            'opening_time' => ['opening time', 'required|time'],
            'closing_time' => ['closing time', 'required|time'],
            'appointment_duration' => ['appointment length', 'required|in:' . implode(',', SLOT_LENGTHS)],
        ]);
    } catch (UserError $e) {
        $errors = $e->fieldErrors;
        $v = null;
    }
    $days = array_values(array_unique(array_filter(array_map('intval', (array) ($input['open_days'] ?? [])), fn($d) => $d >= 1 && $d <= 7)));
    sort($days);
    if (!$days) {
        $errors['open_days'] = 'Choose at least one day the clinic is open.';
    }
    if ($v && !isset($errors['closing_time']) && tmin($v['closing_time']) - tmin($v['opening_time']) < (int) $v['appointment_duration']) {
        $errors['closing_time'] = 'The closing time must be after the opening time, with room for at least one appointment.';
    }
    // A day can have its own hours. Both empty: the usual hours.
    $own = [];
    foreach (array_keys(WEEKDAYS) as $n) {
        $o = trim((string) ($input["day_open_$n"] ?? ''));
        $c = trim((string) ($input["day_close_$n"] ?? ''));
        if ($o === '' && $c === '') {
            $own[$n] = '';
            continue;
        }
        $day = WEEKDAYS[$n];
        if ($o === '' || !valid_time($o)) {
            $errors["day_open_$n"] = "Enter the time the clinic opens on {$day}s, or clear both times to use the usual hours.";
        }
        if ($c === '' || !valid_time($c)) {
            $errors["day_close_$n"] = "Enter the time the clinic closes on {$day}s, or clear both times to use the usual hours.";
        }
        if (!isset($errors["day_open_$n"]) && !isset($errors["day_close_$n"])) {
            if ($v && tmin($c) - tmin($o) < (int) $v['appointment_duration']) {
                $errors["day_close_$n"] = "On {$day}s the closing time must be after the opening time, with room for at least one appointment.";
            }
            $own[$n] = substr($o, 0, 5) . '-' . substr($c, 0, 5);
        }
    }
    if ($errors) {
        throw new UserError('Please fix the highlighted fields.', $errors);
    }
    transaction(function () use ($v, $days, $own) {
        foreach ($v as $k => $val) {
            save_setting($k, (string) ($val ?? ''));
        }
        save_setting('open_days', implode(',', $days));
        foreach ($own as $n => $range) {
            save_setting("hours_$n", $range);
        }
    });
    $outside = appointments_outside_hours();
    return $outside ? sprintf(' %d upcoming appointment%s now fall%s outside the opening hours. They were kept; check them on the schedule.', $outside, $outside === 1 ? '' : 's', $outside === 1 ? 's' : '') : '';
}

/** Upcoming pending or confirmed appointments on a closed day or outside the opening hours. */
function appointments_outside_hours(): int
{
    $h = clinic_hours();
    $n = 0;
    foreach (q_all("SELECT a.appointment_date, a.appointment_time FROM appointments a JOIN appointment_status s ON s.status_id = a.status_id
                    WHERE s.status_name IN ('pending','confirmed') AND a.appointment_date >= CURDATE()") as $a) {
        $t = tmin($a['appointment_time']);
        $dow = (int) date('N', strtotime($a['appointment_date']));
        if (!in_array($dow, $h['days'], true) || $t < $h['by_day'][$dow]['open'] || $t >= $h['by_day'][$dow]['close']) {
            $n++;
        }
    }
    return $n;
}

const NOTIFY_SWITCHES = [
    'notify_confirmations' => ['Booking confirmations', 'Email owners when they request an appointment and when it is confirmed.'],
    'notify_status_changes' => ['Appointment changes', 'Email owners when an appointment is cancelled, rescheduled or marked a no-show. Never sent for completed visits.'],
    'notify_reminders' => ['Appointment reminders', 'Email owners before a confirmed visit.'],
    'notify_billing' => ['Bills and receipts', 'Email owners their billing statement and a receipt for each payment.'],
    'notify_low_stock' => ['Low stock alerts', 'Email the veterinarians when an item reaches its reorder level.'],
];

function save_notification_settings(array $input): void
{
    $v = validate($input, [
        'mail_from_name' => ['sender name', 'required|max:100'],
        'mail_from_email' => ['sender address', 'email|max:100'],
        'reminder_hours_before' => ['reminder time', 'required|in:2,6,12,24,48,72'],
    ]);
    transaction(function () use ($v, $input) {
        foreach ($v as $k => $val) {
            save_setting($k, (string) ($val ?? ''));
        }
        foreach (array_keys(NOTIFY_SWITCHES) as $k) {
            save_setting($k, !empty($input[$k]) ? '1' : '0');
        }
    });
}

/** Outgoing email status from config/config.php, without the username or password. */
function mail_status(): array
{
    $c = config('mail') ?? [];
    return [
        'configured' => mail_configured(),
        'host' => (string) ($c['host'] ?? ''),
        'port' => (int) ($c['port'] ?? 0),
        'encryption' => (string) ($c['encryption'] ?? ''),
    ];
}

function email_log(string $status = '', int $limit = 100): array
{
    $ok = in_array($status, ['queued', 'sent', 'failed', 'skipped'], true);
    return q_all('SELECT email_log_id, recipient_email, email_type, subject, status, error_message, created_at, sent_at FROM email_logs'
        . ($ok ? ' WHERE status = ?' : '') . ' ORDER BY email_log_id DESC LIMIT ' . (int) $limit, $ok ? [$status] : []);
}

function settings_page(string $tab, string $view, array $data): string
{
    return render($view, $data + ['tab' => $tab, 'title' => $data['title'] ?? SETTINGS_TABS[$tab][0]]);
}

// ---------------- Routes ----------------

route('GET', '/settings', function () {
    require_role(ROLE_VET);
    redirect('settings/users');
});

route('GET', '/settings/users', function () {
    $admin = require_role(ROLE_VET);
    $term = query_param('q');
    $role = query_param('role');
    $status = query_param('status');
    return settings_page('users', 'settings/users', ['admin' => $admin, 'rows' => clinic_users($term, $role, $status), 'term' => $term, 'role' => $role, 'status' => $status]);
});

$userForm = function (?int $id = null) {
    $admin = require_role(ROLE_VET);
    $u = $id ? find_clinic_user($id) : null;
    return with_form(
        function () use ($admin, $id) {
            $newId = save_clinic_user($_POST, $admin, $id);
            flash('success', $id ? 'User saved.' . ((string) input('password') !== '' ? ' The new password works from now on; tell them in person.' : '') : 'User added. Give them their email address and password in person.');
            redirect('settings/users' . ($id ? '' : '?q=' . rawurlencode((string) q_value('SELECT username FROM users WHERE user_id = ?', [$newId]))));
        },
        function ($errors, $state) use ($u, $id, $admin) {
            unset($GLOBALS['__old']['password'], $GLOBALS['__old']['password_confirm']);
            return settings_page('users', 'settings/user_form', ['title' => $id ? 'Edit user' : 'Add user', 'u' => $u, 'admin' => $admin, 'errors' => $errors, 'state' => $state]);
        }
    );
};
route('GET', '/settings/users/new', fn() => $userForm());
route('POST', '/settings/users/new', fn() => $userForm());
route('GET', '/settings/users/{id}/edit', fn($id) => $userForm((int) $id));
route('POST', '/settings/users/{id}/edit', fn($id) => $userForm((int) $id));

route('POST', '/settings/users/{id}/delete', function ($id) {
    $admin = require_role(ROLE_VET);
    try {
        $name = full_name(find_clinic_user((int) $id));
        delete_clinic_user((int) $id, $admin);
        flash('success', "$name was removed.");
        redirect('settings/users');
    } catch (UserError $e) {
        flash('error', $e->getMessage());
        redirect('settings/users/' . (int) $id . '/edit');
    }
});

$clinicForm = function () {
    require_role(ROLE_VET);
    return with_form(
        function () {
            $note = save_clinic_settings($_POST);
            flash('success', 'Clinic settings saved. New bookings use them from now on.' . $note);
            redirect('settings/clinic');
        },
        fn($errors, $state) => settings_page('clinic', 'settings/clinic', ['errors' => $errors, 'state' => $state, 's' => settings_all(), 'outside' => appointments_outside_hours()])
    );
};
route('GET', '/settings/clinic', fn() => $clinicForm());
route('POST', '/settings/clinic', fn() => $clinicForm());

$notifyForm = function () {
    require_role(ROLE_VET);
    return with_form(
        function () {
            save_notification_settings($_POST);
            flash('success', 'Notification settings saved.');
            redirect('settings/notifications');
        },
        fn($errors, $state) => settings_page('notifications', 'settings/notifications', ['errors' => $errors, 'state' => $state, 's' => settings_all(), 'mail' => mail_status()])
    );
};
route('GET', '/settings/notifications', fn() => $notifyForm());
route('POST', '/settings/notifications', fn() => $notifyForm());

route('GET', '/settings/email', function () {
    require_role(ROLE_VET);
    $status = query_param('status');
    $counts = [];
    foreach (q_all('SELECT status, COUNT(*) AS n FROM email_logs GROUP BY status') as $r) {
        $counts[$r['status']] = (int) $r['n'];
    }
    return settings_page('email', 'settings/email', ['rows' => email_log($status), 'status' => $status, 'counts' => $counts, 'mail' => mail_status()]);
});

route('POST', '/settings/email/send', function () {
    require_role(ROLE_VET);
    if (!mail_configured()) {
        flash('error', 'Outgoing email is not set up yet, so nothing can be sent. The emails stay in the log and go out once the details are added to config/config.php.');
        redirect('settings/email');
    }
    [$sent, $failed, $waiting] = deliver_pending_emails(200);
    flash($failed ? 'error' : 'success', sprintf('Sent %d. Failed %d. Still waiting %d.', $sent, $failed, $waiting) . ($failed ? ' Open a failed email to see why.' : ''));
    redirect('settings/email');
});

// My account for clinic users (owners use /portal/profile).
route('GET', '/settings/profile', fn() => profile_page(require_staff(), 'settings/profile'));
route('POST', '/settings/profile', fn() => profile_page(require_staff(), 'settings/profile'));

/** A clinic user's profile photo: visible to clinic staff only. */
route('GET', '/users/{id}/photo', function ($id) {
    require_staff();
    $u = q_row("SELECT photo FROM users WHERE user_id = ? AND role IN ('veterinarian','staff')", [(int) $id]);
    send_photo('users', $u['photo'] ?? null);
});
