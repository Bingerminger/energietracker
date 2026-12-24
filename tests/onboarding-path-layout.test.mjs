// =====================================================================
// v3.14.0 (Onboarding O7, D8) — Pfadleiste und ⓘ im echten Browser (Layout-Suite des Einstiegs, neben
// tests/onboarding-layout.test.mjs).
//
//   node tests/onboarding-path-layout.test.mjs        (ET_SHOTS=<ordner>: Bildschirmfotos der Schritte zum Ansehen)
//
// Je Sprache (fr, de, nl: die längsten) und Breite (320, 375, 1280 px), je Modus:
//   P1 neues Haus (sechs Stationen), Schritt für Schritt bis „Fertig“; erst ansehen (vier Stationen)
//   P2 Liste „Erste Schritte“ in der Hilfe (Grundlagen → Erfahren → Experte)
//   P3 Ergänzen (fünf Stationen, über „Neu einrichten“ im Fuß der Liste) und Beispielhaushalt wählen (zwei Stationen)
//   P4 (v3.14.0, O8) Hilfe „So richtest du ein“ (#/help/map): je Breite die passende Fassung der Bilder (schmal bis 46rem
//      Container), kein Text eines Bilds über den Rand (echte Schrift, getBBox), Stationen aufgeklappt ohne Überstand,
//      „Du bist hier“ beim Beispielhaushalt, kein Querscrollen
//   P5 (v3.14.0) Meldung über dem Assistenten (nach dem Verlassen des Beispielhaushalts): nicht auf Kopf, × und Fußknöpfen
//   P6 (v3.14.0) Unterfrage Heizquelle: das ⓘ der Legende steht nicht allein in einer Zeile (de 320)
//   P7 (v3.14.0) Wahl des Beispielhaushalts mit der Marke „kommt deinen Antworten am nächsten“ (Miete, Wärmepumpe, erst
//      ansehen) bei 320 px: die Marke bricht um, keine Karte ragt über den Rand, kein Querscrollen
//   P8 (v3.14.0) Wahlkarten (Assistent: `.setup-choice`, Dialog „Beispielhaushalt verlassen“: `.onb-choice`), hell und
//      dunkel: Auswahl und Tastaturfokus sehen verschieden aus (gewählt: getönte Fläche und Rahmen, kein Ring; Fokus: Ring,
//      keine Fläche), Rahmen und Ring mit mindestens 3:1 gegen die Fläche daneben, die Schrift auf der getönten Fläche 4,5:1
//   P9 (v3.14.0) „Anderer Beispielhaushalt“ (Beispielhaushalt geladen): die Marke „geladen“ an derselben Karte wie P7, allein
//      und zusammen mit „kommt deinen Antworten am nächsten“ (so in der öffentlichen Demo, Stufe 2 mit gemerktem Haushalt),
//      je fr, de, nl bei 320 und 390 px: jede Marke ganz da, nicht über den Rand der Karte, keine Karte über den Rand
//   P10 (v3.14.0) Willkommen über der Frage nach der Sprache (Schritt 1 im neuen Haus), fr, de, nl bei 320 und 390 px:
//      ganz da, nichts über den Rand, Fuß im Rahmen, kein Querscrollen
// geprüft: jeder Kurzname steht ganz da (nichts abgeschnitten, keine Auslassungspunkte), die Stationen überlappen
// nicht, die Leiste ragt nicht aus dem Dialog, die Seite scrollt nicht quer; die Fußknöpfe (mit Grafik) ragen nicht
// heraus und brechen höchstens einmal um (gemessen 30.11.: nirgends öfter als ohne Grafik).
// Dazu ⓘ mit der Tastatur (JSDOM kennt kein Enter/Leertaste als Klick): Enter klappt auf, Leertaste zu, Escape klappt
// zu, der Fokus bleibt am Knopf und der Dialog offen.
// JSDOM kennt kein Layout, deshalb Chromium (Playwright). Port: ET_ONB_PATH_PORT (sonst ein freier).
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
const port = Number(process.env.ET_ONB_PATH_PORT) || await freePort();
const dataDir = mkdtempSync(join(tmpdir(), 'et-onb-path-'));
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
const LANGS = ['fr', 'de', 'nl'];
const WIDTHS = [320, 375, 1280];
// v3.14.0 — ET_ONB_PATH_ONLY=P5 (Komma-Liste P1, P23, P4, P5 bis P10): nur diese Teile, etwa für Gegenproben; ohne: alle.
// Ein unbekannter Teil ist ein Fehler (sonst liefe nichts und die Suite wäre grün).
const PARTS = ['P1', 'P23', 'P4', 'P5', 'P6', 'P7', 'P8', 'P9', 'P10'];
const ONLY = String(process.env.ET_ONB_PATH_ONLY || '').split(',').map(s => s.trim()).filter(Boolean);
const part = (p) => !ONLY.length || ONLY.includes(p);

/**
 * Im Browser (P6): Stile einer Wahlkarte. Farben als effektive Werte (Fläche über die Vorfahren gemischt), dazu der
 * Kontrast nach WCAG zwischen zwei Farben.
 */
function choiceLook([cardSel, inputSel]) {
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
  const lum = ({ r, g, b }) => [r, g, b].map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }).reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
  const ratio = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((p, q) => q - p); return Math.round(((x + 0.05) / (y + 0.05)) * 100) / 100; };
  const card = document.querySelector(cardSel);
  if (!card) return { missing: true };
  const cs = getComputedStyle(card);
  const fill = bgOf(card);
  const around = bgOf(card.parentElement);
  const border = blend(parse(cs.borderTopColor), fill);
  const ring = blend(parse(cs.outlineColor), around);
  const muted = card.querySelector('.muted, .small');
  return {
    on: card.className.includes('--on'), focus: !!card.querySelector(`${inputSel}:focus-visible`),
    outline: cs.outlineStyle === 'none' ? 0 : parseFloat(cs.outlineWidth) || 0,
    fill: `${Math.round(fill.r)},${Math.round(fill.g)},${Math.round(fill.b)}`, shadow: cs.boxShadow,
    borderVsFill: ratio(border, fill), borderVsAround: ratio(border, around), ringVsAround: ratio(ring, around),
    text: muted ? ratio(blend(parse(getComputedStyle(muted).color), fill), fill) : 99,
  };
}

/** Im Browser: Maße der Leiste (Assistent oder Liste). */
function measure(sel) {
  const bar = document.querySelector(sel);
  if (!bar) return { missing: true };
  const lis = [...bar.querySelectorAll('[data-station]')];
  const r = (el) => el.getBoundingClientRect();
  const cut = lis.map(li => li.querySelector('.setup-path__name')).filter(n => !n || getComputedStyle(n).display === 'none'
    || n.scrollWidth > n.clientWidth + 1 || r(n).right > r(n.closest('li')).right + 1 || getComputedStyle(n).textOverflow === 'ellipsis')
    .map(n => n?.textContent || '?');
  const overlap = [];
  for (let i = 0; i < lis.length; i++) for (let j = i + 1; j < lis.length; j++) {
    const a = r(lis[i]), b = r(lis[j]);
    if (a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1) overlap.push(`${lis[i].dataset.station}/${lis[j].dataset.station}`);
  }
  const box = bar.closest('.modal') || document.getElementById('view');
  // Fuß des Assistenten (Knöpfe mit Grafik): kein Text ragt heraus, höchstens zwei Zeilen je Knopf
  const foot = [...(bar.closest('.modal')?.querySelectorAll('.modal__foot .btn:not([hidden])') || [])].map(btn => {
    const w = document.createTreeWalker(btn, 4); const rects = []; let t;
    while ((t = w.nextNode())) { if (!t.nodeValue.trim()) continue; const rg = document.createRange(); rg.selectNodeContents(t); rects.push(...rg.getClientRects()); }
    const lines = new Set(rects.filter(x => x.width > 0 && x.height > 8).map(x => Math.round(x.top))).size;
    return { act: btn.dataset.act, lines, over: btn.scrollWidth - btn.clientWidth, out: Math.round(r(btn).right - r(btn.closest('.modal')).right) };
  }).filter(f => f.lines > 2 || f.over > 1 || f.out > 1);
  return { n: lis.length, names: lis.map(li => li.querySelector('.setup-path__name')?.textContent).join(' '), cut, overlap,
    barOver: Math.round(bar.scrollWidth - bar.clientWidth), out: Math.round(r(bar).right - r(box).right), sw: document.documentElement.scrollWidth, foot };
}

let browser = null;
try {
  let up = false;
  for (let i = 0; i < 100 && !up; i++) { try { up = (await fetch(BASE + 'api.php/api/health')).ok; } catch { await new Promise(r => setTimeout(r, 100)); } }
  ok('Testserver läuft', up);
  ok('ET_ONB_PATH_ONLY nennt nur bekannte Teile', ONLY.every(p => PARTS.includes(p)), ONLY.join(','));
  await api('GET', '/api/settings');
  // ET_BROWSER=webkit: dieselbe Prüfung mit WebKit (Safari), von Hand; die CI fährt Chromium
  browser = await (process.env.ET_BROWSER === 'webkit' ? pw.webkit : pw.chromium).launch();

  const step = (page) => page.evaluate(() => document.querySelector('#modal-root [data-role="setup-body"]')?.dataset.step || null);
  const waitStep = (page, want) => page.waitForFunction((w) => document.querySelector('#modal-root [data-role="setup-body"]')?.dataset.step === w, want, { timeout: 15000 })
    .then(() => true, () => false);
  const clickIn = (page, sel) => page.$eval(sel, el => el.click()).then(() => true, () => false);
  const check = async (page, label, sel, lang, width, n) => {
    await page.waitForTimeout(60);
    const m = await page.evaluate(measure, sel);
    ok(`${lang} ${width}px ${label}: Leiste mit ${n} Stationen, jeder Kurzname ganz, nichts überlappt, nichts ragt hinaus, kein Querscrollen; Fußknöpfe höchstens zweizeilig`,
      !m.missing && m.n === n && m.cut.length === 0 && m.overlap.length === 0 && m.barOver <= 0 && m.out <= 1 && m.sw <= width && m.foot.length === 0, JSON.stringify(m));
    if (SHOTS) await (await page.$('#modal-root .modal') || await page.$('#view [data-role="onboarding"]') || page).screenshot({ path: join(SHOTS, `${lang}-${width}-${label.replace(/[^a-z0-9]+/gi, '_')}.png`) }).catch(() => {});
  };
  const newPage = async (width) => {
    const mobile = width < 900;
    const ctx = await browser.newContext({ viewport: { width, height: 760 }, isMobile: mobile, hasTouch: mobile, deviceScaleFactor: 1, serviceWorkers: 'block' });
    return { ctx, page: await ctx.newPage() };
  };

  // P1 — neues Haus: der Assistent kommt von selbst
  for (const lang of part('P1') ? LANGS : []) {
    await api('PATCH', '/api/settings', { language: lang });
    for (const width of WIDTHS) {
      const { ctx, page } = await newPage(width);
      await page.goto(BASE + '#/dashboard');
      ok(`${lang} ${width}px: Assistent öffnet bei „Sprache“`, await waitStep(page, 'region'));
      const answers = { home: 'input[name="setup-home"][value="house"]', utilities: 'input[name="setup-heating"][value="gas"]',
        look: 'input[name="setup-look"][value="setup"]', source: 'input[name="setup-source"][value="none"]' };
      for (let i = 0; i < 8; i++) {
        const st = await step(page);
        await check(page, `neu ${st}`, '#modal-root [data-role="step-bar"]', lang, width, 6);
        if (st === 'home') {
          // ⓘ mit der Tastatur
          const sel = '#modal-root .setup__question [data-info-toggle]';
          await page.focus(sel);
          await page.keyboard.press('Enter');
          const a1 = await page.$eval(sel, b => b.getAttribute('aria-expanded') === 'true' && !document.getElementById(b.getAttribute('aria-controls')).hidden);
          await page.keyboard.press(' ');
          const a2 = await page.$eval(sel, b => b.getAttribute('aria-expanded') === 'false' && document.getElementById(b.getAttribute('aria-controls')).hidden);
          await page.keyboard.press('Enter');
          const body = await page.$eval(sel, b => { const x = document.getElementById(b.getAttribute('aria-controls')).getBoundingClientRect(); return Math.round(x.right); });
          await page.keyboard.press('Escape');
          const a3 = await page.evaluate((s) => { const b = document.querySelector(s); return !!b && b.getAttribute('aria-expanded') === 'false' && document.activeElement === b
            && !!document.querySelector('#modal-root .modal'); }, sel);
          ok(`${lang} ${width}px: ⓘ mit der Tastatur (Enter auf, Leertaste zu, Escape zu, Fokus bleibt, Dialog bleibt), Erklärung ohne Überstand`, a1 && a2 && a3 && body <= width,
            JSON.stringify({ a1, a2, a3, body }));
        }
        if (answers[st]) await clickIn(page, `#modal-root ${answers[st]}`);
        if (st === 'done') break;
        await clickIn(page, '#modal-root [data-act="next"]');
        await page.waitForFunction((prev) => document.querySelector('#modal-root [data-role="setup-body"]')?.dataset.step !== prev, st, { timeout: 15000 }).catch(() => {});
      }
      // zurück per Pfadleiste zu „Ansehen“, dann erst ansehen (vier Stationen)
      await clickIn(page, '#modal-root [data-role="step-bar"] [data-goto="look"]');
      ok(`${lang} ${width}px: erledigte Station antippen führt zurück`, await waitStep(page, 'look'));
      await clickIn(page, '#modal-root input[name="setup-look"][value="see"]');
      await check(page, 'ansehen', '#modal-root [data-role="step-bar"]', lang, width, 4);
      await clickIn(page, '#modal-root [data-act="skip"]');
      await ctx.close();
    }
  }

  // P5 (v3.14.0) — die Meldung nach dem Verlassen des Beispielhaushalts liegt über dem Assistenten, der danach aufgeht
  // (Neuladen mit wartender Meldung, neues Haus): weder auf Kopf und × noch auf den Knöpfen im Fuß; gleich jede Meldung
  // über einem Dialog. Je de und fr, 320 × 568, 390 × 844 und 1280 × 800.
  for (const lang of part('P5') ? ['de', 'fr'] : []) {
    await api('PATCH', '/api/settings', { language: lang });
    for (const [width, height] of [[320, 568], [390, 844], [1280, 800]]) {
      const mobile = width < 900;
      const ctx = await browser.newContext({ viewport: { width, height }, isMobile: mobile, hasTouch: mobile, deviceScaleFactor: 1, serviceWorkers: 'block' });
      const page = await ctx.newPage();
      // die Meldung, wie demo-leave.js sie vor dem Neuladen ablegt (lang, mit Knopf), aus dem Katalog der Sprache
      const cat = await (await fetch(`${BASE}public/locales/${lang}.json`)).json();
      const msg = cat.demoBanner.leftEmptyOwn.replace('{ref}', cat.demoBanner.backupRef.replace('{reason}', cat.settings.backup.reason.demo).replace('{date}', '03.12.26, 00:22'))
        .replace('{place}', cat.settings.page.data.title);
      await page.addInitScript(([m, label]) => {
        if (!sessionStorage.getItem('et-p5')) {
          sessionStorage.setItem('et-p5', '1');
          sessionStorage.setItem('et-flash', JSON.stringify({ message: m, variant: 'success', link: { label, href: '#/settings/data' } }));
        }
      }, [msg, cat.settings.page.data.title]);
      await page.goto(BASE + '#/dashboard');
      const both = await waitStep(page, 'region') && await page.waitForSelector('#toast-stack .toast', { timeout: 10000 }).then(() => true, () => false);
      await page.waitForTimeout(600);   // Einblenden von Blatt (200 ms) und Meldung (160 ms), ein Bild zum Messen
      const m = await page.evaluate(() => {
        const r = (el) => el ? el.getBoundingClientRect() : null;
        const hit = (a, b) => !!(a && b && a.left < b.right - 0.5 && b.left < a.right - 0.5 && a.top < b.bottom - 0.5 && b.top < a.bottom - 0.5);
        const modal = document.querySelector('#modal-root .modal');
        const tr = r(document.querySelector('#toast-stack .toast'));
        const foot = [...(modal?.querySelectorAll('.modal__foot .btn:not([hidden])') || [])].map(r);
        return { head: hit(tr, r(modal?.querySelector('.modal__head'))), close: hit(tr, r(modal?.querySelector('.modal__close'))), foot: foot.some(f => hit(tr, f)),
          inView: !!tr && tr.top >= 0 && tr.bottom <= innerHeight && tr.right <= innerWidth + 0.5, toast: tr && [Math.round(tr.top), Math.round(tr.bottom)],
          headBox: modal && [Math.round(r(modal.querySelector('.modal__head')).top), Math.round(r(modal.querySelector('.modal__head')).bottom)] };
      });
      ok(`${lang} ${width}px P5: Meldung über dem Assistenten verdeckt weder Kopf noch × noch die Knöpfe im Fuß, ganz im Bild`,
        both && !m.head && !m.close && !m.foot && m.inView, JSON.stringify({ both, ...m }));
      if (SHOTS) await page.screenshot({ path: join(SHOTS, `${lang}-${width}-p5-meldung.png`) }).catch(() => {});
      // der Knopf „Daten und Sicherung“ in der Meldung führt dorthin: Der Assistent geht dafür zu, die Sicherungen sind zu sehen
      await clickIn(page, '#toast-stack .toast .toast__action');
      const there = await page.waitForFunction(() => location.hash.startsWith('#/settings/data') && !document.querySelector('#modal-root .modal')
        && !!document.querySelector('#view #snap-list'), null, { timeout: 8000 }).then(() => true, () => false);
      const where = await page.evaluate(() => ({ hash: location.hash, modal: !!document.querySelector('#modal-root .modal'), list: !!document.querySelector('#view #snap-list') }));
      ok(`${lang} ${width}px P5: Knopf in der Meldung führt zu „Daten und Sicherung“, der Assistent geht dafür zu`, there, JSON.stringify(where));
      await ctx.close();
    }
  }

  // P6 (v3.14.0) — Unterfrage Heizquelle (Heizwärme): das ⓘ hinter „Womit wird die Wärme erzeugt? (freiwillig)“ bricht
  // nicht allein in eine eigene Zeile, es steht in der Zeile des letzten Worts. Je fr, de, nl bei 320 und 375 px.
  for (const lang of part('P6') ? LANGS : []) {
    await api('PATCH', '/api/settings', { language: lang });
    for (const width of [320, 375]) {
      const { ctx, page } = await newPage(width);
      await page.goto(BASE + '#/dashboard');
      let shown = await waitStep(page, 'region');
      await clickIn(page, '#modal-root [data-act="next"]');
      shown = shown && await waitStep(page, 'home');
      await clickIn(page, '#modal-root input[name="setup-home"][value="rent"]');
      await clickIn(page, '#modal-root [data-act="next"]');
      shown = shown && await waitStep(page, 'utilities');
      await clickIn(page, '#modal-root input[name="setup-heating"][value="waerme"]');
      shown = shown && await page.waitForSelector('#modal-root [data-role="heat-source"] legend [data-info-toggle]', { timeout: 5000 }).then(() => true, () => false);
      await page.waitForTimeout(60);
      const legendAt = (sel) => page.evaluate((s) => {
        const legend = document.querySelector(s);
        const btn = legend?.querySelector('[data-info-toggle]');
        if (!btn) return { missing: true };
        // Zeilen des Texts vor dem ⓘ (Frage und „(freiwillig)“)
        const w = document.createTreeWalker(legend, 4); const rects = []; let n;
        while ((n = w.nextNode())) { if (!n.nodeValue.trim() || btn.contains(n)) continue; const rg = document.createRange(); rg.selectNodeContents(n); rects.push(...[...rg.getClientRects()].filter(x => x.width > 0)); }
        const last = rects.reduce((a, b) => (b.bottom > a.bottom || (b.bottom === a.bottom && b.right > a.right) ? b : a), rects[0]);
        const b = btn.getBoundingClientRect();
        const mid = (b.top + b.bottom) / 2;
        return { lines: new Set(rects.map(x => Math.round(x.top))).size, alone: !(mid >= last.top - 1 && mid <= last.bottom + 1), btn: [Math.round(b.left), Math.round(b.top)],
          last: [Math.round(last.right), Math.round(last.top)], out: Math.round(b.right - legend.closest('.modal').getBoundingClientRect().right), sw: document.documentElement.scrollWidth };
      }, sel);
      const m = await legendAt('#modal-root [data-role="heat-source"] legend');
      ok(`${lang} ${width}px P6: Unterfrage Heizquelle, das ⓘ steht in der Zeile des letzten Worts (nicht allein), nichts ragt hinaus`,
        shown && !m.missing && !m.alone && m.out <= 1 && m.sw <= width, JSON.stringify({ shown, ...m }));
      if (SHOTS) await (await page.$('#modal-root [data-role="heat-source"]') || page).screenshot({ path: join(SHOTS, `${lang}-${width}-p6-heizquelle.png`) }).catch(() => {});
      // dieselbe Bauart: Tank bei Heizöl (Legende mit „(freiwillig)“ und ⓘ)
      await clickIn(page, '#modal-root input[name="setup-heating"][value="heizoel"]');
      const tankShown = await page.waitForSelector('#modal-root [data-tank="heizoel"] legend [data-info-toggle]', { timeout: 5000 }).then(() => true, () => false);
      const mt = await legendAt('#modal-root [data-tank="heizoel"] legend');
      ok(`${lang} ${width}px P6: Tank Heizöl, das ⓘ steht in der Zeile des letzten Worts (nicht allein), nichts ragt hinaus`,
        tankShown && !mt.missing && !mt.alone && mt.out <= 1 && mt.sw <= width, JSON.stringify({ tankShown, ...mt }));
      await clickIn(page, '#modal-root [data-act="skip"]');
      await ctx.close();
    }
  }

  // P7 (v3.14.0) — Wahl des Beispielhaushalts mit „kommt deinen Antworten am nächsten“ (zur Miete mit Wärmepumpe, erst
  // ansehen): bei 320 px bricht die Marke um, keine Karte ragt über den Rand. P8 an derselben Wahl (de, 375 px): Auswahl
  // und Fokus der Wahlkarten, hell und dunkel.
  const look = (page, card, input) => page.evaluate(choiceLook, [card, input]);
  /** P8: gewählt, nicht gewählt, nicht gewählt mit Tastaturfokus — je Thema; `focusSel` fokussiert eine nicht gewählte Karte. */
  const p8 = async (page, label, cardSel, onCls, inputSel) => {
    for (const theme of ['light', 'dark']) {
      await page.evaluate((th) => { document.documentElement.setAttribute('data-theme', th); document.activeElement?.blur?.(); }, theme);
      await page.waitForTimeout(60);
      const sel = await look(page, `${cardSel}.${onCls}`, inputSel);
      const base = await look(page, `${cardSel}:not(.${onCls})`, inputSel);
      await page.keyboard.press('Shift');   // Tastatur: der Fokus danach zeigt sich (:focus-visible)
      await page.evaluate(([c, on, i]) => document.querySelector(`${c}:not(.${on}) ${i}`)?.focus(), [cardSel, onCls, inputSel]);
      const foc = await look(page, `${cardSel}:not(.${onCls})`, inputSel);
      ok(`${label} ${theme}: Auswahl und Fokus verschieden (gewählt: Fläche und Rahmen ohne Ring; Fokus: Ring ohne Fläche), Rahmen und Ring ≥ 3:1, Schrift auf der Fläche ≥ 4,5:1`,
        !sel.missing && !base.missing && sel.on && sel.outline === 0 && sel.fill !== base.fill && sel.borderVsFill >= 3 && sel.borderVsAround >= 3 && sel.text >= 4.5
        && foc.focus && foc.outline >= 2 && foc.fill === base.fill && foc.ringVsAround >= 3, JSON.stringify({ sel, base, foc }));
    }
  };
  for (const lang of part('P7') || part('P8') ? LANGS : []) {
    await api('PATCH', '/api/settings', { language: lang });
    for (const width of [320, 375]) {
      if (width === 375 && lang !== 'de') continue;
      if (width === 320 && !part('P7')) continue;
      const { ctx, page } = await newPage(width);
      await page.goto(BASE + '#/dashboard');
      ok(`${lang} ${width}px: P7 Assistent öffnet bei „Sprache“`, await waitStep(page, 'region'));
      const go = async (sel) => { const st = await step(page); if (sel) await clickIn(page, `#modal-root ${sel}`); await clickIn(page, '#modal-root [data-act="next"]');
        await page.waitForFunction((prev) => document.querySelector('#modal-root [data-role="setup-body"]')?.dataset.step !== prev, st, { timeout: 15000 }).catch(() => {}); };
      await go(null);
      await go('input[name="setup-home"][value="rent"]');
      await go('input[name="setup-heating"][value="heat_pump"]');
      await go('input[name="setup-look"][value="see"]');
      const at = await waitStep(page, 'household');
      await page.waitForTimeout(120);
      const m = at ? await page.evaluate(() => {
        const body = document.querySelector('#modal-root .modal__body').getBoundingClientRect();
        const badge = document.querySelector('#modal-root [data-role="household-match"]');
        const out = [...document.querySelectorAll('#modal-root .setup-choice')].map(c => Math.round(c.getBoundingClientRect().right - body.right)).filter(x => x > 0);
        return { badge: badge?.textContent || '', badgeOver: badge ? badge.scrollWidth - badge.clientWidth : -1,
          badgeOut: badge ? Math.round(badge.getBoundingClientRect().right - badge.closest('.setup-choice').getBoundingClientRect().right) : 0, out, sw: document.documentElement.scrollWidth };
      }) : { missing: true };
      if (part('P7')) ok(`${lang} ${width}px: P7 Wahl des Beispielhaushalts mit „am nächsten“: Marke bricht um, keine Karte über den Rand, kein Querscrollen`,
        at && !m.missing && !!m.badge && m.badgeOver <= 1 && m.badgeOut <= 0 && m.out.length === 0 && m.sw <= width, JSON.stringify(m));
      if (part('P8') && at && width === 375) await p8(page, `${lang} ${width}px: P8 Wahlkarten im Assistenten`, '#modal-root .setup-choice', 'setup-choice--on', 'input');
      await ctx.close();
    }
  }

  // P10 (v3.14.0) — Willkommen über der Frage nach der Sprache (Schritt 1 im neuen Haus): ganz da, nichts über den Rand des
  // Dialogs, die Knöpfe im Fuß im Rahmen, kein Querscrollen. Je fr, de, nl bei 320 und 390 px.
  for (const lang of part('P10') ? LANGS : []) {
    await api('PATCH', '/api/settings', { language: lang });
    for (const width of [320, 390]) {
      const { ctx, page } = await newPage(width);
      await page.goto(BASE + '#/dashboard');
      const at = await waitStep(page, 'region');
      await page.waitForTimeout(120);
      const m = at ? await page.evaluate(() => {
        const r = (el) => el.getBoundingClientRect();
        const modal = document.querySelector('#modal-root .modal');
        const w = modal?.querySelector('[data-role="setup-welcome"]');
        const q = modal?.querySelector('.setup__question');
        const foot = [...(modal?.querySelectorAll('.modal__foot .btn:not([hidden])') || [])]
          .map(b => ({ l: Math.round(r(b).left - r(modal).left), rr: Math.round(r(modal).right - r(b).right) })).filter(x => x.l < 0 || x.rr < 0);
        return { welcome: !!w && r(w).height > 0 && getComputedStyle(w).display !== 'none', over: w ? w.scrollWidth - w.clientWidth : -1,
          out: w ? Math.round(r(w).right - r(modal).right) : 0, above: !!w && !!q && r(w).bottom <= r(q).top + 1, foot,
          sw: document.documentElement.scrollWidth };
      }) : { missing: true };
      ok(`${lang} ${width}px: P10 Schritt 1 mit Willkommen über der Frage, nichts über den Rand, Fuß im Rahmen, kein Querscrollen`,
        at && !m.missing && m.welcome && m.above && m.over <= 1 && m.out <= 0 && m.foot.length === 0 && m.sw <= width, JSON.stringify(m));
      if (SHOTS) await (await page.$('#modal-root .modal') || page).screenshot({ path: join(SHOTS, `${lang}-${width}-p10-willkommen.png`) }).catch(() => {});
      await clickIn(page, '#modal-root [data-act="skip"]');
      await ctx.close();
    }
  }

  // P2 und P3 — eingerichtet (Beispielhaushalt): Liste in der Hilfe, Ergänzen, Beispielhaushalt wählen
  await api('POST', '/api/demo/import', { force: true, persona: 'mieterin' });
  for (const lang of part('P23') ? LANGS : []) {
    await api('PATCH', '/api/settings', { language: lang, weather_auto_fill: false });
    for (const width of WIDTHS) {
      const { ctx, page } = await newPage(width);
      await page.goto(BASE + '#/help?section=setup');   // v3.14.0 — der Sprung öffnet den Abschnitt „Erste Schritte“
      const list = await page.waitForSelector('#view [data-role="onb-path"]', { timeout: 20000 }).then(() => true, () => false);
      ok(`${lang} ${width}px: Liste in der Hilfe mit Pfadleiste`, list);
      if (list) await check(page, 'Liste', '#view [data-role="onb-path"]', lang, width, 3);
      await clickIn(page, '#view [data-act="onb-restart"]');
      const existing = await waitStep(page, 'existing');
      ok(`${lang} ${width}px: „Neu einrichten“ aus der Liste öffnet den Assistenten`, existing);
      await clickIn(page, '#modal-root [data-act="path-setup"]');
      await waitStep(page, 'region');
      for (let i = 0; i < 6; i++) {
        const st = await step(page);
        await check(page, `ergänzen ${st}`, '#modal-root [data-role="step-bar"]', lang, width, 5);
        if (st === 'home') await clickIn(page, '#modal-root input[name="setup-home"][value="rent"]');
        if (st === 'utilities') await clickIn(page, '#modal-root input[name="setup-heating"][value="none"]');
        if (st === 'done') break;
        await clickIn(page, '#modal-root [data-act="next"]');
        await page.waitForFunction((prev) => document.querySelector('#modal-root [data-role="setup-body"]')?.dataset.step !== prev, st, { timeout: 15000 }).catch(() => {});
      }
      await clickIn(page, '#modal-root [data-act="skip"]');
      await page.waitForFunction(() => !document.querySelector('#modal-root .modal'), null, { timeout: 5000 }).catch(() => {});
      await clickIn(page, '#view [data-act="try-example"]');
      if (await waitStep(page, 'household')) await check(page, 'Beispielhaushalt', '#modal-root [data-role="step-bar"]', lang, width, 2);
      else ok(`${lang} ${width}px: Beispielhaushalt wählen öffnet`, false);
      await ctx.close();
    }
  }
  // P8 (v3.14.0) — Wahlkarten im Dialog „Beispielhaushalt verlassen“ (de, 375 px), hell und dunkel
  if (part('P8')) {
    await api('PATCH', '/api/settings', { language: 'de' });
    const { ctx, page } = await newPage(375);
    await page.goto(BASE + '#/dashboard');
    await page.waitForSelector('#household-demo-bar [data-act="demo-leave"]', { timeout: 20000 }).catch(() => {});
    await clickIn(page, '#household-demo-bar [data-act="demo-leave"]');
    const open = await page.waitForSelector('#modal-root .onb-choice', { timeout: 10000 }).then(() => true, () => false);
    const two = open && await page.evaluate(() => document.querySelectorAll('#modal-root .onb-choice:not(.onb-choice--off)').length === 2);
    ok('de 375px: P8 Dialog „Beispielhaushalt verlassen“ mit zwei wählbaren Karten', open && two);
    if (two) await p8(page, 'de 375px: P8 Wahlkarten im Dialog „Beispielhaushalt verlassen“', '#modal-root .onb-choice', 'onb-choice--on', 'input');
    await ctx.close();
  }

  // P9 (v3.14.0) — „Anderer Beispielhaushalt“ (Hilfe → Beispielhaushalt, geladen ist „Zur Miete“): die Marke „geladen“ an
  // der Karte, allein und mit „kommt deinen Antworten am nächsten“ davor. Beide an einer Karte gibt es nur in der
  // öffentlichen Demo (Stufe 2 mit gemerktem Haushalt), die diese Suite nicht baut: Dort setzt der Assistent dieselben zwei
  // Marken (householdStep), hier steht die zweite mit dem Text aus dem Katalog vor der ersten. Je fr, de, nl, 320 und 390 px.
  for (const lang of part('P9') ? LANGS : []) {
    await api('PATCH', '/api/settings', { language: lang });
    const cat = await (await fetch(`${BASE}public/locales/${lang}.json`)).json();
    for (const width of [320, 390]) {
      const { ctx, page } = await newPage(width);
      await page.goto(BASE + '#/help?section=setup');   // v3.14.0 — der Sprung öffnet den Abschnitt „Erste Schritte“
      await page.waitForSelector('#view [data-act="try-example"]', { timeout: 20000 }).catch(() => {});
      await clickIn(page, '#view [data-act="try-example"]');
      const at = await waitStep(page, 'household');
      await page.waitForTimeout(120);
      const badges = () => page.evaluate(() => {
        const r = (el) => el.getBoundingClientRect();
        const body = r(document.querySelector('#modal-root .modal__body'));
        const loaded = document.querySelector('#modal-root [data-role="household-loaded"]');
        const card = loaded?.closest('.setup-choice');
        const marks = card ? [...card.querySelectorAll('.badge')].map(b => ({ text: b.textContent, shown: getComputedStyle(b).display !== 'none' && r(b).width > 0,
          over: b.scrollWidth - b.clientWidth, out: Math.round(r(b).right - r(card).right), cut: getComputedStyle(b).textOverflow === 'ellipsis' })) : [];
        const out = [...document.querySelectorAll('#modal-root .setup-choice')].map(c => Math.round(r(c).right - body.right)).filter(x => x > 0);
        return { n: document.querySelectorAll('#modal-root [data-role="household-loaded"]').length, value: card?.querySelector('input')?.value || '',
          marks, out, sw: document.documentElement.scrollWidth };
      });
      const fine = (m, n) => m.n === 1 && m.value === 'mieterin' && m.marks.length === n && m.marks.every(b => b.shown && b.over <= 1 && b.out <= 0 && !b.cut)
        && m.out.length === 0 && m.sw <= width;
      const one = at ? await badges() : { missing: true };
      ok(`${lang} ${width}px: P9 Anderer Beispielhaushalt: Marke „geladen“ ganz da an der geladenen Karte, nichts über den Rand, kein Querscrollen`,
        at && !one.missing && fine(one, 1), JSON.stringify(one));
      // dieselbe Karte mit beiden Marken (Markup wie householdStep: erst die Marke der Antworten, dann „geladen“)
      if (at) await page.evaluate((text) => {
        const loaded = document.querySelector('#modal-root [data-role="household-loaded"]');
        loaded?.insertAdjacentHTML('beforebegin', `<span class="badge badge--info" data-role="household-match">${text}</span> `);
      }, cat.setup.household.matchClosest);
      await page.waitForTimeout(60);
      const two = at ? await badges() : { missing: true };
      ok(`${lang} ${width}px: P9 dieselbe Karte mit „kommt deinen Antworten am nächsten“ und „geladen“: beide ganz da, nichts über den Rand`,
        at && !two.missing && fine(two, 2), JSON.stringify(two));
      if (SHOTS) await (await page.$('#modal-root .modal') || page).screenshot({ path: join(SHOTS, `${lang}-${width}-p9-geladen.png`) }).catch(() => {});
      await ctx.close();
    }
  }

  // P4 (O8) — Hilfe „So richtest du ein“: Karte und Stationen (Beispielhaushalt geladen: „Du bist hier“ am Zweig)
  for (const lang of part('P4') ? LANGS : []) {
    await api('PATCH', '/api/settings', { language: lang });
    for (const width of WIDTHS) {
      const { ctx, page } = await newPage(width);
      await page.goto(BASE + '#/help/map');
      const shown = await page.waitForSelector('#view [data-role="map-main-figure"] svg', { state: 'attached', timeout: 20000 }).then(() => true, () => false);
      ok(`${lang} ${width}px: Karte in der Hilfe`, shown);
      if (!shown) { await ctx.close(); continue; }
      await page.evaluate(() => document.querySelectorAll('#view .map-station').forEach(d => { d.open = true; }));
      await page.waitForTimeout(120);
      const m = await page.evaluate(() => {
        const vis = (el) => !!el && getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().width > 0;
        const figs = [...document.querySelectorAll('#view .guide-scene')];
        const used = [...new Set(figs.map(f => [...f.children].find(vis)?.className || 'keine'))];
        const svgs = figs.map(f => [...f.children].find(vis)?.querySelector('svg')).filter(Boolean);
        const textOut = [];
        for (const sv of svgs) {
          const vb = sv.viewBox.baseVal;
          for (const tx of sv.querySelectorAll('text')) {
            const b = tx.getBBox();
            if (b.x < vb.x - 1 || b.x + b.width > vb.x + vb.width + 1) textOut.push(`${tx.textContent.slice(0, 30)} (${Math.round(b.x)}–${Math.round(b.x + b.width)} von ${vb.width})`);
          }
        }
        const out = [...document.querySelectorAll('#view .map-station summary, #view .map-step__answers li, #view .map-step__q, #view .map-sub__title, #view [data-role="map-here"]')]
          .filter(el => el.scrollWidth > el.clientWidth + 1).map(el => `${el.textContent.trim().slice(0, 40)} (+${el.scrollWidth - el.clientWidth}px)`);
        const cardOut = svgs.filter(sv => sv.getBoundingClientRect().right > sv.closest('.card').getBoundingClientRect().right + 1).length;
        return { used: used.join(','), n: svgs.length, textOut, out, cardOut, sw: document.documentElement.scrollWidth,
          here: document.querySelector('#view [data-role="map-here"]')?.dataset.state || '' };
      });
      const want = width >= 900 ? 'guide-scene__wide' : 'guide-scene__narrow';
      ok(`${lang} ${width}px Hilfe-Karte: Fassung ${want === 'guide-scene__wide' ? 'breit' : 'schmal'} für alle Bilder, kein Text über den Rand, Stationen ohne Überstand, kein Querscrollen, „Du bist hier“ beim Beispielhaushalt`,
        m.used === want && m.n >= 11 && m.textOut.length === 0 && m.out.length === 0 && m.cardOut === 0 && m.sw <= width && m.here === 'demo',
        JSON.stringify({ ...m, textOut: m.textOut.slice(0, 4), out: m.out.slice(0, 4) }));
      if (SHOTS) await page.screenshot({ path: join(SHOTS, `${lang}-${width}-hilfe-karte.png`), fullPage: true }).catch(() => {});
      await ctx.close();
    }
  }
} catch (e) {
  ok('Pfadleiste und ⓘ im Browser', false, e.stack || e.message);
} finally {
  await browser?.close().catch(() => {});
  proc.kill();
  rmSync(dataDir, { recursive: true, force: true });
  console.log(`\nonboarding-path-layout: ${pass} bestanden, ${fail} fehlgeschlagen (${((Date.now() - started) / 1000).toFixed(1)} s)`);
  process.exit(fail ? 1 : 0);
}
