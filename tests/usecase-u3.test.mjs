// =====================================================================
// v3.14.0 (Onboarding O5) — Szenario U3: Mieterin mit Strom, Heizwärme und Wasser, Einsteigerin.
//
//   node tests/usecase-u3.test.mjs
//
// Echter Server mit leerem Datenordner, die echte App (tests/usecase-app.mjs): Startbildschirm → „Mein Haus
// einrichten“ (zur Miete, Wasser, Heizung über einen Wärmezähler) → Stufe Einsteiger vorgeschlagen → drei Zähler →
// Liste „Erste Schritte“: Du bist bei den Grundlagen, Erfahren und Experte zugeklappt (nichts fehlt, nichts drängt),
// der Wasservertrag freiwillig (über die Nebenkosten), Heizwärme ohne Vertragspunkt, das Mietverhältnis unter
// Erfahren, das Messkonzept nicht empfohlen. Die Regeln einzeln: tests/onboarding.test.mjs (U3).
// =====================================================================
import { t, txt, scenario, finish, startServer, openApp, runSetupWizard, metersByUtility, overviewList, wizardAt, sleep } from './usecase-app.mjs';

await scenario('U3 Mieterin: Strom, Heizwärme, Wasser', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app));   // v3.14.0 (O6) — neues Haus: Station „Sprache“; sonst „Du hast schon Daten“
  // v3.14.0 — die Heizkostenabrechnung nennt Gas: Antwort auf „Womit wird die Wärme erzeugt?“
  const w = await runSetupWizard(app, { home: 'rent', water: true, heating: 'waerme', heatSource: 'gas', values: 'hand' });
  t('U3: unter „Heizwärme“ die Unterfrage nach der Quelle, vorgewählt „Weiß ich nicht“', w.heatSourceOffered && w.heatSourceDefault === 'unknown',
    `${w.heatSourceOffered} · ${w.heatSourceDefault}`);
  t('U3: Stufe Einsteiger vorgeschlagen', w.levelSuggested === 'beginner' && !w.expertHint, w.levelSuggested);
  t('U3: drei neue Zähler angekündigt (Strom, Wasser, Heizwärme)', w.summary === '3 neue Zähler: Strom, Wasser, Heizwärme', w.summary);
  const m = await metersByUtility(srv);
  const s = await srv.api('GET', '/api/settings');
  t('U3: genau drei Zähler, Miete, Persona Mieterin, Stufe Einsteiger', Object.keys(m).sort().join() === 'strom,waerme,wasser'
    && s.wohnverhaeltnis === 'miete' && s.setup_persona === 'mieterin' && s.ui_level === 'beginner' && JSON.stringify(s.setup_equipment) === '[]',
    `${Object.keys(m).join()} · ${s.wohnverhaeltnis} · ${s.ui_level}`);

  app = await app.reload();
  const list = await overviewList(app);
  const group = (id) => app.$(`[data-group="${id}"]`, list);
  t('U3: „Du bist hier“ an den Grundlagen, die Grundlagen offen', !!app.$('[data-role="here"]', group('basics')) && group('basics')?.tagName === 'SECTION');
  // v3.15.0 (Feinschliff fs3, fs-F7) — zugeklappt im einen Aufklapper der App (section.fold), nicht mehr als <details>
  const shut = (g) => !!g?.matches('section.fold') && !g.classList.contains('fold--open');
  t('U3: Erfahren und Experte zugeklappt, nicht entfernt', shut(group('advanced')) && shut(group('expert')),
    `${group('advanced')?.className}/${group('expert')?.className}`);
  t('U3: als Nächstes ein Punkt der Grundlagen (keiner aus Erfahren oder Experte)', app.$('[data-status="next"]', list)?.closest('[data-group]')?.dataset.group === 'basics'
    && !app.$('[data-group="expert"] [data-status="next"], [data-group="expert"] [data-status="open"]', list), app.steps(list).join(' '));
  t('U3: Mietverhältnis steht unter Erfahren (mit Link)', app.step(group('advanced'), 'tenancy')?.querySelector('a')?.getAttribute('href') === '#/tenancy');
  t('U3: Wasservertrag freiwillig (über die Nebenkosten), Strom mit Vertragspunkt, Heizwärme ohne',
    app.step(list, 'contract', 'wasser')?.dataset.status === 'optional' && ['open', 'next'].includes(app.step(list, 'contract', 'strom')?.dataset.status)
    && !app.step(list, 'contract', 'waerme'), app.steps(group('basics')).join(' '));
  t('U3: der Satz am Wasservertrag nennt die Nebenkosten', /Nebenkosten/.test(txt(app.step(list, 'contract', 'wasser'))), txt(app.step(list, 'contract', 'wasser')));
  t('U3: Messkonzept nicht empfohlen (freiwillig)', app.step(group('expert'), 'concept')?.dataset.status === 'optional'
    && !/empfohlen/i.test(txt(app.step(group('expert'), 'concept'))), txt(app.step(group('expert'), 'concept')));
  t('U3: Hauszustand zählt den freiwilligen Wasservertrag nicht: Einrichtung 1 von 6', app.chip() === 'Einrichtung 1 von 6', app.chip());

  // v3.14.0 — Handrechnung CO₂: Heizwärme 1.000 → 1.500 kWh im Januar 2025 (500 kWh) mit „Heizwärme kommt aus: Gas“,
  // Faktor Gas 182 g/kWh (Vorgabe Deutschland) → 500 × 182 / 1000 = 91,0 kg
  t('U3: Heizwärme kommt aus Gas (Antwort der Unterfrage), CO₂ Gas 182 g/kWh', s.waerme_energietraeger === 'gas' && s.co2_gas === 182,
    `${s.waerme_energietraeger} · ${s.co2_gas}`);
  const heat = m.waerme[0].id;
  for (const [date, counter] of [['2025-01-01', 1000], ['2025-02-01', 1500]]) await srv.api('POST', '/api/utility/waerme/readings', { meter_id: heat, date, counter });
  const jan = (await srv.api('GET', '/api/utility/waerme/consumption')).meters.find(e => e.meter.id === heat)?.monthly.find(r => r.ym === '2025-01');
  t('U3: Januar 2025 500 kWh Heizwärme, CO₂ 91,0 kg (500 × 182 g)', jan?.kwh === 500 && jan?.co2_kg === 91, JSON.stringify(jan && { kwh: jan.kwh, co2: jan.co2_kg }));
});

// v3.14.0 — „Weiß ich nicht“ (vorgewählt) lässt „Heizwärme kommt aus“ leer, wie bisher: Heizwärme ohne CO₂
await scenario('U3 Quelle der Heizwärme unbekannt', async () => {
  const srv = await startServer();
  const app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app));
  await runSetupWizard(app, { home: 'rent', heating: 'waerme', values: 'hand' });
  const s = await srv.api('GET', '/api/settings');
  const heat = (await metersByUtility(srv)).waerme[0].id;
  for (const [date, counter] of [['2025-01-01', 1000], ['2025-02-01', 1500]]) await srv.api('POST', '/api/utility/waerme/readings', { meter_id: heat, date, counter });
  const jan = (await srv.api('GET', '/api/utility/waerme/consumption')).meters.find(e => e.meter.id === heat)?.monthly.find(r => r.ym === '2025-01');
  t('U3 unbekannt: „Heizwärme kommt aus“ bleibt leer, CO₂ der Heizwärme 0', s.waerme_energietraeger === null && jan?.kwh === 500 && jan?.co2_kg === 0,
    `${s.waerme_energietraeger} · ${JSON.stringify(jan && { kwh: jan.kwh, co2: jan.co2_kg })}`);
});

await scenario('U3 als Mitglied: Mietverhältnis ja, Ort nein', async () => {
  const srv = await startServer({ proxy: true });
  await srv.api('POST', '/api/household/setup', { utilities: ['strom', 'wasser', 'waerme'] });
  await srv.api('PATCH', '/api/settings', { wohnverhaeltnis: 'miete', setup_persona: 'mieterin', setup_pending: false, ui_level: 'beginner' });
  const app = await openApp(srv, '#/help', { person: 'Mitglied' });
  const list = await app.until(() => app.$('#view [data-role="onboarding"] [data-step]') && app.$('#view [data-role="onboarding"]'));
  const ids = app.steps(list).map(x => x.split('=')[0]);
  t('U3 Mitglied: Mietverhältnis in der Liste, Ort und Home Assistant nicht', ids.includes('tenancy') && !ids.includes('location') && !ids.includes('homeAssistant'), ids.join(','));
});


// v3.14.0 (O6, E2) — „Später weitermachen“ merkt die Antworten auf diesem Gerät (nicht auf dem Server); beim nächsten Öffnen
// fragt der Assistent „Weitermachen bei Schritt n?“; „Abbrechen“ verwirft den Entwurf
await scenario('U3 Später weitermachen', async () => {
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  await app.until(() => wizardAt(app) === 'region');
  for (const sel of ['[data-act="next"]', 'input[name="setup-home"][value="rent"]', '[data-act="next"]', 'input[name="setup-water"]',
    'input[name="setup-heating"][value="waerme"]', '[data-act="next"]', 'input[name="setup-look"][value="setup"]', '[data-act="next"]']) await app.click(app.q(sel));
  t('U3 Später: bei „Hast du schon Daten?“', wizardAt(app) === 'source');
  await app.click(app.q('[data-act="later"]'));
  await app.until(() => !app.modal());
  const s0 = await srv.api('GET', '/api/settings');
  t('U3 Später: nichts auf dem Server (keine Zähler, Einrichtung offen)', (await srv.api('GET', '/api/meters-overview')).utilities.every(u => !u.meters.length)
    && s0.setup_pending === true && s0.household_state?.state === 'new');
  app = await app.reload();
  const box = await app.until(() => app.q('[data-role="setup-draft"]'));
  t('U3 Später: beim nächsten Öffnen „Weitermachen bei Schritt 4 (Daten)?“', /Weitermachen bei Schritt 4/.test(txt(box)), txt(box));
  await app.click(app.q('[data-act="draft-resume"]'));
  t('U3 Später: weiter bei „Hast du schon Daten?“', wizardAt(app) === 'source' && txt(app.q('[data-role="progress"]')) === 'Schritt 4 von 6 · Daten');
  await app.click(app.q('[data-act="back"]')); await app.click(app.q('[data-act="back"]'));
  t('U3 Später: die Antworten sind da (zur Miete, Wasser, Wärmezähler)', wizardAt(app) === 'utilities' && !!app.q('input[name="setup-heating"][value="waerme"]')?.checked
    && !!app.q('input[name="setup-water"]')?.checked);
  await app.click(app.q('[data-act="skip"]'));
  app = await app.reload();
  await app.until(() => wizardAt(app) === 'region');
  t('U3 Abbrechen: der Entwurf ist verworfen, der Assistent beginnt ohne Rückfrage', !app.q('[data-role="setup-draft"]'));
});

finish('usecase-u3');
