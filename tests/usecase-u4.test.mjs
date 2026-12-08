// =====================================================================
// v3.14.0 (Onboarding O5) — Szenario U4: Eigentumswohnung mit Fernwärme.
//
//   node tests/usecase-u4.test.mjs
//
// Echter Server mit leerem Datenordner, die echte App (tests/usecase-app.mjs): Startbildschirm → „Mein Haus
// einrichten“ (Eigentumswohnung, Heizung Fernwärme) → Strom und Wärmemengenzähler → Liste: der Fernwärmevertrag ist in
// der Eigentumswohnung Pflicht (nicht freiwillig wie zur Miete) → Vertrag über das Formular „Neuer Vertrag“ (Anbieter,
// Beginn, Arbeitspreis) → der Punkt hakt sich ab, der Kopf-Hinweis zählt.
// =====================================================================
import { t, txt, scenario, finish, startServer, openApp, runSetupWizard, metersByUtility, overviewList, daysAgo, wizardAt } from './usecase-app.mjs';

await scenario('U4 Wohnung mit Fernwärme', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app));   // v3.14.0 (O6) — neues Haus: Station „Sprache“; sonst „Du hast schon Daten“
  const w = await runSetupWizard(app, { home: 'flat', heating: 'fernwaerme', values: 'hand' });
  t('U4: Einsteiger vorgeschlagen, zwei Zähler angekündigt', w.levelSuggested === 'beginner' && w.summary === '2 neue Zähler: Strom, Fernwärme', `${w.levelSuggested} · ${w.summary}`);
  const m = await metersByUtility(srv);
  const s = await srv.api('GET', '/api/settings');
  t('U4: Strom und Fernwärme (Wärmemengenzähler), Eigentum, Persona Wohnung', Object.keys(m).sort().join() === 'fernwaerme,strom'
    && m.fernwaerme[0]?.name === 'Wärmemengenzähler' && s.wohnverhaeltnis === 'eigentum' && s.setup_persona === 'etw-fernwaerme',
    `${Object.keys(m).join()} · ${m.fernwaerme?.[0]?.name} · ${s.wohnverhaeltnis}`);

  app = await app.reload();
  let list = await overviewList(app);
  t('U4: in der Wohnung ist der Fernwärmevertrag Pflicht (offen, nicht freiwillig)', app.step(list, 'contract', 'fernwaerme')?.dataset.status === 'open', app.steps(list).join(' '));
  t('U4: Hauszustand Einrichtung 1 von 6', app.chip() === 'Einrichtung 1 von 6', app.chip());
  const href = app.step(list, 'contract', 'fernwaerme')?.querySelector('a')?.getAttribute('href');
  t('U4: der Punkt führt zu den Verträgen der Fernwärme', href === '#/utility/fernwaerme/contracts', href);

  // Vertrag über das Formular
  await app.go(href);
  await app.click(app.$('#view [data-action="new-contract"]'));
  const form = await app.until(() => app.q('#contract-form'));
  app.type(app.$('[name="provider"]', form), 'Stadtwerke Beispiel');
  app.type(app.$('[name="tariff_name"]', form), 'Wärme Basis');
  app.type(app.$('[name="start"]', form), daysAgo(30));
  const row = app.$('[data-group="working_prices"] .entry-row', form);
  app.type(app.$('[data-role="date"]', row), daysAgo(30));
  app.type(app.$('[data-role="amount"]', row), '12');
  app.formNames(form);
  await app.click(app.q('[data-act="save"]'));
  await app.until(() => !app.q('#contract-form'));
  const contracts = await srv.api('GET', '/api/utility/fernwaerme/contracts');
  t('U4: Vertrag über das Formular gespeichert (Anbieter, Arbeitspreis)', contracts.length === 1 && contracts[0].provider === 'Stadtwerke Beispiel'
    && Number(contracts[0].working_prices?.[0]?.ct_per_kwh) === 12, JSON.stringify(contracts.map(c => [c.provider, c.working_prices])));

  app = await app.reload();
  list = await overviewList(app);
  t('U4: der Vertragspunkt Fernwärme ist geschafft', app.step(list, 'contract', 'fernwaerme')?.dataset.status === 'done', app.steps(list).join(' '));
  t('U4: Hauszustand zählt hoch: Einrichtung 2 von 6', app.chip() === 'Einrichtung 2 von 6', app.chip());
  t('U4: als Nächstes der erste Stand Strom', app.$('[data-status="next"]', list)?.dataset.step === 'firstReading' && app.$('[data-status="next"]', list).dataset.utility === 'strom');
  await app.go('#/utility/fernwaerme/contracts');
  t('U4: die Vertragsseite zeigt den Vertrag', txt(app.view()).includes('Stadtwerke Beispiel'), txt(app.view()).slice(0, 200));
});

finish('usecase-u4');
