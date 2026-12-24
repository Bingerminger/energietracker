// =====================================================================
// v3.5.0 (N1022) — Einrichtung fragt zuerst Sprache und Land, ohne Server.
// v3.14.0 (Onboarding O2) — Startbildschirm und Assistent neu.
//
// Geprüft wird der Assistent selbst (components/setup-wizard.js) in JSDOM,
// die API ist ein Stub, der jede Anfrage mitschreibt:
//   • Zuordnung der Antworten → Arten, Persona, Wohnverhältnis, Stufe (Tabelle),
//     Beispielhaushalte gegen demo-data,
//   • v3.14.0 (O6) neue Reihenfolge: Sprache → Mein Zuhause → Ansehen oder einrichten → Daten → Stufe → Fertig,
//     Pfadleiste mit benannten Stationen, je Antwort ein Satz Auswirkung, Knopf mit dem nächsten Schritt,
//     Zurück ohne Datenverlust, Abbrechen ohne Speichern, „Später weitermachen“ als Entwurf auf dem Gerät,
//   • Tank für Heizöl/Pellets freiwillig (beide leer = später), halb ausgefüllt am Feld geprüft,
//   • Schluss: erst POST /api/household/setup, dann Land, Einstellungen (laufend und einmalig getrennt), Stufe,
//   • Leer anfangen (keine Art), Sicherung dieser App, Umzug, Rechnungen, erst ansehen und weiter bei „Daten“,
//     App für Home Assistant, Triage je Zustand des Hauses, Ergänzen im eingerichteten Haus mit seinen Folgen,
//     Rolle Mitglied („Meine Einstellungen“),
//   • Beispielhaushalt: Arten sagen, Rückfrage abbrechen speichert nichts,
//   • Demo (eigener Prozess, `--demo`): „Beispielhaushalt wählen“ und „Passend zu meinem Zuhause“, kein Server.
//
// Aufruf: node tests/setup-wizard.test.mjs
// =====================================================================
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';
import { readFileSync, readdirSync } from 'node:fs';
import { spawnSync } from 'node:child_process';

const __file = fileURLToPath(import.meta.url);
const require = createRequire(import.meta.url);
const { JSDOM, VirtualConsole } = require('jsdom');
const ROOT = resolve(dirname(__file), '..');
const JS = resolve(ROOT, 'public', 'js');
const DEMO_RUN = process.argv.includes('--demo');
const BOOT_RUN = process.argv.includes('--boot');

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
};
const tick = (ms = 20) => new Promise(r => setTimeout(r, ms));
// Eine Ausnahme mitten im Ablauf (etwa ein fehlendes Feld nach einem Fehler im Assistenten) zählt als Rot mit Ergebniszeile
process.on('uncaughtException', (e) => {
  t('Ablauf ohne Ausnahme', false, String(e?.stack || e).split('\n').slice(0, 2).join(' | '));
  console.log(process.argv.includes('--demo') || process.argv.includes('--boot') ? `DEMO ${pass} ${fail}` : `\nsetup-wizard: ${pass} bestanden, ${fail} fehlgeschlagen`);
  process.exit(1);
});

// ── Umgebung ────────────────────────────────────────────────────────────
const vc = new VirtualConsole();   // „Not implemented: navigation“ (location.reload) stumm
const dom = new JSDOM(`<!DOCTYPE html><html${DEMO_RUN ? ' data-demo' : ''}><head></head><body>
  <div id="app"><header class="topbar"><div class="topbar__actions"><button id="theme-toggle"><span class="topbar__btn-icon"></span></button></div></header>
  <aside id="sidebar"><nav id="primary-nav"></nav></aside><main id="view"></main></div>
  <nav id="tabbar"></nav><div id="modal-root"></div><div id="toast-stack"></div></body></html>`,
{ url: 'http://127.0.0.1/#/settings', pretendToBeVisual: true, virtualConsole: vc });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'localStorage']) {
  try { global[k] = dom.window[k]; }
  catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}
dom.window.matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });

// Länderprofile wie GET /api/countries (Auszug; die Regeln des Servers prüft CountrySwitchTest.php)
const UBA = { 2023: 379, 2024: 353, 2025: 344 };
const COUNTRIES = [
  { code: 'DE', languages: ['de'], currency: 'EUR', timezone: 'Europe/Berlin', hdd_base_temp: 15, co2_strom: 380, co2_strom_years: UBA,
    location_name: 'Leipzig Zentrum', latitude: 51.3397, longitude: 12.3731, gas_cv_unit: 'kwh' },
  { code: 'AT', languages: ['de'], currency: 'EUR', timezone: 'Europe/Vienna', hdd_base_temp: 15, co2_strom: 103,
    location_name: 'Wien', latitude: 48.2082, longitude: 16.3738, gas_cv_unit: 'kwh' },
  { code: 'GB', languages: ['en'], currency: 'GBP', timezone: 'Europe/London', hdd_base_temp: 15.5, co2_strom: 217,
    location_name: 'London', latitude: 51.5074, longitude: -0.1278, gas_cv_unit: 'mj' },
];
const DEFAULTS = { language: 'de', country: 'DE', currency: 'EUR', timezone: 'Europe/Berlin', hdd_base_temp: 15, co2_strom: 380,
  co2_strom_years: UBA, location_name: 'Leipzig Zentrum', latitude: 51.3397, longitude: 12.3731, gas_cv_unit: 'kwh',
  active_utilities: ['gas', 'strom', 'wasser'], setup_pending: true, setup_persona: null, ui_level: 'expert', update_check: false };
let settings = { ...DEFAULTS };
const calls = [];
// alle neun Arten in der Reihenfolge der SSOT (Config\Utilities)
const UTILS = [['gas', 'Gas', 'Gas', 'm³'], ['strom', 'Strom', 'Electricity', 'kWh'], ['wasser', 'Wasser', 'Water', 'm³'],
  ['fernwaerme', 'Fernwärme', 'District heating', 'kWh'], ['heizoel', 'Heizöl', 'Heating oil', 'L'], ['pellets', 'Holzpellets', 'Wood pellets', 'kg'],
  ['pv_einspeisung', 'PV-Einspeisung', 'PV feed-in', 'kWh'], ['pv_erzeugung', 'PV-Erzeugung', 'PV generation', 'kWh'], ['waerme', 'Heizwärme', 'Heat', 'kWh']];
const utilitiesFor = (lang) => UTILS.map(([key, de, en, unit]) => ({ key, label: lang === 'en' ? en : de, unit, icon: '' }));
const json = (data, status = 200) => new Response(JSON.stringify(status < 400 ? { success: true, data } : data), { status, headers: { 'Content-Type': 'application/json' } });
// Haus im Stub: leer oder mit Daten (GET /api/demo/status, /api/diagnostics, /api/meters-overview)
let house = { empty: true, marker: null, utilities: {}, meters: [] };
let setupFails = null;   // POST /api/household/setup antwortet einmal mit diesem Fehler
let demoEmpty = true;
// v3.14.0 (O6) — Personen und Termine, die das Ergänzen als „bleibt“ nennt
let peopleCount = 0;
let remindersCount = 0;

let countriesFailOnce = true;
global.fetch = dom.window.fetch = async (url, opts = {}) => {
  const u = String(url);
  const loc = u.match(/public\/locales\/([a-z]+)\.json$/);
  if (loc) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${loc[1]}.json`), 'utf8'), { status: 200 });
  const method = opts.method || 'GET';
  const lang = opts.headers?.['X-ET-Language'] || 'de';
  // Demo: Abzug unter demo-api/ (lib/demo-mode.js)
  const idx = u.match(/demo-api\/index-([a-z]+)\.json$/);
  if (idx) return new Response(JSON.stringify({ '/api/settings': 's.json', '/api/utilities': `u-${idx[1]}.json`, '/api/countries': 'c.json' }), { status: 200 });
  const rf = u.match(/demo-api\/r\/(.+)$/);
  if (rf) {
    calls.push({ method: 'GET', path: 'demo:' + rf[1] });
    const f = rf[1];
    return json(f === 's.json' ? settings : f === 'c.json' ? COUNTRIES : utilitiesFor(f.slice(2, 4)));
  }
  if (/demo-api\//.test(u)) return new Response('{}', { status: 404 });
  const path = u.replace(/^.*api\.php/, '');
  const body = opts.body ? JSON.parse(opts.body) : null;
  calls.push({ method, path, body, lang });
  if (path === '/api/settings' && method === 'GET') return json(settings);
  if (path === '/api/settings' && method === 'PATCH') { settings = { ...settings, ...body }; return json(settings); }
  if (path === '/api/settings/country' && method === 'POST') {
    const p = COUNTRIES.find(c => c.code === body.country);
    const { code, languages, ...values } = p;
    settings = body.profile === false ? { ...settings, country: code } : { ...settings, ...values, co2_strom_years: values.co2_strom_years ?? [], country: code };
    return json(settings);
  }
  // v3.5.1 — der erste Abruf scheitert (wie beim Erststart beobachtet); der Assistent lädt nach
  if (path === '/api/countries' && countriesFailOnce) { countriesFailOnce = false; return new Response('{"success":false}', { status: 500 }); }
  if (path === '/api/countries') return json(COUNTRIES);
  if (path === '/api/utilities') return json(utilitiesFor(lang));
  if (path === '/api/session') return json({ mode: 'off', authenticated: true });
  if (path === '/api/demo/status') return json({ available: true, is_empty: demoEmpty && house.empty, personas: [], household: house.marker });
  if (path === '/api/diagnostics') return json({ utilities: house.utilities });
  if (path === '/api/meters-overview') return json({ utilities: [...new Set(house.meters.map(m => m.utility))].map(u => ({ utility: u, meters: house.meters.filter(m => m.utility === u), groups: [] })) });
  if (path === '/api/summary') throw new Error('Der Assistent fragt /api/summary nicht ab (zu langsam mit großen Haushalten)');
  if (path === '/api/inbox') return json({ provider: null, entries: [] });
  if (path === '/api/household/setup' && method === 'POST') {
    if (setupFails) { const e = setupFails; setupFails = null; return json(e, 400); }
    return json({ created: [], existing: [], active_utilities: body.utilities });
  }
  if (path === '/api/demo/import' && method === 'POST') return json({ auto_snapshot_before_restore: null, persona: body.persona });
  if (path === '/api/session/me') return json({ id: 'u1', prefs: body });
  if (path === '/api/people') return json(Array.from({ length: peopleCount }, (_, i) => ({ id: `p${i}`, name: `Person ${i}` })));
  if (path === '/api/reminders') return json(Array.from({ length: remindersCount }, (_, i) => ({ id: `r${i}` })));
  return json(null);
};

if (BOOT_RUN) {
  // ── Start der App: englische Installation mit Stufe „Erfahren“ ────────
  // (Zustand nach der Einrichtung). Die Seitenleiste nennt die Verbrauchsarten
  // englisch — bis v3.4 holte der Stufenwechsel sie noch vor dem Katalog,
  // also mit „de“ (app.js: applyLevel erst nach initI18n).
  settings = { ...DEFAULTS, language: 'en', ui_level: 'advanced', setup_pending: false };
  dom.window.scrollTo = () => {};
  await import(`${JS}/app.js`);
  for (let i = 0; i < 50 && !/Electricity|Strom/.test(document.getElementById('primary-nav')?.textContent || ''); i++) await tick(40);
  await tick(200);
  const nav = document.getElementById('primary-nav')?.textContent.replace(/\s+/g, ' ') || '';
  t('Start: Seitenleiste in der Sprache der Installation, auch mit Stufe „Erfahren“', /Electricity/.test(nav) && !/Strom|Wasser/.test(nav), nav.slice(0, 80));
  t('… Stufe gilt', document.documentElement.getAttribute('data-level') === 'advanced');
  t('… ohne Einrichtung kein Startbildschirm', !document.querySelector('#modal-root .modal'));
  console.log(`DEMO ${pass} ${fail}`);
  process.exit(fail ? 1 : 0);
}

const i18n = await import(`${JS}/lib/i18n.js`);
await i18n.initI18n('de');
const state = await import(`${JS}/state.js`);
const W = await import(`${JS}/components/setup-wizard.js`);
const levels = await import(`${JS}/lib/levels.js`);

const modal = () => document.querySelector('#modal-root .modal');
const q = (sel) => modal()?.querySelector(sel);
const qa = (sel) => [...(modal()?.querySelectorAll(sel) || [])];
const next = () => q('[data-act="next"]').click();
const change = (el, value) => { el.value = value; el.dispatchEvent(new dom.window.Event('change', { bubbles: true })); };
const type = (el, value) => { el.value = value; el.dispatchEvent(new dom.window.Event('input', { bubbles: true })); };
const fact = (key) => q(`[data-fact="${key}"] dd`)?.textContent || '';
const writes = () => calls.filter(c => c.method !== 'GET');
const progress = () => q('[data-role="progress"]')?.textContent || '';
const step = () => q('[data-role="setup-body"]')?.dataset.step;
const nextText = () => q('[data-act="next"]')?.textContent || '';
const open = async (opts = {}) => {
  state.invalidateSettings();
  await W.openSetupWizard(opts);
  await tick();
};
const closeAll = async () => { while (modal()) { modal().querySelector('.modal__close')?.click(); await tick(30); } };
const click = async (sel) => { q(sel)?.click(); await tick(60); };

/** v3.14.0 (O6) — Zustand des Hauses wie GET /api/settings `household_state` (HouseholdService::state). */
const withState = (st, extra = {}) => ({ ...DEFAULTS, ...extra,
  household_state: { state: st, basics_done: 0, basics_total: 1, set_up: st === 'new' ? [] : ['wizard'], connections: extra.connections || [] } });
const paths = () => qa('[data-role="start-paths"] [data-act]').map(b => b.dataset.act).join();
const bar = () => qa('[data-role="step-bar"] [data-station]').map(li => `${li.dataset.station}${li.classList.contains('is-now') ? '*' : li.classList.contains('is-done') ? '+' : ''}`).join(' ');

// v3.14.0 (O7) — Karte gleich Code: den echten Assistenten je Modus durchgehen (ohne abzuschließen) und je Schritt festhalten,
// welche Schritte er zeigt, welche Stationen die Leiste nennt und wie sie heißen; verglichen mit lib/onboarding-map.js
const M = await import(`${JS}/lib/onboarding-map.js`);
const noIcon = () => qa('button, a.btn').filter(b => !b.querySelector('svg')).map(b => b.dataset.act || b.className || b.textContent.trim()).join(', ');
const nextWord = () => i18n.t('setup.nextTo', { step: '' }).trim();
const walk = async (answer) => {
  const seen = [];
  const known = {};   // Antworten, die den Weg verzweigen (look, source), soweit gegeben
  for (let i = 0; i < 12; i++) {
    const st = step();
    if (!W.STEP_STATION[st]) break;
    const before = { ...known };
    const lis = qa('[data-role="step-bar"] [data-station]');
    seen.push({ step: st, stations: lis.map(li => li.dataset.station), now: lis.filter(li => li.getAttribute('aria-current') === 'step').map(li => li.dataset.station).join(),
      labels: lis.map(li => li.querySelector('.setup-path__name')?.textContent), titles: lis.map(li => li.querySelector('[title]')?.getAttribute('title')),
      states: lis.map(li => li.dataset.state), back: lis.filter(li => li.querySelector('button[data-act="station"] use[href="#i-haken"]')).map(li => li.dataset.station),
      sr: lis.every(li => li.querySelector('.sr-only')?.textContent.endsWith(i18n.t('setup.path.state.' + li.dataset.state))), noIcon: noIcon(), before });
    await answer(st);
    await tick();
    // v3.14.0 (O8) — was der Schritt sagt: Frage, ganzer Text (mit ⓘ), Auswirkung der gewählten Antwort
    Object.assign(seen[seen.length - 1], { question: flat(q('.setup__question')), body: flat(q('[data-role="setup-body"]')), effect: flat(q('[data-role="setup-effect"]')),
      nextLabel: nextText() });   // v3.14.0 — was „Weiter: …“ nennt
    for (const k of ['look', 'source']) { const v = q(`input[name="setup-${k}"]:checked`)?.value; if (v) known[k] = v; }
    if (!nextText().startsWith(nextWord()) || q('[data-act="next"]').disabled) break;   // letzter Schritt: nicht abschließen
    next(); await tick();
  }
  return seen;
};
const pick = (name, value) => { const el = q(`input[name="${name}"][value="${value}"]`); if (el && !el.checked) el.click(); };
/** v3.14.0 (O8) — Text ohne Auszeichnung und Leerraum (wie die Karte ihn ohne Marken sagt). */
const flat = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
const plainText = (s) => String(s).replace(/\*\*/g, '').replace(/`/g, '').replace(/\s+/g, ' ').trim();
/** Ein Satz der Karte als Muster: Parameter des Katalogs (`{list}`) stehen für beliebigen Text. */
const pattern = (key) => new RegExp('^' + plainText(i18n.t(key)).replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/\\\{[a-zA-Z]+\\\}/g, '.+') + '$');
/**
 * v3.14.0 (O8) — Karte gleich Code, Texte: Der Assistent stellt je Schritt die Frage der Karte, zeigt ihre Erklärungen
 * (soweit sie keine eigenen der Karte sind, `onboarding.map.`), und die Auswirkung unter der Wahl ist ein Satz der Karte.
 */
const checkText = (label, seen) => {
  const steps = seen.filter(s => M.STEPS[s.step]?.questionKey);
  t(`Karte gleich Code: ${label} — je Schritt die Frage der Karte`, steps.length > 0 && steps.every(s => s.question === plainText(i18n.t(M.STEPS[s.step].questionKey))),
    steps.filter(s => s.question !== plainText(i18n.t(M.STEPS[s.step].questionKey))).map(s => `${s.step}: ${s.question}`).join(' | '));
  const own = (ref) => M.mapKeys(ref)[0].startsWith('onboarding.map.');
  const infoMiss = steps.flatMap(s => M.STEPS[s.step].info.filter(i => !own(i) && !s.body.includes(plainText(M.mapText(i, i18n.t)))).map(i => `${s.step}: ${M.mapKeys(i)[0]}`));
  t(`… die Erklärungen der Karte stehen im Schritt (hinter ⓘ)`, infoMiss.length === 0, infoMiss.join(' | '));
  const effMiss = steps.filter(s => s.effect && !M.STEPS[s.step].answers.some(a => !own(a.effect) && pattern(M.mapKeys(a.effect)[0]).test(s.effect))).map(s => `${s.step}: ${s.effect}`);
  t(`… die Auswirkung unter der Wahl ist ein Satz der Karte`, effMiss.length === 0, effMiss.join(' | '));
  const lv = steps.find(s => s.step === 'level');
  t(`… „Stufe“: jede Antwort mit ihrer Beschreibung`, !lv || M.STEPS.level.answers.every(a => lv.body.includes(plainText(i18n.t(a.effect)))));
};
const check = (label, mode, answers, seen) => {
  const want = M.stepsOf(mode, answers);
  const stationsAt = (s) => M.stationsOf(M.stepsOf(mode, s.before));
  t(`Karte gleich Code: ${label} — Schritte genau in der Reihenfolge der Karte`, seen.map(s => s.step).join() === want.join(), `${seen.map(s => s.step).join()} / ${want.join()}`);
  t(`… Leiste zeigt je Schritt genau die Stationen der Karte, „jetzt“ die des Schritts`,
    seen.length > 0 && seen.every(s => s.stations.join() === stationsAt(s).join() && s.now === M.STEPS[s.step].station), JSON.stringify(seen.map(s => [s.step, s.stations.join(), s.now])));
  t(`… Kurzname in der Leiste, Langname als title (aus der Karte)`, seen.every(s => s.stations.every((id, i) => s.labels[i] === i18n.t(M.stationNames(mode, id).labelKey)
    && s.titles[i] === i18n.t(M.stationNames(mode, id).titleKey))), JSON.stringify(seen[0]?.labels));
  t(`… erledigt vor „jetzt“ (Knopf zurück mit Haken), danach „kommt“; Zustand auch als Text`, seen.every(s => {
    const k = s.stations.indexOf(s.now);
    return s.states.every((x, i) => x === (i < k ? 'done' : i === k ? 'now' : 'next')) && s.back.join() === s.stations.slice(0, k).join() && s.sr;
  }), JSON.stringify(seen.map(s => s.states.join(''))));
  t(`… jeder Knopf mit Grafik (Fuß, Wege, Stationen, ⓘ)`, seen.every(s => !s.noIcon), seen.map(s => s.noIcon).filter(Boolean).join(' | '));
  // v3.14.0 — „Weiter: …“ nennt die nächste Station mit dem Namen der Leiste (Langname); innerhalb einer Station den Schritt
  const nextMiss = seen.slice(0, -1).filter((s, i) => {
    const to = seen[i + 1].step;
    const key = M.STEPS[to].station !== M.STEPS[s.step].station ? M.stationNames(mode, M.STEPS[to].station).titleKey : `setup.step.${to}`;
    return s.nextLabel !== i18n.t('setup.nextTo', { step: i18n.t(key) });
  }).map(s => `${s.step}: ${s.nextLabel}`);
  t(`… „Weiter“ nennt die nächste Station wie die Leiste (in einer Station den nächsten Schritt)`, seen.length > 1 && nextMiss.length === 0, nextMiss.join(' | '));
  if (mode !== 'member') checkText(label, seen);
};

if (DEMO_RUN) {
  // ── Demo (D21): Stufe 1 „Beispielhaushalt wählen“, Stufe 2 „Passend zu meinem Zuhause“; nichts an einen Server ──
  t('Demo: Weg Beispielhaushalt mit zwei Schritten', W.setupSteps().join() === 'household,level', W.setupSteps().join());
  await open({ firstRun: true });
  t('Demo: Startbildschirm mit „Beispielhaushalt wählen“ und „Passend zu meinem Zuhause“', paths() === 'path-demo,path-demo-home'
    && q('[data-act="path-demo"]')?.textContent.includes(i18n.t('start.demoPick.title'))
    && q('[data-act="path-demo-home"]')?.textContent.includes(i18n.t('start.demoHome.title')) && !q('[data-role="start-more"]'), paths());
  // v3.5.1 — das Land als Text, kein gesperrtes Auswahlfeld (wirkte wie ein Fehler)
  t('Demo: Sprache wählbar, Land des Beispielhaushalts als Hinweis', q('#start-lang')?.options.length === Object.keys(i18n.getLanguages()).length
    && !!q('#setup-country-demo')?.textContent && q('#setup-country-demo')?.tagName === 'P' && !q('select[disabled]'));
  t('Demo: keine Abfrage an einen Server (Status, Zählung)', !calls.some(c => /demo\/status|diagnostics|meters-overview/.test(c.path)), JSON.stringify(calls.map(c => c.path)));
  change(q('#start-lang'), 'en');
  await tick(80);
  t('Demo: Sprache gilt sofort', q('.setup__question')?.textContent === 'How would you like to start?' && i18n.getLocale() === 'en');
  await click('[data-act="path-demo"]');
  t('Demo Stufe 1: Schritt 1 von 2 · Beispielhaushalt', progress() === 'Step 1 of 2 · Sample household' && qa('input[name="setup-household"]').length === W.PERSONAS.length, progress());
  t('Demo: nichts vorgewählt, ohne Wahl kein Weiter', !q('input[name="setup-household"]:checked') && q('[data-act="next"]').disabled);
  t('Demo: kein „Später weitermachen“ (die Demo merkt sich nichts Halbes)', q('[data-act="later"]')?.hidden === true);
  // v3.5.1 — nach der Wahl bleibt der Fokus an der gewählten Karte, nicht an der ersten
  q('input[name="setup-household"][value="eigenheim-modern"]').click(); await tick();
  t('Demo: Fokus bleibt an der gewählten Karte', document.activeElement === q('input[name="setup-household"][value="eigenheim-modern"]')
    && q('.setup-choice--on input')?.value === 'eigenheim-modern');
  t('Demo: Hinweis „nichts gespeichert“ statt Sicherung', !!q('[data-role="household-demo"]') && !q('[data-role="household-safe"]'));
  q('input[name="setup-household"][value="mieterin"]').click(); await tick();
  t('Demo: nennt den Saldo auf jeder Seite', q('[data-role="setup-saldo"]')?.textContent === i18n.t('setup.summary.saldoDemo'));
  next(); await tick();
  t('Demo: Schritt 2 Stufe, Vorschlag des Haushalts vorgewählt', step() === 'level' && q('input[name="setup-level"]:checked')?.value === 'beginner'
    && q('[data-role="level-suggested"]')?.closest('label')?.querySelector('input')?.value === 'beginner');
  t('Demo: am Ende der Hinweis, wie man installiert (mit Link)', !!q('[data-role="demo-install"] a[href*="installation"]'), q('[data-role="demo-install"]')?.innerHTML);
  t('Demo: letzter Knopf heißt wie der Weg', nextText() === i18n.t('start.demo.title'), nextText());
  calls.length = 0;
  next(); await tick(80);
  t('Demo: Sprache je Gerät gemerkt (et-demo-lang)', localStorage.getItem('et-demo-lang') === 'en', localStorage.getItem('et-demo-lang'));
  t('Demo: Haushalt und Stufe im Browser', localStorage.getItem('et-demo-persona') === 'mieterin' && localStorage.getItem('et-demo-level') === 'beginner');
  t('Demo: kein Schreibzugriff an einen Server', writes().length === 0, JSON.stringify(writes()));
  // Stufe 2: erst „Mein Zuhause“, dann der passende Haushalt (vorgewählt, die übrigen bleiben wählbar)
  localStorage.removeItem('et-demo-persona');
  await open({ firstRun: true });
  await click('[data-act="path-demo-home"]');
  t('Demo Stufe 2: Schritt 1 von 3 · Mein Zuhause', progress() === 'Step 1 of 3 · My home' && step() === 'home', progress());
  q('input[name="setup-home"][value="house"]').click(); await tick(); next(); await tick();
  q('input[name="setup-heating"][value="heat_pump"]').click(); await tick();
  q('input[name="setup-extra"][value="pv"]').click(); await tick();
  t('Demo Stufe 2: kein Tank, keine Frage nach Daten', !q('[data-tank]') && !W.setupSteps('demo-home').includes('source'));
  next(); await tick();
  t('Demo Stufe 2: der passende Haushalt vorgewählt und markiert, die übrigen wählbar', step() === 'household'
    && q('input[name="setup-household"]:checked')?.value === 'eigenheim-modern' && !!q('[data-role="household-match"]')
    && qa('input[name="setup-household"]').length === W.PERSONAS.length, q('input[name="setup-household"]:checked')?.value);
  next(); await tick(); next(); await tick(80);
  t('Demo Stufe 2: der passende Haushalt im Browser', localStorage.getItem('et-demo-persona') === 'eigenheim-modern' && writes().length === 0);
  // v3.14.0 — in der Demo wird nichts angelegt (die Antworten wählen nur den Beispielhaushalt): keine Unterfrage
  // Heizquelle und kein Satz „Am Schluss legen wir an“ (eine Frage ohne Wirkung stellt der Assistent nicht)
  localStorage.removeItem('et-demo-persona');
  await open({ firstRun: true });
  await click('[data-act="path-demo-home"]');
  q('input[name="setup-home"][value="rent"]').click(); await tick(); next(); await tick();
  q('input[name="setup-heating"][value="waerme"]').click(); await tick();
  const atSchluss = plainText(i18n.t('setup.effect.utilities', { list: '' })).split(':')[0];
  const demoUtil = flat(q('[data-role="setup-body"]'));
  t('Demo Stufe 2 (Heizwärme): keine Unterfrage Heizquelle, kein „Am Schluss legen wir an“', step() === 'utilities' && !q('[data-role="heat-source"]')
    && !demoUtil.includes(atSchluss) && !demoUtil.includes(i18n.t(M.STEPS.utilities.more.find(m => m.id === 'heatSource').questionKey)), demoUtil.slice(0, 160));
  q('input[name="setup-heating"][value="gas"]').click(); await tick();
  t('Demo Stufe 2 (Gas): kein „Am Schluss legen wir an“', !flat(q('[data-role="setup-body"]')).includes(atSchluss));
  await closeAll();
  // v3.14.0 — ebenso keine Tankfelder bei Heizöl und Holzpellets (Größe, Anfangsbestand): In der Demo entsteht kein Tank.
  // Der Weg geht bis zur Wahl des Beispielhaushalts, „Weiter“ hängt also an keinem Feld, das nicht zu sehen ist.
  for (const fuel of ['heizoel', 'pellets']) {
    localStorage.removeItem('et-demo-persona');
    await open({ firstRun: true });
    await click('[data-act="path-demo-home"]');
    q('input[name="setup-home"][value="house"]').click(); await tick(); next(); await tick();
    q(`input[name="setup-heating"][value="${fuel}"]`).click(); await tick();
    const body = flat(q('[data-role="setup-body"]'));
    const noTank = step() === 'utilities' && q('input[name="setup-heating"]:checked')?.value === fuel && !q('[data-tank]')
      && !q('input[name^="setup-tank-"]') && !body.includes(i18n.t('meters.modal.initialStock', { unit: '' }).split('(')[0].trim());
    next(); await tick();
    t(`Demo Stufe 2 (${fuel}): keine Tankfelder (Größe, Anfangsbestand), „Weiter“ führt zur Wahl des Beispielhaushalts`,
      noTank && step() === 'household' && writes().length === 0, `${step()} ${body.slice(0, 200)}`);
    await closeAll();
  }
  // v3.14.0 — passend auch zur Heizung: Haus mit Pellets → „Erst einmal alles ansehen“ (nur dort ein Tank), nicht die Gasheizung
  localStorage.removeItem('et-demo-persona');
  await open({ firstRun: true });
  await click('[data-act="path-demo-home"]');
  q('input[name="setup-home"][value="house"]').click(); await tick(); next(); await tick();
  q('input[name="setup-heating"][value="pellets"]').click(); await tick();
  next(); await tick();
  t('Demo Stufe 2: Haus mit Pellets → alles ansehen vorgewählt und markiert', step() === 'household'
    && q('input[name="setup-household"]:checked')?.value === 'showcase'
    && !!q('input[name="setup-household"][value="showcase"]')?.closest('label')?.querySelector('[data-role="household-match"]'),
    q('input[name="setup-household"]:checked')?.value);
  await closeAll();
  // Später ohne Wahl: das Schaufenster, sonst käme die Frage bei jedem Besuch wieder
  localStorage.removeItem('et-demo-persona');
  await open({ firstRun: true });
  await click('[data-act="skip"]');
  t('Demo: Später ohne Wahl → Schaufenster', localStorage.getItem('et-demo-persona') === 'showcase');
  // v3.14.0 — „Anderer Beispielhaushalt“ in der Demo: der geladene markiert „geladen“, nicht als Ziel vorgewählt
  localStorage.setItem('et-demo-persona', 'mieterin');
  await open({ start: 'demo' });
  const demoLoaded = qa('[data-role="household-loaded"]');
  t('Demo: Anderer Beispielhaushalt — der geladene ist markiert „geladen“, nichts vorgewählt, ohne Wahl kein Weiter', step() === 'household'
    && demoLoaded.length === 1 && demoLoaded[0].closest('label')?.querySelector('input')?.value === 'mieterin'
    && !q('input[name="setup-household"]:checked') && q('[data-act="next"]').disabled, `${step()} ${demoLoaded.length} ${q('input[name="setup-household"]:checked')?.value}`);
  await closeAll();
  // v3.14.0 (O7) — Karte gleich Code in der öffentlichen Demo: Stufe 1 und Stufe 2
  localStorage.removeItem('et-demo-persona');
  await open({ firstRun: true });
  t('Demo: Startbildschirm, jeder Knopf mit Grafik', !noIcon(), noIcon());
  await click('[data-act="path-demo"]');
  check('Demo Stufe 1', 'demo', {}, await walk(async (st) => { if (st === 'household') pick('setup-household', 'mieterin'); }));
  await closeAll();
  await open({ firstRun: true });
  await click('[data-act="path-demo-home"]');
  check('Demo Stufe 2', 'demo-home', {}, await walk(async (st) => {
    if (st === 'home') pick('setup-home', 'house');
    if (st === 'utilities') pick('setup-heating', 'gas');
  }));
  await closeAll();
  console.log(`DEMO ${pass} ${fail}`);
  process.exit(fail ? 1 : 0);
}

// ── Zuordnung der Antworten ─────────────────────────────────────────────
console.log('Zuordnung der Antworten');
const A = (o) => ({ ...W.freshAnswers(), ...o });
const sorted = (l) => [...l].sort().join();
const rows = [
  // [Antworten, Arten, Persona, Wohnverhältnis, Stufe, Hinweis Experte]
  [{ home: 'house', water: true, heating: 'pellets' }, 'pellets,strom,wasser', 'eigenheim-klassisch', 'eigentum', 'advanced', false],
  [{ home: 'rent', water: true, heating: 'waerme' }, 'strom,waerme,wasser', 'mieterin', 'miete', 'beginner', false],
  [{ home: 'flat', heating: 'fernwaerme' }, 'fernwaerme,strom', 'etw-fernwaerme', 'eigentum', 'beginner', false],
  [{ home: 'house', heating: 'gas', water: true }, 'gas,strom,wasser', 'eigenheim-klassisch', 'eigentum', 'advanced', false],
  [{ home: 'house', heating: 'heizoel' }, 'heizoel,strom', 'eigenheim-klassisch', 'eigentum', 'advanced', false],
  [{ home: 'house', heating: 'heat_pump', pv: true, battery: true, power: false }, 'pv_einspeisung,pv_erzeugung,strom', 'eigenheim-modern', 'eigentum', 'advanced', true],
  [{ home: 'house', heating: 'heat_pump' }, 'strom', 'eigenheim-modern', 'eigentum', 'advanced', false],
  [{ home: 'house', heating: 'gas', ev: true, power: false }, 'gas,strom', 'eigenheim-modern', 'eigentum', 'advanced', false],
  [{ home: 'rent', heating: 'none', power: true }, 'strom', 'mieterin', 'miete', 'beginner', false],
  [{ home: 'flat', heating: 'heat_pump', pv: true, battery: true }, 'pv_einspeisung,pv_erzeugung,strom', 'etw-fernwaerme', 'eigentum', 'advanced', true],
  // v3.14.0 (O6) — Vorschlag aus 2 und 4; v3.15.0 (#104, L-A3 F9): Home Assistant als laufender Weg schlägt keine Stufe
  // mehr vor (bis v3.14 „Erfahren“), er schaltet „Technik und Anbindungen zeigen“ ein
  [{ home: 'rent', heating: 'none', flow: 'ha' }, 'strom', 'mieterin', 'miete', 'beginner', false],
  [{ home: 'house', heating: 'gas', flow: 'ha' }, 'gas,strom', 'eigenheim-klassisch', 'eigentum', 'advanced', false],
  // v3.14.0 — Balkonkraftwerk: nur die PV-Erzeugung (kein Einspeisezähler), Strom fest an; Persona und Stufe wie ohne
  [{ home: 'rent', heating: 'waerme', balcony: true, power: false }, 'pv_erzeugung,strom,waerme', 'mieterin', 'miete', 'beginner', false],
  [{ home: 'house', heating: 'gas', balcony: true }, 'gas,pv_erzeugung,strom', 'eigenheim-klassisch', 'eigentum', 'advanced', false],
];
for (const [ans, utils, persona, tenancy, level, hint] of rows) {
  const a = A(ans);
  const got = [sorted(W.utilitiesFor(a)), W.personaFor(a), W.tenancyFor(a), W.suggestLevel(a).level, W.suggestLevel(a).expertHint];
  t(`${JSON.stringify(ans)} → ${utils} · ${persona} · ${tenancy} · ${level}${hint ? ' + Experte' : ''}`,
    JSON.stringify(got) === JSON.stringify([sorted(utils.split(',')), persona, tenancy, level, hint]), JSON.stringify(got));
}
t('Wärmepumpe wird nicht zur Heizwärme (Lektion 88: zählte neben dem WP-Strom)', !W.utilitiesFor(A({ heating: 'heat_pump' })).includes('waerme'));
t('Speicher allein legt keine Art an', sorted(W.utilitiesFor(A({ battery: true, power: false, heating: 'none' }))) === '');
t('Strom ist Pflicht mit Wärmepumpe, PV oder E-Auto, sonst abwählbar', W.powerRequired(A({ heating: 'heat_pump' })) && W.powerRequired(A({ pv: true }))
  && W.powerRequired(A({ ev: true })) && !W.powerRequired(A({ heating: 'gas', battery: true })));
// v3.14.0 — Balkonkraftwerk als eigene Wahl neben „Photovoltaik“ (#100): nur die Erzeugung mit dem Haken am Zähler
t('Balkonkraftwerk: eigene Wahl gleich nach Photovoltaik, Strom fest an, nur PV-Erzeugung, Haken für den neuen Zähler',
  W.EXTRAS.join() === 'pv,balcony,battery,ev' && W.powerRequired(A({ balcony: true, heating: 'gas' }))
  && sorted(W.utilitiesFor(A({ balcony: true, heating: 'none', power: false }))) === 'pv_erzeugung,strom'
  && W.plugInFor(A({ balcony: true })) === true && W.plugInFor(A({})) === false && W.freshAnswers().balcony === false);
t('… PV-Anlage geht vor (beide gewählt: Einspeisung und Erzeugung, kein Haken)', sorted(W.utilitiesFor(A({ pv: true, balcony: true }))) === 'pv_einspeisung,pv_erzeugung,strom'
  && W.plugInFor(A({ pv: true, balcony: true })) === false);
t('… keine Ausstattung „PV“ (sonst belegte das Messkonzept eine Einspeisung vor), Speicher bleibt eigene Antwort',
  W.equipmentFor(A({ balcony: true })).join() === '' && W.equipmentFor(A({ balcony: true, battery: true })).join() === 'battery');
t('ohne Antwort auf „Wie wohnst du?“: keine Persona, kein Wohnverhältnis', W.personaFor(A({})) === null && W.tenancyFor(A({})) === null);
t('Tank nur für eine gewählte Lieferart ohne Zähler, nur Verwalter', W.tanksNeeded(A({ heating: 'pellets' })).join() === 'pellets'
  && W.tanksNeeded(A({ heating: 'pellets' }), new Set(['pellets'])).length === 0 && W.tanksNeeded(A({ heating: 'heizoel' }), new Set(), false).length === 0
  && W.tanksNeeded(A({ heating: 'gas' })).length === 0);
// v3.14.0 (O6, E1) — umbenannt (bis dahin „… Größe > 0, Bestand ≥ 0, Komma erlaubt“, leer hieß „fehlt“): beide leer = später
t('Tankangaben wie der Server: Größe > 0, Bestand ≥ 0, Komma erlaubt; beide leer heißt später', W.tankInput({ capacity: '6000', initial: '2000,5' }).missing.length === 0
  && W.tankInput({ capacity: '6000', initial: '2000,5' }).initial === 2000.5 && W.tankInput({ capacity: '0', initial: '0' }).missing.join() === 'capacity'
  && W.tankInput({ capacity: '', initial: '' }).later && W.tankInput({ capacity: '', initial: '' }).missing.length === 0
  && W.tankInput({ capacity: '', initial: '5' }).missing.join() === 'capacity' && W.tankInput({}).later && W.tankInput({ capacity: '1', initial: '0' }).missing.length === 0);
// v3.14.0 (Tor) — Bestand an einem früheren Tag wie der Server (HouseholdService::earlierOf), mit festem Tag
{
  const T = '2026-12-04';
  const tk = (e) => W.tankInput({ capacity: '3000', initial: '1500', ...e }, T);
  t('Früherer Bestand: beide oder keins, Tag vor heute (heute und morgen nicht), ab 1900, Bestand ab 0 und höchstens 2 % über der Größe; mit ihm kein Tank für später',
    JSON.stringify(tk({ earlierStock: '2000', earlierDate: '2026-12-03' }).earlier) === '{"date":"2026-12-03","stock":2000}'
    && tk({}).earlier === null && tk({ earlierStock: '', earlierDate: '' }).missing.length === 0
    && tk({ earlierStock: '2000', earlierDate: '2026-12-04' }).missing.join() === 'earlier_not_before'
    && tk({ earlierStock: '2000', earlierDate: '2026-12-05' }).missing.join() === 'earlier_not_before'
    && tk({ earlierStock: '2000', earlierDate: '1899-12-31' }).missing.join() === 'earlierDate'
    && tk({ earlierStock: '2000' }).missing.join() === 'earlierDate' && tk({ earlierDate: '2026-11-01' }).missing.join() === 'earlierStock'
    && tk({ earlierStock: '-1', earlierDate: '2026-11-01' }).missing.join() === 'earlierStock'
    && tk({ earlierStock: '3060', earlierDate: '2026-11-01' }).missing.length === 0 && tk({ earlierStock: '3100', earlierDate: '2026-11-01' }).missing.join() === 'earlier_above'
    && W.tankInput({ earlierStock: '2000', earlierDate: '2026-11-01' }, T).later === false
    && W.tankInput({ earlierStock: '2000', earlierDate: '2026-11-01' }, T).missing.join() === 'capacity,initial');
}
// v3.14.0 (O6) — umbenannt (bis dahin „Weiter mit Daten: … mit Zählern bleiben, leere Liste heißt alle“): Ergänzen behält alle
t('Ergänzen: jede eingeschaltete Art, die die Antworten nicht nennen, bleibt', W.keptUtilities(['gas', 'strom'], new Set(['gas', 'strom']), ['strom']).join() === 'gas'
  && W.keptUtilities(['gas', 'wasser'], new Set(['strom']), ['strom']).join() === 'gas,wasser' && W.keptUtilities([], new Set(['heizoel']), ['strom']).length === 0);
{
  const fromModern = W.answersFromHousehold({ active_utilities: ['strom', 'pv_einspeisung', 'pv_erzeugung', 'waerme'], setup_persona: 'eigenheim-modern', wohnverhaeltnis: 'eigentum' },
    { roles: new Set(['heat_pump', 'heat_pump_output', 'battery_charge', 'ev_charger']) });
  t('Antworten aus dem Haushalt: Wärmemenge der Wärmepumpe ist keine Heizung, Rollen geben Speicher und E-Auto', fromModern.home === 'house'
    && fromModern.heating === 'heat_pump' && fromModern.pv && fromModern.battery && fromModern.ev && fromModern.power && !fromModern.water, JSON.stringify(fromModern));
  const fromRent = W.answersFromHousehold({ active_utilities: ['strom', 'wasser', 'waerme'], wohnverhaeltnis: 'miete' });
  t('… zur Miete mit Wärmezähler', fromRent.home === 'rent' && fromRent.heating === 'waerme' && fromRent.water, JSON.stringify(fromRent));
  t('… ohne Heizart: keine eigene', W.answersFromHousehold({ active_utilities: ['strom'] }).heating === 'none');
  {
    const all = ['gas', 'strom', 'wasser', 'heizoel'];
    const untouched = { active_utilities: ['gas', 'strom', 'wasser'], default_keys: ['active_utilities'] };
    const fromHa = W.answersFromHousehold(untouched, { all, withMeters: new Set(['strom']) });
    t('… nur die Vorgabe gespeichert: vorbelegt ist allein, was Zähler hat (Strom), kein Gas, kein Wasser, Heizung offen',
      fromHa.power && !fromHa.water && fromHa.heating === null, JSON.stringify(fromHa));
    // v3.14.0 (O6, E3) — eine gespeicherte leere Wahl heißt „keine Art“ (bis dahin „alle“)
    t('… dieselbe Quelle für „bleibt eingeschaltet“; eine leere Wahl ist keine Art',
      W.chosenUtilities(untouched, new Set(['strom', 'heizoel']), all).join() === 'strom,heizoel'
      && W.chosenUtilities({ active_utilities: ['gas', 'strom', 'wasser'], default_keys: [] }, new Set(['strom']), all).join() === 'gas,strom,wasser'
      && W.chosenUtilities({ active_utilities: [] }, new Set(), all).join() === '' && W.chosenUtilities({}, new Set(), all).join() === all.join());
  }
  // v3.14.0 (O6, D4) — laufend (setup_way) und einmalig (setup_source) getrennt; die Liste liest dieselben Wörter
  t('laufend → setup_way: von Hand, Home Assistant, Rechnungen, später (ohne Antwort von Hand)',
    ['hand', 'ha', 'docs', 'later'].map(v => W.wayFor(v)).join() === 'hand,homeassistant,docs,later' && W.wayFor(undefined) === 'hand');
  t('einmalig → setup_source: nein, Umzug (nur wo angeboten), Rechnungen; die Sicherung ist kein Wert',
    ['none', 'move', 'docs'].map(v => W.sourceFor(v)).join() === 'none,move,docs' && W.sourceFor('move', false) === 'none'
    && W.sourceFor('backup') === null && W.sourceFor(null) === null);
  t('… Ergänzen: der gespeicherte laufende Weg ist vorgewählt, ohne Angabe von Hand',
    ['hand', 'homeassistant', 'docs', 'later', null].map(s => W.answersFromHousehold({ active_utilities: ['strom'], setup_way: s }).flow).join() === 'hand,ha,docs,later,hand');
  t('… in der App für Home Assistant ohne gespeicherten Weg Home Assistant (D13)', W.answersFromHousehold({ active_utilities: ['strom'] }, { ha: true }).flow === 'ha'
    && W.freshAnswers({ ha: true }).flow === 'ha' && W.freshAnswers().flow === 'hand');
  t('Beispielhaushalte zur Wahl: die des Servers in der Reihenfolge der Liste, ohne Antwort alle',
    W.offeredPersonas(['showcase', 'mieterin']).map(p => p.id).join() === 'mieterin,showcase'
    && W.offeredPersonas([]).length === W.PERSONAS.length && W.offeredPersonas(null).length === W.PERSONAS.length);
}
t('Dokumente: zur Miete Rechnung und Bestätigung, mit Wärmepumpe oder E-Auto der Sondertarif',
  W.docsHelp('mieterin', ['strom']).join() === 'setup.values.docsHelp.tenant'
  && W.docsHelp('eigenheim-modern', ['strom', 'pv_einspeisung'], A({ heating: 'gas', pv: true })).join() === 'setup.values.docsHelp.house,setup.values.docsHelp.pv'
  && W.docsHelp('eigenheim-klassisch', ['strom'], A({ ev: true })).join() === 'setup.values.docsHelp.house,setup.values.docsHelp.heatPump');
t('Messkonzept empfohlen (Liste „Erste Schritte“): Strom mit PV, Wärmepumpe, Speicher oder E-Auto',
  W.conceptStepFor(['strom', 'pv_einspeisung']) && W.conceptStepFor(['strom'], A({ heating: 'heat_pump' })) && W.conceptStepFor(['strom'], A({ ev: true }))
  && !W.conceptStepFor(['strom', 'wasser'], A({ heating: 'gas' })) && !W.conceptStepFor(['pv_einspeisung']) && W.conceptStepFor(['strom'], 'eigenheim-modern'));
t('Ausstattung → setup_equipment: Wärmepumpe (Heizung), Speicher, E-Auto, PV in fester Reihenfolge',
  W.equipmentFor(A({ heating: 'heat_pump', pv: true, battery: true, ev: true })).join() === 'heat_pump,battery,ev,pv'
  && W.equipmentFor(A({ heating: 'gas' })).join() === '' && W.equipmentFor(A({ ev: true, heating: 'fernwaerme' })).join() === 'ev');
t('Miete + Wärmepumpe: Messkonzept empfohlen (wie die Liste)', W.conceptStepFor(['strom', 'wasser'], A({ home: 'rent', heating: 'heat_pump' }))
  && !W.conceptStepFor(['strom', 'wasser'], A({ home: 'rent', heating: 'waerme' })));
// v3.14.0 — ein Balkonkraftwerk allein empfiehlt das Messkonzept nicht: Es hat keinen Einspeisezähler, und das Messkonzept
// legte mit PV ein Einspeise-Zählwerk an; mit Speicher, Wärmepumpe oder E-Auto bleibt es empfohlen
t('Balkonkraftwerk allein: Messkonzept nicht empfohlen; mit Speicher, Wärmepumpe oder E-Auto schon; PV-Anlage weiter',
  !W.conceptStepFor(['strom', 'pv_erzeugung'], A({ heating: 'gas', balcony: true }))
  && W.conceptStepFor(['strom', 'pv_erzeugung'], A({ heating: 'gas', balcony: true, battery: true }))
  && W.conceptStepFor(['strom', 'pv_erzeugung'], A({ heating: 'heat_pump', balcony: true }))
  && W.conceptStepFor(['strom', 'pv_erzeugung'], A({ heating: 'gas', balcony: true, ev: true }))
  && W.conceptStepFor(['strom', 'pv_erzeugung'], A({ heating: 'gas' })) && W.conceptStepFor(['strom', 'pv_einspeisung', 'pv_erzeugung'], A({ heating: 'gas', pv: true })));
{
  // jede Antwort des Assistenten: was er empfiehlt, sagt nach dem Speichern auch die Liste (ein Stromzähler, nichts erfasst)
  // v3.14.0 — dazu das Balkonkraftwerk (vierte Stelle): Der Zähler der Erzeugung trägt dann den Haken wie nach „Einrichten“
  const S = await import(`${JS}/lib/onboarding-steps.js`);
  const U9 = ['gas', 'strom', 'wasser', 'fernwaerme', 'heizoel', 'pellets', 'pv_einspeisung', 'pv_erzeugung', 'waerme'].map(key => ({ key,
    reading_kind: ['heizoel', 'pellets'].includes(key) ? 'delivery' : 'cumulative', has_contracts: !['pv_erzeugung', 'waerme'].includes(key) }));
  const bad = [];
  let balconies = 0;
  for (const home of ['rent', 'flat', 'house']) for (const heating of W.HEATINGS.map(h => h.id)) for (let x = 0; x < 16; x++) {
    const a = A({ home, heating, pv: !!(x & 1), battery: !!(x & 2), ev: !!(x & 4), balcony: !!(x & 8) });
    const active = W.utilitiesFor(a);
    const plugIn = W.plugInFor(a);
    if (plugIn) balconies++;
    const meter = (k) => ({ id: `m-${k}`, ...(k === 'pv_erzeugung' && plugIn ? { plug_in: true } : {}) });
    const listSays = S.deriveSteps({ utilities: U9, active, meters: Object.fromEntries(active.map(k => [k, [meter(k)]])), readings: {}, contracts: {},
      deliveries: {}, settings: { wohnverhaeltnis: W.tenancyFor(a), setup_persona: W.personaFor(a), setup_equipment: W.equipmentFor(a) } },
      { level: 'expert' }).items.find(i => i.id === 'concept')?.recommended ?? false;
    if (listSays !== W.conceptStepFor(active, a)) bad.push(`${home}/${heating}/${x}`);
  }
  t('Assistent und Liste urteilen gleich (Haushalt × Heizung × PV, Speicher, E-Auto, Balkonkraftwerk)', bad.length === 0 && balconies > 0, bad.slice(0, 6).join(' '));
}
// v3.14.0 — Ergänzen in einem Haus mit Balkonkraftwerk: vorgewählt ist das Balkonkraftwerk, nicht die PV-Anlage (sonst legte
// „Übernehmen“ still einen Einspeisezähler an); ein Erzeugungszähler ohne Haken bleibt eine PV-Anlage wie bisher
{
  const s = { active_utilities: ['strom', 'pv_erzeugung'] };
  const withHook = W.answersFromHousehold(s, { plugIn: true });
  const without = W.answersFromHousehold(s);
  const both = W.answersFromHousehold({ active_utilities: ['strom', 'pv_einspeisung', 'pv_erzeugung'] }, { plugIn: true });
  t('Ergänzen: Erzeugungszähler mit Haken → Balkonkraftwerk vorgewählt, keine Einspeisung; ohne Haken PV wie bisher; mit Einspeisung PV',
    withHook.balcony === true && withHook.pv === false && !W.utilitiesFor(withHook).includes('pv_einspeisung') && W.plugInFor(withHook)
    && without.pv === true && without.balcony === false && both.pv === true && both.balcony === false,
    JSON.stringify([withHook.pv, withHook.balcony, without.pv, without.balcony, both.pv, both.balcony]));
}
t('Ergänzen: die gespeicherte Ausstattung ist vorgewählt (auch ohne Rollen am Zähler)',
  (() => { const r = W.answersFromHousehold({ active_utilities: ['strom', 'wasser'], wohnverhaeltnis: 'miete', setup_equipment: ['heat_pump', 'battery', 'ev'] });
    return r.heating === 'heat_pump' && r.battery && r.ev; })()
  && !W.answersFromHousehold({ active_utilities: ['strom'] }).battery);
// v3.14.0 (O6, D1–D5) — Reihenfolge: Sprache → Mein Zuhause → Ansehen oder einrichten → Daten → Stufe → Fertig
t('Schritte: neues Haus Sprache, Zuhause (zwei Fragen), Ansehen?, Daten (zwei Fragen), Stufe, Fertig', W.setupSteps('setup').join() === 'region,home,utilities,look,source,values,level,done'
  && W.stationsOf(W.setupSteps('setup')).join() === W.STATIONS.join() && W.STATIONS.join() === 'language,home,look,data,level,done', W.setupSteps('setup').join());
t('… erst ansehen: nach Station 3 der Beispielhaushalt und die Stufe; Sicherung dieser App endet bei „Daten“',
  W.setupSteps('setup', { look: 'see' }).join() === 'region,home,utilities,look,household,level'
  && W.setupSteps('setup', { source: 'backup' }).join() === 'region,home,utilities,look,source');
t('… Ergänzen ohne Station 3 und ohne „Hast du schon Daten?“, Mitglied nur Sprache und Stufe, Demo zwei oder vier Schritte',
  W.setupSteps('extend').join() === 'region,home,utilities,values,level,done' && W.stationsOf(W.setupSteps('extend')).join() === 'language,home,data,level,done'
  && W.setupSteps('member').join() === 'region,level' && W.setupSteps(true).join() === 'household,level' && W.setupSteps('demo-home').join() === 'home,utilities,household,level');
t('jeder Schritt gehört zu einer Station', [...new Set(['setup', 'extend', 'member', 'demo', 'demo-home'].flatMap(p => W.setupSteps(p)))].every(s => W.STATIONS.includes(W.STEP_STATION[s])));
t('Weg je Zustand: neu → ganzer Assistent, sonst Ergänzen, Mitglied „Meine Einstellungen“ (D19)', W.pathFor('new', { demo: false }) === 'setup'
  && ['demo', 'setup', 'ready', 'restored'].every(s => W.pathFor(s, { demo: false }) === 'extend') && W.pathFor('new', { admin: false, demo: false }) === 'member');
t('… eingerichtet, aber ohne Daten (nach „Leer anfangen“): der ganze Assistent; der Beispielhaushalt bleibt Ergänzen',
  W.pathFor('setup', { demo: false, empty: true }) === 'setup' && W.pathFor('demo', { demo: false, empty: true }) === 'extend');
// v3.15.0 (N1033) — Ein Mitglied kommt in jedem Zustand nur zu „Meine Einstellungen“: Darauf verlassen sich Schritt
// „Sprache“ (Land ohne Sperre) und finishSetup (ohne eigene Prüfung der Rolle; der Server prüft ohnehin)
t('… Mitglied in jedem Zustand, mit und ohne Daten: nur „Meine Einstellungen“',
  ['new', 'demo', 'setup', 'ready', 'restored'].every(s => [true, false].every(empty => W.pathFor(s, { admin: false, demo: false, empty }) === 'member')));
t('jeder Weg hat ein Ziel, ohne besonderen Weg die Übersicht', W.VALUE_WAYS.hand === '#/' && W.VALUE_WAYS.later === '#/'
  && W.VALUE_WAYS.docs === '#/inbox' && W.VALUE_WAYS.ha === '#/connections/homeassistant'
  && W.SOURCE_TARGETS.move === '#/settings/data?move=1' && W.SOURCE_TARGETS.backup === '#/settings/data?field=backup' && W.SOURCE_TARGETS.docs === '#/inbox');
t('Entwurf passt nur zum Zustand, in dem er entstand; nach „Erst ansehen“ wieder im neuen Haus', W.draftFits({ path: 'setup', state: 'new' }, { state: 'new', path: 'setup' })
  && !W.draftFits({ path: 'setup', state: 'new' }, { state: 'setup', path: 'extend' }) && !W.draftFits({ path: 'extend', state: 'setup' }, { state: 'restored', path: 'extend' })
  && W.draftFits({ path: 'setup', state: 'new', after: 'demo' }, { state: 'new', path: 'setup' }) && !W.draftFits(null, { state: 'new', path: 'setup' }));
t('Zählung „3 Zähler, 1 Ablesung“ nur mit dem, was es gibt', W.countsText({ meters: 3, readings: 1, deliveries: 0, contracts: 2 }) === '3 Zähler, 1 Ablesung, 2 Verträge'
  && W.countsText({}) === '', W.countsText({ meters: 3, readings: 1, deliveries: 0, contracts: 2 }));

console.log('Beispielhaushalte (demo-data)');
for (const p of W.PERSONAS) {
  const file = p.id === 'showcase' ? 'demo-data/energietracker-demo-backup.json' : `demo-data/personas/${p.id}.json`;
  const have = JSON.parse(readFileSync(resolve(ROOT, file), 'utf8')).settings?.active_utilities || [];
  t(`${p.id}: die Wahl nennt die Arten, die der Haushalt mitbringt (Bruchstelle 6)`, sorted(p.utilities) === sorted(have), `${p.utilities.join()} / ${have.join()}`);
}

// ── Neues Haus: Station 1 Sprache ───────────────────────────────────────
console.log('Neues Haus: Sprache');
settings = withState('new');
await open({ firstRun: true });
t('Länderliste nach gescheitertem erstem Abruf nachgeladen', calls.filter(c => c.path === '/api/countries').length === 2,
  `${calls.filter(c => c.path === '/api/countries').length}× /api/countries`);
t('kein Startbildschirm vor der Physik (D1): gleich Schritt 1 von 6 · Sprache', step() === 'region' && progress() === 'Schritt 1 von 6 · Sprache'
  && q('.setup__question')?.textContent === 'Welche Sprache sprichst du?', `${step()} · ${progress()}`);
t('Pfadleiste: sechs benannte Stationen, „Sprache“ jetzt', bar() === 'language* home look data level done'
  && q('[data-station="language"]')?.getAttribute('aria-current') === 'step' && q('[data-station="home"] .setup-path__name')?.textContent === 'Zuhause'
  && q('[data-station="home"] [title]')?.getAttribute('title') === 'Mein Zuhause', bar());   // v3.14.0 (O7) — Kurzname, Langname als title
t('… Auswirkung als Satz unter der Frage', /Gilt sofort/.test(q('[data-role="setup-effect"]')?.textContent || ''));
t('klein „Sicherung einspielen“ (Verwalter)', qa('[data-role="start-more"] [data-act]').map(b => b.dataset.act).join() === 'restore');
t('Knöpfe: Abbrechen, Später weitermachen, Weiter (kein Zurück im ersten Schritt)', !q('[data-act="skip"]').hidden && q('[data-act="skip"]').textContent === 'Abbrechen'
  && !q('[data-act="later"]').hidden && q('[data-act="later"]').textContent === 'Später weitermachen' && q('[data-act="back"]').hidden && nextText() === 'Weiter: Mein Zuhause', nextText());
t('Vorauswahl: Sprache dieses Geräts, Land der Installation; alle Länder und Sprachen', q('#setup-lang')?.value === 'de' && q('#setup-country')?.value === 'DE'
  && q('#setup-country')?.options.length === COUNTRIES.length && q('#setup-lang')?.options.length === Object.keys(i18n.getLanguages()).length);
// v3.15.0 (Feinschliff fs3, fs-F7) — der eine Aufklapper der App statt <details>
const profileOpen = () => q('section.fold.setup-profile')?.classList.contains('fold--open');
t('kompakt: was das Land setzt, zugeklappt', profileOpen() === false && /Eingestellt für Deutschland/.test(q('.setup-profile__title')?.textContent || '')
  && fact('location') === 'Leipzig Zentrum' && /Umweltbundesamt 2023–2025/.test(fact('co2_strom')));
t('… Währung als Platzhalter: „nicht umgerechnet“', /nicht umgerechnet/.test(q('.setup-profile')?.textContent || ''));
t('Schreibweise Deutsch/Deutschland', /1\.234,5/.test(fact('format')) && /31\.12\.2026/.test(fact('format')), fact('format'));
t('Fokus auf der Sprache', document.activeElement === q('#setup-lang'));
q('#setup-country').focus();
change(q('#setup-country'), 'AT');
await tick();
t('Land gewechselt: aufgeklappt, was das Profil setzt (Wien, Zeitzone, 103 g/kWh)', profileOpen() === true
  && /Länderprofil Österreich setzt/.test(q('.setup-profile__title')?.textContent || '')
  && fact('location') === 'Wien' && fact('timezone') === 'Europe/Vienna' && /103 g\/kWh/.test(fact('co2_strom')), fact('co2_strom'));
t('… Fokus bleibt am Land', document.activeElement === q('#setup-country'));
change(q('#setup-lang'), 'en');
await tick(80);
t('Sprachwechsel: sofort englisch (Frage, Titel, Pfadleiste, Knöpfe)', q('.setup__question')?.textContent === 'Which language do you speak?'
  && q('.modal__title')?.textContent === 'Set up' && progress() === 'Step 1 of 6 · Language' && nextText() === 'Next: My home', `${progress()} · ${nextText()}`);
t('… Fokus bleibt an der Sprache, gewähltes Land bleibt', document.activeElement === q('#setup-lang') && q('#setup-country')?.value === 'AT');
t('… Bezeichnungen der Verbrauchsarten neu vom Server (X-ET-Language: en)', calls.some(c => c.path === '/api/utilities' && c.lang === 'en'));
change(q('#setup-country'), 'DE');
await tick();
t('Englisch + Deutschland schreibt wie en-GB (1,234.5 · 31/12/2026)', /1,234\.5/.test(fact('format')) && /31\/12\/2026/.test(fact('format')) && !/1\.234,5/.test(fact('format')), fact('format'));
await click('[data-act="skip"]');
t('Abbrechen nimmt die Sprache zurück und schreibt nichts, auch keinen Entwurf (Bruchstelle 7, E2)', i18n.getLocale() === 'de' && writes().length === 0
  && !localStorage.getItem(W.DRAFT_KEY) && !modal(), JSON.stringify(writes()));
for (const [act, href] of [['restore', '#/settings/data?field=backup']]) {
  location.hash = '#/settings'; await tick(60);
  calls.length = 0;
  await open({ firstRun: true });
  await click(`[data-act="${act}"]`);
  t(`${act}: führt nach ${href}, nichts geschrieben`, location.hash === href && writes().length === 0 && !modal(), location.hash);
}

// ── Neues Haus: jeder Schritt ───────────────────────────────────────────
console.log('Neues Haus: jeder Schritt bis „Einrichten“');
location.hash = '#/settings'; await tick(60);
calls.length = 0;
await open({ firstRun: true });
const art = () => q('.setup__head .setup__art svg.ill');
t('Schritt 1 mit Zeichnung neben der Frage', art()?.getAttribute('aria-hidden') === 'true' && !!q('.setup__head .setup__lead .setup__question'));
next(); await tick();
t('Schritt 2 von 6 · Mein Zuhause: Wie wohnst du? drei Antworten, ohne Wahl kein Weiter', progress() === 'Schritt 2 von 6 · Mein Zuhause' && step() === 'home'
  && qa('input[name="setup-home"]').length === 3 && q('[data-act="next"]').disabled && !q('[data-act="back"]').hidden, progress());
q('input[name="setup-home"][value="house"]').click(); await tick();
t('… gewählt: Auswirkung, Weiter zu „Womit?“, Fokus an der Wahl', /Heizung, Strom und Wasser/.test(q('[data-role="setup-effect"]')?.textContent || '')
  && nextText() === 'Weiter: Womit?' && document.activeElement === q('input[name="setup-home"][value="house"]'), nextText());
next(); await tick();
t('… zweite Frage der Station: Womit heizt du (sieben Antworten), Strom vorgewählt', progress() === 'Schritt 2 von 6 · Mein Zuhause' && step() === 'utilities'
  && qa('input[name="setup-heating"]').length === 7 && q('input[name="setup-power"]')?.checked && q('[data-act="next"]').disabled, progress());
q('input[name="setup-heating"][value="heat_pump"]').click(); await tick();
t('Wärmepumpe: Strom bleibt an und lässt sich nicht abwählen (mit Grund)', q('input[name="setup-power"]')?.checked && q('input[name="setup-power"]')?.disabled
  && !!q('#setup-power-forced'));
q('input[name="setup-water"]').click(); await tick();
q('input[name="setup-heating"][value="pellets"]').click(); await tick();
t('Pellets: Tank mit Größe und Bestand, freiwillig, mit dem Weg „später“', !!q('[data-tank="pellets"]') && /freiwillig/.test(q('[data-tank="pellets"] legend')?.textContent || '')
  && /Lass beide Felder leer/.test(q('[data-role="tank-later"]')?.textContent || ''));
t('… Auswirkung nennt, was am Schluss entsteht', /Am Schluss legen wir an: Strom, Wasser, Holzpellets/.test(q('[data-role="setup-effect"]')?.textContent || ''),
  q('[data-role="setup-effect"]')?.textContent);
type(q('#setup-tank-initial-pellets'), '500');
next(); await tick();
t('… halb ausgefüllt: Fehler an der Größe, Fokus dort, kein Weiter', step() === 'utilities' && !q('#setup-tank-capacity-pellets-msg')?.hidden
  && q('#setup-tank-initial-pellets-msg')?.hidden && document.activeElement === q('#setup-tank-capacity-pellets'));
type(q('#setup-tank-initial-pellets'), '');
next(); await tick();
t('… beide leer: weiter (der Tank kommt später)', step() === 'look', step());
t('Schritt 3 von 6 · Ansehen oder einrichten: „Wie möchtest du anfangen?“ mit „Mein Haus einrichten“ (empfohlen) und „Beispielhaushalt ansehen“',
  progress() === 'Schritt 3 von 6 · Ansehen oder einrichten' && q('.setup__question')?.textContent === 'Wie möchtest du anfangen?'
  && qa('input[name="setup-look"]').map(i => i.value).join() === 'setup,see' && /empfohlen/.test(q('input[name="setup-look"][value="setup"]')?.closest('label')?.textContent || ''), progress());
// v3.14.0 — passend auch zur Heizung: Pellets hat nur „Erst einmal alles ansehen“ (mit Tank), nicht die Gasheizung
t('… der Beispielhaushalt passt zu den Antworten (Haus mit Pellets → alles ansehen, D2)', (q('input[name="setup-look"][value="see"]')?.closest('label')?.textContent || '')
  .includes(`„${(await import(`${JS}/components/demo-leave.js`)).demoName('showcase')}“`));
t('… klein „Leer anfangen“', qa('[data-role="start-more"] [data-act]').map(b => b.dataset.act).join() === 'path-empty');
q('input[name="setup-look"][value="setup"]').click(); await tick();
t('… gewählt: Auswirkung, Weiter zu „Daten“', /angelegt wird erst am Schluss/.test(q('[data-role="setup-effect"]')?.textContent || '') && nextText() === 'Weiter: Daten', nextText());
next(); await tick();
t('Schritt 4 von 6 · Daten: Hast du schon Daten? nein, Sicherung, Umzug, Rechnungen', progress() === 'Schritt 4 von 6 · Daten' && step() === 'source'
  && qa('input[name="setup-source"]').map(i => i.value).join() === 'none,backup,move,docs' && q('[data-act="next"]').disabled, qa('input[name="setup-source"]').map(i => i.value).join());
q('input[name="setup-source"][value="docs"]').click(); await tick();
t('Rechnungen: welche Dokumente helfen, Auslesen einrichten', qa('[data-role="setup-docs"] li').length >= 1 && !!q('[data-role="setup-reader"] [data-act="reading-setup"]'));
q('input[name="setup-source"][value="backup"]').click(); await tick();
t('Sicherung dieser App: Ende, der Knopf heißt „Sicherung einspielen“', nextText() === 'Sicherung einspielen' && /Kein weiterer Schritt/.test(q('[data-role="setup-effect"]')?.textContent || ''), nextText());
q('input[name="setup-source"][value="none"]').click(); await tick();
next(); await tick();
t('… zweite Frage der Station: Wie kommen neue Werte dazu? von Hand vorgewählt (Standard), Home Assistant, Rechnungen, später',
  progress() === 'Schritt 4 von 6 · Daten' && step() === 'values' && q('input[name="setup-values"]:checked')?.value === 'hand'
  && qa('input[name="setup-values"]').map(i => i.value).join() === 'hand,ha,docs,later' && !q('[data-role="setup-ha-app"]'), qa('input[name="setup-values"]').map(i => i.value).join());
t('… KI als Hinweis auf die Liste, Kurzauswahl als Link in die Hilfe', /Erste Schritte/.test(q('[data-role="setup-ai"]')?.textContent || '')
  && q('[data-role="setup-way"] a')?.getAttribute('href') === '#/help/setups');
q('input[name="setup-values"][value="ha"]').click(); await tick();
t('… Home Assistant gewählt: Auswirkung', /unter Verbindungen/.test(q('[data-role="setup-effect"]')?.textContent || ''));
q('input[name="setup-values"][value="hand"]').click(); await tick();
next(); await tick();
t('Schritt 5 von 6 · Stufe zuletzt (D5): Haus schlägt „Erfahren“ vor (vorgewählt, markiert)', progress() === 'Schritt 5 von 6 · Stufe'
  && q('input[name="setup-level"]:checked')?.value === 'advanced' && q('[data-role="level-suggested"]')?.closest('label')?.querySelector('input')?.value === 'advanced', progress());
next(); await tick();
t('Schritt 6 von 6 · Fertig: Pfadleiste mit erledigten Stationen', progress() === 'Schritt 6 von 6 · Fertig' && bar() === 'language+ home+ look+ data+ level+ done*', bar());
t('… Zusammenfassung: Haus, Stufe, zwei neue Zähler, der Tank später', /Eigenes Haus · Stufe „Erfahren“/.test(q('[data-role="setup-summary"]')?.textContent || '')
  && q('[data-role="setup-summary-meters"]')?.textContent === '2 neue Zähler: Strom, Wasser'
  && /Tank für Holzpellets: legst du später an/.test(q('[data-role="setup-summary-tank"]')?.textContent || ''), q('[data-role="setup-summary"]')?.textContent.replace(/\s+/g, ' '));
t('… ohne die Folgen des Ergänzens (neues Haus), Hinweis auf neue Versionen vorgeschlagen, letzter Knopf „Einrichten“', !q('[data-role="setup-consequences"]')
  && q('input[name="setup-update-check"]')?.checked === true && nextText() === 'Einrichten', nextText());
// v3.12.0 (M6) — der Schluss nennt (seit O7 hinter ⓘ an der Frage), wo es weitergeht; ohne Link (ein Sprung schlösse den
// Assistenten vor dem Speichern)
{
  const later = q('[data-role="setup-later"]');
  t('… nennt, wo es weitergeht: Haushalt und Verbindungen, Kernaussage fett, ohne Link',
    !!later && later.textContent.includes(i18n.t('nav.household')) && later.textContent.includes(i18n.t('nav.connections'))
      && !!later.querySelector('strong') && !later.querySelector('a'), later?.innerHTML);
}
q('[data-act="back"]').click(); await tick(); q('[data-act="back"]').click(); await tick(); q('[data-act="back"]').click(); await tick();
q('[data-act="back"]').click(); await tick(); q('[data-act="back"]').click(); await tick();
t('Zurück bis „Womit?“: Pellets, Wasser, Tank leer bleiben', step() === 'utilities' && q('input[name="setup-heating"][value="pellets"]')?.checked
  && q('input[name="setup-water"]')?.checked && q('#setup-tank-capacity-pellets')?.value === '', step());
for (let i = 0; i < 5; i++) { next(); await tick(); }
calls.length = 0;
next(); await tick(150);
{
  const w = writes();
  const setup = w.find(c => c.path === '/api/household/setup');
  const patch = w.find(c => c.path === '/api/settings' && 'setup_pending' in (c.body || {}));
  t('Einrichten: zuerst die Zähler (Strom, Wasser, Pellets; der Tank ohne Angaben = später)', w[0] === setup
    && JSON.stringify(setup?.body) === '{"utilities":["strom","wasser","pellets"],"tanks":{"pellets":{}}}', JSON.stringify(setup?.body));
  // v3.6.0 — der vorgeschlagene Hinweis auf neue Versionen wird mit dem Schluss gespeichert
  t('… dann die Einstellungen: laufend von Hand, einmalig keine Daten, Haushalt, Hinweis auf neue Versionen, fertig', patch?.body?.setup_way === 'hand' && patch?.body?.setup_source === 'none'
    && patch?.body?.wohnverhaeltnis === 'eigentum' && patch?.body?.setup_persona === 'eigenheim-klassisch' && patch?.body?.setup_pending === false
    && patch?.body?.update_check === true
    && JSON.stringify(patch?.body?.active_utilities) === '["strom","wasser","pellets"]', JSON.stringify(patch?.body));
  t('… Stufe gespeichert, kein Land (unverändert), zur Übersicht', w.some(c => c.body?.ui_level === 'advanced') && !w.some(c => c.path === '/api/settings/country')
    && location.hash === '#/' && !modal(), location.hash);
  // v3.15.0 (#104, E75 F2) — der Haken „Technik und Anbindungen zeigen“ unberührt: nichts gespeichert (Vorgabe aus der Stufe)
  t('… „Technik und Anbindungen“ unberührt: nicht gespeichert', !w.some(c => 'ui_tech' in (c.body || {})), JSON.stringify(w.map(c => c.body)));
}

// ── Schluss mit Fehler des Servers (Tank halb ausgefüllt): zurück zu „Womit?“, Fehler am Feld ──
console.log('Schluss: Fehler des Servers');
location.hash = '#/settings'; await tick(60);
settings = withState('new');
await open({ firstRun: true });
next(); await tick();
q('input[name="setup-home"][value="house"]').click(); await tick(); next(); await tick();
q('input[name="setup-heating"][value="heizoel"]').click(); await tick();
type(q('#setup-tank-capacity-heizoel'), '3000'); type(q('#setup-tank-initial-heizoel'), '1500');
next(); await tick();
q('input[name="setup-look"][value="setup"]').click(); await tick(); next(); await tick();
q('input[name="setup-source"][value="none"]').click(); await tick(); next(); await tick();
next(); await tick(); next(); await tick();
setupFails = { success: false, error: 'Für den Tank fehlen Angaben', code: 'errors.household.tankDetails', detail: { missing: { heizoel: ['initial'] } } };
calls.length = 0;
next(); await tick(150);
t('tankDetails vom Server: zurück zu „Womit?“, Fehler am Feld, Werte da', step() === 'utilities' && !q('#setup-tank-initial-heizoel-msg')?.hidden
  && q('#setup-tank-capacity-heizoel')?.value === '3000' && document.activeElement === q('#setup-tank-initial-heizoel'));
t('… danach nichts weiter geschrieben', writes().length === 1 && writes()[0].path === '/api/household/setup', JSON.stringify(writes().map(c => c.path)));
await closeAll();

// ── Wärmepumpe, PV, Speicher: Experte als Hinweis, Ziel Home Assistant ──
console.log('Wärmepumpe, PV und Speicher');
location.hash = '#/settings'; await tick(60);
settings = withState('new');
await open({ firstRun: true });
next(); await tick();
q('input[name="setup-home"][value="house"]').click(); await tick(); next(); await tick();
q('input[name="setup-heating"][value="heat_pump"]').click(); await tick();
for (const x of ['pv', 'battery']) { q(`input[name="setup-extra"][value="${x}"]`).click(); await tick(); }
next(); await tick();
q('input[name="setup-look"][value="setup"]').click(); await tick(); next(); await tick();
q('input[name="setup-source"][value="none"]').click(); await tick(); next(); await tick();
q('input[name="setup-values"][value="ha"]').click(); await tick(); next(); await tick();
t('Stufe: „Erfahren“ vorgeschlagen, mit Hinweis auf „Experte“', q('input[name="setup-level"]:checked')?.value === 'advanced' && !!q('[data-role="level-expert"]'));
next(); await tick();
t('Zusammenfassung: Strom und PV, keine Heizwärme', q('[data-role="setup-summary-meters"]')?.textContent === '3 neue Zähler: Strom, PV-Einspeisung, PV-Erzeugung',
  q('[data-role="setup-summary-meters"]')?.textContent);
calls.length = 0;
next(); await tick(150);
t('… Persona Eigenheim modern, Ziel Home Assistant', writes().find(c => c.path === '/api/settings' && 'setup_persona' in (c.body || {}))?.body?.setup_persona === 'eigenheim-modern'
  && location.hash === '#/connections/homeassistant', location.hash);
t('… Weg gespeichert: setup_way homeassistant (die Liste zeigt Home Assistant unter „Nach Weg“)',
  writes().find(c => c.path === '/api/settings' && 'setup_way' in (c.body || {}))?.body?.setup_way === 'homeassistant');
t('… Ausstattung gespeichert: setup_equipment Wärmepumpe, Speicher, PV (die Liste empfiehlt das Messkonzept)',
  JSON.stringify(writes().find(c => c.path === '/api/settings' && 'setup_equipment' in (c.body || {}))?.body?.setup_equipment) === '["heat_pump","battery","pv"]',
  JSON.stringify(writes().find(c => c.path === '/api/settings' && 'setup_equipment' in (c.body || {}))?.body));
// v3.15.0 (#104, L-A3 F9) — der Weg Home Assistant schaltet „Technik und Anbindungen zeigen“ ein (eigene Wahl gespeichert)
t('… Weg Home Assistant: „Technik und Anbindungen zeigen“ als eigene Wahl an', writes().some(c => c.body?.ui_tech === true),
  JSON.stringify(writes().map(c => c.body)));
levels.applyTech(null);   // die Wahl gilt für die folgenden Abläufe nicht

// ── v3.15.0 (#104, E75 F3/F5b) — „Technik und Anbindungen zeigen“ im Schritt „Stufe“ (vorbelegt nach der Stufe, eigene Wahl
// gespeichert); der Weg über Dokumente bei ausgeblendetem Posteingang sagt es und blendet ihn mit dem Schluss wieder ein ──
console.log('Technik und Anbindungen, Posteingang ausgeblendet');
location.hash = '#/settings'; await tick(60);
settings = withState('new', { inbox_hidden: true });
await open({ firstRun: true });
next(); await tick();
q('input[name="setup-home"][value="flat"]').click(); await tick(); next(); await tick();
q('input[name="setup-heating"][value="fernwaerme"]').click(); await tick(); next(); await tick();
q('input[name="setup-look"][value="setup"]').click(); await tick(); next(); await tick();
q('input[name="setup-source"][value="none"]').click(); await tick(); next(); await tick();
q('input[name="setup-values"][value="docs"]').click(); await tick();
t('Weg „Rechnungen“ bei ausgeblendetem Posteingang: der Satz dazu', q('[data-role="setup-inbox-hidden"]')?.textContent === i18n.t('setup.values.inboxHidden'),
  q('[data-role="setup-docs"]')?.textContent.replace(/\s+/g, ' '));
next(); await tick();
t('Stufe: darunter „Technik und Anbindungen zeigen“, vorbelegt nach der Stufe (Einsteiger: aus)', step() === 'level'
  && q('input[name="setup-level"]:checked')?.value === 'beginner' && q('#setup-tech')?.checked === false
  && q('#setup-tech')?.closest('label')?.textContent.trim() === i18n.t('tech.switch'), step());
q('input[name="setup-level"][value="advanced"]').click(); await tick();
t('… folgt der Stufe, solange niemand den Haken ändert (Erfahren: an)', q('#setup-tech')?.checked === true);
q('input[name="setup-level"][value="beginner"]').click(); await tick();
q('#setup-tech').click(); await tick();
q('input[name="setup-level"][value="advanced"]').click(); await tick();
q('input[name="setup-level"][value="beginner"]').click(); await tick();
t('… die eigene Wahl bleibt beim Wechsel der Stufe (Einsteiger mit Technik)', q('#setup-tech')?.checked === true);
next(); await tick();
calls.length = 0;
next(); await tick(150);
{
  const w = writes();
  const patch = w.find(c => c.path === '/api/settings' && 'setup_pending' in (c.body || {}));
  t('… der Schluss blendet den Posteingang wieder ein', patch?.body?.inbox_hidden === false && patch?.body?.setup_way === 'docs', JSON.stringify(patch?.body));
  t('… und speichert die eigene Wahl „Technik an“ mit der Stufe Einsteiger', w.some(c => c.body?.ui_tech === true) && w.some(c => c.body?.ui_level === 'beginner'),
    JSON.stringify(w.map(c => c.body)));
}

// ── v3.14.0 — Balkonkraftwerk (#100): eigene Wahl neben Photovoltaik, schließen sich aus, nur die Erzeugung mit Haken ──
console.log('Balkonkraftwerk');
location.hash = '#/settings'; await tick(60);
settings = withState('new');
await open({ firstRun: true });
next(); await tick();
q('input[name="setup-home"][value="flat"]').click(); await tick(); next(); await tick();
q('input[name="setup-heating"][value="fernwaerme"]').click(); await tick();
{
  const label = (v) => q(`input[name="setup-extra"][value="${v}"]`)?.closest('label')?.textContent.replace(/\s+/g, ' ').trim();
  t('„Was hast du außerdem?“: Photovoltaik, Balkonkraftwerk, Speicher, E-Auto (Namen aus dem Katalog)',
    qa('input[name="setup-extra"]').map(i => i.value).join() === 'pv,balcony,battery,ev' && label('balcony') === i18n.t('setup.extra.balcony')
    && i18n.t('setup.extra.balcony') === 'Balkonkraftwerk', label('balcony'));
}
q('input[name="setup-extra"][value="pv"]').click(); await tick();
q('input[name="setup-extra"][value="balcony"]').click(); await tick();
t('… Balkonkraftwerk gewählt nimmt Photovoltaik heraus, Strom fest an', q('input[name="setup-extra"][value="balcony"]')?.checked
  && !q('input[name="setup-extra"][value="pv"]')?.checked && q('input[name="setup-power"]')?.disabled === true);
q('input[name="setup-extra"][value="pv"]').click(); await tick();
t('… und umgekehrt: Photovoltaik nimmt das Balkonkraftwerk heraus', q('input[name="setup-extra"][value="pv"]')?.checked
  && !q('input[name="setup-extra"][value="balcony"]')?.checked);
q('input[name="setup-extra"][value="balcony"]').click(); await tick();
t('… „Am Schluss legen wir an“ nennt nur die PV-Erzeugung, keine Einspeisung', /PV-Erzeugung/.test(q('[data-role="setup-effect"]')?.textContent || '')
  && !/PV-Einspeisung/.test(q('[data-role="setup-effect"]')?.textContent || ''), q('[data-role="setup-effect"]')?.textContent);
t('… die Erklärung hinter ⓘ nennt das Balkonkraftwerk und dass es keinen Einspeisezähler bekommt',
  q('#setup-info-extras')?.textContent === i18n.t('setup.utilities.extrasHint') && /Balkonkraftwerk/.test(q('#setup-info-extras')?.textContent || '')
  && /Einspeisezähler/.test(q('#setup-info-extras')?.textContent || ''), q('#setup-info-extras')?.textContent);
next(); await tick();
q('input[name="setup-look"][value="setup"]').click(); await tick(); next(); await tick();
q('input[name="setup-source"][value="none"]').click(); await tick(); next(); await tick();
q('input[name="setup-values"][value="hand"]').click(); await tick(); next(); await tick();
next(); await tick();
t('Zusammenfassung: Strom, Fernwärme und die PV-Erzeugung als Balkonkraftwerk', q('[data-role="setup-summary-meters"]')?.textContent
  === `3 neue Zähler: Strom, Fernwärme, ${i18n.t('setup.summary.asBalcony', { name: 'PV-Erzeugung' })}`, q('[data-role="setup-summary-meters"]')?.textContent);
calls.length = 0;
next(); await tick(150);
{
  const setup = writes().find(c => c.path === '/api/household/setup');
  const patch = writes().find(c => c.path === '/api/settings' && 'setup_pending' in (c.body || {}));
  t('Einrichten: Strom, Fernwärme, PV-Erzeugung mit plug_in, keine Einspeisung', JSON.stringify(setup?.body) === '{"utilities":["strom","fernwaerme","pv_erzeugung"],"plug_in":true}',
    JSON.stringify(setup?.body));
  t('… Ausstattung ohne „PV“, Persona wie ohne Balkonkraftwerk', JSON.stringify(patch?.body?.setup_equipment) === '[]' && patch?.body?.setup_persona === 'etw-fernwaerme',
    JSON.stringify(patch?.body));
}

// ── v3.14.0 — Knopf wie die Station, Vorschlag passend zur Heizung, Auswirkungen wie „Fertig“ und die Liste, Heizung im
// Haushalt, Hinweis auf neue Versionen wie gespeichert, Tank nicht über seiner Größe ──
console.log('Knopf, Vorschlag, Auswirkungen, Heizung, Versionen, Tank');
{
  const LANGS7 = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];
  const cat7 = Object.fromEntries(LANGS7.map(l => [l, JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', `${l}.json`), 'utf8'))]));
  const val = (o, k) => k.split('.').reduce((x, p) => x?.[p], o);
  /** Neues Haus von „Sprache“ bis „Fertig“ (ohne abzuschließen); die Antworten je Schritt. */
  const toDone = async ({ home = 'house', heating = 'gas', water = false, extras = [], tank = null, flow = 'hand', heatSource = null } = {}) => {
    next(); await tick();
    pick('setup-home', home); await tick(); next(); await tick();
    pick('setup-heating', heating); await tick();
    if (heatSource) { pick('setup-heat-source', heatSource); await tick(); }
    if (water) { q('input[name="setup-water"]').click(); await tick(); }
    for (const x of extras) { q(`input[name="setup-extra"][value="${x}"]`).click(); await tick(); }
    if (tank) { type(q(`#setup-tank-capacity-${heating}`), tank[0]); type(q(`#setup-tank-initial-${heating}`), tank[1]); }
    next(); await tick();
    pick('setup-look', 'setup'); await tick(); next(); await tick();
    pick('setup-source', 'none'); await tick(); next(); await tick();
    pick('setup-values', flow); await tick(); next(); await tick();
    next(); await tick();
  };
  const patchOf = () => writes().find(c => c.path === '/api/settings' && 'setup_pending' in (c.body || {}))?.body || {};

  // „Weiter: …“ heißt wie die Station, die als Nächstes kommt (Pfadleiste, Titel „Schritt 2 von 6 · Mein Zuhause“), in allen
  // sieben Sprachen aus dem Katalog der Sprache (nicht aus der Übersetzungsfunktion)
  location.hash = '#/settings'; await tick(60);
  settings = withState('new');
  const wrong = [];
  for (const lang of LANGS7) {
    await open({ firstRun: true });
    if (lang !== 'de') { change(q('#setup-lang'), lang); await tick(80); }
    // Leerzeichen gleich gezählt (Französisch setzt vor dem Doppelpunkt ein geschütztes)
    const sp = (s) => String(s).replace(/[  ]/g, ' ');
    const want = val(cat7[lang], 'setup.nextTo').replace('{step}', val(cat7[lang], 'setup.station.home'));
    if (sp(nextText()) !== sp(want)) wrong.push(`${lang}: ${nextText()} statt ${want}`);
    await closeAll();
  }
  await i18n.initI18n('de');
  t('Station 1: der Knopf heißt wie die Station 2 der Pfadleiste („Weiter: Mein Zuhause“), sieben Sprachen', wrong.length === 0, wrong.join(' | '));

  // v3.14.0 — „Leer anfangen“ heißt im Assistenten und im Dialog „Verlassen“ gleich (begriffe.md); die Erklärungen sagen,
  // was genau passiert: im Assistenten, wohin die Liste zuerst führt (die Wahl der Verbrauchsarten, wie die Seite heißt),
  // sieben Sprachen; im Dialog, dass der Assistent von vorn beginnt (im Assistenten endet er)
  const emptyBad = LANGS7.filter(l => {
    const s = String(val(cat7[l], 'start.empty.text'));
    const rest = s.slice(s.lastIndexOf(String(val(cat7[l], 'help.setup.title'))));
    return !rest.toLowerCase().includes(String(val(cat7[l], 'household.utilities.title')).toLowerCase());
  });
  t('„Leer anfangen“ im Assistenten (ⓘ): die Liste führt zuerst zur Wahl der Verbrauchsarten (Name der Seite), sieben Sprachen', emptyBad.length === 0, emptyBad.join(', '));
  // v3.14.0 — die Rückfrage vor einem Beispielhaushalt über eigenen Daten sagt genau, womit der Stand zurückkommt: mit der
  // Wahl „Zum Stand davor“ im Dialog „Verlassen“ (Name aus dem Katalog), sieben Sprachen
  const confirmBad = LANGS7.filter(l => !String(val(cat7[l], 'settings.backup.demoConfirmMsg')).includes(String(val(cat7[l], 'demoBanner.to.before.title'))));
  t('Rückfrage „Beispielhaushalt ansehen?“: dein Stand kommt mit „Zum Stand davor“ zurück (Name wie im Dialog), sieben Sprachen', confirmBad.length === 0, confirmBad.join(', '));
  t('… im Assistenten endet der Assistent, im Dialog „Verlassen“ beginnt er von vorn (de)', /der Assistent endet hier/.test(val(cat7.de, 'start.empty.text'))
    && /der Assistent beginnt von vorn/.test(val(cat7.de, 'demoBanner.to.empty.text')) && val(cat7.de, 'start.empty.title') === val(cat7.de, 'demoBanner.to.empty.title'));

  // Vorschlag des Beispielhaushalts: passt zur Heizung, sonst „Erst einmal alles ansehen“ (alle Arten, mit Tank)
  const bad = [];
  for (const home of ['rent', 'flat', 'house']) for (const h of W.HEATINGS) for (const pv of [false, true]) {
    const a = A({ home, heating: h.id, pv });
    const p = W.PERSONAS.find(x => x.id === W.samplePersonaFor(a));
    // der Vorschlag zeigt die gewählte Heizung (ohne eigene Heizung: der zur Wohnform); mit Heizöl oder Pellets einer mit Tank
    if (!p || (h.id !== 'none' && !W.PERSONA_HEATING[p.id].includes(h.id))) bad.push(`${home}/${h.id}/${pv ? 'pv' : '-'} → ${p?.id}`);
    if (['heizoel', 'pellets'].includes(h.id) && !p?.utilities.includes(h.utility)) bad.push(`${home}/${h.id}: ohne Tank (${p?.id})`);
  }
  t('Vorschlag je Heizung (alle sieben, Miete, Wohnung, Haus, mit und ohne PV): nie ein Haushalt mit einer anderen Heizung', bad.length === 0, bad.slice(0, 6).join(' | '));
  t('… Haus mit Gas → Gasheizung, mit Heizöl oder Pellets → alles ansehen (Tank), mit Fernwärme → alles ansehen, mit Wärmepumpe → modern',
    W.samplePersonaFor(A({ home: 'house', heating: 'gas' })) === 'eigenheim-klassisch' && W.samplePersonaFor(A({ home: 'house', heating: 'heizoel' })) === 'showcase'
    && W.samplePersonaFor(A({ home: 'house', heating: 'pellets' })) === 'showcase' && W.samplePersonaFor(A({ home: 'house', heating: 'fernwaerme' })) === 'showcase'
    && W.samplePersonaFor(A({ home: 'house', heating: 'heat_pump', pv: true })) === 'eigenheim-modern'
    && W.samplePersonaFor(A({ home: 'house', heating: 'gas', pv: true })) === 'showcase' && W.samplePersonaFor(A({ home: 'rent', heating: 'waerme' })) === 'mieterin'
    && W.samplePersonaFor(A({ home: 'flat', heating: 'fernwaerme' })) === 'etw-fernwaerme' && W.samplePersonaFor(A({})) === null);
  t('… die Wohnform als Einstellung bleibt (setup_persona: Haus mit Pellets weiter „eigenheim-klassisch“)', W.personaFor(A({ home: 'house', heating: 'pellets' })) === 'eigenheim-klassisch');
  for (const p of W.PERSONAS) {
    const file = p.id === 'showcase' ? 'demo-data/energietracker-demo-backup.json' : `demo-data/personas/${p.id}.json`;
    const data = JSON.parse(readFileSync(resolve(ROOT, file), 'utf8'));
    const roles = Object.values(data.utilities || {}).flatMap(u => (u.meters || []).map(m => m.role));
    const heating = W.PERSONA_HEATING[p.id] || [];
    // v3.15.0 (F1052) — „keine eigene“ (Wohnung mit Balkonkraftwerk): der Haushalt hat keine Heizart und keine Wärmepumpe
    const noOwn = () => !roles.includes('heat_pump') && !W.HEATINGS.some(h => h.utility && h.id !== 'heat_pump' && p.utilities.includes(h.utility));
    const ok = heating.length > 0 && heating.every(id => id === 'heat_pump' ? roles.includes('heat_pump')
      : id === 'none' ? noOwn() : p.utilities.includes(W.HEATINGS.find(h => h.id === id)?.utility));
    t(`${p.id}: die Heizungen des Vorschlags (${heating.join(', ')}) stecken im Beispielhaushalt`, ok);
  }
  // v3.15.0 (F1052, #100) — Wohnung (Miete oder Eigentum) mit Balkonkraftwerk → der Haushalt mit Balkonkraftwerk, gleich welche
  // Heizung; mit PV-Anlage oder im Haus wie bisher; die Wohnform als Einstellung bleibt
  t('Wohnung mit Balkonkraftwerk: Vorschlag der Haushalt mit Balkonkraftwerk, PV-Anlage und Haus wie bisher',
    W.samplePersonaFor(A({ home: 'rent', heating: 'waerme', balcony: true })) === 'wohnung-balkonkraftwerk'
    && W.samplePersonaFor(A({ home: 'flat', heating: 'fernwaerme', balcony: true })) === 'wohnung-balkonkraftwerk'
    && W.samplePersonaFor(A({ home: 'rent', heating: 'none', balcony: true })) === 'wohnung-balkonkraftwerk'
    && W.samplePersonaFor(A({ home: 'rent', heating: 'waerme', balcony: true, pv: true })) === 'mieterin'
    && W.samplePersonaFor(A({ home: 'house', heating: 'gas', balcony: true })) === 'eigenheim-klassisch'
    && W.personaFor(A({ home: 'rent', balcony: true })) === 'mieterin');

  // Station 3: der Satz unter „Beispielhaushalt ansehen“ und die Wahl danach nennen denselben Haushalt
  await open({ firstRun: true });
  next(); await tick();
  pick('setup-home', 'house'); await tick(); next(); await tick();
  pick('setup-heating', 'heizoel'); await tick(); next(); await tick();
  const D = await import(`${JS}/components/demo-leave.js`);
  t('Haus mit Heizöl: „Ansehen oder einrichten“ nennt „Erst einmal alles ansehen“, nicht die Gasheizung',
    (q('input[name="setup-look"][value="see"]')?.closest('label')?.textContent || '').includes(`„${D.demoName('showcase')}“`)
    && !(q('input[name="setup-look"][value="see"]')?.closest('label')?.textContent || '').includes(`„${D.demoName('eigenheim-klassisch')}“`),
    q('input[name="setup-look"][value="see"]')?.closest('label')?.textContent.replace(/\s+/g, ' '));
  pick('setup-look', 'see'); await tick(); next(); await tick();
  t('… die Wahl des Beispielhaushalts: alles ansehen vorgewählt und als passend markiert', q('input[name="setup-household"]:checked')?.value === 'showcase'
    && !!q('input[name="setup-household"][value="showcase"]')?.closest('label')?.querySelector('[data-role="household-match"]'));
  t('… und dort „passt zu deinen Antworten“ (alles ansehen nennt keine Wohnform)',
    (q('[data-role="household-match"]')?.textContent || '').trim() === val(cat7.de, 'setup.household.match'));
  await closeAll();

  // v3.14.0 — Trifft kein Beispielhaushalt Wohnform und Heizung zugleich (Miete oder Wohnung mit Wärmepumpe, Wohnung oder
  // Haus mit Heizwärme vom Wärmezähler), verspricht der Satz nicht „passt“, sondern „kommt deinen Antworten am nächsten“
  const closest = [];
  for (const home of ['rent', 'flat', 'house']) for (const h of W.HEATINGS) for (const pv of [false, true]) {
    const a = A({ home, heating: h.id, pv });
    const want = (['rent', 'flat'].includes(home) && h.id === 'heat_pump') || (['flat', 'house'].includes(home) && h.id === 'waerme');
    const got = typeof W.sampleIsClosest === 'function' ? W.sampleIsClosest(a) : null;
    if (got !== want) closest.push(`${home}/${h.id}/${pv ? 'pv' : '-'}: ${got} statt ${want} (${W.samplePersonaFor(a)})`);
  }
  t('„kommt deinen Antworten am nächsten“ genau in den zwei Fällen ohne Haushalt zu Wohnform und Heizung (alle Antworten)',
    closest.length === 0, closest.slice(0, 6).join(' | '));
  for (const [home, heating, persona] of [['rent', 'heat_pump', 'eigenheim-modern'], ['house', 'waerme', 'mieterin']]) {
    await open({ firstRun: true });
    next(); await tick();
    pick('setup-home', home); await tick(); next(); await tick();
    pick('setup-heating', heating); await tick(); next(); await tick();
    const see = (q('input[name="setup-look"][value="see"]')?.closest('label')?.textContent || '').replace(/\s+/g, ' ');
    const wantSee = String(val(cat7.de, 'setup.look.seeTextClosest')).replace('{name}', D.demoName(persona));
    t(`${home} mit ${heating}: „Ansehen oder einrichten“ sagt „${wantSee}“`, see.includes(wantSee) && !see.includes('passt zu deinen Antworten'), see);
    pick('setup-look', 'see'); await tick(); next(); await tick();
    const badge = q(`input[name="setup-household"][value="${persona}"]`)?.closest('label')?.querySelector('[data-role="household-match"]');
    t(`… die Wahl: ${persona} vorgewählt, markiert mit „${val(cat7.de, 'setup.household.matchClosest')}“`,
      q('input[name="setup-household"]:checked')?.value === persona && (badge?.textContent || '').trim() === val(cat7.de, 'setup.household.matchClosest'),
      badge?.textContent);
    await closeAll();
  }

  // Heizung → „Heizwärme kommt aus“ (Haushalt → Gebäude), nur wenn nichts eingetragen ist; Heizwärme und „keine eigene“ sagen nichts
  for (const [heating, want, tank] of [['gas', 'gas'], ['heizoel', 'heizoel', ['3000', '1500']], ['pellets', 'pellets'], ['fernwaerme', 'fernwaerme'],
    ['heat_pump', 'strom'], ['waerme', undefined], ['none', undefined]]) {
    settings = withState('new');
    await open({ firstRun: true });
    await toDone({ heating, tank });
    calls.length = 0;
    next(); await tick(150);
    t(`Heizung ${heating} → waerme_energietraeger ${want ?? '(nichts geschrieben)'}`, patchOf().waerme_energietraeger === want
      && (want !== undefined || !('waerme_energietraeger' in patchOf())), JSON.stringify(patchOf()));
  }
  settings = withState('new', { waerme_energietraeger: 'fernwaerme' });
  await open({ firstRun: true });
  await toDone({ heating: 'gas' });
  calls.length = 0;
  next(); await tick(150);
  t('… eine eingetragene Angabe bleibt (Gas gewählt, „Fernwärme“ eingetragen)', !('waerme_energietraeger' in patchOf()), JSON.stringify(patchOf()));

  // v3.14.0 — Heizwärme vom Wärmezähler: freiwillige Unterfrage „Womit wird die Wärme erzeugt?“ (wie die Tankfelder bei
  // Heizöl), vorgewählt „Weiß ich nicht“ (lässt alles wie bisher); die Antwort landet in „Heizwärme kommt aus“
  {
    const fieldsSrc = readFileSync(resolve(ROOT, 'public/js/views/settings-fields.js'), 'utf8');
    const opts = (fieldsSrc.match(/key: 'waerme_energietraeger', type: 'select', options: \[([^\]]*)\]/)?.[1] || '').match(/'([a-z_]+)'/g)?.map(s => s.slice(1, -1)) || [];
    t('Heizwärme: die Antworten der Unterfrage sind die Werte von „Heizwärme kommt aus“ (Haushalt → Gebäude, ohne „keine Angabe“)',
      JSON.stringify(W.WAERME_SOURCES) === JSON.stringify(opts.filter(o => o !== 'none')), `${JSON.stringify(W.WAERME_SOURCES)} / ${JSON.stringify(opts)}`);
    t('… frische Antworten: „Weiß ich nicht“ (keine Quelle)', W.freshAnswers().heatSource === null && W.answersFromHousehold({ active_utilities: ['strom', 'waerme'] }).heatSource === null);
    t('… Quelle nur bei Heizwärme: Heizwärme + Gas → gas, Heizwärme ohne Antwort → nichts, Gasheizung bleibt gas',
      typeof W.heatSourceFor === 'function' && W.heatSourceFor(A({ heating: 'waerme', heatSource: 'gas' })) === 'gas'
      && W.heatSourceFor(A({ heating: 'waerme', heatSource: null })) === null && W.heatSourceFor(A({ heating: 'waerme', heatSource: 'kohle' })) === null
      && W.heatSourceFor(A({ heating: 'gas', heatSource: 'pellets' })) === 'gas' && W.heatSourceFor(A({ heating: 'none', heatSource: 'gas' })) === null);
    const sub = M.STEPS.utilities.more?.[0];
    t('… Karte: Station 2 nennt die Unterfrage mit Antworten und ⓘ (bei Heizwärme)', sub?.questionKey === 'setup.heatSource.title' && sub?.when?.heating === 'waerme'
      && sub.answers?.map(x => x.id).join() === 'known,unknown' && sub.answers.every(x => x.labelKey && x.effect) && sub.info?.length > 0, JSON.stringify(sub));
    t('… kein neuer Schritt: Einrichten hat weiter dieselben Schritte', M.MODES.setup.steps.join() === 'region,home,utilities,look,source,values,level,done');

    settings = withState('new');
    await open({ firstRun: true });
    next(); await tick();
    pick('setup-home', 'rent'); await tick(); next(); await tick();
    pick('setup-heating', 'gas'); await tick();
    t('… mit Gasheizung keine Unterfrage', !q('[data-role="heat-source"]'));
    pick('setup-heating', 'waerme'); await tick();
    const box = q('[data-role="heat-source"]');
    const radios = qa('input[name="setup-heat-source"]');
    t('… mit Heizwärme: „Womit wird die Wärme erzeugt?“ unter der Heizung, freiwillig, „Weiß ich nicht“ vorgewählt',
      !!box && (box.querySelector('legend')?.textContent || '').includes(i18n.t('setup.heatSource.title')) && (box.textContent || '').includes(i18n.t('setup.tank.optional'))
      && radios.map(r => r.value).join() === ['unknown', ...W.WAERME_SOURCES].join() && q('input[name="setup-heat-source"]:checked')?.value === 'unknown',
      `${box?.textContent?.replace(/\s+/g, ' ')} · ${radios.map(r => r.value).join()}`);
    t('… die Antworten heißen wie in Haushalt → Gebäude', W.WAERME_SOURCES.every(v => (q(`input[name="setup-heat-source"][value="${v}"]`)?.closest('label')?.textContent || '').includes(i18n.t(`settings.heatSource.${v}`))));
    // v3.14.0 — ein Brennstoff, ein Name im selben Schritt: Heißt eine Heizung wie ihre Verbrauchsart (utilityNames), trägt
    // die Antwort der Unterfrage in jeder Sprache genau diesen Namen (bis dahin nl „Huisbrandolie“ oben, „Stookolie“ unten;
    // it, es, pt mit einer Langform). Die Menge kommt aus dem Code: Heizungen mit eigener Art, die auch Quelle sein können.
    {
      const same = W.HEATINGS.filter(h => h.utility && h.id === h.utility && W.WAERME_SOURCES.includes(h.id)).map(h => h.id);
      const differ = [];
      for (const l of ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl']) {
        const c = JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', `${l}.json`), 'utf8'));
        for (const v of same) if (c.settings?.heatSource?.[v] !== c.utilityNames?.[v]) differ.push(`${l} ${v}: ${c.utilityNames?.[v]} ≠ ${c.settings?.heatSource?.[v]}`);
      }
      t('… Heizung und Unterfrage tragen in allen sieben Sprachen denselben Namen (Gas, Heizöl, Holzpellets, Fernwärme)',
        same.join() === 'gas,heizoel,pellets,fernwaerme' && differ.length === 0, `${same.join()} · ${differ.join(' | ')}`);
    }
    t('… ⓘ: die Erklärung der Karte steht dabei', (box?.textContent || '').replace(/\s+/g, ' ').includes(plainText(M.mapText(sub?.info?.[0] || 'x', i18n.t))));
    const effUnknown = flat(q('[data-role="heat-source-effect"]'));
    t('… Auswirkung bei „Weiß ich nicht“: ein Satz der Karte', !!sub && pattern(M.mapKeys(sub.answers[1].effect)[0]).test(effUnknown), effUnknown);
    pick('setup-heat-source', 'gas'); await tick();
    const effGas = flat(q('[data-role="heat-source-effect"]'));
    t('… Auswirkung bei Gas: ein Satz der Karte, nennt Gas und „Heizwärme kommt aus“', !!sub && pattern(M.mapKeys(sub.answers[0].effect)[0]).test(effGas)
      && effGas.includes(i18n.t('settings.heatSource.gas')) && effGas.includes(i18n.t('settings.field.waerme_energietraeger.label')), effGas);
    next(); await tick();
    q('[data-act="back"]').click(); await tick();
    t('… Zurück behält die Antwort', q('input[name="setup-heat-source"]:checked')?.value === 'gas');
    await closeAll();

    for (const [src, want] of [['gas', 'gas'], ['strom', 'strom'], ['fernwaerme', 'fernwaerme'], [null, undefined]]) {
      settings = withState('new');
      await open({ firstRun: true });
      await toDone({ home: 'rent', heating: 'waerme', heatSource: src });
      calls.length = 0;
      next(); await tick(150);
      t(`… Heizwärme mit ${src ?? '„Weiß ich nicht“'} → waerme_energietraeger ${want ?? '(nichts geschrieben)'}`, patchOf().waerme_energietraeger === want
        && (want !== undefined || !('waerme_energietraeger' in patchOf())), JSON.stringify(patchOf()));
    }
    settings = withState('new', { waerme_energietraeger: 'fernwaerme' });
    await open({ firstRun: true });
    next(); await tick();
    pick('setup-home', 'rent'); await tick(); next(); await tick();
    pick('setup-heating', 'waerme'); await tick();
    t('… steht unter Haushalt → Gebäude schon eine Quelle, fragt der Assistent nicht', !q('[data-role="heat-source"]'));
    await closeAll();

    // v3.14.0 — „Fertig“ nennt „Heizwärme kommt aus: …“ genau dann, wenn „Einrichten“ es einträgt (eine Regel; der Test
    // prüft beide Seiten: die Zeile vor dem Schluss und was danach gespeichert wird)
    const field = i18n.t('settings.field.waerme_energietraeger.label');
    for (const [heating, src, preset, want] of [['waerme', 'gas', null, 'gas'], ['waerme', null, null, null], ['waerme', 'strom', null, 'strom'],
      ['gas', null, null, 'gas'], ['none', null, null, null], ['waerme', 'gas', 'fernwaerme', null]]) {
      settings = withState('new', preset ? { waerme_energietraeger: preset } : {});
      await open({ firstRun: true });
      await toDone({ home: 'rent', heating, heatSource: src });
      const line = flat(q('[data-role="setup-summary-heat-source"]'));
      calls.length = 0;
      next(); await tick(150);
      const written = patchOf().waerme_energietraeger;
      t(`„Fertig“: Heizung ${heating}${src ? ` + ${src}` : ''}${preset ? ` (eingetragen: ${preset})` : ''} → ${want ? `„${field}: ${i18n.t(`settings.heatSource.${want}`)}“` : 'keine Zeile'}, gespeichert wie gesagt`,
        want ? line === `${field}: ${i18n.t(`settings.heatSource.${want}`)}` && written === want : !line && written === undefined, `${line} | ${written}`);
    }
  }

  // v3.14.0 — die Wohnform setzt den Gebäudetyp (Haushalt → Gebäude), nur wenn noch keiner gespeichert ist (`suggested_keys`
  // nennt ihn) und nur beim Einrichten: Eigentumswohnung → Wohnung, eigenes Haus → Ein-/Zweifamilienhaus, Miete → nichts
  // (Frage offen); beim Ergänzen ist die Wohnform aus dem Gespeicherten vorbelegt, keine neue Antwort
  {
    const SUG = ['update_check', 'gebaeudetyp'];
    t('Gebäudetyp aus der Wohnform: Wohnung → whg, Haus → efh, Miete → keiner', typeof W.buildingTypeFor === 'function'
      && W.buildingTypeFor(A({ home: 'flat' })) === 'whg' && W.buildingTypeFor(A({ home: 'house' })) === 'efh'
      && W.buildingTypeFor(A({ home: 'rent' })) === null && W.buildingTypeFor(A({})) === null);
    for (const [home, sug, want] of [['flat', SUG, 'whg'], ['house', SUG, 'efh'], ['rent', SUG, undefined], ['flat', ['update_check'], undefined], ['flat', undefined, undefined]]) {
      settings = withState('new', sug ? { suggested_keys: sug } : {});
      await open({ firstRun: true });
      await toDone({ home, heating: 'none' });
      calls.length = 0;
      next(); await tick(150);
      t(`Einrichten: ${home}${sug ? (sug.includes('gebaeudetyp') ? '' : ' (Gebäudetyp schon gespeichert)') : ' (älterer Server ohne Liste)'} → gebaeudetyp ${want ?? '(nichts geschrieben)'}`,
        patchOf().gebaeudetyp === want && (want !== undefined || !('gebaeudetyp' in patchOf())), JSON.stringify(patchOf()));
    }
    const keepHouse = house;
    house = { empty: false, marker: null, utilities: { strom: { meters: 1, readings: 10, contracts: 1 }, fernwaerme: { meters: 1, readings: 10, contracts: 1 } },
      meters: [{ utility: 'strom', role: 'household' }] };
    settings = withState('ready', { setup_pending: false, active_utilities: ['strom', 'fernwaerme'], setup_persona: 'etw-fernwaerme', wohnverhaeltnis: 'eigentum',
      ui_level: 'beginner', suggested_keys: SUG });
    await open();
    await click('[data-act="path-setup"]');
    for (let i = 0; i < 6 && step() !== 'done'; i++) { next(); await tick(); }
    calls.length = 0;
    next(); await tick(150);
    t('Ergänzen: kein Gebäudetyp aus der vorbelegten Wohnform (Wohnung)', writes().some(c => c.path === '/api/settings' && 'setup_pending' in (c.body || {}))
      && !writes().some(c => 'gebaeudetyp' in (c.body || {})), JSON.stringify(writes().map(c => c.body)));
    await closeAll();
    house = keepHouse;
  }

  // „Wie kommen neue Werte dazu?“ → Rechnungen: der Satz nennt den Ort, an dem die Liste den Posteingang wirklich zeigt
  settings = withState('new');
  await open({ firstRun: true });
  next(); await tick();
  pick('setup-home', 'rent'); await tick(); next(); await tick();
  pick('setup-heating', 'none'); await tick(); next(); await tick();
  pick('setup-look', 'setup'); await tick(); next(); await tick();
  pick('setup-source', 'none'); await tick(); next(); await tick();
  pick('setup-values', 'docs'); await tick();
  const eff = q('[data-role="setup-effect"]')?.textContent || '';
  t('Rechnungen laufend: der Satz nennt die Liste, die Gruppe „Wege für deine Werte“ und „empfohlen“, nicht „oben“',
    eff.includes(i18n.t('help.setup.title')) && eff.includes(i18n.t('onboarding.group.ways.title')) && eff.includes(i18n.t('onboarding.recommended'))
    && !/\boben\b/.test(eff), eff);
  await closeAll();
  {
    const S = await import(`${JS}/lib/onboarding-steps.js`);
    const U2 = [{ key: 'strom', reading_kind: 'cumulative', has_contracts: true }];
    const items = S.deriveSteps({ utilities: U2, active: ['strom'], meters: { strom: [{ id: 'm1' }] }, readings: {}, contracts: {}, deliveries: {},
      settings: { wohnverhaeltnis: 'miete', setup_way: 'docs' } }, { level: 'beginner', admin: true }).items.filter(i => /^inbox/.test(i.id));
    t('… und dort steht er: Auslesen und erste Rechnung unter „Wege für deine Werte“, empfohlen', items.length === 2
      && items.every(i => i.group === 'ways' && i.recommended && !i.shownIn), JSON.stringify(items.map(i => [i.id, i.group, i.recommended, i.shownIn])));
  }

  // „Neu einrichten“ (Ergänzen): „Am Schluss legen wir an“ nennt nur Arten ohne Zähler, wie „Fertig“
  house = { empty: false, marker: null, utilities: { strom: { meters: 1, readings: 30 }, wasser: { meters: 1, readings: 12 } },
    meters: [{ utility: 'strom', role: 'household' }, { utility: 'wasser' }] };
  settings = withState('ready', { setup_pending: false, active_utilities: ['strom', 'wasser'], wohnverhaeltnis: 'miete', setup_persona: 'mieterin' });
  await open();
  await click('[data-act="path-setup"]');
  next(); await tick(); next(); await tick();
  pick('setup-heating', 'waerme'); await tick();
  q('input[name="setup-extra"][value="pv"]').click(); await tick();
  const fx = q('[data-role="setup-effect"]')?.textContent || '';
  t('Ergänzen: „Am Schluss legen wir an“ nur Heizwärme und PV, nicht Strom und Wasser (haben Zähler)',
    /Heizwärme, PV-Einspeisung, PV-Erzeugung/.test(fx) && !/Strom|Wasser/.test(fx), fx);
  for (let i = 0; i < 3; i++) { next(); await tick(); }
  t('… dieselben Arten wie „Fertig“', step() === 'done' && q('[data-role="setup-summary-meters"]')?.textContent === '3 neue Zähler: Heizwärme, PV-Einspeisung, PV-Erzeugung',
    q('[data-role="setup-summary-meters"]')?.textContent);
  q('[data-act="back"]').click(); await tick(); q('[data-act="back"]').click(); await tick(); q('[data-act="back"]').click(); await tick();
  pick('setup-heating', 'none'); await tick();
  q('input[name="setup-extra"][value="pv"]').click(); await tick();
  t('… nur Arten mit Zählern gewählt: kein Satz über Neues', step() === 'utilities' && !q('[data-role="setup-effect"]'), q('[data-role="setup-effect"]')?.textContent);
  await closeAll();
  house = { empty: true, marker: null, utilities: {}, meters: [] };

  // Hinweis auf neue Versionen: vorgeschlagen, solange niemand ihn gespeichert hat (`suggested_keys`); nach „Ganz leer“ (der
  // Assistent kommt von selbst wie beim ersten Start) der gespeicherte Wert
  for (const [stored, label] of [[false, 'abgeschaltet'], [true, 'eingeschaltet']]) {
    settings = withState('new', { setup_pending: true, update_check: stored, suggested_keys: [] });
    state.invalidateSettings();
    await W.maybeStartSetup(null);
    await tick(80);
    await toDone({ heating: 'gas' });
    t(`nach „Ganz leer“ (${label} behalten): „Fertig“ zeigt den gespeicherten Wert`, step() === 'done' && q('input[name="setup-update-check"]')?.checked === stored);
    calls.length = 0;
    next(); await tick(150);
    t('… und „Einrichten“ speichert ihn', patchOf().update_check === stored, JSON.stringify(patchOf()));
  }
  settings = withState('new', { setup_pending: true, update_check: false, suggested_keys: ['update_check'] });
  state.invalidateSettings();
  await W.maybeStartSetup(null);
  await tick(80);
  await toDone({ heating: 'gas' });
  t('erster Start (nie gespeichert): vorgeschlagen wie bisher', q('input[name="setup-update-check"]')?.checked === true);
  await closeAll();

  // Tank: Bestand über der Größe (vertauschte Felder) am Feld, bevor es weitergeht; wie Peilstände 2 % Ablesetoleranz
  t('Tank: Bestand über der Größe ist ein Fehler am Bestand, 2 % darüber nicht', W.tankInput({ capacity: '1000', initial: '5000' }).missing.join() === 'initial_above'
    && W.tankInput({ capacity: '100', initial: '900' }).missing.join() === 'initial_above' && W.tankInput({ capacity: '1000', initial: '1020' }).missing.length === 0
    && W.tankInput({ capacity: '1000', initial: '1000' }).missing.length === 0 && W.tankInput({ capacity: '', initial: '' }).later);
  settings = withState('new');
  await open({ firstRun: true });
  next(); await tick();
  pick('setup-home', 'house'); await tick(); next(); await tick();
  pick('setup-heating', 'pellets'); await tick();
  type(q('#setup-tank-capacity-pellets'), '100'); type(q('#setup-tank-initial-pellets'), '900');
  next(); await tick();
  t('… im Assistenten: bleibt bei „Womit?“, Satz am Bestand, Fokus dort', step() === 'utilities' && q('#setup-tank-initial-pellets-msg')?.textContent === i18n.t('setup.tank.initialAbove')
    && q('#setup-tank-capacity-pellets-msg')?.hidden && document.activeElement === q('#setup-tank-initial-pellets'), q('#setup-tank-initial-pellets-msg')?.textContent);
  type(q('#setup-tank-initial-pellets'), '90');
  t('… getippt: der Fehler geht', q('#setup-tank-initial-pellets-msg')?.hidden === true);
  next(); await tick();
  t('… passt: weiter', step() === 'look', step());
  await closeAll();
  // der Server sagt es (älterer Stand dieser Seite, anderer Weg): zurück zu „Womit?“, Satz am Bestand
  settings = withState('new');
  await open({ firstRun: true });
  await toDone({ heating: 'heizoel', tank: ['3000', '1500'] });
  setupFails = { success: false, error: 'Der Bestand ist größer als der Tank', code: 'errors.household.tankAboveCapacity', detail: { above_capacity: ['heizoel'] } };
  calls.length = 0;
  next(); await tick(150);
  t('… Antwort des Servers: zurück zu „Womit?“, Satz am Bestand, nichts weiter geschrieben', step() === 'utilities'
    && q('#setup-tank-initial-heizoel-msg')?.textContent === i18n.t('setup.tank.initialAbove') && writes().length === 1, `${step()} · ${writes().length}`);
  await closeAll();
  // v3.14.0 (Tor) — der Server weist den früheren Tag ab (422, etwa weil sein Tag ein anderer ist als der des Geräts):
  // zurück zu „Womit?“, der Satz am Feld des Tags
  settings = withState('new');
  await open({ firstRun: true });
  await toDone({ heating: 'heizoel', tank: ['3000', '1500'] });
  setupFails = { success: false, error: 'Bestand an einem früheren Tag (Heizöl): Der Tag muss vor heute liegen.', code: 'errors.household.earlierNotBeforeToday',
    detail: { earlier: { heizoel: 'earlier_not_before' } } };
  next(); await tick(150);
  t('… früherer Tag vom Server abgewiesen (422): zurück zu „Womit?“, Satz am Feld des Tags', step() === 'utilities'
    && q('#setup-tank-earlierDate-heizoel-msg')?.textContent === i18n.t('setup.tank.earlierNotBefore')
    && q('#setup-tank-earlierDate-heizoel')?.getAttribute('aria-invalid') === 'true', `${step()} · ${q('#setup-tank-earlierDate-heizoel-msg')?.textContent}`);
  await closeAll();
}

// ── Link zur Kurzauswahl: speichert wie der Schluss (mit der vorgeschlagenen Stufe) und öffnet den Wegweiser ──
console.log('Kurzauswahl in der Hilfe');
location.hash = '#/settings'; await tick(60);
settings = withState('new');
await open({ firstRun: true });
next(); await tick();
q('input[name="setup-home"][value="rent"]').click(); await tick(); next(); await tick();
q('input[name="setup-heating"][value="none"]').click(); await tick(); next(); await tick();
q('input[name="setup-look"][value="setup"]').click(); await tick(); next(); await tick();
q('input[name="setup-source"][value="none"]').click(); await tick(); next(); await tick();
calls.length = 0;
q('[data-role="setup-way"] a').click(); await tick(150);
t('Der Link speichert wie „Einrichten“ (zuerst die Zähler, dann fertig) und öffnet die Kurzauswahl', writes().some(c => c.path === '/api/settings' && c.body?.setup_pending === false)
  && writes()[0]?.path === '/api/household/setup' && location.hash === '#/help/setups' && !modal(), location.hash);
t('… zur Miete: Wohnverhältnis miete, Persona mieterin, Stufe wie vorgeschlagen (Einsteiger)',
  writes().find(c => c.path === '/api/settings' && 'setup_persona' in (c.body || {}))?.body?.wohnverhaeltnis === 'miete'
  && writes().find(c => c.path === '/api/settings' && 'setup_persona' in (c.body || {}))?.body?.setup_persona === 'mieterin'
  && writes().some(c => c.body?.ui_level === 'beginner'));

// ── Land und Sprache gewechselt: über denselben Weg wie die Einstellungen ──
console.log('Speichern: Land und Sprache');
location.hash = '#/settings'; await tick(60);
settings = withState('new');
await open({ firstRun: true });
change(q('#setup-lang'), 'en'); await tick(80);
change(q('#setup-country'), 'AT'); await tick();
next(); await tick();
q('input[name="setup-home"][value="flat"]').click(); await tick(); next(); await tick();
q('input[name="setup-heating"][value="fernwaerme"]').click(); await tick(); next(); await tick();
q('input[name="setup-look"][value="setup"]').click(); await tick(); next(); await tick();
q('input[name="setup-source"][value="none"]').click(); await tick(); next(); await tick();
next(); await tick(); next(); await tick();
calls.length = 0;
next(); await tick(150);
{
  const country = writes().filter(c => c.path === '/api/settings/country');
  t('Land gewechselt: einmal POST /api/settings/country mit Profil, nach den Zählern', country.length === 1 && country[0].body.country === 'AT' && country[0].body.profile === true
    && writes().findIndex(c => c.path === '/api/household/setup') < writes().findIndex(c => c.path === '/api/settings/country'), JSON.stringify(country.map(c => c.body)));
  t('Sprache gewechselt: Standardsprache der Installation', writes().some(c => c.path === '/api/settings' && c.body?.language === 'en'));
  t('Sprache bleibt nach dem Schluss', i18n.getLocale() === 'en');
}
await i18n.initI18n('de');
state.invalidateUtilities();

// ── Einmalig Umzug und Rechnungen: das Ziel nach dem Schluss ───────────
console.log('Daten: einmalige Wege');
for (const [source, values, target, way, src] of [['move', 'ha', '#/settings/data?move=1', 'homeassistant', 'move'], ['docs', 'later', '#/inbox', 'later', 'docs']]) {
  location.hash = '#/settings'; await tick(60);
  await open({ firstRun: true });
  next(); await tick();
  q('input[name="setup-home"][value="rent"]').click(); await tick(); next(); await tick();
  q('input[name="setup-heating"][value="none"]').click(); await tick(); next(); await tick();
  q('input[name="setup-look"][value="setup"]').click(); await tick(); next(); await tick();
  q(`input[name="setup-source"][value="${source}"]`).click(); await tick(); next(); await tick();
  q(`input[name="setup-values"][value="${values}"]`).click(); await tick(); next(); await tick();
  // v3.15.0 (#104, L-A3 F9) — zur Miete bleibt der Vorschlag Einsteiger (bis v3.14 „Erfahren“), der Weg schaltet die Technik ein
  if (values === 'ha') t('Home Assistant als Weg zur Miete: Vorschlag Einsteiger, „Technik und Anbindungen zeigen“ an',
    q('[data-role="level-suggested"]')?.closest('label')?.querySelector('input')?.value === 'beginner' && q('#setup-tech')?.checked === true);
  next(); await tick();
  calls.length = 0;
  next(); await tick(150);
  const patch = writes().find(c => c.path === '/api/settings' && 'setup_way' in (c.body || {}));
  t(`einmalig ${source}, laufend ${values}: gespeichert getrennt, danach ${target}`, patch?.body?.setup_way === way && patch?.body?.setup_source === src
    && location.hash === target, `${JSON.stringify(patch?.body)} → ${location.hash}`);
}

// ── Sicherung dieser App (U-D): einspielen, nichts gespeichert ─────────
location.hash = '#/settings'; await tick(60);
await open({ firstRun: true });
next(); await tick();
q('input[name="setup-home"][value="flat"]').click(); await tick(); next(); await tick();
q('input[name="setup-heating"][value="fernwaerme"]').click(); await tick(); next(); await tick();
q('input[name="setup-look"][value="setup"]').click(); await tick(); next(); await tick();
q('input[name="setup-source"][value="backup"]').click(); await tick();
calls.length = 0;
next(); await tick(80);
t('Sicherung dieser App: zu „Sicherung einspielen“, nichts gespeichert, kein Entwurf', location.hash === '#/settings/data?field=backup' && writes().length === 0
  && !modal() && !localStorage.getItem(W.DRAFT_KEY), location.hash);

// ── Leer anfangen (E3): keine Art eingeschaltet ────────────────────────
console.log('Leer anfangen');
location.hash = '#/settings'; await tick(60);
settings = withState('new');
await open({ firstRun: true });
next(); await tick();
q('input[name="setup-home"][value="rent"]').click(); await tick(); next(); await tick();
q('input[name="setup-heating"][value="none"]').click(); await tick(); next(); await tick();
calls.length = 0;
await click('[data-act="path-empty"]');
await tick(80);
{
  const patch = writes().find(c => c.path === '/api/settings' && 'setup_pending' in (c.body || {}));
  t('Leer anfangen: fertig, keine Art eingeschaltet (gespeicherte leere Wahl, E3)', patch?.body?.setup_pending === false
    && JSON.stringify(patch?.body?.active_utilities) === '[]' && !('setup_way' in patch.body), JSON.stringify(patch?.body));
  t('… keine Zähler (kein POST /api/household/setup), kein Land, Stufe Einsteiger', !writes().some(c => /household\/setup|settings\/country/.test(c.path))
    && writes().some(c => c.path === '/api/settings' && c.body?.ui_level === 'beginner'), JSON.stringify(writes().map(c => c.body)));
  t('… zur Übersicht mit der Liste „Erste Schritte“', location.hash === '#/' && !modal(), location.hash);
}

// ── Später weitermachen (U-X, E2): Entwurf nur auf diesem Gerät ────────
console.log('Später weitermachen');
location.hash = '#/settings'; await tick(60);
settings = withState('new');
localStorage.removeItem(W.DRAFT_KEY);
await open({ firstRun: true });
change(q('#setup-lang'), 'en'); await tick(80);
next(); await tick();
q('input[name="setup-home"][value="house"]').click(); await tick(); next(); await tick();
q('input[name="setup-heating"][value="gas"]').click(); await tick(); q('input[name="setup-extra"][value="pv"]').click(); await tick(); next(); await tick();
q('input[name="setup-look"][value="setup"]').click(); await tick(); next(); await tick();
q('input[name="setup-source"][value="none"]').click(); await tick(); next(); await tick();
calls.length = 0;
await click('[data-act="later"]');
{
  const d = W.readDraft();
  t('Später weitermachen: Antworten und Schritt auf diesem Gerät, nichts an den Server, die Sprache bleibt', !modal() && writes().length === 0 && d?.step === 'values'
    && d?.answers?.heating === 'gas' && d?.answers?.pv === true && d?.language === 'en' && d?.state === 'new' && i18n.getLocale() === 'en', JSON.stringify(d));
}
await i18n.initI18n('de');
await open({ firstRun: true });
// v3.14.0 — der Name der Station wie in der Leiste und „Schritt 4 von 6 · Daten“ (bis dahin der Unterschritt „Werte“)
t('Beim nächsten Öffnen: „Weitermachen bei Schritt 4 (Daten)?“', /Weitermachen bei Schritt 4 \(Daten\)/.test(q('[data-role="setup-draft"]')?.textContent || '')
  && !/Werte/.test(q('[data-role="setup-draft"]')?.textContent || ''), q('[data-role="setup-draft"]')?.textContent);
await click('[data-act="draft-resume"]');
await tick(80);
t('… Weitermachen: bei „Wie kommen neue Werte dazu?“, Antworten und Sprache wie vorher', step() === 'values' && i18n.getLocale() === 'en'
  && progress() === 'Step 4 of 6 · Data', `${step()} · ${progress()}`);
q('[data-act="back"]').click(); await tick(); q('[data-act="back"]').click(); await tick(); q('[data-act="back"]').click(); await tick();
t('… zurück bei „Womit?“: Gas und PV wie gemerkt', step() === 'utilities' && q('input[name="setup-heating"][value="gas"]')?.checked && q('input[name="setup-extra"][value="pv"]')?.checked);
await click('[data-act="skip"]');
t('… Abbrechen verwirft den Entwurf', !localStorage.getItem(W.DRAFT_KEY) && !modal());
await i18n.initI18n('de');
// ein Entwurf aus einem anderen Stand des Hauses (hier: inzwischen eingerichtet) gilt nicht
W.saveDraft({ path: 'setup', state: 'new', step: 'level', answers: { home: 'rent' } });
house = { empty: false, marker: null, utilities: { strom: { meters: 1 } }, meters: [] };
settings = withState('setup', { setup_pending: false, active_utilities: ['strom'] });
await open();
await click('[data-act="path-setup"]');
t('Entwurf eines anderen Stands (neu → eingerichtet): keine Rückfrage, verworfen', !q('[data-role="setup-draft"]') && !localStorage.getItem(W.DRAFT_KEY));
await closeAll();
house = { empty: true, marker: null, utilities: {}, meters: [] };

// ── Erst ansehen (U-A): passender Beispielhaushalt, später weiter bei „Daten“ ──
console.log('Erst ansehen');
location.hash = '#/settings'; await tick(60);
settings = withState('new');
await open({ firstRun: true });
next(); await tick();
q('input[name="setup-home"][value="house"]').click(); await tick(); next(); await tick();
q('input[name="setup-heating"][value="heat_pump"]').click(); await tick(); next(); await tick();
q('input[name="setup-look"][value="see"]').click(); await tick();
t('Erst ansehen: Auswirkung nennt den Rückweg zu „Daten“, Weiter: Beispielhaushalt', /bei „Daten“ weiter/.test(q('[data-role="setup-effect"]')?.textContent || '')
  && nextText() === 'Weiter: Beispielhaushalt', nextText());
next(); await tick();
t('… der Haushalt zu den Antworten vorgewählt und markiert (Haus mit Wärmepumpe → modern), die übrigen wählbar', step() === 'household'
  && q('input[name="setup-household"]:checked')?.value === 'eigenheim-modern' && !!q('input[name="setup-household"][value="eigenheim-modern"]')?.closest('label')?.querySelector('[data-role="household-match"]')
  && qa('input[name="setup-household"]').length === 6 && progress() === 'Schritt 3 von 4 · Ansehen oder einrichten', progress());   // v3.15.0: sechs (Balkonkraftwerk)
next(); await tick();
t('… dann die Stufe mit dem Vorschlag des Haushalts, letzter Knopf „Beispielhaushalt ansehen“', step() === 'level' && nextText() === 'Beispielhaushalt ansehen', nextText());
calls.length = 0;
next(); await tick(150);
{
  const d = W.readDraft();
  t('… eingespielt (Stufe, dann der Haushalt); die Antworten bleiben als Entwurf mit dem Ziel „Daten“', writes().some(c => c.path === '/api/demo/import' && c.body?.persona === 'eigenheim-modern')
    && d?.after === 'demo' && d?.step === 'source' && d?.answers?.heating === 'heat_pump' && d?.answers?.look === 'setup', JSON.stringify(d));
}
await closeAll();
// „Jetzt mein Haus einrichten“: nach dem Verlassen ist das Haus wieder neu, der Assistent macht ohne Rückfrage dort weiter
settings = withState('new');
await open({ firstRun: true, resume: true });
await tick(80);
t('Jetzt mein Haus einrichten: weiter bei „Hast du schon Daten?“ mit den Antworten aus 1 und 2', step() === 'source' && progress() === 'Schritt 4 von 6 · Daten'
  && !q('[data-role="setup-draft"]'), `${step()} · ${progress()}`);
q('[data-act="back"]').click(); await tick(); q('[data-act="back"]').click(); await tick();
t('… zurück bei „Womit?“: Wärmepumpe wie vorher', step() === 'utilities' && q('input[name="setup-heating"][value="heat_pump"]')?.checked);
await click('[data-act="skip"]');

// ── App für Home Assistant (D13) ───────────────────────────────────────
console.log('App für Home Assistant');
{
  const meta = document.createElement('meta');
  meta.name = 'et-ingress-host';
  meta.content = 'local-energietracker';
  document.head.append(meta);
  settings = withState('new');
  await open({ firstRun: true });
  next(); await tick();
  q('input[name="setup-home"][value="flat"]').click(); await tick(); next(); await tick();
  q('input[name="setup-heating"][value="fernwaerme"]').click(); await tick(); next(); await tick();
  q('input[name="setup-look"][value="setup"]').click(); await tick(); next(); await tick();
  q('input[name="setup-source"][value="none"]').click(); await tick(); next(); await tick();
  t('in der App für Home Assistant: laufend „Home Assistant“ vorgewählt, gesagt', q('input[name="setup-values"]:checked')?.value === 'ha' && !!q('[data-role="setup-ha-app"]'),
    q('input[name="setup-values"]:checked')?.value);
  // v3.14.0 — „Fertig“: statt „Auf neue Versionen hinweisen“ der Hinweis auf „Automatische Updates“ in Home Assistant; der
  // Schluss schreibt `update_check` nicht (in der App aktualisiert Home Assistant)
  next(); await tick();
  // v3.15.0 (#104, L-A3 F9) — der vorgewählte Weg Home Assistant schaltet die Technik ein, die Stufe bleibt Einsteiger
  t('in der App für Home Assistant, „Stufe“: Einsteiger (Wohnung), „Technik und Anbindungen zeigen“ an', step() === 'level'
    && q('input[name="setup-level"]:checked')?.value === 'beginner' && q('#setup-tech')?.checked === true, step());
  next(); await tick();
  t('in der App für Home Assistant, „Fertig“: kein Haken „Auf neue Versionen hinweisen“, Hinweis auf „Automatische Updates“',
    step() === 'done' && !q('input[name="setup-update-check"]') && (q('[data-role="setup-auto-update"]')?.textContent || '').includes(`„${i18n.t('settings.haApp.autoUpdateName')}“`),
    `${step()} · ${q('[data-role="setup-auto-update"]')?.textContent}`);
  calls.length = 0;
  next(); await tick(150);
  const patch = writes().find(c => c.path === '/api/settings' && 'setup_pending' in (c.body || {}));
  t('… der Schluss schreibt `update_check` nicht', !!patch && !('update_check' in patch.body), JSON.stringify(patch?.body));
  t('… und speichert „Technik an“ als eigene Wahl', writes().some(c => c.body?.ui_tech === true), JSON.stringify(writes().map(c => c.body)));
  await closeAll();
  // L-A3 F9 — nur wo der Assistent nach dem Weg fragt: Beim Beispielhaushalt (ohne Schritt „Daten“) folgt der Schalter
  // der Stufe, auch wenn die Antworten in der App Home Assistant vorwählen
  levels.applyTech(null);
  settings = withState('new');
  await open({ start: 'demo' });
  q('input[name="setup-household"][value="mieterin"]').click(); await tick(); next(); await tick();
  t('in der App für Home Assistant, Beispielhaushalt: der Schalter folgt der Stufe (Mieterin, Einsteiger: aus)', step() === 'level'
    && q('#setup-tech')?.checked === false, `${step()} · ${q('#setup-tech')?.checked}`);
  await closeAll();
  levels.applyTech(null);
  meta.remove();
}

// ── Beispielhaushalt in einer Installation (direkt geöffnet) ───────────
console.log('Beispielhaushalt ansehen (direkt)');
location.hash = '#/settings'; await tick(60);
settings = withState('new');
await open({ start: 'demo' });
t('Einstieg direkt in die Wahl: Schritt 1 von 2 · Beispielhaushalt, sechs Haushalte mit ihren Arten, nichts vorgewählt', progress() === 'Schritt 1 von 2 · Beispielhaushalt'
  && qa('input[name="setup-household"]').length === 6 && qa('[data-role="household-arts"]')[0]?.textContent === 'Strom · Wasser · Heizwärme'
  && !q('input[name="setup-household"]:checked'), progress());
t('… sagt, dass er seine Arten setzt, und dass die Daten unberührt bleiben', !!q('[data-role="household-sets"]')?.textContent
  && /bleiben unberührt/.test(q('[data-role="household-safe"]')?.textContent || '') && !!q('[data-role="household-safe"] strong'));
t('… Bilder je Haushalt, als Zier', qa('.setup-choice__art svg.ill').length === W.PERSONAS.length && qa('.setup-choice__art svg.ill').every(s => s.getAttribute('aria-hidden') === 'true'));
q('input[name="setup-household"][value="eigenheim-klassisch"]').click(); await tick();
next(); await tick();
t('Schritt 2 von 2 · Stufe mit dem Vorschlag des Haushalts', progress() === 'Schritt 2 von 2 · Stufe' && q('input[name="setup-level"]:checked')?.value === 'advanced'
  && nextText() === 'Beispielhaushalt ansehen', `${progress()} · ${nextText()}`);
q('[data-act="back"]').click(); await tick();
t('Zurück behält die Wahl', q('input[name="setup-household"][value="eigenheim-klassisch"]')?.checked);
q('[data-act="back"]').click(); await tick();
t('… und davor im neuen Haus der Anfang des Assistenten', step() === 'region' && progress() === 'Schritt 1 von 6 · Sprache', `${step()} · ${progress()}`);
await closeAll();
await open({ start: 'demo' });
q('input[name="setup-household"][value="eigenheim-klassisch"]').click(); await tick();
next(); await tick();
calls.length = 0;
next(); await tick(150);
{
  const w = writes();
  t('Leeres Haus: Stufe, dann der Haushalt, ohne Arten und Einrichtung davor (Bruchstelle 6)', w.length === 2 && w[0].body?.ui_level === 'advanced'
    && w[1].path === '/api/demo/import' && w[1].body?.persona === 'eigenheim-klassisch' && !w.some(c => 'active_utilities' in (c.body || {})), JSON.stringify(w));
}
await closeAll();
// Haus mit Daten: die Rückfrage abbrechen speichert nichts (Bruchstelle 7)
demoEmpty = false;
settings = withState('setup', { setup_pending: false });
await open({ start: 'demo' });
q('input[name="setup-household"][value="mieterin"]').click(); await tick();
next(); await tick();
calls.length = 0;
next(); await tick(80);
const confirmBox = [...document.querySelectorAll('#modal-root .modal')].at(-1);
t('mit Daten: Rückfrage vor dem Einspielen', document.querySelectorAll('#modal-root .modal').length === 2 && /ersetzt deine Daten/.test(confirmBox?.textContent || ''),
  confirmBox?.textContent.replace(/\s+/g, ' ').slice(0, 120));
confirmBox?.querySelector('[data-act="cancel"]')?.click(); await tick(80);
t('… abgebrochen: nichts gespeichert, der Assistent bleibt offen', writes().length === 0 && document.querySelectorAll('#modal-root .modal').length === 1
  && !q('[data-act="next"]').disabled, JSON.stringify(writes()));
await closeAll();
demoEmpty = true;

// v3.14.0 — ein Name je Beispielhaushalt überall: die Wahl heißt wie Leiste, Hauszustand und Dialog „Verlassen“
// (demoBanner.persona, demo-leave.js demoName), darunter ein beschreibender Satz. „Anderer Beispielhaushalt“: Der gerade
// geladene ist markiert („geladen“) und nicht als Ziel vorgewählt.
{
  const titles = () => qa('input[name="setup-household"]').map(i => i.closest('label')?.querySelector('.setup-choice__body > strong')?.textContent || '');
  settings = withState('new');
  await open({ start: 'demo' });
  const want = W.PERSONAS.map(p => i18n.t(`demoBanner.persona.${p.key}`));
  t('Wahl des Beispielhaushalts: derselbe Name wie Leiste und Hauszustand, darunter ein Satz', titles().join(' | ') === want.join(' | ')
    && W.PERSONAS.every(p => flat(q(`input[name="setup-household"][value="${p.id}"]`)?.closest('label')).includes(i18n.t(`setup.persona.${p.key}.text`)))
    && !qa('[data-role="household-loaded"]').length, titles().join(' | '));
  await closeAll();
  // die UI-Referenz (DE/EN) nennt die Beispielhaushalte mit denselben Namen (Tabelle „Beispielhaushalt | Verbrauchsarten | Stufe“)
  const docMiss = [];
  for (const [lang, file, q1, q2] of [['de', 'docs/referenz/ansichten.md', '„', '“'], ['en', 'docs/en/referenz/ansichten.md', '“', '”']]) {
    const src = readFileSync(resolve(ROOT, file), 'utf8');
    const cat = JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', `${lang}.json`), 'utf8'));
    for (const p of W.PERSONAS) if (!src.includes(`| ${q1}${cat.demoBanner.persona[p.key]}${q2} (\`${p.id}\`)`)) docMiss.push(`${lang}: ${p.id}`);
  }
  t('… die UI-Referenz (DE/EN) nennt sie ebenso', docMiss.length === 0, docMiss.join(', '));
  house = { empty: false, marker: { persona: 'mieterin', loaded_at: '2026-11-20T10:00:00+01:00', snapshot: 'pre-demo-x.json', snapshot_available: true },
    utilities: { strom: { meters: 1, readings: 2 } }, meters: [] };
  settings = withState('demo', { setup_pending: false });
  await open({ start: 'demo' });
  const loaded = qa('[data-role="household-loaded"]');
  t('Anderer Beispielhaushalt: der geladene ist markiert „geladen“ und nicht vorgewählt, ohne Wahl kein Weiter',
    loaded.length === 1 && loaded[0].closest('label')?.querySelector('input')?.value === 'mieterin' && flat(loaded[0]) === i18n.t('setup.household.loaded')
    && !q('input[name="setup-household"]:checked') && q('[data-act="next"]').disabled, loaded.map(flat).join());
  await closeAll();
  house = { empty: true, marker: null, utilities: {}, meters: [] };
}

// v3.14.0 — Willkommen in Schritt 1: ein, zwei Zeilen über der Frage nach der Sprache (was die App tut, vor dem Schluss
// entsteht nichts), nur im neuen Haus (Einrichten); kein eigener Schritt, nicht im Assistenten des Mitglieds
{
  const saved = settings;
  const welcome = () => q('[data-role="setup-welcome"]');
  settings = withState('new', { setup_pending: true });
  levels.setSession(null);
  await open({ firstRun: true });
  const w = welcome();
  const above = !!w && !!q('.setup__question') && !!(w.compareDocumentPosition(q('.setup__question')) & 4);
  t('Schritt 1 im neuen Haus: Willkommen über der Frage nach der Sprache, kein eigener Schritt', step() === 'region' && above
    && progress() === 'Schritt 1 von 6 · Sprache' && flat(w) === plainText(i18n.t('setup.welcome.text'))
    && /Energietracker/.test(flat(w)) && /Schluss/.test(flat(w)), `${progress()} · darüber ${above} · ${flat(w)}`);
  next(); await tick();
  t('… nur in Schritt 1', step() === 'home' && !welcome(), step());
  await closeAll();
  levels.setSession({ mode: 'password', role: 'member', authenticated: true });
  await open();
  t('Mitglied („Meine Einstellungen“): Schritt 1 ohne Willkommen', step() === 'region' && !!q('.setup__question') && !welcome(), step());
  await closeAll();
  levels.setSession(null);
  const missing = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'].filter(l => {
    const v = JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', `${l}.json`), 'utf8')).setup?.welcome?.text;
    return typeof v !== 'string' || !v.includes('Energietracker');
  });
  t('… Willkommen in allen sieben Sprachen', missing.length === 0, missing.join());
  settings = saved;
  state.invalidateSettings();
}

// ── Eingerichtetes Haus: Ergänzen (D19) ────────────────────────────────
console.log('Ergänzen im eingerichteten Haus');
house = {
  empty: false, marker: null,
  utilities: { gas: { meters: 1, readings: 40, contracts: 1 }, strom: { meters: 2, readings: 80, contracts: 1 }, pv_einspeisung: { meters: 0 }, wasser: { meters: 0, readings: 0 } },
  meters: [{ utility: 'strom', role: 'household' }, { utility: 'strom', role: 'heat_pump' }],
};
peopleCount = 2; remindersCount = 1;
settings = withState('ready', { setup_pending: false, active_utilities: ['gas', 'strom'], setup_persona: 'eigenheim-modern', wohnverhaeltnis: 'eigentum', ui_level: 'expert',
  setup_way: 'docs', connections: ['homeassistant', 'notifications'] });   // v3.14.0 (Merge O6+O6b) — mit Benachrichtigungen
levels.applyLevel('expert');
await open();
t('„Du hast schon Daten“ mit der Zählung (kein Assistent ab „Sprache“)', q('.setup__question')?.textContent === 'Du hast schon Daten'
  && q('[data-role="existing-counts"]')?.textContent === 'Im Haushalt: 3 Zähler, 120 Ablesungen, 2 Verträge.', q('[data-role="existing-counts"]')?.textContent);
t('… Weiter mit deinen Daten, Neu anfangen; ohne Markierung kein Verlassen', paths() === 'path-setup,reset'
  && /Deine Werte bleiben/.test(q('[data-act="path-setup"]')?.textContent || ''), paths());
t('… klein: Beispielhaushalt ansehen (Verwalter)', qa('[data-role="start-more"] [data-act]').map(b => b.dataset.act).join() === 'path-demo');
calls.length = 0;
await click('[data-act="reset"]');
t('Neu anfangen: Dialog unter Daten und Sicherung (?reset=1), nichts geschrieben', location.hash === '#/settings/data?reset=1' && writes().length === 0 && !modal(), location.hash);
await open();
await click('[data-act="path-setup"]');
t('Ergänzen: fünf Stationen ohne „Ansehen“, Schritt 1 von 5 · Sprache, Zurück zum Bildschirm davor', progress() === 'Schritt 1 von 5 · Sprache'
  && bar() === 'language* home data level done' && !q('[data-act="back"]').hidden && !q('[data-role="start-more"]'), `${progress()} · ${bar()}`);
t('… Ergänzen: Schritt 1 ohne Willkommen (das Haus ist eingerichtet)', step() === 'region' && !q('[data-role="setup-welcome"]'));
next(); await tick();
t('… Haushalt aus den Einstellungen vorgewählt', q('input[name="setup-home"]:checked')?.value === 'house');
next(); await tick();
t('… Rollen der Zähler aus der Sammelabfrage, nicht aus /api/summary', calls.some(c => c.path === '/api/meters-overview') && !calls.some(c => c.path === '/api/summary'));
t('… Heizung aus den eingeschalteten Arten vorgewählt (Gas)', q('input[name="setup-heating"]:checked')?.value === 'gas', q('input[name="setup-heating"]:checked')?.value);
q('input[name="setup-heating"][value="heat_pump"]').click(); await tick();
t('… Gas bleibt eingeschaltet, Ergänzen schaltet nichts ab (gesagt)', /Gas/.test(q('[data-role="setup-keep"]')?.textContent || '')
  && /schaltet nichts ab/.test(q('[data-role="setup-keep"]')?.textContent || ''), q('[data-role="setup-keep"]')?.textContent);
next(); await tick();
t('… keine Frage „Hast du schon Daten?“; laufender Weg wie gespeichert (Rechnungen)', step() === 'values' && q('input[name="setup-values"]:checked')?.value === 'docs',
  q('input[name="setup-values"]:checked')?.value);
next(); await tick();
t('… Stufe bleibt die eingestellte (Experte), der Vorschlag ist markiert', q('input[name="setup-level"]:checked')?.value === 'expert'
  && q('[data-role="level-suggested"]')?.closest('label')?.querySelector('input')?.value === 'advanced');
next(); await tick();
t('… Zusammenfassung: keine neuen Zähler, Gas bleibt', q('[data-role="setup-summary-meters"]')?.textContent === i18n.t('setup.summary.noMeters')
  && /Gas/.test(q('[data-role="setup-summary-keep"]')?.textContent || ''));
t('… vor dem Übernehmen die Folgen: Personen, Termine, Verbindungen bleiben (auch die Benachrichtigungen)',
  /Bleibt, wie es ist: 2 Personen, 1 Termin, Verbindungen: Home Assistant, Benachrichtigungen an Home Assistant/.test(q('[data-role="setup-consequences"]')?.textContent || ''),
  q('[data-role="setup-consequences"]')?.textContent);
t('… letzter Knopf „Übernehmen“, Hinweis auf Versionen wie eingestellt', nextText() === 'Übernehmen' && q('input[name="setup-update-check"]')?.checked === false);
calls.length = 0;
next(); await tick(150);
t('… Arten: Gas bleibt neben Strom', JSON.stringify(writes().find(c => c.path === '/api/household/setup')?.body?.utilities) === '["gas","strom"]'
  && JSON.stringify(writes().find(c => c.path === '/api/settings' && 'active_utilities' in (c.body || {}))?.body?.active_utilities) === '["gas","strom"]',
  JSON.stringify(writes().map(c => c.body)));
t('… Stufe unverändert gespeichert, laufend Rechnungen, einmalig nicht angefasst', writes().some(c => c.body?.ui_level === 'expert')
  && writes().find(c => c.path === '/api/settings' && 'setup_way' in (c.body || {}))?.body?.setup_way === 'docs'
  && !writes().some(c => 'setup_source' in (c.body || {})));
// v3.14.0 — „Heizwärme kommt aus“ nur beim Einrichten: Beim Ergänzen ist die Heizung aus den Arten vorbelegt (ein alter
// Gaszähler stünde vor der Wärmepumpe), ein Eintrag still daraus wäre eine Antwort, die niemand gegeben hat
t('… Ergänzen trägt keine Heizquelle ein (Haushalt → Gebäude bleibt, wie es ist)', !writes().some(c => 'waerme_energietraeger' in (c.body || {})),
  JSON.stringify(writes().map(c => c.body)));
// v3.14.0 — die Quelle der Heizwärme ist eine eigene Antwort (Unterfrage): Sie gilt auch beim Ergänzen
{
  const patchOf2 = () => writes().find(c => c.path === '/api/settings' && 'setup_pending' in (c.body || {}))?.body || {};
  const keepHouse = house;
  house = { empty: false, marker: null, utilities: { strom: { meters: 1, readings: 10, contracts: 1 }, waerme: { meters: 1, readings: 10, contracts: 0 } },
    meters: [{ utility: 'strom', role: 'household' }, { utility: 'waerme', role: 'consumption' }] };
  settings = withState('ready', { setup_pending: false, active_utilities: ['strom', 'waerme'], setup_persona: 'mieterin', wohnverhaeltnis: 'miete', ui_level: 'beginner' });
  await open();
  await click('[data-act="path-setup"]');
  next(); await tick(); next(); await tick();
  t('Ergänzen mit Heizwärme: Heizung vorgewählt, die Unterfrage mit „Weiß ich nicht“', q('input[name="setup-heating"]:checked')?.value === 'waerme'
    && q('input[name="setup-heat-source"]:checked')?.value === 'unknown', q('input[name="setup-heating"]:checked')?.value);
  pick('setup-heat-source', 'fernwaerme'); await tick();
  next(); await tick(); next(); await tick(); next(); await tick();
  calls.length = 0;
  next(); await tick(150);
  t('… mit „Fernwärme“ beantwortet: steht danach unter „Heizwärme kommt aus“', patchOf2().waerme_energietraeger === 'fernwaerme', JSON.stringify(patchOf2()));
  await closeAll();
  house = keepHouse;
}
// Beispielhaushalt markiert: Verlassen
house = { ...house, marker: { persona: 'mieterin', loaded_at: '2026-11-28T10:00:00+01:00', snapshot: 'pre-demo-x', snapshot_available: true } };
settings = withState('demo', { setup_pending: false, active_utilities: ['gas', 'strom'] });
await open();
t('Beispielhaushalt markiert: Titel mit dem Namen wie im Banner, Verlassen angeboten', q('.setup__question')?.textContent === 'Gerade siehst du den Beispielhaushalt „Zur Miete“'
  && paths() === 'path-setup,leave,reset' && /Mit dem Beispielhaushalt weiter/.test(q('[data-act="path-setup"]')?.textContent || ''), paths());
calls.length = 0;
await click('[data-act="leave"]');
t('Verlassen: Dialog unter Daten und Sicherung (?leave=1), nichts geschrieben', location.hash === '#/settings/data?leave=1' && writes().length === 0, location.hash);
peopleCount = 0; remindersCount = 0;
// Ergänzen als Einsteiger mit Home Assistant: der Hinweis, ab welcher Stufe die Seite Home Assistant zeigt
house = { empty: false, marker: null, utilities: { strom: { meters: 1, readings: 3 } }, meters: [{ utility: 'strom', role: 'household' }] };
settings = withState('setup', { setup_pending: false, active_utilities: ['strom'], ui_level: 'beginner' });
levels.applyLevel('beginner');
levels.applyTech(null);   // die Wahl „Technik an“ aus dem Ablauf oben gilt hier nicht
await open();
await click('[data-act="path-setup"]');
next(); await tick();
q('input[name="setup-home"][value="rent"]').click(); await tick(); next(); await tick();
q('input[name="setup-heating"][value="none"]').click(); await tick(); next(); await tick();
q('input[name="setup-values"][value="ha"]').click(); await tick();
// v3.15.0 (#104, L-A3 F9) — der Weg Home Assistant schaltet „Technik und Anbindungen zeigen“ ein, statt „Erfahren“
// vorzuschlagen; die Stufe bleibt, wie die Wohnform sie vorschlägt
t('Ergänzen als Einsteiger (Miete) mit Home Assistant: kein Hinweis, der Weg schaltet die Technik ein', !q('[data-role="setup-ha-level"]'));
next(); await tick();
t('… im Schritt „Stufe“ bleibt Einsteiger (kein Vorschlag „Erfahren“), der Schalter ist an', step() === 'level'
  && q('input[name="setup-level"]:checked')?.value === 'beginner' && q('#setup-tech')?.checked === true, step());
next(); await tick();
calls.length = 0;
next(); await tick(150);
{
  const w = writes();
  t('… der Schluss speichert „Technik an“ als eigene Wahl und die Stufe Einsteiger', w.some(c => c.body?.ui_tech === true)
    && w.some(c => c.body?.ui_level === 'beginner') && !w.some(c => c.body?.ui_level === 'advanced'), JSON.stringify(w.map(c => c.body)));
}
await closeAll();
// wer den Schalter im Schritt „Stufe“ ausschaltet, sieht beim Weg Home Assistant den Hinweis auf den Schalter
levels.applyLevel('beginner');
levels.applyTech(null);
await open();
await click('[data-act="path-setup"]');
next(); await tick();
q('input[name="setup-home"][value="rent"]').click(); await tick(); next(); await tick();
q('input[name="setup-heating"][value="none"]').click(); await tick(); next(); await tick();
q('input[name="setup-values"][value="ha"]').click(); await tick();
next(); await tick();
q('#setup-tech').click(); await tick();
q('[data-act="back"]').click(); await tick();
t('… Schalter ausgeschaltet, zurück bei „Daten“: der Hinweis nennt den Schalter (nicht eine Stufe)', step() === 'values' && !!q('[data-role="setup-ha-level"]')
  && /Technik und Anbindungen zeigen/.test(q('[data-role="setup-ha-level"]')?.textContent || '') && !/Erfahren/.test(q('[data-role="setup-ha-level"]')?.textContent || ''), step());
next(); await tick(); next(); await tick();
calls.length = 0;
next(); await tick(150);
t('… und der Schluss speichert „Technik aus“', writes().some(c => c.body?.ui_tech === false) && !writes().some(c => c.body?.ui_tech === true),
  JSON.stringify(writes().map(c => c.body)));
await closeAll();
levels.applyTech(null);
// v3.15.0 (#104) — Einsteiger mit eigener Wahl „Technik an“: die Seite steht schon im Menü, kein Hinweis
levels.applyTech(true);
await open();
await click('[data-act="path-setup"]');
next(); await tick();
q('input[name="setup-home"][value="rent"]').click(); await tick(); next(); await tick();
q('input[name="setup-heating"][value="none"]').click(); await tick(); next(); await tick();
q('input[name="setup-values"][value="ha"]').click(); await tick();
t('Ergänzen als Einsteiger mit Technik an: Home Assistant ohne Hinweis', !q('[data-role="setup-ha-level"]'));
await closeAll();
levels.applyTech(null);

// ── Start der App (Triage) ──────────────────────────────────────────────
console.log('Autostart');
{
  const count = async () => { await tick(80); const n = document.querySelectorAll('#modal-root .modal').length; await closeAll(); return n; };
  house = { empty: true, marker: null, utilities: {}, meters: [] };
  for (const [st, want] of [['new', 1], ['setup', 0], ['ready', 0], ['restored', 0], ['demo', 0]]) {
    settings = withState(st, { setup_pending: st === 'new' });
    state.invalidateSettings();
    await W.maybeStartSetup(null);
    t(`Zustand ${st}: ${want ? 'der Assistent von selbst' : 'kein Assistent von selbst'}`, await count() === want);
  }
  settings = withState('new', { setup_pending: true });
  levels.setSession({ mode: 'password', role: 'member', authenticated: true });
  state.invalidateSettings();
  await W.maybeStartSetup({ mode: 'password', role: 'member' });
  t('neues Haus, aber Mitglied: kein Assistent (ein Haus richtet der Verwalter ein)', await count() === 0);
  levels.setSession(null);
  // älterer Server ohne Zustand: wie bis O5 (setup_pending und leeres Haus)
  settings = { ...DEFAULTS, setup_pending: true };
  state.invalidateSettings();
  await W.maybeStartSetup(null);
  t('ohne household_state: setup_pending und leeres Haus wie bisher', await count() === 1);
  house = { empty: false, marker: null, utilities: { strom: { meters: 1 } }, meters: [] };
  state.invalidateSettings();
  await W.maybeStartSetup(null);
  t('ohne household_state: setup_pending, aber schon etwas angelegt: keiner', await count() === 0);
  house = { empty: true, marker: null, utilities: {}, meters: [] };
  settings = { ...DEFAULTS, setup_pending: false };
  state.invalidateSettings();
  await W.maybeStartSetup(null);
  t('… nach der Einrichtung: keiner', await count() === 0);

  // v3.14.0 — Dialog „Beispielhaushalt verlassen“: Der Satz unter der Wahl (demo-leave.js afterKey) sagt, was nach dem
  // Neuladen kommt; hier nebeneinander mit dem, was maybeStartSetup tut. „Jetzt mein Haus einrichten“ merkt RESUME_KEY,
  // „Beispielhaushalt verlassen“ nicht. Was der Satz verspricht (Assistent ja/nein je Knopf), steht in CLAIMS.
  const Leave = await import(`${JS}/components/demo-leave.js`);
  const ss = dom.window.sessionStorage;
  const hadSession = Object.getOwnPropertyDescriptor(global, 'sessionStorage');
  Object.defineProperty(global, 'sessionStorage', { value: ss, configurable: true, writable: true });
  const CLAIMS = { 'demoBanner.after.beforeNew': { mine: 1, leave: 1 }, 'demoBanner.after.beforeSetup': { mine: 1, leave: 0 },
    'demoBanner.after.beforeReady': { mine: 0, leave: 0 }, 'demoBanner.afterEmpty': { mine: 1, leave: 1 } };
  for (const [to, before] of [['before', 'new'], ['before', 'setup'], ['before', 'ready'], ['before', 'restored'], ['empty', 'ready'], ['empty', 'new']]) {
    const key = Leave.afterKey(to, { state: before });
    const after = to === 'empty' ? 'new' : before;   // „Leer anfangen“: neues Haus (setup_pending, keine Daten)
    const got = {};
    for (const btn of ['mine', 'leave']) {
      if (btn === 'mine') ss.setItem(Leave.RESUME_KEY, '1'); else ss.removeItem(Leave.RESUME_KEY);
      house = after === 'new' ? { empty: true, marker: null, utilities: {}, meters: [] } : { empty: false, marker: null, utilities: { strom: { meters: 1 } }, meters: [] };
      settings = withState(after, { setup_pending: after === 'new' });
      state.invalidateSettings();
      await W.maybeStartSetup(null);
      got[btn] = await count();
    }
    t(`Verlassen: der Satz sagt, was nach dem Neuladen kommt — ${to === 'empty' ? 'Leer anfangen' : 'Zum Stand davor'} (${before}): ${key}`,
      !!CLAIMS[key] && CLAIMS[key].mine === got.mine && CLAIMS[key].leave === got.leave, JSON.stringify({ key, got, claim: CLAIMS[key] }));
  }
  ss.removeItem(Leave.RESUME_KEY);
  if (hadSession) Object.defineProperty(global, 'sessionStorage', hadSession); else delete global.sessionStorage;
  house = { empty: true, marker: null, utilities: {}, meters: [] };
}

// ── Rolle Mitglied: nur „Meine Einstellungen“ ───────────────────────────
console.log('Mitglied: Meine Einstellungen');
const annaSession = { mode: 'password', role: 'member', user: { id: 'u1', name: 'Anna', prefs: {} } };
levels.setSession(annaSession);
house = { empty: false, marker: { persona: 'mieterin', loaded_at: '', snapshot: null, snapshot_available: false }, utilities: { strom: { meters: 1 } }, meters: [] };
settings = withState('setup', { setup_pending: false, active_utilities: ['strom'] });
await open({ session: annaSession });
t('Mitglied: Titel „Meine Einstellungen“, gleich die Sprache, kein Land, keine Wege der Verwalter', q('.modal__title')?.textContent === 'Meine Einstellungen'
  && step() === 'region' && !q('#setup-country') && !q('[data-role="start-more"]') && !q('[data-role="start-paths"]')
  && progress() === 'Schritt 1 von 2 · Sprache' && bar() === 'language* level', `${progress()} · ${bar()}`);
change(q('#setup-lang'), 'fr');
await tick(80);
next(); await tick();
t('Mitglied: danach nur die Stufe, letzter Knopf „Enregistrer“', step() === 'level' && nextText() === 'Enregistrer', nextText());
calls.length = 0;
next(); await tick(150);
t('Mitglied: nichts am Haushalt (kein POST /api/household/setup, keine Einstellungen der Installation)', !writes().some(c => /household\/setup|settings\/country/.test(c.path)
  || c.path === '/api/settings'), JSON.stringify(writes()));
t('Mitglied: Sprache und Stufe werden die eigenen', writes().some(c => c.path === '/api/session/me' && c.body?.language === 'fr')
  && writes().some(c => c.path === '/api/session/me' && 'ui_level' in (c.body || {})), JSON.stringify(writes()));
await i18n.initI18n('de');
await open({ session: annaSession, start: 'demo' });
t('Mitglied: auch „Beispielhaushalt ansehen“ (Übersicht, Hilfe) öffnet nur „Meine Einstellungen“', step() === 'region' && !q('input[name="setup-household"]')
  && q('.modal__title')?.textContent === 'Meine Einstellungen', step());
await closeAll();
house = { empty: true, marker: null, utilities: {}, meters: [] };
levels.setSession(null);
await i18n.initI18n('en');
settings = withState('setup', { language: 'en', country: 'AT', setup_pending: false, active_utilities: ['strom'] });

// ── Erneut öffnen: aktuelle Werte ───────────────────────────────────────
console.log('Erneut aus den Einstellungen');
house = { empty: false, marker: null, utilities: { strom: { meters: 1 } }, meters: [] };
await open();
await click('[data-act="path-setup"]');
t('Schritt 1 zeigt die aktuellen Werte (en, Österreich)', q('#setup-lang')?.value === 'en' && q('#setup-country')?.value === 'AT'
  && /Current settings for Austria/.test(q('.setup-profile__title')?.textContent || ''));
q('.modal__close').click();
await tick(60);
t('× schließt ohne Änderung', i18n.getLocale() === 'en' && !document.querySelector('#modal-root .modal'));

// Gerät mit eigener Sprache: zieht beim Wechsel mit
i18n.setDeviceLanguage('en');
await open();
await click('[data-act="path-setup"]');
change(q('#setup-lang'), 'fr');
await tick(80);
next(); await tick();
q('input[name="setup-home"][value="flat"]').click(); await tick(); next(); await tick();
q('input[name="setup-heating"][value="none"]').click(); await tick(); next(); await tick(); next(); await tick(); next(); await tick();
next(); await tick(150);
t('eigene Sprache des Geräts zieht mit', localStorage.getItem('et-language') === 'fr' && i18n.getLocale() === 'fr');
i18n.setDeviceLanguage(null);
await i18n.initI18n('de');
house = { empty: true, marker: null, utilities: {}, meters: [] };

// ── Einstellungen: derselbe Weg (POST /api/settings/country) ───────────
console.log('Einstellungen → Allgemein → Land');
settings = { ...DEFAULTS, setup_pending: false };
const settingsView = await import(`${JS}/views/settings.js`);
const view = document.getElementById('view');
const pickCountry = async (code, act) => {
  calls.length = 0;
  await settingsView.render(view, ['region'], {});
  await tick(60);
  const sel = view.querySelector('#country-select');
  if (!sel) return null;
  change(sel, code);
  await tick(60);
  modal()?.querySelector(`[data-act="${act}"]`)?.click();
  await tick(120);
  return writes().filter(c => c.path === '/api/settings/country').map(c => c.body);
};
const all = await pickCountry('AT', 'all');
t('„Alle übernehmen“ → POST /api/settings/country mit Profil', JSON.stringify(all) === '[{"country":"AT","profile":true}]', JSON.stringify(all));
settings = { ...DEFAULTS, setup_pending: false };
const only = await pickCountry('GB', 'country');
t('„Nur Land ändern“ → ohne Profil', JSON.stringify(only) === '[{"country":"GB","profile":false}]', JSON.stringify(only));
t('kein PATCH mit Profilwerten mehr', !writes().some(c => c.path === '/api/settings' && ('country' in (c.body || {}) || 'timezone' in (c.body || {}))));
await i18n.initI18n('de');

// ── v3.14.0 (O7) — Karte gleich Code, Pfadleiste, ⓘ, Grafik an jedem Knopf ──────────────────────────
console.log('Karte gleich Code (lib/onboarding-map.js)');
{
  const R = await import(`${JS}/router.js`);
  const { ICONS } = await import(`${JS}/lib/icons.js`);
  const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];
  const catOf = Object.fromEntries(LANGS.map(l => [l, JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', `${l}.json`), 'utf8'))]));
  const val = (o, k) => k.split('.').reduce((x, p) => x?.[p], o);

  // Aufbau: jeder Ausgang hat ein Ziel, keine Station und kein Unterprozess ohne Eingang
  const resolves = (to) => !!to && (
    (typeof to.route === 'string' && R.routeExists(R.parseHash(to.route).path))
    || (!!to.station && !!M.stationById(to.station)) || (!!to.step && !!M.STEPS[to.step])
    || (!!to.sub && M.SUBPROCESSES.some(p => p.id === to.sub)));
  const exits = [...M.BRANCHES.map(b => [`Abzweig ${b.id}`, b.to]), ...M.SUBPROCESSES.flatMap(p => p.exits.map(x => [`${p.id}/${x.id}`, x.to]))];
  t('Karte: jeder Ausgang hat ein Ziel (Route des Routers, Station, Schritt oder Unterprozess)', exits.length > 20 && exits.every(([, to]) => resolves(to)),
    exits.filter(([, to]) => !resolves(to)).map(([n]) => n).join(', '));
  t('Karte: Stationen 1–6 und alle acht Unterprozesse (O8: U-R Rollen)', M.STATIONS.map(s => `${s.n}${s.id}`).join() === '1language,2home,3look,4data,5level,6done'
    && M.SUBPROCESSES.map(p => p.id).join() === 'U-D,U-A,U-L,U-N,U-M,U-X,U-V,U-R');
  const entered = (id) => Object.values(M.MODES).some(m => m.steps.some(st => M.STEPS[st]?.station === id));
  t('Karte: keine Station ohne Eingang (jede steht in einem Modus)', M.STATIONS.every(s => entered(s.id)), M.STATIONS.filter(s => !entered(s.id)).map(s => s.id).join());
  t('Karte: jeder Unterprozess hat einen Eingang, und der löst auf', M.SUBPROCESSES.every(p => p.from.length > 0 && p.from.every(resolves)),
    M.SUBPROCESSES.filter(p => !p.from.length || !p.from.every(resolves)).map(p => p.id).join());
  const forward = (steps) => steps.map(st => M.stationById(M.STEPS[st]?.station)?.n ?? 99).every((n, i, a) => n < 99 && (i === 0 || n >= a[i - 1]));
  t('Karte: jeder Schritt gehört zu einer Station, und jeder Modus geht nur vorwärts (auch die Abzweige)',
    [...Object.values(M.MODES).map(m => m.steps), ...M.BRANCHES.filter(b => b.steps).map(b => b.steps)].every(forward));
  t('Karte: jeder Abzweig beginnt an einem Schritt des neuen Hauses, mit eigenen Schritten bis dorthin wie der Modus',
    M.BRANCHES.every(b => M.MODES.setup.steps.includes(b.from) && (!b.steps || (b.steps.includes(b.from)
      && b.steps.slice(0, b.steps.indexOf(b.from) + 1).join() === M.MODES.setup.steps.slice(0, M.MODES.setup.steps.indexOf(b.from) + 1).join()))));
  const keys = [...M.STATIONS.flatMap(s => [s.titleKey, s.labelKey]), ...Object.values(M.MODES).flatMap(m => Object.values(m.names || {}).flatMap(n => [n.titleKey, n.labelKey])),
    ...M.BRANCHES.map(b => b.labelKey), ...M.SUBPROCESSES.flatMap(p => [p.titleKey, ...p.exits.map(x => x.labelKey)])];
  const missKey = keys.flatMap(k => LANGS.filter(l => typeof val(catOf[l], k) !== 'string').map(l => `${l}:${k}`));
  t('Karte: alle Namen in allen sieben Sprachen', keys.length > 40 && missKey.length === 0, missKey.slice(0, 6).join(', '));
  // v3.15.0 — Namen einzelner Schritte (`setup.step.*`): „Weiter: …“ nennt in einer Station den nächsten Schritt
  // (nextNameKey setzt den Schlüssel zusammen, das sieht keine Literalprüfung), dazu feste Leser im Code. Genau diese
  // Schlüssel stehen im Katalog, in allen sieben Sprachen; bis v3.15 standen dort sechs, die nichts las.
  const seqs = [...Object.entries(M.MODES).map(([mode, m]) => [mode, m.steps]), ...M.BRANCHES.filter(b => b.steps).map(b => ['setup', b.steps])];
  const stepKey = /^setup\.step\.[a-z]+$/;
  const fromNext = seqs.flatMap(([mode, steps]) => steps.slice(0, -1).map((_, i) => W.nextNameKey(mode, steps, i))).filter(k => stepKey.test(k));
  const jsDir = resolve(ROOT, 'public/js');
  const literal = readdirSync(jsDir, { recursive: true }).filter(f => String(f).endsWith('.js'))
    .flatMap(f => [...readFileSync(resolve(jsDir, String(f)), 'utf8').matchAll(/['"`](setup\.step\.[a-z]+)['"`]/g)].map(m => m[1]));
  const usedSteps = [...new Set([...fromNext, ...literal])].sort();
  const inCatalog = LANGS.map(l => [l, Object.keys(catOf[l].setup?.step || {}).map(k => `setup.step.${k}`).sort()]);
  t(`Karte: Schrittnamen im Katalog genau die gelesenen (${usedSteps.map(k => k.slice(11)).join(', ')}), sieben Sprachen`,
    fromNext.length > 0 && usedSteps.includes('setup.step.values') && inCatalog.every(([, ks]) => ks.join() === usedSteps.join())
      && usedSteps.every(k => LANGS.every(l => typeof val(catOf[l], k) === 'string')),
    inCatalog.filter(([, ks]) => ks.join() !== usedSteps.join()).map(([l, ks]) => `${l}: ${ks.join(' ')}`).join(' | '));
  const longShort = M.STATIONS.flatMap(s => LANGS.map(l => [l, val(catOf[l], s.labelKey)])).concat(LANGS.map(l => [l, val(catOf[l], M.MODES.demo.names.look.labelKey)]))
    .filter(([, v]) => !v || v.length > 10);
  t('Karte: Kurznamen höchstens zehn Zeichen (sieben Sprachen; ganz sichtbar prüft tests/onboarding-path-layout.test.mjs)', longShort.length === 0, JSON.stringify(longShort));
  t('Karte: jede Grafik der Knöpfe und Punkte gibt es in lib/icons.js', [...Object.values(M.ACTION_ICONS), ...Object.values(M.LIST_ICONS)].every(g => !!ICONS[g]),
    [...Object.values(M.ACTION_ICONS), ...Object.values(M.LIST_ICONS)].filter(g => !ICONS[g]).join());
  t('Karte: reine Daten (keine Importe)', !/^\s*import\s/m.test(readFileSync(resolve(ROOT, 'public/js/lib/onboarding-map.js'), 'utf8')));
  t('Karte: der Assistent hat keine zweite Liste (Stationen, Schritte, Ziele aus der Karte)', W.STATIONS.join() === M.STATIONS.map(s => s.id).join()
    && W.SETUP_STEPS.join() === M.MODES.setup.steps.join() && JSON.stringify(W.VALUE_WAYS) === JSON.stringify(M.routesOf('values'))
    && !/\['region', 'home', 'utilities'/.test(readFileSync(resolve(ROOT, 'public/js/components/setup-wizard.js'), 'utf8')));

  location.hash = '#/settings'; await tick(60);
  // neues Haus, ganzer Weg
  settings = withState('new');
  house = { empty: true, marker: null, utilities: {}, meters: [] };
  await open({ firstRun: true });
  const answersSetup = { look: 'setup', source: 'none' };
  check('neues Haus', 'setup', answersSetup, await walk(async (st) => {
    if (st === 'home') pick('setup-home', 'house');
    if (st === 'utilities') pick('setup-heating', 'gas');
    if (st === 'look') pick('setup-look', 'setup');
    if (st === 'source') pick('setup-source', 'none');
  }));
  t('… letzter Knopf „Einrichten“ mit Haken, Fuß mit Kreuz, Pause und Pfeil', nextText() === 'Einrichten' && !!q('[data-act="next"] use[href="#i-haken"]')
    && !!q('[data-act="skip"] use[href="#i-kreuz"]') && !!q('[data-act="later"] use[href="#i-pause"]') && !!q('[data-act="back"] use[href="#i-links"]'));
  await closeAll();
  // erst ansehen
  await open({ firstRun: true });
  check('erst ansehen', 'setup', { look: 'see' }, await walk(async (st) => {
    if (st === 'home') pick('setup-home', 'rent');
    if (st === 'utilities') pick('setup-heating', 'none');
    if (st === 'look') pick('setup-look', 'see');
  }));
  await closeAll();
  // Sicherung dieser App
  await open({ firstRun: true });
  check('Sicherung dieser App', 'setup', { look: 'setup', source: 'backup' }, await walk(async (st) => {
    if (st === 'home') pick('setup-home', 'flat');
    if (st === 'utilities') pick('setup-heating', 'fernwaerme');
    if (st === 'look') pick('setup-look', 'setup');
    if (st === 'source') pick('setup-source', 'backup');
  }));
  await closeAll();
  // Ergänzen im eingerichteten Haus
  settings = withState('setup', { active_utilities: ['strom', 'wasser'] });
  house = { empty: false, marker: null, utilities: { strom: { meters: 1, readings: 2 } }, meters: [{ utility: 'strom', id: 's1' }] };
  await open({});
  await click('[data-act="path-setup"]');
  check('Ergänzen', 'extend', {}, await walk(async (st) => {
    if (st === 'home') pick('setup-home', 'flat');
    if (st === 'utilities') pick('setup-heating', 'none');
  }));
  await closeAll();
  // Mitglied
  levels.setSession({ mode: 'password', role: 'member', authenticated: true });
  await open({});
  check('Mitglied', 'member', {}, await walk(async () => {}));
  await closeAll();
  levels.setSession(null);
  // Beispielhaushalt direkt (Übersicht, Hilfe)
  settings = withState('new');
  house = { empty: true, marker: null, utilities: {}, meters: [] };
  await open({ start: 'demo' });
  check('Beispielhaushalt wählen', 'demo', {}, await walk(async (st) => { if (st === 'household') pick('setup-household', 'mieterin'); }));
  t('… Station 3 heißt dort „Beispielhaushalt“ (kurz „Beispiel“)', q('[data-station="look"] .setup-path__name')?.textContent === 'Beispiel'
    && q('[data-station="look"] [title]')?.getAttribute('title') === 'Beispielhaushalt');
  await closeAll();

  // Pfadleiste: eine erledigte Station antippen
  console.log('Pfadleiste (D8)');
  settings = withState('new');
  await open({ firstRun: true });
  next(); await tick(); pick('setup-home', 'house'); await tick(); next(); await tick();
  pick('setup-heating', 'gas'); await tick(); next(); await tick();
  t('Pfadleiste: bei „Ansehen“ Sprache und Zuhause erledigt (Knöpfe), Ansehen jetzt', step() === 'look' && qa('[data-role="step-bar"] button[data-act="station"]').map(b => b.dataset.goto).join() === 'language,home'
    && !q('[data-station="look"] button') && q('[data-role="step-bar"]')?.getAttribute('aria-label') === i18n.t('setup.path.label'));
  t('… Knopf zurück sagt, wohin (Langname, erledigt)', q('[data-goto="home"]')?.getAttribute('aria-label') === 'Zurück zu Mein Zuhause (erledigt)', q('[data-goto="home"]')?.getAttribute('aria-label'));
  q('[data-goto="home"]').click(); await tick();
  t('… „Mein Zuhause“ antippen: zum ersten Schritt der Station, Antworten bleiben', step() === 'home' && q('input[name="setup-home"]:checked')?.value === 'house'
    && progress() === 'Schritt 2 von 6 · Mein Zuhause' && q('[data-station="look"]')?.dataset.state === 'next' && q('[data-station="home"]')?.getAttribute('aria-current') === 'step', `${step()} · ${progress()}`);
  next(); await tick();
  t('… weiter geht es mit den Antworten von vorher', step() === 'utilities' && q('input[name="setup-heating"]:checked')?.value === 'gas');

  // ⓘ am Ort (D6): Frage sichtbar, Erklärung zu, im Dokument, mit Tastatur zu schließen
  console.log('Erklärungen hinter ⓘ (D6)');
  q('[data-act="back"]').click(); await tick();
  const tg = () => q('.setup__question [data-info-toggle]');
  const body = () => document.getElementById(tg()?.getAttribute('aria-controls') || '');
  t('ⓘ an der Frage: Knopf mit Namen und aria-expanded, Erklärung zu (hidden), Frage ohne Zusatztext', tg()?.getAttribute('aria-expanded') === 'false'
    && tg()?.getAttribute('aria-label') === 'Erklärung: Wie wohnst du?' && body()?.hidden === true && body()?.textContent.includes(i18n.t('setup.home.hint'))
    && q('.setup__question')?.textContent === 'Wie wohnst du?' && !!tg()?.querySelector('use[href="#i-info"]'));
  tg().click(); await tick();
  t('… Klick klappt auf (aria-expanded, sichtbar)', tg()?.getAttribute('aria-expanded') === 'true' && body()?.hidden === false);
  pick('setup-home', 'rent'); await tick();
  t('… bleibt offen, wenn die Antwort den Schritt neu zeichnet', tg()?.getAttribute('aria-expanded') === 'true' && body()?.hidden === false);
  let modalEsc = 0;
  const countEsc = (e) => { if (e.key === 'Escape') modalEsc++; };
  document.addEventListener('keydown', countEsc);
  body().dispatchEvent(new dom.window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  await tick();
  document.removeEventListener('keydown', countEsc);
  t('… Escape im Bereich klappt zu, Fokus am Knopf, der Dialog bleibt offen', tg()?.getAttribute('aria-expanded') === 'false' && body()?.hidden === true
    && document.activeElement === tg() && !!modal() && modalEsc === 0);
  next(); await tick();
  t('… erstes Feld bekommt den Fokus, nicht ⓘ', document.activeElement?.name === 'setup-heating' || document.activeElement?.name === 'setup-power', document.activeElement?.outerHTML?.slice(0, 80));
  pick('setup-heating', 'pellets'); await tick();
  t('… am Tank: „freiwillig“ sichtbar, „Weißt du es gerade nicht?“ hinter ⓘ', /freiwillig/.test(q('[data-tank="pellets"] legend')?.textContent || '')
    && !!q('[data-tank="pellets"] legend [data-info-toggle]') && q('[data-role="tank-later"]')?.closest('.info-toggle__body')?.hidden === true);

  // Sichtbar je Schritt nur Frage, Antworten mit je einem Satz, Auswirkung und Handlungen (Leitregel 1, D6)
  const VISIBLE_OK = ['setup-effect', 'start-more', 'setup-ai-hint', 'setup-way', 'setup-keep', 'setup-ha-level', 'demo-install', 'household-safe', 'existing-counts',
    'setup-consequences', 'region-admin-only',
    'tank-earlier-effect'];   // v3.14.0 (Tor) — Auswirkung des früheren Bestands am Tank („Dann …“); was gilt, steht hinter ⓘ
  // v3.14.0 — einzige Ausnahme außerhalb der Liste: das Willkommen über der Frage in Schritt 1 des neuen Hauses (gewollt
  // sichtbar); an jedem anderen Schritt zählte es als lose Prosa
  // v3.15.0 (Feinschliff fs3, fs-F7) — was im Aufklapper der App steht (.fold__body), zählt wie der Inhalt eines <details>
  const prose = () => qa('[data-role="setup-body"] p').filter(p => !p.closest('.info-toggle__body, label, .setup-summary, details, .fold__body, [data-role="setup-draft"], [data-role="setup-reader"]')
    && !VISIBLE_OK.includes(p.dataset.role) && !(p.dataset.role === 'setup-welcome' && step() === 'region')
    && p.id !== 'setup-power-forced' && !p.classList.contains('setup-docs__more'))
    .map(p => `${step()}:${p.dataset.role || p.className || p.textContent.slice(0, 40)}`);
  await closeAll();
  settings = withState('new');
  await open({ firstRun: true });
  const loose = [];
  const answersAll = { home: ['setup-home', 'house'], utilities: ['setup-heating', 'pellets'], look: ['setup-look', 'setup'], source: ['setup-source', 'docs'], values: ['setup-values', 'docs'] };
  for (let i = 0; i < 8 && modal(); i++) {
    loose.push(...prose());
    const a = answersAll[step()];
    if (a) { pick(...a); await tick(); loose.push(...prose()); }
    if (!nextText().startsWith(nextWord())) break;
    next(); await tick();
  }
  t('Sichtbar nur Frage, Antworten, Auswirkung und Handlungen; jede Erklärung hinter ⓘ (alle Schritte des neuen Hauses)', loose.length === 0, [...new Set(loose)].join(' | '));
  await closeAll();
  await open({ firstRun: true });
  for (const st of ['region', 'home', 'utilities', 'look', 'source']) {
    if (answersAll[st]) { pick(...answersAll[st]); await tick(); }
    next(); await tick();
  }
  const ai = q('[data-role="setup-ai-hint"] [data-info-toggle]');
  t('KI (D17): bei „Wie kommen neue Werte dazu?“ als ⓘ „Später: KI fragen (experimentell)“, Erklärung zu', step() === 'values'
    && ai?.textContent === 'Später: KI fragen (experimentell)' && document.getElementById(ai.getAttribute('aria-controls'))?.hidden === true
    && /KI \(experimentell\)/.test(q('[data-role="setup-ai"]')?.textContent || ''), ai?.textContent);
  await closeAll();
}

// ── Doku: was sie über die Stationen sagt, muss stimmen ────────────────
console.log('Doku');
const cat = (l) => JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', `${l}.json`), 'utf8'));
const NUM = { de: ['', '', 'zwei', 'drei', 'vier', 'fünf', 'sechs'], en: ['', '', 'two', 'three', 'four', 'five', 'six'] };
const nStations = W.stationsOf(W.setupSteps('setup')).length;
for (const [lang, file, stepWord, demo] of [['de', 'docs/einstieg/einrichtung.md', 'Schritt 1 von', 'mit {n} Schritten'],
  ['en', 'docs/en/einstieg/einrichtung.md', 'Step 1 of', 'with {n} steps']]) {
  const d = readFileSync(resolve(ROOT, file), 'utf8').replace(/\s+/g, ' ');
  const c = cat(lang);
  const nDemo = W.setupSteps('demo').length;
  t(`${lang}: Zahl der Stationen (${nStations}) und der Schritte des Beispielhaushalts (${nDemo}) wie im Code`,
    d.includes(`${stepWord} ${nStations}`) && d.includes(demo.replace('{n}', NUM[lang][nDemo])));
  const names = [c.start.title, c.start.setup.title, c.start.empty.title, c.start.demo.title, c.setup.language.title, ...W.STATIONS.map(s => c.setup.station[s])];
  t(`${lang}: Stationen und Wege heißen wie im Katalog`, names.every(s => d.includes(s)), names.filter(s => !d.includes(s)).join(' | '));
  // v3.14.0 — der Knopf, wie die Doku ihn zitiert: die nächste Station, in einer Station der nächste Schritt (Katalog)
  // v3.15.0 — der Text aus nextNameKey wie im Assistenten. Der Schrittname „Haushalt“ stand bis v3.15 im Katalog
  // (`setup.step.home`, nie auf dem Knopf) und bleibt als falsches Zitat geprüft.
  const sSteps = W.setupSteps('setup');
  const btn = (i) => c.setup.nextTo.replace('{step}', W.nextNameKey('setup', sSteps, i).split('.').reduce((x, p) => x?.[p], c));
  const knopf = [btn(sSteps.indexOf('region')), btn(sSteps.indexOf('home'))];
  const wrongQuote = c.setup.nextTo.replace('{step}', { de: 'Haushalt', en: 'Household' }[lang]);
  t(`${lang}: der Knopf „Weiter“ wie im Assistenten (${knopf.join(', ')})`, knopf.every(s => d.includes(s)) && !d.includes(wrongQuote)
    && knopf.join() === [c.setup.nextTo.replace('{step}', c.setup.station.home), c.setup.nextTo.replace('{step}', c.setup.step.utilities)].join(),
    knopf.filter(s => !d.includes(s)).join(' | '));
}
for (const [lang, file, head, stepWord, demoWord, extendWord, pubHead] of [['de', 'docs/referenz/ansichten.md', '## 16. Einrichtungsassistent', 'Schritt 1 von', 'Schritte:', 'Stationen ohne', '**Öffentliche Demo**'],
  ['en', 'docs/en/referenz/ansichten.md', '## 16. Setup assistant', 'Step 1 of', 'steps:', 'stations without', '**Public demo**']]) {
  const d = readFileSync(resolve(ROOT, file), 'utf8').replace(/\s+/g, ' ');
  const sec = d.slice(Math.max(0, d.indexOf(head)), d.indexOf('## 17.', d.indexOf(head)) > 0 ? d.indexOf('## 17.', d.indexOf(head)) : undefined);
  const c = cat(lang);
  t(`${lang}: UI-Referenz §16 mit der Zahl der Stationen aus dem Code und ihren Namen`, d.includes(head) && sec.includes(`${stepWord} ${nStations}`)
    && W.STATIONS.every(s => sec.includes(c.setup.station[s])), W.STATIONS.filter(s => !sec.includes(c.setup.station[s])).join());
  t(`${lang}: UI-Referenz §16 nennt die Wege, „Neu einrichten“ und „Später weitermachen“`, [c.start.setup.title, c.start.empty.title, c.start.demo.title,
    c.setup.restart, c.setup.laterKeep].every(s => sec.includes(s)), [c.start.setup.title, c.start.empty.title, c.start.demo.title, c.setup.restart, c.setup.laterKeep].filter(s => !sec.includes(s)).join(' | '));
  // v3.9.0 (doku) — die UI-Referenz nannte für die Demo und mit Strom und PV andere Zahlen als der Code; seit v3.14.0 heißen
  // die Wege mit eigener Zahl „Beispielhaushalt ansehen“ (MODES.demo) und „Ergänzen“ (MODES.extend)
  const nDemoSteps = W.setupSteps('demo').length, nExtend = W.stationsOf(W.setupSteps('extend')).length;
  t(`${lang}: UI-Referenz §16 mit den Schritten des Beispielhaushalts (${nDemoSteps}) und den Stationen beim Ergänzen (${nExtend}) aus dem Code`,
    sec.includes(`${c.start.demo.title}** — ${NUM[lang][nDemoSteps]} ${demoWord}`) && sec.includes(`${NUM[lang][nExtend]} ${extendWord}`));
  // v3.14.0 — öffentliche Demo: Der Startbildschirm hat beide Wege (Stufe 1 und 2), nicht nur „Beispielhaushalt wählen“;
  // die Zahl der Schritte je Weg aus MODES (demo, demo-home), „Passend zu meinem Zuhause“ beginnt mit „Mein Zuhause“
  const pub = sec.includes(pubHead) ? sec.slice(sec.indexOf(pubHead)) : '';
  const nHome = W.setupSteps('demo-home').length, steps = demoWord.replace(':', '');
  const wantPub = [c.start.demoPick.title, `${NUM[lang][nDemoSteps]} ${steps}`, c.start.demoHome.title, `${NUM[lang][nHome]} ${steps}`,
    c.setup.station[W.STEP_STATION[W.setupSteps('demo-home')[0]]]];
  t(`${lang}: UI-Referenz §16, öffentliche Demo: beide Wege des Startbildschirms, Schritte aus dem Code (${nDemoSteps} und ${nHome})`,
    pub !== '' && wantPub.every(s => pub.includes(s)) && !/hat nur|has only/.test(pub), wantPub.filter(s => !pub.includes(s)).join(' | ') || pub.slice(0, 120));
}

// ── Demo (eigener Prozess: DEMO wird beim Laden des Moduls bestimmt) ────
for (const [title, flag] of [['Demo', '--demo'], ['Start der App', '--boot']]) {
  console.log(title);
  const child = spawnSync(process.execPath, [__file, flag], { encoding: 'utf8', env: process.env });
  const out = child.stdout || '';
  process.stdout.write(out.split('\n').filter(l => !l.startsWith('DEMO ')).join('\n'));
  const m = out.match(/DEMO (\d+) (\d+)/);
  if (m) { pass += Number(m[1]); fail += Number(m[2]); } else { t(`${title}: Lauf`, false, (child.stderr || '').slice(0, 400)); }
}

console.log(`\nsetup-wizard: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);

