// =====================================================================
// v3.14.0 (Onboarding O6b) — „Wieder in Betrieb“ und Verbindungen als Punkte der Liste.
//
//   node tests/onboarding-restore.test.mjs
//
// Teil A ohne DOM: die Regeln (lib/onboarding-steps.js) — der Merker `restore_followup`, je Punkt erledigt/offen,
//   „kann noch nicht beginnen“ bei den Verbindungen, Gruppe vor den Grundlagen, Rollen, keine Doppelung.
// Teil B mit JSDOM und erfundenen Antworten (Form wie der Server): Liste mit ⓘ und „Erledigt“, „Ausblenden“, der Merker
//   geht, wenn nichts mehr offen ist, die Karte der Übersicht mit fertigen Grundlagen, sieben Sprachen.
// Den Weg mit echtem Server (Einspielen → Liste → erledigen → Merker weg) zeigt tests/usecase-u10.test.mjs, den Merker
//   selbst PHPUnit (RestoreFollowupTest).
// =====================================================================
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const JS = (p) => pathToFileURL(join(ROOT, 'public/js', p)).href;

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
};
process.on('unhandledRejection', (e) => { console.log('  (unbehandelt)', e?.message || e); });

// ── Teil A: Regeln ───────────────────────────────────────────────────
const S = await import(JS('lib/onboarding-steps.js'));
const U = [
  { key: 'gas', label: 'Gas', reading_kind: 'cumulative', has_contracts: true, accounting_kind: 'consumption', has_advance_payment_contracts: true },
  { key: 'strom', label: 'Strom', reading_kind: 'cumulative', has_contracts: true, accounting_kind: 'consumption', has_advance_payment_contracts: true },
  { key: 'wasser', label: 'Wasser', reading_kind: 'cumulative', has_contracts: true, accounting_kind: 'consumption', has_advance_payment_contracts: false },
];
const AT = '2026-11-20T10:00:00+01:00';
const BEFORE = '2026-11-19T08:00:00+01:00';
const LATER = '2026-11-21T09:30:00+01:00';
const marker = (done = []) => ({ at: AT, source: 'file', done });
// ein Haus mit fertigen Grundlagen (Strom und Gas mit zwei Ständen und Vertrag)
const facts = (o = {}) => ({
  utilities: U, active: o.active || ['gas', 'strom'],
  meters: o.meters || { gas: [{ id: 'g1' }], strom: [{ id: 's1' }] },
  readings: { g1: { count: 3 }, s1: { count: 3 } }, deliveries: {},
  contracts: { gas: { count: 1, advance: true }, strom: { count: 1, advance: true } },
  settings: o.settings || {}, locationDefault: o.locationDefault ?? true, reminders: 1, tenancies: 0, intervals: 0, inbox: o.inbox ?? 0,
  // geladen wie in der ganzen Liste eines Verwalters (null heißt: die Antwort kam nicht an)
  ha: o.ha === undefined ? { connected: false, enabled: false, last_used_at: null } : o.ha, login: o.login ?? false,
  people: o.people === undefined ? { accounts: 1, without: [] } : o.people, aiKeys: o.aiKeys === undefined ? [] : o.aiKeys, metersKnown: o.metersKnown,
});
const item = (res, id) => res.items.find(i => i.id === id);
const ids = (res, group) => res.items.filter(i => i.group === group).map(i => i.id).join(',');
const derive = (f, o = {}) => S.deriveSteps(f, { level: 'advanced', ...o });

console.log('Teil A — Regeln');
{
  const plain = derive(facts());
  t('ohne Merker: keine Gruppe „Wieder in Betrieb“', !plain.groups.some(g => g.id === 'restore') && plain.restore.active === false && plain.restore.complete === false,
    JSON.stringify(plain.restore));
  const none = derive(facts({ settings: { restore_followup: marker() } }));
  t('Merker, aber nichts trifft zu (ohne Anmeldung, ohne Home Assistant, KI aus, Ort aus dem Land): fertig, ohne Punkte',
    ids(none, 'restore') === '' && none.restore.active && none.restore.complete && none.restore.total === 0, JSON.stringify(none.restore));
  t('… die Grundlagen zählen wie ohne Merker', none.basics.total === plain.basics.total && none.basics.done === plain.basics.done);
  const member = derive(facts({ login: true, people: { accounts: 1, without: ['Anna'] }, settings: { restore_followup: marker(), mcp_enabled: true } }), { role: 'member' });
  t('Mitglied: keine Gruppe „Wieder in Betrieb“, nicht aktiv', ids(member, 'restore') === '' && !member.restore.active);
  t('ein kaputter Merker gilt als keiner (Zeit, Quelle), erledigte Punkte nur bekannte und je einmal',
    S.restoreMarker({ at: 'gestern', source: 'file' }) === null && S.restoreMarker({ at: AT, source: 'cloud' }) === null && S.restoreMarker(null) === null
    && JSON.stringify(S.restoreMarker({ at: AT, source: 'snapshot', done: ['xyz', 'aiKey', 'access'] }).done) === '["access","aiKey"]');
  const php = readFileSync(join(ROOT, 'src/Services/RestoreFollowup.php'), 'utf8');
  const phpItems = /ITEMS = \[([^\]]*)\]/.exec(php)?.[1].match(/'([a-zA-Z]+)'/g)?.map(s => s.slice(1, -1)) || [];
  t('dieselben Punkte wie der Server (RestoreFollowup::ITEMS)', phpItems.join() === S.RESTORE_ITEMS.join(), phpItems.join());
}

// Zugänge neu vergeben
{
  const f = (people, done = [], login = true) => facts({ login, people, settings: { restore_followup: marker(done) } });
  const open = derive(f({ accounts: 1, without: ['Anna', 'Ben'] }));
  const a = item(open, 'restoreAccess');
  t('Zugänge: Anmeldung an, zwei Personen ohne Zugang → offen und als Nächstes, nennt sie, zu den Zugängen',
    a?.status === 'next' && a.params.names.join() === 'Anna,Ben' && a.href === '#/settings/access?field=users' && a.manual && a.key === 'access', JSON.stringify(a));
  t('… die Gruppe steht vor den Grundlagen, offen, zählt 0 von 1', open.groups[0].id === 'restore' && open.groups[0].open && open.groups[0].total === 1 && open.groups[0].done === 0
    && open.restore.total === 1 && !open.restore.complete);
  t('… als Nächstes vor den Grundlagen, die Grundlagen zählen die Punkte nicht', open.next?.id === 'restoreAccess' && !open.items.some(i => i.group === 'basics' && i.id.startsWith('restore')));
  t('Zugänge: jede Person hat einen → geschafft (erledigt sich selbst), fertig', item(derive(f({ accounts: 3, without: [] })), 'restoreAccess')?.status === 'done'
    && derive(f({ accounts: 3, without: [] })).restore.complete);
  t('Zugänge: eine Person allein (nur der eigene Zugang) → kein Punkt', !item(derive(f({ accounts: 1, without: [] })), 'restoreAccess'));
  const manual = derive(f({ accounts: 1, without: ['Anna'] }, ['access']));
  t('Zugänge: von Hand erledigt (Anna braucht keinen) → geschafft, fertig', item(manual, 'restoreAccess')?.status === 'done' && manual.restore.complete);
  t('Zugänge: ohne Anmeldung kein Punkt (Personen ohne Zugang sind dann gewollt)', !item(derive(f({ accounts: 0, without: ['Anna'] }, [], false)), 'restoreAccess'));
  const unknown = derive(facts({ login: true, people: null, settings: { restore_followup: marker() } }));
  t('Zugänge nicht angekommen (Zeitüberschreitung, Kopf-Hinweis lädt nur die Grundlagen) → kein Punkt, aber nicht fertig (der Merker bleibt)',
    !item(unknown, 'restoreAccess') && !unknown.restore.known && !unknown.restore.complete, JSON.stringify(unknown.restore));
  const base = { restore_followup: marker() };
  t('… ebenso ohne Stand des Tokens, ohne Schlüssel der KI (KI an) oder ohne Zähler', !derive(facts({ ha: null, settings: base })).restore.complete
    && !derive(facts({ aiKeys: null, settings: { ...base, mcp_enabled: true, restore_followup: marker(['aiKey']) } })).restore.complete
    && !derive(facts({ metersKnown: false, settings: base })).restore.complete
    && derive(facts({ aiKeys: null, settings: base })).restore.complete, 'ohne KI zählen die Schlüssel nicht');
}

// Token für Home Assistant
{
  const m = { gas: [{ id: 'g1' }], strom: [{ id: 's1', external_id: 'sensor.strom' }] };
  const f = (ha, done = []) => facts({ meters: m, ha, settings: { restore_followup: marker(done) } });
  t('Token: Zähler mit Alias, kein Token (neue Installation) → offen, zu Home Assistant', item(derive(f(null)), 'restoreHaToken')?.status === 'next'
    && item(derive(f(null)), 'restoreHaToken').href === '#/connections/homeassistant');
  t('… sagt „neu“ (kein Token auf dem Gerät)', item(derive(f(null)), 'restoreHaToken').params.stage === 'new');
  const kept = item(derive(f({ connected: true, enabled: true, last_used_at: BEFORE })), 'restoreHaToken');
  t('Token: Token da (dieselbe Installation), zuletzt vor dem Einspielen benutzt → offen, sagt „noch da“ (keinen neuen erzeugen)',
    kept?.status !== 'done' && kept.params.stage === 'kept', JSON.stringify(kept?.params));
  t('Token: seit dem Einspielen benutzt → geschafft (erledigt sich selbst)', item(derive(f({ connected: true, enabled: true, last_used_at: LATER })), 'restoreHaToken')?.status === 'done');
  t('Token: von Hand erledigt', item(derive(f(null, ['haToken'])), 'restoreHaToken')?.status === 'done');
  t('Token: ohne Alias, aber ein Token (dieselbe Installation) → der Punkt erscheint', !!item(derive(facts({ ha: { connected: false, enabled: true, last_used_at: null },
    settings: { restore_followup: marker() } })), 'restoreHaToken'));
  t('Token: ohne Alias und ohne Token → kein Punkt', !item(derive(facts({ settings: { restore_followup: marker() } })), 'restoreHaToken'));
}

// KI-Schlüssel
{
  const f = (aiKeys, done = []) => facts({ aiKeys, settings: { restore_followup: marker(done), mcp_enabled: true } });
  t('KI: eingeschaltet, kein Schlüssel → offen, experimentell, zur KI', item(derive(f([])), 'restoreAiKey')?.status === 'next' && item(derive(f([])), 'restoreAiKey').experimental
    && item(derive(f([])), 'restoreAiKey').href === '#/connections/ai');
  const old = item(derive(f([{ scope: 'mcp', created_at: BEFORE, last_used_at: BEFORE }])), 'restoreAiKey');
  t('KI: alter Schlüssel, seit dem Einspielen nicht benutzt → offen, sagt „noch da“; ohne Schlüssel „neu“', old?.status !== 'done' && old.params.stage === 'kept'
    && item(derive(f([])), 'restoreAiKey').params.stage === 'new' && item(derive(f([{ scope: 'read', created_at: BEFORE }])), 'restoreAiKey').params.stage === 'new');
  t('KI: ein Schlüssel für Skripte (read) seit dem Einspielen zählt nicht', item(derive(f([{ scope: 'read', created_at: LATER, last_used_at: null }])), 'restoreAiKey')?.status !== 'done');
  t('KI: neuer Schlüssel (mcp_write) → geschafft', item(derive(f([{ scope: 'mcp_write', created_at: LATER, last_used_at: null }])), 'restoreAiKey')?.status === 'done');
  t('KI: alter Schlüssel, seit dem Einspielen benutzt → geschafft', item(derive(f([{ scope: 'mcp', created_at: BEFORE, last_used_at: LATER }])), 'restoreAiKey')?.status === 'done');
  t('KI: aus → kein Punkt', !item(derive(facts({ settings: { restore_followup: marker() } })), 'restoreAiKey'));
}

// Verbindungen prüfen
{
  const s = { restore_followup: marker(), evcc_endpoint: 'http://evcc.local:7070', ocr_endpoint: 'http://ollama.local:11434', ha_notify_enabled: true };
  const r = derive(facts({ settings: s, locationDefault: false }));
  const c = item(r, 'restoreConnections');
  // v3.14.0 (Tor) — nur Verbindungen mit eigener Seite unter „Verbindungen“: der eigene Wetter-Ort kommt unverändert mit
  t('Verbindungen: eigener Ort, evcc, Auslesen, Benachrichtigungen → ein Punkt, nennt evcc, Auslesen und Benachrichtigungen in fester Reihenfolge (nicht den Ort), zu den Verbindungen',
    c?.params.list.join() === 'evcc,reading,notifications' && c.href === '#/connections', JSON.stringify(c?.params));
  t('… erledigt sich nicht selbst (erst das Öffnen der Seite oder „Erledigt“), mit dem Merker `done`: geschafft', c.status !== 'done'
    && item(derive(facts({ settings: { ...s, restore_followup: marker(['connections']) }, locationDefault: false })), 'restoreConnections').status === 'done');
  const weatherOnly = derive(facts({ settings: { restore_followup: marker(), weather_auto_fill: true, location_name: 'Musterstadt' }, locationDefault: false }));
  t('… eigener Wetter-Ort allein (Abgleich an): kein Punkt, die Gruppe ist fertig', S.connectionsSetUp(facts({ settings: { weather_auto_fill: true }, locationDefault: false })).join() === ''
    && !item(weatherOnly, 'restoreConnections') && weatherOnly.restore.complete && S.connectionsSetUp(facts({ settings: { inbox_cloud_enabled: true } })).join() === 'reading',
    ids(weatherOnly, 'restore'));
  t('… Verbindungen abgeschaltet (Adresse leer, Cloud und Benachrichtigungen aus): der Punkt verschwindet, die Gruppe ist fertig',
    !item(derive(facts({ settings: { restore_followup: marker(), evcc_endpoint: ' ', ocr_endpoint: '', inbox_cloud_enabled: false, ha_notify_enabled: false }, locationDefault: false })), 'restoreConnections')
    && derive(facts({ settings: { restore_followup: marker(), ocr_endpoint: '' } })).restore.complete);
  const all = derive(facts({ login: true, people: { accounts: 1, without: ['Anna'] }, meters: { gas: [{ id: 'g1' }], strom: [{ id: 's1', external_id: 'x' }] },
    aiKeys: [], locationDefault: false, settings: { ...s, mcp_enabled: true } }));
  t('alle vier Punkte in der Reihenfolge der Prozesskarte, „Kein Punkt kann noch nicht beginnen“ (nichts hält den Merker fest)',
    ids(all, 'restore') === 'restoreAccess,restoreHaToken,restoreAiKey,restoreConnections' && all.items.filter(i => i.group === 'restore').every(i => ['open', 'next', 'done'].includes(i.status)),
    ids(all, 'restore'));
  const allDone = derive(facts({ login: true, people: { accounts: 2, without: [] }, meters: { gas: [{ id: 'g1' }], strom: [{ id: 's1', external_id: 'x' }] },
    ha: { connected: true, enabled: true, last_used_at: LATER }, aiKeys: [{ scope: 'mcp', created_at: LATER }], locationDefault: false,
    settings: { ...s, mcp_enabled: true, restore_followup: marker(['connections']) } }));
  t('alles erledigt (zwei Zugänge, Token benutzt, Schlüssel neu, Verbindungen von Hand) → fertig (4 von 4), als Nächstes wieder aus der eigenen Stufe',
    allDone.restore.complete && allDone.restore.done === 4 && allDone.restore.total === 4 && allDone.next?.group !== 'restore',
    JSON.stringify(allDone.restore));
}

// Verbindungen als Punkte (U-V, D20)
{
  const off = derive(facts({ login: false }));
  const p = item(off, 'people');
  t('Personen und Zugänge: ohne Anmeldung „kann noch nicht beginnen“ unter Erfahren, mit Grund, zählt nicht', p?.group === 'advanced' && p.status === 'blocked'
    && p.reasonKey === 'onboarding.connect.reason.needsLogin' && p.free && off.groups.find(g => g.id === 'advanced').total === off.items.filter(i => i.group === 'advanced' && i.status !== 'optional' && i.id !== 'people').length);
  t('… mit Anmeldung freiwillig, ab einem zweiten Zugang geschafft', item(derive(facts({ login: true, people: { accounts: 1, without: [] } })), 'people').status === 'optional'
    && item(derive(facts({ login: true, people: { accounts: 2, without: [] } })), 'people').status === 'done');
  t('… nur für Verwalter (auch keine Benachrichtigungen, kein evcc)', !['people', 'notifications', 'evcc'].some(id => item(derive(facts({ login: true }), { role: 'member' }), id)));
  t('Benachrichtigungen: ohne Home Assistant kein Punkt', !item(off, 'notifications'));
  const ha = derive(facts({ meters: { gas: [{ id: 'g1' }], strom: [{ id: 's1', external_id: 'x' }] } }));
  t('Benachrichtigungen: mit Home Assistant unter Erfahren, freiwillig, zu den Benachrichtigungen', item(ha, 'notifications')?.group === 'advanced'
    && item(ha, 'notifications').status === 'optional' && item(ha, 'notifications').href === '#/connections/homeassistant/notifications');
  t('… eingeschaltet: geschafft', item(derive(facts({ settings: { ha_notify_enabled: true } })), 'notifications')?.status === 'done');
  t('evcc: mit Strom unter Experte, freiwillig', item(off, 'evcc')?.group === 'expert' && item(off, 'evcc').status === 'optional' && item(off, 'evcc').href === '#/connections/evcc');
  const ev = derive(facts({ settings: { setup_equipment: ['ev'] } }));
  t('evcc: mit E-Auto unter „Nach Weg“, empfohlen', item(ev, 'evcc')?.group === 'ways' && item(ev, 'evcc').recommended);
  t('evcc: eingerichtet → „Nach Weg“, geschafft', item(derive(facts({ settings: { evcc_endpoint: 'http://evcc.local' } })), 'evcc')?.status === 'done');
  t('evcc: ohne Strom kein Punkt', !item(derive(facts({ active: ['gas'], meters: { gas: [{ id: 'g1' }] } })), 'evcc'));
  t('Auslesen einrichten: ohne Weg und ohne Dokumente unter Experte', item(off, 'inboxSetup')?.group === 'expert');
  // v3.14.0 (Merge O6+O6b) — die Wege getrennt (O6): laufend `setup_way` und einmalig `setup_source`; Rechnungen in den
  // Posteingang (`docs`) halten das Auslesen auf beiden Wegen unter „Nach Weg“, der Umzug (`setup_source: move`) nicht
  t('… als Weg gewählt (laufend oder einmalig), eingerichtet oder mit Dokumenten unter „Nach Weg“', item(derive(facts({ settings: { setup_way: 'docs' } })), 'inboxSetup').group === 'ways'
    && item(derive(facts({ settings: { setup_source: 'docs' } })), 'inboxSetup').group === 'ways'
    && item(derive(facts({ settings: { ocr_endpoint: 'http://x' } })), 'inboxSetup').group === 'ways' && item(derive(facts({ inbox: 2 })), 'inboxSetup').group === 'ways');
  t('… der Umzug als Quelle (`setup_source: move`) lässt es unter Experte', item(derive(facts({ settings: { setup_source: 'move' } })), 'inboxSetup')?.group === 'expert');
  const full = derive(facts({ login: true, settings: { setup_equipment: ['ev'], ha_notify_enabled: true } }));
  const seen = full.items.map(i => i.id + (i.utility || ''));
  t('kein Punkt doppelt (Ort, Home Assistant, KI stehen schon in der Liste)', new Set(seen).size === seen.length
    && ['location', 'homeAssistant', 'ai'].every(id => full.items.filter(i => i.id === id).length === 1), seen.join(','));
  t('nichts Neues ist „offen“: als Nächstes und „Bereit für mehr?“ wie bisher', !full.items.some(i => ['people', 'notifications', 'evcc'].includes(i.id) && ['open', 'next'].includes(i.status)));
}

// ── Teil B: DOM mit erfundenen Antworten ─────────────────────────────
console.log('Teil B — Liste, Erledigt, Ausblenden, Übersicht, Sprachen');
const dom = new JSDOM(`<!DOCTYPE html><html><head></head><body>
  <header class="topbar"><div class="topbar__actions"></div></header>
  <div id="app"><main id="view"></main></div><div id="modal-root"></div><div id="toast-stack"></div></body></html>`, { url: 'http://127.0.0.1/', pretendToBeVisual: true });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'getComputedStyle', 'sessionStorage', 'localStorage', 'MutationObserver', 'KeyboardEvent', 'MouseEvent']) {
  try { global[k] = dom.window[k]; } catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}
dom.window.matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
dom.window.HTMLElement.prototype.scrollIntoView = function () {};

const calls = [];
const server = {
  followup: { at: AT, source: 'file', done: [] },
  // „verwalterin“ ohne Zugang: dieselbe Person aus der Sicherung, auf dieser Installation schon mit Zugang (Name)
  users: [{ id: 'u_a', name: 'Verwalterin', role: 'admin', has_account: true }, { id: 'u_b', name: 'Anna', role: 'member', has_account: false },
    { id: 'u_old', name: 'verwalterin ', role: 'admin', has_account: false }],
  usersFail: false,
  session: null,
  token: { enabled: false, created_at: null, last_used_at: null },
  keys: [],
};
// eigener Ort (nicht der des Landesprofils 51/10): „Verbindungen prüfen“ nennt ihn
const settings = () => ({ language: 'de', active_utilities: ['gas', 'strom'], country: 'DE', latitude: 50.1, longitude: 8.7, location_name: 'Probe',
  mcp_enabled: true, evcc_endpoint: server.evcc ?? 'http://evcc.local', demo_household: null, restore_followup: server.followup });
const json = (data, status = 200) => new Response(JSON.stringify(status < 400 ? { success: true, data } : { success: false, error: data }), { status, headers: { 'Content-Type': 'application/json' } });
global.fetch = dom.window.fetch = async (url, opts = {}) => {
  const u = String(url);
  const method = (opts.method || 'GET').toUpperCase();
  const lm = u.match(/public\/locales\/([a-z]+)\.json$/);
  if (lm) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${lm[1]}.json`), 'utf8'), { status: 200 });
  if (/languages\.json$/.test(u)) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', 'languages.json'), 'utf8'), { status: 200 });
  const body = opts.body ? JSON.parse(opts.body) : null;
  calls.push({ method, url: u, body });
  if (u.includes('/api/utilities')) return json(U);
  if (/\/api\/settings$/.test(u)) return json(settings());
  if (u.includes('/api/countries')) return json([{ code: 'DE', latitude: 51, longitude: 10, languages: ['de'] }]);
  if (u.includes('/api/meters-overview')) return json({ utilities: [{ utility: 'gas', meters: [{ id: 'g1' }] }, { utility: 'strom', meters: [{ id: 's1', external_id: 'sensor.strom' }] }] });
  if (u.includes('/api/readings-overview')) return json({ rows: [{ meter_id: 'g1', reading_count: 3 }, { meter_id: 's1', reading_count: 3 }] });
  if (/\/contracts$/.test(u)) return json([{ id: 'c1', advance_payments: [{ from: '2026-01-01', amount_eur: 50 }] }]);
  if (u.includes('/api/users')) return server.usersFail ? json('Zeitüberschreitung', 504) : json(server.users);
  if (/\/api\/session$/.test(u)) return json(server.session || {});
  if (u.includes('/api/auth/keys')) return json(server.keys);
  if (u.includes('/api/auth/token')) return json(server.token);
  if (u.includes('/api/backup/followup') && method === 'POST') {
    if (server.followup && !server.followup.done.includes(body.done)) server.followup = { ...server.followup, done: [...server.followup.done, body.done] };
    return json({ restore_followup: server.followup });
  }
  if (u.includes('/api/backup/followup') && method === 'DELETE') { server.followup = null; return json({ restore_followup: null }); }
  return json([]);
};
const tick = async (n = 40) => { for (let i = 0; i < n; i++) await new Promise(r => setTimeout(r, 0)); };
const text = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
const { initI18n } = await import(JS('lib/i18n.js'));
await initI18n('de');
const levels = await import(JS('lib/levels.js'));
const state = await import(JS('state.js'));
const O = await import(JS('lib/onboarding.js'));
const Card = await import(JS('components/onboarding-card.js'));
const view = document.getElementById('view');
const deletes = () => calls.filter(c => c.method === 'DELETE' && c.url.includes('/api/backup/followup')).length;

levels.setSession({ mode: 'password', role: 'admin', authenticated: true, user: { id: 'u_a', name: 'Verwalterin' } });
levels.applyLevel('advanced');
{
  const res = await O.loadSteps({ full: true });
  t('Laden: Zugänge aus /api/users (Anna ohne Zugang; „verwalterin“ aus der Sicherung ist die Verwalterin mit Zugang), Anmeldung aus der Sitzung, Schlüssel nur mit Merker und KI',
    res.facts.login === true && res.facts.people?.without.join() === 'Anna' && res.facts.people.accounts === 1 && Array.isArray(res.facts.aiKeys)
    && calls.some(c => c.url.includes('/api/auth/keys')), JSON.stringify(res.facts.people));
  view.innerHTML = O.stepsHtml(res, { context: 'help' });
  O.wireSteps(view);
  const g = view.querySelector('[data-group="restore"]');
  t('Liste: „Wieder in Betrieb“ zuerst, als offene Gruppe, 0 von 4', view.querySelector('[data-group]') === g && g?.tagName === 'SECTION'
    && text(g.querySelector('.onb-group__name')) === 'Wieder in Betrieb' && text(g.querySelector('.onb-group__count')) === '0 von 4', text(g?.querySelector('.onb-group__title')));
  t('… je Punkt Titel, Auswirkung und ⓘ mit dem Grund', [...g.querySelectorAll('[data-step]')].every(li => li.querySelector('a') && li.querySelector('[data-info-toggle][aria-controls]') && text(li.querySelector('[data-role="item-info"]')).length > 10
    && text(li.querySelector('.muted.small')).length > 10));
  const acc = g.querySelector('[data-step="restoreAccess"]');
  t('… Zugänge nennt Anna, fett, und führt zu den Zugängen', text(acc).includes('Noch ohne Zugang: Anna.') && acc.querySelector('strong') && acc.querySelector('a').getAttribute('href') === '#/settings/access?field=users',
    text(acc));
  const conn = g.querySelector('[data-step="restoreConnections"]');
  // v3.14.0 (Tor) — der eigene Ort kommt mit der Sicherung (kein Punkt); der Satz sagt, dass Öffnen genügt
  const say = text(conn.querySelector('.muted.small'));
  t('… Verbindungen nennt evcc (nicht den Wetter-Ort) und sagt, dass Öffnen genügt', say.startsWith('Eingerichtet: evcc.') && !say.includes('Wetter')
    && /Schon das Öffnen hakt den Punkt ab\./.test(say), say);
  t('… Token „neu“ (keiner auf dem Gerät)', text(g.querySelector('[data-step="restoreHaToken"] a')) === 'Token für Home Assistant neu'
    && /Erzeuge einen neuen/.test(g.querySelector('[data-step="restoreHaToken"] [data-role="item-info"]')?.textContent || ''));
  t('… je offener Punkt „Erledigt“ mit Icon und Vorlesetext', g.querySelectorAll('[data-act="onb-restore-done"]').length === 4
    && !!g.querySelector('[data-act="onb-restore-done"] svg') && g.querySelector('[data-act="onb-restore-done"]').getAttribute('aria-label') === '„Zugänge neu vergeben“ als erledigt markieren');
  t('… „Ausblenden“ mit Icon', !!g.querySelector('[data-act="onb-restore-dismiss"] svg'));
  t('… als Nächstes der erste Punkt dort', view.querySelector('[data-status="next"]')?.dataset.step === 'restoreAccess');
  t('Erfahren: „Personen und Zugänge“ (Anmeldung an, ein Zugang: freiwillig)', view.querySelector('[data-step="people"]')?.dataset.status === 'optional');

  // von Hand erledigt
  g.querySelector('[data-step="restoreConnections"] [data-act="onb-restore-done"]').click();
  await tick(80);
  const post = calls.find(c => c.method === 'POST' && c.url.includes('/api/backup/followup'));
  t('„Erledigt“ schickt den Punkt an den Server', post?.body?.done === 'connections', JSON.stringify(post?.body));
  const g2 = view.querySelector('[data-group="restore"]');
  t('… die Liste zeichnet sich neu: Verbindungen geschafft, 1 von 4, ohne „Erledigt“ dort', g2?.querySelector('[data-step="restoreConnections"]')?.dataset.status === 'done'
    && text(g2.querySelector('.onb-group__count')) === '1 von 4' && !g2.querySelector('[data-step="restoreConnections"] [data-act="onb-restore-done"]'), text(g2?.querySelector('.onb-group__count')));
  t('… Meldung „Als erledigt markiert.“', /Als erledigt markiert\./.test(text(document.getElementById('toast-stack'))));
  t('… solange etwas offen ist, bleibt der Merker', deletes() === 0);

  // dieselbe Installation: der Token ist noch da, aber seit dem Einspielen nicht benutzt → „prüfen“, nicht „neu“
  server.token = { enabled: true, created_at: BEFORE, last_used_at: BEFORE };
  state.invalidateSettings();
  view.innerHTML = O.stepsHtml(await O.loadSteps({ full: true }), {});
  const kept = view.querySelector('[data-step="restoreHaToken"]');
  t('Token noch da: „Token für Home Assistant prüfen“, offen, ⓘ sagt, keinen neuen zu erzeugen', text(kept?.querySelector('a')) === 'Token für Home Assistant prüfen'
    && kept.dataset.status !== 'done' && /Erzeuge keinen neuen/.test(kept.querySelector('[data-role="item-info"]')?.textContent || '')
    && text(kept).includes('Sobald Home Assistant wieder sendet'), text(kept));

  // eine Antwort fehlt (Zeitüberschreitung bei den Zugängen): auch wenn sonst alles erledigt ist, bleibt der Merker
  server.users = server.users.map(u => ({ ...u, has_account: true }));
  server.token = { enabled: true, created_at: LATER, last_used_at: LATER };
  server.keys = [{ id: 'k1', name: 'KI', scope: 'mcp', created_at: LATER, last_used_at: null }];
  server.usersFail = true;
  state.invalidateSettings();
  const partial = await O.loadSteps({ full: true });
  await tick(80);
  t('Zugänge kommen nicht an: nicht fertig, kein DELETE (der Merker bleibt)', !partial.restore.complete && !partial.restore.known && deletes() === 0 && !!server.followup,
    JSON.stringify(partial.restore));
  server.usersFail = false;

  // der Rest erledigt sich selbst: Zugang für Anna, Token benutzt, neuer KI-Schlüssel
  server.keys = [{ id: 'k1', name: 'KI', scope: 'mcp', created_at: LATER, last_used_at: null }];
  state.invalidateSettings();
  const done = await O.loadSteps({ full: true });
  await tick(80);
  t('alles erledigt (Zugang da, Token benutzt, Schlüssel neu): fertig, der Merker geht von selbst (DELETE)', done.restore.complete && deletes() === 1 && server.followup === null,
    JSON.stringify(done.restore));
  view.innerHTML = O.stepsHtml(done, {});
  t('… die fertige Gruppe zeigt die Liste nicht mehr', !view.querySelector('[data-group="restore"]'));
  await O.loadSteps({ full: true });
  await tick(40);
  t('… danach ohne Merker: keine Gruppe, kein weiteres DELETE', deletes() === 1);
}

// Ausblenden (nach Rückfrage)
{
  server.followup = { at: AT, source: 'snapshot', done: [] };
  server.token = { enabled: false, created_at: null, last_used_at: null };
  state.invalidateSettings();
  const res = await O.loadSteps({ full: true });
  view.innerHTML = O.stepsHtml(res, {});
  O.wireSteps(view);
  view.querySelector('[data-act="onb-restore-dismiss"]').click();
  await tick(20);
  const modal = document.querySelector('#modal-root .modal');
  t('Ausblenden fragt erst', text(modal?.querySelector('.modal__title')) === '„Wieder in Betrieb“ ausblenden?' && deletes() === 1, text(modal?.querySelector('.modal__title')));
  modal.querySelector('[data-act="cancel"]').click();
  await tick(20);
  t('… Abbrechen ändert nichts', deletes() === 1 && !!server.followup);
  view.querySelector('[data-act="onb-restore-dismiss"]').click();
  await tick(20);
  document.querySelector('#modal-root .modal [data-act="ok"]').click();
  await tick(80);
  t('… bestätigt: Merker weg, Liste ohne die Gruppe', deletes() === 2 && server.followup === null && !view.querySelector('[data-group="restore"]') && !!view.querySelector('[data-group="basics"]'));
}

// Übersicht: Grundlagen fertig, trotzdem „Wieder in Betrieb“
{
  server.followup = { at: AT, source: 'file', done: [] };
  server.users = [...server.users, { id: 'u_c', name: 'Ben', role: 'member', has_account: false }];
  state.invalidateSettings();
  O.setListHidden(true);   // die Liste „Erste Schritte“ auf diesem Gerät ausgeblendet
  const slot = document.createElement('div');
  view.innerHTML = '';
  view.appendChild(slot);
  const res = await Card.fillOnboardingCard(slot);
  const card = slot.querySelector('[data-role="onboarding-card"]');
  t('Übersicht: Grundlagen fertig, Liste ausgeblendet, nach dem Einspielen trotzdem die Karte', res?.basics.complete && !!card);
  t('… nur „Wieder in Betrieb“ (keine Grundlagen, kein Neu anfangen, kein „Ausblenden“ der Liste), Fortschritt der Gruppe',
    [...card.querySelectorAll('[data-group]')].map(g => g.dataset.group).join() === 'restore' && !card.querySelector('[data-act="onb-reset"]')
    && !card.querySelector('[data-act="onb-hide"]') && text(card.querySelector('[data-role="onb-progress"]')) === '1 von 4', text(card.querySelector('[data-role="onb-progress"]')));
  t('… Zugänge nennt Ben', text(card.querySelector('[data-step="restoreAccess"]')).includes('Noch ohne Zugang: Ben.'));
  // alles von Hand erledigen: die Karte geht
  for (const key of ['access', 'haToken', 'connections']) {
    slot.querySelector(`[data-act="onb-restore-done"][data-key="${key}"]`)?.click();
    await tick(100);
  }
  t('… nach dem letzten „Erledigt“ geht die Karte, der Merker auch, Meldung „alles erledigt“', !slot.querySelector('[data-role="onboarding-card"]') && server.followup === null
    && /Wieder in Betrieb: alles erledigt\./.test(text(document.getElementById('toast-stack'))), slot.innerHTML.slice(0, 120));
  O.setListHidden(false);
}

// Anmeldung seit dem Laden der Seite eingeschaltet: nach dem Einspielen fragt die Liste die Sitzung frisch
{
  server.followup = { at: AT, source: 'file', done: [] };
  server.users = [{ id: 'u_a', name: 'Verwalterin', role: 'admin', has_account: true }, { id: 'u_b', name: 'Anna', role: 'member', has_account: false }];
  levels.setSession({ mode: 'off', role: 'admin', authenticated: true });
  state.invalidateSettings();
  const off = await O.loadSteps({ full: true });
  server.session = { mode: 'password', authenticated: true, role: 'admin' };
  state.invalidateSettings();
  const on = await O.loadSteps({ full: true });
  t('Sitzung frisch: ohne Anmeldung kein Punkt Zugänge, nach dem Einschalten (ohne Neuladen) schon', !off.items.some(i => i.id === 'restoreAccess')
    && on.items.find(i => i.id === 'restoreAccess')?.params.names.join() === 'Anna');
  server.session = null;
  levels.setSession({ mode: 'password', role: 'admin', authenticated: true, user: { id: 'u_a', name: 'Verwalterin' } });
}

// Mitglied: nichts davon
{
  server.followup = { at: AT, source: 'file', done: [] };
  state.invalidateSettings();
  levels.setSession({ mode: 'password', role: 'member', authenticated: true, user: { id: 'u_b', name: 'Anna' } });
  const before = calls.length;
  const res = await O.loadSteps({ full: true });
  view.innerHTML = O.stepsHtml(res, { admin: false });
  t('Mitglied: keine Gruppe, keine Verbindungspunkte, fragt weder Zugänge noch Schlüssel', !view.querySelector('[data-group="restore"], [data-step="people"]')
    && !calls.slice(before).some(c => /\/api\/(users|auth\/keys)/.test(c.url)) && deletes() === 3);
  levels.setSession({ mode: 'password', role: 'admin', authenticated: true, user: { id: 'u_a', name: 'Verwalterin' } });
}

// v3.14.0 (Tor) — „Öffnen genügt“: Öffnet ein Verwalter die Seite „Verbindungen“ oder eine Unterseite (der Hauszustand hört
// auf et:route mit dem Bereich `connections`), ist „Verbindungen prüfen“ erledigt, über denselben Weg wie „Erledigt“
{
  const posts = () => calls.filter(c => c.method === 'POST' && c.url.includes('/api/backup/followup'));
  server.followup = { at: AT, source: 'file', done: [] };
  levels.setSession({ mode: 'password', role: 'member', authenticated: true, user: { id: 'u_b', name: 'Anna' } });
  state.invalidateSettings();
  let n = posts().length;
  await O.connectionsOpened();
  t('Verbindungen geöffnet als Mitglied: nichts erledigt', posts().length === n && !server.followup.done.length);
  levels.setSession({ mode: 'password', role: 'admin', authenticated: true, user: { id: 'u_a', name: 'Verwalterin' } });
  state.invalidateSettings();
  let changed = 0;
  const told = [];   // was die Meldung trägt: der neue Stand vom Server, nicht nur „etwas hat sich geändert“
  const count = (ev) => { changed++; told.push(`${(ev.detail?.keys || []).join()}:${(ev.detail?.settings?.restore_followup?.done || []).join()}`); };
  window.addEventListener('et:settingschange', count);
  await Promise.all([O.connectionsOpened(), O.connectionsOpened()]);
  await tick(20);
  t('… als Verwalter, Punkt offen: „connections“ einmal an den Server (wie „Erledigt“), auch doppelt gerufen; die Einstellungen melden sich neu',
    posts().length === n + 1 && posts().at(-1)?.body?.done === 'connections' && server.followup.done.join() === 'connections' && changed >= 1,
    `${posts().length - n} · ${JSON.stringify(server.followup)} · ${changed}`);
  // Im Szenario (usecase-u10) zählt der Hauszustand nach jedem Schreiben ohnehin neu; dass die Liste den erledigten Punkt
  // selbst meldet (Kopf-Hinweis, Hauszustand ohne Wartezeit), hält nur dieser Fall
  t('… die Meldung nennt den Merker und trägt den erledigten Punkt (frisch vom Server)', told.includes('restore_followup:connections'), told.join(' | '));
  window.removeEventListener('et:settingschange', count);
  n = posts().length;
  state.invalidateSettings();
  await O.connectionsOpened();
  t('… schon erledigt: kein zweites Mal', posts().length === n);
  server.followup = { at: AT, source: 'file', done: [] };
  server.evcc = '';
  state.invalidateSettings();
  await O.connectionsOpened();
  t('… keine Verbindung eingerichtet (nur der eigene Wetter-Ort): kein Punkt, nichts erledigt', posts().length === n && !server.followup.done.length);
  server.evcc = undefined;
  server.followup = null;
  state.invalidateSettings();
  await O.connectionsOpened();
  t('… ohne Merker: nichts', posts().length === n);
}

// v3.14.0 (Merge O7+O7b) — „Wo bin ich?“ aus dem Hauszustand (#/help?section=setup&at=<Zustand>): die Hilfe zeigt die
// Stelle der Liste, die der Hauszustand nennt. „Wieder in Betrieb“: die Gruppe dort (die Pfadleiste darüber kennt nur die
// Stufen und steht auf der eigenen); sonst „Erste Schritte“ mit der Pfadleiste direkt darunter. `at` zählt nur als
// bekannter Zustand (lib/household-state.js HS_STATES).
{
  server.followup = { at: AT, source: 'file', done: [] };
  state.invalidateSettings();
  const Help = await import(JS('views/help.js'));
  const jump = async (q) => {
    view.innerHTML = '';
    await Help.render(view, [], { query: new URLSearchParams(q) });
    await tick(20);
    return document.activeElement;
  };
  let el = await jump('section=setup&at=restored');
  const path = view.querySelector('[data-role="onb-path"] [aria-current="step"]');
  t('Wo bin ich? Wieder in Betrieb (Verwalter): Fokus auf der Gruppe „Wieder in Betrieb“ (die Pfadleiste steht auf der eigenen Stufe)',
    !!el && el === view.querySelector('[data-group="restore"] .onb-group__title') && path?.dataset.station === 'advanced', `${el?.tagName} ${text(el).slice(0, 40)}`);
  t('Hilfe: Karte „So richtest du ein“ oben verlinkt (v3.14.0, O8)', view.querySelector('[data-role="help-map"]')?.getAttribute('href') === '#/help/map');
  el = await jump('section=setup&at=setup');
  t('… Einrichtung: „Erste Schritte“, die Pfadleiste der Stufen direkt darunter', el?.id === 'help-setup'
    && el.closest('section')?.querySelector('[data-role="setup"] [data-role="onb-path"]') === view.querySelector('[data-role="onb-path"]'), el?.id || el?.tagName);
  el = await jump('section=setup&at=%3Cimg%20src%3Dx%3E');
  t('… unbekannter Zustand aus der Adresse: wie ohne (Überschrift), nichts davon im Dokument', el?.id === 'help-setup' && !view.querySelector('img[src="x"]'), el?.id || el?.tagName);
  levels.setSession({ mode: 'password', role: 'member', authenticated: true, user: { id: 'u_b', name: 'Anna' } });
  state.invalidateSettings();
  el = await jump('section=setup&at=restored');
  t('… Mitglied (keine Gruppe „Wieder in Betrieb“): „Erste Schritte“', el?.id === 'help-setup' && !view.querySelector('[data-group="restore"]'), el?.id || el?.tagName);
  levels.setSession({ mode: 'password', role: 'admin', authenticated: true, user: { id: 'u_a', name: 'Verwalterin' } });
  view.innerHTML = '';
}

// sieben Sprachen: keine rohen Schlüssel
{
  server.followup = { at: AT, source: 'file', done: [] };
  server.users = [...server.users, { id: 'u_d', name: 'Kim', role: 'member', has_account: false }];
  server.token = { enabled: false };
  levels.setSession({ mode: 'off', role: 'admin', authenticated: true });
  for (const lang of ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl']) {
    await initI18n(lang);
    state.invalidateSettings();
    const res = await O.loadSteps({ full: true });
    // Anmeldung aus: „Personen und Zugänge“ kann noch nicht beginnen, Zugänge nicht in „Wieder in Betrieb“
    view.innerHTML = O.stepsHtml(res, {});
    const html = view.innerHTML + [...view.querySelectorAll('[data-role="item-info"]')].map(b => b.textContent).join(' ');
    t(`${lang}: Gruppe, Punkte, ⓘ und Grund ohne rohe Schlüssel`, !!view.querySelector('[data-group="restore"]') && !/onboarding\.(restore|connect)\./.test(html)
      && !!view.querySelector('[data-step="people"][data-status="blocked"] [data-role="reason"]') && !view.querySelector('[data-step="restoreAccess"]'));
  }
  await initI18n('de');
}

console.log(`\nonboarding-restore: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
