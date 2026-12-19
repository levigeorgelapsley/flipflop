<?php
declare(strict_types=1);

// Module 7, unit: signed links and password rules. Signed links read the user row, so these use the test database.

test('signed link: a fresh link reads back as its user', function () {
    $u = make_owner(['status' => 'pending']);
    $t = sign_link_token('verify', $u, 3600);
    assert_same((int) $u['user_id'], (int) read_link_token('verify', $t)['user_id']);
    assert_true((bool) preg_match('/^[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+$/', $t), 'URL-safe without encoding');
});

test('signed link: forged, altered, expired and wrong-purpose links are refused', function () {
    $u = make_owner(['status' => 'pending']);
    $other = make_owner(['status' => 'pending']);
    $t = sign_link_token('verify', $u, 3600);
    [$payload, $sig] = explode('.', $t);
    assert_same(null, read_link_token('setup', $t), 'other purpose');
    assert_same(null, read_link_token('verify', $payload . '.' . strrev($sig)), 'bad signature');
    assert_same(null, read_link_token('verify', $payload), 'no signature');
    assert_same(null, read_link_token('verify', ''), 'empty');
    // Swap the user id inside the payload: the signature no longer matches.
    $data = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
    $data['u'] = (int) $other['user_id'];
    $forged = rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');
    assert_same(null, read_link_token('verify', $forged . '.' . $sig), 'altered user');
    assert_same(null, read_link_token('verify', sign_link_token('verify', $u, -1)), 'expired');
});

test('signed link: works once, because the account changes when it is used', function () {
    $u = make_owner(['status' => 'pending']);
    $t = sign_link_token('verify', $u, 3600);
    update('users', ['status' => 'active'], 'user_id = ?', [$u['user_id']]);
    assert_same(null, read_link_token('verify', $t), 'after confirming');
    $claim = make_owner(['password' => null]);
    $s = sign_link_token('setup', $claim, 3600);
    update('users', ['password' => password_hash('abc12345', PASSWORD_DEFAULT)], 'user_id = ?', [$claim['user_id']]);
    assert_same(null, read_link_token('setup', $s), 'after the password is set');
});

test('passwords: length, a letter and a number, and the confirmation must match', function () {
    assert_eq(['password' => 'Enter a password.'], new_password_errors([]));
    assert_eq(['password' => 'Use at least 8 characters.'], new_password_errors(['password' => 'ab1']));
    assert_eq(['password' => 'Use at least one letter and one number.'], new_password_errors(['password' => 'abcdefgh']));
    assert_eq(['password_confirm' => 'The two passwords do not match.'], new_password_errors(['password' => 'abcdefg1', 'password_confirm' => 'abcdefg2']));
    assert_eq([], new_password_errors(['password' => 'abcdefg1', 'password_confirm' => 'abcdefg1']));
    assert_eq([], new_password_errors(['new_password' => 'abcdefg1', 'new_password_confirm' => 'abcdefg1'], 'new_password'));
});

test('owner account state for the staff page', function () {
    assert_same('none', owner_account_state(['password' => null, 'status' => 'active']));
    assert_same('pending', owner_account_state(['password' => 'x', 'status' => 'pending']));
    assert_same('active', owner_account_state(['password' => 'x', 'status' => 'active']));
});
