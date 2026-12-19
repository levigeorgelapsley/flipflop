// Module 2 end-to-end: owners, pets, services, medications and medical records, clicked through as staff and as the vet.
import { writeFileSync, mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { deflateSync } from 'node:zlib';
import { expect, expectText } from '../expect.mjs';

// A real 240x180 PNG (soft teal-to-cream stripes) so the server's image check accepts it and the page shows a picture.
function makePng(w = 240, h = 180) {
  const crcTable = Array.from({ length: 256 }, (_, n) => { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; return c >>> 0; });
  const crc = (buf) => { let c = 0xffffffff; for (const b of buf) c = crcTable[(c ^ b) & 0xff] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0; };
  const chunk = (type, data) => { const len = Buffer.alloc(4); len.writeUInt32BE(data.length); const td = Buffer.concat([Buffer.from(type), data]); const c = Buffer.alloc(4); c.writeUInt32BE(crc(td)); return Buffer.concat([len, td, c]); };
  const ihdr = Buffer.alloc(13); ihdr.writeUInt32BE(w, 0); ihdr.writeUInt32BE(h, 4); ihdr[8] = 8; ihdr[9] = 2;
  const raw = Buffer.alloc((w * 3 + 1) * h);
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const t = y / h, o = y * (w * 3 + 1) + 1 + x * 3;
    raw[o] = Math.round(2 + t * 253); raw[o + 1] = Math.round(171 + t * 78); raw[o + 2] = Math.round(156 + t * 84);
  }
  return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), chunk('IHDR', ihdr), chunk('IDAT', deflateSync(raw)), chunk('IEND', Buffer.alloc(0))]);
}
const PNG = makePng();

async function submit(t) {
  await t.browser.click('form[data-validate] button[type="submit"]', { navigates: true });
}

export default {
  'staff add an owner; a wrong phone number is flagged beside the field as they type': async (t) => {
    const b = t.browser;
    await t.login(t.seed.staff.email);
    await b.goto(t.base + '/owners/new');
    await b.fill('#f-contact_number', 'call me');
    await b.blur('#f-contact_number');
    expect((await b.text('#f-contact_number-error')).length > 0, 'error shown under the phone field');
    await b.fill('#f-first_name', 'Rosalinda');
    await b.fill('#f-last_name', 'Villanueva');
    await b.fill('#f-email', 'rosalinda@example.test');
    await b.fill('#f-contact_number', '0917 222 3344');
    await b.blur('#f-contact_number');
    expect((await b.text('#f-contact_number-error')) === '', 'error clears once fixed');
    expect((await b.value('#f-city')) === 'General Santos City', 'city defaults to the clinic city');
    await t.shoot('m2-owner-form');
    await submit(t);
    expectText(await b.bodyText(), 'Owner added', 'saved message');
    const row = t.sql("SELECT role, password FROM users WHERE email='rosalinda@example.test'")[0];
    expect(row && row.role === 'owner' && row.password === null, 'saved as an owner without a password');
  },

  'adding a pet from the owner page preselects the owner and stores a photo': async (t) => {
    const b = t.browser;
    await b.clickText('Add pet', { navigates: true });
    const ownerId = t.sql("SELECT user_id FROM users WHERE email='rosalinda@example.test'")[0].user_id;
    expect(String(await b.value('#f-owner_id')) === String(ownerId), 'owner preselected');
    await b.fill('#f-pet_name', 'Kulot');
    await b.select('#f-pet_type_id', String(t.sql("SELECT pet_type_id FROM pet_types WHERE type_name='Dog'")[0].pet_type_id));
    await b.fill('#f-breed', 'shih tzu');
    await b.select('#f-gender', 'male');
    await b.fill('#f-birth_date', '2022-03-15');
    await b.fill('#f-weight', '6.4');
    mkdirSync(t.failShots, { recursive: true });
    const png = join(t.failShots, 'pet.png');
    writeFileSync(png, PNG);
    await b.uploadFile('#f-photo', png);
    await submit(t);
    const text = await b.bodyText();
    expectText(text, 'Pet added');
    expectText(text, 'Shih Tzu', 'breed saved with tidy capitals');
    expect(await b.eval(`(() => { const i = document.querySelector('img.pet-photo'); return !!i && i.complete && i.naturalWidth === 240; })()`), 'photo is shown');
    const pet = t.sql("SELECT verification_status FROM pets WHERE pet_name='Kulot'")[0];
    expect(pet.verification_status === 'verified', 'staff-added pets are verified');
  },

  'adding the same dog again is refused with a plain message': async (t) => {
    const b = t.browser;
    const ownerId = t.sql("SELECT user_id FROM users WHERE email='rosalinda@example.test'")[0].user_id;
    await b.goto(t.base + '/pets/new?owner_id=' + ownerId);
    await b.fill('#f-pet_name', 'kulot');
    await b.select('#f-pet_type_id', String(t.sql("SELECT pet_type_id FROM pet_types WHERE type_name='Dog'")[0].pet_type_id));
    await b.select('#f-gender', 'male');
    await submit(t);
    expectText(await b.text('#f-pet_name-error'), 'already has a dog named', 'duplicate message under the name');
    expect(Number(t.sql("SELECT COUNT(*) AS n FROM pets WHERE pet_name='Kulot'")[0].n) === 1, 'still one Kulot');
  },

  'search forgives misspellings and partial names': async (t) => {
    const b = t.browser;
    await b.goto(t.base + '/owners?q=' + encodeURIComponent('vilanueva'));
    expectText(await b.bodyText(), 'Villanueva, Rosalinda', 'misspelled surname');
    await b.goto(t.base + '/owners?q=kulot');
    expectText(await b.bodyText(), 'Villanueva, Rosalinda', 'found by pet name');
    await b.goto(t.base + '/pets?q=' + encodeURIComponent('kulut'));
    expectText(await b.bodyText(), 'Kulot', 'misspelled pet name');
    await t.shoot('m2-owners', '/owners');
    const id = t.sql("SELECT user_id FROM users WHERE email='rosalinda@example.test'")[0].user_id;
    await t.shoot('m2-owner', '/owners/' + id);
  },

  'staff add a medication with opening stock, logged in the stock history': async (t) => {
    const b = t.browser;
    await b.goto(t.base + '/medications/new');
    await b.fill('#f-medication_name', 'Amoxicillin 250mg');
    await b.fill('#f-category', 'Antibiotics');
    await b.fill('#f-unit_of_measure', 'tablet');
    await b.fill('#f-unit_price', '15');
    await b.fill('#f-reorder_level', '20');
    await b.fill('#f-initial_stock', '100');
    await b.fill('#f-unit_cost', '8');
    await b.fill('#f-batch_number', 'AMX-2412');
    const next = new Date(Date.now() + 365 * 864e5).toISOString().slice(0, 10);
    await b.fill('#f-expiry_date', next);
    await b.fill('#f-storage_location', 'Cabinet B');
    await t.shoot('m2-medication-form');
    await submit(t);
    expectText(await b.bodyText(), 'Item added', 'saved');
    const row = t.sql(`SELECT i.stock_quantity, t.transaction_type, t.quantity_change FROM inventory i JOIN medications m ON m.medication_id = i.medication_id
                       JOIN inventory_transactions t ON t.inventory_id = i.inventory_id WHERE m.medication_name = 'Amoxicillin 250mg'`)[0];
    expect(row && Number(row.stock_quantity) === 100 && row.transaction_type === 'addition' && Number(row.quantity_change) === 100, 'batch and transaction saved');
    // A second item with low stock for the filter.
    await b.goto(t.base + '/medications/new');
    await b.fill('#f-medication_name', 'Syringe 3ml');
    await b.fill('#f-category', 'Supplies');
    await b.fill('#f-unit_of_measure', 'piece');
    await b.fill('#f-unit_price', '10');
    await b.fill('#f-reorder_level', '10');
    await b.fill('#f-initial_stock', '4');
    await submit(t);
    await b.goto(t.base + '/medications?stock=low');
    const text = await b.bodyText();
    expectText(text, 'Syringe 3ml', 'low item listed');
    expect(!text.includes('Amoxicillin 250mg'), 'well-stocked item not listed');
    expectText(text, 'Low stock', 'status written in words');
    await t.shoot('m2-medications', '/medications');
  },

  'staff add a service with two supplies using added rows': async (t) => {
    const b = t.browser;
    await b.goto(t.base + '/services/new');
    await b.fill('#f-service_name', 'Wound cleaning');
    await b.fill('#f-category', 'Treatment');
    await b.fill('#f-price', '450');
    await b.fill('#f-duration', '30');
    const amx = t.sql("SELECT medication_id FROM medications WHERE medication_name='Amoxicillin 250mg'")[0].medication_id;
    const syr = t.sql("SELECT medication_id FROM medications WHERE medication_name='Syringe 3ml'")[0].medication_id;
    await b.select('#item-med-0', String(amx));
    await b.fill('#item-qty-0', '2');
    await b.clickText('Add another supply');
    const rows = await b.eval(`document.querySelectorAll('[data-item-row]').length`);
    expect(rows === 2, 'second row added');
    const ids = await b.eval(`[...document.querySelectorAll('[data-item-row] select')].map(s => s.id)`);
    expect(new Set(ids).size === 2, 'new row has its own field ids');
    await b.select('#' + ids[1], String(syr));
    await b.fill('[data-item-row]:last-child input', '1');
    await t.shoot('m2-service-form');
    await submit(t);
    expectText(await b.bodyText(), 'Service added');
    const items = t.sql(`SELECT m.medication_name, si.quantity FROM service_items si JOIN services s ON s.service_id = si.service_id
                         JOIN medications m ON m.medication_id = si.medication_id WHERE s.service_name = 'Wound cleaning' ORDER BY m.medication_name`);
    expect(items.length === 2 && Number(items[0].quantity) === 2 && Number(items[1].quantity) === 1, 'supplies saved: ' + JSON.stringify(items));
    await b.goto(t.base + '/services');
    expectText(await b.bodyText(), '2 × Amoxicillin 250mg', 'supplies listed');
    await t.shoot('m2-services', '/services');
  },

  'staff verify a pet the owner added online': async (t) => {
    const b = t.browser;
    t.sql("INSERT INTO pets (owner_id, pet_type_id, pet_name, gender, verification_status) VALUES (?, (SELECT pet_type_id FROM pet_types WHERE type_name='Cat'), 'Ming', 'female', 'unverified')", [t.seed.owner.user_id]);
    const id = t.sql("SELECT pet_id FROM pets WHERE pet_name='Ming'")[0].pet_id;
    await b.goto(t.base + '/pets?verification=unverified');
    expectText(await b.bodyText(), 'Ming', 'listed as unverified');
    await b.goto(t.base + '/pets/' + id);
    expectText(await b.bodyText(), 'Added online by the owner', 'notice shown');
    await b.clickText('Mark details as verified', { navigates: true });
    expectText(await b.bodyText(), 'Pet details verified');
    const row = t.sql('SELECT verification_status, verified_by FROM pets WHERE pet_id = ?', [id])[0];
    expect(row.verification_status === 'verified' && Number(row.verified_by) === Number(t.seed.staff.user_id), 'verified by the staff member');
  },

  'clinic staff can read medical records but have no button to write one': async (t) => {
    const b = t.browser;
    const id = t.sql("SELECT pet_id FROM pets WHERE pet_name='Kulot'")[0].pet_id;
    await b.goto(t.base + '/pets/' + id);
    expect(!(await b.bodyText()).includes('Add medical record'), 'no add button for staff');
    await b.goto(t.base + '/medical-records/new');
    expectText(await b.bodyText(), 'No access', 'form refused');
    await t.logout();
  },

  'the vet adds a medical record with prescriptions from the pet page': async (t) => {
    const b = t.browser;
    await t.login(t.seed.vet.email);
    const id = t.sql("SELECT pet_id FROM pets WHERE pet_name='Kulot'")[0].pet_id;
    await b.goto(t.base + '/pets/' + id);
    await b.clickText('Add medical record', { navigates: true });
    expect(String(await b.value('#f-pet_id')) === String(id), 'pet preselected');
    expect(String(await b.value('#f-veterinarian_id')) === String(t.seed.vet.user_id), 'signed-in vet preselected');
    expect((await b.value('#f-visit_date')).length === 10, 'visit date defaults to today');
    await b.select('#f-record_type', 'treatment');
    await b.fill('#f-symptoms', 'Cut on the left front paw after a fall.');
    await b.fill('#f-diagnosis', 'Superficial laceration, no infection.');
    await b.fill('#f-treatment', 'Wound cleaned and dressed.');
    await b.fill('#rx-0', 'Amoxicillin 250 mg, 1 tablet twice a day for 5 days');
    await b.clickText('Add another prescription');
    await b.fill('[data-item-row]:last-child input', 'Clean the wound daily with saline');
    await b.select('#f-status', 'follow-up');
    await t.shoot('m2-record-form');
    await submit(t);
    const text = await b.bodyText();
    expectText(text, 'Medical record added');
    expectText(text, 'Superficial laceration', 'diagnosis shown');
    expectText(text, 'Clean the wound daily with saline', 'second prescription shown');
    expectText(text, 'Follow-up', 'status in words');
    const rec = t.sql("SELECT record_id FROM medical_records ORDER BY record_id DESC LIMIT 1")[0].record_id;
    expect(Number(t.sql('SELECT COUNT(*) AS n FROM prescriptions WHERE record_id = ?', [rec])[0].n) === 2, 'two prescriptions saved');
    await t.shoot('m2-record', '/medical-records/' + rec);
    await b.goto(t.base + '/pets/' + id);
    expectText(await b.text('.visits'), 'Amoxicillin 250 mg', 'prescription in the visits table on the pet page (Prescribed action column)');
    await t.shoot('m2-pet', '/pets/' + id);
    await t.shoot('m2-records', '/medical-records');
  },

  'every records page fits a phone screen and has one primary button': async (t) => {
    const b = t.browser;
    const pet = t.sql("SELECT pet_id FROM pets WHERE pet_name='Kulot'")[0].pet_id;
    for (const path of ['/owners', '/owners/new', '/pets', '/pets/new', '/pets/' + pet, '/pets/' + pet + '/edit', '/services', '/services/new', '/medications', '/medications/new', '/medical-records', '/medical-records/new']) {
      for (const w of [390, 1440]) {
        await b.viewport(w, 844);
        await b.goto(t.base + path);
        expect((await b.overflowX()) <= 1, `${path} fits at ${w}px`);
        const primaries = await b.eval(`[...document.querySelectorAll('.btn-primary')].filter(e => e.offsetParent !== null).length`);
        expect(primaries === 1, `${path} has ${primaries} primary buttons at ${w}px`);
        const title = await b.title();
        expect(title && !title.startsWith(' ') && title.includes('Paws'), `${path} has a title: ${title}`);
      }
    }
    await t.logout();
  },
};
