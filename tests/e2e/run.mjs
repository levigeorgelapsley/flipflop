// End-to-end tests: real Chrome clicking through the app at http://localhost/paws-e2e.
//   node tests/e2e/run.mjs            all flows
//   node tests/e2e/run.mjs m2         only flows whose file name contains "m2"
// Screenshots for the report go to docs/screenshots/ at 390 px (phone) and 1440 px (desktop).
import { execFileSync, spawn } from 'node:child_process';
import { readdirSync, readFileSync, rmSync, existsSync } from 'node:fs';
import { createConnection } from 'node:net';
import { join, dirname } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { launch } from './cdp.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const root = join(here, '..', '..');
const PHP = process.env.PHP || 'C:/xampp/php/php.exe';
const filter = process.argv[2] || '';
const flowDir = process.env.FLOWS || 'flows';

// Fresh e2e database with the starting accounts the flows use.
const seed = JSON.parse(execFileSync(PHP, [join(here, 'seed.php')], { encoding: 'utf8', env: { ...process.env, PAWS_ENV: 'e2e' } }));

// The test SMTP sink catches the app's emails (tests/tools/smtp_sink.php); started here unless already running.
const mailDir = join(here, 'out', 'mail');
const portOpen = () => new Promise((res) => { const c = createConnection(2525, '127.0.0.1'); c.on('connect', () => { c.end(); res(true); }); c.on('error', () => res(false)); });
let sink = null;
if (!(await portOpen())) {
  sink = spawn(PHP, [join(here, '..', 'tools', 'smtp_sink.php')], { stdio: ['ignore', 'pipe', 'inherit'] });
  await new Promise((res) => sink.stdout.once('data', res));
}

const flows = readdirSync(join(here, flowDir)).filter((f) => f.endsWith('.mjs') && f.includes(filter)).sort();
const browser = await launch();
let pass = 0, fail = 0;
const failures = [];

const ctx = {
  base: 'http://localhost/paws-e2e',
  seed, browser, php: PHP, root,
  shots: process.env.SHOTS ? join(root, process.env.SHOTS) : join(root, 'docs', 'screenshots'),
  failShots: join(root, 'tests', 'e2e', 'out'),
  /** Run PHP against the e2e database (to check what was saved). */
  sql(query, params = []) {
    const out = execFileSync(PHP, [join(here, 'sql.php'), query, JSON.stringify(params)], { encoding: 'utf8', env: { ...process.env, PAWS_ENV: 'e2e' } });
    return JSON.parse(out);
  },
  async login(email, password = seed.password) {
    await browser.goto(this.base + '/login');
    if (!(await browser.exists('#f-email'))) { // already signed in: log out first
      await this.logout();
      await browser.goto(this.base + '/login');
    }
    await browser.fill('#f-email', email);
    await browser.fill('#f-password', password);
    await browser.click('button[type="submit"]', { navigates: true });
  },
  /** Emails the sink has received: [{to, subject, body}]. */
  mail() {
    if (!existsSync(mailDir)) return [];
    return readdirSync(mailDir).filter((f) => f.endsWith('.eml')).sort().map((f) => {
      const raw = readFileSync(join(mailDir, f), 'utf8');
      const [head, body = ''] = raw.split('\r\n\r\n');
      const to = (head.match(/^X-Sink-Rcpt: <?([^>\r\n]*)>?/m) || [])[1] || '';
      const subj = (head.match(/^Subject: =\?UTF-8\?B\?([^?]*)\?=/m) || [])[1] || '';
      return { to, subject: Buffer.from(subj, 'base64').toString('utf8'), body: Buffer.from(body.replace(/\s+/g, ''), 'base64').toString('utf8') };
    });
  },
  clearMail() { if (existsSync(mailDir)) for (const f of readdirSync(mailDir)) if (f.endsWith('.eml')) rmSync(join(mailDir, f)); },
  async logout() {
    await browser.eval(`(() => { const f = document.querySelector('form[action$="/logout"]'); if (f) f.submit(); })()`);
    await new Promise((r) => setTimeout(r, 400));
  },
  /** Full-page screenshots at phone and desktop width, checking for sideways scrolling at each. */
  async shoot(name, path = null, widths = [390, 1440]) {
    if (path) await browser.goto(this.base + path);
    for (const w of widths) {
      await browser.viewport(w, w < 600 ? 844 : w < 1300 ? 820 : 900);   // 1180 x 820: tablet landscape
      if (path) await browser.goto(this.base + path);
      const over = await browser.overflowX();
      if (over > 1) throw new Error(`${name}: page is ${over}px wider than the ${w}px screen`);
      await browser.screenshot(join(this.shots, `${name}-${w}.png`));
    }
    await browser.viewport(1440, 900);
  },
};

for (const file of flows) {
  const mod = await import(pathToFileURL(join(here, flowDir, file)).href);
  console.log('\n' + file);
  for (const [name, fn] of Object.entries(mod.default)) {
    await browser.viewport(1440, 900);
    browser.takeProblems();
    try {
      await fn(ctx);
      const problems = browser.takeProblems();
      if (browser.dialogs.length) problems.push('a browser pop-up opened: ' + browser.dialogs.splice(0).join(' | '));
      if (problems.length) throw new Error(problems.join('\n        '));
      pass++;
      console.log('  PASS  ' + name);
    } catch (e) {
      fail++;
      failures.push(`${file}: ${name}\n        ${e.message}`);
      console.log('  FAIL  ' + name + '\n        ' + e.message);
      try { await browser.screenshot(join(ctx.failShots, file.replace('.mjs', '') + '-' + name.replace(/[^a-z0-9]+/gi, '-').slice(0, 60) + '.png'), { fullPage: false }); } catch { /* ignore */ }
    }
  }
}
await browser.close();
if (sink) sink.kill();
console.log('\n' + '-'.repeat(60) + `\nPassed: ${pass}   Failed: ${fail}`);
for (const f of failures) console.log('  FAILED ' + f);
process.exit(fail ? 1 : 0);
