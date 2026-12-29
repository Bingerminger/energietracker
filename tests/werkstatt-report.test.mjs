// =====================================================================
// v3.15.0 (K5, E87) — Bericht der Werkstatt als PDF: dieselben Zahlen wie die Seite.
//
// Die Beträge, die die Seite aus gezeigten Beträgen bildet (Treppe, „Unser Monat“, Vorschläge, Durststrecke), schreibt der
// Bericht je Fixture der Stufen in tests/fixtures/workshop-report/figures.json (WorkshopReportTest hält die Datei
// aktuell). Hier rechnet sie lib/werkstatt.js nach, mit den Funktionen der Seite. Dazu der Körper des Berichts (derselbe wie
// die Suche, mit der Wahl) und der Anfang der Seite für die Pages-Demo.
// Aufruf: node tests/werkstatt-report.test.mjs
// =====================================================================
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const W = await import(new URL('../public/js/lib/werkstatt.js', import.meta.url).href);
const { demoFileName } = await import(new URL('../public/js/lib/demo-key.js', import.meta.url).href);
const read = (p) => readFileSync(resolve(ROOT, p), 'utf8');
const fx = (n) => JSON.parse(read(`tests/fixtures/scenario-stages/${n}.json`));
let pass = 0, fail = 0;
const t = (name, cond, detail = '') => { if (cond) { pass++; return; } fail++; console.log(`  ✗ ${name}${detail ? ` — ${detail}` : ''}`); };
const eq = (a, b) => JSON.stringify(a) === JSON.stringify(b);
/** wie die Seite zeigt: eur() = fmt.eur0 (kaufmännisch), Tabelle der Durststrecke eur(Math.round(y)) */
const shown = (v) => W.shownInt(v);
const halfUp = (v) => { const r = Math.round(v); return r === 0 ? 0 : r; };

const figures = JSON.parse(read('tests/fixtures/workshop-report/figures.json'));
const FIX = ['answer', 'answer-heat-pump', 'answer-tenant', 'answer-modern', 'answer-messy', 'answer-p14a', 'answer-p14a-lever',   // v3.15.0 (W4) mit § 14a
  'answer-co2', 'answer-co2-dearer', 'answer-co2-loan', 'answer-co2-pv'];   // v3.15.0 (co2w) mit CO₂-Preis ab 2028
t('Fixture des Berichts: jede Fixture der Stufen', eq(Object.keys(figures).sort(), [...FIX].sort()), Object.keys(figures).join(', '));

for (const name of FIX) {
  const { response: r } = fx(name);
  const page = {};
  for (const s of W.stairsView(r, { basis: r.inputs?.basis || 'saved' })) {
    page[`stairs.${s.key}.month`] = s.eur_month;
    if (s.less != null) page[`stairs.${s.key}.less`] = s.less;
    if (s.rate) page[`stairs.${s.key}.rate`] = s.rate;
  }
  const v = W.resultView(r);
  if (v.today != null) page['result.today'] = v.today;
  for (const k of ['after', 'during', 'less', 'rate', 'back']) if (typeof v[k] === 'number') page[`result.${k}`] = v[k];
  for (const k of ['net', 'own', 'plus']) if (typeof v[k] === 'number') page[`result.${k}`] = shown(v[k]);
  if (typeof v.during === 'number' && typeof v.ref === 'number') page['result.duringMinusRef'] = v.during - v.ref;
  if (W.savedRow(v) != null) page['result.saved'] = W.savedRow(v);   // K3b: nichts investiert, „Nach dem Sparen“
  const cm = W.co2MonthView(r);   // v3.15.0 (co2w, F7/F8): ohne Kredit der Monat ab dem Szenariojahr, mit Kredit der Unterschied
  if (cm && v.state !== 'loan' && cm.less !== 0) page['result.co2Less'] = cm.less;
  if (cm && v.state === 'loan') page['result.co2Delta'] = cm.delta;
  W.proposalsView(r.search).cards.forEach((c, i) => {
    page[`proposal.${i}.during`] = c.during; page[`proposal.${i}.rate`] = c.rate;
    page[`proposal.${i}.net`] = shown(c.net); page[`proposal.${i}.plus`] = shown(c.plus);
  });
  for (const p of W.dryPoints(r)) page[`dry.${p.x}`] = halfUp(p.y);

  const report = figures[name];
  // jeder Betrag des Berichts, den die Seite bildet, ist ihr Betrag (gleiche Rundung, gleiche Differenz gezeigter Beträge)
  const wrong = Object.entries(report).filter(([k, x]) => !(k in page) || page[k] !== x);
  t(`${name}: Beträge des Berichts = Beträge der Seite`, wrong.length === 0, wrong.map(([k, x]) => `${k}: Bericht ${x}, Seite ${page[k]}`).join('; '));
  // und der Bericht nennt jede Stufe, jeden Vorschlag, jedes Jahr der Durststrecke
  const need = Object.keys(page).filter(k => k.startsWith('stairs.') && k.endsWith('.month') || /^proposal\.\d+\.(during|net|plus)$/.test(k));
  const missing = need.filter(k => !(k in report));
  t(`${name}: jede Stufe und jeder Vorschlag im Bericht`, missing.length === 0, missing.join(', '));
  if (r.money && !r.money.reason_code && r.money.net_eur > 0) {
    const dry = Object.keys(page).filter(k => k.startsWith('dry.') && k !== 'dry.0').filter(k => !(k in report));
    t(`${name}: jedes Jahr der Durststrecke im Bericht`, dry.length === 0, dry.join(', '));
  }
}

// ── v3.15.0 (co2w, Lead F7 A) — der Satz oben mit CO₂-Preis, Seite = Bericht (WorkshopReportTest::testTheAnswerWithTheCo2ScenarioLikeThePage) ──
{
  const de = JSON.parse(read('public/locales/de.json'));
  const get = (k) => k.split('.').reduce((o, p) => o?.[p], de);
  const eur0 = (x) => `${Math.round(x).toLocaleString('de-DE')}\u00A0€`;
  const fill = (k, p) => get(k).replace(/\{(\w+)\}/g, (_, n) => (n === 'price' ? eur0(p.eurT) : n === 'year' || n === 'years' ? String(p[n]) : eur0(p[n])));
  const say = (r, years = 20) => (W.answerParts(r) || []).map(p => (p.paid ? get('werkstatt.result.paidNot').replace('{years}', years) : fill(p.key, p.params))).join(' ');
  const { response: r } = fx('answer-co2-dearer');
  const want = 'Für **34.898\u00A0€** Anschaffung zahlt ihr danach **8\u00A0€ mehr** im Monat, zu Preisen von heute. Ab 2028 mit dem CO₂-Preis (150\u00A0€/t): **18\u00A0€ weniger**. In 20 Jahren ist das Geld nicht wieder drin.';
  t('CO₂ (F7): Satz der Seite wie der Bericht, ohne „Das spart kein Geld.“', say(r) === want, say(r));
  t('CO₂ (F7): Schlüssel in der Reihenfolge der Seite', eq((W.answerParts(r) || []).map(p => p.key || 'paid'), ['werkstatt.result.dearerToday', 'werkstatt.result.co2Less', 'paid']));
  const plain = { ...r, money: { ...r.money } }; delete plain.money.co2;
  t('CO₂ (F7): ohne Szenario der Satz wie bisher', say(plain) === 'Für **34.898\u00A0€** Anschaffung zahlt ihr danach **8\u00A0€ mehr** im Monat. Das spart kein Geld.', say(plain));
  // teurer auch ab dem Szenariojahr: „Das spart kein Geld.“ bleibt; Eigenes Ersparen (own) mit Szenario: „zu Preisen von heute“
  const worse = { ...r, money: { ...r.money, co2: { ...r.money.co2, reference_eur_year: 12, with_eur_year: 0 } } };
  t('CO₂ (F7): ab dem Szenariojahr noch teurer → „mehr“ und „Das spart kein Geld.“', eq((W.answerParts(worse) || []).map(p => p.key || 'paid'), ['werkstatt.result.dearerToday', 'werkstatt.result.co2More', 'werkstatt.result.noSaving']));
  const own = fx('answer-co2').response;
  t('CO₂ (F7): gespart mit Szenario → „zu Preisen von heute“ und der Monat ab 2028', eq((W.answerParts(own) || []).map(p => p.key || 'paid'), ['werkstatt.result.ownToday', 'werkstatt.result.co2Less', 'paid']));
  t('CO₂ (F7): ohne Szenario unverändert (own)', eq((W.answerParts(fx('answer-heat-pump').response) || []).map(p => p.key || 'paid').filter(k => k.includes('Today') || k.includes('co2')), []));
  // Lead F8 A: mit Kredit der Unterschied, der in beiden Zeiten gilt; gleicher Aufschlag auf beiden Seiten: kein Zusatz
  // (WorkshopReportTest::testTheAnswerWithTheCo2ScenarioWithALoanAndWithoutADifference, dieselben Sätze)
  const upToPaid = (r) => (W.answerParts(r) || []).filter(p => !p.paid).map(p => fill(p.key, p.params)).join(' ');
  t('CO₂ (F8): Kredit (Gas-Haus, Wärmepumpe, 15 Jahre)', upToPaid(fx('answer-co2-loan').response) === '**5.000\u00A0€** vom Ersparten, der Rest als Kredit. Solange der Kredit läuft (15 Jahre), zahlt ihr **36\u00A0€ mehr** im Monat. '
    + 'Danach sind es **142\u00A0€ weniger**, zu Preisen von heute. Ab 2028 mit dem CO₂-Preis (150\u00A0€/t): jeden Monat **23\u00A0€ weniger** als zu Preisen von heute.', upToPaid(fx('answer-co2-loan').response));
  t('CO₂ (F8): gleicher Aufschlag auf beiden Seiten ohne Zusatz', upToPaid(fx('answer-co2-pv').response) === '**10.500\u00A0€** vom Ersparten. Dafür zahlt ihr **79\u00A0€ weniger** im Monat.'
    && W.co2MonthView(fx('answer-co2-pv').response) === null && W.co2View(fx('answer-co2-pv').response) !== null, upToPaid(fx('answer-co2-pv').response));
  // v3.15.1 (#144) — ein Kredit über den Verlauf hinaus: die Restschuld im selben Absatz, nach dem Satz zu „bezahlt“ (Bericht gleich,
  // WorkshopMoneyRulesTest); ohne Restschuld kein Satz
  const long = structuredClone(fx('answer-heat-pump').response); long.money.rest_debt_eur = 4321.4;
  const last = (r) => { const p = W.answerParts(r) || []; return p[p.length - 1]; };
  t('Restschuld: Satz nach „bezahlt“', last(long).key === 'werkstatt.result.restDebt' && (W.answerParts(long) || []).at(-2).paid === true
    && fill(last(long).key, last(long).params) === 'Nach 20 Jahren sind noch **4.321\u00A0€** vom Kredit offen, im Plus sind sie schon abgezogen.', JSON.stringify(last(long)));
  t('Restschuld: ohne sie kein Satz', last(fx('answer-heat-pump').response).paid === true);
  // Grenze „unter 1 €/Monat“ ungerundet: 0,60 € im Monat entfällt (gerundet stünde „1 €“ da), 1,00 € bleibt (Bericht gleich)
  const edge = (perMonth) => { const r = structuredClone(fx('answer-co2-loan').response); r.money.co2.with_eur_year = r.money.co2.reference_eur_year - perMonth * 12; return r; };
  t('CO₂ (F8): 0,60 € im Monat ohne Zusatz', W.co2MonthView(edge(0.6)) === null && !upToPaid(edge(0.6)).includes('CO₂'), upToPaid(edge(0.6)));
  t('CO₂ (F8): 1,00 € im Monat mit Zusatz „1 € weniger“', W.co2MonthView(edge(1))?.delta === 1 && upToPaid(edge(1)).endsWith('jeden Monat **1\u00A0€ weniger** als zu Preisen von heute.'), upToPaid(edge(1)));
}

// ── Körper des Berichts: die Suche mit der Wahl, dazu der Umfang ──────
{
  const st = W.initialState();
  const carriers = ['gas', 'strom'];
  const choice = { heating: 'stay', pv_kwp: 6, battery_kwh: 5 };
  const b = W.reportBody(st, carriers, choice, 'short');
  const { detail, ...rest } = b;
  t('Körper: derselbe wie die Suche mit der Wahl', eq(rest, W.stagesBody(st, { carriers, search: true, choice })));
  t('Körper: Umfang kurz', detail === 'short');
  t('Körper: unbekannter Umfang wird ausführlich', W.reportBody(st, carriers, choice, 'lang').detail === 'full');
  t('Umfang: ausführlich zuerst (Vorgabe, Konzept 10)', eq(W.REPORT_DETAILS, ['full', 'short']));
  const tenant = W.initialState({ tenant: true });
  t('Miete: nur ein Balkonkraftwerk wird gewählt', W.reportBody(tenant, [], choice, 'full').invest.heating === 'stay' && !W.reportBody(tenant, [], choice, 'full').invest.pv_kwp);
  t('Dateiname wie vom Server', W.reportFileName('2026-12-22', 'full') === 'energietracker-werkstatt-2026-12-22.pdf'
    && W.reportFileName('2026-12-22', 'short') === 'energietracker-werkstatt-2026-12-22-kurz.pdf');
}

// ── Pages-Demo: der Bericht nur für den Anfang der Seite ──────────────
{
  const carriers = ['gas', 'strom'];
  const s0 = W.initialState();
  t('Anfang: der Zustand beim Start', W.isStartState(s0, carriers));
  t('Anfang: andere Stufe zählt nicht', W.isStartState({ ...s0, stage: 3 }, carriers));
  t('Nicht der Anfang: anderer Winter', !W.isStartState({ ...s0, winter: 'cold' }, carriers));
  t('Nicht der Anfang: eigene Kombination', !W.isStartState({ ...s0, custom: { heating: 'stay', pv_kwp: 3 } }, carriers));
  t('Nicht der Anfang: anderer Vorschlag', !W.isStartState({ ...s0, pick: 'most' }, carriers));
  t('Nicht der Anfang: eigener Wert', !W.isStartState({ ...s0, entered: { pv_eur_per_kwp: 1200 } }, carriers));
  const start = fx('answer').response;
  const bodies = W.demoReportBodies(carriers, start);
  const c0 = W.currentChoice(s0, start.search);
  t('Demo: ein Bericht je Umfang der Demo', eq(bodies.map(x => x.detail), W.DEMO_REPORT_DETAILS) && W.DEMO_REPORT_DETAILS.includes('full'));
  // die Seite bietet in der Demo nur Umfänge mit fertiger Datei an; eine gemerkte andere Wahl fällt auf den ersten zurück
  t('Demo: angebotene Umfänge = Dateien der Demo', eq(W.reportDetails(true), W.REPORT_DETAILS.filter(k => W.DEMO_REPORT_DETAILS.includes(k))) && eq(W.reportDetails(false), W.REPORT_DETAILS));
  t('Demo: gemerkte Wahl ohne Datei → ausführlich', W.reportDetailFor('nichts', true) === 'full' && W.reportDetailFor('short', false) === 'short'
    && W.REPORT_DETAILS.every(k => W.reportDetails(true).includes(W.reportDetailFor(k, true))));
  // Weg B (nur ausführlich in der Demo): keine Wahl, „Kurz“ fällt auf „ausführlich“ zurück, ohne Demo bleibt alles
  t('Demo nur ausführlich: ein Umfang, Kurz → ausführlich', eq(W.reportDetails(true, ['full']), ['full'])
    && W.reportDetailFor('short', true, ['full']) === 'full' && eq(W.reportDetails(false, ['full']), W.REPORT_DETAILS));
  t('Demo: mit dem Vorschlag des Starts, wie die Seite ihn wählt', eq(bodies[0], W.reportBody(s0, carriers, c0, 'full')) && c0 != null);
  t('Demo: Datei je Umfang', demoFileName(`${W.REPORT_PATH}?detail=full`) === 'api/forecast/scenario/stages/report-detail-full.pdf'
    && demoFileName(`${W.REPORT_PATH}?detail=short`) === 'api/forecast/scenario/stages/report-detail-short.pdf');

  // v3.15.1 (#146) — Wohnen am Anfang: ohne eigene Wahl die Einstellung „Ich wohne“; Start und fertiger Bericht eines Miethaushalts
  const at = (chosen, set) => W.startTenant?.(chosen, set);
  t('Wohnen: ohne eigene Wahl gilt die Einstellung', at(null, { wohnverhaeltnis: 'miete' }) === true && at(null, { wohnverhaeltnis: 'eigentum' }) === false && at(null, {}) === false && at(undefined, null) === false);
  t('Wohnen: die eigene Wahl auf dem Gerät geht vor', at('0', { wohnverhaeltnis: 'miete' }) === false && at('1', { wohnverhaeltnis: 'eigentum' }) === true);
  const rent = W.initialState({ tenant: true });
  t('Anfang zur Miete: der Start des Haushalts, nicht „Eigenheim“', W.isStartState(rent, carriers, { tenant: true }) && !W.isStartState(s0, carriers, { tenant: true })
    && !W.isStartState(rent, carriers) && W.isStartState({ ...rent, stage: 3 }, carriers, { tenant: true }));
  const rentStart = fx('answer-tenant').response;
  const rentBodies = W.demoReportBodies(['strom'], rentStart, { tenant: true });
  const plug = W.currentChoice(rent, rentStart.search);
  t('Demo zur Miete: der Bericht mit dem Balkonkraftwerk des Starts', plug?.plug === true && rentBodies.length === W.DEMO_REPORT_DETAILS.length
    && eq(rentBodies[0], W.reportBody(rent, ['strom'], plug, 'full')) && rentBodies[0].search.tenant === true && rentBodies[0].invest.plug_kwp === W.PLUG_KWP, JSON.stringify(rentBodies[0]));
}

// ── Knopf auf jeder Stufe (views/werkstatt.js) ───────────────────────
{
  const src = read('public/js/views/werkstatt.js');
  t('Knopf: in Stufe 1, Stufe 2 und im Ergebnis von Stufe 3', (src.match(/\$\{reportHtml\(\)\}/g) || []).length === 3);
  t('Knopf: kein versteckter Platzhalter mehr', !/data-role="wk-pdf"/.test(src));
  // v3.15.1 (#146) — verglichen wird mit dem Start des Haushalts (Einstellung „Ich wohne“), nicht mit der Wahl auf der Seite
  t('Knopf: Demo nur am Anfang, sonst ein Satz', /isStartState\(st, carriers, \{ tenant: W\.startTenant\(null, settings\) \}\)/.test(src) && /werkstatt\.report\.demoOnly/.test(src));
  const build = read('tools/build-demo.mjs');
  t('Demo: der Bau nimmt den Start des Haushalts für Wege und Bericht', build.includes('const tenant = startTenant(null, settingsNow);')
    && /demoWalk\([\s\S]*?\{ example: persona === 'showcase', tenant \}\)/.test(build) && /demoReportBodies\([^;]*, \{ tenant \}\)/.test(build));
  // v3.15.1 (#144) — der Rechenweg von Stufe 3 nennt Ersatz, Preisentwicklung und Restschuld wie der Bericht (WorkshopReportModel::paidMore)
  t('Rechenweg: Ersatz, Preisentwicklung und Restschuld stehen hinter „bezahlt“', /\+ paidMore\(v\);/.test(src)
    && ['paidReplace', 'paidGrowth'].every(k => src.includes(`t('werkstatt.report.way.money.${k}', { list: `)) && src.includes("rich('werkstatt.result.restDebt', { years: v.horizon_years"));
  t('Rechenweg: Leerzeichen zwischen Prozent und Betrag', src.includes('%: ${m(g.saving_eur_year)}'));
}

console.log(`\n  werkstatt-report: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
