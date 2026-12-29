// =====================================================================
// v3.15.1 — Belege und Dokumente in der Oberfläche ohne Server: „Sicherung speichern“ nennt einen beschädigten Beleg
// (#142); der Dialog „Dokument“ mit der Tastatur (#156): Der Fokus bleibt nach jeder Aktion, wo er war, abgelegt wird
// erst mit dem Knopf, und nach dem Schließen steht er in der Zeile, aus der der Dialog kam. Die Antworten des Servers
// sind erfunden (Form wie die API-Referenz).
//
// Aufruf: node tests/dokumente.test.mjs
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

const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><div id="app"><main id="view" tabindex="-1"></main></div><div id="modal-root"></div><div id="toast-stack"></div></body></html>', { url: 'http://127.0.0.1/', pretendToBeVisual: true });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'KeyboardEvent', 'MutationObserver', 'getComputedStyle', 'sessionStorage', 'localStorage']) {
  try { global[k] = dom.window[k]; }
  catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}
// JSDOM kennt kein Layout: Was nicht verborgen ist, hat eine Box (sonst findet der Dialog kein erreichbares Element)
dom.window.HTMLElement.prototype.getClientRects = function rects() { return this.closest('[hidden]') ? [] : [{}]; };

const calls = [];
/** @type {(method: string, path: string, body: any) => any} Antwort (`data`) oder undefined für 404 */
let answer = () => undefined;
global.fetch = async (url, init = {}) => {
  const u = String(url);
  const m = u.match(/public\/locales\/([a-z]+)\.json$/);
  if (m) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
  const method = (init.method || 'GET').toUpperCase();
  const path = decodeURIComponent(u.replace(/^https?:\/\/[^/]+/, '').replace(/^.*?(\/api\/)/, '$1'));
  const body = init.body ? JSON.parse(init.body) : null;
  calls.push(`${method} ${path}`);
  const data = answer(method, path, body);
  return new Response(JSON.stringify(data === undefined ? { success: false, error: 'nicht da', code: 'errors.http.notFound' } : { success: true, data }),
    { status: data === undefined ? 404 : 200, headers: { 'Content-Type': 'application/json' } });
};
const tick = (ms = 0) => new Promise(r => setTimeout(r, ms));
const { initI18n } = await import(`${JS}/lib/i18n.js`);
await initI18n('de');
const toasts = () => [...document.querySelectorAll('#toast-stack .toast__msg')].map(x => x.textContent);

// ── „Sicherung speichern“ mit einem beschädigten Beleg (#142) ──
console.log('Sicherung speichern');
{
  const SD = await import(`${JS}/views/settings-data.js`);
  const page = document.querySelector('#view');
  const save = async (extra) => {
    document.querySelector('#toast-stack').innerHTML = '';
    page.innerHTML = '<button id="btn-snapshot">Sicherung speichern</button><div id="snap-list"></div>';
    answer = (method, path) => (method === 'POST' && path === '/api/backup/snapshot' ? { file: 'backup_2026-12-29_120000.json', ...extra } : path === '/api/backup/snapshots' ? [] : undefined);
    SD.wireDataPage(page, [], () => {});
    page.querySelector('#btn-snapshot').click();
    await tick(20);
    return toasts();
  };
  let badges = 0;
  window.addEventListener('et:badges-refresh', () => { badges++; });
  t('ohne Schaden eine Meldung wie bisher', (await save({})).join('|') === 'Sicherung gespeichert: backup_2026-12-29_120000.json' && badges === 0, toasts().join('|'));
  const said = await save({ attachments_damaged: [{ id: 'att_0123456789abcdef', name: 'Vertrag <Haus>.pdf' }] });
  t('mit Schaden: gespeichert, und welcher Beleg fehlt', said.length === 2
    && said[1] === 'Der Beleg „Vertrag <Haus>.pdf“ ist beschädigt und fehlt in neuen Sicherungen. Bitte neu hochladen oder löschen.', said.join('|'));
  t('… die Zahl an „Zu tun“ zieht nach', badges === 1);
}

// ── Dialog „Dokument“ (#156) ──
console.log('Dialog „Dokument“');
{
  const V = await import(`${JS}/views/documents.js`);
  const target = (type, id, utility, more) => ({ type, id, utility, keeps_file: false, ...more });
  const targets = [
    target('contract', 'c_gas', 'gas', { provider: 'Musterwerke', start: '2023-01-01', end: '2023-12-31' }),
    target('contract', 'c_strom', 'strom', { provider: 'Nordlicht', start: '2024-01-01' }),
    target('meter', 'm_gas', 'gas', { name: 'Gasuhr' }),
    target('bill', 'b1', 'gas', { period_from: '2023-01-01', period_to: '2023-12-31' }),
  ];
  const server = { docs: [] };
  const reset = () => {
    server.docs = [1, 2, 3, 4].map(n => ({ id: `att_${n}`, attachment_id: `att_${n}`, inbox_id: `inb_${n}`, title: `Brief ${n}`, label: null, file_name: `brief-${n}.pdf`, type: 'invoice', photo: false,
      mime: 'application/pdf', size: 1000, added: '2026-12-01', date: '2026-12-01', provider: null, utilities: ['gas'], status: 'filed', links: [], unlinked_reason: null }));
    server.docs[2].links = [targets[0], targets[3]];
  };
  answer = (method, path, body) => {
    if (method === 'GET' && path === '/api/documents') return structuredClone({ documents: server.docs, targets });
    if (path === '/api/utilities' || path === '/api/settings') return path === '/api/settings' ? { active_utilities: ['gas', 'strom'] } : [{ key: 'gas', label: 'Gas' }, { key: 'strom', label: 'Strom' }];
    const m = path.match(/^\/api\/documents\/(att_\d)(?:\/links\/(\w+)\/(\w+)\/(\w+))?$/);
    const d = m && server.docs.find(x => x.id === m[1]);
    if (!d) return method === 'DELETE' ? {} : undefined;
    if (method === 'PATCH') { d.label = body.label || null; d.title = body.label || `Brief ${d.id.slice(-1)}`; }
    if (method === 'POST') d.links = [...d.links, targets.find(x => x.type === m[2] && x.id === m[4])];
    if (method === 'DELETE') d.links = d.links.filter(l => !(l.type === m[2] && l.id === m[4]));
    return structuredClone(d);
  };
  const page = document.querySelector('#view');
  const writes = () => calls.filter(c => !c.startsWith('GET '));
  const dialog = () => document.querySelector('#modal-root .modal');
  const at = () => { const a = document.activeElement; return a === document.body ? 'BODY' : a.id || a.dataset.unlink !== undefined && `unlink:${a.dataset.unlink}` || a.dataset.act || a.dataset.role || a.className; };
  const rowOf = (el) => el?.closest('[data-doc]')?.dataset.doc;
  /** Dialog der n-ten Zeile, geöffnet mit der Tastatur (Fokus auf „Einzelheiten“, Enter) */
  const open = async (n) => {
    document.querySelector('#modal-root').innerHTML = '';
    reset();
    await V.render(page, [], { query: new URLSearchParams() });
    calls.length = 0;
    const btn = page.querySelectorAll('[data-act="doc-details"]')[n - 1];
    btn.focus();
    btn.click();
    await tick();
    return dialog();
  };
  const press = async (el) => { el.focus(); el.click(); await tick(20); };
  const escape = async () => { document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true })); await tick(20); };

  let m = await open(3);
  t('Vorbedingung: der Dialog der dritten Zeile', m.querySelector('.modal__title').textContent === 'Brief 3' && m.querySelectorAll('[data-unlink]').length === 2);
  m.querySelector('#doc-label').value = 'Abrechnung Keller';
  await press(m.querySelector('[data-act="rename"]'));
  t('„Speichern“: der Fokus bleibt auf dem Knopf', at() === 'rename' && dialog().contains(document.activeElement), at());
  t('… und der Titel des Dialogs zeigt den neuen Namen', m.querySelector('.modal__title').textContent === 'Abrechnung Keller', m.querySelector('.modal__title').textContent);
  await press(m.querySelector('[data-unlink="0"]'));
  t('„Lösen“: der Fokus steht auf dem Knopf, der nachrückt', at() === 'unlink:0' && m.querySelectorAll('[data-unlink]').length === 1, at());
  await press(m.querySelector('[data-unlink="0"]'));
  t('die letzte Stelle gelöst: der Fokus steht an der Überschrift „Hängt an“', at() === 'doc-places' && document.activeElement.textContent === 'Hängt an', at());
  await escape();
  t('Escape: „Einzelheiten“ der dritten Zeile, nicht der ersten', !dialog() && rowOf(document.activeElement) === 'att_3', rowOf(document.activeElement) || at());
  t('… die Zeile zeigt den neuen Namen', document.activeElement.closest('[data-doc]').querySelector('.documents__title').textContent === 'Abrechnung Keller');

  m = await open(2);
  let sel = m.querySelector('#doc-target'), file = m.querySelector('[data-act="link"]');
  t('neben der Auswahl ein Knopf „Ablegen“, aus, solange nichts gewählt ist', file?.textContent.trim() === 'Ablegen' && file.disabled);
  // ein getippter Buchstabe stellt eine geschlossene Auswahl um: `change`, ohne dass jemand abgelegt hat
  sel.focus();
  for (const v of ['contract|gas|c_gas', 'contract|strom|c_strom']) { sel.value = v; sel.dispatchEvent(new Event('change', { bubbles: true })); await tick(20); }
  t('eine Wahl allein legt nichts ab', writes().length === 0 && m.querySelectorAll('[data-unlink]').length === 0, writes().join());
  t('… der Fokus bleibt in der Auswahl, der Knopf ist an', at() === 'doc-target' && !m.querySelector('[data-act="link"]').disabled, at());
  if (file) await press(m.querySelector('[data-act="link"]'));
  t('„Ablegen“: genau eine Anfrage, an der zuletzt gewählten Stelle', writes().join() === 'POST /api/documents/att_2/links/contract/strom/c_strom', writes().join());
  t('… danach steht der Fokus wieder in der Auswahl, sie ist leer und der Knopf aus', at() === 'doc-target' && m.querySelector('#doc-target').value === '' && m.querySelector('[data-act="link"]')?.disabled === true, at());
  sel = m.querySelector('#doc-target');
  sel.value = 'contract|gas|c_gas'; sel.dispatchEvent(new Event('change', { bubbles: true }));
  sel.value = ''; sel.dispatchEvent(new Event('change', { bubbles: true }));
  t('zurück auf „wählen“: der Knopf ist wieder aus', m.querySelector('[data-act="link"]')?.disabled === true);
  await escape();
  t('Escape: die zweite Zeile', rowOf(document.activeElement) === 'att_2', rowOf(document.activeElement) || at());

  // Fehler des Servers: nichts wird neu gezeichnet, Wahl und Fokus bleiben
  m = await open(1);
  sel = m.querySelector('#doc-target');
  sel.value = 'meter|gas|m_gas'; sel.dispatchEvent(new Event('change', { bubbles: true }));
  const ok = answer;
  answer = () => undefined;
  if (m.querySelector('[data-act="link"]')) await press(m.querySelector('[data-act="link"]'));
  t('scheitert das Ablegen, bleiben Wahl und Fokus', m.querySelector('#doc-target').value === 'meter|gas|m_gas' && at() === 'link', at());
  answer = ok;

  // zwei schnelle Klicks sind eine Aktion
  calls.length = 0;
  const link = m.querySelector('[data-act="link"]');
  if (link) { link.click(); link.click(); await tick(20); }
  t('zweimal schnell „Ablegen“: eine Anfrage', writes().length === 1, writes().join());
  await escape();

  // gelöscht: die Zeile gibt es nicht mehr, der Fokus steht auf der, die nachrückt
  m = await open(2);
  await press(m.querySelector('[data-act="delete"]'));
  if (document.querySelector('#modal-root [data-act="ok"]')) await press(document.querySelector('#modal-root [data-act="ok"]'));
  await tick(30);
  t('nach dem Löschen: die nachrückende Zeile', !dialog() && page.querySelectorAll('[data-doc]').length === 3 && rowOf(document.activeElement) === 'att_3', `${page.querySelectorAll('[data-doc]').length} ${rowOf(document.activeElement) || at()}`);
}

console.log(`\ndokumente: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
