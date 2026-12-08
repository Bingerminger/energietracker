// =====================================================================
// v3.14.0 — Funktionsliste „Was Energietracker kann“: Erzeuger und Ansicht in der Hilfe (#/help/functions).
//
//   node tests/funktionsliste.test.mjs
//
// Teil A: tools/build-funktionen.mjs --check (Quelle gültig, Handbuchseiten, Daten der Ansicht und Abschnitt der
//   Projektseite aktuell) und eine kaputte Quelle, die er abweist.
// Teil B mit JSDOM: die Ansicht aus den Bausteinen der Hilfe gegen die erzeugten Daten: Gruppen zugeklappt, Suche oben,
//   Legende, Kacheln mit den Summen der Daten, Filter, Zeichen mit Wort und Erklärung, Sprung zu einer Funktion, Englisch
//   für die Sprachen ohne Handbuch, Kachel auf der Startseite der Hilfe.
// Die Liste gegen den Code hält tests/unit/Docs/FunktionslisteTest.php.
// =====================================================================
import { createRequire } from 'node:module';
import { spawnSync } from 'node:child_process';
import { cpSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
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

// ── Teil A: Erzeuger ─────────────────────────────────────────────────
console.log('Teil A — Erzeuger');
const src = JSON.parse(readFileSync(join(ROOT, 'docs/referenz/funktionen.json'), 'utf8'));
const all = src.gruppen.flatMap(g => g.funktionen);
{
  const run = spawnSync('node', ['tools/build-funktionen.mjs', '--check'], { cwd: ROOT, encoding: 'utf8' });
  t('build-funktionen --check: Quelle gültig, Handbuchseiten, Daten und Abschnitt der Projektseite aktuell', run.status === 0, (run.stderr || run.stdout).trim().split('\n').slice(0, 4).join(' | '));
  // eine Kopie mit kaputter Quelle: der Erzeuger weist sie ab und nennt die Stelle
  const tmp = mkdtempSync(join(tmpdir(), 'et-funktionen-'));
  try {
    for (const p of ['tools/build-funktionen.mjs', 'docs/referenz/funktionen.json', 'public/locales/de.json', 'public/locales/en.json', 'public/js/lib/icons.js']) cpSync(join(ROOT, p), join(tmp, p), { recursive: true });
    const broken = (change) => {
      const copy = JSON.parse(JSON.stringify(src));
      change(copy);
      writeFileSync(join(tmp, 'docs/referenz/funktionen.json'), JSON.stringify(copy));
      const r = spawnSync('node', ['tools/build-funktionen.mjs', '--check'], { cwd: tmp, encoding: 'utf8' });
      return `${r.status}:${r.stderr}`;
    };
    const f0 = (c) => c.gruppen[0].funktionen[0];
    t('… weist ab: englischer Text fehlt', /^1:[\s\S]*name[\s\S]*en fehlt/.test(broken(c => { delete f0(c).name.en; })));
    t('… weist ab: Gedankenstrich im Text', /^1:[\s\S]*Gedankenstrich/.test(broken(c => { f0(c).text.de = 'Ein Satz – mit Strich.'; })));
    t('… weist ab: Haken bei der KI ohne Werkzeug', /^1:[\s\S]*ohne Werkzeug, Auftrag oder Lesestoff/.test(broken(c => { f0(c).mcp = { stufe: 'lesen', werkzeuge: [] }; })));
    t('… weist ab: Weg zu Home Assistant, den es nicht gibt', /^1:[\s\S]*Weg ha\.gibtesnicht gibt es nicht/.test(broken(c => { f0(c).ha = { stufe: 'ja', wege: ['gibtesnicht'] }; })));
    t('… weist ab: doppelte Kennung', /^1:[\s\S]*Kennung doppelt/.test(broken(c => { c.gruppen[0].funktionen[1].id = f0(c).id; })));
    t('… weist ab: Grafik der Gruppe, die es nicht gibt', /^1:[\s\S]*Grafik „nirgends“/.test(broken(c => { c.gruppen[0].symbol = 'nirgends'; })));
    writeFileSync(join(tmp, 'docs/referenz/funktionen.json'), readFileSync(join(ROOT, 'docs/referenz/funktionen.json')));
    const stale = spawnSync('node', ['tools/build-funktionen.mjs', '--check'], { cwd: tmp, encoding: 'utf8' });
    t('… meldet fehlende Ausgaben als nicht aktuell (Exit 1), schreibt mit --check nichts', stale.status === 1 && /nicht aktuell: docs\/referenz\/funktionsliste\.md/.test(stale.stderr), stale.stderr.split('\n')[0]);
  } finally { rmSync(tmp, { recursive: true, force: true }); }
  const de = readFileSync(join(ROOT, 'docs/referenz/funktionsliste.md'), 'utf8');
  const en = readFileSync(join(ROOT, 'docs/en/referenz/funktionsliste.md'), 'utf8');
  t('Handbuchseite: je Gruppe eine ##, je Funktion eine Zeile mit Sprungmarke, deutsch und englisch gleich viele', (de.match(/^## /gm) || []).length === src.gruppen.length + 2
    && (de.match(/<a id="f-/g) || []).length === all.length && (en.match(/<a id="f-/g) || []).length === all.length, `${(de.match(/<a id="f-/g) || []).length}/${all.length}`);
  t('… Zeichen mit Wort: liest, schlägt vor, noch nicht, bleibt in der App', ['✓ liest', '◐ liest zum Teil', '✓ schlägt vor', '– noch nicht', '– bleibt in der App'].every(x => de.includes(`| ${x}`))
    && ['✓ reads', '– not yet', '– stays in the app'].every(x => en.includes(`| ${x}`)));
  // der Name der Seite: mit „Funktionsliste“ vorn, damit sie im Handbuch nicht wie die erzählende Übersicht
  // „Was der Energietracker kann“ (docs/einstieg/funktionen.md) heißt; Index und Verweise nennen sie genauso
  t('… heißt „Funktionsliste: Was Energietracker kann“, englisch „Feature list: What Energietracker can do“ (aus der Quelle)',
    src.titel.de === 'Funktionsliste: Was Energietracker kann' && src.titel.en === 'Feature list: What Energietracker can do'
    && de.startsWith(`# ${src.titel.de}\n`) && en.startsWith(`# ${src.titel.en}\n`), `${de.split('\n')[0]} / ${en.split('\n')[0]}`);
  const named = [];
  for (const [dir, lang] of [['docs', 'de'], ['docs/en', 'en']]) {
    for (const p of ['README.md', 'einstieg/funktionen.md', 'anleitungen/ki-assistent.md', 'anleitungen/home-assistant.md']) {
      const links = [...readFileSync(join(ROOT, dir, p), 'utf8').matchAll(/\[([^\]]+)\]\((?:\.\.\/)?referenz\/funktionsliste\.md\)/g)].map(m => m[1]);
      if (links.length !== 1 || links[0] !== src.titel[lang]) named.push(`${dir}/${p}: ${links.join(' | ') || 'kein Verweis'}`);
    }
  }
  t('… Index, Funktionsübersicht und die Anleitungen zu KI und Home Assistant verlinken sie unter diesem Namen', named.length === 0, named.join('; '));
}

// ── Teil B: Ansicht ──────────────────────────────────────────────────
console.log('Teil B — Ansicht');
const dom = new JSDOM(`<!DOCTYPE html><html><head></head><body data-app-version="9.8.7">
  <div id="app"><main id="view"></main></div><div id="modal-root"></div><div id="toast-stack"></div></body></html>`, { url: 'http://127.0.0.1/', pretendToBeVisual: true });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'getComputedStyle', 'sessionStorage', 'localStorage', 'MutationObserver', 'KeyboardEvent', 'MouseEvent']) {
  try { global[k] = dom.window[k]; } catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}
dom.window.matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
const scrolled = [];
dom.window.HTMLElement.prototype.scrollIntoView = function () { scrolled.push(this); };
const server = { dataFail: false };
const calls = [];
const json = (data, status = 200) => new Response(JSON.stringify(status < 400 ? { success: true, data } : { success: false, error: data }), { status, headers: { 'Content-Type': 'application/json' } });
global.fetch = dom.window.fetch = async (url) => {
  const u = String(url);
  const lm = u.match(/public\/locales\/([a-z]+)\.json$/);
  if (lm) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${lm[1]}.json`), 'utf8'), { status: 200 });
  if (/languages\.json$/.test(u)) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', 'languages.json'), 'utf8'), { status: 200 });
  calls.push(u);
  const dm = u.match(/public\/data\/(funktionen\.(de|en)\.json)/);
  if (dm) return server.dataFail ? new Response('nicht da', { status: 404 }) : new Response(readFileSync(resolve(ROOT, 'public', 'data', dm[1]), 'utf8'), { status: 200 });
  if (/\/api\/settings$/.test(u)) return json({ language: 'de', active_utilities: [], country: 'DE', demo_household: null, restore_followup: null, household_state: { state: 'setup' } });
  return json([]);
};
const tick = async (n = 30) => { for (let i = 0; i < n; i++) await new Promise(r => setTimeout(r, 0)); };
const text = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
const { initI18n, t: tr, tp } = await import(JS('lib/i18n.js'));
await initI18n('de');
const levels = await import(JS('lib/levels.js'));
levels.setSession({ mode: 'off', role: 'admin', authenticated: true });
const B = await import(JS('lib/blocks.js'));
const { ICONS } = await import(JS('lib/icons.js'));
const view = document.getElementById('view');
const V = await import(JS('views/help-functions.js'));
let leave = null;
const show = async (q = '') => {
  leave?.();
  view.innerHTML = '';
  scrolled.length = 0;
  leave = await V.render(view, [], { query: new URLSearchParams(q) });
  await tick();
};
const type = (input, value) => { input.value = value; input.dispatchEvent(new dom.window.Event('input', { bubbles: true })); };
const data = JSON.parse(readFileSync(join(ROOT, 'public/data/funktionen.de.json'), 'utf8'));
const S = data.summen;
{
  await show();
  const groups = [...view.querySelectorAll('.fn-list > .fold.fn-group')];
  const rows = [...view.querySelectorAll('.fn-row')];
  t('Ansicht: je Gruppe ein Abschnitt in der Reihenfolge des Menüs, beim Öffnen alle zugeklappt, jede Funktion eine Zeile', groups.length === src.gruppen.length
    && groups.map(g => g.dataset.fold).join() === src.gruppen.map(g => g.id).join() && groups.every(g => !B.isOpen(g)) && rows.length === all.length, `${groups.length} Gruppen, ${rows.length} Zeilen`);
  t('… Kopf der Gruppe: Grafik, Name, Zahl der Funktionen', groups.every((g, i) => !!g.querySelector('.fold__icon svg') && text(g.querySelector('.fold__title')) === src.gruppen[i].name.de
    && text(g.querySelector('.fold__count')) === tp('functions.count', src.gruppen[i].funktionen.length)));
  t('… Suche oben, vor Legende, Kacheln, Filter und Liste', ['.legend-box', '.tiles', '[data-role="fn-filter"]', '[data-role="fn-list"]'].every(s => view.querySelector('[data-role="page-search"]').compareDocumentPosition(view.querySelector(s)) === 4)
    && view.querySelector('[data-role="page-search"] input').getAttribute('placeholder') === tr('functions.search'));
  t('… Legende als Infobox mit den drei Zeichen und dem Satz zur KI', view.querySelectorAll('.legend-box .legend li').length === 4 && !!view.querySelector('.legend-box p strong')
    && view.querySelectorAll('.legend-box .fn-mark svg[role="img"]').length === 3);
  const tile = (role) => text(view.querySelector(`[data-role="${role}"] .tile__value`));
  t('… Kacheln mit den Summen der Daten', tile('fn-tile-ai') === `${S.ki} von ${S.n}` && tile('fn-tile-ha') === `${S.ha} von ${S.n}` && tile('fn-tile-other') === `${S.an} von ${S.n}`
    && text(view.querySelector('[data-role="fn-tile-ai"] .tile__note')) === `${S.lesen} lesen, ${S.vorschlag} vorschlagen, davon ${S.kiTeil} zum Teil`, tile('fn-tile-ai'));
  t('… die Summen stimmen mit der Quelle', S.n === all.length && S.ki === all.filter(f => f.mcp.stufe !== 'nein').length && S.ha === all.filter(f => f.ha.stufe !== 'nein').length
    && S.an === all.filter(f => f.anbindungen.length).length && S.offen === all.filter(f => f.mcp.luecke === 'offen').length);
  t('… Titel, Stand und Weg zur Seite im Handbuch', text(view.querySelector('.view-header__title')) === 'Was Energietracker kann' && text(view.querySelector('[data-role="fn-subtitle"]')).includes(src.version)
    && view.querySelector('[data-role="fn-doc"]').getAttribute('href') === '#/help/doc/referenz/funktionsliste.md');

  // Zeichen, Wort und Erklärung
  const row = (id) => view.querySelector(`#f-${id}`);
  const cell = (id, col) => row(id).querySelector(`.fn-cell[data-col="${col}"]`);
  const by = (p) => all.find(p).id;
  const reads = by(f => f.mcp.stufe === 'lesen' && !f.mcp.teilweise && f.mcp.werkzeuge.length), part = by(f => f.mcp.stufe === 'lesen' && f.mcp.teilweise);
  const proposes = by(f => f.mcp.stufe === 'vorschlag' && !f.mcp.teilweise), notYet = by(f => f.mcp.luecke === 'offen'), stays = by(f => f.mcp.luecke === 'bewusst'), none = by(f => f.mcp.luecke === 'entfaellt' && !f.mcp.hinweis);
  const word = (id, col = 'ai') => text(cell(id, col).querySelector('.fn-word'));
  const label = (id, col = 'ai') => cell(id, col).querySelector('.fn-mark svg')?.getAttribute('aria-label');
  t('KI: „liest“ mit Haken, „liest zum Teil“ mit halbem Kreis, „schlägt vor“', word(reads) === 'liest' && label(reads) === 'geht ganz' && word(part) === 'liest zum Teil' && label(part) === 'geht zum Teil'
    && !!cell(part, 'ai').querySelector('.fn-mark--part use[href="#i-teilweise"]') && word(proposes) === 'schlägt vor', `${word(reads)} · ${word(part)} · ${word(proposes)}`);
  t('KI geht nicht: „noch nicht“, „bleibt in der App“, sonst nur das Zeichen', word(notYet) === 'noch nicht' && word(stays) === 'bleibt in der App' && label(notYet) === 'geht nicht'
    && !cell(none, 'ai').querySelector('.fn-word') && !cell(none, 'ai').querySelector('details') && label(none) === 'geht nicht');
  const more = cell(reads, 'ai').querySelector('details.fn-cell__more');
  t('… antippen zeigt, was genau geht: Werkzeuge beim Namen, zugeklappt beim Öffnen', !!more && more.open === false && text(more.querySelector('.fn-cell__label')) === 'Werkzeuge'
    && [...more.querySelectorAll('.fn-codes code')].map(text).join() === all.find(f => f.id === reads).mcp.werkzeuge.join());
  const withHa = all.find(f => f.ha.stufe === 'teilweise');
  t('Home Assistant: die Wege beim Namen, „zum Teil“ mit Erklärung und dem Satz je Weg', word(withHa.id, 'ha') === withHa.ha.wege.map(w => src.wege.ha[w].name.de).join(', ') && label(withHa.id, 'ha') === 'geht zum Teil'
    && text(cell(withHa.id, 'ha').querySelector('.fn-cell__body p')) === withHa.ha.hinweis.de && cell(withHa.id, 'ha').querySelectorAll('.fn-ways li').length === withHa.ha.wege.length);
  const withAn = all.find(f => f.anbindungen.length && !all.find(x => x === f).anbindungen[0].hinweis);
  t('Weitere Anbindungen: Namen der Anbindungen, ohne Anbindung nur das Zeichen', word(withAn.id, 'other') === withAn.anbindungen.map(a => src.wege.anbindungen[a.weg].name.de).join(', ')
    && !cell(all.find(f => !f.anbindungen.length).id, 'other').querySelector('.fn-word'));
  t('… jede Zelle nennt ihre Spalte (für schmale Bildschirme und Vorleser)', rows.every(r => [...r.querySelectorAll('.fn-cell__col')].map(text).join('|') === 'KI-Assistent|Home Assistant|Weitere Anbindungen'));
  t('… Zeile: Name als Überschrift, Satz, seit welcher Version, wo', row(reads).querySelector('h3.fn-row__name') && text(row(reads).querySelector('.fn-row__meta .badge')).startsWith('seit ')
    && text(row(reads).querySelector('.fn-row__text')) === all.find(f => f.id === reads).text.de);
  t('Grafik „geht zum Teil“ steht in lib/icons.js', typeof ICONS.teilweise === 'string' && ICONS.teilweise.includes('class="f"'));

  // Filter
  const btn = (f) => view.querySelector(`[data-role="fn-filter"] [data-filter="${f}"]`);
  const list = view.querySelector('[data-role="fn-list"]');
  const count = (g) => text(g.querySelector('.fold__count'));
  t('Filter: fünf Knöpfe, „Alle“ gewählt, „KI: noch nicht“ mit der Zahl', view.querySelectorAll('[data-role="fn-filter"] [data-filter]').length === 5 && btn('all').getAttribute('aria-pressed') === 'true'
    && text(btn('aiOpen')) === `KI: noch nicht (${S.offen})` && view.querySelector('[data-role="fn-filter"]').getAttribute('aria-label') === 'Tabelle filtern');
  btn('ha').click();
  const haPer = src.gruppen.map(g => g.funktionen.filter(f => f.ha.stufe !== 'nein').length);
  t('… „nur mit Home Assistant“: gewählt, die Liste trägt den Filter, jede Gruppe zählt, was übrig ist, leere Gruppen verschwinden', btn('ha').getAttribute('aria-pressed') === 'true' && btn('all').getAttribute('aria-pressed') === 'false'
    && list.dataset.filter === 'ha' && groups.every((g, i) => (haPer[i] ? !g.hidden && count(g) === tp('functions.count', haPer[i]) : g.hidden)), groups.map(count).join(' | '));
  btn('aiOpen').click();
  t('… „KI: noch nicht“ zählt zusammen die Zahl am Knopf', groups.filter(g => !g.hidden).reduce((n, g) => n + Number(count(g).split(' ')[0]), 0) === S.offen && list.dataset.filter === 'aiOpen');
  btn('all').click();
  t('… „Alle“ zeigt wieder alles', groups.every((g, i) => !g.hidden && count(g) === tp('functions.count', src.gruppen[i].funktionen.length)) && list.dataset.filter === 'all');

  // Suche
  const input = view.querySelector('[data-role="page-search"] input');
  type(input, 'get_overview');
  const hit = rows.filter(r => !r.hidden);
  const want = all.filter(f => f.mcp.werkzeuge.includes('get_overview') || JSON.stringify([f.name.de, f.text.de, f.mcp.hinweis?.de, f.ha.hinweis?.de]).includes('get_overview'));
  t('Suche: findet auch den Namen eines Werkzeugs; nur die Zeilen mit Fund bleiben, ihre Gruppen und Erklärungen klappen auf', hit.length === want.length && hit.length >= 3
    && hit.every(r => B.isOpen(r.closest('.fn-group')) && r.querySelector('mark.search-mark')) && hit.some(r => r.querySelector('details.fn-cell__more[open] mark'))
    && groups.filter(g => !g.querySelector('.fn-row:not([hidden])')).every(g => g.hidden), `${hit.length}/${want.length}`);
  btn('ha').click();
  const both = want.filter(f => f.ha.stufe !== 'nein').length;
  t('… Suche und Filter zusammen: die Zähler nennen, was beides übrig lässt', groups.filter(g => !g.hidden).reduce((n, g) => n + Number(count(g).split(' ')[0]), 0) === both, String(both));
  btn('all').click();
  type(input, '');
  t('… Leeren: alle Zeilen da, alle Gruppen wieder zu', rows.every(r => !r.hidden) && groups.every(g => !g.hidden && !B.isOpen(g)) && !view.querySelector('mark'));
  view.querySelector('[data-act="fold-open-all"]').click();
  t('„Alle aufklappen“ öffnet die Gruppen, nicht jede einzelne Erklärung', groups.every(g => B.isOpen(g)) && view.querySelectorAll('details.fn-cell__more[open]').length === 0);
  more.open = true;
  view.querySelector('[data-act="fold-close-all"]').click();
  t('„Alle zuklappen“ schließt Gruppen und Erklärungen', groups.every(g => !B.isOpen(g)) && more.open === false);
  const ways = [...view.querySelectorAll('.fn-waysbox')];
  t('Darunter die Wege zu Home Assistant und die weiteren Anbindungen, je mit Zahl, zugeklappt', ways.length === 2 && ways.every(w => !B.isOpen(w))
    && text(ways[0].querySelector('.fold__count')) === String(Object.keys(src.wege.ha).length) && ways[1].querySelectorAll('.fn-waylist dt').length === Object.keys(src.wege.anbindungen).length);

  // Sprung zu einer Funktion
  const target = src.gruppen[5].funktionen[2].id;
  await show(`f=${target}`);
  const r = view.querySelector(`#f-${target}`);
  t('Sprung ?f=<kennung>: die Gruppe der Funktion ist offen (nur sie), die Zeile hervorgehoben und im Bild', B.isOpen(r.closest('.fn-group')) && view.querySelectorAll('.fn-group.fold--open').length === 1
    && r.classList.contains('fn-row--focus') && scrolled.includes(r));
  await show('f=%22%3E%3Cimg%20src%3Dx%3E');
  t('… eine Kennung, die keine ist: nichts geöffnet, nichts davon im Dokument', view.querySelectorAll('.fn-group.fold--open').length === 0 && !view.querySelector('img[src="x"]'));
}

// Sprachen: Inhalt deutsch oder englisch, Rahmen in sieben Sprachen
{
  const en = JSON.parse(readFileSync(join(ROOT, 'public/data/funktionen.en.json'), 'utf8'));
  for (const lang of ['en', 'fr', 'it', 'es', 'pt', 'nl']) {
    await initI18n(lang);
    await show();
    const frame = [...view.querySelectorAll('.view-header, [data-role="page-search"], .legend-box, .tiles, [data-role="fn-filter"], .fn-head')].map(text).join(' ');
    const first = view.querySelector('.fn-row');
    t(`${lang}: Inhalt englisch, Rahmen ohne rohe Schlüssel${lang === 'en' ? ', kein Hinweis' : ', mit dem Hinweis des Handbuchs'}`, text(first.querySelector('.fn-row__name')) === en.gruppen[0].funktionen[0].name
      && !/functions\.[a-z]+/.test(frame) && frame.length > 200 && !!view.querySelector('.doc-hint') === (lang !== 'en'), frame.slice(0, 60));
  }
  await initI18n('de');
  t('je Sprache des Inhalts eine Abfrage, auch bei mehreren Aufrufen', calls.filter(u => u.includes('funktionen.de.json')).length === 1 && calls.filter(u => u.includes('funktionen.en.json')).length === 1
    && calls.filter(u => u.includes('public/data/')).every(u => u.endsWith('?v=9.8.7')), calls.filter(u => u.includes('public/data/')).join(' '));
}

// Daten nicht da
{
  server.dataFail = true;
  const fresh = await import(`${JS('views/help-functions.js')}?fresh=1`);
  view.innerHTML = '';
  await fresh.render(view, [], { query: new URLSearchParams() });
  t('Daten nicht ladbar: Hinweis statt leerer Seite, der Weg zurück bleibt', text(view.querySelector('.infobox--achtung')) === tr('functions.failed') && !!view.querySelector('a[href="#/help"]') && !view.querySelector('.fn-row'));
  server.dataFail = false;
  await fresh.render(view, [], { query: new URLSearchParams() });
  t('… beim nächsten Aufruf lädt sie neu', view.querySelectorAll('.fn-row').length === all.length);
}

// Startseite der Hilfe und Anmeldung der Ansicht
{
  const Help = await import(JS('views/help.js'));
  view.innerHTML = '';
  await Help.render(view, [], { query: new URLSearchParams() });
  await tick(40);
  const tile = view.querySelector('[data-role="help-tiles"] [data-role="help-functions"]');
  t('Hilfe: Kachel „Was Energietracker kann“ führt zur Liste und nennt die Zahl der Funktionen', tile?.getAttribute('href') === '#/help/functions' && text(tile.querySelector('.tile__value')) === String(all.length)
    && text(tile.querySelector('.tile__title')) === 'Was Energietracker kann', text(tile));
  const router = readFileSync(join(ROOT, 'public/js/router.js'), 'utf8');
  t('Route #/help/functions, Stufe Einsteiger, Sprungmarke in stufen.md, Seite im Handbuch angemeldet', /\[\/\^\\\/help\\\/functions\$\/,\s+'help-functions'\]/.test(router) && router.includes("import('./views/help-functions.js')")
    && readFileSync(join(ROOT, 'public/js/lib/levels.js'), 'utf8').includes("'help-functions': 'beginner'") && readFileSync(join(ROOT, 'docs/referenz/stufen.md'), 'utf8').includes('<a id="level-help-functions"></a>')
    && (await import(JS('lib/docs.js'))).DOC_PATHS.includes('docs/referenz/funktionsliste.md'));
}

console.log(`\nfunktionsliste: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
