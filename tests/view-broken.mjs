// v3.14.0 — Woran der Durchklick der Demo (tests/demo.test.mjs) eine kaputte Ansicht erkennt: eine Infobox im
// Fehlerton. Ausgenommen ist die Erinnerung an das Vertragsende der Analyse in Stufe 3 (Kündigung heute oder morgen,
// `data-role="contract-reminder"`): Sie trägt den Fehlerton mit Absicht. Ohne die Ausnahme war der Durchklick genau an
// den Tagen vor einem Kündigungsstichtag der Beispieldaten rot (29. und 30.11.2026). Geprüft ohne Tagesdatum in
// tests/vertragsende-erinnerung.test.mjs.
export const BROKEN_VIEW = '.infobox--fehler:not([data-role="contract-reminder"])';

/** Text der ersten Fehlerbox unter `root`, sonst ''. */
export function brokenText(root) {
  return root?.querySelector(BROKEN_VIEW)?.textContent?.trim() || '';
}
