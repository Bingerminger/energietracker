// =====================================================================
// v3.15.0 (K4, E76 R1) — Werkstatt: „Wie sicher ist das?“ Reine Funktionen ohne DOM.
//
// Die Rechnung macht der Server (POST /api/forecast/scenario/stages/uncertainty, ScenarioUncertainty): Sobol-Punkte mit
// Owen-Verwürfelung, Preise, Arbeitszahl, Wetter und Ertrag. Die Seite schickt denselben Körper wie die schnelle Anfrage
// der drei Stufen (lib/werkstatt.js stagesBody mit der Wahl, ohne Suche) und zeigt nur Zahlen der Antwort.
// =====================================================================

export const UNCERTAINTY_PATH = '/api/forecast/scenario/stages/uncertainty';

/** Größen mit eigenem Namen im Katalog (werkstatt.sure.dim.*); eine neue steht bis zu ihrem Text mit dem Schlüssel da. */
export const DIM_KEYS = ['fuel_growth', 'jaz', 'pv_yield', 'power_growth', 'maintenance', 'interest', 'heat'];
/** Was die Rechnung nicht enthält (werkstatt.sure.not.*). */
export const NOT_INCLUDED = ['climate_trend', 'co2_path_after_2027', 'water_price', 'feed_in_rate', 'quantity_interactions'];
/**
 * v3.15.0 (co2w, E90, Auftrag 3) — die Punkte unter „nicht enthalten“ als Katalogschlüssel mit Werten. Mit CO₂-Szenario
 * (`co2_scenario` der Antwort) nennt der Weg des CO₂-Preises den eingetragenen Wert: gerechnet als fester Pfad, ohne Streuung.
 * Bericht gleich (WorkshopReportModel::chUncertainty).
 * @returns {Array<{key:string, params:object}>}
 */
export function notIncludedRows(u) {
  const c = u?.co2_scenario;
  const set = c && typeof c.eur_t === 'number' && Number.isFinite(c.eur_t) && Number.isInteger(c.from);
  return (u?.not_included || []).map(k => (k === 'co2_path_after_2027' && set
    ? { key: 'werkstatt.sure.not.co2_path_after_2027_set', params: { eur: c.eur_t, year: c.from } }
    : { key: `werkstatt.sure.not.${NOT_INCLUDED.includes(k) ? k : 'other'}`, params: { key: k } }));
}
/** Eine Zeile im Tornado, die weniger als 1 € bewegt, zeigt die Seite nicht (die Größe wirkt hier nicht). */
export const TORNADO_MIN_EUR = 1;

/**
 * v3.15.0 (K3b, Befund Lead) — Name einer Größe: Die Preisentwicklung der Brennstoffe nennt den Energieträger, dessen Preisreihe
 * gilt (`dims[].carrier`, die erste Heizung des Hauses), etwa „Preis für Fernwärme, Änderung im Jahr“. Bericht gleich
 * (WorkshopReportModel::dimLabel). Rückgabe: Katalogschlüssel und, wenn genannt, die Verbrauchsart.
 */
export function dimText(u, key) {
  if (key === 'fuel_growth') {
    const d = (u?.dims || []).find(x => x.key === key);
    const carrier = d?.carrier ?? d?.origin?.detail?.carrier ?? null;
    if (carrier) return { key: 'werkstatt.sure.dim.fuelOf', carrier };
  }
  return { key: DIM_KEYS.includes(key) ? `werkstatt.sure.dim.${key}` : 'werkstatt.sure.dim.other', carrier: null };
}

/** Auf 10 € gerundet, mit Vorzeichen (so genau ist eine Spanne über 20 Jahre). */
export const round10 = (v) => (typeof v === 'number' && Number.isFinite(v) ? Math.round(v / 10) * 10 : null);

/**
 * Was die Seite zu einer Variante zeigt (Vorgabe: die gewählte Lösung, `chosen`).
 * `state`: `ok` mit Satz, `none` ohne (nicht rechenbar, keine Anschaffung, Antwort ungültig).
 * @param {object|null} u  Antwort
 * @param {string} key
 */
export function sureView(u, key = 'chosen') {
  if (!u?.valid) return { state: 'none', reason: u?.reason_code ?? null };
  const v = (u.variants || []).find(x => x.key === key);
  if (!v || v.reason_code || !v.saving_eur || !v.pays_off) return { state: 'none', reason: v?.reason_code ?? null };
  const s = v.saving_eur;
  return {
    // v3.15.1 (#148) — `share` ungerundet: „in keinem der Fälle“ steht nur, wenn es wirklich keiner ist
    state: 'ok', key, share: v.pays_off.share, pct: Math.round(100 * v.pays_off.share), lo: Math.round(100 * v.pays_off.lo), hi: Math.round(100 * v.pays_off.hi),
    from: round10(s.p10), to: round10(s.p90), mid: round10(s.p50), mean: s.mean, err: s.err, years: u.horizon_years ?? 20,
    paidYear: v.paid_year?.p50 ?? null, month: v.month_eur || null, n: u.n, r: u.r, ms: u.ms ?? null, jaz: v.jaz ?? null,
  };
}

/** Tornado: Zeilen mit Wirkung, wie der Server sie sortiert hat. */
export function tornadoRows(u) {
  return (u?.tornado || []).filter(x => Math.abs(x.span_eur) >= TORNADO_MIN_EUR)
    .map(x => ({ key: x.key, low: x.low.saving_eur, high: x.high.saving_eur, atLow: x.low.at, atHigh: x.high.at, span: x.span_eur,
      from: Math.min(x.low.saving_eur, x.high.saving_eur), to: Math.max(x.low.saving_eur, x.high.saving_eur) }));
}

/**
 * v3.15.0 (K3b, Lead F5 A) — Größen ohne Wirkung auf diese Wahl (niedrig und hoch fast gleich): Sie stehen nicht im Tornado,
 * sondern in einem Satz darunter („Ändert bei dieser Wahl nichts: …“). Seite und Bericht gleich (WorkshopReportModel, dieselbe Grenze).
 */
export function tornadoIdle(u) {
  return (u?.tornado || []).filter(x => !(Math.abs(x.span_eur) >= TORNADO_MIN_EUR)).map(x => x.key);
}

/** Fächer: je Jahr P10 … P90 der aufgelaufenen Ersparnis. */
export function fanRows(u, key = 'chosen') {
  const v = (u?.variants || []).find(x => x.key === key);
  return (v?.fan || []).map(f => ({ year: f.year, p10: f.p10, p25: f.p25, p50: f.p50, p75: f.p75, p90: f.p90 }));
}

/** Bezahlt nach: Anteil je vollem Jahr, zuletzt „später oder nie“ (`beyond`); Jahre ohne Fall entfallen. */
export function paidRows(u, key = 'chosen') {
  const v = (u?.variants || []).find(x => x.key === key);
  const h = v?.paid_year?.hist || {};
  return Object.entries(h).filter(([, share]) => share > 0)
    .map(([k, share]) => ({ key: k, years: k === 'beyond' ? null : Number(k), share }))
    .sort((a, b) => (a.years ?? Infinity) - (b.years ?? Infinity));
}

/** Die Größen mit Wirkung für „So ist gerechnet“ (Mitte, Streuung, Herkunft). */
export function dimRows(u) {
  return (u?.dims || []).filter(d => d.active && d.sd > 0).map(d => ({ key: d.key, dist: d.dist, mean: d.mean, sd: d.sd, unit: d.unit, origin: d.origin?.origin || 'assumption',
    source: d.origin?.source_name || null, url: d.origin?.source_url || null }));
}
