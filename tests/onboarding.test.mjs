// =====================================================================
// v3.14.0 (Onboarding O3) — Erste Schritte und Orientierung.
//
//   node tests/onboarding.test.mjs
//
// Teil A ohne DOM: die Regeln der Liste (lib/onboarding-steps.js) je Anwendungsfall
//   U1 Haus mit Strom, Wasser, Pellets · U3 Mieterin · U5 Wärmepumpe + PV · U8 Home Assistant,
//   Stufen („Du bist hier“, „Bereit für mehr?“), „kann noch nicht beginnen“, Rollen.
// Teil B mit JSDOM und erfundenen Antworten (Form wie der Server): Liste (Hauszustand: household-state.test),
//   Banner, Dialoge „Neu anfangen“, „Beispielhaushalt verlassen“, „Zähler samt Daten löschen“,
//   die leere Seite der Zählerstände, Rollen.
// Teil C (echter Server, echte App) steht in tests/onboarding-scenario.test.mjs.
// =====================================================================
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const JS = (p) => pathToFileURL(join(ROOT, 'public/js', p)).href;

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
};
const sleep = (ms) => new Promise(r => setTimeout(r, ms));
// v3.14.0 (O7) — eine Ausnahme mitten im Ablauf (etwa ein fehlender Knopf) zählt als Rot mit Ergebniszeile, wie in setup-wizard
process.on('uncaughtException', (e) => {
  t('Ablauf ohne Ausnahme', false, String(e?.stack || e).split('\n').slice(0, 2).join(' | '));
  console.log(`\nonboarding: ${pass} bestanden, ${fail} fehlgeschlagen`);
  process.exit(1);
});
process.on('unhandledRejection', (e) => { console.log('  (unbehandelt)', e?.message || e); });

// ── Teil A: Regeln ───────────────────────────────────────────────────
const S = await import(JS('lib/onboarding-steps.js'));
const U = [
  { key: 'gas', label: 'Gas', reading_kind: 'cumulative', has_contracts: true, accounting_kind: 'consumption', has_advance_payment_contracts: true },
  { key: 'strom', label: 'Strom', reading_kind: 'cumulative', has_contracts: true, accounting_kind: 'consumption', has_advance_payment_contracts: true },
  { key: 'wasser', label: 'Wasser', reading_kind: 'cumulative', has_contracts: true, accounting_kind: 'consumption', has_advance_payment_contracts: false },
  { key: 'fernwaerme', label: 'Fernwärme', reading_kind: 'cumulative', has_contracts: true, accounting_kind: 'consumption', has_advance_payment_contracts: true },
  { key: 'heizoel', label: 'Heizöl', reading_kind: 'delivery', has_contracts: true, accounting_kind: 'consumption', has_advance_payment_contracts: false },
  { key: 'pellets', label: 'Holzpellets', reading_kind: 'delivery', has_contracts: true, accounting_kind: 'consumption', has_advance_payment_contracts: false },
  { key: 'pv_einspeisung', label: 'PV-Einspeisung', reading_kind: 'cumulative', has_contracts: true, accounting_kind: 'feed_in', has_advance_payment_contracts: false },
  { key: 'pv_erzeugung', label: 'PV-Erzeugung', reading_kind: 'cumulative', has_contracts: false, accounting_kind: 'generation', has_advance_payment_contracts: false },
  { key: 'waerme', label: 'Heizwärme', reading_kind: 'cumulative', has_contracts: false, accounting_kind: 'consumption', has_advance_payment_contracts: false },
];
const facts = (o = {}) => ({ utilities: U, active: o.active || ['strom'], meters: o.meters || {}, readings: o.readings || {}, deliveries: o.deliveries || {},
  contracts: o.contracts || {}, settings: o.settings || {}, locationDefault: o.locationDefault ?? false, reminders: o.reminders ?? 0,
  tenancies: o.tenancies ?? 0, intervals: o.intervals ?? 0, inbox: o.inbox ?? 0, ha: o.ha ?? null });
// v3.14.0 (Tor) — erster Tag (U1): je Art ein Stand von heute, die Lieferung, die Verträge (erfundene Tage, fest)
const day1 = (o = {}) => ({ ...facts({ active: ['strom', 'wasser', 'pellets'], meters: { strom: [{ id: 's1' }], wasser: [{ id: 'w1' }], pellets: [{ id: 'p1' }] },
  readings: { s1: { count: 1, last: '2026-12-03' }, w1: { count: 1, last: '2026-12-03' } }, deliveries: { pellets: 1 },
  contracts: { strom: { count: 1 }, wasser: { count: 1 } }, settings: o.settings || {} }), today: 'today' in o ? o.today : '2026-12-03' });
const item = (res, id, utility = null) => res.items.find(i => i.id === id && (utility === null || i.utility === utility));
const ids = (res, group) => res.items.filter(i => i.group === group).map(i => i.utility ? `${i.id}:${i.utility}` : i.id).join(',');

console.log('Teil A — Regeln der Liste');
// v3.14.0 (O6, E3) — umbenannt (bis dahin „leere Liste heißt alle“): der Server liefert die Liste aufgelöst, leer heißt
// „keine Art gewählt“ (leer angefangen); nur ohne Liste alle
t('aktive Arten: wie geliefert in der Reihenfolge der Arten, leer = keine, ohne Liste alle (wie state.js)', S.activeKeys({ active_utilities: [] }, U).length === 0
  && S.activeKeys({}, U).length === 9 && S.activeKeys({ active_utilities: ['wasser', 'strom', 'xyz'] }, U).join() === 'strom,wasser');

// v3.14.0 (O6, D22) — die Grundlagen zählt der Server für den Zustand des Hauses nach denselben Regeln
// (HouseholdService::basicsFrom); dieselben Fälle wie tests/unit/Services/HouseholdStateTest.php
{
  const fx = JSON.parse(readFileSync(resolve(ROOT, 'tests/fixtures/onboarding-basics.json'), 'utf8'));
  const bad = fx.cases.filter(c => {
    const b = S.deriveSteps({ utilities: fx.utilities, ...c }, { level: 'beginner' }).basics;
    return b.done !== c.expect.done || b.total !== c.expect.total || b.complete !== c.expect.complete;
  }).map(c => c.name);
  t(`Grundlagen wie der Server: ${fx.cases.length} Fälle (tests/fixtures/onboarding-basics.json)`, fx.cases.length >= 8 && bad.length === 0, bad.join(' | '));
  // v3.15.0 (#117) — Fälle mit `secondReading: open`: Der Punkt bleibt in der Liste offen (erinnert), auch wenn er zählt;
  // `settled` genau dann, wenn die Grundlagen damit fertig sind
  const open2 = fx.cases.filter(c => c.secondReading === 'open');
  const off2 = open2.filter(c => {
    const r = S.deriveSteps({ utilities: fx.utilities, ...c }, { level: 'beginner' });
    const sec = r.items.find(i => i.id === 'secondReading');
    return !['open', 'next'].includes(sec?.status) || (sec?.settled === true) !== c.expect.complete;
  }).map(c => c.name);
  t(`Zweiter Stand fällig: offen in der Liste, zählt nur mit den übrigen Grundlagen (${open2.length} Fälle)`, open2.length >= 6 && off2.length === 0, off2.join(' | '));
  // v3.14.0 (Merge O6+O6b) — „wieder in Betrieb“: die Liste (Verwalter) urteilt wie der Zustand des Hauses (HouseholdService::state)
  const marked = fx.cases.filter(c => 'restored' in c);
  const off = marked.filter(c => S.deriveSteps({ utilities: fx.utilities, ...c }, { level: 'beginner', role: 'admin' }).restore.active !== c.restored).map(c => c.name);
  t(`Wieder in Betrieb wie der Server: ${marked.length} Fälle mit Merker`, marked.length >= 6 && off.length === 0, off.join(' | '));
  // v3.14.0 (Tor) — „Verbindungen prüfen“ nennt nur Verbindungen mit eigener Seite unter „Verbindungen“ (der Wetter-Ort
  // allein löst keinen Punkt aus); dieselben nennt der Server in `household_state.connections` (HouseholdStateTest)
  const conn = fx.cases.filter(c => 'restoreConnections' in c);
  const wrong = conn.filter(c => {
    const f = { utilities: fx.utilities, ...c };
    const it = S.deriveSteps(f, { level: 'beginner', role: 'admin' }).items.find(i => i.id === 'restoreConnections');
    return S.connectionsSetUp(f).join() !== c.restoreConnections.join()
      || (c.restoreConnections.length ? it?.params?.list?.join() !== c.restoreConnections.join() : !!it);
  }).map(c => `${c.name}: ${S.connectionsSetUp({ utilities: fx.utilities, ...c }).join()}`);
  t(`„Verbindungen prüfen“ wie der Server: ${conn.length} Fälle, der Wetter-Ort allein ohne Punkt`, conn.length >= 3
    && conn.some(c => !c.restoreConnections.length) && wrong.length === 0, wrong.join(' | '));
}

// v3.14.0 (Tor) — „wartet“: ab dem ersten Tag (ein Stand je Art, Ablesung noch nicht fällig) fehlt für den zweiten Stand nur noch
// Zeit; er zählt für „fertig“, und „Zu tun“ erinnert an die nächste Ablesung (dieselbe Regel wie „Ablesung fällig“)
{
  const r1 = S.deriveSteps(day1(), { level: 'beginner' });
  const sec = item(r1, 'secondReading');
  t('Erster Tag: „Zweiter Stand“ wartet, die Grundlagen stehen (7 von 7), kein Punkt der Grundlagen „als Nächstes“', sec?.status === 'waiting'
    && r1.basics.complete && r1.basics.done === 7 && !r1.items.some(i => i.group === 'basics' && i.status === 'next'), JSON.stringify(r1.basics));
  t('… die Gruppe Grundlagen zählt ihn mit (7 von 7)', r1.groups.find(g => g.id === 'basics')?.done === 7);
  // „Ablesung fällig“ steht unter „Zu tun“, sobald mehr Tage vergangen sind als „Warnung nach“ (AgendaServiceTest: + 46)
  t('… „Zu tun“ erinnert ab Tag + 46 (Vorgabe 45) bzw. + eingestellte Tage + 1', sec?.params.remindOn === '2027-01-18'
    && item(S.deriveSteps(day1({ settings: { alert_days_since_reading: 10 } }), { level: 'beginner' }), 'secondReading')?.params.remindOn === '2026-12-14');
  t('readingDueOn: mindestens ein Tag, ein ungültiger Tag ergibt keinen', S.readingDueOn('2026-12-31', { alert_days_since_reading: 0 }) === '2027-01-02'
    && S.readingDueOn('x') === null);
  // v3.14.0 (Tor) — er wartet bis zu dem Tag, an dem „Zu tun“ „Ablesung fällig“ meldet, nicht nur am ersten Tag
  const r2 = S.deriveSteps(day1({ today: '2026-12-04' }), { level: 'beginner' });
  t('Am Tag danach: „Zweiter Stand“ wartet weiter, die Grundlagen bleiben fertig, der Tag der Erinnerung bleibt (vom Stand an gezählt)',
    item(r2, 'secondReading')?.status === 'waiting' && r2.basics.complete && item(r2, 'secondReading')?.params.remindOn === '2027-01-18',
    JSON.stringify(item(r2, 'secondReading')));
  const r45 = S.deriveSteps(day1({ today: '2027-01-17' }), { level: 'beginner' });
  const r46 = S.deriveSteps(day1({ today: '2027-01-18' }), { level: 'beginner' });
  // v3.15.0 (#117, E74 F5) — ab Tag 46 wieder als Nächstes (die Liste erinnert), die Grundlagen bleiben aber fertig
  // (eingerichtet bleibt eingerichtet; bis v3.14 6 von 7 und der Kopf-Hinweis „Einrichtung 6 von 7“)
  t('45 Tage danach wartet er noch, ab dem Tag der Meldung in „Zu tun“ (46) ist er wieder als Nächstes und zählt (7 von 7)', item(r45, 'secondReading')?.status === 'waiting'
    && r45.basics.complete && item(r46, 'secondReading')?.status === 'next' && item(r46, 'secondReading')?.settled === true
    && r46.basics.complete && r46.basics.done === 7 && r46.groups.find(g => g.id === 'basics')?.done === 7, JSON.stringify(r46.basics));
  // … nur, wenn die übrigen Grundlagen stehen: ohne Vertrag zählt der fällige zweite Stand nicht
  const r46n = S.deriveSteps({ ...day1({ today: '2027-01-18' }), contracts: { strom: { count: 1 }, wasser: { count: 0 } } }, { level: 'beginner' });
  t('… ohne Vertrag für Wasser zählt der fällige zweite Stand nicht (5 von 7)', !item(r46n, 'secondReading')?.settled
    && r46n.basics.done === 5 && !r46n.basics.complete, JSON.stringify(r46n.basics));
  // zwei Zähler, je ein Stand: die Liste nennt den Tag, an dem der erste von beiden fällig wird
  const two = S.deriveSteps({ ...facts({ active: ['strom'], meters: { strom: [{ id: 's1' }, { id: 's2' }] },
    readings: { s1: { count: 1, last: '2026-12-03' }, s2: { count: 1, last: '2026-11-20' } }, contracts: { strom: { count: 1 } } }), today: '2026-12-03' },
    { level: 'beginner' });
  t('… mit zwei Zählern: der früheste Tag, an dem „Zu tun“ erinnert', item(two, 'secondReading')?.status === 'waiting'
    && item(two, 'secondReading')?.params.remindOn === '2027-01-05', JSON.stringify(item(two, 'secondReading')?.params));
  t('Ohne Tag (älterer Aufrufer): nichts wartet', item(S.deriveSteps(day1({ today: null }), { level: 'beginner' }), 'secondReading')?.status === 'next');
  // v3.14.0 — ein einziger Stand in der Zukunft (Sicherung wie gesichert): wartet bis Stand + 46, der Tag, an dem „Zu tun“ die
  // Ablesung meldet (AgendaService::readingDue, HouseholdStateTest::testAFutureReadingWaitsLikeToDo); bewusst so, beide gleich
  {
    const fx = JSON.parse(readFileSync(resolve(ROOT, 'tests/fixtures/onboarding-basics.json'), 'utf8'));
    const c = fx.cases.find(x => x.today && x.readings?.s1?.last > x.today);
    const sec = c ? item(S.deriveSteps({ utilities: fx.utilities, ...c }, { level: 'beginner' }), 'secondReading') : null;
    t('Stand in der Zukunft: „Zweiter Stand“ wartet bis Stand + 46 (wie „Zu tun“)', sec?.status === 'waiting' && sec.params.remindOn === '2027-02-04'
      && S.readingDueOn('2026-12-20') === '2027-02-04', JSON.stringify(sec?.params));
  }
}

// v3.14.0 (Tor) — Tanks: Hat ein Tank mit Lieferung noch keine Verbrauchsrate (Start heute, die letzte Lieferung davor), wartet
// „Tank und erste Lieferung“ auf den nächsten Peilstand, frühestens 14 Tage nach dem Start (DeliveryConsumptionService
// MIN_CALIBRATION_DAYS), und zählt dabei wie geschafft. Mit dem Bestand an einem früheren Tag gibt es die Rate gleich.
{
  const tank = (tanks, o = {}) => ({ ...facts({ active: ['pellets'], meters: { pellets: o.meters || [{ id: 'p1' }] }, deliveries: { pellets: o.deliveries ?? 1 } }),
    today: '2026-12-04', ...(tanks === undefined ? {} : { tanks }) });
  const none = S.deriveSteps(tank({ p1: { rate: false, start: '2026-12-04' } }), { level: 'beginner' });
  const d = item(none, 'delivery', 'pellets');
  t('Tank mit Lieferung, ohne Rate: „Tank und erste Lieferung“ wartet bis zum nächsten Peilstand (ab Start + 14 Tage), zählt wie geschafft',
    d?.status === 'waiting' && d.params.stage === 'delivery' && d.params.from === '2026-12-18' && d.params.days === 14 && none.basics.complete
    && none.basics.done === none.basics.total, JSON.stringify({ d, b: none.basics }));
  t('… mit Rate (etwa mit dem Bestand an einem früheren Tag): geschafft', item(S.deriveSteps(tank({ p1: { rate: true, start: '2026-10-05' } }), { level: 'beginner' }), 'delivery', 'pellets')?.status === 'done');
  t('… zwei Tanks, einer mit Rate: geschafft; beide ohne: wartet ab dem frühesten Start + 14', item(S.deriveSteps(tank({ p1: { rate: false, start: '2026-12-04' }, p2: { rate: true, start: '2026-01-01' } },
    { meters: [{ id: 'p1' }, { id: 'p2' }] }), { level: 'beginner' }), 'delivery', 'pellets')?.status === 'done'
    && item(S.deriveSteps(tank({ p1: { rate: false, start: '2026-12-04' }, p2: { rate: false, start: '2026-12-01' } }, { meters: [{ id: 'p1' }, { id: 'p2' }] }),
      { level: 'beginner' }), 'delivery', 'pellets')?.params.from === '2026-12-15');
  t('… ohne Lieferung: offen wie bisher; ohne Angabe zur Rate (älterer Server, nur Kopf-Hinweis): geschafft wie bisher',
    item(S.deriveSteps(tank({ p1: { rate: false, start: '2026-12-04' } }, { deliveries: 0 }), { level: 'beginner' }), 'delivery', 'pellets')?.status === 'next'
    && item(S.deriveSteps(tank(undefined), { level: 'beginner' }), 'delivery', 'pellets')?.status === 'done');
  const fx = JSON.parse(readFileSync(resolve(ROOT, 'tests/fixtures/onboarding-basics.json'), 'utf8'));
  const shared = fx.cases.find(c => c.tanks);
  t('gemeinsamer Fall (Server zählt dieselbe Zahl): der Tank ohne Rate wartet in der Liste', !!shared
    && item(S.deriveSteps({ utilities: fx.utilities, ...shared }, { level: 'beginner' }), 'delivery', 'pellets')?.status === 'waiting');
  // v3.14.0 — Start des Tanks wie der Server (DeliveryConsumptionService::deliveryMeterStartDate): das Gerät in Betrieb, sonst
  // der Tag des Anlegens; davor liegende Lieferungen nennt das Formular „Neue Lieferung“ (im Anfangsbestand)
  {
    const T = await import(JS('lib/tank.js'));
    const php = readFileSync(resolve(ROOT, 'src/Services/DeliveryConsumptionService.php'), 'utf8');
    t('Start des Tanks wie der Server: Gerät in Betrieb, ein ausgebautes zählt nicht, sonst der Tag des Anlegens',
      T.tankStartDate({ devices: [{ installed_on: '2026-10-05' }] }) === '2026-10-05'
      && T.tankStartDate({ devices: [{ installed_on: '2025-01-01', removed_on: '2026-01-01' }, { installed_on: '2026-01-02' }] }) === '2026-01-02'
      && T.tankStartDate({ devices: [], created_at: '2026-12-01' }) === '2026-12-01' && T.tankStartDate({}) === null
      && php.includes("if (empty($dev['removed_on']) && !empty($dev['installed_on'])) {") && php.includes("return (string)($meter['created_at'] ?? date('Y-m-d'));"));
  }
  t('TANK_RATE_DAYS wie MIN_CALIBRATION_DAYS (14)', S.TANK_RATE_DAYS === 14
    && /MIN_CALIBRATION_DAYS = 14;/.test(readFileSync(resolve(ROOT, 'src/Services/DeliveryConsumptionService.php'), 'utf8')));
}

// v3.14.0 — Balkonkraftwerk (Erzeugungszähler mit Haken `plug_in`, kein Einspeisezähler): „Eigenverbrauch annehmen“ unter
// Erfahren, empfohlen (für Einsteiger in der eigenen Gruppe), nur Verwalter, geschafft mit einem Anteil; zählt nicht zu den
// Grundlagen. Dieselbe Bedingung wie PvSummaryService. Das Messkonzept ist dann allein nicht empfohlen.
{
  const balcony = (o = {}) => facts({ active: ['strom', 'pv_erzeugung'],
    meters: o.meters || { strom: [{ id: 's1' }], pv_erzeugung: [{ id: 'g1', plug_in: true }] },
    readings: { s1: { count: 2 }, g1: { count: 2 } }, contracts: { strom: { count: 1 } }, settings: o.settings || {} });
  const beg = S.deriveSteps(balcony(), { level: 'beginner' });
  const sc = item(beg, 'selfConsumption');
  t('Balkonkraftwerk: „Eigenverbrauch annehmen“ offen, empfohlen, gehört zu Erfahren, für Einsteiger in den Grundlagen gezeigt, Sprung zum Feld',
    sc?.group === 'advanced' && sc.recommended === true && sc.shownIn === 'basics' && ['open', 'next'].includes(sc.status)
    && sc.href === '#/household/utilities?field=pv_assumed_self_consumption_pct', JSON.stringify(sc));
  t('… zählt nicht zu den Grundlagen (5 von 5 wie ohne den Punkt)', beg.basics.done === 5 && beg.basics.total === 5 && beg.basics.complete, JSON.stringify(beg.basics));
  t('… mit einem Anteil geschafft (auch 0 %), leer bleibt offen', item(S.deriveSteps(balcony({ settings: { pv_assumed_self_consumption_pct: 70 } }), { level: 'advanced' }), 'selfConsumption')?.status === 'done'
    && item(S.deriveSteps(balcony({ settings: { pv_assumed_self_consumption_pct: 0 } }), { level: 'advanced' }), 'selfConsumption')?.status === 'done'
    && item(S.deriveSteps(balcony({ settings: { pv_assumed_self_consumption_pct: null } }), { level: 'advanced' }), 'selfConsumption')?.status !== 'done');
  t('… nur Verwalter (die Einstellung des Haushalts)', !item(S.deriveSteps(balcony(), { level: 'beginner', role: 'member' }), 'selfConsumption'));
  t('… kein Punkt ohne Haken oder mit Einspeisezähler (dann rechnet die App gemessen)',
    !item(S.deriveSteps(balcony({ meters: { strom: [{ id: 's1' }], pv_erzeugung: [{ id: 'g1' }] } }), { level: 'expert' }), 'selfConsumption')
    && !item(S.deriveSteps(balcony({ meters: { strom: [{ id: 's1' }], pv_erzeugung: [{ id: 'g1', plug_in: true }], pv_einspeisung: [{ id: 'e1' }] } }), { level: 'expert' }), 'selfConsumption')
    && S.plugInAssumed({ pv_erzeugung: [{ id: 'g1', plug_in: true }] }) && !S.plugInAssumed({ pv_erzeugung: [{ id: 'g1', plug_in: true }], pv_einspeisung: [{ id: 'e1' }] }));
  t('… Messkonzept allein nicht empfohlen (optional); mit Speicher am Zähler oder ohne Haken empfohlen',
    item(S.deriveSteps(balcony(), { level: 'expert' }), 'concept')?.status === 'optional' && !item(S.deriveSteps(balcony(), { level: 'expert' }), 'concept')?.recommended
    && item(S.deriveSteps(balcony({ meters: { strom: [{ id: 's1' }], pv_erzeugung: [{ id: 'g1', plug_in: true }, { id: 'b1', role: 'battery_charge' }] } }), { level: 'expert' }), 'concept')?.recommended === true
    && item(S.deriveSteps(balcony({ meters: { strom: [{ id: 's1' }], pv_erzeugung: [{ id: 'g1' }] } }), { level: 'expert' }), 'concept')?.recommended === true);
  // v3.15.0 (F1052, #100, L5) — danach „Anschaffungspreis eintragen“: dieselbe Bedingung, empfohlen, Verwaltung, erledigt mit
  // einem Preis (> 0) an einem Balkonkraftwerk; der Link öffnet den Zählerdialog des Geräts ohne Preis
  const inv = item(beg, 'investment');
  const ids = beg.items.map(i => i.id);
  t('Balkonkraftwerk: „Anschaffungspreis eintragen“ direkt nach „Eigenverbrauch annehmen“, empfohlen, offen, Sprung in den Zählerdialog',
    inv?.group === 'advanced' && inv.recommended === true && inv.admin === true && ['open', 'next'].includes(inv.status)
    && ids.indexOf('investment') === ids.indexOf('selfConsumption') + 1
    && inv.href === '#/household/meters?art=pv_erzeugung&edit=g1', JSON.stringify(inv));
  const two = { strom: [{ id: 's1' }], pv_erzeugung: [{ id: 'g1', plug_in: true, investment_eur: 480 }, { id: 'g2', plug_in: true }] };
  t('… mit Preis erledigt; der Link nennt das Gerät ohne Preis; 0 € zählt nicht; nur Verwalter; ohne Haken oder mit Einspeisung kein Punkt',
    item(S.deriveSteps(balcony({ meters: { strom: [{ id: 's1' }], pv_erzeugung: [{ id: 'g1', plug_in: true, investment_eur: 480 }] } }), { level: 'advanced' }), 'investment')?.status === 'done'
    && item(S.deriveSteps(balcony({ meters: two }), { level: 'advanced' }), 'investment')?.href === '#/household/meters?art=pv_erzeugung&edit=g2'
    && item(S.deriveSteps(balcony({ meters: { strom: [{ id: 's1' }], pv_erzeugung: [{ id: 'g1', plug_in: true, investment_eur: 0 }] } }), { level: 'advanced' }), 'investment')?.status !== 'done'
    && !item(S.deriveSteps(balcony(), { level: 'beginner', role: 'member' }), 'investment')
    && !item(S.deriveSteps(balcony({ meters: { strom: [{ id: 's1' }], pv_erzeugung: [{ id: 'g1' }] } }), { level: 'expert' }), 'investment')
    && !item(S.deriveSteps(balcony({ meters: { strom: [{ id: 's1' }], pv_erzeugung: [{ id: 'g1', plug_in: true }], pv_einspeisung: [{ id: 'e1' }] } }), { level: 'expert' }), 'investment'));
  t('… zählt nicht zu den Grundlagen', beg.basics.total === 5);
  const fx = JSON.parse(readFileSync(resolve(ROOT, 'tests/fixtures/onboarding-basics.json'), 'utf8'));
  const shared = fx.cases.find(c => (c.meters?.pv_erzeugung || []).some(m => m.plug_in));
  t('gemeinsamer Fall (Server zählt dieselbe Zahl): Balkonkraftwerk mit offenem Punkt, Grundlagen fertig', !!shared
    && item(S.deriveSteps({ utilities: fx.utilities, ...shared }, { level: 'beginner' }), 'selfConsumption')?.status !== 'done' && shared.expect.complete === true);
}

// v3.14.0 (O2+O3) — „Leer anfangen“: keine Fragen, keine Zähler, die Arten auf der Vorgabe (Gas, Strom, Wasser).
// Der erste Punkt führt zur Wahl der Arten (Haushalt → Verbrauchsarten) und sagt das; mit einem Zähler zum nächsten Zähler.
{
  // v3.14.0 (O6) — umbenannt (bis dahin „Leer anfangen …“): zur Wahl führt die Vorgabe nur, solange sie niemand gewählt
  // hat (`default_keys`); „Leer anfangen“ selbst speichert seitdem keine Art (Test darunter)
  const empty = S.deriveSteps(facts({ active: ['gas', 'strom', 'wasser'], settings: { default_keys: ['active_utilities'] } }), { level: 'beginner' });
  const h = item(empty, 'household');
  t('Nur die Vorgabe, nie gewählt, ohne Zähler: „Verbrauchsarten und Zähler“ als Nächstes, zur Wahl der Arten', h.status === 'next' && h.href === '#/household/utilities'
    && h.params.stage === 'choose' && h.params.missing.join() === 'gas,strom,wasser', JSON.stringify(h));
  const none = S.deriveSteps(facts({ active: [] }), { level: 'beginner' });
  t('Leer anfangen (E3): keine Art eingeschaltet → ein Punkt, zur Wahl der Arten, als Nächstes', none.items.filter(i => i.group === 'basics').length === 1
    && item(none, 'household').status === 'next' && item(none, 'household').params.stage === 'choose' && none.basics.total === 1, ids(none, 'basics'));
  const chosenNoMeter = S.deriveSteps(facts({ active: ['gas'] }), { level: 'beginner' });
  t('… eine gewählte Art ohne Zähler führt zum Zähler, nicht zur Wahl', item(chosenNoMeter, 'household').params.stage === 'meters'
    && item(chosenNoMeter, 'household').href === '#/household/meters?art=gas');
  t('… der Hauptknopf der Übersicht zeigt dorthin', empty.next?.id === 'household');
  const one = S.deriveSteps(facts({ active: ['gas', 'strom', 'wasser'], meters: { strom: [{ id: 's1' }] } }), { level: 'beginner' });
  t('… mit einem Zähler: zum Zähler der ersten Art ohne (keine Wahl der Arten mehr)', item(one, 'household').href === '#/household/meters?art=gas'
    && item(one, 'household').params.stage === 'meters', JSON.stringify(item(one, 'household')));
  const all = S.deriveSteps(facts({ active: ['strom'], meters: { strom: [{ id: 's1' }] } }), {});
  t('… alle Arten mit Zähler: geschafft, ohne Stufe', item(all, 'household').status === 'done' && item(all, 'household').params.stage === null);
}

// U1 — Haus mit Strom, Wasser, Pellets, gerade eingerichtet (je Art ein Zähler, ein Tank)
{
  const m = { strom: [{ id: 's1' }], wasser: [{ id: 'w1' }], pellets: [{ id: 'p1', capacity: 5000 }] };
  const f = facts({ active: ['strom', 'wasser', 'pellets'], meters: m });
  const r = S.deriveSteps(f, { level: 'beginner' });
  t('U1: Grundlagen in der Reihenfolge Arten, erster Stand je Art, Tank, zweiter Stand, Vertrag je Art',
    ids(r, 'basics') === 'household,firstReading:strom,firstReading:wasser,delivery:pellets,secondReading,contract:strom,contract:wasser', ids(r, 'basics'));
  t('U1: Arten und Zähler geschafft (je Art ein Zähler)', item(r, 'household').status === 'done');
  t('U1: Einrichtung 1 von 7', r.basics.done === 1 && r.basics.total === 7 && !r.basics.complete, JSON.stringify(r.basics));
  t('U1: als Nächstes genau ein Punkt, der erste offene (erster Stand Strom)', r.items.filter(i => i.status === 'next').length === 1 && item(r, 'firstReading', 'strom').status === 'next');
  t('U1: zweiter Stand kann noch nicht beginnen (braucht einen ersten Stand)', item(r, 'secondReading').status === 'blocked' && item(r, 'secondReading').reason === 'needsFirstReading');
  t('U1: Pellets — der Tank steht, jetzt die erste Lieferung (zu den Lieferungen)', item(r, 'delivery', 'pellets').params.stage === 'delivery' && item(r, 'delivery', 'pellets').href === '#/utility/pellets');
  t('U1: kein Vertragspunkt für Pellets (der Preis steht an der Lieferung)', !item(r, 'contract', 'pellets'));
  // erste Stände, eine Lieferung
  const f2 = facts({ ...f, active: f.active, meters: m, readings: { s1: { count: 1 }, w1: { count: 1 } }, deliveries: { pellets: 1 } });
  const r2 = S.deriveSteps(f2, { level: 'beginner' });
  t('U1: nach den ersten Ständen ist der zweite Stand offen und nennt die Arten', item(r2, 'secondReading').status !== 'blocked'
    && item(r2, 'secondReading').params.missing.join() === 'strom,wasser');
  t('U1: als Nächstes rückt weiter (zweiter Stand)', item(r2, 'secondReading').status === 'next');
  const rMix = S.deriveSteps(facts({ active: f.active, meters: m, readings: { s1: { count: 2 }, w1: { count: 1 } }, deliveries: { pellets: 1 } }), {});
  t('U1: zweiter Stand gilt erst, wenn jede Art ihn hat (Strom ja, Wasser nein → offen, nennt Wasser)', item(rMix, 'secondReading').status !== 'done'
    && item(rMix, 'secondReading').params.missing.join() === 'wasser', item(rMix, 'secondReading').params.missing.join());
  const f3 = facts({ active: f.active, meters: m, readings: { s1: { count: 2 }, w1: { count: 3 } }, deliveries: { pellets: 1 },
    contracts: { strom: { count: 1, advance: true }, wasser: { count: 1 } } });
  const r3 = S.deriveSteps(f3, { level: 'beginner' });
  t('U1: alles erfasst → Grundlagen fertig, nichts als Nächstes in den Grundlagen', r3.basics.complete && r3.basics.done === 7 && !r3.items.some(i => i.group === 'basics' && i.status === 'next'));
  t('U1: Einsteiger mit fertigen Grundlagen → „Bereit für mehr?“ zu Erfahren', r3.more?.level === 'advanced');
  // ohne Tank: der Punkt führt zum Tank
  const r4 = S.deriveSteps(facts({ active: ['pellets'], meters: {} }), {});
  t('U1: ohne Tank führt der Punkt zum Anlegen des Tanks', item(r4, 'delivery', 'pellets').params.stage === 'tank' && item(r4, 'delivery', 'pellets').href === '#/household/meters?art=pellets');
  // v3.14.0 (O6, E1) — umbenannt (bis dahin „ganz ohne Zähler führt … zur Wahl“): Pellets ist gewählt; den fehlenden Tank
  // führt sein eigener Punkt herbei, „Arten und Zähler“ doppelt ihn nicht
  t('U1: Pellets gewählt, Tank offen gelassen → „Arten und Zähler“ geschafft, der Tankpunkt offen', item(r4, 'household').status === 'done'
    && item(r4, 'household').params.missing.length === 0 && ['open', 'next'].includes(item(r4, 'delivery', 'pellets').status), JSON.stringify(item(r4, 'household')));
}

// U3 — Mieterin: Strom mit Vertrag, Heizwärme als Zeitraum, Wasser über die Nebenkosten
{
  const m = { strom: [{ id: 's1' }], waerme: [{ id: 'h1', capture: 'period' }], wasser: [{ id: 'w1' }] };
  const f = facts({ active: ['strom', 'wasser', 'waerme'], meters: m, settings: { wohnverhaeltnis: 'miete' }, readings: { h1: { count: 0, period: true } } });
  const r = S.deriveSteps(f, { level: 'beginner' });
  t('U3: Wasser ohne eigenen Vertrag ist freiwillig (Nebenkosten) und zählt nicht', item(r, 'contract', 'wasser').status === 'optional' && item(r, 'contract', 'wasser').reason === 'rent');
  t('U3: Heizwärme hat keinen Vertragspunkt', !item(r, 'contract', 'waerme'));
  t('U3: Heizwärme als Zeitraum zählt als erster und zweiter Stand', item(r, 'firstReading', 'waerme').status === 'done' && !item(r, 'secondReading').params.missing.includes('waerme'));
  t('U3: Mietverhältnis steht unter Erfahren', item(r, 'tenancy')?.group === 'advanced');
  t('U3: Strom braucht einen Vertrag (eigener Vertrag)', item(r, 'contract', 'strom').status === 'open' || item(r, 'contract', 'strom').status === 'next');
  t('U3: Grundlagen ohne den freiwilligen Punkt gezählt', r.basics.total === r.items.filter(i => i.group === 'basics' && i.status !== 'optional').length);
}

// U5 — Wärmepumpe + PV (Hauptzielgruppe), Experte
{
  const m = { strom: [{ id: 's1' }], waerme: [{ id: 'h1' }], pv_erzeugung: [{ id: 'g1' }], pv_einspeisung: [{ id: 'e1' }] };
  const f = facts({ active: ['strom', 'waerme', 'pv_erzeugung', 'pv_einspeisung'], meters: m, settings: { setup_persona: 'eigenheim-modern' } });
  const r = S.deriveSteps(f, { level: 'expert' });
  // v3.14.0 — der Punkt selbst, ausdrücklich: Fehlt er (mit Strom nicht angeboten), wird diese Zeile rot und nicht erst
  // eine Ausnahme beim Lesen seiner Felder; alle Zugriffe unten lesen ihn deshalb mit `?.`
  t('U5: mit Strom steht der Punkt „Messkonzept“ in der Liste, in der Gruppe Experte', item(r, 'concept')?.group === 'expert',
    JSON.stringify(item(r, 'concept') ?? null));
  t('U5: Messkonzept empfohlen und offen (ein Stromzähler ohne Zählwerk)', item(r, 'concept')?.recommended && ['open', 'next'].includes(item(r, 'concept')?.status));
  t('U5: Messkonzept startet am Stromzähler', item(r, 'concept')?.href === '#/household/meters?art=strom&concept=1');
  t('U5: PV-Erzeugung ohne Vertragspunkt, Einspeisung mit', !item(r, 'contract', 'pv_erzeugung') && !!item(r, 'contract', 'pv_einspeisung'));
  t('U5: Experte → Gruppe Experte ist „Du bist hier“ und offen', r.groups.find(g => g.id === 'expert').here && r.groups.find(g => g.id === 'expert').open);
  t('U5: Grundlagen nicht fertig → als Nächstes bleibt in den Grundlagen', r.next?.group === 'basics');
  const r2 = S.deriveSteps(facts({ ...f, active: f.active, meters: { ...m, strom: [{ id: 's1', obis: '1-0:1.8.0' }, { id: 's2', role: 'heat_pump' }] } }), { level: 'expert' });
  t('U5: nach dem Messkonzept (Zählwerk, Gerät) geschafft', item(r2, 'concept')?.status === 'done');
  const r3 = S.deriveSteps(facts({ active: ['strom'], meters: { strom: [{ id: 's1' }] } }), { level: 'expert' });
  t('Messkonzept ohne PV, Wärmepumpe, Speicher: freiwillig', item(r3, 'concept')?.status === 'optional' && !item(r3, 'concept')?.recommended);
  const r4 = S.deriveSteps(facts({ active: ['strom', 'gas'], meters: { gas: [{ id: 'g1' }] } }), { level: 'expert' });
  t('Messkonzept kann noch nicht beginnen: braucht einen Stromzähler', item(r4, 'concept')?.status === 'blocked' && item(r4, 'concept')?.reason === 'needsElectricityMeter');
  t('Viertelstunden ebenso (braucht einen Stromzähler)', item(r4, 'intervals').status === 'blocked');
  const r5 = S.deriveSteps(facts({ active: ['strom'], meters: { strom: [{ id: 's1' }] }, settings: { waerme_energietraeger: 'strom' } }), {});
  t('Heizwärme aus Strom (Wärmepumpe) → Messkonzept empfohlen', item(r5, 'concept')?.recommended);
}

// v3.14.0 (O5, Nachtrag) — Messkonzept empfohlen einheitlich: Assistent und Liste rufen dieselbe Regel
// (conceptRecommended); die Ausstattung aus dem Assistenten steht in `setup_equipment`, auch zur Miete und in der Wohnung
{
  const rent = (equipment, persona = 'mieterin') => S.deriveSteps(facts({ active: ['strom', 'wasser'], meters: { strom: [{ id: 's1' }], wasser: [{ id: 'w1' }] },
    settings: { wohnverhaeltnis: 'miete', setup_persona: persona, setup_equipment: equipment } }), { level: 'expert' });
  t('Miete + Wärmepumpe (setup_equipment): Messkonzept empfohlen und offen', item(rent(['heat_pump']), 'concept')?.recommended
    && item(rent(['heat_pump']), 'concept')?.status === 'open', JSON.stringify(item(rent(['heat_pump']), 'concept')));
  t('Wohnung + E-Auto, Miete + Speicher: empfohlen', item(rent(['ev'], 'etw-fernwaerme'), 'concept')?.recommended && item(rent(['battery']), 'concept')?.recommended);
  t('Miete ohne Ausstattung: freiwillig, nicht empfohlen', !item(rent([]), 'concept')?.recommended && item(rent([]), 'concept')?.status === 'optional');
  t('unbekannte Wörter in setup_equipment zählen nicht', item(rent(['sauna']), 'concept')?.status === 'optional' && !item(rent(['sauna']), 'concept')?.recommended);
  t('Ausstattung aus den Zählern (Rollen) zählt wie die gespeicherte', S.equipmentOf({ settings: {}, meters: { strom: [{ role: 'ev_charger' }],
    waerme: [{ role: 'heat_pump_output' }], pv_erzeugung: [{ role: 'battery_charge' }] } }).join() === 'heat_pump,battery,ev'
    && S.equipmentOf({ settings: { setup_equipment: ['pv', 'heat_pump'] } }).join() === 'heat_pump,pv');
  t('eine Regel: ohne Strom nie, mit PV immer, sonst Ausstattung oder Eigenheim modern',
    !S.conceptRecommended({ utilities: ['gas'], equipment: ['heat_pump'] }) && S.conceptRecommended({ utilities: ['strom', 'pv_einspeisung'] })
    && S.conceptRecommended({ utilities: ['strom'], equipment: ['battery'] }) && S.conceptRecommended({ utilities: ['strom'], persona: 'eigenheim-modern' })
    && !S.conceptRecommended({ utilities: ['strom', 'wasser'], persona: 'mieterin' }));
  const src = readFileSync(join(ROOT, 'public/js/lib/onboarding-steps.js'), 'utf8');
  t('die Liste ruft die Regel (keine zweite Fassung)', /const recommended = conceptRecommended\(/.test(src) && !/settings\.setup_persona === 'eigenheim-modern'/.test(src));
  // v3.15.0 (B-49) — „Heizwärme kommt aus: Strom“ zur Miete: dieselbe Fixture wie HeatFromOwnPowerTest (PHP)
  const fx = JSON.parse(readFileSync(join(ROOT, 'tests/fixtures/heat-from-own-power.json'), 'utf8'));
  const wrong = fx.cases.filter(c => S.heatsWithOwnPower(c.settings, c.heat_meters) !== c.own_power
    || S.equipmentOf({ settings: c.settings, meters: { waerme: c.heat_meters } }).includes('heat_pump') !== c.own_power);
  t('Heizen mit eigenem Strom: jeder Fall der gemeinsamen Fixture wie am Server', wrong.length === 0, wrong.map(c => c.name).join(' | '));
  const tenant = (meters) => S.deriveSteps(facts({ active: ['strom', 'waerme'], meters: { strom: [{ id: 's1' }], waerme: meters },
    settings: { wohnverhaeltnis: 'miete', setup_persona: 'mieterin', waerme_energietraeger: 'strom', active_utilities: ['strom', 'waerme'] } }), { level: 'expert' });
  t('Miete, Heizwärme gemessen, Quelle Strom: Messkonzept nicht empfohlen', !item(tenant([{ id: 'w1' }]), 'concept')?.recommended,
    JSON.stringify(item(tenant([{ id: 'w1' }]), 'concept')));
  t('Miete, Quelle Strom ohne Heizwärme-Zähler: empfohlen (eigene Wärmepumpe)', item(tenant([]), 'concept')?.recommended);
}

// U8 — Home Assistant
{
  const base = { active: ['strom'], meters: { strom: [{ id: 's1' }] } };
  const r0 = S.deriveSteps(facts(base), { level: 'expert' });
  t('U8: ohne Home Assistant steht der Punkt unter Experte (freiwillig)', item(r0, 'homeAssistant').group === 'expert' && item(r0, 'homeAssistant').status === 'optional');
  const r1 = S.deriveSteps(facts({ ...base, ha: { connected: true } }), { level: 'beginner' });
  t('U8: verbunden → unter „Wege“, nächster Schritt: Zähler zuordnen', item(r1, 'homeAssistant').group === 'ways' && item(r1, 'homeAssistant').params.stage === 'map'
    && item(r1, 'homeAssistant').href === '#/connections/homeassistant/meters');
  const r2 = S.deriveSteps(facts({ ...base, meters: { strom: [{ id: 's1', external_id: 'strom_haus' }] }, ha: { connected: true } }), {});
  t('U8: verbunden und zugeordnet → geschafft', item(r2, 'homeAssistant').status === 'done');
  const r3 = S.deriveSteps(facts({ ...base, settings: { setup_way: 'homeassistant' } }), {});
  t('U8: als Weg gewählt (setup_way) → unter „Wege“, empfohlen', item(r3, 'homeAssistant').group === 'ways' && item(r3, 'homeAssistant').recommended);
  // v3.14.0 (O2+O3) — jeder Weg, den der Assistent speichert (WAY_SETTINGS), hebt seine Punkte hervor; von Hand keinen
  const wayOf = (way) => S.deriveSteps(facts({ ...base, settings: { setup_way: way } }), {});
  const rec = (r) => r.items.filter(i => i.recommended && i.group === 'ways').map(i => i.id).sort().join();
  t('Weg Dokumente: Auslesen einrichten und erste Rechnung empfohlen', rec(wayOf('docs')) === 'inboxFirst,inboxSetup', rec(wayOf('docs')));
  // v3.14.0 (O6, D4) — einmalig (`setup_source`): Umzug und Rechnungen; laufend Rechnungen ebenso
  const srcOf = (src) => S.deriveSteps(facts({ ...base, settings: { setup_source: src } }), {});
  t('einmalig Umzug: der Umzug empfohlen', rec(srcOf('move')) === 'move', rec(srcOf('move')));
  t('einmalig Rechnungen: Auslesen und erste Rechnung empfohlen', rec(srcOf('docs')) === 'inboxFirst,inboxSetup', rec(srcOf('docs')));
  t('einmalig nichts, laufend später: nichts empfohlen', rec(srcOf('none')) === '' && rec(wayOf('later')) === '');
  t('Weg von Hand: nichts unter „Nach Weg“ empfohlen, Home Assistant unter Experte', rec(wayOf('hand')) === '' && item(wayOf('hand'), 'homeAssistant').group === 'expert');
  t('ein Punkt erscheint nie zweimal', r3.items.filter(i => i.id === 'homeAssistant').length === 1);
}

// Stufen
{
  const done = facts({ active: ['strom'], meters: { strom: [{ id: 's1' }] }, readings: { s1: { count: 2 } }, contracts: { strom: { count: 1, advance: false } } });
  const b = S.deriveSteps(done, { level: 'beginner' });
  t('Einsteiger: Grundlagen „Du bist hier“, Erfahren und Experte zugeklappt, Wege offen',
    b.groups.find(g => g.id === 'basics').here && !b.groups.find(g => g.id === 'advanced').open && !b.groups.find(g => g.id === 'expert').open && b.groups.find(g => g.id === 'ways').open);
  const a = S.deriveSteps(done, { level: 'advanced' });
  t('Erfahren: Gruppe Erfahren hervorgehoben und offen, Experte zugeklappt', a.groups.find(g => g.id === 'advanced').here && a.groups.find(g => g.id === 'advanced').open && !a.groups.find(g => g.id === 'expert').open);
  t('Erfahren mit fertigen Grundlagen: als Nächstes in Erfahren (Abschlag)', a.next?.id === 'billing', a.next?.id);
  t('Erfahren mit offenen Punkten: noch kein „Bereit für mehr?“', a.more === null);
  const a2 = S.deriveSteps({ ...done, contracts: { strom: { count: 1, advance: true } }, reminders: 2 }, { level: 'advanced' });
  t('Erfahren fertig → „Bereit für mehr?“ zu Experte', a2.more?.level === 'expert');
  const e = S.deriveSteps({ ...done, contracts: { strom: { count: 1, advance: true } }, reminders: 2 }, { level: 'expert' });
  t('Experte: kein Vorschlag mehr', e.more === null);
  t('unbekannte Stufe gilt als Einsteiger', S.deriveSteps(done, { level: 'xyz' }).here === 'basics');
  const nb = S.deriveSteps(facts({ active: ['strom'], meters: { strom: [{ id: 's1' }] } }), { level: 'advanced' });
  t('Abrechnungsjahr kann noch nicht beginnen ohne Vertrag', item(nb, 'billing').status === 'blocked' && item(nb, 'billing').reason === 'needsContract');
  t('erster Stand ohne Zähler: kann noch nicht beginnen (braucht einen Zähler)', item(S.deriveSteps(facts({ active: ['strom'] }), {}), 'firstReading', 'strom').reason === 'needsMeter');
  t('zweiter Stand ganz ohne Zähler: braucht zuerst Zähler', item(S.deriveSteps(facts({ active: ['strom'] }), {}), 'secondReading').reason === 'needsMeters');
}

// Rollen
{
  const f = facts({ active: ['strom'], meters: { strom: [{ id: 's1' }] }, locationDefault: true });
  const admin = S.deriveSteps(f, { role: 'admin' });
  const member = S.deriveSteps(f, { role: 'member' });
  t('Verwalter: Ort, Home Assistant, KI, Auslesen, Umzug in der Liste', ['location', 'homeAssistant', 'ai', 'inboxSetup', 'move'].every(id => item(admin, id)));
  t('Mitglied: nur die eigenen Punkte (ohne Ort, Home Assistant, KI, Auslesen, Umzug)', ['location', 'homeAssistant', 'ai', 'inboxSetup', 'move'].every(id => !item(member, id)));
  t('Mitglied: dieselben Grundlagen', member.basics.total === admin.basics.total && member.basics.done === admin.basics.done);
  t('Standort auf der Vorgabe des Landes: offen', item(admin, 'location').status === 'open');
}

// v3.15.0 (#104, E75 F7) — Technik und Anbindungen: Die Punkte der Technik folgen dem Schalter, nicht der Stufe (an = offen
// in der Gruppe der eigenen Stufe, aus = in ihrer Gruppe); gezählt wird unverändert. Ausgeblendeter Posteingang (W2-92):
// kein Punkt „Erste Rechnung ablegen“.
{
  const f = facts({ active: ['strom'], meters: { strom: [{ id: 's1' }] }, settings: {} });
  const shown = (res, id) => (item(res, id)?.shownIn || item(res, id)?.group);
  const begOn = S.deriveSteps(f, { level: 'beginner', tech: true });
  const begOff = S.deriveSteps(f, { level: 'beginner', tech: false });
  t('Technik-Punkte gekennzeichnet (Home Assistant, KI, evcc, Benachrichtigungen, Personen mit Zugang)',
    S.TECH_STEPS.join() === 'homeAssistant,ai,evcc,notifications,people' && ['homeAssistant', 'ai'].every(id => item(begOn, id)?.tech === true));
  t('Einsteiger mit Technik: Home Assistant und KI offen in „Grundlagen“', shown(begOn, 'homeAssistant') === 'basics' && shown(begOn, 'ai') === 'basics',
    `${shown(begOn, 'homeAssistant')} ${shown(begOn, 'ai')}`);
  t('Einsteiger ohne Technik: in ihrer Gruppe (Experte, zugeklappt)', shown(begOff, 'homeAssistant') === 'expert' && shown(begOff, 'ai') === 'expert');
  t('… gezählt wird gleich (Grundlagen und Gruppen)', JSON.stringify(begOn.basics) === JSON.stringify(begOff.basics)
    && begOn.groups.map(g => `${g.id}:${g.done}/${g.total}`).join() === begOff.groups.map(g => `${g.id}:${g.done}/${g.total}`).join());
  t('ohne Angabe: Vorgabe aus der Stufe (Einsteiger aus, Erfahren an)', shown(S.deriveSteps(f, { level: 'beginner' }), 'ai') === 'expert'
    && shown(S.deriveSteps(f, { level: 'advanced' }), 'ai') === 'advanced');
  t('Posteingang eingeblendet: „Erste Rechnung ablegen“ in der Liste', !!item(begOn, 'inboxFirst'));
  const hidden = S.deriveSteps(facts({ active: ['strom'], meters: { strom: [{ id: 's1' }] }, settings: { inbox_hidden: true } }), { level: 'beginner' });
  t('Posteingang ausgeblendet: kein „Erste Rechnung ablegen“, Auslesen bleibt (auch für Fotos)', !item(hidden, 'inboxFirst') && !!item(hidden, 'inboxSetup'));
}

// ── Teil B: DOM mit erfundenen Antworten ─────────────────────────────
console.log('Teil B — Liste, Banner, Dialoge');
const dom = new JSDOM(`<!DOCTYPE html><html><head></head><body>
  <header class="topbar"><div class="topbar__brand"><span class="topbar__title">Energietracker</span></div><div class="topbar__actions"></div></header>
  <div id="app"><main id="view"></main></div><div id="modal-root"></div><div id="toast-stack"></div></body></html>`, { url: 'http://127.0.0.1/', pretendToBeVisual: true });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'getComputedStyle', 'sessionStorage', 'localStorage', 'MutationObserver', 'KeyboardEvent', 'MouseEvent']) {
  try { global[k] = dom.window[k]; } catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}
dom.window.matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
dom.window.HTMLElement.prototype.scrollIntoView = function () {};

const calls = [];
const replies = {
  settings: { language: 'de', active_utilities: ['strom', 'wasser', 'pellets'], wohnverhaeltnis: 'eigentum', country: 'DE', latitude: 1, longitude: 2, demo_household: null },
  meters: [{ utility: 'strom', meters: [{ id: 's1', name: 'Hauptzähler' }] }, { utility: 'wasser', meters: [{ id: 'w1', name: 'Hauptzähler' }] }, { utility: 'pellets', meters: [{ id: 'p1', name: 'Tank', capacity: 5000 }] }],
  rows: [{ meter_id: 's1', utility: 'strom', reading_count: 1 }, { meter_id: 'w1', utility: 'wasser', reading_count: 0 }],
  demoStatus: { available: true, personas: ['mieterin', 'showcase'], household: { persona: 'mieterin', loaded_at: '2026-11-20T10:00:00+01:00', snapshot: 'pre-demo-x.json', snapshot_available: true } },
  dependents: { utility: 'strom', meter_id: 's1', counts: { readings: 12, deliveries: 0, contracts: 1, periods: 0, bills: 0, sub_meters: 0, interval_series: 0, ev_sessions: 0, feed_in_payouts: 0 }, total: 13, blocked: true, deletable_with_data: true },
  leave: null, reset: null,
};
const json = (data, status = 200, extra = {}) => new Response(JSON.stringify(status < 400 ? { success: true, data } : { success: false, error: data, ...extra }), { status, headers: { 'Content-Type': 'application/json' } });
global.fetch = dom.window.fetch = async (url, opts = {}) => {
  const u = String(url);
  const method = (opts.method || 'GET').toUpperCase();
  const lm = u.match(/public\/locales\/([a-z]+)\.json$/);
  if (lm) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${lm[1]}.json`), 'utf8'), { status: 200 });
  if (/languages\.json$/.test(u)) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', 'languages.json'), 'utf8'), { status: 200 });
  calls.push({ method, url: u, body: opts.body ? JSON.parse(opts.body) : null });
  if (u.includes('/api/utilities')) return json(U);
  if (/\/api\/settings$/.test(u)) return json(replies.settings);
  if (u.includes('/api/countries')) return json([{ code: 'DE', latitude: 51, longitude: 10, languages: ['de'] }]);
  if (u.includes('/api/meters-overview')) return json({ utilities: replies.meters });
  if (u.includes('/api/readings-overview')) return json({ rows: replies.rows });
  if (/\/dependents$/.test(u)) return json(replies.dependents);
  if (u.includes('/api/demo/status')) return json(replies.demoStatus);
  if (/\/api\/auth\/token$/.test(u) && replies.auth) return json(replies.auth);   // v3.14.0 — Stand von Home Assistant
  if (u.includes('/api/demo/leave')) return replies.leave ? replies.leave() : json({ left: true, to: 'before', snapshot: 'pre-restore-1.json', restored: 'pre-demo-x.json' });
  if (u.includes('/api/household/reset')) return replies.reset ? replies.reset() : json({ mode: 'empty', snapshot: 'pre-reset-1.json', setup_pending: true });
  if (u.includes('/api/demo/import') && replies.import) return replies.import();   // v3.15.0 (#119)
  if (method === 'DELETE' && /\/meters\/s1/.test(u)) return json({ deleted: true, snapshot: 'pre-delete-1.json', removed: { readings: 12, contracts: 1 } });
  if (/\/strom\/contracts$/.test(u)) return json(replies.strom || [{ id: 'c_angebot', is_shadow: true, advance_payments: [{ from: '2026-01-01', amount_eur: 50 }] }]);   // nur ein Angebot
  if (/\/contracts$/.test(u)) return json([]);
  if (/\/deliveries$/.test(u)) return json([]);
  return json([]);
};
const tick = async (n = 30) => { for (let i = 0; i < n; i++) await new Promise(r => setTimeout(r, 0)); };
const { initI18n, t: tr } = await import(JS('lib/i18n.js'));
await initI18n('de');
const levels = await import(JS('lib/levels.js'));
const O = await import(JS('lib/onboarding.js'));
const Banner = await import(JS('components/demo-banner.js'));
const Reset = await import(JS('components/household-reset.js'));
const Leave = await import(JS('components/demo-leave.js'));
const Del = await import(JS('components/meter-delete.js'));
const text = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();

// Liste aus erfundenen Antworten
{
  levels.applyLevel('beginner');
  const res = await O.loadSteps({ full: true });
  t('Laden: Grundlagen aus Zählern, Ständen und Verträgen (2 von 7: Arten, erster Stand Strom; ein Angebot ist kein Vertrag)', res.basics.done === 2 && res.basics.total === 7, JSON.stringify(res.basics));
  const view = document.getElementById('view');
  view.innerHTML = O.stepsHtml(res, { context: 'help' });
  O.wireSteps(view);
  const basics = view.querySelector('[data-group="basics"]');
  t('Liste: Grundlagen als offene Gruppe mit „Du bist hier“', basics?.tagName === 'SECTION' && !!basics.querySelector('[data-role="here"]'));
  // v3.15.0 (Feinschliff fs3, fs-F7) — im einen Aufklapper der App, Kopf mit Name und Fortschritt wie bisher
  const shut = (id) => view.querySelector(`section.fold[data-group="${id}"]:not(.fold--open)`);
  t('Liste: Erfahren und Experte zugeklappt (Einsteiger), Aufklapper der App', !!shut('advanced') && !!shut('expert') && !view.querySelector('details')
    && !!shut('advanced').querySelector('h3.onb-group__title .fold__btn .onb-group__name'));
  t('Liste: Fortschritt der Gruppe', text(basics.querySelector('.onb-group__count')) === '2 von 7');
  const next = view.querySelector('[data-status="next"]');
  t('Liste: genau ein Punkt „Als Nächstes“ mit sichtbarem Etikett', view.querySelectorAll('[data-status="next"]').length === 1 && text(next.querySelector('.onb-tag--next')) === 'Als Nächstes');
  t('Liste: als Nächstes der erste Stand Wasser (Strom hat schon einen)', next?.dataset.step === 'firstReading' && next?.dataset.utility === 'wasser', `${next?.dataset.step}:${next?.dataset.utility}`);
  const blocked = view.querySelector('[data-step="secondReading"]');
  t('Liste: zweiter Stand offen (ein erster Stand ist da), nennt die Arten', blocked.dataset.status === 'open' && text(blocked).includes('Noch für: Strom und Wasser'), text(blocked));
  t('Liste: geschaffte Punkte mit Haken und Vorleser-Text', view.querySelector('[data-step="household"][data-status="done"] .sr-only')?.textContent === 'geschafft');
  t('Liste: Titel mit der Art (übersetzt)', text(view.querySelector('[data-step="firstReading"][data-utility="strom"] a')) === 'Erster Stand: Strom');
  t('Liste: wichtige Aussagen fett (Katalog mit **)', !!blocked.querySelector('strong'));
  t('Liste: Fuß „Neu anfangen“ für Verwalter (ohne Beispielhaushalt)', view.querySelector('[data-act="onb-reset"]')?.getAttribute('href') === '#/settings/data?reset=1');
  // „kann noch nicht beginnen“: kein Link, Grund sichtbar
  const resB = { ...res, groups: res.groups.map(g => ({ ...g, items: g.items.map(i => i.id === 'secondReading' ? { ...i, status: 'blocked', reason: 'needsFirstReading' } : i) })) };
  view.innerHTML = O.stepsHtml(resB, {});
  const b2 = view.querySelector('[data-step="secondReading"]');
  t('Kann noch nicht beginnen: ohne Link, mit Grund und Etikett', !b2.querySelector('a') && text(b2.querySelector('[data-role="reason"]')) === 'Braucht zuerst einen ersten Stand.'
    && text(b2.querySelector('.onb-tag--blocked')) === 'Kann noch nicht beginnen');
  // Beispielhaushalt markiert: verlassen statt neu anfangen
  view.innerHTML = O.stepsHtml({ ...res, facts: { ...res.facts, demo: { persona: 'mieterin' } } }, {});
  t('Liste mit Beispielhaushalt: Fuß „Beispielhaushalt verlassen“', !!view.querySelector('[data-act="onb-leave"]') && !view.querySelector('[data-act="onb-reset"]'));
  view.innerHTML = O.stepsHtml(res, { admin: false });
  t('Liste für Mitglieder: kein Neu anfangen', !view.querySelector('[data-act="onb-reset"], [data-act="onb-leave"]'));
  view.innerHTML = O.moreHtml({ level: 'advanced' }, { dismiss: true });
  t('„Bereit für mehr?“ nennt die Stufe und wechselt erst auf Klick', text(view.querySelector('[data-act="onb-raise"]')) === 'Zu Erfahren wechseln' && levels.currentLevel() === 'beginner'
    && !!view.querySelector('[data-act="onb-more-dismiss"]'));
  // v3.14.0 — die nächste Aktion: genau ein gefüllter Knopf, der Punkt „Als Nächstes“ (Layout und Puls: onboarding-layout L8)
  t('„Bereit für mehr?“ allein: der Wechsel ist gefüllt', !!view.querySelector('[data-act="onb-raise"].btn--primary'));
  view.innerHTML = O.stepsHtml({ ...res, more: { level: 'advanced' } }, {});
  t('Liste mit „Als Nächstes“ und „Bereit für mehr?“: genau ein gefüllter Knopf, der Punkt; der Wechsel still',
    view.querySelectorAll('.btn--primary').length === 1 && !!view.querySelector('[data-status="next"] a.btn--primary[data-act="onb-next"]')
    && !!view.querySelector('[data-act="onb-raise"]:not(.btn--primary)'), view.querySelectorAll('.btn--primary').length);
  view.innerHTML = O.stepsHtml(res, { nextButton: false });
  t('Liste im Willkommen (dessen Hauptknopf führt dorthin): kein gefüllter Knopf, der Punkt bleibt ein Link',
    !view.querySelector('.btn--primary') && !!view.querySelector('[data-status="next"] a[href]'));
  // v3.14.0 (Tor) — „wartet“ in der Liste: Etikett, was von selbst kommt, ab wann „Zu tun“ erinnert, eine eigene Erinnerung
  const f1 = day1();
  view.innerHTML = O.stepsHtml({ facts: f1, ...S.deriveSteps(f1, { level: 'beginner' }) }, {});
  const w = view.querySelector('[data-step="secondReading"]');
  t('Liste: „Zweiter Stand“ mit Etikett „wartet“ (Vorleser ebenso), sagt, was von selbst kommt und ab wann „Zu tun“ erinnert',
    w?.dataset.status === 'waiting' && text(w.querySelector('.onb-tag--waiting')) === 'wartet' && w.querySelector('.sr-only')?.textContent === 'wartet'
    // v3.15.0 (#117) — danach bleibt das Haus eingerichtet, wenn die übrigen Grundlagen stehen (bis v3.14: „dann ist er
    // wieder offen“); der Satz stimmt so auch, solange etwa ein Vertrag fehlt
    && text(w).includes('Bis dahin zählt der Punkt schon; ab dem 18.01.2027 erinnert „Zu tun“ daran. Stehen dann die übrigen Grundlagen, bleibt das Haus eingerichtet.')
    && text(w).includes('Stand von deiner letzten Rechnung'), text(w));
  t('… bietet eine eigene Erinnerung an (Termine); nichts „als Nächstes“ in den Grundlagen',
    w?.querySelector('[data-act="onb-remind"]')?.getAttribute('href') === '#/todo/dates' && !view.querySelector('[data-group="basics"] [data-status="next"]'));
}

// v3.14.0 (O7b) — der Kopf-Hinweis „Einrichtung n von m“ ist im Hauszustand oben aufgegangen (Zahl, leise bei
// ausgeblendeter Liste, Vorlesetext, Karte statt Dialog, fertig: Haus mit Haken statt verschwinden): tests/household-state.test.mjs

// Banner
{
  const marker = { persona: 'mieterin', loaded_at: '2026-11-20T10:00:00+01:00' };
  Banner.mountDemoBanner(marker, { demo: false, role: 'admin' });
  const bar = document.getElementById('household-demo-bar');
  t('Banner: „Beispielhaushalt „Zur Miete“ · nicht deine Daten“ mit Verlassen (Knopf mit Grafik)', text(bar).includes('Beispielhaushalt „Zur Miete“') && text(bar).includes('nicht deine Daten')
    && text(bar.querySelector('[data-act="demo-leave"]')) === 'Verlassen' && !!bar.querySelector('[data-act="demo-leave"] svg'));
  // v3.15.0 (Feinschliff fs3) — am Handy eine Reihe: das Wort „Verlassen“ nur für Vorleser, die Grafik bleibt
  {
    const css = readFileSync(resolve(ROOT, 'public/css/components.css'), 'utf8').replace(/\s+/g, ' ');
    const phone = css.slice(css.indexOf('@media (max-width: 599.98px) { .demo-bar {'));
    t('Banner am Handy: eine Reihe, „Verlassen“ als Grafik, Text bricht um statt gekürzt zu werden',
      text(bar.querySelector('[data-act="demo-leave"] .demo-bar__label')) === 'Verlassen'
      && /\.demo-bar--household \{ flex-wrap: nowrap; \}/.test(phone) && /\.demo-bar--household \.demo-bar__label \{ position: absolute;[^}]*clip-path: inset\(50%\)/.test(phone)
      && !/\.demo-bar--household[^{]*\{[^}]*text-overflow: ellipsis/.test(phone));
  }
  // v3.14.0 (Merge O7+O7b) — dieselbe Grafik wie „Beispielhaushalt verlassen“ in der Liste, im Dialog und in der Karte des Hauszustands
  t('Banner: „Verlassen“ mit der Grafik der Handlung (lib/onboarding-map.js ACTION_ICONS.leave)', !!bar.querySelector('[data-act="demo-leave"] use[href="#i-tuer"]'),
    bar.querySelector('[data-act="demo-leave"] use')?.getAttribute('href'));
  // v3.14.0 (O7b) — kein Kennzeichen mehr am Logo: den Zustand zeigt der Hauszustand oben (tests/household-state.test.mjs)
  t('Banner: kein Kennzeichen neben dem Logo (eine Anzeige: der Hauszustand)', !document.querySelector('[data-role="household-demo-chip"], .topbar__brand .demo-chip'));
  const barH = () => document.documentElement.style.getPropertyValue('--household-bar-h');
  t('Banner: hält unten Platz frei (--household-bar-h für Speicherleisten)', barH() === '16px', barH());
  bar.querySelector('.demo-bar__close').click();
  t('Banner: einklappen', bar.hidden && Banner.demoBarHidden() === true);
  t('Banner eingeklappt: kein Platz mehr unten', barH() === '0px', barH());
  Banner.mountDemoBanner(marker, { demo: false, role: 'admin' });
  t('Banner: eingeklappt bleibt eingeklappt (je Gerät und Beispiel)', document.getElementById('household-demo-bar').hidden === true);
  Banner.showDemoBar();
  t('Banner: … bis „Leiste wieder zeigen“ (Karte des Hauszustands)', document.getElementById('household-demo-bar').hidden === false && Banner.demoBarHidden() === false && barH() === '16px');
  Banner.mountDemoBanner(marker, { demo: false, role: 'member' });
  const mb = document.getElementById('household-demo-bar');
  t('Banner für Mitglieder: ohne Verlassen, mit dem Hinweis, wer es kann', !mb.querySelector('[data-act="demo-leave"]') && !!mb.querySelector('[data-role="demo-leave-admin"]'));
  t('Banner nur einmal (kein zweites beim erneuten Einhängen)', document.querySelectorAll('#household-demo-bar').length === 1);
  Banner.mountDemoBanner(marker, { demo: true, role: 'admin' });
  t('Banner nicht in der öffentlichen Demo', !document.getElementById('household-demo-bar'));
  Banner.mountDemoBanner(null, { demo: false, role: 'admin' });
  t('Banner ohne Markierung: keins (auch ein Beispiel von vor diesem Stand)', !document.getElementById('household-demo-bar') && Banner.demoBarHidden() === false);
  // v3.14.0 — Stände aus Home Assistant, die im Beispiel warten: die Leiste sagt es (ohne wartende Stände nichts)
  Banner.mountDemoBanner({ persona: 'etw-fernwaerme', loaded_at: '2026-11-20T10:00:00+01:00' }, { demo: false, role: 'admin', held: 3 });
  const hb = document.getElementById('household-demo-bar');
  t('Banner: wartende Stände aus Home Assistant genannt', text(hb.querySelector('[data-role="demo-held"]')) === '· 3 Stände aus Home Assistant warten auf dein Haus', text(hb));
  Banner.mountDemoBanner({ persona: 'etw-fernwaerme', loaded_at: '2026-11-20T10:00:00+01:00' }, { demo: false, role: 'admin', held: 0 });
  t('Banner: ohne wartende Stände kein Satz dazu', !document.querySelector('#household-demo-bar [data-role="demo-held"]'));
  Banner.mountDemoBanner(null, { demo: false, role: 'admin' });
}

// Dialog „Neu anfangen“
{
  calls.length = 0;
  const p = Reset.openHouseholdReset({ reload: false });
  await tick();
  const m = document.querySelector('#modal-root .modal');
  const go = m?.querySelector('[data-act="reset"]');
  t('Neu anfangen: Dialog mit zwei Wegen, „Neu anfangen“ und „Behalten“', m?.querySelectorAll('input[name="reset-mode"]').length === 2
    && text(go) === 'Neu anfangen' && text(m.querySelector('[data-act="keep"]')) === 'Behalten');
  // v3.14.0 — „Ganz leer“ nennt auch Gruppen, Temperaturen und Börsenpreise (jeder Topf, HouseholdResetTest)
  t('Neu anfangen: Folgen benannt (was geht, was bleibt), Sicherung mit Link zur Liste', text(m.querySelector('[data-role="reset-gone"]')).includes('Zähler, Tanks und Gruppen')
    && text(m.querySelector('[data-role="reset-gone"]')).includes('Temperaturen') && text(m.querySelector('[data-role="reset-gone"]')).includes('Börsenstrompreise')
    && text(m.querySelector('[data-role="reset-kept"]')).includes('Personen mit Zugang') && m.querySelector('[data-role="reset-backup"] a')?.getAttribute('href') === '#/settings/data');
  t('Neu anfangen: das Wort der Sprache steht fett im Feld', text(m.querySelector('label[for="reset-word"] strong')) === 'NEU');
  // v3.14.0 (O2+O3) — der Weg ohne Löschen steht daneben, mit dem Namen des Knopfs in den Einstellungen
  t('Neu anfangen: nennt „Neu einrichten“ als Weg ohne Löschen', text(m.querySelector('[data-role="reset-wizard"]'))
    === 'Nur Haushalt, Verbrauchsarten oder Stufe ändern? Das geht ohne Löschen: Einstellungen → Für dich → Neu einrichten.', text(m.querySelector('[data-role="reset-wizard"]')));
  t('Neu anfangen: ohne Wort gesperrt', go.disabled === true);
  m.querySelector('input[value="keep_structure"]').checked = true;
  m.querySelector('input[value="keep_structure"]').dispatchEvent(new dom.window.Event('change', { bubbles: true }));
  t('Neu anfangen: anderer Weg → andere Folgen', text(m.querySelector('[data-role="reset-kept"]')).includes('Verträge mit Preisen') && !text(m.querySelector('[data-role="reset-gone"]')).includes('Verträge und Angebote'));
  const input = m.querySelector('[data-role="reset-word"]');
  input.value = ' neu ';
  input.dispatchEvent(new dom.window.Event('input', { bubbles: true }));
  t('Neu anfangen: Wort klein und mit Leerzeichen genügt (wie der Server)', go.disabled === false && Reset.wordMatches(' neu ') && !Reset.wordMatches('neuer'));
  go.click();
  const r = await p;
  const post = calls.find(c => c.url.includes('/api/household/reset'));
  t('Neu anfangen: POST mit Weg und Wort', post?.method === 'POST' && post.body.mode === 'keep_structure' && post.body.confirm === 'neu', JSON.stringify(post?.body));
  t('Neu anfangen: Ergebnis mit dem Namen der Sicherung', r?.snapshot === 'pre-reset-1.json');
  // 422: am Feld
  replies.reset = () => json('Zum Bestätigen tippe „NEU“ ein.', 422, { code: 'errors.household.confirmWrong' });
  const p2 = Reset.openHouseholdReset({ reload: false });
  await tick();
  const m2 = document.querySelector('#modal-root .modal');
  const in2 = m2.querySelector('[data-role="reset-word"]');
  in2.value = 'NEU'; in2.dispatchEvent(new dom.window.Event('input', { bubbles: true }));
  m2.querySelector('[data-act="reset"]').click();
  await tick(40);
  t('Neu anfangen: falsches Wort laut Server (422) → Meldung am Feld, Dialog bleibt', !m2.querySelector('[data-role="reset-word-err"]').hidden && document.querySelector('#modal-root .modal') === m2);
  m2.querySelector('[data-act="keep"]').click();
  t('Neu anfangen: „Behalten“ ändert nichts', (await p2) === null);
  replies.reset = null;
  // v3.14.0 — im Beispielhaushalt nur „Ganz leer“; „Werte löschen“ fehlt (der Server weist es ab), der Weg zum eigenen
  // Haus steht daneben. Auch wer den Weg ausdrücklich verlangt, bekommt „Ganz leer“
  const p3 = Reset.openHouseholdReset({ reload: false, mode: 'keep_structure', sample: true });
  await tick();
  const m3 = document.querySelector('#modal-root .modal');
  t('Neu anfangen im Beispielhaushalt: nur „Ganz leer“, Hinweis auf „Beispielhaushalt verlassen“',
    [...m3.querySelectorAll('input[name="reset-mode"]')].map(i => i.value).join() === 'empty' && m3.querySelector('input[name="reset-mode"]:checked')?.value === 'empty'
    && text(m3.querySelector('[data-role="reset-sample"]')).includes('Beispielhaushalt verlassen'), text(m3.querySelector('.onb-choices')));
  m3.querySelector('[data-act="keep"]').click();
  await p3;
  t('Neu anfangen: ohne Beispiel beide Wege', Reset.resetModesFor(false).join() === 'empty,keep_structure' && Reset.resetModesFor(true).join() === 'empty');
  t('Neu anfangen: nur Verwalter, nicht in der öffentlichen Demo', Reset.householdResetOffered(false, 'admin') && !Reset.householdResetOffered(false, 'member') && !Reset.householdResetOffered(true, 'admin'));
}

// Dialog „Beispielhaushalt verlassen“
{
  calls.length = 0;
  const p = Leave.openDemoLeave({ reload: false });
  await tick(40);
  const m = document.querySelector('#modal-root .modal');
  t('Verlassen: Name und Datum, nicht deine Daten', text(m.querySelector('#leave-intro')).includes('„Zur Miete“') && text(m.querySelector('#leave-intro')).includes('20.11.2026')
    && text(m.querySelector('#leave-intro')).includes('Es sind nicht deine Daten'));
  t('Verlassen: zwei Wege, vorgewählt „Zum Stand davor“', m.querySelector('input[name="leave-to"]:checked')?.value === 'before' && m.querySelectorAll('input[name="leave-to"]').length === 2);
  t('Verlassen: Folgen benannt und Sicherung genannt', text(m.querySelector('[data-role="leave-gone"]')).includes('Der Beispielhaushalt') && text(m.querySelector('[data-role="leave-kept"]')).includes('kommt zurück')
    && !!m.querySelector('[data-role="leave-backup"]'));
  m.querySelector('input[value="empty"]').checked = true;
  m.querySelector('input[value="empty"]').dispatchEvent(new dom.window.Event('change', { bubbles: true }));
  t('Verlassen: „Leer anfangen“ nennt den Neubeginn der Einrichtung', text(m.querySelector('[data-role="leave-after"]')).includes('beginnt die Einrichtung neu'));
  m.querySelector('[data-act="leave"]').click();
  const r = await p;
  const post = calls.find(c => c.url.includes('/api/demo/leave'));
  t('Verlassen: POST /api/demo/leave mit dem gewählten Ziel', post?.body?.to === 'empty' && r?.left === true, JSON.stringify(post?.body));
  // Stand davor fehlt (409 alternative: empty)
  replies.leave = () => json('Der Stand vor dem Beispielhaushalt ist nicht mehr da.', 409, { code: 'errors.demo.snapshotMissing', detail: { alternative: 'empty' } });
  const p2 = Leave.openDemoLeave({ reload: false });
  await tick(40);
  const m2 = document.querySelector('#modal-root .modal');
  m2.querySelector('[data-act="leave"]').click();
  await tick(40);
  t('Verlassen: ohne Stand davor (409) → Weg gesperrt, „Leer anfangen“ gewählt, Meldung im Dialog',
    m2.querySelector('input[value="before"]').disabled && m2.querySelector('input[name="leave-to"]:checked')?.value === 'empty' && !m2.querySelector('[data-role="leave-error"]').hidden);
  m2.querySelector('[data-act="stay"]').click();
  t('Verlassen: „Bleiben“ ändert nichts', (await p2) === null);
  replies.leave = null;
  replies.demoStatus = { ...replies.demoStatus, household: { ...replies.demoStatus.household, snapshot_available: false } };
  const p3 = Leave.openDemoLeave({ reload: false });
  await tick(40);
  const m3 = document.querySelector('#modal-root .modal');
  t('Verlassen: Snapshot schon weg → gleich „Leer anfangen“, Stand davor gesperrt mit Grund', m3.querySelector('input[name="leave-to"]:checked')?.value === 'empty'
    && m3.querySelector('input[value="before"]').disabled && text(m3.querySelector('[data-role="leave-before-text"]')).includes('nicht mehr da'));
  m3.querySelector('[data-act="stay"]').click(); await p3;
  // v3.14.0 — „Jetzt mein Haus einrichten“ folgt der Wahl: mit „Zum Stand davor“ (vorgewählt) kommt das eigene Haus
  // zurück, nur mit „Leer anfangen“ wird es leer; beide Male macht danach der Assistent weiter (je nach Zustand)
  const status3 = replies.demoStatus;
  replies.demoStatus = { ...status3, household: { ...status3.household, snapshot_available: true } };
  for (const want of ['before', 'empty']) {
    calls.length = 0;
    sessionStorage.removeItem(Leave.RESUME_KEY);
    const pm = Leave.openDemoLeave({ reload: false });
    await tick(40);
    const mm = document.querySelector('#modal-root .modal');
    if (want === 'empty') {
      mm.querySelector('input[value="empty"]').checked = true;
      mm.querySelector('input[value="empty"]').dispatchEvent(new dom.window.Event('change', { bubbles: true }));
    }
    mm.querySelector('[data-act="leave-mine"]').click();
    await pm;
    const sent = calls.find(c => c.url.includes('/api/demo/leave'));
    t(`Jetzt mein Haus einrichten mit „${want === 'before' ? 'Zum Stand davor' : 'Leer anfangen'}“: POST /api/demo/leave {to: ${want}}, danach weiter im Assistenten`,
      sent?.body?.to === want && sessionStorage.getItem(Leave.RESUME_KEY) === '1', JSON.stringify(sent?.body));
  }
  sessionStorage.removeItem(Leave.RESUME_KEY);
  // v3.14.0 — Stände aus Home Assistant, die im Beispiel warten: „Zum Stand davor“ nennt sie unter „Das bleibt“ (kommen
  // dazu), „Leer anfangen“ unter „Das geht“; nach dem Verlassen sagt die Meldung, wie viele ins Haus kamen
  replies.demoStatus = { ...status3, household: { ...status3.household, snapshot_available: true, held: 2 } };
  const ph = Leave.openDemoLeave({ reload: false });
  await tick(40);
  const mh = document.querySelector('#modal-root .modal');
  const keptHeld = text(mh.querySelector('[data-role="leave-kept"] [data-role="leave-held"]'));
  mh.querySelector('input[value="empty"]').checked = true;
  mh.querySelector('input[value="empty"]').dispatchEvent(new dom.window.Event('change', { bubbles: true }));
  const goneHeld = text(mh.querySelector('[data-role="leave-gone"] [data-role="leave-held"]'));
  t('Verlassen mit wartenden Ständen aus Home Assistant: „Zum Stand davor“ übernimmt sie, „Leer anfangen“ lässt sie gehen',
    keptHeld === '2 Stände aus Home Assistant aus der Zeit im Beispiel (kommen dazu)' && goneHeld === '2 Stände aus Home Assistant aus der Zeit im Beispiel'
    && !mh.querySelector('[data-role="leave-kept"] [data-role="leave-held"]'), `${keptHeld} | ${goneHeld}`);
  mh.querySelector('[data-act="stay"]').click(); await ph;
  // v3.14.0 — die Sicherung mit Anlass und Zeitpunkt wie unter „Daten und Sicherung“, nicht mit dem Dateinamen
  const heldMsg = Leave.heldNotes({ held: { applied: 2, failed: 1 }, snapshot: 'pre-restore-1.json',
    backup: { name: 'pre-restore-1.json', reason: 'restore', created_at: '2026-11-21T09:30:00+01:00' } }).join(' ');
  t('Meldung nach „Zum Stand davor“: übernommen und, wenn nötig, was nicht passte (Sicherung mit Anlass und Zeitpunkt)',
    /^2 Stände aus Home Assistant sind jetzt in deinem Haus\. 1 Stand passte zu keinem Zähler; er steht in der Sicherung „vor dem Einspielen“ vom 21\.11\.26, \d{2}:\d{2}\.$/.test(heldMsg)
    && !heldMsg.includes('.json') && Leave.heldNotes({ held: { applied: 0, failed: 0 } }).length === 0, heldMsg);
  replies.demoStatus = status3;
  t('Verlassen: nur mit Markierung, für Verwalter, nicht in der Demo', Leave.demoLeaveOffered({ persona: 'x' }, false, 'admin') && !Leave.demoLeaveOffered(null, false, 'admin')
    && !Leave.demoLeaveOffered({ persona: 'x' }, false, 'member') && !Leave.demoLeaveOffered({ persona: 'x' }, true, 'admin'));
  t('Namen der Beispielhaushalte aus eigenen Schlüsseln', Leave.demoName('eigenheim-modern') === 'Eigenheim mit Wärmepumpe und PV' && Leave.demoName('unbekannt') === 'Schaufenster');
}

// v3.14.0 — Verlassen mit eigenem Haus unter dem Beispiel: „Leer anfangen“ nennt das Haus und die Sicherung, in der es
// liegt; ohne eigenes Haus (Beispiel beim Erststart) nicht. Die Meldung danach nennt die Sicherung mit Anlass und Zeitpunkt
// (wie „Daten und Sicherung“), keinen Dateinamen, und führt mit einem Knopf dorthin.
{
  const status0 = replies.demoStatus;
  const own = { name: 'pre-demo-2026-11-20_100000.json', reason: 'demo', created_at: '2026-11-20T10:00:00+01:00', size: 2048 };
  const DATE = /20\.11\.26, \d{2}:\d{2}/;
  const openWith = async (household) => {
    replies.demoStatus = { ...status0, household: { ...status0.household, snapshot_available: true, ...household } };
    const p = Leave.openDemoLeave({ reload: false });
    await tick(40);
    return { p, m: document.querySelector('#modal-root .modal') };
  };
  const choose = (m, v) => { const el = m.querySelector(`input[value="${v}"]`); el.checked = true; el.dispatchEvent(new dom.window.Event('change', { bubbles: true })); };
  {
    const { p, m } = await openWith({ own_house: true, backup: own, before: { state: 'ready', data: true } });
    const beforeOwn = !!m.querySelector('[data-role="leave-own"]');
    choose(m, 'empty');
    const line = text(m.querySelector('[data-role="leave-gone"] [data-role="leave-own"]'));
    t('Verlassen mit eigenem Haus: „Leer anfangen“ nennt unter „Das geht“ das eigene Haus und die Sicherung, in der es liegt (Anlass, Zeitpunkt, Ort)',
      line.startsWith('Dein Haus von vor dem Beispielhaushalt (es liegt weiter in der Sicherung „vor Beispielhaushalt“ vom ') && DATE.test(line)
      && line.endsWith('unter „Daten und Sicherung“)') && !line.includes('.json'), line);
    t('… „Zum Stand davor“ nennt es dort nicht (es kommt zurück)', !beforeOwn);
    m.querySelector('[data-act="stay"]').click(); await p;
  }
  for (const [label, hh] of [['Beispiel beim Erststart (leeres Haus davor)', { own_house: false, backup: own, before: { state: 'new', data: false } }],
    ['Rückweg fehlt', { own_house: false, backup: null, snapshot_available: false }]]) {
    const { p, m } = await openWith(hh);
    choose(m, 'empty');
    t(`Verlassen ohne eigenes Haus (${label}): „Leer anfangen“ nennt kein eigenes Haus`, !m.querySelector('[data-role="leave-own"]')
      && text(m.querySelector('[data-role="leave-gone"]')).includes('Der Beispielhaushalt'));
    m.querySelector('[data-act="stay"]').click(); await p;
  }
  // Rückweg fehlt erst beim Klick (409): das eigene Haus ist in keiner Sicherung mehr, die Zeile geht
  {
    replies.leave = () => json('Der Stand vor dem Beispielhaushalt ist nicht mehr da.', 409, { code: 'errors.demo.snapshotMissing', detail: { alternative: 'empty' } });
    const { p, m } = await openWith({ own_house: true, backup: own, before: { state: 'ready', data: true } });
    m.querySelector('[data-act="leave"]').click();
    await tick(40);
    t('… fehlt der Rückweg erst beim Verlassen (409), nennt „Leer anfangen“ kein eigenes Haus mehr', m.querySelector('input[name="leave-to"]:checked')?.value === 'empty'
      && !m.querySelector('[data-role="leave-own"]'));
    replies.leave = null;
    m.querySelector('[data-act="stay"]').click(); await p;
  }
  // Meldung danach: die Sicherung, in der das eigene Haus liegt, sonst die Sicherung davor; nie ein Dateiname
  const msgOwn = Leave.leftMessage({ to: 'empty', own_house: true, snapshot: 'pre-reset-2026-12-03_002252.json', backup: own });
  const msgEmpty = Leave.leftMessage({ to: 'empty', own_house: false, snapshot: 'pre-reset-2026-12-03_002252.json',
    backup: { name: 'pre-reset-2026-12-03_002252.json', reason: 'reset', created_at: '2026-11-20T10:05:00+01:00' } });
  const msgBefore = Leave.leftMessage({ to: 'before', snapshot: 'pre-restore-2026-12-03_002138.json',
    backup: { name: 'pre-restore-2026-12-03_002138.json', reason: 'restore', created_at: '2026-11-20T10:05:00+01:00' } });
  t('Meldung nach „Leer anfangen“ mit eigenem Haus: zeigt auf die Sicherung des eigenen Hauses („vor Beispielhaushalt“), nicht auf die des Beispiels',
    msgOwn.startsWith('Beispielhaushalt verlassen: Das Haus ist leer, die Einrichtung beginnt. Dein Haus von vorher liegt in der Sicherung „vor Beispielhaushalt“ vom ')
    && DATE.test(msgOwn) && msgOwn.endsWith('unter „Daten und Sicherung“.') && !msgOwn.includes('.json') && !msgOwn.includes('vor Neu anfangen'), msgOwn);
  t('Meldung nach „Leer anfangen“ ohne eigenes Haus: die Sicherung davor mit Anlass und Zeitpunkt',
    msgEmpty.includes('Die Sicherung davor („vor Neu anfangen“ vom ') && DATE.test(msgEmpty) && !msgEmpty.includes('.json'), msgEmpty);
  t('Meldung nach „Zum Stand davor“: die Sicherung davor mit Anlass und Zeitpunkt, kein Dateiname',
    msgBefore.startsWith('Beispielhaushalt verlassen: Dein Stand von davor ist zurück. Die Sicherung davor („vor dem Einspielen“ vom ') && !msgBefore.includes('.json'), msgBefore);
  // nach dem Neuladen: die Meldung mit Knopf „Daten und Sicherung“ (Verweis dorthin)
  {
    replies.leave = () => json({ left: true, to: 'empty', snapshot: 'pre-reset-2026-12-03_002252.json', restored: null, own_house: true, backup: own,
      held: { total: 0, applied: 0, failed: 0 } });
    replies.demoStatus = { ...status0, household: { ...status0.household, snapshot_available: true, own_house: true, backup: own, before: { state: 'ready', data: true } } };
    // reload: true wie in der App (location.reload kennt JSDOM nicht; die Meldung liegt dann für den Neustart bereit)
    const p2 = Leave.openDemoLeave({ reload: true });
    await tick(40);
    const m2 = document.querySelector('#modal-root .modal');
    choose(m2, 'empty');
    m2.querySelector('[data-act="leave"]').click();
    await p2; await tick(10);
    const flash = JSON.parse(sessionStorage.getItem('et-flash') || 'null');
    const Toast = await import(JS('components/toast.js'));
    Toast.showPendingToast();
    const el = document.querySelector('#toast-stack .toast:last-child');
    const action = el?.querySelector('.toast__action');
    action?.click();
    t('Meldung nach dem Neuladen: Text ohne Dateinamen, Knopf „Daten und Sicherung“ führt dorthin',
      flash?.message === msgOwn && text(el?.querySelector('.toast__msg')) === msgOwn && text(action) === 'Daten und Sicherung' && location.hash === '#/settings/data',
      JSON.stringify({ flash, action: text(action), hash: location.hash }));
    replies.leave = null;
    document.querySelectorAll('#toast-stack .toast').forEach(x => x.remove());
    history.replaceState(null, '', '/');
  }
  // Was „Jetzt mein Haus einrichten“ danach tut, steht unter der Wahl (je Zustand des Hauses davor; dass die App genau das
  // tut, prüft tests/setup-wizard.test.mjs „Verlassen: der Satz sagt, was nach dem Neuladen kommt“)
  const after = async (before, to) => {
    const { p, m } = await openWith({ own_house: false, backup: own, before });
    if (to === 'empty') choose(m, 'empty');
    const s = text(m.querySelector('[data-role="leave-after"]'));
    m.querySelector('[data-act="stay"]').click(); await p;
    return s;
  };
  const sNew = await after({ state: 'new', data: false }, 'before');
  const sSetup = await after({ state: 'setup', data: true }, 'before');
  const sReady = await after({ state: 'ready', data: true }, 'before');
  const sRestored = await after({ state: 'restored', data: true }, 'before');
  const sUnknown = await after(null, 'before');
  const sEmpty = await after({ state: 'ready', data: true }, 'empty');
  t('Verlassen: der Satz unter der Wahl sagt, was danach kommt — Stand davor neu: der Assistent öffnet sich',
    sNew === 'Danach ist das Haus wieder leer wie vor dem Beispielhaushalt, und der Assistent öffnet sich zum Einrichten.', sNew);
  t('… Grundlagen offen: „Jetzt mein Haus einrichten“ öffnet den Assistenten, „Beispielhaushalt verlassen“ die Übersicht',
    sSetup === 'Danach ist dein Haus wieder da. „Jetzt mein Haus einrichten“ öffnet dazu den Assistenten, damit du die Einrichtung ergänzt; „Beispielhaushalt verlassen“ führt zur Übersicht.', sSetup);
  t('… eingerichtet oder wieder in Betrieb: die Übersicht', sReady === 'Danach ist dein Haus wieder da, eingerichtet wie vorher. Auch „Jetzt mein Haus einrichten“ führt zur Übersicht.'
    && sRestored === sReady, `${sReady} | ${sRestored}`);
  t('… unbekannt: der allgemeine Satz wie bisher', sUnknown === 'Danach ist alles wieder wie vor dem Beispielhaushalt: deine Daten oder ein leeres Haus.', sUnknown);
  t('… „Leer anfangen“: die Einrichtung beginnt neu, der Assistent öffnet sich', sEmpty === 'Danach beginnt die Einrichtung neu, wie beim ersten Start: Der Assistent öffnet sich.', sEmpty);
  replies.demoStatus = status0;
}

// Zähler samt Daten löschen
{
  t('Löschen: nichts dran → gewohnte Rückfrage', Del.deleteMode({ counts: {}, total: 0, blocked: false, deletable_with_data: true }) === 'plain');
  t('Löschen: Daten dran → samt Daten', Del.deleteMode({ counts: { readings: 2 }, total: 2, blocked: true, deletable_with_data: true }) === 'with_data');
  t('Löschen: nur Viertelstunden dran (nicht gesperrt) → trotzdem samt Daten, nichts bleibt verwaist', Del.deleteMode({ counts: { interval_series: 1 }, total: 1, blocked: false, deletable_with_data: true }) === 'with_data');
  t('Löschen: Unterzähler → gesperrt', Del.deleteMode({ counts: { sub_meters: 1 }, total: 0, blocked: true, deletable_with_data: false }) === 'parent');
  t('Löschen: Anzahl je Art mit Einzahl und Mehrzahl', Del.dependentLines(replies.dependents).join(' · ') === '12 Ablesungen · 1 Vertrag');
  calls.length = 0;
  let done = false;
  const p = Del.deleteMeterFlow({ key: 'strom' }, { id: 's1', name: 'Hauptzähler' }, { onDone: () => { done = true; } });
  await tick(40);
  const m = document.querySelector('#modal-root .modal');
  const counts = [...m.querySelectorAll('[data-role="mdel-counts"] li')].map(li => text(li)).join(' · ');
  t('Löschen: Dialog zeigt die Anzahl je Art und die Sicherung', counts === '12 Ablesungen · 1 Vertrag' && !!m.querySelector('[data-role="mdel-backup"]'), counts);
  t('Löschen: Knöpfe „Behalten“ und „Zähler samt Daten löschen“', text(m.querySelector('[data-act="keep"]')) === 'Behalten' && text(m.querySelector('[data-act="with-data"]')) === 'Zähler samt Daten löschen');
  m.querySelector('[data-act="with-data"]').click();
  const ok = await p;
  const del = calls.find(c => c.method === 'DELETE');
  t('Löschen: DELETE …?with_data=1, danach neu zeichnen', ok && done && del?.url.includes('/api/utility/strom/meters/s1?with_data=1'), del?.url);
  replies.dependents = { ...replies.dependents, counts: { ...replies.dependents.counts, sub_meters: 2 }, deletable_with_data: false };
  const p2 = Del.deleteMeterFlow({ key: 'strom' }, { id: 's1', name: 'Hauptzähler' });
  await tick(40);
  const m2 = document.querySelector('#modal-root .modal');
  t('Löschen: Elternzähler → kein Löschknopf, der Weg (erst lösen)', !m2.querySelector('[data-act="with-data"]') && !!m2.querySelector('[data-role="mdel-parent"]'));
  m2.querySelector('[data-act="keep"]').click();
  t('Löschen: Elternzähler bleibt', (await p2) === false);
}

// v3.14.0 — samt Daten löschen nur die Verwaltung; Verweise anderer Datensätze mit ihrer Folge, auch ohne Daten
{
  const saved = replies.dependents;
  const withData = { ...saved, counts: { ...saved.counts, sub_meters: 0 }, deletable_with_data: true };
  replies.dependents = withData;
  levels.setSession({ mode: 'password', role: 'member', authenticated: true });
  calls.length = 0;
  const pm = Del.deleteMeterFlow({ key: 'strom' }, { id: 's1', name: 'Hauptzähler' });
  await tick(40);
  const mm = document.querySelector('#modal-root .modal');
  t('Löschen als Mitglied: die Anzahl je Art, kein Knopf „samt Daten“, wer es kann', !!mm && !mm.querySelector('[data-act="with-data"]')
    && text(mm.querySelector('[data-role="mdel-admin-only"]')).includes('wer die Installation verwaltet')
    && text(mm.querySelector('[data-role="mdel-counts"]')).includes('12 Ablesungen'), text(mm));
  mm.querySelector('[data-act="keep"]').click();
  t('Löschen als Mitglied: nichts gelöscht', (await pm) === false && !calls.some(c => c.method === 'DELETE'));
  levels.setSession(null);

  const refs = [
    { kind: 'deduction', utility: 'wasser', meter_id: 'w1', meter: 'Haus', contract_id: 'c1', contract: 'Stadtwerk Musterstadt', last: true },
    { kind: 'group', utility: 'strom', group_id: 'g1', group: 'Wohnung <b>', last: false },
    { kind: 'heat_pump', utility: 'waerme', meter_id: 'h1', meter: 'Wärme' },
    { kind: 'cascade', utility: 'pv_einspeisung', meter_id: 'p1', meter: 'Einspeisung' },
    { kind: 'tenancy', tenancy_id: 't1', tenancy: 'Wohnung oben', role: 'cold_water' },
  ];
  const lines = Del.referenceLines({ references: refs });
  t('Verweise: je Stelle ein Satz mit Folge, Namen maskiert', lines.length === 5 && lines[0].includes('Stadtwerk Musterstadt') && lines[0].includes('ohne Abzug')
    && lines[1].includes('Wohnung &lt;b&gt;') && !lines[1].includes('<b>') && lines[2].includes('Arbeitszahl') && lines[3].includes('Hausanschluss') && lines[4].includes('Wohnung oben'), lines.join(' | '));
  t('Verweise: jede Art hat einen Satz im Katalog (auch „der letzte“)', Object.entries(Del.REFERENCE_KEYS).every(([kind, key]) => [true, false]
    .every(last => !tr(`household.delete.ref.${key({ kind, last })}`).startsWith('household.'))));

  // samt Daten (Verwaltung): Verweise stehen über der Sicherung
  replies.dependents = { ...withData, references: refs.slice(0, 1) };
  const pa = Del.deleteMeterFlow({ key: 'strom' }, { id: 's1', name: 'Hauptzähler' });
  await tick(40);
  const ma = document.querySelector('#modal-root .modal');
  t('Löschen samt Daten: der Verweis mit Folge steht im Dialog', text(ma.querySelector('[data-role="mdel-refs"]')).includes('Wasservertrag Stadtwerk Musterstadt von Haus')
    && !!ma.querySelector('[data-act="with-data"]'), text(ma));
  ma.querySelector('[data-act="keep"]').click();
  await pa;

  // ohne Daten, aber mit Verweis: statt der kurzen Rückfrage ein Dialog mit der Folge, gelöscht ohne `with_data`
  replies.dependents = { ...withData, counts: {}, total: 0, blocked: false, references: refs.slice(0, 1) };
  calls.length = 0;
  const pp = Del.deleteMeterFlow({ key: 'strom' }, { id: 's1', name: 'Hauptzähler' });
  await tick(40);
  const mp = document.querySelector('#modal-root .modal');
  t('Löschen ohne Daten mit Verweis: die Folge steht da', text(mp.querySelector('[data-role="mdel-refs"]')).includes('ohne Abzug') && !!mp.querySelector('[data-act="plain"]'), text(mp));
  mp.querySelector('[data-act="plain"]').click();
  const okp = await pp;
  const delp = calls.find(c => c.method === 'DELETE');
  t('Löschen ohne Daten mit Verweis: DELETE ohne with_data', okp === true && !!delp && !delp.url.includes('with_data'), delp?.url);
  replies.dependents = saved;
}

// v3.14.0 (O2+O3) — „Leer anfangen“: der Punkt nennt den Weg zur Wahl der Arten und den Assistenten
{
  const res = { facts: { utilities: U }, ...S.deriveSteps(facts({ active: ['gas', 'strom', 'wasser'], settings: { default_keys: ['active_utilities'] } }), { level: 'beginner' }) };
  const h = res.items.find(i => i.id === 'household');
  const tx = O.itemTexts(h, U);
  t('Leer anfangen: Text „Wähle zuerst deine Verbrauchsarten“ mit Ort, den eingeschalteten Arten und dem Assistenten',
    tx.text.includes('Wähle zuerst deine Verbrauchsarten') && tx.text.includes('Haushalt → Verbrauchsarten') && tx.text.includes('Gas, Strom und Wasser')
    && tx.text.includes('Einstellungen → Für dich → Neu einrichten'), tx.text);
  const view = document.getElementById('view');
  view.innerHTML = O.stepsHtml(res, { context: 'dashboard' });
  t('… in der Liste: Link zu Haushalt → Verbrauchsarten', view.querySelector('[data-step="household"] a')?.getAttribute('href') === '#/household/utilities');
  view.innerHTML = '';
  // v3.14.0 (O6, E3) — leer angefangen: keine Art eingeschaltet, der Text sagt „keine“
  const none = S.deriveSteps(facts({ active: [] }), { level: 'beginner' });
  const tx0 = O.itemTexts(none.items.find(i => i.id === 'household'), U);
  t('Leer anfangen (keine Art): Text „Wähle zuerst …“, eingeschaltet: keine', tx0.text.includes('Wähle zuerst deine Verbrauchsarten') && tx0.text.includes('(eingeschaltet: keine)')
    && !tx0.text.includes('{list}'), tx0.text);
  // v3.14.0 — ein Mitglied hat „Neu einrichten“ nicht (unter Einstellungen → Für dich steht „Meine Einstellungen“, und der
  // fragt nur Sprache und Stufe): der Punkt nennt den Ort der Arten und wer mit Fragen einrichtet, keinen Weg der Verwalter
  const txm = O.itemTexts(h, U, { admin: false });
  t('Leer anfangen, Mitglied: Ort der Arten ja, „Neu einrichten“ nicht, wer mit Fragen einrichtet', txm.text.includes('Wähle zuerst deine Verbrauchsarten')
    && txm.text.includes('Haushalt → Verbrauchsarten') && !txm.text.includes(tr('setup.restart')) && !txm.text.includes('{wizard}')
    && txm.text.includes('Person mit Verwalterrechten'), txm.text);
  view.innerHTML = O.stepsHtml(res, { context: 'help', admin: false });
  const said = [...view.querySelectorAll('[data-step] .muted')].map(text).join(' | ');
  t('Liste als Mitglied: kein Punkt nennt „Neu einrichten“, der Fuß heißt „Meine Einstellungen“', !said.includes(tr('setup.restart'))
    && text(view.querySelector('[data-act="onb-restart"]')) === tr('setup.member.title'), said);
  view.innerHTML = O.stepsHtml(res, { context: 'help', admin: true });
  t('… als Verwalter nennt der Punkt „Neu einrichten“ wie der Fuß', text(view.querySelector('[data-step="household"]')).includes(tr('setup.restart'))
    && text(view.querySelector('[data-act="onb-restart"]')) === tr('setup.restart'));
  view.innerHTML = '';
}

// v3.14.0 — Balkonkraftwerk: „Eigenverbrauch annehmen“ nennt den Ort (Haushalt → Verbrauchsarten → Photovoltaik) und hinter ⓘ
// die Zäsur „Balkonkraftwerk in Betrieb“ am Stromzähler mit dem Abschnitt des Zählerdialogs und der Stufe, ab der er steht
{
  const f = facts({ active: ['strom', 'pv_erzeugung'], meters: { strom: [{ id: 's1' }], pv_erzeugung: [{ id: 'g1', plug_in: true }] },
    readings: { s1: { count: 2 }, g1: { count: 2 } }, contracts: { strom: { count: 1 } } });
  const res = { facts: f, ...S.deriveSteps(f, { level: 'beginner' }) };
  const tx = O.itemTexts(res.items.find(i => i.id === 'selfConsumption'), U);
  const place = `${tr('nav.household')} → ${tr('household.utilities.title')} → ${tr('settings.group.pv.title')}`;
  t('„Eigenverbrauch annehmen“: Titel, Ort des Felds, ⓘ mit Zäsur, Abschnitt und Stufe Experte', tx.title === 'Eigenverbrauch annehmen'
    && tx.text.includes(place) && tx.info.includes('Balkonkraftwerk in Betrieb') && tx.info.includes(tr('meters.baseline.title'))
    && tx.info.includes(tr('level.expert')) && !/[{}]/.test(tx.text + tx.info), `${tx.text} | ${tx.info}`);
  const view = document.getElementById('view');
  view.innerHTML = O.stepsHtml(res, { context: 'help', admin: true });
  const li = view.querySelector('[data-step="selfConsumption"]');
  t('… in der Liste: in den Grundlagen gezeigt, „empfohlen“, „gehört zu Erfahren“, ⓘ am Punkt, Link zum Feld',
    li?.closest('[data-group]')?.dataset.group === 'basics' && text(li).includes(tr('onboarding.recommended'))
    && !!li.querySelector('[data-role="belongs-to"]') && !!li.querySelector('[data-info-toggle]')
    && li.querySelector('a')?.getAttribute('href') === '#/household/utilities?field=pv_assumed_self_consumption_pct', li?.outerHTML.slice(0, 300));
  // v3.15.0 (F1052) — „Anschaffungspreis eintragen“: Titel und Satz aus dem Katalog, in der Liste mit Link in den Zählerdialog
  const ti = O.itemTexts(res.items.find(i => i.id === 'investment'), U);
  t('„Anschaffungspreis eintragen“: Titel und Satz ohne offene Platzhalter', ti.title === 'Anschaffungspreis eintragen'
    && ti.text.includes('wann es sich bezahlt gemacht hat') && !/[{}]/.test(ti.text), ti.text);
  const lii = view.querySelector('[data-step="investment"]');
  t('… in der Liste: empfohlen, Link in den Zählerdialog', !!lii && text(lii).includes(tr('onboarding.recommended'))
    && lii.querySelector('a')?.getAttribute('href') === '#/household/meters?art=pv_erzeugung&edit=g1', lii?.outerHTML.slice(0, 300));
  view.innerHTML = '';
}

// v3.14.0 — Rückfrage „Beispielhaushalt ansehen?“ über eigenen Daten: „Sicherung“ wie überall im Einstieg (nicht
// „Snapshot“), in der Frage und in der Meldung danach; die Knöpfe mit Grafik wie die übrigen Knöpfe des Einstiegs
{
  const D = await import(JS('lib/demo.js'));
  const M = await import(JS('lib/onboarding-map.js'));
  const saved = replies.demoStatus;
  replies.demoStatus = { ...saved, is_empty: false };
  calls.length = 0;
  const p = D.loadDemo({ persona: 'mieterin' });
  let dlg = null;
  for (let i = 0; i < 40 && !dlg; i++) { await tick(); dlg = document.querySelector('#modal-root .modal'); }
  const msg = text(dlg?.querySelector('.modal__body'));
  t('Rückfrage „Beispielhaushalt ansehen?“: sagt „Sicherung“, nicht „Snapshot“', msg.includes('Sicherung') && !/snapshot/i.test(msg), msg);
  t('… beide Knöpfe mit Grafik (Abbrechen, Beispielhaushalt ansehen)', !!dlg?.querySelector(`[data-act="cancel"] use[href="#i-${M.ACTION_ICONS.cancel}"]`)
    && !!dlg?.querySelector(`[data-act="ok"] use[href="#i-${M.ACTION_ICONS.demo}"]`)
    && text(dlg?.querySelector('[data-act="ok"]')) === tr('settings.backup.demoConfirmBtn'), dlg?.querySelector('.modal__foot')?.innerHTML);
  dlg?.querySelector('[data-act="cancel"]')?.click();
  t('… Abbrechen lädt nichts', (await p) === false && !calls.some(c => c.url.includes('/api/demo/import')));
  replies.demoStatus = saved;
  // je Sprache das Wort für die Sicherung (begriffe: ein Wort je Sprache vom Startbildschirm bis zur Meldung), kein „Snapshot“
  const WORDS = { de: ['Sicherung', /snapshot/i], en: ['backup', /snapshot/i], fr: ['sauvegarde', /instantan/i], it: ['backup', /istantane/i],
    es: ['copia', /instant[aá]ne/i], pt: ['cópia', /instant[aâ]ne/i], nl: ['back-up', /momentopname/i] };
  const bad = [];
  for (const [l, [word, old]] of Object.entries(WORDS)) {
    const b = JSON.parse(readFileSync(join(ROOT, 'public/locales', `${l}.json`), 'utf8')).settings.backup;
    for (const k of ['demoConfirmMsg', 'demoLoadedSnap']) if (!b[k].toLowerCase().includes(word.toLowerCase()) || old.test(b[k])) bad.push(`${l} ${k}: ${b[k]}`);
  }
  t('… in allen sieben Sprachen: Frage und Meldung mit dem Wort für die Sicherung, ohne „Snapshot“', bad.length === 0, bad.join(' | '));
  // v3.15.0 (#119) — die Meldung nach dem Laden nennt die Sicherung davor mit Anlass und Zeitpunkt (`backup` der Antwort,
  // wie „Daten und Sicherung“ sie listet), nicht mit dem Dateinamen; ohne `backup` (älterer Server) die kurze Meldung
  const file = 'pre-demo-2026-12-15_103000.json';
  replies.demoStatus = { ...saved, is_empty: true };
  replies.import = () => json({ demo_import: true, persona: 'mieterin', snapshot: file, auto_snapshot_before_restore: file,
    backup: { name: file, size: 1200, created_at: '2026-12-15T10:30:00+01:00', reason: 'demo' } });
  dom.window.sessionStorage.removeItem('et-flash');
  await D.loadDemo({ persona: 'mieterin' });
  const flash = JSON.parse(dom.window.sessionStorage.getItem('et-flash') || 'null')?.message || '';
  // Die App zeigt den Zeitpunkt in der Zeitzone des Geräts (die CI läuft in UTC: 09:30); erwartet wird deshalb die
  // Ortszeit dieses Prozesses, nicht fest 10:30
  const at = new Date('2026-12-15T10:30:00+01:00');
  const two = (n) => String(n).padStart(2, '0');
  t('Meldung nach dem Laden: Sicherung davor mit Anlass und Zeitpunkt, ohne Dateinamen',
    flash.startsWith(`Beispielhaushalt geladen. Sicherung davor: „vor Beispielhaushalt“ vom ${two(at.getDate())}.${two(at.getMonth() + 1)}.`)
      && flash.includes(`${two(at.getHours())}:${two(at.getMinutes())}`) && !flash.includes(file), flash);
  replies.import = () => json({ demo_import: true, persona: 'mieterin', auto_snapshot_before_restore: file });
  await D.loadDemo({ persona: 'mieterin' });
  const short = JSON.parse(dom.window.sessionStorage.getItem('et-flash') || 'null')?.message || '';
  t('… ohne Angabe zur Sicherung die kurze Meldung (nie der Dateiname)', short === tr('settings.backup.demoLoaded'), short);
  replies.import = null;
  replies.demoStatus = saved;
}

// Rollen beim Laden, Beispielhaushalt ansehen (Bruchstelle 13), „Bereit für mehr?“ auf der Übersicht
{
  const Card = await import(JS('components/onboarding-card.js'));
  calls.length = 0;
  levels.setSession({ mode: 'password', role: 'member', authenticated: true });
  await O.loadSteps({ full: true });
  t('Mitglied: die Liste fragt den Stand von Home Assistant nicht ab (nur Verwalter dürfen es)', !calls.some(c => c.url.includes('/api/auth/token')));
  const welcomeHtml = `<section class="dash-welcome"><p class="dash-welcome__text">${tr('dashboard.welcome.text')}</p><a data-role="welcome-next" href="#/zaehlerstaende">x</a><button type="button" data-action="demo">Beispielhaushalt</button><div data-role="setup"></div></section>`;
  const view = document.getElementById('view');
  view.innerHTML = welcomeHtml;
  await Card.fillWelcome(view.querySelector('.dash-welcome'));
  t('Mitglied: kein „Beispielhaushalt ansehen“ auf der Übersicht (Bruchstelle 13)', !view.querySelector('[data-action="demo"]'));
  // v3.14.0 — das Willkommen nennt den Weg nicht, den das Mitglied nicht hat
  t('Mitglied: das Willkommen nennt keinen Beispielhaushalt', text(view.querySelector('.dash-welcome__text')) === tr('dashboard.welcome.textNoSample')
    && !/Beispielhaushalt/.test(text(view.querySelector('.dash-welcome__text'))), text(view.querySelector('.dash-welcome__text')));
  // v3.14.0 — im neuen Haus richtet die Verwaltung ein: kein Hauptknopf „Als Nächstes“ für ein Mitglied (wie in der Karte
  // des Hauszustands); mit Zählern (Einrichtung) bleibt er, und die Verwaltung behält ihn auch im neuen Haus
  {
    const st = await import(JS('state.js'));
    const savedSettings = replies.settings;
    const welcomeFor = async (role, state) => {
      levels.setSession(role ? { mode: 'password', role, authenticated: true } : null);
      replies.settings = { ...savedSettings, household_state: { state, basics_done: 0, basics_total: 3 } };
      st.invalidateSettings();
      view.innerHTML = welcomeHtml;
      await Card.fillWelcome(view.querySelector('.dash-welcome'));
      const b = view.querySelector('[data-role="welcome-next"]');
      return b && !b.hidden ? text(b) : '';
    };
    const memberNew = await welcomeFor('member', 'new');
    const memberSetup = await welcomeFor('member', 'setup');
    const adminNew = await welcomeFor('admin', 'new');
    t('Mitglied im neuen Haus: das Willkommen zeigt keinen Hauptknopf „Als Nächstes“; mit Zählern (Einrichtung) schon, die Verwaltung auch im neuen Haus',
      memberNew === '' && memberSetup.startsWith('Als Nächstes') && adminNew.startsWith('Als Nächstes'), JSON.stringify({ memberNew, memberSetup, adminNew }));
    replies.settings = savedSettings;
    st.invalidateSettings();
  }
  levels.setSession(null);
  calls.length = 0;
  await O.loadSteps({ full: true });
  t('Verwalter: Home Assistant wird gefragt', calls.some(c => c.url.includes('/api/auth/token')));
  // v3.14.0 — „verbunden“ nach der Regel des Servers (Token oder in den letzten 7 Tagen gelesen, `connected`), dieselben
  // Fälle wie der Server (tests/fixtures/ha-connected.json) und die Zeile in „Verbindungen“ (tests/zutun-verbindungen.test.mjs)
  {
    const fx = JSON.parse(readFileSync(resolve(ROOT, 'tests/fixtures/ha-connected.json'), 'utf8'));
    const wrong = [];
    for (const c of fx.cases) {
      replies.auth = { enabled: c.token, created_at: null, last_used_at: null, last_read_at: c.read_at, connected: c.connected };
      const res = await O.loadSteps({ full: true });
      const it = res.items.find(i => i.id === 'homeAssistant');
      if (res.facts?.ha?.connected !== undefined && res.facts.ha.connected !== c.connected) wrong.push(`${c.name}: facts ${res.facts.ha.connected}`);
      if (it?.params?.stage !== (c.connected ? 'map' : 'connect')) wrong.push(`${c.name}: ${it?.params?.stage}`);
    }
    // ohne Token, aber gelesen: der Punkt heißt „verbunden, jetzt zuordnen“ und steht bei den Wegen (Home Assistant in Gebrauch)
    replies.auth = { enabled: false, created_at: null, last_used_at: null, last_read_at: '2026-12-06T12:00:00+00:00', connected: true };
    const read = (await O.loadSteps({ full: true })).items.find(i => i.id === 'homeAssistant');
    // älterer Server ohne `connected`: der Token wie bisher
    replies.auth = { enabled: true, created_at: null, last_used_at: null };
    const old = (await O.loadSteps({ full: true })).items.find(i => i.id === 'homeAssistant');
    replies.auth = undefined;
    t(`Home Assistant verbunden wie der Server (${fx.cases.length} Fälle): Token oder in den letzten 7 Tagen gelesen`, wrong.length === 0 && fx.cases.length >= 6, wrong.join(' | '));
    t('… nur gelesen (ohne Token): „zuordnen“ unter den Wegen; älterer Server ohne `connected`: der Token', read?.params?.stage === 'map' && read.group === 'ways'
      && old?.params?.stage === 'map' && S.haConnected({ enabled: false }) === false && S.haConnected(null) === false && S.haConnected([]) === false,
      JSON.stringify([read?.params, read?.group, old?.params]));
  }
  view.innerHTML = welcomeHtml;
  await Card.fillWelcome(view.querySelector('.dash-welcome'));
  t('Verwalter: das Willkommen nennt den Beispielhaushalt (der Knopf ist da)', text(view.querySelector('.dash-welcome__text')) === tr('dashboard.welcome.text')
    && !!view.querySelector('[data-action="demo"]'));
  t('Übersicht leer: Hauptknopf führt zum Punkt „als Nächstes“', view.querySelector('[data-role="welcome-next"]')?.textContent === 'Als Nächstes: Erster Stand: Wasser'
    && view.querySelector('[data-role="welcome-next"]').getAttribute('href') === '#/zaehlerstaende', view.querySelector('[data-role="welcome-next"]')?.textContent);
  replies.demoStatus = { ...replies.demoStatus, is_empty: true };
  calls.length = 0;
  view.querySelector('[data-action="demo"]').click();
  await tick(80);
  // v3.14.0 (O2+O3) — eine Wahl des Beispielhaushalts: die des Einrichtungsassistenten (Haushalt mit seinen Arten, dann
  // die Stufe), gleich beim Schritt „Beispielhaushalt“; zur Wahl stehen die Haushalte, die der Server mitbringt
  const ch = document.querySelector('#modal-root .modal');
  const progress = () => text(ch?.querySelector('[data-role="progress"]'));
  t('Beispielhaushalt ansehen: öffnet den Assistenten beim Schritt „Beispielhaushalt“', progress() === 'Schritt 1 von 2 · Beispielhaushalt', progress());
  t('… zur Wahl die Haushalte des Servers, jeder mit seinen Arten, nichts vorgewählt',
    [...(ch?.querySelectorAll('input[name="setup-household"]') || [])].map(i => i.value).join() === 'mieterin,showcase'
    && !ch.querySelector('input[name="setup-household"]:checked') && ch.querySelectorAll('[data-role="household-arts"]').length === 2
    && ch.querySelector('[data-act="next"]')?.disabled === true,
    [...(ch?.querySelectorAll('input[name="setup-household"]') || [])].map(i => i.value).join());
  ch.querySelector('input[name="setup-household"][value="mieterin"]').click();
  await tick(20);
  ch.querySelector('[data-act="next"]').click();
  await tick(20);
  t('… dann die Stufe des Haushalts (Einsteiger)', progress() === 'Schritt 2 von 2 · Stufe' && ch.querySelector('input[name="setup-level"]:checked')?.value === 'beginner', progress());
  t('… bis hierher nichts eingespielt', !calls.some(c => c.url.includes('/api/demo/import')));
  ch.querySelector('[data-act="next"]').click();
  await tick(80);
  const imp = calls.find(c => c.url.includes('/api/demo/import'));
  t('Beispielhaushalt ansehen: lädt den gewählten Haushalt', imp?.method === 'POST' && imp.body?.persona === 'mieterin', JSON.stringify(imp?.body));
  for (let i = 0; i < 3 && document.querySelector('#modal-root .modal'); i++) { document.querySelector('#modal-root .modal .modal__close')?.click(); await tick(10); }
  // „Bereit für mehr?“: Grundlagen fertig (Einsteiger), Platz des Vorschlags zum Hochstufen leer
  const saved = { meters: replies.meters, rows: replies.rows, settings: replies.settings };
  replies.meters = [{ utility: 'strom', meters: [{ id: 's1', name: 'Hauptzähler' }] }];
  replies.rows = [{ meter_id: 's1', utility: 'strom', reading_count: 2 }];
  replies.settings = { ...replies.settings, active_utilities: ['strom'] };
  replies.strom = [{ id: 'c1', is_shadow: false, advance_payments: [] }];
  const st = await import(JS('state.js'));
  st.invalidateSettings();
  levels.applyLevel('beginner');
  view.innerHTML = '<div data-role="level-hint"></div>';
  await Card.fillMoreHint(view.firstElementChild);
  const more = view.querySelector('[data-role="onb-more"]');
  t('Übersicht: Grundlagen fertig → „Bereit für mehr?“ an der Stelle des Vorschlags zum Hochstufen', !!more && more.dataset.level === 'advanced');
  calls.length = 0;
  more?.querySelector('[data-act="onb-raise"]')?.click();
  await tick(40);
  t('„Bereit für mehr?“: Klick wechselt zu Erfahren (gespeichert)', levels.currentLevel() === 'advanced' && calls.some(c => c.method === 'PATCH' && c.url.includes('/api/settings') && c.body?.ui_level === 'advanced'));
  levels.applyLevel('beginner');
  view.innerHTML = '<div data-role="level-hint"><div class="level-hint">Vorschlag</div></div>';
  await Card.fillMoreHint(view.firstElementChild);
  t('„Bereit für mehr?“ nie neben dem Vorschlag zum Hochstufen', !view.querySelector('[data-role="onb-more"]'));
  view.innerHTML = '<div data-role="level-hint"></div>';
  await Card.fillMoreHint(view.firstElementChild);
  view.querySelector('[data-act="onb-more-dismiss"]')?.click();
  view.innerHTML = '<div data-role="level-hint"></div>';
  await Card.fillMoreHint(view.firstElementChild);
  t('„Bereit für mehr?“ weggeklickt bleibt weg (je Stufe und Gerät)', !view.querySelector('[data-role="onb-more"]'));
  Object.assign(replies, saved);
  delete replies.strom;
  st.invalidateSettings();
}

// Leere Seite der Zählerstände
{
  replies.settings = { ...replies.settings, active_utilities: ['pellets', 'wasser'] };
  replies.rows = [];
  const state = await import(JS('state.js'));
  state.invalidateSettings?.();
  const view = document.getElementById('view');
  const RE = await import(JS('views/readings-entry.js'));
  await RE.render(view, [], {});
  await tick(40);
  const cta = view.querySelector('[data-role="readings-empty-cta"]');
  t('Zählerstände leer: Knopf zur ersten AKTIVEN Art mit Zählerstand (Wasser, nicht Gas)', cta?.getAttribute('href') === '#/household/meters?art=wasser' && text(cta) === 'Zähler für Wasser anlegen', cta?.getAttribute('href'));
  t('Zählerstände leer: Grund und Hilfelink', text(view.querySelector('[data-role="readings-empty"] p')).includes('Für Wasser ist noch keiner angelegt') && !!view.querySelector('[data-role="readings-empty"] [data-role="empty-help"]'));
  t('Zählerstände: Pellets über Lieferungen, mit Weg dorthin', view.querySelector('[data-role="to-deliveries"]')?.getAttribute('href') === '#/utility/pellets');
  replies.settings = { ...replies.settings, active_utilities: ['pellets'] };
  state.invalidateSettings?.();
  await RE.render(view, [], {});
  await tick(40);
  t('Zählerstände nur mit Lieferarten: kein Knopf zum Zähler, der Weg zu den Lieferungen', !view.querySelector('[data-role="readings-empty-cta"]') && !!view.querySelector('[data-role="to-deliveries"]'));
  // v3.15.0 (Sichtung E84) — der Satz für sich, darunter je Art ein kleiner Knopf mit Symbol und kurzem Namen; der ganze
  // Weg steht im aria-label (bis dahin lange Knöpfe im Satz, die einzeln in die nächste Zeile rutschten)
  replies.settings = { ...replies.settings, active_utilities: ['heizoel', 'pellets', 'wasser'] };
  state.invalidateSettings?.();
  await RE.render(view, [], {});
  await tick(40);
  const hint = view.querySelector('[data-role="delivery-hint"]');
  const btns = [...(hint?.querySelectorAll('[data-role="to-deliveries"]') || [])];
  t('Zählerstände: Satz für sich, darunter die Arten nebeneinander', !!hint && hint.firstElementChild?.tagName === 'P' && !hint.firstElementChild.querySelector('a')
    && btns.length === 2 && btns.every(b => b.parentElement?.classList.contains('delivery-hint__arten')), hint?.innerHTML.replace(/\s+/g, ' ').slice(0, 200));
  t('Zählerstände: Knöpfe mit Symbol und kurzem Namen, der Weg im aria-label', btns.map(b => text(b)).join('|') === 'Heizöl|Holzpellets'
    && btns.every(b => b.querySelector('svg') && /^Zu den Lieferungen: /.test(b.getAttribute('aria-label') || '')), btns.map(b => `${text(b)} / ${b.getAttribute('aria-label')}`).join(' · '));
}


// v3.14.0 (O2+O3) — „Neu einrichten“ und „Neu anfangen“ überall getrennt benannt: die Karte der Einstellungen sagt, dass
// der Assistent nichts löscht (und, für Verwalter, wo das Löschen steht); der Gefahrenbereich nennt den Weg ohne Löschen
{
  levels.setSession(null);
  const Access = await import(JS('views/settings-access.js'));
  const Data = await import(JS('views/settings-data.js'));
  const box = document.createElement('div');
  box.innerHTML = Access.renderLevelCard(null);
  t('Für dich: Knopf „Neu einrichten“, darunter „Deine Werte bleiben“ und wo „Neu anfangen“ steht',
    text(box.querySelector('#btn-setup-wizard')) === 'Neu einrichten'
    && text(box.querySelector('[data-role="setup-restart-hint"]')) === 'Neu einrichten fragt Haushalt, Verbrauchsarten und Stufe noch einmal. Deine Werte bleiben. Werte löschen und von vorn beginnen: Daten und Sicherung → Neu anfangen.',
    text(box.querySelector('[data-role="setup-restart-hint"]')));
  levels.setSession({ mode: 'password', role: 'member', authenticated: true });
  box.innerHTML = Access.renderLevelCard(null);
  t('… Mitglieder: nur der Assistent (Neu anfangen dürfen sie nicht)', text(box.querySelector('[data-role="setup-restart-hint"]')) === 'Neu einrichten fragt Haushalt, Verbrauchsarten und Stufe noch einmal. Deine Werte bleiben.');
  levels.setSession(null);
  box.innerHTML = Data.renderResetCard({ demo_household: null });
  t('Gefahrenbereich: „Neu anfangen …“ und der Weg ohne Löschen', text(box.querySelector('#btn-reset')) === 'Neu anfangen …'
    && text(box.querySelector('[data-role="reset-wizard"]')).endsWith('Einstellungen → Für dich → Neu einrichten.'), text(box.querySelector('[data-role="reset-wizard"]')));
}

// ── v3.14.0 (O7) — Weniger Text, mehr Führung: Pfadleiste der Liste, Empfohlenes in der eigenen Stufe (D10), Neu einrichten
// aus der Liste (D16), ⓘ am Ort in Liste und Dialogen (D6), Grafik an jedem Knopf und Punkt (D7) ──────────────────────
console.log('O7 — Pfadleiste, Empfohlenes, Neu einrichten, ⓘ, Grafiken');
{
  const M = await import(JS('lib/onboarding-map.js'));
  const IT = await import(JS('components/info-toggle.js'));
  levels.setSession(null);
  const view = document.getElementById('view');
  const noIcon = (root) => [...root.querySelectorAll('button, a.btn')].filter(b => !b.querySelector('svg')).map(b => b.dataset.act || b.className).join(', ');
  const pathOf = (root) => [...root.querySelectorAll('[data-role="onb-path"] [data-station]')].map(li => `${li.dataset.station}:${li.dataset.state}`).join(' ');

  // D10 — Regeln: Messkonzept empfohlen (Wärmepumpe), aus Experte in die eigene Stufe geholt, gezählt wie bisher
  const f = facts({ active: ['strom'], meters: { strom: [{ id: 's1' }] }, readings: { s1: { count: 1 } }, settings: { setup_equipment: ['heat_pump'] } });
  const rB = S.deriveSteps(f, { level: 'beginner' });
  const rX = S.deriveSteps(f, { level: 'expert' });
  const shown = (r, g) => r.groups.find(x => x.id === g)?.items.map(i => i.id) || [];
  t('D10: Einsteiger — Messkonzept (empfohlen) steht in den Grundlagen, nicht zugeklappt unter Experte', shown(rB, 'basics').includes('concept')
    && !shown(rB, 'expert').includes('concept') && item(rB, 'concept')?.group === 'expert' && item(rB, 'concept')?.shownIn === 'basics', shown(rB, 'basics').join());
  t('D10: … zählt nicht zu den Grundlagen (gleiche Zahl wie ohne Verschieben, Server-Regel unverändert), ist nie „als Nächstes“',
    rB.basics.total === rX.basics.total && rB.basics.done === rX.basics.done && rB.groups.find(g => g.id === 'basics').total === rB.basics.total
    && rB.next?.id !== 'concept', `${JSON.stringify(rB.basics)} / ${JSON.stringify(rX.basics)}`);
  const rA = S.deriveSteps(f, { level: 'advanced' });
  t('D10: Erfahren — in der Gruppe Erfahren; Experte — an seinem Platz ohne Hinweis', shown(rA, 'advanced').includes('concept') && !item(rX, 'concept')?.shownIn
    && shown(rX, 'expert').includes('concept'));
  const fDone = facts({ ...f, active: f.active, meters: { strom: [{ id: 's1', obis: '1-0:1.8.0' }] }, settings: f.settings });
  const dDone = S.deriveSteps(fDone, { level: 'beginner' }).items.find(i => i.id === 'concept');
  const dPlain = S.deriveSteps(facts({ active: ['strom'], meters: { strom: [{ id: 's1' }] } }), { level: 'beginner' }).items.find(i => i.id === 'concept');
  t('D10: geschafft oder nicht empfohlen bleibt, wo es hingehört', !!dDone && !!dPlain && !dDone.shownIn && !dPlain.shownIn);
  view.innerHTML = O.stepsHtml({ ...rB, facts: { ...f, demo: null } }, { context: 'help' });
  const moved = view.querySelector('[data-group="basics"] [data-step="concept"]');
  t('D10: in der Liste mit Hinweis „gehört zu Experte“', text(moved?.querySelector('[data-role="belongs-to"]')) === 'gehört zu Experte' && moved?.dataset.from === 'expert'
    && !view.querySelector('[data-group="expert"] [data-step="concept"]'), text(moved));

  // D8 — Pfadleiste der Liste: Grundlagen → Erfahren → Experte, dieselbe Bauart wie im Assistenten
  t('Pfadleiste der Liste: Einsteiger mit offenen Grundlagen — Grundlagen jetzt, der Rest kommt', pathOf(view) === 'basics:now advanced:next expert:next'
    && view.querySelector('[data-role="onb-path"] [aria-current="step"]')?.dataset.station === 'basics'
    && view.querySelector('[data-role="onb-path"]')?.getAttribute('aria-label') === 'Stufen der Liste „Erste Schritte“'
    && text(view.querySelector('[data-station="basics"] .setup-path__name')) === 'Grundlagen' && !!view.querySelector('[data-station="basics"] use[href="#i-merker"]'), pathOf(view));
  const fFull = facts({ active: ['strom'], meters: { strom: [{ id: 's1' }] }, readings: { s1: { count: 2 } }, contracts: { strom: { count: 1, advance: true } } });
  const rFull = S.deriveSteps(fFull, { level: 'advanced' });
  view.innerHTML = O.stepsHtml({ ...rFull, facts: { ...fFull, demo: null } }, { context: 'help' });
  O.wireSteps(view);
  t('… Erfahren mit fertigen Grundlagen — Grundlagen erledigt (Knopf mit Haken), Erfahren jetzt', pathOf(view) === 'basics:done advanced:now expert:next'
    && !!view.querySelector('[data-station="basics"] button[data-act="onb-station"] use[href="#i-haken"]'), pathOf(view));
  view.querySelector('[data-station="basics"] button')?.click();
  await tick();
  t('… erledigte Stufe antippen führt zu ihrer Gruppe (Fokus auf dem Titel)', document.activeElement === view.querySelector('[data-group="basics"] .onb-group__title'));
  const rOpen = S.deriveSteps(f, { level: 'advanced' });
  view.innerHTML = O.stepsHtml({ ...rOpen, facts: { ...f, demo: null } }, { context: 'help' });
  t('… Erfahren mit offenen Grundlagen — Grundlagen „offen“ (nicht erledigt, kein Knopf), als Text für Bildschirmleser', pathOf(view) === 'basics:open advanced:now expert:next'
    && !view.querySelector('[data-station="basics"] button') && text(view.querySelector('[data-station="basics"] .sr-only')) === 'Grundlagen, offen', pathOf(view));
  view.innerHTML = O.stepsHtml({ ...rOpen, facts: { ...f, demo: null } }, { context: 'dashboard', only: ['restore'] });
  t('… nur „Wieder in Betrieb“: keine Pfadleiste', !view.querySelector('[data-role="onb-path"]'));

  // D7 — jeder Knopf und jeder Punkt mit Grafik (Liste in allen Lagen, Dialoge)
  const src = readFileSync(join(ROOT, 'public/js/lib/onboarding-steps.js'), 'utf8');
  const itemIds = [...new Set([...src.matchAll(/\bid: '([a-zA-Z]+)'/g), ...src.matchAll(/put\('\w+', '([a-zA-Z]+)'/g)].map(m => m[1]))];
  t('Grafik je Punkt: jeder Punkt der Liste hat eine in der Karte (LIST_ICONS)', itemIds.length >= 20 && itemIds.every(id => M.LIST_ICONS[id]), itemIds.filter(id => !M.LIST_ICONS[id]).join());
  const lists = [];
  for (const [res, opts, fx] of [[rB, { context: 'help' }, f], [rFull, { context: 'dashboard' }, fFull], [rB, { context: 'dialog', admin: false }, f],
    [{ ...rB, more: { level: 'advanced' } }, { context: 'help' }, { ...f, demo: { persona: 'mieterin' } }]]) {
    view.innerHTML = O.stepsHtml({ ...res, facts: { ...fx, demo: fx.demo || null } }, opts) + O.moreHtml({ level: 'advanced' }, { dismiss: true });
    lists.push(noIcon(view));
    const bad = [...view.querySelectorAll('li[data-step]')].filter(li => !li.querySelector(`.onb-item__icon`) || li.querySelector('.onb-item__icon use')?.getAttribute('href') !== `#i-${M.LIST_ICONS[li.dataset.step]}`);
    if (bad.length) lists.push(`Punkt ohne Grafik: ${bad.map(li => li.dataset.step).join()}`);
  }
  t('Grafik an jedem Knopf der Liste (Verwalter, Mitglied, Beispielhaushalt, Dialog, „Bereit für mehr?“) und an jedem Punkt', lists.every(x => !x), lists.filter(Boolean).join(' | '));
  t('… Titel des Punkts bleibt der Text des Links', text(view.querySelector('[data-step="household"] a')) === 'Verbrauchsarten und Zähler');

  // D16 — Neu einrichten aus der Liste
  view.innerHTML = O.stepsHtml({ ...rB, facts: { ...f, demo: null } }, { context: 'help' });
  O.wireSteps(view);
  const again = view.querySelector('[data-act="onb-restart"]');
  t('D16: im Fuß der Liste „Neu einrichten“ (mit Grafik), daneben „Neu anfangen“', text(again) === 'Neu einrichten' && !!again?.querySelector('use[href="#i-neustart"]')
    && !!view.querySelector('[data-act="onb-reset"] use[href="#i-eimer"]'));
  again?.click();
  let wiz = null;
  for (let i = 0; i < 40 && !wiz; i++) { await tick(); wiz = document.querySelector('#modal-root .modal [data-role="setup-body"]'); }
  t('D16: … öffnet den Einrichtungsassistenten', !!wiz && text(document.querySelector('#modal-root .modal .modal__title')) === 'Einrichten');
  while (document.querySelector('#modal-root .modal')) { document.querySelector('#modal-root .modal .modal__close')?.click(); await tick(); }
  levels.setSession({ mode: 'password', role: 'member', authenticated: true });
  view.innerHTML = O.stepsHtml({ ...rB, facts: { ...f, demo: null } }, { context: 'help', admin: false });
  t('D16: Mitglieder: „Meine Einstellungen“, kein Neu anfangen', text(view.querySelector('[data-act="onb-restart"]')) === 'Meine Einstellungen' && !view.querySelector('[data-act="onb-reset"]'));
  levels.setSession(null);

  // D6 — die Komponente ⓘ am Ort
  const it1 = IT.infoToggle('o7-probe', 'Begriff', '<p>Die Erklärung.</p>', { role: 'probe' });
  view.innerHTML = `<p>Frage${it1.button}</p>${it1.body}`;
  const btn = () => view.querySelector('[data-info-toggle]');
  const box = () => view.querySelector('#o7-probe');
  t('ⓘ: Knopf mit Namen, aria-expanded und aria-controls, Bereich zu (im Dokument)', btn()?.getAttribute('aria-expanded') === 'false' && btn()?.getAttribute('aria-controls') === 'o7-probe'
    && btn()?.getAttribute('aria-label') === 'Erklärung: Begriff' && box()?.hidden === true && box()?.dataset.role === 'probe' && text(box()) === 'Die Erklärung.' && text(view.querySelector('p')) === 'Frage');
  btn().click();
  t('ⓘ: Klick klappt am Ort auf', btn().getAttribute('aria-expanded') === 'true' && box().hidden === false);
  view.innerHTML = `<p>Frage${IT.infoToggle('o7-probe', 'Begriff', '<p>Die Erklärung.</p>').button}</p>${IT.infoToggle('o7-probe', 'Begriff', '<p>Die Erklärung.</p>').body}`;
  t('ⓘ: neu gezeichnet bleibt offen, was offen war', btn().getAttribute('aria-expanded') === 'true' && box().hidden === false);
  let below = 0;
  const count = (e) => { if (e.key === 'Escape') below++; };
  document.addEventListener('keydown', count);
  btn().dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  document.removeEventListener('keydown', count);
  t('ⓘ: Escape am Knopf klappt zu, Fokus bleibt, der Dialog darunter merkt nichts', btn().getAttribute('aria-expanded') === 'false' && box().hidden === true
    && document.activeElement === btn() && below === 0);
  btn().dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  t('ⓘ: Escape bei geschlossener Erklärung bleibt beim Dialog', btn().getAttribute('aria-expanded') === 'false');
  // Fokus woanders (auch Safari nach dem Mausklick, es fokussiert Knöpfe dabei nicht): Escape gilt dem Dialog wie überall
  // (Regel „Escape schließt den obersten Dialog“, a11y), die Erklärung bleibt offen
  const it3 = IT.infoToggle('o7-probe-3', 'Begriff', '<p>x</p>');
  view.innerHTML = `${it3.button}${it3.body}<input id="o7-elsewhere">`;
  view.querySelector('[data-info-toggle]').click();
  view.querySelector('#o7-elsewhere').focus();
  let below3 = 0;
  const count3 = (e) => { if (e.key === 'Escape') below3++; };
  document.addEventListener('keydown', count3);
  view.querySelector('#o7-elsewhere').dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  document.removeEventListener('keydown', count3);
  t('ⓘ: Fokus woanders — Escape erreicht den Dialog (er schließt), die Erklärung bleibt offen', below3 === 1
    && view.querySelector('[data-info-toggle]').getAttribute('aria-expanded') === 'true', String(below3));
  // … aber nur im selben Dialog: eine offene Erklärung im Dialog darunter hält das Schließen des obersten nicht auf (a11y)
  const it4 = IT.infoToggle('o7-probe-4', 'Unten', '<p>x</p>');
  view.innerHTML = `<div class="modal" id="o7-lower">${it4.button}${it4.body}</div><div class="modal" id="o7-upper"><input id="o7-top"></div>`;
  view.querySelector('#o7-lower [data-info-toggle]').click();
  view.querySelector('#o7-top').focus();
  let below4 = 0;
  const count4 = (e) => { if (e.key === 'Escape') below4++; };
  document.addEventListener('keydown', count4);
  view.querySelector('#o7-top').dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  document.removeEventListener('keydown', count4);
  t('ⓘ: Escape im obersten Dialog schließt ihn, auch wenn darunter eine Erklärung offen ist', below4 === 1
    && view.querySelector('#o7-lower [data-info-toggle]').getAttribute('aria-expanded') === 'true', String(below4));
  const it2 = IT.infoToggle('o7-probe-2', 'KI', '<p>x</p>', { label: 'Später: KI fragen (experimentell)' });
  view.innerHTML = it2.button + it2.body;
  t('ⓘ mit sichtbarem Text: der Text ist der Name, Grafik davor', text(view.querySelector('button')) === 'Später: KI fragen (experimentell)' && !view.querySelector('button').hasAttribute('aria-label')
    && !!view.querySelector('button use[href="#i-info"]'));

  // D7 an den gleichnamigen Einstiegen außerhalb der Liste: Für dich (Neu einrichten), Daten und Sicherung (Neu anfangen,
  // Beispielhaushalt verlassen und ansehen, Sicherung einspielen)
  const AccessV = await import(JS('views/settings-access.js'));
  const DataV = await import(JS('views/settings-data.js'));
  view.innerHTML = AccessV.renderLevelCard(null) + DataV.renderResetCard({ demo_household: { persona: 'mieterin' } }, true);
  t('Grafik auch an „Neu einrichten“ (Für dich), „Neu anfangen …“ und „Beispielhaushalt verlassen“ (Daten und Sicherung)',
    !!view.querySelector('#btn-setup-wizard use[href="#i-neustart"]') && !!view.querySelector('#btn-reset use[href="#i-eimer"]')
    && !!view.querySelector('[data-act="leave-demo"] use[href="#i-tuer"]') && text(view.querySelector('#btn-setup-wizard')) === 'Neu einrichten');
  const dataSrc = readFileSync(join(ROOT, 'public/js/views/settings-data.js'), 'utf8');
  const helpSrc = readFileSync(join(ROOT, 'public/js/views/help.js'), 'utf8');
  t('… und an „Beispielhaushalt ansehen“ (Hilfe, Daten und Sicherung) und „Sicherung einspielen“', /id="btn-demo">\$\{icon\('suche'/.test(dataSrc)
    && /id="btn-import">\$\{icon\('diskette'/.test(dataSrc) && /data-act="try-example">\$\{icon\('suche'/.test(helpSrc));

  // D6 + D7 in den Dialogen „Neu anfangen“ und „Beispielhaushalt verlassen“: Folgen sichtbar, Hintergrund hinter ⓘ
  const p1 = Reset.openHouseholdReset({ reload: false });
  await tick();
  let m = document.querySelector('#modal-root .modal');
  const tgR = m?.querySelector('.onb-intro [data-info-toggle]');
  const bodyR = tgR ? document.getElementById(tgR.getAttribute('aria-controls')) : null;
  t('Neu anfangen: was geht und bleibt sichtbar; Sicherung und Weg ohne Löschen hinter ⓘ an der Einleitung', !!tgR && bodyR?.hidden === true
    && !!bodyR.querySelector('[data-role="reset-backup"]') && !!bodyR.querySelector('[data-role="reset-wizard"]')
    && !m.querySelector('[data-role="reset-gone"]').closest('[hidden]') && !m.querySelector('[data-role="reset-kept"]').closest('[hidden]'));
  t('Neu anfangen: jeder Knopf mit Grafik (Behalten: Schild, Neu anfangen: Eimer)', !noIcon(m) && !!m.querySelector('[data-act="keep"] use[href="#i-schild"]')
    && !!m.querySelector('[data-act="reset"] use[href="#i-eimer"]'), noIcon(m));
  m.querySelector('[data-act="keep"]').click();
  await p1;
  const p2 = Leave.openDemoLeave({ reload: false });
  await tick();
  m = document.querySelector('#modal-root .modal');
  const tgL = m?.querySelector('.onb-intro [data-info-toggle]');
  t('Verlassen: Folgen sichtbar, Sicherung hinter ⓘ an der Einleitung', !!tgL && document.getElementById(tgL.getAttribute('aria-controls'))?.hidden === true
    && !!document.getElementById(tgL.getAttribute('aria-controls')).querySelector('[data-role="leave-backup"]') && !m.querySelector('[data-role="leave-gone"]').closest('[hidden]'));
  t('Verlassen: jeder Knopf mit Grafik (Bleiben, Jetzt mein Haus einrichten, Verlassen: Tür)', !noIcon(m) && !!m.querySelector('[data-act="leave"] use[href="#i-tuer"]'), noIcon(m));
  m.querySelector('[data-act="stay"]').click();
  await p2;
  const parentDeps = replies.dependents;
  t('Zähler mit Unterzählern: „Schließen“ mit Grafik', await (async () => {
    const p = Del.deleteMeterFlow({ key: 'strom' }, { id: 's1', name: 'Hauptzähler' });
    await tick();
    const mm = document.querySelector('#modal-root .modal');
    const ok = !!mm && !noIcon(mm) && !!mm.querySelector('[data-act="keep"] use[href="#i-kreuz"]');
    mm?.querySelector('[data-act="keep"]')?.click();
    await p;
    return ok;
  })());
  replies.dependents = { ...parentDeps, counts: { ...parentDeps.counts, sub_meters: 0 }, deletable_with_data: true };
  const p3 = Del.deleteMeterFlow({ key: 'strom' }, { id: 's1', name: 'Hauptzähler' });
  await tick();
  m = document.querySelector('#modal-root .modal');
  t('Zähler samt Daten löschen: jeder Knopf mit Grafik (Behalten: Schild, löschen: Eimer)', !!m && !noIcon(m) && !!m.querySelector('[data-act="with-data"] use[href="#i-eimer"]')
    && !!m.querySelector('[data-act="keep"] use[href="#i-schild"]'), m ? noIcon(m) : 'kein Dialog');
  m?.querySelector('[data-act="keep"]')?.click();
  await p3;
  replies.dependents = parentDeps;
}

// v3.15.0 (Feinschliff F4, E76 R5) — Karte „Erste Schritte“ auf der Übersicht: Fortschritt und nächster Schritt sichtbar,
// die ganze Liste im einen Aufklapper, beim ersten Aufruf zu
{
  const Card = await import(JS('components/onboarding-card.js'));
  levels.setSession(null);
  localStorage.removeItem('et.fold.onboarding-card');
  const res = await O.loadSteps({ full: true });
  const box = document.createElement('div');
  box.innerHTML = Card.foldedStepsHtml(res);
  const fold = box.querySelector('.fold.onb-card__all');
  const next = box.querySelector('[data-role="onb-next-step"]');
  t('Erste Schritte: der nächste Schritt sichtbar, als einziger Knopf, vor der Liste', !!res.next && !!next && next.querySelectorAll('li').length === 1
    && next.querySelector('li')?.dataset.status === 'next' && box.querySelectorAll('.onb-next').length === 1 && !!next.querySelector('.onb-next')
    && box.querySelectorAll('[data-status="next"]').length === 1
    && next.compareDocumentPosition(fold) === 4, text(next));
  t('Erste Schritte: alle Schritte im Aufklapper, beim ersten Aufruf zu, gemerkt je Gerät', !!fold && !fold.classList.contains('fold--open')
    && fold.querySelector(':scope > .fold__body').hidden && fold.dataset.foldKey === 'et.fold.onboarding-card'
    && fold.querySelectorAll('.setup-list li').length >= 3 && text(fold.querySelector('.fold__title')) === tr('onboarding.allSteps'));
  localStorage.setItem('et.fold.onboarding-card', '1');
  box.innerHTML = Card.foldedStepsHtml(res);
  t('Erste Schritte: offen gemerkt bleibt offen', box.querySelector('.fold.onb-card__all')?.classList.contains('fold--open'));
  localStorage.removeItem('et.fold.onboarding-card');
  // v3.15.0 (Feinschliff F6, A5-25) — die ganze Liste nach den Grundlagen fragt Zähler, Ablesungen und Verträge nicht noch einmal
  const basics = await O.loadSteps({ full: false });
  calls.length = 0;
  const full = await O.loadSteps({ full: true, base: basics });
  const again = calls.filter(c => /\/api\/(meters-overview|readings-overview|utility\/[a-z_]+\/contracts)(\?|$)/.test(c.url)).map(c => c.url);
  t('Übersicht: ganze Liste nach den Grundlagen ohne zweite Abfrage von Zählern, Ablesungen und Verträgen', again.length === 0
    && JSON.stringify(full.facts.meters) === JSON.stringify(basics.facts.meters) && JSON.stringify(full.facts.contracts) === JSON.stringify(basics.facts.contracts), again.join(' '));
  calls.length = 0;
  await O.loadSteps({ full: true });
  t('… ohne Grundlagen fragt sie wie bisher', calls.some(c => /\/api\/meters-overview/.test(c.url)));
}

console.log(`\nonboarding: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
