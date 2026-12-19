<?php
declare(strict_types=1);

// Module 5, unit: stock status boundaries and adjustment reasons.

test('stock status: at the reorder level is low, zero is out', function () {
    assert_same('in stock', stock_status(11, 10));
    assert_same('low stock', stock_status(10, 10));
    assert_same('low stock', stock_status(1, 10));
    assert_same('out of stock', stock_status(0, 10));
    assert_same('out of stock', stock_status(0, 0));
    assert_same('in stock', stock_status(1, 0));
});

test('adjustment reasons cover the cases in Table 24 (used, expired, damaged) plus corrections', function () {
    foreach (['expired', 'damaged', 'used', 'count', 'other'] as $k) {
        assert_true(isset(ADJUST_REASONS[$k]), $k);
    }
});

test('stock counts: 1 takes the singular unit, every other number the plural', function () {
    assert_same('1 vial', stock_qty(1, 'vial'));
    assert_same('3 vials', stock_qty(3, 'vial'));
    assert_same('0 vials', stock_qty(0, 'vial'));
    assert_same('2 boxes', stock_qty(2, 'box'));
    assert_same('5 ml', stock_qty(5, 'ml'));
    assert_same('4 pieces', stock_qty(4, 'pieces'));
    assert_same('2 bottle (60 ml)', stock_qty(2, 'bottle (60 ml)'), 'unusual units are left as typed');
});
