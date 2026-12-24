// =====================================================================
// v3.14.0 (#69, E11) — „Stehende Stände entfernen“ in der Oberfläche ohne Server:
// die Zeile unter „Zu tun“ (Agenda-Art `reading_catchup`) mit dem Titel des
// Servers, darunter wann der Zähler wieder zählte, dem Knopf und dem Haken;
// erst die Liste der Stände (Tag, Stand), dann das Löschen mit genau diesen
// Kennungen und „Rückgängig“ über den Verlauf; der Hinweis über der Liste der
// Ablesungen; Bereich im Verlauf und der eigene Text beim Zurückholen.
// Ereignis und Antworten sind erfunden (Form wie GET /api/agenda und
// GET …/standing-readings).
//
// Aufruf: node tests/nachholverbrauch.test.mjs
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

const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><div id="app"><main id="view"></main></div><div id="modal-root"></div><div id="toast-stack"></div></body></html>', { url: 'http://127.0.0.1/' });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'KeyboardEvent', 'getComputedStyle', 'sessionStorage', 'localStorage', 'requestAnimationFrame']) {
  try { global[k] = dom.window[k]; }
  catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}
if (!global.requestAnimationFrame) global.requestAnimationFrame = (fn) => setTimeout(fn, 0);

const GAP = {
  changed_on: '2026-09-26', last_standing: '2026-10-03', resumed_on: '2026-10-04', days_unchanged: 7, counter: 22.451,
  resumed_counter: 22.687, dismissed: false,
  // v3.15.0 (#113) — je Stand dazu Notiz und „Stand ist richtig“ (`note`, `is_verified`)
  readings: ['27', '28', '29', '30'].map(d => ({ id: `r_09${d}`, date: `2026-09-${d}`, counter: 22.451, note: 'Home Assistant', is_verified: false }))
    .concat(['01', '02', '03'].map(d => ({ id: `r_10${d}`, date: `2026-10-${d}`, counter: 22.451, note: 'Home Assistant', is_verified: false }))),
};
const OLD = { ...GAP, changed_on: '2026-08-04', last_standing: '2026-08-18', resumed_on: '2026-08-19', dismissed: true,
  readings: [{ id: 'r_0805', date: '2026-08-05', counter: 21.114 }] };
const calls = [];
let gaps = [OLD, GAP];
global.fetch = async (url, opts = {}) => {
  const u = String(url);
  const m = u.match(/public\/locales\/([a-z]+)\.json$/);
  if (m) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
  calls.push({ method: opts.method || 'GET', url: u, body: opts.body ? JSON.parse(opts.body) : null });
  const ok = (data) => new Response(JSON.stringify({ success: true, data }), { status: 200, headers: { 'Content-Type': 'application/json' } });
  if (u.endsWith('/standing-readings')) return ok({ utility: 'wasser', meter_id: 'm_wk', unit: 'm³', threshold: 3, gaps });
  if (u.endsWith('/standing-readings/remove')) return ok({ removed: 7, readings: GAP.readings, activity_id: 'act_0123456789ab', entry: null });
  if (/\/api\/activity\/act_0123456789ab\/undo$/.test(u)) return ok({ id: 'act_0123456789ab', reverted: true });
  return ok([]);
};
const tick = () => new Promise(r => setTimeout(r, 0));
const until = async (cond, n = 50) => { for (let i = 0; i < n && !cond(); i++) await tick(); return cond(); };

const { initI18n } = await import(`${JS}/lib/i18n.js`);
await initI18n('de');
const D = await import(`${JS}/views/dashboard.js`);
const S = await import(`${JS}/lib/standing-readings.js`);

const ev = (extra = {}) => ({
  uid: 'reading_catchup-wasser-m_wk-2026-09-26', kind: 'reading_catchup', date: '2026-10-04',
  title: 'Wasser: Stand aus Home Assistant vom 26.09.2026 bis 03.10.2026 unverändert (Waschküche)', title_key: 'calendar.event.readingCatchUp',
  params: { label: 'Wasser', meter: 'Waschküche', date: '2026-09-26', until: '2026-10-03' }, severity: 'due', due_now: true,
  href: '#/utility/wasser?meter=m_wk', occurrence: 'reading_catchup-wasser-m_wk-2026-09-26@2026-09-26', can_mark_done: true, done: null,
  ref: { utility: 'wasser', meter_id: 'm_wk', changed_on: '2026-09-26', last_standing: '2026-10-03', resumed_on: '2026-10-04',
    days_unchanged: 7, standing: 7, counter: 22.451, unit: 'm³' },
  ...extra,
});

console.log('Zu tun');
const items = D.buildTodo([ev()], []);
const it = items.find(x => x.ev?.kind === 'reading_catchup');
t('eine Zeile mit dem Titel des Servers', it?.text === ev().title, it?.text);
t('darunter, wann er wieder zählte, und was zu tun ist',
  it?.sub === 'Am 04.10.2026 zählte er wieder. Entfernst du die 7 stehenden Stände, verteilt die App den Verbrauch über die ganze Lücke. Stand der Zähler wirklich still, markiere den Hinweis als erledigt.', it?.sub);
t('ein Stand: Einzahl', D.buildTodo([ev({ ref: { ...ev().ref, standing: 1 } })], [])[0]?.sub.includes('Entfernst du den stehenden Stand,'));
t('Sprung zu den Ablesungen des Zählers', it?.href === '#/utility/wasser?meter=m_wk&view=readings', it?.href);
t('der Knopf kennt Zähler und Lücke', JSON.stringify(it?.standing) === JSON.stringify({ utility: 'wasser', meterId: 'm_wk', changedOn: '2026-09-26' }));
t('nicht fällig oder erledigt: keine Zeile', !D.buildTodo([ev({ due_now: false, can_mark_done: false, done: { auto: false } })], [])
  .some(x => x.ev?.kind === 'reading_catchup'));

const box = document.createElement('div');
document.body.appendChild(box);
D.renderTodoBox(box, items, { refresh: async () => {} });
const btn = box.querySelector('[data-standing-remove]');
t('Knopf „Stehende Stände entfernen“ an der Zeile', btn?.textContent.trim() === 'Stehende Stände entfernen', btn?.textContent);
t('und der Haken (echter Stillstand)', !!box.querySelector('[data-todo-done]'));
// Haken und Knopf zugleich: Zeile und Haken oben, der Knopf in einer eigenen Zeile darunter (am Handy sonst zerdrückt)
const li = btn?.closest('li');
const css = readFileSync(resolve(ROOT, 'public', 'css', 'components.css'), 'utf8').replace(/\s+/g, ' ');
t('Knöpfe unter der Zeile, nicht daneben', li?.classList.contains('dash-todo__item--check') && li.classList.contains('dash-todo__item--actions')
  && css.includes('.dash-todo__item--check.dash-todo__item--actions { flex-wrap: wrap; }')
  && css.includes('.dash-todo__item--actions .dash-todo__link { flex-basis: 0; }')
  && css.includes('.dash-todo__item--actions .dash-todo__actions { flex-basis: 100%; }'), li?.className);

console.log('Erst die Liste, dann löschen');
calls.length = 0;
btn.click();
const opened = await until(() => document.querySelector('[data-role="standing-list"]'));
t('Dialog mit der Liste vom Server', opened);
const rows = [...document.querySelectorAll('[data-role="standing-list"] tbody tr')];
t('je Stand Tag und Stand', rows.length === 7 && rows[0].textContent.includes('27.09.2026') && rows[0].textContent.includes('22,5 m³')
  && rows[6].textContent.includes('03.10.2026'), rows.map(r => r.textContent.replace(/\s+/g, ' ').trim()).join(' | '));
t('der Satz darüber nennt Zahl, Tag der Änderung und Sprung', document.querySelector('[data-role="standing-text"]')?.textContent
  === 'Diese 7 Stände aus Home Assistant zeigen denselben Wert wie am 26.09.2026. Die App löscht sie. Danach verteilt sie den Verbrauch bis zum 04.10.2026 über die ganze Lücke. Rückgängig geht im Verlauf.');
// v3.15.0 (#113) — die Liste zeigt, was entfernt wird: zu jedem Stand Notiz und „Geprüft“; darunter, was stehen bleibt
const head = [...document.querySelectorAll('[data-role="standing-list"] thead th')].map(th => th.textContent.trim());
t('Spalten Datum, Zählerstand, Notiz, Geprüft', JSON.stringify(head) === JSON.stringify(['Datum', 'Zählerstand', 'Notiz', 'Geprüft']), head.join(' | '));
t('je Stand die Notiz und „Nein“', rows.every(r => r.querySelector('[data-role="standing-note"]')?.textContent === 'Home Assistant'
  && r.querySelector('[data-role="standing-verified"]')?.textContent === 'Nein'));
t('unter der Liste: Bearbeitetes löscht die App nicht', document.querySelector('[data-role="standing-kept"]')?.textContent
  === 'Stände, die du bearbeitet oder mit „Stand ist richtig“ bestätigt hast, löscht die App nicht.');
t('vor der Bestätigung nichts gelöscht', !calls.some(c => c.method === 'POST'));
document.querySelector('.modal [data-act="ok"]')?.click();
await until(() => calls.some(c => c.method === 'POST'));
const post = calls.find(c => c.method === 'POST');
t('POST …/standing-readings/remove mit Lücke und genau diesen Kennungen', post?.url.endsWith('/api/utility/wasser/meters/m_wk/standing-readings/remove')
  && post.body?.changed_on === '2026-09-26' && JSON.stringify(post.body?.ids) === JSON.stringify(GAP.readings.map(r => r.id)), JSON.stringify(post?.body));
await until(() => document.querySelector('.toast__action'));
const toastEl = [...document.querySelectorAll('.toast')].pop();
t('Hinweis mit Rückgängig', toastEl?.textContent.includes('7 stehende Stände entfernt') && !!toastEl.querySelector('.toast__action'), toastEl?.textContent.trim());
toastEl.querySelector('.toast__action').click();
await until(() => calls.some(c => c.url.endsWith('/api/activity/act_0123456789ab/undo')));
t('Rückgängig über den Eintrag im Verlauf', calls.some(c => c.method === 'POST' && c.url.endsWith('/api/activity/act_0123456789ab/undo')));

console.log('Abbrechen löscht nichts');
calls.length = 0;
const box2 = document.createElement('div');
document.body.appendChild(box2);
D.renderTodoBox(box2, D.buildTodo([ev()], []), { refresh: async () => {} });
box2.querySelector('[data-standing-remove]').click();
await until(() => document.querySelector('.modal [data-act="cancel"]'));
document.querySelector('.modal [data-act="cancel"]').click();
await tick(); await tick();
t('ohne Bestätigung kein POST', !calls.some(c => c.method === 'POST'));

console.log('Notiz und Geprüft in der Liste (#113)');
const lone = document.createElement('div');
lone.innerHTML = S.standingListHtml({ readings: [
  { id: 'r_x', date: '2026-09-27', counter: 1, note: '<img src=x onerror=alert(1)>', is_verified: true },
  { id: 'r_y', date: '2026-09-28', counter: 1 },
] }, 'm³');
const cells = (role) => [...lone.querySelectorAll(`[data-role="${role}"]`)].map(td => td.textContent);
t('Notiz als Text, nicht als HTML', !lone.querySelector('img') && cells('standing-note')[0] === '<img src=x onerror=alert(1)>');
t('„Ja“ nur bei is_verified true, ohne Felder leer und „Nein“', JSON.stringify(cells('standing-verified')) === JSON.stringify(['Ja', 'Nein'])
  && cells('standing-note')[1] === '', JSON.stringify([cells('standing-note'), cells('standing-verified')]));

console.log('Bei den Ablesungen');
const html = S.standingNoteHtml({ gaps });
const host = document.createElement('div');
host.innerHTML = html;
t('nur offene Lücken (abgehakte nicht)', host.querySelectorAll('[data-standing-remove]').length === 1
  && host.querySelector('[data-standing-remove]').dataset.standingRemove === '2026-09-26');
t('Satz mit Tagen und Zahl', host.textContent.includes('Vom 26.09.2026 bis 03.10.2026 derselbe Stand aus Home Assistant, am 04.10.2026 zählte der Zähler wieder (7 stehende Stände).'),
  host.textContent.replace(/\s+/g, ' ').trim());
t('ohne offene Lücke kein Hinweis', S.standingNoteHtml({ gaps: [OLD] }) === '' && S.standingNoteHtml({ gaps: [] }) === '');
const many = Array.from({ length: S.NOTE_MAX + 2 }, (_, i) => ({ ...GAP, changed_on: `2026-0${(i % 9) + 1}-1${i}` }));
const hostMany = document.createElement('div');
hostMany.innerHTML = S.standingNoteHtml({ gaps: many });
const shownGaps = [...hostMany.querySelectorAll('li')].map(li => li.dataset.gap);
t(`höchstens ${S.NOTE_MAX} einzeln, die neuesten, der Rest als Zahl`, shownGaps.length === S.NOTE_MAX
  && shownGaps.join() === [...many].map(g => g.changed_on).sort().reverse().slice(0, S.NOTE_MAX).join()
  && hostMany.querySelector('[data-role="standing-more"]')?.textContent === 'Dazu 2 ältere Lücken.', shownGaps.join());
const slot = document.createElement('div');
document.body.appendChild(slot);
await S.fillStandingSlot(slot, { utility: 'wasser', meterId: 'm_wk' });
t('der Platz über der Liste füllt sich vom Server', !!slot.querySelector('[data-role="standing-note"] [data-standing-remove]'));

console.log('Verlauf');
const A = await import(`${JS}/lib/activity.js`);
t('Bereich „Ablesungen“', A.AREAS.reading_catchup === 'readings');
const de = JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', 'de.json'), 'utf8'));
t('Titel im Verlauf aus dem Katalog', A.entryTitle({ title_key: 'activity.standingRemoved', params: { label: 'Wasser', meter: 'Waschküche', from: '2026-09-27', to: '2026-10-03' } })
  === 'Wasser: stehende Stände vom 27.09.2026 bis 03.10.2026 entfernt (Waschküche)');
t('eigener Text beim Zurückholen (nicht der Text der KI)', de.activity.undoStanding.title === 'Stehende Stände zurückholen?'
  && !de.activity.undoStanding.text.includes('KI'));
const V = await import(`${JS}/views/activity.js`);
gaps = [GAP];
global.fetch = async (url, opts = {}) => {
  const u = String(url);
  const m = u.match(/public\/locales\/([a-z]+)\.json$/);
  if (m) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
  const entry = { id: 'act_0123456789ab', action: 'updated', subject: { kind: 'reading_catchup', uid: 'x', occurrence: 'x@y' },
    title_key: 'activity.standingRemoved', params: { label: 'Wasser', meter: 'Waschküche', from: '2026-09-27', to: '2026-10-03' },
    done_on: '2026-10-05', recorded_at: '2026-10-05T10:00:00+02:00', by: null, note: '', revert: { type: 'records', changes: [] } };
  return new Response(JSON.stringify({ success: true, data: u.includes('/api/activity') ? [entry] : [] }), { status: 200, headers: { 'Content-Type': 'application/json' } });
};
const view = document.getElementById('view');
await V.render(view, [], {});
const undoBtn = view.querySelector('[data-undo="act_0123456789ab"]');
t('Rückgängig am Eintrag', !!undoBtn);
undoBtn?.click();
await until(() => document.querySelector('.modal'));
const modalText = [...document.querySelectorAll('.modal')].pop()?.textContent || '';
t('Rückfrage mit dem Text zum Zurückholen', modalText.includes('Stehende Stände zurückholen?') && modalText.includes('Die App legt die entfernten Stände wieder an.')
  && !modalText.includes('Übernahme der KI'), modalText.replace(/\s+/g, ' ').trim().slice(0, 200));

console.log(`\nnachholverbrauch: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
