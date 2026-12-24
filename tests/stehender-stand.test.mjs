// =====================================================================
// v3.14.0 (#69) — „Stand aus Home Assistant steht“ in der Oberfläche ohne Server:
// eine Zeile unter „Zu tun“ (Agenda-Art `reading_stale`) mit dem Titel des
// Servers, den Tagen darunter, dem Sprung zu den Ablesungen des Zählers und dem
// Haken (abhakbar je Lücke); Bereich „Ablesungen“ im Verlauf; die Einstellung
// „Home Assistant: Hinweis nach … Tagen ohne Änderung“ neben „Warnung nach“.
// Das Ereignis ist erfunden (Form wie GET /api/agenda).
//
// Aufruf: node tests/stehender-stand.test.mjs
// =====================================================================
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';
import { readFileSync } from 'node:fs';

const __dir = dirname(fileURLToPath(import.meta.url));
const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(__dir, '..');
const JS = resolve(ROOT, 'public', 'js');

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
};

const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><main id="view"></main></body></html>', { url: 'http://127.0.0.1/' });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'getComputedStyle', 'sessionStorage', 'localStorage']) {
  try { global[k] = dom.window[k]; }
  catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}

global.fetch = async (url) => {
  const m = String(url).match(/public\/locales\/([a-z]+)\.json$/);
  if (m) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
  return new Response(JSON.stringify({ success: true, data: [] }), { status: 200, headers: { 'Content-Type': 'application/json' } });
};

const { initI18n } = await import(`${JS}/lib/i18n.js`);
await initI18n('de');
const D = await import(`${JS}/views/dashboard.js`);

const ev = (extra = {}) => ({
  uid: 'reading_stale-wasser-m_waschkueche', kind: 'reading_stale', date: '2026-10-02',
  title: 'Wasser: Stand aus Home Assistant seit 26.09.2026 unverändert (Waschküche)', title_key: 'calendar.event.readingStale',
  params: { label: 'Wasser', meter: 'Waschküche', date: '2026-09-26' }, severity: 'due', due_now: true,
  href: '#/utility/wasser?meter=m_waschkueche', occurrence: 'reading_stale-wasser-m_waschkueche@2026-09-26', can_mark_done: true, done: null,
  ref: { utility: 'wasser', meter_id: 'm_waschkueche', changed_on: '2026-09-26', last_reading: '2026-10-02', days_unchanged: 6, counter: 21.4, unit: 'm³' },
  ...extra,
});

console.log('Zu tun');
const it = D.buildTodo([ev()], []).find(x => x.ev?.kind === 'reading_stale');
t('eine Zeile mit dem Titel des Servers', it?.text === ev().title, it?.text);
t('darunter die Tage und was zu tun ist', it?.sub === 'Seit 6 Tagen derselbe Stand. Prüfe den Sensor in Home Assistant. Steht der Zähler wirklich, markiere den Hinweis als erledigt.', it?.sub);
t('ein Tag: Einzahl', D.buildTodo([ev({ ref: { ...ev().ref, days_unchanged: 1 } })], [])[0]?.sub.startsWith('Seit 1 Tag derselbe Stand.'));
t('Sprung zu den Ablesungen des Zählers', it?.href === '#/utility/wasser?meter=m_waschkueche&view=readings', it?.href);
t('„Ablesungen ansehen“', it?.action === 'Ablesungen ansehen', it?.action);
t('abhakbar: das Ereignis hängt an der Zeile, kein Knopf der Ablesungsprüfung', it?.ev?.can_mark_done === true && !it?.readingCheck);
t('nicht fällig oder erledigt: keine Zeile', !D.buildTodo([ev({ due_now: false, severity: 'upcoming', can_mark_done: false, done: { auto: false } })], [])
  .some(x => x.ev?.kind === 'reading_stale'));

console.log('Verlauf und Einstellung');
const A = await import(`${JS}/lib/activity.js`);
t('Verlauf: Bereich „Ablesungen“', A.AREAS.reading_stale === 'readings');
const S = await import(`${JS}/views/settings-fields.js`);
const group = S.GROUPS.find(g => g.fields.some(f => f.key === 'alert_days_unchanged_ingest'));
const keys = group?.fields.map(f => f.key) ?? [];
t('neben „Warnung nach“, Stufe „advanced“', keys.indexOf('alert_days_unchanged_ingest') === keys.indexOf('alert_days_since_reading') + 1
  && group?.level === 'advanced' && group?.page === 'display', keys.join(', '));
t('Einheit „Tagen ohne Änderung“', group?.fields.find(f => f.key === 'alert_days_unchanged_ingest')?.unitKey === 'settings.unit.daysUnchanged');
const de = JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', 'de.json'), 'utf8'));
t('Beschriftung „Home Assistant: Hinweis nach … Tagen ohne Änderung“',
  de.settings.field.alert_days_unchanged_ingest.label === 'Home Assistant: Hinweis nach' && de.settings.unit.daysUnchanged === 'Tagen ohne Änderung');
const { redirectFor } = await import(`${JS}/router.js`);
const to = redirectFor('/settings', new URLSearchParams('field=alert_days_unchanged_ingest'));
t('Sprung zum Feld landet auf „Anzeige und Erinnerungen“', to === '#/settings/display?field=alert_days_unchanged_ingest', String(to));

// ── v3.15.0 (B-13) — Schalter am Zähler „Hinweis bei stehendem Stand“, Vorgabe nach Rolle ──────────────────────────
// Die Vorgabe kommt vom Server (/api/utilities: `stale_alert`, `stale_alert_off_roles`, Utilities::staleAlertDefault).
// Der Schalter folgt der gewählten Rolle, bis jemand ihn anfasst; geschickt wird er nur angefasst, und nur als
// Abweichung von der Vorgabe (sonst null). Erfundene Verbrauchsarten in der Form von GET /api/utilities.
console.log('Schalter am Zähler (B-13)');
const SR = await import(`${JS}/lib/standing-readings.js`);
const STROM = { key: 'strom', label: 'Strom', icon: '⚡', unit: 'kWh', consumption_unit: 'kWh', reading_kind: 'cumulative',
  meter_roles: ['household', 'heat_pump', 'ev_charger'], stale_alert_off_roles: ['ev_charger'], has_contracts: true };
const EINSPEISUNG = { key: 'pv_einspeisung', label: 'PV-Einspeisung', unit: 'kWh', reading_kind: 'cumulative', stale_alert: false };
const GAS = { key: 'gas', label: 'Gas', unit: 'm³', reading_kind: 'cumulative' };
t('Vorgabe: Haushalt und Wärmepumpe an, Wallbox aus', SR.staleAlertDefault(STROM, 'household') && SR.staleAlertDefault(STROM, 'heat_pump')
  && !SR.staleAlertDefault(STROM, 'ev_charger'));
t('Vorgabe: Einspeisung ganz aus, Gas an (Art ohne Rollen)', !SR.staleAlertDefault(EINSPEISUNG, null) && SR.staleAlertDefault(GAS, null));
t('ein eigener Wert am Zähler gewinnt', SR.staleAlertChecked(STROM, { stale_alert: true }, 'ev_charger') === true
  && SR.staleAlertChecked(STROM, { stale_alert: false }, 'household') === false && SR.staleAlertChecked(STROM, {}, 'ev_charger') === false);

// der echte Dialog „Neuer Zähler“ / „Zähler bearbeiten“ mit einer Attrappe der API
document.body.insertAdjacentHTML('beforeend', '<div id="modal-root"></div><div id="toast-stack"></div>');
const sent = [];
const EXISTING = { id: 'm_strom_haus', name: 'Haus', icon: '⚡', active: true, devices: [{ id: 'd1', installed_on: '2026-01-01', initial_counter: 0 }], baseline_events: [] };
global.fetch = async (url, opts = {}) => {
  const u = String(url);
  const m = u.match(/public\/locales\/([a-z]+)\.json$/);
  if (m) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
  const json = (data, status = 200) => new Response(JSON.stringify({ success: true, data }), { status, headers: { 'Content-Type': 'application/json' } });
  const method = (opts.method || 'GET').toUpperCase();
  if (method !== 'GET') { sent.push({ method, url: u, body: opts.body ? JSON.parse(opts.body) : null }); return json({ id: 'm_neu', ...(opts.body ? JSON.parse(opts.body) : {}) }, method === 'POST' ? 201 : 200); }
  if (/\/api\/utilities(\?|$)/.test(u)) return json([STROM]);
  if (/\/api\/utility\/strom\/meters(\?|$)/.test(u)) return json([EXISTING]);
  if (/\/api\/settings(\?|$)/.test(u)) return json({ active_utilities: ['strom'] });
  return json([]);
};
const M = await import(`${JS}/views/meters.js`);
const view = document.getElementById('view');
const wait = (ms) => new Promise(r => setTimeout(r, ms));
async function dialog(open) {
  view.innerHTML = '';
  await M.render(view, ['strom']);
  await wait(50);
  open();
  for (let i = 0; i < 40 && !document.querySelector('#modal-root #meter-form'); i++) await wait(25);
  return document.querySelector('#modal-root #meter-form');
}
async function save(form) {
  const before = sent.length;
  // JSDOM kennt den Zugriff über den Namen am Formular nicht (im Browser überdeckt er auch `name` und `role`)
  for (const el of form.elements) if (el.name) Object.defineProperty(form, el.name, { value: el, configurable: true });
  form.closest('.modal, [role="dialog"]')?.querySelector('[data-act="save"]')?.click()
    ?? document.querySelector('#modal-root [data-act="save"]')?.click();
  for (let i = 0; i < 40 && sent.length === before; i++) await wait(25);
  if (sent.length === before) console.log(`    (nichts geschickt: ${document.querySelector('.toast-stack, .toast')?.textContent?.trim() || '–'})`);
  return sent.length === before ? null : sent.at(-1);
}
const change = (el) => el.dispatchEvent(new window.Event('change', { bubbles: true }));
process.on('unhandledRejection', (e) => t('kein Fehler im Dialog', false, e?.stack || String(e)));
try {
  let f = await dialog(() => view.querySelector('[data-action="new-meter"]')?.click());
  let box = f?.querySelector('[name="stale_alert"]');
  t('Dialog: Schalter in der ersten Gruppe, mit Hilfetext', !!box && box.closest('fieldset')?.dataset.section === 'meter'
    && box.getAttribute('aria-describedby') === 'mf-stale-alert-hint' && /Einspeisung, Speicher, Wallbox und Garten/.test(f.querySelector('#mf-stale-alert-hint')?.textContent || ''));
  t('neuer Zähler (Haushalt): an', box?.checked === true);
  // E26 — der Schalter erst ab „Erfahren“, wie die Schwelle; die Vorgabe nach Rolle gilt auf jeder Stufe (unberührt: nichts geschickt).
  // v3.15.0 (#104, E75 F1) — seitdem eine Einstellung der Anbindung: nach dem Schalter „Technik und Anbindungen“, nicht nach der
  // Stufe (`data-tech`, keine Stufe); die Schwelle bleibt in der Gruppe „Anzeige“ ab Erfahren
  const staleBox = box?.closest('[data-role="stale-alert"]');
  t('Schalter nach „Technik und Anbindungen“, nicht nach der Stufe (seit #104)', !!staleBox && staleBox.hasAttribute('data-tech') && !staleBox.hasAttribute('data-min-level')
    && group?.level === 'advanced', `${staleBox?.getAttribute('data-min-level')} ${staleBox?.hasAttribute('data-tech')}`);
  f.querySelector('[name="role"]').value = 'ev_charger';
  change(f.querySelector('[name="role"]'));
  t('Rolle Wallbox gewählt, Schalter unberührt: aus', box?.checked === false);
  f.querySelector('[name="name"]').value = 'Wallbox';
  let req = await save(f);
  t('gespeichert ohne `stale_alert` (die Vorgabe der neuen Rolle gilt)', req?.method === 'POST' && req.body?.role === 'ev_charger' && !('stale_alert' in (req.body || {})),
    JSON.stringify(req?.body));

  f = await dialog(() => view.querySelector('[data-action="new-meter"]')?.click());
  box = f.querySelector('[name="stale_alert"]');
  f.querySelector('[name="role"]').value = 'ev_charger';
  change(f.querySelector('[name="role"]'));
  box.checked = true; change(box);
  f.querySelector('[name="role"]').value = 'household';
  change(f.querySelector('[name="role"]'));
  t('angefasst: folgt der Rolle nicht mehr', box.checked === true);
  f.querySelector('[name="role"]').value = 'ev_charger';
  change(f.querySelector('[name="role"]'));
  f.querySelector('[name="name"]').value = 'Wallbox täglich';
  req = await save(f);
  t('Wallbox mit Hinweis: `stale_alert: true`', req?.body?.stale_alert === true, JSON.stringify(req?.body));

  f = await dialog(() => view.querySelector('[data-action="new-meter"]')?.click());
  box = f.querySelector('[name="stale_alert"]');
  box.checked = false; change(box); box.checked = true; change(box);
  f.querySelector('[name="name"]').value = 'Haushalt';
  req = await save(f);
  t('Haushalt, an- und wieder ausgeklickt auf die Vorgabe: `null` (zurück zur Vorgabe)', 'stale_alert' in (req?.body || {}) && req.body.stale_alert === null,
    JSON.stringify(req?.body));

  // Bearbeiten: ein eigener Wert am Zähler (Zweitwohnung, aus) steht im Dialog und bleibt beim Rollenwechsel
  EXISTING.stale_alert = false;
  f = await dialog(() => view.querySelector('[data-edit-meter="m_strom_haus"]')?.click());
  box = f?.querySelector('[name="stale_alert"]');
  t('Bearbeiten: eigener Wert „aus“ am Haushalt', box?.checked === false);
  f.querySelector('[name="role"]').value = 'heat_pump';
  change(f.querySelector('[name="role"]'));
  t('Rollenwechsel: der eigene Wert bleibt stehen', box?.checked === false);
  req = await save(f);
  t('gespeichert ohne `stale_alert` (unberührt: der Wert am Zähler bleibt)', req?.method === 'PUT' || req?.method === 'PATCH'
    ? !('stale_alert' in (req.body || {})) && req.body.role === 'heat_pump' : false, `${req?.method} ${JSON.stringify(req?.body)}`);
} catch (e) { t('Dialog mit Schalter', false, e.stack || e.message); }

console.log(`\nstehender-stand: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
