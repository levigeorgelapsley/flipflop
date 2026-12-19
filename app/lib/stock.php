<?php
declare(strict_types=1);

/*
 * Stock and money figures shared by the dashboard, billing, inventory and reports,
 * so every screen counts the same way.
 *
 * Usable stock = units in batches that have not expired.
 * An item is low when usable stock is at or below its reorder level, and out of stock at 0.
 */

const EXPIRY_WARNING_DAYS = 30;

/** One row per medication/supply with usable stock, reorder level, stock value and status. */
function stock_levels(?int $medicationId = null): array
{
    $sql = "SELECT m.medication_id, m.medication_name, m.unit_of_measure, m.unit_price, m.status,
                   mc.category_name,
                   COALESCE(SUM(CASE WHEN i.expiry_date IS NULL OR i.expiry_date >= CURDATE() THEN i.stock_quantity END), 0) AS usable,
                   COALESCE(SUM(CASE WHEN i.expiry_date < CURDATE() THEN i.stock_quantity END), 0) AS expired,
                   COALESCE(MAX(i.reorder_level), 0) AS reorder_level,
                   COALESCE(SUM(CASE WHEN i.expiry_date IS NULL OR i.expiry_date >= CURDATE() THEN i.stock_quantity * i.unit_cost END), 0) AS stock_value,
                   MIN(CASE WHEN i.stock_quantity > 0 AND i.expiry_date >= CURDATE() THEN i.expiry_date END) AS next_expiry
            FROM medications m
            JOIN medication_categories mc ON mc.med_category_id = m.med_category_id
            LEFT JOIN inventory i ON i.medication_id = m.medication_id
            WHERE m.status = 'active'" . ($medicationId ? ' AND m.medication_id = ?' : '') . "
            GROUP BY m.medication_id
            ORDER BY m.medication_name";
    $rows = q_all($sql, $medicationId ? [$medicationId] : []);
    foreach ($rows as &$r) {
        $r['usable'] = (int) $r['usable'];
        $r['expired'] = (int) $r['expired'];
        $r['reorder_level'] = (int) $r['reorder_level'];
        $r['stock_status'] = stock_status($r['usable'], $r['reorder_level']);
    }
    return $rows;
}

function stock_status(int $usable, int $reorderLevel): string
{
    if ($usable <= 0) {
        return 'out of stock';
    }
    return $usable <= $reorderLevel ? 'low stock' : 'in stock';
}

function low_stock_items(): array
{
    return array_values(array_filter(stock_levels(), fn($r) => $r['stock_status'] !== 'in stock'));
}

/** Batches with stock that expire within the warning window (or already expired). */
function expiring_batches(int $days = EXPIRY_WARNING_DAYS): array
{
    return q_all("SELECT i.inventory_id, i.batch_number, i.stock_quantity, i.expiry_date, m.medication_id, m.medication_name, m.unit_of_measure
                  FROM inventory i JOIN medications m ON m.medication_id = i.medication_id
                  WHERE i.stock_quantity > 0 AND i.expiry_date IS NOT NULL AND i.expiry_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY)
                    AND m.status = 'active'
                  ORDER BY i.expiry_date, m.medication_name", [$days]);
}

/** Amount still owed on each bill = total - payments. */
function bill_balance_sql(): string
{
    return '(b.total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payment_transactions p WHERE p.bill_id = b.bill_id), 0))';
}

function outstanding_total(): string
{
    return (string) q_value('SELECT COALESCE(SUM(' . bill_balance_sql() . "), 0) FROM bills b WHERE b.payment_status <> 'paid'");
}
