// Module 1 end-to-end: the dashboard with real data, live refresh, and access rules.
import { expect, expectText } from '../expect.mjs';

const today = new Date(Date.now() + 8 * 3600 * 1000).toISOString().slice(0, 10); // Manila date

function seedData(t) {
  const s = t.seed;
  t.sql("INSERT INTO pets (owner_id, pet_type_id, pet_name, gender, verification_status) VALUES (?, (SELECT pet_type_id FROM pet_types WHERE type_name='Dog'), 'Bantay', 'male', 'verified')", [s.owner.user_id]);
  t.sql("INSERT INTO pets (owner_id, pet_type_id, pet_name, gender, verification_status) VALUES (?, (SELECT pet_type_id FROM pet_types WHERE type_name='Cat'), 'Mingming', 'female', 'unverified')", [s.owner.user_id]);
  const pet = t.sql("SELECT pet_id FROM pets WHERE pet_name='Bantay'")[0].pet_id;
  t.sql("INSERT INTO appointments (pet_id, owner_id, veterinarian_id, status_id, appointment_date, appointment_time, created_by) VALUES (?, ?, ?, (SELECT status_id FROM appointment_status WHERE status_name='confirmed'), ?, '09:30', ?)", [pet, s.owner.user_id, s.vet.user_id, today, s.staff.user_id]);
  t.sql("INSERT INTO appointments (pet_id, owner_id, status_id, appointment_date, appointment_time, created_by) VALUES (?, ?, (SELECT status_id FROM appointment_status WHERE status_name='pending'), ?, '14:00', ?)", [pet, s.owner.user_id, today, s.owner.user_id]);
  t.sql("INSERT INTO medication_categories (category_name) VALUES ('Vaccines')");
  t.sql("INSERT INTO medications (med_category_id, medication_name, unit_price, unit_of_measure) VALUES ((SELECT med_category_id FROM medication_categories WHERE category_name='Vaccines'), 'Anti-rabies vaccine', 350, 'vial')");
  t.sql("INSERT INTO inventory (medication_id, batch_number, stock_quantity, reorder_level, unit_cost, expiry_date) VALUES ((SELECT medication_id FROM medications WHERE medication_name='Anti-rabies vaccine'), 'AR-01', 3, 10, 200, DATE_ADD(CURDATE(), INTERVAL 20 DAY))");
  t.sql("INSERT INTO bills (owner_id, created_by, billing_date, subtotal, discount_amount, total_amount, payment_status) VALUES (?, ?, CURDATE(), 1200, 0, 1200, 'partially_paid')", [s.owner.user_id, s.staff.user_id]);
  t.sql("INSERT INTO payment_transactions (bill_id, processed_by, payment_date, amount_paid, receipt_number) VALUES ((SELECT MAX(bill_id) FROM bills), ?, CURDATE(), 500, 'OR-E2E-1')", [s.staff.user_id]);
}

export default {
  'a page that needs login sends you to log in, then back to it': async (t) => {
    const b = t.browser;
    await b.goto(t.base + '/dashboard');
    expect((await b.url()).endsWith('/login'), 'redirected to login');
    await b.fill('#f-email', t.seed.vet.email);
    await b.fill('#f-password', t.seed.password);
    await b.click('button[type="submit"]', { navigates: true });
    expect((await b.url()).endsWith('/dashboard'), 'returned to the page asked for');
    await t.logout();
  },

  'dashboard shows the clinic figures from the database': async (t) => {
    seedData(t);
    const b = t.browser;
    await t.login(t.seed.vet.email);
    const text = await b.bodyText();
    expectText(text, 'Welcome', 'greeting');
    expectText(text, 'Dr. Dela Cruz', 'greeting name');
    expect((await b.text('[data-metric="total_appointments"]')) === '2', 'total appointments = 2');
    expect((await b.text('[data-metric="pending_appointments"]')) === '1', 'pending = 1');
    expect((await b.text('[data-metric="total_revenue"]')) === '₱500.00', 'revenue = cash received');
    expect((await b.text('[data-metric="pending_payments"]')) === '₱700.00', 'still owed = 700');
    expect((await b.text('[data-metric="low_stock"]')) === '1', 'one low-stock item');
    expectText(text, 'Bantay', "today's schedule");
    expectText(text, 'Anti-rabies vaccine', 'low stock list');
    expectText(text, 'Expiring within 30 days', 'expiry warning');
    expectText(text, '1 pet added online', 'unverified pet note');
  },

  'every status is written as text, not only shown by colour': async (t) => {
    const b = t.browser;
    const badges = await b.eval(`[...document.querySelectorAll('.badge')].map(x => x.innerText.trim())`);
    expect(badges.length > 0 && badges.every((x) => x.length > 0), 'badges carry text: ' + badges.join(', '));
    const icons = await b.eval(`[...document.querySelectorAll('.nav a')].every(a => a.innerText.trim().length > 0)`);
    expect(icons, 'every menu icon has a text label');
  },

  'figures refresh without reloading the page': async (t) => {
    const b = t.browser;
    const pet = t.sql("SELECT pet_id FROM pets WHERE pet_name='Bantay'")[0].pet_id;
    t.sql("INSERT INTO appointments (pet_id, owner_id, status_id, appointment_date, appointment_time, created_by) VALUES (?, ?, (SELECT status_id FROM appointment_status WHERE status_name='pending'), ?, '15:00', ?)", [pet, t.seed.owner.user_id, today, t.seed.owner.user_id]);
    await b.eval(`document.dispatchEvent(new Event('visibilitychange'))`);
    await new Promise((r) => setTimeout(r, 800));
    expect((await b.text('[data-metric="pending_appointments"]')) === '2', 'pending went from 1 to 2 without a reload');
  },

  'screenshots: dashboard at phone and desktop width': async (t) => {
    await t.shoot('m1-dashboard', '/dashboard');
    await t.logout();
  },

  'a pet owner who opens the dashboard is told they have no access': async (t) => {
    const b = t.browser;
    await t.login(t.seed.owner.email);
    await b.goto(t.base + '/dashboard');
    expectText(await b.bodyText(), 'No access');
    await t.logout();
  },
};
