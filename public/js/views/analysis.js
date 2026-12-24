// =====================================================================
// Energietracker v1.1.0 — Analysis view (per utility):
//   - HGT scatter + regression (only for HGT-relevant utilities)
//   - Year-over-year comparison chart + YoY delta widget (F-04)
//   - Contract-end reminders (F-05)
//   - Water spar-index (F-10)
//   - Anomalies (per meter)
// =====================================================================

import { api } from '../api.js';
import { activeUtilities, getSettings } from '../state.js';
import { fmt, escapeHtml, monthShortNames } from '../lib/format.js';
import { makeChart, utilColor, tokenColor, chartTableHtml } from '../components/chart.js';
import { isPartial, daysInMonth } from '../lib/chart-data.js';
import { isInterpolated, interpolationNote, interpolationLegend, markTitle, MARK } from '../lib/interpolation.js';   // v3.7.0 (#37), v3.14.0 (A1)
import { atLeast } from '../lib/levels.js';
import { toastErr, toastOk } from '../components/toast.js';
import { t, tp } from '../lib/i18n.js';
import { info } from '../components/info.js';
import { isFeedIn, isGeneration, moreIsBetter, changeTone } from '../lib/semantics.js';
import { periodMode, billingApplies, periodName, periodsWithData, periodRows, refMonth, slotLabels } from '../lib/billing-period.js';   // v3.6.0 (F1030)
import { periodModeHtml, wirePeriodMode, calendarOnlyNote } from '../components/period-mode.js';
import { heatLimitFacts, applyHeatLimit } from '../lib/heat-limit.js';   // v3.9.0 (#38)
import { artIcon } from '../lib/icons.js';
import { rich } from '../lib/rich.js';   // v3.15.0 (#102) — Hinweis „nur Warmwasser“
import { foldHtml, wireFolds } from '../lib/blocks.js';   // v3.15.0 (a4) — der eine Aufklapper

// Locale-bewusste Kurz-Monatsnamen für die Chart-Achsen. v2.2.0: aus der
// gemeinsamen Intl-Quelle in lib/format.js statt einer zweiten, nur auf de/en
// gepflegten Tabelle.
const monthNames = () => monthShortNames();

let charts = [];
// v3.10.0 (GitHub #36) — Auswahl (Art, Zähler) über das Neuzeichnen am Ort hinweg: Kalender-/
// Abrechnungsjahr umschalten ließ die Analyse bei Strom wieder mit der ersten Art beginnen
let lastPick = null;
// v3.15.0 (#92, Paket a12b) — Jahresvergleich gemessen oder witterungsbereinigt, je Art, solange die Seite offen ist
// (wie „Gemessen | Witterungsbereinigt“ am Monatsdiagramm der Verbrauchsansicht)
const yearsMode = {};

export async function render(container, _params = [], ctx = {}) {
  container.innerHTML = `<div class="loading">${t('analysis.loading')}</div>`;
  // v2.2.0 — wie Dashboard und Seitenleiste nur die aktiven Verbrauchsarten.
  const utilities = await activeUtilities();
  if (!utilities.length) {
    container.innerHTML = `<div class="infobox infobox--info">${escapeHtml(t('analysis.noUtilities'))}</div>`;
    return;
  }

  container.innerHTML = `
    <div class="section-head">
      <h1>${t('analysis.title')}</h1>
      <div class="section-actions">
        <select class="select" id="util-select" aria-label="${t('analysis.selectUtility')}">
          ${utilities.map(u => `<option value="${u.key}">${escapeHtml(u.label)}</option>`).join('')}
        </select>
        <select class="select" id="meter-select" aria-label="${t('analysis.selectMeter')}"></select>
      </div>
    </div>
    <div id="analysis-body"><div class="loading">…</div></div>
  `;

  const utilSel  = container.querySelector('#util-select');
  const meterSel = container.querySelector('#meter-select');
  const body     = container.querySelector('#analysis-body');
  let keep = ctx.inPlace && lastPick && utilities.some(u => u.key === lastPick.utility) ? lastPick : null;
  if (keep) utilSel.value = keep.utility;

  async function reload() {
    destroyCharts();
    const utility = utilities.find(u => u.key === utilSel.value);
    body.innerHTML = `<div class="loading">${t('analysis.loading')}</div>`;
    const meters = await api.meters(utility.key);
    meterSel.innerHTML = meters.map(m => `<option value="${escapeHtml(m.id)}">${escapeHtml(m.name)}</option>`).join('');
    if (keep?.meter && meters.some(m => m.id === keep.meter)) meterSel.value = keep.meter;
    keep = null;
    lastPick = { utility: utilSel.value, meter: meterSel.value };
    if (!meters.length) { body.innerHTML = `<p class="muted">${t('analysis.noMeters')}</p>`; return; }
    await renderForMeter(utility, meterSel.value || meters[0].id, body);
  }

  utilSel.addEventListener('change', reload);
  meterSel.addEventListener('change', async () => {
    const utility = utilities.find(u => u.key === utilSel.value);
    lastPick = { utility: utilSel.value, meter: meterSel.value };
    destroyCharts();
    body.innerHTML = `<div class="loading">${t('analysis.loading')}</div>`;
    await renderForMeter(utility, meterSel.value, body);
  });

  await reload();

  return destroyCharts;
}

function destroyCharts() {
  charts.forEach(c => { try { c.destroy(); } catch {} });
  charts = [];
}

/**
 * v3.15.0 (#102) — Rechnet die Analyse diesen Zähler mit Heizung (Heizkurve, Heizgradtage in der Tabelle) oder ist er ein
 * Gaszähler nur für Warmwasser (Rolle `hot_water`, Jahresprofil und Hinweis)? Wie Utilities::isHeatingMeter am Server.
 * @returns {{heating: boolean, hotWater: boolean}}
 */
export function meterHeating(u, meter) {
  const hotWater = !!u?.hgt_relevant && meter?.role === 'hot_water';
  return { heating: !!u?.hgt_relevant && !hotWater, hotWater };
}

async function renderForMeter(u, meterId, body) {
  let meterData;
  try { meterData = await api.meterConsumption(u.key, meterId, null, { heatLimit: !!u.hgt_relevant }); }
  catch (e) { toastErr(e.message); body.innerHTML = `<div class="infobox infobox--fehler">${escapeHtml(e.message)}</div>`; return; }
  // Contract status drives the F-05 contract-end reminder. It is optional —
  // a meter without contracts simply yields no reminder banner.
  let contractStatus = null;
  try { contractStatus = await api.contractStatus(u.key, meterId); }
  catch { contractStatus = null; }

  const monthly     = meterData.monthly || [];
  // v3.9.0 (#38) — Monate, die jedes Jahr gleich danebenliegen, sind ein Muster: eine Zeile je Kalendermonat
  const anomalies   = (meterData.anomalies || []).filter(a => !a.pattern);
  const patterns    = groupPatterns(meterData.anomalies || []);
  const shownCount  = anomalies.length + patterns.length;
  const regressions = meterData.regressions || {};
  const baseline    = meterData.baseline || null;              // F1011
  const comparison  = meterData.baseline_comparison || null;   // F1011
  const consKey     = u.consumption_unit === 'kWh' ? 'kwh' : 'm3';
  // v3.6.0 (F1030, #33) — Jahresvergleich nach Abrechnungsperioden (vom
  // Server); ohne Perioden mit Daten (etwa Verbrauch je Zeitraum) Kalenderjahr
  const wantBilling = billingApplies(u) && periodMode() === 'billing';
  const bp = wantBilling ? await api.billingPeriods(u.key, meterId).catch(() => null) : null;
  const bList = periodsWithData(bp?.periods);
  const seriesOf = (valKey) => (bList.length ? periodSeries(bList, monthly, consKey, valKey) : yearSeries(monthly, consKey, valKey));
  const series = bList.length ? periodSeries(bList, monthly, consKey) : yearSeries(monthly, consKey);
  const modeBar = billingApplies(u)
    ? `<div class="period-mode-bar">${periodModeHtml(wantBilling ? 'billing' : 'calendar')}</div>`
    : calendarOnlyNote(u.label);
  // v3.7.0 (GitHub #37) — ein Hinweis, wenn Monatswerte verteilt statt gemessen sind
  // v3.15.0 (#102) — ein Gaszähler nur für Warmwasser folgt nicht dem Wetter: Jahresprofil statt Heizkurve, und die Seite sagt es
  const { hotWater, heating } = meterHeating(u, meterData.meter);
  // v3.15.0 (#92, Paket a12b) — Jahresvergleich „Gemessen | Witterungsbereinigt“: dieselben Zeilen, das Feld
  // `heat_adjusted` (Kalenderjahr: Monatszeilen, Abrechnungsjahr: Periodenmonate vom Server), keine Rechnung im Browser.
  // Nur für Zähler, die heizen (nur Warmwasser: bereinigt = gemessen) und Reihen mit bereinigten Werten
  const canAdjust = heating && series.keys.some(k => (series.rows[k] || []).some(r => r?.heat_adjusted != null));
  const yearsShown = (mode) => (mode === 'adjusted' ? adjustedSeries(seriesOf('heat_adjusted')) : series);
  let yearsNow = canAdjust && yearsMode[u.key] === 'adjusted' ? 'adjusted' : 'measured';
  const shownSeries = yearsShown(yearsNow);
  const interpText = interpolationNote({ rows: monthly, info: meterData.interpolation || null,
    heat: heating && meterData.regressions_note !== 'delivery_modelled' });
  const anomalyLimit = (baseline?.limits || []).find(l => l.key === 'anomalies' && !l.ok) || null;
  // v3.15.0 (a4, E49) — lange Ansicht: Muster und Liste der auffälligen Monate mit ihrer Erklärung im Aufklapper, beim ersten
  // Aufruf zu; die Zahl steht im Titel der Karte. Güte und Heizgrenze bleiben darüber sichtbar. Ohne Auffälligkeiten der Satz.
  const anomalyFold = (html) => shownCount ? foldHtml({ id: 'analysis-anomalies', level: 4, flat: true, key: 'et.fold.analysis-anomalies',
    title: t('analysis.anomaliesList'), role: 'analysis-anomalies', body: html }) : html;

  body.innerHTML = `
    ${modeBar}
    ${renderContractReminders(contractStatus)}
    ${hotWater ? `<p class="infobox infobox--info" data-role="hot-water-note">${rich('analysis.hotWaterOnly')}</p>` : ''}
    ${interpText ? `<p class="infobox infobox--info" data-role="interpolation-note"><span aria-hidden="true">${MARK}</span> ${escapeHtml(interpText)}</p>` : ''}
    <div data-min-level="expert">${renderBaselineBlock(baseline, comparison, u)}</div>
    ${u.key === 'wasser' ? await renderWaterSparindex(monthly) : ''}
    <div class="grid grid-2">
      ${heating && meterData.regressions_note === 'delivery_modelled' ? `
        <div class="card">
          <h3 class="card__title">${t('analysis.hgtTitle')}</h3>
          <p class="muted">${t('analysis.deliveryModelled')}</p>
        </div>
      ` : heating ? `
        <div class="card">
          <h3 class="card__title">${t('analysis.hgtTitle')}${info('heatingSignature')}</h3>
          <div class="chart-wrap"><canvas id="ch-hdd"></canvas></div>
          <div data-role="hdd-data"></div>
          <div class="regression-summary" id="reg-summary"></div>
        </div>
      ` : `
        <div class="card">
          <h3 class="card__title">${t('analysis.seasonalTitle')}</h3>
          <div class="chart-wrap"><canvas id="ch-seasonal"></canvas></div>
          <div data-role="seasonal-data"></div>
          <p class="muted">${t('analysis.notTempDependent', { label: escapeHtml(hotWater ? (meterData.meter?.name || u.label) : u.label) })}</p>
        </div>
      `}

      <div class="card" data-role="years-card">
        <h3 class="card__title">${t(series.billing ? 'billing.analysis.title' : 'analysis.yearComparison')}${canAdjust ? yearsModeHtml(yearsNow) : ''}</h3>
        <div class="chart-wrap"><canvas id="ch-years"></canvas></div>
        <div data-role="years-data"></div>
        <p class="fussnote" data-role="years-adjusted-note"${yearsNow === 'adjusted' ? '' : ' hidden'}>${escapeHtml(yearsAdjustedNote(shownSeries))}</p>
      </div>
    </div>

    <div data-role="yoy">${renderYoyWidget(shownSeries, u)}</div>

    <div class="card" style="margin-top: var(--sp-5)">
      <h3 class="card__title">${t('analysis.anomalies', { count: shownCount })}${info('anomaly')}</h3>
      ${qualityHtml(meterData.anomaly_quality, shownCount, !!meterData.heat_limit?.suggest)}
      ${heatLimitHtml(meterData.heat_limit, u.consumption_unit)}
      ${anomalyFold(`
      ${patterns.length ? patternsHtml(patterns, u) : ''}
      ${anomalies.length === 0 ? (meterData.anomaly_quality?.model_quality === 'poor' || patterns.length ? ''
        // v3.7.0 (#37) — zu wenig geprüfte Monate (etwa alle verteilt): das sagen, nicht „alle im Erwartungsbereich“
        : anomalyLimit ? `<p class="muted" data-role="anomaly-limit">${t('analysis.baseline.limit.anomalies', { need: anomalyLimit.need, have: anomalyLimit.have })}</p>`
        : `<p class="muted">${t('analysis.noAnomalies')}</p>`) : `
        <p class="muted" style="margin-bottom:12px">
          ${heating ? t('analysis.anomalyExplainHgt') : t('analysis.anomalyExplainSeasonal')}
        </p>
        <div class="table-wrap"><table class="table">
          <thead><tr>
            <th scope="col">${t('analysis.anomalyCol.month')}</th>
            <th scope="col" class="num">${t(isFeedIn(u) ? 'analysis.anomalyCol.feedIn' : isGeneration(u) ? 'analysis.anomalyCol.generation' : 'analysis.anomalyCol.consumption')}</th>
            <th scope="col" class="num">${t('analysis.anomalyCol.expected')}</th>
            <th scope="col" class="num">${t('analysis.anomalyCol.deltaAbs')}</th>
            <th scope="col" class="num">${t('analysis.anomalyCol.deltaPct')}</th>
            <th scope="col" class="num">${t('analysis.anomalyCol.sigma')}</th>
            ${u.hgt_relevant ? `<th scope="col" class="num">${t('analysis.anomalyCol.hgt')}</th><th scope="col" class="num">${t('analysis.anomalyCol.temp')}</th>` : ''}
          </tr></thead>
          <tbody>
            ${anomalies.map(a => {
              const z = a.z_score ?? 0;
              const val = a.value ?? 0;
              const dev = a.deviation ?? 0;
              const pct = a.percent ?? 0;
              // v2.13.0 (Review FE-06) — mehr Einspeisung ist gut
              const cls = changeTone(z, u) || 'ton-ok';
              const unit = u.consumption_unit;
              return `
                <tr>
                  <td><strong>${fmt.month(a.ym)}</strong></td>
                  <td class="num">${fmt.unit(val, unit, 0)}</td>
                  <td class="num">${fmt.unit(a.expected, unit, 0)}</td>
                  <td class="num ${cls}">${dev >= 0 ? '+' : ''}${fmt.num(dev, 0)}</td>
                  <!-- v2.15.0 (Review FE-08) — ohne Erwartung keine Abweichung in Prozent; bis v2.14 stand „+0,0 %“ -->
                  <td class="num ${a.expected > 0 ? cls : 'muted'}">${a.expected > 0 ? `${pct >= 0 ? '+' : ''}${fmt.pct(pct / 100, 1)}` : '–'}</td>
                  <td class="num ${cls}" style="font-weight:600">${z >= 0 ? '+' : ''}${fmt.num(z, 2)}</td>
                  ${u.hgt_relevant ? `<td class="num">${a.hdd != null ? fmt.int(a.hdd) : '–'}</td><td class="num">${a.avg_temp != null ? fmt.num(a.avg_temp, 1) + ' °C' : '–'}</td>` : ''}
                </tr>`;
            }).join('')}
          </tbody></table></div>
      `}`)}
    </div>
  `;
  wireFolds(body);   // v3.15.0 (a4)

  // Render charts
  if (heating && meterData.regressions_note !== 'delivery_modelled') renderHgtScatter(monthly, u, consKey, regressions);
  else if (!heating) renderSeasonalProfile(monthly, u, consKey, body);
  let yearsChart = renderYearComparison(shownSeries, u, body);
  // v3.15.0 (#92) — der Umschalter zeichnet nur den Jahresvergleich neu (Diagramm, Tabelle, Satz, Vorjahrestabelle)
  for (const b of body.querySelectorAll('[data-years-mode]')) {
    b.addEventListener('click', () => {
      yearsNow = b.dataset.yearsMode === 'adjusted' ? 'adjusted' : 'measured';
      yearsMode[u.key] = yearsNow;
      const s = yearsShown(yearsNow);
      charts = charts.filter(c => c !== yearsChart);   // das alte Diagramm räumt makeChart von der Fläche (destroyOn)
      yearsChart = renderYearComparison(s, u, body);
      const yoy = body.querySelector('[data-role="yoy"]');
      if (yoy) yoy.innerHTML = renderYoyWidget(s, u);
      const note = body.querySelector('[data-role="years-adjusted-note"]');
      if (note) { note.textContent = yearsAdjustedNote(s); note.hidden = yearsNow !== 'adjusted'; }
      for (const x of body.querySelectorAll('[data-years-mode]')) {
        const on = x.dataset.yearsMode === yearsNow;
        x.classList.toggle('active', on);
        x.setAttribute('aria-pressed', String(on));
      }
    });
  }
  wirePeriodMode(body);
  // v3.7.0 (wirklichkeit-2, #38) — den Vorschlag für diesen Zähler übernehmen bzw. die
  // eigene Grenze zurücknehmen (nur ab Erfahren sichtbar); die Einstellung bleibt der Standard
  for (const el of body.querySelectorAll('[data-role="heat-limit-apply"], [data-role="heat-limit-reset"]')) {
    el.addEventListener('click', async (e) => {
      const btn = e.currentTarget;
      const value = btn.dataset.role === 'heat-limit-reset' ? null : Number(btn.dataset.value);
      btn.disabled = true;
      // v3.9.0 (#38) — Übernehmen mit „Rückgängig“ wie in „Zu tun“
      if (value !== null) {
        const h = meterData.heat_limit;
        if (!await applyHeatLimit({ utility: u.key, id: meterId, value, previous: h?.own ? h.current : null,
          onChange: () => renderForMeter(u, meterId, body) })) btn.disabled = false;
        return;
      }
      try {
        await api.updateMeter(u.key, meterId, { hdd_base_temp: value });
        toastOk(value === null ? t('analysis.heatLimit.resetDone') : t('analysis.heatLimit.applied', { value: fmt.num(value, 1) }));
        await renderForMeter(u, meterId, body);
      } catch (err) { toastErr(err.message); btn.disabled = false; }
    });
  }
}

// ── v3.7.0 (wirklichkeit-2, #38): Heizgrenze-Vorschlag je Zähler ──────
// Der Server rechnet die gemessenen Monate mit jeder Heizgrenze von 6 bis
// 18 °C durch (ConsumptionService::heatLimitSuggestion) und schlägt nur vor,
// was deutlich besser passt. Die Grenze gilt dann für diesen Zähler (die
// Einstellung bleibt der Standard der anderen). Übernommen wird nie
// automatisch: ab Erfahren per Knopf (wie die Karte „Physikalische
// Konstanten“), darunter mit dem Stufenhinweis — wie bei der Gütesperre.
function heatLimitHtml(h, unit = 'kWh') {
  if (!h) return '';
  const advanced = atLeast('advanced');
  const levelNote = escapeHtml(t('analysis.quality.levelNote', { level: t('level.advanced') }));
  // eine eigene Grenze dieses Zählers: sagen und zurücknehmen lassen
  const own = h.own ? `<p class="muted small" data-role="heat-limit-own">${escapeHtml(t('analysis.heatLimit.own', { value: fmt.num(h.current, 1), default: fmt.num(h.default, 1) }))}
      ${advanced ? `<button type="button" class="btn btn--sm" data-role="heat-limit-reset">${escapeHtml(t('analysis.heatLimit.reset', { value: fmt.num(h.default, 1) }))}</button>` : ''}</p>` : '';
  if (!h.suggest) return own;
  const text = t('analysis.heatLimit.suggest', {
    best: fmt.num(h.best, 1), current: fmt.num(h.current, 1), bestPct: fmt.pct(h.best_ratio, 0), currentPct: fmt.pct(h.current_ratio, 0),
  });
  // v3.9.0 (#38) — Grundlast vorher und nachher, die Spanne gleich guter Grenzen
  const facts = heatLimitFacts(h, unit).slice(1);
  const action = advanced
    ? `<button type="button" class="btn btn--sm" data-role="heat-limit-apply" data-value="${h.best}">${escapeHtml(t('analysis.heatLimit.apply', { value: fmt.num(h.best, 1) }))}</button>`
    : levelNote;
  return `<p class="infobox infobox--info" data-role="heat-limit">${escapeHtml([text, ...facts, t('analysis.heatLimit.scope')].join(' '))}<br>${action}</p>${own}`;
}

// ── v3.9.0 (#38): Muster statt Meldung ──────────────────────────────
// Ein Kalendermonat, der in mindestens zwei Jahren in dieselbe Richtung
// gemeldet wird und in jedem geprüften Jahr auf derselben Seite der
// Erwartung liegt (AnomalyService::markPatterns), ist ein Muster des
// Heizmodells (gekrümmte Heizkurve, Übergangsmonate), kein Ereignis.
function groupPatterns(list) {
  const by = new Map();
  for (const a of list) {
    if (!a.pattern) continue;
    const key = `${a.ym.slice(5, 7)}|${a.kind}`;
    if (!by.has(key)) by.set(key, { month: Number(a.ym.slice(5, 7)), kind: a.kind, rows: [] });
    by.get(key).rows.push(a);
  }
  return [...by.values()].sort((a, b) => a.month - b.month);
}

function patternsHtml(patterns, u) {
  const items = patterns.map(p => {
    const rows = [...p.rows].sort((a, b) => a.ym.localeCompare(b.ym));
    const month = fmt.month(rows[0].ym).replace(/\s*\d{4}$/, '');
    const pcts = rows.map(a => a.expected > 0 ? `${a.percent >= 0 ? '+' : ''}${fmt.pct(a.percent / 100, 0)}` : '–').join(', ');
    return `<li>${escapeHtml(t(p.kind === 'high' ? 'analysis.pattern.high' : 'analysis.pattern.low', {
      month, years: rows.map(a => a.ym.slice(0, 4)).join(', '), pcts }))}</li>`;
  }).join('');
  return `<div class="infobox infobox--info" data-role="anomaly-patterns">
      <p>${escapeHtml(t(u.hgt_relevant ? 'analysis.pattern.whyHeat' : 'analysis.pattern.why'))}</p>
      <ul>${items}</ul>
    </div>`;
}

// ── v3.7.0 (GitHub #38): Gütesperre der Abweichungstabelle ───────────
// Passt das Heizmodell schlecht (robuste Streuung über 15 % eines mittleren
// gemessenen Monats, AnomalyService::POOR_FIT_RATIO, oder Grundlast weit neben
// den gemessenen Sommermonaten), misst die Tabelle vor allem den eigenen
// Modellfehler. Statt leer zu bleiben, sagt sie das — mit der Grenze, unter der
// sie nichts erkennt, und dem Weg zur Heizgrenze. Die Karte „Physikalische
// Konstanten“ steht ab Erfahren (settings.js); darunter nur der Weg.
function qualityHtml(q, rows = 0, suggested = false) {
  if (q?.model_quality !== 'poor') return '';
  const n = (v) => fmt.num(v, 0);
  const parts = [t('analysis.quality.poor', { scale: n(q.resid_scale), unit: q.unit, pct: fmt.pct(q.ratio, 0), mean: n(q.mean_month) })];
  if ((q.reasons || []).includes('base_load') && q.base_load) {
    // v3.9.0 (#38) — nach unten zählt die Grundlast c selbst (base_per_day), nach oben die Erwartung
    const low = q.base_load.base_ratio != null && q.base_load.base_ratio < (q.base_load.allowed?.[0] ?? 0.5);
    parts.push(t('analysis.quality.baseLoad', { model: fmt.num(low ? q.base_load.base_per_day : q.base_load.model_per_day, 1), measured: fmt.num(q.base_load.measured_per_day, 1), unit: q.unit }));
  }
  // v3.7.0 (Schritt 3, N2) — mit Zeilen nicht „dass sie leer ist“: Was sie zeigt, kann der Modellfehler sein
  parts.push(t(rows > 0 ? 'analysis.quality.floorRows' : 'analysis.quality.floor', { floor: n(q.detect_floor), unit: q.unit }));
  const text = parts.join(' ');
  // v3.9.0 (#38, Skeptiker L5) — steht der konkrete Vorschlag mit Knopf darunter, entfällt der
  // allgemeine Satz mit dem Weg in die Einstellungen (vorher zwei Hinweise zur Heizgrenze untereinander)
  if (suggested) return `<p class="infobox infobox--achtung" data-role="anomaly-quality">${escapeHtml(text)}</p>`;
  const path = [t('nav.household'), t('household.utilities.title'), t('settings.group.physical.title'), t('settings.field.hdd_base_temp.label')].join(' › ');
  const where = atLeast('advanced')
    ? `<a href="#/household/utilities?field=hdd_base_temp" data-role="quality-link">${escapeHtml(path)}</a>`
    : `${escapeHtml(path)} ${escapeHtml(t('analysis.quality.levelNote', { level: t('level.advanced') }))}`;
  return `<p class="infobox infobox--achtung" data-role="anomaly-quality">${escapeHtml(text)}
      <br>${escapeHtml(t('analysis.quality.hint'))} ${where}</p>`;
}

// ── F1011: Zäsur — Hinweisband, Grenzen, Vorher/Nachher ─────────────
//
// Drei Bausteine, alle optional:
//  1. Ist eine Zäsur wirksam, sagt ein Band, ab wann gerechnet wird.
//  2. Reißt eine der Untergrenzen, steht im Klartext da, welche und
//     wie viel fehlt — statt dass eine Auswertung wortlos verschwindet.
//     Seit v3.14.0 (W2-51) auch die gemessenen Heizmonate vor der Zäsur.
//     Das gilt auch OHNE Zäsur: Wer erst sieben Monate Daten hat, bekommt
//     dieselbe Erklärung.
//  3. Liegen beide Epochen dick genug vor, steht die Wirkung der Maßnahme
//     als Zahl da — Verbrauch je Gradtag vorher gegen nachher.
export function renderBaselineBlock(baseline, comparison, u) {   // exportiert für die Render-Prüfung (v3.14.0, W2-51)
  if (!baseline) return '';

  const parts = [];

  if (baseline.active_from) {
    const since = baseline.active_label
      ? t('analysis.baseline.activeSince', {
          date: fmt.date(baseline.active_from),
          label: escapeHtml(baseline.active_label),
        })
      : t('analysis.baseline.activeSinceNoLabel', { date: fmt.date(baseline.active_from) });
    const excluded = baseline.months_total - baseline.months_after;
    parts.push(`
      <div class="infobox infobox--info">
        <strong>${since}</strong>
        ${excluded > 0 ? `<br><span class="muted">${tp('analysis.baseline.excluded', excluded)}</span>` : ''}
      </div>`);
  }

  const missing = (baseline.limits || []).filter(l => !l.ok);
  if (missing.length) {
    parts.push(`
      <div class="infobox infobox--achtung">
        <strong>${t('analysis.baseline.limitsTitle')}</strong>
        <ul style="margin:6px 0 0 18px">
          ${missing.map(l => `<li>${t('analysis.baseline.limit.' + l.key, { need: l.need, have: l.have })}</li>`).join('')}
        </ul>
      </div>`);
  }

  // v3.1.0 (H7, MKT-16) — ohne Heizkurve: dieselben Kalendermonate vorher/nachher
  if (comparison?.method === 'seasonal_mean') {
    const better = comparison.delta_pct < 0;
    const perYear = t('analysis.baseline.seasonalMean.perYear', { unit: escapeHtml(comparison.unit) });
    parts.push(`
      <div class="card" style="margin-top: var(--sp-5)">
        <h3 class="card__title">${t('analysis.baseline.comparisonTitle')}${info('baseline')}</h3>
        <p class="muted" style="margin-bottom:12px">${t('analysis.baseline.seasonalMean.hint', { n: comparison.months_compared })}</p>
        <div class="kpi-grid">
          <div class="kpi"><div class="kpi__label">${t('analysis.baseline.before')}</div>
            <div class="kpi__value">${fmt.int(comparison.before.per_year)}</div><div class="kpi__sub">${perYear}</div></div>
          <div class="kpi"><div class="kpi__label">${t('analysis.baseline.after')}</div>
            <div class="kpi__value">${fmt.int(comparison.after.per_year)}</div><div class="kpi__sub">${perYear}</div></div>
          <div class="kpi"><div class="kpi__label">${t('analysis.baseline.effect')}</div>
            <div class="kpi__value ${comparison.significant === false ? '' : (better ? 'ton-ok' : 'ton-fehler')}">${comparison.delta_pct > 0 ? '+' : ''}${fmt.num(comparison.delta_pct, 1)} %</div>
            <div class="kpi__sub">${comparison.delta_per_year > 0 ? '+' : ''}${fmt.int(comparison.delta_per_year)} ${perYear}</div></div>
        </div>
        <p class="muted" style="margin-top:10px">${t(comparison.significant ? 'analysis.baseline.significant' : 'analysis.baseline.notSignificant', {
          lo: fmt.num(comparison.delta_pct_ci95[0], 0), hi: fmt.num(comparison.delta_pct_ci95[1], 0) })}</p>
      </div>`);
  } else if (comparison) {
    const perDay = t('analysis.baseline.perDegreeDay', { unit: escapeHtml(comparison.unit) });
    const better = comparison.delta_pct < 0;
    parts.push(`
      <div class="card" style="margin-top: var(--sp-5)">
        <h3 class="card__title">${t('analysis.baseline.comparisonTitle')}${info('baseline')}</h3>
        <p class="muted" style="margin-bottom:12px">${t('analysis.baseline.comparisonHint')}</p>
        <div class="kpi-grid">
          <div class="kpi">
            <div class="kpi__label">${t('analysis.baseline.before')}</div>
            <div class="kpi__value">${fmt.num(comparison.before.slope, 3)}</div>
            <div class="kpi__sub">${perDay} · ${t('analysis.baseline.points', { n: comparison.before.points })}</div>
          </div>
          <div class="kpi">
            <div class="kpi__label">${t('analysis.baseline.after')}</div>
            <div class="kpi__value">${fmt.num(comparison.after.slope, 3)}</div>
            <div class="kpi__sub">${perDay} · ${t('analysis.baseline.points', { n: comparison.after.points })}</div>
          </div>
          <div class="kpi">
            <div class="kpi__label">${t('analysis.baseline.effect')}</div>
            <div class="kpi__value ${comparison.significant === false ? '' : (better ? 'ton-ok' : 'ton-fehler')}">
              ${comparison.delta_pct > 0 ? '+' : ''}${fmt.num(comparison.delta_pct, 1)} %
            </div>
            <div class="kpi__sub">${t('analysis.baseline.weatherCorrected')}</div>
          </div>
        </div>
        ${Array.isArray(comparison.delta_pct_ci95) ? `
          <p class="muted" style="margin-top:10px">${t(comparison.significant ? 'analysis.baseline.significant' : 'analysis.baseline.notSignificant', {
            lo: fmt.num(comparison.delta_pct_ci95[0], 0), hi: fmt.num(comparison.delta_pct_ci95[1], 0),
          })}</p>` : ''}
      </div>`);
  }

  return parts.join('\n');
}

// Predict y for each model given x. Mirrors RegressionService::predict on the backend.
function predictFor(model, reg, x) {
  if (!reg?.valid) return null;
  switch (model) {
    case 'linear':
    case 'robust':
      return Math.max(0, (reg.a ?? 0) * x + (reg.b ?? 0));
    case 'polynomial':
      return Math.max(0, (reg.a ?? 0) * x * x + (reg.b ?? 0) * x + (reg.c ?? 0));
    case 'segmented': {
      const split = reg.split ?? 50;
      if (x >= split) return Math.max(0, (reg.heat?.a ?? 0) * x + (reg.heat?.b ?? 0));
      return Math.max(0, (reg.base?.a ?? 0) * x + (reg.base?.b ?? 0));
    }
    case 'sigmoid': {
      // Spiegelt RegressionService::sigmoidPredict
      const A = reg.A ?? 0, B = reg.B ?? 1, C = reg.C ?? 3;
      const t0 = reg.theta0 ?? 0, D = reg.D ?? 0;
      const denom = x - t0;
      if (denom <= 1e-6) return Math.max(0, D);
      return Math.max(0, A / (1 + Math.pow(B / denom, C)) + D);
    }
    default: return null;
  }
}

const MODEL_STYLE = {
  linear:     { color: '#60a5fa', dash: []      },
  polynomial: { color: '#a78bfa', dash: [6, 4]  },
  robust:     { color: '#10b981', dash: [2, 3]  },
  segmented:  { color: '#f59e0b', dash: [10, 4] },
  sigmoid:    { color: '#ec4899', dash: [4, 2]  },
};
const modelLabel = (m) => t('analysis.model.' + m);

// F1011: Neutralton für die Punkte vor einer Zäsur. Bewusst als Literal und
// nicht aus einem --util-*-Token abgeleitet: Die Utility-Token sind im
// Hellmodus `color-mix()`, was auf dem Canvas still zu Schwarz zusammenfällt
// (Fehler aus v2.3.0). Zwei feste Werte, einer je Theme.
function preBaselineColor() {
  return document.documentElement.getAttribute('data-theme') === 'light'
    ? 'rgba(15, 23, 42, 0.22)'
    : 'rgba(255, 255, 255, 0.22)';
}

function renderHgtScatter(monthly, u, consKey, regressions) {
  const canvas = document.getElementById('ch-hdd');
  if (!canvas) return;
  const usable = monthly.filter(m => m.hdd > 0 && m[consKey] > 0);
  // F1011: Die Punkte vor der Zäsur verschwinden nicht — sie werden nur
  // ausgegraut und aus dem Fit genommen. Die Daten bleiben sichtbar.
  // v2.8.0 (FE-18) — welche Monate im Fit stecken, sagt das Backend
  // (`regression_point`); Teilmonate und Monate unter der HGT-Schwelle
  // erscheinen blass. Bisher zeichnete das Chart Punkte, die nicht im Fit waren.
  const inFit = (m) => (m.regression_point ?? !m.pre_baseline) === true;
  const points = usable
    .filter(m => inFit(m))
    .map(m => ({ x: m.hdd, y: m[consKey], ym: m.ym }));
  const outPoints = usable
    .filter(m => !inFit(m) && !m.pre_baseline)
    .map(m => ({ x: m.hdd, y: m[consKey], ym: m.ym }));
  const prePoints = usable
    .filter(m => m.pre_baseline)
    .map(m => ({ x: m.hdd, y: m[consKey], ym: m.ym }));

  const xMax = usable.reduce((m, p) => Math.max(m, p.hdd), 0) || 1;

  // Build one polyline per model. For non-linear models, sample evenly.
  const lineDatasets = [];
  const summaryRows  = [];
  ['linear', 'polynomial', 'robust', 'segmented', 'sigmoid'].forEach(model => {
    const reg = regressions[model];
    const style = MODEL_STYLE[model];
    if (!reg?.valid) {
      summaryRows.push({ model, style, reg, line: null });
      return;
    }
    // v2.8.0 — Kurvenpunkte vom Backend (RegressionService::predict);
    // predictFor bleibt nur für ältere Server-Antworten.
    const linePoints = Array.isArray(reg.curve) ? reg.curve.map(p => ({ x: p.x, y: p.y })) : [];
    if (!linePoints.length) {
      const steps = (model === 'linear' || model === 'robust') ? 2 : 50;
      for (let i = 0; i <= steps; i++) {
        const x = (xMax * i) / steps;
        const y = predictFor(model, reg, x);
        if (y !== null) linePoints.push({ x, y });
      }
    }
    lineDatasets.push({
      label: modelLabel(model),
      data: linePoints,
      type: 'line',
      borderColor: utilColor({ color: style.color }),   // v2.15.0 — je Theme getönt
      borderDash: style.dash,
      borderWidth: 2,
      pointRadius: 0,
      fill: false,
      tension: 0,
    });
    summaryRows.push({ model, style, reg, line: linePoints });
  });

  charts.push(makeChart(canvas, {
    type: 'scatter',
    data: {
      datasets: [
        ...(prePoints.length ? [{
          label: t('analysis.baseline.chartPre'),
          data: prePoints,
          backgroundColor: preBaselineColor,   // v2.15.0 — Funktion: folgt dem Theme
          pointRadius: 3,
        }] : []),
        // Hohl in der Farbe der Verbrauchsart: eigene Monate, nur nicht im
        // Modell — grau bleibt der Zeit vor der Zäsur vorbehalten
        ...(outPoints.length ? [{
          label: t('analysis.scatterNotInFit'),
          data: outPoints,
          backgroundColor: 'transparent',
          borderColor: utilColor(u),
          borderWidth: 1.5,
          pointRadius: 4,
        }] : []),
        { label: t('analysis.scatterPoints'), data: points, backgroundColor: utilColor(u), pointRadius: 4 },
        ...lineDatasets,
      ],
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { position: 'top', labels: { color: tokenColor('text2') } } },
      scales: {
        x: { title: { display: true, text: t('common.hddShort') } },   // v2.13.0 — bis v2.12 „HGT" in jeder Sprache
        y: { title: { display: true, text: u.consumption_unit } },
      },
    }
  }, { label: t('analysis.chartAlt.hdd') }));

  // v2.15.0 (Review FE-20) — die Punkte als Tabelle, mit ihrer Rolle im Modell
  const box = document.querySelector('[data-role="hdd-data"]');
  if (box) {
    // v3.7.0 (#37) — verteilte Monate sind nicht im Modell, und das aus anderem Grund
    const role = (m) => m.pre_baseline ? t('analysis.baseline.chartPre') : inFit(m) ? t('analysis.pointInFit')
      : isInterpolated(m) ? t('analysis.pointInterpolated') : t('analysis.scatterNotInFit');
    box.innerHTML = chartTableHtml({
      caption: t('analysis.hgtTitle'),
      columns: [t('utility.monthlyTable.colMonth'), t('common.hddShort'), u.consumption_unit, t('analysis.pointRole')],
      rows: usable.map(m => [fmt.month(m.ym), fmt.int(m.hdd), fmt.int(m[consKey]), role(m)]),
    });
  }

  // R² summary table — sortiert nach R² absteigend
  const ranked = summaryRows
    .map(r => ({ ...r, r2: r.reg?.r2 ?? -1 }))
    .sort((a, b) => b.r2 - a.r2);
  const bestModel = ranked.find(r => r.reg?.valid);

  const note = document.getElementById('reg-summary');
  if (note) {
    note.innerHTML = `
      <table class="table table--compact">
        <thead><tr><th scope="col">${t('analysis.reg.model')}${info('models')}</th><th scope="col" class="num">R²${info('r2')}</th><th scope="col" class="num">${t('analysis.reg.n')}</th></tr></thead>
        <tbody>
          ${ranked.map(r => `
            <tr class="${bestModel && r.model === bestModel.model ? 'is-best' : ''}">
              <td>
                <span class="legend-swatch" style="background:${r.style.color}; ${r.style.dash.length ? `outline:1px dashed ${r.style.color}; outline-offset:1px;` : ''}"></span>
                ${modelLabel(r.model)}
                ${bestModel && r.model === bestModel.model ? `<span class="badge badge--success">${t('analysis.reg.bestFit')}</span>` : ''}
                <!-- v3.15.0 (Feinschliff fs3, A5-23) — die Koeffizienten als zweite Zeile unter dem Modell: als eigene Spalte endeten
                     sie in der halben Karte am Rand („kWh/HGT = 5,4…“) -->
                <span class="reg-coeffs muted small" data-role="reg-coeffs"><span class="sr-only">${t('analysis.reg.coeffs')}: </span>${formatCoefficients(r.model, r.reg, u)}</span>
              </td>
              <td class="num">${r.reg?.valid ? fmt.num(r.reg.r2, 3) : '–'}</td>
              <td class="num">${r.reg?.n ?? '–'}</td>
            </tr>
          `).join('')}
        </tbody>
      </table>
      <p class="muted" style="font-size: var(--fs-xs); margin-top: var(--sp-2)">${t('analysis.regR2Note')}</p>
    `;
  }
}

function formatCoefficients(model, reg, u) {
  // v3.7.0 (wirklichkeit-2) — der Grund vom Server (RegressionService::withReason);
  // bis v3.6 hieß jeder ungültige Fit „zu wenige Datenpunkte“, auch bei 50 Punkten
  if (!reg?.valid) return reg?.reason ? t(`regression.reason.${reg.reason}`, { n: reg.n ?? 0, r2: fmt.num(reg.r2 ?? 0, 2) }) : t('analysis.reg.tooFew');
  const unit = u.consumption_unit;
  switch (model) {
    case 'linear':
    case 'robust':
      return `${unit}/${t('common.hddShort')} = ${fmt.num(reg.a ?? 0, 2)}, ${t('analysis.reg.intercept')} = ${fmt.num(reg.b ?? 0, 1)}`;
    case 'polynomial':
      return `a = ${(reg.a ?? 0).toExponential(2)}, b = ${fmt.num(reg.b ?? 0, 2)}, c = ${fmt.num(reg.c ?? 0, 1)}`;
    case 'segmented': {
      // v2.8.0 — stetiges Knickmodell: Sockel + Steigung × max(0, HGT − Knick)
      const heat = reg.heat || {}; const base = reg.base || {};
      return `${fmt.num(base.b ?? 0, 0)} + ${fmt.num(heat.a ?? 0, 2)} × max(0, ${t('common.hddShort')} − ${fmt.num(reg.split ?? 0, 0)})`;
    }
    case 'sigmoid': {
      // v2.8.0 — aus den Parametern statt aus `predict`: Zahlen im Format der
      // Sprache, Vorzeichen von θ₀ ausgeschrieben
      const t0 = reg.theta0 ?? 0;
      return `${unit} = ${fmt.num(reg.A ?? 0, 1)} / (1 + (${fmt.num(reg.B ?? 0, 1)} / (${t('common.hddShort')} ${t0 < 0 ? '+' : '−'} ${fmt.num(Math.abs(t0), 1)}))^${reg.C ?? '–'}) + ${fmt.num(reg.D ?? 0, 0)}`;
    }
    default: return '';
  }
}

// v2.15.0 (Review FE-08, FE-20) — Das Saisonprofil mittelt nur volle Monate:
// Ein halber März drückte den März-Schnitt, ein erster Teilmonat nach dem
// Einbau ebenso. Monate ohne Werte bleiben leer statt 0. Darunter die Zahlen
// als Tabelle, mit der Zahl der Jahre je Monat.
function renderSeasonalProfile(monthly, u, consKey, root = document) {
  const canvas = root.querySelector('#ch-seasonal');
  if (!canvas) return;
  const buckets = Array.from({ length: 12 }, () => []);
  monthly.forEach(m => { if (m[consKey] > 0 && !isPartial(m)) buckets[m.month - 1].push(m[consKey]); });
  const avgs = buckets.map(arr => arr.length ? arr.reduce((a, v) => a + v, 0) / arr.length : null);
  const labels = monthNames();
  charts.push(makeChart(canvas, {
    type: 'bar',
    data: { labels, datasets: [{ label: t('analysis.seasonalAvg', { label: u.label }), data: avgs, backgroundColor: utilColor(u, 0.55), borderColor: utilColor(u), borderWidth: 1 }] },
    options: { responsive: true, maintainAspectRatio: false, scales: { y: { title: { display: true, text: u.consumption_unit } } } }
  }, { label: t('analysis.chartAlt.seasonal', { label: u.label }) }));
  const box = root.querySelector('[data-role="seasonal-data"]');
  if (box) {
    box.innerHTML = chartTableHtml({
      caption: t('analysis.seasonalTitle'),
      columns: [t('utility.monthlyTable.colMonth'), `${t('analysis.seasonalAvgShort')} (${u.consumption_unit})`, t('analysis.yearsCount')],
      rows: labels.map((l, i) => [l, avgs[i] == null ? null : fmt.int(avgs[i]), buckets[i].length ? String(buckets[i].length) : null]),
    });
  }
}

// Ein Linienstil und eine Punktform je Jahr — bis v2.14 unterschieden sich die
// Jahre nur über die Farbe (Review FE-20). Das jüngste Jahr steht kräftiger.
const YEAR_STYLES = [
  { color: '#22d3ee', dash: [],          point: 'circle' },
  { color: '#f59e0b', dash: [6, 4],      point: 'rect' },
  { color: '#a78bfa', dash: [2, 3],      point: 'triangle' },
  { color: '#10b981', dash: [10, 4],     point: 'rectRot' },
  { color: '#ef4444', dash: [4, 2],      point: 'star' },
  { color: '#3b82f6', dash: [8, 3, 2, 3], point: 'crossRot' },
];

/**
 * Reihen für den Jahresvergleich: Kalenderjahre (Schlüssel = Jahr, 12 Monate)
 * oder v3.6.0 (F1030) Abrechnungsperioden (Schlüssel = Beginn, Stelle = Monat
 * seit dem ersten Monat des Abrechnungsjahrs, bis zu 13 bei einem Stichtag
 * mitten im Monat). Beide Vergleiche lesen nur diese Form.
 */
// v3.15.0 (#92, Paket a12b) — `valKey`: das Feld der Werte (Vorgabe die Menge, witterungsbereinigt `heat_adjusted`)
function yearSeries(monthly, consKey, valKey = consKey) {
  const s = { keys: [], names: {}, values: {}, partial: {}, rows: {}, labels: monthNames() };
  monthly.forEach(m => {
    if (!s.values[m.year]) { s.values[m.year] = Array(12).fill(null); s.partial[m.year] = Array(12).fill(false); s.rows[m.year] = Array(12).fill(null); }
    s.values[m.year][m.month - 1] = valKey === consKey ? m[consKey] : (m[valKey] ?? null);
    s.partial[m.year][m.month - 1] = isPartial(m);
    s.rows[m.year][m.month - 1] = m;
  });
  s.keys = Object.keys(s.values).sort();
  s.keys.forEach(k => { s.names[k] = k; });
  return s;
}

function periodSeries(list, monthly, consKey, valKey = consKey) {
  const ref = refMonth(list);
  const per = list.map(p => ({ p, rows: periodRows(p, monthly, consKey, ref) }));
  const n = Math.max(12, ...per.flatMap(x => x.rows.map(r => r.slot)));
  const s = { keys: list.map(p => p.from), names: {}, values: {}, partial: {}, rows: {},
    labels: slotLabels(n, ref, (m) => monthNames()[m - 1]), billing: true };
  per.forEach(({ p, rows }) => {
    s.values[p.from] = Array(n).fill(null); s.partial[p.from] = Array(n).fill(false); s.rows[p.from] = Array(n).fill(null);
    s.names[p.from] = periodName(p, fmt.date);
    rows.forEach(r => {
      s.values[p.from][r.slot - 1] = valKey === consKey ? r[consKey] : (r[valKey] ?? null);
      s.partial[p.from][r.slot - 1] = isPartial(r); s.rows[p.from][r.slot - 1] = r;
    });
  });
  return s;
}

/**
 * v3.15.0 (#92, Paket a12b) — die Reihe witterungsbereinigt: Jahre bzw. Perioden ohne einen bereinigten Wert fallen
 * heraus (etwa vor einer Zäsur) und stehen in `dropped` (Namen) für den Satz unter dem Diagramm.
 */
function adjustedSeries(s) {
  const has = (k) => (s.values[k] || []).some(v => v != null);
  return { ...s, keys: s.keys.filter(has), dropped: s.keys.filter(k => !has(k)).map(k => s.names[k]), adjusted: true };
}

/** v3.15.0 (#92) — der Satz unter dem bereinigten Jahresvergleich (was bereinigt heißt, welche Jahre fehlen). */
function yearsAdjustedNote(s) {
  if (!s.adjusted) return '';
  return [t('utility.chart.adjustedNote'), s.dropped?.length ? t('analysis.yearsWithoutAdjusted', { names: s.dropped.join(', ') }) : '']
    .filter(Boolean).join(' ');
}

/** v3.15.0 (#92) — „Gemessen | Witterungsbereinigt“ am Jahresvergleich, ab Erfahren (dieselben Texte wie am Monatsdiagramm). */
function yearsModeHtml(mode) {
  const btn = (m, key) => `<button type="button" class="seg__btn ${mode === m ? 'active' : ''}" data-years-mode="${m}" aria-pressed="${mode === m}">${escapeHtml(t(key))}</button>`;
  return `<span class="card__title-action seg" data-min-level="advanced" role="group" aria-label="${escapeHtml(t('utility.chart.modeLabel'))}">
      ${btn('measured', 'utility.chart.modeMeasured')}${btn('adjusted', 'utility.chart.modeAdjusted')}
    </span>${info('weatherAdjusted')}`;
}

function renderYearComparison(series, u, root = document) {
  const canvas = root.querySelector('#ch-years');
  if (!canvas) return;
  const byYear = series.values;
  const partialByYear = series.partial;
  const years = series.keys;
  const labels = series.labels;
  // Die jüngsten Jahre bekommen die ersten Stile — sie wechseln dann nicht,
  // sobald ein weiteres Jahr hinzukommt
  const styleOf = (i) => YEAR_STYLES[(years.length - 1 - i) % YEAR_STYLES.length];
  // v3.15.0 (#92) — witterungsbereinigt: die Achse und die Tabelle sagen es (Texte des Monatsdiagramms)
  const unitLabel = series.adjusted ? t('utility.chart.adjustedLabel', { label: u.label, unit: u.consumption_unit }) : u.consumption_unit;
  const chart = makeChart(canvas, {
    type: 'line',
    data: {
      labels,
      datasets: years.map((y, i) => {
        const st = styleOf(i);
        const latest = i === years.length - 1;
        const partial = partialByYear[y];
        return {
          label: series.names[y], data: byYear[y],
          borderColor: utilColor({ color: st.color }),
          backgroundColor: utilColor({ color: st.color }, 0.13),
          borderWidth: latest ? 2.5 : 1.5,
          borderDash: st.dash,
          pointStyle: st.point,
          pointRadius: latest ? 4 : 3,
          // v2.15.0 (Review FE-08) — Teilmonat als hohler Punkt; v3.7.0 (#37) — verteilter Monat ebenso
          pointBackgroundColor: (ctx) => (partial[ctx.dataIndex] || isInterpolated(series.rows[y]?.[ctx.dataIndex]) ? 'transparent' : utilColor({ color: st.color })()),
          tension: 0.25, spanGaps: true,
        };
      }),
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { tooltip: { callbacks: { afterLabel: (item) => {
        const y = years[item.datasetIndex];
        const row = series.rows[y]?.[item.dataIndex];
        const lines = [];
        if (row && isPartial(row)) lines.push(t('chart.partialMonth', { days: row.days, total: daysInMonth(row.ym) }));
        if (isInterpolated(row)) lines.push(`${MARK} ${markTitle(row)}`);
        return lines.join('\n');
      } } } },
      scales: { y: { title: { display: true, text: unitLabel } } },
    }
  }, { label: t('analysis.chartAlt.years', { label: u.label, from: series.names[years[0]] ?? '–', to: series.names[years[years.length - 1]] ?? '–' }) });
  charts.push(chart);
  const box = root.querySelector('[data-role="years-data"]');
  if (box) box.innerHTML = '';
  if (box && years.length) {
    box.innerHTML = chartTableHtml({
      caption: t(series.billing ? 'billing.analysis.title' : 'analysis.yearComparison') + (series.adjusted ? ` · ${unitLabel}` : ''),
      columns: [t('utility.monthlyTable.colMonth'), ...years.map(y => `${series.names[y]} (${u.consumption_unit})`)],
      rows: labels.map((l, i) => [l, ...years.map(y => {
        const v = byYear[y][i];
        return v == null ? null : fmt.int(v) + (partialByYear[y][i] ? ' *' : '') + (isInterpolated(series.rows[y]?.[i]) ? ` ${MARK}` : '');
      })]),
    });
    if (years.some(y => partialByYear[y].some(Boolean))) {
      box.insertAdjacentHTML('beforeend', `<p class="fussnote">${escapeHtml(t('analysis.partialStar'))}</p>`);
    }
    if (years.some(y => (series.rows[y] || []).some(isInterpolated))) {
      // v3.14.0 (Paket A1) — nach dem Wetter verteilt: Gradtage bzw. Einstrahlung statt „gleichmäßig“
      box.insertAdjacentHTML('beforeend', `<p class="fussnote">${escapeHtml(interpolationLegend(years.flatMap(y => (series.rows[y] || []).filter(Boolean))))}</p>`);
    }
  }
  return chart;   // v3.15.0 (#92) — der Umschalter ersetzt nur dieses Diagramm
}

// ── F-05: contract-end reminders ───────────────────────────────────
// Renders a banner per contract whose `should_remind` flag is set by the
// backend (days_until_end within one of the configured thresholds).
// remind_stage 1..3 maps to info / warning / danger styling.
// v3.14.0 — `data-role="contract-reminder"`: Stufe 3 trägt den Fehlerton mit Absicht (Kündigung heute oder morgen).
// Der Durchklick der Demo (tests/view-broken.mjs) zählt sie daran nicht als kaputte Ansicht; bis dahin war
// tests/demo.test.mjs an den Tagen vor einem Kündigungsstichtag der Beispieldaten rot. Exportiert für die Prüfung.
export function renderContractReminders(contractStatus) {
  const contracts = contractStatus?.contracts || [];
  const due = contracts.filter(c => c.should_remind);
  if (!due.length) return '';

  const stageClass = { 1: 'infobox--info', 2: 'infobox--achtung', 3: 'infobox--fehler' };

  return due.map(c => {
    const stage = Math.min(3, Math.max(1, Number(c.remind_stage) || 1));
    // v2.9.0 (CALC-11) — mit gepflegter Frist zählt der Kündigungsstichtag
    const byCancel = c.remind_basis === 'cancel_by' && c.cancel_by;
    const days = byCancel ? c.days_to_cancel : c.days_until_end;
    const provider = c.provider || c.tariff_name || t('analysis.contractEnd.fallbackProvider');
    const when = days === 0 ? t('analysis.contractEnd.endsToday')
      : days === 1 ? t('analysis.contractEnd.endsTomorrow')
      : tp('analysis.contractEnd.endsInDays', days, { days });
    const text = byCancel
      // v3.13.0 — `cancel_end`: in der Verlängerung (Fernwärme, § 32 AVBFernwärmeV) deren Ende, nicht das alte
      ? tp('analysis.contractEnd.cancelBy', days, { provider: escapeHtml(provider), date: fmt.date(c.cancel_by), days, end: fmt.date(c.cancel_end || c.end) })
      : `${t('analysis.contractEnd.ends', { provider: escapeHtml(provider), when })} ${c.end ? `(${fmt.date(c.end)})` : ''}.`;
    return `
      <div class="infobox ${stageClass[stage] || 'infobox--info'}" data-role="contract-reminder" style="margin-bottom: var(--sp-3)">
        <strong>${t(`analysis.contractEnd.heading.stage${stage}`)}</strong>
        ${text}
        <span class="muted"> ${t('analysis.contractEnd.checkNote')}</span>
      </div>
    `;
  }).join('');
}

/**
 * v3.15.0 (Feinschliff fs3, A5-22) — welches Jahrespaar der Monatsvergleich zeigt: das jüngste aufeinanderfolgende Paar mit
 * mindestens einem Monat, der in beiden Jahren einen Wert hat und in keinem angefangen ist (dieselbe Regel wie die Summe der
 * Tabelle). Exportiert für die Tests.
 * @returns {[string, string]|null} Schlüssel von Vorjahr und Jahr, null ohne solches Paar
 */
export function yoyPair(series) {
  const years = series?.keys || [];
  for (let k = years.length - 1; k >= 1; k--) {
    const a = years[k - 1], b = years[k];
    const va = series.values?.[a] || [], vb = series.values?.[b] || [];
    const common = (series.labels || []).some((_, i) => va[i] != null && vb[i] != null
      && !series.partial?.[a]?.[i] && !series.partial?.[b]?.[i]);
    if (common) return [a, b];
  }
  return null;
}

// ── F-04: year-over-year delta widget ──────────────────────────────
// Month-by-month comparison of the two most recent years that have data,
// with absolute and percentage deltas. Complements the existing
// "Jahresvergleich" line chart with concrete numbers.
export function renderYoyWidget(series, u) {   // exportiert für die Render-Prüfung (v3.7.0)
  const byYear = series.values;
  const years = series.keys;
  if (years.length < 2) {
    return `
      <div class="card" style="margin-top: var(--sp-5)">
        <h3 class="card__title">${t('analysis.yoy.title')}</h3>
        <p class="muted">${t('analysis.yoy.needTwo', { count: years.length })}</p>
      </div>
    `;
  }
  // v3.15.0 (Feinschliff fs3, A5-22) — das jüngste Paar mit mindestens einem Monat, der in beiden Jahren ganz gemessen ist;
  // bis dahin immer die zwei jüngsten Jahre, im unordentlichen Haushalt (2026 nur mit einem angefangenen Januar) zwölf Zeilen
  // mit „–“. Ohne ein solches Paar ein Satz statt der Tabelle.
  const pair = yoyPair(series);
  if (!pair) {
    return `
      <div class="card" style="margin-top: var(--sp-5)" data-role="yoy-none">
        <h3 class="card__title">${t('analysis.yoy.title')}</h3>
        <p class="muted">${t('analysis.yoy.noCommon')}</p>
      </div>
    `;
  }
  const [prevKey, currKey] = pair;
  // v3.6.0 (F1030) — Namen der Perioden bzw. die Jahreszahlen
  const prev = series.names[prevKey];
  const curr = series.names[currKey];
  const names = series.labels;
  const unit = u.consumption_unit;

  let sumPrev = 0, sumCurr = 0, nBoth = 0;
  const rows = names.map((name, i) => {
    const a = byYear[prevKey][i];
    const b = byYear[currKey][i];
    let delta = null, pct = null;
    // v3.7.0 (Nachlauf) — ein Teilmonat (etwa der laufende) ist mit einem vollen Monat nicht
    // vergleichbar: mit * gekennzeichnet, ohne Δ und nicht in der Summe
    const pa = !!series.partial?.[prevKey]?.[i], pb = !!series.partial?.[currKey]?.[i];
    if (a != null && b != null && !pa && !pb) {
      delta = b - a;
      pct = a !== 0 ? (delta / a) * 100 : null;
      sumPrev += a; sumCurr += b; nBoth++;
    }
    // v3.7.0 (#37) — verteilte Monate gekennzeichnet; ihre Differenz ist keine Messung
    const ia = isInterpolated(series.rows[prevKey]?.[i]), ib = isInterpolated(series.rows[currKey]?.[i]);
    return { name, a, b, delta, pct, ia, ib, pa: pa && a != null, pb: pb && b != null };
  });
  const anyInterp = rows.some(r => r.ia || r.ib);
  const anyPartial = rows.some(r => r.pa || r.pb);
  const mark = (on, partial = false) => (on ? ` <span class="muted" aria-hidden="true">${MARK}</span>` : '')
    + (partial ? '<span class="muted" data-role="yoy-partial">*</span>' : '');
  const totalDelta = nBoth ? sumCurr - sumPrev : null;
  const totalPct = nBoth && sumPrev !== 0 ? (totalDelta / sumPrev) * 100 : null;

  const cell = (v, d = 0) => v == null ? '<span class="dim">–</span>' : fmt.num(v, d);
  const deltaCell = (delta, pct) => {
    if (delta == null) return '<td class="num"><span class="dim">–</span></td><td class="num"><span class="dim">–</span></td>';
    const cls = changeTone(delta, u);   // v2.13.0 — bei PV ist mehr gut
    const sign = delta > 0 ? '+' : '';
    return `
      <td class="num ${cls}">${sign}${fmt.num(delta, 0)}</td>
      <td class="num ${cls}">${pct == null ? '–' : sign + fmt.pct(pct / 100, 1)}</td>
    `;
  };

  return `
    <div class="card" style="margin-top: var(--sp-5)">
      <h3 class="card__title">${t('analysis.yoy.titleYears', { prev, curr })}</h3>
      <div class="table-wrap"><table class="table">
        <thead><tr>
          <th scope="col">${t('analysis.yoy.colMonth')}</th>
          <th scope="col" class="num">${t('analysis.yoy.colYear', { year: prev, unit })}</th>
          <th scope="col" class="num">${t('analysis.yoy.colYear', { year: curr, unit })}</th>
          <th scope="col" class="num">${t('analysis.yoy.colDeltaAbs')}</th>
          <th scope="col" class="num">${t('analysis.yoy.colDeltaPct')}</th>
        </tr></thead>
        <tbody>
          ${rows.map(r => `
            <tr>
              <td><strong>${r.name}</strong></td>
              <td class="num">${cell(r.a)}${mark(r.ia, r.pa)}</td>
              <td class="num">${cell(r.b)}${mark(r.ib, r.pb)}</td>
              ${deltaCell(r.delta, r.pct)}
            </tr>
          `).join('')}
        </tbody>
        <tfoot><tr>
          <td><strong>${t('analysis.yoy.sumRow')}</strong></td>
          <td class="num">${cell(nBoth ? sumPrev : null)}</td>
          <td class="num">${cell(nBoth ? sumCurr : null)}</td>
          ${deltaCell(totalDelta, totalPct)}
        </tr></tfoot>
      </table></div>
      <p class="muted" style="font-size: var(--fs-xs); margin-top: var(--sp-2)">
        ${t(moreIsBetter(u) ? 'analysis.yoy.notePv' : 'analysis.yoy.note')}
        ${series.adjusted ? `<br><span data-role="yoy-adjusted">${escapeHtml(t('utility.chart.adjustedNote'))}</span>` : ''}
        ${anyInterp ? `<br>${escapeHtml(interpolationLegend([...(series.rows[prevKey] || []), ...(series.rows[currKey] || [])].filter(Boolean)))}` : ''}
        ${anyPartial ? `<br><span data-role="yoy-partial-note">${escapeHtml(t('analysis.yoy.partialNote'))}</span>` : ''}
      </p>
    </div>
  `;
}

// ── F-10: water spar-index ─────────────────────────────────────────
// Index = (Liter/Person/Tag) / Referenz × 100, computed over the most
// recent up-to-12 months of data. Bands (gut / Warnung) come from
// Settings. Only meaningful for the water utility.
async function renderWaterSparindex(monthly) {
  const settings = await getSettings().catch(() => ({}));
  const personen = Number(settings.wasser_personen_anzahl) || 1;
  const referenz = Number(settings.wasser_personen_referenz) || 122;   // v2.13.0 — Standard seit v2.10.0
  const bandGut = Number(settings.wasser_sparindex_gut) || 100;
  const bandWarn = Number(settings.wasser_sparindex_warnung) || 150;

  // Sum m³ and days over the most recent 12 months that carry data.
  const recent = monthly.filter(m => (m.m3 ?? 0) > 0 && (m.days ?? 0) > 0).slice(-12);
  if (!recent.length) {
    return `
      <div class="card">
        <h3 class="card__title">${artIcon('wasser')} ${t('analysis.spar.title')}</h3>
        <p class="muted">${t('analysis.spar.noData')}</p>
      </div>
    `;
  }
  const totalM3 = recent.reduce((s, m) => s + (m.m3 || 0), 0);
  const totalDays = recent.reduce((s, m) => s + (m.days || 0), 0);
  const litersPerPersonDay = totalDays > 0
    ? (totalM3 * 1000) / totalDays / personen
    : 0;
  const index = referenz > 0 ? (litersPerPersonDay / referenz) * 100 : 0;

  const band = index <= bandGut ? 'gut'
             : index >= bandWarn ? 'warnung'
             : 'mittel';
  const bandMeta = {
    gut:     { cls: 'success', label: t('analysis.spar.bandGutLabel'),    note: t('analysis.spar.bandGutNote') },
    mittel:  { cls: 'warning', label: t('analysis.spar.bandMittelLabel'), note: t('analysis.spar.bandMittelNote') },
    warnung: { cls: 'danger',  label: t('analysis.spar.bandWarnLabel'),   note: t('analysis.spar.bandWarnNote') },
  }[band];

  // Position of the index on a 0..(bandWarn × 1.5) scale for the bar.
  const scaleMax = Math.max(bandWarn * 1.5, index * 1.1);
  const pos = Math.min(100, (index / scaleMax) * 100);
  const gutPos = Math.min(100, (bandGut / scaleMax) * 100);
  const warnPos = Math.min(100, (bandWarn / scaleMax) * 100);

  return `
    <div class="card">
      <h3 class="card__title">${artIcon('wasser')} ${t('analysis.spar.title')}</h3>
      <div class="sparindex">
        <div class="sparindex__main">
          <div class="sparindex__value ${bandMeta.cls}-text">${fmt.num(index, 0)}</div>
          <div class="sparindex__badge badge badge--${bandMeta.cls}">${bandMeta.label}</div>
        </div>
        <div class="sparindex__detail">
          <div>${t('analysis.spar.perPersonDay', { liters: fmt.num(litersPerPersonDay, 0) })}
               <span class="muted">${t('analysis.spar.reference', { ref: fmt.num(referenz, 0) })}</span></div>
          <div class="muted" style="font-size: var(--fs-xs)">
            ${t('analysis.spar.basis', {
              months: tp('analysis.spar.months', recent.length),
              m3: fmt.num(totalM3, 1),
              persons: tp('analysis.spar.persons', personen),
            })}
          </div>
        </div>
      </div>
      <div class="sparindex__bar">
        <div class="sparindex__bar-track" aria-hidden="true">
          <div class="sparindex__bar-zone sparindex__bar-zone--gut" style="width:${gutPos}%"></div>
          <div class="sparindex__bar-zone sparindex__bar-zone--mittel" style="left:${gutPos}%;width:${warnPos - gutPos}%"></div>
          <div class="sparindex__bar-zone sparindex__bar-zone--warnung" style="left:${warnPos}%;right:0"></div>
          <div class="sparindex__bar-marker" style="left:${pos}%"></div>
        </div>
        <div class="sparindex__bar-labels">
          <span>0</span>
          <span>${t('analysis.spar.barGut', { value: bandGut })}</span>
          <span>${t('analysis.spar.barWarn', { value: bandWarn })}</span>
        </div>
      </div>
      <p class="muted" style="font-size: var(--fs-xs); margin-top: var(--sp-3)">
        ${t('analysis.spar.indexNote', { bandNote: bandMeta.note })}
      </p>
    </div>
  `;
}
