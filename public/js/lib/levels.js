// =====================================================================
// v3.2.0 (F1019) — Nutzungsstufen: Einsteiger · Erfahren · Experte.
//
// Die Stufe bestimmt, was die Oberfläche zeigt — nicht, was die App rechnet.
// Ausgeblendetes bleibt erreichbar (ein Link darauf öffnet die Seite mit
// einem Hinweis), Daten und Schnittstellen sind in jeder Stufe dieselben.
//
// Eine Quelle für drei Wege:
//   • Seiten:   VIEW_LEVEL — Navigation (nav-model.js) und Router lesen daraus.
//   • Elemente: `data-min-level="advanced|expert"` in den Vorlagen; CSS blendet
//     sie über `html[data-level]` aus (app.css). Ausgeblendete Formularfelder
//     bleiben im Formular — ein Vertrag verliert beim Speichern in der
//     Einsteigerstufe keine Preiswechsel.
//   • Code:     atLeast('advanced') für Inhalte, die gar nicht erst geladen
//     werden sollen.
//
// Die Stufe gilt je Installation (`ui_level`); mit Benutzern (F1023) hat jede
// Person ihre eigene (`prefs.ui_level`). Bestand nach dem Update: Experte.
//
// v3.15.0 (#104, Discussion #103) — Technik und Anbindungen sind von der Stufe
// getrennt: Die Stufe sagt, wie viel Energie-Fachliches jemand sehen will, der
// Schalter „Technik und Anbindungen zeigen“ (`ui_tech`, gespeichert wie die
// Stufe) blendet Home Assistant, KI, Schlüssel, evcc, Heimnetz, Zugang und
// System ein. Seiten stehen in VIEW_TECH statt in VIEW_LEVEL, Teile von Seiten
// tragen `data-tech` (CSS über `html[data-tech]`). Ohne Wahl gilt die Vorgabe
// aus der Stufe (techDefault): Einsteiger aus, Erfahren und Experte an.
// =====================================================================

import { api } from '../api.js';
import { saveSettings, getSettingsSync } from '../state.js';
import { DEMO } from './demo-mode.js';
import { isPv } from './semantics.js';

// Öffentliche Demo: nichts wird gespeichert — die Stufe merkt sich der Browser
const DEMO_KEY = 'et-demo-level';
function demoStored() {
  try { const v = localStorage.getItem(DEMO_KEY); return LEVELS.includes(v) ? v : null; } catch { return null; }
}
// v3.15.0 (#104) — ebenso „Technik und Anbindungen zeigen“ ('1' / '0', fehlt = Vorgabe aus der Stufe)
const DEMO_TECH_KEY = 'et-demo-tech';
function demoTech() {
  try { const v = localStorage.getItem(DEMO_TECH_KEY); return v === '1' ? true : v === '0' ? false : null; } catch { return null; }
}

export const LEVELS = ['beginner', 'advanced', 'expert'];
const RANK = { beginner: 0, advanced: 1, expert: 2 };
export const LEVEL_ICONS = { beginner: 'stufe1', advanced: 'stufe2', expert: 'stufe3' };   // Namen aus lib/icons.js

/**
 * Mindeststufe je Ansicht (Schlüssel wie im Router: Ansicht oder
 * `settings:<unterseite>`).
 *
 * v3.7.0 (Paket reifegrad) — jede Seite steht hier, auch die für alle: Die
 * Zuordnung war seit v3.2.0 gewachsen statt geplant. Drei Sätze entscheiden:
 *   🌱 Einsteiger — „Ich will wissen, was ich verbrauche, was es kostet und ob
 *      der Abschlag reicht. Die Post vom Versorger soll die App für mich lesen.“
 *   🌿 Erfahren   — „Ich will vergleichen und prüfen.“
 *   🌳 Experte    — „Ich will alles Fachliche sehen und selbst einstellen.“
 *      (bis v3.14: „… sehen und anbinden“; seit v3.15.0 steht das Anbinden in VIEW_TECH)
 * Der Haushalt bestimmt, welche Seiten jemand braucht, nicht die Stufe: Wer PV,
 * Speicher oder Wallbox hat, sieht die Seiten dazu auch als Einsteiger (Inhalt
 * einfach). tests/levels.test.mjs verlangt für jede Seite des Routers einen
 * Eintrag hier oder in VIEW_TECH und prüft die Tabellen in docs/referenz/stufen.md
 * dagegen. Fehlt ein Schlüssel trotzdem (neue Seite), zeigt jede Stufe sie.
 */
export const VIEW_LEVEL = {
  // 🌱 — verbrauchen, kosten, Abschlag, Post, Termine
  'dashboard': 'beginner',          // Einsteiger: drei Antworten
  'readings-entry': 'beginner',
  'inbox': 'beginner',              // v3.7.0 — Posteingang: Ablegen, Auslesen, Übernehmen
  'inbox-draft': 'beginner',        // v3.7.0 — Entwurf aus Dokumenten (Erstbefüllung)
  'documents': 'beginner',          // v3.15.0 (#124) — alle Dokumente
  'utility': 'beginner',            // Verbrauch je Art (auch PV, Wallbox, Wärmepumpe)
  'contracts-overview': 'beginner',
  'contracts-past': 'beginner',     // v3.12.0 (M4)
  'contracts': 'beginner',          // Verträge einer Art (Formular einfach, Rest ab Erfahren)
  'forecast': 'beginner',           // v3.6.0 (F1031) — Werkstatt: drei Regler, drei Zahlen
  'flexibility': 'beginner',
  // v3.6.0 — Flexibilität für alle: Einsteiger sehen Ergebnis, Handlungssätze
  // und den typischen Tag; ab Erfahren Woche, Zeitfenster und Hebel; die
  // Nachrechnung je Zähler und die Viertelstundenreihen ab Experte (bis v3.5: Experte)
  'report': 'beginner',
  'report-print': 'beginner',
  'todo': 'beginner',               // v3.12.0 — Offen, mit Empfehlungen; KI-Vorschläge nach Rolle
  'reminders': 'beginner',
  'activity': 'beginner',           // v3.4.0 (F1024); v3.12.0 — Verlauf ab Einsteiger (Freigabe)
  'activity-ai': 'beginner',        // v3.12.0 — Zugriffe der KI: nach Rolle, nicht nach Stufe
  'connections': 'beginner',        // v3.12.0 — das Menü ist in jeder Stufe gleich
  'connections:reading': 'beginner',   // Auslesen ab Einsteiger (Freigabe)
  'connections:calendar': 'beginner',
  'help': 'beginner',
  'help-doc': 'beginner',
  'help-setups': 'beginner',   // v3.12.0 (Paket wegweiser)
  'help-map': 'beginner',      // v3.14.0 (O8) — Prozesskarte
  'help-functions': 'beginner', // v3.14.0 — Funktionsliste
  // v3.12.0 (M3) — Haushalt: Zähler ab Einsteiger (Freigabe), Karten darin tragen ihre Stufe
  'household': 'beginner',
  'household:meters': 'beginner',
  'household:people': 'beginner',
  'household:building': 'beginner',
  'household:utilities': 'beginner',
  'settings:general': 'beginner',
  'settings:region': 'beginner',
  'settings:display': 'beginner',
  'settings:data': 'beginner',
  // 🌿 — vergleichen und prüfen
  'figures': 'advanced',            // v3.12.0 (M4) — Karten der Übersicht, bis v3.11 ab Erfahren
  'tariffs': 'advanced',
  'bill-check': 'advanced',
  'tenancy': 'advanced',            // Einsteiger: „Reicht die Vorauszahlung?“ auf der Übersicht
  'analysis': 'advanced',
  'temperatures': 'advanced',       // Wetterdaten: Grundlage der Wetterbereinigung, fachlich (E75, F1)
  // 🌳 — alles Fachliche
  'settings:calculation': 'expert',   // Rechnen ab Experte (Freigabe; #104: „Rechenparameter bleiben bei Experte“)
};

/**
 * v3.15.0 (#104, E75 F1) — Seiten für Technik und Anbindungen: Sie folgen dem Schalter, nicht der Stufe (bis v3.14:
 * Home Assistant und KI ab Erfahren, der Rest ab Experte). Verwaltern vorbehalten bleibt, was es war (Schlüssel, KI,
 * Zugang); der Schalter ändert keine Rolle.
 */
export const VIEW_TECH = [
  'connections:homeassistant',
  'connections:ai',
  'connections:keys',
  'connections:evcc',
  'connections:homenet',
  'settings:access',
  'settings:system',
];

let current = 'expert';
let session = null;   // Antwort von GET /api/session

/** Sitzung merken (Person, Rolle) — app.js nach dem Start. */
export function setSession(s) { session = s || null; }
export function sessionUser() { return session?.user || null; }
/** admin | member — ohne Anmeldung darf jeder alles. */
export function sessionRole() { return session?.role || 'admin'; }
/** v3.14.0 (O6b) — Anmeldung: off | password | proxy (ohne Sitzung: off). */
export function sessionMode() { return session?.mode || 'off'; }

/** Stufe dieser Person (mit Anmeldung) oder der Installation. */
export function resolveLevel(settings = getSettingsSync(), sess = session) {
  if (DEMO) return demoStored() || 'expert';
  const own = sess?.user?.prefs?.ui_level;
  const level = own || settings?.ui_level;
  return LEVELS.includes(level) ? level : 'expert';
}

export function currentLevel() { return current; }

export function atLeast(min) {
  return RANK[current] >= (RANK[min] ?? 0);
}

/** Mindeststufe einer Ansicht (Router-Schlüssel; `utility:gas` wie `utility`). */
export function viewLevel(key) {
  return VIEW_LEVEL[key] || VIEW_LEVEL[String(key).split(':')[0]] || 'beginner';
}
/** v3.15.0 (#104) — gehört die Ansicht zu Technik und Anbindungen (VIEW_TECH)? */
export function isTechView(key) { return VIEW_TECH.includes(String(key)); }
/** Zeigt die Oberfläche diese Ansicht? Technik nach dem Schalter, alles andere nach der Stufe. */
export function viewAllowed(key) { return isTechView(key) ? techShown() : atLeast(viewLevel(key)); }

// ── v3.15.0 (#104) — Technik und Anbindungen ─────────────────────────────
// `techChoice`: die gespeicherte Wahl (true/false) oder null; dann gilt die Vorgabe aus der Stufe (E75, F2). Sie wird
// nie gespeichert, solange niemand wählt: Bestand ohne Migration, ein Wechsel der Stufe nimmt die Vorgabe mit.
let techChoice = null;

/** Vorgabe ohne eigene Wahl: Einsteiger aus, Erfahren und Experte an (bis v3.14 sahen beide schon Technik). */
export function techDefault(level = current) { return level !== 'beginner'; }
/** Zeigt die Oberfläche Technik und Anbindungen? */
export function techShown() { return techChoice ?? techDefault(); }
/** Die eigene Wahl (true/false) oder null (Vorgabe aus der Stufe). */
export function techChosen() { return techChoice; }

/** Wahl dieser Person (mit Anmeldung) oder der Installation; null = keine Wahl. */
export function resolveTech(settings = getSettingsSync(), sess = session) {
  if (DEMO) return demoTech();
  const own = sess?.user?.prefs?.ui_tech;
  if (typeof own === 'boolean') return own;
  return typeof settings?.ui_tech === 'boolean' ? settings.ui_tech : null;
}

function syncTechAttr() {
  document.documentElement.setAttribute('data-tech', techShown() ? 'on' : 'off');
}

/** Wahl anwenden (Attribut für das CSS, Ereignis `et:techchange` für Navigation und Ansichten). */
export function applyTech(choice) {
  const before = techShown();
  techChoice = typeof choice === 'boolean' ? choice : null;
  syncTechAttr();
  if (techShown() !== before) window.dispatchEvent(new CustomEvent('et:techchange', { detail: { tech: techShown() } }));
}

/**
 * Wahl speichern wie die Stufe: mit Anmeldung als eigene Einstellung der Person, sonst für die Installation; in der
 * öffentlichen Demo im Browser. `null` nimmt die Wahl zurück (Vorgabe aus der Stufe).
 */
export async function saveTech(on) {
  const v = typeof on === 'boolean' ? on : null;
  if (DEMO) {
    try { if (v === null) localStorage.removeItem(DEMO_TECH_KEY); else localStorage.setItem(DEMO_TECH_KEY, v ? '1' : '0'); } catch { /* gilt bis zum Neuladen */ }
  } else if (session?.user && session.mode !== 'off') {
    const user = await api.updateMe({ ui_tech: v });
    session = { ...session, user };
  } else {
    await saveSettings({ ui_tech: v });
  }
  applyTech(v);
}

/**
 * v3.15.0 (#104, W2-92) — Zeigt die Oberfläche den Posteingang? `inbox_hidden` gilt für die Installation (nur
 * Verwalter ändern es). Ausgeblendet verschwinden Menüpunkt, Zahl, Eintrag im Erfassen-Blatt, Zeilen in „Zu tun“ und
 * der Punkt „Erste Rechnung ablegen“; Daten, Schnittstelle und Eingangskanäle bleiben.
 */
export function inboxShown(settings = getSettingsSync()) { return settings?.inbox_hidden !== true; }

/** Nächsthöhere Stufe (oder null bei Experte). */
export function nextLevel(level = current) {
  const i = LEVELS.indexOf(level);
  return i >= 0 && i < LEVELS.length - 1 ? LEVELS[i + 1] : null;
}

/** Stufe anwenden (Attribut für das CSS, Ereignis für Navigation und Ansichten). */
export function applyLevel(level) {
  const next = LEVELS.includes(level) ? level : 'expert';
  const changed = next !== current;
  current = next;
  document.documentElement.setAttribute('data-level', current);
  // v3.15.0 (#104) — ohne eigene Wahl folgt Technik der Stufe; wer auf `et:levelchange` hört, zeichnet ohnehin neu
  syncTechAttr();
  if (changed) window.dispatchEvent(new CustomEvent('et:levelchange', { detail: { level: current } }));
}

/**
 * Stufe speichern: mit Anmeldung als eigene Einstellung der Person, sonst für
 * die Installation. Danach gilt sie sofort.
 */
export async function saveLevel(level) {
  if (!LEVELS.includes(level)) return;
  if (DEMO) {
    try { localStorage.setItem(DEMO_KEY, level); } catch { /* gilt bis zum Neuladen */ }
  } else if (session?.user && session.mode !== 'off') {
    const user = await api.updateMe({ ui_level: level });
    session = { ...session, user };
  } else {
    await saveSettings({ ui_level: level });
  }
  applyLevel(level);
}

// ── Hinweis „gehört zu einer höheren Stufe" ─────────────────────────────
// Abgelehnte Vorschläge merkt sich das Gerät (je Stufe und Anlass); der
// Hinweis blockiert nie.
//
// v3.7.0 (Paket reifegrad) — Der Haushalt schlägt die Stufe vor, nicht die
// Datenmenge: Hat ein Einsteiger PV, Speicher, Wärmepumpe oder Wallbox, zeigt
// „Erfahren“ dazu Energiefluss je Monat, Speicher und Amortisation,
// Jahresarbeitszahl und Ladestrom-Nachweis. Experte bringt danach vor allem
// die Viertelstunden (Nachrechnung je Zähler, Reihen). Jeder Anlass erscheint
// höchstens einmal je Gerät und Stufe — wer ihn gesehen hat, bekommt ihn nicht
// wieder, auch ohne „Nicht mehr fragen“ (kein Hinweis-Spam).

const DISMISS_KEY = 'et-level-hints';

/**
 * Anlässe je Stufe, in der Reihenfolge des Hinweises.
 * v3.15.0 (#104, E75 F7) — „Werte von Home Assistant“ schlägt keine Stufe mehr vor (Technik hängt nicht an der Stufe),
 * sondern bei ausgeschalteter Technik den Schalter (suggestTech).
 */
export const SUGGEST_REASONS = {
  beginner: ['pv', 'battery', 'heatPump', 'wallbox', 'subMeters', 'severalMeters'],
  advanced: ['quarterHours'],
};

/**
 * v3.15.0 (#104) — Merker des Vorschlags „Technik und Anbindungen zeigen“ (gemerkt wie die Anlässe der Stufen, je Gerät
 * und Stufe). Ein eigener Name: Wer bis v3.14 den Anlass `homeAssistant` der Stufe gesehen hat, bekommt den neuen
 * Vorschlag trotzdem einmal. Der Text des Anlasses bleibt „Werte von Home Assistant“ (`level.reason.homeAssistant`).
 */
export const TECH_REASON = 'tech';

/**
 * v3.15.0 (#104, E75 F7) — Schlägt der Haushalt „Technik und Anbindungen zeigen“ vor? Ja, wenn die Technik aus ist
 * und ein aktiver Zähler Werte von Home Assistant bekommt (`external_id`).
 * @param {Array<{utility: string, external_id?: string|null}>} meters  Zähler aus /api/summary
 * @param {{utilities?: Array<{key: string}>, tech?: boolean}} [ctx]
 */
export function suggestTech(meters = [], { utilities = [], tech = techShown() } = {}) {
  if (tech) return false;
  const keys = new Set(utilities.map(u => u.key));
  return (meters || []).some(m => (!keys.size || keys.has(m.utility)) && !!m.external_id);
}

/**
 * Anlässe aus dem Haushalt für den Vorschlag der nächsten Stufe.
 *
 * @param {string} level  Stufe, für die vorgeschlagen wird
 * @param {Array<{utility: string, role?: string|null, is_sub_meter?: boolean, external_id?: string|null}>} meters  Zähler aus /api/summary
 * @param {{utilities?: Array<{key: string, accounting_kind?: string}>, intervals?: number}} [ctx]
 *        utilities — aktive Verbrauchsarten (PV über `accounting_kind`, nicht über Namen);
 *        intervals — Zahl der Viertelstundenreihen (GET /api/intervals)
 * @returns {string[]}
 */
export function suggestReasons(level, meters = [], { utilities = [], intervals = 0 } = {}) {
  const byKey = new Map(utilities.map(u => [u.key, u]));
  const ms = (meters || []).filter(m => !byKey.size || byKey.has(m.utility));
  const role = (...roles) => ms.some(m => roles.includes(m.role));
  const found = {
    beginner: {
      pv: ms.some(m => isPv(byKey.get(m.utility))),
      battery: role('battery_charge', 'battery_discharge'),
      heatPump: role('heat_pump', 'heat_pump_output'),
      wallbox: role('ev_charger'),
      subMeters: ms.some(m => m.is_sub_meter),
      severalMeters: [...new Set(ms.map(m => m.utility))].some(k => ms.filter(m => m.utility === k && !m.is_sub_meter).length > 1),
    },
    advanced: { quarterHours: Number(intervals) > 0 },
  }[level] || {};
  return (SUGGEST_REASONS[level] || []).filter(r => found[r]);
}

function dismissed() {
  try { return JSON.parse(localStorage.getItem(DISMISS_KEY) || '[]'); } catch { return []; }
}

export function isDismissed(reason) { return dismissed().includes(`${current}:${reason}`); }

export function dismiss(reason) {
  try {
    const list = new Set(dismissed());
    list.add(`${current}:${reason}`);
    localStorage.setItem(DISMISS_KEY, JSON.stringify([...list].slice(-50)));
  } catch { /* privat: gilt bis zum Neuladen */ }
}

/**
 * v3.7.0 — Diese Anlässe sind gezeigt worden: Sie erscheinen auf diesem Gerät
 * in dieser Stufe nicht noch einmal (gleiche Liste wie „Nicht mehr fragen“).
 */
export function markShown(reasons = []) { reasons.forEach(dismiss); }
