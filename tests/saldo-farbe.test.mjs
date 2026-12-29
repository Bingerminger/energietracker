// =====================================================================
// v3.12.0 (Sichtung M1, S1) — ein Saldo ist grün oder rot, nach seinem Vorzeichen.
//
// Neutral nur bei genau 0 („ausgeglichen“) oder wenn kein Saldo vorliegt, und dann
// ohne Betrag. Das Wort bleibt, damit Farbe nicht das einzige Zeichen ist; dichte
// Tabellen tragen das Vorzeichen und eine Legende.
//
// LISTE nennt jede Stelle, die einen Saldo zeigt. Eine neue Datei, die ein Saldo-Feld
// liest, lässt den Test scheitern, bis sie hier steht.
// Beträge erfunden. Aufruf: node tests/saldo-farbe.test.mjs
// =====================================================================
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import { dirname, resolve, relative } from 'node:path';
import { readFileSync, readdirSync, statSync } from 'node:fs';

const __dir = dirname(fileURLToPath(import.meta.url));
const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(__dir, '..');
const JS = resolve(ROOT, 'public', 'js');

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; return; }
  fail++;
  console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`);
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
const S = await import(`${JS}/lib/semantics.js`);
const U = await import(`${JS}/views/utility.js`);
const O = await import(`${JS}/views/contracts-overview.js`);
const D = await import(`${JS}/views/dashboard.js`);
const { fmt } = await import(`${JS}/lib/format.js`);   // v3.15.0 (E47) — Betrag und Monat wie die Oberfläche
const fmtEur = (v) => fmt.eur(v), fmtMonth = (ym) => fmt.month(ym);

const norm = (s) => String(s).replace(/\s+/g, ' ').trim();
const frag = (html) => { const d = document.createElement('div'); d.innerHTML = html; return d; };
const gas = { key: 'gas', label: 'Gas', accounting_kind: 'consumption', consumption_unit: 'kWh', has_contracts: true };
const pv = { key: 'pv_einspeisung', label: 'PV', accounting_kind: 'feed_in', consumption_unit: 'kWh', has_contracts: true };

// ── Das Vorzeichen entscheidet ───────────────────────────────────────
const credit = S.balanceView(-12.34, gas), due = S.balanceView(12.34, gas), even = S.balanceView(0, gas);
t('Guthaben grün, mit Wort', credit.cls === 'ton-ok' && credit.credit === true && credit.word === 'Guthaben');
t('Nachzahlung rot, mit Wort', due.cls === 'ton-fehler' && due.credit === false && due.word === 'Nachzahlung');
t('Ein Cent ist schon ein Saldo', S.balanceView(0.01, gas).cls === 'ton-fehler' && S.balanceView(-0.01, gas).cls === 'ton-ok');
t('Genau 0: neutral, ohne Betrag', even.credit === null && even.cls === 'muted' && !/\d/.test(even.signed), even.signed);
t('Kein Saldo: nichts', S.balanceView(null, gas) === null && S.balanceView(undefined, gas) === null && S.balanceView('x', gas) === null);
t('Einspeisung: Anspruch grün, Rückforderung rot', S.balanceView(50, pv).cls === 'ton-ok' && S.balanceView(-50, pv).cls === 'ton-fehler' && S.balanceView(-50, pv).word === 'Rückforderung');

// ── Fertiges HTML ────────────────────────────────────────────────────
let el = frag(S.balanceHtml(-12.34, gas)).firstElementChild;
t('balanceHtml: Wort, Betrag, Farbe', el.className === 'ton-ok' && /^Guthaben 12,34\s€$/.test(norm(el.textContent)), el.outerHTML);
el = frag(S.balanceHtml(0, gas)).firstElementChild;
t('balanceHtml bei 0: nur das Wort', el.className === 'muted' && !/\d/.test(el.textContent), el.outerHTML);
t('balanceHtml ohne Saldo: leer', S.balanceHtml(null, gas) === '');

// ── Spanne über die Null: beide Farben, derselbe Wortlaut ────────────
const over = { projected_range: [-768, 30] };
el = frag(S.uncertainRangeHtml(over));
// v3.15.0 (E79) — eine Spanne ist eine Prognose: „zu viel“ grün, „fehlen“ ruhig (ton-info), Rot nur für Ergebnisse
t('Spanne über die Null: grün und ruhig', !!el.querySelector('.ton-ok') && !!el.querySelector('.ton-info') && !el.querySelector('.ton-fehler'), el.innerHTML);
t('Spanne: derselbe Wortlaut wie im Text', norm(el.textContent) === norm(S.uncertainRangeText(over)), norm(el.textContent));
el = frag(S.uncertainRangeHtml({ projected_range: [-300, -100] }));
t('Zwei Guthaben: beide grün, keine rote Stelle', el.querySelectorAll('.ton-ok').length === 2 && !el.querySelector('.ton-fehler'));
t('Keine Spanne: leer', S.uncertainRangeHtml(null) === '' && S.uncertainRangeHtml({ projected_range: [1] }) === '');
// v3.15.0 (K3b) — bis dahin am Schlüssel der Werkstatt je Zähler (scenario.kpi.balanceBase, mit ihr entfallen)
t('tHtml maskiert den Rest', S.tHtml('utility.balance.settleWith', { from: '<i>', until: 'u' }, { balance: '<b>x</b>' }).includes('<b>x</b>')
  && !S.tHtml('utility.balance.settleWith', { from: '<i>', until: 'u' }, { balance: '<b>x</b>' }).includes('<i>'));

// ── Schlüssel des Urteils ────────────────────────────────────────────
t('Urteil nach Vorzeichen, ohne 5-€-Toleranz', S.verdictKey(3.5, gas) === 'surcharge' && S.verdictKey(-3.5, gas) === 'refund' && S.verdictKey(0, gas) === 'balanced');
t('Urteil Einspeisung', S.verdictKey(3.5, pv) === 'payout' && S.verdictKey(-3.5, pv) === 'reclaim');

// ── Kosten & Verträge → Verträge & Abschläge ─────────────────────────
const row = (x) => ({ contract_id: 'c1', provider: 'Musterwerke', tariff_name: 'Basis', is_current: true, start: '2026-01-01', end: '2026-12-31', settle_on: '2026-12-31', ...x });
const block = (c, u = gas) => frag(O.meterBlock(u, { id: 'm1', name: 'Hauptzähler' }, [c], false));
let b = block(row({ projected_end_balance: -843.49, verdict: 'refund' }));
t('Übersicht: Prognose „zu viel“ grün (E79)', !!b.querySelector('.contract-overview__expected strong.ton-ok') && /843,49\s€ zu viel/.test(norm(b.textContent)));
b = block(row({ projected_end_balance: 22.5, verdict: 'surcharge' }));
t('Übersicht: Prognose „fehlen“ ruhig statt rot (E79)', !!b.querySelector('.contract-overview__expected strong.ton-info') && /22,50\s€ fehlen/.test(norm(b.textContent)));
b = block(row({ projected_end_balance: 3.5, verdict: 'balanced' }));
t('Übersicht: unter 5 € nicht neutral', !!b.querySelector('.contract-overview__expected strong.ton-info') && /3,50\s€ fehlen/.test(norm(b.textContent)), norm(b.textContent));
b = block(row({ projected_end_balance: 0, verdict: 'balanced' }));
const evenText = norm(b.querySelector('.contract-overview__expected strong').textContent);
t('Übersicht: genau 0 neutral, ohne Betrag', evenText === 'Abschlag passt' && !b.querySelector('.contract-overview__expected .ton-ok, .contract-overview__expected .ton-fehler, .contract-overview__expected .ton-info'), evenText);
b = block(row({ projected_end_balance: -300, verdict: 'refund', projection_uncertain: { projected_range: [-486, -291], reasons: ['poor_fit'] } }));
t('Übersicht: unsichere Spanne in Farbe', b.querySelectorAll('[data-role="expected-range"] .ton-ok').length === 2, b.innerHTML);
b = block(row({ projected_end_balance: -100, verdict: 'refund', projection_uncertain: { projected_range: [-100, 40], reasons: ['poor_fit'] } }));
t('Übersicht: Spanne über die Null in beiden Farben (grün, ruhig)', !!b.querySelector('[data-role="expected-range"] .ton-ok') && !!b.querySelector('[data-role="expected-range"] .ton-info'));
b = block(row({ projected_end_balance: 12, verdict: 'payout' }), pv);
t('Übersicht: Einspeisung, Prognose „kommen dazu“ grün (E79)', !!b.querySelector('.contract-overview__expected strong.ton-ok') && /12,00\s€ kommen dazu/.test(norm(b.textContent)), norm(b.textContent));

// ── Vertragstabelle der Verbrauchsart (auch „Beendet“) ───────────────
const tableRow = (x) => {
  const tb = frag(U.contractsTable([{ contract_id: 'c1', provider: 'Musterwerke', phase: 'past', is_past: true, start: '2024-01-01', end: '2024-12-31',
    cost_to_date: 100, advance_paid: 100, current_balance: null, projected_end_balance: null, ...x }], gas));
  return [...tb.querySelectorAll('tbody tr[data-group-row] td')].slice(-2);
};
let [cur, proj] = tableRow({ current_balance: -91, projected_end_balance: -91 });
t('Tabelle: Guthaben grün mit +', cur.classList.contains('ton-ok') && norm(cur.textContent).startsWith('+91,00'), cur.outerHTML);
[cur, proj] = tableRow({ current_balance: 120, projected_end_balance: 120 });
t('Tabelle: Nachzahlung rot mit −', proj.classList.contains('ton-fehler') && norm(proj.textContent).startsWith('−120,00'), proj.outerHTML);
[cur, proj] = tableRow({ current_balance: 0, projected_end_balance: 0 });
t('Tabelle: genau 0 ohne Betrag', cur.classList.contains('muted') && !/\d/.test(cur.textContent), cur.outerHTML);
[cur, proj] = tableRow({ current_balance: null, projected_end_balance: null });
t('Tabelle: kein Saldo ohne Betrag, neutral', norm(cur.textContent) === '–' && cur.classList.contains('muted'));
[cur, proj] = tableRow({ current_balance: -10, projected_end_balance: -10, projection_uncertain: { projected_range: [-20, 30], reasons: ['poor_fit'] } });
t('Tabelle: Spanne in beiden Farben (grün, ruhig)', !!proj.querySelector('.ton-ok') && !!proj.querySelector('.ton-info'), proj.outerHTML);

// v3.12.0 (Sichtung S2) — die Zahl ist der Saldo am Vertragsende, kein Preisvergleich; die Legende sagt es
const pastTable = frag(U.contractsTable([{ contract_id: 'c1', provider: 'Musterwerke', phase: 'past', start: '2024-01-01', end: '2024-12-31', current_balance: -5, projected_end_balance: -5 }], gas));
t('Beendet: Legende nennt die Bedeutung', /Saldo gilt am Vertragsende/.test(pastTable.querySelector('[data-role="past-legend"]')?.textContent || ''), pastTable.textContent.slice(-200));
const curTable = frag(U.contractsTable([{ contract_id: 'c1', provider: 'Musterwerke', phase: 'current', is_current: true, start: '2026-01-01', end: '2026-12-31', current_balance: -5, projected_end_balance: -5 }], gas));
t('Ohne beendeten Vertrag keine Legende', !curTable.querySelector('[data-role="past-legend"]'));

// v3.13.0 — Frühere Verträge: Deckt eine gebuchte Rechnung das Ende, ist der Vertrag abgerechnet (0,00 €, der Satz mit
// dem Tag der Rechnung, Verbraucht und Bezahlt nach der Rechnung „–“, kein „mit Sonderzahlungen“)
const P = await import(`${JS}/views/contracts-past.js`);
const pastCells = (x) => [...frag(`<table><tbody>${P.pastRowHtml(P.pastRow({ contract_id: 'c1', provider: 'Musterwerke', start: '2023-01-01',
  end: '2024-12-31', cost_to_date: 0, advance_paid: 0, current_balance: 0, projected_end_balance: 0, verdict: 'balanced', ...x }, gas,
  { meter: 'Z', stored: null, bills: [], targetId: 'm1', isGroup: false }))}</tbody></table>`).querySelectorAll('td')];
let pc = pastCells({ settled_until: '2024-12-31', special_payment_net: 0 });
t('Frühere Verträge: abgerechnet mit der Rechnung bis …', /abgerechnet mit der Rechnung bis 31\.12\.2024/.test(norm(pc[6].textContent)), norm(pc[6].textContent));
t('Frühere Verträge: abgerechnet, Verbraucht und Bezahlt –', norm(pc[4].textContent) === '–' && norm(pc[5].textContent) === '–', `${pc[4].textContent} | ${pc[5].textContent}`);
pc = pastCells({ current_balance: -71.16, projected_end_balance: -71.16, cost_to_date: 768.84, advance_paid: 840, special_payment_net: 0 });
// dieselbe Zeile unter „Beendet“ der Verbrauchsart: Satz statt Saldo, Verbraucht und Bezahlt „–“
const settledRow = [...frag(U.contractsTable([{ contract_id: 'c1', provider: 'Musterwerke', phase: 'past', is_past: true, start: '2023-01-01',
  end: '2024-12-31', cost_to_date: 0, advance_paid: 0, current_balance: 0, projected_end_balance: 0, settled_until: '2024-12-31' }], gas))
  .querySelectorAll('tbody tr[data-group-row] td')];
t('Beendet: abgerechnet mit der Rechnung bis …', /abgerechnet mit der Rechnung bis 31\.12\.2024/.test(norm(settledRow.find(td => td.dataset.role === 'settled')?.textContent || '')),
  settledRow.map(td => norm(td.textContent)).join(' | '));
t('Beendet: abgerechnet, Verbraucht und Bezahlt –', norm(settledRow[5].textContent) === '–' && norm(settledRow[6].textContent) === '–', `${settledRow[5].textContent} | ${settledRow[6].textContent}`);
t('Frühere Verträge: offener Rest ohne Satz zur Rechnung', !/abgerechnet/.test(pc[6].textContent) && /71,16/.test(pc[6].textContent) && /768,84/.test(pc[4].textContent), norm(pc[6].textContent));

// ── „Muss ich nachzahlen?“ ───────────────────────────────────────────
const byKey = new Map([['gas', gas]]);
const money = (c) => frag(D.beginnerMoneyLines([{ utility: 'gas', name: 'Z', contract: { contract_id: 'c', provider: 'x', ...c } }], byKey).join(''));
b = money({ projected_end_balance: -0.4 });
t('Einsteiger: unter einem Euro nicht neutral', !!b.querySelector('.ton-ok') && /0,40/.test(norm(b.textContent)), norm(b.textContent));
b = money({ projected_end_balance: 0 });
t('Einsteiger: genau 0 neutral', !b.querySelector('.ton-ok, .ton-fehler') && !/\d\s€/.test(norm(b.textContent)), norm(b.textContent));
b = money({ projected_end_balance: -300, projection_uncertain: { projected_range: [-500, 10], reasons: ['poor_fit'] } });
t('Einsteiger: Spanne in beiden Farben (grün, ruhig)', !!b.querySelector('[data-role="money-uncertain"] .ton-ok') && !!b.querySelector('[data-role="money-uncertain"] .ton-info'));
// v3.15.0 (E79, #122) — ohne Abschlag im laufenden Zeitraum: kein „fehlen“ über die ganzen Kosten, der Weg zum Vertrag
b = money({ projected_end_balance: 1150, advance_missing: true });
t('Einsteiger: ohne Abschlag „Kein Abschlag eingetragen“ mit Weg zum Vertrag, kein Betrag', !!b.querySelector('[data-role="money-no-advance"]')
  && /Kein Abschlag eingetragen/.test(norm(b.textContent)) && !/1\.150|fehlen|zu viel/.test(norm(b.textContent))
  && b.querySelector('a')?.getAttribute('href') === '#/utility/gas/contracts', norm(b.textContent));
b = block(row({ projected_end_balance: 1150, verdict: 'surcharge', advance_missing: true }));
t('Übersicht: ohne Abschlag „Kein Abschlag eingetragen“ statt „fehlen“', !!b.querySelector('[data-role="expected-no-advance"]')
  && !/1\.150|fehlen/.test(norm(b.querySelector('.contract-overview__expected')?.textContent || '')), norm(b.textContent));
{
  const cells = frag(U.contractsTable([{ contract_id: 'c1', provider: 'x', is_current: true, phase: 'current', start: '2026-01-01', end: '2026-12-31',
    current_balance: 300, projected_end_balance: 1150, advance_paid: 0, cost_to_date: 300, advance_missing: true }], gas));
  t('Vertragstabelle: ohne Abschlag kein Saldo, der Hinweis', !!cells.querySelector('td[data-role="no-advance"]')
    && !cells.querySelector('tbody td.ton-info, tbody td.ton-ok, tbody td.ton-fehler'), norm(cells.textContent));
}

// ── v3.13.0 — Mietverhältnis ohne Preise (`price_missing`): kein Guthaben aus der ganzen Vorauszahlung ──
{
  const T = await import(`${JS}/views/tenancy.js`);
  const budget = { period_from: '2026-01-01', period_to: '2026-12-31', expected_eur: 0, prepaid_eur: 1560, projected_result_eur: -1560,
    suggested_prepayment_eur: 0, risk: null, assumptions: ['no_meters'], months: [], price_missing: true };
  b = frag(T.budgetCard(budget));
  t('Mietverhältnis ohne Preise: „Preis fehlt“, kein Guthaben, neutral', /Preis fehlt/.test(norm(b.querySelector('[data-role="tenancy-result"]').textContent))
    && !/Guthaben|1\.560,00/.test(norm(b.querySelector('[data-role="tenancy-result"]').textContent)) && !b.querySelector('[data-role="tenancy-result"].ton-ok')
    && !!b.querySelector('[data-role="tenancy-price-missing"]'), norm(b.textContent).slice(0, 300));
  b = frag(D.tenancyAnswerHtml(budget));
  t('Übersicht Miete ohne Preise: kein „reicht“, der Hinweis', !!b.querySelector('[data-role="rent-price-missing"]') && !b.querySelector('.ton-ok'), norm(b.textContent));
  // v3.13.0 — „Muss ich nachzahlen?“ mit nur dem Anfangsstand: die Zeile mit „Noch zu wenig Ablesungen“, kein Betrag
  b = money({ projected_end_balance: null, projection_missing: 'too_few_readings' });
  t('Einsteiger: nur der Anfangsstand nennt keinen Betrag', !!b.querySelector('[data-role="money-too-few"]') && !b.querySelector('.ton-ok, .ton-fehler')
    && /Noch zu wenig Ablesungen/.test(norm(b.textContent)), norm(b.textContent));
  b = frag(T.budgetCard({ ...budget, price_missing: undefined, projected_result_eur: -360, expected_eur: 1200 }));
  t('Gegenprobe: mit bekannten Kosten das Guthaben in Grün', !!b.querySelector('[data-role="tenancy-result"].ton-ok'), norm(b.textContent).slice(0, 200));
}

// ── Jede Stelle, die einen Saldo zeigt ───────────────────────────────
/**
 * Datei → wie sie ihn zeigt. `farbe`: Muster, das die Farbe belegt; `text`: bewusst nur Wort
 * (Satz in einem Hinweis, Bild, Papier), mit Grund. Alle anderen Dateien lesen keinen Saldo.
 */
const LISTE = {
  'views/utility.js': { farbe: /balanceHtml\(|uncertainRangeHtml\(|bv\.cls|cumView\.cls|yb\.cls|balance-col__value--credit/, wo: 'Kachel Abschläge, Saldo-Karte, Satz „Bis heute“, Vertragstabelle (auch Beendet), Monatstabelle, Tabelle unter dem Saldo-Verlauf' },
  'views/contracts-overview.js': { farbe: /uncertainRangeHtml\(|bv\.cls/, wo: 'Kosten & Verträge → Verträge & Abschläge' },
  'views/contracts-past.js': { farbe: /bv\.cls/, wo: 'Kosten & Verträge → Frühere Verträge' },
  'views/dashboard.js': { farbe: /uncertainRangeHtml\(|'ton-ok' : 'ton-fehler'/, wo: 'Übersicht: Muss ich nachzahlen? (Einsteiger)' },
  'views/forecast.js': { farbe: /balanceHtml\(|balView\.cls/, wo: 'Prognose im Detail: Kachel, Monatstabelle (die Werkstatt je Zähler ist mit v3.15.0 entfallen)' },
  'views/tenancy.js': { farbe: /rv\.cls|balanceView\(m\.balance_eur/, wo: 'Mietverhältnis: Ergebnis und Monatstabelle' },
  'views/report-print.js': { farbe: /data-saldo|saldoTon\(/, wo: 'Jahresbericht: Salden je Verbrauchsart' },
  'components/explainer.js': { text: 'Bild: Balken in der Farbe der Richtung (ex-gap--credit, ex-gap--due), der Satz darunter trägt das Wort' },
  'views/scenario-print.js': { text: 'Druck eines Szenarios im Jahresbericht: Wort und Betrag, Papier oft ohne Farbe' },
  'lib/heat-limit.js': { text: 'Satz im Hinweis zur Heizgrenze (vorher, nachher): Wort, keine Kennzahl' },
  'lib/ha-snippet.js': { text: 'Vorlage für Home Assistant: nennt das Feld, zeigt nichts' },
  'lib/billing-period.js': { text: 'Rechnet nur, zeigt nichts' },
  'lib/semantics.js': { farbe: /ton-ok/, wo: 'die Bausteine selbst' },
};
const FELD = /\b(current_balance|projected_end_balance|settle_balance|balance_running|scen_end_balance|base_end_balance|cumulative_balance|balance_eur|yearBalance|balance_path|balanceView|balanceWords|balances)\b/;
// ── v3.15.0 (F1052, #100) — Balkonkraftwerk: Ersparnis und Amortisation vorn (Startseite und Ansicht PV-Erzeugung) ──
// Keine Farbe (kein Saldo), keine eigene Rechnung: dieselben Felder wie die Karte „Amortisation“ (GET /api/pv-summary).
{
  const pb = { investment_eur: 480, commissioned_on: '2025-04-01', benefit_to_date_eur: 173.35, avg_benefit_12m_eur: 147.81,
    years_to_break_even: 3.2, break_even_ym: '2028-06', break_even_projected: true };
  const pvs = (o = {}) => ({ monthly: [], yearly: [{ year: new Date().getFullYear(), savings_eur: 96.4 }], payback: pb,
    self_consumption_assumed_pct: 70, plug_in: { meter_id: 'm_pv_balkon', investment_missing: false }, hints: [], ...o });
  const a = frag(D.plugInAnswerHtml(pvs()));
  // v3.15.0 (Feinschliff F2, Sichtung S1 des Maintainers) — gezeichnet wie die übrigen Antworten: Zeile der Liste mit dem
  // Symbol der Art, der Betrag in der Farbe für Geld, das zurückkommt (bis dahin ohne Farbe), die Annahme im ⓘ
  t('Startseite: Antwort „Hat sich das Balkonkraftwerk bezahlt gemacht?“ mit Ersparnis seit Inbetriebnahme, zurück voraussichtlich, Herkunft',
    norm(a.querySelector('h2')?.textContent) === 'Hat sich das Balkonkraftwerk bezahlt gemacht?'
    && norm(a.querySelector('[data-role="plug-in-saved"]')?.textContent).endsWith('gespart seit Inbetriebnahme')
    && !!a.querySelector('[data-role="plug-in-saved"] strong')
    // v3.15.0 (Feinschliff fs3) — „zurück …“ ist ein eigener Teil der Zeile; den Mittelpunkt davor setzt das CSS, nur in derselben Zeile
    && norm(a.querySelector('[data-role="plug-in-back"]')?.textContent) === `zurück voraussichtlich ${fmtMonth('2028-06')}`
    && a.querySelectorAll('li.dash-answer__row .punkt-reihe__teile > span').length === 2
    && /<\/span>\u2060<span data-role="plug-in-assumed">/.test(a.innerHTML)
    && norm(a.querySelector('[data-role="plug-in-assumed"] .info-btn')?.getAttribute('data-info-text')) === 'Eigenverbrauch angenommen mit 70 %'
    && a.querySelector('[data-role="plug-in-details"]')?.getAttribute('href') === '#/utility/pv_erzeugung', norm(a.textContent));
  t('… wie die anderen Antworten: Zeile mit Symbol der Art, Betrag in der Farbe für Geld zurück, keine Absätze',
    a.querySelectorAll('ul.dash-answer__list > li.dash-answer__row').length === 1
    && !!a.querySelector('li.dash-answer__row > .ico--art.art-pv_erzeugung')
    && a.querySelector('[data-role="plug-in-saved"]')?.classList.contains('ton-ok')
    && !a.querySelector('.ton-fehler') && a.querySelectorAll('p').length === 1, a.innerHTML.slice(0, 400));
  t('… keine Farbe, wenn nichts gespart ist', !frag(D.plugInAnswerHtml(pvs({ payback: { ...pb, benefit_to_date_eur: 0 } }))).querySelector('.ton-ok'));
  const reached = frag(D.plugInAnswerHtml(pvs({ payback: { ...pb, break_even_projected: false, break_even_ym: '2026-03' } })));
  t('… zurück seit, wenn erreicht', norm(reached.querySelector('[data-role="plug-in-back"]')?.textContent) === `zurück seit ${fmtMonth('2026-03')}`);
  const noPrice = frag(D.plugInAnswerHtml(pvs({ payback: null, plug_in: { meter_id: 'm_pv_balkon', investment_missing: true } })));
  t('… ohne Anschaffungspreis: Ersparnis des Jahres und „Anschaffungspreis eintragen“ in den Zählerdialog',
    !!noPrice.querySelector('[data-role="plug-in-saved-year"]') && !noPrice.querySelector('[data-role="plug-in-saved"]')
    && noPrice.querySelector('[data-role="plug-in-add-price"]')?.getAttribute('href') === '#/household/meters?art=pv_erzeugung&edit=m_pv_balkon',
    norm(noPrice.textContent));
  const noShare = frag(D.plugInAnswerHtml(pvs({ self_consumption_assumed_pct: null })));
  t('… ohne Anteil: der Satz und „Eigenverbrauch annehmen“, keine Ersparnis (sie wäre 0)', !!noShare.querySelector('[data-role="plug-in-share-missing"]')
    && !noShare.querySelector('[data-role="plug-in-saved"]') && !noShare.querySelector('[data-role="plug-in-assumed"]')
    && noShare.querySelector('[data-role="plug-in-add-share"]')?.getAttribute('href') === '#/household/utilities?field=pv_assumed_self_consumption_pct');
  t('… für Mitglieder ohne Links', !frag(D.plugInAnswerHtml(pvs({ payback: null }), { admin: false })).querySelector('a[data-role^="plug-in-add"]')
    && !frag(D.plugInAnswerHtml(pvs({ self_consumption_assumed_pct: null }), { admin: false })).querySelector('a[data-role^="plug-in-add"]'));
  t('… ohne den Fall (PV mit Einspeisezähler, keine PV) keine Antwort', D.plugInAnswerHtml(pvs({ plug_in: undefined })) === ''
    && D.plugInAnswerHtml(null) === '');
  const view = frag(U.plugInPaybackHtml(pvs(), { admin: true }));
  t('Ansicht PV-Erzeugung: Karte Amortisation (Investition, Nutzen, zurück voraussichtlich) und die Annahme',
    norm(view.querySelector('h2')?.textContent) === 'Amortisation' && norm(view.textContent).includes('Zurück voraussichtlich')
    && !!view.querySelector('[data-role="plug-in-assumed"]'), norm(view.textContent));
  const viewNoPrice = frag(U.plugInPaybackHtml(pvs({ payback: null }), { admin: true }));
  t('… ohne Anschaffungspreis der Satz mit Link in den Zählerdialog', viewNoPrice.querySelector('[data-role="plug-in-add-price"]')?.getAttribute('href')
    === '#/household/meters?art=pv_erzeugung&edit=m_pv_balkon');
  t('… ohne den Fall nichts', U.plugInPaybackHtml(pvs({ plug_in: undefined })) === '');

  // ── v3.15.1 (#155) — aus wie vielen Monaten hochgerechnet, welche Monate ohne Strompreis fehlen, mit dem Weg zum Vertrag
  const gapsOf = (o, m = {}) => ({ ...pb, months: 12, months_without_price: 0, months_without_readings: 0, ...o, ...m });
  const role = (el, r) => norm(el.querySelector(`[data-role="${r}"]`)?.textContent ?? '');
  const linkOf = (el) => el.querySelector('[data-role="payback-add-price"]')?.getAttribute('href') ?? '';
  const few = gapsOf({ months: 5 });
  const fA = frag(D.plugInAnswerHtml(pvs({ payback: few }))), fT = frag(D.plugInTileHtml(pvs({ payback: few }))), fC = frag(U.paybackCardHtml(few));
  t('Weniger als zwölf Monate: „aus 5 Monaten hochgerechnet“ in Antwort, Kachel und Karte',
    role(fA, 'plug-in-months') === 'aus 5 Monaten hochgerechnet' && role(fT, 'tile-plug-in-months') === 'aus 5 Monaten hochgerechnet'
    && role(fC, 'payback-months') === 'aus 5 Monaten hochgerechnet', [fA, fT, fC].map(x => norm(x.textContent)).join(' | '));
  t('… ein Monat in der Einzahl', role(frag(U.paybackCardHtml(gapsOf({ months: 1 }))), 'payback-months') === 'aus 1 Monat hochgerechnet');
  const full = gapsOf({});
  t('… zwölf Monate ohne Lücke: kein Hinweis', ![frag(D.plugInAnswerHtml(pvs({ payback: full }))), frag(D.plugInTileHtml(pvs({ payback: full }))), frag(U.paybackCardHtml(full))]
    .some(x => x.querySelector('[data-role$="-months"], [data-role^="payback-without"], [data-role$="-gaps"]')));
  const done = gapsOf({ months: 5, break_even_projected: false, break_even_ym: '2026-03' });
  t('… schon zurück: Antwort und Kachel rechnen nichts hoch', !role(frag(D.plugInAnswerHtml(pvs({ payback: done }))), 'plug-in-months')
    && !role(frag(D.plugInTileHtml(pvs({ payback: done }))), 'tile-plug-in-months'));
  const gap = gapsOf({ months: 10, months_without_price: 8 });
  const gA = frag(D.plugInAnswerHtml(pvs({ payback: gap }))), gT = frag(D.plugInTileHtml(pvs({ payback: gap }))), gC = frag(U.paybackCardHtml(gap));
  t('Monate ohne Strompreis: Satz und Weg zum Vertrag in Antwort und Karte', [gA, gC].every(x =>
    role(x, 'payback-without-price') === 'Ohne 8 Monate: Strompreis fehlt. Arbeitspreis im Vertrag eintragen' && linkOf(x) === '#/utility/strom/contracts'),
    `${role(gA, 'payback-without-price')} | ${role(gC, 'payback-without-price')}`);
  t('… in der Kachel eine kurze Zeile, die selbst der Link ist', role(gT, 'payback-without-price') === 'ohne 8 Monate: Strompreis fehlt'
    && norm(gT.querySelector('[data-role="payback-add-price"]')?.textContent) === 'ohne 8 Monate: Strompreis fehlt' && linkOf(gT) === '#/utility/strom/contracts');
  const unread = frag(U.paybackCardHtml(gapsOf({ months: 10, months_without_readings: 8 })));
  t('Vor der ersten Stromablesung: der andere Grund, ohne den Weg zum Vertrag', role(unread, 'payback-without-readings') === 'Ohne 8 Monate: Stromzähler nicht abgelesen.'
    && !linkOf(unread) && !unread.querySelector('[data-role="payback-without-price"]'));
  const none = gapsOf({ months: 0, months_without_price: 14, benefit_to_date_eur: 0, avg_benefit_12m_eur: null, years_to_break_even: null, break_even_ym: null, break_even_projected: false });
  const nA = frag(D.plugInAnswerHtml(pvs({ payback: none }))), nT = frag(D.plugInTileHtml(pvs({ payback: none }))), nC = frag(U.paybackCardHtml(none));
  t('Kein Monat bekannt: kein „0,00 €“, der Grund und der Weg zum Vertrag stehen da', !nA.querySelector('[data-role="plug-in-saved"]')
    && [nA, nT, nC].every(x => !/(?<![\d.,])0,00/.test(norm(x.textContent)) && linkOf(x) === '#/utility/strom/contracts')
    && norm(nT.querySelector('.kpi__value')?.textContent) === '–', [nA, nT, nC].map(x => norm(x.textContent)).join(' | '));
  const zero = gapsOf({ months: 0, benefit_to_date_eur: 0, avg_benefit_12m_eur: null, years_to_break_even: null, break_even_ym: null, break_even_projected: false });
  t('… noch gar keine Ablesung: 0,00 € wie bisher', /(?<![\d.,])0,00/.test(norm(frag(U.paybackCardHtml(zero)).textContent)));
  const yr = { year: new Date().getFullYear(), savings_eur: null, months_without_price: 3 };
  const yA = frag(D.plugInAnswerHtml(pvs({ payback: null, yearly: [yr] }))), yT = frag(D.plugInTileHtml(pvs({ payback: null, yearly: [yr] })));
  t('Ohne Anschaffungspreis: die Lücke des Jahres, daneben weiter „Anschaffungspreis eintragen“', role(yA, 'payback-without-price').startsWith('Ohne 3 Monate: Strompreis fehlt.')
    && !!yA.querySelector('[data-role="plug-in-add-price"]') && role(yT, 'payback-without-price') === 'ohne 3 Monate: Strompreis fehlt', norm(yA.textContent));

  // die Antwort steht in allen Stufen (Antworten der Übersicht) und die Karte vor dem Monatsbild, ohne Stufe
  const dsrc = readFileSync(resolve(JS, 'views', 'dashboard.js'), 'utf8');
  const usrc = readFileSync(resolve(JS, 'views', 'utility.js'), 'utf8');
  t('Übersicht: die Antwort in answersHtml (jede Stufe), aus pv_summary der Sammelanfrage', dsrc.includes("${plugInAnswerHtml(pv, { admin: sessionRole() !== 'member' })}")
    && dsrc.includes('renderBeginner(container, { utilities, datasets, todo, settings, summary, summaryError, pv: pvSummary })'));
  const iCard = usrc.indexOf('<div data-role="plug-in-payback">'), iChart = usrc.indexOf("utility.cards.monthlyChartGeneration");
  t('Ansicht: Amortisation vor dem Monatsbild und ohne data-min-level; in den PV-Extras nicht doppelt', iCard > 0 && iCard < iChart
    && !/data-role="plug-in-payback"[^>]*data-min-level/.test(usrc) && usrc.includes('if (p && !pv.plug_in) parts.push(paybackCardHtml(p));'));

  // ── v3.15.0 (E47) — zweiter Wert der Kachel „PV-Erzeugung“: „Gespart“ seit Inbetriebnahme mit Amortisation, ohne Preis „Gespart {Jahr}“
  const gen = { key: 'pv_erzeugung', label: 'PV-Erzeugung', accounting_kind: 'generation', consumption_unit: 'kWh', has_contracts: false };
  const rows = [{ ym: '2026-05', year: 2026, month: 5, kwh: 70, days: 31 }];
  const tileOf = (pvSummary, pvYear = null) => frag(D.artTileHtml({ utility: gen, consumption: { monthly_total: rows, meters: [] } }, { pvYear, pv: pvSummary }));
  const tl = tileOf(pvs());
  const w = tl.querySelector('[data-role="tile-plug-in"]');
  t('Kachel PV-Erzeugung: „Gespart“, Betrag wie die Antwort-Karte, „seit Inbetriebnahme“, „zurück voraussichtlich {Monat Jahr}“',
    !!w && norm(w.querySelector('.kpi__label')?.textContent) === 'Gespart'
    && norm(w.querySelector('.kpi__value')?.textContent) === norm(a.querySelector('[data-role="plug-in-saved"] strong')?.textContent)
    && norm(w.querySelector('.kpi__value')?.textContent) === norm(fmtEur(173.35))
    && norm(w.querySelector('[data-role="tile-plug-in-since"]')?.textContent) === 'seit Inbetriebnahme'
    && norm(w.querySelector('[data-role="tile-plug-in-back"]')?.textContent) === `zurück voraussichtlich ${fmtMonth('2028-06')}`
    && !w.querySelector('.ton-ok, .ton-fehler'), norm(w?.textContent ?? 'kein Wert'));
  t('… die Annahme steht nur im ⓘ, nicht als Zeile', norm(w?.querySelector('.info-btn')?.getAttribute('data-info-text')) === 'Eigenverbrauch angenommen mit 70 %'
    && !/angenommen/.test(norm(w?.textContent)));
  t('… zurück seit, wenn erreicht', norm(tileOf(pvs({ payback: { ...pb, break_even_projected: false, break_even_ym: '2026-03' } }))
    .querySelector('[data-role="tile-plug-in-back"]')?.textContent) === `zurück seit ${fmtMonth('2026-03')}`);
  const tNoPrice = tileOf(pvs({ payback: null, plug_in: { meter_id: 'm_pv_balkon', investment_missing: true } })).querySelector('[data-role="tile-plug-in"]');
  t('… ohne Anschaffungspreis: „Gespart {Jahr}“ mit der Ersparnis des Jahres, ohne Amortisation',
    norm(tNoPrice?.querySelector('.kpi__label')?.textContent) === `Gespart ${pvs().yearly[0].year}` && norm(tNoPrice?.querySelector('.kpi__value')?.textContent) === norm(fmtEur(96.4))
    && !tNoPrice.querySelector('[data-role="tile-plug-in-since"]') && !tNoPrice.querySelector('[data-role="tile-plug-in-back"]'), norm(tNoPrice?.textContent ?? 'kein Wert'));
  t('… ohne angenommenen Anteil kein zweiter Wert', !tileOf(pvs({ self_consumption_assumed_pct: null })).querySelector('[data-role="tile-plug-in"]')
    && D.plugInTileHtml(pvs({ self_consumption_assumed_pct: null })) === '');
  t('… ohne den Fall nichts (PV mit Einspeisezähler, keine Antwort von pv-summary)', D.plugInTileHtml(pvs({ plug_in: undefined })) === '' && D.plugInTileHtml(null) === ''
    && !tileOf(null).querySelector('[data-role="tile-plug-in"]'));
  const withFeedIn = tileOf(pvs({ plug_in: undefined }), { year: 2026, eigenverbrauchsquote: 0.4, autarkiequote: 0.3 });
  t('… PV mit Einspeisezähler wie bisher: „Eigenverbrauch {Jahr}“', !!withFeedIn.querySelector('[data-role="tile-self-use"]') && !withFeedIn.querySelector('[data-role="tile-plug-in"]'));
  t('… keine weitere Anfrage: die Kachel bekommt pv_summary der Sammelanfrage, plugInTileHtml fragt nichts',
    dsrc.includes('artTileHtml(d, { summary, tanks, pvYear, pv: pvSummary })')
    && !/api\./.test(dsrc.slice(dsrc.indexOf('export function plugInTileHtml'), dsrc.indexOf('export function plugInAnswerHtml'))));
  // die Doku sagt es in beiden Sprachen an ihrer Marke (die Tests darüber rechnen es nach)
  const claim = (rel) => (readFileSync(resolve(ROOT, rel), 'utf8').match(/<!-- doc-claim: plug-in-tile \(saldo-farbe\.test\.mjs\) -->([\s\S]*?)<!-- \/doc-claim -->/)?.[1] || '')
    .replace(/\*\*/g, '').replace(/\s+/g, ' ');
  const de = claim('docs/verstehen/12-pv.md'), en = claim('docs/en/verstehen/12-pv.md');
  t('Doku: Kachel „PV-Erzeugung“ beim Balkonkraftwerk (de, en)', ['„Gespart“', '„seit Inbetriebnahme“', '„zurück voraussichtlich …“', 'Ohne angenommenen Anteil bleibt der Platz leer', 'im ⓘ'].every(p => de.includes(p))
    && ['“Saved”', '“since commissioning”', '“paid back probably by …”', 'Without an assumed share the place stays empty', 'in the ⓘ'].every(p => en.includes(p)), `${de} | ${en}`);
}

// ── v3.15.0 (Feinschliff fs3) — Übersicht: Zeitraum einmal über der Reihe (A5-09), Arten ohne Vergleich in einer Zeile
// (A5-16), mit wem abgerechnet wird (A5-24), Mittelpunkt nur zwischen Teilen derselben Zeile, Einheit klein (A5-08) ──
{
  const B = await import(`${JS}/lib/blocks.js`);
  const W = 'Zeitraum: Jan. 2026 – Dez. 2026', V = 'Zeitraum: Dez. 2025 – Nov. 2026';
  const sw = D.sharedTileWindow;
  t('A5-09: der Zeitraum der Mehrheit steht über der Reihe, abweichende in der Kachel',
    sw([W, W, V, W]).shared === W && sw([W, W, V, W]).own === 1 && sw([W, W]).own === 0 && sw([W, '', W]).own === 0);
  t('A5-09: allein oder lauter verschiedene Zeiträume bleiben in den Kacheln (Abrechnungsjahr je Art)',
    sw([W]).shared === null && sw([W]).own === 1 && sw([W, V]).shared === null && sw([W, V]).own === 2 && sw([]).shared === null);
  t('A5-09: ohne Mehrheit (Gleichstand, zwei von acht) bleibt alles in den Kacheln',
    sw([V, W, W, V]).shared === null && sw([V, W, W, V]).own === 4 && sw([W, W, 'a', 'b', 'c', 'd', 'e', 'f']).shared === null);
  const head = frag(D.tilesWindowHtml(sw([W, W, V])));
  const dsrc0 = readFileSync(resolve(JS, 'views/dashboard.js'), 'utf8');
  t('A5-09: der gemeinsame Zeitraum im Kopf der Reihe, gezeichnet aus denselben Sätzen wie die Kacheln',
    head.querySelector('.art-bereich__kopf, [data-role="tiles-window"].dash-window')?.textContent === W && D.tilesWindowHtml(sw([W, V])) === ''
    && /const tileWin = sharedTileWindow\(datasets\.map\(artWindowText\)\);/.test(dsrc0)
    && /<div class="art-bereich__kopf">[\s\S]{0,400}\$\{tilesWindowHtml\(tileWin\)\}[\s\S]{0,200}tileSets\.map\(d => artTileHtml\(d,/.test(dsrc0));
  const rows = ['2026-01', '2026-02', '2026-03'].map(ym => ({ ym, kwh: 500, cost: 60, days: 30 }));
  const gasT = { ...gas, reading_kind: 'counter' };
  const tile = (o) => frag(D.artTileHtml({ utility: gasT, consumption: { monthly_total: rows, meters: [] }, ...o }));
  const own = D.artWindowText({ utility: gasT, consumption: { monthly_total: rows } });
  t('A5-09: Kachel mit dem gemeinsamen Zeitraum ohne eigene Zeile, der Platz bleibt, solange eine Nachbarin abweicht',
    /^Zeitraum: /.test(own) && !tile({ sharedWindow: own }).querySelector('.dash-window')
    && !!tile({ sharedWindow: own }).querySelector('.art-kachel__zeit[data-role="tile-window-shared"]')
    && !tile({ sharedWindow: own, sharedOnly: true }).querySelector('.art-kachel__zeit')
    && tile({ sharedWindow: W }).querySelector('.dash-window')?.textContent === own
    && tile({}).querySelector('.dash-window')?.textContent === own, own);
  const v = tile({}).querySelector('.kpi__value');
  t('A5-08: Art-Kachel mit kleiner Einheit, als Text unverändert', v?.querySelector('.kpi__unit')?.textContent === 'kWh'
    && norm(v.textContent) === norm(fmt.unit(1500, 'kWh')), v?.innerHTML);
  // A5-16 — je Grund eine Zeile; drei Arten mit demselben Grund in einer, der Grund im ⓘ
  const strom = { ...gasT, key: 'strom', label: 'Strom' }, pvE = { ...gasT, key: 'pv_erzeugung', label: 'PV-Erzeugung' };
  const few = 'dashboard.beginner.trend.fewMeasured', none = 'dashboard.beginner.trend.none';
  const one = frag(`<ul>${D.trendNoneLines([{ u: gasT, key: few }, { u: strom, key: few }, { u: pvE, key: few }]).join('')}</ul>`).querySelectorAll('li');
  t('A5-16: drei Arten mit demselben Grund in einer Zeile, Grund im ⓘ (am Wort gehalten, U+2060)', one.length === 1 && one[0].dataset.count === '3'
    && norm(one[0].textContent) === 'Gas, Strom, PV-Erzeugung: noch kein Vergleich\u2060' && /\u2060<button type="button" class="info-btn"/.test(one[0].innerHTML)
    && /^Zu wenige gemessene Monate zum Vergleichen\./.test(one[0].querySelector('.info-btn')?.getAttribute('data-info-text') || '')
    && one[0].querySelectorAll('.dash-answer__icons .ico').length === 3, norm(one[0]?.textContent));
  const two = [...frag(`<ul>${D.trendNoneLines([{ u: gasT, key: few }, { u: strom, key: none }, { u: pvE, key: few }]).join('')}</ul>`).querySelectorAll('li')]
    .map(x => norm(x.textContent));
  t('A5-16: je Grund eine Zeile, eine Art allein mit ihrem ganzen Satz', two.length === 2 && two[0] === 'Gas, PV-Erzeugung: noch kein Vergleich\u2060'
    && two[1] === 'Strom: Noch kein Vorjahr zum Vergleichen.' && D.trendNoneLines([]).length === 0, two.join(' | '));
  // A5-24 — mit wem abgerechnet wird, unter dem Titel
  const rent = frag(D.tenancyAnswerHtml({ projected_result_eur: -37 }) + D.tenancyAnswerHtml({ price_missing: true }));
  t('A5-24: „Reicht die Vorauszahlung?“ nennt die Nebenkostenabrechnung, auch ohne Preise',
    [...rent.querySelectorAll('h2 + .card__unter[data-role="rent-partner"]')].map(p => p.textContent).join('|') === 'bei der Nebenkostenabrechnung|bei der Nebenkostenabrechnung');
  const dsrc = readFileSync(resolve(JS, 'views/dashboard.js'), 'utf8');
  t('A5-24: „Reicht mein Abschlag?“ nennt den Versorger, in jeder Stufe', /id="dash-a-money">[^\n]*<\/h2>\n\s*\$\{partnerLineHtml\('dashboard\.beginner\.money\.sub', 'money-partner'\)\}/.test(dsrc));
  // Mittelpunkt — Teile als eigene Elemente, der Punkt kommt aus dem CSS; leere Teile fallen weg
  const parts = frag(B.partsHtml(['<b>a</b>', '', 'b', null, 'c'], { cls: 'x y', role: 'z' }));
  t('Mittelpunkt: partsHtml', parts.querySelectorAll('.punkt-reihe.x.y[data-role="z"] > .punkt-reihe__teile > span').length === 3 && !/·/.test(parts.textContent)
    && B.partsHtml([]).includes('punkt-reihe__teile'), parts.innerHTML);
  const byKey = new Map([['gas', gas]]);
  const prov = frag(`<ul>${D.beginnerMoneyLines([{ utility: 'gas', name: 'Keller', contract: { projected_end_balance: 389, period_last_day: '2026-12-31', price_missing_days: 14 } }], byKey).join('')}</ul>`);
  const pp = [...prov.querySelectorAll('.punkt-reihe__teile > span')].map(s => norm(s.textContent));
  t('Mittelpunkt: Antwortzeile mit Tagen ohne Preis in vier Teilen, ohne „·“ im Text', pp.length === 4 && !/·/.test(prov.textContent)
    && /^Gas: /.test(pp[0]) && pp[1] === 'Preis fehlt für 14 Tage' && /^Abrechnung am /.test(pp[3]), pp.join(' | '));
  const miss = frag(`<ul>${D.beginnerMoneyLines([{ utility: 'gas', contract: { projected_end_balance: 1, price_missing: true } },
    { utility: 'gas', contract: { projected_end_balance: 1, advance_missing: true } }], byKey).join('')}</ul>`);
  // Doku 12-pv.md § 13 (DE, EN): die Namen der Kacheln, des Aufklappers und der Liste wie im Katalog der Sprache
  for (const [lang, rel, q] of [['de', 'docs/verstehen/12-pv.md', ['„', '“']], ['en', 'docs/en/verstehen/12-pv.md', ['“', '”']]]) {
    const cat = JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', `${lang}.json`), 'utf8'));
    const get = (k) => k.split('.').reduce((a, p) => a?.[p], cat);
    const sec = (readFileSync(resolve(ROOT, rel), 'utf8').match(/<!-- doc-claim: feed-in-payout-tiles \(saldo-farbe\.test\.mjs\) -->([\s\S]*?)<!-- \/doc-claim -->/)?.[1] || '')
      .replace(/\*\*/g, '').replace(/\s+/g, ' ');
    const names = ['utility.tiles.payouts', 'utility.balance.colOpenFeedIn', 'utility.balance.subReclaim', 'utility.tiles.details',
      'utility.balance.colConsumedFeedIn', 'utility.balance.colPaidFeedIn', 'feedInPayouts.title'].map(get);
    const missing = names.filter(n => !sec.includes(`${q[0]}${n}${q[1]}`));
    t(`Doku 12-pv.md § 13 (${lang}): Kacheln, Aufklapper und Liste heißen wie in der App`, !!sec && missing.length === 0, missing.join(' | '));
  }
  t('Mittelpunkt: „Preis fehlt“ und „Kein Abschlag“ mit dem Weg als eigenem Teil', miss.querySelectorAll('li .punkt-reihe__teile > span').length === 4
    && miss.querySelectorAll('li .punkt-reihe__teile > span > a.small[href="#/utility/gas/contracts"]').length === 2 && !/·/.test(miss.textContent), norm(miss.textContent));
}

const walk = (d) => readdirSync(d).flatMap(f => { const p = resolve(d, f); return statSync(p).isDirectory() ? walk(p) : p.endsWith('.js') ? [p] : []; });
const gefunden = new Set();
for (const p of walk(JS)) {
  const rel = relative(JS, p);
  const src = readFileSync(p, 'utf8').replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '');
  if (!FELD.test(src) || rel === 'api.js') continue;
  gefunden.add(rel);
  const e = LISTE[rel];
  t(`Saldo-Stelle steht in der Liste: ${rel}`, !!e);
  if (e?.farbe) t(`${rel}: zeigt die Farbe des Vorzeichens`, e.farbe.test(src));
}
for (const k of Object.keys(LISTE)) t(`Eintrag noch nötig: ${k}`, gefunden.has(k));

console.log(`\n  saldo-farbe: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
