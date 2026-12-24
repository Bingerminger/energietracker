// =====================================================================
// v3.14.0 — Hilfe im neuen Stil: Bausteine (lib/blocks.js), Suche über das Handbuch (lib/docs-search.js) und die
// Ansichten der Hilfe (views/help.js, help-doc.js, help-map.js, help-setups.js).
//
//   node tests/help-blocks.test.mjs
//
// Teil A ohne DOM: Abschnitte und Fundstellen einer gerenderten Seite, Adresse einer Fundstelle.
// Teil B mit JSDOM: Kachel, Legende, Abschnitt (zugeklappt, Knopf, aria-expanded), Teilen an den Überschriften mit der
//   Regel für kurze Seiten, Sprung öffnet, Suche (markiert, öffnet, klappt den Rest zu, filtert, stellt wieder her),
//   „Alle auf-/zuklappen“, Druck, Fund des Browsers (beforematch).
// Teil C die Ansichten gegen erfundene Antworten des Servers; das Handbuch kommt aus den echten Dateien unter docs/.
// Layout, Tastatur und Druck im echten Browser: tests/help-layout.test.mjs.
// =====================================================================
import { createRequire } from 'node:module';
import { existsSync, readFileSync } from 'node:fs';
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

const dom = new JSDOM(`<!DOCTYPE html><html><head></head><body data-app-version="9.8.7">
  <div id="app"><main id="view"></main></div><div id="modal-root"></div><div id="toast-stack"></div></body></html>`, { url: 'http://127.0.0.1/', pretendToBeVisual: true });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'getComputedStyle', 'sessionStorage', 'localStorage', 'MutationObserver', 'KeyboardEvent', 'MouseEvent']) {
  try { global[k] = dom.window[k]; } catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}
dom.window.matchMedia = () => ({ matches: true, addEventListener() {}, removeEventListener() {} });   // breit: bis v3.13 stand das Inhaltsverzeichnis dann offen
const scrolled = [];
dom.window.HTMLElement.prototype.scrollIntoView = function () { scrolled.push(this); };

// ── erfundener Server: Kataloge und Handbuch aus den Dateien, ein Haus mit Strom ohne Werte ──
const calls = [];
const server = { docsFail: false, level: 'expert' };
const json = (data, status = 200) => new Response(JSON.stringify(status < 400 ? { success: true, data } : { success: false, error: data }), { status, headers: { 'Content-Type': 'application/json' } });
const docFile = (key) => (key.startsWith('root/') ? join(ROOT, key.slice(5)) : join(ROOT, 'docs', key));
global.fetch = dom.window.fetch = async (url, opts = {}) => {
  const u = String(url);
  const lm = u.match(/public\/locales\/([a-z]+)\.json$/);
  if (lm) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${lm[1]}.json`), 'utf8'), { status: 200 });
  if (/languages\.json$/.test(u)) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', 'languages.json'), 'utf8'), { status: 200 });
  calls.push({ method: (opts.method || 'GET').toUpperCase(), url: u });
  const dm = u.match(/\/api\/docs\?path=([^&]+)/);
  if (dm) {
    const key = decodeURIComponent(dm[1]);
    if (server.docsFail || key.includes('..') || !existsSync(docFile(key))) return json('nicht gefunden', 404);
    const en = key.startsWith('en/');
    const mirror = key.startsWith('root/') ? null : (en ? key.slice(3) : `en/${key}`);
    return json({ path: key, lang: key.startsWith('root/') ? '' : (en ? 'en' : 'de'), mirror: mirror && existsSync(docFile(mirror)) ? mirror : null,
      root_files: ['CHANGELOG.md', 'LICENSE'], markdown: readFileSync(docFile(key), 'utf8') });
  }
  if (u.includes('/api/utilities')) return json([{ key: 'strom', label: 'Strom', reading_kind: 'cumulative', has_contracts: true, accounting_kind: 'consumption', has_advance_payment_contracts: true }]);
  if (/\/api\/settings$/.test(u)) return json({ language: 'de', active_utilities: ['strom'], country: 'DE', latitude: 51, longitude: 10, ui_level: server.level, demo_household: null,
    restore_followup: null, household_state: { state: 'setup' } });
  if (u.includes('/api/countries')) return json([{ code: 'DE', latitude: 51, longitude: 10, languages: ['de'] }]);
  if (u.includes('/api/meters-overview')) return json({ utilities: [{ utility: 'strom', meters: [{ id: 's1' }] }] });
  if (u.includes('/api/readings-overview')) return json({ rows: [{ meter_id: 's1', reading_count: 1 }] });
  if (/\/api\/session$/.test(u)) return json({});
  return json([]);
};
const tick = async (n = 40) => { for (let i = 0; i < n; i++) await new Promise(r => setTimeout(r, 0)); };
const wait = (ms) => new Promise(r => setTimeout(r, ms));
const text = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
const { initI18n, t: tr, tp } = await import(JS('lib/i18n.js'));
await initI18n('de');
const B = await import(JS('lib/blocks.js'));
const DS = await import(JS('lib/docs-search.js'));
const MD = await import(JS('lib/markdown.js'));
const view = document.getElementById('view');
const open = (fold) => B.isOpen(fold);
const stateOf = (fold) => {
  const btn = fold.querySelector('.fold__btn');
  const body = document.getElementById(btn.getAttribute('aria-controls'));
  return { open: fold.classList.contains('fold--open'), aria: btn.getAttribute('aria-expanded'), hidden: body.hasAttribute('hidden'), inDom: body.isConnected && body.parentElement === fold };
};
const closed = (fold) => { const s = stateOf(fold); return !s.open && s.aria === 'false' && s.hidden && s.inDom; };
const opened = (fold) => { const s = stateOf(fold); return s.open && s.aria === 'true' && !s.hidden; };
const type = (input, value) => { input.value = value; input.dispatchEvent(new dom.window.Event('input', { bubbles: true })); };

// ── Teil A: Suche über das Handbuch, ohne DOM ────────────────────────
console.log('Teil A — Abschnitte und Fundstellen');
{
  const md = '# Kalender\n\nVorweg ein Satz.\n\n## Abo einrichten\n\nDer **Kalender** zeigt Fristen & Termine.\n\n### Im Handy\n\nAdresse kopieren.\n\n## Abo einrichten\n\nNoch einmal, anders.\n';
  const doc = MD.renderMarkdown(md);
  const secs = DS.sectionsOf(doc.html);
  t('Abschnitte: Text vor der ersten Überschrift, dann je Überschrift jeder Ebene', secs.map(s => `${s.level}:${s.title}`).join('|') === '0:|1:Kalender|2:Abo einrichten|3:Im Handy|2:Abo einrichten',
    secs.map(s => `${s.level}:${s.title}`).join('|'));
  t('… Sprungmarken wie der Renderer (ohne Präfix, Wiederholung mit -1)', secs.map(s => s.anchor).join('|') === `|${doc.ids.join('|')}` && doc.ids.includes('abo-einrichten-1'), secs.map(s => s.anchor).join('|'));
  t('… Text ohne Auszeichnung, Zeichen wie & zurückgewandelt', secs[2].text === 'Der Kalender zeigt Fristen & Termine.', secs[2].text);
  const pages = [{ path: 'anleitungen/kalender.md', title: 'Kalender', sections: secs }, { path: 'einstieg/faq.md', title: 'Häufige Fragen', sections: DS.sectionsOf(MD.renderMarkdown('# Häufige Fragen\n\n## Abo\n\nWo steht der kalender?\n').html) }];
  const res = DS.searchHandbook(pages, ' KALENDER ');
  t('Fundstellen: Groß und klein gleich, je Abschnitt eine, Überschriften zuerst (Seitentitel, dann Abschnitt, dann Text)',
    res.total === 3 && res.hits.map(h => `${h.path}#${h.anchor}`).join(' ') === 'anleitungen/kalender.md# anleitungen/kalender.md#abo-einrichten einstieg/faq.md#abo', JSON.stringify(res.hits.map(h => `${h.path}#${h.anchor}`)));
  // die Seite mit dem Fund nur im Text steht im Handbuch vorn: Die Überschrift der anderen kommt trotzdem zuerst
  const rev = DS.searchHandbook([pages[1], pages[0]], 'kalender').hits.map(h => `${h.path}#${h.anchor}`).join(' ');
  t('… eine Überschrift mit dem Begriff steht vor Fundstellen im Text, auch wenn ihre Seite später kommt; sonst die Reihenfolge des Handbuchs',
    rev === 'anleitungen/kalender.md# einstieg/faq.md#abo anleitungen/kalender.md#abo-einrichten', rev);
  const hit = res.hits[1];
  t('… Ausschnitt um die Stelle, der Begriff getrennt (die Ansicht markiert ihn)', hit.before === 'Der ' && hit.match === 'Kalender' && hit.after === ' zeigt Fristen & Termine.' && hit.page === 'Kalender' && hit.section === 'Abo einrichten', JSON.stringify(hit));
  t('… Adresse: Seite an der Sprungmarke mit dem Begriff für die Suche dort', DS.hitRoute(hit, 'Fristen & Termine') === '#/help/doc/anleitungen/kalender.md?h=abo-einrichten&q=Fristen%20%26%20Termine'
    && DS.hitRoute(res.hits[0], 'x') === '#/help/doc/anleitungen/kalender.md?q=x', DS.hitRoute(hit, 'Fristen & Termine'));
  const many = DS.searchHandbook([{ path: 'a.md', title: 'A', sections: Array.from({ length: 30 }, (_, i) => ({ level: 2, anchor: `s${i}`, title: `S${i}`, text: 'immer dasselbe Wort' })) }], 'wort', { limit: 20 });
  t('… höchstens 20 gezeigt, die Zahl aller bleibt', many.hits.length === 20 && many.total === 30);
  t('… leerer Begriff: nichts', DS.searchHandbook(pages, '  ').total === 0);
  t('Sprache des Handbuchs: Deutsch, sonst Englisch', DS.handbookLang('de') === 'de' && DS.handbookLang('fr') === 'en' && DS.handbookLang('en') === 'en');
}

// ── Teil B: Bausteine ────────────────────────────────────────────────
console.log('Teil B — Bausteine');
{
  view.innerHTML = B.tilesHtml([
    { icon: 'ki', title: 'KI-Assistent', value: 62, of: 'von 146', note: '50 lesen, 12 vorschlagen' },
    { icon: 'buch', title: 'Handbuch <b>', href: '#/help/doc/README.md', note: 'ohne Summe' },
    { icon: 'etikett', title: 'Begriffe', act: 'fold-go', target: 'f-b', value: 3 },
  ], { label: 'Summen' });
  const tiles = [...view.querySelectorAll('.tiles > .tile')];
  t('Kachel mit Summe: Symbol, Titel, Zahl groß, „von“ klein, Satz darunter', tiles.length === 3 && !!tiles[0].querySelector('.tile__title svg') && text(tiles[0].querySelector('.tile__value')) === '62 von 146'
    && text(tiles[0].querySelector('.tile__value small')) === 'von 146' && text(tiles[0].querySelector('.tile__note')) === '50 lesen, 12 vorschlagen' && tiles[0].tagName === 'DIV', tiles[0]?.outerHTML.slice(0, 160));
  t('… als Link und als Knopf, Text roh übernommen (kein HTML aus dem Titel)', tiles[1].tagName === 'A' && tiles[1].getAttribute('href') === '#/help/doc/README.md' && !tiles[1].querySelector('b')
    && text(tiles[1]).includes('Handbuch <b>') && !tiles[1].querySelector('.tile__value') && tiles[2].tagName === 'BUTTON' && tiles[2].dataset.target === 'f-b');
  t('… die Gruppe trägt ihren Namen', view.querySelector('.tiles')?.getAttribute('role') === 'group' && view.querySelector('.tiles')?.getAttribute('aria-label') === 'Summen');

  view.innerHTML = B.legendHtml({ lead: '<strong>So liest du die Tabelle.</strong>', items: [{ mark: '<svg class="ico"></svg>', text: 'geht ganz' }, { text: 'geht <nicht>' }] });
  const leg = view.querySelector('.infobox.infobox--info.legend-box');
  t('Legende als Infobox der App: Satz fett, darunter die Zeichen mit Text', !!leg?.querySelector('p strong') && leg.querySelectorAll('.legend li').length === 2 && !!leg.querySelector('.legend__mark svg')
    && text(leg.querySelectorAll('.legend li')[1]) === 'geht <nicht>');

  view.innerHTML = `${B.searchBarHtml({ label: 'Suchen' })}
    <p id="vor">Vorweg steht Wasser.</p>
    ${B.foldHtml({ id: 'f-a', icon: 'home', title: 'Übersicht & mehr', count: 3, body: '<p>Der Saldo und das <em>Wasser</em>.</p><ul><li class="item">Wasser im Bad</li><li class="item">Strom im Keller</li></ul>' })}
    ${B.foldHtml({ id: 'f-b', title: 'Begriffe', body: `<p id="tief">Nur Strom.</p>${B.foldHtml({ id: 'f-c', level: 3, title: 'Innen', body: '<p id="ganz-tief">Gas und Wasser.</p>' })}` })}
    ${B.foldHtml({ id: 'f-d', title: 'Offen', open: true, body: '<p>Schon offen.</p>' })}
    <details id="det"><summary>Mehr</summary><p id="in-det">Wasser im Detail.</p></details>
    <details id="toc" data-nosearch><summary>Inhalt</summary><a href="#x">Wasser</a></details>`;
  const api = B.wireBlocks(view);
  const [fa, fb, fc, fd] = ['f-a', 'f-b', 'f-c', 'f-d'].map(id => document.getElementById(id).closest('.fold'));
  const det = document.getElementById('det'), toc = document.getElementById('toc');
  t('Abschnitt: beim Aufbau zugeklappt, Text im DOM, Kopf mit Symbol, Titel und Zähler', closed(fa) && closed(fb) && closed(fc) && !!fa.querySelector('.fold__icon svg') && text(fa.querySelector('.fold__title')) === 'Übersicht & mehr'
    && text(fa.querySelector('.fold__count')) === '3' && !!document.getElementById('ganz-tief'), JSON.stringify(stateOf(fa)));
  t('… die Überschrift bleibt eine Überschrift mit einem Knopf darin (Ebene wählbar), benannt für Vorleser', document.getElementById('f-a').tagName === 'H2' && document.getElementById('f-c').tagName === 'H3'
    && document.getElementById('f-a').firstElementChild.tagName === 'BUTTON' && fa.getAttribute('aria-labelledby') === 'f-a' && fa.querySelector('.fold__btn').getAttribute('type') === 'button');
  t('… mit `open` von Anfang an offen', opened(fd));
  fa.querySelector('.fold__title').click();
  t('Klick auf den Kopf klappt auf (aria-expanded, Klasse, Inhalt sichtbar), die anderen bleiben zu', opened(fa) && closed(fb), JSON.stringify(stateOf(fa)));
  fa.querySelector('.fold__btn').click();
  t('… noch ein Klick klappt zu', closed(fa));
  t('Sprung auf eine Stelle tief im Inneren: alles darüber klappt auf', api.reveal(document.getElementById('ganz-tief')) === true && opened(fb) && opened(fc) && closed(fa));
  t('… ist schon alles offen, meldet der Sprung das', B.revealIn(document.getElementById('ganz-tief')) === false);
  t('… auch ein <details> darüber geht auf', (B.revealIn(document.getElementById('in-det')), det.open === true));
  B.setFold(fb, false); B.setFold(fc, false); det.open = false;

  // Alle auf, alle zu
  view.querySelector('[data-act="fold-open-all"]').click();
  t('„Alle aufklappen“: jeder Abschnitt und jedes <details>, das Inhaltsverzeichnis (data-nosearch) nicht', [fa, fb, fc, fd].every(opened) && det.open && !toc.open);
  view.querySelector('[data-act="fold-close-all"]').click();
  t('„Alle zuklappen“', [fa, fb, fc, fd].every(closed) && !det.open);
  t('… die Knöpfe heißen wie im Katalog', text(view.querySelector('[data-act="fold-open-all"]')) === tr('blocks.openAll') && text(view.querySelector('[data-act="fold-close-all"]')) === tr('blocks.closeAll')
    && tr('blocks.openAll') === 'Alle aufklappen');

  // Kachel führt zum Abschnitt
  view.insertAdjacentHTML('afterbegin', B.tileHtml({ title: 'Zu den Begriffen', act: 'fold-go', target: 'f-b' }));
  scrolled.length = 0;
  view.querySelector('[data-act="fold-go"]').click();
  t('Kachel zu einem Abschnitt der Seite: klappt auf, scrollt hin, Fokus auf seinem Knopf', opened(fb) && scrolled.includes(fb) && document.activeElement === fb.querySelector('.fold__btn'));
  view.querySelector('[data-act="fold-go"]').remove();

  // Suche
  const input = view.querySelector('[data-role="page-search"] input[type="search"]');
  const hits = view.querySelector('[data-role="search-hits"]');
  B.setFold(fb, false); B.setFold(fd, true);
  const before = view.textContent;
  type(input, 'w');
  t('Suche ab zwei Zeichen: ein einzelnes markiert nichts und lässt alles, wie es ist', !view.querySelector('mark') && text(hits) === '' && opened(fd) && [fa, fb, fc].every(closed));
  type(input, 'wasser');
  const marks = [...view.querySelectorAll('mark.search-mark')];
  t('Suche: jede Fundstelle markiert (Groß und klein gleich), auch vor den Abschnitten und im <details>', marks.length === 5 && marks.every(m => m.textContent.toLowerCase() === 'wasser') && !!document.getElementById('vor').querySelector('mark'),
    `${marks.length}: ${marks.map(m => m.parentElement.tagName).join(',')}`);
  t('… Abschnitte mit Fund klappen auf und sind hervorgehoben, auch der innere', opened(fa) && opened(fb) && opened(fc) && det.open && [fa, fb, fc, det].every(f => f.classList.contains('fold--hit')));
  t('… Abschnitte ohne Fund klappen zu (auch ein vorher offener), ohne Hervorhebung', closed(fd) && !fd.classList.contains('fold--hit'));
  t('… das Inhaltsverzeichnis zählt nicht mit und bleibt zu', !toc.open && !toc.querySelector('mark'));
  t('… Zeile mit den Treffern: Zahl, Abschnitte (nur die oberste Ebene), Hinweis auf Enter; angesagt (aria-live)',
    text(hits) === `${tp('blocks.search.hits', 5)} ${tp('blocks.search.inSections', 3)}. ${tr('blocks.search.enter')}` && text(hits).startsWith('5 Treffer in 3 Abschnitten.') && hits.getAttribute('aria-live') === 'polite', text(hits));
  scrolled.length = 0;
  input.dispatchEvent(new dom.window.KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
  const cur1 = view.querySelector('.search-mark--current');
  input.dispatchEvent(new dom.window.KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
  const cur2 = view.querySelector('.search-mark--current');
  t('Enter springt zur ersten, dann zur nächsten Stelle (eine ist die aktuelle, es wird hingescrollt)', cur1 === marks[0] && cur2 === marks[1] && view.querySelectorAll('.search-mark--current').length === 1 && scrolled.includes(marks[0]) && scrolled.includes(marks[1]));
  input.dispatchEvent(new dom.window.KeyboardEvent('keydown', { key: 'Enter', shiftKey: true, bubbles: true, cancelable: true }));
  t('… Umschalt+Enter zurück', view.querySelector('.search-mark--current') === marks[0]);
  type(input, 'gibtesnicht');
  t('Kein Fund: alles zu, keine Markierung, „Kein Treffer.“', [fa, fb, fc, fd].every(closed) && !view.querySelector('mark') && text(hits) === tr('blocks.search.none') && text(hits) === 'Kein Treffer.');
  type(input, '<img src=x onerror=alert(1)>');
  t('Der Suchbegriff wird nie zu HTML', !view.querySelector('img') && !view.innerHTML.includes('<img src=x'));
  type(input, '');
  t('Leeren: Markierungen weg, Text unverändert, Abschnitte wie vor der Suche (einer offen, die anderen zu), Zeile leer',
    !view.querySelector('mark') && view.textContent === before && opened(fd) && [fa, fb, fc].every(closed) && !det.open && text(hits) === '' && !view.hasAttribute('data-searching'));
  t('… ein Textknoten je Absatz wie vorher (nichts zerstückelt)', document.getElementById('vor').childNodes.length === 1);
  type(input, 'strom');
  view.querySelector('[data-act="fold-open-all"]').click();
  type(input, '');
  t('„Alle aufklappen“ während der Suche gilt auch nach dem Leeren', [fa, fb, fc, fd].every(opened));
  view.querySelector('[data-act="fold-close-all"]').click();

  // Druck
  B.setFold(fd, true);
  dom.window.dispatchEvent(new dom.window.Event('beforeprint'));
  const printed = [fa, fb, fc, fd].every(opened) && det.open;
  dom.window.dispatchEvent(new dom.window.Event('afterprint'));
  t('Druck: vorher alles offen, danach wie zuvor', printed && opened(fd) && [fa, fb, fc].every(closed) && !det.open);

  // Fund des Browsers in zugeklapptem Text
  document.getElementById(fc.querySelector('.fold__btn').getAttribute('aria-controls')).dispatchEvent(new dom.window.Event('beforematch', { bubbles: true }));
  t('Die Suche des Browsers findet zugeklappten Text (beforematch): Abschnitt und der darüber sind offen, Knopf stimmt', opened(fc) && opened(fb) && closed(fa));

  // Abbau
  api.destroy();
  B.setFold(fa, false);
  fa.querySelector('.fold__btn').click();
  dom.window.dispatchEvent(new dom.window.Event('beforeprint'));
  t('Nach dem Abbau hört nichts mehr zu (Klick auf den Kopf, Druck)', closed(fa) && det.open === false);
  dom.window.dispatchEvent(new dom.window.Event('afterprint'));

  // Filter
  B.setFold(fb, false); B.setFold(fc, false);
  const api2 = B.wireBlocks(view, { filter: '.item' });
  type(input, 'bad');
  const items = [...view.querySelectorAll('.item')];
  t('Filter: Einträge ohne Fund verschwinden, der mit Fund bleibt, sein Abschnitt ist offen', items[0].hidden === false && items[1].hidden === true && opened(fa));
  type(input, '');
  t('… Leeren zeigt wieder alle', items.every(i => !i.hidden) && closed(fa));
  api2.destroy();

  // Kann der Browser zugeklappten Text finden (JSDOM kennt `beforematch`): hidden="until-found" und die Anzeige am
  // Element; sonst schlichtes hidden
  t('Fähigkeit des Browsers: am Ereignis `beforematch` erkannt', B.canFindHidden({ documentElement: { onbeforematch: null } }) === true && B.canFindHidden({ documentElement: {} }) === false
    && B.canFindHidden(null) === false && B.canFindHidden(document) === true);
  const body = document.getElementById(fa.querySelector('.fold__btn').getAttribute('aria-controls'));
  B.setFold(fa, false);
  const found = body.getAttribute('hidden') === 'until-found' && body.style.getPropertyValue('display') === 'block' && body.style.getPropertyPriority('display') === 'important';
  B.setFold(fa, true);
  t('Zugeklappt mit ihr: hidden="until-found", im Layout gehalten; aufgeklappt ist beides weg', found && !body.hasAttribute('hidden') && body.style.getPropertyValue('display') === '');
  // ein Dokument ohne die Fähigkeit: schlichtes hidden, keine Anzeige am Element
  const old = new JSDOM('<!DOCTYPE html><body></body>').window.document;
  const html = old.documentElement;
  Object.defineProperty(old, 'documentElement', { get: () => new Proxy(html, { has: (o, k) => k !== 'onbeforematch' && k in o }) });
  old.body.innerHTML = B.foldHtml({ id: 'alt', title: 'Alt', body: '<p>Text</p>', open: true });
  const oldFold = old.body.querySelector('.fold');
  B.setFold(oldFold, false);
  const oldBody = old.getElementById('alt-body');
  t('… ohne sie: schlichtes hidden', oldBody.getAttribute('hidden') === '' && oldBody.style.getPropertyValue('display') === '' && oldFold.querySelector('.fold__btn').getAttribute('aria-expanded') === 'false');
}

// Teilen an den Überschriften
{
  const long = 'Ein Satz mit etwas Text, damit der Abschnitt nicht kurz ist. '.repeat(20);
  const page = (parts) => { view.innerHTML = `<article>${parts}</article>`; return view.firstElementChild; };
  let art = page(`<h1 id="d-t">Titel</h1><p id="intro">Vorweg.</p><p><a id="d-marke-a"></a></p><h2 id="d-a">Erster <code>Teil</code></h2><p>${long}</p><h3 id="d-a1">Tiefer</h3><p id="p-a1">Im Unterabschnitt.</p>
    <p><a id="d-marke-b"></a></p>\n<a id="d-marke-b2"></a><h2 id="d-b">Zweiter mit <a href="#/help/doc/x.md">Link</a></h2><p>${long}</p><h2 id="d-c">Dritter</h2><table><tr><td><a id="d-zeile"></a>Zeile</td></tr></table>`);
  const n = B.foldByHeading(art);
  const folds = [...art.querySelectorAll(':scope > .fold')];
  t('Handbuchseite: jede ## ein Abschnitt, alle zugeklappt; Titel und Text davor bleiben offen', n === 3 && folds.length === 3 && folds.every(closed) && art.firstElementChild.id === 'd-t'
    && document.getElementById('intro').parentElement === art, `${n} ${folds.length}`);
  t('… die Überschrift behält Ebene, Sprungmarke und Auszeichnung, ihr Inhalt steckt im Knopf', document.getElementById('d-a').tagName === 'H2' && !!document.getElementById('d-a').querySelector('button.fold__btn .fold__title code')
    && text(document.getElementById('d-a')) === 'Erster Teil' && folds[0].getAttribute('aria-labelledby') === 'd-a');
  t('… Unterabschnitte (###) bleiben im Abschnitt ihrer ##', document.getElementById('d-a1').closest('.fold') === folds[0] && document.getElementById('p-a1').closest('.fold__body')?.parentElement === folds[0]);
  t('… eine Sprungmarke direkt vor der Überschrift wandert mit ihr (nicht ans Ende des Abschnitts davor), auch zwei',
    document.getElementById('d-marke-a').closest('.fold') === folds[0] && !document.getElementById('d-marke-a').closest('.fold__body')
    && document.getElementById('d-marke-b').closest('.fold') === folds[1] && document.getElementById('d-marke-b2').closest('.fold') === folds[1] && !document.getElementById('d-marke-b').closest('.fold__body'));
  t('… ein Link in der Überschrift wird Text (ein Knopf enthält keinen Link)', !document.getElementById('d-b').querySelector('a') && text(document.getElementById('d-b')) === 'Zweiter mit Link');
  t('Sprung auf die Marke vor der Überschrift, auf die Überschrift, auf einen Unterabschnitt, in eine Tabellenzeile: der Abschnitt klappt auf',
    (B.revealIn(document.getElementById('d-marke-b')), opened(folds[1])) && (B.revealIn(document.getElementById('d-a1')), opened(folds[0])) && (B.revealIn(document.getElementById('d-zeile')), opened(folds[2])));
  B.setFold(folds[0], false);
  t('… auf die Überschrift selbst', (B.revealIn(document.getElementById('d-a')), opened(folds[0])));

  art = page(`<h1>Titel</h1><p>Vorweg.</p><h2 id="d-nur">Nur einer</h2><p>${long}${long}</p>`);
  t('Regel für kurze Seiten: ein einziger Abschnitt wird nicht geteilt', B.foldByHeading(art) === 0 && !art.querySelector('.fold, .fold__btn') && document.getElementById('d-nur').parentElement === art);
  art = page('<h1>Titel</h1><h2>Eins</h2><p>Kurz.</p><h2>Zwei</h2><p>Auch kurz.</p><h2>Drei</h2><p>Sehr kurz.</p>');
  t('… wenig Text (unter 1500 Zeichen in den Abschnitten) auch nicht, egal wie viele Abschnitte', B.foldByHeading(art) === 0 && !art.querySelector('.fold'));
  art = page(`<h1>Titel</h1><h2>Eins</h2><p>${'x'.repeat(760)}</p><h2>Zwei</h2><p>${'y'.repeat(760)}</p>`);
  t('… ab zwei Abschnitten und 1500 Zeichen wird geteilt', B.foldByHeading(art) === 2);
  art = page(`<h1>Titel</h1><h2>Eins</h2><p>${'x'.repeat(740)}</p><h2>Zwei</h2><p>${'y'.repeat(740)}</p>`);
  t('… knapp darunter nicht', B.foldByHeading(art) === 0);
  art = page(`<h1>Titel</h1><blockquote><h2>Im Zitat</h2><p>${long}</p></blockquote><h3>Nur ###</h3><p>${long}</p><h3>Noch eine</h3><p>${long}</p>`);
  t('… geteilt wird nur an ## der obersten Ebene', B.foldByHeading(art) === 0);

  // langer Text vor der ersten Überschrift
  const sections = `<h2 id="d-x">Eins</h2><p>${long}</p><h2 id="d-y">Zwei</h2><p>${long}</p>`;
  art = page(`<h1 id="d-t">Titel</h1><details class="doc-toc" data-nosearch><summary>Inhalt</summary></details><p id="erster">Der erste Absatz.</p><p id="zweiter">${'a'.repeat(800)}</p>
    <table><tr><td><a id="d-vorn"></a>${'b'.repeat(700)}</td></tr></table>${sections}`);
  const cut = B.foldByHeading(art);
  const ov = art.querySelector(':scope > .fold[data-fold="overview"]');
  t('Langer Vortext (ab 1500 Zeichen nach dem ersten Absatz): ein eigener Abschnitt „Überblick“ vor den anderen, zugeklappt', cut === 2 && !!ov && closed(ov)
    && text(ov.querySelector('.fold__title')) === tr('blocks.overview') && tr('blocks.overview') === 'Überblick' && art.querySelectorAll(':scope > .fold')[0] === ov
    && ov.querySelector('.fold__head').tagName === 'H2' && ov.getAttribute('aria-labelledby') === ov.querySelector('.fold__head').id, ov?.outerHTML.slice(0, 120));
  t('… Titel, Inhaltsverzeichnis und der erste Absatz bleiben offen, der Rest steht im Abschnitt', ['d-t', 'erster'].every(id => document.getElementById(id).parentElement === art)
    && art.querySelector('.doc-toc').parentElement === art && document.getElementById('zweiter').closest('.fold') === ov && document.getElementById('d-vorn').closest('.fold') === ov);
  t('… ein Sprung auf eine Stelle im Vortext öffnet den „Überblick“', (B.revealIn(document.getElementById('d-vorn')), opened(ov)));
  art = page(`<h1>Titel</h1><p>Der erste Absatz.</p><p>${'a'.repeat(800)}</p><p>${'b'.repeat(690)}</p>${sections}`);
  t('Kurzer Vortext (knapp darunter) bleibt offen', B.foldByHeading(art) === 2 && !art.querySelector('[data-fold="overview"]') && art.querySelectorAll(':scope > p').length === 3);
  art = page(`<h1>Titel</h1><p>${'a'.repeat(1400)}</p><p>Kurz danach.</p>${sections}`);
  t('… ein langer erster Absatz allein macht keinen „Überblick“ (er bleibt offen, danach kommt wenig)', B.foldByHeading(art) === 2 && !art.querySelector('[data-fold="overview"]'));
  art = page(`<h1>Titel</h1><p>Der erste Absatz.</p><p>${'a'.repeat(3000)}</p><h2>Nur einer</h2><p>${long}${long}</p>`);
  t('… eine Seite, die nicht geteilt wird, bekommt auch keinen „Überblick“', B.foldByHeading(art) === 0 && !art.querySelector('.fold'));
}

// ── Teil C: die Ansichten ────────────────────────────────────────────
console.log('Teil C — Ansichten der Hilfe');
const levels = await import(JS('lib/levels.js'));
const state = await import(JS('state.js'));
levels.setSession({ mode: 'off', role: 'admin', authenticated: true });
const Doc = await import(JS('views/help-doc.js'));
// wie der Router: die vorige Ansicht räumt ab, bevor die nächste kommt
let leave = null;
const show = async (mod, params, q = '') => {
  leave?.();
  view.innerHTML = '';
  scrolled.length = 0;
  const cleanup = await mod.render(view, params, { query: new URLSearchParams(q) });
  let left = false;
  leave = () => { if (!left) { left = true; cleanup?.(); } };
  await tick(20);
  return leave;
};
{
  let done = await show(Doc, ['referenz/ansichten.md']);
  const article = view.querySelector('.doc-body');
  const overview = article.querySelector(':scope > .fold[data-fold="overview"]');
  const folds = [...article.querySelectorAll(':scope > .fold')].filter(f => f !== overview);
  const md = readFileSync(join(ROOT, 'docs/referenz/ansichten.md'), 'utf8');
  const h2 = MD.renderMarkdown(md).headings.filter(h => h.level === 2);
  t('Handbuch (lange Seite mit langem Vortext): „Überblick“ zugeklappt vor dem ersten Abschnitt, davor nur Titel, Inhaltsverzeichnis und ein Absatz',
    !!overview && closed(overview) && overview.compareDocumentPosition(folds[0]) === 4 && [...article.children].slice(0, [...article.children].indexOf(overview)).map(el => el.tagName).join() === 'H1,DETAILS,P'
    && text(overview.querySelector('.fold__body')).length >= 1500, [...article.children].slice(0, 5).map(el => el.tagName).join());
  t('Handbuch (lange Seite): so viele Abschnitte wie ##-Überschriften, alle zugeklappt, Titel offen', folds.length === h2.length && folds.length > 10 && folds.every(closed)
    && article.firstElementChild.tagName === 'H1', `${folds.length}/${h2.length}`);
  t('… jede ## trägt weiter ihre Sprungmarke', h2.every(h => document.getElementById(h.id)?.classList.contains('fold__head')));
  t('… der ganze Text steht im DOM (jede Überschrift der Seite, jedes Bild)', MD.renderMarkdown(md).headings.every(h => !!document.getElementById(h.id)) && article.querySelectorAll('img').length > 10);
  const toc = view.querySelector('details.doc-toc');
  t('… das Inhaltsverzeichnis ist zugeklappt (auch am breiten Bildschirm) und von Suche und „Alle aufklappen“ ausgenommen', !!toc && toc.open === false && toc.hasAttribute('data-nosearch'));
  t('… Suche oben (vor dem Text), daneben „Alle auf-/zuklappen“', !!view.querySelector('.help-doc > [data-role="page-search"] input[type="search"]')
    && view.querySelector('[data-role="page-search"]').compareDocumentPosition(article) === 4 && view.querySelectorAll('[data-role="fold-tools"] button').length === 2
    && view.querySelector('[data-role="page-search"] input').getAttribute('placeholder') === tr('help.doc.search'));
  // Sprung aus dem Inhaltsverzeichnis auf einen Unterabschnitt
  const deep = [...toc.querySelectorAll('.doc-toc__item--3 a')].find(a => document.getElementById(`d-${new URLSearchParams(a.getAttribute('href').split('?')[1]).get('h')}`)?.closest('.fold'));
  const target = document.getElementById(`d-${new URLSearchParams(deep.getAttribute('href').split('?')[1]).get('h')}`);
  const ev = new dom.window.MouseEvent('click', { bubbles: true, cancelable: true });
  deep.dispatchEvent(ev);
  t('Inhaltsverzeichnis: Sprung auf eine ### öffnet ihren Abschnitt und scrollt hin, ohne Neuaufbau', ev.defaultPrevented && target.tagName === 'H3' && opened(target.closest('.fold')) && scrolled.includes(target)
    && folds.filter(opened).length === 1, target.id);
  view.querySelector('[data-act="fold-open-all"]').click();
  t('„Alle aufklappen“ öffnet jeden Abschnitt, das Inhaltsverzeichnis bleibt', folds.every(opened) && toc.open === false);
  view.querySelector('[data-act="fold-close-all"]').click();
  dom.window.dispatchEvent(new dom.window.Event('beforeprint'));
  const printed = folds.every(opened);
  dom.window.dispatchEvent(new dom.window.Event('afterprint'));
  t('Druck: alle Abschnitte offen, danach wieder zu', printed && folds.every(closed));
  const input = view.querySelector('[data-role="page-search"] input');
  type(input, 'Sprungmarke');
  const hitFolds = folds.filter(f => f.querySelector('mark.search-mark'));
  t('Suche auf der Seite: Abschnitte mit Fund offen und hervorgehoben, die anderen zu', hitFolds.length >= 1 && hitFolds.length < folds.length && hitFolds.every(f => opened(f) && f.classList.contains('fold--hit'))
    && folds.filter(f => !hitFolds.includes(f)).every(closed), `${hitFolds.length} von ${folds.length}`);
  type(input, '');
  done?.();
  dom.window.dispatchEvent(new dom.window.Event('beforeprint'));
  t('Nach dem Verlassen der Seite hört sie nicht mehr auf den Druck', folds.every(closed));
  dom.window.dispatchEvent(new dom.window.Event('afterprint'));

  // Sprünge aus der Adresse
  await show(Doc, ['anleitungen/anwendungsfaelle.md'], 'h=case-heat');
  const mark = document.getElementById('d-case-heat');
  const fold = mark?.closest('.fold');
  t('Sprung ?h= auf eine Marke vor der Überschrift (Anwendungsfall): ihr Abschnitt ist offen, nur er, es wird hingescrollt',
    !!fold && opened(fold) && !mark.closest('.fold__body') && [...view.querySelectorAll('.doc-body > .fold')].filter(opened).length === 1 && scrolled.includes(mark), mark?.parentElement?.tagName);
  await show(Doc, ['referenz/stufen.md'], 'h=level-el-notice');
  const row = document.getElementById('d-level-el-notice');
  t('Sprung ?h= in eine Tabellenzeile (Stufen, Verweis aus der App): der Abschnitt darum ist offen', !!row && !!row.closest('td') && opened(row.closest('.fold')) && scrolled.includes(row));
  await show(Doc, ['referenz/stufen.md'], 'h=gibt-es-nicht');
  t('… unbekannte Marke: alles bleibt zu', [...view.querySelectorAll('.doc-body > .fold')].every(closed));
  await show(Doc, ['anleitungen/anwendungsfaelle.md'], 'h=case-heat&q=W%C3%A4rmemengenz%C3%A4hler');
  const heat = document.getElementById('d-case-heat').closest('.fold');
  t('Fundstelle aus der Hilfe (?h= und ?q=): der Begriff steht im Suchfeld und ist markiert, der Abschnitt der Marke ist offen',
    view.querySelector('[data-role="page-search"] input').value === 'Wärmemengenzähler' && view.querySelectorAll('mark.search-mark').length >= 1 && opened(heat) && text(view.querySelector('[data-role="search-hits"]')).includes('Treffer'));
  await show(Doc, ['anleitungen/anwendungsfaelle.md'], 'q=W%C3%A4rmemengenz%C3%A4hler');
  t('… nur ?q=: die erste Fundstelle ist die aktuelle', !!view.querySelector('.search-mark--current') && scrolled.includes(view.querySelector('.search-mark--current')));

  // kurze Seiten
  await show(Doc, ['ERSTE-SCHRITTE.md'.toLowerCase() === 'x' ? '' : 'technical/05-testing.md']);
  t('Kurze Seite (Verweis ohne Abschnitte): nichts zum Aufklappen, kein „Alle auf-/zuklappen“, die Suche bleibt', !view.querySelector('.fold') && !view.querySelector('[data-role="fold-tools"]')
    && !!view.querySelector('[data-role="page-search"] input'), text(view.querySelector('.doc-body')).slice(0, 60));
  await show(Doc, ['root/LICENSE']);
  t('Lizenz als Text: nichts zum Aufklappen', !view.querySelector('.fold') && !!view.querySelector('pre.doc-plain'));
}

// Startseite der Hilfe
const Help = await import(JS('views/help.js'));
const { GLOSSARY } = await import(JS('components/info.js'));
const docs = await import(JS('lib/docs.js'));
{
  const done = await show(Help, []);
  const folds = [...view.querySelectorAll(':scope > .fold')];
  t('Hilfe: sechs Abschnitte, beim Öffnen alle zugeklappt', folds.map(f => f.dataset.fold).join() === 'setup,docs,cases,glossary,support,privacy' && folds.every(closed), folds.map(f => f.dataset.fold).join());
  t('… Suche oben, vor Kacheln und Abschnitten', view.querySelector('[data-role="page-search"]').compareDocumentPosition(view.querySelector('[data-role="help-tiles"]')) === 4
    && view.querySelector('[data-role="help-tiles"]').compareDocumentPosition(folds[0]) === 4 && view.querySelector('[data-role="page-search"] input').dataset.role === 'search');
  const tile = (role) => view.querySelector(`[data-role="help-tiles"] [data-role="${role}"]`);
  const val = (role) => text(tile(role)?.querySelector('.tile__value'));
  t('Kacheln mit Summen: Begriffe, Anwendungsfälle, Wege des Wegweisers, Stationen der Karte', view.querySelectorAll('[data-role="help-tiles"] > .tile').length === 7 && val('tile-terms') === String(GLOSSARY.length)
    && val('tile-cases') === String(docs.CASES.length) && val('help-setups') === '6' && val('help-map') === '6', `${val('tile-terms')} ${val('tile-cases')} ${val('help-setups')} ${val('help-map')}`);
  t('… „Erste Schritte“ mit der Summe der Grundlagen wie die Liste, auch am Kopf des Abschnitts', /^\d+ von \d+$/.test(val('tile-steps')) && text(folds[0].querySelector('.fold__count')) === val('tile-steps')
    && Number(val('tile-steps').split(' ')[2]) === view.querySelectorAll('[data-role="setup"] [data-group="basics"] [data-step]').length, val('tile-steps'));
  t('… Wegweiser, Karte und Handbuch sind Links, das Handbuch nennt die Version', tile('help-setups').getAttribute('href') === '#/help/setups' && tile('help-map').getAttribute('href') === '#/help/map'
    && tile('tile-handbook').getAttribute('href') === '#/help/doc/README.md' && text(tile('tile-handbook')).includes('9.8.7'));
  t('… Zähler am Kopf: Begriffe und Anwendungsfälle', text(folds[3].querySelector('.fold__count')) === String(GLOSSARY.length) && text(folds[2].querySelector('.fold__count')) === String(docs.CASES.length));
  tile('tile-terms').click();
  t('Kachel „Begriffe“ öffnet den Abschnitt', opened(folds[3]) && folds.filter(opened).length === 1);
  B.setFold(folds[3], false);

  // Suche: diese Seite sofort, das Handbuch kurz danach
  const input = view.querySelector('[data-role="search"]');
  const box = view.querySelector('[data-role="doc-hits"]');
  const n0 = calls.filter(c => c.url.includes('/api/docs')).length;
  type(input, 'Gradtag');
  const items = [...view.querySelectorAll('.glossary-list__item')];
  const shown = items.filter(i => !i.hidden);
  t('Suche in der Hilfe: Begriffe ohne Fund verschwinden, der Abschnitt „Begriffe“ ist offen, andere ohne Fund zu', shown.length >= 1 && shown.length < items.length && opened(folds[3]) && closed(folds[4])
    && shown.every(i => i.querySelector('mark.search-mark')), `${shown.length} von ${items.length}`);
  await tick(5);
  t('… vor der Wartezeit noch keine Abfrage ans Handbuch', calls.filter(c => c.url.includes('/api/docs')).length === n0 && box.hidden);
  await wait(400); await tick(200);
  for (let i = 0; i < 100 && !box.querySelector('[data-role="doc-hits-title"]'); i++) await wait(50);
  const links = [...box.querySelectorAll('.help-hits__item a')];
  const loaded = new Set(calls.filter(c => c.url.includes('/api/docs')).slice(n0).map(c => decodeURIComponent(c.url.split('path=')[1])));
  t('… danach die Fundstellen im Handbuch: Zahl, Seite › Abschnitt, Ausschnitt mit markiertem Begriff', !box.hidden && links.length >= 1 && /^Handbuch: \d+ Fundstelle/.test(text(box.querySelector('[data-role="doc-hits-title"]')))
    && links.every(a => a.querySelector('.help-hits__where')) && links.some(a => a.querySelector('.help-hits__text mark.search-mark')?.textContent.toLowerCase() === 'gradtag'), text(box).slice(0, 120));
  t('… jede führt in die Seite, mit Sprungmarke (wo es eine gibt) und dem Begriff', links.every(a => /^#\/help\/doc\/[^?]+\.md\?(h=[^&]+&)?q=Gradtag$/.test(a.getAttribute('href'))) && links.some(a => a.getAttribute('href').includes('?h=')),
    links[0]?.getAttribute('href'));
  t('… durchsucht ist das ganze deutsche Handbuch (vom Index aus, ohne englische Seiten und ohne CHANGELOG)', loaded.size > 60 && loaded.has('verstehen/06-pellets.md') && loaded.has('referenz/ansichten.md')
    && ![...loaded].some(k => k.startsWith('en/') || k.startsWith('root/')), `${loaded.size} Seiten`);
  const n1 = calls.filter(c => c.url.includes('/api/docs')).length;
  type(input, 'Zählertausch');
  await wait(400); await tick(100);
  t('… ein zweiter Begriff lädt nichts neu', calls.filter(c => c.url.includes('/api/docs')).length === n1 && /Fundstelle/.test(text(box.querySelector('[data-role="doc-hits-title"]'))));
  type(input, 'x');
  await wait(350);
  t('… ein einzelnes Zeichen sucht nur auf dieser Seite', box.hidden && box.innerHTML === '');
  type(input, 'qqqzzzqqq');
  await wait(400); await tick(100);
  t('… nichts im Handbuch: der Satz dazu, keine Liste; „Kein Begriff gefunden.“ im Glossar', text(box) === tr('help.search.handbookNone') && !box.querySelector('a') && view.querySelector('[data-role="none"]').hidden === false);
  type(input, '');
  t('Leeren: alle Begriffe wieder da, alle Abschnitte zu, keine Fundstellen', items.every(i => !i.hidden) && folds.every(closed) && box.hidden && view.querySelector('[data-role="none"]').hidden === true);
  done?.();

  await show(Help, [], 'term=hdd');
  const g = view.querySelector('#g-hdd');
  t('Sprung aus einem ⓘ (?term=hdd): „Begriffe“ ist offen, der Begriff markiert, die anderen Abschnitte zu', g.classList.contains('glossary-list__item--focus') && opened(g.closest('.fold'))
    && [...view.querySelectorAll(':scope > .fold')].filter(opened).length === 1 && scrolled.includes(g));
  await show(Help, [], 'section=setup&at=setup');
  const head = view.querySelector('#help-setup');
  t('Sprung zur Liste (?section=setup): „Erste Schritte“ ist offen, Fokus auf der Überschrift', opened(head.closest('.fold')) && document.activeElement === head && [...view.querySelectorAll(':scope > .fold')].filter(opened).length === 1);
  await show(Help, []);
  t('Ohne Sprung bleibt „Erste Schritte“ zu, die Liste steht darin', closed(view.querySelector('#help-setup').closest('.fold')) && !!view.querySelector('#help-setup-body [data-role="setup"] .setup-list'));
}

// Handbuch nicht erreichbar
{
  server.docsFail = true;
  const fresh = await import(`${JS('lib/docs-search.js')}?fresh=1`);
  let failed = false;
  try { await fresh.loadHandbook('en'); } catch { failed = true; }
  server.docsFail = false;
  const again = await fresh.loadHandbook('en').then(p => p.length, () => 0);
  t('Handbuch nicht erreichbar: die Suche meldet es, der nächste Versuch lädt neu (nichts Halbes gemerkt)', failed && again > 60, String(again));
}

// Karte und Wegweiser
{
  const Map = await import(JS('views/help-map.js'));
  const done = await show(Map, []);
  const stations = [...view.querySelectorAll('details.map-station')];
  const here = stations.filter(s => s.querySelector('[data-role="map-here-tag"]'));
  t('„So richtest du ein“: Stationen zugeklappt bis auf die, an der das Haus steht', stations.length === 6 && stations.filter(s => s.open).length === here.length && here.every(s => s.open), `${stations.filter(s => s.open).length} offen`);
  t('… Suche oben und „Alle auf-/zuklappen“', !!view.querySelector('[data-role="page-search"] input') && view.querySelector('[data-role="page-search"]').compareDocumentPosition(view.querySelector('.map-section')) === 4);
  const word = text(stations.find(s => !s.open).querySelector('.map-step__answers li strong')).replace(/:$/, '');
  type(view.querySelector('[data-role="page-search"] input'), word);
  t('… ein Treffer öffnet seine Station', stations.some(s => s.open && s.querySelector('mark.search-mark')) && stations.filter(s => !s.querySelector('mark')).every(s => !s.open), word);
  type(view.querySelector('[data-role="page-search"] input'), '');
  view.querySelector('[data-act="fold-open-all"]').click();
  t('… „Alle aufklappen“ öffnet alle Stationen', stations.every(s => s.open));
  done?.();

  const Setups = await import(JS('views/help-setups.js'));
  for (const level of ['expert', 'beginner']) {
    levels.applyLevel(level);
    const cleanup = await show(Setups, ['local-ai']);
    const det = view.querySelector('details[data-role="detail"]');
    t(`Wegweiser (${level}): „Im Detail“ beim Öffnen zugeklappt, der Inhalt steht darin`, det?.open === false && !!det.querySelector('.guide-code'));
    if (level === 'expert') {
      dom.window.dispatchEvent(new dom.window.Event('beforeprint'));
      const printed = det.open;
      dom.window.dispatchEvent(new dom.window.Event('afterprint'));
      t('… auf Papier offen, danach wieder zu', printed && det.open === false, `${printed} ${det.open}`);
      const input = view.querySelector('[data-role="page-search"] input');
      const word = text(det.querySelector('.guide-rows dt'));
      type(input, word);
      t('… Suche oben: ein Treffer in „Im Detail“ klappt es auf, Leeren wieder zu', !!input && word.length > 2 && det.open === true && !!det.querySelector('mark.search-mark')
        && (type(input, ''), det.open === false) && view.querySelectorAll('[data-role="fold-tools"] button').length === 2, word);
    }
    cleanup?.();
  }
  levels.applyLevel('expert');
  await show(Setups, []);
  t('Wegweiser ohne gewählten Weg: Suche oben, nichts zum Aufklappen und kein „Alle auf-/zuklappen“', !!view.querySelector('[data-role="page-search"] input') && !view.querySelector('[data-role="fold-tools"]')
    && !view.querySelector('details, .fold'));
}

// v3.15.0 (C1) — ⓘ an Länderwerten, ohne Server (Felder wie DeValueSourcesTest; den echten Weg prüft browser-render)
{
  const I = await import(JS('components/info.js'));
  const src = (key, norm) => [{ key, norm, url: `https://example.org/${key}`, checked_on: '2026-12-15' }];
  const profile = { code: 'DE', value_sources: {
    co2_price: { unit: 'EUR/t', next_review: '2026-12-17', rows: [
      { valid_from: '2026-01-01', valid_to: '2026-12-31', value: 60, utilities: null, sources: src('a', '§ A') },
      { valid_from: '2027-01-01', valid_to: '2027-12-31', value: null, utilities: null, sources: src('b', '§ B'), pending: true, expected_by: '2026-12-17' }] },
    vat: { unit: '%', next_review: null, rows: [
      { valid_from: null, valid_to: null, value: 19, utilities: null, sources: src('c', '§ C') },
      { valid_from: '2022-10-01', valid_to: '2024-03-31', value: 7, utilities: ['gas', 'fernwaerme'], sources: [] }] },
    ev_flat_rate: { unit: 'ct/kWh', next_review: '2027-09-30', rows: [{ valid_from: '2026-01-01', valid_to: '2026-12-31', value: 34, utilities: null, sources: [] }] },
    enfg_kwkg: { unit: 'ct/kWh', next_review: '2027-10-26', rows: [{ valid_from: '2027-01-01', valid_to: '2027-12-31', value: 0.451, utilities: null, sources: [] }] },
    basic_notice: { unit: 'days', next_review: null, rows: [{ valid_from: null, valid_to: null, value: 14, utilities: ['strom', 'gas'], sources: src('d', '§ D') }] },
  } };
  const box = (html) => { const d = document.createElement('div'); d.innerHTML = html; return d; };
  const txt = (html) => box(html).textContent.replace(/\s+/g, ' ').trim();
  I.setBillContext(profile);
  let h = I.countryValueHtml('co2_price', { year: 2026 });
  t('Länderwert 2026: Wert und „gilt für 2026“, Norm mit Verweis und Abruf, nächste Prüfung, kein Rat',
    /60 €\/t · gilt für 2026/.test(txt(h)) && box(h).querySelector('[data-role="country-value-norm"]')?.getAttribute('href') === 'https://example.org/a'
    && txt(h).includes('§ A (Wortlaut abgerufen am 15.12.2026)') && txt(h).includes('Nächste Prüfung: 17.12.2026') && txt(h).includes('Hinweis, keine Rechtsberatung.')
    && !txt(h).includes('§ B'), txt(h));
  h = I.countryValueHtml('co2_price', { year: 2027 });
  t('… noch nicht veröffentlichtes Jahr: Satz mit Termin, Quelle der Regel', txt(h).includes('Für 2027 noch nicht veröffentlicht, erwartet bis 17.12.2026.') && txt(h).includes('§ B') && !/60 €/.test(txt(h)), txt(h));
  t('… Jahr ohne Zeile: „steht noch kein Wert fest“', txt(I.countryValueHtml('co2_price', { year: 2028 })).includes('Für 2028 steht noch kein Wert fest.'));
  h = I.countryValueHtml('vat', { year: 2023, utility: 'gas' });
  t('Umsatzsteuer Gas 2023: beide Zeilen, „ohne Befristung“ und „vom … bis …“', /19\s%\s· gilt ohne Befristung/.test(txt(h)) && /7\s%\s· gilt vom 01\.10\.2022 bis 31\.03\.2024/.test(txt(h)), txt(h));
  t('… Heizöl 2023 und Gas 2025: nur der Regelsatz', !/7\s%/.test(txt(I.countryValueHtml('vat', { year: 2023, utility: 'heizoel' }))) && !/7\s%/.test(txt(I.countryValueHtml('vat', { year: 2025, utility: 'gas' }))));
  h = I.countryValueHtml('ev_flat_rate', { year: 2026 });
  t('Pauschale ohne zitierbare Quelle: Wert, Gültigkeit, nächste Prüfung, keine Zeile „Quelle“', /34 ct\/kWh · gilt für 2026/.test(txt(h)) && !box(h).querySelector('[data-role="country-value-source"]') && txt(h).includes('Nächste Prüfung: 30.09.2027'), txt(h));
  // v3.15.0 (Feinschliff, Vermerk B3 § 2) — ct/kWh mit den Stellen des Werts, höchstens drei (bis dahin wurde 0,451 zu „0“)
  t('Umlage in ct/kWh mit drei Stellen, ganze Zahl ohne', /0,451 ct\/kWh · gilt für 2027/.test(txt(I.countryValueHtml('enfg_kwkg', { year: 2027 })))
    && /34 ct\/kWh/.test(txt(h)) && !/34,0/.test(txt(h)), txt(I.countryValueHtml('enfg_kwkg', { year: 2027 })));
  t('Frist: „14 Tage“ (Mehrzahl aus dem Katalog)', /14 Tage · gilt ohne Befristung/.test(txt(I.countryValueHtml('basic_notice', { on: '2026-12-15', utility: 'strom' }))));
  const btn = box(I.countryInfo('co2_price', { term: 'CO₂-Preis', year: 2026 })).querySelector('.info-btn');
  t('Knopf: Schlüssel, Jahr, Überschrift, Beschriftung „Quelle und Gültigkeit: …“', btn?.dataset.countryValue === 'co2_price' && btn.dataset.cvYear === '2026'
    && btn.dataset.infoTerm === 'CO₂-Preis' && btn.getAttribute('aria-label') === 'Quelle und Gültigkeit: CO₂-Preis');
  t('Wert, den das Profil nicht nennt: kein Knopf', I.countryInfo('co2_split', { term: 'x', year: 2026 }) === '');
  I.setBillContext({ code: 'AT' });
  t('Land ohne Länderwerte: kein Knopf, kein Inhalt', I.countryInfo('co2_price', { term: 'x', year: 2026 }) === '' && I.countryValueHtml('vat', { year: 2026 }) === '');
  I.setBillContext(null);
}

// sieben Sprachen: die neuen Texte ohne rohe Schlüssel
for (const lang of ['en', 'fr', 'it', 'es', 'pt', 'nl']) {
  await initI18n(lang);
  state.invalidateSettings?.();
  await show(Help, []);
  const raw = [...view.querySelectorAll('[data-role="page-search"], [data-role="help-tiles"]')].map(el => `${text(el)} ${el.querySelector('input')?.getAttribute('placeholder') || ''}`).join(' ');
  t(`${lang}: Suchleiste und Kacheln ohne rohe Schlüssel`, !/(blocks|help)\.[a-z]+\.[a-zA-Z.]+/.test(raw) && raw.length > 80, raw.slice(0, 70));
}
await initI18n('de');

console.log(`\nhelp-blocks: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
