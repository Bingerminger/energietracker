// =====================================================================
// v3.6.0 — Aufklappbereich: lange Listen standardmäßig zu, damit die
// Kacheln (Bento) ruhig stehen. Ein Baustein für „Prognose im Detail:
// Monatstabelle, Heizkurve, Band“ (Prognose) und „CO₂-Emissionsfaktoren“
// (Einstellungen → Verbrauchsarten).
//
// v3.15.0 (Feinschliff F3, A5-17) — ein Aufklapper für die ganze App: Diese
// Namen bleiben für ihre Aufrufer, zeichnen aber den Abschnitt aus
// lib/blocks.js (foldHtml: Kopf mit Pfeil wie in der Hilfe, gemerkter
// Zustand nach dem Klick, Fund der Browsersuche, Druck). Bis 3.14 stand hier
// ein natives <details> mit großem ►, daneben rohe <details> mit kleinem ▸
// und die Abschnitte der Hilfe: drei Arten nebeneinander.
//
//   disclosureHtml({ summary, body, storageKey, id, className, open })
//     → <section class="fold disclosure …" id="id" data-fold-key="storageKey">
//       („card“ in className: ein eigener Kasten; sonst flach in einer Karte)
//   wireDisclosures(root)   = wireFolds(root): Klick, gemerkter Zustand je Gerät
//   openDisclosureOf(el)    = revealIn(el): klappt jeden Bereich um ein Element
//                             auf (Fehler im Feld, nach dem Speichern, Sprung)
//
// Der Zustand gehört zum Gerät, nicht zur Installation: ein iPad darf zu
// haben, was der Rechner offen hält. Derselbe Schlüssel ('1'/'0') wie bisher.
// =====================================================================

import { foldHtml, wireFolds, revealIn, storedFold } from '../lib/blocks.js';

let seq = 0;

/** Gemerkter Zustand: true/false, oder null ohne Eintrag (bzw. ohne Speicher). */
export function storedOpen(storageKey) {
  return storedFold(storageKey);
}

/**
 * @param {{summary: string, body: string, storageKey?: string, id?: string,
 *          className?: string, open?: boolean}} o
 *   summary ist Text (wird escapt), body fertiges HTML. `open` ist die
 *   Voreinstellung, solange auf dem Gerät nichts gemerkt ist.
 */
export function disclosureHtml({ summary, body, storageKey = '', id = '', className = '', open = false }) {
  const classes = String(className || '').split(/\s+/).filter(Boolean);
  const box = classes.includes('card');   // ein eigener Kasten: der Abschnitt ist selbst die Karte
  const cls = ['disclosure', ...classes.filter(c => c !== 'card')].join(' ');
  return foldHtml({ id: `${id || `disclosure-${++seq}`}-head`, boxId: id, level: box ? 2 : 3, title: summary, body,
    key: storageKey, open, flat: !box, cls });
}

/** Klick und gemerkter Zustand (nach jedem Zeichnen aufrufen; mehrfach ohne Folgen). */
export function wireDisclosures(root) {
  wireFolds(root);
}

/** Klappt alle Bereiche auf, in denen das Element steht; true, wenn einer zu war. */
export function openDisclosureOf(el) {
  return revealIn(el);
}
