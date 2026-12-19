<?php
declare(strict_types=1);

// Data for the module 6 (reports) browser flow: a few weeks of appointments, medical records, bills
// and payments in the e2e database, made through the app's own functions so stock and money move
// the way they do in real use. Safe to run twice: it does nothing if its owner already exists.

putenv('PAWS_ENV=e2e');
$root = dirname(__DIR__, 2);
require $root . '/app/bootstrap.php';
require $root . '/tests/lib/fixtures.php';

if (q_value("SELECT user_id FROM users WHERE email = 'reports.owner@example.test'")) {
    echo json_encode(['created' => false]);
    exit;
}
$staff = q_row("SELECT * FROM users WHERE email = 'staff@example.test'");
$vet = q_row("SELECT * FROM users WHERE email = 'vet@example.test'");
$vet2 = q_row("SELECT * FROM users WHERE email = 'vet2@example.test'");
$day = fn(int $ago) => date('Y-m-d', strtotime("-$ago days"));
// Keep every date inside this month, so "this month" defaults show all of it.
$ago = fn(int $n) => min($n, (int) date('j') - 1);

db()->beginTransaction();   // all or nothing, so a failed run leaves no half data behind
$o1 = make_owner(['first_name' => 'Ana', 'last_name' => 'Villanueva', 'email' => 'reports.owner@example.test']);
$o2 = make_owner(['first_name' => 'Ben', 'last_name' => 'Tan', 'email' => 'reports.owner2@example.test']);
$pets = [
    make_pet($o1['user_id'], ['pet_name' => 'Choco']),
    make_pet($o1['user_id'], ['pet_name' => 'Kiwi', 'pet_type_id' => pet_type_id('Bird')]),
    make_pet($o2['user_id'], ['pet_name' => 'Snow', 'pet_type_id' => pet_type_id('Cat')]),
];
$svc = make_service(['service_name' => 'Wellness check-up', 'price' => '450.00']);
$vax = make_service(['service_name' => 'Vaccine visit', 'price' => '300.00']);
$med = make_medication(['medication_name' => 'Leptospirosis vaccine', 'unit_price' => '380.00'], 40, null, 8);
make_medication(['medication_name' => 'Ear cleanser solution'], 3, null, 5);

$statuses = ['completed', 'completed', 'completed', 'no-show', 'cancelled', 'completed', 'confirmed'];
foreach ($statuses as $i => $st) {
    $pet = $pets[$i % 3];
    $a = make_appointment($pet, ['status_id' => status_id($st), 'appointment_date' => $st === 'confirmed' ? date('Y-m-d') : $day($ago(6 - $i)),
        'appointment_time' => sprintf('%02d:00:00', 9 + $i % 4), 'veterinarian_id' => ($i % 2 ? $vet2 : $vet)['user_id'], 'created_by' => $staff['user_id']]);
    insert('appointment_services', ['appointment_id' => $a['appointment_id'], 'service_id' => ($i % 2 ? $vax : $svc)['service_id']]);
    if ($st === 'completed') {
        insert('medical_records', ['pet_id' => $pet['pet_id'], 'veterinarian_id' => ($i % 2 ? $vet2 : $vet)['user_id'], 'visit_date' => $a['appointment_date'],
            'record_type' => $i % 2 ? 'vaccination' : 'checkup', 'diagnosis' => $i === 2 ? 'Mild otitis externa' : 'Healthy', 'status' => $i === 2 ? 'follow-up' : 'completed']);
    }
}
$b1 = create_bill(['owner_id' => $o1['user_id'], 'billing_date' => $day($ago(5)), 'item_ref' => ['service:' . $svc['service_id'], 'medication:' . $med['medication_id']], 'item_qty' => ['1', '1']], $staff);
$b2 = create_bill(['owner_id' => $o2['user_id'], 'billing_date' => $day($ago(3)), 'item_ref' => ['service:' . $vax['service_id'], 'medication:' . $med['medication_id']], 'item_qty' => ['1', '2'], 'discount_amount' => '60'], $staff);
$b3 = create_bill(['owner_id' => $o1['user_id'], 'billing_date' => $day($ago(1)), 'item_ref' => ['service:' . $svc['service_id']], 'item_qty' => ['1'], 'cash_received' => '450'], $staff);
record_payment($b1, ['amount_paid' => '830', 'payment_date' => $day($ago(5))], $staff);
record_payment($b2, ['amount_paid' => '500', 'payment_date' => $day($ago(2))], $staff);
db()->commit();
echo json_encode(['created' => true, 'bills' => [$b1, $b2, $b3]]);
