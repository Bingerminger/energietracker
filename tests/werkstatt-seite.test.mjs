// =====================================================================
// v3.15.1 (#148, #156) — Werkstatt in drei Stufen: das Verhalten der Seite (views/werkstatt.js) in einem Fenster über mehrere Aufrufe.
//
// Die Antworten kommen aus den Fixtures des Servers (tests/fixtures/scenario-stages/, scenario-uncertainty/), gerechnet wird hier
// nichts. tests/browser-render.test.mjs prüft dieselbe Seite am echten Server, gibt aber jedem Aufruf ein neues Fenster; was an
// Ereignissen des Fensters hängt oder viele Schritte braucht, steht deshalb hier.
//
//   1. Gemerkte Varianten: Rechnen ist kein Schreiben, neue Daten verwerfen sie.
//   2. Stufe 3: jeder Schritt und jeder Posten der Anschaffung hat einen Namen.
//   3. Die Wahl „Smart Meter“ nur, wo der Länderkern eine Grenze der Einspeisung kennt.
//   4. „Abbrechen“: Die Seite steht ohne Vorschläge, sagt es und bietet einen neuen Versuch; nichts vom alten Budget bleibt stehen.
//   5. „Wie sicher ist das?“: „in keinem der Fälle“ nur, wenn es wirklich keiner ist.
//
//   6. Tastaturfokus: Nach jedem Regler, Feld und Knopf der drei Stufen, einfach und als Experte, steht der Fokus wieder dort, wo er war;
//      verschwindet das Element mit Absicht, auf einem benannten Ersatz. Die Liste kommt aus der Seite, nicht aus dem Test.
//
// Aufruf: node tests/werkstatt-seite.test.mjs
// =====================================================================
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const JS = resolve(ROOT, 'public', 'js');
const read = (p) => readFileSync(resolve(ROOT, p), 'utf8');
const fx = (p) => JSON.parse(read(`tests/fixtures/${p}.json`)).response;

let pass = 0, fail = 0;
const t = (name, ok, info = '') => { if (ok) { pass++; return; } fail++; console.log(`  ✗ ${name}${info ? ` — ${info}` : ''}`); };

// ── Fenster ───────────────────────────────────────────────────────────
const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><main id="view"></main><div id="toast-stack"></div><div id="modal-root"></div></body></html>',
  { url: 'http://127.0.0.1/', pretendToBeVisual: true });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'getComputedStyle', 'localStorage']) {
  Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true });
}
Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true });
dom.window.matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
dom.window.scrollTo = () => {};
const ChartStub = function (canvas, config) { return { canvas, config, data: config?.data || {}, options: config?.options || {}, destroy() {}, update() {}, resize() {} }; };
ChartStub.defaults = { color: '', borderColor: '', font: { family: '', size: 12 }, plugins: { legend: { labels: { color: '' } }, tooltip: { backgroundColor: '', borderColor: '' } }, scale: { grid: {}, ticks: {} } };
ChartStub.register = () => {};
dom.window.Chart = ChartStub; global.Chart = ChartStub;
// Die Seite wartet nach jeder Eingabe 150 bis 450 ms, bevor sie fragt. Hier genügt ein Takt; Zeitlimits von Anfragen bleiben, wie sie sind
const realTimeout = global.setTimeout;
global.setTimeout = (f, ms = 0, ...a) => realTimeout(f, ms > 1000 ? ms : Math.min(ms, 3), ...a);
const sleep = (ms) => new Promise(r => realTimeout(r, ms));

// ── Server aus Fixtures ───────────────────────────────────────────────
const stages = fx('scenario-stages/answer');
const sure = fx('scenario-uncertainty/answer');
/** Was der Server zu einer Anfrage sagt; ein Abschnitt setzt `srv.stages` um, `srv.hold` hält die Suche an, bis `srv.release()`. */
const srv = { settings: { country: 'DE', wohnverhaeltnis: 'eigentum', active_utilities: ['gas', 'strom', 'wasser'], assumed_keys: [], wohnflaeche_m2: 140, baujahr: 1978 },
  persona: null, proposals: [], stages: null, hold: false, waiting: [], calls: [] };
srv.release = () => { for (const go of srv.waiting.splice(0)) go(); };
const answer = (body) => (srv.stages ? srv.stages(body) : (body.search ? stages : { ...stages, search: null }));
const json = (data, status = 200) => new Response(JSON.stringify({ success: status < 400, data }), { status, headers: { 'Content-Type': 'application/json' } });
global.fetch = dom.window.fetch = async (url, o = {}) => {
  const path = String(url).replace(/^.*?(\/api\/)/, '$1').replace(/\?.*$/, '');
  const method = (o.method || 'GET').toUpperCase();
  const file = String(url).match(/public\/(locales\/[a-z]+\.json)$/);
  if (file) return new Response(read(`public/${file[1]}`), { status: 200 });
  const body = typeof o.body === 'string' ? JSON.parse(o.body) : null;
  srv.calls.push({ method, path, body });
  if (path === '/api/forecast/scenario/stages') {
    if (srv.hold && body.search) await new Promise((go, stop) => { srv.waiting.push(go); o.signal?.addEventListener('abort', () => stop(new DOMException('abgebrochen', 'AbortError'))); });
    return json(answer(body));
  }
  if (path === '/api/forecast/scenario/stages/uncertainty') return json(srv.sure || sure);
  if (path === '/api/settings') return json(srv.settings);
  if (path === '/api/countries') return json([{ code: 'DE', feed_in_cap: true }, { code: 'AT' }]);
  if (path === '/api/mcp/proposals') return json(srv.proposals);
  if (path === '/api/mcp/status') return json({ enabled: true });
  if (path === '/api/demo/status') return json({ household: srv.persona ? { persona: srv.persona } : null });
  if (/^\/api\/mcp\/proposals\/[^/]+/.test(path)) { srv.proposals = []; return json({ status: 'done' }); }
  if (/^\/api\/utility\/gas\/contracts/.test(path)) return json([{ id: 'c_offer', is_shadow: true, shadow_label: 'Angebot A' }]);
  if (path === '/api/utilities') return json(['gas', 'strom', 'wasser', 'pv_einspeisung'].map(key => ({ key, label: key })));
  return json([]);
};

const { initI18n } = await import(`${JS}/lib/i18n.js`);
await initI18n('de');
const WK = await import(`${JS}/views/werkstatt.js`);
const { forgetKiExample } = await import(`${JS}/views/werkstatt-ki.js`);

// ── Seite öffnen, bedienen, verlassen ─────────────────────────────────
const root = () => document.querySelector('#view > div');
const $ = (sel) => root().querySelector(sel);
const role = (r) => $(`[data-role="${r}"]`);
const busy = () => role('wk-stage')?.getAttribute('aria-busy') !== 'false' || role('wk-progress')?.hidden === false || /wird gerechnet/.test(role('wk-sure')?.textContent || '');
/** Warten, bis die Seite nichts mehr rechnet und nichts mehr aussteht. */
const idle = async () => { await sleep(8); for (let i = 0; i < 600 && busy(); i++) await sleep(3); await sleep(8); };
/** Ein Aufruf der Seite: aufbauen, bedienen, verlassen. */
async function visit(act = null, { wait = true } = {}) {
  document.getElementById('view').innerHTML = '<div></div>';
  const mounted = WK.mountWerkstatt(root(), { utilities: ['gas', 'strom', 'wasser'].map(key => ({ key, label: key })), settings: { ...srv.settings } });
  if (wait) { await mounted; await idle(); }
  try { return await act?.(); } finally { srv.hold = false; srv.release(); (await mounted)(); window.dispatchEvent(new CustomEvent('et:route')); }   // wie der Router: Diagramme abräumen
}
const click = async (sel) => { const el = $(sel); if (!el) throw new Error(`nicht da: ${sel}`); el.click(); await idle(); };

// ── 1. Gemerkte Varianten ─────────────────────────────────────────────
// Rechnen geht per POST und schreibt nichts (src/bootstrap.php READ_ONLY_POST); bis v3.15.0 galt es als neue Daten
{
  const kept = () => root().querySelectorAll('[data-role="wk-kept"] [data-drop]').length;
  const open3 = async () => { await click('[data-stage="3"]'); return kept(); };
  const written = (method, path) => window.dispatchEvent(new CustomEvent('et:data-written', { detail: { method, path } }));
  WK.forgetWerkstatt();
  const first = await visit(async () => { await open3(); await click('[data-act="keep"]'); await click('[data-seg="winter"][data-v="cold"]'); return kept(); });
  const second = await visit(open3);
  t('Varianten: nach dem Rechnen und einem Seitenwechsel noch da', first === 1 && second === 1, `${first} → ${second}`);
  const php = read('src/bootstrap.php');
  const routes = [...php.matchAll(/\$r->(post|put|patch|delete)\('(\/api\/forecast\/scenario[^']*)'/g)].map(m => m[2]);
  const readOnly = /READ_ONLY_POST = \[([\s\S]*?)\];/.exec(php)?.[1] || '';
  t('Varianten: jede Route der Werkstatt nur zum Lesen (READ_ONLY_POST)', routes.length === 5 && routes.every(r => readOnly.includes(`'#^${r.replace('.', '\\.')}$#'`)), routes.join(' '));
  for (const r of routes) written('POST', r);
  const third = await visit(open3);
  t('Varianten: Rechnung, „Wie sicher“ und Bericht verwerfen sie nicht', third === 1, String(third));
  written('POST', '/api/utility/gas/readings');
  const fourth = await visit(open3);
  t('Varianten: eine neue Ablesung verwirft sie', fourth === 0, String(fourth));
  // neue Daten, während die Seite offen ist: Baujahr gespeichert, Temperaturen abgeglichen
  srv.settings.baujahr = null;
  const house = await visit(async () => {
    await open3(); await click('[data-act="keep"]'); const n = kept();
    await click('[data-stage="1"]');
    $('[data-house="baujahr"]').value = '1978';
    srv.settings.baujahr = 1978;
    role('wk-house-form').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    await idle();
    return `${n} → ${await open3()}`;
  });
  t('Varianten: neue Angaben zum Haus verwerfen sie, auch auf der offenen Seite', house === '1 → 0', house);
  const weather = await visit(async () => {
    await open3(); await click('[data-act="keep"]'); const n = kept();
    window.dispatchEvent(new CustomEvent('et:weather-synced')); await idle();
    return `${n} → ${kept()}`;
  });
  t('Varianten: neue Temperaturen verwerfen sie', weather === '1 → 0', weather);
  WK.forgetWerkstatt();
}

// ── 2. Namen in Stufe 3 ───────────────────────────────────────────────
// Fixture mit neuer Wärmepumpe, § 14a und Umbau für Modul 2; dazu der Posten für das Abmelden des Gasanschlusses
{
  const r = structuredClone(fx('scenario-stages/answer-p14a'));
  for (const list of [r.money.items, r.steps.find(s => s.key === 'net').values.items]) list.push({ key: 'disconnect', eur: 400 });
  srv.stages = (body) => (body.search ? r : { ...r, search: null });
  localStorage.setItem('et-wk-expert', '1');
  const text = await visit(async () => { await click('[data-stage="3"]'); return role('wk-way3').textContent.replace(/\s+/g, ' '); });
  t('Stufe 3: Schritte und Posten mit Namen', ['Heizung', '§ 14a für die neue Wärmepumpe', 'Gasanschluss abmelden 400,00', 'Umbau für Modul 2 (eigener Zählpunkt) '].every(x => text.includes(x)), text.slice(0, 400));
  t('Stufe 3: keine rohen Schlüssel, keine „Weitere Änderung“', text.length > 100 && !/werkstatt\.|Weitere Änderung/.test(text), text.match(/\S*werkstatt\.\S*|Weitere Änderung/)?.[0]);
  srv.stages = null;
  localStorage.removeItem('et-wk-expert');
  WK.forgetWerkstatt();
}

// ── 3. Einspeisegrenze nur, wo es sie gibt ────────────────────────────
// Das Land kommt aus den Einstellungen, das Merkmal aus dem Länderprofil (GET /api/countries, DeEeg2027Test hält es)
{
  localStorage.setItem('et-wk-expert', '1');
  const seen = {};
  for (const country of ['DE', 'AT']) {
    srv.settings.country = country;
    WK.forgetWerkstatt();
    seen[country] = await visit(async () => { await click('[data-stage="3"]'); return { choice: !!$('[data-seg="smart"]'), eeg: /EEG 2027|§ 51/.test(role('wk-frame-box').textContent), pv: !!$('[data-tech="pv"][aria-pressed="true"]') }; });
  }
  t('Smart Meter: in Deutschland mit Wahl und Satz zum EEG 2027', seen.DE.choice && seen.DE.eeg, JSON.stringify(seen.DE));
  t('Smart Meter: in Österreich weder Wahl noch Satz, die PV bleibt', !seen.AT.choice && !seen.AT.eeg && seen.AT.pv, JSON.stringify(seen.AT));
  srv.settings.country = 'DE';
  localStorage.removeItem('et-wk-expert');
  WK.forgetWerkstatt();
}

// ── 4. Suche abbrechen ────────────────────────────────────────────────
{
  const cancel = async () => { for (let i = 0; i < 100 && role('wk-progress')?.hidden !== false; i++) await sleep(3); role('wk-progress-cancel').click(); await idle(); };
  const text = (r) => (role(r)?.textContent || '').replace(/\s+/g, ' ').trim();
  const stair3 = () => ($('[data-stage="3"]')?.textContent || '').replace(/\s+/g, ' ').trim();
  const asked = () => srv.calls.filter(c => c.path === '/api/forecast/scenario/stages').length;
  const lastStages = () => srv.calls.filter(c => c.path === '/api/forecast/scenario/stages').at(-1).body;
  // die Antwort ohne Suche: mit PV in der Wahl die der Fixture, ohne Wahl nichts investiert
  srv.stages = (body) => (body.search ? stages : { ...stages, search: null, ...(body.invest.pv_kwp ? {} : { money: null }) });

  // Teil 1: die erste Suche beim Öffnen der Seite
  WK.forgetWerkstatt();
  srv.hold = true;
  await visit(async () => {
    await cancel();
    t('Abbrechen beim Öffnen: Stufe 1 steht da, kein „Lädt …“', !!$('.wk-lead b') && !$('.loading') && text('wk-stage').length > 100, text('wk-stage').slice(0, 80));
    t('Abbrechen beim Öffnen: Stufe 3 der Treppe sagt „Suche abgebrochen“, nicht „Vorschläge folgen“', /–\s*im Monat.*Suche abgebrochen/.test(stair3()), stair3());
    t('Abbrechen beim Öffnen: danach läuft nichts mehr', !busy() && role('wk-stage').getAttribute('aria-busy') === 'false');
    srv.hold = false;
    await click('[data-stage="3"]');
    t('Abbrechen beim Öffnen: Stufe 3 öffnen sucht wieder', root().querySelectorAll('.wk-pick').length === stages.search.proposals.length, String(root().querySelectorAll('.wk-pick').length));
  }, { wait: false });

  // Teil 2: eine spätere Suche mit neuem Budget
  WK.forgetWerkstatt();
  await visit(async () => {
    await click('[data-stage="3"]');
    const before = root().querySelectorAll('.wk-pick').length;
    srv.hold = true;
    const budget = $('[data-num="budget"]');
    budget.value = '5000'; budget.dispatchEvent(new Event('input', { bubbles: true }));
    await cancel();
    t('Abbrechen mit neuem Budget: keine Vorschläge zum alten, der Satz mit „Erneut versuchen“', before > 0 && !$('.wk-pick') && /Suche abgebrochen/.test(text('wk-props-box'))
      && $('[data-act="search-again"]')?.textContent.trim() === 'Erneut versuchen' && !/durchgerechneten Kombinationen/.test(text('wk-stage')), text('wk-props-box'));
    t('Abbrechen mit neuem Budget: der Regler bleibt bei 5.000 €', $('[data-num="budget"]').value === '5000' && /5\.000/.test($('[data-out="budget"]').textContent));
    t('Abbrechen: gerechnet wird ohne die alte Wahl, das Ergebnis sagt es', lastStages().invest.heating === 'stay' && !lastStages().invest.pv_kwp && !lastStages().search
      && /Ihr investiert nichts/.test(text('wk-answer')) && !/Sobald die Vorschläge da sind/.test(text('wk-answer')), `${JSON.stringify(lastStages().invest)} · ${text('wk-answer')}`);
    // die eigene Wahl rechnet weiter, ohne dass die Suche von selbst neu beginnt
    const n = asked();
    const pv = $('[data-num="c-pv"]');
    pv.value = '6'; pv.dispatchEvent(new Event('input', { bubbles: true }));
    await idle();
    t('Abbrechen: die eigene Wahl rechnet schnell, ohne neue Suche', asked() === n + 1 && !lastStages().search && lastStages().invest.pv_kwp === 6 && /Suche abgebrochen/.test(text('wk-props-box')), JSON.stringify(lastStages().invest));
    t('Abbrechen: mit eigener Wahl stehen Treppe und Ergebnis da', /\d+\s€\s*im Monat/.test(stair3()) && !/Suche abgebrochen/.test(stair3()) && /vom Ersparten/.test(text('wk-answer')), `${stair3()} · ${text('wk-answer')}`);
    // neuer Versuch: während der Suche nicht mehr „abgebrochen“, danach die Vorschläge
    $('[data-act="search-again"]').click();
    await sleep(12);
    t('Erneut versuchen: die Suche läuft, der Satz ist weg', !role('wk-progress').hidden && !/Suche abgebrochen/.test(text('wk-stage')) && /Die Vorschläge kommen gleich/.test(text('wk-props-box')), text('wk-props-box'));
    srv.hold = false; srv.release(); await idle();
    t('Erneut versuchen: Vorschläge zum neuen Budget', root().querySelectorAll('.wk-pick').length === before && lastStages().invest.pv_kwp === 6, String(root().querySelectorAll('.wk-pick').length));
  });

  // Ein anderer Rahmen sucht von selbst neu; zur Miete (ohne Karte „Vorschläge“) steht der Satz ebenso da
  WK.forgetWerkstatt();
  await visit(async () => {
    await click('[data-stage="3"]');
    srv.hold = true;
    $('[data-seg="mode"][data-v="loan"]').click();
    await cancel();
    srv.hold = false;
    await click('[data-seg="mode"][data-v="mix"]');
    t('Abbrechen: ein anderer Rahmen sucht neu', !!$('.wk-pick') && lastStages().money.mode === 'mix', text('wk-props-box').slice(0, 80));
    srv.hold = true;
    $('[data-seg="tenant"][data-v="true"]').click();
    await cancel();
    t('Abbrechen zur Miete: Satz und neuer Versuch', /Suche abgebrochen/.test(text('wk-props-box')) && !!$('[data-act="search-again"]'), text('wk-props-box'));
    srv.hold = false;
  });
  srv.hold = false; srv.stages = null;
  localStorage.removeItem('et-wk-tenant');
  WK.forgetWerkstatt();
}

// ── 5. „In keinem der Fälle“ ──────────────────────────────────────────
// 48 von 10.000 Durchläufen sind 0,48 %: gerundet 0 von 100, aber nicht „in keinem“ (der Bericht sagt ebenso „0 von 100“)
{
  const at = async (share) => {
    srv.sure = structuredClone(sure);
    Object.assign(srv.sure.variants.find(v => v.key === 'chosen').pays_off, { share, lo: 0, hi: share });
    WK.forgetWerkstatt();
    return visit(async () => { await click('[data-stage="3"]'); await sleep(40); return role('wk-sure').textContent.replace(/\s+/g, ' ').trim(); });
  };
  const few = await at(0.0048), none = await at(0), some = await at(0.0051);
  t('Wie sicher: 0,48 % sind „0 von 100 Fällen“', /Trägt sich in 0 von 100 Fällen/.test(few) && !/in keinem/.test(few), few);
  t('Wie sicher: kein einziger Durchlauf ist „in keinem der Fälle“', /Trägt sich in keinem der Fälle/.test(none), none);
  t('Wie sicher: 0,51 % sind „1 von 100 Fällen“', /Trägt sich in 1 von 100 Fällen/.test(some), some);
  srv.sure = null;
  WK.forgetWerkstatt();
}

// ── 6. Tastaturfokus ──────────────────────────────────────────────────
// Ein Haus, in dem jeder Hebel und jedes Feld vorkommt: Wärmepumpe, vorhandener Hybrid, Pellets, Angebot, § 14a, offenes Baujahr
{
  const rich = structuredClone(fx('scenario-stages/answer-p14a'));
  rich.search = structuredClone(stages.search);
  rich.heating.existing = { break_even_cop: 3.1 };
  rich.heating.surface = 'old';
  rich.p14a.lever_devices = [{ kind: 'lever', role: 'heat_pump', name: 'Wärmepumpe' }];
  rich.carriers.push({ key: 'strom_heat_pump', utility: 'strom', role: 'heat_pump', name: 'Wärmepumpe', meter_id: 'm_wp' });
  rich.values = rich.values.filter(v => v.key !== 'dryer_kwh_per_load');
  rich.values.push({ key: 'fuel_price_pellets', value: 0.46, used: 0.46, unit: 'EUR/kg', origin: 'source' }, { key: 'dryer_kwh_per_load', value: null, used: null, unit: 'kWh', origin: 'open' });
  rich.missing = [...(rich.missing || []), { key: 'dryer_kwh_per_load', for: 'dryer' }];
  for (const l of ['room', 'hot_water', 'standby', 'dryer', 'water', 'p14a', 'contract', 'hybrid', 'hp_jaz']) {
    if (!rich.stairs.some(s => s.kind === 'step' && s.stage === 'saved' && s.key === l)) rich.stairs.push({ key: l, kind: 'step', stage: 'saved', eur_month: -2, eur_year: -24 });
    if (!rich.steps.some(s => s.for === 'saved' && s.key === l)) rich.steps.push({ for: 'saved', key: l, values: { lines: [] }, result: { eur_year: -24 } });
  }
  const proposal = { id: 'mp_test', kind: 'workshop', key_name: 'KI', status: 'open', created_at: '2027-01-15T08:00:00+00:00', expires_at: '2027-01-16T08:00:00+00:00', untrusted: { reason: 'Weil.' },
    workshop: { selection: { saving: { room: 1 }, choice: { heating: 'stay', pv_kwp: 6 } }, as_of: '2027-01-15', figures: { today: 300, after: 250, net: 9000, rate: 0, paid: { state: 'never' } } } };
  srv.stages = (body) => (body.search ? rich : { ...rich, search: null });

  // Wie ein Mensch das Element nennt: Art, eigene Merkmale, Zeile. Fortlaufende Nummern (Datentabellen) zählen nicht
  const ROW = '[data-price],[data-measure],[data-lever-card],[data-ki]';
  const nameOf = (el) => {
    if (!el || el === document.body) return 'BODY';
    const own = [...el.attributes].filter(a => a.name === 'id' || a.name.startsWith('data-') || a.name === 'href' || (a.name === 'aria-controls' && !/^chart-data-/.test(a.value))).map(a => `${a.name}=${a.value}`).join(' ');
    const row = el.parentElement?.closest(ROW);
    const rowKey = row ? `${[...row.attributes].find(a => a.name.startsWith('data-'))?.value}/` : '';
    return `${rowKey}${el.tagName.toLowerCase()}[${own || el.closest('[data-role]')?.dataset.role + ':' + el.textContent.trim()}]`;
  };
  // sichtbar wie im Browser: nichts unter [hidden], in der einfachen Ansicht nichts aus der Expertenebene (.wk-x, css/werkstatt.css)
  const visible = (el) => !el.closest('[hidden]') && (root().dataset.expert === 'true' || !el.closest('.wk-x'));
  const controls = () => [...root().querySelectorAll('button, input, select')].filter(el => !el.disabled && visible(el));
  // alle Abschnitte öffnen, damit auch ihre Felder dran sind
  const unfold = () => { for (let i = 0; i < 3; i++) for (const b of root().querySelectorAll('.fold__btn[aria-expanded="false"]')) if (visible(b)) b.click(); };
  /** Bedienen wie mit der Tastatur: Knopf und Kästchen mit Enter oder Leertaste, Regler mit dem Pfeil, Auswahl mit dem nächsten Eintrag. */
  const operate = (el) => {
    if (el.tagName === 'SELECT') { el.selectedIndex = (el.selectedIndex + 1) % el.options.length; el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); return; }
    if (el.type === 'range') { const s = Number(el.step) || 1; el.value = String(Number(el.value) + (Number(el.value) + s <= Number(el.max) ? s : -s)); el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); return; }
    if (el.tagName === 'INPUT' && el.type !== 'checkbox') { el.value = el.dataset.house === 'baujahr' ? '1978' : el.dataset.m === 'label' ? 'Fenster' : '2'; el.dispatchEvent(new Event('input', { bubbles: true })); return; }
    el.click();
  };
  const confirmed = () => { const ok = document.querySelector('.modal [data-act="ok"]'); ok?.click(); return !!ok; };
  // was mit Absicht verschwindet → wohin der Fokus geht
  const STAND_IN = [
    [/data-go=(\d)/, (m) => `[data-stage="${m[1]}"]`],
    [/data-reset=(\w+)/, (m) => `[data-entered="${m[1]}"]`],
    [/data-act=reset-all/, () => '[data-seg="expert"][aria-pressed="true"]'],
    [/data-act=measure-drop/, () => '[data-act="measure-add"]'],
    [/data-drop=0/, () => '[data-act="keep"]'],
    [/wk-house-form/, () => 'a[href="#/household/building"]'],
    [/data-ki-adopt/, () => '[data-stage][aria-current="step"]'],
    [/data-ki-drop/, () => '[data-ki-view]'],   // die Karte, die bleibt
  ];
  const START = { 1: null, 2: '[data-stage="2"]', 3: '[data-stage="3"]' };
  // Zustände, in denen Knöpfe da sind, die am Anfang fehlen: eigene Werte, eine Maßnahme, eine gemerkte Variante, eine eigene Wahl
  const prepare = async (stage) => {
    if (START[stage]) await click(START[stage]);
    if (stage === 2) { $('[data-act="measure-add"]').click(); await idle(); }
    if (stage === 3) {
      $('[data-tech="ev"]').click(); $('[data-seg="mode"][data-v="mix"]').click(); await idle();
      $('[data-seg="heat"][data-v="heat_pump"]').click(); await idle();
      $('[data-toggle="surface"]').click(); $('[data-seg="replace"][data-v="own"]')?.click(); await idle();
      const own = $('[data-entered="pv_eur_per_kwp"]'); own.value = '1400'; own.dispatchEvent(new Event('input', { bubbles: true })); await idle();
      $('[data-act="keep"]').click(); await idle();
    }
    unfold(); await idle();
  };
  const seen = new Map();   // Name → Fokus danach
  const bad = [], done = new Set();
  srv.persona = 'showcase';
  for (const expert of ['0', '1']) for (const stage of [1, 2, 3]) {
    const fresh = () => { WK.forgetWerkstatt(); forgetKiExample(); localStorage.removeItem('et-wk-tenant'); localStorage.setItem('et-wk-expert', expert); srv.proposals = [proposal]; srv.settings.baujahr = stage === 1 ? null : 1978; };
    fresh();
    // je Art eines (eine Auswahl aus Knöpfen: einer, der etwas ändert); alle einzeln mit WK_ALLE=1, das dauert länger
    const kindOf = (el) => (process.env.WK_ALLE ? nameOf(el) : [el.tagName, el.type, ...[...el.attributes].filter(a => a.name.startsWith('data-') || a.name === 'aria-controls').map(a =>
      (['data-seg', 'data-act', 'data-role', 'data-num', 'data-lever', 'data-toggle', 'data-go', 'aria-controls'].includes(a.name) ? `${a.name}=${a.value.replace(/^chart-data-\d+/, '')}` : a.name))].join(' '));
    const [names, picked] = await visit(async () => {
      await prepare(stage);
      const list = controls(), kinds = new Map();
      for (const el of list) { const k = kindOf(el); if (!kinds.has(k) || (kinds.get(k).getAttribute('aria-pressed') === 'true' && el.getAttribute('aria-pressed') === 'false')) kinds.set(k, el); }
      return [list.map(nameOf), [...kinds].map(([k, el]) => [k, nameOf(el)])];
    });
    t(`Fokus (Stufe ${stage}, ${expert === '1' ? 'Experte' : 'einfach'}): Namen der Bedienelemente eindeutig`, new Set(names).size === names.length, names.filter((n, i) => names.indexOf(n) !== i).join(' · '));
    // Kopf, Treppe und KI-Karte stehen auf jeder Stufe: einmal je Ansicht genügt
    const todo = picked.filter(([kind]) => !done.has(`${expert}${kind}`));
    for (const [kind] of todo) done.add(`${expert}${kind}`);
    const check = async (name) => {
      const el = controls().find(x => nameOf(x) === name);
      if (!el) return null;
      el.focus();
      operate(el);
      await idle();
      if (confirmed()) await idle();
      await sleep(10);
      const back = controls().find(x => nameOf(x) === name);
      const now = document.activeElement;
      if (back) return now === back ? 'ok' : `${nameOf(now)} statt zurück`;
      const rule = STAND_IN.map(([re, f]) => [re.exec(name) || (re.source === 'wk-house-form' && el.type === 'submit' ? [0] : null), f]).find(([m]) => m);
      const want = rule ? $(rule[1](rule[0])) : null;
      return now && now === want ? 'ok' : `${nameOf(now)} statt ${rule ? rule[1](rule[0]) : 'Ersatz ohne Regel'}`;
    };
    for (let i = 0; i < todo.length;) {
      fresh();
      await visit(async () => {
        await prepare(stage);
        for (let first = true; i < todo.length; first = false) {
          const name = todo[i][1];
          const after = await check(name);
          if (after === null && !first) return;   // eine frühere Eingabe hat es weggenommen: neue Seite
          i++;
          seen.set(`${expert}${name}`, after);
          if (after !== 'ok') bad.push(`Stufe ${stage}${expert === '1' ? ' Experte' : ''} ${name}: ${after ?? 'nicht da'}`);
          // Ansicht, Stufe oder Wohnen geändert: neue Seite
          if (root().dataset.expert !== (expert === '1' ? 'true' : 'false') || !$(`[data-stage="${stage}"][aria-current="step"]`) || $('[data-seg="tenant"][data-v="true"][aria-pressed="true"]')) return;
        }
      });
    }
  }
  const all = [...seen.keys()].join('\n');
  const kinds = ['data-stage', 'data-seg=winter', 'data-seg=tenant', 'data-seg=expert', 'data-surface', 'data-role=wk-year', 'data-pick=model', 'data-lever=room', 'data-exact=room', 'data-way-for', 'data-more=hybrid', 'data-jaz=from',
    'data-pick=offer', 'data-p=working_price_ct', 'data-m=', 'data-act=measure-drop', 'data-act=zero', 'data-num=budget', 'data-num=own', 'data-num=ev-km', 'data-num=c-pv', 'data-num=c-bat', 'data-seg=mode', 'data-seg=due', 'data-seg=heat',
    'data-seg=smart', 'data-seg=charging', 'data-seg=replace', 'data-seg=starget', 'data-tech=', 'data-toggle=roof', 'data-toggle=surface', 'data-entered', 'data-reset', 'data-money', 'data-ev', 'data-sort', 'data-drop', 'data-act=keep', 'data-act=pdf',
    'data-act=reset-all', 'data-sure-way', 'data-sd=', 'data-ki-view', 'data-ki-adopt', 'data-ki-drop', 'data-house', 'wk-house-form', 'data-seg=report', 'aria-controls=wk-values-body'];
  t('Fokus: der Durchlauf hat jede Art von Bedienelement gesehen', kinds.every(k => all.includes(k)), `${seen.size} geprüft, es fehlt: ${kinds.filter(k => !all.includes(k)).join(', ')}`);
  t(`Fokus: bleibt nach jeder Eingabe am Element oder geht auf seinen Ersatz (${seen.size} Bedienelemente)`, bad.length === 0, `${bad.length}: ${bad.slice(0, process.env.WK_ALLE ? 400 : 12).join('\n      ')}`);

  // ── Ränder: niemandem den Fokus nehmen, nicht springen, keine Schleife ──
  srv.persona = null; srv.proposals = []; srv.settings.baujahr = 1978;
  const fresh = (expert) => { WK.forgetWerkstatt(); localStorage.removeItem('et-wk-tenant'); localStorage.setItem('et-wk-expert', expert); };
  const input = (el, v) => { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); };
  const asked = () => srv.calls.filter(c => c.path === '/api/forecast/scenario/stages').length;
  const focusCalls = [];
  const realFocus = window.HTMLElement.prototype.focus;
  window.HTMLElement.prototype.focus = function (o) { focusCalls.push(o); return realFocus.call(this, o); };
  fresh('1');
  await visit(async () => {
    await click('[data-stage="3"]'); unfold(); await idle();
    // Regler: ein Schritt nach dem anderen, mit Pause dazwischen
    $('[data-num="budget"]').focus();
    focusCalls.length = 0;
    const steps = [];
    for (let i = 0; i < 3; i++) { const el = document.activeElement; if (el.dataset?.num !== 'budget') break; input(el, String(Number(el.value) + 1000)); await idle(); steps.push(document.activeElement.value); }
    t('Regler: drei Schritte mit Pause gehen drei Schritte weit', steps.join() === '31000,32000,33000', steps.join());
    t('Fokus zurück, ohne dass die Seite springt (preventScroll)', focusCalls.length > 0 && focusCalls.every(o => o?.preventScroll === true), JSON.stringify(focusCalls));
    // wer weitergeht, bleibt dort: Fokus vor der Antwort auf ein anderes Element bzw. ganz woanders hin
    input($('[data-num="budget"]'), '20000');
    $('[data-stage="1"]').focus();
    await idle();
    t('Wer weitergegangen ist, bleibt dort', document.activeElement === $('[data-stage="1"]'), nameOf(document.activeElement));
    // ein getipptes Feld wartet, die Seite folgt beim Verlassen einmal, ohne weitere Anfragen
    const price = $('[data-entered="pv_eur_per_kwp"]');
    price.focus(); input(price, '1300'); await idle();
    t('Ein Feld, in dem jemand tippt, bleibt stehen', document.activeElement === price && price.isConnected && role('wk-frame-box').dataset.stale === '1');
    const before = asked();
    let draws = 0;
    const watch = new window.MutationObserver((list) => { if (list.some(m => m.target === role('wk-frame-box'))) draws++; });
    watch.observe(role('wk-stage'), { childList: true, subtree: true });
    $('[data-seg="mode"][data-v="loan"]').focus();
    await sleep(120);
    watch.disconnect();
    t('Verlassen des Felds zeichnet einmal, ohne Schleife und ohne neue Anfrage', draws === 1 && asked() === before && !role('wk-frame-box').dataset.stale, `${draws} mal gezeichnet, ${asked() - before} Anfragen`);
    t('Verlassen des Felds: der Fokus steht auf dem neuen Knopf', document.activeElement === $('[data-seg="mode"][data-v="loan"]'), nameOf(document.activeElement));
    // „zurück auf den Vorschlag“: das Feld bekommt den Fokus, hält die Seite aber nicht an, bis jemand tippt
    $('[data-reset="pv_eur_per_kwp"]').focus(); $('[data-reset="pv_eur_per_kwp"]').click(); await idle();
    t('Zurück auf den Vorschlag: Fokus im Feld, die Seite zeichnet weiter', document.activeElement === $('[data-entered="pv_eur_per_kwp"]') && !role('wk-frame-box').dataset.stale, nameOf(document.activeElement));
    input(document.activeElement, '1250'); await idle();
    t('Zurück auf den Vorschlag: sobald jemand tippt, wartet die Seite', document.activeElement.value === '1250' && role('wk-frame-box').dataset.stale === '1');
    document.activeElement.blur(); await idle();
  });
  // Manche Browser melden `focusout` schon, wenn das Neuzeichnen das Element entfernt. Steht dabei ein Regler unter dem Finger (sein Teil
  // wartet), darf daraus keine Schleife aus Zeichnen und Verlassen werden
  fresh('0');
  await visit(async () => {
    await click('[data-stage="3"]');
    const html = Object.getOwnPropertyDescriptor(window.Element.prototype, 'innerHTML');
    let draws = 0;
    Object.defineProperty(window.Element.prototype, 'innerHTML', { ...html, set(v) {
      const a = document.activeElement;
      if (this === role('wk-props-box')) draws++;
      if (a && a !== document.body && this !== a && this.contains(a)) a.dispatchEvent(new window.FocusEvent('focusout', { bubbles: true }));
      html.set.call(this, v);
    } });
    try {
      const budget = $('[data-num="budget"]');
      budget.dispatchEvent(new window.Event('pointerdown', { bubbles: true }));
      $('.wk-pick').focus();
      input(budget, '12000');
      await idle(); await sleep(150);
      t('Regler unter dem Finger: keine Schleife über das Verlassen des Felds', draws >= 1 && draws <= 3 && role('wk-frame-box').dataset.stale === '1' && document.activeElement === $('.wk-pick'), `${draws} mal gezeichnet, ${nameOf(document.activeElement)}`);
      window.dispatchEvent(new window.Event('pointerup')); await idle();
      t('Regler losgelassen: der wartende Teil folgt', !role('wk-frame-box').dataset.stale && /12\.000/.test($('[data-out="budget"]').textContent));
    } finally { Object.defineProperty(window.Element.prototype, 'innerHTML', html); window.dispatchEvent(new window.Event('pointerup')); }
  });
  // Klick aus einem Feld heraus, dessen Antwort schon wartet: Das Verlassen des Felds darf nicht zwischen Drücken und Loslassen zeichnen,
  // sonst trifft der Klick einen Knopf, den es nicht mehr gibt
  fresh('0');
  await visit(async () => {
    await click('[data-stage="3"]'); unfold(); await idle();
    const price = $('[data-entered="pv_eur_per_kwp"]');
    price.focus(); input(price, '1300'); await idle();
    const tile = $('[data-tech="roof"]'), before = tile.getAttribute('aria-pressed');
    const above = role('wk-props-box').firstElementChild;   // auch daneben zeichnet nichts neu, sonst verrutschte die Kachel unter dem Finger
    tile.dispatchEvent(new window.Event('pointerdown', { bubbles: true }));
    tile.focus();
    await sleep(30);
    const stays = tile.isConnected && above.isConnected;
    window.dispatchEvent(new window.Event('pointerup')); if (tile.isConnected) tile.click();   // der Browser klickt nur, was noch da ist
    await idle();
    t('Klick aus einem Feld mit wartender Antwort trifft die Kachel', stays && $('[data-tech="roof"]').getAttribute('aria-pressed') !== before, `${stays} · ${before} → ${$('[data-tech="roof"]').getAttribute('aria-pressed')}`);
    t('Klick: danach ist die Seite auf dem neuen Stand', !role('wk-frame-box').dataset.stale && document.activeElement === $('[data-tech="roof"]'), nameOf(document.activeElement));
    // die Antwort kommt, während jemand den Knopf hält: Sein Teil wartet, der Klick trifft
    srv.hold = true;
    input($('[data-num="budget"]'), '17000');
    for (let i = 0; i < 200 && role('wk-progress').hidden; i++) await sleep(3);
    const held = $('[data-tech="roof"]'), then = held.getAttribute('aria-pressed');
    held.dispatchEvent(new window.Event('pointerdown', { bubbles: true })); held.focus();
    srv.hold = false; srv.release(); await idle();
    const there = held.isConnected && role('wk-frame-box').dataset.stale === '1';
    window.dispatchEvent(new window.Event('pointerup')); if (held.isConnected) held.click();
    await idle();
    t('Klick, während die Antwort eintrifft: der Knopf bleibt unter dem Finger', there && $('[data-tech="roof"]').getAttribute('aria-pressed') !== then && !role('wk-frame-box').dataset.stale, `${there} · ${then} → ${$('[data-tech="roof"]').getAttribute('aria-pressed')}`);
    // gedrückt und daneben losgelassen: kein Klick, die wartende Antwort erscheint trotzdem
    const field = $('[data-entered="pv_eur_per_kwp"]');
    field.focus(); input(field, '1200'); await idle();
    $('[data-tech="roof"]').dispatchEvent(new window.Event('pointerdown', { bubbles: true })); $('[data-tech="roof"]').focus(); await sleep(10);
    window.dispatchEvent(new window.Event('pointerup')); await idle();
    t('Daneben losgelassen: die wartende Antwort erscheint', !role('wk-frame-box').dataset.stale);
  });
  // Eine Auswahl mit der Maus: Die Liste des Systems kann das Loslassen verschlucken. Die Seite folgt trotzdem beim Verlassen
  fresh('1');
  await visit(async () => {
    const select = $('[data-pick="model"]');
    select.dispatchEvent(new window.Event('pointerdown', { bubbles: true }));
    select.focus(); select.value = 'trend'; select.dispatchEvent(new Event('input', { bubbles: true })); select.dispatchEvent(new Event('change', { bubbles: true }));
    await idle();
    const waits = select.isConnected && role('wk-stage').dataset.stale === '1';
    $('[data-go="2"]').focus(); await sleep(30);
    t('Auswahl mit der Maus ohne „losgelassen“: beim Verlassen folgt die Seite', waits && !role('wk-stage').dataset.stale && !select.isConnected && $('[data-pick="model"]').value === 'trend', `${waits} · ${role('wk-stage').dataset.stale}`);
  });
  // Safari geht mit Tab nur zu Textfeldern und Auswahlen, vom letzten Wertfeld also in die Auswahl unter der Werkstatt: Sie ist verlassen
  fresh('0');
  await visit(async () => {
    const below = document.createElement('select');
    document.getElementById('view').appendChild(below);
    await click('[data-stage="3"]'); unfold(); await idle();
    const price = $('[data-entered="pv_eur_per_kwp"]');
    price.focus(); input(price, '1300'); await idle();
    const waits = role('wk-frame-box').dataset.stale === '1';
    below.focus(); await sleep(30);
    t('Auswahl unterhalb der Werkstatt: sie ist verlassen und folgt', waits && !role('wk-frame-box').dataset.stale && !!$('[data-reset="pv_eur_per_kwp"]') && document.activeElement === below, `${waits} · ${role('wk-frame-box').dataset.stale}`);
  });
  // „Wie sicher ist das?“ verschwindet während der Rechnung und kommt wieder: Der Fokus auch, außer jemand hat inzwischen woanders getippt
  fresh('0');
  await visit(async () => {
    await click('[data-stage="3"]'); await sleep(20);
    $('[data-sure-way]').focus();
    input($('[data-num="budget"]'), '13000'); await sleep(2);
    const gone = !$('[data-sure-way]') && document.activeElement === document.body;
    await idle(); await sleep(20);
    t('Wie sicher: der Fokus kommt mit der neuen Rechnung zurück', gone && !!$('[data-sure-way]') && document.activeElement === $('[data-sure-way]'), `${gone} · ${nameOf(document.activeElement)}`);
    input($('[data-num="budget"]'), '14000'); await sleep(2);
    document.body.dispatchEvent(new window.Event('pointerdown', { bubbles: true }));
    await idle(); await sleep(20);
    t('Wie sicher: wer inzwischen auf die Seite tippt, bekommt den Fokus nicht verschoben', !!$('[data-sure-way]') && document.activeElement === document.body, nameOf(document.activeElement));
    // die neue Rechnung schlägt fehl: Der Satz kommt nicht wieder, der Fokus geht auf die offene Stufe
    $('[data-sure-way]').focus();
    srv.sure = { valid: false, reason_code: 'costs_open' };
    input($('[data-num="budget"]'), '15000');
    await idle(); await sleep(20);
    t('Wie sicher: ohne neuen Satz geht der Fokus auf die offene Stufe', !$('[data-sure-way]') && document.activeElement === $('[data-stage="3"]'), nameOf(document.activeElement));
    srv.sure = null;
  });
  // Streuungen einstellen: von Feld zu Feld, übernehmen mit der Eingabetaste
  fresh('1');
  await visit(async () => {
    await click('[data-stage="3"]'); unfold(); await idle();
    const [a, b] = [...root().querySelectorAll('[data-sd]')].map(el => el.dataset.sd);
    const sd = (k) => $(`[data-sd="${k}"]`);
    const change = (el) => el.dispatchEvent(new Event('change', { bubbles: true }));
    sd(a).focus(); input(sd(a), '5'); change(sd(a)); sd(b).focus();   // wie die Tabulator-Taste: erst „change“, dann das nächste Feld
    const second = sd(b);
    await idle(); await sleep(20);
    t('Streuungen: das nächste Feld behält den Fokus, die Karte wartet', document.activeElement === second && second.isConnected && !$(`[data-sd-reset="${a}"]`), nameOf(document.activeElement));
    $('[data-sd-reset], [aria-controls="wk-sure-sd-body"]').focus(); await sleep(20);
    t('Streuungen: beim Verlassen folgt die Karte mit dem eigenen Wert', !!$(`[data-sd-reset="${a}"]`) && sd(a).value === '5' && document.activeElement?.getAttribute('aria-controls') === 'wk-sure-sd-body', nameOf(document.activeElement));
    sd(b).focus(); input(sd(b), '7');
    sd(b).dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Enter', bubbles: true })); change(sd(b));
    await idle(); await sleep(20);
    t('Streuungen: Eingabetaste übernimmt, die Karte ist neu, der Fokus bleibt im Feld', document.activeElement === sd(b) && !!$(`[data-sd-reset="${b}"]`), nameOf(document.activeElement));
  });
  // Aus einem Streuungsfeld heraus mit der Maus auf eine andere Gruppe der Karte: Der Klick trifft, die Gruppe bleibt mit den neuen Zahlen offen
  fresh('1');
  await visit(async () => {
    await click('[data-stage="3"]'); unfold(); await idle();
    const k = $('[data-sd]').dataset.sd;
    const fan = () => $('[aria-controls="wk-sure-fan-body"]');
    $(`[data-sd="${k}"]`).focus(); input($(`[data-sd="${k}"]`), '5');
    const b = fan(), was = b.getAttribute('aria-expanded');
    const sureCalls = () => srv.calls.filter(c => c.path.endsWith('/uncertainty')).length, n = sureCalls();
    b.dispatchEvent(new window.Event('pointerdown', { bubbles: true }));
    $(`[data-sd="${k}"]`).dispatchEvent(new Event('change', { bubbles: true })); b.focus();
    // gedrückt halten, bis die neue Rechnung da ist: Danach kommt nichts mehr, das von selbst zeichnet
    for (let i = 0; i < 400 && !(sureCalls() > n && /Trägt sich/.test(role('wk-sure').textContent)); i++) await sleep(5);
    await sleep(20);
    const stays = b.isConnected;
    window.dispatchEvent(new window.Event('pointerup')); if (stays) b.click();
    await idle(); await sleep(80);
    t('Streuungen: Klick auf eine andere Gruppe trifft, sie bleibt mit den neuen Zahlen offen', was === 'false' && stays && fan().getAttribute('aria-expanded') === 'true' && !!$(`[data-sd-reset="${k}"]`)
      && root().querySelectorAll('[data-role="wk-sure-box"] [data-sure].fold--open').length === 1, `${was} · ${stays} · ${fan()?.getAttribute('aria-expanded')} · ${!!$(`[data-sd-reset="${k}"]`)}`);
  });
  // „zurück auf den Vorschlag“ bei der letzten eigenen Streuung: Der Abschnitt bleibt offen, der Fokus geht auf das Feld
  fresh('1');
  await visit(async () => {
    await click('[data-stage="3"]'); unfold(); await idle();
    const k = $('[data-sd]').dataset.sd;
    const field = () => $(`[data-sd="${k}"]`);
    field().focus(); input(field(), '5');
    field().dispatchEvent(new window.KeyboardEvent('keydown', { key: 'Enter', bubbles: true })); field().dispatchEvent(new Event('change', { bubbles: true }));
    await idle(); await sleep(20);
    const back = $(`[data-sd-reset="${k}"]`);
    back.focus(); back.click(); await idle(); await sleep(20);
    t('Streuungen: zurück auf den Vorschlag, der Abschnitt bleibt offen, der Fokus steht im Feld', !$('[data-sd-reset]') && visible(field()) && document.activeElement === field(), `${nameOf(document.activeElement)} · ${visible(field()) ? 'offen' : 'zu'}`);
  });
  // Der Helfer allein: gesperrt oder versteckt nach dem Zeichnen ist kein Ziel, von zwei gleichen das richtige
  {
    const box = document.createElement('div');
    document.body.appendChild(box);
    const { focusKeeper } = await import(`${JS}/lib/focus-keep.js`);
    const F = focusKeeper(box, { last: () => '#ersatz' });
    const html = (attr = '', wrap = '') => `<button id="ersatz">x</button><div ${wrap}><button data-a="1" ${attr}>eins</button><button data-a="1">zwei</button></div>`;
    const after = (n, attr, wrap) => { document.activeElement?.blur?.(); box.innerHTML = html(); box.querySelectorAll('[data-a]')[n].focus(); F.keep(() => { box.innerHTML = html(attr, wrap); }); return document.activeElement?.id || document.activeElement?.textContent; };
    t('Helfer: von zwei gleichen das richtige', after(0) === 'eins' && after(1) === 'zwei', `${after(0)} ${after(1)}`);
    t('Helfer: gesperrt nach dem Zeichnen → Ersatz', after(0, 'disabled') === 'ersatz', after(0, 'disabled'));
    t('Helfer: versteckt nach dem Zeichnen → Ersatz', after(0, '', 'hidden') === 'ersatz', after(0, '', 'hidden'));
    F.destroy(); box.remove();
  }
  // Abbrechen und neu versuchen: beide Knöpfe verschwinden mit dem Druck
  fresh('0');
  await visit(async () => {
    await click('[data-stage="3"]');
    srv.hold = true;
    input($('[data-num="budget"]'), '9000');
    for (let i = 0; i < 100 && role('wk-progress').hidden; i++) await sleep(3);
    role('wk-progress-cancel').focus(); role('wk-progress-cancel').click(); await idle();
    t('Abbrechen: der Fokus geht auf „Erneut versuchen“', document.activeElement === $('[data-act="search-again"]') && !!$('[data-act="search-again"]'), nameOf(document.activeElement));
    $('[data-act="search-again"]').click(); await sleep(10);
    t('Erneut versuchen: der Fokus geht auf „Abbrechen“', document.activeElement === role('wk-progress-cancel') && !role('wk-progress').hidden, nameOf(document.activeElement));
    srv.hold = false; srv.release(); await idle();
    t('Suche fertig: der Fokus geht auf die offene Stufe', document.activeElement === $('[data-stage="3"]'), nameOf(document.activeElement));
  });
  window.HTMLElement.prototype.focus = realFocus;
  srv.stages = null;
  localStorage.removeItem('et-wk-expert'); localStorage.removeItem('et-wk-tenant'); localStorage.removeItem('et-wk-report');
  WK.forgetWerkstatt();
}

console.log(`\n  werkstatt-seite: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
