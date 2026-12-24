// =====================================================================
// v3.14.0 (Onboarding O5) — Layout von Hauszustand und Banner im echten Browser (aus der Probe O3).
//
//   node tests/onboarding-layout.test.mjs
//
// Ein markierter Beispielhaushalt (Hauszustand „Beispiel“ oben und Banner unten zugleich), dazu „Abmelden“ in der
// Kopfleiste wie mit Passwort-Anmeldung. Je Sprache (fr, de, nl: die längsten) und Breite (320, 375, 1280 px) auf
// Übersicht, Zählerstände, Hilfe und Daten und Sicherung:
//   L1 die Seite scrollt nicht quer, die Kopfleiste ragt nicht über (oder nicht mehr als ohne den Hauszustand)
//   L2 Zählerstände: „Speichern“ liegt nicht unter dem Banner
//   L3 Daten und Sicherung: die Speicherleiste der Einstellungen liegt nicht unter dem Banner
//   L4 v3.14.0 (O7b) — der Hauszustand in allen fünf Zuständen (die längsten Texte und Namen): am Mac oben in der
//      Seitenleiste vor der Navigation, schmal in der Kopfleiste neben dem Logo; ganz sichtbar, kein Text abgeschnitten,
//      kein Querscrollen, die Kopfleiste nicht breiter als ohne ihn; genau eine Anzeige
//   L5 v3.14.0 — Fuß der Dialoge bei 320 und 390 px (fr, de, nl): die Dialoge des Einstiegs mit drei Knöpfen
//      („Beispielhaushalt verlassen“, „Umzug aus einer anderen App“, „Messkonzept“) und als Stichprobe zwei mit zwei
//      Knöpfen („Neu anfangen“, die Rückfrage „Beispielhaushalt ansehen?“): jeder Knopf ganz im Dialog (links und rechts),
//      nichts ragt aus dem Knopf, höchstens zwei Zeilen je Knopf
//   L6 v3.14.0 — Leiste des Beispielhaushalts für ein Mitglied bei 320 px (fr, de, nl): höchstens zwei Zeilen, das ×
//      nicht allein in einer Zeile, kein Text gekürzt
//   L7 v3.14.0 — Übersicht, „Was ist zu tun?“ bei 320 und 390 px (fr, de, nl): die Marke „Zuständig: …“ bricht um,
//      statt abgeschnitten zu werden (erfundener langer Name an einem überfälligen Termin)
//   L8 v3.14.0 — die nächste Aktion (de, hell und dunkel, 320, 375 und 1280 px; einmal mit „Bewegung reduzieren“): je
//      Bildschirm des Einstiegs genau ein hervorgehobener Knopf (blau gefüllt; ist die nächste Aktion eine gefährliche
//      Bestätigung, rot), er ist die erwartete Aktion, ganz zu sehen, Schrift darauf mindestens 4,5:1. Beim Öffnen eines
//      Schritts oder Dialogs pulsiert er genau einmal (etwa 1 s, ein Durchlauf; ein ausgeschalteter Knopf erst, wenn er
//      angeht), mit „Bewegung reduzieren“ nie; die Liste „Erste Schritte“ pulsiert nicht. Bildschirme: alle Schritte des
//      Assistenten (mit Entwurf, Rechnungen ohne Auslesen), Beispielhaushalt wählen, „Du hast schon Daten“ (nur Karten,
//      kein Knopf hervorgehoben), Dialoge „Beispielhaushalt verlassen“, „Neu anfangen“, Rückfrage „Beispielhaushalt
//      ansehen?“, Karte des Hauszustands, Willkommen, Liste „Erste Schritte“ auf der Übersicht und in der Hilfe.
// JSDOM kennt kein Layout, deshalb Chromium (Playwright). Port: ET_ONB_LAYOUT_PORT (sonst ein freier).
//   L9 v3.14.0 — „Stand von der letzten Rechnung“ auf „Zählerstände“ (Zähler ohne Stand), 7 Sprachen, 320, 375 und 1280 px:
//      ganz in der Karte, keine Beschriftung abgeschnitten, kein Querscrollen
//   L10 v3.14.0 — „Erledigt“ in „Wieder in Betrieb“ (Hilfe und Übersicht, 320, 390, 768 und 1280 px, hell und dunkel, ein
//      und zwei Punkte): sitzt wie „Eigene Erinnerung anlegen“ an der Kante des Satzes, gleicher Abstand, im Punkt
//   L11 v3.14.0 — „Bestand an einem früheren Tag“ am Tank (Assistent und Dialog „Neuer Zähler“), 7 Sprachen, 320, 375, 768
//      und 1280 px: Felder und Satz ganz im Dialog, nichts abgeschnitten, kein Querscrollen
// ET_ONB_LAYOUT_ONLY=L8 (Komma-Liste L1, L5, L8, L9, L10, L11; L1 steht für L1–L4, L5 für L5–L7): nur diese Teile, etwa für Gegenproben.
// Grenze: L1–L4 nur die erste Sicht der vier Seiten; Dialoge nur in L5 und L8.
// =====================================================================
import { spawn } from 'node:child_process';
import { createRequire } from 'node:module';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { guardServer } from './server-guard.mjs';   // v3.15.0 — Server endet mit der Suite

const require = createRequire(import.meta.url);
const pw = require('playwright');
const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const started = Date.now();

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
const port = Number(process.env.ET_ONB_LAYOUT_PORT) || await freePort();
const dataDir = mkdtempSync(join(tmpdir(), 'et-onb-layout-'));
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
// v3.14.0 — nur einzelne Teile (unbekannte Teile sind ein Fehler: sonst liefe nichts und die Suite wäre grün)
const PARTS = ['L1', 'L5', 'L8', 'L9', 'L10', 'L11'];
const ONLY = String(process.env.ET_ONB_LAYOUT_ONLY || '').split(',').map(x => x.trim()).filter(Boolean);
const part = (p) => !ONLY.length || ONLY.includes(p);
const LOGOUT = { fr: 'Se déconnecter', de: 'Abmelden', nl: 'Afmelden' };
const ROUTES = ['#/dashboard', '#/zaehlerstaende', '#/help', '#/settings/data'];
// v3.14.0 (O7b) — je Zustand die längste Form: zweistellige Zahlen, der längste Name eines Beispielhaushalts
const HS_STATES = [
  ['neu', { hs: { state: 'new', basics_done: 0, basics_total: 8 } }],
  ['Beispiel', { hs: { state: 'demo' }, marker: { persona: 'eigenheim-modern' } }],
  ['Einrichtung', { hs: { state: 'setup', basics_done: 10, basics_total: 12 } }],
  ['Einrichtung leise', { hs: { state: 'setup', basics_done: 10, basics_total: 12 }, hidden: true }],
  ['eingerichtet', { hs: { state: 'ready', basics_done: 12, basics_total: 12 }, stage: { group: 'advanced', done: 3, total: 7 } }],
  ['wieder in Betrieb', { hs: { state: 'restored' }, restore: { active: true, known: true, done: 10, total: 12 } }],
  ['wieder in Betrieb (Mitglied)', { hs: { state: 'restored' }, role: 'member' }],
];

let browser = null;
try {
  let up = false;
  for (let i = 0; i < 100 && !up; i++) { try { up = (await fetch(BASE + 'api.php/api/health')).ok; } catch { await new Promise(r => setTimeout(r, 100)); } }
  ok('Testserver läuft', up);
  ok('ET_ONB_LAYOUT_ONLY nennt nur bekannte Teile', ONLY.every(p => PARTS.includes(p)), ONLY.join(','));
  await api('GET', '/api/settings');
  await api('POST', '/api/demo/import', { force: true, persona: 'mieterin' });
  // Grundlagen offen (ohne Stromvertrag): bis O7b stand dann der Kopf-Hinweis „Einrichtung n von m“ neben dem Kennzeichen
  for (const c of await api('GET', '/api/utility/strom/contracts')) await api('DELETE', `/api/utility/strom/contracts/${c.id}`);
  const s = JSON.parse(readFileSync(join(dataDir, 'settings.json'), 'utf8'));
  browser = await pw.chromium.launch();
  for (const lang of part('L1') ? ['fr', 'de', 'nl'] : []) {
    writeFileSync(join(dataDir, 'settings.json'), JSON.stringify({ ...s, language: lang, setup_pending: false, weather_auto_fill: false }));
    for (const width of [320, 375, 1280]) {
      const mobile = width < 900;
      const ctx = await browser.newContext({ viewport: { width, height: 740 }, isMobile: mobile, hasTouch: mobile, deviceScaleFactor: 1, serviceWorkers: 'block' });
      const page = await ctx.newPage();
      await page.goto(BASE + '#/dashboard');
      const ready = await page.waitForSelector('#household-demo-bar', { timeout: 20000 })
        .then(() => page.waitForSelector('#household-state[data-state="demo"]:not([hidden])', { timeout: 20000 }))
        .then(() => true, () => false);
      ok(`${lang} ${width}px: Banner und Hauszustand da`, ready);
      if (!ready) { await ctx.close(); continue; }
      // „Abmelden“ wie bei Passwort-Anmeldung (die längste Kopfleiste)
      await page.evaluate((label) => {
        const b = document.createElement('button');
        b.id = 'logout-btn'; b.className = 'topbar__btn topbar__btn--text'; b.textContent = label;
        document.querySelector('.topbar__actions').prepend(b);
      }, LOGOUT[lang]);
      for (const route of ROUTES) {
        await page.evaluate((h) => { location.hash = h; }, route);
        await page.waitForFunction((h) => location.hash === h && !!document.querySelector('#view > *') && !document.querySelector('#view .loading'), route, { timeout: 15000 }).catch(() => {});
        await page.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});
        await page.waitForTimeout(150);
        const m = await page.evaluate(() => {
          const r = (el) => el && !el.hidden ? el.getBoundingClientRect() : null;
          const bar = r(document.getElementById('household-demo-bar'));
          const top = document.querySelector('.topbar');
          const sticky = r(document.querySelector('.readings-entry__sticky:not([hidden])'));
          const hit = (a, b) => !!(a && b && a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom);
          const hs = document.getElementById('household-state');
          const d = hs?.style.display;
          if (hs) hs.style.display = 'none';
          const baseOver = top.scrollWidth - top.clientWidth;
          if (hs) hs.style.display = d || '';
          return { baseOver, sw: document.documentElement.scrollWidth, topOver: top.scrollWidth - top.clientWidth, stickyHit: hit(bar, sticky) };
        });
        ok(`${lang} ${width}px ${route}: L1 kein Querscrollen, Kopfleiste ohne Überstand durch den Hauszustand`, m.sw <= width && m.topOver <= Math.max(0, m.baseOver), JSON.stringify(m));
        if (route === '#/zaehlerstaende') ok(`${lang} ${width}px: L2 Speichern der Zählerstände nicht unter dem Banner`, !m.stickyHit, JSON.stringify(m));
        if (route === '#/settings/data') {
          const inp = await page.$('[data-key="attachments_max_mb"] input, input[data-key="attachments_max_mb"]');
          if (inp) { await inp.fill('12'); await inp.dispatchEvent('input'); await page.waitForSelector('[data-role="savebar"]:not([hidden])', { timeout: 3000 }).catch(() => {}); }
          const sv = await page.evaluate(() => {
            const r = (el) => el && !el.hidden ? el.getBoundingClientRect() : null;
            const save = document.querySelector('[data-role="savebar"]');
            save?.scrollIntoView?.({ block: 'end' });
            const bar = r(document.getElementById('household-demo-bar'));
            const sb = r(save);
            return { field: true, visible: !!sb, hit: !!(bar && sb && bar.top < sb.bottom && sb.top < bar.bottom && bar.left < sb.right && sb.left < bar.right) };
          });
          ok(`${lang} ${width}px: L3 Speicherleiste der Einstellungen sichtbar und nicht unter dem Banner`, !!inp && sv.visible && !sv.hit, JSON.stringify({ ...sv, field: !!inp }));
        }
      }
      // L4 (O7b) — jeder Zustand an seinem Ort, ganz sichtbar, nichts abgeschnitten (gezeichnet über das Modul der Seite)
      await page.evaluate(() => { location.hash = '#/dashboard'; });
      await page.waitForFunction(() => !!document.querySelector('#view > *') && !document.querySelector('#view .loading'), null, { timeout: 15000 }).catch(() => {});
      const hsm = await page.evaluate(async (states) => {
        const C = await import(new URL('public/js/components/household-state.js', location.href).href);
        const L = await import(new URL('public/js/lib/household-state.js', location.href).href);
        const top = document.querySelector('.topbar');
        const out = [];
        for (const [name, o] of states) {
          const el = C.renderHouseholdState(L.householdView(o));
          const r = el.getBoundingClientRect();
          const shown = [...el.querySelectorAll('.hs__label, .hs__sub, .hs__short')].filter(x => x.getClientRects().length > 0);
          const d = el.style.display;
          el.style.display = 'none';
          const baseOver = top.scrollWidth - top.clientWidth;
          el.style.display = d;
          const side = document.getElementById('sidebar').getBoundingClientRect();
          out.push({ name, where: el.parentElement?.id === 'sidebar' && el.nextElementSibling?.id === 'primary-nav' ? 'side'
              : el.parentElement?.classList.contains('topbar__brand') ? 'top' : 'elsewhere',
            count: document.querySelectorAll('#household-state').length, sw: document.documentElement.scrollWidth, topOver: top.scrollWidth - top.clientWidth, baseOver,
            inView: r.width > 0 && r.height > 0 && r.left >= 0 && r.right <= innerWidth + 0.5 && r.top >= 0,
            inSide: el.parentElement?.id !== 'sidebar' || (r.left >= side.left && r.right <= side.right + 0.5),
            clipped: shown.filter(x => x.scrollWidth > x.clientWidth + 1).map(x => x.textContent), text: shown.map(x => x.textContent).join(' | ') });
        }
        return out;
      }, HS_STATES);
      for (const x of hsm) {
        ok(`${lang} ${width}px: L4 Hauszustand ${x.name} ${mobile ? 'in der Kopfleiste neben dem Logo' : 'oben in der Seitenleiste'}, eine Anzeige`,
          x.where === (mobile ? 'top' : 'side') && x.count === 1, JSON.stringify(x));
        ok(`${lang} ${width}px: L4 Hauszustand ${x.name} ganz sichtbar, Text nicht abgeschnitten, kein Querscrollen, Kopfleiste ohne Überstand`,
          x.inView && x.inSide && !x.clipped.length && x.sw <= width && x.topOver <= Math.max(0, x.baseOver), JSON.stringify(x));
      }
      await ctx.close();
    }
  }

  // ── L5–L7 (v3.14.0) — Dialogfuß, Leiste als Mitglied, Marken in „Was ist zu tun?“ ─────────────────────────────────
  // erfundener Name an einem überfälligen Termin (zehn Tage vor heute: steht in „Was ist zu tun?“, unabhängig vom Datum)
  const due = new Date(Date.now() - 10 * 86400000);
  const iso = `${due.getFullYear()}-${String(due.getMonth() + 1).padStart(2, '0')}-${String(due.getDate()).padStart(2, '0')}`;
  await api('POST', '/api/reminders', { title: 'Heizung warten lassen', category: 'custom', next_due: iso, recurrence: 'none',
    assignee: 'Annabelle-Marie Musterfrau-Beispielname' });
  await api('POST', '/api/reminders', { title: 'Zähler ablesen', category: 'custom', next_due: iso, recurrence: 'none', assignee: 'Anna Muster' });
  const s2 = JSON.parse(readFileSync(join(dataDir, 'settings.json'), 'utf8'));
  /** Im Browser: Maße der Fußknöpfe des obersten Dialogs. */
  const footOf = () => {
    const m = [...document.querySelectorAll('#modal-root .modal')].pop();
    if (!m) return { missing: true };
    const mr = m.getBoundingClientRect();
    const btns = [...m.querySelectorAll('.modal__foot .btn:not([hidden])')].map(b => {
      const r = b.getBoundingClientRect();
      const w = document.createTreeWalker(b, NodeFilter.SHOW_TEXT);
      const rects = [];
      let n;
      while ((n = w.nextNode())) { if (!n.nodeValue.trim()) continue; const rg = document.createRange(); rg.selectNodeContents(n); rects.push(...rg.getClientRects()); }
      const lines = new Set(rects.filter(x => x.width > 0 && x.height > 8).map(x => Math.round(x.top))).size;
      return { act: b.dataset.act, text: b.textContent.trim().slice(0, 30), left: Math.round(r.left - mr.left), right: Math.round(mr.right - r.right), lines, over: b.scrollWidth - b.clientWidth };
    });
    return { title: m.querySelector('.modal__title')?.textContent || '', n: btns.length, bad: btns.filter(b => b.left < 0 || b.right < 0 || b.lines > 2 || b.over > 1), sw: document.documentElement.scrollWidth };
  };
  const DIALOGS = [
    ['Beispielhaushalt verlassen', 3, 'components/demo-leave.js', 'openDemoLeave', [{ reload: false }]],
    ['Umzug aus einer anderen App', 3, 'components/household-import.js', 'openHouseholdImport', []],
    ['Messkonzept', 3, 'components/concept-wizard.js', 'openConceptWizard', []],
    ['Neu anfangen (Stichprobe)', 2, 'components/household-reset.js', 'openHouseholdReset', [{ reload: false }]],
    ['Rückfrage „Beispielhaushalt ansehen?“ (Stichprobe)', 2, 'lib/demo.js', 'loadDemo', [{ persona: 'mieterin' }]],
  ];
  for (const lang of part('L5') ? ['fr', 'de', 'nl'] : []) {
    writeFileSync(join(dataDir, 'settings.json'), JSON.stringify({ ...s2, language: lang, setup_pending: false, weather_auto_fill: false, ui_level: 'expert' }));
    for (const width of [320, 390]) {
      const ctx = await browser.newContext({ viewport: { width, height: 740 }, isMobile: true, hasTouch: true, deviceScaleFactor: 1, serviceWorkers: 'block' });
      const page = await ctx.newPage();
      await page.goto(BASE + '#/dashboard');
      const ready = await page.waitForSelector('#household-demo-bar', { timeout: 20000 }).then(() => true, () => false);
      ok(`${lang} ${width}px: L5–L7 Übersicht mit Banner geladen`, ready);
      if (!ready) { await ctx.close(); continue; }
      await page.waitForFunction(() => !!document.querySelector('#view > *') && !document.querySelector('#view .loading'), null, { timeout: 15000 }).catch(() => {});
      await page.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});
      // L7 — Marke „Zuständig: …“ in „Was ist zu tun?“, auf „Zu tun“ und unter Termine: der lange Name bricht um, der kurze
      // („Anna Muster“) steht in einer Zeile (kein Umbruch mitten im Wort, wo eine Zeile reicht)
      const chipsOf = () => page.evaluate(() => [...document.querySelectorAll('#view .chip--assignee')].map(c => {
        const r = c.getBoundingClientRect();
        const box = (c.closest('li, tr, .card') || document.getElementById('view')).getBoundingClientRect();
        const w = document.createTreeWalker(c, NodeFilter.SHOW_TEXT); const rects = []; let n;
        // sichtbarer Text (ohne die Beschriftung für Vorleser, die abseits steht)
        while ((n = w.nextNode())) { if (!n.nodeValue.trim() || n.parentElement?.closest('.sr-only')) continue; const rg = document.createRange(); rg.selectNodeContents(n); rects.push(...rg.getClientRects()); }
        const lines = new Set(rects.filter(x => x.width > 0 && x.height > 4).map(x => Math.round(x.top))).size;
        return { text: c.textContent.trim(), short: /Anna Muster/.test(c.textContent), lines, over: c.scrollWidth - c.clientWidth,
          out: Math.round(r.right - box.right), ell: getComputedStyle(c).textOverflow === 'ellipsis' && c.scrollWidth > c.clientWidth };
      }));
      for (const [where, route] of [['Übersicht „Was ist zu tun?“', null], ['„Zu tun“', '#/todo'], ['Termine', '#/todo/dates']]) {
        if (route) {
          await page.evaluate((h) => { location.hash = h; }, route);
          await page.waitForFunction((h) => location.hash === h && !!document.querySelector('#view .chip--assignee') && !document.querySelector('#view .loading'), route, { timeout: 15000 }).catch(() => {});
          await page.waitForTimeout(150);
        }
        const chips = await chipsOf();
        ok(`${lang} ${width}px: L7 ${where}: Marke „Zuständig: …“ ganz zu lesen (langer Name bricht um, kurzer in einer Zeile, nichts abgeschnitten oder über den Rand)`,
          chips.some(c => !c.short) && chips.every(c => c.over <= 1 && c.out <= 0 && !c.ell && (!c.short || c.lines === 1)), JSON.stringify(chips));
      }
      await page.evaluate(() => { location.hash = '#/dashboard'; });
      await page.waitForFunction(() => location.hash === '#/dashboard' && !!document.querySelector('#view > *') && !document.querySelector('#view .loading'), null, { timeout: 15000 }).catch(() => {});
      // L5 — Fuß je Dialog
      for (const [name, n, mod, fn, args] of DIALOGS) {
        await page.evaluate(([mod, fn, args]) => { import(new URL(`public/js/${mod}`, location.href).href).then(m => { m[fn](...args)?.catch?.(() => {}); }); }, [mod, fn, args]);
        const open = await page.waitForSelector('#modal-root .modal .modal__foot .btn', { timeout: 10000 }).then(() => true, () => false);
        await page.waitForTimeout(250);
        const m = open ? await page.evaluate(footOf) : { missing: true };
        // „Zurück“ fehlt im ersten Schritt des Messkonzepts: dort zwei sichtbare Knöpfe, im Fuß stehen drei
        ok(`${lang} ${width}px: L5 Dialog „${name}“ (${n} Knöpfe im Fuß): jeder ganz im Dialog, höchstens zwei Zeilen je Knopf, nichts ragt heraus`,
          open && !m.missing && m.n >= 2 && m.n <= n && m.bad.length === 0 && m.sw <= width, JSON.stringify(m));
        await page.evaluate(() => import(new URL('public/js/components/modal.js', location.href).href).then(m => m.closeAllModals('navigation')));
        await page.waitForFunction(() => !document.querySelector('#modal-root .modal'), null, { timeout: 5000 }).catch(() => {});
      }
      // L6 — Leiste des Beispielhaushalts für ein Mitglied (320 px)
      // (der kürzeste und der längste Name eines Beispielhaushalts; wer verlassen kann, sagt dort die Karte des Hauszustands)
      for (const persona of width === 320 ? ['mieterin', 'eigenheim-modern'] : []) {
        const bar = await page.evaluate(async (persona) => {
          const B = await import(new URL('public/js/components/demo-banner.js', location.href).href);
          const el = B.mountDemoBanner({ persona, loaded_at: '2026-11-20T10:00:00+01:00' }, { demo: false, role: 'member' });
          el.hidden = false;
          await new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)));
          const boxes = [];
          const w = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
          let n;
          while ((n = w.nextNode())) { if (!n.nodeValue.trim()) continue; const rg = document.createRange(); rg.selectNodeContents(n); boxes.push(...[...rg.getClientRects()].filter(x => x.width > 0 && x.height > 8)); }
          const close = el.querySelector('.demo-bar__close').getBoundingClientRect();
          const rows = [];
          for (const b of [...boxes, close]) {
            const row = rows.find(x => b.top < x.bottom - 2 && x.top < b.bottom - 2);
            if (row) { row.top = Math.min(row.top, b.top); row.bottom = Math.max(row.bottom, b.bottom); row.n++; } else rows.push({ top: b.top, bottom: b.bottom, n: 1 });
          }
          const closeRow = rows.find(x => close.top < x.bottom - 2 && x.top < close.bottom - 2);
          const cut = [...el.querySelectorAll('.demo-bar__text')].filter(p => p.scrollHeight > p.clientHeight + 1 || p.scrollWidth > p.clientWidth + 1).map(p => p.textContent);
          return { rows: rows.length, closeAlone: !closeRow || closeRow.n < 2, cut, h: Math.round(el.getBoundingClientRect().height), text: el.textContent.replace(/\s+/g, ' ').trim() };
        }, persona);
        // „Zur Miete“: höchstens zwei Zeilen. Der längste Name braucht neben dem × eine dritte Zeile; gekürzt wird nie
        const most = persona === 'mieterin' ? 2 : 3;
        ok(`${lang} 320px: L6 Leiste des Beispielhaushalts „${persona}“ als Mitglied: höchstens ${most} Zeilen, das × nicht allein, kein Text gekürzt`,
          bar.rows <= most && !bar.closeAlone && bar.cut.length === 0, JSON.stringify(bar));
      }
      await ctx.close();
    }
  }

  // ── L8 (v3.14.0) — die nächste Aktion: ein hervorgehobener Knopf je Bildschirm, ein Puls beim Öffnen ──────────────────
  // hervorgehoben = blau gefüllt oder rot gefüllt (die stillen roten Kreuze und Umrisse zählen nicht)
  const HL = '.btn--primary, .btn--danger:not(.btn--icon):not(.btn--quiet)';
  /** Im Browser: hervorgehobene Knöpfe im Container (oberster Dialog oder Selektor), ihre Kennung, Lage und Kontrast. */
  function highlightIn([sel, hl]) {
    const box = sel === 'modal' ? [...document.querySelectorAll('#modal-root .modal')].pop() : document.querySelector(sel);
    if (!box) return { missing: true };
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
    const vis = (el) => el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden' && !el.closest('[hidden]');
    const list = [...box.querySelectorAll(hl)].filter(vis);
    const b = list[0];
    const out = { n: list.length, acts: list.map(x => x.dataset.act || x.dataset.role || x.textContent.trim().slice(0, 30)), disabled: !!b?.disabled, cards: box.querySelectorAll('.setup-start__card').length };
    if (b) {
      const bg = bgOf(b);
      out.contrast = ratio(blend(parse(getComputedStyle(b).color), bg), bg);
      const r = b.getBoundingClientRect(); const br = box.getBoundingClientRect();
      out.inside = r.width > 0 && r.left >= br.left - 0.5 && r.right <= br.right + 0.5 && r.left >= -0.5 && r.right <= innerWidth + 0.5;
    }
    return out;
  }
  // ET_ONB_L8_QUICK=1 (für Gegenproben): nur hell 375 px, mit und ohne „Bewegung reduzieren“
  const L8_COMBOS = process.env.ET_ONB_L8_QUICK === '1' ? [['light', 375, false], ['light', 375, true]]
    : [['light', 320, false], ['dark', 320, false], ['light', 375, false], ['dark', 375, false], ['light', 1280, false], ['dark', 1280, false], ['light', 375, true]];
  for (const [theme, width, reduce] of part('L8') ? L8_COMBOS : []) {
    const tag = `L8 ${theme} ${width}px${reduce ? ' Bewegung reduziert' : ''}`;
    // ein neues Haus: der Assistent öffnet von selbst
    await api('PATCH', '/api/settings', { language: 'de' });
    await api('POST', '/api/household/reset', { mode: 'empty', confirm: 'NEU' });
    const mobile = width < 900;
    const ctx = await browser.newContext({ viewport: { width, height: 760 }, isMobile: mobile, hasTouch: mobile, deviceScaleFactor: 1, serviceWorkers: 'block',
      reducedMotion: reduce ? 'reduce' : 'no-preference' });
    // jeder Puls (Ereignis animationstart der Animation „et-pulse“) mit Knopf, Schritt, Durchläufen und Dauer
    await ctx.addInitScript((th) => {
      window.__pulses = [];
      document.addEventListener('animationstart', (e) => {
        if (e.animationName !== 'et-pulse') return;
        const cs = getComputedStyle(e.target);
        window.__pulses.push({ act: e.target.dataset?.act || e.target.dataset?.role || '', step: document.querySelector('#modal-root [data-role="setup-body"]')?.dataset.step || '',
          count: cs.animationIterationCount, dur: parseFloat(cs.animationDuration) });
      }, true);
      const set = () => document.documentElement.setAttribute('data-theme', th);
      set(); document.addEventListener('DOMContentLoaded', set);
    }, theme);
    const page = await ctx.newPage();
    const pulses = () => page.evaluate(() => window.__pulses.length);
    /** Ein Bildschirm: genau ein hervorgehobener Knopf `want`; Pulse seit `since` (nie mit „Bewegung reduzieren“). */
    const screen = async (label, sel, want, since, { pulse = 1, enabled = true } = {}) => {
      await page.waitForTimeout(250);
      const m = await page.evaluate(highlightIn, [sel, HL]);
      const ps = await page.evaluate((n) => window.__pulses.slice(n), since);
      const wantPulse = reduce ? 0 : pulse;
      ok(`${tag} ${label}: genau ein hervorgehobener Knopf, die erwartete Aktion „${want}“, ganz zu sehen${enabled ? ', Schrift darauf ≥ 4,5:1' : ''}`,
        !m.missing && m.n === 1 && m.acts[0] === want && m.inside && (!enabled || (!m.disabled && m.contrast >= 4.5)), JSON.stringify(m));
      ok(`${tag} ${label}: ${wantPulse ? 'pulsiert genau einmal (ein Durchlauf, etwa 1 s)' : 'pulsiert nicht'}`,
        ps.length === wantPulse && ps.every(p => p.act === want && p.count === '1' && p.dur >= 0.5 && p.dur <= 1.5), JSON.stringify(ps));
    };
    const stepIs = (w) => page.waitForFunction((w) => document.querySelector('#modal-root [data-role="setup-body"]')?.dataset.step === w, w, { timeout: 15000 }).then(() => true, () => false);
    const clickIn = (sel) => page.$eval(sel, el => el.click()).then(() => true, () => false);
    const closeAll = async () => {
      await page.evaluate(() => import(new URL('public/js/components/modal.js', location.href).href).then(m => m.closeAllModals('navigation')));
      await page.waitForFunction(() => !document.querySelector('#modal-root .modal'), null, { timeout: 5000 }).catch(() => {});
    };
    const openWith = async (mod, fn, args) => {
      await page.evaluate(([mod, fn, args]) => { import(new URL(`public/js/${mod}`, location.href).href).then(m => { m[fn](...args)?.catch?.(() => {}); }); }, [mod, fn, args]);
      await page.waitForSelector('#modal-root .modal .modal__foot .btn', { timeout: 10000 }).catch(() => {});
    };

    await page.goto(BASE + '#/dashboard');
    ok(`${tag}: Assistent öffnet im neuen Haus bei „Sprache“`, await stepIs('region'));
    await screen('Assistent „Sprache“', 'modal', 'next', 0);
    await closeAll();
    // Karte des Hauszustands im neuen Haus: „Mein Haus einrichten“ kommt nach dem Laden der Liste und pulsiert einmal
    let n = await pulses();
    await page.evaluate(() => document.getElementById('household-state')?.click());
    await page.waitForSelector('#modal-root [data-act="hs-setup"]', { timeout: 10000 }).catch(() => {});
    await screen('Karte des Hauszustands (neu)', 'modal', 'hs-setup', n);
    await closeAll();
    // ein Entwurf dieses Geräts: „Weitermachen bei Schritt …“ ist die nächste Aktion, „Weiter“ nicht mehr gefüllt
    await page.evaluate(() => localStorage.setItem('et-setup-draft', JSON.stringify({ v: 1, saved_at: new Date().toISOString(), path: 'setup', state: 'new',
      step: 'home', answers: { home: 'house' }, language: 'de', country: 'DE', level: null, persona: null })));
    n = await pulses();
    await openWith('components/setup-wizard.js', 'openSetupWizard', [{}]);
    await stepIs('region');
    await screen('Assistent „Sprache“ mit Entwurf', 'modal', 'draft-resume', n);
    n = await pulses();
    await clickIn('#modal-root [data-act="draft-resume"]');
    ok(`${tag}: „Weitermachen“ führt zu „Wie wohnst du?“`, await stepIs('home'));
    await screen('Assistent „Wie wohnst du?“ (aus dem Entwurf beantwortet)', 'modal', 'next', n);
    // die übrigen Schritte; ohne Antwort ist „Weiter“ aus und pulsiert erst, wenn er angeht
    const answers = { utilities: 'input[name="setup-heating"][value="gas"]', look: 'input[name="setup-look"][value="setup"]',
      source: 'input[name="setup-source"][value="docs"]', values: 'input[name="setup-values"][value="hand"]' };
    for (const want of ['utilities', 'look', 'source', 'values', 'level', 'done']) {
      n = await pulses();
      await clickIn('#modal-root [data-act="next"]');
      if (!(await stepIs(want))) { ok(`${tag}: Schritt „${want}“ erreicht`, false); break; }
      if (want === 'utilities' || want === 'look' || want === 'source') {
        await page.waitForTimeout(200);
        const before = await page.evaluate(highlightIn, ['modal', HL]);
        ok(`${tag} Assistent „${want}“ ohne Antwort: „Weiter“ ist der hervorgehobene Knopf, aus, noch kein Puls`,
          before.n === 1 && before.acts[0] === 'next' && before.disabled && (await pulses()) === n, JSON.stringify(before));
      }
      if (answers[want]) await clickIn(`#modal-root ${answers[want]}`);
      // eine zweite Antwort im selben Schritt zeichnet neu, pulsiert aber nicht noch einmal
      if (want === 'utilities') { await page.waitForTimeout(150); await clickIn('#modal-root input[name="setup-water"]'); }
      if (want === 'source') ok(`${tag}: Rechnungen ohne Auslesen zeigen „Auslesen einrichten“ (nicht gefüllt)`, !!(await page.$('#modal-root [data-act="reading-setup"]:not(.btn--primary)')));
      await screen(`Assistent „${want}“`, 'modal', 'next', n);
    }
    await closeAll();
    // Beispielhaushalt wählen (ohne Antwort aus; nach der Wahl ein Puls)
    n = await pulses();
    await openWith('components/setup-wizard.js', 'openSetupWizard', [{ start: 'demo' }]);
    await stepIs('household');
    await clickIn('#modal-root input[name="setup-household"]');
    await screen('Beispielhaushalt wählen', 'modal', 'next', n);
    await closeAll();

    // Willkommen (Haus mit Zählern, ohne Werte): der Hauptknopf „Als Nächstes“, die Liste darin ohne zweiten
    await api('POST', '/api/household/setup', { utilities: ['strom', 'wasser'] });
    await api('PATCH', '/api/settings', { setup_pending: false, ui_level: 'beginner' });
    n = await pulses();
    await page.evaluate(() => { location.hash = '#/help?section=setup'; });
    await page.waitForTimeout(300);
    await page.evaluate(() => { location.hash = '#/dashboard'; });
    await page.waitForSelector('.dash-welcome [data-role="setup"] .setup-list', { timeout: 15000 }).catch(() => {});
    await screen('Übersicht: Willkommen mit der Liste', '.dash-welcome', 'welcome-next', n, { pulse: 0 });
    // mit Verbrauch (zwei Stände Strom): Karte „Erste Schritte“ oben, der Punkt „Als Nächstes“ ist der Knopf (ohne Puls)
    const mo = await api('GET', '/api/meters-overview');
    const sid = mo.utilities.find(x => x.utility === 'strom').meters[0].id;
    await api('POST', '/api/utility/strom/readings', { meter_id: sid, date: '2026-10-01', counter: 900 });
    await api('POST', '/api/utility/strom/readings', { meter_id: sid, date: '2026-11-01', counter: 1000 });
    n = await pulses();
    await page.evaluate(() => { location.hash = '#/help?section=setup'; });
    await page.waitForSelector('#view [data-role="onboarding"] [data-status="next"]', { timeout: 15000 }).catch(() => {});
    await screen('Hilfe: Liste „Erste Schritte“', '#view [data-role="onboarding"]', 'onb-next', n, { pulse: 0 });
    n = await pulses();
    await page.evaluate(() => { location.hash = '#/dashboard'; });
    await page.waitForSelector('[data-role="onboarding-card"] [data-status="next"]', { timeout: 15000 }).catch(() => {});
    await screen('Übersicht: Karte „Erste Schritte“', '[data-role="onboarding-card"]', 'onb-next', n, { pulse: 0 });
    // Karte des Hauszustands (Einrichtung n von m): „Als Nächstes: …“, pulsiert, sobald er da ist
    n = await pulses();
    await page.evaluate(() => document.getElementById('household-state')?.click());
    await page.waitForSelector('#modal-root [data-act="hs-next"]', { timeout: 10000 }).catch(() => {});
    await screen('Karte des Hauszustands (Einrichtung)', 'modal', 'hs-next', n);
    await closeAll();
    // „Wieder in Betrieb“ (nach dem Einspielen; Merker und eine Verbindung, erfunden): der Punkt „Als Nächstes“ der Gruppe
    // ist der eine gefüllte Knopf der Liste; die Rückfrage „Ausblenden?“ hat einen gefüllten Knopf und pulsiert einmal
    const sRaw = JSON.parse(readFileSync(join(dataDir, 'settings.json'), 'utf8'));
    writeFileSync(join(dataDir, 'settings.json'), JSON.stringify({ ...sRaw, evcc_endpoint: 'http://192.168.178.20:7070',
      restore_followup: { at: new Date().toISOString(), source: 'file', done: [] } }));
    await page.evaluate(() => import(new URL('public/js/state.js', location.href).href).then(m => m.invalidateSettings()));
    n = await pulses();
    await page.evaluate(() => { location.hash = '#/dashboard'; });
    await page.waitForTimeout(300);
    await page.evaluate(() => { location.hash = '#/help?section=setup'; });
    await page.waitForSelector('#view [data-role="onboarding"] [data-group="restore"] [data-status="next"]', { timeout: 15000 }).catch(() => {});
    await screen('Hilfe: Liste mit „Wieder in Betrieb“', '#view [data-role="onboarding"]', 'onb-next', n, { pulse: 0 });
    const inRestore = await page.evaluate(() => !!document.querySelector('#view [data-group="restore"] [data-act="onb-next"]'));
    ok(`${tag} „Wieder in Betrieb“: der gefüllte Punkt steht in dieser Gruppe`, inRestore);
    n = await pulses();
    await clickIn('#view [data-act="onb-restore-dismiss"]');
    await page.waitForSelector('#modal-root .modal [data-act="ok"]', { timeout: 10000 }).catch(() => {});
    await screen('Rückfrage „Wieder in Betrieb“ ausblenden', 'modal', 'ok', n);
    await closeAll();
    writeFileSync(join(dataDir, 'settings.json'), JSON.stringify({ ...JSON.parse(readFileSync(join(dataDir, 'settings.json'), 'utf8')),
      evcc_endpoint: '', restore_followup: null }));
    await page.evaluate(() => import(new URL('public/js/state.js', location.href).href).then(m => m.invalidateSettings()));
    // „Du hast schon Daten“: Karten statt Knöpfen, keine hervorgehoben
    await openWith('components/setup-wizard.js', 'openSetupWizard', [{}]);
    await page.waitForSelector('#modal-root .setup-start__card', { timeout: 10000 }).catch(() => {});
    const ex = await page.evaluate(highlightIn, ['modal', HL]);
    ok(`${tag} „Du hast schon Daten“: nur Karten, kein Knopf hervorgehoben`, ex.cards >= 2 && ex.n === 0, JSON.stringify(ex));
    await closeAll();

    // Beispielhaushalt geladen: Dialoge des Einstiegs
    await api('POST', '/api/demo/import', { force: true, persona: 'mieterin' });
    await page.evaluate(() => import(new URL('public/js/state.js', location.href).href).then(m => m.invalidateSettings()));
    n = await pulses();
    await openWith('components/demo-leave.js', 'openDemoLeave', [{ reload: false }]);
    await screen('Dialog „Beispielhaushalt verlassen“', 'modal', 'leave', n);
    await closeAll();
    n = await pulses();
    await openWith('components/household-reset.js', 'openHouseholdReset', [{ reload: false }]);
    await screen('Dialog „Neu anfangen“ (vor dem Wort)', 'modal', 'reset', n, { pulse: 0, enabled: false });
    await page.fill('#modal-root [data-role="reset-word"]', 'NEU');
    await screen('Dialog „Neu anfangen“ (Wort eingegeben)', 'modal', 'reset', n);
    await closeAll();
    n = await pulses();
    await openWith('lib/demo.js', 'loadDemo', [{ persona: 'mieterin' }]);
    await screen('Rückfrage „Beispielhaushalt ansehen?“', 'modal', 'ok', n);
    await closeAll();
    // Karte des Hauszustands im Beispielhaushalt (ohne Liste): „Beispielhaushalt verlassen“ pulsiert beim Öffnen
    // (der Zustand oben frisch vom Server, ohne die Mindestpause des Hauszustands abzuwarten)
    await page.evaluate(async () => {
      (await import(new URL('public/js/state.js', location.href).href)).invalidateSettings();
      (await import(new URL('public/js/components/household-state.js', location.href).href)).refreshHouseholdState({ force: true });
    });
    await page.waitForSelector('#household-state[data-state="demo"]', { timeout: 15000 }).catch(() => {});
    n = await pulses();
    await page.evaluate(() => document.getElementById('household-state')?.click());
    await page.waitForSelector('#modal-root [data-act="hs-leave"]', { timeout: 10000 }).catch(() => {});
    await screen('Karte des Hauszustands (Beispiel)', 'modal', 'hs-leave', n);
    await closeAll();
    await api('POST', '/api/demo/leave', { to: 'empty' });
    await ctx.close();
  }

  // ── L9 (v3.14.0, Tor) — „Stand von der letzten Rechnung“ auf „Zählerstände“ (Zähler ohne Stand), 7 Sprachen, 320, 375 und
  // 1280 px: Überschrift, Felder und Satz ganz im Rahmen der Karte, keine Beschriftung abgeschnitten, kein Querscrollen
  if (part('L9')) {
    await api('PATCH', '/api/settings', { language: 'de' });
    await api('POST', '/api/household/reset', { mode: 'empty', confirm: 'NEU' });
    await api('POST', '/api/household/setup', { utilities: ['gas', 'strom'] });
    for (const lang of ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl']) {
      await api('PATCH', '/api/settings', { language: lang, setup_pending: false, weather_auto_fill: false });
      for (const width of [320, 375, 1280]) {
        const mobile = width < 900;
        const ctx = await browser.newContext({ viewport: { width, height: 760 }, isMobile: mobile, hasTouch: mobile, deviceScaleFactor: 1, serviceWorkers: 'block' });
        const page = await ctx.newPage();
        await page.goto(BASE + '#/zaehlerstaende');
        const shown = await page.waitForSelector('.reading-card [data-role="bill"]', { timeout: 15000 }).then(() => true, () => false);
        const m = shown ? await page.evaluate(() => {
          const r = (el) => el.getBoundingClientRect();
          const inside = (a, b) => a.left >= b.left - 0.5 && a.right <= b.right + 0.5;
          return [...document.querySelectorAll('.reading-card')].map(card => {
            const bill = card.querySelector('[data-role="bill"]');
            if (!bill) return { missing: true };
            const parts = [bill.querySelector('legend'), ...bill.querySelectorAll('.field__label, input, [data-role="bill-hint"]')];
            return {
              n: bill.querySelectorAll('input').length,
              out: parts.filter(p => !inside(r(p), r(bill)) || !inside(r(bill), r(card))).map(p => p.dataset.role || p.className || p.tagName),
              cut: parts.filter(p => p.tagName !== 'INPUT' && p.scrollWidth > p.clientWidth + 1).map(p => p.textContent.trim()),
              keys: parts.filter(p => /readingsEntry\./.test(p.textContent || '')).length,
            };
          });
        }) : [];
        const sw = await page.evaluate(() => document.documentElement.scrollWidth);
        ok(`L9 ${lang} ${width}px: „Stand von der letzten Rechnung“ an beiden Zählern ohne Stand, ganz in der Karte, nichts abgeschnitten, kein Querscrollen`,
          shown && m.length === 2 && m.every(x => !x.missing && x.n === 2 && x.out.length === 0 && x.cut.length === 0 && x.keys === 0) && sw <= width, JSON.stringify({ m, sw }));
        // dazu (L8 in jeder Sprache, schmal): der Punkt „Als Nächstes“ der Liste als gefüllter Knopf, ganz zu sehen
        if (width === 320) {
          await page.evaluate(() => { location.hash = '#/help?section=setup'; });
          await page.waitForSelector('#view [data-role="onboarding"] [data-act="onb-next"]', { timeout: 15000 }).catch(() => {});
          const h = await page.evaluate(highlightIn, ['#view [data-role="onboarding"]', HL]);
          const sw2 = await page.evaluate(() => document.documentElement.scrollWidth);
          ok(`L9 ${lang} 320px: Liste „Erste Schritte“ mit genau einem gefüllten Knopf („Als Nächstes“), ganz zu sehen, Schrift ≥ 4,5:1, kein Querscrollen`,
            h.n === 1 && h.acts[0] === 'onb-next' && h.inside && h.contrast >= 4.5 && sw2 <= width, JSON.stringify({ h, sw2 }));
        }
        await ctx.close();
      }
    }
  }

  // ── L10 (v3.14.0, Tor) — „Erledigt“ in „Wieder in Betrieb“ sitzt wie die übrigen Knöpfe eines Punkts („Eigene Erinnerung
  // anlegen“ am wartenden zweiten Stand): an der Kante des Satzes, mit demselben Abstand darunter, ganz im Punkt, nicht
  // über dem nächsten. Hilfe und Übersicht, 320, 390, 768 und 1280 px, hell und dunkel, mit einem und mit zwei Punkten.
  if (part('L10')) {
    await api('PATCH', '/api/settings', { language: 'de' });
    await api('POST', '/api/household/reset', { mode: 'empty', confirm: 'NEU' });
    const setup = await api('POST', '/api/household/setup', { utilities: ['strom'] });
    const today = (await api('GET', '/api/settings')).household_state?.today;
    await api('POST', '/api/utility/strom/readings', { meter_id: setup.created[0].id, date: today, counter: 1000 });   // zweiter Stand wartet
    await api('PATCH', '/api/settings', { setup_pending: false, ui_level: 'advanced', weather_auto_fill: false });
    for (const [vname, extra] of [['ein Punkt', { evcc_endpoint: 'http://192.168.178.20:7070', mcp_enabled: false }],
      ['zwei Punkte', { evcc_endpoint: 'http://192.168.178.20:7070', mcp_enabled: true }]]) {
      for (const theme of ['light', 'dark']) {
        for (const width of [320, 390, 768, 1280]) {
          writeFileSync(join(dataDir, 'settings.json'), JSON.stringify({ ...JSON.parse(readFileSync(join(dataDir, 'settings.json'), 'utf8')), ...extra,
            restore_followup: { at: new Date().toISOString(), source: 'file', done: [] } }));
          const mobile = width < 900;
          const ctx = await browser.newContext({ viewport: { width, height: 800 }, isMobile: mobile, hasTouch: mobile, deviceScaleFactor: 1, serviceWorkers: 'block' });
          await ctx.addInitScript((th) => { const set = () => document.documentElement.setAttribute('data-theme', th); set(); document.addEventListener('DOMContentLoaded', set); }, theme);
          const page = await ctx.newPage();
          for (const route of ['#/help', '#/dashboard']) {
            const list = route === '#/help' ? '#view [data-role="onboarding"]' : '#view';   // Übersicht: Karte oder Willkommen
            // v3.14.0 — in der Hilfe ist „Erste Schritte“ ein Abschnitt zum Aufklappen: der Sprung zur Liste öffnet ihn
            await page.goto(BASE + (route === '#/help' ? '#/help?section=setup' : route));
            await page.waitForSelector(`${list} [data-group="restore"] [data-act="onb-restore-done"]`, { timeout: 15000 }).catch(() => {});
            await page.waitForTimeout(150);
            const m = await page.evaluate((list) => {
              const r = (el) => el.getBoundingClientRect();
              /** Lage des Knopfs unter dem Satz eines Punkts: links zur Kante des Satzes, Abstand darunter, Höhe, im Punkt, vor dem nächsten */
              const place = (li, sel) => {
                const btn = li.querySelector(sel);
                const say = li.querySelector('.setup-list__body > .muted.small');
                if (!btn || !say) return null;
                const b = r(btn); const s = r(say); const body = r(li.querySelector('.setup-list__body'));
                const next = li.nextElementSibling ? r(li.nextElementSibling) : null;
                return { left: Math.round(b.left - s.left), gap: Math.round(b.top - s.bottom), h: Math.round(b.height),
                  inside: b.right <= body.right + 0.5 && b.left >= body.left - 0.5, beforeNext: !next || b.bottom <= next.top + 0.5 };
              };
              const root = document.querySelector(list);
              const done = [...(root?.querySelectorAll('[data-group="restore"] [data-step]') || [])].map(li => place(li, '[data-act="onb-restore-done"]'));
              const wait = document.querySelector('#view [data-step="secondReading"][data-status="waiting"]');
              return { done, wait: wait ? place(wait, '[data-act="onb-remind"]') : null };
            }, list);
            const want = vname === 'ein Punkt' ? 1 : 2;
            const ref = m.wait;   // in der Hilfe immer (die Übersicht zeigt die Grundlagen nicht in jeder Form)
            const good = m.done.length === want && m.done.every(d => d && Math.abs(d.left) <= 1 && d.gap >= 4 && d.inside && d.beforeNext
              && (!ref || Math.abs(d.gap - ref.gap) <= 1));
            ok(`L10 ${vname} ${theme} ${width}px ${route}: „Erledigt“ an der Kante des Satzes, Abstand wie „Eigene Erinnerung anlegen“, im Punkt, vor dem nächsten`,
              good && (route !== '#/help' || !!ref), JSON.stringify(m));
          }
          await ctx.close();
        }
      }
    }
  }

  // ── L11 (v3.14.0, Tor) — „Bestand an einem früheren Tag“ (Menge und Tag, mit Satz) am Tank: im Assistenten (Station „Mein
  // Zuhause“, Heizöl) und im Dialog „Neuer Zähler“ (Heizöl), 7 Sprachen, 320, 375, 768 und 1280 px: Felder und Satz ganz im
  // Rahmen, keine Beschriftung abgeschnitten, kein Schlüssel statt Text, nichts quer zu scrollen
  if (part('L11')) {
    const measure = (sel) => {
      const box = document.querySelector(sel);
      if (!box) return { missing: true };
      const r = (el) => el.getBoundingClientRect();
      const inside = (a, b) => a.left >= b.left - 0.5 && a.right <= b.right + 0.5;
      const pair = box.querySelector('[data-role="tank-earlier"]');
      // Assistent: sichtbar die Auswirkung, was gilt hinter ⓘ am Feld; Dialog: der Satz unter den Feldern
      const hint = box.querySelector('[data-role="tank-earlier-effect"]') || box.querySelector('[data-role="tank-earlier-hint"]');
      if (!pair || !hint) return { missing: true };
      const frame = box.closest('.modal') || box;
      const parts = [...pair.querySelectorAll('label, input, [data-info-toggle]'), hint];
      const scroller = box.closest('.modal__body') || box;
      return {
        inputs: pair.querySelectorAll('input').length,
        out: parts.filter(p => !inside(r(p), r(frame)) || r(p).width <= 0).map(p => p.tagName + (p.id ? `#${p.id}` : '')),
        cut: [...pair.querySelectorAll('label'), hint].filter(p => p.scrollWidth > p.clientWidth + 1).map(p => p.textContent.trim()),
        keys: parts.filter(p => /setup\.tank\.|meters\.modal\./.test(p.textContent || '')).length,
        info: pair.querySelectorAll('[data-info-toggle]').length,
        quer: scroller.scrollWidth > scroller.clientWidth + 1,
      };
    };
    for (const lang of ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl']) {
      for (const width of [320, 375, 768, 1280]) {
        await api('PATCH', '/api/settings', { language: lang });
        await api('POST', '/api/household/reset', { mode: 'empty', confirm: 'NEU' });
        await api('PATCH', '/api/settings', { language: lang });
        const mobile = width < 900;
        const ctx = await browser.newContext({ viewport: { width, height: 800 }, isMobile: mobile, hasTouch: mobile, deviceScaleFactor: 1, serviceWorkers: 'block' });
        const page = await ctx.newPage();
        const stepIs = (w) => page.waitForFunction((w) => document.querySelector('#modal-root [data-role="setup-body"]')?.dataset.step === w, w, { timeout: 15000 }).then(() => true, () => false);
        const clickIn = (sel) => page.$eval(sel, el => el.click()).then(() => true, () => false);
        await page.goto(BASE + '#/dashboard');
        let at = await stepIs('region');
        if (at) { await clickIn('#modal-root [data-act="next"]'); at = await stepIs('home'); }
        if (at) { await clickIn('#modal-root input[name="setup-home"][value="house"]'); await clickIn('#modal-root [data-act="next"]'); at = await stepIs('utilities'); }
        if (at) { await clickIn('#modal-root input[name="setup-heating"][value="heizoel"]'); await page.waitForSelector('#modal-root [data-role="tank-earlier"]', { timeout: 5000 }).catch(() => {}); }
        const w = at ? await page.evaluate(measure, '#modal-root [data-tank="heizoel"]') : { missing: true };
        const sw = await page.evaluate(() => document.documentElement.scrollWidth);
        ok(`L11 ${lang} ${width}px Assistent: „Bestand an einem früheren Tag“ (Menge, Tag, Satz) ganz im Dialog, nichts abgeschnitten, kein Querscrollen`,
          !w.missing && w.inputs === 2 && w.info === 1 && !w.out.length && !w.cut.length && !w.keys && !w.quer && sw <= width, JSON.stringify({ w, sw }));
        await page.evaluate(() => import(new URL('public/js/components/modal.js', location.href).href).then(m => m.closeAllModals('navigation')));
        await page.waitForFunction(() => !document.querySelector('#modal-root .modal'), null, { timeout: 5000 }).catch(() => {});
        // Dialog „Neuer Zähler“ für Heizöl
        await page.evaluate(() => { location.hash = '#/household/meters?art=heizoel'; });
        const btn = await page.waitForSelector('#view [data-action="new-meter"]', { timeout: 15000 }).then(() => true, () => false);
        if (btn) { await clickIn('#view [data-action="new-meter"]'); await page.waitForSelector('#modal-root #meter-form [data-role="tank-earlier"]', { timeout: 10000 }).catch(() => {}); }
        const d = btn ? await page.evaluate(measure, '#modal-root #meter-form') : { missing: true };
        const sw2 = await page.evaluate(() => document.documentElement.scrollWidth);
        ok(`L11 ${lang} ${width}px Dialog „Neuer Zähler“: „Bestand an einem früheren Tag“ ganz im Dialog, nichts abgeschnitten, kein Querscrollen`,
          !d.missing && d.inputs === 2 && !d.out.length && !d.cut.length && !d.keys && !d.quer && sw2 <= width, JSON.stringify({ d, sw2 }));
        await ctx.close();
      }
    }
  }
} catch (e) {
  ok('Layout von Hauszustand und Banner', false, e.stack || e.message);
} finally {
  await browser?.close().catch(() => {});
  proc.kill();
  rmSync(dataDir, { recursive: true, force: true });
  console.log(`\nonboarding-layout: ${pass} bestanden, ${fail} fehlgeschlagen (${((Date.now() - started) / 1000).toFixed(1)} s)`);
  process.exit(fail ? 1 : 0);
}
