// =====================================================================
// v3.14.0 (Onboarding O5) — Szenario U1: neues leeres Haus mit Strom, Wasser und Holzpellets, wie ein Nutzer.
//
//   node tests/usecase-u1.test.mjs
//
// Echter Server mit leerem Datenordner, die echte App (tests/usecase-app.mjs): der Startbildschirm kommt beim
// Erststart von selbst → „Mein Haus einrichten“ (Haus, Wasser, Pellets mit Tank, von Hand) → genau drei Zähler →
// Übersicht mit der Liste „Erste Schritte“ (Grundlagen, als Nächstes der erste Stand Strom) → erste Stände in der
// Erfassung und die erste Lieferung im Formular → die Punkte haken sich ab, der Kopf-Hinweis zählt hoch → zweiter
// Stand → der Verbrauch steht auf der Seite Strom. Dazu ein Durchlauf als Mitglied (keine Zähler, keine Wege der
// Verwalter). Die Einzelheiten des Assistenten prüfen tests/setup-wizard.test.mjs und der U1-Block in
// tests/browser-render.test.mjs, die Regeln der Liste tests/onboarding.test.mjs.
// =====================================================================
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { t, txt, sleep, scenario, finish, startServer, openApp, daysAgo, wizardAt, ROOT } from './usecase-app.mjs';

/**
 * Einrichten im neuen Haus: Haus, Strom (vorgewählt), Wasser, Pellets mit Tank, „Mein Haus einrichten“, keine Daten,
 * von Hand. v3.14.0 (O6) — in der neuen Reihenfolge der Stationen (Sprache → Mein Zuhause → Ansehen oder einrichten →
 * Daten → Stufe → Fertig).
 */
async function setUpHouse(app, { capacity = '6000', initial = '2000', heating = 'pellets', earlier = null } = {}) {
  await app.click(app.q('[data-act="next"]'));                                     // Sprache
  await app.click(app.q('input[name="setup-home"][value="house"]'));
  await app.click(app.q('[data-act="next"]'));                                     // Wie wohnst du?
  await app.click(app.q('input[name="setup-water"]'));
  await app.click(app.q(`input[name="setup-heating"][value="${heating}"]`));
  app.type(app.q(`#setup-tank-capacity-${heating}`), capacity);
  app.type(app.q(`#setup-tank-initial-${heating}`), initial);
  // v3.14.0 (Tor) — Bestand an einem früheren Tag (freiwillig); mit `bad` erst ein Tag, den der Assistent abweist (was er
  // dann zeigt, steht danach in `earlier.refused`)
  if (earlier) { app.type(app.q(`#setup-tank-earlierStock-${heating}`), earlier.stock); app.type(app.q(`#setup-tank-earlierDate-${heating}`), earlier.bad || earlier.date); }
  await app.click(app.q('[data-act="next"]'));                                     // Womit?
  if (earlier?.bad) {
    const f = app.q(`#setup-tank-earlierDate-${heating}`);
    earlier.refused = { step: wizardAt(app), invalid: f?.getAttribute('aria-invalid') === 'true', msg: txt(app.q(`#setup-tank-earlierDate-${heating}-msg`)) };
    app.type(app.q(`#setup-tank-earlierDate-${heating}`), earlier.date);
    await app.click(app.q('[data-act="next"]'));                                   // Womit? (jetzt mit gültigem Tag)
  }
  await app.click(app.q('input[name="setup-look"][value="setup"]'));
  await app.click(app.q('[data-act="next"]'));                                     // Ansehen oder einrichten
  await app.click(app.q('input[name="setup-source"][value="none"]'));
  await app.click(app.q('[data-act="next"]'));                                     // Hast du schon Daten?
  await app.click(app.q('[data-act="next"]'));                                     // Wie kommen neue Werte dazu? (von Hand)
  await app.click(app.q('[data-act="next"]'));                                     // Stufe (Vorschlag)
  const summary = txt(app.q('[data-role="setup-summary-meters"]'));
  await app.click(app.q('[data-act="next"]'));                                     // Einrichten
  await app.until(() => !app.modal());
  return summary;
}

/** Stände in der Erfassung eintragen (ein Datum für alle) und speichern; liefert die Vorschau je Karte vor dem Speichern. */
async function enterReadings(app, date, values) {
  await app.go('#/zaehlerstaende');
  const list = await app.until(() => app.$('#view [data-role="list"] [data-role="counter"]') && app.$('#view [data-role="list"]'));
  if (!list) throw new Error('Erfassung ohne Zähler: ' + txt(app.view()).slice(0, 200));
  app.type(app.$('[data-role="global-date"]', list), date);
  for (const [utility, value] of Object.entries(values)) {
    const card = app.$(`.reading-card[data-utility="${utility}"]`, list);
    if (!card) throw new Error(`keine Karte für ${utility}`);
    app.type(app.$('[data-role="counter"]', card), String(value));
  }
  await app.settle();
  const previews = Object.fromEntries(Object.keys(values).map(u => [u, txt(app.$(`.reading-card[data-utility="${u}"] [data-role="preview"]`, list))]));
  await app.click(app.$('#view [data-action="save-all"]'));
  // eine Rückfrage der Plausibilität (falls sie kommt) bestätigen wie ein Nutzer, der seinen Stand kennt
  const ask = await app.until(() => app.modal(), 600);
  if (ask) await app.click(ask.querySelector('.btn--primary') || ask.querySelector('[data-act="confirm"]'));
  await app.settle();
  return previews;
}

await scenario('U1 leeres Haus: Strom, Wasser, Pellets', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  // v3.14.0 (O6) — umbenannt (bis dahin „der Startbildschirm kommt von selbst, drei Wege“): im neuen Haus beginnt der
  // Assistent von selbst bei „Sprache“; die drei Wege stehen in Station 3 „Ansehen oder einrichten“
  await app.until(() => wizardAt(app) === 'region');
  t('U1: Erststart: der Assistent kommt von selbst und beginnt bei „Sprache“, klein „Sicherung einspielen“', wizardAt(app) === 'region'
    && txt(app.q('[data-role="progress"]')) === 'Schritt 1 von 6 · Sprache' && !!app.q('[data-role="start-more"] [data-act="restore"]'),
    txt(app.q('[data-role="progress"]')));

  const summary = await setUpHouse(app);
  t('U1: der Assistent kündigt genau drei Zähler an', summary === '3 neue Zähler: Strom, Wasser, Holzpellets mit Tank', summary);
  const ov = await srv.api('GET', '/api/meters-overview');
  const meters = Object.fromEntries(ov.utilities.filter(u => u.meters.length).map(u => [u.utility, u.meters]));
  const tank = (await srv.api('GET', '/api/utility/pellets/meters'))[0] || {};
  t('U1: genau drei Zähler, der Tank mit Größe und Bestand', Object.keys(meters).sort().join() === 'pellets,strom,wasser'
    && Object.values(meters).every(l => l.length === 1) && Number(tank.capacity) === 6000 && Number(tank.initial_stock) === 2000,
    JSON.stringify(Object.fromEntries(Object.entries(meters).map(([k, l]) => [k, l.length]))));

  // Übersicht: die Liste „Erste Schritte“ als Karte, als Nächstes der erste Stand Strom
  const card = await app.until(() => app.$('#view [data-role="onboarding-card"] [data-role="onboarding"]') && app.$('#view [data-role="onboarding-card"]'));
  t('U1: Übersicht mit der Liste „Erste Schritte“: Grundlagen, Einrichtung 1 von 7', txt(app.$('[data-role="onb-progress"]', card)) === 'Einrichtung 1 von 7'
    && app.step(card, 'household')?.dataset.status === 'done', app.steps(card).join(' '));
  const nextItem = app.$('[data-status="next"]', card);
  t('U1: … als Nächstes der erste Stand Strom (genau ein Punkt)', nextItem?.dataset.step === 'firstReading' && nextItem.dataset.utility === 'strom'
    && app.$$('[data-status="next"]', card).length === 1, app.steps(card).join(' '));
  t('U1: … Holzpellets: offen ist die erste Lieferung', app.step(card, 'delivery', 'pellets')?.dataset.status === 'open');
  t('U1: Hauszustand „Einrichtung 1 von 7“', app.chip() === 'Einrichtung 1 von 7', app.chip());
  // v3.14.0 (O6) — der Server zählt die Grundlagen wie die Liste (household_state, HouseholdService::basicsFrom über basicsFacts)
  { const hs = (await srv.api('GET', '/api/settings')).household_state;
    t('U1: der Server zählt dieselben Grundlagen (1 von 7)', hs?.basics_done === 1 && hs?.basics_total === 7, JSON.stringify(hs)); }

  // erster Stand: über den Punkt der Liste zur Erfassung
  t('U1: der Punkt „als Nächstes“ führt zur Erfassung', nextItem?.querySelector('a')?.getAttribute('href') === '#/zaehlerstaende');
  await enterReadings(app, daysAgo(40), { strom: 1000, wasser: 50 });
  t('U1: erste Stände gespeichert (Strom, Wasser)', (await srv.api('GET', '/api/utility/strom/readings')).length === 1
    && (await srv.api('GET', '/api/utility/wasser/readings')).length === 1);

  // erste Lieferung: über den Punkt der Liste zur Seite Holzpellets, Formular „Neue Lieferung“
  await app.go('#/');
  const card2 = await app.until(() => app.$('#view [data-role="onboarding-card"] [data-step="delivery"]') && app.$('#view [data-role="onboarding-card"]'));
  t('U1: nach den ersten Ständen: beide geschafft, als Nächstes der zweite Stand oder die Lieferung',
    app.step(card2, 'firstReading', 'strom')?.dataset.status === 'done' && app.step(card2, 'firstReading', 'wasser')?.dataset.status === 'done'
    && ['delivery', 'secondReading'].includes(app.$('[data-status="next"]', card2)?.dataset.step), app.steps(card2).join(' '));
  await app.go(app.step(card2, 'delivery', 'pellets').querySelector('a').getAttribute('href'));
  await app.click(app.$('#view #btn-new-delivery') || app.$('#view #header-new-delivery'));
  const dm = await app.until(() => app.q('#delivery-form'));
  // v3.14.0 — liegt der Tag vor dem Start des Tanks (hier: heute angelegt), sagt das Formular am Datum, dass die Lieferung im
  // Anfangsbestand steckt und nicht für den Verbrauch zählt; gespeichert wird trotzdem
  const before = () => app.q('[data-role="delivery-before-start"]');
  const todayHidden = !!before() && before().hidden === true;
  app.type(app.q('#df-date'), daysAgo(20));
  t('U1: Lieferung vor dem Start des Tanks: Hinweis am Datum (Anfangsbestand, zählt nicht für den Verbrauch), mit heute keiner',
    todayHidden && before()?.hidden === false && /Anfangsbestand/.test(txt(before())) && /Verbrauch/.test(txt(before()))
    && app.q('#df-date')?.getAttribute('aria-describedby')?.includes(before().id), txt(before()));
  app.type(app.q('#df-quantity'), '2000');
  app.type(app.q('#df-total'), '700');
  app.formNames(app.q('#delivery-form'));
  await app.click(app.q('[data-act="save"]'));
  await app.until(() => !app.q('#delivery-form'));
  t('U1: erste Lieferung über das Formular gespeichert', !!dm && (await srv.api('GET', '/api/utility/pellets/deliveries')).length === 1);

  // die Liste hakt ab, der Kopf-Hinweis zählt hoch (neu gezählt nach einer Navigation, höchstens alle 4 s)
  await sleep(4100);
  await app.go('#/');
  const card3 = await app.until(() => app.$('#view [data-role="onboarding-card"] [data-step="delivery"]') && app.$('#view [data-role="onboarding-card"]'));
  // v3.14.0 (Tor) — umbenannt (bis dahin „… als Nächstes der zweite Stand“, 4 von 7): Die ersten Stände sind 40 Tage alt,
  // die Ablesung ist erst nach 45 Tagen fällig („Warnung nach“, Vorgabe) — bis dahin wartet der zweite Stand und zählt.
  // v3.14.0 (Tor) — der Tank beginnt heute (ohne Bestand an einem früheren Tag), die letzte Lieferung liegt davor und steckt
  // im Anfangsbestand: Es gibt noch keinen Verbrauch, „Tank und erste Lieferung“ wartet auf den nächsten Peilstand und zählt
  // (bis dahin „geschafft“, obwohl die Rechnung die Lieferung nicht nutzte)
  const dl = app.step(card3, 'delivery', 'pellets');
  t('U1: Lieferung eingetragen, der Tank wartet auf den nächsten Peilstand (frühestens 14 Tage nach dem Start), der zweite Stand wartet, als Nächstes der Preis für Strom',
    dl?.dataset.status === 'waiting' && /ab dem nächsten Peilstand, frühestens am .*, 14 Tage nach dem Start des Tanks/.test(txt(dl))
    && !!dl.querySelector('[data-act="onb-remind"]') && app.step(card3, 'secondReading')?.dataset.status === 'waiting'
    && app.$('[data-status="next"]', card3)?.dataset.step === 'contract' && app.$('[data-status="next"]', card3)?.dataset.utility === 'strom',
    `${app.steps(card3).join(' ')} · ${txt(dl)}`);
  t('U1: Hauszustand zählt hoch: Einrichtung 5 von 7', app.chip() === 'Einrichtung 5 von 7', app.chip());
  // v3.14.0 (O6) — der Server zählt die Grundlagen wie die Liste (household_state, HouseholdService::basicsFrom über basicsFacts)
  { const hs = (await srv.api('GET', '/api/settings')).household_state;
    t('U1: der Server zählt dieselben Grundlagen (5 von 7)', hs?.basics_done === 5 && hs?.basics_total === 7, JSON.stringify(hs)); }

  // zweiter Stand → Verbrauch
  const pv = await enterReadings(app, daysAgo(5), { strom: 1300, wasser: 53 });
  t('U1: beim zweiten Stand zeigt die Erfassung den Verbrauch seit dem ersten (+300 kWh, +3 m³)', /^\+300 kWh seit letztem Stand/.test(pv.strom)
    && /^\+3 m³ seit letztem Stand/.test(pv.wasser), JSON.stringify(pv));
  const months = (await srv.api('GET', '/api/utility/strom/consumption')).monthly_total || [];
  t('U1: der Server rechnet 300 kWh Verbrauch (alle Monate)', Math.round(months.reduce((n, m) => n + (Number(m.kwh) || 0), 0)) === 300,
    JSON.stringify(months.map(m => [m.ym, m.kwh])));
  await app.go('#/utility/strom');
  // die Kachel zeigt das Jahr der Seite; um den Jahreswechsel liegt nur ein Teil (oder nichts) darin, dieselbe Rechnung wie der Server
  const v = txt(app.view());
  const tile = /Verbrauch (\d{4}) ([\d.]+(?:,\d+)?) kWh/.exec(v);
  const inYear = (y) => Math.round(months.filter(m => String(m.ym || '').startsWith(`${y}-`)).reduce((n, m) => n + (Number(m.kwh) || 0), 0));
  t('U1: die Seite Strom zeigt den Verbrauch ihres Jahres wie der Server', tile ? Number(tile[2].replace(/\./g, '').replace(',', '.')) === inYear(tile[1])
    : !months.some(m => (Number(m.kwh) || 0) > 0 && String(m.ym || '').startsWith(`${new Date().getFullYear()}-`)), tile ? `${tile[0]} · Server ${inYear(tile[1])}` : v.slice(0, 300));
  app = await app.reload();
  await app.go('#/');
  const card4 = await app.until(() => app.$('#view [data-role="onboarding-card"] [data-step="secondReading"]') && app.$('#view [data-role="onboarding-card"]'));
  t('U1: zweiter Stand geschafft, als Nächstes der Preis für Strom', app.step(card4, 'secondReading')?.dataset.status === 'done'
    && app.$('[data-status="next"]', card4)?.dataset.step === 'contract' && app.$('[data-status="next"]', card4)?.dataset.utility === 'strom', app.steps(card4).join(' '));
  t('U1: Hauszustand Einrichtung 5 von 7', app.chip() === 'Einrichtung 5 von 7', app.chip());
  // v3.14.0 (O6) — der Server zählt die Grundlagen wie die Liste (household_state, HouseholdService::basicsFrom über basicsFacts)
  { const hs = (await srv.api('GET', '/api/settings')).household_state;
    t('U1: der Server zählt dieselben Grundlagen (5 von 7)', hs?.basics_done === 5 && hs?.basics_total === 7, JSON.stringify(hs)); }
});

// v3.14.0 (O6, D19) — umbenannt (bis dahin „U1 als Mitglied: einrichten ohne Zähler …“): ein Haus richtet der Verwalter
// ein; ein Mitglied bekommt nie von selbst einen Assistenten und öffnet unter Einstellungen → Für dich „Meine
// Einstellungen“ mit Sprache und Stufe
await scenario('U1 als Mitglied: kein Assistent von selbst, „Meine Einstellungen“ nur mit Sprache und Stufe', async () => {
  const srv = await startServer({ proxy: true });
  let app = await openApp(srv, '#/', { person: 'Mitglied' });
  const role = (await srv.api('GET', '/api/session', undefined, { as: 'Mitglied' }))?.user?.role;
  await sleep(600); await app.settle();
  t('U1 Mitglied: im neuen Haus kein Assistent von selbst', role === 'member' && !wizardAt(app) && !app.modal(), `${role} · ${wizardAt(app)}`);
  // v3.14.0 — im neuen Haus: das Willkommen nennt keinen Beispielhaushalt (den Knopf dafür hat das Mitglied nicht), und die
  // Karte des Hauszustands zeigt unter „Das übernimmt eine Person mit Verwalterrechten“ keinen Knopf „Als Nächstes“
  const welcome = txt(app.$('#view .dash-welcome__text'));
  t('U1 Mitglied: das Willkommen nennt keinen Beispielhaushalt, kein Knopf dafür', !!welcome && !/Beispielhaushalt/.test(welcome)
    && !app.$('#view [data-action="demo"]'), welcome);
  // v3.14.0 — das Haus richtet die Verwaltung ein: auch das Willkommen zeigt dem Mitglied keinen Hauptknopf „Als Nächstes“
  const nextBtn = app.$('#view [data-role="welcome-next"]');
  t('U1 Mitglied: im neuen Haus kein Hauptknopf „Als Nächstes“ im Willkommen', !!welcome && (!nextBtn || nextBtn.hidden), txt(nextBtn));
  await app.click(app.$('#household-state'));
  await app.until(() => app.q('[data-role="hs-card"]') && !app.q('[data-role="hs-loading"]'));
  await app.settle();
  const hsActs = app.$$('[data-act]', app.q('[data-role="hs-card"]')).map(b => b.dataset.act).join(' ');
  t('U1 Mitglied: Karte des Hauszustands im neuen Haus nur mit „Wo bin ich?“', hsActs === 'hs-where', hsActs);
  await app.click(app.q('[data-act="close"]'));
  await app.go('#/settings/general');
  const btn = await app.until(() => app.$('#btn-setup-wizard'));
  t('U1 Mitglied: der Knopf heißt „Meine Einstellungen“', txt(btn) === 'Meine Einstellungen', txt(btn));
  await app.click(btn);
  await app.until(() => wizardAt(app) === 'region');
  t('U1 Mitglied: Sprache ohne Land, Schritt 1 von 2, keine Wege der Verwalter', !app.q('#setup-country') && !app.q('[data-role="start-more"]')
    && txt(app.q('[data-role="progress"]')) === 'Schritt 1 von 2 · Sprache', txt(app.q('[data-role="progress"]')));
  await app.click(app.q('[data-act="next"]'));
  t('U1 Mitglied: dann die Stufe, „Speichern“', wizardAt(app) === 'level' && txt(app.q('[data-act="next"]')) === 'Speichern', txt(app.q('[data-act="next"]')));
  await app.click(app.q('input[name="setup-level"][value="advanced"]'));
  await app.click(app.q('[data-act="next"]'));
  await app.until(() => !app.modal());
  const ov = await srv.api('GET', '/api/meters-overview');
  const s = await srv.api('GET', '/api/settings');
  const me = (await srv.api('GET', '/api/session', undefined, { as: 'Mitglied' }))?.user;
  t('U1 Mitglied: nichts am Haushalt (keine Zähler, keine Arten gewählt, Einrichtung offen), die Stufe ist die eigene',
    ov.utilities.every(u => !u.meters.length) && s.default_keys?.includes('active_utilities') && s.setup_pending === true
    && me?.prefs?.ui_level === 'advanced', `${JSON.stringify(s.active_utilities)} · ${s.setup_pending} · ${JSON.stringify(me?.prefs)}`);
  app = await app.reload();
  await app.go('#/');
  const list = await app.until(() => app.$('#view [data-role="onboarding"]'));
  const ids = app.steps(list).map(x => x.split('=')[0].split(':')[0]);
  t('U1 Mitglied: die Liste ohne Punkte der Verwalter (Ort, Home Assistant, KI, Auslesen, Umzug) und ohne „Neu anfangen“',
    !!list && !['location', 'homeAssistant', 'ai', 'inboxSetup', 'move'].some(id => ids.includes(id)) && !app.$('[data-act="onb-reset"]', list)
    && !app.$('[data-act="onb-leave"]', list), ids.join(','));
  t('U1 Mitglied: „Verbrauchsarten und Zähler“ offen (die Zähler fehlen noch)', app.step(list, 'household')?.dataset.status !== 'done', app.steps(list).join(' '));
});


// v3.14.0 (O6, E1) — Größe und Bestand des Tanks offen lassen: kein Tank, Pellets ist trotzdem eingeschaltet, der Schluss
// sagt „später“, und die Liste führt mit „Tank und erste Lieferung“ zum Tank (nicht doppelt unter „Arten und Zähler“)
await scenario('U1 Tank ohne Größe: später über die Liste', async () => {
  const srv = await startServer();
  const app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app) === 'region');
  const summary = await setUpHouse(app, { capacity: '', initial: '' });
  t('U1 Tank später: der Schluss kündigt zwei Zähler an und den Tank für später', summary === '2 neue Zähler: Strom, Wasser', summary);
  const ov = await srv.api('GET', '/api/meters-overview');
  const s = await srv.api('GET', '/api/settings');
  t('U1 Tank später: kein Tank, Pellets eingeschaltet', !ov.utilities.find(u => u.utility === 'pellets')?.meters.length
    && JSON.stringify(s.active_utilities) === '["strom","wasser","pellets"]', JSON.stringify(s.active_utilities));
  const card = await app.until(() => app.$('#view [data-role="onboarding-card"] [data-step="delivery"]') && app.$('#view [data-role="onboarding-card"]'));
  const tank = app.step(card, 'delivery', 'pellets');
  t('U1 Tank später: „Tank und erste Lieferung“ führt zum Tank, „Arten und Zähler“ geschafft', !!tank && tank.querySelector('a')?.getAttribute('href') === '#/household/meters?art=pellets'
    && /Leg den Tank an/.test(txt(tank)) && app.step(card, 'household')?.dataset.status === 'done', app.steps(card).join(' '));
});

// v3.14.0 (Tor) — Heizöl und Pellets mit „Bestand an einem früheren Tag“: Heizöl im Assistenten, Pellets über den Dialog
// „Neuer Zähler“. Gespeichert über die vorhandenen Felder (Start am früheren Tag mit dem Bestand damals, heute als Peilstand),
// die Lieferung dazwischen zählt, und am ersten Tag gibt es Verbrauch. Erwartung aus der Handrechnung (Bestand damals +
// Lieferung − Bestand heute), nicht aus der App. Der Dialog speichert dasselbe wie der Assistent (zweiter Server zum Vergleich).
/** Verbrauch der Tage vor heute (der Peilstand von heute nennt den Bestand zu Beginn des Tages), Rate und Stützstellen */
async function tankBook(srv, u, today) {
  const m = (await srv.api('GET', `/api/utility/${u}/meters`))[0];
  const h = await srv.api('GET', `/api/utility/${u}/meters/${m.id}/stock-history`);
  const before = (h.days || []).filter(d => d.date < today).reduce((n, d) => n + Number(d.consumption || 0), 0);
  return { m, calibration: h.calibration, before, anchors: (h.anchors || []).map(a => `${a.date}:${a.kind}:${a.stock}`).join(' ') };
}
const stored = (m) => JSON.stringify({ capacity: Number(m.capacity), initial: Number(m.initial_stock), start: m.devices?.[0]?.installed_on,
  levels: (m.tank_levels || []).map(l => [l.date, Number(l.level)]) });

await scenario('U1 Heizöl und Pellets mit Bestand an einem früheren Tag: Verbrauch am ersten Tag, der Dialog speichert wie der Assistent', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app) === 'region');
  const today = (await srv.api('GET', '/api/settings')).household_state.today;
  const shift = (n) => { const d = new Date(`${today}T12:00:00Z`); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
  const oil = { stock: '2000', date: shift(-60), bad: shift(2) };
  const summary = await setUpHouse(app, { heating: 'heizoel', capacity: '3000', initial: '1500', earlier: oil });
  t('U1 früher: ein Tag in der Zukunft bleibt bei „Womit?“, der Satz steht am Feld', oil.refused?.step === 'utilities' && oil.refused.invalid
    && oil.refused.msg === 'Der Tag muss vor heute liegen.', JSON.stringify(oil.refused));
  t('U1 früher: der Assistent kündigt Heizöl mit Tank an', summary === '3 neue Zähler: Strom, Wasser, Heizöl mit Tank', summary);
  await srv.api('POST', '/api/utility/heizoel/deliveries', { meter_id: (await srv.api('GET', '/api/utility/heizoel/meters'))[0].id,
    date: shift(-30), quantity: 500, total_eur: 550 });
  const o = await tankBook(srv, 'heizoel', today);
  t('U1 früher: Heizöl beginnt am früheren Tag mit 2000 L, heute 1500 L als Peilstand',
    stored(o.m) === JSON.stringify({ capacity: 3000, initial: 2000, start: shift(-60), levels: [[today, 1500]] }), stored(o.m));
  t('U1 früher: am ersten Tag Verbrauch 1000 L (2000 + 500 − 1500) mit einer Rate', o.calibration === 'anchors' && Math.abs(o.before - 1000) < 0.5,
    `${o.calibration} · ${o.before.toFixed(2)} · ${o.anchors}`);

  // Pellets dazu, über den Dialog „Neuer Zähler“
  await srv.api('PATCH', '/api/settings', { active_utilities: ['strom', 'wasser', 'heizoel', 'pellets'] });
  app = await app.reload();
  await app.go('#/household/meters?art=pellets');
  await app.click(await app.until(() => app.$('#view [data-action="new-meter"]')));
  const form = await app.until(() => app.q('#meter-form'));
  app.type(app.q('[name="name"]'), 'Pelletlager');
  app.type(app.q('[name="capacity"]'), '6000');
  app.type(app.q('[name="initial_stock"]'), '4100');
  app.type(app.q('[name="earlier_stock"]'), '3200');
  app.type(app.q('[name="earlier_date"]'), shift(-50));
  const inst = app.q('[name="installed_on"]');
  t('U1 früher (Dialog): Feldpaar „Bestand an einem früheren Tag“ mit Satz; das Einbaudatum zeigt den früheren Tag und ist fest',
    !!form && !!app.q('[data-role="tank-earlier-hint"]') && inst?.disabled && inst.value === shift(-50)
    && /So siehst du gleich einen Verbrauch/.test(txt(app.q('[data-role="tank-earlier-hint"]'))), `${inst?.disabled} ${inst?.value}`);
  app.formNames(app.q('#meter-form'));
  // „name“ ist auch ein Attribut des Formulars: Browser geben das Feld zurück (LegacyOverrideBuiltIns), JSDOM nicht
  Object.defineProperty(app.q('#meter-form'), 'name', { value: app.q('#meter-form [name="name"]'), configurable: true });
  await app.click(app.q('[data-act="save"]'));
  await app.until(() => !app.q('#meter-form'));
  t('U1 früher (Dialog): gespeichert', !app.q('#meter-form') && (await srv.api('GET', '/api/utility/pellets/meters')).length === 1, txt(app.$('.toast-stack')));
  await srv.api('POST', '/api/utility/pellets/deliveries', { meter_id: (await srv.api('GET', '/api/utility/pellets/meters'))[0].id,
    date: shift(-20), quantity: 2000, total_eur: 700 });
  const p = await tankBook(srv, 'pellets', today);
  t('U1 früher (Dialog): Pellets am ersten Tag 1100 kg (3200 + 2000 − 4100) mit einer Rate', p.calibration === 'anchors' && Math.abs(p.before - 1100) < 0.5,
    `${p.calibration} · ${p.before.toFixed(2)} · ${p.anchors}`);
  // derselbe Tank aus dem Assistenten (anderer Server): dieselben Felder
  const other = await startServer();
  await other.api('POST', '/api/household/setup', { utilities: ['pellets'], tanks: { pellets: { capacity: '6000', initial: '4100', earlier: { date: shift(-50), stock: '3200' } } } });
  const viaWizard = (await other.api('GET', '/api/utility/pellets/meters'))[0];
  t('U1 früher: der Dialog „Neuer Zähler“ speichert dasselbe wie der Assistent (Größe, Anfangsbestand, Start, Peilstand)',
    stored(p.m) === stored(viaWizard) && stored(p.m) === JSON.stringify({ capacity: 6000, initial: 3200, start: shift(-50), levels: [[today, 4100]] }),
    `${stored(p.m)} · ${stored(viaWizard)}`);
  other.stop();

  // die Liste: beide Tanks haben Verbrauch, „Tank und erste Lieferung“ ist geschafft (wartet nicht)
  app = await app.reload();
  await app.go('#/help');
  const list = await app.until(() => app.$('#view [data-role="onboarding"] [data-step="delivery"]') && app.$('#view [data-role="onboarding"]'));
  t('U1 früher: „Tank und erste Lieferung“ für Heizöl und Pellets geschafft', app.step(list, 'delivery', 'heizoel')?.dataset.status === 'done'
    && app.step(list, 'delivery', 'pellets')?.dataset.status === 'done', list ? app.steps(list).join(' ') : '');
});

// v3.14.0 — Sprache im ersten Schritt gewechselt: die Seite hinter dem Assistenten und die Leiste des Beispielhaushalts
// wechseln mit, der Assistent bleibt offen und auf seinem Schritt, der Fokus am Feld. Bis dahin wechselten nur Dialog,
// Seitenleiste und Kopfleiste; die Seite dahinter blieb in der alten Sprache.
await scenario('U1 Sprache im ersten Schritt: die Seite dahinter wechselt mit', async () => {
  const cat = (lang) => JSON.parse(readFileSync(join(ROOT, 'public/locales', `${lang}.json`), 'utf8'));
  const de = cat('de'), fr = cat('fr');
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app) === 'region');
  const title = () => txt(app.$('#view .dash-welcome__title'));
  const steps = () => txt(app.$('#view .dash-welcome__steps'));
  t('U1 Sprache: vorher steht die Seite dahinter auf Deutsch', title() === de.dashboard.welcome.title, title());
  app.type(app.q('#setup-lang'), 'fr');
  await app.until(() => title() === fr.dashboard.welcome.title);
  await app.settle();
  t('U1 Sprache: nach „Français“ steht die Seite dahinter auf Französisch (Willkommen, Liste „Erste Schritte“)',
    title() === fr.dashboard.welcome.title && steps() === fr.help.setup.title, `${title()} · ${steps()}`);
  t('U1 Sprache: der Assistent bleibt offen bei „Sprache“, „Français“ gewählt, der Fokus am Feld',
    wizardAt(app) === 'region' && app.$$('#modal-root .modal').length === 1 && app.q('#setup-lang')?.value === 'fr'
    && app.document.activeElement?.id === 'setup-lang', `${wizardAt(app)} · ${app.document.activeElement?.id}`);
  app.type(app.q('#setup-lang'), 'de');
  await app.until(() => title() === de.dashboard.welcome.title);
  t('U1 Sprache: zurück auf „Deutsch“, die Seite folgt wieder', title() === de.dashboard.welcome.title && wizardAt(app) === 'region', title());
  await app.settle();
  await sleep(200);
  app.close();

  // im Beispielhaushalt: „Neu einrichten“ über Einstellungen → Für dich, Sprache wechseln → die Leiste unten folgt
  await srv.api('POST', '/api/demo/import', { force: true, persona: 'mieterin' });
  app = await openApp(srv, '#/settings/general');
  const strong = () => txt(app.$('#household-demo-bar .demo-bar__text strong'));
  const want = (c) => c.demoBanner.title.replace('{name}', c.demoBanner.persona.tenant);
  await app.until(() => strong());
  t('U1 Sprache: Leiste des Beispielhaushalts vorher auf Deutsch', strong() === want(de), strong());
  await app.click(await app.until(() => app.$('#btn-setup-wizard')));
  await app.until(() => wizardAt(app));
  if (wizardAt(app) === 'existing') await app.click(app.q('[data-act="path-setup"]'));
  await app.until(() => wizardAt(app) === 'region');
  app.type(app.q('#setup-lang'), 'fr');
  await app.until(() => strong() === want(fr));
  await app.settle();
  t('U1 Sprache: die Leiste des Beispielhaushalts und die Seite dahinter auf Französisch, der Assistent bleibt bei „Sprache“',
    strong() === want(fr) && txt(app.$('#view #btn-setup-wizard')) === fr.setup.restart && wizardAt(app) === 'region',
    `${strong()} · ${txt(app.$('#view #btn-setup-wizard'))} · ${wizardAt(app)}`);
  // × schließt den Assistenten: die Sprache wie vorher (nichts gespeichert), Seite und Leiste folgen zurück
  await app.click(app.q('.modal__close'));
  await app.until(() => !app.modal() && strong() === want(de) && txt(app.$('#view #btn-setup-wizard')) === de.setup.restart);
  await app.settle();
  const focus = app.document.activeElement;
  t('U1 Sprache: × schließt, Leiste und Seite wieder auf Deutsch', !app.modal() && strong() === want(de)
    && txt(app.$('#view #btn-setup-wizard')) === de.setup.restart, `Fokus danach: ${focus?.id || focus?.tagName}`);
  // Einstellungen → Für dich, Sprache dieses Geräts: die Seite zeichnet der Router neu (auch die Reiter), genau einmal
  const tabBefore = txt(app.$('#view .section-tabs__tab.active'));
  app.type(app.$('#view #lang-select'), 'fr');
  await app.until(() => txt(app.$('#view #btn-setup-wizard')) === fr.setup.restart);
  await app.settle();
  const tabAfter = txt(app.$('#view .section-tabs__tab.active'));
  t('U1 Sprache: Einstellungen → Sprache dieses Geräts: Seite, Reiter und Leiste auf Französisch, das Feld genau einmal mit „Français“',
    txt(app.$('#view #btn-setup-wizard')) === fr.setup.restart && !!tabAfter && tabAfter !== tabBefore && app.$$('#lang-select').length === 1
    && app.$('#lang-select')?.value === 'fr' && strong() === want(fr), `${tabBefore} → ${tabAfter} · ${app.$$('#lang-select').length}`);
});

finish('usecase-u1');
