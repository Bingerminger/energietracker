// v3.14.0 — Woran der Durchklick der Demo (tests/demo.test.mjs) eine kaputte Ansicht erkennt: eine Infobox im
// Fehlerton. Ausgenommen ist die Erinnerung an das Vertragsende der Analyse in Stufe 3 (Kündigung heute oder morgen,
// `data-role="contract-reminder"`): Sie trägt den Fehlerton mit Absicht. Ohne die Ausnahme war der Durchklick genau an
// den Tagen vor einem Kündigungsstichtag der Beispieldaten rot (29. und 30.11.2026). Geprüft ohne Tagesdatum in
// tests/vertragsende-erinnerung.test.mjs.
export const BROKEN_VIEW = '.infobox--fehler:not([data-role="contract-reminder"])';
/**
 * v3.15.0 (kf) — ebenso mit Absicht im Fehlerton: die Karte „Was heißt das für dich?“ eines Dokuments, wenn es eine
 * schlechte Nachricht bringt (Preis steigt, Abschlag zu niedrig; views/inbox.js `gistCardHtml`, Klasse `inbox-gist`).
 * Seit 3.15 liegen solche Dokumente abgelegt im Schaufenster; der Durchklick öffnet jedes.
 */
export const INTENDED_VIEW = '.inbox-gist';
/**
 * v3.15.0 (tf) — ebenso mit Absicht im Fehlerton: der Hinweis zur letzten Ablesung einer Verbrauchsart (views/utility.js,
 * `data-role="reading-status"`), wenn sie länger her ist als die Schwelle der Einstellung (Standard 45 Tage). Das Gas
 * des Schaufensters wird etwa alle zwei Monate abgelesen (Rhythmus des Vorjahres, DemoDataAligner): Am 24.03.2027 lag
 * die letzte Ablesung 58 Tage zurück, und der Durchklick war rot (Zeitreise +90).
 */
export const ALARM_VIEW = '[data-role="reading-status"]';

/** Text der ersten Fehlerbox unter `root`, die nicht mit Absicht rot ist, sonst ''. */
export function brokenText(root) {
  const box = [...(root?.querySelectorAll(BROKEN_VIEW) || [])].find(el => !el.matches(INTENDED_VIEW) && !el.matches(ALARM_VIEW));
  return box?.textContent?.trim() || '';
}
