<?php
declare(strict_types=1);

// Rebuild the e2e database and create the starting accounts. Prints them as JSON.
// Test database only; these passwords exist nowhere else.

putenv('PAWS_ENV=e2e');
$root = dirname(__DIR__, 2);
// Remove the report files of the previous run before its database is dropped.
try {
    $old = new PDO('mysql:host=127.0.0.1;dbname=paws_e2e;charset=utf8mb4', getenv('MYSQL_ROOT_USER') ?: 'root', getenv('MYSQL_ROOT_PASS') ?: '');
    foreach ($old->query('SELECT stored_name FROM generated_reports')->fetchAll(PDO::FETCH_COLUMN) as $name) {
        @unlink("$root/storage/reports/" . basename((string) $name));
    }
} catch (Throwable) {
    // no previous e2e database, or no reports table yet
}
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$root/bin/install.php") . ' --fresh=paws_e2e 2>&1', $out, $code);
if ($code !== 0) {
    fwrite(STDERR, implode("\n", $out));
    exit(1);
}
require $root . '/app/bootstrap.php';

$password = 'Testing123';
$hash = password_hash($password, PASSWORD_DEFAULT);
$mk = function (string $role, string $first, string $last, string $email, array $extra = []) use ($hash): array {
    $data = $extra + ['username' => unique_username($email), 'password' => $hash, 'first_name' => $first, 'last_name' => $last, 'email' => $email, 'role' => $role, 'status' => 'active'];
    $data['user_id'] = insert('users', $data);
    unset($data['password']);
    return $data;
};

$seed = [
    'password' => $password,
    'vet' => $mk(ROLE_VET, 'Maria', 'Dela Cruz', 'vet@example.test'),
    'vet2' => $mk(ROLE_VET, 'Jose', 'Ramirez', 'vet2@example.test'),
    'staff' => $mk(ROLE_STAFF, 'Liza', 'Santos', 'staff@example.test'),
    'owner' => $mk(ROLE_OWNER, 'Carlo', 'Reyes', 'owner@example.test', ['contact_number' => '0917 555 0101', 'address' => 'Purok 3, Lagao', 'city' => 'General Santos City', 'province' => 'South Cotabato']),
];
echo json_encode($seed);
