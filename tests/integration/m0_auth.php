<?php
declare(strict_types=1);

// Module 0, integration: login rules against the database, and the login flow through Apache.

test('login works with the right email and password', function () {
    $u = make_user(ROLE_STAFF);
    $got = attempt_login(strtoupper($u['email']), TEST_PASSWORD, '10.0.0.1');
    assert_eq($u['user_id'], $got['user_id'], 'user id');
});

test('wrong password and unknown email give the same message', function () {
    $u = make_user(ROLE_STAFF);
    $a = assert_throws(UserError::class, fn() => attempt_login($u['email'], 'wrongpass1', '10.0.0.2'));
    $b = assert_throws(UserError::class, fn() => attempt_login('nobody@example.test', 'wrongpass1', '10.0.0.2'));
    assert_same($a->getMessage(), $b->getMessage(), 'messages');
});

test('an owner added by staff (no password yet) cannot log in', function () {
    $o = make_owner(['password' => null]);
    assert_throws(UserError::class, fn() => attempt_login($o['email'], '', '10.0.0.3'));
});

test('pending and inactive accounts are refused with a clear reason', function () {
    $p = make_user(ROLE_OWNER, ['status' => 'pending']);
    $i = make_user(ROLE_STAFF, ['status' => 'inactive']);
    assert_throws(UserError::class, fn() => attempt_login($p['email'], TEST_PASSWORD, '10.0.0.4'), null, 'Confirm your email');
    assert_throws(UserError::class, fn() => attempt_login($i['email'], TEST_PASSWORD, '10.0.0.4'), null, 'turned off');
});

test('five failed attempts lock the email for 15 minutes, even with the right password', function () {
    $u = make_user(ROLE_STAFF);
    for ($i = 0; $i < 5; $i++) {
        assert_throws(UserError::class, fn() => attempt_login($u['email'], 'wrongpass1', '10.0.0.5'));
    }
    capture_error_log(fn() => assert_throws(UserError::class, fn() => attempt_login($u['email'], TEST_PASSWORD, '10.0.0.5'), null, 'Too many failed attempts'));
    assert_eq(5, q_value('SELECT COUNT(*) FROM login_attempts WHERE email = ?', [$u['email']]), 'attempts recorded');
});

test('a successful login clears earlier failures', function () {
    $u = make_user(ROLE_STAFF);
    assert_throws(UserError::class, fn() => attempt_login($u['email'], 'wrongpass1', '10.0.0.6'));
    attempt_login($u['email'], TEST_PASSWORD, '10.0.0.6');
    assert_eq(0, q_value('SELECT COUNT(*) FROM login_attempts WHERE email = ?', [$u['email']]), 'attempts left');
});

test('passwords are stored hashed, never as typed', function () {
    $u = make_user(ROLE_STAFF);
    $stored = q_value('SELECT password FROM users WHERE user_id = ?', [$u['user_id']]);
    assert_true($stored !== TEST_PASSWORD && password_get_info($stored)['algo'] !== null, 'stored value is a hash');
});

test('unique_username adds a number when the name is taken', function () {
    make_user(ROLE_STAFF, ['username' => 'ana.cruz', 'email' => 'ana.cruz@example.test']);
    assert_same('ana.cruz2', unique_username('ana.cruz@other.test'));
});

// ---- Through Apache (/paws-e2e) ----

test('HTTP: login page has a CSRF token and security headers', function () {
    $c = (new TestClient())->get('login');
    assert_eq(200, $c->status, 'status');
    assert_contains('name="_csrf"', $c->body);
    assert_contains("default-src 'self'", $c->headers['content-security-policy'] ?? '', 'CSP header');
    assert_eq('DENY', $c->headers['x-frame-options'] ?? '', 'frame header');
});

test('HTTP: the session cookie is HttpOnly and SameSite', function () {
    $c = (new TestClient())->get('login');
    $raw = $c->headers['set-cookie'] ?? '';
    assert_contains('HttpOnly', $raw, 'cookie flags');
    assert_contains('SameSite=Lax', $raw, 'cookie flags');
});

test('HTTP: a form posted without the CSRF token is refused', function () {
    $c = (new TestClient())->post('login', ['email' => 'a@example.test', 'password' => 'x'], false);
    assert_eq(403, $c->status, 'status');
    assert_contains('Session expired', $c->body);
});

test('HTTP: wrong password shows the form again with a message and keeps the email', function () {
    $u = on_e2e_db(fn() => make_user(ROLE_STAFF));
    $c = (new TestClient())->login($u['email'], 'wrongpass1');
    assert_eq(422, $c->status, 'status');
    assert_contains('do not match an account', $c->body);
    assert_contains('value="' . e($u['email']) . '"', $c->body, 'email kept');
    assert_not_contains('wrongpass1', $c->body, 'password not echoed back');
});

test('HTTP: empty fields get messages under each field', function () {
    $c = (new TestClient())->get('login');
    $c->post('login', ['email' => '', 'password' => '']);
    assert_contains('Enter your email address.', $c->body);
    assert_contains('Enter your password.', $c->body);
});

test('HTTP: staff land on the dashboard, owners on the portal', function () {
    [$s, $o] = on_e2e_db(fn() => [make_user(ROLE_STAFF), make_owner(['password' => password_hash(TEST_PASSWORD, PASSWORD_DEFAULT)])]);
    $c = (new TestClient())->login($s['email']);
    assert_eq(303, $c->status, 'staff status');
    assert_contains('/paws-e2e/dashboard', $c->location(), 'staff redirect');
    $c = (new TestClient())->login($o['email']);
    assert_contains('/paws-e2e/portal', $c->location(), 'owner redirect');
});

test('HTTP: the session id changes at login (no session fixation)', function () {
    $s = on_e2e_db(fn() => make_user(ROLE_STAFF));
    $c = new TestClient();
    $c->get('login');
    $before = $c->headers['set-cookie'] ?? '';
    preg_match('/paws_[a-f0-9]+=([^;]+)/', $before, $m1);
    $c->post('login', ['email' => $s['email'], 'password' => TEST_PASSWORD]);
    preg_match('/paws_[a-f0-9]+=([^;]+)/', $c->headers['set-cookie'] ?? '', $m2);
    assert_true(!empty($m2[1]) && ($m1[1] ?? '') !== $m2[1], 'new session id issued');
});

test('HTTP: logging out ends the session', function () {
    $s = on_e2e_db(fn() => make_user(ROLE_STAFF));
    $c = (new TestClient())->login($s['email']);
    $c->get('login');                // staff are sent on from the login page
    assert_eq(303, $c->status, 'logged in');
    $c->get('/');
    $c->post('logout', ['_csrf' => tokenFromSession($c)]);
    assert_contains('/login', $c->location(), 'logout redirect');
    $c->get('login');
    assert_eq(200, $c->status, 'login page shown again');
});

/** The CSRF token lives in the session; any signed-in page carries it in the log-out form. */
function tokenFromSession(TestClient $c): string
{
    $c->get('no-such-page-for-token');
    preg_match('/name="_csrf" value="([a-f0-9]+)"/', $c->body, $m);
    return $m[1] ?? '';
}

test('a locked sign-in is written to PHP\'s error log, so the lockout can be traced later', function () {
    $u = make_user(ROLE_STAFF);
    for ($i = 0; $i < 5; $i++) {
        assert_throws(UserError::class, fn() => attempt_login($u['email'], 'wrongpass1', '10.0.0.9'));
    }
    $logged = capture_error_log(fn() => assert_throws(UserError::class, fn() => attempt_login($u['email'], TEST_PASSWORD, '10.0.0.9')));
    assert_contains('sign-in locked for ' . $u['email'] . ' from 10.0.0.9', $logged, 'error log');
});

test('an unexpected error is logged with its details, while the visitor only sees the friendly page', function () {
    $logged = capture_error_log(fn() => log_error(new RuntimeException('disk on fire')));
    assert_contains('Paws: RuntimeException: disk on fire', $logged, 'error log');
    assert_contains('disk on fire', (string) file_get_contents(storage_dir('logs') . '/app.log'), 'app.log');
});

test('logging still works when storage/logs cannot be written', function () {
    $GLOBALS['__config_override'] = ['storage_path' => __FILE__];   // a file, so no folder can be made under it
    try {
        $logged = capture_error_log(fn() => log_error(new RuntimeException('second fault')));
    } finally {
        $GLOBALS['__config_override'] = [];
    }
    assert_contains('Paws: RuntimeException: second fault', $logged, 'error log');
    assert_contains('could not write storage/logs/app.log', $logged, 'error log');
});
