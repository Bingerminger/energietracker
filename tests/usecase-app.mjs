// =====================================================================
// v3.14.0 (Onboarding O5) — Werkzeug der Szenario-Tests U1–U10 (tests/usecase-u*.test.mjs).
//
// Ein Szenario läuft wie ein Nutzer: ein echter Server mit leerem Datenordner (router.php, eigener Port), die echte
// App (public/js/app.js) in JSDOM, und jede „Seite“ ist ein frischer Start der App. Was nach einem Neuladen kommt
// (Beispielhaushalt geladen, verlassen, neu angefangen, Sicherung eingespielt: alle enden in location.reload()),
// sieht der Test so, wie es der Browser zeigt: neuer Startbildschirm, Banner, Kopf-Hinweis.
//
// Frische App je Seite: ES-Module sind je Prozess gemerkt. Ein Hook (registerHooks) gibt jedem Modul unter
// public/js die Nummer der Seite (`?gen=N`) seines Importeurs weiter; `app.js?gen=N` lädt so einen ganzen neuen
// Modulgraphen (Zwischenspeicher, Kopf-Hinweis, Router). localStorage und sessionStorage gehen mit, wie im Browser
// (Meldungen nach dem Neuladen, gemerkte Wahl).
//
// Neuladen erkennen: JSDOM kann nicht navigieren und meldet location.reload() als „Not implemented: navigation“ an
// seine Konsole; app.expectReload() wartet darauf und startet die nächste Seite an derselben Adresse.
//
// Personen: startServer({ proxy: true }) startet den Server mit Anmeldung über einen vertrauenswürdigen Proxy
// (ET_AUTH=proxy, Kopfzeile X-Et-Test-User von 127.0.0.1). Die erste Person wird Verwalterin, jede weitere Mitglied;
// openApp(srv, hash, { person }) schickt die Kopfzeile bei jeder Anfrage der App mit.
//
// Ports: frei vom System, oder mit ET_USECASE_PORT_BASE (und ET_USECASE_PORT_SPAN, Standard 20) aus diesem Bereich.
// Datum: Tests rechnen relativ zu heute mit Abstand (mindestens zwei Tage), Server und Test können in
// verschiedenen Zeitzonen laufen.
// =====================================================================
import { registerHooks, createRequire } from 'node:module';
import { spawn } from 'node:child_process';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { guardServer } from './server-guard.mjs';   // v3.15.0 — Server endet mit der Suite

registerHooks({
  resolve(specifier, context, nextResolve) {
    const r = nextResolve(specifier, context);
    const m = context.parentURL && /[?&]gen=(\d+)/.exec(context.parentURL);
    if (m && r.url?.startsWith('file://') && r.url.includes('/public/js/') && !r.url.includes('?')) return { ...r, url: `${r.url}?gen=${m[1]}` };
    return r;
  },
});

const require = createRequire(import.meta.url);
const { JSDOM, VirtualConsole } = require('jsdom');
export const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
export const sleep = (ms) => new Promise(r => setTimeout(r, ms));
export const txt = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
const realFetch = globalThis.fetch;
const PERSON_HEADER = 'X-Et-Test-User';

// ── Zählung ──────────────────────────────────────────────────────────
let pass = 0, fail = 0;
export function t(name, ok, info = '') {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
  return !!ok;
}
const started = Date.now();
/** Am Ende jeder Suite: Zusammenfassung (render-tests.sh liest „bestanden“) und Exit. */
export function finish(suite) {
  for (const s of servers) s.stop();
  console.log(`\n${suite}: ${pass} bestanden, ${fail} fehlgeschlagen (${((Date.now() - started) / 1000).toFixed(1)} s)`);
  process.exit(fail ? 1 : 0);
}
process.on('unhandledRejection', (e) => { console.log('  (unbehandelt)', e?.message || e); });

/** Ein Szenario: Fehler (Ausnahme, Zeitgrenze) zählen als ✗ mit Stapel, die Suite läuft weiter. */
export async function scenario(name, fn) {
  console.log(`\n${name}`);
  const t0 = Date.now();
  try { await fn(); }
  catch (e) { t(`${name}: durchgelaufen`, false, e?.stack || e?.message || String(e)); }
  finally { current?.close(); current = null; }
  console.log(`  (${((Date.now() - t0) / 1000).toFixed(1)} s)`);
}

// ── Server ───────────────────────────────────────────────────────────
const servers = [];
const portFree = (port) => new Promise(res => {
  const s = createServer();
  s.once('error', () => res(false));
  s.listen(port, '127.0.0.1', () => s.close(() => res(true)));
});
async function pickPort() {
  const base = Number(process.env.ET_USECASE_PORT_BASE) || 0;
  if (base) {
    const span = Number(process.env.ET_USECASE_PORT_SPAN) || 20;
    const off = Math.floor(Math.random() * span);
    for (let i = 0; i < span; i++) { const p = base + (off + i) % span; if (await portFree(p)) return p; }
    throw new Error(`kein freier Port in ${base}–${base + span - 1}`);
  }
  return new Promise((res, rej) => { const s = createServer(); s.once('error', rej); s.listen(0, '127.0.0.1', () => { const { port } = s.address(); s.close(() => res(port)); }); });
}

/**
 * Server mit leerem Datenordner; der erste Aufruf (mit Sprache) legt die Installation an wie beim Erststart.
 * @param {{proxy?: boolean, lang?: string, admin?: string}} [o]
 */
/**
 * v3.14.0 (O6) — `ingress`: wie in der App für Home Assistant; der Server vertraut 127.0.0.1 (wie dem Supervisor), und die
 * Seite kommt mit `X-Ingress-Path` (index.php setzt dann `<meta name="et-ingress-host">`).
 */
export async function startServer({ proxy = false, lang = 'de', admin = 'Verwalterin', ingress = false, ini = {} } = {}) {
  for (let attempt = 0; attempt < 3; attempt++) {
    const dataDir = mkdtempSync(join(tmpdir(), 'et-usecase-'));
    const port = await pickPort();
    const env = { ...process.env, ET_DATA_DIR: dataDir, ET_LOG_DEST: 'null', ET_WEATHER: 'off', ET_MARKET_PRICES: 'off' };   // v3.15.0 (b4c)
    if (proxy) Object.assign(env, { ET_AUTH: 'proxy', ET_TRUSTED_PROXIES: '127.0.0.1', ET_PROXY_USER_HEADER: PERSON_HEADER });
    if (ingress) env.ET_TRUSTED_PROXIES = '127.0.0.1';
    // v3.15.0 (Paket res) — `ini`: PHP-Werte des Servers (`-d`), etwa eine kleine post_max_size
    const php = Object.entries(ini).flatMap(([k, v]) => ['-d', `${k}=${v}`]);
    const proc = spawn('php', [...php, '-S', `127.0.0.1:${port}`, 'router.php'], { cwd: ROOT, env, stdio: 'ignore' });
    guardServer(proc);
    const base = `http://127.0.0.1:${port}/`;
    let up = false;
    for (let i = 0; i < 100 && !up && proc.exitCode === null; i++) { try { up = (await realFetch(base + 'api/health')).ok; } catch { await sleep(100); } }
    if (!up) { proc.kill(); rmSync(dataDir, { recursive: true, force: true }); continue; }
    const srv = {
      base, port, dataDir, proxy, admin, lang,
      pageHeaders: ingress ? { 'X-Ingress-Path': '/api/hassio_ingress/usecase' } : {},
      /**
       * API wie ein Skript; `as` = Person (nur mit Proxy), `origin: false` wie ein Dienst ohne Browser (Home Assistant),
       * `headers` dazu (etwa Authorization). Antwort `data`, sonst Fehler mit status/code; `raw` liefert {status, json}.
       */
      async api(method, path, body, { as = admin, raw = false, origin = true, headers: extra = {} } = {}) {
        const headers = { 'Accept-Language': lang, 'X-ET-Language': lang, ...(origin ? { Origin: base.replace(/\/$/, '') } : {}), ...extra };
        if (body !== undefined) headers['Content-Type'] = 'application/json';
        if (proxy && as) headers[PERSON_HEADER] = as;
        const r = await realFetch(base + path.replace(/^\//, ''), { method, headers, body: body === undefined ? undefined : JSON.stringify(body) });
        const j = await r.json().catch(() => null);
        if (raw) return { status: r.status, json: j };
        if (!r.ok) { const e = new Error(`${method} ${path}: ${r.status} ${JSON.stringify(j).slice(0, 300)}`); e.status = r.status; e.code = j?.code; throw e; }
        return j?.data ?? j;
      },
      /** settings.json direkt (nur wo die Oberfläche nichts beiträgt, etwa ein Vorlauf). */
      patchSettingsFile(patch) {
        const f = join(dataDir, 'settings.json');
        writeFileSync(f, JSON.stringify({ ...JSON.parse(readFileSync(f, 'utf8')), ...patch }));
      },
      stop() { try { proc.kill(); } catch { /* schon weg */ } rmSync(dataDir, { recursive: true, force: true }); },
    };
    servers.push(srv);
    await srv.api('GET', '/api/settings');
    return srv;
  }
  throw new Error('Testserver kam nicht hoch');
}

// ── Browser: eine Seite = ein frischer Start der App ──────────────────
let gen = 0;
let current = null;
const GLOBALS = ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'getComputedStyle', 'localStorage',
  'sessionStorage', 'MouseEvent', 'KeyboardEvent', 'requestAnimationFrame', 'MutationObserver'];

/**
 * Die App öffnen (Neuladen = neue Seite). `from`: die Seite davor (Speicher geht mit, sie wird geschlossen).
 * @returns {Promise<App>}
 */
export async function openApp(srv, hash = '#/', { person = srv.admin, from = null, url = null } = {}) {
  const prev = from || current;
  if (prev) { await prev.settle().catch(() => {}); }
  const app = new App(srv, person);
  await app.boot(url || (srv.base + hash), prev);
  return app;
}

class App {
  constructor(srv, person) { this.srv = srv; this.person = person; this.reloads = 0; this.errors = []; this.inflight = 0; this.closed = false; }

  async boot(url, prev) {
    this.gen = ++gen;
    const vc = new VirtualConsole();
    vc.on('jsdomError', (e) => {
      if (/navigation/i.test(e?.message || '')) { this.reloads++; return; }
      this.errors.push(`jsdom: ${e?.message}`);
    });
    const html = await (await realFetch(this.srv.base, { headers: this.srv.pageHeaders || {} })).text();
    const dom = new JSDOM(html, { url, pretendToBeVisual: true, virtualConsole: vc });
    const w = this.w = dom.window;
    if (prev?.w) {
      for (const s of ['localStorage', 'sessionStorage']) {
        try { for (let i = 0; i < prev.w[s].length; i++) { const k = prev.w[s].key(i); w[s].setItem(k, prev.w[s].getItem(k)); } } catch { /* leer */ }
      }
      prev.close();
    }
    current = this;
    for (const k of GLOBALS) {
      try { global[k] = w[k]; } catch { Object.defineProperty(global, k, { value: w[k], configurable: true, writable: true }); }
    }
    Object.defineProperty(global, 'navigator', { value: w.navigator, configurable: true, writable: true });
    const self = this;
    const browserFetch = async (input, init = {}) => {
      if (typeof input === 'string' && !/^https?:\/\//i.test(input)) input = new URL(input, w.location.href).href;
      const headers = new Headers(init.headers || {});
      const method = (init.method || 'GET').toUpperCase();
      // wie ein Browser: Anfragen derselben Seite tragen bei Schreibwegen ihren Ursprung
      if (method !== 'GET' && method !== 'HEAD' && !headers.has('Origin')) headers.set('Origin', self.srv.base.replace(/\/$/, ''));
      if (self.srv.proxy && self.person) headers.set(PERSON_HEADER, self.person);
      self.inflight++;
      try {
        const r = await realFetch(input, { ...init, headers });
        const buf = await r.arrayBuffer();
        const empty = [101, 204, 205, 304].includes(r.status) || method === 'HEAD';
        return new Response(empty ? null : buf, { status: r.status, statusText: r.statusText, headers: r.headers });
      } finally { self.inflight--; }
    };
    w.fetch = browserFetch; global.fetch = browserFetch;
    w.matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
    w.scrollTo = () => {};
    w.HTMLElement.prototype.scrollIntoView = function () {};
    const Chart = function (canvas, config) { return { canvas, config, destroy() {}, update() {}, resize() {}, data: config?.data, options: config?.options }; };
    Chart.defaults = { color: '', borderColor: '', font: { family: '', size: 12 }, plugins: { legend: { labels: {} }, tooltip: {} }, scale: { grid: {}, ticks: {} } };
    Chart.register = () => {};
    w.Chart = Chart; global.Chart = Chart;
    await import(pathToFileURL(join(ROOT, 'public/js/app.js')).href + `?gen=${this.gen}`);
    await this.settle();
    await sleep(150);
    await this.settle();
  }

  close() { if (this.closed) return; this.closed = true; try { this.w.close(); } catch { /* schon zu */ } }

  /** Ein Modul dieser Seite (derselbe Modulgraph wie die App). */
  module(p) { return import(pathToFileURL(join(ROOT, 'public/js', p)).href + `?gen=${this.gen}`); }

  get document() { return this.w.document; }
  get hash() { return this.w.location.hash; }
  view() { return this.w.document.getElementById('view'); }
  modal() { const all = this.w.document.querySelectorAll('#modal-root .modal'); return all[all.length - 1] || null; }
  $(sel, root = this.w.document) { return root.querySelector(sel); }
  $$(sel, root = this.w.document) { return [...root.querySelectorAll(sel)]; }
  /** im obersten Dialog */
  q(sel) { return this.modal()?.querySelector(sel) || null; }

  /** warten, bis keine Anfrage mehr läuft und die Ansicht steht */
  async settle() {
    for (let i = 0; i < 300; i++) {
      await sleep(25);
      if (this.inflight === 0 && !this.w.document.querySelector('#view .loading')) { await sleep(100); if (this.inflight === 0) return; }
    }
  }
  /** bis fn() etwas liefert (höchstens ms) */
  async until(fn, ms = 6000) {
    const end = Date.now() + ms;
    let v;
    while (Date.now() < end) { try { v = await fn(); } catch { v = null; } if (v) return v; await sleep(30); }
    if (process.env.ET_USECASE_DEBUG) console.log(`  (Zeitgrenze ${ms} ms) ${new Error().stack.split('\n')[2]?.trim()}`);
    return v;
  }
  async go(hash) { this.w.location.hash = hash; await this.settle(); await sleep(60); await this.settle(); }
  /** klicken (Element oder Wähler, sonst Fehler mit dem Wähler) */
  async click(target, root) {
    const el = typeof target === 'string' ? (root || this.w.document).querySelector(target) : target;
    if (!el) throw new Error(`nicht gefunden: ${target}`);
    el.click();
    await sleep(30);
    await this.settle();
    return el;
  }
  /** Text eintippen (input und change, wie ein Mensch, der danach weitergeht) */
  type(target, value, root) {
    const el = typeof target === 'string' ? (root || this.w.document).querySelector(target) : target;
    if (!el) throw new Error(`nicht gefunden: ${target}`);
    el.value = value;
    el.dispatchEvent(new this.w.Event('input', { bubbles: true }));
    el.dispatchEvent(new this.w.Event('change', { bubbles: true }));
    return el;
  }
  /**
   * Datei in ein <input type="file"> legen (JSDOM hat keinen Dateidialog). Eine Datei von Node, nicht von JSDOM: Die App
   * liest sie (text()) oder schickt sie mit fetch (Posteingang), und fetch ist hier das von Node.
   */
  async pickFile(target, name, content, type = 'application/json') {
    const el = typeof target === 'string' ? this.w.document.querySelector(target) : target;
    if (!el) throw new Error(`nicht gefunden: ${target}`);
    const file = new File([content], name, { type });
    Object.defineProperty(el, 'files', { value: [file], configurable: true });
    el.dispatchEvent(new this.w.Event('change', { bubbles: true }));
    await sleep(50); await this.settle();
  }
  /**
   * Formularfelder über ihren Namen (form.quantity): Browser können das, JSDOM nicht. Vor dem Speichern eines
   * Formulars, das so liest (etwa „Neue Lieferung“), einmal aufrufen.
   */
  formNames(target) {
    const form = typeof target === 'string' ? this.w.document.querySelector(target) : target;
    if (!form) throw new Error(`nicht gefunden: ${target}`);
    for (const el of form.elements) if (el.name && !(el.name in form)) Object.defineProperty(form, el.name, { value: el, configurable: true });
    return form;
  }
  /** neu laden (wie F5): eine neue Seite an derselben Adresse */
  reload() { return openApp(this.srv, null, { person: this.person, from: this, url: this.w.location.href }); }
  /** auf location.reload() der App warten, dann die neue Seite */
  async expectReload(ms = 8000) {
    const ok = await this.until(() => this.reloads > 0, ms);
    if (!ok) throw new Error(`die App lädt nicht neu (Adresse ${this.w.location.hash})`);
    return this.reload();
  }
  /**
   * Hauszustand oben (bis O7b der Kopf-Hinweis „Einrichtung n von m“): sein Text, etwa „Einrichtung 3 von 7“ (null = keiner).
   * v3.14.0 (O7b) — in jedem Zustand der sichtbare Text („Neu“, „Beispiel“, „Eingerichtet“, „Wieder in Betrieb …“), damit
   * ein anderer Zustand als erwartet mit seinem Namen scheitert.
   */
  chip() {
    const el = this.w.document.getElementById('household-state');
    return el && !el.hidden ? txt(el.querySelector('[data-role="hs-text"]')) || null : null;
  }
  /** Status je Punkt der Liste in root, als „id:art=status“ */
  steps(root) {
    return this.$$('[data-step][data-status]', root || this.w.document).map(li => `${li.dataset.step}${li.dataset.utility ? ':' + li.dataset.utility : ''}=${li.dataset.status}`);
  }
  step(root, id, utility = null) {
    return (root || this.w.document).querySelector(`[data-step="${id}"]${utility ? `[data-utility="${utility}"]` : ''}`);
  }
}

// ── Daten relativ zu heute ────────────────────────────────────────────
/** Datum vor n Tagen (YYYY-MM-DD, lokal) */
export function daysAgo(n) {
  const d = new Date(Date.now() - n * 86400000);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

// ── Einrichtungsassistent wie ein Nutzer ──────────────────────────────
/** v3.14.0 (O6) — der offene Assistent: der Schritt (`region`, `home`, …) oder der Bildschirm (`existing`), sonst null. */
export function wizardAt(app) {
  return app.$('#modal-root [data-role="setup-body"]')?.dataset.step || null;
}

/**
 * Vom offenen Assistenten (neues Haus: Station „Sprache“; eingerichtetes Haus: „Du hast schon Daten“ → „Weiter mit
 * deinen Daten“, Ergänzen) bis zum Schluss: die Antworten anklicken, zwischendurch festhalten, was der Assistent zeigt,
 * und mit dem letzten Knopf abschließen.
 * v3.14.0 (O6) — neue Reihenfolge: Sprache → Mein Zuhause (Wie wohnst du?, Womit?) → Ansehen oder einrichten (nur neu:
 * „Mein Haus einrichten“) → Daten (nur neu: „Hast du schon Daten?“; dann „Wie kommen neue Werte dazu?“) → Stufe → Fertig.
 * `values` wie bisher: `move` ist seitdem der einmalige Weg (Hast du schon Daten? → Umzug), `docs` beides (einmalig und
 * laufend Rechnungen), `hand`/`ha`/`later` laufend; `source` setzt den einmaligen Weg ausdrücklich.
 * @param {App} app
 * @param {{home: 'rent'|'flat'|'house', water?: boolean, heating: string, extras?: string[], tanks?: object,
 *          level?: string, values?: 'hand'|'docs'|'ha'|'move'|'later', source?: 'none'|'move'|'docs'}} a
 * @returns {Promise<{steps: string[], powerForced: boolean, levelSuggested: string|null, expertHint: boolean, summary: string, last: string}>}
 */
export async function runSetupWizard(app, a) {
  const seen = { steps: [], powerForced: false, levelSuggested: null, expertHint: false, summary: '', last: '', path: [] };
  const step = () => txt(app.q('[data-role="progress"]'));
  const next = async () => { seen.steps.push(step()); seen.path.push(wizardAt(app)); await app.click(app.q('[data-act="next"]')); };
  if (wizardAt(app) === 'existing') await app.click(app.q('[data-act="path-setup"]'));   // Ergänzen
  await next();                                                                    // Sprache
  await app.click(app.q(`input[name="setup-home"][value="${a.home}"]`));
  await next();                                                                    // Wie wohnst du?
  // v3.14.0 (Nacharbeit) — was „Womit?“ vorbelegt, bevor die Antworten etwas ändern (Strom, Wasser, Heizung, Außerdem)
  seen.prefill = {
    power: !!app.q('input[name="setup-power"]')?.checked, water: !!app.q('input[name="setup-water"]')?.checked,
    heating: app.q('input[name="setup-heating"]:checked')?.value || null,
    extras: app.$$('input[name="setup-extra"]').filter(x => x.checked).map(x => x.value),
  };
  // Wasser so, wie die Antwort lautet (beim erneuten Lauf ist es vorbelegt); ohne Angabe bleibt es, wie es steht
  const water = app.q('input[name="setup-water"]');
  if (a.water !== undefined && water && water.checked !== !!a.water) await app.click(water);
  await app.click(app.q(`input[name="setup-heating"][value="${a.heating}"]`));
  // v3.14.0 — Heizwärme: die freiwillige Unterfrage „Womit wird die Wärme erzeugt?“ (vorgewählt „Weiß ich nicht“)
  seen.heatSourceOffered = !!app.q('[data-role="heat-source"]');
  seen.heatSourceDefault = app.q('input[name="setup-heat-source"]:checked')?.value || null;
  if (a.heatSource) await app.click(app.q(`input[name="setup-heat-source"][value="${a.heatSource}"]`));
  for (const x of a.extras || []) { const el = app.q(`input[name="setup-extra"][value="${x}"]`); if (!el?.checked) await app.click(el); }
  for (const [u, tk] of Object.entries(a.tanks || {})) {
    app.type(app.q(`#setup-tank-capacity-${u}`), String(tk.capacity));
    app.type(app.q(`#setup-tank-initial-${u}`), String(tk.initial));
  }
  const power = app.q('input[name="setup-power"]');
  seen.powerForced = !!power?.checked && !!power?.disabled;
  await next();                                                                    // Womit?
  if (wizardAt(app) === 'look') {                                                  // Ansehen oder einrichten (neues Haus)
    await app.click(app.q('input[name="setup-look"][value="setup"]'));
    await next();
  }
  const source = a.source || (a.values === 'move' ? 'move' : a.values === 'docs' ? 'docs' : 'none');
  if (wizardAt(app) === 'source') {                                                // Hast du schon Daten? (neues Haus)
    await app.click(app.q(`input[name="setup-source"][value="${source}"]`));
    await next();
  }
  const flow = a.values === 'move' || !a.values ? null : a.values;
  if (flow) await app.click(app.q(`input[name="setup-values"][value="${flow}"]`));
  seen.flowChecked = app.q('input[name="setup-values"]:checked')?.value || null;
  await next();                                                                    // Wie kommen neue Werte dazu?
  seen.levelSuggested = app.q('[data-role="level-suggested"]')?.closest('label')?.querySelector('input')?.value || null;
  seen.expertHint = !!app.q('[data-role="level-expert"]');
  seen.levelChecked = app.q('input[name="setup-level"]:checked')?.value || null;   // vorgewählt, bevor die Antwort klickt
  if (a.level) await app.click(app.q(`input[name="setup-level"][value="${a.level}"]`));
  await next();                                                                    // Stufe
  seen.summary = txt(app.q('[data-role="setup-summary-meters"]'));
  seen.consequences = txt(app.q('[data-role="setup-consequences"]'));
  seen.last = txt(app.q('[data-act="next"]'));
  seen.steps.push(step());
  seen.path.push(wizardAt(app));
  await app.click(app.q('[data-act="next"]'));                                     // Einrichten / Übernehmen
  // der Assistent schließt; ein Weg kann gleich den nächsten Dialog öffnen (Umzug, Auslesen)
  await app.until(() => !app.$('#modal-root [data-role="setup-body"]'));
  await app.settle();
  return seen;
}

/** Zähler je Art aus der Sammelabfrage (nur Arten mit Zählern). */
export async function metersByUtility(srv) {
  const ov = await srv.api('GET', '/api/meters-overview');
  return Object.fromEntries(ov.utilities.filter(u => u.meters.length).map(u => [u.utility, u.meters]));
}

/** Die Liste „Erste Schritte“ auf der Übersicht (Karte mit Daten, sonst im Willkommen). */
export async function overviewList(app) {
  await app.go('#/');
  return app.until(() => app.$('#view [data-role="onboarding"] [data-step]') && app.$('#view [data-role="onboarding"]'));
}
