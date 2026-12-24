// =====================================================================
// v3.14.0 (#69, E11) — Nachholverbrauch: stehende Stände aus Home Assistant entfernen.
//
// Fällt ein Sensor aus, schickt Home Assistant weiter den letzten Stand. Zählt der
// Zähler wieder, trägt der erste neue Stand den Verbrauch der ganzen Lücke. Der Server
// findet die Lücken (GET …/meters/{id}/standing-readings, StandingReadingService); hier
// eine Quelle für den Knopf am Hinweis unter „Zu tun“ (Art `reading_catchup`) und bei
// den Ablesungen des Zählers:
//   1. die Liste der Stände, die gelöscht würden (Tag, Stand), mit Bestätigung;
//   2. POST …/standing-readings/remove {changed_on, ids}, danach „Rückgängig“ über den
//      Eintrag im Verlauf.
// Die App korrigiert nie selbst.
// =====================================================================
import { api } from '../api.js';
import { t, tp } from './i18n.js';
import { fmt, escapeHtml } from './format.js';
import { toastErr, toastOk, toastUndo } from '../components/toast.js';
import { openModal } from '../components/modal.js';

/** Bei den Ablesungen höchstens so viele Lücken einzeln (die neuesten), der Rest als Zahl. */
export const NOTE_MAX = 5;

/**
 * Die Stände einer Lücke, die gelöscht würden: Tag und Stand, v3.15.0 (#113) dazu Notiz und „Geprüft“ (`is_verified`),
 * damit die Liste zeigt, was entfernt wird. Was die Person bearbeitet hat, steht nicht darin (Server).
 */
export function standingListHtml(gap, unit) {
  const rows = (gap?.readings || []).map(r => `<tr data-reading-id="${escapeHtml(String(r.id))}">
      <td>${escapeHtml(fmt.date(r.date))}</td><td class="num">${escapeHtml(`${fmt.num(Number(r.counter), 1)} ${unit || ''}`.trim())}</td>
      <td data-role="standing-note">${escapeHtml(typeof r.note === 'string' ? r.note : '')}</td>
      <td data-role="standing-verified">${escapeHtml(t(r.is_verified === true ? 'common.yes' : 'common.no'))}</td></tr>`).join('');
  return `<div class="table-wrap"><table class="table" data-role="standing-list">
    <thead><tr><th scope="col">${escapeHtml(t('utility.readingsTable.colDate'))}</th>
      <th scope="col" class="num">${escapeHtml(t('utility.readingsTable.colCounter'))}</th>
      <th scope="col">${escapeHtml(t('utility.readingsTable.colNote'))}</th>
      <th scope="col">${escapeHtml(t('utility.readingsTable.verified'))}</th></tr></thead>
    <tbody>${rows}</tbody></table></div>`;
}

/**
 * Dialog vor dem Löschen: was gelöscht wird und was danach geschieht.
 * @returns {Promise<boolean>} bestätigt
 */
export function standingDialog({ gap, unit }) {
  return new Promise(resolve => {
    let done = false;
    const finish = (v) => { if (!done) { done = true; resolve(v); } };
    const n = (gap?.readings || []).length;
    const ctrl = openModal({
      title: t('standing.dialog.title'),
      body: `<p class="small" data-role="standing-text">${escapeHtml(tp('standing.dialog.text', n, { date: fmt.date(gap.changed_on), resumed: fmt.date(gap.resumed_on) }))}</p>
        ${standingListHtml(gap, unit)}
        <p class="muted small" data-role="standing-kept">${escapeHtml(t('standing.dialog.kept'))}</p>`,
      footer: `<button type="button" class="btn btn--ghost" data-act="cancel">${escapeHtml(t('common.cancel'))}</button>
        <button type="button" class="btn btn--danger" data-act="ok">${escapeHtml(t('standing.dialog.ok'))}</button>`,
      onMount({ modalEl, close }) {
        modalEl.querySelector('[data-act="cancel"]').addEventListener('click', () => { close(null); finish(false); });
        modalEl.querySelector('[data-act="ok"]').addEventListener('click', () => { finish(true); close(true); });
      },
    });
    ctrl?.closedPromise?.then(() => finish(false));
  });
}

/**
 * „Stehende Stände entfernen“ für die Lücke ab `changedOn`: frische Liste vom Server, Dialog, Löschen,
 * dann „Rückgängig“ (der Eintrag im Verlauf holt die Stände zurück).
 * @returns {Promise<boolean>} gelöscht
 */
export async function removeStanding({ utility, meterId, changedOn, onChange = () => {} }) {
  let data;
  try {
    data = await api.standingReadings(utility, meterId);
  } catch (e) { toastErr(e.message); return false; }
  const gap = (data?.gaps || []).find(g => g.changed_on === changedOn);
  if (!gap) {
    toastErr(t('errors.reading.standingNotFound', { date: fmt.date(changedOn) }));
    await onChange();
    return false;
  }
  if (!await standingDialog({ gap, unit: data.unit })) return false;
  let res;
  try {
    res = await api.removeStandingReadings(utility, meterId, { changed_on: gap.changed_on, ids: gap.readings.map(r => r.id) });
  } catch (e) { toastErr(e.message); return false; }
  toastUndo(tp('standing.toast.removed', Number(res?.removed) || gap.readings.length), async () => {
    try {
      if (res?.activity_id) await api.undoActivity(res.activity_id);
      toastOk(t('readingCheck.toast.undone'));
      await onChange();
      window.dispatchEvent(new CustomEvent('et:badges-refresh'));
    } catch (e) { toastErr(e.message); }
  });
  await onChange();
  window.dispatchEvent(new CustomEvent('et:badges-refresh'));
  return true;
}

/**
 * Hinweis über der Liste der Ablesungen: die offenen Lücken (nicht abgehakt), neueste zuerst, je mit Knopf.
 * Leer ohne offene Lücke.
 */
export function standingNoteHtml(data) {
  const open = (data?.gaps || []).filter(g => !g.dismissed).sort((a, b) => b.changed_on.localeCompare(a.changed_on));
  if (!open.length) return '';
  const shown = open.slice(0, NOTE_MAX);
  const items = shown.map(g => `<li data-gap="${escapeHtml(g.changed_on)}">
      <span>${escapeHtml(tp('standing.note', (g.readings || []).length, { date: fmt.date(g.changed_on), until: fmt.date(g.last_standing), resumed: fmt.date(g.resumed_on) }))}</span>
      <button type="button" class="btn btn--sm" data-standing-remove="${escapeHtml(g.changed_on)}">${escapeHtml(t('standing.remove'))}</button></li>`).join('');
  const more = open.length - shown.length;
  return `<div class="infobox infobox--info standing-note" data-role="standing-note">
      <ul class="small standing-note__list">${items}</ul>
      ${more > 0 ? `<p class="muted small" data-role="standing-more">${escapeHtml(tp('standing.more', more))}</p>` : ''}
    </div>`;
}

/** Den Platz über der Liste der Ablesungen füllen und die Knöpfe binden (leer, wenn der Server nichts meldet). */
export async function fillStandingSlot(el, { utility, meterId, onChange = () => {} }) {
  if (!el) return;
  let data;
  try {
    data = await api.standingReadings(utility, meterId);
  } catch { return; }
  if (!el.isConnected) return;
  el.innerHTML = standingNoteHtml(data);
  el.querySelectorAll('[data-standing-remove]').forEach(btn => btn.addEventListener('click', async () => {
    btn.disabled = true;
    if (!await removeStanding({ utility, meterId, changedOn: btn.dataset.standingRemove, onChange })) btn.disabled = false;
  }));
}

// ── v3.15.0 (B-13) — Schalter am Zähler „Hinweis bei stehendem Stand“ ─────────────────
// Feld `stale_alert` (fehlt = Vorgabe der Rolle). Die Vorgabe wie Utilities::staleAlertDefault auf dem Server, aus
// /api/utilities: `stale_alert` false schaltet die ganze Art ab (Einspeisung), `stale_alert_off_roles` die Rollen, die
// zu Recht stehen (Wallbox, Garten, Speicher laden und entladen).

/** Vorgabe für eine Rolle (null = Art ohne Rollen). */
export function staleAlertDefault(u, role) {
  if (u?.stale_alert === false) return false;
  return !(Array.isArray(u?.stale_alert_off_roles) ? u.stale_alert_off_roles : []).includes(role ?? null);
}

/** Wie der Schalter im Dialog steht: der Wert am Zähler, sonst die Vorgabe der Rolle. */
export function staleAlertChecked(u, meter, role) {
  return typeof meter?.stale_alert === 'boolean' ? meter.stale_alert : staleAlertDefault(u, role);
}

/**
 * Der Schalter folgt der gewählten Rolle, solange niemand ihn angefasst hat und am Zähler kein eigener Wert steht
 * (sonst hielte der Dialog beim Wechsel Haushalt → Wallbox die Vorgabe der alten Rolle fest).
 */
export function wireStaleAlert(form, u, meter) {
  const box = form?.querySelector('[name="stale_alert"]');
  if (!box) return;
  box.addEventListener('change', () => { box.dataset.touched = '1'; });
  const role = form.querySelector('[name="role"]');
  role?.addEventListener('change', () => {
    if (box.dataset.touched !== '1') box.checked = staleAlertChecked(u, meter, role.value);
  });
}

/**
 * Was der Dialog schickt: nichts, solange der Schalter unberührt ist; sonst `null` (zurück zur Vorgabe), wenn er auf
 * der Vorgabe der gewählten Rolle steht, und die Abweichung als Wahrheitswert.
 */
export function staleAlertPayload(u, role, box) {
  if (!box || box.dataset.touched !== '1') return {};
  return { stale_alert: box.checked === staleAlertDefault(u, role) ? null : box.checked };
}
