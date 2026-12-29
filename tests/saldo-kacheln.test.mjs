// =====================================================================
// v3.15.0 (a4, E49, E76 R6) — Kopf der Saldo-Karte als Kacheln, der eine Aufklapper, Vermerk „ausgeglichen am …“.
//
//   1. Kacheln: Ergebnis zuerst (am Handy oben, A5-03), dann Stand, Abschlag, Frist, nächster Schritt; jede mit Zahl
//      oder Datum und einem Satz, für jeden Zustand der Karte (vorläufig, zu wenig Ablesungen, unsicher, Einspeisung,
//      Frist verpasst, Folgevertrag, nichts zu tun). Rechenweg und Hinweise im Aufklapper, der Saldo-Verlauf sichtbar.
//   2. Aufklapper (lib/blocks.js): zu beim ersten Aufruf, gemerkt nach dem Klick (nur dann), wireFolds mehrfach ohne
//      doppeltes Umschalten, Abschnitte unter einer Suchseite (wireBlocks) bedient diese.
//   3. Vermerk an beendeten Verträgen (Vertragsstatus `settled_by_hand`): Frühere Verträge und Vertragstabelle.
// Beträge erfunden. Aufruf: node tests/saldo-kacheln.test.mjs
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
const U = await import(`${JS}/views/utility.js`);
const P = await import(`${JS}/views/contracts-past.js`);
const B = await import(`${JS}/lib/blocks.js`);
const S = await import(`${JS}/lib/semantics.js`);

const norm = (s) => String(s ?? '').replace(/\s+/g, ' ').trim();
const card = (row, u = strom) => { const d = document.createElement('div'); d.innerHTML = U.balanceCard(row, u); return d; };
const tiles = (h) => [...h.querySelectorAll('.balance-tiles > .tile')];
const tile = (h, name) => h.querySelector(`.balance-tiles > [data-tile="${name}"]`);
const txt = (el) => norm(el?.textContent);
const strom = { key: 'strom', label: 'Strom', unit: 'kWh', consumption_unit: 'kWh', accounting_kind: 'consumption', has_contracts: true };
const pv = { key: 'pv_einspeisung', label: 'PV-Einspeisung', unit: 'kWh', consumption_unit: 'kWh', accounting_kind: 'feed_in', has_contracts: true };

// Laufender Vertrag: Guthaben 45,00 € heute, erwartet 120,00 € zurück am 30.09.2027, Vorschlag 80 € statt 95 €
const base = { contract_id: 'c1', provider: 'Musterwerk', start: '2026-10-01', end: '2027-09-30', is_current: true,
  current_balance: -45, projected_end_balance: -120, verdict: 'refund', settle_on: '2027-09-30', effective_end: '2027-09-30',
  current_working_price_ct: 30, current_base_price_eur: 12, current_advance_amount: 95, next_advance_dates: ['2027-01-15'],
  suggested_advance: 80, cost_to_date: 300, advance_paid: 345, months_actual: 3, actual_kwh: 800, measured_until: '2026-12-01',
  reading_until: '2026-12-01', cancel_by: '2027-08-31', days_to_cancel: 259, switch_date: '2027-10-01' };

console.log('Kacheln: Reihenfolge, Inhalt, Haken');
{
  const h = card(base);
  const names = tiles(h).map(x => x.dataset.tile);
  t('fünf Kacheln, das Ergebnis zuerst (am Handy oben)', names.join() === 'result,current,advance,deadline,next', names.join());
  t('Ergebnis: Betrag und Wort in der Farbe des Vorzeichens, Abrechnungstag', tile(h, 'result').classList.contains('balance-verdict')
    && tile(h, 'result').classList.contains('refund') && /120,00\s€/.test(txt(h.querySelector('.balance-verdict__value')))
    && txt(h.querySelector('.balance-verdict__verdict')).length > 0 && /30\.09\.2027/.test(txt(h.querySelector('.balance-verdict__date'))), txt(tile(h, 'result')));
  const cur = h.querySelector('[data-role="balance-current"]');
  // v3.15.0 (E79) — der Stand im laufenden Zeitraum spricht über das Gezahlte, nicht von Guthaben
  t('Stand: derselbe Haken, grün, das Wort direkt dahinter (Übersicht liest es dort): „bisher zu viel gezahlt“', /45,00\s€/.test(txt(cur))
    && cur.classList.contains('balance-col__value--credit') && cur.nextElementSibling?.dataset.role === 'balance-current-word' && /bisher zu viel gezahlt/.test(txt(cur.nextElementSibling))
    && !/Guthaben|Nachzahlung/.test(txt(h.querySelector('.balance-tiles'))), txt(h.querySelector('.balance-tiles')));
  t('Abschlag: Betrag, „im Monat“ und der nächste Termin', /95,00\s€/.test(txt(tile(h, 'advance'))) && /im Monat/.test(txt(tile(h, 'advance'))) && /15\.01\.2027/.test(txt(tile(h, 'advance'))), txt(tile(h, 'advance')));
  t('Frist: Kündigen bis mit Datum und Wechseltag', /Kündigen bis/.test(txt(tile(h, 'deadline'))) && /31\.08\.2027/.test(txt(tile(h, 'deadline'))) && /01\.10\.2027/.test(txt(tile(h, 'deadline'))), txt(tile(h, 'deadline')));
  const next = tile(h, 'next');
  t('Nächster Schritt: Abschlag anpassen, Link zu den Verträgen', next?.tagName === 'A' && next.getAttribute('href') === '#/utility/strom/contracts'
    && /80,00\s€/.test(txt(next)) && /bisher 95,00\s€/.test(txt(next)), txt(next));
  t('jede Kachel: Titel, Zahl oder Datum, Satz', tiles(h).every(x => txt(x.querySelector('.tile__title')) && /\d/.test(txt(x.querySelector('.tile__value'))) && txt(x.querySelector('.tile__note'))),
    tiles(h).map(x => txt(x)).join(' | '));
  const fold = h.querySelector('.fold[data-fold="balance-details"]');
  t('Rechenweg und Hinweise im Aufklapper, beim ersten Aufruf zu', !!fold && !fold.classList.contains('fold--open') && fold.querySelector('.fold__body').hasAttribute('hidden')
    && fold.classList.contains('fold--flat') && fold.querySelector('.balance-card__tariff') && fold.querySelector('.balance-grid--parts > div [data-role], .balance-grid--parts .balance-col__value'));
  t('Tarif und Verbraucht/Bezahlt nur noch im Aufklapper', !h.querySelector('.balance-tiles .balance-card__tariff') && h.querySelector('.balance-grid')?.closest('.fold') === fold);
  t('kein Text außerhalb von Kacheln und Aufklapper (außer dem Verlauf)', [...h.querySelector('.card').children].every(c => c.matches('.card__title, .balance-tiles, .fold, .balance-path')),
    [...h.querySelector('.card').children].map(c => c.className).join(' | '));
  t('der Vorschlag als ganzer Satz im Aufklapper', !!fold.querySelector('.balance-suggest'));
}

console.log('Kacheln: Farbe des Vorzeichens');
{
  // .tile__value setzt die Textfarbe; der Stand muss sie in der Kachel überschreiben (Farbe wie die Startseite)
  const css = readFileSync(resolve(ROOT, 'public', 'css', 'components.css'), 'utf8');
  // v3.15.0 (E79) — die Karte zeigt Stand und Prognose: „zu wenig gezahlt“ ruhig (ton-info), nicht rot
  t('Stand grün bei zu viel, ruhig bei zu wenig gezahlt, auch in der Kachel', /\.balance-tiles \.balance-col__value--credit \{ color: var\(--success\); \}/.test(css)
    && /\.balance-tiles \.balance-col__value--due \{ color: var\(--ton-info\); \}/.test(css));
  t('Prognose „fehlt“ in der Kachel ruhig statt rot', /\.balance-tiles \.balance-verdict\.surcharge \.balance-verdict__value,\s*\.balance-tiles \.balance-verdict\.surcharge \.balance-verdict__verdict \{ color: var\(--ton-info\); \}/.test(css));
  t('verstrichene Frist und Planende auch in der Kachel gewarnt', /\.balance-tiles \.tile__value\.ton-warn, \.balance-tiles \.tile__note\.ton-warn \{ color: var\(--ton-achtung\); \}/.test(css));
}

console.log('Kacheln: Saldo-Verlauf bleibt sichtbar');
{
  const h = card({ ...base, balance_path: [{ ym: '2026-10', cost: 100, paid: 95, balance: 5 }, { ym: '2026-11', cost: 100, paid: 95, balance: 10 }] });
  t('Diagramm außerhalb des Aufklappers (Chart.js braucht Fläche)', !!h.querySelector('#balance-chart') && !h.querySelector('#balance-chart').closest('.fold'));
}

console.log('Kacheln: Zustände');
{
  const few = card({ ...base, current_balance: -77.6, projected_end_balance: null, verdict: null, suggested_advance: null, projection_missing: 'too_few_readings',
    cost_to_date: 12.4, advance_paid: 90, current_advance_amount: 90, measured_until: null, reading_until: null });
  t('zu wenig Ablesungen: Stand „–“, kein Betrag zur Abrechnung, nächster Schritt Ablesung', txt(few.querySelector('[data-role="balance-current"]')) === '–'
    && txt(few.querySelector('.balance-verdict__value')) === '' && tile(few, 'result').dataset.role === 'verdict-too-few'
    && /Ablesung/.test(txt(tile(few, 'next'))) && !/Guthaben|zu viel|77,60/.test(txt(few.querySelector('.balance-tiles'))), txt(few.querySelector('.balance-tiles')));
  const prov = card({ ...base, price_missing_days: 3, balance_measured: null });
  t('vorläufig (Tage ohne Preis): kein Urteil, der Hinweis am Stand', tile(prov, 'result').classList.contains('balanced')
    && tile(prov, 'result').dataset.role === 'verdict-provisional' && prov.querySelector('[data-tile="current"] .tile__note')?.dataset.role === 'balance-price-missing-days',
    txt(prov.querySelector('.balance-tiles')));
  const unc = card({ ...base, suggested_advance: null, projection_uncertain: { reasons: ['poor_fit'], factor: 1, factor_raw: null, projected_range: [-200, -40], suggested_range: null } });
  t('unsicher: die Spanne im Ergebnis', !!unc.querySelector('[data-tile="result"] [data-role="verdict-range"]'), txt(tile(unc, 'result')));
  t('unsicher, Heizmodell passt nicht: der Platz für den Knopf „Heizgrenze“ außerhalb des Aufklappers', !!unc.querySelector('[data-role="heat-limit-slot"]')
    && !unc.querySelector('[data-role="heat-limit-slot"]').closest('.fold'));
  const late = card({ ...base, suggested_advance: null, cancel_by: '2026-08-31', days_to_cancel: -100, cancel_missed: true, renewed: true });
  t('Frist verpasst: Datum gewarnt, „Frist verstrichen“', tile(late, 'deadline').querySelector('.tile__value').classList.contains('ton-warn') && /Frist verstrichen/.test(txt(tile(late, 'deadline'))));
  const succ = card({ ...base, suggested_advance: null, cancel_by: null, renewed: true, end: '2026-06-30', switch_date: '2027-04-01',
    successor: { contract_id: 'c2', provider: 'Musterwerk', start: '2027-04-01', gap_days: 274, gap_covered: true } });
  t('weiterlaufend mit Folgevertrag: „Folgevertrag ab“', /Folgevertrag ab/.test(txt(tile(succ, 'deadline'))) && /01\.04\.2027/.test(txt(tile(succ, 'deadline'))));
  const gone = card({ ...base, suggested_advance: null, days_to_cancel: -5, cancel_missed: false });
  t('Kündigungstag vorbei (ohne Kennzeichen „verpasst“): gewarnt, nicht als offene Frist', tile(gone, 'deadline').querySelector('.tile__value').classList.contains('ton-warn')
    && /Frist verstrichen/.test(txt(tile(gone, 'deadline'))), txt(tile(gone, 'deadline')));
  const ends = card({ ...base, suggested_advance: null, auto_renews: false });
  t('endet ohne Kündigung: das Ende statt eines Kündigungstags', /Vertragsende/.test(txt(tile(ends, 'deadline'))) && /30\.09\.2027/.test(txt(tile(ends, 'deadline')))
    && /ohne Kündigung/.test(txt(tile(ends, 'deadline'))) && !/Kündigen bis/.test(txt(tile(ends, 'deadline'))), txt(tile(ends, 'deadline')));
  const basic = card({ ...base, suggested_advance: null, end: '2025-12-31', renewed: true, notice_basis: 'basic_supply', switch_date: '2026-11-18', cancel_by: null });
  t('Grundversorgung: Wechsel ab dem frühesten Tag, zwei Wochen, kein „nicht eingetragen“', /18\.11\.2026/.test(txt(tile(basic, 'deadline')))
    && /zwei Wochen/.test(txt(tile(basic, 'deadline'))) && !/nicht eingetragen/.test(txt(tile(basic, 'deadline'))), txt(tile(basic, 'deadline')));
  const heat = card({ ...base, suggested_advance: null, end: '2026-12-31', cancel_missed: true, cancel_by: '2026-03-31', days_to_cancel: -200,
    renewal_term: { until: '2031-12-31', cancel_by: '2031-03-31' } }, { ...strom, key: 'fernwaerme', label: 'Fernwärme' });
  t('Fernwärme, Frist verpasst: der nächste Kündigungstag der Verlängerung', /31\.03\.2031/.test(txt(tile(heat, 'deadline'))) && /31\.12\.2031/.test(txt(tile(heat, 'deadline'))),
    txt(tile(heat, 'deadline')));
  const open = card({ ...base, suggested_advance: null, cancel_by: null, end: null, is_open_ended: true, switch_date: null, notice_basis: 'unknown' });
  t('ohne Frist: „Kündigungsfrist nicht eingetragen“', /nicht eingetragen/.test(txt(tile(open, 'deadline'))));
  const calm = card({ ...base, suggested_advance: null });
  t('nichts Dringendes: nächster Schritt ist die Ablesung mit dem Tag der letzten', /01\.12\.2026/.test(txt(tile(calm, 'next'))) && tile(calm, 'next').getAttribute('href') === '#/zaehlerstaende');
  const soon = card({ ...base, suggested_advance: null, days_to_cancel: 20 });
  t('Frist in den nächsten acht Wochen: Tarife vergleichen', tile(soon, 'next').getAttribute('href') === '#/tariffs' && /31\.08\.2027/.test(txt(tile(soon, 'next'))));
  const none = card({ ...base, suggested_advance: null, measured_until: null, reading_until: null });
  t('ohne Schritt keine fünfte Kachel', tiles(none).length === 4 && !tile(none, 'next'));
  const pm = card({ ...base, price_missing: true });
  t('Preis fehlt: zuerst der Preis', /Preis fehlt/.test(txt(tile(pm, 'next'))) && tile(pm, 'next').getAttribute('href') === '#/utility/strom/contracts');
  const feed = card({ contract_id: 'p1', provider: 'Netz', start: '2026-01-01', is_current: true, current_balance: 120, projected_end_balance: 300,
    verdict: 'payout', settle_on: '2026-12-31', payouts: { count: 2, received: 80, open: 40, open_at_settle: 220 }, reading_until: '2026-12-01' }, pv);
  t('Einspeisung: die Liste der Auszahlungen (mit Knöpfen) außerhalb des Aufklappers', !!feed.querySelector('[data-role="feed-in-payouts"]') && !feed.querySelector('[data-role="feed-in-payouts"]').closest('.fold'));
  t('Einspeisung: Auszahlungen statt Abschlag, keine Frist', /Auszahlungen/.test(txt(tile(feed, 'advance'))) && /80,00\s€/.test(txt(tile(feed, 'advance'))) && !tile(feed, 'deadline')
    && tiles(feed)[0].dataset.tile === 'result', tiles(feed).map(x => x.dataset.tile).join());
}

console.log('Aufklapper: gemerkt nach dem Klick, einmal je Behälter');
{
  localStorage.clear();
  const view = document.getElementById('view');
  view.innerHTML = B.foldHtml({ id: 'f-k', title: 'Abschnitt', body: '<p>Text</p>', key: 'et.fold.test', flat: true });
  B.wireFolds(view);
  B.wireFolds(view);   // zweimal: kein doppeltes Umschalten
  const f = view.querySelector('.fold');
  t('zu beim ersten Aufruf, ohne Eintrag', !f.classList.contains('fold--open') && localStorage.getItem('et.fold.test') === null);
  f.querySelector('.fold__btn').click();
  t('ein Klick öffnet einmal und merkt es', f.classList.contains('fold--open') && f.querySelector('.fold__btn').getAttribute('aria-expanded') === 'true'
    && localStorage.getItem('et.fold.test') === '1');
  view.innerHTML = B.foldHtml({ id: 'f-k', title: 'Abschnitt', body: '<p>Text</p>', key: 'et.fold.test' });
  B.wireFolds(view);
  t('neu gezeichnet: der gemerkte Zustand gilt', view.querySelector('.fold').classList.contains('fold--open'));
  view.querySelector('.fold__btn').click();
  t('zu und gemerkt', !view.querySelector('.fold').classList.contains('fold--open') && localStorage.getItem('et.fold.test') === '0');
  B.setFold(view.querySelector('.fold'), true);
  t('setFold (Suche, Druck, alle auf) merkt nichts', localStorage.getItem('et.fold.test') === '0');
  view.innerHTML = `<div class="innen">${B.foldHtml({ id: 'f-n', title: 'Innen', body: '<p>y</p>' })}</div>`;
  B.wireFolds(view);
  B.wireFolds(view.querySelector('.innen'));   // verschachtelt (Ansicht und Teil darin): ein Klick schaltet einmal
  view.querySelector('#f-n .fold__btn').click();
  t('verschachtelte Behälter: ein Klick öffnet einmal', view.querySelector('.innen .fold').classList.contains('fold--open'));
  view.innerHTML = `<div class="suche">${B.foldHtml({ id: 'f-s', title: 'Suche', body: '<p>x</p>' })}</div>`;
  const blocks = B.wireBlocks(view.querySelector('.suche'));
  B.wireFolds(view);
  view.querySelector('#f-s .fold__btn').click();
  t('unter einer Suchseite schaltet nur wireBlocks (einmal)', view.querySelector('.suche .fold').classList.contains('fold--open'));
  blocks.destroy();
  t('nach destroy keine Markierung mehr', !view.querySelector('.suche').hasAttribute('data-blocks'));
  view.innerHTML = '';
}

console.log('E79: Ergebnis oder Prognose, an der einen Stelle (balanceView)');
{
  const gas = { key: 'gas', label: 'Gas', accounting_kind: 'consumption', consumption_unit: 'kWh' };
  const n0 = (s) => String(s ?? '').replace(/ /g, ' ');   // Betrag mit geschütztem Leerzeichen
  const bv = (...a) => { const v = S.balanceView(...a); return v ? { ...v, phrase: n0(v.phrase), word: n0(v.word) } : v; };
  const r = bv(85, gas, undefined, 'result'), o = bv(85, gas, undefined, 'outlook'), s = bv(85, gas, undefined, 'stand');
  const rc = bv(-40, gas, undefined, 'result'), oc = bv(-40, gas, undefined, 'outlook');
  t('Ergebnis: „Nachzahlung 85,00 €“ rot, „Guthaben“ grün', r.phrase === 'Nachzahlung 85,00 €' && r.cls === 'ton-fehler' && rc.word === 'Guthaben' && rc.cls === 'ton-ok', `${r.phrase} ${r.cls}`);
  t('Prognose: „85,00 € fehlen“ ruhig, „40,00 € zu viel“ grün, ohne Nachzahlung und Guthaben', o.phrase === '85,00 € fehlen' && o.cls === 'ton-info'
    && oc.phrase === '40,00 € zu viel' && oc.cls === 'ton-ok', `${o.phrase} ${o.cls} | ${oc.phrase}`);
  t('Stand: „85,00 € zu wenig gezahlt“ ruhig, Wort „bisher zu wenig gezahlt“; Prognose-Wort „fehlt“', s.phrase === '85,00 € zu wenig gezahlt' && s.cls === 'ton-info' && s.word === 'bisher zu wenig gezahlt' && o.word === 'fehlt', s.phrase);
  t('ohne Art: Ergebnis wie bis v3.14', bv(85, gas).phrase === 'Nachzahlung 85,00 €');
  const pvU = { key: 'pv_einspeisung', accounting_kind: 'feed_in' };
  t('Einspeisung: Ergebnis „Auszahlung“/„Rückforderung“, Prognose „kommen dazu“/„zu viel erhalten“', bv(12, pvU, undefined, 'result').word === 'Auszahlung'
    && bv(-12, pvU, undefined, 'result').word === 'Rückforderung' && bv(12, pvU, undefined, 'outlook').phrase === '12,00 € kommen dazu'
    && bv(-12, pvU, undefined, 'outlook').phrase === '12,00 € zu viel erhalten');
  t('Mietbericht (ohne Art der Verbrauchsart): Prognose wie Bezug', bv(30, null, undefined, 'outlook').phrase === '30,00 € fehlen');
  const wasser = { key: 'wasser', accounting_kind: 'consumption' };
  t('Wasser wie Bezug: Ergebnis „Nachzahlung“, Prognose „fehlen“, Stand „zu wenig gezahlt“', bv(85, wasser, undefined, 'result').phrase === 'Nachzahlung 85,00 €'
    && bv(85, wasser, undefined, 'outlook').phrase === '85,00 € fehlen' && bv(-40, wasser, undefined, 'stand').phrase === '40,00 € zu viel gezahlt');
  t('Art aus den Daten: beendet oder abgerechnet = Ergebnis, sonst Prognose', S.balanceKindOf({ is_past: true }) === 'result'
    && S.balanceKindOf({ settled_until: '2025-12-31' }) === 'result' && S.balanceKindOf({ is_current: true }) === 'outlook' && S.balanceKindOf({ is_current: true }, 'stand') === 'stand');
  // jede Aufrufstelle in Ansichten und Bausteinen nennt die Art (sonst stünde unbemerkt wieder „Nachzahlung“ an einer Prognose)
  const { readdirSync } = await import('node:fs');
  const missing = [];
  for (const dir of ['views', 'components']) {
    for (const f of readdirSync(resolve(JS, dir)).filter(n => n.endsWith('.js'))) {
      readFileSync(resolve(JS, dir, f), 'utf8').split('\n').forEach((line, i) => {
        if (/balance(View|Html)\(/.test(line) && !/'(result|outlook|stand)'|balanceKindOf\(|, kind\)/.test(line)) missing.push(`${dir}/${f}:${i + 1}`);
      });
    }
  }
  t('jede Aufrufstelle von balanceView/balanceHtml nennt die Art', missing.length === 0, missing.join(', '));
  // E79 — ohne Abschlag im laufenden Zeitraum (`advance_missing`): kein Saldo, die Kosten, der Weg zum Abschlag
  const na = card({ ...base, advance_missing: true, current_advance_amount: null, next_advance_dates: [], suggested_advance: null,
    current_balance: 300, projected_end_balance: 1150, verdict: 'surcharge' });
  const naTiles = txt(na.querySelector('.balance-tiles'));
  t('ohne Abschlag: „Kein Abschlag eingetragen“, voraussichtliche Kosten 1.150,00 €, Kosten bis heute', tile(na, 'result')?.dataset.role === 'verdict-no-advance'
    && /Kein Abschlag eingetragen/.test(naTiles) && /1\.150,00\s€/.test(naTiles) && /Voraussichtliche Kosten bis zur Abrechnung/.test(naTiles) && /Kosten bis heute/.test(naTiles), naTiles);
  t('ohne Abschlag: weder Guthaben noch Nachzahlung, keine Farbe', !/Guthaben|Nachzahlung|zu viel|fehlt|fehlen|reicht/.test(naTiles)
    && !na.querySelector('.balance-tiles .ton-ok, .balance-tiles .ton-fehler, .balance-tiles .ton-info, .balance-col__value--credit, .balance-col__value--due')
    && tile(na, 'result').classList.contains('balanced'), naTiles);
  t('ohne Abschlag: nächster Schritt „Abschlag eintragen“ zum Vertrag', /Abschlag eintragen/.test(txt(tile(na, 'next'))) && tile(na, 'next').getAttribute('href') === '#/utility/strom/contracts');
  const tbl2 = document.createElement('div');
  tbl2.innerHTML = U.contractsTable([{ ...base, contract_id: 'p1', is_past: true, phase: 'past', is_current: false, current_balance: 60, projected_end_balance: 60 },
    { ...base, current_balance: 20, projected_end_balance: 30 }], strom);
  t('Vertragstabelle: beendet rot (Ergebnis), laufend ruhig (Stand, Prognose)', !!tbl2.querySelector('tr[data-contract-id="p1"] td.ton-fehler')
    && !tbl2.querySelector('tr[data-contract-id="c1"] td.ton-fehler') && !!tbl2.querySelector('tr[data-contract-id="c1"] td.ton-info'));
}

console.log('Lange Ansichten: Abschnitte beim ersten Aufruf zu');
{
  const A = await import(`${JS}/views/activity.js`);
  const d = document.createElement('div');
  const item = { id: 'x', action: 'done', done_on: '2026-11-03', subject: { kind: 'reading_due', utility: 'strom' }, note: 'Notiz' };
  d.innerHTML = A.monthHtml('2026-11', [item], 0) + A.monthHtml('2026-10', [{ ...item, done_on: '2026-10-02' }], 1);
  const ms = [...d.querySelectorAll('.activity-month')];
  t('Zu tun › Verlauf: der neueste Monat offen, ältere zu, Zahl im Kopf', ms.length === 2 && ms[0].classList.contains('fold--open')
    && !ms[1].classList.contains('fold--open') && /1 Eintrag/.test(txt(ms[1].querySelector('.fold__count'))), ms.map(m => m.className).join(' | '));
  // Kennzahlen, Überblick einer Art und Analyse brauchen Daten vom Server: geprüft in tests/browser-render.test.mjs
}

console.log('Vermerk „ausgeglichen am …“ (E76 R6)');
{
  const past = { contract_id: 'a1', provider: 'Altwerk', start: '2025-01-01', end: '2025-12-31', is_past: true, phase: 'past',
    current_balance: -321, projected_end_balance: -321, verdict: 'refund', cost_to_date: 1239, advance_paid: 1560 };
  const full = { ...past, settled_by_hand: { date: '2026-02-10', kind: 'refund', amount: 321, of: 321, full: true } };
  t('ganz: „ausgeglichen am 10.02.2026 (Rückzahlung von Hand)“', S.byHandNote(full) === 'ausgeglichen am 10.02.2026 (Rückzahlung von Hand)', S.byHandNote(full));
  t('Nachzahlung', S.byHandNote({ settled_by_hand: { date: '2026-03-02', kind: 'surcharge', amount: 159, of: 159, full: true } }) === 'ausgeglichen am 02.03.2026 (Nachzahlung von Hand)');
  t('teilweise: „teilweise ausgeglichen: 50,00 € von 321,00 €“', /^teilweise ausgeglichen: 50,00\s€ von 321,00\s€$/.test(S.byHandNote({ settled_by_hand: { date: '2026-02-10', kind: 'refund', amount: 50, of: 321, full: false } })));
  t('ohne Feld nichts', S.byHandNote(past) === '' && S.byHandNote(null) === '');
  const row = P.pastRow(full, strom, { meter: 'Haus', stored: null, bills: [], targetId: 'm1', isGroup: false });
  const d = document.createElement('table'); d.innerHTML = `<tbody>${P.pastRowHtml(row)}</tbody>`;
  t('Frühere Verträge: die Zahl bleibt, der Vermerk darunter', /321,00\s€/.test(txt(d.querySelector('[data-role="past-balance"] strong')))
    && txt(d.querySelector('[data-role="past-by-hand"]')) === 'ausgeglichen am 10.02.2026 (Rückzahlung von Hand)');
  const both = P.pastRow({ ...full, settled_until: '2025-12-31', current_balance: 0 }, strom, { meter: 'Haus', stored: null, bills: [], targetId: 'm1', isGroup: false });
  d.innerHTML = `<tbody>${P.pastRowHtml(both)}</tbody>`;
  t('gebuchte Schlussrechnung geht vor: „abgerechnet …“, kein Vermerk', !!d.querySelector('[data-role="past-settled"]') && !d.querySelector('[data-role="past-by-hand"]'));
  const tbl = document.createElement('div'); tbl.innerHTML = U.contractsTable([full, { ...base }], strom);
  const r = tbl.querySelector('tr[data-contract-id="a1"]');
  t('Vertragstabelle: Saldo und Vermerk in einer Zelle', !!r?.querySelector('[data-role="by-hand"]') && /321,00/.test(txt(r?.querySelector('[data-role="by-hand"]')?.closest('td'))), txt(r));
  const notes = tbl.querySelector('.fold[data-fold="contracts-notes"]');
  t('Vertragstabelle: Vorzeichen sichtbar, Erklärungen (beendete Verträge) im Aufklapper, zu', /Guthaben/.test(txt(tbl.querySelector('.table-wrap + p')))
    && !!notes?.querySelector('[data-role="past-legend"]') && notes.querySelector('.fold__body').hasAttribute('hidden') && !tbl.querySelector(':scope > [data-role="past-legend"]'));
}

console.log('Wasser ohne Abschlag, noch kein gemessener Tag im Abrechnungsjahr (#136)');
{
  const water = { key: 'wasser', label: 'Wasser', unit: 'm³', consumption_unit: 'm³', accounting_kind: 'consumption', has_contracts: true };
  const h = card({ contract_id: 'w1', provider: 'Wasserwerk', start: '2025-01-01', is_current: true, is_open_ended: true, settle_on: '2027-12-31', current_balance: 0,
    projected_end_balance: null, verdict: null, projection_missing: 'too_few_readings', current_advance_amount: null, months_actual: 0, actual_m3: 0, actual_cost: 0, advance_paid: 0 }, water);
  t('„Noch zu wenig Ablesungen“ statt „0,00 €“ und „ausgeglichen“', /Noch zu wenig Ablesungen · nächste Abrechnung: 31\.12\.2027/.test(txt(tile(h, 'result')))
    && !/ausgeglichen|0,00/.test(txt(h.querySelector('.balance-tiles'))), txt(h.querySelector('.balance-tiles')));
  t('… nächster Schritt: Ablesung', /Mit der nächsten Ablesung gibt es eine Erwartung/.test(txt(tile(h, 'next'))), txt(tile(h, 'next')));
}

console.log('Erster Abschlag erst später (#137)');
{
  // Vertrag ab 01.01.2027, erster Abschlag ab 01.02.: 139,00 € fehlen, die Kachel nennt den eingetragenen Abschlag
  const later = { ...base, start: '2027-01-01', end: null, is_open_ended: true, settle_on: '2027-12-31', current_balance: 31.65, projected_end_balance: 139, verdict: 'surcharge',
    current_advance_amount: null, next_advance_dates: undefined, suggested_advance: null, next_advance: { from: '2027-02-01', amount_eur: 100 } };
  const h = card(later);
  t('Kachel Abschlag: „ab 01.02.2027: 100,00 €“ statt „kein Abschlag eingetragen“', /^Abschlag – ab 01\.02\.2027: 100,00\s€$/.test(txt(tile(h, 'advance'))), txt(tile(h, 'advance')));
  t('… Ergebnis über den Abschlag, nicht „Voraussichtliche Kosten“', /139,00\s€/.test(txt(tile(h, 'result'))) && !h.querySelector('[data-role="verdict-no-advance"]')
    && !/Kein Abschlag eingetragen/i.test(txt(h.querySelector('.balance-tiles'))), txt(h.querySelector('.balance-tiles')));
  t('… mit Rhythmus „alle 2 Monate“', /ab 01\.02\.2027: 200,00\s€ alle 2 Monate/.test(txt(tile(card({ ...later, next_advance: { from: '2027-02-01', amount_eur: 200, every_months: 2 } }), 'advance'))));
  t('ohne künftigen Abschlag bleibt „kein Abschlag eingetragen“', /kein Abschlag eingetragen/.test(txt(tile(card({ ...later, next_advance: undefined }), 'advance'))));
}

console.log('Einspeisung mit Abschlagsplan (#128, E99)');
{
  // Vergütung bis heute 257,55 €, Abschläge 230,00 € (30 € Januar, danach 40 €), offen 27,55 €; erwartet 63,79 € kommen dazu
  const plan = { contract_id: 'p1', provider: 'Netz', start: '2023-04-01', is_current: true, feed_in_plan: true, current_balance: 27.55,
    projected_end_balance: 63.79, verdict: 'payout', settle_on: '2026-12-31', current_advance_amount: 40, advance_paid: 230, cost_to_date: 257.55,
    suggested_advance: null, reading_until: '2026-05-01' };
  const c = card(plan, pv);
  t('Ergebnis: „Abschlag zu niedrig“ statt „Vergütung kommt dazu“', /Abschlag zu niedrig/.test(txt(tile(c, 'result'))) && /63,79\s€/.test(txt(tile(c, 'result')))
    && !/Vergütung kommt dazu/.test(txt(tile(c, 'result'))), txt(tile(c, 'result')));
  const hi = card({ ...plan, current_balance: -12.45, projected_end_balance: -40, verdict: 'reclaim' }, pv);
  t('Ergebnis: „Abschlag zu hoch“ bei Rückforderung', /Abschlag zu hoch/.test(txt(tile(hi, 'result'))), txt(tile(hi, 'result')));
  const even = card({ ...plan, projected_end_balance: 0, verdict: 'balanced' }, pv);
  t('ausgeglichen: „Abschlag passt“ wie bei Strom', /Abschlag passt/.test(txt(tile(even, 'result'))), txt(tile(even, 'result')));
  t('Stand heißt „Noch offen“ (nicht „Vergütungsanspruch“)', /Noch offen/.test(txt(tile(c, 'current'))) && /27,55\s€/.test(txt(tile(c, 'current')))
    && /bisher offen beim Netzbetreiber/.test(txt(tile(c, 'current'))), txt(tile(c, 'current')));
  t('Abschlag-Kachel: Betrag, im Monat, zum 15. für den Vormonat (DE)', /^Abschlag 40,00\s€ im Monat · kommt zum 15\. für den Vormonat$/.test(txt(tile(c, 'advance'))), txt(tile(c, 'advance')));
  const at = document.createElement('div'); at.innerHTML = U.balanceCard(plan, pv, 'AT');
  t('… außerhalb Deutschlands ohne den Takt nach § 26 EEG', /^Abschlag 40,00\s€ im Monat$/.test(txt(tile(at, 'advance'))), txt(tile(at, 'advance')));
  t('kein „Abschlag anpassen“ als nächster Schritt', !/anpassen/.test(txt(tile(c, 'next'))));
  const paid = c.querySelector('[data-role="balance-advances-received"]');
  t('Aufklapper: „Bereits ausgezahlt“ = Abschläge bis heute, darunter der laufende Abschlag', /230,00\s€/.test(txt(paid))
    && /Abschläge, die bis heute gezahlt sind, aktuell 40,00\s€\/Monat/.test(txt(paid?.parentElement)), txt(paid?.parentElement));
  // v3.15.0 (#128, L-SK3) — mit Wettermodell reichen Vergütung und Zahlungen bis heute: keine Tage an den Spalten
  const parts = (d) => [...d.querySelectorAll('.balance-grid--parts .balance-col__label')].map(txt);
  t('ein Fenster (bis heute): „Vergütung (Stand heute)“, „Bereits ausgezahlt“, „Noch offen“ ohne Tag',
    JSON.stringify(parts(c)) === JSON.stringify(['Vergütung (Stand heute)', 'Bereits ausgezahlt'])
    && /^Noch offen/.test(txt(tile(c, 'current'))) && !/ bis /.test(txt(c.querySelector('[data-role="balance-current-label"]'))) && !c.querySelector('[data-role="balance-feed-window"]'), JSON.stringify(parts(c)));
  // ohne Wettermodell: Vergütung bis zur letzten Ablesung (01.05.), Zahlungen bis heute; die Karte nennt beide Tage
  const win = card({ ...plan, cost_to_date: undefined, actual_cost: 200, current_balance: 60, advance_paid: 140,
    feed_in_window: { until: '2026-05-01', advance_paid_today: 175 }, payouts: { count: 0, received: 0, open: 60, open_at_settle: 63.79, paid_to_date: 175 } }, pv);
  t('zwei Fenster: „Vergütung bis 01.05.2026“, „Bereits ausgezahlt bis heute“', JSON.stringify(parts(win))
    === JSON.stringify(['Vergütung bis 01.05.2026', 'Bereits ausgezahlt bis heute']) && /200,00\s€/.test(txt(win.querySelector('[data-role="balance-feed-window"]')?.parentElement))
    && /175,00\s€/.test(txt(win.querySelector('[data-role="balance-advances-received"]'))), JSON.stringify(parts(win)));
  t('… und „Noch offen bis 01.05.2026“ über dasselbe Fenster wie die Vergütung', txt(win.querySelector('[data-role="balance-current-label"]')) === 'Noch offen bis 01.05.2026'
    && /60,00\s€/.test(txt(tile(win, 'current'))), txt(tile(win, 'current')));
  // v3.15.1 (#136) — im Abrechnungsjahr noch weniger Tage gemessen als offen: keine Erwartung, kein Urteil, der Stand bleibt
  const early = card({ ...plan, settle_on: '2027-12-31', current_balance: 2.88, projected_end_balance: null, verdict: null, feed_in_outlook_missing: true,
    cost_to_date: undefined, actual_cost: 2.88, advance_paid: 0, payouts: { count: 0, received: 0, open: 2.88, open_at_settle: null, paid_to_date: 0 } }, pv);
  const earlyRes = tile(early, 'result');
  t('noch zu wenig gemessen: „Noch keine Erwartung“ mit Abrechnungstag, kein Betrag', txt(earlyRes) === 'Erwartet bei Abrechnung Noch keine Erwartung · nächste Abrechnung: 31.12.2027', txt(earlyRes));
  t('… weder „ausgeglichen“ noch „Abschlag passt“, ohne Pfeil und Farbe', !/ausgeglichen|passt|zu hoch|zu niedrig|[↑↓→]/.test(txt(early.querySelector('.balance-tiles .balance-verdict')))
    && earlyRes.classList.contains('balanced') && !earlyRes.classList.contains('refund') && !earlyRes.classList.contains('surcharge'));
  t('… „Noch offen“ bleibt mit Betrag und Wort stehen', /^Noch offen.* 2,88\s€ bisher offen beim Netzbetreiber$/.test(txt(tile(early, 'current'))), txt(tile(early, 'current')));
  t('… Hinweis im Aufklapper: warum und ab wann', /Noch zu wenig gemessen: Im Sommer .* mindestens so viele Tage gemessen sind, wie bis dahin noch fehlen\./.test(txt(early.querySelector('[data-role="feed-in-no-outlook"]')))
    && !/Verbrauch gemessen/.test(txt(early)), txt(early.querySelector('[data-role="feed-in-no-outlook"]')));
  t('… nicht „Mit der nächsten Ablesung gibt es eine Erwartung“', !/gibt es eine Erwartung/.test(txt(tile(early, 'next'))), txt(tile(early, 'next')));
  const earlyPo = card({ ...plan, settle_on: '2027-12-31', current_balance: 2.88, projected_end_balance: null, verdict: null, feed_in_outlook_missing: true,
    payouts: { count: 1, received: 35, open: -32.12, open_at_settle: null, paid_to_date: 35 } }, pv);
  t('… auch mit einer Auszahlung neben dem Plan', earlyPo.querySelector('[data-role="verdict-no-outlook"]') && /32,12\s€ bisher zu viel erhalten/.test(txt(tile(earlyPo, 'current'))), txt(earlyPo.querySelector('.balance-tiles')));
  t('mit Erwartung kein Hinweis', !c.querySelector('[data-role="feed-in-no-outlook"]') && !c.querySelector('[data-role="verdict-no-outlook"]'));
  // vor dem Plan erfasste Auszahlungen zählen dazu; die im Plan nennt ein Hinweis, sie bleiben in der Liste
  const mixed = card({ ...plan, payouts: { count: 1, received: 35, open: -7.45, open_at_settle: 28.79, in_plan: 2, paid_to_date: 265 } }, pv);
  t('mit Auszahlung vor dem Plan: erhalten 230 + 35 (vom Server, `paid_to_date`), offen wie der Server', /265,00\s€/.test(txt(mixed.querySelector('[data-role="balance-advances-received"]')))
    && /7,45\s€/.test(txt(tile(mixed, 'current'))) && /28,79\s€/.test(txt(tile(mixed, 'result'))));
  t('Hinweis: 2 Auszahlungen in den Monaten des Plans zählen nicht zusätzlich', txt(mixed.querySelector('[data-role="payouts-in-plan"]'))
    === '2 Auszahlungen liegen in den Monaten des Abschlagsplans. Sie bleiben in der Liste, zählen aber nicht zusätzlich: Der Plan zählt diese Abschläge schon.',
    txt(mixed.querySelector('[data-role="payouts-in-plan"]')));
  const one = card({ ...plan, payouts: { count: 0, received: 0, open: 27.55, open_at_settle: 63.79, in_plan: 1 } }, pv);
  t('… und in der Einzahl', /^1 Auszahlung liegt in den Monaten des Abschlagsplans\. Sie bleibt in der Liste/.test(txt(one.querySelector('[data-role="payouts-in-plan"]'))));
  t('ohne `in_plan` kein Hinweis', !c.querySelector('[data-role="payouts-in-plan"]'));
  // ohne Plan und ohne Auszahlung (Nr. 7): Kachel „Abschlag –, kein Abschlag eingetragen“, sonst wie bisher der Anspruch
  const claim = card({ contract_id: 'p2', provider: 'Netz', start: '2026-01-01', is_current: true, current_balance: 120, projected_end_balance: 300,
    verdict: 'payout', settle_on: '2026-12-31', reading_until: '2026-12-01' }, pv);
  t('ohne Plan: Abschlag –, kein Abschlag eingetragen', /^Abschlag – kein Abschlag eingetragen$/.test(txt(tile(claim, 'advance'))), txt(tile(claim, 'advance')));
  t('ohne Plan: „Vergütungsanspruch“ und „Vergütung kommt dazu“ wie bisher', /Vergütungsanspruch/.test(txt(tile(claim, 'current'))) && /Vergütung kommt dazu/.test(txt(tile(claim, 'result'))));
  t('ohne Plan: keine Umstellung wie bei Strom (#122)', !claim.querySelector('[data-role="verdict-no-advance"]') && !/Abschlag eintragen/.test(txt(tile(claim, 'next'))));
  // Jahresbericht (F5): der Satz der Einspeisung in der Farbe der Karte (positiv kommt etwas nach: gut; Rückforderung: ruhig)
  const RP = await import(`${JS}/views/report-print.js`);
  t('Bericht: Tonwert der Einspeisung wie die Karte, Bezug unverändert', RP.saldoTon({ projected_end_balance: 63.79, feed_in: true }) === 'ton-ok'
    && RP.saldoTon({ projected_end_balance: -40, feed_in: true }) === 'ton-info' && RP.saldoTon({ projected_end_balance: 0.4, feed_in: true }) === ''
    && RP.saldoTon({ projected_end_balance: 63.79 }) === 'ton-info' && RP.saldoTon({ projected_end_balance: -40 }) === 'ton-ok');
}

console.log(`  saldo-kacheln: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
