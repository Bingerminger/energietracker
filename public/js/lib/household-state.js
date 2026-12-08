// =====================================================================
// v3.14.0 (Onboarding O7b) — Hauszustand oben: was die Anzeige zeigt.
//
// Rein (ohne DOM, ohne Katalog, ohne Server). Quelle ist der Zustand des Hauses vom Server (`household_state` aus
// GET /api/settings, HouseholdService::state: eine Regel für Startbildschirm, Assistent, Liste und diese Anzeige). Die
// Liste „Erste Schritte“ (deriveSteps) braucht es nur für zwei Zahlen, die der Server nicht kennt: „Wieder in Betrieb
// n von m“ (Verwalter) und den äußeren Ring im Zustand „eingerichtet“. components/household-state.js zeichnet daraus.
//
//   | Zustand    | Bild (nie nur Farbe: Form und Text tragen)          | Text                           | schmal  |
//   |------------|------------------------------------------------------|--------------------------------|---------|
//   | `new`      | leerer Ring gestrichelt, Haus gestrichelt            | Neu (kein „0 von 8“)           | Neu     |
//   | `demo`     | gestreifter Ring, Punkt am Haus                      | Beispiel, darunter der Name    | Beispiel|
//   | `setup`    | Torte über die Grundlagen                            | Einrichtung n von m            | n/m     |
//   | `ready`    | innen voll mit Haken, außen Ring zur nächsten Stufe  | Eingerichtet (leise)           | nur Bild|
//   | `restored` | Torte über „Wieder in Betrieb“, Pfeil zurück         | Wieder in Betrieb (n von m)    | n/m     |
//
// Leise: Ist die Liste auf der Übersicht ausgeblendet, zeigt „Einrichtung“ nur noch die kleine Zahl (nie verschwinden).
// Mitglieder sehen „Wieder in Betrieb“ ohne Zahl (die Punkte gehören den Verwaltern, deriveSteps zählt sie nur dort).
// Die öffentliche Demo (Pages) hat keinen Server mit Zustand: dort immer `demo` mit dem gewählten Haushalt.
// =====================================================================

import { listStages } from './onboarding-map.js';

export const HS_STATES = ['new', 'demo', 'setup', 'ready', 'restored'];

/**
 * Gruppe der Liste, die der äußere Ring im Zustand „eingerichtet“ zeigt: der Weg zur nächsten Stufe. Für Einsteiger
 * (Grundlagen fertig) die Gruppe Erfahren, sonst die eigene Stufe (ist sie fertig, schlägt die Liste „Bereit für mehr?“ vor).
 */
export const STAGE_GROUP = { beginner: 'advanced', advanced: 'advanced', expert: 'expert' };

const num = (x) => (Number.isFinite(Number(x)) ? Math.max(0, Math.trunc(Number(x))) : 0);
/** Anteil 0…1 (ohne Gesamtzahl 0). */
export function share(done, total) {
  const d = num(done), n = num(total);
  return n > 0 ? Math.min(1, d / n) : 0;
}

/**
 * Stand der nächsten Stufe aus der Liste: {group, done, total, path} oder null (ohne Liste oder ohne zählende Punkte).
 * v3.14.0 (Merge O7+O7b) — `path`: der Zustand dieser Stufe in der Pfadleiste der Liste (lib/onboarding-map.js listStages):
 * `now` (die eigene Stufe) oder `next` (Einsteiger: Erfahren „kommt“); so nennt die Karte sie wie die Pfadleiste.
 * @param {{groups?: Array<{id: string, here?: boolean, done: number, total: number}>}|null} res  loadSteps()
 * @param {string} level  Stufe dieser Sitzung
 */
export function stageOf(res, level) {
  const group = STAGE_GROUP[level] || STAGE_GROUP.beginner;
  const g = (res?.groups || []).find(x => x.id === group);
  if (!g || num(g.total) <= 0) return null;
  return { group, done: num(g.done), total: num(g.total), path: listStages(res.groups).find(s => s.id === group)?.state || null };
}

/** Braucht die Anzeige die ganze Liste? „Wieder in Betrieb“ für Verwalter (Zahl, und das Laden nimmt den Merker weg) und „eingerichtet“ (äußerer Ring). */
export function needsList(state, role = 'admin') {
  return (state === 'restored' && role !== 'member') || state === 'ready';
}

/**
 * Was die Anzeige zeigt; null, solange nichts bekannt ist (Einstellungen nicht geladen, älterer Server ohne Zustand und
 * ohne Beispielhaushalt).
 * @param {object} o
 * @param {{state?: string, basics_done?: number, basics_total?: number}|null} [o.hs]  household_state
 * @param {boolean} [o.demo]       öffentliche Demo
 * @param {string|null} [o.persona]  Beispielhaushalt der öffentlichen Demo
 * @param {{persona?: string}|null} [o.marker]  demo_household (Markierung Beispielhaushalt auf dem Server)
 * @param {string} [o.role]        Rolle dieser Sitzung
 * @param {{active?: boolean, known?: boolean, done?: number, total?: number}|null} [o.restore]  deriveSteps().restore
 * @param {{group: string, done: number, total: number}|null} [o.stage]  stageOf()
 * @param {boolean} [o.hidden]     Liste auf der Übersicht ausgeblendet
 * @returns {{state: string, admin: boolean, count: {done: number, total: number}|null, ring: number|null,
 *            outer: {group: string, done: number, total: number, ring: number}|null, quiet: boolean, persona: string|null}|null}
 */
export function householdView({ hs = null, demo = false, persona = null, marker = null, role = 'admin', restore = null, stage = null, hidden = false } = {}) {
  const admin = role !== 'member';
  const state = demo ? 'demo' : HS_STATES.includes(hs?.state) ? hs.state : marker ? 'demo' : null;
  if (!state) return null;
  const base = { state, admin, count: null, ring: null, outer: null, quiet: false, persona: null };
  if (state === 'demo') return { ...base, persona: (demo ? persona : marker?.persona) || 'showcase' };
  // neu: ein leerer Ring und „Neu“ statt „Einrichtung 0 von 8“
  if (state === 'new') return { ...base, ring: 0 };
  if (state === 'setup') {
    const count = { done: num(hs?.basics_done), total: num(hs?.basics_total) };
    return { ...base, count, ring: share(count.done, count.total), quiet: !!hidden };
  }
  if (state === 'ready') return { ...base, ring: 1, outer: stage ? { ...stage, ring: share(stage.done, stage.total) } : null };
  // wieder in Betrieb: die Zahl nur für Verwalter und nur mit vollem Stand der Liste (sonst fehlen Punkte)
  const counted = admin && !!restore?.active && !!restore.known && num(restore.total) > 0;
  return counted ? { ...base, count: { done: num(restore.done), total: num(restore.total) }, ring: share(restore.done, restore.total) } : base;
}
