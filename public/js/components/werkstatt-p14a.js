// =====================================================================
// v3.15.0 (W4) — § 14a in der Werkstatt in drei Stufen, Ansicht für Experten und Rechenweg.
//
// Rechnet nichts: alles aus der Antwort von POST /api/forecast/scenario/stages (ScenarioStages, WorkshopPara14a):
//   • `p14a` — Jahr, Netz-Arbeitspreis mit Herkunft, je Stufe die Geräte mit Modul, Netzbezug und Betrag;
//   • `steps[].values.p14a` — der Rechenweg je Schritt mit den eingesetzten Zahlen.
// Die Sätze des Rechenwegs sind dieselben wie in Kapitel 7 des Berichts (WorkshopReportModel::p14aWay), damit Seite und PDF
// dasselbe sagen. Die Wahl des Moduls der neuen Wärmepumpe und der Aufbau eines neuen Zählpunkts mit PV gehen über
// `data-p14a` an views/werkstatt.js (Zustand `st.p14a`, lib/werkstatt.js stagesBody).
// =====================================================================
import { t, getCurrencyMinor, getCurrencySymbol } from '../lib/i18n.js';
import { fmt, escapeHtml as esc } from '../lib/format.js';

/** Posten von § 14a in den Beträgen je Energieträger (ScenarioStages::P14A_KEY). */
export const P14A_KEY = 'strom_p14a';
/** Wahl für die neue Wärmepumpe (WorkshopPara14a::MODULES) und Aufbau des neuen Zählpunkts (Para14aService::NEW_POINTS). */
export const P14A_MODULES = ['best', 'module1', 'module2'];
export const P14A_POINTS = ['cascade', 'parallel'];
/** Herkunft des Netzbezugs je Gerät (`kwh_basis`) mit eigenem Satz. */
const BASES = new Set(['workshop', 'workshop_hours', 'model', 'measured', 'intervals', 'cascade', 'estimate', 'estimate_grid']);

/** Name eines Geräts: der Zähler, sonst die Art (neu: „Neue Wärmepumpe“, „Neue Wallbox“). */
export function p14aDevice(d) {
  const name = String(d?.name || '').trim();
  if (name) return name;
  if (d?.kind === 'heat_pump') return t('werkstatt.p14a.device.newHeatPump');
  if (d?.kind === 'ev') return t('werkstatt.p14a.device.newWallbox');
  return d?.role === 'ev_charger' ? t('werkstatt.p14a.device.wallbox') : t('werkstatt.p14a.device.heatPump');
}

/**
 * Die Sätze des Rechenwegs für ein Gerät (wie WorkshopReportModel::p14aWay); beim ersten Gerät eines Schritts vorweg, woher der
 * Netz-Arbeitspreis kommt (Lead F6). @returns {string[]}
 */
export function p14aWayLines(d, first = false) {
  const device = p14aDevice(d), minor = getCurrencyMinor();
  const out = [];
  if (first && d.ap_source === 'module1' && d.ap_contract) {
    out.push(t(d.ap_meter ? 'werkstatt.report.way.p14aApMeter' : 'werkstatt.report.way.p14aApContract', { ap: fmt.num(d.ap_ct, 3), minor, contract: d.ap_contract, meter: d.ap_meter || '' }));
  }
  else if (first && d.ap_source === 'input') out.push(t('werkstatt.report.way.p14aApEntered', { ap: fmt.num(d.ap_ct, 3), minor }));
  if (d.module === 'module2') {
    // feste Stellen wie der Bericht (WorkshopReportModel::num): 3 beim Preis je kWh, 1 bei der Menge
    out.push(t('werkstatt.report.way.p14aModule2', { device, d: fmt.num(d.d_ct, 3), u: fmt.num(d.u_ct, 3), minor, kwh: fmt.num(d.kwh, 1),
      k: fmt.eur(d.k_eur), l: fmt.eur(d.l_eur ?? 0), amount: fmt.eur(d.amount_eur) }));
  } else if (d.module1_shared) {
    out.push(t('werkstatt.report.way.p14aShared', { device }));
  } else {
    out.push(t('werkstatt.report.way.p14aModule1', { device, flat: fmt.eur(d.flat_eur), kwh: fmt.int(d.ap_kwh), ap: fmt.num(d.ap_ct, 3), minor, amount: fmt.eur(d.amount_eur) }));
  }
  if (d.module2_more_eur != null) {
    out.push(t(d.reason_code === 'new_point_needed' ? 'werkstatt.report.way.p14aNewPoint' : 'werkstatt.report.way.p14aMore', { device, amount: fmt.eur(d.module2_more_eur) }));
  }
  // wie die Karte: Modul 1 senkt das Netzentgelt eines eigenen Zählpunkts nicht unter 0 (Tenor 1.c)
  if (d.module === 'module1' && (d.flags || []).includes('module1_floor_possible')) out.push(t('tariff.para14a.flag.module1_floor_possible', { cur: getCurrencySymbol() }));
  return out;
}

/** Rechenweg eines Schritts (`steps[].values`): nur mit § 14a, sonst leer. */
export function p14aWayHtml(values) {
  const rows = values?.p14a || [];
  if (!rows.length) return '';
  return `<ul class="wk-list">${rows.flatMap((d, i) => p14aWayLines(d, i === 0)).map(l => `<li>${esc(l)}</li>`).join('')}</ul>`;
}

/** Die Geräte mit § 14a je Stufe, wie gerechnet (Stufe 2 Hebel, E-Auto, neue Wärmepumpe). */
export function p14aRows(r) {
  const p = r?.p14a;
  if (!p) return [];
  const out = [];
  for (const stage of ['saved', 'reference', 'invested']) {
    for (const d of p[stage]?.devices || []) {
      if (!d.module) continue;
      // dasselbe Gerät steht in späteren Stufen noch einmal (Stufe 2 trägt weiter): nur dort, wo es dazukommt
      if (out.some(x => x.d.kind === d.kind && x.d.id === d.id)) continue;
      out.push({ stage, d });
    }
  }
  return out;
}

/**
 * Experte, Stufe 3: Wahl des Moduls der neuen Wärmepumpe, Aufbau eines neuen Zählpunkts (nur mit PV), Arbeitspreis mit
 * Herkunft und je Gerät Modul, Netzbezug mit Herkunft und Betrag. Ohne § 14a im Haus leer.
 * @param {object} r Antwort
 * @param {object} st Zustand der Seite
 * @param {{pv?: boolean}} [o] PV im Haus oder in der Wahl
 */
export function p14aExpertHtml(r, st, { pv = false } = {}) {
  const p = r?.p14a;
  if (!p) return '';
  const minor = getCurrencyMinor();
  const sel = (key, opts, value, label, text) => `<label class="wk-field"><span>${esc(label)}</span><select class="input" data-p14a="${key}">${
    opts.map(o => `<option value="${o}"${o === value ? ' selected' : ''}>${esc(text(o))}</option>`).join('')}</select></label>`;
  // die Wahl gilt nur einer neuen Wärmepumpe: nur in einem Haus mit Heizung mit Brennstoff (`heating`), den Aufbau nur mit PV
  const newHp = !!r.heating;
  const choice = (newHp ? sel('module', P14A_MODULES, st?.p14a?.module || 'best', t('werkstatt.p14a.choice.label'), (o) => t(`werkstatt.p14a.choice.${o}`)) : '')
    + (newHp && pv ? sel('new_point', P14A_POINTS, st?.p14a?.new_point || 'cascade', t('tariff.para14a.newPoint.label'), (o) => t(`tariff.para14a.newPoint.${o}`)) : '');
  const ap = p.ap_origin === 'open' || p.ap_ct == null ? t('werkstatt.p14a.ap.open')
    : t(p.ap_origin === 'entered' ? 'werkstatt.p14a.ap.entered' : p.module1_contract?.meter ? 'werkstatt.p14a.ap.houseMeter' : 'werkstatt.p14a.ap.house',
      { ap: fmt.num(p.ap_ct, 3), minor, contract: p.module1_contract?.label || '', meter: p.module1_contract?.meter || '' });
  const stageName = (s) => (s === 'reference' ? t('werkstatt.stage.reference') : t(`werkstatt.stage.${s === 'saved' ? 2 : 3}`));
  const rows = p14aRows(r).map(({ stage, d }) => `<tr><th scope="row">${esc(p14aDevice(d))}</th><td>${esc(stageName(stage))}</td>
      <td>${esc(d.module === 'module2' ? t('werkstatt.p14a.module2') : t('werkstatt.p14a.module1'))}</td>
      <td class="num">${d.kwh == null ? '–' : `${esc(fmt.int(d.kwh))} kWh`}${BASES.has(d.kwh_basis) ? `<br><small class="wk-sub">${esc(t(`werkstatt.p14a.basis.${d.kwh_basis}`))}</small>` : ''}</td>
      <td class="num">${esc(fmt.eur(d.amount_eur))}</td></tr>`).join('');
  const table = rows ? `<div class="table-wrap"><table class="table table--compact"><caption class="sr-only">${esc(t('werkstatt.p14a.title'))}</caption>
      <thead><tr><th scope="col">${esc(t('werkstatt.p14a.col.device'))}</th><th scope="col">${esc(t('werkstatt.p14a.col.stage'))}</th><th scope="col">${esc(t('werkstatt.p14a.col.module'))}</th>
      <th scope="col" class="num">${esc(t('werkstatt.p14a.col.kwh'))}</th><th scope="col" class="num">${esc(t('werkstatt.p14a.col.amount'))}</th></tr></thead><tbody>${rows}</tbody></table></div>` : '';
  // die Geräte der Stufen tragen die Rechnung der Karte in `result`: dieselben Felder wie der Rechenweg je Schritt
  const wayRow = (d) => ({ ...d, flat_eur: d.result?.flat_eur, ap_kwh: (d.result?.ref_kwh ?? 0) * (d.result?.stability ?? 0), ap_ct: d.result?.ap_ct,
    d_ct: d.result?.module2_saving_ct, u_ct: d.result?.levy_ct, k_eur: d.result?.extra_cost_eur, l_eur: d.result?.self_use_loss_eur,
    ap_source: d.result?.ap_source, ap_contract: p.module1_contract?.label || null, ap_meter: p.module1_contract?.meter || null, flags: d.result?.flags || [] });
  const way = p14aRows(r).flatMap(({ d }) => p14aWayLines(wayRow(d)));
  return `<div class="wk-p14a" data-role="wk-p14a"><h4 class="wk-h4">${esc(t('werkstatt.p14a.title'))}</h4>
    ${choice ? `<div class="wk-frame">${choice}</div>` : ''}
    <p class="wk-sub">${esc(ap)}</p>${table}${way.length ? `<ul class="wk-list">${way.map(l => `<li>${esc(l)}</li>`).join('')}</ul>` : ''}
    <p class="wk-sub">${esc(t('werkstatt.p14a.note'))}</p></div>`;
}
