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

// v3.15.1 (#139) — ein einzelner Termin mit Rhythmus ist der erste, nicht der einzige im Jahr (InboxSingleDueDateTest)
const single = JSON.parse(readFileSync(resolve(ROOT, 'tests', 'fixtures', 'advance-plans.json'), 'utf8')).single_dates;
t('gemeinsame Fälle mit einem Termin, mit und ohne Rhythmus', single.some(c => c.goes_on) && single.some(c => !c.goes_on));
for (const c of single) {
  const text = C.dueDatesText([c.date], c.every_months);
  t(`ein Termin: ${c.name}`, c.goes_on ? text.includes('danach im Takt des Plans') : text.endsWith('danach jährlich zu denselben Tagen'), text);
}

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

// v3.15.0 (E33, B-07) — die übrigen Fälle: frühere Jahre und eine Karte seit dem Vorjahr. Der Server nennt die Abschläge der Monate
// ohne Zeitraum zwischen zwei Zeiträumen (`plan_advances`, PeriodPlanAdvancesTest rechnet sie nach); die Kachel zählt die ihres Jahres
// mit und nennt statt des Saldos einen Satz (die Kosten dieser Monate kennt sie nicht).
console.log('Kachel „Abschläge“: Monate ohne Zeitraum aus dem Plan (v3.15.0, E33)');
const { tp: tpDe } = await import(`${JS}/lib/i18n.js`);
const plan = [{ ym: '2025-11', advance_eur: 80 }, { ym: '2025-12', advance_eur: 80 }, { ym: '2026-06', advance_eur: 80 }];
const pp = (o) => U.periodPlanAdvances(plan, { isPeriod: true, billing: false, year: 2026, cardTile: null, partialYear: true, cardFrom: '2025-03-01', ...o });
t('Karte seit dem Vorjahr: der Juni zählt mit, der Saldo steht auf der Karte', JSON.stringify(pp({})) === JSON.stringify({ advance: 80, months: 1, onCard: true }), JSON.stringify(pp({})));
t('früheres Jahr: November und Dezember 2025, Satz statt Saldo', JSON.stringify(pp({ year: 2025, partialYear: false })) === JSON.stringify({ advance: 160, months: 2, onCard: false }));
t('die Kachel nennt schon die Abschläge der Karte (laufendes Jahr, Karte seit diesem Jahr): nichts dazu', pp({ cardTile: { from: '2026-03-01', advance: 480 } }) === null);
t('Zähler mit Ständen, Abrechnungsjahr, ohne Feld, ohne solchen Monat im Jahr: wie bisher', pp({ isPeriod: false }) === null && pp({ billing: true }) === null
  && U.periodPlanAdvances(undefined, { isPeriod: true, billing: false, year: 2026 }) === null && pp({ year: 2024 }) === null && U.periodPlanAdvances([], { isPeriod: true, year: 2026 }) === null);
t('laufendes Jahr, Karte erst seit diesem Jahr oder ohne Karte: Satz statt Saldo', pp({ cardFrom: '2026-07-01' })?.onCard === false && pp({ cardFrom: null })?.onCard === false);
t('Satz: „Saldo: Für 1 Monat …“ und „… 3 Monate fehlt der Verbrauch.“', tpDe('utility.kpi.balanceMonthsMissing', 1) === 'Saldo: Für 1 Monat fehlt der Verbrauch.'
  && tpDe('utility.kpi.balanceMonthsMissing', 3) === 'Saldo: Für 3 Monate fehlt der Verbrauch.');
// Nachtrag (E60): der Server zählt bis heute; im laufenden Jahr endet die Kachel am Tag nach dem letzten Zeitraum, dann nur Monate davor
const late = [{ ym: '2026-06', advance_eur: 80 }, { ym: '2026-09', advance_eur: 80 }, { ym: '2026-10', advance_eur: 80 }];
t('laufendes Jahr: nur Monate vor dem Ende der Kachel (Juni, nicht September und Oktober)',
  U.periodPlanAdvances(late, { isPeriod: true, billing: false, year: 2026, cardTile: null, partialYear: true, cardFrom: '2025-03-01', until: '2026-09-01' })?.months === 1
  && U.periodPlanAdvances(late, { isPeriod: true, billing: false, year: 2026, cardTile: null, partialYear: false, cardFrom: '2025-03-01', until: '2026-12-31' })?.months === 3);
t('Jahresknöpfe aus dem Plan, auch für ein Jahr ganz ohne Zeitraum', JSON.stringify(U.planYears(plan)) === JSON.stringify([2025, 2026])
  && JSON.stringify(U.planYears(undefined)) === '[]' && JSON.stringify(U.planYears([{ ym: 'x' }])) === '[]');
const usrc = readFileSync(resolve(ROOT, 'public', 'js', 'views', 'utility.js'), 'utf8');
t('Jahr ohne Zeitraum: Knopf aus dem Plan, Kachel „Abschläge“ trotz fehlender Monatszeile, Verbrauch und Kosten „—“',
  usrc.includes('...(isPeriod ? planYears(consumptionData.plan_advances) : []),')
  && usrc.includes('const hasContract = monthlyYear.some(m => m.contract_id) || planOnly;')
  && /\$\{planOnly\s*\/\/[^\n]*\n\s*\? `<div class="kpi__value" data-role="kpi-cost" data-plan-only>/.test(usrc));
t('Kachel: Abschläge der Karte, sonst Monatszeilen plus Plan; Satz statt Saldo', usrc.includes('const tileAdvance = periodTile ? periodTile.advance : planTile ? Math.round((totAdv + planTile.advance) * 100) / 100 : totAdv;')
  && usrc.includes('${fmt.eur(tileAdvance)}') && usrc.includes("tp('utility.kpi.balanceMonthsMissing', planTile.months)")
  // Karte seit dem Vorjahr: der Satz „siehe Saldo-Karte“ (vor dem neuen Satz), Abschläge mit dem Plan
  && /\$\{tileCrosses \|\| periodTile \/\*[^*]*\*\/\s*\|\| planTile\?\.onCard \/\*/.test(usrc));

// v3.15.0 (E40) — „Stand am Preiswechsel ablesen“ unter „Zu tun“: bis dahin lieferte der Server die Art, „Zu tun“ zeigte sie nicht.
// Jetzt eine Zeile mit Sprung zur Erfassung und „Ich lese nicht ab“ (ohne Dialog, mit Rückgängig)
console.log('„Stand am Preiswechsel ablesen“ unter „Zu tun“ (v3.15.0, E40)');
const pcr = (extra = {}) => ({ uid: 'price_change_reading-c1-2027-01-01', kind: 'price_change_reading', date: '2027-01-01',
  title: 'Gas: Stand am Preiswechsel ablesen, 01.01.2027 (Gas Musterstadt)', title_key: 'calendar.event.priceChangeReading', params: {},
  severity: 'due', due_now: true, href: '#/zaehlerstaende?meter=m1', can_mark_done: true, done: null,
  occurrence: 'price_change_reading-c1-2027-01-01@2027-01-01', ref: { utility: 'gas', meter_id: 'm1', contract_id: 'c1', price_from: '2027-01-01' }, ...extra });
const pi = D.buildTodo([pcr()], []).find(x => x.ev?.kind === 'price_change_reading');
t('Zeile: Titel vom Server, Sprung zur Erfassung des Zählers, „Zählerstand erfassen“', !!pi && pi.text === pcr().title && pi.href === '#/zaehlerstaende?meter=m1'
  && pi.action === 'Zählerstand erfassen', JSON.stringify(pi));
t('angekündigt, noch nicht fällig: keine Zeile', !D.buildTodo([pcr({ due_now: false, severity: 'upcoming' })], []).some(x => x.ev?.kind === 'price_change_reading'));
const A = await import(`${JS}/lib/activity.js`);
t('Verlauf: Bereich „Ablesungen“', A.AREAS.price_change_reading === 'readings');
{
  const calls = [], undos = [];
  const prevFetch = global.fetch;
  global.fetch = async (url, init = {}) => {
    if (/agenda\/done/.test(String(url))) {
      calls.push(JSON.parse(init.body || '{}'));
      return new Response(JSON.stringify({ success: true, data: { activity_id: 'act_0123456789ab' } }), { status: 200, headers: { 'Content-Type': 'application/json' } });
    }
    if (/activity\/act_0123456789ab/.test(String(url))) undos.push(String(url));
    return prevFetch(url, init);
  };
  const stack = document.createElement('div');
  stack.id = 'toast-stack';
  document.body.appendChild(stack);
  const box = document.createElement('div');
  document.body.appendChild(box);
  let refreshed = 0;
  D.renderTodoBox(box, D.buildTodo([pcr()], []), { refresh: async () => { refreshed++; } });
  const btn = box.querySelector('[data-rc-skip]');
  t('Knopf „Ich lese nicht ab“ statt des Hakens', btn?.textContent.trim() === 'Ich lese nicht ab' && !box.querySelector('[data-todo-done]')
    && btn.closest('[data-role="reading-check-todo"]')?.dataset.kind === 'price_change', box.innerHTML.slice(0, 300));
  const done = D.buildTodo([pcr({ can_mark_done: false })], []);
  const box2 = document.createElement('div');
  document.body.appendChild(box2);
  D.renderTodoBox(box2, done, { refresh: async () => {} });
  t('… ohne Angebot des Servers (can_mark_done false) kein Knopf und kein Haken', !box2.querySelector('[data-rc-skip]') && !box2.querySelector('[data-todo-done]'));
  box2.remove();
  btn?.click();
  for (let i = 0; i < 40 && refreshed < 1; i++) await new Promise(r => setTimeout(r, 10));
  t('Klick: abgehakt ohne Dialog (uid, occurrence), „Zu tun“ lädt neu, Hinweis mit „Rückgängig“',
    calls.length === 1 && calls[0].uid === pcr().uid && calls[0].occurrence === pcr().occurrence && !document.querySelector('.modal')
    && /Erinnerung ausgeblendet/.test(document.body.textContent) && [...document.querySelectorAll('button')].some(b => /Rückgängig/.test(b.textContent)) && refreshed === 1,
    JSON.stringify({ calls, modal: !!document.querySelector('.modal'), refreshed,
      toast: (document.querySelector('.toast')?.textContent || '').replace(/\s+/g, ' ').trim() }));
  document.querySelector('.toast__action')?.click();
  for (let i = 0; i < 40 && refreshed < 2; i++) await new Promise(r => setTimeout(r, 10));
  t('„Rückgängig“: der Eintrag im Verlauf wird zurückgenommen, „Zu tun“ lädt neu', undos.length === 1 && refreshed === 2, JSON.stringify({ undos, refreshed }));
  global.fetch = prevFetch;
  document.querySelectorAll('.toast').forEach(el => el.remove());
  box.remove();
  stack.remove();
}

console.log('Aufteilung bei Preisänderung am Vertrag (v3.15.0, F1045)');
const uGas = { key: 'gas', hgt_relevant: true, reading_kind: 'cumulative' }, uFw = { key: 'fernwaerme', hgt_relevant: true, reading_kind: 'cumulative' };
const uStrom = { key: 'strom', hgt_relevant: false, reading_kind: 'cumulative' }, uOel = { key: 'heizoel', hgt_relevant: true, reading_kind: 'delivery' };
t('Gas und Fernwärme können wählen, Strom und Heizöl nicht (wie ContractService::offersQuantitySplit)',
  C.offersQuantitySplit(uGas) && C.offersQuantitySplit(uFw) && !C.offersQuantitySplit(uStrom) && !C.offersQuantitySplit(uOel) && !C.offersQuantitySplit({ key: 'waerme', hgt_relevant: true, has_contracts: false }));
const qs = (u, v, land) => { const d = document.createElement('div'); d.innerHTML = C.quantitySplitHtml(u, v, land); return d; };
t('Auswahl nur mit dem deutschen Länderkern', !!qs(uGas, null, 'DE').querySelector('select[name="quantity_split"]') && !qs(uGas, null, 'AT').querySelector('select') && !qs(uStrom, null, 'DE').querySelector('select'));
t('Vorgabe, Gradtagzahlen, Tage; die gespeicherte Wahl ist gewählt',
  JSON.stringify([...qs(uGas, 'days', 'DE').querySelectorAll('option')].map(o => o.value)) === JSON.stringify(['', 'degree_days', 'days']) && qs(uGas, 'days', 'DE').querySelector('select').value === 'days' && qs(uFw, null, 'DE').querySelector('select').value === '');

// v3.15.0 (C1) — neues Jahr ohne neuen Preis: eine Zeile in „Zu tun“ (Startseite) und der Hinweis an der Vertragskarte, beide
// aus derselben Regel des Servers (NewYearPrice, Felder wie NewYearPriceTest); „Preis bleibt gleich“ ohne Dialog, mit Rückgängig
console.log('Neues Jahr ohne neuen Preis (v3.15.0, C1)');
{
  const nyp = (extra = {}) => ({ uid: 'new_year_price-c1-2027', kind: 'new_year_price', date: '2027-01-01',
    title: 'Gas: Preis ab 01.01.2027 fehlt (Gas Musterstadt)', title_key: 'calendar.event.newYearPrice', params: {},
    severity: 'due', due_now: true, href: '#/utility/gas/contracts', can_mark_done: true, done: null,
    occurrence: 'new_year_price-c1-2027@2027-01-01',
    ref: { utility: 'gas', meter_id: 'm1', contract_id: 'c1', year: 2027, price_from: '2027-01-01', last_price_from: '2026-04-01', until: '2027-01-31' }, ...extra });
  const row = D.buildTodo([nyp()], []).find(x => x.ev?.kind === 'new_year_price');
  t('Zeile: Titel vom Server, womit die Prognose weiterrechnet, Sprung zu den Verträgen, „Preis eintragen“',
    !!row && row.text === nyp().title && row.sub === 'Ohne neuen Preis rechnet die Prognose weiter mit dem Preis ab 01.04.2026.'
    && row.href === '#/utility/gas/contracts' && row.action === 'Preis eintragen', JSON.stringify(row));
  t('nicht fällig: keine Zeile', !D.buildTodo([nyp({ due_now: false, severity: 'upcoming' })], []).some(x => x.ev?.kind === 'new_year_price'));
  const A2 = await import(`${JS}/lib/activity.js`);
  t('Verlauf: Bereich „Verträge“', A2.AREAS.new_year_price === 'contracts');
  const calls = [], undos = [];
  const prevFetch = global.fetch;
  global.fetch = async (url, init = {}) => {
    if (/agenda\/done/.test(String(url))) {
      calls.push(JSON.parse(init.body || '{}'));
      return new Response(JSON.stringify({ success: true, data: { activity_id: 'act_0123456789cd' } }), { status: 200, headers: { 'Content-Type': 'application/json' } });
    }
    if (/activity\/act_0123456789cd/.test(String(url))) undos.push(String(url));
    return prevFetch(url, init);
  };
  const stack = document.createElement('div');
  stack.id = 'toast-stack';
  document.body.appendChild(stack);
  const box = document.createElement('div');
  document.body.appendChild(box);
  let refreshed = 0;
  D.renderTodoBox(box, D.buildTodo([nyp()], []), { refresh: async () => { refreshed++; } });
  const btn = box.querySelector('[data-keep-price]');
  t('Knopf „Preis bleibt gleich“ statt des Hakens', btn?.textContent.trim() === 'Preis bleibt gleich' && !box.querySelector('[data-todo-done]')
    && !!btn.closest('[data-role="new-year-price-todo"]'), box.innerHTML.slice(0, 400));
  const box2 = document.createElement('div');
  document.body.appendChild(box2);
  D.renderTodoBox(box2, D.buildTodo([nyp({ can_mark_done: false })], []), { refresh: async () => {} });
  t('… ohne Angebot des Servers kein Knopf und kein Haken', !box2.querySelector('[data-keep-price]') && !box2.querySelector('[data-todo-done]'));
  box2.remove();
  btn?.click();
  for (let i = 0; i < 40 && refreshed < 1; i++) await new Promise(r => setTimeout(r, 10));
  t('Klick: abgehakt ohne Dialog (uid, occurrence), Hinweis „für 2027 ausgeblendet“ mit „Rückgängig“',
    calls.length === 1 && calls[0].uid === nyp().uid && calls[0].occurrence === nyp().occurrence && !document.querySelector('.modal')
    && /Hinweis für 2027 ausgeblendet/.test(document.body.textContent) && refreshed === 1,
    JSON.stringify({ calls, refreshed, toast: (document.querySelector('.toast')?.textContent || '').replace(/\s+/g, ' ').trim() }));
  document.querySelector('.toast__action')?.click();
  for (let i = 0; i < 40 && refreshed < 2; i++) await new Promise(r => setTimeout(r, 10));
  t('„Rückgängig“: der Eintrag im Verlauf wird zurückgenommen', undos.length === 1 && refreshed === 2, JSON.stringify({ undos, refreshed }));
  global.fetch = prevFetch;
  document.querySelectorAll('.toast').forEach(el => el.remove());
  box.remove();
  stack.remove();
  // Vertragskarte: Hinweis aus `new_year_price`, „Neuen Preis eintragen“ öffnet den Dialog des Vertrags, „Preis bleibt gleich“
  const card = { id: 'c1', provider: 'Gas Musterstadt', new_year_price: { year: 2027, from: '2027-01-01', last_price_from: '2026-04-01',
    until: '2027-01-31', uid: 'new_year_price-c1-2027', occurrence: 'new_year_price-c1-2027@2027-01-01' } };
  const el = document.createElement('div');
  el.innerHTML = C.newYearPriceHtml(card);
  t('Karte: „Kein Preis ab 01.01.2027 eingetragen.“ und der Satz zur Prognose', strip(el.innerHTML).startsWith('Kein Preis ab 01.01.2027 eingetragen. Ohne neuen Preis rechnet die Prognose weiter mit dem Preis ab 01.04.2026.'),
    strip(el.innerHTML));
  t('Karte: Knöpfe zum Eintragen (Dialog des Vertrags) und „Preis bleibt gleich“',
    el.querySelector('[data-edit-contract="c1"]')?.textContent === 'Neuen Preis eintragen' && el.querySelector('[data-keep-price="c1"]')?.textContent === 'Preis bleibt gleich'
    && el.querySelector('[data-role="new-year-price"]')?.dataset.year === '2027');
  t('Karte ohne Feld oder als Angebot: nichts', C.newYearPriceHtml({ id: 'c2' }) === '' && C.newYearPriceHtml({ ...card, is_shadow: true }) === '');
}

// v3.15.0 (st27, E102, E104, L-ST27-1) — Stromsteuer 2027: Sätze unter „Neues Jahr ohne neuen Preis“ und an der Vertragskarte
// (newYearTaxLines, Felder wie ElectricityTax2027Test), Zeile unter „Stand am Preiswechsel ablesen“ (welcher Stand reicht)
console.log('Stromsteuer 2027 in „Zu tun“ und an der Vertragskarte (v3.15.0, st27)');
{
  const down = { tax: 'electricity_tax', on: '2027-01-01', rate_before: 20.5, rate_after: 1.0, unit: 'EUR/MWh', direction: 'down',
    source: 'de.stromstg.16.2', pass_on: { source: 'de.enwg.118.55' }, ct_per_kwh_net: 1.95, vat_pct: 19, ct_per_kwh_gross: 2.32 };
  const up = { ...down, on: '2028-01-01', rate_before: 1.0, rate_after: 20.5, direction: 'up', source: 'de.stromstg.3', pass_on: null };
  const ny = (ref = {}) => ({ uid: 'new_year_price-c9-2027', kind: 'new_year_price', date: '2027-01-01', title: 'Strom: Preis ab 01.01.2027 fehlt (Strom Musterstadt)',
    title_key: 'calendar.event.newYearPrice', params: {}, severity: 'due', due_now: true, href: '#/utility/strom/contracts', can_mark_done: true, done: null,
    occurrence: 'new_year_price-c9-2027@2027-01-01',
    ref: { utility: 'strom', meter_id: 'm9', contract_id: 'c9', year: 2027, price_from: '2027-01-01', last_price_from: '2026-01-01', until: '2027-01-31', ...ref } });
  const rowOf = (ev) => D.buildTodo([ev], []).find(x => x.ev?.kind === ev.kind);
  const r27 = rowOf(ny({ tax_change: down, guarantee_until: '2027-06-30' }));
  t('2027: Senkung mit Zahl, Pflicht ohne Ausnahme für Preisgarantien, kein Brief, dann der Satz von C1',
    JSON.stringify(r27?.subLines) === JSON.stringify([
      'Die Stromsteuer sinkt zum 01.01.2027 um 1,95 ct/kWh, mit Umsatzsteuer um rund 2,32 ct/kWh.',
      'Dein Versorger muss für 2027 den niedrigeren Satz abrechnen, eine Ausnahme für Preisgarantien sieht das Gesetz nicht vor (§ 118 Abs. 55 EnWG).',
      'Oft kommt dazu kein Brief; der neue Preis steht dann auf der nächsten Rechnung.',
      'Ohne neuen Preis rechnet die Prognose weiter mit dem Preis ab 01.01.2026.']), JSON.stringify(r27?.subLines));
  const r28 = rowOf(ny({ tax_change: up, guarantee_until: '2028-06-30', year: 2028 }));
  t('2028 mit Garantie: Rückkehr mit Zahl, der Vertrag entscheidet', r28?.subLines?.[0] === 'Die Stromsteuer steigt zum 01.01.2028 wieder um 1,95 ct/kWh, mit Umsatzsteuer um rund 2,32 ct/kWh.'
    && r28?.subLines?.[1] === 'Ob dein Preis trotz Preisgarantie steigt, regelt dein Vertrag. Sonst trag den neuen Preis ein.' && r28.subLines.length === 3, JSON.stringify(r28?.subLines));
  t('2028 ohne Garantie: kein Satz zum Vertrag', rowOf(ny({ tax_change: up }))?.subLines?.length === 2);
  const plain = rowOf(ny());
  t('ohne Steueränderung wie C1: eine Zeile, keine subLines', plain?.sub === 'Ohne neuen Preis rechnet die Prognose weiter mit dem Preis ab 01.01.2026.' && plain.subLines === undefined);
  t('eine Steuer ohne Text im Katalog: keine Sätze', rowOf(ny({ tax_change: { ...down, tax: 'other_tax' } }))?.subLines === undefined);
  const pc = (ref = {}) => ({ uid: 'price_change_reading-c9-2027-01-01', kind: 'price_change_reading', date: '2027-01-01',
    title: 'Strom: Stand am Preiswechsel ablesen, 01.01.2027 (Strom Musterstadt)', title_key: 'calendar.event.priceChangeReading', params: {},
    severity: 'due', due_now: true, href: '#/zaehlerstaende?meter=m9', can_mark_done: true, done: null, occurrence: 'price_change_reading-c9-2027-01-01@2027-01-01',
    ref: { utility: 'strom', meter_id: 'm9', contract_id: 'c9', price_from: '2027-01-01', trigger: 'price', near_from: '2026-12-29', near_until: '2027-01-04', ...ref } });
  const reach = 'Ein Stand vom 29.12.2026 bis 04.01.2027 reicht. Damit teilt die App alten und neuen Preis genauer auf; ohne ihn schätzt sie die Aufteilung.';
  t('Stand am Preiswechsel: Titel bleibt, darunter welcher Stand reicht', JSON.stringify(rowOf(pc())?.subLines) === JSON.stringify([reach]) && rowOf(pc()).text === pc().title);
  t('… bei einer Steueränderung zuerst sie', JSON.stringify(rowOf(pc({ trigger: 'tax', tax_change: down }))?.subLines)
    === JSON.stringify(['Die Stromsteuer ändert sich zum 01.01.2027.', reach]));
  const card = { id: 'c9', provider: 'Strom Musterstadt', new_year_price: { year: 2027, from: '2027-01-01', last_price_from: '2026-01-01', until: '2027-01-31',
    uid: 'new_year_price-c9-2027', occurrence: 'new_year_price-c9-2027@2027-01-01', tax_change: down, guarantee_until: '2027-06-30' } };
  const el = document.createElement('div');
  el.innerHTML = C.newYearPriceHtml(card);
  t('Vertragskarte: dieselben Sätze als eigener Absatz, unter dem Satz zu § 118 Abs. 55 „Hinweis, keine Rechtsberatung.“ (L-ST27-2 F12)',
    strip(el.querySelector('[data-role="new-year-tax"]')?.innerHTML || '') === [...r27.subLines.slice(0, 3), 'Hinweis, keine Rechtsberatung.'].join(' '),
    strip(el.innerHTML));
  t('„Zu tun“ ohne die Formel', !r27.subLines.includes('Hinweis, keine Rechtsberatung.'));
  const card28 = { ...card, new_year_price: { ...card.new_year_price, year: 2028, from: '2028-01-01', tax_change: up, guarantee_until: '2028-06-30' } };
  const el28 = document.createElement('div');
  el28.innerHTML = C.newYearPriceHtml(card28);
  t('Vertragskarte 2028 (ohne Pflicht zur Weitergabe): keine Formel', !/Rechtsberatung/.test(el28.textContent), strip(el28.innerHTML));
  const elPlain = document.createElement('div');
  elPlain.innerHTML = C.newYearPriceHtml({ ...card, new_year_price: { ...card.new_year_price, tax_change: undefined } });
  t('Vertragskarte ohne Steueränderung: kein Absatz', !elPlain.querySelector('[data-role="new-year-tax"]'));
}

// v3.15.0 (Feinschliff fs3, fs-F7) — Wasservertrag: die Abschnitte im einen Aufklapper der App; fehlt der Arbeitspreis und ist
// sein Abschnitt zugeklappt, klappt die Prüfung ihn auf, bevor der Fokus ins Feld geht
{
  const B = await import(`${JS}/lib/blocks.js`);
  const form = document.createElement('form');
  form.innerHTML = `<input name="provider" value="Stadtwerke Musterstadt"><input name="start" value="2026-01-01"><input name="end" value="">
    <p data-role="working-msg"></p>
    ${B.foldHtml({ id: 'water-tw-head', level: 3, title: 'Trinkwasser', open: false, body: '<div class="entry-row"><input data-role="date" value=""><input data-role="amount" value=""></div>' })}`;
  document.body.append(form);
  const rows = [...form.querySelectorAll('.entry-row')];
  const bad = C.checkContractBasics(form, { workingRows: rows, workingMsg: form.querySelector('[data-role="working-msg"]'), workingLabel: 'Trinkwasser',
    dateOf: (r) => r.querySelector('[data-role="date"]').value, amountOf: (r) => r.querySelector('[data-role="amount"]').value });
  t('Wasservertrag: fehlender Arbeitspreis klappt seinen Abschnitt auf', bad === rows[0] && form.querySelector('section.fold')?.classList.contains('fold--open')
    && !form.querySelector('.fold__body')?.hasAttribute('hidden'));
  const src = readFileSync(resolve(ROOT, 'public/js/views/contracts.js'), 'utf8');
  t('Wasservertrag: fünf Abschnitte im Aufklapper der App, keine <details> mit Inline-Stil', (src.match(/\$\{waterSection\('(tw|sw|nw|ap|bonus)'/g) || []).length === 5
    && !/<details[^>]*style=/.test(src));
  form.remove();
}

// v3.15.0 (#128, E99 F2c) — Abschlagsplan der Einspeisung in der Maske: „Gültig ab“ ist der erste Monat, für den der Betrag gilt
console.log('Abschlag der Einspeisung in der Maske (v3.15.0, #128)');
{
  const uPv = { key: 'pv_einspeisung', accounting_kind: 'feed_in', reading_kind: 'cumulative', has_contracts: true };
  t('Hinweis in Deutschland mit § 26 Abs. 1 EEG und Beispiel', C.feedInAdvanceHint(uPv, 'DE')
    === 'Der Netzbetreiber zahlt den Abschlag für einen Monat zum 15. des Folgemonats (§ 26 Abs. 1 EEG). Trag als „Gültig ab“ den ersten Monat ein, für den der Betrag gilt, zum Beispiel 01.05. für den Abschlag, der am 15. Juni kommt.',
    C.feedInAdvanceHint(uPv, 'DE'));
  t('außerhalb Deutschlands ohne Rechtsregel', /^Trag als „Gültig ab“ den ersten Monat ein, für den der Abschlag gilt, nicht den Tag der Überweisung\.$/.test(C.feedInAdvanceHint(uPv, 'AT')));
  t('bei Strom und Gas kein Hinweis', C.feedInAdvanceHint(uStrom, 'DE') === '' && C.feedInAdvanceHint(uGas, 'DE') === '');
  // F6 — die Maske bietet der Einspeisung Arbeitspreis und Abschlag an, keinen Grundpreis (der Server verwirft ihn)
  t('Maske der Einspeisung: Arbeitspreis und Abschlag, kein Grundpreis', JSON.stringify(C.groupsFor(uPv).map(g => g.key)) === '["working_prices","advance_payments"]'
    && C.groupsFor(uStrom).some(g => g.key === 'base_prices'), C.groupsFor(uPv).map(g => g.key).join());
  const src = readFileSync(resolve(ROOT, 'public', 'js', 'views', 'contracts.js'), 'utf8');
  t('Warnung beim Speichern: Abschlag ab einem Tag mitten im Monat (gespeichert, nur der Hinweis)',
    /includes\('feed_in_advance_mid_month'\)\) toastErr\(t\('contracts\.hint\.feedInAdvanceMidMonth'\)\)/.test(src));
}

console.log('Kachel „Abschläge“ ohne Abschlag: kein Saldo (v3.15.0, #122)');
{
  // Vertrag ohne Abschlag (`advance_missing` vom Server): Die Kachel sagt wie Karte und KI „kein Abschlag eingetragen“, nicht
  // „Saldo: 1.009,44 € zu wenig gezahlt“ in Rot. Mit Abschlag, in einem anderen Jahr oder bei der Einspeisung wie bisher.
  const c = { contract_id: 'k1', advance_missing: true };
  const base = { billing: false, sel: null, year: 2026, today: '2026-12-23', tileAdvance: 0, isFeedIn: false };
  t('laufendes Kalenderjahr ohne Abschlag: kein Saldo', U.kpiNoAdvance?.(c, base) === true);
  t('… mit Abschlag in der Kachel: Saldo wie bisher', U.kpiNoAdvance?.(c, { ...base, tileAdvance: 80 }) === false);
  t('… ohne Kennung vom Server: Saldo wie bisher', U.kpiNoAdvance?.({ contract_id: 'k1' }, base) === false);
  t('… früheres Jahr: wie bisher (die Kennung gilt dem laufenden Zeitraum)', U.kpiNoAdvance?.(c, { ...base, year: 2025 }) === false);
  t('… laufendes Abrechnungsjahr: kein Saldo', U.kpiNoAdvance?.(c, { ...base, billing: true, sel: { running: true } }) === true);
  t('… abgeschlossenes Abrechnungsjahr: wie bisher', U.kpiNoAdvance?.(c, { ...base, billing: true, sel: { running: false } }) === false);
  t('… Einspeisung: nie', U.kpiNoAdvance?.(c, { ...base, isFeedIn: true }) === false);
  const src = readFileSync(resolve(ROOT, 'public/js/views/utility.js'), 'utf8');
  t('die Kachel nutzt die Regel vor dem Saldo', /: noAdvanceTile \? `<div class="kpi__sub muted" data-role="kpi-balance-no-advance">\$\{escapeHtml\(t\('utility\.tiles\.noAdvance'\)\)\}<\/div>`/.test(src)
    && src.indexOf('data-role="kpi-balance-no-advance"') < src.indexOf('data-saldo-kind="${yearBalanceView.kind}"'));
}

console.log('Abschlag mit einem Termin im Vertragsdialog (v3.15.1, #139)');
{
  // Die Anleitung „Verträge aus Rechnungen vor v3.15.1“ (anleitungen/posteingang.md): Unter der Zeile steht ein einzelner Tag;
  // Rhythmus auf „alle 2 Monate“ und gleich zurück auf „jeden Monat“, speichern: Der Termin entfällt. Ohne das bleibt er.
  const prevFetch = global.fetch;
  const prevForm = global.FormData;
  global.FormData = dom.window.FormData;   // das Wasserformular liest seine Felder darüber
  const wait = async (ok) => { for (let i = 0; i < 80 && !ok(); i++) await new Promise(r => setTimeout(r, 10)); };
  const root = document.getElementById('modal-root') || document.body.appendChild(Object.assign(document.createElement('div'), { id: 'modal-root' }));
  const save = async (u, existing, turn) => {
    let sent = null;
    global.fetch = async (url, opt = {}) => {
      if (opt.method === 'PATCH' && String(url).includes('/contracts/c1')) {
        sent = JSON.parse(opt.body);
        return new Response(JSON.stringify({ success: true, data: { ...existing, ...sent } }), { status: 200, headers: { 'Content-Type': 'application/json' } });
      }
      return prevFetch(url, opt);
    };
    C.dispatchContractModal(u, [{ id: 'm1', name: 'Haus', devices: [], active: true }], existing, [existing], []);
    await wait(() => document.querySelector('.modal [data-act="save"]'));
    const modal = document.querySelector('.modal');
    for (const f of modal.querySelectorAll('form')) for (const e of f.elements) {   // JSDOM kennt `form.provider` nicht
      if (e.name && !(e.name in f)) Object.defineProperty(f, e.name, { get: () => f.elements.namedItem(e.name), configurable: true });
    }
    const note = modal.querySelector('[data-role="due-note"]')?.textContent.trim() || '';
    const sel = modal.querySelector('[data-group="advance_payments"] [data-role="every"], [data-field="every_months"]');
    if (turn) for (const v of ['2', '1']) { sel.value = v; sel.dispatchEvent(new dom.window.Event('change', { bubbles: true })); }
    modal.querySelector('[data-act="save"]').click();
    await wait(() => sent);
    document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
    root.replaceChildren();
    document.querySelectorAll('.toast').forEach(n => n.remove());
    return { note, row: sent?.advance_payments?.[0] };
  };
  const advance_payments = [{ from: '2026-05-01', amount_eur: 110, due_dates: ['2026-05-01'] }];
  const c = { id: 'c1', meter_id: 'm1', provider: 'Testwerke Nordau', start: '2026-01-01', working_prices: [{ from: '2026-01-01', ct_per_kwh: 30 }], base_prices: [], advance_payments };
  const kept = await save(strom, c, false);
  t('unter der Zeile steht der einzelne Tag, wie die Anleitung ihn nennt', kept.note === 'Termine laut Rechnung: 01.05.2026, danach jährlich zu denselben Tagen', kept.note);
  t('Speichern ohne Umstellen lässt den Termin stehen', JSON.stringify(kept.row?.due_dates) === '["2026-05-01"]', JSON.stringify(kept));
  const turned = await save(strom, c, true);
  t('Rhythmus umstellen und zurück: der Termin entfällt, der Abschlag ist monatlich', turned.row?.from === '2026-05-01' && Number(turned.row?.amount_eur) === 110
    && !turned.row?.due_dates?.length && Number(turned.row?.every_months || 1) === 1, JSON.stringify(turned));
  const water = await save({ key: 'wasser', label: 'Wasser', unit: 'm³', consumption_unit: 'm³', accounting_kind: 'consumption' }, { id: 'c1', meter_id: 'm1',
    provider: 'Zweckverband Seebach', start: '2026-01-01', trinkwasser: { working_prices: [{ from: '2026-01-01', ct_per_m3: 200 }] }, advance_payments }, true);
  t('… ebenso im Wasservertrag', water.note.startsWith('Termine laut Rechnung: 01.05.2026') && Number(water.row?.amount_eur) === 110 && !water.row?.due_dates?.length
    && Number(water.row?.every_months || 1) === 1, JSON.stringify(water));
  global.fetch = prevFetch;
  global.FormData = prevForm;
}

console.log(`\nabschlaege.test: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
