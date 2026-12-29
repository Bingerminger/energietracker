// =====================================================================
// Prognose — v3.6.0 (F1031), seit v3.15.0 (K3, E83; K3b, E91) die Werkstatt in drei Stufen.
//
// Oben die Werkstatt in drei Stufen (views/werkstatt.js): das ganze Haus heute, sofort sparen, investieren; gerechnet
// auf dem Server (POST /api/forecast/scenario/stages). Die Werkstatt je Zähler mit Reglern, Beispielszenarien,
// Speichern und Vergleichen, Rangliste, Optimierung, Modellvergleich, Bild und CSV (v3.6.0 bis v3.15.0) und der
// Einstieg „Was überlegst du?“ (W2b) sind mit v3.15.0 entfallen (E91); jeder ihrer Hebel hat in den drei Stufen
// einen Platz. Gespeicherte Szenarien druckt der Jahresbericht weiter („Szenario anhängen“, views/scenario-print.js).
//
// Darunter je Zähler, aufklappbar, die Prognose im Detail (seit v1.1.0):
// Verlauf mit Prognose und Band, Monatstabelle mit Kosten, Abschlag, Saldo
// und Methode, Was-wäre-wenn über Temperaturversatz, Preisfaktor und CO₂-Preis.
// =====================================================================

import { api } from '../api.js';
import { activeUtilities, getSettings } from '../state.js';
import { fmt, escapeHtml, parseDecimal, formatForInput } from '../lib/format.js';
import { makeChart, utilColor, tokenColor, chartTableHtml } from '../components/chart.js';
import { toastErr } from '../components/toast.js';
import { t, tp } from '../lib/i18n.js';
import { info } from '../components/info.js';
import { balanceView, balanceHtml, isFeedIn, uncertainRangeText, expectedBalance, bandText } from '../lib/semantics.js';
import { balanceMissingDays } from '../lib/semantics.js';   // v3.14.0 (Paket D4b, W2-54)
import { monthlyPriceHtml } from '../lib/semantics.js';   // v3.15.0 (#88, E86)
import { docUrl } from '../lib/docs.js';
// v3.6.0 — derselbe Aufklappbereich wie „CO₂-Emissionsfaktoren“ in den Einstellungen
import { disclosureHtml, wireDisclosures } from '../components/disclosure.js';
import { fillHeatLimitSlot } from '../lib/heat-limit.js';   // v3.9.0 (#38)
import { icon } from '../lib/icons.js';
import { mountWerkstatt } from './werkstatt.js';           // v3.15.0 (K3, E83) — Werkstatt in drei Stufen
import { forecastTargets, pricedGroupOf } from '../lib/forecast-targets.js';   // v3.13.0 (Paket vertrag, #40)

const esc = escapeHtml;
let chart = null;
let memberNames = new Map();   // v3.14.0 (Paket D3) — Zähler-Kennung → Name, für „unvollständig“ im Verlauf einer Gruppe
const CLASSIC_KEY ='et-fc-classic-open';   // gemerkter Zustand je Gerät (seit v3.6.0 in components/disclosure.js)
const REGRESSION_MODELS = ['linear', 'polynomial', 'robust', 'segmented', 'sigmoid'];
// v3.13.0 (Paket waermepumpe) — Gründe, warum die Wärmepumpe ohne Wetter rechnet (HeatPumpWeather::REASONS), als Schlüssel
// der Sätze
const HP_NO_WEATHER_WHY = { not_validated: 'notValidated', no_normal: 'noNormal', few_measured: 'fewMeasured', no_heating: 'noHeating', no_summer: 'noSummer' };
// v3.15.0 (K3b, E91) — alte Lesezeichen mit Beispiel der Werkstatt je Zähler: der Winter geht an den Schalter der drei Stufen
const PRESET_WINTER = { cold_winter: 'cold', mild_winter: 'mild' };

export async function render(container, params = [], ctx = {}) {
  container.innerHTML = `<div class="loading">${t('forecast.loading')}</div>`;
  // v2.2.0 — nur aktive Verbrauchsarten anbieten, wie Dashboard und Seitenleiste
  const utilities = await activeUtilities();
  if (!utilities.length) {
    container.innerHTML = `<div class="infobox infobox--info">${esc(t('forecast.noUtilities'))}</div>`;
    return;
  }
  // Vorgewählt ist die erste Art mit Zählerständen und Verträgen (bis v3.15.0 die Arten der Werkstatt je Zähler);
  // Lieferungen und Einspeisung bleiben wählbar.
  const wsCapable = (u) => u.reading_kind !== 'delivery' && u.has_contracts !== false && !isFeedIn(u);
  const first = utilities.find(wsCapable) || utilities[0];

  container.innerHTML = `
    <div class="section-head">
      <h1>${esc(t('scenario.title'))}</h1>
      <div class="section-actions"><a class="btn btn--ghost btn--sm" href="${esc(docUrl('whatIf'))}" data-role="fc-guide">${icon('buch', { size: 16 })}<span>${esc(t('common.guide'))}</span></a></div>
    </div>
    <!-- v3.15.0 (K3, E83/E87) — die Werkstatt in drei Stufen (views/werkstatt.js); die Werkstatt je Zähler und der Einstieg
         aus W2b sind mit v3.15.0 entfallen (K3b, E91) -->
    <section class="wk-root" id="ws-stages" aria-labelledby="wk-title"></section>
    <div class="section-head ws-permeter">
      <h2>${esc(t('werkstatt.perMeterHead'))}</h2>
      <div class="section-actions">
        <select class="select" id="util-select" aria-label="${esc(t('forecast.selectUtility'))}">
          ${utilities.map(u => `<option value="${u.key}"${u.key === first.key ? ' selected' : ''}>${esc(u.label)}</option>`).join('')}
        </select>
        <select class="select" id="meter-select" aria-label="${esc(t('forecast.selectMeter'))}"></select>
      </div>
    </div>
    <p class="infobox infobox--neutral" id="fc-member-hint" data-role="fc-member-hint" hidden></p>

    ${disclosureHtml({ id: 'fc-classic', className: 'card fc-classic', storageKey: CLASSIC_KEY, summary: t('scenario.classic'), body: `
      <div class="card" style="box-shadow: none">
        <h3 class="card__title">${t('forecast.whatIf')}</h3>
        <div class="form-row">
          <div class="field">
            <label for="temp-offset">${t('forecast.tempOffset')}</label>
            <input class="input" id="temp-offset" type="text" autocomplete="off" value="${formatForInput(0)}">
          </div>
          <div class="field">
            <label for="price-factor">${t('forecast.priceFactor')}</label>
            <input class="input" id="price-factor" type="text" inputmode="decimal" autocomplete="off" value="${formatForInput(1)}">
          </div>
          <div class="field" data-min-level="expert">
            <label for="model">${t('forecast.model')}</label>
            <select class="select" id="model">
              ${REGRESSION_MODELS.map(m => `<option value="${m}">${t(`forecast.models.${m}`)}</option>`).join('')}
            </select>
          </div>
          <div class="field">
            <label for="months">${t('forecast.horizon')}</label>
            <input class="input" id="months" type="text" inputmode="numeric" autocomplete="off" value="12">
          </div>
          <!-- v3.1.0 (H4, MKT-26) — CO₂-Preis-Szenario (leer = aus) -->
          <div class="field" data-min-level="expert">
            <label for="co2-scenario"><span data-role="co2-label">${t('forecast.co2Scenario.label', { year: 2028 })}</span>${info('co2Price')}</label>
            <input class="input" id="co2-scenario" type="text" inputmode="decimal" autocomplete="off" placeholder="${esc(t('forecast.co2Scenario.placeholder'))}">
          </div>
        </div>
        <div class="form-actions"><button class="btn btn--primary" id="btn-go">${t('forecast.update')}</button></div>
      </div>
      <div class="card" style="margin-top: var(--sp-5)">
        <h3 class="card__title">${t('forecast.history')}</h3>
        <div class="chart-wrap"><canvas id="fc-chart"></canvas></div>
        <div data-role="fc-chart-data"></div>
        <div id="fc-info" class="muted" style="margin-top: var(--sp-3)"></div>
        <div data-role="heat-limit-slot-fc"></div>
      </div>
      <div class="card" style="margin-top: var(--sp-5)">
        <h3 class="card__title">${t('forecast.monthlyDetail')}</h3>
        <div id="fc-table"></div>
      </div>` })}
  `;

  const $ = (sel) => container.querySelector(sel);
  const utilSel  = $('#util-select');
  const meterSel = $('#meter-select');
  let currentMeters = [];

  async function loadMeters() {
    const utility = utilities.find(u => u.key === utilSel.value);
    const meters = await api.meters(utility.key);
    // v3.13.0 (Paket vertrag, #40) — Gruppen mit Gruppenvertrag (HT/NT) als Ziel, vor ihrem ersten
    // Zählwerk und damit vorgewählt, wo vorher ein Zählwerk stand; ohne Gruppen wie bisher
    let groups = [], all = [];
    if (utility.has_contracts !== false) {
      [groups, all] = await Promise.all([api.meterGroups(utility.key).catch(() => []), api.contracts(utility.key).catch(() => [])]);
    }
    currentMeters = forecastTargets(meters, groups, all);
    memberNames = new Map(meters.map(m => [m.id, m.name]));
    meterSel.innerHTML = currentMeters.map(m => `<option value="${esc(m.id)}">${esc(m.is_group ? t('tariff.groupOption', { name: m.name }) : m.name)}</option>`).join('');
    memberHint();
  }

  // v3.13.0 (Paket vertrag, #40) — ein Zählwerk einer Gruppe mit Gruppenvertrag: Kosten ohne Grundpreis
  // und Abschlag; der Hinweis nennt die Gruppe und wechselt auf Knopfdruck zu ihr
  function memberHint() {
    const box = $('#fc-member-hint');
    const g = pricedGroupOf(currentMeters, meterSel.value);
    box.hidden = !g;
    box.innerHTML = g ? `${esc(t('forecast.memberHint.text', { name: g.name }))} <button type="button" class="btn btn--sm btn--ghost" data-role="fc-pick-group" data-group="${esc(g.id)}">${esc(t('forecast.memberHint.show'))}</button>` : '';
  }

  const s = (await getSettings().catch(() => null)) || {};
  const util = () => utilities.find(u => u.key === utilSel.value);

  // v3.9.0 (#38) — schlecht passendes Heizmodell: der Heizgrenze-Vorschlag mit Knopf (Prognose im Detail; bis v3.15.0 auch die Werkstatt je Zähler)
  function heatLimitHint(where, poor, context, unit) {
    const slot = container.querySelector(`[data-role="heat-limit-slot-${where}"]`);
    if (!slot) return;
    slot.innerHTML = '';
    if (!poor || !meterSel.value) return;
    fillHeatLimitSlot(slot, { utility: utilSel.value, id: meterSel.value, context, unit,
      label: utilities.find(x => x.key === utilSel.value)?.label || '',
      onChange: async () => { await run(); } });
  }
  wireDisclosures(container);   // merkt sich „Prognose im Detail“ offen/zu

  // ══ Prognose im Detail (bisherige Ansicht) ═════════════════════════
  // v2.15.0 (Review FE-16) — nur der zuletzt gestartete Lauf zeichnet. Zwei
  // schnelle Klicks legten zwei Charts auf dasselbe Canvas; der zweite warf
  // „Canvas is already in use“ roh und englisch in einen Toast.
  let runSeq = 0;
  async function run() {
    const my = ++runSeq;
    const utility = util();
    if (!currentMeters.length) {
      $('#fc-info').textContent = t('forecast.noMeters');
      $('#fc-table').innerHTML = '';
      return;
    }
    // v2.5.3 (FE-02) — Leer heißt „keine Änderung" (Versatz 0, Faktor 1,
    // 12 Monate), nicht 0: Ein leerer Preisfaktor rechnete die Kosten auf 0 €.
    // Der Temperaturversatz hat bewusst kein inputmode="decimal" — die
    // iOS-Zahlentastatur kennt kein Minus.
    const whatIf = (id, fallback, ok) => {
      const el = $(`#${id}`);
      const raw = el.value.trim();
      const n = raw === '' ? fallback : parseDecimal(raw);
      const valid = n !== null && ok(n);
      el.classList.toggle('invalid', !valid);
      return valid ? n : null;
    };
    const tempOffset  = whatIf('temp-offset', 0, n => Math.abs(n) <= 20);
    const priceFactor = whatIf('price-factor', 1, n => n >= 0 && n <= 10);
    const months      = whatIf('months', 12, n => Number.isInteger(n) && n >= 1 && n <= 24);
    const co2Raw      = $('#co2-scenario').value.trim();
    const co2         = co2Raw === '' ? '' : whatIf('co2-scenario', 0, n => n >= 0 && n <= 1000);
    if (tempOffset === null || priceFactor === null || months === null || co2 === null) {
      toastErr(t('forecast.whatIfInvalid'));
      return;
    }
    const opts = {
      temp_offset:  tempOffset,
      price_factor: priceFactor,
      model:        $('#model').value,
      forecast_months: months,
      co2_scenario_eur_t: co2,
    };
    try {
      // v3.9.0 (Skeptiker M4) — der Saldo zur Abrechnung kommt aus der Saldo-Karte (Datum, Startsaldo),
      // nicht aus der Prognose ab null bis zum Ende des Horizonts
      const [res, card] = await Promise.all([api.forecast(utility.key, meterSel.value, opts),
        api.contractStatus(utility.key, meterSel.value).then(s => (s?.contracts || []).find(c => c.is_current) || null).catch(() => null)]);
      if (my !== runSeq) return;   // überholt
      renderResult(utility, res, container, card);
      heatLimitHint('fc', (res.warnings || []).some(w => w.code === 'poor_fit'), 'forecast', utility.consumption_unit);   // v3.9.0 (#38)
    } catch (e) { if (my === runSeq) toastErr(e.message); }
  }

  async function meterChanged() {
    memberHint();   // v3.13.0 (Paket vertrag)
    await run();
  }
  utilSel.addEventListener('change', async () => { await loadMeters(); meterChanged(); });
  meterSel.addEventListener('change', meterChanged);
  // v3.13.0 (Paket vertrag) — „Gruppe anzeigen“ im Hinweis am Zählwerk
  $('#fc-member-hint').addEventListener('click', (e) => {
    const b = e.target.closest('[data-role="fc-pick-group"]');
    if (!b || !currentMeters.some(m => m.id === b.dataset.group)) return;
    meterSel.value = b.dataset.group;
    meterChanged();
  });
  $('#btn-go').addEventListener('click', run);

  // v2.13.0 (Review FE-10) — Modell und Horizont aus den Einstellungen
  // vorbelegen. Bis v2.12 stand hier fest „linear, 12", während der
  // Tarifvergleich das eingestellte Modell nutzte: zwei Ansichten, zwei
  // verschiedene Prognosen.
  const modelSel = $('#model');
  if (modelSel && [...modelSel.options].some(o => o.value === s.forecast_model)) modelSel.value = s.forecast_model;
  if (s.co2_price_scenario_eur_t != null) $('#co2-scenario').value = formatForInput(s.co2_price_scenario_eur_t);
  // v3.1.0 — das Startjahr des Szenarios aus den Einstellungen (vorher fest „ab 2028")
  const co2Label = container.querySelector('[data-role="co2-label"]');
  if (co2Label && s.co2_price_scenario_from) co2Label.textContent = t('forecast.co2Scenario.label', { year: s.co2_price_scenario_from });
  const fm = Number(s.forecast_months);
  if (Number.isInteger(fm) && fm >= 1 && fm <= 24) $('#months').value = String(fm);

  await loadMeters();
  // v3.15.0 (K3b, E91) — alte Lesezeichen `#/forecast?preset=…` (Beispiele der Werkstatt je Zähler bis v3.15.0): kalter und
  // milder Winter stellen den Schalter Winter der Werkstatt, jedes andere Beispiel öffnet die Seite wie sie ist; die Adresse
  // verliert den Zusatz (wie eine Weiterleitung, ohne Eintrag im Verlauf)
  const preset = ctx?.query?.get?.('preset');
  if (preset != null) window.history.replaceState(window.history.state, '', '#/forecast');
  // v3.15.0 (K3) — die drei Stufen laden für sich: Scheitern sie, bleibt der Rest der Seite benutzbar
  let closeStages = null;
  const stages = mountWerkstatt($('#ws-stages'), { utilities, settings: s, winter: PRESET_WINTER[preset] || null }).then(f => { closeStages = f; })
    .catch((e) => { console.error(e); const el = $('#ws-stages'); if (el) el.hidden = true; });
  await Promise.all([run(), stages]);

  return () => { closeStages?.(); if (chart) { chart.destroy(); chart = null; } };
}

function renderResult(u, result, container, card = null) {
  // v2.13.0 — nicht `info`: Der Name gehört dem ⓘ-Knopf aus components/info.js,
  // die lokale Variable überschattete ihn und die Tabelle blieb leer
  const infoEl = container.querySelector('#fc-info');
  const tbl  = container.querySelector('#fc-table');

  const chartData = container.querySelector('[data-role="fc-chart-data"]');
  if (!result.valid) {
    if (chart) { chart.destroy(); chart = null; }
    infoEl.innerHTML =`<span class="ton-fehler">${escapeHtml(result.reason || t('forecast.noForecast'))}</span>`;
    tbl.innerHTML = '';
    if (chartData) chartData.innerHTML = '';
    return;
  }

  const consKey = u.consumption_unit === 'kWh' ? 'kwh' : 'm3';
  const hist = result.historical || [];
  const fc   = result.forecast   || [];

  // Build chart
  const labels  = [...hist.map(h => fmt.month(h.ym)), ...fc.map(f => fmt.month(f.ym))];
  const histData = [...hist.map(h => h[consKey]), ...fc.map(() => null)];
  const fcData   = [...hist.map(() => null), ...fc.map(f => f[consKey])];
  // v2.1.5 — die gestrichelte Prognoselinie am letzten Historie-Punkt andocken,
  // damit zwischen Historie und Prognose keine sichtbare Lücke entsteht.
  if (hist.length > 0 && fc.length > 0) fcData[hist.length - 1] = hist[hist.length - 1][consKey];
  // v2.8.0 (CALC-13) — Unsicherheitsband als Fläche zwischen zwei Linien
  const hasBand = fc.some(f => f.band_low != null && f.band_high != null);
  const bandLow  = [...hist.map(() => null), ...fc.map(f => f.band_low ?? null)];
  const bandHigh = [...hist.map(() => null), ...fc.map(f => f.band_high ?? null)];

  const canvas = container.querySelector('#fc-chart');
  chart = makeChart(canvas, {
    type: 'line',
    data: {
      labels,
      datasets: [
        { label: t('forecast.chartHist'),     data: histData, borderColor: utilColor(u), backgroundColor: utilColor(u, 0.13), tension: 0.25, spanGaps: false },
        ...(hasBand ? [
          { label: '', data: bandLow, borderColor: 'transparent', pointRadius: 0, tension: 0.25, spanGaps: false, fill: false },
          { label: t('forecast.chartBand', { level: result.annual?.level_pct ?? 80 }), data: bandHigh, borderColor: 'transparent', backgroundColor: utilColor(u, 0.15), pointRadius: 0, tension: 0.25, spanGaps: false, fill: '-1' },
        ] : []),
        // v2.15.0 (Review FE-11) — Farbe als Funktion: Bis v2.14 behielt die
        // Linie nach dem Theme-Wechsel das helle Grau und verschwand (1,0:1)
        { label: t('forecast.chartForecast'), data: fcData,   borderColor: tokenColor('text1'), borderDash: [6,4], backgroundColor: tokenColor('text1', 0.06), tension: 0.25, spanGaps: false },
      ],
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      // die Unterkante des Bands hat keinen eigenen Legendeneintrag
      plugins: { legend: { labels: { filter: (item) => item.text !== '' } } },
      scales: { y: { title: { display: true, text: u.consumption_unit } } },
    }
  }, { label: hist.length && fc.length
    ? t('forecast.chartAltSpan', { from: fmt.month(hist[0].ym), to: fmt.month(hist[hist.length - 1].ym), until: fmt.month(fc[fc.length - 1].ym) })
    : t('forecast.chartAlt') });

  // v2.15.0 (Review FE-20) — Verlauf und Prognose als Tabelle zum Aufklappen
  if (chartData) {
    const unit = u.consumption_unit;
    chartData.innerHTML = chartTableHtml({
      caption: t('forecast.history'),
      columns: [t('forecast.col.month'), `${t('forecast.chartHist')} (${unit})`, `${t('forecast.chartForecast')} (${unit})`,
        ...(hasBand ? [t('forecast.chartBand', { level: result.annual?.level_pct ?? 80 })] : [])],
      rows: [
        // v3.14.0 (Paket D3, E20) — ein Monat einer Gruppe ohne eines ihrer Mitglieder: „unvollständig, ohne …“
        ...hist.map(h => [fmt.month(h.ym) + (h.members_missing?.length ? ` (${t('utility.monthlyTable.membersMissing',
          { names: h.members_missing.map(id => memberNames.get(id) || id).join(', ') })})` : ''), fmt.int(h[consKey]), null, ...(hasBand ? [null] : [])]),
        ...fc.map(f => [fmt.month(f.ym), null, fmt.int(f[consKey]),
          ...(hasBand ? [f.band_low != null && f.band_high != null ? `${fmt.int(f.band_low)} – ${fmt.int(f.band_high)}` : null] : [])]),
      ],
    });
  }

  const reg = result.regression;
  // v2.13.0 (Review UI-17) — Modellname übersetzt statt Schlüssel („linear", „seasonal_only")
  // v3.13.0 (Paket sonne) — PV nach dem Wetter: k je Jahreszeit × Einstrahlung des Normals
  const pvModel = result.pv_model && result.pv_model.k ? result.pv_model : null;
  // v3.13.0 (Paket waermepumpe) — Strom der Wärmepumpe nach dem Wetter (Server `heat_pump_weather.on`): wie eine Heizart
  const weather = !!u.hgt_relevant || result.heat_pump_weather?.on === true;
  const modelKey = weather ? (reg?.model || 'linear') : (pvModel ? 'pvWeather' : 'seasonal_only');
  const modelName = modelKey === 'seasonal_only' ? t('forecast.models.seasonalOnly') : t(`forecast.models.${modelKey}`);
  // v3.9.0 (L4) — der wirksame Anteil der Heizkurve (Server `blend_effective`); rechnet kein
  // Monat mit ihr (Gütesperre, Sommer), kein R² daneben, sondern der Grund
  const blendEff = result.blend_effective ?? result.blend_weight;
  const poorFit = result.fit_quality?.model_quality === 'poor';
  const lines = [t('forecast.info', {
    model: escapeHtml(modelName === `forecast.models.${modelKey}` ? modelKey : modelName),
    blend: fmt.num(blendEff * 100, 1),
    r2: reg && blendEff > 0 ? ` (${t('forecast.r2Label')} ${fmt.num(reg.r2, 3)})` : (reg && poorFit ? ` (${t('forecast.blendPoorFit')})` : ''),
    price: fmt.num(result.last_price_ct, 3),
    unit: u.consumption_unit,
  })];
  // v2.8.0 — Jahresband und Herkunft der Heizgradtage
  // v3.7.0 (wirklichkeit-2) — Gütesperre: das Jahr ohne Band
  // v3.7.0 (Schritt 3, N1/N3) — auch zu wenig gemessen (Heizmodell) bzw. keine Streuung über die Jahre
  if (pvModel) {
    // v3.13.0 (Paket sonne) — worauf die PV-Prognose beruht
    const per = pvModel.normal_period;
    lines.push(tp('forecast.pvWeatherInfo', pvModel.n, { n: pvModel.n, days: fmt.num(pvModel.days, 0),
      from: per?.from ? String(per.from).slice(0, 4) : '–', to: per?.to ? String(per.to).slice(0, 4) : '–' })
      + (Number(pvModel.blend) < 1 ? ' ' + t('forecast.pvWeatherBlend', { pct: fmt.pct(1 - Number(pvModel.blend), 0) }) : ''));
  }
  if (result.annual && result.annual.low == null) {
    const noBand = { few_measured: 'forecast.annualNoBandFew', few_years: 'forecast.annualNoBandYears', pv_few_points: 'forecast.annualNoBandPv',
      heat_pump_band: 'forecast.annualNoBandHp' }[result.annual.withheld] || 'forecast.annualNoBand';
    lines.push(t(noBand, { value: fmt.num(result.annual.value, 0), unit: u.consumption_unit }));
  } else if (result.annual) {
    lines.push(t(weather ? 'forecast.annualBand' : 'forecast.annualBandSpread', {
      value: fmt.num(result.annual.value, 0), low: fmt.num(result.annual.low, 0), high: fmt.num(result.annual.high, 0),
      level: result.annual.level_pct, unit: u.consumption_unit,
    }));
  }
  if (weather && result.hdd_source === 'climate_normal' && result.climate_normal?.period) {
    lines.push(t('forecast.hddSourceClimate', {
      from: String(result.climate_normal.period.from).slice(0, 4), to: String(result.climate_normal.period.to).slice(0, 4),
    }));
  } else if (weather && result.hdd_source === 'temperature_history') {
    lines.push(t('forecast.hddSourceHistory'));
  }
  // v3.1.0 (H4, MKT-26) — was ein höherer CO₂-Preis kosten würde
  if (result.co2_scenario?.delta_ct_per_kwh != null) {
    const c = result.co2_scenario;
    lines.push(escapeHtml(t('forecast.co2Scenario.delta', {
      price: fmt.num(c.eur_t, 0), from: c.from, ct: fmt.num(c.delta_ct_per_kwh, 2), amount: fmt.eur(c.delta_cost_12m_eur),
    })));
  }
  const warn = (result.warnings || []).map(w => {
    if (w.code === 'history_short') {
      const names = (w.missing || []).map(m => fmt.month(`2024-${String(m).padStart(2, '0')}`).replace(/\s*2024$/, '')).join(', ');
      return t('forecast.warn.historyShort', { months: w.months, missing: names || '–' });
    }
    // v3.9.0 (auswertung) — ohne zwölf gemessene Kalendermonate: die Jahresmenge der letzten 365 Tage
    if (w.code === 'level_last_year') {
      return t('forecast.warn.levelLastYear', { amount: fmt.unit(w.value, u.consumption_unit), from: fmt.month(w.from), to: fmt.month(w.to) });
    }
    if (w.code === 'no_climate_normal') return t('forecast.warn.noClimateNormal');
    // v3.7.0 (wirklichkeit-2) — Normal vorhanden, aber nicht für diese Heizgrenze
    if (w.code === 'climate_normal_grid') return t('forecast.warn.climateNormalGrid', { base: fmt.num(w.base, 1), min: fmt.num(w.min, 0), max: fmt.num(w.max, 0) });
    // v3.7.0 (#37) — verteilte Monate prägen weder Saisonprofil noch Heizkurve
    if (w.code === 'interpolated') {
      return tp('forecast.warn.interpolated', w.months, { count: w.months, readings: w.readings ?? '–' })
        + (w.heat_basis === 'intervals' ? ' ' + t('forecast.warn.interpolatedIntervals') : '');
    }
    // v3.7.0 (wirklichkeit-2) — Gütesperre und eine Heizkurve, die nicht passt
    if (w.code === 'poor_fit') return t('forecast.warn.poorFit', { pct: fmt.pct(w.ratio ?? 0, 0) });
    if (w.code === 'few_measured') return t('forecast.warn.fewMeasured');   // v3.7.0 (Schritt 3, N3)
    // v3.13.0 (Paket sonne) — PV ohne Wettermodell: warum das Saisonprofil bleibt
    if (w.code === 'pv_no_weather') {
      const why = { no_radiation: 'noRadiation', no_normal: 'noNormal', few_measured: 'fewMeasured', not_validated: 'notValidated' }[w.reason] || 'fewMeasured';
      return t('forecast.warn.pvNoWeather.' + why);
    }
    // v3.13.0 (Paket waermepumpe) — Wärmepumpe ohne Wettermodell: warum das Saisonprofil bleibt (zeigen statt raten)
    if (w.code === 'heat_pump_no_weather') {
      const why = HP_NO_WEATHER_WHY[w.reason] || 'fewMeasured';
      return t('forecast.warn.heatPumpNoWeather.' + why);
    }
    // v3.13.0 (Paket speicher-auto) — Speicher bzw. Wallbox neu im Verlauf: bereinigt oder warum nicht (mit Zäsur-Vorschlag)
    if (w.code === 'battery_history') {
      const why = { adjusted: 'adjusted', few_months: 'fewMonths', one_side: 'oneSide', not_validated: 'notValidated' }[w.reason] || 'notValidated';
      return t('forecast.warn.batteryHistory.' + why, { date: fmt.date(w.since) });
    }
    if (w.code === 'ev_history') {
      const why = { adjusted: 'adjusted', few_months: 'fewMonths', no_solar_share: 'noSolarShare', not_validated: 'notValidated' }[w.reason] || 'notValidated';
      return t('forecast.warn.evHistory.' + why, { date: fmt.date(w.since), name: w.name || '–' });
    }
    // v3.13.0 (Paket speicher-auto, §4.4 B) — Wallbox-Monate ohne Vorgeschichte: Ladevorgänge bzw. Annahme
    if (w.code === 'ev_months') {
      const names = (list) => (list || []).map(m => fmt.month(`2024-${String(m).padStart(2, '0')}`).replace(/\s*2024$/, '')).join(', ');
      return [
        (w.sessions || []).length ? t('forecast.warn.evMonths.sessions', { list: names(w.sessions) }) : '',
        (w.assumed || []).length ? t('forecast.warn.evMonths.assumed', { list: names(w.assumed), pct: fmt.num(w.per_kelvin_pct ?? 1, 0), temp: fmt.num(w.temp_ref ?? 20, 0) }) : '',
      ].filter(Boolean).join(' ');
    }
    // v3.14.0 (Paket D3) — Gruppe: einem Mitglied fehlt die eigene Prognose, die Gruppe kann zu niedrig liegen
    if (w.code === 'member_no_forecast') {
      const list = w.members || [];
      return tp('forecast.warn.memberNoForecast', list.length, { names: list.map(m => m.name || m.meter_id).join(', '), min: w.min_months ?? 6 });
    }
    if (w.code === 'regression_invalid') {
      return t('forecast.warn.regressionInvalid', { model: t(`forecast.models.${w.model}`), why: t(`regression.reason.${w.reason}`, { n: w.n ?? 0, r2: fmt.num(w.r2 ?? 0, 2) }) });
    }
    return '';
  }).filter(Boolean);
  infoEl.innerHTML = lines.join('<br>')
    + (warn.length ? `<div class="infobox infobox--achtung" style="margin-top: var(--sp-3)">${warn.map(escapeHtml).join('<br>')}</div>` : '');

  // F-02: the forecast now carries a full contract-aware finance projection.
  // `cost_estimated` uses the per-month working/base price of the active
  // contract; `advance_estimated` is the projected Abschlag; `balance_running`
  // is the cumulative (Kosten − Abschlag) — negative = Guthaben, positive =
  // Nachzahlung. The running balance of the final month is the projected
  // year-end balance.
  const hasFinance = fc.some(r => r.advance_estimated != null || r.balance_running != null);
  const lastBalance = fc.length ? fc[fc.length - 1].balance_running : null;
  const priceAssumed = fc.filter(r => r.price_assumed).length;   // v3.15.0 (#88, E86) — Preise je Monat: angenommene Monate

  // v3.9.0 (Skeptiker M4) — mit Vertrag in der laufenden Abrechnung: derselbe Saldo, dasselbe Datum wie
  // die Saldo-Karte; die Spalte darunter zählt nur die Prognosemonate (bis dahin ein zweiter Saldo ab null)
  // v3.10.0 (Skeptiker H1) — „wie die Saldo-Karte“ heißt: dieselbe Quelle (expectedBalance), also auch die Summe
  // einer Abrechnung über mehrere Verträge mit ihrer Spanne bzw. Breite
  const cardExp = card && (card.settle_on || card.effective_end) ? expectedBalance(card) : null;
  const cardBal = cardExp ? cardExp.value : null;
  const cardUnc = cardExp?.unc || null;
  // v3.10.0 (Skeptiker M4) — die Monatsmengen hier sind die der Prognose; Saldo-Karte und Werkstatt-Ausgangsfall
  // schätzen mit dem Kalibrierfaktor der letzten Monate. Ein Satz sagt es, wo er spürbar von 1 abweicht
  const factor = Number(card?.projection_factor);
  const calibNote = Number.isFinite(factor) && factor > 0 && Math.abs(factor - 1) >= 0.02
    ? `<p class="muted small" data-role="fc-calibration-note">${escapeHtml(t('forecast.calibrationNote', { pct: fmt.pct(Math.abs(factor - 1), 0),
        direction: t(factor > 1 ? 'forecast.calibrationMore' : 'forecast.calibrationLess') }))}</p>` : '';
  // v3.12.0 — „wie die Saldo-Karte“ auch in der Form: Wort und Betrag über balanceView (auf den Cent, mit Breite
  // „≈“ auf den Euro wie an der Karte), in der Farbe des Vorzeichens, die Box im Ton des Vorzeichens. Bis dahin
  // hieß 0,38 € Nachzahlung hier „(ausgeglichen)“, und unter 5 € blieb die Box neutral, der Betrag schwarz.
  // v3.15.0 (E79) — Prognose: ruhig, ein fehlender Betrag ist kein Alarm
  const toneOf = (v) => (v == null || v.credit === null ? 'infobox--info' : v.credit ? 'infobox--erfolg' : 'infobox--info');
  const cardMoney = cardExp?.band && Math.abs(cardBal) >= 1 ? (n) => `≈ ${fmt.eur0(n)}` : fmt.eur;
  // v3.14.0 (Paket D4b, W2-54) — Tage ohne Arbeitspreis im Saldo (über eine Abrechnung mehrerer Verträge die aller Teile): wie
  // die Saldo-Karte vorläufig, ohne Wort, Farbe, Spanne und Breite, mit den Tagen; „≈“ auf den Euro, wo die Schätzung unsicher
  // ist oder eine Breite hat (wie an der Karte), sonst auf den Cent
  const cardDays = cardExp ? balanceMissingDays(card, u) : 0;
  const cardProv = Math.abs(Number(cardBal) || 0);
  const cardProvHtml = cardDays > 0 ? `
      <div class="infobox infobox--info fc-card-balance" data-role="fc-card-balance" data-provisional>
        ${escapeHtml(t('forecast.balanceCard', { date: fmt.date(card.settle_on || card.effective_end) }))}
        <strong>${escapeHtml(t('utility.balance.provisionalAmount', { value: (cardUnc || cardExp.band) && cardProv >= 1 ? `≈ ${fmt.eur0(cardProv)}` : fmt.eur(cardProv) }))}</strong>
        <span class="muted" data-role="fc-card-price-missing-days"> (${escapeHtml(tp('priceMissing.days', cardDays))})</span>
        <span class="muted"> ${escapeHtml(tp('forecast.balanceCardNote', fc.length, { count: fc.length, month: fc[0] ? fmt.month(fc[0].ym) : '–' }))}</span>
      </div>
      ${calibNote}` : '';
  // v3.15.0 (Feinschliff, E79 F12) — ohne Abschlag im laufenden Zeitraum (`advance_missing`) kein Saldo, auch hier: kein
  // „… fehlen“ über die ganzen Kosten, sondern der Hinweis, die voraussichtlichen Kosten bis zur Abrechnung und der Weg zum
  // Vertrag (wie Karte, Startseite und Vertragsübersicht seit a4)
  const cardNoAdvHtml = cardExp && card.advance_missing && !isFeedIn(u) ? `
      <div class="infobox infobox--info fc-card-balance" style="margin-bottom: var(--sp-3)" data-role="fc-card-balance" data-no-advance>
        <strong>${escapeHtml(t('utility.tiles.noAdvanceTitle'))}</strong>
        <span> · ${escapeHtml(t('utility.tiles.noAdvanceCosts'))} (${escapeHtml(fmt.date(card.settle_on || card.effective_end))}):</span>
        <strong data-role="fc-no-advance-costs">${cardBal != null ? escapeHtml(fmt.eur(Math.abs(Number(cardBal) || 0))) : '–'}</strong>
        <span> · <a href="#/utility/${escapeHtml(encodeURIComponent(u.key))}/contracts" data-role="fc-add-advance">${escapeHtml(t('utility.tiles.addAdvance'))}</a></span>
      </div>
      ${calibNote}` : '';
  // v3.15.1 (#136) — die Karte nennt keine Erwartung (Einspeisung mit Abschlagsplan `feed_in_outlook_missing`, sonst
  // `projection_missing`, etwa Wasser ohne Abschlag vor der ersten Ablesung des Jahrs): dieselbe Aussage, nicht ersatzweise der Saldo
  // der Prognosemonate
  const cardNoOutlookHtml = (card?.feed_in_outlook_missing || card?.projection_missing) && (card.settle_on || card.effective_end) ? `
      <div class="infobox infobox--info fc-card-balance" style="margin-bottom: var(--sp-3)" data-role="fc-card-balance" data-no-outlook>
        ${escapeHtml(t('forecast.balanceCard', { date: fmt.date(card.settle_on || card.effective_end) }))}
        <strong>${escapeHtml(t(card.feed_in_outlook_missing ? 'utility.feedInPlan.noOutlook' : 'utility.balance.tooFewReadings'))}</strong>
        <span class="muted"> ${escapeHtml(tp('forecast.balanceCardNote', fc.length, { count: fc.length, month: fc[0] ? fmt.month(fc[0].ym) : '–' }))}</span>
      </div>` : '';
  tbl.innerHTML = `
    ${cardNoAdvHtml || cardProvHtml || (cardBal != null ? `
      <div class="infobox ${cardUnc ? 'infobox--info' : toneOf(balanceView(cardBal, u, fmt.eur, 'outlook'))}"
           style="margin-bottom: var(--sp-3)" data-role="fc-card-balance">
        ${escapeHtml(t('forecast.balanceCard', { date: fmt.date(card.settle_on || card.effective_end) }))}
        <strong>${cardUnc ? escapeHtml(uncertainRangeText(cardUnc)) : balanceHtml(cardBal, u, cardMoney, 'outlook')}</strong>
        ${!cardUnc && cardExp.band ? `<span class="muted" data-role="fc-card-band"> (${escapeHtml(bandText(cardExp.band))})</span>` : ''}
        <span class="muted"> ${escapeHtml(tp('forecast.balanceCardNote', fc.length, { count: fc.length, month: fc[0] ? fmt.month(fc[0].ym) : '–' }))}</span>
      </div>
      ${calibNote}
    ` : cardNoOutlookHtml ? cardNoOutlookHtml : hasFinance && lastBalance != null ? `
      <div class="infobox ${toneOf(balanceView(lastBalance, u, fmt.eur, 'outlook'))}"
           style="margin-bottom: var(--sp-3)" data-role="fc-end-balance">
        ${escapeHtml(t('forecast.balanceLabel'))}
        <strong>${balanceHtml(lastBalance, u, fmt.eur, 'outlook')}</strong>
        <span class="muted"> ${escapeHtml(t('forecast.balanceNote'))}</span>
      </div>
    ` : '')}
    <div class="table-wrap"><table class="table">
      <thead><tr>
        <th scope="col">${t('forecast.col.month')}</th><th scope="col" class="num">${t('forecast.col.consumption', { unit: u.consumption_unit })}</th>
        ${weather ? `<th scope="col" class="num">${t('forecast.col.hgt')}</th>` : ''}
        <th scope="col" class="num">${t('forecast.col.cost')}</th>
        <th scope="col" class="num">${t('forecast.col.advance')}</th>
        <th scope="col" class="num">${t('forecast.col.balance')}${info('balance')}</th>
        <th scope="col">${t('forecast.col.method')}</th>
      </tr></thead>
      <tbody>
        ${fc.map(r => {
          // v2.13.0 (Review UI-18) — Vorzeichen aus Kundensicht, + heißt Guthaben
          const balView = balanceView(r.balance_running, u, fmt.eur, 'outlook');   // v3.15.0 (E79) — Prognose
          return `
          <tr>
            <td>${fmt.month(r.ym)}</td>
            <td class="num">${fmt.num(r[consKey], 0)}</td>
            ${weather ? `<td class="num">${fmt.num(r.hdd_estimated, 0)}</td>` : ''}
            <td class="num">${fmt.eur(r.cost_estimated)}${r.contract_assumed ? ' *' : ''}${monthlyPriceHtml(r)}</td>
            <td class="num">${r.advance_estimated != null ? fmt.eur(r.advance_estimated) : '<span class="dim">–</span>'}</td>
            <td class="num ${balView ? balView.cls : ''}">${balView ? balView.signed : '<span class="dim">–</span>'}</td>
            <td>${methodLabel(r.method)}</td>
          </tr>`;
        }).join('')}
      </tbody>
    </table></div>
    ${hasFinance ? `
      <p class="muted" style="font-size: var(--fs-xs); margin-top: var(--sp-2)">
        ${t(isFeedIn(u) ? 'saldo.tableLegendFeedIn' : 'saldo.tableLegend')} ${t('forecast.bonusNote')}
        ${fc.some(r => r.contract_assumed) ? `<br>* ${t('forecast.assumedNote')}` : ''}
        ${priceAssumed ? `<br><span data-role="fc-price-assumed">${escapeHtml(tp('monthlyPrice.assumedNote', priceAssumed, { count: priceAssumed }))}</span>` : ''}
      </p>
    ` : ''}
  `;
}

// v2.8.0 — Methoden lesbar. Das API-Feld bleibt unverändert
// (`blend(reg=0.56, seasonal=0.44)`), übersetzt wird nur die Anzeige.
function methodLabel(method) {
  // v3.7.0 (#37); v3.9.0 — heat_model_summer (Heizmodell mit gemessener Sommer-Grundlast)
  // v3.13.0 (Paket sonne) — pv_weather (PV nach der Einstrahlung des Klimanormals)
  // v3.13.0 (Paket speicher-auto) — ev_sessions, ev_assumed (Wallbox-Monate ohne Vorgeschichte)
  const known = ['seasonal_only', 'regression_only', 'heat_model', 'heat_model_summer', 'filled', 'seasonal_interpolated', 'pv_weather', 'pv_weather_blend',
    'ev_sessions', 'ev_assumed'];
  if (known.includes(method)) return escapeHtml(t('forecast.method.' + method));
  const blend = /^blend\(reg=([\d.]+), seasonal=([\d.]+)\)$/.exec(method || '');
  if (blend) return escapeHtml(t('forecast.method.blend', { reg: fmt.pct(Number(blend[1]), 0), seasonal: fmt.pct(Number(blend[2]), 0) }));
  return `<code class="mono" style="font-size: var(--fs-xs)">${escapeHtml(method)}</code>`;
}
