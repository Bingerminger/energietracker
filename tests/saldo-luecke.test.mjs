// =====================================================================
// v3.14.0 (Paket Z, W2-12) — Saldo-Karte mit geschätzten Lücken zwischen Zeiträumen, ohne Server: die Zeilen des
// Vertragsstatus aus tests/fixtures/period-gap-card.json (EstimatedGapsTest prüft, dass der Server sie so rechnet).
//   - ein eigener Satz nennt jede Lücke mit Betrag und Tagen, direkt unter der Zeile „Seit …“;
//   - die Zeile „Seit …“ rechnet ohne die Lücken: gemessener Saldo + Zeile „Seit …“ + Lücken = Saldo heute;
//   - reicht das Gemessene bis heute, steht die Zeile trotzdem (sonst fehlte die Lücke auf der Karte);
//   - ohne Lücke (oder von einem Server ohne das Feld) bleibt die Karte, wie sie war.
//
// Aufruf: node tests/saldo-luecke.test.mjs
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
const { fmt } = await import(`${JS}/lib/format.js`);
const U = await import(`${JS}/views/utility.js`);
const FX = JSON.parse(readFileSync(resolve(ROOT, 'tests', 'fixtures', 'period-gap-card.json'), 'utf8'));
const card = (row) => { const h = document.createElement('div'); h.innerHTML = U.balanceCard(row, FX.utility); return h; };
const txt = (h, sel) => h.querySelector(sel)?.textContent.replace(/\s+/g, ' ').trim() ?? '';
const { april, two, today, none } = FX.cases;

await initI18n('de');
console.log('Lücke im April (20.11.2026)');
let h = card(april.row);
// −0,40 (gemessen) + 20,90 − 30,00 (Zeile „Seit …“) + 33,00 (Lücke) = 23,50 € = Saldo heute (Handrechnung in EstimatedGapsTest)
t('große Zahl: Saldo am Tag der letzten Ablesung, gemessen', txt(h, '[data-role="balance-current-label"]').startsWith('Saldo am 01.11.2026')
  && txt(h, '[data-role="balance-current"]') === '0,40 €', txt(h, '[data-role="balance-current"]'));
t('Zeile „Seit …“ ohne die Lücke (20,90 € statt 53,90 €)', txt(h, '[data-role="balance-estimate-today"]')
  === 'Bis heute geschätzt: 23,50 € zu wenig gezahlt. Seit der Ablesung am 01.11.2026 kamen dazu: Verbrauch 20,90 € (geschätzt) und Grundpreis 0,00 €, dagegen Abschläge 30,00 €.',
  txt(h, '[data-role="balance-estimate-today"]'));
t('eigener Satz zur Lücke', txt(h, '[data-role="balance-gaps"]') === 'Darin geschätzt: 33,00 € für 01.04.2026 bis 30.04.2026, für diese Tage fehlt ein Zeitraum.',
  txt(h, '[data-role="balance-gaps"]'));
t('der Satz steht direkt unter der Zeile „Seit …“', h.querySelector('[data-role="balance-estimate-today"]')?.nextElementSibling?.dataset.role === 'balance-gaps');
t('ein Satz, ein Absatz', h.querySelectorAll('[data-role="balance-gaps"]').length === 1);

console.log('Zwei Lücken (21.11.2026)');
h = card(two.row);
// −15,40 + 23,50 − 30,00 + 35,25 + 35,25 = 48,60 €
t('beide Lücken in einem Satz, Mehrzahl', txt(h, '[data-role="balance-gaps"]')
  === 'Darin geschätzt: 35,25 € für 01.04.2026 bis 30.04.2026 und 35,25 € für 01.06.2026 bis 30.06.2026, für diese Tage fehlen Zeiträume.',
  txt(h, '[data-role="balance-gaps"]'));
t('Zeile „Seit …“ ohne beide Lücken (23,50 € statt 94,00 €)', txt(h, '[data-role="balance-estimate-today"]').includes('Verbrauch 23,50 € (geschätzt)')
  && txt(h, '[data-role="balance-estimate-today"]').startsWith('Bis heute geschätzt: 48,60 € zu wenig gezahlt.'), txt(h, '[data-role="balance-estimate-today"]'));

console.log('Gemessen bis heute (01.11.2026)');
h = card(today.row);
// −0,40 + 0,00 − 30,00 + 33,00 = 2,60 €: ohne die Zeile stünde nur „0,40 € Guthaben“ da, der Saldo heute ist eine Nachzahlung
t('Zeile „Seit …“ steht trotzdem (Abschlag November, keine geschätzten Tage danach)', txt(h, '[data-role="balance-estimate-today"]')
  === 'Bis heute geschätzt: 2,60 € zu wenig gezahlt. Seit der Ablesung am 01.11.2026 kamen dazu: Verbrauch 0,00 € (geschätzt) und Grundpreis 0,00 €, dagegen Abschläge 30,00 €.',
  txt(h, '[data-role="balance-estimate-today"]'));
t('Spalte „Saldo am …“ und der Satz zur Lücke', txt(h, '[data-role="balance-current-label"]').startsWith('Saldo am 01.11.2026')
  && txt(h, '[data-role="balance-gaps"]').startsWith('Darin geschätzt: 33,00 €'), txt(h, '[data-role="balance-current-label"]'));

console.log('Ohne Lücke');
h = card(none.row);
t('kein Satz, Zeile „Seit …“ mit der ganzen Schätzung wie bisher', !h.querySelector('[data-role="balance-gaps"]')
  && txt(h, '[data-role="balance-estimate-today"]').includes(`Verbrauch ${fmt.eur(none.row.estimated_cost_to_date).replace(/\s+/g, ' ')} (geschätzt)`),
  txt(h, '[data-role="balance-estimate-today"]'));
// Rundung: Die Zeile zieht die Lücken ab; auch wenn dabei ein Rest unter einem Cent bleibt, steht nie „−0,00 €“ da
// (erfundene Beträge: 0,30 € geschätzt, davon zwei Lücken mit 0,10 € und 0,20 €)
h = card({ ...april.row, estimated_cost_to_date: 0.3, estimated_gaps: [{ ...april.row.estimated_gaps[0], energy_cost: 0.1 },
  { ...april.row.estimated_gaps[0], from: '2026-06-01', until: '2026-06-30', energy_cost: 0.2 }] });
t('Rest unter einem Cent: „Verbrauch 0,00 €“, nie „−0,00 €“', txt(h, '[data-role="balance-estimate-today"]').includes('Verbrauch 0,00 € (geschätzt)'),
  txt(h, '[data-role="balance-estimate-today"]'));
// Ohne gemessenen Tag (große Zahl „Saldo heute (geschätzt)“) und bei der Einspeisung (große Zahl der Anspruch bis heute) steckt
// die Lücke in der großen Zahl: der Satz steht, eine Zeile „Seit …“ gibt es dort nicht (erfundene Zeilen aus dem April-Fall)
h = card({ ...april.row, balance_measured: null });
t('ohne gemessenen Tag: Satz unter „Saldo heute (geschätzt)“, keine Zeile „Seit …“', txt(h, '[data-role="balance-current-label"]').startsWith('Saldo heute (geschätzt)')
  && !h.querySelector('[data-role="balance-estimate-today"]') && txt(h, '[data-role="balance-gaps"]').startsWith('Darin geschätzt: 33,00 €'),
  `${txt(h, '[data-role="balance-current-label"]')} | ${txt(h, '[data-role="balance-gaps"]')}`);
{
  const hf = document.createElement('div');
  hf.innerHTML = U.balanceCard(april.row, { key: 'pv_einspeisung', accounting_kind: 'feed_in', consumption_unit: 'kWh' });
  t('Einspeisung: Satz unter dem Anspruch, keine Zeile „Seit …“', !hf.querySelector('[data-role="balance-estimate-today"]')
    && txt(hf, '[data-role="balance-gaps"]').startsWith('Darin geschätzt: 33,00 €') && txt(hf, '[data-role="balance-current"]') === '23,50 €',
    `${txt(hf, '[data-role="balance-current"]')} | ${txt(hf, '[data-role="balance-gaps"]')}`);
}
const { estimated_gaps: _gone, ...older } = april.row;
h = card(older);
t('Server ohne das Feld: Karte wie bisher (Lücke in „Seit …“)', !h.querySelector('[data-role="balance-gaps"]')
  && txt(h, '[data-role="balance-estimate-today"]').includes('Verbrauch 53,90 € (geschätzt)'), txt(h, '[data-role="balance-estimate-today"]'));

console.log('Sprachen');
await initI18n('en');
h = card(april.row);
t('en: der Satz', txt(h, '[data-role="balance-gaps"]') === 'Included as an estimate: €33.00 for 01/04/2026 to 30/04/2026, because no period covers these days.',
  txt(h, '[data-role="balance-gaps"]'));
for (const lang of ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl']) {
  await initI18n(lang);
  const s = txt(card(two.row), '[data-role="balance-gaps"]');
  t(`${lang}: beide Lücken, kein Platzhalter übrig`, !/[{}]/.test(s) && (s.match(/35[.,]25/g) || []).length === 2 && s.length > 60, s);
}

console.log(`\n${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
