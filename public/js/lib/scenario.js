// =====================================================================
// v3.6.0 (F1031) — Prognose-Werkstatt: Zustand, Beispielszenarien, Anfrage.
//
// Reine Funktionen ohne DOM und ohne Übersetzung — die Werkstatt
// (views/forecast.js), die Druckansicht (views/scenario-print.js) und der
// Bau der Pages-Demo (tools/build-demo.mjs) benutzen dieselben. Gerechnet
// wird nur auf dem Server (POST /api/forecast/scenario); hier entsteht nur
// die Anfrage — immer gleich aufgebaut, damit die Demo ihre vorgerechneten
// Antworten wiederfindet (demo-key.js: demoBodyKey).
//
// Gespeicherte Szenarien liegen je Gerät im Browser (localStorage) — nichts
// davon verlässt das Gerät ohne Klick.
// =====================================================================

export const MAX_MEASURES = 10;
export const STORE_KEY = 'et-scenarios';
export const CURRENT_KEY = 'et-scenario-current';

/** Ausgangszustand: keine Änderung. */
export function defaultState(utility = '', meterId = '') {
  return {
    utility, meter_id: meterId, model: 'standard', regression: null,
    winter_pct: 0, room_temp_delta: 0, saving_pct: 0, baseload_pct: 0,
    ev_km: 0, ev_kwh_per_100km: null, jaz_from: null, jaz_to: null,
    measures: [], tariff: { kind: 'current' }, budget_eur: null,
    // v3.12.0 (F1040, Phase 2) — Lieferungen und PV
    price_pct: 0, replace: null, pv_size_pct: 0, pv_kwp_now: null, battery_kwh: 0, self_use_pct: 0, feed_in_ct: null,
  };
}

// ── v3.12.0 (F1040) — Profil der Fachgruppe ───────────────────────────
// Beispiele, Maßnahmen und Worte kommen aus der Antwort des Servers
// (ScenarioProfile.php). Hier steht kein eigenes Wissen darüber.

const profilePresets = (r) => (r?.valid ? r?.profile?.presets : null) || [];

/** Ein Beispiel aus dem Profil, null wenn es hier nicht angeboten wird. */
export function presetOf(baselineResult, id) {
  return profilePresets(baselineResult).find(p => p.id === id) || null;
}

/** Beispielszenario auf einen frischen Zustand anwenden (gleicher Zähler). */
export function presetState(id, base, baselineResult) {
  const fresh = defaultState(base.utility, base.meter_id);
  const p = presetOf(baselineResult, id);
  return p ? { ...fresh, ...JSON.parse(JSON.stringify(p.apply)) } : fresh;
}

/** Beispielszenarien, die zu diesem Zähler passen. */
export function presetsFor(baselineResult) {
  return profilePresets(baselineResult).map(p => p.id);
}

/** Sprung `?preset=`: die Kennung selbst oder ihre Weiterleitung, sonst null. */
export function resolvePreset(id, baselineResult) {
  if (presetOf(baselineResult, id)) return id;
  const to = baselineResult?.profile?.preset_redirects?.[id];
  return to && presetOf(baselineResult, to) ? to : null;
}

// ── v3.15.0 (W2a, E57) — Beispiele addieren sich ──────────────────────
// Ein Klick ergänzt die Stellschrauben, statt sie zu ersetzen. Ein Beispiel bleibt gewählt, solange seine Werte im
// Zustand stehen; ein zweites auf demselben Regler ersetzt das erste. Maßnahmen aus Beispielen stehen in der
// Reihenfolge des Profils hinter den eigenen, so ergibt dieselbe Wahl dieselbe Anfrage (die Demo findet ihre Antworten).

const clone = (v) => JSON.parse(JSON.stringify(v));
const same = (a, b) => (a == null || b == null) ? a == null && b == null : Math.abs(Number(a) - Number(b)) < 1e-5;

/** Die Kennungen der Maßnahmen, die ein Beispiel dieses Profils anlegt, in der Reihenfolge des Profils. */
function presetMeasureIds(baselineResult) {
  return profilePresets(baselineResult).flatMap(p => (p.apply?.measures || []).map(m => String(m.id)));
}

/** Eigene Maßnahmen zuerst (wie sie stehen), dann die der Beispiele in der Reihenfolge des Profils. */
function orderMeasures(list, baselineResult) {
  const ids = presetMeasureIds(baselineResult);
  const own = list.filter(m => !ids.includes(String(m.id)));
  const fromPresets = list.filter(m => ids.includes(String(m.id))).sort((a, b) => ids.indexOf(String(a.id)) - ids.indexOf(String(b.id)));
  return [...own, ...fromPresets];
}

/** Steht ein Eingabewert des Beispiels so im Zustand? Zahlen mit Toleranz (Formularfelder runden auf 6 Stellen). */
function holds(key, want, st) {
  if (key === 'measures') {
    return (want || []).every(w => (st.measures || []).some(m => String(m.id) === String(w.id) && (m.kind || 'other') === (w.kind || 'other')
      && same(num(m.heat_pct) ?? 0, w.heat_pct ?? 0) && same(num(m.base_pct) ?? 0, w.base_pct ?? 0) && m.active !== false));
  }
  if (want && typeof want === 'object') {
    const have = st[key];
    return !!have && Object.entries(want).every(([k, v]) => (typeof v === 'number' ? same(num(have[k]), v) : String(have[k] ?? '') === String(v ?? '')));
  }
  return typeof want === 'number' ? same(num(st[key]) ?? 0, want) : st[key] === want;
}

/** Ist das Beispiel `id` im Zustand gesetzt (alle seine Werte)? */
export function presetHolds(id, state, baselineResult) {
  const p = presetOf(baselineResult, id);
  return !!p && Object.entries(p.apply || {}).every(([k, v]) => holds(k, v, state || {}));
}

/** Das Beispiel `id` zum Zustand hinzunehmen. Ohne Platz für seine Maßnahme bleibt der Zustand, wie er ist. */
export function addPreset(id, state, baselineResult) {
  const p = presetOf(baselineResult, id);
  const next = clone(state);
  if (!p) return next;
  for (const [k, v] of Object.entries(clone(p.apply || {}))) {
    if (k !== 'measures') { next[k] = v; continue; }
    const ids = new Set(v.map(m => String(m.id)));
    const kept = (next.measures || []).filter(m => !ids.has(String(m.id)));
    if (kept.length + v.length > MAX_MEASURES) return clone(state);
    next.measures = orderMeasures([...kept, ...v], baselineResult);
  }
  return next;
}

/** Das Beispiel `id` herausnehmen: seine Regler zurück auf den Ausgangswert, seine Maßnahmen weg. */
export function removePreset(id, state, baselineResult) {
  const p = presetOf(baselineResult, id);
  const next = clone(state);
  if (!p) return next;
  const d = defaultState(next.utility, next.meter_id);
  for (const k of Object.keys(p.apply || {})) {
    if (k === 'measures') {
      const ids = new Set((p.apply.measures || []).map(m => String(m.id)));
      next.measures = (next.measures || []).filter(m => !ids.has(String(m.id)));
    } else next[k] = clone(d[k] ?? null);
  }
  return next;
}

/** Die gewählten Beispiele, die noch gelten, in der Reihenfolge des Profils. */
export function heldPresets(ids, state, baselineResult) {
  const order = presetsFor(baselineResult);
  return [...new Set(ids || [])].filter(id => presetHolds(id, state, baselineResult)).sort((a, b) => order.indexOf(a) - order.indexOf(b));
}

/** Gleiche Anfrage, gleich in welcher Reihenfolge Felder und Maßnahmen stehen. */
function canonical(v) {
  if (Array.isArray(v)) return v.map(canonical);
  if (v && typeof v === 'object') return Object.fromEntries(Object.keys(v).sort().map(k => [k, canonical(v[k])]));
  return v;
}
const bodyKey = (s) => {
  const b = scenarioBody(s);
  b.measures = [...b.measures].sort((x, y) => (x.id < y.id ? -1 : x.id > y.id ? 1 : 0));
  return JSON.stringify(canonical(b));
};

/** Besteht der Zustand nur aus diesen Beispielen (nichts sonst geändert)? */
export function onlyPresets(ids, state, baselineResult) {
  if (!ids?.length) return false;
  let composed = defaultState(state.utility, state.meter_id);
  for (const id of ids) composed = addPreset(id, composed, baselineResult);
  return bodyKey(composed) === bodyKey(state);
}

/** Das Wort für den Teil ohne Wetterbezug (`scenario.base.<wort>.*`). */
export function baseWord(result) {
  return result?.profile?.base_word || 'baseload';
}

/**
 * Wie eine Maßnahme in dieser Art erscheint: wählbare Arten, ob sie passt,
 * welche Prozentfelder sichtbar sind. Eine gespeicherte Maßnahme, die nicht
 * mehr passt, bleibt mit ihren Werten sichtbar und rechnet gleich; die Art
 * selbst fließt nicht in die Rechnung ein.
 */
export function measureView(result, m) {
  const list = result?.profile?.measures;
  const raw = m.kind || 'other';
  if (!list) return { kinds: [raw], kind: raw, fits: true, heat: true, base: true };
  const kind = result.profile.kind_aliases?.[raw] || raw;
  const def = list.find(x => x.kind === kind);
  const kinds = list.map(x => x.kind);
  if (!def) kinds.push(kind);
  return {
    kinds, kind, fits: !!def,
    heat: !!def?.levers.includes('heat') || !!m.heat_pct,
    base: !!def?.levers.includes('base') || !!m.base_pct,
  };
}

const num = (v) => {
  if (v === '' || v == null) return null;
  const n = Number(v);
  return Number.isFinite(n) ? n : null;
};

/**
 * Die Anfrage zu einem Zustand — immer dieselben Felder in derselben
 * Reihenfolge, Leeres mit seinem Ausgangswert. Optionale Felder nur, wenn
 * gesetzt.
 */
export function scenarioBody(s) {
  const tariff = s.tariff || { kind: 'current' };
  const t = { kind: tariff.kind || 'current' };
  if (t.kind === 'contract') t.contract_id = String(tariff.contract_id || '');
  if (t.kind === 'custom') {
    t.working_price_ct = num(tariff.working_price_ct);
    t.base_eur_month = num(tariff.base_eur_month) ?? 0;
  }
  const body = {
    utility: s.utility,
    meter_id: s.meter_id,
    model: s.model || 'standard',
    winter_pct: num(s.winter_pct) ?? 0,
    room_temp_delta: num(s.room_temp_delta) ?? 0,
    saving_pct: num(s.saving_pct) ?? 0,
    baseload_pct: num(s.baseload_pct) ?? 0,
    ev_km: num(s.ev_km) ?? 0,
    measures: (s.measures || []).slice(0, MAX_MEASURES).map(m => ({
      id: String(m.id),
      kind: m.kind || null,
      label: String(m.label || ''),
      heat_pct: num(m.heat_pct) ?? 0,
      base_pct: num(m.base_pct) ?? 0,
      cost_eur: num(m.cost_eur),
      active: m.active !== false,
    })),
    tariff: t,
  };
  if (s.regression) body.regression = s.regression;
  if (num(s.ev_kwh_per_100km) != null) body.ev_kwh_per_100km = num(s.ev_kwh_per_100km);
  if (num(s.jaz_from) != null && num(s.jaz_to) != null) { body.jaz_from = num(s.jaz_from); body.jaz_to = num(s.jaz_to); }
  if (num(s.budget_eur) != null) body.budget_eur = num(s.budget_eur);
  // v3.12.0 (F1040, Phase 2) — nur, wenn gesetzt: Anfragen der übrigen Arten bleiben, wie sie waren
  for (const k of ['price_pct', 'pv_size_pct', 'battery_kwh', 'self_use_pct']) if (num(s[k])) body[k] = num(s[k]);
  for (const k of ['pv_kwp_now', 'feed_in_ct']) if (num(s[k]) != null) body[k] = num(s[k]);
  if (s.replace?.to) {
    const r = { to: String(s.replace.to) };
    for (const k of ['efficiency_old', 'efficiency_new', 'jaz', 'power_ct', 'pellet_ct', 'invest_eur']) if (num(s.replace[k]) != null) r[k] = num(s.replace[k]);
    body.replace = r;
  }
  return body;
}

/** Ändert das Szenario etwas gegenüber dem Ausgangsfall? */
export function isBaseline(s) {
  const b = scenarioBody(s);
  return b.winter_pct === 0 && b.room_temp_delta === 0 && b.saving_pct === 0 && b.baseload_pct === 0
    && b.ev_km === 0 && b.tariff.kind === 'current' && !b.measures.some(m => m.active && (m.heat_pct || m.base_pct))
    && b.jaz_from == null
    && !b.price_pct && !b.replace && !b.pv_size_pct && !b.battery_kwh && !b.self_use_pct && b.feed_in_ct == null;
}

// ── Gespeicherte Szenarien (je Gerät) ─────────────────────────────────

// Im Browser ist globalThis das Fenster; in Tests (JSDOM) zählt dessen Speicher
const local = () => (typeof window !== 'undefined' && window.localStorage) || globalThis.localStorage;
const session = () => (typeof window !== 'undefined' && window.sessionStorage) || globalThis.sessionStorage;

function readStore(storage) {
  try {
    const list = JSON.parse(storage?.getItem(STORE_KEY) || '[]');
    return Array.isArray(list) ? list.filter(x => x && typeof x.name === 'string' && x.state) : [];
  } catch { return []; }
}

/** Gespeicherte Szenarien, neueste zuerst. */
export function savedScenarios(storage = local()) {
  return readStore(storage);
}

/** Speichern unter einem Namen (gleicher Name ersetzt). Höchstens 20. */
export function saveScenario(name, state, storage = local()) {
  const clean = String(name || '').trim().slice(0, 60);
  if (!clean) return false;
  const list = readStore(storage).filter(x => x.name !== clean);
  list.unshift({ name: clean, state: JSON.parse(JSON.stringify(state)), saved_at: new Date().toISOString() });
  try { storage?.setItem(STORE_KEY, JSON.stringify(list.slice(0, 20))); return true; } catch { return false; }
}

export function deleteScenario(name, storage = local()) {
  try { storage?.setItem(STORE_KEY, JSON.stringify(readStore(storage).filter(x => x.name !== name))); } catch { /* gesperrt */ }
}

/** Der Zustand der Werkstatt für die Druckansicht (diese Sitzung). */
export function rememberCurrent(state, name = '', storage = session()) {
  try { storage?.setItem(CURRENT_KEY, JSON.stringify({ name, state })); } catch { /* gesperrt */ }
}

export function currentScenario(storage = session()) {
  try {
    const v = JSON.parse(storage?.getItem(CURRENT_KEY) || 'null');
    return v && v.state ? v : null;
  } catch { return null; }
}

// ── CSV ───────────────────────────────────────────────────────────────

/**
 * Monatswerte als CSV (Semikolon, Punkt als Dezimalzeichen — wie CSV-Format 1
 * der App). `head` sind die übersetzten Spaltenköpfe.
 */
export function scenarioCsv(result, head) {
  const cols = ['ym', 'base_qty', 'scen_qty', 'base_cost', 'scen_cost', 'base_cum_cost', 'scen_cum_cost', 'advance'];
  const cell = (v) => (v == null ? '' : String(v));
  const quote = (s) => /[;"\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
  const lines = [cols.map((c, i) => quote(String(head?.[i] ?? c))).join(';')];
  for (const m of result?.months || []) lines.push(cols.map(c => cell(m[c])).join(';'));
  return lines.join('\n') + '\n';
}
