// =====================================================================
// v3.15.0 (W1, E58/E59) — Werkstatt „Haushaltsrechnung“: die Form der Antwort
// von POST /api/forecast/scenario/household, an der Fixture
// tests/fixtures/scenario-household/answer.json (Anfrage und Antwort).
//
// Gegen diese Form baut die Oberfläche (Einstieg „Was überlegst du?“). Ob die
// Fixture zur echten Antwort passt, prüft PHPUnit
// (ScenarioHouseholdTest::testTheFixtureHasTheShapeOfTheAnswer); hier steht,
// worauf sich die Oberfläche verlassen darf. Gerechnet wird nur auf dem Server.
//
// Aufruf: node tests/scenario-household.test.mjs
// =====================================================================
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';
import { readFileSync } from 'node:fs';

const __dir = dirname(fileURLToPath(import.meta.url));
// v3.15.0 (W1) — zwei Fixtures: Gas-Haus mit vorhandener PV ohne Viertelstunden (Stufe 1) und Gas-Haus ohne PV mit
// neuer PV aus einem Angebot (Stufe 2)
const FIXTURES = ['answer.json', 'answer-pv-new.json'].map(f => resolve(__dir, 'fixtures', 'scenario-household', f));

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
};
const num = v => typeof v === 'number' && Number.isFinite(v);
const numOrNull = v => v === null || num(v);
const near = (a, b, eps) => Math.abs(a - b) <= eps;
const sum = xs => xs.reduce((s, x) => s + x, 0);

const CARRIERS = ['gas', 'heizoel', 'pellets', 'strom', 'pv_einspeisung'];
const ORIGINS = ['measured', 'entered', 'example', 'country', 'settings'];

for (const FIXTURE of FIXTURES) {
const doc = JSON.parse(readFileSync(FIXTURE, 'utf8'));
const r = doc.response;
console.log(`\n── ${FIXTURE.split('/').pop()}`);

console.log('Kopf');
t('form household, Normaljahr, gültig', r.form === 'household' && r.basis === 'normal_year' && r.valid === true);
t('Stichtag als Datum', /^\d{4}-\d{2}-\d{2}$/.test(r.as_of));
for (const k of ['inputs', 'carriers', 'pv', 'months', 'totals', 'load', 'invest', 'payback', 'sensitivity', 'assumptions', 'not_included', 'warnings']) {
  t(`Feld ${k}`, k in r);
}

console.log('Form für Vorschläge (inputs)');
t('inputs trägt alle Teile der Anfrage', ['heat', 'power', 'pv', 'battery', 'prices', 'years'].every(k => k in r.inputs));
t('Voreinstellungen ausgeschrieben', r.inputs.power.supply === 'household' && Number.isInteger(r.inputs.years));
t('Anfrage der Fixture ist in inputs enthalten', r.inputs.heat.replace.jaz === doc.request.heat.replace.jaz
  && r.inputs.battery.kwh === doc.request.battery.kwh);

console.log('Energieträger');
const keys = Object.keys(r.totals.base.eur_by_carrier);
t('Schlüssel sind Verbrauchsarten (Farben aus der SSOT)', keys.every(k => CARRIERS.includes(k)), keys.join(', '));
t('carriers nennt Heizung, Strom, Einspeisung', r.carriers.power.utility === 'strom'
  && (r.carriers.heat === null || CARRIERS.includes(r.carriers.heat.utility))
  && (r.carriers.feed_in === null || r.carriers.feed_in.utility === 'pv_einspeisung'));
t('Einspeisung als Erlös negativ', r.totals.base.eur_by_carrier.pv_einspeisung === undefined || r.totals.base.eur_by_carrier.pv_einspeisung <= 0);

console.log('Monate Januar bis Dezember');
t('zwölf Monate, m = 1 … 12', r.months.length === 12 && r.months.every((m, i) => m.m === i + 1));
t('je Monat vorher und nachher je Energieträger', r.months.every(m => ['base', 'scen'].every(s =>
  keys.every(k => numOrNull(m[s].eur_by_carrier[k]) && numOrNull(m[s].kwh_by_carrier[k])))));
t('je Monat die neue Last und woher sie kommt', r.months.every(m => ['hp_kwh', 'ev_kwh', 'heat_kwh', 'load_kwh', 'load_from_pv_kwh',
  'load_from_grid_kwh', 'pv_to_hp_kwh'].every(k => num(m.scen[k]))));
t('PV + Netz = Last', r.months.every(m => near(m.scen.load_from_pv_kwh + m.scen.load_from_grid_kwh, m.scen.load_kwh, 0.11)));
// Spanne: vorhandene PV ohne Viertelstunden oder eine neue PV (Eigenverbrauch laut Angebot als Spanne)
const ranged = (r.pv && r.pv.source === 'months') || r.pv_new !== null;
t('Spanne je Monat nur ohne Viertelstunden oder mit neuer PV', r.months.every(m => ranged ? m.scen_low !== null && m.scen_high !== null
  : m.scen_low === null && m.scen_high === null));
const total = s => sum(Object.values(s.eur_by_carrier));
t('scen_low ist die Variante der günstigeren Differenz (mehr aus der PV), scen_high die ungünstigere',
  r.months.every(m => m.scen_low === null || (total(m.scen_low) <= total(m.scen_high) + 0.01
    && m.scen_low.load_from_pv_kwh >= m.scen_high.load_from_pv_kwh)));
t('Monate ergeben das Jahr (Differenz)', near(sum(r.months.map(m => m.delta_eur)), r.totals.delta.eur, 0.15));
for (const k of keys) {
  t(`Monate ergeben das Jahr (${k}, nachher)`, near(sum(r.months.map(m => m.scen.eur_by_carrier[k])), r.totals.scen.eur_by_carrier[k], 0.15));
}

console.log('Jahr, Spanne, Vorzeichen');
const d = r.totals.delta;
t('Differenz = nachher − vorher', near(r.totals.scen.eur - r.totals.base.eur, d.eur, 0.02));
t('eur_low ≤ eur ≤ eur_high (low = günstigste)', d.eur_low <= d.eur && d.eur <= d.eur_high, `${d.eur_low} ≤ ${d.eur} ≤ ${d.eur_high}`);
t('CO₂ mit Spanne', num(d.co2_kg) && d.co2_kg_low <= d.co2_kg && d.co2_kg <= d.co2_kg_high);
t('Last: aus der PV zwischen den Grenzen', r.load.from_pv_kwh_low <= r.load.from_pv_kwh && r.load.from_pv_kwh <= r.load.from_pv_kwh_high);

console.log('Anschaffung und Jahre');
const p = r.payback;
t('Anschaffung = Summe der Posten − Zuschuss', near(sum(Object.values(r.invest.items).filter(num)) - (r.invest.subsidy_eur || 0), r.invest.total_eur, 0.01));
// K1 — eine Maßnahme ohne Kosten spart gegen heute, zahlt aber keine Anschaffung zurück; ohne solche Posten ist beides gleich
const freeSaving = (r.inputs.heat?.measures || []).some(m => m.active && !(m.cost_eur > 0)) || r.inputs.pv.self_use_pct !== 0;
t('Ersparnis der Anschaffung: ohne das kostenlose Sparen', num(p.saving_eur_year)
  && (freeSaving ? p.saving_eur_year < -d.eur - 1 : near(p.saving_eur_year, -d.eur, 0.01)));
t('Verlauf: Jahr 0 bis Horizont, beginnt bei −Anschaffung', p.curve.length === p.horizon_years + 1 && p.curve[0].year === 0 && p.curve[0].eur === -p.invest_eur);
t('bezahlt gemacht im ersten Jahr mit Summe ≥ 0', p.years === null || (p.curve[p.years].eur >= -0.01 && (p.years === 0 || p.curve[p.years - 1].eur < 0)));
t('years_low ≤ years (schneller mit mehr PV)', p.years_low === null || p.years === null || p.years_low <= p.years);
t('never und beyond_horizon sind Wahrheitswerte', typeof p.never === 'boolean' && typeof p.beyond_horizon === 'boolean');

console.log('Empfindlichkeit');
t('je Größe kleiner und größer', r.sensitivity.every(s => ['power_price', 'fuel_price', 'jaz', 'pv_yield', 'winter'].includes(s.key)
  && num(s.low.change) && num(s.high.change) && s.low.change < s.high.change && numOrNull(s.low.delta_eur) && numOrNull(s.high.delta_eur)));
const by = Object.fromEntries(r.sensitivity.map(s => [s.key, s]));
t('teurer Strom spart weniger', by.power_price.high.delta_eur > d.eur);
t('bessere Arbeitszahl spart mehr', !by.jaz || by.jaz.high.delta_eur < d.eur);

console.log('Annahmen');
t('jede Annahme mit Herkunft', r.assumptions.every(a => typeof a.key === 'string' && ORIGINS.includes(a.origin)));
const a = Object.fromEntries(r.assumptions.map(x => [x.key, x]));
t('JAZ und Nutzungsgrad stehen dabei', 'jaz' in a && 'efficiency_old' in a);
t('Vergleichswert aus dem Länderkern mit Quelle', !a.jaz_field_test || (a.jaz_field_test.origin === 'country' && typeof a.jaz_field_test.source === 'string'));
t('was nicht enthalten ist', Array.isArray(r.not_included) && r.not_included.includes('maintenance'));
t('Warnungen mit Code', r.warnings.every(w => typeof w.code === 'string'));

console.log('Neue PV aus dem Angebot (Stufe 2)');
if (r.pv_new === null) {
  t('ohne neue PV: pv_new null, Erzeugung 0', r.load.pv_new_kwh === 0 && r.months.every(m => m.scen.pv_new_kwh === 0));
} else {
  t('Monate nach der Einstrahlung des Normals (Anteile ergeben 1)', r.pv_new.months_from === 'radiation_normal'
    && r.pv_new.month_share.length === 12 && near(sum(r.pv_new.month_share), 1, 0.001));
  t('Erzeugung im Jahr = Ertrag laut Angebot', near(r.load.pv_new_kwh, r.pv_new.yield_kwh, 0.5) && near(sum(r.months.map(m => m.scen.pv_new_kwh)), r.load.pv_new_kwh, 0.6));
  t('selbst genutzt zwischen den Grenzen, höchstens die Erzeugung', r.load.pv_new_self_use_kwh_low <= r.load.pv_new_self_use_kwh
    && r.load.pv_new_self_use_kwh <= r.load.pv_new_self_use_kwh_high && r.months.every(m => m.scen.pv_new_self_use_kwh <= m.scen.pv_new_kwh + 0.1));
  t('Einspeisung ist ein Energieträger (auch ohne vorhandene PV)', r.carriers.feed_in?.utility === 'pv_einspeisung');
  t('Hinweis § 51 EEG mit Quelle', r.warnings.some(w => w.code === 'pv_new_negative_prices' && w.source === 'de.eeg.51'));
  t('Ertrag ± in der Empfindlichkeit', r.sensitivity.some(s => s.key === 'pv_yield'));
  t('Anschaffung der neuen PV als Posten', num(r.invest.items.pv_new));
  // E72 (EEG 2027) — Wahl „Smart Meter“ in inputs; vor der Verkündung keine Grenze, dafür die Warnung mit Quelle und Änderungen
  t('Smart Meter: ja, nein oder offen', ['yes', 'no', 'open'].includes(r.inputs.pv.new.smart_meter));
  const cap = r.pv_new.feed_in_cap;
  const pending = r.warnings.find(w => w.code === 'eeg2027_pending');
  const aid = r.warnings.find(w => w.code === 'eeg2027_state_aid');
  // v3.15.0 (eeg2) — verkündet: Inbetriebnahme vor 2027 (Fixture vom 09.11.2026: 01.12.2026) ohne Grenze und Hinweis; ab 2027
  // mit Grenze und, bis zur Genehmigung der EU-Kommission, dem Hinweis auf § 104
  t('EEG 2027: vor 2027 nichts, ab 2027 Grenze (mit Hinweis auf § 104, solange er gilt); „angekündigt“ gibt es nicht mehr',
    !pending && ((cap === null && !aid && r.as_of < '2026-12-01')
      || (cap !== null && ['always', 'range', 'none'].includes(cap.applies) && num(cap.share) && num(cap.curtailed_kwh_max) && (!aid || aid.source === 'de.eeg.104'))));
}

console.log('Kapitalwert und Budget (Stufe 3)');
t('Zins in inputs und in payback (Vorgabe 3)', num(r.inputs.prices.interest_pct) && p.interest_pct === r.inputs.prices.interest_pct
  && (doc.request.prices?.interest_pct ?? 3) === p.interest_pct);
t('Kapitalwert mit Grenzen: low ≤ Mitte ≤ high', [p.npv_eur, p.npv_eur_low, p.npv_eur_high].every(num) && p.npv_eur_low <= p.npv_eur && p.npv_eur <= p.npv_eur_high);
t('Kapitalwert = letzter Punkt des abgezinsten Verlaufs', p.curve.at(-1).disc_eur === p.npv_eur);
t('Verlauf: Grenzen nach Größe, abgezinst nie über einfach', p.curve.every(c => c.eur_low <= c.eur_high && c.disc_eur_low <= c.disc_eur_high
  && c.disc_eur <= c.eur + 0.005));
t('abgezinst bezahlt nie früher als einfach', p.years_discounted === null || (p.years !== null && p.years_discounted >= p.years));
t('ohne budget_eur kein Budget', doc.request.budget_eur !== undefined || r.budget === null);
if (r.budget) {
  const b = r.budget;
  const KINDS = ['measure', 'heat_pump', 'pv_size', 'pv_new', 'battery'];
  t('Budget: Kandidaten mit Kosten und Ersparnis allein', b.candidates.length > 0 && b.candidates.every(c => KINDS.includes(c.kind) && num(c.cost_eur) && c.cost_eur > 0
    && numOrNull(c.saving_eur_year)));
  const prop = x => x === null || (Array.isArray(x.chosen) && x.chosen.length > 0 && x.chosen.every(c => KINDS.includes(c.kind))
    && x.cost_eur <= b.budget_eur + 0.005 && num(x.saving_eur_year) && numOrNull(x.years) && numOrNull(x.npv_eur));
  t('Budget: zwei Vorschläge unter dem Budget', prop(b.max_saving) && prop(b.fastest_payback));
  t('Budget: dieselbe Kombination nur einmal (same)', b.same ? b.fastest_payback === null : true);
  t('Budget: am meisten gespart ≥ am schnellsten bezahlt', !b.max_saving || !b.fastest_payback || b.max_saving.saving_eur_year >= b.fastest_payback.saving_eur_year);
  t('Budget: am schnellsten bezahlt hat das kleinere Verhältnis', !b.max_saving || !b.fastest_payback
    || b.fastest_payback.cost_eur / b.fastest_payback.saving_eur_year <= b.max_saving.cost_eur / b.max_saving.saving_eur_year);
}
}

console.log(`\n${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail === 0 ? 0 : 1);
