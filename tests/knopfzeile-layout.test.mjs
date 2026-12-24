// =====================================================================
// v3.14.0 — Knopfzeile und Satz darunter: Abstand im echten Browser.
//
//   node tests/knopfzeile-layout.test.mjs            (Chromium)
//   ET_BROWSER=webkit node tests/knopfzeile-layout.test.mjs   (Safari-Engine, von Hand)
//
// Unter einer Knopfzeile (`.section-actions`) folgt in Karten oft ein Satz (`.settings-card__hint`, eine Infobox). Der
// Hinweis einer Karte rückt mit negativem Rand an den Titel heran; direkt unter Knöpfen klebte er deshalb an ihnen
// (Einstellungen → Für dich → Nutzungsstufe: „Neu einrichten fragt …“ unter „Neu einrichten · Anleitung · Was kann ich auf
// welcher Stufe?“). Geprüft: der Fall selbst bei 320 und 1440 px, hell und dunkel, dazu jede Seite der App, auf der eine
// Knopfzeile einen Satz über sich hat: mindestens MIN_GAP px Luft, keine Überlappung.
// Port: ET_KNOPF_PORT (sonst ein freier).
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
const ENGINE = process.env.ET_BROWSER === 'webkit' ? 'webkit' : 'chromium';
/** Mindestabstand zwischen der Unterkante der Knöpfe und dem Satz darunter (px). */
const MIN_GAP = 8;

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

const dataDir = mkdtempSync(join(tmpdir(), 'et-knopf-'));
cpSync(join(ROOT, 'demo-data'), dataDir, { recursive: true });
const port = Number(process.env.ET_KNOPF_PORT) || await freePort();
const proc = spawn('php', ['-S', `127.0.0.1:${port}`, 'router.php'], {
  cwd: ROOT, env: { ...process.env, ET_DATA_DIR: dataDir, ET_LOG_DEST: 'null', ET_AUTH: 'off', ET_WEATHER: 'off' }, stdio: 'ignore',
});
guardServer(proc);
const BASE = `http://127.0.0.1:${port}/`;
for (let i = 0; i < 40; i++) {
  const up = await fetch(`${BASE}api.php/api/health`).then(r => r.status < 500).catch(() => false);
  if (up) break;
  await new Promise(r => setTimeout(r, 250));
}

const browser = await pw[ENGINE].launch();

async function open({ width, theme = 'light', level = 'expert' }) {
  const mobile = width < 500;
  const ctx = await browser.newContext({ viewport: { width, height: mobile ? 844 : 900 }, isMobile: mobile && ENGINE === 'chromium', hasTouch: mobile,
    deviceScaleFactor: 1, locale: 'de-DE', colorScheme: theme, serviceWorkers: 'block' });
  const page = await ctx.newPage();
  await page.goto(BASE, { waitUntil: 'domcontentloaded' });
  await page.evaluate(async (lvl) => {
    await fetch('api.php/api/settings', { method: 'PATCH', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ ui_level: lvl, language: 'de', setup_pending: false }) });
  }, level);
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

/** Im Browser: je sichtbarer Knopfzeile mit einem Satz direkt darunter der Abstand (Unterkante der Knöpfe bis Oberkante Satz). */
const measure = () => {
  const vis = (el) => { const b = el.getBoundingClientRect(); const s = getComputedStyle(el); return b.width > 1 && b.height > 1 && s.display !== 'none' && s.visibility !== 'hidden'; };
  const out = [];
  for (const row of document.querySelectorAll('#view .section-actions')) {
    if (!vis(row) || !row.querySelector('.btn')) continue;
    let next = row.nextElementSibling;
    while (next && !vis(next)) next = next.nextElementSibling;
    if (!next || !(next.matches('p, .infobox, .settings-card__hint'))) continue;
    const btnBottom = Math.max(...[...row.querySelectorAll('.btn')].filter(vis).map(b => b.getBoundingClientRect().bottom));
    const textTop = next.getBoundingClientRect().top;
    out.push({ gap: Math.round(textTop - btnBottom), what: `${String(row.closest('.card')?.querySelector('.card__title')?.textContent || '').trim().slice(0, 40)} → ${String(next.textContent).trim().slice(0, 40)}`,
      role: next.getAttribute('data-role') || '' });
  }
  return out;
};

const ROUTES = ['/settings', '/settings/display', '/settings/data', '/settings/access', '/settings/expert', '/settings/system',
  '/household/meters', '/household/people', '/household/utilities', '/household/building',
  '/connections', '/connections/reading', '/connections/homeassistant', '/connections/homeassistant/meters', '/connections/homeassistant/notifications',
  '/connections/homeassistant/templates', '/connections/weather', '/connections/evcc', '/connections/calendar', '/connections/ai', '/connections/keys',
  '/connections/homenet', '/dashboard', '/zaehlerstaende', '/inbox', '/utility/gas', '/utility/gas/contracts', '/contracts', '/tariffs', '/bill-check',
  '/analysis', '/forecast', '/flexibility', '/report', '/todo', '/todo/dates', '/help'];

try {
  // ── Der gemeldete Fall: Nutzungsstufe, „Neu einrichten“ und der Satz darunter ──
  for (const width of [320, 1440]) for (const theme of ['light', 'dark']) {
    const { ctx, page } = await open({ width, theme });
    await go(page, '/settings');
    await page.waitForSelector('#view [data-role="setup-restart-hint"]', { timeout: 8000 }).catch(() => {});
    const rows = await page.evaluate(measure);
    const hint = rows.find(r => r.role === 'setup-restart-hint');
    ok(`${ENGINE} ${width} px ${theme}: Nutzungsstufe — Satz „Neu einrichten fragt …“ mit Abstand unter den Knöpfen (≥ ${MIN_GAP} px)`,
      !!hint && hint.gap >= MIN_GAP, hint ? `${hint.gap} px` : 'Satz nicht gefunden');
    await ctx.close();
  }

  // ── Dieselbe Form überall: jede Knopfzeile mit einem Satz direkt darunter ──
  for (const width of [320, 1440]) {
    const { ctx, page } = await open({ width });
    let found = 0;
    for (const r of ROUTES) {
      await go(page, r);
      const rows = await page.evaluate(measure);
      found += rows.length;
      const bad = rows.filter(x => x.gap < MIN_GAP);
      ok(`${ENGINE} ${width} px: ${r} — Satz unter einer Knopfzeile mit Abstand`, bad.length === 0, bad.map(b => `${b.gap} px: ${b.what}`).join(' | '));
    }
    ok(`${ENGINE} ${width} px: Knopfzeilen mit Satz darunter gefunden (mindestens 2 Seiten)`, found >= 2, String(found));
    await ctx.close();
  }
} finally {
  await browser.close();
  proc.kill();
  rmSync(dataDir, { recursive: true, force: true });
}
console.log(`\nknopfzeile-layout (${ENGINE}): ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
