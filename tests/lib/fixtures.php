<?php
declare(strict_types=1);

const TEST_PASSWORD = 'Testing123';   // test databases only

/** Empty every table in the current test database and reload the reference data. */
function reset_test_db(?string $dbName = null): void
{
    with_db($dbName ?? 'paws_test', function () {
        $pdo = db();
        // Report files belong to their rows: remove them too, so storage/reports holds no test leftovers.
        if ($pdo->query("SHOW TABLES LIKE 'generated_reports'")->fetchColumn()) {
            foreach ($pdo->query('SELECT stored_name FROM generated_reports')->fetchAll(PDO::FETCH_COLUMN) as $name) {
                @unlink(storage_dir('reports') . '/' . basename((string) $name));
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $pdo->exec("DELETE FROM `$t`");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $pdo->exec(file_get_contents(APP_ROOT . '/database/reference.sql'));
    });
    settings_all(true);
}

/** Run $fn with db() pointed at another database, then switch back. */
function with_db(string $name, callable $fn): mixed
{
    $prevPdo = $GLOBALS['__pdo'] ?? null;
    $prevName = $GLOBALS['__db_name'] ?? null;
    if (($prevName ?? 'paws_test') === $name && $prevPdo) {
        return $fn();
    }
    $GLOBALS['__pdo'] = null;
    $GLOBALS['__db_name'] = $name;
    try {
        return $fn();
    } finally {
        $GLOBALS['__pdo'] = $prevPdo;
        $GLOBALS['__db_name'] = $prevName;
        settings_all(true);
    }
}

function make_user(string $role = ROLE_STAFF, array $over = []): array
{
    static $n = 0;
    $n++;
    $data = $over + [
        'username' => "user$n" . bin2hex(random_bytes(2)),
        'password' => password_hash(TEST_PASSWORD, PASSWORD_DEFAULT),
        'first_name' => ['Ana', 'Ben', 'Carla', 'Dante', 'Ella'][$n % 5],
        'last_name' => ['Cruz', 'Reyes', 'Santos', 'Garcia', 'Lim'][$n % 5],
        'email' => "user$n." . bin2hex(random_bytes(3)) . '@example.test',
        'role' => $role,
        'status' => 'active',
    ];
    $data['user_id'] = insert('users', $data);
    return $data;
}

function make_owner(array $over = []): array
{
    return make_user(ROLE_OWNER, $over + ['contact_number' => '0917 123 4567', 'address' => 'Purok 1', 'city' => 'General Santos City', 'province' => 'South Cotabato']);
}

function pet_type_id(string $name = 'Dog'): int
{
    return (int) q_value('SELECT pet_type_id FROM pet_types WHERE type_name = ?', [$name]);
}

function make_pet(int $ownerId, array $over = []): array
{
    $data = $over + [
        'owner_id' => $ownerId,
        'pet_type_id' => pet_type_id('Dog'),
        'pet_name' => 'Bella',
        'gender' => 'female',
        'birth_date' => date('Y-m-d', strtotime('-3 years')),
        'weight' => '12.50',
        'verification_status' => 'verified',
    ];
    $data['pet_id'] = insert('pets', $data);
    return $data;
}

function make_service_category(string $name = 'Consultation'): int
{
    return (int) (q_value('SELECT category_id FROM service_categories WHERE category_name = ?', [$name])
        ?: insert('service_categories', ['category_name' => $name]));
}

function make_service(array $over = []): array
{
    static $n = 0;
    $n++;
    $data = $over + [
        'category_id' => make_service_category(),
        'service_name' => "Service $n",
        'price' => '500.00',
        'duration' => 30,
        'status' => 'active',
    ];
    $data['service_id'] = insert('services', $data);
    return $data;
}

function make_med_category(string $name = 'Vaccines'): int
{
    return (int) (q_value('SELECT med_category_id FROM medication_categories WHERE category_name = ?', [$name])
        ?: insert('medication_categories', ['category_name' => $name]));
}

/** A medication with one stock batch. */
function make_medication(array $over = [], int $stock = 20, ?string $expiry = null, int $reorder = 5): array
{
    static $n = 0;
    $n++;
    $data = $over + [
        'med_category_id' => make_med_category(),
        'medication_name' => "Medicine $n",
        'unit_price' => '150.00',
        'unit_of_measure' => 'vial',
        'status' => 'active',
    ];
    $data['medication_id'] = insert('medications', $data);
    if ($stock >= 0) {
        $data['inventory_id'] = insert('inventory', [
            'medication_id' => $data['medication_id'],
            'batch_number' => "B$n",
            'stock_quantity' => $stock,
            'reorder_level' => $reorder,
            'unit_cost' => '90.00',
            'expiry_date' => $expiry ?? date('Y-m-d', strtotime('+1 year')),
        ]);
    }
    return $data;
}

function status_id(string $name): int
{
    return (int) q_value('SELECT status_id FROM appointment_status WHERE status_name = ?', [$name]);
}

function make_appointment(array $pet, array $over = []): array
{
    $data = $over + [
        'pet_id' => $pet['pet_id'],
        'owner_id' => $pet['owner_id'],
        'veterinarian_id' => null,
        'status_id' => status_id('confirmed'),
        'appointment_date' => next_open_day_for_tests(),   // tomorrow, or the next day after it the clinic is open
        'appointment_time' => '09:00:00',
        'created_by' => $pet['owner_id'],
    ];
    $data['appointment_id'] = insert('appointments', $data);
    return $data;
}

/** Log a user in for in-process tests (sets the session the way login does). */
function act_as(array $user): void
{
    $_SESSION['uid'] = (int) $user['user_id'];
}

/** How many SQL statements $fn prepares, counted by the database itself. */
function count_queries(callable $fn): int
{
    $n = fn() => (int) q_row("SHOW SESSION STATUS LIKE 'Com_stmt_prepare'")['Value'];
    $before = $n();
    $fn();
    return $n() - $before - 1; // less the closing count itself
}

/** Tomorrow, or the first day after it that the clinic is open: tests that confirm or move a visit
 *  must not land on a closed Sunday (they did, on Saturdays, before 2026-12-19). */
function next_open_day_for_tests(): string
{
    $d = strtotime('+1 day');
    while (!in_array((int) date('N', $d), clinic_hours()['days'], true)) {
        $d = strtotime('+1 day', $d);
    }
    return date('Y-m-d', $d);
}
