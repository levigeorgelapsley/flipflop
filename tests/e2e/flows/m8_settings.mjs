// Module 8 end-to-end: Settings for the veterinarian (users, clinic hours, notifications, email log),
// My account for everyone on the clinic side, and staff kept out of the administrator's pages.
import { writeFileSync, mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { deflateSync } from 'node:zlib';
import { expect, expectText } from '../expect.mjs';

const stamp = Date.now().toString(36);
const newUser = { first: 'Nora', last: 'Diaz', email: `nora.${stamp}@example.test`, username: `nora.${stamp}`, password: 'clinic2026' };
const primaries = (b) => b.eval(`[...document.querySelectorAll('.btn-primary')].filter(e => e.offsetParent !== null).length`);

/** A small real PNG (solid teal), for the profile photo. */
function tealPng(w = 64, h = 64) {
  const crcTable = Array.from({ length: 256 }, (_, n) => { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; return c >>> 0; });
  const crc = (buf) => { let c = 0xffffffff; for (const x of buf) c = crcTable[(c ^ x) & 0xff] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0; };
  const chunk = (type, data) => { const len = Buffer.alloc(4); len.writeUInt32BE(data.length); const td = Buffer.concat([Buffer.from(type), data]); const c = Buffer.alloc(4); c.writeUInt32BE(crc(td)); return Buffer.concat([len, td, c]); };
  const ihdr = Buffer.alloc(13); ihdr.writeUInt32BE(w, 0); ihdr.writeUInt32BE(h, 4); ihdr[8] = 8; ihdr[9] = 2;
  const raw = Buffer.alloc((w * 3 + 1) * h);
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) { const o = y * (w * 3 + 1) + 1 + x * 3; raw[o] = 2; raw[o + 1] = 171; raw[o + 2] = 156; }
  return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), chunk('IHDR', ihdr), chunk('IDAT', deflateSync(raw)), chunk('IEND', Buffer.alloc(0))]);
}

export default {
  'the veterinarian opens Settings from the menu and sees every clinic user with what each role can do': async (t) => {
    const b = t.browser;
    await t.logout();
    await t.login(t.seed.vet.email);
    await b.clickText('Settings', { navigates: true }, 'nav a');
    expect((await b.url()).endsWith('/settings/users'), 'Users is the first section');
    const body = await b.bodyText();
    for (const s of ['What each role can do', 'Veterinarian · Administrator', 'Clinic staff', t.seed.staff.email, t.seed.vet.email]) expectText(body, s);
    expect(!body.includes(t.seed.owner.email), 'owners are not listed');
    const n = t.sql("SELECT COUNT(*) AS n FROM users WHERE role IN ('veterinarian','staff')")[0].n;
    expect((await b.eval(`document.querySelectorAll('table tbody tr').length`)) === Number(n), 'one row per clinic user');
    await t.shoot('m8-users', '/settings/users');
  },

  'adding a user: problems show under each field, then the new staff member can log in': async (t) => {
    const b = t.browser;
    await b.goto(`${t.base}/settings/users`);
    await b.clickText('Add user', { navigates: true }, 'a');
    await b.fill('#f-username', 'has space');
    await b.blur('#f-username');
    expectText(await b.text('#f-username-error'), 'no spaces');
    await b.fill('#f-first_name', newUser.first);
    await b.fill('#f-last_name', newUser.last);
    await b.fill('#f-email', t.seed.staff.email);   // taken
    await b.fill('#f-username', newUser.username);
    await b.fill('#f-password', newUser.password);
    await b.fill('#f-password_confirm', newUser.password);
    await b.clickText('Add user', { navigates: true }, 'form button');
    expectText(await b.text('#f-email-error'), 'already uses this email');
    expect((await b.value('#f-password')) === '', 'password not sent back to the page');
    await b.fill('#f-email', newUser.email);
    await b.fill('#f-password', newUser.password);
    await b.fill('#f-password_confirm', newUser.password);
    await t.shoot('m8-user-form');
    await b.clickText('Add user', { navigates: true }, 'form button');
    expectText(await b.bodyText(), 'User added');
    expectText(await b.bodyText(), newUser.email);
    const [u] = t.sql('SELECT role, status, password FROM users WHERE email = ?', [newUser.email]);
    expect(u.role === 'staff' && u.status === 'active' && u.password.startsWith('$2y$'), 'active staff with a hashed password');
    await t.login(newUser.email, newUser.password);
    expect((await b.url()).endsWith('/dashboard'), 'the new staff member is in');
  },

  'staff see My account but not Settings, and cannot open the administrator pages': async (t) => {
    const b = t.browser;
    const nav = await b.eval(`[...document.querySelectorAll('nav a')].map(a => a.innerText.trim())`);
    expect(nav.includes('My account') && !nav.includes('Settings'), 'menu: ' + nav.join(', '));
    for (const p of ['/settings/users', '/settings/clinic', '/settings/notifications', '/settings/email']) {
      await b.goto(t.base + p);
      expectText(await b.bodyText(), 'No access');
    }
  },

  'My account: a staff member changes their username and adds a profile photo': async (t) => {
    const b = t.browser;
    await b.clickText('My account', { navigates: true }, 'nav a');
    expectText(await b.text('h1'), 'My account');
    await b.fill('#f-username', `nora.d.${stamp}`);
    mkdirSync(t.failShots, { recursive: true });
    const png = join(t.failShots, 'avatar.png');
    writeFileSync(png, tealPng());
    await b.uploadFile('#f-photo', png);
    await b.clickText('Save details', { navigates: true });
    expectText(await b.bodyText(), 'Your details are saved');
    const [u] = t.sql('SELECT username, photo FROM users WHERE email = ?', [newUser.email]);
    expect(u.username === `nora.d.${stamp}` && /^[a-f0-9]{32}\.png$/.test(u.photo), 'username and photo saved');
    expect(await b.eval(`[...document.querySelectorAll('.sidebar-foot img.avatar, img.avatar')].some(i => i.complete && i.naturalWidth > 0)`), 'photo shown');
    await t.shoot('m8-profile-staff', '/settings/profile');
    await t.logout();
  },

  'turning a user off stops their login; someone with history cannot be removed, a mistake can': async (t) => {
    const b = t.browser;
    await t.login(t.seed.vet.email);
    const [u] = t.sql('SELECT user_id FROM users WHERE email = ?', [newUser.email]);
    // The staff member has worked (verified a pet's details), so removal is refused.
    t.sql("INSERT INTO pets (owner_id, pet_type_id, pet_name, gender, verification_status, verified_by) VALUES ((SELECT user_id FROM users WHERE email = ?), (SELECT MIN(pet_type_id) FROM pet_types), ?, 'unknown', 'verified', ?)", [t.seed.owner.email, `Ledger${stamp}`, u.user_id]);
    expect(Number(t.sql('SELECT COUNT(*) AS n FROM pets WHERE verified_by = ?', [u.user_id])[0].n) === 1, 'history in place');
    await b.goto(`${t.base}/settings/users/${u.user_id}/edit`);
    await b.click('form[data-confirm] .btn-danger');
    await b.click('dialog.confirm [data-yes]', { navigates: true });
    expectText(await b.bodyText(), 'Turn it off instead');
    await b.select('#f-status', 'inactive');
    await b.clickText('Save changes', { navigates: true }, 'form button');
    expectText(await b.bodyText(), 'User saved');
    expect(t.sql('SELECT status FROM users WHERE user_id = ?', [u.user_id])[0].status === 'inactive', 'turned off');
    await t.logout();
    await t.login(newUser.email, newUser.password);
    expectText(await b.bodyText(), 'This account is turned off');
    // An account made by mistake, with no history, is removed.
    await t.login(t.seed.vet.email);
    t.sql("INSERT INTO users (username, password, first_name, last_name, email, role, status) VALUES (?, NULL, 'Typo', 'Account', ?, 'staff', 'active')", [`typo.${stamp}`, `typo.${stamp}@example.test`]);
    const [typo] = t.sql('SELECT user_id FROM users WHERE username = ?', [`typo.${stamp}`]);
    await b.goto(`${t.base}/settings/users/${typo.user_id}/edit`);
    await b.click('form[data-confirm] .btn-danger');
    await b.click('dialog.confirm [data-yes]', { navigates: true });
    expectText(await b.bodyText(), 'Typo Account was removed');
    expect(Number(t.sql('SELECT COUNT(*) AS n FROM users WHERE user_id = ?', [typo.user_id])[0].n) === 0, 'gone');
  },

  'your own account cannot be demoted or turned off from the form': async (t) => {
    const b = t.browser;
    const [me] = t.sql('SELECT user_id FROM users WHERE email = ?', [t.seed.vet.email]);
    await b.goto(`${t.base}/settings/users/${me.user_id}/edit`);
    expect(await b.eval(`document.getElementById('f-role').disabled && document.getElementById('f-status').disabled`), 'role and status locked');
    expect(!(await b.exists('form[data-confirm] .btn-danger')), 'no remove button for yourself');
    expectText(await b.bodyText(), 'You cannot change your own role');
  },

  'clinic hours: mistakes are explained, and saved hours change the free times at once': async (t) => {
    const b = t.browser;
    const before = Object.fromEntries(t.sql("SELECT setting_key AS k, setting_value AS v FROM clinic_settings").map((r) => [r.k, r.v]));
    try {
      await b.goto(`${t.base}/settings/clinic`);
      await t.shoot('m8-clinic', '/settings/clinic');
      await b.eval(`document.querySelectorAll('input[name="open_days[]"]').forEach(c => { c.checked = false; })`);
      await b.fill('#f-opening_time', '17:00');
      await b.fill('#f-closing_time', '09:00');
      await b.clickText('Save clinic settings', { navigates: true });
      expectText(await b.text('#f-open_days-error'), 'at least one day');
      expectText(await b.text('#f-closing_time-error'), 'after the opening time');
      await b.fill('#f-opening_time', '09:00');
      await b.fill('#f-closing_time', '12:00');
      await b.check('#day-1');
      await b.check('#day-2');
      await b.check('#day-3');
      await b.check('#day-4');
      await b.check('#day-5');
      await b.select('#f-appointment_duration', '60');
      await b.clickText('Save clinic settings', { navigates: true });
      expectText(await b.bodyText(), 'Clinic settings saved');
      const rows = Object.fromEntries(t.sql("SELECT setting_key AS k, setting_value AS v FROM clinic_settings WHERE setting_key IN ('opening_time','closing_time','open_days','appointment_duration')").map((r) => [r.k, r.v]));
      expect(rows.opening_time === '09:00' && rows.closing_time === '12:00' && rows.open_days === '1,2,3,4,5' && rows.appointment_duration === '60', 'saved: ' + JSON.stringify(rows));
      // The booking form no longer prints the hours under its title,
      // so the saved hours are checked where they act: the free times it offers.
      await b.goto(`${t.base}/appointments/new`);
      const dayAhead = (n) => { const d = new Date(); do { d.setDate(d.getDate() + 1); } while (d.getDay() !== n); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
      const slots = async (date) => JSON.parse(await b.eval(`fetch(${JSON.stringify(`${t.base}/appointments/slots?date=${date}`)}).then((r) => r.text())`));
      const times = (await slots(dayAhead(1))).slots.map((s) => s.value);
      expect(times.length > 0 && times.every((v) => v.slice(0, 5) >= '09:00' && v.slice(0, 5) <= '11:00'), 'Monday times fall inside the saved hours with 60-minute visits: ' + times.join(', '));
      const sat = await slots(dayAhead(6));
      expect(sat.slots.length === 0 && sat.message === 'The clinic is closed on Saturdays.', 'Saturday is closed: ' + JSON.stringify(sat));
    } finally {
      for (const [k, v] of Object.entries(before)) t.sql('UPDATE clinic_settings SET setting_value = ? WHERE setting_key = ?', [v, k]);
    }
  },

  'notifications and the email log: switches save, and waiting emails can be sent from the log': async (t) => {
    const b = t.browser;
    await b.goto(`${t.base}/settings/notifications`);
    expectText(await b.bodyText(), 'never in the database or on this page');
    expect(!(await b.bodyText()).includes('password'.toUpperCase()), 'no credentials on the page');
    await b.check('#sw-notify_billing', false);
    await b.clickText('Save notification settings', { navigates: true });
    expectText(await b.bodyText(), 'Notification settings saved');
    expect(t.sql("SELECT setting_value AS v FROM clinic_settings WHERE setting_key = 'notify_billing'")[0].v === '0', 'billing emails off');
    expect(!(await b.eval(`document.getElementById('sw-notify_billing').checked`)), 'shown off');
    await t.shoot('m8-notifications', '/settings/notifications');
    t.sql("UPDATE clinic_settings SET setting_value = '1' WHERE setting_key = 'notify_billing'");
    // One email waiting in the log, then sent from the page (the test SMTP sink stands in for the clinic's server).
    t.sql("INSERT INTO email_logs (recipient_email, email_type, subject, message, status, error_message) VALUES ('waiting@example.test', 'appointment_reminder', 'Reminder: Choco', 'Hello', 'queued', 'Waiting')");
    t.clearMail();
    await b.goto(`${t.base}/settings/email?status=queued`);
    expectText(await b.bodyText(), 'Reminder: Choco');
    await t.shoot('m8-email', '/settings/email');
    await b.clickText('Send waiting emails now', { navigates: true });
    expectText(await b.bodyText(), 'Sent ');
    expect(t.mail().some((m) => m.to === 'waiting@example.test'), 'delivered');
    expect(t.sql("SELECT status FROM email_logs WHERE recipient_email = 'waiting@example.test'")[0].status === 'sent', 'marked sent');
  },

  'every settings screen fits a phone and has one primary button': async (t) => {
    const b = t.browser;
    const [s] = t.sql('SELECT user_id FROM users WHERE email = ?', [t.seed.staff.email]);
    for (const path of ['/settings/users', '/settings/users/new', `/settings/users/${s.user_id}/edit`, '/settings/clinic', '/settings/notifications', '/settings/email', '/settings/profile']) {
      for (const w of [390, 1440]) {
        await b.viewport(w, 844);
        await b.goto(t.base + path);
        expect((await b.overflowX()) <= 1, `${path} fits at ${w}px`);
        const n = await primaries(b);
        expect(n === 1, `${path} has ${n} primary buttons at ${w}px`);
      }
    }
    await b.viewport(1440, 900);
    await t.shoot('m8-profile-vet', '/settings/profile');
    await t.logout();
  },
};
