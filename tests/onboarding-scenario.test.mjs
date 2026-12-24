// =====================================================================
// v3.14.0 (Onboarding O3) — Erste Schritte mit dem echten Server und der echten App (app.js) in JSDOM.
//
//   node tests/onboarding-scenario.test.mjs
//
// Leeres Haus einrichten (Strom, Wasser, Pellets, wie der Assistent es abschließt), die Liste hakt
// sich ab (Übersicht, Hilfe), der Hauszustand oben zählt und zeigt „Eingerichtet“, Zähler samt Daten löschen,
// Beispielhaushalt laden → Banner auf jeder Seite → verlassen zum Stand davor (`?leave=1`),
// neu anfangen ganz leer (`?reset=1`). Die Regeln und Dialoge einzeln: tests/onboarding.test.mjs.
// Port: ET_ONBOARDING_PORT (sonst ein freier).
// =====================================================================
import { spawn } from 'node:child_process';
import { createRequire } from 'node:module';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { guardServer } from './server-guard.mjs';   // v3.15.0 — Server endet mit der Suite

const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const JS = (p) => pathToFileURL(join(ROOT, 'public/js', p)).href;

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
};
const sleep = (ms) => new Promise(r => setTimeout(r, ms));
process.on('unhandledRejection', () => {});
const realFetch = globalThis.fetch;

// ── Teil C: echter Server, echte App ─────────────────────────────────
const freePort = () => new Promise((res, rej) => {
  const s = createServer();
  s.once('error', rej);
  s.listen(0, '127.0.0.1', () => { const { port } = s.address(); s.close(() => res(port)); });
});
const dataDir = mkdtempSync(join(tmpdir(), 'et-onboarding-'));
const port = Number(process.env.ET_ONBOARDING_PORT) || await freePort();
const proc = spawn('php', ['-S', `127.0.0.1:${port}`, 'router.php'], {
  cwd: ROOT, env: { ...process.env, ET_DATA_DIR: dataDir, ET_LOG_DEST: 'null', ET_WEATHER: 'off' }, stdio: 'ignore',
});
guardServer(proc);
const BASE = `http://127.0.0.1:${port}/`;
const call = async (method, path, body) => {
  const r = await realFetch(BASE + path.replace(/^\//, ''), {
    method, headers: { 'Accept-Language': 'de', ...(body ? { 'Content-Type': 'application/json' } : {}) }, body: body ? JSON.stringify(body) : undefined,
  });
  const j = await r.json().catch(() => null);
  if (!r.ok) throw new Error(`${method} ${path}: ${r.status} ${JSON.stringify(j).slice(0, 200)}`);
  return j?.data ?? j;
};
try {
  let up = false;
  for (let i = 0; i < 100 && !up; i++) {
    try { up = (await realFetch(BASE + 'api/health')).ok; } catch { await sleep(100); }
  }
  t('Testserver läuft', up);
  // Erststart ohne Zähler (O1); der Startbildschirm des Assistenten (O2) ist hier übersprungen
  await call('GET', '/api/settings');
  const sFile = join(dataDir, 'settings.json');
  writeFileSync(sFile, JSON.stringify({ ...JSON.parse(readFileSync(sFile, 'utf8')), setup_pending: false, ui_level: 'beginner', weather_auto_fill: false, language: 'de',
    active_utilities: ['strom', 'wasser', 'pellets'] }));

  const html = await (await realFetch(BASE)).text();
  const app = new JSDOM(html, { url: BASE + '#/dashboard', pretendToBeVisual: true });
  const w = app.window;
  for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'getComputedStyle', 'localStorage', 'sessionStorage',
    'MouseEvent', 'KeyboardEvent', 'requestAnimationFrame', 'MutationObserver']) {
    try { global[k] = w[k]; } catch { Object.defineProperty(global, k, { value: w[k], configurable: true, writable: true }); }
  }
  Object.defineProperty(global, 'navigator', { value: w.navigator, configurable: true, writable: true });
  let inflight = 0;
  const browserFetch = async (input, init) => {
    if (typeof input === 'string' && !/^https?:\/\//i.test(input)) input = new URL(input, w.location.href).href;
    inflight++;
    try {
      const r = await realFetch(input, init);
      const buf = await r.arrayBuffer();
      const empty = [101, 204, 205, 304].includes(r.status) || (init?.method || 'GET').toUpperCase() === 'HEAD';
      return new Response(empty ? null : buf, { status: r.status, statusText: r.statusText, headers: r.headers });
    } finally { inflight--; }
  };
  w.fetch = browserFetch; global.fetch = browserFetch;
  w.matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
  w.scrollTo = () => {};
  w.HTMLElement.prototype.scrollIntoView = function () {};
  const Chart = function (canvas, config) { return { canvas, config, destroy() {}, update() {}, resize() {} }; };
  Chart.defaults = { color: '', borderColor: '', font: { family: '', size: 12 }, plugins: { legend: { labels: {} }, tooltip: {} }, scale: { grid: {}, ticks: {} } };
  Chart.register = () => {};
  w.Chart = Chart; global.Chart = Chart;
  const settle = async () => {
    for (let i = 0; i < 200; i++) {
      await sleep(30);
      if (inflight === 0 && !w.document.querySelector('#view .loading')) { await sleep(120); if (inflight === 0) return; }
    }
  };
  const view = () => w.document.getElementById('view');
  const go = async (hash) => { w.location.hash = hash; await settle(); };

  await import(JS('app.js'));
  await settle();
  await sleep(300); await settle();
  const welcome = view().querySelector('.dash-welcome');
  t('leeres Haus: Willkommen mit der Liste nach Stufen', !!welcome && !!welcome.querySelector('[data-role="setup"] [data-group="basics"] .setup-list'));
  const nextBtn = welcome?.querySelector('[data-role="welcome-next"]');
  // v3.14.0 (O6) — umbenannt (bis dahin „… zur Wahl der Arten“): die Arten sind hier gewählt (Strom, Wasser, Pellets), also
  // führt der Punkt zum ersten fehlenden Zähler; zur Wahl führt er nur ohne Wahl („Leer anfangen“ speichert keine Art,
  // tests/onboarding.test.mjs). Den Tank für Pellets führt sein eigener Punkt herbei, „Arten und Zähler“ nennt ihn nicht.
  t('gewählte Arten ohne Zähler: Hauptknopf „Als Nächstes: Verbrauchsarten und Zähler“ zum ersten Zähler', nextBtn?.textContent === 'Als Nächstes: Verbrauchsarten und Zähler'
    && nextBtn.getAttribute('href') === '#/household/meters?art=strom', `${nextBtn?.textContent} → ${nextBtn?.getAttribute('href')}`);
  const hh = welcome?.querySelector('[data-step="household"]')?.textContent?.replace(/\s+/g, ' ') || '';
  t('… der Punkt nennt die Arten ohne Zähler (ohne den Tank, den sein eigener Punkt anlegt)', hh.includes('Noch ohne Zähler: Strom und Wasser')
    && !hh.includes('Holzpellets'), hh);
  t('leeres Haus: „Beispielhaushalt ansehen“ für Verwalter', !!welcome?.querySelector('[data-action="demo"]'));
  t('leeres Haus: Punkte ohne Zähler können noch nicht beginnen (mit Grund)', welcome?.querySelector('[data-step="firstReading"][data-utility="strom"]')?.dataset.status === 'blocked'
    && !!welcome.querySelector('[data-step="firstReading"][data-utility="strom"] [data-role="reason"]'));
  // v3.14.0 (O7b) — der Hauszustand oben (bis dahin der Kopf-Hinweis): eingerichtet (Assistent übersprungen), Grundlagen offen
  const hsEl = () => w.document.getElementById('household-state');
  const hsText = () => hsEl()?.querySelector('[data-role="hs-text"]')?.textContent;
  t('Hauszustand: Einrichtung 0 von 7', hsEl()?.dataset.state === 'setup' && hsText() === 'Einrichtung 0 von 7', hsEl()?.textContent);

  // Einrichtung wie der Assistent (O2) sie abschließt — Strom, Wasser, Pellets mit Tank
  const setup = await call('POST', '/api/household/setup', { utilities: ['strom', 'wasser', 'pellets'], tanks: { pellets: { capacity: 5000, initial: 800 } } });
  t('U1: Einrichtung legt genau drei Zähler an', setup.created.length === 3, setup.created.map(m => m.utility).join());
  await sleep(4500);   // Mindestpause des Kopf-Hinweises
  await go('#/help');
  await go('#/dashboard');
  await sleep(300); await settle();
  const card = view().querySelector('[data-role="onboarding-card"]');
  t('mit Tank (Bestand zählt als Daten): Karte „Erste Schritte“ oben, bis die Grundlagen stehen', !!card && card.querySelector('[data-role="onb-progress"]')?.textContent === 'Einrichtung 1 von 7',
    card?.querySelector('[data-role="onb-progress"]')?.textContent);
  t('Karte: als Nächstes der erste Stand Strom', card?.querySelector('[data-status="next"]')?.dataset.step === 'firstReading' && card.querySelector('[data-status="next"]').dataset.utility === 'strom');
  t('Hauszustand: Einrichtung 1 von 7', hsText() === 'Einrichtung 1 von 7', hsEl()?.textContent);
  card?.querySelector('[data-act="onb-hide"]')?.click();
  await go('#/help'); await go('#/dashboard');
  t('Karte ausblenden: weg von der Übersicht (je Gerät), Hauszustand bleibt (leise, nur „1/7“)', !view().querySelector('[data-role="onboarding-card"]')
    && !!hsEl() && !hsEl().hidden && hsEl().classList.contains('hs--quiet') && hsEl().querySelector('[data-role="hs-short"]')?.textContent === '1/7');
  await go('#/help');
  view().querySelector('[data-act="onb-show"]')?.click();
  await go('#/dashboard');
  t('… in der Hilfe wieder einblenden', !!view().querySelector('[data-role="onboarding-card"]'));

  // Werte erfassen: je zwei Stände, eine Lieferung, Verträge — die Liste hakt sich selbst ab
  const meters = (await call('GET', '/api/meters-overview')).utilities;
  const idOf = (u) => meters.find(x => x.utility === u).meters[0].id;
  const today = new Date();
  const iso = (d) => d.toISOString().slice(0, 10);
  const ago = (n) => iso(new Date(today.getTime() - n * 86400000));
  for (const [u, a, b] of [['strom', 1000, 1100], ['wasser', 50, 53]]) {
    await call('POST', `/api/utility/${u}/readings`, { meter_id: idOf(u), date: ago(40), counter: a });
  }
  await go('#/help');
  const helpBasics = view().querySelector('[data-role="setup"] [data-group="basics"]');
  t('Hilfe: dieselbe Liste; erste Stände geschafft, zweiter Stand kann beginnen', helpBasics?.querySelector('[data-step="firstReading"][data-utility="strom"]')?.dataset.status === 'done'
    && helpBasics.querySelector('[data-step="secondReading"]')?.dataset.status !== 'blocked',
    [...(helpBasics?.querySelectorAll('[data-status]') || [])].map(li => `${li.dataset.step}:${li.dataset.utility || ''}:${li.dataset.status}`).join(' '));
  for (const [u, a, b] of [['strom', 1000, 1100], ['wasser', 50, 53]]) {
    await call('POST', `/api/utility/${u}/readings`, { meter_id: idOf(u), date: ago(5), counter: b });
  }
  await call('POST', '/api/utility/pellets/deliveries', { meter_id: idOf('pellets'), date: ago(20), quantity: 2000, total_eur: 700 });
  const contract = (u, extra = {}) => call('POST', `/api/utility/${u}/contracts`, { meter_id: idOf(u), provider: 'Testversorger', tariff_name: 'Test', start: ago(60), ...extra });
  await contract('strom', { working_prices: [{ from: ago(60), ct_per_kwh: 30 }], base_prices: [{ from: ago(60), eur_per_month: 10 }], advance_payments: [{ from: ago(60), amount_eur: 50 }] });
  await contract('wasser', { trinkwasser: { working_prices: [{ from: ago(60), ct_per_m3: 200 }], base_prices: [] }, schmutzwasser: { basis: 'trinkwasser', working_prices: [{ from: ago(60), ct_per_m3: 250 }] } });
  await go('#/zaehlerstaende');
  await sleep(4500);   // Mindestpause des Kopf-Hinweises
  await go('#/help');
  await sleep(300); await settle();
  // v3.14.0 (Tor) — der Tank beginnt heute, seine Lieferung liegt davor: noch keine Rate, „Tank und erste Lieferung“ wartet
  // auf den nächsten Peilstand und zählt wie geschafft
  t('Hilfe: Grundlagen stehen (Kasten), alle Punkte der Grundlagen geschafft (der Tank ohne Rate wartet)', !!view().querySelector('[data-role="basics-done"]')
    && [...view().querySelectorAll('[data-group="basics"] [data-status]')].every(li => li.dataset.status === 'done' || (li.dataset.step === 'delivery' && li.dataset.status === 'waiting')),
    [...view().querySelectorAll('[data-group="basics"] [data-status]')].map(li => `${li.dataset.step}:${li.dataset.status}`).join(' '));
  t('Hauszustand: Grundlagen stehen → „Eingerichtet“ mit Haken, keine Zahl mehr (leise, nie verschwunden)', hsEl()?.dataset.state === 'ready'
    && hsText() === 'Eingerichtet' && !!hsEl().querySelector('.hs-mark') && !hsEl().querySelector('[data-role="hs-short"]'), hsEl()?.textContent);
  // „Wo bin ich?“ aus der Karte des Hauszustands: die Prozesskarte der Hilfe (v3.14.0, O8) mit „Du bist hier“ an der Liste,
  // von dort springt „Zur Liste …“ zur Liste „Erste Schritte“ (auch nach dem Fokus des Routers)
  hsEl()?.click();
  await settle(); await sleep(100);
  const where = w.document.querySelector('#modal-root [data-act="hs-where"]');
  t('Karte des Hauszustands: „Wo bin ich?“ führt zur Prozesskarte der Hilfe', where?.getAttribute('href') === '#/help/map?at=ready', where?.getAttribute('href'));
  where?.click();
  w.location.hash = where?.getAttribute('href') || '#/help/map';
  await settle(); await sleep(150);
  // die Karte lädt ihre Module erst beim ersten Aufruf (Zeichner, Bilder): warten, bis sie steht
  for (let i = 0; i < 100 && !w.document.querySelector('[data-role="map-main-figure"]'); i++) await sleep(50);
  const mapHere = w.document.querySelector('[data-role="map-here"]');
  t('… „Du bist hier“ an der Liste „Erste Schritte“ (Zustand vom Server), die Karte des Hauszustands ist zu', mapHere?.dataset.state === 'ready'
    && !!w.document.querySelector('[data-role="map-main-figure"] [data-node="sub:U-L"] > rect.ill-here') && !w.document.querySelector('#modal-root .modal'), mapHere?.dataset.state);
  w.location.hash = w.document.querySelector('[data-role="map-to-list"]')?.getAttribute('href') || '#/help?section=setup';
  await settle(); await sleep(150);
  t('… die Hilfe hat den Fokus auf „Erste Schritte“, die Karte ist zu', w.document.activeElement?.id === 'help-setup' && !w.document.querySelector('#modal-root .modal'),
    w.document.activeElement?.id || w.document.activeElement?.tagName);

  // Zähler samt Daten löschen (Wasser hat Stände und einen Vertrag)
  await go('#/household/meters?art=wasser');
  const delBtn = view().querySelector(`[data-delete-meter="${idOf('wasser')}"]`);
  delBtn?.click();
  await settle(); await sleep(200);
  const dm = w.document.querySelector('#modal-root .modal');
  t('Zähler löschen: Dialog mit Anzahl je Art', !!dm && dm.querySelector('[data-role="mdel-counts"]')?.textContent.includes('2 Ablesungen') && dm.querySelector('[data-role="mdel-counts"]')?.textContent.includes('1 Vertrag'),
    dm?.querySelector('[data-role="mdel-counts"]')?.textContent);
  dm?.querySelector('[data-act="with-data"]')?.click();
  await settle(); await sleep(300);
  const after = (await call('GET', '/api/utility/wasser/meters'));
  const snaps = await call('GET', '/api/backup/snapshots');
  t('Zähler löschen: weg samt Daten, Sicherung „vor Löschen eines Zählers“ da', after.length === 0 && (await call('GET', '/api/utility/wasser/readings')).length === 0
    && snaps.some(s => s.reason === 'delete'), `${after.length} · ${snaps.map(s => s.reason).join(',')}`);

  // Beispielhaushalt laden → Banner auf jeder Seite → verlassen zum Stand davor
  await call('POST', '/api/demo/import', { force: true, persona: 'mieterin' });
  const st = await import(JS('state.js'));
  st.invalidateSettings();
  const { mountOrientation } = await import(JS('components/orientation.js'));
  await mountOrientation();
  await go('#/dashboard');
  const bar = w.document.getElementById('household-demo-bar');
  t('Beispielhaushalt: Banner mit Namen und „nicht deine Daten“', !!bar && bar.textContent.includes('Zur Miete') && bar.textContent.includes('nicht deine Daten'));
  t('Beispielhaushalt: Hauszustand „Beispiel“ mit Namen, eine Anzeige (kein Kennzeichen am Logo)', hsEl()?.dataset.state === 'demo'
    && hsEl().querySelector('[data-role="hs-sub"]')?.textContent === 'Zur Miete' && w.document.querySelectorAll('#household-state').length === 1
    && !w.document.querySelector('[data-role="household-demo-chip"]'), hsEl()?.textContent);
  await go('#/contracts');
  t('Beispielhaushalt: Banner bleibt beim Seitenwechsel', !!w.document.getElementById('household-demo-bar'));
  await go('#/settings/data?leave=1');
  await sleep(300); await settle();
  const lm = w.document.querySelector('#modal-root .modal');
  t('#/settings/data?leave=1 öffnet „Beispielhaushalt verlassen“', lm?.querySelector('.modal__title')?.textContent === 'Beispielhaushalt verlassen');
  t('Daten und Sicherung: Gefahrenbereich am Ende mit Neu anfangen', view().querySelector('.settings-grid > :last-child')?.id === 'reset-card');
  lm?.querySelector('[data-act="leave"]')?.click();
  await settle(); await sleep(500);
  const back = await call('GET', '/api/meters-overview');
  const left = await call('GET', '/api/settings');
  t('Verlassen → Stand davor: unsere Zähler (Strom, Pellets) wieder da, keine Markierung', !left.demo_household
    && back.utilities.find(x => x.utility === 'strom').meters[0]?.id === idOf('strom') && back.utilities.find(x => x.utility === 'pellets').meters.length === 1);

  // Neu anfangen ganz leer über #/settings/data?reset=1
  await go('#/settings/data?reset=1');
  await sleep(300); await settle();
  const rm = w.document.querySelector('#modal-root .modal');
  t('#/settings/data?reset=1 öffnet „Neu anfangen“', rm?.querySelector('.modal__title')?.textContent === 'Neu anfangen');
  const word = rm?.querySelector('[data-role="reset-word"]');
  if (word) { word.value = 'NEU'; word.dispatchEvent(new w.Event('input', { bubbles: true })); }
  rm?.querySelector('[data-act="reset"]')?.click();
  await settle(); await sleep(500);
  const emptied = await call('GET', '/api/meters-overview');
  const s2 = await call('GET', '/api/settings');
  t('Neu anfangen (ganz leer): keine Zähler, Einrichtung beginnt neu, Sicherung „vor Neu anfangen“',
    emptied.utilities.every(x => x.meters.length === 0) && s2.setup_pending === true && (await call('GET', '/api/backup/snapshots')).some(s => s.reason === 'reset'));

  // v3.14.0 (Tor) — U1 am ersten Tag mit Strom, Wasser, Heizöl und Pellets: alles, was heute geht, und die Grundlagen
  // stehen. Strom bekommt auf „Zählerstände“ den Stand von der letzten Rechnung mit (Verbrauch sofort), Wasser nur den von
  // heute (der zweite Stand wartet). „Heute“ ist der Tag des Servers (household_state.today, Zeitzone der Installation):
  // Mit ihm zählen Hauszustand und Liste; die Stände tragen ihn (Ablesedatum für alle), auch wenn dieser Prozess in einer
  // anderen Zeitzone läuft (CI in UTC, Gegenprobe mit TZ weit weg). Frühere Tage relativ zu ihm.
  const text = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
  const day0 = (await call('GET', '/api/settings')).household_state?.today;
  t('der Server nennt seinen Tag (household_state.today)', /^\d{4}-\d{2}-\d{2}$/.test(String(day0 || '')), String(day0));
  const dayAgo = (n) => new Date(Date.parse(`${day0}T12:00:00Z`) - n * 86400000).toISOString().slice(0, 10);
  await call('POST', '/api/household/setup', { utilities: ['strom', 'wasser', 'heizoel', 'pellets'],
    tanks: { heizoel: { capacity: 3000, initial: 1200 }, pellets: { capacity: 6000, initial: 2500 } } });
  await call('PATCH', '/api/settings', { setup_pending: false, ui_level: 'beginner' });
  const ov = (await call('GET', '/api/meters-overview')).utilities;
  const idU = (u) => ov.find(x => x.utility === u).meters[0].id;
  await go('#/help'); await go('#/zaehlerstaende');
  await sleep(200); await settle();
  const cardOf = (u) => view().querySelector(`.reading-card[data-utility="${u}"]`);
  t('Zählerstände: an jedem Zähler ohne Stand das freiwillige Feld „Stand von der letzten Rechnung“ mit Datum',
    ['strom', 'wasser'].every(u => cardOf(u)?.querySelector('[data-role="bill"] [data-role="bill-counter"]') && cardOf(u)?.querySelector('[data-role="bill-date"]'))
    && text(cardOf('strom')?.querySelector('[data-role="bill"] legend')) === 'Stand von der letzten Rechnung');
  const fill = (el, v) => { if (!el) return; el.value = v; el.dispatchEvent(new w.Event('input', { bubbles: true })); el.dispatchEvent(new w.Event('change', { bubbles: true })); };
  fill(view().querySelector('[data-role="global-date"]'), day0);
  const save = async () => {
    view().querySelector('[data-action="save-all"]')?.click();
    for (let i = 0; i < 40; i++) {
      await sleep(100);
      const ok = w.document.querySelector('#modal-root .modal [data-act="ok"], #modal-root .modal [data-act="confirm"]');
      if (ok) ok.click();
    }
    await settle();
  };
  fill(cardOf('strom')?.querySelector('[data-role="counter"]'), '12345');
  fill(cardOf('strom')?.querySelector('[data-role="bill-counter"]'), '9845');
  fill(cardOf('strom')?.querySelector('[data-role="bill-date"]'), day0);
  await save();
  const billErr = cardOf('strom')?.querySelector('[data-role="bill-error"]');
  t('… ein Stand von der Rechnung am selben Tag: Hinweis am Feld, nichts gespeichert',
    !!billErr && !billErr.hidden && text(billErr).startsWith('Der Stand von der Rechnung muss vor dem neuen Stand liegen')
    && (await call('GET', `/api/utility/strom/readings?meter_id=${idU('strom')}`)).length === 0, text(billErr));
  fill(cardOf('strom')?.querySelector('[data-role="bill-date"]'), dayAgo(365));
  fill(cardOf('wasser')?.querySelector('[data-role="counter"]'), '456');
  await save();
  const rs = await call('GET', `/api/utility/strom/readings?meter_id=${idU('strom')}`);
  t('… Strom mit dem Stand von der Rechnung: zwei Stände in einem Zug, das Feld ist danach weg',
    rs.length === 2 && rs[0].date === dayAgo(365) && Number(rs[0].counter) === 9845 && rs[1].date === day0 && !cardOf('strom')?.querySelector('[data-role="bill"]'),
    JSON.stringify(rs.map(x => [x.date, x.counter])));
  const kwh = ((await call('GET', '/api/utility/strom/consumption')).monthly_total || []).reduce((s, m) => s + (Number(m.kwh) || 0), 0);
  t('… und am ersten Tag Verbrauch: 12345 − 9845 = 2500 kWh', Math.abs(kwh - 2500) < 0.5, String(kwh));
  // „Rückgängig“ nimmt beide Stände von Strom zurück (und den von Wasser); danach wie vorher über die API
  const undo = [...w.document.querySelectorAll('#toast-stack .toast button')].find(b => /Rückgängig/.test(b.textContent));
  undo?.click();
  await sleep(600); await settle();
  t('… „Rückgängig“ nimmt auch den Stand von der Rechnung zurück', !!undo && (await call('GET', `/api/utility/strom/readings?meter_id=${idU('strom')}`)).length === 0
    && (await call('GET', `/api/utility/wasser/readings?meter_id=${idU('wasser')}`)).length === 0);
  await call('POST', '/api/utility/strom/readings', { meter_id: idU('strom'), date: day0, counter: 12345, previous: { date: dayAgo(365), counter: 9845 } });
  await call('POST', '/api/utility/wasser/readings', { meter_id: idU('wasser'), date: day0, counter: 456 });
  for (const [u, extra] of [['strom', { working_prices: [{ from: dayAgo(200), ct_per_kwh: 30 }], base_prices: [{ from: dayAgo(200), eur_per_month: 10 }] }],
    ['wasser', { trinkwasser: { working_prices: [{ from: dayAgo(200), ct_per_m3: 200 }], base_prices: [] } }]]) {
    await call('POST', `/api/utility/${u}/contracts`, { meter_id: idU(u), provider: 'Testversorger', tariff_name: 'Test', start: dayAgo(200), ...extra });
  }
  await call('POST', '/api/utility/heizoel/deliveries', { meter_id: idU('heizoel'), date: dayAgo(60), quantity: 1500, total_eur: 1500 });
  await call('POST', '/api/utility/pellets/deliveries', { meter_id: idU('pellets'), date: dayAgo(45), quantity: 3000, total_eur: 1100 });
  const hs1 = (await call('GET', '/api/settings')).household_state;
  t('U1 am ersten Tag: die Grundlagen stehen (8 von 8), der Hauszustand ist „Eingerichtet“', hs1.state === 'ready' && hs1.basics_done === 8 && hs1.basics_total === 8,
    JSON.stringify(hs1));
  st.invalidateSettings();
  await go('#/dashboard'); await go('#/help');
  await sleep(300); await settle();
  const wait = view().querySelector('[data-role="setup"] [data-step="secondReading"]');
  t('… in der Liste wartet nur noch der zweite Stand (Wasser): sagt, was von selbst kommt, mit eigener Erinnerung', wait?.dataset.status === 'waiting'
    && text(wait).includes('Das kommt von selbst') && !!wait.querySelector('[data-act="onb-remind"]')
    && [...view().querySelectorAll('[data-role="setup"] [data-group="basics"] [data-status]')].every(li => ['done', 'waiting'].includes(li.dataset.status)), text(wait));
  // ohne den Stand von der Rechnung (nur Stände von heute): noch kein Verbrauch, das Willkommen bleibt; die Grundlagen stehen,
  // also kein Hauptknopf „Ersten Zählerstand erfassen“ mehr
  // (nur Strom und Wasser eingeschaltet: Tanks liefern ab dem ersten Tag Monatszeilen, dann gäbe es kein Willkommen)
  const bill = (await call('GET', `/api/utility/strom/readings?meter_id=${idU('strom')}`)).find(x => x.date === dayAgo(365));
  await call('DELETE', `/api/utility/strom/readings/${bill?.id}`);
  await call('PATCH', '/api/settings', { active_utilities: ['strom', 'wasser'] });
  st.invalidateSettings();
  await go('#/help'); await go('#/dashboard');
  await sleep(300); await settle();
  const hs2 = (await call('GET', '/api/settings')).household_state;
  const wel = view().querySelector('.dash-welcome');
  t('Nur Stände von heute: Grundlagen stehen (wartet), Willkommen ohne Hauptknopf, die Liste sagt, was von selbst kommt',
    hs2.state === 'ready' && !!wel && !wel.querySelector('[data-role="welcome-next"]') && wel.querySelector('[data-step="secondReading"]')?.dataset.status === 'waiting',
    `${JSON.stringify(hs2)} · ${text(wel).slice(0, 160)}`);
  // v3.14.0 (Tor) — „Zweiter Stand“ wartet bis zur fälligen Ablesung. An der Grenze entscheidet der Tag, und Liste und
  // Hauszustand zählen beide mit dem des Servers (household_state.today), nicht mit dem des Geräts: Mit „Warnung nach“
  // 1 Tag warten erste Stände von gestern noch, die von vorgestern sind fällig. Ein Gerät, dessen Tag einen voraus oder
  // zurück liegt (andere Zeitzone), läge an einer der beiden Grenzen daneben.
  const firstOn = async (n) => {
    for (const u of ['strom', 'wasser']) {
      const list = await call('GET', `/api/utility/${u}/readings?meter_id=${idU(u)}`);
      for (const r of list) await call('DELETE', `/api/utility/${u}/readings/${r.id}`);
      await call('POST', `/api/utility/${u}/readings`, { meter_id: idU(u), date: dayAgo(n), counter: list[0]?.counter ?? 100 });
    }
    st.invalidateSettings();
    await go('#/help'); await go('#/dashboard');
    await sleep(300); await settle();
    return { hs: (await call('GET', '/api/settings')).household_state,
      list: view().querySelector('[data-role="setup"] [data-step="secondReading"]')?.dataset.status ?? null };
  };
  await call('PATCH', '/api/settings', { alert_days_since_reading: 1 });
  const g1 = await firstOn(1);
  t('„Warnung nach“ 1 Tag, erste Stände von gestern: noch nicht fällig — die Liste wartet, das Haus ist eingerichtet (Tag des Servers)',
    g1.hs?.state === 'ready' && g1.list === 'waiting', JSON.stringify(g1));
  const g2 = await firstOn(2);
  // v3.15.0 (#117, E74 F5) — umgedreht: Die Liste erinnert wieder (der zweite Stand offen), das Haus bleibt eingerichtet,
  // weil die übrigen Grundlagen stehen (bis v3.14 fiel es auf „Einrichtung“ zurück)
  t('… von vorgestern: fällig — der zweite Stand wieder offen in der Liste, das Haus bleibt eingerichtet (beide gleich)',
    g2.hs?.state === 'ready' && g2.hs?.basics_done === g2.hs?.basics_total && ['next', 'open'].includes(g2.list), JSON.stringify(g2));
} catch (e) {
  t('Szenario mit dem echten Server', false, e.stack || e.message);
} finally {
  proc.kill();
  rmSync(dataDir, { recursive: true, force: true });
  console.log(`\nonboarding-scenario: ${pass} bestanden, ${fail} fehlgeschlagen`);
  process.exit(fail ? 1 : 0);
}
