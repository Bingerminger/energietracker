// =====================================================================
// v3.14.0 (Paket C6) — Grenzen mit Home Assistant, ohne Server:
//   - Posteingang: Hinweis, wenn der überwachte Ordner da ist, die App darin
//     aber nicht schreiben darf (`folder.present && !folder.writable`).
//     Entschieden wird am Feld, nie am Text.
//   - Benachrichtigungen (E13): Knopf „Neue Adresse übernehmen“ am Ergebnis einer
//     Umleitung. Nur mit `location`, übernimmt genau das Ziel (Schema, Host,
//     Port) über denselben Weg wie das Eintragen der Adresse und startet den
//     Test einmal neu. Vor dem Klick geht keine Anfrage hinaus.
//
// Aufruf: node tests/ha-grenzen.test.mjs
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

const dom = new JSDOM('<!DOCTYPE html><html><body></body></html>', { url: 'http://127.0.0.1/' });
for (const k of ['window', 'document', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'localStorage', 'sessionStorage']) {
  try { global[k] = dom.window[k]; }
  catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}

// Anfragen an die API zeichnet der Test auf; Antworten je Weg aus `answers`
const sent = [];
const answers = new Map();
global.fetch = async (url, init = {}) => {
  const u = String(url);
  const m = u.match(/public\/locales\/([a-z]+)\.json$/);
  if (m) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
  const method = (init.method || 'GET').toUpperCase();
  const path = u.replace(/^.*?(\/api\/)/, '$1');
  sent.push({ method, path, body: init.body ? JSON.parse(init.body) : null });
  const a = answers.get(`${method} ${path}`);
  return new Response(JSON.stringify({ success: true, data: typeof a === 'function' ? a(init) : (a ?? {}) }), { status: 200, headers: { 'Content-Type': 'application/json' } });
};
const tick = (ms = 40) => new Promise(r => setTimeout(r, ms));

const I = await import(`${JS}/lib/i18n.js`);
await I.initI18n('de');
const L = await import(`${JS}/lib/levels.js`);
const frag = (html) => { const d = document.createElement('div'); d.innerHTML = html; return d; };

// ── Posteingang: Ordner ohne Schreibrecht ───────────────────────────────────
console.log('Posteingang: Ordner ohne Schreibrecht');
const V = await import(`${JS}/views/inbox.js`);
const share = '/share/energietracker/posteingang';
{
  const box = frag(V.folderHintHtml({ dir: share, present: true, pending: 1, writable: false }));
  const hint = box.querySelector('[data-role="folder-readonly"]');
  t('da und nicht beschreibbar: Hinweis als Infobox „Achtung“', !!hint && hint.classList.contains('infobox--achtung'));
  t('… nennt den Ordner, dass nichts eingelesen wird, und den Weg zur Lösung', (hint?.textContent || '').includes(`„${share}“`)
    && /liest deshalb keine Dateien aus diesem Ordner ein, bis sie dort schreiben darf/.test(hint?.textContent || '')
    && /„übernommen“ und „fehler“/.test(hint?.textContent || ''), hint?.textContent.replace(/\s+/g, ' ').trim());
  const link = hint?.querySelector('a');
  t('… Link in die Anleitung, Abschnitt Schreibrecht', !!link && /anleitungen\/posteingang\.md\?h=inbox-folder-rights$/.test(link.getAttribute('href') || ''), link?.getAttribute('href'));
  for (const [what, folder] of [['beschreibbar', { dir: 'posteingang', present: true, pending: 0, writable: true }],
    ['ohne Ordner', { dir: 'posteingang', present: false, pending: 0, writable: false }],
    ['älterer Server ohne Feld', { dir: 'posteingang', present: true, pending: 0 }],
    ['ohne Angabe', null]]) {
    t(`kein Hinweis: ${what}`, V.folderHintHtml(folder) === '');
  }
  // Der Text entscheidet nichts: ein anderer Wortlaut im Katalog ändert, was erscheint, nicht ob
  const de = JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', 'de.json'), 'utf8'));
  t('Katalog: Text nennt {dir}', de.inbox.folderReadOnly.text.includes('{dir}'));
}
{
  // in der Liste unter dem Hinweis auf die anderen Wege, gerendert wie die Seite
  L.setSession({ mode: 'off' });
  answers.set('POST /api/inbox/folder', { dir: share, imported: [], duplicates: [], failed: [], skipped: [], waiting: 0, more: false });
  const page = (writable) => () => ({ entries: [], queue: { counts: {}, queued: 0, next: null }, provider: null,
    folder: { dir: share, present: true, pending: 1, writable } });
  for (const writable of [false, true]) {
    answers.set('GET /api/inbox', page(writable));
    const c = document.createElement('div');
    document.body.appendChild(c);
    await V.render(c, [], { query: new URLSearchParams() });
    await tick();
    const hint = c.querySelector('[data-role="folder-readonly"]');
    const channels = c.querySelector('#inbox-channels');
    t(`Seite Posteingang, writable ${writable}: Hinweis ${writable ? 'fehlt' : 'da, nach den anderen Wegen'}`,
      writable ? !hint : !!hint && !!channels && channels.nextElementSibling === hint, c.textContent.replace(/\s+/g, ' ').slice(0, 160));
    c.remove();
  }
  L.setSession(null);
  answers.clear();
}

// ── Benachrichtigungen: Knopf „Neue Adresse übernehmen“ (E13) ───────────────
console.log('Benachrichtigungen: neue Adresse übernehmen');
const H = await import(`${JS}/components/ha-notify.js`);
const to = 'http://homeassistant.local';
const base = (over = {}) => ({ enabled: true, target: 'webhook', url: 'http://homeassistant.local:8123', service: 'persistent_notification.create',
  events: ['reminder'], hour: 8, has_webhook: true, has_token: false, supervisor_available: false, complete: true, ready: true,
  last: { at: '2026-03-10T09:30:00+01:00', ok: false, status: 307, error: 'redirect', category: 'test', location: to }, ...over });
const card = (s, admin = true) => {
  const c = document.createElement('div');
  c.innerHTML = H.renderHaNotifyCard(s, admin);
  document.body.appendChild(c);
  return c;
};
{
  const c = card(base());
  const btn = c.querySelector('[data-role="han-take-location"]');
  t('mit location: Knopf „Neue Adresse übernehmen“', btn?.textContent.trim() === 'Neue Adresse übernehmen', btn?.textContent);
  t('… am Ergebnis, direkt unter „Letzter Versuch“', c.querySelector('[data-role="han-last"]')?.nextElementSibling?.contains(btn) === true);
  t('… der Text der Umleitung bleibt (nennt die Adresse, „Trag diese Adresse ein.“)',
    (c.querySelector('[data-role="han-last"]')?.textContent || '').includes(`Home Assistant leitet auf ${to} um. Trag diese Adresse ein.`));
  c.remove();
}
for (const [what, s, admin] of [
  ['ohne location (Ziel nicht eintragbar)', base({ last: { ...base().last, location: undefined } }), true],
  ['anderer Fehler', base({ last: { ...base().last, error: 'http' } }), true],
  ['Test geglückt', base({ last: { at: '2026-03-10T09:30:00+01:00', ok: true, status: 200, error: null } }), true],
  ['noch kein Versuch', base({ last: null }), true],
  ['Ziel Supervisor (keine eigene Adresse)', base({ target: 'supervisor', supervisor_available: true }), true],
  ['Adresse gilt schon', base({ url: to }), true],
  ['Mitglied (ändern dürfen nur Verwalter)', base(), false],
]) {
  const c = card(s, admin);
  t(`kein Knopf: ${what}`, !c.querySelector('[data-role="han-take-location"]') && H.takeLocation(s, admin) === '');
  c.remove();
}
t('Adresse und Token: Knopf auch dort', H.takeLocation(base({ target: 'token' })) === to);
{
  // Klick: genau das Ziel über PATCH wie beim Eintragen, danach einmal der Test; vorher keine Anfrage
  const s = base();
  const c = card(s);
  let rerenders = 0;
  sent.length = 0;
  answers.set('PATCH /api/homeassistant/notify', (init) => ({ ...base(), url: JSON.parse(init.body).url }));
  answers.set('POST /api/homeassistant/notify/test', { ok: true, status: 200, error: null, target: 'webhook' });
  H.wireHaNotifyCard(c, s, true, () => { rerenders++; });
  await tick();
  t('vor dem Klick keine Anfrage (die App folgt der Umleitung nie selbst)', sent.length === 0, JSON.stringify(sent));
  c.querySelector('[data-role="han-take-location"]')?.click();
  await tick(80);
  t('Klick: PATCH /api/homeassistant/notify mit genau { url: Ziel }', sent[0]?.method === 'PATCH' && sent[0]?.path === '/api/homeassistant/notify'
    && JSON.stringify(sent[0]?.body) === JSON.stringify({ url: to }), JSON.stringify(sent[0]));
  t('… danach einmal der Test, sonst nichts', sent.length === 2 && sent[1].method === 'POST' && sent[1].path === '/api/homeassistant/notify/test', JSON.stringify(sent.map(x => `${x.method} ${x.path}`)));
  t('… die Karte zeigt das Ergebnis neu', rerenders === 1 && s.url === to, `${rerenders}, ${s.url}`);
  c.remove();
  answers.clear();
}
{
  // „Testnachricht senden“ bleibt: erst die ganze Karte speichern, dann der Test
  const s = base();
  const c = card(s);
  sent.length = 0;
  answers.set('PATCH /api/homeassistant/notify', () => base());
  answers.set('POST /api/homeassistant/notify/test', { ok: false, status: 307, error: 'redirect', location: to, target: 'webhook' });
  H.wireHaNotifyCard(c, s, true, () => {});
  c.querySelector('#han-test')?.click();
  await tick(80);
  t('„Testnachricht senden“: Karte speichern, dann Test (wie bisher)', sent.length === 2 && sent[0].method === 'PATCH' && 'events' in (sent[0].body || {})
    && sent[0].body.url === 'http://homeassistant.local:8123' && sent[1].path === '/api/homeassistant/notify/test', JSON.stringify(sent.map(x => [x.method, x.path])));
  c.remove();
  answers.clear();
}

console.log(`\n${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
