// =====================================================================
// Demohaus (W2-106, D1) — die Daten in demo-data/demohaus/ und das
// Ausrichten auf heute (tools/demohaus.mjs), ohne Server.
//
//   node tests/demohaus.test.mjs
//
// Eine Wahrheit (truth.json, Tageswerte je Zähler) und drei Fassungen:
// Sicherung des Energietrackers (Stände täglich wie ein Push aus Home
// Assistant), Statistik je Stunde für Home Assistant, Ladevorgänge für evcc;
// dazu viertelstunden.json als Quelle der Viertelstunden im Energietracker.
// Geprüft wird, dass alle Fassungen genau die Wahrheit tragen — vor und nach
// dem Ausrichten auf verschiedene Tage (Nachtrag B: um ganze Jahre, dann aus
// dem Vorjahrestag fortgeschrieben): Jahreszeit passt (Juli warm, Dezember
// kalt, PV nur bei Tag), Summe je Tag gleich, letzter Tag gestern, Uhrzeiten
// in Europe/Berlin über Sommer- und Winterzeit, 29. Februar, Viertelstunden
// der letzten Monate = Tageswerte und Stunden.
// =====================================================================

import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { addDays, addYears, aufTag, ausrichten, dayHours, dayInfo, daysBetween, fensterBeginn, haMonate, haZeilen, jahreBis, kuendigungBis,
  laden, ladeMonate, lastNoticeDay, local, reminderShift, shiftText, stundenAufTag, wallToMs } from '../tools/demohaus.mjs';

let failed = 0, passed = 0;
function eq(actual, expected, label) {
  if (Object.is(actual, expected) || JSON.stringify(actual) === JSON.stringify(expected)) { passed++; return; }
  failed++;
  console.log(`  ✗ ${label}: erwartet ${JSON.stringify(expected)?.slice(0, 200)}, bekommen ${JSON.stringify(actual)?.slice(0, 200)}`);
}
const ok = (cond, label) => eq(Boolean(cond), true, label);

const ORDNER = new URL('../demo-data/demohaus/', import.meta.url).pathname;
const SRC = laden(ORDNER);
const STRINGS = JSON.parse(readFileSync(new URL('../demo-data/translations.json', import.meta.url), 'utf8')).strings;
const KEYS = Object.keys(SRC.truth.meters);
const sumOf = (a) => a.reduce((x, y) => x + y, 0);
const isDate = (s) => typeof s === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(s);
const REGELN = SRC.energietracker.demohaus_regeln;

/**
 * Nachtrag C — an jedem Tag aktuell: je Zähler mit Kündigungsfrist ein Vertrag mit Kündigungstag in der Zukunft, der
 * Haushaltsvertrag mit einem Kündigungstag 1 bis 2 Monate voraus (Szene „Frist und Wechsel“, „Zu tun“ ab 90 Tagen), die
 * Rechnung zum letzten Abrechnungsjahr (Kalenderjahr), lückenlose und stimmige Rechnungen mit gebuchter Rück- oder
 * Nachzahlung, kein Vertrag ohne Nachfolger beendet, ohne Verlängerung mit Schlussrechnung.
 */
function vertraegeUndRechnungen(r, heute, w) {
  const et = r.energietracker;
  ok(!('demohaus_regeln' in et), `${w}: Regeln nicht in der Sicherung`);
  const echte = Object.values(et.utilities).flatMap(d => d.contracts ?? []).filter(c => !c.is_shadow);
  const alleRechnungen = Object.values(et.utilities).flatMap(d => d.bills ?? []);
  for (const meter of ['m_strom_haushalt', 'm_strom_waermepumpe']) {
    const mit = echte.filter(c => c.meter_id === meter && isDate(c.end) && c.end >= heute && (kuendigungBis(c) ?? '') >= heute);
    ok(mit.length > 0, `${w}: ${meter} hat einen Vertrag mit Kündigungstag in der Zukunft (${mit.map(c => `${c.id} bis ${kuendigungBis(c)}`).join(', ')})`);
  }
  const hh = echte.find(c => c.id === 'c_strom_online');
  const tage = daysBetween(heute, kuendigungBis(hh));
  ok(hh.start <= heute && hh.end >= heute && tage >= 21 && tage <= 62, `${w}: Strom Online 24 läuft, kündigen bis ${kuendigungBis(hh)} (in ${tage} Tagen)`);
  const vj = `${+heute.slice(0, 4) - 1}-12-31`;
  for (const meter of ['m_strom_haushalt', 'm_strom_waermepumpe', 'm_wasser_haupt']) {
    const bills = alleRechnungen.filter(b => b.meter_id === meter).sort((a, b) => (a.period_from < b.period_from ? -1 : 1));
    ok(bills.some(b => b.period_to === vj), `${w}: ${meter} hat die Rechnung bis ${vj}`);
    let luecke = 0, falsch = 0;
    bills.forEach((b, i) => {
      if (i > 0 && b.period_from !== addDays(bills[i - 1].period_to, 1)) luecke++;
      if (b.period_to >= heute || b.issued_on > heute || b.created_at.slice(0, 10) > heute) falsch++;
      if (b.period_from.slice(8) !== '01' || addDays(b.period_to, 1).slice(8) !== '01') falsch++;
      if (Math.abs(b.invoice.amount_eur - b.invoice.advances_paid_eur - b.invoice.result_eur) > 0.005) falsch++;
      const sp = echte.find(x => x.id === b.contract_id)?.special_payments?.find(s => s.id === b.special_payment_id);
      if (!sp || Math.abs(sp.amount_eur - Math.abs(b.invoice.result_eur)) > 0.011 || sp.date !== b.issued_on) falsch++;
    });
    eq([luecke, falsch], [0, 0], `${w}: ${meter} Rechnungen lückenlos und stimmig (${bills.length})`);
  }
  for (const c of echte.filter(x => isDate(x.end) && x.end < heute)) {
    ok(echte.some(x => x.meter_id === c.meter_id && x.start === addDays(c.end, 1)), `${w}: ${c.id} (Ende ${c.end}) hat einen Nachfolger`);
    if (c.auto_renews === false) {
      ok(alleRechnungen.some(b => b.contract_id === c.id && b.kind === 'final' && b.period_to === c.end), `${w}: ${c.id} hat die Schlussrechnung bis ${c.end}`);
    }
  }
}

/** Werte einer Reihe ab `start` (Plätze zu `step` Minuten) je Tag in Ortszeit ab `from`: Map Tag → Werte. */
function jeTag(from, start, values, step) {
  const out = new Map();
  let i = 0;
  for (let d = from; i < values.length; d = addDays(d, 1)) {
    const n = dayInfo(d, step).starts.length;
    if (dayInfo(d, step).starts[0] !== Date.parse(start) + i * step * 60e3) throw new Error(`${d}: Reihe nicht auf Tagesbeginn`);
    out.set(d, values.slice(i, i + n));
    i += n;
  }
  return out;
}

/** Alle Prüfungen, dass die Fassungen genau die Wahrheit tragen. */
function stimmig(d, was) {
  const { truth, energietracker: et, homeassistant: ha, evcc } = d;
  const n = daysBetween(truth.from, truth.to) + 1;
  const dayOf = (i) => addDays(truth.from, i);
  for (const k of KEYS) eq(truth.meters[k].values.length, n, `${was}: ${k} hat ${n} Tageswerte`);

  // Home Assistant: je Tag in Ortszeit 23, 24 oder 25 Stunden, ihre Summe ist der Tageswert
  const haTage = {};
  for (const s of ha.statistics) {
    const k = s.statistic_id.replace('demohaus:', '');
    eq(s.start, new Date(wallToMs(truth.from)).toISOString().replace('.000Z', 'Z'), `${was}: ${k} beginnt um 0 Uhr des ersten Tags`);
    const tage = jeTag(truth.from, s.start, s.values, 60);
    haTage[k] = tage;
    let bad = 0, firstBad = null;
    for (let t = 0; t < n; t++) {
      const sum = sumOf(tage.get(dayOf(t)) ?? []);
      if (sum !== truth.meters[k].values[t]) { bad++; firstBad ??= `${dayOf(t)}: ${sum} statt ${truth.meters[k].values[t]}`; }
    }
    eq(bad, 0, `${was}: ${k} Stunden je Tag = Tageswert${firstBad ? ` (${firstBad})` : ''}`);
    eq(Date.parse(s.start) + s.values.length * 3600e3, wallToMs(addDays(truth.to, 1)), `${was}: ${k} letzte Stunde endet um 0 Uhr nach dem letzten Tag`);
  }

  // evcc: Summe der Ladevorgänge je Tag (Anstecken in Ortszeit) = Wallbox, Zählerstand am Beginn = Stand des Tags
  const wb = truth.meters.strom_wallbox;
  const perDay = new Map();
  let versatz = 0;
  for (const s of evcc.sessions) {
    const day = s.created.slice(0, 10);
    perDay.set(day, (perDay.get(day) ?? 0) + Math.round(s.charged_kwh * 1000));
    const l = local(Date.parse(s.created.replace(' ', 'T')));
    if (`${l.date} ${String(l.hour).padStart(2, '0')}:${String(l.minute).padStart(2, '0')}` !== s.created.slice(0, 16)) versatz++;
  }
  eq(versatz, 0, `${was}: Versatz jedes Ladevorgangs passt zu seinem Tag`);
  let evBad = 0;
  wb.values.forEach((v, t) => { if ((perDay.get(dayOf(t)) ?? 0) !== v) evBad++; });
  eq(evBad, 0, `${was}: Ladevorgänge je Tag = Wallbox`);

  // Energietracker: Stände täglich von from bis to + 1, Differenz = Tageswert, Herkunft Push, Alias
  for (const k of KEYS) {
    const m = truth.meters[k];
    const meter = et.utilities[m.utility].meters.find(x => x.id === m.meter_id);
    eq(meter?.external_id, k, `${was}: ${k} trägt den Alias`);
    const rs = et.utilities[m.utility].readings.filter(r => r.meter_id === m.meter_id).sort((a, b) => (a.date < b.date ? -1 : 1));
    eq(rs.length, n + 1, `${was}: ${k} hat ${n + 1} Stände`);
    eq([rs[0].date, rs.at(-1).date], [truth.from, addDays(truth.to, 1)], `${was}: ${k} Stände vom ersten Tag bis zum Tag nach dem letzten`);
    let bad = 0;
    for (let t = 0; t < n; t++) if (Math.round(rs[t + 1].counter * 1000) - Math.round(rs[t].counter * 1000) !== m.values[t] || rs[t].date !== dayOf(t)) bad++;
    eq(bad, 0, `${was}: ${k} Stände = Wahrheit`);
    eq(Math.round(rs[0].counter * 1000), Math.round(m.counter_start * 1000), `${was}: ${k} erster Stand = Anfangsstand`);
    ok(rs.every(r => r.source === 'ingest' && r.id.startsWith(r.date.replaceAll('-', '')) && r.is_future === false), `${was}: ${k} Herkunft Push, Kennung mit Tag`);
    ok(new Set(rs.map(r => r.id)).size === rs.length, `${was}: ${k} Kennungen eindeutig`);
  }
  eq(et.ev_sessions.length, evcc.sessions.length, `${was}: Ladevorgänge im Energietracker wie in evcc`);
  ok(et.ev_sessions.every(s => s.id === 'evs_' + createHash('sha1').update(`${s.created}|${s.loadpoint}`).digest('hex').slice(0, 12)),
    `${was}: Kennung der Ladevorgänge wie EvccService`);
  ok(et.ev_sessions.every(s => s.date === s.finished.slice(0, 10)), `${was}: Tag eines Ladevorgangs = Tag des Absteckens`);
  ok(et.ev_sessions.every((s, i) => s.created === evcc.sessions[i].created.replace(' ', 'T') && s.meter_start === evcc.sessions[i].meter_start_kwh),
    `${was}: Ladevorgänge im Energietracker = evcc (Beginn, Zählerstand)`);

  // Viertelstunden im Energietracker (nur ausgerichtet): je Tag = Tageswert, je Stunde = Statistik, Preise ohne Lücke
  const series = et.intervals?.series ?? [];
  if (series.length) {
    const energy = series.filter(s => s.kind === 'energy');
    let tageQ = 0, badDay = 0, badHour = 0, firstBad = null;
    for (const k of new Set(energy.map(s => s.meter_id))) {
      const key = KEYS.find(x => truth.meters[x].meter_id === k);
      const byDay = new Map();
      for (const s of energy.filter(x => x.meter_id === k)) {
        const f = et.interval_files[s.id];
        for (const [day, v] of jeTag(`${s.year}-01-01`, f.start, f.values, 15)) {
          if (v.every(x => x === null)) continue;
          byDay.set(day, v);
        }
      }
      for (const [day, v] of byDay) {
        tageQ++;
        const ints = v.map(x => Math.round(x * 1000));
        const t = daysBetween(truth.from, day);
        if (sumOf(ints) !== truth.meters[key].values[t]) { badDay++; firstBad ??= `${key} ${day}`; }
        const hours = haTage[key].get(day);
        for (let j = 0; j < hours.length; j++) if (ints[4 * j] + ints[4 * j + 1] + ints[4 * j + 2] + ints[4 * j + 3] !== hours[j]) badHour++;
      }
    }
    eq(badDay, 0, `${was}: Viertelstunden je Tag = Tageswert (${tageQ} Zählertage)${firstBad ? `, zuerst ${firstBad}` : ''}`);
    eq(badHour, 0, `${was}: je vier Viertelstunden = Stunde der Statistik`);
    for (const s of series) eq(s.filled, et.interval_files[s.id].values.filter(x => x !== null).length, `${was}: ${s.id} filled`);
    const preise = series.filter(s => s.kind === 'price');
    ok(preise.length > 0 && preise.every(s => s.filled > 0 && s.source === 'smard'), `${was}: Börsenpreis je Viertelstunde im Fenster`);
    const leer = preise.reduce((t, s) => {
      const v = et.interval_files[s.id].values;
      const a = v.findIndex(x => x !== null), b = v.length - [...v].reverse().findIndex(x => x !== null);
      return t + v.slice(a, b).filter(x => x === null).length;
    }, 0);
    eq(leer, 0, `${was}: Börsenpreis ohne Lücke im Fenster`);
  }
}

// ── die Dateien selbst ──────────────────────────────────────────────────
stimmig(SRC, 'Quelle');
eq(SRC.energietracker.exported_at.slice(0, 10), addDays(SRC.truth.to, 1), 'Export am Tag nach dem letzten Tag');
ok(!('demo_align' in SRC.energietracker), 'kein demo_align (die Sicherung geht über /api/backup/import)');
eq(SRC.energietracker.backup_version, '3.0', 'Format der Sicherung 3.0');
ok(SRC.homeassistant.energy.energy_sources.some(e => e.type === 'grid' && e.stat_energy_to === 'demohaus:pv_einspeisung'), 'Energie: Netz mit Bezug und Einspeisung');
eq(SRC.homeassistant.energy.device_consumption.map(x => x.stat_consumption), ['demohaus:strom_waermepumpe', 'demohaus:strom_wallbox'], 'Energie: Wärmepumpe und Wallbox als Geräte');

// viertelstunden.json: ab dem 1. Januar des Vorjahrs, je Tag = Tageswert, je vier = Stunde der Statistik
{
  const v = SRC.viertelstunden;
  eq([v.from, v.to], [`${+SRC.truth.to.slice(0, 4) - 1}-01-01`, SRC.truth.to], 'Viertelstunden: ab dem 1. Januar des Vorjahrs bis zum letzten Tag');
  let badDay = 0, badHour = 0;
  for (const s of v.series) {
    const st = SRC.homeassistant.statistics.find(x => x.statistic_id === `demohaus:${s.key}`);
    const hours = jeTag(SRC.truth.from, st.start, st.values, 60);
    for (const [day, q] of jeTag(v.from, v.start, s.values, 15)) {
      if (sumOf(q) !== SRC.truth.meters[s.key].values[daysBetween(SRC.truth.from, day)]) badDay++;
      const h = hours.get(day);
      for (let j = 0; j < h.length; j++) if (q[4 * j] + q[4 * j + 1] + q[4 * j + 2] + q[4 * j + 3] !== h[j]) badHour++;
    }
  }
  eq(badDay, 0, 'Viertelstunden der Quelle je Tag = Tageswert');
  eq(badHour, 0, 'Viertelstunden der Quelle je vier = Stunde der Statistik');
  eq(v.price.values.length, (wallToMs(`${v.price.year + 1}-01-01`) - wallToMs(`${v.price.year}-01-01`)) / 900e3, 'Börsenpreise: ein ganzes Jahr');
}

// haZeilen: Ausgangszeile mit sum 0, dann fortlaufend; Monate in Ortszeit
{
  const s = SRC.homeassistant.statistics[0];
  const rows = haZeilen(s);
  eq(rows.length, s.values.length + 1, 'haZeilen: eine Zeile je Stunde und die Ausgangszeile');
  eq(rows[0].sum, 0, 'haZeilen: sum beginnt bei 0');
  eq(Math.round(rows.at(-1).sum * 1000), sumOf(s.values), 'haZeilen: sum am Ende = Summe der Stunden');
  eq(Math.round(rows.at(-1).state * 1000), Math.round(s.state_start * 1000) + sumOf(s.values), 'haZeilen: state = Zählerstand');
  const k = s.statistic_id.replace('demohaus:', '');
  const jan = SRC.truth.meters[k].values.reduce((t, v, i) => t + (addDays(SRC.truth.from, i).startsWith('2026-01') ? v : 0), 0);
  eq(Math.round(haMonate(s)['2026-01'] * 1000), jan, 'haMonate: Januar 2026 = Summe der Tage');
  const lm = ladeMonate(SRC.evcc.sessions.map(x => ({ created: x.created, kwh: x.charged_kwh })));
  const wbJan = SRC.truth.meters.strom_wallbox.values.reduce((t, v, i) => t + (addDays(SRC.truth.from, i).startsWith('2026-01') ? v : 0), 0);
  eq(Math.round(lm['2026-01'] * 1000), wbJan, 'ladeMonate: Januar 2026 = Wallbox');
}

// Plätze auf einen Tag mit anderer Länge: Summe bleibt, 2 Uhr fehlt bzw. kommt zweimal; Preise werden nicht geteilt
{
  const h24 = Array.from({ length: 24 }, (_, l) => ({ label: l, value: 10 + l }));
  const spring = stundenAufTag(h24, '2027-03-28');
  eq(spring.length, 23, 'Sommerzeit: 23 Stunden');
  eq(sumOf(spring), sumOf(h24.map(x => x.value)), 'Sommerzeit: Summe bleibt');
  eq(spring[2], 12 + 13, 'Sommerzeit: 2 Uhr geht in 3 Uhr');
  const autumn = stundenAufTag(h24, '2026-10-25');
  eq(autumn.length, 25, 'Winterzeit: 25 Stunden');
  eq(sumOf(autumn), sumOf(h24.map(x => x.value)), 'Winterzeit: Summe bleibt');
  eq([autumn[2], autumn[3]], [6, 6], 'Winterzeit: die doppelte 2 Uhr teilt sich den Wert');
  eq(stundenAufTag(h24, '2026-07-01'), h24.map(x => x.value), 'gleich lange Tage: Stunde für Stunde');
  const q96 = dayInfo('2026-07-01', 15).labels.map((min, i) => ({ min, value: i }));
  const q92 = aufTag(q96, '2027-03-28', 15, 'sum');
  eq([q92.length, sumOf(q92), q92[8]], [92, sumOf(q96.map(x => x.value)), 8 + 12], 'Viertelstunden zur Sommerzeit: 92, Summe bleibt, 2:00 geht in 3:00');
  const p100 = aufTag(q96, '2026-10-25', 15, 'copy');
  eq([p100.length, p100[8], p100[12]], [100, 8, 8], 'Preise zur Winterzeit: die doppelte Viertelstunde trägt denselben Preis');
  const p96 = aufTag(dayInfo('2027-03-28', 15).labels.map((min, i) => ({ min, value: i })), '2026-07-01', 15, 'copy');
  eq([p96.length, p96[8]], [96, 4], 'Preise aus einem Tag ohne 2 Uhr: der Wert eine Stunde früher');
}
eq(shiftText('2026-03-28T19:05:00+01:00', 1), '2026-03-29T19:05:00+02:00', 'Zeitstempel über die Sommerzeit: Uhrzeit bleibt, Versatz neu');
eq(shiftText('2024-02-29', (d) => addYears(d, 1)), '2025-02-28', 'um ein Jahr: der 29.02. wird zum 28.02.');
// Kündigungstag wie ContractService::lastNoticeDay (Beispiele aus dessen Kommentar)
eq([lastNoticeDay('2028-02-29', 1), lastNoticeDay('2029-09-30', 6), lastNoticeDay('2028-05-15', 1), lastNoticeDay('2026-03-31', 1)],
  ['2028-01-31', '2029-03-31', '2028-04-15', '2026-02-28'], 'Kündigungstag zum Monatsletzten und zum Tag');
eq(shiftText('20260528-0a1b2c3d', 10), '20260607-0a1b2c3d', 'Kennung einer Ablesung wandert mit');
eq(shiftText('reminder-rem_1@2026-09-10', -3), 'reminder-rem_1@2026-09-07', 'Vorkommen eines Hinweises');
eq([jahreBis('2026-05-31', '2026-05-31'), jahreBis('2026-05-31', '2027-05-30'), jahreBis('2026-05-31', '2027-05-31'), jahreBis('2026-05-31', '2025-06-01')],
  [0, 0, 1, -1], 'ganze Jahre bis gestern');
eq([fensterBeginn('2026-12-08'), fensterBeginn('2027-02-15'), fensterBeginn('2026-01-01')], ['2026-10-01', '2026-12-01', '2025-11-01'],
  'Viertelstunden ab dem Ersten des vorvorigen Monats');

// ── ausrichten auf verschiedene Tage ─────────────────────────────────────
const monat = (from, values, m) => { let s = 0, n = 0; values.forEach((v, i) => { if (addDays(from, i).slice(5, 7) === m) { s += v; n++; } }); return n ? s / n : NaN; };
const TAGE = [
  ['2026-06-01', 'ohne Verschiebung'],
  ['2026-12-08', 'Winter, 190 Tage fortgeschrieben'],
  ['2027-02-15', 'Viertelstunden über den Jahreswechsel'],
  ['2027-03-29', 'gestern Beginn der Sommerzeit'],
  ['2026-10-26', 'gestern Ende der Sommerzeit'],
  ['2027-06-02', 'ein Jahr, 29.02.2024 fällt weg'],
  ['2028-03-02', 'kurz nach dem 29.02.2028 (fortgeschrieben)'],
  ['2029-03-01', 'zwei Jahre, 29.02.2028 verschoben'],
  ['2027-01-05', 'Rechnung 2026 erst seit Tagen fällig'],
  ['2027-03-01', 'Stichtag des Leads'],
  ['2027-10-15', 'Stichtag des Leads, ein Jahr, Schlussrechnung Wärmepumpe'],
  ['2026-09-15', 'Wärmepumpe gekündigt, Wechsel steht an'],
];
for (const [heute, was] of TAGE) {
  const r = ausrichten(SRC, heute);
  const gestern = addDays(heute, -1);
  const k = jahreBis(SRC.truth.to, gestern);
  const toK = addYears(SRC.truth.to, k);
  const w = `${heute} (${was})`;
  eq(r.jahre, k, `${w}: um ${k} Jahr(e)`);
  eq(r.truth.to, gestern, `${w}: letzter Tag gestern`);
  eq(r.truth.from, addYears(SRC.truth.from, k), `${w}: erster Tag um ganze Jahre`);
  eq(r.fortgeschrieben, daysBetween(toK, gestern), `${w}: fortgeschrieben bis gestern`);
  stimmig(r, w);

  // Werte: bis zum verschobenen Ende vom selben Kalendertag k Jahre zuvor, danach vom Vorjahrestag (fortgeschrieben)
  const dayOf = (i) => addDays(r.truth.from, i);
  const at = (key, day) => r.truth.meters[key].values[daysBetween(r.truth.from, day)];
  const src = (key, day) => SRC.truth.meters[key].values[daysBetween(SRC.truth.from, day)];
  let badShift = 0, badReplay = 0;
  for (const key of KEYS) {
    r.truth.meters[key].values.forEach((v, i) => {
      const t = dayOf(i);
      if (t <= toK) { if (v !== src(key, addYears(t, -k))) badShift++; } else if (v !== at(key, addYears(t, -1))) badReplay++;
    });
  }
  eq(badShift, 0, `${w}: bis ${toK} der Wert desselben Kalendertags ${k} Jahr(e) zuvor`);
  eq(badReplay, 0, `${w}: danach der Wert des Vorjahrestags`);
  // 29. Februar im Ziel ohne 29. Februar in der Quelle: wie der 28.02. (derselbe Quelltag)
  const quelleVon = (t) => (t <= toK ? addYears(t, -k) : addYears(addYears(t, -1), -k));
  for (const t of r.truth.meters.strom_haushalt.values.map((_, i) => dayOf(i)).filter(x => x.endsWith('-02-29'))) {
    if (!quelleVon(t).endsWith('-02-28')) continue;
    eq(KEYS.map(key => at(key, t)), KEYS.map(key => at(key, addDays(t, -1))), `${w}: ${t} aus dem 28.02. der Quelle`);
    const hs = r.homeassistant.statistics[0];
    ok(dayHours(t).length === 24 && hs.values.length > 0, `${w}: ${t} hat 24 Stunden in der Statistik`);
  }

  // Jahreszeit: Juli warm, Dezember kalt, PV im Juni ein Vielfaches des Dezembers, PV nur bei Tag
  const temps = r.energietracker.temperatures;
  const tDays = Object.keys(temps).sort();
  eq(tDays.at(-1), gestern, `${w}: Temperatur bis gestern`);
  const tMonat = (m) => { const v = tDays.filter(d => d.slice(5, 7) === m).map(d => temps[d].avg); return sumOf(v) / v.length; };
  ok(tMonat('07') > tMonat('12') + 10, `${w}: Juli (Ø ${tMonat('07').toFixed(1)} °C) wärmer als Dezember (Ø ${tMonat('12').toFixed(1)} °C)`);
  let badTemp = 0;
  for (const d of tDays) {
    const s = d <= toK ? addYears(d, -k) : addYears(addYears(d, -1), -k);
    if (s.slice(5, 7) !== d.slice(5, 7) || JSON.stringify(SRC.energietracker.temperatures[s]) !== JSON.stringify(temps[d])) badTemp++;
  }
  eq(badTemp, 0, `${w}: jede Temperatur vom selben Kalendertag der Quelle`);
  const pv = r.truth.meters.pv_erzeugung.values;
  ok(monat(r.truth.from, pv, '06') > 3 * monat(r.truth.from, pv, '12'), `${w}: PV im Juni ein Vielfaches des Dezembers`);
  const wp = r.truth.meters.strom_waermepumpe.values;
  ok(monat(r.truth.from, wp, '01') > 3 * monat(r.truth.from, wp, '07'), `${w}: Wärmepumpe im Januar ein Vielfaches des Julis`);
  const pvStat = r.homeassistant.statistics.find(s => s.statistic_id === 'demohaus:pv_erzeugung');
  let nachts = 0;
  for (const [day, hours] of jeTag(r.truth.from, pvStat.start, pvStat.values, 60)) {
    const labels = dayInfo(day).labels.map(x => x / 60);
    const dunkel = day.slice(5, 7) === '12' ? (h) => h < 7 || h >= 17 : (h) => h < 3 || h >= 23;
    hours.forEach((v, j) => { if (dunkel(labels[j]) && v > 0) nachts += v; });
  }
  eq(nachts, 0, `${w}: PV nur bei Tag (Dezember vor 7 und ab 17 Uhr, sonst 23 bis 3 Uhr: 0 Wh)`);

  // Ladevorgänge: Uhrzeit des Ansteckens wie am Quelltag
  const srcTimes = new Map();
  for (const s of SRC.evcc.sessions) srcTimes.set(s.created.slice(0, 10), [...(srcTimes.get(s.created.slice(0, 10)) ?? []), s.created.slice(11, 19)]);
  let badTime = 0;
  for (const s of r.evcc.sessions) {
    const d = s.created.slice(0, 10);
    const q = d <= toK ? addYears(d, -k) : addYears(addYears(d, -1), -k);
    if (!(srcTimes.get(q) ?? []).includes(s.created.slice(11, 19))) badTime++;
  }
  eq(badTime, 0, `${w}: Uhrzeit des Ansteckens wie am Quelltag`);

  // Verträge, Rechnungen, Sonderzahlungen, Preise: um die ganzen Jahre (gleicher Kalendertag)
  const shifted = [];
  const nachgefuehrt = new Set(REGELN.laufzeit.map(x => x.contract_id));   // Nachtrag C: deren Ende führt „ausrichten“ nach
  for (const [u, d] of Object.entries(SRC.energietracker.utilities)) {
    for (const pot of ['contracts', 'bills']) {
      (d[pot] ?? []).forEach((x, i) => {
        const y = r.energietracker.utilities[u][pot][i];
        for (const f of ['start', 'end', 'period_from', 'period_to', 'issued_on', 'min_term_end', 'price_guarantee_until']) {
          if (pot === 'contracts' && nachgefuehrt.has(x.id) && ['end', 'min_term_end', 'price_guarantee_until'].includes(f)) continue;
          if (typeof x[f] === 'string') shifted.push([`${u}/${x.id}.${f}`, y[f], addYears(x[f], k)]);
        }
        for (const sp of x.special_payments ?? []) shifted.push([`${u}/${sp.id}.date`, y.special_payments.find(z => z.id === sp.id).date, addYears(sp.date, k)]);
        (x.working_prices ?? []).forEach((p, j) => shifted.push([`${u}/${x.id} Preis`, y.working_prices[j].from, addYears(p.from, k)]));
      });
    }
  }
  eq(shifted.filter(([, a, b]) => a !== b).map(([key, a, b]) => `${key}: ${a} statt ${b}`).slice(0, 3), [], `${w}: Verträge und Rechnungen um ${k} Jahr(e) (${shifted.length} Daten)`);
  // Börsenpreise je Monat: gleiche Monate, nur das Jahr; bis zum Monat von gestern
  const mp = r.energietracker.market_prices.months;
  eq(mp[`${2025 + k}-01`], SRC.energietracker.market_prices.months['2025-01'], `${w}: Börsenpreis Januar ${2025 + k} = Januar 2025`);
  eq(Object.keys(mp).sort().at(-1), gestern.slice(0, 7), `${w}: Börsenpreise bis zum Monat von gestern`);

  vertraegeUndRechnungen(r, heute, w);

  // Termine wie DemoDataAligner: der früheste aktive seit 7 Tagen fällig, erledigt-am nie nach heute
  const due = r.energietracker.reminders.filter(x => x.active !== false).map(x => x.next_due).sort()[0];
  eq(due, addDays(heute, -7), `${w}: frühester Termin seit 7 Tagen fällig`);
  eq(r.terminDelta, reminderShift(SRC.energietracker.reminders, heute), `${w}: Termine um reminderShift`);
  ok(r.energietracker.reminders.every(x => !x.last_done || x.last_done <= heute), `${w}: erledigt-am nie nach heute`);
  ok(r.energietracker.activity.every(e => !e.done_on || e.done_on <= heute), `${w}: Verlauf nie nach heute`);

  // Viertelstunden: das ganze Vorjahr von heute (Flexibilität) und vom Ersten des vorvorigen Monats bis gestern
  // (Tagesfilm), je Zähler und Jahr eine Reihe, dazu der Preis
  const vj = +heute.slice(0, 4) - 1;
  eq(r.fenster, [fensterBeginn(heute), gestern], `${w}: Fenster der Viertelstunden`);
  eq(r.vorjahr, [`${vj}-01-01`, `${vj}-12-31` > gestern ? gestern : `${vj}-12-31`], `${w}: Vorjahr ${vj} ganz`);
  const mitQ = r.truth.meters.strom_haushalt.values.map((_, i) => dayOf(i)).filter(t => t >= r.fenster[0] || (t >= r.vorjahr[0] && t <= r.vorjahr[1]));
  const jahre = [...new Set(mitQ.map(t => t.slice(0, 4)))];
  eq(r.energietracker.intervals.series.length, 8 * jahre.length, `${w}: 7 Zähler und Börsenpreis je Jahr (${jahre.join(', ')})`);
  const qh = r.energietracker.intervals.series.filter(s => s.meter_id === 'm_strom_haushalt').reduce((t, s) => t + s.filled, 0);
  eq(qh, mitQ.reduce((t, d) => t + dayInfo(d, 15).starts.length, 0), `${w}: jede Viertelstunde im Vorjahr und im Fenster (${mitQ.length} Tage)`);
  const preisVj = r.energietracker.intervals.series.find(s => s.id === `p-de-lu-${vj}`);
  const imVorjahr = mitQ.filter(t => t.startsWith(String(vj)));
  eq(preisVj?.filled, imVorjahr.reduce((t, d) => t + dayInfo(d, 15).starts.length, 0), `${w}: Börsenpreis an jedem Tag des Vorjahrs mit Viertelstunden`);
  ok(imVorjahr[0] === `${vj}-01-01`, `${w}: Vorjahr ab dem 1. Januar`);
}

// Englisch: Texte aus translations.json, Namen der Statistik, Fahrzeug, Kennung der Ladevorgänge mit dem neuen Namen
{
  const r = ausrichten(SRC, '2026-12-08', { sprache: 'en', strings: STRINGS });
  const wp = r.energietracker.utilities.strom.meters.find(m => m.id === 'm_strom_waermepumpe');
  eq(wp.name, 'Heat pump', 'en: Zählername übersetzt');
  eq(r.evcc.vehicle, 'Company car', 'en: Fahrzeug in evcc');
  eq([...new Set(r.energietracker.ev_sessions.map(s => s.vehicle))], ['Company car'], 'en: Fahrzeug im Energietracker');
  eq(r.homeassistant.statistics.find(s => s.statistic_id === 'demohaus:wasser').name, 'Demo house water', 'en: Name der Statistik');
  eq(r.homeassistant.energy.device_consumption[0].name, 'Heat pump', 'en: Gerät im Energie-Dashboard');
  eq(r.energietracker.settings.language, 'en', 'en: Sprache der Sicherung');
  eq(SRC.homeassistant.energy.device_consumption[0].name, 'Wärmepumpe', 'en: die Quelle bleibt deutsch');
  stimmig(r, 'en');
  const hh = r.energietracker.utilities.strom.contracts.find(c => c.id === 'c_strom_online');
  eq(hh.provider, 'Sample Energy', 'en: Versorger übersetzt');
}

/**
 * Nachtrag E — die deutschen Texte des Demohaushalts: wie DemoDataTranslatorTest sie sammelt (Felder name, notes, note,
 * reason, label, tariff_name, shadow_label, title; im Verlauf Notiz, Titel ohne Katalogschlüssel, Bausteine), dazu die
 * erfundenen Versorger (auch im Verlauf), Ladepunkt und Fahrzeug, Namen der Statistik und der Geräte. Nicht dabei: Namen
 * von Personen, der Ort, Titel mit Katalogschlüssel (die Oberfläche setzt sie aus Schlüssel und Bausteinen neu).
 */
function texte(d) {
  const out = new Set();
  const F = ['name', 'notes', 'note', 'reason', 'label', 'tariff_name', 'shadow_label', 'title', 'provider', 'supplier'];
  const lauf = (n, k = '') => {
    if (Array.isArray(n)) n.forEach(v => lauf(v, k));
    else if (n && typeof n === 'object') for (const [kk, v] of Object.entries(n)) lauf(v, kk);
    else if (typeof n === 'string' && F.includes(k)) out.add(n);
  };
  const et = d.energietracker;
  for (const part of ['utilities', 'reminders', 'tenancies', 'tenancy_statements']) lauf(et[part]);
  for (const e of et.activity ?? []) {
    out.add(e.note);
    if (!e.title_key) out.add(e.title);
    for (const k of ['title', 'label', 'meter', 'provider']) out.add(e.params?.[k]);
    out.add(e.reason?.params?.provider);
  }
  for (const s of [...(et.ev_sessions ?? []), d.evcc, ...d.evcc.sessions]) { out.add(s.loadpoint); out.add(s.vehicle); }
  for (const s of d.homeassistant.statistics) out.add(s.name);
  for (const x of d.homeassistant.energy?.device_consumption ?? []) out.add(x.name);
  return new Set([...out].filter(t => typeof t === 'string' && t.trim() !== ''));
}
// Nach --sprache en bleibt keiner der bekannten deutschen Texte stehen (am 01.03.2027 mit nachgelegten Abrechnungen)
{
  const deTexte = texte(ausrichten(SRC, '2027-03-01'));
  const enTexte = texte(ausrichten(SRC, '2027-03-01', { sprache: 'en', strings: STRINGS }));
  eq([...deTexte].filter(t => !STRINGS[t]?.en), [], `en: jeder der ${deTexte.size} deutschen Texte hat eine englische Fassung`);
  eq([...enTexte].filter(t => deTexte.has(t) && STRINGS[t]?.en !== t), [], 'en: kein deutscher Text bleibt stehen');
  ok([...deTexte].some(t => t === 'Beispiel-Energie') && !enTexte.has('Beispiel-Energie'), 'en: „Beispiel-Energie“ geprüft und übersetzt');
}

console.log(`demohaus: ${passed} ok, ${failed} Fehler`);
process.exit(failed ? 1 : 0);
