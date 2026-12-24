// =====================================================================
// v3.14.0 (Onboarding O5) — Szenario U6: Haushalt aus Dokumenten (Versorgerpost auslesen lassen).
//
//   node tests/usecase-u6.test.mjs
//
// Echter Server mit leerem Datenordner, die echte App (tests/usecase-app.mjs): Startbildschirm → „Mein Haus
// einrichten“ mit dem Weg „Aus Dokumenten“ → der Schritt nennt, welche Dokumente helfen, und bietet „Auslesen
// einrichten“ an → nach dem Einrichten der Posteingang → Liste „Erste Schritte“: unter „Nach Weg“ sind „Auslesen
// einrichten“ und „Erste Rechnung“ empfohlen (setup_way docs) → eine Rechnung in den Posteingang legen → der Punkt hakt
// sich ab. Dazu ein Durchlauf als Mitglied (erste Rechnung ja, Auslesen einrichten nein). Den Entwurf aus Dokumenten
// prüft tests/inbox-draft.test.mjs.
// =====================================================================
import { t, txt, scenario, finish, startServer, openApp, runSetupWizard } from './usecase-app.mjs';

/** Ein kleines PDF (nur der Kopf zählt für den Posteingang; ausgelesen wird hier nichts). */
const PDF = '%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n';

async function helpList(app) {
  await app.go('#/help');
  return app.until(() => app.$('#view [data-role="onboarding"] [data-step]') && app.$('#view [data-role="onboarding"]'));
}
const recommendedWays = (app, list) => app.$$('[data-group="ways"] [data-step]', list)
  .filter(li => !!li.querySelector('.onb-tag:not(.onb-tag--next)')).map(li => li.dataset.step).sort().join();

await scenario('U6 aus Dokumenten: Weg Posteingang', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app));   // v3.14.0 (O6) — neues Haus: Station „Sprache“; sonst „Du hast schon Daten“
  // v3.14.0 (O6) — bis „Hast du schon Daten?“, dort „Aus Dokumenten“ (einmalig); laufend „Rechnungen laufend“ (vorher ansehen)
  await app.click(app.q('[data-act="next"]'));                                     // Sprache
  await app.click(app.q('input[name="setup-home"][value="house"]'));
  await app.click(app.q('[data-act="next"]'));                                     // Wie wohnst du?
  await app.click(app.q('input[name="setup-heating"][value="gas"]'));
  await app.click(app.q('[data-act="next"]'));                                     // Womit?
  await app.click(app.q('input[name="setup-look"][value="setup"]'));
  await app.click(app.q('[data-act="next"]'));                                     // Ansehen oder einrichten
  await app.click(app.q('input[name="setup-source"][value="docs"]'));
  const docs = app.q('[data-role="setup-docs"]');
  t('U6: „Aus Dokumenten“ nennt, welche Dokumente helfen, und bietet „Auslesen einrichten“ an', app.$$('li', docs).length >= 1
    && !!app.$('[data-act="reading-setup"]', docs), txt(docs).slice(0, 200));
  await app.click(app.q('[data-act="next"]'));                                     // Hast du schon Daten?
  await app.click(app.q('input[name="setup-values"][value="docs"]'));
  await app.click(app.q('[data-act="next"]'));                                     // Wie kommen neue Werte dazu?
  await app.click(app.q('[data-act="next"]'));                                     // Stufe
  await app.click(app.q('[data-act="next"]'));                                     // Fertig → Einrichten
  await app.until(() => !app.modal());
  t('U6: nach dem Einrichten geht es in den Posteingang', app.hash === '#/inbox', app.hash);
  t('U6: der Posteingang wartet auf das erste Dokument (Ablage für PDF)', !!app.$('#view #inbox-file'), txt(app.view()).slice(0, 160));
  const s = await srv.api('GET', '/api/settings');
  t('U6: die Wege sind gespeichert (einmalig und laufend Rechnungen: setup_source docs, setup_way docs)', s.setup_way === 'docs' && s.setup_source === 'docs',
    `${s.setup_way} · ${s.setup_source}`);

  app = await app.reload();
  let list = await helpList(app);
  t('U6: Hauszustand „Einrichtung 1 von 6“ (Gas und Strom)', app.chip() === 'Einrichtung 1 von 6', app.chip());
  t('U6: unter „Nach Weg“ empfohlen: Auslesen einrichten und erste Rechnung', recommendedWays(app, list) === 'inboxFirst,inboxSetup', recommendedWays(app, list));
  t('U6: Auslesen einrichten führt zu Verbindungen → Auslesen', app.step(list, 'inboxSetup')?.querySelector('a')?.getAttribute('href') === '#/connections/reading');
  // v3.15.0 (#104, E75 F7) — Haus → „Erfahren“, ohne eigene Wahl „Technik und Anbindungen“ an: Home Assistant steht
  // offen in der Gruppe der Stufe, mit dem Hinweis auf seine Gruppe Experte; unter „Nach Weg“ nicht (nicht der gewählte Weg)
  {
    const ha = app.step(list, 'homeAssistant');
    t('U6: Home Assistant nicht unter „Nach Weg“, sondern offen bei „Erfahren“ (gehört zu Experte)',
      ha?.closest('[data-group]')?.dataset.group === 'advanced' && ha?.dataset.from === 'expert',
      `${ha?.closest('[data-group]')?.dataset.group} / ${ha?.dataset.from}`);
  }

  // die erste Rechnung in den Posteingang legen (wie über die Ablage)
  await app.go(app.step(list, 'inboxFirst').querySelector('a').getAttribute('href'));
  await app.pickFile('#view #inbox-file', 'jahresrechnung-gas.pdf', PDF, 'application/pdf');
  await app.until(async () => ((await srv.api('GET', '/api/inbox'))?.entries || []).length > 0, 8000);
  t('U6: die Rechnung liegt im Posteingang', ((await srv.api('GET', '/api/inbox'))?.entries || []).length === 1);
  app = await app.reload();
  list = await helpList(app);
  t('U6: „Erste Rechnung“ ist geschafft', app.step(list, 'inboxFirst')?.dataset.status === 'done', app.steps(list).filter(x => x.startsWith('inbox')).join(' '));
});

await scenario('U6 als Mitglied: erste Rechnung ja, Auslesen einrichten nein', async () => {
  const srv = await startServer({ proxy: true });
  await srv.api('POST', '/api/household/setup', { utilities: ['gas', 'strom'] });
  await srv.api('PATCH', '/api/settings', { setup_pending: false, setup_way: 'docs', ui_level: 'beginner' });
  const app = await openApp(srv, '#/help', { person: 'Mitglied' });
  const list = await app.until(() => app.$('#view [data-role="onboarding"] [data-step]') && app.$('#view [data-role="onboarding"]'));
  t('U6 Mitglied: unter „Nach Weg“ nur die erste Rechnung (empfohlen)', recommendedWays(app, list) === 'inboxFirst' && !app.step(list, 'inboxSetup'),
    app.steps(list).join(' '));
});

finish('usecase-u6');
