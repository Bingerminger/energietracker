// =====================================================================
// Energietracker v3.15.0 — Vergleichsjahr im Monatschart (#92)
//
// Das Monatsdiagramm einer Verbrauchsart zeigt neben jedem Monat denselben
// Monat eines anderen Jahres. Vorgabe ist das Vorjahr (im Abrechnungsjahr die
// Periode davor); gewählt werden kann jedes andere Jahr mit Monatswerten. Die
// Wahl ist ein festes Jahr: Wer 2019 wählt, sieht jedes gezeigte Jahr gegen
// 2019 (Bezugsjahr vor einer Änderung). Ist das gezeigte Jahr selbst das
// gewählte, gilt dort das Vorjahr.
//
// Gemerkt je Verbrauchsart und Art des Jahres für diesen Tab (sessionStorage):
// Neuladen und Seitenwechsel behalten sie, ein neuer Tab beginnt beim Vorjahr.
// Der Schlüssel beginnt mit `et-`, die Demo räumt ihn beim Neustart mit ab.
// Hier wird nur ausgewählt; die Monatswerte (auch `heat_adjusted`) rechnet der
// Server.
// =====================================================================

export const COMPARE_KEY = 'et-compare-year';

// Im Browser ist globalThis das Fenster; in Tests (JSDOM) zählt dessen Speicher (wie lib/scenario.js)
const session = () => (typeof window !== 'undefined' && window.sessionStorage) || globalThis.sessionStorage;

function readAll(storage) {
  try {
    const all = JSON.parse(storage?.getItem(COMPARE_KEY) || '{}');
    return all && typeof all === 'object' && !Array.isArray(all) ? all : {};
  } catch { return {}; }
}

/**
 * Gemerkte Wahl: im Kalenderjahr ein Jahr (Zahl), im Abrechnungsjahr der Beginn einer Periode (JJJJ-MM-TT);
 * `null` heißt Vorgabe. Unbrauchbare Werte gelten als nicht gewählt.
 * @param {string} utility
 * @param {'calendar'|'billing'} kind
 */
export function storedCompare(utility, kind, storage = session()) {
  const v = readAll(storage)?.[utility]?.[kind];
  if (kind === 'billing') return typeof v === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(v) ? v : null;
  return Number.isInteger(v) && v > 1900 && v < 3000 ? v : null;
}

/** Wahl merken; `null` (oder die Vorgabe) entfernt sie. Speicher gesperrt: gilt nur jetzt. */
export function storeCompare(utility, kind, value, storage = session()) {
  const all = readAll(storage);
  const mine = { ...(all[utility] || {}) };
  if (value === null || value === undefined || value === '') delete mine[kind];
  else mine[kind] = value;
  if (Object.keys(mine).length) all[utility] = mine; else delete all[utility];
  try { storage?.setItem(COMPARE_KEY, JSON.stringify(all)); } catch { /* ohne Speicher keine Erinnerung */ }
}

/**
 * Kalenderjahr: mit welchem Jahr wird `year` verglichen?
 * @param {number[]} dataYears  Jahre mit Monatswerten
 * @param {number} year         gezeigtes Jahr
 * @param {number|null} chosen  gemerkte Wahl
 * @returns {{year: number, isDefault: boolean}}
 */
export function compareYearChoice(dataYears, year, chosen) {
  const ok = Number.isInteger(chosen) && chosen !== year && chosen !== year - 1 && (dataYears || []).includes(chosen);
  return ok ? { year: chosen, isDefault: false } : { year: year - 1, isDefault: true };
}

/**
 * Kalenderjahr: Einträge der Auswahl. Zuerst die Vorgabe (Vorjahr, `value` ''), dann die übrigen Jahre mit
 * Monatswerten, das jüngste zuerst. Ohne ein solches Jahr gibt es nichts zu wählen (leere Liste).
 * @returns {{value: string, year: number}[]}
 */
export function compareYearOptions(dataYears, year) {
  const others = [...new Set(dataYears || [])].filter(y => Number.isInteger(y) && y !== year && y !== year - 1).sort((a, b) => b - a);
  if (!others.length) return [];
  return [{ value: '', year: year - 1 }, ...others.map(y => ({ value: String(y), year: y }))];
}

/**
 * Abrechnungsjahr: mit welcher Periode wird `sel` verglichen? Vorgabe die Periode davor (oder keine).
 * @param {{from: string}[]} list  Perioden mit Werten, aufsteigend (periodsWithData)
 * @param {{from: string}} sel
 * @param {string|null} chosenFrom
 * @returns {{period: object|null, isDefault: boolean}}
 */
export function comparePeriodChoice(list, sel, chosenFrom) {
  const all = list || [];
  const i = all.indexOf(sel);
  const prev = i > 0 ? all[i - 1] : null;
  const hit = chosenFrom ? all.find(p => p.from === chosenFrom) : null;
  if (hit && hit !== sel && hit !== prev) return { period: hit, isDefault: false };
  return { period: prev, isDefault: true };
}

/**
 * Witterungsbereinigt: Hat das Vergleichsjahr in den gezeigten Monaten keinen einzigen bereinigten Wert (etwa vor einer
 * Zäsur oder ohne Temperaturen)? Dann zeigt das Diagramm keinen Vergleich, und ein Hinweis sagt warum. Monate werden
 * wie im Diagramm zugeordnet (`slot` im Abrechnungsjahr, sonst der Kalendermonat).
 */
export function adjustedMissing(cmpRows, shownRows) {
  const slots = new Set((shownRows || []).map(m => m.slot ?? m.month));
  const same = (cmpRows || []).filter(m => slots.has(m.slot ?? m.month));
  return same.length > 0 && !same.some(m => m.heat_adjusted != null);
}

/**
 * Abrechnungsjahr: Einträge der Auswahl. Zuerst die Vorgabe (Periode davor, `period` null, wenn es keine gibt),
 * dann die übrigen Perioden, die jüngste zuerst.
 * @returns {{value: string, period: object|null}[]}
 */
export function comparePeriodOptions(list, sel) {
  const all = list || [];
  const i = all.indexOf(sel);
  const prev = i > 0 ? all[i - 1] : null;
  const others = all.filter(p => p !== sel && p !== prev).sort((a, b) => String(b.from).localeCompare(String(a.from)));
  if (!others.length) return [];
  return [{ value: '', period: prev }, ...others.map(p => ({ value: p.from, period: p }))];
}
