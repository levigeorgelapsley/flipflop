<?php
declare(strict_types=1);

// Module 4, unit: exact money arithmetic and invoice codes.

test('money: centavo arithmetic has no floating-point drift', function () {
    assert_same('99.99', money_mul('33.33', 3));
    assert_same('0.30', from_cents(to_cents('0.10') + to_cents('0.20')));
    assert_same(1999999, to_cents('19999.99'));
    assert_same('1250.00', from_cents(125000));
    assert_same('0.00', money_mul('0.00', 7));
});

test('invoice codes are padded and stable', function () {
    assert_same('INV-00042', invoice_code(42));
    assert_same('INV-123456', invoice_code(123456));
});

test('stock shortage message names the item and the numbers', function () {
    $e = new StockShortage('Syringe 3ml', 6, 4, 'piece');
    assert_contains('Not enough stock of Syringe 3ml: this needs 6 pieces, and only 4 usable pieces are in stock.', $e->getMessage());
    assert_true($e instanceof UserError, 'shown to the user like any form error');
});

test('bill rules: the pet is optional and must be a real pet (client request, 2026-12-15)', function () {
    assert_same('exists:pets.pet_id', bill_rules()['pet_id'][1]);
    assert_false(str_contains(bill_rules()['pet_id'][1], 'required'), 'optional');
});
