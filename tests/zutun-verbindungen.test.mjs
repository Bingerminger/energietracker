// =====================================================================
// v3.12.0 (M2) — Zu tun und Verbindungen ohne Server (Antworten erfunden, Form wie die API):
// Filter und Zahlen, keine Zeile doppelt, Vorschläge der KI mit der Zusage und dem Hinweis ohne
// Anmeldung, Notiz im Vorschlag, Rolle (Mitglieder sehen keine KI-Zeilen und fragen nichts ab),
// Stufe (das Menü bleibt, Reiter und Zeilen wirken, „Weitere“ ohne Stufenwechsel), jede Zeile
// von Verbindungen führt zu einer Seite, Wegweiser und KI-Anleitung bleiben erreichbar.
//
// Aufruf: node tests/zutun-verbindungen.test.mjs
// =====================================================================
import { createRequire } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { dirname, resolve } from 'node:path';
import { readFileSync } from 'node:fs';

const __dir = dirname(fileURLToPath(import.meta.url));
const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(__dir, '..');
const JS = pathToFileURL(resolve(ROOT, 'public', 'js')).href;

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}`); }
  else { fail++; console.log(`  ✗ ${name}${info ? ` — ${info}` : ''}`); }
};
const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><div id="app"><main id="view"></main></div><div id="modal-root"></div><div id="toast-root"></div><div id="toast-stack"></div></body></html>',
  { url: 'http://127.0.0.1/', pretendToBeVisual: true });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'localStorage', 'sessionStorage', 'getComputedStyle', 'MutationObserver', 'URLSearchParams']) {
  try { global[k] = dom.window[k]; } catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch { /* */ }
dom.window.scrollTo = () => {};
global.scrollTo = () => {};
dom.window.Element.prototype.scrollIntoView = () => {};
const tick = (ms = 0) => new Promise(r => setTimeout(r, ms));
const until = async (fn, n = 120) => { for (let i = 0; i < n && !fn(); i++) await tick(10); return fn(); };

const STATE = {
  settings: { language: 'de', ui_level: 'expert', mcp_enabled: true, mcp_apply_in_app: true, location_name: 'Musterstadt', weather_auto_fill: true, evcc_endpoint: '', ha_notify_enabled: false, ocr_endpoint: '', home_ca_pem: '', home_tls_insecure: false },
  events: [
    { uid: 'rem1', kind: 'reminder', due_now: true, severity: 'overdue', date: '2026-10-01', title: 'Heizungswartung', params: { title: 'Heizungswartung' }, ref: { days_until: -7 }, href: '#/todo/dates', can_mark_done: true },
    { uid: 'rights-a', kind: 'rights', due_now: true, severity: 'warning', date: '2026-11-16', title: 'Sonderkündigung', ref: { recommendation_id: 'rights-a', deadline: '2026-11-16' }, href: '#/todo?art=rec&rec=rights-a', can_mark_done: true },
    { uid: 'spaeter', kind: 'reminder', due_now: false, severity: 'upcoming', date: '2027-01-01', title: 'Später', params: { title: 'Später' }, ref: {}, href: '#/todo/dates' },
  ],
  recs: [
    { id: 'rights-a', severity: 'warning', category: 'recht', title: 'Sonderkündigung möglich', detail: 'Der Preis steigt.', evidence: { check: 'special_termination', finding_id: 'rights-a', norms: [] } },
    { id: 'eff1', severity: 'info', category: 'effizienz', title: 'Hoher Sommerverbrauch', detail: 'Im Juli lag der Verbrauch über dem Schnitt.', evidence: {} },
  ],
  inbox: { entries: [{ id: 'd1', name: 'Jahresabrechnung Gas', status: 'read', created_at: '2026-11-01T08:00:00+01:00' }, { id: 'd2', name: 'Erledigt', status: 'filed' }], folder: { dir: 'posteingang', pending: 0 } },
  proposals: [{ id: 'mp_a', kind: 'reading', summary: 'Gas: Stand 13.200 m³ eintragen', key_name: 'Laptop', status: 'open', created_at: '2026-11-04T10:00:00+01:00', expires_at: '2026-11-05T10:00:00+01:00', untrusted: { name: 'Keller', note: 'Vom Flur abgelesen' } }],
  status: { enabled: true, setting: true, locked_by_env: false, apply_in_app: true, login_active: false, share_identifiers: false, share_documents: false },
  journal: [{ at: '2026-11-04T16:02:00+01:00', key_name: 'Laptop', name: 'list_meters', result: 'ok', ms: 12 }],
  rights: { enabled: true, bills_recorded: 1 },
  reminders: [{ id: 'r1', status: 'due' }, { id: 'r2', status: 'overdue' }, { id: 'r3', status: 'upcoming' }],
  auth: { enabled: false, created_at: null },
  session: { mode: 'off', authenticated: true, role: 'admin' },
};
const calls = [];
const json = (data, status = 200) => new Response(JSON.stringify({ success: status < 400, data }), { status, headers: { 'Content-Type': 'application/json' } });
global.fetch = async (url, opts = {}) => {
  const u = String(url);
  const m = u.match(/public\/locales\/([a-z]+)\.json/) || u.match(/locales\/([a-z]+)\.json/);
  if (m) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
  const method = (opts.method || 'GET').toUpperCase();
  calls.push(`${method} ${u.replace(/^.*\/api\//, '/api/')}`);
  // v3.15.0 (C2) — Sammelanfrage: die gewählten Teile wie ihre Einzelrouten; STATE.bundle = 'fail' → 500, partErrors je Teil
  if (/\/api\/dashboard/.test(u)) {
    if (STATE.bundle === 'fail') return json({}, 500);
    const all = { agenda: { events: STATE.events }, recommendations: STATE.recs, inbox: STATE.inbox, rights: STATE.rights, reminders: STATE.reminders };
    const want = (new URL(u, 'http://127.0.0.1/').searchParams.get('parts') || Object.keys(all).join(',')).split(',');
    return json({ parts: Object.fromEntries(want.filter(k => k in all).map(k => [k, STATE.partErrors?.[k] || { status: 200, data: all[k] }])) });
  }
  if (/\/api\/reminders$/.test(u)) return json(STATE.reminders);
  if (/\/api\/mcp/.test(u) && STATE.session.role !== 'admin') return json({}, 403);
  if (/\/api\/mcp\/proposals\/[^/]+\/apply$/.test(u) && method === 'POST') { STATE.proposals = []; return json({ failed: [] }); }
  if (/\/api\/mcp\/proposals\/[^/]+$/.test(u) && method === 'DELETE') { STATE.proposals = []; return json({ rejected: true }); }
  if (/\/api\/mcp\/proposals$/.test(u)) return json(STATE.proposals);
  if (/\/api\/mcp\/status$/.test(u)) return json(STATE.status);
  if (/\/api\/mcp\/journal$/.test(u)) return json(STATE.journal);
  if (/\/api\/agenda/.test(u)) return json({ events: STATE.events });
  if (/\/api\/recommendations/.test(u)) return json(STATE.recs);
  if (/\/api\/inbox\/cloud/.test(u)) return json({ enabled: false, provider: null, has_key: false, providers: [] });
  if (/\/api\/inbox\/folder/.test(u)) return json({ imported: [{ id: 'inb_000000000001' }], failed: [], dir: 'posteingang' });
  if (/\/api\/inbox/.test(u)) return json(STATE.inbox);
  if (/\/api\/rights/.test(u)) return json(STATE.rights);
  if (/\/api\/session$/.test(u)) return json(STATE.session);
  if (/\/api\/auth\/token$/.test(u)) return json(STATE.auth);
  if (/\/api\/settings$/.test(u)) return json(STATE.settings);
  if (/\/api\/utilities$/.test(u)) return json([{ key: 'gas', label: 'Gas', reading_kind: 'cumulative' }]);
  return json([]);
};

const { t: tr, setLocale, loadLocale, initI18n } = await import(`${JS}/lib/i18n.js`).then(m => ({ ...m }));
if (initI18n) await initI18n('de'); else if (setLocale) await setLocale('de'); else if (loadLocale) await loadLocale('de');
const levels = await import(`${JS}/lib/levels.js`);
const Todo = await import(`${JS}/views/todo.js`);
const Conn = await import(`${JS}/views/connections.js`);
const Hist = await import(`${JS}/views/activity.js`);
const HistAi = await import(`${JS}/views/activity-ai.js`);
const state = await import(`${JS}/state.js`);
const view = document.getElementById('view');
const q = (s) => new URLSearchParams(s);
const open = async (query = '') => { view.innerHTML = ''; await Todo.render(view, [], { query: q(query) }); await tick(20); return view; };
const conn = async (...p) => { view.innerHTML = ''; state.invalidateSettings?.(); await Conn.render(view, p, {}); await tick(20); return view; };
const count = (art) => view.querySelector(`[data-art="${art}"] [data-role="todo-count"]`)?.textContent.trim();
const rows = () => [...view.querySelectorAll('.dash-todo__list > li')];
levels.applyLevel('expert');

console.log('Zu tun › Offen');
await open();
t('Überschrift Zu tun, Kalender und Neuer Termin oben', view.querySelector('h1')?.textContent === 'Zu tun' && !!view.querySelector('#rem-subscribe') && view.querySelector('#rem-add')?.getAttribute('href') === '#/todo/dates?add=1');
t('Filter: Alle, Fristen und Termine, Empfehlungen, Rechte, Post, KI-Vorschläge', [...view.querySelectorAll('[data-art]')].map(b => b.dataset.art).join() === 'alle,frist,rec,rights,post,ki', [...view.querySelectorAll('[data-art]')].map(b => b.dataset.art).join());
t('Zahl unter „Alle“ ist die Zahl der Zeilen', Number(count('alle')) === rows().length && rows().length === 5, `${count('alle')} / ${rows().length}`);
t('KI-Vorschlag steht oben', rows()[0]?.hasAttribute('data-mcp-proposal'));
t('Nur Fälliges aus der Agenda', !/Später/.test(view.textContent));
t('Empfehlung aus der Agenda steht nur einmal', rows().filter(r => /Sonderkündigung/.test(r.textContent)).length === 1);
t('Empfehlung ohne Agenda als Zeile, sie führt zur Karte', view.querySelector('[data-role="todo-rec"] a')?.getAttribute('href') === '#/todo?art=rec&rec=eff1');
t('Post: nur was noch Arbeit macht, führt zum Dokument', view.querySelectorAll('[data-role="todo-post"]').length === 1 && view.querySelector('[data-role="todo-post"] a')?.getAttribute('href') === '#/inbox/d1');
const offen = await Todo.loadOffen();
t('Die Zahl am Menü ist dieselbe wie unter „Alle“', Todo.offenCount(offen) === 5, String(Todo.offenCount(offen)));

console.log('Vorschläge der KI');
await open('art=ki');
const row = view.querySelector('[data-mcp-proposal]');
t('Adresse wählt den Filter', view.querySelector('[data-art="ki"]')?.classList.contains('active'));
t('Satz, Schlüssel, Art und Frist', /13\.200 m³/.test(row?.textContent || '') && /Laptop/.test(row?.textContent || '') && /Zählerstand/.test(row?.textContent || '') && /Gültig bis/.test(row?.textContent || ''), row?.textContent.replace(/\s+/g, ' '));
t('Notiz und Zähler stehen im Vorschlag', /Vom Flur abgelesen/.test(row?.querySelector('[data-role="mcp-proposal-context"]')?.textContent || '') && /Keller/.test(row?.querySelector('[data-role="mcp-proposal-context"]')?.textContent || ''));
t('Zusage „nur in der App“', /„Übernehmen“/.test(view.querySelector('[data-role="mcp-proposals-hint"]')?.textContent || '') && /hier/.test(view.querySelector('[data-role="mcp-proposals-hint"]')?.textContent || ''));
t('Hinweis ohne Anmeldung', /Anmeldung ist aus/.test(view.querySelector('[data-role="mcp-no-login"]')?.textContent || ''));
t('Weg zu Stand und Schlüsseln bleibt', !!view.querySelector('a[href="#/connections/ai"]'));
row.querySelector('[data-mcp-apply]').click();
await until(() => document.querySelector('.modal [data-act="ok"]'));
t('Übernehmen fragt nach, mit Satz, Zähler und Notiz', /13\.200 m³/.test(document.querySelector('.modal [data-role="confirm-detail"]')?.textContent || '') && /Vom Flur/.test(document.querySelector('.modal [data-role="confirm-detail"]')?.textContent || ''));
document.querySelector('.modal [data-act="ok"]').click();
await until(() => calls.some(c => /proposals\/mp_a\/apply/.test(c)));
await until(() => view.querySelector('[data-role="todo-empty"]'));
t('Übernommen: POST …/apply, Liste leer, Zahl 0, Fokus bleibt auf dem Filter', calls.some(c => c === 'POST /api/mcp/proposals/mp_a/apply') && !!view.querySelector('[data-role="todo-empty"]') && count('ki') === '0' && document.activeElement?.dataset?.art === 'ki');
STATE.proposals = [{ id: 'mp_b', kind: 'reading', summary: 'Strom: Stand eintragen', key_name: 'Laptop', status: 'open' }];
await open('art=ki');
view.querySelector('[data-mcp-reject]').click();
await until(() => document.querySelector('.modal [data-act="ok"]'));
document.querySelector('.modal [data-act="ok"]').click();
await until(() => calls.some(c => /DELETE .*proposals\/mp_b/.test(c)));
await until(() => view.querySelector('[data-role="todo-empty"]'));
t('Ablehnen: DELETE, Liste leer', calls.some(c => c === 'DELETE /api/mcp/proposals/mp_b') && !!view.querySelector('[data-role="todo-empty"]'));
STATE.proposals = [{ id: 'mp_c', kind: 'reading', summary: 'Wasser', key_name: 'L', status: 'open' }];
STATE.status = { ...STATE.status, enabled: false, setting: false };
await open();
t('KI aus: Vorschlag bleibt sichtbar, nur Ablehnen', !!view.querySelector('[data-mcp-reject="mp_c"]') && !view.querySelector('[data-mcp-apply]'));
STATE.status = { ...STATE.status, enabled: true, setting: true, login_active: true };
await open('art=ki');
t('Mit Anmeldung kein Hinweis „Anmeldung ist aus“', !view.querySelector('[data-role="mcp-no-login"]'));
STATE.status = { ...STATE.status, apply_in_app: false };
await open('art=ki');
t('Bestätigung im KI-Programm: der Satz sagt es', /KI-Programm/.test(view.querySelector('[data-role="mcp-proposals-hint"]')?.textContent || ''));
STATE.status = { ...STATE.status, apply_in_app: true, login_active: false };
// v3.15.0 (W5, Lead F1 A) — ein Vorschlag der Werkstatt wird dort übernommen: in „Zu tun“ der Weg dorthin statt „Übernehmen“
STATE.proposals = [{ id: 'mp_w', kind: 'workshop', summary: 'Werkstatt: Räume kühler: 1 Grad kühler. Im Monat 430 € statt heute 478 €.', key_name: 'Laptop', status: 'open',
  untrusted: { reason: 'Kostet nichts.' }, workshop: { selection: { saving: { room: 1 } }, figures: { today: 478, after: 430 }, as_of: '2027-01-15' } }];
await open('art=ki');
const ws = view.querySelector('[data-mcp-proposal="mp_w"]');
t('Werkstatt: Zeile mit Satz, Art und Begründung der KI', /430 € statt heute 478 €/.test(ws?.textContent || '') && /Werkstatt/.test(ws?.textContent || '') && /Kostet nichts/.test(ws?.querySelector('[data-role="mcp-proposal-context"]')?.textContent || ''), ws?.textContent.replace(/\s+/g, ' '));
t('Werkstatt: „In der Werkstatt ansehen“ statt „Übernehmen“, Ablehnen bleibt', ws?.querySelector('[data-mcp-workshop]')?.getAttribute('href') === '#/forecast'
  && /In der Werkstatt ansehen/.test(ws?.querySelector('[data-mcp-workshop]')?.textContent || '') && !ws?.querySelector('[data-mcp-apply]') && !!ws?.querySelector('[data-mcp-reject]'));
STATE.proposals = [{ id: 'mp_c', kind: 'reading', summary: 'Wasser', key_name: 'L', status: 'open' }];   // wie davor

console.log('Empfehlungen und Rechte');
await open('art=rec&rec=rights-a');
await until(() => view.querySelector('.rec-card'));
t('Sprungmarke: volle Karte hervorgehoben', view.querySelector('[data-rec-target]')?.dataset.recId === 'rights-a' && view.querySelector('[data-art="rec"]')?.classList.contains('active'));
t('Stufen-Filter unter Empfehlungen', view.querySelectorAll('.rec-sev .seg__btn').length === 4);
t('Rechte-Hinweis mit Brief oder Handbuch, Ausblenden an der Karte', !!view.querySelector('[data-role="rights-card"] [data-role="rights-doc"], [data-role="rights-card"] [data-role="letter-button"]') && !!view.querySelector('[data-dismiss="rights-a"]'));
await open('rec=rights-a');
await until(() => view.querySelector('.rec-card'));
t('Sprungmarke allein wählt den Filter Empfehlungen', view.querySelector('[data-art="rec"]')?.classList.contains('active'));
await open('art=rights');
await until(() => view.querySelector('.rec-card'));
t('Filter Rechte zeigt nur Rechte', view.querySelectorAll('.rec-card').length === 1 && !!view.querySelector('[data-role="rights-card"]') && !view.querySelector('.rec-sev'));
const before = STATE.rights;
STATE.recs = STATE.recs.filter(r => r.category !== 'recht');
await open('art=rights');
await until(() => view.querySelector('[data-role="rights-letter-way"]'));
t('Rechte ohne Befund: der Weg über die Vertragskarte bleibt', !!view.querySelector('[data-role="rights-letter-way"] a[href="#/contracts"]'));
STATE.rights = { enabled: false, bills_recorded: 0 };
await open();
t('Land ohne Regeln: kein Filter Rechte', !view.querySelector('[data-art="rights"]'));
STATE.rights = before;
STATE.recs = [{ id: 'rights-a', severity: 'warning', category: 'recht', title: 'Sonderkündigung möglich', detail: 'x', evidence: {} }];

console.log('Verlauf');
view.innerHTML = '';
await Hist.render(view);
t('Erledigt und Zugriffe der KI als Knöpfe', !!view.querySelector('[data-role="history-pills"] a[href="#/todo/history/ai"]') && view.querySelector('[data-role="history-pills"] .pill.active')?.getAttribute('href') === '#/todo/history');
view.innerHTML = '';
await HistAi.render(view);
await until(() => view.querySelector('[data-mcp-journal]'));
t('Zugriffe: Protokoll mit Schlüssel und Aufruf, unter dem Reiter Verlauf', /Laptop/.test(view.querySelector('[data-mcp-journal]')?.textContent || '') && /list_meters/.test(view.querySelector('[data-mcp-journal]')?.textContent || ''));

console.log('Verbindungen');
await conn();
const ids = () => [...view.querySelectorAll('.zeile-wrap')].map(z => z.id.slice(2)).join();
t('Experte: alle neun Zeilen in drei Gruppen', ids() === 'post,ha,wetter,evcc,kalender,ki,benachr,schluessel,tls' && view.querySelectorAll('section.zeilen').length === 3, ids());
t('Weg zum Wegweiser', !!view.querySelector('[data-role="connections-way"] a[href="#/help/setups"]'));
const hrefs = [...view.querySelectorAll('.zeile-wrap a')].map(a => a.getAttribute('href'));
const { routeExists, redirectFor } = await import(`${JS}/router.js`);
t('Jede Zeile führt zu einer Seite', hrefs.every(h => routeExists(h.slice(1))) && hrefs.length === 9, hrefs.join(' '));
t('Stand aus den Daten: Wetter aktiv, evcc aus, KI an', view.querySelector('#v-wetter [data-state="active"]') && view.querySelector('#v-evcc [data-state="off"]') && view.querySelector('#v-ki [data-state="on"]') && /Musterstadt/.test(view.querySelector('#v-wetter')?.textContent || ''));
STATE.settings = { ...STATE.settings, evcc_endpoint: 'http://192.0.2.1:7070', home_tls_insecure: true };
await conn();
t('Stand folgt: evcc an, Heimnetz ohne Prüfung', !!view.querySelector('#v-evcc [data-state="on"]') && !!view.querySelector('#v-tls [data-state="unchecked"]'));
STATE.settings = { ...STATE.settings, evcc_endpoint: '', home_tls_insecure: false };
await conn('ai');
t('KI: Anleitung und Reiter', !!view.querySelector('[data-role="mcp-guide"]') && [...view.querySelectorAll('.section-tabs a')].map(a => a.getAttribute('href')).join() === '#/connections/ai,#/connections/ai/connect,#/todo?art=ki,#/todo/history/ai' && !!view.querySelector('[data-role="connection-crumb"] a[href="#/connections"]'));
t('KI: Schalter und Kennnummern stehen hier', !!view.querySelector('#mcp-enabled') && !!view.querySelector('#mcp-apply-in-app') && !!view.querySelector('#mcp-share-identifiers') && !!view.querySelector('#mcp-share-documents'));
t('KI: Hinweis ohne Anmeldung auch am Schalter', !!view.querySelector('#mcp-card [data-role="mcp-no-login"]'));
await conn('ai', 'connect');
t('KI verbinden: Schlüssel und Vorlagen', !!view.querySelector('#mcp-connect-card #btn-mcp-key-create') && !!view.querySelector('[data-mcp-client="openwebui"]'));
STATE.status = { ...STATE.status, locked_by_env: true };
await conn('ai');
t('ET_MCP=off: Kein Reiter Verbinden', !view.querySelector('a[href="#/connections/ai/connect"]'));
STATE.status = { ...STATE.status, locked_by_env: false };
await conn('homeassistant');
t('Home Assistant: vier Reiter, Token', view.querySelectorAll('.section-tabs a').length === 4 && !!view.querySelector('#btn-ha-generate'));
// v3.14.0 — Home Assistant „eingerichtet“: Token angelegt oder in den letzten 7 Tagen gelesen (`connected` des Servers); dieselben
// Fälle wie Server und Liste (tests/fixtures/ha-connected.json). Bis dahin nur der Token: Eine Integration, die ohne Token liest,
// stand als „nicht eingerichtet“ da
{
  const fx = JSON.parse(readFileSync(resolve(ROOT, 'tests/fixtures/ha-connected.json'), 'utf8'));
  const savedAuth = STATE.auth;
  const wrong = [];
  for (const c of fx.cases) {
    STATE.auth = { enabled: c.token, created_at: null, last_used_at: null, last_read_at: c.read_at, connected: c.connected };
    await conn();
    const state = view.querySelector('#v-ha [data-state]')?.getAttribute('data-state');
    if (state !== (c.connected ? 'active' : 'notSet')) wrong.push(`${c.name}: ${state}`);
  }
  t(`Home Assistant: Zeile wie die Regel des Servers (${fx.cases.length} Fälle, Token oder gelesen)`, wrong.length === 0 && fx.cases.length >= 6, wrong.join(' | '));
  STATE.auth = { enabled: true, created_at: null };   // älterer Server ohne `connected`: der Token wie bisher
  await conn();
  t('… älterer Server ohne `connected`: der Token', view.querySelector('#v-ha [data-state]')?.getAttribute('data-state') === 'active');
  // Seite Home Assistant: „zuletzt gelesen …“ bzw. noch nichts gelesen
  STATE.auth = { enabled: false, created_at: null, last_used_at: null, last_read_at: '2026-12-06T12:00:00+00:00', connected: true };
  await conn('homeassistant');
  await until(() => view.querySelector('[data-role="ha-last-read"]'));
  const lastRead = view.querySelector('[data-role="ha-last-read"]')?.textContent || '';
  STATE.auth = { enabled: false, created_at: null, last_used_at: null, last_read_at: null, connected: false };
  await conn('homeassistant');
  await until(() => view.querySelector('[data-role="ha-last-read"]'));
  const never = view.querySelector('[data-role="ha-last-read"]')?.textContent || '';
  t('Seite Home Assistant: „zuletzt gelesen …“ mit Zeitpunkt, sonst „noch nichts gelesen“', lastRead.startsWith('Home Assistant hat zuletzt gelesen: ')
    && /2026|06\.12|6\.12/.test(lastRead) && never === tr('settings.ha.neverRead'), `${lastRead} | ${never}`);
  STATE.auth = savedAuth;
}
await conn('keys');
t('Schlüssel: API-Schlüssel, Wege zu Token und KI-Schlüsseln', !!view.querySelector('#keys-card #btn-key-create') && !!view.querySelector('a[href="#/connections/homeassistant"]') && !!view.querySelector('a[href="#/connections/ai/connect"]'));
await conn('reading');
t('Post und Fotos: Auslesen, Texterkennung, Ordner und Kurzbefehl', !!view.querySelector('#inbox-reading-card') && !!view.querySelector('[data-key="ocr_model"]') && !!view.querySelector('#inbox-channels'));
await conn('evcc');
t('evcc: Feld und Speicherleiste', !!view.querySelector('[data-key="evcc_endpoint"]') && !!view.querySelector('[data-role="savebar"]'));
await conn('homenet');
t('Heimnetz: Felder und Speicherleiste', !!view.querySelector('[data-key="home_ca_pem"]') && !!view.querySelector('[data-key="home_tls_insecure"]') && !!view.querySelector('[data-role="savebar"]'));
await conn('calendar');
t('Kalender: Abo von hier', !!view.querySelector('#rem-subscribe'));

console.log('Stufen');
levels.applyLevel('beginner');
await conn();
t('Einsteiger: Auslesen und Kalender, kein Stufenwechsel nötig', ids() === 'post,kalender', ids());
view.querySelector('#weitere-zeigen')?.click();
t('„Weitere Verbindungen zeigen“ öffnet alle, Stufe bleibt', ids() === 'post,ha,wetter,evcc,kalender,ki,benachr,schluessel,tls' && !view.querySelector('#weitere-zeigen') && levels.currentLevel() === 'beginner', ids());
const nm = await import(`${JS}/lib/nav-model.js`);
t('Einsteiger: dasselbe Menü', nm.sidebarModel([{ key: 'gas', label: 'Gas' }]).flatMap(g => g.children.map(c => c.key)).join() === 'dashboard,todo,readings-entry,inbox,documents,consumption,costs,analysis,household,connections,settings');
t('Einsteiger: Offen, Termine und Verlauf', nm.sectionPages('todo').map(p => p.view).join() === 'todo,reminders,activity');
// v3.15.0 (#104, E75) — Technik folgt dem Schalter, nicht der Stufe: ohne eigene Wahl ab Erfahren an (bis v3.14 sah
// „Erfahren“ Home Assistant und KI, aber nicht Schlüssel, evcc und Heimnetz; jetzt alle, und ausschaltbar)
levels.applyLevel('advanced');
await conn();
t('Erfahren ohne eigene Wahl: Technik an, alle Zeilen (seit v3.15.0, #104)', ids() === 'post,ha,wetter,evcc,kalender,ki,benachr,schluessel,tls', ids());
levels.applyTech(false);
await conn();
t('Erfahren mit Technik aus: Auslesen, Wetter, Kalender', ids() === 'post,wetter,kalender', ids());
levels.applyLevel('beginner');
levels.applyTech(true);
await conn();
t('Einsteiger mit Technik an: alle Anbindungen, Wetterdaten nicht (Stufe)', ids() === 'post,ha,evcc,kalender,ki,benachr,schluessel,tls', ids());
levels.applyTech(null);
levels.applyLevel('expert');

// v3.15.0 (#104, E75 F7) — Werte von Home Assistant schlagen bei ausgeschalteter Technik den Schalter vor (nicht die Stufe),
// höchstens einmal je Gerät und Stufe
{
  const Dash = await import(`${JS}/views/dashboard.js`);
  const ha = { meters: [{ utility: 'gas', external_id: 'sensor.gas' }] };
  // der alte Anlass der Stufe (bis v3.14 gesehen) verdeckt den neuen Vorschlag nicht: eigener Merker
  localStorage.setItem('et-level-hints', JSON.stringify(['expert:homeAssistant', 'beginner:homeAssistant']));
  levels.applyLevel('expert');
  levels.applyTech(false);
  const box = document.createElement('div');
  box.innerHTML = Dash.techSuggestion([{ key: 'gas' }], ha);
  t('Technik aus, Werte von Home Assistant: Vorschlag „Technik und Anbindungen zeigen“ (auch als Experte)',
    !!box.querySelector('[data-role="tech-hint"] [data-act="tech"]') && box.textContent.includes(tr('tech.switch')) && box.textContent.includes(tr('level.reason.homeAssistant')));
  t('… höchstens einmal je Gerät und Stufe', Dash.techSuggestion([{ key: 'gas' }], ha) === '');
  localStorage.removeItem('et-level-hints');
  levels.applyTech(true);
  t('… mit eingeschalteter Technik kein Vorschlag', Dash.techSuggestion([{ key: 'gas' }], ha) === '');
  levels.applyTech(false);
  t('… ohne Werte von Home Assistant kein Vorschlag', Dash.techSuggestion([{ key: 'gas' }], { meters: [{ utility: 'gas' }] }) === '');
  localStorage.removeItem('et-level-hints');
  levels.applyTech(null);
}

// v3.15.0 (#104, W2-92) — Posteingang ausgeblendet: Menü, „Zu tun“ und Kanäle ohne Post, keine Abfrage; die Daten bleiben
console.log('Posteingang ausgeblendet');
STATE.settings = { ...STATE.settings, inbox_hidden: true };
state.invalidateSettings?.();
await state.getSettings();
t('Menü ohne Posteingang', !nm.sidebarModel([{ key: 'gas', label: 'Gas' }]).flatMap(g => g.children.map(c => c.key)).includes('inbox'));
calls.length = 0;
await open();
t('Zu tun: kein Filter „Post“, keine Post-Zeile, keine Abfrage von /api/inbox', !view.querySelector('[data-art="post"]') && !view.querySelector('[data-role="todo-post"]')
  && !calls.some(c => /\/api\/inbox/.test(c)), calls.filter(c => /\/api\/inbox/.test(c)).join());
const countHidden = Todo.offenCount(await Todo.loadOffen());
{
  // der überwachte Ordner arbeitet weiter, meldet aber nichts, solange der Posteingang ausgeblendet ist
  const F = await import(`${JS}/lib/inbox-folder.js`);
  const toasts = () => document.querySelectorAll('.toast').length;
  const before = toasts();
  (await import(`${JS}/state.js`)).invalidateSettings();   // kalter Zwischenspeicher wie beim Start der App
  calls.length = 0;
  const r = await F.scanFolder({ quiet: true });
  await tick(20);
  t('Ordner: eingelesen (Aufruf an den Server), ohne Meldung', calls.some(c => c === 'POST /api/inbox/folder') && r?.imported?.length === 1 && toasts() === before,
    `${calls.join(' ')} · ${toasts()} / ${before}`);
}
{
  const MN = await import(`${JS}/lib/mobile-nav.js`);
  await MN.openCaptureSheet();
  await tick(20);
  const sheet = () => [...document.querySelectorAll('.capture-sheet a')].map(a => a.getAttribute('href'));
  t('Erfassen-Blatt ohne „Versorgerpost ablegen“', sheet().length > 0 && !sheet().includes('#/inbox'), sheet().join(' '));
  document.querySelector('.modal [data-act="close"], .modal .modal__close')?.click();
  await tick(20);
}
await conn('reading');
t('Post und Fotos: Auslesen bleibt, Kurzbefehl und Ordner nicht', !!view.querySelector('#inbox-reading-card') && !view.querySelector('#inbox-channels'));
STATE.settings = { ...STATE.settings, inbox_hidden: false };
state.invalidateSettings?.();
await state.getSettings();
await open();
t('Wieder eingeblendet: Filter und Zeile wie vorher', !!view.querySelector('[data-art="post"]') && view.querySelectorAll('[data-role="todo-post"]').length === 1);
const countShown = Todo.offenCount(await Todo.loadOffen());
t('… die Zahl unter „Alle“ zählt die Post nur eingeblendet', countShown === countHidden + 1, `${countHidden} / ${countShown}`);

// ── v3.15.0 (C2, Discussion #99) — Seitenleiste: eine Anfrage statt sechs bis acht ──────────────────────────────────
// Bis v3.14 fragte die Leiste Agenda, Empfehlungen, Post (zweimal), Rechte, Termine und für Verwalter Vorschläge und Stand
// der KI einzeln. Jetzt die Teile der Sammelanfrage, auf der Startseite deren Teile; einzeln nur ohne Sammelanfrage.
console.log('Seitenleiste');
const Side = await import(`${JS}/lib/sidebar.js`);
{
  const nav = document.createElement('nav');
  nav.id = 'primary-nav';
  const slot = document.createElement('span');
  slot.setAttribute('data-badge', 'reminders');
  document.body.append(nav, slot);
  await Side.buildSidebar();
  STATE.proposals = [{ id: 'mp_s', kind: 'reading', summary: 'Gas', key_name: 'L', status: 'open' }];
  const badge = (k) => Number(document.querySelector(`[data-badge="${k}"] .sidebar__badge`)?.textContent || 0);
  const nums = () => `hints=${badge('hints')} inbox=${badge('inbox')} reminders=${badge('reminders')}`;
  const alle = Todo.offenCount(await Todo.loadOffen());
  const want = `hints=${alle} inbox=1 reminders=2`;
  const bundleCall = 'GET /api/dashboard?utilities=&parts=agenda%2Crecommendations%2Cinbox%2Crights%2Creminders';
  // v3.15.0 (tf) — seit Feinschliff F6 teilen sich gleichzeitige gleiche Leseanfragen eine Antwort (api.js, sharedGet): Ein
  // zweiter Aufruf von api.inbox() kommt dann gar nicht bei fetch an. „Post nur einmal“ zählt deshalb auch die Aufrufe.
  const { api: API } = await import(`${JS}/api.js`);
  const inboxOrig = API.inbox;
  let inboxAsked = 0;
  API.inbox = (...a) => { inboxAsked++; return inboxOrig(...a); };
  const refresh = async (fn = () => Side.refreshSidebarBadges()) => { calls.length = 0; inboxAsked = 0; document.querySelectorAll('[data-badge]').forEach(s => { s.innerHTML = ''; }); await fn(); await tick(30); return [...calls]; };

  let got = await refresh();
  t('Leiste: eine Sammelanfrage mit ihren fünf Teilen, dazu für Verwalter die Vorschläge der KI, sonst nichts',
    got.join(' | ') === `${bundleCall} | GET /api/mcp/proposals`, got.join(' | '));
  t('… Zahlen wie bisher: „Zu tun“ wie „Alle“, Post offen, fällige Termine', nums() === want && alle >= 3, `${nums()} / ${want}`);
  STATE.bundle = 'fail';
  got = await refresh();
  t('Ohne Sammelanfrage einzeln wie bis v3.14, Post nur einmal, ohne Stand der KI',
    got.slice(1).sort().join() === ['GET /api/agenda?days=90', 'GET /api/inbox', 'GET /api/mcp/proposals', 'GET /api/recommendations', 'GET /api/reminders', 'GET /api/rights'].sort().join() && got[0] === bundleCall
    && inboxAsked === 1, `${got.join(' | ')} · api.inbox ${inboxAsked}×`);
  t('… dieselben Zahlen', nums() === want, nums());
  delete STATE.bundle;
  STATE.partErrors = { inbox: { status: 503, error: 'kaputt', code: 'errors.storage.corrupted' } };
  got = await refresh();
  t('Ein Teil mit Fehler: kein zweiter Versuch einzeln, die übrigen Zahlen kommen', !got.some(c => /\/api\/inbox/.test(c)) && badge('inbox') === 0 && badge('reminders') === 2 && badge('hints') === alle - 1, `${got.join(' | ')} · ${nums()}`);
  delete STATE.partErrors;

  // Start auf der Startseite: die Leiste wartet auf deren Teile
  window.dispatchEvent(new CustomEvent('et:route', { detail: { view: 'dashboard', key: 'dashboard' } }));
  got = await refresh(() => Side.startSidebarBadges());
  t('Start auf der Startseite: keine eigene Anfrage, solange deren Teile ausstehen', got.length === 0 && nums() === 'hints=0 inbox=0 reminders=0', got.join(' | '));
  const parts = { agenda: { status: 200, data: { events: STATE.events } }, recommendations: { status: 200, data: STATE.recs }, inbox: { status: 200, data: STATE.inbox },
    rights: { status: 200, data: STATE.rights }, reminders: { status: 200, data: STATE.reminders }, summary: { status: 200, data: {} } };
  got = await refresh(() => window.dispatchEvent(new CustomEvent('et:dashboard-parts', { detail: parts })));
  t('… die Teile der Startseite: Zahlen ohne Sammelanfrage (nur die Vorschläge der KI)', got.join() === 'GET /api/mcp/proposals' && nums() === want, `${got.join(' | ')} · ${nums()}`);
  got = await refresh(() => window.dispatchEvent(new CustomEvent('et:dashboard-parts', { detail: parts })));
  t('… danach zählt ein Wechsel der Startseite nicht neu (wie bis v3.14)', got.length === 0, got.join(' | '));
  got = await refresh(() => Side.startSidebarBadges());
  got = got.concat(await refresh(() => window.dispatchEvent(new CustomEvent('et:route', { detail: { view: 'readings-entry', key: 'readings-entry' } }))));
  t('Startseite verlassen, bevor ihre Teile da sind: die Leiste fragt selbst', got.join(' | ') === `${bundleCall} | GET /api/mcp/proposals` && nums() === want, got.join(' | '));
  window.dispatchEvent(new CustomEvent('et:route', { detail: { view: 'dashboard', key: 'dashboard' } }));
  got = await refresh(() => Side.startSidebarBadges());
  got = got.concat(await refresh(() => window.dispatchEvent(new CustomEvent('et:dashboard-parts', { detail: null }))));
  t('Startseite ohne Sammelanfrage (Fehler): die Leiste fragt selbst', got.join(' | ') === `${bundleCall} | GET /api/mcp/proposals` && nums() === want, got.join(' | '));
  window.dispatchEvent(new CustomEvent('et:route', { detail: { view: 'todo', key: 'todo' } }));
  got = await refresh(() => window.dispatchEvent(new CustomEvent('et:badges-refresh')));
  t('Eine Änderung (et:badges-refresh) auf einer anderen Seite: wieder eine Anfrage', got.join(' | ') === `${bundleCall} | GET /api/mcp/proposals` && nums() === want, got.join(' | '));
  // Zusammenführung C2 × A3 (#104, 15.12.2026): Posteingang ausgeblendet → Sammelanfrage ohne den Teil „inbox“, keine Zahl
  STATE.settings = { ...STATE.settings, inbox_hidden: true };
  state.invalidateSettings?.();
  await state.getSettings();
  got = await refresh();
  t('Posteingang ausgeblendet: Sammelanfrage ohne den Teil „inbox“, keine Abfrage der Post, Zahl 0',
    got[0] === 'GET /api/dashboard?utilities=&parts=agenda%2Crecommendations%2Crights%2Creminders' && !got.some(c => /\/api\/inbox/.test(c)) && badge('inbox') === 0,
    `${got.join(' | ')} · ${nums()}`);
  STATE.settings = { ...STATE.settings, inbox_hidden: false };
  state.invalidateSettings?.();
  await state.getSettings();
  API.inbox = inboxOrig;
  nav.remove();
  slot.remove();
}

console.log('Mitglied');
STATE.session = { mode: 'password', authenticated: true, role: 'member', user: { id: 'u_a', name: 'A', role: 'member', prefs: {} } };
levels.setSession(STATE.session);
calls.length = 0;
await open('art=ki');
t('Zu tun: kein Filter und keine Zeile der KI, Adresse fällt auf Alle', !view.querySelector('[data-art="ki"], [data-mcp-proposal]') && !!view.querySelector('[data-art="alle"].active'));
await conn();
t('Verbindungen: keine KI, keine Schlüssel', !view.querySelector('#v-ki, #v-schluessel') && !!view.querySelector('#v-ha'));
await conn('ai');
t('KI-Seite: ein Satz statt der Karten', !!view.querySelector('[data-role="mcp-admin-only"]') && !view.querySelector('#mcp-card'));
await conn('keys');
t('Schlüssel: nur der Hinweis', !view.querySelector('#keys-card'));
view.innerHTML = '';
await Hist.render(view);
t('Verlauf: keine Zugriffe', !view.querySelector('[data-role="history-pills"]'));
view.innerHTML = '';
await HistAi.render(view);
t('Zugriffe: ein Satz', !!view.querySelector('[data-role="mcp-admin-only"]'));
t('Kein Abruf von /api/mcp', !calls.some(c => /\/api\/mcp/.test(c)), calls.filter(c => /\/api\/mcp/.test(c)).join());
// v3.15.0 (C2) — die Seitenleiste eines Mitglieds: genau die Sammelanfrage. Die Einstellungen lädt die App beim Start;
// die Leiste liest sie seit A3 (#104, Posteingang ausgeblendet) aus dem Zwischenspeicher (Zusammenführung 15.12.2026).
await state.getSettings();
calls.length = 0;
await Side.refreshSidebarBadges();
await tick(30);
t('Seitenleiste eines Mitglieds: genau eine Anfrage, die Sammelanfrage', calls.length === 1 && /^GET \/api\/dashboard\?utilities=&parts=/.test(calls[0]), calls.join(' | '));

// v3.15.0 (#112, E78) — das Klimanormal gleicht genau dem der Beispielhaushalte: eine Zeile „Zu tun“ mit dem Titel des Servers,
// Sprung zum Standort (Verbindungen → Wetterdaten) und dem Haken (wer wirklich am Ort der Beispiele wohnt)
console.log('Klimanormal der Beispiele (v3.15.0, #112)');
{
  const Dash = await import(`${JS}/views/dashboard.js`);
  const title = 'Das Klimanormal stammt vermutlich aus dem Beispielhaushalt. Bitte Standort prüfen.';
  const ev = { uid: 'climate_normal_sample', kind: 'climate_normal_sample', date: '2026-12-15', title, title_key: 'calendar.event.climateNormalSample',
    params: {}, severity: 'due', due_now: true, href: '#/connections/weather', ref: { fetched_on: '2026-11-20' },
    occurrence: 'climate_normal_sample@2026-11-20', can_mark_done: true, done: null };
  const it = Dash.buildTodo([ev], []).find(x => x.ev?.kind === 'climate_normal_sample');
  t('eine Zeile mit dem Titel des Servers und „Standort prüfen“', !!it && it.text === title && it.action === tr('dashboard.todo.locationAction')
    && tr('dashboard.todo.locationAction') === 'Standort prüfen', JSON.stringify(it));
  t('… führt zum Standort, eine Adresse, die es gibt', it?.href === '#/connections/weather' && routeExists('/connections/weather'));
  t('… nicht fällig: keine Zeile', !Dash.buildTodo([{ ...ev, due_now: false, severity: 'upcoming' }], []).some(x => x.ev?.kind === 'climate_normal_sample'));
  t('… im Verlauf unter „Empfehlungen“', (await import(`${JS}/lib/activity.js`)).AREAS.climate_normal_sample === 'recommendations');
}

// v3.15.1 (#142) — ein beschädigter Beleg: eine Zeile mit dem Titel des Servers, Sprung zu „Dokumente“ mit gesetzter Suche,
// kein Haken (erledigt aus den Daten)
console.log('Beschädigter Beleg (v3.15.1, #142)');
{
  const Dash = await import(`${JS}/views/dashboard.js`);
  const title = tr('calendar.event.attachmentDamaged', { name: 'Vertrag Haus.pdf' });
  const ev = { uid: 'attachment_damaged-att_0123456789abcdef', kind: 'attachment_damaged', date: '2026-12-29', title, title_key: 'calendar.event.attachmentDamaged',
    params: { name: 'Vertrag Haus.pdf' }, severity: 'due', due_now: true, href: '#/documents?q=Vertrag%20Haus.pdf', ref: { attachment_id: 'att_0123456789abcdef' },
    occurrence: 'attachment_damaged-att_0123456789abcdef@att_0123456789abcdef', can_mark_done: false, done: null };
  const it = Dash.buildTodo([ev], []).find(x => x.ev?.kind === 'attachment_damaged');
  t('eine Zeile mit dem Namen des Belegs und „Dokumente“', it?.text === 'Der Beleg „Vertrag Haus.pdf“ ist beschädigt und fehlt in neuen Sicherungen. Bitte neu hochladen oder löschen.'
    && it.action === 'Dokumente', JSON.stringify(it));
  t('… führt zu „Dokumente“, die Suche findet ihn', routeExists('/documents')
    && (await import(`${JS}/lib/documents.js`)).filtersFrom(new URLSearchParams(it.href.split('?')[1])).q === 'Vertrag Haus.pdf', it?.href);
}

console.log('Alte Adressen');
t('Sprungmarke des Servers kommt an', routeExists('/todo') && redirectFor('/recommendations', q('rec=x')) === '#/todo?art=rec&rec=x');
const demo = readFileSync(resolve(ROOT, 'public/js/lib/demo-mode.js'), 'utf8');
// v3.13.0 — die Zeile führt zur Hauptfunktion des laufenden Release (Prognose), über eine Adresse, die es gibt
const newsHref = (demo.match(/DEMO_NEWS = \{[^}]*href: '([^']+)'/) || [])[1] || '';
t('Demo: Zeile „Neu in“ führt zu einer Adresse, die es gibt', newsHref.startsWith('#/') && routeExists(newsHref.slice(1).split('?')[0]));
// v3.15.0 (Feinschliff fs3, A5-10, fs-F6 Empfehlung A) — Abrechnung erwartet/überfällig: kurzer Titel aus `ref` und `params`,
// darunter Versorger mit Zeitraum, Frist und bei Überfälligkeit der Rat; der Satz des Servers bleibt für Kalender, HA und KI
console.log('Zu tun › Abrechnung erwartet');
{
  const D = await import(`${JS}/views/dashboard.js`);
  const { fmt } = await import(`${JS}/lib/format.js`);
  const ev = (ref, params = { label: 'Strom', provider: 'Beispiel-Energie', from: '2025-10-01', until: '2026-09-30' }) => ({
    kind: 'bill_expected', due_now: true, severity: ref.overdue ? 'overdue' : 'due', href: '#/bill-check?utility=strom&capture=1',
    title: 'Abrechnung überfällig: Strom (Beispiel-Energie) für 01.10.2025 – 30.09.2026. Die gesetzliche Frist ist verstrichen, bitte beim Versorger nachfragen',
    params, ref: { utility: 'strom', period_from: '2025-10-01', period_until: '2026-09-30', final: false, deadline: '2026-11-29', overdue: false, ...ref } });
  const over = D.billTodoText(ev({ overdue: true }));
  t('Abrechnung überfällig: kurzer Titel, Versorger mit Zeitraum, Frist, Rat', over.text === 'Strom: Abrechnung überfällig'
    && over.subLines[0] === `Beispiel-Energie, ${fmt.date('2025-10-01')} – ${fmt.date('2026-09-30')}`
    && over.subLines[1] === tr('dashboard.todo.billOverdueSince', { date: fmt.date('2026-11-29') }) && over.subLines[2] === 'Bitte beim Versorger nachfragen.'
    && over.subLines.length === 3, JSON.stringify(over));
  const exp = D.billTodoText(ev({}));
  t('Abrechnung erwartet: Frist des Versorgers, ohne Rat', exp.text === 'Strom: Abrechnung erwartet' && exp.subLines.length === 2
    && exp.subLines[1] === tr('dashboard.todo.billDeadline', { date: fmt.date('2026-11-29') }), JSON.stringify(exp));
  t('Schlussrechnung: eigener Titel, ohne Frist „keine gesetzliche Frist“', D.billTodoText(ev({ final: true, overdue: true })).text === 'Strom: Schlussrechnung überfällig'
    && D.billTodoText(ev({ final: true, deadline: null })).text === 'Strom: Schlussrechnung erwartet'
    && D.billTodoText(ev({ final: true, deadline: null })).subLines[1] === tr('dashboard.todo.billNoDeadline'));
  t('ohne Versorger nur der Zeitraum (aus `ref`)', D.billTodoText(ev({}, { label: 'Gas', from: '2025-01-01', until: '2025-12-31' })).subLines[0]
    === `${fmt.date('2025-10-01')} – ${fmt.date('2026-09-30')}`);
  t('älterer Server ohne Name der Art: der Satz des Servers bleibt', D.billTodoText(ev({}, {})).text.startsWith('Abrechnung überfällig: Strom (Beispiel-Energie)'));
  t('jeder kurze Titel steht in jeder Sprache', Object.values(D.BILL_TODO_KEYS).every(k => ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl']
    .every(l => /\{label\}/.test(String(k.split('.').reduce((a, p) => a?.[p], JSON.parse(readFileSync(resolve(ROOT, `public/locales/${l}.json`), 'utf8')))))))
    && Object.keys(D.BILL_TODO_KEYS).length === 4);
  const items = D.buildTodo([ev({ overdue: true })], []);
  t('Zu tun nimmt den kurzen Titel und die Zeilen darunter', items.length === 1 && items[0].text === 'Strom: Abrechnung überfällig'
    && items[0].subLines.length === 3 && items[0].tone === 'alert' && !items[0].sub, JSON.stringify(items[0]).slice(0, 200));
}

console.log(`\n  zutun-verbindungen: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
