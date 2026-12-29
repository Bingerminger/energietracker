// =====================================================================
// v3.15.0 (B4, #88, E56) — Karte „Lohnt sich ein dynamischer Tarif?“ unter Wechsel prüfen (ab Stufe „Erfahren“).
//
// Legt jedes dynamische Angebot (Schattenvertrag) auf die letzten zwölf vollen Monate und vergleicht mit dem, was die
// Rechnung gekostet hat (GET /api/utility/strom/meters/{id}/dynamic-tariff-check, DynamicTariffService). Das Ergebnis
// ist eine Spanne mit Annahmen; die Karte nennt, was sie treibt (Tagesverlauf, Messsystem, Monate ohne Preis).
// Wörter wie die Werkstatt (`costChange`): „spart … €“ / „kostet … € mehr“, keine Saldo-Wörter (E79).
// Börsenpreise lädt ein Knopf: Monatsmittel, dann die Viertelstundenpreise der Monate mit eigenen Viertelstunden,
// Monat für Monat mit Fortschritt (components/progress.js, E68).
// =====================================================================

import { api, marketStep } from '../api.js';
import { t, tp } from '../lib/i18n.js';
import { fmt as f, escapeHtml as esc } from '../lib/format.js';
import { info, infoNote } from './info.js';
import { tilesHtml, foldHtml } from '../lib/blocks.js';
import { costChange } from '../lib/semantics.js';
import { toastOk, toastErr } from './toast.js';
import { progressHtml, progressOf } from './progress.js';

const ym2 = (y, m) => `${y}-${String(m).padStart(2, '0')}`;
const ct = (v) => (v == null ? '–' : `${f.num(v, 2)} ct`);

/**
 * @param {HTMLElement} box
 * @param {string} meterId
 * @param {{onAddOffer: () => void, onEditOffer: (id: string) => void, onReload: () => Promise<void>}} hooks
 */
export async function mountDynamicTariff(box, meterId, hooks) {
  box.innerHTML = `<div class="card"><div class="loading" role="status">${esc(t('tariff.dyn.computing'))}</div></div>`;
  let d;
  try { d = await api.dynamicTariffCheck(meterId); } catch (e) {
    box.innerHTML = `<div class="card"><div class="infobox infobox--fehler">${esc(e.message || e)}</div></div>`;
    return;
  }
  box.innerHTML = dynamicCardHtml(d);
  box.querySelector('[data-act="dyn-add"]')?.addEventListener('click', () => hooks.onAddOffer());
  box.querySelectorAll('[data-act="dyn-edit"]').forEach(b => b.addEventListener('click', () => hooks.onEditOffer(b.dataset.id)));
  const btn = box.querySelector('[data-act="dyn-load"]');
  btn?.addEventListener('click', () => loadPrices(box, d, btn, hooks.onReload));
}

/** Börsenpreise laden: erst die Monatsreihe (ein Abruf), dann je Monat mit eigenen Viertelstunden deren Preise. */
async function loadPrices(box, d, btn, onReload) {
  const progress = progressOf(box, 'dyn-progress');
  const months = d.load_months || [];
  btn.disabled = true; btn.setAttribute('aria-busy', 'true');
  progress.start({ total: 1 + months.length });
  // v3.15.0 (b4c) — nach 429 eine kurze Pause abwarten und weitermachen (Energy-Charts: 2 Anfragen je Minute)
  const waiting = (dt) => progress.say(t('tariff.market.waiting', { source: dt?.source || '', time: dt?.time || '' }));
  try {
    progress.say(t('tariff.dyn.loadingMonthly'));
    await marketStep(() => api.syncSmard(), waiting);
    progress.step(1);
    for (let i = 0; i < months.length; i++) {
      const { year, month } = months[i];
      progress.say(t('tariff.dyn.loadingMonth', { month: f.month(ym2(year, month)), n: i + 1, total: months.length }));
      await marketStep(() => api.syncSmardIntervals(year, month), waiting);
      progress.step(2 + i);
    }
    toastOk(t('tariff.dyn.loaded'));
    await onReload();
  } catch (e) {
    toastErr(e.message || e);
    btn.disabled = false; btn.removeAttribute('aria-busy'); progress.stop();
  }
}

/**
 * v3.15.0 (b4c, #88) — Meldung nach „Von SMARD laden“ (Kasten Börsenstrompreise unter „Wechsel prüfen“): nichts Neues
 * (`unchanged`), sonst der Zeitraum und wie viele Monate aus der Ausweichquelle Energy-Charts stammen.
 * @param {{months: number, from: ?string, to: ?string, unchanged?: boolean, energy_charts_months?: number}} r
 */
export function marketLoadedText(r) {
  if (r?.unchanged) return t('tariff.market.nothingNew');
  const text = t('tariff.market.loaded', { from: f.month(r.from), to: f.month(r.to) });
  return r?.energy_charts_months ? `${text}. ${tp('tariff.market.loadedEnergyCharts', r.energy_charts_months, { count: r.energy_charts_months })}` : text;
}

/**
 * v3.15.0 (b4c, #88) — die zweite Nennung, sobald ein gespeicherter Börsenpreis (auch nur zum Teil) aus Energy-Charts stammt
 * (CC BY 4.0 verlangt die Nennung von Energy-Charts.info): Karte, Kasten „Börsenstrompreise“, Seite Flexibilität. Leer ohne.
 * @param {boolean} on
 * @param {string} role  data-role der Zeile
 */
export function energyChartsNote(on, role) {
  return on ? `<p class="muted small" data-role="${esc(role)}">${esc(t('tariff.market.attributionEnergyCharts'))}</p>` : '';
}

/** Die ganze Karte als HTML (exportiert für die Tests). */
export function dynamicCardHtml(d) {
  const offers = d?.offers || [];
  const body = !d?.period?.months
    ? `<p class="infobox infobox--info">${esc(t('tariff.dyn.noMonths'))}</p>`
    : offers.length === 0
      ? `<p>${esc(t('tariff.dyn.empty'))}</p>`
      : offers.map(o => offerHtml(o, d, offers.length > 1)).join('');
  // v3.15.0 (Feinschliff fs3) — ohne Angebot standen „Dynamisches Angebot eintragen“ und „Börsenpreise laden“ rechts in zwei
  // Reihen, der Text links, dazwischen Leere: jetzt linksbündig wie auf den übrigen Karten, beide in einer Reihe
  const add = d?.period?.months && offers.length === 0
    ? `<button type="button" class="btn btn--primary btn--sm" data-act="dyn-add">${esc(t('tariff.dyn.add'))}</button>` : '';
  const loadHint = (d?.load_months || []).length
    ? `<p class="muted small" data-role="dyn-load-hint">${esc(tp(d.load_for === 'shapes' ? 'tariff.dyn.loadHintShapes' : 'tariff.dyn.loadHint', d.load_months.length))}</p>` : '';
  return `<div class="card dyn-tariff" data-role="dyn-tariff">
    <h2 class="card__title">${esc(t('tariff.dyn.title'))}${info('dynamicTariff')}</h2>
    <p class="muted small">${esc(t('tariff.dyn.lead'))}</p>
    ${body}
    ${loadHint}
    <div class="form-actions dyn-tariff__aktionen" data-role="dyn-actions">${add}<button type="button" class="btn btn--ghost btn--sm" data-act="dyn-load">${esc(t('tariff.dyn.load'))}</button></div>
    ${progressHtml('dyn-progress')}
    <p class="muted small">${esc(t('tariff.market.attribution'))}</p>
    ${energyChartsNote(!!d?.energy_charts, 'dyn-energy-charts')}
  </div>`;
}

function offerHtml(o, d, many) {
  const tt = o.totals;
  const head = `<div class="dyn-tariff__head" style="margin-bottom: var(--sp-3)">${many ? `<h3 class="dyn-tariff__label">${esc(o.label)}</h3>` : ''}
    <button type="button" class="btn btn--ghost btn--sm" data-act="dyn-edit" data-id="${esc(o.contract_id)}">${esc(t('tariff.dyn.edit'))}</button></div>`;
  if (!tt) {
    // v3.15.1 (#134) — Preise da, aber kein ganz abgerechneter Monat (der Vertrag beginnt erst): nicht nach Preisen fragen
    const why = (o.counts?.no_real || 0) > 0 ? 'tariff.dyn.noBill' : 'tariff.dyn.noPrices';
    return `${head}<p class="infobox infobox--info" data-role="dyn-none">${esc(t(why))}</p>${driversHtml(o, d)}`;
  }
  const dynTotal = tt.dynamic_eur + tt.metering_eur;
  const lowTotal = tt.dynamic_eur_low + tt.metering_eur_low;
  const highTotal = tt.dynamic_eur_high + tt.metering_eur_high + tt.one_off_eur;
  const change = costChange(tt.delta_eur, f.eur0);
  const lo = costChange(tt.delta_eur_low, f.eur0);
  const hi = costChange(tt.delta_eur_high, f.eur0);
  const ranged = lo.text !== hi.text;
  const first = o.months.find(m => m.dynamic_eur != null)?.ym || d.period.from;
  const last = [...o.months].reverse().find(m => m.dynamic_eur != null)?.ym || d.period.to;
  return `${head}
    ${tilesHtml([
      { title: t('tariff.dyn.tile.real'), value: f.money(tt.real_eur), note: tp('tariff.dyn.tile.realNote', tt.months, { kwh: f.int(tt.kwh) }), role: 'dyn-real' },
      { title: t('tariff.dyn.tile.dynamic'), value: f.money(dynTotal),
        note: ranged ? t('tariff.dyn.tile.dynamicRange', { low: f.money(lowTotal), high: f.money(highTotal) }) : t('tariff.dyn.tile.dynamicNote'), role: 'dyn-dynamic' },
      { title: t('tariff.dyn.tile.diff'), value: change.text, note: ranged ? t('tariff.dyn.range', { low: lo.text, high: hi.text }) : '', role: 'dyn-diff' },
    ], { label: t('tariff.dyn.title') })}
    <p data-role="dyn-verdict" data-tone="${esc(change.tone)}"><strong>${esc(t('tariff.dyn.verdict', { from: f.month(first), to: f.month(last), change: change.text }))}</strong></p>
    <p class="muted small">${esc(t('tariff.dyn.limit'))}</p>
    ${driversHtml(o, d)}
    ${/* v3.15.0 (Feinschliff fs3, fs-F7) — der eine Aufklapper der App statt eines rohen <details> */ ''}
    ${foldHtml({ id: `dyn-months-${String(o.contract_id || 'x').replace(/[^a-z0-9_-]/gi, '')}-head`, level: 3, flat: true, cls: 'dyn-tariff__months',
      role: 'dyn-months', title: t('tariff.dyn.perMonth'), body: monthsTableHtml(o) })}`;
}

/** Was die Spanne treibt: Tagesverlauf, Preisauflösung, Messsystem, Monate ohne Preis oder ohne Vergleich. */
function driversHtml(o, d) {
  const items = [];
  const c = o.counts || {};
  if (o.profile === 'own') items.push(tp('tariff.dyn.driver.profileOwn', c.own));
  else if (o.profile === 'own_band') {
    items.push(t('tariff.dyn.driver.profileBand', { low: f.dec(o.profile_band.low, 2), high: f.dec(o.profile_band.high, 2) }));
  } else if (o.profile === 'shapes') {
    // E80 — zwei benannte Lastformen als Annahme: Satz und ⓘ an der Karte
    items.push({ html: `${esc(t('tariff.dyn.driver.profileShapes', { low: f.dec(o.profile_band.low, 2), high: f.dec(o.profile_band.high, 2) }))}${shapesInfo()}` });
  } else items.push({ html: `${esc(t('tariff.dyn.driver.profileUnknown'))}${shapesInfo()}` });
  // v3.15.1 (#135) — ein Subzähler mit eigenem Vertrag oder ein Zählwerk ohne Viertelstunden: Der Lastgang des Vertrags ist nicht bekannt
  if ((d.series_missing || []).length) items.push(t('tariff.dyn.driver.seriesMissing', { list: d.series_missing.map(x => x.name).join(', ') }));
  if (c.own > 0) items.push(t('tariff.dyn.driver.resolution', { date: f.date(d.quarter_hour_from) }));
  const m = d.metering || {};
  const basis = o.totals?.metering_basis || (m.extra_eur_year > 0 ? 'cap' : 'none');
  if (basis === 'entered') items.push(t('tariff.dyn.driver.meteringEntered', { amount: f.money(o.inputs.metering_eur_year) }));
  else if (basis === 'cap') {
    items.push(t(m.current_cap_eur > 0 ? 'tariff.dyn.driver.meteringCap' : 'tariff.dyn.driver.meteringCapFull',
      { extra: f.money(m.extra_eur_year), cap: f.money(m.cap_eur), current: f.money(m.current_cap_eur) })
      + (m.one_off_eur > 0 ? ' ' + t('tariff.dyn.driver.meteringOneOff', { amount: f.money(m.one_off_eur) }) : ''));
  } else if (m.device === 'imsys') items.push(t('tariff.dyn.driver.meteringNone'));
  if ((o.missing_months || []).length) items.push(t('tariff.dynamic.missingMonths', { list: o.missing_months.map(x => f.month(x)).join(', ') }));
  if (c.previous_year > 0) items.push(tp('tariff.dyn.driver.previousYear', c.previous_year));
  if ((o.no_real_months || []).length) items.push(t('tariff.dyn.driver.noReal', { list: o.no_real_months.map(x => f.month(x)).join(', ') }));
  return `<p class="small"><strong>${esc(t('tariff.dyn.drivers'))}</strong></p>
    <ul class="small" data-role="dyn-drivers">${items.map(x => `<li>${typeof x === 'string' ? esc(x) : x.html}</li>`).join('')}</ul>`;
}

/** ⓘ zu den zwei Lastformen „gleichmäßig“ und „abends doppelt“ (Annahme ohne eigene Viertelstunden, E80). */
const shapesInfo = () => infoNote(t('tariff.dyn.shapes.term'), t('tariff.dyn.shapes.text'));

/** v3.15.0 (b4c, #88) — Herkunft des Börsenpreises eines Monats: der Zusatz „aus Energy-Charts“, sonst nichts (SMARD). */
function basisText(m) {
  const base = basisOnly(m);
  return m.spot_source === 'energy_charts' ? `${base} · ${t('tariff.dyn.fromEnergyCharts')}` : base;
}

function basisOnly(m) {
  if (m.basis === 'own') return t(m.resolution === 15 ? 'tariff.dyn.basis.own15' : 'tariff.dyn.basis.own60');
  if (m.basis === 'month_mean') return t('tariff.dyn.basis.monthMean');
  if (m.basis === 'previous_year') return t('tariff.dyn.basis.previousYear', { month: f.month(m.from) });
  if (m.basis === 'missing') return t('tariff.dyn.basis.missing');
  return t('tariff.dyn.basis.noReal');
}

function monthsTableHtml(o) {
  const rows = o.months.map(m => {
    const spot = m.spot_ct == null ? '–'
      : m.spot_ct_low !== m.spot_ct_high ? t('tariff.dyn.spotRange', { ct: ct(m.spot_ct), high: ct(m.spot_ct_high) }) : ct(m.spot_ct);
    return `<tr data-basis="${esc(m.basis)}">
      <td>${esc(f.month(m.ym))}</td>
      <td class="num">${esc(f.int(m.kwh))}</td>
      <td>${esc(basisText(m))}</td>
      <td class="num">${esc(spot)}</td>
      <td class="num">${esc(m.dynamic_eur == null ? '–' : f.money(m.dynamic_eur))}</td>
      <td class="num">${esc(m.real_eur == null ? '–' : f.money(m.real_eur))}</td>
    </tr>`;
  }).join('');
  return `<div class="table-wrap"><table class="table">
    <thead><tr><th>${esc(t('tariff.dyn.col.month'))}</th><th class="num">kWh</th><th>${esc(t('tariff.dyn.col.basis'))}</th>
      <th class="num">${esc(t('tariff.dyn.col.spot'))}</th><th class="num">${esc(t('tariff.dyn.col.dynamic'))}</th><th class="num">${esc(t('tariff.dyn.col.real'))}</th></tr></thead>
    <tbody>${rows}</tbody></table></div>`;
}
