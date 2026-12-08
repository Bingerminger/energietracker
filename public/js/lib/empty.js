// =====================================================================
// v3.9.0 (Paket oberflaeche) — ein Leerzustand für Listen und Seiten.
//
// Bis v3.8 sah „noch nichts da“ auf fast jeder Seite anders aus: ein blauer
// Hinweisbalken mit Knopf darunter (Termine), ein graues Emoji mit großer
// Überschrift (Verträge, Ablesungen), ein Satz ohne Weg weiter. Jetzt ein
// Baustein: Symbol im ruhigen Kreis (Zier, aria-hidden), kurzer Titel, ein Satz,
// was hier entsteht, und höchstens eine Aktion. Aussehen: .empty in app.css.
// =====================================================================

import { escapeHtml as esc } from './format.js';
import { icon as glyph } from './icons.js';
import { t } from './i18n.js';
import { docUrl } from './docs.js';

/**
 * v3.14.0 (Onboarding O3) — jede leere Seite: Grund, ein Schritt, ein Hilfelink. Der Link führt ins Handbuch
 * (lib/docs.js, Seite `page`), Text „Hilfe: Erste Schritte“.
 */
export function emptyHelpHtml(page = 'start') {
  return `<p class="small empty__help"><a href="${esc(docUrl(page))}" data-role="empty-help">${esc(t('onboarding.emptyHelp'))}</a></p>`;
}

/**
 * @param {{icon?: string, title?: string, text?: string, action?: string, role?: string, card?: boolean, help?: string}} o
 *        action: fertiges HTML eines Knopfs oder Links (höchstens einer); help: Seite der Doku für den Hilfelink (v3.14.0)
 */
export function emptyHtml({ icon = '', title = '', text = '', action = '', role = '', card = true, help = '' } = {}) {
  return `<div class="${card ? 'card ' : ''}empty"${role ? ` data-role="${esc(role)}"` : ''}>
    ${icon ? `<div class="empty-icon" aria-hidden="true">${glyph(icon, { size: 48 })}</div>` : ''}
    ${title ? `<h2 class="empty__title">${esc(title)}</h2>` : ''}
    ${text ? `<p>${esc(text)}</p>` : ''}
    ${action}
    ${help ? emptyHelpHtml(help) : ''}
  </div>`;
}
