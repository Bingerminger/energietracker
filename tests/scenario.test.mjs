// =====================================================================
// v3.6.0 (F1031) — Prognose-Werkstatt ohne Server: Zustand, Anfrage,
// Beispielszenarien, Speichern je Gerät, CSV, Demo-Schlüssel, Stufen,
// Ergebniskarte.
//
// Die Anfrage muss immer gleich aussehen — sonst findet die Pages-Demo ihre
// vorgerechneten Antworten nicht (tools/build-demo.mjs baut sie mit denselben
// Funktionen). Gerechnet wird nur auf dem Server (ScenarioServiceTest).
//
// Aufruf: node tests/scenario.test.mjs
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

const dom = new JSDOM('<!DOCTYPE html><html><head></head><body></body></html>', { url: 'http://127.0.0.1/' });
for (const k of ['window', 'document', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'localStorage', 'sessionStorage']) {
  try { global[k] = dom.window[k]; }
  catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}

const S = await import(`${JS}/lib/scenario.js`);
const { demoBodyKey } = await import(`${JS}/lib/demo-key.js`);

// ── Anfrage ───────────────────────────────────────────────────────────
const base = S.defaultState('gas', 'm_gas_main');
const body = S.scenarioBody(base);
t('Ausgangsfall: alle Regler null, Tarif laufend, keine optionalen Felder',
  body.winter_pct === 0 && body.saving_pct === 0 && body.tariff.kind === 'current' && body.measures.length === 0
  && !('budget_eur' in body) && !('regression' in body) && !('ev_kwh_per_100km' in body) && !('jaz_from' in body));
t('Ausgangsfall erkannt', S.isBaseline(base));
const typed = S.scenarioBody({ ...base, winter_pct: '15', saving_pct: '', measures: [{ id: 'a', heat_pct: '20', cost_eur: '' }] });
t('Zahlen aus Formularen werden Zahlen, Leeres der Ausgangswert',
  typed.winter_pct === 15 && typed.saving_pct === 0 && typed.measures[0].heat_pct === 20 && typed.measures[0].cost_eur === null && typed.measures[0].active === true);
t('JAZ nur beide', !('jaz_from' in S.scenarioBody({ ...base, jaz_from: 3 })) && S.scenarioBody({ ...base, jaz_from: 3, jaz_to: 4 }).jaz_to === 4);
t('höchstens zehn Maßnahmen', S.scenarioBody({ ...base, measures: Array.from({ length: 12 }, (_, i) => ({ id: `m${i}` })) }).measures.length === S.MAX_MEASURES);
const custom = S.scenarioBody({ ...base, tariff: { kind: 'custom', working_price_ct: '9.5' } });
t('eigener Preis: Grundpreis 0 als Ausgangswert', custom.tariff.working_price_ct === 9.5 && custom.tariff.base_eur_month === 0);
t('Anfrage ist idempotent', JSON.stringify(S.scenarioBody(S.scenarioBody(typed))) === JSON.stringify(typed));
t('Demo-Schlüssel unabhängig von der Reihenfolge der Felder',
  demoBodyKey('/api/forecast/scenario', { a: 1, b: { y: 2, x: [1, { q: 1, p: 2 }] } }) === demoBodyKey('/api/forecast/scenario', { b: { x: [1, { p: 2, q: 1 }], y: 2 }, a: 1 }));
t('Demo-Schlüssel trennt verschiedene Eingaben', demoBodyKey('/api/forecast/scenario', body) !== demoBodyKey('/api/forecast/scenario', typed));

// ── Beispielszenarien ─────────────────────────────────────────────────
// v3.12.0 (F1040) — Das Profil kommt vom Server (ScenarioProfile.php), der Browser kennt die Beispiele nicht selbst
const roofMeasure = { id: 'roof', kind: 'roof', label: '', heat_pct: 15, base_pct: 0, cost_eur: null, active: true };
const resp = { valid: true, profile: { group: 'heat_fuel', base_word: 'hot_cook',
  presets: [
    { id: 'cold_winter', direction: 'more', apply: { winter_pct: 9 }, assumed: { pct: 9 } },
    { id: 'room_minus_1', direction: 'less', apply: { room_temp_delta: -1 }, assumed: {} },
    { id: 'roof', direction: 'less', apply: { measures: [roofMeasure] }, assumed: { pct: 15 } },
    { id: 'cheapest', direction: 'less', apply: { tariff: { kind: 'cheapest' } }, assumed: {} },
  ],
  measures: [{ kind: 'roof', levers: ['heat'] }, { kind: 'hot_water', levers: ['base'] }, { kind: 'other', levers: ['heat', 'base'] }],
  kind_aliases: { shower: 'hot_water' }, preset_redirects: { save10: 'room_minus_1' } } };
t('Beispiele aus dem Profil des Servers', S.presetsFor(resp).join() === 'cold_winter,room_minus_1,roof,cheapest');
t('ohne gültige Antwort keine Beispiele', S.presetsFor({ valid: false, profile: resp.profile }).length === 0 && S.presetsFor(null).length === 0);
t('Zahl des Beispiels aus dem Profil', S.presetState('cold_winter', base, resp).winter_pct === 9);
t('unbekanntes Beispiel: frischer Zustand', S.presetState('gibtsnicht', { ...base, saving_pct: 30 }, resp).saving_pct === 0);
const roof = S.presetState('roof', { ...base, saving_pct: 30 }, resp);
t('Beispiel beginnt frisch (andere Regler auf null)', roof.saving_pct === 0 && roof.measures[0].kind === 'roof' && roof.measures[0].heat_pct === 15 && roof.meter_id === 'm_gas_main');
roof.measures[0].heat_pct = 99;
t('Beispiel teilt nichts mit der Antwort', roofMeasure.heat_pct === 15);
t('Sprung: vorhandene Kennung bleibt', S.resolvePreset('roof', resp) === 'roof');
t('Sprung: alte Kennung leitet weiter', S.resolvePreset('save10', resp) === 'room_minus_1');
t('Sprung: unbekannt bleibt ohne Wirkung', S.resolvePreset('gibtsnicht', resp) === null && S.resolvePreset(null, resp) === null);
t('Wort aus dem Profil, ohne Profil Grundlast', S.baseWord(resp) === 'hot_cook' && S.baseWord(null) === 'baseload');
const passt = S.measureView(resp, { kind: 'roof', heat_pct: '', base_pct: '' });
t('Maßnahme: nur der Hebel ihrer Art', passt.fits && passt.heat && !passt.base && passt.kinds.join() === 'roof,hot_water,other');
const alias = S.measureView(resp, { kind: 'shower', base_pct: '10' });
t('Maßnahme: alte Art unter neuem Namen', alias.kind === 'hot_water' && alias.fits);
const fremd = S.measureView(resp, { kind: 'leak', base_pct: '10', heat_pct: '' });
t('Maßnahme: passt nicht, bleibt mit Wert sichtbar und markiert', !fremd.fits && fremd.base && !fremd.heat && fremd.kinds.includes('leak'));
const fremdWert = S.measureView(resp, { kind: 'roof', heat_pct: '', base_pct: '5' });
t('Maßnahme: gespeicherter Wert im fremden Feld bleibt sichtbar', fremdWert.base && fremdWert.heat);
t('Maßnahme: gespeicherter Heizanteil an einer Art ohne Heizung bleibt sichtbar', (() => { const v = S.measureView(resp, { kind: 'hot_water', heat_pct: '5', base_pct: '' }); return v.heat && v.base; })());
t('Maßnahme: ohne Wert kein fremdes Feld', (() => { const v = S.measureView(resp, { kind: 'hot_water', heat_pct: '', base_pct: '' }); return !v.heat && v.base; })());
t('Maßnahme ohne Profil: beide Felder', (() => { const v = S.measureView(null, { kind: 'roof' }); return v.heat && v.base && v.fits; })());
t('günstigstes Angebot', S.presetState('cheapest', base, resp).tariff.kind === 'cheapest');

// ── Speichern je Gerät ────────────────────────────────────────────────
localStorage.clear();
t('speichern', S.saveScenario('Winter', { ...base, winter_pct: 9 }) && S.savedScenarios().length === 1);
S.saveScenario('Dach', roof);
S.saveScenario('Winter', { ...base, winter_pct: 12 });
const list = S.savedScenarios();
t('gleicher Name ersetzt, neuestes zuerst', list.length === 2 && list[0].name === 'Winter' && list[0].state.winter_pct === 12);
t('leerer Name wird nicht gespeichert', !S.saveScenario('   ', base));
S.deleteScenario('Dach');
t('löschen', S.savedScenarios().map(x => x.name).join() === 'Winter');
for (let i = 0; i < 25; i++) S.saveScenario(`S${i}`, base);
t('höchstens 20', S.savedScenarios().length === 20);
localStorage.setItem(S.STORE_KEY, '{kaputt');
t('kaputter Speicher: leere Liste statt Fehler', Array.isArray(S.savedScenarios()) && S.savedScenarios().length === 0);
S.rememberCurrent({ ...base, winter_pct: 5 }, 'Jetzt');
t('Druckansicht findet das Szenario dieser Sitzung', S.currentScenario()?.name === 'Jetzt' && S.currentScenario().state.winter_pct === 5);

// ── CSV ───────────────────────────────────────────────────────────────
const csv = S.scenarioCsv({ months: [{ ym: '2026-11', base_qty: 100.5, scen_qty: 90, base_cost: 10, scen_cost: 9, base_cum_cost: 10, scen_cum_cost: 9, advance: null }] },
  ['Monat', 'Menge; Ausgangsfall', 'b', 'c', 'd', 'e', 'f', 'g']);
t('CSV: Semikolon, Punkt, Kopf geschützt, leere Abschläge leer',
  csv === 'Monat;"Menge; Ausgangsfall";b;c;d;e;f;g\n2026-11;100.5;90;10;9;10;9;\n', JSON.stringify(csv));

// ── Stufen und Ergebniskarte ──────────────────────────────────────────
const L = await import(`${JS}/lib/levels.js`);
// v3.15.0 (K3b, E91) — die eigene Druckansicht (scenario-print) ist entfallen, #/forecast/print leitet um
t('Prognose-Werkstatt für Einsteiger erreichbar', L.viewLevel('forecast') === 'beginner' && !('scenario-print' in L.VIEW_LEVEL));
const { resultCardHtml } = await import(`${JS}/components/result-card.js`);
const html = resultCardHtml({ brand: 'B', title: '<b>x</b>', tone: 'more', big: '+214 €', sentence: 'Ein kalter Winter kostet dich 214 € mehr im Jahr.', facts: [{ label: 'CO₂', value: '+90 kg' }], footer: 'F' });
t('Ergebniskarte: Satz als Beschriftung, Werte escaped', html.includes('ws-card--more') && html.includes('<figcaption') && html.includes('&lt;b&gt;x&lt;/b&gt;') && !html.includes('<b>x</b>'));

// v3.10.0 (Skeptiker N6) — „erstellt am“ der Ergebniskarten in Ortszeit: `toISOString()` ist UTC und
// zeigte kurz nach Mitternacht (Sommerzeit bis 02:00) den Vortag
// v3.15.0 (K3b) — forecast.js hat keine Ergebniskarte mehr (Werkstatt je Zähler entfallen)
for (const f of ['views/scenario-print.js', 'views/flexibility.js']) {
  const src = readFileSync(resolve(JS, f), 'utf8');
  t(`${f}: Datum der Ergebniskarte in Ortszeit (todayIso)`, !/new Date\(\)\.toISOString\(\)\.slice\(0, 10\)/.test(src) && /date: fmt\.date\(todayIso\(\)\)/.test(src));
}

// v3.12.0 — die Untereinheit der Währung (ct, Rp., p) kommt aus getCurrencyMinor(), nie fest im Code der Werkstatt
for (const f of ['views/forecast.js', 'views/scenario-print.js', 'lib/scenario.js']) {
  const src = readFileSync(resolve(JS, f), 'utf8').split('\n').filter(l => !/^\s*\/\//.test(l)).join('\n');
  t(`${f}: keine feste Untereinheit „ct/“`, !/[\s`'"(]ct\//.test(src), (src.match(/.{0,40}[\s`'"(]ct\/.{0,20}/) || [''])[0]);
}

// v3.12.0 (F1040, Phase 2) — die neuen Felder nur, wenn gesetzt: Die Anfragen der übrigen Arten
// (und damit die vorgerechneten Antworten der Demo) bleiben, wie sie waren
{
  const old = ['utility', 'meter_id', 'model', 'winter_pct', 'room_temp_delta', 'saving_pct', 'baseload_pct', 'ev_km', 'measures', 'tariff'];
  t('Phase 2: Anfrage ohne neue Felder wie bisher', JSON.stringify(Object.keys(S.scenarioBody(S.defaultState('gas', 'm')))) === JSON.stringify(old));
  const b = S.scenarioBody({ ...S.defaultState('heizoel', 'm'), price_pct: 10, replace: { to: 'heat_pump', jaz: 3, power_ct: null } });
  t('Phase 2: Preis und Heizungstausch in der Anfrage', b.price_pct === 10 && JSON.stringify(b.replace) === '{"to":"heat_pump","jaz":3}', JSON.stringify(b));
  const p = S.scenarioBody({ ...S.defaultState('pv_erzeugung', 'm'), pv_size_pct: 50, battery_kwh: 5, self_use_pct: -10, feed_in_ct: 0, pv_kwp_now: 8 });
  t('Phase 2: PV-Felder, auch eine Vergütung von 0 ct', p.pv_size_pct === 50 && p.battery_kwh === 5 && p.self_use_pct === -10 && p.feed_in_ct === 0 && p.pv_kwp_now === 8, JSON.stringify(p));
  t('Phase 2: neuer Hebel ist kein Ausgangsfall', !S.isBaseline({ ...S.defaultState('pv_erzeugung', 'm'), battery_kwh: 5 }) && S.isBaseline(S.defaultState('pv_erzeugung', 'm')));
}


// ── v3.15.0 (W2a, E57) — Beispiele addieren sich ─────────────────────
{
  const win = { id: 'windows', kind: 'windows', label: '', heat_pct: 10, base_pct: 0, cost_eur: null, active: true };
  const prof = { valid: true, profile: { group: 'heat_fuel', base_word: 'hot_cook', presets: [
    { id: 'cold_winter', direction: 'more', apply: { winter_pct: 9 }, assumed: { pct: 9 } },
    { id: 'mild_winter', direction: 'less', apply: { winter_pct: -11 }, assumed: { pct: 11 } },
    { id: 'room_minus_1', direction: 'less', apply: { room_temp_delta: -1 }, assumed: {} },
    { id: 'roof', direction: 'less', apply: { measures: [roofMeasure] }, assumed: { pct: 15 } },
    { id: 'windows', direction: 'less', apply: { measures: [win] }, assumed: { pct: 10 } },
    { id: 'cheapest', direction: 'less', apply: { tariff: { kind: 'cheapest' } }, assumed: {} },
    { id: 'price_up', direction: 'more', apply: { tariff: { kind: 'custom', working_price_ct: 13.2, base_eur_month: 11 } }, assumed: { pct: 10 } },
    { id: 'heat_pump', direction: 'less', apply: { replace: { to: 'heat_pump', efficiency_old: 0.9, jaz: 3, power_ct: 30 } }, assumed: {} },
    { id: 'ev', direction: 'more', apply: { ev_km: 10000, ev_kwh_per_100km: 18 }, assumed: {} },
  ] } };
  const key = (s) => JSON.stringify(S.scenarioBody(s));
  // Die Demo findet ihre vorgerechneten Antworten nur, wenn ein Beispiel auf den Ausgangsfall dieselbe Anfrage ergibt wie bisher
  t('E57: ein Beispiel auf den Ausgangsfall = dieselbe Anfrage wie presetState (Demo)',
    S.presetsFor(prof).every(id => key(S.addPreset(id, base, prof)) === key(S.presetState(id, base, prof))),
    S.presetsFor(prof).filter(id => key(S.addPreset(id, base, prof)) !== key(S.presetState(id, base, prof))).join());
  const cold = S.addPreset('cold_winter', base, prof);
  const coldRoof = S.addPreset('roof', cold, prof);
  t('E57: zwei Beispiele addieren sich (Winter bleibt, Dach kommt dazu)', coldRoof.winter_pct === 9 && coldRoof.measures.length === 1 && coldRoof.measures[0].id === 'roof');
  t('E57: beide gelten', S.heldPresets(['cold_winter', 'roof'], coldRoof, prof).join() === 'cold_winter,roof');
  const savedFirst = S.addPreset('cold_winter', { ...base, saving_pct: 20 }, prof);
  t('E57: eigene Regler bleiben stehen', savedFirst.saving_pct === 20 && savedFirst.winter_pct === 9);
  t('E57: gleiche Wahl, gleiche Anfrage in jeder Reihenfolge',
    key(S.addPreset('windows', S.addPreset('roof', base, prof), prof)) === key(S.addPreset('roof', S.addPreset('windows', base, prof), prof)));
  const mild = S.addPreset('mild_winter', cold, prof);
  t('E57: ein zweites Beispiel auf demselben Regler ersetzt das erste', mild.winter_pct === -11
    && S.heldPresets(['cold_winter', 'mild_winter'], mild, prof).join() === 'mild_winter');
  const tariffs = S.addPreset('price_up', S.addPreset('cheapest', base, prof), prof);
  t('E57: Tarif: das zuletzt gewählte gilt', tariffs.tariff.kind === 'custom' && S.heldPresets(['cheapest', 'price_up'], tariffs, prof).join() === 'price_up');
  const own = { ...base, measures: [{ id: 'm1', kind: 'other', label: 'Eigene', heat_pct: 5, base_pct: 0, cost_eur: 100, active: true }] };
  const ownRoof = S.addPreset('roof', own, prof);
  t('E57: eigene Maßnahme bleibt vorn, die des Beispiels dahinter', ownRoof.measures.map(m => m.id).join() === 'm1,roof');
  t('E57: herausnehmen lässt die eigene Maßnahme stehen', S.removePreset('roof', ownRoof, prof).measures.map(m => m.id).join() === 'm1');
  const back = S.removePreset('cold_winter', coldRoof, prof);
  t('E57: herausnehmen stellt nur die eigenen Regler zurück', back.winter_pct === 0 && back.measures.length === 1 && !S.presetHolds('cold_winter', back, prof));
  const evOff = S.removePreset('ev', S.addPreset('ev', base, prof), prof);
  t('E57: E-Auto heraus: km 0, Verbrauch leer', evOff.ev_km === 0 && evOff.ev_kwh_per_100km === null && key(evOff) === key(base));
  t('E57: Tarif heraus: laufender Vertrag', S.removePreset('cheapest', S.addPreset('cheapest', base, prof), prof).tariff.kind === 'current');
  t('E57: Heizungstausch heraus: kein Tausch', S.removePreset('heat_pump', S.addPreset('heat_pump', base, prof), prof).replace === null);
  t('E57: Regler bewegt → Beispiel gilt nicht mehr', !S.presetHolds('cold_winter', { ...cold, winter_pct: 10 }, prof));
  t('E57: Maßnahme abgewählt → Beispiel gilt nicht mehr', !S.presetHolds('roof', { ...coldRoof, measures: [{ ...coldRoof.measures[0], active: false }] }, prof));
  t('E57: Werte aus dem Formular (Text, auf 6 Stellen gerundet) gelten', S.presetHolds('heat_pump',
    { ...base, replace: { to: 'heat_pump', efficiency_old: 0.9000001, jaz: '3', power_ct: 30, invest_eur: 20000 } }, prof));
  t('E57: nur diese Beispiele', S.onlyPresets(['cold_winter', 'roof'], coldRoof, prof) && !S.onlyPresets(['cold_winter', 'roof'], { ...coldRoof, saving_pct: 5 }, prof)
    && !S.onlyPresets([], base, prof));
  const full = { ...base, measures: Array.from({ length: S.MAX_MEASURES }, (_, i) => ({ id: `m${i}`, kind: 'other', heat_pct: 1, base_pct: 0, active: true })) };
  t('E57: ohne Platz für die Maßnahme bleibt alles, wie es ist', key(S.addPreset('roof', full, prof)) === key(full) && !S.presetHolds('roof', S.addPreset('roof', full, prof), prof));
  t('E57: gewählte Beispiele in der Reihenfolge des Profils', S.heldPresets(['roof', 'cold_winter', 'roof'], coldRoof, prof).join() === 'cold_winter,roof');
  t('E57: unbekanntes Beispiel ändert nichts', key(S.addPreset('gibtsnicht', cold, prof)) === key(cold) && key(S.removePreset('gibtsnicht', cold, prof)) === key(cold));
  t('E57: das Beispiel teilt nichts mit der Antwort', (() => { const x = S.addPreset('roof', base, prof); x.measures[0].heat_pct = 99; return roofMeasure.heat_pct === 15; })());
}

// ── v3.15.0 (W2a, B8) — eine Regel für Vorzeichen: Worte statt + und − ──
{
  const realFetch = global.fetch;
  global.fetch = async (url, init) => {
    const m = String(url).match(/public\/locales\/([a-z]+)\.json$/);
    if (m) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
    return realFetch(url, init);
  };
  const { initI18n } = await import(`${JS}/lib/i18n.js`);
  await initI18n('de');
  const SM = await import(`${JS}/lib/semantics.js`);
  const { fmt } = await import(`${JS}/lib/format.js`);
  const nb = (s) => s.replace(/\s/g, ' ');
  t('Vorzeichen: weniger Kosten „spart …“, ohne Vorzeichen', nb(SM.costChange(-54.26).text) === 'spart 54,26 €' && SM.costChange(-54.26).tone === 'less', SM.costChange(-54.26).text);
  t('Vorzeichen: mehr Kosten „kostet … mehr“', nb(SM.costChange(214).text) === 'kostet 214,00 € mehr' && SM.costChange(214).tone === 'more', SM.costChange(214).text);
  t('Vorzeichen: gerundet 0 → „keine Änderung“', SM.costChange(0.004).text === 'keine Änderung' && SM.costChange(null).tone === 'same');
  t('Vorzeichen: Mengen „12,0 % weniger“ / „3,0 % mehr“', nb(SM.amountChange(-12, v => fmt.pct(v / 100, 1)).text) === '12,0 % weniger'
    && nb(SM.amountChange(3, v => fmt.pct(v / 100, 1)).text) === '3,0 % mehr', SM.amountChange(-12, v => fmt.pct(v / 100, 1)).text);
  t('Vorzeichen: CO₂ „90 kg weniger“', nb(SM.amountChange(-90.4, v => `${fmt.int(v)} kg`).text) === '90 kg weniger');
  t('Vorzeichen: große Zahl der Karte ohne „±0“ und ohne Vorzeichen', nb(SM.cardBig(-54.4, 'less')) === 'spart 54 €' && nb(SM.cardBig(214, 'more')) === 'kostet 214 € mehr'
    && nb(SM.cardBig(0.4, 'same')) === 'unter 1 €', `${SM.cardBig(-54.4, 'less')} | ${SM.cardBig(0.4, 'same')}`);
  t('PV: Stromkosten netto unter null als Überschuss', nb(SM.netCostText(-86.72)) === '86,72 € Überschuss' && nb(SM.netCostText(12.5)) === '12,50 €' && SM.netCostText(null) === '–');
  // Druckansicht und Jahresbericht (scenarioHtml): dieselbe Regel, beim Tausch die Kurve in €, ohne Änderung der Ausgangsfall
  {
    const P = await import(`${JS}/views/scenario-print.js`);
    const months = Array.from({ length: 12 }, (_, i) => ({ ym: `2027-${String(i + 1).padStart(2, '0')}`, base_qty: 1000, scen_qty: 300,
      base_cost: 100, scen_cost: 90, base_cum_cost: 100 * (i + 1), scen_cum_cost: 90 * (i + 1) }));
    const rep = { valid: true, calc: 'delivery', utility: 'heizoel', unit: 'kWh', from: '2027-01', to: '2027-12', model: 'standard', months,
      totals: { base: { cost: 1200, qty: 12000, co2_kg: 3200 }, scenario: { cost: 1080, qty: 3600, co2_kg: 1300 }, delta: { cost: -120, qty_pct: -70, co2_kg: -1900 } },
      replacement: { to: 'heat_pump', jaz_shape: null, assumed: { jaz: 3, power_ct: 30, efficiency_old: 0.9 } },
      ranking: [{ kind: 'replacement', saving_eur: 120, saving_qty: 8400, cost_eur: null, payback_years: null }], advance: null, billing: null };
    const st = { ...S.defaultState('heizoel', 'm'), replace: { to: 'heat_pump', jaz: 3, power_ct: 30, efficiency_old: 0.9 } };
    const host = document.createElement('div');
    host.innerHTML = P.scenarioHtml({ cur: { name: 'Tausch', state: st }, r: rep, u: { key: 'heizoel', label: 'Heizöl' } });
    const txt = host.textContent.replace(/\s/g, ' ');
    const heads = [...host.querySelectorAll('table')].map(tb => [...tb.querySelectorAll('thead th')].map(th => th.textContent).join('|'));
    t('Druck: Karte, Differenz und Rangliste in Worten', /spart 120 €/.test(host.querySelector('.ws-card__big')?.textContent.replace(/\s/g, ' ') || '')
      && /spart 120,00 €/.test(txt) && /1\.900 kg weniger/.test(txt) && !/[+−]\s?[\d.,]+\s€/.test(txt) && heads.some(h => /Wirkung im Jahr/.test(h)), txt.slice(0, 300));
    t('Druck beim Tausch: Monatskurve und Tabelle in €, kein Mengen-Prozent',
      [...host.querySelectorAll('svg.scenario-print__svg')].some(s => /Kosten je Monat in €/.test(s.getAttribute('aria-label') || ''))
      && heads.includes('Monat|Kosten Ausgangsfall|Kosten Szenario') && !/70,0 % weniger/.test(txt), heads.join(' / '));
    const pv = { ...rep, calc: 'pv', utility: 'pv_einspeisung', replacement: null, ranking: [],
      totals: { base: { cost: -50.1, qty: 900, co2_kg: null }, scenario: { cost: -86.72, qty: 700, co2_kg: null }, delta: { cost: -36.62, qty_pct: -22.2, co2_kg: null } } };
    host.innerHTML = P.scenarioHtml({ cur: { name: 'PV', state: { ...S.defaultState('pv_einspeisung', 'm'), battery_kwh: 5 } }, r: pv, u: { key: 'pv_einspeisung' } });
    const ptxt = host.textContent.replace(/\s/g, ' ');
    t('Druck PV: netto unter null als Überschuss', /50,10 € Überschuss/.test(ptxt) && /86,72 € Überschuss/.test(ptxt) && !/−\s?\d/.test(ptxt), ptxt.slice(0, 300));
    const base0 = { ...rep, replacement: null, ranking: [], totals: { base: { cost: 1200, qty: 12000, co2_kg: null }, scenario: { cost: 1200, qty: 12000, co2_kg: null }, delta: { cost: 0, qty_pct: 0, co2_kg: null } } };
    host.innerHTML = P.scenarioHtml({ cur: { name: 'Dein Szenario', state: S.defaultState('heizoel', 'm') }, r: base0, u: { key: 'heizoel' } });
    t('Druck ohne Änderung: der Ausgangsfall statt „unter 1 €“', /Ausgangsfall/.test(host.querySelector('.ws-card__title')?.textContent || '')
      && host.querySelector('.ws-card__big')?.textContent.replace(/\s/g, ' ') === '1.200 €' && /So viel kostet dich das Jahr/.test(host.textContent));
  }
  // Kein Plus und kein Minus vor einem Betrag in den Werkstatt-Ansichten (außer den Eingaben der Regler)
  for (const f of ['views/forecast.js', 'views/scenario-print.js']) {
    const src = readFileSync(resolve(JS, f), 'utf8');
    t(`Vorzeichen: ${f} ohne „±0“ und ohne Vorzeichen an Ergebnissen`, !/'±0'/.test(src) && !/signed\((dc|d\.cost|x\.saving_eur|x\.saving_qty|tot\.delta\.co2_kg|d\.co2_kg|r\.totals\.delta)/.test(src)
      && !/pctSigned\((d|tot\.delta)\.qty_pct\)/.test(src));
  }
  global.fetch = realFetch;
}

console.log(`\nscenario.test: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
