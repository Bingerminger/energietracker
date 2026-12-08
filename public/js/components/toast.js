// =====================================================================
// Toast notifications. Stack in #toast-stack.
//
// v2.2.0 — Barrierefreiheit:
//   • Jeder Toast trägt eine eigene Live-Region-Rolle. Fehler melden sich
//     assertiv, Erfolg/Info höflich; vorher hing alles am `aria-live="polite"`
//     des Stacks, sodass Fehlermeldungen erst nach der laufenden Ausgabe kamen.
//   • Schließen-Knopf. Ein Toast verschwand nach 4–6 Sekunden unwiderruflich —
//     wer langsamer liest, verlor die Meldung (WCAG 2.2.1, Timing Adjustable).
//   • Zeigen auf einen Toast pausiert seinen Ablauf.
// =====================================================================
import { escapeHtml } from '../lib/format.js';
import { t } from '../lib/i18n.js';
import { icon } from '../lib/icons.js';

/**
 * @param {string} message
 * @param {'info'|'success'|'warning'|'error'} [variant]
 * @param {number} [timeoutMs]
 * @param {{label: string, onClick: () => unknown}|null} [action]  v2.12.0 — z. B. „Rückgängig"
 */
export function toast(message, variant = 'info', timeoutMs = 4000, action = null) {
  const stack = document.getElementById('toast-stack');
  if (!stack) return;

  const el = document.createElement('div');
  // v3.14.0 — `action.below`: der Knopf unter dem Text (lange Meldung mit Verweis, etwa nach dem Verlassen des Beispiels)
  el.className = `toast toast--${variant}${action?.below ? ' toast--below' : ''}`;
  // Fehler unterbrechen, alles andere reiht sich ein.
  el.setAttribute('role', variant === 'error' ? 'alert' : 'status');
  el.setAttribute('aria-live', variant === 'error' ? 'assertive' : 'polite');
  el.innerHTML = `
    <span class="toast__msg">${escapeHtml(message)}</span>
    ${action ? `<button type="button" class="btn btn--sm toast__action">${escapeHtml(action.label)}</button>` : ''}
    <button type="button" class="toast__close" aria-label="${escapeHtml(t('common.close'))}">
      ${icon('kreuz', { size: 16 })}
    </button>`;
  stack.appendChild(el);

  let timer = null;
  const dismiss = () => {
    if (timer) { clearTimeout(timer); timer = null; }
    el.style.transition = 'opacity 200ms';
    el.style.opacity = '0';
    setTimeout(() => { el.remove(); placeToastStack(); }, 220);
  };
  const arm = (ms) => { timer = setTimeout(dismiss, ms); };

  placeToastStack();

  el.querySelector('.toast__close').addEventListener('click', dismiss);
  el.querySelector('.toast__action')?.addEventListener('click', () => {
    dismiss();
    try { action.onClick(); } catch (e) { console.error(e); }
  }, { once: true });
  // Solange der Zeiger auf der Meldung liegt, läuft die Zeit nicht weiter.
  el.addEventListener('mouseenter', () => { if (timer) { clearTimeout(timer); timer = null; } });
  el.addEventListener('mouseleave', () => { if (!timer) arm(timeoutMs); });
  // Gleiches beim Tastaturfokus auf dem Schließen-Knopf.
  el.addEventListener('focusin', () => { if (timer) { clearTimeout(timer); timer = null; } });
  el.addEventListener('focusout', () => { if (!timer) arm(timeoutMs); });

  arm(timeoutMs);
  return dismiss;
}

export const toastOk    = (m) => toast(m, 'success');
export const toastErr   = (m) => toast(m, 'error', 6000);
export const toastWarn  = (m) => toast(m, 'warning');

/** v2.12.0 (Review UI-15, UI-22) — Erfolg mit „Rückgängig", 10 Sekunden lang. */
export const toastUndo  = (m, onUndo) => toast(m, 'success', 10000, { label: t('common.undo'), onClick: onUndo });

// v2.11.0 (Review UI-24) — Meldung über einen Neustart der App hinweg. Nach
// Demo-Daten, Backup-Import oder Wiederherstellung lädt die App komplett neu
// (Seitenleiste, Sprache, Zwischenspeicher); die Erfolgsmeldung kommt danach.
const FLASH_KEY = 'et-flash';

/**
 * @param {string} message
 * @param {'success'|'error'} [variant]
 * @param {{label: string, href: string}|null} [link]  v3.14.0 — Verweis als Knopf in der Meldung (nur Adressen der App, `#/…`)
 */
export function toastAfterReload(message, variant = 'success', link = null) {
  const go = link && /^#\//.test(String(link.href || '')) ? { label: String(link.label || ''), href: String(link.href) } : null;
  try { sessionStorage.setItem(FLASH_KEY, JSON.stringify({ message, variant, ...(go ? { link: go } : {}) })); } catch { /* ohne Speicher keine Meldung */ }
}

export function showPendingToast() {
  let item = null;
  try {
    item = JSON.parse(sessionStorage.getItem(FLASH_KEY) || 'null');
    sessionStorage.removeItem(FLASH_KEY);
  } catch { return; }
  if (!item?.message) return;
  const link = item.link && /^#\//.test(String(item.link.href || '')) && item.link.label
    ? { label: String(item.link.label), below: true, onClick: () => { location.hash = String(item.link.href); } } : null;
  toast(String(item.message), item.variant === 'error' ? 'error' : 'success', link ? 10000 : 6000, link);
}

// ── v3.14.0 — Meldungen über einem Dialog ─────────────────────────────
// Seit v2.6.0 steht der Stapel bei offenem Dialog oben (unten lag er über „Speichern“). Auf dem Handy ist ein Dialog
// ein Blatt bis fast an den oberen Rand, auf dem Mac liegt der Stapel rechts oben über dem breiten Dialog: Die Meldung
// deckte dann Titel und × zu (etwa der Assistent, der nach dem Verlassen des Beispielhaushalts aufgeht). Liegt der
// Stapel auf dem Kopf des obersten Dialogs, rückt er unter ihn. Gemessen, nicht geschätzt: Kopf und Blatt ändern ihre
// Lage mit dem Inhalt (Schritte des Assistenten) und beim Öffnen und Schließen.
let observedRoot = null;
let resize = null;
let sized = [];
let pending = false;

/** Den Stapel unter den Kopf des obersten Dialogs rücken, wenn er sonst darauf läge (sonst wie im CSS). */
export function placeToastStack() {
  const stack = document.getElementById('toast-stack');
  if (!stack) return;
  stack.style.removeProperty('top');
  watchModals(stack);
  const heads = document.querySelectorAll('.modal-backdrop .modal__head');
  const head = heads[heads.length - 1];
  if (!head || !stack.children.length) return;
  const h = head.getBoundingClientRect();
  const s = stack.getBoundingClientRect();
  if (s.top < h.bottom && h.top < s.bottom && s.left < h.right && h.left < s.right) stack.style.top = `${Math.ceil(h.bottom + 8)}px`;
}

/** Ein Bild später neu messen (mehrere Anlässe gebündelt). */
function later() {
  if (pending) return;
  pending = true;
  const run = () => { pending = false; placeToastStack(); };
  if (typeof requestAnimationFrame === 'function') requestAnimationFrame(run); else setTimeout(run, 16);
}

/**
 * Neu messen, wenn ein Dialog auf- oder zugeht (Kinder von #modal-root, Ende der Einblendung) oder, solange eine Meldung
 * steht, seine Größe ändert. Beobachtet werden nur neue Dialoge (ein erneutes observe() meldet sich sofort und liefe sonst
 * im Kreis).
 */
function watchModals(stack) {
  const root = document.getElementById('modal-root');
  if (root && observedRoot !== root && typeof MutationObserver === 'function') {
    observedRoot = root;
    new MutationObserver(later).observe(root, { childList: true });
    root.addEventListener('animationend', later, true);
  }
  if (typeof ResizeObserver !== 'function') return;
  const modals = stack.children.length ? [...document.querySelectorAll('.modal-backdrop .modal')] : [];
  if (modals.length === sized.length && modals.every((m, i) => m === sized[i])) return;
  resize ??= new ResizeObserver(later);
  resize.disconnect();
  sized = modals;
  for (const m of modals) resize.observe(m);
}
