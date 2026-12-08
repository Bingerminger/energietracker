// =====================================================================
// v3.14.0 (Onboarding O3, Bruchstelle 2) — Zähler löschen, auch samt Daten.
//
// Bis v3.13 lehnte der Server das Löschen ab, sobald Ablesungen, Verträge …
// am Zähler hingen („Bitte sie zuerst löschen oder umhängen“), und man musste
// jede einzeln entfernen. Jetzt fragt die Oberfläche vorher, was am Zähler
// hängt (GET …/dependents, O1), und entscheidet an den Zahlen, nie am
// Meldungstext: nichts dran → die gewohnte Rückfrage; Daten dran → der Dialog
// mit der Anzahl je Art und „Zähler samt Daten löschen“ (`with_data=1`, Snapshot
// davor); Unterzähler dran → gesperrt wie bisher, mit dem Weg (erst lösen).
// In der öffentlichen Demo bleibt der alte Weg (sie schreibt nichts).
//
// v3.14.0 — „Zähler samt Daten löschen“ nur für die Verwaltung (der Server sperrt
// den Weg für Mitglieder, adminOnly): Ein Mitglied sieht, was am Zähler hängt, und
// wer es kann; ohne Daten löscht es weiter. Verweist etwas anderes auf den Zähler
// (Wasservertrag mit Abzug, Gruppe, Wärmepumpe, Kaskade, Mietverhältnis), nennt der
// Dialog vorher jede Stelle mit ihrer Folge; der Server nimmt die Verweise mit
// (MeterService::references), auf beiden Wegen.
// =====================================================================
import { api } from '../api.js';
import { openModal, confirmModal, guardSubmit } from './modal.js';
import { toastOk, toastErr } from './toast.js';
import { t, tp } from '../lib/i18n.js';
import { escapeHtml } from '../lib/format.js';
import { rich } from '../lib/rich.js';
import { DEMO } from '../lib/demo-mode.js';
import { sessionRole } from '../lib/levels.js';
// v3.14.0 (O7, D7) — jeder Knopf mit Grafik (dieselbe wie im Einstieg: Behalten, Zähler samt Daten löschen)
import { icon } from '../lib/icons.js';
import { ACTION_ICONS } from '../lib/onboarding-map.js';

/** Reihenfolge der Arten im Dialog (Schlüssel wie GET …/dependents `counts`). */
export const DEPENDENT_KINDS = ['readings', 'deliveries', 'contracts', 'periods', 'bills', 'interval_series', 'ev_sessions', 'feed_in_payouts', 'sub_meters'];

/**
 * v3.14.0 — Verweise (GET …/dependents `references`, MeterService::references) → Katalogschlüssel ihrer Folge unter
 * `household.delete.ref.`; `last` (kein anderer Abzugszähler bzw. kein anderes Mitglied der Gruppe) hat einen eigenen Satz.
 */
export const REFERENCE_KEYS = {
  deduction: (r) => (r.last ? 'deductionLast' : 'deduction'),
  separate: () => 'separate',
  group: (r) => (r.last ? 'groupLast' : 'group'),
  heat_pump: () => 'heatPump',
  cascade: () => 'cascade',
  tenancy: () => 'tenancy',
};

/** Sätze „Wasservertrag X von Haus: Schmutzwasser danach …“ je Verweis (HTML, Namen maskiert). */
export function referenceLines(deps) {
  return (deps?.references || []).filter(r => REFERENCE_KEYS[r?.kind])
    .map(r => rich(`household.delete.ref.${REFERENCE_KEYS[r.kind](r)}`, {
      contract: r.contract || '', meter: r.meter || '', group: r.group || '', tenancy: r.tenancy || '',
    }));
}

/** Die Liste der Verweise im Dialog (leer ohne Verweise). */
function referencesHtml(deps) {
  const lines = referenceLines(deps);
  if (!lines.length) return '';
  return `<div data-role="mdel-refs"><p>${rich('household.delete.refsIntro')}</p>
      <ul class="infobox__liste onb-deps">${lines.map(l => `<li>${l}</li>`).join('')}</ul></div>`;
}

/** Was der Dialog zeigt: `plain` (nichts dran), `with_data` (Daten dran), `parent` (Unterzähler, gesperrt). */
export function deleteMode(deps) {
  if (!deps) return 'plain';
  if (!deps.deletable_with_data || (deps.counts?.sub_meters || 0) > 0) return 'parent';
  return deps.blocked || (deps.total || 0) > 0 ? 'with_data' : 'plain';
}

/** Zeilen „12 Ablesungen“, „1 Vertrag“ … (nur Arten mit Einträgen). */
export function dependentLines(deps) {
  return DEPENDENT_KINDS.filter(k => (deps?.counts?.[k] || 0) > 0)
    .map(k => tp(`household.delete.count.${k}`, deps.counts[k], { count: deps.counts[k] }));
}

/**
 * Löschen eines Zählers mit allem, was dazu gehört.
 * @param {{key: string}} utility
 * @param {{id: string, name?: string}} meter
 * @param {{onDone?: () => void}} [o]
 * @returns {Promise<boolean>} gelöscht?
 */
export async function deleteMeterFlow(utility, meter, { onDone = null } = {}) {
  const name = meter?.name || meter?.id || '';
  const deps = DEMO ? null : await api.meterDependents(utility.key, meter.id).catch(() => null);
  const mode = deleteMode(deps);
  const refs = referencesHtml(deps);
  if (mode === 'plain' && refs) {
    // v3.14.0 — nichts dran, aber andere verweisen auf ihn: die gewohnte Rückfrage mit den Folgen
    const ctrl = openModal({
      title: t('meters.deleteMeter.title'),
      role: 'alertdialog',
      describedBy: 'mdel-intro',
      body: `<p id="mdel-intro">${escapeHtml(t('meters.deleteMeter.message', { name }))}</p>${refs}`,
      footer: `<button type="button" class="btn btn--ghost" data-act="keep">${icon(ACTION_ICONS.keep, { size: 16 })}<span>${escapeHtml(t('household.delete.keep'))}</span></button>
        <button type="button" class="btn btn--danger" data-act="plain">${icon(ACTION_ICONS.deleteWithData, { size: 16 })}<span>${escapeHtml(t('meters.deleteMeter.confirm'))}</span></button>`,
      onMount({ modalEl, close }) {
        modalEl.querySelector('[data-act="keep"]')?.addEventListener('click', () => close(null));
        const go = modalEl.querySelector('[data-act="plain"]');
        go?.addEventListener('click', guardSubmit(go, async () => {
          try { await api.deleteMeter(utility.key, meter.id); close({ deleted: true }); } catch (e) { toastErr(e.message); }
        }));
      },
    });
    if (!await ctrl.closedPromise) return false;
    toastOk(t('meters.deleteMeter.done'));
    onDone?.();
    return true;
  }
  if (mode === 'plain') {
    const ok = await confirmModal({
      title: t('meters.deleteMeter.title'),
      message: t('meters.deleteMeter.message', { name }),
      confirmLabel: t('meters.deleteMeter.confirm'), danger: true,
    });
    if (!ok) return false;
    try { await api.deleteMeter(utility.key, meter.id); toastOk(t('meters.deleteMeter.done')); onDone?.(); return true; }
    catch (e) { toastErr(e.message); return false; }
  }
  const lines = dependentLines(deps);
  // v3.14.0 — samt Daten löschen nur die Verwaltung (der Server sperrt es für Mitglieder): ein Mitglied sieht, was dran
  // hängt, und wer es kann; schließen statt löschen
  const member = mode === 'with_data' && sessionRole() === 'member';
  const ctrl = openModal({
    title: t('meters.deleteMeter.title'),
    role: 'alertdialog',
    describedBy: 'mdel-intro',
    body: `<p id="mdel-intro">${rich(mode === 'parent' ? 'household.delete.parentIntro' : member ? 'household.delete.memberIntro' : 'household.delete.intro', { name })}</p>
      <ul class="infobox__liste onb-deps" data-role="mdel-counts">${lines.map(l => `<li>${escapeHtml(l)}</li>`).join('')}</ul>
      ${mode === 'parent' ? '' : refs}
      ${mode === 'parent'
        ? `<p class="infobox infobox--achtung" data-role="mdel-parent">${rich('household.delete.parentText')}</p>`
        : member ? `<p class="infobox infobox--info" data-role="mdel-admin-only">${rich('household.delete.memberText')}</p>`
        : `<p class="infobox infobox--info" data-role="mdel-backup">${rich('household.delete.backup')}</p>`}`,
    footer: mode === 'parent' || member
      ? `<button type="button" class="btn btn--primary" data-act="keep">${icon(ACTION_ICONS.close, { size: 16 })}<span>${escapeHtml(t('common.close'))}</span></button>`
      : `<button type="button" class="btn btn--ghost" data-act="keep">${icon(ACTION_ICONS.keep, { size: 16 })}<span>${escapeHtml(t('household.delete.keep'))}</span></button>
        <button type="button" class="btn btn--danger" data-act="with-data">${icon(ACTION_ICONS.deleteWithData, { size: 16 })}<span>${escapeHtml(t('household.delete.withData'))}</span></button>`,
    onMount({ modalEl, close }) {
      modalEl.querySelector('[data-act="keep"]')?.addEventListener('click', () => close(null));
      const go = modalEl.querySelector('[data-act="with-data"]');
      go?.addEventListener('click', guardSubmit(go, async () => {
        try {
          const r = await api.deleteMeterWithData(utility.key, meter.id);
          close(r || { deleted: true });
        } catch (e) { toastErr(e.message); }
      }));
    },
  });
  const res = await ctrl.closedPromise;
  if (!res) return false;
  toastOk(t('household.delete.done', { name, file: res.snapshot || '–' }));
  onDone?.();
  return true;
}
