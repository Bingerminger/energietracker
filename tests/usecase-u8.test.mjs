// =====================================================================
// v3.14.0 (Onboarding O5) — Szenario U8: Home Assistant liefert die Werte.
//
//   node tests/usecase-u8.test.mjs
//
// Echter Server mit leerem Datenordner, die echte App (tests/usecase-app.mjs):
//   • Ein Skript (Home Assistant, rest_command) schreibt einen Stand ohne `meter_id` auf ein leeres Haus: Es entsteht
//     genau ein Zähler seiner Art mit dem Namen in der Sprache der Installation („Hauptzähler“); die App zeigt keinen
//     Startbildschirm mehr, sondern die Liste mit dem, was noch fehlt.
//   • „Neu einrichten“ → „Du hast schon Daten“ → „Weiter mit deinen Daten“ mit dem Weg „Home Assistant“ → Verbindungen
//     → Home Assistant; die Liste zeigt Home Assistant unter „Nach Weg“ (empfohlen, „verbinden“).
//   • Token erzeugen, dem Zähler einen Alias geben, Home Assistant schickt über POST /api/ingest mit Alias und Token →
//     der Punkt ist geschafft. Mitglieder sehen den Punkt nicht (nur Verwalter verbinden).
//   • Zweiter Weg: die Zähler kommen aus dem Assistenten (Wohnung, Strom, Wasser, Weg Home Assistant); ein Push mit
//     unbekanntem Alias legt keinen an (400 meterNotFound), mit Alias kommt der Stand am Zähler des Assistenten an.
// POST /api/ingest selbst legt nie einen Zähler an (ohne `meter` 400 errors.ingest.meterMissing); das tut nur ein
// Schreibweg ohne `meter_id` über die REST-Routen wie …/readings (MeterService::ensureDefault).
// =====================================================================
import { t, txt, scenario, finish, startServer, openApp, runSetupWizard, metersByUtility, daysAgo, wizardAt, sleep } from './usecase-app.mjs';

async function helpList(app) {
  await app.go('#/help');
  return app.until(() => app.$('#view [data-role="onboarding"] [data-step]') && app.$('#view [data-role="onboarding"]'));
}

await scenario('U8 Home Assistant', async () => {
  const srv = await startServer();
  // Home Assistant schickt den ersten Stand, bevor jemand die App öffnet (ohne Zähler, ohne Ursprung einer Seite)
  const first = await srv.api('POST', '/api/utility/strom/readings', { date: daysAgo(10), counter: 4200 }, { origin: false, raw: true });
  const m = await metersByUtility(srv);
  t('U8: ein Stand ohne meter_id legt genau einen Zähler seiner Art an, klar benannt', first.status === 201 && Object.keys(m).join() === 'strom'
    && m.strom.length === 1 && m.strom[0].name === 'Hauptzähler', `${first.status} · ${JSON.stringify(Object.fromEntries(Object.entries(m).map(([k, l]) => [k, l.map(x => x.name)])))}`);
  const ingestOnly = await srv.api('POST', '/api/ingest', { utility: 'wasser', value: 12 }, { origin: false, raw: true });
  t('U8: POST /api/ingest ohne Zähler legt keinen an (400 meterMissing, Wasser bleibt leer)', ingestOnly.status === 400
    && ingestOnly.json?.code === 'errors.ingest.meterMissing' && !(await metersByUtility(srv)).wasser, `${ingestOnly.status} ${ingestOnly.json?.code}`);

  let app = await openApp(srv, '#/');
  await app.settle();
  t('U8: kein Startbildschirm (das Haus hat Daten), die Übersicht steht', !app.modal() && !!app.$('#view .section-head h1'), txt(app.modal()).slice(0, 80));
  await app.go('#/household/meters?art=strom');
  t('U8: der Zähler steht unter Haushalt → Zähler als „Hauptzähler“', txt(app.view()).includes('Hauptzähler'), txt(app.view()).slice(0, 160));

  // Neu einrichten → Weiter mit deinen Daten, Weg Home Assistant
  await app.go('#/settings');
  await app.click(await app.until(() => app.$('#view #btn-setup-wizard')));
  const counts = await app.until(() => app.q('[data-role="existing-counts"]'));
  t('U8: „Du hast schon Daten“ mit der Zählung', txt(counts) === 'Im Haushalt: 1 Zähler, 1 Ablesung.', txt(counts));
  // v3.14.0 (Nacharbeit) — vorbelegt ist nur, was Zähler hat oder gewählt wurde: hier Strom. Die Vorgabe der Installation
  // (Gas, Strom, Wasser) hat niemand gewählt; bis zum Merge O4+O5 standen Gas als Heizung und Wasser angehakt da.
  const w = await runSetupWizard(app, { home: 'house', heating: 'none', water: false, values: 'ha', level: 'advanced' });
  t('U8: „Womit?“ vorbelegt nur mit Strom (dem Zähler aus Home Assistant), Heizung offen, kein Wasser',
    w.prefill.power && !w.prefill.water && w.prefill.heating === null && w.prefill.extras.length === 0, JSON.stringify(w.prefill));
  t('U8: der letzte Knopf heißt „Übernehmen“, keine neuen Zähler', w.last === 'Übernehmen' && /keine neuen Zähler|Keine neuen/i.test(w.summary), `${w.last} · ${w.summary}`);
  t('U8: danach Verbindungen → Home Assistant', app.hash === '#/connections/homeassistant', app.hash);
  const s = await srv.api('GET', '/api/settings');
  t('U8: Weg gespeichert (setup_way homeassistant), Strom bleibt die einzige Art', s.setup_way === 'homeassistant' && JSON.stringify(s.active_utilities) === '["strom"]',
    `${s.setup_way} · ${JSON.stringify(s.active_utilities)}`);
  app = await app.reload();
  let list = await helpList(app);
  let ha = app.step(list, 'homeAssistant');
  t('U8: Home Assistant unter „Nach Weg“, empfohlen, zum Verbinden', ha?.closest('[data-group]')?.dataset.group === 'ways' && !!ha.querySelector('.onb-tag:not(.onb-tag--next)')
    && ha.querySelector('a')?.getAttribute('href') === '#/connections/homeassistant', txt(ha));

  // Token erzeugen, Alias vergeben, Home Assistant schickt
  await app.go('#/connections/homeassistant');
  await app.click(await app.until(() => app.$('#view #btn-ha-generate')));
  await app.click(await app.until(() => app.q('[data-act="ok"]')));
  const token = txt(await app.until(() => app.$('#view #ha-token-reveal code')));
  t('U8: Token in der Oberfläche erzeugt', token.length >= 20, `${token.length} Zeichen`);
  await app.go('#/connections/homeassistant/meters');
  const alias = await app.until(() => app.$('#view .ha-alias-input[data-utility="strom"]'));
  app.type(alias, 'stromzaehler_haus');
  await app.click(app.$('#view #btn-ha-save-aliases'));
  const ing = await srv.api('POST', '/api/ingest', { utility: 'strom', meter: 'stromzaehler_haus', value: 4251.5, date: daysAgo(2) },
    { origin: false, raw: true, headers: { Authorization: `Bearer ${token}` } });
  t('U8: Home Assistant schickt mit Alias und Token (201)', ing.status === 201 && ing.json?.data?.meter_id === m.strom[0].id, `${ing.status} ${JSON.stringify(ing.json).slice(0, 160)}`);
  app = await app.reload();
  list = await helpList(app);
  ha = app.step(list, 'homeAssistant');
  t('U8: Home Assistant verbunden und zugeordnet: geschafft', ha?.dataset.status === 'done' && ha.closest('[data-group]')?.dataset.group === 'ways', txt(ha));
  t('U8: der zweite Stand kam aus Home Assistant: geschafft', app.step(list, 'secondReading')?.dataset.status === 'done');
  t('U8: Hauszustand „Einrichtung 3 von 4“ (Strom allein, offen ist der Vertrag)', app.chip() === 'Einrichtung 3 von 4', app.chip());
});

await scenario('U8 Zähler aus der Einrichtung, dann Home Assistant', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app));   // v3.14.0 (O6) — neues Haus: Station „Sprache“; sonst „Du hast schon Daten“
  await runSetupWizard(app, { home: 'flat', water: true, heating: 'none', values: 'ha' });
  const m = await metersByUtility(srv);
  t('U8 Einrichtung: Strom und Wasser aus dem Assistenten, danach Verbindungen → Home Assistant', Object.keys(m).sort().join() === 'strom,wasser'
    && app.hash === '#/connections/homeassistant', `${Object.keys(m).join()} · ${app.hash}`);
  // ohne Alias kennt der Push den Zähler nicht: 400, und es entsteht keiner
  const unknown = await srv.api('POST', '/api/ingest', { utility: 'wasser', meter: 'wasser_wohnung', value: 12.5, date: daysAgo(3) }, { origin: false, raw: true });
  t('U8 Einrichtung: Push mit unbekanntem Alias → 400 meterNotFound, kein neuer Zähler', unknown.status === 400
    && unknown.json?.code === 'errors.ingest.meterNotFound' && (await metersByUtility(srv)).wasser.length === 1, `${unknown.status} ${unknown.json?.code}`);
  await app.go('#/connections/homeassistant/meters');
  app.type(await app.until(() => app.$('#view .ha-alias-input[data-utility="wasser"]')), 'wasser_wohnung');
  await app.click(app.$('#view #btn-ha-save-aliases'));
  const ok = await srv.api('POST', '/api/ingest', { utility: 'wasser', meter: 'wasser_wohnung', value: 12.5, date: daysAgo(3) }, { origin: false, raw: true });
  const readings = await srv.api('GET', '/api/utility/wasser/readings');
  t('U8 Einrichtung: mit Alias kommt der Stand am Zähler aus dem Assistenten an', ok.status === 201 && ok.json?.data?.meter_id === m.wasser[0].id
    && readings.length === 1 && Number(readings[0].counter) === 12.5, `${ok.status} · ${readings.length}`);
  app = await app.reload();
  const list = await helpList(app);
  t('U8 Einrichtung: erster Stand Wasser geschafft, Home Assistant unter „Nach Weg“ zugeordnet, noch nicht verbunden (ohne Token)',
    app.step(list, 'firstReading', 'wasser')?.dataset.status === 'done' && app.step(list, 'homeAssistant')?.closest('[data-group]')?.dataset.group === 'ways'
    && app.step(list, 'homeAssistant')?.dataset.status !== 'done', app.steps(list).join(' '));
});

await scenario('U8 als Mitglied: kein Punkt Home Assistant', async () => {
  const srv = await startServer({ proxy: true });
  await srv.api('POST', '/api/household/setup', { utilities: ['strom'] });
  await srv.api('PATCH', '/api/settings', { setup_pending: false, setup_way: 'homeassistant', ui_level: 'expert' });
  const app = await openApp(srv, '#/help', { person: 'Mitglied' });
  const list = await app.until(() => app.$('#view [data-role="onboarding"] [data-step]') && app.$('#view [data-role="onboarding"]'));
  t('U8 Mitglied: weder unter „Nach Weg“ noch unter Experte ein Punkt Home Assistant', !!list && !app.step(list, 'homeAssistant'), app.steps(list).join(' '));
});


// v3.14.0 (O6, D13) — in der App für Home Assistant (Ingress) ist „Wie kommen neue Werte dazu?“ mit Home Assistant
// vorbelegt; der Schritt sagt warum, und der Schluss führt zu Verbindungen → Home Assistant
await scenario('U8 in der App für Home Assistant: laufend Home Assistant vorgewählt', async () => {
  const srv = await startServer({ ingress: true });
  const app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app) === 'region');
  t('U8 HA-App: die Seite kennt den Ingress (Kennung für Home Assistant)', !!app.$('meta[name="et-ingress-host"]'));
  for (const sel of ['[data-act="next"]', 'input[name="setup-home"][value="flat"]', '[data-act="next"]', 'input[name="setup-heating"][value="fernwaerme"]',
    '[data-act="next"]', 'input[name="setup-look"][value="setup"]', '[data-act="next"]', 'input[name="setup-source"][value="none"]', '[data-act="next"]']) {
    await app.click(app.q(sel));
  }
  t('U8 HA-App: Home Assistant vorgewählt, mit dem Satz warum', wizardAt(app) === 'values' && app.q('input[name="setup-values"]:checked')?.value === 'ha'
    && !!app.q('[data-role="setup-ha-app"]'), app.q('input[name="setup-values"]:checked')?.value);
  await app.click(app.q('[data-act="next"]'));
  // v3.15.0 (#104, L-A3 F9) — Wohnung: Vorschlag Einsteiger; der Weg Home Assistant schaltet „Technik und Anbindungen
  // zeigen“ ein (bis v3.14 schlug er „Erfahren“ vor)
  t('U8 HA-App: Vorschlag Einsteiger, „Technik und Anbindungen zeigen“ an', app.q('[data-role="level-suggested"]')?.closest('label')?.querySelector('input')?.value === 'beginner'
    && app.q('#setup-tech')?.checked === true);
  await app.click(app.q('[data-act="next"]'));
  await app.click(app.q('[data-act="next"]'));
  await app.until(() => !app.$('#modal-root [data-role="setup-body"]'));
  await app.settle();
  const s = await srv.api('GET', '/api/settings');
  t('U8 HA-App: laufend Home Assistant gespeichert, danach Verbindungen → Home Assistant', s.setup_way === 'homeassistant' && app.hash.startsWith('#/connections/homeassistant'),
    `${s.setup_way} · ${app.hash}`);
  t('U8 HA-App: gespeichert Stufe Einsteiger und „Technik an“; die Seite Home Assistant ohne Hinweis', s.ui_level === 'beginner' && s.ui_tech === true
    && !app.$('[data-role="tech-page-hint"]'), `${s.ui_level} · ${s.ui_tech}`);
});

finish('usecase-u8');
