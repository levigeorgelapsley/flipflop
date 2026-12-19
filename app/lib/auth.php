<?php
declare(strict_types=1);

const ROLE_VET = 'veterinarian';   // also the system administrator
const ROLE_STAFF = 'staff';
const ROLE_OWNER = 'owner';

const LOGIN_MAX_FAILS_PER_EMAIL = 5;
const LOGIN_MAX_FAILS_PER_IP = 20;
const LOGIN_WINDOW_MINUTES = 15;

function current_user(): ?array
{
    static $cache = [];
    $uid = $_SESSION['uid'] ?? null;
    if (!$uid) {
        return null;
    }
    if (!array_key_exists($uid, $cache)) {
        $cache[$uid] = q_row('SELECT user_id, username, first_name, last_name, email, role, status, photo FROM users WHERE user_id = ?', [$uid]);
    }
    $u = $cache[$uid];
    if (!$u || $u['status'] !== 'active') {
        unset($_SESSION['uid']);
        return null;
    }
    return $u;
}

function user_id(): int
{
    return (int) (current_user()['user_id'] ?? 0);
}

function has_role(string ...$roles): bool
{
    $u = current_user();
    return $u !== null && in_array($u['role'], $roles, true);
}

function is_staff_user(): bool
{
    return has_role(ROLE_VET, ROLE_STAFF);
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        if (!is_post()) {
            $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? null;
        }
        redirect('login');
    }
    return $u;
}

/** Server-side role check. Every route calls this or require_login(). */
function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        abort(403, 'You do not have access to this page.');
    }
    return $u;
}

function require_staff(): array
{
    return require_role(ROLE_VET, ROLE_STAFF);
}

/**
 * The clinic's earnings and totals (Reports, revenue, amounts owed) are for the veterinarian only:
 * Staff should not see the clinic earnings. Staff still see each bill.
 */
function can_see_earnings(array $user): bool
{
    return $user['role'] === ROLE_VET;
}

function require_earnings_access(): array
{
    return require_role(ROLE_VET);
}

function login_fail_counts(string $email, string $ip): array
{
    $since = date('Y-m-d H:i:s', time() - LOGIN_WINDOW_MINUTES * 60);
    return [
        (int) q_value('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at >= ?', [$email, $since]),
        (int) q_value("SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND email <> 'register' AND attempted_at >= ?", [$ip, $since]),
    ];
}

/**
 * Check email and password. Returns the user row; throws UserError with a plain message.
 * Failed attempts are counted per email and per IP address.
 */
function attempt_login(string $email, string $password, ?string $ip = null): array
{
    $email = mb_strtolower(trim($email));
    $ip ??= client_ip();
    [$byEmail, $byIp] = login_fail_counts($email, $ip);
    if ($byEmail >= LOGIN_MAX_FAILS_PER_EMAIL || $byIp >= LOGIN_MAX_FAILS_PER_IP) {
        error_log(sprintf('Paws: sign-in locked for %s from %s (%d failures for the email, %d from the address, in %d minutes)', $email, $ip, $byEmail, $byIp, LOGIN_WINDOW_MINUTES));
        throw new UserError('Too many failed attempts. Wait ' . LOGIN_WINDOW_MINUTES . ' minutes, then try again.');
    }

    $user = q_row('SELECT * FROM users WHERE email = ?', [$email]);
    // Same work whether or not the account exists, so timing does not reveal which emails are registered.
    $hash = $user['password'] ?? '$2y$12$hbUjlEihcwXeTzoU1o.TaeFvXkGRrJmEYBFc62Nri.jpcswfjAvJq';
    $ok = password_verify($password, $hash) && $user !== null && $user['password'] !== null;

    if (!$ok) {
        insert('login_attempts', ['email' => $email, 'ip_address' => $ip]);
        throw new UserError('That email and password do not match an account.');
    }
    if ($user['status'] === 'pending') {
        throw new UserError('Confirm your email address first. Use the link we sent you, or ask the clinic to activate your account.');
    }
    if ($user['status'] !== 'active') {
        throw new UserError('This account is turned off. Please contact the clinic.');
    }

    q('DELETE FROM login_attempts WHERE email = ?', [$email]);
    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        update('users', ['password' => password_hash($password, PASSWORD_DEFAULT)], 'user_id = ?', [$user['user_id']]);
    }
    return $user;
}

function login_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int) $user['user_id'], 'csrf' => bin2hex(random_bytes(32))];
}

function logout_session(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

function home_path_for(array $user): string
{
    return $user['role'] === ROLE_OWNER ? 'portal' : 'dashboard';
}

/** Password rules shared by registration, user management and profile pages. */
function password_problem(string $password): ?string
{
    if (mb_strlen($password) < 8) {
        return 'Use at least 8 characters.';
    }
    if (mb_strlen($password) > 72) {
        return 'Use 72 characters or fewer.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Use at least one letter and one number.';
    }
    return null;
}
