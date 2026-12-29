// =====================================================================
// v3.15.0 (K3, E83/E87) — Werkstatt in drei Stufen: Heute → Sofort sparen → Investieren. Reine Funktionen ohne DOM.
//
// Die Rechnung macht der Server (POST /api/forecast/scenario/stages, ScenarioStages). Hier steht nur:
//   • der Zustand der Seite und daraus der Körper der Anfrage (feste Reihenfolge: Die Pages-Demo findet ihre
//     vorgerechneten Antworten nur über denselben Körper, tools/build-demo.mjs nimmt dieselbe Funktion);
//   • was die Seite aus der Antwort zeigt. Gezeigt werden nur Beträge der Antwort; selbst gerechnet wird höchstens die
//     Differenz oder Summe zweier gezeigter Beträge, damit alles aufgeht, was nebeneinander steht.
//
// Werte mit Herkunft (`values[]`): Die Seite hält nur eigene Werte (`entered`). Ein Wert, der nicht gesendet wird, ist
// der Vorschlag des Servers (`used`); „zurück auf den Vorschlag“ heißt: aus der Anfrage nehmen.
// =====================================================================

import { LIMITS } from './werkstatt-limits.js';

export const STAGES_PATH = '/api/forecast/scenario/stages';
/** v3.15.0 (W5, Lead F5) — Grenzen der Regler, eine Quelle mit dem Server (Vorschläge der KI, WorkshopLimits). */
export { LIMITS };

/**
 * Die Hebel von Stufe 2 (kostet nichts). `field`: Feld unter `saving`; `sign`: Richtung im Körper (Raumtemperatur geht
 * nach unten); `start`: die Vorschläge des angenommenen Entwurfs K0 (Lead L-K3, F6); `needs`: Rolle eines Zählers der Antwort.
 * v3.15.0 (W5) — min, max, step und start aus lib/werkstatt-limits.js.
 */
const lever = (key) => { const { min, max, step, start } = LIMITS.levers[key]; return { key, min, max, step, start }; };
export const LEVERS = [
  { ...lever('room'), field: 'room_delta', sign: -1, needs: ['heat'], icon: 'art-waerme' },
  { ...lever('hot_water'), field: 'hot_water_pct', needs: ['heat', 'heat_pump'], icon: 'hahn' },
  { ...lever('standby'), field: 'standby_watt', needs: ['power'], icon: 'stecker' },
  { ...lever('dryer'), field: 'dryer_loads_week', needs: ['power'], icon: 'neustart' },
  { ...lever('water'), field: 'water_pct', needs: ['water'], icon: 'art-wasser' },
  { key: 'contract', toggle: true, start: true, needs: ['heat', 'power'], icon: 'dokument' },
  // v3.15.0 (W4, Lead F4 A) — „§ 14a anmelden“ für eine vorhandene Wärmepumpe oder Wallbox ohne Modul; `needs` p14a: die
  // Antwort nennt solche Geräte (`p14a.lever_devices`, leversFor). Vorgabe an; der Server rechnet ihn nur, wo es geht.
  { key: 'p14a', toggle: true, start: true, needs: ['p14a'], icon: 'art-strom' },
];
/** Verträge, die der Hebel „günstigerer Vertrag“ tauscht (ScenarioStages::normalize, saving.tariffs). */
export const TARIFF_CARRIERS = ['gas', 'strom', 'fernwaerme'];

/** Kacheln „Was kommt infrage?“ → `search.allow` (E-Auto ist kein Teil der Suche, es zählt auf beiden Seiten). */
export const TECH = ['pv', 'battery', 'heat_pump', 'hybrid', 'surface', 'roof', 'district', 'pellets', 'ev'];
/**
 * v3.15.1 (#148) — Schritte der Stufe 3 und Posten der Anschaffung ohne eigene Kachel heißen wie ihr Schritt bzw. ihr Feld. Bericht
 * gleich (WorkshopReportModel::TECH_NAMES).
 */
export const TECH_NAMES = { heating: 'werkstatt.x.way3.heating', p14a_new: 'werkstatt.p14a.stepNew', disconnect: 'werkstatt.value.disconnect_eur', p14a: 'werkstatt.value.p14a_install_eur' };
/** Katalogschlüssel des Namens eines Schritts (`stairs`, `steps`) der Stufe 3 oder eines Postens (`money.items`). */
export const techNameKey = (key) => TECH_NAMES[key] || `werkstatt.tech.${key}`;
/** Kacheln, die eine Heizung mit Brennstoff voraussetzen. */
export const HEAT_TECH = ['heat_pump', 'hybrid', 'surface', 'district', 'pellets'];
export const HEATINGS = ['stay', 'hybrid', 'heat_pump', 'district', 'pellets'];
/** v3.15.0 (K3b) — Ladezeit des E-Autos (ScenarioHousehold::EV_CHARGING), Smart Meter einer neuen PV (EEG 2027, E72). */
export const EV_CHARGING = ['night', 'day', 'even'];
export const SMART_METER = ['open', 'yes', 'no'];
/** Betrieb einer neuen Hybridheizung (ScenarioStages::HYBRID_MODES): günstigster Umschaltpunkt oder so oft wie möglich. */
export const HYBRID_MODES = ['cheapest', 'max'];
/** Modell der Prognose und Kurve des Heizmodells (ScenarioService::MODELS, REGRESSION_MODELS). */
export const MODELS = ['standard', 'last_year', 'trend'];
export const REGRESSION_MODELS = ['linear', 'polynomial', 'robust', 'segmented', 'sigmoid'];
/** Ersatz des Speichers: Richtwert des Servers, keiner oder eigener (nach Jahren, Betrag). */
export const REPLACEMENTS = ['default', 'none', 'own'];
export const SURFACES = ['old', 'large', 'floor', 'unsure'];
export const WINTERS = ['normal', 'cold', 'mild'];
export const MONEY_MODES = ['own', 'loan', 'mix'];
/** Vorschläge der Suche in fester Reihenfolge (ScenarioStages::search, `tags`). */
export const PROPOSAL_TAGS = ['smallest', 'lowest', 'fastest', 'most'];

/**
 * Werte, die die Seite als Feld anbietet: Schlüssel in `values[]` → Pfad im Körper. Was hier fehlt, steht nur zum Lesen da
 * (Annahmen der App wie Vorlauf oder Wirkungsgrad des Speichers).
 */
export const VALUE_PATHS = {
  efficiency: ['heat', 'efficiency'],
  jaz: ['invest', 'jaz'],
  pv_yield_per_kwp: ['invest', 'pv_yield_per_kwp'],
  feed_in_ct: ['invest', 'feed_in_ct'],
  district_ct: ['invest', 'district_ct'],
  district_base_eur_month: ['invest', 'district_base_eur_month'],
  roof_heat_pct: ['invest', 'roof_heat_pct'],
  dryer_kwh_per_load: ['saving', 'dryer_kwh_per_load'],
  heat_pump_eur: ['costs', 'heat_pump_eur'],
  hybrid_eur: ['costs', 'hybrid_eur'],
  district_eur: ['costs', 'district_eur'],
  surface_eur: ['costs', 'surface_eur'],
  roof_eur: ['costs', 'roof_eur'],
  pv_eur_per_kwp: ['costs', 'pv_eur_per_kwp'],
  battery_eur_per_kwh: ['costs', 'battery_eur_per_kwh'],
  plug_eur: ['costs', 'plug_eur'],
  boiler_new_eur: ['costs', 'boiler_new_eur'],
  disconnect_eur: ['costs', 'disconnect_eur'],
  subsidy_eur: ['costs', 'subsidy_eur'],
  loan_interest_pct: ['money', 'loan_interest_pct'],
  loan_years: ['money', 'loan_years'],
  // v3.15.0 (K3b) — Hebel aus K1-2 und der Experte: am Ende, damit Körper ohne diese Werte gleich bleiben (Pages-Demo)
  fuel_price_heizoel: ['saving', 'fuel_prices', 'heizoel'],
  fuel_price_pellets: ['saving', 'fuel_prices', 'pellets'],
  hp_kw_existing: ['heat', 'hp_kw'],
  pellet_eur_per_kg: ['invest', 'pellet_eur_per_kg'],
  pellets_eur: ['costs', 'pellets_eur'],
  pv_kwp_now: ['invest', 'pv_kwp_now'],
  hp_kw: ['invest', 'hp_kw'],
  maintenance_eur_year: ['money', 'maintenance_eur_year'],
  power_pct_year: ['money', 'power_pct_year'],
  fuel_pct_year: ['money', 'fuel_pct_year'],
  water_pct_year: ['money', 'water_pct_year'],
  feed_in_pct_year: ['money', 'feed_in_pct_year'],
  // v3.15.0 (W4) — § 14a: Netz-Arbeitspreis (Preisblatt des Netzbetreibers), Umbau für Modul 2
  p14a_ap_ct: ['p14a', 'ap_ct'],
  p14a_install_eur: ['p14a', 'install_eur'],
  // v3.15.0 (co2w, E90) — CO₂-Preis ab einem Jahr (Szenario der Prognose); ohne eigenen Wert der aus den Einstellungen
  co2_scenario_eur_t: ['money', 'co2_scenario_eur_t'],
  co2_scenario_from: ['money', 'co2_scenario_from'],
};
/** v3.15.0 (K3b) — wo ein Wert steht: Stufe 2 (Preis des Brennstoffs), Stufe 1 (vorhandene Wärmepumpe), Geld über die Jahre (Experte). */
export const VALUE_PLACE = {
  fuel_price_heizoel: 'saving', fuel_price_pellets: 'saving', hp_kw_existing: 'today',
  maintenance_eur_year: 'money', power_pct_year: 'money', fuel_pct_year: 'money', water_pct_year: 'money', feed_in_pct_year: 'money',
  co2_scenario_eur_t: 'money', co2_scenario_from: 'money',   // v3.15.0 (co2w)
};
/**
 * v3.15.0 (K3b) — Werte, deren Vorschlag der Server nennt, aber nur mit Eingabe rechnet (`used` null): Leistung der neuen
 * Wärmepumpe (Heizlast aus dem Verbrauch; ohne Eingabe keine Leistungsgrenze). Das Feld bleibt leer, der Vorschlag ist Platzhalter.
 */
export const SUGGEST_ONLY = new Set(['hp_kw']);
/** Geld über die Jahre (Experte, Stufe 3): Reihenfolge der Felder. */
export const MONEY_VALUES = ['power_pct_year', 'fuel_pct_year', 'water_pct_year', 'feed_in_pct_year', 'maintenance_eur_year', 'co2_scenario_eur_t', 'co2_scenario_from'];
/** v3.15.0 (co2w) — Werte, die nur ganze Zahlen kennen (ein Jahr); der Server weist andere ab. */
export const INTEGER_VALUES = new Set(['co2_scenario_from']);
/** v3.15.0 (co2w) — wo man einen Wert dauerhaft setzt (Einstellung): der Weg dorthin am Feld. */
export const VALUE_SETTING = { co2_scenario_eur_t: 'co2_price_scenario_eur_t', co2_scenario_from: 'co2_price_scenario_from' };
/** Grenzen der Felder wie ScenarioStages::normalize (Prüfung im Browser, der Server prüft noch einmal). */
export const VALUE_RANGE = {
  efficiency: [0.5, 1.1], jaz: [1, 8], pv_yield_per_kwp: [200, 2000], feed_in_ct: [0, 100], district_ct: [0, 100],
  district_base_eur_month: [0, 1000], roof_heat_pct: [0, 80], dryer_kwh_per_load: [0.1, 10], loan_interest_pct: [0, 20],
  loan_years: [LIMITS.loan_years.min, LIMITS.loan_years.max],   // v3.15.0 (W5) — eine Quelle mit dem Server
  // v3.15.0 (K3b)
  fuel_price_heizoel: [0.01, 20], fuel_price_pellets: [0.01, 20], hp_kw_existing: [0.5, 100], pellet_eur_per_kg: [0.01, 5], pv_kwp_now: [0.1, 1000],
  hp_kw: [0.5, 100], maintenance_eur_year: [0, 100000], power_pct_year: [-10, 20], fuel_pct_year: [-10, 20], water_pct_year: [-10, 20], feed_in_pct_year: [-10, 20],
  // v3.15.0 (W4)
  p14a_ap_ct: [0, 100], p14a_install_eur: [0, 100000],
  // v3.15.0 (co2w) — wie ForecastController und ScenarioStages::normalize
  co2_scenario_eur_t: [0, 1000], co2_scenario_from: [2021, 2100],
};
const COST_RANGE = [0, 1000000];
export const rangeOf = (key) => VALUE_RANGE[key] || COST_RANGE;
/** Welche Werte zu welcher Kachel gehören: Ohne die Kachel stehen sie nicht in „Preise und Werte“. */
export const VALUE_TECH = {
  heat_pump_eur: 'heat_pump', hybrid_eur: 'hybrid', district_eur: 'district', district_ct: 'district', district_base_eur_month: 'district',
  surface_eur: 'surface', roof_eur: 'roof', roof_heat_pct: 'roof', pv_eur_per_kwp: 'pv', feed_in_ct: 'pv', pv_yield_per_kwp: 'pv',
  battery_eur_per_kwh: 'battery', disconnect_eur: 'heat_pump', boiler_new_eur: 'heating', jaz: 'heat_pump', plug_eur: 'plug',
  // v3.15.0 (K3b) — Pellets als Heizung, PV erweitern, Leistung der neuen Wärmepumpe
  pellet_eur_per_kg: 'pellets', pellets_eur: 'pellets', pv_kwp_now: 'pv', hp_kw: 'heat_pump',
};
/**
 * Werte, die leer bleiben dürfen, ohne dass eine Wahl ausfällt (ScenarioStages: Arbeitszahl rechnet der Server aus den
 * Heizflächen, Abmelden und Förderung zählen nur, wenn eingetragen). Sie zählen nicht zu „n fehlen noch“.
 * v3.15.0 (Lead, L-K3f) — Wartung und Betrieb: belegt vorgeschlagen nur mit PV (L-K2 F3); ohne PV rechnet die Wahl mit 0 €, der
 * Wert fehlt also nicht. Der Bericht nimmt dieselbe Liste (WorkshopReportModel::OPTIONAL, Test in werkstatt-stages).
 */
export const OPTIONAL_VALUES = new Set(['jaz', 'disconnect_eur', 'subsidy_eur', 'hp_kw', 'pv_kwp_now', 'p14a_install_eur', 'co2_scenario_eur_t', 'maintenance_eur_year']);
/** Werte des Kredits: nur bei Kredit oder beidem. */
export const LOAN_VALUES = new Set(['loan_interest_pct', 'loan_years']);
/** Was Mieter in Stufe 3 sehen (Konzept 1, Auftrag 6). */
export const TENANT_VALUES = new Set(['plug_eur', 'dryer_kwh_per_load', 'subsidy_eur']);

/** Herkunft eines Werts → Marke am Feld (Lead L-K3, F4); v3.15.0 (K3b, F9 aus K2) `default`: eine Vorgabe der App (ScenarioStages::ORIGINS). */
export const ORIGINS = ['measured', 'house', 'entered', 'source', 'assumption', 'open', 'default'];
// v3.15.0 (co2w) — `settings`: aus den Einstellungen der App (CO₂-Preis ab einem Jahr), dieselbe Liste wie ScenarioStages::ORIGINS
ORIGINS.push('settings');
/**
 * v3.15.0 (K3b, F9 aus K2) — Hinweis eines Werts (`values[].hint`): woher man die Zahl bekommt oder wie sie zu lesen ist
 * (Katalog werkstatt.hint.*). Ein unbekannter Hinweis bleibt ohne Satz.
 */
export const HINT_CODES = new Set(['price_of_last_delivery', 'lighting_in_winter', 'size_of_existing_pv', 'feed_in_rate_at_commissioning',
  'published_by_supplier', 'subsidy_by_application', 'vehicle_data_sheet']);
// v3.15.0 (W4) — § 14a: Netz-Arbeitspreis, Umbau für Modul 2
for (const h of ['grid_price_sheet', 'second_metering_point']) HINT_CODES.add(h);
// v3.15.0 (eeg2, E72) — Vergütung neuer PV ab 20 kW oder Inbetriebnahme ab 2031: Marktwert ohne Zahl
HINT_CODES.add('market_value');
export const markOf = (v) => (ORIGINS.includes(v?.origin) ? v.origin : 'assumption');

/**
 * Der Zustand der Seite am Anfang. `tenant` aus der letzten Wahl auf diesem Gerät, sonst aus der Einstellung (startTenant).
 * @param {{tenant?: boolean}} [o]
 */
export function initialState({ tenant = false } = {}) {
  return {
    stage: 1, winter: 'normal', year: null, tenant: !!tenant, basis: 'saved', surface: null,
    saving: Object.fromEntries(LEVERS.map(l => [l.key, l.start])),
    measures: [], prices: {},
    allow: { pv: true, battery: true, heat_pump: true, hybrid: true, surface: true, roof: false, district: false, pellets: false, ev: false, plug: false },
    budget: 30000, hybridMode: 'cheapest', boilerDue: false,
    money: { mode: 'own', own_eur: null },
    ev: { km: 10000, kwh_per_100km: 18 },
    entered: {},
    pick: 'fastest', custom: null,
    // v3.15.0 (K3b) — Experte und Hebel aus K1-2; in der Anfrage nur, wenn gesetzt (Körper ohne sie bleiben gleich)
    model: 'standard', regression: null,          // Stufe 1: Modell der Prognose, Kurve des Heizmodells
    offers: {},                                   // Stufe 2: bestimmtes Angebot je Vertrag (contract_id)
    hybridSet: false, hpJaz: { from: null, to: null },   // Stufe 2: vorhandenen Hybrid einstellen, Wärmepumpe besser einstellen
    smartMeter: 'open', replace: 'default', replaceOwn: { years: null, eur: null }, discount: null,   // Stufe 3, Geld
    evMore: { charging: 'night', fuel: null, invest: null },   // E-Auto: Ladezeit, gesparter Kraftstoff, Anschaffung
    sd: {},                                       // „Wie sicher ist das?“: eigene Streuung je Größe (K4, uncertainty.sd)
  };
}

/**
 * v3.15.1 (#146) — „Wohnen“ am Anfang: die eigene Wahl auf diesem Gerät ('1' Miete, '0' Eigenheim); ohne sie die Einstellung des
 * Haushalts „Ich wohne“ (`wohnverhaeltnis`).
 * @param {?string} chosen  gemerkte Wahl oder null
 * @param {?object} settings
 */
export const startTenant = (chosen, settings) => (chosen === '1' || chosen === '0' ? chosen === '1' : settings?.wohnverhaeltnis === 'miete');

/**
 * v3.15.0 (skw, L-SK5) — das Budget begrenzt nur die Suche nach Vorschlägen: Eine eigene Wahl („Selbst daran drehen“, ein
 * übernommener Vorschlag der KI) bleibt stehen, bis ein Vorschlag gewählt wird. Bis dahin setzte jeder Schritt am Regler sie
 * still auf den Vorschlag zurück.
 */
export const withBudget = (st, n) => ({ ...st, budget: n });

/** Hebel auf null (Knopf „Alles auf null“); der Vertrag bleibt beim heutigen. */
export function zeroSaving(st) {
  // v3.15.0 (K3b) — dazu die Hebel aus K1-2 (Hybrid, Arbeitszahl, Angebot, Brennstoffpreis)
  const entered = Object.fromEntries(Object.entries(st.entered || {}).filter(([k]) => VALUE_PLACE[k] !== 'saving'));
  return { ...st, saving: Object.fromEntries(LEVERS.map(l => [l.key, l.toggle ? false : 0])), measures: [], prices: {},
    hybridSet: false, hpJaz: { from: null, to: null }, offers: {}, entered };
}

/**
 * v3.15.0 (K3b, Auftrag 1a, L-K4 F6) — der Körper für „Wie sicher ist das?“: derselbe wie die schnelle Anfrage, dazu die eigenen
 * Streuungen (`uncertainty.sd`), nur wenn welche gesetzt sind. Grenzen wie ScenarioUncertainty::SD_MAX.
 */
export const SD_MAX = { power_growth: 20, fuel_growth: 20, jaz: 1, heat: 50, pv_yield: 1000, maintenance: 2, interest: 10 };
export function withUncertainty(body, st) {
  const sd = Object.fromEntries(Object.entries(st?.sd || {}).filter(([k, v]) => k in SD_MAX && num(v) != null && v >= 0 && v <= SD_MAX[k]));
  return Object.keys(sd).length ? { ...body, uncertainty: { sd } } : body;
}
export const ownSdCount = (st) => Object.values(st?.sd || {}).filter(v => num(v) != null).length;
/**
 * v3.15.0 (K3b) — eigene Annahmen des Experten außerhalb von „Preise und Werte“ (Modell, Kurve, Abzinsung, Ersatz, Kraftstoff und
 * Mehrkosten des E-Autos): Sie zählen in „n eigene Werte“ mit, „Alle zurück“ setzt sie zurück (resetOwn).
 */
export const ownExtraCount = (st) => [st?.model && st.model !== 'standard', !!st?.regression, num(st?.discount) != null, st?.replace && st.replace !== 'default',
  num(st?.evMore?.fuel) != null, num(st?.evMore?.invest) != null].filter(Boolean).length;
export function resetOwn(st) {
  const s0 = initialState();
  return { ...st, entered: {}, sd: {}, model: s0.model, regression: s0.regression, discount: s0.discount, replace: s0.replace, replaceOwn: s0.replaceOwn,
    evMore: { ...s0.evMore, charging: st?.evMore?.charging || s0.evMore.charging } };
}

const num = (v) => (typeof v === 'number' && Number.isFinite(v) ? v : null);
const put = (o, path, v) => { let x = o; for (const k of path.slice(0, -1)) x = (x[k] ??= {}); x[path[path.length - 1]] = v; };

/**
 * Die Wahl einer Kombination (Vorschlag oder „Selbst daran drehen“) als Teil `invest` der Anfrage. Dach und
 * Balkonkraftwerk nehmen die Werte, mit denen die Suche sie gerechnet hat (ScenarioStages::search).
 * @param {{heating:string, hybrid_mode?:?string, surface_new?:?string, roof?:boolean, pv_kwp?:number, battery_kwh?:number, plug?:boolean}|null} c
 * @param {object} st
 */
export function choiceToInvest(c, st) {
  const roof = num(st.entered.roof_heat_pct);
  const out = { heating: c?.heating || 'stay' };
  if (out.heating === 'hybrid') out.hybrid_mode = c?.hybrid_mode || st.hybridMode;
  if (c?.surface_new) out.surface_new = c.surface_new;
  if (c?.roof && roof != null) out.roof_heat_pct = roof;
  // v3.15.0 (K3b) — ohne eigenen Anteil rechnet der Server das Dach mit dem Vorschlag der Dämmung (K2 F12, `invest.roof`)
  if (c?.roof && roof == null) out.roof = true;
  if (c?.pv_kwp > 0) out.pv_kwp = c.pv_kwp;
  if (c?.battery_kwh > 0) out.battery_kwh = c.battery_kwh;
  if (c?.plug) out.plug_kwp = PLUG_KWP;
  return out;
}
/** Leistung eines Balkonkraftwerks in der Suche (HomeSolar::PLUG_KWP). */
export const PLUG_KWP = 0.8;
/** Mieter fragen kein Budget: Ein Balkonkraftwerk passt in jeden Rahmen, den die Suche kennt. */
export const TENANT_BUDGET = 5000;

const CHOICE_KEYS = ['heating', 'hybrid_mode', 'surface_new', 'roof', 'pv_kwp', 'battery_kwh', 'plug'];
const normChoice = (c) => ({ heating: c?.heating || 'stay', hybrid_mode: c?.heating === 'hybrid' ? (c?.hybrid_mode || 'cheapest') : null,
  surface_new: c?.surface_new || null, roof: !!c?.roof, pv_kwp: c?.pv_kwp || 0, battery_kwh: c?.battery_kwh || 0, plug: !!c?.plug });
export const sameChoice = (a, b) => { const x = normChoice(a), y = normChoice(b); return CHOICE_KEYS.every(k => x[k] === y[k]); };

/** Der gewählte Vorschlag oder die eigene Kombination; ohne Suche: nichts. */
export function currentChoice(st, search) {
  if (st.custom) return st.custom;
  const list = search?.proposals || [];
  const p = list.find(x => x.tags.includes(st.pick)) || list[0];
  return p ? p.choice : null;
}

/**
 * Der Körper der Anfrage. Reihenfolge und Form sind fest (gleiche Eingabe, gleicher Körper). Mit `search` rechnet der Server
 * zusätzlich alle Kombinationen im Rahmen (0,4 bis einige Sekunden); ohne nur das Haus mit der gewählten Kombination.
 * @param {object} st  Zustand (initialState)
 * @param {{carriers?: string[], search?: boolean, choice?: object|null}} [ctx]
 *        carriers: vorhandene Verträge aus TARIFF_CARRIERS (für den Hebel Vertrag)
 */
export function stagesBody(st, { carriers = [], search = false, choice = null } = {}) {
  const b = { basis: st.basis, weather: st.winter === 'year' && st.year ? { kind: 'year', year: st.year } : { kind: WINTERS.includes(st.winter) ? st.winter : 'normal' } };
  // v3.15.0 (K3b) — Modell der Prognose (Stufe 1, Experte), nur wenn anders als die Vorgabe
  if (st.model && st.model !== 'standard') b.model = st.model;
  if (st.regression) b.regression = st.regression;
  const heat = {};
  if (st.surface && st.surface !== 'unsure') heat.surface = st.surface;
  if (st.surface === 'unsure') heat.surface = 'old';   // „weiß nicht“: vorsichtig wie alte Heizkörper (K0)
  if (Object.keys(heat).length) b.heat = heat;
  const sv = st.saving;
  b.saving = {};
  for (const l of LEVERS) {
    if (l.toggle) continue;
    const v = Number(sv[l.key]) || 0;
    b.saving[l.field] = l.sign ? l.sign * v : v;
  }
  const tariffs = {};
  for (const u of TARIFF_CARRIERS) {
    if (!carriers.includes(u)) continue;
    const own = st.prices?.[u];
    // v3.15.1 (#146) — ohne eigenen Grundpreis null: Er bleibt wie heute; eine eingetragene 0 ist 0
    if (own && num(own.working_price_ct) != null) tariffs[u] = { kind: 'custom', working_price_ct: own.working_price_ct, base_eur_month: num(own.base_eur_month) };
    else if (sv.contract && st.offers?.[u]) tariffs[u] = { kind: 'contract', contract_id: String(st.offers[u]) };   // K3b: ein bestimmtes Angebot
    else if (sv.contract) tariffs[u] = { kind: 'cheapest' };
  }
  b.saving.tariffs = tariffs;
  // v3.15.0 (K3b, Hebel aus K1-2) — vorhandene Hybridheizung einstellen, Wärmepumpe besser einstellen (Arbeitszahl von, bis)
  if (st.hybridSet) b.saving.hybrid = 'cheapest';
  if (num(st.hpJaz?.from) != null && num(st.hpJaz?.to) != null) { b.saving.hp_jaz_from = st.hpJaz.from; b.saving.hp_jaz_to = st.hpJaz.to; }
  // v3.15.0 (W4) — „§ 14a anmelden“ (nur an; aus heißt: nicht im Körper)
  if (sv.p14a) b.saving.p14a = true;
  // eigene Maßnahmen (Experte): Anteil an Wärme, Grundverbrauch oder Strom, kostenlos (Stufe 2)
  if (st.measures?.length) b.saving.measures = st.measures.map((m, i) => ({ id: `m${i + 1}`, kind: 'other', label: String(m.label || '').slice(0, 80),
    heat_pct: m.heat_pct || 0, base_pct: m.base_pct || 0, power_pct: m.power_pct || 0, cost_eur: null, active: m.active !== false }));
  if (!st.tenant && st.allow.ev) b.ev = { km: st.ev.km, kwh_per_100km: st.ev.kwh_per_100km };
  // v3.15.0 (K3b) — E-Auto im Experten: Ladezeit, gesparter Kraftstoff und Anschaffung (ScenarioStages::evOut)
  if (b.ev && st.evMore) {
    if (EV_CHARGING.includes(st.evMore.charging) && st.evMore.charging !== 'night') b.ev.charging = st.evMore.charging;
    if (num(st.evMore.fuel) != null) b.ev.fuel_saved_eur_year = st.evMore.fuel;
    if (num(st.evMore.invest) != null) b.ev.invest_eur = st.evMore.invest;
  }
  b.invest = choiceToInvest(st.tenant ? (choice?.plug ? choice : null) : choice, st);
  if (st.hybridMode !== 'cheapest' && !b.invest.hybrid_mode) b.invest.hybrid_mode = st.hybridMode;
  // v3.15.0 (K3b, E72) — Smart Meter einer neuen PV: nur wenn ja oder nein gewählt ist (sonst offen)
  if (!st.tenant && SMART_METER.includes(st.smartMeter) && st.smartMeter !== 'open') b.invest.smart_meter = st.smartMeter;
  b.costs = {};
  b.money = { mode: st.tenant ? 'own' : st.money.mode };
  if (!st.tenant && st.money.mode === 'mix' && num(st.money.own_eur) != null) b.money.own_eur = st.money.own_eur;
  // eigene Werte in die Teile der Anfrage (feste Reihenfolge: die von VALUE_PATHS). Die Wirkung des Dachs gilt für Stufe 3
  // nur, wenn die Wahl das Dach enthält (choiceToInvest); die Suche bekommt den eigenen Anteil getrennt (`search.roof_heat_pct`,
  // K3b B1: sonst rechnete Stufe 3 der Suche mit Dach, die schnelle Anfrage ohne).
  for (const [key, path] of Object.entries(VALUE_PATHS)) {
    const v = num(st.entered[key]);
    if (v == null || key === 'roof_heat_pct') continue;
    put(b, path, v);
  }
  // v3.15.0 (K3b) — Geld über die Jahre (Experte): Abzinsung, Ersatz des Speichers (Richtwert, keiner, eigener)
  if (!st.tenant && num(st.discount) != null) b.money.discount_pct = st.discount;
  if (!st.tenant && st.replace === 'none') b.money.replacements = [];
  if (!st.tenant && st.replace === 'own' && num(st.replaceOwn?.years) != null && num(st.replaceOwn?.eur) != null) {
    b.money.replacements = [{ key: 'battery', after_years: st.replaceOwn.years, eur: st.replaceOwn.eur }];
  }
  // v3.15.0 (W4) — Experte: Modul der neuen Wärmepumpe und Aufbau eines neuen Zählpunkts mit PV (Vorgaben „das Bessere“, Kaskade)
  if (!st.tenant && st.p14a?.module && st.p14a.module !== 'best') put(b, ['p14a', 'module'], st.p14a.module);
  if (!st.tenant && st.p14a?.new_point && st.p14a.new_point !== 'cascade') put(b, ['p14a', 'new_point'], st.p14a.new_point);
  if (!st.tenant && st.boilerDue) b.boiler_due = true;
  if (search) {
    const allow = st.tenant ? { plug: true }
      : Object.fromEntries(['heat_pump', 'hybrid', 'district', 'surface', 'pv', 'battery', 'roof', 'plug', 'pellets'].filter(k => st.allow[k]).map(k => [k, true]));
    b.search = { budget_eur: st.tenant ? TENANT_BUDGET : st.budget, tenant: !!st.tenant, allow };
    if (!st.tenant && st.allow.roof && num(st.entered.roof_heat_pct) != null) b.search.roof_heat_pct = st.entered.roof_heat_pct;
  } else if (st.tenant) b.tenant = true;   // v3.15.1 (#144) — ohne Suche: Die Förderung zählt zur Miete für das Balkonkraftwerk
  return b;
}

/**
 * Der Teil des Zustands, von dem die Vorschläge abhängen. Ändert sich nur die Wahl (Vorschlag antippen, selbst daran
 * drehen), bleibt die Suche gültig und wird nicht neu gerechnet.
 */
export function searchKey(st, carriers = []) {
  return JSON.stringify(stagesBody({ ...st, custom: null }, { carriers, search: true, choice: null }));
}

// ══ Anzeige ════════════════════════════════════════════════════════════

/** Ganze Euro wie gezeigt (kaufmännisch, ohne −0). */
export const shownInt = (v) => { if (typeof v !== 'number' || !Number.isFinite(v)) return null; const r = Math.sign(v) * Math.round(Math.abs(v)); return r === 0 ? 0 : r; };

/**
 * Die Treppe oben: je Stufe der Betrag im Monat (`stairs[].level`), dazu der Unterschied zur Stufe davor als Differenz der
 * gezeigten Beträge. `reference` (mit E-Auto) steht als eigene schmale Stufe zwischen 2 und 3.
 * @returns {Array<{key:string, stage:?number, eur_month:number, eur_year:number, prev:?number, less:?number, net:?number, rate:?number, skip:boolean}>}
 */
export function stairsView(r, st = {}) {
  const levels = (r?.stairs || []).filter(s => s.kind === 'level' && typeof s.eur_month === 'number');
  const stageNo = { today: 1, saved: 2, invested: 3 };
  const out = [];
  let prev = null, prevYear = null;
  const rate = shownInt(r?.money?.rate_eur_month) || 0;
  for (const l of levels) {
    const skip = l.key === 'saved' && st.basis === 'today';
    // v3.15.0 (skw, L-SK5) — „… € weniger“ aus den Jahresbeträgen (monthDelta), nicht aus den gerundeten Monaten
    out.push({ key: l.key, stage: stageNo[l.key] ?? null, eur_month: l.eur_month, eur_year: l.eur_year, prev,
      less: prev == null ? null : -monthDelta(prevYear, l.eur_year), net: l.key === 'invested' ? (r?.money?.net_eur ?? null) : null,
      rate: l.key === 'invested' && rate > 0 ? rate : null, skip });
    if (!skip) { prev = l.eur_month; prevYear = l.eur_year; }
  }
  return out;
}

/**
 * v3.15.0 (skw, L-SK5) — Unterschied zweier Jahresbeträge im Monat in ganzen Euro, wie ScenarioStages::monthDelta: (bis − von) ÷ 12
 * aus den Beträgen auf den Cent, halb weg von null gerundet, in ganzen Cent. 4.182,31 € gegen 4.096,49 € sind −7 (nicht 341 − 349).
 */
export function monthDelta(fromYear, toYear) {
  const d = Math.round(Number(toYear) * 100) - Math.round(Number(fromYear) * 100);
  return (Math.sign(d) * Math.floor((Math.abs(d) + 600) / 1200)) || 0;
}

/** Die Schritte einer Stufe der Treppe: Schlüssel → Ersparnis im Monat (positiv = weniger) und im Jahr. */
export function stepsOf(r, stage) {
  const out = {};
  for (const s of r?.stairs || []) {
    if (s.kind !== 'step' || s.stage !== stage) continue;
    out[s.key] = { month: -s.eur_month, year: -s.eur_year };
  }
  return out;
}

/** Stufe 1: je Energie der Betrag im Monat, die Menge im Jahr; die Summe ist der Betrag der Stufe. */
export function todayView(r) {
  const t = r?.stages?.today;
  if (!t || t.eur_month == null) return null;
  // v3.15.0 (skw, L-SK5) — `behind`: Menge und CO₂ stecken schon im Zähler davor (Subzähler mit eigenem Vertrag)
  const rows = (t.by_carrier || []).map(c => ({ key: c.key, role: c.role, unit: c.unit, eur_month: c.eur_month, eur_year: c.eur_year, qty: c.qty, behind: c.behind ?? null }));
  return { eur_month: t.eur_month, eur_year: t.eur_year, rows, sum: rows.reduce((a, x) => a + (x.eur_month || 0), 0) };
}

/**
 * v3.15.0 (K3b) — Name einer Energie der Antwort: ihre Verbrauchsart; gibt es sie zweimal (Subzähler mit eigenem Vertrag, K1-2 F4),
 * steht hinter dem zweiten in Klammern die Rolle (Wärmepumpe) oder der Name des Zählers: „Strom (Wärmepumpe)“. Seite und Bericht
 * gleich (WorkshopReportModel::carrierName). Schlüssel ohne Zähler: `district` ist Fernwärme, `…_new` die neue Heizung.
 * @param {object} r  Antwort
 * @param {string} key  Schlüssel der Energie (carriers[].key, steps[].lines[].carrier, warnings[].carrier)
 * @param {(utility: string) => string} utilName  Name einer Verbrauchsart
 * @param {string} heatPumpName  Name der Rolle Wärmepumpe
 */
export function carrierLabel(r, key, utilName, heatPumpName) {
  const list = r?.carriers || [];
  const c = list.find(x => x.key === key);
  const u = c?.utility || (key === 'district' ? 'fernwaerme' : String(key || '').replace(/_new$/, ''));
  const base = utilName(u);
  if (!c || c.key === c.utility || !list.some(x => x.key !== c.key && x.utility === c.utility)) return base;
  const extra = c.role === 'heat_pump' ? heatPumpName : String(c.name || '').trim();
  return extra ? `${base} (${extra})` : base;
}
/**
 * v3.15.0 (wkf) — „Gerechnet wird mit diesen Zählern“ (Experte, Stufe 1): nur Energien mit eigenem Zähler. Die Einspeisung hat in der
 * Antwort keinen (gerechnet mit allen Einspeisezählern zusammen, `meter_id` null) und zählt nur, wenn sie in „Heute“ mitrechnet;
 * neue Technik aus einer Wahl der Stufe 3 (neue Heizung, § 14a) hat keinen Zähler. Vorher stand „PV-Einspeisung:“ ohne Namen da.
 * @returns {{meters: Array<{key:string, utility:string, name:string}>, feedIn: boolean}}
 */
export function meterList(r) {
  const list = r?.carriers || [];
  // v3.15.0 (wkf, L-WKF2) — ohne Namen keine Kennung („m_strom_…“), dann steht nur die Energie da (name null)
  const meters = list.filter(c => c.meter_id != null && c.meter_id !== '')
    .map(c => ({ key: c.key, utility: c.utility || c.key, name: String(c.name || '').trim() || null }));
  const feedIn = list.some(c => c.key === 'pv_einspeisung' && (c.meter_id == null || c.meter_id === ''))
    && (r?.stages?.today?.by_carrier || []).some(c => c.key === 'pv_einspeisung');
  return { meters, feedIn };
}
/**
 * v3.15.0 (wkf, L-WKF2) — „Nicht mitgezählt“ (Experte, Stufe 1): je Zähler Energie, Name (`uncounted[].name`, additiv; null ohne Namen
 * oder ohne eigenen Zähler) und Grund. Vorher stand die Kennung da („Strom: m_strom_einlieger_ht · …“), nie mehr.
 * @returns {Array<{utility:string, name:?string, reason:string}>}
 */
export function uncountedList(r) {
  return (r?.uncounted || []).map(c => ({ utility: c.utility || c.key, name: typeof c.name === 'string' && c.name.trim() ? c.name.trim() : null, reason: codeKey(c.reason_code) }));
}
/** Farbe einer Energie: die ihrer Verbrauchsart (für `--util-*`). */
export const carrierUtility = (r, key) => (r?.carriers || []).find(x => x.key === key)?.utility || key;

/** Die Hebel, die zu diesem Haus passen (ein Zähler der nötigen Rolle ist da). */
export function leversFor(r) {
  const roles = new Set((r?.carriers || []).map(c => c.role));
  if (r?.p14a?.lever_devices?.length) roles.add('p14a');   // v3.15.0 (W4) — „§ 14a anmelden“
  return LEVERS.filter(l => l.needs.some(x => roles.has(x)));
}
/** Verträge, die der Hebel tauschen kann. */
export const tariffCarriers = (r) => (r?.carriers || []).map(c => c.key).filter(k => TARIFF_CARRIERS.includes(k));

/** Jahre und Monate bis „bezahlt“ (Server: paid_years, paid_rest_months) oder ein Zustand. */
export function paidView(m) {
  if (!m) return { state: 'none' };
  if (m.paid_month === 1 || m.paid_month === 0) return { state: 'now' };
  if (m.paid_years != null) return { state: 'years', years: m.paid_years, months: m.paid_rest_months || 0 };
  if (m.never) return { state: 'never' };
  if (m.beyond_horizon) return { state: 'beyond', horizon: m.horizon_years ?? 20 };
  return { state: 'none' };
}

/**
 * v3.15.0 (K3b) — Katalogschlüssel des Werts neben „Bezahlt“ (Karten, Vergleich, Bericht): „nach {time}“; ab dem ersten Monat
 * bezahlt (Kredit ohne Erspartes) nie „sofort“, sondern „ab dem ersten Monat günstiger“ (WorkshopReportModel::paidValue).
 */
export function paidValueKey(p) {
  if (p?.state === 'years') return 'werkstatt.paid.after';
  if (p?.state === 'now') return 'werkstatt.paid.nowCheaper';
  return `werkstatt.paid.${['never', 'beyond', 'none'].includes(p?.state) ? p.state : 'none'}`;
}

/** Eine Wahl als Liste ihrer Technik (für Karten, Vergleich und „Jede Maßnahme“). */
export function techList(c) {
  const out = [];
  const x = normChoice(c);
  if (x.heating !== 'stay') out.push({ key: x.heating, mode: x.hybrid_mode });
  if (x.surface_new) out.push({ key: 'surface', value: x.surface_new });
  if (x.roof) out.push({ key: 'roof' });
  if (x.pv_kwp > 0) out.push({ key: 'pv', value: x.pv_kwp });
  if (x.battery_kwh > 0) out.push({ key: 'battery', value: x.battery_kwh });
  if (x.plug) out.push({ key: 'plug' });
  return out;
}

/**
 * Die drei Vorschläge. `rate` ist die Rate im Monat in ganzen Euro, `during` der Betrag samt Rate (Summe zweier gezeigter
 * Beträge), `month` die reinen Kosten (Konzept 11.2: überall die Kosten, das Auffüllen nur in „Unser Monat“).
 */
export function proposalsView(s) {
  if (!s) return { state: 'none', cards: [] };
  const cards = (s.proposals || []).map(p => {
    const rate = shownInt(p.rate_eur_month) || 0;
    return { tags: PROPOSAL_TAGS.filter(t => p.tags.includes(t)), choice: p.choice, tech: techList(p.choice), month: p.eur_month, rate,
      during: p.eur_month + rate, net: p.net_eur, paid: paidView(p), plus: p.plus_eur, co2: p.co2_kg, why: p.why || [] };
  });
  return { state: cards.length ? 'cards' : (s.reason_code || 'nothing_pays'), cards, evaluated: s.evaluated ?? 0, within: s.within_budget ?? 0,
    excluded: s.excluded || [] };
}

/**
 * Das Ergebnis in Worten und „Unser Monat“: heute, die Zeit des Abzahlens oder Auffüllens, danach. Nur Beträge der Antwort
 * und Summen oder Differenzen gezeigter Beträge.
 */
export function resultView(r) {
  const m = r?.money;
  const lv = Object.fromEntries((r?.stairs || []).filter(s => s.kind === 'level').map(s => [s.key, s.eur_month]));
  const ly = Object.fromEntries((r?.stairs || []).filter(s => s.kind === 'level').map(s => [s.key, s.eur_year]));
  const refKey = ['reference', 'saved', 'today'].find(k => lv[k] != null);
  const ref = refKey ? lv[refKey] : null;
  const after = lv.invested ?? null;
  const today = lv.today ?? null;
  const saved = lv.saved ?? null;   // v3.15.0 (K3b) — für „Unser Monat“ ohne Anschaffung (savedRow)
  if (!m || m.reason_code || after == null || ref == null) return { state: m?.reason_code || (m ? 'none' : 'nothing'), reason: m?.reason_code || null, today, ref, after, saved };
  const net = m.net_eur ?? 0;
  if (!(net > 0)) return { state: 'nothing', today, ref, after, net, saved };
  const rate = shownInt(m.rate_eur_month) || 0;
  const loan = (m.loan_eur || 0) > 0;
  // v3.15.0 (skw, L-SK5) — aus den Jahresbeträgen (monthDelta), wie die Treppe; vorher ref − after der gerundeten Monate
  const less = -monthDelta(ly[refKey], ly.invested);
  const paid = paidView(m);
  const back = !loan && less > 0 ? less : 0;   // so viel geht im Monat aufs Ersparte zurück, bis es wieder voll ist
  return { state: less <= 0 && !loan ? 'dearer' : loan ? 'loan' : 'own', today, ref, after, net, rate, loan, less, during: after + (loan ? rate : back),
    back, own: m.own_eur ?? 0, loanYears: m.loan_months ? Math.round(m.loan_months / 12) : 0, loanMonths: m.loan_months || 0, paid,
    relief: m.relief_month ?? null, dearer: m.dearer_months ?? 0, plus: m.plus_eur ?? null, horizon: m.horizon_years ?? 20, mode: m.mode,
    rest: m.rest_debt_eur ?? 0 };   // v3.15.1 (#144) — Restschuld nach dem Verlauf, vom Plus schon abgezogen
}

/**
 * v3.15.0 (K3b, Lead F4 A) — „Unser Monat“, wenn nichts investiert ist: unter „Heute“ die Zeile „Nach dem Sparen“, sobald Stufe 2
 * etwas ändert (Grundlage „mit Sparen“, Betrag anders als heute). Sonst null. Bericht gleich (WorkshopReportModel::savedRow).
 */
export function savedRow(v) {
  if (!v || v.state !== 'nothing' || v.reason || typeof v.saved !== 'number' || typeof v.today !== 'number') return null;
  return v.saved !== v.today ? v.saved : null;
}

/**
 * v3.15.0 (K3b, Lead F6 A) — die sortierbare Liste aller Kombinationen der Suche (Experte): je Punkt die Wahl aus `combos`
 * (Spalten `combo_keys`), Anschaffung, Ersparnis im Jahr, Plus und Monat „bezahlt“.
 * @returns {Array<{choice: object, net: number, saving: number, plus: number, paid: ?number}>}
 */
export function comboRows(s) {
  const keys = s?.combo_keys || [];
  return (s?.combos || []).map((c, i) => {
    const o = Object.fromEntries(keys.map((k, j) => [k, c[j]]));
    const p = s.points?.[i] || [];
    const choice = { heating: o.heating || 'stay', hybrid_mode: o.hybrid_mode ?? null, surface_new: o.surface_new ?? null, roof: !!o.roof,
      pv_kwp: o.pv_kwp || 0, battery_kwh: o.battery_kwh || 0, plug: !!o.plug };
    // ohne Anschaffung gibt es nichts zu bezahlen: kein „ab dem ersten Monat günstiger“
    return { choice, net: p[0], saving: p[1], plus: p[2], paid: techList(choice).length ? (o.paid_month ?? null) : null };
  });
}
/**
 * v3.15.0 (k7b, L-K7b2) — grob, dann fein gesucht (`search.coarse`, ab mehr als 400 Kombinationen): die Zahlen für den Satz unter
 * „Womit gerechnet ist“ (gerechnet, alle möglichen, Schritt der PV in kWp); ohne grobe Suche null.
 */
export function coarseNote(s) {
  const c = s?.coarse;
  return c ? { count: s.evaluated, total: c.of, step: c.step_kwp } : null;
}
/** „Bezahlt“ aus dem Monat allein (ScenarioMoney::yearsAndMonths: volle Jahre und Rest), für die Liste; ohne Monat null. */
export const paidOfMonth = (m) => (typeof m === 'number' ? paidView({ paid_month: m, paid_years: Math.floor(m / 12), paid_rest_months: m % 12 }) : null);
/** Spalten der Liste; „bezahlt“ ohne Monat (nie) steht beim Sortieren hinten. */
export const COMBO_SORT = ['net', 'saving', 'plus', 'paid'];
export function sortCombos(rows, key = 'net', dir = 1) {
  const k = COMBO_SORT.includes(key) ? key : 'net';
  const v = (r) => (r[k] == null ? Infinity * dir : r[k]);
  return [...rows].sort((a, b) => (v(a) - v(b)) * dir || a.net - b.net);
}

/** Durststrecke: Summe gegen „ohne Investition“ am Ende jedes Jahres (money.years[].sum_eur). */
export function dryPoints(r) {
  return (r?.money?.years || []).filter(y => typeof y.sum_eur === 'number').map(y => ({ x: y.year, y: y.sum_eur }));
}

/**
 * Die Werte mit Herkunft für „Preise und Werte“. `shown` ist der Wert, mit dem gerechnet ist (eigener Wert oder Vorschlag),
 * `suggested` der Vorschlag (für „zurück“), `editable` heißt: die Anfrage kennt ein Feld dafür.
 * @param {object} r  Antwort
 * @param {object} st Zustand
 * @param {{tech?: Set<string>, all?: boolean}} [o] nur die Werte der gewählten Kacheln (sonst alle)
 */
export function valueRows(r, st, { tech = null, all = false, place = null } = {}) {
  const rows = [];
  for (const v of r?.values || []) {
    const editable = Object.prototype.hasOwnProperty.call(VALUE_PATHS, v.key);
    if (!all && !editable) continue;
    // v3.15.0 (K3b) — Werte mit eigenem Platz (Stufe 1, Stufe 2, Geld über die Jahre) stehen nur dort
    if (place ? VALUE_PLACE[v.key] !== place : (!all && VALUE_PLACE[v.key])) continue;
    if (st.tenant && !TENANT_VALUES.has(v.key)) continue;
    const needs = VALUE_TECH[v.key];
    if (!all && tech && needs && needs !== 'heating' && !tech.has(needs)) continue;
    if (!all && needs === 'heating' && !st.boilerDue) continue;
    if (!all && LOAN_VALUES.has(v.key) && (st.tenant || st.money?.mode === 'own')) continue;
    const own = num(st.entered[v.key]);
    // v3.15.0 (K3b) — ein Hebel der Stufe 2 (Preis des Brennstoffs) wirkt nur mit eigener Zahl: ohne sie bleibt das Feld leer, der
    // Richtwert steht als Platzhalter da (`suggested`)
    const lever = VALUE_PLACE[v.key] === 'saving' || SUGGEST_ONLY.has(v.key);
    rows.push({ key: v.key, unit: v.unit, origin: own != null ? 'entered' : markOf(v), shown: own ?? (typeof v.used === 'number' ? v.used : (typeof v.value === 'number' ? v.value : null)), lever,
      text: typeof v.used === 'string' ? v.used : null, suggested: num(v.value), source: v.source || null, as_of: v.as_of || null, basis: v.basis || null, editable,
      own: own != null, optional: OPTIONAL_VALUES.has(v.key) || lever,
      // v3.15.0 (Lead, L-K3g) — ein Preis der Anschaffung (Pfad `costs`) steht im Angebot; Vergütung, Netz-Arbeitspreis oder Strom
      // je Ladung nicht (dort sagt der eigene Hinweis, woher der Wert kommt)
      offer: VALUE_PATHS[v.key]?.[0] === 'costs',
      // K2 (additiv): Spanne und lesbare Quelle eines Richtwerts
      low: num(v.low), high: num(v.high), source_name: v.source_name || null, source_url: safeUrl(v.source_url), checked_on: v.checked_on || null,
      // K3b (F9 aus K2): Hinweis des Werts und, wenn er fehlt, warum (`detail.reason_code`, etwa Hausangaben fehlen)
      hint: HINT_CODES.has(v.hint) ? v.hint : null, reason: own == null && v.detail?.reason_code ? codeKey(v.detail.reason_code) : null,
      // v3.15.0 (co2w) — womit die App ohne Eintrag weiterrechnet (CO₂-Preis: ab welchem Jahr, welcher Preis)
      assumed: v.detail?.assumed_from != null && num(v.detail?.assumed_eur_t) != null ? { year: v.detail.assumed_from, eur: v.detail.assumed_eur_t } : null,
      // v3.15.0 (wkf) — ein Wert je Energie („1 Grad weniger“ je Träger, `detail.carrier`): sonst stand derselbe Name mehrmals da
      carrier: typeof v.detail?.carrier === 'string' && v.detail.carrier ? v.detail.carrier : null,
      // v3.15.0 (eeg2, L-EEG2-1 F2/F3) — Vergütung einer neuen PV: der Satz gilt ab dem angenommenen Monat der Inbetriebnahme
      commissioned: v.detail?.kind === 'feed_in_tariff' && /^\d{4}-\d{2}-\d{2}$/.test(v.detail?.commissioned_on || '') ? v.detail.commissioned_on.slice(0, 7) : null });
    if (lever && own == null) rows[rows.length - 1].shown = null;   // Hebel ohne eigene Zahl: leer, der Richtwert als Platzhalter
  }
  return rows;
}

/** Nur Adressen im Netz (http, https) werden zum Verweis; alles andere bleibt Text. */
export const safeUrl = (u) => (typeof u === 'string' && /^https?:\/\/[^\s"'<>]+$/i.test(u) ? u : null);

/**
 * Was die Werkstatt vom Haus wissen muss und in den Einstellungen fehlt (Lead L-K3, F3): Wohnfläche und Baujahr. Fehlt eine
 * Angabe, fragt die Seite mit Feld und „Speichern“; ohne Speichern rechnet sie nicht mit einer stillen Vorgabe.
 * @returns {Array<{key:string, value:?number, missing:boolean}>}
 */
export function houseFacts(settings = {}) {
  const assumed = new Set(settings.assumed_keys || []);
  const area = assumed.has('wohnflaeche_m2') ? null : num(Number(settings.wohnflaeche_m2));
  const year = settings.baujahr == null || settings.baujahr === '' ? null : num(Number(settings.baujahr));
  return [{ key: 'wohnflaeche_m2', value: area, missing: area == null }, { key: 'baujahr', value: year, missing: year == null }];
}
/** Grenzen der beiden Angaben wie SettingsService (Wohnfläche) bzw. ein plausibles Baujahr. */
export const HOUSE_RANGE = { wohnflaeche_m2: [10, 2000], baujahr: [1000, 2100] };

/** Wie viele Werte wirklich fehlen (offen und nicht wahlfrei), für „n fehlen noch“. */
export const missingCount = (rows) => rows.filter(r => r.origin === 'open' && !r.optional).length;

/** Wie viele eigene Werte gelten („3 eigene Werte“), Hebel und Wahl nicht mitgezählt. */
export const ownCount = (st) => Object.values(st.entered).filter(v => num(v) != null).length;

/**
 * Rechenweg eines Schritts (`steps[]`): je Zeile Energie, Menge vorher und nachher, Preis je Einheit, Grundpreis, Euro.
 * @returns {null|{lines: object[], result: ?number, values: object}}
 */
export function stepOf(r, forStage, key) {
  const s = (r?.steps || []).find(x => x.for === forStage && x.key === key);
  if (!s) return null;
  return { lines: s.values?.lines || [], result: s.result?.eur_year ?? null, values: s.values || {}, raw: s };
}

/**
 * Der Vergleich gemerkter Varianten: höchstens drei, eine neue verdrängt die älteste. Dieselbe Wahl mit denselben
 * Beträgen wird nicht doppelt gemerkt.
 */
export function keepVariant(list, v, max = 3) {
  if (list.some(x => sameChoice(x.choice, v.choice) && x.month === v.month && x.ref === v.ref && x.during === v.during)) return list;
  const next = [...list, v];
  return next.length > max ? next.slice(next.length - max) : next;
}
/** Bester Wert je Zeile des Vergleichs (kleiner ist besser, außer `high`). */
export function bestOf(values, high = false) {
  const nums = values.filter(x => typeof x === 'number');
  if (nums.length < 2) return null;
  return high ? Math.max(...nums) : Math.min(...nums);
}

// ══ Hinweise ═══════════════════════════════════════════════════════════

/** Codes mit eigenem Satz (Katalog werkstatt.code.*); ein unbekannter bekommt den allgemeinen Satz mit seinem Code. */
export const KNOWN_CODES = new Set([
  // Antwort und Geld
  'no_priced_meter', 'costs_open', 'loan_open', 'feed_in_open', 'district_price_open', 'pv_yield_open', 'no_day_temperatures', 'no_power_price', 'no_price',
  // Suche
  'nothing_to_choose', 'nothing_pays', 'not_allowed', 'cost_open', 'tenant', 'already_suitable', 'no_fuel_heating', 'has_pv', 'roof_effect_open', 'roof_insulated',
  // Hinweise
  'lever_without_meter', 'room_temp_unavailable', 'tariff_without_meter', 'weather_unavailable', 'no_offers', 'tariff_no_price', 'interpolated',
  'power_meter_ambiguous', 'other_power_meters', 'few_measured', 'poor_fit', 'car_fuel_open', 'other_household_meter', 'too_few_months',
  // Dämmung (K2, `values[].detail.reason_code`; ScenarioStages::insulationOf und values)
  'no_country_values', 'house_data_missing', 'not_estimated_for_type', 'no_degree_days', 'heated_basement', 'no_heat_meter',
  // K1-2 — „1 Grad weniger“ mit Wärmepumpe (Gradtagweg, ScenarioStages::degreeDayCarriers)
  'summer_base_missing', 'heat_share_from_summer', 'heat_share_from_summer_household',
  // K1-2 (Lead F4) — Subzähler mit eigenem Vertrag ohne Prognose (ScenarioHousehold::deductingSubmeters)
  'submeter_too_few_months',
  // K1-2 (Punkt 4) — die neue Wärmepumpe reicht nicht, der Heizstab heizt
  'heating_rod',
  // K1-2 (Punkt 6) — EEG 2027: angekündigt, nach der Verkündung die Grenze der Einspeisung
  'eeg2027_pending', 'feed_in_capped',
  // eeg2 (L-EEG2-1 F1 A) — verkündet, die Zahlungen warten auf die Genehmigung der EU-Kommission (§ 104)
  'eeg2027_state_aid',
  // eeg2 (L-EEG2-2 F9 A) — Suche: in einer Wohnung keine PV ohne eigene Wahl oder eigenen Satz
  'no_own_roof',
  // K1-2 (Punkt 7) — Pellets ohne Preis, Modell der Stufe 1 ohne Daten (ScenarioHousehold::withModel)
  'pellet_price_open', 'last_year_unavailable', 'trend_unavailable', 'model_filled',
  // K1-2 (Punkt 9) — Balkonkraftwerk ohne Grenze im Länderkern
  'plug_limit_unknown',
  // K3b — aus der Haushaltsrechnung (ScenarioHousehold heatData, powerMeter, powerData, pvYear; ScenarioPv::householdYear)
  'price_partial', 'power_meter_missing', 'power_too_few_months', 'pv_incomplete', 'pv_range', 'pv_interpolated',
  // K3b — E-Auto (ScenarioStages::evOut)
  'car_cost_open', 'never_pays',
]);
export const codeKey = (code) => (KNOWN_CODES.has(code) ? code : 'unknown');
/**
 * v3.15.0 (wkf) — Hinweise mit einer Anzahl (Monate, Tage): Die Seite setzt sie mit Mehrzahl (`werkstatt.codeCount.*`, one/other),
 * sonst stand „1 Monate“ da. Die Sätze `werkstatt.code.*` bleiben für Bericht und KI-Schnittstelle unverändert.
 */
export const COUNTED_CODES = new Set(['interpolated', 'pv_interpolated', 'model_filled', 'heating_rod']);
/** Die Anzahl eines Hinweises mit Mehrzahl (`count`, sonst `months`), null ohne ganze Zahl ab 0 oder bei einem anderen Code. */
export function warningCount(w) {
  if (!COUNTED_CODES.has(w?.code)) return null;
  const n = Number(w.count ?? w.months);
  return Number.isInteger(n) && n >= 0 ? n : null;
}
/** Warum eine andere Wahl ausschied (ScenarioStages::search, `why[].reason_code`). */
export const WHY_CODES = new Set(['costs_more', 'dearer_month', 'pays_later', 'less_plus', 'over_budget', 'never_pays']);

/** Was ausdrücklich nicht gerechnet ist (`not_included`): jeder Schlüssel mit eigenem Satz. */
export const KNOWN_NOT_INCLUDED = new Set(['tax', 'pv_ageing', 'negative_price_hours', 'norm_heat_load', 'hydraulic_balance', 'heat_pump_power_limit', 'car_fuel', 'maintenance',
  // K1-2 (Punkt 5) — Sonne je Stunde: Lastspitzen unter einer Stunde
  'sub_hour_peaks',
  // W4 (Lead F5 B, Runde 2) — Modul 3 und der dynamische Tarif nur für das Gerät, wo § 14a hier neu dazukommt
  'p14a_module3', 'p14a_dynamic']);

// ══ Pages-Demo ═════════════════════════════════════════════════════════

/**
 * Die Wege, die die Demo vorgerechnet hat (Lead L-K3, F5): Start, Winter kalt und mild, „ohne Sparen“, „alles auf null“,
 * Miete; dazu nach der Antwort des Starts jeder Vorschlag angetippt (presetChoiceBodies). Gleiche Funktion wie die Seite.
 * @param {string[]} carriers  vorhandene Verträge (TARIFF_CARRIERS)
 */
export function presetStates() {
  const s0 = initialState();
  return [
    s0,
    { ...s0, winter: 'cold' },
    { ...s0, winter: 'mild' },
    { ...s0, basis: 'today' },
    zeroSaving(s0),
    initialState({ tenant: true }),
  ];
}
export function presetBodies(carriers) {
  return presetStates().map(st => stagesBody(st, { carriers, search: true, choice: null }));
}
/** Nach der Antwort auf einen Start: je Vorschlag die Anfrage mit seiner Wahl (ohne Suche). */
export function presetChoiceBodies(st, carriers, response) {
  return (response?.search?.proposals || []).map(p => stagesBody(st, { carriers, search: false, choice: p.choice }));
}

// ══ Bericht als PDF (v3.15.0, K5) ═════════════════════════════════════

/** Der Bericht vom Server: derselbe Körper wie die Stufen, dazu `detail` (WorkshopReportController). */
export const REPORT_PATH = '/api/forecast/scenario/stages/report.pdf';
/** Umfang: ausführlich (Vorgabe, Konzept 10) oder kurz (Kapitel 1 bis 5). */
export const REPORT_DETAILS = ['full', 'short'];

/**
 * Der Körper des Berichts: die Anfrage der Suche mit der gewählten Kombination, also genau die Zahlen, die die Seite zeigt,
 * und die Vorschläge für Kapitel 4.
 * @param {object} st  Zustand
 * @param {string[]} carriers  vorhandene Verträge
 * @param {object|null} choice  gewählte Kombination (currentChoice)
 * @param {string} detail  REPORT_DETAILS
 */
export function reportBody(st, carriers, choice, detail) {
  // v3.15.0 (K3b) — mit den eigenen Streuungen: Kapitel 6 rechnet wie „Wie sicher ist das?“ auf der Seite
  return withUncertainty(reportBodyPlain(st, carriers, choice, detail), st);
}
function reportBodyPlain(st, carriers, choice, detail) {
  return { ...stagesBody(st, { carriers, search: true, choice: st.tenant && !choice?.plug ? null : choice }), detail: REPORT_DETAILS.includes(detail) ? detail : 'full' };
}

/**
 * Steht die Seite am Anfang (Eingaben wie beim Start, gewählt ist der Vorschlag des Starts)? Nur dafür hat die Demo einen Bericht.
 * v3.15.1 (#146) — `tenant`: So beginnt dieser Haushalt (startTenant ohne eigene Wahl).
 */
export function isStartState(st, carriers = [], { tenant = false } = {}) {
  const s0 = initialState({ tenant });
  return !st.custom && st.pick === s0.pick && searchKey(st, carriers) === searchKey(s0, carriers);
}

/** Dateiname des Berichts wie vom Server (energietracker-werkstatt-JJJJ-MM-TT[-kurz].pdf). */
export const reportFileName = (date, detail) => `energietracker-werkstatt-${date}${detail === 'short' ? '-kurz' : ''}.pdf`;

/**
 * Umfänge, die die Pages-Demo als fertige Datei hat (Lead F2: beide, solange die Dateien der Demo um höchstens 5 MB wachsen;
 * sonst nur „full“). Die Seite bietet in der Demo nur diese an.
 */
// v3.15.0 (K3b, L-K5 F2) — gemessen mit K4 und K5 im Bau der Demo: beide Umfänge 84 Dateien, 5,26 MB (über 5 MB), also nur ausführlich
export const DEMO_REPORT_DETAILS = ['full'];

/** Die Umfänge, die die Seite anbietet (in der Demo nur die fertigen Dateien), und der davon gültige zur gemerkten Wahl. */
export function reportDetails(demo, demoDetails = DEMO_REPORT_DETAILS) {
  return demo ? REPORT_DETAILS.filter(k => demoDetails.includes(k)) : [...REPORT_DETAILS];
}
export function reportDetailFor(stored, demo, demoDetails = DEMO_REPORT_DETAILS) {
  const ks = reportDetails(demo, demoDetails);
  return ks.includes(stored) ? stored : ks[0];
}

/** v3.15.0 (W4) — Netz-Arbeitspreis des vorgerechneten Wegs mit § 14a in der Pages-Demo (erfunden, wie die Handrechnung). */
export const DEMO_P14A_AP_CT = 9.52;

/** Pages-Demo: der Körper des Berichts für den Start der Seite, aus der Antwort der ersten Suche (tools/build-demo.mjs); `tenant` wie isStartState. */
export function demoReportBodies(carriers, startResponse, { tenant = false } = {}) {
  const s0 = initialState({ tenant });
  const choice = currentChoice(s0, startResponse?.search);
  return DEMO_REPORT_DETAILS.map(detail => reportBody(s0, carriers, choice, detail));
}

/**
 * Die Wege der Demo so, wie die Seite sie anfragt (views/werkstatt.js): Start mit Suche, dann die Wahl; jeder Vorschlag
 * angetippt; Winter, „alles auf null“ und Miete erst schnell mit der alten Wahl (Stufe 1 oder 2), dann in Stufe 3 mit
 * Suche und, wenn sich die Wahl ändert, mit der neuen; „ohne Sparen“ wird in Stufe 3 gewählt.
 * v3.15.1 (#146) — `tenant`: Ein Miethaushalt beginnt zur Miete, alle Wege gehen von dort aus; dazu der Klick auf „Eigenheim“
 * mit jedem Vorschlag (zur Miete bietet die Seite keine Heizung an, der Fall Wärmepumpe entfällt dort).
 * @param {string[]} carriers  vorhandene Verträge (TARIFF_CARRIERS)
 * @param {(body: object) => Promise<object|null>} call  rechnet einen Körper (Antwort `data` oder null)
 * @returns {Promise<Array<[object, object|null]>>} jeder Körper genau einmal, mit Antwort
 */
export async function demoWalk(carriers, call, { example = false, tenant = false } = {}) {
  const seen = new Map();
  const ask = async (body) => { const k = JSON.stringify(body); if (!seen.has(k)) seen.set(k, [body, await call(body)]); return seen.get(k)[1]; };
  // die Wahl wie die Seite (views/werkstatt.js choiceNow): zur Miete nur ein Balkonkraftwerk
  const pickOf = (st, r) => { const c = currentChoice(st, r?.search); return st.tenant && !c?.plug ? null : c; };
  const s0 = initialState({ tenant });
  const r0 = await ask(stagesBody(s0, { carriers, search: true }));
  const c0 = pickOf(s0, r0);
  if (c0) await ask(stagesBody(s0, { carriers, choice: c0 }));
  for (const p of r0?.search?.proposals || []) await ask(stagesBody(s0, { carriers, choice: p.choice }));
  // v3.15.0 (W4) — je ein Fall mit § 14a: „§ 14a anmelden“ aus (wenn ein Gerät den Hebel trägt) und die Wärmepumpe selbst gewählt
  // (wenn das Haus mit Brennstoff heizt; Schritt „§ 14a für die neue Wärmepumpe“ oder der offene Netz-Arbeitspreis)
  if (r0?.p14a?.lever_devices?.length) await ask(stagesBody({ ...s0, saving: { ...s0.saving, p14a: false } }, { carriers, choice: c0 }));
  if (r0?.heating && !tenant) {
    const hp = { ...(c0 || { heating: 'stay' }), heating: 'heat_pump', hybrid_mode: null };
    if (!sameChoice(hp, c0)) await ask(stagesBody(s0, { carriers, choice: hp }));
    // dazu mit dem Netz-Arbeitspreis der Handrechnung (9,52 ct, Lead F1): so zeigt die Demo den Betrag nach § 14a
    await ask(stagesBody({ ...s0, entered: { ...s0.entered, p14a_ap_ct: DEMO_P14A_AP_CT } }, { carriers, choice: hp }));
  }
  const later =[[{ ...s0, winter: 'cold' }, true], [{ ...s0, winter: 'mild' }, true], [zeroSaving(s0), true], [{ ...s0, basis: 'today' }, false], [initialState({ tenant: !tenant }), true]];
  for (const [st, before] of later) {
    const c = st.tenant && !c0?.plug ? null : c0;
    if (before) await ask(stagesBody(st, { carriers, choice: c }));
    const r = await ask(stagesBody(st, { carriers, search: true, choice: c }));
    const next = pickOf(st, r);
    if (!sameChoice(next, c)) await ask(stagesBody(st, { carriers, choice: next }));
    if (tenant && !st.tenant) for (const p of r?.search?.proposals || []) await ask(stagesBody(st, { carriers, choice: p.choice }));
  }
  // v3.15.0 (W5, Lead F8) — Schaufenster: der Beispielvorschlag, „Ansehen“ (schnell mit seiner Wahl) und nach „Übernehmen“
  // Stufe 3 mit Suche und derselben Wahl
  if (example) {
    const ex = withProposal(s0, EXAMPLE_PROPOSAL.selection);
    await ask(proposalBody(s0, carriers, EXAMPLE_PROPOSAL.selection));
    await ask(stagesBody(ex, { carriers, search: true, choice: ex.custom }));
  }
  return [...seen.values()];
}

// ══ Vorschlag der KI (v3.15.0, W5, E61) ════════════════════════════════
//
// Eine KI schlägt über `propose_workshop_scenario` eine Auswahl vor (Mcp\Tools\WorkshopProposalTool). Die Auswahl steht in
// der Form der Seite: Hebel mit den Schlüsseln von LEVERS und ihren Werten wie die Regler, `contract` und `hybrid` als
// Schalter, die Wahl wie `proposals[].choice`, dazu Budget und Geld, wenn genannt. „Ansehen“ rechnet sie mit den übrigen
// Eingaben der Seite als Variante, „Übernehmen“ setzt die Eingaben (withProposal); gespeichert wird dabei nichts.
// Der Server rechnet seine Beträge mit genau dem Körper, den stagesBody(withProposal(Anfang, Auswahl)) ergibt
// (WorkshopProposalTool::body; gemeinsame Probe tests/fixtures/workshop-proposal).

/** Technik einer Wahl → Kachel „Was kommt infrage?“, die dafür an sein muss. */
const TECH_ALLOW = { heat_pump: 'heat_pump', hybrid: 'hybrid', district: 'district', pellets: 'pellets', surface: 'surface', roof: 'roof', pv: 'pv', battery: 'battery', plug: 'plug' };

/**
 * Die Eingaben der Seite mit dem Vorschlag (Lead F3 A): die Hebel von Stufe 2 (nicht genannt 0, Vertrag und Hybrid aus), die
 * Wahl in Stufe 3, Budget und Geld, wenn genannt. Alles andere bleibt (eigene Werte, Winter, Mieter, Experte). Die Kacheln
 * der gewählten Technik gehen an, damit „Selbst daran drehen“ sie zeigt.
 * v3.15.1 (#146) — Technik fürs eigene Haus stellt „Wohnen“ auf „Eigenheim“: Zur Miete rechnet Stufe 3 nur ein Balkonkraftwerk,
 * die Technik stünde sonst in der Variante, ohne gerechnet zu sein.
 * @param {object} st  Zustand (initialState)
 * @param {object} sel  Auswahl des Vorschlags (`workshop.selection`)
 */
export function withProposal(st, sel) {
  const s = sel?.saving || {}, c = sel?.choice || {};
  const saving = { ...st.saving };
  // Schalter: „günstigerer Vertrag“ nur, wenn genannt; „§ 14a anmelden“ (W4) ohne Angabe an wie die Vorgabe der Seite
  // (Merge W4+W5, Lead; wie WorkshopProposalTool::selection). Bis dahin bekam jeder Schalter den Wert des Vertrags.
  for (const l of LEVERS) saving[l.key] = l.toggle ? (l.key === 'contract' ? s.contract === true : s[l.key] !== false) : (num(s[l.key]) ?? 0);
  const heating = HEATINGS.includes(c.heating) ? c.heating : 'stay';
  const custom = { heating, hybrid_mode: heating === 'hybrid' ? (HYBRID_MODES.includes(c.hybrid_mode) ? c.hybrid_mode : 'cheapest') : null,
    surface_new: c.surface_new === 'large' || c.surface_new === 'floor' ? c.surface_new : null, roof: c.roof === true, plug: c.plug === true,
    pv_kwp: num(c.pv_kwp) ?? 0, battery_kwh: num(c.battery_kwh) ?? 0 };
  const allow = { ...st.allow };
  for (const x of techList(custom)) if (TECH_ALLOW[x.key]) allow[TECH_ALLOW[x.key]] = true;
  const out = { ...st, saving, hybridSet: s.hybrid === true, custom, allow };
  if (st.tenant && techList(custom).some(x => x.key !== 'plug')) out.tenant = false;
  if (num(sel?.budget_eur) != null) out.budget = sel.budget_eur;
  const m = sel?.money || {};
  if (MONEY_MODES.includes(m.mode)) out.money = { ...st.money, mode: m.mode, ...(m.mode === 'mix' && num(m.own_eur) != null ? { own_eur: m.own_eur } : {}) };
  if (num(m.loan_years) != null) out.entered = { ...st.entered, loan_years: m.loan_years };
  return out;
}

/** Stufe, die nach „Übernehmen“ offen ist: 3 mit Technik, sonst 2. */
export const proposalStage = (sel) => (techList(sel?.choice).length ? 3 : 2);

/**
 * Was der Vorschlag ändert, als Liste für den Text der Karte (Reihenfolge wie die Zusammenfassung des Servers): Hebel
 * mit Wert, Vertrag, Hybrid, Technik (techList), Budget, Geld.
 * @returns {Array<{kind: string, key?: string, value?: number, mode?: string, own?: ?number, years?: ?number}>}
 */
export function proposalParts(sel) {
  const s = sel?.saving || {};
  const out = [];
  for (const l of LEVERS) if (!l.toggle && num(s[l.key]) > 0) out.push({ kind: 'lever', key: l.key, value: s[l.key] });
  if (s.contract === true) out.push({ kind: 'contract' });
  if (s.hybrid === true) out.push({ kind: 'hybrid' });
  for (const x of techList(sel?.choice)) out.push({ kind: 'tech', ...x });
  if (num(sel?.budget_eur) != null) out.push({ kind: 'budget', value: sel.budget_eur });
  const m = sel?.money || {};
  if (MONEY_MODES.includes(m.mode)) out.push({ kind: 'money', mode: m.mode, own: num(m.own_eur), years: num(m.loan_years) });
  else if (num(m.loan_years) != null) out.push({ kind: 'money', mode: 'loan', own: null, years: m.loan_years });
  return out;
}

/** Offene Vorschläge der Werkstatt aus GET /api/mcp/proposals, der jüngste zuerst. */
export function workshopProposals(list) {
  return (Array.isArray(list) ? list : []).filter(p => p?.kind === 'workshop' && p.workshop?.selection)
    .sort((a, b) => String(b.created_at).localeCompare(String(a.created_at)));
}

/**
 * Die gemerkte Variante zu einer Antwort (Vergleich „Gemerkte Varianten“): wie „Variante merken“, mit eigener Beschriftung.
 * null, wenn die Antwort keinen Monat nach allem hat.
 */
export function variantOf(r, choice, labels) {
  const v = resultView(r);
  if (v.after == null) return null;
  // v3.15.0 (W5) — Geld nicht rechenbar (etwa ein Preis fehlt): Anschaffung und Plus offen („–“), nicht 0 €
  const open = !!v.reason;
  return { choice: choice || { heating: 'stay' }, labels, net: open ? null : (v.net ?? 0), during: v.during ?? v.after, month: v.after, ref: v.ref, paid: v.paid || { state: 'none' },
    paidMonth: r?.money?.paid_month ?? null, plus: open ? null : (v.plus ?? 0), co2: r?.stages?.invested?.co2_kg ?? null,
    // v3.15.0 (co2w) — „davon CO₂-Preis“ mit dieser Wahl in einem vollen Jahr ab dem Szenario (nur mit Szenario)
    co2Price: co2View(r)?.with ?? null };
}

/**
 * v3.15.0 (co2w, E90, Lead F1) — der CO₂-Preis ab einem Jahr im Geld der Seite: Preis, Jahr und „davon … im Jahr“ für den
 * Vergleich und mit der Investition (`money.co2`, ein volles Jahr ab dem Szenario). null ohne Szenario oder ohne Geld.
 * @returns {null|{year:number, eurT:number, ref:number, with:number}}
 */
export function co2View(r) {
  const c = r?.money?.co2;
  if (!c || num(c.eur_t) == null || num(c.reference_eur_year) == null || num(c.with_eur_year) == null) return null;
  return { year: c.from, eurT: c.eur_t, ref: c.reference_eur_year, with: c.with_eur_year };
}

/**
 * v3.15.0 (co2w, Lead F7 A) — der Monat ab dem Szenariojahr für den Satz oben: der gezeigte Unterschied im Monat zu Preisen von
 * heute (`resultView().less`) und der Unterschied der Aufschläge im Monat `delta` (ganze Euro, > 0: die Investition spart ihn).
 * `less` > 0 heißt günstiger als ohne die Investition. null ohne Szenario, ohne Anschaffung oder wenn die Aufschläge im Monat
 * weniger als 1 € auseinanderliegen (Lead F8 A: dann bleibt der Satz wie ohne Szenario; ungerundet verglichen, sonst stünde
 * 0,60 € als „1 €“ da). Bericht gleich (WorkshopReportModel::co2MonthView).
 * @returns {null|{year:number, eurT:number, less:number, delta:number}}
 */
export function co2MonthView(r) {
  const c = co2View(r);
  const v = resultView(r);
  if (!c || !['dearer', 'own', 'loan'].includes(v.state)) return null;
  const month = (c.ref - c.with) / 12;
  const delta = shownInt(month) ?? 0;
  return !(Math.abs(month) >= 1) ? null : { year: c.year, eurT: c.eurT, less: v.less + delta, delta };
}

/**
 * Die Sätze oben im Ergebnis (Zustände `dearer`, `own`, `loan`) als Katalogschlüssel mit Zahlen, in der Reihenfolge der Seite;
 * `{ paid: true }` ist der Satz zu „bezahlt“ (paidSentence der Seite). Bericht gleich (WorkshopReportModel::answerBlocks).
 * v3.15.0 (co2w, Lead F7 A) — mit CO₂-Preis ab einem Jahr: „zu Preisen von heute“, dann der Monat ab dem Szenariojahr; ist er
 * günstiger, steht statt „Das spart kein Geld.“ der Satz zu „bezahlt“. Ohne Szenario dieselben Sätze wie bisher. null in
 * anderen Zuständen.
 * @returns {null|Array<{key?:string, params?:object, paid?:boolean}>}
 */
export function answerParts(r) {
  const v = resultView(r);
  if (!['dearer', 'own', 'loan'].includes(v.state)) return null;
  const cm = co2MonthView(r);
  const co2 = cm ? [{ key: cm.less > 0 ? 'werkstatt.result.co2Less' : cm.less < 0 ? 'werkstatt.result.co2More' : 'werkstatt.result.co2Same',
    params: { year: cm.year, eurT: cm.eurT, less: Math.abs(cm.less), more: Math.abs(cm.less) } }] : [];
  const paid = { paid: true };
  if (v.state === 'dearer') {
    if (!cm) return [{ key: 'werkstatt.result.dearer', params: { net: v.net, more: -v.less } }];
    return [{ key: 'werkstatt.result.dearerToday', params: { net: v.net, more: -v.less } }, ...co2, cm.less > 0 ? paid : { key: 'werkstatt.result.noSaving', params: {} }];
  }
  if (v.state === 'loan') {
    const d = v.during - v.ref;
    // Lead F8 A — beim Kredit der Unterschied, der während und nach dem Kredit gilt: „jeden Monat … als zu Preisen von heute“
    const loanCo2 = cm ? [{ key: cm.delta > 0 ? 'werkstatt.result.co2LoanLess' : 'werkstatt.result.co2LoanMore',
      params: { year: cm.year, eurT: cm.eurT, less: Math.abs(cm.delta), more: Math.abs(cm.delta) } }] : [];
    return [v.own > 0 ? { key: 'werkstatt.result.loanOwn', params: { own: v.own } } : null,
      d > 0 ? { key: 'werkstatt.result.loanMore', params: { more: d, years: v.loanYears } } : d < 0 ? { key: 'werkstatt.result.loanLess', params: { less: -d } } : { key: 'werkstatt.result.loanSame', params: {} },
      v.less > 0 ? { key: cm ? 'werkstatt.result.afterToday' : 'werkstatt.result.after', params: { less: v.less } } : null, ...loanCo2, paid,
      // v3.15.1 (#144, E125) — ein Kredit über den Verlauf hinaus: die Restschuld gehört zu „Ihr spart von Anfang an“
      v.rest > 0 ? { key: 'werkstatt.result.restDebt', params: { rest: v.rest, years: v.horizon } } : null].filter(Boolean);
  }
  return [{ key: cm ? 'werkstatt.result.ownToday' : 'werkstatt.result.own', params: { net: v.net, less: v.less } }, ...co2, paid];
}

/**
 * Der Beispielvorschlag des Schaufensters (Lead F8): vom Programm, nicht von einer KI, und so gekennzeichnet. Nur in der
 * Werkstatt, nicht in „Zu tun“ und nicht im Verlauf; „Übernehmen“ setzt nur die Eingaben der Seite. Die Pages-Demo hat seine
 * Rechnungen vorgerechnet (demoWalk).
 */
export const EXAMPLE_PROPOSAL = Object.freeze({
  id: 'example',
  selection: {
    // rechnet im Schaufenster mit Richtwerten (Speicher, PV vorhanden); eine neue PV bräuchte die Vergütung, Hybrid einen Preis
    saving: { room: 1, hot_water: 10, standby: 30, dryer: 0, water: 0, contract: true, hybrid: false },
    choice: { heating: 'stay', hybrid_mode: null, surface_new: null, roof: false, plug: false, pv_kwp: 0, battery_kwh: 10 },
    budget_eur: 30000,
    money: { mode: 'own', own_eur: null, loan_years: null },
  },
});

/** Warum eine Antwort keinen Betrag nach allem hat: Grund des Geldes, sonst der Stufe 3, sonst der Antwort (Code für werkstatt.code.*). */
export function proposalReason(r) {
  return r?.money?.reason_code || r?.stages?.invested?.reason_code || r?.reason_code || 'unknown';
}

/** Der Körper, mit dem „Ansehen“ den Vorschlag rechnet: die Seite mit dem Vorschlag, ohne Suche. */
export function proposalBody(st, carriers, sel) {
  const next = withProposal(st, sel);
  return stagesBody(next, { carriers, choice: next.custom });
}
