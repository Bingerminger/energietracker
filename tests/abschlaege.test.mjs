// =====================================================================
// v3.14.0 — Abschläge in der Oberfläche, ohne Server (Felder wie die API, siehe AdvancePlanEndTest):
//   - ein kurzer Abschlagsplan (etwa nach einem Einzug): „Abschlagsplan endet am …“ an der Vertragskarte und an der
//     Saldo-Karte, der nächste Termin danach „(angenommen)“, eine Zeile in „Zu tun“;
//   - genannte Termine ohne Rhythmus (etwa vier im Jahr): der Betrag „je Termin“ statt „/Monat“ bzw. „im Monat“, an
//     der Vertragskarte, in der Übersicht der Verträge und an der Saldo-Karte; monatlich bleibt alles wie bisher.
//
// Aufruf: node tests/abschlaege.test.mjs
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
await initI18n('de');
const strip = (html) => { const d = document.createElement('div'); d.innerHTML = html; return d.textContent.replace(/\s+/g, ' ').trim(); };
const R = await import(`${JS}/lib/advance-rhythm.js`);
const C = await import(`${JS}/views/contracts.js`);
const O = await import(`${JS}/views/contracts-overview.js`);
const U = await import(`${JS}/views/utility.js`);
const D = await import(`${JS}/views/dashboard.js`);
const strom = { key: 'strom', label: 'Strom', unit: 'kWh', consumption_unit: 'kWh', accounting_kind: 'consumption' };

console.log('Betrag je Termin');
t('genannte Termine ohne Rhythmus: „150,00 € je Termin“', R.advanceAmountText(150, 1, 4).replace(/\s/g, ' ') === '150,00 € je Termin', R.advanceAmountText(150, 1, 4));
t('monatlich wie bisher nur der Betrag', R.advanceAmountText(150, 1).replace(/\s/g, ' ') === '150,00 €' && R.advanceAmountText(150, 1, null) === R.advanceAmountText(150, 1));
t('mit Rhythmus wie bisher „alle 3 Monate“', R.advanceAmountText(150, 3, 4).replace(/\s/g, ' ') === '150,00 € alle 3 Monate');
t('isPerDate nur ohne Rhythmus und mit Raten je Jahr', R.isPerDate(1, 4) && !R.isPerDate(2, 6) && !R.isPerDate(1, null) && !R.isPerDate(1, 0));

let txt = strip(C.contractValuesHtml({ values_on: { date: '2026-10-01', working_price_ct: 30, advance_eur: 150, advance_dates_per_year: 4 } }, strom));
t('Vertragskarte: „Abschlag 150,00 € je Termin“, nicht „/Monat“', txt.includes('Abschlag 150,00 € je Termin') && !txt.includes('/Monat'), txt);
txt = strip(C.contractValuesHtml({ values_on: { date: '2026-10-01', working_price_ct: 30, advance_eur: 150 } }, strom));
t('Vertragskarte monatlich wie bisher', txt.includes('Abschlag 150,00 €/Monat'), txt);

const row = { contract_id: 'c1', provider: 'Musterstadt', start: '2026-07-10', is_current: true, current_balance: 0, projected_end_balance: 0, current_advance_amount: 150 };
txt = strip(O.meterBlock(strom, { id: 'm1', name: 'Haus' }, [{ ...row, meter_id: 'm1', current_advance_every_months: 1, current_advance_dates_per_year: 4 }], false));
t('Übersicht: „Abschlag 150,00 € je Termin“ statt „im Monat“', txt.includes('150,00 € je Termin') && !txt.includes('150,00 € im Monat'), txt.slice(0, 300));
txt = strip(O.meterBlock(strom, { id: 'm1', name: 'Haus' }, [{ ...row, meter_id: 'm1' }], false));
t('Übersicht monatlich wie bisher „im Monat“', txt.includes('150,00 € im Monat'), txt.slice(0, 300));
txt = strip(U.balanceCard({ ...row, current_advance_every_months: 1, current_advance_dates_per_year: 4, next_advance_dates: ['2026-11-16'] }, strom));
t('Saldo-Karte: „aktuell: 150,00 € je Termin“', txt.includes('aktuell: 150,00 € je Termin') && !txt.includes('150,00 €/Monat'), txt.slice(0, 400));

console.log('Kurzer Plan: dieselbe Regel wie der Server');
const shared = JSON.parse(readFileSync(resolve(ROOT, 'tests', 'fixtures', 'advance-plans.json'), 'utf8')).cases;
t('mindestens zehn gemeinsame Fälle', shared.length >= 10);
for (const c of shared) t(`shortPlanEvery: ${c.name}`, R.shortPlanEvery(c.dates) === c.every, String(R.shortPlanEvery(c.dates)));
t('Hinweis im Dialog: kurzer Plan „danach im Takt des Plans“', C.dueDatesText(['2026-07-15', '2026-08-15', '2026-09-15']).includes('danach im Takt des Plans'),
  C.dueDatesText(['2026-07-15', '2026-08-15', '2026-09-15']));
t('Hinweis im Dialog: Jahresplan wie bisher „danach jährlich zu denselben Tagen“',
  C.dueDatesText(['2026-05-15', '2026-07-15', '2026-09-15', '2026-11-15', '2027-01-15']).endsWith('danach jährlich zu denselben Tagen'));

// v3.14.0 — Sonderzahlung „mit Auswirkung“: Ihre Zeile erbt alle Termine des Plans. Der Dialog zeigt die Termine an der
// Abschlagszeile; „danach jährlich zu denselben Tagen“ gilt im Jahr danach für alle Termine, auch mit dem neuen Betrag
// (SpecialPaymentPlanDatesTest rechnet dieselben Fälle). Eine Sonderzahlung macht aus einem Jahresplan keinen kurzen.
console.log('Sonderzahlung mit Auswirkung: dieselben Fälle wie der Server');
const special = JSON.parse(readFileSync(resolve(ROOT, 'tests', 'fixtures', 'advance-plans.json'), 'utf8')).special_payments;
t('mindestens vier gemeinsame Fälle mit Sonderzahlung', Array.isArray(special) && special.length >= 4);
for (const c of special) {
  t(`shortPlanEvery der geerbten Zeile: ${c.name}`, R.shortPlanEvery(c.dates) === c.every, String(R.shortPlanEvery(c.dates)));
  const text = C.dueDatesText(c.dates);
  t(`Dialog: ${c.name}`, c.every === null ? text.endsWith('danach jährlich zu denselben Tagen') : text.includes('danach im Takt des Plans'), text);
}

console.log('Kurzer Plan: endet am …');
const v = { date: '2027-03-01', advance_eur: 60, advance_plan_end: '2026-11-15', advance_assumed_from: '2026-12-15' };
let h = document.createElement('div'); h.innerHTML = C.contractValuesHtml({ values_on: v }, strom);
t('Vertragskarte: „Abschlagsplan endet am 15.11.2026: Trag den neuen Plan aus der Rechnung ein.“',
  h.querySelector('[data-role="advance-plan-end"]')?.textContent === 'Abschlagsplan endet am 15.11.2026: Trag den neuen Plan aus der Rechnung ein.',
  h.querySelector('[data-role="advance-plan-end"]')?.textContent);
h.innerHTML = C.contractValuesHtml({ values_on: { date: '2027-03-01', advance_eur: 60 } }, strom);
t('ohne Planende kein Hinweis', !h.querySelector('[data-role="advance-plan-end"]'));
h.innerHTML = U.balanceCard({ ...row, current_advance_amount: 60, current_advance_every_months: 1, next_advance_dates: ['2027-03-15', '2027-04-15'],
  advance_plan_end: '2026-11-15', advance_assumed_from: '2026-12-15' }, strom);
t('Saldo-Karte: nächster Termin „(angenommen)“', h.querySelector('[data-role="next-due"]')?.textContent.trim() === 'nächster Termin: 15.03.2027 (angenommen)',
  h.querySelector('[data-role="next-due"]')?.textContent);
t('Saldo-Karte: Hinweis zum Planende', /Abschlagsplan endet am 15\.11\.2026/.test(h.querySelector('[data-role="advance-plan-end"]')?.textContent || ''));
h.innerHTML = U.balanceCard({ ...row, current_advance_amount: 60, current_advance_every_months: 1, next_advance_dates: ['2026-11-15'],
  advance_plan_end: '2026-11-15', advance_assumed_from: '2026-12-15' }, strom);
t('vor dem Ende: nächster Termin ohne „(angenommen)“', h.querySelector('[data-role="next-due"]')?.textContent.trim() === 'nächster Termin: 15.11.2026',
  h.querySelector('[data-role="next-due"]')?.textContent);

const ev = (extra = {}) => ({ uid: 'advance_plan_end-c1-2026-11-15', kind: 'advance_plan_end', date: '2026-11-15',
  title: 'Strom: Abschlagsplan endet am 15.11.2026 (Musterstadt)', title_key: 'calendar.event.advancePlanEnd', params: {},
  severity: 'due', due_now: true, href: '#/utility/strom/contracts', can_mark_done: false, done: null, occurrence: 'advance_plan_end-c1-2026-11-15@2026-11-15',
  ref: { utility: 'strom', meter_id: 'm1', contract_id: 'c1', plan_end: '2026-11-15', assumed_from: '2026-12-15' }, ...extra });
const it = D.buildTodo([ev()], []).find(x => x.ev?.kind === 'advance_plan_end');
t('„Zu tun“: Titel, Satz darunter, Sprung zu den Verträgen',
  !!it && it.text === 'Strom: Abschlagsplan endet am 15.11.2026 (Musterstadt)' && it.href === '#/utility/strom/contracts'
  && it.sub === 'Trag den neuen Plan aus der Rechnung ein. Bis dahin nimmt die App die Abschläge im Takt des alten Plans an.', JSON.stringify(it));
t('„Zu tun“: vor dem Ende keine Zeile', !D.buildTodo([ev({ due_now: false, severity: 'upcoming' })], []).some(x => x.ev?.kind === 'advance_plan_end'));

// v3.14.0 (Korrektur vor dem Release) — Zähler mit Verbrauch je Zeitraum: Monatszeilen gibt es nur für Monate mit Zeitraum.
// Von Hand (erfunden): Fernwärme, Vertrag ab 01.02.2026, Abschlag 80 €; Zeiträume März, April, Mai, Juli, August (Juni fehlt).
// Die Monatszeilen zählen 5 × 80 € = 400 €; gezahlt sind ab dem ersten Zeitraum 6 × 80 € = 480 € (die Karte zählt den Juni mit).
// Die Kachel „Abschläge … bis …“ nennt im laufenden Jahr Beginn und Betrag der Karte; der Saldo steht dann nur auf der Karte.
console.log('Kachel „Abschläge“ eines Zählers mit Verbrauch je Zeitraum');
const fw = { is_current: true, balance_from: '2026-03-01', balance_measured: { from: '2026-03-01', until: '2026-09-01', cost: 512.4, advance: 480.0, balance: 32.4 } };
const tile = (o) => U.periodAdvanceTile(fw, { isPeriod: true, billing: false, partialYear: true, until: '2026-09-01', ...o });
t('laufendes Jahr: Beginn und Abschläge der Karte (480 €, nicht 400 €)', JSON.stringify(tile({})) === JSON.stringify({ from: '2026-03-01', advance: 480 }), JSON.stringify(tile({})));
t('Zähler mit Ständen: wie bisher (Monatszeilen ohne Lücke)', tile({ isPeriod: false }) === null);
t('ein früheres Jahr: wie bisher', tile({ partialYear: false }) === null);
t('Abrechnungsjahr: die Periode des Servers', tile({ billing: true }) === null);
t('Karte endet an einem anderen Tag: wie bisher', tile({ until: '2026-08-01' }) === null);
// Vertrag seit 01.02.2025, Karte seit dem ersten Zeitraum 01.03.2025: 18 Abschläge = 1.440 € über den Jahreswechsel, nicht die Kachel 2026
t('Karte seit einem früheren Jahr: wie bisher (nicht 1.440 € in der Kachel 2026)', U.periodAdvanceTile({ ...fw, balance_measured: { ...fw.balance_measured, from: '2025-03-01', advance: 1440 } },
  { isPeriod: true, billing: false, partialYear: true, until: '2026-09-01' }) === null);
t('ohne gemessenen Saldo: wie bisher',U.periodAdvanceTile({ ...fw, balance_measured: null }, { isPeriod: true, billing: false, partialYear: true, until: '2026-09-01' }) === null);

console.log(`\nabschlaege.test: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
