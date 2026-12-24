// =====================================================================
// v3.15.0 (K3) — eigene Bilder der Werkstatt in drei Stufen (Designsprache: eigene Grafiken statt Zeichen): die vier
// Heizflächen und Kessel mit Wärmepumpe. Strich und Füllung wie lib/icons.js (`.f` ist die blasse Fläche).
// =====================================================================
const pic = (d) => `<svg class="ico wk-pic" viewBox="0 0 24 24" aria-hidden="true" focusable="false">${d}</svg>`;

export const PIC = {
  old: pic('<path class="f" d="M5 5h3v13H5zM10.5 5h3v13h-3zM16 5h3v13h-3z"/><path d="M5 5h3v13H5zM10.5 5h3v13h-3zM16 5h3v13h-3zM8 8h2.5M8 15h2.5M13.5 8H16M13.5 15H16M6.5 18v2.5M17.5 18v2.5"/>'),
  large: pic('<rect class="f" x="3" y="6" width="18" height="11" rx="1"/><rect x="3" y="6" width="18" height="11" rx="1"/><path d="M7 9v5M10.3 9v5M13.7 9v5M17 9v5M6 17v3M18 17v3"/>'),
  floor: pic('<path class="f" d="M3 9h18v11H3z"/><path d="M3 9h18v11H3zM6 12h10.5a1.5 1.5 0 0 1 0 3h-9a1 1 0 0 0 0 2.3H18M8 3.5c0 1-1 1-1 2s1 1 1 2M12.5 3.5c0 1-1 1-1 2s1 1 1 2M17 3.5c0 1-1 1-1 2s1 1 1 2"/>'),
  unsure: pic('<circle class="f" cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="8.5"/><path d="M9.5 9.8a2.5 2.5 0 1 1 3.6 2.2c-.7.4-1.1.9-1.1 1.7M12 16.5h.01"/>'),
  hybrid: pic('<rect class="f" x="3" y="6" width="10" height="12" rx="1"/><rect x="3" y="6" width="10" height="12" rx="1"/><circle cx="8" cy="12" r="3"/><path d="M18 19a3 3 0 0 1-3-3c0-2.5 3-3.5 3-7 1.8 1.5 3.5 4 3.5 7a3.2 3.2 0 0 1-3.5 3z"/>'),
};
