// =====================================================================
// v3.15.0 (co2) — Fernwärme aus Anlagen im EU-ETS 1, ohne Server:
//   - Karte „CO₂-Preis“: bei „Ja“ der Preis für Rechnungen des Jahres mit eigenem ⓘ (co2_price_heat, Jahr der Rechnung),
//     bei einem noch nicht veröffentlichten Preis der Hinweis; bei „Weiß nicht“ die Spanne mit der Bitte nachzusehen;
//     bei Rechnungen ohne CO₂-Betrag, für wie viele kg der Betrag gerechnet ist; eine Gaszeile bleibt, wie sie war.
//   - Vertrag: Auswahl Ja, Nein, Weiß nicht; „Weiß nicht“ wird null.
// v3.15.1 (#151) — Karte „CO₂-Kosten teilen“: der gerechnete Teil und der Hinweis, wenn die Rechnungen nicht zum Zeitraum passen.
// Die Zeilen entsprechen dem, was Co2HeatEts1Test und Co2TwoBillsInAYearTest am Server prüfen.
//
// Aufruf: node tests/co2-ets1.test.mjs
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

const { initI18n, t: tr } = await import(`${JS}/lib/i18n.js`);
const { setBillContext, countryValueHtml } = await import(`${JS}/components/info.js`);
const U = await import(`${JS}/views/utility.js`);
const C = await import(`${JS}/views/contracts.js`);
const T = await import(`${JS}/views/tenancy.js`);
await initI18n('de');
// Länderwerte wie GET /api/countries (DE) sie trägt: je eine Zeile genügt für das ⓘ
const yearRow = (y, v) => ({ valid_from: `${y}-01-01`, valid_to: `${y}-12-31`, value: v, utilities: null, sources: [] });
setBillContext({ code: 'DE', value_sources: {
  co2_price: { unit: 'EUR/t', next_review: null, rows: [yearRow(2025, 55)] },
  co2_price_heat: { unit: 'EUR/t', next_review: null, rows: [yearRow(2026, 73.86)] },
  vat: { unit: '%', next_review: null, rows: [{ valid_from: null, valid_to: null, value: 19, utilities: null, sources: [] }] },
} });

const card = (row, c = { price: { eur_t: 55, assumed: false } }) => { const h = document.createElement('div'); h.innerHTML = U.co2CostCard(row, c, 2025); return h; };
const all = (h) => h.textContent.replace(/\s+/g, ' ');
const base = { utility: 'fernwaerme', kwh: 9999.8, emissions_kg: 2000, cost_eur_net: 147.72, cost_eur_gross: 175.78, ct_per_kwh: 1.758,
  source: 'contract', vat: 0.19, approx: false, coverage_days: 365 };

console.log('Ja: Preis für EU-ETS-1-Wärme');
let h = card({ ...base, price_eur_t: 73.86, heat_ets1: 'yes', ets1_price: { eur_t: 73.86, invoice_year: 2026, assumed: false } });
t('Preis mit zwei Nachkommastellen', /73,86\s*€\/t/.test(all(h)), all(h));
t('ⓘ des Preises für EU-ETS-1-Wärme mit dem Jahr der Rechnung',
  h.querySelector('[data-country-value="co2_price_heat"]')?.dataset.cvYear === '2026' && !h.querySelector('[data-country-value="co2_price"]'));
t('Hinweis mit dem Jahr der Rechnung', all(h).includes(tr('co2cost.ets1.yes', { year: 2026 })));
t('ⓘ: Überschrift nennt das Jahr der Rechnung', h.querySelector('[data-country-value="co2_price_heat"]')?.dataset.infoTerm === tr('countryValue.term.co2PriceHeat'));
{
  const pop = document.createElement('div');
  pop.innerHTML = countryValueHtml('co2_price_heat', { year: 2026 });
  t('ⓘ: Wert mit Cent (73,86 €/t, nicht 74)', /73,86\s*€\/t/.test(pop.textContent), pop.textContent.replace(/\s+/g, ' '));
  pop.innerHTML = countryValueHtml('co2_price', { year: 2025 });
  t('ⓘ: CO₂-Preis ohne Cent wie bisher (55 €/t)', /55\s*€\/t/.test(pop.textContent) && !/55,00/.test(pop.textContent));
}
t('keine Spanne', !h.querySelector('[data-role="co2-ets1-unknown"]'));
h = card({ ...base, price_eur_t: 80.63, heat_ets1: 'yes', ets1_price: { eur_t: 80.63, invoice_year: 2028, assumed: true } }, { price: { eur_t: 65, assumed: true } });
t('noch nicht veröffentlicht: Annahme mit dem Jahr der Rechnung', all(h).includes(tr('co2cost.ets1.assumed', { year: 2028 })));
t('… und nicht der Hinweis zum BEHG-Preis', !all(h).includes(tr('co2cost.priceAssumed')));

console.log('Weiß nicht: Betrag nach BEHG, Spanne');
h = card({ ...base, price_eur_t: 55, cost_eur_net: 110, cost_eur_gross: 130.9, heat_ets1: 'unknown',
  ets1_price: { eur_t: 73.86, invoice_year: 2026, assumed: false }, range_eur_gross: [130.9, 175.78] });
const p = h.querySelector('[data-role="co2-ets1-unknown"]');
t('Spanne unter der Karte', /130,90\s*€/.test(p?.textContent ?? '') && /175,78\s*€/.test(p?.textContent ?? ''), p?.textContent);
t('Frage fett, Bitte nachzusehen', !!p?.querySelector('strong') && /Fernwärmevertrag/.test(p?.textContent ?? ''));
t('ⓘ des BEHG-Preises', !!h.querySelector('[data-country-value="co2_price"]') && !h.querySelector('[data-country-value="co2_price_heat"]'));
t('ohne Annahme kein Hinweis darauf', !(p?.textContent ?? '').includes(tr('co2cost.ets1.assumed', { year: 2026 })));
h = card({ ...base, price_eur_t: 65, heat_ets1: 'unknown', ets1_price: { eur_t: 80.63, invoice_year: 2028, assumed: true }, range_eur_gross: [130.9, 160] });
t('obere Grenze angenommen: genannt', (h.querySelector('[data-role="co2-ets1-unknown"]')?.textContent ?? '').includes(tr('co2cost.ets1.assumed', { year: 2028 })));

console.log('Rechnung ohne CO₂-Betrag');
h = card({ ...base, utility: 'gas', source: 'bill', price_eur_t: 55, emissions_kg: 1900, cost_eur_gross: 124.45, estimated_emissions_kg: 1000 });
t('genannt, für wie viele kg gerechnet ist', all(h).includes(tr('co2cost.estimatedPart', { kg: '1.000' })), all(h));

console.log('Gas ohne neue Felder bleibt, wie es war');
h = card({ ...base, utility: 'gas', source: 'computed', price_eur_t: 55 }, { price: { eur_t: 55, assumed: true } });
t('Preis ohne Nachkommastellen', /55\s*€\/t/.test(all(h)) && !/55,00\s*€\/t/.test(all(h)));
t('Hinweis zum angenommenen Preis wie bisher', all(h).includes(tr('co2cost.priceAssumed')));
t('kein Hinweis zu EU-ETS 1, keine Spanne, kein geschätzter Teil', !all(h).includes('EU-ETS') && !h.querySelector('[data-role="co2-ets1-unknown"]')
  && !all(h).includes(tr('co2cost.estimatedPart', { kg: '0' }).slice(0, 8)));

console.log('Vertrag: Wärme aus einer Anlage im EU-ETS 1');
const form = (value) => { const f = document.createElement('form'); f.innerHTML = C.heatEts1Html(value); return f; };
const sel = (f) => f.elements.namedItem('co2_heat_ets1');
t('ohne Angabe ist „Weiß nicht“ gewählt', sel(form(undefined)).value === 'unknown');
t('drei Werte: weiß nicht, ja, nein', [...sel(form(null)).options].map(o => o.value).join() === 'unknown,yes,no');
t('ab Experte wie der CO₂-Faktor und die Karte', form(null).querySelector('[data-role="fw-ets1"]')?.dataset.minLevel === 'expert');
t('gespeichertes „ja“ ist gewählt', sel(form("yes")).value === 'yes');
t('„Weiß nicht“ wird null', C.heatEts1Value(form('unknown')) === null);
t('„Nein“ bleibt nein', C.heatEts1Value(form('no')) === 'no');

console.log('Mietverhältnis: CO₂-Kosten teilen (#151)');
const split = (r) => { const d = document.createElement('div'); d.innerHTML = T.co2Card({ supported: true, year: 2025, case: 'self_supplied', tenancy_id: 't_1', area_m2: 72,
  days: 365, emissions_kg: 2086, kg_per_m2: 29, stage: 5, landlord_share_pct: 40, landlord_amount_eur: 54.61, checks: [], reductions: [], ...r }, 2025); return d; };
let s = split({});
t('ohne gerechneten Teil und Hinweis keine der beiden Zeilen', !s.querySelector('[data-role="co2-estimated"]') && !s.querySelector('[data-role="co2-checks"]'));
s = split({ estimated_emissions_kg: 961.4 });
t('gerechneter Teil genannt', s.querySelector('[data-role="co2-estimated"]')?.textContent === tr('co2cost.estimatedPart', { kg: '961' }));
s = split({ checks: ['bill_days'], emission_days: 457 });
t('Hinweis nennt beide Zahlen von Tagen', /(?<!\d)457 statt 365 Tage(?!\p{L})/u.test(s.querySelector('[data-role="co2-checks"]')?.textContent ?? ''), all(s));
s = split({ case: 'central', checks: ['stage', 'amount'] });
t('Hinweise der Zentralheizung wie bisher', s.querySelector('[data-role="co2-checks"]')?.innerHTML.split('<br>').length === 2 && !/undefined|\{/.test(all(s)));

console.log(`\n${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
