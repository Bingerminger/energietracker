// =====================================================================
// v3.14.0 (Paket B3, E7 bis E10) — Umzug aus einer anderen App.
//
// Eine Datei mit den Ständen mehrerer Zähler kommt zusätzlich in den Haushalt
// (POST /api/household/import-csv). Drei Schritte in einem Dialog:
//   1. Datei und Herkunft: Verlauf aus Home Assistant (Spalten fest) oder eine
//      andere App bzw. Tabelle (Spalten zuordnen, lang oder breit).
//   2. „Datei prüfen“: Der Trockenlauf nennt die Zähler der Datei; je Zähler
//      ein Ziel (vorhandener Zähler, neuer Zähler, nicht übernehmen) und die
//      Einheit (die Datei aus Home Assistant nennt keine).
//   3. „Vorschau“: Zahl der Stände, Zeitraum, was ersetzt wird, Rückfragen wie
//      beim Eintippen. „Übernehmen“ speichert alle Zeilen, auch die mit
//      Rückfrage (wie der CSV-Import); vorher legt der Server eine Sicherung an.
// Nur für Verwalter (der Server sperrt die Route für Mitglieder), nicht in der
// öffentlichen Demo. Alles aus der Datei geht escaped in den Dialog.
//
// v3.15.0 (Paket P6, E14) — Erkennung am Kopf: Nach der Wahl der Datei schickt
// der Dialog ihren Anfang an POST /api/household/import-format. Passt er zu
// einer Vorlage, wählt der Dialog „Andere App oder Tabelle“, belegt die
// Zuordnung vor und sagt „Erkannt: …“; jede Spalte bleibt änderbar. Felder der
// Vorlage ohne eigenes Bedienelement (Trennzeichen, Zeitzone, Stempel) gehen
// mit. Sonst: „passt zu keiner Vorlage“ und die bisherige Vorbelegung.
// =====================================================================
import { api } from '../api.js';
import { t, tp } from '../lib/i18n.js';
import { fmt, escapeHtml as esc, parseDecimal } from '../lib/format.js';
import { openModal, guardSubmit } from './modal.js';
import { toastOk, toastErr } from './toast.js';
import { issueText } from '../lib/plausibility.js';
import { associateFieldLabels } from '../lib/a11y.js';
import { docUrl } from '../lib/docs.js';
import { rich } from '../lib/rich.js';
import { activeUtilities } from '../state.js';
import { DEMO } from '../lib/demo-mode.js';
import { sessionRole } from '../lib/levels.js';
import { maxAttr } from '../lib/text-limits.js';   // Höchstlänge des Namens wie beim Anlegen eines Zählers

export const PRESET_HA = 'home_assistant';

/** Angeboten nur Verwaltern und nicht in der öffentlichen Demo. */
export function householdImportOffered(demo = DEMO, role = sessionRole()) {
  return !demo && role === 'admin';
}

/** Einheiten der Datei je Zählereinheit: Faktor auf die Einheit des Zählers. */
export function unitChoices(unit) {
  if (unit === 'kWh') return [['1', 'kWh'], ['0.001', 'Wh'], ['1000', 'MWh']];
  if (unit === 'm³') return [['1', 'm³'], ['0.001', 'l']];
  return [['1', unit || '']];
}

/** v3.15.0 (P6) — so viele Zeilen vom Anfang der Datei gehen an die Erkennung (sie liest höchstens 64 Datensätze). */
export const FORMAT_HEAD_LINES = 200;

/** v3.15.0 (P6) — der Anfang der Datei für die Erkennung am Kopf. */
export function formatHead(text, lines = FORMAT_HEAD_LINES) {
  return String(text || '').split(/\r\n|\n|\r/).slice(0, lines).join('\n');
}

/**
 * v3.15.0 (P6) — Zuordnung für den Server: die Felder des Dialogs über der Zuordnung einer erkannten Vorlage. So gehen
 * Felder ohne Bedienelement (Trennzeichen, Zeitzone, Stempel) mit; die Spalten der Zähler stellt allein der Dialog.
 */
export function mergedMapping(detected, fields) {
  const base = { ...(detected || {}) };
  delete base.meter_col; delete base.value_col; delete base.value_cols;
  // v3.15.0 (P6, E27) — Merkerspalten gehören zur Form der Vorlage (lange Form); ein anderer Aufbau nimmt sie nicht mit
  if (fields?.form && base.form && fields.form !== base.form) delete base.field_cols;
  return { ...base, ...fields };
}

/** v3.15.0 (P6, E27) — Merker der Vorschau (Feld der Ablesung → Bezeichnung), in dieser Reihenfolge. */
export const FLAG_LABELS = {
  is_future: 'move.preview.flag.future', is_billing_only: 'move.preview.flag.billingOnly', is_estimated: 'move.preview.flag.estimated',
  is_verified: 'move.preview.flag.verified', reported_on: 'move.preview.flag.reportedOn', price_cents: 'move.preview.flag.price',
  note: 'move.preview.flag.note', time_of_day: 'move.preview.flag.timeOfDay',
};

/** v3.15.0 (P6, E27) — „Merker aus der Datei: Zukünftig (1), Notiz (2).“ oder '' (keine Zählung, alle null). */
export function flagsLine(flags) {
  const items = Object.keys(FLAG_LABELS).filter(f => (flags?.[f] || 0) > 0)
    .map(f => t('move.preview.flagItem', { label: t(FLAG_LABELS[f]), count: fmt.int(flags[f]) }));
  return items.length ? t('move.preview.flags', { list: items.join(', ') }) : '';
}

/** Rückfrage des Servers (ReadingService::plausibilityIssues) in der Form von lib/plausibility.js. */
export function clientIssue(i) {
  return { ...i, perDay: i.per_day ?? i.perDay };
}

/**
 * Ziel einer Reihe als Wert des Auswahlfelds: `skip`, `m|<art>|<id>` (vorhanden) oder `n|<art>` (neu).
 * @returns {string}
 */
export function targetValue(a) {
  if (!a || a.skip) return 'skip';
  return a.meter_id ? `m|${a.utility}|${a.meter_id}` : `n|${a.utility}`;
}

/** Auswahlwert → Zuordnung für den Server. */
export function assignment(key, value, { name = '', unitFactor = 1, startCounter = null } = {}) {
  if (!value || value === 'skip') return { key, skip: true };
  const [kind, utility, meterId] = value.split('|');
  const out = { key, utility, unit_factor: unitFactor };
  if (kind === 'm') out.meter_id = meterId;
  else out.name = name || key;
  if (startCounter != null) out.start_counter = startCounter;
  return out;
}

/**
 * Der Dialog. `onDone` nach dem Übernehmen (etwa: Ansicht neu laden).
 * @returns {Promise<boolean>} übernommen?
 */
export async function openHouseholdImport({ onDone = null } = {}) {
  // nur aktive Arten mit Zählerständen (wie Seitenleiste und Übersicht): ein Zähler einer abgeschalteten Art bliebe unsichtbar
  const utilities = (await activeUtilities().catch(() => [])).filter(u => u.reading_kind === 'cumulative');
  const meters = {};
  await Promise.all(utilities.map(async u => {
    meters[u.key] = (await api.meters(u.key).catch(() => [])).filter(m => m.capture !== 'period');
  }));
  const unitOf = (key) => utilities.find(u => u.key === key)?.unit || '';
  const labelOf = (key) => utilities.find(u => u.key === key)?.label || key;

  return new Promise(resolve => {
    // v3.15.0 (P6) — `format`: erkannte Vorlage der Datei; `before`: Herkunft und Aufbau vor ihrer Vorbelegung;
    // `detecting`: die Erkennung läuft noch
    const st = { text: '', preset: PRESET_HA, found: null, preview: null, series: {}, format: null, before: null, detecting: false };
    const body = `
      <p>${rich('move.intro')}</p>
      <p class="small"><a href="${esc(docUrl('move'))}" target="_blank" rel="noopener">${esc(t('move.guide'))}</a></p>
      <fieldset class="fgroup">
        <legend>${esc(t('move.preset.label'))}</legend>
        <label class="settings-field__check"><input type="radio" name="move-preset" value="${PRESET_HA}" checked>
          <span><strong>${esc(t('move.preset.homeAssistant'))}</strong><br><span class="muted small">${esc(t('move.preset.homeAssistantHint'))}</span></span></label>
        <label class="settings-field__check"><input type="radio" name="move-preset" value="">
          <span><strong>${esc(t('move.preset.general'))}</strong><br><span class="muted small">${esc(t('move.preset.generalHint'))}</span></span></label>
      </fieldset>
      <div class="field">
        <label class="btn btn--ghost btn--sm">${esc(t('import.series.pickFile'))}
          <input type="file" accept=".csv,.txt,text/csv,text/plain" data-role="move-file" class="sr-only"></label>
        <span class="muted small" data-role="move-name"></span>
      </div>
      <pre class="doc-code" data-role="move-head"></pre>
      <div data-role="move-format" aria-live="polite"></div>
      <div data-role="move-mapping" hidden>
        <div class="form-row">
          <div class="field"><label for="move-form">${esc(t('move.form.label'))}</label>
            <select class="select" id="move-form">
              <option value="wide">${esc(t('move.form.wide'))}</option>
              <option value="long">${esc(t('move.form.long'))}</option>
            </select></div>
          <div class="field"><label for="move-skip">${esc(t('import.series.skipRows'))}</label>
            <input class="input" id="move-skip" type="text" inputmode="numeric" value="1"></div>
          <div class="field"><label for="move-kind">${esc(t('import.series.kindLabel'))}</label>
            <select class="select" id="move-kind">${['counter', 'consumption'].map(k => `<option value="${k}">${esc(t('import.series.kind.' + k))}</option>`).join('')}</select></div>
        </div>
        <div class="form-row">
          <div class="field"><label for="move-date">${esc(t('import.series.dateCol'))}</label><select class="select" id="move-date"></select></div>
          <div class="field"><label for="move-time">${esc(t('import.series.timeCol'))}</label><select class="select" id="move-time"></select></div>
          <div class="field" data-form="long"><label for="move-meter">${esc(t('move.meterCol'))}</label><select class="select" id="move-meter"></select></div>
          <div class="field" data-form="long"><label for="move-value">${esc(t('import.series.valueCol'))}</label><select class="select" id="move-value"></select></div>
        </div>
        <fieldset class="fgroup" data-form="wide"><legend>${esc(t('move.valueCols'))}</legend>
          <div class="check-grid" data-role="move-cols"></div></fieldset>
      </div>
      <div class="section-actions"><button type="button" class="btn btn--ghost" data-act="check">${esc(t('move.check'))}</button></div>
      <div data-role="move-series" aria-live="polite"></div>
      <div data-role="move-preview" aria-live="polite"></div>`;

    openModal({
      title: t('move.title'),
      body, size: 'lg',
      footer: `
        <button type="button" class="btn btn--ghost" data-act="cancel">${esc(t('common.cancel'))}</button>
        <button type="button" class="btn btn--ghost" data-act="preview" disabled>${esc(t('import.series.previewButton'))}</button>
        <button type="button" class="btn btn--primary" data-act="import" disabled>${esc(t('move.importButton'))}</button>`,
      onMount({ modalEl, close }) {
        const q = (s) => modalEl.querySelector(s);
        let done = false;
        q('[data-act="cancel"]')?.addEventListener('click', () => { close(done); resolve(done); });

        const lines = () => st.text.split(/\r\n|\n|\r/).filter(l => l.trim() !== '');
        const fillColumns = () => {
          q('[data-role="move-head"]').textContent = lines().slice(0, 6).join('\n');
          // v3.15.0 (P6) — Zeilen der Datei wie der Server (`skip_rows` zählt auch Leerzeilen): Kopf ist die letzte
          // übersprungene Zeile, die Spalten zählt die erste nicht leere Zeile danach
          const phys = st.text.split(/\r\n|\n|\r/);
          const skip = Math.max(0, parseInt(q('#move-skip').value, 10) || 0);
          const sample = phys.slice(skip).find(l => l.trim() !== '') || phys.find(l => l.trim() !== '') || '';
          const sep = st.format?.mapping?.delimiter || (sample.includes(';') ? ';' : (sample.includes('\t') ? '\t' : ','));
          const head = skip > 0 ? (phys[skip - 1] || '').split(sep) : [];
          const n = sample.split(sep).length;
          const label = (i) => `${i + 1}: ${(head[i] || t('import.series.column', { n: i + 1 })).trim().slice(0, 40)}`;
          const opts = (sel, withNone) => (withNone ? `<option value="">${esc(t('import.series.none'))}</option>` : '')
            + Array.from({ length: n }, (_, i) => `<option value="${i}" ${String(sel) === String(i) ? 'selected' : ''}>${esc(label(i))}</option>`).join('');
          q('#move-date').innerHTML = opts(0, false);
          q('#move-time').innerHTML = opts('', true);
          q('#move-meter').innerHTML = opts(Math.min(1, n - 1), false);
          q('#move-value').innerHTML = opts(Math.min(2, n - 1), false);
          q('[data-role="move-cols"]').innerHTML = Array.from({ length: n }, (_, i) => i).filter(i => i > 0)
            .map(i => `<label class="settings-field__check"><input type="checkbox" name="move-col" value="${i}" checked> ${esc(label(i))}</label>`).join('');
        };
        const showForm = () => {
          const general = st.preset !== PRESET_HA;
          q('[data-role="move-mapping"]').hidden = !general;
          const form = q('#move-form').value;
          modalEl.querySelectorAll('[data-form]').forEach(el => { el.hidden = el.dataset.form !== form; });
        };
        const mapping = () => {
          const form = q('#move-form').value;
          const m = mergedMapping(st.format?.mapping, {
            form,
            skip_rows: Math.max(0, parseInt(q('#move-skip').value, 10) || 0),
            date_col: Number(q('#move-date').value || 0),
            time_col: q('#move-time').value === '' ? null : Number(q('#move-time').value),
            value_kind: q('#move-kind').value,
          });
          if (form === 'long') { m.meter_col = Number(q('#move-meter').value || 1); m.value_col = Number(q('#move-value').value || 2); }
          else m.value_cols = [...modalEl.querySelectorAll('input[name="move-col"]:checked')].map(el => Number(el.value));
          return m;
        };
        // v3.15.0 (P6) — eine erkannte Vorlage: „Andere App oder Tabelle“, Zuordnung vorbelegt, jede Spalte änderbar
        const setPreset = (value) => {
          st.preset = value;
          modalEl.querySelectorAll('input[name="move-preset"]').forEach(el => { el.checked = el.value === value; });
        };
        // die Vorbelegung gilt nur für ihre Datei: Bei der nächsten Datei kommen Herkunft und Aufbau von davor zurück
        const restoreBefore = () => {
          const b = st.before;
          st.before = null;
          setPreset(b.preset);
          q('#move-skip').value = b.skip;
          q('#move-form').value = b.form;
          q('#move-kind').value = b.kind;
        };
        const applyFormat = (f) => {
          const m = f.mapping || {};
          st.before ??= { preset: st.preset, skip: q('#move-skip').value, form: q('#move-form').value, kind: q('#move-kind').value };
          setPreset('');
          q('#move-skip').value = String(m.skip_rows ?? 1);
          fillColumns();
          q('#move-form').value = m.form === 'long' ? 'long' : 'wide';
          q('#move-kind').value = m.value_kind === 'consumption' ? 'consumption' : 'counter';
          q('#move-date').value = String(m.date_col ?? 0);
          q('#move-time').value = m.time_col == null ? '' : String(m.time_col);
          if (m.form === 'long') {
            q('#move-meter').value = String(m.meter_col ?? 1);
            q('#move-value').value = String(m.value_col ?? 2);
          } else {
            modalEl.querySelectorAll('input[name="move-col"]').forEach(el => { el.checked = (m.value_cols || []).includes(Number(el.value)); });
          }
        };
        const showFormat = () => {
          const box = q('[data-role="move-format"]');
          if (st.format) box.innerHTML = `<p class="infobox infobox--info">${rich('move.format.detected', { name: st.format.name })}</p>`;
          else box.innerHTML = st.text && !st.detecting && st.preset !== PRESET_HA ? `<p class="muted small">${esc(t('move.format.none'))}</p>` : '';
        };
        const request = (series = null) => {
          const b = { csv: st.text };
          if (st.preset === PRESET_HA) b.preset = PRESET_HA;
          else b.mapping = mapping();
          if (series) b.series = series;
          return b;
        };
        const reset = (keepSeries = false) => {
          st.preview = null;
          if (!keepSeries) { st.found = null; q('[data-role="move-series"]').innerHTML = ''; q('[data-act="preview"]').disabled = true; }
          q('[data-role="move-preview"]').innerHTML = '';
          q('[data-act="import"]').disabled = true;
        };

        // ── Zuordnung je Reihe ──
        const targetOptions = (sel) => `<option value="skip">${esc(t('move.series.skip'))}</option>`
          + utilities.map(u => `<optgroup label="${esc(u.label)}">
              ${(meters[u.key] || []).map(m => { const v = `m|${u.key}|${m.id}`; return `<option value="${esc(v)}" ${sel === v ? 'selected' : ''}>${esc(m.name || m.id)}</option>`; }).join('')}
              <option value="${esc(`n|${u.key}`)}" ${sel === `n|${u.key}` ? 'selected' : ''}>${esc(t('move.series.new', { utility: u.label }))}</option>
            </optgroup>`).join('');
        const seriesRow = (s, i) => {
          const a = st.series[s.key];
          const sel = targetValue(a ?? s.suggestion ?? null);
          const utility = sel.split('|')[1] || '';
          const nc = s.not_countable?.total || 0;
          const states = Object.entries(s.not_countable?.states || {}).map(([k, v]) => `${k} ${v}`).join(', ');
          const isNew = sel.startsWith('n|');
          return `<div class="card card--flat move-series" data-key="${esc(s.key)}" data-i="${i}">
            <p><strong>${esc(s.key)}</strong> <span class="muted small">${esc(s.days ? tp('move.series.line', s.days, { from: fmt.date(s.from), to: fmt.date(s.to) }) : t('move.series.empty'))}</span></p>
            ${nc ? `<p class="muted small">${esc(tp('move.series.notCountable', nc, { states }))}</p>` : ''}
            <div class="form-row">
              <div class="field"><label for="move-t-${i}">${esc(t('move.series.target'))}</label>
                <select class="select" id="move-t-${i}" data-role="target" aria-label="${esc(t('move.series.targetFor', { name: s.key }))}">${targetOptions(sel)}</select></div>
              <div class="field" ${isNew ? '' : 'hidden'} data-role="name-field"><label for="move-n-${i}">${esc(t('move.series.newName'))}</label>
                <input class="input" id="move-n-${i}" data-role="name" type="text" ${maxAttr('meters', 'name')} value="${esc(a?.name || s.key)}"></div>
              <div class="field" ${sel === 'skip' ? 'hidden' : ''} data-role="unit-field"><label for="move-u-${i}">${esc(t('import.series.unit'))}</label>
                <select class="select" id="move-u-${i}" data-role="unit">${unitChoices(unitOf(utility)).map(([f, l]) => `<option value="${f}" ${String(a?.unit_factor ?? 1) === f ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select></div>
              ${st.preset !== PRESET_HA && q('#move-kind').value === 'consumption' ? `<div class="field"><label for="move-a-${i}">${esc(t('import.series.anchor'))}</label>
                <input class="input" id="move-a-${i}" data-role="anchor" type="text" inputmode="decimal" autocomplete="off"></div>` : ''}
            </div></div>`;
        };
        const readSeries = () => [...modalEl.querySelectorAll('.move-series')].map(el => {
          const key = st.found.series[Number(el.dataset.i)].key;
          const anchor = el.querySelector('[data-role="anchor"]')?.value?.trim() || '';
          return assignment(key, el.querySelector('[data-role="target"]').value, {
            name: el.querySelector('[data-role="name"]')?.value?.trim() || key,
            unitFactor: Number(el.querySelector('[data-role="unit"]')?.value || 1),
            startCounter: anchor === '' ? null : parseDecimal(anchor),
          });
        });
        const drawSeries = () => {
          const f = st.found;
          const nc = f.not_countable?.total || 0;
          q('[data-role="move-series"]').innerHTML = `
            <h3 class="settings-subhead">${esc(tp('move.series.found', f.series.length))}</h3>
            ${nc ? `<p class="muted small">${esc(tp('move.notCountable', nc))}</p>` : ''}
            ${f.skipped ? `<p class="muted small">${esc(tp('meters.import.unreadable', f.skipped))}</p>` : ''}
            ${f.series.map(seriesRow).join('')}`;
          associateFieldLabels(q('[data-role="move-series"]'));
          q('[data-act="preview"]').disabled = false;
        };
        q('[data-role="move-series"]').addEventListener('change', (e) => {
          const box = e.target.closest('.move-series');
          if (!box) return;
          if (e.target.matches('[data-role="target"]')) {
            const v = e.target.value;
            box.querySelector('[data-role="name-field"]').hidden = !v.startsWith('n|');
            box.querySelector('[data-role="unit-field"]').hidden = v === 'skip';
            const unit = box.querySelector('[data-role="unit"]');
            unit.innerHTML = unitChoices(unitOf(v.split('|')[1] || '')).map(([f, l]) => `<option value="${f}">${esc(l)}</option>`).join('');
          }
          reset(true);
        });

        // ── Vorschau ──
        const effectText = (r, unit) => r.effect === 'overwrite'
          ? t('meters.import.effect.overwrite', { counter: `${fmt.dec(r.old_counter, 3)} ${unit}` })
          : t('meters.import.effect.' + r.effect);
        const drawPreview = () => {
          const p = st.preview;
          const blocks = p.series.filter(s => s.status === 'ok' && s.target).map(s => {
            const unit = unitOf(s.target.utility);
            const name = t(s.target.new ? 'move.preview.newMeter' : 'move.preview.meter', { utility: labelOf(s.target.utility), name: s.target.name });
            const rows = (s.rows || []).map(r => `<tr class="${r.issues.length ? 'import-preview__row--warn' : ''}">
                <td>${fmt.date(r.date)}</td><td class="num">${fmt.dec(r.counter, 3)} ${esc(unit)}</td>
                <td>${esc(effectText(r, unit))}</td>
                <td>${r.issues.map(i => esc(issueText(clientIssue(i), { unit, date: r.date }))).join('<br>')}</td></tr>`).join('');
            return `<div class="import-preview">
              <p class="import-preview__summary"><strong>${esc(name)}</strong> · ${esc(tp('move.preview.readings', s.readings, { from: fmt.date(s.from), to: fmt.date(s.to) }))}</p>
              <p class="muted small">${esc(t('meters.import.previewSummary', { rows: s.readings, new: s.new, overwrite: s.overwrite, same: s.same, flagged: s.flagged }))}</p>
              ${flagsLine(s.flags) ? `<p class="muted small" data-role="move-flags">${esc(flagsLine(s.flags))}</p>` : ''}
              ${rows ? `<div class="table-wrap"><table class="data-table import-preview__table"><thead><tr>
                <th scope="col">${esc(t('meters.import.col.date'))}</th><th scope="col" class="num">${esc(t('meters.import.col.counter'))}</th>
                <th scope="col">${esc(t('meters.import.col.effect'))}</th><th scope="col">${esc(t('meters.import.col.notes'))}</th>
              </tr></thead><tbody>${rows}</tbody></table></div>` : ''}
              ${s.more_rows ? `<p class="muted small">${esc(tp('move.preview.moreRows', s.more_rows))}</p>` : ''}
            </div>`;
          }).join('');
          const missing = p.series.filter(s => s.status === 'anchor_missing');
          const unassigned = p.series.filter(s => s.status === 'unassigned');
          // v3.14.0 — ein Zähler der Datei ohne gültige Zeile: Die App übernimmt nichts und legt keinen neuen Zähler an
          const empty = p.series.filter(s => s.status === 'empty' && s.target).map(s => `<p class="infobox infobox--info">
              <strong>${esc(t(s.target.new ? 'move.preview.newMeter' : 'move.preview.meter', { utility: labelOf(s.target.utility), name: s.target.name }))}</strong>
              · ${esc(t(s.target.new ? 'move.preview.emptyNew' : 'move.preview.empty'))}</p>`).join('');
          const errs = p.errors || [];
          q('[data-role="move-preview"]').innerHTML = `
            ${blocks || `<div class="infobox infobox--achtung">${esc(t('meters.import.nothing'))}</div>`}
            ${empty}
            ${missing.map(s => `<p class="infobox infobox--achtung">${esc(s.key)}: ${esc(t('errors.import.anchorMissing', { date: fmt.date(s.from) }))}</p>`).join('')}
            ${unassigned.length ? `<p class="infobox infobox--achtung">${esc(t('move.unassigned'))}</p>` : ''}
            ${errs.length ? `<ul class="import-preview__errors">${errs.slice(0, 8).map(e => `<li>${esc(e)}</li>`).join('')}</ul>` : ''}
            ${p.totals.flagged ? `<p class="small">${rich('move.preview.questions')}</p>` : ''}
            <p class="muted small">${esc(t('move.preview.snapshot'))}</p>`;
          const n = p.totals.readings;
          const btn = q('[data-act="import"]');
          btn.textContent = tp('move.importCount', n);
          btn.disabled = !(n > 0 && !missing.length && !unassigned.length);
        };

        // ── Datei und Herkunft ──
        modalEl.querySelectorAll('input[name="move-preset"]').forEach(el => el.addEventListener('change', () => {
          st.preset = el.value; showForm(); showFormat(); reset();
        }));
        q('#move-form').addEventListener('change', () => { showForm(); reset(); });
        q('#move-skip').addEventListener('change', () => { if (st.text) fillColumns(); reset(); });
        q('[data-role="move-mapping"]').addEventListener('change', (e) => { if (e.target.id !== 'move-form' && e.target.id !== 'move-skip') reset(); });
        q('[data-role="move-file"]').addEventListener('change', async (ev) => {
          const file = ev.target.files?.[0];
          if (!file) return;
          const text = await file.text();
          st.text = text;
          st.format = null;
          if (st.before) restoreBefore();
          q('[data-role="move-name"]').textContent = file.name;
          st.detecting = true;
          fillColumns(); showForm(); showFormat(); reset();
          // v3.15.0 (P6) — Erkennung am Kopf, unabhängig von der gewählten Herkunft; ohne Antwort bleibt alles wie bisher.
          // Eine Antwort für eine Datei, die schon nicht mehr gewählt ist, gilt nicht.
          let f = null;
          try { f = (await api.householdImportFormat(formatHead(text)))?.format || null; } catch { f = null; }
          if (st.text !== text) return;
          st.detecting = false;
          st.format = f;
          if (f) applyFormat(f);
          showForm(); showFormat(); reset();
        });

        const checkBtn = q('[data-act="check"]');
        checkBtn.addEventListener('click', guardSubmit(checkBtn, async () => {
          if (!st.text) { toastErr(t('import.series.noFile')); return; }
          try {
            st.found = await api.householdImport(request(), { dryRun: true });
            st.series = {};
            drawSeries();
            q('[data-role="move-preview"]').innerHTML = '';
          } catch (e) { toastErr(e.message); }
        }));
        const previewBtn = q('[data-act="preview"]');
        previewBtn.addEventListener('click', guardSubmit(previewBtn, async () => {
          if (!st.found) return;
          const series = readSeries();
          for (const s of series) st.series[s.key] = s;
          try {
            st.preview = await api.householdImport(request(series), { dryRun: true });
            drawPreview();
          } catch (e) { toastErr(e.message); }
        }));
        const importBtn = q('[data-act="import"]');
        importBtn.addEventListener('click', guardSubmit(importBtn, async () => {
          if (!st.preview) return;
          try {
            const r = await api.householdImport(request(Object.values(st.series)));
            done = true;
            toastOk(t('move.done', { readings: fmt.int(r.totals?.readings ?? 0), file: r.snapshot }));
            if (onDone) onDone(r);
            close(true); resolve(true);
          } catch (e) { toastErr(e.message); }
        }));
        associateFieldLabels(modalEl);
        showForm();
      },
    });
  });
}
