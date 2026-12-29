// =====================================================================
// v3.15.0 (W5, E61) — Werkstatt: Vorschlag der KI. Reine Funktionen der Seite (public/js/lib/werkstatt.js) und die
// eine Quelle der Grenzen (public/js/lib/werkstatt-limits.js).
//
// Geprüft: „Übernehmen“ (withProposal) setzt die Eingaben so, dass die Seite genau den Körper sendet, mit dem der Server den
// Vorschlag gerechnet hat (gemeinsame Fixture mit McpWorkshopProposalTest); die Regler nehmen ihre Grenzen aus der Quelle,
// die auch der Server liest; der Beispielvorschlag des Schaufensters liegt auf den Reglern und steht in den Wegen der
// Pages-Demo nur für das Schaufenster; jede Beschriftung der Karte steht in allen sieben Sprachen.
// Aufruf: node tests/werkstatt-ki.test.mjs
// =====================================================================
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const W = await import(new URL('../public/js/lib/werkstatt.js', import.meta.url).href);
const L = await import(new URL('../public/js/lib/werkstatt-limits.js', import.meta.url).href);
const read = (p) => readFileSync(resolve(ROOT, p), 'utf8');
let pass = 0, fail = 0;
const t = (name, cond, detail = '') => { if (cond) { pass++; return; } fail++; console.log(`  ✗ ${name}${detail ? ` — ${detail}` : ''}`); };
/** JSON mit sortierten Schlüsseln (die Reihenfolge der Felder trägt hier keine Bedeutung). */
const canon = (v) => JSON.stringify(v, (k, x) => (x && typeof x === 'object' && !Array.isArray(x) ? Object.fromEntries(Object.keys(x).sort().map(k2 => [k2, x[k2]])) : x));

// ── eine Quelle der Grenzen ────────────────────────────────────────────
{
  const src = read('public/js/lib/werkstatt-limits.js');
  const m = src.match(/\/\*\s*json:start\s*\*\/([\s\S]*?)\/\*\s*json:end\s*\*\//);
  let block = null;
  try { block = JSON.parse(m?.[1] ?? 'null'); } catch { /* unten rot */ }
  t('Grenzen: der Block zwischen den Markern ist JSON (so liest ihn WorkshopLimits)', !!block && canon(block) === canon(L.LIMITS));
  t('Grenzen: lib/werkstatt.js gibt dieselbe Quelle weiter', W.LIMITS === L.LIMITS);
  for (const l of W.LEVERS.filter(x => !x.toggle)) {
    const s = L.LIMITS.levers[l.key];
    t(`Grenzen: Regler ${l.key} aus der Quelle`, !!s && l.min === s.min && l.max === s.max && l.step === s.step && l.start === s.start);
  }
  const view = read('public/js/views/werkstatt.js');
  for (const k of ['pv_kwp', 'battery_kwh', 'budget_eur']) {
    t(`Grenzen: Regler ${k} der Seite liest die Quelle`, view.includes(`W.LIMITS.${k}.min, W.LIMITS.${k}.max, W.LIMITS.${k}.step`));
  }
  t('Grenzen: eigener Anteil liest den Schritt aus der Quelle', view.includes('W.LIMITS.own_eur.step'));
  t('Grenzen: Laufzeit des Kredits aus der Quelle', W.rangeOf('loan_years')[0] === L.LIMITS.loan_years.min && W.rangeOf('loan_years')[1] === L.LIMITS.loan_years.max);
  t('Grenzen: keine zweite Liste im Server', !/\b(room|hot_water|standby|pv_kwp)\b[^\n]*=>\s*\[\s*\d/.test(read('src/Services/Mcp/Tools/WorkshopProposalTool.php')));
}

// ── Übernehmen: derselbe Körper wie der Server ─────────────────────────
{
  const fx = JSON.parse(read('tests/fixtures/workshop-proposal/cases.json'));
  t('Fixture: drei Fälle', fx.cases.length === 3);
  for (const c of fx.cases) {
    const s0 = W.initialState();
    const st = W.withProposal(s0, c.selection);
    const body = W.stagesBody(st, { carriers: c.carriers, choice: st.custom });
    t(`${c.name}: Körper wie der Server`, canon(body) === canon(c.body), `${canon(body)} gegen ${canon(c.body)}`);
    t(`${c.name}: proposalBody ist derselbe Körper`, canon(W.proposalBody(s0, c.carriers, c.selection)) === canon(c.body));
    t(`${c.name}: der Anfang bleibt unverändert`, canon(s0) === canon(W.initialState()));
    // was der Vorschlag nicht nennt, bleibt: eigene Werte, Winter, Mieter, Experte
    const own = { ...W.initialState(), winter: 'cold', entered: { heat_pump_eur: 21000 }, model: 'trend', sd: { jaz: 0.3 } };
    const after = W.withProposal(own, c.selection);
    t(`${c.name}: eigene Werte, Winter und Experte bleiben`, after.winter === 'cold' && after.entered.heat_pump_eur === 21000 && after.model === 'trend' && after.sd.jaz === 0.3);
    // die Kachel der gewählten Technik ist an, damit „Selbst daran drehen“ sie zeigt
    const tech = W.techList(after.custom).map(x => x.key);
    t(`${c.name}: Kacheln der gewählten Technik an`, tech.every(k => after.allow[k] === true), tech.join(','));
    t(`${c.name}: Stufe nach dem Übernehmen`, W.proposalStage(c.selection) === (tech.length ? 3 : 2));
    // v3.15.1 (#146) — zur Miete rechnet Stufe 3 nur ein Balkonkraftwerk: Technik fürs eigene Haus rechnet und übernimmt die Seite als
    // „Eigenheim“, sonst stünde sie in der Variante, ohne gerechnet zu sein. Derselbe Körper wie der Server
    const rent = W.initialState({ tenant: true });
    const house = tech.some(k => k !== 'plug');
    t(`${c.name}: zur Miete ${house ? 'als Eigenheim gerechnet' : 'bleibt es bei der Miete'}`, W.withProposal(rent, c.selection).tenant === !house
      && (!house || canon(W.proposalBody(rent, c.carriers, c.selection)) === canon(c.body)));
  }
  t('Übernehmen zur Miete: ein Balkonkraftwerk und Hebel lassen die Miete stehen', W.withProposal(W.initialState({ tenant: true }), { choice: { heating: 'stay', plug: true } }).tenant === true
    && W.withProposal(W.initialState({ tenant: true }), { saving: { room: 1 } }).tenant === true);
  // nicht genannte Hebel sind 0, der Vertrag aus (Lead F3 A)
  const zero = W.withProposal(W.initialState(), { saving: { room: 1 } });
  t('Übernehmen: nicht genannte Hebel 0, Vertrag aus', zero.saving.room === 1 && zero.saving.hot_water === 0 && zero.saving.standby === 0 && zero.saving.contract === false);
  t('Übernehmen: Budget und Geld nur, wenn genannt', W.withProposal({ ...W.initialState(), budget: 12000 }, { saving: {} }).budget === 12000
    && W.withProposal(W.initialState(), { saving: {}, budget_eur: 50000 }).budget === 50000);
}

// ── Karte: Teile, Liste, Variante ──────────────────────────────────────
{
  const sel = JSON.parse(read('tests/fixtures/workshop-proposal/cases.json')).cases[1].selection;
  const parts = W.proposalParts(sel);
  t('Karte: Teile in der Reihenfolge der Zusammenfassung', parts.map(p => p.kind).join(',') === 'lever,lever,lever,hybrid,tech,tech,tech,tech,tech,budget,money', parts.map(p => p.kind).join(','));
  t('Karte: Hebel mit Wert', parts[0].key === 'room' && parts[0].value === 1.5);
  t('Karte: nichts genannt → keine Teile', W.proposalParts({ saving: {}, choice: { heating: 'stay' } }).length === 0);
  const list = W.workshopProposals([
    { id: 'mp_1', kind: 'reading', summary: 'x' },
    { id: 'mp_2', kind: 'workshop', created_at: '2027-01-15T08:00:00+00:00', workshop: { selection: sel } },
    { id: 'mp_3', kind: 'workshop', created_at: '2027-01-15T09:00:00+00:00', workshop: { selection: sel } },
    { id: 'mp_4', kind: 'workshop', created_at: '2027-01-15T10:00:00+00:00' },
  ]);
  t('Karte: nur Vorschläge der Werkstatt mit Auswahl, der jüngste zuerst', list.map(p => p.id).join(',') === 'mp_3,mp_2');
  const r = JSON.parse(read('tests/fixtures/scenario-stages/answer-heat-pump.json')).response;
  const v = W.variantOf(r, { heating: 'heat_pump' }, ['Vorschlag der KI']);
  const rv = W.resultView(r);
  t('Variante: Beträge wie „Variante merken“', !!v && v.month === rv.after && v.ref === rv.ref && v.net === (rv.net ?? 0) && v.labels[0] === 'Vorschlag der KI');
  t('Variante: ohne Monat nach allem keine', W.variantOf({ stairs: [] }, null, []) === null);
  const open = W.variantOf({ ...r, money: { ...r.money, reason_code: 'costs_open', net_eur: 0 } }, { heating: 'heat_pump' }, ['x']);
  t('Variante: fehlt ein Preis, sind Anschaffung und Plus offen, nicht 0 €', !!open && open.net === null && open.plus === null && open.month === rv.after);
}

// ── Beispielvorschlag des Schaufensters ────────────────────────────────
{
  const ex = W.EXAMPLE_PROPOSAL.selection;
  const onStep = (v, l) => { const n = (v - l.min) / l.step; return Math.abs(n - Math.round(n)) < 1e-9 && v >= l.min && (l.max == null || v <= l.max); };
  t('Beispiel: Hebel auf den Reglern', Object.entries(L.LIMITS.levers).every(([k, l]) => onStep(ex.saving[k], l)));
  t('Beispiel: Technik und Budget auf den Reglern', onStep(ex.choice.pv_kwp, L.LIMITS.pv_kwp) && onStep(ex.choice.battery_kwh, L.LIMITS.battery_kwh) && onStep(ex.budget_eur, L.LIMITS.budget_eur));
  t('Beispiel: keine Förderung, keine Kosten', !('costs' in ex) && !JSON.stringify(ex).includes('subsidy'));
  // dieselbe Auswahl, für die McpWorkshopProposalTest im Schaufenster einen Betrag verlangt
  t('Beispiel: wie in der gemeinsamen Fixture (rechnet im Schaufenster)', canon(ex) === canon(JSON.parse(read('tests/fixtures/workshop-proposal/cases.json')).example));
  t('Grund ohne Betrag: Geld, sonst Stufe 3, sonst Antwort', W.proposalReason({ money: { reason_code: 'costs_open' } }) === 'costs_open'
    && W.proposalReason({ money: null, stages: { invested: { reason_code: 'feed_in_open' } } }) === 'feed_in_open' && W.proposalReason({}) === 'unknown');
  const ask = async (opts) => { const seen = []; await W.demoWalk(['gas', 'strom'], async (b) => { seen.push(JSON.stringify(b)); return null; }, opts); return seen; };
  const withEx = await ask({ example: true });
  const without = await ask();
  const s0 = W.initialState();
  const view = JSON.stringify(W.proposalBody(s0, ['gas', 'strom'], ex));
  const st = W.withProposal(s0, ex);
  const search = JSON.stringify(W.stagesBody(st, { carriers: ['gas', 'strom'], search: true, choice: st.custom }));
  t('Demo: Ansehen und Stufe 3 nach dem Übernehmen vorgerechnet (Schaufenster)', withEx.includes(view) && withEx.includes(search));
  t('Demo: ohne Schaufenster nicht', !without.includes(view) && !without.includes(search) && withEx.length === without.length + 2);
}

// ── Texte in sieben Sprachen ───────────────────────────────────────────
{
  const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];
  const cat = Object.fromEntries(LANGS.map(l => [l, JSON.parse(read(`public/locales/${l}.json`))]));
  const get = (l, k) => k.split('.').reduce((o, p) => o?.[p], cat[l]);
  const card = read('public/js/views/werkstatt-ki.js');
  const keys = [...new Set([...card.matchAll(/'(werkstatt\.ki\.[a-zA-Z.]+)'/g)].map(m => m[1]))];
  t('Texte: die Karte nennt ihre Schlüssel', keys.length >= 15, String(keys.length));
  for (const k of [...keys, 'todo.ki.openWorkshop', 'settings.mcp.kind.workshop', 'settings.mcp.proposalReason', 'activity.mcp.workshop']) {
    for (const l of LANGS) t(`Texte: ${k} (${l})`, typeof get(l, k) === 'string' && get(l, k).length > 0);
  }
  // die Platzhalter je Sprache wie im Deutschen
  for (const k of keys) {
    const ph = (s) => [...String(s).matchAll(/\{(\w+)\}/g)].map(m => m[1]).sort().join(',');
    for (const l of LANGS) t(`Texte: Platzhalter ${k} (${l})`, ph(get(l, k)) === ph(get('de', k)));
  }
}

console.log(`\n  werkstatt-ki: ${pass} bestanden, ${fail} fehlgeschlagen`);
if (fail) process.exit(1);
