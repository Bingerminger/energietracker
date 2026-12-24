// =====================================================================
// v3.15.0 (W2b, E68) — die eine Fortschrittsanzeige der App (bisher `load-progress` in views/flexibility.js und in der
// Karte zum dynamischen Tarif).
//
//   Teilbare Arbeit (Monat für Monat): start({ total }), step(erledigt, text) → Balken mit echtem Stand
//   Nicht teilbar (eine lange Anfrage): start({ text, onCancel }) → laufender Balken ohne Prozentwert, „Abbrechen“
//
// Es steht nie ein erfundener Wert da: Ohne `total` hat <progress> kein `value`.
// =====================================================================
import { escapeHtml as esc } from '../lib/format.js';
import { t } from '../lib/i18n.js';

/**
 * @param {string} role  data-role der Anzeige (der Text trägt `<role>-text`, „Abbrechen“ `<role>-cancel`)
 * @param {{cancel?: boolean}} [o]
 */
export function progressHtml(role, { cancel = false } = {}) {
  return `<div class="load-progress" data-role="${esc(role)}" role="status" aria-live="polite" hidden>
      <progress></progress> <span class="muted small" data-role="${esc(role)}-text"></span>
      ${cancel ? `<button type="button" class="btn btn--ghost btn--sm" data-role="${esc(role)}-cancel">${esc(t('common.cancel'))}</button>` : ''}
    </div>`;
}

/**
 * Die Anzeige `role` unter `root` bedienen.
 * @returns {{start: (o?: {total?: number, text?: string, onCancel?: () => void}) => void, step: (done: number, text?: string) => void,
 *            say: (text: string) => void, stop: () => void}}
 */
export function progressOf(root, role) {
  const box = root.querySelector(`[data-role="${role}"]`);
  const bar = box.querySelector('progress');
  const label = box.querySelector(`[data-role="${role}-text"]`);
  const button = box.querySelector(`[data-role="${role}-cancel"]`);
  const say = (text) => { label.textContent = text; };
  return {
    start({ total = 0, text = '', onCancel = null } = {}) {
      if (total > 0) { bar.max = total; bar.value = 0; } else { bar.removeAttribute('value'); bar.removeAttribute('max'); }
      say(text);
      if (button) { button.hidden = !onCancel; button.onclick = onCancel; }
      box.hidden = false;
    },
    step(done, text = null) { bar.value = done; if (text != null) say(text); },
    say,
    stop() { box.hidden = true; say(''); if (button) button.onclick = null; },
  };
}
