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

console.log(`\nstehender-stand: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
