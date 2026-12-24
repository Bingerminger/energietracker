// =====================================================================
// v3.4.0 (F1024) — Hinweis abhaken: kleiner Dialog mit Datum (rückdatierbar),
// Notiz und Beleg; bei der Kündigung das Kästchen „gekündigt, verlängert sich
// nicht". Danach ein Hinweis mit „Rückgängig" (bestehendes Muster). Wer es
// war, trägt der Server ein (Person der Anmeldung).
// =====================================================================

import { api } from '../api.js';
import { openModal, guardSubmit } from './modal.js';
import { toastUndo, toastOk, toastErr } from './toast.js';
import { showFieldError } from '../lib/form.js';
import { t } from '../lib/i18n.js';
import { escapeHtml as esc, todayIso, fmt } from '../lib/format.js';
import { offerThanks, doneInTime } from '../lib/thanks.js';   // v3.10.0 — Danke sagen

/**
 * Dialog öffnen. `submit(values)` speichert ({done_on, note, attachment_id,
 * cancelled}) und liefert die Antwort des Servers.
 *
 * @returns {Promise<object|null>} Antwort von `submit`, null bei Abbruch
 */
export function openDoneDialog({ title, cancelOption = false, hint = '', note = '', submit }) {
  return new Promise(resolve => {
    const today = todayIso();
    const ctrl = openModal({
      title: t('activity.dialog.title'),
      body: `
        <p class="done-dialog__what"><strong>${esc(title)}</strong></p>
        ${hint ? `<p class="muted small" data-role="done-hint">${esc(hint)}</p>` : ''}
        <div class="fgrid">
          <div class="field field--s">
            <label for="dd-date">${esc(t('activity.dialog.date'))}</label>
            <input class="input" type="date" id="dd-date" value="${today}" max="${today}" aria-describedby="dd-date-msg">
            <div class="field-error" id="dd-date-msg" role="alert" hidden></div>
          </div>
          <div class="field field--l">
            <label for="dd-note">${esc(t('activity.dialog.note'))}</label>
            <input class="input" type="text" id="dd-note" maxlength="500" autocomplete="off" value="${esc(note)}">
          </div>
          <div class="field field--full">
            <label for="dd-file">${esc(t('activity.dialog.attachment'))}</label>
            <input class="input" type="file" id="dd-file" accept="image/*,application/pdf">
          </div>
          ${cancelOption ? `<div class="field field--full"><label class="check"><input type="checkbox" id="dd-cancelled"> ${esc(t('activity.dialog.cancelled'))}</label></div>` : ''}
        </div>`,
      footer: `
        <button type="button" class="btn btn--ghost" data-act="cancel">${esc(t('common.cancel'))}</button>
        <button type="button" class="btn btn--primary" data-act="save">${esc(t('activity.dialog.save'))}</button>`,
      onMount: ({ bodyEl, modalEl, close }) => {
        // Abbrechen zuerst binden (Lektion 8)
        modalEl.querySelector('[data-act="cancel"]')?.addEventListener('click', () => close(null));
        const save = modalEl.querySelector('[data-act="save"]');
        save?.addEventListener('click', guardSubmit(save, async () => {
          const dateEl = bodyEl.querySelector('#dd-date');
          const msg = bodyEl.querySelector('#dd-date-msg');
          showFieldError(dateEl, msg, null);
          const date = dateEl?.value || '';
          if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || date > today) {
            showFieldError(dateEl, msg, t('activity.dialog.dateInvalid'));
            return;
          }
          try {
            const file = bodyEl.querySelector('#dd-file')?.files?.[0];
            const attachmentId = file ? ((await api.uploadAttachment(file, 'other', file.name))?.id ?? null) : null;
            const res = await submit({
              done_on: date,
              note: bodyEl.querySelector('#dd-note')?.value.trim() || '',
              attachment_id: attachmentId,
              cancelled: !!bodyEl.querySelector('#dd-cancelled')?.checked,
            });
            close(true);
            resolve(res ?? {});
          } catch (e) {
            toastErr(t('activity.toast.error', { msg: e.message || e }));
          }
        }));
      },
    });
    ctrl.closedPromise.then(v => { if (v !== true) resolve(null); });
  });
}

/**
 * Ein Agenda-Ereignis abhaken (POST /api/agenda/done). `onChange` läuft nach
 * dem Abhaken und nach „Rückgängig".
 *
 * v3.10.0 — `thanksAfter`: vor dem Fälligkeitstag erledigt, dann darf hinter diesem
 * Element der Danke-Hinweis erscheinen (lib/thanks.js).
 *
 * @returns {Promise<object|null>} Antwort des Servers, null bei Abbruch
 */
export async function markEventDone(ev, { title, onChange, thanksAfter = null, hint = '', note = '' } = {}) {
  const label = title || ev.title || '';
  let doneOn = null;
  const res = await openDoneDialog({
    title: label,
    cancelOption: ev.kind === 'cancel_by',
    // v3.5.0 (F1029) — abhaken heißt hier: Die Rechnung kam, wird aber nicht erfasst
    // v3.11.0 (F1036) — „Als verschickt markieren“ (Brief): Hinweis und Notiz vorbelegt
    hint: ev.kind === 'bill_expected' ? t('activity.dialog.billWithout') : hint,
    note,
    submit: (v) => {
      doneOn = v.done_on;
      return api.agendaDone({ uid: ev.uid, occurrence: ev.occurrence, done_on: v.done_on, note: v.note,
        attachment_id: v.attachment_id, cancelled: v.cancelled });
    },
  });
  if (!res) return null;
  onChange?.();
  if (thanksAfter && doneInTime(ev.date, doneOn)) offerThanks(thanksAfter, 'deadline', { where: 'after' });
  if (res.activity_id) {
    toastUndo(t('activity.toast.done', { title: label }), async () => {
      try {
        await api.undoActivity(res.activity_id);
        toastOk(t('activity.toast.undone', { title: label }));
        onChange?.();
      } catch (e) { toastErr(t('activity.toast.error', { msg: e.message || e })); }
    });
  }
  return res;
}

/**
 * v3.15.0 (C1) — „Preis bleibt gleich“ beim neuen Jahr ohne neuen Preis (Art `new_year_price`): abhaken über
 * POST /api/agenda/done ohne Dialog (der Verlauf nennt den Grund „Preis bleibt gleich“), „Rückgängig“ im Hinweis holt den
 * Hinweis zurück. Eine Stelle für „Zu tun“ und die Vertragskarte.
 * @param {{event: {uid: string, occurrence: string, title?: string, ref?: {year?: number}}, onChange?: Function}} o
 * @returns {Promise<boolean>} true, wenn abgehakt
 */
export async function keepNewYearPrice({ event, onChange = () => {} }) {
  let res;
  try {
    res = await api.agendaDone({ uid: event.uid, occurrence: event.occurrence });
  } catch (e) { toastErr(e.message); return false; }
  toastUndo(t('dashboard.todo.newYearPriceKept', { year: event.ref?.year ?? '' }), async () => {
    try {
      if (res?.activity_id) await api.undoActivity(res.activity_id);
      toastOk(t('activity.toast.undone', { title: event.title || '' }));
      await onChange();
    } catch (e) { toastErr(e.message); }
  });
  await onChange();
  return true;
}

/**
 * v3.15.0 (st27, E102, L-ST27-1 F5/F10) — Sätze zu einer Steueränderung zum 01.01. (`tax_change` des Servers, Länderkern):
 * die Richtung mit dem Unterschied in ct/kWh netto und mit Umsatzsteuer (nur zur Anzeige, gerechnet hat der Server), bei
 * einer Senkung mit Pflicht zur Weitergabe der Satz „eine Ausnahme für Preisgarantien sieht das Gesetz nicht vor“ und dass
 * oft kein Brief kommt; steigt die Steuer und gilt eine Preisgarantie, entscheidet der Vertrag. Eine Stelle für „Zu tun“ und
 * die Vertragskarte. Eine Steuer, deren Text der Katalog nicht kennt, bekommt keine Sätze.
 * v3.15.0 (st27, L-ST27-2 F12) — `notAdvice`: unter dem Satz zu § 118 Abs. 55 EnWG „Hinweis, keine Rechtsberatung.“
 * (`rights.notAdvice`), an der Vertragskarte; in der Zeile von „Zu tun“ nicht.
 * @param {object|null|undefined} tc  `tax_change`
 * @param {string|null} [guaranteeUntil]  Preisgarantie über den Tag der Änderung (`guarantee_until`)
 * @param {{notAdvice?: boolean}} [o]
 * @returns {string[]}
 */
export function newYearTaxLines(tc, guaranteeUntil = null, { notAdvice = false } = {}) {
  if (!tc || tc.tax !== 'electricity_tax') return [];
  const down = tc.direction === 'down';
  const p = { date: fmt.date(tc.on), net: fmt.num(tc.ct_per_kwh_net, 2), gross: fmt.num(tc.ct_per_kwh_gross, 2), year: String(tc.on || '').slice(0, 4) };
  const lines = [t(down ? 'dashboard.todo.taxChange.electricityDown' : 'dashboard.todo.taxChange.electricityUp', p)];
  if (down && tc.pass_on) lines.push(t('dashboard.todo.taxChange.passOn', p), t('dashboard.todo.taxChange.noLetter'), ...(notAdvice ? [t('rights.notAdvice')] : []));
  else if (!down && guaranteeUntil) lines.push(t('dashboard.todo.taxChange.contractDecides'));
  return lines;
}
