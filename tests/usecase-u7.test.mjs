// =====================================================================
// v3.14.0 (Onboarding O5) — Szenario U7: Umzug aus einer anderen App.
//
//   node tests/usecase-u7.test.mjs
//
// Echter Server mit leerem Datenordner, die echte App (tests/usecase-app.mjs): auf dem Startbildschirm „Aus einer anderen
// App umziehen“ → Daten und Sicherung mit dem Dialog „Umzug“ (nichts gespeichert, der Startbildschirm kommt wieder) →
// „Mein Haus einrichten“ mit dem Weg „Umzug“ → wieder die Seite Daten mit ?move=1, der Dialog offen → ein Verlauf aus
// Home Assistant (CSV) in den neuen Stromzähler übernehmen → Liste „Erste Schritte“: der Umzug empfohlen unter „Nach
// Weg“, die Stände der Datei zählen (erster und zweiter Stand Strom). Dazu ein Durchlauf als Mitglied (kein Umzug). Den
// Dialog im Einzelnen prüft tests/umzug.test.mjs.
// =====================================================================
import { t, txt, scenario, finish, startServer, openApp, runSetupWizard, metersByUtility, wizardAt } from './usecase-app.mjs';

/** Verlauf aus Home Assistant wie der Export der Oberfläche (Zeitstempel in UTC, relativ zu heute). */
function haHistory(entity, points) {
  const rows = points.map(([days, value]) => `${entity},${value},${new Date(Date.now() - days * 86400000).toISOString().slice(0, 11)}11:00:00.000Z`);
  return ['entity_id,state,last_changed', ...rows].join('\n') + '\n';
}
async function helpList(app) {
  await app.go('#/help');
  return app.until(() => app.$('#view [data-role="onboarding"] [data-step]') && app.$('#view [data-role="onboarding"]'));
}

await scenario('U7 Umzug aus einer anderen App', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  // v3.14.0 (O6, D3/D4) — umbenannt (bis dahin „der Startbildschirm bietet … an“ und „… im Schritt „Werte““): der Umzug
  // ist ein einmaliger Weg und steht an einem Ort, unter „Hast du schon Daten?“ (Station „Daten“); laufend danach wie gewählt
  await app.until(() => wizardAt(app) === 'region');
  await app.click(app.q('[data-act="skip"]'));
  app = await app.reload();
  t('U7: abgebrochen: nichts gespeichert, der Assistent kommt wieder', !!await app.until(() => wizardAt(app) === 'region')
    && (await srv.api('GET', '/api/settings')).setup_pending === true);

  const w = await runSetupWizard(app, { home: 'house', heating: 'gas', values: 'move' });
  t('U7: der Umzug steht unter „Hast du schon Daten?“ (Station „Daten“, Schritt 4 von 6)', w.path.includes('source')
    && w.steps[w.path.indexOf('source')] === 'Schritt 4 von 6 · Daten', w.steps.join(' | '));
  const dlg2 = await app.until(() => app.q('[data-role="move-file"]') && app.modal());
  t('U7: nach dem Einrichten: Seite Daten (?move=1 eingelöst), der Dialog „Umzug“ offen', app.hash === '#/settings/data' && !!dlg2
    && txt(dlg2.querySelector('.modal__title')) === 'Umzug aus einer anderen App', app.hash);
  const s7 = await srv.api('GET', '/api/settings');
  t('U7: die Wege sind gespeichert (einmalig Umzug, laufend von Hand)', s7.setup_source === 'move' && s7.setup_way === 'hand', `${s7.setup_source} · ${s7.setup_way}`);

  // Verlauf aus Home Assistant in den neuen Stromzähler
  const strom = (await metersByUtility(srv)).strom[0];
  await app.pickFile(app.q('[data-role="move-file"]'), 'history.csv', haHistory('sensor.stromzaehler', [[40, '1000.5'], [20, '1150.25'], [3, '1290']]), 'text/csv');
  await app.click(app.q('[data-act="check"]'));
  const target = await app.until(() => app.q('.move-series [data-role="target"]'));
  if (target && target.value !== `m|strom|${strom.id}`) { target.value = `m|strom|${strom.id}`; target.dispatchEvent(new app.w.Event('change', { bubbles: true })); }
  await app.click(app.q('[data-act="preview"]'));
  const imp = await app.until(() => !app.q('[data-act="import"]')?.disabled && app.q('[data-act="import"]'));
  t('U7: Vorschau: drei Stände für den Hauptzähler', txt(imp) === '3 Stände übernehmen', `${txt(imp)} · ${txt(app.q('[data-role="move-preview"]')).slice(0, 160)}`);
  await app.click(imp);
  await app.until(() => !app.q('[data-role="move-file"]'), 3000);
  t('U7: übernommen: drei Stände am Stromzähler', (await srv.api('GET', '/api/utility/strom/readings')).length === 3);
  // Befund O5: die Seite zeichnet nach dem Übernehmen neu; mit dem alten ?move=1 ging der Dialog sofort wieder auf
  t('U7: nach dem Übernehmen ist der Dialog zu und bleibt zu (die Seite Daten steht)', !app.q('[data-role="move-file"]') && !app.modal()
    && !!app.$('#view #btn-move'), `${app.document.querySelectorAll('#modal-root .modal').length} Dialog(e) offen`);

  app = await app.reload();
  const list = await helpList(app);
  t('U7: Hauszustand „Einrichtung 2 von 6“ (Zähler und erster Stand Strom aus der Datei)', app.chip() === 'Einrichtung 2 von 6', app.chip());
  const mv = app.step(list, 'move');
  t('U7: Listenpunkt „Umzug“ unter „Nach Weg“, empfohlen, mit ?move=1', mv?.closest('[data-group]')?.dataset.group === 'ways'
    && !!mv.querySelector('.onb-tag:not(.onb-tag--next)') && mv.querySelector('a')?.getAttribute('href') === '#/settings/data?move=1', txt(mv));
  t('U7: die Stände der Datei zählen: erster Stand Strom geschafft', app.step(list, 'firstReading', 'strom')?.dataset.status === 'done', app.steps(list).join(' '));
  await app.click(mv.querySelector('a'));
  t('U7: der Listenpunkt öffnet den Dialog wieder', !!await app.until(() => app.q('[data-role="move-file"]')));
});

// v3.14.0 (O6, D19) — umbenannt (bis dahin „… im Schritt „Werte“ kein Umzug“): Mitglieder öffnen „Meine Einstellungen“
await scenario('U7 als Mitglied: kein Umzug', async () => {
  const srv = await startServer({ proxy: true });
  const app = await openApp(srv, '#/', { person: 'Mitglied' });
  await app.go('#/settings/general');
  await app.click(await app.until(() => app.$('#btn-setup-wizard')));
  await app.until(() => wizardAt(app) === 'region');
  const seen = [];
  while (app.q('[data-act="next"]') && seen.length < 4) { seen.push(wizardAt(app)); if (seen.at(-1) === 'level') break; await app.click(app.q('[data-act="next"]')); }
  t('U7 Mitglied: „Meine Einstellungen“ nur mit Sprache und Stufe, kein Umzug, keine Frage nach Daten', seen.join() === 'region,level'
    && !app.q('[data-act="move"]') && !app.q('input[name="setup-source"]'), seen.join());
  await app.click(app.q('[data-act="skip"]'));
});

finish('usecase-u7');
