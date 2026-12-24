#!/usr/bin/env node
/* =========================================================================
   build-personas.mjs — Beispielhaushalte je Persona (F1018, v3.2.0).

   Neben dem „Schaufenster“ (demo-data/energietracker-demo-backup.json, alle
   Verbrauchsarten auf einmal) je ein Haushalt, wie ihn der
   Einrichtungsassistent und die öffentliche Demo zeigen:

     mieterin             Stadtwohnung zur Miete: Strom mit eigenem Vertrag,
                          Heizwärme laut monatlicher Verbrauchsinfo, Warm- und
                          Kaltwasser, Mietverhältnis mit Nebenkostenabrechnungen
     etw-fernwaerme       Eigentumswohnung mit eigenem Fernwärmevertrag
                          (Leistungs- und Messpreis) und Versorgerrechnung
     eigenheim-klassisch  Einfamilienhaus mit Gasheizung, Garten-Subzähler,
                          Vertragswechsel und Terminen
     eigenheim-modern     Wärmepumpe mit eigenem Tarif, PV mit Speicher,
                          Wallbox, dynamischer Schattenvertrag
     wohnung-balkonkraftwerk  v3.15.0 (F1052) — Wohnung zur Miete mit
                          Balkonkraftwerk ohne Einspeisezähler, Erzeugung als
                          Tagesstände aus Home Assistant, Anschaffungspreis

   Erzeugt statt von Hand gepflegt: Die Werte folgen aus einem Tagesmodell —
   Heizen nach Heizgradtagen der Demo-Temperaturen (gleicher Ort; seit v3.14.0
   in den zwei Eigenheimen nach eigener Physik, s. „eigene Physik der zwei
   Eigenheime“), Strom mit Jahreszeitenverlauf, PV nach Monat und Wetter,
   Speicher als Tagesbilanz — mit festem Seed. Jeder Lauf schreibt dieselben
   Dateien. Abrechnungen, Rechnungen und Sonderzahlungen rechnet das Skript
   aus denselben Tageswerten nach, damit sie zu den Ständen passen.

     node tools/build-personas.mjs           # schreibt demo-data/personas/<id>.json
     node tools/build-personas.mjs --check   # vergleicht nur, Exit 1 bei Abweichung
     node tools/build-personas.mjs --variante <name> <ausgabe.json>   # v3.15.0 — Variante für „gleich“ (s. VARIANTEN)

   Demohaus (W2-106, D1) — dazu demo-data/demohaus/: der Haushalt des
   Demohauses (Grundlage eigenheim-modern, dazu Wasser) in drei Fassungen für
   Energietracker, Home Assistant und evcc samt Wahrheit (s. demohaus()); kein
   Beispielhaushalt der App; dazu viertelstunden.json (Nachtrag B). Auf heute
   richtet tools/demohaus.mjs aus.

   v3.14.0 (Nachtrag A2) — dazu tests/fixtures/baseline-strength/cases.json:
   das Gashaus mit verschiedener Stärke des Hydraulischen Abgleichs (Testfälle
   zum Vorher-nachher-Vergleich, s. baselineCases), keine Datei der Demo.

   Format wie ein Export (BackupService): backup_version 3.0, alle Töpfe aller
   Verbrauchsarten, auch leere — ein Import ersetzt so den ganzen Haushalt,
   auch die Arten, die die Persona nicht nutzt. Zeitraum: drei Jahre bis zum
   Exportstand des Demo-Backups; DemoDataAligner schreibt beim Import bis heute
   fort. Alle Namen sind erfunden, die Marktlokations-IDs synthetisch. Neue
   Texte brauchen einen Eintrag in demo-data/translations.json — das Skript
   nennt fehlende, DemoDataTranslatorTest prüft sie.

   v3.5.0 (N1026) — dazu je Haushalt: Verlauf „Erledigt“ (activity, erfundene
   Personen), Termine mit Zuständigkeit (assignee), Versorgerrechnungen wie die
   App sie nachrechnet (bills) und eine beendete Periode ohne Rechnung
   (F1029; wo nötig mit Stichtag relativ zu heute über demo_align),
   Folgeverträge; im Haushalt mit Sonnenstrom Viertelstunden, die je
   Viertelstunde aufgehen (dispatchDay). Außerdem ergänzt das Skript das
   Schaufenster um dieselben Anwendungsfälle (showcase()) — Backup und
   Verzeichnisform, alles andere bleibt byte-gleich.
   ========================================================================= */

import { createHash } from 'node:crypto';
import { execFileSync } from 'node:child_process';   // v3.7.0 — Belegprüfung des Beispieldokuments (tools/inbox-sample.php)
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const OUT_DIR = join(ROOT, 'demo-data', 'personas');
const CHECK = process.argv.includes('--check');

/** Version, mit der die Personas kamen (app_version im Backup). */
const PERSONA_VERSION = '3.2.0';

/** Reihenfolge wie Utilities::keys() bzw. BackupService::UTILITY_POTS (PersonaDemoTest prüft beides). */
const UTILITIES = ['gas', 'strom', 'wasser', 'fernwaerme', 'heizoel', 'pellets', 'pv_einspeisung', 'pv_erzeugung', 'waerme'];
const POTS = ['meters', 'readings', 'contracts', 'deliveries', 'meter_groups', 'periods', 'bills'];

/** Felder, die DemoDataTranslator übersetzt (DemoDataTranslator::FIELDS). */
const TEXT_FIELDS = ['name', 'notes', 'note', 'reason', 'label', 'tariff_name', 'shadow_label', 'title'];

const readJson = (rel) => JSON.parse(readFileSync(join(ROOT, rel), 'utf8'));
const DEMO = readJson('demo-data/energietracker-demo-backup.json');
const SCHEMA = (readFileSync(join(ROOT, 'src/Storage/Migrator.php'), 'utf8').match(/SCHEMA_VERSION = '([\d.]+)'/) || [])[1];
if (!SCHEMA) throw new Error('Schema-Version nicht gefunden (src/Storage/Migrator.php)');

// ── Datum (UTC, ohne Sommerzeit-Sprünge) ─────────────────────────────────

const toDate = (s) => new Date(s + 'T00:00:00Z');
const isoOf = (d) => d.toISOString().slice(0, 10);
function addDays(s, n) { const d = toDate(s); d.setUTCDate(d.getUTCDate() + n); return isoOf(d); }
function addMonths(s, n) { const d = toDate(s.slice(0, 8) + '01'); d.setUTCMonth(d.getUTCMonth() + n); return isoOf(d); }
const daysBetween = (a, b) => Math.round((toDate(b) - toDate(a)) / 86400000);
/**
 * Börsenstrompreise Day-Ahead DE-LU, Monatsmittel in ct/kWh — Quelle:
 * Bundesnetzagentur | SMARD.de, CC BY 4.0 (abgerufen 2026-10-09 über „Von SMARD
 * laden“). Für den Dynamik-Check im Haushalt „Eigenheim modern“.
 */
const SMARD_MONTHLY = {
  '2023-01': 11.783, '2023-02': 12.831, '2023-03': 10.252, '2023-04': 10.074, '2023-05': 8.172, '2023-06': 9.476,
  '2023-07': 7.761, '2023-08': 9.432, '2023-09': 10.072, '2023-10': 8.738, '2023-11': 9.112, '2023-12': 6.852,
  '2024-01': 7.657, '2024-02': 6.134, '2024-03': 6.47, '2024-04': 6.236, '2024-05': 6.721, '2024-06': 7.289,
  '2024-07': 6.77, '2024-08': 8.205, '2024-09': 7.831, '2024-10': 8.61, '2024-11': 11.391, '2024-12': 10.832,
  '2025-01': 11.414, '2025-02': 12.852, '2025-03': 9.473, '2025-04': 7.794, '2025-05': 6.734, '2025-06': 6.399,
  '2025-07': 8.78, '2025-08': 7.699, '2025-09': 8.351, '2025-10': 8.44, '2025-11': 10.188, '2025-12': 9.347,
  '2026-01': 11.009, '2026-02': 9.658, '2026-03': 9.929, '2026-04': 7.852, '2026-05': 9.754,
};
/**
 * v3.3.0 (F1021) — § 14a Modul 3 im Haushalt mit Wärmepumpe: Netzentgelt
 * (Arbeitspreis) Standard 8,1 ct, Niedrigtarif 00–06 Uhr ganzjährig 2,4 ct,
 * Hochtarif 17–20 Uhr im ersten und vierten Quartal 11,9 ct (erfundene Werte
 * in der Größenordnung veröffentlichter Preisblätter).
 */
const GRID_TOU = {
  standard_ct: 8.1,
  windows: [
    { quarters: [1, 2, 3, 4], from: '00:00', to: '06:00', ct: 2.4 },
    { quarters: [1, 4], from: '17:00', to: '20:00', ct: 11.9 },
  ],
};
/** Börsenpreise 2025 je Viertelstunde (SMARD, CC BY 4.0) — Quelle für die Beispieldaten. */
const SMARD_QH_2025 = JSON.parse(readFileSync(join(dirname(fileURLToPath(import.meta.url)), '..', 'demo-data', 'sources', 'smard-day-ahead-de-lu-2025-qh.json'), 'utf8'));

/** Beginn der Sommerzeit (UTC) — letzter Sonntag im März/Oktober, 01:00 UTC. */
const dstUtc = (y, m) => { const d = new Date(Date.UTC(y, m, 0)); d.setUTCDate(d.getUTCDate() - d.getUTCDay()); d.setUTCHours(1); return d.getTime() / 1000; };
const berlinAt = (ts) => {
  const y = new Date(ts * 1000).getUTCFullYear();
  const off = ts >= dstUtc(y, 3) && ts < dstUtc(y, 10) ? 7200 : 3600;
  const l = new Date((ts + off) * 1000);
  return { day: l.toISOString().slice(0, 10), hour: l.getUTCHours(), minute: l.getUTCHours() * 60 + l.getUTCMinutes(), off };
};
/** Plätze eines Jahres (1.1. 00:00 MEZ bis 1.1. 00:00 MEZ) mit Ortszeit je Platz. */
const yearSlots = (year) => {
  const start = Date.UTC(year - 1, 11, 31, 23) / 1000;
  const n = (Date.UTC(year, 11, 31, 23) / 1000 - start) / 900;
  return { start, n, clock: Array.from({ length: n }, (_, i) => ({ ts: start + i * 900, ...berlinAt(start + i * 900) })) };
};

/**
 * Viertelstundenreihen eines Jahres wie IntervalService sie ablegt: Index
 * {series, samples} und je Reihe {id, kind, year, step, start, values}. Eine
 * Reihe aus Tageswerten verteilt jeden Tag nach `shape(stunde)`, eine aus
 * `slots` übernimmt UTC-Viertelstunde → kWh, eine mit `values` ist fertig
 * gerechnet (je Platz des Jahres).
 */
function intervalSeries(year, defs) {
  const { start, n, clock } = yearSlots(year);
  const isoAt = (ts) => { const c = berlinAt(ts); const l = new Date((ts + c.off) * 1000).toISOString().slice(0, 19); return `${l}${c.off === 7200 ? '+02:00' : '+01:00'}`; };
  const series = [], files = {};
  const add = (meta, values, unit, decimals) => {
    const filled = values.reduce((k, v) => k + (v === null ? 0 : 1), 0);
    const first = values.findIndex(v => v !== null);
    let last = -1; for (let i = values.length - 1; i >= 0; i--) if (values[i] !== null) { last = i; break; }
    const vals = values.map(v => (v === null ? null : round(v, decimals)));
    files[meta.id] = { id: meta.id, kind: meta.kind, year, step: 900, start: isoAt(start), values: vals };
    series.push({ ...meta, unit, year, step: 900, slots: n, filled,
      from: first >= 0 ? isoAt(start + first * 900) : null, to: last >= 0 ? isoAt(start + (last + 1) * 900) : null,
      source: meta.kind === 'price' ? 'smard' : 'import', updated_at: EXPORTED_AT });
  };
  for (const d of defs) {
    let values;
    if (d.values) {
      values = d.values;
    } else if (d.slots) {
      values = clock.map((_, i) => d.slots.get(start + i * 900) ?? 0);
    } else {
      const wsum = new Map();
      clock.forEach(c => wsum.set(c.day, (wsum.get(c.day) ?? 0) + d.shape(c.hour)));
      values = clock.map(c => { const w = wsum.get(c.day); return w > 0 ? (d.daily.get(c.day) ?? 0) * d.shape(c.hour) / w : 0; });
    }
    const id = `e-${d.utility}-${d.meter}-${year}`.replace(/[^A-Za-z0-9_.-]/g, '-').toLowerCase();
    add({ id, kind: 'energy', utility: d.utility, meter_id: d.meter }, values, 'kWh', 4);
  }
  if (SMARD_QH_2025.year === year && SMARD_QH_2025.values.length === n) {
    add({ id: `p-de-lu-${year}`, kind: 'price', area: 'DE-LU' }, SMARD_QH_2025.values, 'ct/kWh', 3);
  }
  return { index: { series, samples: {} }, files };
}
const daysInMonth = (ym) => new Date(Date.UTC(+ym.slice(0, 4), +ym.slice(5, 7), 0)).getUTCDate();
const doy = (s) => daysBetween(s.slice(0, 4) + '-01-01', s);
function* days(from, toExcl) { for (let d = from; d < toExcl; d = addDays(d, 1)) yield d; }
function months(from, toExcl) { const out = []; for (let m = from.slice(0, 8) + '01'; m < toExcl; m = addMonths(m, 1)) out.push(m.slice(0, 7)); return out; }
const compact = (s) => s.replaceAll('-', '');
/** Versatz Europe/Berlin an einem Tag: Sommerzeit vom letzten Sonntag im März bis zum letzten im Oktober. */
const lastSunday = (y, m) => { const d = new Date(Date.UTC(y, m, 0)); d.setUTCDate(d.getUTCDate() - d.getUTCDay()); return isoOf(d); };
const berlinOffset = (d) => d >= lastSunday(+d.slice(0, 4), 3) && d < lastSunday(+d.slice(0, 4), 10) ? '+02:00' : '+01:00';

// Zeitraum: drei Jahre bis zum Exportstand der Haupt-Demo
const EXPORTED_AT = DEMO.exported_at;
const END = EXPORTED_AT.slice(0, 10);              // letzter Tag mit Daten
const END_EXCL = addDays(END, 1);
const START = addMonths(END_EXCL, -36);              // erster Stand
const TEMPS = DEMO.temperatures;
const SIM_START = Object.keys(TEMPS).sort()[0];      // Tagesmodell ab dem ersten Temperaturtag
for (const d of days(SIM_START, END_EXCL)) {
  if (!TEMPS[d]) throw new Error(`Temperatur fehlt für ${d}`);
}

// ── Zufall mit festem Seed ───────────────────────────────────────────────

function hex(text, len) { return createHash('sha256').update(text).digest('hex').slice(0, len); }
/** mulberry32 — je Reihe ein eigener Strom, damit eine Änderung die anderen nicht verschiebt. */
function seeded(text) {
  let a = parseInt(hex(text, 8), 16);
  return () => {
    a = (a + 0x6D2B79F5) | 0;
    let t = Math.imul(a ^ (a >>> 15), 1 | a);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}
const gauss = (rand) => Math.sqrt(-2 * Math.log(Math.max(rand(), 1e-12))) * Math.cos(2 * Math.PI * rand());
const between = (rand, a, b) => a + (b - a) * rand();
const clamp = (x, lo, hi) => Math.min(hi, Math.max(lo, x));
const round = (x, d = 2) => { const f = 10 ** d; return Math.round(x * f) / f; };
const ceilTo = (x, step) => Math.ceil(x / step) * step;

// ── Tagesmodell ──────────────────────────────────────────────────────────

const temp = (d) => TEMPS[d].avg;
/** Heizgradtage zur Heizgrenze 15 °C, wie die App sie zählt (hdd_base_temp). */
const hdd = (d) => Math.max(0, 15 - temp(d));
/** Jahreszeit: 1 ± amp, Maximum Mitte Januar. */
const season = (d, amp) => 1 + amp * Math.cos(2 * Math.PI * (doy(d) - 15) / 365.25);
const inRanges = (d, ranges) => ranges.some(([a, b]) => d >= a && d <= b);
const AVG_HDD_YEAR = (() => {
  let s = 0, n = 0;
  for (const d of days(START, END_EXCL)) { s += hdd(d); n++; }
  return s / n * 365.25;
})();

/** Tagesreihe Datum → Wert über den ganzen Modellzeitraum. */
function series(fn) { const s = new Map(); for (const d of days(SIM_START, END_EXCL)) s.set(d, fn(d)); return s; }
function sum(s, from, toExcl) { let t = 0; for (const d of days(from, toExcl)) t += s.get(d) ?? 0; return t; }
/** Reihe so skalieren, dass das Jahresmittel im Datenzeitraum `annual` ist. */
function scaleTo(s, annual) {
  const f = annual / (sum(s, START, END_EXCL) / daysBetween(START, END_EXCL) * 365.25);
  for (const [d, v] of s) s.set(d, v * f);
  return s;
}
const add = (...ss) => series(d => ss.reduce((t, s) => t + (s.get(d) ?? 0), 0));

// ── v3.14.0 (Paket A2, E3) — eigene Physik der zwei Eigenheime ───────────
//
// Bis v3.13 folgte die Heizung jedes Haushalts dem Modell der App (Konstante × Heizgradtage bei 15 °C).
// Auswertungen, die man daran prüft, bestätigen nur sich selbst. „Eigenheim klassisch“ (Gas) und „Eigenheim
// modern“ (Wärmepumpe) rechnen deshalb mit einer eigenen, einfachen Physik, ohne Rechnung und Konstanten der App
// (die übrigen Haushalte bleiben, wie sie sind; geteilt sind nur die Temperaturen und die Einstrahlung RAD):
//
//   Gebäude     Wärmeverlust UA × (Innentemperatur − wirksame Außentemperatur); die wirksame Temperatur folgt
//               der Außentemperatur träge (Speichermasse). Davon ab gehen innere Gewinne und die Sonne durch die
//               Fenster (Einstrahlung des Tags), genutzt nach dem Verhältnis Gewinn zu Verlust (Ausnutzungsgrad
//               wie in DIN EN ISO 13790). Die Heizgrenze ist nicht gesetzt: Sie ergibt sich, wo die Gewinne den
//               Verlust decken, und wandert mit der Sonne (im Frühjahr tiefer als im Winter).
//   Gastherme   Nutzungsgrad auf den Brennwert nach der Rücklauftemperatur der Heizkurve: Je kälter es ist, desto
//               wärmer der Rücklauf und desto weniger kondensiert das Abgas.
//   Wärmepumpe  Leistungszahl als fester Anteil des Carnot-Werts zwischen Vorlauf (Heizkurve der
//               Fußbodenheizung) und Außenluft, um den Gefrierpunkt etwas weniger (Abtauen); Warmwasser auf
//               höherer Temperatur mit eigener Leistungszahl.
//   Warmwasser  und Kochen getrennt, je Tag gleich viel (linear über die Tage), weniger bei Abwesenheit.
//
// Jede Reihe hat ihren eigenen Zufall (eigener Schlüssel für seeded); kein anderer Haushalt verrutscht.

/** Wirksame Außentemperatur je Tag: geglättet mit dem Anteil `lag` des Vortags (Speichermasse des Hauses). */
function effectiveTemps(lag) {
  const out = new Map();
  let te = null;
  for (const d of days(SIM_START, END_EXCL)) { te = te === null ? temp(d) : (1 - lag) * temp(d) + lag * te; out.set(d, te); }
  return out;
}
/** Ausnutzungsgrad der Gewinne bei Verhältnis Gewinn/Verlust `g` und Zeitkonstante `tauH` in Stunden (DIN EN ISO 13790). */
function gainUse(g, tauH) {
  const a = 1 + tauH / 15;
  if (Math.abs(g - 1) < 1e-6) return a / (a + 1);
  return (1 - g ** a) / (1 - g ** (a + 1));
}
/**
 * Raumwärme je Tag (kWh) eines Hauses `H` = {room(d) Innentemperatur °C, uaWPerK, internalKwh je Tag, solarM2
 * wirksame Fensterfläche, tauH, away}, wirksame Außentemperatur `te` (effectiveTemps), eigener Zufall `rand`
 * (Wind, Lüften, Gewohnheiten).
 */
function spaceHeat(H, te, rand, noise) {
  return series(d => {
    const loss = H.uaWPerK * (H.room(d) - te.get(d)) * 24 / 1000;
    const gains = H.internalKwh * (inRanges(d, H.away) ? 0.4 : 1) + H.solarM2 * RAD.get(d);
    const g = loss > 0 ? gains / loss : Infinity;
    const heat = g > 20 ? 0 : Math.max(0, loss - gainUse(g, H.tauH) * gains);
    return heat * Math.max(0, 1 + noise * gauss(rand));
  });
}
/**
 * Heizkurve: Vor- und Rücklauf bei wirksamer Außentemperatur `t`, linear zwischen Innentemperatur `room` (kein
 * Bedarf) und dem Auslegungsfall `design` = [Außentemperatur, Vorlauf, Spreizung]; `minFlow` = Fußpunkt.
 */
function heatingCurve(t, room, [tDesign, flowDesign, spreadDesign], minFlow = 0) {
  const x = clamp((room - t) / (room - tDesign), 0, 1.2);
  const flow = Math.max(minFlow, room + (flowDesign - room) * x);
  return { flow, ret: flow - spreadDesign * x };
}
/** Nutzungsgrad einer Gas-Brennwerttherme auf den Brennwert: unter rund 25 °C Rücklauf am besten, darüber weniger Kondensation. */
const boilerEta = (ret) => clamp(0.95 - 0.004 * Math.max(0, ret - 25), 0.82, 0.95);
/**
 * Leistungszahl einer Luft-Wasser-Wärmepumpe: `eff` × Carnot zwischen Kondensation (Vorlauf + 3 K) und
 * Verdampfung (Außenluft − 6 K); zwischen −6 und +4 °C 7 % weniger (Abtauen bei feuchter Luft).
 */
function heatPumpCop(flow, tOut, eff = 0.45) {
  const tc = flow + 3, tv = tOut - 6;
  const cop = eff * (tc + 273.15) / Math.max(10, tc - tv) * (tOut > -6 && tOut < 4 ? 0.93 : 1);
  return clamp(cop, 1.6, 6.5);
}

// ── Viertelstunden: Sonnenlauf, Lastgang, Verteilung eines Tages ──────────
//
// v3.5.0 (N1026) — für den Tagesfilm (F1027) muss jede Viertelstunde für sich
// aufgehen: Erzeugung = selbst genutzt + Einspeisung + Laden, Hausverbrauch =
// Netzbezug + selbst genutzt + Entladen. Die Tagessummen bleiben die des
// Tagesmodells (damit die Viertelstunden zwischen zwei Ablesungen genau die
// Differenz der Stände ergeben); verteilt wird je Tag:
//
//   Erzeugung   nach Sonnenhöhe am Ort der Demo (Tageslänge und Mittag je
//               Datum), mit Wolkenrauschen — je trüber der Tag, desto unruhiger
//   Haushalt    Lastgang mit Morgen-, Mittags- und Abendspitze; ein Anteil folgt
//               der Sonne (Geräte mit Startzeit), so groß, dass genau der
//               Eigenverbrauch des Tagesmodells zusammenkommt
//   Wallbox     aus ihren Ladevorgängen
//   Speicher    lädt vom Überschuss ab dem Morgen (höchstens 4 kW), entlädt
//               nur ins Haus (nicht ins Auto, s. F1025), erst abends, dann in
//               den frühen Morgenstunden
//
// Netzbezug und Einspeisung fallen so nie in dieselbe Viertelstunde, der
// Speicher lädt und entlädt nie gleichzeitig.

const LAT = DEMO.settings.latitude * Math.PI / 180;
const LON = DEMO.settings.longitude;

// v3.13.0 (Paket sonne, C2) — Einstrahlung je Tag (Globalstrahlung, kWh/m²) für Schaufenster und Beispielhaushalte:
// Strahlung am Rand der Atmosphäre (Breite der Demo, Tag des Jahres) × Klarheitsindex mit Jahresgang (Winter trüber)
// und trägem Wetterrauschen, fester Seed. Erfunden, 1.030 bis 1.090 kWh/m² im Jahr wie in Mitteldeutschland. Die
// PV-Erzeugung der Personas folgt ihr (nicht umgekehrt), so rechnet die Saldo-Karte der Einspeisung nach der Sonne.
const RAD = (() => {
  const rr = seeded('rad');
  const out = new Map();
  let ar = 0;
  for (const d of Object.keys(TEMPS).sort()) {
    const n = doy(d);
    const decl = 23.45 * Math.PI / 180 * Math.sin(2 * Math.PI * (284 + n) / 365);
    const ws = Math.acos(clamp(-Math.tan(LAT) * Math.tan(decl), -1, 1));
    const dr = 1 + 0.033 * Math.cos(2 * Math.PI * n / 365);
    const h0 = 24 / Math.PI * 1.367 * dr * (ws * Math.sin(LAT) * Math.sin(decl) + Math.cos(LAT) * Math.cos(decl) * Math.sin(ws));
    ar = 0.55 * ar + 0.835 * gauss(rr);
    const kt = clamp(0.42 + 0.09 * Math.cos(2 * Math.PI * (n - 172) / 365.25) + 0.15 * ar, 0.06, 0.76);
    out.set(d, round(h0 * kt, 3));
  }
  return out;
})();
/** Die Temperaturen der Demo mit der Einstrahlung je Tag (`rad`, s. RAD). */
const TEMPS_RAD = Object.fromEntries(Object.entries(TEMPS).map(([d, t]) => [d, { ...t, rad: RAD.get(d) }]));
/** Sinus der Sonnenhöhe in der Mitte einer Viertelstunde (Beginn in UTC-Sekunden). */
function sunSin(ts) {
  const t = new Date((ts + 450) * 1000);
  const n = Math.floor((t.getTime() - Date.UTC(t.getUTCFullYear(), 0, 1)) / 86400000) + 1;
  const decl = 23.44 * Math.PI / 180 * Math.sin(2 * Math.PI * (284 + n) / 365);
  const b = 2 * Math.PI * (n - 81) / 364;
  const eot = 9.87 * Math.sin(2 * b) - 7.53 * Math.cos(b) - 1.5 * Math.sin(b);   // Zeitgleichung (min)
  const solarMin = t.getUTCHours() * 60 + t.getUTCMinutes() + t.getUTCSeconds() / 60 + 4 * LON + eot;
  const ha = (solarMin / 4 - 180) * Math.PI / 180;
  return Math.sin(LAT) * Math.sin(decl) + Math.cos(LAT) * Math.cos(decl) * Math.cos(ha);
}
/** Haushalt ohne Wallbox: Gewicht je Stunde (Ortszeit), dazwischen linear. */
const HOUSE_HOURLY = [0.42, 0.38, 0.36, 0.35, 0.36, 0.42, 0.7, 1.15, 1.25, 1.0, 0.88, 0.92,
  1.05, 0.95, 0.85, 0.85, 0.95, 1.25, 1.6, 1.7, 1.55, 1.3, 0.95, 0.62];
const houseAt = (minute) => {
  const x = minute / 60 + 0.125 - 0.5;   // Mitte der Viertelstunde, Stützstellen in der Stundenmitte
  const i = Math.floor(x), f = x - i;
  return HOUSE_HOURLY[(i + 24) % 24] * (1 - f) + HOUSE_HOURLY[(i + 25) % 24] * f;
};
/** Leistungsgrenze des Speichers je Viertelstunde (4 kW). */
const BATTERY_SLOT_KWH = 1.0;

/**
 * Ein Tag in Viertelstunden. `slots`: [{ts, minute}] des Tages; Tageswerte G
 * (Erzeugung), H (Haushalt ohne Wallbox), D (selbst genutzt), C (geladen),
 * X (entladen); `ev(ts)` die Wallbox je Viertelstunde. Liefert je Platz gen,
 * feed, charge, discharge, grid (Netzbezug des Haushaltszählers) und die
 * Abweichungen, falls eine Tagessumme nicht unterzubringen war.
 */
function dispatchDay(slots, G, H, D, C, X, ev, rand) {
  const n = slots.length;
  // Erzeugung: Sonnenhöhe, Wolken als geglättetes Rauschen
  const clear = slots.map(s => Math.max(0, sunSin(s.ts) - 0.02) ** 1.15);
  const clearSum = clear.reduce((a, b) => a + b, 0);
  const amp = clamp(0.42 - 0.3 * (G / Math.max(1e-9, clearSum * 2.2)), 0.04, 0.38);
  let ar = 0;
  const cloud = slots.map(() => { ar = 0.85 * ar + 0.53 * gauss(rand); return Math.max(0.08, 1 + amp * ar); });
  const sunW = clear.map((c, i) => c * cloud[i]);
  const sunSum = sunW.reduce((a, b) => a + b, 0);
  const sun = sunW.map(w => (sunSum > 0 ? w / sunSum : 0));
  const gen = sun.map(s => G * s);
  // Haushalt: Lastgang mit Rauschen; der sonnengeführte Anteil a ergibt den Eigenverbrauch
  let nr = 0;
  const baseW = slots.map(s => { nr = 0.6 * nr + 0.8 * gauss(rand); return houseAt(s.minute) * Math.max(0.35, 1 + 0.18 * nr); });
  const baseSum = baseW.reduce((a, b) => a + b, 0);
  const base = baseW.map(w => w / baseSum);
  const evs = slots.map(s => ev(s.ts));
  // a > 0: ein Teil folgt der Sonne; a < 0: ein Teil liegt außerhalb der Sonnenstunden (werktags außer Haus)
  const peak = Math.max(1e-9, ...clear);
  const antiW = base.map((b, i) => b * (1 - clear[i] / peak));
  const antiSum = antiW.reduce((x, y) => x + y, 0);
  const anti = antiW.map(w => (antiSum > 0 ? w / antiSum : 0));
  const hhOf = (a) => base.map((b, i) => H * (a >= 0 ? (1 - a) * b + a * sun[i] : (1 + a) * b - a * anti[i]));
  const overlap = (a) => { const hh = hhOf(a); let t = 0; for (let i = 0; i < n; i++) t += Math.min(gen[i], hh[i] + evs[i]); return t; };
  let lo = -1, hi = 1, a;
  if (overlap(lo) >= D) a = lo;
  else if (overlap(hi) < D) a = hi;
  else { for (let k = 0; k < 40; k++) { const m = (lo + hi) / 2; if (overlap(m) >= D) hi = m; else lo = m; } a = hi; }
  const hh = hhOf(a);
  const full = overlap(a);
  // gekürzt wird nur, wenn selbst a = −1 mehr Überdeckung ergibt als das Tagesmodell vorsieht
  // (Lastspitzen innerhalb der Viertelstunde: Bezug und Einspeisung in derselben Viertelstunde)
  const scale = full > 0 && D / full < 0.9999 ? D / full : (full > 0 ? 1 : 0);
  const direct = hh.map((h, i) => Math.min(gen[i], h + evs[i]) * scale);
  const surplus = direct.map((d, i) => (gen[i] - d > 1e-7 ? gen[i] - d : 0));
  // vom Eigenverbrauch zuerst der Haushalt, der Rest ins Auto; der Speicher deckt nur den Haushalt
  const hhGap = direct.map((d, i) => Math.max(0, hh[i] - Math.min(d, hh[i])));
  // Laden: ab dem Morgen aus dem Überschuss
  const charge = new Array(n).fill(0);
  let rest = C;
  for (let i = 0; i < n && rest > 1e-12; i++) {
    const q = Math.min(surplus[i], BATTERY_SLOT_KWH, rest);
    charge[i] = q; rest -= q;
  }
  for (let i = 0; i < n && rest > 1e-12; i++) {        // Rest ohne Leistungsgrenze (sehr kurze Tage)
    const q = Math.min(surplus[i] - charge[i], rest);
    charge[i] += q; rest -= q;
  }
  const chargeShort = rest;
  // Entladen: abends nach dem letzten Überschuss, dann früh vor dem ersten, dann Lücken am Tag
  const firstSun = surplus.findIndex(s => s > 1e-9);
  let lastSun = -1; for (let i = n - 1; i >= 0; i--) if (surplus[i] > 1e-9) { lastSun = i; break; }
  const order = firstSun < 0 ? [...Array(n).keys()]
    : [...Array.from({ length: n - lastSun - 1 }, (_, k) => lastSun + 1 + k), ...Array.from({ length: firstSun }, (_, k) => k),
       ...Array.from({ length: lastSun - firstSun + 1 }, (_, k) => firstSun + k)];
  const discharge = new Array(n).fill(0);
  rest = X;
  for (const i of order) {
    if (rest <= 1e-12) break;
    if (charge[i] > 0) continue;
    const q = Math.min(hhGap[i], BATTERY_SLOT_KWH, rest);
    discharge[i] = q; rest -= q;
  }
  // Reicht der Haushalt allein nicht (Wintertage mit viel Eigenverbrauch am Tag),
  // deckt der Speicher den Rest des Abends, solange das Haus Strom braucht
  for (const i of order) {
    if (rest <= 1e-12) break;
    if (charge[i] > 0) continue;
    const q = Math.min(hh[i] + evs[i] - direct[i] - discharge[i], BATTERY_SLOT_KWH - discharge[i], rest);
    if (q > 0) { discharge[i] += q; rest -= q; }
  }
  const dischargeShort = rest;
  const feed = surplus.map((s, i) => Math.max(0, s - charge[i]));
  const grid = hh.map((h, i) => Math.max(0, h + evs[i] - direct[i] - discharge[i]));
  // Demohaus D1 — dazu Haushalt und Eigenverbrauch je Platz (Sonnenanteil der Ladevorgänge)
  return { gen, feed, charge, discharge, grid, hh, direct, a, scale, directShort: Math.max(0, D - full * scale), chargeShort, dischargeShort };
}

/** Ablesetage: rund um den Monatsersten, ein Tag für alle Zähler des Haushalts. */
function readingDates(rand) {
  const out = [START];
  for (let m = 1; m <= 36; m++) {
    let d = addDays(addMonths(START, m), Math.floor(between(rand, -3, 3)));
    if (d > END) d = END;
    if (d > out.at(-1)) out.push(d);
  }
  return out;
}
/** Monatserste (Fernauslesung, Kundenportal), dazu der Exporttag als letzter Stand. */
const monthStarts = () => [...months(START, END_EXCL).map(ym => ym + '-01'), END];

// ── Datensätze, Felder wie MeterService/ContractService/… sie anlegen ────

const CREATED = START;

function device(id, serial, installedOn) {
  return { id, serial, installed_on: installedOn, initial_counter: 0, removed_on: null, final_counter: null, reason: null };
}

function meter(id, name, icon, notes, dev, extra = {}) {
  return {
    id, name, icon, created_at: CREATED, active: true, notes,
    parent_meter_id: null, meter_group_id: null, external_id: null, baseline_events: [],
    ...extra,
    devices: [dev],
  };
}

/** Stände aus einer Tagesreihe: Stand am Morgen des Ablesetags. */
function readings(prefix, m, dates, s, start, decimals, notes = {}) {
  let c = start;
  let prev = dates[0];
  return dates.map(date => {
    c += sum(s, prev, date);
    prev = date;
    return {
      id: `r_${prefix}_${compact(date)}`, meter_id: m.id, device_id: m.devices[0].id, date,
      counter: round(c, decimals), price_cents: null, note: notes[date] ?? '', is_estimated: false, is_future: false,
    };
  });
}
/** Stand an einem Tag aus den gespeicherten (gerundeten) Ständen — wie die App, linear. */
function counterAt(rs, date) {
  for (let i = 1; i < rs.length; i++) {
    if (rs[i].date < date) continue;
    const a = rs[i - 1], b = rs[i];
    const span = daysBetween(a.date, b.date);
    return a.counter + (b.counter - a.counter) * (span ? daysBetween(a.date, date) / span : 1);
  }
  return rs.at(-1).counter;
}

const prices = (field, rows) => rows.map(([from, v]) => ({ from, [field]: v }));
const wp = (...rows) => prices('ct_per_kwh', rows);
const bp = (...rows) => prices('eur_per_month', rows);
const ap = (...rows) => prices('amount_eur', rows);

function specialPayment(key, date, kind, amount, note, newAdvance = null, advanceFrom = null) {
  return { id: 'sp_' + hex(key, 10), date, kind, amount_eur: round(amount, 2), note, new_advance_eur: newAdvance, advance_from: advanceFrom };
}

/** Vertrag (Gas, Strom, Fernwärme, Einspeisung) mit allen Feldern, die ContractService::create schreibt. */
function contract(id, meterId, provider, tariff, start, end, o = {}) {
  return {
    id, meter_id: meterId, provider, tariff_name: tariff, start, end, notes: o.notes ?? '',
    working_prices: o.wp ?? [], base_prices: o.bp ?? [], advance_payments: o.ap ?? [],
    bonuses: o.bonuses ?? [], special_payments: o.special ?? [],
    ...(o.extra ?? {}),
    is_shadow: o.shadow !== undefined, shadow_label: o.shadow ?? null,
    notice_period_months: o.notice ?? null, notice_period_days: null, notice_mode: o.noticeMode ?? null,
    auto_renews: o.renews ?? null, min_term_end: o.minTerm ?? null, price_guarantee_until: o.guarantee ?? null, signup_bonus_eur: null,
  };
}
/** v3.5.0 (N1026) — Ablesetage ohne den Tag nahe `around` (Lücke, etwa nach dem Urlaub). */
function withoutReading(dates, around) {
  const i = dates.reduce((best, d, k) => (Math.abs(daysBetween(d, around)) < Math.abs(daysBetween(dates[best], around)) ? k : best), 0);
  return { dates: dates.filter((_, k) => k !== i), before: dates[i - 1], after: dates[i + 1] };
}

/** Gültiger Eintrag einer datierten Liste: der späteste mit `from` ≤ Tag (TenancyService::validAt). */
const validAt = (list, date) => {
  let best = null;
  for (const e of list) if (e.from <= date && (best === null || e.from >= best.from)) best = e;
  return best;
};
const valueOn = (list, field, date) => validAt(list, date)?.[field] ?? null;
/** Abschlagsplan samt „mit Auswirkung“-Sonderzahlungen (ContractService::effectiveAdvanceSchedule). */
const advanceOn = (c, date) => valueOn([
  ...c.advance_payments,
  ...(c.special_payments ?? []).filter(s => s.new_advance_eur != null).map(s => ({ from: s.advance_from, amount_eur: s.new_advance_eur })),
], 'amount_eur', date);
const fixedPerMonth = (c, date) => (valueOn(c.base_prices, 'eur_per_month', date) ?? 0)
  + (c.capacity_kw ? c.capacity_kw * (valueOn(c.capacity_prices ?? [], 'eur_per_kw_year', date) ?? 0) / 12 : 0)
  + (valueOn(c.metering_prices ?? [], 'eur_per_year', date) ?? 0) / 12
  - (valueOn(c.grid_reduction ?? [], 'eur_per_year', date) ?? 0) / 12;

/**
 * Abrechnung eines Vertrags über ganze Monate [from, toExcl): Arbeitspreis je
 * Tag, feste Kosten und Abschläge je Monat, Boni im Zeitraum. `kwhOf(a, b)`
 * liefert die Menge eines Abschnitts. Positives Ergebnis = Nachzahlung.
 */
function settle(c, kwhOf, from, toExcl) {
  let kwh = 0, energy = 0, fixed = 0, advances = 0;
  for (const ym of months(from, toExcl)) {
    const a = ym + '-01', b = addMonths(a, 1);
    const cuts = [...new Set([a, ...c.working_prices.map(e => e.from).filter(d => d > a && d < b), b])].sort();
    for (let i = 0; i + 1 < cuts.length; i++) {
      const q = kwhOf(cuts[i], cuts[i + 1]);
      kwh += q;
      energy += q * valueOn(c.working_prices, 'ct_per_kwh', cuts[i]) / 100;
    }
    fixed += fixedPerMonth(c, a);
    advances += advanceOn(c, a) ?? 0;
  }
  const bonus = c.bonuses.filter(x => x.credit_date >= from && x.credit_date < toExcl).reduce((t, x) => t + x.amount_eur, 0);
  const cost = energy + fixed - bonus;
  return { kwh, energy, fixed, bonus, cost, advances, result: cost - advances };
}
/**
 * v3.5.0 (N1026) — Wasser über ganze Monate wie ConsumptionService::waterRowCosts:
 * Trinkwasser (Arbeits- und Grundpreis), Schmutzwasser nach Abzug des
 * Gartenzählers und Niederschlagswasser. v3.6.0 — seit die App das
 * Schmutzwasser mit Abzugszähler nachrechnet, gehört es zum Betrag (bis v3.5
 * ein Posten auf der Rechnung). `kwh` ist hier die Menge in m³.
 */
function waterSettle(c, haupt, abzug, from, toExcl) {
  let m3 = 0, energy = 0, fixed = 0, sewage = 0, advances = 0;
  for (const ym of months(from, toExcl)) {
    const a = ym + '-01', b = addMonths(a, 1);
    const q = haupt(a, b);
    m3 += q;
    energy += q * valueOn(c.trinkwasser.working_prices, 'ct_per_m3', a) / 100;
    const rate = validAt(c.niederschlagswasser.rates, a);
    fixed += (valueOn(c.trinkwasser.base_prices, 'eur_per_month', a) ?? 0) + (rate ? rate.eur_per_m2_year * rate.versiegelte_flaeche_m2 / 12 : 0);
    sewage += Math.max(0, q - abzug(a, b)) * valueOn(c.schmutzwasser.working_prices, 'ct_per_m3', a) / 100;
    advances += valueOn(c.advance_payments, 'amount_eur', a) ?? 0;
  }
  const cost = energy + sewage + fixed;
  return { kwh: m3, energy: energy + sewage, fixed, bonus: 0, cost, advances, result: cost - advances, sewage };
}

/** Jahresabrechnung als Sonderzahlung: Rückzahlung oder Nachzahlung, mit oder ohne neuen Abschlag. */
function settlementPayment(key, date, s, label, newAdvance = null, advanceFrom = null) {
  const refund = s.result < 0;
  const mit = newAdvance !== null;
  const kind = (refund ? 'rueckzahlung' : 'nachzahlung') + (mit ? '_mit' : '_ohne');
  const note = `${label} — ${refund ? 'Guthaben' : 'Nachzahlung'}${mit ? ', Abschlag angepasst' : ''}`;
  return specialPayment(key, date, kind, Math.abs(s.result), note, newAdvance, advanceFrom);
}

/** Termin; v3.5.0 (F1028) — `assignee`: zuständig (freier Name; die Demo hat keine Personen-IDs). */
function reminder(key, title, category, nextDue, recurrence, recurrenceMonths, lastDone, notes, assignee = null) {
  return { id: 'rem_' + hex(key, 8), title, category, next_due: nextDue, recurrence, recurrence_months: recurrenceMonths,
    last_done: lastDone, notes, active: true, ...(assignee ? { assignee } : {}) };
}

/** Marktlokations-ID mit Prüfziffer nach BDEW (MeterService::isValidMalo) — synthetisch. */
function malo(first10) {
  let odd = 0, even = 0;
  for (let i = 0; i < 10; i++) { if (i % 2 === 0) odd += +first10[i]; else even += +first10[i]; }
  return first10 + String((10 - ((odd + 2 * even) % 10)) % 10);
}

// ── v3.5.0 (N1026) — Versorgerrechnungen, Termine mit Zuständigkeit, Verlauf ──

/** Verbrauch zwischen zwei Tagen aus den Ständen, linear wie die App (BillService/billBreakdown). */
const linearKwh = (rs) => (a, b) => counterAt(rs, b) - counterAt(rs, a);
/** Gas: m³ aus den Ständen × Faktor des Abschnitts (geteilt an den Stichtagen der Faktoren). */
function gasLinearKwh(rs, factors) {
  const factorOn = (d) => factors.filter(f => f.from === null || f.from <= d).at(-1).kwh_per_m3;
  const cuts = factors.map(f => f.from).filter(Boolean);
  return (a, b) => {
    const pts = [...new Set([a, ...cuts.filter(c => c > a && c < b), b])].sort();
    let t = 0;
    for (let i = 0; i + 1 < pts.length; i++) t += (counterAt(rs, pts[i + 1]) - counterAt(rs, pts[i])) * factorOn(pts[i]);
    return t;
  };
}
const stamp = (date, hm) => `${date}T${hm}:00${berlinOffset(date)}`;

/**
 * Versorgerrechnung wie BillService sie ablegt. `s` ist die Abrechnung aus
 * settle() über denselben Zeitraum (mit linearen Mengen wie die App), so dass
 * „Rechnung prüfen“ passt; `o.items` sind Posten, die die App nicht nachbildet.
 */
function supplierBill(key, meterId, c, kind, from, toExcl, issuedOn, s, o = {}) {
  const items = o.items ?? [];
  const amount = round(s.cost + items.reduce((t, x) => t + x.amount_eur, 0), 2);
  const advances = round(s.advances, 2);
  return {
    id: 'b_' + hex(key, 12), meter_id: meterId,
    period_from: from, period_to: addDays(toExcl, -1), issued_on: issuedOn, kind,
    contract_id: c.id,
    ...(o.sp ? { special_payment_id: o.sp.id } : {}),
    invoice: { [o.water ? 'volume_m3' : 'energy_kwh']: round(s.kwh, o.water ? 2 : 1), amount_eur: amount,
      advances_paid_eur: advances, result_eur: round(amount - advances, 2) },
    items,
    co2: o.co2 ?? null,
    note: o.note ?? '',
    attachment_ids: [],
    created_at: stamp(addDays(issuedOn, o.enteredAfter ?? 2), '19:12'),
  };
}

/** Katalog der Oberfläche (deutsch) für die Momentaufnahme `title` im Verlauf. */
const DE = JSON.parse(readFileSync(join(ROOT, 'public', 'locales', 'de.json'), 'utf8'));
/** Schlüssel, die erst mit F1029 in den Katalog kommen — deutscher Ersatz für die Momentaufnahme. */
const TITLE_FALLBACK = {
  'calendar.event.billExpected': '{label}: Abrechnung erwartet ({provider})',
  'calendar.event.finalBillExpected': '{label}: Schlussrechnung erwartet ({provider})',
};
const deDate = (iso) => `${iso.slice(8, 10)}.${iso.slice(5, 7)}.${iso.slice(0, 4)}`;
function deTitle(key, params) {
  const raw = key.split('.').reduce((n, k) => (n && typeof n === 'object' ? n[k] : undefined), DE) ?? TITLE_FALLBACK[key];
  if (typeof raw !== 'string') throw new Error(`Katalogschlüssel fehlt: ${key}`);
  return raw.replace(/\{(\w+)\}/g, (_, k) => {
    const v = params[k];
    return typeof v === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(v) ? deDate(v) : String(v ?? '');
  });
}
const UTILITY_LABEL = Object.fromEntries(Object.entries(DE.utilityNames));

/**
 * Verlauf „Erledigt“ (F1024) eines Haushalts. Ein Eintrag wie ActivityService
 * ihn schreibt; Personen tragen eine erfundene ID (wie aus auth.json) und einen
 * Namen. Einträge zu Terminen verschiebt DemoDataAligner mit den Terminen
 * (relativ zu heute), alle anderen bleiben am Datum ihrer Daten (Verträge,
 * Rechnungen, Ablesungen, Abrechnungen, Empfehlungen zu einem Monat).
 */
function activityLog(P) {
  const out = [];
  const person = (name) => ({ type: 'person', id: 'u_' + hex(`${P}|person|${name}`, 8), name });
  const entry = (key, e) => {
    const by = e.by === 'auto' ? { type: 'auto', ...(e.reason ? { reason: e.reason } : {}) } : person(e.by);
    const x = {
      id: 'act_' + hex(`${P}|act|${key}`, 12), action: e.action,
      subject: e.subject, ref: e.ref,
      title_key: e.titleKey ?? null, params: e.params ?? {},
      title: e.title ?? deTitle(e.titleKey, e.params ?? {}),
      done_on: e.on, recorded_at: stamp(e.on, e.at ?? '19:05'),
      by, note: e.note ?? '',
      ...(e.reason ? { reason: e.reason } : {}),
      ...(e.revert ? { revert: e.revert } : {}),
      ...(e.undone ? { undone: { at: stamp(e.undone.on, e.undone.at ?? '19:20'), by: person(e.undone.by) } } : {}),
    };
    out.push(x);
    return x;
  };
  const occ = (uid, anchor) => `${uid}@${anchor}`;
  return {
    entries: out,
    /** Termin von Hand erledigt; `due` = Fälligkeit davor, `next` = danach. */
    reminder(r, on, by, o = {}) {
      const uid = 'reminder-' + r.id;
      return entry(`rem|${r.id}|${on}`, {
        action: 'done', on, by, note: o.note, at: o.at, undone: o.undone,
        subject: { kind: 'reminder', uid, occurrence: occ(uid, o.due) },
        ref: { reminder_id: r.id, category: r.category },
        titleKey: 'calendar.event.reminder', params: { title: r.title },
        revert: { type: 'reminder', id: r.id, before: { next_due: o.due, active: true, last_done: o.prev ?? null },
          after: { next_due: o.next, active: true, last_done: on } },
      });
    },
    /** Kündigungsstichtag von Hand erledigt, „gekündigt“: der Vertrag verlängert sich nicht. */
    cancelled(u, c, on, by, o = {}) {
      const uid = 'cancel_by-' + c.id;
      c.auto_renews = false;
      return entry(`cancel|${c.id}`, {
        action: 'done', on, by, note: o.note,
        subject: { kind: 'cancel_by', uid, occurrence: occ(uid, c.end) },
        ref: { utility: u, meter_id: c.meter_id, contract_id: c.id, cancelled: true },
        titleKey: 'calendar.event.cancelBy', params: { label: UTILITY_LABEL[u], provider: c.provider },
        revert: { type: 'contract_auto_renews', utility: u, id: c.id, before: null, after: false },
      });
    },
    /** Lückenloser Folgevertrag angelegt (ActivityService::successorRecorded). */
    successor(u, pred, succ, on, by, o = {}) {
      const uid = 'contract-' + pred.id;
      const reason = { key: 'activity.reason.successor', params: { provider: succ.provider, date: succ.start } };
      return entry(`succ|${pred.id}`, {
        action: 'auto_done', on, by, reason,
        subject: { kind: 'contract', uid, occurrence: occ(uid, o.renewed ? 'renewed' : pred.end) },
        ref: { utility: u, meter_id: pred.meter_id, contract_id: pred.id, successor_id: succ.id },
        titleKey: 'calendar.event.termEnd', params: { label: UTILITY_LABEL[u], provider: pred.provider },
      });
    },
    /** Versorgerrechnung erfasst — „Abrechnung erwartet“ erledigt (F1029, BillExpectedService). */
    bill(u, c, b, final, by) {
      const uid = `bill_expected-${c.id}-${b.period_to}`;
      return entry(`bill|${b.id}`, {
        action: 'auto_done', on: b.issued_on, by,
        reason: { key: 'activity.reason.bill', params: { date: b.period_to } },
        subject: { kind: 'bill_expected', uid, occurrence: occ(uid, b.period_to) },
        ref: { utility: u, meter_id: b.meter_id, contract_id: c.id, bill_id: b.id },
        titleKey: final ? 'calendar.event.finalBillExpected' : 'calendar.event.billExpected',
        params: { label: UTILITY_LABEL[u], provider: c.provider, from: b.period_from, until: b.period_to },
      });
    },
    /** Ablesung nach langer Pause erfasst (ActivityService::readingRecorded). */
    reading(u, m, prevLast, date, by) {
      const uid = `reading-${u}-${m.id}`;
      return entry(`read|${m.id}|${date}`, {
        action: 'auto_done', on: date, by, at: '08:40',
        reason: { key: 'activity.reason.reading', params: { date } },
        subject: { kind: 'reading_due', uid, occurrence: occ(uid, prevLast) },
        ref: { utility: u, meter_id: m.id },
        titleKey: 'calendar.event.readingDue', params: { label: UTILITY_LABEL[u], meter: m.name },
      });
    },
    /** Nebenkostenabrechnung erfasst (ActivityService::statementRecorded). */
    statement(t, s, by) {
      const uid = `tenancy_statement_due-${t.id}-${s.period_to}`;
      return entry(`stmt|${s.id}`, {
        action: 'auto_done', on: s.received_on, by,
        reason: { key: 'activity.reason.statement', params: { date: s.period_to } },
        subject: { kind: 'tenancy_statement_due', uid, occurrence: occ(uid, s.period_to) },
        ref: { tenancy_id: t.id, statement_id: s.id },
        titleKey: 'calendar.event.tenancyStatementDue', params: { label: t.label, period: s.period_to },
      });
    },
    /** Nebenkostenabrechnung nachträglich geändert (ActivityService::statementChanged, Aktion `updated`). */
    statementChanged(t, s, on, by) {
      const uid = `tenancy_statement-${s.id}`;
      return entry(`stmtchg|${s.id}|${on}`, {
        action: 'updated', on, by,
        subject: { kind: 'tenancy_statement', uid, occurrence: occ(uid, s.period_to) },
        ref: { tenancy_id: t.id, statement_id: s.id },
        titleKey: 'activity.changed.statement', params: { label: t.label, from: s.period_from, to: s.period_to },
      });
    },
    /** Lieferung bei niedrigem Bestand erfasst (ActivityService::deliveryRecorded). */
    delivery(u, m, del, prevLatest, by) {
      const uid = `tank_reorder-${u}-${m.id}`;
      return entry(`del|${del.id}`, {
        action: 'auto_done', on: del.date, by,
        reason: { key: 'activity.reason.delivery', params: { date: del.date } },
        subject: { kind: 'tank_reorder', uid, occurrence: occ(uid, prevLatest) },
        ref: { utility: u, meter_id: m.id, delivery_id: del.id },
        titleKey: 'calendar.event.tankReorder', params: { label: UTILITY_LABEL[u], meter: m.name },
      });
    },
    /**
     * Empfehlung ausgeblendet (ActivityService::dismissed), 30 Tage; Titel wie
     * die Empfehlung damals. `rule`/`ctx` wie RecommendationService (ID).
     */
    dismissed(rule, ctx, title, on, by, o = {}) {
      const id = ruleId(rule, ctx);
      const until = addDays(on, 30);
      const [utility, meterId, third] = ctx;
      return entry(`dismiss|${id}|${on}`, {
        action: 'dismissed', on, by, note: o.note, at: o.at, undone: o.undone, title,
        reason: { key: 'activity.reason.dismissed', params: { date: until } },
        subject: { kind: 'recommendation', uid: id, occurrence: occ(id, until) },
        ref: { recommendation_id: id, utility, meter_id: meterId, ...(rule === 'r6' ? { contract_id: third } : {}) },
        revert: { type: 'recommendation_dismiss', id, until },
      });
    },
  };
}
/** Stabile ID einer Empfehlung wie RecommendationService::ruleId. */
const ruleId = (rule, ctx) => `${rule}_${createHash('md5').update(rule + '|' + ctx.join('|')).digest('hex').slice(0, 12)}`;
/** Nächste Fälligkeit wie ReminderService::addMonths (Tag auf die Monatslänge geklemmt). */
function reminderNext(date, months) {
  const t = addMonths(date, months);
  return t.slice(0, 8) + String(Math.min(+date.slice(8, 10), daysInMonth(t.slice(0, 7)))).padStart(2, '0');
}

const BASE_SETTINGS = {
  hdd_base_temp: DEMO.settings.hdd_base_temp,
  location_name: DEMO.settings.location_name,
  latitude: DEMO.settings.latitude,
  longitude: DEMO.settings.longitude,
  weather_auto_fill: true,
};

// ═════════════════════════════════════════════════════════════════════════
// Mieterin — Stadtwohnung, 62 m², Zentralheizung (Gas) über die Nebenkosten
// ═════════════════════════════════════════════════════════════════════════

function mieterin() {
  const P = 'mieterin';
  const r = (k) => seeded(`${P}|${k}`);
  // v3.5.0 (N1026) — im September 2025 nach dem Urlaub nicht abgelesen: Lücke bis Oktober
  const gap = withoutReading(readingDates(r('dates')), '2025-09-01');
  const dates = gap.dates;
  const away = [['2023-08-12', '2023-08-26'], ['2024-07-27', '2024-08-10'], ['2024-12-23', '2024-12-27'], ['2025-08-02', '2025-08-16']];

  const rs = r('strom');
  const strom = scaleTo(series(d => season(d, 0.16) * (1 + 0.10 * gauss(rs)) * (inRanges(d, away) ? 0.35 : 1)), 1650);
  const rk = r('kalt'), rw = r('warm');
  const kalt = scaleTo(series(d => Math.max(0, 1 + 0.18 * gauss(rk)) * (inRanges(d, away) ? 0.04 : 1)), 27);
  const warm = scaleTo(series(d => Math.max(0, 1 + 0.22 * gauss(rw)) * (inRanges(d, away) ? 0.02 : 1) * season(d, 0.08)), 16);
  // Raumwärme: Heizgradtage, ab 2025 gut 5 % weniger (programmierbare Thermostate)
  const rh = r('heat');
  const heat = series(d => 4900 / AVG_HDD_YEAR * hdd(d) * Math.max(0, 1 + 0.06 * gauss(rh)) * (d >= '2025-01-01' ? 0.945 : 1));

  const mStrom = meter('m_strom_wohnung', 'Stromzähler Wohnung', '⚡', 'Zählerschrank im Treppenhaus',
    device('d_strom_wohnung', 'S-2021-384', '2021-06-14'), { malo_id: malo('5123456789') });
  const mKalt = meter('m_wasser_kalt', 'Kaltwasserzähler', '💧', 'Bad, unter dem Waschbecken',
    device('d_wasser_kalt', 'KW-2022-1187', '2022-03-08'));
  const mWarm = meter('m_wasser_warm', 'Warmwasserzähler', '💧', 'Bad, unter dem Waschbecken',
    device('d_wasser_warm', 'WW-2022-1188', '2022-03-08'), { role: 'warm' });
  const mHeat = meter('m_waerme_wohnung', 'Heizung laut Verbrauchsinfo', '♨️', 'Monatliche Verbrauchsinformation des Messdienstes',
    device('d_waerme_wohnung', null, '2022-04-01'), { capture: 'period' });

  // Monatswerte der Verbrauchsinfo samt Vergleichswerten (Vormonat, Vorjahresmonat, Durchschnittsnutzer)
  const rr = r('reference');
  const monthKwh = (ym) => sum(heat, ym + '-01', addMonths(ym + '-01', 1));
  const periods = [];
  const byYm = {};
  for (const ym of months(START, END_EXCL)) {
    const v = Math.round(monthKwh(ym));
    byYm[ym] = v;
    const prevYm = addMonths(ym + '-01', -1).slice(0, 7);
    const lastYear = addMonths(ym + '-01', -12).slice(0, 7);
    periods.push({
      id: 'p_' + hex(`${P}|period|${ym}`, 12), meter_id: mHeat.id,
      from: ym + '-01', to: addDays(addMonths(ym + '-01', 1), -1),
      value: v, value_unit: 'consumption', is_estimated: false, source: 'manual',
      reference: {
        prev_month: byYm[prevYm] ?? Math.round(monthKwh(prevYm)),
        prev_year_month: byYm[lastYear] ?? Math.round(v * between(rr, 1.03, 1.14)),
        average_user: Math.round(v * 1.16 * (1 + 0.04 * gauss(rr))),
      },
      note: '',
    });
  }

  // Mietverhältnis: Umlagen je Jahr (Grundsteuerreform 2025), Vorauszahlung aus den Abrechnungen
  const umlagen = {
    2024: { Grundsteuer: 168.4, 'Müllbeseitigung': 152.8, 'Straßenreinigung': 38.6, 'Gebäudeversicherung': 196.3, Hausreinigung: 214.5, Gartenpflege: 88.2, Allgemeinstrom: 41.7, Hauswart: 156 },
    2025: { Grundsteuer: 191.2, 'Müllbeseitigung': 158.4, 'Straßenreinigung': 38.6, 'Gebäudeversicherung': 212.9, Hausreinigung: 214.5, Gartenpflege: 88.2, Allgemeinstrom: 41.7, Hauswart: 156 },
  };
  const rates = {
    2024: { heat: 0.1468, warm: 11.2, cold: 2.31, sewage: 2.86, co2: 45 },
    2025: { heat: 0.1392, warm: 10.85, cold: 2.39, sewage: 2.94, co2: 55 },
  };
  const tid = 't_' + hex(`${P}|tenancy`, 12);
  const prepayments = [{ from: '2022-04-01', heating_eur_month: 75, operating_eur_month: 105 }];
  const statements = [];
  const statementPrices = [];
  const received = { 2024: ['2025-06-12', '2025-06-14T19:12:00+02:00', '2025-08-01', true], 2025: ['2026-05-20', '2026-05-23T10:41:00+02:00', '2026-07-01', false] };
  for (const year of [2024, 2025]) {
    const from = `${year}-01-01`, toExcl = `${year + 1}-01-01`;
    const heatKwh = months(from, toExcl).reduce((t, ym) => t + byYm[ym], 0);
    const warmM3 = round(sum(warm, from, toExcl), 2);
    const coldM3 = round(sum(kalt, from, toExcl), 2);
    const k = rates[year];
    // CO₂ des Gebäudes, auf die Wohnung entfallend (Heizung + Warmwasser, Kessel 88 %)
    const gasKwh = (heatKwh + 2.5 * warmM3 * 50) / 0.88;
    const emissions = round(gasKwh * 0.18139, 1);
    const kgM2 = round(emissions / 62, 1);
    const stages = [[12, 0], [17, 10], [22, 20], [27, 30], [32, 40], [37, 50], [42, 60], [47, 70], [52, 80], [Infinity, 95]];
    const stage = stages.findIndex(([upper]) => kgM2 < upper) + 1;
    const share = stages[stage - 1][1];
    const co2Cost = round(emissions / 1000 * k.co2 * 1.19, 2);
    const landlord = round(co2Cost * share / 100, 2);
    const heatGross = round(heatKwh * k.heat, 2);
    const positions = [
      { label: 'Heizkosten', category: 'heating', amount_eur: heatGross, consumption: heatKwh, unit: 'kWh' },
      { label: 'CO₂-Kostenanteil Vermieter', category: 'heating', amount_eur: -landlord },
      { label: 'Warmwasser', category: 'warm_water', amount_eur: round(warmM3 * k.warm, 2), consumption: warmM3, unit: 'm³' },
      { label: 'Kaltwasser', category: 'cold_water', amount_eur: round(coldM3 * k.cold, 2), consumption: coldM3, unit: 'm³' },
      { label: 'Abwasser', category: 'sewage', amount_eur: round((coldM3 + warmM3) * k.sewage, 2), consumption: round(coldM3 + warmM3, 2), unit: 'm³' },
      ...Object.entries(umlagen[year]).map(([label, eur]) => ({ label, category: 'operating', amount_eur: eur })),
    ];
    const total = round(positions.reduce((t, p) => t + p.amount_eur, 0), 2);
    const prepaid = round(months(from, toExcl).reduce((t, ym) => {
      const pp = validAt(prepayments, ym + '-15');
      return t + pp.heating_eur_month + pp.operating_eur_month;
    }, 0), 2);
    const heatCost = round(heatGross - landlord, 2);
    const heatingNext = heatCost + positions[2].amount_eur;
    const operatingNext = total - heatingNext;
    const [receivedOn, createdAt, nextFrom, booked] = received[year];
    const sid = 's_' + hex(`${P}|statement|${year}`, 12);
    const s = {
      id: sid, tenancy_id: tid, period_from: from, period_to: `${year}-12-31`, received_on: receivedOn,
      total_cost_eur: total, prepaid_eur: prepaid, result_eur: round(total - prepaid, 2),
      positions,
      heat: { consumption: heatKwh, unit: 'kWh', cost_eur: heatCost },
      new_prepayment: { from: nextFrom, heating_eur_month: ceilTo(heatingNext / 12, 1), operating_eur_month: ceilTo(operatingNext / 12, 1) },
      co2: { emissions_kg: emissions, cost_eur: co2Cost, landlord_amount_eur: landlord, stage, landlord_share_pct: share },
      booked, note: '', attachment_ids: [], created_at: createdAt,
    };
    statements.push(s);
    prepayments.push(s.new_prepayment);
    // Preise wie TenancyService::derivePrices, gültig ab dem Tag nach dem Zeitraum
    statementPrices.push({
      from: toExcl,
      heat_eur_per_kwh: round(heatCost / heatKwh, 4),
      warm_water_eur_per_m3: round(positions[2].amount_eur / warmM3, 4),
      cold_water_eur_per_m3: round((positions[3].amount_eur + positions[4].amount_eur) / coldM3, 4),
      source: 'statement', statement_id: sid,
    });
  }
  const fixedCosts = [
    ...Object.entries(umlagen[2024]).map(([label, eur]) => ({ from: '2022-04-01', label, eur_per_year: eur })),
    ...Object.entries(umlagen[2025]).filter(([label, eur]) => umlagen[2024][label] !== eur)
      .map(([label, eur]) => ({ from: '2025-01-01', label, eur_per_year: eur })),
  ];
  const tenancy = {
    id: tid, start: '2022-04-01', end: null, label: 'Wohnung 2. OG links', landlord: 'Wohnbau Musterstadt eG',
    notes: 'Heizung und Warmwasser über die Zentralheizung im Keller (Gas)',
    wohnflaeche_m2: 62, billing_anchor: '01-01',
    prepayments,
    prices: [{ from: '2022-04-01', heat_eur_per_kwh: 0.14, warm_water_eur_per_m3: 10.5, cold_water_eur_per_m3: 5, source: 'estimate' }, ...statementPrices],
    fixed_costs: fixedCosts,
    co2_own_appliances: false, co2_restriction: 'none',
    meter_ids: { heat: [mHeat.id], warm_water: [mWarm.id], cold_water: [mKalt.id] },
  };

  // Strom: eigener Liefervertrag, Abrechnungsjahr ab Oktober.
  // v3.5.0 (N1026) — Der erste Vertrag lief nach der Erstlaufzeit weiter und
  // endete mit dem Wechsel zum 01.10.2024 (Schlussrechnung erfasst); der zweite
  // ist mit Rechnung abgerechnet, die Verlängerung läuft seit dem 30.09.2026
  // weiter — ihre Jahresabrechnung steht noch aus („Abrechnung erwartet“).
  const stromReadings = readings('strom_wohnung', mStrom, dates, strom, 8214.3, 1);
  const kwhStrom = linearKwh(stromReadings);
  const c1 = contract('c_strom_basis', mStrom.id, 'Stadtwerke Musterstadt', 'Strom Basis 24', '2022-04-01', '2024-03-31', {
    wp: wp(['2022-04-01', 32.4], ['2023-01-01', 39.8]), bp: bp(['2022-04-01', 10.9], ['2023-01-01', 12.4]), ap: ap(['2022-04-01', 48], ['2023-01-01', 62]), notice: 1,
  });
  const st1 = settle(c1, kwhStrom, '2023-10-01', '2024-10-01');
  const sp1 = settlementPayment(`${P}|sp|strom-2024`, '2024-10-17', st1, 'Schlussrechnung Strom Basis 24');
  c1.special_payments.push(sp1);
  const c2 = contract('c_strom_online', mStrom.id, 'Beispiel-Energie', 'Strom Online 12', '2024-10-01', '2025-09-30', {
    wp: wp(['2024-10-01', 29.6]), bp: bp(['2024-10-01', 11.5]), ap: ap(['2024-10-01', 47]),
    bonuses: [{ credit_date: '2024-12-15', amount_eur: 60, type: 'neukunde', label: 'Neukundenbonus' }], notice: 1,
  });
  const st2 = settle(c2, kwhStrom, '2024-10-01', '2025-10-01');
  const sp2 = settlementPayment(`${P}|sp|strom-2025`, '2025-10-16', st2, 'Jahresabrechnung Strom');
  c2.special_payments.push(sp2);
  const c3 = contract('c_strom_online_2025', mStrom.id, 'Beispiel-Energie', 'Strom Online 12 — Verlängerung', '2025-10-01', '2026-09-30', {
    wp: wp(['2025-10-01', 31.2]), bp: bp(['2025-10-01', 11.9]), ap: ap(['2025-10-01', ceilTo(st2.cost / 12, 1)]), notice: 1,
    notes: 'Verlängert sich ohne Kündigung, danach monatlich kündbar', renews: true,
  });
  const bills = [
    supplierBill(`${P}|bill|strom-2024`, mStrom.id, c1, 'final', '2023-10-01', '2024-10-01', '2024-10-17', st1, { sp: sp1 }),
    supplierBill(`${P}|bill|strom-2025`, mStrom.id, c2, 'annual', '2024-10-01', '2025-10-01', '2025-10-16', st2, { sp: sp2 }),
  ];

  // Termine, zwei davon mit Zuständigkeit (F1028)
  const LENA = 'Lena';
  const remTarif = reminder(`${P}|rem|tarif`, 'Stromtarif vergleichen', 'custom', '2026-07-01', 'yearly', null, '2025-07-01', 'Vertrag läuft weiter und ist monatlich kündbar', LENA);
  const remNka = reminder(`${P}|rem|nka`, 'Nebenkostenabrechnung prüfen', 'custom', '2026-06-20', 'yearly', null, '2025-06-20', 'Belege beim Vermieter einsehen, Einwände innerhalb von zwölf Monaten');
  const remFridge = reminder(`${P}|rem|kuehlschrank`, 'Kühlschrank abtauen', 'custom', '2026-10-12', 'custom-months', 6, '2026-04-12', 'Eisschicht über 5 mm kostet Strom', LENA);
  const remSmoke = reminder(`${P}|rem|rauchmelder`, 'Rauchmelder-Wartung', 'custom', '2026-11-03', 'yearly', null, '2025-11-03', 'Termin hängt die Hausverwaltung im Treppenhaus aus', 'Hausverwaltung Krüger');

  return {
    id: P,
    settings: {
      ...BASE_SETTINGS,
      active_utilities: ['strom', 'wasser', 'waerme'],
      wohnverhaeltnis: 'miete', wohnflaeche_m2: 62, gebaeudetyp: 'whg', wasser_personen_anzahl: 1,
      baujahr: 1972,   // v3.15.0 (K3b, F7) — Werkstatt: Heizfläche aus dem Baujahr
      waerme_energietraeger: 'gas', warmwasser_energietraeger: 'waerme',
      billing_cycle_anchor_strom: '10-01',
      setup_persona: P,
    },
    reminders: [remTarif, remNka, remFridge, remSmoke],
    activity: (() => {
      const log = activityLog(P);
      // aus den Daten (bleiben an ihrem Datum)
      log.successor('strom', c1, c2, '2024-08-20', LENA, { renewed: true });
      log.bill('strom', c1, bills[0], true, LENA);
      log.successor('strom', c2, c3, '2025-08-28', LENA);
      log.reading('strom', mStrom, gap.before, gap.after, LENA);
      for (const s of statements) log.statement(tenancy, s, LENA);
      // die letzte Abrechnung eine Woche nach dem Eingang nachgetragen (Positionen ergänzt)
      log.statementChanged(tenancy, statements.at(-1), addDays(statements.at(-1).received_on, 7), LENA);
      log.dismissed('r4', ['wasser', mKalt.id, '2024-09'], 'Wasser Sept. 2024: statistische Anomalie', '2024-10-08', LENA,
        { note: 'Nach dem Urlaub viel gewaschen' });
      // Termine (wandern mit den Terminen)
      log.reminder(remNka, '2025-06-20', LENA, { due: '2025-06-20', prev: '2024-06-20', next: '2026-06-20' });
      log.reminder(remTarif, '2025-07-01', LENA, { due: '2025-07-01', prev: '2024-07-01', next: '2026-07-01',
        note: 'Angebote verglichen, die Verlängerung bleibt günstiger' });
      log.reminder(remFridge, '2025-10-12', LENA, { due: '2025-10-12', prev: '2025-04-12', next: '2026-04-12' });
      log.reminder(remSmoke, '2025-11-03', LENA, { due: '2025-11-03', prev: '2024-11-03', next: '2026-11-03', note: 'Alle drei Melder geprüft' });
      log.reminder(remFridge, '2026-04-05', LENA, { due: '2026-04-12', prev: '2025-10-12', next: '2026-10-05', at: '18:02',
        undone: { on: '2026-04-05', by: LENA, at: '18:03' } });
      log.reminder(remFridge, '2026-04-12', LENA, { due: '2026-04-12', prev: '2025-10-12', next: '2026-10-12' });
      return log.entries;
    })(),
    utilities: {
      strom: { meters: [mStrom], readings: stromReadings, contracts: [c1, c2, c3], bills },
      wasser: {
        meters: [mKalt, mWarm],
        readings: [...readings('wasser_kalt', mKalt, dates, kalt, 41.268, 3), ...readings('wasser_warm', mWarm, dates, warm, 24.517, 3)],
      },
      waerme: { meters: [mHeat], periods },
    },
    tenancies: [tenancy],
    tenancy_statements: statements,
    summary: { strom, kalt, warm, heat },
  };
}

// ═════════════════════════════════════════════════════════════════════════
// Eigentumswohnung mit Fernwärme — 85 m², eigener Fernwärmevertrag
// ═════════════════════════════════════════════════════════════════════════

function etwFernwaerme() {
  const P = 'etw-fernwaerme';
  const r = (k) => seeded(`${P}|${k}`);
  const dates = readingDates(r('dates'));
  const away = [['2023-07-29', '2023-08-12'], ['2024-08-03', '2024-08-17'], ['2025-07-26', '2025-08-09'], ['2025-12-27', '2026-01-02']];

  const rf = r('fernwaerme');
  const fw = series(d => 6600 / AVG_HDD_YEAR * hdd(d) * Math.max(0, 1 + 0.05 * gauss(rf))
    + 4.8 * Math.max(0, 1 + 0.15 * gauss(rf)) * (inRanges(d, away) ? 0.25 : 1));
  const rs = r('strom');
  const strom = scaleTo(series(d => season(d, 0.15) * (1 + 0.09 * gauss(rs)) * (inRanges(d, away) ? 0.4 : 1)), 2350);

  const mFw = meter('m_fernwaerme_wohnung', 'Wärmemengenzähler', '🌡️', 'Wohnungsstation im Flur, Werte aus dem Kundenportal',
    device('d_fernwaerme_wohnung', 'WMZ-2021-5520', '2021-09-01'));
  const mStrom = meter('m_strom_wohnung', 'Stromzähler Wohnung', '⚡', 'Zählerschrank im Keller',
    device('d_strom_wohnung', 'S-2020-917', '2020-11-23'), { malo_id: malo('5987654321') });

  // Fernwärme: Monatserste aus dem Portal, Jahresablesung am 1. Januar
  const fwDates = monthStarts();
  const fwNotes = Object.fromEntries(fwDates.filter(d => d.endsWith('-01-01')).map(d => [d, 'Jahresablesung']));
  const fwReadings = readings('fernwaerme_wohnung', mFw, fwDates, fw, 21480, 1, fwNotes);
  const fwKwh = (a, b) => counterAt(fwReadings, b) - counterAt(fwReadings, a);

  const c = contract('c_fernwaerme', mFw.id, 'Stadtwerke Musterstadt', 'Fernwärme Wohnen', '2021-09-01', null, {
    notes: 'Preise nach Preisänderungsklausel des Versorgers',
    wp: wp(['2021-09-01', 8.9], ['2023-01-01', 15.6], ['2024-01-01', 13.4], ['2025-04-01', 12.1], ['2026-01-01', 12.5]),
    bp: bp(['2021-09-01', 4.2]),
    ap: ap(['2021-09-01', 95], ['2023-03-01', 160]),
    extra: {
      capacity_kw: 6.5,
      capacity_prices: prices('eur_per_kw_year', [['2021-09-01', 46.8], ['2023-01-01', 54], ['2025-04-01', 57.6]]),
      metering_prices: prices('eur_per_year', [['2021-09-01', 84], ['2024-01-01', 96]]),
      co2_g_per_kwh: 198, primary_energy_factor: 0.58,
    },
  });
  c.special_payments.push(specialPayment(`${P}|sp|fw-2023`, '2024-02-16', 'nachzahlung_mit', 186.4, 'Jahresabrechnung 2023 — Nachzahlung, Abschlag angepasst', 165, '2024-03-01'));
  const y2024 = settle(c, fwKwh, '2024-01-01', '2025-01-01');
  const spFw2024 = settlementPayment(`${P}|sp|fw-2024`, '2025-02-14', y2024, 'Jahresabrechnung 2024', ceilTo(y2024.cost / 12, 5), '2025-03-01');
  c.special_payments.push(spFw2024);
  const y2025 = settle(c, fwKwh, '2025-01-01', '2026-01-01');
  // Jahresrechnung 2025 erfasst, aber (noch) nicht als Sonderzahlung gebucht — „Buchen“ bleibt zu sehen
  const bill = supplierBill(`${P}|bill|2025`, mFw.id, c, 'annual', '2025-01-01', '2026-01-01', '2026-02-12', y2025,
    { co2: { emissions_kg: round(y2025.kwh * 0.198, 1) }, enteredAfter: 3 });
  // v3.5.0 (N1026) — auch die Jahresrechnung 2024, gebucht wie mit „Buchen“
  const bill2024 = supplierBill(`${P}|bill|2024`, mFw.id, c, 'annual', '2024-01-01', '2025-01-01', '2025-02-14', y2024,
    { sp: spFw2024, co2: { emissions_kg: round(y2024.kwh * 0.198, 1) } });

  // Strom: v3.5.0 (N1026) — 2025 bei Beispiel-Energie, zum 01.01.2026 gekündigt und
  // gewechselt (lückenloser Folgevertrag, unbefristet mit Mindestlaufzeit und
  // Preisgarantie), Schlussrechnung erfasst. v3.6.0 — der Stichtag Strom bleibt
  // der 01.01. (dort enden die Schlussrechnungen; ein Stichtag relativ zu heute
  // passte zu keinem festen Wechseltag): Die erste Jahresabrechnung des neuen
  // Versorgers ist im Januar „erwartet“. Relativ zu heute liegt der Stichtag
  // der Fernwärme (s. demoAlign).
  const stromReadings = readings('strom_wohnung', mStrom, dates, strom, 30562.8, 1);
  const kwhStrom = linearKwh(stromReadings);
  const s1 = contract('c_strom_natur', mStrom.id, 'Grünquell Energie', 'Naturstrom 24', '2023-01-01', '2024-12-31', {
    wp: wp(['2023-01-01', 38.9]), bp: bp(['2023-01-01', 13.9]), ap: ap(['2023-01-01', 92], ['2024-03-01', 86]), notice: 1,
  });
  const st1 = settle(s1, kwhStrom, '2024-01-01', '2025-01-01');
  const spS1 = settlementPayment(`${P}|sp|strom-2024`, '2025-01-23', st1, 'Schlussrechnung Naturstrom 24');
  s1.special_payments.push(spS1);
  const s2 = contract('c_strom_online', mStrom.id, 'Beispiel-Energie', 'Strom Online 12', '2025-01-01', '2025-12-31', {
    wp: wp(['2025-01-01', 28.7]), bp: bp(['2025-01-01', 11.5]), ap: ap(['2025-01-01', 70]), notice: 1,
    bonuses: [{ credit_date: '2025-03-15', amount_eur: 75, type: 'neukunde', label: 'Neukundenbonus' }],
  });
  const st2 = settle(s2, kwhStrom, '2025-01-01', '2026-01-01');
  const spS2 = settlementPayment(`${P}|sp|strom-2025`, '2026-02-04', st2, 'Schlussrechnung Strom Online 12');
  s2.special_payments.push(spS2);
  const s3 = contract('c_strom_flex', mStrom.id, 'Energie Nordring', 'Nordring Flex', '2026-01-01', null, {
    wp: wp(['2026-01-01', 28.9]), bp: bp(['2026-01-01', 12.4]), ap: ap(['2026-01-01', ceilTo(st2.cost / 12, 1)]), notice: 1, noticeMode: 'month_end',
    minTerm: '2026-12-31', guarantee: '2027-06-30',
    notes: 'Unbefristet, frühestens zum Ende der Mindestlaufzeit kündbar',
  });
  const stromBills = [
    supplierBill(`${P}|bill|strom-2024`, mStrom.id, s1, 'final', '2024-01-01', '2025-01-01', '2025-01-23', st1, { sp: spS1 }),
    supplierBill(`${P}|bill|strom-2025`, mStrom.id, s2, 'final', '2025-01-01', '2026-01-01', '2026-02-04', st2, { sp: spS2 }),
  ];

  const KATRIN = 'Katrin', MEHMET = 'Mehmet';
  const remCal = reminder(`${P}|rem|eichung`, 'Eichung Wärmemengenzähler', 'waermezaehler_eichung', '2026-09-01', 'custom-months', 60, '2021-09-01', 'Eichfrist nach MessEV', KATRIN);
  const remAir = reminder(`${P}|rem|entlueften`, 'Heizkörper entlüften', 'custom', '2026-10-03', 'yearly', null, '2025-10-03', 'Vor Beginn der Heizperiode', MEHMET);
  const remStation = reminder(`${P}|rem|station`, 'Wartung Wohnungsstation', 'custom', '2026-11-18', 'yearly', null, '2025-11-18', 'Übergabestation im Keller, Termin mit dem Versorger', 'Hausmeister Petersen');

  return {
    id: P,
    settings: {
      ...BASE_SETTINGS,
      active_utilities: ['strom', 'fernwaerme'],
      wohnverhaeltnis: 'eigentum', wohnflaeche_m2: 85, gebaeudetyp: 'whg', wasser_personen_anzahl: 2,
      baujahr: 1994,   // v3.15.0 (K3b, F7)
      warmwasser_energietraeger: 'fernwaerme',
      setup_persona: P,
    },
    reminders: [remCal, remAir, remStation],
    // v3.5.0 (N1026) — Stichtag relativ zu heute: Abrechnung seit 30 Tagen erwartet.
    // v3.6.0 — bei der Fernwärme (ein Vertrag seit 2021, nur Jahresrechnungen), deren
    // Rechnungen der DemoDataAligner im Rhythmus des Stichtags mitführt
    demoAlign: { billing_anchor_days_ago: { fernwaerme: 30 } },
    activity: (() => {
      const log = activityLog(P);
      log.cancelled('strom', s1, '2024-11-12', KATRIN, { note: 'Per Mail gekündigt, Bestätigung liegt vor' });
      log.successor('strom', s1, s2, '2024-11-12', KATRIN);
      log.bill('strom', s1, stromBills[0], true, MEHMET);
      log.bill('fernwaerme', c, bill2024, false, KATRIN);
      log.dismissed('r6', ['strom', mStrom.id, s2.id], 'Strom: Kündigung bis 30.11.2025 (60 Tage)', '2025-10-01', KATRIN,
        { note: 'Erst Angebote vergleichen', undone: { on: '2025-10-20', by: MEHMET } });
      log.cancelled('strom', s2, '2025-11-10', KATRIN);
      log.successor('strom', s2, s3, '2025-11-10', MEHMET);
      log.bill('strom', s2, stromBills[1], true, KATRIN);
      log.bill('fernwaerme', c, bill, false, MEHMET);
      log.reminder(remAir, '2025-10-03', MEHMET, { due: '2025-10-03', prev: '2024-10-03', next: '2026-10-03' });
      log.reminder(remStation, '2025-11-18', KATRIN, { due: '2025-11-18', prev: '2024-11-18', next: '2026-11-18',
        note: 'Filter gereinigt, Druck nachgefüllt' });
      return log.entries;
    })(),
    utilities: {
      strom: { meters: [mStrom], readings: stromReadings, contracts: [s1, s2, s3], bills: stromBills },
      fernwaerme: { meters: [mFw], readings: fwReadings, contracts: [c], bills: [bill2024, bill] },
    },
    tenancies: [],
    tenancy_statements: [],
    summary: { fernwaerme: fw, strom },
  };
}

// ═════════════════════════════════════════════════════════════════════════
// Einfamilienhaus klassisch — 140 m², Gas-Brennwertkessel, Garten
// ═════════════════════════════════════════════════════════════════════════

/** Urlaub und Tag des Hydraulischen Abgleichs; geteilt mit den Testfällen zur Stärke des Abgleichs (baselineCases). */
const KLASSISCH_AWAY = [['2023-08-05', '2023-08-19'], ['2024-08-10', '2024-08-24'], ['2025-08-02', '2025-08-16']];
const KLASSISCH_BALANCED = '2024-09-15';

function eigenheimKlassisch() {
  const P = 'eigenheim-klassisch';
  const r = (k) => seeded(`${P}|${k}`);
  // v3.5.0 (N1026) — nach dem Sommerurlaub 2025 erst im Oktober wieder abgelesen
  const gap = withoutReading(readingDates(r('dates')), '2025-09-01');
  const dates = gap.dates;
  const away = KLASSISCH_AWAY;
  const BALANCED = KLASSISCH_BALANCED;   // hydraulischer Abgleich: Zäsur (seit v3.14.0 eine Änderung der Physik, s. unten)

  const factors = DEMO.settings.gas_conversion_factors;
  const factorOn = (d) => factors.filter(f => f.from === null || f.from <= d).at(-1).kwh_per_m3;
  // v3.14.0 (Paket A2, E3) — Gas nach eigener Physik (s. „eigene Physik der zwei Eigenheime“), bis v3.13
  // 18.000 kWh / AVG_HDD_YEAR × HGT15 × (0,92 nach dem Abgleich) + 8,4 kWh am Tag. Haus der 1990er Jahre,
  // Heizkörper, schwere Bauweise; Innentemperatur 19,6 °C im Mittel über alle Räume (kühlere Nebenräume,
  // Nachtabsenkung). Der Hydraulische Abgleich ändert die Physik, nicht das Ergebnis: Vorher lief die Heizkurve
  // hoch bei kleiner Spreizung (70 °C Vorlauf und 8 K bei −12 °C, warmer Rücklauf: Die Therme kondensiert
  // weniger), und Räume nahe der Pumpe wurden überheizt, umso mehr, je höher der Vorlauf (bei −12 °C im Mittel
  // 2,4 K); danach ist es gleichmäßig warm, die Kurve tiefer (55 °C) und die Spreizung größer (15 K). Zusammen
  // rund 14 % weniger Heizgas bei gleichem Wetter, im oberen Teil dessen, was ein Abgleich in einem schlecht
  // eingestellten Haus bringt. Mit weniger (1,8 K, 65 °C und 10 K, rund 10 %) sinkt die Steigung je Heizgradtag
  // nur um rund 6 %, und der Vorher-nachher-Vergleich der App (nur die Steigung, F1011) gilt nicht als belegt.
  const ROOM = 19.6, DESIGN = -12;
  const CURVE_BEFORE = [DESIGN, 70, 8], CURVE_AFTER = [DESIGN, 55, 15];
  const te = effectiveTemps(0.5);
  const load = (d) => clamp((ROOM - te.get(d)) / (ROOM - DESIGN), 0, 1.2);   // Anteil der Auslegungslast
  const HOUSE = { room: (d) => (d >= BALANCED ? ROOM : ROOM + 2.4 * load(d)), uaWPerK: 248, internalKwh: 12.5, solarM2: 7.5, tauH: 90, away };
  const heat = spaceHeat(HOUSE, te, r('raumwaerme'), 0.05);
  const heatGas = series(d => heat.get(d) / boilerEta(heatingCurve(te.get(d), ROOM, d >= BALANCED ? CURVE_AFTER : CURVE_BEFORE).ret));
  // Warmwasser: 4 Personen × 36 l bei 35 K, dazu Speicher und Zirkulation (1,3 kWh); geladen mit 65 °C Vorlauf,
  // Rücklauf um 50 °C. Im Urlaub nur der Speicher. Kochen mit Gas, im Urlaub nicht.
  const rww = r('warmwasser'), rk = r('kochen');
  const dhwGas = series(d => (inRanges(d, away) ? 1.3 : 4 * 36 * 1.163e-3 * 35 * Math.max(0, 1 + 0.12 * gauss(rww)) + 1.3) / boilerEta(50));
  const cookGas = series(d => (inRanges(d, away) ? 0 : 0.4 * Math.max(0, 1 + 0.25 * gauss(rk))));
  const gasKwh = add(heatGas, dhwGas, cookGas);
  const gasM3 = series(d => gasKwh.get(d) / factorOn(d));
  const rs = r('strom');
  const strom = scaleTo(series(d => season(d, 0.15) * (1 + 0.09 * gauss(rs)) * (inRanges(d, away) ? 0.45 : 1)), 4100);
  const rw = r('wasser');
  const haus = scaleTo(series(d => Math.max(0, 1 + 0.15 * gauss(rw)) * (inRanges(d, away) ? 0.03 : 1)), 158);
  const rgarden = r('garten');
  const garten = scaleTo(series(d => {
    const m = +d.slice(5, 7);
    return m >= 4 && m <= 9 && !inRanges(d, away) && rgarden() < 0.55 ? Math.max(0, temp(d) - 15) : 0;
  }), 22);
  const haupt = add(haus, garten);

  const mGas = meter('m_gas_haus', 'Gaszähler', '🔥', 'Hausanschlussraum im Keller',
    device('d_gas_haus', 'G-2019-0412', '2019-04-10'),
    { baseline_events: [{ date: BALANCED, label: 'Hydraulischer Abgleich' }], malo_id: malo('5111222333') });
  const mStrom = meter('m_strom_haus', 'Hauptzähler Strom', '⚡', 'Keller',
    device('d_strom_haus', 'S-2017-208', '2017-09-05'), { malo_id: malo('5444555666') });
  const mHaupt = meter('m_wasser_haupt', 'Hauptzähler', '💧', 'Keller', device('d_wasser_haupt', 'W-2021-3310', '2021-03-31'));
  const mGarten = { ...meter('m_wasser_garten', 'Gartenzähler', '💧', 'Außenanschluss an der Terrasse', device('d_wasser_garten', 'W-2020-0716', '2020-05-02'), { role: 'garden' }), parent_meter_id: 'm_wasser_haupt' };

  const gasReadings = readings('gas_haus', mGas, dates, gasM3, 18437.6, 1);
  const stromReadings = readings('strom_haus', mStrom, dates, strom, 61208.4, 1);
  const hauptReadings = readings('wasser_haupt', mHaupt, dates, haupt, 512.37, 2);
  const gartenReadings = readings('wasser_garten', mGarten, dates, garten, 61.84, 2);

  // Gas: v3.5.0 (N1026) — gekündigt und gewechselt (Schlussrechnung erfasst), der
  // Festpreisvertrag lief am 30.06.2026 aus und läuft weiter. Den Stichtag legt
  // die Demo relativ zu heute (demo_align): Die letzte Jahresabrechnung ist
  // immer seit 56 Tagen fällig und fehlt („Abrechnung überfällig“, Frist sechs
  // Wochen); die Jahresabrechnungen davor sind erfasst.
  const kwhGas = gasLinearKwh(gasReadings, factors);
  // v3.15.0 (F1045) — eine Preiserhöhung zum 15.10.2023, mitten in einem Ableseabstand (abgelesen am Monatsersten): „Rechnung
  // prüfen“ zeigt den Stand am Preiswechsel nach Gradtagzahlen berechnet, „Zu tun“ hätte ans Ablesen erinnert
  const g1 = contract('c_gas_klassik', mGas.id, 'Stadtwerke Musterstadt', 'Gas Basis 24', '2022-07-01', '2024-06-30', {
    wp: wp(['2022-07-01', 13.9], ['2023-01-01', 15.2], ['2023-10-15', 16.1], ['2024-01-01', 11.4]), bp: bp(['2022-07-01', 14.5], ['2024-01-01', 15.9]),
    ap: ap(['2022-07-01', 210], ['2023-03-01', 260]), notice: 3,
  });
  const gs1 = settle(g1, kwhGas, '2023-07-01', '2024-07-01');
  const spG1 = settlementPayment(`${P}|sp|gas-2024`, '2024-08-06', gs1, 'Schlussrechnung Gas Basis 24');
  g1.special_payments.push(spG1);
  const g2 = contract('c_gas_fix', mGas.id, 'Energie Nordring', 'Gas Fix 24', '2024-07-01', '2026-06-30', {
    notes: 'Wechsel nach Preisvergleich, Preisgarantie über die ganze Laufzeit',
    wp: wp(['2024-07-01', 9.4]), bp: bp(['2024-07-01', 12.9]), ap: ap(['2024-07-01', 150]), notice: 1, guarantee: '2026-06-30', renews: true,
    bonuses: [{ credit_date: '2024-10-15', amount_eur: 80, type: 'wechsel', label: 'Wechselbonus' }],
  });
  const gy = settle(g2, kwhGas, '2024-07-01', '2025-07-01');
  const spG2 = settlementPayment(`${P}|sp|gas-2025`, '2025-07-24', gy, 'Jahresabrechnung Gas', ceilTo(gy.cost / 12, 5), '2025-09-01');
  g2.special_payments.push(spG2);

  const kwhStrom = linearKwh(stromReadings);
  const s1 = contract('c_strom_klassik', mStrom.id, 'Stadtwerke Musterstadt', 'Strom Klassik', '2023-01-01', '2024-12-31', {
    wp: wp(['2023-01-01', 40.2], ['2024-01-01', 33.8]), bp: bp(['2023-01-01', 13.5]), ap: ap(['2023-01-01', 145], ['2024-03-01', 120]), notice: 1,
  });
  const ss1 = settle(s1, kwhStrom, '2024-01-01', '2025-01-01');
  const spS1 = settlementPayment(`${P}|sp|strom-2024`, '2025-01-20', ss1, 'Schlussrechnung Strom Klassik');
  s1.special_payments.push(spS1);
  const s2 = contract('c_strom_online', mStrom.id, 'Beispiel-Energie', 'Strom Online 24', '2025-01-01', '2026-12-31', {
    wp: wp(['2025-01-01', 29.4]), bp: bp(['2025-01-01', 12.9]), ap: ap(['2025-01-01', 110]), notice: 1, guarantee: '2026-12-31',
    bonuses: [{ credit_date: '2025-04-15', amount_eur: 120, type: 'neukunde', label: 'Neukundenbonus' }],
  });
  const sy = settle(s2, kwhStrom, '2025-01-01', '2026-01-01');
  const spS2 = settlementPayment(`${P}|sp|strom-2025`, '2026-01-22', sy, 'Jahresabrechnung Strom', ceilTo((sy.cost + sy.bonus) / 12, 5), '2026-03-01');
  s2.special_payments.push(spS2);

  // Wasser: drei Bausteine, Schmutzwasser = Hauptzähler minus Gartenzähler
  const water = (id, year, tariff, end, notes, tw, twBase, sw, rate, advance) => ({
    id, meter_id: mHaupt.id, provider: 'Wasserwerke Musterstadt', tariff_name: tariff, start: `${year}-01-01`, end, notes,
    trinkwasser: { working_prices: prices('ct_per_m3', tw), base_prices: bp([`${year}-01-01`, twBase]) },
    schmutzwasser: { basis: 'trinkwasser_minus_abzug', separater_zaehler_meter_id: null, abzug_meter_ids: [mGarten.id], working_prices: prices('ct_per_m3', sw) },
    niederschlagswasser: { rates: [{ from: `${year}-01-01`, eur_per_m2_year: rate, versiegelte_flaeche_m2: 145 }] },
    advance_payments: ap([`${year}-01-01`, advance]), bonuses: [],
    is_shadow: false, shadow_label: null,
    notice_period_months: null, notice_period_days: null, notice_mode: null, auto_renews: null,
    min_term_end: null, price_guarantee_until: null, signup_bonus_eur: null,
  });
  const waterContracts = [
    water('c_wasser_2023', 2023, 'Trink-, Schmutz- und Niederschlagswasser 2023', '2023-12-31', 'Standard-Haushaltstarif', [['2023-01-01', 228]], 7.9, [['2023-01-01', 268]], 1.35, 78),
    water('c_wasser_2024', 2024, 'Trink-, Schmutz- und Niederschlagswasser 2024', '2024-12-31', 'Tarifanpassung 2024', [['2024-01-01', 241]], 8.4, [['2024-01-01', 282]], 1.42, 82),
    water('c_wasser_2025', 2025, 'Trink-, Schmutz- und Niederschlagswasser 2025–2026', '2026-12-31', '', [['2025-01-01', 252], ['2026-01-01', 263]], 8.9, [['2025-01-01', 297], ['2026-01-01', 309]], 1.48, 86),
  ];
  // v3.6.0 — Sonderzahlung am Wasservertrag (GitHub #34): Nachzahlung aus der Abrechnung 2024
  waterContracts[1].special_payments = [specialPayment(`${P}|sp|wasser-2024`, '2025-02-20', 'nachzahlung_ohne', 38.4,
    'Wasserabrechnung 2024 — Nachzahlung')];
  // v3.5.0 (N1026) — Jahresrechnung Wasser 2025; v3.6.0 — Schmutzwasser (abzüglich
  // Gartenwasser) rechnet die App jetzt selbst nach, kein Posten mehr
  const ws = waterSettle(waterContracts[2], linearKwh(hauptReadings), linearKwh(gartenReadings), '2025-01-01', '2026-01-01');
  const waterBill = supplierBill(`${P}|bill|wasser-2025`, mHaupt.id, waterContracts[2], 'annual', '2025-01-01', '2026-01-01', '2026-02-18', ws,
    { water: true });
  const bills = {
    gas: [supplierBill(`${P}|bill|gas-2024`, mGas.id, g1, 'final', '2023-07-01', '2024-07-01', '2024-08-06', gs1, { sp: spG1 }),
          supplierBill(`${P}|bill|gas-2025`, mGas.id, g2, 'annual', '2024-07-01', '2025-07-01', '2025-07-24', gy, { sp: spG2 })],
    strom: [supplierBill(`${P}|bill|strom-2024`, mStrom.id, s1, 'final', '2024-01-01', '2025-01-01', '2025-01-20', ss1, { sp: spS1 }),
            supplierBill(`${P}|bill|strom-2025`, mStrom.id, s2, 'annual', '2025-01-01', '2026-01-01', '2026-01-22', sy, { sp: spS2 })],
  };

  // Termine: drei mit Zuständigkeit (F1028)
  const THOMAS = 'Thomas', SABINE = 'Sabine', JONAS = 'Jonas';
  const remService = reminder(`${P}|rem|wartung`, 'Heizungswartung', 'heizung_wartung', '2026-09-18', 'yearly', null, '2025-09-18', 'Jahreswartung durch den Installateur', THOMAS);
  const remChimney = reminder(`${P}|rem|schornstein`, 'Schornsteinfeger', 'schornsteinfeger', '2026-11-05', 'yearly', null, '2025-11-05', 'Kehrung und Abgasmessung', SABINE);
  const remGarden = reminder(`${P}|rem|garten`, 'Gartenwasser abstellen', 'custom', '2026-10-30', 'yearly', null, '2025-10-30', 'Außenhahn entleeren, bevor Frost kommt', JONAS);

  return {
    id: P,
    settings: {
      ...BASE_SETTINGS,
      gas_conversion_factors: factors,
      active_utilities: ['gas', 'strom', 'wasser'],
      wohnverhaeltnis: 'eigentum', wohnflaeche_m2: 140, gebaeudetyp: 'efh', wasser_personen_anzahl: 4,
      baujahr: 1965,   // v3.15.0 (K3b, F7) — alte Heizkörper (Vorlauf 70 °C im Modell), Dämmung aus der Physik (K2)
      warmwasser_energietraeger: 'gas',
      billing_cycle_anchor_gas: '07-01',
      setup_persona: P,
    },
    reminders: [
      remService, remChimney,
      reminder(`${P}|rem|wasser`, 'Eichung Wasserzähler', 'wasserzaehler_eichung', '2027-03-31', 'custom-months', 72, '2021-03-31', 'Eichfrist nach MessEV — Austausch durch den Versorger'),
      reminder(`${P}|rem|gas`, 'Eichung Gaszähler', 'gaszaehler_eichung', '2027-04-10', 'custom-months', 96, '2019-04-10', 'Eichfrist nach MessEV'),
      remGarden,
    ],
    // v3.5.0 (N1026) — Stichtag Gas relativ zu heute: Jahresabrechnung seit 56 Tagen überfällig
    demoAlign: { billing_anchor_days_ago: { gas: 56 } },
    activity: (() => {
      const log = activityLog(P);
      log.cancelled('gas', g1, '2024-03-20', THOMAS, { note: 'Kündigung per Einschreiben' });
      log.successor('gas', g1, g2, '2024-03-20', THOMAS);
      log.bill('gas', g1, bills.gas[0], true, SABINE);
      log.cancelled('strom', s1, '2024-11-15', SABINE);
      log.successor('strom', s1, s2, '2024-11-15', SABINE);
      log.bill('strom', s1, bills.strom[0], true, SABINE);
      log.dismissed('r4', ['wasser', mGarten.id, '2024-05'], 'Wasser Mai 2024: statistische Anomalie', '2024-06-11', SABINE,
        { note: 'Rasen neu eingesät' });
      log.bill('gas', g2, bills.gas[1], false, THOMAS);
      for (const [u, m] of [['gas', mGas], ['strom', mStrom], ['wasser', mHaupt], ['wasser', mGarten]]) log.reading(u, m, gap.before, gap.after, THOMAS);
      log.bill('strom', s2, bills.strom[1], false, THOMAS);
      log.bill('wasser', waterContracts[2], waterBill, false, SABINE);
      log.reminder(remService, '2025-09-18', THOMAS, { due: '2025-09-18', prev: '2024-09-18', next: '2026-09-18',
        note: 'Brenner gereinigt, Abgaswerte in Ordnung' });
      log.reminder(remGarden, '2025-10-24', JONAS, { due: '2025-10-30', prev: '2024-10-30', next: '2026-10-24', at: '17:40',
        undone: { on: '2025-10-24', by: SABINE, at: '20:15' } });
      log.reminder(remGarden, '2025-10-30', JONAS, { due: '2025-10-30', prev: '2024-10-30', next: '2026-10-30' });
      log.reminder(remChimney, '2025-11-05', SABINE, { due: '2025-11-05', prev: '2024-11-05', next: '2026-11-05' });
      return log.entries;
    })(),
    utilities: {
      gas: { meters: [mGas], readings: gasReadings, contracts: [g1, g2], bills: bills.gas },
      strom: { meters: [mStrom], readings: stromReadings, contracts: [s1, s2], bills: bills.strom },
      wasser: {
        meters: [mHaupt, mGarten],
        readings: [...hauptReadings, ...gartenReadings],
        contracts: waterContracts,
        bills: [waterBill],
      },
    },
    tenancies: [],
    tenancy_statements: [],
    summary: { gas: gasKwh, gas_m3: gasM3, strom, wasser: haupt, garten },
  };
}

// ── v3.14.0 (Nachtrag A2, W2-48) — Testfälle: Zäsur mit verschiedener Stärke ──
//
// Die Demo zeigt einen Abgleich, der 14,2 % Heizgas spart. Wie empfindlich ist der Vorher-nachher-Vergleich der App
// (F1011, nur die Steigung je Heizgradtag)? Dafür dasselbe Gashaus mit derselben Physik und denselben Zufallsreihen,
// nur die Stärke des Abgleichs anders, abgelesen wie das Beispiel-Gashaus und wie der unordentliche Haushalt (Lücken,
// ungleiche Abstände, eine geschätzte Ablesung). Geschrieben nach tests/fixtures/baseline-strength/cases.json, keine
// Datei der Demo. Die Werte des Hauses (Wärmeverlust, Gewinne, Kurven) stehen hier ein zweites Mal;
// BaselineStrengthTest prüft, dass der Fall „demo“ genau die Stände des Beispiel-Gashauses ergibt.

/** Stärke des Abgleichs: Räume bei −12 °C so viel wärmer als 19,6 °C (`over_k`), Heizkurve vorher [−12 °C, Vorlauf, Spreizung]. */
const BASELINE_CASES = {
  weak:   { over_k: 1.2, curve_before: [-12, 65, 10] },
  mild:   { over_k: 1.8, curve_before: [-12, 65, 10] },   // W2-48: der Testfall „milder, typischer Abgleich“
  medium: { over_k: 2.1, curve_before: [-12, 68, 9] },
  demo:   { over_k: 2.4, curve_before: [-12, 70, 8] },    // wie eigenheimKlassisch
  strong: { over_k: 3.0, curve_before: [-12, 70, 8] },
};
/** Ablesetage wie im unordentlichen Haushalt (tests/fixtures/messy-household), auf den Zeitraum des Gashauses gelegt. */
const BASELINE_MESSY_DATES = [
  '2023-06-01', '2023-07-03', '2023-08-29', '2023-10-01', '2023-11-04', '2023-11-28', '2023-12-30',
  '2024-02-10', '2024-03-02', '2024-04-06', '2024-05-03', '2024-06-01', '2024-07-06', '2024-08-03',
  '2024-09-07', /* über drei Monate nichts, mitten darin die Zäsur */ '2024-12-19', '2025-01-18', '2025-02-14',
  '2025-03-15', '2025-04-12', '2025-05-10', '2025-06-03', /* Sommerpause */ '2025-09-02', '2025-10-04', '2025-11-01',
  '2025-12-03', '2026-01-05', '2026-02-07', '2026-03-01', '2026-03-28', '2026-05-02', '2026-05-31',
];
const BASELINE_ESTIMATED = '2024-02-10';   // Karte nicht zur Hand: 15 % zu wenig geschätzt
/** Wärmeverlust des Gashauses, dieselbe Zahl wie in eigenheimKlassisch (BaselineStrengthTest hält beide gleich). */
const KLASSISCH_UA = 248;

/** Heizgas und Gas je Tag des Gashauses nach eigenheimKlassisch, mit der Stärke `f` und Zäsur am Tag `balanced`. */
function classicGas(f, balanced = KLASSISCH_BALANCED) {
  const r = (k) => seeded(`eigenheim-klassisch|${k}`);
  const away = KLASSISCH_AWAY;
  const ROOM = 19.6, DESIGN = -12, AFTER = [DESIGN, 55, 15];
  const te = effectiveTemps(0.5);
  const load = (d) => clamp((ROOM - te.get(d)) / (ROOM - DESIGN), 0, 1.2);
  const house = { room: (d) => (d >= balanced ? ROOM : ROOM + f.over_k * load(d)), uaWPerK: KLASSISCH_UA, internalKwh: 12.5, solarM2: 7.5, tauH: 90, away };
  const heat = spaceHeat(house, te, r('raumwaerme'), 0.05);
  const heatGas = series(d => heat.get(d) / boilerEta(heatingCurve(te.get(d), ROOM, d >= balanced ? AFTER : f.curve_before).ret));
  const rww = r('warmwasser'), rk = r('kochen');
  const dhwGas = series(d => (inRanges(d, away) ? 1.3 : 4 * 36 * 1.163e-3 * 35 * Math.max(0, 1 + 0.12 * gauss(rww)) + 1.3) / boilerEta(50));
  const cookGas = series(d => (inRanges(d, away) ? 0 : 0.4 * Math.max(0, 1 + 0.25 * gauss(rk))));
  return { heatGas, gas: add(heatGas, dhwGas, cookGas) };
}

/**
 * Testfälle je Stärke: wahre Einsparung an Heizgas 2024–2025 (ganz vorher gegen ganz nachher, dieselben Tage und
 * Zufallszahlen) und die Gasstände für beide Ablesemuster. `gas` = das Beispiel-Gashaus (Ablesetage, Kennzeichen
 * „geschätzt“ und Zähler übernommen).
 */
function baselineCases(gas) {
  const factors = DEMO.settings.gas_conversion_factors;
  const factorOn = (d) => factors.filter(f => f.from === null || f.from <= d).at(-1).kwh_per_m3;
  const rows = gas.readings.filter(x => x.meter_id === 'm_gas_haus');
  const m = gas.meters.find(x => x.id === 'm_gas_haus');
  const flags = new Map(rows.map(x => [x.date, { is_estimated: x.is_estimated, note: x.note }]));
  const out = {};
  for (const [id, f] of Object.entries(BASELINE_CASES)) {
    const before = classicGas(f, '2099-01-01').heatGas, after = classicGas(f, '1999-01-01').heatGas;
    const saving = 1 - sum(after, '2024-01-01', '2026-01-01') / sum(before, '2024-01-01', '2026-01-01');
    const m3 = series((g => d => g.get(d) / factorOn(d))(classicGas(f).gas));
    const slim = (x) => ({ date: x.date, counter: x.counter, is_estimated: x.is_estimated, note: x.note });
    const regular = readings('gas_haus', m, rows.map(x => x.date), m3, rows[0].counter, 1).map(x => slim({ ...x, ...flags.get(x.date) }));
    const messy = readings('gas_haus', m, BASELINE_MESSY_DATES, m3, rows[0].counter, 1).map((x, i, all) => slim(x.date !== BASELINE_ESTIMATED ? x
      : { ...x, counter: round(all[i - 1].counter + 0.85 * (x.counter - all[i - 1].counter), 1), is_estimated: true, note: 'geschätzt' }));
    out[id] = { ...f, saving_pct: round(saving * 100, 1), regular, messy };
  }
  return {
    _comment: 'Erzeugt von tools/build-personas.mjs (baselineCases), nicht von Hand ändern. Das Gashaus „Eigenheim klassisch“ mit verschiedener Stärke des Hydraulischen Abgleichs, sonst wie die Demo; alles erfunden.',
    meter_id: 'm_gas_haus', device_id: m.devices[0].id, balanced: KLASSISCH_BALANCED, estimated: BASELINE_ESTIMATED,
    cases: out,
  };
}
/** Die Testfälle als JSON, je Ablesung eine Zeile. */
const baselineCasesJson = (fx) => JSON.stringify(fx, null, 2).replace(/\{\s+"date": ("[^"]+"),\s+"counter": ([^,]+),\s+"is_estimated": (\w+),\s+"note": ("[^"]*")\s+\}/g,
  (_, d, c, e, n) => `{ "date": ${d}, "counter": ${c}, "is_estimated": ${e}, "note": ${n} }`) + '\n';

// ═════════════════════════════════════════════════════════════════════════
// Einfamilienhaus modern — 150 m², Wärmepumpe, PV 9,8 kWp, Speicher, Wallbox
// ═════════════════════════════════════════════════════════════════════════

/**
 * v3.6.0 — Steckzeiten der Ladevorgänge. evcc führt einen Ladevorgang vom
 * Anstecken („created“) bis zum Abstecken („finished“); geladen wird darin,
 * hier gleich nach dem Anstecken — die Viertelstunden der Wallbox entstehen
 * vorher aus Beginn und Dauer der Ladung (`sessions` tragen bis hierher das
 * Ende der Ladung). Abends angesteckt bleibt der Dienstwagen bis zum nächsten
 * Morgen (Abstecken 06:30–07:45 Uhr), mittags angesteckt bis zum späten
 * Nachmittag (16:30–18:30 Uhr, frühestens 30 Minuten nach der Ladung). `date`
 * ist wie beim Import aus evcc der Tag des Absteckens (EvccService::apply).
 * Die Flexibilität verschiebt das Laden nur innerhalb dieser Fenster.
 */
function evPlugTimes(sessions, rand) {
  const minutes = (iso) => +iso.slice(11, 13) * 60 + +iso.slice(14, 16);
  const hm = (m) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}:00`;
  return sessions.map(s => {
    const day = s.created.slice(0, 10);
    const evening = minutes(s.created) >= 15 * 60;
    const out = evening ? addDays(day, 1) : day;
    const outMin = evening
      ? 6 * 60 + 30 + Math.floor(between(rand, 0, 75))
      : Math.max(minutes(s.finished) + 30, 16 * 60 + 30 + Math.floor(between(rand, 0, 120)));
    return { ...s, finished: `${out}T${hm(outMin)}${berlinOffset(out)}`, date: out };
  });
}

/**
 * Demohaus D1 — Tagesmodell des modernen Eigenheims (Wärmepumpe, Haushalt, Wallbox, PV, Speicher) für den Haushalt `P`
 * mit seinen Abwesenheiten `away`. Jede Reihe zieht aus ihrem eigenen Zufall `P|…`: „eigenheim-modern“ rechnet damit
 * wie bisher (bis D1 stand der Block in eigenheimModern(), die Datei bleibt byte-gleich), „demohaus“ mit eigenen Reihen.
 */
function modernModel(P, away) {
  const r = (k) => seeded(`${P}|${k}`);
  const COMMISSIONED = '2023-04-18';
  const CAPACITY = 10, USABLE = 9.5, ROUND_TRIP = 0.92;

  // Wärmepumpe: v3.14.0 (Paket A2, E3) — Raumwärme und Leistungszahl nach eigener Physik (s. „eigene Physik der
  // zwei Eigenheime“). Bis v3.13: 10.200 kWh / AVG_HDD_YEAR × HGT15, Leistungszahl 3,5 + 0,08 × Außentemperatur
  // (Warmwasser 2,6 + 0,03 ×). Neubau mit Fußbodenheizung (Estrich als Speicher), große Fenster nach Süden;
  // Heizkurve 35 °C Vorlauf bei −12 °C, Fußpunkt 26 °C; Warmwasser mit 50 °C Vorlauf. Abwesenheiten wie bisher.
  const HOUSE = { room: () => 21.0, uaWPerK: 150, internalKwh: 10.5, solarM2: 9.0, tauH: 70, away };
  const te = effectiveTemps(0.45);
  const rsh = r('raumwaerme');
  const heatSh = spaceHeat(HOUSE, te, rsh, 0.05);
  const rww = r('warmwasser');
  const heatWw = series(d => 7.6 * Math.max(0, 1 + 0.1 * gauss(rww)) * (inRanges(d, away) ? 0.25 : 1));
  const copSh = (d) => heatPumpCop(heatingCurve(te.get(d), HOUSE.room(d), [-12, 35, 5], 26).flow, temp(d));
  const copWw = (d) => heatPumpCop(50, temp(d));
  const wpElec = series(d => heatSh.get(d) / copSh(d) + heatWw.get(d) / copWw(d) + 0.25);
  const wpHeat = add(heatSh, heatWw);

  // Haushalt und Wallbox; PV nach Monat und Wetter
  const rs = r('strom');
  const household = scaleTo(series(d => season(d, 0.18) * (1 + 0.1 * gauss(rs)) * (inRanges(d, away) ? 0.4 : 1)), 3700);
  const re = r('wallbox');
  const WALLBOX = '2023-05-02';
  const evDay = new Map();
  const ev = series(d => {
    const m = +d.slice(5, 7);
    evDay.set(d, m >= 4 && m <= 9 ? 0.35 : 0.1);   // Anteil, der mittags lädt (Dienstwagen: werktags unterwegs)
    if (d < WALLBOX || inRanges(d, away)) return 0;
    return re() < 0.42 ? between(re, 6, 20) * season(d, 0.12) : 0;
  });
  scaleTo(ev, 2500);
  // v3.13.0 (Paket sonne, C2) — die Erzeugung folgt der Einstrahlung des Tags (RAD): Ost- und Westdach holen im
  // Sommer verhältnismäßig mehr aus jeder kWh/m² (flache Sonne am Morgen und Abend), dazu wenige Prozent Rauschen
  // (Schnee, Verschattung). Bis v3.12 nach festen Monatsanteilen mit eigenem Wetterrauschen.
  const rp = r('pv');
  const gen = scaleTo(series(d => {
    if (d < COMMISSIONED) return 0;
    return RAD.get(d) * (1 + 0.08 * Math.cos(2 * Math.PI * (doy(d) - 172) / 365.25)) * clamp(1 + 0.04 * gauss(rp), 0.85, 1.15);
  }), 9400);

  // Tagesbilanz: direkt verbraucht, Speicher laden/entladen, Rest ins Netz.
  // v3.4.0 (F1025) — Der Speicher versorgt nur den Haushalt, nicht das Auto
  // (wie die übliche Einstellung „Hausbatterie nicht fürs Fahrzeug“). Vorher
  // entlud er nachts bis zu 20 kWh je Ladetag in die Wallbox: Der Ladestrom kam
  // dann zum größten Teil hinter dem Bezugszähler aus Sonne und Speicher, und
  // die Wallbox (Subzähler) maß im Jahr mehr als ihr Elternzähler.
  const charge = new Map(), discharge = new Map(), feedIn = new Map(), importHh = new Map(), directDay = new Map();
  for (const d of days(SIM_START, END_EXCL)) {
    const g = gen.get(d), h = household.get(d), e = ev.get(d);
    const loadDay = h * 0.45 + e * evDay.get(d);
    const direct = Math.min(g, loadDay) * 0.9;
    directDay.set(d, direct);
    const surplus = g - direct;
    const c = Math.min(surplus, USABLE, h * 0.55 / ROUND_TRIP);
    charge.set(d, c);
    discharge.set(d, c * ROUND_TRIP);
    feedIn.set(d, surplus - c);
    importHh.set(d, h + e - direct - c * ROUND_TRIP);
  }
  return { COMMISSIONED, CAPACITY, WALLBOX, HOUSE, te, heatSh, heatWw, copSh, copWw, wpElec, wpHeat, household, ev, evDay, gen,
    charge, discharge, feedIn, importHh, directDay };
}

function eigenheimModern() {
  const P = 'eigenheim-modern';
  const r = (k) => seeded(`${P}|${k}`);
  const dates = readingDates(r('dates'));
  const away = [['2023-08-19', '2023-09-02'], ['2024-07-20', '2024-08-03'], ['2025-08-09', '2025-08-23']];
  const { COMMISSIONED, CAPACITY, WALLBOX, wpElec, wpHeat, household, ev, evDay, gen, charge, discharge, feedIn, importHh, directDay } = modernModel(P, away);
  const fromCommissioning = (s) => sum(s, COMMISSIONED, START);

  const mHaus = meter('m_strom_haushalt', 'Haushalt (Bezug)', '⚡', 'Zweirichtungszähler im Zählerschrank',
    device('d_strom_haushalt', 'S-2023-0418', COMMISSIONED), { malo_id: malo('5777888999') });
  const mWp = meter('m_strom_waermepumpe', 'Wärmepumpe', '⚡', 'Eigener Zähler, steuerbare Verbrauchseinrichtung',
    device('d_strom_waermepumpe', 'S-2022-1012', '2022-10-12'), { role: 'heat_pump', heat_source: true, malo_id: malo('5777888000') });
  const mEv = { ...meter('m_strom_wallbox', 'Wallbox', '🔌', 'MID-Zähler in der Wallbox, Ladestrom des Dienstwagens',
    device('d_strom_wallbox', 'EV-2023-0233', WALLBOX), { role: 'ev_charger' }), parent_meter_id: mHaus.id };
  const mGen = meter('m_pv_erzeugung_wr', 'Wechselrichter', '🔆', '9,8 kWp, Ost- und Westdach',
    device('d_pv_erzeugung_wr', 'WR-2023-5501', COMMISSIONED), { investment_eur: 24800, commissioned_on: COMMISSIONED });
  const mCharge = meter('m_pv_speicher_laden', 'Speicher Ladung', '🔋', 'Batteriespeicher im Hauswirtschaftsraum',
    device('d_pv_speicher_laden', 'BAT-2023-0310', COMMISSIONED), { role: 'battery_charge', battery_capacity_kwh: CAPACITY });
  const mDischarge = meter('m_pv_speicher_entladen', 'Speicher Entladung', '🔋', 'Batteriespeicher im Hauswirtschaftsraum',
    device('d_pv_speicher_entladen', 'BAT-2023-0310', COMMISSIONED), { role: 'battery_discharge' });
  const mFeed = meter('m_pv_einspeisung', 'Einspeisezähler', '☀️', 'Zweirichtungszähler, Einspeiseregister',
    device('d_pv_einspeisung', 'S-2023-0418', COMMISSIONED));
  const mHeat = meter('m_waerme_waermepumpe', 'Wärmemengenzähler Wärmepumpe', '♨️', 'Im Vorlauf, misst Heizung und Warmwasser',
    device('d_waerme_waermepumpe', 'WMZ-2022-1012', '2022-10-12'), { role: 'heat_pump_output', heat_pump_meter_ids: [mWp.id] });

  const hh = contract('c_strom_direkt', mHaus.id, 'Energie Nordring', 'Strom Direkt 12', '2023-01-01', '2023-12-31', {
    wp: wp(['2023-01-01', 39.5]), bp: bp(['2023-01-01', 13.9]), ap: ap(['2023-01-01', 95]), notice: 1,
  });
  const hh2 = contract('c_strom_direkt_2024', mHaus.id, 'Energie Nordring', 'Strom Direkt 12 — Verlängerung', '2024-01-01', '2024-12-31', {
    wp: wp(['2024-01-01', 32.9]), bp: bp(['2024-01-01', 13.9]), ap: ap(['2024-01-01', 82]), notice: 1,
  });
  const hh3 = contract('c_strom_online', mHaus.id, 'Beispiel-Energie', 'Strom Online 24', '2025-01-01', '2026-12-31', {
    wp: wp(['2025-01-01', 29.8]), bp: bp(['2025-01-01', 12.9]), ap: ap(['2025-01-01', 76]), notice: 1, guarantee: '2026-12-31',
    bonuses: [{ credit_date: '2025-03-15', amount_eur: 100, type: 'neukunde', label: 'Neukundenbonus' }],
  });
  const dyn = contract('c_strom_dynamisch', mHaus.id, 'Beispiel-Energie', 'Strom Dynamisch', '2027-01-01', null, {
    notes: 'Angebot mit Börsenstrompreis, zum Vergleich',
    shadow: 'Strom Dynamisch', notice: 1,
    extra: { price_model: 'dynamic', dynamic: { markup_ct_per_kwh: 19.4, base_eur_month: 11.9, vat_pct: 19, weighting: 'flat' } },
  });
  // v3.5.0 (N1026) — zum 30.09.2026 gekündigt, lückenloser Folgevertrag bei einem
  // anderen Versorger (Mindestlaufzeit, Preisgarantie); die Schlussrechnung steht aus
  const wpC = contract('c_strom_waermepumpe', mWp.id, 'Stadtwerke Musterstadt', 'Wärmepumpenstrom', '2022-11-01', '2026-09-30', {
    notes: 'Steuerbare Verbrauchseinrichtung nach § 14a EnWG, Modul 1',
    wp: wp(['2022-11-01', 31.9], ['2023-01-01', 36.4], ['2024-01-01', 27.9], ['2025-01-01', 25.6], ['2026-01-01', 24.9]),
    bp: bp(['2022-11-01', 9.5], ['2024-01-01', 10.9]),
    ap: ap(['2022-11-01', 105], ['2024-03-01', 95]), notice: 1, noticeMode: 'month_end', renews: false,
    // v3.3.0 (F1021) — § 14a Modul 3: zeitvariables Netzentgelt (Zeitfenster des Netzbetreibers)
    extra: { grid_reduction: [{ from: '2024-04-01', eur_per_year: 152.4, module: 1 }], grid_tou: GRID_TOU },
  });
  const wpC2 = contract('c_strom_waermepumpe_2026', mWp.id, 'Energie Nordring', 'Nordring Wärme 24', '2026-10-01', null, {
    notes: 'Steuerbare Verbrauchseinrichtung nach § 14a EnWG, Modul 1',
    wp: wp(['2026-10-01', 23.9]), bp: bp(['2026-10-01', 9.9]), ap: ap(['2026-10-01', 80]), notice: 1, noticeMode: 'month_end',
    minTerm: '2028-09-30', guarantee: '2027-09-30',
    extra: { grid_reduction: [{ from: '2026-10-01', eur_per_year: 152.4, module: 1 }], grid_tou: GRID_TOU },
  });
  const eeg = contract('c_pv_eeg', mFeed.id, 'Netzbetrieb Mitte', 'EEG-Einspeisevergütung (IB 04/2023)', COMMISSIONED, '2043-12-31', {
    notes: 'Feste Einspeisevergütung über 20 Jahre nach EEG 2023, §48 (Anlagen ≤ 10 kWp). Nach Ablauf typischerweise Vermarktung über sonstige Direktvermarktung.',
    wp: wp([COMMISSIONED, 8.2]),
  });

  // v3.2.0 (F1022) — Ladevorgänge, wie evcc sie führt: einer je Ladetag, mittags
  // im Sommerhalbjahr, sonst abends; Sonnenanteil aus der Tagesbilanz, Preis
  // wie evcc ihn rechnet (Netzanteil zum Arbeitspreis, Sonne zur Einspeisevergütung)
  const evStart = fromCommissioning(ev);
  const gridCt = (d) => valueOn([hh, hh2, hh3].find(c => c.start <= d && (!c.end || d <= c.end))?.working_prices ?? [], 'ct_per_kwh', d) ?? 0;
  const feedCt = valueOn(eeg.working_prices, 'ct_per_kwh', COMMISSIONED);
  const evSessions = [];
  const rt = r('evcc');
  for (const d of days(START, END_EXCL)) {
    const kwh = ev.get(d);
    if (!(kwh > 0)) continue;
    const midday = evDay.get(d) >= 0.3;
    const loadDay = household.get(d) * 0.45 + kwh * evDay.get(d);
    const solar = clamp(evDay.get(d) * Math.min(gen.get(d), loadDay) * 0.9 / loadDay, 0, 1);
    const startMin = (midday ? 10 * 60 + 30 : 17 * 60 + 15) + Math.floor(between(rt, 0, 50));
    const endMin = startMin + Math.ceil(kwh / (midday ? 5.5 : 11) * 60);
    const hm = (m) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}:00`;
    const created = `${d}T${hm(startMin)}${berlinOffset(d)}`;
    const meterStart = evStart + sum(ev, START, d);
    const price = kwh * ((1 - solar) * gridCt(d) + solar * feedCt) / 100;
    evSessions.push({
      id: 'evs_' + createHash('sha1').update(`${created}|Wallbox`).digest('hex').slice(0, 12),
      meter_id: mEv.id, created, finished: `${d}T${hm(endMin)}${berlinOffset(d)}`, date: d,
      loadpoint: 'Wallbox', vehicle: '', charged_kwh: round(kwh, 3), solar_pct: round(solar * 100, 1),
      price_eur: round(price, 2), price_per_kwh: round(price / kwh, 4),
      meter_start: round(meterStart, 3), meter_stop: round(meterStart + kwh, 3), source: 'evcc',
    });
  }

  // v3.3.0 (F1021) — Viertelstunden 2025: die Wallbox aus ihren Ladevorgängen,
  // dazu die Börsenpreise je Viertelstunde (SMARD, demo-data/sources/). Die
  // Wärmepumpe ist gesteuert: Sie läuft bevorzugt im Niedrigtarif-Fenster
  // (00–06 Uhr) und meidet 17–20 Uhr.
  // v3.5.0 (N1026) — Netzbezug des Haushalts, Erzeugung, Einspeisung und
  // Speicher je Viertelstunde aus einer Rechnung (dispatchDay), damit jede
  // Viertelstunde für sich aufgeht (Tagesfilm F1027).
  // v3.14.0 (Paket A2, E3) — Die Wärmepumpe hat einen eigenen Zähler hinter
  // keinem anderen: Ihr Tageswert (wpElec, jetzt nach eigener Physik) verteilt
  // sich nach hpShape auf die Viertelstunden des Tags und ergibt zwischen zwei
  // Ablesungen genau die Differenz der Stände (PersonaUseCasesTest). Haushalt,
  // PV, Speicher und Wallbox hängen nicht daran und bleiben byte-gleich.
  const hpShape = (h) => (h < 6 ? 1.7 : h >= 17 && h < 20 ? 0.35 : 1);
  const evSlots = new Map();
  for (const s of evSessions) {
    const a = Date.parse(s.created) / 1000, b = Date.parse(s.finished) / 1000;
    if (!(b > a)) continue;
    for (let t = Math.floor(a / 900) * 900; t < b; t += 900) {
      const overlap = Math.min(b, t + 900) - Math.max(a, t);
      if (overlap > 0) evSlots.set(t, (evSlots.get(t) ?? 0) + s.charged_kwh * overlap / (b - a));
    }
  }
  const QH_YEAR = 2025;
  const { clock } = yearSlots(QH_YEAR);
  const byDay = new Map();
  clock.forEach((c, i) => { if (!byDay.has(c.day)) byDay.set(c.day, []); byDay.get(c.day).push({ i, ts: c.ts, minute: c.minute }); });
  const flows = Object.fromEntries(['gen', 'feed', 'charge', 'discharge', 'grid'].map(k => [k, new Array(clock.length).fill(0)]));
  const rq = r('viertelstunden');
  const qhStats = { days: 0, scaled: 0, sunShare: 0, direct: 0, charge: 0, discharge: 0 };
  for (const [d, slots] of byDay) {
    const res = dispatchDay(slots, gen.get(d), household.get(d), directDay.get(d), charge.get(d), discharge.get(d),
      (ts) => evSlots.get(ts) ?? 0, rq);
    slots.forEach((s, k) => { for (const f of Object.keys(flows)) flows[f][s.i] = res[f][k]; });
    // Was sich in den Viertelstunden nicht unterbringen ließ (an Sommertagen trifft
    // die Nacht weniger Hausverbrauch, als der Speicher laut Tagesbilanz abgibt),
    // gilt auch für den Tag: Stände und Viertelstunden bleiben deckungsgleich.
    if (res.directShort + res.chargeShort + res.dischargeShort > 0) {
      directDay.set(d, directDay.get(d) - res.directShort);
      charge.set(d, charge.get(d) - res.chargeShort);
      discharge.set(d, discharge.get(d) - res.dischargeShort);
      feedIn.set(d, feedIn.get(d) + res.directShort + res.chargeShort);
      importHh.set(d, importHh.get(d) + res.directShort + res.dischargeShort);
    }
    qhStats.days++;
    if (res.scale < 0.999) qhStats.scaled++;
    qhStats.sunShare += res.a;
    qhStats.direct = Math.max(qhStats.direct, res.directShort);
    qhStats.charge = Math.max(qhStats.charge, res.chargeShort);
    qhStats.discharge = Math.max(qhStats.discharge, res.dischargeShort);
    if (process.env.ET_QH_DEBUG && res.dischargeShort + res.chargeShort + res.directShort > 0.001) {
      console.log('   ', d, { G: round(gen.get(d), 2), H: round(household.get(d), 2), D: round(directDay.get(d), 2), C: round(charge.get(d), 2),
        a: round(res.a, 3), scale: round(res.scale, 3), short: [res.directShort, res.chargeShort, res.dischargeShort].map(x => round(x, 3)) });
    }
  }
  const intervals = intervalSeries(QH_YEAR, [
    { utility: 'strom', meter: mHaus.id, values: flows.grid },
    { utility: 'strom', meter: mWp.id, daily: wpElec, shape: hpShape },
    { utility: 'strom', meter: mEv.id, slots: evSlots },
    { utility: 'pv_erzeugung', meter: mGen.id, values: flows.gen },
    { utility: 'pv_erzeugung', meter: mCharge.id, values: flows.charge },
    { utility: 'pv_erzeugung', meter: mDischarge.id, values: flows.discharge },
    { utility: 'pv_einspeisung', meter: mFeed.id, values: flows.feed },
  ]);
  console.log(`  Viertelstunden ${QH_YEAR}: ${qhStats.days} Tage, sonnengeführter Anteil Ø ${round(qhStats.sunShare / qhStats.days * 100, 1)} %, `
    + `gekürzter Eigenverbrauch an ${qhStats.scaled} Tagen, größter Rest (selbst/laden/entladen) `
    + `${round(qhStats.direct, 4)}/${round(qhStats.charge, 4)}/${round(qhStats.discharge, 4)} kWh`);

  // Stände erst jetzt: die Viertelstunden-Rechnung kann Tageswerte 2025 angepasst haben
  const hausReadings = readings('strom_haushalt', mHaus, dates, importHh, fromCommissioning(importHh), 1);
  const wpReadings = readings('strom_waermepumpe', mWp, dates, wpElec, 3412.6, 1);
  // Abrechnungen wie die App: Mengen linear aus den Ständen (v3.5.0, N1026: mit Versorgerrechnungen)
  const kwhHh = linearKwh(hausReadings), kwhWp = linearKwh(wpReadings);
  const sh2 = settle(hh2, kwhHh, '2024-01-01', '2025-01-01');
  const spH2 = settlementPayment(`${P}|sp|strom-2024`, '2025-01-24', sh2, 'Schlussrechnung Strom Direkt 12');
  hh2.special_payments.push(spH2);
  const sh3 = settle(hh3, kwhHh, '2025-01-01', '2026-01-01');
  const spH3 = settlementPayment(`${P}|sp|strom-2025`, '2026-01-23', sh3, 'Jahresabrechnung Strom');
  hh3.special_payments.push(spH3);
  const sw24 = settle(wpC, kwhWp, '2024-01-01', '2025-01-01');
  const spW24 = settlementPayment(`${P}|sp|wp-2024`, '2025-02-11', sw24, 'Jahresabrechnung Wärmepumpenstrom 2024', 85, '2025-03-01');
  wpC.special_payments.push(spW24);
  const sw25 = settle(wpC, kwhWp, '2025-01-01', '2026-01-01');
  const spW25 = settlementPayment(`${P}|sp|wp-2025`, '2026-02-10', sw25, 'Jahresabrechnung Wärmepumpenstrom 2025', ceilTo(sw25.cost / 12, 5), '2026-03-01');
  wpC.special_payments.push(spW25);
  const bills = [
    supplierBill(`${P}|bill|strom-2024`, mHaus.id, hh2, 'final', '2024-01-01', '2025-01-01', '2025-01-24', sh2, { sp: spH2 }),
    supplierBill(`${P}|bill|wp-2024`, mWp.id, wpC, 'annual', '2024-01-01', '2025-01-01', '2025-02-11', sw24, { sp: spW24 }),
    supplierBill(`${P}|bill|strom-2025`, mHaus.id, hh3, 'annual', '2025-01-01', '2026-01-01', '2026-01-23', sh3, { sp: spH3 }),
    supplierBill(`${P}|bill|wp-2025`, mWp.id, wpC, 'annual', '2025-01-01', '2026-01-01', '2026-02-10', sw25, { sp: spW25 }),
  ];

  const JULIA = 'Julia', BEN = 'Ben';
  const remHp = reminder(`${P}|rem|wartung`, 'Wartung Wärmepumpe', 'heizung_wartung', '2026-10-08', 'yearly', null, '2025-10-08', 'Jährliche Wartung durch den Fachbetrieb', BEN);
  const remPv = reminder(`${P}|rem|pv`, 'PV-Anlage prüfen', 'custom', '2027-04-20', 'yearly', null, '2026-04-20', 'Sichtprüfung der Module, Fehlerspeicher des Wechselrichters', JULIA);
  const remFilter = reminder(`${P}|rem|filter`, 'Filter der Lüftungsanlage wechseln', 'custom', '2026-09-10', 'custom-months', 4, '2026-05-10', 'Zu- und Abluftfilter, Ersatz liegt im Hauswirtschaftsraum', JULIA);

  return {
    id: P,
    // v3.6.0 — mit Steckzeiten (Anstecken bis Abstecken), nachdem die Viertelstunden stehen
    ev_sessions: evPlugTimes(evSessions, r('evcc-plug')),
    intervals,
    // Börsenpreise wie nach „Von SMARD laden“ — der dynamische Schattenvertrag rechnet damit
    market_prices: {
      source: 'smard', area: 'DE-LU', unit: 'ct/kWh',
      months: Object.fromEntries(Object.entries(SMARD_MONTHLY).filter(([ym]) => ym <= END.slice(0, 7)).map(([ym, v]) => [ym, { avg_ct: v }])),
      imported_at: EXPORTED_AT,
    },
    settings: {
      ...BASE_SETTINGS,
      active_utilities: ['strom', 'pv_einspeisung', 'pv_erzeugung', 'waerme'],
      wohnverhaeltnis: 'eigentum', wohnflaeche_m2: 150, gebaeudetyp: 'efh', wasser_personen_anzahl: 4,
      baujahr: 2016,   // v3.15.0 (K3b, F7) — Fußbodenheizung (Vorlauf 35 °C im Modell)
      warmwasser_energietraeger: 'strom',
      setup_persona: P,
    },
    reminders: [
      remHp, remPv,
      reminder(`${P}|rem|eichung`, 'Eichung Stromzähler', 'stromzaehler_eichung', '2030-10-12', 'custom-months', 96, '2022-10-12', 'Eichfrist nach MessEV'),
      remFilter,
    ],
    activity: (() => {
      const log = activityLog(P);
      log.successor('strom', hh, hh2, '2023-11-28', BEN);
      log.dismissed('r4', ['strom', mEv.id, '2023-11'], 'Strom Nov. 2023: statistische Anomalie', '2023-12-12', BEN,
        { note: 'Dienstwagen öfter zu Hause geladen', undone: { on: '2023-12-14', by: JULIA } });
      log.dismissed('r4', ['strom', mHaus.id, '2026-01'], 'Strom Jan. 2026: statistische Anomalie', '2026-02-14', BEN,
        { note: 'Kalte Wochen, viel zu Hause' });
      log.cancelled('strom', hh2, '2024-11-26', JULIA, { note: 'Wechsel nach Tarifvergleich' });
      log.successor('strom', hh2, hh3, '2024-11-26', JULIA);
      log.bill('strom', hh2, bills[0], true, JULIA);
      log.bill('strom', wpC, bills[1], false, BEN);
      log.bill('strom', hh3, bills[2], false, JULIA);
      log.bill('strom', wpC, bills[3], false, BEN);
      log.successor('strom', wpC, wpC2, '2026-05-19', BEN);
      log.reminder(remFilter, '2025-09-10', JULIA, { due: '2025-09-10', prev: '2025-05-10', next: '2026-01-10' });
      log.reminder(remHp, '2025-10-08', BEN, { due: '2025-10-08', prev: '2024-10-08', next: '2026-10-08',
        note: 'Kältekreis dicht, Filter gereinigt' });
      log.reminder(remFilter, '2026-01-10', BEN, { due: '2026-01-10', prev: '2025-09-10', next: '2026-05-10' });
      log.reminder(remPv, '2026-04-20', JULIA, { due: '2026-04-20', prev: '2025-04-20', next: '2027-04-20',
        note: 'Module sauber, Wechselrichter ohne Fehler' });
      log.reminder(remFilter, '2026-05-10', JULIA, { due: '2026-05-10', prev: '2026-01-10', next: '2026-09-10' });
      return log.entries;
    })(),
    utilities: {
      strom: {
        meters: [mHaus, mWp, mEv],
        readings: [
          ...hausReadings,
          ...wpReadings,
          ...readings('strom_wallbox', mEv, dates, ev, fromCommissioning(ev), 1),
        ],
        contracts: [hh, hh2, hh3, dyn, wpC, wpC2],
        bills,
      },
      pv_einspeisung: { meters: [mFeed], readings: readings('pv_einspeisung', mFeed, dates, feedIn, fromCommissioning(feedIn), 1), contracts: [eeg] },
      pv_erzeugung: {
        meters: [mGen, mCharge, mDischarge],
        readings: [
          ...readings('pv_erzeugung_wr', mGen, dates, gen, fromCommissioning(gen), 1),
          ...readings('pv_speicher_laden', mCharge, dates, charge, fromCommissioning(charge), 1),
          ...readings('pv_speicher_entladen', mDischarge, dates, discharge, fromCommissioning(discharge), 1),
        ],
      },
      waerme: { meters: [mHeat], readings: readings('waerme_waermepumpe', mHeat, dates, wpHeat, 11874, 1) },
    },
    tenancies: [],
    tenancy_statements: [],
    summary: { haushalt_bezug: importHh, haushalt_last: household, wallbox: ev, waermepumpe_strom: wpElec, waermepumpe_waerme: wpHeat, pv: gen, einspeisung: feedIn, speicher_laden: charge, speicher_entladen: discharge },
  };
}

// ═════════════════════════════════════════════════════════════════════════
// v3.15.0 (F1052, #100) — Wohnung mit Balkonkraftwerk: zwei Personen zur Miete,
// Heizung über die Nebenkosten (kein eigener Zähler), Strom und ein Balkonkraftwerk
// ═════════════════════════════════════════════════════════════════════════
//
// Eigene Physik je Stunde, ohne Rechnung und Konstanten der App (Lektion 85, gegen den Zirkelschluss):
//   Erzeugung   aus der Einstrahlung des Tags (RAD) und der Sonnenhöhe je Stunde (sunSin): zwei Module mit zusammen
//               0,86 kWp steil (60°) am Balkongeländer nach Süden (im Winter verhältnismäßig mehr, im Sommer weniger als
//               eine flache Fläche), Wolken als träges Rauschen je Stunde, Wechselrichter 800 VA (je Stunde höchstens
//               0,8 kWh, darüber abgeregelt).
//   Verbrauch   Grundlast (Kühlschrank, Bereitschaft) und ein Lastgang der Wohnung (HOUSE_HOURLY), werktags tagsüber
//               weniger (beide außer Haus), Jahreszeit, Abwesenheiten, Rauschen je Tag und Stunde.
//   Zähler      moderne Messeinrichtung mit Rücklaufsperre: Bezug = Verbrauch − selbst genutzt, je Stunde. Was ins Netz
//               geht, zählt niemand (kein Einspeisezähler).
//   Wahrheit    selbst genutzt = je Stunde min(Erzeugung, Verbrauch). Der Anteil über den Zeitraum der Daten ergibt die
//               Annahme in den Einstellungen (auf 5 % gerundet); die Wahrheit je Monat steht in
//               tests/fixtures/plug-in-truth/wohnung-balkonkraftwerk.json (PlugInPersonaTest: Annahme nahe der Wahrheit).
// Die Erzeugung kommt als Tagesstand um 0 Uhr aus Home Assistant (Notiz und Herkunft wie IngestService).

const PLUG_IN_KWP = 0.86, PLUG_IN_MAX_KWH_H = 0.8;
/** Ertrag einer steilen Fläche (60°) nach Süden gegen die Einstrahlung auf die Waagerechte, mit Verlusten: im Winter mehr. */
const plugInTilt = (d) => 0.8 * (1 + 0.25 * Math.cos(2 * Math.PI * (doy(d) - 355) / 365.25));

function plugInModel(P, commissioned, away) {
  const r = (k) => seeded(`${P}|${k}`);
  const rd = r('verbrauch'), rh = r('lastgang'), rc = r('wolken');
  const gen = new Map(), load = new Map(), direct = new Map(), grid = new Map();
  for (const d of days(SIM_START, END_EXCL)) {
    const dow = new Date(d + 'T12:00:00Z').getUTCDay();
    const out = dow >= 1 && dow <= 5 && !inRanges(d, away);   // werktags 8 bis 16 Uhr außer Haus
    const base = inRanges(d, away) ? 0.045 : 0.06;              // Grundlast je Stunde
    const dayKwh = inRanges(d, away) ? 24 * base : 5.3 * season(d, 0.14) * Math.max(0.55, 1 + 0.12 * gauss(rd));
    const w = HOUSE_HOURLY.map((x, h) => x * (out && h >= 8 && h <= 16 ? 0.45 : 1) * Math.max(0.3, 1 + 0.3 * gauss(rh)));
    const ws = w.reduce((a, b) => a + b, 0);
    const loadH = w.map(x => base + Math.max(0, dayKwh - 24 * base) * x / ws);
    // Erzeugung je Stunde: Sonnenhöhe in der Mitte der Stunde (Ortszeit), Wolken, Tagessumme aus der Einstrahlung
    const G = d < commissioned ? 0 : RAD.get(d) * PLUG_IN_KWP * plugInTilt(d);
    let ar = 0;
    const sw = HOUSE_HOURLY.map((_, h) => {
      ar = 0.7 * ar + 0.5 * gauss(rc);
      const ts = Date.parse(`${d}T${String(h).padStart(2, '0')}:30:00${berlinOffset(d)}`) / 1000 - 450;
      return Math.max(0, sunSin(ts) - 0.02) ** 1.15 * Math.max(0.1, 1 + 0.35 * ar);
    });
    const ss = sw.reduce((a, b) => a + b, 0);
    const genH = sw.map(x => (ss > 0 ? Math.min(PLUG_IN_MAX_KWH_H, G * x / ss) : 0));
    const directH = genH.map((g, h) => Math.min(g, loadH[h]));
    const tot = (a) => a.reduce((s, x) => s + x, 0);
    gen.set(d, tot(genH)); load.set(d, tot(loadH)); direct.set(d, tot(directH)); grid.set(d, tot(loadH) - tot(directH));
  }
  return { gen, load, direct, grid };
}

const PLUG_IN_COMMISSIONED = '2025-04-01';

function wohnungBalkonkraftwerk() {
  const P = 'wohnung-balkonkraftwerk';
  const r = (k) => seeded(`${P}|${k}`);
  const dates = readingDates(r('dates'));
  const away = [['2023-08-12', '2023-08-26'], ['2024-07-20', '2024-08-03'], ['2025-08-09', '2025-08-23']];
  const COMMISSIONED = PLUG_IN_COMMISSIONED;
  const { gen, load, direct, grid } = plugInModel(P, COMMISSIONED, away);
  // Annahme in den Einstellungen: der wahre Anteil über den Zeitraum der Daten, auf 5 % gerundet
  const share = sum(direct, COMMISSIONED, END) / sum(gen, COMMISSIONED, END);
  const assumedPct = Math.round(share * 100 / 5) * 5;

  const mStrom = meter('m_strom_wohnung', 'Stromzähler Wohnung', '⚡', 'Moderne Messeinrichtung mit Rücklaufsperre im Zählerschrank',
    device('d_strom_wohnung', 'S-2022-5531', '2022-08-23'),
    { malo_id: malo('5444555666'), baseline_events: [{ date: COMMISSIONED, label: 'Balkonkraftwerk in Betrieb' }] });
  const mGen = meter('m_pv_balkon', 'Balkonkraftwerk', '🔆', 'Zwei Module am Balkongeländer, 800 VA; gemessen mit einer Messsteckdose in Home Assistant',
    device('d_pv_balkon', null, COMMISSIONED),
    { plug_in: true, investment_eur: 480, commissioned_on: COMMISSIONED, external_id: 'sensor.balkonkraftwerk_energie' });

  const stromReadings = readings('strom_wohnung', mStrom, dates, grid, 31842.6, 1);
  // Tagesstände um 0 Uhr aus Home Assistant, ab dem Tag der Inbetriebnahme
  const genReadings = readings('pv_balkon', mGen, [...days(COMMISSIONED, END_EXCL)], gen, 0, 2)
    .map(x => ({ ...x, note: 'Home Assistant', source: 'ingest' }));

  // Strom: Grundversorger bis Ende 2024, dann ein Online-Tarif, der ohne Kündigung weiterläuft
  const kwhStrom = linearKwh(stromReadings);
  const c1 = contract('c_strom_basis', mStrom.id, 'Stadtwerke Musterstadt', 'Strom Basis 24', '2022-08-23', '2024-12-31', {
    wp: wp(['2022-08-23', 36.9], ['2023-01-01', 41.2], ['2024-01-01', 35.4]), bp: bp(['2022-08-23', 11.2], ['2023-01-01', 12.6]),
    ap: ap(['2022-08-23', 52], ['2023-01-01', 64], ['2024-01-01', 58]), notice: 1,
  });
  const st1 = settle(c1, kwhStrom, '2024-01-01', '2025-01-01');
  const sp1 = settlementPayment(`${P}|sp|strom-2024`, '2025-01-21', st1, 'Schlussrechnung Strom Basis 24');
  c1.special_payments.push(sp1);
  const c2 = contract('c_strom_online', mStrom.id, 'Beispiel-Energie', 'Strom Online 12', '2025-01-01', '2025-12-31', {
    wp: wp(['2025-01-01', 29.8]), bp: bp(['2025-01-01', 11.9]), ap: ap(['2025-01-01', 56]), notice: 1, renews: true,
    notes: 'Verlängert sich ohne Kündigung, danach monatlich kündbar',
  });
  const st2 = settle(c2, kwhStrom, '2025-01-01', '2026-01-01');
  const sp2 = settlementPayment(`${P}|sp|strom-2025`, '2026-01-20', st2, 'Jahresabrechnung Strom', ceilTo(st2.cost / 12, 1), '2026-02-01');
  c2.special_payments.push(sp2);
  const bills = [
    supplierBill(`${P}|bill|strom-2024`, mStrom.id, c1, 'final', '2024-01-01', '2025-01-01', '2025-01-21', st1, { sp: sp1 }),
    supplierBill(`${P}|bill|strom-2025`, mStrom.id, c2, 'annual', '2025-01-01', '2026-01-01', '2026-01-20', st2, { sp: sp2 }),
  ];

  const NORA = 'Nora', JAN = 'Jan';
  const remClean = reminder(`${P}|rem|module`, 'Balkonmodule reinigen', 'custom', '2027-04-15', 'yearly', null, '2026-04-18',
    'Staub und Blütenpollen kosten Ertrag; nur mit Wasser und weicher Bürste', JAN);
  const remTarif = reminder(`${P}|rem|tarif`, 'Stromtarif vergleichen', 'custom', '2026-11-15', 'yearly', null, '2025-11-15',
    'Vertrag läuft weiter und ist monatlich kündbar', NORA);

  return {
    id: P,
    settings: {
      ...BASE_SETTINGS,
      active_utilities: ['strom', 'pv_erzeugung'],
      wohnverhaeltnis: 'miete', wohnflaeche_m2: 58, gebaeudetyp: 'whg', wasser_personen_anzahl: 2,
      baujahr: 2004,   // v3.15.0 (K3b, F7)
      pv_assumed_self_consumption_pct: assumedPct,
      setup_persona: P,
    },
    reminders: [remClean, remTarif],
    activity: (() => {
      const log = activityLog(P);
      log.successor('strom', c1, c2, '2024-11-12', NORA);
      log.bill('strom', c1, bills[0], true, NORA);
      log.bill('strom', c2, bills[1], false, NORA);
      log.reminder(remTarif, '2025-11-15', NORA, { due: '2025-11-15', prev: null, next: '2026-11-15',
        note: 'Angebote verglichen, der Tarif bleibt' });
      log.reminder(remClean, '2026-04-18', JAN, { due: '2026-04-15', prev: null, next: '2027-04-15' });
      return log.entries;
    })(),
    utilities: {
      strom: { meters: [mStrom], readings: stromReadings, contracts: [c1, c2], bills },
      pv_erzeugung: { meters: [mGen], readings: genReadings },
    },
    tenancies: [],
    tenancy_statements: [],
    summary: { strom_bezug: grid, verbrauch: load, erzeugung: gen, selbst_genutzt: direct },
    // nur für die Wahrheit (tests/fixtures/plug-in-truth), nicht im Beispielhaushalt
    truth: { commissioned: COMMISSIONED, gen, direct, load, assumedPct },
  };
}

/** Wahrheit des Balkonkraftwerks je Monat (Erzeugung, selbst genutzt) über den Zeitraum der Daten [Inbetriebnahme, END). */
function plugInTruthJson(p) {
  const t = p.truth;
  const months_ = {};
  for (const ym of months(t.commissioned, END)) {
    const a = ym + '-01', b = addMonths(a, 1) < END ? addMonths(a, 1) : END;
    months_[ym] = { generation_kwh: round(sum(t.gen, a, b), 3), self_consumption_kwh: round(sum(t.direct, a, b), 3) };
  }
  const g = sum(t.gen, t.commissioned, END), s = sum(t.direct, t.commissioned, END);
  return JSON.stringify({
    _comment: 'v3.15.0 (F1052) — Wahrheit des Beispielhaushalts „Wohnung mit Balkonkraftwerk“ aus dem Stundenmodell von tools/build-personas.mjs (plugInModel), nicht aus der App. Zeitraum [from, until): die Tagesstände der Erzeugung bis zum letzten Tag der Daten.',
    persona: p.id, from: t.commissioned, until: END,
    generation_kwh: round(g, 3), self_consumption_kwh: round(s, 3), share_pct: round(s / g * 100, 2),
    assumed_pct: t.assumedPct, load_kwh: round(sum(t.load, t.commissioned, END), 3),
    months: months_,
  }, null, 2) + '\n';
}

// ═════════════════════════════════════════════════════════════════════════
// Demohaus D1 — ein Haushalt für Energietracker, Home Assistant und evcc
// ═════════════════════════════════════════════════════════════════════════
//
// Das Demohaus (W2-106) startet Home Assistant, die Integration, den Energietracker und evcc mit einem Haushalt; alle
// zeigen dieselben Zahlen. Grundlage ist „eigenheim-modern“ (Physik aus modernModel, eigene Zufallsreihen), dazu
// Wasser. Eine Wahrheit, vier Dateien unter demo-data/demohaus/ (nicht personas/: kein Beispielhaushalt der App):
//
//   truth.json            Tageswerte je Zähler in ganzen Wh bzw. Litern — die Quelle der drei Fassungen
//   energietracker.json   Sicherung wie ein Export (backup_version 3.0), Stände täglich wie ein Push aus Home
//                         Assistant (Herkunft `ingest`, Alias `external_id`): Stand am Tag D = Zähler um 0 Uhr von D
//                         (so zählt die App, Ablesung D bis D − 1), Monatswerte der App = Summe der Tage des Monats
//   homeassistant.json    Langzeitstatistik je Zähler (`demohaus:<schlüssel>`) stündlich, die Stunden eines Tags in
//                         Ortszeit ergeben genau seinen Tageswert; Energie-Einstellungen im Format 2026.12
//   evcc.json             Ladevorgänge für die Tabelle `sessions` von evcc 0.319, je Ladetag einer, Summe = Wallbox
//   viertelstunden.json   Nachtrag B (F3): die Viertelstunden der Stromzähler ab dem 1.1. des Vorjahrs (ganze Wh, Stunde = Summe
//                         der vier) und Börsenpreise 2025; daraus legt „ausrichten“ Vorjahr und letzte Monate im Energietracker an
//
// Je Tag rechnet dispatchDay die Viertelstunden (PV nach Sonnenstand, Haushalt, Speicher, Wallbox aus dem Ladevorgang),
// Wärmepumpe und Wärmemenge folgen der Außentemperatur im Tagesgang, Wasser morgens und abends (Gießen an warmen
// Abenden). Auf heute verschiebt tools/demohaus.mjs („ausrichten“), geprüft wird mit „pruefen“.

const DEMOHAUS_DIR = join(ROOT, 'demo-data', 'demohaus');
/** Zähler des Demohauses mit Anbindung an Home Assistant: Schlüssel (Alias, Statistik) → Art, Zähler, Einheit, Name. */
const DEMOHAUS_METERS = {
  strom_haushalt: { utility: 'strom', meter: 'm_strom_haushalt', unit: 'kWh', name: 'Demohaus Netzbezug' },
  strom_waermepumpe: { utility: 'strom', meter: 'm_strom_waermepumpe', unit: 'kWh', name: 'Demohaus Wärmepumpe Strom' },
  strom_wallbox: { utility: 'strom', meter: 'm_strom_wallbox', unit: 'kWh', name: 'Demohaus Wallbox' },
  pv_erzeugung: { utility: 'pv_erzeugung', meter: 'm_pv_erzeugung_wr', unit: 'kWh', name: 'Demohaus PV-Erzeugung' },
  speicher_laden: { utility: 'pv_erzeugung', meter: 'm_pv_speicher_laden', unit: 'kWh', name: 'Demohaus Speicher Ladung' },
  speicher_entladen: { utility: 'pv_erzeugung', meter: 'm_pv_speicher_entladen', unit: 'kWh', name: 'Demohaus Speicher Entladung' },
  pv_einspeisung: { utility: 'pv_einspeisung', meter: 'm_pv_einspeisung', unit: 'kWh', name: 'Demohaus Einspeisung' },
  waerme_waermepumpe: { utility: 'waerme', meter: 'm_waerme_waermepumpe', unit: 'kWh', name: 'Demohaus Wärmemenge' },
  wasser: { utility: 'wasser', meter: 'm_wasser_haupt', unit: 'm³', name: 'Demohaus Wasser' },
};
const DEMOHAUS_LOADPOINT = 'Garage', DEMOHAUS_VEHICLE = 'Dienstwagen';
/**
 * Nachtrag C — Regeln für „ausrichten“ (tools/demohaus.mjs), damit Verträge, Fristen und Rechnungen an jedem Tag aktuell
 * sind; sie stehen in energietracker.json unter `demohaus_regeln` und werden nicht eingespielt.
 *   rechnungen  je Vertrag: Abrechnungsjahr = Kalenderjahr (Stichtag 01-01 wie in der App), jede abgeschlossene Periode nach
 *               der letzten Rechnung bekommt ihre Rechnung aus den Ständen, gerechnet wie settle()/waterSettle() hier,
 *               `nach_tagen` nach dem Periodenende (höchstens heute), mit gebuchter Rück- oder Nachzahlung und neuem
 *               Abschlag (auf `abschlag_auf` € aufgerundet); endet der Vertrag ohne Verlängerung, die Schlussrechnung.
 *   laufzeit    `bald`: Laufzeitende = Monatsletzter des Tags heute + `tage` — die Kündigungsfrist liegt immer 1 bis 2
 *               Monate voraus, „Zu tun“ erinnert an jedem Tag (R6 ab 90 Tagen); `jahr`: Verlängerung um ein Jahr,
 *               sobald der Kündigungstag vorbei ist (immer eine Frist in der Zukunft).
 * Wasser (öffentliche Versorgung) und die EEG-Vergütung (20 Jahre fest) haben keine Kündigungsfrist.
 */
const DEMOHAUS_REGELN = {
  format: 'Regeln für tools/demohaus.mjs ausrichten, werden nicht eingespielt (s. DEMOHAUS_REGELN in tools/build-personas.mjs).',
  rechnungen: [
    { utility: 'strom', contract_id: 'c_strom_online', notiz: 'Jahresabrechnung Strom', nach_tagen: 23, abschlag_auf: 5 },
    { utility: 'strom', contract_id: 'c_strom_waermepumpe', notiz: 'Jahresabrechnung Wärmepumpenstrom', schluss: 'Schlussrechnung Wärmepumpenstrom', nach_tagen: 41, abschlag_auf: 5 },
    { utility: 'strom', contract_id: 'c_strom_waermepumpe_2026', notiz: 'Jahresabrechnung Wärmepumpenstrom', nach_tagen: 41, abschlag_auf: 5 },
    { utility: 'wasser', contract_id: 'c_wasser_haus', notiz: 'Wasserabrechnung', nach_tagen: 48, abschlag_auf: 1, wasser: true },
  ],
  laufzeit: [
    { utility: 'strom', contract_id: 'c_strom_online', art: 'bald', tage: 60 },
    { utility: 'strom', contract_id: 'c_strom_waermepumpe_2026', art: 'jahr' },
  ],
};

/** Nachtrag B (F3) — Zähler mit Viertelstunden im Energietracker (wie „eigenheim-modern“: Tagesfilm, Flexibilität). */
const DEMOHAUS_QH = ['strom_haushalt', 'strom_waermepumpe', 'strom_wallbox', 'pv_erzeugung', 'speicher_laden', 'speicher_entladen', 'pv_einspeisung'];
/** Wasser je Stunde (Ortszeit): morgens Bad und Küche, abends Kochen und Duschen. */
const WATER_HOURLY = [0.15, 0.08, 0.06, 0.06, 0.1, 0.45, 1.9, 2.5, 1.7, 0.9, 0.7, 0.8, 1.0, 0.8, 0.6, 0.6, 0.8, 1.2, 1.8, 2.1, 1.7, 1.2, 0.7, 0.35];

/**
 * Viertelstunden eines Tags in Ortszeit (Europe/Berlin): 92, 96 oder 100 Plätze mit Beginn (UTC-Sekunden) und Minute
 * des Tags. Mitternacht ist immer eine volle Stunde in UTC, je vier Plätze sind eine Stunde.
 */
function localDaySlots(d) {
  const t0 = Date.UTC(+d.slice(0, 4), +d.slice(5, 7) - 1, +d.slice(8, 10)) / 1000;
  const midnight = (t) => t - berlinAt(t - 7200).off;   // um 22 Uhr UTC des Vortags gilt der Versatz der Mitternacht
  const a = midnight(t0), b = midnight(t0 + 86400);
  const out = [];
  for (let ts = a; ts < b; ts += 900) out.push({ ts, minute: berlinAt(ts).minute });
  return out;
}
/** Je Stunde die Summe der vier Viertelstunden. */
const hourlyOf = (vals) => Array.from({ length: vals.length / 4 }, (_, j) => vals[4 * j] + vals[4 * j + 1] + vals[4 * j + 2] + vals[4 * j + 3]);
/**
 * Nachtrag D — unabhängig von der Maschine: Math.sin, cos, log, exp und pow rechnet V8 auf x86_64 und arm64 in der
 * letzten Stelle verschieden (die Bibliothek ist je Architektur anders übersetzt); +, −, ×, ÷ und sqrt sind überall
 * gleich. Eine Kommazahl geht darum erst gerundet in eine Entscheidung (Rundung, größter Rest, Vergleich): `fest` rundet
 * auf feste Stellen, Gewichte sind ganze Zahlen. Was in exakter Rechnung gleich ist, ist danach auch gleich, und den
 * Gleichstand entscheidet der Index. (Bis D1 kippte auf x86_64 am 16.10.2025 ein Gleichstand: eine Wh zwischen zwei
 * Viertelstunden des Netzbezugs.)
 */
const fest = (x, stellen = 6) => { const f = 10 ** stellen; return Math.round(x * f) / f; };
/** Tausendstel (Wh bzw. l) aus kWh bzw. m³: auf sechs Stellen gerundet, dann auf ganze. */
const milli = (x) => Math.round(fest(x * 1000));
/** Gewicht eines Anteils in ganzen Millionsteln (bei kWh: mWh), nie negativ. */
const gewicht = (x) => Math.max(0, Math.round(x * 1e6));
/**
 * Ganze Teile von `parts`, die genau `total` ergeben: nach ganzzahligen Gewichten (gewicht) abgerundet, der Rest an die
 * größten Reste, bei gleichem Rest an den kleineren Index — alles in ganzen Zahlen (Produkte unter 2^53), exakt.
 */
function apportion(parts, total) {
  const w = parts.map(gewicht);
  const s = w.reduce((a, b) => a + b, 0);
  if (total <= 0) return parts.map(() => 0);
  if (s === 0) return parts.map((_, i) => (i === 0 ? total : 0));
  const out = [], rest = [];
  let verteilt = 0;
  w.forEach((x, i) => {
    const n = x * total;
    if (!Number.isSafeInteger(n)) throw new Error(`apportion: ${x} × ${total} zu groß`);
    let q = Math.floor(n / s), r = n - q * s;
    if (r < 0) { q--; r += s; } else if (r >= s) { q++; r -= s; }
    out.push(q); rest.push([r, i]); verteilt += q;
  });
  let offen = total - verteilt;
  rest.sort((a, b) => b[0] - a[0] || a[1] - b[1]);
  for (let k = 0; offen > 0; k++, offen--) out[rest[k % rest.length][1]]++;
  return out;
}
/** Gewichte auf Summe 1 (ohne Gewicht: gleich verteilt). */
const norm = (w) => { const s = w.reduce((a, b) => a + b, 0); return s > 0 ? w.map(x => x / s) : w.map(() => 1 / w.length); };

function demohaus() {
  const P = 'demohaus';
  const r = (k) => seeded(`${P}|${k}`);
  const away = [['2023-08-05', '2023-08-19'], ['2024-07-27', '2024-08-10'], ['2025-08-02', '2025-08-16'], ['2025-12-27', '2026-01-02']];
  const M = modernModel(P, away);
  const { COMMISSIONED, CAPACITY, WALLBOX, HOUSE, te, heatSh, heatWw, copWw, wpElec, wpHeat, household, ev, evDay, gen, charge, discharge, directDay } = M;

  // Wasser: vier Personen im Haus, im Sommer an warmen Tagen abends der Garten (ohne eigenen Zähler)
  const rw = r('wasser'), rg = r('garten');
  const wasserHaus = scaleTo(series(d => Math.max(0, 1 + 0.14 * gauss(rw)) * (inRanges(d, away) ? 0.04 : 1)), 150);
  const garten = scaleTo(series(d => {
    const m = +d.slice(5, 7);
    return m >= 5 && m <= 9 && !inRanges(d, away) && temp(d) > 17 && rg() < 0.6 ? temp(d) - 17 : 0;
  }), 18);

  // Verträge wie im Eigenheim modern, dazu Wasser
  const contracts = {
    hh: contract('c_strom_direkt', 'm_strom_haushalt', 'Energie Nordring', 'Strom Direkt 12', '2023-01-01', '2023-12-31', {
      wp: wp(['2023-01-01', 39.5]), bp: bp(['2023-01-01', 13.9]), ap: ap(['2023-01-01', 95]), notice: 1,
    }),
    hh2: contract('c_strom_direkt_2024', 'm_strom_haushalt', 'Energie Nordring', 'Strom Direkt 12 — Verlängerung', '2024-01-01', '2024-12-31', {
      wp: wp(['2024-01-01', 32.9]), bp: bp(['2024-01-01', 13.9]), ap: ap(['2024-01-01', 82]), notice: 1,
    }),
    // Nachtrag C — verlängert sich ohne Kündigung; das Ende legt „ausrichten“ relativ zu heute (DEMOHAUS_REGELN)
    hh3: contract('c_strom_online', 'm_strom_haushalt', 'Beispiel-Energie', 'Strom Online 24', '2025-01-01', '2026-12-31', {
      wp: wp(['2025-01-01', 29.8]), bp: bp(['2025-01-01', 12.9]), ap: ap(['2025-01-01', 76]), notice: 1, guarantee: '2026-12-31', renews: true,
      bonuses: [{ credit_date: '2025-03-15', amount_eur: 100, type: 'neukunde', label: 'Neukundenbonus' }],
    }),
    dyn: contract('c_strom_dynamisch', 'm_strom_haushalt', 'Beispiel-Energie', 'Strom Dynamisch', '2027-01-01', null, {
      notes: 'Angebot mit Börsenstrompreis, zum Vergleich', shadow: 'Strom Dynamisch', notice: 1,
      extra: { price_model: 'dynamic', dynamic: { markup_ct_per_kwh: 19.4, base_eur_month: 11.9, vat_pct: 19, weighting: 'flat' } },
    }),
    wpC: contract('c_strom_waermepumpe', 'm_strom_waermepumpe', 'Stadtwerke Musterstadt', 'Wärmepumpenstrom', '2022-11-01', '2026-09-30', {
      notes: 'Steuerbare Verbrauchseinrichtung nach § 14a EnWG, Modul 1',
      wp: wp(['2022-11-01', 31.9], ['2023-01-01', 36.4], ['2024-01-01', 27.9], ['2025-01-01', 25.6], ['2026-01-01', 24.9]),
      bp: bp(['2022-11-01', 9.5], ['2024-01-01', 10.9]),
      ap: ap(['2022-11-01', 105], ['2024-03-01', 95]), notice: 1, noticeMode: 'month_end', renews: false,
      extra: { grid_reduction: [{ from: '2024-04-01', eur_per_year: 152.4, module: 1 }], grid_tou: GRID_TOU },
    }),
    // Nachtrag C — 24 Monate fest, Kündigung zum Laufzeitende, danach Verlängerung um je ein Jahr (DEMOHAUS_REGELN)
    wpC2: contract('c_strom_waermepumpe_2026', 'm_strom_waermepumpe', 'Energie Nordring', 'Nordring Wärme 24', '2026-10-01', '2028-09-30', {
      notes: 'Steuerbare Verbrauchseinrichtung nach § 14a EnWG, Modul 1',
      wp: wp(['2026-10-01', 23.9]), bp: bp(['2026-10-01', 9.9]), ap: ap(['2026-10-01', 80]), notice: 1, renews: true,
      minTerm: '2028-09-30', guarantee: '2027-09-30',
      extra: { grid_reduction: [{ from: '2026-10-01', eur_per_year: 152.4, module: 1 }], grid_tou: GRID_TOU },
    }),
    eeg: contract('c_pv_eeg', 'm_pv_einspeisung', 'Netzbetrieb Mitte', 'EEG-Einspeisevergütung', COMMISSIONED, '2043-12-31', {
      notes: 'Feste Einspeisevergütung über 20 Jahre nach EEG 2023, §48 (Anlagen ≤ 10 kWp). Nach Ablauf typischerweise Vermarktung über sonstige Direktvermarktung.',
      wp: wp([COMMISSIONED, 8.2]),
    }),
  };
  const { hh, hh2, hh3, dyn, wpC, wpC2, eeg } = contracts;
  const water = {
    id: 'c_wasser_haus', meter_id: 'm_wasser_haupt', provider: 'Wasserwerke Musterstadt', tariff_name: 'Trink-, Schmutz- und Niederschlagswasser',
    start: '2023-01-01', end: null, notes: 'Standard-Haushaltstarif',
    trinkwasser: { working_prices: prices('ct_per_m3', [['2023-01-01', 228], ['2024-01-01', 241], ['2025-01-01', 252], ['2026-01-01', 263]]),
      base_prices: bp(['2023-01-01', 7.9], ['2024-01-01', 8.4], ['2025-01-01', 8.9]) },
    schmutzwasser: { basis: 'trinkwasser', separater_zaehler_meter_id: null, abzug_meter_ids: [],
      working_prices: prices('ct_per_m3', [['2023-01-01', 268], ['2024-01-01', 282], ['2025-01-01', 297], ['2026-01-01', 309]]) },
    niederschlagswasser: { rates: [{ from: '2023-01-01', eur_per_m2_year: 1.35, versiegelte_flaeche_m2: 160 }, { from: '2025-01-01', eur_per_m2_year: 1.48, versiegelte_flaeche_m2: 160 }] },
    advance_payments: ap(['2023-01-01', 85], ['2025-03-01', 92]), bonuses: [], special_payments: [],
    is_shadow: false, shadow_label: null,
    notice_period_months: null, notice_period_days: null, notice_mode: null, auto_renews: null,
    min_term_end: null, price_guarantee_until: null, signup_bonus_eur: null,
  };

  // Ladevorgänge wie evcc sie führt: einer je Ladetag, mittags im Sommerhalbjahr (5,5 kW), sonst abends (11 kW);
  // geladen wird gleich nach dem Anstecken, die Menge ist der Tageswert der Wallbox in ganzen Wh
  const rt = r('evcc');
  const hm = (m) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}:00`;
  const sessions = [];
  for (const d of days(START, END_EXCL)) {
    const wh = milli(ev.get(d));
    if (!(wh > 0)) continue;
    const midday = evDay.get(d) >= 0.3;
    const startMin = (midday ? 10 * 60 + 30 : 17 * 60 + 15) + Math.floor(between(rt, 0, 50));
    const chargeMin = Math.ceil(wh / 1000 / (midday ? 5.5 : 11) * 60);
    sessions.push({ day: d, wh, created: `${d}T${hm(startMin)}${berlinOffset(d)}`, finished: `${d}T${hm(startMin + chargeMin)}${berlinOffset(d)}`, chargeMin });
  }
  const evSlots = new Map();
  for (const s of sessions) {
    const a = Date.parse(s.created) / 1000, b = Date.parse(s.finished) / 1000;
    for (let t = Math.floor(a / 900) * 900; t < b; t += 900) {
      const overlap = Math.min(b, t + 900) - Math.max(a, t);
      if (overlap > 0) evSlots.set(t, (evSlots.get(t) ?? 0) + s.wh / 1000 * overlap / (b - a));
    }
  }

  // Jeder Tag in Viertelstunden (dispatchDay), daraus Stunden in ganzen Wh bzw. Litern; die Summe der Stunden ist der
  // Tageswert (Wahrheit). Stunden sind volle Stunden in UTC, die eines Tags beginnen um 0 Uhr Ortszeit.
  // Nachtrag B (F3) — die Stromzähler erst in ganzen Wh je Viertelstunde, die Stunde ist die Summe ihrer vier; die
  // Viertelstunden ab dem 1. Januar des Vorjahrs vor dem letzten Tag gehen in viertelstunden.json (Quelle der
  // Viertelstunden im Energietracker). So früh beginnt jeder Quelltag, den „ausrichten“ für das ganze Vorjahr von heute
  // (Flexibilität) und die letzten Monate (Tagesfilm) braucht: Gestern liegt höchstens ein Jahr nach dem verschobenen Ende.
  const rq = r('viertelstunden');
  const keys = Object.keys(DEMOHAUS_METERS);
  const truth = Object.fromEntries(keys.map(k => [k, []]));
  const hourly = Object.fromEntries(keys.map(k => [k, []]));
  const quarter = Object.fromEntries(DEMOHAUS_QH.map(k => [k, []]));
  const qhFrom = `${+END.slice(0, 4) - 1}-01-01`;
  const evSolarWh = new Map();
  const qh = { days: 0, scaled: 0 };
  for (const d of days(START, END_EXCL)) {
    const slots = localDaySlots(d);
    const res = dispatchDay(slots, gen.get(d), household.get(d), directDay.get(d), charge.get(d), discharge.get(d),
      (ts) => evSlots.get(ts) ?? 0, rq);
    qh.days++;
    if (res.scale < 0.999) qh.scaled++;
    const evs = slots.map(s => evSlots.get(s.ts) ?? 0);
    evSolarWh.set(d, milli(evs.reduce((t, e, i) => t + Math.min(e, Math.max(0, res.direct[i] - res.hh[i])), 0)));
    const hours = Array.from({ length: slots.length / 4 }, (_, j) => berlinAt(slots[4 * j].ts).hour);
    // Wärmepumpe nach der Außentemperatur im Tagesgang (Minimum gegen 3 Uhr, Maximum gegen 15 Uhr), Warmwasser
    // morgens und abends; Strom je Stunde nach der Leistungszahl dieser Stunde, Wärme nach dem Bedarf
    const t = TEMPS[d];
    const tAt = (h) => t.avg + (t.max - t.min) / 2 * Math.cos(2 * Math.PI * (h - 15) / 24);
    const flow = heatingCurve(te.get(d), HOUSE.room(d), [-12, 35, 5], 26).flow;
    const shW = norm(hours.map(h => Math.max(0, HOUSE.room(d) - tAt(h))));
    const wwW = norm(hours.map(h => (h === 6 || h === 7 ? 3 : h >= 18 && h <= 20 ? 2 : 0.1)));
    const heatH = hours.map((h, j) => heatSh.get(d) * shW[j] + heatWw.get(d) * wwW[j]);
    const elecH = hours.map((h, j) => heatSh.get(d) * shW[j] / heatPumpCop(flow, tAt(h)) + heatWw.get(d) * wwW[j] / copWw(d) + 0.25 / hours.length);
    const waterH = hours.map(h => wasserHaus.get(d) * WATER_HOURLY[h] + garten.get(d) * (h >= 19 && h <= 21 ? 1 : 0));
    const day = {
      strom_haushalt: hourlyOf(res.grid), strom_waermepumpe: elecH, strom_wallbox: hourlyOf(evs), pv_erzeugung: hourlyOf(res.gen),
      speicher_laden: hourlyOf(res.charge), speicher_entladen: hourlyOf(res.discharge), pv_einspeisung: hourlyOf(res.feed),
      waerme_waermepumpe: heatH, wasser: waterH,
    };
    const totals = {
      strom_waermepumpe: wpElec.get(d), waerme_waermepumpe: wpHeat.get(d), wasser: wasserHaus.get(d) + garten.get(d),
    };
    const quarters = {
      strom_haushalt: res.grid, strom_waermepumpe: elecH.flatMap(v => [v / 4, v / 4, v / 4, v / 4]), strom_wallbox: evs,
      pv_erzeugung: res.gen, speicher_laden: res.charge, speicher_entladen: res.discharge, pv_einspeisung: res.feed,
    };
    for (const k of keys) {
      const total = k === 'strom_wallbox' ? sessions.filter(s => s.day === d).reduce((x, s) => x + s.wh, 0)
        : milli(totals[k] ?? day[k].reduce((a, b) => a + b, 0));
      truth[k].push(total);
      if (quarters[k]) {
        const q = apportion(quarters[k], total);
        hourly[k].push(...hourlyOf(q));
        if (d >= qhFrom) quarter[k].push(...q);
      } else {
        hourly[k].push(...apportion(day[k], total));
      }
    }
  }
  const nDays = daysBetween(START, END_EXCL);
  console.log(`  Demohaus: ${qh.days} Tage in Viertelstunden, gekürzter Eigenverbrauch an ${qh.scaled} Tagen, ${hourly.strom_haushalt.length} Stunden je Zähler, `
    + `Viertelstunden ab ${qhFrom}: ${quarter.strom_haushalt.length}`);

  // Zählerstände wie ein Push aus Home Assistant: täglich, Stand am Tag D = Zähler um 0 Uhr (letzter Stand am Tag nach
  // dem letzten Tag mit Werten). Anfangsstände wie im Eigenheim modern, auf Wh bzw. Liter gerundet.
  const base = {
    strom_haushalt: sum(M.importHh, COMMISSIONED, START), strom_waermepumpe: 3412.6, strom_wallbox: sum(ev, COMMISSIONED, START),
    pv_erzeugung: sum(gen, COMMISSIONED, START), speicher_laden: sum(charge, COMMISSIONED, START), speicher_entladen: sum(discharge, COMMISSIONED, START),
    pv_einspeisung: sum(M.feedIn, COMMISSIONED, START), waerme_waermepumpe: 11874, wasser: 287.412,
  };
  const baseMilli = Object.fromEntries(keys.map(k => [k, milli(base[k])]));
  const counterOn = (k) => { const out = [baseMilli[k]]; for (const v of truth[k]) out.push(out.at(-1) + v); return out; };
  const counters = Object.fromEntries(keys.map(k => [k, counterOn(k)]));
  const dayList = [...days(START, addDays(END_EXCL, 1))];   // START … END_EXCL: nDays + 1 Stände
  const pushReadings = (k, m) => dayList.map((date, i) => ({
    id: `${compact(date)}-${hex(`${P}|reading|${k}|${date}`, 8)}`, meter_id: m.id, device_id: m.devices[0].id, date,
    counter: counters[k][i] / 1000, price_cents: null, note: 'Home Assistant', is_estimated: false, is_future: false, source: 'ingest',
  }));

  // Zähler: wie im Eigenheim modern, jeder mit seinem Alias (`external_id`) für den Push aus Home Assistant
  const ext = (k) => ({ external_id: k });
  const mHaus = meter('m_strom_haushalt', 'Haushalt (Bezug)', '⚡', 'Zweirichtungszähler im Zählerschrank',
    device('d_strom_haushalt', 'S-2023-0418', COMMISSIONED), { malo_id: malo('5777888999'), ...ext('strom_haushalt') });
  const mWp = meter('m_strom_waermepumpe', 'Wärmepumpe', '⚡', 'Eigener Zähler, steuerbare Verbrauchseinrichtung',
    device('d_strom_waermepumpe', 'S-2022-1012', '2022-10-12'), { role: 'heat_pump', heat_source: true, malo_id: malo('5777888000'), ...ext('strom_waermepumpe') });
  const mEv = { ...meter('m_strom_wallbox', 'Wallbox', '🔌', 'MID-Zähler in der Wallbox, Ladestrom des Dienstwagens',
    device('d_strom_wallbox', 'EV-2023-0233', WALLBOX), { role: 'ev_charger', ...ext('strom_wallbox') }), parent_meter_id: mHaus.id };
  const mGen = meter('m_pv_erzeugung_wr', 'Wechselrichter', '🔆', '9,8 kWp, Ost- und Westdach',
    device('d_pv_erzeugung_wr', 'WR-2023-5501', COMMISSIONED), { investment_eur: 24800, commissioned_on: COMMISSIONED, ...ext('pv_erzeugung') });
  const mCharge = meter('m_pv_speicher_laden', 'Speicher Ladung', '🔋', 'Batteriespeicher im Hauswirtschaftsraum',
    device('d_pv_speicher_laden', 'BAT-2023-0310', COMMISSIONED), { role: 'battery_charge', battery_capacity_kwh: CAPACITY, ...ext('speicher_laden') });
  const mDischarge = meter('m_pv_speicher_entladen', 'Speicher Entladung', '🔋', 'Batteriespeicher im Hauswirtschaftsraum',
    device('d_pv_speicher_entladen', 'BAT-2023-0310', COMMISSIONED), { role: 'battery_discharge', ...ext('speicher_entladen') });
  const mFeed = meter('m_pv_einspeisung', 'Einspeisezähler', '☀️', 'Zweirichtungszähler, Einspeiseregister',
    device('d_pv_einspeisung', 'S-2023-0418', COMMISSIONED), ext('pv_einspeisung'));
  const mHeat = meter('m_waerme_waermepumpe', 'Wärmemengenzähler Wärmepumpe', '♨️', 'Im Vorlauf, misst Heizung und Warmwasser',
    device('d_waerme_waermepumpe', 'WMZ-2022-1012', '2022-10-12'), { role: 'heat_pump_output', heat_pump_meter_ids: [mWp.id], ...ext('waerme_waermepumpe') });
  const mWater = meter('m_wasser_haupt', 'Hauptzähler', '💧', 'Hausanschlussraum, Funkmodul für Home Assistant',
    device('d_wasser_haupt', 'W-2022-0815', '2022-08-15'), ext('wasser'));
  const meterOf = { strom_haushalt: mHaus, strom_waermepumpe: mWp, strom_wallbox: mEv, pv_erzeugung: mGen, speicher_laden: mCharge,
    speicher_entladen: mDischarge, pv_einspeisung: mFeed, waerme_waermepumpe: mHeat, wasser: mWater };
  const rs = Object.fromEntries(keys.map(k => [k, pushReadings(k, meterOf[k])]));

  // Abrechnungen wie die App aus den Ständen (täglich, also genau die Summe der Tage)
  const kwhHh = linearKwh(rs.strom_haushalt), kwhWp = linearKwh(rs.strom_waermepumpe);
  const sh2 = settle(hh2, kwhHh, '2024-01-01', '2025-01-01');
  const spH2 = settlementPayment(`${P}|sp|strom-2024`, '2025-01-24', sh2, 'Schlussrechnung Strom Direkt 12');
  hh2.special_payments.push(spH2);
  const sh3 = settle(hh3, kwhHh, '2025-01-01', '2026-01-01');
  const spH3 = settlementPayment(`${P}|sp|strom-2025`, '2026-01-23', sh3, 'Jahresabrechnung Strom');
  hh3.special_payments.push(spH3);
  const sw24 = settle(wpC, kwhWp, '2024-01-01', '2025-01-01');
  const spW24 = settlementPayment(`${P}|sp|wp-2024`, '2025-02-11', sw24, 'Jahresabrechnung Wärmepumpenstrom', 85, '2025-03-01');
  wpC.special_payments.push(spW24);
  const sw25 = settle(wpC, kwhWp, '2025-01-01', '2026-01-01');
  const spW25 = settlementPayment(`${P}|sp|wp-2025`, '2026-02-10', sw25, 'Jahresabrechnung Wärmepumpenstrom', ceilTo(sw25.cost / 12, 5), '2026-03-01');
  wpC.special_payments.push(spW25);
  const wa25 = waterSettle(water, linearKwh(rs.wasser), () => 0, '2025-01-01', '2026-01-01');
  const spWa25 = settlementPayment(`${P}|sp|wasser-2025`, '2026-02-18', wa25, 'Wasserabrechnung', ceilTo(wa25.cost / 12, 1), '2026-03-01');
  water.special_payments.push(spWa25);
  const bills = {
    strom: [
      supplierBill(`${P}|bill|strom-2024`, mHaus.id, hh2, 'final', '2024-01-01', '2025-01-01', '2025-01-24', sh2, { sp: spH2 }),
      supplierBill(`${P}|bill|wp-2024`, mWp.id, wpC, 'annual', '2024-01-01', '2025-01-01', '2025-02-11', sw24, { sp: spW24 }),
      supplierBill(`${P}|bill|strom-2025`, mHaus.id, hh3, 'annual', '2025-01-01', '2026-01-01', '2026-01-23', sh3, { sp: spH3 }),
      supplierBill(`${P}|bill|wp-2025`, mWp.id, wpC, 'annual', '2025-01-01', '2026-01-01', '2026-02-10', sw25, { sp: spW25 }),
    ],
    wasser: [supplierBill(`${P}|bill|wasser-2025`, mWater.id, water, 'annual', '2025-01-01', '2026-01-01', '2026-02-18', wa25, { sp: spWa25, water: true })],
  };

  // Ladevorgänge: Sonnenanteil aus den Viertelstunden, Preis wie evcc (Netzanteil zum Arbeitspreis, Sonne zur
  // Einspeisevergütung), Abstecken wie im Eigenheim modern (evPlugTimes); Zählerstand der Wallbox aus ihren Ständen
  const gridCt = (d) => valueOn([hh, hh2, hh3].find(c => c.start <= d && (!c.end || d <= c.end))?.working_prices ?? [], 'ct_per_kwh', d) ?? 0;
  const feedCt = valueOn(eeg.working_prices, 'ct_per_kwh', COMMISSIONED);
  const evIndex = new Map(dayList.map((d, i) => [d, i]));
  const plugged = evPlugTimes(sessions.map(s => ({ created: s.created, finished: s.finished })), r('evcc-plug'));
  const evcc = sessions.map((s, i) => {
    const kwh = s.wh / 1000;
    const solar = clamp(evSolarWh.get(s.day) / s.wh, 0, 1);
    const price = kwh * ((1 - solar) * gridCt(s.day) + solar * feedCt) / 100;
    const meterStart = counters.strom_wallbox[evIndex.get(s.day)] / 1000;
    return {
      created: plugged[i].created, finished: plugged[i].finished, charge_end: s.finished, date: plugged[i].date,
      kwh, solar_pct: round(solar * 100, 1), price: round(price, 2), price_per_kwh: round(price / kwh, 4),
      meter_start: round(meterStart, 3), meter_stop: round(meterStart + kwh, 3), charge_duration_ns: s.chargeMin * 60 * 1e9,
    };
  });

  const MARA = 'Mara', TOM = 'Tom';
  const remHp = reminder(`${P}|rem|wartung`, 'Wartung Wärmepumpe', 'heizung_wartung', '2026-10-08', 'yearly', null, '2025-10-08', 'Jährliche Wartung durch den Fachbetrieb', TOM);
  const remPv = reminder(`${P}|rem|pv`, 'PV-Anlage prüfen', 'custom', '2027-04-20', 'yearly', null, '2026-04-20', 'Sichtprüfung der Module, Fehlerspeicher des Wechselrichters', MARA);
  const remFilter = reminder(`${P}|rem|filter`, 'Filter der Lüftungsanlage wechseln', 'custom', '2026-09-10', 'custom-months', 4, '2026-05-10', 'Zu- und Abluftfilter, Ersatz liegt im Hauswirtschaftsraum', MARA);

  return {
    id: P,
    truth, hourly, quarter, qhFrom, counters, baseMilli, nDays, evcc, meterOf,
    ev_sessions: evcc.map(s => ({
      id: 'evs_' + createHash('sha1').update(`${s.created}|${DEMOHAUS_LOADPOINT}`).digest('hex').slice(0, 12),
      meter_id: mEv.id, created: s.created, finished: s.finished, date: s.date,
      loadpoint: DEMOHAUS_LOADPOINT, vehicle: DEMOHAUS_VEHICLE, charged_kwh: s.kwh, solar_pct: s.solar_pct,
      price_eur: s.price, price_per_kwh: s.price_per_kwh, meter_start: s.meter_start, meter_stop: s.meter_stop, source: 'evcc',
    })),
    market_prices: {
      source: 'smard', area: 'DE-LU', unit: 'ct/kWh',
      months: Object.fromEntries(Object.entries(SMARD_MONTHLY).filter(([ym]) => ym <= END.slice(0, 7)).map(([ym, v]) => [ym, { avg_ct: v }])),
      imported_at: EXPORTED_AT,
    },
    settings: {
      ...BASE_SETTINGS,
      active_utilities: ['strom', 'wasser', 'pv_einspeisung', 'pv_erzeugung', 'waerme'],
      wohnverhaeltnis: 'eigentum', wohnflaeche_m2: 150, gebaeudetyp: 'efh', wasser_personen_anzahl: 4,
      baujahr: 2018,   // v3.15.0 (K3b, F7) — Fußbodenheizung (Vorlauf 35 °C im Modell)
      warmwasser_energietraeger: 'strom',
      timezone: 'Europe/Berlin', setup_pending: false,
      // Nachtrag C — im Winter steht die Einspeisung wochenlang (Speicher, wenig Sonne): kein Hinweis „Stand aus Home
      // Assistant steht“ bzw. „Nachholverbrauch“ (#69) je Lücke unter „Zu tun“; 0 schaltet ihn aus (Einstellung des Haushalts)
      alert_days_unchanged_ingest: 0,
    },
    reminders: [
      remHp, remPv,
      reminder(`${P}|rem|eichung`, 'Eichung Stromzähler', 'stromzaehler_eichung', '2030-10-12', 'custom-months', 96, '2022-10-12', 'Eichfrist nach MessEV'),
      reminder(`${P}|rem|wasser`, 'Eichung Wasserzähler', 'wasserzaehler_eichung', '2028-08-15', 'custom-months', 72, '2022-08-15', 'Eichfrist nach MessEV — Austausch durch den Versorger'),
      remFilter,
    ],
    activity: (() => {
      const log = activityLog(P);
      log.successor('strom', hh, hh2, '2023-11-28', TOM);
      log.cancelled('strom', hh2, '2024-11-26', MARA, { note: 'Wechsel nach Tarifvergleich' });
      log.successor('strom', hh2, hh3, '2024-11-26', MARA);
      log.bill('strom', hh2, bills.strom[0], true, MARA);
      log.bill('strom', wpC, bills.strom[1], false, TOM);
      log.bill('strom', hh3, bills.strom[2], false, MARA);
      log.bill('strom', wpC, bills.strom[3], false, TOM);
      log.bill('wasser', water, bills.wasser[0], false, TOM);
      log.successor('strom', wpC, wpC2, '2026-05-19', TOM);
      log.reminder(remFilter, '2025-09-10', MARA, { due: '2025-09-10', prev: '2025-05-10', next: '2026-01-10' });
      log.reminder(remHp, '2025-10-08', TOM, { due: '2025-10-08', prev: '2024-10-08', next: '2026-10-08', note: 'Kältekreis dicht, Filter gereinigt' });
      log.reminder(remFilter, '2026-01-10', TOM, { due: '2026-01-10', prev: '2025-09-10', next: '2026-05-10' });
      log.reminder(remPv, '2026-04-20', MARA, { due: '2026-04-20', prev: '2025-04-20', next: '2027-04-20', note: 'Module sauber, Wechselrichter ohne Fehler' });
      log.reminder(remFilter, '2026-05-10', MARA, { due: '2026-05-10', prev: '2026-01-10', next: '2026-09-10' });
      return log.entries;
    })(),
    utilities: {
      strom: {
        meters: [mHaus, mWp, mEv],
        readings: [...rs.strom_haushalt, ...rs.strom_waermepumpe, ...rs.strom_wallbox],
        contracts: [hh, hh2, hh3, dyn, wpC, wpC2],
        bills: bills.strom,
      },
      wasser: { meters: [mWater], readings: rs.wasser, contracts: [water], bills: bills.wasser },
      pv_einspeisung: { meters: [mFeed], readings: rs.pv_einspeisung, contracts: [eeg] },
      pv_erzeugung: { meters: [mGen, mCharge, mDischarge], readings: [...rs.pv_erzeugung, ...rs.speicher_laden, ...rs.speicher_entladen] },
      waerme: { meters: [mHeat], readings: rs.waerme_waermepumpe },
    },
    tenancies: [],
    tenancy_statements: [],
  };
}

/**
 * Energie-Einstellungen von Home Assistant 2026.12 (energy/save_prefs): je Netzanschluss ein Eintrag (der Haushalt mit
 * Bezug und Einspeisung, die Wärmepumpe mit eigenem Zähler und Tarif), Sonne, Speicher, Wasser; Wärmepumpe und Wallbox
 * als Geräte. Preise bleiben leer: Zu externer Statistik nimmt Home Assistant nur eine eigene Kosten-Statistik (D0).
 */
function demohausEnergyPrefs() {
  const id = (k) => `demohaus:${k}`;
  const grid = (from, to) => ({ type: 'grid', stat_energy_from: id(from), stat_energy_to: to ? id(to) : null, stat_cost: null,
    entity_energy_price: null, number_energy_price: null, stat_compensation: null, entity_energy_price_export: null, number_energy_price_export: null });
  return {
    energy_sources: [
      grid('strom_haushalt', 'pv_einspeisung'),
      grid('strom_waermepumpe', null),
      { type: 'solar', stat_energy_from: id('pv_erzeugung'), config_entry_solar_forecast: null },
      { type: 'battery', stat_energy_from: id('speicher_entladen'), stat_energy_to: id('speicher_laden') },
      { type: 'water', stat_energy_from: id('wasser'), stat_cost: null, entity_energy_price: null, number_energy_price: null },
    ],
    device_consumption: [
      { stat_consumption: id('strom_waermepumpe'), name: 'Wärmepumpe' },
      { stat_consumption: id('strom_wallbox'), name: 'Wallbox' },
    ],
    device_consumption_water: [],
  };
}

/**
 * Die vier Dateien des Demohauses als [Datei, Inhalt]. Lange Reihen stehen je in einer Zeile (Werte je Stunde oder Tag,
 * je Stand, je Ladevorgang), der Rest eingerückt.
 */
function demohausFiles(p, payload) {
  const startUtc = new Date(localDaySlots(START)[0].ts * 1000).toISOString().replace('.000Z', 'Z');
  const evccTime = (iso) => iso.replace('T', ' ');   // evcc speichert „JJJJ-MM-TT hh:mm:ss+01:00“ (D0)
  const truth = {
    format: 'Tageswerte je Zähler in ganzen Tausendsteln der Einheit (Wh bzw. Liter): values[i] gehört zum Tag from + i. Quelle der drei Fassungen.',
    from: START, to: END, timezone: 'Europe/Berlin', scale: 0.001,
    meters: Object.fromEntries(Object.entries(DEMOHAUS_METERS).map(([k, m]) => [k, {
      utility: m.utility, meter_id: m.meter, unit: m.unit, statistic_id: `demohaus:${k}`, counter_start: p.baseMilli[k] / 1000, values: p.truth[k],
    }])),
  };
  const ha = {
    format: 'Langzeitstatistik für recorder/import_statistics: values[i] (Tausendstel der Einheit) ist die Stunde ab start + i h (UTC); '
      + 'die Zeilen {start, state, sum} entstehen mit tools/demohaus.mjs (haZeilen): sum beginnt bei 0 in der Stunde vor start, state ist der Zählerstand.',
    timezone: 'Europe/Berlin',
    statistics: Object.entries(DEMOHAUS_METERS).map(([k, m]) => ({
      statistic_id: `demohaus:${k}`, source: 'demohaus', name: m.name, unit_of_measurement: m.unit, unit_class: m.unit === 'm³' ? 'volume' : 'energy',
      has_sum: true, has_mean: false, mean_type: 0, start: startUtc, step: 3600, scale: 0.001, state_start: p.baseMilli[k] / 1000, values: p.hourly[k],
    })),
    energy: demohausEnergyPrefs(),
  };
  const evcc = {
    format: 'Zeilen der Tabelle sessions von evcc 0.319 (Spalten wie dort, Zeiten in Ortszeit mit Versatz, charge_duration in ns): '
      + 'created = angesteckt, finished = abgesteckt; geladen wird ab created, die Summe je Ladetag ist der Tageswert der Wallbox.',
    loadpoint: DEMOHAUS_LOADPOINT, vehicle: DEMOHAUS_VEHICLE,
    sessions: p.evcc.map(s => ({
      created: evccTime(s.created), finished: evccTime(s.finished), loadpoint: DEMOHAUS_LOADPOINT, identifier: '', vehicle: DEMOHAUS_VEHICLE,
      odometer: null, meter_start_kwh: s.meter_start, meter_end_kwh: s.meter_stop, charged_kwh: s.kwh, charge_duration: s.charge_duration_ns,
      soc_start: null, soc_end: null, added_range: null, solar_percentage: s.solar_pct, price: s.price, price_per_kwh: s.price_per_kwh,
      co2_per_kwh: null, reference_price_per_kwh: null, reference_co2_per_kwh: null,
    })),
  };
  // Nachtrag B (F3) — Viertelstunden ab dem 1. Januar des Vorjahrs (Quelle der Viertelstunden im Energietracker) und die
  // Börsenpreise je Viertelstunde 2025 (SMARD, CC BY 4.0) für die Flexibilität
  const utc = (s) => new Date(s * 1000).toISOString().replace('.000Z', 'Z');
  const quarters = {
    format: 'Viertelstunden der Stromzähler in ganzen Wh (ab dem 1. Januar des Vorjahrs): values[i] ist die Viertelstunde ab start + i × 15 min (UTC), Tage from … to in Ortszeit; '
      + 'je Tag ergeben sie den Tageswert aus truth.json, je Stunde den Wert in homeassistant.json. price: Day-Ahead DE-LU je Viertelstunde '
      + `${SMARD_QH_2025.year} in ct/kWh, Quelle Bundesnetzagentur | SMARD.de, CC BY 4.0.`,
    timezone: 'Europe/Berlin', from: p.qhFrom, to: END, start: utc(localDaySlots(p.qhFrom)[0].ts), step: 900, scale: 0.001,
    series: DEMOHAUS_QH.map(k => ({ key: k, utility: DEMOHAUS_METERS[k].utility, meter_id: DEMOHAUS_METERS[k].meter, values: p.quarter[k] })),
    price: { area: 'DE-LU', unit: 'ct/kWh', source: 'smard', year: SMARD_QH_2025.year, start: utc(yearSlots(SMARD_QH_2025.year).start), step: 900,
      values: SMARD_QH_2025.values },
  };
  // eine Zeile je Reihe bzw. Eintrag: Platzhalter, nach dem Einrücken ersetzt
  const inline = [];
  const mark = (v) => { inline.push(JSON.stringify(v)); return `@@INLINE:${inline.length - 1}@@`; };
  const out = (obj) => JSON.stringify(obj, null, 2).replace(/"@@INLINE:(\d+)@@"/g, (_, i) => inline[+i]) + '\n';
  for (const m of Object.values(truth.meters)) m.values = mark(m.values);
  for (const s of ha.statistics) s.values = mark(s.values);
  for (const s of quarters.series) s.values = mark(s.values);
  quarters.price.values = mark(quarters.price.values);
  evcc.sessions = evcc.sessions.map(mark);
  const backupCopy = structuredClone(payload);
  for (const u of Object.values(backupCopy.utilities)) u.readings = u.readings.map(mark);
  backupCopy.ev_sessions = backupCopy.ev_sessions.map(mark);
  return [
    [join(DEMOHAUS_DIR, 'truth.json'), out(truth)],
    [join(DEMOHAUS_DIR, 'energietracker.json'), out(backupCopy)],
    [join(DEMOHAUS_DIR, 'homeassistant.json'), out(ha)],
    [join(DEMOHAUS_DIR, 'evcc.json'), out(evcc)],
    [join(DEMOHAUS_DIR, 'viertelstunden.json'), out(quarters)],
  ];
}

// ═════════════════════════════════════════════════════════════════════════
// Schaufenster (Haupt-Demo) — v3.5.0 (N1026): dieselben neuen Anwendungsfälle
// ═════════════════════════════════════════════════════════════════════════
//
// Die Haupt-Demo entsteht außerhalb dieses Repositorys; dieses Skript ergänzt
// nur, was v3.5.0 zeigen soll, und lässt alles andere byte-gleich: Termine mit
// Zuständigkeit, zwei erfasste Versorgerrechnungen (Strom 2023 als
// Schlussrechnung, Fernwärme 2025), den Verlauf „Erledigt“ und einen
// Abrechnungsstichtag Strom relativ zu heute (`demo_align`), so dass die App
// immer eine Jahresabrechnung als „erwartet“ zeigt. Viertelstunden bekommt das
// Schaufenster nicht (s. README).

const DEMO_FILE = join(ROOT, 'demo-data', 'energietracker-demo-backup.json');

function showcase() {
  const P = 'showcase';
  const d = structuredClone(DEMO);
  d.temperatures = structuredClone(TEMPS_RAD);   // v3.13.0 (Paket sonne, C2) — Einstrahlung je Tag (RAD)
  const ANNA = 'Anna', PAUL = 'Paul';
  const rem = (id) => d.reminders.find(r => r.id === id);
  rem('rem_demo0001').assignee = PAUL;
  rem('rem_demo0002').assignee = ANNA;
  rem('rem_demo0003').assignee = PAUL;

  const u = d.utilities;
  const sorted = (rs, mid) => rs.filter(r => r.meter_id === mid).sort((a, b) => (a.date < b.date ? -1 : 1));
  const contractOf = (k, id) => u[k].contracts.find(c => c.id === id);
  const cStrom1 = contractOf('strom', 'c_strom_001');
  const sStrom = settle(cStrom1, linearKwh(sorted(u.strom.readings, 'm_strom_main')), '2023-01-01', '2024-01-01');
  const billStrom = supplierBill(`${P}|bill|strom-2023`, 'm_strom_main', cStrom1, 'final', '2023-01-01', '2024-01-01', '2024-01-25', sStrom,
    { note: 'Schlussrechnung nach dem Anbieterwechsel' });
  const cFw = contractOf('fernwaerme', 'c_fw_001');
  const sFw = settle(cFw, linearKwh(sorted(u.fernwaerme.readings, 'm_fernwaerme_main')), '2025-01-01', '2026-01-01');
  const billFw = supplierBill(`${P}|bill|fw-2025`, 'm_fernwaerme_main', cFw, 'annual', '2025-01-01', '2026-01-01', '2026-02-17', sFw);
  u.strom.bills = [billStrom];
  u.fernwaerme.bills = [billFw];

  const log = activityLog(P);
  log.successor('strom', cStrom1, contractOf('strom', 'c_strom_002'), '2023-11-20', PAUL);
  log.dismissed('r4', ['wasser', 'm_wasser_garten', '2023-05'], 'Wasser Mai 2023: statistische Anomalie', '2023-06-08', ANNA,
    { note: 'Neue Hecke gepflanzt und gewässert' });
  log.bill('strom', cStrom1, billStrom, true, PAUL);
  log.successor('gas', contractOf('gas', 'c_gas_002'), contractOf('gas', 'c_gas_003'), '2024-11-08', ANNA);
  log.successor('strom', contractOf('strom', 'c_strom_003'), contractOf('strom', 'c_strom_004'), '2025-12-03', PAUL);
  log.successor('gas', contractOf('gas', 'c_gas_003'), contractOf('gas', 'c_gas_004'), '2025-12-05', ANNA);
  log.bill('fernwaerme', cFw, billFw, false, ANNA);
  log.reminder(rem('rem_demo0001'), '2025-07-22', PAUL, { due: '2025-07-22', prev: '2024-07-22', next: '2026-07-22',
    note: 'Brennerdüse getauscht' });
  log.reminder(rem('rem_demo0003'), '2025-09-15', ANNA, { due: '2025-09-15', prev: '2025-03-15', next: '2026-03-15' });
  log.reminder(rem('rem_demo0003'), '2026-03-12', PAUL, { due: '2026-03-15', prev: '2025-09-15', next: '2026-09-12', at: '07:55',
    undone: { on: '2026-03-12', by: PAUL, at: '07:56' } });
  log.reminder(rem('rem_demo0003'), '2026-03-15', PAUL, { due: '2026-03-15', prev: '2025-09-15', next: '2026-09-15' });
  d.activity = log.entries;
  // Stichtag Strom relativ zu heute: die Jahresabrechnung des laufenden Vertrags ist
  // immer seit drei Wochen „erwartet“ (DemoDataAligner, wird nicht eingespielt)
  d.demo_align = { billing_anchor_days_ago: { strom: 21 }, ...showcaseReadingLag() };
  return d;
}

/**
 * v3.10.0 (Hauptfunktion „Saldo aus einem Guss“, #49) — Gas wird im Schaufenster höchstens bis
 * zwölf Tage vor heute abgelesen (DemoDataAligner, `reading_lag_days`). So zeigt die Saldo-Karte
 * zu jedem Zeitpunkt beides: „Aktueller Saldo“ bis zur letzten Ablesung und die Schätzung bis
 * heute als Zusatzzeile — auch in der Pages-Demo, die beim Bau bis heute fortschreibt.
 */
function showcaseReadingLag() {
  return { reading_lag_days: { gas: 12 } };
}

// ═════════════════════════════════════════════════════════════════════════
// v3.6.0 — Personenverzeichnis je Haushalt (Topf `people`, PeopleService)
// ═════════════════════════════════════════════════════════════════════════
//
// Bis v3.5.0 standen an den Terminen nur Namen; angelegt war niemand. Jetzt
// hat jeder Haushalt sein Verzeichnis: alle Personen aus Verlauf und
// Zuständigkeit mit fortlaufender Nummer und Rolle (je Haushalt mindestens
// eine, die verwaltet), Termine mit `assignee_id`. Im Einfamilienhaus
// klassisch ist Lukas gelöscht: Die Kündigung des alten Gasvertrags hat er
// erledigt; sein Eintrag im Verlauf zeigt „Lukas (gelöscht)“. Nur Personen
// und Zuständigkeiten — alles andere bleibt, wie die Haushalte es bauen.

/**
 * Personen je Haushalt, in der Reihenfolge ihrer Nummer. `takes`: Einträge,
 * die die gelöschte Person erledigt hat. `REASSIGN`: Zuständige, die keine
 * Person des Haushalts sind (v3.5.0 ein freier Name), übernimmt jemand.
 */
const REASSIGN = { mieterin: { 'Hausverwaltung Krüger': 'Lena' }, 'etw-fernwaerme': { 'Hausmeister Petersen': 'Katrin' } };
const PEOPLE = {
  mieterin: [{ name: 'Lena', role: 'admin' }],
  'etw-fernwaerme': [{ name: 'Katrin', role: 'admin' }, { name: 'Mehmet', role: 'member' }],
  'eigenheim-klassisch': [
    { name: 'Thomas', role: 'admin' }, { name: 'Sabine', role: 'admin' }, { name: 'Jonas', role: 'member' },
    { name: 'Lukas', role: 'member', deleted: { on: '2025-01-15', at: '19:30', by: 'Thomas' },
      takes: (e) => e.ref?.utility === 'gas' && e.done_on === '2024-03-20', count: 2 },
  ],
  'eigenheim-modern': [{ name: 'Julia', role: 'admin' }, { name: 'Ben', role: 'member' }],
  'wohnung-balkonkraftwerk': [{ name: 'Nora', role: 'admin' }, { name: 'Jan', role: 'member' }],   // v3.15.0 (F1052)
  demohaus: [{ name: 'Mara', role: 'admin' }, { name: 'Tom', role: 'member' }],   // Demohaus D1
  showcase: [{ name: 'Paul', role: 'admin' }, { name: 'Anna', role: 'member' }],
};

/** ID einer erfundenen Person — dieselbe Formel wie activityLog(). */
const personId = (P, name) => 'u_' + hex(`${P}|person|${name}`, 8);

/**
 * Verzeichnis, Zuständigkeit und Löschvermerk eines Haushalts. `h` hat
 * `reminders` und `activity` (Persona oder Schaufenster); gesetzt werden
 * `h.people`, `assignee_id` an den Terminen und `deleted` im Verlauf.
 */
function withPeople(P, h) {
  const spec = PEOPLE[P];
  if (!spec) throw new Error(`Personen fehlen für ${P}`);
  const byName = new Map(spec.map(s => [s.name, s]));
  const people = spec.map((s, i) => ({
    id: personId(P, s.name), no: i + 1, name: s.name, role: s.role, created_at: stamp(START, '09:00'),
    deleted_at: s.deleted ? stamp(s.deleted.on, s.deleted.at) : null,
    deleted_by: s.deleted ? personId(P, s.deleted.by) : null,
  }));
  // die gelöschte Person hat diese Einträge erledigt
  for (const s of spec.filter(x => x.takes)) {
    const taken = h.activity.filter(s.takes);
    if (taken.length !== s.count) throw new Error(`${P}: ${s.name} sollte ${s.count} Einträge haben, gefunden ${taken.length}`);
    for (const e of taken) e.by = { type: 'person', id: personId(P, s.name), name: s.name };
  }
  const gone = new Set(spec.filter(s => s.deleted).map(s => personId(P, s.name)));
  const mark = (p) => (p && gone.has(p.id) ? { ...p, deleted: true } : p);
  for (const e of h.activity) {
    if (e.by?.type === 'person') {
      if (!byName.has(e.by.name) || e.by.id !== personId(P, e.by.name)) throw new Error(`${P}: Person ${e.by.name} nicht im Verzeichnis`);
      e.by = mark(e.by);
    }
    if (e.undone?.by?.type === 'person') e.undone.by = mark(e.undone.by);
    if (e.assignee) e.assignee = mark(e.assignee);
  }
  for (const r of h.reminders) {
    if (!r.assignee) continue;
    r.assignee = REASSIGN[P]?.[r.assignee] ?? r.assignee;
    const s = byName.get(r.assignee);
    if (!s) throw new Error(`${P}: Zuständige ${r.assignee} ist nicht angelegt`);
    if (s.deleted && r.active !== false) throw new Error(`${P}: offener Termin bei gelöschter Person ${s.name}`);
    r.assignee_id = personId(P, s.name);
  }
  h.people = { last_no: people.length, people };
  return h;
}

// ═════════════════════════════════════════════════════════════════════════
// v3.6.0 (Paket abrechnung) — Anwendungsfälle, die noch kein Haushalt zeigte.
// Matrix Anwendungsfall × Haushalt: DemoCoverageTest::matrix(), der Test sichert sie ab.
// Eigene Funktionen, damit sich Änderungen an den Haushalten oben nicht mit
// diesen hier überschneiden.
// ═════════════════════════════════════════════════════════════════════════

/**
 * Abrechnung eines Gruppenvertrags über ganze Monate [from, toExcl) wie die
 * App (ConsumptionService, Gruppenvertrag v3.1.0): jedes Mitglied zu seinem
 * Arbeitspreis (`working_prices_by_meter`, sonst der des Vertrags), feste
 * Kosten und Abschläge einmal.
 */
function groupSettle(c, members, from, toExcl) {
  let kwh = 0, energy = 0, fixed = 0, advances = 0;
  for (const ym of months(from, toExcl)) {
    const a = ym + '-01', b = addMonths(a, 1);
    for (const { id, kwhOf } of members) {
      const list = c.working_prices_by_meter?.[id] ?? c.working_prices;
      const cuts = [...new Set([a, ...list.map(e => e.from).filter(d => d > a && d < b), b])].sort();
      for (let i = 0; i + 1 < cuts.length; i++) {
        const q = kwhOf(cuts[i], cuts[i + 1]);
        kwh += q;
        energy += q * valueOn(list, 'ct_per_kwh', cuts[i]) / 100;
      }
    }
    fixed += fixedPerMonth(c, a);
    advances += advanceOn(c, a) ?? 0;
  }
  const cost = energy + fixed;
  return { kwh, energy, fixed, bonus: 0, cost, advances, result: cost - advances };
}

/**
 * Eigenheim klassisch: Einliegerwohnung mit Nachtspeicherheizung —
 * Doppeltarifzähler (HT/NT) als Zählergruppe mit einem Gruppenvertrag
 * (F1006, F1017), jede Jahresrechnung erfasst und gebucht (die erste nur ab
 * dem Einzug: eine kürzere Periode, F1030); ein stillgelegter Zähler
 * (Gartenhaus, F1014), ein Home-Assistant-Alias (F1009), eine geschätzte
 * Ablesung und ein Posten auf der Wasserrechnung, den die App nicht nachbildet.
 */
function abrechnungKlassisch(p) {
  const P = p.id;
  const r = seeded(`${P}|abrechnung`);
  const strom = p.utilities.strom;
  const dates = strom.readings.filter(x => x.meter_id === 'm_strom_haus').map(x => x.date);
  const gid = 'g_strom_einlieger';
  const total = scaleTo(series(d => hdd(d) * Math.max(0, 1 + 0.15 * gauss(r)) + 0.6), 3200);
  const nt = series(d => total.get(d) * 0.72), ht = series(d => total.get(d) * 0.28);
  const mHt = meter('m_strom_einlieger_ht', 'Einliegerwohnung HT', '⚡', 'Doppeltarifzähler im Flur, Zählwerk Hochtarif',
    device('d_strom_einlieger_ht', 'S-2016-044', '2016-03-01'), { meter_group_id: gid });
  const mNt = meter('m_strom_einlieger_nt', 'Einliegerwohnung NT', '🌙', 'Doppeltarifzähler im Flur, Zählwerk Niedertarif (Nachtspeicher)',
    device('d_strom_einlieger_nt', 'S-2016-045', '2016-03-01'), { meter_group_id: gid });
  const rHt = readings('strom_einlieger_ht', mHt, dates, ht, 21480.3, 1);
  const rNt = readings('strom_einlieger_nt', mNt, dates, nt, 48211.7, 1);
  const c = contract('c_strom_heizstrom', null, 'Stadtwerke Musterstadt', 'Heizstrom HT/NT', START, null, {
    wp: wp([START, 34.6], ['2025-01-01', 31.2]), bp: bp([START, 11.9]), ap: ap([START, 95], ['2024-03-01', 105]), notice: 1,
    extra: { meter_group_id: gid, working_prices_by_meter: { [mNt.id]: wp([START, 27.3], ['2025-01-01', 23.9]) } },
  });
  const members = [{ id: mHt.id, kwhOf: linearKwh(rHt) }, { id: mNt.id, kwhOf: linearKwh(rNt) }];
  const bills = [];
  for (const [from, toExcl, issued] of [[START, '2024-01-01', '2024-01-26'], ['2024-01-01', '2025-01-01', '2025-01-24'], ['2025-01-01', '2026-01-01', '2026-01-23']]) {
    const s = groupSettle(c, members, from, toExcl);
    const sp = settlementPayment(`${P}|sp|heizstrom-${from}`, issued, s, `Jahresabrechnung Heizstrom ${from.slice(0, 4)}`);
    c.special_payments.push(sp);
    bills.push(supplierBill(`${P}|bill|heizstrom-${from}`, mHt.id, c, 'annual', from, toExcl, issued, s, { sp }));
  }
  // Gartenhaus: eigener Zähler bis Oktober 2024, dann abgemeldet (außer Betrieb, ohne Vertrag)
  const shed = scaleTo(series(d => season(d, -0.3) * Math.max(0, 1 + 0.2 * gauss(r))), 420);
  const until = dates.filter(d => d <= '2024-10-05').at(-1);
  const mShed = meter('m_strom_gartenhaus', 'Gartenhaus (stillgelegt)', '🏚️', 'Eigener Zähler bis zur Abmeldung im Herbst 2024',
    device('d_strom_gartenhaus', 'S-2011-310', '2011-05-02'), { active: false });
  const rShed = readings('strom_gartenhaus', mShed, dates.filter(d => d <= until), shed, 3104.2, 1);
  mShed.devices[0] = { ...mShed.devices[0], removed_on: until, final_counter: rShed.at(-1).counter, reason: 'Abgemeldet' };

  strom.meters.push(mHt, mNt, mShed);
  strom.readings.push(...rHt, ...rNt, ...rShed);
  strom.contracts.push(c);
  strom.bills.push(...bills);
  strom.meter_groups = [{ id: gid, name: 'Einliegerwohnung (HT/NT)', created_at: CREATED }];
  // Home Assistant schickt den Hauptzähler unter seinem Sensornamen (F1009, POST /api/ingest)
  strom.meters.find(m => m.id === 'm_strom_haus').external_id = 'sensor.hauptzaehler_strom';
  // die erste Ablesung nach dem Sommerurlaub 2025 ist geschätzt (Karte nicht zur Hand)
  const est = p.utilities.gas.readings.find(x => x.date > '2025-09-01');
  if (est) { est.is_estimated = true; est.note = 'Geschätzt, Ablesekarte lag noch im Urlaubsgepäck'; }
  // Wasserrechnung 2025: Zählermiete für den Gartenzähler — ein Posten, den die App nicht nachbildet
  const wb = p.utilities.wasser.bills[0];
  const fee = { label: 'Zählermiete Gartenzähler', amount_eur: 12.0, kind: 'fee' };
  wb.items = [fee];
  wb.invoice.amount_eur = round(wb.invoice.amount_eur + fee.amount_eur, 2);
  wb.invoice.result_eur = round(wb.invoice.amount_eur - wb.invoice.advances_paid_eur, 2);
  // … und gebucht wie Gas und Strom: der Saldo des Wasservertrags beginnt danach (v3.6.0)
  const wc = p.utilities.wasser.contracts.find(x => x.id === wb.contract_id);
  const due = wb.invoice.result_eur > 0;
  const wsp = specialPayment(`${P}|sp|wasser-2025`, wb.issued_on, due ? 'nachzahlung_ohne' : 'rueckzahlung_ohne', Math.abs(wb.invoice.result_eur),
    `Wasserabrechnung 2025 — ${due ? 'Nachzahlung' : 'Guthaben'}`);
  wc.special_payments = [...(wc.special_payments ?? []), wsp];
  wb.special_payment_id = wsp.id;
}

/**
 * Schaufenster: Fernwärme seit 2023 mit einer erfassten Rechnung 2025 —
 * die Jahresabrechnungen 2023 und 2024 sind als Sonderzahlung gebucht. Ohne
 * sie zählte der Saldo des Vertrags drei Jahre zusammen (seit v3.6.0 beginnt
 * er erst nach einer gebuchten Rechnung; die von 2025 ist bewusst noch offen).
 */
function abrechnungShowcase(d) {
  const c = d.utilities.fernwaerme.contracts.find(x => x.id === 'c_fw_001');
  const rs = d.utilities.fernwaerme.readings.filter(r => r.meter_id === 'm_fernwaerme_main').sort((a, b) => (a.date < b.date ? -1 : 1));
  c.special_payments = (c.special_payments ?? []).filter(s => !String(s.note ?? '').startsWith('Jahresabrechnung Fernwärme 202'));
  for (const [y, issued] of [['2023', '2024-02-14'], ['2024', '2025-02-12']]) {
    const s = settle(c, linearKwh(rs), `${y}-01-01`, `${+y + 1}-01-01`);
    c.special_payments.push(settlementPayment(`showcase|sp|fw-${y}`, issued, s, `Jahresabrechnung Fernwärme ${y}`));
  }
}

// ═════════════════════════════════════════════════════════════════════════
// v3.7.0 (Paket interpolation, GitHub #37) — ein Zähler mit dünnen Ablesungen
// ═════════════════════════════════════════════════════════════════════════
//
// Der Zwischenzähler der Werkstatt hinter dem Gas-Hauptzähler wird nur bei der
// Wartung abgelesen, etwa alle drei Monate. Seine Monatswerte sind verteilt,
// nicht gemessen: Verbrauchsart und Analyse sagen es, die Anomalie-Tabelle lässt
// sie aus, das Heizmodell rechnet über die Ablesungsabstände. Als Subzähler
// zählt er in keiner Summe — Übersicht, Kosten und Bericht bleiben, wie sie
// waren. Backup und Verzeichnisform (demo-data/gas/) führen ihn beide; in der
// Verzeichnisform hängt er am Ende an, der Rest der Dateien bleibt byte-gleich.

const SPARSE_METER = 'm_gas_werkstatt';

/** @param {(file: string) => string} textOf  Inhalt einer Datei der Verzeichnisform (auch schon geänderte) */
function sparseShowcase(d, textOf) {
  const gas = d.utilities.gas;
  gas.meters = gas.meters.filter(m => m.id !== SPARSE_METER);
  gas.readings = gas.readings.filter(r => r.meter_id !== SPARSE_METER);
  const last = gas.readings.filter(r => r.meter_id === 'm_gas_main').map(r => r.date).sort().at(-1);
  const r = seeded('showcase|sparse');
  // Gasheizer der Werkstatt: nach Heizgradtagen, wenig Grundlast, in m³
  const s = scaleTo(series(day => hdd(day) * Math.max(0, 1 + 0.12 * gauss(r)) + 0.6), 380);
  const dates = [START];
  for (let k = 1; k <= 12; k++) {
    const dt = addDays(addMonths(START, 3 * k), Math.round(between(r, -6, 6)));
    if (dt > last) break;
    dates.push(dt);
  }
  const m = meter(SPARSE_METER, 'Werkstatt (Zwischenzähler)', '🔧',
    'Zwischenzähler hinter dem Hauptzähler für den Gasheizer der Werkstatt; abgelesen wird nur bei der Wartung, etwa alle drei Monate.',
    device('d_gas_werkstatt', 'G-2021-316', START), { parent_meter_id: 'm_gas_main' });
  const rs = readings('gas_werkstatt', m, dates, s, 412.6, 1);
  gas.meters.push(m);
  gas.readings.push(...rs);
  const metersFile = join(ROOT, 'demo-data', 'gas', 'meters.json');
  const readingsFile = join(ROOT, 'demo-data', 'gas', 'readings.json');
  return [
    [metersFile, appendToDirectoryArray(textOf(metersFile), `"id": "${SPARSE_METER}"`, [m])],
    [readingsFile, appendToDirectoryArray(textOf(readingsFile), '"id": "r_gas_werkstatt_', rs)],
  ];
}

// ═════════════════════════════════════════════════════════════════════════
// v3.9.0 (Paket messkonzepte, F1032, GitHub #40) — Messkonzept im Schaufenster
// ═════════════════════════════════════════════════════════════════════════
//
// Hinter dem Hauptzähler Strom hängt seit April 2025 eine Hybrid-Wärmepumpe
// (Warmwasser rund ums Jahr, dazu Heizen neben der Gasheizung) mit eigenem
// Doppeltarifzähler: die Zählwerke HT (1.8.1) und NT (1.8.2) als Zählergruppe
// mit einem Gruppenvertrag (Wärmepumpentarif, Preis je Zählwerk). Ab ihrem
// Vertragsbeginn rechnet der Vertrag des Hauptzählers nur den Rest
// (Rest-Abrechnung: „… = … gemessen − … Wärmepumpe HT − … Wärmepumpe NT“,
// Spalte „Abgerechnet“). Der Hauptzähler trägt das Zählwerk 1.8.0, der
// Einspeisezähler (Zweirichtungszähler) 2.8.0. Die Stände des Hauptzählers
// bleiben, wie sie sind: Er misst die Wärmepumpe seit April 2025 mit, sie ist
// klein genug (rund 1.000 kWh im Jahr, im Winter gut die Hälfte des Bezugs),
// dass der Haushalt jeden Monat den größeren Teil behält. Der erste Stand jedes
// Zählwerks ist der Stand beim Einbau (0 kWh, neuer Zähler), wie ihn der
// Assistent „Messkonzept“ anlegt. Backup und Verzeichnisform führen alles.

const WP_GROUP = 'g_strom_wp';
const WP_START = '2025-04-01';
const WP_METERS = ['m_strom_wp_ht', 'm_strom_wp_nt'];

/** @param {(file: string) => string} textOf  Inhalt einer Datei der Verzeichnisform (auch schon geänderte) */
function messkonzeptShowcase(d, textOf) {
  const strom = d.utilities.strom;
  strom.meters = strom.meters.filter(m => !WP_METERS.includes(m.id));
  strom.readings = strom.readings.filter(r => !WP_METERS.includes(r.meter_id));
  strom.contracts = strom.contracts.filter(c => c.id !== 'c_strom_wp');
  strom.meters.find(m => m.id === 'm_strom_main').obis = '1.8.0';
  d.utilities.pv_einspeisung.meters.find(m => m.id === 'm_pv_einspeisung_main').obis = '2.8.0';
  const mainDates = strom.readings.filter(r => r.meter_id === 'm_strom_main').map(r => r.date).sort();
  const dates = [WP_START, ...mainDates.filter(x => x > WP_START)];
  const r = seeded('showcase|messkonzept');
  // Warmwasser rund ums Jahr (0,8 kWh am Tag), dazu Heizen nach Heizgradtagen; erst ab dem Einbau
  const total = series(day => (day < WP_START ? 0 : 0.8 + 0.22 * hdd(day) * Math.max(0, 1 + 0.12 * gauss(r))));
  const ht = series(day => total.get(day) * 0.58), nt = series(day => total.get(day) * 0.42);
  const mk = (id, name, icon, notes, obis) => meter(id, name, icon, notes, device(`d_${id.slice(2)}`, 'WP-2025-0471', WP_START),
    { created_at: WP_START, parent_meter_id: 'm_strom_main', meter_group_id: WP_GROUP, role: 'heat_pump', obis });
  const mHt = mk('m_strom_wp_ht', 'Wärmepumpe HT', '♨️', 'Doppeltarifzähler der Hybrid-Wärmepumpe hinter dem Hauptzähler, Zählwerk Hochtarif', '1.8.1');
  const mNt = mk('m_strom_wp_nt', 'Wärmepumpe NT', '🌙', 'Doppeltarifzähler der Hybrid-Wärmepumpe hinter dem Hauptzähler, Zählwerk Niedertarif', '1.8.2');
  const rHt = readings('strom_wp_ht', mHt, dates, ht, 0, 1);
  const rNt = readings('strom_wp_nt', mNt, dates, nt, 0, 1);
  const c = contract('c_strom_wp', null, 'Wärmestrom Musterstadt', 'Wärmepumpe Duo', WP_START, null, {
    wp: wp([WP_START, 27.4]), bp: bp([WP_START, 9.9]), ap: ap([WP_START, 25]), notice: 1, renews: true,
    extra: { meter_group_id: WP_GROUP, working_prices_by_meter: { [mNt.id]: wp([WP_START, 21.6]) } },
  });
  const group = { id: WP_GROUP, name: 'Wärmepumpe (HT/NT)', created_at: WP_START };
  strom.meters.push(mHt, mNt);
  strom.readings.push(...rHt, ...rNt);
  strom.contracts.push(c);
  strom.meter_groups = [...(strom.meter_groups ?? []).filter(g => g.id !== WP_GROUP), group];

  // Verzeichnisform: Zählwerk an Haupt- und Einspeisezähler als eine Zeile, der Rest angehängt
  const file = (u, name) => join(ROOT, 'demo-data', u, name);
  const withObis = (text, after, obis, indent) => (text.includes(`"obis": "${obis}"`) ? text : text.replace(after, `${after}\n${indent}"obis": "${obis}",`));
  const stromMeters = file('strom', 'meters.json');
  const feedMeters = file('pv_einspeisung', 'meters.json');
  const metersText = withObis(textOf(stromMeters), '    "notes": "Keller",', '1.8.0', '    ');
  return [
    [stromMeters, appendToDirectoryArray(metersText, '"id": "m_strom_wp_ht"', [mHt, mNt])],
    [file('strom', 'readings.json'), appendToDirectoryArray(textOf(file('strom', 'readings.json')), '"id": "r_strom_wp_ht_', [...rHt, ...rNt])],
    [file('strom', 'contracts.json'), appendToDirectoryArray(textOf(file('strom', 'contracts.json')), '"id": "c_strom_wp"', [c])],
    [file('strom', 'meter_groups.json'), JSON.stringify([group], null, 2) + '\n'],
    [feedMeters, withObis(textOf(feedMeters), '        "notes": "Zwei-Richtungs-Zähler des Netzbetreibers, Plombiert",', '2.8.0', '        ')],
  ];
}

// ═════════════════════════════════════════════════════════════════════════
// v3.11.0 (F1035, F1036, Paket doku) — „Deine Rechte als Kunde“ im Schaufenster
// ═════════════════════════════════════════════════════════════════════════
//
// Drei Fälle, die in Demo und Pages-Demo zu jedem Zeitpunkt zu sehen sind:
// - Sonderkündigung (A3): Der laufende Stromvertrag ist ein Sondervertrag; der
//   Versorger hat mit Schreiben eine Erhöhung des Arbeitspreises angekündigt.
//   `demo_align.price_change_days_ahead` legt sie immer zwölf Tage nach heute:
//   Der Termin steht unter „Zu tun“, die Empfehlung „Rechte“ bietet den Brief an.
// - Gebührenbescheid (A7): Die Wassergebühren 2024 kamen als Bescheid mit
//   Rechtsbehelfsbelehrung „Widerspruch“; `demo_align.fee_notice_days_ago` macht
//   ihn immer zehn Tage alt, die Frist läuft also noch. Die Abrechnung 2025 fehlt
//   weiter bewusst („Abrechnung erwartet“, PersonaUseCasesTest).
// - Verträge widersprechen sich (D, #54): Der Wasservertrag 2024 ist bis Mitte
//   2025 eingetragen, obwohl ab 2025 schon der Folgevertrag gilt. Die Zahlen
//   bleiben gleich (der spätere Beginn gewinnt); die App fragt nach dem Ende.
// - Abschlag deutlich zu hoch (A2, Skeptiker N11): steht ohne eigene Daten schon
//   da — der laufende Gasvertrag verlangt 130 € je Rate, die letzte abgeschlossene
//   Abrechnungsperiode aus den Ablesungen ergibt rund 81 €. Wie jede A2-Meldung
//   schweigt sie in den letzten zwei Monaten vor dem Stichtag 01.01. (weniger als
//   drei Raten); ShowcaseAdvanceHighTest hält beides fest.
// Rechnungsbefunde (A1, A4–A6) brauchen Rechnungen der jüngsten Perioden; die
// Stromrechnungen folgen dem Stichtag (ein Jahr zurück), Gas bräuchte die
// Umrechnung je Zeitraum — sie stehen in Tests und Doku, nicht im Schaufenster.

const RIGHTS_PRICE = { from: '2026-07-01', ct_per_kwh: 34.9, announced_on: '2026-05-20', vat_pct: 19 };

/** Text der Verzeichnisform im Block eines Eintrags ändern (einmal; schon geändert: unverändert). */
function inDirectoryBlock(source, idMarker, find, replace) {
  const at = source.indexOf(idMarker);
  if (at < 0) throw new Error(`Verzeichnisform: ${idMarker} fehlt`);
  const next = source.indexOf('"id": "', at + idMarker.length);
  const block = source.slice(at, next < 0 ? source.length : next);
  if (block.includes(replace)) return source;
  const hit = block.indexOf(find);
  if (hit < 0) throw new Error(`Verzeichnisform: ${find} fehlt in ${idMarker}`);
  return source.slice(0, at + hit) + replace + source.slice(at + hit + find.length);
}

/** @param {(file: string) => string} textOf  Inhalt einer Datei der Verzeichnisform (auch schon geänderte) */
function rightsShowcase(d, textOf) {
  const u = d.utilities;
  // A3 — Sondervertrag mit angekündigter Erhöhung
  const cStrom = u.strom.contracts.find(c => c.id === 'c_strom_004');
  cStrom.working_prices = cStrom.working_prices.filter(e => !e.announced_on);
  cStrom.working_prices.push({ ...RIGHTS_PRICE });
  cStrom.supply_kind = 'special';
  // A7 — Wassergebühren 2024 als Bescheid (die Abrechnung 2025 fehlt bewusst: „Abrechnung erwartet“)
  const cWasser = u.wasser.contracts.find(c => c.id === 'c_wasser_haupt_2024');
  const sorted = (mid) => u.wasser.readings.filter(r => r.meter_id === mid).sort((a, b) => (a.date < b.date ? -1 : 1));
  const ws = waterSettle(cWasser, linearKwh(sorted('m_wasser_haupt')), linearKwh(sorted('m_wasser_garten')), '2024-01-01', '2025-01-01');
  const bill = supplierBill('showcase|bill|wasser-2024', 'm_wasser_haupt', cWasser, 'annual', '2024-01-01', '2025-01-01', '2026-05-21', ws,
    { water: true, note: 'Gebührenbescheid der Gemeinde' });
  bill.notice = { public_law: true, dated_on: '2026-05-21', remedy: 'objection', file_number: 'KZ 2025-4711' };
  u.wasser.bills = [...(u.wasser.bills ?? []).filter(b => !b.notice), bill];
  // D — Wasservertrag 2024 laut Eintrag bis Mitte 2025
  u.wasser.contracts.find(c => c.id === 'c_wasser_haupt_2024').end = '2025-06-30';
  d.demo_align = { ...d.demo_align, price_change_days_ahead: { strom: { c_strom_004: 12 } },
    fee_notice_days_ago: { wasser: { [bill.id]: 10 } } };

  // Verzeichnisform: nur die drei Stellen, der Rest bleibt byte-gleich
  const file = (k, name) => join(ROOT, 'demo-data', k, name);
  let strom = textOf(file('strom', 'contracts.json'));
  strom = inDirectoryBlock(strom, '"id": "c_strom_004"', '    "tariff_name": "Strom Direkt 12 — 2026",\n',
    '    "tariff_name": "Strom Direkt 12 — 2026",\n    "supply_kind": "special",\n');
  strom = inDirectoryBlock(strom, '"id": "c_strom_004"', '        "ct_per_kwh": 31.5\n      }\n',
    `        "ct_per_kwh": 31.5\n      },\n${JSON.stringify(RIGHTS_PRICE, null, 2).split('\n').map(l => '      ' + l).join('\n')}\n`);
  const wasser = inDirectoryBlock(textOf(file('wasser', 'contracts.json')), '"id": "c_wasser_haupt_2024"',
    '    "end": "2024-12-31",\n', '    "end": "2025-06-30",\n');
  return [
    [file('strom', 'contracts.json'), strom],
    [file('wasser', 'contracts.json'), wasser],
  ];
}

// ═════════════════════════════════════════════════════════════════════════
// v3.12.0 (m4b) — Angaben für Briefe im Schaufenster
// ═════════════════════════════════════════════════════════════════════════
//
// Absender und Lieferanschrift im Haushalt, Anschrift, Kunden- und
// Vertragsnummer an den laufenden Verträgen: So zeigt die Kündigung in Demo und
// Pages keine Lücken. Alles erfunden (Musterstadt, Postleitzahl 12345).

const LETTER_SETTINGS = {
  letter_sender_name: 'Anna und Paul Muster',
  letter_sender_address: 'Musterweg 12\n12345 Musterstadt',
  letter_supply_address: 'Musterweg 12, 12345 Musterstadt',
};
/** v3.15.0 (K3b, F7) — Baujahr des Schaufensters: alte Heizkörper wie das Gas-Haus (Werkstatt, Heizfläche aus dem Baujahr). */
const SHOWCASE_HOUSE = { baujahr: 1978 };
const LETTER_CONTRACTS = {
  gas:        { c_gas_004: { provider_address: 'Am Windpark 1\n12345 Musterstadt', customer_number: 'K-100471', contract_number: 'V-2026-0815' } },
  strom:      { c_strom_004: { provider_address: 'Ringstraße 8\n12345 Musterstadt', customer_number: 'K-200815', contract_number: 'V-2026-1123' },
                c_strom_wp: { provider_address: 'Postfach 1020\n12345 Musterstadt', customer_number: 'K-300042', contract_number: 'V-2025-0042' } },
  // v3.12.0 — dazu eine Kündigungsfrist am unbefristeten Fernwärmevertrag: ohne sie bliebe der Termin der Kündigung eine Lücke
  fernwaerme: { c_fw_001: { provider_address: 'Am Markt 1\n12345 Musterstadt', customer_number: 'K-400123', contract_number: 'V-2023-0007',
                            notice_period_months: 3 } },
  wasser:     { c_wasser_haupt_2025: { provider_address: 'Brunnenweg 3\n12345 Musterstadt', customer_number: 'K-500321', contract_number: 'V-2025-0031' } },
};

// ═════════════════════════════════════════════════════════════════════════
// v3.15.0 (C1, F9) — Preise ab 01.01.2027 im Schaufenster
// ═════════════════════════════════════════════════════════════════════════
//
// Ohne Preis ab dem 01.12. zeigt die App vom 01.12. bis 31.01. „Preis ab 01.01. fehlt“ (NewYearPrice). Im Schaufenster
// behält genau ein Vertrag den Hinweis: Gas (`c_gas_004`). Fernwärme, Wärmepumpe und Wasser bekommen ab 01.01.2027
// bestätigte Preise (derselbe Betrag; ein höherer brächte eine Preiserhöhung mit Sonderkündigung). Fernwärme und
// Wärmepumpe beim Grundpreis, nicht beim Arbeitspreis: Ein neuer Arbeitspreis brächte im Januar „Stand am Preiswechsel
// ablesen“ in „Zu tun“ (browser-render zählt die Wege zur Erfassung), und die Prognose je Zählwerk eines Gruppenvertrags
// folgt einem datierten Arbeitspreis der Gruppe nicht, die Gruppe schon (Schwelle „Gruppe − Zählwerke = Grundpreis“,
// HtNtGroupForecastTest, McpGroupForecastTest). Wasser beim Trinkwasser (keine Erinnerung zum Ablesen). Strom
// `c_strom_004`: Seine angekündigte Preisänderung liegt in der ausgerichteten Demo immer zwölf Tage voraus
// (`price_change_days_ahead`, DemoDataAligner). v3.15.0 (st27, L-ST27-1 F9.1) — Seit die Stromsteuer zum 01.01.2027 sinkt,
// zählt dort erst ein Preis ab dem 01.01. als neu (NewYearPrice); darum ebenfalls ein bestätigter Grundpreis ab 01.01.2027.
// Je Zeile: Art, Vertrag, Pfad der Preisliste, neuer Eintrag, letzter Eintrag in der Verzeichnisform (Text) und derselbe
// Text mit dem neuen Eintrag dahinter (Zahlen der Verzeichnisform mit „.0“ wie dort).
const NEW_YEAR_PRICES = [
  ['fernwaerme', 'c_fw_001', ['base_prices'], { from: '2027-01-01', eur_per_month: 28 },
    '        "eur_per_month": 28.0\n      }\n    ],\n',
    '        "eur_per_month": 28.0\n      },\n      {\n        "from": "2027-01-01",\n        "eur_per_month": 28.0\n      }\n    ],\n'],
  ['strom', 'c_strom_wp', ['base_prices'], { from: '2027-01-01', eur_per_month: 9.9 },
    '        "eur_per_month": 9.9\n      }\n    ],\n',
    '        "eur_per_month": 9.9\n      },\n      {\n        "from": "2027-01-01",\n        "eur_per_month": 9.9\n      }\n    ],\n'],
  ['strom', 'c_strom_004', ['base_prices'], { from: '2027-01-01', eur_per_month: 11.5 },
    '        "eur_per_month": 11.5\n      }\n    ],\n',
    '        "eur_per_month": 11.5\n      },\n      {\n        "from": "2027-01-01",\n        "eur_per_month": 11.5\n      }\n    ],\n'],
  ['wasser', 'c_wasser_haupt_2025', ['trinkwasser', 'working_prices'], { from: '2027-01-01', ct_per_m3: 265 },
    '          "ct_per_m3": 265.0\n        }\n      ],\n',
    '          "ct_per_m3": 265.0\n        },\n        {\n          "from": "2027-01-01",\n          "ct_per_m3": 265.0\n        }\n      ],\n'],
];

/** @param {(file: string) => string} textOf  Inhalt einer Datei der Verzeichnisform (auch schon geänderte) */
function newYearPricesShowcase(d, textOf) {
  const file = (k) => join(ROOT, 'demo-data', k, 'contracts.json');
  const texts = {};
  for (const [k, id, path, entry, find, replace] of NEW_YEAR_PRICES) {
    const c = d.utilities[k].contracts.find(x => x.id === id);
    if (!c) throw new Error(`Schaufenster: Vertrag ${id} fehlt`);
    const list = path.reduce((o, p) => o[p], c);
    if (!list.some(e => e.from === entry.from)) list.push({ ...entry });
    texts[k] = inDirectoryBlock(texts[k] ?? textOf(file(k)), `"id": "${id}"`, find, replace);
  }
  return Object.entries(texts).map(([k, text]) => [file(k), text]);
}

/** Felder hinter `provider` einfügen (dieselbe Lage wie in der Verzeichnisform). */
function withAfterProvider(c, fields) {
  const out = {};
  for (const [k, v] of Object.entries(c)) {
    if (k in fields) continue;
    out[k] = v;
    if (k === 'provider') Object.assign(out, fields);
  }
  return out;
}

/** @param {(file: string) => string} textOf  Inhalt einer Datei der Verzeichnisform (auch schon geänderte) */
function lettersShowcase(d, textOf) {
  d.settings = { ...d.settings, ...LETTER_SETTINGS, ...SHOWCASE_HOUSE };
  const out = [];
  for (const [k, byId] of Object.entries(LETTER_CONTRACTS)) {
    const list = d.utilities[k].contracts;
    let text = textOf(join(ROOT, 'demo-data', k, 'contracts.json'));
    for (const [id, fields] of Object.entries(byId)) {
      const i = list.findIndex(c => c.id === id);
      if (i < 0) throw new Error(`Schaufenster: Vertrag ${id} fehlt`);
      list[i] = withAfterProvider(list[i], fields);
      const line = `    "provider": ${JSON.stringify(list[i].provider)},\n`;
      text = inDirectoryBlock(text, `"id": "${id}"`, line,
        line + Object.entries(fields).map(([f, v]) => `    ${JSON.stringify(f)}: ${JSON.stringify(v)},\n`).join(''));
    }
    out.push([join(ROOT, 'demo-data', k, 'contracts.json'), text]);
  }
  // Einstellungen der Verzeichnisform: die drei Angaben am Ende
  const sFile = join(ROOT, 'demo-data', 'settings.json');
  let s = textOf(sFile);
  if (!s.includes('"letter_sender_name"')) {
    const body = Object.entries(LETTER_SETTINGS).map(([f, v]) => `  ${JSON.stringify(f)}: ${JSON.stringify(v)}`).join(',\n');
    s = s.replace(/\n\}(\s*)$/, (_, end) => `,\n${body}\n}${end}`);   // Dateiende wie im Original
  }
  // v3.15.0 (K3b, F7) — das Baujahr dahinter, in derselben Reihenfolge wie im Backup
  if (!s.includes('"baujahr"')) {
    const body = Object.entries(SHOWCASE_HOUSE).map(([f, v]) => `  ${JSON.stringify(f)}: ${JSON.stringify(v)}`).join(',\n');
    s = s.replace(/\n\}(\s*)$/, (_, end) => `,\n${body}\n}${end}`);
  }
  out.push([sFile, s]);
  return out;
}

/**
 * Verzeichnisform: Einträge ans Ende eines Arrays (2 Leerzeichen eingerückt wie
 * die Datei), ohne den Rest neu zu schreiben — die Datei hält PHP-Zahlen wie
 * „0.0“, die JSON.stringify anders schriebe. Ein früherer Lauf hängt an
 * derselben Stelle; `marker` findet seinen ersten Eintrag.
 */
function appendToDirectoryArray(source, marker, items) {
  const end = source.endsWith('\n') ? '\n' : '';   // Dateiende wie im Original
  let text = source;
  const at = text.indexOf(marker);
  if (at >= 0) text = text.slice(0, text.lastIndexOf(',\n  {', at)) + '\n]';
  const body = items.map(x => JSON.stringify(x, null, 2).split('\n').map(l => '  ' + l).join('\n')).join(',\n');
  return text.replace(/\n\]\s*$/, `,\n${body}\n]`) + end;
}

/** Wie BackupService schreibt (4 Leerzeichen); Beträge mit „.0“ bleiben so stehen wie im Original. */
/**
 * v3.13.0 (Paket sonne, C2) — `demo-data/temperatures.json` (Verzeichnisform) in ihrer bisherigen Schreibweise:
 * zwei Leerzeichen, Kommazahlen mit Nachkommastelle (−2.0, wie PHP mit JSON_PRESERVE_ZERO_FRACTION), ohne
 * Zeilenumbruch am Ende.
 */
function tempsDirJson(t) {
  const num = (v) => (Number.isInteger(v) ? v.toFixed(1) : String(v));
  return '{\n' + Object.entries(t).map(([day, e]) => `  ${JSON.stringify(day)}: {\n`
    + Object.entries(e).map(([k, v]) => `    ${JSON.stringify(k)}: ${typeof v === 'number' ? num(v) : JSON.stringify(v)}`).join(',\n')
    + '\n  }').join(',\n') + '\n}';
}

function showcaseJson(d) {
  return JSON.stringify(d, null, 4).replace(/("signup_bonus_eur": )(\d+)(\n)/g, '$1$2.0$3') + '\n';
}

// ═════════════════════════════════════════════════════════════════════════
// v3.6.0 (Paket einpers) — eigene Vergleichswerte für die Kachel „Einordnung“
// ═════════════════════════════════════════════════════════════════════════

/**
 * Erfundene Vergleichswerte in der Größenordnung von Strom- und Heizspiegel
 * (keine Tabellenwerte). Wohnfläche und Personen stehen in den Einstellungen
 * des Haushalts — eingetragen, sonst lädt die Kachel nur ein. So zeigt
 * Eigenheim klassisch in Demo und Pages die volle Ampel: Haushaltsstrom rot
 * (der Heizstrom der Einliegerwohnung zählt mit), Heizung gelb, Wasser grün.
 *
 * v3.14.0 (Paket C5) — Heizung 119 statt 132 kWh/m²: Seit die Beispieldaten das
 * echte Klimanormal mitbringen, sinkt die bereinigte Heizung im gezeigten Jahr
 * 2025 auf rund 125 kWh/m². Mit 119 liegt sie rund 5 % darüber, also gelb und
 * weit genug von beiden Grenzen (0 % und ReferenceService::NEAR_PCT). Das Jahr
 * 2024 ist damit rot: Bis zum Hydraulischen Abgleich im September wurde mehr
 * geheizt, und vor dieser Zäsur ist nicht jeder Monat bereinigt.
 */
const REFERENCE_VALUES = { 'eigenheim-klassisch': { reference_strom_kwh: 6200, reference_heat_kwh_m2: 119 } };

function withReferenceValues(p) {
  const ref = REFERENCE_VALUES[p.id];
  if (!ref) return p;
  if (!(p.settings.wohnflaeche_m2 > 0) || !(p.settings.wasser_personen_anzahl > 0)) {
    throw new Error(`${p.id}: Vergleichswerte ohne eingetragene Wohnfläche und Personen ordnen nichts ein`);
  }
  Object.assign(p.settings, ref);
  return p;
}

// ═════════════════════════════════════════════════════════════════════════
// v3.7.0 (Paket zustaendig) — Zuständigkeit an Zählern und Verträgen
// ═════════════════════════════════════════════════════════════════════════

/**
 * Je Haushalt mit Personen ein Vertrag und ein Zähler mit Zuständiger
 * (`assignee_id`, Person aus dem Verzeichnis) und Termine am Zähler
 * (`utility`, `meter_id`). Termine ohne eigene Zuständigkeit (die Eichfristen)
 * erben so die des Zählers; Kündigungsfrist und „Abrechnung erwartet“ die des
 * Vertrags — die Regel eigene → Vertrag → Zähler steht in Agenda und Kalender.
 * Zähler und Vertrag: [Verbrauchsart, ID, Person]; links: [Titel des Termins,
 * Verbrauchsart, Zähler].
 */
const RESPONSIBLE = {
  mieterin: { contract: ['strom', 'c_strom_online_2025', 'Lena'], meter: ['strom', 'm_strom_wohnung', 'Lena'], links: [] },
  'etw-fernwaerme': { contract: ['strom', 'c_strom_flex', 'Katrin'], meter: ['fernwaerme', 'm_fernwaerme_wohnung', 'Mehmet'],
    links: [['Eichung Wärmemengenzähler', 'fernwaerme', 'm_fernwaerme_wohnung']] },
  'eigenheim-klassisch': { contract: ['gas', 'c_gas_fix', 'Sabine'], meter: ['gas', 'm_gas_haus', 'Jonas'],
    links: [['Eichung Gaszähler', 'gas', 'm_gas_haus'], ['Eichung Wasserzähler', 'wasser', 'm_wasser_haupt']] },
  demohaus: { contract: ['strom', 'c_strom_online', 'Mara'], meter: ['strom', 'm_strom_haushalt', 'Tom'],   // Demohaus D1
    links: [['Eichung Stromzähler', 'strom', 'm_strom_haushalt'], ['Eichung Wasserzähler', 'wasser', 'm_wasser_haupt']] },
  'eigenheim-modern': { contract: ['strom', 'c_strom_online', 'Julia'], meter: ['strom', 'm_strom_haushalt', 'Ben'],
    links: [['Eichung Stromzähler', 'strom', 'm_strom_haushalt']] },
  // v3.15.0 (F1052) — der Strom bei Nora, das Balkonkraftwerk bei Jan (Termin „Balkonmodule reinigen“ am Zähler)
  'wohnung-balkonkraftwerk': { contract: ['strom', 'c_strom_online', 'Nora'], meter: ['pv_erzeugung', 'm_pv_balkon', 'Jan'],
    links: [['Balkonmodule reinigen', 'pv_erzeugung', 'm_pv_balkon']] },
  // Schaufenster: die erwartete Jahresabrechnung Strom (demo_align) liegt bei Anna, die Ablesung Gas bei Paul
  showcase: { contract: ['strom', 'c_strom_004', 'Anna'], meter: ['gas', 'm_gas_main', 'Paul'],
    links: [['Eichung Gaszähler', 'gas', 'm_gas_main']] },
};

/**
 * Zuständigkeit an Zähler und Vertrag, Termine an ihren Zähler. Bricht ab,
 * wenn eine Person nicht angelegt oder gelöscht ist oder es Zähler, Vertrag
 * oder Termin nicht (mehr) gibt — wer Haushalte umbaut, merkt es sofort.
 */
function withResponsibilities(P, h) {
  const spec = RESPONSIBLE[P];
  if (!spec) return h;
  const person = (name) => {
    const s = (PEOPLE[P] ?? []).find(x => x.name === name);
    if (!s || s.deleted) throw new Error(`${P}: Zuständige ${name} ist nicht angelegt oder gelöscht`);
    return personId(P, name);
  };
  const find = (u, pot, id) => {
    const x = (h.utilities[u]?.[pot] ?? []).find(y => y.id === id);
    if (!x) throw new Error(`${P}: ${u}/${pot} ${id} fehlt`);
    return x;
  };
  find(spec.contract[0], 'contracts', spec.contract[1]).assignee_id = person(spec.contract[2]);
  find(spec.meter[0], 'meters', spec.meter[1]).assignee_id = person(spec.meter[2]);
  for (const [title, u, mid] of spec.links) {
    find(u, 'meters', mid);
    const r = h.reminders.find(x => x.title === title);
    if (!r) throw new Error(`${P}: Termin ${title} fehlt`);
    r.utility = u;
    r.meter_id = mid;
  }
  return h;
}

/**
 * Verzeichnisform des Schaufensters (cp -R demo-data …): die Zeile
 * `"assignee_id": …` direkt nach der ID des Eintrags — Formatierung und
 * Zahlen der Datei bleiben, wie sie sind.
 */
function withAssigneeLine(text, id, assigneeId) {
  const lines = text.split('\n');
  const i = lines.findIndex(l => l.trim() === `"id": ${JSON.stringify(id)},`);
  if (i < 0) throw new Error(`Verzeichnisform: ${id} fehlt`);
  const indent = lines[i].match(/^\s*/)[0];
  const line = `${indent}"assignee_id": ${JSON.stringify(assigneeId)},`;
  if (lines[i + 1]?.trim().startsWith('"assignee_id":')) lines[i + 1] = line; else lines.splice(i + 1, 0, line);
  return lines.join('\n');
}

/** Die Dateien der Verzeichnisform, die withResponsibilities am Schaufenster ändert: [Datei, Inhalt]. */
function showcaseResponsibilityFiles() {
  const spec = RESPONSIBLE.showcase;
  return [[spec.contract, 'contracts'], [spec.meter, 'meters']].map(([[u, id, name], pot]) => {
    const file = join(ROOT, 'demo-data', u, `${pot}.json`);
    return [file, withAssigneeLine(readFileSync(file, 'utf8'), id, personId('showcase', name))];
  });
}

// ═════════════════════════════════════════════════════════════════════════
// v3.7.0 (Paket posteingang) — ein Beispieldokument im Posteingang des Schaufensters
// ═════════════════════════════════════════════════════════════════════════
//
// Die öffentliche Demo kann nicht auslesen (kein Server, keine KI). Damit die
// Vorschau trotzdem vorführbar ist, liegt im Schaufenster eine erfundene
// Jahresabrechnung Erdgas 2025 des Anbieters, den das Schaufenster 2025 hat,
// samt einer Antwort, wie ein Modell sie gäbe — mit einem eingebauten
// Zahlendreher beim Verbrauch, den die Belegprüfung markiert. Die Prüfung
// selbst rechnet der Server (tools/inbox-sample.php, dieselbe Belegprüfung wie
// im Betrieb). Das PDF entsteht hier, mit Textebene (Helvetica, WinAnsi), Zeile
// für Zeile ein Textobjekt — so liest pdf.js es zeilenweise.

/** Zeichen außerhalb von Latin-1 in der WinAnsi-Kodierung (Windows-1252). */
const WIN_ANSI = { '€': 0x80, '‚': 0x82, '„': 0x84, '…': 0x85, '‘': 0x91, '’': 0x92, '“': 0x93, '”': 0x94, '–': 0x96, '—': 0x97 };

function winAnsi(s) {
  const out = [];
  for (const ch of s) {
    const c = WIN_ANSI[ch] ?? ch.codePointAt(0);
    if (c > 0xff) throw new Error(`Beispiel-PDF: Zeichen ${ch} nicht in WinAnsi`);
    if (c === 0x28 || c === 0x29 || c === 0x5c) out.push(0x5c);   // ( ) \ maskieren
    out.push(c);
  }
  return Buffer.from(out);
}

/**
 * Ein schlichtes PDF 1.4: A4, Helvetica und Helvetica-Bold, je Zeile ein
 * Textobjekt. `pages`: Listen von Zeilen {text, size?, bold?, gap?}.
 */
function simplePdf(pages, title) {
  const objs = [];
  const add = (body) => { objs.push(body); return objs.length; };
  const catalog = add(null), pagesObj = add(null);
  const f1 = add(Buffer.from('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'));
  const f2 = add(Buffer.from('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'));
  const kids = [];
  for (const lines of pages) {
    const parts = [];
    let y = 790;
    for (const l of lines) {
      const size = l.size ?? 10;
      y -= (l.gap ?? 0) + size + 5;
      parts.push(Buffer.from(`BT /${l.bold ? 'F2' : 'F1'} ${size} Tf 1 0 0 1 56 ${y} Tm (`), winAnsi(l.text), Buffer.from(') Tj ET\n'));
    }
    const content = Buffer.concat(parts);
    const stream = add(Buffer.concat([Buffer.from(`<< /Length ${content.length} >>\nstream\n`), content, Buffer.from('endstream')]));
    kids.push(add(Buffer.from(`<< /Type /Page /Parent ${pagesObj} 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 ${f1} 0 R /F2 ${f2} 0 R >> >> /Contents ${stream} 0 R >>`)));
  }
  objs[catalog - 1] = Buffer.from(`<< /Type /Catalog /Pages ${pagesObj} 0 R /Lang (de-DE) >>`);
  objs[pagesObj - 1] = Buffer.from(`<< /Type /Pages /Kids [${kids.map(k => `${k} 0 R`).join(' ')}] /Count ${kids.length} >>`);
  const info = add(Buffer.concat([Buffer.from('<< /Title ('), winAnsi(title), Buffer.from(') /Producer (Energietracker Beispieldaten) >>')]));
  const chunks = [Buffer.from('%PDF-1.4\n%\xe2\xe3\xcf\xd3\n', 'latin1')];
  const offsets = [];
  let pos = chunks[0].length;
  objs.forEach((body, i) => {
    offsets.push(pos);
    const c = Buffer.concat([Buffer.from(`${i + 1} 0 obj\n`), body, Buffer.from('\nendobj\n')]);
    chunks.push(c);
    pos += c.length;
  });
  const xref = ['xref', `0 ${objs.length + 1}`, '0000000000 65535 f ', ...offsets.map(o => `${String(o).padStart(10, '0')} 00000 n `)].join('\n');
  chunks.push(Buffer.from(`${xref}\ntrailer\n<< /Size ${objs.length + 1} /Root ${catalog} 0 R /Info ${info} 0 R >>\nstartxref\n${pos}\n%%EOF\n`));
  return Buffer.concat(chunks);
}

/** Das Beispieldokument: Seiten (Zeilen) und die Antwort des Modells mit Zitat und Seite. */
function inboxSample() {
  const p1 = [
    { text: 'Nordwind Energie GmbH · Kundenservice · Postfach 12 34 · 20001 Musterhafen', size: 8 },
    { text: 'Jahresabrechnung Erdgas 2025', size: 15, bold: true, gap: 26 },
    { text: 'Rechnungsdatum: 03.02.2026', gap: 8 },
    { text: 'Kundennummer: KD-2025-0815' },
    { text: 'Vertragskonto: NW-GAS-4417' },
    { text: 'Tarif: Easy Gas 12' },
    { text: 'Abrechnungszeitraum: 01.01.2025 bis 31.12.2025', gap: 8 },
    { text: 'Zählernummer: G-2024-998' },
    { text: 'Marktlokation: 50123456789' },
    { text: 'Zählerstand alt am 31.12.2024: 290,0 m³', gap: 8 },
    { text: 'Zählerstand neu am 31.12.2025: 1.235,6 m³' },
    { text: 'Verbrauch: 945,6 m³ = 10.540 kWh' },
    { text: 'Rechnungsbetrag brutto: 951,46 €', bold: true, gap: 8 },
    { text: 'Geleistete Abschläge: 1.500,00 €' },
    { text: 'Ihr Guthaben: 548,54 €', bold: true },
    { text: 'Das Guthaben überweisen wir in den nächsten Tagen auf Ihr Konto.', gap: 8 },
    { text: 'Ihr neuer Abschlag ab 01.02.2026: 80,00 € monatlich', bold: true },
  ];
  const p2 = [
    { text: 'Abrechnungsdetails', size: 13, bold: true, gap: 10 },
    { text: 'Zeitraum 01.01.2025 bis 30.09.2025: 663,0 m³ × Zustandszahl 0,9600 × Brennwert 11,650 kWh/m³ = 7.415 kWh', size: 9, gap: 8 },
    { text: 'Zeitraum 01.10.2025 bis 31.12.2025: 282,6 m³ × Zustandszahl 0,9600 × Brennwert 11,520 kWh/m³ = 3.125 kWh', size: 9 },
    { text: 'Arbeitspreis ab 01.01.2025: 7,90 ct/kWh × 10.540 kWh = 832,66 €', size: 9, gap: 8 },
    { text: 'Grundpreis: 9,90 € pro Monat × 12 Monate = 118,80 €', size: 9 },
    { text: 'Gesamtbetrag brutto (inkl. 19 % USt.): 951,46 €', size: 9, bold: true },
    { text: 'Abschläge Januar bis Juni 2025: 6 × 125,00 € = 750,00 €', size: 9, gap: 8 },
    { text: 'Abschläge Juli bis Dezember 2025: 6 × 125,00 € = 750,00 €', size: 9 },
    { text: 'Summe der Abschläge: 1.500,00 €', size: 9 },
    { text: 'Guthaben: 548,54 €', size: 9, bold: true },
  ];
  const p3 = [
    { text: 'Ergänzende Bedingungen der Nordwind Energie GmbH', size: 12, bold: true, gap: 10 },
    ...['§ 1 Geltungsbereich', '§ 2 Vertragsschluss und Lieferbeginn', '§ 3 Preise und Preisänderungen', '§ 4 Abrechnung und Abschläge',
        '§ 5 Zahlung und Verzug', '§ 6 Laufzeit und Kündigung', '§ 7 Haftung'].map(text => ({ text, size: 9, gap: 4 })),
  ];
  const pages = [p1, p2, p3];
  const q = (v, quote, page = 1) => ({ value: v, quote, page });
  const fields = {
    utility: q('gas', 'Jahresabrechnung Erdgas 2025'),
    supplier: q('Nordwind Energie GmbH', 'Nordwind Energie GmbH'),
    kind: q('annual', 'Jahresabrechnung Erdgas 2025'),
    period_from: q('01.01.2025', 'Abrechnungszeitraum: 01.01.2025 bis 31.12.2025'),
    period_to: q('31.12.2025', 'Abrechnungszeitraum: 01.01.2025 bis 31.12.2025'),
    // der eingebaute Fehler: Zahlendreher — der Wert steht nicht im eigenen Zitat
    consumption: q('10.450', 'Verbrauch: 945,6 m³ = 10.540 kWh'),
    reading_new: q('1.235,6', 'Zählerstand neu am 31.12.2025: 1.235,6 m³'),
    reading_new_date: q('31.12.2025', 'Zählerstand neu am 31.12.2025'),
    reading_old: q('290,0', 'Zählerstand alt am 31.12.2024: 290,0 m³'),
    reading_old_date: q('31.12.2024', 'Zählerstand alt am 31.12.2024'),
    total_amount: q('951,46', 'Rechnungsbetrag brutto: 951,46 €'),
    advances_paid: { value: [
      { amount: '750,00', date: null, quote: 'Abschläge Januar bis Juni 2025: 6 × 125,00 € = 750,00 €', page: 2 },
      { amount: '750,00', date: null, quote: 'Abschläge Juli bis Dezember 2025: 6 × 125,00 € = 750,00 €', page: 2 },
    ], quote: null, page: null },
    advances_total: q('1.500,00', 'Summe der Abschläge: 1.500,00 €', 2),
    result_kind: q('credit', 'Ihr Guthaben: 548,54 €'),
    result_amount: q('548,54', 'Ihr Guthaben: 548,54 €'),
    advance_new: q('80,00', 'Ihr neuer Abschlag ab 01.02.2026: 80,00 € monatlich'),
    advance_new_from: q('01.02.2026', 'Ihr neuer Abschlag ab 01.02.2026'),
    meter_number: q('G-2024-998', 'Zählernummer: G-2024-998'),
    market_location: q('50123456789', 'Marktlokation: 50123456789'),
    contract_number: q('NW-GAS-4417', 'Vertragskonto: NW-GAS-4417'),
    customer_number: q('KD-2025-0815', 'Kundennummer: KD-2025-0815'),
    gas_factors: { value: [
      { from: '01.01.2025', to: '30.09.2025', z: '0,9600', hs: '11,650', page: 2,
        quote: 'Zeitraum 01.01.2025 bis 30.09.2025: 663,0 m³ × Zustandszahl 0,9600 × Brennwert 11,650 kWh/m³' },
      { from: '01.10.2025', to: '31.12.2025', z: '0,9600', hs: '11,520', page: 2,
        quote: 'Zeitraum 01.10.2025 bis 31.12.2025: 282,6 m³ × Zustandszahl 0,9600 × Brennwert 11,520 kWh/m³' },
    ], quote: null, page: null },
    working_prices: { value: [{ from: '01.01.2025', ct: '7,90', quote: 'Arbeitspreis ab 01.01.2025: 7,90 ct/kWh', page: 2 }], quote: null, page: null },
    base_price: q('9,90', 'Grundpreis: 9,90 € pro Monat', 2),
    base_price_period: q('month', 'Grundpreis: 9,90 € pro Monat', 2),
  };
  return { pages, fields, name: 'Jahresabrechnung-Erdgas-2025.pdf', title: 'Jahresabrechnung Erdgas 2025' };
}

/**
 * v3.15.0 (#128, E99) — Abschlagsplan des Netzbetreibers am Einspeisevertrag des Schaufensters (erfunden): Nach der
 * Jahresabrechnung 2025 zahlt er ab Januar 2026 monatlich 35 €, jeweils zum 15. für den Vormonat (§ 26 Abs. 1 EEG).
 */
const FEED_IN_PLAN = [{ from: '2026-01-01', amount_eur: 35 }];

/**
 * v3.13.0 (Paket vertrag) — Schaufenster: Auszahlungen des Netzbetreibers an der Einspeisung (erfunden). Die
 * Jahresabrechnung 2025 kam im Februar 2026 und zählt mit ihrem Zeitraum für 2025. Ohne Notiz (der Text bliebe in der
 * Demo unübersetzt).
 * v3.15.0 (#128, E99) — Seit 2026 zahlt der Netzbetreiber Abschläge nach Plan (FEED_IN_PLAN am Vertrag): Die Saldo-Karte
 * zeigt „Abschlag“, „Noch offen“ und „Erwartet bei Abrechnung“ mit dem Plan. Bis 3.14 stand hier der Abschlag des ersten
 * Quartals 2026 als Auszahlung; neben dem Plan zählte er nicht noch einmal und entfällt.
 * Liefert die Dateien der Verzeichnisform (Auszahlungen, Verträge der Einspeisung).
 */
function payoutsShowcase(d) {
  const meter = 'm_pv_einspeisung_main';
  const id = (k) => 'fip_' + hex(`showcase|feed-in-payout|${k}`, 12);
  d.feed_in_payouts = [
    { id: id('2025'), meter_id: meter, date: '2026-02-16', amount: 412.8, period_from: '2025-01-01', period_until: '2025-12-31',
      note: '', source: 'manual', created_at: '2026-02-16T18:40:00+01:00' },
  ];
  const eeg = d.utilities.pv_einspeisung.contracts.find(x => x.id === 'c_pv_eeg_2023');
  if (!eeg) throw new Error('Schaufenster: Vertrag c_pv_eeg_2023 fehlt');
  eeg.advance_payments = FEED_IN_PLAN.map(r => ({ ...r }));
  const contracts = join(ROOT, 'demo-data', 'pv_einspeisung', 'contracts.json');
  const text = inDirectoryBlock(readFileSync(contracts, 'utf8'), '"id": "c_pv_eeg_2023"', '"advance_payments": []',
    '"advance_payments": ' + JSON.stringify(FEED_IN_PLAN, null, 4).replace(/\n/g, '\n        '));
  return [[join(ROOT, 'demo-data', 'feed_in_payouts.json'), JSON.stringify(d.feed_in_payouts, null, 4) + '\n'], [contracts, text]];
}

/**
 * Schaufenster: das Beispieldokument im Posteingang (Beleg samt PDF und
 * geprüfter Auslesung). Liefert die Dateien der Verzeichnisform.
 */
function inboxShowcase(d) {
  const s = inboxSample();
  const pdf = simplePdf(s.pages, s.title);
  const text = s.pages.map(lines => lines.map(l => l.text).join('\n'));
  const checked = JSON.parse(execFileSync('php', [join(ROOT, 'tools', 'inbox-sample.php')],
    { input: JSON.stringify({ type: 'invoice', pages: text, fields: s.fields }), encoding: 'utf8' }));
  const id = 'inb_' + hex('showcase|inbox|gas-2025', 12);
  const att = 'att_' + hex('showcase|inbox|gas-2025|pdf', 16);
  const at = stamp('2026-02-05', '18:42');
  const sha = createHash('sha256').update(pdf).digest('hex');
  d.attachments = [{ id: att, kind: 'inbox_pdf', mime: 'application/pdf', size: pdf.length, sha256: sha, created_at: at,
    ref: { type: 'inbox', id }, original_name: s.name }];
  d.attachment_files = { [att]: pdf.toString('base64') };
  d.inbox = [{
    id, attachment_id: att, sha256: sha, size: pdf.length, name: s.name, pages: s.pages.length,
    created_at: at, updated_at: stamp('2026-02-05', '18:44'),
    status: 'read', type: 'invoice', type_confidence: 0.98,
    extraction: {
      provider: 'local', model: 'qwen3.8', schema_version: checked.schema_version, type: 'invoice', fields: checked.fields, flags: checked.flags,
      seconds: { classify: 9.4, extract: 68.7 }, cached: false, extracted_at: stamp('2026-02-05', '18:44'),
      text: { chars: text[0].length + text[1].length, kept: [1, 2], dropped: [3], truncated: false },
    },
    cache: {}, assignment: null, edits: {}, applied: [], error: null,
  }];
  const filed = filedShowcase(d);   // v3.15.0 (kf, L-KF1) — abgelegte Beispieldokumente für „Dokumente“
  return [
    [join(ROOT, 'demo-data', 'inbox.json'), JSON.stringify(d.inbox, null, 4) + '\n'],
    [join(ROOT, 'demo-data', 'attachments.json'), JSON.stringify(d.attachments, null, 4) + '\n'],
    [join(ROOT, 'demo-data', 'attachments', `${att}.pdf`), pdf],
    ...filed,
  ];
}

/**
 * v3.15.0 (Paket kf, L-KF1, E88 „ein paar Beispieldokumente“) — drei weitere erfundene Dokumente im Schaufenster, damit
 * „Dokumente“ (#124) mit Suche und Filtern etwas zu zeigen hat: verschiedene Arten, Jahre, Anbieter und Verbrauchsarten.
 * Alle sind **abgelegt** (von einer Person, `filed_by_person`) und Vertrag und Zähler zugeordnet, wie nach „Am Vertrag
 * ablegen“: kein offener Eintrag im Posteingang, nichts übernommen, keine Wirkung auf Zahlen, „Zu tun“ oder Fristen.
 * Was sie sagen, steht schon so in den Verträgen und Rechnungen des Schaufensters (Preis ab 01.07.2026 am Stromvertrag
 * 2026, Abschlag 72 € am Wasservertrag ab 2025, Rechnung Fernwärme 2025); Anbieter und Nummern sind die erfundenen des
 * Schaufensters. Die Auslesung ist wie beim Beispiel oben eine Antwort, wie ein Modell sie gäbe, geprüft von der
 * Belegprüfung des Betriebs (tools/inbox-sample.php), ohne eine einzige Marke. Liefert die PDF-Dateien der Verzeichnisform.
 */
function filedShowcase(d) {
  const q = (v, quote, page = 1) => ({ value: v, quote, page });
  const docs = [
    // Gasvertrag 2024: Preis ab 01.04.2024 9,2 statt 8,5 ct/kWh (c_gas_002). Ein Vertrag mit einer Preisänderung im
    // Jahr, die der DemoDataAligner nicht verschiebt (anders als die angekündigte am Stromvertrag 2026)
    { key: 'gas-preis-2024', type: 'price_change', name: 'Scan_2024-02-17.pdf', title: 'Preisänderung zum 01.04.2024',
      at: ['2024-02-17', '09:40'], read: ['2024-02-17', '09:41'], seconds: { classify: 7.8, extract: 41.2 },
      assignment: { utility: 'gas', meter_id: 'm_gas_main', contract_id: 'c_gas_002' },
      lines: [
        { text: 'Stadtwerke Musterstadt · Kundenservice', size: 8 },
        { text: 'Preisänderung zum 01.04.2024', size: 15, bold: true, gap: 26 },
        { text: 'Datum: 15.02.2024', gap: 8 },
        { text: 'Tarif: Naturgas Basis 2024' },
        { text: 'Sehr geehrte Kundin, sehr geehrter Kunde,', gap: 8 },
        { text: 'zum 01.04.2024 passen wir den Arbeitspreis für Ihre Erdgaslieferung an.' },
        { text: 'Arbeitspreis bisher: 8,50 ct/kWh', gap: 8 },
        { text: 'Arbeitspreis ab 01.04.2024: 9,20 ct/kWh', bold: true },
        { text: 'Der Grundpreis bleibt unverändert.' },
        { text: 'Mit freundlichen Grüßen', gap: 8 },
        { text: 'Ihre Stadtwerke Musterstadt' },
      ],
      fields: {
        utility: q('gas', 'zum 01.04.2024 passen wir den Arbeitspreis für Ihre Erdgaslieferung an.'),
        supplier: q('Stadtwerke Musterstadt', 'Stadtwerke Musterstadt · Kundenservice'),
        valid_from: q('01.04.2024', 'Arbeitspreis ab 01.04.2024: 9,20 ct/kWh'),
        working_price_old: q('8,50', 'Arbeitspreis bisher: 8,50 ct/kWh'),
        working_price_new: q('9,20', 'Arbeitspreis ab 01.04.2024: 9,20 ct/kWh'),
        document_date: q('15.02.2024', 'Datum: 15.02.2024'),
        document_title: q('Preisänderung', 'Preisänderung zum 01.04.2024'),
      } },
    { key: 'wasser-abschlag-2025', type: 'advance_change', name: 'Abschlag Wasser.pdf', title: 'Ihr neuer Abschlag ab 01.01.2025',
      at: ['2024-12-12', '19:05'], read: ['2024-12-12', '19:06'], seconds: { classify: 6.9, extract: 22.4 },
      assignment: { utility: 'wasser', meter_id: 'm_wasser_haupt', contract_id: 'c_wasser_haupt_2025' },
      lines: [
        { text: 'Wasserwerke Musterstadt · Kundenservice', size: 8 },
        { text: 'Ihr neuer Abschlag ab 01.01.2025', size: 15, bold: true, gap: 26 },
        { text: 'Datum: 10.12.2024', gap: 8 },
        { text: 'Kundennummer: K-500321' },
        { text: 'Vertragsnummer: V-2025-0031' },
        { text: 'Sehr geehrte Kundin, sehr geehrter Kunde,', gap: 8 },
        { text: 'ab dem 01.01.2025 gilt für Trinkwasser, Schmutzwasser und Niederschlagswasser:' },
        { text: 'Neuer Abschlag: 72,00 € monatlich', bold: true, gap: 8 },
        { text: 'Bisher: 68,00 € monatlich' },
        { text: 'Fällig jeweils zum 15. des Monats.' },
        { text: 'Mit freundlichen Grüßen', gap: 8 },
        { text: 'Ihre Wasserwerke Musterstadt' },
      ],
      fields: {
        utility: q('wasser', 'ab dem 01.01.2025 gilt für Trinkwasser, Schmutzwasser und Niederschlagswasser:'),
        supplier: q('Wasserwerke Musterstadt', 'Wasserwerke Musterstadt · Kundenservice'),
        advance_new: q('72,00', 'Neuer Abschlag: 72,00 € monatlich'),
        valid_from: q('01.01.2025', 'Ihr neuer Abschlag ab 01.01.2025'),
        contract_number: q('V-2025-0031', 'Vertragsnummer: V-2025-0031'),
        customer_number: q('K-500321', 'Kundennummer: K-500321'),
        document_date: q('10.12.2024', 'Datum: 10.12.2024'),
        document_title: q('Ihr neuer Abschlag', 'Ihr neuer Abschlag ab 01.01.2025'),
      } },
    { key: 'fernwaerme-2025', type: 'invoice', name: 'FW-Abrechnung-2025.pdf', title: 'Jahresabrechnung Fernwärme 2025',
      at: ['2026-02-18', '20:31'], read: ['2026-02-18', '20:33'], seconds: { classify: 8.6, extract: 57.9 },
      assignment: { utility: 'fernwaerme', meter_id: 'm_fernwaerme_main', contract_id: 'c_fw_001' },
      lines: [
        { text: 'Stadtwerke Musterstadt · Fernwärme · Kundenservice', size: 8 },
        { text: 'Jahresabrechnung Fernwärme 2025', size: 15, bold: true, gap: 26 },
        { text: 'Rechnungsdatum: 17.02.2026', gap: 8 },
        { text: 'Kundennummer: K-400123' },
        { text: 'Vertragsnummer: V-2023-0007' },
        { text: 'Abrechnungszeitraum: 01.01.2025 bis 31.12.2025', gap: 8 },
        { text: 'Zählernummer: FW-2020-1123' },
        { text: 'Verbrauch: 8.621,6 kWh', gap: 8 },
        { text: 'Arbeitspreis ab 01.01.2025: 11,20 ct/kWh × 8.621,6 kWh = 965,62 €' },
        { text: 'Grundpreis: 28,00 € pro Monat × 12 Monate = 336,00 €' },
        { text: 'Rechnungsbetrag brutto: 1.301,62 €', bold: true, gap: 8 },
        { text: 'Geleistete Abschläge: 1.680,00 €' },
        { text: 'Ihr Guthaben: 378,38 €', bold: true },
        { text: 'Das Guthaben überweisen wir in den nächsten Tagen auf Ihr Konto.', gap: 8 },
      ],
      fields: {
        utility: q('fernwaerme', 'Jahresabrechnung Fernwärme 2025'),
        supplier: q('Stadtwerke Musterstadt', 'Stadtwerke Musterstadt · Fernwärme · Kundenservice'),
        kind: q('annual', 'Jahresabrechnung Fernwärme 2025'),
        period_from: q('01.01.2025', 'Abrechnungszeitraum: 01.01.2025 bis 31.12.2025'),
        period_to: q('31.12.2025', 'Abrechnungszeitraum: 01.01.2025 bis 31.12.2025'),
        consumption: q('8.621,6', 'Verbrauch: 8.621,6 kWh'),
        total_amount: q('1.301,62', 'Rechnungsbetrag brutto: 1.301,62 €'),
        advances_total: q('1.680,00', 'Geleistete Abschläge: 1.680,00 €'),
        result_kind: q('credit', 'Ihr Guthaben: 378,38 €'),
        result_amount: q('378,38', 'Ihr Guthaben: 378,38 €'),
        working_prices: { value: [{ from: '01.01.2025', ct: '11,20', quote: 'Arbeitspreis ab 01.01.2025: 11,20 ct/kWh', page: 1 }], quote: null, page: null },
        base_price: q('28,00', 'Grundpreis: 28,00 € pro Monat'),
        base_price_period: q('month', 'Grundpreis: 28,00 € pro Monat'),
        meter_number: q('FW-2020-1123', 'Zählernummer: FW-2020-1123'),
        contract_number: q('V-2023-0007', 'Vertragsnummer: V-2023-0007'),
        customer_number: q('K-400123', 'Kundennummer: K-400123'),
        document_date: q('17.02.2026', 'Rechnungsdatum: 17.02.2026'),
      } },
  ];
  const files = [];
  for (const s of docs) {
    const pdf = simplePdf([s.lines], s.title);
    const text = [s.lines.map(l => l.text).join('\n')];
    const checked = JSON.parse(execFileSync('php', [join(ROOT, 'tools', 'inbox-sample.php')],
      { input: JSON.stringify({ type: s.type, pages: text, fields: s.fields }), encoding: 'utf8' }));
    // Die Belegprüfung findet jeden Wert in seinem Zitat. Erlaubt sind nur die Marken, die jede solche Auslesung trägt:
    // „mandatory“ (eine Abschlagsänderung prüft eine Person Feld für Feld, InboxSchema::REVIEW_ALL) und
    // „price_from_invoice“ (Preise aus einer Rechnung; sie stehen so im Vertrag, wie beim Beispiel oben). Sie zählen nur,
    // solange ein Dokument offen ist.
    const allowed = ['mandatory', 'price_from_invoice'];
    const other = Object.entries(checked.fields).filter(([, f]) => [f, ...(f.items ?? [])]
      .some(x => x.status === 'check' && (x.reasons ?? []).some(r => !allowed.includes(r))));
    if (other.length) throw new Error(`Schaufenster: Beispieldokument ${s.key}: Marken an ${other.map(([k, f]) => `${k} (${f.reasons})`).join(', ')}`);
    const id = 'inb_' + hex(`showcase|documents|${s.key}`, 12);
    const att = 'att_' + hex(`showcase|documents|${s.key}|pdf`, 16);
    const at = stamp(...s.at);
    const sha = createHash('sha256').update(pdf).digest('hex');
    d.attachments.push({ id: att, kind: 'inbox_pdf', mime: 'application/pdf', size: pdf.length, sha256: sha, created_at: at,
      ref: { type: 'inbox', id }, original_name: s.name });
    d.attachment_files[att] = pdf.toString('base64');
    d.inbox.push({
      id, attachment_id: att, sha256: sha, size: pdf.length, name: s.name, pages: 1,
      created_at: at, updated_at: stamp(...s.read),
      status: 'filed', filed_by_person: true, type: s.type, type_confidence: 0.97,
      extraction: {
        provider: 'local', model: 'qwen3.8', schema_version: checked.schema_version, type: s.type, fields: checked.fields, flags: checked.flags,
        seconds: s.seconds, cached: false, extracted_at: stamp(...s.read),
        text: { chars: text[0].length, kept: [1], dropped: [], truncated: false },
      },
      cache: {}, assignment: s.assignment, edits: {}, applied: [], error: null,
    });
    files.push([join(ROOT, 'demo-data', 'attachments', `${att}.pdf`), pdf]);
  }
  return files;
}

// ═════════════════════════════════════════════════════════════════════════
// v3.7.0 (Paket nachzuege, GitHub #35) — Sonstige Gutschrift mit Notiz
// ═════════════════════════════════════════════════════════════════════════

/**
 * Eigenheim klassisch bekommt im laufenden Stromvertrag eine Kulanzgutschrift
 * (Bonusart `sonstige` mit Notiz) — nach der letzten Jahresrechnung, damit die
 * erfassten Rechnungen und ihre Prüfung bleiben, wie sie sind. Die Kachel
 * „Kosten“ zeigt sie als eigene Zeile, der Saldo rechnet sie ein.
 */
function sonstigeGutschrift(p) {
  const c = p.utilities.strom.contracts.find(x => x.id === 'c_strom_online');
  if (!c) throw new Error(`${p.id}: Stromvertrag für die Gutschrift fehlt`);
  const last = Math.max(...p.utilities.strom.bills.filter(b => b.contract_id === c.id || b.meter_id === c.meter_id).map(b => +toDate(b.period_to)));
  const date = '2026-02-16';
  if (+toDate(date) <= last || date > END) throw new Error(`${p.id}: Gutschrift muss nach der letzten Rechnung und vor dem Datenende liegen`);
  c.bonuses = [...(c.bonuses ?? []), { credit_date: date, amount_eur: 25.0, type: 'sonstige', label: 'Kulanz für die verspätete Jahresabrechnung' }];
}

// ── Zusammenbau ──────────────────────────────────────────────────────────

function backup(p) {
  const utilities = {};
  for (const u of UTILITIES) {
    utilities[u] = {};
    for (const pot of POTS) utilities[u][pot] = p.utilities[u]?.[pot] ?? [];
  }
  return {
    backup_version: '3.0',
    app_version: PERSONA_VERSION,
    exported_at: EXPORTED_AT,
    meta: { schema_version: SCHEMA, migrated_at: EXPORTED_AT, log: [{ step: 'persona-seed', persona: p.id, version: PERSONA_VERSION }] },
    temperatures: TEMPS_RAD,   // v3.13.0 (Paket sonne, C2) — mit Einstrahlung
    settings: p.settings,
    reminders: p.reminders,
    recommendations_dismissed: [],
    attachments: [],
    tenancies: p.tenancies,
    tenancy_statements: p.tenancy_statements,
    market_prices: p.market_prices ?? [],
    ev_sessions: p.ev_sessions ?? [],
    // v3.3.0 (F1021) — Viertelstundenreihen (Index + Reihen wie im Backup)
    intervals: p.intervals?.index ?? { series: [], samples: {} },
    interval_files: p.intervals?.files ?? {},
    // v3.4.0 (F1024) — Verlauf erledigter Hinweise; v3.5.0 (N1026) mit erfundenen Namen
    activity: p.activity ?? [],
    // v3.6.0 — Personenverzeichnis (withPeople)
    people: p.people,
    // v3.7.0 — Posteingang (die Beispielhaushalte bringen keine Post mit, das Schaufenster schon)
    inbox: p.inbox ?? [],
    // v3.13.0 (Paket vertrag) — Auszahlungen der Einspeisung (die Beispielhaushalte bringen keine mit)
    feed_in_payouts: p.feed_in_payouts ?? [],
    // v3.14.0 — Stände aus Home Assistant, die im Beispielhaushalt warten (IngestHold): ein Beispiel bringt keine mit
    ingest_held: [],
    // v3.5.0 (N1026) — nur für DemoDataAligner (Stichtag relativ zu heute), wird nicht eingespielt
    ...(p.demoAlign ? { demo_align: p.demoAlign } : {}),
    utilities,
  };
}

/** Texte der übersetzbaren Felder (wie DemoDataTranslatorTest sie sammelt). */
function texts(node, out = new Set()) {
  if (Array.isArray(node)) node.forEach(v => texts(v, out));
  else if (node && typeof node === 'object') {
    for (const [k, v] of Object.entries(node)) {
      if (typeof v === 'string' && TEXT_FIELDS.includes(k) && v.trim() !== '') out.add(v);
      else if (v && typeof v === 'object') texts(v, out);
    }
  }
  return out;
}

/**
 * v3.5.0 (N1026) — Texte im Verlauf, die DemoDataTranslator übersetzt: Notiz,
 * Titel ohne Katalogschlüssel (ausgeblendete Empfehlung) und die Bausteine
 * `title`, `label`, `meter` in `params` (Firmennamen bleiben).
 */
function activityTexts(entries, out = new Set()) {
  for (const e of entries) {
    if (e.note) out.add(e.note);
    if (!e.title_key && e.title) out.add(e.title);
    for (const k of ['title', 'label', 'meter']) if (typeof e.params?.[k] === 'string' && e.params[k] !== '') out.add(e.params[k]);
  }
  return out;
}

/** Eckwerte je Kalenderjahr (nur zur Kontrolle beim Bauen). */
function yearly(s) {
  const out = {};
  for (const y of ['2024', '2025']) out[y] = Math.round(sum(s, `${y}-01-01`, `${+y + 1}-01-01`));
  return out;
}

/* v3.15.0 (N1027) — Varianten für den Vergleich alt gegen neu („gleich“): Fälle, die kein Beispielhaushalt
   erreicht, abgeleitet aus den erzeugten Dateien. Keine Beispielhaushalte für Nutzer: Der Einrichtungsassistent
   und die Demo kennen sie nicht, und nichts davon liegt im Repo. Jede Variante ändert wenige Felder, alles andere
   bleibt wie im Ausgangshaushalt.
     node tools/build-personas.mjs --variante <name> <ausgabe.json>
   grundversorgung  Schaufenster, Strom- und Gasvertrag 2026 in der Grundversorgung (supply_kind basic)
   messentgelt      Schaufenster, Hauptzähler Strom als intelligentes Messsystem, eine Rechnung 2026 mit Messentgelt
   pv-2025          Wärmepumpe und PV, die Anlage ging am 01.03.2025 in Betrieb
   posteingang-abschlaege  Schaufenster, das Beispieldokument ohne Vertrag zugeordnet, Abschläge als ein Eintrag gelesen */
const VARIANTEN = {
  grundversorgung: () => {
    const d = JSON.parse(readFileSync(DEMO_FILE, 'utf8'));
    for (const [u, id] of [['strom', 'c_strom_004'], ['gas', 'c_gas_004']]) {
      const c = d.utilities[u].contracts.find(x => x.id === id);
      if (!c) throw new Error(`Variante grundversorgung: Vertrag ${id} fehlt`);
      c.supply_kind = 'basic';
    }
    return d;
  },
  messentgelt: () => {
    const d = JSON.parse(readFileSync(DEMO_FILE, 'utf8'));
    const s = d.utilities.strom;
    const m = s.meters.find(x => x.id === 'm_strom_main');
    if (!m) throw new Error('Variante messentgelt: Zähler m_strom_main fehlt');
    m.metering_device = 'imsys';
    s.bills.push({ id: 'b_variante_messentgelt', meter_id: 'm_strom_main', period_from: '2026-01-01', period_to: '2026-04-30',
      issued_on: '2026-05-20', kind: 'interim', contract_id: 'c_strom_004',
      invoice: { energy_kwh: 1100, amount_eur: 420, advances_paid_eur: 480, result_eur: -60 },
      items: [{ label: 'Messstellenbetrieb', amount_eur: 60, kind: 'metering', basis: 'gross' }],
      co2: null, note: '', attachment_ids: [], created_at: '2026-05-21T10:00:00+02:00' });
    return d;
  },
  'pv-2025': () => {
    const d = JSON.parse(readFileSync(join(OUT_DIR, 'eigenheim-modern.json'), 'utf8'));
    const m = d.utilities.pv_erzeugung.meters.find(x => x.commissioned_on);
    if (!m) throw new Error('Variante pv-2025: Erzeugungszähler mit Inbetriebnahme fehlt');
    m.commissioned_on = '2025-03-01';
    return d;
  },
  // v3.15.0 (Paket T4, E74 F6) — die Rechnung im Posteingang ohne Vertrag zugeordnet: So entsteht „Vertrag aus der
  // Rechnung“ mit den gezahlten Abschlägen. Gelesen als ein Eintrag 125 € („6 × 125,00 €“), die genannte Summe 1.500 €
  // geht mit der Rechnung auf (951,46 € − 1.500 € = Guthaben 548,54 €): Die Summe gilt, 125 € je Monat.
  'posteingang-abschlaege': () => {
    const d = JSON.parse(readFileSync(DEMO_FILE, 'utf8'));
    const e = (d.inbox ?? []).find(x => x.type === 'invoice');
    const meter = (d.utilities.gas?.meters ?? []).find(m => (m.devices ?? []).some(v => v.serial === 'G-2024-998'));
    if (!e || !meter) throw new Error('Variante posteingang-abschlaege: Beispieldokument oder Gaszähler fehlt');
    const s = inboxSample();
    s.fields.advances_paid = { value: [{ amount: '125,00', date: null, quote: 'Abschläge Januar bis Juni 2025: 6 × 125,00 €', page: 2 }],
      quote: null, page: null };
    const text = s.pages.map(lines => lines.map(l => l.text).join('\n'));
    const checked = JSON.parse(execFileSync('php', [join(ROOT, 'tools', 'inbox-sample.php')],
      { input: JSON.stringify({ type: 'invoice', pages: text, fields: s.fields }), encoding: 'utf8' }));
    e.extraction.fields = checked.fields;
    e.extraction.flags = checked.flags;
    e.assignment = { utility: 'gas', meter_id: meter.id, contract_id: null };
    return d;
  },
};
const VARIANTE = process.argv.indexOf('--variante');
if (VARIANTE >= 0) {
  const [name, out] = process.argv.slice(VARIANTE + 1, VARIANTE + 3);
  if (!VARIANTEN[name] || !out) {
    console.error(`Aufruf: --variante <${Object.keys(VARIANTEN).join('|')}> <ausgabe.json>`);
    process.exit(2);
  }
  writeFileSync(out, JSON.stringify(VARIANTEN[name](), null, 4) + '\n');
  process.exit(0);
}

const translations = readJson('demo-data/translations.json').strings ?? {};
const missing = new Set();
let changed = 0;
if (!CHECK) mkdirSync(OUT_DIR, { recursive: true });
for (const build of [mieterin, etwFernwaerme, eigenheimKlassisch, eigenheimModern, wohnungBalkonkraftwerk]) {
  const p = build();
  if (p.id === 'eigenheim-klassisch') abrechnungKlassisch(p);   // v3.6.0 (Paket abrechnung)
  if (p.id === 'eigenheim-klassisch') sonstigeGutschrift(p);   // v3.7.0 (Paket nachzuege)
  withPeople(p.id, p);   // v3.6.0 — Personen und Zuständigkeiten
  withReferenceValues(p);   // v3.6.0 (Paket einpers) — Vergleichswerte der Einordnung
  withResponsibilities(p.id, p);   // v3.7.0 (Paket zustaendig) — Zuständig an Zähler und Vertrag
  const payload = backup(p);
  // Werte je Viertelstunde in einer Zeile (35.040 Zahlen je Reihe), der Rest eingerückt
  const compact = {};
  for (const [id, f] of Object.entries(payload.interval_files)) { compact[id] = JSON.stringify(f.values); f.values = `@@VALUES:${id}@@`; }
  const json = JSON.stringify(payload, null, 4).replace(/"@@VALUES:([^@]+)@@"/g, (_, id) => compact[id]) + '\n';
  const file = join(OUT_DIR, `${p.id}.json`);
  const same = existsSync(file) && readFileSync(file, 'utf8') === json;
  if (CHECK) {
    if (!same) { console.error(`✗ ${p.id}: weicht vom Generator ab`); changed++; }
  } else if (!same) {
    writeFileSync(file, json);
    changed++;
  }
  // v3.14.0 (Nachtrag A2, W2-48) — Testfälle zur Stärke des Abgleichs, aus den Gasständen des Beispiel-Gashauses
  if (p.id === 'eigenheim-klassisch') {
    const fx = join(ROOT, 'tests', 'fixtures', 'baseline-strength', 'cases.json');
    const fj = baselineCasesJson(baselineCases(payload.utilities.gas));
    const fsame = existsSync(fx) && readFileSync(fx, 'utf8') === fj;
    if (CHECK) {
      if (!fsame) { console.error('✗ tests/fixtures/baseline-strength/cases.json: weicht vom Generator ab'); changed++; }
    } else if (!fsame) {
      mkdirSync(dirname(fx), { recursive: true });
      writeFileSync(fx, fj);
      changed++;
    }
  }
  // v3.15.0 (F1052) — Wahrheit des Balkonkraftwerks aus dem Stundenmodell (gegen den Zirkelschluss)
  if (p.truth) {
    const fx = join(ROOT, 'tests', 'fixtures', 'plug-in-truth', `${p.id}.json`);
    const fj = plugInTruthJson(p);
    const fsame = existsSync(fx) && readFileSync(fx, 'utf8') === fj;
    if (CHECK) {
      if (!fsame) { console.error(`✗ tests/fixtures/plug-in-truth/${p.id}.json: weicht vom Generator ab`); changed++; }
    } else if (!fsame) {
      mkdirSync(dirname(fx), { recursive: true });
      writeFileSync(fx, fj);
      changed++;
    }
  }
  for (const t of texts({ utilities: payload.utilities, reminders: payload.reminders, tenancies: payload.tenancies, tenancy_statements: payload.tenancy_statements })) {
    if (!translations[t]) missing.add(t);
  }
  for (const t of activityTexts(payload.activity)) if (!translations[t]) missing.add(t);
  const eck = Object.entries(p.summary).map(([k, s]) => `${k} ${JSON.stringify(yearly(s))}`).join(' · ');
  console.log(`${p.id}: ${START} … ${END} — ${eck}`);
}
{
  // v3.5.0 (N1026) — Schaufenster: nur die Ergänzungen, Rest byte-gleich
  const d = showcase();
  abrechnungShowcase(d);   // v3.6.0 (Paket abrechnung)
  withPeople('showcase', d);   // v3.6.0 — Personen und Zuständigkeiten
  withResponsibilities('showcase', d);   // v3.7.0 (Paket zustaendig)
  const inboxFiles = inboxShowcase(d);   // v3.7.0 (Paket posteingang) — Beispieldokument im Posteingang
  const respFiles = showcaseResponsibilityFiles();
  // v3.7.0 (Paket interpolation) — Zähler mit dünnen Ablesungen; auf gas/meters.json
  // liegt schon die Zuständigkeit, angehängt wird an deren Ergebnis
  const textOf = (file) => respFiles.find(([f]) => f === file)?.[1] ?? readFileSync(file, 'utf8');
  const sparseFiles = sparseShowcase(d, textOf);
  // v3.9.0 (Paket messkonzepte) — Wärmepumpe mit Doppeltarifzähler hinter dem Hauptzähler, Zählwerke mit OBIS
  const textOf2 = (file) => sparseFiles.find(([f]) => f === file)?.[1] ?? textOf(file);
  const conceptFiles = messkonzeptShowcase(d, textOf2);
  // v3.11.0 (Paket doku) — Sonderkündigung, Gebührenbescheid, widersprüchlicher Vertrag
  const textOf3 = (file) => conceptFiles.find(([f]) => f === file)?.[1] ?? textOf2(file);
  const rightsFiles = rightsShowcase(d, textOf3);
  // v3.12.0 (m4b) — Angaben für Briefe: Absender im Haushalt, Anschrift und Nummern an den laufenden Verträgen
  const textOf4 = (file) => rightsFiles.find(([f]) => f === file)?.[1] ?? textOf3(file);
  const letterFiles = lettersShowcase(d, textOf4);
  // v3.15.0 (C1, F9) — Preise ab 01.01.2027: nur Gas behält den Hinweis „Preis ab 01.01. fehlt“
  const textOf5 = (file) => letterFiles.find(([f]) => f === file)?.[1] ?? textOf4(file);
  const priceFiles = newYearPricesShowcase(d, textOf5);
  const payoutFiles = payoutsShowcase(d);   // v3.13.0 (Paket vertrag) — Auszahlungen der Einspeisung
  const later = [...sparseFiles, ...conceptFiles, ...rightsFiles, ...letterFiles, ...priceFiles];
  const notIn = (...groups) => ([f]) => !groups.some(g => g.some(([s]) => s === f));
  // Backup und Verzeichnisform (cp -R demo-data …) führen dieselben Töpfe (DemoServiceTest)
  const files = [
    ...respFiles.filter(([f]) => !later.some(([s]) => s === f)),   // v3.7.0 — Zuständig in der Verzeichnisform
    ...inboxFiles.filter(notIn(letterFiles, priceFiles)),
    ...sparseFiles.filter(notIn(conceptFiles, rightsFiles, letterFiles, priceFiles)),
    ...conceptFiles.filter(notIn(rightsFiles, letterFiles, priceFiles)),
    ...rightsFiles.filter(notIn(letterFiles, priceFiles)),
    ...letterFiles.filter(notIn(priceFiles)),
    ...priceFiles,
    ...payoutFiles,
    [DEMO_FILE, showcaseJson(d)],
    [join(ROOT, 'demo-data', 'reminders.json'), JSON.stringify(d.reminders, null, 4) + '\n'],
    [join(ROOT, 'demo-data', 'activity.json'), JSON.stringify(d.activity, null, 4) + '\n'],
    [join(ROOT, 'demo-data', 'people.json'), JSON.stringify(d.people, null, 4) + '\n'],   // v3.6.0
    [join(ROOT, 'demo-data', 'temperatures.json'), tempsDirJson(d.temperatures)],   // v3.13.0 (Paket sonne, C2) — mit Einstrahlung
    ...Object.entries(d.utilities).filter(([, b]) => b.bills?.length)
      .map(([k, b]) => [join(ROOT, 'demo-data', k, 'bills.json'), JSON.stringify(b.bills, null, 4) + '\n']),
  ];
  for (const [file, json] of files) {
    // v3.7.0 — das Beispiel-PDF ist binär: Bytes vergleichen
    const same = existsSync(file) && (Buffer.isBuffer(json) ? readFileSync(file).equals(json) : readFileSync(file, 'utf8') === json);
    if (CHECK) {
      if (!same) { console.error(`✗ ${file.slice(ROOT.length + 1)}: weicht vom Generator ab`); changed++; }
    } else if (!same) {
      mkdirSync(dirname(file), { recursive: true });
      writeFileSync(file, json);
      changed++;
    }
  }
  for (const t of texts({ utilities: d.utilities, reminders: d.reminders })) if (!translations[t]) missing.add(t);
  for (const t of activityTexts(d.activity)) if (!translations[t]) missing.add(t);
  console.log(`showcase: ${d.activity.length} Einträge im Verlauf, Rechnungen ${Object.values(d.utilities).reduce((n, b) => n + (b.bills?.length ?? 0), 0)}`);
}
{
  // Demohaus D1 — demo-data/demohaus/: Sicherung, Statistik für Home Assistant, Ladevorgänge für evcc, Wahrheit
  const p = demohaus();
  withPeople(p.id, p);
  withResponsibilities(p.id, p);
  const payload = backup(p);
  payload.app_version = '3.14.0';   // Version, mit der das Demohaus kam
  payload.exported_at = stamp(END_EXCL, '00:05');   // der letzte Stand ist der um 0 Uhr nach dem letzten Tag
  payload.meta = { ...payload.meta, migrated_at: payload.exported_at, log: [{ step: 'persona-seed', persona: p.id, version: payload.app_version }] };
  payload.temperatures = Object.fromEntries(Object.entries(TEMPS_RAD).filter(([day]) => day <= END));
  payload.demohaus_regeln = DEMOHAUS_REGELN;   // Nachtrag C — nur für „ausrichten“, wird nicht eingespielt
  for (const [file, json] of demohausFiles(p, payload)) {
    const same = existsSync(file) && readFileSync(file, 'utf8') === json;
    if (CHECK) {
      if (!same) { console.error(`✗ ${file.slice(ROOT.length + 1)}: weicht vom Generator ab`); changed++; }
    } else if (!same) {
      mkdirSync(dirname(file), { recursive: true });
      writeFileSync(file, json);
      changed++;
    }
  }
  // übersetzt werden auch die Namen der Statistik, der Geräte im Energie-Dashboard und Ladepunkt und Fahrzeug in evcc
  // Nachtrag C — dazu die Notizen der Abrechnungen, die „ausrichten“ nachlegt (jede Form)
  // (Jahresabrechnungen immer mit neuem Abschlag, Schlussrechnungen ohne)
  const notizen = DEMOHAUS_REGELN.rechnungen.flatMap(x => ['Guthaben', 'Nachzahlung'].flatMap(k =>
    [`${x.notiz} — ${k}, Abschlag angepasst`, ...(x.schluss ? [`${x.schluss} — ${k}`] : [])]));
  // Nachtrag E — und die erfundenen Versorger (übersetzt nur „ausrichten“; die App lässt Firmennamen stehen)
  const versorger = Object.values(payload.utilities).flatMap(u => (u.contracts ?? []).map(c => c.provider)).filter(Boolean);
  const extra = [...Object.values(DEMOHAUS_METERS).map(m => m.name), ...demohausEnergyPrefs().device_consumption.map(x => x.name), DEMOHAUS_LOADPOINT, DEMOHAUS_VEHICLE,
    ...new Set(notizen), ...new Set(versorger)];
  for (const t of [...texts({ utilities: payload.utilities, reminders: payload.reminders }), ...activityTexts(payload.activity), ...extra]) {
    if (!translations[t]) missing.add(t);
  }
  const eck = Object.entries(p.truth).map(([k, v]) => {
    const year = (y) => { let s = 0; v.forEach((x, i) => { if (addDays(START, i).startsWith(y)) s += x; }); return Math.round(s / 1000); };
    return `${k} ${JSON.stringify({ 2024: year('2024'), 2025: year('2025') })}`;
  }).join(' · ');
  console.log(`demohaus: ${START} … ${END} — ${eck} · Ladevorgänge ${p.evcc.length}`);
}
if (missing.size) {
  console.warn(`\nOhne Übersetzung in demo-data/translations.json (${missing.size}):`);
  for (const t of missing) console.warn(`  ${t}`);
}
if (CHECK && changed) process.exit(1);
// (den Wortlaut bei --check lesen Werkzeuge mit, er bleibt; er gilt auch für die Testfälle zum Abgleich)
console.log(CHECK ? 'Beispielhaushalte und Schaufenster aktuell.'
  : `${changed} Datei(en) geschrieben (demo-data/personas/, demo-data/demohaus/, Ergänzungen des Schaufensters, tests/fixtures/baseline-strength/).`);
