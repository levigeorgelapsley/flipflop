<?php
declare(strict_types=1);

/**
 * Create the first staff account from the command line (the Settings page manages the rest).
 *   php bin/create-user.php --role=veterinarian --email=vet@example.com --first=Ana --last=Cruz
 * A random password is generated and printed once. Change it after logging in.
 */

require __DIR__ . '/../app/bootstrap.php';

$o = getopt('', ['role:', 'email:', 'first:', 'last:', 'password:']);
$role = $o['role'] ?? '';
if (!in_array($role, [ROLE_VET, ROLE_STAFF], true) || empty($o['email']) || empty($o['first']) || empty($o['last'])) {
    fwrite(STDERR, "Usage: php bin/create-user.php --role=veterinarian|staff --email=... --first=... --last=...\n");
    exit(1);
}
$password = $o['password'] ?? (substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(12))), 0, 12) . random_int(10, 99));
if ($p = password_problem($password)) {
    fwrite(STDERR, "Password: $p\n");
    exit(1);
}
$email = mb_strtolower(trim($o['email']));
if (q_value('SELECT 1 FROM users WHERE email = ?', [$email])) {
    fwrite(STDERR, "An account with $email already exists.\n");
    exit(1);
}
$id = insert('users', [
    'username' => unique_username($email),
    'password' => password_hash($password, PASSWORD_DEFAULT),
    'first_name' => $o['first'],
    'last_name' => $o['last'],
    'email' => $email,
    'role' => $role,
    'status' => 'active',
]);
echo "Created $role account #$id for $email\n";
if (!isset($o['password'])) {
    echo "Password (shown once): $password\n";
}
