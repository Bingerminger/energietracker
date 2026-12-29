// =====================================================================
// v3.15.0 (B4, #88, E56) — Karte „Lohnt sich ein dynamischer Tarif?“ (components/dynamic-tariff-card.js).
//
//   1. Ohne Angebot: Knopf „Dynamisches Angebot eintragen“; ohne Verbrauch ein Hinweis.
//   2. Mit Angebot: Kacheln (Rechnung, dynamisch, Unterschied), Satz mit „spart …“ bzw. „kostet … mehr“ (costChange, E79:
//      keine Saldo-Wörter), Spanne über die Null mit beiden Enden, Ursachen der Spanne, Tabelle je Monat zu.
//   3. Ursachen: Tagesverlauf (eigen, Band, unbekannt), Stunden- oder Viertelstundenpreis, Messsystem (Obergrenze,
//      ganze Obergrenze, eingetragen, schon vorhanden), Monate ohne Preis, Vorjahr.
//   4. Stufe: Karte und Häkchen „Dynamischer Tarif“ ab „Erfahren“ (advanced, E56).
// Beträge erfunden. Aufruf: node tests/dynamic-tariff.test.mjs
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
const C = await import(`${JS}/components/dynamic-tariff-card.js`);

const norm = (s) => String(s ?? '').replace(/\s+/g, ' ').trim();
const html = (d) => { const el = document.createElement('div'); el.innerHTML = C.dynamicCardHtml(d); return el; };
const txt = (el) => norm(el?.textContent);

const month = (ym, basis, extra = {}) => ({ ym, kwh: 250, basis, ...extra });
const priced = (ym, basis, dyn, lo, hi, extra = {}) => month(ym, basis, {
  spot_ct: 10, spot_ct_low: 10 * lo / dyn, spot_ct_high: 10 * hi / dyn, dynamic_ct: 26.9,
  dynamic_eur: dyn, dynamic_eur_low: lo, dynamic_eur_high: hi, real_eur: 87, ...extra });
const base = {
  meter_id: 'm1', today: '2026-01-15', period: { from: '2025-01', to: '2025-12', months: 12 }, quarter_hour_from: '2025-10-01',
  attribution: 'Bundesnetzagentur | SMARD.de (CC BY 4.0)', load_months: [],
  metering: { device: null, kwh_year: 3000, case: 'imsys_optional', cap_eur: 30, current_cap_eur: 0, rule: 'de.msbg.30', extra_eur_year: 30, one_off_eur: 100 },
};
// Handrechnung aus DynamicTariffServiceTest: −74,79 € (spart), Spanne −102,29 € bis +69,83 €
const offer = {
  contract_id: 'c-dyn', label: 'Dynamisch', inputs: { markup_ct_per_kwh: 15, base_eur_month: 10, vat_pct: 19, metering_eur_year: null },
  months: [priced('2025-01', 'own', 82.21, 82.21, 82.21, { resolution: 60, coverage: 1, profile_factor: 1.167 }),
    priced('2025-02', 'month_mean', 77.25, 77.25, 82.21), month('2025-07', 'missing'),
    priced('2025-11', 'own', 77.25, 77.25, 77.25, { resolution: 15, coverage: 1, profile_factor: 1 })],
  counts: { own: 2, month_mean: 9, previous_year: 0, missing: 1, no_real: 0 }, missing_months: ['2025-07'], no_real_months: [],
  profile: 'own_band', profile_band: { low: 1, high: 1.1667, months: 2 },
  totals: { months: 11, kwh: 2750, real_eur: 957, dynamic_eur: 854.71, dynamic_eur_low: 854.71, dynamic_eur_high: 899.33,
    metering_basis: 'cap', metering_eur: 27.5, metering_eur_low: 0, metering_eur_high: 27.5, one_off_eur: 100,
    delta_eur: -74.79, delta_eur_low: -102.29, delta_eur_high: 69.83 },
};

console.log('Ohne Angebot, ohne Verbrauch');
{
  const h = html({ ...base, offers: [] });
  t('Knopf „Dynamisches Angebot eintragen“', txt(h.querySelector('[data-act="dyn-add"]')) === 'Dynamisches Angebot eintragen', txt(h));
  t('Titel und Quelle', /Lohnt sich ein dynamischer Tarif\?/.test(txt(h.querySelector('.card__title'))) && /SMARD\.de \(CC BY 4\.0\)/.test(txt(h)));
  t('Knopf „Börsenpreise laden“ und Fortschritt mit role=status, versteckt',
    !!h.querySelector('[data-act="dyn-load"]') && h.querySelector('[data-role="dyn-progress"]')?.getAttribute('role') === 'status'
    && h.querySelector('[data-role="dyn-progress"]').hidden);
  // v3.15.0 (Feinschliff fs3) — beide Knöpfe in einer Reihe, linksbündig wie auf den übrigen Karten (nicht rechts im Dialogstil)
  const row = h.querySelector('[data-role="dyn-actions"]');
  t('ohne Angebot: „eintragen“ und „Börsenpreise laden“ in einer Reihe, linksbündig', h.querySelectorAll('.form-actions').length === 1
    && [...(row?.children || [])].map(b => b.dataset.act).join() === 'dyn-add,dyn-load' && row.classList.contains('dyn-tariff__aktionen')
    && /\.form-actions\.dyn-tariff__aktionen \{[^}]*justify-content: flex-start/.test(readFileSync(new URL('../public/css/components.css', import.meta.url), 'utf8')));
  const n = html({ ...base, period: { from: null, to: null, months: 0 }, offers: [] });
  t('ohne Verbrauch: Hinweis statt Knopf', /noch keinen Verbrauch/.test(txt(n)) && !n.querySelector('[data-act="dyn-add"]'), txt(n));
}

console.log('Mit Angebot: Kacheln, Satz, Spanne');
{
  const h = html({ ...base, offers: [offer] });
  const tiles = [...h.querySelectorAll('.tile')];
  t('drei Kacheln: Rechnung, dynamisch, Unterschied', tiles.length === 3
    && /957,00\s€/.test(txt(tiles[0])) && /11 Monate, 2\.750 kWh/.test(txt(tiles[0]))
    && /882,21\s€/.test(txt(tiles[1])) && /zwischen 854,71\s€ und 1\.026,83\s€/.test(txt(tiles[1])), tiles.map(txt).join(' | '));
  t('Unterschied in Worten: „spart 75 €“, Spanne von „spart 102 €“ bis „kostet 70 € mehr“',
    /spart 75\s€/.test(txt(tiles[2])) && /von „spart 102\s€“ bis „kostet 70\s€ mehr“/.test(txt(tiles[2])), txt(tiles[2]));
  const v = h.querySelector('[data-role="dyn-verdict"]');
  t('Satz: Zeitraum der gerechneten Monate, „Das dynamische Angebot spart 75 €“', /Jan\.? 2025 bis Nov\.? 2025/.test(txt(v))
    && /Das dynamische Angebot spart 75\s€/.test(txt(v)) && v.dataset.tone === 'less', txt(v));
  t('keine Saldo-Wörter (E79)', !/Guthaben|Nachzahlung/.test(txt(h)));
  t('Näherung, keine Abrechnung', /Eine Näherung, keine Abrechnung/.test(txt(h)));
  // v3.15.0 (Feinschliff fs3, fs-F7) — im einen Aufklapper der App
  const months = h.querySelector('section.fold[data-fold="dyn-months"]');
  t('Tabelle je Monat im Aufklapper der App, zu', !!months && !months.classList.contains('fold--open') && !h.querySelector('details'));
  const rows = [...months.querySelectorAll('tbody tr')].map(r => r.dataset.basis + ':' + norm(r.children[2].textContent));
  t('Grundlage je Monat: Stunden- und Viertelstundenpreis, Monatsmittel, kein Börsenpreis',
    rows.join('|') === 'own:deine Viertelstunden, Stundenpreis|month_mean:Monatsmittel|missing:kein Börsenpreis|own:deine Viertelstunden, Viertelstundenpreis', rows.join('|'));
  t('Monatsmittel mit Band: „(bis …)“', /10,00 ct \(bis 10,64 ct\)/.test(norm(months.querySelectorAll('tbody tr')[1].children[3].textContent)),
    norm(months.querySelectorAll('tbody tr')[1].children[3].textContent));
  const drivers = [...h.querySelectorAll('[data-role="dyn-drivers"] li')].map(txt);
  t('Ursachen: Band, Preisauflösung ab 01.10.2025, ganze Obergrenze mit Einbau, fehlender Juli', drivers.length === 4
    && /Faktor 1 bis 1,17/.test(drivers[0]) && /ab 01\.10\.2025, davor je Stunde/.test(drivers[1])
    && /0 bis 30,00\s€ im Jahr mehr, der ganzen Obergrenze/.test(drivers[2]) && /einmalig bis 100,00\s€/.test(drivers[2])
    && /Ohne Börsenpreis: Juli? 2025/.test(drivers[3]), drivers.join(' | '));
  t('Knopf „Angebot bearbeiten“ mit Vertrag', h.querySelector('[data-act="dyn-edit"]')?.dataset.id === 'c-dyn');
}

console.log('Rückblick: über wie viele Monate der Unterschied zählt (v3.15.1, #134)');
{
  const { retroRowHtml } = await import(`${JS}/views/tariff.js`);
  const row = (r) => { const el = document.createElement('table'); el.innerHTML = `<tbody>${retroRowHtml({ contract_id: 'c', label: 'Angebot', is_shadow: true, months_covered: 14,
    covers_full_period: true, consumption: 4200, total_eur: 1428, unit_cost_ct: 34, vs_real_eur: -18, vs_real_pct: -2, vs_real_months: 14, ...r }, 'kWh')}</tbody>`; return el; };
  const note = (r) => txt(row(r).querySelector('[data-role="tariff-vs-months"]'));
  t('weniger Monate als in der Summe: genannt', note({ vs_real_months: 9 }) === 'verglichen über 9 ganz abgerechnete Monate', note({ vs_real_months: 9 }));
  t('ein Monat (Einzahl)', note({ vs_real_months: 1 }) === 'verglichen über 1 ganz abgerechneten Monat', note({ vs_real_months: 1 }));
  t('alle Monate: kein Zusatz', note({}) === '');
  t('kein Monat: „–“ statt eines Unterschieds, ohne Zusatz', note({ vs_real_months: 0, vs_real_eur: null, vs_real_pct: null }) === ''
    && /–/.test(txt(row({ vs_real_months: 0, vs_real_eur: null, vs_real_pct: null }).querySelector('td:last-child'))));
  t('echter Vertrag: kein Zusatz', note({ is_shadow: false, vs_real_months: 9 }) === '');
}

console.log('Ergebniskarte der Flexibilität: Modul 3 mit Verlust (v3.15.1, #149)');
{
  const { cardSpec } = await import(`${JS}/views/flexibility.js`);
  const m3 = (eur) => cardSpec({ summary: { eur: 100, real: true, action: null }, actions: [], achieved: { module3_eur: eur }, signal: 'tou' }, 2025).facts.map(f => `${f.label}: ${norm(f.value)}`).join('|');
  t('Verlust heißt „kostete mehr“, ohne Minus', m3(-70.08) === 'Modul 3 kostete mehr: 70 €', m3(-70.08));
  t('Gewinn bleibt „schon gespart“', m3(70.08) === 'Modul 3 schon gespart: 70 €', m3(70.08));
  t('ohne Modul 3 keine Zeile', m3(null) === '' && m3(0) === '');
}

console.log('Ursachen: Tagesverlauf und Messsystem');
{
  const unknown = { ...offer, profile: 'unknown', profile_band: null, counts: { ...offer.counts, own: 0, month_mean: 11 } };
  let d = [...html({ ...base, offers: [unknown] }).querySelectorAll('[data-role="dyn-drivers"] li')].map(txt);
  t('ohne eigene Viertelstunden: Tagesverlauf unbekannt, keine Preisauflösung', /Tagesverlauf unbekannt/.test(d[0]) && !d.some(x => /davor je Stunde/.test(x)), d.join(' | '));
  const uh = html({ ...base, offers: [unknown] });
  t('Tagesverlauf unbekannt mit ⓘ zu den zwei Lastformen', !!uh.querySelector('[data-role="dyn-drivers"] li .info-btn[data-info-term="Zwei Lastformen (Annahme)"]'));
  // E80 — ohne eigene Viertelstunden: zwei benannte Lastformen als Annahme, Satz und ⓘ
  const shapes = { ...offer, profile: 'shapes', profile_band: { low: 1, high: 1.1429, months: 1 }, counts: { ...offer.counts, own: 0, month_mean: 11 } };
  const sh = html({ ...base, offers: [shapes] });
  const li = sh.querySelector('[data-role="dyn-drivers"] li');
  t('Lastformen: „gleichmäßig“ bis „abends doppelt“, Faktor 1 bis 1,14, mit ⓘ', /Tagesverlauf angenommen/.test(txt(li)) && /„gleichmäßig“/.test(txt(li))
    && /„abends doppelt“/.test(txt(li)) && /Faktor 1 bis 1,14/.test(txt(li))
    && /von 17 bis 21 Uhr doppelt/.test(li.querySelector('.info-btn')?.dataset.infoText || ''), txt(li));
  // v3.15.1 (#135) — der Satz nennt den Zähler, dem die Viertelstunden fehlen (Name entschärft)
  d = [...html({ ...base, series_missing: [{ id: 'm2', name: 'Wärmepumpe <b>' }], offers: [unknown] }).querySelectorAll('[data-role="dyn-drivers"] li')].map(txt);
  t('fehlende Viertelstunden eines Subzählers genannt', d[1] === 'Für deinen ganzen Tagesverlauf fehlen die Viertelstunden von Wärmepumpe <b>.', d.join(' | '));
  t('ohne fehlende Reihe kein Satz', !/fehlen die Viertelstunden/.test(txt(html({ ...base, series_missing: [], offers: [unknown] }))));
  const own = { ...offer, profile: 'own', counts: { own: 11, month_mean: 0, previous_year: 0, missing: 1, no_real: 0 } };
  d = [...html({ ...base, offers: [own] }).querySelectorAll('[data-role="dyn-drivers"] li')].map(txt);
  t('alle Monate mit Viertelstunden', /In allen 11 Monaten/.test(d[0]), d[0]);
  const mme = { ...base, metering: { ...base.metering, device: 'mme', current_cap_eur: 25, extra_eur_year: 5 } };
  d = [...html({ ...mme, offers: [offer] }).querySelectorAll('[data-role="dyn-drivers"] li')].map(txt);
  t('mME: Obergrenze minus heutiges Gerät', d.some(x => /Obergrenze 30,00\s€ minus 25,00\s€ für dein heutiges Gerät/.test(x)), d.join(' | '));
  const entered = { ...offer, inputs: { ...offer.inputs, metering_eur_year: 60 }, totals: { ...offer.totals, metering_basis: 'entered' } };
  d = [...html({ ...base, offers: [entered] }).querySelectorAll('[data-role="dyn-drivers"] li')].map(txt);
  t('eingetragener Betrag', d.some(x => /60,00\s€ im Jahr, wie am Angebot eingetragen/.test(x)), d.join(' | '));
  const imsys = { ...base, metering: { ...base.metering, device: 'imsys', extra_eur_year: 0, one_off_eur: 0 } };
  d = [...html({ ...imsys, offers: [{ ...offer, totals: { ...offer.totals, metering_basis: 'none' } }] }).querySelectorAll('[data-role="dyn-drivers"] li')].map(txt);
  t('schon ein intelligentes Messsystem', d.some(x => /schon ein intelligentes Messsystem/.test(x)), d.join(' | '));
  const prev = { ...offer, counts: { ...offer.counts, previous_year: 2 } };
  d = [...html({ ...base, offers: [prev] }).querySelectorAll('[data-role="dyn-drivers"] li')].map(txt);
  t('Vorjahresmonate als Annahme (Plural)', d.some(x => /2 Monate ohne eigenen Börsenpreis rechnen mit demselben Monat eines Vorjahres/.test(x)), d.join(' | '));
}

console.log('Ohne Spanne, ohne Preise, Laden');
{
  const flat = { ...offer, totals: { ...offer.totals, dynamic_eur_high: 854.71, metering_eur_high: 0, metering_eur: 0, one_off_eur: 0,
    delta_eur: -102.29, delta_eur_low: -102.29, delta_eur_high: -102.29 } };
  const h = html({ ...base, offers: [flat] });
  t('ohne Spanne kein „Je nach Annahmen“', !/Je nach Annahmen/.test(txt(h)) && /mit Grundpreis und Messsystem/.test(txt(h.querySelectorAll('.tile')[1])), txt(h.querySelectorAll('.tile')[1]));
  const none = html({ ...base, offers: [{ ...offer, totals: null }] });
  t('ohne Preis in allen Monaten: Hinweis, keine Kacheln', !!none.querySelector('[data-role="dyn-none"]') && !none.querySelector('.tile'));
  t('ohne Preis: der Satz fragt nach den Börsenpreisen', /Lade die Börsenpreise/.test(txt(none.querySelector('[data-role="dyn-none"]'))));
  // v3.15.1 (#134) — Preise da, aber der Vertrag beginnt erst in diesem Monat: nicht nach Preisen fragen
  const noBill = html({ ...base, offers: [{ ...offer, totals: null, counts: { own: 0, month_mean: 0, previous_year: 0, missing: 0, no_real: 2 }, missing_months: [], no_real_months: ['2025-11', '2025-12'] }] });
  t('kein Monat ganz abgerechnet: eigener Satz', /Keiner der Monate ist ganz abgerechnet/.test(txt(noBill.querySelector('[data-role="dyn-none"]'))) && !/Lade die Börsenpreise/.test(txt(noBill)), txt(noBill));
  t('… und die Monate sind genannt', /Nicht oder nur zum Teil abgerechnet: Nov\.? 2025, Dez\.? 2025\. Diese Monate zählen nicht mit\./.test(txt(noBill)), txt(noBill));
  const load = html({ ...base, load_months: [{ year: 2025, month: 2 }, { year: 2025, month: 3 }], offers: [offer] });
  t('Hinweis auf fehlende Viertelstundenpreise (Plural)', /Für 2 Monate mit deinen Viertelstunden fehlen/.test(txt(load.querySelector('[data-role="dyn-load-hint"]'))));
  const shapes = html({ ...base, load_months: [{ year: 2025, month: 2 }, { year: 2025, month: 3 }], load_for: 'shapes', offers: [offer] });
  t('ohne eigene Viertelstunden spricht der Hinweis nicht von deinen Viertelstunden', /^Für 2 Monate fehlen die Börsenpreise je Viertelstunde\./.test(txt(shapes.querySelector('[data-role="dyn-load-hint"]')))
    && !/deinen/.test(txt(shapes.querySelector('[data-role="dyn-load-hint"]'))), txt(shapes.querySelector('[data-role="dyn-load-hint"]')));
}

console.log('Knopf „Börsenpreise laden“: Reihenfolge, Fortschritt, Fehler');
{
  const plain = global.fetch;
  const answer = (data, status = 200) => new Response(JSON.stringify(status === 200 ? { success: true, data } : { success: false, error: 'SMARD antwortet nicht' }),
    { status, headers: { 'Content-Type': 'application/json' } });
  const run = async (failAt = null) => {
    const posts = [];
    const box = document.createElement('div');
    document.body.append(box);
    let reloads = 0;
    const seen = [];
    global.fetch = async (url, init = {}) => {
      const u = String(url);
      if ((init.method || 'GET') === 'POST' && u.includes('/api/market-prices/')) {
        posts.push(u.replace(/^.*\/api/, '/api'));
        const bar = box.querySelector('[data-role="dyn-progress"] progress');
        seen.push(`${bar.value}/${bar.max} ${txt(box.querySelector('[data-role="dyn-progress-text"]'))}`);
        return failAt === posts.length ? answer(null, 502) : answer({ slots: 1, months: 1 });
      }
      if (u.includes('/dynamic-tariff-check')) return answer({ ...base, load_months: [{ year: 2025, month: 2 }, { year: 2025, month: 10 }], offers: [offer] });
      return plain(url, init);
    };
    await C.mountDynamicTariff(box, 'm1', { onAddOffer() {}, onEditOffer() {}, onReload: async () => { reloads++; } });
    const btn = box.querySelector('[data-act="dyn-load"]');
    btn.click();
    const busy = btn.disabled && btn.getAttribute('aria-busy') === 'true' && !box.querySelector('[data-role="dyn-progress"]').hidden;
    for (let i = 0; i < 200 && reloads === 0 && !(failAt && !btn.disabled); i++) await new Promise(r => setTimeout(r, 10));
    global.fetch = plain;
    return { box, btn, posts, seen, busy, reloads };
  };
  const ok = await run();
  t('erst die Monatsreihe, dann je Monat die Viertelstundenpreise, danach neu rechnen', ok.reloads === 1 && ok.posts.join(' | ')
    === '/api/market-prices/sync-smard | /api/market-prices/sync-smard-intervals?year=2025&month=2 | /api/market-prices/sync-smard-intervals?year=2025&month=10', ok.posts.join(' | '));
  t('während des Ladens: Knopf gesperrt, Fortschritt sichtbar', ok.busy);
  t('echte Schritte mit Monat: 0/3, 1/3, 2/3', /^0\/3 Lade die Monatsmittel/.test(ok.seen[0]) && /^1\/3 .*Feb\.? 2025 \(1 von 2\)/.test(ok.seen[1])
    && /^2\/3 .*Okt\.? 2025 \(2 von 2\)/.test(ok.seen[2]), ok.seen.join(' | '));
  const bad = await run(2);
  t('Fehler: Abbruch, Knopf wieder frei, Fortschritt weg, nicht neu gerechnet', bad.posts.length === 2 && bad.reloads === 0 && !bad.btn.disabled
    && !bad.btn.hasAttribute('aria-busy') && bad.box.querySelector('[data-role="dyn-progress"]').hidden, JSON.stringify([bad.posts, bad.reloads, bad.btn.disabled]));
}

console.log('Gemeinsame Fortschrittsanzeige (components/progress.js, E68)');
{
  const { progressHtml, progressOf } = await import('../public/js/components/progress.js');
  const root = document.createElement('div');
  root.innerHTML = progressHtml('p', { cancel: true });
  const box = root.querySelector('[data-role="p"]'), bar = box.querySelector('progress'), cancel = root.querySelector('[data-role="p-cancel"]');
  const p = progressOf(root, 'p');
  t('vor dem Start versteckt, mit role=status', box.hidden && box.getAttribute('role') === 'status');
  let stopped = 0;
  p.start({ text: 'Rechnet …', onCancel: () => { stopped++; p.stop(); } });
  t('nicht teilbar: kein Prozentwert, Text und „Abbrechen“', !box.hidden && !bar.hasAttribute('value') && txt(root.querySelector('[data-role="p-text"]')) === 'Rechnet …' && !cancel.hidden && txt(cancel) === 'Abbrechen');
  cancel.click();
  t('„Abbrechen“ beendet die Anzeige', stopped === 1 && box.hidden);
  p.start({ total: 4 });
  p.step(3, 'März');
  t('teilbar: echter Stand 3 von 4, ohne „Abbrechen“', bar.value === 3 && bar.max === 4 && txt(root.querySelector('[data-role="p-text"]')) === 'März' && cancel.hidden);
}

console.log('Ausweichquelle Energy-Charts (b4c, #88)');
{
  const withEc = html({ ...base, energy_charts: true, offers: [{ ...offer, months: [
    priced('2025-01', 'month_mean', 80, 70, 90, { spot_source: 'energy_charts' }), priced('2025-02', 'month_mean', 80, 70, 90)] }] });
  const rows = [...withEc.querySelectorAll('section.fold[data-fold="dyn-months"] tbody tr')].map(r => txt(r.children[2]));   // seit fs3 data-fold (foldHtml)
  t('Monat aus Energy-Charts: „Monatsmittel · aus Energy-Charts“, der andere ohne Zusatz',
    / · aus Energy-Charts$/.test(rows[0]) && !/Energy-Charts/.test(rows[1]), rows.join(' | '));
  t('dann beide Quellen an der Karte', /Lücken gefüllt aus Energy-Charts\.info \(Fraunhofer ISE\), dieselben Daten: Bundesnetzagentur \| SMARD\.de \(CC BY 4\.0\)/
    .test(txt(withEc.querySelector('[data-role="dyn-energy-charts"]'))) && /SMARD\.de/.test(txt(withEc)));
  t('ohne Wert aus Energy-Charts: nur SMARD', !html({ ...base, offers: [offer] }).querySelector('[data-role="dyn-energy-charts"]'));

  t('Meldung: Zeitraum und Monate aus Energy-Charts', /^Börsenpreise .+ bis .+ übernommen\. 2 Monate davon aus Energy-Charts\.$/
    .test(C.marketLoadedText({ months: 5, from: '2025-06', to: '2026-02', energy_charts_months: 2 })),
    C.marketLoadedText({ months: 5, from: '2025-06', to: '2026-02', energy_charts_months: 2 }));
  t('Meldung ohne Energy-Charts wie bisher', !/Energy-Charts/.test(C.marketLoadedText({ months: 3, from: '2025-01', to: '2025-03' })));
  t('SMARD schweigt, nichts fehlt: kein „übernommen“', C.marketLoadedText({ months: 0, from: null, to: null, unchanged: true })
    === 'SMARD antwortet gerade nicht. Es fehlt kein Monat; die gespeicherten Börsenpreise bleiben.');

  // zweite Nennung: dieselbe Zeile an Karte, Kasten „Börsenstrompreise“ und Seite Flexibilität, jeweils nur mit Werten aus Energy-Charts
  t('zweite Nennung nur mit Werten aus Energy-Charts', C.energyChartsNote(false, 'x') === ''
    && /data-role="market-energy-charts">Lücken gefüllt aus Energy-Charts\.info/.test(C.energyChartsNote(true, 'market-energy-charts')));
  const tariffSrc = readFileSync(resolve(JS, 'views', 'tariff.js'), 'utf8');
  const flexSrc = readFileSync(resolve(JS, 'views', 'flexibility.js'), 'utf8');
  t('Kasten „Börsenstrompreise“ nennt Energy-Charts bei Monaten oder Tagen daraus',
    tariffSrc.includes("energyChartsNote(!!(mp?.energy_charts_months || mp?.energy_charts_days), 'market-energy-charts')"));
  t('Seite Flexibilität nennt Energy-Charts bei Tagen des Jahres daraus',
    flexSrc.includes("energyChartsNote(!!(r.prices?.available && r.prices?.energy_charts_days), 'flex-energy-charts')"));

  // Seite Flexibilität: Quelle der Reihe mit den Tagen aus Energy-Charts
  const F = await import(`${JS}/views/flexibility.js`);
  t('Reihe von SMARD mit drei Tagen aus Energy-Charts', F.seriesSourceText({ source: 'smard', source_days: { energy_charts: ['2025-02-01', '2025-02-02', '2025-02-03'] } })
    === 'SMARD · 3 Tage aus Energy-Charts', F.seriesSourceText({ source: 'smard', source_days: { energy_charts: ['a', 'b', 'c'] } }));
  t('Reihe, die Energy-Charts angelegt hat, und Reihe ohne Tage', F.seriesSourceText({ source: 'energy_charts', source_days: { energy_charts: ['2025-02-01'] } }) === 'Energy-Charts'
    && F.seriesSourceText({ source: 'smard' }) === 'SMARD' && F.seriesSourceText({ source: 'unbekannt' }) === 'Datei');

  // 429: kurze Pause abwarten, genau einmal neu fragen; lange Pause und andere Fehler gehen weiter
  const { marketStep, MARKET_WAIT_MAX_MS } = await import(`${JS}/api.js`);
  const limited = (ms) => Object.assign(new Error('Energy-Charts meldet zu viele Anfragen.'), { status: 429, code: 'errors.marketPrices.rateLimited',
    detail: { retry_at: new Date(Date.now() + ms).toISOString(), source: 'Energy-Charts', time: '14:03' } });
  let calls = 0, slept = null, said = null;
  const fast = (fn = () => {}) => ({ sleep: async (ms) => fn(ms), signal: null });
  const r = await marketStep(async () => { calls++; if (calls === 1) throw limited(30000); return 'geladen'; }, (d) => { said = d; }, fast((ms) => { slept = ms; }));
  t('kurze Pause: gesagt, gewartet (bis retry_at plus 1 s), ein zweiter Versuch', r === 'geladen' && calls === 2 && said?.time === '14:03'
    && slept > 29000 && slept <= 31000, JSON.stringify({ r, calls, slept }));
  calls = 0; slept = null;
  let thrown = null;
  try { await marketStep(async () => { calls++; throw limited(MARKET_WAIT_MAX_MS + 60000); }, () => {}, fast((ms) => { slept = ms; })); }
  catch (e) { thrown = e; }
  t('lange Pause: kein Warten, die Meldung geht weiter', thrown?.status === 429 && calls === 1 && slept === null);
  calls = 0; thrown = null;
  try { await marketStep(async () => { calls++; throw Object.assign(new Error('x'), { status: 502, code: 'errors.marketPrices.syncFailed' }); }, () => {}, fast()); }
  catch (e) { thrown = e; }
  t('anderer Fehler: kein zweiter Versuch', thrown?.status === 502 && calls === 1);
  calls = 0;
  try { await marketStep(async () => { calls++; throw limited(30000); }, () => {}, fast()); } catch (e) { thrown = e; }
  t('nach der Pause wieder 429: kein dritter Versuch', thrown?.status === 429 && calls === 2);
  // Ansicht während der Pause verlassen: kein zweiter Versuch, der Schritt endet nie (nichts malt über die neue Ansicht)
  calls = 0;
  const left = new AbortController();
  const step = marketStep(async () => { calls++; throw limited(30000); }, () => {}, { sleep: async () => { left.abort(); }, signal: left.signal });
  const outcome = await Promise.race([step.then(() => 'fertig', () => 'Fehler'), new Promise(res => setTimeout(() => res('offen'), 50))]);
  t('Ansicht verlassen: kein zweiter Versuch, keine Meldung', outcome === 'offen' && calls === 1, JSON.stringify({ outcome, calls }));
}

console.log('Stufe „Erfahren“');
{
  const src = readFileSync(resolve(JS, 'views', 'tariff.js'), 'utf8');
  t('Karte ab advanced', /<section id="t-dyn" data-min-level="advanced"/.test(src));
  t('Häkchen „Dynamischer Tarif“ ab advanced (nicht mehr expert)', /data-min-level="advanced"><label class="check"><input type="checkbox" id="s-dyn"/.test(src));
}

console.log(`  dynamic-tariff: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
