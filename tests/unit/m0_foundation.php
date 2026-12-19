<?php
declare(strict_types=1);

// Module 0, unit: validation, escaping, password rules, forgiving search, formatting.

test('validate: a missing required field gets a plain message', function () {
    assert_throws(UserError::class, fn() => validate(['pet_name' => ''], ['pet_name' => ['pet name', 'required|max:50']]), 'pet_name', 'Enter the pet name.');
});

test('validate: a missing choice says "Choose"', function () {
    assert_throws(UserError::class, fn() => validate([], ['owner_id' => ['owner', 'required']]), 'owner_id', 'Choose the owner.');
});

test('validate: optional empty fields come back as null', function () {
    $v = validate(['notes' => '  '], ['notes' => ['notes', 'max:10']]);
    assert_same(null, $v['notes']);
});

test('validate: text longer than max is rejected with the count', function () {
    assert_throws(UserError::class, fn() => validate(['n' => str_repeat('a', 51)], ['n' => ['pet name', 'max:50']]), 'n', '(now 51)');
});

test('validate: email is lower-cased; a bad email is rejected', function () {
    assert_same('ana@example.com', validate(['e' => ' Ana@Example.com '], ['e' => ['email', 'required|email']])['e']);
    assert_throws(UserError::class, fn() => validate(['e' => 'ana@'], ['e' => ['email', 'email']]), 'e', 'name@example.com');
});

test('validate: money accepts commas and keeps two decimals', function () {
    assert_same('1250.50', validate(['p' => '1,250.5'], ['p' => ['price', 'money']])['p']);
    assert_throws(UserError::class, fn() => validate(['p' => '12a'], ['p' => ['price', 'money']]), 'p');
    assert_throws(UserError::class, fn() => validate(['p' => '-5'], ['p' => ['price', 'money']]), 'p');
});

test('validate: dates must be real calendar dates', function () {
    assert_throws(UserError::class, fn() => validate(['d' => '2026-02-30'], ['d' => ['date', 'date']]), 'd');
    assert_same('2026-02-28', validate(['d' => '2026-02-28'], ['d' => ['date', 'date']])['d']);
});

test('validate: not_future rejects tomorrow', function () {
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    assert_throws(UserError::class, fn() => validate(['d' => $tomorrow], ['d' => ['birth date', 'date|not_future']]), 'd', 'cannot be in the future');
});

test('validate: in: only accepts listed values', function () {
    assert_same('male', validate(['g' => 'male'], ['g' => ['gender', 'in:male,female,unknown']])['g']);
    assert_throws(UserError::class, fn() => validate(['g' => 'x'], ['g' => ['gender', 'in:male,female,unknown']]), 'g');
});

test('validate: time is normalised to HH:MM', function () {
    assert_same('09:30', validate(['t' => '09:30:00'], ['t' => ['time', 'time']])['t']);
    assert_throws(UserError::class, fn() => validate(['t' => '25:00'], ['t' => ['time', 'time']]), 't');
});

test('validate: all field errors are reported together', function () {
    $e = assert_throws(UserError::class, fn() => validate([], ['a' => ['first name', 'required'], 'b' => ['last name', 'required']]));
    assert_eq(['a', 'b'], array_keys($e->fieldErrors), 'fields with errors');
});

test('password rules: length, letter and number', function () {
    assert_true(password_problem('short1') !== null, 'too short');
    assert_true(password_problem('abcdefgh') !== null, 'no number');
    assert_true(password_problem('12345678') !== null, 'no letter');
    assert_same(null, password_problem('goodpass1'));
});

test('e() escapes HTML so user text cannot become markup', function () {
    assert_same('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', e('<script>alert("x")</script>'));
    assert_same('O&#039;Neil', e("O'Neil"));
});

test('html_attrs escapes attribute values', function () {
    assert_same(' value="&quot;&gt;&lt;b&gt;"', html_attrs(['value' => '"><b>']));
});

test('field(): label above input, error slot, required marker', function () {
    $html = field('pet_name', 'Pet name', ['required' => true, 'errors' => ['pet_name' => 'Enter the pet name.']]);
    assert_contains('<label class="form-label" for="f-pet_name">Pet name</label>', $html);
    assert_contains('class="form-control is-invalid"', $html, 'Bootstrap control with its error state');
    assert_contains('class="invalid-feedback field-error"', $html, 'Bootstrap feedback slot under the field');
    assert_contains('aria-invalid="true"', $html);
    assert_contains('Enter the pet name.', $html);
    assert_true(strpos($html, '<label') < strpos($html, '<input'), 'label comes before the input');
    assert_contains('(optional)', field('notes', 'Notes'));
});

test('search: partial words match', function () {
    assert_true(search_score('bel', 'Bella Cruz') > 0, '"bel" finds Bella');
    assert_true(search_score('cruz', 'Bella Cruz') > 0, 'last name finds it');
});

test('search: small misspellings still match', function () {
    assert_true(search_score('chrlie', 'Charlie Santos') > 0, 'chrlie ~ Charlie');
    assert_true(search_score('santoz', 'Charlie Santos') > 0, 'santoz ~ Santos');
    assert_true(search_score('Gracia', 'Maria Garcia') > 0, 'Gracia ~ Garcia');
});

test('search: unrelated words do not match', function () {
    assert_same(0, search_score('zebra', 'Charlie Santos'));
    assert_same(0, search_score('bella xyzzy', 'Bella Cruz'), 'every typed word must match');
});

test('search: exact matches rank above fuzzy ones', function () {
    $rows = [['n' => 'Bello Reyes'], ['n' => 'Bella Cruz'], ['n' => 'Max Lim']];
    $ranked = search_rank($rows, 'bella', fn($r) => [$r['n']]);
    assert_same('Bella Cruz', $ranked[0]['n']);
    assert_same(2, count($ranked), 'Max is not returned');
});

test('format: pesos, codes and badges', function () {
    assert_same('₱1,250.50', peso('1250.5'));
    assert_same('INV-00042', code('INV', 42));
    assert_contains('Partially paid', badge('partially_paid'));
    assert_contains('badge-attention', badge('pending'));
});

test('pet_age reads naturally', function () {
    assert_same('2 yrs', pet_age(date('Y-m-d', strtotime('-2 years'))));
    assert_same('—', pet_age(null));
});
