// Minimal Chrome driver over the DevTools protocol. No packages: Node's built-in WebSocket and fetch.
import { spawn } from 'node:child_process';
import { mkdtempSync, writeFileSync, rmSync, existsSync, mkdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';

const CHROME_PATHS = [
  'C:/Program Files/Google/Chrome/Application/chrome.exe',
  'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe',
  'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
];

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

export async function launch({ port = 9333 } = {}) {
  const exe = CHROME_PATHS.find((p) => existsSync(p));
  if (!exe) throw new Error('Chrome not found');
  const profile = mkdtempSync(join(tmpdir(), 'paws-e2e-'));
  const proc = spawn(exe, [
    '--headless=new', `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`,
    '--no-first-run', '--no-default-browser-check', '--disable-extensions', '--disable-gpu',
    '--hide-scrollbars', '--mute-audio', '--force-device-scale-factor=1', 'about:blank',
  ], { stdio: 'ignore' });
  let targets;
  for (let i = 0; i < 50; i++) {
    try { targets = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json(); if (targets.length) break; } catch { /* starting */ }
    await sleep(200);
  }
  const page = targets.find((t) => t.type === 'page');
  const browser = new Browser(proc, profile);
  await browser.connect(page.webSocketDebuggerUrl);
  return browser;
}

class Browser {
  constructor(proc, profile) {
    this.proc = proc; this.profile = profile; this.id = 0; this.pending = new Map();
    this.listeners = []; this.problems = []; this.dialogs = [];
  }

  connect(wsUrl) {
    return new Promise((resolve, reject) => {
      this.ws = new WebSocket(wsUrl);
      this.ws.onopen = async () => {
        await this.send('Page.enable'); await this.send('Runtime.enable'); await this.send('Network.enable');
        await this.send('Log.enable');
        resolve();
      };
      this.ws.onerror = reject;
      this.ws.onmessage = (ev) => {
        const msg = JSON.parse(ev.data);
        if (msg.id && this.pending.has(msg.id)) {
          const { resolve: ok, reject: bad } = this.pending.get(msg.id);
          this.pending.delete(msg.id);
          msg.error ? bad(new Error(msg.error.message)) : ok(msg.result);
          return;
        }
        this.onEvent(msg);
      };
    });
  }

  onEvent(msg) {
    if (msg.method === 'Runtime.exceptionThrown') this.problems.push('JS error: ' + (msg.params.exceptionDetails.exception?.description || msg.params.exceptionDetails.text));
    if (msg.method === 'Runtime.consoleAPICalled' && ['error', 'warning'].includes(msg.params.type)) this.problems.push('console ' + msg.params.type + ': ' + msg.params.args.map((a) => a.value ?? a.description).join(' '));
    if (msg.method === 'Log.entryAdded' && msg.params.entry.level === 'error') {
      const t = msg.params.entry.text || '';
      // Expected 4xx pages (validation 422, access 403) are part of the tests; other errors are not.
      if (!/status of (403|404|422)/.test(t)) this.problems.push('browser: ' + t);
    }
    if (msg.method === 'Page.javascriptDialogOpening') {
      this.dialogs.push(msg.params.message);
      this.send('Page.handleJavaScriptDialog', { accept: false });
    }
    for (const l of this.listeners) l(msg);
  }

  send(method, params = {}) {
    const id = ++this.id;
    this.ws.send(JSON.stringify({ id, method, params }));
    return new Promise((resolve, reject) => this.pending.set(id, { resolve, reject }));
  }

  waitFor(method, timeout = 10000) {
    return new Promise((resolve, reject) => {
      const timer = setTimeout(() => { this.listeners = this.listeners.filter((l) => l !== fn); reject(new Error('timeout waiting for ' + method)); }, timeout);
      const fn = (msg) => { if (msg.method === method) { clearTimeout(timer); this.listeners = this.listeners.filter((l) => l !== fn); resolve(msg.params); } };
      this.listeners.push(fn);
    });
  }

  async viewport(width, height = 900, mobile = width < 600) {
    await this.send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
  }

  async goto(url) {
    const loaded = this.waitFor('Page.loadEventFired');
    await this.send('Page.navigate', { url });
    await loaded;
    await sleep(80);
  }

  async eval(expression) {
    const r = await this.send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (r.exceptionDetails) throw new Error('eval failed: ' + (r.exceptionDetails.exception?.description || r.exceptionDetails.text));
    return r.result.value;
  }

  async exists(sel) { return this.eval(`!!document.querySelector(${JSON.stringify(sel)})`); }
  async text(sel) { return this.eval(`(document.querySelector(${JSON.stringify(sel)})||{}).innerText||''`); }
  async value(sel) { return this.eval(`(document.querySelector(${JSON.stringify(sel)})||{}).value`); }
  async url() { return this.eval('location.href'); }
  async title() { return this.eval('document.title'); }
  async bodyText() { return this.eval('document.body.innerText'); }

  /** Type into a field like a user: focus, set value, fire input and change. */
  async fill(sel, value) {
    const ok = await this.eval(`(() => { const el = document.querySelector(${JSON.stringify(sel)}); if (!el) return false;
      el.focus(); el.value = ${JSON.stringify(String(value))};
      el.dispatchEvent(new Event('input', {bubbles: true})); el.dispatchEvent(new Event('change', {bubbles: true})); return true; })()`);
    if (!ok) throw new Error('fill: no element ' + sel);
  }

  async select(sel, value) { return this.fill(sel, value); }

  async blur(sel) {
    await this.eval(`(() => { const el = document.querySelector(${JSON.stringify(sel)}); el.dispatchEvent(new Event('blur')); el.blur(); })()`);
  }

  async check(sel, on = true) {
    await this.eval(`(() => { const el = document.querySelector(${JSON.stringify(sel)}); if (el.checked !== ${on}) el.click(); })()`);
  }

  /** Click with a real mouse event at the element's centre (so hit-testing and overlays count). */
  async click(sel, { navigates = false } = {}) {
    const box = await this.eval(`(() => { const el = document.querySelector(${JSON.stringify(sel)}); if (!el) return null;
      el.scrollIntoView({block: 'center'}); const r = el.getBoundingClientRect(); return {x: r.x + r.width / 2, y: r.y + r.height / 2}; })()`);
    if (!box) throw new Error('click: no element ' + sel);
    const loaded = navigates ? this.waitFor('Page.loadEventFired') : null;
    for (const type of ['mouseMoved', 'mousePressed', 'mouseReleased']) {
      await this.send('Input.dispatchMouseEvent', { type, x: box.x, y: box.y, button: 'left', clickCount: 1 });
    }
    if (loaded) { await loaded; await sleep(80); } else { await sleep(120); }
  }

  /** Click the first button or link whose visible text includes `label`. */
  async clickText(label, opts = {}, scope = 'button, a') {
    const sel = await this.eval(`(() => { const els = [...document.querySelectorAll(${JSON.stringify(scope)})].filter(e => e.offsetParent !== null && e.innerText.trim().includes(${JSON.stringify(label)}));
      if (!els.length) return null; els[0].setAttribute('data-e2e-click', '1'); return '[data-e2e-click="1"]'; })()`);
    if (!sel) throw new Error('clickText: nothing visible with text ' + label);
    await this.click(sel, opts);
    await this.eval(`document.querySelectorAll('[data-e2e-click]').forEach(e => e.removeAttribute('data-e2e-click'))`);
  }

  async press(key) {
    await this.send('Input.dispatchKeyEvent', { type: 'keyDown', key });
    await this.send('Input.dispatchKeyEvent', { type: 'keyUp', key });
    await sleep(60);
  }

  async uploadFile(sel, path) {
    const { root } = await this.send('DOM.getDocument');
    const { nodeId } = await this.send('DOM.querySelector', { nodeId: root.nodeId, selector: sel });
    await this.send('DOM.setFileInputFiles', { nodeId, files: [path] });
    await this.eval(`document.querySelector(${JSON.stringify(sel)}).dispatchEvent(new Event('change', {bubbles: true}))`);
  }

  /** Width of content that sticks out past the viewport (0 = no sideways scrolling). */
  async overflowX() {
    return this.eval('Math.max(0, document.documentElement.scrollWidth - window.innerWidth)');
  }

  async screenshot(path, { fullPage = true } = {}) {
    mkdirSync(dirname(path), { recursive: true });
    let clip;
    // Start from the top and let layout transitions (the phone menu drawer) finish first.
    await this.eval('window.scrollTo(0, 0)');
    await sleep(350);
    // In a full-page capture a sticky bar would be drawn mid-page; show it in its place at the end instead.
    if (fullPage) await this.eval('document.querySelectorAll(".sticky-mobile").forEach(el => { el.style.setProperty("position", "static", "important"); el.style.setProperty("margin-bottom", "0", "important"); })');
    if (fullPage) {
      const { contentSize } = await this.send('Page.getLayoutMetrics');
      clip = { x: 0, y: 0, width: Math.ceil(contentSize.width), height: Math.min(Math.ceil(contentSize.height), 6000), scale: 1 };
    }
    const { data } = await this.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: fullPage, ...(clip ? { clip } : {}) });
    writeFileSync(path, Buffer.from(data, 'base64'));
    if (fullPage) await this.eval('document.querySelectorAll(".sticky-mobile").forEach(el => { el.style.removeProperty("position"); el.style.removeProperty("margin-bottom"); })');
  }

  takeProblems() { const p = this.problems; this.problems = []; return p; }

  async close() {
    try { await this.send('Browser.close'); } catch { /* already closing */ }
    await sleep(300);
    try { this.proc.kill(); } catch { /* gone */ }
    try { rmSync(this.profile, { recursive: true, force: true }); } catch { /* locked; temp folder */ }
  }
}
