// Module 6 end-to-end: the reports page, each report on screen against the database, the dates
// checked as you type, PDF and Excel downloads that are kept and can be opened again, printing,
// phone layout, and owners kept out.
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';
import { expect, expectText } from '../expect.mjs';

const peso = (n) => '₱' + Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const today = () => new Date(Date.now() + 8 * 3600 * 1000).toISOString().slice(0, 10);
const monthStart = () => today().slice(0, 8) + '01';
/** Fetch a link with the page's own session and describe the response. */
const fetchInfo = (b, href) => b.eval(`fetch(${JSON.stringify(href)}).then(async r => {
  const buf = new Uint8Array(await r.arrayBuffer());
  return { status: r.status, type: r.headers.get('content-type'), disposition: r.headers.get('content-disposition'),
           head: String.fromCharCode(...buf.slice(0, 8)), size: buf.length };
})`);
const cardValue = (b, label) => b.eval(`(() => { const c = [...document.querySelectorAll('.metric')].find(m => m.querySelector('.metric-label').innerText.trim() === ${JSON.stringify(label)});
  return c ? c.querySelector('.metric-value').innerText.trim() : null; })()`);

export default {
  'the reports page offers the four reports, this month\'s summary and an empty file list': async (t) => {
    execFileSync(t.php, [join(t.root, 'tests', 'e2e', 'm6_data.php')], { encoding: 'utf8', env: { ...process.env, PAWS_ENV: 'e2e' } });
    t.sql('DELETE FROM generated_reports');
    const b = t.browser;
    await t.login(t.seed.vet.email);
    await b.goto(`${t.base}/dashboard`);
    await b.clickText('Reports', { navigates: true }, 'nav a');
    expect((await b.title()).startsWith('Reports'), 'reached from the menu');
    const body = await b.bodyText();
    for (const s of ['Medical records report', 'Appointment report', 'Billing report', 'Inventory report', 'Monthly summary', 'Recently generated reports', 'No report files yet']) expectText(body, s);
    const [m] = t.sql('SELECT (SELECT COALESCE(SUM(total_amount),0) FROM bills WHERE billing_date BETWEEN ? AND LAST_DAY(?)) AS billed, (SELECT COUNT(*) FROM appointments WHERE appointment_date BETWEEN ? AND LAST_DAY(?)) AS appts, (SELECT COUNT(*) FROM medical_records WHERE visit_date BETWEEN ? AND LAST_DAY(?)) AS recs',
      [monthStart(), monthStart(), monthStart(), monthStart(), monthStart(), monthStart()]);
    expect(await cardValue(b, 'Total billed') === peso(m.billed), `total billing ${await cardValue(b, 'Total billed')} = ${peso(m.billed)}`);
    expect(await cardValue(b, 'Appointments') === String(m.appts), 'appointments match the database');
    expect(await cardValue(b, 'Medical records') === String(m.recs), 'medical records match the database');
    // Design review verdict 2: the reports are a ruled index (no card grid) and the empty file list is one line.
    expect((await b.eval(`document.querySelectorAll('.report-index > li.report-type').length`)) === 4 && !(await b.exists('.report-type.card')), 'four rows in a ruled index, no cards');
    expect((await b.exists('p.ledger-empty')) && !(await b.exists('.card.empty')), 'empty file list is a single line');
    await t.shoot('m6-reports', '/reports');
  },

  'a billing report on screen matches the database, and a backwards date range is flagged as you type': async (t) => {
    const b = t.browser;
    await b.goto(`${t.base}/reports`);
    await b.click('.report-type:has(h3 a[href$="/reports/billing"]) a.btn', { navigates: true });
    expectText(await b.text('h1'), 'Billing report — Sales');
    const [s] = t.sql('SELECT COALESCE(SUM(total_amount),0) AS billed, COUNT(*) AS n, SUM(payment_status = \'paid\') AS paid FROM bills WHERE billing_date BETWEEN ? AND ?', [monthStart(), today()]);
    expect(await cardValue(b, 'Total billed') === peso(s.billed), 'total billed = sum of bills');
    expect(await cardValue(b, 'Total invoices') === String(s.n), 'invoice count');
    expect(await cardValue(b, 'Paid invoices') === String(s.paid), 'paid invoices');
    expect(await b.eval(`document.querySelectorAll('.report-section')[0].querySelectorAll('tbody tr').length`) === Number(s.n), 'one row per invoice');
    // Last day before first day: the message appears under the field without submitting.
    await b.fill('#f-from', today());
    await b.fill('#f-to', monthStart() === today() ? '2020-01-01' : monthStart());
    await b.blur('#f-to');
    expectText(await b.text('#f-to-error'), 'The last day is before the first day');
    expect(await b.eval(`document.getElementById('f-to').getAttribute('aria-invalid') === 'true'`), 'field marked invalid');
    await b.fill('#f-from', monthStart());
    await b.fill('#f-to', today());
    expect((await b.text('#f-to-error')) === '', 'message clears once fixed');
    await b.select('#f-view', 'receivables');
    await b.clickText('Show report', { navigates: true });
    expectText(await b.text('h1'), 'Accounts receivable');
    const [owed] = t.sql(`SELECT COALESCE(SUM(b.total_amount - COALESCE((SELECT SUM(p.amount_paid) FROM payment_transactions p WHERE p.bill_id = b.bill_id), 0)), 0) AS owed
                          FROM bills b WHERE b.payment_status <> 'paid' AND b.billing_date BETWEEN ? AND ?`, [monthStart(), today()]);
    expect(await cardValue(b, 'Total owed') === peso(owed.owed), `owed ${await cardValue(b, 'Total owed')} = ${peso(owed.owed)}`);
    await t.shoot('m6-billing-report', `/reports/billing?view=sales&from=${monthStart()}&to=${today()}`);
  },

  'the other three reports show figures that match the database': async (t) => {
    const b = t.browser;
    await b.goto(`${t.base}/reports/appointments?view=daily&from=${monthStart()}&to=${today()}`);
    const [a] = t.sql(`SELECT COUNT(*) AS n, SUM(s.status_name='completed') AS done, SUM(s.status_name='cancelled') AS cancelled, SUM(s.status_name='no-show') AS noshow
                       FROM appointments a JOIN appointment_status s ON s.status_id = a.status_id WHERE a.appointment_date BETWEEN ? AND ?`, [monthStart(), today()]);
    expect(await cardValue(b, 'Total appointments') === String(a.n), 'appointments');
    expect(await cardValue(b, 'Completed') === String(a.done), 'completed');
    expect(await cardValue(b, 'Cancelled') === String(a.cancelled), 'cancelled');
    const rate = Number(a.done) + Number(a.noshow) ? Math.round(1000 * a.noshow / (Number(a.done) + Number(a.noshow))) / 10 : null;
    expect(await cardValue(b, 'No-show rate') === (rate === null ? '—' : String(rate) + '%'), 'no-show rate = no-shows / visits due');
    expectText(await b.bodyText(), 'Insights');
    await t.shoot('m6-appointment-report', `/reports/appointments?view=daily&from=${monthStart()}&to=${today()}`);

    await b.goto(`${t.base}/reports/medical-records?from=${monthStart()}&to=${today()}`);
    const [r] = t.sql(`SELECT COUNT(*) AS n, SUM(record_type='vaccination') AS vax, SUM(record_type='checkup') AS chk FROM medical_records WHERE visit_date BETWEEN ? AND ?`, [monthStart(), today()]);
    expect(await cardValue(b, 'Total records') === String(r.n), 'records');
    expect(await cardValue(b, 'Vaccinations') === String(r.vax), 'vaccinations');
    expect(await cardValue(b, 'Checkups') === String(r.chk), 'checkups');
    expectText(await b.bodyText(), 'marked for follow-up');
    await t.shoot('m6-medical-records-report', `/reports/medical-records?from=${monthStart()}&to=${today()}`);

    await b.goto(`${t.base}/reports/inventory`);
    const items = t.sql(`SELECT m.medication_id, COALESCE(SUM(CASE WHEN i.expiry_date IS NULL OR i.expiry_date >= CURDATE() THEN i.stock_quantity END),0) AS usable, COALESCE(MAX(i.reorder_level),0) AS lvl
                         FROM medications m LEFT JOIN inventory i ON i.medication_id = m.medication_id WHERE m.status='active' GROUP BY m.medication_id`);
    const low = items.filter((i) => Number(i.usable) > 0 && Number(i.usable) <= Number(i.lvl)).length;
    expect(await cardValue(b, 'Total items') === String(items.length), 'items');
    expect(await cardValue(b, 'Low stock') === String(low), 'low stock');
    expectText(await b.text('.insights'), 'Reorder soon: ');
    await t.shoot('m6-inventory-report', '/reports/inventory');
  },

  'Download PDF and Export CSV give real files, kept under recently generated reports': async (t) => {
    const b = t.browser;
    await b.goto(`${t.base}/reports/billing?view=sales&from=${monthStart()}&to=${today()}`);
    const pdfHref = await b.eval(`[...document.querySelectorAll('a.btn-primary')].find(a => a.innerText.includes('Download PDF')).href`);
    const pdf = await fetchInfo(b, pdfHref);
    expect(pdf.status === 200 && pdf.type === 'application/pdf' && pdf.head.startsWith('%PDF-1.4'), `a PDF came back: ${JSON.stringify(pdf)}`);
    expect(pdf.disposition.includes(`billing-sales-report-${monthStart()}-to-${today()}.pdf`), 'named after the report and dates');
    const csvHref = await b.eval(`[...document.querySelectorAll('a')].find(a => a.innerText.includes('Export CSV')).href`);
    const csv = await fetchInfo(b, csvHref);
    expect(csv.status === 200 && csv.type.startsWith('text/csv'), 'a CSV came back');
    await b.goto(`${t.base}/reports`);
    const rows = await b.eval(`[...document.querySelectorAll('#recent-reports + .table-wrap tbody tr')].map(r => r.innerText.replace(/\\s+/g, ' '))`);
    expect(rows.length === 2, `two files listed (${rows.length})`);
    expectText(rows[0], 'CSV');
    expectText(rows[1], 'Billing report — Sales');
    expectText(rows[1], 'PDF');
    const saved = t.sql("SELECT file_size FROM generated_reports WHERE file_format = 'pdf'")[0];
    expect(Number(saved.file_size) === pdf.size, 'the size listed is the file downloaded');
    const again = await fetchInfo(b, await b.eval(`[...document.querySelectorAll('#recent-reports + .table-wrap tbody tr')][1].querySelector('a[href*="files/"]:not([target])').href`));
    expect(again.size === pdf.size && again.head.startsWith('%PDF'), 'downloading it again gives the same file');
    const all = await fetchInfo(b, await b.eval(`document.querySelector('.page-head a.btn-primary').href`));
    expect(all.type === 'application/pdf', 'the whole month downloads as one PDF');
    await t.shoot('m6-reports-with-files', '/reports');
  },

  'printing a report leaves out the menu, filters and buttons and keeps the figures': async (t) => {
    const b = t.browser;
    await b.goto(`${t.base}/reports/billing?view=revenue&from=${monthStart()}&to=${today()}`);
    await b.send('Emulation.setEmulatedMedia', { media: 'print' });
    const vis = await b.eval(`(() => { const shown = (s) => { const e = document.querySelector(s); return !!e && getComputedStyle(e).display !== 'none'; };
      return { sidebar: shown('.sidebar'), filters: shown('form.filters'), actions: shown('.report-actions'), back: shown('a.back'), head: shown('.report-print-head'), metrics: shown('.metrics'), table: shown('.report-section table') }; })()`);
    await b.screenshot(join(t.shots, 'm6-billing-report-print.png'));
    await b.send('Emulation.setEmulatedMedia', { media: '' });
    expect(!vis.sidebar && !vis.filters && !vis.actions && !vis.back, `hidden in print: ${JSON.stringify(vis)}`);
    expect(vis.head && vis.metrics && vis.table, `shown in print: ${JSON.stringify(vis)}`);
  },

  'report pages fit a phone and keep one primary button': async (t) => {
    const b = t.browser;
    const paths = ['/reports', '/reports/medical-records', '/reports/appointments?view=summary', '/reports/billing?view=receivables', '/reports/inventory'];
    for (const w of [390, 1440]) {
      await b.viewport(w, w < 600 ? 844 : 900);
      for (const p of paths) {
        await b.goto(t.base + p);
        expect((await b.overflowX()) <= 1, `${p} scrolls sideways at ${w}px`);
        const n = await b.eval(`[...document.querySelectorAll('.btn-primary')].filter(e => e.offsetParent !== null).length`);
        expect(n === 1, `${p} has ${n} primary buttons at ${w}px`);
        const unlabeled = await b.eval(`[...document.querySelectorAll('a.btn, button.btn')].filter(e => e.checkVisibility({ visibilityProperty: true }) && e.textContent.trim() === '').length`);
        expect(unlabeled === 0, `${p}: every button has a text label`);
      }
    }
    await b.viewport(1440, 900);
    await t.shoot('m6-appointment-summary', '/reports/appointments?view=summary');
  },

  'owners cannot open reports': async (t) => {
    const b = t.browser;
    await t.login(t.seed.owner.email);
    for (const p of ['/reports', '/reports/billing', '/reports/billing/pdf']) {
      await b.goto(t.base + p);
      expectText(await b.bodyText(), 'You do not have access to this page.', p);
    }
    await t.logout();
  },
};
