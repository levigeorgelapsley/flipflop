<?php
declare(strict_types=1);

// Module 7: Customer Portal (Tables 27–29; Figure 16 "Customer's Portal").
// Pet owners register, confirm their email, add their own pets (verified by staff at the visit),
// request appointments, cancel them, view their pets' records read-only, and see their bills.
//
// Registration never says whether an email is already on file: the reply on screen is the same,
// and the email itself tells the owner what to do next. An owner the clinic added earlier (no
// password yet) claims that record through a set-up link sent to their email, so nobody can take
// over someone else's record by typing their address.

// Sign-ups share login_attempts with the marker email 'register' (not a valid address), which the login limit ignores.
const REGISTER_MAX_PER_IP = 10;   // per LOGIN_WINDOW_MINUTES
const VERIFY_LINK_HOURS = 48;

function registration_enabled(): bool
{
    return true;
}

function register_rules(): array
{
    return [
        'first_name' => ['first name', 'required|max:50'],
        'last_name' => ['last name', 'required|max:50'],
        'email' => ['email address', 'required|email|max:100'],
        'contact_number' => ['phone number', 'required|phone|max:20'],
    ];
}

/** Check a new password and its confirmation. Returns field errors. */
function new_password_errors(array $input, string $field = 'password'): array
{
    $pw = (string) ($input[$field] ?? '');
    $errors = [];
    if ($pw === '') {
        $errors[$field] = 'Enter a password.';
    } elseif ($p = password_problem($pw)) {
        $errors[$field] = $p;
    }
    if (!$errors && (string) ($input[$field . '_confirm'] ?? '') !== $pw) {
        $errors[$field . '_confirm'] = 'The two passwords do not match.';
    }
    return $errors;
}

/**
 * Register a pet owner (Table 27). Returns what happened, for tests and logs:
 * 'created' (new pending account), 'claim' (clinic record, set-up link sent), 'resent' (still pending),
 * or 'exists' (already registered: a reminder email). The screen shows the same message for all four.
 */
function register_owner(array $input, ?string $ip = null): string
{
    $ip ??= client_ip();
    $since = date('Y-m-d H:i:s', time() - LOGIN_WINDOW_MINUTES * 60);
    if ((int) q_value("SELECT COUNT(*) FROM login_attempts WHERE email = 'register' AND ip_address = ? AND attempted_at >= ?", [$ip, $since]) >= REGISTER_MAX_PER_IP) {
        throw new UserError('Too many sign-ups from this connection. Wait ' . LOGIN_WINDOW_MINUTES . ' minutes, then try again.');
    }
    $errors = [];
    try {
        $v = validate($input, register_rules());
    } catch (UserError $e) {
        $errors = $e->fieldErrors;
    }
    $errors += new_password_errors($input);
    if ($errors) {
        throw new UserError('Please fix the highlighted fields.', $errors);
    }
    insert('login_attempts', ['email' => 'register', 'ip_address' => $ip]);
    $email = mb_strtolower($v['email']);
    $existing = q_row('SELECT * FROM users WHERE email = ?', [$email]);
    $clinic = setting('clinic_name', 'Paws, Beaks & Hooves Veterinary Clinic');

    if (!$existing) {
        $id = insert('users', [
            'username' => unique_username($email), 'password' => password_hash((string) $input['password'], PASSWORD_DEFAULT),
            'first_name' => $v['first_name'], 'last_name' => $v['last_name'], 'email' => $email, 'contact_number' => $v['contact_number'],
            'role' => ROLE_OWNER, 'status' => 'pending',
        ]);
        send_verification_email(q_row('SELECT * FROM users WHERE user_id = ?', [$id]));
        return 'created';
    }
    if ($existing['role'] === ROLE_OWNER && $existing['password'] === null) {
        $link = absolute_url('account/setup/' . sign_link_token('setup', $existing, VERIFY_LINK_HOURS * 3600));
        send_email('verification', (int) $existing['user_id'], $existing['email'], "Set up your $clinic account", email_body($existing['first_name'], [
            "The clinic already has your details on file, so your online account will use that record, with your pets and visits.",
            "To finish, choose your password here (the link works for " . VERIFY_LINK_HOURS . " hours):\n$link",
            "If you did not ask for an account, you can ignore this email.",
        ]), (int) $existing['user_id']);
        return 'claim';
    }
    if ($existing['status'] === 'pending') {
        send_verification_email($existing);
        return 'resent';
    }
    send_email('verification', (int) $existing['user_id'], $existing['email'], "You already have a $clinic account", email_body($existing['first_name'], [
        "Someone (probably you) tried to create an account with this email address, but you already have one.",
        "Log in here: " . absolute_url('login'),
        "If you have forgotten your password, please call or visit the clinic and the staff will help you.",
    ]), (int) $existing['user_id']);
    return 'exists';
}

function send_verification_email(array $user): int
{
    $clinic = setting('clinic_name', 'Paws, Beaks & Hooves Veterinary Clinic');
    $link = absolute_url('verify/' . sign_link_token('verify', $user, VERIFY_LINK_HOURS * 3600));
    return send_email('verification', (int) $user['user_id'], $user['email'], "Confirm your email for $clinic", email_body($user['first_name'], [
        "Thank you for creating an account. Please confirm your email address with this link (it works for " . VERIFY_LINK_HOURS . " hours):\n$link",
        "After that you can log in to add your pets, request appointments and see your pets' records.",
        "If you did not create this account, you can ignore this email.",
    ]), (int) $user['user_id']);
}

function send_welcome_email(array $user): int
{
    $clinic = setting('clinic_name', 'Paws, Beaks & Hooves Veterinary Clinic');
    return send_email('verification', (int) $user['user_id'], $user['email'], "Welcome to $clinic", email_body($user['first_name'], [
        "Your account is ready. Log in at " . absolute_url('login') . '.',
        "You can add your pets, request appointments, see your pets' medical records and your bills. The clinic checks the details of pets you add at their first visit.",
    ]), (int) $user['user_id']);
}

/** Confirm a new account from its email link. Returns the user, or null for a bad or used link. */
function confirm_email(string $token): ?array
{
    $user = read_link_token('verify', $token);
    if (!$user || $user['status'] !== 'pending' || $user['role'] !== ROLE_OWNER) {
        return null;
    }
    update('users', ['status' => 'active'], "user_id = ? AND status = 'pending'", [$user['user_id']]);
    send_welcome_email($user);
    return $user;
}

/** Staff turn on an owner's account by hand (for when the email cannot reach them). */
function activate_owner_account(int $ownerId): void
{
    $n = update('users', ['status' => 'active'], "user_id = ? AND role = 'owner' AND status = 'pending'", [$ownerId]);
    if ($n === 0) {
        throw new UserError('This account is not waiting for activation.');
    }
}

/** Account state for the staff owner page. */
function owner_account_state(array $owner): string
{
    if ($owner['password'] === null) {
        return 'none';
    }
    return $owner['status'];   // pending, active or inactive
}

// ---------------- Portal data ----------------

function portal_pets(int $ownerId): array
{
    return q_all('SELECT p.*, pt.type_name, b.breed_name FROM pets p JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id
                  LEFT JOIN breeds b ON b.breed_id = p.breed_id WHERE p.owner_id = ? ORDER BY p.pet_name', [$ownerId]);
}

/** One of the owner's own pets, or 404 (never reveals other owners' pets). */
function portal_pet(array $owner, int $petId): array
{
    $pet = q_row('SELECT pet_id, owner_id FROM pets WHERE pet_id = ?', [$petId]);
    if (!$pet || (int) $pet['owner_id'] !== (int) $owner['user_id']) {
        abort(404, 'That pet was not found.');
    }
    return find_pet($petId);
}

function portal_appointments(int $ownerId, ?int $petId = null): array
{
    $rows = q_all('SELECT a.appointment_id, a.appointment_date, a.appointment_time, a.proposed_date, a.proposed_time, a.notes, s.status_name, p.pet_id, p.pet_name,
                          v.first_name AS vet_first_name, v.last_name AS vet_last_name,
                          (SELECT GROUP_CONCAT(sv.service_name ORDER BY sv.service_name SEPARATOR \', \') FROM appointment_services x JOIN services sv ON sv.service_id = x.service_id WHERE x.appointment_id = a.appointment_id) AS services
                   FROM appointments a JOIN appointment_status s ON s.status_id = a.status_id JOIN pets p ON p.pet_id = a.pet_id
                   LEFT JOIN users v ON v.user_id = a.veterinarian_id
                   WHERE a.owner_id = ?' . ($petId ? ' AND a.pet_id = ?' : '') . '
                   ORDER BY a.appointment_date DESC, a.appointment_time DESC', $petId ? [$ownerId, $petId] : [$ownerId]);
    $now = time();
    $upcoming = [];
    $past = [];
    foreach ($rows as $r) {
        $start = strtotime($r['appointment_date'] . ' ' . $r['appointment_time']);
        $r['can_cancel'] = in_array($r['status_name'], APPT_ACTIVE, true) && $start > $now;
        if (in_array($r['status_name'], APPT_ACTIVE, true) && $start > $now - 3600) {
            $upcoming[] = $r;
        } else {
            $past[] = $r;
        }
    }
    return [array_reverse($upcoming), $past];
}

function portal_bills(int $ownerId): array
{
    $rows = q_all('SELECT b.bill_id, b.billing_date, b.due_date, b.total_amount, b.payment_status, ' . bill_balance_sql() . ' AS balance, p.pet_name
                   FROM bills b LEFT JOIN pets p ON p.pet_id = b.pet_id
                   WHERE b.owner_id = ? ORDER BY b.billing_date DESC, b.bill_id DESC', [$ownerId]);
    foreach ($rows as &$r) {
        $r['code'] = invoice_code((int) $r['bill_id']);
        $r['overdue'] = $r['payment_status'] !== 'paid' && $r['due_date'] !== null && $r['due_date'] < date('Y-m-d');
    }
    return $rows;
}

/** Vaccinations on file, newest first (Table 29 "vaccination records"). */
function vaccination_history(array $records): array
{
    return array_values(array_filter($records, fn($r) => $r['record_type'] === 'vaccination'));
}

// ---------------- Routes: registration and links (public) ----------------

$registerPage = function () {
    if ($u = current_user()) {
        redirect(home_path_for($u));
    }
    return with_form(
        function () {
            register_owner($_POST);
            $_SESSION['registered_email'] = mb_strtolower((string) input('email'));
            redirect('register/check-email');
        },
        function ($errors, $state) {
            unset($GLOBALS['__old']['password'], $GLOBALS['__old']['password_confirm']);
            return render('portal/register', ['title' => 'Create an account', 'errors' => $errors, 'state' => $state], 'layout_public');
        }
    );
};
route('GET', '/register', fn() => $registerPage());
route('POST', '/register', fn() => $registerPage());

route('GET', '/register/check-email', function () {
    $email = (string) ($_SESSION['registered_email'] ?? '');
    if ($email === '') {
        redirect('register');
    }
    return render('portal/check_email', ['title' => 'Check your email', 'email' => $email, 'mailReady' => mail_configured()], 'layout_public');
});

route('GET', '/verify/{token}', function ($token) {
    $user = confirm_email($token);
    if (!$user) {
        return render('portal/link_problem', ['title' => 'Link not valid'], 'layout_public');
    }
    flash('success', 'Your email is confirmed. Log in to get started.');
    redirect('login');
});

$setupPage = function (string $token) {
    $user = read_link_token('setup', $token);
    if (!$user || $user['password'] !== null || $user['role'] !== ROLE_OWNER) {
        return render('portal/link_problem', ['title' => 'Link not valid'], 'layout_public');
    }
    return with_form(
        function () use ($user) {
            if ($errors = new_password_errors($_POST)) {
                throw new UserError('Please fix the highlighted fields.', $errors);
            }
            update('users', ['password' => password_hash((string) $_POST['password'], PASSWORD_DEFAULT), 'status' => 'active'], 'user_id = ? AND password IS NULL', [$user['user_id']]);
            send_welcome_email($user);
            flash('success', 'Your password is set. Log in to get started.');
            redirect('login');
        },
        fn($errors, $state) => render('portal/setup', ['title' => 'Set your password', 'user' => $user, 'errors' => $errors, 'state' => $state, 'token' => $token], 'layout_public')
    );
};
route('GET', '/account/setup/{token}', fn($t) => $setupPage($t));
route('POST', '/account/setup/{token}', fn($t) => $setupPage($t));

// Staff: activate an owner's account by hand.
route('POST', '/owners/{id}/activate', function ($id) {
    require_staff();
    try {
        activate_owner_account((int) $id);
        flash('success', 'Account activated. The owner can log in now.');
    } catch (UserError $e) {
        flash('error', $e->getMessage());
    }
    redirect('owners/' . (int) $id);
});

// ---------------- Routes: the portal (owners only) ----------------

route('GET', '/portal', function () {
    $user = require_role(ROLE_OWNER);
    [$upcoming] = portal_appointments((int) $user['user_id']);
    $bills = array_values(array_filter(portal_bills((int) $user['user_id']), fn($b) => $b['payment_status'] !== 'paid'));
    return render('portal/home', [
        'title' => 'Home', 'user' => $user, 'pets' => portal_pets((int) $user['user_id']), 'upcoming' => $upcoming,
        'owing' => $bills, 'balance' => from_cents(array_sum(array_map(fn($b) => to_cents($b['balance']), $bills))),
    ]);
});

route('GET', '/portal/pets', function () {
    $user = require_role(ROLE_OWNER);
    return render('portal/pets', ['title' => 'My pets', 'pets' => portal_pets((int) $user['user_id'])]);
});

$portalPetForm = function (?int $id = null) {
    $user = require_role(ROLE_OWNER);
    $pet = $id ? portal_pet($user, $id) : null;
    return with_form(
        function () use ($id, $user) {
            validate($_POST, pet_rules(false));     // check the form before storing any photo
            $photo = save_photo('photo', 'pets');
            $newId = save_pet($_POST, $user, $id, $photo);
            flash('success', $id ? 'Pet details saved.' : 'Pet added. The clinic will check the details at the first visit.');
            redirect('portal/pets/' . $newId);
        },
        fn($errors, $state) => render('pets/form', [
            'title' => $id ? 'Edit pet' : 'Add a pet', 'pet' => $pet, 'errors' => $errors, 'state' => $state,
            'types' => pet_type_options(), 'breeds' => breeds_by_type(), 'chooseOwner' => false,
            'action' => $id ? url("portal/pets/$id/edit") : url('portal/pets/new'),
            'cancel' => $id ? url("portal/pets/$id") : url('portal/pets'), 'scripts' => ['pet-form'],
        ])
    );
};
route('GET', '/portal/pets/new', fn() => $portalPetForm());
route('POST', '/portal/pets/new', fn() => $portalPetForm());
route('GET', '/portal/pets/{id}/edit', fn($id) => $portalPetForm((int) $id));
route('POST', '/portal/pets/{id}/edit', fn($id) => $portalPetForm((int) $id));

route('GET', '/portal/pets/{id}', function ($id) {
    $user = require_role(ROLE_OWNER);
    $pet = portal_pet($user, (int) $id);
    $history = pet_medical_history((int) $pet['pet_id']);
    [$upcoming, $past] = portal_appointments((int) $user['user_id'], (int) $pet['pet_id']);
    return render('portal/pet', ['title' => $pet['pet_name'], 'pet' => $pet, 'history' => $history, 'vaccinations' => vaccination_history($history), 'upcoming' => $upcoming]);
});

route('GET', '/portal/appointments', function () {
    $user = require_role(ROLE_OWNER);
    [$upcoming, $past] = portal_appointments((int) $user['user_id']);
    return render('portal/appointments', ['title' => 'Appointments', 'upcoming' => $upcoming, 'past' => $past, 'hasPets' => (bool) portal_pets((int) $user['user_id'])]);
});

$portalBooking = function () {
    $user = require_role(ROLE_OWNER);
    if (!portal_pets((int) $user['user_id'])) {
        flash('info', 'Add your pet first, then you can request an appointment for them.');
        redirect('portal/pets/new');
    }
    return with_form(
        function () use ($user) {
            $id = save_appointment($_POST, $user);
            $a = find_appointment($id);
            flash('success', sprintf('Request sent for %s on %s at %s. The clinic will confirm it by email.', $a['pet_name'], fmt_date($a['appointment_date']), fmt_time($a['appointment_time'])));
            redirect('portal/appointments');
        },
        fn($errors, $state) => render('appointments/form', booking_form_data($user, null, $state) + [
            'title' => 'Request an appointment', 'appt' => null, 'errors' => $errors, 'state' => $state,
            'action' => url('portal/appointments/new'), 'cancel' => url('portal/appointments'), 'scripts' => ['booking'],
        ])
    );
};
route('GET', '/portal/appointments/new', fn() => $portalBooking());
route('POST', '/portal/appointments/new', fn() => $portalBooking());

// the owner approves or declines a new time the clinic proposed.
route('POST', '/portal/appointments/{id}/proposal', function ($id) {
    $user = require_role(ROLE_OWNER);
    $approve = input('answer') === 'approve';
    try {
        $before = find_appointment((int) $id);
        $result = answer_proposed_time((int) $id, $approve, $user);
        flash('success', $result === 'approved'
            ? sprintf('New time approved: %s is now on %s at %s.', $before['pet_name'], fmt_date($before['proposed_date']), fmt_time($before['proposed_time']))
            : sprintf('New time declined. %s\'s appointment stays on %s at %s.', $before['pet_name'], fmt_date($before['appointment_date']), fmt_time($before['appointment_time'])));
    } catch (UserError $e) {
        flash('error', $e->getMessage());
    }
    redirect('portal/appointments');
});

route('POST', '/portal/appointments/{id}/cancel', function ($id) {
    $user = require_role(ROLE_OWNER);
    $a = q_row('SELECT owner_id FROM appointments WHERE appointment_id = ?', [(int) $id]);
    if (!$a || (int) $a['owner_id'] !== (int) $user['user_id']) {
        abort(404, 'That appointment was not found.');
    }
    try {
        change_appointment_status((int) $id, 'cancelled', $user, null, (string) input('reason'));
        flash('success', 'Appointment cancelled. The clinic has been told.');
    } catch (UserError $e) {
        flash('error', $e->fieldErrors ? implode(' ', $e->fieldErrors) : $e->getMessage());
    }
    redirect('portal/appointments');
});

route('GET', '/portal/bills', function () {
    $user = require_role(ROLE_OWNER);
    return render('portal/bills', ['title' => 'Bills', 'bills' => portal_bills((int) $user['user_id'])]);
});

route('GET', '/portal/bills/{id}', function ($id) {
    $user = require_role(ROLE_OWNER);
    $owner = q_value('SELECT owner_id FROM bills WHERE bill_id = ?', [(int) $id]);
    if ((int) $owner !== (int) $user['user_id']) {
        abort(404, 'That bill was not found.');
    }
    $bill = find_bill((int) $id);
    return render('portal/bill', ['title' => 'Bill ' . invoice_code((int) $id), 'b' => $bill]);
});

// ---------------- My account (owners here; staff reuse it in Settings) ----------------

function profile_rules(array $user): array
{
    $rules = [
        'first_name' => ['first name', 'required|max:50'],
        'last_name' => ['last name', 'required|max:50'],
        'contact_number' => ['phone number', ($user['role'] === ROLE_OWNER ? 'required|' : '') . 'phone|max:20'],
    ];
    if ($user['role'] === ROLE_OWNER) {
        $rules += ['address' => ['address', 'max:255'], 'city' => ['city', 'max:50'], 'province' => ['province', 'max:50']];
    }
    return $rules;
}

/** Check one's own details. Clinic users also have a username (Figure 51). Returns the clean data or throws. */
function check_profile(array $user, array $input): array
{
    $errors = [];
    $data = [];
    try {
        $data = validate($input, profile_rules($user));
    } catch (UserError $e) {
        $errors = $e->fieldErrors;
    }
    if ($user['role'] !== ROLE_OWNER) {
        $username = trim((string) ($input['username'] ?? ''));
        $errors += $username === '' ? ['username' => 'Enter a username.'] : username_errors($username, (int) $user['user_id']);
        $data['username'] = $username;
    }
    if ($errors) {
        throw new UserError('Please fix the highlighted fields.', $errors);
    }
    return $data;
}

/** Save one's own details; clinic users may also set a profile photo (a stored file name from save_photo). */
function update_profile(array $user, array $input, ?string $photo = null): void
{
    $data = check_profile($user, $input);
    if ($photo !== null && $user['role'] !== ROLE_OWNER) {
        $data['photo'] = $photo;
    }
    update('users', $data, 'user_id = ?', [$user['user_id']]);
}

/** Change one's own password: the current one is needed, so an unattended session cannot be taken over. */
function change_own_password(array $user, array $input): void
{
    $row = q_row('SELECT password FROM users WHERE user_id = ?', [$user['user_id']]);
    $errors = [];
    if ((string) ($input['current_password'] ?? '') === '' || !password_verify((string) $input['current_password'], (string) ($row['password'] ?? ''))) {
        $errors['current_password'] = 'That is not your current password.';
    }
    $errors += new_password_errors($input, 'new_password');
    if (!$errors && hash_equals((string) $input['current_password'], (string) $input['new_password'])) {
        $errors['new_password'] = 'Choose a password different from the current one.';
    }
    if ($errors) {
        throw new UserError('Please fix the highlighted fields.', $errors);
    }
    update('users', ['password' => password_hash((string) $input['new_password'], PASSWORD_DEFAULT)], 'user_id = ?', [$user['user_id']]);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);   // a new session id after a password change
    }
}

/** The "My account" page, shared by the portal and Settings. $path is where the page lives. */
function profile_page(array $user, string $path, string $layout = 'layout'): string
{
    $full = q_row('SELECT * FROM users WHERE user_id = ?', [$user['user_id']]);
    $form = (string) ($_POST['form'] ?? '');
    return with_form(
        function () use ($full, $form, $path) {
            if ($form === 'password') {
                change_own_password($full, $_POST);
                flash('success', 'Password changed.');
            } else {
                $photo = null;
                if ($full['role'] !== ROLE_OWNER) {
                    check_profile($full, $_POST);              // check the form before storing any photo
                    $photo = save_photo('photo', 'users');
                }
                update_profile($full, $_POST, $photo);
                flash('success', 'Your details are saved.');
            }
            redirect($path);
        },
        function ($errors, $state) use ($full, $form, $path, $layout) {
            unset($GLOBALS['__old']['current_password'], $GLOBALS['__old']['new_password'], $GLOBALS['__old']['new_password_confirm']);
            if ($form === 'password') {
                $GLOBALS['__old'] = [];   // keep the details form showing what is saved
            }
            return render('portal/profile', ['title' => 'My account', 'tab' => 'profile', 'me' => $full, 'errors' => $errors, 'state' => $state, 'form' => $form, 'path' => $path], $layout);
        }
    );
}

route('GET', '/portal/profile', fn() => profile_page(require_role(ROLE_OWNER), 'portal/profile'));
route('POST', '/portal/profile', fn() => profile_page(require_role(ROLE_OWNER), 'portal/profile'));
