<?php
declare(strict_types=1);

// Module 8, unit: username rules, the role descriptions, and the settings lists the forms offer.

test('usernames: 3 to 50 safe characters, no spaces, and not taken', function () {
    $u = make_user(ROLE_STAFF, ['username' => 'liza.santos']);
    assert_eq([], username_errors('rosa_lim-2', 0));
    assert_eq([], username_errors('liza.santos', (int) $u['user_id']), 'your own username is fine');
    assert_contains('already has this username', username_errors('liza.santos', 0)['username']);
    assert_contains('no spaces', username_errors('liza santos', 0)['username']);
    assert_contains('no spaces', username_errors('ab', 0)['username']);
    assert_contains('no spaces', username_errors(str_repeat('a', 51), 0)['username']);
    assert_contains('no spaces', username_errors("x'; DROP TABLE users;--", 0)['username']);
});

test('roles: both clinic roles are described, and the veterinarian is the administrator', function () {
    assert_eq([ROLE_VET, ROLE_STAFF], array_keys(ROLE_PERMISSIONS));
    assert_contains('Settings', implode(' ', ROLE_PERMISSIONS[ROLE_VET]));
    assert_not_contains('Settings', implode(' ', ROLE_PERMISSIONS[ROLE_STAFF]));
    assert_same('Veterinarian · Administrator', role_label(ROLE_VET));
});

test('preferences: every notification switch has a stored default of on', function () {
    $all = settings_all(true);
    foreach (array_keys(NOTIFY_SWITCHES) as $k) {
        assert_same('1', $all[$k] ?? null, $k);
    }
    assert_true(in_array((int) setting('appointment_duration'), SLOT_LENGTHS, true), 'default length is one of the choices');
});

test('settings tabs: profile is the only one open to clinic staff', function () {
    assert_eq(['users', 'clinic', 'notifications', 'email', 'profile'], array_keys(SETTINGS_TABS));
    $staffNav = nav_items(['role' => ROLE_STAFF]);
    $vetNav = nav_items(['role' => ROLE_VET]);
    assert_eq([['settings/profile', 'user', 'My account']], $staffNav['Account']);
    assert_false(isset($staffNav['Administration']), 'no Settings for staff');
    assert_eq([['settings', 'settings', 'Settings']], $vetNav['Administration']);
});
