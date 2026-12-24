// =====================================================================
// v3.14.0 (Paket D4b, W2-31) — Saldo-Karte mit Tagen ohne Arbeitspreis, ohne Server: die Zeilen des Vertragsstatus aus
// tests/fixtures/price-missing-days-card.json (PriceMissingDaysBalanceTest prüft, dass der Server sie so rechnet).
//   - der Betrag bleibt als vorläufiger Saldo, ohne „Nachzahlung“ oder „Guthaben“, ohne Pfeil, Farbe, Spanne und Rat;
//   - daneben „Preis fehlt für n Tage“, darunter ein Satz, warum der Saldo vorläufig ist;
//   - rechnet eine Abrechnung zwei Verträge ab, zählen die Tage beider Teile;
//   - ohne Tage ohne Preis bleibt die Karte, wie sie war.
//
// Aufruf: node tests/saldo-tage-ohne-preis.test.mjs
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

const { initI18n, tp, t: tr } = await import(`${JS}/lib/i18n.js`);
const { fmt } = await import(`${JS}/lib/format.js`);
const fmtEur = (n) => fmt.eur(n).replace(/\s+/g, ' ');
const U = await import(`${JS}/views/utility.js`);
const FX = JSON.parse(readFileSync(resolve(ROOT, 'tests', 'fixtures', 'price-missing-days-card.json'), 'utf8'));
const card = (row) => { const h = document.createElement('div'); h.innerHTML = U.balanceCard(row, FX.utility); return h; };
const txt = (h, sel) => h.querySelector(sel)?.textContent.replace(/\s+/g, ' ').trim() ?? '';
const all = (h) => h.textContent.replace(/\s+/g, ' ');
const { f1, settle, plain } = FX.cases;
const WORDS = /Nachzahlung|Guthaben|zu wenig gezahlt|zu viel gezahlt/;
const around = (s) => { const i = s.search(WORDS); return i < 0 ? '' : s.slice(Math.max(0, i - 120), i + 40); };

await initI18n('de');
console.log('Preis ab 15.01. (14 Tage ohne Preis)');
let h = card(f1);
t('kein Wort „Nachzahlung“ oder „Guthaben“ auf der ganzen Karte', !WORDS.test(all(h)), around(all(h)));
const cur = h.querySelector('[data-role="balance-current"]');
t('der Betrag bleibt: gemessener Saldo 243,29 €', txt(h, '[data-role="balance-current"]') === '243,29 €', txt(h, '[data-role="balance-current"]'));
t('ohne Farbe des Vorzeichens', !cur.className.includes('--due') && !cur.className.includes('--credit'), cur.className);
t('daneben „Preis fehlt für 14 Tage“', txt(h, '[data-role="balance-price-missing-days"]') === 'Preis fehlt für 14 Tage', txt(h, '[data-role="balance-price-missing-days"]'));
t('nicht „Preis fehlt“ ohne Betrag (der Vertrag hat einen Preis)', !cur.hasAttribute('data-price-missing'));
const v = h.querySelector('.balance-verdict');
t('Erwartet bei Abrechnung: vorläufig, ohne Pfeil und Farbe', v?.dataset.role === 'verdict-provisional' && v.classList.contains('balanced')
  && txt(h, '.balance-verdict__verdict') === 'Vorläufig' && !/[↑↓→]/.test(txt(h, '.balance-verdict__label')), `${v?.className} ${txt(h, '.balance-verdict')}`);
t('der erwartete Betrag auf den Euro (die Schätzung ist unsicher)', txt(h, '.balance-verdict__value') === '≈ 389 €', txt(h, '.balance-verdict__value'));
t('keine Spanne in Worten, kein Rat zum Abschlag, kein Band', !h.querySelector('[data-role="verdict-range"]') && !h.querySelector('[data-role="balance-uncertain"]')
  && !h.querySelector('[data-role="balance-band"]') && !h.querySelector('.balance-suggest:not(.muted)'));
t('Zeile „Seit …“: der Betrag vorläufig, ohne Wort', /^Bis heute geschätzt: 285,28 € \(vorläufig\)\./.test(txt(h, '[data-role="balance-estimate-today"]')),
  txt(h, '[data-role="balance-estimate-today"]'));
t('ein Satz, warum der Saldo vorläufig ist', txt(h, '[data-role="balance-price-missing-days"].balance-suggest, p[data-role="balance-price-missing-days"]')
  === tp('utility.balance.priceMissingDays', 14, { count: 14 }), txt(h, 'p[data-role="balance-price-missing-days"]'));
t('Saldo-Verlauf: je Monat mit Vorzeichen in Kundensicht, ohne Wort (Januar +8,71 €)', /Jan\. 2026\s*66,29 €\s*75,00 €\s*\+8,71 €/.test(all(h)), all(h).match(/Jan\. 2026.{0,40}/)?.[0]);
t('der Satz steht unter der Zeile „Seit …“',h.querySelector('[data-role="balance-estimate-today"]')?.nextElementSibling?.dataset.role === 'balance-price-missing-days');

// sichere Schätzung mit Vorschlag (Zeile erfunden aus F1): vorläufig kein Rat zum Abschlag, ohne Tage schon
const sure = { projection_uncertain: null, suggested_advance: 120, current_advance_amount: 75 };
t('kein Rat zum Abschlag, solange Tage ohne Preis im Saldo liegen', !card({ ...f1, ...sure }).querySelector('.balance-suggest:not(.muted)')
  && !!card({ ...plain, ...sure }).querySelector('.balance-suggest:not(.muted)'));

console.log('Eine Abrechnung, zwei Verträge (14 + 9 Tage)');
h = card(settle);
t('kein Wort „Nachzahlung“ oder „Guthaben“, auch nicht am anderen Vertrag', !WORDS.test(all(h)), around(all(h)));
t('die Tage beider Teile', txt(h, '[data-role="balance-price-missing-days"]') === 'Preis fehlt für 23 Tage', txt(h, '[data-role="balance-price-missing-days"]'));
t('die Summe der Abrechnung vorläufig', txt(h, '.balance-verdict__value') === '≈ 361 €' && txt(h, '.balance-verdict__verdict') === 'Vorläufig', txt(h, '.balance-verdict'));
t('der andere Vertrag mit Betrag ohne Wort', /zählt auch den Vertrag vom 01\.01\.2026 bis 30\.06\.2026 mit: [0-9.,]+ €\./.test(all(h)), all(h).match(/zählt auch.{0,80}/)?.[0]);

console.log('W2-43: Lücken aller Teile einer Abrechnung (settle_gaps, Zeile erfunden aus „settle“ ohne Tage ohne Preis)');
// Den Fall gibt es am Server heute nicht (Zeiträume haben kein Abrechnungsjahr). Lücke April 33,00 € nur im früheren Teil:
// gemessen 214,55 + Zeile „Seit …“ (Verbrauch 238,19 − 33,00 = 205,19 + Grundpreis 28,80 − Abschläge 225,00 = 8,99) + 33,00
// = 256,54 € = Saldo heute der Abrechnung
const april = { from: '2026-04-01', until: '2026-04-30', days: 30, energy_cost: 33 };
h = card({ ...settle, settle_price_missing_days: undefined, price_missing_days: undefined, estimated_gaps: undefined, settle_gaps: [april] });
t('der Satz nennt die Lücke des anderen Teils', txt(h, '[data-role="balance-gaps"]') === 'Darin geschätzt: 33,00 € für 01.04.2026 bis 30.04.2026, für diese Tage fehlt ein Zeitraum.',
  txt(h, '[data-role="balance-gaps"]'));
t('die Zeile „Seit …“ rechnet ohne sie (Verbrauch 205,19 €), die drei Teile gehen auf', /^Bis heute geschätzt: 256,54 € zu wenig gezahlt\. .*Verbrauch 205,19 € \(geschätzt\) und Grundpreis 28,80 €, dagegen Abschläge 225,00 €\.$/
  .test(txt(h, '[data-role="balance-estimate-today"]')) && Math.abs(214.55 + (205.19 + 28.80 - 225.00) + 33 - 256.54) < 0.005, txt(h, '[data-role="balance-estimate-today"]'));
const own = card({ ...f1, settle_gaps: [april] });
t('ohne Summe der Abrechnung: nur die Lücken des Vertrags', !own.querySelector('[data-role="balance-gaps"]'));

console.log('Gegenstück: Preis ab 01.01.');
h = card(plain);
t('Urteil wie bisher (E79: über den Abschlag)', /Abschlag reicht nicht|fehlen/.test(all(h)) && h.querySelector('.balance-verdict')?.dataset.role !== 'verdict-provisional');
t('kein Satz zu Tagen ohne Preis', !h.querySelector('[data-role="balance-price-missing-days"]'));

// ── v3.14.0 (Nachtrag W2-50): Übersicht „Bekomme ich Geld zurück?“, Vertragsübersicht, Tonwert der Druckansicht ──
const D = await import(`${JS}/views/dashboard.js`);
const O = await import(`${JS}/views/contracts-overview.js`);
const P = await import(`${JS}/views/report-print.js`);
const ug = { ...FX.utility, label: 'Gas', icon: '🔥' };
const byKey = new Map([['gas', ug]]);
const money = (contract) => { const ul = document.createElement('ul'); ul.innerHTML = D.beginnerMoneyLines([{ utility: 'gas', name: 'Heizraum', contract }], byKey).join(''); return ul; };
// Zeilen aus /api/summary `contract` (FX.summary, vom Server geprüft in PriceMissingDaysBalanceTest): dort sind
// `price_missing_days` schon die Tage der Summe (`settle_balance` = `projected_end_balance_total`)
const S = FX.summary;
console.log('Übersicht: Bekomme ich Geld zurück?');
let ul = money(S.f1);
t('Nachzahlung mit Tagen ohne Preis: ≈ 389 € (vorläufig), Tage, Weg zum Vertrag, kein Wort, keine Farbe',
  txt(ul, '[data-role="money-provisional"]') === '≈ 389 € (vorläufig)' && txt(ul, '[data-role="money-price-missing-days"]') === 'Preis fehlt für 14 Tage'
  && ul.querySelector('a')?.getAttribute('href') === '#/utility/gas/contracts' && !/zurück|Nachzahlung|Guthaben/.test(all(ul))
  && !ul.querySelector('.ton-ok, .ton-fehler, [data-role="money-band"], [data-role="money-uncertain"]'), all(ul));
ul = money({ projected_end_balance: -790.12, projection_band: { low: -803, high: -776, half: 13.5, weather: 0 }, period_last_day: '2026-12-31', price_missing_days: 14 });
t('Guthaben mit Tagen ohne Preis: ohne „zurück“, ohne Breite', txt(ul, '[data-role="money-provisional"]') === '≈ 790 € (vorläufig)'
  && !/zurück|Guthaben/.test(all(ul)) && !ul.querySelector('.ton-ok, [data-role="money-band"]'), all(ul));
ul = money(S.settle);
t('zwei Verträge einer Abrechnung: die Summe (≈ 361 €, nicht B mit 189 €) und 23 Tage', txt(ul, '[data-role="money-provisional"]') === '≈ 361 € (vorläufig)'
  && txt(ul, '[data-role="money-price-missing-days"]') === 'Preis fehlt für 23 Tage', all(ul));
ul = money(S.plain);
t('ohne Tage wie bisher: die unsichere Schätzung als Spanne in Worten', /ca\. 235 € fehlen bis ca\. 633 € fehlen \(unsicher\)/.test(all(ul))
  && !ul.querySelector('[data-role="money-provisional"], [data-role="money-price-missing-days"]'), all(ul));
ul = money({ projected_end_balance: 434.07, period_last_day: '2026-12-31' });
t('ohne Tage, sichere Schätzung: „rund 434 € fehlen“, ruhig statt rot (E79)', /rund 434 € fehlen/.test(all(ul)) && !!ul.querySelector('.ton-info') && !ul.querySelector('.ton-fehler'), all(ul));
ul = money({ projected_end_balance: -790.12, period_last_day: '2026-12-31', price_missing: true, price_missing_days: 14 });
t('ganz ohne Preis bleibt „Preis fehlt“ (Tage daneben zählen nicht)', !!ul.querySelector('[data-role="money-price-missing"]') && !ul.querySelector('[data-role="money-provisional"]'));

console.log('Vertragsübersicht: erwarteter Saldo');
const block = (row) => { const h = document.createElement('div'); h.innerHTML = O.meterBlock(ug, { id: 'm_gas', name: 'Heizraum' }, [row], false); return h; };
let ob = block(f1);
t('Tage ohne Preis: ≈ 389 € (vorläufig) und die Tage, kein Wort, keine Farbe, keine Spanne',
  /^Erwartet zum 31\.12\.2026: ≈ 389 € \(vorläufig\) Preis fehlt für 14 Tage$/.test(txt(ob, '[data-role="expected-provisional"]'))
  && !/Nachzahlung|Guthaben/.test(all(ob)) && !ob.querySelector('[data-role="expected-range"], [data-role="expected-band"], .contract-overview__expected .ton-ok, .contract-overview__expected .ton-fehler'),
  txt(ob, '.contract-overview__expected'));
ob = block({ ...plain, projected_end_balance: -790.12, projection_uncertain: null, projection_band: null, price_missing_days: 14 });
t('Guthaben mit Tagen ohne Preis: auf den Cent, ohne Wort', txt(ob, '[data-role="expected-provisional"] strong') === '790,12 € (vorläufig)' && !/Guthaben/.test(all(ob)),
  txt(ob, '.contract-overview__expected'));
ob = block(settle);
t('zwei Verträge einer Abrechnung: Summe und die Tage beider Teile', /≈ 361 € \(vorläufig\) Preis fehlt für 23 Tage$/.test(txt(ob, '[data-role="expected-provisional"]')),
  txt(ob, '.contract-overview__expected'));
ob = block(plain);
t('ohne Tage wie bisher: Spanne der unsicheren Schätzung', !ob.querySelector('[data-role="expected-provisional"]') && !!ob.querySelector('[data-role="expected-range"]'));

t('ganz ohne Preis (price_missing) ist nichts vorläufig: Karte und Vertragsübersicht wie bisher', !card({ ...f1, price_missing: true }).querySelector('[data-role="verdict-provisional"]')
  && !block({ ...f1, price_missing: true }).querySelector('[data-role="expected-provisional"]'));

// ── v3.14.0 (Korrektur vor dem Release): „Wohin geht mein Geld?“ und die Vertragsübersicht ganz ohne Preis ──
const EX = await import(`${JS}/components/explainer.js`);
const fig = (row) => { const h = document.createElement('div'); h.innerHTML = EX.moneyHtml(row, { color: '#123456' }); return h; };
const cap = (h) => txt(h, '.explainer__text');
console.log('Wohin geht mein Geld? (Seite der Verbrauchsart, Übersicht)');
let g = fig(f1);
t('Tage ohne Preis: kein Wort „Nachzahlung“ oder „Guthaben“, keine Spanne in Worten', !WORDS.test(all(g)) && !/je nach|zwischen/.test(cap(g)), cap(g));
t('… der Betrag vorläufig wie die Karte (≈ 389 €), dazu der Satz, warum', cap(g).includes('Das ergibt ≈ 389 € (vorläufig).')
  && cap(g).endsWith(tp('utility.balance.priceMissingDays', 14, { count: 14 })), cap(g));
t('… keine rote oder grüne Lücke im Bild', !g.querySelector('.ex-gap--due, .ex-gap--credit'));
t('… die Kosten als Betrag, nicht als Spanne', !/ bis /.test(txt(g, 'svg')), txt(g, 'svg'));
// sichere Schätzung mit Breite (Zeile erfunden aus F1): ohne Breite in Worten und ohne Lücke im Bild, auf den Euro wie die Karte
g = fig({ ...f1, projection_uncertain: null, projection_band: { low: 370, high: 410, half: 20, level_pct: 80, estimated_days: 60, weather: 12, model: 15 } });
t('… mit Breite: ohne „je nach“, ohne Lücke, ≈ 389 € (vorläufig)', !/je nach|Guthaben|Nachzahlung/.test(cap(g)) && cap(g).includes('Das ergibt ≈ 389 € (vorläufig).')
  && !g.querySelector('.ex-gap--due, .ex-gap--credit'), cap(g));
g = fig(settle);
t('zwei Verträge einer Abrechnung: die Summe vorläufig, der andere Vertrag ohne Wort, die Tage beider Teile', !WORDS.test(all(g))
  && cap(g).includes('Das ergibt ≈ 361 € (vorläufig).') && /derselben Abrechnung mit [0-9.,]+ €\./.test(cap(g))
  && cap(g).endsWith(tp('utility.balance.priceMissingDays', 23, { count: 23 })), cap(g));
g = fig({ ...f1, price_missing: true });
// Handrechnung: ohne Arbeitspreis enthalten die Kosten keine Verbrauchskosten, ein Betrag dafür wäre zu niedrig
t('ganz ohne Preis: „Preis fehlt“ statt Kosten und Ergebnis, kein Betrag dafür', txt(g, 'svg').includes('Preis fehlt')
  && cap(g) === tr('priceMissing.contract') && !/Das ergibt|kosten voraussichtlich/.test(all(g)) && !WORDS.test(all(g))
  && !g.querySelector('.ex-gap--due, .ex-gap--credit, .ex-bar--estimate'), all(g));
t('… die gezahlten Abschläge bleiben im Bild', txt(g, 'svg').includes(fmtEur(Number(f1.balance_path.slice(-1)[0].paid))), txt(g, 'svg'));
g = fig(plain);
t('Gegenstück ohne Tage: Urteil wie bisher (E79: „fehlen“)', /fehlen/.test(cap(g)) && !cap(g).includes('(vorläufig)'), cap(g));
// die Ansichten-Referenz (DE und EN) beschreibt den Satz so, wie die App ihn schreibt (Lektion 99)
const doc = (rel) => readFileSync(resolve(ROOT, rel), 'utf8').replace(/\s+/g, ' ');
t('Referenz der Ansichten: „Das ergibt ≈ … (vorläufig).“ und „Preis fehlt“ bei den Kosten', doc('docs/referenz/ansichten.md').includes('(„Das ergibt ≈ … (vorläufig).“')
  && doc('docs/referenz/ansichten.md').includes('ganz ohne Arbeitspreis steht bei den Kosten „Preis fehlt“')
  && doc('docs/en/referenz/ansichten.md').includes('(“That makes ≈ … (provisional).”'));

console.log('Vertragsübersicht: ganz ohne Preis');
ob = block({ ...f1, price_missing: true });
t('„Preis fehlt“ mit Weg zum Vertrag statt „Nachzahlung ≈ …“', /^Erwartet zum 31\.12\.2026: Preis fehlt Arbeitspreis im Vertrag eintragen$/.test(txt(ob, '[data-role="expected-price-missing"]'))
  && ob.querySelector('[data-role="expected-price-missing"] a')?.getAttribute('href') === '#/utility/gas/contracts'
  && !/€/.test(txt(ob, '.contract-overview__expected')) && !WORDS.test(all(ob)), txt(ob, '.contract-overview__expected'));
ob = block({ ...plain, price_missing: true });
t('… auch bei unsicherer Schätzung (keine Spanne)', !!ob.querySelector('[data-role="expected-price-missing"]') && !ob.querySelector('[data-role="expected-range"]'));
const feed = document.createElement('div');
feed.innerHTML = O.meterBlock({ ...ug, key: 'pv_einspeisung', accounting_kind: 'feed_in' }, { id: 'm_pv', name: 'Dach' }, [{ ...f1, price_missing: true }], false);
t('… nicht bei der Einspeisung (sie braucht keinen Arbeitspreis)', !feed.querySelector('[data-role="expected-price-missing"]'));

console.log('Druckansicht: Tonwert des Saldos');
t('vorläufig ohne Tonwert, sonst nach dem Vorzeichen', P.saldoTon({ projected_end_balance: 389.36, price_missing_days: 14 }) === ''
  && P.saldoTon({ projected_end_balance: -790, price_missing_days: 14 }) === '' && P.saldoTon({ projected_end_balance: 389.36 }) === 'ton-info'
  && P.saldoTon({ projected_end_balance: -790 }) === 'ton-ok');

await initI18n('en');
console.log('Englisch');
h = card(f1);
t('der Satz auf Englisch', txt(h, 'p[data-role="balance-price-missing-days"]').startsWith('Price missing for 14 days: for these days the balance contains no consumption costs'),
  txt(h, 'p[data-role="balance-price-missing-days"]'));
t('vorläufig auf Englisch', txt(h, '.balance-verdict__verdict') === 'Provisional', txt(h, '.balance-verdict__verdict'));
ul = money(S.f1);
// v3.15.0 (Feinschliff fs3) — die Teile der Zeile einzeln; den Mittelpunkt dazwischen setzt das CSS (`.punkt-reihe`)
const teile = (el) => [...el.querySelectorAll('.punkt-reihe__teile > span')].map(s => s.textContent.replace(/\s+/g, ' ').trim()).join(' · ');
t('Übersicht auf Englisch', /^≈ €389 \(provisional\) · Price missing for 14 days · Enter the unit price in the contract · bill on 31\/12\/2026$/.test(teile(ul).replace(/^Gas:\s*/, ''))
  && ul.querySelectorAll('.punkt-reihe__teile > span').length === 4 && !/·/.test(ul.textContent), teile(ul));
ob = block(f1);
t('Vertragsübersicht auf Englisch', txt(ob, '[data-role="expected-provisional"]') === 'Expected on 31/12/2026: ≈ €389 (provisional) Price missing for 14 days',
  txt(ob, '[data-role="expected-provisional"]'));
g = fig(f1);
t('Wohin geht mein Geld? auf Englisch: vorläufig, ohne Wort', !/credit|additional payment|between/.test(cap(g)) && cap(g).includes('That makes ≈ €389 (provisional).'), cap(g));
g = fig({ ...f1, price_missing: true });
t('… ganz ohne Preis auf Englisch', txt(g, 'svg').includes('Price missing') && cap(g) === tr('priceMissing.contract') && !/That makes/.test(cap(g)), all(g));
ob = block({ ...f1, price_missing: true });
t('Vertragsübersicht ganz ohne Preis auf Englisch', txt(ob, '[data-role="expected-price-missing"]') === 'Expected on 31/12/2026: Price missing Enter the unit price in the contract',
  txt(ob, '[data-role="expected-price-missing"]'));

for (const lang of ['fr', 'it', 'es', 'pt', 'nl']) {
  await initI18n(lang);
  const s = txt(card(f1), 'p[data-role="balance-price-missing-days"]');
  t(`${lang}: Satz ohne Platzhalter, mit der Zahl`, !!s && !/[{}]/.test(s) && s.includes('14'), s);
}

console.log(`\n${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
