// =====================================================================
// Energietracker — Utility view (Gas/Strom/Wasser/Fernwärme/Heizöl/Pellets)
// Restored v0.9.0 layout:
//   1. Status-Banner (overdue alert / OK)
//   2. Year pills
//   3. KPI grid (Verbrauch / Kosten / Abschläge & Saldo Jahr / Tagesschnitt / CO₂)
//   4. Saldo-Karte aktueller Vertrag (4 spalten + verdict)
//   5. Vertragstabelle mit current_balance + projected_end_balance
//   6. Monatschart
//   7. Monatstabelle (Abschlag, Saldo kum., MA-3, MA-6)
//   8. Zählerstand-Tabelle
// All per selected meter (F3 — Multi-Meter dropdown).
// =====================================================================

import { api } from '../api.js';
import { getUtilities, getSettings } from '../state.js';
import { tankLevel, tankStartDate } from '../lib/tank.js';
import { rich } from '../lib/rich.js';   // v3.14.0 — Hinweis „vor dem Start des Tanks“ mit fetter Kernaussage
import { fmt, escapeHtml, todayIso, parseDecimal, formatForInput, monthShortNames, unitHtml } from '../lib/format.js';
import { makeChart, utilColor, tokenColor, chartColor, withAlpha, chartTableHtml, hatchFill } from '../components/chart.js';
import { isPartial, daysInMonth, yoyTrend, seriesSummary, perMonthAverage } from '../lib/chart-data.js';
import { isInterpolated, interpolationNote, interpolationLegend, distributedBy, markTitle, MARK } from '../lib/interpolation.js';   // v3.7.0 (#37, #39), v3.14.0 (A1)
import { openModal, confirmModal, guardSubmit } from '../components/modal.js';
import { showFieldError } from '../lib/form.js';
import { toastOk, toastErr } from '../components/toast.js';
import { t, tp, getCurrencyMinor, getCurrencySymbol, getLocale } from '../lib/i18n.js';
import { info, infoNote, countryInfo } from '../components/info.js';   // v3.15.0 (C1) — ⓘ an Länderwerten
import { isFeedIn as feedInKind, isGeneration as generationKind, isPv, usesGasFactors, balanceView, balanceHtml, verdictKey, tHtml, moreIsBetter, uncertainRangeText, uncertainRangeHtml, costWithoutContract, costPriceMissing, priceMissingDays, balanceRangeEnds, expectedBalance, bandText, balanceMissingDays, byHandNote, balanceKindOf, monthlyPriceHtml, monthlyPriceNotes } from '../lib/semantics.js';
import { typicalPerDay, checkReading, confirmIssues, issueText, deviceChangedBetween, neighbours, sameDayOthers, weatherExpectations, readingPreview, readingWarningsHtml, warningLabelKey } from '../lib/plausibility.js';
import { wireTabStrips } from '../lib/tab-strip.js';   // v3.15.0 (Feinschliff F1)
// v3.2.0 (F1020) — Schaubilder zu dieser Verbrauchsart
import { moneyHtml, energyHtml, weatherHtml, timelineHtml, playExplainers } from '../components/explainer.js';
import { docUrl } from '../lib/docs.js';
import { emptyHelpHtml } from '../lib/empty.js';   // v3.14.0 (Onboarding O3)
// v3.4.0 (N1021) — Vertragsreihenfolge, Blättern, Abrechnungsperiode
import { groupContracts, phasePill } from '../lib/contract-order.js';
import { paginate, pagerHtml, wirePager, pageSize, PAGER_THRESHOLD } from '../components/pager.js';
import { lastClosedPeriod, periodToCheck, calendarYearOf, periodMode, billingApplies, periodName, periodsWithData, pickPeriod, periodRows, refMonth, addDays as addDaysIso, anchorHintText } from '../lib/billing-period.js';
import { periodModeHtml, wirePeriodMode, calendarOnlyNote } from '../components/period-mode.js';
import { bonusOf, bonusItemsOf, bonusLineText } from '../lib/bonus.js';   // v3.7.0 (#33)
import { fillHeatLimitSlot, poorFitIn } from '../lib/heat-limit.js';   // v3.9.0 (#38)
import { fillFeedInPayouts } from '../components/feed-in-payouts.js';   // v3.13.0 (Paket vertrag)
import { advanceAmountText, isPerDate } from '../lib/advance-rhythm.js';   // v3.9.0 (F1034) — Abschlag mit Rhythmus
import { mergeRestOf, restNoteHtml, restNoteText, subContractHint } from '../lib/rest-billing.js';   // v3.9.0 (F1032, #40)
import { readingCheckLines, readingCheckTitle, readingCheckIndex, markReadings } from '../lib/reading-check.js';   // v3.9.0 (ablesung-pruefen)
import { fillStandingSlot } from '../lib/standing-readings.js';   // v3.14.0 (#69, E11) — stehende Stände entfernen
import { atLeast } from '../lib/levels.js';   // v3.12.0 (M4)
import { sessionRole } from '../lib/levels.js';   // v3.15.0 (F1052) — „Anschaffungspreis eintragen“ nur für die Verwaltung
import { trendHtml } from '../components/trend.js';   // v3.12.0 (M4)
import { icon, artIcon } from '../lib/icons.js';
import { foldHtml, wireFolds } from '../lib/blocks.js';   // v3.15.0 (a4) — der eine Aufklapper
import { maxAttr } from '../lib/text-limits.js';   // v3.13.0 (Paket F) — Höchstlängen
import { groupTargets } from '../lib/forecast-targets.js';   // v3.14.0 (Paket D3, W2-40) — Gruppen in der Zählerauswahl
import { storedCompare, storeCompare, compareYearChoice, compareYearOptions, comparePeriodChoice, comparePeriodOptions, adjustedMissing } from '../lib/compare-year.js';   // v3.15.0 (#92)
import { openReadingPhotoDialog } from '../components/reading-photo.js';   // v3.15.0 (#93) — Foto nachträglich
import { paybackNotes } from '../lib/semantics.js';   // v3.15.1 (#155)

let _chart = null;
let _stockChart = null;   // v2.10.0 — Bestandsverlauf (Tankbuch)
let _balanceChart = null; // v2.16.0 — Saldo-Verlauf im Abrechnungszeitraum
let _pvChart = null;      // v2.16.0 — PV-Energiefluss
// v2.11.0 (Review FE-05) — nur der zuletzt gestartete Aufbau zeichnet. Wer
// schnell den Zähler wechselte, sah sonst die Stände des vorigen unter dem
// neuen Namen.
let rerenderSeq = 0;
const state = {
  utility: null,
  meters: [],
  // v3.14.0 (Paket D3, W2-40) — Auswahl: Zähler und Gruppen mit Mitgliedern (groupTargets); `selectedMeterId` kann eine Gruppe sein
  targets: [],
  selectedMeterId: null,
  // v2.15.0 (Review FE-22, UI-28) — das Jahr je Verbrauchsart. Bis v2.14
  // galt eins für alle: Nach Fernwärme (Daten bis 2025) öffneten Heizöl und
  // PV im Jahr 2025, obwohl es 2026 gab.
  yearByUtility: {},
  // v3.6.0 (F1030) — gewählte Abrechnungsperiode (Beginn) je Verbrauchsart
  periodByUtility: {},
  // v2.16.0 (Review FE-19) — Monatschart gemessen oder witterungsbereinigt, je Verbrauchsart
  chartMode: {},
  // v3.4.0 (N1021) — Liste der Ablesungen bzw. Zeiträume: Seite und Filter
  // gelten, solange Art, Zähler, Jahr und „Alle Jahre“ gleich bleiben
  // (Bearbeiten bleibt auf der Seite); jeder Aufruf der Ansicht beginnt auf
  // Seite 1 bei den neuesten Einträgen.
  list: { key: '', page: 1, flaggedOnly: false },
  listAllYears: false,
  // v3.9.0 (ablesung-pruefen) — Befund der Prüfung des gezeigten Zählers (readingCheckIndex)
  readingChecks: null,
  // v3.12.0 (M4) — gezeigte Sicht: overview, balance, months, readings (?view=)
  sight: 'overview',
  addressArgs: [null, null],
};

/** v3.12.0 (M4) — Die Sichten einer Verbrauchsart; „Überblick“ ist der Normalfall und steht nicht in der Adresse. */
const SIGHTS = ['overview', 'balance', 'months', 'readings'];

/** Seitengröße gemerkt je Liste (components/pager.js). */
const READINGS_PAGER = 'utility-readings';
const PERIODS_PAGER = 'utility-periods';

/**
 * v2.15.0 (Review FE-29) — Auswahl in der Adresse: `#/utility/gas?year=2025&meter=…`
 * lässt sich teilen, als Lesezeichen ablegen und übersteht Neuladen.
 * replaceState statt eines neuen Eintrags: Zurück führt zur vorigen Seite,
 * nicht durch jede angeklickte Jahreszahl.
 */
function syncAddress(u, latestYear = null, period = null) {
  const q = new URLSearchParams();
  const year = state.yearByUtility[u.key];
  // Das jüngste Jahr ist der Normalfall — ein Lesezeichen soll dann auch im
  // nächsten Jahr das jüngste zeigen, nicht das von heute
  // v3.6.0 (F1030) — im Abrechnungsjahr die Periode (?period=Beginn)
  if (period) { if (period.from !== period.latest) q.set('period', period.from); }
  else if (year && year !== latestYear) q.set('year', String(year));
  if (state.selectedMeterId && state.targets.length > 1) q.set('meter', state.selectedMeterId);
  if (state.sight !== 'overview') q.set('view', state.sight);
  const hash = `#/utility/${u.key}${q.toString() ? '?' + q : ''}`;
  if (window.location.hash !== hash) {
    try { history.replaceState(history.state, '', hash); } catch { /* egal */ }
  }
}

export async function render(container, params, ctx = {}) {
  const utilities = await getUtilities();
  const utilityKey = params[0];
  const utility = utilities.find(u => u.key === utilityKey);
  if (!utility) {
    container.innerHTML = `<div class="infobox infobox--fehler infobox--zeile">
      <div class="infobox__text">${t('utility.unknown', { key: escapeHtml(utilityKey) })}</div></div>`;
    return;
  }
  state.utility = utility;
  state.list = { key: '', page: 1, flaggedOnly: false };
  state.listAllYears = false;
  const wantSight = ctx.query?.get('view');
  state.sight = SIGHTS.includes(wantSight) ? wantSight : 'overview';
  container.setAttribute('data-utility', utility.key);

  container.innerHTML = `<div class="loading">${t('utility.loading')}</div>`;

  try {
    const [meters, groups] = await Promise.all([api.meters(utility.key), api.meterGroups(utility.key).catch(() => [])]);
    state.meters = meters;
    state.targets = groupTargets(meters, groups);   // v3.14.0 (Paket D3, W2-40)
    // v2.15.0 — Auswahl aus der Adresse (?meter=…&year=…) vor der gemerkten
    const wantMeter = ctx.query?.get('meter');
    if (wantMeter && state.targets.some(m => m.id === wantMeter)) state.selectedMeterId = wantMeter;
    if (!state.selectedMeterId || !state.targets.find(m => m.id === state.selectedMeterId)) {
      state.selectedMeterId = meters[0]?.id || null;
    }
    const wantYear = Number(ctx.query?.get('year'));
    if (Number.isInteger(wantYear) && wantYear > 1900 && wantYear < 3000) state.yearByUtility[utility.key] = wantYear;
    const wantPeriod = ctx.query?.get('period');   // v3.6.0 (F1030) — Beginn der Abrechnungsperiode
    if (/^\d{4}-\d{2}-\d{2}$/.test(wantPeriod || '')) state.periodByUtility[utility.key] = wantPeriod;
    await rerender(container);
    // v2.11.0 — Sprungziele des Erfassen-Blatts: ?add=delivery | level | reading
    const add = ctx.query?.get('add');
    // v3.12.0 (M4) — der Dialog steht über der Sicht, in der das Neue danach zu sehen ist
    if (add && !wantSight) { state.sight = add === 'level' ? 'overview' : 'readings'; showSightIfDrawn(container); }
    const target = { delivery: '#btn-new-delivery', level: '#btn-new-level', reading: '#btn-new-reading' }[add];
    if (target) {
      // Adresse ohne ?add=… — sonst öffnete Neuladen den Dialog erneut
      syncAddress(utility);
      container.querySelector(target)?.click();
    }
    // v3.9.0 (ablesung-pruefen) — „Korrigieren“ aus „Zu tun“: ?edit_reading=<id> öffnet den
    // Bearbeiten-Dialog dieser Ablesung (mit dem Befund und dem Stand, der passen würde)
    const editId = ctx.query?.get('edit_reading');
    if (editId) {
      if (!wantSight) { state.sight = 'readings'; showSightIfDrawn(container); }
      syncAddress(utility);
      const meter = state.meters.find(m => m.id === state.selectedMeterId);
      const rs = meter ? await api.readings(utility.key, meter.id).catch(() => []) : [];
      const reading = rs.find(x => x.id === editId);
      if (reading) openReadingModal(container, utility, meter, reading, rs);
    }
  } catch (e) {
    container.innerHTML = `<div class="infobox infobox--fehler infobox--zeile">
      <div class="infobox__text">${escapeHtml(e.message)}</div></div>`;
  }

  return () => {
    if (_chart) { _chart.destroy(); _chart = null; }
    if (_stockChart) { _stockChart.destroy(); _stockChart = null; }
    if (_balanceChart) { _balanceChart.destroy(); _balanceChart = null; }
    if (_pvChart) { _pvChart.destroy(); _pvChart = null; }
  };
}

async function rerender(container) {
  const u = state.utility;
  const my = ++rerenderSeq;

  if (!state.meters.length || !state.selectedMeterId) {
    container.innerHTML = `
      ${header(u)}
      <div class="empty">
        <div class="empty-icon" aria-hidden="true">${icon('saeulen', { size: 48 })}</div>
        <h2>${t('utility.noMeters.title')}</h2>
        <p>${t('utility.noMeters.text', { label: escapeHtml(u.label) })}</p>
        <button class="btn btn--primary" id="goto-meters">${t('utility.noMeters.cta')}</button>
        <!-- v3.14.0 (Onboarding O3) — jede leere Seite: Grund, ein Schritt, ein Hilfelink -->
        ${emptyHelpHtml('start')}
      </div>`;
    container.querySelector('#goto-meters')?.addEventListener('click', () => {
      location.hash = `#/household/meters?art=${u.key}`;
    });
    return;
  }

  // v3.14.0 (Paket D3, W2-40) — eine Gruppe gewählt: ihre Monatstabelle (renderGroup)
  const group = state.targets.find(x => x.is_group && x.id === state.selectedMeterId);
  if (group) return renderGroup(container, u, group, my);
  const meter = state.meters.find(m => m.id === state.selectedMeterId);

  let consumptionData, contractStatusData;
  try {
    [consumptionData, contractStatusData] = await Promise.all([
      api.meterConsumption(u.key, meter.id),
      api.contractStatus(u.key, meter.id),
    ]);
  } catch (e) {
    if (my !== rerenderSeq) return;
    container.innerHTML = `<div class="infobox infobox--fehler infobox--zeile">
      <div class="infobox__text">${escapeHtml(e.message)}</div></div>`;
    return;
  }
  if (my !== rerenderSeq) return;

  const monthly   = consumptionData.monthly   || [];
  const contracts = contractStatusData.contracts || [];
  // v3.1.0 (H6, #17) — rechnet der Zähler über einen Gruppenvertrag, zeigt die
  // Ansicht dessen Saldo (die Gruppe als Ganzes) und sagt es dazu
  let groupNote = '';
  const gcRef = contractStatusData.group_contract;
  if (gcRef?.contract_id) {
    const [gs, groups] = await Promise.all([
      api.contractStatus(u.key, gcRef.group_id).catch(() => null),
      api.meterGroups(u.key).catch(() => []),
    ]);
    const gc = (gs?.contracts || []).find(c => c.contract_id === gcRef.contract_id);
    if (gc) {
      contracts.push(gc);
      groupNote = `<p class="muted small">${escapeHtml(t('utility.groupContractNote', { name: groups.find(g => g.id === gcRef.group_id)?.name || gcRef.group_id }))}</p>`;
    }
  }
  const isDelivery = u.reading_kind === 'delivery';
  // v3.13.0 (Paket waermepumpe) — Strom der Wärmepumpe: rechnet „Erwartet bei Abrechnung“ noch ohne Wetter, sagt die
  // Karte warum (Server `heat_pump_weather`, an Feldern entschieden, nie am Text)
  const hpw = contractStatusData.heat_pump_weather;
  const hpWhy = hpw && !hpw.on ? ({ not_validated: 'notValidated', no_normal: 'noNormal', few_measured: 'fewMeasured', no_heating: 'noHeating', no_summer: 'noSummer' }[hpw.reason] || 'fewMeasured') : null;
  const hpNote = hpWhy ? `<p class="infobox infobox--info small" data-role="hp-weather-note">${escapeHtml(t('utility.heatPumpNoWeather.' + hpWhy))}</p>` : '';
  // v2.9.0 — Rechtshinweise (Sonderkündigungsrecht) nur im passenden Land;
  // die Schwelle „Ablesung überfällig" aus den Einstellungen (CALC-23)
  const settings = (await getSettings().catch(() => null)) || {};
  const country = settings.country || 'DE';
  const alertDays = Math.max(1, Number(settings.alert_days_since_reading) || 45);
  // v1.6.1 — Fix #14: Verbrauchs-Feldname utility-abhängig.
  // Wasser/m³-native Utilities tragen den Verbrauch im Feld `m3`,
  // kWh-Utilities im Feld `kwh`. Vorher las das KPI immer `m.kwh`
  // → Wasser-Dashboard zeigte 0.
  const consKey = u.consumption_unit === 'kWh' ? 'kwh' : 'm3';
  // P-PV-01 — PV-Einspeisung: der „Verbrauch" ist ein Ertrag, die
  // „Kosten" sind ein Vergütungs-Erlös. Labels, Farben und Vorzeichen-
  // Deutung kippen für accounting_kind = feed_in.
  const isFeedIn = u.accounting_kind === 'feed_in';
  // v2.10.0 (CALC-17) — Erzeugung emittiert nichts und kostet nichts: CO₂
  // als vermieden, keine Kostenkachel (bis v2.9 als Emission wie ein Verbrauch)
  const isGeneration = u.accounting_kind === 'generation';
  let readings = [], deliveries = [], stockHist = null, pvSummary = null, periods = [];
  state.readingChecks = null;
  // v3.1.0 (H3, B2) — Zähler mit Verbrauch je Zeitraum: Zeiträume statt Stände
  const isPeriod = !isDelivery && meter.capture === 'period';
  if (isPeriod) {
    periods = await api.periods(u.key, meter.id).catch(() => []);
  } else if (isDelivery) {
    [deliveries, stockHist] = await Promise.all([
      api.deliveries(u.key, meter.id).catch(() => []),
      api.stockHistory(u.key, meter.id).catch(() => null),
    ]);
  } else {
    // v2.16.0 (Review FE-17, FE-31) — PV-Seiten zeigen den Energiefluss aus der PV-Zusammenfassung
    // v3.9.0 (ablesung-pruefen) — dazu die Prüfung der Zwischenablesungen (Marken in der Liste)
    let checksData = null;
    [readings, pvSummary, checksData] = await Promise.all([
      api.readings(u.key, meter.id),
      isPv(u) ? api.pvSummary().catch(() => null) : null,
      api.readingChecks(u.key, meter.id).catch(() => null),
    ]);
    state.readingChecks = { meterId: meter.id, ...readingCheckIndex(checksData) };
  }
  if (my !== rerenderSeq) return;

  // ── Status banner: how many days since last reading ─────────────
  const sortedReadings = [...readings]
    .filter(r => !r.is_future)
    .sort((a, b) => b.date.localeCompare(a.date));
  const lastPeriod = isPeriod ? [...periods].sort((a, b) => b.to.localeCompare(a.to))[0] : null;
  const lastReading = isPeriod ? (lastPeriod ? { date: lastPeriod.to } : null) : (!isDelivery ? sortedReadings[0] : null);
  let statusBannerHtml = '';
  if (lastReading) {
    const today = new Date(todayIso());
    const lastDate = new Date(lastReading.date);
    const days = Math.floor((today - lastDate) / 86400000);
    // v2.9.0 (CALC-23) — die Einstellung wirkt: Alarm ab der Schwelle,
    // Hinweis ab zwei Dritteln (Standard 45 → ab 30 Tagen gelb, ab 46 rot;
    // bis v2.8 fest 30/60 und die Einstellung ohne Wirkung)
    let tone = 'erfolg';
    if (days > alertDays)                        tone = 'fehler';
    else if (days > Math.round(alertDays * 2 / 3)) tone = 'achtung';
    // v2.15.0 (Review FE-08) — Trend gegen dieselben Monate des Vorjahres,
    // nur volle Monate, bei Heizarten witterungsbereinigt. Bis v2.14 standen
    // die letzten drei gegen die drei davor: Heizsaison gegen Sommer ergab
    // bei Fernwärme +470 %, ein halber März bei Gas −48 %. Deshalb war der
    // Pfeil bei PV ganz abgeschaltet; gegen das Vorjahr gilt er auch dort
    // (mehr Sonnenstrom ist gut).
    let trendStr = '';
    const tr = yoyTrend(monthly, consKey, { months: 3, adjustedKey: u.hgt_relevant ? 'heat_adjusted' : null });
    if (tr && Math.abs(tr.pct) >= 0.5) {
      const span = tr.months.length > 1
        ? `${fmt.month(tr.months[0])} – ${fmt.month(tr.months[tr.months.length - 1])}` : fmt.month(tr.months[0]);
      const label = t(tr.adjusted ? 'utility.banner.trendYoYAdjusted' : 'utility.banner.trendYoY', { span });
      // v3.12.0 (M4) — dieselbe Form wie auf der Übersicht, der Bezug steht hier im Satz davor
      trendStr = ` · ${escapeHtml(label)} ${trendHtml(tr, { moreIsGood: moreIsBetter(u), decimals: 1, bare: true, noCheck: true })}`;
    }
    statusBannerHtml = `
      <div class="infobox infobox--${tone} infobox--zeile" data-role="reading-status">
        <div class="infobox__text">
          <strong>${isPeriod ? tp('utility.banner.lastPeriod', days, { days }) : tp('utility.banner.lastReading', days, { days })}</strong> · ${fmt.date(lastReading.date)}${trendStr}
        </div>
      </div>`;
  }

  // ── v2.6.0 — unplausible Stände (Backend: plausibleReadings) ─────
  // Bis v2.5.3 fielen sie still aus der Rechnung; jetzt stehen sie hier.
  const warnings = Array.isArray(consumptionData.warnings) ? consumptionData.warnings : [];
  const warnByReading = new Map(warnings.filter(w => w.reading_id).map(w => [w.reading_id, w]));
  // v3.15.0 (#111) — zwei Gruppen: was nicht zählt, und was zählt und geprüft werden sollte (swap_rounded)
  const warningsBannerHtml = readingWarningsHtml(warnings, (w) => warningText(w, u), u.key);

  // ── Years available ─────────────────────────────────────────────
  // v2.15.0 (Review UI-28) — auch aus Ablesungen und Lieferungen: Ein Stand
  // in einem Jahr ohne Monatswert (etwa ein vorgemerkter) war nicht erreichbar
  const yearOf = (d) => Number(String(d || '').slice(0, 4));
  const years = [...new Set([
    ...monthly.map(m => m.year),
    ...readings.map(r => yearOf(r.date)),
    ...deliveries.map(d => yearOf(d.date)),
    // v3.15.0 (Nachtrag, E60) — Zähler je Zeitraum: auch ein Jahr ganz ohne Zeitraum, in dem Abschläge aus dem Plan liegen
    ...(isPeriod ? planYears(consumptionData.plan_advances) : []),
  ].filter(y => Number.isInteger(y) && y > 1900))].sort((a, b) => a - b);
  // Vorgewählt ist das jüngste Jahr mit Monatswerten — ein vorgemerkter
  // Stand im nächsten Jahr soll nicht auf ein leeres Jahr führen
  const dataYears = monthly.map(m => m.year).filter(Number.isInteger);
  const latestYear = dataYears.length ? Math.max(...dataYears) : (years[years.length - 1] || new Date().getFullYear());
  if (!years.includes(state.yearByUtility[u.key])) state.yearByUtility[u.key] = latestYear;
  // v3.6.0 (F1030, #33) — Abrechnungsjahr: die Perioden und ihre Summen vom
  // Server (Rechnungen, sonst Stichtag); Kennzahlen, Tabelle, Diagramm und
  // Vorperiode folgen der gewählten Periode. Nur Arten mit Rechnungsprüfung.
  const billingOk = !isDelivery && !isPeriod && billingApplies(u, meter) && monthly.length > 0;
  const wantBilling = billingOk && periodMode() === 'billing';
  const bp = wantBilling ? await api.billingPeriods(u.key, meter.id).catch(() => null) : null;
  if (my !== rerenderSeq) return;
  const bList = periodsWithData(bp?.periods);
  const sel = wantBilling ? pickPeriod(bList, state.periodByUtility[u.key]) : null;
  const billing = !!sel;
  if (billing) state.periodByUtility[u.key] = sel.from;
  const prevSel = billing ? (bList[bList.indexOf(sel) - 1] || null) : null;
  const ref = billing ? refMonth(bList) : 1;
  const yr = billing ? Number(String(sel.as_of || sel.until).slice(0, 4)) : state.yearByUtility[u.key];
  const yrLabel = billing ? periodName(sel, fmt.date) : String(yr);
  const monthlyYear = billing ? periodRows(sel, monthly, consKey, ref) : monthly.filter(m => m.year === yr);
  // v2.16.0 (Review FE-19, FE-31) — das Vorjahr als Vergleich im Monatschart;
  // witterungsbereinigt nach dem Heizmodell (`heat_adjusted`), wo es Werte gibt
  // v3.15.0 (#92) — oder ein gewähltes Jahr bzw. eine gewählte Periode (monthCompare); eine Rechnung für den ersten
  // Aufbau, den Umschalter „Gemessen | Witterungsbereinigt“ und die Auswahl „Vergleich mit“. Im Abrechnungsjahr tragen
  // die Monate der Perioden seit v3.15.0 (#92) `heat_adjusted` vom Server (BillingPeriodService), bis v3.14 nicht
  const cmpArgs = { u, billing, bList, sel, prevSel, monthly, consKey, ref, yr, yrLabel, dataYears };
  const cmp = monthCompare(cmpArgs);
  const canAdjust = !!u.hgt_relevant && monthlyYear.some(m => m.heat_adjusted != null);
  const chartMode = canAdjust && state.chartMode[u.key] === 'adjusted' ? 'adjusted' : 'measured';
  const pvFlowRows = (pvSummary?.monthly || []).filter(m => m.year === yr
    && ((m.erzeugung_kwh ?? 0) > 0 || (m.einspeisung_kwh ?? 0) > 0));
  // Zähler mit weniger als zwei Ständen: noch keine Monatswerte
  const noValues = !isDelivery && monthly.length === 0;
  // v3.7.0 (GitHub #37, #39) — ein Hinweis, wenn Monatswerte des Zeitraums verteilt
  // statt gemessen sind (mit der Zahl der Ablesungen). Bei PV zusätzlich, wenn die
  // PV-Übersicht des Jahres auf verteilten Monaten einer anderen Reihe beruht.
  let interpText = noValues ? '' : interpolationNote({
    rows: monthlyYear, info: consumptionData.interpolation || null, year: billing ? null : yr,
    heat: !!u.hgt_relevant && !isDelivery, pv: isPv(u),
  });
  if (!interpText && isPv(u) && pvSummary?.interpolation) {
    const series = (await getUtilities().catch(() => [])).find(x => x.key === pvSummary.interpolation.utility)?.label || null;
    interpText = interpolationNote({ rows: (pvSummary.monthly || []).filter(m => m.year === yr), info: pvSummary.interpolation, pv: true, series });
    if (my !== rerenderSeq) return;
  }

  // v3.4.0 (N1021) — Ablesungen bzw. Zeiträume: Anzahl im Jahr und gesamt
  // („10 in 2026 · 43 gesamt“; bis v3.3 stand nur die Gesamtzahl über einer
  // Liste des Jahres), Jahreswahl in der Karte, „Alle Jahre“ blättert
  const listAll = isPeriod ? periods : readings;
  const inListYear = isPeriod
    ? (p) => yearOf(p.from) === yr || yearOf(p.to) === yr
    : (r) => yearOf(r.date) === yr;
  const listInYear = listAll.filter(inListYear);
  const listKey = `${u.key}|${meter.id}|${yr}|${state.listAllYears ? 'all' : ''}`;
  if (state.list.key !== listKey) state.list = { key: listKey, page: 1, flaggedOnly: false };

  // ── Compute year totals for KPIs ────────────────────────────────
  // v1.6.1 — Fix #14: nutze utility-spezifischen Feldnamen (consKey)
  // statt hartkodiertem `m.kwh`, sonst zeigt das Wasser-Dashboard 0.
  // v3.6.0 — im Abrechnungsjahr die Summen der Periode vom Server (Saldo mit
  // zusätzlichen Abschlagszahlungen), nicht die Summe gerundeter Teilmonate
  const sum = (k) => (billing ? Number(sel[k]) || 0 : monthlyYear.reduce((s, m) => s + (m[k] || 0), 0));
  // v3.9.0 (L7) — Kosten und Abschlag der gemessenen Tage am Rand der Ablesungen
  // (sonst stand ein voller Januarabschlag gegen vier Tage Kosten); gleich der Periode im Abrechnungsjahr
  const sumMeasured = (k, fallback) => monthlyYear.reduce((s, m) => s + (Number(m[k] !== undefined && m[k] !== null ? m[k] : m[fallback]) || 0), 0);
  // v3.9.0 (Skeptiker M9) — die Menge der Verträge (Rest nach Subzählern mit eigenem Vertrag),
  // damit Menge, Preis und Kosten zueinander passen; nur, wo die Rest-Abrechnung greift. Im
  // Abrechnungsjahr trägt die Periode beides: `measured_kwh` (Verbrauch) und `kwh` (Verträge)
  const periodBilled = billing && consKey === 'kwh' && sel?.measured_kwh != null && Math.abs(Number(sel.measured_kwh) - Number(sel.kwh)) > 0.5;
  const totUnit = periodBilled ? Number(sel.measured_kwh) : sum(consKey);
  // v3.14.0 (Paket A1) — nicht für Monate, die nur nach dem Wetter verteilt sind (`distributed_by`): Die Kachel sagt „Rest“
  // v3.15.0 (F1045) — ebenso Monate, deren Menge der Verträge nur nach der Mengenaufteilung abweicht (`billed_by`)
  const onlyDistributed = monthlyYear.every(m => m.billed_kwh == null || ((m.distributed_by || m.billed_by) && !m.rest_of));
  const billedYear = periodBilled ? Number(sel.kwh)
    : monthlyYear.some(m => m.billed_kwh != null) && !onlyDistributed
      ? monthlyYear.reduce((s, m) => s + (Number(m.billed_kwh != null ? m.billed_kwh : m[consKey]) || 0), 0) : null;
  const totCost = billing ? sum('cost') : sumMeasured('cost_measured', 'cost');
  const totDays = sum('days');
  const totCO2  = sum('co2_kg');
  const totM3   = sum('m3');
  const totAdv  = billing ? Number(sel.advances) || 0 : sumMeasured('advance_measured_eur', 'advance_eur');
  const yearBalance = billing ? Number(sel.balance) || 0 : totCost - totAdv;
  // v3.15.0 (E79) — ein abgeschlossenes Abrechnungsjahr ist ein Ergebnis, sonst der Stand im laufenden Zeitraum
  const yearBalanceView = balanceView(yearBalance, u, fmt.eur, billing && sel.complete && !sel.running ? 'result' : 'stand');
  // v3.7.0 (GitHub #33) — die Kachel „Kosten“ ohne Bonus, der Bonus als eigene
  // Zeile darunter; der Saldo rechnet ihn ein (wie die Rechnung), der Ø je
  // Monat nicht (lib/bonus.js). Nicht bei Einspeisung und Erzeugung.
  const withBonus = !isFeedIn && !isGeneration;
  const totBonus = withBonus ? (billing ? Number(sel.bonus) || 0 : bonusOf(monthlyYear)) : 0;
  const costShown = totCost + totBonus;
  const bonusText = withBonus ? bonusLineText(billing ? sel.bonus_items : bonusItemsOf(monthlyYear), totBonus) : '';
  // v3.15.0 (Nachtrag, E60) — Jahr ganz ohne Zeitraum, nur mit Abschlägen aus dem Plan: Verbrauch, Kosten und CO₂ sind
  // unbekannt („—“ statt 0), die Kachel „Abschläge“ zählt den Plan
  const planOnly = isPeriod && !billing && monthlyYear.length === 0 && planYears(consumptionData.plan_advances).includes(yr);
  const hasContract = monthlyYear.some(m => m.contract_id) || planOnly;
  // v3.9.0 (Skeptiker N8) — Art mit Verträgen, im Jahr kein Vertrag und keine Kosten
  const noContractCost = costWithoutContract({ u, hasContract, cost: costShown, billing, delivery: isDelivery });
  // v3.13.0 — ein Vertrag ohne Arbeitspreis: kein Kostenbetrag und kein Saldo, sondern „Preis fehlt“ mit Weg zum Vertrag
  const priceMissing = costPriceMissing({ u, rows: monthlyYear, billing: billing ? sel : null });
  // v3.14.0 (E22) — Teilmonate ohne Preis zählen mit (Kosten der Tage mit Preis): „Preis fehlt für n Tage“ unter dem Betrag
  const missingDays = priceMissing ? 0 : priceMissingDays({ u, rows: monthlyYear });
  // v3.4.0 (N1021) — der laufende Vertrag nach der Phase des Servers: Bei
  // überlappenden Verträgen ist der abgelöste ältere zwar noch „im Zeitraum“
  // (`is_current`), gilt aber nicht mehr
  const currentContract = contracts.find(c => c.phase === 'current' || c.phase === 'renewed')
    || contracts.find(c => c.is_current && !c.phase);
  // v2.8.0 — Die Kacheln summieren die Monatszeilen, also nur abgelesene
  // Monate. Liegt die letzte Ablesung im laufenden Jahr zurück, nennt die
  // Abschlagskachel ihren Stand — sonst stünde „Abschläge 2026: 390 €" neben
  // den 1.170 €, die die Saldo-Karte nach Kalender bis heute zählt.
  // v3.12.0 (Skeptiker M6) — die Kacheln reichen bis zur letzten Ablesung, auch einer geschätzten (`reading_until`)
  const measuredUntil = billing ? sel.as_of : (currentContract?.reading_until || currentContract?.measured_until || null);
  const partialYear = billing ? !!sel.as_of && sel.as_of < sel.until
    : !!measuredUntil && String(yr) === todayIso().slice(0, 4)
    && measuredUntil < todayIso() && measuredUntil.startsWith(String(yr));
  // v3.10.0 (#49, Discussion #42) — die Kachel nennt auch ihren Beginn: Kalenderjahr ab dem
  // 1. Januar (oder der ersten Ablesung danach), im Abrechnungsjahr der Periodenbeginn. Sie
  // endet wie „Aktueller Saldo“ der Saldo-Karte an der letzten Ablesung.
  const firstReading = sortedReadings.length ? sortedReadings[sortedReadings.length - 1].date : null;
  // v3.14.0 (Korrektur vor dem Release) — Zähler mit Verbrauch je Zeitraum im laufenden Jahr: Beginn und Abschläge der Karte
  const periodTile = periodAdvanceTile(currentContract, { isPeriod, billing, partialYear, until: measuredUntil });
  const tileFrom = periodTile ? periodTile.from : billing ? sel.from
    : (firstReading && firstReading > `${yr}-01-01` ? firstReading : `${yr}-01-01`);
  // v3.10.0 (Skeptiker N2) — dasselbe Datum wie die Karte: der Tag der Ablesung (`as_of` ist der letzte gezählte Tag davor)
  const tileUntil = billing && measuredUntil ? addDaysIso(measuredUntil, 1) : measuredUntil;
  // v3.10.0 (Skeptiker M2) — beginnt der Saldo der Karte (Stichtag, Vertragswechsel, Rechnung) erst innerhalb der
  // Kachel, rechnet sie über einen Zeitraum, den keine Abrechnung abrechnet: dann keine zweite Zeile „Saldo“,
  // sondern der Hinweis, ab wann die Karte zählt (nur im Kalenderjahr; das Abrechnungsjahr ist die Periode)
  const cardFrom = currentContract?.balance_from || currentContract?.start || null;
  const tileEnd = partialYear ? tileUntil : `${yr}-12-31`;
  const tileCrosses = !billing && !!cardFrom && cardFrom > tileFrom && cardFrom <= (tileEnd || '');
  // v3.15.0 (E33, B-07) — Abschläge der Monate ohne Zeitraum (frühere Jahre, Karte seit dem Vorjahr); dann kein Saldo in der Kachel
  const planTile = periodPlanAdvances(consumptionData.plan_advances, { isPeriod, billing, year: yr, cardTile: periodTile, partialYear, cardFrom, until: tileEnd });
  const tileAdvance = periodTile ? periodTile.advance : planTile ? Math.round((totAdv + planTile.advance) * 100) / 100 : totAdv;
  // v3.15.0 (E79, #122) — ohne Abschlag kein Saldo, wie Karte und KI (kpiNoAdvance)
  const noAdvanceTile = kpiNoAdvance(currentContract, { billing, sel, year: yr, today: todayIso(), tileAdvance, isFeedIn });
  // v3.10.0 (Skeptiker N4) — Monatsmittel über gemessene Monatsanteile, unter vier Wochen keins (lib/chart-data.js)
  const perMonthCost = perMonthAverage(monthlyYear, costShown);

  // ── Render whole page ───────────────────────────────────────────
  container.innerHTML = `
    ${header(u, meter)}
    ${sightsHtml({ u, isDelivery, isPeriod, noValues })}

    <div data-sicht="overview readings">
    ${statusBannerHtml}
    ${warningsBannerHtml}
    </div>

    <div data-sicht="overview">
    ${noValues ? `
    <!-- v2.13.0 (Review UI-27) — Leerzustand statt „0 kWh, 0,00 €" und eines
         leeren Diagramms: Monatswerte gibt es erst ab zwei Ständen -->
    <div class="card empty-card">
      <h2 class="card__title">${escapeHtml(t('utility.noData.title'))}</h2>
      <p>${escapeHtml(t(readings.length ? 'utility.noData.oneReading' : 'utility.noData.noReading'))}</p>
      <a class="btn btn--primary" href="#/zaehlerstaende?meter=${encodeURIComponent(meter.id)}">${escapeHtml(t('dashboard.todo.readingAction'))}</a>
    </div>` : ''}
    </div>

    <div data-sicht="overview months readings">
    ${noValues ? '' : billingOk ? `<div class="period-mode-bar">${periodModeHtml(wantBilling ? 'billing' : 'calendar')}</div>` : calendarOnlyNote(u.label)}
    ${noValues ? '' : billing ? periodPills(bList, sel, u.key) + periodMeta(sel, bp) : yearPills(years, yr, u.key)}
    ${wantBilling && !billing ? `<p class="muted small" data-role="period-none">${escapeHtml(t('billing.period.none'))}</p>` : ''}
    </div>

    <div data-sicht="overview">
    ${noValues ? '' : `<div class="kpi-grid">
      <div class="kpi">
        <div class="kpi__label">${isFeedIn ? t('utility.kpi.feedIn') : isGeneration ? t('utility.kpi.generation') : t('utility.kpi.consumption')} ${escapeHtml(yrLabel)}</div>
        <div class="kpi__value"${planOnly ? ' data-plan-only' : ''}>${planOnly ? '<span class="kpi__empty" aria-hidden="true">—</span>' : fmt.unitHtml(totUnit, u.consumption_unit, 0)}</div>
        ${billedYear != null ? `<div class="kpi__sub" data-role="kpi-billed">${escapeHtml(t('utility.kpi.billed', { value: fmt.unit(billedYear, u.consumption_unit, 0) }))}</div>` : ''}
        ${usesGasFactors(u) ? `<div class="kpi__sub">${fmt.unit(totM3, 'm³', 0)}</div>` : ''}
      </div>
      ${isGeneration ? '' : `
      <div class="kpi">
        <div class="kpi__label">${isFeedIn ? t('utility.kpi.revenue') : t('utility.kpi.cost')} ${escapeHtml(yrLabel)}${bonusText ? infoNote(t('utility.kpi.cost'), t('bonus.costNote')) : ''}</div>
        ${planOnly
          // v3.15.0 (Nachtrag, E60) — Jahr ohne Zeitraum: Kosten unbekannt
          ? `<div class="kpi__value" data-role="kpi-cost" data-plan-only><span class="kpi__empty" aria-hidden="true">—</span></div>`
          : priceMissing
          // v3.13.0 — ohne Arbeitspreis: „Preis fehlt“ statt eines Betrags aus Grundpreis oder 0,00 €
          ? `<div class="kpi__value" data-role="kpi-cost" data-price-missing>${escapeHtml(t('priceMissing.short'))}</div>
        <div class="kpi__sub"><a href="#/utility/${encodeURIComponent(u.key)}/contracts" data-role="price-missing-link">${escapeHtml(t('priceMissing.add'))}</a></div>`
          : noContractCost
          // v3.9.0 (Skeptiker N8) — ohne Vertrag keine Kosten: „kein Vertrag“ statt „0,00 €“
          ? `<div class="kpi__value" data-role="kpi-cost">${escapeHtml(t('utility.kpi.noContract'))}</div>
        <div class="kpi__sub"><a href="#/utility/${encodeURIComponent(u.key)}/contracts">${escapeHtml(t('utility.kpi.noContractHint'))}</a></div>`
          : `<div class="kpi__value ${isFeedIn ? 'ton-ok' : ''}" data-role="kpi-cost">${fmt.eur(costShown)}</div>
        ${perMonthCost != null ? `<div class="kpi__sub" data-role="kpi-per-month">${t('utility.kpi.perMonth', { value: fmt.eur(perMonthCost) })}</div>` : ''}
        ${missingDays > 0 ? `<div class="kpi__sub"><a href="#/utility/${encodeURIComponent(u.key)}/contracts" data-role="kpi-price-missing-days">${escapeHtml(tp('priceMissing.days', missingDays))}</a></div>` : ''}`}
        ${bonusText ? `<div class="kpi__sub kpi__bonus" data-role="kpi-bonus">${escapeHtml(bonusText)}</div>` : ''}
      </div>`}
      ${hasContract && !isFeedIn ? `
        <div class="kpi">
          <!-- v3.6.0 — im laufenden Jahr rechnen Kalender- und Abrechnungsjahr den
               angebrochenen Monat verschieden (ganz bzw. tagesgenau): ein Satz dazu -->
          <div class="kpi__label" data-role="kpi-advances-label">${partialYear ? escapeHtml(t('utility.kpi.advancesSpan', { from: fmt.date(tileFrom), date: fmt.date(tileUntil) })) : t('utility.kpi.advances', { year: yrLabel })}${billingOk && partialYear ? info('runningYear') : ''}</div>
          <div class="kpi__value" data-role="kpi-advances">${fmt.eur(tileAdvance)}</div>
          <!-- v2.13.0 (Review UI-18) — Kundensicht: „Guthaben 75,29 €" statt „−75,29 €" -->
          ${tileCrosses || periodTile /* v3.14.0 — mit den Abschlägen der Karte steht der Saldo nur auf der Karte (die Kosten daneben zählen nur Monate mit Zeitraum) */
            || planTile?.onCard /* v3.15.0 (E33, B-07) — ebenso, wenn die Karte im Vorjahr beginnt */
            ? `<div class="kpi__sub muted" data-role="kpi-balance-card">${escapeHtml(t('utility.kpi.balanceOnCard', { date: fmt.date(cardFrom) }))}</div>`
          // v3.15.0 (E33, B-07) — Abschläge von Monaten ohne Zeitraum, deren Kosten die Kachel nicht kennt: kein Saldo
          : planTile ? `<div class="kpi__sub muted" data-role="kpi-balance-months-missing">${escapeHtml(tp('utility.kpi.balanceMonthsMissing', planTile.months))}</div>`
          // v3.13.0 — ohne Arbeitspreis sind das nur Abschläge: kein Saldo
          : priceMissing ? `<div class="kpi__sub" data-role="kpi-balance" data-price-missing>${t(partialYear ? 'utility.kpi.balanceShort' : 'utility.kpi.yearBalance', { value: escapeHtml(t('priceMissing.short')) })}</div>`
          // v3.14.0 (Paket D4b, W2-31) — Tage ohne Arbeitspreis: der Saldo vorläufig, ohne „Nachzahlung“ oder „Guthaben“
          : missingDays > 0 ? `<div class="kpi__sub" data-role="kpi-balance" data-provisional>${t(partialYear ? 'utility.kpi.balanceShort' : 'utility.kpi.yearBalance', { value: escapeHtml(t('utility.balance.provisionalAmount', { value: fmt.eur(Math.abs(yearBalance)) })) })}</div>`
          // v3.15.0 (E79, #122) — ohne Abschlag kein Saldo: nicht „Saldo: … zu wenig gezahlt“ in Rot über die ganzen Kosten
          : noAdvanceTile ? `<div class="kpi__sub muted" data-role="kpi-balance-no-advance">${escapeHtml(t('utility.tiles.noAdvance'))}</div>`
          : `<div class="kpi__sub ${yearBalanceView?.credit ? 'positive' : (yearBalanceView?.credit === false ? 'negative' : '')}" data-role="kpi-balance" data-saldo-kind="${yearBalanceView.kind}">
            ${t(partialYear ? 'utility.kpi.balanceShort' : 'utility.kpi.yearBalance', { value: yearBalanceView.phrase })}${info('balance')}
          </div>`}
        </div>
      ` : ''}
      <div class="kpi">
        <div class="kpi__label">${t('utility.kpi.dailyAvg')}</div>
        <div class="kpi__value">${totDays ? fmt.unitHtml(totUnit / totDays, u.consumption_unit, 1) : '–'}</div>
        <div class="kpi__sub">${tp('utility.kpi.daysCount', totDays, { days: totDays })}</div>
      </div>
      ${isFeedIn || isGeneration ? `
      <div class="kpi" data-min-level="advanced">
        <div class="kpi__label">${t('utility.kpi.co2Avoided', { year: yrLabel })}${info('co2Avoided')}</div>
        <!-- v2.13.0 — „vermieden“ ohne Minus: das Wort trägt die Richtung (wie im Jahresbericht) -->
        <div class="kpi__value">${unitHtml(fmt.int(totCO2), 'kg')}</div>
        <div class="kpi__sub">${t('utility.kpi.co2AvoidedSub', { tons: fmt.num(totCO2 / 1000, 2) })}</div>
      </div>
      ` : `
      <div class="kpi" data-min-level="advanced">
        <div class="kpi__label">${t('utility.kpi.co2', { year: yrLabel })}</div>
        ${planOnly ? '<div class="kpi__value" data-plan-only><span class="kpi__empty" aria-hidden="true">—</span></div>' : `
        <div class="kpi__value">${unitHtml(fmt.int(totCO2), 'kg')}</div>
        <div class="kpi__sub">${t('utility.kpi.co2Sub', { tons: fmt.num(totCO2 / 1000, 2) })}</div>`}
      </div>`}
    </div>`}
    </div>

    <!-- v3.15.0 (a4, A5-03) — der Satz zur Rest-Abrechnung nur im Überblick: Unter „Saldo und Vertrag“ steht er in den
         Hinweisen der Karte (rest_of des Vertrags), und das Ergebnis rückt am Handy nach oben -->
    <div data-sicht="overview">
    ${noValues ? '' : restNoteHtml(mergeRestOf(monthlyYear.map(m => m.rest_of)), u.consumption_unit)}
    </div>
    <div data-sicht="overview balance">
    ${meter.parent_meter_id && contracts.some(c => !c.is_shadow) ? `<p class="infobox infobox--info small" data-role="sub-rest-note">${escapeHtml(subContractHint(meter, state.meters))}</p>` : ''}
    </div>
    <div data-sicht="balance">
    ${!isDelivery && currentContract ? groupNote + balanceCard(currentContract, u, country) + hpNote : ''}
    </div>
    <div data-sicht="overview">
    <section class="card" id="saldo-kurz" data-role="saldo-kurz" hidden></section>
    </div>

    <div data-sicht="balance">
    ${!isDelivery && u.has_contracts !== false ? `
    <div class="card">
      <div class="card__title">${icon('dokumente')} ${t('utility.cards.contracts')}
        <span class="card__title-action">
          <button class="btn btn--ghost btn--sm" id="btn-new-contract" title="${t('utility.cards.manageContractsTitle')}">${t('utility.cards.manageContracts')}</button>
        </span>
      </div>
      ${contractsTable(contracts, u)}
    </div>
    ` : ''}
    ${u.supports_bill_check ? billCheckLink(u, meter, settings, billing ? { sel, list: bList } : null) : ''}
    </div>

    <div data-sicht="overview">
    <!-- v3.15.0 (F1052, #100) — Balkonkraftwerk ohne Einspeisezähler: die Amortisation zuerst und in jeder Stufe -->
    ${noValues || u.key !== 'pv_erzeugung' || !pvSummary?.plug_in ? '' : `<div data-role="plug-in-payback">${plugInPaybackHtml(pvSummary)}</div>`}
    ${noValues ? '' : `<div class="card">
      <div class="card__title">${artIcon(u)} ${t(isFeedIn ? 'utility.cards.monthlyChartFeedIn' : isGeneration ? 'utility.cards.monthlyChartGeneration' : 'utility.cards.monthlyChart', { year: yrLabel })}
        ${canAdjust ? `<span class="card__title-action seg" data-min-level="advanced" role="group" aria-label="${escapeHtml(t('utility.chart.modeLabel'))}">
          <button type="button" class="seg__btn ${chartMode === 'measured' ? 'active' : ''}" data-chart-mode="measured" aria-pressed="${chartMode === 'measured'}">${escapeHtml(t('utility.chart.modeMeasured'))}</button>
          <button type="button" class="seg__btn ${chartMode === 'adjusted' ? 'active' : ''}" data-chart-mode="adjusted" aria-pressed="${chartMode === 'adjusted'}">${escapeHtml(t('utility.chart.modeAdjusted'))}</button>
        </span>${info('weatherAdjusted')}` : ''}
      </div>
      ${compareSelectHtml(cmp)}
      ${interpText ? `<p class="infobox infobox--info small" data-role="interpolation-note"><span aria-hidden="true">${MARK}</span> ${escapeHtml(interpText)}</p>` : ''}
      ${billing && sel.price_missing ? `<p class="infobox infobox--achtung small" data-role="period-price-missing">${escapeHtml(t('priceMissing.period'))}</p>` : ''}
      ${billing ? periodConflictHtml(sel, u) : ''}
      <div class="chart-wrap h300"><canvas id="month-chart"></canvas></div>
      <p class="fussnote" data-role="month-fussnote">${monthChartNote(monthlyYear, chartMode, noAdjustedName(cmp, chartMode, monthlyYear))}</p>
      <div data-role="month-chart-data"></div>
    </div>

    ${pvFlowRows.length ? `<div data-min-level="advanced">${pvFlowHtml(pvFlowRows, yr)}</div>` : ''}
    <!-- v3.7.0 — Speicher und Amortisation ab Erfahren (bis v3.6 Experte): Hat sich die Anlage gelohnt? ist eine Prüffrage -->
    ${u.key === 'pv_erzeugung' ? `<div data-role="pv-extras" data-min-level="advanced">${pvExtrasHtml(pvSummary, yr)}</div>` : ''}`}
    <div class="card" data-role="explainers" hidden></div>
    </div>

    <div data-sicht="months">
    ${noValues ? '' : `<div class="card" data-min-level="advanced">
      <div class="card__title">${icon('klemmbrett')} ${t('utility.cards.monthlyTable', { year: yrLabel })}</div>
      ${monthlyTable(monthlyYear, u, hasContract)}
    </div>`}
    <div data-min-level="expert">${dhwNote(monthly, yr)}</div>
    <div data-role="co2-cost" data-min-level="expert"></div>
    </div>

    ${isDelivery ? `
    <div data-sicht="overview"><div class="card">
      <div class="card__title">${artIcon(u)} ${t('utility.cards.stockTank')}
        ${stockHist && stockHist.capacity ? `<span class="card__title-action">
          <span class="muted" style="font-size:var(--fs-xs)">${stockTankSummary(stockHist, u)}</span>
        </span>` : ''}
      </div>
      ${stockTankBar(stockHist, u, settings.tank_warn_pct)}
      ${stockHist && stockHist.capacity ? `<div class="chart-wrap h220"><canvas id="stock-chart"></canvas></div><div data-role="stock-chart-data"></div>` : ''}
      ${tankNotes(stockHist, u)}
      ${tankLevelsBlock(meter, u)}
    </div></div>

    <div data-sicht="readings"><div class="card">
      <div class="card__title">${icon('lieferung')} ${t('utility.cards.deliveries')}
        <span class="card__title-action">
          <span class="muted" style="font-size:var(--fs-xs);margin-right:8px">${tp('utility.cards.deliveriesCount', deliveries.length)}</span>
          <button class="btn btn--sm" id="btn-new-delivery">${t('utility.action.newDelivery')}</button>
        </span>
      </div>
      ${deliveriesTable(deliveries, u)}
    </div></div>
    ` : isPeriod ? `
    <div data-sicht="readings"><div class="card" data-role="list-card">
      <div class="card__title">${t('utility.periods.title')}
        <span class="card__title-action">
          ${listYearSelect(years, yr)}
          <span class="muted list-count" data-role="list-count">${listCountText(listInYear.length, listAll.length, yr)}</span>
          <button class="btn btn--sm" id="btn-new-period">${t('utility.periods.add')}</button>
        </span>
      </div>
      <div data-role="list-body"></div>
    </div></div>
    ` : `
    <div data-sicht="readings"><div class="card" data-role="list-card">
      <div class="card__title">${icon('klemmbrett')} ${t('utility.cards.readings')}
        <span class="card__title-action">
          ${listYearSelect(years, yr)}
          <span class="muted list-count" data-role="list-count">${listCountText(listInYear.length, listAll.length, yr)}</span>
          <button class="btn btn--sm" id="btn-new-reading">${t('utility.action.newReading')}</button>
        </span>
      </div>
      ${billingOnlyNoteHtml(readings)}
      <div data-role="standing-slot"></div>
      <div data-role="list-body"></div>
    </div></div>
    `}
    <div data-sicht="overview">
    <!-- v3.7.0 — Ladestrom-Nachweis und Jahresarbeitszahl ab Erfahren (bis v3.6 Experte): nachweisen und prüfen;
         v3.15.0 (#104) — „Ladevorgänge aus evcc“ ist eine Anbindung: nach dem Schalter „Technik und Anbindungen“ -->
    ${u.key === 'strom' && meter.role === 'ev_charger' ? '<div data-role="evcc" data-tech></div><div data-role="ev-report" data-min-level="advanced"></div>' : ''}
    ${(u.key === 'strom' && meter.role === 'heat_pump') || (u.key === 'waerme' && meter.role === 'heat_pump_output') ? '<div data-role="heat-pump" data-min-level="advanced"></div>' : ''}
    </div>
  `;
  // v3.1.0 (H7, MKT-18) — Jahresarbeitszahl am Strom- und am Wärmezähler der Wärmepumpe
  if ((u.key === 'strom' && meter.role === 'heat_pump') || (u.key === 'waerme' && meter.role === 'heat_pump_output')) {
    api.heatPump(yr).then(r => {
      const el = container.querySelector('[data-role="heat-pump"]');
      const p = (r?.pumps || []).find(x => x.heat_meter_id === meter.id || (x.elec_meter_ids || []).includes(meter.id));
      if (el && my === rerenderSeq) el.innerHTML = heatPumpCardHtml(p, r?.reference, yr);
    }).catch(() => {});
  }
  // v3.1.0 (H6, MKT-14) — Wallbox: Ladestrom-Nachweis für den Dienstwagen
  if (u.key === 'strom' && meter.role === 'ev_charger') {
    loadEvReport(container, meter, new Date().getFullYear() - 1);
    loadEvcc(container, meter, yr, my);   // v3.2.0 (F1022)
  }
  // v3.1.0 (H4, CALC-27) — CO₂-Preis im Brennstoff (nur wo das Land ihn kennt)
  if (['gas', 'heizoel', 'fernwaerme', 'waerme'].includes(u.key)) {
    api.co2Costs(yr).then(c => {
      const row = c?.supported ? (c.rows || []).find(r => r.utility === u.key) : null;
      const el = container.querySelector('[data-role="co2-cost"]');
      if (!row || !el || my !== rerenderSeq) return;
      el.innerHTML = co2CostCard(row, c, yr);
    }).catch(() => {});
  }

  // v3.9.0 (#38) — unsicher, weil das Heizmodell schlecht passt: der Heizgrenze-Vorschlag mit Knopf
  // (Zähler, bei einem Gruppenvertrag die Gruppe)
  fillHeatLimitSlot(container.querySelector('[data-role="heat-limit-slot"]'), {
    utility: u.key, id: gcRef?.contract_id && currentContract?.contract_id === gcRef.contract_id ? gcRef.group_id : meter.id,
    context: 'balance', unit: u.consumption_unit, label: u.label, onChange: () => rerender(container),
  });

  fillSaldoShort(container);   // v3.12.0 (M4)
  wireFolds(container);   // v3.15.0 (a4) — Aufklapper der Saldo-Karte (Rechenweg und Hinweise), mehrfach ohne Folgen
  // v3.14.0 (#69, E11) — über der Liste der Ablesungen: Lücken mit stehenden Ständen aus Home Assistant, je mit Knopf
  if (!isDelivery && !isPeriod) fillStandingSlot(container.querySelector('[data-role="standing-slot"]'), { utility: u.key, meterId: meter.id, onChange: () => rerender(container) });
  // v3.13.0 (Paket vertrag) — Auszahlungen der Einspeisung an der Saldo-Karte
  if (isFeedIn) fillFeedInPayouts(container.querySelector('[data-role="feed-in-payouts"]'), { meterId: meter.id, onChange: () => rerender(container) });

  // v3.2.0 (F1020) — Schaubilder: Geld und Vertrag, Wetter, Energiefluss
  fillExplainers(container, { u, contract: isDelivery ? null : currentContract, monthly, yr, pvSummary, feedIn: isFeedIn, quality: consumptionData.anomaly_quality });

  // v3.12.0 (M4) — Chart.js misst die sichtbare Fläche: Jedes Diagramm wird gezeichnet, wenn seine Sicht
  // zum ersten Mal zu sehen ist (showSight); danach passt es sich selbst an (ResizeObserver, tests/sichten)
  const pvUtilities = pvFlowRows.length ? await getUtilities().catch(() => []) : [];
  if (my !== rerenderSeq) return;
  // v3.15.0 (#92) — Monatschart neu zeichnen nach der Wahl von Darstellung und Vergleich: dieselben Zeilen wie beim
  // ersten Aufbau (eine Rechnung für Aufbau, Umschalter und Auswahl)
  const redrawMonth = () => {
    const mode = canAdjust && state.chartMode[u.key] === 'adjusted' ? 'adjusted' : 'measured';
    const c = monthCompare(cmpArgs);
    drawMonthChart('month-chart', monthlyYear, u, yr, c.rows, mode, c.names);
    const note = container.querySelector('[data-role="month-fussnote"]');
    if (note) note.innerHTML = monthChartNote(monthlyYear, mode, noAdjustedName(c, mode, monthlyYear));
  };
  sightDraws = {
    overview: [() => {
      if (!noValues) redrawMonth();
      if (isDelivery) drawStockChart('stock-chart', stockHist, u, yr);
      if (pvFlowRows.length) drawPvFlowChart('pv-flow-chart', pvFlowRows, yr, pvUtilities);
    }],
    balance: [() => { if (!isDelivery && currentContract) drawBalanceChart('balance-chart', currentContract, u); }],
  };
  state.addressArgs = [latestYear, billing ? { from: sel.from, latest: bList[bList.length - 1].from } : null];
  if (!sightAvailable(state.sight, { u, isDelivery, noValues })) state.sight = 'overview';
  showSight(container, state.sight);
  container.querySelectorAll('[data-sicht-btn]').forEach(b => b.addEventListener('click', () => {
    showSight(container, b.dataset.sichtBtn);
    syncAddress(u, ...state.addressArgs);
  }));

  // Wire up events
  wireEvents(container, u, meter, readings, contracts, deliveries, monthly, periods, redrawMonth);
  // v3.15.0 (#92) — „Vergleich mit“: merken (je Verbrauchsart, Kalender- oder Abrechnungsjahr), nur das Diagramm neu
  container.querySelector('[data-role="compare-year"]')?.addEventListener('change', (ev) => {
    storeCompare(u.key, billing ? 'billing' : 'calendar', billing ? (ev.target.value || null) : (Number(ev.target.value) || null));
    redrawMonth();
  });
  if (!isDelivery) {
    wireList(container, { u, meter, isPeriod, rows: state.listAllYears ? listAll : listInYear, total: listAll.length,
      yr, readings, periods, warnByReading });
  }
  if (isDelivery) wireTankLevels(container, u, meter);
  // v3.6.0 (Paket abrechnung) — Kalenderjahr: „Rechnung prüfen“ wie die Seite selbst
  if (u.supports_bill_check && !billing && !isPeriod) fillBillCheckLink(container, u, meter, settings, my);
  // v3.6.0 (F1030) — Umschalter und Periodenwahl
  wirePeriodMode(container);
  container.querySelectorAll('.period-pills .pill').forEach(p => p.addEventListener('click', () => {
    state.periodByUtility[u.key] = p.getAttribute('data-period');
    rerender(container);
  }));
  syncAddress(u, ...state.addressArgs);
}

/** Gibt es diese Sicht für diese Art und Stufe? Monate ab Erfahren (bis v3.11: die Karte), Saldo nur mit Verträgen. */
function sightAvailable(name, { u, isDelivery, noValues }) {
  if (name === 'balance') return !isDelivery && u.has_contracts !== false;
  if (name === 'months') return !noValues && atLeast('advanced');
  return true;
}

/** v3.12.0 (M4) — Untermenü der Verbrauchsart: dieselbe Form wie Reiter, Filter und Jahre. */
function sightsHtml({ u, isDelivery, isPeriod, noValues }) {
  const label = (s) => t(s === 'readings' ? (isDelivery ? 'utility.sight.deliveries' : isPeriod ? 'utility.sight.periods' : 'utility.sight.readings') : `utility.sight.${s}`);
  return `<div class="seg sichten" role="group" aria-label="${escapeHtml(t('utility.sight.label'))}" data-role="sights">
    ${SIGHTS.filter(s => (s === 'months' ? !noValues : sightAvailable(s, { u, isDelivery, noValues }))).map(s => `<button type="button" class="seg__btn" data-sicht-btn="${s}" aria-pressed="false"${s === 'months' ? ' data-min-level="advanced"' : ''}>${escapeHtml(label(s))}</button>`).join('')}
  </div>`;
}

/**
 * v3.12.0 (M4) — Saldo kurz im Überblick: Saldo bis zur letzten Ablesung und was bei der Abrechnung zu erwarten ist,
 * mit Weg zum Rechenweg. Die Werte stehen in der Saldo-Karte, hier nur ihr Abbild: So kann keine zweite Rechnung entstehen.
 */
function fillSaldoShort(container) {
  const box = container.querySelector('[data-role="saldo-kurz"]');
  const cur = container.querySelector('[data-role="balance-current"]');
  if (!box || !cur) return;
  const verdict = container.querySelector('.balance-verdict');
  const text = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
  const label = container.querySelector('[data-role="balance-current-label"]')?.cloneNode(true);
  label?.querySelectorAll('button').forEach(b => b.remove());
  const word = text(cur.nextElementSibling);
  const curTon = cur.classList.contains('balance-col__value--credit') ? 'ton-ok' : cur.classList.contains('balance-col__value--due') ? 'ton-info' : '';
  // v3.15.0 (E79) — Prognose und Stand: ruhig statt Rot
  const verdictTon = verdict?.classList.contains('refund') ? 'ton-ok' : verdict?.classList.contains('surcharge') ? 'ton-info' : '';
  const value = verdict?.querySelector('.balance-verdict__value');
  // v3.13.0 — Vertrag ohne Arbeitspreis: kein Saldo und kein „zurück“, sondern „Preis fehlt“ mit Weg zum Vertrag
  if (cur.hasAttribute('data-price-missing')) {
    box.innerHTML = `<h2 class="card__title">${icon('waage')} ${escapeHtml(text(label))}</h2>
    <div class="saldo-kurz" data-role="saldo-kurz-price-missing">
      <div><strong class="saldo-kurz__wert">${escapeHtml(t('priceMissing.short'))}</strong><small>${escapeHtml(t('priceMissing.contract'))}</small></div>
      <a class="btn btn--ghost btn--sm" href="#/utility/${encodeURIComponent(state.utility?.key || '')}/contracts">${escapeHtml(t('priceMissing.add'))}</a>
    </div>`;
    box.hidden = false;
    return;
  }
  box.innerHTML = `<h2 class="card__title">${icon('waage')} ${escapeHtml(text(label))}</h2>
    <div class="saldo-kurz">
      <div data-role="saldo-kurz-current"><strong class="saldo-kurz__wert ${curTon}">${escapeHtml(text(cur))}</strong><small>${escapeHtml(word)}</small></div>
      ${verdict ? `<div data-role="saldo-kurz-expected"><strong class="saldo-kurz__wert ${verdictTon}">${value?.innerHTML || ''} ${escapeHtml(text(verdict.querySelector('.balance-verdict__verdict')))}</strong><small>${escapeHtml(text(verdict.querySelector('.balance-verdict__date')))}</small></div>` : ''}
      <button type="button" class="btn btn--ghost btn--sm" data-sicht-goto="balance">${escapeHtml(t('utility.saldoShort.more'))}</button>
    </div>`;
  box.hidden = false;
  box.querySelector('[data-sicht-goto]').addEventListener('click', () => {
    showSight(container, 'balance');
    syncAddress(state.utility, ...state.addressArgs);
    container.querySelector('[data-sicht-btn="balance"]')?.focus();
  });
}

function showSightIfDrawn(container) {
  if (container.querySelector('[data-sicht]')) showSight(container, state.sight);
}

/** Noch nicht gezeichnete Diagramme je Sicht, vom letzten rerender. */
let sightDraws = {};

/** Eine Sicht zeigen und erst dann zeichnen: Chart.js braucht sichtbare Fläche. */
function showSight(container, name) {
  state.sight = name;
  container.querySelectorAll('[data-sicht]').forEach(el => { el.hidden = !el.dataset.sicht.split(' ').includes(name); });
  container.querySelectorAll('[data-sicht-btn]').forEach(b => {
    const on = b.dataset.sichtBtn === name;
    b.classList.toggle('active', on);
    b.setAttribute('aria-pressed', String(on));
  });
  // v3.15.0 (Feinschliff F1) — am Handy die gewählte Sicht in den Streifen rollen (nach dem Zeichnen auch der Router)
  const strip = container.querySelector('.sichten');
  if (strip) wireTabStrips(strip);
  (sightDraws[name] || []).splice(0).forEach(fn => fn());
}

/** v3.6.0 (F1030) — Wahl der Abrechnungsperiode (Name vom Server, sonst die Daten). */
function periodPills(list, sel, utilityKey) {
  return `<div class="year-pills period-pills" role="group" aria-label="${escapeHtml(t('billing.period.pills'))}">
    ${list.map(p => {
      const on = p.from === sel.from;
      return `<button type="button" class="pill ${on ? 'active ' + utilityKey : ''}" data-period="${escapeHtml(p.from)}" aria-pressed="${on}">${escapeHtml(periodName(p, fmt.date))}${p.running ? ' ·' : ''}</button>`;
    }).join('')}
  </div>`;
}

/** v3.6.0 (F1030) — Zeitraum, Grundlage und Stand der gewählten Periode; Vorschlag, wenn der Stichtag nicht zur Rechnung passt. */
function periodMeta(sel, bp) {
  const parts = [t(sel.source === 'bill' ? 'billing.period.fromBill' : 'billing.period.fromAnchor', { from: fmt.date(sel.from), until: fmt.date(sel.until) })];
  // v3.9.0 (Skeptiker N12) — der Tag der Ablesung (as_of ist der letzte gezählte Tag davor)
  if (sel.as_of && sel.as_of < sel.until) parts.push(t('billing.period.asOfReading', { date: fmt.date(addDaysIso(sel.as_of, 1)) }));
  // v3.6.0 — ohne Schlussrechnung endet die Periode am Lieferantenwechsel
  if (sel.ends_at_switch) parts.push(t('billing.period.switch'));
  if (sel.running) parts.push(t('billing.period.running'));
  else if (!sel.complete) parts.push(t('billing.period.partial'));
  const lastBill = [...(bp?.periods || [])].reverse().find(p => p.source === 'bill');
  // v3.7.0 (#33) — ohne Rechnung kommt der Vorschlag aus den Vertragsbeginnen (v3.9.0: lib/billing-period.js)
  const text = bp ? anchorHintText({ ...bp, last_bill_until: lastBill?.until ?? null }) : null;
  const hint = text ? `<p class="muted small" data-role="anchor-hint" data-source="${escapeHtml(bp.suggested_anchor_source || 'bill')}">${escapeHtml(text)}</p>` : '';
  return `<p class="muted small period-meta" data-role="period-meta">${escapeHtml(parts.join(' · '))}</p>${hint}`;
}

/**
 * v3.2.0 (F1020) — Schaubilder einer Verbrauchsart in jeder Stufe: Sie
 * erklären, was die Karten darüber in Zahlen sagen.
 */
function fillExplainers(container, { u, contract, monthly, yr, pvSummary, feedIn, quality = null }) {
  const box = container.querySelector('[data-role="explainers"]');
  if (!box) return;
  const parts = [];
  if (contract && !feedIn) {
    parts.push(moneyHtml(contract, { color: u.color }));
    parts.push(timelineHtml(contract, todayIso()));
  }
  if (u.hgt_relevant) parts.push(weatherHtml(monthly, { quality }));   // v3.7.0 (Nachlauf) — Gütesperre
  // v3.4.0 (F1026) — die ganze Antwort: Jahr und Monat umschaltbar, Start im
  // gewählten Jahr (sonst das jüngste)
  if (isPv(u) && pvSummary) parts.push(energyHtml(pvSummary, { year: yr }));
  const html = parts.filter(Boolean);
  if (!html.length) return;
  // v3.15.0 (a4, E49) — die Schaubilder sind Erklärungen: ein Abschnitt zum Aufklappen, beim ersten Aufruf zu, gemerkt
  // je Gerät (wie die Hilfe 3.14). Sie laufen an, sobald sie aufgeklappt im Bild sind (playExplainers).
  box.innerHTML = foldHtml({ id: 'utility-explainers', level: 2, flat: true, key: 'et.fold.utility-explainers',
    title: t('dashboard.explainers.title'), role: 'explainers', body: `<div class="explainer-grid">${html.map(x => `<div>${x}</div>`).join('')}</div>` });
  box.hidden = false;
  playExplainers(box);
}

// ── F1012: Rechnungsprüfung — seit v2.11.0 eine eigene Seite (views/bill-check.js)
// v3.1.0 (H5) — für jede Art mit Rechnungsprüfung (Strom, Wasser, Fernwärme, Gas)
// v3.4.0 (N1021) — mit der letzten abgeschlossenen Abrechnungsperiode nach dem
// Stichtag der Art (wie die Seite selbst, wenn sie ohne Zeitraum öffnet). Bis
// v3.3 nahm der Verweis das angezeigte, meist laufende Jahr — eine Lücke bis
// zum 31.12. mit „keine Ablesung“.
// v3.6.0 (Paket abrechnung) — im Abrechnungsjahr die gewählte Periode, wenn sie
// abgeschlossen ist, sonst die jüngste abgeschlossene (wie die Seite selbst,
// periodToCheck). Im Kalenderjahr zuerst nach dem Stichtag; die Perioden des
// Servers kommen nach (fillBillCheckLink) — beide Wege bleiben gleich, auch
// wenn der Versorger in einem anderen Rhythmus abrechnet.
function billCheckLink(u, meter, settings = {}, billing = null) {
  const anchor = settings[`billing_cycle_anchor_${u.key}`];
  const period = billing?.sel?.complete && !billing.sel.running
    ? { from: billing.sel.from, until: billing.sel.until }
    : billing ? periodToCheck(billing.list, anchor, todayIso()) : lastClosedPeriod(anchor, todayIso());
  return `
    <div class="card card--link" data-min-level="advanced" data-role="bill-check-link">
      <div class="card__title">${t('nav.billCheck')}</div>
      <p class="muted">${u.key === 'gas' ? t('utility.billCheck.hint') : t('utility.billCheck.hintGeneric')}</p>
      <a class="btn btn--ghost btn--sm" href="${billCheckHref(u, meter, period)}">${escapeHtml(billCheckLabel(period))}</a>
    </div>`;
}

function billCheckHref(u, meter, period) {
  return `#/bill-check?utility=${encodeURIComponent(u.key)}&meter=${encodeURIComponent(meter.id)}&from=${period.from}&until=${period.until}`;
}

function billCheckLabel(period) {
  const year = calendarYearOf(period);
  return year != null ? t('utility.billCheck.open', { year })
    : t('utility.billCheck.openPeriod', { from: fmt.date(period.from), to: fmt.date(period.until) });
}

/** v3.6.0 (Paket abrechnung) — Kalenderjahr: der Verweis mit den Perioden des Servers (wie bill-check.js). */
function fillBillCheckLink(container, u, meter, settings, my) {
  api.meterBillingPeriods(u.key, meter.id).then(bp => {
    const a = container.querySelector('[data-role="bill-check-link"] a');
    if (!a || my !== rerenderSeq) return;
    const period = periodToCheck(bp?.periods, settings[`billing_cycle_anchor_${u.key}`], todayIso());
    a.setAttribute('href', billCheckHref(u, meter, period));
    a.textContent = billCheckLabel(period);
  }).catch(() => { /* der Verweis nach dem Stichtag bleibt */ });
}

/**
 * v3.14.0 (Paket D3, W2-40) — eine Gruppe auf der Seite der Verbrauchsart: gewählt wie ein Zähler (Auswahl im Kopf,
 * `?meter=<Gruppe>` in der Adresse), gezeigt nur die Monatszeilen der Gruppe aus `…/meters/{Gruppe}/consumption` (Summe der
 * Mitglieder, ConsumptionService::computeForGroup) als Monatstabelle mit „unvollständig, ohne …“ und der Legende. Keine
 * eigene Rechnung. Ablesungen, Verträge, Saldo, Kacheln und Diagramm stehen bei den Zählern; Sichten und Abrechnungsjahr
 * gibt es hier nicht (Kalenderjahr).
 */
async function renderGroup(container, u, group, my) {
  for (const c of [_chart, _stockChart, _balanceChart, _pvChart]) { try { c?.destroy(); } catch { /* egal */ } }
  _chart = _stockChart = _balanceChart = _pvChart = null;
  sightDraws = {};
  state.sight = 'overview';
  let data;
  try {
    data = await api.meterConsumption(u.key, group.id);
  } catch (e) {
    if (my !== rerenderSeq) return;
    container.innerHTML = `<div class="infobox infobox--fehler infobox--zeile">
      <div class="infobox__text">${escapeHtml(e.message)}</div></div>`;
    return;
  }
  if (my !== rerenderSeq) return;
  const monthly = data.monthly || [];
  const years = [...new Set(monthly.map(m => m.year).filter(Number.isInteger))].sort((a, b) => a - b);
  const latestYear = years.length ? years[years.length - 1] : null;
  if (!years.includes(state.yearByUtility[u.key])) state.yearByUtility[u.key] = latestYear;
  const yr = state.yearByUtility[u.key];
  const rows = monthly.filter(m => m.year === yr);
  const names = new Map(state.meters.map(m => [m.id, m.name]));
  const members = state.meters.filter(m => m.meter_group_id === group.id).map(m => m.name);
  container.innerHTML = `
    ${header(u, group)}
    <div class="infobox infobox--info infobox--zeile" data-role="group-note">
      <div class="infobox__text">${escapeHtml(t('utility.groupView.note', { name: group.name, names: members.join(', ') }))}</div>
    </div>
    ${monthly.length ? `${yearPills(years, yr, u.key)}
    <div class="card" data-role="group-months">
      <div class="card__title">${icon('klemmbrett')} ${t('utility.cards.monthlyTable', { year: String(yr) })}</div>
      ${monthlyTable(rows, u, rows.some(m => m.contract_id), names)}
    </div>` : `
    <div class="card empty-card" data-role="group-empty">
      <h2 class="card__title">${escapeHtml(t('utility.noData.title'))}</h2>
      <p>${escapeHtml(t('utility.groupView.empty'))}</p>
    </div>`}`;
  container.querySelector('#meter-select')?.addEventListener('change', (e) => {
    state.selectedMeterId = e.target.value;
    rerender(container);
  });
  container.querySelectorAll('.year-pills .pill').forEach(p => p.addEventListener('click', () => {
    state.yearByUtility[u.key] = Number(p.getAttribute('data-year'));
    rerender(container);
  }));
  syncAddress(u, latestYear);
}

function header(u, meter = null) {
  // v3.14.0 (Paket D3, W2-40) — Gruppen stehen vor ihrem ersten Zähler („Gruppe: …“ wie in Prognose und Tarifvergleich)
  const meterSelectorHtml = state.targets.length > 1 ? `
    <select class="select" id="meter-select" style="width:auto" aria-label="${t('utility.header.selectMeter')}">
      ${state.targets.map(m => `<option value="${escapeHtml(m.id)}" ${m.id === state.selectedMeterId ? 'selected' : ''}>${escapeHtml(m.is_group ? t('tariff.groupOption', { name: m.name }) : m.name)}</option>`).join('')}
    </select>` : (meter ? `<span class="muted" style="font-size:var(--fs-xs);align-self:center">${escapeHtml(meter.name)}</span>` : '');

  return `
    <div class="view-header">
      <div>
        <h1 class="view-header__title">${artIcon(u, { size: 24 })} ${escapeHtml(u.label)}</h1>
        <div class="view-header__subtitle">${t(u.reading_kind === 'delivery' ? 'utility.subtitleDelivery' : feedInKind(u) ? 'utility.subtitleFeedIn' : generationKind(u) ? 'utility.subtitleGeneration' : 'utility.subtitle')}</div>
      </div>
      <div class="view-header__actions">
        ${meterSelectorHtml}
        <a class="btn btn--ghost btn--sm" href="#/household/meters?art=${u.key}" title="${t('utility.header.metersTitle')}">${icon('zahnrad')} ${t('utility.header.meters')}</a>
        ${meter?.is_group ? '' : u.reading_kind === 'delivery'   // v3.14.0 (Paket D3) — eine Gruppe hat keine eigenen Stände
          // v2.5.3 — Heizöl/Pellets werden über Lieferungen erfasst. Der Knopf
          // „+ Ablesung" legte hier unsichtbare, wirkungslose Datensätze an.
          ? `<button class="btn btn--primary btn--sm" id="header-new-delivery">${t('utility.action.newDelivery')}</button>`
          : `<button class="btn btn--primary btn--sm" id="header-new-reading">${t('utility.action.newReading')}</button>`}
      </div>
    </div>
  `;
}

function yearPills(years, current, utilityKey) {
  if (!years.length) return '';
  // v2.15.0 — aria-pressed: die aktive Pille war nur an der Farbe erkennbar
  return `<div class="year-pills" role="group" aria-label="${escapeHtml(t('utility.yearPills'))}">
    ${years.map(y =>
      `<button type="button" class="pill ${y === current ? 'active ' + utilityKey : ''}" data-year="${y}" aria-pressed="${y === current}">${y}</button>`
    ).join('')}
  </div>`;
}

// v3.7.0 (wirklichkeit-2) — dieselben Sätze wie im Jahresbericht
// (ReportAdviceService::uncertainBalance): Spanne des Saldos zur Abrechnung,
// Grund, Spanne des Abschlags. Positiver Saldo = Nachzahlung.
function uncertainBalanceText(unc, date) {
  const word = (v) => Math.abs(v) < 1 ? t('balanceUncertain.even')
    : t(v > 0 ? 'balanceUncertain.due' : 'balanceUncertain.credit', { amount: t('report.fmt.approx', { amount: fmt.eur0(Math.abs(v)) }) });
  const parts = (unc.reasons || []).map(r => r === 'factor_clamped'
    // v3.9.0 (L3) — in Worten statt „Faktor 9,81, gerechnet mit 1,50“
    ? ((unc.factor_raw ?? 0) >= (unc.factor ?? 0)
      ? t('balanceUncertain.why.factor_clamped', { raw: fmt.num(unc.factor_raw ?? 0, 1), used: fmt.num(unc.factor ?? 0, 1) })
      : t('balanceUncertain.why.factorLow', { raw: fmt.pct(unc.factor_raw ?? 0, 0), used: fmt.pct(unc.factor ?? 0, 0) }))
    : r === 'few_measured' ? t('balanceUncertain.why.few_measured')   // v3.7.0 (Schritt 3, N3)
      : r === 'group_readings_differ' ? t('balanceUncertain.why.group_readings_differ', { earliest: fmt.date(unc.group_readings?.earliest), latest: fmt.date(unc.group_readings?.latest) })   // v3.12.0 (Nachprüfung A3)
      : t('balanceUncertain.why.poor_fit', { pct: fmt.pct(unc.fit_ratio ?? 0, 0) }));
  const why = parts.length > 2 ? t('balanceUncertain.why.three', { a: parts[0], b: parts[1], c: parts[2] })
    : parts.length > 1 ? t('balanceUncertain.why.both', { a: parts[0], b: parts[1] }) : (parts[0] ?? '');
  const [lo, hi] = balanceRangeEnds(unc.projected_range || [0, 0]);   // v3.9.0 — zwei Guthaben vom kleineren zum größeren
  const text = t('balanceUncertain.range', { date, low: word(lo), high: word(hi), why });
  const s = unc.suggested_range;
  return Array.isArray(s) ? `${text} ${t('balanceUncertain.advance', { low: fmt.eur0(s[0]), high: fmt.eur0(s[1]) })}` : text;
}


/**
 * v3.15.0 (E79, #122) — Kachel „Abschläge“ ohne Abschlag: Läuft im Jahr der Kachel (Kalenderjahr heute bzw. das laufende
 * Abrechnungsjahr) der Vertrag ohne Abschlag (`advance_missing` vom Server, dieselbe Regel wie Karte, Übersicht und KI) und
 * zählt die Kachel keinen Abschlag, gibt es keinen Saldo: Die Kachel sagt „kein Abschlag eingetragen“ statt „Saldo: … zu wenig
 * gezahlt“ in Rot über die ganzen Kosten. Nie bei der Einspeisung. Exportiert für tests/abschlaege.test.mjs.
 * @param {object|null|undefined} contract  laufender Vertrag (Zeile des Vertragsstatus)
 * @returns {boolean}
 */
export function kpiNoAdvance(contract, { billing, sel, year, today, tileAdvance, isFeedIn }) {
  if (isFeedIn || !contract?.advance_missing || Math.abs(Number(tileAdvance) || 0) >= 0.005) return false;
  return billing ? !!sel?.running : String(year) === String(today).slice(0, 4);
}

/**
 * v3.14.0 (Korrektur vor dem Release) — Kachel „Abschläge … bis …“ eines Zählers mit Verbrauch je Zeitraum: Monatszeilen gibt es
 * nur für Monate mit Zeitraum, die Kachel zählte die Monate davor und Lücken zwischen Zeiträumen ohne Abschlag. Im laufenden
 * Jahr nennt sie darum Beginn und Abschläge der Saldo-Karte (`balance_measured`: alle Abschläge vom Beginn des Saldos bis zum Tag
 * nach dem letzten Zeitraum), wenn die Karte in diesem Jahr beginnt und am selben Tag endet; den Saldo nennt dann nur die Karte.
 * Null sonst: Kachel wie bisher (Zähler mit Ständen, frühere Jahre, Abrechnungsjahr, Karte seit einem früheren Jahr).
 * Exportiert für tests/abschlaege.test.mjs.
 * @param {object|null|undefined} contract  laufender Vertrag (Zeile des Vertragsstatus)
 * @param {{isPeriod: boolean, billing: boolean, partialYear: boolean, until: ?string}} o  `until` = Ende der Kachel
 * @returns {{from: string, advance: number}|null}
 */
export function periodAdvanceTile(contract, { isPeriod, billing, partialYear, until }) {
  const m = isPeriod && !billing && partialYear ? contract?.balance_measured : null;
  if (!m || !m.from || !until || m.until !== until || !Number.isFinite(Number(m.advance))) return null;
  // nur, wenn die Karte im Jahr der Kachel beginnt: Zähler je Zeitraum haben kein Abrechnungsjahr, ihre Karte kann über den
  // Jahreswechsel reichen (Saldo ab Vertragsbeginn), dann zählte sie Abschläge des Vorjahrs mit
  if (String(m.from).slice(0, 4) !== String(until).slice(0, 4)) return null;
  return { from: String(m.from), advance: Number(m.advance) };
}

/**
 * v3.15.0 (E33, B-07) — Kachel „Abschläge“ eines Zählers mit Verbrauch je Zeitraum in den übrigen Fällen (frühere Jahre, Karte
 * seit dem Vorjahr): Die Abschläge der Monate ohne Zeitraum zwischen zwei Zeiträumen kommen vom Server (`plan_advances`, nach dem
 * Plan der Verträge wie „Rechnung prüfen“) und zählen in ihrem Jahr mit. Bis v3.14 zählte die Kachel dort nur Monate mit Zeitraum.
 * Kosten kennt die Kachel für diese Monate nicht: Dann steht statt des Saldos ein Satz, beginnt die Karte im Vorjahr der Hinweis auf
 * die Karte (`onCard`), sonst „Für n Monate fehlt der Verbrauch“. Null ohne solche Monate im Jahr, bei Zählern mit Ständen, im
 * Abrechnungsjahr und wenn die Kachel schon die Abschläge der Karte nennt (periodAdvanceTile, `cardTile`).
 * Exportiert für tests/abschlaege.test.mjs.
 * @param {Array<{ym: string, advance_eur: number}>|undefined} plan  `plan_advances` aus GET …/meters/{id}/consumption
 * v3.15.0 (Nachtrag, E60) — der Server zählt bis heute (auch nach dem letzten Zeitraum); endet die Kachel im laufenden Jahr
 * vorher (`until`, Tag nach dem letzten Zeitraum), zählen nur Monate, die vor diesem Tag beginnen, wie ihre Beschriftung sagt.
 * @param {{isPeriod: boolean, billing: boolean, year: number|string, cardTile: ?object, partialYear: boolean, cardFrom: ?string, until?: ?string}} o
 * @returns {{advance: number, months: number, onCard: boolean}|null}
 */
export function periodPlanAdvances(plan, { isPeriod, billing, year, cardTile, partialYear, cardFrom, until = null }) {
  if (!isPeriod || billing || cardTile || !Array.isArray(plan)) return null;
  const end = partialYear && until ? String(until) : null;
  const rows = plan.filter(p => String(p?.ym ?? '').slice(0, 4) === String(year) && Number.isFinite(Number(p?.advance_eur))
    && (end === null || `${p.ym}-01` < end));
  if (!rows.length) return null;
  const advance = Math.round(rows.reduce((s, p) => s + Number(p.advance_eur), 0) * 100) / 100;
  // die Karte zählt seit dem Vorjahr: Sie rechnet den Saldo samt dieser Monate (geschätzt), die Kachel verweist auf sie
  const onCard = !!partialYear && !!cardFrom && String(cardFrom).slice(0, 4) < String(year);
  return { advance, months: rows.length, onCard };
}

/**
 * v3.15.0 (Nachtrag, E60) — Jahre mit Abschlägen aus dem Plan (`plan_advances`): Sie bekommen einen Jahresknopf, auch ganz ohne
 * Zeitraum. Exportiert für tests/abschlaege.test.mjs.
 * @param {Array<{ym: string}>|undefined} plan
 * @returns {number[]}
 */
export function planYears(plan) {
  return Array.isArray(plan) ? [...new Set(plan.map(p => Number(String(p?.ym ?? '').slice(0, 4))).filter(y => Number.isInteger(y) && y > 1900))] : [];
}

// ── Saldo-Karte aktueller Vertrag ───────────────────────────────────
// v3.11.0 (Nachprüfung) — exportiert für tests/rights.test.mjs (Hinweise zu Verlängerung und Kündigungstag)
export function balanceCard(c, u, country = 'DE') {
  // P-PV-01 — feed_in (PV-Einspeisung): „Saldo" ist ein Vergütungs-Erlös.
  // Verdict-Farben und Saldo-Vorzeichen-Deutung kippen: positiver Saldo
  // ist gut (grün), nicht warnend (rot).
  const isFeedIn = u.accounting_kind === 'feed_in';
  // v3.10.0 (#49, Discussion #42) — „Aktueller Saldo“ bis zur letzten Ablesung, nur Gemessenes
  // (`balance_measured`); die Schätzung bis heute steht als Zusatzzeile darunter. Ältere Server
  // und Zeiträume ohne Ablesung: wie bisher bis heute mit Schätzung
  // v3.10.0 (Wirklichkeitsabgleich) — rechnet eine Abrechnung mehrere Verträge ab, erwartet die
  // Karte ihre Summe (`settle_balance`); Spanne und Band wandern mit (expectedBalance)
  // v3.14.0 (Paket D4b, W2-31) — Tage ohne Arbeitspreis im Saldo (balanceMissingDays): Der Betrag bleibt als vorläufiger Saldo,
  // ohne „Nachzahlung“ oder „Guthaben“, ohne Spanne und Band in Worten und ohne Rat zum Abschlag, daneben „Preis fehlt für n Tage“
  const missingDays = balanceMissingDays(c, u);
  const provisional = missingDays > 0;
  const exp0 = expectedBalance(c);
  const exp = provisional && exp0 ? { ...exp0, unc: null, band: null } : exp0;
  const provRough = provisional && !!(exp0?.unc || exp0?.band);   // dann der erwartete Betrag auf den Euro
  // v3.10.0 (Skeptiker H3) — dann auch gemessen und bis heute über alle Verträge dieser Abrechnung
  // (`settle_measured`, `settle_today`); ohne gemessenen Tag heißt die Spalte „Saldo heute (geschätzt)“
  const settledSum = !isFeedIn && !!exp?.settled && 'settle_measured' in c;
  const meas0 = settledSum ? c.settle_measured : c.balance_measured;
  const meas = !isFeedIn && meas0 && meas0.until ? meas0 : null;
  const today = settledSum && c.settle_today ? c.settle_today : { balance: c.current_balance, energy_estimated: c.estimated_cost_to_date,
    base: c.base_to_date, bonus: c.bonus_to_date, advance: c.advance_paid, special_net: c.special_payment_net };
  // v3.13.0 (Paket vertrag) — Einspeisung mit erfassten Auszahlungen: erhalten und offen im Abrechnungsjahr
  // (offen = erwartet − erhalten, gerechnet vom Server); ohne Auszahlung wie bisher der Anspruch
  const po = isFeedIn && c.payouts && Number(c.payouts.count) > 0 ? c.payouts : null;
  // v3.15.0 (#128, E99) — Einspeisung mit Abschlagsplan des Netzbetreibers (`feed_in_plan` vom Server): Saldo und Erwartung
  // sind Vergütung minus Abschläge, die Karte spricht über den Abschlag („Abschlag zu niedrig/zu hoch“)
  const feedPlan = isFeedIn && !!c.feed_in_plan;
  // v3.15.0 (#128, L-SK3) — ohne Wettermodell reicht die Vergütung nur bis zur letzten Ablesung (`feed_in_window.until`), die
  // Zahlungen bis heute: Dann nennt die Karte beide Tage („Vergütung bis …“, „Noch offen bis …“, „Bereits ausgezahlt bis heute“).
  // Fallen beide zusammen, fehlt das Feld, und die Karte bleibt, wie sie ist.
  const feedWin = feedPlan && c.feed_in_window?.until ? c.feed_in_window : null;
  const feedWinTxt = feedWin ? fmt.date(feedWin.until) : '';
  const cur = po ? po.open : meas ? meas.balance : today.balance;
  const estimatedOnly = !isFeedIn && !meas && c.cost_to_date != null;
  // v3.13.0 — zu wenig Ablesungen für eine Erwartung (nur der Anfangsstand eines neuen Vertrags): kein Betrag zur
  // Abrechnung, kein Vorschlag, und ohne gemessenen Tag auch kein „Saldo heute“ aus einem Verbrauch von null
  const tooFew = !isFeedIn && !!c.projection_missing;
  // v3.15.1 (#136) — Einspeisung mit Abschlagsplan, im Abrechnungsjahr noch weniger Tage gemessen als offen
  // (`feed_in_outlook_missing` vom Server): keine Erwartung und kein Urteil, „Noch offen“ bleibt. Nicht `tooFew`: Dort fehlt auch der Stand
  const noOutlook = isFeedIn && !!c.feed_in_outlook_missing;
  const proj = po && po.open_at_settle != null ? po.open_at_settle : exp ? exp.value : c.projected_end_balance;
  // N1007 — verdict ist jetzt ein stabiler Key (surcharge|refund|payout|reclaim|balanced).
  // Logik (Farbe/Pfeil) auf dem Key, Anzeige lokalisiert über t('utility.verdict.<key>').
  // v3.12.0 (Sichtung S1) — der Schlüssel folgt dem Vorzeichen, neutral nur bei genau 0 (`verdict` des Servers: Toleranz 5 €)
  const verdict = verdictKey(proj, u);
  // v3.15.0 (#128, E99 F3) — Einspeisung mit Plan: „Abschlag zu niedrig“ (es kommt etwas nach) bzw. „Abschlag zu hoch“ (der
  // Netzbetreiber fordert zurück); ausgeglichen wie bei Strom „Abschlag passt“. Ohne Plan wie bisher „Vergütung kommt dazu“
  const planWord = feedPlan && (verdict === 'payout' || verdict === 'reclaim') ? t('utility.feedInPlan.verdict.' + verdict) : '';
  // v3.15.0 (E79) — die Klassen bleiben (Haken); die Karte zeigt eine Prognose, Farben und Wörter (utility.verdict) sprechen
  // über den Abschlag, ruhig statt Rot (components.css .balance-tiles)
  const verdictCls = { refund: 'refund', payout: 'refund', surcharge: 'surcharge', reclaim: 'surcharge', balanced: 'balanced' }[verdict] || 'balanced';
  const arrow = { refund: '↓', payout: '↓', surcharge: '↑', reclaim: '↑', balanced: '→' }[verdict] || '→';
  // v3.15.0 (E79) — die Karte zeigt den laufenden Vertrag: Stand bis heute und Prognose zur Abrechnung, kein Ergebnis
  const curView = balanceView(cur, u, fmt.eur, 'stand');
  // v3.9.0 (V1, L1) — der Abrechnungstag ist der letzte Tag des Zeitraums (`settle_on`);
  // „Vertragsende“ nur, wenn er das gepflegte Ende ist, sonst die nächste Abrechnung
  const settle = c.settle_on || c.effective_end;
  const dateLabel = !isFeedIn && !c.is_open_ended && !c.renewed && settle === c.end
    ? t('utility.balance.dateEnd', { date: fmt.date(settle) })
    : t('utility.balance.dateNext', { date: fmt.date(settle) });

  const tariffParts = [];
  const isWater = u.key === 'wasser';
  if (c.current_working_price_ct != null) tariffParts.push(isWater
    ? t('utility.balance.unitWorkingWater', { value: fmt.num(c.current_working_price_ct, 4) })
    : t('utility.balance.unitWorking', { value: fmt.num(c.current_working_price_ct, 4) }));
  if (c.current_base_price_eur   != null) tariffParts.push(t('utility.balance.unitBase', { value: fmt.num(c.current_base_price_eur, 2) }));
  // v3.9.0 (F1034) — Abschlag mit Rhythmus („165,00 € alle 2 Monate“), monatlich wie bisher
  if (c.current_advance_amount   != null) tariffParts.push(t('utility.balance.unitAdvance', { value: advanceAmountText(c.current_advance_amount, c.current_advance_every_months) }));
  const tariffText = tariffParts.length ? tariffParts.join(' · ') : t('utility.balance.noTariff');

  const consumedSub = isWater
    ? tp('utility.balance.consumedMonthsWater', c.months_actual, { months: c.months_actual, m3: fmt.num(c.actual_m3 || 0, 1) })
    : tp('utility.balance.consumedMonths', c.months_actual, { months: c.months_actual, kwh: fmt.int(c.actual_kwh) });
  // v2.8.0 (CALC-02) — Kosten bis heute: gemessen bis zur letzten Ablesung,
  // danach geschätzt (Wetter, Saison). Ältere Server liefern nur actual_cost.
  const costToDate = meas ? meas.cost : settledSum && c.settle_today ? c.settle_today.cost : (c.cost_to_date ?? c.actual_cost);
  const estimated = !meas && !settledSum && (c.estimated_cost_to_date || 0) > 0.005 && c.measured_until;
  const measuredSub = estimated
    // v3.9.0 (auswertung, Nachtrag) — die Einheit aus der SSOT (Wasser m³, bis v3.8 „(0 kWh)“)
    // v3.9.0 (Skeptiker M14) — Wasser: der Satz nennt neben dem geschätzten Verbrauch die Grundpreise bis heute
    ? t(isWater && c.base_to_date > 0 ? 'utility.balance.measuredThenEstimatedBase' : 'utility.balance.measuredThenEstimated', { date: fmt.date(c.measured_until), value: fmt.eur(c.estimated_cost_to_date),
      base: fmt.eur(c.base_to_date),
      amount: u.consumption_unit === 'kWh' ? fmt.unit(c.actual_kwh, u.consumption_unit, 0) : fmt.unit(c.actual_m3 || 0, u.consumption_unit, 1) })
    // v3.10.0 (H3) — die Summe über die Verträge dieser Abrechnung: Monate und Menge des einen Vertrags passen nicht
    : settledSum ? t('utility.balance.measuredAllContracts') : consumedSub;
  // Die Teile der Summe (energy/base/bonus_to_date) — ältere Server liefern
  // nur die gemessenen Monate
  const hasParts = c.energy_cost_to_date != null && c.base_to_date != null;
  // UI-36 — Abschlagsvorschlag, wenn er sich spürbar vom heutigen unterscheidet
  const suggestHtml = !isFeedIn && !provisional && c.suggested_advance != null && c.current_advance_amount != null
      && c.suggested_advance > 0 && Math.abs(proj) > 5
      && Math.abs(c.suggested_advance - c.current_advance_amount) >= 5
    // v3.9.0 (Skeptiker H1) — Beträge im Rhythmus des Plans (je Rate, „alle 2 Monate“)
    ? `<p class="balance-suggest">${t('utility.balance.suggestAdvance', { suggested: advanceAmountText(c.suggested_advance, c.current_advance_every_months),
        current: advanceAmountText(c.current_advance_amount, c.current_advance_every_months) })}</p>`
    // v3.9.0 (L12) — kurz vor der Abrechnung kein Nachholbetrag: den Rest gleicht
    // die Abrechnung aus, danach gilt der laufende Bedarf
    // v3.10.0 (#38) — beide Vorzeichen: bei einem Guthaben „nicht senken“ statt „nicht erhöhen“
    : !isFeedIn && !provisional && c.suggestion_withheld === 'short' && Math.abs(proj) > 5
    ? `<p class="balance-suggest" data-role="balance-short">${escapeHtml((proj < 0
        ? tp('utility.balance.suggestShortCredit', c.months_left, { count: c.months_left, date: fmt.date(settle) })
        : tp('utility.balance.suggestShort', c.months_left, { count: c.months_left, date: fmt.date(settle) }))
        + (c.advance_ongoing != null && c.current_advance_amount != null
        && Math.abs(c.advance_ongoing - c.current_advance_amount) >= 5
        ? ' ' + (Number(c.current_advance_every_months) > 1
          // v3.9.0 (Skeptiker H1) — je Rate wie der Plan, nicht „im Monat“
          ? tp('utility.balance.suggestOngoingEvery', Number(c.current_advance_every_months), { count: Number(c.current_advance_every_months),
              amount: fmt.eur0(c.advance_ongoing), current: fmt.eur(c.current_advance_amount) })
          : t('utility.balance.suggestOngoing', { amount: fmt.eur0(c.advance_ongoing), current: fmt.eur(c.current_advance_amount) })) : ''))}</p>`
    : '';
  // v3.7.0 (wirklichkeit-2) — unsichere Schätzung (Kalibrierfaktor klemmt,
  // Heizmodell schlecht): Spanne und Grund statt eines Vorschlags; der Server
  // liefert dann keinen `suggested_advance`
  const unc = !isFeedIn ? (exp?.unc ?? null) : null;
  // v3.9.0 (Skeptiker M6) — sichere Schätzung mit Breite (Wetter der kommenden Tage, Modell)
  const band = !isFeedIn && !unc ? (exp?.band ?? null) : null;
  const uncertainHtml = unc
    ? `<p class="balance-suggest" data-role="balance-uncertain">${escapeHtml(uncertainBalanceText(unc, fmt.date(settle)))}</p>`
    : '';
  // v2.9.0 (CALC-10, CALC-11) — weiterlaufender Vertrag, verpasste Frist,
  // angekündigte Preiserhöhung
  const notes = [];
  // v3.6.0 (Paket abrechnung) — Saldo erst nach der letzten gebuchten Rechnung;
  // v3.9.0 (V1) — sonst ab dem Beginn der laufenden Abrechnungsperiode (Stichtag)
  if (c.balance_from && c.start && c.balance_from > c.start) {
    notes.push(c.billing_period && c.billing_period.source !== 'bill'
      ? t('utility.balance.sincePeriod', { date: fmt.date(c.balance_from), until: fmt.date(settle) })
      : t('utility.balance.sinceBill', { date: fmt.date(c.balance_from) }));
  }
  // v3.11.0 (Skeptiker H3) — ohne „zu den letzten Preisen“ und ohne „höchstens einen Monat“; Fernwärme nach
  // § 32 AVBFernwärmeV mit Ende der Verlängerung und Kündigungstag (`renewal_term`)
  // v3.11.0 (Nachprüfung NP4) — mit Folgevertrag gilt dieser, kein Ende einer Verlängerung; Grundversorgung mit
  // zwei Wochen Frist (§ 20 StromGVV/GasGVV, Prüfbericht 26) statt „steht im Vertrag“
  if (c.renewed) {
    const succ = c.successor && c.successor.start ? c.successor : null;
    notes.push(succ
      ? t('utility.balance.renewedSuccessor', { date: fmt.date(c.end), start: fmt.date(succ.start) })
      : c.notice_basis === 'renewal_term' && c.switch_date && c.cancel_by
        ? t('utility.balance.renewedHeat', { date: fmt.date(c.end), until: fmt.date(addDaysIso(c.switch_date, -1)), cancel: fmt.date(c.cancel_by) })
        : c.notice_basis === 'basic_supply' && c.switch_date
          ? t('utility.balance.renewedBasic', { date: fmt.date(c.end), gvv: u.key === 'gas' ? 'GasGVV' : 'StromGVV', earliest: fmt.date(addDaysIso(c.switch_date, -1)) })
          : t('utility.balance.renewed', { date: fmt.date(c.end) }));
  }
  // v3.10.0 (Wirklichkeitsabgleich) — dieselbe Abrechnung rechnet weitere Verträge ab (Tarifwechsel
  // beim selben Versorger): „Erwartet bei Abrechnung“ zählt sie mit, hier stehen Zeitraum und Saldo
  if (!isFeedIn && exp?.settled && Array.isArray(c.settle_parts)) {
    for (const p of c.settle_parts.filter(x => x.contract_id !== c.contract_id)) {
      const v = balanceView(p.balance, u, (p.uncertain || Number(p.estimated_share) > 0.5) ? (n) => `≈ ${fmt.eur0(n)}` : fmt.eur, 'outlook');   // v3.15.0 (E79) — Teil der erwarteten Abrechnung: Prognose
      // v3.10.0 (Skeptiker H3) — unsicher: die Spanne; überwiegend geschätzt: „≈“ auf den Euro
      const rough = p.uncertain || Number(p.estimated_share) > 0.5;
      // v3.12.0 (Sichtung S1) — auch im Satz in der Farbe des Vorzeichens
      // v3.14.0 (Paket D4b) — vorläufig: der Betrag ohne Wort (auf den Euro, wenn unsicher oder überwiegend geschätzt)
      const balance = provisional ? escapeHtml((rough ? fmt.eur0 : fmt.eur)(Math.abs(Number(p.balance) || 0)))
        : p.uncertain && Array.isArray(p.range) ? uncertainRangeHtml({ projected_range: p.range })
        : !v ? '–' : v.credit !== null && rough ? `<span class="${v.cls}" data-saldo="${v.credit ? 'credit' : 'due'}" data-saldo-kind="outlook">${escapeHtml(v.phrase)}</span>` : balanceHtml(p.balance, u, fmt.eur, 'outlook');
      notes.push({ html: tHtml('utility.balance.settleWith', { from: fmt.date(p.from), until: fmt.date(p.until) }, { balance }) });
    }
  }
  // v3.7.0 (wirklichkeit-2) — ohne Arbeitspreis: dieselbe Aussage wie im Abrechnungsjahr
  if (c.price_missing) notes.push(t('priceMissing.contract'));
  // v3.15.0 (#128, E99 F1b) — Auszahlungen in den Monaten des Abschlagsplans (`payouts.in_plan` vom Server): Sie bleiben in der
  // Liste, zählen aber nicht noch einmal. Der Fall der Antwort auf #126 (bis 3.15 jeden Abschlag einzeln eintragen)
  const inPlan = isFeedIn ? Number(c.payouts?.in_plan) || 0 : 0;
  if (inPlan > 0) notes.push({ html: `<span data-role="payouts-in-plan">${escapeHtml(tp('utility.feedInPlan.payoutsInPlan', inPlan, { count: inPlan }))}</span>` });
  // v3.13.0 — noch kein Verbrauch gemessen: warum kein Betrag zur Abrechnung dasteht
  if (tooFew) notes.push({ html: t('utility.balance.tooFewReadingsNote') });
  if (noOutlook) notes.push({ html: `<span data-role="feed-in-no-outlook">${t('utility.feedInPlan.noOutlookNote')}</span>` });   // v3.15.1 (#136)
  // v3.9.0 (F1032, #40) — Rest-Abrechnung: wie der Vertrag rechnet (gemessen − Subzähler)
  if (c.rest_of) notes.push(restNoteText(c.rest_of, u.consumption_unit));
  // v3.11.0 (Nachprüfung NP3) — Fernwärme ohne eingetragene Frist: verlängert sich nach § 32 AVBFernwärmeV, bis wann
  // und der nächste Kündigungstag (`renewal_term`)
  if (c.cancel_missed) notes.push(c.renewal_term
    ? t('utility.balance.cancelMissedHeat', { date: fmt.date(c.cancel_by), end: fmt.date(c.end), until: fmt.date(c.renewal_term.until), cancel: fmt.date(c.renewal_term.cancel_by) })
    : t('utility.balance.cancelMissed', { date: fmt.date(c.cancel_by), end: fmt.date(c.end) }));
  if (c.price_increase) {
    const pi = c.price_increase;
    const what = [];
    if (pi.working_price_ct) what.push(t('utility.balance.piWorking', { from: fmt.num(pi.working_price_ct[0], 2), to: fmt.num(pi.working_price_ct[1], 2) }));
    if (pi.base_price_eur) what.push(t('utility.balance.piBase', { from: fmt.num(pi.base_price_eur[0], 2), to: fmt.num(pi.base_price_eur[1], 2) }));
    // v3.11.0 (F1035, Paket vertrag, B1/B3/B4) — der Rechtshinweis nach Verbrauchs- und Versorgungsart aus dem
    // Vertragsstatus (`notes`: Sondervertrag, Grundversorgung, unbekannt, Stufenpreis, reine Steueränderung,
    // Fernwärme); bis v3.10 nannte jede Erhöhung § 41 Abs. 5 EnWG, auch bei Fernwärme
    const legal = country === 'DE' ? (pi.notes || []).map(k => t('rights.priceNote.' + k, pi.note_params || {})) : [];
    notes.push([t('utility.balance.priceIncrease', { date: fmt.date(pi.from), what: what.join(', ') }), ...legal].join(' '));
  }
  const notesHtml = notes.map(n => `<p class="infobox infobox--neutral balance-note">${n?.html ?? escapeHtml(n)}</p>`).join('');

  // Breakdown row: for water we want three component pills, for gas/strom the
  // simple verbrauch+grundpreis+bonus line.
  const breakdownHtml = isWater && c.components && !meas   // v3.10.0 — die Sparten zählen bis heute, der Wert bis zur Ablesung
    ? renderWaterBreakdown(c.components, c.actual_bonus_total)
    : (() => {
        const parts = [];
        // v3.10.0 (#49) — die Teile des gemessenen Saldos
        const energy = meas ? meas.energy_cost : hasParts ? c.energy_cost_to_date : c.actual_kwh_cost;
        const base   = meas ? meas.base : hasParts ? c.base_to_date : c.actual_base_total;
        const bonus  = meas ? meas.bonus : hasParts ? c.bonus_to_date : c.actual_bonus_total;
        if (energy != null) parts.push(t('utility.balance.breakdownConsumption', { value: fmt.eur(energy) }));
        if (base > 0)       parts.push(t('utility.balance.breakdownBase', { value: fmt.eur(base) }));
        if (bonus > 0)      parts.push(t('utility.balance.breakdownBonus', { value: fmt.eur(bonus) }));
        return parts.length > 1 ? `<div class="balance-col__breakdown">${parts.join(' ')}</div>` : '';
      })();

  // F1003 — Sonderzahlungen unter dem Abschlag ausweisen (nur wenn welche
  // erfasst sind). Vorzeichen-Konvention: Rückzahlung erhöht den Saldo
  // (Überzahlung wird ausgeglichen), Nach-/Abschlagszahlung senkt ihn.
  const spCount = c.special_payments_count || 0;
  const spParts = [];
  if ((c.special_refund_total || 0) > 0)    spParts.push(t('utility.balance.specialRefund', { value: fmt.eur(c.special_refund_total) }));
  if ((c.special_surcharge_total || 0) > 0) spParts.push(t('utility.balance.specialSurcharge', { value: fmt.eur(c.special_surcharge_total) }));
  if ((c.special_advance_total || 0) > 0)   spParts.push(t('utility.balance.specialAdvance', { value: fmt.eur(c.special_advance_total) }));
  const specialHtml = spCount > 0
    ? `<div class="balance-col__breakdown">${spParts.join(' ')}</div>`
    : '';

  // v3.10.0 (#49) — Beginn und Ende des gemessenen Saldos; die Schätzung bis heute als Zusatzzeile
  const untilTxt = meas ? fmt.date(meas.until) : '';
  const spanHtml = meas
    ? `<p class="muted small" data-role="balance-span">${escapeHtml(t('utility.balance.measuredSpan', { from: fmt.date(meas.from), until: untilTxt }))}</p>` : '';
  // v3.10.0 (Skeptiker M3) — die Zusatzzeile rechnet vom gemessenen Saldo zum Stand heute vor: geschätzter
  // Verbrauch und Grundpreis seit der Ablesung, dagegen die Abschläge (und Sonderzahlungen) seither
  // v3.14.0 (Paket Z, W2-12) — Lücken zwischen Zeiträumen, die der Saldo schätzt (`estimated_gaps`, nur dieser Vertrag): ein
  // eigener Satz nennt sie, die Zeile „Seit …“ zählt sie nicht mit. Gemessener Saldo + Zeile „Seit …“ + Lücken = Saldo heute;
  // mit einer Lücke steht die Zeile darum auch, wenn das Gemessene bis heute reicht.
  // v3.14.0 (Paket D4b, W2-43) — zeigt die Karte die Summe einer Abrechnung über mehrere Verträge (`settle_today`), die Lücken
  // aller ihrer Teile (`settle_gaps`); ältere Server ohne das Feld: die des Vertrags
  const gapList = settledSum && c.settle_today ? (c.settle_gaps ?? c.estimated_gaps) : c.estimated_gaps;
  const gaps = Array.isArray(gapList) ? gapList.filter(g => g && g.from && g.until) : [];
  const gapCost = gaps.reduce((s, g) => s + (Number(g.energy_cost) || 0), 0);
  const dated = !!meas && (meas.until < (c.balance_as_of || '') || gaps.length > 0);
  const todayView = dated ? balanceView(today.balance, u, fmt.eur, 'stand') : null;
  const num = (v) => Number(v) || 0;
  const since = dated ? {
    energy: Math.round((num(today.energy_estimated) - gapCost) * 100) / 100 + 0,   // + 0: nie „−0,00 €“
    base: num(today.base) - num(today.bonus) - (num(meas.base) - num(meas.bonus)),
    advance: num(today.advance) - num(meas.advance),
    special: num(today.special_net) - num(meas.special_net),
  } : null;
  const estimateHtml = todayView
    ? `<p class="balance-suggest muted" data-role="balance-estimate-today">${tHtml('utility.balance.estimateTodayParts', { date: untilTxt,
        energy: fmt.eur(since.energy), base: fmt.eur(since.base), advance: fmt.eur(since.advance) }, { balance: provisional
          // v3.14.0 (Paket D4b) — vorläufig: der Betrag ohne Wort
          ? escapeHtml(t('utility.balance.provisionalAmount', { value: fmt.eur(Math.abs(Number(today.balance) || 0)) })) : balanceHtml(today.balance, u, fmt.eur, 'stand') })
        + (Math.abs(since.special) >= 0.005 ? ' ' + escapeHtml(t(since.special > 0 ? 'utility.balance.estimateTodayRefund' : 'utility.balance.estimateTodayPaid',
          { value: fmt.eur(Math.abs(since.special)) })) : '')}</p>` : '';
  // v3.14.0 (Paket Z, W2-12) — Sätze zum Stand heute direkt unter der Zeile „Seit …“, je Satz ein Absatz mit eigener Rolle.
  // Hier entsteht der Satz zu den geschätzten Lücken; weitere Sätze kommen als weitere Einträge dazu.
  const todayNotes = [];
  if (gaps.length) {
    const items = gaps.map(g => t('utility.balance.estimatedGap', { value: fmt.eur(Number(g.energy_cost) || 0), from: fmt.date(g.from), until: fmt.date(g.until) }));
    let list = items.join(', ');
    try { list = new Intl.ListFormat(getLocale(), { type: 'conjunction' }).format(items); } catch { /* ältere Umgebung */ }
    todayNotes.push({ role: 'balance-gaps', text: tp('utility.balance.estimatedGaps', gaps.length, { list }) });
  }
  // v3.14.0 (Paket D4b, W2-31) — Tage ohne Arbeitspreis: warum der Saldo vorläufig ist und kein Urteil dasteht
  if (provisional) todayNotes.push({ role: 'balance-price-missing-days', text: tp('utility.balance.priceMissingDays', missingDays, { count: missingDays }) });
  // v3.15.0 (#88, E86) — Preise je Monat: übernommene und angenommene Preise dieses Saldos
  todayNotes.push(...monthlyPriceNotes(c.price_months));
  const todayNotesHtml = todayNotes.map(n => `<p class="balance-suggest muted" data-role="${n.role}">${escapeHtml(n.text)}</p>`).join('');
  // v3.10.0 (M3) — „Saldo am ‹Ablesung›“, wenn sie zurückliegt; ohne gemessenen Tag „Saldo heute (geschätzt)“ (H3)
  // v3.15.0 (#128) — mit Abschlagsplan ist der Stand „Noch offen“ (Vergütung minus Abschläge), wie mit Auszahlungen
  const balanceLabel = feedWin ? escapeHtml(t('utility.balance.colOpenFeedInUntil', { date: feedWinTxt }))
    : isFeedIn ? t(po || feedPlan ? 'utility.balance.colOpenFeedIn' : 'utility.balance.colClaimFeedIn')
    : dated ? escapeHtml(t('utility.balance.colBalanceAt', { date: untilTxt }))
    : estimatedOnly ? escapeHtml(t('utility.balance.colBalanceEstimated')) : t('utility.balance.colBalance');

  // ── v3.15.0 (a4, E49) — Kopf als Kacheln: Ergebnis, Stand, Abschlag, Frist, nächster Schritt. Jede Kachel trägt eine Zahl
  // oder ein Datum und einen kurzen Satz; Tarif, Rechenweg und Hinweise stehen im Aufklapper darunter, der Saldo-Verlauf
  // bleibt sichtbar. Das Ergebnis steht vorn (am Handy oben, A5-03). Die Kacheln tragen die Haken der alten Spalten
  // (balance-verdict, balance-current …): Übersicht (fillSaldoShort), Farben und Prüfungen lesen dieselben Stellen.
  let resultTile = `
        <!-- v3.14.0 (Paket D4b, W2-31) — vorläufig (Tage ohne Preis): der Betrag ohne Pfeil, Farbe und Urteil -->
        <div class="tile balance-verdict ${unc || tooFew || provisional ? 'balanced' : verdictCls}" data-tile="result"${tooFew ? ' data-role="verdict-too-few"' : provisional ? ' data-role="verdict-provisional"' : ''}>
          <div class="tile__title balance-verdict__label">${unc ? icon('sortieren', { size: 16 }) : tooFew || provisional ? '' : arrow} ${t('utility.balance.verdictLabel')}</div>
          <!-- v3.7.0 (Nachlauf) — unsicher: nur die Spanne, kein Punktwert „≈ X €“ -->
          <!-- v3.9.0 (Skeptiker M6) — mit Band (Wetter, Modell): auf den Euro, „≈“ statt Cent -->
          <!-- v3.12.0 (Sichtung S1) — unsicher: jedes Ende in seiner Farbe; bei genau 0 nur das Wort, ohne Betrag -->
          <div class="tile__value balance-verdict__value"${unc ? ' data-role="verdict-range"' : ''}>${unc ? uncertainRangeHtml(unc)
            : tooFew || verdict === 'balanced' ? ''
            : provRough && Math.abs(proj) >= 1 ? `≈ ${fmt.eur0(Math.abs(proj))}`
            : band && Math.abs(proj) >= 1 ? `≈ ${fmt.eur0(Math.abs(proj))}` : fmt.eur(Math.abs(proj || 0))}</div>
          <div class="tile__note"><span class="balance-verdict__verdict">${unc ? t('balanceUncertain.verdict') : tooFew ? escapeHtml(t('utility.balance.tooFewReadings'))
            : !provisional && planWord ? planWord
            : provisional ? escapeHtml(t('utility.balance.provisional')) : t('utility.verdict.' + verdict)}</span> · <span class="balance-verdict__date">${escapeHtml(dateLabel)}</span></div>
        </div>`;
  // v3.15.1 (#136) — noch keine Erwartung: ohne Pfeil, Farbe und Betrag (der Überblick, fillSaldoShort, setzt Wert und Wort
  // nebeneinander); der Hinweis im Aufklapper sagt, ab wann es einen gibt
  if (noOutlook) {
    resultTile = `
        <div class="tile balance-verdict balanced" data-tile="result" data-role="verdict-no-outlook">
          <div class="tile__title balance-verdict__label">${escapeHtml(t('utility.balance.verdictLabel'))}</div>
          <div class="tile__value balance-verdict__value"></div>
          <div class="tile__note"><span class="balance-verdict__verdict">${escapeHtml(t('utility.feedInPlan.noOutlook'))}</span> · <span class="balance-verdict__date">${escapeHtml(dateLabel)}</span></div>
        </div>`;
  }
  // Stand: der Saldo wie bisher in „Aktueller Saldo“; das Wort direkt dahinter (fillSaldoShort liest es dort)
  let currentTile = `
        <div class="tile" data-tile="current">
          <div class="tile__title balance-col__label" data-role="balance-current-label">${balanceLabel}${info('balance')}</div>
          <!-- v2.13.0 (Review UI-18) — Kundensicht ohne Vorzeichen; die Farbe folgt der Bedeutung -->
          <div class="tile__value balance-col__value ${(tooFew && !meas) || provisional ? '' : curView?.credit ? 'balance-col__value--credit' : curView?.credit === false ? 'balance-col__value--due' : ''}" data-role="balance-current"${!isFeedIn && c.price_missing ? ' data-price-missing' : ''}>${tooFew && !meas ? '–' : curView ? (curView.credit === null ? escapeHtml(curView.word) : fmt.eur(curView.amount)) : '–'}</div>
          <div class="tile__note" data-role="${provisional ? 'balance-price-missing-days' : 'balance-current-word'}">${tooFew && !meas ? ''
            // v3.14.0 (Paket D4b, W2-31) — vorläufig: statt des Worts der Hinweis daneben
            : provisional ? escapeHtml(tp('priceMissing.days', missingDays))
            : isFeedIn ? (cur > 0 ? t('utility.balance.subCredit') : cur < 0 ? t('utility.balance.subReclaim') : t('utility.balance.subBalanced'))
            // v3.10.0 (M3) — zum Tag der Ablesung nur das Wort („bisher zu viel gezahlt“ stimmt heute nicht mehr)
            : dated && curView ? curView.word
            : (cur > 0 ? t('utility.balance.subUnderpaid') : cur < 0 ? t('utility.balance.subOverpaid') : t('utility.balance.subBalanced'))}</div>
        </div>`;
  // v3.15.0 (E79) — ohne Abschlag im laufenden Zeitraum (`advance_missing` vom Server) kein Saldo: statt des Ergebnisses die
  // voraussichtlichen Kosten bis zur Abrechnung, statt des Stands die Kosten bis heute, ohne Farbe und Urteil; nächster Schritt
  // „Abschlag eintragen“. Die Haken bleiben (Übersicht und Prüfungen lesen dieselben Stellen).
  const noAdvance = !isFeedIn && !!c.advance_missing;
  if (noAdvance) {
    resultTile = `
        <div class="tile balance-verdict balanced" data-tile="result" data-role="verdict-no-advance">
          <div class="tile__title balance-verdict__label">${escapeHtml(t('utility.tiles.noAdvanceTitle'))}</div>
          <div class="tile__value balance-verdict__value">${proj != null ? fmt.eur(Math.abs(Number(proj) || 0)) : '–'}</div>
          <div class="tile__note"><span class="balance-verdict__verdict">${escapeHtml(t('utility.tiles.noAdvanceCosts'))}</span> · <span class="balance-verdict__date">${escapeHtml(dateLabel)}</span></div>
        </div>`;
    currentTile = `
        <div class="tile" data-tile="current">
          <div class="tile__title balance-col__label" data-role="balance-current-label">${escapeHtml(t('utility.tiles.costsSoFar'))}</div>
          <div class="tile__value balance-col__value" data-role="balance-current" data-no-advance>${cur != null ? fmt.eur(Math.abs(Number(cur) || 0)) : '–'}</div>
          <div class="tile__note" data-role="balance-current-word">${escapeHtml(t('utility.tiles.noAdvanceNote'))}</div>
        </div>`;
  }
  // Abschlag: der laufende Betrag mit Rhythmus, darunter der nächste Termin (Einspeisung: die erhaltenen Auszahlungen)
  const perMonth = c.current_advance_amount != null && !(Number(c.current_advance_every_months) > 1)
    && !isPerDate(c.current_advance_every_months, c.current_advance_dates_per_year);
  const nextDueText = !isFeedIn && Array.isArray(c.next_advance_dates) && c.next_advance_dates.length
    ? t(c.advance_assumed_from && c.next_advance_dates[0] >= c.advance_assumed_from ? 'utility.balance.nextDueAssumed' : 'utility.balance.nextDue',
      { date: fmt.date(c.next_advance_dates[0]) }) : '';
  // v3.15.0 (#128, E99 F3) — Einspeisung: mit Plan die Kachel „Abschlag“ wie bei Strom, darunter in Deutschland, wann er kommt
  // (§ 26 Abs. 1 EEG: zum 15. für den Vormonat); ohne Plan mit Auszahlungen wie bisher „Auszahlungen“, ohne beides „Abschlag –,
  // kein Abschlag eingetragen“ (Nr. 7: ohne Umstellung der Karte wie bei Strom, #122)
  const advanceNote = feedPlan ? [perMonth ? t('utility.tiles.perMonth') : '', country === 'DE' ? t('utility.feedInPlan.due') : ''].filter(Boolean).join(' · ')
    : [perMonth ? t('utility.tiles.perMonth') : '', nextDueText].filter(Boolean).join(' · ');
  const advanceTile = isFeedIn && !feedPlan && po ? `
        <div class="tile" data-tile="advance">
          <div class="tile__title">${escapeHtml(t('utility.tiles.payouts'))}</div>
          <div class="tile__value">${fmt.eur(po.received)}</div>
          <div class="tile__note">${escapeHtml(tp('utility.balance.payoutsCount', Number(po.count), { count: Number(po.count) }))}</div>
        </div>` : `
        <div class="tile" data-tile="advance">
          <div class="tile__title">${escapeHtml(t('utility.tiles.advance'))}</div>
          <div class="tile__value">${c.current_advance_amount != null ? escapeHtml(advanceAmountText(c.current_advance_amount, c.current_advance_every_months, c.current_advance_dates_per_year)) : '–'}</div>
          <div class="tile__note${c.advance_plan_end ? ' ton-warn' : ''}">${escapeHtml(c.advance_plan_end ? t('utility.tiles.planEnds', { date: fmt.date(c.advance_plan_end) })
            // v3.15.1 (#137) — noch keiner, aber einer eingetragen: „ab 01.02.2027: 100,00 €“
            : c.current_advance_amount == null && c.next_advance ? t('contracts.card.nextValues', { date: fmt.date(c.next_advance.from),
                values: advanceAmountText(c.next_advance.amount_eur, c.next_advance.every_months, c.next_advance.dates_per_year) })
            : c.current_advance_amount == null ? t('utility.tiles.noAdvance')
            : advanceNote)}</div>
        </div>`;
  // Frist: dieselbe Entscheidung wie „Wechsel prüfen“ (tariff.js timingCardHtml) aus dem Vertragsstatus (Einspeisung: keine).
  // Endet er ohne Kündigung, das Ende; ein verstrichener Kündigungstag gewarnt (mit Verlängerung nach § 32 AVBFernwärmeV
  // deren nächster Tag); Grundversorgung zwei Wochen zu jedem Tag; weiterlaufend Folgevertrag bzw. Wechseltag;
  // „nicht eingetragen“ nur, wenn der Server keine Frist kennt (fixed_end ohne Tag, unknown).
  const succTile = c.renewed && c.successor && c.successor.start ? c.successor : null;
  const passed = !!c.cancel_by && (!!c.cancel_missed || Number(c.days_to_cancel) < 0);
  const term = passed && c.renewal_term?.cancel_by && c.renewal_term?.until ? c.renewal_term : null;
  const deadline = isFeedIn ? null
    : c.auto_renews === false && c.end && !c.renewed ? { title: t('utility.tiles.end'), value: fmt.date(c.end), note: t('utility.tiles.endsItself') }
    : term ? { title: t('utility.tiles.cancelBy'), value: fmt.date(term.cancel_by), note: t('utility.tiles.renewsUntil', { date: fmt.date(term.until) }) }
    : c.cancel_by ? { title: t('utility.tiles.cancelBy'), value: fmt.date(c.cancel_by), late: passed,
        note: passed ? t('utility.tiles.cancelPassed') : c.switch_date ? t('utility.tiles.switchOn', { date: fmt.date(c.switch_date) }) : '' }
    : succTile ? { title: t('utility.tiles.successor'), value: fmt.date(succTile.start), note: t('utility.tiles.runsOn') }
    : c.notice_basis === 'basic_supply' && c.switch_date ? { title: t('utility.tiles.switchFrom'), value: fmt.date(c.switch_date), note: t('utility.tiles.basicSupply') }
    : c.renewed && c.switch_date ? { title: t('utility.tiles.switchFrom'), value: fmt.date(c.switch_date), note: t('utility.tiles.runsOn') }
    : c.renewed && c.end ? { title: t('utility.tiles.renewedAfter'), value: fmt.date(c.end), note: t('utility.tiles.runsOnOpen') }
    : c.end && !c.is_open_ended ? { title: t('utility.tiles.end'), value: fmt.date(c.end), note: t('utility.tiles.noNotice') }
    : { title: t('utility.tiles.cancelBy'), value: '–', note: t('utility.tiles.noNotice') };
  const deadlineTile = deadline ? `
        <div class="tile" data-tile="deadline">
          <div class="tile__title">${escapeHtml(deadline.title)}</div>
          <div class="tile__value${deadline.late ? ' ton-warn' : ''}">${escapeHtml(deadline.value)}</div>
          <div class="tile__note">${escapeHtml(deadline.note)}</div>
        </div>` : '';
  // Nächster Schritt: das Dringendste zuerst, sonst die nächste Ablesung (regelmäßig ablesen hält den Saldo genau)
  const lastRead = c.reading_until || c.measured_until || null;
  const contractsHref = `#/utility/${encodeURIComponent(u.key)}/contracts`;
  const wantsAdvance = !isFeedIn && !provisional && c.suggested_advance != null && c.current_advance_amount != null
    && c.suggested_advance > 0 && Math.abs(proj) > 5 && Math.abs(c.suggested_advance - c.current_advance_amount) >= 5;
  const cancelSoon = !isFeedIn && !!c.cancel_by && !c.cancel_missed && Number(c.days_to_cancel) >= 0 && Number(c.days_to_cancel) <= 56;
  const step = !isFeedIn && c.price_missing ? { value: t('priceMissing.short'), note: t('priceMissing.add'), href: contractsHref }
    : noAdvance ? { value: t('utility.tiles.addAdvance'), note: t('utility.tiles.noAdvanceTitle'), href: contractsHref }
    : tooFew ? { value: t('utility.tiles.reading'), note: t('utility.tiles.readingFirst'), href: '#/zaehlerstaende' }
    : wantsAdvance ? { value: advanceAmountText(c.suggested_advance, c.current_advance_every_months),
        note: t('utility.tiles.adjustAdvance', { current: advanceAmountText(c.current_advance_amount, c.current_advance_every_months) }), href: contractsHref }
    : c.price_increase?.from ? { value: fmt.date(c.price_increase.from), note: t('utility.tiles.priceIncrease'), href: '#/tariffs' }
    : cancelSoon ? { value: fmt.date(c.cancel_by), note: t('utility.tiles.compare'), href: '#/tariffs' }
    : lastRead ? { value: fmt.date(lastRead), note: t('utility.tiles.readingLast'), href: '#/zaehlerstaende' }
    : null;
  const nextTile = step ? `
        <a class="tile tile--link" href="${escapeHtml(step.href)}" data-tile="next">
          <span class="tile__title">${escapeHtml(t('utility.tiles.next'))}</span>
          <span class="tile__value">${escapeHtml(step.value)}</span>
          <span class="tile__note">${escapeHtml(step.note)}</span>
        </a>` : '';
  const noteCount = notes.length + todayNotes.length;

  return `
    <div class="card card--${u.key} balance-card">
      <div class="card__title">${icon('waage')} ${t('utility.balance.title', { name: escapeHtml(c.provider || c.tariff_name || '–') })}</div>
      <div class="raster tiles balance-tiles" data-zellen="zahl" role="group" aria-label="${escapeHtml(t('utility.tiles.label'))}">${resultTile}${currentTile}${advanceTile}${deadlineTile}${nextTile}
      </div>
      ${foldHtml({ id: 'balance-details', level: 3, flat: true, key: 'et.fold.balance-details', title: t('utility.tiles.details'),
        count: noteCount ? tp('utility.tiles.notes', noteCount) : '', role: 'balance-details', body: `
      <p class="muted num balance-card__tariff">${escapeHtml(tariffText)}</p>
      ${spanHtml}
      <div class="balance-grid balance-grid--parts">
        <div>
          <div class="balance-col__label"${feedWin ? ' data-role="balance-feed-window"' : ''}>${feedWin ? escapeHtml(t('utility.balance.colConsumedFeedInUntil', { date: feedWinTxt })) : isFeedIn ? t('utility.balance.colConsumedFeedIn') : meas ? escapeHtml(t('utility.balance.colConsumedUntil', { date: untilTxt })) : t('utility.balance.colConsumed')}</div>
          <div class="balance-col__value"${meas ? ' data-role="balance-measured-cost"' : ''}>${fmt.eur(costToDate)}</div>
          ${breakdownHtml}
          <div class="balance-col__sub">${measuredSub}</div>
        </div>
        <div>
          <div class="balance-col__label">${feedWin ? t('utility.balance.colPaidFeedInToday') : isFeedIn ? t('utility.balance.colPaidFeedIn') : meas ? escapeHtml(t('utility.balance.colPaidUntil', { date: untilTxt })) : t('utility.balance.colPaid')}</div>
          <!-- v3.15.0 (#128) — mit Abschlagsplan: die Abschläge, die bis heute gezahlt sind (L-SK1: zum 15. für den Vormonat), dazu Auszahlungen vor dem Plan -->
          <div class="balance-col__value"${feedPlan ? ' data-role="balance-advances-received"' : po ? ' data-role="balance-payouts-received"' : ''}>${feedPlan ? fmt.eur(c.payouts?.paid_to_date ?? (Number(c.advance_paid) || 0))
            : isFeedIn ? (po ? fmt.eur(po.received) : '–') : fmt.eur(meas ? meas.advance : settledSum && c.settle_today ? c.settle_today.advance : c.advance_paid)}</div>
          <div class="balance-col__sub">${feedPlan ? (c.current_advance_amount != null ? escapeHtml(t('utility.feedInPlan.paidSub', { value: fmt.eur(c.current_advance_amount) })) : '')
            : isFeedIn ? (po ? escapeHtml(tp('utility.balance.payoutsCount', Number(po.count), { count: Number(po.count) })) : t('utility.balance.paidViaGrid')) : (c.current_advance_amount != null ? (Number(c.current_advance_every_months) > 1 || isPerDate(c.current_advance_every_months, c.current_advance_dates_per_year)
            ? t('utility.balance.paidCurrentEvery', { value: advanceAmountText(c.current_advance_amount, c.current_advance_every_months, c.current_advance_dates_per_year) })
            : t('utility.balance.paidCurrent', { value: fmt.eur(c.current_advance_amount) })) : t('utility.balance.paidCurrentNone'))}</div>
          ${nextDueText ? `<div class="balance-col__sub" data-role="next-due">${escapeHtml(nextDueText)}</div>` : ''}
          ${!isFeedIn && c.advance_plan_end ? `<div class="balance-col__sub ton-warn" data-role="advance-plan-end">${escapeHtml(t('contracts.card.advancePlanEnd', { date: fmt.date(c.advance_plan_end) }))}</div>` : ''}
          ${!isFeedIn && specialHtml ? `<div class="balance-col__sub" style="margin-top:6px">${tp('utility.balance.specialCount', spCount)}</div>${specialHtml}` : ''}
        </div>
      </div>
      ${estimateHtml}
      ${todayNotesHtml}
      ${suggestHtml}
      ${uncertainHtml}
      <!-- v3.10.0 (R2-3) — ohne Wetterteil (Strom, Wasser) „Je nach Schätzung …“ -->
      ${band ? (() => {
        const n = Number(band.estimated_days) || 0;
        const p = { range: uncertainRangeText({ projected_range: [band.low, band.high] }), level: fmt.pct((Number(band.level_pct) || 0) / 100, 0), count: n };
        // v3.10.0 (Skeptiker H2) — ohne gemessene Streuung nur die Untergrenze: das sagt der Satz
        return `<p class="balance-suggest muted" data-role="balance-band">${escapeHtml(band.few_measured ? tp('utility.balance.bandFew', n, p)
          : Number(band.weather) > 0 ? tp('utility.balance.band', n, p) : tp('utility.balance.bandNoWeather', n, p))}</p>`;
      })() : ''}
      ${(() => { const h = !isFeedIn ? anchorHintText(c.billing_period) : null;   // v3.9.0 (Skeptiker M7) — der Stichtag-Hinweis auch hier
        return h ? `<p class="muted small" data-role="card-anchor-hint">${escapeHtml(h)}</p>` : ''; })()}
      ${notesHtml}
      ${isWater && c.components ? renderWaterComponentRow(c.components) : ''}` })}
      <!-- v3.15.0 (a4) — was einen Knopf trägt, bleibt außerhalb des Aufklappers sichtbar -->
      ${provisional && exp0?.unc && poorFitIn(exp0.unc.reasons) ? '<div data-role="heat-limit-slot"></div>' /* v3.14.0 (Paket D4b) — auch vorläufig */ : ''}
      ${unc && poorFitIn(unc.reasons) ? '<div data-role="heat-limit-slot"></div>' /* v3.9.0 (#38) — Heizgrenze-Vorschlag, nachgeladen */ : ''}
      ${isFeedIn && c.payouts ? '<div data-role="feed-in-payouts"></div>' /* v3.13.0 (Paket vertrag) — Auszahlungen, nachgeladen */ : ''}
      ${balancePathHtml(c, u, isFeedIn)}
    </div>
  `;
}

// ── PV-Energiefluss (v2.16.0, Review FE-17, FE-31) ─────────────────
// Wohin der Sonnenstrom geht und was trotzdem aus dem Netz kommt: je Monat
// selbst genutzt + eingespeist (zusammen die Erzeugung) als gestapelte
// Säule, der Netzbezug als Linie. Daten aus GET /api/pv-summary.
function pvFlowHtml(rows, year) {
  const k = (v) => (v == null ? null : fmt.int(v));
  // v3.7.0 (#39) — verteilte Monate: geschätzt (≈ in der Tabelle, schraffiert im Diagramm)
  const anyInterp = rows.some(isInterpolated);
  // v3.9.0 (V4) — mehr eingespeist als (verteilt) erzeugt: „!“; ein Zähler erfasst
  // den Monat nur zum Teil: „*“ (ohne Eigenverbrauch). Der Satz „ergeben zusammen
  // die Erzeugung“ gilt dort nicht, deshalb sagt es die Legende.
  const above = rows.filter(m => m.feed_above_generation).map(m => m.ym);
  const partial = rows.filter(m => (m.partial_series || []).length).map(m => m.ym);
  const months = (yms) => yms.map(ym => fmt.month(ym)).join(', ');
  const mark = (m) => (isInterpolated(m) ? ` ${MARK}` : '') + (m.feed_above_generation ? ' !' : '') + ((m.partial_series || []).length ? ' *' : '');
  return `
    <div class="card">
      <div class="card__title">${icon('sonne')} ${escapeHtml(t('utility.pvFlow.title', { year }))}${info('selfConsumption')}</div>
      <div class="chart-wrap h300"><canvas id="pv-flow-chart"></canvas></div>
      <p class="fussnote">${escapeHtml(t('utility.pvFlow.note') + (anyInterp ? ' ' + t('interpolation.chartNote') : ''))}</p>
      ${chartTableHtml({
        caption: t('utility.pvFlow.title', { year }),
        columns: [t('utility.monthlyTable.colMonth'), t('utility.pvFlow.generation'), t('utility.pvFlow.self'), t('utility.pvFlow.feedIn'), t('utility.pvFlow.grid')],
        rows: rows.map(m => [fmt.month(m.ym) + mark(m), k(m.erzeugung_kwh), k(m.eigenverbrauch_kwh), k(m.einspeisung_kwh), k(m.bezug_kwh)]),
      })}
      ${anyInterp ? `<p class="muted small" data-role="pv-interpolated-legend">${escapeHtml(t('interpolation.legendPv'))}</p>` : ''}
      ${above.length ? `<p class="muted small" data-role="pv-feed-above">${escapeHtml(tp('utility.pvFlow.feedAbove', above.length, { months: months(above) }))}</p>` : ''}
      ${partial.length ? `<p class="muted small" data-role="pv-partial">${escapeHtml(tp('utility.pvFlow.partial', partial.length, { months: months(partial) }))}</p>` : ''}
    </div>`;
}

function drawPvFlowChart(canvasId, rows, year, utilities) {
  const canvas = document.getElementById(canvasId);
  if (_pvChart) { _pvChart.destroy(); _pvChart = null; }
  if (!canvas || !rows.length) return;
  const byKey = Object.fromEntries((utilities || []).map(x => [x.key, x]));
  const gen = byKey.pv_erzeugung || { color: '#fbbf24' };
  const feed = byKey.pv_einspeisung || { color: '#10b981' };
  const grid = byKey.strom || { color: '#22d3ee' };
  const labels = rows.map(m => fmt.month(m.ym));
  // Summen für die Kurzbeschreibung nur über Monate mit Daten aller drei
  // Zähler — sonst ergäben selbst genutzt und eingespeist nicht die Erzeugung
  const covered = rows.filter(m => m.covered && m.eigenverbrauch_kwh != null);
  const sum = (k) => covered.reduce((a, m) => a + (Number(m[k]) || 0), 0);
  // v3.7.0 (#39) — verteilte Monate schraffiert: Ihre Aufteilung ist eine Schätzung
  const fill = (u) => (ctx) => (isInterpolated(rows[ctx.dataIndex]) ? hatchFill(chartColor(u)) : withAlpha(chartColor(u), 0.55));
  _pvChart = makeChart(canvas, {
    type: 'bar',
    data: {
      labels,
      datasets: [
        { type: 'bar', label: t('utility.pvFlow.self'), data: rows.map(m => m.eigenverbrauch_kwh ?? null),
          backgroundColor: fill(gen), borderColor: utilColor(gen), borderWidth: 1, stack: 'pv', order: 2 },
        { type: 'bar', label: t('utility.pvFlow.feedIn'), data: rows.map(m => m.einspeisung_kwh ?? null),
          backgroundColor: fill(feed), borderColor: utilColor(feed), borderWidth: 1, stack: 'pv', order: 2 },
        { type: 'line', label: t('utility.pvFlow.grid'), data: rows.map(m => m.bezug_kwh ?? null),
          borderColor: utilColor(grid), backgroundColor: 'transparent', tension: 0.25, pointRadius: 3, stack: 'grid', order: 1 },
      ],
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: { tooltip: { callbacks: {
        label: (item) => `${item.dataset.label}: ${fmt.unit(item.parsed.y, 'kWh', 0)}`,
        footer: (items) => {
          const m = rows[items[0]?.dataIndex];
          const lines = [];
          if (m?.erzeugung_kwh != null) lines.push(t('utility.pvFlow.generationTip', { value: fmt.unit(m.erzeugung_kwh, 'kWh', 0) }));
          if (isInterpolated(m)) lines.push(`${MARK} ${t('interpolation.markTitleOpen')}`);
          return lines.join('\n');
        },
      } } },
      scales: { x: { stacked: true }, y: { stacked: true, title: { display: true, text: 'kWh' } } },
    },
  }, { label: tp('utility.pvFlow.alt', covered.length, { year, months: covered.length,
    generation: fmt.unit(sum('erzeugung_kwh'), 'kWh', 0), self: fmt.unit(sum('eigenverbrauch_kwh'), 'kWh', 0),
    feedIn: fmt.unit(sum('einspeisung_kwh'), 'kWh', 0), grid: fmt.unit(sum('bezug_kwh'), 'kWh', 0) }) });
}

// ── Saldo-Verlauf (v2.16.0, Review FE-31) ──────────────────────────
// Dieselbe Rechnung wie die Karte, als Monatsreihe (`balance_path` aus der
// API): aufsummierte Kosten gegen das Bezahlte. Der Abstand der Linien ist
// der Saldo, der letzte Punkt die erwartete Abrechnung. Beantwortet die
// häufigste Frage — „Muss ich nachzahlen?“ — auf einen Blick.
function balancePath(c, isFeedIn) {
  return !isFeedIn && Array.isArray(c.balance_path) && c.balance_path.length >= 2 ? c.balance_path : null;
}

function balancePathHtml(c, u, isFeedIn) {
  const path = balancePath(c, isFeedIn);
  if (!path) return '';
  const est = ` · ${t('utility.balance.pathEstimated')}`;
  // v3.14.0 (Paket D4b) — vorläufig (Tage ohne Preis): der Saldo je Monat mit Vorzeichen in Kundensicht, ohne Wort
  const prov = balanceMissingDays(c, u) > 0;
  return `
      <div class="balance-path">
        <div class="card__title">${escapeHtml(t('utility.balance.pathTitle'))}</div>
        <div class="chart-wrap h220"><canvas id="balance-chart"></canvas></div>
        <p class="fussnote">${escapeHtml(t('utility.balance.pathNote'))}</p>
        ${chartTableHtml({
          caption: t('utility.balance.pathTitle'),
          columns: [t('utility.monthlyTable.colMonth'), t('utility.balance.pathCost'), t('utility.balance.pathPaid'), t('utility.balance.pathBalance')],
          rows: path.map(p => {
            return [fmt.month(p.ym) + (p.estimated ? est : ''), fmt.eur(p.cost), fmt.eur(p.paid),
              { html: prov ? escapeHtml(balanceView(p.balance, u)?.signed ?? '') : balanceHtml(p.balance, u, fmt.eur, p.estimated ? 'outlook' : 'stand') }];   // v3.15.0 (E79)
          }),
        })}
      </div>`;
}

function drawBalanceChart(canvasId, c, u) {
  const canvas = document.getElementById(canvasId);
  if (_balanceChart) { _balanceChart.destroy(); _balanceChart = null; }
  const path = balancePath(c, feedInKind(u));
  if (!canvas || !path) return;
  const labels = path.map(p => fmt.month(p.ym));
  // Geschätzte Monate gestrichelt — bis zur letzten Ablesung ist gemessen
  const dash = (ctx) => (path[ctx.p1DataIndex]?.estimated ? [5, 4] : undefined);
  // Monate nach heute als hohle Punkte
  const point = (color) => (ctx) => (path[ctx.dataIndex]?.future ? 'transparent' : color());
  const last = path[path.length - 1];
  const end = balanceView(last.balance, u, fmt.eur, 'outlook');   // v3.15.0 (E79) — das Ende des Verlaufs ist die Prognose
  const prov = balanceMissingDays(c, u) > 0;   // v3.14.0 (Paket D4b) — vorläufig: ohne Wort wie die Tabelle
  const said = (v) => (prov ? v.signed : v.phrase);
  _balanceChart = makeChart(canvas, {
    type: 'line',
    data: {
      labels,
      datasets: [
        { label: t('utility.balance.pathCost'), data: path.map(p => p.cost), borderColor: utilColor(u), backgroundColor: utilColor(u, 0.12),
          pointBackgroundColor: point(utilColor(u)), pointBorderColor: utilColor(u), segment: { borderDash: dash }, tension: 0.2, pointRadius: 3 },
        { label: t('utility.balance.pathPaid'), data: path.map(p => p.paid), borderColor: tokenColor('accent'), backgroundColor: tokenColor('accent', 0.12),
          pointBackgroundColor: point(tokenColor('accent')), pointBorderColor: tokenColor('accent'), segment: { borderDash: dash }, tension: 0, pointRadius: 3 },
      ],
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        tooltip: { callbacks: {
          label: (item) => `${item.dataset.label}: ${fmt.eur(item.parsed.y)}`,
          footer: (items) => {
            const p = path[items[0]?.dataIndex];
            const v = p ? balanceView(p.balance, u, fmt.eur, p.estimated ? 'outlook' : 'stand') : null;
            return v ? `${said(v)}${p.estimated ? ` · ${t('utility.balance.pathEstimated')}` : ''}` : '';
          },
        } },
      },
      scales: { y: { beginAtZero: true, title: { display: true, text: getCurrencySymbol() } } },
    },
  }, { label: t('utility.balance.pathAlt', { from: labels[0], to: labels[labels.length - 1],
    result: end ? said(end) : fmt.eur(last.balance) }) });
}

function renderWaterBreakdown(components, bonusTotal) {
  const tw = components.trinkwasser || {};
  const sw = components.schmutzwasser || {};
  const nw = components.niederschlagswasser || {};
  const parts = [];
  if (tw.total > 0) parts.push(t('utility.balance.waterTw', { value: fmt.eur(tw.total) }));
  if (sw.total > 0) parts.push(t('utility.balance.waterSw', { value: fmt.eur(sw.total) }));
  if (nw.total > 0) parts.push(t('utility.balance.waterNw', { value: fmt.eur(nw.total) }));
  if (bonusTotal > 0) parts.push(t('utility.balance.breakdownBonus', { value: fmt.eur(bonusTotal) }));
  return parts.length > 1 ? `<div class="balance-col__breakdown">${parts.join(' ')}</div>` : '';
}

function renderWaterComponentRow(components) {
  const tw = components.trinkwasser || {};
  const sw = components.schmutzwasser || {};
  const nw = components.niederschlagswasser || {};
  return `
    <div style="margin-top:18px;padding-top:14px;border-top:1px solid var(--border-1)">
      <div class="balance-col__label" style="margin-bottom:10px">${artIcon('wasser', { size: 16 })} ${t('utility.balance.components')}</div>
      <div class="grid grid-3">
        <div>
          <div class="num text-1" style="font-size:var(--fs-sm);font-weight:600;color:var(--text-1)">${t('utility.balance.tw')}</div>
          <div class="balance-col__sub" style="margin-top:2px">${tw.current_ct_per_m3 != null ? t('utility.balance.ctPerM3', { value: fmt.num(tw.current_ct_per_m3, 2) }) : '–'}${tw.current_eur_per_month != null ? ' · ' + t('utility.balance.gpMonth', { value: fmt.num(tw.current_eur_per_month, 2) }) : ''}</div>
          <div class="num" style="margin-top:6px;font-size:var(--fs-body);color:var(--text-1)">${fmt.eur(tw.total)}</div>
          <div class="balance-col__breakdown">${t('utility.balance.consShort', { value: fmt.eur(tw.working_cost) })}${tw.base_cost > 0 ? t('utility.balance.gpPlus', { value: fmt.eur(tw.base_cost) }) : ''}</div>
        </div>
        <div>
          <div class="num text-1" style="font-size:var(--fs-sm);font-weight:600;color:var(--text-1)">${t('utility.balance.sw')}</div>
          <div class="balance-col__sub" style="margin-top:2px">${sw.current_ct_per_m3 != null ? t('utility.balance.ctPerM3', { value: fmt.num(sw.current_ct_per_m3, 2) }) : '–'}${sw.current_eur_per_month != null ? ' · ' + t('utility.balance.gpMonth', { value: fmt.num(sw.current_eur_per_month, 2) }) : ''} · ${t('utility.balance.basisLabel')} ${sw.basis === 'separater_zaehler' ? t('utility.balance.basisSep') : t('utility.balance.basisTw')}</div>
          <div class="num" style="margin-top:6px;font-size:var(--fs-body);color:var(--text-1)">${fmt.eur(sw.total)}</div>
          ${sw.base_cost > 0 ? `<div class="balance-col__breakdown">${t('utility.balance.consShort', { value: fmt.eur(sw.total - sw.base_cost) })}${t('utility.balance.gpPlus', { value: fmt.eur(sw.base_cost) })}</div>` : ''}
        </div>
        <div>
          <div class="num text-1" style="font-size:var(--fs-sm);font-weight:600;color:var(--text-1)">${t('utility.balance.nw')}</div>
          <div class="balance-col__sub" style="margin-top:2px">${nw.current_eur_per_m2_year != null ? t('utility.balance.eurPerM2Year', { value: fmt.num(nw.current_eur_per_m2_year, 2), m2: fmt.int(nw.current_versiegelte_m2) }) : '–'}</div>
          <div class="num" style="margin-top:6px;font-size:var(--fs-body);color:var(--text-1)">${fmt.eur(nw.total)}</div>
          ${nw.current_monthly != null ? `<div class="balance-col__breakdown">${t('utility.balance.perMonthShort', { value: fmt.eur(nw.current_monthly) })}</div>` : ''}
        </div>
      </div>
    </div>
  `;
}

// ── Vertragstabelle ─────────────────────────────────────────────────
/**
 * v3.11.0 (Nachprüfung NP7) — der Bonus einer Zeile von „Verträge & Abschläge“: derselbe wie in „Verbraucht“ und im
 * Saldo der Zeile (`cost_to_date` zählt `bonus_to_date`, tagesgenau nach Gutschriftstag); ohne Prognose die Summe
 * der Monate (`actual_bonus_total`, seit der Nachprüfung ebenfalls tagesgenau am Beginn der Zeile).
 */
export const contractRowBonus = (c) => c.bonus_to_date ?? c.actual_bonus_total;

// v3.11.0 (Nachprüfung) — exportiert für tests/rights.test.mjs
export function contractsTable(contracts, u) {
  if (!contracts || !contracts.length) {
    return `<div class="empty" style="padding:32px 20px">
      <div class="empty-icon" aria-hidden="true">${icon('dokumente', { size: 48 })}</div>
      <h2>${t('utility.contractsTable.emptyTitle')}</h2>
      <p>${t('utility.contractsTable.emptyText')}</p>
      <a class="btn btn--primary" href="#/utility/${u.key}/contracts">${t('utility.contractsTable.emptyCta')}</a>
    </div>`;
  }
  // v2.13.0 (Review UI-18) — Vorzeichen aus Kundensicht (+ = Guthaben), bei
  // der Einspeisung ist ein Anspruch grün (bis v2.12 rot)
  // v3.15.0 (E79) — je Zelle die Art: beendet = Ergebnis, sonst Stand bzw. Prognose (Farbe ruhig statt Rot)
  // v3.15.0 (E79, #122) — laufender Vertrag ohne Abschlag (`advance_missing`, nie bei Einspeisung)
  const noAdv = (c) => !!c.advance_missing && !feedInKind(u);
  const balCell = (v, bold = false, kind = 'result') => {
    const bv = balanceView(v, u, fmt.eur, kind);
    return bv ? `<td class="num ${bv.cls}"${bold ? ' style="font-weight:600"' : ''}>${bv.signed}</td>` : '<td class="num muted">–</td>';
  };
  // v2.5.1 — Spalte „Sonderzahlungen": nur dort, wo das Backend Einzelposten
  // liefert (Gas/Strom/Fernwärme, seit v3.5.0 auch Wasser — GitHub #34). Die
  // Einspeisung kennt keine Sonderzahlungen; dort fehlt das Feld, und die
  // Spalte entfällt.
  const showSpecial = contracts.some(c => Array.isArray(c.special_payments));
  // v3.4.0 (N1021) — wie Kosten → Verträge: Zukünftig · Aktuell · Beendet,
  // jeweils der neueste oben (lib/contract-order.js), „Beendet“ ab drei
  // Einträgen eingeklappt. Bis v3.3 die Reihenfolge des Servers: älteste oben,
  // der Gruppenvertrag hinten angehängt.
  const cols = showSpecial ? 11 : 10;
  const groupBody = (g) => {
    const head = g.group === 'past'
      ? `<button type="button" class="link-btn contracts-table__toggle" data-toggle-group="past" aria-expanded="${!g.collapsed}">${escapeHtml(tp('contracts.phaseGroup.past', g.items.length))}</button>`
      : escapeHtml(t('contracts.phaseGroup.' + g.group));
    return `<tbody data-phase-group="${g.group}">
      <tr class="contracts-table__group"><th scope="rowgroup" colspan="${cols}">${head}</th></tr>
      ${g.items.map(c => contractRow(c, g.collapsed)).join('')}
    </tbody>`;
  };
  const contractRow = (c, hidden) => {
      const cur = c.current_balance, proj = c.projected_end_balance;
      const period = c.is_open_ended
        ? t('utility.contractsTable.periodOpen', { start: fmt.date(c.start) })
        : `${fmt.date(c.start)} → ${fmt.date(c.end)}`;
      const tariffParts = [];
      if (c.current_working_price_ct != null) tariffParts.push(fmt.num(c.current_working_price_ct, 4) + ' ' + getCurrencyMinor());
      // v2.13.0 — ausgeschrieben statt „GP“, auf den Cent statt gerundet
      if (c.current_base_price_eur   != null) tariffParts.push(t('utility.contractsTable.gpSuffix', { value: fmt.num(c.current_base_price_eur, 2) }));
      // Je Preis eine Zeile, ohne Umbruch darin (sonst „Grundpreis 11,90 / €/Monat“)
      const tariffStr = tariffParts.length ? tariffParts.map(p => `<span class="tariff-part">${p}</span>`).join('<br>') : '–';
      // v3.11.0 (Nachprüfung NP7) — derselbe Bonus wie in „Verbraucht“ und im Saldo der Zeile; bis dahin ein
      // Tagesanteil des Monats (75 € × 16/31), der in keinem Saldo stand
      const bonus = contractRowBonus(c);
      const bonusStr = bonus > 0 ? fmt.eur(bonus) : '–';
      // v3.13.0 — abgerechnet (eine gebuchte Rechnung deckt das Ende, `settled_until`): wie „Frühere Verträge“ Verbraucht und
      // Bezahlt „–“ (gezählt wird erst nach der Rechnung, also nichts), dazu der Satz mit dem Tag der Rechnung
      const settled = typeof c.settled_until === 'string' && c.settled_until !== '';
      return `<tr data-group-row data-contract-id="${escapeHtml(c.contract_id || '')}"${hidden ? ' hidden' : ''}>
        <td class="provider-cell">${escapeHtml(c.provider || '–')}${c.tariff_name ? `<small>${escapeHtml(c.tariff_name)}</small>` : ''}</td>
        <td class="period-cell">${period}</td>
        <td>${phasePill(c)}</td>
        <td class="num muted" style="font-size:var(--fs-xs)">${tariffStr}</td>
        <td class="num">${c.current_advance_amount != null ? escapeHtml(advanceAmountText(c.current_advance_amount, c.current_advance_every_months)) : '–'}</td>
        <td class="num">${settled ? '<span class="muted">–</span>' : fmt.eur(c.cost_to_date ?? c.actual_cost)}</td>
        <td class="num">${settled ? '<span class="muted">–</span>' : fmt.eur(c.advance_paid)}</td>
        <td class="num${bonus > 0 ? ' ton-ok' : ''}">${bonusStr}</td>
        ${showSpecial ? specialCell(c) : ''}
        ${settled ? `<td class="num muted" data-role="settled"><small>${escapeHtml(t('contractsPast.settled', { date: fmt.date(c.settled_until) }))}</small></td>`
          // v3.15.0 (E76 R6) — von Hand ausgeglichen: die Zahl bleibt, der Vermerk darunter
          // v3.15.0 (E79, #122) — ohne Abschlag im laufenden Zeitraum kein Saldo: der Hinweis statt der Kosten als „fehlen“
          : noAdv(c) ? `<td class="num muted" data-role="no-advance"><small>${escapeHtml(t('utility.tiles.noAdvanceTitle'))}</small></td>`
          : byHandNote(c) ? balCell(cur).replace(/<\/td>$/, `<small class="muted" data-role="by-hand">${escapeHtml(byHandNote(c))}</small></td>`) : balCell(cur, false, balanceKindOf(c, 'stand'))}
        ${c.projection_uncertain ? `<td class="num" data-role="expected-range">${uncertainRangeHtml(c.projection_uncertain)}</td>`
          // v3.9.0 (L15) — künftiger Vertrag: der erwartete Saldo ist eine Schätzung (≈, Legende);
          // v3.10.0 — beginnt er erst nach der laufenden Periode, gibt es keinen (–, ohne ≈)
          : c.is_future && proj != null ? balCell(proj, true, 'outlook').replace(/^<td([^>]*)>/, '<td$1 data-role="expected-future"><span aria-hidden="true">≈ </span>') : noAdv(c) ? '<td class="num muted">–</td>' : balCell(proj, true, balanceKindOf(c, 'outlook'))}
      </tr>`;
  };
  const anyFuture = contracts.some(c => c.is_future && c.projected_end_balance != null && !c.projection_uncertain);
  return `<div class="table-wrap"><table class="table contracts-table">
    <thead><tr>
      <th scope="col">${t('utility.contractsTable.colProvider')}</th>
      <th scope="col">${t('utility.contractsTable.colPeriod')}</th>
      <th scope="col">${t('utility.contractsTable.colStatus')}</th>
      <th scope="col" class="num">${t('utility.contractsTable.colTariff')}</th>
      <th scope="col" class="num">${t('utility.contractsTable.colAdvance')}</th>
      <!-- v2.13.0 — bei der Einspeisung zahlt der Netzbetreiber: verdient und erhalten, nicht verbraucht und bezahlt -->
      <th scope="col" class="num">${t(feedInKind(u) ? 'utility.contractsTable.colEarned' : 'utility.contractsTable.colConsumed')}</th>
      <th scope="col" class="num">${t(feedInKind(u) ? 'utility.contractsTable.colReceived' : 'utility.contractsTable.colPaid')}</th>
      <th scope="col" class="num">${t('utility.contractsTable.colBonus')}</th>
      ${showSpecial ? `<th scope="col" class="num special-col">${t('utility.contractsTable.colSpecial')}${info('specialPayment')}</th>` : ''}
      <th scope="col" class="num">${t('utility.contractsTable.colBalanceToday')}${info('balance')}</th>
      <th scope="col" class="num">${t('utility.contractsTable.colBalanceExpected')}</th>
    </tr></thead>
    ${groupContracts(contracts).map(groupBody).join('')}
  </table></div>
  <p class="muted" style="font-size:var(--fs-xs);margin:8px 4px 0">${t(feedInKind(u) ? 'saldo.tableLegendFeedIn' : 'saldo.tableLegend')}</p>
  ${(() => {
    // v3.15.0 (a4, E49) — die Legende der Vorzeichen bleibt sichtbar; die Erklärungen zur Tabelle (Sonderzahlungen,
    // Rest-Abrechnung, künftige und beendete Verträge) stehen im Aufklapper, beim ersten Aufruf zu
    const parts = [
      showSpecial ? `<p class="muted small" data-role="special-hint">${t('utility.contractsTable.hint')}</p>` : '',
      ...contracts.filter(c => c.rest_of).map(c => `<p class="muted small" data-role="rest-contract-note">${escapeHtml((c.provider || c.tariff_name || '–') + ': ' + restNoteText(c.rest_of, u.consumption_unit))}</p>`),
      anyFuture ? `<p class="muted small" data-role="future-legend">${escapeHtml(t('utility.contractsTable.futureLegend'))}</p>` : '',
      groupContracts(contracts).some(g => g.group === 'past') ? `<p class="fussnote" data-role="past-legend">${escapeHtml(t('utility.contractsTable.pastLegend'))}</p>` : '',
    ].filter(Boolean);
    return parts.length ? foldHtml({ id: 'contracts-notes', level: 3, flat: true, key: 'et.fold.contracts-notes', title: t('utility.tiles.tableNotes'),
      count: tp('utility.tiles.notes', parts.length), role: 'contracts-notes', body: parts.join('') }) : '';
  })()}`;
}

// v2.5.1 — Zelle „Sonderzahlungen": Netto aus Kundensicht. Erhalten (Rück-
// zahlung) zählt positiv, gezahlt (Nach-/Abschlagszahlung) negativ — das ist
// dieselbe Größe, die der Saldo als `special_payment_net` addiert.
// v2.13.0 (Review UI-17) — die Einzelposten zum Aufklappen statt im Tooltip,
// den es auf dem iPhone nicht gibt.
let specialSeq = 0;
function specialCell(c) {
  // v3.4.0 (N1021) — die neueste Zahlung oben, wie die Vertragslisten
  const items = (Array.isArray(c.special_payments) ? [...c.special_payments] : [])
    .sort((a, b) => String(b?.date || '').localeCompare(String(a?.date || '')));
  if (!items.length) return `<td class="num muted special-cell">–</td>`;
  const net = c.special_payment_net || 0;
  const cls = net > 0 ? 'ton-ok' : net < 0 ? 'ton-fehler' : 'muted';
  const sign = net > 0 ? '+' : '';
  const lines = items.map(sp => {
    const received = String(sp.kind).startsWith('rueckzahlung');
    const kind = t(`contracts.kinds.${sp.kind}`);
    const line = `${fmt.date(sp.date)} · ${kind} · ${received ? '+' : '−'}${fmt.eur(sp.amount_eur)}`;
    return sp.note ? `${line} (${sp.note})` : line;
  });
  // v3.15.0 (Feinschliff fs3, fs-F7) — der eine Aufklapper der App (flach, in der Zelle) statt eines <details> mit ▾/▴
  return `<td class="num ${cls} special-cell">
    ${foldHtml({ id: `special-${++specialSeq}-head`, level: 4, flat: true, cls: 'special-details', role: 'special-payments',
      title: `${sign}${fmt.eur(net)}`, count: items.length > 1 ? `(${items.length})` : '',
      body: `<ul class="special-details__list">${lines.map(l => `<li>${escapeHtml(l)}</li>`).join('')}</ul>` })}
  </td>`;
}

// ── Monatstabelle ───────────────────────────────────────────────────
// v3.14.0 — exportiert für den Test der Zeile „Preis fehlt für n Tage“ (tests/browser-render.test.mjs)
// v3.14.0 (Paket D3) — `memberNames` (Map Kennung → Name): Namen der Mitglieder einer Gruppe; ohne die Zähler der Ansicht
export function monthlyTable(monthly, u, hasContracts, memberNames = null) {
  if (!monthly.length) return `<p class="muted" style="padding:16px">${t('utility.monthlyTable.noData')}</p>`;
  const isGas = usesGasFactors(u);
  // v2.13.0 (Review UI-19) — PV: kein Wetterbezug, Einspeisung als Erlös
  // ohne Abschlagsspalten (dort stand nur „–"), Erzeugung ganz ohne Kosten;
  // CO₂ ist bei PV vermieden und steht mit Minus wie in der Kachel
  const pv = isPv(u);
  const feedIn = feedInKind(u);
  const generation = generationKind(u);
  const showCost = !generation;
  const showBalance = hasContracts && !feedIn;
  // v2.16.0 (Review FE-19) — witterungsbereinigt nach dem Heizmodell, bis
  // dahin nur im PDF; die Spalte steht, wo es solche Werte gibt
  const adj = !!u.hgt_relevant && monthly.some(m => m.heat_adjusted != null);
  // v1.6.1 — Fix #14: Verbrauchs-Feldname je nach Utility. Wasser/
  // m³-native Utilities tragen den Wert im Feld `m3`; das `kwh`-
  // Feld ist nach applyUtilityFields leer. Vorher las die m³-Spalte
  // fälschlich `m.kwh` → komplette Wasser-Monatstabelle zeigte 0.
  const consKey = u.consumption_unit === 'kWh' ? 'kwh' : 'm3';
  // v3.9.0 (Skeptiker M9) — abgerechnete Menge neben der Messung, wo die Rest-Abrechnung greift
  const billedCol = monthly.some(m => m.billed_kwh != null);
  const billedOf = (m) => (m.billed_kwh != null ? m.billed_kwh : m[consKey]);
  const sign = v => v > 0 ? '+' : '';
  // v3.9.0 (L6, L7) — Kosten und Abschlag der gemessenen Tage (Rand der Ablesungen,
  // `cost_measured`/`advance_measured_eur`) und der Saldo aufsummiert über den
  // gezeigten Zeitraum: Er beginnt mit dem Jahr bzw. der Abrechnungsperiode, wie
  // Kachel und Abrechnungsjahr; die letzte Zeile ist der Saldo in der Gesamtzeile.
  // Bis v3.8 summierte die Spalte ab Vertragsbeginn über alle Jahre, und die
  // Gesamtzeile zeigte einen anderen Wert als die letzte Zeile.
  const costOf = (m) => (m.cost_measured != null ? m.cost_measured : m.cost);
  const advOf = (m) => (m.advance_measured_eur !== undefined ? m.advance_measured_eur : m.advance_eur);
  let cum = null;
  const cumByYm = new Map();
  for (const m of monthly) {
    const a = advOf(m);
    if (a == null) continue;
    cum = (cum ?? 0) + (Number(costOf(m)) || 0) - (Number(a) || 0);
    cumByYm.set(m.ym, cum);
  }

  const tot = monthly.reduce((s, m) => ({
    days: s.days + (m.days || 0),
    kwh:  s.kwh  + (m.kwh  || 0),
    m3:   s.m3   + (m.m3   || 0),
    cost: s.cost + (costOf(m) || 0),
    co2:  s.co2  + (m.co2_kg || 0),
    adv:  s.adv  + (advOf(m) || 0),
  }), { days: 0, kwh: 0, m3: 0, cost: 0, co2: 0, adv: 0 });
  const yearBal = cum ?? (tot.cost - tot.adv);

  return `<div class="table-wrap"><table class="table">
    <thead><tr>
      <th scope="col">${t('utility.monthlyTable.colMonth')}</th>
      <th scope="col" class="num">${t('utility.monthlyTable.colDays')}</th>
      ${isGas ? '<th scope="col" class="num">m³</th>' : ''}
      <th scope="col" class="num">${u.consumption_unit}</th>
      ${billedCol ? `<th scope="col" class="num" data-role="col-billed">${escapeHtml(t('utility.monthlyTable.colBilled', { unit: u.consumption_unit }))}</th>` : ''}
      ${adj ? `<th scope="col" class="num">${t('utility.monthlyTable.colAdjusted')}${info('weatherAdjusted')}</th>` : ''}
      <th scope="col" class="num">${t('utility.monthlyTable.colPerDay', { unit: u.consumption_unit })}</th>
      ${pv ? '' : `<th scope="col" class="num" title="${t('utility.monthlyTable.colTempTitle')}">${t('utility.monthlyTable.colTemp')}</th>`}
      ${pv ? '' : `<th scope="col" class="num">${t('utility.monthlyTable.colHdd')}${info('hdd')}</th>`}
      ${showCost ? `<th scope="col" class="num">${t('utility.monthlyTable.colPrice', { minor: getCurrencyMinor(), unit: u.consumption_unit })}</th>` : ''}
      ${showCost ? `<th scope="col" class="num">${t(feedIn ? 'utility.monthlyTable.colRevenue' : 'utility.monthlyTable.colCost')}</th>` : ''}
      ${showBalance ? `<th scope="col" class="num col-yellow">${t('utility.monthlyTable.colAdvance')}</th>` : ''}
      ${showBalance ? `<th scope="col" class="num">${t('utility.monthlyTable.colCumBalance')}${info('balance')}</th>` : ''}
      <th scope="col" class="num col-violet">${t(pv ? 'utility.monthlyTable.colCo2Avoided' : 'utility.monthlyTable.colCo2')}</th>
      <th scope="col" class="num col-blue">${t('utility.monthlyTable.colMa3')}${info('movingAverage')}</th>
      <th scope="col" class="num col-yellow">${t('utility.monthlyTable.colMa6')}</th>
    </tr></thead>
    <tbody>
    ${monthly.map(m => {
      const cumView = balanceView(cumByYm.has(m.ym) ? cumByYm.get(m.ym) : null, u, (n) => fmt.num(n, 2), 'stand');   // v3.15.0 (E79)
      // v2.10.0 — Tankbuch: Monate mit geschätzten Tagen (nach dem letzten bekannten Bestand)
      const est = m.estimated_days > 0
        ? ` <span class="muted" title="${escapeHtml(tp('utility.monthlyTable.estimatedTitle', m.estimated_days, { days: m.estimated_days }))}">≈</span>`
        // v3.7.0 (#37) — verteilt statt gemessen; Text auch für Screenreader. v3.9.0 (Skeptiker M9):
        // überbrückt (Stand nur für die Abrechnung) heißt nach dem Wetter verteilt, nicht gleichmäßig
        : isInterpolated(m) || m.bridged ? (() => {
          const title = m.bridged ? t('readingCheck.bridgedTitle') : markTitle(m);
          return ` <span class="muted" data-role="${m.bridged ? 'bridged' : 'interpolated'}" title="${escapeHtml(title)}"><span aria-hidden="true">${MARK}</span><span class="sr-only">${escapeHtml(title)}</span></span>`;
        })() : '';
      // überbrückt: Kosten und Saldo rechnen mit der Menge nach dem Stand, sie steht daneben
      // (gibt es die Spalte „Abgerechnet“ der Rest-Abrechnung, steht sie dort statt daneben)
      const billedQty = m.bridged ? (consKey === 'kwh' ? m.billed_kwh : m.billed_m3) : null;
      const billed = billedQty != null
        ? ` <span class="muted small" data-role="billed-qty">${escapeHtml(t('readingCheck.billedShort', { amount: fmt.int(billedQty) }))}</span>` : '';
      // v2.15.0 (Review FE-08) — Teilmonat mit erfassten Tagen, sichtbar statt im Tooltip
      const part = isPartial(m);
      // v3.14.0 (Paket D3, E20) — Monat einer Gruppe ohne eines ihrer Mitglieder: „unvollständig, ohne …“ (die Summe zählt die übrigen)
      const missing = m.members_missing?.length
        ? `<br><span class="muted small" data-role="members-missing">${escapeHtml(t('utility.monthlyTable.membersMissing',
          { names: m.members_missing.map(id => memberNames?.get(id) || (state.meters || []).find(x => x.id === id)?.name || id).join(', ') }))}</span>` : '';
      return `<tr${part ? ' class="is-partial"' : ''}>
        <td><strong>${fmt.month(m.ym)}</strong>${est}${missing}</td>
        <td class="num">${part ? `${m.days} / ${daysInMonth(m.ym)}` : (m.days || 0)}</td>
        ${isGas ? `<td class="num">${fmt.int(m.m3)}</td>` : ''}
        <td class="num"><strong>${fmt.int(m[consKey])}</strong>${billedCol ? '' : billed}</td>
        ${billedCol ? `<td class="num" data-role="billed">${fmt.int(billedOf(m))}</td>` : ''}
        ${adj ? `<td class="num">${m.heat_adjusted != null ? fmt.int(m.heat_adjusted) : '–'}</td>` : ''}
        <td class="num">${fmt.num(m.kwh_per_day, 1)}</td>
        ${pv ? '' : `<td class="num">${m.avg_temp != null ? fmt.num(m.avg_temp, 1) : '–'}</td>`}
        ${pv ? '' : `<td class="num">${m.hdd != null ? fmt.int(m.hdd) : '–'}</td>`}
        ${showCost ? `<td class="num">${m.working_price_ct != null ? fmt.num(m.working_price_ct, 4) : '–'}</td>` : ''}
        ${showCost ? `<td class="num"><strong>${fmt.num(costOf(m), 2)}</strong>${!feedIn && !m.price_missing && Number(m.price_missing_days) > 0
          // v3.14.0 (E22) — Teilmonat ohne Preis: Kosten der Tage mit Preis, die Tage ohne stehen darunter
          ? `<br><span class="muted small" data-role="price-missing-days">${escapeHtml(tp('priceMissing.days', Number(m.price_missing_days)))}</span>` : ''}${monthlyPriceHtml(m)}</td>` : ''}
        ${showBalance ? `<td class="num col-yellow">${advOf(m) != null ? fmt.num(advOf(m), 2) : '–'}</td>` : ''}
        ${showBalance ? `<td class="num ${cumView ? cumView.cls : 'muted'}" style="font-weight:500">${cumView ? cumView.signed : '–'}</td>` : ''}
        <td class="num col-violet">${fmt.int(m.co2_kg)}</td>
        <td class="num col-blue">${m.ma3 != null ? fmt.int(m.ma3) : '–'}</td>
        <td class="num col-yellow">${m.ma6 != null ? fmt.int(m.ma6) : '–'}</td>
      </tr>`;
    }).join('')}
    </tbody>
    <tfoot><tr>
      <td>${t('utility.monthlyTable.total')}</td>
      <td class="num">${tot.days}</td>
      ${isGas ? `<td class="num">${fmt.int(tot.m3)}</td>` : ''}
      <td class="num">${fmt.int(tot[consKey])}</td>
      ${billedCol ? `<td class="num" data-role="billed-total">${fmt.int(monthly.reduce((a, m) => a + (Number(billedOf(m)) || 0), 0))}</td>` : ''}
      ${adj ? `<td class="num">${monthly.every(m => m.heat_adjusted != null) ? fmt.int(monthly.reduce((a, m) => a + m.heat_adjusted, 0)) : '–'}</td>` : ''}
      <td></td>${pv ? '' : '<td></td><td></td>'}${showCost ? '<td></td>' : ''}
      ${showCost ? `<td class="num">${fmt.num(tot.cost, 2)}</td>` : ''}
      ${showBalance ? `<td class="num col-yellow">${fmt.num(tot.adv, 2)}</td>` : ''}
      ${showBalance ? (() => { const yb = balanceView(yearBal, u, (n) => fmt.num(n, 2), 'stand'); return `<td class="num ${yb ? yb.cls : 'muted'}" style="font-weight:600">${yb ? yb.signed : '–'}</td>`; })() : ''}
      <td class="num">${fmt.int(tot.co2)}</td>
      <td></td><td></td>
    </tr></tfoot>
  </table></div>
  ${showBalance ? `<p class="muted" style="font-size:var(--fs-xs);margin-top:8px">${t('saldo.tableLegend')}</p>` : ''}
  ${monthly.some(m => m.estimated_days > 0) ? `<p class="muted" style="font-size:var(--fs-xs);margin-top:8px">${t('utility.monthlyTable.estimatedLegend')}</p>` : ''}
  ${monthly.some(m => isInterpolated(m) && !m.bridged) ? `<p class="muted" style="font-size:var(--fs-xs);margin-top:8px" data-role="interpolated-legend">${escapeHtml(interpolationLegend(monthly))}</p>` : ''}
  ${(() => {
    // v3.15.0 (F1045) — die Menge der Verträge nach Gradtagzahlen (`billed_by`): sagt, was angewandt ist, nicht die Vorgabe
    const by = distributedBy(monthly);
    if (billedCol && monthly.some(m => m.billed_by === 'degree_days')) {
      return `<p class="fussnote" data-role="billed-legend">${escapeHtml(t(by === 'heat'
        ? 'utility.monthlyTable.billedLegendDegreeDaysWeather' : 'utility.monthlyTable.billedLegendDegreeDays'))}</p>`;
    }
    // v3.14.0 (Paket A1) — Monatswerte nach dem Wetter, Kosten und Saldo nach Tagen (Spalte „Abgerechnet“)
    if (!by || !billedCol) return '';
    return `<p class="muted" style="font-size:var(--fs-xs);margin-top:8px" data-role="weather-legend">${escapeHtml(by === 'heat' ? t('utility.monthlyTable.weatherLegendHeat') : t('utility.monthlyTable.weatherLegendSun'))}</p>`;
  })()}
  ${monthly.some(m => m.bridged) ? `<p class="muted" style="font-size:var(--fs-xs);margin-top:8px" data-role="bridged-legend">${escapeHtml(t(billedCol ? 'readingCheck.bridgedLegendCol' : 'readingCheck.bridgedLegend'))}</p>` : ''}
  ${(() => {
    // Skeptiker R2-9: Reicht die Überbrückung über den Jahreswechsel, verschieben die
    // Monatswerte Verbrauch ins Nachbarjahr, die abgerechnete Menge nicht; ein Satz zum
    // Unterschied der beiden Summen (nur der Anteil der überbrückten Monate)
    const billedQtyOf = (m) => (consKey === 'kwh' ? m.billed_kwh : m.billed_m3);
    const diff = monthly.filter(m => m.bridged)
      .reduce((a, m) => a + (Number(billedQtyOf(m) ?? m[consKey]) || 0) - (Number(m[consKey]) || 0), 0);
    return Math.round(Math.abs(diff)) >= 1
      ? `<p class="muted" style="font-size:var(--fs-xs);margin-top:8px" data-role="bridged-total-note">${escapeHtml(t('readingCheck.bridgedTotalNote',
        { amount: `${fmt.int(Math.abs(diff))} ${u.consumption_unit}` }))}</p>` : '';
  })()}
  ${monthly.some(isPartial) ? `<p class="muted" style="font-size:var(--fs-xs);margin-top:8px">${escapeHtml(t('utility.monthlyTable.partialLegend'))}</p>` : ''}
  ${monthly.some(m => m.members_missing?.length) ? `<p class="fussnote" data-role="members-missing-legend">${escapeHtml(t('utility.monthlyTable.membersMissingLegend'))}</p>` : ''}`;
}

// ── Readings-Tabelle ────────────────────────────────────────────────
// v2.2.0 — auf das gewählte Jahr begrenzt (die Jahres-Pillen steuerten bis
// v2.2.0 nur Chart und Monatstabelle). Mit dem Home-Assistant-Ingest (F1009)
// entstehen tägliche Ablesungen; die ungefilterte Tabelle wuchs auf tausende
// Zeilen und machte die Ansicht unbrauchbar.
// v2.6.0 — Klartext einer Warnung aus ConsumptionService::plausibleReadings()
function warningText(w, u) {
  const base = { date: fmt.date(w.date), counter: fmt.num(w.counter, 1), unit: u.unit };
  if (w.type === 'suspect') return t('utility.warnings.suspect', base);
  if (w.type === 'outlier') return t(w.kind === 'dip' ? 'utility.warnings.dip' : 'utility.warnings.spike', base);
  // v3.12.0 — ein gespeicherter Stand außerhalb von 1900 bis 2100 (etwa Jahr 0001): nicht berücksichtigt
  if (w.type === 'out_of_range') return t('utility.warnings.outOfRange', { ...base, date: String(w.date || ''), min: w.min, max: w.max });
  // v3.12.0 — ein gespeicherter Stand über der Grenze der Eingabe (10¹²): nicht berücksichtigt
  if (w.type === 'counter_out_of_range') return t('utility.warnings.counterOutOfRange', { ...base, counter: w.counter == null ? '?' : String(w.counter), max: fmt.num(w.max, 0) });
  // v3.15.0 (#111, L-Z111d) — Stand am Tauschtag knapp jenseits von End- oder Anfangsstand: zählt, Stand des Tauschs
  // vermutlich gerundet erfasst (MeterService::swapRoundingHints)
  if (w.type === 'swap_rounded') {
    return t(w.kind === 'initial' ? 'utility.warnings.swapInitialRounded' : 'utility.warnings.swapFinalRounded',
      { ...base, swapCounter: fmt.num(w.swap_counter, 1) });
  }
  if (w.type === 'decrease') {
    return t('utility.warnings.decrease', {
      ...base,
      prevDate: fmt.date(w.previous?.date),
      prevCounter: fmt.num(w.previous?.counter, 1),
    });
  }
  return `${base.date}: ${base.counter} ${u.unit}`;
}

// v3.4.0 (N1021) — Leerzustände der Liste: gar keine Ablesung, keine im Jahr
function readingsEmpty(total, year) {
  if (!total) return `<div class="empty" style="padding:32px"><div class="empty-icon" aria-hidden="true">${icon('klemmbrett', { size: 48 })}</div><h2>${t('utility.readingsTable.emptyTitle')}</h2></div>`;
  return `<div class="empty" style="padding:32px">
      <div class="empty-icon" aria-hidden="true">${icon('klemmbrett', { size: 48 })}</div>
      <h2>${t('utility.readingsTable.emptyYear', { year })}</h2>
      <p class="muted">${tp('utility.readingsTable.emptyYearHint', total)}</p>
    </div>`;
}

/** v3.9.0 (ablesung-pruefen) — Satz über der Liste, wenn Stände „nur für die Abrechnung“ zählen. */
function billingOnlyNoteHtml(readings) {
  const n = (readings || []).filter(r => r.is_billing_only).length;
  return n ? `<p class="muted small" data-role="billing-only-note" style="margin:0 4px 8px">${escapeHtml(tp('utility.readingsTable.billingOnlyNote', n))}</p>` : '';
}

/** Tabelle der übergebenen Ablesungen (schon gefiltert, sortiert und ggf. eine Seite). */
function readingsTable(sorted, u, warnByReading = new Map(), checks = state.readingChecks) {
  return `<div class="table-wrap"><table class="table">
    <thead><tr>
      <th scope="col">${t('utility.readingsTable.colDate')}</th>
      <th scope="col" class="num">${t('utility.readingsTable.colCounter')}</th>
      <th scope="col">${t('utility.readingsTable.colNote')}</th>
      <th scope="col"><span class="sr-only">${t('common.actions')}</span></th>
    </tr></thead>
    <tbody>
    ${sorted.map(r => {
      // v2.6.0 — Verdacht (Home Assistant, fallender Stand) und Ausreißer
      const warn = warnByReading.get(r.id);
      // v2.13.0 (Review UI-27) — der Grund zum Antippen statt nur als Tooltip
      // v3.15.0 (Feinschliff, L-Z111e) — ein Stand, der zählt und nur geprüft werden sollte (swap_rounded), heißt
      // „Auffällig“ wie die Befunde der Prüfung, nicht „Unplausibel“
      const warnLabel = t(warningLabelKey(warn));
      const flag = r.is_suspect
        ? `<span class="status-pill suspect">${t('utility.readingsTable.suspect')}</span>${infoNote(t('utility.readingsTable.suspect'), t('utility.readingsTable.suspectTitle'))}`
        : warn ? `<span class="status-pill implausible" data-warning="${escapeHtml(warn.type)}">${warnLabel}</span>${infoNote(warnLabel, warningText(warn, u))}` : '';
      // v3.9.0 (ablesung-pruefen) — prüfen, doppelt, nur für die Abrechnung, geprüft
      const check = checks?.byReading?.get(r.id);
      const dup = checks?.duplicate?.has(r.id);
      const marks = [
        check ? `<span class="status-pill implausible" data-role="reading-check-pill">${t('utility.readingsTable.check')}</span>${infoNote(readingCheckTitle(check), readingCheckLines(check).join(' '))}` : '',
        dup ? `<span class="status-pill implausible" data-role="reading-duplicate-pill">${t('utility.readingsTable.duplicate')}</span>${infoNote(t('utility.readingsTable.duplicate'), t('utility.readingsTable.duplicateTitle'))}` : '',
        r.is_billing_only ? `<span class="status-pill" data-role="billing-only-pill">${t('utility.readingsTable.billingOnly')}</span>${infoNote(t('utility.readingsTable.billingOnly'), t('utility.readingsTable.billingOnlyTitle'))}` : '',
        r.is_verified && !check ? `<span class="status-pill" data-role="verified-pill">${t('utility.readingsTable.verified')}</span>${infoNote(t('utility.readingsTable.verified'), t('utility.readingsTable.verifiedTitle'))}` : '',
      ].filter(Boolean).join(' ');
      return `<tr data-reading-id="${escapeHtml(r.id)}"${r.is_suspect || warn || check || dup ? ' class="row--flagged"' : ''}>
      <td><strong>${fmt.date(r.date)}</strong> ${r.is_future ? `<span class="status-pill future">${t('utility.readingsTable.future')}</span>` : ''} ${r.is_estimated ? `<span class="status-pill" style="background:var(--c-yellow-soft);color:var(--c-yellow)">${t('utility.readingsTable.estimated')}</span>` : ''} ${flag} ${marks}</td>
      <td class="num">${fmt.num(r.counter, 1)} ${u.unit}</td>
      <td class="muted" style="font-size:var(--fs-xs)">${escapeHtml(r.note || '')}</td>
      <td style="text-align:right;white-space:nowrap">
        ${r.attachment_id ? `<button class="icon-btn icon-btn--thumb" data-action="view-photo" data-id="${escapeHtml(r.id)}" title="${t('readingsEntry.photo.view')}" aria-label="${t('readingsEntry.photo.view')}"><img class="reading-thumb" src="${escapeHtml(api.attachmentUrl(r.attachment_id))}" alt="" loading="lazy" decoding="async"></button>` : ''}
        ${!r.attachment_id && !r.is_future ? `<button class="icon-btn" data-action="add-photo" data-id="${escapeHtml(r.id)}" title="${escapeHtml(t('utility.photo.add'))}" aria-label="${escapeHtml(t('utility.photo.add'))}">${icon('kamera')}</button>` : ''}
        ${r.is_suspect ? `<button class="icon-btn" data-action="confirm-reading" data-id="${escapeHtml(r.id)}" title="${t('utility.readingsTable.confirmReading')}" aria-label="${t('utility.readingsTable.confirmReading')}">${icon('aufgaben')}</button>` : ''}
        ${check ? `<button class="icon-btn" data-action="verify-reading" data-id="${escapeHtml(r.id)}" title="${escapeHtml(tp('readingCheck.verify', check.reading_ids?.length || 1))}" aria-label="${escapeHtml(tp('readingCheck.verify', check.reading_ids?.length || 1))}">${icon('aufgaben')}</button>` : ''}
        <button class="icon-btn" data-action="edit-reading" data-id="${escapeHtml(r.id)}" title="${t('utility.readingsTable.edit')}" aria-label="${t('utility.readingsTable.edit')}">${icon('stift')}</button>
        <button class="icon-btn" data-action="delete-reading" data-id="${escapeHtml(r.id)}" title="${t('utility.readingsTable.delete')}" aria-label="${t('utility.readingsTable.delete')}">${icon('eimer')}</button>
      </td>
    </tr>`;
    }).join('')}
    </tbody>
  </table></div>`;
}

// ── v3.1.0 (H3, B2) — Verbrauch je Zeitraum ──────────────────────────
// ── v3.4.0 (N1021) — Liste der Ablesungen bzw. Zeiträume ────────────
// Jahr direkt in der Karte (mit „Alle Jahre“), Anzahl im Jahr und gesamt,
// Blättern ab mehr als 50 Zeilen (Tagesdaten aus Home Assistant oder evcc),
// „nur auffällige“, damit PRÜFEN/UNPLAUSIBEL nicht auf Seite 7 verschwinden.

/** Kleine Jahreswahl der Karte: neueste Jahre zuerst, dazu „Alle Jahre“. */
function listYearSelect(years, yr) {
  if (!years.length) return '';
  const opts = [...years].sort((a, b) => b - a)
    .map(y => `<option value="${y}"${!state.listAllYears && y === yr ? ' selected' : ''}>${y}</option>`).join('');
  return `<select class="select list-year" data-role="list-year" aria-label="${escapeHtml(t('utility.list.yearLabel'))}">${opts}
    <option value="all"${state.listAllYears ? ' selected' : ''}>${escapeHtml(t('utility.list.allYears'))}</option></select>`;
}

/** „10 in 2026 · 43 gesamt“, bei „Alle Jahre“ nur die Gesamtzahl. */
function listCountText(inYear, total, yr) {
  const all = tp('utility.list.countTotal', total);
  return escapeHtml(state.listAllYears ? all : `${tp('utility.list.countInYear', inYear, { year: yr })} · ${all}`);
}

/**
 * Liste zeichnen und bedienen. Blättern und Filter zeichnen nur die Liste neu;
 * die Zeilenaktionen hängen deshalb an der Liste, nicht an jeder Zeile.
 */
function wireList(container, { u, meter, isPeriod, rows, total, yr, readings, periods, warnByReading }) {
  const card = container.querySelector('[data-role="list-card"]');
  const body = card?.querySelector('[data-role="list-body"]');
  if (!body) return;
  const listKey = isPeriod ? PERIODS_PAGER : READINGS_PAGER;
  // v3.9.0 (ablesung-pruefen) — „nur auffällige“ zeigt auch „prüfen“ und „doppelt“
  const checks = state.readingChecks;
  const flagged = (r) => !isPeriod && (r.is_suspect || warnByReading.has(r.id) || !!checks?.byReading?.has(r.id) || !!checks?.duplicate?.has(r.id));
  const sorted = isPeriod
    ? [...rows].sort((a, b) => b.from.localeCompare(a.from))
    : [...rows].sort((a, b) => b.date.localeCompare(a.date));
  const nFlagged = sorted.filter(flagged).length;
  if (!nFlagged) state.list.flaggedOnly = false;

  const draw = () => {
    const shown = state.list.flaggedOnly ? sorted.filter(flagged) : sorted;
    const p = paginate(shown, { page: state.list.page, size: pageSize(listKey) });
    state.list.page = p.page;
    const filter = nFlagged && (state.list.flaggedOnly || sorted.length > PAGER_THRESHOLD)
      ? `<label class="settings-field__check list-filter"><input type="checkbox" data-role="flagged-only"${state.list.flaggedOnly ? ' checked' : ''}> ${escapeHtml(tp('utility.readingsTable.onlyFlagged', nFlagged))}</label>`
      : '';
    const table = isPeriod ? periodsTable(p.items, u)
      : (p.items.length ? readingsTable(p.items, u, warnByReading) : readingsEmpty(total, yr));
    body.innerHTML = filter + table + pagerHtml(p, { listKey });
    wirePager(body, p, { listKey, onChange: ({ page }) => { state.list.page = page; draw(); } });
    body.querySelector('[data-role="flagged-only"]')?.addEventListener('change', (ev) => {
      state.list.flaggedOnly = ev.target.checked;
      state.list.page = 1;
      draw();
      body.querySelector('[data-role="flagged-only"]')?.focus();
    });
  };
  draw();

  card.querySelector('[data-role="list-year"]')?.addEventListener('change', (ev) => {
    const v = ev.target.value;
    state.listAllYears = v === 'all';
    if (v !== 'all') state.yearByUtility[u.key] = Number(v);
    rerender(container);
  });

  body.addEventListener('click', async (ev) => {
    const btn = ev.target.closest('[data-action]');
    if (!btn || !body.contains(btn)) return;
    const id = btn.getAttribute('data-id');
    switch (btn.getAttribute('data-action')) {
      case 'edit-reading':
        openReadingModal(container, u, meter, readings.find(r => r.id === id), readings);
        break;
      // v3.9.0 (ablesung-pruefen) — „Stand ist richtig“ für den ganzen Befund (Block), mit Rückgängig
      case 'verify-reading': {
        const c = checks?.byReading?.get(id);
        btn.disabled = true;
        if (!await markReadings({ utility: u.key, ids: c?.reading_ids || [id], flag: 'is_verified', onChange: () => rerender(container) })) btn.disabled = false;
        break;
      }
      // v3.1.0 (H2, MKT-08) — Foto zur Ablesung groß ansehen, entfernen
      case 'view-photo': {
        const reading = readings.find(r => r.id === id);
        if (!reading?.attachment_id) return;
        const m = openModal({
          title: `${t('readingsEntry.photo.alt')} · ${fmt.date(reading.date)}`,
          size: 'lg',
          body: `<img class="photo-lightbox" src="${escapeHtml(api.attachmentUrl(reading.attachment_id))}" alt="${escapeHtml(t('readingsEntry.photo.alt'))} ${escapeHtml(fmt.date(reading.date))}">`,
          footer: `<a class="btn btn--ghost" href="${escapeHtml(api.attachmentUrl(reading.attachment_id))}" target="_blank" rel="noopener">${t('utility.photo.open')}</a>
            <button type="button" class="btn btn--danger" data-action="photo-remove">${t('readingsEntry.photo.remove')}</button>`,
        });
        m.modalEl.querySelector('[data-action="photo-remove"]').addEventListener('click', guardSubmit(m.modalEl.querySelector('[data-action="photo-remove"]'), async () => {
          try {
            await api.updateReading(u.key, reading.id, { attachment_id: null });
            m.close(true);
            toastOk(t('utility.photo.removed'));
            rerender(container);
          } catch (e) { toastErr(e.message); }
        }));
        break;
      }
      // v3.15.0 (#93) — Foto an einen gespeicherten Stand hängen (nach CSV-Import oder ohne Foto erfasst): nur das
      // Foto, Notiz, „geschätzt“ und Herkunft bleiben; die Texterkennung prüft den Stand gegen, ändert ihn nicht
      case 'add-photo': {
        const reading = readings.find(r => r.id === id);
        if (!reading || reading.attachment_id) return;
        const settings = (await getSettings().catch(() => null)) || {};
        openReadingPhotoDialog({
          u, reading,
          ocrOn: !!String(settings.ocr_endpoint || '').trim(),
          onSaved: () => rerender(container),
          onEdit: (fresh) => openReadingModal(container, u, meter, fresh || reading, readings),
        });
        break;
      }
      // v2.6.0 — Verdacht aus Home Assistant bestätigen: Der Stand zählt wieder.
      case 'confirm-reading':
        try {
          await api.updateReading(u.key, id, { is_suspect: false });
          toastOk(t('utility.toast.readingConfirmed'));
          rerender(container);
        } catch (e) { toastErr(e.message); }
        break;
      case 'delete-reading': {
        const reading = readings.find(r => r.id === id);
        const ok = await confirmModal({
          message: t('utility.confirm.deleteReading', { date: fmt.date(reading?.date) }),
          confirmLabel: t('utility.readingsTable.delete'), danger: true,
        });
        if (!ok) return;
        try { await api.deleteReading(u.key, id); toastOk(t('utility.toast.readingDeleted')); rerender(container); }
        catch (e) { toastErr(e.message); }
        break;
      }
      // v3.1.0 (H3, B2) — Zeiträume bearbeiten, löschen
      case 'edit-period':
        openPeriodModal(container, u, meter, periods.find(p => p.id === id), periods);
        break;
      case 'delete-period': {
        const p = periods.find(x => x.id === id);
        const ok = await confirmModal({
          message: t('utility.periods.confirmDelete', { from: fmt.date(p?.from), to: fmt.date(p?.to) }),
          confirmLabel: t('utility.readingsTable.delete'), danger: true,
        });
        if (!ok) return;
        try { await api.deletePeriod(u.key, p.id); toastOk(t('utility.periods.deleted')); rerender(container); }
        catch (e) { toastErr(e.message); }
        break;
      }
      default:
    }
  });
}

// v3.4.0 (N1021) — bekommt die Zeilen schon gefiltert und sortiert (Jahr bzw. „Alle Jahre“, Seite)
function periodsTable(list, u) {
  const unitOf = (p) => p.value_unit === 'meter' ? u.unit : (u.consumption_unit || u.unit);
  if (!list.length) {
    return `<div class="empty" style="padding:32px"><div class="empty-icon" aria-hidden="true">${icon('kalender', { size: 48 })}</div><h2>${t('utility.periods.empty')}</h2>
      <p class="muted">${t('utility.periods.emptyHint')}</p></div>`;
  }
  return `<div class="table-wrap"><table class="table">
    <thead><tr>
      <th scope="col">${t('utility.periods.colPeriod')}</th>
      <th scope="col" class="num">${t('utility.periods.colValue', { unit: '' }).trim()}</th>
      <th scope="col">${t('utility.periods.colReference')}</th>
      <th scope="col">${t('utility.readingsTable.colNote')}</th>
      <th scope="col"><span class="sr-only">${t('common.actions')}</span></th>
    </tr></thead>
    <tbody>${list.map(p => {
      const ref = p.reference || {};
      const refs = ['prev_month', 'prev_year_month', 'average_user'].filter(k => ref[k] != null)
        .map(k => `${escapeHtml(t('utility.periods.ref.' + k))}: ${fmt.num(ref[k], 1)}`).join(' · ');
      return `<tr data-period-id="${escapeHtml(p.id)}">
        <td><strong>${fmt.date(p.from)} – ${fmt.date(p.to)}</strong> ${p.is_estimated ? `<span class="status-pill" style="background:var(--c-yellow-soft);color:var(--c-yellow)">${t('utility.readingsTable.estimated')}</span>` : ''}</td>
        <td class="num">${fmt.num(p.value, 1)} ${escapeHtml(unitOf(p))}</td>
        <td class="muted" style="font-size:var(--fs-xs)">${refs}</td>
        <td class="muted" style="font-size:var(--fs-xs)">${escapeHtml(p.note || '')}</td>
        <td style="text-align:right;white-space:nowrap">
          <button class="icon-btn" data-action="edit-period" data-id="${escapeHtml(p.id)}" title="${t('utility.readingsTable.edit')}" aria-label="${t('utility.readingsTable.edit')}">${icon('stift')}</button>
          <button class="icon-btn" data-action="delete-period" data-id="${escapeHtml(p.id)}" title="${t('utility.readingsTable.delete')}" aria-label="${t('utility.readingsTable.delete')}">${icon('eimer')}</button>
        </td>
      </tr>`;
    }).join('')}</tbody>
  </table></div>`;
}

// v3.1.0 (H4, CALC-27) — „CO₂-Preis im Jahr": steckt im Arbeitspreis, kein Aufschlag
export function co2CostCard(row, c, year) {   // v3.15.0 (co2) — exportiert für tests/co2-ets1.test.mjs
  const src = t('co2cost.source.' + row.source);
  // v3.15.0 (co2) — Fernwärme aus einer Anlage im EU-ETS 1 (Angabe am Vertrag): Preis je Jahr der Rechnung, eigenes ⓘ;
  // ohne Angabe die Spanne bis zu diesem Preis; Rechnungen ohne CO₂-Betrag: der gerechnete Teil
  const ets = row.heat_ets1 === 'yes' && row.ets1_price ? row.ets1_price : null;
  const priceInfo = ets
    ? countryInfo('co2_price_heat', { term: t('countryValue.term.co2PriceHeat'), year: ets.invoice_year })
    : countryInfo('co2_price', { term: t('co2cost.price'), year });
  const notes = [
    ets ? t('co2cost.ets1.yes', { year: ets.invoice_year }) + (ets.assumed ? ' ' + t('co2cost.ets1.assumed', { year: ets.invoice_year }) : '') : '',
    !ets && c.price?.assumed ? t('co2cost.priceAssumed') : '',
    row.estimated_emissions_kg > 0 ? t('co2cost.estimatedPart', { kg: fmt.num(row.estimated_emissions_kg, 0) }) : '',
  ].filter(Boolean);
  const range = row.heat_ets1 === 'unknown' && Array.isArray(row.range_eur_gross) ? row.range_eur_gross : null;
  return `<div class="card">
    <h2 class="card__title">${escapeHtml(t('co2cost.title', { year }))}${info('co2Price')}</h2>
    <div class="kpi-grid">
      <div class="kpi"><div class="kpi__label">${t('co2cost.amount')}${countryInfo('vat', { term: t('countryValue.term.vat'), year, utility: row.utility })}</div><div class="kpi__value">${fmt.eur(row.cost_eur_gross)}</div></div>
      <div class="kpi"><div class="kpi__label">${t('co2cost.perKwh')}</div><div class="kpi__value">${unitHtml(fmt.num(row.ct_per_kwh, 2), `${getCurrencyMinor()}/kWh`)}</div></div>
      <div class="kpi"><div class="kpi__label">${t('co2cost.emissions')}</div><div class="kpi__value">${unitHtml(fmt.num(row.emissions_kg, 0), 'kg')}</div></div>
      <div class="kpi"><div class="kpi__label">${t('co2cost.price')}${priceInfo}</div><div class="kpi__value">${unitHtml(fmt.num(row.price_eur_t, Number.isInteger(row.price_eur_t) ? 0 : 2), `${getCurrencySymbol()}/t`)}</div></div>
    </div>
    <p class="muted small">${escapeHtml(t('co2cost.netNote', { net: fmt.eur(row.cost_eur_net) }))} ${escapeHtml(src)}${row.approx ? ' ' + escapeHtml(t('co2cost.approx')) : ''}${notes.map(n => ' ' + escapeHtml(n)).join('')}</p>
    ${range ? `<p class="small" data-role="co2-ets1-unknown">${t('co2cost.ets1.unknown', { min: escapeHtml(fmt.eur(range[0])), max: escapeHtml(fmt.eur(range[1])) })}${row.ets1_price?.assumed ? ' ' + escapeHtml(t('co2cost.ets1.assumed', { year: row.ets1_price.invoice_year })) : ''}</p>` : ''}
  </div>`;
}

// v3.1.0 (H3, CALC-28) — Warmwasserzähler: Wärme als Rechenwert nach HeizkostenV § 9
// v3.1.0 (H6, MKT-14) — Ladestrom-Nachweis (BMF-Schreiben vom 11.11.2025): Jahr,
// Methode (Vertragspreis mit anteiligem Grundpreis oder Pauschale), CSV und PDF
async function loadEvReport(container, meter, year, method = 'contract', flat = '') {
  const el = container.querySelector('[data-role="ev-report"]');
  if (!el) return;
  let r = null, err = null;
  try { r = await api.evReport(meter.id, year, method, flat); } catch (e) { err = e.message; }
  const now = new Date().getFullYear();
  el.innerHTML = `<div class="card">
    <h2 class="card__title">${escapeHtml(t('evReport.title'))}</h2>
    <p class="muted small">${escapeHtml(t('evReport.intro'))}</p>
    <div class="form-row">
      <div class="field"><label for="ev-year">${t('evReport.year')}</label>
        <select class="select" id="ev-year">${[now, now - 1, now - 2, now - 3].map(y => `<option value="${y}" ${y === year ? 'selected' : ''}>${y}</option>`).join('')}</select></div>
      <div class="field"><label for="ev-method">${t('evReport.methodLabel')}</label>
        <select class="select" id="ev-method">${['contract', 'flat'].map(m => `<option value="${m}" ${m === method ? 'selected' : ''}>${escapeHtml(t('evReport.method.' + m))}</option>`).join('')}</select></div>
      <div class="field" ${method === 'flat' ? '' : 'hidden'}><label for="ev-flat">${t('evReport.flatLabel')}${countryInfo('ev_flat_rate', { term: t('evReport.method.flat'), year })}</label>
        <input class="input" id="ev-flat" type="text" inputmode="decimal" autocomplete="off" value="${escapeHtml(flat !== '' ? formatForInput(Number(flat)) : formatForInput(r?.flat_ct))}"></div>
    </div>
    ${err ? `<p class="infobox infobox--info">${escapeHtml(err)}</p>` : `
      <p><strong>${escapeHtml(t('evReport.summary', { kwh: fmt.num(r.total.kwh, 0), amount: fmt.eur(r.total.amount_eur) }))}</strong></p>
      ${r.price_missing ? `<p class="muted small">${escapeHtml(t('evReport.priceMissing'))}</p>` : ''}
      <div class="form-actions">
        <a class="btn btn--ghost btn--sm" href="${escapeHtml(api.evReportUrl(meter.id, year, method, flat, 'csv'))}" download>${escapeHtml(t('evReport.downloadCsv'))}</a>
        <a class="btn btn--ghost btn--sm" href="${escapeHtml(api.evReportUrl(meter.id, year, method, flat, 'pdf'))}" target="_blank" rel="noopener">${escapeHtml(t('evReport.downloadPdf'))}</a>
      </div>`}
    <p class="muted small">${escapeHtml(t('evReport.disclaimer'))}</p>
  </div>`;
  const reload = () => {
    const raw = el.querySelector('#ev-flat')?.value.trim() || '';
    const n = raw === '' ? '' : parseDecimal(raw);
    loadEvReport(container, meter, Number(el.querySelector('#ev-year').value), el.querySelector('#ev-method').value, n == null ? '' : String(n));
  };
  el.querySelector('#ev-year').addEventListener('change', reload);
  el.querySelector('#ev-method').addEventListener('change', reload);
  el.querySelector('#ev-flat')?.addEventListener('change', reload);
}

// v3.2.0 (F1022) — Ladevorgänge aus evcc: Monatssummen mit Sonnenanteil und dem
// Preis, den evcc ausgewiesen hat; Übernahme per CSV-Export oder Abruf im
// Heimnetz, jeweils mit Vorschau. Der Energietracker steuert nichts — er
// rechnet nach, was evcc (oder Home Assistant) gesteuert hat.
async function loadEvcc(container, meter, year, my) {
  const el = container.querySelector('[data-role="evcc"]');
  if (!el) return;
  const [res, settings] = await Promise.all([api.evSessions(meter.id, year).catch(() => null), getSettings().catch(() => ({}))]);
  if (my !== rerenderSeq) return;
  const months = Object.entries(res?.monthly || {});
  const sum = months.reduce((a, [, m]) => ({ kwh: a.kwh + m.kwh, solar: a.solar + m.solar_kwh, n: a.n + m.sessions,
    price: m.price_eur == null ? a.price : (a.price ?? 0) + m.price_eur }), { kwh: 0, solar: 0, n: 0, price: null });
  const hasEndpoint = !!String(settings?.evcc_endpoint || '').trim();
  el.innerHTML = `<div class="card">
    <h2 class="card__title">${escapeHtml(t('evcc.title', { year }))}</h2>
    <p class="muted small">${escapeHtml(t('evcc.intro'))}</p>
    ${months.length ? `
      <p><strong>${escapeHtml(tp('evcc.summary', sum.n, { kwh: fmt.num(sum.kwh, 0), solar: fmt.pct(sum.kwh > 0 ? sum.solar / sum.kwh : 0, 0) }))}</strong>
        ${sum.price != null ? ` · ${escapeHtml(t('evcc.priceTotal', { amount: fmt.eur(sum.price) }))}` : ''}</p>
      <div class="table-wrap"><table class="table table--compact">
        <thead><tr><th>${escapeHtml(t('evcc.col.month'))}</th><th class="num">${escapeHtml(t('evcc.col.sessions'))}</th>
          <th class="num">kWh</th><th class="num">${escapeHtml(t('evcc.col.solar'))}</th><th class="num">${escapeHtml(t('evcc.col.price'))}</th></tr></thead>
        <tbody>${months.map(([ym, m]) => `<tr><td>${escapeHtml(fmt.month(ym))}</td><td class="num">${fmt.int(m.sessions)}</td>
          <td class="num">${fmt.num(m.kwh, 1)}</td><td class="num">${m.solar_pct == null ? '–' : fmt.pct(m.solar_pct / 100, 0)}</td>
          <td class="num">${m.price_eur == null ? '–' : fmt.eur(m.price_eur)}</td></tr>`).join('')}</tbody>
      </table></div>` : `<p class="muted">${escapeHtml(t('evcc.empty', { year }))}</p>`}
    <div class="fgrid">
      <div class="field"><label for="evcc-counters">${escapeHtml(t('evcc.countersLabel'))}</label>
        <select class="select" id="evcc-counters">${['auto', 'energy', 'none'].map(c => `<option value="${c}">${escapeHtml(t('evcc.counters.' + c))}</option>`).join('')}</select></div>
      <div class="field">
        <div class="field__actions">
          <label class="btn btn--ghost">${escapeHtml(t('evcc.chooseCsv'))}<input type="file" id="evcc-file" accept=".csv,text/csv" hidden></label>
          ${hasEndpoint ? `<button type="button" class="btn btn--ghost" id="evcc-sync">${escapeHtml(t('evcc.sync'))}</button>` : ''}
        </div>
      </div>
    </div>
    <p class="muted small">${escapeHtml(t(hasEndpoint ? 'evcc.syncHint' : 'evcc.noEndpoint'))}
      <a href="${escapeHtml(docUrl('evcc'))}">${escapeHtml(t('common.guide'))}</a></p>
  </div>`;

  // Vorschau (Trockenlauf) → bestätigen → übernehmen. Mehrere Ladepunkte mit
  // Zählerständen: erst den Ladepunkt dieses Zählers wählen (Stände gehören
  // zu genau einer Wallbox)
  const run = async (call) => {
    const counters = el.querySelector('#evcc-counters').value;
    let p, loadpoint = null;
    try { p = await call({ dryRun: true, counters }); }
    catch (e) {
      if (e.code !== 'errors.evcc.loadpointNeeded') { toastErr(e.message); return; }
      try {
        const names = (await call({ dryRun: true, counters: 'none' })).loadpoints || [];
        loadpoint = await pickLoadpoint(names);
        if (loadpoint == null) return;
        p = await call({ dryRun: true, counters, loadpoint });
      } catch (e2) { toastErr(e2.message); return; }
    }
    const lines = [
      tp('evcc.preview.sessions', p.sessions, { from: fmt.date(p.from), to: fmt.date(p.to), kwh: fmt.num(p.charged_kwh, 1) }),
      p.counter_source === 'none' ? t('evcc.preview.noReadings') : tp('evcc.preview.readings.' + p.counter_source, p.readings),
    ];
    if (p.replaces) lines.push(tp('evcc.preview.replaces', p.replaces));
    if (p.running) lines.push(t('evcc.preview.running'));
    if (loadpoint) lines.push(t('evcc.preview.onlyLoadpoint', { name: loadpoint }));
    else if ((p.loadpoints || []).length > 1) lines.push(t('evcc.preview.loadpoints', { names: p.loadpoints.join(', ') }));
    if (!await confirmModal({ title: t('evcc.preview.title'), message: lines.join(' '), confirmLabel: t('evcc.preview.apply') })) return;
    try {
      const r = await call({ counters, loadpoint });
      toastOk(tp('evcc.done', r.sessions));
      rerender(container);
    } catch (e) { toastErr(e.message); }
  };
  el.querySelector('#evcc-file').addEventListener('change', async (ev) => {
    const file = ev.target.files?.[0];
    if (!file) return;
    const text = await file.text();
    ev.target.value = '';
    run(opts => api.importEvcc(meter.id, text, opts));
  });
  el.querySelector('#evcc-sync')?.addEventListener('click', () => run(opts => api.syncEvcc(meter.id, opts)));
}

/** Ladepunkt wählen (F1022) — null bei Abbruch. */
function pickLoadpoint(names) {
  const ctrl = openModal({
    title: t('evcc.pick.title'),
    body: `<p class="muted">${escapeHtml(t('evcc.pick.hint'))}</p>
      <div class="field"><label for="evcc-lp">${escapeHtml(t('evcc.pick.label'))}</label>
      <select class="select" id="evcc-lp">${names.map(n => `<option value="${escapeHtml(n)}">${escapeHtml(n)}</option>`).join('')}</select></div>`,
    footer: `<button type="button" class="btn btn--ghost" data-act="cancel">${escapeHtml(t('common.cancel'))}</button>
      <button type="button" class="btn btn--primary" data-act="ok">${escapeHtml(t('evcc.pick.ok'))}</button>`,
    onMount({ modalEl, close }) {
      modalEl.querySelector('[data-act="cancel"]').addEventListener('click', () => close(null));
      modalEl.querySelector('[data-act="ok"]').addEventListener('click', () => close(modalEl.querySelector('#evcc-lp').value));
    },
  });
  // Escape, Zurück oder Abbrechen: null
  return ctrl.closedPromise.then(v => (typeof v === 'string' && v !== '' ? v : null));
}

// v3.1.0 (H7, MKT-18) — Jahresarbeitszahl: Wärme ÷ Strom der Wärmepumpe
export function heatPumpCardHtml(p, ref, year) {
  if (!p) return `<div class="card"><h2 class="card__title">${escapeHtml(t('heatPump.title', { year }))}${info('jaz')}</h2>
    <p class="muted">${escapeHtml(t('heatPump.noHeatMeter'))}</p></div>`;
  return `<div class="card">
    <h2 class="card__title">${escapeHtml(t('heatPump.title', { year }))}${info('jaz')}</h2>
    ${p.jaz != null ? `
      <div class="kpi-grid">
        <div class="kpi"><div class="kpi__label">${escapeHtml(t('heatPump.jaz'))}</div><div class="kpi__value">${fmt.num(p.jaz, 1)}</div>
          <div class="kpi__sub">${escapeHtml(tp('heatPump.coverage', p.months_covered))}</div></div>
        ${p.jaz_heating_season != null ? `<div class="kpi"><div class="kpi__label">${escapeHtml(t('heatPump.season'))}</div><div class="kpi__value">${fmt.num(p.jaz_heating_season, 1)}</div></div>` : ''}
        <div class="kpi"><div class="kpi__label">${escapeHtml(t('heatPump.energy'))}</div><div class="kpi__value">${fmt.int(p.heat_kwh)} / ${unitHtml(fmt.int(p.elec_kwh), 'kWh')}</div></div>
      </div>
      <div class="table-wrap"><table class="table table--compact"><thead><tr>
        <th scope="col">${escapeHtml(t('heatPump.month'))}</th><th scope="col" class="num">${escapeHtml(t('heatPump.heat'))}</th>
        <th scope="col" class="num">${escapeHtml(t('heatPump.elec'))}</th><th scope="col" class="num">${escapeHtml(t('heatPump.cop'))}</th></tr></thead>
        <tbody>${p.months.map(m => `<tr${m.estimated ? ' data-estimated="1"' : ''}><td>${escapeHtml(fmt.month(m.ym))}</td><td class="num">${fmt.int(m.heat_kwh)}</td>
          <td class="num">${m.estimated ? '≈ ' : ''}${fmt.int(m.elec_kwh)}</td><td class="num">${m.cop != null ? fmt.num(m.cop, 1) : '–'}</td></tr>`).join('')}</tbody>
      </table></div>
      ${p.months.some(m => m.estimated) ? `<p class="muted small" data-role="hp-estimated">${escapeHtml(t('heatPump.cascadeEstimated'))}</p>` : ''}` : `<p class="muted">${escapeHtml(t(p.linked ? 'heatPump.noOverlap' : 'heatPump.notLinked'))}</p>`}
    <p class="muted small">${escapeHtml(t('heatPump.reference', { air: fmt.num(ref?.air_water ?? 3.4, 1), ground: fmt.num(ref?.ground_water ?? 4.3, 1) }))}</p>
  </div>`;
}

// v3.1.0 (H7, CALC-29) — PV: Speicher, Amortisation, Annahme Balkonkraftwerk, § 51 EEG
function pvExtrasHtml(pv, year) {
  if (!pv) return '';
  const y = (pv.yearly || []).find(x => x.year === year);
  const parts = [];
  if (y?.battery) {
    const b = y.battery;
    parts.push(`<div class="card"><h2 class="card__title">${escapeHtml(t('pv.battery.title', { year }))}</h2>
      <div class="kpi-grid">
        <div class="kpi"><div class="kpi__label">${escapeHtml(t('pv.battery.charged'))}</div><div class="kpi__value">${unitHtml(fmt.int(b.charged_kwh), 'kWh')}</div></div>
        <div class="kpi"><div class="kpi__label">${escapeHtml(t('pv.battery.discharged'))}</div><div class="kpi__value">${unitHtml(fmt.int(b.discharged_kwh), 'kWh')}</div></div>
        ${b.efficiency_pct != null ? `<div class="kpi"><div class="kpi__label">${escapeHtml(t('pv.battery.efficiency'))}</div><div class="kpi__value">${fmt.num(b.efficiency_pct, 0)} %</div>
          <div class="kpi__sub">${escapeHtml(t('pv.battery.losses', { kwh: fmt.int(b.losses_kwh) }))}</div></div>` : ''}
        ${b.full_cycles != null ? `<div class="kpi"><div class="kpi__label">${escapeHtml(t('pv.battery.cycles'))}</div><div class="kpi__value">${fmt.num(b.full_cycles, 0)}</div></div>` : ''}
      </div></div>`);
  }
  // v3.10.0 (#40) — Einspeisung in der Kaskade: selbst genutzter Sonnenstrom je Strang
  const c = y?.cascade;
  if (c && c.months > 0) {
    // v3.10.0 (Skeptiker M5) — aus verteilten Monaten ist die Aufteilung geschätzt: ≈ und ein Satz
    const est = (c.interpolated_months || 0) > 0;
    const kpi = (st) => `<div class="kpi" data-strand="${escapeHtml(st.position)}"><div class="kpi__label">${escapeHtml(t(`meters.roles.strom.${st.role}`))}</div>
        <div class="kpi__value">${(st.estimated_months || 0) > 0 ? '≈ ' : ''}${unitHtml(fmt.int(st.kwh), 'kWh')}</div><div class="kpi__sub">${escapeHtml(st.name)}</div></div>`;
    parts.push(`<div class="card" data-role="pv-cascade"><h2 class="card__title">${escapeHtml(t('pv.cascade.title', { year }))}</h2>
      <div class="kpi-grid">${c.strands.map(kpi).join('')}</div>
      <p class="muted small">${escapeHtml(t('pv.cascade.hint'))} ${escapeHtml(tp('pv.cascade.months', c.months, { n: c.months }))}${est
        ? ` <span data-role="pv-cascade-estimated">${escapeHtml(tp('pv.cascade.estimated', c.interpolated_months, { n: c.interpolated_months }))}</span>` : ''}</p>
      ${(c.inconsistent_months || []).length ? `<p class="infobox infobox--achtung small">${escapeHtml(t('pv.cascade.inconsistent', { list: c.inconsistent_months.map(ym => fmt.month(ym)).join(', ') }))}</p>` : ''}
    </div>`);
  }
  const p = pv.payback;
  // v3.15.0 (F1052) — beim Balkonkraftwerk ohne Einspeisezähler stehen Amortisation und Annahme oben (plugInPaybackHtml)
  if (p && !pv.plug_in) parts.push(paybackCardHtml(p));
  if (pv.self_consumption_assumed_pct != null && !pv.plug_in) {
    parts.push(`<p class="muted small">${escapeHtml(t('pv.plugIn.assumed', { pct: fmt.num(pv.self_consumption_assumed_pct, 0) }))}</p>`);
  }
  if ((pv.hints || []).includes('negative_prices')) {
    parts.push(`<p class="infobox infobox--info">${escapeHtml(t('pv.hint51'))}</p>`);
  }
  return parts.join('');
}

/** v3.1.0 (H7, CALC-29) — Karte „Amortisation“ (Investition, Nutzen bisher, zurück seit bzw. voraussichtlich). */
export function paybackCardHtml(p) {
  const notes = paybackNotes(p);   // v3.15.1 (#155) — aus wie vielen Monaten, und welche fehlen
  return `<div class="card"><h2 class="card__title">${escapeHtml(t('pv.payback.title'))}</h2>
      <div class="kpi-grid">
        <div class="kpi"><div class="kpi__label">${escapeHtml(t('pv.payback.investment'))}</div><div class="kpi__value">${fmt.eur(p.investment_eur)}</div></div>
        <div class="kpi"><div class="kpi__label">${escapeHtml(t('pv.payback.benefit'))}</div><div class="kpi__value">${notes.unknown ? '–' : fmt.eur(p.benefit_to_date_eur)}</div>
          ${p.avg_benefit_12m_eur != null ? `<div class="kpi__sub">${escapeHtml(t('pv.payback.perYear', { value: fmt.eur(p.avg_benefit_12m_eur) }))}</div>` : ''}
          ${notes.projected ? `<div class="kpi__sub" data-role="payback-months">${escapeHtml(notes.projected)}</div>` : ''}</div>
        ${p.break_even_ym ? `<div class="kpi"><div class="kpi__label">${escapeHtml(t(p.break_even_projected ? 'pv.payback.expected' : 'pv.payback.reached'))}</div>
          <div class="kpi__value">${escapeHtml(fmt.month(p.break_even_ym))}</div>
          ${p.years_to_break_even != null ? `<div class="kpi__sub">${escapeHtml(t('pv.payback.years', { years: fmt.num(p.years_to_break_even, 1) }))}</div>` : ''}</div>` : ''}
      </div>
      ${notes.gaps.length ? `<p class="small" data-role="payback-gaps">${notes.gaps.join(' ')}</p>` : ''}
      <p class="muted small">${escapeHtml(t('pv.payback.hint'))}</p></div>`;
}

/**
 * v3.15.0 (F1052, #100) — Balkonkraftwerk ohne Einspeisezähler (`plug_in` der PV-Zusammenfassung): die Karte
 * „Amortisation“ zuerst, vor Monatsbild und Energiefluss, und in jeder Stufe (die übrigen PV-Karten bleiben ab
 * „Erfahren“). Ohne Anschaffungspreis an ihrer Stelle der Satz und „Anschaffungspreis eintragen“ (nur Verwaltung); darunter
 * die Herkunft des Eigenverbrauchs (angenommen mit dem Anteil).
 */
export function plugInPaybackHtml(pv, { admin = sessionRole() !== 'member' } = {}) {
  if (!pv?.plug_in) return '';
  const href = `#/household/meters?art=pv_erzeugung&edit=${encodeURIComponent(pv.plug_in.meter_id || '')}`;
  const card = pv.payback ? paybackCardHtml(pv.payback)
    : `<div class="card" data-role="plug-in-price-missing"><h2 class="card__title">${escapeHtml(t('pv.payback.title'))}</h2>
      <p>${escapeHtml(t('pv.plugIn.priceMissing'))}${admin ? ` <a href="${escapeHtml(href)}" data-role="plug-in-add-price">${escapeHtml(t('pv.plugIn.addPrice'))}</a>` : ''}</p></div>`;
  const assumed = pv.self_consumption_assumed_pct != null
    ? `<p class="muted small" data-role="plug-in-assumed">${escapeHtml(t('pv.plugIn.assumed', { pct: fmt.num(pv.self_consumption_assumed_pct, 0) }))}</p>` : '';
  return card + assumed;
}

function dhwNote(monthly, year) {
  const rows = (monthly || []).filter(m => m.dhw_kwh != null && String(m.ym || '').startsWith(String(year)));
  if (!rows.length) return '';
  const kwh = rows.reduce((s, m) => s + Number(m.dhw_kwh || 0), 0);
  return `<p class="muted" style="font-size:var(--fs-xs);margin:var(--sp-2) 0 0">${escapeHtml(t('utility.water.dhwNote', {
    kwh: fmt.num(kwh, 0), year, temp: fmt.num(rows[0].dhw_temp_c, 0) }))}${info('dhw')}</p>`;
}

function openPeriodModal(container, u, meter, period, periods = []) {
  const isGas = u.unit !== u.consumption_unit;
  const last = [...periods].sort((a, b) => b.to.localeCompare(a.to))[0];
  // neuer Zeitraum: der Monat nach dem letzten, sonst der Vormonat
  const start = (() => {
    const d = last ? new Date(last.to + 'T12:00:00') : new Date();
    if (last) d.setDate(d.getDate() + 1); else { d.setDate(1); d.setMonth(d.getMonth() - 1); }
    return d;
  })();
  const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  const end = new Date(start.getFullYear(), start.getMonth() + 1, 0, 12);
  const from = period?.from || iso(start);
  const to = period?.to || iso(end);
  const ref = period?.reference || {};
  const body = `
    <form id="period-form">
      <!-- v3.4.0 (N1021) — Formularraster -->
      <div class="fgrid">
        <div class="field field--s"><label for="pf-from">${t('utility.periods.from')}</label><input class="input" id="pf-from" name="from" type="date" required value="${escapeHtml(from)}"></div>
        <div class="field field--s"><label for="pf-to">${t('utility.periods.to')}</label><input class="input" id="pf-to" name="to" type="date" required value="${escapeHtml(to)}"></div>
        <div class="field field--s field--new"><label for="pf-value">${t('utility.periods.value')}</label>
          <input class="input" id="pf-value" name="value" type="text" inputmode="decimal" autocomplete="off" required value="${escapeHtml(formatForInput(period?.value))}"></div>
        <div class="field field--s"><label for="pf-unit">${t('utility.periods.unit')}</label>
          <select class="input" id="pf-unit" name="value_unit" ${isGas ? '' : 'disabled'}>
            <option value="consumption" ${period?.value_unit === 'meter' ? '' : 'selected'}>${escapeHtml(u.consumption_unit)}</option>
            ${isGas ? `<option value="meter" ${period?.value_unit === 'meter' ? 'selected' : ''}>${escapeHtml(u.unit)}</option>` : ''}
          </select></div>
      </div>
      <fieldset class="fgroup">
        <legend>${t('readingsEntry.period.reference')}</legend>
        <div class="fgrid">
          ${['prev_month', 'prev_year_month', 'average_user'].map(k => `
          <div class="field field--s"><label for="pf-${k}">${t('utility.periods.ref.' + k)}</label>
            <input class="input" id="pf-${k}" data-ref="${k}" type="text" inputmode="decimal" autocomplete="off" value="${escapeHtml(formatForInput(ref[k]))}"></div>`).join('')}
        </div>
      </fieldset>
      <div class="fgrid">
        <div class="field field--full"><label class="check"><input type="checkbox" name="is_estimated" ${period?.is_estimated ? 'checked' : ''}> ${t('utility.readingsTable.estimated')}</label></div>
        <div class="field field--full"><label for="pf-note">${t('utility.readingsTable.colNote')}</label>
          <input class="input input--text" id="pf-note" name="note" type="text" ${maxAttr('periods', 'note')} data-counter value="${escapeHtml(period?.note || '')}"></div>
      </div>
    </form>`;
  openModal({
    title: period ? t('utility.periods.edit') : t('utility.periods.add'),
    body,
    footer: `<button type="button" class="btn btn--ghost" data-act="cancel">${t('common.cancel')}</button>
      <button type="button" class="btn btn--primary" data-act="save">${t('common.save')}</button>`,
    onMount({ modalEl, close }) {
      modalEl.querySelector('[data-act="cancel"]').addEventListener('click', () => close(false));
      const saveBtn = modalEl.querySelector('[data-act="save"]');
      saveBtn.addEventListener('click', guardSubmit(saveBtn, async () => {
        const f = modalEl.querySelector('#period-form');
        const value = parseDecimal(f.value.value);
        if (value == null || value < 0) { toastErr(t('common.invalidNumber', { example: formatForInput(812.5) })); return; }
        const reference = {};
        for (const el of f.querySelectorAll('[data-ref]')) {
          const v = parseDecimal(el.value.trim());
          if (v != null && v >= 0) reference[el.dataset.ref] = v;
        }
        const data = {
          from: f.from.value, to: f.to.value, value, value_unit: f.value_unit.value || 'consumption',
          is_estimated: f.is_estimated.checked, note: f.note.value, reference,
        };
        try {
          if (period) await api.updatePeriod(u.key, period.id, data);
          else await api.createPeriod(u.key, { ...data, meter_id: meter.id });
          toastOk(t('utility.periods.saved'));
          close(true);
          rerender(container);
        } catch (e) { toastErr(e.message); }
      }));
    },
  });
}

// ── Lieferungen (Heizöl/Pellets) ────────────────────────────────────
function deliveriesTable(deliveries, u) {
  if (!deliveries.length) {
    return `<div class="empty" style="padding:32px"><div class="empty-icon" aria-hidden="true">${icon('lieferung', { size: 48 })}</div><h2>${t('utility.deliveriesTable.emptyTitle')}</h2><p>${t('utility.deliveriesTable.emptyText')}</p></div>`;
  }
  const unit = u.volume_unit || u.unit || 'L';
  const sorted = [...deliveries].sort((a, b) => b.date.localeCompare(a.date));
  return `<div class="table-wrap"><table class="table">
    <thead><tr>
      <th scope="col">${t('utility.deliveriesTable.colDate')}</th>
      <th scope="col" class="num">${t('utility.deliveriesTable.colQuantity')}</th>
      <th scope="col" class="num">${t('utility.deliveriesTable.colUnitPrice')}</th>
      <th scope="col" class="num">${t('utility.deliveriesTable.colTotal')}</th>
      <th scope="col">${t('utility.deliveriesTable.colSupplier')}</th>
      <th scope="col">${t('utility.deliveriesTable.colNote')}</th>
      <th scope="col" class="spalte-aktionen"><span class="sr-only">${t('common.actions')}</span></th>
    </tr></thead>
    <tbody>
    ${sorted.map(d => {
      const qty = Number(d.quantity || 0);
      const upC = d.unit_price_cents != null ? Number(d.unit_price_cents) : null;
      const tot = d.total_eur != null ? Number(d.total_eur)
                  : (upC != null ? qty * upC / 100 : null);
      return `<tr data-delivery-id="${escapeHtml(d.id)}">
        <td><strong>${fmt.date(d.date)}</strong> ${d.is_planned ? `<span class="status-pill future">${t('utility.deliveriesTable.planned')}</span>` : ''} ${d.fill_to_full ? `<span class="status-pill active">${t('utility.deliveriesTable.full')}</span>${infoNote(t('utility.deliveriesTable.full'), t('utility.deliveryModal.fillToFullHint'))}` : ''}</td>
        <td class="num">${fmt.num(qty, 0)} ${unit}</td>
        <td class="num">${upC != null ? fmt.num(upC, 2) + ' ' + getCurrencyMinor() : '–'}</td>
        <td class="num">${tot != null ? fmt.eur(tot) : '–'}</td>
        <td>${escapeHtml(d.supplier || '')}</td>
        <td class="muted" style="font-size:var(--fs-xs)">${escapeHtml(d.note || '')}</td>
        <td class="spalte-aktionen">
          <button class="icon-btn" data-action="edit-delivery" data-id="${escapeHtml(d.id)}" title="${t('utility.readingsTable.edit')}" aria-label="${t('utility.readingsTable.edit')}">${icon('stift')}</button>
          <button class="icon-btn" data-action="delete-delivery" data-id="${escapeHtml(d.id)}" title="${t('utility.readingsTable.delete')}" aria-label="${t('utility.readingsTable.delete')}">${icon('eimer')}</button>
        </td>
      </tr>`;
    }).join('')}
    </tbody>
  </table></div>`;
}

function stockTankSummary(stockHist, u) {
  if (!stockHist || !stockHist.capacity) return '';
  const unit = stockHist.capacity_unit || u.volume_unit || 'L';
  const days = stockHist.days || [];
  const last = days.length ? days[days.length - 1] : null;
  const stock = last ? Number(last.stock || 0) : 0;
  const pct = stockHist.capacity > 0 ? (stock / stockHist.capacity * 100) : 0;
  return t('utility.tank.summary', { stock: fmt.num(stock, 0), unit, cap: fmt.num(stockHist.capacity, 0), pct: pct.toFixed(0) });
}

function stockTankBar(stockHist, u, warnPct) {
  if (!stockHist || !stockHist.capacity) {
    return `<div class="empty" style="padding:24px"><p class="muted">${t('utility.tank.noCapacity')}</p></div>`;
  }
  const unit = stockHist.capacity_unit || u.volume_unit || 'L';
  const days = stockHist.days || [];
  const last = days.length ? days[days.length - 1] : null;
  const stock = last ? Number(last.stock || 0) : 0;
  const cap = Number(stockHist.capacity);
  const pct = cap > 0 ? Math.max(0, Math.min(100, stock / cap * 100)) : 0;
  const barCls = tankLevel(pct, warnPct);
  return `
    <div class="tank-bar-wrap">
      <div class="tank-bar" aria-hidden="true">
        <div class="tank-bar__fill tank-bar__fill--${barCls}" style="width:${pct.toFixed(1)}%"></div>
      </div>
      <div class="tank-bar__legend">
        <span>${t('utility.tank.remaining', { stock: `<strong>${fmt.num(stock, 0)}</strong>`, unit })}</span>
        <span class="muted">${t('utility.tank.ofCap', { pct: pct.toFixed(0), cap: fmt.num(cap, 0), unit })}</span>
      </div>
    </div>`;
}

// ── v2.10.0 — Tankbuch: Herkunft der Zahlen, Warnungen, Peilstände ──
// Die Rechnung kennt den Bestand an Stützstellen (Anfangsbestand, Lieferung
// „bis voll", Peilstand); dazwischen ist der Verbrauch gerechnet, danach
// geschätzt. Die Karte sagt, was davon gilt — und was fehlt.
function tankNotes(stockHist, u) {
  if (!stockHist) return '';
  const unit = stockHist.capacity_unit || u.volume_unit || 'L';
  const anchors = Array.isArray(stockHist.anchors) ? stockHist.anchors : [];
  const known = anchors.filter(a => a.kind !== 'start');
  const notes = [];
  notes.push(known.length
    ? t('utility.tank.noteMeasured', { date: fmt.date(stockHist.estimated_from) })
    : t('utility.tank.noteEstimated'));
  for (const w of Array.isArray(stockHist.warnings) ? stockHist.warnings : []) {
    if (w.code === 'inconsistent_level') {
      notes.push(t('utility.tank.warnInconsistent', { from: fmt.date(w.from), to: fmt.date(w.to), excess: fmt.num(w.excess, 0), unit }));
    } else if (w.code === 'stock_exhausted') {
      notes.push(t('utility.tank.warnExhausted', { date: fmt.date(w.date) }));
    } else if (w.code === 'no_calibration') {
      notes.push(t('utility.tank.warnNoCalibration'));
    } else if (w.code === 'flat_no_temperatures') {
      notes.push(t('utility.tank.warnFlat'));
    }
  }
  return notes.map((n, i) => `<p class="${i === 0 ? 'muted' : 'infobox infobox--neutral balance-note'}" style="font-size:var(--fs-xs);margin-top:8px">${escapeHtml(n)}</p>`).join('');
}

function tankLevelsBlock(meter, u) {
  const unit = meter.capacity_unit || u.volume_unit || 'L';
  const levels = [...(Array.isArray(meter.tank_levels) ? meter.tank_levels : [])].sort((a, b) => b.date.localeCompare(a.date));
  const rows = levels.map(l => `
    <tr>
      <td>${fmt.date(l.date)}</td>
      <td class="num" style="white-space:nowrap">${fmt.num(l.level, 0)} ${escapeHtml(unit)}</td>
      <td class="muted">${escapeHtml(l.note || '')}</td>
      <td class="actions"><button class="icon-btn" data-action="delete-level" data-date="${escapeHtml(l.date)}" title="${t('utility.readingsTable.delete')}" aria-label="${t('utility.readingsTable.delete')}">${icon('eimer')}</button></td>
    </tr>`).join('');
  return `
    <div class="tank-levels" style="margin-top:16px">
      <div class="card__title" style="font-size:var(--fs-body)">${t('utility.tank.levelsTitle')}
        <span class="card__title-action"><button class="btn btn--sm" id="btn-new-level">${t('utility.tank.addLevel')}</button></span>
      </div>
      ${levels.length
        ? `<div class="table-wrap"><table class="table"><tbody>${rows}</tbody></table></div>`
        : `<p class="muted" style="font-size:var(--fs-xs)">${t('utility.tank.levelsEmpty')}</p>`}
    </div>`;
}

function drawStockChart(canvasId, stockHist, u, year) {
  const canvas = document.getElementById(canvasId);
  if (_stockChart) { _stockChart.destroy(); _stockChart = null; }
  if (!canvas || !stockHist) return;
  const days = (stockHist.days || []).filter(d => d.date.startsWith(String(year)));
  if (!days.length) return;
  const unit = stockHist.capacity_unit || u.volume_unit || 'L';
  const anchorAt = new Map((stockHist.anchors || []).map(a => [a.date, a]));
  // Gerechnet und geschätzt als zwei Linien; der erste geschätzte Tag hängt
  // auch an der gerechneten Linie, damit kein Loch entsteht.
  const measured  = days.map((d, i) => (!d.estimated || (i > 0 && !days[i - 1].estimated)) ? d.stock : null);
  const estimated = days.map(d => d.estimated ? d.stock : null);
  // Punkte zeigen den bekannten Stand (Beginn des Tages, nach einer
  // Lieferung), nicht den Tagesendwert der Kurve — sonst stünde ein
  // erfasster Peilstand von 1650 L als 1640 L da.
  const anchors   = days.map(d => anchorAt.has(d.date) ? anchorAt.get(d.date).stock : null);
  const labels = days.map(d => d.date);
  const shortMonths = monthShortNames();
  _stockChart = makeChart(canvas, {
    type: 'line',
    data: {
      labels,
      datasets: [
        { label: t('utility.tank.chartMeasured', { unit }), data: measured, borderColor: utilColor(u), backgroundColor: 'transparent', pointRadius: 0, borderWidth: 2, spanGaps: false },
        { label: t('utility.tank.chartEstimated', { unit }), data: estimated, borderColor: utilColor(u), backgroundColor: 'transparent', pointRadius: 0, borderWidth: 2, borderDash: [5, 4], spanGaps: false },
        { label: t('utility.tank.chartAnchors'), data: anchors, borderColor: tokenColor('accent'), backgroundColor: tokenColor('accent'), showLine: false, pointRadius: 4 },
      ],
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      scales: {
        // Beschriftung nur an Monatsersten, auf schmalen Bildschirmen jedes Quartal
        x: { grid: { display: false }, ticks: { autoSkip: false, maxRotation: 0,
          callback: function (v, i) {
            const d = labels[i];
            if (!d || !d.endsWith('-01')) return '';
            const m = Number(d.slice(5, 7));
            const step = (this.chart?.width || 600) < 520 ? 3 : 1;
            return (m - 1) % step === 0 ? shortMonths[m - 1] : '';
          } } },
        y: { min: 0, suggestedMax: Number(stockHist.capacity) || undefined, title: { display: true, text: unit } },
      },
    },
  }, { label: t('utility.tank.chartAlt', { year }) });

  // v3.15.0 (Sichtung E84) — die Werte als Tabelle: je Monat der Stand am letzten Tag und jeder bekannte Stand
  // (Lieferung, Peilung) mit seinem Tag; die Kurve hat Tageswerte, 365 Zeilen hülfen niemandem
  const box = canvas.closest('.card')?.querySelector('[data-role="stock-chart-data"]');
  if (box) {
    const keep = days.filter((d, i) => anchorAt.has(d.date) || i === days.length - 1 || days[i + 1].date.slice(0, 7) !== d.date.slice(0, 7));
    const num = (v) => (v == null ? null : fmt.num(v, 0));
    box.innerHTML = chartTableHtml({
      caption: t('utility.tank.chartAlt', { year }),
      columns: [t('utility.tank.levelDate'), t('utility.tank.chartMeasured', { unit }), t('utility.tank.chartEstimated', { unit }), t('utility.tank.chartAnchors')],
      rows: keep.map(d => [fmt.date(d.date), d.estimated ? null : num(d.stock), d.estimated ? num(d.stock) : null,
        anchorAt.has(d.date) ? num(anchorAt.get(d.date).stock) : null]),
    });
  }
}

function wireTankLevels(container, u, meter) {
  container.querySelector('#btn-new-level')?.addEventListener('click', () => openTankLevelModal(container, u, meter));
  container.querySelectorAll('[data-action="delete-level"]').forEach(btn => {
    btn.addEventListener('click', async () => {
      const date = btn.dataset.date;
      const ok = await confirmModal({
        message: t('utility.tank.levelDeleteConfirm', { date: fmt.date(date) }),
        confirmLabel: t('utility.readingsTable.delete'), danger: true,
      });
      if (!ok) return;
      const levels = (meter.tank_levels || []).filter(l => l.date !== date);
      try {
        await api.updateMeter(u.key, meter.id, { tank_levels: levels });
        toastOk(t('utility.tank.levelDeleted'));
        state.meters = await api.meters(u.key);
        rerender(container);
      } catch (e) { toastErr(e.message); }
    });
  });
}

function openTankLevelModal(container, u, meter) {
  const unit = meter.capacity_unit || u.volume_unit || 'L';
  const body = `
    <form id="level-form">
      <!-- v3.4.0 (N1021) — Formularraster: Datum und Stand nebeneinander -->
      <div class="fgrid">
        <div class="field field--s">
          <label for="lf-date">${t('utility.tank.levelDate')}</label>
          <input class="input" id="lf-date" type="date" name="date" value="${escapeHtml(todayIso())}" max="${escapeHtml(todayIso())}" required>
        </div>
        <div class="field field--l">
          <label for="lf-level">${t('utility.tank.levelValue', { unit })}</label>
          <input class="input" id="lf-level" type="text" inputmode="decimal" autocomplete="off" name="level" required aria-describedby="lf-level-hint lf-level-msg">
          <small class="settings-field__hint" id="lf-level-hint">${t('utility.tank.levelHint')}</small>
          <div class="field-error" id="lf-level-msg" role="alert" hidden></div>
        </div>
        <div class="field field--full">
          <label for="lf-note">${t('utility.tank.levelNote')}</label>
          <input class="input input--text" id="lf-note" type="text" name="note" ${maxAttr('meters', 'tank_levels.note')}>
        </div>
      </div>
    </form>`;
  const footer = `
    <button type="button" class="btn btn--ghost" data-act="cancel">${t('common.cancel')}</button>
    <button type="button" class="btn btn--primary" data-act="save">${t('utility.readingModal.create')}</button>`;
  openModal({
    title: t('utility.tank.addLevel'),
    body, footer,
    onMount({ modalEl, close }) {
      modalEl.querySelector('[data-act="cancel"]').addEventListener('click', () => close(null));
      const saveBtn = modalEl.querySelector('[data-act="save"]');
      saveBtn.addEventListener('click', guardSubmit(saveBtn, async () => {
        const form = modalEl.querySelector('#level-form');
        const levelEl = form.level;
        const level = parseDecimal(levelEl.value);
        const cap = Number(meter.capacity) || 0;
        if (level == null || level < 0 || (cap > 0 && level > cap * 1.02)) {
          showFieldError(levelEl, modalEl.querySelector('#lf-level-msg'),
            cap > 0 ? t('utility.tank.levelRange', { cap: fmt.num(cap, 0), unit }) : t('common.invalidNumber', { example: formatForInput(1234.5) }));
          return;
        }
        const date = form.date.value;
        if (!date) return;
        const levels = (meter.tank_levels || []).filter(l => l.date !== date);
        levels.push({ date, level, note: form.note.value.trim() });
        try {
          await api.updateMeter(u.key, meter.id, { tank_levels: levels });
          toastOk(t('utility.tank.levelSaved'));
          close(true);
          state.meters = await api.meters(u.key);
          rerender(container);
        } catch (e) { toastErr(e.message); }
      }));
    },
  });
}

// ── Chart ───────────────────────────────────────────────────────────
// v2.15.0 — Farben folgen dem Theme (Review FE-11); ein Teilmonat steht
// blass da und nennt im Tooltip seine erfassten Tage (FE-08); die
// Kurzbeschreibung nennt Summe, stärksten und schwächsten Monat (FE-20).
// v2.16.0 (Review FE-19, FE-31) — daneben das Vorjahr als Umriss; wahlweise
// witterungsbereinigt nach dem Heizmodell (`heat_adjusted`): Dann zeigt der
// Vergleich, ob gespart wurde — nicht, ob der Winter mild war.
// v3.6.0 (F1030) — `names` {current, prev}: im Abrechnungsjahr die Namen der
// Perioden statt Jahr/Vorjahr; die Vorperiode steht an derselben Stelle (`slot`)
function drawMonthChart(canvasId, monthly, u, year, prevRows = [], mode = 'measured', names = null) {
  const canvas = document.getElementById(canvasId);
  if (!canvas) return;
  if (_chart) { _chart.destroy(); _chart = null; }
  // v2.2.0 — Verbrauchs-Feldname utility-abhängig (wie in KPI und Monatstabelle,
  // Fix #14): m³-native Verbrauchsarten tragen den Wert in `m3`, das `kwh`-Feld
  // ist nach applyUtilityFields 0. Vorher las der Chart hart `m.kwh` → das
  // Wasser-Monatschart war eine durchgehende Nullreihe.
  const consKey = u.consumption_unit === 'kWh' ? 'kwh' : 'm3';
  const adjusted = mode === 'adjusted';
  const valKey = adjusted ? 'heat_adjusted' : consKey;
  const labels = monthly.map(m => fmt.month(m.ym));
  const values = monthly.map(m => m[valKey] ?? null);
  const partial = monthly.map(m => isPartial(m));
  // v3.7.0 (#37) — verteilte Monate schraffiert (Farbe aus u.color, nie --util-*)
  const interp = monthly.map(m => isInterpolated(m));
  const prevByMonth = new Map(prevRows.map(m => [m.slot ?? m.month, m]));
  const prev = monthly.map(m => prevByMonth.get(m.slot ?? m.month)?.[valKey] ?? null);
  const hasPrev = prev.some(v => v != null);
  const temp = monthly.map(m => m.avg_temp);
  // v2.13.0 (Review UI-19) — Sonnenstrom hängt nicht an der Temperatur; die
  // bereinigten Werte gelten für ein Normaljahr, die Temperatur gehört dann nicht dazu
  const withTemp = !isPv(u) && !adjusted;
  const barColor = (full, part) => (ctx) => withAlpha(chartColor(u), partial[ctx.dataIndex] ? part : full);
  const barFill = (ctx) => (interp[ctx.dataIndex] ? hatchFill(chartColor(u)) : barColor(0.35, 0.12)(ctx));
  // v3.9.0 (L9) — auch die Vorjahressäulen zeigen ihre verteilten Monate (schraffiert statt leer)
  const prevInterp = monthly.map(m => isInterpolated(prevByMonth.get(m.slot ?? m.month)));
  const prevFill = (ctx) => (prevInterp[ctx.dataIndex] ? hatchFill(chartColor(u)) : 'transparent');
  const mainIdx = hasPrev ? 1 : 0;
  const unit = u.consumption_unit;
  // v3.15.0 (#92) — ein gewähltes Jahr bzw. eine gewählte Periode bringt ihren Namen mit (`names.label`)
  const prevLabel = names?.label ?? (names ? t('billing.chart.prev', { name: names.prev }) : t('utility.chart.prevYear', { year: year - 1 }));
  const mainLabel = adjusted ? t('utility.chart.adjustedLabel', { label: u.label, unit }) : u.label + ' (' + unit + ')';

  _chart = makeChart(canvas, {
    type: 'bar',
    data: {
      labels,
      datasets: [
        ...(hasPrev ? [{
          type: 'bar',
          label: prevLabel,
          data: prev,
          backgroundColor: prevFill,
          borderColor: utilColor(u, 0.6),
          borderWidth: 1.5,
          yAxisID: 'y',
          // `order` legt bei Chart.js auch die Lage im Balkenpaar fest: Vorjahr links
          order: 2,
        }] : []),
        {
          type: 'bar',
          label: mainLabel,
          data: values,
          backgroundColor: barFill,
          borderColor: barColor(1, 0.5),
          borderWidth: 1,
          yAxisID: 'y',
          order: 3,
        },
        ...(withTemp ? [{
          type: 'line',
          label: t('utility.chart.temp'),
          data: temp,
          borderColor: tokenColor('accent'),
          backgroundColor: 'transparent',
          tension: 0.3,
          pointRadius: 2,
          yAxisID: 'y1',
          order: 1,
        }] : []),
      ],
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        // v3.9.0 (L9) — die Legende zeigt die Fläche eines gemessenen Monats (bis v3.8 trug sie
        // die Schraffur des ersten, oft verteilten Monats, als wären alle Säulen verteilt), das
        // Vorjahr als Rahmen; die Schraffur erklärt der Satz unter dem Diagramm
        legend: { labels: { generateLabels: (chart) => {
          const base = window.Chart?.defaults?.plugins?.legend?.labels?.generateLabels;
          const items = base ? base(chart) : (chart?.data?.datasets || []).map((d, i) => ({ text: d.label, datasetIndex: i }));
          return items.map(it => (it.datasetIndex === mainIdx ? { ...it, fillStyle: withAlpha(chartColor(u), 0.35) }
            : hasPrev && it.datasetIndex === 0 ? { ...it, fillStyle: 'transparent' } : it));
        } } },
        tooltip: { callbacks: { footer: (items) => {
          const i = items[0]?.dataIndex;
          if (i == null) return '';
          const m = monthly[i];
          const lines = [];
          if (partial[i]) lines.push(t('chart.partialMonth', { days: m.days, total: daysInMonth(m.ym) }));
          if (interp[i]) lines.push(`${MARK} ${markTitle(m)}`);
          if (adjusted && m[consKey] != null) lines.push(t('utility.chart.measuredValue', { value: fmt.unit(m[consKey], unit, 0) }));
          if (m.device_swap) lines.push(t('utility.chart.deviceSwap'));
          return lines.join('\n');
        } } },
      },
      scales: {
        y: { position: 'left', title: { display: true, text: unit } },
        ...(withTemp ? { y1: { position: 'right', title: { display: true, text: '°C' }, grid: { drawOnChartArea: false } } } : {}),
      },
    }
  }, { label: monthChartLabel(u, year, labels, values, prev, adjusted, names) });

  // v3.15.0 (Sichtung E84) — die Werte als Tabelle unter dem Diagramm, aus denselben Reihen (gemessen oder bereinigt,
  // Vergleichsjahr). Die Monatstabelle der Sicht „Monate“ reicht nicht: andere Sicht, erst ab Erfahren, andere Spalten.
  const box = canvas.closest('.card')?.querySelector('[data-role="month-chart-data"]');
  if (box) {
    const dec = unit === 'kWh' ? 0 : 1;
    const num = (v) => (v == null ? null : fmt.num(v, dec));
    box.innerHTML = chartTableHtml({
      caption: canvas.closest('.card')?.querySelector('.card__title')?.textContent.replace(/\s+/g, ' ').trim() || mainLabel,
      columns: [t('utility.monthlyTable.colMonth'), ...(hasPrev ? [prevLabel] : []), mainLabel, ...(withTemp ? [`${t('utility.chart.temp')} (°C)`] : [])],
      rows: monthly.map((m, i) => [
        fmt.month(m.ym) + (interp[i] ? ` ${MARK}` : ''),
        ...(hasPrev ? [num(prev[i])] : []),
        values[i] == null ? null : num(values[i]) + (partial[i] ? ` (${m.days}/${daysInMonth(m.ym)})` : ''),
        ...(withTemp ? [temp[i] == null ? null : fmt.num(temp[i], 1)] : []),
      ]),
    });
  }
}

/** Kurzbeschreibung des Monatscharts: Summe, stärkster und schwächster Monat, Vorjahr. */
function monthChartLabel(u, year, labels, values, prev = [], adjusted = false, names = null) {
  const s = seriesSummary(labels, values);
  if (!s) return t('utility.chart.alt');
  const unit = (v) => fmt.unit(v, u.consumption_unit, 0);
  let text = t(adjusted ? 'utility.chart.altSummaryAdjusted' : 'utility.chart.altSummary', {
    label: u.label, year: names ? names.current : year, total: unit(s.sum),
    maxMonth: s.max.label, max: unit(s.max.value),
    minMonth: s.min.label, min: unit(s.min.value),
  });
  // Vorjahr über dieselben Monate, soweit vorhanden
  const pairs = values.map((v, i) => [v, prev[i]]).filter(([v, p]) => v != null && p != null);
  if (pairs.length) {
    text += ' ' + tp('utility.chart.altPrev', pairs.length, { year: names ? names.prev : year - 1, total: unit(pairs.reduce((a, [, p]) => a + Number(p), 0)), months: pairs.length });
  }
  return text;
}

/**
 * v3.11.0 (D, #54) — im Abrechnungsjahr: „Angenommen: …“ für Abschnitte, die ein Vertrag nur durch
 * Fortschreibung über sein Ende rechnet, während ein anderer laut Eintrag diese Zeit beansprucht
 * (`assumed` der Periode), und Abschläge ein Vielfaches der Kosten (`advance_vs_cost`). Gerechnet wird
 * unverändert; der Link führt zu den Verträgen, wo der Befund steht.
 */
function periodConflictHtml(p, u) {
  const lines = (p?.assumed || []).map(a => t('contracts.assumedPeriod', { from: fmt.date(a.from), until: fmt.date(a.until),
    name: a.name || t('contracts.card.fallbackProvider'), other: a.claimed_name || t('contracts.card.fallbackProvider'), otherEnd: fmt.date(a.claimed_until) }));
  if (p?.advance_vs_cost) lines.push(t('contracts.advanceVsCost', { factor: fmt.num(Number(p.advance_vs_cost.factor), 1) }));
  if (!lines.length) return '';
  return `<p class="infobox infobox--achtung small" data-role="period-assumed">${lines.map(escapeHtml).join(' ')}
    <a href="#/utility/${escapeHtml(u.key)}/contracts">${escapeHtml(t('contracts.conflict.check'))}</a></p>`;
}

/**
 * Hinweis unter dem Monatschart: Teilmonate und, bereinigt, was die Zahlen bedeuten.
 * v3.15.0 (#92) — `noAdjusted`: Name des Vergleichsjahrs ohne bereinigte Werte (etwa vor einer Zäsur)
 */
function monthChartNote(rows, mode, noAdjusted = null) {
  const parts = [];
  if (mode === 'adjusted') parts.push(t('utility.chart.adjustedNote'));
  if (noAdjusted) parts.push(t('utility.chart.compareNoAdjusted', { name: noAdjusted }));
  if (rows.some(isPartial)) parts.push(t('chart.partialLegend'));
  if (rows.some(isInterpolated)) parts.push(t('interpolation.chartNote'));   // v3.7.0 (#37)
  return escapeHtml(parts.join(' '));
}

/**
 * v3.15.0 (#92) — womit das Monatschart vergleicht: Zeilen, Namen fürs Diagramm und die Auswahl „Vergleich mit“.
 * Kalenderjahr: gewähltes Jahr, sonst das Vorjahr; Abrechnungsjahr: gewählte Periode, sonst die davor (an derselben
 * Stelle `slot`, periodRows). Einsteiger vergleichen immer mit dem Vorjahr (die Auswahl steht ab Erfahren, wie der
 * Umschalter daneben). Die Wahl liest jeder Aufruf neu (je Tab gemerkt, lib/compare-year.js).
 * @returns {{rows: object[], names: object|null, name: string, options: {value: string, label: string}[], value: string}}
 */
function monthCompare({ u, billing, bList, sel, prevSel, monthly, consKey, ref, yr, yrLabel, dataYears }) {
  const kind = billing ? 'billing' : 'calendar';
  const stored = atLeast('advanced') ? storedCompare(u.key, kind) : null;
  if (billing) {
    const pick = comparePeriodChoice(bList, sel, stored);
    const p = pick.period;
    const name = p ? periodName(p, fmt.date) : '';
    const options = comparePeriodOptions(bList, sel).map(o => ({
      value: o.value,
      label: o.value === '' ? (o.period ? t('utility.chart.comparePrevPeriod', { name: periodName(o.period, fmt.date) }) : t('utility.chart.comparePrevPeriodNone'))
        : periodName(o.period, fmt.date),
    }));
    return {
      rows: p ? periodRows(p, monthly, consKey, ref) : [],
      // Vorgabe wie bis v3.14 „Vorperiode …“ (prevSel); gewählt „… zum Vergleich“
      names: { current: yrLabel, prev: pick.isDefault ? (prevSel ? periodName(prevSel, fmt.date) : '') : name,
        ...(pick.isDefault ? {} : { label: t('utility.chart.prevYear', { year: name }) }) },
      name, options, value: pick.isDefault ? '' : p.from,
    };
  }
  const pick = compareYearChoice(dataYears, yr, stored);
  const options = compareYearOptions(dataYears, yr).map(o => ({
    value: o.value,
    label: o.value === '' ? t('utility.chart.comparePrev', { year: o.year }) : String(o.year),
  }));
  return {
    rows: monthly.filter(m => m.year === pick.year),
    names: pick.isDefault ? null : { current: String(yr), prev: String(pick.year), label: t('utility.chart.prevYear', { year: pick.year }) },
    name: String(pick.year), options, value: pick.isDefault ? '' : String(pick.year),
  };
}

/** v3.15.0 (#92) — die Auswahl „Vergleich mit“ (ab Erfahren); ohne ein weiteres Jahr bzw. eine weitere Periode keine. */
function compareSelectHtml(cmp) {
  if (!cmp?.options?.length) return '';
  return `<div class="toolbar" data-role="month-compare" data-min-level="advanced">
      <label>${escapeHtml(t('utility.chart.compareLabel'))}
        <select class="select" data-role="compare-year">${cmp.options.map(o =>
          `<option value="${escapeHtml(o.value)}"${o.value === cmp.value ? ' selected' : ''}>${escapeHtml(o.label)}</option>`).join('')}</select>
      </label>
    </div>`;
}

/** v3.15.0 (#92) — bereinigt, aber das Vergleichsjahr hat in den gezeigten Monaten keinen bereinigten Wert: sein Name für den Hinweis. */
function noAdjustedName(cmp, mode, shownRows) {
  return mode === 'adjusted' && adjustedMissing(cmp?.rows, shownRows) ? cmp.name : null;
}

// ── Event wiring ────────────────────────────────────────────────────
function wireEvents(container, u, meter, readings, contracts, deliveries = [], monthly = [], periods = [], redrawMonth = null) {
  // v2.16.0 — gemessen / witterungsbereinigt: nur das Diagramm neu, nicht die Seite
  // v3.15.0 (#92) — über redrawMonth (rerender), mit dem gewählten Vergleich; bis v3.14 zeichnete der Umschalter hier
  // selbst Kalenderjahr gegen Kalender-Vorjahr (im Abrechnungsjahr gab es ihn bis v3.14 nicht)
  container.querySelectorAll('[data-chart-mode]').forEach(b => {
    b.addEventListener('click', () => {
      const mode = b.dataset.chartMode;
      state.chartMode[u.key] = mode;
      container.querySelectorAll('[data-chart-mode]').forEach(x => {
        const on = x.dataset.chartMode === mode;
        x.classList.toggle('active', on);
        x.setAttribute('aria-pressed', String(on));
      });
      redrawMonth?.();
    });
  });

  // Year pills
  container.querySelectorAll('.year-pills .pill').forEach(p => {
    p.addEventListener('click', () => {
      state.yearByUtility[u.key] = Number(p.getAttribute('data-year'));
      state.listAllYears = false;   // v3.4.0 — ein Jahr gewählt: die Liste folgt ihm
      rerender(container);
    });
  });

  // Meter selector
  container.querySelector('#meter-select')?.addEventListener('change', (e) => {
    state.selectedMeterId = e.target.value;
    rerender(container);
  });

  // Reading actions
  const newReadingHandlers = ['#header-new-reading', '#btn-new-reading'];
  newReadingHandlers.forEach(sel => {
    container.querySelector(sel)?.addEventListener('click', () => (meter?.capture === 'period'
      ? openPeriodModal(container, u, meter, null, periods)
      : openReadingModal(container, u, meter, null, readings)));
  });
  // v3.1.0 (H3, B2) — Zeiträume anlegen; Bearbeiten, Löschen und die
  // Aktionen je Ablesung hängen seit v3.4.0 an der Liste (wireList)
  container.querySelector('#btn-new-period')?.addEventListener('click', () => openPeriodModal(container, u, meter, null, periods));

  // v3.4.0 (N1021) — die Gruppe „Beendet“ der Vertragstabelle auf- und zuklappen
  container.querySelectorAll('[data-toggle-group]').forEach(btn => {
    btn.addEventListener('click', () => {
      const open = btn.getAttribute('aria-expanded') !== 'true';
      btn.setAttribute('aria-expanded', String(open));
      btn.closest('tbody')?.querySelectorAll('tr[data-group-row]').forEach(tr => { tr.hidden = !open; });
    });
  });

  // Delivery actions (Heizöl/Pellets)
  ['#btn-new-delivery', '#header-new-delivery'].forEach(sel => {
    container.querySelector(sel)?.addEventListener('click', () => openDeliveryModal(container, u, meter, null));
  });
  container.querySelectorAll('[data-action="edit-delivery"]').forEach(btn => {
    btn.addEventListener('click', () => {
      const id = btn.getAttribute('data-id');
      const d = deliveries.find(x => x.id === id);
      openDeliveryModal(container, u, meter, d);
    });
  });
  container.querySelectorAll('[data-action="delete-delivery"]').forEach(btn => {
    btn.addEventListener('click', async () => {
      const id = btn.getAttribute('data-id');
      const d = deliveries.find(x => x.id === id);
      const ok = await confirmModal({
        message: t('utility.confirm.deleteDelivery', { date: fmt.date(d?.date) }),
        confirmLabel: t('utility.readingsTable.delete'), danger: true,
      });
      if (!ok) return;
      try { await api.deleteDelivery(u.key, id); toastOk(t('utility.toast.deliveryDeleted')); rerender(container); }
      catch (e) { toastErr(e.message); }
    });
  });

  // Contract action
  container.querySelector('#btn-new-contract')?.addEventListener('click', () => {
    location.hash = `#/utility/${u.key}/contracts`;
  });
}

/** v3.9.0 (ablesung-pruefen) — im Bearbeiten-Dialog: warum der Stand auffällt und welcher passen würde. */
function readingCheckHintHtml(check, reading, u) {
  const s = (check.suggested || []).find(x => x.id === reading.id);
  return `<div class="infobox infobox--info" data-role="reading-check-hint">
      <p><strong>${escapeHtml(readingCheckTitle(check))}</strong></p>
      <p class="small">${readingCheckLines(check).map(escapeHtml).join(' ')}</p>
      ${s ? `<p class="small">${escapeHtml(t('readingCheck.suggested', { counter: `${fmt.num(s.suggested, 1)} ${u.unit}` }))}
        <button type="button" class="btn btn--sm btn--ghost" data-act="use-suggested" data-value="${escapeHtml(String(s.suggested))}">${escapeHtml(t('readingCheck.useSuggested'))}</button></p>` : ''}
    </div>`;
}

// ── Reading modal (add / edit) ──────────────────────────────────────
function openReadingModal(container, u, meter, reading, readings = []) {
  const isEdit = !!reading;
  const today = todayIso();
  // v3.9.0 (ablesung-pruefen) — „Korrigieren“: der Befund zu diesem Stand, mit Vorschlag
  const check = isEdit && state.readingChecks?.meterId === meter.id ? (state.readingChecks.byReading.get(reading.id) ?? null) : null;
  // v2.6.0 — Grundlage der Plausibilitätsprüfung: alle anderen Stände dieses
  // Zählers (ohne den bearbeiteten und ohne unbestätigten Verdacht).
  const others = (readings || []).filter(r => r.id !== reading?.id && !r.is_suspect);
  const typical = typicalPerDay(others);
  // v3.12.0 — voriger und nächster Stand zum gewählten Datum: eine Regel mit der Seite „Zählerstände“
  // (neighbours); ein Wert über dem nächsten ließe die Rechnung sonst still aus
  const prevBefore = (date) => neighbours(others, meter, date).prev;
  // v3.15.0 (#111) — mit dem eingegebenen Stand: am Tauschtag entscheidet er das Gerät (lib/plausibility.js)
  const nextIssueArgs = (date, value = null) => {
    const { next, nextDeviceChanged } = neighbours(others, meter, date, value);
    return { next, nextDeviceChanged };
  };
  // v3.13.0 (Paket K2e) — der Stand am gewählten Tag, den ein neuer ersetzt (Speichern: updateReading statt anlegen),
  // auch ein unbestätigter Verdacht
  const sameDayOf = (date) => (isEdit ? null : ((readings || []).find(r => r.date === date) || null));
  // v3.13.0 (#65) — Erwartung nach dem Wetter je Abstand (voriger Stand → Datum), einmal geladen; ohne Antwort
  // die alte Regel. Beim Bearbeiten zählt die alte Zahl des Stands nicht mit (exclude), v3.13.0 (Paket K2e) ebenso
  // der Stand, den ein neuer am selben Tag ersetzt (der Tag ist das Ende des Abstands).
  const weather = weatherExpectations((from, to) => api.readingExpectation(u.key, meter.id, from, to, reading?.id ?? sameDayOf(to)?.id ?? null));
  const body = `
    <form id="reading-form">
      <div class="field">
        <label for="rf-date">${t('utility.readingModal.date')}</label>
        <input class="input" id="rf-date" type="date" name="date" min="1900-01-01" max="2100-12-31" value="${escapeHtml(reading?.date || today)}" required>
      </div>
      <div class="field">
        <label for="rf-counter">${t('utility.readingModal.counter', { unit: u.unit })}</label>
        <input class="input" id="rf-counter" type="text" inputmode="decimal" autocomplete="off" name="counter" value="${escapeHtml(formatForInput(reading?.counter))}" required aria-describedby="rf-counter-msg">
        <div class="reading-card__preview" data-role="preview" hidden></div>
        <div class="field-error" id="rf-counter-msg" data-role="msg" role="alert" hidden></div>
      </div>
      <div class="field">
        <label for="rf-note">${t('utility.readingModal.note')}</label>
        <input class="input input--text" id="rf-note" type="text" name="note" ${maxAttr('readings', 'note')} data-counter value="${escapeHtml(reading?.note || '')}">
      </div>
      <div class="field">
        <label class="check">
          <input type="checkbox" name="is_estimated" ${reading?.is_estimated ? 'checked' : ''}>
          <span>${t('utility.readingModal.estimated')}</span>
        </label>
      </div>
      <!-- v3.9.0 (ablesung-pruefen) — Stand von der Rechnung, der die Monatswerte nicht prägen soll -->
      <div class="field">
        <label class="check">
          <input type="checkbox" name="is_billing_only" ${reading?.is_billing_only ? 'checked' : ''} aria-describedby="rf-billing-hint">
          <span>${t('utility.readingModal.billingOnly')}</span>
        </label>
        <p class="muted small" id="rf-billing-hint" style="margin:2px 0 0">${escapeHtml(t('readingCheck.billingOnlyHint'))}</p>
      </div>
      ${isEdit && (reading?.is_verified || check) ? `<div class="field">
        <label class="check">
          <input type="checkbox" name="is_verified" ${reading?.is_verified ? 'checked' : ''}>
          <span>${t('utility.readingModal.verified')}</span>
        </label>
      </div>` : ''}
      ${check ? readingCheckHintHtml(check, reading, u) : ''}
    </form>
  `;
  const footer = `
    <button type="button" class="btn btn--ghost" data-act="cancel">${t('common.cancel')}</button>
    <button type="button" class="btn btn--primary" data-act="save">${isEdit ? t('utility.readingModal.save') : t('utility.readingModal.create')}</button>
  `;
  openModal({
    title: isEdit ? t('utility.readingModal.titleEdit', { label: u.label }) : t('utility.readingModal.titleNew', { label: u.label }),
    body, footer,
    onMount({ modalEl, close }) {
      // B — Verbrauchs-Vorschau beim Eingeben (nur im Anlegen-Modus).
      const counterEl = modalEl.querySelector('input[name="counter"]');
      const dateEl    = modalEl.querySelector('input[name="date"]');
      const previewEl = modalEl.querySelector('[data-role="preview"]');
      const msgEl     = modalEl.querySelector('[data-role="msg"]');
      const updatePreview = () => {
        showFieldError(counterEl, msgEl, null);
        if (!previewEl || isEdit) return;
        const v = parseDecimal(counterEl.value);
        if (v == null) { previewEl.hidden = true; return; }
        // v2.6.0 — dieselben Rückfragen wie beim Speichern, schon beim Tippen
        // (Rückgang, ungewöhnlicher Sprung, Komma vergessen, Zukunft).
        const date = dateEl.value || today;
        const prev = prevBefore(date);
        if (prev && !weather.has(prev.date, date)) weather.load(prev.date, date).then(() => { if (modalEl.isConnected) updatePreview(); });
        const issues = checkReading({
          value: v, date, today, prev, typical,
          deviceChanged: prev ? deviceChangedBetween(meter, prev.date, date, prev.counter, v) : false,
          ...nextIssueArgs(date, v),
          expected: prev ? weather.get(prev.date, date) : null,
        });
        // v3.13.0 (Paket K2e) — die Menge seit dem Stand davor und bis zum Stand danach, beide zum gewählten Datum
        // (readingPreview, dieselbe Regel wie die Seite „Zählerstände“). Bis v3.12 stand hier der Abstand zum jüngsten
        // Stand: Ein Nachtrag zwischen zwei Ständen hieß etwa „−1.700 m³ seit letztem Stand“. Auch vor dem ersten Stand
        // stehen jetzt die Rückfragen da (bisher erst ab einem Stand).
        const n = neighbours(others, meter, date, v);
        const lines = [
          readingPreview({ value: v, date, prev: n.prev, next: n.next, deviceChanged: n.deviceChanged, nextDeviceChanged: n.nextDeviceChanged, unit: u.unit }),
          ...issues.map(i => issueText(i, { unit: u.unit, date })),
        ].filter(Boolean);
        previewEl.hidden = lines.length === 0;
        previewEl.textContent = lines.join(' · ');
        previewEl.classList.toggle('reading-card__preview--warn', issues.length > 0);
      };
      counterEl?.addEventListener('input', updatePreview);
      dateEl?.addEventListener('change', updatePreview);
      // v3.9.0 (ablesung-pruefen) — den vorgeschlagenen Stand einsetzen (gespeichert wird erst mit „Speichern“)
      modalEl.querySelector('[data-act="use-suggested"]')?.addEventListener('click', (ev) => {
        counterEl.value = formatForInput(Number(ev.currentTarget.dataset.value));
        counterEl.dispatchEvent(new Event('input'));
        counterEl.focus();
      });

      modalEl.querySelector('[data-act="cancel"]').addEventListener('click', () => close(null));
      const saveBtn = modalEl.querySelector('[data-act="save"]');
      saveBtn.addEventListener('click', guardSubmit(saveBtn, async () => {
        const form = modalEl.querySelector('#reading-form');
        // v2.5.3 — Ein leeres oder unlesbares Feld ist ein Fehler, keine 0
        // (Lektion 24). Vorher machte Number('') daraus einen Zählerstand 0.
        const counter = parseDecimal(form.counter.value);
        if (!form.date.value) { toastErr(t('utility.readingModal.validation')); return; }
        if (counter == null || counter < 0) {
          showFieldError(counterEl, msgEl, t('common.invalidNumber', { example: formatForInput(1234.5) }));
          return;
        }
        // v2.6.0 — Rückfragen vor dem Speichern (lib/plausibility.js). Bis
        // v2.5.3 gab es nur „kleiner als der letzte"; ein Tippfehler nach oben
        // und ein zweiter Stand am selben Tag gingen still durch.
        const date = form.date.value;
        const prev = prevBefore(date);
        // auch ein unbestätigter Verdacht am selben Tag: Der neue Wert ersetzt ihn
        // v3.15.1 (#152) — auch beim Bearbeiten: Landet der Stand auf einem Tag, für den es schon einen gibt, ersetzt er ihn
        const replaced = isEdit ? sameDayOthers(readings, meter, { id: reading.id, date, counter, billingOnly: form.is_billing_only.checked }) : [];
        const sameDay = replaced.at(-1) ?? sameDayOf(date);
        const issues = checkReading({
          value: counter, date, today, prev, typical, sameDay,
          deviceChanged: prev ? deviceChangedBetween(meter, prev.date, date, prev.counter, counter) : false,
          ...nextIssueArgs(date, counter),
          expected: prev ? await weather.load(prev.date, date) : null,   // v3.13.0 (#65)
        });
        if (issues.length && !await confirmIssues(issues, { unit: u.unit, date, utility: u.key })) return;
        const data = {
          meter_id: meter.id,
          date,
          counter,
          note: form.note.value,
          is_estimated: form.is_estimated.checked,
          is_billing_only: form.is_billing_only.checked,   // v3.9.0 (ablesung-pruefen)
        };
        if (form.is_verified) data.is_verified = form.is_verified.checked;
        try {
          if (isEdit) {
            await api.updateReading(u.key, reading.id, data);
            for (const r of replaced) await api.deleteReading(u.key, r.id);   // erst speichern, dann den ersetzten löschen
          }
          else if (sameDay) await api.updateReading(u.key, sameDay.id, data);   // ersetzen statt doppeln
          else              await api.createReading(u.key, data);
          toastOk(isEdit ? t('utility.readingModal.savedEdit') : t('utility.readingModal.savedNew'));
          close(true);
          rerender(container);
        } catch (e) { toastErr(e.message); }
      }));
    },
  });
}

// ── Delivery modal (add / edit) — Heizöl/Pellets ────────────────────
function openDeliveryModal(container, u, meter, delivery) {
  const isEdit = !!delivery;
  const today = todayIso();
  const unit = u.volume_unit || u.unit || 'L';
  const body = `
    <form id="delivery-form">
      <!-- v3.4.0 (N1021) — Formularraster: Datum, Menge, Preis in einer Zeile -->
      <div class="fgrid">
        <div class="field field--s">
          <label for="df-date">${t('utility.deliveryModal.date')}</label>
          <input class="input" id="df-date" type="date" name="date" value="${escapeHtml(delivery?.date || today)}" required aria-describedby="df-date-before">
          <!-- v3.14.0 — vor dem Start des Tanks: steckt im Anfangsbestand, zählt nicht für den Verbrauch (gespeichert wird trotzdem) -->
          <small class="settings-field__hint" id="df-date-before" data-role="delivery-before-start" hidden></small>
        </div>
        <div class="field field--s">
          <label for="df-quantity">${t('utility.deliveryModal.quantity', { unit })}</label>
          <input class="input" id="df-quantity" type="text" inputmode="decimal" autocomplete="off" name="quantity" value="${escapeHtml(formatForInput(delivery?.quantity))}" required aria-describedby="df-quantity-msg">
          <div class="field-error" id="df-quantity-msg" role="alert" hidden></div>
        </div>
        <div class="field field--s">
          <label for="df-unit-price">${t('utility.deliveryModal.unitPrice', { unit })}</label>
          <input class="input" id="df-unit-price" type="text" inputmode="decimal" autocomplete="off" name="unit_price_cents" value="${escapeHtml(formatForInput(delivery?.unit_price_cents))}" aria-describedby="df-unit-price-msg">
          <div class="field-error" id="df-unit-price-msg" role="alert" hidden></div>
        </div>
        <div class="field field--s">
          <label for="df-total">${t('utility.deliveryModal.total')}</label>
          <input class="input" id="df-total" type="text" inputmode="decimal" autocomplete="off" name="total_eur" value="${escapeHtml(formatForInput(delivery?.total_eur))}" aria-describedby="df-total-msg">
          <div class="field-error" id="df-total-msg" role="alert" hidden></div>
        </div>
        <div class="field field--l">
          <label for="df-supplier">${t('utility.deliveryModal.supplier')}</label>
          <input class="input input--text" id="df-supplier" type="text" name="supplier" ${maxAttr('deliveries', 'supplier')} value="${escapeHtml(delivery?.supplier || '')}">
        </div>
        <div class="field field--full">
          <label for="df-note">${t('utility.deliveryModal.note')}</label>
          <input class="input input--text" id="df-note" type="text" name="note" ${maxAttr('deliveries', 'note')} data-counter value="${escapeHtml(delivery?.note || '')}">
        </div>
        <div class="field field--full">
          <label class="check">
            <input type="checkbox" name="fill_to_full" ${delivery?.fill_to_full ? 'checked' : ''} aria-describedby="df-full-hint">
            <span>${t('utility.deliveryModal.fillToFull')}</span>
          </label>
          <small class="settings-field__hint" id="df-full-hint">${t('utility.deliveryModal.fillToFullHint')}</small>
        </div>
        <div class="field field--full">
          <label class="check">
            <input type="checkbox" name="is_planned" ${delivery?.is_planned ? 'checked' : ''}>
            <span>${t('utility.deliveryModal.planned')}</span>
          </label>
        </div>
      </div>
    </form>
  `;
  const footer = `
    <button type="button" class="btn btn--ghost" data-act="cancel">${t('common.cancel')}</button>
    <button type="button" class="btn btn--primary" data-act="save">${isEdit ? t('utility.readingModal.save') : t('utility.readingModal.create')}</button>
  `;
  openModal({
    title: isEdit ? t('utility.deliveryModal.titleEdit', { label: u.label }) : t('utility.deliveryModal.titleNew', { label: u.label }),
    body, footer,
    onMount({ modalEl, close }) {
      // C (v2.1.4) — Gesamtbetrag ↔ Menge × Stückpreis live verknüpfen, damit
      // sich die drei Felder nicht widersprechen. Programmatisches .value setzen
      // feuert kein 'input'-Event → keine Endlosschleife.
      const qEl = modalEl.querySelector('input[name="quantity"]');
      const uEl = modalEl.querySelector('input[name="unit_price_cents"]');
      const tEl = modalEl.querySelector('input[name="total_eur"]');
      const numOf = (el) => parseDecimal(el?.value);
      const recalcTotal = () => { const q = numOf(qEl), u = numOf(uEl); if (q != null && u != null) tEl.value = formatForInput(Math.round(q * u) / 100, 2); };
      const recalcUnit  = () => { const q = numOf(qEl), tot = numOf(tEl); if (q != null && q !== 0 && tot != null) uEl.value = formatForInput(Math.round(tot / q * 10000) / 100, 2); };
      qEl?.addEventListener('input', () => { if (numOf(uEl) != null) recalcTotal(); else recalcUnit(); });
      uEl?.addEventListener('input', recalcTotal);
      tEl?.addEventListener('input', recalcUnit);
      // v3.14.0 — Tag vor dem Start des Tanks (DeliveryConsumptionService zählt dann nur den Anfangsbestand): Hinweis am Datum,
      // keine Abweisung; gespeichert wird die Lieferung trotzdem (Entscheidung zu „Lieferung vor dem Start“)
      const start = tankStartDate(meter);
      const dEl = modalEl.querySelector('#df-date');
      const beforeEl = modalEl.querySelector('#df-date-before');
      const showBefore = () => {
        const on = !!start && /^\d{4}-\d{2}-\d{2}$/.test(dEl.value) && dEl.value < start;
        beforeEl.hidden = !on;
        beforeEl.innerHTML = on ? rich('utility.deliveryModal.beforeStart', { date: fmt.date(start) }) : '';
      };
      dEl?.addEventListener('input', showBefore);
      dEl?.addEventListener('change', showBefore);
      showBefore();

      modalEl.querySelector('[data-act="cancel"]').addEventListener('click', () => close(null));
      const saveBtn = modalEl.querySelector('[data-act="save"]');
      saveBtn.addEventListener('click', guardSubmit(saveBtn, async () => {
        const form = modalEl.querySelector('#delivery-form');
        const qty = parseDecimal(form.quantity.value);
        if (!form.date.value) { toastErr(t('utility.deliveryModal.validation')); return; }
        if (qty == null || qty <= 0) {
          showFieldError(qEl, modalEl.querySelector('#df-quantity-msg'), t('utility.deliveryModal.validation'));
          return;
        }
        const data = {
          meter_id: meter.id,
          date: form.date.value,
          quantity: qty,
          supplier: form.supplier.value.trim(),
          note: form.note.value.trim(),
          is_planned: form.is_planned.checked,
          fill_to_full: form.fill_to_full.checked,   // v2.10.0 — Tankbuch-Stützstelle
        };
        // Optionale Felder: leer bleibt leer; Text, der keine Zahl ist, ist ein Fehler.
        for (const [el, key, msgId] of [[uEl, 'unit_price_cents', '#df-unit-price-msg'], [tEl, 'total_eur', '#df-total-msg']]) {
          if (String(el.value).trim() === '') continue;
          const v = parseDecimal(el.value);
          if (v == null || v < 0) {
            showFieldError(el, modalEl.querySelector(msgId), t('common.invalidNumber', { example: formatForInput(1234.5) }));
            return;
          }
          data[key] = v;
        }
        try {
          if (isEdit) await api.updateDelivery(u.key, delivery.id, data);
          else        await api.createDelivery(u.key, data);
          toastOk(isEdit ? t('utility.deliveryModal.savedEdit') : t('utility.deliveryModal.savedNew'));
          close(true);
          rerender(container);
        } catch (e) { toastErr(e.message); }
      }));
    },
  });
}
