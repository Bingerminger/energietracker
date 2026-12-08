// =====================================================================
// v3.14.0 (Paket B3, E7 bis E10) — Umzug aus einer anderen App in der Oberfläche ohne Server:
// der Dialog (Datei, Herkunft, „Datei prüfen“, Ziel je Zähler, Vorschau mit Rückfragen,
// Übernehmen), die Karte unter „Daten und Sicherung“ nur für Verwalter und nicht in der
// Demo, der Eintrag im Einrichtungsassistenten, der Bereich im Verlauf. Die Antworten des
// Servers sind erfunden (Form wie POST /api/household/import-csv).
//
// Aufruf: node tests/umzug.test.mjs
// =====================================================================
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';
import { readFileSync } from 'node:fs';

const __dir = dirname(fileURLToPath(import.meta.url));
const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(__dir, '..');
const JS = resolve(ROOT, 'public', 'js');

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
};

const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><main id="view"></main><div id="modal-root"></div><div id="toast-root"></div></body></html>', { url: 'http://127.0.0.1/' });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'getComputedStyle', 'sessionStorage', 'localStorage']) {
  try { global[k] = dom.window[k]; }
  catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}

const EVIL = 'sensor.<img src=x onerror=alert(1)>';
const UTILITIES = [
  { key: 'strom', label: 'Strom', unit: 'kWh', consumption_unit: 'kWh', reading_kind: 'cumulative' },
  { key: 'gas', label: 'Gas', unit: 'm³', consumption_unit: 'kWh', reading_kind: 'cumulative' },
  { key: 'heizoel', label: 'Heizöl', unit: 'L', consumption_unit: 'kWh', reading_kind: 'delivery' },
  { key: 'fernwaerme', label: 'Fernwärme', unit: 'kWh', consumption_unit: 'kWh', reading_kind: 'cumulative' },   // abgeschaltet
];
const SETTINGS = { active_utilities: ['strom', 'gas', 'heizoel'] };
const METERS = { strom: [{ id: 'm_strom_1', name: 'Hauptzähler' }, { id: 'm_strom_p', name: 'Zeitraum', capture: 'period' }], gas: [{ id: 'm_gas_1', name: 'Gasuhr' }] };
const found = {
  dry_run: true, preset: 'home_assistant', form: 'long', rows_read: 3159, skipped: 0, errors: [],
  not_countable: { total: 5, states: { unavailable: 3, unknown: 2 } },
  series: [
    { key: 'sensor.test_stromzaehler', status: 'unassigned', rows_read: 1647, days: 41, from: '2026-10-14', to: '2026-11-23',
      not_countable: { total: 1, states: { unavailable: 1 } }, suggestion: { utility: 'strom', meter_id: 'm_strom_1' } },
    { key: EVIL, status: 'unassigned', rows_read: 10, days: 3, from: '2026-11-20', to: '2026-11-22', not_countable: { total: 0, states: {} }, suggestion: null },
  ],
  totals: { readings: 0, new: 0, overwrite: 0, same: 0, flagged: 0, invalid: 0, meters_new: 0 },
};
const preview = {
  ...found,
  series: [
    { ...found.series[0], status: 'ok', target: { utility: 'strom', meter_id: 'm_strom_1', name: 'Hauptzähler', new: false },
      readings: 41, new: 40, overwrite: 1, same: 0, flagged: 1, invalid: 0, more_rows: 0,
      rows: [{ date: '2026-11-02', counter: 7100.5, effect: 'overwrite', old_counter: 7000, issues: [] },
             { date: '2026-11-05', counter: 7000.25, effect: 'new', issues: [{ type: 'lower', last: 7110.75 }] }] },
    { ...found.series[1], status: 'skip', target: null, readings: 0, rows: [] },
  ],
  totals: { readings: 41, new: 40, overwrite: 1, same: 0, flagged: 1, invalid: 0, meters_new: 0 },
};
const calls = [];
const replies = {};   // v3.14.0 — andere Antworten für einen späteren Lauf des Dialogs
global.fetch = async (url, opts = {}) => {
  const u = String(url);
  const m = u.match(/public\/locales\/([a-z]+)\.json$/);
  if (m) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
  const ok = (data) => new Response(JSON.stringify({ success: true, data }), { status: 200, headers: { 'Content-Type': 'application/json' } });
  if (u.includes('/api/utilities')) return ok(UTILITIES);
  if (/\/api\/settings$/.test(u)) return ok(SETTINGS);
  const mm = u.match(/\/api\/utility\/([a-z_]+)\/meters$/);
  if (mm) return ok(METERS[mm[1]] || []);
  if (u.includes('/api/household/import-csv')) {
    const body = JSON.parse(opts.body || '{}');
    calls.push({ url: u, body });
    if (!u.includes('dry_run')) return ok({ dry_run: false, snapshot: 'pre-import-2026-11-23_200000.json', activity_id: 'act_000000000001', series: [], totals: { readings: 41 } });
    return ok(body.series ? (replies.preview || preview) : (replies.found || found));
  }
  return ok([]);
};

const tick = async (n = 20) => { for (let i = 0; i < n; i++) await new Promise(r => setTimeout(r, 0)); };
const { initI18n } = await import(`${JS}/lib/i18n.js`);
await initI18n('de');
const H = await import(`${JS}/components/household-import.js`);

console.log('Bausteine');
t('angeboten nur Verwaltern', H.householdImportOffered(false, 'admin') && !H.householdImportOffered(false, 'member'));
t('nicht in der Demo', !H.householdImportOffered(true, 'admin'));
t('Einheiten: kWh, Wh, MWh', JSON.stringify(H.unitChoices('kWh')) === JSON.stringify([['1', 'kWh'], ['0.001', 'Wh'], ['1000', 'MWh']]));
t('Einheiten: m³ und l', JSON.stringify(H.unitChoices('m³')) === JSON.stringify([['1', 'm³'], ['0.001', 'l']]));
t('Ziel aus der Zuordnung', H.targetValue({ utility: 'gas', meter_id: 'm1' }) === 'm|gas|m1' && H.targetValue({ utility: 'gas' }) === 'n|gas' && H.targetValue(null) === 'skip');
t('Zuordnung: vorhandener Zähler', JSON.stringify(H.assignment('k', 'm|gas|m1', { unitFactor: 0.001 })) === JSON.stringify({ key: 'k', utility: 'gas', unit_factor: 0.001, meter_id: 'm1' }));
t('Zuordnung: neuer Zähler mit Name und Startwert', JSON.stringify(H.assignment('k', 'n|strom', { name: 'Wallbox', startCounter: 12 }))
  === JSON.stringify({ key: 'k', utility: 'strom', unit_factor: 1, name: 'Wallbox', start_counter: 12 }));
t('Zuordnung: nicht übernehmen', JSON.stringify(H.assignment('k', 'skip')) === JSON.stringify({ key: 'k', skip: true }));
t('Rückfrage des Servers in der Form der Erfassung', H.clientIssue({ type: 'jump', per_day: 4, typical: 1 }).perDay === 4);

console.log('Dialog');
let doneCalled = false;
const opened = H.openHouseholdImport({ onDone: () => { doneCalled = true; } });
await tick();
const modal = document.querySelector('.modal, [role="dialog"]');
t('der Dialog öffnet mit dem Titel', !!modal && document.body.textContent.includes('Umzug aus einer anderen App'));
const intro = document.querySelector('.modal__body p');
t('„zusätzlich“ hervorgehoben, keine Marke als Text', intro?.querySelector('strong')?.textContent === 'zusätzlich' && !intro.textContent.includes('*') && !intro.innerHTML.includes('&lt;'));
t('Voreinstellung „Verlauf aus Home Assistant“ gewählt', document.querySelector('input[name="move-preset"]:checked')?.value === 'home_assistant');
t('ohne Spaltenzuordnung', document.querySelector('[data-role="move-mapping"]')?.hidden === true);
const csv = 'entity_id,state,last_changed\nsensor.test_stromzaehler,7241.357,2026-11-13T23:00:00.000Z\n';
const file = document.querySelector('[data-role="move-file"]');
Object.defineProperty(file, 'files', { value: [{ name: 'history.csv', text: async () => csv }], configurable: true });
file.dispatchEvent(new dom.window.Event('change', { bubbles: true }));
await tick();
t('Dateiname und Kopf der Datei', document.querySelector('[data-role="move-name"]')?.textContent === 'history.csv'
  && document.querySelector('[data-role="move-head"]')?.textContent.startsWith('entity_id,state,last_changed'));
document.querySelector('[data-act="check"]').click();
await tick();
t('„Datei prüfen“: Trockenlauf mit der Voreinstellung', calls.length === 1 && calls[0].url.includes('dry_run=1')
  && calls[0].body.preset === 'home_assistant' && calls[0].body.csv === csv && !calls[0].body.series);
const boxes = [...document.querySelectorAll('.move-series')];
t('je Zähler der Datei eine Zeile', boxes.length === 2);
t('Zeitraum und ausgelassene Zustände', boxes[0].textContent.includes('41 Tage vom 14.10.2026 bis 23.11.2026')
  && boxes[0].textContent.includes('1 Zustand ohne Zahl ausgelassen (unavailable 1)'), boxes[0].textContent.replace(/\s+/g, ' ').slice(0, 160));
t('insgesamt 5 Zustände ohne Zahl', document.querySelector('[data-role="move-series"]').textContent.includes('Insgesamt 5 Zustände ohne Zahl ausgelassen'));
t('Vorschlag des Servers vorgewählt', boxes[0].querySelector('[data-role="target"]').value === 'm|strom|m_strom_1');
t('ohne Vorschlag: nicht übernehmen', boxes[1].querySelector('[data-role="target"]').value === 'skip');
t('nur Zähler mit Ständen (kein Zeitraum-Zähler, kein Tank)', ![...boxes[0].querySelectorAll('option')].some(o => /m_strom_p|heizoel/.test(o.value)));
t('nur aktive Arten (keine abgeschaltete Fernwärme)', ![...boxes[0].querySelectorAll('option')].some(o => o.value.includes('fernwaerme')));
t('neuer Zähler je Art', [...boxes[0].querySelectorAll('option')].some(o => o.value === 'n|gas' && o.textContent === 'neuer Zähler (Gas)'));
t('Name aus der Datei nur als Text', !document.querySelector('[data-role="move-series"] img') && boxes[1].textContent.includes(EVIL));
t('Einheit je Zähler (Strom: kWh, Wh, MWh)', [...boxes[0].querySelectorAll('[data-role="unit"] option')].map(o => o.textContent).join() === 'kWh,Wh,MWh');
const sel = boxes[1].querySelector('[data-role="target"]');
sel.value = 'n|gas';
sel.dispatchEvent(new dom.window.Event('change', { bubbles: true }));
t('neuer Zähler: Feld für den Namen, Einheit m³ und l', !boxes[1].querySelector('[data-role="name-field"]').hidden
  && [...boxes[1].querySelectorAll('[data-role="unit"] option')].map(o => o.textContent).join() === 'm³,l');
sel.value = 'skip';
sel.dispatchEvent(new dom.window.Event('change', { bubbles: true }));
t('Übernehmen erst nach der Vorschau', document.querySelector('[data-act="import"]').disabled === true);
document.querySelector('[data-act="preview"]').click();
await tick();
t('Vorschau: Trockenlauf mit der Zuordnung', calls.length === 2 && calls[1].url.includes('dry_run=1')
  && JSON.stringify(calls[1].body.series) === JSON.stringify([{ key: 'sensor.test_stromzaehler', utility: 'strom', unit_factor: 1, meter_id: 'm_strom_1' }, { key: EVIL, skip: true }]));
const pv = document.querySelector('[data-role="move-preview"]');
t('Zähler, Zahl der Stände und Zeitraum', pv.textContent.includes('Strom: Hauptzähler') && pv.textContent.includes('41 Stände vom 14.10.2026 bis 23.11.2026'));
t('was ersetzt wird', pv.textContent.includes('ersetzt 7.000 kWh'), pv.textContent.replace(/\s+/g, ' ').slice(0, 300));
t('Rückfrage wie beim Eintippen', pv.textContent.includes('Der Stand ist kleiner als der letzte (7.110,75 kWh)')
  && pv.querySelectorAll('.import-preview__row--warn').length === 1);
t('Hinweis: Zeilen mit Rückfrage werden gespeichert', pv.textContent.includes('Zeilen mit Rückfrage werden mit dem Übernehmen gespeichert'));
t('Hinweis auf die Sicherung', pv.textContent.includes('Vor dem Übernehmen legt die App eine Sicherung an.'));
const imp = document.querySelector('[data-act="import"]');
t('Knopf nennt die Zahl der Stände', imp.disabled === false && imp.textContent === '41 Stände übernehmen', imp.textContent);
imp.click();
await tick();
t('Übernehmen: ohne Trockenlauf, dieselbe Zuordnung', calls.length === 3 && !calls[2].url.includes('dry_run') && calls[2].body.series.length === 2);
t('danach geschlossen, Rückruf', doneCalled && (await Promise.race([opened, new Promise(r => setTimeout(() => r('offen'), 50))])) === true);

console.log('Allgemeiner Weg');
H.openHouseholdImport();
await tick();
const general = [...document.querySelectorAll('input[name="move-preset"]')].find(x => x.value === '');
general.checked = true;
general.dispatchEvent(new dom.window.Event('change', { bubbles: true }));
t('Spaltenzuordnung sichtbar', document.querySelector('[data-role="move-mapping"]').hidden === false);
const f2 = [...document.querySelectorAll('[data-role="move-file"]')].at(-1);
Object.defineProperty(f2, 'files', { value: [{ name: 'tabelle.csv', text: async () => 'Datum;Strom;Wasser\n01.03.2026;1000,5;50,1\n' }], configurable: true });
f2.dispatchEvent(new dom.window.Event('change', { bubbles: true }));
await tick();
t('breit: die Spalten der Zähler aus der Kopfzeile', [...document.querySelectorAll('input[name="move-col"]')].map(x => x.parentElement.textContent.trim()).join('|') === '2: Strom|3: Wasser');
[...document.querySelectorAll('[data-act="check"]')].at(-1).click();
await tick();
t('Zuordnung im Körper', JSON.stringify(calls.at(-1).body.mapping) === JSON.stringify({ form: 'wide', skip_rows: 1, date_col: 0, time_col: null, value_kind: 'counter', value_cols: [1, 2] }) && !calls.at(-1).body.preset);

// v3.14.0 — eine Reihe ohne gültige Zeile (Status `empty`): Die Vorschau sagt, dass daraus nichts wird, beim neuen
// Zähler, dass er nicht angelegt wird. Antworten in der Form des Servers, Werte erfunden.
console.log('Reihe ohne gültige Zeile');
const unassigned = (key, days, from, to) => ({ key, status: 'unassigned', rows_read: days, days, from, to, not_countable: { total: 0, states: {} }, suggestion: null });
replies.found = { ...found, series: [unassigned('sensor.haupt', 2, '2026-03-01', '2026-03-02'), unassigned('sensor.kaputt', 2, '2026-03-01', '2026-03-02'),
  unassigned('sensor.alt', 1, '1899-12-31', '1899-12-31')] };
const emptyOf = (s, target, invalid) => ({ ...s, status: 'empty', from: null, to: null, target, readings: 0, new: 0, overwrite: 0, same: 0, flagged: 0, invalid, rows: [], more_rows: 0 });
replies.preview = { ...found, errors: ['Ungültiger Zählerstand „-3.5“ … (01.03.2026)'], series: [
  { ...replies.found.series[0], status: 'ok', target: { utility: 'strom', meter_id: 'm_strom_1', name: 'Hauptzähler', new: false },
    readings: 2, new: 2, overwrite: 0, same: 0, flagged: 0, invalid: 0, rows: [], more_rows: 0 },
  emptyOf(replies.found.series[1], { utility: 'gas', meter_id: null, name: 'Kaputt', new: true }, 2),
  emptyOf(replies.found.series[2], { utility: 'gas', meter_id: 'm_gas_1', name: 'Gasuhr', new: false }, 1),
], totals: { readings: 2, new: 2, overwrite: 0, same: 0, flagged: 0, invalid: 3, meters_new: 0 } };
[...document.querySelectorAll('[data-act="cancel"]')].at(-1).click();   // der Dialog des allgemeinen Wegs
await tick();
H.openHouseholdImport();
await tick();
const f3 = [...document.querySelectorAll('[data-role="move-file"]')].at(-1);
Object.defineProperty(f3, 'files', { value: [{ name: 'history.csv', text: async () => csv }], configurable: true });
f3.dispatchEvent(new dom.window.Event('change', { bubbles: true }));
await tick();
[...document.querySelectorAll('[data-act="check"]')].at(-1).click();
await tick();
[...document.querySelectorAll('[data-act="preview"]')].at(-1).click();
await tick();
const pv3 = [...document.querySelectorAll('[data-role="move-preview"]')].at(-1);
const flat3 = pv3.textContent.replace(/\s+/g, ' ');
t('neuer Zähler ohne gültige Zeile: wird nicht angelegt', flat3.includes('Neuer Zähler (Gas): Kaputt') && flat3.includes('Keine Zeile ist gültig. Die App legt diesen Zähler nicht an.'), flat3.slice(0, 400));
t('vorhandener Zähler ohne gültige Zeile: nichts übernommen', flat3.includes('Gas: Gasuhr') && flat3.includes('Keine Zeile ist gültig. Für diesen Zähler übernimmt die App nichts.'));
t('ohne gültige Zeile kein Block mit Ständen', !/Kaputt · 0 Stände|Gasuhr · 0 Stände/.test(flat3) && pv3.querySelectorAll('.import-preview').length === 1);
t('die übrigen Stände bleiben übernehmbar', [...document.querySelectorAll('[data-act="import"]')].at(-1).textContent === '2 Stände übernehmen'
  && [...document.querySelectorAll('[data-act="import"]')].at(-1).disabled === false);
t('der Grund steht in den Meldungen', flat3.includes('Ungültiger Zählerstand „-3.5“'));

console.log('Einstiege');
const SD = await import(`${JS}/views/settings-data.js`);
t('Karte für Verwalter', SD.renderMoveCard(true).includes('id="btn-move"') && SD.renderMoveCard(true).includes('Datei übernehmen …'));
t('keine Karte für Mitglieder und in der Demo', SD.renderMoveCard(false) === '');
const W = readFileSync(resolve(JS, 'components', 'setup-wizard.js'), 'utf8');
// v3.14.0 (O2) — im Schritt „Werte“ und klein auf dem Startbildschirm, beide nur, wenn angeboten
// v3.14.0 (O6, D3) — an einem Ort: „Hast du schon Daten?“ (einmalig); gespeichert als Umzug ebenfalls nur, wenn angeboten
t('Assistent: Wahl „Aus einer anderen App umziehen“ nur, wenn angeboten', /householdImportOffered\(\) \? \[\['move'/.test(W)
  && /sourceFor\(a\.source, householdImportOffered\(\)\)/.test(W) && !/moreLink\('move'/.test(W));
const MAP = readFileSync(resolve(JS, 'lib', 'onboarding-map.js'), 'utf8');   // v3.14.0 (O7) — Ziele in der Karte (U-D)
t('Assistent: danach „Daten und Sicherung“ mit dem Dialog', /answer: 'move'[^\n]*to: \{ route: '#\/settings\/data\?move=1' \}/.test(MAP)
  && W.includes("export const SOURCE_TARGETS = routesOf('source');"));
const A = await import(`${JS}/lib/activity.js`);
t('Verlauf: Bereich „Ablesungen“', A.AREAS.household_import === 'readings');
const docs = readFileSync(resolve(JS, 'lib', 'docs.js'), 'utf8');
t('Anleitung in der Hilfe verlinkt', docs.includes("'docs/anleitungen/umzug.md'") && docs.includes("'docs/en/anleitungen/umzug.md'"));

console.log(`\numzug: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
