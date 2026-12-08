// =====================================================================
// v3.14.0 (Onboarding O5) — Szenario U5: Wärmepumpe, PV und Speicher (Hauptzielgruppe), und zur Miete mit Wärmepumpe.
//
//   node tests/usecase-u5.test.mjs
//
// Echter Server mit leerem Datenordner, die echte App (tests/usecase-app.mjs):
//   • Startbildschirm → „Leer anfangen“ → das Messkonzept kann noch nicht beginnen (kein Stromzähler) → Einstellungen →
//     „Neu einrichten“ → Haus mit Wärmepumpe, PV und Speicher: Strom fest an, die PV-Arten, Stufe Erfahren mit Hinweis
//     auf Experte → das Messkonzept ist frei (Stromzähler da) und empfohlen → über den Punkt der Liste in den Assistenten
//     „Messkonzept“, HT/NT für alles → der Hauptzähler wird HT (1.8.1), ein NT-Zähler kommt dazu, beide in einer
//     Gruppe → der Punkt ist geschafft.
//   • Nachtrag O5: zur Miete mit Wärmepumpe empfehlen Assistent und Liste das Messkonzept gleich (setup_equipment).
// =====================================================================
import { t, txt, scenario, finish, startServer, openApp, runSetupWizard, metersByUtility, wizardAt } from './usecase-app.mjs';

/** Die ganze Liste in der Hilfe (alle Gruppen, auch zugeklappte). */
async function helpList(app) {
  await app.go('#/help');
  return app.until(() => app.$('#view [data-role="onboarding"] [data-step]') && app.$('#view [data-role="onboarding"]'));
}

await scenario('U5 Wärmepumpe + PV + Speicher: Messkonzept frei ab Stromzähler, HT/NT übernimmt den Hauptzähler', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  // v3.14.0 (O6, E3) — „Leer anfangen“ steht in Station 3; danach ist keine Art eingeschaltet, also gibt es noch nichts
  // zu messen (umbenannt, bis dahin „ohne Stromzähler kann das Messkonzept noch nicht beginnen“: mit Strom ohne Zähler
  // prüft das tests/onboarding.test.mjs)
  await app.until(() => wizardAt(app) === 'region');
  for (const sel of ['[data-act="next"]', 'input[name="setup-home"][value="house"]', '[data-act="next"]', 'input[name="setup-heating"][value="heat_pump"]',
    '[data-act="next"]']) await app.click(app.q(sel));
  await app.click(await app.until(() => app.q('[data-act="path-empty"]')));
  await app.until(() => !app.modal());
  let list = await helpList(app);
  t('U5: leer angefangen: keine Art, also noch kein Messkonzept; erst die Wahl der Arten', !app.step(list, 'concept')
    && app.step(list, 'household')?.dataset.status === 'next', app.steps(list).join(' '));

  // Einstellungen → Neu einrichten (Haus ohne Daten: der ganze Assistent ab „Sprache“)
  await app.go('#/settings');
  await app.click(await app.until(() => app.$('#view #btn-setup-wizard')));
  await app.until(() => wizardAt(app));   // v3.14.0 (O6) — neues Haus: Station „Sprache“; sonst „Du hast schon Daten“
  // erneuter Lauf auf einem Haus ohne Zähler: vorgewählt ist der Vorschlag aus den Antworten, nicht die Stufe Einsteiger
  // von „Leer anfangen“ (v3.14.0, Nacharbeit Merge O4+O5; bis dahin stand der Vorschlag nur daneben)
  const w = await runSetupWizard(app, { home: 'house', heating: 'heat_pump', extras: ['pv', 'battery'], values: 'hand' });
  t('U5: Strom fest an (Wärmepumpe, PV)', w.powerForced);
  t('U5: Stufe Erfahren vorgeschlagen und vorgewählt (Haus ohne Zähler), mit Hinweis auf Experte',
    w.levelSuggested === 'advanced' && w.levelChecked === 'advanced' && w.expertHint, `${w.levelSuggested} · ${w.levelChecked} · ${w.expertHint}`);
  t('U5: die PV-Arten kommen dazu, keine Heizwärme', w.summary === '3 neue Zähler: Strom, PV-Einspeisung, PV-Erzeugung', w.summary);
  const s = await srv.api('GET', '/api/settings');
  const m = await metersByUtility(srv);
  t('U5: Zähler Strom, PV-Einspeisung, PV-Erzeugung; Ausstattung gespeichert', Object.keys(m).sort().join() === 'pv_einspeisung,pv_erzeugung,strom'
    && JSON.stringify(s.setup_equipment) === '["heat_pump","battery","pv"]' && s.setup_persona === 'eigenheim-modern' && s.ui_level === 'advanced',
    `${Object.keys(m).join()} · ${JSON.stringify(s.setup_equipment)} · ${s.setup_persona} · ${s.ui_level}`);

  app = await app.reload();
  list = await helpList(app);
  t('U5: Hauszustand „Einrichtung 1 von 7“ (drei erste Stände, zweiter Stand, Verträge Strom und Einspeisung)', app.chip() === 'Einrichtung 1 von 7', app.chip());
  const concept = app.step(list, 'concept');
  t('U5: jetzt ist das Messkonzept frei (Stromzähler da) und empfohlen', ['open', 'next'].includes(concept?.dataset.status)
    && !!concept.querySelector('.onb-tag:not(.onb-tag--next)') && concept.querySelector('a')?.getAttribute('href') === '#/household/meters?art=strom&concept=1',
    txt(concept));
  // v3.14.0 (O7, D10) — empfohlen: in der Gruppe der eigenen Stufe (Erfahren, offen) mit „gehört zu Experte“, nicht mehr
  // zugeklappt unter Experte (bis O6 prüfte der Test genau das, was D10 als Befund nennt)
  t('U5: das Messkonzept (empfohlen) steht in der eigenen Stufe Erfahren, sichtbar, mit „gehört zu Experte“, nicht doppelt',
    concept?.closest('[data-group]')?.dataset.group === 'advanced' && !concept.closest('details:not([open])')
    && txt(concept.querySelector('[data-role="belongs-to"]')) === 'gehört zu Experte' && list.querySelectorAll('[data-step="concept"]').length === 1, txt(concept));

  // über den Punkt in den Assistenten „Messkonzept“
  const mainId = m.strom[0].id;
  await app.go('#/household/meters?art=strom&concept=1');
  await app.until(() => app.q('input[name="cw-tou"]'));
  t('U5: der Assistent „Messkonzept“ öffnet sich vom Punkt der Liste, PV vorgewählt', !!app.q('input[name="cw-pv"]')?.checked);
  // v3.14.0 (Nacharbeit Merge O4+O5) — die Antworten aus „Womit?“ sind vorbelegt, statt neu gefragt zu werden, und der
  // Schritt sagt das; bis dahin fragte der Assistent Speicher und Wärmepumpe noch einmal
  // v3.14.0 — das Gerät mit eigenem Tarif ist ein Vorschlag: sichtbar, markiert, weiter erst nach einer Antwort (nichts ungefragt)
  t('U5: aus „Womit?“ vorbelegt: Speicher und PV (Satz „Vorbelegt aus …“), die Wärmepumpe mit eigenem Tarif als Vorschlag',
    !!app.q('input[name="cw-battery"]')?.checked && app.q('input[name="cw-device"]:checked')?.value === 'heat_pump'
    && txt(app.q('[data-role="cw-from-setup"]')) === 'Vorbelegt aus deinen Antworten unter „Womit?“: Speicher, Photovoltaik. Stimmt etwas nicht, ändere es hier.'
    && /Wärmepumpe mit Wärmepumpentarif/.test(txt(app.q('[data-role="cw-suggest"]'))) && app.q('[data-act="next"]')?.disabled === true,
    `${app.q('input[name="cw-device"]:checked')?.value} · ${txt(app.q('[data-role="cw-from-setup"]'))} · ${txt(app.q('[data-role="cw-suggest"]'))}`);
  // ändern bleibt möglich: hier läuft die Wärmepumpe ohne eigenen Tarif über den Hauszähler (HT/NT für alles)
  await app.click(app.q('input[name="cw-device"][value=""]'));
  await app.click(app.q('input[name="cw-tou"][value="all"]'));
  for (let i = 0; i < 4 && app.q('[data-act="next"]'); i++) {
    const before = txt(app.q('[data-role="progress"]'));
    await app.click(app.q('[data-act="next"]'));
    await app.until(() => !app.modal() || txt(app.q('[data-role="progress"]')) !== before, 4000);
    const problems = txt(app.q('[data-role="cw-problems"]'));
    if (problems) throw new Error(`Messkonzept meldet: ${problems}`);
  }
  if (app.q('input[name="cw-tou"]') || app.q('[data-role="cw-actions"]')) await app.click(app.q('[data-act="next"]'));
  await app.until(() => !app.q('[data-role="concept-body"]'), 8000);
  const strom = (await srv.api('GET', '/api/utility/strom/meters')).filter(x => x.active !== false);
  const main = strom.find(x => x.id === mainId);
  const nt = strom.find(x => x.id !== mainId && /1\.8\.2/.test(x.obis || ''));
  const groups = await srv.api('GET', '/api/utility/strom/meter-groups');
  t('U5: HT/NT übernimmt den Hauptzähler: er zählt 1.8.1 (HT), ein neuer NT-Zähler 1.8.2, beide in einer Gruppe',
    /1\.8\.1/.test(main?.obis || '') && !!nt && !!main.meter_group_id && nt.meter_group_id === main.meter_group_id
    && groups.some(g => g.id === main.meter_group_id),
    JSON.stringify(strom.map(x => [x.id === mainId ? 'haupt' : x.name, x.obis, x.meter_group_id])) + ' · ' + JSON.stringify(groups.map(g => g.id)));

  app = await app.reload();
  list = await helpList(app);
  t('U5: danach ist das Messkonzept geschafft', app.step(list, 'concept')?.dataset.status === 'done', txt(app.step(list, 'concept')));
});

await scenario('U5 zur Miete mit Wärmepumpe: Assistent und Liste empfehlen das Messkonzept gleich', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app));   // v3.14.0 (O6) — neues Haus: Station „Sprache“; sonst „Du hast schon Daten“
  const w = await runSetupWizard(app, { home: 'rent', heating: 'heat_pump', extras: ['battery', 'ev'], values: 'hand', level: 'expert' });
  const s = await srv.api('GET', '/api/settings');
  t('U5 Miete: Persona Mieterin, Ausstattung Wärmepumpe, Speicher, E-Auto gespeichert', s.setup_persona === 'mieterin'
    && JSON.stringify(s.setup_equipment) === '["heat_pump","battery","ev"]' && w.powerForced, JSON.stringify(s.setup_equipment));
  const W = await app.module('components/setup-wizard.js');
  const wizardSays = W.conceptStepFor(s.active_utilities, W.answersFromHousehold(s));
  app = await app.reload();
  const list = await helpList(app);
  const concept = app.step(list, 'concept');
  t('U5 Miete: die Liste empfiehlt das Messkonzept wie der Assistent', wizardSays === true && ['open', 'next'].includes(concept?.dataset.status)
    && !!concept.querySelector('.onb-tag:not(.onb-tag--next)'), `Assistent ${wizardSays} · Liste ${concept?.dataset.status} ${txt(concept)}`);
  // v3.14.0 (Nacharbeit Merge O4+O5) — der Satz im Messkonzept nennt nur, was der Schritt übernimmt: ein Gerät (die
  // Wärmepumpe, nicht daneben die Wallbox), kein Speicher ohne PV
  await app.go('#/household/meters?art=strom&concept=1');
  await app.until(() => app.q('input[name="cw-device"]'));
  // v3.14.0 — die Wärmepumpe mit eigenem Tarif als Vorschlag (bestätigen oder abwählen), ohne Satz „Vorbelegt aus …“ daneben
  t('U5 Miete: im Messkonzept die Wärmepumpe als Vorschlag, kein E-Auto daneben, kein Speicher ohne PV',
    app.q('input[name="cw-device"]:checked')?.value === 'heat_pump' && !app.q('input[name="cw-battery"]')?.checked
    && /Wärmepumpe mit Wärmepumpentarif/.test(txt(app.q('[data-role="cw-suggest"]'))) && !/Wallbox/.test(txt(app.q('[data-role="cw-suggest"]')))
    && !app.q('[data-role="cw-from-setup"]'),
    `${app.q('input[name="cw-device"]:checked')?.value} · ${txt(app.q('[data-role="cw-suggest"]'))}`);
  await app.click(app.q('.modal__close'));
  await app.until(() => !app.q('input[name="cw-device"]'));
  // erneut „Neu einrichten“: die Wärmepumpe ist vorgewählt (die gespeicherte Ausstattung)
  await app.go('#/settings');
  await app.click(await app.until(() => app.$('#view #btn-setup-wizard')));
  await app.click(await app.until(() => app.q('[data-act="path-setup"]')));
  await app.click(app.q('[data-act="next"]'));
  await app.click(app.q('[data-act="next"]'));
  t('U5 Miete: erneuter Lauf: Wärmepumpe vorgewählt', app.q('input[name="setup-heating"]:checked')?.value === 'heat_pump', app.q('input[name="setup-heating"]:checked')?.value);
});

// v3.14.0 — die gespeicherte Ausstattung allein trägt die Empfehlung der Liste. Seit „Einrichten“ die Wärmepumpe auch als
// „Heizwärme kommt aus: Strom“ einträgt, empfiehlt die Liste das Messkonzept bei einer Wärmepumpe zusätzlich über diesen
// Weg; mit E-Auto und ohne eigene Heizung gibt es nur die Ausstattung
await scenario('U5 zur Miete mit E-Auto, ohne eigene Heizung: die Liste empfiehlt das Messkonzept aus der Ausstattung', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app));
  await runSetupWizard(app, { home: 'rent', heating: 'none', extras: ['ev'], values: 'hand', level: 'expert' });
  const s = await srv.api('GET', '/api/settings');
  t('U5 E-Auto: gespeichert sind Ausstattung E-Auto und keine Heizquelle', JSON.stringify(s.setup_equipment) === '["ev"]' && !s.waerme_energietraeger,
    `${JSON.stringify(s.setup_equipment)} · ${s.waerme_energietraeger}`);
  app = await app.reload();
  const list = await helpList(app);
  const concept = app.step(list, 'concept');
  t('U5 E-Auto: die Liste empfiehlt das Messkonzept (allein aus der gespeicherten Ausstattung)', ['open', 'next'].includes(concept?.dataset.status)
    && !!concept.querySelector('.onb-tag:not(.onb-tag--next)'), txt(concept));
});

// v3.14.0 — Balkonkraftwerk (#100): eigene Wahl im Assistenten, nur der Zähler der Erzeugung mit dem Haken, kein
// Einspeisezähler; die Liste führt zu „Eigenverbrauch annehmen“, das Messkonzept ist nicht empfohlen, „Neu einrichten“
// wählt das Balkonkraftwerk wieder vor (und legt keinen Einspeisezähler an)
await scenario('U5 Wohnung mit Balkonkraftwerk: nur PV-Erzeugung mit Haken, „Eigenverbrauch annehmen“ bis zum Feld', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app));
  const w = await runSetupWizard(app, { home: 'flat', heating: 'fernwaerme', extras: ['balcony'], values: 'hand', level: 'beginner' });
  t('U5 Balkon: Strom fest an, „Fertig“ nennt die PV-Erzeugung als Balkonkraftwerk',
    w.powerForced && w.summary === '3 neue Zähler: Strom, Fernwärme, PV-Erzeugung als Balkonkraftwerk', w.summary);
  const m = await metersByUtility(srv);
  t('U5 Balkon: Zähler Strom, Fernwärme, PV-Erzeugung mit Haken „Balkonkraftwerk“, kein Einspeisezähler',
    Object.keys(m).sort().join() === 'fernwaerme,pv_erzeugung,strom' && m.pv_erzeugung.length === 1 && m.pv_erzeugung[0].plug_in === true,
    `${Object.keys(m).join()} · ${JSON.stringify(m.pv_erzeugung?.map(x => x.plug_in))}`);
  const s = await srv.api('GET', '/api/settings');
  t('U5 Balkon: keine PV-Einspeisung eingeschaltet, keine Ausstattung „PV“', !s.active_utilities.includes('pv_einspeisung')
    && JSON.stringify(s.setup_equipment) === '[]', `${s.active_utilities.join()} · ${JSON.stringify(s.setup_equipment)}`);

  app = await app.reload();
  let list = await helpList(app);
  const sc = app.step(list, 'selfConsumption');
  t('U5 Balkon: „Eigenverbrauch annehmen“ steht für Einsteiger sichtbar in den Grundlagen, empfohlen, mit Link zum Feld',
    ['open', 'next'].includes(sc?.dataset.status) && sc.closest('[data-group]')?.dataset.group === 'basics' && !sc.closest('details:not([open])')
    && sc.querySelector('a')?.getAttribute('href') === '#/household/utilities?field=pv_assumed_self_consumption_pct', txt(sc));
  t('U5 Balkon: das Messkonzept ist nicht empfohlen (kein Einspeisezähler)', app.step(list, 'concept')?.dataset.status === 'optional'
    && !app.step(list, 'concept')?.querySelector('.onb-tag:not(.onb-tag--next)'), txt(app.step(list, 'concept')));
  // der Link führt zum Feld, auch als Einsteiger (die Karte steht sonst erst ab „Erfahren“)
  await app.go('#/household/utilities?field=pv_assumed_self_consumption_pct');
  const field = await app.until(() => app.$('#view [data-key="pv_assumed_self_consumption_pct"]'));
  t('U5 Balkon: der Link öffnet Haushalt → Verbrauchsarten am Feld „Eigenverbrauch angenommen“, trotz Stufe Einsteiger',
    !!field && !field.closest('[data-min-level]'), field?.outerHTML.slice(0, 160));
  await srv.api('PATCH', '/api/settings', { pv_assumed_self_consumption_pct: 70 });
  app = await app.reload();
  list = await helpList(app);
  t('U5 Balkon: mit einem Anteil ist der Punkt geschafft', app.step(list, 'selfConsumption')?.dataset.status === 'done', txt(app.step(list, 'selfConsumption')));

  // „Neu einrichten“: das Balkonkraftwerk ist vorgewählt (der Haken am Zähler), „Übernehmen“ legt keinen Einspeisezähler an
  await app.go('#/settings');
  await app.click(await app.until(() => app.$('#view #btn-setup-wizard')));
  await app.until(() => wizardAt(app));
  const again = await runSetupWizard(app, { home: 'flat', heating: 'fernwaerme', values: 'hand' });
  const after = await metersByUtility(srv);
  t('U5 Balkon: erneuter Lauf wählt das Balkonkraftwerk vor, nicht Photovoltaik; danach kein Einspeisezähler',
    again.prefill.extras.join() === 'balcony' && !after.pv_einspeisung && after.pv_erzeugung?.length === 1 && after.pv_erzeugung[0].plug_in === true,
    `${again.prefill.extras.join()} · ${Object.keys(after).join()}`);
});

finish('usecase-u5');
