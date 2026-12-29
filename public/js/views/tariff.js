// =====================================================================
// Energietracker v2.3.0 — Tarifvergleich
//
// Die Ansicht beantwortet die Frage, um die es im Energietracker geht:
// **Soll ich wechseln?** Sie ist in zwei Blöcke geteilt, und die
// Reihenfolge ist Absicht:
//
//   1. Wechselentscheidung (oben) — der erwartete Jahresverbrauch als
//      Zahl zum Mitnehmen, der frühestmögliche Wechseltermin, und die
//      Angebote im Ranking. Das ist die Handlung.
//   2. Rückblick (unten) — dieselben Tarife auf die tatsächlich
//      gemessenen Monate gelegt. Das ist der Beleg: Wer sieht, dass die
//      Rechnung auf echten Daten aufgeht, glaubt auch der Prognose.
//
// Neu gegenüber v2.2.0:
//   - Verbrauchsprognose statt reinem Rückblick; Vergleichsfenster sind
//     12 Monate ab Wechseltermin, saisonal gewichtet.
//   - Jahr 1 (mit Neukundenbonus) und ab Jahr 2 getrennt. Sortiert wird
//     nach Jahr 2 — sonst gewinnt jedes Lockangebot.
//   - Break-even-Verbrauch statt einer Ersparnis auf den Euro genau.
//   - Kostenverlauf als Overlay: Angebot über den Bestandsvertrag gelegt.
//   - Kündigungsfrist, Preisgarantie und Bonus am Angebot pflegbar.
// =====================================================================

import { api } from '../api.js';
import { getUtilities, getSettings } from '../state.js';
import { toastOk, toastErr } from '../components/toast.js';
import { openModal, confirmModal, guardSubmit } from '../components/modal.js';
import { makeChart, utilColor, chartTableHtml } from '../components/chart.js';
import { fmt as f, escapeHtml as esc, monthShortNames, parseDecimal, formatForInput, todayIso } from '../lib/format.js';
import { t, tp, getCurrencySymbol } from '../lib/i18n.js';
import { copyText } from '../lib/clipboard.js';
import { info, billPortal, countryInfo } from '../components/info.js';
import { bonusDetailLines } from '../lib/bonus.js';   // v3.7.0 (#35)
import { icon } from '../lib/icons.js';
import { maxAttr } from '../lib/text-limits.js';   // v3.13.0 (Paket F) — Höchstlängen
import { foldHtml, wireFolds, setFold } from '../lib/blocks.js';   // v3.15.0 (Feinschliff F3) — der eine Aufklapper
import { mountPara14a } from '../components/para14a-card.js';   // v3.15.0 (B3, E54)
import { mountDynamicTariff, marketLoadedText, energyChartsNote } from '../components/dynamic-tariff-card.js';   // v3.15.0 (B4, E56; b4c)

/** v3.15.0 (C1) — ⓘ an der Kündigungsfrist der Grundversorgung (Länderwert `basic_notice`, heute, je Verbrauchsart). */
const basicNoticeInfo = (utility) => countryInfo('basic_notice', { term: t('countryValue.term.basicNotice'), on: todayIso(), utility });

let sel = { utility: null, meterId: null, year: null, switchDate: null };
let charts = { switch: null, retro: null };
let lastSwitch = null;
let lastRetro = null;
// Das Utility-Objekt aus der SSOT — wegen `color`. Die CSS-Variable
// `--util-<key>` taugt dafür nicht: Sie ist im Hellmodus ein
// `color-mix()`-Ausdruck, den die Canvas-API nicht versteht.
let currentUtility = null;

function destroyCharts() {
  for (const k of Object.keys(charts)) {
    if (charts[k]) { try { charts[k].destroy(); } catch {} charts[k] = null; }
  }
}

export async function render(container, params = [], ctx = {}) {
  container.innerHTML = `<div class="loading" role="status">${esc(t('tariff.loading'))}</div>`;
  // v3.15.0 (B3) — Sprung mit Verbrauchsart (#/tariffs?utility=strom, etwa aus der Karte Modul 3 der Flexibilität)
  const wanted = ctx?.query?.get?.('utility') || null;
  let utilities, settings;
  try {
    [utilities, settings] = await Promise.all([getUtilities(), getSettings()]);
  } catch (e) {
    container.innerHTML = `<div class="infobox infobox--fehler">${esc(e.message || e)}</div>`;
    return;
  }

  // v3.14.0 (O6, E3) — aufgelöst vom Server (leer = keine Art gewählt)
  const active = Array.isArray(settings.active_utilities) ? settings.active_utilities : utilities.map(u => u.key);
  // Nur vertragsbasierte Arten. Wasser nutzt ein Drei-Komponenten-Modell,
  // Heizöl/Pellets sind lieferbasiert (die Rechnung ist die Kostenbasis),
  // PV-Erzeugung führt gar keine Verträge.
  const usable = utilities.filter(u =>
    active.includes(u.key) &&
    u.key !== 'wasser' &&
    u.reading_kind !== 'delivery' &&
    u.has_contracts !== false);

  if (usable.length === 0) {
    container.innerHTML = `<div class="infobox infobox--info">${esc(t('tariff.noUsable'))}</div>`;
    return;
  }
  if (wanted && wanted !== sel.utility && usable.some(u => u.key === wanted)) { sel.utility = wanted; sel.meterId = null; sel.switchDate = null; }
  if (!sel.utility || !usable.find(u => u.key === sel.utility)) {
    sel.utility = usable[0].key;
    sel.meterId = null;
    sel.switchDate = null;
  }
  const utility = usable.find(u => u.key === sel.utility);
  currentUtility = utility;
  container.setAttribute('data-utility', utility.key);

  let meters = [];
  try { meters = await api.meters(sel.utility); } catch {}
  // v3.1.0 (H6, #17) — Gruppen mit Gruppenvertrag (HT/NT) als eigene Auswahl
  try {
    const [groups, contracts] = await Promise.all([api.meterGroups(sel.utility), api.contracts(sel.utility)]);
    for (const g of groups) {
      if (contracts.some(c => c.meter_group_id === g.id && !c.is_shadow)) meters.push({ id: g.id, name: t('tariff.groupOption', { name: g.name }), is_group: true });
    }
  } catch {}
  sel.isGroup = false;
  if (!sel.meterId || !meters.find(m => m.id === sel.meterId)) {
    sel.meterId = meters[0]?.id || null;
  }
  sel.isGroup = !!meters.find(m => m.id === sel.meterId)?.is_group;
  sel.groups = new Set(meters.filter(m => m.is_group).map(m => m.id));

  container.innerHTML = `
    <div class="view-header">
      <div>
        <h1 class="view-header__title">${esc(t('tariff.title'))}</h1>
        <p class="view-header__subtitle">${esc(t('tariff.subtitle'))}</p>
      </div>
    </div>
    <div class="toolbar">
      <label>${esc(t('tariff.utility'))}
        <select class="select" id="t-util">${usable.map(u =>
          `<option value="${esc(u.key)}" ${u.key === sel.utility ? 'selected' : ''}>${esc(u.label)}</option>`).join('')}</select>
      </label>
      <label>${esc(t('tariff.meter'))}
        <select class="select" id="t-meter">${meters.map(m =>
          `<option value="${esc(m.id)}" ${m.id === sel.meterId ? 'selected' : ''}>${esc(m.name || m.id)}</option>`).join('')}</select>
      </label>
      <button class="btn btn--primary" id="t-addshadow"${sel.meterId ? '' : ' disabled'}>${esc(t('tariff.addShadow'))}</button>
    </div>

    <section id="t-switch" aria-live="polite">
      <div class="loading" role="status">${esc(t('tariff.loadingComparison'))}</div>
    </section>

    <section id="t-14a" class="para14a-section"></section>

    <section id="t-checklist" style="margin-top: var(--sp-5)"></section>

    <section id="t-dyn" data-min-level="advanced" style="margin-top: var(--sp-5)"></section>

    <section id="t-market" data-min-level="expert" style="margin-top: var(--sp-5)"></section>

    <section id="t-retro" style="margin-top: var(--sp-5)"></section>
  `;

  container.querySelector('#t-util').addEventListener('change', e => {
    sel.utility = e.target.value; sel.meterId = null; sel.switchDate = null;
    destroyCharts(); render(container);
  });
  container.querySelector('#t-meter').addEventListener('change', e => {
    sel.meterId = e.target.value; sel.switchDate = null; sel.isGroup = !!sel.groups?.has(sel.meterId); loadAll(container);
  });
  container.querySelector('#t-addshadow').addEventListener('click', () =>
    openShadowForm(container, null));

  await loadAll(container);
  return destroyCharts;
}

async function loadAll(container) {
  destroyCharts();
  await Promise.all([loadSwitch(container), loadRetro(container), loadChecklist(container), loadMarket(container), load14a(container),
    loadDynamic(container)]);
}

// v3.15.0 (B4, #88, E56) — „Lohnt sich ein dynamischer Tarif?“: nur Strom; Angebot eintragen und bearbeiten über das
// Formular der Schattenverträge (Häkchen „Dynamischer Tarif“ gesetzt)
async function loadDynamic(container) {
  const box = container.querySelector('#t-dyn');
  if (!box) return;
  if (sel.utility !== 'strom' || !sel.meterId) { box.innerHTML = ''; return; }
  await mountDynamicTariff(box, sel.meterId, {
    onAddOffer: () => openShadowForm(container, null, { dynamic: true }),
    onEditOffer: async (id) => {
      try {
        const c = (await api.contracts(sel.utility)).find(x => x.id === id);
        if (c) openShadowForm(container, c);
      } catch (e) { toastErr(e.message || e); }
    },
    onReload: () => loadAll(container),
  });
}

// v3.15.0 (B3, E54) — „§ 14a: Modul 1 oder 2?“: nur Strom; die Karte selbst entscheidet, ob es sie gibt (Land, Gerät)
async function load14a(container) {
  const box = container.querySelector('#t-14a');
  if (!box) return;
  if (sel.utility !== 'strom') { box.innerHTML = ''; return; }
  await mountPara14a(box);
}

// v3.1.0 (H6, B7/MKT-12) — Großhandelspreise für den Dynamik-Check: nur Strom,
// nur auf Knopfdruck von SMARD oder aus einer Datei
async function loadMarket(container) {
  const box = container.querySelector('#t-market');
  if (!box) return;
  if (sel.utility !== 'strom') { box.innerHTML = ''; return; }
  const mp = await api.marketPrices().catch(() => null);
  const months = Object.keys(mp?.months || {}).sort();
  box.innerHTML = `<div class="card">
    <h2 class="card__title">${esc(t('tariff.market.title'))}${info('dynamicTariff')}</h2>
    <p class="muted small">${esc(months.length
      ? t('tariff.market.range', { from: f.month(months[0]), to: f.month(months[months.length - 1]) })
      : t('tariff.market.empty'))}</p>
    <p class="muted small">${esc(t('tariff.market.hint'))}</p>
    <div class="form-actions">
      <button type="button" class="btn btn--ghost btn--sm" id="t-smard">${esc(t('tariff.market.sync'))}</button>
      <label class="btn btn--ghost btn--sm">${esc(t('tariff.market.import'))}
        <input type="file" accept=".csv,text/csv,text/plain" id="t-market-file" class="sr-only"></label>
    </div>
    <p class="muted small">${esc(t('tariff.market.attribution'))}</p>
    ${energyChartsNote(!!(mp?.energy_charts_months || mp?.energy_charts_days), 'market-energy-charts')}
  </div>`;
  const syncBtn = box.querySelector('#t-smard');
  syncBtn.addEventListener('click', guardSubmit(syncBtn, async () => {
    try {
      const r = await api.syncSmard();
      // v3.15.0 (b4c, #88) — SMARD schweigt, aber es fehlt nichts: kein „übernommen“; Monate aus Energy-Charts gezählt
      toastOk(marketLoadedText(r));
      await loadAll(container);
    } catch (e) { toastErr(e.message || e); }
  }));
  box.querySelector('#t-market-file').addEventListener('change', async ev => {
    const file = ev.target.files?.[0];
    if (!file) return;
    try {
      const r = await api.importMarketPrices(await file.text());
      toastOk(t('tariff.market.loaded', { from: f.month(r.from), to: f.month(r.to) }));
      await loadAll(container);
    } catch (e) { toastErr(e.message || e); }
  });
}

// v3.1.0 (H6) — Hinweis unter einem dynamischen Kandidaten
function dynamicNote(r) {
  if (r.price_model !== 'dynamic') return '';
  // v3.3.0 (F1021) — mit Viertelstunden: eigener Lastgang statt Monatsmittel
  const profile = r.dynamic_profile_months
    ? esc(tp('tariff.dynamic.profileMonths', r.dynamic_profile_months)) : esc(t('tariff.dynamic.flatNote'));
  // v3.15.0 (B4, E56) — Monate ohne Börsenpreis: genannt, nicht still mit dem Vormonat gerechnet
  const missing = (r.dynamic_missing_months || []).length
    ? ' ' + esc(t('tariff.dynamic.missingMonths', { list: r.dynamic_missing_months.map(ym => f.month(ym)).join(', ') })) : '';
  return `<div class="muted small">${profile}${r.dynamic_assumed_months
    ? ' ' + esc(tp('tariff.dynamic.assumedMonths', r.dynamic_assumed_months)) : ''}${missing}</div>`;
}

// v3.1.0 (H5, MKT-24) — „Für den Wechsel bereithalten": MaLo-ID, Zählernummer,
// letzter Stand. Ein Wechsel dauert seit 06/2025 nur noch einen Werktag; das
// Portal fragt genau diese Angaben ab.
async function loadChecklist(container) {
  const box = container.querySelector('#t-checklist');
  if (!box || !sel.meterId) return;
  if (sel.isGroup) { box.innerHTML = ''; return; }   // v3.1.0 (H6) — je Zähler, nicht je Gruppe
  const [meter, readings] = await Promise.all([
    api.meter(sel.utility, sel.meterId).catch(() => null),
    api.readings(sel.utility, sel.meterId).catch(() => []),
  ]);
  if (!meter) { box.innerHTML = ''; return; }
  const device = (meter.devices || []).find(d => !d.removed_on) || null;
  const last = [...(readings || [])].filter(r => !r.is_future).sort((a, b) => b.date.localeCompare(a.date))[0] || null;
  const unit = currentUtility?.unit || '';
  const lines = [
    meter.malo_id ? [t('tariff.switchChecklist.malo'), meter.malo_id] : null,
    device?.serial ? [t('tariff.switchChecklist.serial'), device.serial] : null,
    last ? [t('tariff.switchChecklist.lastReading', { date: f.date(last.date) }), `${f.dec(last.counter, 3)} ${unit}`] : null,
  ].filter(Boolean);
  if (!lines.length) { box.innerHTML = ''; return; }
  box.innerHTML = `<div class="card">
    <h2 class="card__title">${esc(t('tariff.switchChecklist.title'))}</h2>
    <dl class="diag-grid">${lines.map(([k, v]) => `<dt>${esc(k)}</dt><dd class="mono">${esc(v)}</dd>`).join('')}</dl>
    <p class="muted small">${esc(t('tariff.switchChecklist.hint'))}</p>
    <button type="button" class="btn btn--ghost btn--sm" id="t-copy-checklist">${esc(t('tariff.switchChecklist.copy'))}</button>
  </div>`;
  box.querySelector('#t-copy-checklist').addEventListener('click', () => {
    copyText(lines.map(([k, v]) => `${k}: ${v}`).join('\n')).then(ok => ok
      ? toastOk(t('tariff.switchChecklist.copied'))
      : toastErr(t('tariff.switch.copyFail')));
  });
}

// ─────────────────────────────────────────────────────────────────────
// Block 1 — Wechselentscheidung
// ─────────────────────────────────────────────────────────────────────

async function loadSwitch(container) {
  const box = container.querySelector('#t-switch');
  if (!box) return;
  if (!sel.meterId) {
    box.innerHTML = `<div class="infobox infobox--info">${esc(t('tariff.noMeter'))}</div>`;
    return;
  }
  box.innerHTML = `<div class="loading" role="status">${esc(t('tariff.loadingComparison'))}</div>`;

  let d;
  try {
    d = await api.tariffSwitch(sel.utility, sel.meterId, sel.switchDate);
  } catch (e) {
    box.innerHTML = `<div class="infobox infobox--fehler">${esc(e.message || e)}</div>`;
    return;
  }
  lastSwitch = d;

  if (!d.supported) {
    box.innerHTML = `<div class="infobox infobox--info">${esc(d.note || t('tariff.notSupported'))}</div>`;
    return;
  }

  const unit = d.unit || 'kWh';
  const offers = (d.candidates || []).filter(c => !c.is_reference);

  box.innerHTML = `
    <h2 class="section-title">${esc(t('tariff.switch.heading'))}</h2>

    <div class="switch-head">
      ${consumptionCardHtml(d, unit)}
      ${timingCardHtml(d)}
    </div>

    ${offers.length === 0
      ? `<div class="infobox infobox--info switch-empty">
           <p>${esc(t('tariff.switch.noOffers', { value: f.int(d.expected_consumption), unit }))}</p>
           <button class="btn btn--primary" id="t-addshadow-2">${esc(t('tariff.switch.addOffer'))}</button>
         </div>`
      : `
        <div class="table-wrap">
          <table class="data-table tariff-table">
            <thead><tr>
              <th scope="col">${esc(t('tariff.switch.col.tariff'))}</th>
              <th scope="col" class="num">${esc(t('tariff.switch.col.year1'))}</th>
              <th scope="col" class="num">${esc(t('tariff.switch.col.year2'))}</th>
              <th scope="col" class="num">${esc(t('tariff.switch.col.diff'))}</th>
              <th scope="col" class="num">${esc(t('tariff.switch.col.breakEven'))}${info('breakEven')}</th>
              <th scope="col"><span class="sr-only">${esc(t('common.actions'))}</span></th>
            </tr></thead>
            <tbody>${d.candidates.map(c => candidateRowHtml(c, unit, d)).join('')}</tbody>
          </table>
        </div>
        <!-- v2.13.0 (Review UI-27) — die Spaltenerklärung sichtbar statt nur
             als Tooltip, den es auf dem Telefon nicht gibt -->
        <p class="muted small">${esc(t('tariff.switch.col.year1'))}: ${esc(t('tariff.switch.year1Title'))} · ${esc(t('tariff.switch.col.year2'))}: ${esc(t('tariff.switch.year2Title'))}. ${esc(t('tariff.switch.rankingHint'))}</p>
        ${d.dynamic_missing_market ? `<p class="infobox infobox--info">${esc(t('tariff.dynamic.missingMarket'))}</p>` : ''}

        <div class="card" style="margin-top: var(--sp-4)">
          <div class="card__title">${esc(t('tariff.switch.chartTitle'))}</div>
          <div class="chart-wrap h300"><canvas id="t-switch-chart"></canvas></div>
          <div data-role="t-switch-data"></div>
        </div>`}
  `;

  const add2 = box.querySelector('#t-addshadow-2');
  if (add2) add2.addEventListener('click', () => openShadowForm(container, null));

  wireConsumptionCopy(box, d, unit);
  wireSwitchDate(box, container);
  wireRowActions(box, container);
  if (offers.length) drawSwitchChart(box, d, unit);
}

/**
 * Die Karte, die den ganzen Ablauf trägt: Der erwartete Jahresverbrauch
 * ist exakt die Eingabe, die CHECK24 und Verivox verlangen. Deshalb steht
 * er groß und ist mit einem Klick kopierbar — der Nutzer geht damit raus
 * und kommt mit einem Angebot zurück.
 */
function consumptionCardHtml(d, unit) {
  const q = d.forecast || {};
  const quality = q.months_of_history != null
    ? tp('tariff.switch.basis', q.months_of_history, { months: q.months_of_history })
    : '';
  return `
    <div class="card switch-card switch-card--consumption">
      <div class="card__title">${esc(t('tariff.switch.expectedConsumption'))}</div>
      <p class="switch-bignum">
        <strong>${f.int(d.expected_consumption)}</strong> <span class="unit">${esc(unit)}</span>
      </p>
      <p class="muted small">${esc(t('tariff.switch.expectedHint'))}</p>
      ${billPortal() ? `<p class="small"><a href="${esc(billPortal().url)}" target="_blank" rel="noopener" data-role="portal">${icon('extern', { size: 16 })} ${esc(t('tariff.switch.portal', { country: billPortal().country }))}</a></p>` : ''}
      <button class="btn btn--sm btn--ghost" id="t-copy-consumption">
        <span aria-hidden="true">⧉</span> ${esc(t('tariff.switch.copy'))}
      </button>
      ${quality ? `<p class="muted small">${esc(quality)}</p>` : ''}
    </div>`;
}

/**
 * Wechseltermin und Kündigungsfrist. Die Frist ist das, was man im Alltag
 * verpasst — deshalb wird sie mit Restlaufzeit angezeigt und farblich
 * hervorgehoben, sobald es eng wird.
 */
export function timingCardHtml(d) {   // v3.11.0 (Nachprüfung) — exportiert für tests/rights.test.mjs
  const c = d.current;
  const src = {
    contract: t('tariff.switch.source.contract'),
    override: t('tariff.switch.source.override'),
    default:  t('tariff.switch.source.default'),
  }[d.switch_date_source] || '';

  let cancelLine = '';
  if (c && c.cancel_by) {
    const days = c.days_to_cancel;
    const cls = days == null ? '' : (days < 0 ? 'ton-fehler' : (days <= 45 ? 'ton-warn' : ''));
    const note = days == null ? ''
      : days < 0 ? t('tariff.switch.cancelPassed')
      : tp('tariff.switch.cancelIn', days, { days });
    cancelLine = `<p class="${cls}">
      ${esc(t('tariff.switch.cancelBy', { date: f.date(c.cancel_by) }))}${info('noticeDeadline')}
      ${note ? `<span class="muted">· ${esc(note)}</span>` : ''}
    </p>`;
  } else if (c && c.renewed && c.basis === 'basic_supply') {
    // v3.11.0 (Nachprüfung) — Grundversorgung: zwei Wochen Frist (§ 20 StromGVV/GasGVV, Prüfbericht 26)
    // v3.15.0 (C1) — mit ⓘ: Frist, Gültigkeit und Quelle aus dem Länderkern (nur, wo das Land sie nennt)
    cancelLine = `<p class="muted small" data-role="switch-basic">${esc(t('tariff.switch.basicNotice', { gvv: d.utility === 'gas' ? 'GasGVV' : 'StromGVV' }))}${basicNoticeInfo(d.utility)}</p>`;
  } else if (c && !c.renewed && c.basis === 'basic_supply') {
    // v3.14.0 — ebenso vor dem Ende und ohne Ende: immer zwei Wochen zu jedem Tag, keine eingetragene Frist „pflegen“
    cancelLine = `<p class="muted small" data-role="switch-basic">${esc(t('tariff.switch.basicNotice', { gvv: d.utility === 'gas' ? 'GasGVV' : 'StromGVV' }))}${basicNoticeInfo(d.utility)}</p>`;
  } else if (c && c.renewed) {
    // v3.11.0 (Nachprüfung NP2) — verlängert: Die App rechnet hier keinen Termin (Prüfbericht 59), auch nicht mit
    // eingetragener Frist; „Frist pflegen“ führte ins Leere. Mit Folgevertrag ist der Wechseltag dessen Beginn.
    cancelLine = d.switch_date_source === 'default' ? `<p class="muted small" data-role="switch-renewed">${esc(t('tariff.switch.renewedNotice'))}</p>` : '';
  } else if (c && c.notice_period_months == null && c.notice_period_days == null) {
    // Ohne gepflegte Frist keinen Termin behaupten, sondern danach fragen.
    cancelLine = `<p class="muted small">${esc(t('tariff.switch.noNotice'))}</p>`;
  }
  // v3.11.0 (Nachprüfung NP3) — Fernwärme ohne eingetragene Frist: die Verlängerung nach § 32 AVBFernwärmeV
  const renewsLine = c?.renewal_term && c.cancel_by && c.days_to_cancel != null && c.days_to_cancel < 0
    ? `<p class="muted small" data-role="switch-renews">${esc(t('tariff.switch.renewsUntil', { until: f.date(c.renewal_term.until), cancel: f.date(c.renewal_term.cancel_by) }))}</p>`
    : '';
  // v3.11.0 (Nachprüfung NP2) — verlängert: kein vergangenes „läuft bis …“, sondern „verlängert seit …“
  const runs = c?.end ? (c.renewed ? t('tariff.switch.renewedSince', { date: f.date(c.end) }) : t('tariff.switch.runsUntil', { date: f.date(c.end) })) : '';

  // Ist der Folgevertrag schon abgeschlossen, ist der Wechsel für die nächste
  // Periode bereits vollzogen — das muss dastehen, sonst wirkt der weit
  // entfernte Termin wie ein Fehler.
  const followUp = c?.follow_up
    ? `<p class="muted small">${esc(t('tariff.switch.followUp', {
        label: c.follow_up.label,
        from: f.date(c.follow_up.start),
        to: c.follow_up.end ? f.date(c.follow_up.end) : '—',
      }))}</p>`
    : '';

  return `
    <div class="card switch-card">
      <div class="card__title">${esc(t('tariff.switch.switchDate'))}${info('switchDate')}</div>
      <div class="switch-date-row">
        <input class="input" type="date" id="t-switch-date" value="${esc(d.switch_date || '')}"
               aria-label="${esc(t('tariff.switch.switchDate'))}">
        ${src ? `<span class="badge badge--info">${esc(src)}</span>` : ''}
        ${sel.switchDate ? `<button class="btn btn--sm btn--ghost" id="t-switch-reset">${esc(t('tariff.switch.reset'))}</button>` : ''}
      </div>
      ${c ? `<p class="muted small">${esc(t('tariff.switch.currentContract', { label: c.label }))}
             ${esc(runs)}</p>` : ''}
      ${followUp}
      ${cancelLine}
      ${renewsLine}
      <p class="muted small">${esc(tp('tariff.switch.window', d.window.months, {
        from: f.month(d.window.from), to: f.month(d.window.to), months: d.window.months }))}</p>
    </div>`;
}

/** v3.12.0 — „ab 900“ bzw. „bis 600“ (Spalte „Lohnt sich“), ohne Richtung nur die Menge. */
export function breakEvenLabel(direction, value) {
  if (direction === 'below') return t('tariff.switch.breakEvenUpTo', { value });
  if (direction === 'above') return t('tariff.switch.breakEvenFrom', { value });
  return String(value);
}

// v3.13.0 — exportiert für tests/rights.test.mjs (Bonus mit Datum in Jahr 1)
export function candidateRowHtml(c, unit, d) {
  if (!c.computable) {
    return `<tr class="${c.is_shadow ? 'row-shadow' : ''}" data-contract="${esc(c.contract_id)}">
      <td>${badgeFor(c)}${esc(c.label)}</td>
      <td colspan="4" class="muted">${esc(c.note || '')}</td>
      <td class="cell-actions">${rowActionsHtml(c)}</td>
    </tr>`;
  }

  const diff = c.vs_reference_year2_eur;
  // v2.10.0 (CALC-17) — Einspeisung: Beträge sind Erlöse, mehr ist besser
  const better = d?.higher_is_better ? diff > 0 : diff < 0;
  const worse  = d?.higher_is_better ? diff < 0 : diff > 0;
  const diffCls = diff == null ? '' : (better ? 'ton-ok' : (worse ? 'ton-fehler' : ''));
  const diffStr = c.is_reference
    ? `<span class="muted">${esc(t('tariff.switch.reference'))}</span>`
    : diff == null ? '<span class="dim">–</span>'
    : `${diff > 0 ? '+' : ''}${f.eur(diff)}${c.vs_reference_year2_pct != null
        ? ` <span class="muted">(${c.vs_reference_year2_pct > 0 ? '+' : ''}${f.num(c.vs_reference_year2_pct, 1)} %)</span>` : ''}`;

  // Der Break-even sagt mehr als eine Ersparnis auf den Euro: Liegt er weit
  // vom erwarteten Verbrauch weg, trägt die Entscheidung auch dann, wenn die
  // Prognose danebenliegt. Deshalb steht der Abstand in Prozent dabei.
  // v3.12.0 — mit Richtung: „ab“ (darüber günstiger) oder „bis“ (nur darunter günstiger, etwa ein höherer
  // Arbeitspreis mit niedrigerem Grundpreis); bis dahin stand jede Menge unter „Lohnt ab“
  const be = c.break_even_consumption;
  const beStr = c.is_reference ? '<span class="dim">–</span>'
    : be == null ? `<span class="dim" title="${esc(t('tariff.switch.breakEvenNone'))}">–</span>`
    : `${esc(breakEvenLabel(c.break_even_direction, f.int(be)))} <span class="muted">${esc(unit)}</span>${c.break_even_delta_pct != null
        ? `<div class="muted small">${esc(t('tariff.switch.breakEvenDelta', {
             pct: (c.break_even_delta_pct > 0 ? '+' : '') + f.num(c.break_even_delta_pct, 0) }))}</div>` : ''}`;

  // v3.13.0 — alle Boni, die Jahr 1 senken (Neukundenbonus und Boni mit Datum im ersten Jahr); ältere Server nur der Neukundenbonus
  const bonusY1 = c.bonus_year1_eur ?? c.signup_bonus_eur;
  const bonusLine = bonusY1
    ? `<div class="muted small">${esc(t('tariff.switch.bonusIncluded', { value: f.eur(bonusY1) }))}</div>`
    : '';

  const guaranteeLine = c.guarantee_ends_in_window
    ? `<div class="muted small ton-warn">${esc(t('tariff.switch.guaranteeEnds', {
         date: f.date(c.guarantee_until) }))}</div>`
    : '';

  const sens = c.sensitivity
    ? `<div class="muted small">${esc(t('tariff.switch.sensitivity', {
         low: f.eur(c.sensitivity.low), high: f.eur(c.sensitivity.high) }))}</div>`
    : '';

  return `<tr class="${c.is_shadow ? 'row-shadow' : ''}${c.is_reference ? ' row-reference' : ''}"
              data-contract="${esc(c.contract_id)}">
    <td>${badgeFor(c)}${esc(c.label)}${guaranteeLine}${dynamicNote(c)}</td>
    <td class="num">${f.eur(c.year1_eur)}${bonusLine}</td>
    <td class="num"><strong>${f.eur(c.year2_eur)}</strong>${sens}</td>
    <td class="num ${diffCls}">${diffStr}</td>
    <td class="num">${beStr}</td>
    <td class="cell-actions">${rowActionsHtml(c)}</td>
  </tr>`;
}

function badgeFor(c) {
  if (c.is_reference) return `<span class="badge">${esc(t('tariff.switch.current'))}</span> `;
  if (c.is_shadow)    return `<span class="badge badge--shadow">${esc(t('tariff.shadowBadge'))}</span> `;
  return '';
}

function rowActionsHtml(c) {
  if (!c.is_shadow) return '';
  return `
    <button class="btn btn--sm btn--ghost" data-edit-shadow="${esc(c.contract_id)}"
            title="${esc(t('tariff.action.edit'))}" aria-label="${esc(t('tariff.action.editNamed', { name: c.label || '' }))}">${icon('stift')}</button>
    <button class="btn btn--sm btn--ghost" data-delete-shadow="${esc(c.contract_id)}" data-name="${esc(c.label || '')}"
            title="${esc(t('tariff.action.delete'))}" aria-label="${esc(t('tariff.action.deleteNamed', { name: c.label || '' }))}">${icon('eimer')}</button>`;
}

/**
 * Der Kostenverlauf über das Vergleichsfenster — ein Angebot über den
 * Bestandsvertrag gelegt. Monatlich statt als Jahressumme, weil man erst
 * daran sieht, wo die Differenz herkommt: Bei Gas entsteht sie fast
 * vollständig im Winter.
 *
 * Monate jenseits der Preisgarantie werden gestrichelt gezeichnet — dort
 * ist der Preis eine Annahme, keine Zusage.
 */
function drawSwitchChart(box, d, unit) {
  const canvas = box.querySelector('#t-switch-chart');
  if (!canvas) return;
  const usable = (d.candidates || []).filter(c => c.computable && c.monthly?.length);
  if (!usable.length) return;

  // Farben als Hex aus der Utilities-SSOT bzw. als feste Palette. NICHT über
  // `getComputedStyle(--util-…)`: Das liefert im Hellmodus
  // `color-mix(in srgb, … )`, und die Canvas-API verwirft solche Werte
  // stillschweigend — die Fläche wird schwarz und verdeckt alles darunter.
  // v2.15.0 — über utilColor(): je Theme getönt und beim Umschalten neu
  const uColor = currentUtility?.color ? currentUtility : { color: '#4a90e2' };
  const offerColors = ['#8b5cf6', '#2563eb', '#d97706', '#dc2626'].map(color => ({ color }));

  const months = monthShortNames();
  const labels = usable[0].monthly.map(m => {
    const mn = parseInt(m.ym.slice(5, 7), 10);
    return `${months[mn - 1]} ${m.ym.slice(2, 4)}`;
  });

  let offerIndex = 0;
  const datasets = usable.map(c => {
    let color = uColor;
    if (!c.is_reference) {
      color = offerColors[offerIndex % offerColors.length];
      offerIndex++;
    }
    return {
      label: c.label,
      data: c.monthly.map(m => m.cost),
      borderColor: utilColor(color),
      backgroundColor: utilColor(color, 0.13),
      borderWidth: c.is_reference ? 2.5 : 2,
      // Nur die Referenz wird gefüllt, und zwar schwach: Die Angebote laufen
      // darüber und müssen sichtbar bleiben — sonst verdeckt der Bestand
      // genau das, was man vergleichen will.
      fill: c.is_reference ? 'origin' : false,
      tension: 0.25,
      pointRadius: 2,
      // Abschnitte jenseits der Preisgarantie gestrichelt.
      segment: {
        borderDash: ctx => (c.monthly[ctx.p1DataIndex]?.beyond_guarantee ? [5, 4] : undefined),
      },
    };
  });

  // v2.15.0 (Review FE-16) — der Wechselblock baut sein Canvas bei jedem
  // Terminwechsel neu; das alte Chart hing sonst abgehängt im Speicher
  charts.switch?.destroy();
  charts.switch = makeChart(canvas, {
    type: 'line',
    data: { labels, datasets },
    options: {
      responsive: true, maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: {
        legend: { display: true, position: 'bottom' },
        tooltip: { callbacks: { label: ctx => `${ctx.dataset.label}: ${f.eur(ctx.parsed.y)}` } },
      },
      scales: { y: { beginAtZero: true, title: { display: true, text: getCurrencySymbol() } } },
    },
  }, { label: t('tariff.switch.chartAlt', { unit }) });

  // v3.15.0 (Sichtung E84) — die Kosten je Monat und Tarif als Tabelle unter dem Diagramm, aus denselben Reihen
  const extra = canvas.closest('.card')?.querySelector('[data-role="t-switch-data"]');
  if (extra) {
    extra.innerHTML = chartTableHtml({
      caption: t('tariff.switch.chartTitle'),
      columns: [t('utility.monthlyTable.colMonth'), ...usable.map(c => c.label)],
      rows: usable[0].monthly.map((m, i) => [f.month(m.ym), ...usable.map(c => (c.monthly[i]?.cost == null ? null : f.eur(c.monthly[i].cost)))]),
    });
  }
}

function wireConsumptionCopy(box, d, unit) {
  const btn = box.querySelector('#t-copy-consumption');
  if (!btn) return;
  btn.addEventListener('click', () => {
    // Ohne Tausendertrennung und ohne Einheit — so, wie die Portale es
    // im Eingabefeld erwarten.
    const raw = String(Math.round(d.expected_consumption));
    // v2.11.0 — mit Rückfall für den Betrieb über http:// (FE-24)
    copyText(raw).then(ok => ok
      ? toastOk(t('tariff.switch.copied', { value: raw, unit }))
      : toastErr(t('tariff.switch.copyFail')));
  });
}

function wireSwitchDate(box, container) {
  const input = box.querySelector('#t-switch-date');
  if (input) {
    input.addEventListener('change', () => {
      sel.switchDate = input.value || null;
      loadSwitch(container);
    });
  }
  const reset = box.querySelector('#t-switch-reset');
  if (reset) {
    reset.addEventListener('click', () => { sel.switchDate = null; loadSwitch(container); });
  }
}

// ─────────────────────────────────────────────────────────────────────
// Block 2 — Rückblick auf echte Monate
// ─────────────────────────────────────────────────────────────────────

async function loadRetro(container) {
  const box = container.querySelector('#t-retro');
  if (!box || !sel.meterId) return;

  let data;
  try {
    data = await api.tariffComparison(sel.utility, sel.meterId, sel.year);
  } catch (e) {
    box.innerHTML = `<div class="infobox infobox--fehler">${esc(e.message || e)}</div>`;
    return;
  }
  lastRetro = data;

  // v2.12.0 — ein gewähltes Jahr ohne Zeilen blendete den ganzen Rückblick
  // samt Jahresauswahl aus; jetzt bleibt die Auswahl mit einem Hinweis stehen
  const noRows = !data.rows || data.rows.length === 0;
  if (!data.supported || (noRows && !sel.year)) {
    box.innerHTML = '';
    return;
  }

  const unit = data.unit || 'kWh';
  const anyPartial = (data.rows || []).some(r => !r.covers_full_period);

  // v3.15.0 (Feinschliff F3, A5-17) — der eine Aufklapper (lib/blocks.js), zu beim ersten Aufruf, gemerkt je Gerät; bis
  // dahin ein rohes <details> mit kleinem ▸
  box.innerHTML = foldHtml({ id: 'tariff-retro-head', title: t('tariff.retro.heading'), cls: 'retro-block', key: 'et.fold.tariff-retro', body: `
      <p class="muted small">${esc(t('tariff.retro.intro'))}</p>

      <div class="toolbar toolbar--sub">
        <label>${esc(t('tariff.year'))}
          <select class="select" id="t-year"><option value="">${esc(t('tariff.wholePeriod'))}</option>${yearOpts(data.years)}</select>
        </label>
        <span class="muted small">
          ${data.period.from
            ? esc(t('tariff.periodRange', { label: data.period.label, from: f.month(data.period.from), to: f.month(data.period.to) }))
            : esc(t('tariff.period', { label: data.period.label }))}
          ${data.real_total_eur != null
            ? ` · ${esc(t('tariff.realTotal', { value: f.eur(data.real_total_eur) }))}` : ''}
        </span>
      </div>

      <div class="table-wrap">
        <table class="data-table tariff-table">
          <thead><tr>
            <th scope="col">${esc(t('tariff.col.tariff'))}</th>
            <th scope="col">${esc(t('tariff.col.period'))}</th>
            <th scope="col" class="num">${esc(t('tariff.col.consumption'))}</th>
            <th scope="col" class="num">${esc(t('tariff.col.cost'))}</th>
            <th scope="col" class="num">${esc(t('tariff.col.unitCost', { unit }))}</th>
            <th scope="col" class="num">${esc(t('tariff.col.savings'))}</th>
          </tr></thead>
          <tbody>${noRows
            ? `<tr><td colspan="6" class="muted">${esc(data.note || '')}</td></tr>`
            : data.rows.map(r => retroRowHtml(r, unit, !!data.higher_is_better)).join('')}</tbody>
        </table>
      </div>

      ${anyPartial ? `<p class="muted small">${esc(t('tariff.partialHint'))}</p>` : ''}
      <p class="muted small">${esc(t('tariff.col.unitCost', { unit }))}: ${esc(t('tariff.unitCostTitle'))}</p>
      <p class="muted small">${esc(t('tariff.legend'))}</p>
  ` });
  wireFolds(box);

  const yearSel = box.querySelector('#t-year');
  if (yearSel) {
    yearSel.value = sel.year || '';
    yearSel.addEventListener('change', e => {
      sel.year = e.target.value || null;
      // Den Abschnitt offen halten — der Nutzer arbeitet gerade darin.
      loadRetro(container).then(() => {
        const d = container.querySelector('.retro-block');
        if (d) setFold(d, true);
      });
    });
  }
}

/** Eine Zeile des Rückblicks (exportiert für die Tests). */
export function retroRowHtml(r, unit, higherIsBetter = false) {
  const vs = r.vs_real_eur;
  const good = higherIsBetter ? vs > 0 : vs < 0;
  const bad  = higherIsBetter ? vs < 0 : vs > 0;
  const vsCls = vs == null ? '' : (good ? 'ton-ok' : (bad ? 'ton-fehler' : ''));
  const vsStr = vs == null
    ? '<span class="dim">–</span>'
    : `${vs > 0 ? '+' : ''}${f.eur(vs)}${r.vs_real_pct != null
        ? ` <span class="muted">(${r.vs_real_pct > 0 ? '+' : ''}${f.pct(r.vs_real_pct / 100, 1)})</span>` : ''}`;
  // v3.15.1 (#134) — der Unterschied zählt nur ganz abgerechnete Monate; sind es weniger als in der Summe, steht es dabei
  const vsNote = r.is_shadow && vs != null && r.vs_real_months < r.months_covered
    ? `<div class="muted small" data-role="tariff-vs-months">${esc(tp('tariff.vsRealMonths', r.vs_real_months, { count: r.vs_real_months }))}</div>` : '';

  const monthsLabel = tp('tariff.months', r.months_covered);
  const periodCell = r.covers_full_period
    ? `<span class="muted">${esc(monthsLabel)}</span>`
    : `<span class="badge badge--info">${esc(monthsLabel)}</span>`;

  const showProjection = sel.year != null && !r.covers_full_period
    && r.projected_full_eur != null && lastRetro;
  const projected = showProjection
    ? `<div class="muted small">${esc(t('tariff.projectedFull', {
        months: lastRetro.period.months, value: f.eur(r.projected_full_eur) }))}</div>`
    : '';
  // v3.7.0 (GitHub #35) — welche Boni im Betrag stecken, mit Art und Notiz
  const bonusLinesText = (r.bonus_eur || 0) > 0 ? bonusDetailLines(r.bonus_items).join(' · ') : '';
  const bonusNote = bonusLinesText
    ? `<div class="muted small" data-role="tariff-bonus">${esc(t('tariff.bonusIncludedIn', { lines: bonusLinesText }))}</div>` : '';

  return `<tr class="${r.is_shadow ? 'row-shadow' : ''}">
    <td>${r.is_shadow ? `<span class="badge badge--shadow">${esc(t('tariff.shadowBadge'))}</span> ` : ''}${esc(r.label)}${dynamicNote(r)}</td>
    <td>${periodCell}</td>
    <td class="num">${f.int(r.consumption)} ${esc(unit)}</td>
    <td class="num"><strong>${r.total_eur != null ? f.eur(r.total_eur) : '<span class="dim">–</span>'}</strong>${projected}${bonusNote}</td>
    <td class="num">${r.unit_cost_ct != null ? f.num(r.unit_cost_ct, 2) : '<span class="dim">–</span>'}</td>
    <td class="num ${vsCls}">${vsStr}${vsNote}</td>
  </tr>`;
}

// ─────────────────────────────────────────────────────────────────────
// Angebote pflegen
// ─────────────────────────────────────────────────────────────────────

function wireRowActions(box, container) {
  box.querySelectorAll('[data-edit-shadow]').forEach(b =>
    b.addEventListener('click', async () => {
      const id = b.getAttribute('data-edit-shadow');
      let existing = null;
      try {
        const all = await api.contracts(sel.utility);
        existing = all.find(c => c.id === id) || null;
      } catch (e) { toastErr(e.message || e); return; }
      openShadowForm(container, existing);
    }));

  box.querySelectorAll('[data-delete-shadow]').forEach(b =>
    b.addEventListener('click', async () => {
      const ok = await confirmModal({
        title: t('tariff.shadow.deleteTitle'),
        message: t('tariff.shadow.deleteMessageNamed', { name: b.dataset.name || '' }),   // v2.12.0 (Review UI-22)
        confirmLabel: t('tariff.shadow.deleteConfirm'),
        danger: true,
      });
      if (!ok) return;
      try {
        await api.deleteContract(sel.utility, b.getAttribute('data-delete-shadow'));
        toastOk(t('tariff.shadow.deleted'));
        await loadAll(container);
      } catch (e) { toastErr(e.message || e); }
    }));
}

/**
 * Anlegen und Bearbeiten teilen ein Formular. `existing` = null → anlegen.
 *
 * Die Felder folgen dem, was auf einem Angebot bei CHECK24 oder Verivox
 * tatsächlich steht: Arbeitspreis, Grundpreis, Neukundenbonus als Betrag
 * (nicht als Gutschriftsdatum — das kennt beim Anlegen niemand),
 * Preisgarantie und Mindestlaufzeit.
 */
function openShadowForm(container, existing, preset = {}) {
  const isEdit = !!existing;
  const unit = (lastSwitch && lastSwitch.unit) || (lastRetro && lastRetro.unit) || 'kWh';
  const wp0 = existing?.working_prices?.[0] || {};
  const bp0 = existing?.base_prices?.[0] || (existing?.dynamic ? { eur_per_month: existing.dynamic.base_eur_month } : {});
  // v3.1.0 (H6, MKT-12); v3.15.0 (B4) — aus der Karte „Lohnt sich ein dynamischer Tarif?“ mit gesetztem Häkchen
  const isDyn = existing?.price_model === 'dynamic' || (!existing && !!preset.dynamic);
  // Ein neues Angebot gilt ab dem Wechseltermin — das ist die Zahl, die die
  // App gerade ausgerechnet hat, und damit die sinnvollste Vorbelegung.
  const start = existing?.start
    || (lastSwitch && lastSwitch.switch_date)
    || `${new Date().getFullYear()}-01-01`;

  openModal({
    title: isEdit ? t('tariff.shadow.titleEdit') : t('tariff.shadow.title'),
    body: `
      <p class="muted small">${esc(t('tariff.shadow.intro'))}</p>
      <!-- v3.4.0 (N1021) — Formularraster statt .form-grid: Dort übersteuerte
           label{display:flex} das hidden-Attribut, und „Aufschlag" und
           „Umsatzsteuer" standen auch ohne dynamischen Tarif im Formular -->
      <div class="fgrid">
        <div class="field"><label for="s-label">${esc(t('tariff.shadow.label'))}</label><input class="input input--text" type="text" id="s-label"
          ${maxAttr('contracts', 'shadow_label')} value="${esc(existing?.shadow_label || existing?.tariff_name || '')}"
          placeholder="${esc(t('tariff.shadow.labelPlaceholder'))}"></div>
        <div class="field"><label for="s-prov">${esc(t('tariff.shadow.provider'))}</label><input class="input input--text" type="text" id="s-prov"
          value="${esc(existing?.provider || '')}"
          placeholder="${esc(t('tariff.shadow.providerPlaceholder'))}"></div>
        ${sel.utility === 'strom' ? `
        <div class="field field--full" data-min-level="advanced"><label class="check"><input type="checkbox" id="s-dyn" ${isDyn ? 'checked' : ''}>
          ${esc(t('tariff.dynamic.toggle'))}${info('dynamicTariff')}</label></div>
        <div class="field field--s" data-dyn><label for="s-markup">${esc(t('tariff.dynamic.markup'))}</label><input class="input" type="text" inputmode="decimal" autocomplete="off" id="s-markup"
          value="${esc(formatForInput(existing?.dynamic?.markup_ct_per_kwh))}">
          <span class="settings-field__hint">${esc(t('tariff.dynamic.markupHint'))}</span></div>
        <div class="field field--s" data-dyn><label for="s-vat">${esc(t('tariff.dynamic.vat'))}</label><input class="input" type="text" inputmode="decimal" autocomplete="off" id="s-vat"
          value="${esc(formatForInput(existing?.dynamic?.vat_pct ?? 19))}"></div>
        <div class="field field--s" data-dyn><label for="s-metering">${esc(t('tariff.dynamic.metering'))}</label><input class="input" type="text" inputmode="decimal" autocomplete="off" id="s-metering"
          value="${esc(formatForInput(existing?.dynamic?.metering_eur_year))}" placeholder="${esc(t('tariff.dynamic.meteringPlaceholder'))}">
          <span class="settings-field__hint">${esc(t('tariff.dynamic.meteringHint'))}</span></div>` : ''}
        <div class="field field--s" data-fixed><label for="s-wp">${esc(t('tariff.shadow.workingPrice', { unit }))}</label><input class="input" type="text" inputmode="decimal" autocomplete="off" id="s-wp"
          value="${esc(formatForInput(wp0.ct_per_kwh))}" placeholder="${esc(t('tariff.shadow.workingPlaceholder'))}"></div>
        <div class="field field--s"><label for="s-bp">${esc(t('tariff.shadow.basePrice'))}</label><input class="input" type="text" inputmode="decimal" autocomplete="off" id="s-bp"
          value="${esc(formatForInput(bp0.eur_per_month))}" placeholder="${esc(t('tariff.shadow.basePlaceholder'))}"></div>
        <div class="field field--s"><label for="s-bonus">${esc(t('tariff.shadow.signupBonus'))}</label><input class="input" type="text" inputmode="decimal" autocomplete="off" id="s-bonus"
          value="${esc(formatForInput(existing?.signup_bonus_eur, 2))}" placeholder="${esc(t('tariff.shadow.signupBonusPlaceholder'))}">
          <span class="settings-field__hint">${esc(t('tariff.shadow.signupBonusHint'))}</span></div>
        <div class="field field--s field--new"><label for="s-start">${esc(t('tariff.shadow.start'))}</label><input class="input" type="date" id="s-start" value="${esc(start)}"></div>
        <div class="field field--s"><label for="s-end">${esc(t('tariff.shadow.end'))}</label><input class="input" type="date" id="s-end" value="${esc(existing?.end || '')}">
          <span class="settings-field__hint">${esc(t('tariff.shadow.endHint'))}</span></div>
        <div class="field field--s"><label for="s-guarantee">${esc(t('tariff.shadow.priceGuarantee'))}</label><input class="input" type="date" id="s-guarantee"
          value="${esc(existing?.price_guarantee_until || '')}">
          <span class="settings-field__hint">${esc(t('tariff.shadow.priceGuaranteeHint'))}</span></div>
        <div class="field field--s"><label for="s-notice">${esc(t('tariff.shadow.noticePeriod'))}</label><input class="input" type="text" inputmode="numeric" autocomplete="off" id="s-notice"
          value="${esc(String(existing?.notice_period_months ?? ''))}"
          placeholder="${esc(t('tariff.shadow.noticePeriodPlaceholder'))}">
          <span class="settings-field__hint">${esc(t('tariff.shadow.noticePeriodHint'))}</span></div>
      </div>`,
    footer: `
      <button type="button" class="btn btn--ghost" data-act="cancel">${esc(t('common.cancel'))}</button>
      <button type="button" class="btn btn--primary" data-act="save">${esc(isEdit ? t('tariff.shadow.save') : t('tariff.shadow.create'))}</button>`,
    onMount: ({ bodyEl, modalEl, close }) => {
      modalEl.querySelector('[data-act="cancel"]').addEventListener('click', () => close(null));
      // v3.1.0 (H6) — dynamisch: Aufschlag statt Arbeitspreis
      const dynBox = bodyEl.querySelector('#s-dyn');
      const syncDyn = () => {
        const on = !!dynBox?.checked;
        bodyEl.querySelectorAll('[data-dyn]').forEach(el => { el.hidden = !on; });
        bodyEl.querySelectorAll('[data-fixed]').forEach(el => { el.hidden = on; });
      };
      dynBox?.addEventListener('change', syncDyn);
      syncDyn();
      const saveBtn = modalEl.querySelector('[data-act="save"]');
      saveBtn.addEventListener('click', guardSubmit(saveBtn, async () => {
        const val = id => bodyEl.querySelector(id).value.trim();
        // v2.5.3 — parseDecimal statt parseFloat (FE-02): „12,5" und „1.250"
        // kamen je nach Browser als leer oder als 1,25 an. Leere optionale
        // Felder bleiben null; was gefüllt, aber keine Zahl ist, wird gemeldet
        // statt still verworfen (vorher fiel ein unlesbarer Grundpreis weg).
        const optional = (id) => {
          const raw = val(id);
          const el = bodyEl.querySelector(id);
          const n = raw === '' ? null : parseDecimal(raw);
          const bad = raw !== '' && n === null;
          el.classList.toggle('invalid', bad);
          return bad ? undefined : n;
        };
        const startVal = val('#s-start');
        const dyn = !!bodyEl.querySelector('#s-dyn')?.checked;
        const markup = dyn ? optional('#s-markup') : null;
        const vat = dyn ? optional('#s-vat') : null;
        const metering = dyn ? optional('#s-metering') : null;   // v3.15.0 (B4) — leer: Vorgabe aus den Obergrenzen
        const wp = dyn ? 0 : parseDecimal(val('#s-wp'));
        const bp = optional('#s-bp');
        const bonus = optional('#s-bonus');
        const noticeRaw = val('#s-notice');
        const noticeOk = noticeRaw === '' || (/^\d{1,2}$/.test(noticeRaw) && Number(noticeRaw) <= 24);
        bodyEl.querySelector('#s-notice').classList.toggle('invalid', !noticeOk);
        bodyEl.querySelector('#s-wp').classList.toggle('invalid', wp === null);
        const label = val('#s-label');
        if (!label || !startVal || wp === null) { toastErr(t('tariff.shadow.validation')); return; }
        if (bp === undefined || bonus === undefined || markup === undefined || vat === undefined || metering === undefined) {
          toastErr(t('common.invalidNumber', { example: formatForInput(1234.5) }));
          return;
        }
        if (!noticeOk) { toastErr(t('errors.contract.noticeOutOfRange')); return; }

        const payload = {
          ...(sel.isGroup ? { meter_group_id: sel.meterId } : { meter_id: sel.meterId }),   // v3.1.0 (H6)
          provider: val('#s-prov'),
          tariff_name: label,
          start: startVal,
          end: val('#s-end') || null,
          is_shadow: true,
          shadow_label: label,
          working_prices: dyn ? [] : [{ from: startVal, ct_per_kwh: wp }],
          base_prices: dyn || bp === null ? [] : [{ from: startVal, eur_per_month: bp }],
          // v3.1.0 (H6, MKT-12) — Dynamik-Check: Börsenpreis je Monat + Aufschlag
          price_model: dyn ? 'dynamic' : null,
          ...(dyn ? { dynamic: { markup_ct_per_kwh: markup ?? 0, base_eur_month: bp ?? 0, vat_pct: vat ?? 19,
            ...(metering !== null ? { metering_eur_year: metering } : {}) } } : {}),
          signup_bonus_eur: bonus,
          price_guarantee_until: val('#s-guarantee') || null,
          notice_period_months: noticeRaw === '' ? null : Number(noticeRaw),
        };
        try {
          if (isEdit) await api.updateContract(sel.utility, existing.id, payload);
          else        await api.createContract(sel.utility, payload);
          toastOk(isEdit ? t('tariff.shadow.updated') : t('tariff.shadow.created'));
          close(null);
          await loadAll(container);
        } catch (e) { toastErr(t('tariff.shadow.error', { msg: e.message || e })); }
      }));
    },
  });
}

// v2.12.0 (Review UI-31) — nur Jahre mit Daten (`years` aus der Antwort);
// ältere Server ohne das Feld: wie bisher die letzten sieben Jahre
function yearOpts(years) {
  const now = new Date().getFullYear();
  const list = Array.isArray(years) && years.length ? years : Array.from({ length: 7 }, (_, i) => now - i);
  return list.map(y => `<option value="${esc(y)}" ${String(y) === String(sel.year) ? 'selected' : ''}>${esc(y)}</option>`).join('');
}
