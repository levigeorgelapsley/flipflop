// Module 0 end-to-end: login page, inline validation, wrong password, sign in, log out.
import { expect, expectText } from '../expect.mjs';

export default {
  'login page looks right at phone and desktop width': async (t) => {
    await t.shoot('m0-login', '/login');
  },

  'empty submit shows errors under each field without leaving the page': async ({ browser: b, base }) => {
    await b.goto(base + '/login');
    await b.click('button[type="submit"]');
    expectText(await b.text('#f-email-error'), 'Enter the email address.', 'email error');
    expectText(await b.text('#f-password-error'), 'Enter the password.', 'password error');
    expect((await b.url()).endsWith('/login'), 'stayed on the login page');
    expect(await b.eval('document.activeElement.id') === 'f-email', 'focus moved to the first field with a problem');
  },

  'a badly typed email is flagged as the user types': async ({ browser: b, base }) => {
    await b.goto(base + '/login');
    await b.fill('#f-email', 'carlo@');
    await b.blur('#f-email');
    expectText(await b.text('#f-email-error'), 'name@example.com', 'email error');
    await b.fill('#f-email', 'carlo@example.test');
    expect((await b.text('#f-email-error')) === '', 'error clears once the email is fixed');
  },

  'wrong password: message shown, email kept': async (t) => {
    const b = t.browser;
    await t.login(t.seed.staff.email, 'notthepassword1');
    expectText(await b.bodyText(), 'do not match an account');
    expect((await b.value('#f-email')) === t.seed.staff.email, 'email kept in the field');
    expect((await b.value('#f-password')) === '', 'password field cleared');
  },

  'staff sign in, see their name, and log out': async (t) => {
    const b = t.browser;
    await t.login(t.seed.staff.email);
    expect((await b.url()).includes('/dashboard'), 'went to the dashboard');
    expectText(await b.text('.who'), 'Liza Santos', 'signed-in name');
    expectText(await b.text('.who'), 'Clinic staff', 'role label');
    await b.clickText('Log out', { navigates: true });
    expect((await b.url()).endsWith('/login'), 'back on the login page');
    expectText(await b.bodyText(), 'You have logged out.');
  },

  'staff do not see the administrator menu; the veterinarian does': async (t) => {
    const b = t.browser;
    await t.login(t.seed.staff.email);
    expect(!(await b.bodyText()).includes('Settings'), 'no Settings link for staff');
    await t.logout();
    await t.login(t.seed.vet.email);
    expectText(await b.text('.nav'), 'Settings', 'vet menu');
    await t.logout();
  },

  'phone width: menu button opens and closes the navigation': async (t) => {
    const b = t.browser;
    await t.login(t.seed.vet.email);
    await b.viewport(390, 844);
    await b.goto(t.base + '/dashboard');
    // Bootstrap offcanvas: hidden off screen and out of the tab order until opened.
    const waitFor = (cond) => b.eval(`new Promise((ok) => { let n = 0; const t = () => (${cond}) || n++ > 40 ? ok(!!(${cond})) : setTimeout(t, 25); t(); })`);
    expect(await b.eval(`getComputedStyle(document.querySelector('#sidebar')).visibility === 'hidden'`), 'menu hidden at first');
    await b.clickText('Menu');
    expect(await waitFor(`document.querySelector('#sidebar').classList.contains('show')`), 'menu opened');
    expect(await waitFor(`document.querySelector('[data-bs-target="#sidebar"][data-bs-toggle]').getAttribute('aria-expanded') === 'true'`), 'aria-expanded updated');
    expect(await waitFor(`document.querySelector('#sidebar').contains(document.activeElement)`), 'focus moves into the menu');
    await b.press('Escape');
    expect(await waitFor(`!document.querySelector('#sidebar').classList.contains('show')`), 'Escape closes the menu');
    await t.logout();
  },
};
