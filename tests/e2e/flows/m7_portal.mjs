// Module 7 end-to-end: a pet owner signs up on a phone, confirms by the emailed link, adds a pet,
// requests an appointment with live free times, sees their pet's records and bills, cancels a
// request, and changes their details; and owners are kept to their own data.
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';
import { expect, expectText } from '../expect.mjs';

// The returning owner, with pets, visits and bills, comes from the module 6 data (safe to run twice).
const returning = 'reports.owner@example.test';

const email = 'joy.' + Date.now().toString(36) + '@example.test';
const password = 'kulot2026';
const today = () => new Date(Date.now() + 8 * 3600 * 1000).toISOString().slice(0, 10);
const primaries = (b) => b.eval(`[...document.querySelectorAll('.btn-primary')].filter(e => e.offsetParent !== null).length`);

/** The next day the clinic is open, from the settings. */
function openDay(t) {
  const days = String(t.sql("SELECT setting_value AS v FROM clinic_settings WHERE setting_key = 'open_days'")[0]?.v || '1,2,3,4,5,6').split(',').map(Number);
  const d = new Date(Date.now() + 8 * 3600 * 1000);
  do { d.setUTCDate(d.getUTCDate() + 1); } while (!days.includes(((d.getUTCDay() + 6) % 7) + 1));
  return d.toISOString().slice(0, 10);
}

export default {
  'a new owner signs up on a phone, with errors shown under each field before sending': async (t) => {
    execFileSync(t.php, [join(t.root, 'tests', 'e2e', 'm6_data.php')], { encoding: 'utf8', env: { ...process.env, PAWS_ENV: 'e2e' } });
    const b = t.browser;
    await t.logout();
    t.clearMail();
    await b.viewport(390, 844);
    await b.goto(`${t.base}/login`);
    await b.clickText('Create an account', { navigates: true }, 'a');
    expectText(await b.text('h1'), 'Create an account');
    await b.fill('#f-email', 'not-an-email');
    await b.blur('#f-email');
    expect((await b.text('#f-email-error')) !== '', 'email checked as you leave the field');
    await b.fill('#f-password', 'short');
    await b.blur('#f-password');
    expectText(await b.text('#f-password-error'), '8 characters');
    await b.fill('#f-first_name', 'Joy');
    await b.fill('#f-last_name', 'Santos');
    await b.fill('#f-email', email);
    await b.fill('#f-contact_number', '0917 222 3344');
    await b.fill('#f-password', password);
    await b.fill('#f-password_confirm', 'different1');
    await b.blur('#f-password_confirm');
    expect((await b.text('#f-password_confirm-error')) !== '', 'mismatch caught as you type');
    await b.fill('#f-password_confirm', password);
    expect((await b.overflowX()) <= 1, 'sign-up fits a phone');
    await b.screenshot(t.shots + '/m7-register-390.png');
    await b.click('button[type="submit"]', { navigates: true });
    expectText(await b.text('h1'), 'Check your email');
    expectText(await b.bodyText(), email);
    const [u] = t.sql('SELECT status, role, password FROM users WHERE email = ?', [email]);
    expect(u.status === 'pending' && u.role === 'owner' && u.password.startsWith('$2y$'), 'pending owner with a hashed password');
    await b.viewport(1440, 900);
  },

  'logging in before confirming says what to do; the emailed link confirms the account': async (t) => {
    const b = t.browser;
    await b.goto(`${t.base}/login`);
    await b.fill('#f-email', email);
    await b.fill('#f-password', password);
    await b.click('button[type="submit"]', { navigates: true });
    expectText(await b.bodyText(), 'Confirm your email address first');
    const mail = t.mail().filter((m) => m.to === email);
    expect(mail.length === 1 && mail[0].subject.startsWith('Confirm your email'), 'confirmation email: ' + JSON.stringify(mail.map((m) => m.subject)));
    const link = mail[0].body.match(/https?:\/\/\S+\/verify\/\S+/)[0];
    await b.goto(link);
    expectText(await b.bodyText(), 'Your email is confirmed');
    await b.goto(link);
    expectText(await b.text('h1'), 'This link does not work');
    expect(t.mail().some((m) => m.to === email && m.subject.startsWith('Welcome')), 'welcome email');
  },

  'the new owner lands on an empty home and adds a pet, which waits for the clinic to check it': async (t) => {
    const b = t.browser;
    await t.login(email, password);
    expect((await b.url()).endsWith('/portal'), 'owner home');
    expectText(await b.text('h1'), 'Hello, Joy');
    expectText(await b.bodyText(), 'Add your first pet');
    // Design review verdict 2: no figure strip on the home page, and no balance line while nothing is owed.
    expect(!(await b.exists('.metrics')), 'no figure strip on the portal home');
    expect(!(await b.exists('.notice-line')), 'no balance line when nothing is owed');
    await t.shoot('m7-home-empty', '/portal');
    await b.goto(`${t.base}/portal/appointments/new`);
    expect((await b.url()).includes('/portal/pets/new'), 'booking without a pet goes to add a pet');
    expectText(await b.bodyText(), 'Add your pet first');
    expect(!(await b.exists('#f-owner_id')), 'no owner picker for owners');
    await b.fill('#f-pet_name', 'Mochi');
    await b.select('#f-pet_type_id', String(t.sql("SELECT pet_type_id AS id FROM pet_types WHERE type_name = 'Cat'")[0].id));
    await b.select('#f-gender', 'female');
    await b.fill('#f-medical_history', 'Allergic to chicken.');
    await b.clickText('Add pet', { navigates: true }, 'form button');
    expectText(await b.bodyText(), 'The clinic will check the details at the first visit');
    expectText(await b.text('h1'), 'Mochi');
    const [p] = t.sql('SELECT p.verification_status AS v, u.email FROM pets p JOIN users u ON u.user_id = p.owner_id WHERE p.pet_name = ? ORDER BY p.pet_id DESC LIMIT 1', ['Mochi']);
    expect(p.v === 'unverified' && p.email === email, 'unverified, owned by the new account');
  },

  'requesting an appointment: own pet chosen already, today by default, only free times, sticky bar on a phone': async (t) => {
    const b = t.browser;
    await b.viewport(390, 844);
    await b.goto(`${t.base}/portal/appointments/new`);
    expectText(await b.text('h1'), 'Request an appointment');
    expect((await b.value('#f-pet_id')) !== '', 'the only pet is chosen already');
    expect((await b.value('#f-appointment_date')) === today(), 'today by default');
    expect(!(await b.exists('#f-owner_id')) && !(await b.exists('#f-status')) && !(await b.exists('#f-veterinarian_id')), 'no owner, status or vet fields for owners');
    await b.check('input[name="services[]"]');
    const day = openDay(t);
    await b.fill('#f-appointment_date', day);
    await new Promise((r) => setTimeout(r, 600));
    const options = await b.eval(`[...document.querySelectorAll('#f-appointment_time option')].map(o => o.value).filter(Boolean)`);
    expect(options.length > 0, 'free times listed for ' + day);
    await b.select('#f-appointment_time', options[options.length - 1]);
    await b.fill('#f-notes', 'Sneezing for two days.');
    await b.eval('window.scrollTo(0, 300)');
    const bar = await b.eval(`(() => { const r = document.querySelector('.action-bar.sticky-mobile').getBoundingClientRect(); return r.bottom <= innerHeight + 1 && r.top < innerHeight; })()`);
    expect(bar, 'sticky action bar in view on a phone');
    await b.screenshot(t.shots + '/m7-booking-390.png', { fullPage: false });
    t.clearMail();
    await b.clickText('Request appointment', { navigates: true });
    expectText(await b.bodyText(), 'Request sent for Mochi');
    const [a] = t.sql("SELECT s.status_name AS st, a.created_by = a.owner_id AS mine FROM appointments a JOIN appointment_status s ON s.status_id = a.status_id JOIN users u ON u.user_id = a.owner_id WHERE u.email = ?", [email]);
    expect(a.st === 'pending' && Number(a.mine) === 1, 'pending request created by the owner');
    expect(t.mail().some((m) => m.to === email), 'request email to the owner');
    await b.viewport(1440, 900);
  },

  'the owner cancels their request after an in-page check, and the clinic is told': async (t) => {
    const b = t.browser;
    await b.goto(`${t.base}/portal/appointments`);
    await t.shoot('m7-appointments', '/portal/appointments');
    t.clearMail();
    await b.click('form[data-confirm] button');
    expect(await b.eval(`!!document.querySelector('dialog.confirm[open]')`), 'in-page confirmation');
    await b.click('dialog.confirm [data-yes]', { navigates: true });
    expectText(await b.bodyText(), 'Appointment cancelled');
    const [a] = t.sql("SELECT s.status_name AS st FROM appointments a JOIN appointment_status s ON s.status_id = a.status_id JOIN users u ON u.user_id = a.owner_id WHERE u.email = ?", [email]);
    expect(a.st === 'cancelled', 'cancelled in the database');
    expect(t.mail().some((m) => m.to === email && /cancel/i.test(m.subject)), 'cancellation email');
    expect(!(await b.exists('form[data-confirm]')), 'nothing left to cancel');
  },

  'a returning owner sees their pet\'s records, vaccinations and bills, read-only': async (t) => {
    const b = t.browser;
    await t.login(returning);
    const [pet] = t.sql('SELECT p.pet_id, p.pet_name FROM pets p JOIN users u ON u.user_id = p.owner_id WHERE u.email = ? ORDER BY p.pet_id LIMIT 1', [returning]);
    const recs = t.sql('SELECT record_type, diagnosis FROM medical_records WHERE pet_id = ?', [pet.pet_id]);
    await t.shoot('m7-home', '/portal');
    // The home lists every pet with a link to its record; the balance line appears only when something is owed.
    const [own] = t.sql("SELECT COUNT(*) AS n FROM pets p JOIN users u ON u.user_id = p.owner_id WHERE u.email = ?", [returning]);
    expect((await b.eval(`document.querySelectorAll('.pet-list a.pet-row[href*="/portal/pets/"]').length`)) === Number(own.n), 'one row per pet, each linked to its record');
    const [owed] = t.sql("SELECT COUNT(*) AS n FROM bills b JOIN users u ON u.user_id = b.owner_id WHERE u.email = ? AND b.payment_status <> 'paid'", [returning]);
    expect((await b.exists('.notice-line')) === Number(owed.n) > 0, 'balance line shown only when a bill is not fully paid');
    await b.goto(`${t.base}/portal/pets`);
    await b.clickText(pet.pet_name, { navigates: true }, 'a');
    expectText(await b.text('h1'), pet.pet_name);
    const body = await b.bodyText();
    expectText(body, 'Vaccinations');
    expectText(body, 'Medical history');
    for (const r of recs.filter((r) => r.diagnosis)) expectText(body, r.diagnosis.split('\n')[0].slice(0, 30));
    expect(!(await b.exists('a[href*="medical-records/"]')), 'no links into staff record pages');
    expect((await primaries(b)) === 1, 'one primary button');
    await t.shoot('m7-pet', `/portal/pets/${pet.pet_id}`);
    await b.goto(`${t.base}/portal/bills`);
    const bills = t.sql('SELECT COUNT(*) AS n FROM bills b JOIN users u ON u.user_id = b.owner_id WHERE u.email = ?', [returning])[0].n;
    const rows = await b.eval(`document.querySelectorAll('table tbody tr').length`);
    expect(rows === Number(bills), `one row per bill (${rows} = ${bills})`);
    await t.shoot('m7-bills', '/portal/bills');
    if (rows) {
      await b.click('table tbody tr a.row-link', { navigates: true });
      expectText(await b.bodyText(), 'Balance');
      await t.shoot('m7-bill', (await b.url()).replace(t.base, ''));
    }
  },

  'owners cannot open other owners\' pets or any staff page': async (t) => {
    const b = t.browser;
    const [other] = t.sql('SELECT p.pet_id FROM pets p JOIN users u ON u.user_id = p.owner_id WHERE u.email <> ? ORDER BY p.pet_id LIMIT 1', [returning]);
    await b.goto(`${t.base}/portal/pets/${other.pet_id}`);
    expectText(await b.bodyText(), 'not found');
    for (const p of ['/dashboard', '/owners', '/reports', '/billing']) {
      await b.goto(t.base + p);
      expectText(await b.bodyText(), 'No access');
    }
  },

  'my account: details save, and a wrong current password is flagged under its field': async (t) => {
    const b = t.browser;
    await t.login(email, password);
    await b.goto(`${t.base}/portal/profile`);
    await b.fill('#f-city', 'General Santos City');
    await b.clickText('Save details', { navigates: true });
    expectText(await b.bodyText(), 'Your details are saved');
    expect(t.sql('SELECT city FROM users WHERE email = ?', [email])[0].city === 'General Santos City', 'saved');
    await b.fill('#f-current_password', 'wrongpass1');
    await b.fill('#f-new_password', 'newpass2026');
    await b.fill('#f-new_password_confirm', 'newpass2026');
    await b.clickText('Change password', { navigates: true });
    expectText(await b.text('#f-current_password-error'), 'not your current password');
    expect((await b.value('#f-city')) === 'General Santos City', 'details form still shows what is saved');
    await t.shoot('m7-profile', '/portal/profile');
    for (const path of ['/portal/pets', '/portal/pets/new']) {
      for (const w of [390, 1440]) {
        await b.viewport(w, 844);
        await b.goto(t.base + path);
        expect((await b.overflowX()) <= 1, `${path} fits at ${w}px`);
        expect((await primaries(b)) === 1, `${path}: one primary button at ${w}px`);
      }
    }
    await t.shoot('m7-pets', '/portal/pets');
    await b.viewport(1440, 900);
    await t.logout();
  },

  'staff see an owner\'s pending account and can activate it': async (t) => {
    const b = t.browser;
    const pending = 'walkin.' + Date.now().toString(36) + '@example.test';
    await t.logout();
    await b.goto(`${t.base}/register`);
    await b.fill('#f-first_name', 'Nilo');
    await b.fill('#f-last_name', 'Cruz');
    await b.fill('#f-email', pending);
    await b.fill('#f-contact_number', '0917 999 0000');
    await b.fill('#f-password', password);
    await b.fill('#f-password_confirm', password);
    await b.click('button[type="submit"]', { navigates: true });
    await t.login(t.seed.staff.email);
    const [u] = t.sql('SELECT user_id FROM users WHERE email = ?', [pending]);
    await b.goto(`${t.base}/owners/${u.user_id}`);
    expectText(await b.bodyText(), 'Waiting for email confirmation');
    await b.clickText('Activate account');
    await b.click('dialog.confirm [data-yes]', { navigates: true });
    expectText(await b.bodyText(), 'Account activated');
    expect(t.sql('SELECT status FROM users WHERE user_id = ?', [u.user_id])[0].status === 'active', 'active');
    await t.logout();
  },
};
