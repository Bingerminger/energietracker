// =====================================================================
// Energietracker v3.15.0 — Foto an einen gespeicherten Stand hängen (#93)
//
// Ein Stand aus dem CSV-Import oder einer, der ohne Foto erfasst wurde, bekommt
// sein Foto nachträglich: in der Ablesetabelle der Verbrauchsart „Foto
// hinzufügen“. Gespeichert wird NUR das Foto (`PATCH …/readings/{id}` mit
// `{attachment_id}`); Notiz, „geschätzt“ und Herkunft bleiben, wie sie sind.
//
// Ist ein Dienst der Texterkennung eingetragen, liest er das Foto wie beim
// Erfassen und prüft den gespeicherten Stand gegen. Er ändert ihn nie: Weicht
// der erkannte Wert ab, führt „Speichern und Stand bearbeiten“ in den
// bekannten Dialog mit allen Rückfragen. Das Foto wird wie beim Erfassen im
// Browser verkleinert (lib/photo.js, ohne EXIF und GPS). Abbrechen nach dem
// Hochladen lässt einen Beleg ohne Stand zurück; den räumt der Server nach
// 24 Stunden weg (AttachmentService::sweep), wie auf der Seite „Zählerstände“.
// =====================================================================

import { api } from '../api.js';
import { t } from '../lib/i18n.js';
import { fmt, escapeHtml } from '../lib/format.js';
import { icon } from '../lib/icons.js';
import { shrinkPhoto } from '../lib/photo.js';
import { openModal, guardSubmit } from './modal.js';
import { toastOk, toastErr } from './toast.js';

/**
 * Gegenprobe: passt der erkannte Wert zum gespeicherten Stand? Weniger als 1 Einheit Abstand (die Erkennung liest
 * die roten Nachkommastellen oft nicht oder rundet sie). Ohne erkannten Wert: null.
 * @returns {boolean|null}
 */
export function ocrMatches(recognized, counter) {
  if (recognized == null || counter == null) return null;
  const a = Number(recognized), b = Number(counter);
  if (!Number.isFinite(a) || !Number.isFinite(b)) return null;
  return Math.abs(a - b) < 1;
}

/** Was das Speichern schickt: nur das Foto. Notiz, „geschätzt“ und Herkunft bleiben unberührt. */
export const photoPatch = (attachmentId) => ({ attachment_id: attachmentId });

// Zahl mit so vielen Nachkommastellen, wie sie hat (höchstens drei): 12.345,6 statt 12.345,600
function shown(v) {
  const s = String(Math.round(Number(v) * 1000) / 1000);
  const i = s.indexOf('.');
  return fmt.num(Number(v), i < 0 ? 0 : Math.min(3, s.length - i - 1));
}

/**
 * Dialog „Foto hinzufügen“.
 * @param {object} o
 * @param {object} o.u          Verbrauchsart (key, unit, label)
 * @param {object} o.reading    gespeicherter Stand ohne Foto
 * @param {boolean} o.ocrOn     Dienst der Texterkennung eingetragen
 * @param {() => void} [o.onSaved]        nach dem Speichern (Liste neu)
 * @param {(reading: object) => void} [o.onEdit]  „Speichern und Stand bearbeiten“: nach dem Speichern
 * @param {(file: Blob) => Promise<Blob>} [o.shrink]  Verkleinern (Tests ohne Canvas)
 * @returns {{close: Function, closedPromise: Promise, modalEl: HTMLElement}}
 */
export function openReadingPhotoDialog({ u, reading, ocrOn = false, onSaved = null, onEdit = null, shrink = shrinkPhoto }) {
  const unit = u.unit || '';
  const stored = `${shown(reading.counter)} ${unit}`.trim();
  const body = `
    <p data-role="photo-reading">${escapeHtml(t('utility.photo.storedReading', { counter: stored, date: fmt.date(reading.date) }))}</p>
    <p class="muted small">${escapeHtml(t('utility.photo.keeps'))}</p>
    <label class="btn btn--ghost reading-card__photo-btn">
      ${icon('kamera')} ${escapeHtml(t('utility.photo.choose'))}
      <input type="file" accept="image/*" data-role="photo-file" class="sr-only" />
    </label>
    <div data-role="photo-preview" hidden>
      <img class="photo-lightbox" data-role="photo-img" alt="${escapeHtml(t('readingsEntry.photo.alt'))} ${escapeHtml(fmt.date(reading.date))}" />
    </div>
    <p class="small" data-role="photo-check" aria-live="polite"></p>
    <p data-role="photo-mismatch" hidden>
      <button type="button" class="btn btn--ghost btn--sm" data-act="save-edit">${escapeHtml(t('utility.photo.saveAndEdit'))}</button>
    </p>`;
  const footer = `
    <button type="button" class="btn btn--ghost" data-act="cancel">${t('common.cancel')}</button>
    <button type="button" class="btn btn--primary" data-act="save" disabled>${escapeHtml(t('utility.photo.save'))}</button>`;

  /** @type {{blob: Blob, url: string|null, attachment_id: string|null, upload: Promise|null}|null} */
  let photo = null;
  const revoke = (p) => { if (p?.url) { try { URL.revokeObjectURL(p.url); } catch { /* egal */ } } };
  // Ein Hochladen je Foto: Speichern wartet auf das der Gegenprobe, statt ein zweites zu starten; misslingt es,
  // versucht Speichern es neu
  const upload = (p) => (p.upload ??= api.uploadAttachment(p.blob, 'reading_photo')
    .then(r => { p.attachment_id = r?.id ?? null; return p.attachment_id; })
    .catch(e => { p.upload = null; throw e; }));

  const m = openModal({
    title: `${t('utility.photo.add')} · ${fmt.date(reading.date)}`,
    size: 'md',
    body, footer,
    onMount({ modalEl, close }) {
      // Lektion 8 — Abbrechen und Speichern zuerst binden
      modalEl.querySelector('[data-act="cancel"]').addEventListener('click', () => close(null));
      const saveBtn = modalEl.querySelector('[data-act="save"]');
      const editBtn = modalEl.querySelector('[data-act="save-edit"]');
      const fileEl = modalEl.querySelector('[data-role="photo-file"]');
      const previewEl = modalEl.querySelector('[data-role="photo-preview"]');
      const imgEl = modalEl.querySelector('[data-role="photo-img"]');
      const checkEl = modalEl.querySelector('[data-role="photo-check"]');
      const mismatchEl = modalEl.querySelector('[data-role="photo-mismatch"]');

      const save = async () => {
        const p = photo;
        if (!p) return null;
        if (!p.attachment_id) {
          // ohne Texterkennung lädt erst Speichern hoch; misslingt es, sagt die Zeile das (nicht weiter „wird hochgeladen …“)
          const own = !p.upload;
          if (own) checkEl.textContent = t('readingsEntry.photo.uploading');
          try { await upload(p); }
          catch (e) { if (photo === p) checkEl.textContent = t('utility.photo.failed'); throw e; }
          if (own && photo === p) checkEl.textContent = '';
        }
        if (!p.attachment_id) { checkEl.textContent = t('utility.photo.failed'); throw new Error(t('utility.photo.failed')); }
        const fresh = await api.updateReading(u.key, reading.id, photoPatch(p.attachment_id));
        toastOk(t('utility.photo.saved'));
        close(true);
        return fresh;
      };
      saveBtn.addEventListener('click', guardSubmit(saveBtn, async () => {
        try { if (await save()) onSaved?.(); } catch (e) { toastErr(e.message); }
      }));
      editBtn?.addEventListener('click', guardSubmit(editBtn, async () => {
        try {
          const fresh = await save();
          if (!fresh) return;
          onSaved?.();
          onEdit?.(fresh);
        } catch (e) { toastErr(e.message); }
      }));

      fileEl?.addEventListener('change', async () => {
        const file = fileEl.files?.[0];
        if (!file) return;
        let blob;
        try { blob = await shrink(file); }
        catch { toastErr(t('readingsEntry.photo.unreadable')); fileEl.value = ''; return; }
        revoke(photo);
        let url = null;
        try { url = URL.createObjectURL(blob); } catch { /* ohne Vorschau speichern geht trotzdem */ }
        const p = { blob, url, attachment_id: null, upload: null };
        photo = p;
        if (url) { imgEl.src = url; previewEl.hidden = false; }
        saveBtn.disabled = false;
        checkEl.textContent = '';
        mismatchEl.hidden = true;
        if (!ocrOn) return;
        // Gegenprobe wie beim Erfassen: hochladen, lesen lassen, mit dem gespeicherten Stand vergleichen. Misslingt das
        // Hochladen, sagt die Zeile das (keine Meldung der Texterkennung); Speichern versucht es neu.
        checkEl.textContent = t('readingsEntry.photo.uploading');
        try { await upload(p); }
        catch { if (photo === p) checkEl.textContent = t('utility.photo.failed'); return; }
        if (photo !== p) return;
        if (!p.attachment_id) { checkEl.textContent = t('utility.photo.failed'); return; }
        try {
          checkEl.textContent = t('readingsEntry.ocr.reading');
          const res = await api.ocrReading(p.attachment_id);
          if (photo !== p) return;
          const ok = ocrMatches(res?.value, reading.counter);
          if (ok === null) { checkEl.textContent = t('utility.photo.ocrNone'); return; }
          const found = `${shown(res.value)} ${unit}`.trim();
          checkEl.textContent = ok ? t('utility.photo.ocrMatch', { value: found })
            : t('utility.photo.ocrMismatch', { value: found, counter: stored });
          mismatchEl.hidden = ok || typeof onEdit !== 'function';
        } catch (e) {
          if (photo !== p) return;
          checkEl.textContent = t('readingsEntry.ocr.failed', { reason: e.message || '' });
        }
      });
    },
  });
  m.closedPromise?.then(() => revoke(photo));
  return m;
}
