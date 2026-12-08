// =====================================================================
// v3.14.0 (Onboarding O5) — Szenario U9: neu anfangen und zurück.
//
//   node tests/usecase-u9.test.mjs
//
// Echter Server, die echte App (tests/usecase-app.mjs), jedes Neuladen eine neue Seite. Ein Haus mit Strom und Wasser
// (Stände, Vertrag), dann wie ein Nutzer:
//   1. Daten und Sicherung → Gefahrenbereich → „Neu anfangen“ → „Zähler und Verträge behalten“: der Dialog sagt, was
//      geht und was bleibt, und dass vorher eine Sicherung entsteht; erst das Wort gibt den Knopf frei → die App lädt
//      neu: Zähler und Vertrag da, die Stände weg, kein Startbildschirm, die Liste fängt bei den Ständen wieder an.
//   2. Die Sicherung „vor Neu anfangen“ aus der Liste der Sicherungen zurückholen → die Stände sind wieder da.
//   3. Zähler samt Daten löschen: der Dialog zählt, was mitgeht; eine Sicherung „vor Löschen eines Zählers“ entsteht.
//   4. „Neu anfangen“ ganz leer aus der Liste „Erste Schritte“: falsches Wort → nichts; richtiges Wort → leeres Haus,
//      der Startbildschirm kommt.
//   5. Vom Startbildschirm „Sicherung einspielen“ → die Sicherung von vorhin zurückholen → das Haus ist wieder da.
// Dazu ein Durchlauf als Mitglied (kein Neu anfangen). Die Wege des Servers: tests/unit/Http/HouseholdResetTest.php.
// =====================================================================
import { t, txt, scenario, finish, startServer, openApp, metersByUtility, daysAgo, wizardAt, sleep, runSetupWizard } from './usecase-app.mjs';

async function household(srv) {
  const setup = await srv.api('POST', '/api/household/setup', { utilities: ['strom', 'wasser'] });
  const id = (u) => setup.created.find(m => m.utility === u).id;
  for (const [u, a, b] of [['strom', 1000, 1250], ['wasser', 40, 44]]) {
    await srv.api('POST', `/api/utility/${u}/readings`, { meter_id: id(u), date: daysAgo(40), counter: a });
    await srv.api('POST', `/api/utility/${u}/readings`, { meter_id: id(u), date: daysAgo(5), counter: b });
  }
  await srv.api('POST', '/api/utility/strom/contracts', { meter_id: id('strom'), provider: 'Beispielstrom', tariff_name: 'Basis', start: daysAgo(60),
    working_prices: [{ from: daysAgo(60), ct_per_kwh: 30 }], base_prices: [{ from: daysAgo(60), eur_per_month: 10 }] });
  await srv.api('PATCH', '/api/settings', { setup_pending: false, ui_level: 'beginner' });
  return { strom: id('strom'), wasser: id('wasser') };
}
const readingCount = async (srv) => (await srv.api('GET', '/api/utility/strom/readings')).length + (await srv.api('GET', '/api/utility/wasser/readings')).length;
const snaps = async (srv) => await srv.api('GET', '/api/backup/snapshots');

/** Im offenen Dialog „Neu anfangen“: Weg wählen, Wort tippen; liefert, ob der Knopf vorher gesperrt war. */
async function resetDialog(app, mode, word) {
  const dlg = await app.until(() => app.q('[data-role="reset-word"]') && app.modal());
  if (!dlg) throw new Error('kein Dialog „Neu anfangen“');
  if (mode) await app.click(app.q(`input[name="reset-mode"][value="${mode}"]`));
  const lockedBefore = !!app.q('[data-act="reset"]')?.disabled;
  app.type(app.q('[data-role="reset-word"]'), word);
  return { dlg, lockedBefore };
}

await scenario('U9 neu anfangen: Struktur behalten, zurückholen, Zähler samt Daten, ganz leer, Sicherung', async () => {
  const srv = await startServer();
  const ids = await household(srv);
  let app = await openApp(srv, '#/settings');
  // getrennte Namen: „Neu einrichten“ (Für dich) löscht nichts und nennt den Weg zu „Neu anfangen“
  const hint = txt(await app.until(() => app.$('#view [data-role="setup-restart-hint"]')));
  t('U9: unter „Neu einrichten“ steht, dass die Werte bleiben, und wo „Neu anfangen“ liegt', /Deine Werte bleiben/.test(hint)
    && hint.includes('Daten und Sicherung') && hint.includes('Neu anfangen'), hint);
  await app.go('#/settings/data');

  // 1. Zähler und Verträge behalten
  await app.click(await app.until(() => app.$('#view #reset-card #btn-reset')));
  const { dlg, lockedBefore } = await resetDialog(app, 'keep_structure', 'NEU');
  const gone = txt(app.q('[data-role="reset-gone"]')), kept = txt(app.q('[data-role="reset-kept"]'));
  t('U9: „Neu anfangen“ sagt, was geht und was bleibt (Struktur behalten)', /Ablesungen|Stände/.test(gone) && /Zähler/.test(kept) && /Verträge/.test(kept),
    `geht: ${gone.slice(0, 90)} · bleibt: ${kept.slice(0, 90)}`);
  t('U9: … und dass vorher eine Sicherung entsteht', /Sicherung/.test(txt(app.q('[data-role="reset-backup"]'))), txt(app.q('[data-role="reset-backup"]')));
  t('U9: … und nennt „Neu einrichten“ als Weg ohne Löschen', txt(app.q('[data-role="reset-wizard"]')).includes('Neu einrichten'), txt(app.q('[data-role="reset-wizard"]')));
  t('U9: der Knopf ist gesperrt, bis das Wort stimmt', lockedBefore && !app.q('[data-act="reset"]').disabled, txt(dlg.querySelector('.modal__title')));
  await app.click(app.q('[data-act="reset"]'));
  app = await app.expectReload(15000);
  const m1 = await metersByUtility(srv);
  t('U9: nach dem Neuladen: Zähler und Vertrag da, die Stände weg, eine Sicherung „vor Neu anfangen“', Object.keys(m1).sort().join() === 'strom,wasser'
    && (await srv.api('GET', '/api/utility/strom/contracts')).length === 1 && (await readingCount(srv)) === 0
    && (await snaps(srv)).some(s => s.reason === 'reset'), `${Object.keys(m1).join()} · ${await readingCount(srv)} Stände`);
  t('U9: … kein Assistent (das Haus bleibt eingerichtet), die Meldung nennt die Sicherung', !wizardAt(app) && /pre-reset-/.test(txt(app.$('.toast-stack'))), txt(app.$('.toast-stack')));
  await app.go('#/');
  const list = await app.until(() => app.$('#view [data-role="onboarding"] [data-step]') && app.$('#view [data-role="onboarding"]'));
  t('U9: Hauszustand „Einrichtung 2 von 6“ (Zähler und Vertrag Strom geblieben)', app.chip() === 'Einrichtung 2 von 6', app.chip());
  // v3.14.0 (O6) — der Server zählt die Grundlagen wie die Liste (household_state, HouseholdService::basicsFrom über basicsFacts)
  { const hs = (await srv.api('GET', '/api/settings')).household_state;
    t('U9: der Server zählt dieselben Grundlagen (2 von 6)', hs?.basics_done === 2 && hs?.basics_total === 6, JSON.stringify(hs)); }
  t('U9: die Liste fängt bei den Ständen wieder an (erster Stand Strom als Nächstes)', app.$('[data-status="next"]', list)?.dataset.step === 'firstReading', app.steps(list).join(' '));

  // 2. Sicherung zurückholen
  await app.go('#/settings/data');
  const resetSnap = (await snaps(srv)).find(s => s.reason === 'reset');
  await app.click(await app.until(() => app.$(`#view [data-snap-restore="${resetSnap.name}"]`)));
  await app.click(await app.until(() => app.q('[data-act="ok"]')));
  app = await app.expectReload(15000);
  t('U9: Sicherung „vor Neu anfangen“ zurückgeholt: die Stände sind wieder da', (await readingCount(srv)) === 4, `${await readingCount(srv)} Stände`);

  // 3. Zähler samt Daten löschen
  await app.go('#/household/meters?art=wasser');
  await app.click(await app.until(() => app.$(`#view [data-delete-meter="${ids.wasser}"]`)));
  const md = await app.until(() => app.q('[data-role="mdel-counts"]') && app.modal());
  t('U9: Zähler löschen: der Dialog zählt, was mitgeht (2 Ablesungen)', txt(md?.querySelector('[data-role="mdel-counts"]')).includes('2 Ablesungen'),
    txt(md?.querySelector('[data-role="mdel-counts"]')));
  await app.click(app.q('[data-act="with-data"]'));
  await app.until(() => !app.modal());
  t('U9: … weg samt Daten, eine Sicherung „vor Löschen eines Zählers“', !(await metersByUtility(srv)).wasser && (await snaps(srv)).some(s => s.reason === 'delete'));

  // 4. ganz leer aus der Liste „Erste Schritte“
  await app.go('#/help');
  const link = await app.until(() => app.$('#view [data-role="onboarding"] [data-act="onb-reset"]'));
  t('U9: die Liste bietet „Neu anfangen“ an (Daten und Sicherung)', link?.getAttribute('href') === '#/settings/data?reset=1', link?.getAttribute('href'));
  await app.go(link.getAttribute('href'));
  const r2 = await resetDialog(app, null, 'nein');
  t('U9: ganz leer ist vorgewählt; ein falsches Wort gibt den Knopf nicht frei', app.q('input[name="reset-mode"]:checked')?.value === 'empty'
    && app.q('[data-act="reset"]').disabled && r2.lockedBefore);
  app.type(app.q('[data-role="reset-word"]'), 'neu');
  await app.click(app.q('[data-act="reset"]'));
  app = await app.expectReload(15000);
  const paths = await app.until(() => wizardAt(app) === 'region');
  const s9 = await srv.api('GET', '/api/settings');
  t('U9: ganz leer: keine Zähler, das Haus ist wieder neu, der Assistent kommt (Station „Sprache“)', !!paths && Object.keys(await metersByUtility(srv)).length === 0
    && s9.setup_pending === true && s9.household_state?.state === 'new', s9.household_state?.state);

  // 5. aus Station „Sprache“ (klein „Sicherung einspielen“) die Sicherung zurückholen
  await app.click(app.q('[data-role="start-more"] [data-act="restore"]'));
  t('U9: „Sicherung einspielen“ führt zu Daten und Sicherung', app.hash.startsWith('#/settings/data') && !!app.$('#view #backup-card'), app.hash);
  const last = (await snaps(srv)).filter(s => s.reason === 'reset').sort((a, b) => String(b.created_at).localeCompare(String(a.created_at)))[0];
  await app.click(await app.until(() => app.$(`#view [data-snap-restore="${last.name}"]`)));
  await app.click(await app.until(() => app.q('[data-act="ok"]')));
  app = await app.expectReload(15000);
  const back = await metersByUtility(srv);
  t('U9: zurückgeholt: Strom mit seinen Ständen, kein Assistent', !!back.strom && (await srv.api('GET', '/api/utility/strom/readings')).length === 2
    && !wizardAt(app), Object.keys(back).join());
});

await scenario('U9 als Mitglied: kein Neu anfangen', async () => {
  const srv = await startServer({ proxy: true });
  await household(srv);
  const app = await openApp(srv, '#/settings/data', { person: 'Mitglied' });
  await app.settle();
  t('U9 Mitglied: Daten und Sicherung ohne Gefahrenbereich „Neu anfangen“', !app.$('#view #btn-reset'), txt(app.view()).slice(0, 120));
  await srv.api('POST', '/api/backup/snapshot', {}, { as: 'Mitglied' });
  await app.go('#/settings/general'); await app.go('#/settings/data');
  t('U9 Mitglied: Snapshots zum Herunterladen, ohne Zurückholen und Löschen', !!app.$('#view #snap-list a[download]')
    && !app.$('#view [data-snap-restore]') && !app.$('#view [data-snap-delete]'), txt(app.$('#view #snap-list')).slice(0, 120));
  await app.go('#/help');
  const list = await app.until(() => app.$('#view [data-role="onboarding"]'));
  t('U9 Mitglied: die Liste ohne „Neu anfangen“', !!list && !app.$('[data-act="onb-reset"]', list));
  await app.go('#/settings/data?reset=1');
  await app.until(() => app.modal(), 800);
  t('U9 Mitglied: #/settings/data?reset=1 öffnet keinen Dialog', !app.q('[data-role="reset-word"]'));
  t('U9 Mitglied: der Server lässt Mitglieder nicht neu anfangen (403)',
    (await srv.api('POST', '/api/household/reset', { mode: 'empty', confirm: 'NEU' }, { as: 'Mitglied', raw: true })).status === 403);
});


// v3.14.0 (O6, D19) — „Neu einrichten“ im reifen Haus mit zwei Personen läuft als Ergänzen: „Du hast schon Daten“, keine
// Station „Ansehen“, vor dem Übernehmen die Folgen (Personen, Termine, Verbindungen bleiben); es fügt nur hinzu
await scenario('U9 Ergänzen im reifen Haus mit zwei Personen', async () => {
  const srv = await startServer({ proxy: true });
  const ids = await household(srv);
  await srv.api('GET', '/api/session', undefined, { as: 'Mitglied' });   // die zweite Person meldet sich an
  const st = (await srv.api('GET', '/api/settings')).household_state;
  t('U9 Ergänzen: eingerichtet (Assistent, Daten, zwei Zugänge)', ['setup', 'ready'].includes(st?.state) && st?.set_up.includes('accounts'), JSON.stringify(st));
  const stM = (await srv.api('GET', '/api/settings', undefined, { as: 'Mitglied' })).household_state;
  t('U9 Ergänzen: ein Mitglied sieht Zustand und Grundlagen, nicht die Gründe und Verbindungen (wie /api/auth/token)', stM?.state === st?.state
    && stM?.basics_total === st?.basics_total && !('set_up' in (stM || {})) && !('connections' in (stM || {})), JSON.stringify(stM));
  let app = await openApp(srv, '#/');
  await sleep(500); await app.settle();
  t('U9 Ergänzen: kein Assistent von selbst', !wizardAt(app));
  await app.go('#/settings/general');
  await app.click(await app.until(() => app.$('#btn-setup-wizard')));
  await app.until(() => wizardAt(app) === 'existing');
  const people = (await srv.api('GET', '/api/people'));
  const n = (Array.isArray(people) ? people : people?.people || []).length;
  const w = await runSetupWizard(app, { home: 'house', heating: 'gas', values: 'hand' });
  t('U9 Ergänzen: fünf Stationen, ohne „Ansehen oder einrichten“ und ohne „Hast du schon Daten?“', !w.path.includes('look') && !w.path.includes('source')
    && w.steps[0] === 'Schritt 1 von 5 · Sprache', w.path.join());
  t(`U9 Ergänzen: vor dem Übernehmen die Folgen (${n} Personen bleiben)`, n >= 2 && w.consequences.includes(`${n} Personen`) && /Ergänzen fügt nur hinzu/.test(w.consequences),
    w.consequences);
  t('U9 Ergänzen: der letzte Knopf „Übernehmen“, ein neuer Zähler (Gas)', w.last === 'Übernehmen' && w.summary === '1 neuer Zähler: Gas', `${w.last} · ${w.summary}`);
  const s = await srv.api('GET', '/api/settings');
  t('U9 Ergänzen: Gas dazu, Strom und Wasser bleiben eingeschaltet mit ihren Ständen', JSON.stringify(s.active_utilities) === '["gas","strom","wasser"]'
    && (await readingCount(srv)) === 4 && (await srv.api('GET', `/api/utility/strom/meters`)).some(m => m.id === ids.strom), JSON.stringify(s.active_utilities));
  app = await app.reload();
  await sleep(400); await app.settle();
  t('U9 Ergänzen: danach wieder kein Assistent von selbst', !wizardAt(app));
});

finish('usecase-u9');
