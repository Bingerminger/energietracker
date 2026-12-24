// =====================================================================
// v3.14.0 (Onboarding O5) — Szenario U10: beim Erststart eine Sicherung einspielen.
//
//   node tests/usecase-u10.test.mjs
//
// Zwei echte Server: auf dem ersten ein Haus mit Daten und daraus die Sicherung (Datei, wie „Sicherung herunterladen“);
// der zweite ist neu. In der echten App (tests/usecase-app.mjs): Startbildschirm → „Sicherung einspielen“ → Daten und
// Sicherung → die Datei wählen → die Vorschau sagt, was ersetzt wird → einspielen → die App lädt neu: der Haushalt ist
// da, kein Startbildschirm, die Liste kennt die Stände. Dazu ein Durchlauf als Mitglied (der Startbildschirm ohne
// „Sicherung einspielen“, kein Einspielen). Die Rundreise der Sicherung prüft PHPUnit (BackupService).
// =====================================================================
import { t, txt, scenario, finish, startServer, openApp, metersByUtility, daysAgo, wizardAt } from './usecase-app.mjs';
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { randomBytes, createHash } from 'node:crypto';

async function backupFile() {
  const src = await startServer();
  const setup = await src.api('POST', '/api/household/setup', { utilities: ['gas', 'strom'] });
  const id = (u) => setup.created.find(m => m.utility === u).id;
  for (const [u, a, b] of [['gas', 5000, 5120], ['strom', 2000, 2180]]) {
    await src.api('POST', `/api/utility/${u}/readings`, { meter_id: id(u), date: daysAgo(45), counter: a });
    await src.api('POST', `/api/utility/${u}/readings`, { meter_id: id(u), date: daysAgo(4), counter: b });
  }
  await src.api('PATCH', '/api/settings', { setup_pending: false, ui_level: 'advanced', wohnverhaeltnis: 'eigentum' });
  const data = await src.api('GET', '/api/backup/export');
  src.stop();
  return JSON.stringify(data);
}

await scenario('U10 Sicherung beim Erststart einspielen', async () => {
  const file = await backupFile();
  const srv = await startServer();
  let app = await openApp(srv, '#/');
  const restore = await app.until(() => app.q('[data-role="start-more"] [data-act="restore"]'));
  // v3.14.0 (O6) — umbenannt (bis dahin „der Startbildschirm bietet … an“): klein in Station 1 „Sprache“
  t('U10: der Assistent bietet in „Sprache“ „Sicherung einspielen“ an', txt(restore) === 'Sicherung einspielen' && wizardAt(app) === 'region', txt(restore));
  await app.click(restore);
  t('U10: … führt zu Daten und Sicherung', app.hash.startsWith('#/settings/data') && !!app.$('#view #backup-card #btn-import'), app.hash);
  // v3.14.0 (Onboarding, Nacharbeit) — dieselben Namen auf dem ganzen Weg: Startbildschirm, Karte, Knöpfe, Vorschau, Meldung
  // (bis O5 sagte der Startbildschirm „Sicherung einspielen“, Karte und Knopf „Backup & Wiederherstellung“, „Backup importieren …“)
  const card = app.$('#view #backup-card');
  t('U10: Karte „Sicherung und Wiederherstellung“, Knöpfe „Sicherung herunterladen“ und „Sicherung einspielen …“ wie der Startbildschirm',
    txt(app.$('.card__title', card)) === 'Sicherung und Wiederherstellung' && txt(app.$('#btn-export', card)) === 'Sicherung herunterladen'
    && txt(app.$('#btn-import', card)) === 'Sicherung einspielen …',
    `${txt(app.$('.card__title', card))} · ${txt(app.$('#btn-export', card))} · ${txt(app.$('#btn-import', card))}`);
  await app.click(app.$('#view #btn-import'));                                     // öffnet den Dateidialog (in JSDOM: nichts)
  await app.pickFile('#view #import-file', 'energietracker-backup.json', file);
  const preview = await app.until(() => app.q('[data-act="ok"]') && app.modal());
  t('U10: die Vorschau sagt, was eingespielt wird', !!preview && /Zähler|Ablesungen/.test(txt(preview)), txt(preview).slice(0, 200));
  t('U10: die Vorschau heißt „Sicherung einspielen?“, der Knopf „Einspielen“', txt(preview?.querySelector('.modal__title')) === 'Sicherung einspielen?'
    && txt(app.q('[data-act="ok"]')) === 'Einspielen', `${txt(preview?.querySelector('.modal__title'))} · ${txt(app.q('[data-act="ok"]'))}`);
  await app.click(app.q('[data-act="ok"]'));
  // ohne Sicherung des leeren Hauses (nichts zu sichern) fragt die App, ob sie trotzdem einspielen soll
  const guard = await app.until(() => app.reloads > 0 || app.q('[data-act="ok"]'), 4000);
  if (guard && guard !== true && app.reloads === 0) await app.click(app.q('[data-act="ok"]'));
  app = await app.expectReload(15000);
  const m = await metersByUtility(srv);
  const s = await srv.api('GET', '/api/settings');
  t('U10: nach dem Neuladen: der Haushalt ist da (Gas, Strom, vier Stände), Einrichtung erledigt', Object.keys(m).sort().join() === 'gas,strom'
    && (await srv.api('GET', '/api/utility/gas/readings')).length === 2 && s.setup_pending === false, `${Object.keys(m).join()} · ${s.setup_pending}`);
  t('U10: kein Assistent, die Meldung nach dem Neuladen sagt „Sicherung eingespielt“ und nennt den Snapshot davor', !wizardAt(app)
    && /^Sicherung eingespielt\. .*pre-restore-/.test(txt(app.$('.toast-stack'))), txt(app.$('.toast-stack')));
  app = await app.reload();
  t('U10: auch beim nächsten Öffnen kein Assistent', !wizardAt(app) && !app.modal());
  t('U10: Hauszustand „Einrichtung 4 von 6“ (Zähler und Stände aus der Sicherung, offen die Verträge)', app.chip() === 'Einrichtung 4 von 6', app.chip());
  // v3.14.0 (O6) — der Server zählt die Grundlagen wie die Liste (household_state, HouseholdService::basicsFrom über basicsFacts)
  { const hs = (await srv.api('GET', '/api/settings')).household_state;
    t('U10: der Server zählt dieselben Grundlagen (4 von 6)', hs?.basics_done === 4 && hs?.basics_total === 6, JSON.stringify(hs)); }
  // v3.14.0 (O7b, Lücke aus Merge O6+O6b) — kein Punkt „Wieder in Betrieb“ trifft zu (ohne Anmeldung, Token, KI, Verbindungen):
  // der Hauszustand hat die Liste einmal im Hintergrund geladen, der Merker ist weg, ohne dass jemand die Liste öffnete
  { const s2 = await srv.api('GET', '/api/settings');
    t('U10: Merker „Wieder in Betrieb“ weg, Zustand „Einrichtung“ (die Anzeige lud die Liste einmal)', s2.restore_followup === null
      && s2.household_state?.state === 'setup' && app.$('#household-state')?.dataset.state === 'setup', `${JSON.stringify(s2.restore_followup)} · ${s2.household_state?.state}`); }
  await app.go('#/');
  const list = await app.until(() => app.$('#view [data-role="onboarding"] [data-step]') && app.$('#view [data-role="onboarding"]'));
  t('U10: die Liste kennt die eingespielten Stände (erster und zweiter Stand geschafft)', !!list && app.step(list, 'firstReading', 'gas')?.dataset.status === 'done'
    && app.step(list, 'secondReading')?.dataset.status === 'done', list ? app.steps(list).join(' ') : 'keine Liste (Grundlagen fertig?)');
});

await scenario('U10 als Mitglied: kein Einspielen', async () => {
  const srv = await startServer({ proxy: true });
  const app = await openApp(srv, '#/', { person: 'Mitglied' });
  await app.until(() => wizardAt(app), 1500);
  // v3.14.0 (O6, D19) — umbenannt (bis dahin „der Startbildschirm ohne …“): ein Mitglied bekommt keinen Assistenten
  t('U10 Mitglied: kein Assistent von selbst, also auch kein „Sicherung einspielen“', !wizardAt(app) && !app.q('[data-act="restore"]'));
  await app.go('#/settings/data');
  const card = await app.until(() => app.$('#view #backup-card'));
  t('U10 Mitglied: Daten und Sicherung ohne Einspielen und ohne Beispielhaushalt, dafür der Satz, wer es kann; Herunterladen bleibt',
    !!card && !app.$('#btn-import', card) && !app.$('#import-file', card) && !app.$('#btn-demo', card) && !!app.$('#btn-export', card)
    && /verwaltet/.test(txt(app.$('[data-role="backup-admin-only"]', card))), txt(card).slice(0, 160));
});

// ── v3.14.0 (Onboarding O6b) — nach dem Einspielen auf einer neuen Installation: Liste „Wieder in Betrieb“ ──
// Quelle mit Anmeldung (Proxy) und einer zweiten Person, einem Zähler mit Alias für Home Assistant, eingeschalteter KI und
// evcc; die Grundlagen stehen (Strom mit zwei Ständen und Vertrag). Ziel: eine neue Installation mit Anmeldung. Die Sicherung
// bringt die Personen, aber keine Zugänge, keinen Token, keinen Schlüssel (auth.json bleibt auf dem Gerät).
async function richBackupFile() {
  const src = await startServer({ proxy: true });
  await src.api('GET', '/api/settings', undefined, { as: 'Kim' });                // zweite Person (Mitglied)
  const setup = await src.api('POST', '/api/household/setup', { utilities: ['strom'] });
  const id = setup.created[0].id;
  await src.api('POST', '/api/utility/strom/readings', { meter_id: id, date: daysAgo(45), counter: 2000 });
  await src.api('POST', '/api/utility/strom/readings', { meter_id: id, date: daysAgo(4), counter: 2180 });
  await src.api('POST', '/api/utility/strom/contracts', { meter_id: id, provider: 'Beispielstrom', tariff_name: 'Basis', start: daysAgo(60),
    working_prices: [{ from: daysAgo(60), ct_per_kwh: 30 }], base_prices: [{ from: daysAgo(60), eur_per_month: 10 }] });
  await src.api('PATCH', `/api/utility/strom/meters/${id}`, { external_id: 'stromzaehler_haus' });
  await src.api('PATCH', '/api/settings', { setup_pending: false, ui_level: 'advanced', active_utilities: ['strom'], mcp_enabled: true,
    evcc_endpoint: 'http://evcc.local:7070' });
  const data = await src.api('GET', '/api/backup/export');
  src.stop();
  return JSON.stringify(data);
}

await scenario('U10 Wieder in Betrieb: Einspielen → Liste → erledigen → Merker weg', async () => {
  const file = await richBackupFile();
  const srv = await startServer({ proxy: true });
  let app = await openApp(srv, '#/settings/data');
  await app.until(() => app.$('#view #btn-import'));
  await app.pickFile('#view #import-file', 'energietracker-backup.json', file);
  const preview = await app.until(() => app.q('[data-act="ok"]') && app.modal());
  const notice = preview?.querySelector('[data-role="restore-notice"]');
  t('U10 Betrieb: die Vorschau sagt in einem Satz, dass Zugänge und Token danach neu vergeben werden, mit ⓘ und Grund',
    /^Zugänge und Token gehören nicht zur Sicherung: Auf einer neuen Installation vergibst du sie danach neu\./.test(txt(notice))
    && /bleiben aus Sicherheitsgründen auf dem Gerät/.test(notice?.querySelector('.info-btn')?.dataset.infoText || ''), txt(notice));
  await app.click(app.q('[data-act="ok"]'));
  const guard = await app.until(() => app.reloads > 0 || app.q('[data-act="ok"]'), 4000);
  if (guard && guard !== true && app.reloads === 0) await app.click(app.q('[data-act="ok"]'));
  app = await app.expectReload(15000);
  const mark = (await srv.api('GET', '/api/settings')).restore_followup;
  t('U10 Betrieb: der Server merkt sich das Einspielen (Datei)', mark?.source === 'file' && Array.isArray(mark.done) && !mark.done.length, JSON.stringify(mark));
  // v3.14.0 (Merge O6+O6b) — der Zustand des Hauses liest denselben Merker (HouseholdService::state)
  { const hs = (await srv.api('GET', '/api/settings')).household_state;
    t('U10 Betrieb: Zustand des Hauses „wieder in Betrieb“', hs?.state === 'restored', JSON.stringify(hs)); }

  await app.go('#/');
  const card = await app.until(() => app.$('#view [data-role="onboarding-card"] [data-group="restore"]') && app.$('#view [data-role="onboarding-card"]'));
  const steps = card ? app.steps(card).join(' ') : '';
  t('U10 Betrieb: Grundlagen fertig, trotzdem die Karte mit nur „Wieder in Betrieb“', !!card
    && app.$$('[data-group]', card).map(g => g.dataset.group).join() === 'restore', steps);
  t('U10 Betrieb: Zugänge (Kim), Token, KI-Schlüssel, Verbindungen offen; als Nächstes die Zugänge',
    /^restoreAccess=next restoreHaToken=open restoreAiKey=open restoreConnections=open$/.test(steps)
    && txt(app.step(card, 'restoreAccess')).includes('Kim') && txt(app.step(card, 'restoreConnections')).includes('Eingerichtet: evcc.'), steps);
  t('U10 Betrieb: kein Startbildschirm', !app.q('[data-role="start-paths"]'));

  // was sich selbst erledigt: Kim meldet sich an (Proxy), Home Assistant sendet mit einem neuen Token
  await srv.api('GET', '/api/settings', undefined, { as: 'Kim' });
  const tok = await srv.api('POST', '/api/auth/token');
  const ing = await srv.api('POST', '/api/ingest', { utility: 'strom', meter: 'stromzaehler_haus', value: 2190, date: daysAgo(2) },
    { origin: false, raw: true, headers: { Authorization: `Bearer ${tok.token}` } });
  t('U10 Betrieb: Home Assistant sendet mit dem neuen Token', ing.status === 201, `${ing.status}`);
  app = await app.reload();
  await app.go('#/');
  let c2 = await app.until(() => app.$('#view [data-role="onboarding-card"] [data-group="restore"]') && app.$('#view [data-role="onboarding-card"]'));
  const s2 = c2 ? app.steps(c2).join(' ') : '';
  t('U10 Betrieb: Zugänge und Token erledigen sich selbst (Kim hat einen Zugang, die Verwalterin aus der Sicherung ist die angemeldete)',
    /^restoreAccess=done restoreHaToken=done restoreAiKey=next restoreConnections=open$/.test(s2)
    && txt(app.step(c2, 'restoreAccess')).includes('Jede Person hat wieder einen Zugang.'), s2);

  // der Rest von Hand: „Erledigt“ je Punkt
  for (const id of ['restoreAiKey', 'restoreConnections']) {
    c2 = app.$('#view [data-role="onboarding-card"]');
    const btn = c2 && app.step(c2, id)?.querySelector('[data-act="onb-restore-done"]');
    if (btn) await app.click(btn);
    await app.until(() => !app.$(`#view [data-step="${id}"] [data-act="onb-restore-done"]`), 4000);
  }
  await app.until(() => !app.$('#view [data-role="onboarding-card"]'), 4000);
  const after = await srv.api('GET', '/api/settings');
  t('U10 Betrieb: alles erledigt → die Karte geht, Meldung „alles erledigt“, der Merker ist weg', !app.$('#view [data-role="onboarding-card"]')
    && after.restore_followup === null && /Wieder in Betrieb: alles erledigt\./.test(txt(app.$('.toast-stack'))), `${JSON.stringify(after.restore_followup)} · ${txt(app.$('.toast-stack'))}`);
  // v3.14.0 (Merge O6+O6b) — ohne Merker ist das Haus eingerichtet und fertig (Strom mit Ständen und Vertrag)
  t('U10 Betrieb: danach Zustand „eingerichtet“ mit fertigen Grundlagen, nicht mehr „wieder in Betrieb“', after.household_state?.state === 'ready',
    JSON.stringify(after.household_state));
  app = await app.reload();
  await app.go('#/help');
  const help = await app.until(() => app.$('#view [data-role="onboarding"] [data-step]') && app.$('#view [data-role="onboarding"]'));
  t('U10 Betrieb: auch in der Hilfe keine Gruppe mehr; die Verbindungen stehen als Punkte (Personen und Zugänge geschafft, evcc)',
    !!help && !app.$('[data-group="restore"]', help) && app.step(help, 'people')?.dataset.status === 'done' && !!app.step(help, 'evcc'), help ? app.steps(help).join(' ') : '');

  // v3.14.0 (Merge O6+O6b) — die Verbindungen als Punkte der Liste (O6b) und `household_state.connections` (O6) zählen
  // gleich: je Punkt geschafft genau dann, wenn der Server die Verbindung nennt (Personen und Zugänge: Grund `accounts`)
  const PAIRS = [['evcc', 'evcc'], ['inboxSetup', 'reader'], ['notifications', 'notifications']];
  const sameCount = async (list) => {
    const hs = (await srv.api('GET', '/api/settings')).household_state || {};
    const conns = hs.connections || [];
    const off = PAIRS.filter(([step, conn]) => (app.step(list, step)?.dataset.status === 'done') !== conns.includes(conn))
      .map(([step, conn]) => `${step}=${app.step(list, step)?.dataset.status} ${conn}=${conns.includes(conn)}`);
    if ((app.step(list, 'people')?.dataset.status === 'done') !== (hs.set_up || []).includes('accounts')) off.push('people/accounts');
    return { off, conns };
  };
  { const { off, conns } = await sameCount(help);
    t('U10 Betrieb: Verbindungen in Liste und Zustand gleich (evcc an; Auslesen, Benachrichtigungen aus)', off.length === 0 && conns.includes('evcc')
      && !conns.includes('reader') && !conns.includes('notifications'), `${off.join(' · ')} · ${JSON.stringify(conns)}`); }
  await srv.api('PATCH', '/api/settings', { ocr_endpoint: 'http://ocr.local:11434', ha_notify_enabled: true });
  app = await app.reload();
  await app.go('#/help');
  const help2 = await app.until(() => app.$('#view [data-role="onboarding"] [data-step]') && app.$('#view [data-role="onboarding"]'));
  { const { off, conns } = await sameCount(help2);
    t('U10 Betrieb: … nach dem Einschalten von Auslesen und Benachrichtigungen ebenso, beide gezählt', !!help2 && off.length === 0
      && ['evcc', 'reader', 'notifications'].every(c => conns.includes(c)), `${off.join(' · ')} · ${JSON.stringify(conns)}`); }
});

// ── v3.14.0 (Tor) — „Verbindungen prüfen“ nach dem Einspielen: nur für Verbindungen mit eigener Seite unter „Verbindungen“,
// Öffnen genügt, Abschalten nimmt den Punkt weg. Erfundener Haushalt ohne Anmeldung und ohne Home Assistant: Strom mit zwei
// Ständen und Vertrag (die Grundlagen stehen), dazu die Einstellungen des Falls. Nach jedem Weg sagen Liste, Hauszustand
// oben und der Server (`household_state.state`) dasselbe.
async function connectionsBackupFile(extra) {
  const src = await startServer();
  const setup = await src.api('POST', '/api/household/setup', { utilities: ['strom'] });
  const id = setup.created[0].id;
  await src.api('POST', '/api/utility/strom/readings', { meter_id: id, date: daysAgo(45), counter: 2000 });
  await src.api('POST', '/api/utility/strom/readings', { meter_id: id, date: daysAgo(4), counter: 2180 });
  await src.api('POST', '/api/utility/strom/contracts', { meter_id: id, provider: 'Beispielstrom', tariff_name: 'Basis', start: daysAgo(60),
    working_prices: [{ from: daysAgo(60), ct_per_kwh: 30 }], base_prices: [{ from: daysAgo(60), eur_per_month: 10 }] });
  await src.api('PATCH', '/api/settings', { setup_pending: false, ui_level: 'advanced', active_utilities: ['strom'], ...extra });
  const data = await src.api('GET', '/api/backup/export');
  src.stop();
  if (data && typeof data === 'object' && 'app_version' in data) data.app_version = '3.13.0';   // wie aus 3.13 (Format 3.0)
  return JSON.stringify(data);
}

/** Die Sicherung über „Daten und Sicherung“ einspielen; die App lädt neu. */
async function restoreFile(srv, file) {
  const app = await openApp(srv, '#/settings/data');
  await app.until(() => app.$('#view #btn-import'));
  await app.pickFile('#view #import-file', 'energietracker-backup.json', file);
  await app.until(() => app.q('[data-act="ok"]') && app.modal());
  await app.click(app.q('[data-act="ok"]'));
  const guard = await app.until(() => app.reloads > 0 || app.q('[data-act="ok"]'), 4000);
  if (guard && guard !== true && app.reloads === 0) await app.click(app.q('[data-act="ok"]'));
  return app.expectReload(15000);
}

/** Liste auf der Übersicht, Hauszustand oben und Server: „restored“ genau dann, wenn die Gruppe „Wieder in Betrieb“ da ist. */
async function sameState(app, srv) {
  const s = await srv.api('GET', '/api/settings');
  const group = !!app.$('#view [data-role="onboarding-card"] [data-group="restore"]');
  const badge = app.$('#household-state')?.dataset.state;
  return { ok: (s.household_state?.state === 'restored') === group && badge === s.household_state?.state, s, info: `${s.household_state?.state} · Liste ${group} · oben ${badge} · ${JSON.stringify(s.restore_followup)}` };
}

await scenario('U10 Wieder in Betrieb mit Wetter-Ort, Auslesen und KI: Abschalten nimmt die Punkte weg, das Haus ist wieder eingerichtet', async () => {
  const file = await connectionsBackupFile({ latitude: 50.5, longitude: 9.5, location_name: 'Musterstadt', weather_auto_fill: true,
    ocr_endpoint: 'http://ocr.local:11434', mcp_enabled: true });
  const srv = await startServer();
  let app = await restoreFile(srv, file);
  await app.go('#/');
  const card = await app.until(() => app.$('#view [data-role="onboarding-card"] [data-group="restore"]') && app.$('#view [data-role="onboarding-card"]'));
  const steps = card ? app.steps(card).join(' ') : '';
  const say = txt(card && app.step(card, 'restoreConnections')?.querySelector('.muted.small'));
  t('U10 Verbindungen: KI-Schlüssel und „Verbindungen prüfen“ offen; der Punkt nennt nur das Auslesen der Post, nicht den Wetter-Ort, und sagt, dass Öffnen genügt',
    /^restoreAiKey=next restoreConnections=open$/.test(steps) && say.startsWith('Eingerichtet: Auslesen der Post.') && !say.includes('Wetter')
    && say.includes('Schon das Öffnen hakt den Punkt ab.'), `${steps} · ${say}`);
  t('U10 Verbindungen: der Wetter-Ort kommt unverändert mit', (await srv.api('GET', '/api/settings')).location_name === 'Musterstadt');
  { const { ok, info } = await sameState(app, srv);
    t('U10 Verbindungen: Liste, Hauszustand und Server „wieder in Betrieb“', ok && app.chip() === 'Wieder in Betrieb 0 von 2', `${info} · ${app.chip()}`); }

  // KI aus (wie ein Skript, ohne eine Seite unter „Verbindungen“ zu öffnen: hier zählt nur das Abschalten)
  await srv.api('PATCH', '/api/settings', { mcp_enabled: false });
  app = await app.reload();
  await app.until(() => app.$('#view [data-role="onboarding-card"] [data-group="restore"]'));
  const c2 = app.$('#view [data-role="onboarding-card"]');
  { const { ok, s, info } = await sameState(app, srv);
    t('U10 Verbindungen: KI aus → „KI-Schlüssel neu“ weg, „Verbindungen prüfen“ bleibt offen, nichts von Hand erledigt',
      ok && (c2 ? app.steps(c2).join(' ') : '') === 'restoreConnections=next' && s.restore_followup?.done?.length === 0
      && app.chip() === 'Wieder in Betrieb 0 von 1', `${c2 ? app.steps(c2).join(' ') : ''} · ${info} · ${app.chip()}`); }

  // Adresse zum Auslesen leeren: keine Verbindung mehr, kein Punkt offen → der Merker geht, ohne „Erledigt“
  await srv.api('PATCH', '/api/settings', { ocr_endpoint: '' });
  app = await app.reload();
  await app.until(async () => (await srv.api('GET', '/api/settings')).restore_followup === null && app.$('#household-state')?.dataset.state === 'ready', 8000);
  await app.settle();
  { const { ok, s, info } = await sameState(app, srv);
    t('U10 Verbindungen: Adresse geleert → kein Punkt mehr, Merker weg, Haus „Eingerichtet“ in Liste, oben und am Server (ohne „Erledigt“)',
      ok && s.restore_followup === null && s.household_state?.state === 'ready' && app.chip() === 'Eingerichtet'
      && !app.$('#view [data-role="onboarding-card"] [data-group="restore"]'), `${info} · ${app.chip()}`); }
});

await scenario('U10 Wieder in Betrieb mit evcc: der hervorgehobene Knopf „Verbindungen prüfen“ hakt den Punkt ab', async () => {
  const file = await connectionsBackupFile({ evcc_endpoint: 'http://evcc.local:7070' });
  const srv = await startServer();
  let app = await restoreFile(srv, file);
  await app.go('#/');
  const card = await app.until(() => app.$('#view [data-role="onboarding-card"] [data-group="restore"]') && app.$('#view [data-role="onboarding-card"]'));
  const next = card && app.$('[data-act="onb-next"]', card);
  t('U10 evcc: einziger Punkt „Verbindungen prüfen“, der hervorgehobene Knopf führt zu den Verbindungen',
    (card ? app.steps(card).join(' ') : '') === 'restoreConnections=next' && next?.getAttribute('href') === '#/connections'
    && next.classList.contains('btn--primary') && txt(next) === 'Verbindungen prüfen', `${card ? app.steps(card).join(' ') : ''} · ${next?.outerHTML?.slice(0, 120)}`);
  { const { ok, s, info } = await sameState(app, srv);
    t('U10 evcc: vorher „wieder in Betrieb“ überall, nichts erledigt', ok && s.household_state?.state === 'restored' && s.restore_followup?.done?.length === 0, info); }
  await app.click(next);
  await app.until(() => app.hash === '#/connections' && app.$('#view [data-role="connections-fetch"]'));
  await app.settle();
  const mid = (await srv.api('GET', '/api/settings')).restore_followup;
  t('U10 evcc: die Seite „Verbindungen“ ist offen, der Punkt gilt als erledigt (Merker `done`, oder schon weg)', app.hash === '#/connections'
    && (mid === null || mid.done.includes('connections')), `${app.hash} · ${JSON.stringify(mid)}`);
  app.w.history.back();
  await app.until(() => app.hash === '#/' || app.hash === '' || app.hash === '#/dashboard', 3000);
  await app.settle();
  await app.until(async () => (await srv.api('GET', '/api/settings')).restore_followup === null && app.$('#household-state')?.dataset.state === 'ready', 8000);
  await app.settle();
  { const { ok, s, info } = await sameState(app, srv);
    t('U10 evcc: zurück auf der Übersicht keine Gruppe mehr, Haus „Eingerichtet“ in Liste, oben und am Server, ohne „Erledigt“',
      ok && s.restore_followup === null && s.household_state?.state === 'ready' && app.chip() === 'Eingerichtet', `${app.hash} · ${info} · ${app.chip()}`); }
});

await scenario('U10 Wieder in Betrieb mit evcc: eine Unterseite der Verbindungen genügt', async () => {
  const file = await connectionsBackupFile({ evcc_endpoint: 'http://evcc.local:7070' });
  const srv = await startServer();
  let app = await restoreFile(srv, file);
  { const s = await srv.api('GET', '/api/settings');
    t('U10 Unterseite: vorher „wieder in Betrieb“, nichts erledigt', s.household_state?.state === 'restored' && s.restore_followup?.done?.length === 0, JSON.stringify(s.restore_followup)); }
  await app.go('#/connections/reading');
  await app.until(async () => (await srv.api('GET', '/api/settings')).restore_followup === null, 8000);
  await app.go('#/');
  await app.until(() => app.$('#household-state')?.dataset.state === 'ready', 4000);
  { const { ok, s, info } = await sameState(app, srv);
    t('U10 Unterseite: nach „Post und Fotos auslesen“ (#/connections/reading) Merker weg, Haus „Eingerichtet“ in Liste, oben und am Server',
      ok && s.restore_followup === null && s.household_state?.state === 'ready' && app.chip() === 'Eingerichtet', `${info} · ${app.chip()}`); }
});

// ── v3.14.0 — eine Sicherung mit Lieferungen ohne ihren Tank (aus einer frühen Version): die Vorschau nennt sie als Hinweis,
// eingespielt wird sie wie gesichert. Bis 3.13 wies der Server die eigene Sicherung eines solchen Haushalts ab.
async function backupWithDeliveriesWithoutTank() {
  const src = await startServer();
  const setup = await src.api('POST', '/api/household/setup', { utilities: ['strom'] });
  // v3.14.0 — dazu ein Stand, wie eine ältere Version ihn speicherte (Jahr 0150): ein Wert nach älteren Regeln
  await src.api('POST', '/api/utility/strom/readings', { meter_id: setup.created[0].id, date: daysAgo(30), counter: 4100 });
  const rfile = join(src.dataDir, 'strom', 'readings.json');
  const readings = JSON.parse(readFileSync(rfile, 'utf8'));
  readings[0].date = '0150-01-02';
  writeFileSync(rfile, JSON.stringify(readings));
  const tank = await src.api('POST', '/api/utility/heizoel/meters', { name: 'Erdtank', capacity: 4000, initial_stock: 1200, installed_on: daysAgo(400) });
  await src.api('POST', '/api/utility/heizoel/deliveries', { meter_id: tank.id, date: daysAgo(200), quantity: 1500, total_eur: 1400 });
  await src.api('PATCH', '/api/settings', { setup_pending: false, active_utilities: ['strom', 'heizoel'] });
  src.patchSettingsFile({ advance_due_day: 40 });   // eine Einstellung, wie eine ältere Version sie annahm
  const file = join(src.dataDir, 'heizoel', 'deliveries.json');
  const rows = JSON.parse(readFileSync(file, 'utf8'));
  rows.push({ id: 'del_frueh_1', meter_id: 'm_heizoel_frueher', date: '2019-03-12', quantity: 2100, total_eur: 1390.5 },
    { id: 'del_frueh_2', date: '2020-05-20', quantity: 900 });
  writeFileSync(file, JSON.stringify(rows));
  const data = await src.api('GET', '/api/backup/export');
  src.stop();
  return { file: JSON.stringify(data), deliveries: rows, readings };
}

await scenario('U10 Sicherung mit Lieferungen ohne Tank: Hinweis in der Vorschau, eingespielt wie gesichert', async () => {
  const { file, deliveries, readings } = await backupWithDeliveriesWithoutTank();
  const srv = await startServer();
  let app = await openApp(srv, '#/settings/data');
  await app.until(() => app.$('#view #btn-import'));
  await app.pickFile('#view #import-file', 'energietracker-backup.json', file);
  const preview = await app.until(() => app.q('[data-act="ok"]') && app.modal());
  const hint = preview?.querySelector('[data-role="import-unlinked"]');
  t('U10 ohne Tank: die Vorschau kommt (kein „Sicherung nicht eingespielt“)', !!preview && txt(preview?.querySelector('.modal__title')) === 'Sicherung einspielen?',
    txt(preview).slice(0, 200));
  t('U10 ohne Tank: Hinweis mit Anzahl je Verbrauchsart und Art des Eintrags, ohne Schlüssel', /^Einträge ohne Zähler oder Gruppe: .*unverändert ein\. Danach nennt sie die Seite „System“ unter „System-Diagnose“\. Heizöl – Lieferungen: 2$/.test(txt(hint))
    && !/reference|meter_id|deliveries/.test(txt(hint)) && hint?.classList.contains('infobox--info'), txt(hint));
  // v3.14.0 — Werte nach älteren Regeln (der Stand im Jahr 0150): ein zweiter Hinweis, ebenso ohne Schlüssel
  const old = preview?.querySelector('[data-role="import-outdated"]');
  t('U10 ohne Tank: Hinweis „Werte nach älteren Regeln“ mit Anzahl je Verbrauchsart und Art des Eintrags', /^Werte nach älteren Regeln: Diese Einträge entsprechen nicht den heutigen Regeln, .*wie gesichert übernommen\. Danach nennt sie die Seite „System“ unter „System-Diagnose“ mit ihrer Wirkung\. Einstellungen: 1 ?Strom – Ablesungen: 1$/.test(txt(old))
    && !/date_range|readings|settings|outdated/.test(txt(old)) && old?.classList.contains('infobox--info'), txt(old));
  await app.click(app.q('[data-act="ok"]'));
  const guard = await app.until(() => app.reloads > 0 || app.q('[data-act="ok"]'), 4000);
  if (guard && guard !== true && app.reloads === 0) await app.click(app.q('[data-act="ok"]'));
  app = await app.expectReload(15000);
  const stored = JSON.parse(readFileSync(join(srv.dataDir, 'heizoel', 'deliveries.json'), 'utf8'));
  t('U10 ohne Tank: eingespielt wie gesichert (alle drei Lieferungen, unverändert)', JSON.stringify(stored) === JSON.stringify(deliveries), JSON.stringify(stored));
  const storedReadings = JSON.parse(readFileSync(join(srv.dataDir, 'strom', 'readings.json'), 'utf8'));
  t('U10 ohne Tank: der Stand im Jahr 0150 wie gesichert', JSON.stringify(storedReadings) === JSON.stringify(readings), JSON.stringify(storedReadings));
  const h = await srv.api('GET', '/api/health');
  t('U10 ohne Tank: danach nennt die Diagnose die zwei Lieferungen, den Stand und die Einstellung', h.data_issues?.kinds?.reference === 2
    && h.data_issues?.kinds?.date_range === 1 && h.data_issues?.kinds?.setting === 1, JSON.stringify(h.data_issues));
  srv.stop();
});

// ── v3.15.0 (Paket res) — eine Sicherung, größer als sich hier hochladen lässt (post_max_size 2 MB): Die Karte warnt vorher,
// die Seite erkennt die Datei vor dem Hochladen und nennt den Weg über den Server; lehnt der Server ab (413), derselbe Weg ──
await scenario('U10 zu groß zum Hochladen: Hinweis auf der Karte, kein Hochladen, Weg über den Server', async () => {
  const srv = await startServer({ ini: { post_max_size: '2M' } });
  await srv.api('POST', '/api/household/setup', { utilities: ['strom'] });
  await srv.api('PATCH', '/api/settings', { setup_pending: false });
  // ein erfundenes PDF von 3 MB, abgelegt wie über „Dokumente“ (die Sicherung wird damit rund 4 MB groß)
  const bytes = Buffer.concat([Buffer.from('%PDF-1.4\n'), randomBytes(3 * 1048576)]);
  const id = 'att_' + randomBytes(8).toString('hex');
  mkdirSync(join(srv.dataDir, 'attachments'), { recursive: true });
  writeFileSync(join(srv.dataDir, 'attachments', id + '.pdf'), bytes);
  writeFileSync(join(srv.dataDir, 'attachments.json'), JSON.stringify([{ id, kind: 'bill_pdf', mime: 'application/pdf', size: bytes.length,
    sha256: createHash('sha256').update(bytes).digest('hex'), created_at: new Date().toISOString(), ref: null }]));
  const lim = await srv.api('GET', '/api/attachments');
  t('U10 zu groß: der Server nennt Größe und Grenze', lim.backup?.upload_max_bytes === 2 * 1048576 && lim.backup?.size_bytes > 4 * 1048576, JSON.stringify(lim.backup));
  const file = JSON.stringify(await srv.api('GET', '/api/backup/export'));
  const app = await openApp(srv, '#/settings/data');
  const hint = await app.until(() => app.$('#view #backup-card [data-role="backup-over-upload"]'));
  t('U10 zu groß: die Karte warnt vorher (Größe, Grenze, Ordner data/backups/)',
    /^Eine Sicherung dieses Haushalts wird rund \d MB groß, hochladen lassen sich hier höchstens 2 MB\. .*data\/backups\/\.$/.test(txt(hint)), txt(hint));
  await app.pickFile('#view #import-file', 'energietracker-backup.json', file);
  const modal = await app.until(() => app.modal());
  t('U10 zu groß: vor dem Hochladen erkannt, ein Satz mit Größe, Grenze und dem Weg über den Server',
    /Die Sicherung ist \d MB groß, diese Installation nimmt beim Hochladen höchstens 2 MB an\. Lege die Datei auf dem Server in den Ordner data\/backups\/ \(Name wie backup_2026-12-21_120000\.json\)\. Dann steht sie unter „Gespeicherte Sicherungen“/.test(txt(modal)), txt(modal));
  t('U10 zu groß: nichts hochgeladen (kein Snapshot vor dem Einspielen)', (await srv.api('GET', '/api/backup/snapshots')).length === 0);
  // Eine Grenze davor, die die Seite nicht kennt (Webserver, Proxy, Ingress von Home Assistant): eine 413 ohne Antwort der App,
  // dann eine abgebrochene Verbindung. Beide Male derselbe Weg über den Server, mit der Größe der Datei
  await app.click(app.q('[data-act="ok"]'));
  delete app.$('#view #backup-card').dataset.uploadMax;
  const realFetch = global.fetch;
  const realWinFetch = app.w.fetch;
  const fake = (fn) => { const f = async (url, opts) => (/backup\/import/.test(String(url)) ? fn() : realFetch(url, opts)); global.fetch = f; app.w.fetch = f; };
  try {
    fake(() => new Response('<html><body>413 Request Entity Too Large</body></html>', { status: 413, headers: { 'Content-Type': 'text/html' } }));
    await app.pickFile('#view #import-file', 'energietracker-backup.json', file);
    const blocked = await app.until(() => app.modal());
    t('U10 zu groß: 413 einer Stelle davor → „kam nicht bei der App an“ und der Weg über den Server',
      /Die Sicherung \(\d MB\) kam nicht bei der App an: Eine Grenze davor \(Webserver, Proxy oder Home Assistant\) ist kleiner\. Lege die Datei auf dem Server in den Ordner data\/backups\//.test(txt(blocked)), txt(blocked));
    await app.click(app.q('[data-act="ok"]'));
    fake(() => { throw new TypeError('fetch failed'); });
    await app.pickFile('#view #import-file', 'energietracker-backup.json', file);
    const aborted = await app.until(() => app.modal());
    t('U10 zu groß: Verbindung beim Hochladen abgebrochen → Hinweis auf eine Grenze davor und der Weg über den Server',
      /Beim Hochladen der Sicherung \(\d MB\) brach die Verbindung ab\. Oft ist dann eine Grenze davor .*data\/backups\//.test(txt(aborted)), txt(aborted));
  } finally {
    global.fetch = realFetch;
    app.w.fetch = realWinFetch;
  }
  srv.stop();
});

finish('usecase-u10');
