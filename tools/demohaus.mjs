#!/usr/bin/env node
/* =========================================================================
   tools/demohaus.mjs — Demohaus (W2-106, D1): die Daten des Demohauses auf
   heute ausrichten und gegen laufende Dienste prüfen. Node 22 oder neuer,
   keine Pakete (der Einrichter des Demohauses läuft ohne PHP).

     node tools/demohaus.mjs ausrichten --heute 2026-12-08 --aus demo-data/demohaus
                                        [--sprache de|en] [--nach <ordner>] [--uebersetzungen <datei>]
     node tools/demohaus.mjs pruefen --et http://127.0.0.1:8080 [--aus <ordner>]
                                     [--ha http://127.0.0.1:8123 --ha-token <token>] [--evcc http://127.0.0.1:7070]

   Die Quelle ist demo-data/demohaus/ (tools/build-personas.mjs, Persona
   „demohaus“): truth.json (Tageswerte je Zähler), energietracker.json
   (Sicherung), homeassistant.json (Statistik je Stunde, Energie-Einstellungen),
   evcc.json (Ladevorgänge), viertelstunden.json (Viertelstunden des letzten
   Jahrs und Börsenpreise, Quelle der Viertelstunden im Energietracker).

   ausrichten (Nachtrag B, Entscheidung F1) — die Jahreszeit bleibt:
     1. um so viele ganze Jahre (gleicher Kalendertag), dass der letzte Tag mit
        Werten nicht nach gestern liegt;
     2. danach jeden Tag bis gestern aus demselben Kalendertag des Vorjahres
        (wie DemoDataAligner), in der Wahrheit, und alle Fassungen daraus:
        Stunden und Viertelstunden nach der Uhrzeit des Tags in Europe/Berlin
        (eine Uhrzeit, die es am Zieltag nicht gibt, geht in dieselbe der Stunde
        danach, die doppelte im Herbst teilt sich den Wert — die Summe jedes Tags
        bleibt), Ladevorgänge zur selben Uhrzeit, Stände laufen weiter,
        Temperaturen vom Vorjahrestag. Ein 29. Februar kommt aus dem 28., ein
        29. Februar der Quelle fällt weg, wenn das Zieljahr keinen hat.
     Verträge, Rechnungen, Verlauf und Personen wandern um die ganzen Jahre,
     Börsenpreise je Monat ebenso (gleiche Monate, nur das Jahr ändert sich;
     Monate danach aus dem Vorjahresmonat). Termine und ihr Verlauf wandern wie
     beim Demo-Import der App (DemoDataAligner): Der früheste aktive Termin ist
     seit sieben Tagen fällig, erledigt-am liegt nie nach heute. Viertelstunden
     (Nachtrag B, F3) bekommt die Sicherung wie beim Demo-Import für die letzten
     Monate (Tagesfilm: vom Ersten des vorvorigen Monats bis gestern) und für das
     ganze Vorjahr von heute (Flexibilität). Der letzte Stand im
     Energietracker steht auf heute 0 Uhr. Nachtrag C — Verträge, Fristen und
     Rechnungen an jedem Tag aktuell, nach `demohaus_regeln` der Sicherung (wird
     nicht eingespielt): jedes abgeschlossene Abrechnungsjahr (Kalenderjahr)
     bekommt seine Rechnung aus den Ständen, gerechnet wie die Rechnungen des
     Generators (settle/waterSettle), mit gebuchter Rück- oder Nachzahlung und
     neuem Abschlag; ein Vertrag ohne Verlängerung seine Schlussrechnung; das
     Laufzeitende des Haushaltsvertrags liegt so, dass die Kündigungsfrist 1 bis
     2 Monate voraus liegt, der Wärmepumpenvertrag verlängert sich um je ein
     Jahr, sobald sein Kündigungstag vorbei ist. Mit `--sprache en` (oder einer
     anderen Sprache der Übersetzungen) Texte aus demo-data/translations.json wie
     DemoDataTranslator, dazu Namen der Statistik, Geräte, Ladepunkt und Fahrzeug.

   pruefen — gleicht ab: Monatsmengen der letzten 12 Monate (und des laufenden)
     je Zähler im Energietracker = Statistik in Home Assistant (`--ha`, sonst die
     Datei aus `--aus`); Ladevorgänge je Monat in evcc (`--evcc`, sonst die Datei)
     = Wallbox im Energietracker; Saldo je Vertrag im Energietracker = Sensor der
     Integration (nur mit `--ha`). Ausgabe ✓/✗ je Prüfung, Exit 1 bei Abweichung.
   ========================================================================= */

import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

export const TZ = 'Europe/Berlin';
export const DATEIEN = ['truth.json', 'energietracker.json', 'homeassistant.json', 'evcc.json'];
/** Nur Quelle, nicht Ausgabe: die Viertelstunden gehen beim Ausrichten in die Sicherung. */
export const QUELLE_VIERTELSTUNDEN = 'viertelstunden.json';
const H = 3600e3, Q = 900e3;

// ── Datum und Ortszeit ───────────────────────────────────────────────────

const isDate = (s) => typeof s === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(s);
export function addDays(d, n) { const t = new Date(d + 'T12:00:00Z'); t.setUTCDate(t.getUTCDate() + n); return t.toISOString().slice(0, 10); }
export const daysBetween = (a, b) => Math.round((Date.parse(b + 'T12:00:00Z') - Date.parse(a + 'T12:00:00Z')) / 86400e3);
const pad = (n) => String(n).padStart(2, '0');
/** Jahre addieren; der 29. Februar wird in einem Jahr ohne ihn zum 28. (wie DemoDataAligner::addYears). */
export function addYears(d, n) {
  const y = +d.slice(0, 4) + n, m = +d.slice(5, 7);
  const max = new Date(Date.UTC(y, m, 0)).getUTCDate();
  return `${String(y).padStart(4, '0')}-${d.slice(5, 7)}-${pad(Math.min(+d.slice(8, 10), max))}`;
}
/** Ganze Jahre, um die `to` wandert: der späteste gleiche Kalendertag, der nicht nach `gestern` liegt. */
export function jahreBis(to, gestern) {
  let k = +gestern.slice(0, 4) - +to.slice(0, 4);
  while (addYears(to, k) > gestern) k--;
  while (addYears(to, k + 1) <= gestern) k++;
  return k;
}
function* tage(from, to) { for (let d = from; d <= to; d = addDays(d, 1)) yield d; }

const DTF = new Intl.DateTimeFormat('en-CA', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit',
  hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });
/** Ortszeit eines Zeitpunkts (ms): Tag, Stunde, Minute, Sekunde und Versatz in Minuten. */
export function local(ms) {
  const p = Object.fromEntries(DTF.formatToParts(new Date(ms)).map(x => [x.type, x.value]));
  const date = `${p.year}-${p.month}-${p.day}`;
  const wall = Date.UTC(+p.year, +p.month - 1, +p.day, +p.hour, +p.minute, +p.second);
  return { date, hour: +p.hour, minute: +p.minute, second: +p.second, off: Math.round((wall - Math.floor(ms / 1000) * 1000) / 60000) };
}
/** Zeitpunkt (ms) einer Uhrzeit am Tag `date` in Ortszeit; in der Lücke der Sommerzeit die Uhrzeit danach, doppelt die erste. */
export function wallToMs(date, h = 0, m = 0, s = 0) {
  const wall = Date.UTC(+date.slice(0, 4), +date.slice(5, 7) - 1, +date.slice(8, 10), h, m, s);
  for (const off of [120, 60]) {
    const ms = wall - off * 60000;
    const l = local(ms);
    if (l.date === date && l.hour === h && l.minute === m && l.second === s) return ms;
  }
  return wall - 60 * 60000;
}
const offStr = (off) => `${off < 0 ? '-' : '+'}${pad(Math.floor(Math.abs(off) / 60))}:${pad(Math.abs(off) % 60)}`;
/** „JJJJ-MM-TTThh:mm:ss+01:00“ (Trenner wählbar, evcc speichert mit Leerzeichen). */
export function isoLocal(ms, sep = 'T') { const l = local(ms); return `${l.date}${sep}${pad(l.hour)}:${pad(l.minute)}:${pad(l.second)}${offStr(l.off)}`; }
const DAYS = new Map();
/**
 * Plätze eines Tags in Ortszeit zu `step` Minuten (60: 23, 24 oder 25 Stunden; 15: 92, 96 oder 100 Viertelstunden):
 * Beginn (ms) und Uhrzeit als Minute des Tags.
 */
export function dayInfo(date, step = 60) {
  const key = `${date}|${step}`;
  let d = DAYS.get(key);
  if (!d) {
    const a = wallToMs(date), b = wallToMs(addDays(date, 1));
    const starts = [];
    for (let t = a; t < b; t += step * 60e3) starts.push(t);
    d = { starts, labels: starts.map(t => { const l = local(t); return l.hour * 60 + l.minute; }) };
    DAYS.set(key, d);
  }
  return d;
}
export const dayHours = (date) => dayInfo(date).starts;
/** Zeitstempel mit Versatz oder Z: Tag über `fn` (Tag → Tag), gleiche Ortszeit, Versatz des neuen Tags. */
function shiftStamp(s, fn) {
  const m = /^(\d{4}-\d{2}-\d{2})([T ])(\d{2}):(\d{2})(?::(\d{2}))?(\.\d+)?(Z|[+-]\d{2}:?\d{2})$/.exec(s);
  if (!m) return s;
  if (m[7] === 'Z') {   // UTC: auf die Ortszeit umrechnen, verschieben, wieder UTC
    const l = local(Date.parse(s));
    return new Date(wallToMs(fn(l.date), l.hour, l.minute, l.second)).toISOString().replace('.000Z', 'Z');
  }
  const ms = wallToMs(fn(m[1]), +m[3], +m[4], +(m[5] ?? 0));
  const out = isoLocal(ms, m[2]);
  return m[5] === undefined ? out.slice(0, 16) + out.slice(19) : out;
}
const dmy = (d) => `${d.slice(8, 10)}.${d.slice(5, 7)}.${d.slice(0, 4)}`;
const ymd = (s) => `${s.slice(6, 10)}-${s.slice(3, 5)}-${s.slice(0, 2)}`;
const byDays = (delta) => (d) => addDays(d, delta);
const byYears = (k) => (d) => addYears(d, k);

/**
 * Ein Text mit Datum, der Tag über `fn` (oder um `fn` Tage): Tag, Zeitstempel, Vorkommen eines Hinweises
 * (`…@JJJJ-MM-TT`), Kennung „Abrechnung erwartet“ (`bill_expected-…-JJJJ-MM-TT`), Kennung einer Ablesung wie die App
 * sie vergibt (`JJJJMMTT-…`).
 */
export function shiftText(s, fn) {
  if (typeof fn === 'number') { if (fn === 0) return s; fn = byDays(fn); }
  if (typeof s !== 'string') return s;
  if (isDate(s)) return fn(s);
  if (/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/.test(s)) return shiftStamp(s, fn);
  let m = /^(.*@)(\d{4}-\d{2}-\d{2})$/.exec(s);
  if (m) return m[1] + fn(m[2]);
  m = /^(bill_expected-.+-)(\d{4}-\d{2}-\d{2})$/.exec(s);
  if (m) return m[1] + fn(m[2]);
  m = /^(\d{4})(\d{2})(\d{2})-([0-9a-f]{8})$/.exec(s);
  if (m) return fn(`${m[1]}-${m[2]}-${m[3]}`).replaceAll('-', '') + '-' + m[4];
  return s;
}

// ── Laden und Schreiben ──────────────────────────────────────────────────

export function laden(ordner) {
  const out = {};
  for (const f of DATEIEN) {
    const p = join(ordner, f);
    if (!existsSync(p)) throw new Error(`${p} fehlt`);
    out[f.replace('.json', '')] = JSON.parse(readFileSync(p, 'utf8'));
  }
  // nur in der Quelle (ein ausgerichteter Ordner hat die Viertelstunden schon in der Sicherung)
  const q = join(ordner, QUELLE_VIERTELSTUNDEN);
  if (existsSync(q)) out.viertelstunden = JSON.parse(readFileSync(q, 'utf8'));
  return out;
}
export function schreiben(daten, ordner) {
  mkdirSync(ordner, { recursive: true });
  for (const f of DATEIEN) writeFileSync(join(ordner, f), JSON.stringify(daten[f.replace('.json', '')]) + '\n');
}

// ── Ausrichten ───────────────────────────────────────────────────────────

/** Tage, um die Termine wandern (DemoDataAligner::reminderShift): der früheste aktive ist danach seit 7 Tagen fällig. */
export function reminderShift(reminders, heute) {
  let first = null;
  for (const r of reminders ?? []) {
    if (!r || r.active === false || !isDate(r.next_due)) continue;
    if (first === null || r.next_due < first) first = r.next_due;
  }
  return first === null ? 0 : daysBetween(first, addDays(heute, -7));
}

/** Jeden Text im Baum über `fn` (Tag → Tag); in `title` auch Tage der Form TT.MM.JJJJ. */
function walk(node, fn, key = '') {
  if (Array.isArray(node)) return node.map(v => walk(v, fn, key));
  if (node && typeof node === 'object') {
    const out = {};
    for (const [k, v] of Object.entries(node)) out[k] = walk(v, fn, k);
    return out;
  }
  if (typeof node !== 'string') return node;
  if (key === 'title') return node.replace(/\b(\d{2}\.\d{2}\.\d{4})\b/g, (x) => dmy(fn(ymd(x))));
  return shiftText(node, fn);
}

/** Verlauf zu einem Termin wie DemoDataAligner::alignActivity: um die Spanne der Termine, nichts nach heute. */
function reminderEntry(e, shift, heute) {
  const day = (d) => (isDate(d) ? (addDays(d, shift) > heute ? heute : addDays(d, shift)) : d);
  const stamp = (t) => {
    if (typeof t !== 'string' || t.length < 10) return t;
    const s = shiftStamp(t, byDays(shift));
    return s.slice(0, 10) > heute ? isoLocal(wallToMs(heute, 12)) : s;
  };
  const x = structuredClone(e);
  x.done_on = day(x.done_on);
  x.recorded_at = stamp(x.recorded_at);
  if (x.undone && typeof x.undone === 'object') x.undone.at = stamp(x.undone.at);
  const occ = /^(.*@)(\d{4}-\d{2}-\d{2})$/.exec(String(x.subject?.occurrence ?? ''));
  if (occ) x.subject.occurrence = occ[1] + addDays(occ[2], shift);
  for (const side of ['before', 'after']) {
    for (const f of ['next_due', 'last_done']) {
      const v = x.revert?.[side]?.[f];
      if (!isDate(v)) continue;
      x.revert[side][f] = f === 'last_done' ? day(v) : addDays(v, shift);
    }
  }
  return x;
}

/**
 * Plätze eines Tags ({min: Minute des Tags, value}) auf einen anderen Tag legen, nach der Uhrzeit, in Schritten zu
 * `step` Minuten. `mode` 'sum' (Mengen): Gibt es eine Uhrzeit am Zieltag nicht (Sommerzeit, 2 Uhr), geht ihr Wert in
 * dieselbe Uhrzeit eine Stunde später; gibt es sie zweimal (Herbst), teilen sich beide den Wert — die Summe des Tags
 * bleibt genau. 'copy' (Preise): fehlt die Uhrzeit am Zieltag, fällt sie weg; doppelt gilt derselbe Wert; fehlt sie in
 * der Quelle, gilt der Wert eine Stunde früher.
 */
export function aufTag(items, zielTag, step = 60, mode = 'sum') {
  const wall = new Map();
  for (const it of items) {
    if (mode === 'sum') wall.set(it.min, (wall.get(it.min) ?? 0) + (it.value ?? 0));
    else if (!wall.has(it.min)) wall.set(it.min, it.value);
  }
  const ziel = dayInfo(zielTag, step).labels;
  const count = new Map();
  for (const l of ziel) count.set(l, (count.get(l) ?? 0) + 1);
  if (mode === 'sum') {
    for (const [l, v] of [...wall]) {
      if (count.has(l)) continue;
      const n = (l + 60) % 1440;
      wall.set(n, (wall.get(n) ?? 0) + v);
      wall.delete(l);
    }
  }
  const seen = new Map();
  return ziel.map(l => {
    if (mode !== 'sum') return wall.has(l) ? wall.get(l) : (wall.get((l + 1380) % 1440) ?? null);
    const v = wall.get(l) ?? 0;
    if (count.get(l) === 1) return v;
    const i = seen.get(l) ?? 0;
    seen.set(l, i + 1);
    const first = Math.ceil(v / 2);
    return i === 0 ? first : v - first;
  });
}
/** Stunden ({label: Stunde 0–23, value}) auf einen anderen Tag (aufTag mit Mengen). */
export const stundenAufTag = (hours, zielTag) => aufTag(hours.map(h => ({ min: h.label * 60, value: h.value })), zielTag, 60, 'sum');

/** Tage einer Reihe ab 0 Uhr des Tags `from` (Plätze zu `step` Minuten ab `startIso`): Tag → {offset, labels}. */
function reihenTage(from, startIso, n, step) {
  const out = new Map();
  const t0 = Date.parse(startIso);
  let i = 0;
  for (let d = from; i < n; d = addDays(d, 1)) {
    const info = dayInfo(d, step);
    if (info.starts[0] !== t0 + i * step * 60e3) throw new Error(`Reihe ab ${startIso}: Platz ${i} liegt nicht auf dem Beginn von ${d}`);
    out.set(d, { offset: i, labels: info.labels });
    i += info.starts.length;
  }
  return out;
}
const plaetze = (values, tag) => tag.labels.map((min, j) => ({ min, value: values[tag.offset + j] }));

/** Erster Tag der Viertelstunden im Energietracker wie DemoDataAligner::intervalWindowStart: Erster des vorvorigen Monats. */
export function fensterBeginn(heute) {
  return new Date(Date.UTC(+heute.slice(0, 4), +heute.slice(5, 7) - 3, 1)).toISOString().slice(0, 10);
}

/**
 * Alle Fassungen auf `heute` ausrichten (Nachtrag B): um ganze Jahre, dann bis gestern aus dem Vorjahrestag
 * fortgeschrieben (s. Kopf). `daten` wie laden(); liefert neue Objekte, `jahre`, `fortgeschrieben` (Tage nach dem
 * verschobenen Ende), `terminDelta` (Tage der Termine) und `fenster` (Tage mit Viertelstunden). `strings`:
 * Übersetzungen (deutscher Text → Sprache → Text).
 */
export function ausrichten(daten, heute, { sprache = 'de', strings = {} } = {}) {
  if (!isDate(heute)) throw new Error(`--heute: ${heute} ist kein Tag (JJJJ-MM-TT)`);
  const { truth, energietracker: et, homeassistant: ha, evcc, viertelstunden: vq } = daten;
  const demoAlign = et.demo_align && Object.keys(et.demo_align).length ? Object.keys(et.demo_align) : [];
  if (demoAlign.length) throw new Error(`energietracker.json: demo_align (${demoAlign.join(', ')}) kann dieses Werkzeug nicht ausrichten`);
  const gestern = addDays(heute, -1);
  const jahre = jahreBis(truth.to, gestern);
  const toK = addYears(truth.to, jahre), fromK = addYears(truth.from, jahre);
  /** Quelltag eines Zieltags: derselbe Kalendertag `jahre` zuvor; nach dem verschobenen Ende der Vorjahrestag davon. */
  const quelle = (t) => (t <= toK ? addYears(t, -jahre) : addYears(addYears(t, -1), -jahre));
  const nachJahren = byYears(jahre);
  const terminDelta = reminderShift(et.reminders, heute);
  const tr = (s) => (sprache !== 'de' && typeof s === 'string' ? strings[s]?.[sprache] ?? s : s);
  const zielTage = [...tage(fromK, gestern)];
  const index = new Map([...tage(truth.from, truth.to)].map((d, i) => [d, i]));
  const srcIdx = zielTage.map(t => {
    const i = index.get(quelle(t));
    if (i === undefined) throw new Error(`kein Quelltag für ${t} (${quelle(t)})`);
    return i;
  });

  // Wahrheit: jeder Zieltag trägt den Wert seines Quelltags
  const t2 = { ...truth, from: fromK, to: gestern, meters: Object.fromEntries(Object.entries(truth.meters).map(([k, m]) =>
    [k, { ...m, values: srcIdx.map(i => m.values[i]) }])) };
  const stand = Object.fromEntries(Object.entries(t2.meters).map(([k, m]) => {
    const c = [Math.round(m.counter_start * 1000)];
    for (const v of m.values) c.push(c.at(-1) + v);
    return [k, c];
  }));

  // Viertelstunden: je Zieltag aus dem Quelltag, soweit die Quelle ihn hat (ab dem 1. Januar des Vorjahrs vor ihrem
  // letzten Tag: reicht für das Vorjahr von heute und die letzten Monate, weil gestern höchstens ein Jahr nach dem
  // verschobenen Ende liegt)
  const qZiel = new Map();
  if (vq) {
    const qTage = reihenTage(vq.from, vq.start, vq.series[0].values.length, 15);
    for (const s of vq.series) {
      const m = new Map();
      for (const t of zielTage) { const q = qTage.get(quelle(t)); if (q) m.set(t, aufTag(plaetze(s.values, q), t, 15, 'sum')); }
      qZiel.set(s.key, m);
    }
  }

  // Home Assistant: Stunden je Zieltag; wo es Viertelstunden gibt, die Summe ihrer vier (dieselben Zahlen wie im Energietracker)
  const h2 = { ...ha, energy: structuredClone(ha.energy), statistics: ha.statistics.map(s => {
    const hTage = reihenTage(local(Date.parse(s.start)).date, s.start, s.values.length, 60);
    const qm = qZiel.get(s.statistic_id.replace(/^demohaus:/, ''));
    const values = [];
    for (const t of zielTage) {
      const q = qm?.get(t);
      if (q) for (let j = 0; j < q.length; j += 4) values.push(q[j] + q[j + 1] + q[j + 2] + q[j + 3]);
      else values.push(...aufTag(plaetze(s.values, hTage.get(quelle(t))), t, 60, 'sum'));
    }
    return { ...s, name: tr(s.name), start: new Date(wallToMs(fromK)).toISOString().replace('.000Z', 'Z'), values };
  }) };
  for (const d of h2.energy?.device_consumption ?? []) d.name = tr(d.name);

  // evcc: die Vorgänge des Quelltags zur selben Uhrzeit, Abstecken mit demselben Abstand in Tagen, Zählerstand der
  // Wallbox aus ihren Ständen (laufen weiter)
  const evMeter = et.ev_sessions?.[0]?.meter_id ?? 'm_strom_wallbox';
  const wb = Object.entries(truth.meters).find(([, m]) => m.meter_id === evMeter)?.[0];
  const nachTag = new Map();
  for (const s of evcc.sessions) { const d = s.created.slice(0, 10); if (!nachTag.has(d)) nachTag.set(d, []); nachTag.get(d).push(s); }
  const sessions = [];
  zielTage.forEach((t, i) => {
    let z = wb ? stand[wb][i] : 0;
    for (const s of nachTag.get(quelle(t)) ?? []) {
      const off = daysBetween(s.created.slice(0, 10), s.finished.slice(0, 10));
      const wh = Math.round(s.charged_kwh * 1000);
      sessions.push({ ...s, created: shiftStamp(s.created, () => t), finished: shiftStamp(s.finished, () => addDays(t, off)),
        loadpoint: tr(s.loadpoint), vehicle: tr(s.vehicle), meter_start_kwh: z / 1000, meter_end_kwh: (z + wh) / 1000 });
      z += wh;
    }
  });
  const v2 = { ...evcc, loadpoint: tr(evcc.loadpoint), vehicle: tr(evcc.vehicle), sessions };

  // Sicherung: Verträge, Rechnungen, Verlauf, Personen um die ganzen Jahre; Termine und ihr Verlauf wie beim Demo-Import
  const reminders = (et.reminders ?? []).map(r => {
    const x = structuredClone(r);
    for (const f of ['next_due', 'last_done']) if (isDate(x[f])) x[f] = addDays(x[f], terminDelta);
    if (isDate(x.last_done) && x.last_done > heute) x.last_done = heute;
    return x;
  });
  const activity = (et.activity ?? []).map(e => (e?.subject?.kind === 'reminder'
    ? reminderEntry(e, terminDelta, heute)
    : (() => { const x = walk(e, nachJahren); if (isDate(x.done_on) && x.done_on > heute) x.done_on = heute; return x; })()));
  const ohne = ['reminders', 'activity', 'temperatures', 'market_prices', 'ev_sessions', 'settings', 'demo_align', 'intervals', 'interval_files',
    'demohaus_regeln'];
  const e2 = walk(Object.fromEntries(Object.entries(et).filter(([k]) => !ohne.includes(k))), nachJahren);
  e2.exported_at = isoLocal(wallToMs(heute, 0, 5));   // der letzte Stand ist der von heute 0 Uhr
  if (e2.meta) e2.meta.migrated_at = e2.exported_at;
  e2.reminders = reminders;
  e2.activity = activity;
  // Stände: täglich vom ersten Tag bis heute (0 Uhr), Kennung wie der Generator
  for (const [k, m] of Object.entries(truth.meters)) {
    const u = e2.utilities[m.utility];
    const tpl = (et.utilities[m.utility]?.readings ?? []).find(r => r.meter_id === m.meter_id) ?? {};
    const own = [...tage(fromK, heute)].map((date, i) => ({
      id: `${date.replaceAll('-', '')}-${createHash('sha256').update(`demohaus|reading|${k}|${date}`).digest('hex').slice(0, 8)}`,
      meter_id: m.meter_id, device_id: tpl.device_id, date, counter: stand[k][i] / 1000, price_cents: null, note: tpl.note ?? '',
      is_estimated: false, is_future: false, ...(tpl.source ? { source: tpl.source } : {}),
    }));
    u.readings = [...(u.readings ?? []).filter(r => r.meter_id !== m.meter_id), ...own];
  }
  // Nachtrag C — Rechnungen der abgeschlossenen Abrechnungsjahre aus den Ständen, Laufzeiten nachgeführt
  const nachgelegt = regelnAnwenden(e2, et.demohaus_regeln, { heute, stand, fromK, truth });
  // Temperaturen: jeder Tag bis gestern vom Quelltag
  const temps = et.temperatures ?? {};
  const firstTemp = Object.keys(temps).sort()[0];
  e2.temperatures = {};
  if (firstTemp) for (const t of tage(addYears(firstTemp, jahre), gestern)) { const v = temps[quelle(t)]; if (v) e2.temperatures[t] = v; }
  // Börsenpreise je Monat: gleiche Monate, das Jahr um `jahre`; danach bis zum Monat von gestern der Vorjahresmonat
  if (et.market_prices && typeof et.market_prices === 'object' && !Array.isArray(et.market_prices)) {
    const months = new Map(Object.entries(et.market_prices.months ?? {}).map(([ym, v]) => [`${+ym.slice(0, 4) + jahre}-${ym.slice(5)}`, v]));
    let last = [...months.keys()].sort().at(-1);
    while (last && last < gestern.slice(0, 7)) {
      const next = new Date(Date.UTC(+last.slice(0, 4), +last.slice(5, 7), 1)).toISOString().slice(0, 7);
      const prev = `${+next.slice(0, 4) - 1}-${next.slice(5)}`;
      if (!months.has(prev)) break;
      months.set(next, months.get(prev));
      last = next;
    }
    e2.market_prices = { ...et.market_prices, months: Object.fromEntries([...months].sort(([a], [b]) => (a < b ? -1 : 1))),
      imported_at: shiftText(et.market_prices.imported_at, nachJahren) };
  } else if (et.market_prices !== undefined) e2.market_prices = et.market_prices;
  e2.settings = { ...structuredClone(et.settings ?? {}), language: sprache };
  e2.ev_sessions = sessions.map(s => {
    const created = s.created.replace(' ', 'T'), finished = s.finished.replace(' ', 'T');
    // Kennung wie EvccService (Beginn und Ladepunkt): „Von evcc übernehmen“ findet dieselben Vorgänge
    return { id: 'evs_' + createHash('sha1').update(`${created}|${s.loadpoint}`).digest('hex').slice(0, 12), meter_id: evMeter,
      created, finished, date: finished.slice(0, 10), loadpoint: s.loadpoint, vehicle: s.vehicle, charged_kwh: s.charged_kwh,
      solar_pct: s.solar_percentage, price_eur: s.price, price_per_kwh: s.price_per_kwh, meter_start: s.meter_start_kwh,
      meter_stop: s.meter_end_kwh, source: 'evcc' };
  });

  // Viertelstunden im Energietracker wie beim Demo-Import (DemoDataAligner): vom Ersten des vorvorigen Monats bis gestern
  // (Tagesfilm), dazu das ganze Vorjahr von heute — die Flexibilität rechnet ohne Angabe mit dem Vorjahr, so wie der
  // Beispielhaushalt „eigenheim-modern“ das ganze 2025 mitbringt. Jahresdateien wie IntervalService (Index {series,
  // samples}, je Reihe und Jahr eine Datei), Börsenpreis vom selben Kalendertag im Jahr der Preise.
  const clip = (d) => (d < fromK ? fromK : d > gestern ? gestern : d);
  const fenster = [clip(fensterBeginn(heute)), gestern];
  const vorjahr = [clip(`${+heute.slice(0, 4) - 1}-01-01`), clip(`${+heute.slice(0, 4) - 1}-12-31`)];
  e2.intervals = { series: [], samples: {} };
  e2.interval_files = {};
  if (vq) {
    const inFenster = zielTage.filter(t => t >= fenster[0] || (t >= vorjahr[0] && t <= vorjahr[1]));
    for (const s of vq.series) for (const t of inFenster) if (!qZiel.get(s.key).has(t)) throw new Error(`Viertelstunden: kein Quelltag für ${t}`);
    const jahrDatei = (y) => { const a = wallToMs(`${y}-01-01`); return { a, n: Math.round((wallToMs(`${y + 1}-01-01`) - a) / Q) }; };
    const add = (meta, unit, y, values) => {
      const { a, n } = jahrDatei(y);
      let filled = 0, first = -1, last = -1;
      values.forEach((v, i) => { if (v !== null) { filled++; if (first < 0) first = i; last = i; } });
      e2.interval_files[meta.id] = { id: meta.id, kind: meta.kind, year: y, step: 900, start: isoLocal(a), values };
      e2.intervals.series.push({ ...meta, unit, year: y, step: 900, slots: n, filled,
        from: first >= 0 ? isoLocal(a + first * Q) : null, to: last >= 0 ? isoLocal(a + (last + 1) * Q) : null,
        source: meta.kind === 'price' ? 'smard' : 'import', updated_at: e2.exported_at });
    };
    const fill = (y, valueOf) => {
      const { a, n } = jahrDatei(y);
      const values = new Array(n).fill(null);
      for (const t of inFenster.filter(x => +x.slice(0, 4) === y)) {
        const v = valueOf(t);
        dayInfo(t, 15).starts.forEach((ms, j) => { values[Math.round((ms - a) / Q)] = v[j] ?? null; });
      }
      return values;
    };
    const jahreImFenster = [...new Set(inFenster.map(t => +t.slice(0, 4)))];
    for (const s of vq.series) {
      for (const y of jahreImFenster) {
        const id = `e-${s.utility}-${s.meter_id}-${y}`.replace(/[^A-Za-z0-9_.-]/g, '-').toLowerCase();
        add({ id, kind: 'energy', utility: s.utility, meter_id: s.meter_id }, 'kWh', y, fill(y, t => qZiel.get(s.key).get(t).map(x => x / 1000)));
      }
    }
    if (vq.price) {
      const p = vq.price;
      const pTage = reihenTage(`${p.year}-01-01`, p.start, p.values.length, 15);
      const preisTag = (t) => { const s = quelle(t); return addYears(s, p.year - +s.slice(0, 4)); };
      for (const y of jahreImFenster) {
        add({ id: `p-${p.area.toLowerCase()}-${y}`, kind: 'price', area: p.area }, p.unit, y,
          fill(y, t => aufTag(plaetze(p.values, pTage.get(preisTag(t))), t, 15, 'copy')));
      }
    }
  }

  // Texte wie DemoDataTranslator: Haushalt, Termine, Mietverhältnis, Verlauf. Nachtrag E — dazu die Versorger
  // (`provider`, `supplier`, im Verlauf der Baustein `provider`, aus dem die Oberfläche den Titel setzt): Die App lässt
  // Firmennamen stehen, die Versorger des Demohauses sind erfunden („Beispiel-Energie“) und haben eine Übersetzung.
  if (sprache !== 'de') {
    const FIELDS = ['name', 'notes', 'note', 'reason', 'label', 'tariff_name', 'shadow_label', 'title', 'provider', 'supplier'];
    const trWalk = (n, k = '') => {
      if (Array.isArray(n)) return n.map(v => trWalk(v, k));
      if (n && typeof n === 'object') return Object.fromEntries(Object.entries(n).map(([kk, v]) => [kk, trWalk(v, kk)]));
      return typeof n === 'string' && FIELDS.includes(k) ? tr(n) : n;
    };
    for (const part of ['utilities', 'reminders', 'tenancies', 'tenancy_statements']) if (e2[part]) e2[part] = trWalk(e2[part]);
    e2.activity = e2.activity.map(e => {
      const x = { ...e };
      for (const f of ['title', 'note']) if (typeof x[f] === 'string') x[f] = tr(x[f]);
      if (x.params) x.params = Object.fromEntries(Object.entries(x.params).map(([k, v]) => [k, ['title', 'label', 'meter', 'provider'].includes(k) ? tr(v) : v]));
      // der Grund (etwa „Folgevertrag bei …“) setzt die Oberfläche ebenso aus Schlüssel und Bausteinen
      if (x.reason?.params?.provider) x.reason = { ...x.reason, params: { ...x.reason.params, provider: tr(x.reason.params.provider) } };
      return x;
    });
  }

  return { truth: t2, energietracker: e2, homeassistant: h2, evcc: v2, jahre, fortgeschrieben: daysBetween(toK, gestern), terminDelta, fenster, vorjahr,
    nachgelegt };
}

// ── Nachtrag C: Rechnungen und Laufzeiten ────────────────────────────────
//
// Abrechnungsjahr = Kalenderjahr (Stichtag 01-01 wie in der App). Gerechnet wird wie der Generator seine Rechnungen
// rechnet (settle/waterSettle in tools/build-personas.mjs): Menge linear aus den Ständen (täglich, also genau),
// Arbeitspreis je Abschnitt, feste Kosten und Abschläge je Monat, Boni im Zeitraum — so sagt „Rechnung prüfen“ ok.

const round = (x, d = 2) => { const f = 10 ** d; return Math.round(x * f) / f; };
const ceilTo = (x, step) => Math.ceil(x / step) * step;
const hex = (text, len) => createHash('sha256').update(text).digest('hex').slice(0, len);
const ersterNach = (s, n) => new Date(Date.UTC(+s.slice(0, 4), +s.slice(5, 7) - 1 + n, 1)).toISOString().slice(0, 10);
function monate(from, toExcl) { const out = []; for (let m = from.slice(0, 8) + '01'; m < toExcl; m = ersterNach(m, 1)) out.push(m.slice(0, 7)); return out; }
const monatsLetzter = (d) => new Date(Date.UTC(+d.slice(0, 4), +d.slice(5, 7), 0)).toISOString().slice(0, 10);

/** Gültiger Eintrag einer datierten Liste: der späteste mit `from` ≤ Tag (wie der Generator). */
function validAt(list, date) {
  let best = null;
  for (const e of list ?? []) if (e.from <= date && (best === null || e.from >= best.from)) best = e;
  return best;
}
const valueOn = (list, field, date) => validAt(list, date)?.[field] ?? null;
const advanceOn = (c, date) => valueOn([
  ...(c.advance_payments ?? []),
  ...(c.special_payments ?? []).filter(s => s.new_advance_eur != null).map(s => ({ from: s.advance_from, amount_eur: s.new_advance_eur })),
], 'amount_eur', date);
const fixedPerMonth = (c, date) => (valueOn(c.base_prices ?? [], 'eur_per_month', date) ?? 0)
  + (c.capacity_kw ? c.capacity_kw * (valueOn(c.capacity_prices ?? [], 'eur_per_kw_year', date) ?? 0) / 12 : 0)
  + (valueOn(c.metering_prices ?? [], 'eur_per_year', date) ?? 0) / 12
  - (valueOn(c.grid_reduction ?? [], 'eur_per_year', date) ?? 0) / 12;

/** Abrechnung über ganze Monate [from, toExcl) wie settle() des Generators. Positives Ergebnis = Nachzahlung. */
export function settle(c, kwhOf, from, toExcl) {
  let kwh = 0, energy = 0, fixed = 0, advances = 0;
  for (const ym of monate(from, toExcl)) {
    const a = ym + '-01', b = ersterNach(a, 1);
    const cuts = [...new Set([a, ...(c.working_prices ?? []).map(e => e.from).filter(d => d > a && d < b), b])].sort();
    for (let i = 0; i + 1 < cuts.length; i++) {
      const q = kwhOf(cuts[i], cuts[i + 1]);
      kwh += q;
      energy += q * valueOn(c.working_prices, 'ct_per_kwh', cuts[i]) / 100;
    }
    fixed += fixedPerMonth(c, a);
    advances += advanceOn(c, a) ?? 0;
  }
  const bonus = (c.bonuses ?? []).filter(x => x.credit_date >= from && x.credit_date < toExcl).reduce((t, x) => t + x.amount_eur, 0);
  const cost = energy + fixed - bonus;
  return { kwh, energy, fixed, bonus, cost, advances, result: cost - advances };
}
/** Wasser über ganze Monate wie waterSettle() des Generators (Trink-, Schmutz- und Niederschlagswasser), Menge in m³. */
export function waterSettle(c, haupt, abzug, from, toExcl) {
  let m3 = 0, energy = 0, fixed = 0, sewage = 0, advances = 0;
  for (const ym of monate(from, toExcl)) {
    const a = ym + '-01', b = ersterNach(a, 1);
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

/**
 * Kündigungsstichtag bei einer Frist von `months` Monaten zum Ende `end` wie ContractService::lastNoticeDay: Endet der
 * Vertrag am Monatsletzten, der Letzte des Monats `months` davor, sonst der Tag mit derselben Zahl (im kürzeren Monat
 * dessen Letzter).
 */
export function lastNoticeDay(end, months) {
  const y = +end.slice(0, 4), m = +end.slice(5, 7), d = +end.slice(8, 10);
  const t = new Date(Date.UTC(y, m - 1 - months, 1));
  const ty = t.getUTCFullYear(), tm = t.getUTCMonth() + 1;
  const len = new Date(Date.UTC(ty, tm, 0)).getUTCDate();
  const day = d === new Date(Date.UTC(y, m, 0)).getUTCDate() ? len : Math.min(d, len);
  return `${ty}-${pad(tm)}-${pad(day)}`;
}
/** Kündigungsstichtag eines Vertrags zum Laufzeitende (Frist in Tagen geht vor Monaten), ohne Ende oder Frist null. */
export function kuendigungBis(c) {
  if (!isDate(c.end)) return null;
  if (c.notice_period_days != null) return addDays(c.end, -c.notice_period_days);
  return c.notice_period_months != null ? lastNoticeDay(c.end, c.notice_period_months) : null;
}

/**
 * Regeln aus `demohaus_regeln` anwenden (s. DEMOHAUS_REGELN im Generator): Rechnungen nachlegen, Laufzeiten nachführen.
 * Ändert `e2` an Ort und Stelle; liefert die nachgelegten Rechnungen ({utility, id, contract_id, kind, from, to}).
 */
function regelnAnwenden(e2, regeln, { heute, stand, fromK, truth }) {
  if (!regeln) return [];
  const gestern = addDays(heute, -1);
  const keyOf = Object.fromEntries(Object.entries(truth.meters).map(([k, m]) => [m.meter_id, k]));
  const standAm = (meterId, d) => {
    const k = keyOf[meterId], i = daysBetween(fromK, d);
    if (k === undefined || i < 0 || i >= stand[k].length) throw new Error(`Rechnung: kein Stand für ${meterId} am ${d}`);
    return stand[k][i];
  };
  const out = [];
  for (const r of regeln.rechnungen ?? []) {
    const u = e2.utilities[r.utility];
    const c = u?.contracts?.find(x => x.id === r.contract_id);
    if (!c) continue;
    u.bills ??= [];
    const kwhOf = (a, b) => (standAm(c.meter_id, b) - standAm(c.meter_id, a)) / 1000;
    const endet = isDate(c.end) && c.auto_renews === false ? c.end : null;   // ohne Verlängerung: bis zum Ende
    let last = u.bills.filter(b => b.contract_id === c.id).map(b => b.period_to).sort().at(-1) ?? addDays(c.start, -1);
    for (;;) {
      const from = addDays(last, 1);
      if (endet && from > endet) break;
      let to = `${from.slice(0, 4)}-12-31`;
      if (endet && endet < to) to = endet;
      if (to > gestern || from < fromK) break;
      const toExcl = addDays(to, 1);
      if (from.slice(8) !== '01' || toExcl.slice(8) !== '01') throw new Error(`Rechnung ${c.id}: ${from} … ${to} sind keine ganzen Monate`);
      const s = r.wasser ? waterSettle(c, kwhOf, () => 0, from, toExcl) : settle(c, kwhOf, from, toExcl);
      const final = to === endet;
      const issued = addDays(to, r.nach_tagen) > heute ? heute : addDays(to, r.nach_tagen);
      const key = `demohaus|nachgelegt|${c.id}|${to}`;
      // Rück- oder Nachzahlung gebucht (der Saldo beginnt danach), zur Jahresabrechnung der neue Abschlag ab dem Folgemonat
      const neu = final ? null : ceilTo(s.cost / 12, r.abschlag_auf ?? 5);
      const refund = s.result < 0;
      const sp = {
        id: 'sp_' + hex(key, 10), date: issued,
        kind: (refund ? 'rueckzahlung' : 'nachzahlung') + (neu !== null ? '_mit' : '_ohne'),
        amount_eur: round(Math.abs(s.result), 2),
        note: `${final ? r.schluss ?? r.notiz : r.notiz} — ${refund ? 'Guthaben' : 'Nachzahlung'}${neu !== null ? ', Abschlag angepasst' : ''}`,
        new_advance_eur: neu, advance_from: neu !== null ? ersterNach(issued, 1) : null,
      };
      c.special_payments = [...(c.special_payments ?? []), sp];
      const amount = round(s.cost, 2), advances = round(s.advances, 2);
      const eingetragen = addDays(issued, 2) > heute ? heute : addDays(issued, 2);
      u.bills.push({
        id: 'b_' + hex(key, 12), meter_id: c.meter_id, period_from: from, period_to: to, issued_on: issued, kind: final ? 'final' : 'annual',
        contract_id: c.id, special_payment_id: sp.id,
        invoice: { [r.wasser ? 'volume_m3' : 'energy_kwh']: round(s.kwh, r.wasser ? 2 : 1), amount_eur: amount, advances_paid_eur: advances,
          result_eur: round(amount - advances, 2) },
        items: [], co2: null, note: '', attachment_ids: [], created_at: isoLocal(wallToMs(eingetragen, 19, 12)),
      });
      out.push({ utility: r.utility, id: 'b_' + hex(key, 12), contract_id: c.id, kind: final ? 'final' : 'annual', from, to, issued });
      last = to;
    }
  }
  for (const r of regeln.laufzeit ?? []) {
    const c = e2.utilities[r.utility]?.contracts?.find(x => x.id === r.contract_id);
    if (!c) continue;
    if (r.art === 'bald') {
      // Laufzeitende = Monatsletzter von heute + `tage`: die Kündigungsfrist liegt immer 1 bis 2 Monate voraus
      c.end = monatsLetzter(addDays(heute, r.tage ?? 60));
      for (const f of ['price_guarantee_until', 'min_term_end']) if (isDate(c[f]) && c[f] > c.end) c[f] = c.end;
    } else if (r.art === 'jahr' && isDate(c.end)) {
      // Verlängerung um ein Jahr, sobald der Kündigungstag vorbei ist (am Monatsletzten bleibt es der Monatsletzte)
      while ((kuendigungBis(c) ?? '9999') < heute) c.end = c.end === monatsLetzter(c.end) ? monatsLetzter(addYears(c.end, 1)) : addYears(c.end, 1);
    }
  }
  return out;
}

/** Zeilen für recorder/import_statistics: {start, state, sum}, eine Zeile davor mit sum 0 (Ausgangspunkt der ersten Stunde). */
export function haZeilen(stat) {
  const t0 = Date.parse(stat.start);
  const iso = (ms) => new Date(ms).toISOString().replace('.000Z', '+00:00');
  const k = Math.round(1 / stat.scale);
  let state = Math.round(stat.state_start * k), sum = 0;
  const rows = [{ start: iso(t0 - H), state: state / k, sum: 0 }];
  stat.values.forEach((v, i) => { state += v; sum += v; rows.push({ start: iso(t0 + i * H), state: state / k, sum: sum / k }); });
  return rows;
}
/** Metadaten für recorder/import_statistics. */
export function haMeta(stat) {
  return { has_mean: stat.has_mean ?? false, mean_type: stat.mean_type ?? 0, has_sum: true, name: stat.name, source: stat.source,
    statistic_id: stat.statistic_id, unit_of_measurement: stat.unit_of_measurement, unit_class: stat.unit_class };
}

/** Mengen je Monat (Ortszeit) aus einer Statistik der Datei: {JJJJ-MM: Menge}. */
export function haMonate(stat) {
  const out = {};
  const t0 = Date.parse(stat.start);
  let ym = null, until = 0;
  stat.values.forEach((v, i) => {
    const t = t0 + i * H;
    if (t >= until) { const l = local(t); ym = l.date.slice(0, 7); until = wallToMs(addDays(l.date, 1)); }
    out[ym] = (out[ym] ?? 0) + v;
  });
  return Object.fromEntries(Object.entries(out).map(([k, v]) => [k, v * stat.scale]));
}
/** Geladene Menge je Monat (Ortszeit des Ansteckens) aus Ladevorgängen [{created, kwh}]. */
export function ladeMonate(sessions) {
  const out = {};
  for (const s of sessions) {
    const ym = local(Date.parse(String(s.created).replace(' ', 'T'))).date.slice(0, 7);
    out[ym] = (out[ym] ?? 0) + Number(s.kwh);
  }
  return out;
}

// ── Prüfen ───────────────────────────────────────────────────────────────

function bericht() {
  let ok = 0;
  const fehler = [];
  const check = (name, cond, info = '') => {
    const pass = Boolean(cond);
    console.log(`  ${pass ? '✓' : '✗'} ${name}${info !== '' ? ` (${info})` : ''}`);
    if (pass) ok++; else fehler.push(name);
    return pass;
  };
  const hinweis = (t) => console.log(`  · ${t}`);
  const abschnitt = async (titel, fn) => {
    console.log(`\n== ${titel}`);
    try { return await fn(); } catch (e) { check(`${titel}: ohne Abbruch`, false, String(e?.message ?? e)); return undefined; }
  };
  const ende = () => {
    console.log(`\n${fehler.length === 0 ? 'GRÜN' : 'ROT'}: ${ok} ok, ${fehler.length} Fehler`);
    for (const f of fehler) console.log(`  ✗ ${f}`);
    return fehler.length === 0 ? 0 : 1;
  };
  return { check, hinweis, abschnitt, ende };
}

// Schlüssel für den Energietracker (`--et-key` oder ET_API_KEY), nur an Adressen des Energietrackers: Mit Anmeldung
// (Demohaus `--lan`) antwortet die API sonst 401
const ET_ZUGANG = { base: null, key: null };
async function getJson(url, headers = {}) {
  const auth = ET_ZUGANG.key && ET_ZUGANG.base && url.startsWith(ET_ZUGANG.base) ? { Authorization: `Bearer ${ET_ZUGANG.key}` } : {};
  const r = await fetch(url, { headers: { Accept: 'application/json', ...auth, ...headers }, signal: AbortSignal.timeout(60000) });
  const text = await r.text();
  let j = null;
  try { j = JSON.parse(text); } catch { /* keine JSON-Antwort */ }
  if (!r.ok) throw new Error(`${url}: HTTP ${r.status} ${text.slice(0, 120)}`);
  return j && typeof j === 'object' && 'success' in j && 'data' in j ? j.data : j;
}

/** Websocket von Home Assistant: anmelden, Anfrage/Antwort. */
async function haVerbinden(base, token) {
  const ws = new WebSocket(`${base.replace(/^http/, 'ws')}/api/websocket`);
  let id = 0;
  const offen = new Map();
  await new Promise((resolve, reject) => {
    const timer = setTimeout(() => reject(new Error('Home Assistant: keine Anmeldung in 30 s')), 30000);
    ws.onmessage = (ev) => {
      const m = JSON.parse(String(ev.data));
      if (m.type === 'auth_required') ws.send(JSON.stringify({ type: 'auth', access_token: token }));
      else if (m.type === 'auth_ok') { clearTimeout(timer); resolve(); }
      else if (m.type === 'auth_invalid') { clearTimeout(timer); reject(new Error('Home Assistant: Anmeldung abgelehnt')); }
      else if (m.type === 'result' && offen.has(m.id)) {
        const { res, rej } = offen.get(m.id);
        offen.delete(m.id);
        if (m.success) res(m.result); else rej(new Error(`${m.error?.code}: ${m.error?.message}`));
      }
    };
    ws.onerror = () => { clearTimeout(timer); reject(new Error('Home Assistant: Websocket-Fehler')); };
  });
  return {
    call: (msg) => new Promise((res, rej) => { const i = ++id; offen.set(i, { res, rej }); ws.send(JSON.stringify({ id: i, ...msg })); }),
    close: () => ws.close(),
  };
}

/** Statistik und Energie-Einstellungen in Home Assistant einspielen (für Einrichter und Nachweis). */
export async function haEinspielen(ws, ha, { blocks = 5000 } = {}) {
  for (const s of ha.statistics) {
    const rows = haZeilen(s);
    for (let i = 0; i < rows.length; i += blocks) {
      await ws.call({ type: 'recorder/import_statistics', metadata: haMeta(s), stats: rows.slice(i, i + blocks) });
    }
  }
  if (ha.energy) await ws.call({ type: 'energy/save_prefs', ...ha.energy });
}

/** Monate vom ersten der letzten 12 vollen Monate bis zum laufenden (Ortszeit von heute). */
function monatsListe(heute) {
  const out = [];
  for (let k = 12; k >= 0; k--) {
    const t = new Date(Date.UTC(+heute.slice(0, 4), +heute.slice(5, 7) - 1 - k, 1));
    out.push(t.toISOString().slice(0, 7));
  }
  return out;
}

export async function pruefen({ et, aus, ha, haToken, evcc, heute }) {
  const b = bericht();
  const base = et.replace(/\/+$/, '');
  heute ??= local(Date.now()).date;
  const monate = monatsListe(heute);
  const files = aus ? laden(aus) : null;
  console.log(`Demohaus prüfen — Energietracker ${base}${ha ? `, Home Assistant ${ha}` : ''}${evcc ? `, evcc ${evcc}` : ''}`
    + `${files ? `, Soll aus ${aus}` : ''}; Monate ${monate[0]} … ${monate.at(-1)} (laufender bis gestern)`);

  // Zähler mit Alias im Energietracker
  const zaehler = await b.abschnitt('Energietracker', async () => {
    const health = await getJson(`${base}/api/health`);
    b.check('Energietracker antwortet (/api/health)', health, `Version ${health?.version ?? health?.app_version ?? '?'}`);
    const out = {};
    for (const u of ['strom', 'wasser', 'pv_einspeisung', 'pv_erzeugung', 'waerme']) {
      const ms = await getJson(`${base}/api/utility/${u}/meters`);
      for (const m of (Array.isArray(ms) ? ms : ms?.meters ?? [])) if (m.external_id) out[m.external_id] = { utility: u, id: m.id, name: m.name, role: m.role };
    }
    b.check('Zähler mit Alias für Home Assistant', Object.keys(out).length > 0, Object.keys(out).join(', '));
    return out;
  }) ?? {};

  const etMonate = {};
  for (const [k, z] of Object.entries(zaehler)) {
    const c = await getJson(`${base}/api/utility/${z.utility}/meters/${encodeURIComponent(z.id)}/consumption`).catch(() => null);
    // Menge in der Einheit des Verbrauchs: Wasser in m³ (`m3`), alles andere in kWh (`kwh`)
    etMonate[k] = Object.fromEntries((c?.monthly ?? []).map(r => [r.ym, Number((z.utility === 'wasser' ? r.m3 : r.kwh) ?? 0)]));
  }

  // Statistik: live aus Home Assistant oder aus der Datei
  let soll = null, quelle = '';
  let ws = null;
  if (ha) {
    soll = await b.abschnitt('Home Assistant', async () => {
      ws = await haVerbinden(ha.replace(/\/+$/, ''), haToken);
      const ids = Object.keys(zaehler).map(k => `demohaus:${k}`);
      const start = new Date(wallToMs(`${monate[0]}-01`)).toISOString();
      const end = new Date(wallToMs(heute)).toISOString();
      const res = await ws.call({ type: 'recorder/statistics_during_period', start_time: start, end_time: end, statistic_ids: ids, period: 'month', types: ['change'] });
      const out = {};
      for (const [id, rows] of Object.entries(res ?? {})) {
        out[id.replace(/^demohaus:/, '')] = Object.fromEntries(rows.map(r => [local(typeof r.start === 'number' ? r.start : Date.parse(r.start)).date.slice(0, 7), r.change]));
      }
      b.check('Statistik in Home Assistant', Object.keys(out).length === ids.length, `${Object.keys(out).length} von ${ids.length}`);
      return out;
    });
    quelle = 'Home Assistant';
  } else if (files) {
    soll = Object.fromEntries(files.homeassistant.statistics.map(s => [s.statistic_id.replace(/^demohaus:/, ''), haMonate(s)]));
    quelle = 'Datei homeassistant.json';
  }
  if (soll) {
    await b.abschnitt(`Monatsmengen: Energietracker = Statistik (${quelle})`, async () => {
      for (const [k, z] of Object.entries(zaehler)) {
        const s = soll[k];
        if (!s) { b.check(`${k}: Statistik vorhanden`, false); continue; }
        const tol = 0.051;   // die App rundet Monatsmengen auf eine Nachkommastelle (kWh wie m³)
        const abw = monate.map(ym => ({ ym, et: etMonate[k]?.[ym] ?? 0, soll: s[ym] ?? 0 })).map(x => ({ ...x, d: x.et - x.soll }));
        const schlecht = abw.filter(x => Math.abs(x.d) > tol);
        const sumEt = abw.reduce((t, x) => t + (x.ym < monate.at(-1) ? x.et : 0), 0), sumSoll = abw.reduce((t, x) => t + (x.ym < monate.at(-1) ? x.soll : 0), 0);
        b.check(`${k} (${z.utility}/${z.id}): 12 Monate + laufender gleich`, schlecht.length === 0,
          `12 Monate ${sumEt.toFixed(2)} / ${sumSoll.toFixed(3)}, größte Abweichung ${Math.max(...abw.map(x => Math.abs(x.d))).toFixed(3)}`
          + (schlecht.length ? `; ${schlecht.slice(0, 3).map(x => `${x.ym}: ${x.et} statt ${x.soll.toFixed(3)}`).join(', ')}` : ''));
      }
    });
  } else b.hinweis('ohne --ha und --aus: kein Soll für die Statistik');

  // Ladevorgänge: live aus evcc oder aus der Datei, gegen die Wallbox im Energietracker
  const wallbox = Object.entries(zaehler).find(([, z]) => z.role === 'ev_charger')?.[0];
  let lade = null, lq = '';
  if (evcc) {
    lade = await b.abschnitt('evcc', async () => {
      const s = await getJson(`${evcc.replace(/\/+$/, '')}/api/sessions`);
      const alle = (Array.isArray(s) ? s : s?.result ?? []).map(x => ({ created: x.created, kwh: x.chargedEnergy, loadpoint: x.loadpoint, vehicle: x.vehicle }));
      // Die Daten enden gestern: Vorgänge, die evcc heute live anlegt (Demo-Betrieb, Neustart, Film), zählen nicht mit
      const list = alle.filter(x => local(Date.parse(x.created)).date < heute);
      if (alle.length > list.length) b.hinweis(`${alle.length - list.length} Vorgang/Vorgänge von heute aus dem Live-Betrieb von evcc nicht mitgezählt`);
      b.check('Ladevorgänge in evcc (/api/sessions)', list.length > 0, `${list.length} Vorgänge, Ladepunkte ${[...new Set(list.map(x => x.loadpoint))].join(', ')}`);
      if (files) b.check('evcc: so viele Vorgänge wie in evcc.json', list.length === files.evcc.sessions.length, `${list.length} / ${files.evcc.sessions.length}`);
      return list;
    });
    lq = 'evcc';
  } else if (files) {
    lade = files.evcc.sessions.map(x => ({ created: x.created, kwh: x.charged_kwh }));
    lq = 'Datei evcc.json';
  }
  if (lade && wallbox) {
    await b.abschnitt(`Ladevorgänge je Monat (${lq}) = Wallbox im Energietracker`, async () => {
      const lm = ladeMonate(lade);
      const abw = monate.map(ym => ({ ym, et: etMonate[wallbox]?.[ym] ?? 0, soll: lm[ym] ?? 0 })).map(x => ({ ...x, d: x.et - x.soll }));
      const schlecht = abw.filter(x => Math.abs(x.d) > 0.051);
      b.check(`Wallbox ${wallbox}: 12 Monate + laufender gleich`, schlecht.length === 0,
        `12 Monate ${abw.slice(0, -1).reduce((t, x) => t + x.et, 0).toFixed(1)} / ${abw.slice(0, -1).reduce((t, x) => t + x.soll, 0).toFixed(3)} kWh`
        + (schlecht.length ? `; ${schlecht.slice(0, 3).map(x => `${x.ym}: ${x.et} statt ${x.soll.toFixed(3)}`).join(', ')}` : ''));
    });
  } else if (!wallbox) b.hinweis('keine Wallbox mit Alias im Energietracker');

  // Saldo je Vertrag: Energietracker (/api/summary) = Sensor der Integration
  if (ws) {
    await b.abschnitt('Saldo je Vertrag: Energietracker = Integration', async () => {
      const sum = await getJson(`${base}/api/summary`);
      const reg = await ws.call({ type: 'config/entity_registry/list' });
      const states = await ws.call({ type: 'get_states' });
      const state = Object.fromEntries(states.map(s => [s.entity_id, s.state]));
      let n = 0;
      for (const m of sum?.meters ?? []) {
        const bal = m.contract?.balance;
        if (bal === null || bal === undefined) continue;
        const e = reg.find(x => x.platform === 'energietracker' && String(x.unique_id).endsWith(`_${m.key}_balance`));
        n++;
        if (!e) { b.check(`${m.key}: Sensor „Saldo“ der Integration`, false, 'nicht gefunden'); continue; }
        const v = Number(state[e.entity_id]);
        b.check(`${m.key}: Saldo ${bal} € = ${e.entity_id}`, Math.abs(v - bal) <= 0.011, `Sensor ${state[e.entity_id]}`);
      }
      if (n === 0) b.hinweis('kein Vertrag mit Saldo im Energietracker');
    });
    ws.close();
  } else b.hinweis('ohne --ha: Saldo je Vertrag nicht geprüft');
  return b.ende();
}

// ── Aufruf ───────────────────────────────────────────────────────────────

function args(argv) {
  const out = { _: [] };
  for (let i = 0; i < argv.length; i++) {
    const a = argv[i];
    if (a.startsWith('--')) { const k = a.slice(2); const v = argv[i + 1]; if (v === undefined || v.startsWith('--')) out[k] = true; else { out[k] = v; i++; } }
    else out._.push(a);
  }
  return out;
}

async function main() {
  const a = args(process.argv.slice(2));
  const cmd = a._[0];
  if (cmd === 'ausrichten') {
    if (!a.heute || !a.aus) throw new Error('ausrichten braucht --heute JJJJ-MM-TT und --aus <ordner>');
    const aus = resolve(String(a.aus));
    const nach = resolve(String(a.nach ?? 'demohaus-ausgerichtet'));
    const sprache = String(a.sprache ?? 'de');
    const uebFile = a.uebersetzungen ? resolve(String(a.uebersetzungen)) : join(aus, '..', 'translations.json');
    const strings = sprache === 'de' ? {} : JSON.parse(readFileSync(uebFile, 'utf8')).strings ?? {};
    const r = ausrichten(laden(aus), String(a.heute), { sprache, strings });
    schreiben(r, nach);
    console.log(`ausgerichtet auf ${a.heute}: um ${r.jahre} Jahr(e), ${r.fortgeschrieben} Tage fortgeschrieben (${r.truth.from} … ${r.truth.to}), `
      + `Termine um ${r.terminDelta} Tage, Viertelstunden ${r.vorjahr.join(" … ")} und ${r.fenster.join(" … ")}, `
      + `${r.nachgelegt.length} Rechnung(en) nachgelegt, Sprache ${sprache} → ${nach}`);
    return 0;
  }
  if (cmd === 'pruefen') {
    if (!a.et) throw new Error('pruefen braucht --et <url>');
    if (a.ha && !a['ha-token']) throw new Error('--ha braucht --ha-token');
    ET_ZUGANG.base = String(a.et).replace(/\/+$/, '');
    ET_ZUGANG.key = a['et-key'] ? String(a['et-key']) : (process.env.ET_API_KEY || null);
    return pruefen({ et: String(a.et), aus: a.aus ? resolve(String(a.aus)) : null, ha: a.ha ? String(a.ha) : null,
      haToken: a['ha-token'] ? String(a['ha-token']) : null, evcc: a.evcc ? String(a.evcc) : null, heute: a.heute ? String(a.heute) : undefined });
  }
  console.log('Aufruf: node tools/demohaus.mjs ausrichten --heute JJJJ-MM-TT --aus <ordner> [--sprache de|en] [--nach <ordner>]\n'
    + '        node tools/demohaus.mjs pruefen --et <url> [--et-key <schlüssel>] [--aus <ordner>] [--ha <url> --ha-token <t>] [--evcc <url>]');
  return 2;
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  main().then((code) => process.exit(code), (e) => { console.error(`Fehler: ${e.message}`); process.exit(1); });
}
