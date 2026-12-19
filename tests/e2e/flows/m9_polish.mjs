// Polish audit (BRIEF, Phase 3): crawl every page each role can reach by following links, and check
// on each one: the link works (no 404 or 500), the page has a title and one main heading, no
// placeholder or debug text, every icon has a text label, every field has a label, at most one
// primary button, forms check as you type, and nothing scrolls sideways at 390 px or 1440 px.
// Downloads (PDF, CSV, photos, receipts) are fetched and must answer 200.
import { expect } from '../expect.mjs';

const SKIP = [/\/logout$/, /\/verify\//, /\/account\/setup\//];
const DOWNLOAD = [/\/pdf(\?|$)/, /\/excel(\?|$)/, /\/files\/\d+/, /\/photo$/, /\/receipts\/\d+\/pdf/];
const PLACEHOLDER = /\b(lorem ipsum|TODO|TBD|FIXME|placeholder text|undefined|NaN)\b|Notice:|Warning:|Fatal error|Deprecated:|<\?=|\{\{|\bArray\b/;

/** One page per route shape: numbers become {id}, dates become {date}. */
function shape(url) {
  const u = new URL(url);
  const q = [...u.searchParams.keys()].sort().map((k) => k + '=' + (['view', 'status', 'type', 'role', 'verification'].includes(k) ? u.searchParams.get(k) : '*')).join('&');
  return u.pathname.replace(/\/\d+(?=\/|$)/g, '/{id}') + (q ? '?' + q : '');
}

async function audit(t, label, start, report) {
  const b = t.browser;
  const queue = [t.base + start];
  const seen = new Set();
  const downloads = new Map();
  let pages = 0;
  while (queue.length && pages < 150) {
    const url = queue.shift();
    const key = shape(url);
    if (seen.has(key)) continue;
    seen.add(key);
    const status = await b.eval(`fetch(${JSON.stringify(url)}, { redirect: 'follow' }).then(r => r.status)`);
    if (status >= 400) { report.push(`${label}: ${key} answered ${status}`); continue; }
    await b.goto(url);
    pages++;
    const info = await b.eval(`(() => {
      const visible = (e) => e.checkVisibility({ visibilityProperty: true, contentVisibilityAuto: true });
      const text = document.body.innerText;
      const icons = [...document.querySelectorAll('a, button')].filter(visible).filter(e => e.querySelector('svg') && !e.textContent.trim() && !e.getAttribute('aria-label') && !e.title);
      const unlabeled = [...document.querySelectorAll('input, select, textarea')].filter(e => !['hidden', 'submit', 'button'].includes(e.type) && visible(e))
        .filter(e => !(e.labels && e.labels.length) && !e.getAttribute('aria-label') && !e.getAttribute('aria-labelledby')).map(e => e.name || e.id);
      const placeholderOnly = [...document.querySelectorAll('input[placeholder], textarea[placeholder]')].filter(visible).filter(e => !(e.labels && e.labels.length) && !e.getAttribute('aria-label')).map(e => e.name);
      const forms = [...document.querySelectorAll('form[method="post"], form[method="POST"]')].filter(f => [...f.elements].some(e => ['text','email','tel','number','date','time','password','textarea','select-one','file','search'].includes(e.type) && visible(e)) && !f.hasAttribute('data-validate')).map(f => f.getAttribute('action'));
      return {
        title: document.title,
        h1: [...document.querySelectorAll('h1')].filter(visible).length,
        primaries: [...document.querySelectorAll('.btn-primary')].filter(visible).length,
        placeholder: (text.match(${PLACEHOLDER}) || [null])[0],
        icons: icons.map(e => e.outerHTML.slice(0, 80)),
        unlabeled, placeholderOnly, forms,
        links: [...document.querySelectorAll('a[href]')].map(a => a.href).filter(h => h.startsWith(location.origin + '${new URL(t.base).pathname}') && !h.includes('#')),
      };
    })()`);
    const where = `${label}: ${key}`;
    if (!info.title || !info.title.includes('Paws, Beaks & Hooves') || info.title.startsWith(' ·')) report.push(`${where}: title "${info.title}"`);
    if (info.h1 !== 1) report.push(`${where}: ${info.h1} main headings`);
    if (info.primaries > 1) report.push(`${where}: ${info.primaries} primary buttons`);
    if (info.placeholder) report.push(`${where}: shows "${info.placeholder}"`);
    for (const i of info.icons) report.push(`${where}: icon without a text label ${i}`);
    if (info.unlabeled.length) report.push(`${where}: fields without a label: ${info.unlabeled.join(', ')}`);
    if (info.placeholderOnly.length) report.push(`${where}: placeholder-only fields: ${info.placeholderOnly.join(', ')}`);
    if (info.forms.length) report.push(`${where}: forms without inline checks: ${info.forms.join(', ')}`);
    for (const w of [390, 1440]) {
      await b.viewport(w, 844);
      const over = await b.overflowX();
      if (over > 1) report.push(`${where}: ${over}px sideways scroll at ${w}px`);
      if (w === 390) {
        const p = await b.eval(`[...document.querySelectorAll('.btn-primary')].filter(e => e.offsetParent !== null).length`);
        if (p > 1) report.push(`${where}: ${p} primary buttons at 390px`);
      }
    }
    await b.viewport(1440, 900);
    for (const href of info.links) {
      if (SKIP.some((r) => r.test(href))) continue;
      if (DOWNLOAD.some((r) => r.test(href))) { downloads.set(shape(href), href); continue; }
      if (!seen.has(shape(href))) queue.push(href);
    }
  }
  for (const [key, href] of downloads) {
    const s = await b.eval(`fetch(${JSON.stringify(href)}).then(r => r.status)`);
    if (s !== 200) report.push(`${label}: download ${key} answered ${s}`);
  }
  return { pages, downloads: downloads.size };
}

export default {
  'polish audit: every page a visitor can reach': async (t) => {
    await t.logout();
    const report = [];
    const r = await audit(t, 'visitor', '/login', report);
    expect(report.length === 0, `${r.pages} pages:\n        ` + report.join('\n        '));
  },

  'polish audit: every page the veterinarian can reach': async (t) => {
    await t.login(t.seed.vet.email);
    const report = [];
    const r = await audit(t, 'vet', '/dashboard', report);
    console.log(`        (${r.pages} page shapes, ${r.downloads} downloads checked)`);
    expect(report.length === 0, report.join('\n        '));
  },

  'polish audit: every page clinic staff can reach': async (t) => {
    await t.login(t.seed.staff.email);
    const report = [];
    const r = await audit(t, 'staff', '/dashboard', report);
    console.log(`        (${r.pages} page shapes, ${r.downloads} downloads checked)`);
    expect(report.length === 0, report.join('\n        '));
  },

  'polish audit: every page a pet owner can reach': async (t) => {
    await t.login('reports.owner@example.test');
    const report = [];
    const r = await audit(t, 'owner', '/portal', report);
    console.log(`        (${r.pages} page shapes, ${r.downloads} downloads checked)`);
    expect(report.length === 0, report.join('\n        '));
    await t.logout();
  },
};
