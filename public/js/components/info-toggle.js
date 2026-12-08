// =====================================================================
// v3.14.0 (Onboarding O7, D6) — Erklärung hinter ⓘ, aufklappbar am Ort.
//
// Leitregel der Prozesslandkarte: sichtbar steht nur, was zur Handlung führt (Frage, je Antwort ein Satz Auswirkung);
// Erklärungen klappen am Ort auf. Anders als info()/infoNote() (components/info.js: eine Blase über der Seite) öffnet
// sich hier ein Bereich direkt darunter, und er bleibt im Dokument, auch zugeklappt (`hidden`): Kein Inhalt geht
// verloren, Bildschirmleser und die Suche im Dokument finden ihn.
//
//   infoToggle(id, term, html, { label, role }) → { button, body }
//     id     feste ID des Bereichs (gleich über Neuzeichnen hinweg: offen bleibt offen)
//     term   wofür die Erklärung ist; ohne `label` heißt der Knopf „Erklärung: {term}“ (nur die Grafik ist sichtbar)
//     label  sichtbarer Text neben der Grafik (etwa „Später: KI fragen (experimentell)“)
//     role   data-role des Bereichs
// Bedienung: Klick, Enter oder Leertaste am Knopf (aria-expanded, aria-controls); Escape am Knopf oder im offenen
// Bereich klappt zu und gibt den Fokus an den Knopf (ohne den Dialog darunter zu schließen). Liegt der Fokus woanders
// (auch in Safari nach einem Mausklick auf ⓘ, Safari fokussiert Knöpfe dabei nicht), gilt Escape dem Dialog wie überall
// (Regel „Escape schließt den obersten Dialog“, tests/a11y.test.mjs); die Erklärung ist kein eigenes Fenster.
// Ein Handler für alle Knöpfe (delegiert am Dokument): Der Assistent zeichnet bei jeder Antwort neu.
// Genutzt im Einrichtungsassistenten, in der Liste „Erste Schritte“ und in den Dialogen „Neu anfangen“ und
// „Beispielhaushalt verlassen“.
// =====================================================================
import { t } from '../lib/i18n.js';
import { escapeHtml as esc } from '../lib/format.js';
import { icon } from '../lib/icons.js';

/** Offene Bereiche dieser Seite (nach ID), damit ein Neuzeichnen sie nicht zuklappt. */
const opened = new Set();
let installed = false;

/** Auf- oder zuklappen. */
export function setInfoOpen(btn, on) {
  const body = btn ? document.getElementById(btn.getAttribute('aria-controls') || '') : null;
  if (!btn || !body) return;
  btn.setAttribute('aria-expanded', on ? 'true' : 'false');
  body.hidden = !on;
  if (on) opened.add(body.id); else opened.delete(body.id);
}

function install() {
  if (installed || typeof document === 'undefined') return;
  installed = true;
  document.addEventListener('click', (e) => {
    const btn = e.target?.closest?.('[data-info-toggle]');
    if (!btn) return;
    e.preventDefault();
    setInfoOpen(btn, btn.getAttribute('aria-expanded') !== 'true');
  });
  // Escape in der Erfassungsphase: nur die Erklärung, nicht der Dialog darunter (modal.js hört am Dokument)
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const box = e.target?.closest?.('.info-toggle__body:not([hidden])');
    const btn = box ? document.querySelector(`[data-info-toggle][aria-controls="${box.id}"]`)
      : e.target?.closest?.('[data-info-toggle][aria-expanded="true"]');
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    setInfoOpen(btn, false);
    btn.focus();
  }, true);
}

/**
 * Knopf und Bereich einer Erklärung.
 * @param {string} id
 * @param {string} term
 * @param {string} html  fertiges HTML der Erklärung
 * @param {{label?: string, role?: string}} [o]
 * @returns {{button: string, body: string}}
 */
export function infoToggle(id, term, html, { label = '', role = '' } = {}) {
  install();
  const open = opened.has(id);
  const button = label
    ? `<button type="button" class="info-toggle info-toggle--label" data-info-toggle aria-expanded="${open}" aria-controls="${esc(id)}">${icon('info', { size: 16 })}<span>${esc(label)}</span></button>`
    : `<button type="button" class="info-toggle" data-info-toggle aria-expanded="${open}" aria-controls="${esc(id)}" aria-label="${esc(t('help.explain', { term }))}">${icon('info', { size: 16 })}</button>`;
  // einheitlich mit den übrigen Hinweisen: eine Infobox (Ton „info“), die am Ort aufklappt
  const body = `<div class="info-toggle__body infobox infobox--info small" id="${esc(id)}"${role ? ` data-role="${esc(role)}"` : ''}${open ? '' : ' hidden'}>${html}</div>`;
  return { button, body };
}
