// =====================================================================
// v3.15.1 (#148, #156) — Der Tastaturfokus über ein Neuzeichnen hinweg.
//
// Eine Ansicht, die nach jeder Eingabe Teile mit innerHTML neu baut, nimmt dem Element mit dem Fokus den Platz: Der Fokus fällt auf
// <body>, die nächste Pfeiltaste geht ins Leere. `keep(draw)` merkt sich das Element vor dem Zeichnen, findet danach das gleiche
// wieder und gibt ihm den Fokus zurück, ohne dass die Seite springt.
//
//   • Zurück geht der Fokus nur, wenn das Zeichnen ihn genommen hat. Wer inzwischen weitergegangen ist, bleibt, wo er ist.
//   • Verschwindet das Element mit Absicht („zurück auf den Vorschlag“, „Variante entfernen“), nennt die Ansicht den Ersatz (`standIn`).
//   • Entsteht es erst mit einer späteren Antwort wieder (`later`), wartet der Helfer darauf, bis jemand selbst woanders hingeht.
//   • Ein Feld, das der Helfer als Ersatz gewählt hat, gilt nicht als „hier tippt jemand“ (`parked`), bis wirklich etwas getippt ist.
// =====================================================================

const quote = (v) => String(v).replace(/["\\]/g, '\\$&');

/**
 * Fundort eines Elements unter `root`, mit dem es sich nach einem Neuzeichnen wiederfinden lässt: seine id, sonst Art und
 * data-Angaben, sonst der nächste benannte Behälter; bei gleichen Feldern (Preis je Energie) dazu, das wievielte es ist.
 * @returns {{sel: string, n: number}}  Selektor und der wievielte Treffer
 */
export function locate(el, root) {
  if (el.id) return { sel: `[id="${quote(el.id)}"]`, n: 0 };
  const tag = el.tagName.toLowerCase();
  // fortlaufende Nummern (Datentabellen, components/chart.js) sind nach dem Zeichnen andere
  const own = [...el.attributes].filter(a => a.name.startsWith('data-') || (a.name === 'aria-controls' && !/-\d+(-body)?$/.test(a.value)));
  let sel = tag + own.map(a => `[${a.name}="${quote(a.value)}"]`).join('');
  const box = own.length ? null : el.parentElement?.closest('[data-role], [id]');
  if (box && box !== root && root.contains(box)) sel = `${box.hasAttribute('data-role') ? `[data-role="${quote(box.dataset.role)}"]` : `[id="${quote(box.id)}"]`} ${sel}`;
  return { sel, n: Math.max(0, [...root.querySelectorAll(sel)].indexOf(el)) };
}

/** Kann das Element den Fokus nehmen: da, nicht gesperrt, nicht versteckt? */
function usable(el) {
  if (!el || el.disabled || el.closest('[hidden]')) return false;
  return typeof el.checkVisibility !== 'function' || el.checkVisibility();   // JSDOM hat kein Layout
}

/**
 * @param {Element} root  die Ansicht
 * @param {{standIn?: (el: Element) => Array<string|false|null|undefined>, last?: () => string, later?: (el: Element) => boolean}} [o]
 *        standIn: Ersatz für ein Element, das mit Absicht verschwindet (Selektoren der Reihe nach); last: der Ersatz, wenn sonst
 *        nichts passt; later: Das Element kommt mit einer späteren Antwort wieder, bis dahin kein Ersatz
 */
export function focusKeeper(root, { standIn = () => [], last = () => '', later = () => false } = {}) {
  const doc = root.ownerDocument;
  let want = null;       // { at: Fundort, or: [Selektoren], wait: bool }
  let parked = null;
  let depth = 0, moving = false;
  const lost = () => !doc.activeElement || doc.activeElement === doc.body;
  const find = (sel) => { try { return [...root.querySelectorAll(sel)]; } catch { return []; } };

  function target() {
    if (want.at) {
      const hits = find(want.at.sel);
      const same = hits[Math.min(want.at.n, hits.length - 1)];
      if (usable(same)) return same;
    }
    for (const sel of [...want.or, want.wait ? '' : last()].filter(Boolean)) { const el = find(sel).find(usable); if (el) return el; }
    return null;
  }

  function place() {
    if (!want || !lost()) return;
    const el = target();
    if (!el) return;
    want = null;
    moving = true;
    try {
      el.focus({ preventScroll: true });
      if (el.matches('input:not([type="range"]):not([type="checkbox"])')) { parked = el; el.select?.(); }   // wie mit der Tabulator-Taste
    } finally { moving = false; }
  }

  /** Zeichnen und den Fokus behalten; darf ineinander stehen, zurück geht er am Ende des äußersten. */
  function keep(draw) {
    const a = doc.activeElement;
    const mine = depth === 0 && a && a !== doc.body && root.contains(a);
    // vor dem Zeichnen: Danach hängt das Element nicht mehr in seinem Behälter
    const held = mine ? { at: locate(a, root), or: standIn(a), wait: later(a) } : null;
    depth++;
    try { return draw(); } finally {
      depth--;
      if (held && !a.isConnected) want = held;
      if (depth === 0) place();
    }
  }

  // Wer selbst woanders hingeht (Tabulator, Klick, Tippen auf den Bildschirm), bekommt den Fokus nicht wieder weggenommen
  const onFocus = (e) => { if (moving) return; want = null; if (e.target !== parked) parked = null; };
  const onPress = () => { want = null; };
  const onType = (e) => { if (e.target === parked) parked = null; };
  doc.addEventListener('focusin', onFocus);
  doc.addEventListener('pointerdown', onPress, true);
  root.addEventListener('input', onType, true);

  return {
    keep,
    /** Niemand hat den Fokus (ein Knopf ist gerade verschwunden oder war gesperrt): an das erste dieser Elemente, sobald es da ist. */
    hand(selectors) { if (!lost()) return; want = { at: null, or: selectors, wait: false }; if (depth === 0) place(); },
    /** Das Element kommt nicht wieder (die Rechnung dazu entfällt): der Ersatz. */
    settle() { if (want?.wait) { want.wait = false; if (depth === 0) place(); } },
    /** Zeichnet gerade etwas? Ein `focusout` dabei kommt vom Zeichnen, nicht von einem Menschen. */
    get drawing() { return depth > 0 || moving; },
    /** Feld, in das der Helfer den Fokus gesetzt hat und in dem noch niemand getippt hat. */
    get parked() { return parked; },
    destroy() { doc.removeEventListener('focusin', onFocus); doc.removeEventListener('pointerdown', onPress, true); root.removeEventListener('input', onType, true); },
  };
}
