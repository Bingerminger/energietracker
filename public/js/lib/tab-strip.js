// =====================================================================
// v3.15.0 (Feinschliff F1, E76 R5) — Reiterleisten, die man wischt
//
// Am schmalen Fenster laufen die Bereichsreiter (`.section-tabs`) und die Sichten einer Art (`.sichten`) in einer
// Zeile und lassen sich wischen (app.css, components.css). Bis 3.14 lag der aktive Reiter am Handy oft außerhalb des
// Streifens (Einstellungen › System, Kosten › Mietverhältnis, Auswertungen › Jahresbericht), und nichts zeigte, dass
// der Streifen weitergeht: Die Bildlaufleiste ist ausgeblendet.
//
// Nach jedem Zeichnen rollt der Streifen den aktiven Reiter in die Mitte, und zwar nur den Streifen selbst
// (`scrollLeft`), nie die Seite. Ein Verlauf am Rand zeigt, solange es in diese Richtung weitergeht
// (Klassen `tabs-more-start`, `tabs-more-end`). Wo der Streifen umbricht (breites Fenster), gibt es nichts zu rollen.
// =====================================================================

export const TAB_STRIP_SELECTOR = '.section-tabs, .sichten';
const ACTIVE_TAB = '.active, [aria-current="page"], [aria-pressed="true"]';

/** Rollt den Streifen so, dass der aktive Reiter in der Mitte steht (soweit der Streifen reicht). */
export function centerActiveTab(strip) {
  const tab = strip?.querySelector?.(ACTIVE_TAB);
  if (!tab || strip.scrollWidth <= strip.clientWidth + 1) return;
  const s = strip.getBoundingClientRect();
  const r = tab.getBoundingClientRect();
  const delta = (r.left + r.width / 2) - (s.left + s.width / 2);
  if (Math.abs(delta) > 1) strip.scrollLeft += delta;   // der Browser begrenzt auf 0 … scrollWidth − clientWidth
}

/** Verlauf am Rand, solange der Streifen in diese Richtung weitergeht. */
export function markStripEdges(strip) {
  if (!strip?.classList) return;
  const max = strip.scrollWidth - strip.clientWidth;
  const more = max > 1;
  strip.classList.toggle('tabs-more-start', more && strip.scrollLeft > 1);
  strip.classList.toggle('tabs-more-end', more && strip.scrollLeft < max - 1);
}

/**
 * Nach dem Zeichnen an einem Behälter (Router nach jeder Ansicht, Sichten der Art nach dem Umschalten). Mehrfach
 * aufrufbar: Bildlauf-Hörer und Größenbeobachter hängen einmal je Streifen. Der Beobachter fängt, was nach dem Zeichnen
 * die Breite ändert (Zähler an den Reitern kommen nach, Drehen des Geräts): Bis dahin lag der aktive Reiter danach
 * wieder halb außerhalb, und der Verlauf stimmte nicht mehr.
 */
export function wireTabStrips(root) {
  if (!root?.querySelectorAll) return;
  const strips = root.matches?.(TAB_STRIP_SELECTOR) ? [root] : [...root.querySelectorAll(TAB_STRIP_SELECTOR)];
  for (const strip of strips) {
    centerActiveTab(strip);
    markStripEdges(strip);
    if (strip.dataset.tabStrip) continue;
    strip.dataset.tabStrip = '1';
    strip.addEventListener('scroll', () => markStripEdges(strip), { passive: true });
    if (typeof ResizeObserver === 'function') {
      const ro = new ResizeObserver(() => {
        if (!strip.isConnected) { ro.disconnect(); return; }
        centerActiveTab(strip);
        markStripEdges(strip);
      });
      ro.observe(strip);
      for (const tab of strip.children) ro.observe(tab);
    }
  }
}
