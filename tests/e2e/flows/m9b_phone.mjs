// Phone-width defects approved by filter forms behind a "Filters" toggle on the
// schedule, billing and inventory lists, and a Settings tab bar where no tab hides silently off-screen.
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';
import { expect, expectText } from '../expect.mjs';

const shown = (b, sel) => b.eval(`(() => { const e = document.querySelector(${JSON.stringify(sel)}); return !!e && e.getClientRects().length > 0; })()`);

export default {
  'phone width: filters wait behind a toggle that names what is on, and still filter as before': async (t) => {
    execFileSync(t.php, [join(t.root, 'tests', 'e2e', 'm6_data.php')], { encoding: 'utf8', env: { ...process.env, PAWS_ENV: 'e2e' } });
    const b = t.browser;
    await t.login(t.seed.vet.email);
    await b.viewport(390, 844);
    for (const [path, form] of [['/appointments?view=week', '#schedule-filters'], ['/billing', '#billing-filters'], ['/inventory', '#inventory-filters']]) {
      await b.goto(`${t.base}${path}`);
      expect(!(await shown(b, form)), `${path}: the form starts closed, the list comes first`);
      expect(await shown(b, '[data-filters-toggle]'), `${path}: a Filters toggle`);
      expect(!(await b.exists('.filter-count')), `${path}: no count while nothing is chosen`);
      await b.click('[data-filters-toggle]');
      expect(await shown(b, form), `${path}: the toggle opens the form`);
      expect((await b.eval(`document.querySelector('[data-filters-toggle]').getAttribute('aria-expanded')`)) === 'true', `${path}: aria-expanded follows`);
    }
    // Filtering works exactly as before: choosing a status reloads the list, and the toggle now says so.
    await b.goto(`${t.base}/billing`);
    await b.click('[data-filters-toggle]');
    const loaded = b.waitFor('Page.loadEventFired');
    await b.eval(`(() => { const s = document.querySelector('#status'); s.value = 'paid'; s.dispatchEvent(new Event('change', { bubbles: true })); })()`);
    await loaded;
    expect((await b.url()).includes('status=paid'), 'the status filter applied');
    expectText(await b.text('.filter-count'), '1');
    expectText(await b.text('.filter-active'), 'Paid');
    const rows = await b.eval(`[...document.querySelectorAll('tbody tr:has(a[href*="/billing/"])')].map(r => r.innerText)`);
    expect(rows.length > 0 && rows.every((r) => /\bPaid\b/.test(r)), 'only paid bills listed: ' + JSON.stringify(rows));
    // Desktop is unchanged: no toggle, the form open.
    await b.viewport(1440, 900);
    await b.goto(`${t.base}/billing`);
    expect(!(await shown(b, '[data-filters-toggle]')) && (await shown(b, '#billing-filters')), 'desktop: form open, no toggle');
  },

  'phone width: the Pets search stays in view, the other two filters wait behind the toggle (copy pass, F2)': async (t) => {
    const b = t.browser;
    await b.viewport(390, 844);
    await b.goto(`${t.base}/pets`);
    expect((await shown(b, '#q')) && (await shown(b, '.filters button[type=submit]')), 'search box and button in view');
    expect(!(await shown(b, '#type')) && !(await shown(b, '#verification')), 'animal type and verification start hidden');
    const top = await b.eval(`document.querySelector('.pet-grid').getBoundingClientRect().top`);
    expect(top < 500, `the first pet starts on the first screen: ${top}px`);
    await b.click('[data-filters-toggle]');
    expect((await shown(b, '#type')) && (await shown(b, '#verification')), 'the toggle opens them');
    const loaded = b.waitFor('Page.loadEventFired');
    await b.eval(`(() => { const s = document.querySelector('#verification'); s.value = 'verified'; s.dispatchEvent(new Event('change', { bubbles: true })); })()`);
    await loaded;
    expect((await b.url()).includes('verification=verified'), 'the verification filter applied');
    expectText(await b.text('.filter-active'), 'Verified by the clinic');
    await b.viewport(1440, 900);
    await b.goto(`${t.base}/pets`);
    expect(!(await shown(b, '[data-filters-toggle]')) && (await shown(b, '#type')) && (await shown(b, '#verification')), 'desktop: all filters open, no toggle');
  },
  'phone width: on Reports the month comes directly under the title, above the figures (copy pass, F3)': async (t) => {
    const b = t.browser;
    const tops = `(() => { const y = (s) => document.querySelector(s).getBoundingClientRect().top; return { title: y('.page-head h1'), month: y('#month'), download: y('.page-head .btn'), figures: y('.metrics-ledger') }; })()`;
    await b.viewport(390, 844);
    await b.goto(`${t.base}/reports`);
    const p = await b.eval(tops);
    expect(p.title < p.month && p.month < p.download && p.download < p.figures, JSON.stringify(p));
    await b.viewport(1440, 900);
    await b.goto(`${t.base}/reports`);
    const d = await b.eval(tops);
    expect(d.download < d.month && d.month < d.figures, 'desktop order unchanged: ' + JSON.stringify(d));
  },
  'contrast: the current menu item and the search placeholder reach 4.5:1 (copy pass, F5 and F6)': async (t) => {
    const b = t.browser;
    await b.goto(`${t.base}/pets`);
    const r = await b.eval(`(() => {
      const rgba = (c) => { const m = c.match(/[\\d.]+/g).map(Number); return m.length < 4 ? [...m, 1] : m; };
      const over = (a, b) => [0, 1, 2].map((i) => a[3] * a[i] + (1 - a[3]) * b[i]);
      const lum = (c) => c.map((v) => v / 255).map((v) => v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4).reduce((s, v, i) => s + v * [.2126, .7152, .0722][i], 0);
      const ratio = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((m, n) => n - m); return (x + .05) / (y + .05); };
      const link = getComputedStyle(document.querySelector('.sidebar .nav-link.active'));
      const bg = over(rgba(link.backgroundColor), rgba(getComputedStyle(document.querySelector('.sidebar')).backgroundColor));
      const q = document.querySelector('#q');
      return { nav: ratio(rgba(link.color).slice(0, 3), bg), placeholder: ratio(rgba(getComputedStyle(q, '::placeholder').color).slice(0, 3), rgba(getComputedStyle(q).backgroundColor).slice(0, 3)) };
    })()`);
    expect(r.nav >= 4.5 && r.placeholder >= 4.5, JSON.stringify(r));
  },
  'phone width: the Settings tab bar keeps the current tab in view and fades the edge that hides more': async (t) => {
    const b = t.browser;
    await b.viewport(390, 844);
    await b.goto(`${t.base}/settings/email`);
    const r = await b.eval(`(() => { const bar = document.querySelector('.settings-tabs'); const cur = bar.querySelector('[aria-current]').getBoundingClientRect(); const box = bar.getBoundingClientRect();
      return { inView: cur.left >= box.left - 1 && cur.right <= box.right + 1, scrolls: bar.scrollWidth > bar.clientWidth, cue: bar.classList.contains('more-before') || bar.classList.contains('more-after') }; })()`);
    expect(r.inView, 'the current tab (Email log) is in view');
    expect(!r.scrolls || r.cue, 'a fade marks the hidden side whenever the bar scrolls');
    await b.eval(`document.querySelector('.settings-tabs').scrollLeft = 0`);
    await new Promise((res) => setTimeout(res, 100));
    expect(await b.eval(`document.querySelector('.settings-tabs').classList.contains('more-after')`), 'scrolled to the start, the right edge fades');
    await b.viewport(1440, 900);
    await t.logout();
  },
};
