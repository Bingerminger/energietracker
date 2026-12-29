// =====================================================================
// v3.9.0 (F1032, GitHub #40) — Assistent „Messkonzept“ ohne Server:
//   • welche Aufbauten zu den Antworten passen (Kaskade nicht mit HT/NT nur am Gerät),
//   • Kürzel Z1, Z2 … wie im Issue (Einspeisung = zweites Zählwerk von Z1),
//   • Schaltbilder: role="img" mit Titel aus dem Katalog (7 Sprachen), nur
//     Klassen statt Farben, Knoten an jedem Abzweig, Zählwerke unter dem
//     Zähler, Wärmepumpe bzw. Wallbox, „Z1 − Z2“ in der Kaskade,
//   • Vorauswahl vorhandener Zähler (keine Doppelten, nur wo eindeutig),
//   • Körper für POST /api/metering-concept,
//   • Vorbelegung aus dem Haushalt, Schritte des Assistenten.
//
// Aufruf: node tests/metering-concepts.test.mjs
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
const read = (p) => readFileSync(resolve(ROOT, p), 'utf8');

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
};

const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><div id="app"></div><div id="modal-root"></div><div id="toast-stack"></div></body></html>', { url: 'http://127.0.0.1/#/settings' });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'localStorage']) {
  try { global[k] = dom.window[k]; }
  catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}
dom.window.matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
global.fetch = async (url) => {
  const m = String(url).match(/public\/locales\/([a-z]+)\.json/);
  if (m) return new Response(read(`public/locales/${m[1]}.json`), { status: 200 });
  return new Response(JSON.stringify({ success: true, data: [] }), { status: 200, headers: { 'Content-Type': 'application/json' } });
};

const i18n = await import(`${JS}/lib/i18n.js`);
await i18n.initI18n('de');
const C = await import(`${JS}/lib/metering-concepts.js`);
const box = document.createElement('div');
const parse = (html) => { box.innerHTML = html; return box.firstElementChild; };

console.log('Aufbauten und Antworten');
t('ohne Gerät mit eigenem Tarif: nur „ein Zähler für alles“', C.conceptsFor({ pv: true }).join() === 'single');
t('mit Wärmepumpe: nebeneinander, dahinter, Kaskade', C.conceptsFor({ device: 'heat_pump' }).join() === 'side_by_side,behind,cascade');
t('Kaskade nicht mit HT/NT nur am Gerät (wie errors.concept.touCascade)', !C.conceptAllowed('cascade', { device: 'heat_pump', tou: 'device' })
  && C.conceptAllowed('cascade', { device: 'heat_pump', tou: 'all' }) && C.conceptAllowed('behind', { device: 'heat_pump', tou: 'device' }));
const n0 = C.normalizeSetup({ pv: false, battery: true, tou: 'device', device: 'sauna' });
t('Speicher nur mit PV, HT/NT am Gerät nur mit Gerät, unbekanntes Gerät fällt weg', n0.battery === false && n0.tou === 'none' && n0.device === null, JSON.stringify(n0));

console.log('Kürzel wie im Issue');
const tc = C.slotTags('cascade', { device: 'heat_pump', pv: true, tou: 'all' });
t('Kaskade: Z1 vorn (Zweirichtung, auch die Einspeisung), Z2 Haushalt, Z3 PV', tc.main === 'Z1' && tc.feed === 'Z1' && tc.house === 'Z2' && tc.gen === 'Z3', JSON.stringify(tc));
t('Kaskade (v3.10.0): das Einspeisezählwerk von Z2 trägt dessen Kürzel', tc.feed_house === 'Z2' && !('feed_house' in C.slotTags('behind', { device: 'heat_pump', pv: true })));
t('Kaskade mit PV: Z2 und Z3 zählen rückwärts (2.8.0), sonst bleibt die Erzeugung ohne Kennzahl',
  JSON.stringify(C.defaultRegisters('cascade', { device: 'heat_pump', pv: true, tou: 'all' }).feed_house) === '{"one":"2.8.0"}'
  && C.defaultRegisters('cascade', { device: 'heat_pump', pv: true }).gen.one === '2.8.0' && C.defaultRegisters('behind', { device: 'heat_pump', pv: true }).gen.one === ''
  && !('feed_house' in C.defaultRegisters('cascade', { device: 'heat_pump' })));
const tb = C.slotTags('behind', { device: 'ev_charger', pv: true, battery: true });
t('dahinter mit Speicher: Z2 Gerät, Z3 PV, Z4 Speicher (Ladung und Entladung)', tb.dev === 'Z2' && tb.gen === 'Z3' && tb.bat_in === 'Z4' && tb.bat_out === 'Z4', JSON.stringify(tb));
t('Vorbelegung der Zählwerke wie der Server (HT/NT nur am Gerät)', JSON.stringify(C.defaultRegisters('behind', { device: 'heat_pump', tou: 'device' }))
  === JSON.stringify({ main: { one: '1.8.0' }, dev: { ht: '1.8.1', nt: '1.8.2' } }));
t('Kennzahl kurz fürs Schild', C.shortObis('1-0:1.8.1*255') === '1.8.1' && C.shortObis('2.8.0') === '2.8.0' && C.shortObis('') === '');

console.log('Schaltbilder');
const cases = [
  ['single', {}], ['single', { pv: true }], ['single', { pv: true, battery: true, tou: 'all' }],
  ['side_by_side', { device: 'heat_pump' }], ['side_by_side', { device: 'heat_pump', pv: true, tou: 'all' }],
  ['behind', { device: 'ev_charger', tou: 'device' }], ['behind', { device: 'heat_pump', pv: true, battery: true }],
  ['cascade', { device: 'heat_pump', pv: true, tou: 'all' }], ['cascade', { device: 'ev_charger' }],
];
const svgs = cases.map(([c, s]) => [c, s, C.schematic(c, s)]);
t('jedes Bild: role="img" mit Titel „Schaltbild: …“', svgs.every(([c, , html]) => {
  const el = parse(html);
  return el?.getAttribute('role') === 'img' && el.querySelector('title')?.textContent === `Schaltbild: ${i18n.t(`concept.layout.${c}.title`)}`;
}));
const all = svgs.map(x => x[2]).join('');
t('keine festen Farben, keine Bilddateien, jede Form mit .ill-Klasse', !/(fill|stroke|color)\s*[=:]\s*["']?(#|rgb|hsl)/i.test(all) && !/style="|<image|href=/i.test(all)
  && [...all.matchAll(/<(path|rect|circle|ellipse|polyline|text)\b([^>]*)>/g)].every(m => /class="ill-/.test(m[2])));
const casc = parse(svgs[7][2]);
const texts = (el) => [...el.querySelectorAll('text')].map(x => x.textContent);
t('Kaskade: Zähler Z1–Z3, das Gerät als Rest „Z1 − Z2“', ['Z1', 'Z2', 'Z3', 'Z1 − Z2'].every(x => texts(casc).includes(x)), texts(casc).join(' '));
t('Kaskade: Zählwerke unter Z1 (1.8.1, 1.8.2, 2.8.0) und Z2 (1.8.1, 1.8.2)', texts(casc).filter(x => x === '1.8.1').length === 2 && texts(casc).includes('2.8.0'));
t('Kaskade mit PV: Pfeil der Einspeisung zum Netz, Wärmepumpe, Sonne', casc.querySelectorAll('path.ill-accent').length >= 1
  && !!casc.querySelector('.ill-c-waerme') && !!casc.querySelector('.ill-c-pv'));
// Knoten: wo drei Leitungen sich treffen (Zuleitung + innere Abzweige)
const nodes = (html) => parse(html).querySelectorAll('circle.ill-node').length;
// v3.10.0 (#40) — Kaskade mit PV: die Anlage hinter Z2; Knoten am Abzweig Gerät/Z2 und hinter Z2 (Haushalt/PV)
t('Knoten an jedem Abzweig (Kaskade mit PV: vorn Gerät und Z2, hinter Z2 Haushalt und PV)', nodes(svgs[7][2]) === 2, String(nodes(svgs[7][2])));
t('Kaskade mit PV: Einspeisezählwerk 2.8.0 an Z1, Z2 und Z3', texts(casc).filter(x => x === '2.8.0').length === 3, texts(casc).join(' '));
const cx = (label) => Number([...casc.querySelectorAll('text')].find(x => x.textContent === label)?.getAttribute('x'));
t('Kaskade mit PV: Z3 (PV) sitzt hinter Z2, nicht neben ihm', cx('Z3') > cx('Z2') && cx('Z2') > cx('Z1'), `${cx('Z1')} ${cx('Z2')} ${cx('Z3')}`);
t('Kaskade ohne PV: Bild wie bisher (Z2 am Abzweig, kein Einspeisezählwerk)', !texts(parse(svgs[8][2])).includes('2.8.0') && nodes(svgs[8][2]) === 1, String(nodes(svgs[8][2])));
t('Knoten (dahinter mit PV und Speicher: Zuleitung + zwei innere Abzweige)', nodes(svgs[6][2]) === 3, String(nodes(svgs[6][2])));
t('Knoten (nebeneinander: am Netz, an Z1 zu Haushalt und PV)', nodes(svgs[4][2]) === 2, String(nodes(svgs[4][2])));
t('ein Zähler ohne PV: keine Sammelleitung, kein Knoten', nodes(svgs[0][2]) === 0 && !parse(svgs[0][2]).querySelector('path.ill-accent'));
t('Wallbox statt Wärmepumpe', !parse(svgs[5][2]).querySelector('.ill-c-waerme') && !!parse(svgs[3][2]).querySelector('.ill-c-waerme'));
t('Speicher im Bild, wenn gewählt', /class="ill-fill" x="[\d.]+" y="[\d.]+"/.test(svgs[6][2]) && parse(svgs[6][2]).querySelectorAll('text').length > parse(C.schematic('behind', { device: 'heat_pump', pv: true })).querySelectorAll('text').length);
const own = parse(C.schematic('single', { tou: 'all' }, { registers: { main: { ht: '1-0:1.8.1*255', nt: '1.8.2' } }, title: 'Eigenes Bild' }));
t('eigene Anlage: Titel und Zählwerke aus der Vorschau (kurz fürs Schild)', own.querySelector('title')?.textContent === 'Eigenes Bild' && texts(own).includes('1.8.1') && texts(own).includes('1.8.2'));
const css = read('public/css/components.css').replace(/\/\*[\s\S]*?\*\//g, '');
t('neue Klassen haben eine Regel ohne feste Farbe (.ill-node, .ill-small)', ['ill-node', 'ill-small'].every(c => {
  const m = css.match(new RegExp(`\\.ill \\.${c}\\s*\\{([^}]*)\\}`));
  return m && !/#[0-9a-f]{3,8}\b|rgb\(|hsl\(/i.test(m[1]) && /var\(--ill-/.test(m[1]);
}));
const langs = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];
const missing = [];
for (const l of langs) {
  await i18n.initI18n(l);
  for (const c of C.CONCEPTS) {
    const title = parse(C.schematic(c, { device: 'heat_pump', pv: true })).querySelector('title')?.textContent || '';
    if (!title || title.includes('concept.')) missing.push(`${l}:${c}`);
    const text = C.layoutText(c, { device: 'ev_charger', pv: true });
    if (text.includes('{') || text.includes('concept.')) missing.push(`${l}:${c}:text`);
  }
}
await i18n.initI18n('de');
t('Titel und Sätze in allen sieben Sprachen (Gerät eingesetzt)', missing.length === 0, missing.join(', '));

console.log('Vorhandene Zähler (keine Doppelten)');
const slotsCascade = {
  main: { utility: 'strom', role: 'heat_pump', parent: null, registers: { ht: '1.8.1', nt: '1.8.2' } },
  house: { utility: 'strom', role: 'household', parent: 'main', registers: { ht: '1.8.1', nt: '1.8.2' } },
  feed: { utility: 'pv_einspeisung', role: null, parent: null, registers: { one: '2.8.0' } },
  gen: { utility: 'pv_erzeugung', role: null, parent: null, registers: { one: '' } },
};
const fresh = C.suggestAssignments({ main: { utility: 'strom', role: 'household', parent: null, registers: { one: '1.8.0' } },
  dev: { utility: 'strom', role: 'heat_pump', parent: 'main', registers: { one: '1.8.0' } } }, { strom: [{ id: 'm1', name: 'Hauptzähler' }] });
t('Neuinstallation: der Standardzähler wird Z1, das Gerät neu', JSON.stringify(fresh) === JSON.stringify({ main: { meter_id: 'm1' } }), JSON.stringify(fresh));
const tou = C.suggestAssignments(slotsCascade, {
  strom: [{ id: 'a', name: 'Z1 HT', obis: '1.8.1' }, { id: 'b', name: 'Z1 NT' }, { id: 'c', name: 'Haus HT', parent_meter_id: 'a' }, { id: 'd', name: 'Haus NT', parent_meter_id: 'b', obis: '1-0:1.8.2' }],
  pv_einspeisung: [{ id: 'f', name: 'Einspeisung' }], pv_erzeugung: [{ id: 'g', name: 'PV' }, { id: 'x', name: 'Speicher', role: 'battery_charge' }],
});
t('HT/NT je Zählwerk (Kennzahl oder Name), Haushalt dahinter, Einspeisung, Erzeugung ohne den Speicher',
  JSON.stringify(tou) === JSON.stringify({ main: { meter_ids: { ht: 'a', nt: 'b' } }, feed: { meter_id: 'f' }, gen: { meter_id: 'g' }, house: { meter_ids: { ht: 'c', nt: 'd' } } }), JSON.stringify(tou));
// v3.10.0 (#40) — Einspeisung ins Netz und das Zählwerk von Z2 nicht verwechseln
const withFeed2 = C.suggestAssignments({ ...slotsCascade, feed_house: { utility: 'pv_einspeisung', role: null, parent: null, cascade: 'house', registers: { one: '2.8.0' } } }, {
  pv_einspeisung: [{ id: 'f2', name: 'Z2 Einspeisung', cascade_meter_id: 'c' }, { id: 'f', name: 'Einspeisung' }],
});
t('Kaskade: Einspeisung ins Netz ohne Verbindung, das Zählwerk von Z2 mit (v3.10.0)', withFeed2.feed?.meter_id === 'f' && withFeed2.feed_house?.meter_id === 'f2', JSON.stringify(withFeed2));
const onlyGrid = C.suggestAssignments({ feed_house: { utility: 'pv_einspeisung', role: null, parent: null, cascade: 'house', registers: { one: '2.8.0' } } }, { pv_einspeisung: [{ id: 'f', name: 'Einspeisung' }] });
t('… die Einspeisung ins Netz wird nicht das Zählwerk von Z2', JSON.stringify(onlyGrid) === '{}', JSON.stringify(onlyGrid));
const two = C.suggestAssignments({ main: { utility: 'strom', role: 'household', parent: null, registers: { one: '1.8.0' } } }, { strom: [{ id: 'm1', name: 'A' }, { id: 'm2', name: 'B' }] });
t('nicht eindeutig (zwei Zähler): keine Vorauswahl', JSON.stringify(two) === '{}');
const side = C.suggestAssignments({ main: { utility: 'strom', role: 'household', parent: null, registers: { one: '1.8.0' } },
  dev: { utility: 'strom', role: 'heat_pump', parent: null, registers: { one: '1.8.0' } } },
{ strom: [{ id: 'h', name: 'Haushalt' }, { id: 'w', name: 'WP', role: 'heat_pump' }, { id: 'old', name: 'Alt', active: false }] });
t('nebeneinander: Hauszähler und Zähler mit der Rolle des Geräts (inaktive zählen nicht)', side.main?.meter_id === 'h' && side.dev?.meter_id === 'w', JSON.stringify(side));
// v3.14.0 (Onboarding O3, Bruchstelle 18) — HT/NT am Hauptzähler aus der Einrichtung: er wird das Zählwerk HT, statt dass
// zwei neue danebenstehen (und er weiter in jeder Summe zählt)
const touMain = { main: { utility: 'strom', role: 'household', parent: null, registers: { ht: '1.8.1', nt: '1.8.2' } } };
const takeOver = C.suggestAssignments(touMain, { strom: [{ id: 'm1', name: 'Hauptzähler' }] });
t('HT/NT: der einzige Stromzähler ohne Zählwerk wird HT (Bruchstelle 18)', JSON.stringify(takeOver) === JSON.stringify({ main: { meter_ids: { ht: 'm1' } } }), JSON.stringify(takeOver));
const twoPlain = C.suggestAssignments(touMain, { strom: [{ id: 'm1', name: 'A' }, { id: 'm2', name: 'B' }] });
t('HT/NT: zwei Zähler ohne Zählwerk → keine Vorauswahl (nicht eindeutig)', JSON.stringify(twoPlain) === '{}', JSON.stringify(twoPlain));
const otherReg = C.suggestAssignments(touMain, { strom: [{ id: 'm1', name: 'Einspeisung', obis: '2.8.0' }] });
t('HT/NT: ein Zähler mit anderem Zählwerk wird nicht HT', JSON.stringify(otherReg) === '{}', JSON.stringify(otherReg));

const sig = (concept, setup) => C.slotSignature(Object.fromEntries(Object.entries(C.defaultRegisters(concept, setup)).map(([k, r]) => [k,
  { utility: k === 'feed' ? 'pv_einspeisung' : k === 'gen' || k.startsWith('bat_') ? 'pv_erzeugung' : 'strom', role: k === 'dev' ? setup.device : null, parent: concept === 'behind' && k === 'dev' ? 'main' : null, registers: r }])));
t('Kennung der Stellen: auch die Kaskaden-Stelle zählt (v3.10.0)', C.slotSignature({ a: { utility: 'pv_einspeisung', registers: { one: '2.8.0' } } })
  !== C.slotSignature({ a: { utility: 'pv_einspeisung', cascade: 'house', registers: { one: '2.8.0' } } }));
t('Eingaben bleiben nur bei gleichen Stellen (anderes Gerät, HT/NT oder Aufbau: neu vorbelegt)',
  sig('behind', { device: 'heat_pump' }) === sig('behind', { device: 'heat_pump' })
  && sig('behind', { device: 'heat_pump' }) !== sig('behind', { device: 'ev_charger' })
  && sig('behind', { device: 'heat_pump' }) !== sig('behind', { device: 'heat_pump', tou: 'device' })
  && sig('behind', { device: 'heat_pump' }) !== sig('side_by_side', { device: 'heat_pump' }));

console.log('Körper für POST /api/metering-concept');
const body = C.conceptPayload('cascade', { device: 'heat_pump', pv: true, tou: 'all' },
  { main: { name: ' Z1 ', serial: 'TEST-1', obis: { ht: '1.8.1', nt: ' ' } }, feed: { name: 'Einspeisung', serial: '' }, house: { meter_ids: { ht: 'c', nt: '' } } },
  { main: { provider: 'Versorger A', start: '2025-01-01', ct: '30,5', ct_nt: '20' }, house: { provider: '', start: '2025-01-01', ct: '' } });
t('Aufbau, Namen ohne Leerraum, leere Kennzahl fällt weg', body.concept === 'cascade' && body.tou === 'all' && body.pv === true && body.slots.main.name === 'Z1'
  && JSON.stringify(body.slots.main.obis) === '{"ht":"1.8.1"}', JSON.stringify(body.slots.main));
t('Einspeisung ohne eigene Nummer: die von Z1 (Zweirichtungszähler)', body.slots.feed.serial === 'TEST-1');
const body2 = C.conceptPayload('cascade', { device: 'heat_pump', pv: true, tou: 'all' }, { house: { serial: 'TEST-2' }, feed_house: { name: 'Z2 Einspeisung' } }, {});
t('Kaskade (v3.10.0): das Einspeisezählwerk von Z2 bekommt dessen Nummer', body2.slots.feed_house.serial === 'TEST-2', JSON.stringify(body2.slots.feed_house));
const wb2 = C.wizardPayload('cascade', { device: 'heat_pump', pv: true, tou: 'all' }, { house: { meter_ids: { ht: 'h1', nt: 'h2' } }, feed_house: { name: 'Z2 Einspeisung', serial: '' } }, {},
  { strom: [{ id: 'h1', devices: [{ id: 'd', serial: 'TEST-Z2', removed_on: null }] }] });
t('… auch vom vorhandenen Zähler Z2 (erstes Zählwerk)', wb2.slots.feed_house.serial === 'TEST-Z2', JSON.stringify(wb2.slots.feed_house));
t('vorhandener Zähler je Zählwerk, leere Auswahl fällt weg', JSON.stringify(body.slots.house) === '{"meter_ids":{"ht":"c"}}', JSON.stringify(body.slots.house));
t('Preise mit Komma, Vertrag ohne Eintrag fällt weg (später)', body.contracts.main.ct === 30.5 && body.contracts.main.ct_nt === 20 && !('house' in body.contracts), JSON.stringify(body.contracts));

const withInstall = C.conceptPayload('behind', { device: 'heat_pump' }, { dev: { name: 'Wärmepumpe', installed_on: '2025-01-01', initial_counter: '1234,5' } }, {});
t('Einbau und Stand beim Einbau gehen mit (Skeptiker M11), Komma als Dezimalzeichen', withInstall.slots.dev.installed_on === '2025-01-01' && withInstall.slots.dev.initial_counter === 1234.5,
  JSON.stringify(withInstall.slots.dev));
const perReg = C.conceptPayload('behind', { device: 'heat_pump', tou: 'device' }, { dev: { initial_counter: { ht: '500', nt: '300,5', x: '' } } }, {});
t('Stand beim Einbau je Zählwerk (Skeptiker R2-1), leere fallen weg', JSON.stringify(perReg.slots.dev.initial_counter) === '{"ht":500,"nt":300.5}', JSON.stringify(perReg.slots.dev));
t('ohne Einbau kein Feld (der Server nimmt den Vertragsbeginn)', !('installed_on' in C.conceptPayload('single', {}, { main: { name: 'A', installed_on: '', initial_counter: '' } }, {}).slots.main));

console.log('Abrechnungsjahr: Verbrauch = Messung, abgerechnet = Rest (Skeptiker M9)');
const BP = await import(`${JS}/lib/billing-period.js`);
const pr = BP.periodRows({ from: '2025-01-01', months: [{ ym: '2025-01', month: 1, days: 31, kwh: 300, measured_kwh: 500, kwh_cost: 60, cost: 70, advance_eur: 50 },
  { ym: '2025-02', month: 2, days: 28, kwh: 400, measured_kwh: 400, kwh_cost: 80, cost: 90, advance_eur: 50 }] }, [], 'kwh');
t('Periodenzeile: Verbrauch = Messung, abgerechnet = Menge der Verträge, Preis je abgerechneter kWh', pr[0].kwh === 500 && pr[0].billed_kwh === 300
  && Math.abs(pr[0].working_price_ct - 20) < 1e-9 && pr[1].kwh === 400 && pr[1].billed_kwh === undefined, JSON.stringify(pr.map(r => [r.kwh, r.billed_kwh, r.working_price_ct])));

console.log('Rest-Hinweis in den Vertragsansichten (Skeptiker N7)');
const RB = await import(`${JS}/lib/rest-billing.js`);
const ms = [{ id: 'p', name: 'Hauszähler' }, { id: 's', name: 'Wärmepumpe', parent_meter_id: 'p' }, { id: 'b', name: 'Garten', parent_meter_id: 'p' },
  { id: 'g1', name: 'Z1 HT', meter_group_id: 'G' }, { id: 'g2', name: 'Z1 NT', meter_group_id: 'G' }, { id: 'h1', name: 'Haus HT', parent_meter_id: 'g1', meter_group_id: 'H' }];
const cs = [{ meter_id: 's' }, { meter_id: 'b', is_shadow: true }, { meter_group_id: 'H' }];
t('Subzähler mit eigenem Vertrag ziehen ab, ein Angebot nicht', JSON.stringify(RB.deductingSubNames({ meter_id: 'p' }, ms, cs)) === '["Wärmepumpe"]');
t('Gruppenvertrag: Subzähler der Mitglieder mit Gruppenvertrag ihrer Gruppe', JSON.stringify(RB.deductingSubNames({ meter_group_id: 'G' }, ms, cs)) === '["Haus HT"]');
t('Wasser rechnet keinen Rest', RB.deductingSubNames({ meter_id: 'p' }, ms, cs, 'wasser').length === 0);
// v3.10.0 (#40) — Rest je Zählwerk: HT − HT, NT − NT, ein Zählwerk unter null zählt mit 0
const regRest = { measured: 400, rest: 150, submeters: [{ meter_id: 'h1', name: 'Haus HT', kwh: 150 }, { meter_id: 'h2', name: 'Haus NT', kwh: 100 }],
  registers: [{ meter_id: 'g1', name: 'Z1 HT', obis: '1.8.1', measured: 100, deducted: 150, rest: -50, short_kwh: 50 }, { meter_id: 'g2', name: 'Z1 NT', obis: '1.8.2', measured: 300, deducted: 100, rest: 200 }] };
const rf = RB.restFormula(regRest);
t('Rest je Zählwerk: abgerechnet 200 kWh (HT 0, NT 200), nicht 150 in Summe', /^200\s?kWh, je Zählwerk HT 0\s?kWh = 100\s?kWh − 150\s?kWh · NT 200\s?kWh = 300\s?kWh − 100\s?kWh$/.test(rf), rf);
const mr = RB.mergeRestOf([regRest, regRest]);
t('Monate zusammen: je Zählwerk zusammengezählt', mr.registers.length === 2 && mr.registers[0].rest === -100 && mr.registers[0].short_kwh === 100 && mr.registers[1].measured === 600, JSON.stringify(mr.registers));
t('ein Zählwerk: Formel wie bisher', /gemessen/.test(RB.restFormula({ measured: 500, rest: 300, submeters: [{ meter_id: 's', name: 'WP', kwh: 200 }] })));
// v3.12.0 — der Hinweis nennt die abgerechnete Menge: Juni 240, Juli −250 (nicht berechnet), August 248 = 488 kWh
const shortRest = { measured: 882, rest: 238, billed: 488, short_kwh: 250, submeters: [{ meter_id: 's', name: 'Wallbox', kwh: 644 }] };
const sn = RB.restNoteText(shortRest);
t('Rest unter null: vorn die abgerechnete Menge, die Zeile geht auf (488 = 882 − 644 + 250)',
  /^Abgerechnet wird hier nur der Rest: 488\s?kWh = 882\s?kWh gemessen − 644\s?kWh Wallbox \+ 250\s?kWh\./.test(sn), sn);
const months = [{ measured: 150, rest: -250, short_kwh: 250, submeters: [{ meter_id: 's', name: 'Wallbox', kwh: 400 }] },
  { measured: 372, rest: 248, submeters: [{ meter_id: 's', name: 'Wallbox', kwh: 124 }] }];
const mm = RB.mergeRestOf(months);
t('Monate zusammen: abgerechnet 0 + 248, nicht 150 − 400 + 248', mm.billed === 248 && mm.rest === -2 && mm.short_kwh === 250, JSON.stringify(mm));
const regMix = RB.mergeRestOf([{ ...regRest, registers: [{ meter_id: 'g1', name: 'Z1 HT', obis: '1.8.1', measured: 100, deducted: 150, rest: -50, short_kwh: 50 }] },
  { ...regRest, registers: [{ meter_id: 'g1', name: 'Z1 HT', obis: '1.8.1', measured: 200, deducted: 120, rest: 80 }] }]);
t('je Zählwerk: abgerechnet 0 + 80, die Zeile geht auf', regMix.registers[0].billed === 80
  && /HT 80\s?kWh = 300\s?kWh − 270\s?kWh \+ 50\s?kWh/.test(RB.registerFormula(regMix)), RB.registerFormula(regMix));

// v3.15.1 (#153) — Minus im selben Ableseabstand verrechnet: März 3.720 − 930 − 1.830 = 960, Juli 620 − 930 + 310 = 0
const settledMar = { measured: 3720, rest: 2790, billed: 960, settled_kwh: -1830, submeters: [{ meter_id: 'w', name: 'Warmwasser', kwh: 930 }] };
const settledJul = { measured: 620, rest: -310, billed: 0, settled_kwh: 310, submeters: [{ meter_id: 'w', name: 'Warmwasser', kwh: 930 }] };
const st1 = RB.restNoteText(settledMar);
t('verrechnet: die Zeile geht auf (960 = 3.720 − 930 − 1.830), mit dem Satz dazu', /960\s?kWh = 3\.720\s?kWh gemessen − 930\s?kWh Warmwasser − 1\.830\s?kWh\./.test(st1)
  && /1\.830\s?kWh sind mit anderen Tagen zwischen denselben zwei Ablesungen verrechnet/.test(st1) && !/Ablesungen prüfen/.test(st1), st1);
const st2 = RB.restNoteText(RB.mergeRestOf([settledJul, { measured: 3720, rest: 2790, submeters: [{ meter_id: 'w', name: 'Warmwasser', kwh: 930 }] }]));
t('verrechnet zugunsten des Zeitraums: „+ 310 kWh“', /2\.790\s?kWh = 4\.340\s?kWh gemessen − 1\.860\s?kWh Warmwasser \+ 310\s?kWh\./.test(st2) && /310\s?kWh sind mit anderen Tagen/.test(st2), st2);
const st0 = RB.restNoteText(settledJul);
t('auch ein Zeitraum ganz im Sommer geht auf: 0 = 620 − 930 + 310', /: 0\s?kWh = 620\s?kWh gemessen − 930\s?kWh Warmwasser \+ 310\s?kWh\./.test(st0), st0);
const stYear = RB.mergeRestOf([settledMar, settledJul, { measured: 1000, rest: -520, billed: 1000, settled_kwh: 1520, submeters: [{ meter_id: 'w', name: 'Warmwasser', kwh: 1520 }] }]);
const st3 = RB.restNoteText(stYear);
t('gleicht es sich im Zeitraum aus, sagt der Hinweis nichts dazu', Math.abs(stYear.settled_kwh) < 1e-9 && !/verrechnet/.test(st3) && /1\.960\s?kWh = 5\.340\s?kWh gemessen − 3\.380\s?kWh Warmwasser\./.test(st3), st3);
const stReg = RB.registerFormula({ registers: [{ meter_id: 'a', name: 'Zähler A', measured: 3720, deducted: 930, rest: 2790, billed: 960, settled_kwh: -1830 }] });
t('je Zählwerk geht die Zeile auf', /Zähler A 960\s?kWh = 3\.720\s?kWh − 930\s?kWh − 1\.830\s?kWh/.test(stReg), stReg);

console.log('Assistent');
const W = await import(`${JS}/components/concept-wizard.js`);
t('fünf Schritte: Aufbau, Schaltbild, Zähler, Verträge, Zusammenfassung', W.CONCEPT_STEPS.join() === 'setup,layout,meters,contracts,summary');
const pre = W.setupFromHousehold({ active_utilities: ['strom', 'pv_einspeisung'] }, { strom: [{ id: 'a', name: 'WP HT', role: 'heat_pump' }], pv_erzeugung: [{ id: 'b', role: 'battery_charge' }] });
t('Vorbelegung aus dem Haushalt: PV aktiv, Wärmepumpe, Speicher, HT/NT nur am Gerät', pre.pv && pre.device === 'heat_pump' && pre.battery && pre.tou === 'device', JSON.stringify(pre));
const preAll = W.setupFromHousehold({}, { strom: [{ id: 'h', name: 'Haus HT', obis: '1.8.1' }, { id: 'a', name: 'WP HT', role: 'heat_pump' }] });
t('… HT/NT an jedem Bezugszähler, wenn auch der Haushalt Zählwerke HT/NT hat', preAll.tou === 'all', JSON.stringify(preAll));
// Aufbau aus dem Haushalt (Schaufenster: Wärmepumpe hinter dem Hauptzähler → „dahinter“)
const hh = (strom) => C.conceptFromHousehold(C.setupFromHousehold({}, { strom }), { strom });
t('Aufbau aus dem Haushalt: dahinter, Kaskade, nebeneinander, ein Zähler', hh([{ id: 'p', name: 'Haus' }, { id: 'w', name: 'WP', role: 'heat_pump', parent_meter_id: 'p' }]) === 'behind'
  && hh([{ id: 'w', name: 'Vorn', role: 'heat_pump' }, { id: 'h', name: 'Haus', parent_meter_id: 'w' }]) === 'cascade'
  && hh([{ id: 'p', name: 'Haus' }, { id: 'w', name: 'WP', role: 'heat_pump' }]) === 'side_by_side' && hh([{ id: 'p', name: 'Haus' }]) === 'single');
// Eingaben nach der ersten Vorschau und Körper wie im Assistenten (der Demo-Bau rechnet damit vor)
const slots = { main: { utility: 'strom', role: 'household', parent: null, registers: { one: '1.8.0' }, name: 'Hauszähler' },
  feed: { utility: 'pv_einspeisung', role: null, parent: null, registers: { one: '2.8.0' }, name: 'Einspeisung' } };
const input = C.initialInput(slots, { main: { meter_id: 'm1' } });
t('Eingaben: Name aus der Vorschau, vorhandener Zähler, Zählwerke', JSON.stringify(input) === JSON.stringify({
  main: { name: 'Hauszähler', serial: '', meter_id: 'm1', obis: { one: '1.8.0' } }, feed: { name: 'Einspeisung', serial: '', obis: { one: '2.8.0' } } }), JSON.stringify(input));
const wb = C.wizardPayload('single', { pv: true }, input, {}, { strom: [{ id: 'm1', devices: [{ id: 'd', serial: 'TEST-1', removed_on: null }] }] });
t('Körper: die Einspeisung bekommt die Nummer des vorhandenen Z1', wb.slots.feed.serial === 'TEST-1' && wb.slots.main.meter_id === 'm1', JSON.stringify(wb.slots));
const empty = W.setupFromHousehold({ active_utilities: ['strom'] }, { strom: [{ id: 'm', name: 'Hauptzähler' }] });
t('… und ohne Anlage: nichts vorgewählt', !empty.pv && !empty.device && empty.tou === 'none');
// v3.14.0 (Nacharbeit Merge O4+O5) — die Antworten aus „Womit?“ (setup_equipment) belegen vor, statt neu zu fragen;
// die Zähler gehen vor, ein Gerät (Wärmepumpe vor Wallbox), und ist das Messkonzept eingerichtet, sprechen nur die Zähler
{
  const main = { strom: [{ id: 'm', name: 'Hauptzähler' }] };
  const said = W.setupFromHousehold({ active_utilities: ['strom'], setup_equipment: ['heat_pump', 'battery', 'pv'] }, main);
  t('Vorbelegung aus „Womit?“: Wärmepumpe als Gerät, PV, Speicher (ohne Zähler dafür)', said.device === 'heat_pump' && said.pv && said.battery
    && said.tou === 'none', JSON.stringify(said));
  t('… E-Auto ohne Wärmepumpe: Wallbox; mit beiden die Wärmepumpe; Speicher ohne PV bleibt aus (er hängt an der PV)',
    W.setupFromHousehold({ setup_equipment: ['ev'] }, main).device === 'ev_charger'
    && W.setupFromHousehold({ setup_equipment: ['heat_pump', 'ev'] }, main).device === 'heat_pump'
    && !W.setupFromHousehold({ setup_equipment: ['battery'] }, main).battery);
  t('… die Rolle eines Zählers geht vor (Wallbox eingerichtet, Antwort Wärmepumpe)',
    W.setupFromHousehold({ setup_equipment: ['heat_pump'] }, { strom: [{ id: 'm', name: 'Haus' }, { id: 'e', name: 'Wallbox', role: 'ev_charger' }] }).device === 'ev_charger');
  t('… eingerichtet (Zählwerk HT): die Antworten belegen nichts mehr vor, der Schritt sagt nichts dazu',
    !W.setupFromHousehold({ setup_equipment: ['heat_pump', 'battery'] }, { strom: [{ id: 'm', name: 'Haus HT', obis: '1.8.1' }] }).device
    && C.setupAnswers({ setup_equipment: ['heat_pump'] }, { strom: [{ id: 'm', name: 'Haus HT', obis: '1.8.1' }] }).length === 0
    && C.setupAnswers({ setup_equipment: ['pv', 'heat_pump', 'x'] }, main).join() === 'heat_pump,pv');
  t('… der Satz nennt nur, was der Schritt übernimmt: neben der Wärmepumpe kein E-Auto (ein Gerät), Speicher nur mit PV',
    C.setupTakenOver({ setup_equipment: ['heat_pump', 'ev'] }, main).join() === 'heat_pump'
    && C.setupTakenOver({ setup_equipment: ['battery', 'ev'] }, main).join() === 'ev'
    && C.setupTakenOver({ setup_equipment: ['heat_pump', 'battery', 'pv'] }, main).join() === 'heat_pump,battery,pv');
}
const meters = read('public/js/views/meters.js'), settingsView = read('public/js/views/settings.js'), setup = read('public/js/components/setup-wizard.js');
t('angeboten an Strom und PV, nicht an Gas, auch in der öffentlichen Demo (Vorschau vorberechnet)', W.conceptOffered('strom', false) && W.conceptOffered('pv_einspeisung', false)
  && !W.conceptOffered('gas', false) && W.conceptOffered('strom', true));
// v3.14.0 (Onboarding O2) — die Ersteinrichtung bietet das Messkonzept nicht mehr als Weg an (Bruchstelle 19): Es ist ein
// Punkt der Liste „Erste Schritte“; die Regel, wann es empfohlen ist, bleibt im Assistenten (conceptStepFor)
t('Einstiege: Zählerseite und Einstellungen (über conceptOffered); die Ersteinrichtung nicht mehr, nur die Regel',
  (meters.match(/conceptOffered\(u\.key\)/g) || []).length === 2 && /!conceptOffered\(\) \? '' : `<div class="card settings-card" id="concept-card" data-field="concept">/.test(settingsView)
  && !/concept=1/.test(setup) && /export function conceptStepFor/.test(setup));
// v3.14.0 — die UI-Referenz (§12) nennt die Wege zum Assistenten wie der Code: den Punkt „Messkonzept“ der Liste „Erste
// Schritte“ in seiner Gruppe (lib/onboarding-steps.js, Ziel mit concept=1) statt eines Wegs am Ende der Ersteinrichtung
{
  const S = await import(`${JS}/lib/onboarding-steps.js`);
  const strom = [{ key: 'strom', label: 'Strom', reading_kind: 'cumulative', has_contracts: true, accounting_kind: 'consumption', has_advance_payment_contracts: true }];
  const steps = S.deriveSteps({ utilities: strom, active: ['strom'], meters: { strom: [{ id: 's1' }] }, readings: {}, deliveries: {}, contracts: {}, settings: {} }, { level: 'expert' });
  const concept = steps.items.find(i => i.id === 'concept');
  t('Liste „Erste Schritte“: mit Strom der Punkt „Messkonzept“, er öffnet den Assistenten an der Zählerseite von Strom',
    !!concept && /^#\/household\/meters\?/.test(concept.href) && /[?&]art=strom(&|$)/.test(concept.href) && /[?&]concept=1(&|$)/.test(concept.href),
    JSON.stringify(concept ?? null));
  for (const [lang, file, head, old, phrase] of [
    ['de', 'docs/referenz/ansichten.md', '### Assistent „Messkonzept einrichten“', 'als Weg am Ende der Ersteinrichtung',
      (c, g) => `über den Punkt „${c.onboarding.item.concept.title}“ der Liste „${c.help.setup.title}“ (Gruppe ${g})`],
    ['en', 'docs/en/referenz/ansichten.md', '### Assistant “Set up metering concept”', 'as a way at the end of the setup assistant',
      (c, g) => `through the item “${c.onboarding.item.concept.title}” of the “${c.help.setup.title}” list (group ${g})`]]) {
    const doc = read(file).replace(/\*\*/g, '').replace(/\s+/g, ' ');
    const at = doc.indexOf(head);
    const sec = at < 0 ? '' : doc.slice(at, doc.indexOf(' ### ', at + head.length) > 0 ? doc.indexOf(' ### ', at + head.length) : undefined);
    const c = JSON.parse(read(`public/locales/${lang}.json`));
    const want = phrase(c, concept ? c.onboarding.group[concept.group]?.title : '?');
    t(`${lang}: UI-Referenz §12 nennt den Punkt der Liste in seiner Gruppe als Weg, nicht mehr das Ende der Ersteinrichtung`,
      sec.includes(want) && !doc.includes(old), `${want}${doc.includes(old) ? ` | alt: ${old}` : ''}`);
  }
}

console.log('Doku nennt den Assistenten mit den Texten des Katalogs');
for (const [lang, file] of [['de', 'docs/anleitungen/anwendungsfaelle.md'], ['en', 'docs/en/anleitungen/anwendungsfaelle.md']]) {
  const doc = read(file).replace(/\s+/g, ' ');
  const c = JSON.parse(read(`public/locales/${lang}.json`));
  const want = [c.concept.title, c.concept.entry.title, c.concept.setup.deviceHeatPump, c.concept.setup.touAll, c.concept.layout.cascade.title, c.household.utilities.title];
  t(`${lang}: Use-Case H nennt Knopf, Karte, Antworten und Aufbau wie der Assistent`, doc.includes('doc-claim: concept-wizard') && want.every(s => doc.includes(s)),
    want.filter(s => !doc.includes(s)).join(' | '));
}
// v3.9.0 (doku, Runde 3) — der Assistent ist auch in der öffentlichen Demo; die UI-Referenz zitiert
// den Satz der Demo für einen anderen Aufbau und sagt nicht mehr, er fehle dort
for (const [lang, file] of [['de', 'docs/referenz/ansichten.md'], ['en', 'docs/en/referenz/ansichten.md']]) {
  const doc = read(file).replace(/\s+/g, ' ');
  const c = JSON.parse(read(`public/locales/${lang}.json`));
  const missing = lang === 'de' ? /öffentlichen Demo fehlt (sie|er)\b/ : /not part of the public demo/;
  t(`${lang}: UI-Referenz: Assistent auch in der Demo, mit dem Satz der Demo bei anderem Aufbau`,
    W.conceptOffered('strom', true) && doc.includes(c.demo.conceptPresetsOnly) && !missing.test(doc));
  // v3.9.0 (doku, Runde 4) — „Kosten & Verträge“: der Satz am Gruppenvertrag wie im Katalog
  const via = c.contractsOverview.viaGroup.replace('{name}', '…');
  t(`${lang}: UI-Referenz zitiert den Satz am Gruppenvertrag wie der Katalog`, doc.includes(via), via);
}

// v3.14.0 — Wärmepumpe oder E-Auto aus „Womit?“: das Gerät mit eigenem Zähler und Tarif ist ein sichtbarer Vorschlag. Der
// Schritt nennt ihn, markiert die Wahl, und weiter geht es erst, wenn jemand ihn bestätigt oder abwählt (Regel 1: nichts
// ungefragt). Gefragt hatte „Womit?“ nur, womit geheizt wird, nicht nach Tarif oder Zähler.
console.log('Gerät aus „Womit?“: sichtbarer Vorschlag, abwählbar, erst nach Bestätigung');
{
  const tick = (ms = 30) => new Promise(r => setTimeout(r, ms));
  const json = (data) => new Response(JSON.stringify({ success: true, data }), { status: 200, headers: { 'Content-Type': 'application/json' } });
  let settingsData = { active_utilities: ['strom', 'pv_einspeisung', 'pv_erzeugung'], setup_equipment: ['heat_pump', 'battery', 'pv'] };
  let meterData = { strom: [{ id: 'm', name: 'Hauptzähler' }], pv_einspeisung: [{ id: 'f', name: 'Einspeisung' }], pv_erzeugung: [{ id: 'g', name: 'Erzeugung' }] };
  const before = global.fetch;
  global.fetch = async (url) => {
    const u = String(url);
    const m = u.match(/public\/locales\/([a-z]+)\.json/);
    if (m) return new Response(read(`public/locales/${m[1]}.json`), { status: 200 });
    if (/\/api\/settings$/.test(u)) return json(settingsData);
    const mm = u.match(/\/api\/utility\/([a-z_]+)\/meters$/);
    if (mm) return json(meterData[mm[1]] || []);
    if (/\/api\/utilities$/.test(u)) return json([{ key: 'strom', label: 'Strom' }, { key: 'pv_einspeisung', label: 'PV-Einspeisung' }, { key: 'pv_erzeugung', label: 'PV-Erzeugung' }]);
    return json([]);
  };
  const S = await import(`${JS}/state.js`);
  const q = (sel) => document.querySelector(`#modal-root .modal ${sel}`);
  const open = async () => { S.invalidateSettings(); W.openConceptWizard(); for (let i = 0; i < 40 && !q('input[name="cw-device"]'); i++) await tick(); };
  const shut = async () => { q('[data-act="cancel"]')?.click(); await tick(60); };
  const device = () => q('input[name="cw-device"]:checked')?.value;
  const said = (txt) => (txt || '').replace(/\s+/g, ' ').trim();

  await open();
  const box = q('[data-role="cw-suggest"]');
  t('Wärmepumpe aus „Womit?“: Vorschlag sichtbar (Satz und Knöpfe), die Wahl daran markiert', !!box
    && said(box.textContent).includes(i18n.t('concept.setup.deviceHeatPump')) && !!box.querySelector('[data-act="cw-suggest-yes"]')
    && !!box.querySelector('[data-act="cw-suggest-no"]') && !!q('input[name="cw-device"][value="heat_pump"]')?.closest('label')?.querySelector('[data-role="cw-suggested"]'),
    said(box?.textContent));
  t('… ohne Bestätigung geht es nicht weiter (nichts entsteht ungefragt)', q('[data-act="next"]')?.disabled === true);
  t('… der Satz „Vorbelegt aus …“ nennt das Gerät nicht als übernommen', !said(q('[data-role="cw-from-setup"]')?.textContent).includes(i18n.t('setup.heating.heatPump')),
    said(q('[data-role="cw-from-setup"]')?.textContent));
  q('[data-act="cw-suggest-no"]').click(); await tick();
  t('Abgewählt: „Keins“, der Vorschlag weg, weiter frei', device() === '' && !q('[data-role="cw-suggest"]') && q('[data-act="next"]')?.disabled === false, device());
  await shut();
  await open();
  q('[data-act="cw-suggest-yes"]').click(); await tick();
  t('Bestätigt: Wärmepumpe mit eigenem Tarif, der Vorschlag weg, weiter frei', device() === 'heat_pump' && !q('[data-role="cw-suggest"]')
    && q('[data-act="next"]')?.disabled === false, device());
  await shut();
  await open();
  q('input[name="cw-device"][value="ev_charger"]').click(); await tick();
  t('Selbst gewählt (Wallbox statt Wärmepumpe): gilt als Antwort, weiter frei', device() === 'ev_charger' && !q('[data-role="cw-suggest"]')
    && q('[data-act="next"]')?.disabled === false, device());
  await shut();
  settingsData = { ...settingsData, setup_equipment: ['ev'] };
  await open();
  t('E-Auto aus „Womit?“: Wallbox als Vorschlag, ohne Bestätigung kein Weiter', said(q('[data-role="cw-suggest"]')?.textContent).includes(i18n.t('concept.setup.deviceEv'))
    && q('[data-act="next"]')?.disabled === true);
  await shut();
  // ein Zähler mit der Rolle ist eine Tatsache, kein Vorschlag: vorgewählt wie bisher, ohne Rückfrage
  meterData = { ...meterData, strom: [{ id: 'm', name: 'Hauptzähler' }, { id: 'w', name: 'Wärmepumpe', role: 'heat_pump' }] };
  settingsData = { ...settingsData, setup_equipment: ['heat_pump'] };
  await open();
  t('Zähler der Wärmepumpe vorhanden: Gerät vorgewählt, kein Vorschlag, weiter frei', device() === 'heat_pump' && !q('[data-role="cw-suggest"]')
    && q('[data-act="next"]')?.disabled === false, device());
  await shut();
  global.fetch = before;
  // die Anleitung Wärmepumpe und PV nennt den Vorschlag mit den Knöpfen des Katalogs (DE und EN)
  for (const [lang, file] of [['de', 'docs/einstieg/tutorial-waermepumpe-pv.md'], ['en', 'docs/en/einstieg/tutorial-waermepumpe-pv.md']]) {
    const doc = read(file).replace(/\s+/g, ' ');
    const c = JSON.parse(read(`public/locales/${lang}.json`));
    const want = [c.concept.setup.deviceHeatPump, c.concept.setup.suggestYes, c.concept.setup.suggestNo];
    t(`${lang}: Anleitung Wärmepumpe und PV nennt den Vorschlag mit „${c.concept.setup.suggestYes}“ und „${c.concept.setup.suggestNo}“`,
      want.every(s => doc.includes(s)), want.filter(s => !doc.includes(s)).join(' | '));
  }
}

console.log(`\n  metering-concepts: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
