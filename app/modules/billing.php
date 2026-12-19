<?php
declare(strict_types=1);

// Module 4: Billing Management (Tables 20–22; Figures 4, 23, 24, 36, 48 and 58). Cash only.
// A bill, its items, any cash received at once, and the stock it uses are written in ONE transaction:
// if any part fails (for example, not enough stock) nothing is saved.
// Stock: each medication item, plus the supplies linked to each billed service (service_items), is taken
// from the batch that expires first; expired batches are never used.

const PAYMENT_STATUS_LABELS = ['unpaid' => 'Unpaid', 'partially_paid' => 'Partially paid', 'paid' => 'Paid'];

function invoice_code(int $billId): string
{
    return code('INV', $billId);
}

/** The bill for an appointment, if one exists (also tells other screens billing is available). */
function bill_for_appointment(int $appointmentId): ?int
{
    $id = q_value('SELECT bill_id FROM bills WHERE appointment_id = ?', [$appointmentId]);
    return $id ? (int) $id : null;
}

/**
 * Bill rows from item_ref[] ("service:ID" or "medication:ID") and item_qty[].
 * Prices are read from the catalogue now, so the bill keeps the price charged even if it changes later.
 * $charged (when editing a bill): the items already on it, "type:id" => unit price charged. They keep that
 * price, even if the catalogue price has changed or the item is no longer offered.
 */
function parse_bill_items(array $input, array $charged = []): array
{
    $refs = (array) ($input['item_ref'] ?? []);
    $qtys = (array) ($input['item_qty'] ?? []);
    $items = [];
    $errors = [];
    foreach ($refs as $i => $ref) {
        $ref = trim((string) $ref);
        $qty = trim((string) ($qtys[$i] ?? ''));
        if ($ref === '' && ($qty === '' || $qty === '1')) {
            continue;
        }
        if (!preg_match('/^(service|medication):(\d+)$/', $ref, $m)) {
            $errors['items'] = 'Choose each item from the list, or remove the empty row.';
            continue;
        }
        if (!preg_match('/^\d{1,4}$/', $qty) || (int) $qty < 1) {
            $errors['items'] = 'Enter each quantity as a whole number from 1 to 9999.';
            continue;
        }
        [$type, $id] = [$m[1], (int) $m[2]];
        $onBill = isset($charged["$type:$id"]);
        $active = $onBill ? '' : " AND status = 'active'";
        $row = $type === 'service'
            ? q_row("SELECT service_name AS name, price FROM services WHERE service_id = ?$active", [$id])
            : q_row("SELECT medication_name AS name, unit_price AS price FROM medications WHERE medication_id = ?$active", [$id]);
        if ($row && $onBill) {
            $row['price'] = $charged["$type:$id"];
        }
        if (!$row) {
            $errors['items'] = 'One of the items is no longer offered. Choose again.';
            continue;
        }
        $key = "$type:$id";
        if (isset($items[$key])) {
            $items[$key]['quantity'] += (int) $qty;   // the same item twice: add the quantities
        } else {
            $items[$key] = ['item_type' => $type, 'id' => $id, 'name' => $row['name'], 'quantity' => (int) $qty, 'unit_price' => $row['price']];
        }
    }
    if (!$items && !$errors) {
        $errors['items'] = 'Add at least one service or item to bill.';
    }
    if ($errors) {
        throw new UserError('Please fix the highlighted fields.', $errors);
    }
    foreach ($items as &$it) {
        $it['total_amount'] = money_mul($it['unit_price'], $it['quantity']);
    }
    return array_values($items);
}

/** Exact money arithmetic in centavos (no floating-point rounding). */
function to_cents(string|int|float $amount): int
{
    return (int) round(((float) $amount) * 100);
}

function from_cents(int $cents): string
{
    return number_format($cents / 100, 2, '.', '');
}

function money_mul(string $price, int $qty): string
{
    return from_cents(to_cents($price) * $qty);
}

/** Units of each medication this bill uses: billed medications plus each billed service's supplies. */
function bill_stock_needs(array $items): array
{
    $needs = [];
    foreach ($items as $it) {
        if ($it['item_type'] === 'medication') {
            $needs[$it['id']] = ($needs[$it['id']] ?? 0) + $it['quantity'];
        } else {
            foreach (q_all('SELECT medication_id, quantity FROM service_items WHERE service_id = ?', [$it['id']]) as $si) {
                $needs[(int) $si['medication_id']] = ($needs[(int) $si['medication_id']] ?? 0) + (int) $si['quantity'] * $it['quantity'];
            }
        }
    }
    return $needs;
}

/**
 * Take $qty units of a medication from its usable batches, earliest expiry first, logging each batch change.
 * Must run inside a transaction; locks the batches. Throws UserError naming the shortfall.
 */
function deduct_stock(int $medicationId, int $qty, int $userId, string $type, string $reason): void
{
    $batches = lock_usable_stock($medicationId, $qty);
    foreach ($batches as $b) {
        if ($qty === 0) {
            break;
        }
        $take = min($qty, (int) $b['stock_quantity']);
        $before = (int) $b['stock_quantity'];
        q('UPDATE inventory SET stock_quantity = stock_quantity - ? WHERE inventory_id = ?', [$take, $b['inventory_id']]);
        insert('inventory_transactions', [
            'inventory_id' => (int) $b['inventory_id'], 'user_id' => $userId, 'transaction_type' => $type,
            'quantity_change' => -$take, 'previous_quantity' => $before, 'new_quantity' => $before - $take, 'reason' => $reason,
        ]);
        $qty -= $take;
    }
}

/** Lock a medication's usable batches (earliest expiry first) and make sure $qty units are there. */
function lock_usable_stock(int $medicationId, int $qty): array
{
    $batches = q_all('SELECT inventory_id, stock_quantity FROM inventory
                      WHERE medication_id = ? AND stock_quantity > 0 AND (expiry_date IS NULL OR expiry_date >= CURDATE())
                      ORDER BY expiry_date IS NULL, expiry_date, inventory_id FOR UPDATE', [$medicationId]);
    $available = array_sum(array_map('intval', array_column($batches, 'stock_quantity')));
    if ($available < $qty) {
        $m = q_row('SELECT medication_name, unit_of_measure FROM medications WHERE medication_id = ?', [$medicationId]);
        throw new StockShortage($m['medication_name'], $qty, $available, $m['unit_of_measure']);
    }
    return $batches;
}

final class StockShortage extends UserError
{
    public function __construct(public string $item, public int $needed, public int $available, public string $unit)
    {
        parent::__construct("Not enough stock of $item: this needs " . stock_qty($needed, $unit) . ", and only $available usable " . ($available === 1 ? $unit . ' is' : unit_plural($unit) . ' are') . ' in stock.');
    }
}

function bill_rules(): array
{
    return [
        'owner_id' => ['owner', 'required|exists:users.user_id,role=owner'],
        'appointment_id' => ['appointment', 'exists:appointments.appointment_id'],
        'pet_id' => ['pet', 'exists:pets.pet_id'],
        'billing_date' => ['invoice date', 'required|date|not_future'],
        'due_date' => ['due date', 'date'],
        'discount_amount' => ['discount', 'money'],
        'cash_received' => ['cash received now', 'money'],
        'notes' => ['notes', 'max:2000'],
    ];
}

/** Create a bill (and optionally record cash received now). Returns the bill id. */
function create_bill(array $input, array $actor): int
{
    $errors = [];
    try {
        $v = validate($input, bill_rules());
    } catch (UserError $e) {
        $errors = $e->fieldErrors;
    }
    try {
        $items = parse_bill_items($input);
    } catch (UserError $e) {
        $errors += $e->fieldErrors;
    }
    if ($errors) {
        throw new UserError('Please fix the highlighted fields.', $errors);
    }

    $subtotal = array_sum(array_map(fn($i) => to_cents($i['total_amount']), $items));
    $discount = to_cents($v['discount_amount'] ?? '0');
    if ($discount > $subtotal) {
        $errors['discount_amount'] = 'The discount cannot be more than the subtotal of ' . peso(from_cents($subtotal)) . '.';
    }
    $total = $subtotal - $discount;
    $cash = to_cents($v['cash_received'] ?? '0');
    if ($cash > $total) {
        $errors['cash_received'] = 'The cash received cannot be more than the total of ' . peso(from_cents($total)) . '. Give the change back and enter ' . peso(from_cents($total)) . '.';
    }
    if ($v['due_date'] !== null && $v['due_date'] < $v['billing_date']) {
        $errors['due_date'] = 'The due date cannot be before the invoice date.';
    }
    $apptId = $v['appointment_id'] !== null ? (int) $v['appointment_id'] : null;
    // The pet: an appointment bill takes the visit's pet;
    // a walk-in may name one of the owner's own pets, or none.
    $petId = $v['pet_id'] !== null ? (int) $v['pet_id'] : null;
    if (!$apptId && $petId && (int) q_value('SELECT owner_id FROM pets WHERE pet_id = ?', [$petId]) !== (int) $v['owner_id']) {
        $errors['pet_id'] = 'This pet belongs to another owner. Choose one of this owner\'s pets, or no pet.';
    }
    if ($apptId) {
        $petId = (int) q_value('SELECT pet_id FROM appointments WHERE appointment_id = ?', [$apptId]);
        $a = q_row('SELECT a.owner_id, st.status_name FROM appointments a JOIN appointment_status st ON st.status_id = a.status_id WHERE a.appointment_id = ?', [$apptId]);
        if ((int) $a['owner_id'] !== (int) $v['owner_id']) {
            $errors['appointment_id'] = 'This appointment belongs to another owner.';
        } elseif ($a['status_name'] !== 'completed') {
            $errors['appointment_id'] = 'Only a completed appointment can be billed. Mark the visit completed first.';
        } elseif (bill_for_appointment($apptId)) {
            $errors['appointment_id'] = 'This appointment already has a bill.';
        }
    }
    if ($errors) {
        throw new UserError('Please fix the highlighted fields.', $errors);
    }

    $billId = transaction(function () use ($v, $items, $subtotal, $discount, $total, $cash, $apptId, $petId, $actor) {
        // Check (and lock) the stock first, so a refused bill does not use up an invoice number.
        $needs = bill_stock_needs($items);
        try {
            foreach ($needs as $medId => $qty) {
                lock_usable_stock((int) $medId, $qty);
            }
        } catch (StockShortage $s) {
            throw new UserError('Please fix the highlighted fields.', ['items' => $s->getMessage() . ' Add stock in Inventory, or change the bill. Nothing has been saved.']);
        }
        $billId = insert('bills', [
            'appointment_id' => $apptId, 'owner_id' => (int) $v['owner_id'], 'pet_id' => $petId, 'created_by' => (int) $actor['user_id'],
            'billing_date' => $v['billing_date'], 'due_date' => $v['due_date'],
            'subtotal' => from_cents($subtotal), 'discount_amount' => from_cents($discount), 'total_amount' => from_cents($total),
            'payment_status' => $total === 0 ? 'paid' : 'unpaid', 'notes' => $v['notes'],
        ]);
        foreach ($items as $it) {
            insert('bill_items', [
                'bill_id' => $billId, 'item_type' => $it['item_type'],
                'service_id' => $it['item_type'] === 'service' ? $it['id'] : null,
                'medication_id' => $it['item_type'] === 'medication' ? $it['id'] : null,
                'quantity' => $it['quantity'], 'unit_price' => $it['unit_price'], 'total_amount' => $it['total_amount'],
            ]);
        }
        foreach ($needs as $medId => $qty) {
            deduct_stock((int) $medId, $qty, (int) $actor['user_id'], 'billing', 'Billed on ' . invoice_code($billId));
        }
        if ($cash > 0) {
            insert_payment($billId, $cash, $v['billing_date'], (int) $actor['user_id'], 'Paid when billed');
        }
        return $billId;
    });

    notify_bill($billId, 'statement');
    if ($cash > 0) {
        notify_bill($billId, 'receipt', (int) q_value('SELECT MAX(transaction_id) FROM payment_transactions WHERE bill_id = ?', [$billId]));
    }
    if (function_exists('check_low_stock')) {
        check_low_stock(bill_stock_needs($items));
    }
    return $billId;
}

/**
 * marking an appointment completed creates its bill automatically,
 * filled from the visit (its owner, pet and booked services, one of each), dated today, no discount, no cash yet.
 * Goes through create_bill(), so every billing and stock rule still applies.
 * Returns [bill id, null] on success, or [null, reason] when the bill could not be made; the visit stays completed
 * either way and the bill can then be made by hand from the appointment.
 */
function auto_bill_appointment(int $appointmentId, array $actor): array
{
    if ($existing = bill_for_appointment($appointmentId)) {
        return [$existing, null];
    }
    $a = find_appointment($appointmentId);
    if (!$a['services']) {
        return [null, 'This visit has no services booked, so no bill was made.'];
    }
    try {
        $id = create_bill([
            'owner_id' => (string) $a['owner_id'], 'appointment_id' => (string) $appointmentId,
            'billing_date' => date('Y-m-d'),
            'item_ref' => array_map(fn($s) => 'service:' . $s['service_id'], $a['services']),
            'item_qty' => array_fill(0, count($a['services']), '1'),
        ], $actor);
        return [$id, null];
    } catch (UserError $e) {
        return [null, $e->fieldErrors ? implode(' ', $e->fieldErrors) : $e->getMessage()];
    }
}

/**
 * the items of a bill stay editable until it is fully paid, so medicine
 * given during a visit, or a discount, can go on the visit's own bill (auto-created ones included). A partial
 * payment does not lock them, but an edit cannot bring the total below what has been paid.
 * Once the bill is fully paid the items are locked; only the due date and notes can change.
 */
function bill_items_editable(array $bill): bool
{
    return $bill['payment_status'] !== 'paid';
}

/** Refuses a new total below the cash already received on the bill. */
function check_total_covers_paid(int $total, int $paid): void
{
    if ($total < $paid) {
        throw new UserError('Please fix the highlighted fields.', ['items' => peso(from_cents($paid)) . ' has already been paid on this bill, so its total cannot go below ' . peso(from_cents($paid))
            . '. With these changes it would be ' . peso(from_cents($total)) . '. Nothing has been saved.']);
    }
}

/** A bill's current items in the shape parse_bill_items() returns. */
function bill_current_items(int $billId): array
{
    return array_map(fn($r) => [
        'item_type' => $r['item_type'], 'id' => (int) ($r['service_id'] ?? $r['medication_id']),
        'quantity' => (int) $r['quantity'], 'unit_price' => $r['unit_price'], 'total_amount' => $r['total_amount'],
    ], q_all('SELECT * FROM bill_items WHERE bill_id = ? ORDER BY item_id', [$billId]));
}

/** Stock log reasons that belong to one bill: what it took and what was returned when it was edited. */
function bill_stock_reasons(int $billId): array
{
    $code = invoice_code($billId);
    return ["Billed on $code", "Billed on $code (bill edited)", "Returned from $code (bill edited)"];
}

/**
 * Put $qty units of a medication back into the batches this bill took them from, latest expiry first
 * (the reverse of how they were taken). Logged as a positive "billing" change, so the inventory report's
 * "used for bills" figure stays the net amount. Inside a transaction.
 */
function return_bill_stock(int $billId, int $medicationId, int $qty, int $userId): void
{
    $reasons = bill_stock_reasons($billId);
    $batches = q_all('SELECT i.inventory_id, -SUM(t.quantity_change) AS taken
                      FROM inventory_transactions t JOIN inventory i ON i.inventory_id = t.inventory_id
                      WHERE i.medication_id = ? AND t.transaction_type = \'billing\' AND t.reason IN (?, ?, ?)
                      GROUP BY i.inventory_id, i.expiry_date HAVING taken > 0
                      ORDER BY i.expiry_date IS NULL DESC, i.expiry_date DESC, i.inventory_id DESC', [$medicationId, ...$reasons]);
    foreach ($batches as $b) {
        if ($qty === 0) {
            break;
        }
        $put = min($qty, (int) $b['taken']);
        $before = (int) q_value('SELECT stock_quantity FROM inventory WHERE inventory_id = ? FOR UPDATE', [$b['inventory_id']]);
        q('UPDATE inventory SET stock_quantity = stock_quantity + ? WHERE inventory_id = ?', [$put, $b['inventory_id']]);
        insert('inventory_transactions', [
            'inventory_id' => (int) $b['inventory_id'], 'user_id' => $userId, 'transaction_type' => 'billing',
            'quantity_change' => $put, 'previous_quantity' => $before, 'new_quantity' => $before + $put, 'reason' => $reasons[2],
        ]);
        $qty -= $put;
    }
}

/**
 * Change a bill that is not fully paid: its items, discount, due date and notes, in ONE transaction with the stock.
 * Units added are taken earliest expiry first (expired stock never used); units removed go back.
 * Not enough stock refuses the whole change and nothing is saved.
 */
function update_bill(int $billId, array $input, array $actor): void
{
    $bill = find_bill($billId);
    if (!bill_items_editable($bill)) {
        throw new UserError('This bill is fully paid, so its items can no longer be changed.');
    }
    $charged = [];
    foreach (bill_current_items($billId) as $it) {
        $charged[$it['item_type'] . ':' . $it['id']] = $it['unit_price'];
    }
    $errors = [];
    try {
        $v = validate($input, ['due_date' => ['due date', 'date'], 'discount_amount' => ['discount', 'money'], 'notes' => ['notes', 'max:2000']]);
    } catch (UserError $e) {
        $errors = $e->fieldErrors;
    }
    try {
        $items = parse_bill_items($input, $charged);
    } catch (UserError $e) {
        $errors += $e->fieldErrors;
    }
    if ($errors) {
        throw new UserError('Please fix the highlighted fields.', $errors);
    }
    $subtotal = array_sum(array_map(fn($i) => to_cents($i['total_amount']), $items));
    $discount = to_cents($v['discount_amount'] ?? '0');
    if ($discount > $subtotal) {
        $errors['discount_amount'] = 'The discount cannot be more than the subtotal of ' . peso(from_cents($subtotal)) . '.';
    }
    if ($v['due_date'] !== null && $v['due_date'] < $bill['billing_date']) {
        $errors['due_date'] = 'The due date cannot be before the invoice date.';
    }
    if ($errors) {
        throw new UserError('Please fix the highlighted fields.', $errors);
    }
    $total = $subtotal - $discount;
    check_total_covers_paid($total, to_cents($bill['paid']));

    $result = transaction(function () use ($billId, $v, $items, $subtotal, $discount, $total, $actor) {
        $locked = q_row('SELECT payment_status FROM bills WHERE bill_id = ? FOR UPDATE', [$billId]);
        if ($locked['payment_status'] === 'paid') {
            throw new UserError('This bill was just paid in full, so its items can no longer be changed. Nothing has been saved.');
        }
        $paid = to_cents((string) q_value('SELECT COALESCE(SUM(amount_paid), 0) FROM payment_transactions WHERE bill_id = ?', [$billId]));
        check_total_covers_paid($total, $paid);   // again: a payment may have come in meanwhile
        $before = bill_current_items($billId);
        $shape = fn(array $list) => implode(',', array_map(fn($i) => $i['item_type'] . ':' . $i['id'] . 'x' . $i['quantity'], $list));
        $changed = $shape($before) !== $shape($items)
            || to_cents((string) q_value('SELECT discount_amount FROM bills WHERE bill_id = ?', [$billId])) !== $discount;
        // Stock: only the difference between the old and the new items moves.
        $old = bill_stock_needs($before);
        $new = bill_stock_needs($items);
        $add = [];
        $back = [];
        foreach ($old + $new as $medId => $_) {
            $d = ($new[$medId] ?? 0) - ($old[$medId] ?? 0);
            if ($d > 0) {
                $add[$medId] = $d;
            } elseif ($d < 0) {
                $back[$medId] = -$d;
            }
        }
        try {
            foreach ($add as $medId => $qty) {
                lock_usable_stock((int) $medId, $qty);
            }
        } catch (StockShortage $s) {
            throw new UserError('Please fix the highlighted fields.', ['items' => $s->getMessage() . ' Add stock in Inventory, or change the bill. Nothing has been saved.']);
        }
        foreach ($back as $medId => $qty) {
            return_bill_stock($billId, (int) $medId, $qty, (int) $actor['user_id']);
        }
        foreach ($add as $medId => $qty) {
            deduct_stock((int) $medId, $qty, (int) $actor['user_id'], 'billing', 'Billed on ' . invoice_code($billId) . ' (bill edited)');
        }
        q('DELETE FROM bill_items WHERE bill_id = ?', [$billId]);
        foreach ($items as $it) {
            insert('bill_items', [
                'bill_id' => $billId, 'item_type' => $it['item_type'],
                'service_id' => $it['item_type'] === 'service' ? $it['id'] : null,
                'medication_id' => $it['item_type'] === 'medication' ? $it['id'] : null,
                'quantity' => $it['quantity'], 'unit_price' => $it['unit_price'], 'total_amount' => $it['total_amount'],
            ]);
        }
        update('bills', [
            'subtotal' => from_cents($subtotal), 'discount_amount' => from_cents($discount), 'total_amount' => from_cents($total),
            'payment_status' => $paid >= $total ? 'paid' : ($paid > 0 ? 'partially_paid' : 'unpaid'), 'due_date' => $v['due_date'], 'notes' => $v['notes'],
        ], 'bill_id = ?', [$billId]);
        return [$add, $changed];
    });

    [$added, $changed] = $result;
    if ($changed) {
        notify_bill($billId, 'statement');   // the owner's earlier statement is out of date now
    }
    if ($added && function_exists('check_low_stock')) {
        check_low_stock($added);
    }
}

/** Insert a payment row with the next receipt number and update the bill's status. Inside a transaction. */
function insert_payment(int $billId, int $cents, string $date, int $userId, ?string $notes): int
{
    $id = insert('payment_transactions', [
        'bill_id' => $billId, 'processed_by' => $userId, 'payment_date' => $date, 'amount_paid' => from_cents($cents),
        'receipt_number' => 'TMP-' . bin2hex(random_bytes(8)), 'notes' => $notes,
    ]);
    q('UPDATE payment_transactions SET receipt_number = ? WHERE transaction_id = ?', ['OR-' . substr($date, 0, 4) . '-' . sprintf('%06d', $id), $id]);
    $paid = to_cents((string) q_value('SELECT COALESCE(SUM(amount_paid), 0) FROM payment_transactions WHERE bill_id = ?', [$billId]));
    $total = to_cents((string) q_value('SELECT total_amount FROM bills WHERE bill_id = ?', [$billId]));
    update('bills', ['payment_status' => $paid >= $total ? 'paid' : 'partially_paid'], 'bill_id = ?', [$billId]);
    return $id;
}

/** Record a cash payment against a bill (Table 21). Returns the payment id. */
function record_payment(int $billId, array $input, array $actor): int
{
    $v = validate($input, [
        'amount_paid' => ['amount received', 'required|money|min_value:0.01'],
        'payment_date' => ['payment date', 'required|date|not_future'],
        'payment_notes' => ['notes', 'max:500'],
    ]);
    $id = transaction(function () use ($billId, $v, $actor) {
        $bill = q_row('SELECT bill_id, billing_date, total_amount FROM bills WHERE bill_id = ? FOR UPDATE', [$billId]);
        if (!$bill) {
            abort(404, 'That bill was not found.');
        }
        $balance = to_cents($bill['total_amount']) - to_cents((string) q_value('SELECT COALESCE(SUM(amount_paid), 0) FROM payment_transactions WHERE bill_id = ?', [$billId]));
        $amount = to_cents($v['amount_paid']);
        if ($balance <= 0) {
            throw new UserError('This bill is already fully paid.');
        }
        if ($amount > $balance) {
            throw new UserError('Please fix the highlighted fields.', ['amount_paid' => 'The balance is only ' . peso(from_cents($balance)) . '. Enter ' . peso(from_cents($balance)) . ' or less, and give back any change.']);
        }
        if ($v['payment_date'] < $bill['billing_date']) {
            throw new UserError('Please fix the highlighted fields.', ['payment_date' => 'The payment date cannot be before the invoice date (' . fmt_date($bill['billing_date']) . ').']);
        }
        return insert_payment($billId, $amount, $v['payment_date'], (int) $actor['user_id'], $v['payment_notes']);
    });
    notify_bill($billId, 'receipt', $id);
    return $id;
}

function find_bill(int $id): array
{
    $b = q_row('SELECT b.*, ' . bill_balance_sql() . ' AS balance, o.first_name, o.last_name, o.email, o.contact_number, o.address, o.city, o.province,
                       c.first_name AS creator_first_name, c.last_name AS creator_last_name,
                       a.appointment_date, a.appointment_time, p.pet_name, p.pet_id, pt.type_name
                FROM bills b JOIN users o ON o.user_id = b.owner_id JOIN users c ON c.user_id = b.created_by
                LEFT JOIN appointments a ON a.appointment_id = b.appointment_id
                LEFT JOIN pets p ON p.pet_id = b.pet_id LEFT JOIN pet_types pt ON pt.pet_type_id = p.pet_type_id
                WHERE b.bill_id = ?', [$id]);
    if (!$b) {
        abort(404, 'That bill was not found.');
    }
    $b['items'] = q_all("SELECT bi.*, COALESCE(s.service_name, m.medication_name) AS name, m.unit_of_measure
                         FROM bill_items bi LEFT JOIN services s ON s.service_id = bi.service_id LEFT JOIN medications m ON m.medication_id = bi.medication_id
                         WHERE bi.bill_id = ? ORDER BY bi.item_type = 'medication', bi.item_id", [$id]);
    $b['payments'] = q_all('SELECT pt.*, u.first_name, u.last_name FROM payment_transactions pt JOIN users u ON u.user_id = pt.processed_by WHERE pt.bill_id = ? ORDER BY pt.payment_date, pt.transaction_id', [$id]);
    $b['paid'] = from_cents(to_cents($b['total_amount']) - to_cents($b['balance']));
    $b['overdue'] = $b['payment_status'] !== 'paid' && $b['due_date'] !== null && $b['due_date'] < date('Y-m-d');
    return $b;
}

/** Bills for the list (Table 22). $status: unpaid, partially_paid, paid, outstanding, overdue. */
function bill_list(string $from, string $to, string $status = '', ?int $ownerId = null, string $term = ''): array
{
    $where = ['b.billing_date BETWEEN ? AND ?'];
    $params = [$from, $to];
    if (isset(PAYMENT_STATUS_LABELS[$status])) {
        $where[] = 'b.payment_status = ?';
        $params[] = $status;
    } elseif ($status === 'outstanding') {
        $where[] = "b.payment_status <> 'paid'";
    } elseif ($status === 'overdue') {
        $where[] = "b.payment_status <> 'paid' AND b.due_date < CURDATE()";
    }
    if ($ownerId) {
        $where[] = 'b.owner_id = ?';
        $params[] = $ownerId;
    }
    $rows = q_all('SELECT b.bill_id, b.billing_date, b.due_date, b.total_amount, b.payment_status, ' . bill_balance_sql() . ' AS balance,
                          o.user_id AS owner_id, o.first_name, o.last_name, o.contact_number, p.pet_name
                   FROM bills b JOIN users o ON o.user_id = b.owner_id
                   LEFT JOIN pets p ON p.pet_id = b.pet_id
                   WHERE ' . implode(' AND ', $where) . ' ORDER BY b.billing_date DESC, b.bill_id DESC', $params);
    foreach ($rows as &$r) {
        $r['code'] = invoice_code((int) $r['bill_id']);
        $r['overdue'] = $r['payment_status'] !== 'paid' && $r['due_date'] !== null && $r['due_date'] < date('Y-m-d');
    }
    unset($r);
    if ($term !== '') {
        $rows = search_rank($rows, $term, fn($r) => [$r['code'], $r['first_name'] . ' ' . $r['last_name'], (string) $r['pet_name'], (string) $r['contact_number']], 5000);
    }
    return $rows;
}

/** Billing page summary (Figure 36): what is still owed, and the period's billed and collected totals. Collections are cash received in the period. */
function billing_summary(string $from, string $to): array
{
    return [
        'collected' => (string) q_value('SELECT COALESCE(SUM(amount_paid), 0) FROM payment_transactions WHERE payment_date BETWEEN ? AND ?', [$from, $to]),
        'billed' => (string) q_value('SELECT COALESCE(SUM(total_amount), 0) FROM bills WHERE billing_date BETWEEN ? AND ?', [$from, $to]),
        'invoices' => (int) q_value('SELECT COUNT(*) FROM bills WHERE billing_date BETWEEN ? AND ?', [$from, $to]),
        'outstanding' => outstanding_total(),
        'owed_bills' => (int) q_value("SELECT COUNT(*) FROM bills WHERE payment_status <> 'paid'"),
    ];
}

/**
 * Accounts receivable by age (Table 22 "aging of accounts"): what is still owed, grouped by days past due.
 * Bills without a due date count from the invoice date.
 */
function receivables_aging(): array
{
    $buckets = ['Not yet due' => 0, '1–30 days' => 0, '31–60 days' => 0, '61–90 days' => 0, 'Over 90 days' => 0];
    $counts = array_fill_keys(array_keys($buckets), 0);
    $rows = q_all('SELECT ' . bill_balance_sql() . " AS balance, DATEDIFF(CURDATE(), COALESCE(b.due_date, b.billing_date)) AS days
                   FROM bills b WHERE b.payment_status <> 'paid'");
    foreach ($rows as $r) {
        $d = (int) $r['days'];
        $k = $d <= 0 ? 'Not yet due' : ($d <= 30 ? '1–30 days' : ($d <= 60 ? '31–60 days' : ($d <= 90 ? '61–90 days' : 'Over 90 days')));
        $buckets[$k] += to_cents($r['balance']);
        $counts[$k]++;
    }
    $out = [];
    foreach ($buckets as $k => $c) {
        $out[] = ['label' => $k, 'amount' => from_cents($c), 'count' => $counts[$k]];
    }
    return $out;
}

/** Email a billing statement or a payment receipt to the owner (Figure 23). */
function notify_bill(int $billId, string $kind, ?int $paymentId = null): ?int
{
    if (setting('notify_billing', '1') !== '1') {   // Settings › Notifications: bills and receipts
        return null;
    }
    $b = find_bill($billId);
    $code = invoice_code($billId);
    $lines = array_map(fn($i) => sprintf('- %s × %d: %s', $i['name'], $i['quantity'], peso($i['total_amount'])), $b['items']);
    $summary = "Subtotal: " . peso($b['subtotal']) . ((float) $b['discount_amount'] > 0 ? "\nDiscount: −" . peso($b['discount_amount']) : '') . "\nTotal: " . peso($b['total_amount'])
        . "\nPaid so far: " . peso($b['paid']) . "\nBalance: " . peso($b['balance']);
    if ($kind === 'statement') {
        $subject = "Billing statement $code" . ($b['pet_name'] ? " for {$b['pet_name']}" : '');
        $paras = ["Here is your billing statement from " . fmt_date($b['billing_date']) . '.', implode("\n", $lines), $summary,
            (float) $b['balance'] > 0 ? 'Please pay the balance in cash at the clinic' . ($b['due_date'] ? ' by ' . fmt_date($b['due_date']) : '') . '.' : 'This bill is fully paid. Thank you.'];
        return send_email('billing_statement', (int) $b['owner_id'], $b['email'], $subject, email_body($b['first_name'], $paras), $billId);
    }
    $p = q_row('SELECT * FROM payment_transactions WHERE transaction_id = ?', [$paymentId]);
    $subject = "Receipt {$p['receipt_number']} for " . peso($p['amount_paid']);
    $paras = ["We received your cash payment. Thank you.", "Receipt number: {$p['receipt_number']}\nDate: " . fmt_date($p['payment_date']) . "\nAmount received: " . peso($p['amount_paid']) . "\nFor invoice: $code",
        $summary];
    return send_email('payment_receipt', (int) $b['owner_id'], $b['email'], $subject, email_body($b['first_name'], $paras), $paymentId);
}

/** Choices for the bill form: services and stocked items with price and usable stock. */
function billable_catalogue(): array
{
    $out = ['Services' => [], 'Medications and supplies' => []];
    $data = [];
    foreach (q_all("SELECT service_id, service_name, price FROM services WHERE status = 'active' ORDER BY service_name") as $s) {
        $out['Services']['service:' . $s['service_id']] = $s['service_name'] . ' · ' . peso($s['price']);
        $data['service:' . $s['service_id']] = ['price' => $s['price']];
    }
    foreach (stock_levels() as $m) {
        $out['Medications and supplies']['medication:' . $m['medication_id']] = $m['medication_name'] . ' · ' . peso($m['unit_price']) . ' / ' . $m['unit_of_measure'] . ' · ' . $m['usable'] . ' in stock';
        $data['medication:' . $m['medication_id']] = ['price' => $m['unit_price'], 'stock' => $m['usable'], 'unit' => $m['unit_of_measure'], 'units' => unit_plural($m['unit_of_measure'])];
    }
    return [$out, $data];
}

/** Completed appointments without a bill, per owner, for the bill form. */
function unbilled_appointments(): array
{
    $out = [];
    foreach (q_all("SELECT a.appointment_id, a.owner_id, a.pet_id, a.appointment_date, a.appointment_time, p.pet_name
                    FROM appointments a JOIN appointment_status st ON st.status_id = a.status_id JOIN pets p ON p.pet_id = a.pet_id
                    WHERE st.status_name = 'completed' AND NOT EXISTS (SELECT 1 FROM bills b WHERE b.appointment_id = a.appointment_id)
                    ORDER BY a.appointment_date DESC, a.appointment_time DESC") as $a) {
        $out[$a['owner_id']][] = ['id' => (int) $a['appointment_id'], 'pet' => (int) $a['pet_id'], 'label' => $a['pet_name'] . ' · ' . fmt_date($a['appointment_date']) . ', ' . fmt_time($a['appointment_time'])];
    }
    return $out;
}

// ---------------- Bill PDFs: the invoice and receipt as files ----------------
// The same content as the print view, as a downloaded file. Drawn with the same PDF
// writer as the reports, in the same plain style: portrait A4, black and white, clinic header, page numbers.

/** @return array{0: Pdf, 1: Closure} the document and a function that starts a page and returns its first y */
function bill_pdf_start(string $docTitle, string $heading, array $metaLines): array
{
    $pdf = new Pdf('P');
    $pdf->setTitle($docTitle);
    $start = function () use ($pdf, $heading, $metaLines): float {
        $m = 48;
        $pdf->addPage();
        $y = $m;
        $pdf->setFont(true, 11);
        $pdf->text($m, $y, setting('clinic_name', 'Paws, Beaks & Hooves Veterinary Clinic'), '#000000');
        $y += 15;
        $contact = implode('  ·  ', array_filter([setting('clinic_address', ''), setting('clinic_contact_number', ''), setting('clinic_email', '')], fn($v) => trim((string) $v) !== ''));
        if ($contact !== '') {
            $pdf->setFont(false, 8.5);
            $pdf->text($m, $y, $pdf->fit($contact, $pdf->w - 2 * $m), '#444444');
            $y += 13;
        }
        $pdf->line($m, $y, $pdf->w - $m, $y, '#000000', 1);
        $y += 14;
        $pdf->setFont(true, 15);
        $pdf->text($m, $y, $heading, '#000000');
        $y += 21;
        $pdf->setFont(false, 9);
        $pdf->text($m, $y, implode('   ·   ', $metaLines), '#444444');
        return $y + 24;
    };
    return [$pdf, $start];
}

function bill_pdf_finish(Pdf $pdf, string $docTitle): string
{
    $clinic = setting('clinic_name', 'Paws, Beaks & Hooves Veterinary Clinic');
    $pdf->eachPage(function (Pdf $p, int $page, int $count) use ($clinic, $docTitle) {
        $m = 48;
        $p->setFont(false, 7.5);
        $p->line($m, $p->h - 40, $p->w - $m, $p->h - 40, '#000000', 0.5);
        $p->text($m, $p->h - 34, $p->fit($clinic . ' · ' . $docTitle, $p->w - 2 * $m - 70), '#444444');
        $p->text($p->w - $m, $p->h - 34, "Page $page of $count", '#444444', 'R');
    });
    return $pdf->output();
}

/** Label-and-value rows (Billed to, Pet, ...). Returns the new y. */
function bill_pdf_details(Pdf $pdf, float $y, array $rows): float
{
    $m = 48;
    $labelW = 150;
    $valueW = $pdf->w - 2 * $m - $labelW;
    foreach ($rows as [$label, $value, $sub]) {
        $pdf->setFont(false, 9);
        $pdf->text($m, $y, $label, '#444444');
        $pdf->setFont(false, 10);
        $h = $pdf->paragraph($m + $labelW, $y, $valueW, $value, '#000000');
        if ($sub !== '') {
            $pdf->setFont(false, 8.5);
            $h += $pdf->paragraph($m + $labelW, $y + $h, $valueW, $sub, '#444444');
        }
        $y += max($h, 13) + 7;
    }
    return $y;
}

function bill_invoice_pdf(array $b): string
{
    $code = invoice_code((int) $b['bill_id']);
    $docTitle = 'Invoice ' . $code;
    $meta = ['Date: ' . fmt_date($b['billing_date'])];
    if ($b['due_date']) {
        $meta[] = 'Due: ' . fmt_date($b['due_date']);
    }
    $meta[] = ucfirst(str_replace('_', ' ', (string) $b['payment_status']));
    [$pdf, $start] = bill_pdf_start($docTitle, $docTitle, $meta);
    $m = 48;
    $innerW = $pdf->w - 2 * $m;
    $bottom = $pdf->h - 56;
    $y = $start();

    $y = bill_pdf_details($pdf, $y, [
        ['Billed to', $b['first_name'] . ' ' . $b['last_name'], implode(' · ', array_filter([implode(', ', array_filter([$b['address'], $b['city']])), $b['contact_number']]))],
        ['Pet', $b['pet_name'] ? $b['pet_name'] . ' (' . $b['type_name'] . ', ' . ($b['appointment_id'] ? 'visit on ' . fmt_date($b['appointment_date']) : 'walk-in') . ')' : 'Walk-in, no pet named', ''],
    ]);
    $y += 8;

    // Items: a ruled heading, a hairline under each row, the heading repeated on a new page.
    $cols = [['Description', 0.52, 'L'], ['Qty', 0.16, 'R'], ['Unit price', 0.16, 'R'], ['Amount', 0.16, 'R']];
    $rowH = 16;
    $cell = function (array $texts, bool $bold) use ($pdf, $cols, $m, $innerW, &$y) {
        $pdf->setFont($bold, $bold ? 8.5 : 9);
        $x = $m;
        foreach ($cols as $i => [, $share, $align]) {
            $w = $innerW * $share;
            $t = $pdf->fit($texts[$i], $w - 8);
            $pdf->text($align === 'R' ? $x + $w - 4 : $x + 4, $y + 4, $t, '#000000', $align);
            $x += $w;
        }
    };
    $head = function () use ($pdf, $cell, $cols, $m, $innerW, $rowH, &$y) {
        $pdf->line($m, $y, $m + $innerW, $y, '#000000', 0.75);
        $cell(array_column($cols, 0), true);
        $y += $rowH + 1;
        $pdf->line($m, $y, $m + $innerW, $y, '#000000', 0.75);
    };
    $pdf->setFont(true, 10.5);
    $pdf->text($m, $y, 'Items', '#000000');
    $y += 16;
    $head();
    $items = $b['items'];
    foreach ($items as $i => $it) {
        if ($y + $rowH > $bottom) {
            $y = $start();
            $pdf->setFont(true, 9);
            $pdf->text($m, $y, 'Items (continued)', '#444444');
            $y += 14;
            $head();
        }
        $cell([$it['name'], stock_qty((int) $it['quantity'], (string) $it['unit_of_measure']), peso($it['unit_price']), peso($it['total_amount'])], false);
        $y += $rowH;
        $last = $i === count($items) - 1;
        $pdf->line($m, $y, $m + $innerW, $y, $last ? '#000000' : '#9a9a9a', $last ? 0.75 : 0.35);
    }
    $y += 12;

    // Totals on the right, as on the print view.
    $totals = [['Subtotal', peso($b['subtotal']), false]];
    if ((float) $b['discount_amount'] > 0) {
        $totals[] = ['Discount', '−' . peso($b['discount_amount']), false];
    }
    $totals[] = ['Total', peso($b['total_amount']), true];
    $totals[] = ['Paid', peso($b['paid']), false];
    $totals[] = ['Balance', peso($b['balance']), true];
    if ($y + count($totals) * 17 + 60 > $bottom) {
        $y = $start();
    }
    $left = $m + $innerW - 220;
    foreach ($totals as [$label, $value, $strong]) {
        if ($strong) {
            $pdf->line($left, $y - 3, $m + $innerW, $y - 3, '#000000', 0.75);
        }
        $pdf->setFont($strong, $strong ? 10.5 : 9.5);
        $pdf->text($left, $y, $label, '#000000');
        $pdf->text($m + $innerW - 4, $y, $value, '#000000', 'R');
        $y += 17;
    }
    $y += 10;

    $pdf->setFont(false, 9);
    if ($b['notes']) {
        $text = 'Notes: ' . preg_replace('/\s*\R\s*/', ' ', (string) $b['notes']);
        if ($y + count($pdf->wrap($text, $innerW)) * 12.2 > $bottom) {
            $y = $start();
        }
        $y += $pdf->paragraph($m, $y, $innerW, $text, '#000000') + 8;
    }
    if ($y + 14 > $bottom) {
        $y = $start();
    }
    $pdf->setFont(false, 8.5);
    $pdf->paragraph($m, $y, $innerW, 'Payment in cash at the clinic. Prepared by ' . $b['creator_first_name'] . ' ' . $b['creator_last_name'] . '.', '#444444');
    return bill_pdf_finish($pdf, $docTitle);
}

/** @param array $p a payment_transactions row with staff_first_name and staff_last_name */
function bill_receipt_pdf(array $p, array $b): string
{
    $docTitle = 'Receipt ' . $p['receipt_number'];
    [$pdf, $start] = bill_pdf_start($docTitle, 'Official receipt', ['No. ' . $p['receipt_number'], 'Date: ' . fmt_date($p['payment_date'])]);
    $rows = [
        ['Received from', $b['first_name'] . ' ' . $b['last_name'], ''],
        ['Amount', peso($p['amount_paid']) . ' in cash', ''],
        ['For', 'Invoice ' . invoice_code((int) $b['bill_id']) . ' of ' . fmt_date($b['billing_date']) . ($b['pet_name'] ? ' · ' . $b['pet_name'] : ''), ''],
        ['Invoice total', peso($b['total_amount']), ''],
        ['Balance after all payments', peso($b['balance']), ''],
    ];
    if ($p['notes']) {
        $rows[] = ['Notes', (string) $p['notes'], ''];
    }
    $rows[] = ['Received by', $p['staff_first_name'] . ' ' . $p['staff_last_name'], ''];
    bill_pdf_details($pdf, $start(), $rows);
    return bill_pdf_finish($pdf, $docTitle);
}

/** The payment row the receipt page and its PDF show; 404 when missing or another owner's. */
function receipt_for(int $transactionId, array $user): array
{
    $p = q_row('SELECT pt.*, u.first_name AS staff_first_name, u.last_name AS staff_last_name FROM payment_transactions pt JOIN users u ON u.user_id = pt.processed_by WHERE pt.transaction_id = ?', [$transactionId]);
    if (!$p) {
        abort(404, 'That receipt was not found.');
    }
    $bill = find_bill((int) $p['bill_id']);
    if ($user['role'] === ROLE_OWNER && (int) $bill['owner_id'] !== (int) $user['user_id']) {
        abort(404, 'That receipt was not found.');
    }
    return [$p, $bill];
}

// ---------------- Routes ----------------

route('GET', '/billing', function () {
    $user = require_staff();
    $money = can_see_earnings($user);   // staff see each bill, not the clinic's totals
    [$from, $to] = date_filters(date('Y-m-01', strtotime('-2 months')), date('Y-m-d'));
    $status = query_param('status');
    $ownerId = (int) query_param('owner_id') ?: null;
    $term = query_param('q');
    // Outstanding and overdue lists look at every unpaid bill, whatever its date.
    $rows = bill_list(in_array($status, ['outstanding', 'overdue', 'unpaid', 'partially_paid'], true) && !isset($_GET['from']) ? '2000-01-01' : $from, $to, $status, $ownerId, $term);
    [$rows, $page, $pages, $total] = paginate($rows);
    return render('billing/index', compact('rows', 'page', 'pages', 'total', 'from', 'to', 'status', 'ownerId', 'term') + [
        'title' => 'Billing', 'money' => $money,
        'summary' => $money ? billing_summary($from, $to) : null, 'aging' => $money ? receivables_aging() : [],
        'ownerName' => $ownerId ? full_name(find_owner($ownerId)) : null,
    ]);
});

$billForm = function () {
    $user = require_staff();
    return with_form(
        function () use ($user) {
            $before = last_email_id();
            $id = create_bill($_POST, $user);
            flash('success', 'Bill ' . invoice_code($id) . ' created and stock updated.' . email_note($before));
            redirect('billing/' . $id);
        },
        function ($errors, $state) use ($user) {
            [$catalogue, $catalogueData] = billable_catalogue();
            $apptId = (int) query_param('appointment_id');
            $appt = $apptId ? find_appointment($apptId) : null;
            if ($appt && ($existing = bill_for_appointment($apptId))) {
                flash('info', 'This appointment already has a bill.');
                redirect('billing/' . $existing);
            }
            return render('billing/form', [
                'title' => 'New bill', 'errors' => $errors, 'state' => $state, 'appt' => $appt,
                'owners' => owner_options(), 'catalogue' => $catalogue, 'catalogueData' => $catalogueData, 'appointments' => unbilled_appointments(), 'petsByOwner' => pets_by_owner(),
                'presetOwner' => $appt ? (string) $appt['owner_id'] : query_param('owner_id'),
                'scripts' => ['item-rows', 'billing-form'],
            ]);
        }
    );
};
route('GET', '/billing/new', fn() => $billForm());
route('POST', '/billing/new', fn() => $billForm());

route('GET', '/billing/{id}', function ($id) {
    $user = require_staff();
    $bill = find_bill((int) $id);
    $emails = q_all("SELECT email_type, status, created_at, error_message FROM email_logs WHERE (email_type = 'billing_statement' AND reference_id = ?) OR (email_type = 'payment_receipt' AND reference_id IN (SELECT transaction_id FROM payment_transactions WHERE bill_id = ?)) ORDER BY email_log_id DESC", [(int) $id, (int) $id]);
    return render('billing/show', ['title' => 'Bill ' . invoice_code((int) $id), 'bill' => $bill, 'user' => $user, 'emails' => $emails, 'errors' => [], 'state' => []]);
});

route('POST', '/billing/{id}/payments', function ($id) {
    $user = require_staff();
    try {
        $before = last_email_id();
        $pid = record_payment((int) $id, $_POST, $user);
        flash('success', 'Payment recorded. Receipt ' . q_value('SELECT receipt_number FROM payment_transactions WHERE transaction_id = ?', [$pid]) . '.' . email_note($before));
        redirect('billing/' . (int) $id);
    } catch (UserError $e) {
        $GLOBALS['__old'] = $_POST;
        http_response_code(422);
        $bill = find_bill((int) $id);
        return render('billing/show', ['title' => 'Bill ' . invoice_code((int) $id), 'bill' => $bill, 'user' => $user, 'emails' => [],
            'errors' => $e->fieldErrors, 'state' => ['message' => $e->getMessage()]]);
    }
});

/** Catalogue for editing a bill: items already on it keep the price charged and stay listed even if retired;
 *  a medication's stock counts the units this bill already holds. */
function bill_edit_catalogue(array $bill): array
{
    [$catalogue, $data] = billable_catalogue();
    foreach ($bill['items'] as $it) {
        $ref = $it['item_type'] . ':' . ($it['service_id'] ?? $it['medication_id']);
        $group = $it['item_type'] === 'service' ? 'Services' : 'Medications and supplies';
        $info = $data[$ref] ?? ['price' => $it['unit_price']];
        $info['price'] = $it['unit_price'];
        if ($it['item_type'] === 'medication') {
            $info['stock'] = (int) ($info['stock'] ?? 0) + (int) $it['quantity'];
            $info += ['unit' => $it['unit_of_measure'], 'units' => unit_plural((string) $it['unit_of_measure'])];
        }
        $data[$ref] = $info;
        $catalogue[$group][$ref] = $it['name'] . ' · ' . peso($it['unit_price']) . ($it['item_type'] === 'medication' ? ' / ' . $it['unit_of_measure'] . ' · on this bill' : ' · on this bill');
    }
    return [$catalogue, $data];
}

$billEdit = function ($id) {
    $user = require_staff();
    $bill = find_bill((int) $id);
    if (bill_items_editable($bill)) {
        return with_form(
            function () use ($bill, $user) {
                $before = last_email_id();
                update_bill((int) $bill['bill_id'], $_POST, $user);
                flash('success', 'Bill ' . invoice_code((int) $bill['bill_id']) . ' saved and stock updated.' . email_note($before));
                redirect('billing/' . $bill['bill_id']);
            },
            function ($errors, $state) use ($bill) {
                [$catalogue, $catalogueData] = bill_edit_catalogue($bill);
                return render('billing/edit_items', ['title' => 'Edit bill ' . invoice_code((int) $bill['bill_id']), 'bill' => $bill, 'errors' => $errors, 'state' => $state,
                    'catalogue' => $catalogue, 'catalogueData' => $catalogueData, 'scripts' => ['item-rows', 'billing-form']]);
            }
        );
    }
    return with_form(
        function () use ($bill) {
            $v = validate($_POST, ['due_date' => ['due date', 'date'], 'notes' => ['notes', 'max:2000']]);
            if ($v['due_date'] !== null && $v['due_date'] < $bill['billing_date']) {
                throw new UserError('Please fix the highlighted fields.', ['due_date' => 'The due date cannot be before the invoice date.']);
            }
            update('bills', ['due_date' => $v['due_date'], 'notes' => $v['notes']], 'bill_id = ?', [$bill['bill_id']]);
            flash('success', 'Bill details saved.');
            redirect('billing/' . $bill['bill_id']);
        },
        fn($errors, $state) => render('billing/edit', ['title' => 'Edit bill ' . invoice_code((int) $bill['bill_id']), 'bill' => $bill, 'errors' => $errors, 'state' => $state])
    );
};
route('GET', '/billing/{id}/edit', fn($id) => $billEdit($id));
route('POST', '/billing/{id}/edit', fn($id) => $billEdit($id));

route('POST', '/billing/{id}/email', function ($id) {
    require_staff();
    find_bill((int) $id);
    $before = last_email_id();
    notify_bill((int) $id, 'statement');
    flash('success', 'Billing statement ready.' . email_note($before));
    redirect('billing/' . (int) $id);
});

route('GET', '/billing/receipts/{id}', function ($id) {
    $user = require_login();
    [$p, $bill] = receipt_for((int) $id, $user);
    return render('billing/receipt', ['title' => 'Receipt ' . $p['receipt_number'], 'payment' => $p, 'bill' => $bill, 'user' => $user]);
});

route('GET', '/billing/receipts/{id}/pdf', function ($id) {
    $user = require_login();
    [$p, $bill] = receipt_for((int) $id, $user);
    send_download(bill_receipt_pdf($p, $bill), 'application/pdf', 'receipt-' . $p['receipt_number'] . '.pdf');
});

// Staff open any bill's PDF; an owner only their own (the same 404 as the portal for anyone else's).
route('GET', '/billing/{id}/pdf', function ($id) {
    $user = require_login();
    $owner = q_value('SELECT owner_id FROM bills WHERE bill_id = ?', [(int) $id]);
    if ($owner === null || ($user['role'] === ROLE_OWNER && (int) $owner !== (int) $user['user_id'])) {
        abort(404, 'That bill was not found.');
    }
    $bill = find_bill((int) $id);
    send_download(bill_invoice_pdf($bill), 'application/pdf', 'invoice-' . invoice_code((int) $id) . '.pdf');
});
