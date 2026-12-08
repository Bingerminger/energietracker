// =====================================================================
// v3.14.0 (Onboarding O5) — Szenario U2: erst den Beispielhaushalt ansehen, dann das eigene Haus.
//
//   node tests/usecase-u2.test.mjs
//
// Echter Server mit leerem Datenordner, die echte App (tests/usecase-app.mjs), jedes Neuladen eine neue Seite:
// v3.14.0 (O6, U-A) — der Assistent von selbst bei „Sprache“ → „Mein Zuhause“ → „Ansehen oder einrichten“: „Beispielhaushalt
// ansehen“ (der passende Haushalt vorgewählt, Stufe) → die App lädt neu → Banner auf jeder Hauptseite, kein Assistent →
// „Verlassen“ im Banner → „Zum Stand davor“ → die App lädt neu → leeres Haus, der Assistent kommt wieder und bietet
// „Weitermachen bei Schritt 4“ an. Varianten: „Leer anfangen“ (danach kommt er nicht wieder, keine Art eingeschaltet, die
// Liste führt zur Wahl), „Verlassen → leer“ und „Jetzt mein Haus einrichten“ (weiter bei „Daten“ mit den Antworten).
// Dazu „Anderen Beispielhaushalt“ über den Hauszustand (O7b) und ein Durchlauf als Mitglied (Banner und Karte ohne
// Verlassen). Die Wege des Servers prüft tests/unit/Http/DemoLeaveTest.php, die Dialoge einzeln tests/onboarding.test.mjs.
// =====================================================================
import { t, txt, scenario, finish, startServer, openApp, wizardAt } from './usecase-app.mjs';

const meterCount = async (srv) => (await srv.api('GET', '/api/meters-overview')).utilities.reduce((n, u) => n + u.meters.length, 0);

/**
 * Vom offenen Assistenten (Station „Sprache“): Mein Zuhause beantworten, „Beispielhaushalt ansehen“, der passende Haushalt
 * ist vorgewählt (D2); liefert die Seite nach dem Neuladen und was vorgewählt war.
 */
async function lookAtExample(app, { home, heating }) {
  await app.click(app.q('[data-act="next"]'));                                     // Sprache
  await app.click(app.q(`input[name="setup-home"][value="${home}"]`));
  await app.click(app.q('[data-act="next"]'));                                     // Wie wohnst du?
  await app.click(app.q(`input[name="setup-heating"][value="${heating}"]`));
  await app.click(app.q('[data-act="next"]'));                                     // Womit?
  await app.click(app.q('input[name="setup-look"][value="see"]'));
  await app.click(app.q('[data-act="next"]'));                                     // Ansehen oder einrichten
  const picked = app.q('input[name="setup-household"]:checked')?.value || null;
  await app.click(app.q('[data-act="next"]'));                                     // Beispielhaushalt (vorgewählt)
  const last = txt(app.q('[data-act="next"]'));
  await app.click(app.q('[data-act="next"]'));                                     // Stufe (vom Haushalt)
  return { last, picked, app: await app.expectReload(20000) };
}

await scenario('U2 erst Beispiel, dann eigenes Haus', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  t('U2: der Assistent beim Erststart (Station „Sprache“)', !!await app.until(() => wizardAt(app) === 'region'));
  const r = await lookAtExample(app, { home: 'rent', heating: 'waerme' });
  app = r.app;
  t('U2: zur Miete ist „Zur Miete“ vorgewählt, der letzte Knopf heißt „Beispielhaushalt ansehen“', r.picked === 'mieterin'
    && r.last === 'Beispielhaushalt ansehen', `${r.picked} · ${r.last}`);
  const s = await srv.api('GET', '/api/settings');
  t('U2: der Haushalt ist geladen und markiert, die Einrichtung gilt als erledigt', s.demo_household?.persona === 'mieterin' && s.setup_pending === false
    && (await meterCount(srv)) > 0, JSON.stringify(s.demo_household));
  const bar = await app.until(() => app.$('#household-demo-bar'));
  t('U2: nach dem Neuladen: Banner mit Namen und „nicht deine Daten“, kein Startbildschirm', !!bar && txt(bar).includes('Zur Miete')
    && txt(bar).includes('nicht deine Daten') && !app.modal(), txt(bar));
  // v3.14.0 (O7b) — bis dahin ein Kennzeichen „Beispielhaushalt“ am Logo; jetzt zeigt es der Hauszustand oben (eine Anzeige)
  t('U2: Hauszustand oben „Beispiel“ mit dem Namen, kein Kennzeichen am Logo', app.$('#household-state')?.dataset.state === 'demo'
    && txt(app.$('#household-state [data-role="hs-sub"]')) === 'Zur Miete' && !app.$('[data-role="household-demo-chip"]'), txt(app.$('#household-state')));
  // jede Hauptseite der Seitenleiste
  const pages = [...new Set(app.$$('#primary-nav a[href^="#/"]').map(a => a.getAttribute('href')))];
  const without = [];
  for (const href of pages) {
    await app.go(href);
    const b = app.$('#household-demo-bar');
    if (!b || b.hidden || !app.$('[data-act="demo-leave"]', b)) without.push(href);
  }
  t(`U2: Banner mit „Verlassen“ auf jeder Hauptseite (${pages.length} Seiten)`, pages.length >= 5 && without.length === 0, without.join(' ') || pages.join(' '));

  // Verlassen im Banner → zum Stand davor
  await app.go('#/contracts');
  await app.click(app.$('#household-demo-bar [data-act="demo-leave"]'));
  const dlg = await app.until(() => app.q('input[name="leave-to"]') && app.modal());
  t('U2: Dialog „Beispielhaushalt verlassen“, „Zum Stand davor“ vorgewählt', txt(dlg?.querySelector('.modal__title')) === 'Beispielhaushalt verlassen'
    && dlg?.querySelector('input[name="leave-to"]:checked')?.value === 'before', txt(dlg).slice(0, 200));
  await app.click(app.q('[data-act="leave"]'));
  app = await app.expectReload(15000);
  const draft = await app.until(() => app.q('[data-role="setup-draft"]'));
  const s2 = await srv.api('GET', '/api/settings');
  t('U2: nach dem Neuladen: leeres Haus, kein Banner, der Assistent kommt wieder und bietet „Weitermachen bei Schritt 4“ an',
    !!draft && wizardAt(app) === 'region' && /Weitermachen bei Schritt 4/.test(txt(draft)) && !app.$('#household-demo-bar')
    && (await meterCount(srv)) === 0 && s2.setup_pending === true && !s2.demo_household && s2.household_state?.state === 'new',
    `${txt(draft)} · ${await meterCount(srv)} Zähler · ${s2.household_state?.state}`);
  t('U2: die Meldung nach dem Neuladen nennt den Stand davor', /Dein Stand von davor ist zurück/.test(txt(app.$('.toast-stack'))), txt(app.$('.toast-stack')));

  // Variante „Leer anfangen“ (Station 3, E3): keine Zähler, keine Art; die Liste führt zur Wahl, der Assistent kommt nicht wieder
  await app.click(app.q('[data-act="draft-drop"]'));
  await app.click(app.q('[data-act="next"]'));
  await app.click(app.q('input[name="setup-home"][value="house"]'));
  await app.click(app.q('[data-act="next"]'));
  await app.click(app.q('input[name="setup-heating"][value="gas"]'));
  await app.click(app.q('[data-act="next"]'));
  await app.click(app.q('[data-act="path-empty"]'));
  await app.until(() => !app.modal());
  app = await app.reload();
  const welcome = await app.until(() => app.$('#view [data-role="onboarding"]'));
  const s3 = await srv.api('GET', '/api/settings');
  t('U2: Leer anfangen: nach dem Neuladen kein Assistent, die Liste mit „Wähle zuerst deine Verbrauchsarten“ (eingeschaltet: keine)',
    !app.modal() && /Wähle zuerst deine Verbrauchsarten/.test(txt(app.step(welcome, 'household'))) && /eingeschaltet: keine/.test(txt(app.step(welcome, 'household')))
    && (await meterCount(srv)) === 0 && JSON.stringify(s3.active_utilities) === '[]' && s3.household_state?.state === 'setup', txt(app.step(welcome, 'household')));
  t('U2: … die Seitenleiste ohne Verbrauchsarten, statt ihrer „Verbrauchsarten wählen“', !app.$('#primary-nav [data-utility]')
    && app.$('#primary-nav [data-nav="utilities-choose"]')?.getAttribute('href') === '#/household/utilities', txt(app.$('#primary-nav')).slice(0, 200));
  t('U2: … „Beispielhaushalt ansehen“ bleibt auf der Übersicht erreichbar', !!app.$('#view [data-action="demo"]'));
  // eine Wahl des Beispielhaushalts: der Knopf der Übersicht öffnet dieselbe Wahl wie der Startbildschirm (Schritt 1 von 2)
  await app.click(app.$('#view [data-action="demo"]'));
  const choice = await app.until(() => app.q('input[name="setup-household"]') && app.modal());
  t('U2: der Knopf der Übersicht öffnet die Wahl des Beispielhaushalts (dieselbe wie beim Startbildschirm)', !!choice
    && txt(app.q('[data-role="progress"]')) === 'Schritt 1 von 2 · Beispielhaushalt' && !app.q('[data-role="start-paths"]'), txt(app.q('[data-role="progress"]')));
  await app.click(app.q('[data-act="skip"]'));
  // dieselbe Wahl von Daten und Sicherung und aus der Hilfe (bis O5: Schaufenster ohne Wahl bzw. nur zu den Einstellungen)
  for (const [route, sel] of [['#/settings/data', '#view #btn-demo'], ['#/help', '#view [data-act="try-example"]']]) {
    await app.go(route);
    await app.click(await app.until(() => app.$(sel)));
    const pick = await app.until(() => app.q('input[name="setup-household"]') && app.modal());
    t(`U2: „Beispielhaushalt ansehen“ unter ${route} öffnet dieselbe Wahl`, !!pick && txt(app.q('[data-role="progress"]')) === 'Schritt 1 von 2 · Beispielhaushalt'
      && !(await srv.api('GET', '/api/settings')).demo_household, txt(app.q('[data-role="progress"]')) || app.hash);
    if (app.modal()) await app.click(app.q('[data-act="skip"]'));
  }
});

await scenario('U2 Variante: Beispielhaushalt verlassen → leer', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app) === 'region');
  const r = await lookAtExample(app, { home: 'flat', heating: 'fernwaerme' });
  app = r.app;
  t('U2: in der Eigentumswohnung „Eigentumswohnung mit Fernwärme“ vorgewählt', r.picked === 'etw-fernwaerme', r.picked);
  t('U2: Banner „Eigentumswohnung mit Fernwärme“', /Fernwärme/.test(txt(app.$('#household-demo-bar'))), txt(app.$('#household-demo-bar')));
  // aus der Liste „Erste Schritte“ (Hilfe): Verlassen
  await app.go('#/help');
  await app.click(app.$('#view [data-act="onb-leave"]'));
  await app.until(() => app.q('input[name="leave-to"]'));
  await app.click(app.q('input[name="leave-to"][value="empty"]'));
  t('U2: „Leer“ gewählt, die Folgen stehen da', app.q('input[name="leave-to"]:checked')?.value === 'empty' && !!txt(app.q('[data-role="leave-effects"]')));
  await app.click(app.q('[data-act="leave"]'));
  app = await app.expectReload(15000);
  t('U2: leer verlassen: leeres Haus, kein Banner, der Assistent kommt wieder', !!await app.until(() => wizardAt(app) === 'region')
    && !app.$('#household-demo-bar') && (await meterCount(srv)) === 0);
});

// v3.14.0 (O6, U-A) — „Jetzt mein Haus einrichten“ im Dialog „Verlassen“: leer, und der Assistent macht ohne Rückfrage bei
// „Daten“ weiter, mit den Antworten aus „Sprache“ und „Mein Zuhause“
await scenario('U2 Variante: Jetzt mein Haus einrichten', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app) === 'region');
  app = (await lookAtExample(app, { home: 'house', heating: 'heat_pump' })).app;
  t('U2: Banner „Haus mit Wärmepumpe“ (modern, passend)', !!app.$('#household-demo-bar'), txt(app.$('#household-demo-bar')));
  await app.click(app.$('#household-demo-bar [data-act="demo-leave"]'));
  await app.until(() => app.q('[data-act="leave-mine"]'));
  await app.click(app.q('[data-act="leave-mine"]'));
  app = await app.expectReload(15000);
  await app.until(() => wizardAt(app) === 'source');
  t('U2: nach dem Neuladen gleich „Hast du schon Daten?“ (Schritt 4 von 6), ohne Rückfrage', wizardAt(app) === 'source'
    && txt(app.q('[data-role="progress"]')) === 'Schritt 4 von 6 · Daten' && !app.q('[data-role="setup-draft"]') && (await meterCount(srv)) === 0,
    txt(app.q('[data-role="progress"]')));
  await app.click(app.q('[data-act="back"]'));
  await app.click(app.q('[data-act="back"]'));
  t('U2: … zurück bei „Womit?“: die Wärmepumpe von vorhin', wizardAt(app) === 'utilities' && !!app.q('input[name="setup-heating"][value="heat_pump"]')?.checked);
  for (let i = 0; i < 2; i++) await app.click(app.q('[data-act="next"]'));
  await app.click(app.q('input[name="setup-source"][value="none"]'));
  for (let i = 0; i < 4; i++) await app.click(app.q('[data-act="next"]'));
  await app.until(() => !app.modal());
  const ov = await srv.api('GET', '/api/meters-overview');
  const s = await srv.api('GET', '/api/settings');
  t('U2: eingerichtet mit den Antworten von vorhin (Strom, Wärmepumpe als Ausstattung), kein Entwurf mehr', ov.utilities.filter(u => u.meters.length).map(u => u.utility).join() === 'strom'
    && JSON.stringify(s.setup_equipment) === '["heat_pump"]' && s.setup_pending === false && !app.w.localStorage.getItem('et-setup-draft'),
    `${ov.utilities.filter(u => u.meters.length).map(u => u.utility).join()} · ${JSON.stringify(s.setup_equipment)}`);
});

// v3.14.0 — „Jetzt mein Haus einrichten“ mit eigenem Haus unter dem Beispiel: Der Knopf folgt der Wahl („Zum Stand davor“
// ist vorgewählt), das eigene Haus kommt samt Zählern, Ständen und Vertrag zurück, und weil eine Grundlage offen ist
// (Wasser ohne Stand), ergänzt der Assistent („Du hast schon Daten“). Bis dahin leerte der Knopf das eigene Haus.
await scenario('U2 Variante: Jetzt mein Haus einrichten mit eigenem Haus darunter', async () => {
  const srv = await startServer();
  const setup = await srv.api('POST', '/api/household/setup', { utilities: ['strom', 'wasser'] });
  const strom = setup.created.find(c => c.utility === 'strom').id;
  for (const [date, counter] of [['2025-01-01', 1000], ['2025-03-01', 1450]]) await srv.api('POST', '/api/utility/strom/readings', { meter_id: strom, date, counter });
  await srv.api('POST', '/api/utility/strom/contracts', { meter_id: strom, provider: 'Stadtwerk Musterstadt', start: '2025-01-01', working_prices: [{ from: '2025-01-01', ct_per_kwh: 30 }] });
  await srv.api('PATCH', '/api/settings', { setup_pending: false });
  const own = async () => {
    const ov = await srv.api('GET', '/api/meters-overview');
    const readings = await srv.api('GET', '/api/utility/strom/readings');
    const contracts = await srv.api('GET', '/api/utility/strom/contracts');
    return { meters: ov.utilities.filter(u => u.meters.length).map(u => `${u.utility}:${u.meters.map(m => m.id).join('+')}`).join(),
      readings: readings.length, contracts: contracts.filter(c => !c.is_shadow).map(c => c.provider).join() };
  };
  const before = await own();
  await srv.api('POST', '/api/demo/import', { force: true, persona: 'mieterin' });
  let app = await openApp(srv, '#/');
  await app.until(() => app.$('#household-demo-bar'));
  await app.click(app.$('#household-demo-bar [data-act="demo-leave"]'));
  await app.until(() => app.q('[data-act="leave-mine"]'));
  t('U2 eigenes Haus: „Zum Stand davor“ ist vorgewählt', app.q('input[name="leave-to"]:checked')?.value === 'before');
  await app.click(app.q('[data-act="leave-mine"]'));
  app = await app.expectReload(15000);
  const after = await own();
  t('U2 eigenes Haus: nach „Jetzt mein Haus einrichten“ ist alles da (Zähler, Stände, Vertrag)', JSON.stringify(after) === JSON.stringify(before)
    && before.readings === 2 && before.contracts === 'Stadtwerk Musterstadt', `${JSON.stringify(before)} → ${JSON.stringify(after)}`);
  const s = await srv.api('GET', '/api/settings');
  t('U2 eigenes Haus: kein Beispiel mehr, Grundlagen offen', !s.demo_household && s.household_state?.state === 'setup', JSON.stringify(s.household_state));
  t('U2 eigenes Haus: der Assistent ergänzt („Du hast schon Daten“)', !!await app.until(() => wizardAt(app) === 'existing'), wizardAt(app));
});

// v3.14.0 (O7b) — „Anderen Beispielhaushalt“ aus der Karte des Hauszustands: die Wahl öffnet, der neue Haushalt lädt, und
// „Verlassen → Zum Stand davor“ führt danach zum eigenen Haus von vor dem ERSTEN Beispiel (DemoService behält den Snapshot)
await scenario('U2 Variante: Anderen Beispielhaushalt über den Hauszustand', async () => {
  const srv = await startServer();
  await srv.api('POST', '/api/household/setup', { utilities: ['strom'] });
  await srv.api('POST', '/api/demo/import', { force: true, persona: 'mieterin' });
  const first = (await srv.api('GET', '/api/settings')).demo_household;
  let app = await openApp(srv, '#/');
  const hs = await app.until(() => app.$('#household-state[data-state="demo"]'));
  t('U2 anderer: Hauszustand „Beispiel“ mit „Zur Miete“', !!hs && txt(app.$('[data-role="hs-sub"]', hs)) === 'Zur Miete', txt(hs));
  await app.click(hs);
  await app.until(() => app.q('[data-role="hs-card"]'));
  t('U2 anderer: die Karte bietet „Beispielhaushalt verlassen“ und „Anderen Beispielhaushalt“', txt(app.q('[data-act="hs-leave"]')) === 'Beispielhaushalt verlassen'
    && txt(app.q('[data-act="hs-other"]')) === 'Anderen Beispielhaushalt', txt(app.q('[data-role="hs-card"]')));
  await app.click(app.q('[data-act="hs-other"]'));
  const pick = await app.until(() => app.q('input[name="setup-household"]') && app.modal());
  t('U2 anderer: öffnet die Wahl des Beispielhaushalts (dieselbe wie überall, Schritt 1 von 2)', !!pick
    && txt(app.q('[data-role="progress"]')) === 'Schritt 1 von 2 · Beispielhaushalt', txt(app.q('[data-role="progress"]')));
  await app.click(app.q('input[name="setup-household"][value="etw-fernwaerme"]'));
  await app.click(app.q('[data-act="next"]'));                                     // Beispielhaushalt
  await app.click(app.q('[data-act="next"]'));                                     // Stufe → laden
  // das Haus ist nicht leer (der Beispielhaushalt): die Rückfrage vor dem Ersetzen wie bei jedem Laden (lib/demo.js)
  const ask = await app.until(() => app.reloads > 0 || app.q('[data-act="ok"]'), 4000);
  if (ask && ask !== true && app.reloads === 0) await app.click(app.q('[data-act="ok"]'));
  app = await app.expectReload(20000);
  const s = await srv.api('GET', '/api/settings');
  t('U2 anderer: der neue Haushalt ist geladen, der Stand davor bleibt der von vor dem ersten Beispiel', s.demo_household?.persona === 'etw-fernwaerme'
    && !!first?.snapshot && s.demo_household?.snapshot === first.snapshot, `${first?.snapshot} → ${s.demo_household?.snapshot}`);
  const hs2 = await app.until(() => app.$('#household-state[data-state="demo"]'));
  t('U2 anderer: Hauszustand und Banner nennen den neuen Haushalt', txt(app.$('[data-role="hs-sub"]', hs2)) === 'Eigentumswohnung mit Fernwärme'
    && /Fernwärme/.test(txt(app.$('#household-demo-bar'))), txt(hs2));
  await app.click(hs2);
  await app.until(() => app.q('[data-act="hs-leave"]'));
  await app.click(app.q('[data-act="hs-leave"]'));
  await app.until(() => app.q('input[name="leave-to"]:checked'));
  await app.click(app.q('[data-act="leave"]'));                                    // „Zum Stand davor“ ist vorgewählt
  app = await app.expectReload(15000);
  const ov = await srv.api('GET', '/api/meters-overview');
  const s2 = await srv.api('GET', '/api/settings');
  const meters = ov.utilities.filter(u => u.meters.length).map(u => `${u.utility}:${u.meters.length}`).join();
  t('U2 anderer: Verlassen über die Karte → das eigene Haus von vor dem ersten Beispiel (ein Stromzähler, keine Markierung)', meters === 'strom:1'
    && !s2.demo_household && app.$('#household-state')?.dataset.state !== 'demo', `${meters} · ${app.$('#household-state')?.dataset.state}`);
});

// v3.14.0 (O7b) — neues Haus: der Hauszustand sagt „Neu“ (kein „0 von 8“), seine Karte öffnet den Assistenten
await scenario('U2 Variante: neues Haus, Hauszustand „Neu“', async () => {
  const srv = await startServer();
  const app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app) === 'region');
  const { closeAllModals } = await app.module('components/modal.js');
  closeAllModals('navigation');
  await app.until(() => !app.modal());
  const hs = app.$('#household-state');
  t('U2 neu: Hauszustand „Neu“ (kein „0 von …“), Ring und Haus gestrichelt', app.chip() === 'Neu' && hs?.dataset.state === 'new'
    && !!app.$('.hs-house--dash', hs) && !/ von /.test(`${txt(hs)} ${hs?.getAttribute('aria-label')}`), `${txt(hs)} · ${hs?.getAttribute('aria-label')}`);
  await app.click(hs);
  await app.until(() => app.q('[data-act="hs-setup"]'));
  t('U2 neu: die Karte bietet „Mein Haus einrichten“', txt(app.q('[data-act="hs-setup"]')) === 'Mein Haus einrichten', txt(app.q('[data-role="hs-card"]')));
  await app.click(app.q('[data-act="hs-setup"]'));
  t('U2 neu: „Mein Haus einrichten“ öffnet den Assistenten bei „Sprache“', !!await app.until(() => wizardAt(app) === 'region'), wizardAt(app) || 'kein Assistent');
});

await scenario('U2 als Mitglied: Banner ohne Verlassen', async () => {
  const srv = await startServer({ proxy: true });
  await srv.api('POST', '/api/demo/import', { force: true, persona: 'mieterin' });
  const app = await openApp(srv, '#/', { person: 'Mitglied' });
  const bar = await app.until(() => app.$('#household-demo-bar'));
  t('U2 Mitglied: Banner mit Namen, ohne „Verlassen“, mit dem Satz, wer verlassen kann', !!bar && txt(bar).includes('Zur Miete')
    && !app.$('[data-act="demo-leave"]', bar) && !!app.$('[data-role="demo-leave-admin"]', bar), txt(bar));
  // v3.14.0 (O7b) — die Karte des Hauszustands: Zustand ja, Verwalterknöpfe nein
  await app.click(app.$('#household-state'));
  await app.until(() => app.q('[data-role="hs-card"]'));
  t('U2 Mitglied: Karte des Hauszustands ohne „Verlassen“ und „Anderen Beispielhaushalt“, mit dem Satz, wer es kann', !!app.q('[data-role="hs-card"][data-state="demo"]')
    && !app.q('[data-act="hs-leave"], [data-act="hs-other"]') && !!app.q('[data-role="hs-admin-only"]'), txt(app.q('[data-role="hs-card"]')));
  await app.click(app.q('[data-act="close"]'));
  await app.go('#/help');
  t('U2 Mitglied: die Liste ohne „Verlassen“', !!app.$('#view [data-role="onboarding"]') && !app.$('#view [data-act="onb-leave"]'));
  await app.go('#/settings/data?leave=1');
  await app.until(() => app.modal(), 800);
  t('U2 Mitglied: #/settings/data?leave=1 öffnet keinen Dialog', !app.q('input[name="leave-to"]') && !app.q('[data-role="reset-word"]'));
  t('U2 Mitglied: der Server lässt Mitglieder nicht verlassen (403)', (await srv.api('POST', '/api/demo/leave', { to: 'before' }, { as: 'Mitglied', raw: true })).status === 403);
});

finish('usecase-u2');
