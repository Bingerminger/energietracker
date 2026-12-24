// =====================================================================
// v3.15.0 (GitHub #88, E86) — Verträge mit Preisen je Monat, ohne Server: was die Oberfläche zu einem Monat ohne eigenen Preis
// sagt. Die Felder rechnet der Server (MonthlyPriceContractTest).
//   - vergangener Monat: „Preis von … übernommen“, am Saldo die Bitte um den Import;
//   - laufender Monat: „vorläufig …“, kein Warnton, keine Bitte (sein Preis steht meist erst danach fest);
//   - künftiger Monat: „angenommen: …“, gezählt;
//   - feste Preise und Monate mit eigenem Preis: nichts.
//
// Aufruf: node tests/monatspreise.test.mjs
// =====================================================================
import { createRequire } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { dirname, resolve } from 'node:path';
import { readFileSync } from 'node:fs';

const __dir = dirname(fileURLToPath(import.meta.url));
const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(__dir, '..');
const JS = pathToFileURL(resolve(ROOT, 'public', 'js')).href;

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}`); }
  else { fail++; console.log(`  ✗ ${name}${info ? ` — ${info}` : ''}`); }
};
const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><main id="view"></main></body></html>', { url: 'http://127.0.0.1/' });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'localStorage']) {
  try { global[k] = dom.window[k]; } catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}
global.fetch = async (url) => {
  const m = String(url).match(/public\/locales\/([a-z]+)\.json$/);
  if (m) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
  return new Response(JSON.stringify({ success: true, data: [] }), { status: 200, headers: { 'Content-Type': 'application/json' } });
};

const { initI18n } = await import(`${JS}/lib/i18n.js`);
const S = await import(`${JS}/lib/semantics.js`);
const U = await import(`${JS}/views/utility.js`);
const FX = JSON.parse(readFileSync(resolve(ROOT, 'tests', 'fixtures', 'price-missing-days-card.json'), 'utf8'));
const html = (s) => { const h = document.createElement('div'); h.innerHTML = s; return h; };
const txt = (h, sel) => h.querySelector(sel)?.textContent.replace(/\s+/g, ' ').trim() ?? '';

await initI18n('de');
const month = (ym, extra = {}) => ({ ym, year: Number(ym.slice(0, 4)), month: Number(ym.slice(5)), days: 30, kwh: 300, kwh_per_day: 10, cost: 160, cost_measured: 160,
  working_price_ct: 50, advance_eur: 100, advance_measured_eur: 100, monthly_balance: 60, cumulative_balance: 60, co2_kg: 0, contract_id: 'c1', ...extra });
const power = { ...FX.utility, key: 'strom', consumption_unit: 'kWh', unit: 'kWh' };

console.log('Monatstabelle');
const table = html(U.monthlyTable([month('2025-05'), month('2025-06', { price_carried: { from: '2025-05' } }), month('2025-07', { price_carried: { from: '2025-05', running: true } })], power, true));
const notes = [...table.querySelectorAll('[data-role="monthly-price"]')].map(e => e.textContent);
t('zwei Monate nennen die Herkunft, der Monat mit eigenem Preis nicht', notes.length === 2, JSON.stringify(notes));
t('vergangener Monat: „Preis von Mai 2025 übernommen“', notes[0] === 'Preis von Mai 2025 übernommen', notes[0]);
t('laufender Monat: vorläufig, kein „übernommen“', notes[1] === 'vorläufig mit dem Preis von Mai 2025', notes[1]);
t('ruhig: keine Warnfarbe, kein „Preis fehlt“', !table.querySelector('.infobox--achtung, .ton-fehler') && !/Preis fehlt/.test(table.textContent));

console.log('Prognosemonat');
t('„angenommen: Preis von Aug. 2024“', S.monthlyPriceText({ price_assumed: { from: '2024-08', same_month: true } }) === 'angenommen: Preis von Aug. 2024',
  S.monthlyPriceText({ price_assumed: { from: '2024-08', same_month: true } }));
t('eigener Preis: nichts', S.monthlyPriceText(month('2025-05')) === '' && S.monthlyPriceHtml(month('2025-05')) === '' && S.monthlyPriceText(null) === '');

console.log('Saldo-Karte');
const pm = { carried: [{ ym: '2025-03', from: '2025-02' }, { ym: '2025-06', from: '2025-05' }, { ym: '2025-07', from: '2025-05', running: true }],
  assumed: [{ ym: '2025-08', from: '2024-08', same_month: true }, { ym: '2025-09', from: '2024-09', same_month: true }] };
const card = html(U.balanceCard({ ...FX.cases.plain, price_months: pm }, power));
t('vergangene Monate mit der Bitte um den Import, ohne den laufenden', /^Für März 2025 und Juni 2025 sind keine Monatspreise eingetragen\..*„Monatspreise importieren“/.test(txt(card, '[data-role="balance-price-carried"]')),
  txt(card, '[data-role="balance-price-carried"]'));
t('der laufende Monat als Normalfall', txt(card, '[data-role="balance-price-running"]') === 'Der Preis für Juli 2025 steht meist erst nach dem Monat fest. Bis dahin gilt der von Mai 2025.',
  txt(card, '[data-role="balance-price-running"]'));
t('künftige Monate gezählt', /^2 künftige Monate rechnen mit angenommenen Preisen/.test(txt(card, '[data-role="balance-price-assumed"]')), txt(card, '[data-role="balance-price-assumed"]'));
const soon = html(U.balanceCard({ ...FX.cases.plain, price_months: { carried: [pm.carried[2]] } }, power));
t('nur der laufende Monat ohne Preis: keine Bitte um den Import', !soon.querySelector('[data-role="balance-price-carried"]') && !!soon.querySelector('[data-role="balance-price-running"]'));
t('feste Preise: kein Satz', !html(U.balanceCard(FX.cases.plain, power)).querySelector('[data-role^="balance-price-"]'));

// v3.15.0 (b4c, #88) — auch Rechnungsprüfung und Übersicht nennen die Herkunft (Felder: MonthlyPriceOriginTest)
{
  const B = await import(`${JS}/views/bill-check.js`);
  const D = await import(`${JS}/views/dashboard.js`);
  const row = { from: '2025-01-01', to: '2025-07-01', to_inclusive: '2025-06-30', days: 181, reason: 'reading', kwh: 1810, ct_per_kwh: 35, energy_cost: 633, fixed_cost: 60 };
  const bill = (pm) => html(B.renderBillCheck({ rows: [row], totals: { days: 181, kwh: 1810, energy_cost: 633, fixed_cost: 60, total: 693, gaps: 0, ...(pm ? { price_months: pm } : {}) } }, { key: 'strom' }));
  const withPm = bill({ carried: [{ ym: '2025-03', from: '2025-02' }, { ym: '2025-07', from: '2025-05', running: true }] });
  t('Rechnung prüfen: vergangener Monat mit der Bitte um den Import', /^Für März 2025 ist kein Monatspreis eingetragen\..*„Monatspreise importieren“/.test(txt(withPm, '[data-role="bill-price-carried"]')),
    txt(withPm, '[data-role="bill-price-carried"]'));
  t('Rechnung prüfen: laufender Monat vorläufig, ohne Bitte', /^Der Preis für Juli 2025 steht meist erst nach dem Monat fest\. Bis dahin gilt der von Mai 2025\.$/
    .test(txt(withPm, '[data-role="bill-price-running"]')), txt(withPm, '[data-role="bill-price-running"]'));
  t('Rechnung prüfen: ohne Feld kein Satz', !bill(null).querySelector('[data-role^="bill-price-"]'));

  const u = { key: 'strom' };
  const tile = html(D.tileMonthlyPriceHtml(u, [{ ym: '2025-02' }, { ym: '2025-03', price_carried: { from: '2025-02' } },
    { ym: '2025-06', price_carried: { from: '2025-05' } }, { ym: '2025-07', price_carried: { from: '2025-05', running: true } }], null));
  t('Kachel: zwei vergangene Monate als Weg zum Vertrag', txt(tile, '[data-role="tile-price-carried"]') === 'Preis für 2 Monate übernommen'
    && tile.querySelector('[data-role="tile-price-carried"]')?.getAttribute('href') === '#/utility/strom/contracts', tile.innerHTML);
  t('Kachel: der laufende ruhig', /^Juli 2025 vorläufig mit dem Preis von Mai 2025$/.test(txt(tile, '[data-role="tile-price-running"]')), txt(tile, '[data-role="tile-price-running"]'));
  const period = html(D.tileMonthlyPriceHtml(u, [], { price_carried_months: [{ ym: '2025-03', from: '2025-02' }] }));
  t('Kachel im Abrechnungsjahr: aus der Periode', txt(period, '[data-role="tile-price-carried"]') === 'Preis für 1 Monat übernommen');
  t('Kachel ohne Kennzeichen: nichts', D.tileMonthlyPriceHtml(u, [{ ym: '2025-02' }], null) === '');
  const subs = D.monthlyPriceSubs({ carried: [{ ym: '2025-03', from: '2025-02' }, { ym: '2025-07', from: '2025-05', running: true }], assumed: [{ ym: '2025-08' }, { ym: '2025-09' }] });
  t('Einsteiger: übernommen und angenommen, der laufende ungenannt', subs.length === 2 && /Preis für 1 Monat übernommen/.test(subs[0]) && /2 Monate mit angenommenem Preis/.test(subs[1]), subs.join(' | '));
  t('Einsteiger ohne Kennzeichen: nichts', D.monthlyPriceSubs(undefined).length === 0);

  // an den Aufrufstellen: Kachel der Art (zwölf Monate) und Antwort „Reicht mein Abschlag?“
  const util = { key: 'strom', label: 'Strom', icon: '⚡', accounting_kind: 'consumption', consumption_unit: 'kWh', reading_kind: 'counter' };
  const months = ['2025-03', '2025-04', '2025-05', '2025-06'].map(ym => ({ ym, kwh: 300, cost: 90, days: 30, contract_id: 'c1',
    ...(ym === '2025-03' ? { price_carried: { from: '2025-02' } } : {}) }));
  const artTile = html(D.artTileHtml({ utility: util, consumption: { monthly_total: months, meters: [] } }));
  t('Kachel der Art nennt den übernommenen Preis', txt(artTile, '[data-role="tile-price-carried"]') === 'Preis für 1 Monat übernommen', artTile.textContent.replace(/\s+/g, ' ').slice(0, 200));
  const byKey = new Map([['strom', util]]);
  const ul = html(D.beginnerMoneyLines([{ utility: 'strom', name: 'Haushalt', contract: { projected_end_balance: -80, period_last_day: '2025-12-31',
    price_months: { carried: [{ ym: '2025-03', from: '2025-02' }], assumed: [{ ym: '2025-08' }, { ym: '2025-09' }] } } }], byKey).join(''));
  t('Antwort „Reicht mein Abschlag?“ nennt übernommene und angenommene Monate', txt(ul, '[data-role="money-price-carried"]') === 'Preis für 1 Monat übernommen'
    && txt(ul, '[data-role="money-price-assumed"]') === '2 Monate mit angenommenem Preis', ul.textContent.replace(/\s+/g, ' '));
}

console.log(`  monatspreise: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
