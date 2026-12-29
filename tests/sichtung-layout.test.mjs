// =====================================================================
// v3.12.0 (Sichtung M1) — was der Maintainer am Gerät beanstandet hat, im echten Browser.
//
//   S1  Farbe eines Saldos: Kontrast gegen die Fläche, hell und dunkel
//   S4  Einstellungen bei 390 px: Beschriftung über dem Feld, Feld breit genug, Wert lesbar,
//       auch in einer langen Sprache. Umbruchbreite der Formulare: 900 px.
//   S5  Übersicht: ein Knopf fürs Erfassen
//   S6  Knopfreihen: gleich hoch, auf einer Linie
//   S8  Zähler: Unterzähler eingerückt unter dem Hauptzähler
//   S9  Verbrauchsarten: Messkonzept als zweite Box
//   S11 Datenexport: Knöpfe in der Farbe der Art, Kontrast, Name und Grafik als zweites Zeichen
//
// JSDOM kennt kein Layout. Browser: Playwright mit Chromium. Port: ET_SICHT_PORT (sonst ein freier).
// =====================================================================
import { spawn } from 'node:child_process';
import { createRequire } from 'node:module';
import { cpSync, mkdtempSync, rmSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { guardServer } from './server-guard.mjs';   // v3.15.0 — Server endet mit der Suite

const require = createRequire(import.meta.url);
const pw = require('playwright');
const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');

let pass = 0, fail = 0;
const ok = (name, cond, detail = '') => {
  if (cond) { pass++; return; }
  fail++;
  console.log(`  ✗ ${name}${detail ? ` — ${detail}` : ''}`);
};

const freePort = () => new Promise((res, rej) => {
  const s = createServer();
  s.on('error', rej);
  s.listen(0, '127.0.0.1', () => { const { port } = s.address(); s.close(() => res(port)); });
});

const dataDir = mkdtempSync(join(tmpdir(), 'et-sicht-'));
cpSync(join(ROOT, 'demo-data'), dataDir, { recursive: true });
const port = Number(process.env.ET_SICHT_PORT) || await freePort();
const proc = spawn('php', ['-S', `127.0.0.1:${port}`, 'router.php'], {
  cwd: ROOT, env: { ...process.env, ET_DATA_DIR: dataDir, ET_LOG_DEST: 'null', ET_AUTH: 'off', ET_WEATHER: 'off' }, stdio: 'ignore',   // v3.14.0 (E6): der Auto-Abgleich fragte bis hier Open-Meteo
});
guardServer(proc);
const BASE = `http://127.0.0.1:${port}/`;
for (let i = 0; i < 40; i++) {
  const up = await fetch(`${BASE}api.php/api/health`).then(r => r.status < 500).catch(() => false);
  if (up) break;
  await new Promise(r => setTimeout(r, 250));
}

const browser = await pw.chromium.launch();

/** Neue Seite mit Stufe und Sprache der Installation. */
async function open({ width = 1440, level = 'expert', language = 'de', theme = 'light', touch = null } = {}) {
  const mobile = width < 500;
  // v3.15.0 (Feinschliff fs3) — `touch`: Finger auch breit (iPad, pointer: coarse); sonst nur am Handy
  const ctx = await browser.newContext({ viewport: { width, height: mobile ? 844 : 900 }, isMobile: mobile, hasTouch: touch ?? mobile, deviceScaleFactor: 1, locale: 'de-DE', colorScheme: theme, serviceWorkers: 'block' });
  const page = await ctx.newPage();
  await page.goto(BASE, { waitUntil: 'domcontentloaded' });
  await page.evaluate(async ({ level, language }) => {
    await fetch('api.php/api/settings', { method: 'PATCH', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ ui_level: level, language, setup_pending: false }) });
  }, { level, language });
  await page.reload({ waitUntil: 'domcontentloaded' });
  await page.waitForFunction(() => document.querySelector('#primary-nav a'), { timeout: 20000 });
  if (theme === 'dark') await page.evaluate(() => { document.documentElement.setAttribute('data-theme', 'dark'); });
  return { ctx, page };
}
const go = async (page, route) => {
  await page.evaluate(x => { location.hash = '#' + x; }, route);
  await page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
  await page.waitForTimeout(300);
};

// Läuft im Browser: Kontrast einer Schrift gegen die Fläche dahinter.
const CONTRAST = `
  // Über die Leinwand aufgelöst: Berechnete Farben können color(srgb ...) oder color-mix sein, kein Textvergleich trägt das
  window.__ctx = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
  window.__rgba = (css) => {
    const c = window.__ctx;
    c.clearRect(0, 0, 1, 1);
    c.fillStyle = css;
    c.fillRect(0, 0, 1, 1);
    const d = c.getImageData(0, 0, 1, 1).data;
    return { r: d[0], g: d[1], b: d[2], a: d[3] / 255 };
  };
  window.__lum = ({ r, g, b }) => { const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }; return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b); };
  window.__bg = (el) => {
    const stack = [];
    for (let e = el; e; e = e.parentElement) { const c = window.__rgba(getComputedStyle(e).backgroundColor); if (c.a > 0) { stack.push(c); if (c.a === 1) break; } }
    let base = { r: 255, g: 255, b: 255 };
    for (const c of stack.reverse()) base = { r: c.r * c.a + base.r * (1 - c.a), g: c.g * c.a + base.g * (1 - c.a), b: c.b * c.a + base.b * (1 - c.a) };
    return base;
  };
  window.__ratio = (fg, bg) => { const a = window.__lum(fg), b = window.__lum(bg); return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05); };
`;

try {
  // ── S1: Salden, Kontrast hell und dunkel ─────────────────────────────
  for (const theme of ['light', 'dark']) {
    const { ctx, page } = await open({ theme });
    await page.evaluate(CONTRAST);
    const SALDO_SEL = '#view [data-saldo], #view .balance-col__value--credit, #view .balance-col__value--due, #view .contracts-table td.ton-ok, #view .contracts-table td.ton-fehler, #view .balance-verdict.refund .balance-verdict__value, #view .balance-verdict.surcharge .balance-verdict__value, #view .contract-overview__expected strong[class]';
    for (const r of ['/contracts', '/utility/gas', '/utility/strom', '/forecast']) {
      await go(page, r);
      // Kalter Server in der CI: Die erste Vertragsseite rechnet länger, als go() auf Ruhe im Netz wartet (8 s).
      // Gewartet wird auf die Salden selbst; erscheinen sie nicht, schlägt die Prüfung unten weiter fehl.
      if (r === '/contracts') await page.waitForFunction(sel => document.querySelectorAll(sel).length >= 4, SALDO_SEL, { timeout: 30000 }).catch(() => {});
      const res = await page.evaluate((SEL) => {
        const out = { n: 0, bad: [] };
        for (const el of document.querySelectorAll(SEL)) {
          if (!el.textContent.trim() || el.dataset.saldo === 'even') continue;
          const c = window.__rgba(getComputedStyle(el).color);
          const ratio = window.__ratio(c, window.__bg(el));
          out.n++;
          out.min = Math.min(out.min ?? 99, ratio);
          if (ratio < 4.5) out.bad.push(`${el.textContent.trim().slice(0, 24)} ${ratio.toFixed(2)}:1`);
        }
        return out;
      }, SALDO_SEL);
      ok(`S1 ${r} (${theme}): Salden lesbar`, res.bad.length === 0, res.bad.join(', '));
      if (res.n) console.log(`  Kontrast Salden ${r} (${theme}): kleinster Wert ${res.min.toFixed(2)}:1 bei ${res.n} Stellen`);
      if (r === '/contracts') ok(`S1 ${r} (${theme}): Salden gefunden`, res.n >= 4, String(res.n));
    }
    await ctx.close();
  }

  // ── S4: Einstellungen am iPhone ──────────────────────────────────────
  const SETTINGS = ['/settings', '/settings/region', '/settings/display', '/household/people', '/household/building', '/household/utilities', '/settings/data', '/settings/calculation', '/connections', '/connections/reading', '/connections/homeassistant', '/connections/homeassistant/meters', '/connections/homeassistant/notifications', '/connections/homeassistant/templates', '/connections/weather', '/connections/evcc', '/connections/calendar', '/connections/ai', '/connections/ai/connect', '/connections/keys', '/connections/homenet', '/settings/access', '/settings/expert', '/settings/system'];
  for (const language of ['de', 'fr']) {
    const { ctx, page } = await open({ width: 390, language });
    let felder = 0;
    for (const r of SETTINGS) {
      await go(page, r);
      const res = await page.evaluate(() => {
        document.querySelectorAll('#view details').forEach(d => { d.open = true; });
        document.querySelectorAll('#view .fold:not(.fold--open) > .fold__head .fold__btn').forEach(b => b.click());   // v3.15.0 (Feinschliff F3)
        const out = { n: 0, bad: [], sw: document.documentElement.scrollWidth, w: document.documentElement.clientWidth };
        const FELD = '#view input:not([type=checkbox]):not([type=radio]):not([type=hidden]):not([type=file]):not([type=color]), #view select, #view textarea';
        for (const f of document.querySelectorAll(FELD)) {
          const b = f.getBoundingClientRect();
          if (b.width < 2 || b.height < 2 || f.closest('table')) continue;
          out.n++;
          const name = (f.labels?.[0]?.textContent || f.getAttribute('aria-label') || f.name || f.id || '').trim().replace(/\s+/g, ' ').slice(0, 40);
          if (b.width < 140) out.bad.push(`zu schmal ${Math.round(b.width)} px: ${name}`);
          if (parseFloat(getComputedStyle(f).fontSize) < 16) out.bad.push(`Schrift unter 16 px: ${name}`);
          if (f.tagName !== 'TEXTAREA' && !f.readOnly && f.value && f.scrollWidth > f.clientWidth + 1) out.bad.push(`Wert abgeschnitten: ${name} (${f.value.slice(0, 20)})`);
          const lab = f.labels?.[0];
          if (lab && !lab.contains(f)) {
            const l = lab.getBoundingClientRect();
            if (l.bottom > b.top + 2) out.bad.push(`Beschriftung nicht über dem Feld: ${name}`);
          }
          // Im Settings-Formular: volle Breite
          const row = f.closest('.settings-field');
          if (row && !f.closest('.fgrid, .rowlist, .input-pair, .input-row')) {
            const inner = row.getBoundingClientRect().width;
            if (inner - b.width > 2) out.bad.push(`nicht volle Breite ${Math.round(b.width)}/${Math.round(inner)}: ${name}`);
          }
        }
        return out;
      });
      felder += res.n;
      ok(`S4 ${r} (${language}, 390 px)`, res.bad.length === 0, res.bad.slice(0, 6).join(' | '));
      ok(`S4 ${r} (${language}): kein Querscrollen`, res.sw <= res.w + 1, `${res.sw} > ${res.w}`);
    }
    ok(`S4 (${language}): Felder gefunden`, felder > 80, String(felder));
    await ctx.close();
  }
  // Umbruchbreite: darunter über dem Feld, darüber daneben (R2)
  for (const [width, oben] of [[899, true], [900, false]]) {
    const { ctx, page } = await open({ width });
    await go(page, '/household/building');
    const res = await page.evaluate(() => {
      const f = document.querySelector('#view .settings-field > .input, #view .settings-field > .select');
      const l = f.closest('.settings-field').querySelector('label');
      return { lb: l.getBoundingClientRect().bottom, ft: f.getBoundingClientRect().top, fw: f.getBoundingClientRect().width };
    });
    ok(`S4 bei ${width} px: Beschriftung ${oben ? 'über' : 'neben'} dem Feld`, oben ? res.lb <= res.ft + 2 : res.lb > res.ft + 2, JSON.stringify(res));
    await ctx.close();
  }

  // ── S5: Übersicht, ein Knopf fürs Erfassen ───────────────────────────
  for (const level of ['beginner', 'advanced', 'expert']) {
    for (const width of [1440, 390]) {
      const { ctx, page } = await open({ width, level });
      await go(page, '/dashboard');
      const res = await page.evaluate(() => {
        const vis = (el) => { const b = el.getBoundingClientRect(); const s = getComputedStyle(el); return b.width > 1 && b.height > 1 && s.display !== 'none' && s.visibility !== 'hidden'; };
        return {
          immer: [...document.querySelectorAll('[data-action="capture"], [data-action="open-capture"]')].filter(vis).length,
          kopf: [...document.querySelectorAll('#view .section-head .btn, #view .section-actions .btn')].filter(b => vis(b) && b.getAttribute('href') === '#/zaehlerstaende').length,
        };
      });
      ok(`S5 ${level}, ${width} px: genau ein Knopf „Erfassen“`, res.immer === 1, String(res.immer));
      ok(`S5 ${level}, ${width} px: kein zweiter Knopf im Kopf der Übersicht`, res.kopf === 0, String(res.kopf));
      if (width === 390 && level === 'beginner') {
        // Der Weg: Tab-Leiste, Blatt, erster Eintrag führt zu den Zählerständen
        await page.click('[data-action="capture"]');
        await page.waitForSelector('.capture-sheet__item');
        const first = await page.$eval('.capture-sheet__item', a => a.getAttribute('href'));
        ok('S5 iPhone: erster Eintrag im Blatt sind die Zählerstände', first === '#/zaehlerstaende', first);
        await page.click('.capture-sheet__item');
        await page.waitForTimeout(500);
        ok('S5 iPhone: zwei Tipps bis zu den Zählerständen', (await page.evaluate(() => location.hash)).startsWith('#/zaehlerstaende'));
      }
      await ctx.close();
    }
  }

  // ── S8: Zähler, Unterzähler eingerückt unter dem Hauptzähler ─────────
  for (const width of [1280, 390]) {
    const { ctx, page } = await open({ width });
    await go(page, '/household/meters?art=strom');
    const res = await page.evaluate(() => {
      const box = (el) => el.getBoundingClientRect();
      const main = document.querySelector('.zaehlerbaum > .zaehlerbaum__knoten > .meter-card');
      const kids = [...document.querySelectorAll('.zaehlerbaum__kinder .meter-card')];
      const knoten = kids[0]?.closest('.zaehlerbaum__knoten');
      const after = knoten ? getComputedStyle(knoten, '::after') : null;
      const before = knoten ? getComputedStyle(knoten, '::before') : null;
      return {
        mainLeft: box(main).left, mainTop: box(main).top, kinder: kids.length,
        kidLeft: kids.map(k => box(k).left), kidTop: kids.map(k => box(k).top), kidW: kids.map(k => box(k).width),
        linie: after?.borderTopWidth, senkrecht: before?.borderLeftWidth, gruppe: kids.every(k => /Gruppe/.test(k.textContent)),
        sub: kids.every(k => k.classList.contains('meter-card--sub')),
        sw: document.documentElement.scrollWidth, w: document.documentElement.clientWidth,
        knoepfe: kids.every(k => [...k.querySelectorAll('button')].every(b => box(b).right <= document.documentElement.clientWidth + 1)),
      };
    });
    ok(`S8 ${width} px: Unterzähler unter dem Hauptzähler`, res.kinder === 2 && res.kidTop.every(t => t > res.mainTop), JSON.stringify(res));
    ok(`S8 ${width} px: eingerückt`, res.kidLeft.every(l => l - res.mainLeft >= 16), JSON.stringify(res.kidLeft));
    ok(`S8 ${width} px: feine Linie`, res.linie === '1px' && res.senkrecht === '1px', `${res.linie} ${res.senkrecht}`);
    ok(`S8 ${width} px: Gruppe bleibt zu sehen, Art genannt`, res.gruppe && res.sub);
    ok(`S8 ${width} px: Karte bleibt breit, Knöpfe erreichbar, kein Querscrollen`, res.kidW.every(w => w >= 300) && res.knoepfe && res.sw <= res.w + 1, JSON.stringify(res.kidW));
    // Tastatur: Die Knöpfe bleiben in der Reihenfolge des Baums erreichbar
    const fokus = await page.evaluate(() => {
      const list = [...document.querySelectorAll('.zaehlerbaum button, .zaehlerbaum summary')];
      return { n: list.length, alleFokussierbar: list.every(b => b.tabIndex === 0 && !b.disabled) };
    });
    ok(`S8 ${width} px: per Tastatur erreichbar`, fokus.n >= 6 && fokus.alleFokussierbar, JSON.stringify(fokus));
    await ctx.close();
  }

  // ── S12 (v3.14.0, Sichtung am iPad): Zähler zu einer Gruppe zusammenfassen ─────────────────────────────────────────
  // „bereits in Gruppe“ ragte aus dem Eintrag von „Wärmepumpe HT“ in den nächsten, das Kästchen von NT lag darauf.
  // Gemessen: jedes Kind eines Eintrags bleibt in seinem Eintrag, kein Eintrag überlappt einen anderen.
  for (const [width, language] of [[834, 'de'], [834, 'fr'], [1280, 'de']]) {
    const { ctx, page } = await open({ width, language });
    await go(page, '/household/meters?art=strom');
    await page.click('[data-action="merge-meters"]');
    await page.waitForSelector('.modal #merge-form', { timeout: 8000 });
    await page.waitForTimeout(300);
    const res = await page.evaluate(() => {
      const r = (el) => el.getBoundingClientRect();
      const labels = [...document.querySelectorAll('.modal .check-grid > .check')];
      const raus = [];
      for (const l of labels) {
        const b = r(l);
        for (const k of l.querySelectorAll('*')) {
          const c = r(k);
          if (c.width && (c.left < b.left - 1 || c.right > b.right + 1 || c.top < b.top - 1 || c.bottom > b.bottom + 1)) raus.push(`${l.textContent.trim().slice(0, 24)}: ${k.tagName.toLowerCase()}${k.className ? '.' + k.className : ''}`);
        }
      }
      const ueber = [];
      for (let i = 0; i < labels.length; i++) for (let j = i + 1; j < labels.length; j++) {
        const a = r(labels[i]), b = r(labels[j]);
        if (a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1) ueber.push(`${i}/${j}`);
      }
      return { n: labels.length, tags: document.querySelectorAll('.modal .check-grid .tag').length, raus, ueber };
    });
    ok(`S12 ${width} px ${language}: Dialog „Gruppe zusammenfassen“ mit Zählern in einer Gruppe`, res.n >= 3 && res.tags >= 2, JSON.stringify(res));
    ok(`S12 ${width} px ${language}: Abzeichen und Text bleiben im eigenen Eintrag, nichts überlappt`, res.raus.length === 0 && res.ueber.length === 0, JSON.stringify({ raus: res.raus, ueber: res.ueber }));
    await ctx.close();
  }

  // ── S9: Verbrauchsarten, Messkonzept als zweite Box ──────────────────
  for (const level of ['beginner', 'advanced', 'expert']) {
    const { ctx, page } = await open({ level });
    await go(page, '/household/utilities');
    const ids = await page.evaluate(() => [...document.querySelectorAll('#view .settings-grid > .card')]
      .filter(c => c.getBoundingClientRect().height > 1).slice(0, 2).map(c => c.id));
    ok(`S9 ${level}: Messkonzept direkt nach den Verbrauchsarten`, ids[0] === 'active-utils-card' && ids[1] === 'concept-card', ids.join());
    await ctx.close();
  }

  // ── S10: Sprache, was gilt und warum ─────────────────────────────────
  {
    const { ctx, page } = await open({ width: 1280 });
    const quelle = () => page.evaluate(() => {
      const e = document.querySelector('[data-role="lang-effective"]');
      return { s: e?.dataset.source, text: e?.textContent.replace(/\s+/g, ' ').trim(), lang: document.documentElement.lang, wahl: document.querySelector('#lang-select')?.value };
    });
    await go(page, '/settings/region');
    let q = await quelle();
    ok('S10 ohne eigene Wahl: die Vorgabe gilt', q.s === 'installation' && /Vorgabe für alle/.test(q.text) && q.lang === 'de' && q.wahl === '', JSON.stringify(q));
    // Wahl auf dem Gerät: geht vor, und die App zeigt wirklich diese Sprache
    await page.evaluate(() => localStorage.setItem('et-language', 'en'));
    await page.reload({ waitUntil: 'domcontentloaded' });
    await page.waitForFunction(() => document.querySelector('#primary-nav a'), { timeout: 20000 });
    await go(page, '/settings/region');
    q = await quelle();
    ok('S10 Wahl auf dem Gerät geht der Vorgabe vor', q.s === 'device' && q.lang === 'en' && /In use now: English/.test(q.text) && q.wahl === 'en', JSON.stringify(q));
    // Vorgabe ändern, während das Gerät eine eigene Wahl hat: Die Anzeige bleibt
    await page.selectOption('#lang-default-select', 'fr');
    await page.waitForTimeout(800);
    q = await quelle();
    ok('S10 neue Vorgabe ändert nichts an der eigenen Wahl', q.s === 'device' && q.lang === 'en', JSON.stringify(q));
    await page.evaluate(() => fetch('api.php/api/settings', { method: 'PATCH', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ language: 'de' }) }));
    await page.evaluate(() => localStorage.removeItem('et-language'));
    await ctx.close();
  }

  // ── v3.12.0 (M3b): Zählertausch aus dem Posteingang, jeder Weg aus dem Dialog ──
  for (const [weg, raus] of [
    ['Abbrechen', (p) => p.click('.modal [data-act="cancel"]')],
    ['Schließen', (p) => p.click('.modal .modal__close')],
    ['Escape', (p) => p.keyboard.press('Escape')],
  ]) {
    const { ctx, page } = await open({ width: 1280 });
    await page.evaluate(() => { location.hash = '#/household/meters?art=gas&replace=m_gas_main&date=2026-01-02&old=5&new=1'; });
    await page.waitForSelector('.modal #replace-form', { timeout: 8000 });
    await raus(page);
    await page.waitForTimeout(500);
    const zu = !(await page.$('.modal'));
    const adresse = await page.evaluate(() => location.hash);
    await page.reload();
    await page.waitForSelector('#view h1', { timeout: 8000 });
    await page.waitForTimeout(600);
    ok(`Zählertausch ${weg}: Dialog bleibt zu, Adresse sauber, Neuladen öffnet ihn nicht`, zu && adresse === '#/household/meters?art=gas' && !(await page.$('.modal')), `zu ${zu}, ${adresse}`);
    await ctx.close();
  }

  // v3.12.0 (M3b) — ohne letzten Stand gibt es keinen Hinweis, das Feld darf nicht auf ihn verweisen
  {
    const { ctx, page } = await open({ width: 1280 });
    const H = { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    const id = await page.evaluate(async (h) => (await (await fetch('api.php/api/utility/gas/meters', { method: 'POST', headers: h, body: JSON.stringify({ name: 'Ohne Stand' }) })).json()).data?.id, H);
    await page.evaluate((m) => { location.hash = `#/household/meters?art=gas&replace=${m}&date=2026-01-02`; }, id);
    await page.waitForSelector('.modal #replace-form', { timeout: 8000 });
    await page.waitForTimeout(150);
    const leer = await page.evaluate(() => [...document.querySelectorAll('.modal [aria-describedby]')].flatMap(e => e.getAttribute('aria-describedby').split(/\s+/)).filter(x => !document.getElementById(x)));
    ok('Zählertausch ohne letzten Stand: kein Verweis ins Leere', !!id && leer.length === 0, `${id} ${leer.join()}`);
    // v3.15.0 (Feinschliff, #111) — „Letzte Ablesung“ im Tauschdialog ist der letzte Stand vor dem Tauschtag und folgt dem Datum
    {
      await page.click('.modal [data-act="cancel"]').catch(() => {});
      const rs = (await page.evaluate(async (h) => (await (await fetch('api.php/api/utility/gas/readings?meter_id=m_gas_main', { headers: h })).json()).data, H))
        .filter(r => !r.is_future && r.date).map(r => r.date).sort();
      const de = (d) => d.split('-').reverse().join('.');
      const mid = rs[Math.floor(rs.length / 2)];
      await page.evaluate((d) => { location.hash = `#/household/meters?art=gas&replace=m_gas_main&date=${d}`; }, mid);
      await page.waitForSelector('.modal #replace-form', { timeout: 8000 });
      await page.waitForTimeout(150);
      const hint = async () => page.evaluate(() => { const h = document.querySelector('.modal [data-role="swap-last-before"]'); return h ? { text: h.textContent, hidden: h.hidden } : null; });
      const vorMitte = rs.filter(d => d < mid).pop();
      const h1 = await hint();
      ok('Zählertausch: „Letzte Ablesung“ ist der Stand vor dem Tauschtag, nicht der jüngste', rs.length >= 4 && !!h1 && h1.text.includes(de(vorMitte)) && !h1.text.includes(de(rs[rs.length - 1])), `${mid}: ${JSON.stringify(h1)}`);
      await page.fill('.modal #replace-form [name="date"]', rs[0]);
      await page.dispatchEvent('.modal #replace-form [name="date"]', 'change');
      const h2 = await hint();
      ok('Zählertausch: am Tag der ersten Ablesung kein Stand davor, kein Hinweis', !!h2 && h2.hidden, JSON.stringify(h2));
      const after = new Date(Date.parse(rs[rs.length - 1]) + 86400000).toISOString().slice(0, 10);
      await page.fill('.modal #replace-form [name="date"]', after);
      await page.dispatchEvent('.modal #replace-form [name="date"]', 'change');
      const h3 = await hint();
      ok('Zählertausch: nach der letzten Ablesung ist sie der Hinweis', !!h3 && !h3.hidden && h3.text.includes(de(rs[rs.length - 1])), JSON.stringify(h3));
      // v3.15.0 (Feinschliff fs3, Lücke aus fs) — auch die Rückfrage „kleiner als der letzte Stand“ nimmt den Stand vor dem gewählten Tag
      await page.fill('.modal #replace-form [name="date"]', mid);
      await page.dispatchEvent('.modal #replace-form [name="date"]', 'change');
      await page.fill('.modal #replace-form [name="old_final_counter"]', '0,5');
      await page.click('.modal [data-act="save"]');
      await page.waitForFunction(() => document.querySelectorAll('.modal').length >= 2, null, { timeout: 5000 }).catch(() => {});
      const ask = await page.evaluate(() => [...document.querySelectorAll('.modal')].at(-1)?.textContent.replace(/\s+/g, ' ') || '');
      ok('Zählertausch: Rückfrage „kleiner als der letzte Stand“ folgt dem Datum', ask.includes(de(vorMitte)) && !ask.includes(de(rs[rs.length - 1])), ask.slice(0, 200));
      await page.keyboard.press('Escape').catch(() => {});
      await page.waitForTimeout(150);
    }
    await page.click('.modal [data-act="cancel"]', { timeout: 3000 }).catch(() => {});
    await page.evaluate(async ([m, h]) => { await fetch(`api.php/api/utility/gas/meters/${m}`, { method: 'DELETE', headers: h }); }, [id, H]);
    await ctx.close();
  }

  // ── S11: Datenexport, Knöpfe in der Farbe der Art ────────────────────
  for (const theme of ['light', 'dark']) {
    const { ctx, page } = await open({ theme });
    await page.evaluate(CONTRAST);
    await go(page, '/settings/data');
    const res = await page.evaluate(() => {
      const out = { n: 0, bad: [], farben: {}, namen: true };
      for (const a of document.querySelectorAll('#view a[data-csv][data-utility]')) {
        const s = getComputedStyle(a);
        const c = window.__rgba(s.color);
        const ratio = window.__ratio(c, window.__bg(a));
        out.n++;
        out.farben[a.dataset.utility] = s.color;
        out.min = Math.min(out.min ?? 99, ratio);
        if (!a.textContent.trim()) out.namen = false;
        if (ratio < 4.5) out.bad.push(`${a.dataset.utility} ${ratio.toFixed(2)}:1`);
      }
      return out;
    });
    ok(`S11 ${theme}: Knöpfe gefunden, jeder mit Namen`, res.n >= 10 && res.namen, String(res.n));
    ok(`S11 ${theme}: Kontrast mindestens 4,5:1`, res.bad.length === 0, res.bad.join(', '));
    console.log(`  Kontrast Export (${theme}): kleinster Wert ${res.min.toFixed(2)}:1 bei ${res.n} Knöpfen`);
    ok(`S11 ${theme}: jede Art hat ihre Farbe`, new Set(Object.values(res.farben)).size >= 6, JSON.stringify(res.farben));
    await ctx.close();
  }
  {
    // v3.15.1 — ohne Kommentare: Eine Issue-Nummer wie (#142) sieht aus wie eine Farbe
    const src = (await import('node:fs')).readFileSync(join(ROOT, 'public/js/views/settings-data.js'), 'utf8')
      .replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|\s)\/\/.*$/gm, '$1');
    ok('S11: keine Farbwerte im Code', !/#[0-9a-fA-F]{3,6}\b|rgb\(/.test(src));
  }

  // ── S12: Feinjustierung ──────────────────────────────────────────────
  {
    const { ctx, page } = await open({ width: 1440 });
    await go(page, '/household/utilities');
    const tab = await page.evaluate(() => {
      document.querySelectorAll('#view details').forEach(d => { d.open = true; });
      document.querySelectorAll('#view .fold:not(.fold--open) > .fold__head .fold__btn').forEach(b => b.click());   // v3.15.0 (Feinschliff F3)
      const t = [...document.querySelectorAll('#view .settings-field table')].find(x => x.getBoundingClientRect().width > 1);
      const f = t?.closest('.settings-field');
      return t ? { w: t.parentElement.getBoundingClientRect().width, f: f.getBoundingClientRect().width, wrap: t.parentElement.scrollWidth - t.parentElement.clientWidth } : null;
    });
    ok('S12 Tabelle in den Einstellungen nutzt die ganze Breite', tab && tab.f > 500 && tab.f - tab.w <= 2 && tab.wrap <= 1, JSON.stringify(tab));
    await go(page, '/settings/data');
    const spalten = await page.evaluate(() => {
      const kids = [...document.querySelectorAll('#view .export-grid > .export-tile')].filter(x => x.getBoundingClientRect().width > 1);
      const zeilen = new Map();
      for (const k of kids) { const top = Math.round(k.getBoundingClientRect().top); zeilen.set(top, (zeilen.get(top) || 0) + 1); }
      return [...zeilen.values()];
    });
    ok('S12 Exportkacheln: volle Reihen', spalten.length >= 1 && new Set(spalten).size === 1, spalten.join('/'));
    await ctx.close();
  }

  // ── S7: Keine Emoji und Symbolzeichen im Bild, auch aus Daten (Jahresbericht, Flexibilität) ──
  {
    const { ctx, page } = await open();
    const SEITEN = ['/report', '/report/print?year=2025&detail=1&flex=1', '/flexibility?year=2025', '/dashboard', '/utility/gas', '/analysis', '/forecast', '/recommendations'];
    for (const r of SEITEN) {
      await go(page, r);
      await page.waitForTimeout(500);
      const bad = await page.evaluate(() => {
        const SYM = /(?:\p{Extended_Pictographic}|[\u2460-\u24FF\u25A0-\u27BF\u2B00-\u2BFF]|[＋☰✓✕✎›‹✔✖ⓘ])/u;
        const walker = document.createTreeWalker(document.querySelector('#view'), NodeFilter.SHOW_TEXT);
        const out = [];
        for (let n = walker.nextNode(); n; n = walker.nextNode()) {
          if (!SYM.test(n.textContent)) continue;
          out.push(n.textContent.trim().slice(0, 50));
        }
        return out;
      });
      ok(`S7 ${r}: kein Emoji, kein Symbolzeichen im Bild`, bad.length === 0, bad.slice(0, 5).join(' | '));
    }
    await ctx.close();
  }

  // ── S6: Knopfreihen ──────────────────────────────────────────────────
  const REIHEN = ['/dashboard', '/zaehlerstaende', '/inbox', '/utility/gas', '/utility/gas/contracts', '/household/meters?art=gas', '/contracts', '/contracts/past', '/figures', '/utility/gas?view=balance', '/utility/gas?view=readings', '/tariffs', '/bill-check', '/analysis', '/forecast', '/flexibility', '/report', '/todo', '/todo?art=rec', '/todo?art=rights', '/todo/dates', '/todo/history', '/todo/history/ai', '/activity',
    '/settings', '/household/people', '/settings/data', '/connections', '/connections/reading', '/connections/homeassistant', '/connections/homeassistant/meters', '/connections/homeassistant/notifications', '/connections/homeassistant/templates', '/connections/weather', '/connections/evcc', '/connections/calendar', '/connections/ai', '/connections/ai/connect', '/connections/keys', '/connections/homenet', '/settings/expert', '/settings/system'];
  for (const width of [1440, 390]) {
    const { ctx, page } = await open({ width });
    const pruefeReihen = () => page.evaluate(() => {
      const vis = (el) => { const b = el.getBoundingClientRect(); const s = getComputedStyle(el); return b.width > 1 && b.height > 1 && s.display !== 'none' && s.visibility !== 'hidden'; };
      const groups = new Map();
      for (const b of document.querySelectorAll('#view .btn')) {
        if (!vis(b)) continue;
        if (!groups.has(b.parentElement)) groups.set(b.parentElement, []);
        groups.get(b.parentElement).push(b);
      }
      const out = [];
      let reihen = 0;
      for (const [p, list] of groups) {
        const rows = [];
        for (const b of list) {
          const r = b.getBoundingClientRect();
          const row = rows.find(x => Math.abs(x.mid - (r.top + r.height / 2)) < 14);
          if (row) row.items.push(r); else rows.push({ mid: r.top + r.height / 2, items: [r] });
        }
        for (const row of rows) {
          if (row.items.length < 2) continue;
          reihen++;
          const hs = row.items.map(r => Math.round(r.height)), tops = row.items.map(r => Math.round(r.top));
          if (Math.max(...hs) - Math.min(...hs) > 1 || Math.max(...tops) - Math.min(...tops) > 1) out.push(`${String(p.className).slice(0, 30)}: ${hs.join('/')} @ ${tops.join('/')}`);
        }
      }
      return { out, reihen };
    });
    let reihen = 0;
    for (const r of REIHEN) {
      await go(page, r);
      const res = await pruefeReihen();
      reihen += res.reihen;
      ok(`S6 ${r} (${width} px): Knöpfe einer Reihe gleich hoch`, res.out.length === 0, res.out.slice(0, 4).join(' | '));
    }
    // Posteingang: auch das Dokument
    await go(page, '/inbox');
    await page.evaluate(() => document.querySelector('.inbox-table a[href^="#/inbox/"]')?.click());
    await page.waitForTimeout(800);
    const doc = await pruefeReihen();
    reihen += doc.reihen;
    ok(`S6 Posteingang, Dokument (${width} px)`, doc.out.length === 0, doc.out.slice(0, 4).join(' | '));
    ok(`S6 (${width} px): Reihen gefunden`, reihen >= 8, String(reihen));
    await ctx.close();
  }

  // ── S13 (v3.13.0, GitHub #64): kein Knopf liegt über einem Eingabefeld ──────────────────────────
  // Die Regel für Einstellungsfelder legte jedes `div` neben der Beschriftung auf dieselbe Zelle wie das Feld:
  // „Löschen“ am Token und „Neue ID“ am Webhook der Benachrichtigungen lagen über dem Eingabefeld. Geprüft auf
  // jeder Seite der Einstellungen, des Haushalts und der Verbindungen, bei 375, 900 und 1280 px; auf der Seite
  // der Benachrichtigungen mit gespeichertem Webhook und Token (dann gibt es beide Knöpfe) und jedem Ziel.
  {
    const ueberdeckt = (page) => page.evaluate(() => {
      const vis = (el) => { const b = el.getBoundingClientRect(); const s = getComputedStyle(el); return b.width > 1 && b.height > 1 && s.display !== 'none' && s.visibility !== 'hidden'; };
      document.querySelectorAll('#view details').forEach(d => { d.open = true; });
      document.querySelectorAll('#view .fold:not(.fold--open) > .fold__head .fold__btn').forEach(b => b.click());   // v3.15.0 (Feinschliff F3)
      const felder = [...document.querySelectorAll('#view input:not([type=checkbox]):not([type=radio]):not([type=hidden]):not([type=file]), #view select, #view textarea')].filter(vis);
      const knoepfe = [...document.querySelectorAll('#view .btn, #view button')].filter(vis);
      const out = [];
      for (const f of felder) {
        const a = f.getBoundingClientRect();
        for (const k of knoepfe) {
          if (k.contains(f) || f.contains(k)) continue;
          const r = k.getBoundingClientRect();
          const x = Math.min(a.right, r.right) - Math.max(a.left, r.left), y = Math.min(a.bottom, r.bottom) - Math.max(a.top, r.top);
          if (x > 1 && y > 1) out.push(`${(f.id || f.name || f.className || f.tagName).slice(0, 28)} ↔ „${k.textContent.trim().slice(0, 24)}“`);
        }
      }
      return { out, felder: felder.length, ids: [...document.querySelectorAll('#view [data-role="han-new-id"], #view [data-role="han-clear-token"], #view [data-role="han-clear-webhook"]')].filter(vis).map(b => b.dataset.role) };
    });
    let gesehen = new Set(), felder = 0;
    for (const width of [375, 900, 1280]) {
      const { ctx, page } = await open({ width });
      // Webhook und Token gespeichert: Erst dann gibt es „Löschen“ an beiden Feldern
      const stand = await page.evaluate(async () => {
        const r = await fetch('api.php/api/homeassistant/notify', { method: 'PATCH', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          body: JSON.stringify({ target: 'webhook', url: 'http://192.168.178.10:8123', webhook_id: 'energietracker_s13probe', token: 'probe-token-s13-abcdefghijk' }) });
        return (await r.json()).data || {};
      });
      ok(`S13 (${width} px): Webhook und Token gespeichert`, stand.has_webhook === true && stand.has_token === true, JSON.stringify(stand).slice(0, 160));
      for (const r of SETTINGS) {
        await go(page, r);
        const ziele = r === '/connections/homeassistant/notifications' ? ['webhook', 'token', 'supervisor'] : [null];
        for (const ziel of ziele) {
          if (ziel) {
            const radio = await page.$(`#view input[name="han-target"][value="${ziel}"]:not([disabled])`);
            if (!radio) continue;
            await radio.check();
            await page.waitForTimeout(150);
          }
          const res = await ueberdeckt(page);
          felder += res.felder;
          res.ids.forEach(id => gesehen.add(id));
          ok(`S13 ${r}${ziel ? ` (${ziel})` : ''} (${width} px): kein Knopf über einem Feld`, res.out.length === 0, res.out.slice(0, 4).join(' | '));
        }
      }
      await ctx.close();
    }
    ok('S13: die Knöpfe der Benachrichtigungen gesehen („Neue ID“, „Löschen“ an Webhook und Token)', ['han-new-id', 'han-clear-webhook', 'han-clear-token'].every(x => gesehen.has(x)), [...gesehen].join(', '));
    ok('S13: Felder gefunden', felder > 200, String(felder));
  }

  // ── S14 (v3.15.0, W2a; seit K3b, E91): die Seite Prognose ohne Werkstatt je Zähler ─────────────────────────
  // Bis zum Abbau prüfte S14 Antwort, Beispiele und „Zurücksetzen“ der Werkstatt je Zähler am Telefon. Jetzt: oben die drei
  // Stufen, darunter „Je Zähler“ mit der Prognose im Detail, im Kopf die Anleitung; kein Querscrollen, nichts von der alten Seite.
  for (const [width, theme] of [[390, 'light'], [390, 'dark'], [1440, 'light']]) {
    const { ctx, page } = await open({ width, theme });
    await go(page, '/forecast');
    await page.waitForSelector('#ws-stages .wk-stair', { timeout: 30000 }).catch(() => {});
    const res = await page.evaluate(() => {
      const r = (el) => el?.getBoundingClientRect();
      const stairs = r(document.querySelector('#ws-stages [data-role="wk-stairs"]'));
      const head = r(document.querySelector('.ws-permeter')), classic = r(document.querySelector('#fc-classic'));
      return {
        w: document.documentElement.clientWidth, sw: document.documentElement.scrollWidth,
        stairs: document.querySelectorAll('#ws-stages .wk-stair[data-stage]').length, stairsTop: Math.round(stairs?.top ?? -1),
        headTop: Math.round(head?.top ?? -1), classicTop: Math.round(classic?.top ?? -1),
        guide: !!document.querySelector('.section-head [data-role="fc-guide"]'),
        old: !!document.querySelector('[data-role="ws-old"], #ws-form, #ws-decision, #ws-presets, [data-act="permeter"]'),
      };
    });
    const tag = `S14 Prognose ${width} px ${theme}`;
    ok(`${tag}: drei Stufen oben, darunter „Je Zähler“ und die Prognose im Detail`, res.stairs === 3 && res.stairsTop >= 0 && res.headTop > res.stairsTop && res.classicTop > res.headTop,
      JSON.stringify(res));
    ok(`${tag}: Anleitung im Kopf, nichts von der Werkstatt je Zähler`, res.guide && !res.old, JSON.stringify(res));
    ok(`${tag}: kein Querscrollen der Seite`, res.sw <= res.w + 1, `${res.sw} > ${res.w}`);
    // v3.15.0 (Lead, L-K3h) — klebende Treppe: Der Abstand über ihr deckt den Inhalt ab (tbild: beim Scrollen schien Text durch)
    const gap = await page.evaluate(async () => {
      const st = document.querySelector('#ws-stages [data-role="wk-stairs"]');
      if (!st) return { hit: 'keine Treppe' };
      const y = st.getBoundingClientRect().top + window.scrollY;
      window.scrollTo(0, y + 500); (document.scrollingElement || document.documentElement).scrollTop = y + 500;
      await new Promise(r => setTimeout(r, 400));
      const r = st.getBoundingClientRect(), top = parseFloat(getComputedStyle(st).top) || 0;
      const el = document.elementFromPoint(r.left + r.width / 2, r.top - 2);
      return { top: Math.round(r.top), stickyTop: Math.round(top), stuck: Math.abs(r.top - top) < 2,
        hit: el === st || st.contains(el) ? 'stairs' : (el ? `${el.tagName}.${String(el.className).slice(0, 40)}` : 'none') };
    });
    ok(`${tag}: klebende Treppe, der Abstand darüber deckt den Inhalt ab`, gap.stuck && gap.hit === 'stairs', JSON.stringify(gap));
    await ctx.close();
  }

  // ── S15 (v3.15.0, wkf, E108): Werkstatt, Formulare im Raster ──────────────────────────────────────────────────
  // Ein Raster je Block statt je Zeile: Stufe 1 (Experte) alle Felder an einer Kante; jedes Zahlenfeld einer Hebelkarte rechts in
  // seiner Karte; „Preis von Hand“ in festen Spalten, auch ohne Angebot; in einer Reihe von „Preise und Werte“ die Felder auf einer
  // Linie; „Alle Kombinationen“ zu beim ersten Aufruf, die Zahl rechts; am Handy kein Querscrollen. Gemessen wird an den Feldern,
  // nicht an Klassen des Rasters (so fällt der alte Aufbau durch).
  for (const width of [1280, 390]) {
    const { ctx, page } = await open({ width });
    const tag = `S15 Werkstatt ${width} px`;
    const idle = () => page.waitForFunction(() => document.querySelector('#ws-stages [data-role="wk-stage"]')?.getAttribute('aria-busy') === 'false'
      && document.querySelector('#ws-stages [data-role="wk-progress"]')?.hidden !== false, null, { timeout: 60000 }).catch(() => {});
    const stage = async (n) => { await page.evaluate((n) => document.querySelector(`#ws-stages .wk-stair[data-stage="${n}"]`)?.click(), n); await page.waitForTimeout(400); await idle(); };
    const over = () => page.evaluate(() => ({ w: document.documentElement.clientWidth, sw: document.documentElement.scrollWidth }));
    // Abstand: eine Überschrift, die auf Inhalt folgt, klebt nicht daran (mindestens 20 px; vorher „Maßnahme anlegen“ / „Preis von Hand“)
    const tight = () => page.evaluate(() => [...document.querySelectorAll('#ws-stages .wk-h4, #ws-stages .wk-p14a')].filter(h => h.offsetParent && h.previousElementSibling?.offsetParent)
      .map(h => ({ h: h.textContent.trim().slice(0, 30), gap: Math.round(h.getBoundingClientRect().top - h.previousElementSibling.getBoundingClientRect().bottom) })).filter(x => x.gap < 20));
    await go(page, '/forecast');
    await page.waitForSelector('#ws-stages .wk-stair[data-stage]', { timeout: 30000 }).catch(() => {});
    await idle();
    // Stufe 1: Wetter, Modell, Kurve und die Leistung der vorhandenen Wärmepumpe
    const s1 = await page.evaluate(() => {
      const els = [...document.querySelectorAll('#ws-stages .wk-deeper select, #ws-stages .wk-deeper input.num')].filter(e => e.offsetParent);
      const rows = els.map(e => { const l = document.querySelector(`label[for="${e.id}"]`) || e.closest('label')?.querySelector('span'); return { left: Math.round(e.getBoundingClientRect().left), label: l ? Math.round(l.getBoundingClientRect().bottom) : null, top: Math.round(e.getBoundingClientRect().top) }; });
      return { n: els.length, lefts: [...new Set(rows.map(r => r.left))], above: rows.every(r => r.label != null && r.label <= r.top + 1) };
    });
    ok(`${tag}: Stufe 1 (Experte), alle Felder an einer Kante`, s1.n >= 3 && s1.lefts.length === 1, JSON.stringify(s1));
    if (width < 500) ok(`${tag}: Stufe 1, Beschriftung über dem Feld`, s1.above, JSON.stringify(s1));
    ok(`${tag}: Stufe 1 ohne Querscrollen`, (await over()).sw <= (await over()).w + 1, JSON.stringify(await over()));
    // Stufe 2: Hebelkarten und „Preis von Hand“ (die Angebote kommen nach)
    await stage(2);
    await page.waitForSelector('#ws-stages select[data-pick="offer"]', { timeout: 15000 }).catch(() => {});
    await page.waitForTimeout(300);
    const s2 = await page.evaluate(() => {
      const box = (el) => el?.getBoundingClientRect();
      const levers = [...document.querySelectorAll('#ws-stages .wk-lever')].flatMap(card => {
        const c = box(card), pad = parseFloat(getComputedStyle(card).paddingRight) || 0;
        // rechte Kante des Felds samt Einheit: das letzte sichtbare Kind von `.wk-input` (die Hülle selbst kann die ganze Breite haben)
        const end = (i) => [...(i.closest('.wk-input')?.children || [i])].filter(x => x.offsetParent).pop() || i;
        return [...card.querySelectorAll('input.num')].filter(i => i.offsetParent).map(i => ({ key: card.dataset.leverCard || 'fuel', gap: Math.round(c.right - pad - box(end(i)).right) }));
      });
      const rows = [...document.querySelectorAll('#ws-stages [data-price]')].map(p => ({ u: p.dataset.price, offer: box(p.querySelector('select[data-pick="offer"]'))?.left ?? null,
        work: box(p.querySelector('[data-p="working_price_ct"]'))?.left, base: box(p.querySelector('[data-p="base_eur_month"]'))?.left,
        name: box(p.querySelector('.wk-price__name, :scope > span'))?.top, wTop: box(p.querySelector('[data-p="working_price_ct"]'))?.top, bTop: box(p.querySelector('[data-p="base_eur_month"]'))?.top }));
      return { levers, rows };
    });
    ok(`${tag}: Stufe 2, jedes Zahlenfeld rechts in seiner Hebelkarte`, s2.levers.length >= 4 && s2.levers.every(l => Math.abs(l.gap) <= 2) && s2.levers.some(l => l.key === 'dryer' || l.key === 'hp_jaz' || l.key === 'fuel'),
      JSON.stringify(s2.levers.filter(l => Math.abs(l.gap) > 2)));
    const one = (xs) => new Set(xs.filter(x => x != null).map(Math.round)).size === 1;
    ok(`${tag}: „Preis von Hand“ mit und ohne Angebot`, s2.rows.length >= 2 && s2.rows.some(r => r.offer == null) && s2.rows.some(r => r.offer != null), JSON.stringify(s2.rows));
    if (width >= 500) ok(`${tag}: „Preis von Hand“, die Spalten fluchten`, one(s2.rows.map(r => r.work)) && one(s2.rows.map(r => r.base)) && one(s2.rows.map(r => r.offer))
      && s2.rows.every(r => r.offer == null || r.offer < r.work), JSON.stringify(s2.rows));
    else ok(`${tag}: „Preis von Hand“, je Art ein Block in fester Reihenfolge`, s2.rows.every(r => r.name < r.wTop && r.wTop < r.bTop), JSON.stringify(s2.rows));
    ok(`${tag}: Stufe 2 ohne Querscrollen`, (await over()).sw <= (await over()).w + 1, JSON.stringify(await over()));
    const t2 = await tight();
    ok(`${tag}: Stufe 2, Überschriften mit Abstand nach oben`, t2.length === 0, JSON.stringify(t2));
    // Stufe 3: „Preise und Werte“ offen, je Reihe die Felder auf einer Linie; „Alle Kombinationen“ zu, die Zahl rechts
    await stage(3);
    await page.waitForSelector('#ws-stages .wk-pick', { timeout: 60000 }).catch(() => {});
    await idle();
    await page.evaluate(() => { const b = document.querySelector('#ws-stages #wk-values .fold__btn'); if (b?.getAttribute('aria-expanded') === 'false') b.click(); });
    await page.waitForTimeout(300);
    const s3 = await page.evaluate(() => {
      const out = [];
      for (const grid of document.querySelectorAll('#ws-stages .wk-values')) {
        const byRow = new Map();
        for (const v of [...grid.children].filter(v => v.offsetParent && v.querySelector('input'))) {
          const top = Math.round(v.getBoundingClientRect().top);
          byRow.set(top, [...(byRow.get(top) || []), Math.round(v.querySelector('input').getBoundingClientRect().top)]);
        }
        out.push(...[...byRow.values()].filter(r => r.length > 1));
      }
      const fold = document.querySelector('#ws-stages section.fold[aria-labelledby="wk-combos-fold"]');
      const head = fold?.querySelector('.fold__btn')?.getBoundingClientRect(), cnt = fold?.querySelector('.fold__count');
      return { rows: out.length, bad: out.filter(r => new Set(r).size > 1), fold: !!fold, expanded: fold?.querySelector('.fold__btn')?.getAttribute('aria-expanded'),
        hidden: !!fold?.querySelector('.fold__body')?.hasAttribute('hidden'), count: cnt?.textContent.trim() || '', gap: head && cnt ? Math.round(head.right - cnt.getBoundingClientRect().right) : null };
    });
    if (width >= 500) ok(`${tag}: „Preise und Werte“, in jeder Reihe die Felder auf einer Linie`, s3.rows >= 3 && s3.bad.length === 0, JSON.stringify(s3));
    ok(`${tag}: „Alle Kombinationen“ zu beim ersten Aufruf, rechts die Zahl`, s3.fold && s3.expanded === 'false' && s3.hidden && /^\d+ Kombinationen?$/.test(s3.count) && s3.gap != null && s3.gap <= 24,
      JSON.stringify(s3));
    ok(`${tag}: Stufe 3 ohne Querscrollen`, (await over()).sw <= (await over()).w + 1, JSON.stringify(await over()));
    const t3 = await tight();
    ok(`${tag}: Stufe 3, Überschriften mit Abstand nach oben („Annahmen der Rechnung“, „§ 14a“)`, t3.length === 0, JSON.stringify(t3));
    await ctx.close();
  }

  // S15 am iPad quer (1180 px mit Finger): Zahlenfelder der Werkstatt mit mindestens 16 px Schrift, sonst vergrößert Safari beim
  // Antippen (die Regel der Werkstatt überstimmte die der Komponenten; webkit-check fand 15 px)
  {
    const { ctx, page } = await open({ width: 1180, touch: true });
    await go(page, '/forecast');
    await page.waitForSelector('#ws-stages .wk-stair[data-stage]', { timeout: 30000 }).catch(() => {});
    await page.waitForFunction(() => document.querySelector('#ws-stages [data-role="wk-stage"]')?.getAttribute('aria-busy') === 'false', null, { timeout: 60000 }).catch(() => {});
    const res = await page.evaluate(() => [...document.querySelectorAll('#ws-stages .wk-input input')].filter(i => i.offsetParent).map(i => parseFloat(getComputedStyle(i).fontSize)));
    ok('S15 Werkstatt 1180 px mit Finger: Zahlenfelder ab 16 px Schrift', res.length >= 1 && res.every(x => x >= 16), JSON.stringify(res));
    await ctx.close();
  }

  // ── v3.15.0 (Feinschliff F1, E76 R5): aktiver Reiter sichtbar bei 390 px, Zeichen, dass der Streifen weitergeht ──
  {
    const { ctx, page } = await open({ width: 390 });
    const STRIP = `(() => {
      const strips = [...document.querySelectorAll('#view .section-tabs, #view .sichten')].filter(s => s.offsetParent);
      return strips.map(s => {
        const a = s.querySelector('.active, [aria-current="page"], [aria-pressed="true"]');
        const sr = s.getBoundingClientRect(); const ar = a?.getBoundingClientRect();
        return { cls: s.className, over: s.scrollWidth > s.clientWidth + 1, left: s.scrollLeft, max: s.scrollWidth - s.clientWidth,
          active: a ? a.textContent.trim().replace(/\\s+/g, ' ') : null,
          inside: !!ar && ar.left >= sr.left - 1 && ar.right <= sr.right + 1,
          mask: getComputedStyle(s).webkitMaskImage || getComputedStyle(s).maskImage || 'none',
          start: s.classList.contains('tabs-more-start'), end: s.classList.contains('tabs-more-end') };
      });
    })()`;
    let ueberlauf = 0;
    for (const r of ['/settings/system', '/settings/data', '/report', '/flexibility', '/bill-check', '/utility/strom?view=readings', '/household/utilities']) {
      await go(page, r);
      const res = await page.evaluate(STRIP);
      const sx = await page.evaluate(() => window.scrollX);
      ok(`F1 ${r} (390 px): Reiterleiste da, ein aktiver Reiter`, res.length >= 1 && res.every(s => s.active), JSON.stringify(res));
      for (const s of res) {
        if (s.over) ueberlauf++;
        ok(`F1 ${r} (390 px): „${s.active}“ ganz im Streifen`, s.inside, JSON.stringify(s));
        ok(`F1 ${r} (390 px): Verlauf, wo es weitergeht`, !s.over || ((s.left > 1) === s.start && (s.left < s.max - 1) === s.end && (s.start || s.end) && s.mask !== 'none'), JSON.stringify(s));
      }
      ok(`F1 ${r} (390 px): die Seite selbst rollt nicht quer`, sx === 0, String(sx));
    }
    ok('F1: Streifen, die überlaufen, gefunden', ueberlauf >= 4, String(ueberlauf));
    // Wischen zum Ende: Verlauf nur noch vorn
    await go(page, '/settings');
    const end = await page.evaluate(() => { const s = [...document.querySelectorAll('#view .section-tabs')].find(x => x.offsetParent); s.scrollLeft = s.scrollWidth; return new Promise(r => setTimeout(() => r({ start: s.classList.contains('tabs-more-start'), end: s.classList.contains('tabs-more-end') }), 200)); });
    ok('F1 nach dem Wischen ans Ende: Verlauf nur am Anfang', end.start && !end.end, JSON.stringify(end));
    await ctx.close();
  }
  // ── v3.15.0 (Feinschliff F2, A5-04): das Symbol steht nicht allein über einem langen Kartentitel ──
  for (const width of [390, 1024]) {
    const { ctx, page } = await open({ width });
    let titel = 0;
    for (const r of ['/dashboard', '/utility/strom?view=balance', '/utility/gas?view=balance', '/contracts', '/figures', '/settings/data']) {
      await go(page, r);
      const res = await page.evaluate(() => {
        const out = []; let n = 0;
        for (const h of document.querySelectorAll('#view .card__title')) {
          const svg = h.firstElementChild;
          if (!svg || svg.tagName.toLowerCase() !== 'svg' || !h.offsetParent) continue;
          if (h.querySelector(':scope > .btn, :scope > button:not(.info-btn), :scope > .card__title-action, :scope > .seg, :scope > select, :scope > a')) continue;
          const text = [...h.childNodes].find(x => x.nodeType === 3 && x.textContent.trim());
          if (!text) continue;
          const rg = document.createRange(); rg.selectNodeContents(text);
          const first = rg.getClientRects()[0]; const s = svg.getBoundingClientRect();
          if (!first) continue;
          n++;
          if (first.top >= s.bottom - 1 || first.left < s.right - 1) out.push(`${h.textContent.trim().slice(0, 40)}: Text ab ${Math.round(first.top)}/${Math.round(first.left)}, Symbol bis ${Math.round(s.bottom)}/${Math.round(s.right)}`);
        }
        return { n, out };
      });
      titel += res.n;
      ok(`F2 ${r} (${width} px): erste Titelzeile neben dem Symbol`, res.out.length === 0, res.out.slice(0, 4).join(' | '));
    }
    ok(`F2 (${width} px): Titel mit Symbol gefunden`, titel >= 8, String(titel));
    await ctx.close();
  }

  // breit mit Maus: die Reiter brechen um, kein Verlauf
  {
    const { ctx, page } = await open({ width: 1280 });
    await go(page, '/settings/system');
    const res = await page.evaluate(() => { const s = document.querySelector('#view .section-tabs'); return { over: s.scrollWidth > s.clientWidth + 1, cls: s.className }; });
    ok('F1 breit (1280 px): Reiter ohne Wischen, kein Verlauf', !res.over && !/tabs-more/.test(res.cls), JSON.stringify(res));
    await ctx.close();
  }
  // v3.15.0 (Feinschliff fs3, fs-F1) — iPad (1024 px mit Finger, pointer: coarse): die Reiter in einer Zeile, der aktive im Streifen
  {
    const { ctx, page } = await open({ width: 1024, touch: true });
    const coarse = await page.evaluate(() => matchMedia('(pointer: coarse)').matches);
    for (const r of ['/settings/system', '/flexibility', '/utility/strom?view=readings']) {
      await go(page, r);
      const res = await page.evaluate(() => [...document.querySelectorAll('#view .section-tabs, #view .sichten')].filter(s => s.offsetParent).map(s => {
        const tabs = [...s.children].filter(c => c.offsetParent);
        const a = s.querySelector('.active, [aria-current="page"], [aria-pressed="true"]');
        const sr = s.getBoundingClientRect(); const ar = a?.getBoundingClientRect();
        return { rows: new Set(tabs.map(x => Math.round(x.getBoundingClientRect().top))).size, inside: !!ar && ar.left >= sr.left - 1 && ar.right <= sr.right + 1 };
      }));
      ok(`F1 iPad ${r} (1024 px, Finger): Reiter in einer Zeile, der aktive im Streifen`, coarse && res.length >= 1 && res.every(s => s.rows === 1 && s.inside),
        JSON.stringify({ coarse, res }));
    }
    await ctx.close();
  }
} finally {
  await browser.close();
  proc.kill();
  rmSync(dataDir, { recursive: true, force: true });
}
console.log(`\n  sichtung-layout: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
