// =====================================================================
// v3.15.0 (K3, E83/E87) — Werkstatt in drei Stufen: reine Funktionen der Seite (public/js/lib/werkstatt.js) gegen die
// Fixtures der echten Antwort (tests/fixtures/scenario-stages/, ScenarioStagesTest hält ihre Form).
//
// Geprüft: Gezeigte Summen und Differenzen gehen auf; Zahlen der Seite sind die Zahlen der Antwort; der Körper der
// Anfrage ist fest (Pages-Demo) und passt zu ScenarioStages::normalize; jeder Code hat einen Satz.
// Aufruf: node tests/werkstatt-stages.test.mjs
// =====================================================================
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const W = await import(new URL('../public/js/lib/werkstatt.js', import.meta.url).href);
const read = (p) => readFileSync(resolve(ROOT, p), 'utf8');
const fx = (n) => JSON.parse(read(`tests/fixtures/scenario-stages/${n}.json`));
let pass = 0, fail = 0;
const t = (name, cond, detail = '') => { if (cond) { pass++; return; } fail++; console.log(`  ✗ ${name}${detail ? ` — ${detail}` : ''}`); };
const eq = (a, b) => JSON.stringify(a) === JSON.stringify(b);

// ── Reihenfolge der Antworten (lib/scenario-household.js latestOnly; bis v3.15.0 in werkstatt-decision.test.mjs, K3b) ──
{
  const { latestOnly } = await import(new URL('../public/js/lib/scenario-household.js', import.meta.url).href);
  const L = latestOnly();
  let done; const slow = L.run(() => new Promise(r => { done = r; }));
  const fast = await L.run(async () => 'neu');
  done('alt');
  t('latestOnly: die ältere Antwort überschreibt die neuere nicht', fast.stale === false && fast.value === 'neu' && (await slow).stale === true);
  let failLate; const late = L.run(() => new Promise((_, r) => { failLate = r; }));
  L.cancel(); failLate(new Error('spät'));
  t('latestOnly: ein alter Fehler ebenso wenig', (await late).stale === true);
}

// dazu der unordentliche Haushalt (Lücken, Zählertausch, geschätzte Ablesung, PV ohne Preis; ScenarioStagesTest schreibt ihn)
const FIX = ['answer', 'answer-heat-pump', 'answer-tenant', 'answer-modern', 'answer-messy', 'answer-p14a', 'answer-p14a-lever', 'answer-co2', 'answer-co2-dearer', 'answer-co2-loan', 'answer-co2-pv'];

// ── Treppe, Stufe 1 und 2: alles geht in ganzen Euro auf ────────────────
for (const name of FIX) {
  const { response: r } = fx(name);
  const levels = r.stairs.filter(s => s.kind === 'level');
  const v = W.stairsView(r, { basis: 'saved' });
  t(`${name}: Treppe zeigt die Stufen der Antwort`, eq(v.map(s => [s.key, s.eur_month]), levels.map(s => [s.key, s.eur_month])));
  // v3.15.0 (skw, L-SK5) — der Unterschied im Monat ist der der Jahresbeträge ÷ 12, gerundet (vorher: der gerundeten Monate)
  t(`${name}: Unterschied je Stufe = Unterschied der Jahre ÷ 12, gerundet`, v.slice(1).every((s, i) => s.less === -W.monthDelta(v[i].eur_year, s.eur_year)));
  // zwischen zwei Stufen ergeben die Schritte genau diesen Unterschied (Monat in ganzen Euro, Jahr auf den Cent)
  for (let i = 1; i < levels.length; i++) {
    const steps = W.stepsOf(r, levels[i].key);
    const m = Object.values(steps).reduce((a, x) => a + x.month, 0);
    const y = Object.values(steps).reduce((a, x) => a + x.year, 0);
    const want = -W.monthDelta(levels[i - 1].eur_year, levels[i].eur_year);
    t(`${name}: Schritte bis ${levels[i].key} gehen im Monat auf`, m === want, `${m} gegen ${want}`);
    t(`${name}: Schritte bis ${levels[i].key} gehen im Jahr auf den Cent auf`, Math.abs(y - (levels[i - 1].eur_year - levels[i].eur_year)) < 0.006);
  }
  const today = W.todayView(r);
  t(`${name}: Stufe 1 = Summe der Energien in ganzen Euro`, today && today.sum === today.eur_month, `${today?.sum} gegen ${today?.eur_month}`);
  t(`${name}: Stufe 1 = Stufe today der Antwort`, today?.eur_month === r.stages.today.eur_month && today.rows.length === r.stages.today.by_carrier.length);
  // v3.15.0 (W4) — „§ 14a anmelden“ hängt an einem Gerät ohne Modul (`p14a.lever_devices`), nicht an einem Energieträger
  t(`${name}: Hebel nur mit passendem Zähler`, W.leversFor(r).every(l => l.needs.some(x => r.carriers.some(c => c.role === x) || (x === 'p14a' && r.p14a?.lever_devices?.length > 0))));
}

// ── Gas-Haus mit eigenem Ersparten (Fixture answer) ─────────────────────
{
  const { response: r } = fx('answer');
  const res = W.resultView(r);
  t('Ergebnis: Erspartes, Beträge der Antwort', res.state === 'own' && res.ref === 319 && res.after === 240 && res.less === 79 && res.net === 10500 && res.rate === 0, JSON.stringify(res));
  t('Ergebnis: Auffüllen = heute nach dem Sparen (240 + 79)', res.during === 319 && res.back === 79);
  // seit K2 mit Wartung (130 €/Jahr) vorbelegt: 10.500 ÷ ((947,41 − 130) ÷ 12) = 154,1 → Monat 155 = 12 Jahre und 11 Monate
  t('Ergebnis: bezahlt nach 12 Jahren und 11 Monaten (paid_years, paid_rest_months)', res.paid.state === 'years' && res.paid.years === 12 && res.paid.months === 11);
  const dry = W.dryPoints(r);
  t('Durststrecke = money.years[].sum_eur', eq(dry.map(p => p.y), r.money.years.map(y => y.sum_eur)) && dry[0].y === -10500);
  const pv = W.proposalsView(r.search);
  t('Vorschläge: Karten aus der Antwort', pv.cards.length === r.search.proposals.length && pv.evaluated === 125 && pv.within === 41);
  t('Vorschläge: Betrag = eur_month (ohne Rate)', pv.cards.every((c, i) => c.month === r.search.proposals[i].eur_month && c.during === c.month + c.rate));
  t('Vorschläge: Reihenfolge der Merkmale fest', pv.cards[0].tags.join() === 'smallest,fastest');
  const loanCard = W.proposalsView({ proposals: [{ tags: ['lowest'], choice: { heating: 'stay', pv_kwp: 5 }, eur_month: 250, rate_eur_month: 99.6, net_eur: 9000, paid_years: 9, paid_rest_months: 2, plus_eur: 100 }] }).cards[0];
  t('Vorschläge: Betrag = eur_month, mit Kredit samt Rate in ganzen Euro', loanCard.month === 250 && loanCard.rate === 100 && loanCard.during === 350);
  t('Vorschlag „am schnellsten“ wird gewählt', W.sameChoice(W.currentChoice(W.initialState(), r.search), r.search.proposals.find(p => p.tags.includes('fastest')).choice));
  t('Technik einer Wahl', eq(W.techList({ heating: 'hybrid', hybrid_mode: 'max', surface_new: 'large', pv_kwp: 5, battery_kwh: 0, roof: false, plug: false }).map(x => x.key), ['hybrid', 'surface', 'pv']));
}

// ── Mit Kredit und E-Auto (Fixture answer-heat-pump) ────────────────────
{
  const { response: r } = fx('answer-heat-pump');
  const v = W.stairsView(r, { basis: 'saved' });
  t('E-Auto: eigene Stufe reference zwischen 2 und 3', eq(v.map(s => s.key), ['today', 'saved', 'reference', 'invested']) && v[2].stage === null);
  t('Kredit: Rate in ganzen Euro an Stufe 3', v[3].rate === 178);
  const res = W.resultView(r);
  t('Kredit: Abzahlen = Stufe 3 + Rate (Summe gezeigter Beträge)', res.state === 'loan' && res.during === 253 + 178 && res.ref === 396 && res.loanYears === 15, JSON.stringify(res));
  t('Kredit: Investition zählt gegen reference', res.less === 396 - 253);
}

// ── Mietwohnung (Fixture answer-tenant) ─────────────────────────────────
{
  const { response: r } = fx('answer-tenant');
  const s = W.initialState({ tenant: true });
  const b = W.stagesBody(s, { carriers: ['strom'], search: true });
  t('Miete: Suche nur Balkonkraftwerk', b.search.tenant === true && eq(Object.keys(b.search.allow), ['plug']) && b.money.mode === 'own');
  t('Miete: ohne Wahl keine Technik', eq(b.invest, { heating: 'stay' }));
  const rows = W.valueRows(r, s, { tech: new Set(['plug']) });
  t('Miete: nur Werte, die Mieter betreffen', rows.every(x => W.TENANT_VALUES.has(x.key)) && rows.some(x => x.key === 'plug_eur'));
}

// ── Körper der Anfrage: fest, vollständig, nach normalize gültig ────────
{
  const s0 = W.initialState();
  const b1 = W.stagesBody(s0, { carriers: ['gas', 'strom'], search: true });
  const b2 = W.stagesBody(W.initialState(), { carriers: ['gas', 'strom'], search: true });
  t('Körper: gleiche Eingabe, gleicher Text', JSON.stringify(b1) === JSON.stringify(b2));
  t('Körper: Hebel nach dem Entwurf K0 (1 Grad, 10 %, 30 W, 2 Ladungen, 10 %)', eq(b1.saving.room_delta, -1) && b1.saving.hot_water_pct === 10 && b1.saving.standby_watt === 30 && b1.saving.dryer_loads_week === 2 && b1.saving.water_pct === 10);
  t('Körper: Vertrag als günstigstes Angebot, nur für vorhandene Verträge', eq(b1.saving.tariffs, { gas: { kind: 'cheapest' }, strom: { kind: 'cheapest' } }));
  t('Körper: ohne eigene Werte keine Kosten (der Server nimmt seine Vorschläge)', eq(b1.costs, {}) && b1.money.mode === 'own' && !('loan_interest_pct' in b1.money));
  t('Körper: Suche mit Obergrenze, ohne Fernwärme und Dach (nicht gewählt)', b1.search.budget_eur === 30000 && !b1.search.allow.district && !b1.search.allow.roof && b1.search.allow.pv);
  const s1 = { ...W.initialState(), entered: { pv_eur_per_kwp: 1400, loan_interest_pct: 4.5, dryer_kwh_per_load: 2, roof_heat_pct: 15 }, allow: { ...W.initialState().allow, roof: true } };
  const b3 = W.stagesBody(s1, { carriers: ['gas'], search: true });
  t('Körper: eigene Werte an ihren Platz', b3.costs.pv_eur_per_kwp === 1400 && b3.money.loan_interest_pct === 4.5 && b3.saving.dryer_kwh_per_load === 2);
  // K3b (B1): der eigene Anteil geht getrennt an die Suche, Stufe 3 bleibt bei der Wahl (ohne Wahl kein Dach)
  t('Körper: Dach wirkt in der Suche', b3.search.roof_heat_pct === 15 && !('roof_heat_pct' in b3.invest) && !('roof' in b3.invest));
  const b3c = W.stagesBody(s1, { carriers: ['gas'], search: true, choice: { heating: 'stay', pv_kwp: 5, roof: false } });
  t('Körper: Suche mit Wahl ohne Dach rechnet Stufe 3 ohne Dach (B1)', b3c.search.roof_heat_pct === 15 && !('roof_heat_pct' in b3c.invest) && b3c.invest.pv_kwp === 5);
  const sug = W.stagesBody(W.initialState(), { carriers: ['gas'], choice: { heating: 'stay', roof: true } });
  t('Körper: Dach gewählt ohne eigenen Anteil → Vorschlag der Dämmung (invest.roof)', sug.invest.roof === true && !('roof_heat_pct' in sug.invest));
  t('Körper: ohne eigenen Anteil kein Dach in der Suche', !('roof_heat_pct' in W.stagesBody({ ...W.initialState(), allow: { ...W.initialState().allow, roof: true } }, { carriers: ['gas'], search: true }).search));
  const b4 = W.stagesBody(s1, { carriers: ['gas'], choice: { heating: 'stay', pv_kwp: 5, battery_kwh: 0, roof: false } });
  t('Körper: ohne Dach in der Wahl keine Dämmung in Stufe 3', !('roof_heat_pct' in b4.invest) && b4.invest.pv_kwp === 5 && !b4.search);
  const b5 = W.stagesBody(s1, { carriers: ['gas'], choice: { heating: 'hybrid', hybrid_mode: null, roof: true, plug: false } });
  t('Körper: Wahl mit Dach und Hybrid', b5.invest.roof_heat_pct === 15 && b5.invest.heating === 'hybrid' && b5.invest.hybrid_mode === 'cheapest');
  t('Körper: Balkonkraftwerk mit Leistung der Suche', W.choiceToInvest({ heating: 'stay', plug: true }, s0).plug_kwp === W.PLUG_KWP);
  const custom = { ...s0, prices: { gas: { working_price_ct: 8.5, base_eur_month: 12 } } };
  t('Körper: Preis von Hand vor dem Angebot', eq(W.stagesBody(custom, { carriers: ['gas', 'strom'] }).saving.tariffs.gas, { kind: 'custom', working_price_ct: 8.5, base_eur_month: 12 }));
  // v3.15.1 (#146) — ein leerer Grundpreis bleibt wie heute (null), eine eingetragene 0 ist 0
  const handPrice = (p) => W.stagesBody({ ...s0, prices: { gas: { working_price_ct: 8.5, ...p } } }, { carriers: ['gas'] }).saving.tariffs.gas.base_eur_month;
  t('Körper: leerer Grundpreis ist offen, 0 ist 0', handPrice({}) === null && handPrice({ base_eur_month: null }) === null && handPrice({ base_eur_month: 0 }) === 0);
  // v3.15.1 (#144) — zur Miete steht es in der Suche oder, ohne Suche, am Körper; im Eigenheim nirgends (Körper wie bisher)
  const rent = W.initialState({ tenant: true });
  t('Körper: Miete ohne Suche mit Angabe, mit Suche dort, Eigenheim ohne', W.stagesBody(rent, { choice: { plug: true } }).tenant === true && !('tenant' in W.stagesBody(rent, { search: true }))
    && W.stagesBody(rent, { search: true }).search.tenant === true && !('tenant' in W.stagesBody(s0, { carriers: ['gas'] })));
  t('Körper: „Weiß nicht“ rechnet wie alte Heizkörper', W.stagesBody({ ...s0, surface: 'unsure' }).heat.surface === 'old');
  t('Körper: Wetterjahr', eq(W.stagesBody({ ...s0, winter: 'year', year: 2024 }).weather, { kind: 'year', year: 2024 }));
  t('Körper: alles auf null, Vertrag heute', eq(W.stagesBody(W.zeroSaving(s0), { carriers: ['gas'] }).saving, { room_delta: 0, hot_water_pct: 0, standby_watt: 0, dryer_loads_week: 0, water_pct: 0, tariffs: {} }));
  t('Suche gilt weiter, wenn sich nur die Wahl ändert', W.searchKey({ ...s0, custom: { heating: 'stay', pv_kwp: 3 }, pick: 'most' }) === W.searchKey(s0));
  t('Suche neu, wenn sich ein Hebel ändert', W.searchKey({ ...s0, saving: { ...s0.saving, room: 2 } }) !== W.searchKey(s0));
  // gegen ScenarioStages::normalize: jedes Feld des Körpers ist dort bekannt
  const php = read('src/Services/ScenarioStages.php');
  const paths = [];
  const walk = (o, p) => { for (const [k, v] of Object.entries(o)) { if (v && typeof v === 'object' && !Array.isArray(v) && !['tariffs', 'allow'].includes(k)) walk(v, [...p, k]); else paths.push([...p, k].join('.')); } };
  // v3.15.0 (K3b) — Experte und Hebel aus K1-2: alles gesetzt
  const sx = { ...s0, model: 'trend', regression: 'linear', offers: { gas: 'c_offer_1' }, hybridSet: true, hpJaz: { from: 2.8, to: 3.4 }, smartMeter: 'yes',
    discount: 3, replace: 'own', replaceOwn: { years: 12, eur: 2500 }, evMore: { charging: 'day', fuel: 900, invest: 8000 }, hybridMode: 'max',
    allow: { ...s0.allow, ev: true, pellets: true }, entered: { fuel_price_heizoel: 1.05, pellet_eur_per_kg: 0.42, pellets_eur: 28000, pv_kwp_now: 6, hp_kw: 9,
      hp_kw_existing: 4, maintenance_eur_year: 150, power_pct_year: 2, fuel_pct_year: 3, water_pct_year: 1, feed_in_pct_year: -1 } };
  const bx = W.stagesBody(sx, { carriers: ['gas', 'strom'], search: true, choice: { heating: 'hybrid', hybrid_mode: 'max', pv_kwp: 8 } });
  t('Körper K3b: Modell, Angebot, Hybrid, Arbeitszahl', bx.model === 'trend' && bx.regression === 'linear' && eq(bx.saving.tariffs.gas, { kind: 'contract', contract_id: 'c_offer_1' })
    && bx.saving.hybrid === 'cheapest' && bx.saving.hp_jaz_from === 2.8 && bx.saving.hp_jaz_to === 3.4);
  t('Körper K3b: Brennstoffpreis, Pellets, PV erweitern, Leistung', bx.saving.fuel_prices.heizoel === 1.05 && bx.invest.pellet_eur_per_kg === 0.42 && bx.costs.pellets_eur === 28000
    && bx.invest.pv_kwp_now === 6 && bx.invest.hp_kw === 9 && bx.heat.hp_kw === 4 && bx.search.allow.pellets === true);
  t('Körper K3b: Smart Meter, Geld über die Jahre, E-Auto', bx.invest.smart_meter === 'yes' && bx.money.discount_pct === 3 && eq(bx.money.replacements, [{ key: 'battery', after_years: 12, eur: 2500 }])
    && bx.money.power_pct_year === 2 && bx.money.maintenance_eur_year === 150 && bx.ev.charging === 'day' && bx.ev.fuel_saved_eur_year === 900 && bx.ev.invest_eur === 8000);
  t('Körper K3b: Speicher ohne Ersatz', eq(W.stagesBody({ ...s0, replace: 'none' }, { carriers: ['gas'] }).money.replacements, []));
  const plain = JSON.stringify(b1);
  t('Körper K3b: ohne Einstellung keins der neuen Felder (Demo findet ihre Antworten)', !/"(model|regression|smart_meter|discount_pct|replacements|hp_jaz_from|charging|fuel_prices|pellets|contract_id|uncertainty)"/.test(plain) && !('hybrid' in b1.saving), plain);
  t('Körper K3b: alles auf null nimmt die Hebel aus K1-2 mit', (() => { const z = W.stagesBody(W.zeroSaving(sx), { carriers: ['gas', 'strom'] }); return !z.saving.hybrid && !('hp_jaz_from' in z.saving) && !z.saving.fuel_prices && !JSON.stringify(z).includes('contract_id'); })());
  t('Körper K3b: Streuungen nur für „Wie sicher“, nur gültige', eq(W.withUncertainty({ a: 1 }, { sd: { jaz: 0.2, heat: 99, bogus: 1, interest: null } }), { a: 1, uncertainty: { sd: { jaz: 0.2 } } }) && eq(W.withUncertainty({ a: 1 }, { sd: {} }), { a: 1 }) && W.ownSdCount({ sd: { jaz: 0.2, heat: null } }) === 1);
  t('Eigene Annahmen des Experten zählen und gehen mit „Alle zurück“', W.ownExtraCount(sx) === 6 && (() => { const r = W.resetOwn({ ...sx, sd: { jaz: 0.2 } });
    return W.ownExtraCount(r) === 0 && W.ownSdCount(r) === 0 && W.ownCount(r) === 0 && r.evMore.charging === 'day' && r.smartMeter === 'yes'; })(), String(W.ownExtraCount(sx)));
  t('Bericht K3b: mit den eigenen Streuungen', W.reportBody({ ...s0, sd: { jaz: 0.3 } }, ['gas'], null, 'full').uncertainty?.sd?.jaz === 0.3 && !('uncertainty' in W.reportBody(s0, ['gas'], null, 'full')));
  for (const b of [b1, b3, b5, bx, W.stagesBody({ ...s0, allow: { ...s0.allow, ev: true }, money: { mode: 'mix', own_eur: 5000 }, boilerDue: true, measures: [{ heat_pct: 5 }] }, { carriers: ['gas'], search: true })]) walk(b, []);
  const unknown = [...new Set(paths)].filter(p => !php.includes(`'${p}'`) && !php.includes(`"${p}"`) && !php.includes(`'${p.split('.').pop()}'`));
  t('Körper: jedes Feld kennt ScenarioStages::normalize', unknown.length === 0, unknown.join(', '));
  // Demo: vorgerechnete Wege
  const pb = W.presetBodies(['gas', 'strom']);
  t('Demo: sechs Wege, alle mit Suche, alle verschieden', pb.length === 6 && pb.every(b => b.search) && new Set(pb.map(b => JSON.stringify(b))).size === 6);
  const { response: r } = fx('answer');
  const cb = W.presetChoiceBodies(W.initialState(), ['gas', 'strom'], r);
  t('Demo: je Vorschlag ein Körper ohne Suche', cb.length === r.search.proposals.length && cb.every(b => !b.search));
  // der Weg der Seite: Start mit Suche, Wahl, Vorschläge, dann Winter, null, ohne Sparen, Miete
  const tenantR = fx('answer-tenant').response;
  const demo = await W.demoWalk(['gas', 'strom'], async (b) => (b.search ? (b.search.tenant ? tenantR : r) : { stairs: [] }));
  const bodies = demo.map(([b]) => JSON.stringify(b));
  t('Demo-Weg: jeder Körper einmal, der Start zuerst', new Set(bodies).size === bodies.length && bodies[0] === JSON.stringify(W.stagesBody(s0, { carriers: ['gas', 'strom'], search: true })));
  const fastest = W.currentChoice(s0, r.search);
  t('Demo-Weg: Winter kalt erst schnell mit der alten Wahl, dann mit Suche', bodies.includes(JSON.stringify(W.stagesBody({ ...s0, winter: 'cold' }, { carriers: ['gas', 'strom'], choice: fastest })))
    && bodies.includes(JSON.stringify(W.stagesBody({ ...s0, winter: 'cold' }, { carriers: ['gas', 'strom'], search: true, choice: fastest }))));
  t('Demo-Weg: jeder Vorschlag angetippt', r.search.proposals.every(p => bodies.includes(JSON.stringify(W.stagesBody(s0, { carriers: ['gas', 'strom'], choice: p.choice })))));
  const plug = tenantR.search.proposals[0]?.choice;
  t('Demo-Weg: Miete mit Balkonkraftwerk', !plug || bodies.includes(JSON.stringify(W.stagesBody(W.initialState({ tenant: true }), { carriers: ['gas', 'strom'], choice: plug }))));
  // v3.15.1 (#146) — ein Miethaushalt beginnt zur Miete: Start, Wahl, Winter, „alles auf null“, „ohne Sparen“ von dort aus, dazu der
  // Klick auf „Eigenheim“ (erst schnell mit der alten Wahl, dann mit Suche, dann jeder Vorschlag)
  {
    const cs = ['gas', 'strom'], rent = W.initialState({ tenant: true });
    const walk = (await W.demoWalk(cs, async (b) => (b.search ? (b.search.tenant ? tenantR : r) : { stairs: [] }), { tenant: true })).map(([b]) => JSON.stringify(b));
    const has = (st, o) => walk.includes(JSON.stringify(W.stagesBody(st, { carriers: cs, ...o })));
    t('Demo-Weg zur Miete: der Start zuerst, jeder Körper einmal', walk[0] === JSON.stringify(W.stagesBody(rent, { carriers: cs, search: true })) && new Set(walk).size === walk.length);
    t('Demo-Weg zur Miete: Wahl und die üblichen Schalter von diesem Start aus', plug?.plug === true && has(rent, { choice: plug })
      && has({ ...rent, winter: 'cold' }, { choice: plug }) && has({ ...rent, winter: 'cold' }, { search: true, choice: plug }) && has({ ...rent, winter: 'mild' }, { search: true, choice: plug })
      && has(W.zeroSaving(rent), { search: true, choice: plug }) && has({ ...rent, basis: 'today' }, { search: true, choice: plug }));
    t('Demo-Weg zur Miete: Klick auf „Eigenheim“ und jeder Vorschlag dort', has(s0, { choice: plug }) && has(s0, { search: true, choice: plug })
      && r.search.proposals.every(p => has(s0, { choice: p.choice })));
    t('Demo-Weg zur Miete: keine Heizung zur Wahl (die Seite bietet keine an)', !walk.some(b => /"tenant":true/.test(b) && /"heating":"(heat_pump|hybrid|district|pellets)"/.test(b)));
  }
  // v3.15.0 (W4) — § 14a: Hebel an (Vorgabe K0-Stil), aus nicht im Körper; Expertenwahl; Demo mit je einem Fall
  t('§ 14a: Hebel an im Körper, aus nicht', b1.saving.p14a === true && !('p14a' in W.stagesBody({ ...s0, saving: { ...s0.saving, p14a: false } }, { carriers: ['gas'] }).saving));
  t('§ 14a: Vorgaben der Wahl gehen nicht mit, eine andere schon', !('p14a' in b1)
    && eq(W.stagesBody({ ...s0, p14a: { module: 'module2', new_point: 'parallel' } }, { carriers: ['gas'] }).p14a, { module: 'module2', new_point: 'parallel' }));
  t('§ 14a: eigene Werte an ihren Platz', eq(W.stagesBody({ ...s0, entered: { p14a_ap_ct: 9.52, p14a_install_eur: 900 } }, { carriers: ['gas'] }).p14a, { ap_ct: 9.52, install_eur: 900 }));
  t('§ 14a: Miete ohne Wahl des Moduls', !('p14a' in W.stagesBody({ ...W.initialState({ tenant: true }), p14a: { module: 'module2' } }, { carriers: ['strom'] })));
  const hpChoice = { ...(fastest || { heating: 'stay' }), heating: 'heat_pump', hybrid_mode: null };
  t('Demo-Weg: Wärmepumpe selbst gewählt (§ 14a)', sameOrHas(bodies, W.stagesBody(s0, { carriers: ['gas', 'strom'], choice: hpChoice }), W.sameChoice(hpChoice, fastest)));
  t('Demo-Weg: Wärmepumpe mit dem Netz-Arbeitspreis 9,52 ct (§ 14a mit Betrag)', W.DEMO_P14A_AP_CT === 9.52
    && bodies.includes(JSON.stringify(W.stagesBody({ ...s0, entered: { p14a_ap_ct: 9.52 } }, { carriers: ['gas', 'strom'], choice: hpChoice }))));
  const lever = fx('answer-p14a-lever').response;
  const demo2 = await W.demoWalk(['strom'], async (b) => (b.search ? lever : { stairs: [] }));
  t('Demo-Weg: „§ 14a anmelden“ aus', demo2.some(([b]) => JSON.stringify(b) === JSON.stringify(W.stagesBody({ ...s0, saving: { ...s0.saving, p14a: false } }, { carriers: ['strom'], choice: W.currentChoice(s0, lever.search) }))));
  // „Eigenheim modern“ ohne den Hebel in der Anfrage: kein Posten § 14a, nur `p14a.lever_devices` sagt, dass er passt
  const modern = fx('answer-modern').response;
  t('§ 14a: Hebel nur mit Gerät ohne Modul', W.leversFor(lever).some(l => l.key === 'p14a') && W.leversFor(modern).some(l => l.key === 'p14a')
    && !modern.carriers.some(c => c.role === 'p14a') && !W.leversFor(r).some(l => l.key === 'p14a'));
}
function sameOrHas(list, body, same) { return same || list.includes(JSON.stringify(body)); }

// ── Werte mit Herkunft ──────────────────────────────────────────────────
{
  const { response: r } = fx('answer');
  const st = { ...W.initialState(), entered: { pv_eur_per_kwp: 1400 } };
  const rows = W.valueRows(r, st, { tech: new Set(['pv', 'battery']) });
  const pvRow = rows.find(x => x.key === 'pv_eur_per_kwp');
  t('Werte: eigener Wert ist markiert und gilt', pvRow?.origin === 'entered' && pvRow.shown === 1400 && pvRow.own);
  t('Werte: Annahme aus der Antwort mit ihrem Wert', rows.find(x => x.key === 'pv_yield_per_kwp')?.shown === 1081);
  t('Werte: nur Werte der gewählten Kacheln', !rows.some(x => x.key === 'heat_pump_eur') && rows.some(x => x.key === 'battery_eur_per_kwh'));
  const all = W.valueRows(r, W.initialState(), { all: true });
  t('Werte: alle Herkünfte bekannt', all.every(x => W.ORIGINS.includes(x.origin)));
  const open = W.valueRows({ values: [{ key: 'hybrid_eur', value: null, used: null, origin: 'open' }] }, W.initialState(), { all: true })[0];
  t('Werte: was offen ist, bleibt leer (keine eigene Zahl)', open.origin === 'open' && open.shown === null);
  const k2 = W.valueRows({ values: [{ key: 'pv_eur_per_kwp', value: 1500, used: 1500, origin: 'source', low: 1200, high: 1900, source_name: 'Quelle', source_url: 'javascript:alert(1)', as_of: '2026-11' }] }, W.initialState(), { all: true })[0];
  t('Werte: Spanne und Quelle von K2 (nur Adressen im Netz als Verweis)', k2.low === 1200 && k2.high === 1900 && k2.source_name === 'Quelle' && k2.source_url === null && W.safeUrl('https://example.org/a') === 'https://example.org/a');
  t('Eigene Werte zählen', W.ownCount({ entered: { a: 1, b: null, c: 2 } }) === 2);
  const opens = { values: ['jaz', 'disconnect_eur', 'subsidy_eur', 'hybrid_eur', 'loan_interest_pct', 'loan_years'].map(key => ({ key, value: null, used: null, origin: 'open' })) };
  const own = W.valueRows(opens, W.initialState(), { tech: new Set(['heat_pump', 'hybrid']) });
  t('Werte: Kredit erst bei Kredit oder beidem', !own.some(x => W.LOAN_VALUES.has(x.key))
    && W.valueRows(opens, { ...W.initialState(), money: { mode: 'loan' } }, { tech: new Set(['hybrid']) }).filter(x => W.LOAN_VALUES.has(x.key)).length === 2);
  t('Werte: „fehlen noch“ zählt nur, was eine Wahl ausfallen lässt', W.missingCount(own) === 1 && own.filter(x => x.optional).map(x => x.key).sort().join() === 'disconnect_eur,jaz,subsidy_eur', own.map(x => `${x.key}:${x.optional}`).join(' '));
  t('Haus: fehlende Wohnfläche und Baujahr', eq(W.houseFacts({ wohnflaeche_m2: 100, assumed_keys: ['wohnflaeche_m2'], baujahr: null }).map(f => f.missing), [true, true]));
  t('Haus: eingetragen', eq(W.houseFacts({ wohnflaeche_m2: 140, assumed_keys: [], baujahr: 1978 }).map(f => f.value), [140, 1978]));
}

// ── v3.15.1 (#148) — jeder Schritt der Stufe 3 und jeder Posten der Anschaffung hat auf Seite und Bericht denselben Namen ──
{
  const php = read('src/Services/ScenarioStages.php');
  const list = (name) => (new RegExp(`const ${name} = \\[([^\\]]*)\\]`).exec(php)?.[1].match(/'[a-z_0-9]+'/g) || []).map(x => x.slice(1, -1));
  const items = /private static function items\([\s\S]*?\n {4}\}/.exec(php)?.[0] || '';
  // was die Rechnung liefern kann: Schritte der Stufe 3, neue Heizungen, Posten aus items() und die, die money() anhängt
  const keys = new Set([...list('INVEST_STEPS'), ...list('HEATINGS').filter(k => k !== 'stay'), ...[...php.matchAll(/\['step', '([a-z_0-9]+)', \$inv/g)].map(m => m[1]),
    ...[...items.matchAll(/\$add\('([a-z_]+)'|\['key' => '([a-z_]+)'/g)].map(m => m[1] || m[2]), ...[...php.matchAll(/\$x\['items'\]\[\] = \['key' => '([a-z_0-9]+)'/g)].map(m => m[1])]);
  t('Namen: Schlüssel aus dem Quelltext gefunden', ['heating', 'p14a_new', 'disconnect', 'p14a', 'heat_pump', 'pellets', 'surface', 'roof', 'pv', 'battery', 'plug'].every(k => keys.has(k)), [...keys].join(' '));
  for (const l of ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl']) {
    const cat = JSON.parse(read(`public/locales/${l}.json`));
    const none = [...keys].filter(k => typeof W.techNameKey?.(k)?.split('.').reduce((o, p) => o?.[p], cat) !== 'string');
    t(`Namen (${l}): jeder Schritt und Posten steht im Katalog`, none.length === 0, none.join(', '));
  }
  const phpNames = Object.fromEntries([...(/const TECH_NAMES = \[([^\]]*)\]/.exec(read('src/Services/WorkshopReportModel.php'))?.[1] || '').matchAll(/'([a-z_0-9]+)' => '([\w.]+)'/g)].map(m => [m[1], m[2]]));
  t('Namen: Seite und Bericht nehmen dieselben', Object.keys(phpNames).length === 4 && eq(phpNames, W.TECH_NAMES), JSON.stringify(phpNames));
}

// ── Varianten merken ────────────────────────────────────────────────────
{
  const v = (n, c = { heating: 'stay', pv_kwp: n }) => ({ choice: c, month: 200 + n, ref: 300, during: 250 });
  let list = [];
  for (const n of [1, 2, 3, 4]) list = W.keepVariant(list, v(n));
  t('Varianten: höchstens drei, die älteste geht', list.length === 3 && list[0].month === 202);
  t('Varianten: dieselbe nicht doppelt', W.keepVariant(list, v(4)).length === 3 && W.keepVariant(list, v(4)) === list);
  t('Varianten: bester Wert je Zeile', W.bestOf([3, 1, 2]) === 1 && W.bestOf([3, 1, 2], true) === 3 && W.bestOf([5]) === null);
}

// ── Jeder Code hat einen Satz ───────────────────────────────────────────
{
  const de = JSON.parse(read('public/locales/de.json'));
  const get = (k) => k.split('.').reduce((o, p) => o?.[p], de);
  const php = read('src/Services/ScenarioStages.php');
  const direct = new Set([...php.matchAll(/'(?:code|reason_code)' => '([a-z_0-9]+)'/g), ...php.matchAll(/\$fail\('([a-z_0-9]+)'/g), ...php.matchAll(/\$reason = '([a-z_0-9]+)'/g)].map(m => m[1]));
  // dazu die Gründe aus ScenarioService::tariffRows (Vertrag in Stufe 2)
  const tariff = /function tariffRows[\s\S]*?\n {4}\}/.exec(read('src/Services/ScenarioService.php'))?.[0] || '';
  for (const m of tariff.matchAll(/'reason_code' => [^;]*?'([a-z_]+)'/g)) direct.add(m[1]);
  // v3.15.0 (K3b, F9 aus K2) — dazu Gründe in `match`-Armen und Bedingungen (Suche, Dämmung: `? 'code' : null`, `: 'code')`), die
  // der Ausdruck oben nicht sieht, und die Hinweise der Haushaltsrechnung, die über house() in `warnings` landen
  const fnBody = (src, name) => new RegExp(`function ${name}\\([\\s\\S]*?\\n {4}\\}`).exec(src)?.[0] || '';
  for (const m of php.matchAll(/\$reason = match \(true\) \{([\s\S]*?)\};/g)) for (const a of m[1].matchAll(/=> '([a-z_0-9]+)'/g)) direct.add(a[1]);
  // in der Suche sind Merkmale der Vorschläge und Gründe gegen eine andere Wahl keine Codes (eigene Prüfungen unten)
  const notCode = new Set([...W.PROPOSAL_TAGS, ...W.WHY_CODES]);
  for (const f of ['search', 'insulationOf']) for (const m of fnBody(php, f).matchAll(/\? '([a-z_0-9]+)' :|: '([a-z_0-9]+)'[);]|\$reason = '([a-z_0-9]+)'/g)) if (!notCode.has(m[1] || m[2] || m[3])) direct.add(m[1] || m[2] || m[3]);
  for (const m of php.matchAll(/\$why = [^;]*?\? '([a-z_0-9]+)' : null/g)) direct.add(m[1]);
  const hh = read('src/Services/ScenarioHousehold.php');
  const viaHouse = new Set();
  // v3.15.0 (zr) — powerData rechnet in atDate(), sein Rumpf heißt powerDataOn
  for (const f of ['heatData', 'meterMonths', 'powerMeter', 'powerData', 'powerDataOn', 'deductingSubmeters', 'pvYear', 'withModel']) for (const m of fnBody(hh, f).matchAll(/'code' => '([a-z_0-9]+)'/g)) viaHouse.add(m[1]);
  for (const m of fnBody(read('src/Services/ScenarioPv.php'), 'householdYear').matchAll(/'code' => '([a-z_0-9]+)'/g)) viaHouse.add(m[1]);
  viaHouse.delete('other_power_meters');   // house() lässt ihn aus (eigene Zählpunkte zählen mit)
  for (const c of viaHouse) direct.add(c);
  const missing = [...direct].filter(c => !W.KNOWN_CODES.has(c));
  t('Codes aus dem Quelltext haben einen Satz', missing.length === 0 && direct.has('no_offers') && direct.has('tariff_no_price'), missing.join(', '));
  t('Gründe aus match-Armen und Bedingungen gefunden (K2 Dämmung, Suche)', ['no_country_values', 'house_data_missing', 'not_estimated_for_type', 'no_heat_meter', 'already_suitable', 'roof_effect_open', 'roof_insulated', 'pellet_price_open'].every(c => direct.has(c)));
  t('Hinweise der Haushaltsrechnung gefunden', ['pv_range', 'pv_interpolated', 'price_partial', 'power_meter_missing', 'power_too_few_months', 'pv_incomplete', 'interpolated', 'model_filled'].every(c => viaHouse.has(c)), [...viaHouse].join(', '));
  // Hinweise der Werte (`values[].hint`) und die Herkünfte wie der Server
  const hints = new Set([...(/private function values\([\s\S]*?return \$out;/.exec(php)?.[0] || '').matchAll(/'hint' => [^\n]*?'([a-z_]+)' : null|'hint' => '([a-z_]+)'/g)].map(m => m[1] || m[2]));
  const noHint = [...hints].filter(h => !W.HINT_CODES.has(h) || typeof get(`werkstatt.hint.${h}`) !== 'string');
  t('Jeder Hinweis eines Werts hat einen Satz', hints.size >= 7 && noHint.length === 0, `${noHint.join(', ')} (${hints.size})`);
  // v3.15.0 (eeg2, E72) — Vergütung neuer PV aus dem Länderkern: Monat der Inbetriebnahme am Wert (nur bei fester Vergütung),
  // ab 20 kW der Hinweis „Marktwert“; der Satz steht im Katalog und die Seite nutzt ihn; der Hinweis auf § 104 ist ein Code
  const feedRow = (detail, extra = {}) => W.valueRows({ values: [{ key: 'feed_in_ct', value: 7, used: 7, unit: 'ct/kWh', origin: 'source', source: 'de.eeg.48.2', detail, ...extra }] }, W.initialState(), { all: true })[0];
  t('EEG 2027: Monat der Inbetriebnahme am Vorschlag', feedRow({ kind: 'feed_in_tariff', commissioned_on: '2027-01-01' })?.commissioned === '2027-01'
    && feedRow({ kind: 'market_value', commissioned_on: '2027-01-01' }, { value: null, used: null, origin: 'open', hint: 'market_value' })?.commissioned === null
    && feedRow({ kind: 'market_value', commissioned_on: '2027-01-01' }, { value: null, used: null, origin: 'open', hint: 'market_value' })?.hint === 'market_value'
    && feedRow(null)?.commissioned === null);
  t('EEG 2027: Satz „ab Inbetriebnahme“ im Katalog und auf der Seite', String(get('werkstatt.values.fromCommissioning')).includes('{month}')
    && read('public/js/views/werkstatt.js').includes("t('werkstatt.values.fromCommissioning', { month: fmt.month(v.commissioned) })"));
  t('EEG 2027: Hinweis auf § 104 ist ein bekannter Code mit Satz', W.KNOWN_CODES.has('eeg2027_state_aid') && String(get('werkstatt.code.eeg2027_state_aid')).includes('§ 104'));
  const phpOrigins = (/public const ORIGINS = \[([^\]]*)\]/.exec(php)?.[1] || '').match(/'[a-z_]+'/g)?.map(s => s.slice(1, -1)) || [];
  t('Herkünfte wie ScenarioStages::ORIGINS (auch default)', eq(phpOrigins, W.ORIGINS), phpOrigins.join());
  const noText = [...W.KNOWN_CODES, 'unknown'].filter(c => typeof get(`werkstatt.code.${c}`) !== 'string');
  t('Jeder bekannte Code steht im Katalog', noText.length === 0, noText.join(', '));
  t('Unbekannter Code: allgemeiner Satz', W.codeKey('neu_von_k2') === 'unknown' && W.codeKey('no_offers') === 'no_offers');
  const why = [...W.WHY_CODES].filter(c => typeof get(`werkstatt.why.${c}`) !== 'string' || typeof get(`werkstatt.why.short.${c}`) !== 'string');
  t('Gründe der Suche stehen im Katalog', why.length === 0, why.join(', '));
  const whyPhp = new Set([...read('src/Services/ScenarioStages.php').matchAll(/'(costs_more|dearer_month|pays_later|less_plus|over_budget|never_pays|[a-z_]+)'\]\[\$tag\]|'(over_budget|never_pays)'/g)].flatMap(m => [m[1], m[2]]).filter(Boolean));
  t('Gründe aus dem Quelltext bekannt', [...whyPhp].filter(c => /^(over_budget|never_pays)$/.test(c)).every(c => W.WHY_CODES.has(c)));
  const ni = [...W.KNOWN_NOT_INCLUDED, 'other'].filter(k => typeof get(`werkstatt.notIncluded.${k}`) !== 'string');
  t('Was nicht drin ist, steht im Katalog', ni.length === 0, ni.join(', '));
  const valuesFn = /private function values\([\s\S]*?return \$out;/.exec(read('src/Services/ScenarioStages.php'))?.[0] || '';
  const vals = new Set([...valuesFn.matchAll(/\$add\('([a-z_]+)'|'key' => '([a-z_]+)'|'([a-z_]+)' => '(?:ct\/kWh|EUR\/Monat|%|years)'/g)].map(m => m[1] || m[2] || m[3]));
  for (const f of fx('answer').response.values) vals.add(f.key);
  for (const k of ['heat_pump_eur', 'hybrid_eur', 'district_eur', 'surface_eur', 'roof_eur', 'pv_eur_per_kwp', 'battery_eur_per_kwh', 'plug_eur', 'boiler_new_eur', 'disconnect_eur', 'subsidy_eur']) vals.add(k);
  const noLabel = [...vals].filter(k => typeof get(`werkstatt.value.${k}`) !== 'string');
  t('Jeder Wert hat einen Namen', noLabel.length === 0, noLabel.join(', '));
  // K3b: dazu Schlüssel, die values() aus einer Liste setzt (`'heizoel' => 'fuel_price_heizoel'`, Preisentwicklung)
  const lits = new Set([...vals, ...[...valuesFn.matchAll(/'([a-z]+(?:_[a-z0-9]+)+)'/g)].map(m => m[1])]);
  t('Jedes Feld der Seite ist ein Wert der Antwort', Object.keys(W.VALUE_PATHS).every(k => lits.has(k)), Object.keys(W.VALUE_PATHS).filter(k => !lits.has(k)).join(', '));
  const noLabel2 = Object.keys(W.VALUE_PATHS).filter(k => typeof get(`werkstatt.value.${k}`) !== 'string');
  t('Jedes Feld der Seite hat einen Namen', noLabel2.length === 0, noLabel2.join(', '));
  const origins = [...W.ORIGINS, 'optional', 'sourceAsOf'].filter(o => typeof get(`werkstatt.origin.${o}`) !== 'string');
  const opt = [...W.OPTIONAL_VALUES].filter(k => typeof get(`werkstatt.values.optional.${k}`) !== 'string');
  t('Jeder wahlfreie Wert sagt, warum er leer bleiben darf', opt.length === 0, opt.join(', '));
  // v3.15.0 (Lead, L-K3f) — Bericht und Seite nennen dieselben Werte wahlfrei; vorher fehlten im Bericht vier, und Wartung ohne PV
  // (rechnet mit 0 €) stand auf beiden als „fehlt“
  const optPhp = new Set((/private const OPTIONAL = \[([^\]]*)\]/.exec(read('src/Services/WorkshopReportModel.php'))?.[1] || '').match(/[a-z0-9_]+/g) || []);
  const optDiff = [...new Set([...W.OPTIONAL_VALUES, ...optPhp])].filter(k => !(W.OPTIONAL_VALUES.has(k) && optPhp.has(k)));
  t('Bericht und Seite nennen dieselben Werte wahlfrei', optPhp.size > 0 && optDiff.length === 0, optDiff.join(', '));
  const maint = W.valueRows({ values: [{ key: 'maintenance_eur_year', value: null, used: 0, unit: 'EUR/year', origin: 'open' }] }, W.initialState(), { all: true })[0];
  t('Wartung ohne Vorschlag ist wahlfrei, nicht „fehlt“', maint?.optional === true && maint?.shown === 0, JSON.stringify(maint));
  // v3.15.0 (Lead, L-K3g) — „Er steht im Angebot.“ nur bei Preisen der Anschaffung; Netz-Arbeitspreis und Vergütung kommen von
  // Netzbetreiber und Bundesnetzagentur, der Strom je Ladung aus dem Datenblatt
  const offerOf = (key, unit) => W.valueRows({ values: [{ key, value: null, used: null, unit, origin: 'open' }] }, W.initialState(), { all: true })[0]?.offer;
  t('Angebotspreis: „Er steht im Angebot“', offerOf('heat_pump_eur', 'EUR') === true && offerOf('pv_eur_per_kwp', 'EUR/kWp') === true);
  t('Kein Angebot: Netz-Arbeitspreis, Vergütung, Strom je Ladung', offerOf('p14a_ap_ct', 'ct/kWh') === false && offerOf('feed_in_ct', 'ct/kWh') === false
    && offerOf('dryer_kwh_per_load', 'kWh') === false);
  t('Satz ohne Angebot steht im Katalog', typeof get('werkstatt.values.missingValue') === 'string' && !/Angebot/.test(get('werkstatt.values.missingValue')));
  t('Jede Herkunft hat eine Marke', origins.length === 0, origins.join(', '));
}

// ── v3.15.0 (K3b) — Namen der Energien: Strom zweimal (Schaufenster: Wärmepumpe mit eigenem Vertrag hinter dem Hauptzähler) ──
{
  const r = { carriers: [{ key: 'strom', utility: 'strom', role: 'power', name: 'Hauptzähler Strom' },
    { key: 'strom_heat_pump', utility: 'strom', role: 'heat_pump', name: 'Wärmepumpe (HT/NT)' }, { key: 'gas', utility: 'gas', role: 'heat', name: 'Gas' },
    { key: 'strom_x', utility: 'strom', role: 'power', name: '  Werkstatt  ' }] };
  const util = (u) => ({ strom: 'Strom', gas: 'Gas', fernwaerme: 'Fernwärme', pellets: 'Pellets' }[u] || u);
  const name = (k) => W.carrierLabel(r, k, util, 'Wärmepumpe');
  t('Energie zweimal: Hauptzähler heißt wie die Verbrauchsart', name('strom') === 'Strom', name('strom'));
  t('Energie zweimal: die Wärmepumpe in Klammern', name('strom_heat_pump') === 'Strom (Wärmepumpe)', name('strom_heat_pump'));
  t('Energie zweimal: sonst der Name des Zählers', name('strom_x') === 'Strom (Werkstatt)', name('strom_x'));
  t('Energie einmal: ohne Klammer', name('gas') === 'Gas' && W.carrierLabel({ carriers: [r.carriers[1]] }, 'strom_heat_pump', util, 'Wärmepumpe') === 'Strom');
  t('Neue Heizung ohne Zähler: Fernwärme, Pellets', name('district') === 'Fernwärme' && name('pellets_new') === 'Pellets');
  t('Farbe der Energie: die ihrer Verbrauchsart', W.carrierUtility(r, 'strom_heat_pump') === 'strom' && W.carrierUtility(r, 'gas') === 'gas');
}

// ── v3.15.0 (K3b, Auftrag 4) — „Bezahlt“: nie „sofort“, mit Kredit „ab dem ersten Monat günstiger“; alle Zustände ──
{
  const de = JSON.parse(read('public/locales/de.json'));
  const get = (k) => k.split('.').reduce((o, p) => o?.[p], de);
  const loan = { paid_month: 1, paid_years: 0, paid_rest_months: 0, rate_eur_month: 120 };
  t('Bezahlt im ersten Monat: „ab dem ersten Monat günstiger“', W.paidValueKey(W.paidView(loan)) === 'werkstatt.paid.nowCheaper' && get('werkstatt.paid.nowCheaper') === 'ab dem ersten Monat günstiger');
  const states = [W.paidView(loan), W.paidView({ paid_years: 13, paid_rest_months: 4 }), W.paidView({ never: true }), W.paidView({ beyond_horizon: true }), W.paidView(null)];
  t('Bezahlt: jeder Zustand hat einen Satz, keiner ist „sofort“', states.map(W.paidValueKey).every(k => typeof get(k) === 'string' && k !== 'werkstatt.paid.now'), states.map(W.paidValueKey).join());
  t('Bezahlt: Bezeichnung ohne „nach“, der Wert trägt es', get('werkstatt.proposals.paid') === 'Bezahlt' && get('werkstatt.paid.after') === 'nach {time}');
  const views = read('public/js/views/werkstatt.js');
  t('Bezahlt: Karten und Vergleich nehmen den Wert, nicht die Dauer', !/proposals\.paid'\)\)\}<\/span><b>\$\{esc\(paidText/.test(views) && !/k => paidText\(k\.paid\)/.test(views));
}

// ── v3.15.0 (K3b, Lead F6 A) — die Liste aller Kombinationen ──
{
  const s = fx('answer').response.search;
  const rows = W.comboRows(s);
  t('Liste: eine Zeile je Punkt, Wahl aus combos', rows.length === s.points.length && rows.length > 0 && rows.every((r, i) => r.net === s.points[i][0] && r.plus === s.points[i][2]));
  t('Liste: jeder Vorschlag mit seiner Wahl und seinem Monat', s.proposals.every(p => rows.some(r => W.sameChoice(r.choice, p.choice) && r.paid === p.paid_month && r.net === p.net_eur)));
  const byPlus = W.sortCombos(rows, 'plus', -1);
  t('Liste: sortiert nach Plus absteigend', byPlus.every((r, i) => i === 0 || byPlus[i - 1].plus >= r.plus));
  const byPaid = W.sortCombos([{ net: 1, paid: null }, { net: 2, paid: 30 }, { net: 3, paid: 10 }], 'paid', 1);
  t('Liste: „bezahlt“ ohne Monat steht hinten, auch absteigend', eq(byPaid.map(r => r.paid), [10, 30, null]) && eq(W.sortCombos([{ net: 1, paid: null }, { net: 2, paid: 30 }], 'paid', -1).map(r => r.paid), [30, null]));
  t('Liste: ohne Anschaffung kein „bezahlt“', W.comboRows({ combo_keys: s.combo_keys, combos: [['stay', null, null, false, 0, 0, false, 0]], points: [[0, 0, 0]] })[0].paid === null);
  t('Liste: Monat → Jahre und Monate wie der Server', eq(W.paidOfMonth(155), { state: 'years', years: 12, months: 11 }) && W.paidOfMonth(1).state === 'now' && W.paidOfMonth(null) === null);
}

// ── v3.15.0 (k7b, L-K7b2) — grob, dann fein gesucht: der Satz unter „Womit gerechnet ist“ ──
{
  const s = fx('answer').response.search;
  t('Grob: ohne grobe Suche kein Satz', W.coarseNote(s) === null && W.coarseNote(null) === null);
  t('Grob: gerechnet, alle möglichen, Schritt', eq(W.coarseNote({ ...s, evaluated: 403, coarse: { step_kwp: 4, of: 1204 } }), { count: 403, total: 1204, step: 4 }));
  const cat = JSON.parse(read('public/locales/de.json'));
  const de = 'werkstatt.how.coarse'.split('.').reduce((o, p) => o?.[p], cat);
  t('Grob: der Satz nennt gerechnete, mögliche und den Schritt, ohne Gedankenstrich', ['{n}', '{total}', '{step}'].every(p => de.includes(p)) && !/[–—]/.test(de));
  t('Grob: die Seite zeigt ihn unter „Hinweise“', /W\.coarseNote\(search\.data\)/.test(read('public/js/views/werkstatt.js')));
}

// ── v3.15.0 (K3b, Lead F4 A) — „Unser Monat“ ohne Anschaffung: Heute und Nach dem Sparen ──
{
  const lv = (o) => ({ stairs: Object.entries(o).map(([key, eur_month]) => ({ kind: 'level', key, eur_month })), money: null });
  t('Nichts investiert: „Nach dem Sparen“ mit dem Betrag der Stufe 2', W.savedRow(W.resultView(lv({ today: 366, saved: 336 }))) === 336);
  t('Nichts investiert, ohne Sparen gerechnet: nur „Heute“', W.savedRow(W.resultView(lv({ today: 366 }))) === null);
  t('Nichts investiert, Sparen ändert nichts: nur „Heute“', W.savedRow(W.resultView(lv({ today: 366, saved: 366 }))) === null);
  t('Mit Anschaffung: keine Zeile „Nach dem Sparen“', W.savedRow(W.resultView(fx('answer').response)) === null);
}

// ── v3.15.0 (skw, L-SK4) — Stufe 1 „Heute“ zeigt das Haus ohne Hebel ──
{
  const views = read('public/js/views/werkstatt.js');
  const today = views.slice(views.indexOf('function expertTodayHtml('), views.indexOf('// ── Stufe 2: Sofort sparen'));
  t('Heute: die Arbeitszahl-Grenze mit den heutigen Preisen', /h\.break_even_cop_today/.test(today) && !/h\.break_even_cop\b(?!_)/.test(today));
  t('Heute: Heizlast, Wärme und Warmwasser aus `heating`', ['h.load_kw', 'h.room_heat_kwh', 'h.hot_water_kwh', 'h.curve'].every(k => today.includes(k)));
  // jede Fixture mit Heizung (ScenarioStagesTest schreibt sie mit dem Server): ein Wert heute, die Heizlast = Vorschlag der Leistung
  for (const name of FIX) {
    const h = fx(name).response.heating;
    if (!h) continue;
    const hp = fx(name).response.values.find(v => v.key === 'hp_kw');
    t(`Heute (${name}): Arbeitszahl-Grenze heute da`, typeof h.break_even_cop_today === 'number' || h.break_even_cop_today === null);
    t(`Heute (${name}): eine Heizlast`, hp?.value === h.load_kw, `${hp?.value} gegen ${h.load_kw}`);
  }
  // „1 Grad weniger“ hat in beiden Wegen eine Spanne
  for (const name of FIX) for (const v of fx(name).response.values.filter(x => x.key === 'room_effect_pct')) {
    t(`1 Grad weniger (${name}, ${v.basis}): mit Spanne`, typeof v.low === 'number' && typeof v.high === 'number' && v.low <= v.value && v.value <= v.high && v.detail.limit_spread_c === 1);
  }
}

// ── v3.15.0 (skw, L-SK5) — „… € weniger im Monat“ = Unterschied der Jahresbeträge ÷ 12, gerundet (wie ScenarioStages::monthDelta) ──
{
  const md = W.monthDelta;
  t('Monat: 85,82 € im Jahr sind 7 € im Monat (nicht 349 − 341 = 8)', typeof md === 'function' && md(4182.31, 4096.49) === -7 && md(4096.49, 4182.31) === 7);
  t('Monat: genau 0,50 € weg von null, darunter 0, keine negative Null', md?.(100, 94) === -1 && md?.(100, 94.01) === 0 && Object.is(md?.(94.01, 100), 0) && Object.is(md?.(100, 94.01), 0));
  const r = { stairs: [{ kind: 'level', key: 'today', eur_month: 366, eur_year: 4392.79 }, { kind: 'level', key: 'saved', eur_month: 349, eur_year: 4182.31 },
    { kind: 'level', key: 'invested', eur_month: 341, eur_year: 4096.49 }], money: { net_eur: 16000, own_eur: 16000, loan_eur: 0, rate_eur_month: 0, paid_month: 200, paid_years: 16, paid_rest_months: 8 } };
  const v = W.stairsView(r, { basis: 'saved' });
  t('Treppe: 7 € weniger (Stufe 3), 18 € weniger (Stufe 2)', v[2].less === 7 && v[1].less === 18, JSON.stringify(v.map(s => s.less)));
  const res = W.resultView(r);
  t('Unser Monat: 7 € weniger, auffüllen mit 7 €', res.less === 7 && res.back === 7 && res.during === 348, JSON.stringify(res));
  const views = read('public/js/views/werkstatt.js');
  // v3.15.1 (#146) — im leeren Feld steht der Grundpreis von heute blass; ohne ihn bleibt das Feld ohne Platzhalter
  t('Stufe 2: Grundpreis von heute blass im leeren Feld', views.includes("const baseNow = (u) => (R.carriers || []).find(c => c.key === u)?.base_eur_month ?? null;")
    && views.includes('baseNow(u) != null ? ` placeholder="${esc(formatForInput(baseNow(u)))}"` : \'\''));
  t('Stufe 2: die Summe nimmt W.monthDelta', /const less = today && saved \? -W\.monthDelta\(today\.eur_year, saved\.eur_year\)/.test(views));
}

// ── v3.15.0 (skw, L-SK5) — „Eure Wahl“: Wärmepumpe ohne „nur“; Wärmepumpe hinter dem Hausanschluss: „davon“, schon in „Strom“ ──
{
  const only = { de: /\bnur\b/i, en: /\bonly\b/i, fr: /\bseule?s?\b/i, it: /\bsolo\b/i, es: /\bsolo\b/i, pt: /(^|\s)s[óo](\s|$)/i, nl: /\balleen\b/i };
  for (const [l, re] of Object.entries(only)) {
    const c = JSON.parse(read(`public/locales/${l}.json`)).werkstatt;
    t(`Wahl (${l}): Wärmepumpe in der Aufzählung ohne „nur“`, !re.test(c.techValue.heat_pump) && c.techValue.heat_pump !== c.tech.heat_pump, c.techValue.heat_pump);
    t(`Haus heute (${l}): Satz für eine Energie hinter dem Hausanschluss`, ['{qty}', '{carrier}'].every(p => (c.today?.qtyBehind || '').includes(p)) && (c.today?.qtyPart || '').includes('{qty}')
      && ['{sub}', '{carrier}'].every(p => (c.report?.house?.behindNote || '').includes(p)));
  }
  const rows = W.todayView({ stages: { today: { eur_month: 10, eur_year: 120, by_carrier: [{ key: 'strom', eur_month: 6, behind: null }, { key: 'strom_heat_pump', eur_month: 4, behind: 'strom' }] } } }).rows;
  t('Haus heute: die Zeile kennt den Zähler davor', rows[1].behind === 'strom' && rows[0].behind == null);
  t('Haus heute: die Seite sagt „davon … schon in Strom“', /c\.behind \? t\('werkstatt\.today\.qtyBehind'/.test(read('public/js/views/werkstatt.js')));
}

// ── v3.15.0 (skw, L-SK5) — das Budget begrenzt nur die Suche: eine eigene Wahl bleibt stehen ──
{
  const st = W.withProposal(W.initialState(), { choice: { heating: 'stay', battery_kwh: 10 } });
  const next = typeof W.withBudget === 'function' ? W.withBudget(st, st.budget + 1000) : null;
  t('Budget: ein Schritt ändert das Budget', next?.budget === st.budget + 1000);
  t('Budget: die eigene Wahl (Speicher 10 kWh) bleibt', next?.custom?.battery_kwh === 10 && W.sameChoice(next.custom, st.custom), JSON.stringify(next?.custom));
  t('Budget: ohne eigene Wahl bleibt es beim Vorschlag', W.withBudget?.(W.initialState(), 20000)?.custom === null);
  const views = read('public/js/views/werkstatt.js');
  const line = views.split('\n').find(l => l.includes("d.num === 'budget'")) || '';
  t('Budget: der Regler nimmt W.withBudget und setzt die Wahl nicht zurück', /W\.withBudget\(/.test(line) && !/custom\s*=\s*null/.test(line), line.trim());
}

// ── v3.15.0 (K3b, F9 aus K2) — Grund, Hinweis und Herkunft „Vorgabe der App“ an den Werten ──
{
  const values = [{ key: 'roof_heat_pct', value: null, used: null, origin: 'open', detail: { reason_code: 'house_data_missing', ask: ['baujahr'] } },
    { key: 'feed_in_ct', value: null, used: null, origin: 'open', hint: 'feed_in_rate_at_commissioning' },
    { key: 'loan_years', value: 10, used: 10, origin: 'default' }, { key: 'pv_kwp_now', value: null, origin: 'open', hint: 'neu_vom_server' }];
  const rows = W.valueRows({ values }, W.initialState(), { all: true });
  const by = Object.fromEntries(rows.map(x => [x.key, x]));
  t('Wert: warum er fehlt (detail.reason_code)', by.roof_heat_pct.reason === 'house_data_missing' && by.feed_in_ct.reason === null);
  t('Wert: Hinweis, wo man ihn findet', by.feed_in_ct.hint === 'feed_in_rate_at_commissioning' && by.pv_kwp_now.hint === null);
  t('Wert: Herkunft „Vorgabe der App“', by.loan_years.origin === 'default');
  const fuel = W.valueRows({ values: [{ key: 'fuel_price_pellets', value: 0.463, used: 0.463, origin: 'source' }] }, W.initialState(), { place: 'saving' })[0];
  t('Wert: Hebel ohne eigene Zahl bleibt leer, Richtwert als Vorschlag', fuel.shown === null && fuel.suggested === 0.463 && fuel.lever && fuel.optional
    && W.valueRows({ values: [{ key: 'fuel_price_pellets', value: 0.463, used: 0.463, origin: 'source' }] }, { ...W.initialState(), entered: { fuel_price_pellets: 0.5 } }, { place: 'saving' })[0].shown === 0.5);
  const hp = W.valueRows(fx('answer').response, W.initialState(), { tech: new Set(['heat_pump']) }).find(x => x.key === 'hp_kw');
  const hpRaw = fx('answer').response.values.find(v => v.key === 'hp_kw');
  t('Wert: Leistung der Wärmepumpe ohne Eingabe leer (Server rechnet ohne Grenze), Heizlast als Vorschlag', hpRaw.used === null && hp.shown === null && hp.suggested === hpRaw.value, JSON.stringify(hp));
  t('Wert: Hebel der Stufe 2 nicht unter „Preise und Werte“', !W.valueRows({ values: [{ key: 'fuel_price_pellets', value: 0.463, origin: 'source' }] }, W.initialState(), { tech: new Set(['pv']) }).length);
  const own = W.valueRows({ values }, { ...W.initialState(), entered: { roof_heat_pct: 12 } }, { all: true }).find(x => x.key === 'roof_heat_pct');
  t('Wert: eigener Wert ohne Grund des Fehlens', own.origin === 'entered' && own.reason === null);
  const fromServer = fx('answer').response.values.filter(v => v.detail?.reason_code);
  t('Gründe der Fixture haben einen Satz', fromServer.every(v => W.KNOWN_CODES.has(v.detail.reason_code)), fromServer.map(v => v.detail.reason_code).join());
}

// ── v3.15.0 (co2w, E90) — CO₂-Preis ab einem Jahr: Felder im Experten, Körper, Zeilen „davon CO₂-Preis“ (Fixture answer-co2) ──
{
  const r = fx('answer-co2').response;
  const off = fx('answer-heat-pump').response;
  const rows = W.valueRows(r, W.initialState(), { place: 'money' });
  const by = Object.fromEntries(rows.map(x => [x.key, x]));
  t('CO₂: beide Felder unter „Geld über die Jahre“', !!by.co2_scenario_eur_t && !!by.co2_scenario_from && W.MONEY_VALUES.includes('co2_scenario_eur_t'));
  t('CO₂: nicht unter „Preise und Werte“ der Technik', !W.valueRows(r, W.initialState(), { tech: new Set(['heat_pump']) }).some(x => x.key.startsWith('co2_scenario')));
  const offRows = Object.fromEntries(W.valueRows(off, W.initialState(), { place: 'money' }).map(x => [x.key, x]));
  const p = offRows.co2_scenario_eur_t;
  t('CO₂ ohne Eintrag: leer und wahlfrei, nennt womit die App weiterrechnet', p.origin === 'open' && p.optional && p.shown === null && p.assumed?.year === 2028 && p.assumed?.eur === 65
    && W.missingCount(Object.values(offRows)) === W.missingCount(Object.values(offRows).filter(x => x.key !== 'co2_scenario_eur_t')), JSON.stringify(p));
  t('CO₂ ohne Eintrag: Jahr als Vorgabe der App', offRows.co2_scenario_from.origin === 'default' && offRows.co2_scenario_from.shown === 2028);
  const set = Object.fromEntries(W.valueRows({ values: [{ key: 'co2_scenario_eur_t', value: 150, used: 150, unit: 'EUR/t', origin: 'settings' }] }, W.initialState(), { place: 'money' }).map(x => [x.key, x]));
  t('CO₂ aus den Einstellungen: Herkunft settings, gerechnet mit dem Wert', set.co2_scenario_eur_t.origin === 'settings' && set.co2_scenario_eur_t.shown === 150 && W.ORIGINS.includes('settings'));
  // eigener Wert: in die Anfrage unter money, zählt als eigener Wert, „Alle zurück“ nimmt ihn
  const st = { ...W.initialState(), entered: { co2_scenario_eur_t: 200, co2_scenario_from: 2030 } };
  const b = W.stagesBody(st, {});
  t('CO₂: eigener Wert in money (Preis und Jahr)', b.money.co2_scenario_eur_t === 200 && b.money.co2_scenario_from === 2030, JSON.stringify(b.money));
  t('CO₂: ohne eigenen Wert nicht im Körper (der Server nimmt die Einstellungen)', !('co2_scenario_eur_t' in W.stagesBody(W.initialState(), {}).money));
  t('CO₂: neue Suche, wenn sich der Preis ändert', W.searchKey(st) !== W.searchKey(W.initialState()));
  t('CO₂: zählt als eigener Wert und geht mit „Alle zurück“', W.ownCount(st) === 2 && W.ownCount(W.resetOwn(st)) === 0);
  t('CO₂: Grenzen wie der Server, das Jahr nur ganz', eq(W.rangeOf('co2_scenario_eur_t'), [0, 1000]) && eq(W.rangeOf('co2_scenario_from'), [2021, 2100]) && W.INTEGER_VALUES.has('co2_scenario_from'));
  // die Zeilen „davon CO₂-Preis“: ein volles Jahr ab dem Szenario, ohne und mit der Investition (money.co2)
  const c = W.co2View(r);
  t('CO₂: Zeile ohne und mit Investition aus money.co2', c && c.year === 2028 && c.eurT === 150 && c.ref === r.money.co2.reference_eur_year && c.with === r.money.co2.with_eur_year && c.ref > 0 && c.with === 0, JSON.stringify(c));
  t('CO₂ ohne Eintrag: keine Zeile', W.co2View(off) === null);
  const v = W.variantOf(r, r.inputs.invest, ['x']);
  t('CO₂: gemerkte Variante trägt „davon CO₂-Preis“ mit der Wahl', v.co2Price === r.money.co2.with_eur_year && W.variantOf(off, off.inputs.invest, ['x']).co2Price === null);
  t('CO₂: Vorschläge nennen ihren Teil', r.search.proposals.every(x => typeof x.co2_scenario_eur_year === 'number'));
  // die Summe über die Jahre enthält den Aufschlag: Vergleich je Jahr um genau co2_reference_eur höher als ohne (Wachstum 0)
  const yrs = r.money.years.filter(y => y.year > 0);
  t('CO₂: Jahre mit Aufschlag', yrs.some(y => y.co2_reference_eur > 0) && yrs[0].co2_reference_eur === 0 && yrs.every(y => y.co2_with_eur === 0));
  const way = r.steps.find(s => s.key === 'co2');
  t('CO₂: Rechenweg vor „bezahlt“, eine Zeile je Jahr mit Aufschlag', way && r.steps.indexOf(way) + 1 === r.steps.findIndex(s => s.key === 'paid')
    && way.values.lines.length === yrs.filter(y => y.co2_reference_eur > 0.005).length);
}

// ── v3.15.0 (wkf) — Hinweise mit einer Anzahl in der Mehrzahl, Werte je Energie, Zähler mit Namen ──
{
  const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];
  const cats = Object.fromEntries(LANGS.map(l => [l, JSON.parse(read(`public/locales/${l}.json`))]));
  // Jeder Satz werkstatt.code.* mit einer Zahl {n} ist eine Anzahl mit Mehrzahl (COUNTED_CODES) oder steht hier mit Grund
  const NOT_COUNTED = { feed_in_capped: 'kWh, keine Mehrzahl', power_meter_ambiguous: 'immer mindestens zwei Zähler' };
  const withN = Object.entries(cats.de.werkstatt.code).filter(([, v]) => typeof v === 'string' && v.includes('{n}')).map(([k]) => k);
  t('Mehrzahl: jeder Hinweis mit {n} ist gezählt oder begründet', withN.length >= 4 && withN.every(k => W.COUNTED_CODES.has(k) || k in NOT_COUNTED),
    withN.filter(k => !W.COUNTED_CODES.has(k) && !(k in NOT_COUNTED)).join(', '));
  const plural = [...W.COUNTED_CODES].flatMap(k => LANGS.filter(l => {
    const e = cats[l].werkstatt.codeCount?.[k];
    return !(e && typeof e.one === 'string' && typeof e.other === 'string' && e.one.includes('{count}') && e.other.includes('{count}') && e.one !== e.other
      && (!cats.de.werkstatt.code[k].includes('{carrier}') || (e.one.includes('{carrier}') && e.other.includes('{carrier}'))));
  }).map(l => `${l}:${k}`));
  t('Mehrzahl: werkstatt.codeCount.* mit one/other in sieben Sprachen, {count} und {carrier} wie das Original', plural.length === 0, plural.join(', '));
  // L-WKF1: der Bericht zählt dieselben Hinweise (WorkshopReportModel::COUNTED_CODES)
  const php = read('src/Services/WorkshopReportModel.php').match(/COUNTED_CODES = \[([^\]]*)\]/)?.[1] || '';
  t('Mehrzahl: Bericht und Seite zählen dieselben Hinweise', eq([...php.matchAll(/'([a-z_]+)'/g)].map(m => m[1]).sort(), [...W.COUNTED_CODES].sort()), php);
  t('Mehrzahl: Anzahl aus count oder months, nur für gezählte Codes', W.warningCount({ code: 'interpolated', months: 1 }) === 1 && W.warningCount({ code: 'heating_rod', count: 12, kwh: 300 }) === 12
    && W.warningCount({ code: 'model_filled', months: '3' }) === 3 && W.warningCount({ code: 'feed_in_capped', count: 500 }) === null
    && W.warningCount({ code: 'interpolated', months: 1.5 }) === null && W.warningCount({ code: 'interpolated' }) === null);
  // „1 Grad weniger“ je Energie: der Schlüssel der Energie kommt aus `detail.carrier` mit
  const { response: r } = fx('answer');
  const room = W.valueRows(r, W.initialState(), { all: true }).filter(v => v.key === 'room_effect_pct');
  const src = r.values.filter(v => v.key === 'room_effect_pct').map(v => v.detail?.carrier);
  t('Werte: „1 Grad weniger“ trägt seine Energie (detail.carrier)', room.length >= 1 && eq(room.map(v => v.carrier), src) && room.every(v => typeof v.carrier === 'string'), JSON.stringify(room.map(v => v.carrier)));
  t('Werte: Name mit Energie in sieben Sprachen', LANGS.every(l => /\{carrier\}/.test(cats[l].werkstatt.value.room_effect_pctOf || '')));
  // Zähler: nur Energien mit eigenem Zähler; die Einspeisung, wenn sie in „Heute“ mitrechnet
  const R0 = { carriers: [{ key: 'gas', utility: 'gas', meter_id: 'm_gas', name: 'Hauptzähler Gas' }, { key: 'strom', utility: 'strom', meter_id: 'm_strom', name: '' },
    { key: 'heat_pump_new', utility: 'strom', meter_id: null, name: null }, { key: 'pv_einspeisung', utility: 'pv_einspeisung', meter_id: null, name: null }],
    stages: { today: { by_carrier: [{ key: 'gas' }, { key: 'strom' }, { key: 'pv_einspeisung' }] } } };
  const ml = W.meterList(R0);
  t('Zähler: nur mit eigenem Zähler, ohne Namen nie die Kennung, Einspeisung aus „Heute“', eq(ml.meters.map(m => `${m.utility}:${m.name}`), ['gas:Hauptzähler Gas', 'strom:null']) && ml.feedIn === true
    && W.meterList({ ...R0, stages: { today: { by_carrier: [{ key: 'gas' }] } } }).feedIn === false, JSON.stringify(ml));
  // L-WKF2 — „Nicht mitgezählt“ mit dem Namen des Zählers (`uncounted[].name`), ohne Namen nur Energie und Grund, nie die Kennung
  const U0 = { uncounted: [{ key: 'strom', utility: 'strom', meter_id: 'm_strom_einlieger_ht', name: 'Einliegerwohnung HT', reason_code: 'other_household_meter' },
    { key: 'strom', utility: 'strom', meter_id: 'm_strom_garten', name: ' ', reason_code: 'other_household_meter' }, { key: 'pv_einspeisung', utility: 'pv_einspeisung', meter_id: null, name: null, reason_code: 'no_price' }] };
  t('Nicht mitgezählt: Name, sonst nichts, nie die Kennung', eq(W.uncountedList(U0), [{ utility: 'strom', name: 'Einliegerwohnung HT', reason: 'other_household_meter' },
    { utility: 'strom', name: null, reason: 'other_household_meter' }, { utility: 'pv_einspeisung', name: null, reason: 'no_price' }]), JSON.stringify(W.uncountedList(U0)));
  let uncNamed = 0;
  for (const name of FIX) {
    const r = fx(name).response;
    const m = W.meterList(r);
    t(`Zähler (${name}): jede Zeile mit Namen`, m.meters.every(x => x.name && x.name.trim() !== ''));
    const u = W.uncountedList(r);
    uncNamed += u.filter(x => x.name).length;
    t(`Nicht mitgezählt (${name}): der Name aus der Antwort, keine Kennung`, u.every((x, i) => x.name === (r.uncounted[i].name ?? null) && !JSON.stringify(x).includes(r.uncounted[i].meter_id ?? '\u0000')));
  }
  t('Nicht mitgezählt: Fixtures mit Namen (Gas-Haus, Einliegerwohnung)', uncNamed >= 1, String(uncNamed));
}

// ── v3.15.0 (K3b, Lektion 113) — die Anleitung nennt die neuen Teile so wie die App (eine Fassung je Name, DE und EN) ──
for (const [lang, doc] of [['de', 'docs/anleitungen/was-waere-wenn.md'], ['en', 'docs/en/anleitungen/was-waere-wenn.md']]) {
  const cat = JSON.parse(read(`public/locales/${lang}.json`));
  const get = (k) => k.split('.').reduce((o, p) => o?.[p], cat);
  const text = read(doc);
  const names = ['werkstatt.x.list.title', 'werkstatt.x.money.title', 'werkstatt.x.way3.title', 'werkstatt.sure.x.sdTitle', 'werkstatt.result.afterSaving', 'werkstatt.paid.nowCheaper',
    // v3.15.0 (co2w) — CO₂-Preis ab einem Jahr: Feld im Experten und die Einstellung dahinter
    'werkstatt.value.co2_scenario_eur_t', 'settings.field.co2_price_scenario_eur_t.label'];
  const missing = names.filter(k => !text.includes(`“${get(k)}”`) && !text.includes(`„${get(k)}“`));
  t(`Anleitung (${lang}) nennt die Teile wie die App`, missing.length === 0, missing.map(k => `${k}: ${get(k)}`).join('; '));
}

console.log(`\n  werkstatt-stages: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
