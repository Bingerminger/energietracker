// =====================================================================
// v3.14.0 — Hilfe im neuen Stil im echten Browser (Layout-Suite der Hilfe, neben tests/help-blocks.test.mjs).
//
//   node tests/help-layout.test.mjs            (ET_SHOTS=<ordner>: Bildschirmfotos zum Ansehen)
//   ET_BROWSER=webkit node tests/help-layout.test.mjs     dieselbe Prüfung mit WebKit (Safari), von Hand; die CI fährt Chromium
//
// Beispielhaushalt geladen (kein Assistent davor), Deutsch. Teile (ET_HELP_LAYOUT_ONLY=H2,H5 für einzelne):
//   H1 Layout bei 320, 390, 768 und 1280 px, hell und dunkel: Startseite der Hilfe, eine lange Handbuchseite
//      (referenz/ansichten.md) und „So richtest du ein“. Kein Querscrollen, nichts ragt aus Kachel, Kopf oder Suchleiste,
//      Kacheln einer Reihe gleich hoch, Köpfe und Suchfeld groß genug zum Tippen, Schrift lesbar (Kontrast), zugeklappt
//      beim Öffnen; dasselbe noch einmal mit allem aufgeklappt.
//   H2 Tastatur und Vorleser: Tab erreicht den Kopf, sichtbarer Fokus, Enter klappt auf, Leertaste zu, der Fokus bleibt;
//      der Baum für Hilfstechnik nennt Überschrift und Knopf mit „aufgeklappt“.
//   H3 Sprünge: `?h=` in eine Tabellenzeile, `?term=`, `?section=setup`: der Abschnitt ist offen, das Ziel im Bild.
//   H4 Suche: auf der Handbuchseite (markiert, öffnet, Enter springt, Leeren klappt zu) und von der Startseite der Hilfe
//      über das ganze Handbuch bis in den Abschnitt der Fundstelle.
//   H5 Druck (`@media print`): jeder Abschnitt offen, Überschriften da, Suchleiste und Pfeile weg; danach wie vorher.
//      Dazu `beforeprint`/`afterprint` für die `<details>` der Karte.
//   H6 Was der Browser selbst leistet (nur Ausgabe, keine Zusicherung über fremdes Verhalten): `hidden="until-found"`,
//      `window.find` in zugeklapptem Text, in einem `<details>`.
//   H7 Bildschirmfotos (nur mit ET_SHOTS): Startseite und lange Handbuchseite, 1280 und 390 px, hell.
// JSDOM kennt kein Layout, deshalb Playwright. Port: ET_HELP_LAYOUT_PORT (sonst ein freier).
// =====================================================================
import { spawn } from 'node:child_process';
import { createRequire } from 'node:module';
import { mkdirSync, mkdtempSync, rmSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { guardServer } from './server-guard.mjs';   // v3.15.0 — Server endet mit der Suite

const require = createRequire(import.meta.url);
const pw = require('playwright');
const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const started = Date.now();
const SHOTS = process.env.ET_SHOTS || '';
if (SHOTS) mkdirSync(SHOTS, { recursive: true });
const ENGINE = process.env.ET_BROWSER === 'webkit' ? 'webkit' : 'chromium';

let pass = 0, fail = 0;
const ok = (name, cond, detail = '') => {
  if (cond) { pass++; return; }
  fail++;
  console.log(`  ✗ ${name}${detail ? ` — ${detail}` : ''}`);
};

const freePort = () => new Promise((res, rej) => {
  const s = createServer();
  s.once('error', rej);
  s.listen(0, '127.0.0.1', () => { const { port } = s.address(); s.close(() => res(port)); });
});
const port = Number(process.env.ET_HELP_LAYOUT_PORT) || await freePort();
const dataDir = mkdtempSync(join(tmpdir(), 'et-help-layout-'));
const proc = spawn('php', ['-S', `127.0.0.1:${port}`, 'router.php'], {
  cwd: ROOT, env: { ...process.env, ET_DATA_DIR: dataDir, ET_LOG_DEST: 'null', ET_WEATHER: 'off' }, stdio: 'ignore',
});
guardServer(proc);
const BASE = `http://127.0.0.1:${port}/`;
const H = { 'Content-Type': 'application/json', Origin: `http://127.0.0.1:${port}`, 'X-ET-Language': 'de' };
const api = async (m, p, b) => {
  const r = await fetch(BASE + 'api.php' + p, { method: m, headers: H, body: b ? JSON.stringify(b) : undefined });
  const j = await r.json();
  if (!r.ok) throw new Error(`${m} ${p}: ${r.status} ${JSON.stringify(j).slice(0, 200)}`);
  return j.data;
};
const WIDTHS = [320, 390, 768, 1280];
const THEMES = ['light', 'dark'];
const PARTS = ['H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'H7'];
const ONLY = String(process.env.ET_HELP_LAYOUT_ONLY || '').split(',').map(s => s.trim()).filter(Boolean);
const part = (p) => !ONLY.length || ONLY.includes(p);
const LONG = '#/help/doc/referenz/ansichten.md';

/** Im Browser: Maße der Bausteine einer Ansicht. */
function measure() {
  const r = (el) => el.getBoundingClientRect();
  const shown = (el) => { const b = r(el); return b.width > 0 && b.height > 0 && getComputedStyle(el).visibility !== 'hidden'; };
  const view = document.getElementById('view');
  const right = r(view).right;
  const name = (el) => `${el.className.toString().split(' ')[0]} „${(el.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 30)}“`;
  const parse = (c) => {
    const n = (String(c).match(/-?[\d.]+/g) || []).map(Number);
    const srgb = String(c).startsWith('color(srgb');
    return { r: srgb ? n[0] * 255 : n[0], g: srgb ? n[1] * 255 : n[1], b: srgb ? n[2] * 255 : n[2], a: n.length > 3 ? n[3] : 1 };
  };
  const blend = (top, under) => ({ r: top.r * top.a + under.r * (1 - top.a), g: top.g * top.a + under.g * (1 - top.a), b: top.b * top.a + under.b * (1 - top.a), a: 1 });
  const bgOf = (el) => {
    const layers = [];
    for (let e = el; e; e = e.parentElement) { const c = parse(getComputedStyle(e).backgroundColor); if (c.a > 0) layers.push(c); if (c.a >= 1) break; }
    return layers.reverse().reduce((under, c) => blend(c, under), { r: 255, g: 255, b: 255, a: 1 });
  };
  const lum = ({ r: x, g, b }) => [x, g, b].map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }).reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
  const ratio = (el) => { const bg = bgOf(el); const fg = blend(parse(getComputedStyle(el).color), bg); const [x, y] = [lum(fg), lum(bg)].sort((p, q) => q - p); return Math.round(((x + 0.05) / (y + 0.05)) * 100) / 100; };
  const blocks = [...view.querySelectorAll('.tiles, .tile, .fold, .fold__btn, .page-search, .page-search__field, .page-search__tools, .page-search__hits, .help-hits, .legend-box, .doc-toc, .fn-filter, .fn-row, .fn-cell, .fn-head')].filter(shown);
  const out = blocks.filter(el => r(el).right > right + 1 || r(el).left < r(view).left - 1).map(name);
  const cut = [...view.querySelectorAll('.tile, .tile__title, .tile__note, .fold__btn, .fold__title, .fold__count, .page-search__tools .btn, .fn-filter .btn, .fn-row__name, .fn-word, .fn-head > span')].filter(shown)
    .filter(el => el.scrollWidth > el.clientWidth + 1).map(el => `${name(el)} (+${el.scrollWidth - el.clientWidth}px)`);
  // Kacheln einer Reihe gleich hoch (kein Flattersatz)
  const rows = new Map();
  for (const tile of [...view.querySelectorAll('.tiles > .tile')].filter(shown)) { const k = Math.round(r(tile).top); rows.set(k, [...(rows.get(k) || []), Math.round(r(tile).height)]); }
  const ragged = [...rows.values()].filter(hs => Math.max(...hs) - Math.min(...hs) > 1).map(hs => hs.join('/'));
  // jede Reihe voll: keine Kachel bleibt allein vor einer Lücke stehen (der Rest füllt die letzte Reihe)
  const tilesBox = view.querySelector('.tiles');
  const rowRight = new Map();
  for (const tile of [...view.querySelectorAll('.tiles > .tile')].filter(shown)) { const k = Math.round(r(tile).top); rowRight.set(k, Math.max(rowRight.get(k) || 0, r(tile).right)); }
  const openRows = tilesBox ? [...rowRight.values()].filter(x => r(tilesBox).right - x > 2).length : 0;
  const folds = [...view.querySelectorAll('.fold')];
  const openFolds = folds.filter(f => f.classList.contains('fold--open'));
  // zugeklappt heißt: der Inhalt nimmt keinen Platz ein und ist nicht zu sehen
  const leak = folds.filter(f => !f.classList.contains('fold--open')).filter(f => { const b = f.querySelector(':scope > .fold__body'); return r(b).height > 1; }).map(name);
  const heads = [...view.querySelectorAll('.fold__btn')].filter(shown);
  const input = view.querySelector('[data-role="page-search"] input');
  const texts = [...view.querySelectorAll('.fold__title, .fold__count, .tile__title, .tile__value, .tile__note, .page-search__hits, mark.search-mark, .help-hits__where, .help-hits__text, .fn-row__name, .fn-row__text, .fn-word, .fn-cell__col, .fn-filter .btn, .fn-group__text')].filter(shown);
  const dim = texts.map(el => [ratio(el), name(el)]).filter(([c]) => c < 4.5).map(([c, n]) => `${n} ${c}:1`);
  return { sw: document.documentElement.scrollWidth, out, cut, ragged, openRows, tileRows: rowRight.size, folds: folds.length, open: openFolds.length, leak,
    headMin: heads.length ? Math.min(...heads.map(h => Math.round(r(h).height))) : 0, tiles: [...view.querySelectorAll('.tiles > .tile')].filter(shown).length,
    input: input ? Math.round(r(input).height) : 0, inputWidth: input ? Math.round(r(input).width) : 0, barWidth: input ? Math.round(r(input.closest('.page-search')).width) : 0, inputTop: input ? Math.round(r(input).top) : -1, firstFoldTop: folds.length ? Math.round(r(folds[0]).top) : -1, dim,
    details: [...view.querySelectorAll('details')].filter(d => d.open).length };
}

let browser = null;
try {
  let up = false;
  for (let i = 0; i < 100 && !up; i++) { try { up = (await fetch(BASE + 'api.php/api/health')).ok; } catch { await new Promise(r => setTimeout(r, 100)); } }
  ok('Testserver läuft', up);
  ok('ET_HELP_LAYOUT_ONLY nennt nur bekannte Teile', ONLY.every(p => PARTS.includes(p)), ONLY.join(','));
  await api('POST', '/api/demo/import', { force: true, persona: 'mieterin' });
  await api('PATCH', '/api/settings', { language: 'de', weather_auto_fill: false, ui_level: 'expert' });
  browser = await pw[ENGINE].launch();
  console.log(`  Browser: ${ENGINE} ${browser.version()}`);

  const newPage = async (width, theme = 'light') => {
    const mobile = width < 900;
    const ctx = await browser.newContext({ viewport: { width, height: mobile ? 844 : 900 }, isMobile: mobile && ENGINE === 'chromium', hasTouch: mobile, deviceScaleFactor: 1, locale: 'de-DE',
      colorScheme: theme, serviceWorkers: 'block' });
    await ctx.addInitScript((th) => { const set = () => document.documentElement.setAttribute('data-theme', th); set(); document.addEventListener('DOMContentLoaded', set); }, theme);
    return { ctx, page: await ctx.newPage() };
  };
  const READY = { '#/help': '#view [data-role="setup"] .setup-list, #view [data-role="setup"] .infobox', [LONG]: '#view .doc-body .fold', '#/help/map': '#view [data-role="map-main-figure"] svg',
    '#/help/functions': '#view .fn-row' };
  const goto = async (page, route, sel = READY[route.split('?')[0]]) => {
    await page.goto(BASE + route);
    const there = await page.waitForSelector(sel, { state: 'attached', timeout: 20000 }).then(() => true, () => false);
    await page.waitForTimeout(150);
    return there;
  };
  const inView = (page, sel) => page.evaluate((s) => {
    const el = document.querySelector(s);
    if (!el) return false;
    const b = el.getBoundingClientRect();
    return b.height >= 0 && b.bottom > 0 && b.top < window.innerHeight && getComputedStyle(el).visibility !== 'hidden' && !el.closest('[hidden]');
  }, sel);

  // H1 — Layout
  for (const width of part('H1') ? WIDTHS : []) {
    for (const theme of THEMES) {
      const { ctx, page } = await newPage(width, theme);
      for (const route of ['#/help', LONG, '#/help/map', '#/help/functions']) {
        const label = `${width}px ${theme} ${route}`;
        const there = await goto(page, route);
        ok(`${label}: Ansicht da`, there);
        if (!there) continue;
        let m = await page.evaluate(measure);
        const folds = route !== '#/help/map';
        ok(`${label}: beim Öffnen alles zugeklappt, der Inhalt nimmt keinen Platz ein`, (folds ? m.folds >= 6 && m.open === 0 : m.details <= 1) && m.leak.length === 0, JSON.stringify({ folds: m.folds, open: m.open, details: m.details, leak: m.leak }));
        ok(`${label}: kein Querscrollen, nichts ragt aus der Ansicht, kein Text abgeschnitten`, m.sw <= width && m.out.length === 0 && m.cut.length === 0, JSON.stringify({ sw: m.sw, out: m.out, cut: m.cut }));
        ok(`${label}: Suche oben, über dem ersten Abschnitt; Feld und Köpfe groß genug (36 px, schmal 44 px)`, m.input >= (width < 900 ? 44 : 36) && (!folds || (m.inputTop < m.firstFoldTop && m.headMin >= 44)),
          JSON.stringify({ input: m.input, inputTop: m.inputTop, firstFoldTop: m.firstFoldTop, headMin: m.headMin }));
        ok(`${label}: Suchfeld schmal über die ganze Breite, breit höchstens 360 px`, width < 640 ? m.inputWidth >= m.barWidth - 1 : m.inputWidth >= 220 && m.inputWidth <= 360,
          JSON.stringify({ inputWidth: m.inputWidth, barWidth: m.barWidth }));
        ok(`${label}: Schrift lesbar (mindestens 4,5:1)`, m.dim.length === 0, m.dim.join('; '));
        if (route === '#/help') ok(`${label}: sieben Kacheln, je Reihe gleich hoch, jede Reihe voll (keine Lücke am Ende)`, m.tiles === 7 && m.ragged.length === 0 && m.openRows === 0 && (width < 600 || m.tileRows < m.tiles),
          JSON.stringify({ tiles: m.tiles, ragged: m.ragged, openRows: m.openRows, tileRows: m.tileRows }));
        if (route === '#/help/functions') {
          ok(`${label}: drei Kacheln mit Summen, je Reihe gleich hoch, jede Reihe voll`, m.tiles === 3 && m.ragged.length === 0 && m.openRows === 0 && (width < 600 || m.tileRows === 1),
            JSON.stringify({ tiles: m.tiles, ragged: m.ragged, openRows: m.openRows, tileRows: m.tileRows }));
          // eine Gruppe auf: ab 880 px Breite der Liste vier Spalten mit Kopfzeile, darunter die Spalte als Wort vor jeder Zelle
          await page.evaluate(() => document.querySelector('#view .fn-group .fold__btn').click());
          await page.waitForTimeout(120);
          const g = await page.evaluate(() => {
            const row = document.querySelector('#view .fn-group.fold--open .fn-row');
            const r = (el) => el.getBoundingClientRect();
            const cells = [...row.querySelectorAll('.fn-cell')];
            const head = document.querySelector('#view .fn-group.fold--open .fn-head');
            return { wide: r(document.querySelector('#view .fn-list')).width >= 880, sideBySide: r(cells[0]).top === r(cells[1]).top && r(cells[0]).left > r(row.querySelector('.fn-row__main')).right - 1,
              head: getComputedStyle(head).display !== 'none', label: r(cells[0].querySelector('.fn-cell__col')).width > 20,
              tap: Math.round(r(row.querySelector('.fn-cell__more > summary, .fn-cell__fixed')).height) };
          });
          ok(`${label}: Zeile ${g.wide ? 'in vier Spalten mit Kopfzeile' : 'untereinander, die Spalte als Wort vor jeder Zelle'}, Zeichen groß genug zum Antippen`,
            g.sideBySide === g.wide && g.head === g.wide && g.label === !g.wide && g.tap >= 32, JSON.stringify(g));
          // Filter: Zeilen ohne Haken in der gewählten Spalte sind weg (die Regel steht im CSS)
          await page.click('#view [data-role="fn-filter"] [data-filter="ha"]');
          await page.waitForTimeout(80);
          const f = await page.evaluate(() => {
            const rows = [...document.querySelectorAll('#view .fn-group.fold--open .fn-row')];
            const shown = (r) => getComputedStyle(r).display !== 'none';
            return { with: rows.filter(r => r.dataset.ha === '1').every(shown), without: rows.filter(r => r.dataset.ha === '0').some(shown), n: rows.length,
              pressed: getComputedStyle(document.querySelector('#view [data-filter="ha"]')).backgroundColor !== getComputedStyle(document.querySelector('#view [data-filter="ai"]')).backgroundColor };
          });
          await page.click('#view [data-role="fn-filter"] [data-filter="all"]');
          ok(`${label}: Filter „nur mit Home Assistant“ zeigt nur Zeilen mit Haken, der gewählte Knopf ist gefüllt`, f.with && !f.without && f.n >= 3 && f.pressed, JSON.stringify(f));
        }
        // alles aufgeklappt (lange Handbuchseite: die ersten vier Abschnitte, sonst lädt sie alle Bilder)
        if (route === LONG) await page.evaluate(() => [...document.querySelectorAll('#view .doc-body > .fold')].slice(0, 4).forEach(f => f.querySelector('.fold__btn').click()));
        else await page.click('#view [data-act="fold-open-all"]');
        await page.waitForTimeout(200);
        m = await page.evaluate(measure);
        ok(`${label} aufgeklappt: offen, kein Querscrollen, nichts ragt hinaus, kein Text abgeschnitten, lesbar`,
          (folds ? m.open >= 4 : m.details >= 6) && m.sw <= width && m.out.length === 0 && m.cut.length === 0 && m.dim.length === 0, JSON.stringify({ open: m.open, details: m.details, sw: m.sw, out: m.out, cut: m.cut, dim: m.dim }));
        // Suche mit Treffern: Zeile und Markierung im Raster
        await page.fill('#view [data-role="page-search"] input', 'Strom');
        await page.waitForTimeout(route === '#/help' ? 900 : 200);
        m = await page.evaluate(measure);
        ok(`${label} mit Suche: Trefferzeile und Markierungen lesbar, nichts ragt hinaus`, m.sw <= width && m.out.length === 0 && m.dim.length === 0, JSON.stringify({ sw: m.sw, out: m.out, dim: m.dim }));
      }
      await ctx.close();
    }
  }

  // H2 — Tastatur und Vorleser
  if (part('H2')) {
    const { ctx, page } = await newPage(1280);
    ok('H2 Hilfe da', await goto(page, '#/help'));
    await page.focus('#view [data-role="tile-terms"]');
    // Safari geht mit Tab nur durch Felder, mit Wahltaste+Tab durch alles (Voreinstellung von macOS)
    await page.keyboard.press(ENGINE === 'webkit' ? 'Alt+Tab' : 'Tab');
    const f1 = await page.evaluate(() => {
      const a = document.activeElement; const cs = getComputedStyle(a); const fold = a.closest('.fold');
      return { tag: a.tagName, cls: a.className, head: a.matches('.fold__btn') && fold?.dataset.fold === 'setup', visible: a.matches(':focus-visible'), outline: cs.outlineStyle !== 'none' && parseFloat(cs.outlineWidth) >= 2,
        inside: !!fold && a.getBoundingClientRect().right <= fold.getBoundingClientRect().right + 1 };
    });
    ok('H2 Tab nach den Kacheln erreicht den Kopf des ersten Abschnitts, der Fokus ist sichtbar (Ring ab 2 px)', f1.head && f1.visible && f1.outline && f1.inside, JSON.stringify(f1));
    const st = () => page.evaluate(() => {
      const a = document.activeElement; const body = document.getElementById(a.getAttribute('aria-controls') || '');
      return { head: a.matches('.fold__btn'), exp: a.getAttribute('aria-expanded'), h: body ? Math.round(body.getBoundingClientRect().height) : -1, hidden: body?.getAttribute('hidden') ?? 'ohne' };
    });
    await page.keyboard.press('Enter');
    await page.waitForTimeout(80);
    const s1 = await st();
    ok('H2 Enter klappt auf: aria-expanded „true“, Inhalt sichtbar, Fokus bleibt am Kopf', s1.head && s1.exp === 'true' && s1.h > 20 && s1.hidden === 'ohne', JSON.stringify(s1));
    await page.keyboard.press(' ');
    await page.waitForTimeout(80);
    const s2 = await st();
    ok('H2 Leertaste klappt zu: aria-expanded „false“, Inhalt weg (bleibt im DOM), Fokus bleibt', s2.head && s2.exp === 'false' && s2.h <= 1 && s2.hidden !== 'ohne', JSON.stringify(s2));
    await page.keyboard.press(' ');
    await page.waitForTimeout(80);
    const tree = await page.locator('#view [data-fold="setup"]').ariaSnapshot().catch(e => `Fehler: ${e.message}`);
    ok('H2 Baum für Hilfstechnik: Überschrift der Ebene 2 mit einem Knopf „aufgeklappt“ darin', /heading "[^"]*Erste Schritte[^"]*" \[level=2\]/.test(tree) && /button "[^"]*Erste Schritte[^"]*" \[expanded\]/.test(tree), tree.slice(0, 200).replace(/\n/g, ' | '));
    await page.keyboard.press('Enter');
    await page.waitForTimeout(80);
    const tree2 = await page.locator('#view [data-fold="setup"]').ariaSnapshot().catch(e => `Fehler: ${e.message}`);
    ok('H2 … zugeklappt: Knopf ohne „aufgeklappt“, der Inhalt steht nicht im Baum', /button "[^"]*Erste Schritte[^"]*"(?! \[expanded\])/.test(tree2) && !/\[expanded\]/.test(tree2) && !/list|link/.test(tree2), tree2.slice(0, 200).replace(/\n/g, ' | '));
    // Suchfeld: benannt, Enter springt
    const field = await page.evaluate(() => { const i = document.querySelector('#view [data-role="page-search"] input'); return { label: i.labels?.[0]?.textContent.trim(), type: i.type }; });
    ok('H2 Suchfeld mit Namen für Vorleser', field.type === 'search' && field.label === 'Hilfe und Handbuch durchsuchen', JSON.stringify(field));
    await ctx.close();
  }

  // H3 — Sprünge
  if (part('H3')) {
    const { ctx, page } = await newPage(390);
    ok('H3 Stufen da', await goto(page, '#/help/doc/referenz/stufen.md?h=level-el-notice', '#view .doc-body .fold'));
    await page.waitForTimeout(250);
    const a = await page.evaluate(() => { const el = document.getElementById('d-level-el-notice'); const f = el?.closest('.fold'); return { open: !!f?.classList.contains('fold--open'), others: document.querySelectorAll('#view .doc-body > .fold.fold--open').length }; });
    ok('H3 ?h= in eine Tabellenzeile: ihr Abschnitt ist offen (nur er), das Ziel im Bild', a.open && a.others === 1 && await inView(page, '#d-level-el-notice'), JSON.stringify(a));
    // Verweis zwischen Seiten: ein Link im Text auf eine Marke einer anderen Seite
    await goto(page, '#/help/doc/anleitungen/anwendungsfaelle.md?h=case-heat', '#view .doc-body .fold');
    await page.waitForTimeout(250);
    ok('H3 ?h= auf die Marke vor einer Überschrift: Abschnitt offen, Überschrift im Bild', await page.evaluate(() => !!document.getElementById('d-case-heat')?.closest('.fold')?.classList.contains('fold--open'))
      && await inView(page, '#d-case-heat'));
    const toc = await page.evaluate(() => {
      const d = document.querySelector('#view .doc-toc'); d.open = true;
      const link = [...d.querySelectorAll('a')].find(x => !document.getElementById('d-' + new URLSearchParams(x.getAttribute('href').split('?')[1]).get('h'))?.closest('.fold')?.classList.contains('fold--open'));
      link.click();
      const id = 'd-' + new URLSearchParams(link.getAttribute('href').split('?')[1]).get('h');
      return { id, open: !!document.getElementById(id)?.closest('.fold')?.classList.contains('fold--open') };
    });
    await page.waitForTimeout(150);
    ok('H3 Inhaltsverzeichnis: der Sprung öffnet den Abschnitt und bringt ihn ins Bild', toc.open && await inView(page, `#${toc.id}`), JSON.stringify(toc));
    await goto(page, '#/help?term=hdd', '#view #g-hdd');
    await page.waitForTimeout(250);
    ok('H3 ?term=hdd: „Begriffe“ offen, der Begriff im Bild und hervorgehoben', await page.evaluate(() => !!document.querySelector('#g-hdd.glossary-list__item--focus')?.closest('.fold')?.classList.contains('fold--open'))
      && await inView(page, '#g-hdd'));
    await goto(page, '#/help?section=setup');
    await page.waitForTimeout(250);
    ok('H3 ?section=setup: „Erste Schritte“ offen, die Liste im Bild', await page.evaluate(() => !!document.getElementById('help-setup')?.closest('.fold')?.classList.contains('fold--open')) && await inView(page, '#view [data-role="setup"]'));
    await ctx.close();
  }

  // H4 — Suche
  if (part('H4')) {
    const { ctx, page } = await newPage(1280);
    ok('H4 Handbuchseite da', await goto(page, LONG));
    await page.fill('#view [data-role="page-search"] input', 'Zählertausch');
    await page.waitForTimeout(200);
    const s = await page.evaluate(() => {
      const folds = [...document.querySelectorAll('#view .doc-body > .fold')];
      const marks = [...document.querySelectorAll('#view mark.search-mark')];
      return { marks: marks.length, hitOpen: folds.filter(f => f.querySelector('mark')).every(f => f.classList.contains('fold--open') && f.classList.contains('fold--hit')), hitFolds: folds.filter(f => f.querySelector('mark')).length,
        restClosed: folds.filter(f => !f.querySelector('mark')).every(f => !f.classList.contains('fold--open')), n: folds.length, shown: marks.filter(m => m.getBoundingClientRect().height > 0).length,
        line: document.querySelector('#view [data-role="search-hits"]').textContent.trim() };
    });
    ok('H4 Suche auf der Seite: Fundstellen markiert und zu sehen, ihre Abschnitte offen und hervorgehoben, die anderen zu', s.marks >= 3 && s.shown === s.marks && s.hitOpen && s.restClosed && s.hitFolds >= 1 && s.hitFolds < s.n, JSON.stringify(s));
    ok('H4 … Zeile nennt Treffer und Abschnitte', new RegExp(`^${s.marks} Treffer in ${s.hitFolds} Abschnitt(en)?\\. Enter springt`).test(s.line), s.line);
    await page.press('#view [data-role="page-search"] input', 'Enter');
    await page.waitForTimeout(200);
    ok('H4 Enter: die erste Fundstelle ist die aktuelle und im Bild', await inView(page, '#view mark.search-mark--current'));
    await page.fill('#view [data-role="page-search"] input', '');
    await page.waitForTimeout(150);
    ok('H4 Leeren: keine Markierung, alle Abschnitte wieder zu', await page.evaluate(() => !document.querySelector('#view mark.search-mark') && !document.querySelector('#view .fold.fold--open')));

    ok('H4 Hilfe da', await goto(page, '#/help'));
    await page.fill('#view [data-role="search"]', 'Zählertausch');
    const got = await page.waitForSelector('#view [data-role="doc-hits"] .help-hits__item a', { timeout: 30000 }).then(() => true, () => false);
    ok('H4 Suche von der Startseite über das Handbuch: Fundstellen erscheinen unter der Suche', got);
    if (got) {
      const first = await page.evaluate(() => { const a = [...document.querySelectorAll('#view .help-hits__item a')].find(x => x.getAttribute('href').includes('?h=')); return { href: a.getAttribute('href'), text: a.textContent.trim().replace(/\s+/g, ' ').slice(0, 80) }; });
      await page.click(`#view .help-hits__item a[href="${first.href}"]`);
      await page.waitForSelector('#view .doc-body mark.search-mark', { timeout: 20000 }).catch(() => {});
      await page.waitForTimeout(300);
      const h = new URLSearchParams(first.href.split('?')[1]).get('h');
      const r = await page.evaluate((id) => {
        const el = document.getElementById('d-' + id); const f = el?.closest('.fold');
        return { there: !!el, open: !f || f.classList.contains('fold--open'), marks: document.querySelectorAll('#view .doc-body mark.search-mark').length, value: document.querySelector('#view [data-role="page-search"] input')?.value };
      }, h);
      ok('H4 … ein Klick führt in den Abschnitt der Fundstelle: offen, im Bild, der Begriff markiert und im Suchfeld', r.there && r.open && r.marks >= 1 && r.value === 'Zählertausch' && await inView(page, `#d-${h}`), `${first.href} ${JSON.stringify(r)}`);
    }
    await ctx.close();
  }

  // H5 — Druck
  if (part('H5')) {
    const { ctx, page } = await newPage(1280);
    ok('H5 Handbuchseite da', await goto(page, LONG));
    const look = () => page.evaluate(() => {
      const r = (el) => el.getBoundingClientRect();
      const folds = [...document.querySelectorAll('#view .doc-body > .fold')];
      const bodies = folds.map(f => f.querySelector(':scope > .fold__body'));
      const vis = (el) => !!el && r(el).height > 0 && getComputedStyle(el).display !== 'none';
      return { n: folds.length, bodies: bodies.filter(b => r(b).height > 20 && getComputedStyle(b).display !== 'none' && getComputedStyle(b).contentVisibility !== 'hidden').length,
        heads: folds.filter(f => vis(f.querySelector('.fold__btn')) && f.querySelector('.fold__title').textContent.trim()).length, arrows: folds.filter(f => vis(f.querySelector('.fold__arrow'))).length,
        search: vis(document.querySelector('#view [data-role="page-search"]')), classOpen: folds.filter(f => f.classList.contains('fold--open')).length };
    });
    const screen = await look();
    await page.emulateMedia({ media: 'print' });
    await page.waitForTimeout(200);
    const paper = await look();
    ok('H5 Druck (@media print): jeder Abschnitt offen, jede Überschrift da, Suchleiste und Pfeile weg', screen.bodies === 0 && paper.n === screen.n && paper.bodies === paper.n && paper.heads === paper.n && paper.arrows === 0 && !paper.search
      && screen.search && screen.arrows === screen.n, JSON.stringify({ screen, paper }));
    await page.emulateMedia({ media: 'screen' });
    await page.waitForTimeout(150);
    const back = await look();
    ok('H5 … zurück am Bildschirm wieder zugeklappt', back.bodies === 0 && back.classOpen === 0 && back.search, JSON.stringify(back));
    // der Weg über den Druckdialog (beforeprint/afterprint) für alles, was <details> ist: die Stationen der Karte
    ok('H5 Karte da', await goto(page, '#/help/map'));
    const d0 = await page.evaluate(() => document.querySelectorAll('#view details.map-station[open]').length);
    await page.evaluate(() => window.dispatchEvent(new Event('beforeprint')));
    const d1 = await page.evaluate(() => [document.querySelectorAll('#view details.map-station[open]').length, document.querySelectorAll('#view details.map-station').length]);
    await page.evaluate(() => window.dispatchEvent(new Event('afterprint')));
    const d2 = await page.evaluate(() => document.querySelectorAll('#view details.map-station[open]').length);
    ok('H5 Druckdialog: alle Stationen der Karte offen, danach wie vorher', d1[0] === d1[1] && d1[1] === 6 && d2 === d0 && d0 <= 1, JSON.stringify({ d0, d1, d2 }));
    await ctx.close();
  }

  // H6 — was der Browser selbst leistet (Ausgabe für den Bericht; zugesichert wird nur, was die App festlegt)
  if (part('H6')) {
    const { ctx, page } = await newPage(1280);
    ok('H6 Handbuchseite da', await goto(page, LONG));
    const cap = await page.evaluate(() => {
      const fold = [...document.querySelectorAll('#view .doc-body > .fold')][2];
      const body = fold.querySelector(':scope > .fold__body');
      const cs = getComputedStyle(body);
      const word = (body.textContent.match(/[A-Za-zÄÖÜäöüß]{9,}/) || [''])[0];
      const out = { untilFound: 'onbeforematch' in document.documentElement, attr: body.getAttribute('hidden'), display: cs.display, cv: cs.contentVisibility, h: Math.round(body.getBoundingClientRect().height),
        find: typeof window.find === 'function', word };
      if (out.find && word) {
        getSelection().removeAllRanges();
        let found = false;
        try { found = window.find(word, false, false, true); } catch { found = 'Fehler'; }
        out.findFound = found;
        out.findOpened = fold.classList.contains('fold--open');
        out.findAttrGone = !body.hasAttribute('hidden');
      }
      // zum Vergleich ein <details> mit einem Wort, das es sonst nicht gibt
      const d = document.createElement('details');
      d.innerHTML = '<summary>Vergleich</summary><p>Quittenmarmeladenglas</p>';
      document.querySelector('#view .doc-body').append(d);
      getSelection().removeAllRanges();
      try { out.detailsFound = out.find ? window.find('Quittenmarmeladenglas', false, false, true) : null; } catch { out.detailsFound = 'Fehler'; }
      out.detailsOpened = d.open;
      d.remove();
      return out;
    });
    console.log(`  ${ENGINE} ${browser.version()}: hidden="until-found" ${cap.untilFound ? 'bekannt' : 'unbekannt'}; zugeklappter Abschnitt hidden="${cap.attr}", display ${cap.display}, content-visibility ${cap.cv}, Höhe ${cap.h} px; `
      + `window.find in zugeklapptem Abschnitt: ${cap.find ? `gefunden ${cap.findFound}, aufgeklappt ${cap.findOpened}` : 'gibt es nicht'}; window.find im <details>: gefunden ${cap.detailsFound}, aufgeklappt ${cap.detailsOpened}`);
    ok('H6 zugeklappt nimmt der Inhalt keinen Platz ein; die Art folgt der Fähigkeit des Browsers (until-found, sonst hidden)',
      cap.h <= 1 && (cap.untilFound ? cap.attr === 'until-found' && cap.display === 'block' && cap.cv === 'hidden' : cap.attr === '' && cap.display === 'none'), JSON.stringify(cap));
    ok('H6 findet der Browser den Text (beforematch), stimmen Knopf und Klasse', !cap.findAttrGone || cap.findOpened, JSON.stringify(cap));
    await ctx.close();
  }

  // H7 — Bildschirmfotos
  if (part('H7') && SHOTS) {
    for (const width of [1280, 390]) {
      const { ctx, page } = await newPage(width);
      await goto(page, '#/help');
      // die Leiste des Beispielhaushalts läge auf einem Foto der ganzen Seite mitten im Bild
      await page.addStyleTag({ content: '#household-demo-bar, .tabbar { display: none !important; }' });
      await page.screenshot({ path: join(SHOTS, `hilfe-start-${width}-hell.png`), fullPage: true });
      await page.fill('#view [data-role="search"]', 'Abschlag');
      await page.waitForSelector('#view [data-role="doc-hits"] .help-hits__item a', { timeout: 30000 }).catch(() => {});
      await page.waitForTimeout(200);
      await page.screenshot({ path: join(SHOTS, `hilfe-start-suche-${width}-hell.png`), fullPage: true });
      await goto(page, LONG);
      await page.screenshot({ path: join(SHOTS, `handbuch-ansichten-${width}-hell.png`), fullPage: true });
      await page.evaluate(() => document.querySelectorAll('#view .doc-body > .fold')[1].querySelector('.fold__btn').click());
      await page.waitForTimeout(600);
      await page.screenshot({ path: join(SHOTS, `handbuch-ansichten-abschnitt-offen-${width}-hell.png`) });
      await goto(page, '#/help/functions');
      await page.screenshot({ path: join(SHOTS, `funktionsliste-${width}-hell.png`), fullPage: true });
      await page.evaluate(() => { document.querySelectorAll('#view .fn-group .fold__btn')[1].click(); document.querySelector('#view .fn-group:nth-of-type(2) .fn-cell__more > summary')?.click(); });
      await page.waitForTimeout(300);
      await page.evaluate(() => document.querySelector('#view .fn-group.fold--open')?.scrollIntoView({ block: 'start' }));
      await page.screenshot({ path: join(SHOTS, `funktionsliste-gruppe-offen-${width}-hell.png`) });
      await ctx.close();
    }
  }
} catch (e) {
  ok('Lauf ohne Ausnahme', false, e.stack || e.message);
} finally {
  await browser?.close().catch(() => {});
  proc.kill();
  rmSync(dataDir, { recursive: true, force: true });
}
console.log(`\nhelp-layout (${ENGINE}): ${pass} bestanden, ${fail} fehlgeschlagen (${Math.round((Date.now() - started) / 1000)} s)`);
process.exit(fail ? 1 : 0);
