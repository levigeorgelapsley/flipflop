// Module 5 end-to-end: see stock levels at a glance, restock a delivery, adjust with a reason,
// get the low stock alert by email, and check every number against the database.
import { expect, expectText } from '../expect.mjs';

let mid;
const inDays = (n) => new Date(Date.now() + 8 * 3600 * 1000 + n * 864e5).toISOString().slice(0, 10);
const usable = (t) => Number(t.sql('SELECT COALESCE(SUM(stock_quantity),0) AS s FROM inventory WHERE medication_id = ? AND (expiry_date IS NULL OR expiry_date >= CURDATE())', [mid])[0].s);

export default {
  'a new item with opening stock appears in inventory with its numbers': async (t) => {
    t.clearMail();
    const b = t.browser;
    await t.login(t.seed.staff.email);
    await b.goto(`${t.base}/inventory`);
    await b.clickText('Add new item', { navigates: true });
    await b.fill('#f-medication_name', 'Meloxicam 1.5mg/ml');
    await b.fill('#f-category', 'Pain relief');
    await b.fill('#f-unit_of_measure', 'bottle');
    await b.fill('#f-unit_price', '480');
    await b.fill('#f-reorder_level', '4');
    await b.fill('#f-initial_stock', '9');
    await b.fill('#f-batch_number', 'MX-0425');
    await b.fill('#f-expiry_date', inDays(240));
    await b.fill('#f-unit_cost', '310');
    await b.fill('#f-storage_location', 'Fridge A');
    await b.click('form[data-validate] button[type="submit"]', { navigates: true });
    mid = t.sql("SELECT medication_id FROM medications WHERE medication_name = 'Meloxicam 1.5mg/ml'")[0].medication_id;
    await b.goto(`${t.base}/inventory?q=melox`);
    const row = await b.text('tbody tr');
    for (const s of ['Meloxicam 1.5mg/ml', '9 bottles', '₱310.00', '₱480.00', 'In stock']) expectText(row, s);
    await t.shoot('m5-inventory', '/inventory');
  },

  'restocking from the list goes straight to the form and adds a batch': async (t) => {
    const b = t.browser;
    await b.goto(`${t.base}/inventory?q=melox`);
    await b.clickText('Restock', { navigates: true });
    expect(await b.eval(`document.activeElement && document.activeElement.id === 'f-quantity' || location.hash === '#restock'`), 'lands on the restock form');
    expect((await b.value('#f-storage_location')) === 'Fridge A', 'storage defaults to where it is kept');
    await b.fill('#f-quantity', '6');
    await b.fill('#f-batch_number', 'MX-0611');
    await b.fill('#f-expiry_date', inDays(300));
    await b.fill('#f-reason', 'DR 5521 from VetPro');
    await b.clickText('Add to stock', { navigates: true });
    expectText(await b.bodyText(), 'Stock added. 15 now in stock.');
    expect(usable(t) === 15, 'database: 15');
    expectText(await b.text('#history-title + .table-wrap tbody tr'), 'Delivery received: DR 5521 from VetPro');
  },

  'an adjustment needs a reason, cannot go below zero, and is logged': async (t) => {
    const b = t.browser;
    await b.click('#adjust summary');
    await b.select('#f-inventory_id', String(t.sql("SELECT inventory_id FROM inventory WHERE batch_number='MX-0425'")[0].inventory_id));
    await b.fill('#f-adjust_quantity', '10');
    await b.select('#f-reason_code', 'damaged');
    await b.clickText('Save adjustment', { navigates: true });
    expectText(await b.text('#f-adjust_quantity-error'), 'has only 9 left');
    expect(await b.eval(`document.querySelector('#adjust').open`), 'the adjustment form stays open with the error');
    expect(usable(t) === 15, 'nothing changed');
    await b.fill('#f-adjust_quantity', '1');
    await b.select('#f-reason_code', 'other');
    await b.clickText('Save adjustment', { navigates: true });
    expectText(await b.text('#f-reason_details-error'), 'Enter what happened');
    await b.fill('#f-reason_details', 'Cap cracked in transport');
    await b.clickText('Save adjustment', { navigates: true });
    expectText(await b.bodyText(), 'Stock adjusted. 14 now in stock.');
    expectText(await b.text('#history-title + .table-wrap tbody tr'), 'Other: Cap cracked in transport');
    await t.shoot('m5-item', `/inventory/${mid}`);
  },

  'dropping to the reorder level warns on screen and emails the veterinarian': async (t) => {
    const b = t.browser;
    await b.click('#adjust summary');
    await b.select('#f-inventory_id', String(t.sql("SELECT inventory_id FROM inventory WHERE batch_number='MX-0611'")[0].inventory_id));
    await b.fill('#f-adjust_quantity', '6');
    await b.select('#f-reason_code', 'expired');
    await b.clickText('Save adjustment', { navigates: true });
    await b.click('#adjust summary');
    await b.select('#f-inventory_id', String(t.sql("SELECT inventory_id FROM inventory WHERE batch_number='MX-0425'")[0].inventory_id));
    await b.fill('#f-adjust_quantity', '4');
    await b.select('#f-reason_code', 'used');
    await b.clickText('Save adjustment', { navigates: true });
    const text = await b.bodyText();
    expectText(text, 'Stock adjusted. 4 now in stock. This item is now low stock.');
    expectText(text, 'email was sent to the veterinarian');
    const mail = t.mail().filter((m) => m.subject.includes('Meloxicam'));
    expect(mail.length >= 1 && mail[0].subject === 'Low stock: Meloxicam 1.5mg/ml is low: 4 bottles left', 'alert email: ' + mail.map((m) => m.subject).join(' | '));
    await b.goto(`${t.base}/inventory?stock=low`);
    expectText(await b.bodyText(), 'Meloxicam 1.5mg/ml');
    await b.goto(`${t.base}/dashboard`);
    expectText(await b.bodyText(), 'Meloxicam 1.5mg/ml');
  },

  'the summary cards match the database': async (t) => {
    const b = t.browser;
    await b.goto(`${t.base}/inventory`);
    const levels = t.sql(`SELECT m.medication_id, COALESCE(SUM(CASE WHEN i.expiry_date IS NULL OR i.expiry_date >= CURDATE() THEN i.stock_quantity END),0) AS u, COALESCE(MAX(i.reorder_level),0) AS r
                          FROM medications m LEFT JOIN inventory i ON i.medication_id = m.medication_id WHERE m.status='active' GROUP BY m.medication_id`);
    const n = (f) => String(levels.filter(f).length);
    const cards = await b.eval(`[...document.querySelectorAll('.metric-value')].map(e => e.textContent.trim())`);
    expect(cards[0] === String(levels.length) && cards[1] === n((l) => +l.u > +l.r) && cards[2] === n((l) => +l.u > 0 && +l.u <= +l.r) && cards[3] === n((l) => +l.u === 0),
      'cards ' + cards.join(',') + ' vs database');
    const bad = t.sql('SELECT COUNT(*) AS c FROM inventory i WHERE i.stock_quantity <> (SELECT COALESCE(SUM(quantity_change),0) FROM inventory_transactions t WHERE t.inventory_id = i.inventory_id) AND i.medication_id = ?', [mid])[0].c;
    expect(Number(bad) === 0, 'every batch equals its logged movements');
  },

  'inventory pages fit a phone and keep one primary button': async (t) => {
    const b = t.browser;
    for (const path of ['/inventory', `/inventory/${mid}`]) {
      for (const w of [390, 1440]) {
        await b.viewport(w, 844);
        await b.goto(t.base + path);
        expect((await b.overflowX()) <= 1, `${path} fits at ${w}px`);
        const n = await b.eval(`[...document.querySelectorAll('.btn-primary')].filter(e => e.offsetParent !== null).length`);
        expect(n === 1, `${path} has ${n} primary buttons at ${w}px`);
      }
    }
    await b.viewport(1440, 900);
    await t.logout();
  },

  'owners cannot open inventory': async (t) => {
    const b = t.browser;
    await t.login(t.seed.owner.email);
    await b.goto(t.base + '/inventory');
    expectText(await b.bodyText(), 'No access');
    await t.logout();
  },
};
