// Client request (2026-12-15), end-to-end: a walk-in bill can name one of the owner's pets.
// The pet list follows the owner; choosing a visit fixes the pet to the visit's; the pet shows on the bill and receipt.
// Runs after m4_billing.mjs and uses its owner Nena and her dog Choco.
import { expect, expectText } from '../expect.mjs';

const one = (t, q, p = []) => t.sql(q, p)[0];
const options = (b) => b.eval(`[...document.querySelectorAll('#f-pet_id option')].map(o => o.textContent.trim())`);
let ids = {};

export default {
  'the pet list follows the owner, and choosing a visit fixes the pet to the visit\'s': async (t) => {
    const b = t.browser;
    ids.nena = one(t, "SELECT user_id FROM users WHERE username = 'nena.cruz'").user_id;
    t.sql("INSERT INTO pets (owner_id, pet_type_id, pet_name, gender, verification_status) VALUES (?, (SELECT pet_type_id FROM pet_types WHERE type_name = 'Cat'), 'Pepper', 'female', 'verified')", [ids.nena]);
    ids.pepper = one(t, "SELECT pet_id FROM pets WHERE pet_name = 'Pepper' AND owner_id = ?", [ids.nena]).pet_id;
    ids.deworming = one(t, "SELECT service_id FROM services WHERE service_name = 'Deworming'").service_id;
    t.sql("INSERT INTO appointments (pet_id, owner_id, status_id, appointment_date, appointment_time, created_by) VALUES (?, ?, (SELECT status_id FROM appointment_status WHERE status_name = 'completed'), CURDATE(), '15:00', ?)", [ids.pepper, ids.nena, t.seed.staff.user_id]);
    ids.visit = one(t, 'SELECT MAX(appointment_id) AS id FROM appointments').id;

    await t.login(t.seed.staff.email);
    await b.goto(`${t.base}/billing/new`);
    await b.select('#f-owner_id', String(ids.nena));
    let opts = await options(b);
    expect(opts.includes('Choco (Dog)') && opts.includes('Pepper (Cat)') && opts[0] === 'No pet named', 'Nena\'s pets: ' + opts.join(', '));
    await b.select('#f-owner_id', String(t.seed.owner.user_id));
    opts = await options(b);
    expect(!opts.includes('Choco (Dog)') && !opts.includes('Pepper (Cat)'), 'another owner\'s list has none of Nena\'s pets: ' + opts.join(', '));
    await b.select('#f-owner_id', String(ids.nena));
    await b.select('#f-appointment_id', String(ids.visit));
    expect(await b.eval(`document.getElementById('f-pet_id').disabled && document.getElementById('f-pet_id').value === '${ids.pepper}'`), 'visit chosen: pet fixed to Pepper');
    await b.select('#f-appointment_id', '');
    expect(await b.eval(`!document.getElementById('f-pet_id').disabled`), 'walk-in again: pet can be chosen');
  },

  'a walk-in bill for Pepper shows her on the bill and the receipt': async (t) => {
    const b = t.browser;
    await b.select('#f-pet_id', String(ids.pepper));
    await b.select('[data-item-row]:last-child [data-ref]', `service:${ids.deworming}`);
    await b.fill('#f-cash_received', '300');
    await t.shoot('m4-bill-walkin-pet');
    await b.click('form[data-bill] button[type="submit"]', { navigates: true });
    const text = await b.bodyText();
    expectText(text, 'created and stock updated');
    expectText(text, 'Pepper');
    expectText(text, 'walk-in');
    const bill = one(t, 'SELECT bill_id, pet_id, appointment_id FROM bills ORDER BY bill_id DESC LIMIT 1');
    expect(Number(bill.pet_id) === Number(ids.pepper) && bill.appointment_id === null, 'saved as a walk-in for Pepper');
    await b.click('a[href*="/billing/receipts/"]', { navigates: true });
    expectText(await b.bodyText(), 'Pepper');
    expect(t.mail().some((m) => m.subject.includes('for Pepper')), 'statement email names Pepper');
    await t.logout();
  },
};
