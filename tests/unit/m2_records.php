<?php
declare(strict_types=1);

// Module 2, unit: parsing of repeated form rows, access rule for pets, form rules.

test('prescriptions: empty lines are dropped, others kept in order', function () {
    assert_same(['Amoxicillin 250 mg twice a day', 'Vitamin B'], parse_prescriptions(['prescriptions' => ['  Amoxicillin 250 mg twice a day ', '', '   ', 'Vitamin B']]));
    assert_same([], parse_prescriptions([]));
});

test('prescriptions: an overlong line is refused', function () {
    assert_throws(UserError::class, fn() => parse_prescriptions(['prescriptions' => [str_repeat('x', 1001)]]), 'prescriptions');
});

test('pet access: staff see any pet; owners only their own', function () {
    $pet = ['owner_id' => 7];
    assert_true(can_view_pet(['role' => ROLE_STAFF, 'user_id' => 1], $pet), 'staff');
    assert_true(can_view_pet(['role' => ROLE_VET, 'user_id' => 2], $pet), 'vet');
    assert_true(can_view_pet(['role' => ROLE_OWNER, 'user_id' => 7], $pet), 'own pet');
    assert_false(can_view_pet(['role' => ROLE_OWNER, 'user_id' => 8], $pet), 'someone else\'s pet');
});

test('owner form: phone must be digits; name and email are required', function () {
    $e = assert_throws(UserError::class, fn() => validate(['first_name' => '', 'last_name' => 'Cruz', 'email' => '', 'contact_number' => 'call me'], owner_rules()));
    assert_eq(['first_name', 'email', 'contact_number'], array_keys($e->fieldErrors), 'fields with errors');
    $ok = validate(['first_name' => 'Ana', 'last_name' => 'Cruz', 'email' => 'ANA@x.test', 'contact_number' => '+63 917 123 4567'], owner_rules());
    assert_same('ana@x.test', $ok['email']);
});

test('pet form: weight over 999.99 and future birth dates are refused', function () {
    $base = ['owner_id' => '1', 'pet_name' => 'Max', 'pet_type_id' => '1', 'gender' => 'male'];
    assert_throws(UserError::class, fn() => validate($base + ['weight' => '1000'], array_diff_key(pet_rules(), ['owner_id' => 1, 'pet_type_id' => 1])), 'weight');
    assert_throws(UserError::class, fn() => validate($base + ['birth_date' => date('Y-m-d', strtotime('+2 days'))], array_diff_key(pet_rules(), ['owner_id' => 1, 'pet_type_id' => 1])), 'birth_date');
});

test('service form: duration must be 5 to 480 minutes', function () {
    $rules = array_intersect_key(service_rules(), ['duration' => 1]);
    assert_throws(UserError::class, fn() => validate(['duration' => '2'], $rules), 'duration');
    assert_throws(UserError::class, fn() => validate(['duration' => '30.5'], $rules), 'duration');
    assert_same('45', validate(['duration' => '45'], $rules)['duration']);
});
