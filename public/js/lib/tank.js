// =====================================================================
// v2.13.0 (Review FE-10) — Ampel eines Tanks aus der Einstellung
// `tank_warn_pct` (Standard 15 %): „warn" ab der Schwelle, „alert" ab der
// Hälfte davon. Bis v2.12 standen hier feste 8 und 15 % — die Einstellung
// wirkte nur auf die Empfehlungen des Servers.
// =====================================================================

import { parseDecimal } from './format.js';

/** v3.14.0 — so weit darf ein Bestand über der Größe liegen (Ablesegenauigkeit), wie MeterService::TANK_TOLERANCE */
export const TANK_TOLERANCE = 1.02;
/** v3.14.0 (Tor) — frühester Tag eines Datums, wie bei Ständen (Support\Dates::MIN_INPUT_YEAR) */
export const MIN_DAY = '1900-01-01';

/**
 * v3.14.0 (Tor) — „Bestand an einem früheren Tag“ eines neuen Tanks (Assistent und Dialog „Neuer Zähler“), geprüft wie
 * der Server (HouseholdService::earlierOf): beide Angaben oder keine, der Bestand ab 0 und nicht über der Größe (2 %
 * Ablesegenauigkeit), der Tag lesbar, ab 1900 und vor heute. `code` nennt das Feld mit dem Fehler: `earlierStock`,
 * `earlierDate` (fehlt oder unlesbar), `earlier_not_before` (nicht vor heute), `earlier_above` (über der Größe).
 * @param {{stock?: string, date?: string}} raw
 * @param {{capacity?: number|null, today: string}} o
 * @returns {{earlier: {date: string, stock: number}|null, code: string|null}}
 */
export function earlierInput(raw = {}, { capacity = null, today } = {}) {
  const blank = (v) => v === undefined || v === null || String(v).trim() === '';
  if (blank(raw.stock) && blank(raw.date)) return { earlier: null, code: null };
  const date = String(raw.date ?? '').trim();
  if (!date) return { earlier: null, code: 'earlierDate' };
  const stock = parseDecimal(raw.stock);
  if (stock === null || stock < 0) return { earlier: null, code: 'earlierStock' };
  if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || date < MIN_DAY) return { earlier: null, code: 'earlierDate' };
  if (date >= today) return { earlier: null, code: 'earlier_not_before' };
  if (capacity > 0 && stock > capacity * TANK_TOLERANCE) return { earlier: null, code: 'earlier_above' };
  return { earlier: { date, stock }, code: null };
}

/** v3.14.0 (Tor) — der Tag davor (JJJJ-MM-TT), für `max` am Feld des früheren Tags */
export function dayBefore(iso) {
  const [y, m, d] = String(iso).split('-').map(Number);
  return new Date(Date.UTC(y, m - 1, d - 1)).toISOString().slice(0, 10);
}

/**
 * v3.14.0 (Tor) — Felder eines neuen Tanks mit früherem Bestand, über die vorhandenen Felder wie der Server sie aus dem
 * Assistenten speichert (HouseholdService::setup): Start (Einbau) am früheren Tag, Anfangsbestand = der Bestand damals, der
 * heutige Bestand als Peilstand von heute. Ohne früheren Bestand: Anfangsbestand = der heutige Bestand.
 * @returns {{initial_stock: number, installed_on?: string, tank_levels?: Array<{date: string, level: number}>}}
 */
export function earlierTank(earlier, stockToday, today) {
  if (!earlier) return { initial_stock: stockToday };
  return { initial_stock: earlier.stock, installed_on: earlier.date, tank_levels: [{ date: today, level: stockToday }] };
}

/**
 * v3.14.0 — Start eines Tanks wie DeliveryConsumptionService::deliveryMeterStartDate: der Einbau des Geräts in Betrieb,
 * sonst der Tag, an dem der Tank angelegt wurde. Lieferungen vor diesem Tag stecken im Anfangsbestand und zählen nicht für
 * den Verbrauch (Hinweis im Formular „Neue Lieferung“).
 * @param {object} meter
 * @returns {string|null} JJJJ-MM-TT
 */
export function tankStartDate(meter) {
  for (const dev of Array.isArray(meter?.devices) ? meter.devices : []) {
    if (dev && !dev.removed_on && dev.installed_on) return String(dev.installed_on);
  }
  return meter?.created_at ? String(meter.created_at).slice(0, 10) : null;
}

/** @returns {'ok'|'warn'|'alert'} */
export function tankLevel(pct, warnPct = 15) {
  const n = Number(warnPct);
  const warn = Number.isFinite(n) && n > 0 ? n : 15;
  if (pct <= Math.max(1, warn / 2)) return 'alert';
  return pct <= warn ? 'warn' : 'ok';
}
