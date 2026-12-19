// Module 4 end-to-end: bill a completed visit, see totals before saving, stock taken out earliest-expiry first,
// cash payments with receipts, a refused bill that leaves no trace, and the receivables view.
import { expect, expectText } from '../expect.mjs';

let ids = {};
const today = new Date(Date.now() + 8 * 3600 * 1000).toISOString().slice(0, 10);
const inDays = (n) => new Date(Date.now() + 8 * 3600 * 1000 + n * 864e5).toISOString().slice(0, 10);

function setup(t) {
  const s = t.seed;
  const one = (q, p = []) => t.sql(q, p)[0];
  t.sql("INSERT INTO users (username, first_name, last_name, email, contact_number, role, status) VALUES ('nena.cruz', 'Nena', 'Cruz', 'nena.cruz@example.test', '0919 333 2211', 'owner', 'active')");
  ids.nena = one("SELECT user_id FROM users WHERE username='nena.cruz'").user_id;
  t.sql("INSERT INTO pets (owner_id, pet_type_id, pet_name, gender, verification_status) VALUES (?, (SELECT pet_type_id FROM pet_types WHERE type_name='Dog'), 'Choco', 'male', 'verified')", [ids.nena]);
  ids.choco = one("SELECT pet_id FROM pets WHERE pet_name='Choco'").pet_id;
  t.sql("INSERT INTO medication_categories (category_name) VALUES ('Antibiotics') ON DUPLICATE KEY UPDATE category_name = category_name");
  t.sql("INSERT INTO medications (med_category_id, medication_name, unit_price, unit_of_measure) VALUES ((SELECT med_category_id FROM medication_categories WHERE category_name='Antibiotics'), 'Cefalexin 500mg', 20, 'capsule')");
  ids.cef = one("SELECT medication_id FROM medications WHERE medication_name='Cefalexin 500mg'").medication_id;
  t.sql("INSERT INTO inventory (medication_id, batch_number, stock_quantity, reorder_level, unit_cost, expiry_date) VALUES (?, 'CEF-LATE', 20, 5, 9, ?)", [ids.cef, inDays(300)]);
  t.sql("INSERT INTO inventory (medication_id, batch_number, stock_quantity, reorder_level, unit_cost, expiry_date) VALUES (?, 'CEF-SOON', 10, 5, 9, ?)", [ids.cef, inDays(20)]);
  t.sql("INSERT INTO inventory (medication_id, batch_number, stock_quantity, reorder_level, unit_cost, expiry_date) VALUES (?, 'CEF-OLD', 7, 5, 9, ?)", [ids.cef, inDays(-5)]);
  t.sql("INSERT INTO medications (med_category_id, medication_name, unit_price, unit_of_measure) VALUES ((SELECT med_category_id FROM medication_categories WHERE category_name='Antibiotics'), 'Dewormer tablet', 35, 'tablet')");
  ids.dew = one("SELECT medication_id FROM medications WHERE medication_name='Dewormer tablet'").medication_id;
  t.sql("INSERT INTO inventory (medication_id, batch_number, stock_quantity, reorder_level, unit_cost, expiry_date) VALUES (?, 'DW-1', 12, 3, 15, ?)", [ids.dew, inDays(400)]);
  t.sql("INSERT INTO service_categories (category_name) VALUES ('Treatment') ON DUPLICATE KEY UPDATE category_name = category_name");
  t.sql("INSERT INTO services (category_id, service_name, price, duration, status) VALUES ((SELECT category_id FROM service_categories WHERE category_name='Treatment'), 'Deworming', 300, 15, 'active')");
  ids.deworming = one("SELECT service_id FROM services WHERE service_name='Deworming'").service_id;
  t.sql('INSERT INTO service_items (service_id, medication_id, quantity) VALUES (?, ?, 1)', [ids.deworming, ids.dew]);
  t.sql("INSERT INTO appointments (pet_id, owner_id, veterinarian_id, status_id, appointment_date, appointment_time, created_by) VALUES (?, ?, ?, (SELECT status_id FROM appointment_status WHERE status_name='completed'), ?, '08:30', ?)", [ids.choco, ids.nena, s.vet.user_id, today, s.staff.user_id]);
  ids.appt = one('SELECT MAX(appointment_id) AS id FROM appointments').id;
  t.sql('INSERT INTO appointment_services (appointment_id, service_id) VALUES (?, ?)', [ids.appt, ids.deworming]);
}

const stockOf = (t, batch) => Number(t.sql('SELECT stock_quantity FROM inventory WHERE batch_number = ?', [batch])[0].stock_quantity);

export default {
  'billing a completed visit starts with its services and shows totals before saving': async (t) => {
    setup(t);
    t.clearMail();
    const b = t.browser;
    await t.login(t.seed.staff.email);
    await b.goto(`${t.base}/appointments/${ids.appt}`);
    await b.clickText('Create bill', { navigates: true });
    expect(String(await b.value('#f-owner_id')) === String(ids.nena), 'owner filled in');
    expect(String(await b.value('#f-appointment_id')) === String(ids.appt), 'visit filled in');
    expect((await b.value('#item-ref-0')) === `service:${ids.deworming}`, 'the visit\'s service is on the bill');
    expect((await b.text('[data-subtotal]')) === '₱300.00', 'subtotal ₱300.00');
    await b.clickText('Add item');
    await b.select('[data-item-row]:last-child [data-ref]', `medication:${ids.cef}`);
    await b.fill('[data-item-row]:last-child [data-qty]', '40');
    expectText(await b.text('[data-item-row]:last-child [data-note]'), 'Only 30 capsules in stock', 'expired batch not counted; warned while typing');
    await b.fill('[data-item-row]:last-child [data-qty]', '14');
    expectText(await b.text('[data-item-row]:last-child [data-note]'), '30 capsules in stock');
    expect((await b.text('[data-item-row]:last-child [data-line]')) === '₱280.00', 'line amount');
    await b.fill('#f-discount_amount', '700');
    expectText(await b.text('#f-discount_amount-error'), 'cannot be more than the subtotal of ₱580.00', 'discount checked while typing');
    await b.fill('#f-discount_amount', '30');
    expect((await b.text('#f-discount_amount-error')) === '', 'error clears');
    await b.fill('#f-cash_received', '300');
    expect((await b.text('[data-total]')) === '₱550.00', 'total ₱550.00, got ' + (await b.text('[data-total]')));
    expect((await b.text('[data-balance]')) === '₱250.00', 'balance after cash ₱250.00');
    await t.shoot('m4-bill-form');
  },

  'creating the bill takes stock from the batch that expires first and emails statement and receipt': async (t) => {
    const b = t.browser;
    await b.click('form[data-bill] button[type="submit"]', { navigates: true });
    const text = await b.bodyText();
    expectText(text, 'created and stock updated');
    expectText(text, 'Partially paid');
    expectText(text, '₱250.00');
    expect(stockOf(t, 'CEF-SOON') === 0 && stockOf(t, 'CEF-LATE') === 16 && stockOf(t, 'CEF-OLD') === 7, 'SOON used first (10), then LATE (4); expired OLD untouched');
    expect(stockOf(t, 'DW-1') === 11, 'one dewormer tablet used by the Deworming service');
    const mail = t.mail().filter((m) => m.to === 'nena.cruz@example.test').map((m) => m.subject);
    expect(mail.length === 2 && mail[0].startsWith('Billing statement INV-') && mail[1].startsWith('Receipt OR-'), 'statement and receipt: ' + mail.join(' | '));
    ids.bill = t.sql('SELECT MAX(bill_id) AS id FROM bills')[0].id;
  },

  'recording the rest of the payment marks the bill paid and makes a receipt': async (t) => {
    const b = t.browser;
    expect((await b.value('#f-amount_paid')) === '250.00', 'amount defaults to the balance');
    await b.clickText('Save payment and make receipt', { navigates: true });
    const text = await b.bodyText();
    expectText(text, 'Payment recorded. Receipt OR-');
    expectText(text, 'Paid');
    expect(!(await b.exists('#pay')), 'no payment form once paid');
    await t.shoot('m4-invoice', `/billing/${ids.bill}`);
    const pid = t.sql('SELECT MAX(transaction_id) AS id FROM payment_transactions')[0].id;
    await b.goto(`${t.base}/billing/receipts/${pid}`);
    expectText(await b.bodyText(), '₱250.00 in cash');
    await t.shoot('m4-receipt', `/billing/receipts/${pid}`);
  },

  'a bill that needs more stock than there is is refused and nothing changes': async (t) => {
    const b = t.browser;
    const before = t.sql('SELECT (SELECT COUNT(*) FROM bills) AS bills, (SELECT SUM(stock_quantity) FROM inventory) AS stock, (SELECT COUNT(*) FROM inventory_transactions) AS tx')[0];
    await b.goto(`${t.base}/billing/new?owner_id=${ids.nena}`);
    await b.select('#item-ref-0', `medication:${ids.cef}`);
    await b.fill('#item-qty-0', '100');
    await b.click('form[data-bill] button[type="submit"]', { navigates: true });
    expectText(await b.text('#items-error'), 'Not enough stock of Cefalexin 500mg: this needs 100 capsules, and only 16');
    expect((await b.value('#item-qty-0')) === '100', 'what was typed is kept');
    const after = t.sql('SELECT (SELECT COUNT(*) FROM bills) AS bills, (SELECT SUM(stock_quantity) FROM inventory) AS stock, (SELECT COUNT(*) FROM inventory_transactions) AS tx')[0];
    expect(JSON.stringify(before) === JSON.stringify(after), 'no bill, no stock change, no stock movement');
  },

  'the billing page shows collections, what is owed, and overdue bills': async (t) => {
    const b = t.browser;
    // An older unpaid bill that is past due.
    t.sql("INSERT INTO bills (owner_id, created_by, billing_date, due_date, subtotal, discount_amount, total_amount, payment_status) VALUES (?, ?, ?, ?, 800, 0, 800, 'unpaid')", [ids.nena, t.seed.staff.user_id, inDays(-40), inDays(-33)]);
    // Staff see the overdue bills but not the clinic's totals.
    await b.goto(`${t.base}/billing?status=overdue`);
    expectText(await b.bodyText(), 'Overdue since');
    expect(await b.eval('document.querySelector(".aging, .owed, .period-totals") === null'), 'no clinic totals for staff');
    await t.login(t.seed.vet.email);
    await b.goto(`${t.base}/billing?status=overdue`);
    let text = await b.bodyText();
    expectText(text, 'Overdue since');
    expectText(text, '₱800.00');
    expect(!text.includes(`INV-${String(ids.bill).padStart(5, '0')}`), 'the paid bill is not in the overdue list');
    expect(await b.eval('document.querySelector(".aging").open'), 'aging opens by itself on the overdue list');
    expectText(await b.text('.aging'), '31–60 days');
    await t.shoot('m4-billing', '/billing');
    await t.login(t.seed.staff.email);
  },

  'billing pages fit a phone, keep one primary button, and keep totals in view': async (t) => {
    const b = t.browser;
    for (const path of ['/billing', '/billing/new', `/billing/${ids.bill}`, `/billing/${ids.bill}/edit`]) {
      for (const w of [390, 1440]) {
        await b.viewport(w, 844);
        await b.goto(t.base + path);
        expect((await b.overflowX()) <= 1, `${path} fits at ${w}px`);
        const n = await b.eval(`[...document.querySelectorAll('.btn-primary')].filter(e => e.offsetParent !== null).length`);
        expect(n === 1, `${path} has ${n} primary buttons at ${w}px`);
      }
    }
    await b.viewport(390, 844);
    await b.goto(t.base + '/billing/new');
    await b.eval('window.scrollTo(0, 300)');
    const inView = await b.eval(`(() => { const r = document.querySelector('.bill-totals').getBoundingClientRect(); return r.bottom <= innerHeight + 1 && r.top < innerHeight; })()`);
    expect(inView, 'totals bar stays at the bottom of the phone screen');
    await b.viewport(1440, 900);
    await t.logout();
  },

  'owners cannot open billing': async (t) => {
    const b = t.browser;
    await t.login(t.seed.owner.email);
    await b.goto(t.base + '/billing');
    expectText(await b.bodyText(), 'No access');
    await t.logout();
  },
};
