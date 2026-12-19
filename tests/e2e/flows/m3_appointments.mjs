// Module 3 end-to-end: booking with free-time checks, the schedule views, confirming and cancelling, and the emails.
import { expect, expectText } from '../expect.mjs';

function manilaDate(offsetDays = 0) {
  return new Date(Date.now() + 8 * 3600 * 1000 + offsetDays * 864e5).toISOString().slice(0, 10);
}
/** First day from tomorrow that is not a Sunday (the clinic's default closed day). */
function openDay(ahead = 1) {
  for (let i = ahead; i < ahead + 7; i++) {
    const d = manilaDate(i);
    if (new Date(d + 'T00:00:00Z').getUTCDay() !== 0) return d;
  }
  throw new Error('no open day');
}

const day = openDay(1);
let ids = {};

function setup(t) {
  const s = t.seed;
  t.sql("INSERT INTO users (username, first_name, last_name, email, contact_number, role, status) VALUES ('grace.tan', 'Grace', 'Tan', 'grace.tan@example.test', '0918 444 1212', 'owner', 'active')");
  const grace = t.sql("SELECT user_id FROM users WHERE username='grace.tan'")[0].user_id;
  t.sql("INSERT INTO pets (owner_id, pet_type_id, pet_name, gender, verification_status, verified_by) VALUES (?, (SELECT pet_type_id FROM pet_types WHERE type_name='Dog'), 'Brownie', 'female', 'verified', ?)", [grace, s.staff.user_id]);
  t.sql("INSERT INTO service_categories (category_name) VALUES ('Consultation') ON DUPLICATE KEY UPDATE category_name = category_name");
  t.sql("INSERT INTO service_categories (category_name) VALUES ('Vaccination') ON DUPLICATE KEY UPDATE category_name = category_name");
  t.sql("INSERT INTO services (category_id, service_name, price, duration, status) VALUES ((SELECT category_id FROM service_categories WHERE category_name='Consultation'), 'General consultation', 400, 30, 'active')");
  t.sql("INSERT INTO services (category_id, service_name, price, duration, status) VALUES ((SELECT category_id FROM service_categories WHERE category_name='Vaccination'), 'Anti-rabies shot', 350, 15, 'active')");
  // Another owner's pet already booked with Dr. Dela Cruz at 10:00.
  t.sql("INSERT INTO users (username, first_name, last_name, email, role, status) VALUES ('ana.lim', 'Ana', 'Lim', 'ana.lim@example.test', 'owner', 'active')");
  const ana = t.sql("SELECT user_id FROM users WHERE username='ana.lim'")[0].user_id;
  t.sql("INSERT INTO pets (owner_id, pet_type_id, pet_name, gender) VALUES (?, (SELECT pet_type_id FROM pet_types WHERE type_name='Cat'), 'Miming', 'female')", [ana]);
  const miming = t.sql("SELECT pet_id FROM pets WHERE pet_name='Miming'")[0].pet_id;
  t.sql("INSERT INTO appointments (pet_id, owner_id, veterinarian_id, status_id, appointment_date, appointment_time, created_by) VALUES (?, ?, ?, (SELECT status_id FROM appointment_status WHERE status_name='confirmed'), ?, '10:00', ?)", [miming, ana, s.vet.user_id, day, s.staff.user_id]);
  t.sql("INSERT INTO appointment_services (appointment_id, service_id) VALUES ((SELECT MAX(appointment_id) FROM appointments), (SELECT service_id FROM services WHERE service_name='General consultation'))");
  ids = {
    brownie: t.sql("SELECT pet_id FROM pets WHERE pet_name='Brownie'")[0].pet_id,
    consult: t.sql("SELECT service_id FROM services WHERE service_name='General consultation'")[0].service_id,
    shot: t.sql("SELECT service_id FROM services WHERE service_name='Anti-rabies shot'")[0].service_id,
    ana, miming, grace,
  };
}

async function timeOptions(b) {
  await new Promise((r) => setTimeout(r, 500));   // the free-time list loads in the background
  return b.eval(`[...document.querySelectorAll('#f-appointment_time option')].map(o => o.value).filter(Boolean)`);
}

export default {
  'booking form: the owner\'s only pet is chosen for you and the total shows before booking': async (t) => {
    setup(t);
    t.clearMail();
    const b = t.browser;
    await t.login(t.seed.staff.email);
    await b.goto(t.base + '/appointments');
    await b.clickText('Add appointment', { navigates: true });
    expect((await b.value('#f-appointment_date')) === manilaDate(0), 'date defaults to today');
    await b.select('#f-owner_id', String(ids.grace));
    expect(String(await b.value('#f-pet_id')) === String(ids.brownie), 'the owner\'s one pet is preselected');
    await b.check('#svc-' + ids.consult);
    await b.check('#svc-' + ids.shot);
    expect((await b.text('[data-total]')) === '₱750.00', 'estimated total ₱750.00, got ' + (await b.text('[data-total]')));
    expect((await b.text('[data-minutes]')) === '45', 'visit length 45 min');
  },

  'only free times are offered for the chosen veterinarian': async (t) => {
    const b = t.browser;
    await b.fill('#f-appointment_date', day);
    await b.select('#f-veterinarian_id', String(t.seed.vet.user_id));
    let times = await timeOptions(b);
    expect(times.length > 5, 'times listed');
    expect(!times.includes('10:00') && !times.includes('09:30'), 'Dr. Dela Cruz is busy 10:00–10:30, so 9:30 (45 min) and 10:00 are gone: ' + times.join(' '));
    expect(times.includes('10:30'), '10:30 is free');
    await b.select('#f-veterinarian_id', String(t.seed.vet2.user_id));
    times = await timeOptions(b);
    expect(times.includes('10:00'), 'Dr. Ramirez is free at 10:00');
    await b.select('#f-veterinarian_id', String(t.seed.vet.user_id));
    await timeOptions(b);
  },

  'booking without a service is stopped with a message beside the services': async (t) => {
    const b = t.browser;
    await b.check('#svc-' + ids.consult, false);
    await b.check('#svc-' + ids.shot, false);
    await b.select('#f-appointment_time', '10:30');
    const before = await b.url();
    await b.click('form[data-booking] button[type="submit"]');
    expect((await b.url()) === before, 'stayed on the form');
    expectText(await b.text('#f-services-error'), 'Choose at least one service');
  },

  'staff book a confirmed appointment and the owner is emailed': async (t) => {
    const b = t.browser;
    await b.check('#svc-' + ids.consult);
    await b.check('#svc-' + ids.shot);
    await timeOptions(b);
    await b.select('#f-appointment_time', '10:30');
    await b.fill('#f-notes', 'Due for the yearly rabies shot.');
    await t.shoot('m3-booking-form');
    await b.goto(t.base + '/appointments/new?date=' + day + '&pet_id=' + ids.brownie);
    expect(String(await b.value('#f-owner_id')) === String(ids.grace), 'owner follows the pet in the link');
    await b.check('#svc-' + ids.consult);
    await b.check('#svc-' + ids.shot);
    await b.select('#f-veterinarian_id', String(t.seed.vet.user_id));
    await timeOptions(b);
    await b.select('#f-appointment_time', '10:30');
    await b.select('#f-status', 'confirmed');
    await b.click('form[data-booking] button[type="submit"]', { navigates: true });
    const text = await b.bodyText();
    expectText(text, 'Appointment added. An email was sent to the owner.');
    expectText(text, 'Brownie');
    expectText(text, '₱750.00', 'estimate on the page');
    const mail = t.mail().filter((m) => m.to === 'grace.tan@example.test');
    expect(mail.length === 1, 'one email to the owner, got ' + mail.length);
    expectText(mail[0].subject, 'Appointment confirmed: Brownie');
    expectText(mail[0].body, '10:30 AM');
    expectText(mail[0].body, 'Anti-rabies shot');
    await t.shoot('m3-appointment', new URL(await b.url()).pathname.replace('/paws-e2e', ''));
  },

  'the schedule shows the booking in day, week and month views': async (t) => {
    const b = t.browser;
    for (const view of ['day', 'week', 'month', 'list']) {
      await b.goto(`${t.base}/appointments?view=${view}&date=${day}` + (view === 'list' ? `&from=${day}&to=${day}` : ''));
      const text = await b.bodyText();
      expectText(text, 'Brownie', `${view} view`);
      expectText(text, 'Miming', `${view} view`);
      expect((await b.text('.tabs [aria-current="page"]')).toLowerCase() === view, `${view} tab marked as current`);
    }
    await t.shoot('m3-schedule-day', `/appointments?view=day&date=${day}`);
    await t.shoot('m3-schedule-week', `/appointments?view=week&date=${day}`);
    await t.shoot('m3-schedule-month', `/appointments?view=month&date=${day}`);
  },

  'an open schedule notices when someone else books': async (t) => {
    const b = t.browser;
    await b.goto(`${t.base}/appointments?view=day&date=${day}`);
    expect(await b.eval(`document.querySelector('[data-schedule-stamp]').offsetParent === null`), 'notice not visible at first');
    t.sql("INSERT INTO appointments (pet_id, owner_id, status_id, appointment_date, appointment_time, created_by) VALUES (?, ?, (SELECT status_id FROM appointment_status WHERE status_name='pending'), ?, '15:00', ?)", [ids.miming, ids.ana, day, ids.ana]);
    t.sql("INSERT INTO appointment_services (appointment_id, service_id) VALUES ((SELECT MAX(appointment_id) FROM appointments), ?)", [ids.shot]);
    await b.eval('window.__scheduleCheck()');
    await new Promise((r) => setTimeout(r, 500));
    expect(await b.eval(`document.querySelector('[data-schedule-stamp]').offsetParent !== null`), 'notice visible');
    expectText(await b.bodyText(), 'The schedule has changed');
    await b.clickText('Show the latest', { navigates: true });
    expectText(await b.bodyText(), '3:00 PM', 'new request listed');
  },

  'staff confirm an online request by choosing the veterinarian': async (t) => {
    const b = t.browser;
    t.clearMail();
    const id = t.sql("SELECT MAX(appointment_id) AS id FROM appointments")[0].id;
    await b.goto(`${t.base}/appointments/${id}`);
    expectText(await b.bodyText(), 'Confirm this request');
    await b.select('#confirm-vet', String(t.seed.vet2.user_id));
    await b.clickText('Confirm appointment', { navigates: true });
    const text = await b.bodyText();
    expectText(text, 'Appointment confirmed.');
    expectText(text, 'Dr. Jose Ramirez');
    const mail = t.mail();
    expect(mail.length === 1 && mail[0].to === 'ana.lim@example.test' && mail[0].subject.includes('Appointment confirmed: Miming'), 'confirmation email: ' + JSON.stringify(mail.map((m) => m.subject)));
  },

  'cancelling asks first in the page, then records the reason and emails it': async (t) => {
    const b = t.browser;
    t.clearMail();
    const id = t.sql("SELECT MAX(appointment_id) AS id FROM appointments")[0].id;
    await b.goto(`${t.base}/appointments/${id}`);
    await b.fill('#cancel-reason', 'The clinic is closed for a holiday.');
    await b.click('form[data-confirm] .btn-danger');
    expect(await b.eval(`!!document.querySelector('dialog.confirm[open]')`), 'in-page confirmation open');
    await b.click('dialog.confirm [data-yes]', { navigates: true });
    const text = await b.bodyText();
    expectText(text, 'Appointment cancelled.');
    expectText(text, 'The clinic is closed for a holiday.');
    const mail = t.mail();
    expect(mail.length === 1 && mail[0].body.includes('Reason: The clinic is closed for a holiday.'), 'cancellation email with reason');
  },

  'owners cannot open the clinic schedule': async (t) => {
    const b = t.browser;
    await t.logout();
    await t.login(t.seed.owner.email);
    await b.goto(t.base + '/appointments');
    expectText(await b.bodyText(), 'No access');
    await t.logout();
  },

  'appointment pages fit a phone and have one primary button': async (t) => {
    const b = t.browser;
    await t.login(t.seed.staff.email);
    const id = t.sql("SELECT MIN(appointment_id) AS id FROM appointments")[0].id;
    for (const path of ['/appointments', `/appointments?view=week&date=${day}`, `/appointments?view=month&date=${day}`, '/appointments?view=list', '/appointments/new', `/appointments/${id}`, `/appointments/${id}/edit`]) {
      for (const w of [390, 1440]) {
        await b.viewport(w, 844);
        await b.goto(t.base + path);
        expect((await b.overflowX()) <= 1, `${path} fits at ${w}px`);
        const n = await b.eval(`[...document.querySelectorAll('.btn-primary')].filter(e => e.offsetParent !== null).length`);
        expect(n === 1, `${path} has ${n} primary buttons at ${w}px`);
      }
    }
    // The booking button stays in view while scrolling on a phone.
    await b.viewport(390, 844);
    await b.goto(t.base + '/appointments/new');
    await b.eval('window.scrollTo(0, 400)');
    const bar = await b.eval(`(() => { const r = document.querySelector('.action-bar.sticky-mobile').getBoundingClientRect(); return r.bottom <= innerHeight + 1 && r.top < innerHeight; })()`);
    expect(bar, 'sticky action bar visible at the bottom of the phone screen');
    await b.screenshot(t.shots + '/m3-booking-sticky-390.png', { fullPage: false });
    await b.viewport(1440, 900);
    await t.logout();
  },
};
