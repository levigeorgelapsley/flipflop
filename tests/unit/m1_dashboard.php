<?php
declare(strict_types=1);

// Module 1, unit: how stock status is decided.

test('stock status: 0 is out of stock', function () {
    assert_same('out of stock', stock_status(0, 5));
});

test('stock status: at the reorder level counts as low', function () {
    assert_same('low stock', stock_status(5, 5));
    assert_same('low stock', stock_status(1, 5));
});

test('stock status: above the reorder level is in stock', function () {
    assert_same('in stock', stock_status(6, 5));
    assert_same('in stock', stock_status(1, 0));
});
