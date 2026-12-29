// =====================================================================
// Energietracker — Rechnung prüfen (F1012, v2.5.0; eigene Seite seit v2.11.0)
//
// Rechnet die Versorgerrechnung nach: Für den gewählten Zeitraum liefert das
// Backend Abschnitte an jeder Ablesung (bei Gas auch an jedem
// Brennwertwechsel, sonst an Vertrags- und Preisstichtagen) — mit Menge und,
// seit v3.1.0, mit den Kosten nach denselben Regeln wie Monatssicht und Saldo.
//
// v3.1.0 (Paket H5, UI-35/MKT-17) — für alle Arten mit Zählerständen und
// Verträgen (Gas, Strom, Fernwärme, Wasser), dazu „Laut Rechnung": die Werte
// des Versorgers eintragen, die App zeigt die Abweichung und bucht das
// Ergebnis auf Wunsch als Sonderzahlung.
// =====================================================================

import { api } from '../api.js';
import { activeUtilities, getSettings } from '../state.js';
import { fmt, escapeHtml, parseDecimal, formatForInput, todayIso } from '../lib/format.js';
import { toastErr, toastOk } from '../components/toast.js';
import { confirmModal } from '../components/modal.js';
import { t, tp, getCurrencyMinor } from '../lib/i18n.js';
import { info } from '../components/info.js';
import { periodToCheck, exclusiveEnd, addDays } from '../lib/billing-period.js';
import { attachmentNames, attachmentLinksHtml } from '../lib/attachments.js';   // v3.7.0
import { restNoteHtml } from '../lib/rest-billing.js';   // v3.9.0 (F1032, #40) — Menge = Rest
import { offerThanks, compareThanks } from '../lib/thanks.js';   // v3.10.0 — Danke sagen
import { letterButton, bindLetterButtons, rightsFooterHtml } from '../lib/letter.js';   // v3.11.0 (F1035) — Rechte als Kunde
import { icon } from '../lib/icons.js';
import { inboxShown } from '../lib/levels.js';   // v3.15.0 (#104)
import { foldHtml } from '../lib/blocks.js';   // v3.15.0 (Feinschliff fs3, fs-F7) — der eine Aufklapper
import { monthlyPriceNotes } from '../lib/semantics.js';   // v3.15.0 (b4c, #88) — Preise je Monat: woher der Preis kommt
import { associateFieldLabels } from '../lib/a11y.js';   // v3.15.1 (#156) — Feldnamen in den Zeilen

/** v3.11.0 (Paket rechnung) — Arten eines Postens (BillService::ITEM_KINDS), „Sonstiges“ zuerst wie bisher. */
const ITEM_KINDS = ['other', 'levy', 'fee', 'credit', 'metering'];

/** v3.11.0 (Paket rechnung) — Befunde „Deine Rechte als Kunde“ einer Art (GET /api/rights, gefiltert im Browser wie in der Pages-Demo). */
async function rightsOf(utility) {
  const r = await api.rights().catch(() => null);
  return (r?.findings || []).filter(f => f.utility === utility && f.bill_id);
}

/**
 * v3.11.0 (Paket rechnung) — die Hinweise zu einer Rechnung: Titel, Text, Fußzeile mit den
 * Normen als Link, „Brief entwerfen“. „Rechnung prüfen“ zeigt alle, auch außerhalb des Fensters
 * von „Zu tun“ (Grundsatz 5).
 */
export function billRightsHtml(findings) {
  if (!findings.length) return '';
  return `<div class="bill-rights" data-role="bill-rights">
    <h4 class="settings-subhead">${escapeHtml(t('rights.title'))}</h4>
    ${findings.map(f => `<div class="infobox infobox--${f.severity === 'warning' ? 'achtung' : 'info'}" data-role="bill-right" data-check="${escapeHtml(f.check)}">
      <p><strong>${escapeHtml(f.title)}</strong></p>
      <p>${escapeHtml(f.text)}</p>
      ${f.deadline ? `<p class="small">${escapeHtml(t('rights.deadline', { date: fmt.date(f.deadline) }))}</p>` : ''}
      ${rightsFooterHtml(f)}
      ${letterButton(f)}
    </div>`).join('')}
  </div>`;
}

const ISO = /^\d{4}-\d{2}-\d{2}$/;

/**
 * v3.4.0 (N1021) — Zeitraum aus der Adresse: `from` + `until` (einschließlich),
 * ältere Verweise mit `to` (ausschließlich, bis v3.3) gelten weiter.
 * @returns {{from: string, until: string}|null}
 */
export function periodFromQuery(query) {
  const from = query.get('from') || '';
  if (!ISO.test(from)) return null;
  const until = query.get('until') || '';
  if (ISO.test(until)) return { from, until };
  const to = query.get('to') || '';
  return ISO.test(to) ? { from, until: addDays(to, -1) } : null;
}

/**
 * v3.4.0 (N1021) — Die Seite rechnet immer gleich: mit dem Zeitraum aus der
 * Adresse, sonst der letzten abgeschlossenen Abrechnungsperiode der Art
 * (Stichtag `billing_cycle_anchor_<art>`). Bis v3.3 rechnete sie nur mit
 * Zeitraum in der Adresse — über „Kosten → Rechnung prüfen“ blieb das
 * Ergebnis leer, und die Verbrauchsliste schien zu fehlen. Ein Wechsel von Art
 * oder Zähler behält den Zeitraum und rechnet neu; die Auswahl steht per
 * replaceState in der Adresse.
 */
export async function render(container, _params = [], ctx = {}) {
  const query = ctx.query || new URLSearchParams();
  const [all, settings] = await Promise.all([
    activeUtilities().catch(() => []),
    getSettings().catch(() => ({})),
  ]);
  const sel = {
    utils: all.filter(u => u.supports_bill_check),
    settings: settings || {},
    utility: query.get('utility'),
    meter: query.get('meter'),
    period: periodFromQuery(query),
    // v3.5.0 (F1029) — Sprung aus „Abrechnung erwartet“: Abschnitt „Rechnung des Versorgers“ offen
    capture: query.get('capture') === '1',
  };
  await draw(container, sel);
}

/** Auswahl in die Adresse — teilbar, übersteht Neuladen, ohne neuen Verlaufseintrag. */
function syncAddress(u, meter, period) {
  const q = new URLSearchParams({ utility: u.key, meter: meter.id, from: period.from, until: period.until });
  const hash = `#/bill-check?${q}`;
  if (window.location.hash !== hash) {
    try { history.replaceState(history.state, '', hash); } catch { /* egal */ }
  }
}

async function draw(container, sel) {
  const { utils } = sel;
  const u = utils.find(x => x.key === sel.utility) || utils.find(x => x.key === 'gas') || utils[0];
  // v3.1.0 (H5) — Untertitel je Art: Gas mit Zustandszahl und Brennwert, sonst Arbeits- und Grundpreis
  const header = `
    <div class="view-header">
      <div>
        <h1 class="view-header__title">${escapeHtml(t('nav.billCheck'))}</h1>
        <p class="view-header__subtitle">${t(!u || u.key === 'gas' ? 'utility.billCheck.hint' : 'utility.billCheck.hintGeneric')}</p>
      </div>
    </div>`;
  const meters = u ? await api.meters(u.key).catch(() => []) : [];
  if (!u || !meters.length) {
    container.innerHTML = `${header}
      <div class="empty">
        <p>${escapeHtml(t('billCheck.noMeter'))}</p>
        <a class="btn btn--primary" href="#/household/meters?art=${escapeHtml(u?.key || 'gas')}">${escapeHtml(t('billCheck.addMeter'))}</a>
      </div>`;
    return;
  }

  let current = meters.find(m => m.id === sel.meter) || meters[0];
  // v3.6.0 (Paket abrechnung) — ohne Zeitraum in der Adresse: die jüngste
  // abgeschlossene Abrechnungsperiode wie im Abrechnungsjahr (Server), sonst Stichtag
  const periods = sel.period ? null : await api.meterBillingPeriods(u.key, current.id).then(d => d?.periods).catch(() => null);
  const period = sel.period || periodToCheck(periods, sel.settings[`billing_cycle_anchor_${u.key}`], todayIso());

  container.innerHTML = `${header}
    <div class="card" data-utility="${escapeHtml(u.key)}">
      <div class="form-row">
        ${utils.length > 1 ? `
        <div class="field">
          <label for="bc-utility">${escapeHtml(t('billCheck.pickUtility'))}</label>
          <select class="select" id="bc-utility">
            ${utils.map(x => `<option value="${escapeHtml(x.key)}"${x.key === u.key ? ' selected' : ''}>${escapeHtml(x.label)}</option>`).join('')}
          </select>
        </div>` : ''}
        ${meters.length > 1 ? `
        <div class="field">
          <label for="bc-meter">${escapeHtml(t('billCheck.meter'))}</label>
          <select class="select" id="bc-meter">
            ${meters.map(m => `<option value="${escapeHtml(m.id)}"${m.id === current.id ? ' selected' : ''}>${escapeHtml(m.name)}</option>`).join('')}
          </select>
        </div>` : ''}
      </div>
      ${billCheckForm(period.from, period.until)}
      ${sel.period ? '' : `<p class="muted small" data-role="period-hint">${escapeHtml(t('billCheck.periodDefault'))}</p>`}
      <div id="bc-result"></div>
    </div>
    <!-- v3.11.0 (Nachprüfung NP6) — ohne erfasste Rechnung sichtbar, nicht im zugeklappten Abschnitt -->
    <p class="muted small" data-role="rights-no-bill" hidden></p>
    <div class="card bill-capture" data-role="bills"${sel.capture ? ' data-open="1"' : ''}>${captureFoldHtml(!!sel.capture, 0, '')}</div>`;

  const readPeriod = () => ({
    from: container.querySelector('#bc-from')?.value || '',
    until: container.querySelector('#bc-until')?.value || '',
  });
  container.querySelector('#bc-utility')?.addEventListener('change', async (e) => {
    // Zeitraum behalten, Zähler der neuen Art; dann neu rechnen
    const p = readPeriod();
    await draw(container, { ...sel, utility: e.target.value, meter: null,
      period: ISO.test(p.from) && ISO.test(p.until) ? p : sel.period });
    container.querySelector('#bc-utility')?.focus();
  });
  container.querySelector('#bc-meter')?.addEventListener('change', (e) => {
    current = meters.find(m => m.id === e.target.value) || current;
    container.querySelector('#bc-run')?.click();
    drawBills(container, u, current, readPeriod);
  });
  wireBillCheck(container, u, () => current, (p) => { syncAddress(u, current, p); showBillPeriod(container); });
  ['#bc-from', '#bc-until'].forEach(s => container.querySelector(s)?.addEventListener('change', () => showBillPeriod(container)));
  // (capture=1: der Abschnitt steht schon offen da, captureFoldHtml; drawBills übernimmt den Zustand)
  drawBills(container, u, current, readPeriod);
  container.querySelector('#bc-run')?.click();
}

/**
 * Eingaben „Von – Bis einschließlich“ und der Knopf. Seit v3.4.0 (N1021)
 * einschließlich wie auf der Rechnung und wie beim Erfassen; bis v3.3 hieß es
 * hier „Bis (ausschließlich)“ mit dem 01.01. des Folgejahres.
 */
export function billCheckForm(from, until) {
  return `
      <div class="fgrid">
        <div class="field field--s">
          <label for="bc-from">${t('utility.billCheck.from')}</label>
          <input class="input" id="bc-from" type="date" value="${escapeHtml(from)}">
        </div>
        <div class="field field--s">
          <label for="bc-until">${t('billCheck.invoice.toInclusive')}</label>
          <input class="input" id="bc-until" type="date" value="${escapeHtml(until)}">
        </div>
        <div class="field field--s">
          <button type="button" class="btn btn--primary" id="bc-run">${t('utility.billCheck.run')}</button>
        </div>
      </div>`;
}

function reasonLabel(reason) {
  const map = {
    start: 'start', end: 'end', reading: 'reading',
    reading_estimated: 'readingEstimated', factor: 'factor', price: 'price',
  };
  // Kombinationen wie „reading+factor": beide Gründe nennen
  return reason.split('+').map(r => t('utility.billCheck.reason.' + (map[r] || r))).join(' · ');
}

// v2.5.2 — Zählerstand an einer Abschnittsgrenze mit Ableseart, wie die
// Rechnung ihn ausweist: abgelesen (ohne Zusatz), als geschätzt erfasst (S)
// oder Ersatzwert (E) — kein Stand an diesem Tag, tagesgenau interpoliert.
// Die Fußnote unter der Tabelle erklärt die Kürzel.
function counterCell(value, kind) {
  if (kind == null) return `<td class="num muted counter-cell">–</td>`;
  const mark = kind === 'reading_estimated' ? t('utility.billCheck.mark.estimated')
             : kind === 'interpolated'      ? t('utility.billCheck.mark.interpolated') : '';
  const kindKey = kind === 'reading_estimated' ? 'readingEstimated' : kind;
  const title = escapeHtml(t('utility.billCheck.kind.' + kindKey));
  const val = value != null ? fmt.num(value, Number.isInteger(value) ? 0 : 1) : '–';
  return `<td class="num counter-cell" data-kind="${escapeHtml(kind)}" title="${title}">${val}${mark ? `<sup class="muted"> ${mark}</sup>` : ''}</td>`;
}

const eur = (v) => v == null ? '–' : fmt.eur(v);
// v3.12.0 — ohne Menge: Rückgang des Stands (beide Enden abgelesen) oder keine Ablesung
const gapLabel = (r) => t(r.gap_reason === 'decrease' ? 'utility.billCheck.decrease' : 'utility.billCheck.noReading');

export function renderBillCheck(bill, u = { key: 'gas' }) {
  const rows = bill.rows || [];
  if (!rows.length) return `<p class="muted">${t('utility.billCheck.empty')}</p>`;
  const tot = bill.totals || {};
  const gas = u.key === 'gas';
  const water = u.key === 'wasser';
  const qty = water ? 'm3' : 'kwh';
  const qtyUnit = water ? 'm³' : 'kWh';
  const costCols = `
        <th scope="col" class="num">${t('billCheck.row.price', { minor: getCurrencyMinor(), unit: qtyUnit })}</th>
        <th scope="col" class="num">${t('billCheck.row.energyCost')}</th>
        <th scope="col" class="num">${t('billCheck.row.fixed')}</th>`;
  const costCells = (r) => `
            <td class="num">${water ? '' : (r.ct_per_kwh != null ? fmt.num(r.ct_per_kwh, 2) : '–')}</td>
            <td class="num">${eur(r.energy_cost)}</td>
            <td class="num">${eur(r.fixed_cost)}</td>`;
  return `
    <div class="table-wrap"><table class="table table--compact">
      <thead><tr>
        <th scope="col">${t('utility.billCheck.col.period')}</th>
        <th scope="col" class="num">${t('utility.billCheck.col.counterFrom')}</th>
        <th scope="col" class="num">${t('utility.billCheck.col.counterTo')}</th>
        <th scope="col" class="num">${t('utility.billCheck.col.days')}</th>
        <th scope="col">${t('utility.billCheck.col.reason')}</th>
        ${gas ? `
        <th scope="col" class="num">m³</th>
        <th scope="col" class="num">${t('utility.billCheck.col.z')}</th>
        <th scope="col" class="num">${t('utility.billCheck.col.hs')}</th>
        <th scope="col" class="num">kWh/m³</th>` : ''}
        <th scope="col" class="num">${qtyUnit}</th>
        ${costCols}
      </tr></thead>
      <tbody>
        ${rows.map(r => `
          <tr class="${r[gas ? 'm3' : qty] == null ? 'muted' : ''}">
            <td>${fmt.date(r.from)} – ${fmt.date(r.to_inclusive)}</td>
            ${counterCell(r.counter_from, r.counter_from_kind)}
            ${counterCell(r.counter_to, r.counter_to_kind)}
            <td class="num">${r.days}</td>
            <td>${reasonLabel(r.reason)}</td>
            ${gas ? `
            <td class="num">${r.m3 != null ? fmt.num(r.m3, 1) : `<em>${gapLabel(r)}</em>`}</td>
            <td class="num">${r.zustandszahl != null ? fmt.num(r.zustandszahl, 4) : '–'}</td>
            <td class="num">${r.brennwert != null ? fmt.num(r.brennwert, 3) : '–'}</td>
            <td class="num">${fmt.num(r.kwh_per_m3, 3)}</td>` : ''}
            <td class="num"><strong>${r[qty] != null ? fmt.num(r[qty], water ? 2 : 0) : (gas ? '–' : `<em>${gapLabel(r)}</em>`)}</strong></td>
            ${costCells(r)}
          </tr>`).join('')}
      </tbody>
      <tfoot><tr>
        <td><strong>${t('utility.billCheck.total')}</strong></td>
        <td></td><td></td>
        <td class="num">${tot.days ?? ''}</td>
        <td></td>
        ${gas ? `<td class="num"><strong>${fmt.num(tot.m3, 1)}</strong></td><td></td><td></td><td></td>` : ''}
        <td class="num"><strong>${fmt.num(tot[qty], water ? 2 : 0)}</strong></td>
        <td></td>
        <td class="num">${eur(tot.energy_cost)}</td>
        <td class="num">${eur(tot.fixed_cost)}</td>
      </tr></tfoot>
    </table></div>
    <p class="bill-check-total"><strong>${escapeHtml(tot.bonus ? t('billCheck.ownTotal', { total: eur(tot.total), rebate: eur(tot.bonus) }) : t('billCheck.ownTotalOnly', { total: eur(tot.total) }))}</strong></p>
    ${restNoteHtml(tot.rest_of, qtyUnit)}
    <p class="muted bill-check-legend" style="margin-top:8px">${t('utility.billCheck.legend', { est: t('utility.billCheck.mark.estimated'), int: t('utility.billCheck.mark.interpolated') })}</p>
    ${tot.gaps - (tot.decreases || 0) > 0 ? `<p class="muted" style="margin-top:8px" data-role="bill-gaps">${tp('utility.billCheck.gapsN', tot.gaps - (tot.decreases || 0))}</p>` : ''}
    ${tot.decreases ? `<p class="muted" data-role="bill-decreases">${tp('utility.billCheck.decreasesN', tot.decreases)}</p>` : ''}
    ${tot.price_missing ? `<p class="muted">${escapeHtml(t('billCheck.reason.price_missing'))}</p>` : ''}
    ${monthlyPriceNotes(tot.price_months).map(n => `<p class="muted" data-role="${escapeHtml(n.role.replace(/^balance-/, 'bill-'))}">${escapeHtml(n.text)}</p>`).join('')}
    ${splitNotesHtml(rows)}
    ${gas ? `<p class="muted" style="margin-top:8px">${t('utility.billCheck.formula')}</p>` : ''}`;
}

/**
 * v3.15.0 (F1045) — Wie die App einen Ableseabstand geteilt hat, aus den Zeilen (`split`): je berechnetem Stand an einem
 * Schnitt „Stand am … berechnet: nach Gradtagzahlen …“, beim Rückfall ohne Temperaturen ein Satz. Nur, was angewandt ist.
 */
export function splitNotesHtml(rows) {
  const dates = [...new Set((rows || []).filter(r => r.split === 'degree_days' && r.counter_from_kind === 'interpolated').map(r => r.from))];
  const notes = dates.map(d => t('utility.billCheck.split.degreeDays', { date: fmt.date(d) }));
  if ((rows || []).some(r => r.split_reason === 'no_temperatures')) notes.push(t('utility.billCheck.split.noTemperatures'));
  return notes.map(n => `<p class="muted" data-role="bill-split">${escapeHtml(n)}</p>`).join('');
}

/** v3.15.0 (F1045) — der Grund „Preis ändert sich“ sagt, wie die App geteilt hat (nur wenn nach Gradtagzahlen) */
function reasonKey(r, rows) {
  return r === 'price_change_inside' && (rows || []).some(x => x.split === 'degree_days') ? 'price_change_inside_split' : r;
}

/**
 * @param {HTMLElement} container
 * @param {{key: string}} u
 * @param {() => {id: string}} getMeter  der gerade gewählte Zähler
 * @param {(p: {from: string, until: string}) => void} [onRun]  Zeitraum gerechnet (Adresse)
 */
export function wireBillCheck(container, u, getMeter, onRun = () => {}) {
  const btn = container.querySelector('#bc-run');
  const out = container.querySelector('#bc-result');
  if (!btn || !out) return;
  let seq = 0;
  btn.addEventListener('click', async () => {
    const from  = container.querySelector('#bc-from')?.value;
    const until = container.querySelector('#bc-until')?.value;
    if (!ISO.test(from || '') || !ISO.test(until || '') || from > until) { toastErr(t('utility.billCheck.errRange')); return; }
    onRun({ from, until });
    const my = ++seq;   // nur die letzte Rechnung zeigt ihr Ergebnis
    out.innerHTML = `<div class="loading">${t('common.loading')}</div>`;
    try {
      // Die Schnittstelle nimmt `to` ausschließlich
      const bill = await api.billCheck(u.key, getMeter().id, from, exclusiveEnd(until));
      if (my === seq) out.innerHTML = renderBillCheck(bill, u);
    } catch (e) {
      if (my !== seq) return;
      out.innerHTML = '';
      toastErr(e.message);
    }
  });
}

// ── v3.1.0 (H5, UI-35) — „Laut Rechnung": Werte des Versorgers ───────

// v3.4.0 (N1021) — „Rechnung des Versorgers erfassen (optional)“: eingeklappt
// unter dem Ergebnis, mit der Liste der erfassten Rechnungen. Der Zeitraum ist
// der eine oben (bis einschließlich); bis v3.3 hatte das Formular einen
// eigenen, und es stand gleich unter der Auswahl — die Seite las sich wie
// „Rechnung erfassen“. Bearbeiten setzt den Zeitraum oben auf den der Rechnung.
/**
 * v3.15.0 (Feinschliff fs3, fs-F7) — „Rechnung des Versorgers erfassen (optional)“ im einen Aufklapper der App (flach, Kopf
 * wie der Titel der Karte), rechts die Zahl der erfassten Rechnungen.
 */
function captureFoldHtml(open, n, body) {
  return foldHtml({ id: 'bill-capture-head', level: 2, flat: true, role: 'bill-capture', open, title: t('billCheck.invoice.capture'),
    count: n ? tp('billCheck.invoice.captured', n) : '', body });
}

async function drawBills(container, u, meter, readPeriod) {
  const el = container.querySelector('[data-role="bills"]');
  if (!el) return;
  const water = u.key === 'wasser';
  const bills = await api.bills(u.key, meter.id).catch(() => []);
  const docNames = await attachmentNames(bills);   // v3.7.0 — Dateinamen der Belege
  const rights = bills.length ? await rightsOf(u.key) : [];   // v3.11.0 (Paket rechnung)
  // v3.11.0 (Skeptiker M7, Nachprüfung NP6) — ohne Rechnung über dem zugeklappten Abschnitt: Die Rechte-Prüfungen
  // laufen ab der ersten erfassten Rechnung (nur, wo die App Regeln kennt: `enabled`)
  const noBill = container.querySelector('[data-role="rights-no-bill"]');
  if (noBill) {
    const on = !bills.length && (await api.rights().catch(() => null))?.enabled !== false;
    noBill.hidden = !on;
    // v3.15.0 (#104) — ausgeblendeter Posteingang: der Satz ohne Hochladen und ohne Link
    noBill.innerHTML = !on ? '' : inboxShown()
      ? `${escapeHtml(t('billCheck.rightsNoBill'))} <a href="#/inbox">${escapeHtml(t('billCheck.rightsInbox'))}</a>`
      : escapeHtml(t('billCheck.rightsNoBillNoInbox'));
  }
  // v3.15.0 (Feinschliff fs3, fs-F7) — der eine Aufklapper der App statt <details>; beim Neuzeichnen (nach dem Speichern,
  // beim Bearbeiten) bleibt er, wie er war; aus dem Hinweis „Abrechnung erwartet“ (capture=1) beim ersten Zeichnen offen
  const wasOpen = el.querySelector(':scope > section.fold')?.classList.contains('fold--open') ?? el.dataset.open === '1';
  el.innerHTML = captureFoldHtml(wasOpen, bills.length, `
    <h2 class="settings-subhead">${t('billCheck.invoice.title')}${info('utilityStatement')}</h2>
    <p class="muted">${t('billCheck.invoice.hint')}</p>
    <form id="bi-form" class="bill-form">
      <p class="muted small" data-role="bill-period"></p>
      <!-- v3.4.0 (N1021) — Formularraster wie in den Dialogen -->
      <div class="fgrid">
        <div class="field field--s"><label for="bi-issued">${t('billCheck.invoice.issued')}</label><input class="input" id="bi-issued" name="issued_on" type="date"></div>
        <!-- v3.11.0 (Paket rechnung) — Zugang der Rechnung: Frist des Versorgers (A1) -->
        <div class="field field--s"><label for="bi-received">${t('billCheck.invoice.received')}</label><input class="input" id="bi-received" name="received_on" type="date" aria-describedby="bi-received-hint">
          <small class="settings-field__hint" id="bi-received-hint">${t('billCheck.invoice.receivedHint')}</small></div>
        <!-- v3.11.0 (integration) — Rechnungsnummer: Bezug in den Briefen zu dieser Rechnung -->
        <div class="field field--s"><label for="bi-number">${t('billCheck.invoice.number')}</label><input class="input" id="bi-number" name="invoice_number" type="text" maxlength="80" autocomplete="off" aria-describedby="bi-number-hint">
          <small class="settings-field__hint" id="bi-number-hint">${t('billCheck.invoice.numberHint')}</small></div>
        <div class="field field--s"><label for="bi-qty">${water ? t('billCheck.invoice.m3') : t('billCheck.invoice.kwh')}</label><input class="input" id="bi-qty" name="qty" type="text" inputmode="decimal"></div>
        <div class="field field--s"><label for="bi-amount">${t('billCheck.invoice.amount')}</label><input class="input" id="bi-amount" name="amount" type="text" inputmode="decimal"></div>
        <div class="field field--s"><label for="bi-adv">${t('billCheck.invoice.advances')}</label><input class="input" id="bi-adv" name="advances" type="text" inputmode="decimal"></div>
        <div class="field field--s"><label for="bi-res">${t('billCheck.invoice.result')}</label><input class="input" id="bi-res" name="result" type="text" inputmode="decimal" placeholder="${escapeHtml(t('billCheck.invoice.resultHint'))}"></div>
        ${u.key === 'gas' ? `
        <div class="field field--s"><label for="bi-co2kg">${t('co2split.statement.emissions')}</label><input class="input" id="bi-co2kg" name="co2_kg" type="text" inputmode="decimal"></div>
        <div class="field field--s"><label for="bi-co2eur">${t('billCheck.invoice.co2Cost')}</label><input class="input" id="bi-co2eur" name="co2_eur" type="text" inputmode="decimal"></div>` : ''}
      </div>
      <!-- v3.11.0 (Paket rechnung) — die Rechnung nennt einen Stand geschätzt (A5) -->
      <fieldset class="fgroup" data-role="bill-estimated"><legend>${t('billCheck.invoice.estimated')}</legend>
        <div class="fgrid">
          <div class="field field--s"><label class="check"><input type="checkbox" name="est_start"> ${t('billCheck.invoice.estimatedStart')}</label></div>
          <div class="field field--s"><label class="check"><input type="checkbox" name="est_end"> ${t('billCheck.invoice.estimatedEnd')}</label></div>
          <!-- v3.11.0 (Skeptiker M5) — der geschätzte Endstand an der Rechnung, keine Ablesung -->
          <div class="field field--s"><label for="bi-est-value">${t('billCheck.invoice.estimatedValue', { unit: escapeHtml(u.unit || '') })}</label><input class="input" id="bi-est-value" name="est_value" type="text" inputmode="decimal"></div>
          <div class="field field--s"><label for="bi-est-on">${t('billCheck.invoice.estimatedOn')}</label><input class="input" id="bi-est-on" name="est_on" type="date"></div>
        </div>
        <p class="fgroup__hint">${t('billCheck.invoice.estimatedHint')}</p>
      </fieldset>
      ${water ? `
      <!-- v3.15.0 (E41) — Teilmengen der Wasserrechnung: je Sparte und Zeile mit eigenem Zeitraum (bei einer Preisänderung) -->
      <fieldset class="fgroup" data-role="bill-parts"><legend>${t('billCheck.parts.legend')}</legend>
        <button type="button" class="btn btn--ghost btn--sm fgroup__add" data-add-part>${t('billCheck.parts.add')}</button>
        <div class="rowlist rowlist--parts" data-parts></div>
        <p class="fgroup__hint">${t('billCheck.parts.hintWater')}</p>
      </fieldset>` : `
      <!-- v3.15.0 (E15) — Teilmengen der Rechnung: je Zeile „Arbeitspreis“ mit eigenem Zeitraum (etwa beim Preiswechsel) -->
      <fieldset class="fgroup" data-role="bill-parts"><legend>${t('billCheck.parts.legend')}</legend>
        <button type="button" class="btn btn--ghost btn--sm fgroup__add" data-add-part>${t('billCheck.parts.add')}</button>
        <div class="rowlist rowlist--parts" data-parts></div>
        <p class="fgroup__hint">${t('billCheck.parts.hint')}</p>
      </fieldset>`}
      <fieldset class="fgroup"><legend>${t('billCheck.invoice.items')}</legend>
        <button type="button" class="btn btn--ghost btn--sm fgroup__add" data-add-item>${t('billCheck.invoice.addItem')}</button>
        <div class="rowlist rowlist--item" data-items></div>
      </fieldset>
      ${water ? `
      <!-- v3.11.0 (Paket rechnung) — Gebührenbescheid einer Behörde oder Gemeinde (A7) -->
      <fieldset class="fgroup" data-role="bill-notice"><legend>${t('billCheck.invoice.notice')}</legend>
        <div class="fgrid">
          <div class="field field--full"><label class="check"><input type="checkbox" name="notice_public"> ${t('billCheck.invoice.noticePublic')}</label></div>
          <div class="field field--s"><label for="bi-notice-dated">${t('billCheck.invoice.noticeDated')}</label><input class="input" id="bi-notice-dated" name="notice_dated" type="date"></div>
          <div class="field field--s"><label for="bi-notice-served">${t('billCheck.invoice.noticeServed')}</label><input class="input" id="bi-notice-served" name="notice_served" type="date"></div>
          <div class="field"><label for="bi-notice-remedy">${t('billCheck.invoice.noticeRemedy')}</label>
            <select class="input" id="bi-notice-remedy" name="notice_remedy" aria-describedby="bi-notice-remedy-hint">
              <option value="">${t('billCheck.invoice.notStated')}</option>
              <option value="objection">${t('inbox.option.objection')}</option>
              <option value="action">${t('inbox.option.action')}</option>
            </select>
            <small class="settings-field__hint" id="bi-notice-remedy-hint">${t('billCheck.invoice.noticeRemedyHint')}</small></div>
          <div class="field"><label for="bi-notice-file">${t('billCheck.invoice.noticeFile')}</label><input class="input input--text" id="bi-notice-file" name="notice_file" type="text" maxlength="80"></div>
        </div>
      </fieldset>` : ''}
      <div class="fgrid">
        <div class="field field--full">
          <label class="btn btn--ghost btn--sm">${icon('dokument')} ${t('billCheck.invoice.attach')}
            <input type="file" accept="application/pdf,image/*" data-role="bill-pdf" class="sr-only"></label>
          <span class="muted small" data-role="bill-pdf-n"></span>
        </div>
      </div>
      <p class="muted small" data-role="bill-editing" hidden></p>
      <div class="form-actions">
        <button type="button" class="btn btn--primary" id="bi-save">${t('billCheck.invoice.save')}</button>
        <button type="button" class="btn btn--ghost" id="bi-cancel" hidden>${t('common.cancel')}</button>
      </div>
    </form>
    <div data-role="bill-list">${billList(bills, water, docNames, rights)}</div>
    <div data-role="bill-compare"></div>`);

  let attachments = [];
  let editing = null;   // v3.2.0 — Rechnung, die gerade bearbeitet wird
  // v3.4.0 (N1021) — Bezeichnung | Betrag | ✕ im Zeilenraster
  // v3.11.0 (Paket rechnung) — dazu Art, netto/brutto und Steuersatz als Felder (bis zur Basis nur
  // weitergereicht): Gutschrift (Bonus, A4) und Messstellenbetrieb (A6) trägt man hier von Hand ein
  const opt = (v, cur, label) => `<option value="${escapeHtml(v)}"${v === cur ? ' selected' : ''}>${escapeHtml(label)}</option>`;
  const itemRow = (it = {}) => `<div class="rowlist__row bill-item">
      <div class="field"><label>${t('billCheck.invoice.itemLabel')}</label><input class="input input--text" data-i="label" type="text" maxlength="120" value="${escapeHtml(it.label ?? '')}"></div>
      <div class="field"><label>${t('billCheck.invoice.itemAmount')}</label><input class="input" data-i="amount_eur" type="text" inputmode="decimal" value="${escapeHtml(formatForInput(it.amount_eur))}"></div>
      <div class="field"><label>${t('billCheck.invoice.itemKind')}</label><select class="input" data-i="kind">
        ${ITEM_KINDS.map(k => opt(k, ITEM_KINDS.includes(it.kind) ? it.kind : 'other', t('billCheck.invoice.itemKinds.' + k))).join('')}</select></div>
      <div class="field"><label>${t('billCheck.invoice.itemBasis')}</label><select class="input" data-i="basis">
        ${opt('', it.basis || '', t('billCheck.invoice.notStated'))}${opt('net', it.basis || '', t('inbox.option.net'))}${opt('gross', it.basis || '', t('inbox.option.gross'))}</select></div>
      <div class="field"><label>${t('billCheck.invoice.itemVat')}</label><input class="input" data-i="vat_pct" type="text" inputmode="decimal" value="${escapeHtml(formatForInput(it.vat_pct))}"></div>
      <button type="button" class="btn btn--danger btn--icon rowlist__del" data-del-item title="${escapeHtml(t('tenancy.form.removeRow'))}" aria-label="${escapeHtml(t('tenancy.form.removeRow'))}"><span aria-hidden="true">×</span></button>
    </div>`;
  // v3.15.1 (#156) — nach jedem Einfügen: Beschriftung und Feld verbinden, sonst sagt ein Bildschirmleser nur „Textfeld“
  const addRow = (list, html) => { el.querySelector(list).insertAdjacentHTML('beforeend', html); associateFieldLabels(el.querySelector(list)); };
  el.querySelector('[data-add-item]').addEventListener('click', () => addRow('[data-items]', itemRow()));
  el.addEventListener('click', (e) => { const d = e.target.closest('[data-del-item]'); if (d) d.closest('.bill-item')?.remove(); });
  // v3.15.0 (E15) — Teilmengen: Zeitraum | Menge | Preis | Betrag | netto/brutto | Satz | ✕
  // v3.15.0 (E41) — bei Wasser: Sparte | Zeitraum | Menge in m³ | Preis je m³ | …
  const rowHtml = water ? waterPartRowHtml : partRowHtml;
  el.querySelector('[data-add-part]')?.addEventListener('click', () => addRow('[data-parts]', rowHtml()));
  el.addEventListener('click', (e) => { const d = e.target.closest('[data-del-part]'); if (d) d.closest('.bill-part')?.remove(); });
  const pdf = el.querySelector('[data-role="bill-pdf"]');
  pdf.addEventListener('change', async () => {
    const file = pdf.files?.[0];
    if (!file) return;
    try {
      const a = await api.uploadAttachment(file, file.type === 'application/pdf' ? 'bill_pdf' : 'other', file.name);
      attachments.push(a.id);
      el.querySelector('[data-role="bill-pdf-n"]').textContent = tp('tenancy.statement.attached', attachments.length);
    } catch (err) { toastErr(err.message); }
    pdf.value = '';
  });
  el.querySelector('#bi-save').addEventListener('click', async () => {
    const f = el.querySelector('#bi-form');
    const n = (v) => { const s = String(v ?? '').trim(); if (s === '') return null; const x = parseDecimal(s); if (x == null) throw new Error(t('common.invalidNumber', { example: formatForInput(1234.5) })); return x; };
    let data;
    try {
      const invoice = { amount_eur: n(f.amount.value), advances_paid_eur: n(f.advances.value), result_eur: n(f.result.value) };
      invoice[water ? 'volume_m3' : 'energy_kwh'] = n(f.qty.value);
      Object.keys(invoice).forEach(k => invoice[k] == null && delete invoice[k]);
      const val = (r, k) => r.querySelector(`[data-i="${k}"]`)?.value ?? '';
      data = {
        meter_id: meter.id, period_from: readPeriod().from, period_to: readPeriod().until, issued_on: f.issued_on.value || null,
        received_on: f.received_on.value || null,   // v3.11.0 (Paket rechnung) — leer entfernt
        invoice_number: f.invoice_number.value.trim() || null,   // v3.11.0 (integration) — leer entfernt
        invoice,
        // v3.11.0 (Paket rechnung) — Art, netto/brutto und Satz aus den Feldern der Zeile (leer: ohne Angabe)
        items: [...el.querySelectorAll('.bill-item')].map(r => ({ label: val(r, 'label'), amount_eur: n(val(r, 'amount_eur')) ?? 0,
          kind: val(r, 'kind') || 'other', ...(val(r, 'basis') ? { basis: val(r, 'basis') } : {}),
          ...(n(val(r, 'vat_pct')) != null ? { vat_pct: n(val(r, 'vat_pct')) } : {}) })),
        co2: f.co2_kg ? { emissions_kg: n(f.co2_kg.value), cost_eur: n(f.co2_eur.value) } : null,
        // v3.11.0 (Paket rechnung) — geschätzte Ränder (ohne Haken: Feld leer) und Gebührenbescheid (nur Wasser)
        reading_estimated: f.est_start.checked || f.est_end.checked || n(f.est_value.value) != null
          ? { start: f.est_start.checked, end: f.est_end.checked || n(f.est_value.value) != null } : null,
        // v3.11.0 (Skeptiker M5) — geschätzter Endstand an der Rechnung (ohne Tag: Ende des Zeitraums)
        estimated_end_reading: n(f.est_value.value) != null ? { value: n(f.est_value.value), on: f.est_on.value || null } : null,
        ...(f.notice_public ? { notice: f.notice_public.checked ? { public_law: true, dated_on: f.notice_dated.value || null,
          served_on: f.notice_served.value || null, remedy: f.notice_remedy.value || null, file_number: f.notice_file.value.trim() || null } : null } : {}),
        attachment_ids: attachments,
      };
      // v3.15.0 (E15) — Teilmengen nur, wenn welche da sind (oder die bearbeitete Rechnung welche hatte: leer entfernt sie)
      const parts = [...el.querySelectorAll('.bill-part')].map(r => (water ? readWaterPartRow : readPartRow)(r, n)).filter(Boolean);
      if (parts.length) data.quantity_parts = parts;
      else if ((editing?.quantity_parts || []).length) data.quantity_parts = null;
    } catch (err) { toastErr(err.message); return; }
    // v3.15.0 (E15) — Rückfrage, wenn die Teilmengen zusammen nicht die Menge der Rechnung ergeben
    const sumCheck = water ? waterPartsSumCheck(data.quantity_parts, data.invoice?.volume_m3) : partsSumCheck(data.quantity_parts, data.invoice?.energy_kwh);
    if (sumCheck.differs) {
      // v3.15.0 (E41) — Wasser: die Teilmengen Trinkwasser gegen die Menge der Rechnung (Schmutzwasser kann kleiner sein)
      const go = await confirmModal({ message: water
        ? t('billCheck.parts.sumDiffersWater', { sum: fmt.num(sumCheck.sum, 2), total: fmt.num(sumCheck.total, 2) })
        : t('billCheck.parts.sumDiffers', { sum: fmt.num(sumCheck.sum, 0), total: fmt.num(sumCheck.total, 0) }),
        confirmLabel: t('billCheck.parts.saveAnyway') });
      if (!go) return;
    }
    try {
      const b = editing ? await api.updateBill(u.key, editing.id, data) : await api.createBill(u.key, data);
      toastOk(t(editing ? 'billCheck.updated' : 'billCheck.saved'));
      // v3.11.0 (Skeptiker M5) — der geschätzte Endstand passt nicht zu deinen Ablesungen (Zähler liefe rückwärts)
      if ((b.warnings || []).includes('estimated_reading_backwards') && b.estimated_reading_neighbor) {
        // v3.11.0 (Nachprüfung, klein) — Stand mit Tausenderpunkt wie überall („1.593 m³“), nicht wie im Eingabefeld
        toastErr(t('billCheck.estimatedBackwards', { date: fmt.date(b.estimated_reading_neighbor.date),
          counter: fmt.dec(b.estimated_reading_neighbor.counter, 3), unit: u.unit || '' }));
      }
      await drawBills(container, u, meter, readPeriod);
      showCompare(container, u, b.id);
    } catch (err) { toastErr(err.message); }
  });
  // v3.2.0 (Patch-Pool) — Rechnung bearbeiten: Formular mit ihren Werten füllen
  const startEdit = (b) => {
    const f = el.querySelector('#bi-form');
    const v = (x) => formatForInput(x);
    editing = b;
    // v3.4.0 (N1021) — ein Zeitraum für Prüfen und Erfassen: oben setzen und nachrechnen
    const fromEl = container.querySelector('#bc-from'), untilEl = container.querySelector('#bc-until');
    if (fromEl && untilEl && b.period_from && b.period_to) {
      fromEl.value = b.period_from;
      untilEl.value = b.period_to;
      container.querySelector('#bc-run')?.click();
      showBillPeriod(container);
    }
    f.issued_on.value = b.issued_on || '';
    f.received_on.value = b.received_on || '';   // v3.11.0 (Paket rechnung)
    f.invoice_number.value = b.invoice_number || '';   // v3.11.0 (integration)
    f.est_start.checked = !!b.reading_estimated?.start;
    f.est_end.checked = !!b.reading_estimated?.end;
    f.est_value.value = v(b.estimated_end_reading?.value);   // v3.11.0 (Skeptiker M5)
    f.est_on.value = b.estimated_end_reading?.on || '';
    if (f.notice_public) {
      f.notice_public.checked = !!b.notice?.public_law;
      f.notice_dated.value = b.notice?.dated_on || '';
      f.notice_served.value = b.notice?.served_on || '';
      f.notice_remedy.value = b.notice?.remedy || '';
      f.notice_file.value = b.notice?.file_number || '';
    }
    f.qty.value = v(water ? b.invoice?.volume_m3 : b.invoice?.energy_kwh);
    f.amount.value = v(b.invoice?.amount_eur);
    f.advances.value = v(b.invoice?.advances_paid_eur);
    f.result.value = v(b.invoice?.result_eur);
    if (f.co2_kg) { f.co2_kg.value = v(b.co2?.emissions_kg); f.co2_eur.value = v(b.co2?.cost_eur); }
    el.querySelector('[data-items]').innerHTML = (b.items || []).map(itemRow).join('');
    const partsEl = el.querySelector('[data-parts]');   // v3.15.0 (E15)
    if (partsEl) partsEl.innerHTML = (b.quantity_parts || []).map(p => rowHtml(p)).join('');
    associateFieldLabels(f);   // v3.15.1 (#156)
    attachments = [...(b.attachment_ids || [])];
    el.querySelector('[data-role="bill-pdf-n"]').textContent = attachments.length ? tp('tenancy.statement.attached', attachments.length) : '';
    const note = el.querySelector('[data-role="bill-editing"]');
    note.textContent = t('billCheck.editing', { from: fmt.date(b.period_from), to: fmt.date(b.period_to) })
      + (b.special_payment_id ? ' ' + t('billCheck.editBookedNote') : '');
    note.hidden = false;
    el.querySelector('#bi-save').textContent = t('billCheck.invoice.update');
    el.querySelector('#bi-cancel').hidden = false;
    f.scrollIntoView?.({ block: 'start', behavior: 'smooth' });
  };
  el.querySelector('#bi-cancel').addEventListener('click', () => drawBills(container, u, meter, readPeriod));
  el.querySelector('[data-role="bill-list"]').addEventListener('click', async (e) => {
    const chk = e.target.closest('[data-bill-check]');
    const book = e.target.closest('[data-bill-book]');
    const del = e.target.closest('[data-bill-del]');
    const edit = e.target.closest('[data-bill-edit]');
    if (edit) { const b = bills.find(x => x.id === edit.dataset.billEdit); if (b) startEdit(b); }
    if (chk) showCompare(container, u, chk.dataset.billCheck);
    if (book) {
      try { await api.bookBill(u.key, book.dataset.billBook); toastOk(t('billCheck.booked')); drawBills(container, u, meter, readPeriod); }
      catch (err) { toastErr(err.message); }
    }
    if (del) {
      const ok = await confirmModal({ message: t('billCheck.confirmDelete'), confirmLabel: t('utility.readingsTable.delete'), danger: true });
      if (!ok) return;
      try { await api.deleteBill(u.key, del.dataset.billDel); drawBills(container, u, meter, readPeriod); }
      catch (err) { toastErr(err.message); }
    }
  });
  showBillPeriod(container);
}

/** v3.4.0 (N1021) — die Erfassung übernimmt den Zeitraum oben; der Satz nennt ihn. */
function showBillPeriod(container) {
  const el = container.querySelector('[data-role="bill-period"]');
  const from = container.querySelector('#bc-from')?.value;
  const until = container.querySelector('#bc-until')?.value;
  if (el) el.textContent = t('billCheck.invoice.period', { from: fmt.date(from), to: fmt.date(until) });
}

// v3.7.0 — die Belege je Rechnung über lib/attachments.js: 📄 mit Dateinamen im
// aria-label. Bis dahin hieß der Link, der den Beleg öffnet, „Rechnung anhängen“.
function billList(bills, water, docNames = new Map(), rights = []) {
  // v3.11.0 (Skeptiker M7) — ohne Rechnung sagt eine leere Liste nicht „alles in Ordnung“; der Satz zu den
  // Rechte-Prüfungen steht seit der Nachprüfung (NP6) über dem Abschnitt (drawBills), sichtbar auch zugeklappt
  if (!bills.length) return `<p class="muted">${t('billCheck.noBills')}</p>`;
  // v3.11.0 (Paket rechnung) — Hinweise zu deinen Rechten je Rechnung; „Vergleichen“ zeigt sie
  const nRights = (b) => rights.filter(f => f.bill_id === b.id).length;
  return `<div class="table-wrap"><table class="table table--compact">
    <thead><tr>
      <th scope="col">${t('utility.billCheck.col.period')}</th>
      <th scope="col" class="num">${water ? 'm³' : 'kWh'}</th>
      <th scope="col" class="num">${t('billCheck.invoice.amount')}</th>
      <th scope="col" class="num">${t('billCheck.invoice.result')}</th>
      <th scope="col"><span class="sr-only">${t('common.actions')}</span></th>
    </tr></thead>
    <tbody>${bills.map(b => `<tr>
      <td>${fmt.date(b.period_from)} – ${fmt.date(b.period_to)}${nRights(b) ? ` <span class="tag tag--warning" data-role="bill-rights-count">${icon('waage', { size: 16 })} ${escapeHtml(tp('billCheck.rightsCount', nRights(b)))}</span>` : ''}</td>
      <td class="num">${fmt.num(water ? b.invoice?.volume_m3 : b.invoice?.energy_kwh, water ? 2 : 0)}</td>
      <td class="num">${eur(b.invoice?.amount_eur)}</td>
      <td class="num">${eur(b.invoice?.result_eur)}</td>
      <td style="text-align:right;white-space:nowrap">
        ${attachmentLinksHtml(b, docNames, { icons: true })}
        <button type="button" class="btn btn--ghost btn--sm" data-bill-check="${escapeHtml(b.id)}">${t('billCheck.compare')}</button>
        ${b.special_payment_id ? `<span class="tag">${t('billCheck.bookedTag')}</span>`
          : (b.invoice?.result_eur ? `<button type="button" class="btn btn--ghost btn--sm" data-bill-book="${escapeHtml(b.id)}">${t('billCheck.book')}</button>` : '')}
        <button type="button" class="icon-btn" data-bill-edit="${escapeHtml(b.id)}" aria-label="${escapeHtml(t('utility.readingsTable.edit'))}">${icon('stift')}</button>
        <button type="button" class="icon-btn" data-bill-del="${escapeHtml(b.id)}" aria-label="${escapeHtml(t('utility.readingsTable.delete'))}">${icon('eimer')}</button>
      </td>
    </tr>`).join('')}</tbody>
  </table></div>`;
}

async function showCompare(container, u, id) {
  const el = container.querySelector('[data-role="bill-compare"]');
  if (!el) return;
  el.innerHTML = `<div class="loading">${t('common.loading')}</div>`;
  try {
    const [c, rights] = await Promise.all([api.billCompare(u.key, id), rightsOf(u.key)]);
    const mine = rights.filter(f => f.bill_id === id);   // v3.11.0 (Paket rechnung)
    const water = u.key === 'wasser';
    const q = water ? 'm3' : 'kwh';
    const unit = water ? 'm³' : 'kWh';
    const badge = c.verdict === 'ok' ? 'success' : c.verdict === 'check' ? 'warning' : c.verdict === 'no_prices' ? 'info' : 'neutral';
    el.innerHTML = `
      <h3 class="settings-subhead">${escapeHtml(t('billCheck.delta.title', { from: fmt.date(c.period_from), to: fmt.date(c.period_to) }))}
        ${c.verdict ? `<span class="badge badge--${badge}">${escapeHtml(t('billCheck.delta.' + c.verdict))}</span>` : ''}</h3>
      <div class="table-wrap"><table class="table table--compact">
        <thead><tr><th scope="col"></th><th scope="col" class="num">${t('billCheck.delta.ours')}</th><th scope="col" class="num">${t('billCheck.delta.invoice')}</th><th scope="col" class="num">${t('billCheck.delta.diff')}</th></tr></thead>
        <tbody>
          <tr><th scope="row">${unit}</th><td class="num">${fmt.num(c.ours[q], water ? 2 : 0)}</td><td class="num">${fmt.num(water ? c.invoice.volume_m3 : c.invoice.energy_kwh, water ? 2 : 0)}</td>
            <td class="num">${c.delta[q] != null ? `${fmt.num(c.delta[q], 1)} (${fmt.num(c.delta[q + '_pct'], 1)} %)` : '–'}</td></tr>
          <tr><th scope="row">${t('billCheck.delta.amount')}</th><td class="num">${eur(c.ours.total)}</td><td class="num">${eur(c.invoice.amount_eur)}</td>
            <td class="num">${c.delta.eur != null ? `${eur(c.delta.eur)} (${fmt.num(c.delta.eur_pct, 1)} %)` : '–'}</td></tr>
          <tr><th scope="row">${t('billCheck.invoice.advances')}</th><td class="num">${eur(c.ours.advances)}</td><td class="num">${eur(c.invoice.advances_paid_eur)}</td><td></td></tr>
        </tbody>
      </table></div>
      ${water ? waterPartsCompareHtml(c) : partsCompareHtml(c)}
      ${(c.reasons || []).length ? `<ul class="muted small">${c.reasons.map(r => `<li>${escapeHtml(t('billCheck.reason.' + reasonKey(r, c.rows)))}</li>`).join('')}</ul>` : ''}
      ${compareNotesHtml(c, u)}
      ${billRightsHtml(mine)}`;
    bindLetterButtons(el, (fid) => mine.find(f => f.id === fid) || null);
    // v3.10.0 — die Prüfung hat eine Abweichung gefunden: ein Nutzen-Moment. Skeptiker N11: mit
    // Abstand am Ende des Ergebnisses (nicht direkt unter der Abweichung) und nicht, wenn sie aus
    // eigenen Lücken stammen kann
    if (compareThanks(c)) offerThanks(el, 'bill_check', { where: 'after', apart: true });
  } catch (e) { el.innerHTML = ''; toastErr(e.message); }
}

// ── v3.15.0 (E15) — Teilmengen der Rechnung ──────────────────────────

/** So weit dürfen die Teilmengen zusammen von der Menge der Rechnung abweichen (Rundung je Zeile): 1 kWh bzw. 0,1 %. */
const PARTS_SUM_TOL_KWH = 1;
const PARTS_SUM_TOL_SHARE = 0.001;

/** Eine Zeile „Teilmenge“ im Formular: Von | Bis | Menge | Preis | Betrag | netto/brutto | Satz | ✕ */
export function partRowHtml(p = {}) {
  const sel = (v, label) => `<option value="${escapeHtml(v)}"${(p.basis || '') === v ? ' selected' : ''}>${escapeHtml(label)}</option>`;
  const num = (k, label) => `<div class="field"><label>${label}</label><input class="input" data-p="${k}" type="text" inputmode="decimal" value="${escapeHtml(formatForInput(p[k]))}"></div>`;
  return `<div class="rowlist__row bill-part">
      <div class="field"><label>${t('billCheck.parts.from')}</label><input class="input" data-p="from" type="date" value="${escapeHtml(p.from ?? '')}"></div>
      <div class="field"><label>${t('billCheck.parts.to')}</label><input class="input" data-p="to" type="date" value="${escapeHtml(p.to ?? '')}"></div>
      ${num('kwh', t('billCheck.parts.kwh'))}
      ${num('ct_per_kwh', t('billCheck.row.price', { minor: getCurrencyMinor(), unit: 'kWh' }))}
      ${num('amount_eur', t('billCheck.parts.amount'))}
      <div class="field"><label>${t('billCheck.invoice.itemBasis')}</label><select class="input" data-p="basis">
        ${sel('', t('billCheck.invoice.notStated'))}${sel('net', t('inbox.option.net'))}${sel('gross', t('inbox.option.gross'))}</select></div>
      ${num('vat_pct', t('billCheck.invoice.itemVat'))}
      <button type="button" class="btn btn--danger btn--icon rowlist__del" data-del-part title="${escapeHtml(t('tenancy.form.removeRow'))}" aria-label="${escapeHtml(t('tenancy.form.removeRow'))}"><span aria-hidden="true">×</span></button>
    </div>`;
}

/**
 * Eine Zeile des Formulars als Teilmenge, wie der Server sie nimmt; eine leere Zeile ist keine (null).
 * @param {HTMLElement} row
 * @param {(v: string) => number|null} n  Zahl aus der Eingabe (wirft bei Unlesbarem)
 */
export function readPartRow(row, n) {
  const v = (k) => row.querySelector(`[data-p="${k}"]`)?.value ?? '';
  if (['from', 'to', 'kwh', 'ct_per_kwh', 'amount_eur', 'vat_pct'].every(k => String(v(k)).trim() === '')) return null;
  const p = { from: v('from'), to: v('to'), kwh: n(v('kwh')) };
  for (const k of ['ct_per_kwh', 'amount_eur', 'vat_pct']) { const x = n(v(k)); if (x != null) p[k] = x; }
  if (v('basis')) p.basis = v('basis');
  return p;
}

/**
 * Summe der Teilmengen gegen die Menge der Rechnung (Rückfrage beim Speichern, wenn sie nicht passt).
 * @returns {{sum: number, total: number|null, differs: boolean}}
 */
export function partsSumCheck(parts, total) {
  const list = parts || [];
  const sum = list.reduce((s, p) => s + (Number(p?.kwh) || 0), 0);
  const tot = total == null || total === '' || !Number.isFinite(Number(total)) ? null : Number(total);
  if (!list.length || tot == null) return { sum, total: tot, differs: false };
  return { sum, total: tot, differs: Math.abs(sum - tot) > Math.max(PARTS_SUM_TOL_KWH, Math.abs(tot) * PARTS_SUM_TOL_SHARE) };
}

/**
 * „Rechnung prüfen“ je Teilmenge: Menge laut Rechnung und was deine Stände sagen, Preis laut Rechnung und laut
 * Vertrag, Betrag laut Rechnung und nachgerechnet; darunter die Summe gegen deine Messung. Leer ohne Teilmengen.
 */
export function partsCompareHtml(c) {
  const q = c?.quantity_parts;
  if (!q || !(q.parts || []).length) return '';
  const minor = getCurrencyMinor();
  const off = (bad, text) => bad ? ` <span class="tag tag--warning" data-role="part-differs">${escapeHtml(text)}</span>` : '';
  // Preis wie auf der Rechnung: mindestens zwei Stellen, bis zu vier („10,00“, „8,4034“)
  const ct = (v) => (v == null ? '–' : Math.abs(v * 100 - Math.round(v * 100)) < 1e-9 ? fmt.num(v, 2) : fmt.dec(v, 4));
  const price = (p) => {
    if (p.ct_per_kwh == null) return '–';
    const shown = ct(p.ct_per_kwh);
    return p.basis === 'net' && p.gross_ct != null ? escapeHtml(t('billCheck.parts.net', { value: shown, gross: ct(p.gross_ct) })) : shown;
  };
  const rows = q.parts.map(p => `<tr data-role="part-row">
      <td>${fmt.date(p.from)} – ${fmt.date(p.to)}</td>
      <td class="num">${fmt.num(p.kwh, 0)}</td>
      <td class="num muted">${fmt.num(p.estimate_kwh, 0)}</td>
      <td class="num">${price(p)}${off(p.price_ok === false, t('billCheck.parts.differs'))}</td>
      <td class="num">${ct(p.contract_ct)}${p.contract_ct_mixed ? `<sup class="muted" title="${escapeHtml(t('billCheck.parts.mixed'))}"> Ø</sup>` : ''}</td>
      <td class="num">${eur(p.amount_eur)}${off(p.amount_ok === false, t('billCheck.parts.amountDiffers'))}</td>
      <td class="num">${eur(p.ours_amount_eur)}</td>
    </tr>`).join('');
  return `<div class="bill-parts-check" data-role="bill-parts-check">
    <h4 class="settings-subhead">${escapeHtml(t('billCheck.parts.title'))}</h4>
    <div class="table-wrap"><table class="table table--compact">
      <thead><tr>
        <th scope="col">${t('utility.billCheck.col.period')}</th>
        <th scope="col" class="num">${t('billCheck.parts.col.invoiceKwh')}</th>
        <th scope="col" class="num">${t('billCheck.parts.col.estimate')}</th>
        <th scope="col" class="num">${t('billCheck.parts.col.invoicePrice', { minor })}</th>
        <th scope="col" class="num">${t('billCheck.parts.col.contractPrice', { minor })}</th>
        <th scope="col" class="num">${t('billCheck.parts.col.invoiceAmount')}</th>
        <th scope="col" class="num">${t('billCheck.delta.ours')}</th>
      </tr></thead>
      <tbody>${rows}</tbody>
    </table></div>
    <p class="muted small" data-role="parts-sum">${escapeHtml(t('billCheck.parts.sum', { sum: fmt.num(q.sum_kwh, 0), ours: fmt.num(q.ours_kwh, 0) }))}</p>
    <p class="muted small">${escapeHtml(t(q.used ? 'billCheck.parts.used' : 'billCheck.parts.notUsed'))}</p>
  </div>`;
}

// ── v3.15.0 (E41) — Teilmengen einer Wasserrechnung je Sparte ────────

/** Rückfrage bei Wasser: die Teilmengen Trinkwasser zusammen gegen die Menge der Rechnung, auf 0,1 m³ bzw. 0,1 % genau. */
const PARTS_SUM_TOL_M3 = 0.1;

/**
 * Eine Zeile „Teilmenge“ einer Wasserrechnung: Sparte | Von | Bis | Menge (m³) | Preis ({minor}/m³ wie im Vertrag) | Betrag |
 * netto/brutto | Satz | ✕. Niederschlagswasser (nach Fläche) gibt es hier nicht.
 */
export function waterPartRowHtml(p = {}) {
  const choice = (v, label, cur) => `<option value="${escapeHtml(v)}"${cur === v ? ' selected' : ''}>${escapeHtml(label)}</option>`;
  const input = (k, label) => `<div class="field"><label>${label}</label><input class="input" data-p="${k}" type="text" inputmode="decimal" value="${escapeHtml(formatForInput(p[k]))}"></div>`;
  const section = p.section === 'schmutzwasser' ? 'schmutzwasser' : 'trinkwasser';
  return `<div class="rowlist__row bill-part bill-part--water">
      <div class="field"><label>${t('billCheck.parts.section')}</label><select class="input" data-p="section">
        ${choice('trinkwasser', t('contracts.water.tw'), section)}${choice('schmutzwasser', t('contracts.water.sw'), section)}</select></div>
      <div class="field"><label>${t('billCheck.parts.from')}</label><input class="input" data-p="from" type="date" value="${escapeHtml(p.from ?? '')}"></div>
      <div class="field"><label>${t('billCheck.parts.to')}</label><input class="input" data-p="to" type="date" value="${escapeHtml(p.to ?? '')}"></div>
      ${input('m3', t('billCheck.parts.m3'))}
      ${input('ct_per_m3', t('billCheck.row.price', { minor: getCurrencyMinor(), unit: 'm³' }))}
      ${input('amount_eur', t('billCheck.parts.amount'))}
      <div class="field"><label>${t('billCheck.invoice.itemBasis')}</label><select class="input" data-p="basis">
        ${choice('', t('billCheck.invoice.notStated'), p.basis || '')}${choice('net', t('inbox.option.net'), p.basis || '')}${choice('gross', t('inbox.option.gross'), p.basis || '')}</select></div>
      ${input('vat_pct', t('billCheck.invoice.itemVat'))}
      <button type="button" class="btn btn--danger btn--icon rowlist__del" data-del-part title="${escapeHtml(t('tenancy.form.removeRow'))}" aria-label="${escapeHtml(t('tenancy.form.removeRow'))}"><span aria-hidden="true">×</span></button>
    </div>`;
}

/**
 * Eine Zeile einer Wasserrechnung als Teilmenge, wie der Server sie nimmt; eine Zeile ohne Eingabe ist keine (null).
 * @param {HTMLElement} row
 * @param {(v: string) => number|null} n
 */
export function readWaterPartRow(row, n) {
  const val = (k) => String(row.querySelector(`[data-p="${k}"]`)?.value ?? '').trim();
  const typed = ['from', 'to', 'm3', 'ct_per_m3', 'amount_eur', 'vat_pct'].filter(k => val(k) !== '');
  if (!typed.length) return null;
  const p = { section: val('section') || 'trinkwasser', from: val('from'), to: val('to'), m3: n(val('m3')) };
  for (const k of ['ct_per_m3', 'amount_eur', 'vat_pct']) { const x = n(val(k)); if (x != null) p[k] = x; }
  if (val('basis')) p.basis = val('basis');
  return p;
}

/**
 * Summe der Teilmengen Trinkwasser gegen die Menge der Rechnung (das Schmutzwasser kann mit Abzugszähler kleiner sein).
 * @returns {{sum: number, total: number|null, differs: boolean}}
 */
export function waterPartsSumCheck(parts, total) {
  const drinking = (parts || []).filter(p => p?.section === 'trinkwasser');
  const sum = drinking.reduce((s, p) => s + (Number(p.m3) || 0), 0);
  const tot = total == null || total === '' || !Number.isFinite(Number(total)) ? null : Number(total);
  if (!drinking.length || tot == null) return { sum, total: tot, differs: false };
  return { sum, total: tot, differs: Math.abs(sum - tot) > Math.max(PARTS_SUM_TOL_M3, Math.abs(tot) * PARTS_SUM_TOL_SHARE) + 1e-9 };
}

/**
 * „Rechnung prüfen“ je Teilmenge einer Wasserrechnung: Sparte, Zeitraum, m³ laut Rechnung und was deine Stände sagen,
 * Preis je m³ laut Rechnung und laut Vertrag, Betrag laut Rechnung und nachgerechnet; darunter die Summe Trinkwasser
 * gegen deine Messung und, wenn eine Sparte fehlt, welche. Leer ohne Teilmengen.
 */
export function waterPartsCompareHtml(c) {
  const q = c?.quantity_parts;
  if (!q || !(q.parts || []).length) return '';
  const minor = getCurrencyMinor();
  const mark = (bad, key) => (bad ? ` <span class="tag tag--warning" data-role="part-differs">${escapeHtml(t(key))}</span>` : '');
  const price = (v) => (v == null ? '–' : Math.abs(v * 100 - Math.round(v * 100)) < 1e-9 ? fmt.num(v, 2) : fmt.dec(v, 4));
  const printed = (p) => {
    if (p.ct_per_m3 == null) return '–';
    return p.basis === 'net' && p.gross_ct != null ? escapeHtml(t('billCheck.parts.net', { value: price(p.ct_per_m3), gross: price(p.gross_ct) })) : price(p.ct_per_m3);
  };
  const name = (s) => t(s === 'schmutzwasser' ? 'contracts.water.sw' : 'contracts.water.tw');
  const rows = q.parts.map(p => `<tr data-role="part-row">
      <td>${escapeHtml(name(p.section))}</td>
      <td>${fmt.date(p.from)} – ${fmt.date(p.to)}</td>
      <td class="num">${fmt.num(p.m3, 2)}</td>
      <td class="num muted">${fmt.num(p.estimate_m3, 2)}</td>
      <td class="num">${printed(p)}${mark(p.price_ok === false, 'billCheck.parts.differs')}</td>
      <td class="num">${price(p.contract_ct)}${p.contract_ct_mixed ? `<sup class="muted" title="${escapeHtml(t('billCheck.parts.mixed'))}"> Ø</sup>` : ''}</td>
      <td class="num">${eur(p.amount_eur)}${mark(p.amount_ok === false, 'billCheck.parts.amountDiffers')}</td>
      <td class="num">${eur(p.ours_amount_eur)}</td>
    </tr>`).join('');
  const missing = (q.missing_sections || []).map(name).join(', ');
  return `<div class="bill-parts-check" data-role="bill-parts-check">
    <h4 class="settings-subhead">${escapeHtml(t('billCheck.parts.title'))}</h4>
    <div class="table-wrap"><table class="table table--compact">
      <thead><tr>
        <th scope="col">${t('billCheck.parts.section')}</th>
        <th scope="col">${t('utility.billCheck.col.period')}</th>
        <th scope="col" class="num">${t('billCheck.parts.col.invoiceM3')}</th>
        <th scope="col" class="num">${t('billCheck.parts.col.estimateM3')}</th>
        <th scope="col" class="num">${t('billCheck.parts.col.invoicePriceM3', { minor })}</th>
        <th scope="col" class="num">${t('billCheck.parts.col.contractPriceM3', { minor })}</th>
        <th scope="col" class="num">${t('billCheck.parts.col.invoiceAmount')}</th>
        <th scope="col" class="num">${t('billCheck.delta.ours')}</th>
      </tr></thead>
      <tbody>${rows}</tbody>
    </table></div>
    ${q.sum_m3 != null ? `<p class="muted small" data-role="parts-sum">${escapeHtml(t('billCheck.parts.sumWater', { sum: fmt.num(q.sum_m3, 2), ours: fmt.num(q.ours_m3, 2) }))}</p>` : ''}
    ${missing ? `<p class="muted small" data-role="parts-missing">${escapeHtml(t('billCheck.parts.missingSections', { sections: missing }))}</p>` : ''}
    <p class="muted small">${escapeHtml(t(q.used ? 'billCheck.parts.used' : 'billCheck.parts.notUsedWater'))}</p>
  </div>`;
}

/**
 * v3.7.0 (treffsicher) — Was „Rechnung prüfen“ zum Urteil sagt: ohne Preise
 * die Abschnitte samt Vertrag (Sprung zu den Verträgen), bei Gas abweichender
 * Brennwert mit beiden Werten (Sprung zur Einstellung).
 */
export function compareNotesHtml(c, u = { key: 'gas' }) {
  const parts = [];
  // v3.7.0 (treffsicher, Nachbesserung) — auch bei „prüfen“ (die Menge weicht ab): fehlen Preise, steht es da
  if (c.verdict === 'no_prices' || (c.price_missing_at || []).length) {
    const at = (c.price_missing_at || []).map(x => `<li>${escapeHtml(x.contract_id
      ? t('billCheck.noPrices.at', { from: fmt.date(x.from), to: fmt.date(x.to), provider: x.provider || '–' })
      : t('billCheck.noPrices.noContract', { from: fmt.date(x.from), to: fmt.date(x.to) }))}</li>`).join('');
    parts.push(`<div class="infobox infobox--info" data-role="no-prices"><p>${escapeHtml(t('billCheck.noPrices.hint'))}</p>
      ${at ? `<ul class="small">${at}</ul>` : ''}
      <p><a href="#/utility/${escapeHtml(encodeURIComponent(u.key))}/contracts">${escapeHtml(t('billCheck.noPrices.link'))}</a></p></div>`);
  }
  const fm = c.factor_mismatches || [];
  if (fm.length) {
    parts.push(`<div class="infobox infobox--achtung" data-role="factor-mismatch"><ul class="small">${fm.map(x => `<li>${escapeHtml(t('billCheck.factorMismatch.line', {
      from: fmt.date(x.from), invoice: fmt.num(x.invoice?.kwh_per_m3, 3), z: fmt.num(x.invoice?.zustandszahl, 4),
      hs: fmt.num(x.invoice?.brennwert, 3), list: fmt.num(x.list?.kwh_per_m3, 3) }))}</li>`).join('')}</ul>
      <p><a href="#/household/utilities">${escapeHtml(t('contracts.gasFactor.link'))}</a></p></div>`);
  }
  return parts.join('');
}
