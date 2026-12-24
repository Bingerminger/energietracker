// =====================================================================
// v3.13.0 — Bewegte Bilder der Hauptfunktionen für die Projektseite (site/), aus der echten App.
//
//   NODE_PATH=<node_modules mit playwright> node tools/build-animations.mjs [Schalter]
//
// Ein Befehl für das nächste Release: startet je Sprache einen eigenen Server mit leerem Datenverzeichnis
// unter fester Uhr (libfaketime), lädt den Beispielhaushalt „Schaufenster“ (Stufe Experte), spielt jede
// Szene im eigenen Headless-Browser ab (Uhr des Browsers auf denselben Stichtag) und setzt die Einzelbilder
// zusammen. Keine Nutzerdaten, nur Beispieldaten; nichts geht ins Netz außer an den eigenen Server.
//
//   site/assets/img/anim/<szene>[-dunkel].<de|en>.webp   animiert (img2webp), Schleife, ohne Ton; kein GIF
//                                                         (Entscheidung 2026-11-16: wer die WebP-Bilder der Seite
//                                                         zeigt, spielt auch animiertes WebP; sonst gilt das Standbild)
//   site/tools/quellen/anim/<szene>[-dunkel].<de|en>.png Rückfallbild: ein Bild desselben Laufs, gleiche Maße
//   site/assets/img/anim/quellen.json                     Maße, Größe, Stichtag, Bildzahl
// Danach (ohne --ohne-seite) site/tools/bilder.mjs (macht aus den Rückfallbildern WebP unter
// assets/img/screens/, wie alle Bilder der Seite) und site/tools/build.mjs (Seite neu, Regeln R1 bis R12).
//
// Schalter:
//   --heute=JJJJ-MM-TT  Stichtag der festen Uhr, 10:00 Ortszeit Europe/Berlin (Standard: HEUTE unten)
//   --nur=a,b           nur diese Szenen (Namen unten in SZENEN)
//   --sprachen=de,en    --themen=hell,dunkel
//   --port=19454        erster Port; je Sprache einer (19454, 19455)
//   --frames=<ordner>   Einzelbilder und Kontaktbogen je Lauf behalten (zum Ansehen)
//   --ohne-seite        bilder.mjs und build.mjs nicht aufrufen
//
// Braucht: php, faketime (libfaketime), img2webp (libwebp); pngquant, wenn vorhanden; ffmpeg nur für den
// Kontaktbogen von --frames. Fehlt eines, bricht das Skript mit einem Hinweis ab und installiert nichts.
// Nur Entwicklung, gehört nicht ins Image.
//
// v3.14.0 — Szenen „umzug“ (Verlauf aus Home Assistant übernehmen, die Datei ist erfunden) und „monate-wetter“
// (Monatswerte nach dem Wetter); die Server laufen mit ET_WEATHER=off (kein Abruf bei Open-Meteo).
//
// v3.15.0 — Szene „werkstatt-stufen“ (tbild) und „dokumente“ (kf): eine erfundene Vertragsbestätigung hochladen, von Hand
// zuordnen, am Vertrag ablegen, unter „Dokumente“ wiederfinden. Die Aufnahme liest nicht aus (kein Dienst).
// =====================================================================
import { createRequire } from 'node:module';
import { spawn, execFileSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, rmSync, writeFileSync, readFileSync, existsSync, statSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, delimiter } from 'node:path';
import { fileURLToPath } from 'node:url';

const REPO = join(dirname(fileURLToPath(import.meta.url)), '..');
const SITE = join(REPO, 'site');
const require = createRequire(join(process.env.NODE_PATH || join(process.env.HOME || '', 'node_modules'), 'x'));
const pw = require('playwright');

/** Stichtag der Aufnahmen für v3.14.0; für ein neues Release mit --heute weiterziehen. */
const HEUTE = '2026-12-03';
const VIEW = { width: 1280, height: 800 };

const arg = (name, dflt) => {
  const a = process.argv.find(x => x.startsWith(`--${name}=`));
  return a ? a.slice(name.length + 3) : dflt;
};
const flag = (name) => process.argv.includes(`--${name}`);
const DAY = arg('heute', HEUTE);
if (!/^\d{4}-\d{2}-\d{2}$/.test(DAY)) { console.error('--heute=JJJJ-MM-TT'); process.exit(2); }
const ONLY = arg('nur', '') ? new Set(arg('nur', '').split(',')) : null;
const LANGS = arg('sprachen', 'de,en').split(',');
const THEMES = arg('themen', 'hell,dunkel').split(',');
const PORT = Number(arg('port', '19454'));
const KEEP = arg('frames', '');

// ── Werkzeuge ───────────────────────────────────────────────────────
const which = (name) => {
  for (const d of [...(process.env.PATH || '').split(delimiter), '/opt/homebrew/bin', '/usr/local/bin']) {
    if (d && existsSync(join(d, name))) return join(d, name);
  }
  return null;
};
const TOOLS = Object.fromEntries(['php', 'faketime', 'img2webp', 'ffmpeg', 'pngquant'].map(n => [n, which(n)]));
const missing = ['php', 'faketime', 'img2webp', ...(KEEP ? ['ffmpeg'] : [])].filter(n => !TOOLS[n]);
if (missing.length) {
  console.error(`Es fehlt: ${missing.join(', ')}. Bitte selbst installieren (macOS: brew install libfaketime webp${KEEP ? ' ffmpeg' : ''}); das Skript installiert nichts.`);
  process.exit(2);
}

// ── Feste Uhr ───────────────────────────────────────────────────────
/** 10:00 Ortszeit Europe/Berlin am Stichtag */
function stichtag(day) {
  const guess = new Date(`${day}T10:00:00Z`);
  const off = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/Berlin', timeZoneName: 'shortOffset' })
    .formatToParts(guess).find(p => p.type === 'timeZoneName').value;   // „GMT+1“
  return new Date(guess.getTime() - Number(off.replace('GMT', '') || 0) * 3600e3);
}
const T0 = stichtag(DAY);
const SHIFT = Math.round((T0.getTime() - Date.now()) / 1000);   // Versatz für faketime, in Sekunden
const fakeNow = () => new Date(Date.now() + SHIFT * 1000);

// ── Server je Sprache ───────────────────────────────────────────────
const servers = [];
async function startServer(port) {
  const data = mkdtempSync(join(tmpdir(), 'et-anim-'));
  // php direkt (nicht über /usr/bin/env), Versatzform: Die Uhr läuft ab dem Stichtag weiter (wie tools/zeitreise.sh)
  const proc = spawn(TOOLS.faketime, ['-f', `${SHIFT >= 0 ? '+' : ''}${SHIFT}`, TOOLS.php, '-S', `127.0.0.1:${port}`, 'router.php'], {
    // eigene Prozessgruppe: Beim Beenden gehen auch die Worker von php -S (PHP_CLI_SERVER_WORKERS) mit
    cwd: REPO, stdio: ['ignore', 'ignore', 'ignore'], detached: true,
    // v3.14.0 — ET_WEATHER=off: Die Aufnahme fragt nie bei Open-Meteo, das Wetter kommt aus den Beispieldaten
    env: { ...process.env, ET_DATA_DIR: data, TZ: 'Europe/Berlin', NO_FAKE_STAT: '1', PHP_CLI_SERVER_WORKERS: '4', ET_WEATHER: 'off' },
  });
  const s = { port, data, proc, base: `http://127.0.0.1:${port}` };
  servers.push(s);
  for (let i = 0; i < 100; i++) {
    try { if ((await fetch(`${s.base}/api.php/api/health`)).ok) return s; } catch { /* startet noch */ }
    await new Promise(r => setTimeout(r, 100));
  }
  throw new Error(`Server auf Port ${port} startet nicht (belegt?)`);
}
const stopAll = () => {
  for (const s of servers.splice(0)) {
    try { process.kill(-s.proc.pid, 'SIGTERM'); } catch { try { s.proc.kill(); } catch { /* schon weg */ } }
    rmSync(s.data, { recursive: true, force: true });
  }
};
process.on('exit', stopAll);
process.on('SIGINT', () => { stopAll(); process.exit(130); });

async function call(s, lang, method, path, body, headers = {}) {
  const r = await fetch(`${s.base}/api.php/api${path}`, {
    method, body: body ? JSON.stringify(body) : undefined,
    headers: { 'content-type': 'application/json', 'x-et-language': lang, 'x-requested-with': 'XMLHttpRequest', ...headers },
  });
  const j = await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(`${method} ${path}: ${r.status} ${JSON.stringify(j).slice(0, 200)}`);
  return j?.data;
}
/** Beispielhaushalt frisch laden (Schaufenster), wie „Beispielhaushalt ansehen“ unter Daten und Sicherung (docs/entwicklung/screenshots.md) */
async function frisch(s, lang) {
  await call(s, lang, 'GET', '/settings');
  await call(s, lang, 'PATCH', '/settings', { language: lang });
  await call(s, lang, 'POST', '/demo/import', { force: true });
  await call(s, lang, 'PATCH', '/settings', { ui_level: 'expert', weather_auto_fill: false });
  // Beleg für die feste Uhr: Der Server hat den Haushalt am Stichtag angelegt
  const h = await call(s, lang, 'GET', '/health');
  if (!String(h?.data_initialized_at || '').startsWith(DAY)) throw new Error(`Uhr des Servers nicht verstellt: ${h?.data_initialized_at}`);
}
async function mcp(s, key, name, args) {
  const r = await fetch(`${s.base}/api.php/api/mcp`, {
    method: 'POST',
    headers: { 'content-type': 'application/json', accept: 'application/json, text/event-stream', authorization: `Bearer ${key}`, 'mcp-protocol-version': '2025-06-18' },
    body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'tools/call', params: { name, arguments: args } }),
  });
  const j = await r.json();
  if (!r.ok || j?.result?.isError) throw new Error(`MCP ${name}: ${r.status} ${JSON.stringify(j).slice(0, 300)}`);
  return j.result.structuredContent;
}
const readingsOf = async (s, lang, utility, meter) => {
  const rows = (await call(s, lang, 'GET', `/utility/${utility}/readings?meter_id=${meter}`)) || [];
  return rows.filter(r => r.meter_id === meter && !r.is_future).sort((a, b) => a.date.localeCompare(b.date));
};
const lastReading = async (s, lang, utility, meter) => (await readingsOf(s, lang, utility, meter)).at(-1);

/**
 * v3.14.0 — Erfundener Verlauf aus Home Assistant (Form des CSV-Downloads: entity_id,state,last_changed), gebaut von
 * den letzten zwei gespeicherten Ständen eines Zählers aus. Die Tage bis zum letzten Stand führen auf ihn zu, der Tag
 * selbst liegt knapp darüber (die Vorschau zeigt „ersetzt …“), danach der übliche Tagesverbrauch. `sprung`: ein Tag
 * mit dem 4,5-fachen Verbrauch, die Rückfrage wie beim Eintippen. Je Tag vier Zeilen, dazu ein Zustand ohne Zahl.
 * Keine echten Daten: Werte, Sensoren und Zeiten folgen nur den Beispieldaten.
 */
function haVerlauf(today, series, { tage = 20 } = {}) {
  const day = (d, n) => { const x = new Date(`${d}T12:00:00Z`); x.setUTCDate(x.getUTCDate() + n); return x.toISOString().slice(0, 10); };
  const diff = (a, b) => Math.round((Date.parse(`${b}T12:00:00Z`) - Date.parse(`${a}T12:00:00Z`)) / 864e5);
  const WOBBLE = [1.0, 0.92, 1.08, 0.95, 1.12, 0.88, 1.04, 0.97, 1.1, 0.9];
  const lines = ['entity_id,state,last_changed'];
  for (const [si, s] of series.entries()) {
    const [p, l] = s.readings.filter(r => r.date < today).slice(-2);
    if (!p || !l) throw new Error(`${s.key}: zu wenige Stände`);
    const per = (Number(l.counter) - Number(p.counter)) / diff(p.date, l.date);
    const start = diff(p.date, day(l.date, -tage)) > 0 ? day(l.date, -tage) : day(p.date, 1);
    const days = [];
    for (let d = start; d < today; d = day(d, 1)) days.push(d);
    const pre = days.filter(d => d <= l.date), post = days.filter(d => d > l.date);
    const jumpAt = s.sprung ? (post.length >= 4 ? post[Math.floor(post.length / 2)] : pre[Math.floor(pre.length / 2)]) : null;
    const weight = (d, i) => (d === jumpAt ? 4.5 : WOBBLE[(i + si * 3) % WOBBLE.length]);
    // bis zum letzten Stand: Gewichte so skaliert, dass sein Tag knapp über ihm endet
    const startCounter = Number(p.counter) + per * diff(p.date, day(start, -1));
    const w = pre.map(weight);
    const scale = (Number(l.counter) + per * 0.06 - startCounter) / w.reduce((a, b) => a + b, 0);
    const end = new Map();
    let c = startCounter;
    pre.forEach((d, i) => { c += w[i] * scale; end.set(d, c); });
    post.forEach((d, i) => { c += weight(d, i + pre.length) * per; end.set(d, c); });
    let prev = startCounter;
    days.forEach((d, i) => {
      const inc = end.get(d) - prev;
      for (const [h, f] of [[5, 0.2], [11, 0.5], [17, 0.78], [22, 1]]) {
        const at = `${d}T${String(h).padStart(2, '0')}:00:00.000Z`;   // 22 Uhr UTC: noch derselbe Tag in Europe/Berlin
        lines.push(`${s.key},${i === 4 && h === 11 ? (si % 2 ? 'unknown' : 'unavailable') : (prev + inc * f).toFixed(3)},${at}`);
      }
      prev = end.get(d);
    });
  }
  return lines.join('\n') + '\n';
}

/**
 * v3.15.0 (kf) — Erfundenes Schreiben als PDF (eine Seite A4, Helvetica, WinAnsi, je Zeile ein Textobjekt), wie das
 * Beispieldokument des Schaufensters (`simplePdf` in tools/build-personas.mjs; dort ist es ein Skript mit Nebenwirkungen,
 * also hier eine kleine eigene Fassung). `lines`: {text, size?, bold?, gap?}. Keine echten Daten.
 */
function beispielPdf(lines, title) {
  const WIN = { '€': 0x80, '„': 0x84, '“': 0x93, '–': 0x96 };
  const enc = (s) => Buffer.from([...s].flatMap((ch) => {
    const c = WIN[ch] ?? ch.codePointAt(0);
    if (c > 0xff) throw new Error(`Beispiel-PDF: Zeichen ${ch} nicht in WinAnsi`);
    return c === 0x28 || c === 0x29 || c === 0x5c ? [0x5c, c] : [c];
  }));
  const objs = [];
  const add = (b) => { objs.push(b); return objs.length; };
  const cat = add(null), pages = add(null);
  const f1 = add(Buffer.from('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'));
  const f2 = add(Buffer.from('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'));
  let y = 790;
  const body = Buffer.concat(lines.flatMap((l) => {
    const size = l.size ?? 10;
    y -= (l.gap ?? 0) + size + 5;
    return [Buffer.from(`BT /${l.bold ? 'F2' : 'F1'} ${size} Tf 1 0 0 1 56 ${y} Tm (`), enc(l.text), Buffer.from(') Tj ET\n')];
  }));
  const st = add(Buffer.concat([Buffer.from(`<< /Length ${body.length} >>\nstream\n`), body, Buffer.from('endstream')]));
  const pg = add(Buffer.from(`<< /Type /Page /Parent ${pages} 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 ${f1} 0 R /F2 ${f2} 0 R >> >> /Contents ${st} 0 R >>`));
  objs[cat - 1] = Buffer.from(`<< /Type /Catalog /Pages ${pages} 0 R /Lang (de-DE) >>`);
  objs[pages - 1] = Buffer.from(`<< /Type /Pages /Kids [${pg} 0 R] /Count 1 >>`);
  const info = add(Buffer.concat([Buffer.from('<< /Title ('), enc(title), Buffer.from(') /Producer (Energietracker Beispieldaten) >>')]));
  const out = [Buffer.from('%PDF-1.4\n%\xe2\xe3\xcf\xd3\n', 'latin1')];
  const off = [];
  let pos = out[0].length;
  objs.forEach((b, i) => { off.push(pos); const c = Buffer.concat([Buffer.from(`${i + 1} 0 obj\n`), b, Buffer.from('\nendobj\n')]); out.push(c); pos += c.length; });
  const xref = ['xref', `0 ${objs.length + 1}`, '0000000000 65535 f ', ...off.map(o => `${String(o).padStart(10, '0')} 00000 n `)].join('\n');
  out.push(Buffer.from(`${xref}\ntrailer\n<< /Size ${objs.length + 1} /Root ${cat} 0 R /Info ${info} 0 R >>\nstartxref\n${pos}\n%%EOF\n`));
  return Buffer.concat(out);
}

// ── Film: Schlüsselbilder mit Haltezeiten ───────────────────────────
const ZEIGER = `<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 2.5 18.5 12l-6.6 1.4L8.3 20z" fill="#111827" stroke="#ffffff" stroke-width="1.6" stroke-linejoin="round"/></svg>`;
/** Mauszeiger und Klickring als eigene Ebene über der App (pointer-events: none) */
const overlay = (svg) => {
  const add = () => {
    if (document.getElementById('anim-zeiger')) return;
    const z = document.createElement('div');
    z.id = 'anim-zeiger';
    z.innerHTML = svg;
    z.style.cssText = 'position:fixed;left:-60px;top:-60px;z-index:2147483647;pointer-events:none;';
    const k = document.createElement('div');
    k.id = 'anim-klick';
    k.style.cssText = 'position:fixed;left:-60px;top:-60px;width:34px;height:34px;margin:-17px 0 0 -17px;border-radius:50%;border:3px solid #2563eb;opacity:.75;z-index:2147483646;pointer-events:none;display:none;';
    document.documentElement.append(k, z);
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', add); else add();
};

/** Katalogtexte, die KI-Programme beim Namen nennen; im Bild soll keiner stehen */
const HERSTELLER_HINWEISE = ['settings.mcp.clientsHint', 'setups.scene.cloudAi.detailIntro'];
/** Je Hinweis zwei Stücke aus der Mitte des Texts ohne Auszeichnung, wie sie im Fenster stehen */
function verbotenFuer(lang) {
  const cat = JSON.parse(readFileSync(join(REPO, `public/locales/${lang}.json`), 'utf8'));
  return HERSTELLER_HINWEISE.flatMap((k) => {
    const v = k.split('.').reduce((o, p) => o?.[p], cat);
    if (typeof v !== 'string') throw new Error(`Katalogschlüssel fehlt: ${k}`);
    const t = v.replace(/\*\*|`/g, '').replace(/\{[^}]*\}/g, '').replace(/\s+/g, ' ');
    const m = Math.floor(t.length / 2);
    return [t.slice(m - 30, m), t.slice(m, m + 30)];
  });
}

class Film {
  constructor(page, verboten = []) { this.page = page; this.verboten = verboten; this.frames = []; this.pos = { x: VIEW.width * 0.62, y: VIEW.height * 0.55 }; this.posterAt = -1; }
  async snap(ms) {
    // Keine Liste von Herstellern im Bild (öffentliche Seite): Die App nennt KI-Programme sachlich in zwei Hinweisen
    // (HERSTELLER_HINWEISE); steht einer davon im Fenster, bricht die Szene ab
    const hinweis = await this.page.evaluate((stuecke) => {
      const norm = (s) => s.replace(/\s+/g, ' ');
      for (const el of document.querySelectorAll('#view *, .modal *')) {
        if (el.children.length > 3) continue;
        const t = norm(el.textContent || '');
        if (!stuecke.some(s => t.includes(s))) continue;
        const r = el.getBoundingClientRect();
        if (r.width > 0 && r.height > 0 && r.bottom > 0 && r.top < innerHeight && getComputedStyle(el).visibility !== 'hidden') return t.slice(0, 80);
      }
      return null;
    }, this.verboten || []);
    if (hinweis) throw new Error(`Hinweis mit Herstellernamen im Bild: „${hinweis}“`);
    // Textcursor aus: Er blinkt, und dieselbe Aufnahme ergäbe sonst je Lauf andere Bilder
    const buf = await this.page.screenshot({ type: 'png', caret: 'hide' });
    const last = this.frames.at(-1);
    if (last && last.buf.equals(buf)) last.ms += ms;   // gleiche Bilder zusammenlegen
    else this.frames.push({ buf, ms });
  }
  hold(ms) { this.frames.at(-1).ms += ms; }
  /** Rückfallbild: derselbe Zustand wie das letzte Bild, ohne Zeiger */
  async poster() {
    this.posterAt = this.frames.length - 1;
    await this.page.evaluate(() => { for (const id of ['anim-zeiger', 'anim-klick']) { const e = document.getElementById(id); if (e) e.style.visibility = 'hidden'; } });
    this.posterBuf = await this.page.screenshot({ type: 'png', caret: 'hide' });
    await this.page.evaluate(() => { for (const id of ['anim-zeiger', 'anim-klick']) { const e = document.getElementById(id); if (e) e.style.visibility = ''; } });
  }
  async zeiger(x, y, klick = false) {
    await this.page.evaluate(([x, y, klick]) => {
      const z = document.getElementById('anim-zeiger'), k = document.getElementById('anim-klick');
      if (z) { z.style.left = `${x - 4}px`; z.style.top = `${y - 2}px`; }
      if (k) { k.style.left = `${x}px`; k.style.top = `${y}px`; k.style.display = klick ? 'block' : 'none'; }
    }, [x, y, klick]);
  }
  /** Zeiger gleitet zum Element (sichtbar gemacht), Hover-Zustand wie mit der Maus */
  async move(target, { steps = 7, ms = 45 } = {}) {
    const loc = typeof target === 'string' ? this.page.locator(target).first() : target;
    await loc.scrollIntoViewIfNeeded();
    const b = await loc.boundingBox();
    if (!b) throw new Error(`nicht sichtbar: ${target}`);
    const to = { x: b.x + Math.min(b.width / 2, 60), y: b.y + b.height / 2 };
    const from = { ...this.pos };
    for (let i = 1; i <= steps; i++) {
      const t = i / steps, e = t < 0.5 ? 2 * t * t : 1 - (-2 * t + 2) ** 2 / 2;
      await this.zeiger(from.x + (to.x - from.x) * e, from.y + (to.y - from.y) * e);
      await this.snap(ms);
    }
    this.pos = to;
    await this.page.mouse.move(to.x, to.y);
    return loc;
  }
  /** `nachher: false`: kein Bild nach dem Klick (wenn die App danach erst noch springt) */
  async click(target, { settle = 900, nachher = true } = {}) {
    const loc = await this.move(target);
    await this.zeiger(this.pos.x, this.pos.y, true);
    await this.snap(140);
    await this.zeiger(this.pos.x, this.pos.y, false);
    await loc.click();
    await ruhig(this.page, settle);
    await this.page.evaluate(() => { const k = document.getElementById('anim-klick'); if (k) k.style.display = 'none'; });
    if (nachher) await this.snap(120);
    return loc;
  }
  async select(target, value, { settle = 1500 } = {}) {
    const loc = await this.move(target);
    await this.zeiger(this.pos.x, this.pos.y, true);
    await this.snap(140);
    await this.zeiger(this.pos.x, this.pos.y, false);
    await loc.selectOption(value);
    await ruhig(this.page, settle);
    await this.snap(120);
  }
  /** Tippen, Zeichen für Zeichen; `ab`: erst ab diesem Zeichen aufnehmen (die ersten Ziffern lösen sonst Hinweise aus,
   *  die nur halb Getipptes betreffen, etwa „kleiner als der letzte Stand“) */
  async type(target, text, { ms = 85, ab = 0 } = {}) {
    const loc = await this.click(target, { settle: 200 });
    await loc.fill('');
    for (const [i, ch] of [...text].entries()) {
      await this.page.keyboard.type(ch);
      if (i + 1 >= ab) await this.snap(i + 1 === ab ? ms * ab : ms);
    }
  }
  /** Seite in wenigen Schritten scrollen (Fenster oder ein Element mit eigenem Scrollbereich) */
  async scrollTo(target, { steps = 5, ms = 55, block = 0.18 } = {}) {
    const y0 = await this.page.evaluate(() => window.scrollY);
    const loc = typeof target === 'string' ? this.page.locator(target) : target;
    const y1 = await loc.first().evaluate((el, block) => {
      const r = el.getBoundingClientRect();
      return Math.max(0, Math.min(window.scrollY + r.top - innerHeight * block, document.documentElement.scrollHeight - innerHeight));
    }, block);
    for (let i = 1; i <= steps; i++) {
      const t = i / steps, e = t < 0.5 ? 2 * t * t : 1 - (-2 * t + 2) ** 2 / 2;
      await this.page.evaluate((y) => window.scrollTo({ top: y, behavior: 'instant' }), y0 + (y1 - y0) * e);
      await this.snap(ms);
    }
  }
}
async function ruhig(page, ms = 800) {
  await page.waitForLoadState('networkidle').catch(() => {});
  await page.waitForFunction(() => !document.querySelector('#view > .loading'), null, { timeout: 15000 }).catch(() => {});
  await page.waitForTimeout(ms);
}
async function oeffne(page, base, route) {
  await page.goto(`${base}/${route}`, { waitUntil: 'networkidle' });
  await page.waitForFunction(() => !document.querySelector('#view > .loading') && document.querySelector('#view')?.children.length > 0, null, { timeout: 15000 });
  await page.waitForTimeout(1600);   // Diagramme zeichnen sich ein
}
const muss = async (page, sel, re, was) => {
  const text = await page.locator(sel).first().innerText().catch(() => '');
  if (!re.test(text)) throw new Error(`${was}: erwartet ${re}, gefunden „${text.slice(0, 240)}“`);
};
const zahl = (lang, v, d = 1) => v.toLocaleString(lang === 'de' ? 'de-DE' : 'en-GB', { minimumFractionDigits: d, maximumFractionDigits: d, useGrouping: false });

// ── Szenen ──────────────────────────────────────────────────────────
// Jede Szene: vor (Daten vorbereiten, über die API), spiel (Drehbuch im Browser). poster() markiert das
// Rückfallbild. Szenen mit „aendert“ ändern Daten; vor jedem Lauf lädt das Skript den Haushalt neu.
const SZENEN = {
  // 1. Zählerstand eintragen, die Rückfrage nach dem Wetter fängt das vergessene Komma (#65)
  rueckfrage: {
    async vor({ s, lang }) {
      const last = await lastReading(s, lang, 'gas', 'm_gas_main');
      const today = fakeNow().toISOString().slice(0, 10);
      const exp = await call(s, lang, 'GET', `/utility/gas/meters/m_gas_main/reading-expectation?from=${last.date}&to=${today}`);
      if (exp?.basis == null || !(exp.expected > 0)) throw new Error('keine Erwartung nach dem Wetter');
      const richtig = Math.round((Number(last.counter) + exp.expected) * 10) / 10;
      const tippfehler = String(Math.round(richtig * 10));
      // so viele Ziffern, wie der letzte Stand vor dem Komma hat
      const ab = String(Math.floor(Number(last.counter))).length;
      return { richtig, tippfehler, ab };
    },
    async spiel({ film, page, base, lang, v }) {
      await oeffne(page, base, '#/zaehlerstaende');
      await film.snap(1300);
      const feld = '.reading-card[data-meter-id="m_gas_main"] [data-role="counter"]';
      // erst ab der Stelle aufnehmen, an der der Stand über dem letzten liegt
      await film.type(feld, v.tippfehler, { ab: v.ab });
      film.hold(500);
      await film.click('[data-action="save-all"]', { settle: 700 });
      await page.waitForSelector('.modal', { state: 'visible' });
      await page.waitForTimeout(400);
      await muss(page, '.modal', lang === 'de' ? /nach dem Wetter erwartet/ : /weather suggests/, 'Rückfrage nach dem Wetter');
      await film.snap(3200);
      await film.poster();
      // Nach der Rückfrage gibt die App den Fokus an „Alle speichern“ zurück (Ende der Liste); erst danach wieder zur
      // Karte, ohne den Sprung aufzunehmen
      await film.click('.modal [data-act="cancel"], .modal .btn--ghost', { settle: 1500, nachher: false });
      await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
      await page.waitForTimeout(300);
      await film.snap(500);
      // Das vergessene Komma einfügen: Zeiger ins Feld, vor die letzte Ziffer, Komma tippen
      const f = await film.click(feld, { settle: 200 });
      await f.press('End');
      await f.press('ArrowLeft');
      await film.snap(500);
      // Nach dem Komma läuft die Seite in Chromium ans Ende (bei „Alle speichern“; Ursache in der App nicht geklärt,
      // dem Fokus nach bleibt das Feld aktiv): zurück an den Anfang, bevor das Bild entsteht
      await page.keyboard.type(lang === 'de' ? ',' : '.');
      await page.waitForTimeout(900);
      await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
      await page.waitForTimeout(200);
      await film.snap(1300);
      if ((await f.inputValue()) !== zahl(lang, v.richtig)) throw new Error(`Stand nach dem Komma: ${await f.inputValue()}`);
      // Speichern; danach steht die Karte oben mit dem neuen letzten Stand, die Meldung unten rechts bleibt
      await film.click('[data-action="save-all"]', { settle: 1400, nachher: false });
      await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
      await page.waitForTimeout(300);
      await film.snap(2600);
    },
    aendert: true,
  },

  // 2. „Bekomme ich Geld zurück?“ auf der Übersicht, dann der Saldo der Gasrechnung mit Spanne
  saldo: {
    async spiel({ film, page, base }) {
      await oeffne(page, base, '#/dashboard');
      await film.snap(1500);
      await film.move('li.dash-answer__row:has([data-role="money-band"])');
      film.hold(1900);
      await film.click('#sidebar a[href="#/utility/gas"], nav a[href="#/utility/gas"]', { settle: 1800 });
      film.hold(600);
      await film.click('[data-sicht-btn="balance"]', { settle: 1800 });
      await muss(page, '[data-sicht="balance"] .balance-verdict', /\d/, 'Erwartet bei Abrechnung (Gas)');
      film.hold(2600);
      await film.poster();
      await film.scrollTo('[data-sicht="balance"] canvas', { block: 0.12 });
      await page.waitForTimeout(1500);
      await film.snap(2800);
    },
  },

  // 3. v3.15.0 (tbild) — Die Werkstatt in drei Stufen (E83, E91): Heute → Sofort sparen → Investieren, der erste Vorschlag
  //    der Werkstatt und das Ergebnis mit „bezahlt nach“. Ersetzt „prognose-strom“ (Werkstatt je Zähler mit dem Beispiel
  //    „E-Auto“, HT/NT und Einspeisung; mit v3.15.0 entfallen). Keine eigene Eingabe: Die Szene klickt nur Stufen und den
  //    Vorschlag, alle Beträge rechnet die Werkstatt aus dem Schaufenster. Der vorbereitete „Vorschlag der KI“ bleibt stehen
  //    (nichts verworfen); die Szene scrollt an ihm vorbei. Name nicht „werkstatt“: So heißt schon ein Bild der Seite.
  'werkstatt-stufen': {
    async spiel({ film, page, base, lang }) {
      const de = lang === 'de';
      await oeffne(page, base, '#/forecast');
      await page.waitForSelector('#ws-stages .wk-stair', { timeout: 30000 });
      // Leiste des Beispielhaushalts zu (ihr ×, nur dieses Browserfenster), wie im Standbild `prognose` der Doku: Sie läge sonst
      // über dem Satz zur Wärmepumpe. Die Folie sagt „Beispielhaushalt, alle Zahlen erfunden“ (E95).
      const bar = page.locator('[data-role="household-demo-bar"] .demo-bar__close');
      if (await bar.count()) await bar.first().click();
      await ruhig(page, 1200);
      await film.snap(1300);
      // Länge wie die übrigen Szenen (rund 12 bis 14 s): kurze Pausen je Stufe, die längste beim Ergebnis
      // Die Treppe klebt beim Scrollen oben (rund 230 px): Ziele darunter ausrichten (block 0,32), Stufen ohne Zurückscrollen
      // antippen
      const UNTER = 0.32;
      // Stufe 1: was ihr heute zahlt
      await film.scrollTo('#ws-stages [data-role="wk-stage"] .wk-card', { block: UNTER, steps: 4 });
      film.hold(1700);
      // Stufe 2: Sofort sparen, ohne Geld
      await film.click('#ws-stages [data-stage="2"]', { settle: 2600 });
      await muss(page, '[data-role="wk-stairs"] .is-on', /2/, 'Stufe 2 gewählt');
      // die erste Reihe der Hebel ganz, die zweite nur mit Namen und Betrag: Darunter fragt „Wäsche an die Leine“ im
      // Schaufenster nach dem Strom des Trockners („fehlt“), das liegt dann unter dem Fensterrand
      await film.scrollTo('#ws-stages .wk-levers', { block: 0.625, steps: 4 });
      film.hold(1800);
      // Stufe 3: Investieren, die Vorschläge der Werkstatt
      await film.click('#ws-stages [data-stage="3"]', { settle: 4500 });
      await page.waitForSelector('#ws-stages .wk-picks .wk-pick', { timeout: 30000 });
      await film.scrollTo('[data-role="wk-props-box"] .wk-card', { block: UNTER, steps: 4 });
      await film.move('#ws-stages .wk-pick[aria-pressed="true"]');
      film.hold(1100);
      // E94: Der Satz „Warum ist keine Wärmepumpe dabei?“ steht im Bild, unten bündig am Fensterrand (die Leiste des
      // Beispielhaushalts ist zu); die Gründe darunter (etwa „Preis fehlt“) liegen dann außerhalb
      const why = await page.evaluate(() => {
        const w = document.querySelector('#ws-stages .wk-why')?.getBoundingClientRect();
        const bar = document.querySelector('[data-role="household-demo-bar"]:not([hidden])')?.getBoundingClientRect();
        return w ? { h: w.height, unten: (bar && bar.height ? bar.top : innerHeight) - 10 } : null;
      });
      if (!why) throw new Error('Satz „Warum ist keine Wärmepumpe dabei?“ fehlt');
      await film.scrollTo('#ws-stages .wk-why', { block: (why.unten - why.h) / VIEW.height, steps: 3 });
      await muss(page, '#ws-stages .wk-why', de ? /Warum ist keine Wärmepumpe dabei\?/ : /Why is there no heat pump\?/, 'Satz zur Wärmepumpe');
      await film.move('#ws-stages .wk-why b');
      film.hold(2000);
      // Ergebnis: „Nach … ist das Geld wieder drin“
      await film.scrollTo('[data-role="wk-result-box"] .wk-card', { block: UNTER, steps: 3 });
      await muss(page, '[data-role="wk-answer"]', de ? /Nach .+ ist das Geld wieder drin/ : /After .+ the money is back/, 'Ergebnis mit „bezahlt nach“');
      film.hold(2800);
      await film.poster();
    },
  },

  // 4. Verträge und Fristen bis zum Brief
  fristen: {
    async spiel({ film, page, base }) {
      await oeffne(page, base, '#/contracts');
      await film.snap(1800);
      await film.click('#sidebar a[href="#/todo"], nav a[href="#/todo"]', { settle: 1600 });
      film.hold(1600);
      await film.click('[data-art="rights"]', { settle: 1200 });
      film.hold(1400);
      await film.click('[data-role="letter-button"]', { settle: 600 });
      await page.waitForSelector('[data-role="letter-preview"]');
      await page.waitForFunction(() => (document.querySelector('[data-role="letter-preview"]')?.textContent || '').split('\n').length > 5);
      await page.waitForTimeout(500);
      await film.snap(1800);
      // Im Dialog zur Vorschau des Briefs, darin bis kurz vor die Anrede
      await page.evaluate(() => {
        const pre = document.querySelector('[data-role="letter-preview"]');
        pre.scrollIntoView({ block: 'end' });
        const lines = pre.textContent.split('\n');
        const at = lines.findIndex(l => /^(Sehr geehrte|Dear)/.test(l));
        pre.scrollTop = Math.max(0, (at - 6) * parseFloat(getComputedStyle(pre).lineHeight));
      });
      await page.waitForTimeout(300);
      await film.snap(3200);
      await film.poster();
    },
  },

  // 5. KI-Assistent: Zahlen mit Herkunft, ein Vorschlag, bestätigt in der App
  ki: {
    async vor({ s, lang }) {
      await call(s, lang, 'PATCH', '/settings', { mcp_enabled: true });
      const key = (await call(s, lang, 'POST', '/auth/keys', { name: 'Open WebUI', scope: 'mcp_write' })).key;
      await mcp(s, key, 'get_overview', {});
      const last = await lastReading(s, lang, 'gas', 'm_gas_main');
      await mcp(s, key, 'propose_reading', { utility: 'gas', meter: 'm_gas_main', counter: Math.round(Number(last.counter) + 61), date: fakeNow().toISOString().slice(0, 10) });
      return {};
    },
    async spiel({ film, page, base, lang }) {
      await oeffne(page, base, '#/help/setups/local-ai');
      await film.snap(1700);
      // „Was du bekommst“: zu jeder Zahl ihre Herkunft
      // v3.14.0 — vier statt fünf Schritte: Das Schaubild ändert jedes Bild ganz, die Datei blieb sonst knapp über der
      // größten von 3.13 (Auftrag: keine neue Datei größer)
      await film.scrollTo(page.locator('#view li').filter({ hasText: lang === 'de' ? 'Zu jeder Zahl ihre Herkunft' : 'The source of every figure' }), { block: 0.55, steps: 4 });
      film.hold(2400);
      await film.poster();
      await film.click('#sidebar a[href="#/connections"], nav a[href="#/connections"]', { settle: 1200 });
      await film.click('#view a[href="#/connections/ai"]', { settle: 1400 });
      film.hold(1800);
      await film.click('#sidebar a[href="#/todo"], nav a[href="#/todo"]', { settle: 1600 });
      film.hold(800);
      await film.click('[data-mcp-apply], [data-act="mcp-apply"], button[data-proposal-apply]', { settle: 600 });
      await page.waitForSelector('.modal', { state: 'visible' });
      await page.waitForTimeout(400);
      await muss(page, '.modal', /Open WebUI/, 'Vorschlag der KI über ihren Schlüssel');
      await film.snap(1700);
      await film.click('.modal [data-act="ok"], .modal .btn--primary', { settle: 1400 });
      film.hold(2000);
    },
    aendert: true,
  },

  // 6. Posteingang: Dokument öffnen, Einträge prüfen, übernehmen
  posteingang: {
    async spiel({ film, page, base, lang }) {
      await oeffne(page, base, '#/inbox');
      await film.snap(1400);
      await film.click('#view a[href^="#/inbox/inb_"]', { settle: 1800 });
      film.hold(1500);
      // Das markierte Feld: gelesen 10.450, im Dokument steht 10.540
      const korr = page.locator('#view [data-correct]').first();
      await film.scrollTo('#view [data-correct]', { block: 0.45 });
      film.hold(1600);
      await film.poster();
      await film.click(korr, { settle: 500 });
      const edit = page.locator('#view .inbox-edit [data-role="edit"]');
      await film.type(edit, '10540');
      film.hold(300);
      await film.click('#view .inbox-edit [data-role="ok"]', { settle: 1400 });
      film.hold(900);
      await film.scrollTo('#view h1', { block: 0.1 });
      const take = page.locator('#view').locator('button, a').filter({ hasText: lang === 'de' ? 'Übernehmen und prüfen' : 'Take over and check' }).first();
      await film.click(take, { settle: 2200 });
      await muss(page, 'body', lang === 'de' ? /über deiner eigenen Rechnung/ : /than your own calculation/, 'Rechnung gegen die eigene geprüft');
      film.hold(2600);
    },
    aendert: true,
  },

  // 7. v3.14.0 — Umzug aus einer anderen App: ein Verlauf aus Home Assistant für zwei Zähler (erfunden, von den
  //    letzten Ständen der Beispieldaten aus gebaut), Ziel je Zähler, die Vorschau mit ihrer Rückfrage, Übernehmen
  umzug: {
    async vor({ s, lang }) {
      const series = [
        { key: lang === 'de' ? 'sensor.stromzaehler' : 'sensor.electricity_meter', target: 'm|strom|m_strom_main',
          readings: await readingsOf(s, lang, 'strom', 'm_strom_main'), sprung: true },
        { key: lang === 'de' ? 'sensor.wasserzaehler' : 'sensor.water_meter', target: 'm|wasser|m_wasser_haupt',
          readings: await readingsOf(s, lang, 'wasser', 'm_wasser_haupt') },
      ];
      return { csv: haVerlauf(fakeNow().toISOString().slice(0, 10), series), targets: series.map(x => x.target) };
    },
    async spiel({ film, page, base, lang, v }) {
      await oeffne(page, base, '#/settings/data');
      await film.snap(1400);
      await film.click('#btn-move', { settle: 900 });
      await page.waitForSelector('.modal [data-role="move-file"]', { state: 'attached' });
      film.hold(700);
      // Datei wählen: Zeiger auf den Knopf, die Datei kommt ohne den Dialog des Systems
      const chooser = page.waitForEvent('filechooser');
      await film.click('.modal label:has([data-role="move-file"])', { settle: 200, nachher: false });
      await (await chooser).setFiles({ name: 'history.csv', mimeType: 'text/csv', buffer: Buffer.from(v.csv) });
      await page.waitForFunction(() => !!document.querySelector('.modal [data-role="move-name"]')?.textContent);
      await page.waitForTimeout(300);
      await film.snap(1300);
      await film.click('.modal [data-act="check"]', { settle: 1200 });
      await page.waitForSelector('.modal .move-series');
      film.hold(700);
      for (const [i, target] of v.targets.entries()) await film.select(`.modal .move-series[data-i="${i}"] [data-role="target"]`, target, { settle: 500 });
      await film.click('.modal [data-act="preview"]', { settle: 1400 });
      await muss(page, '.modal [data-role="move-preview"] .import-preview__row--warn', lang === 'de' ? /pro Tag, üblich sind etwa/ : /per day; usually it is about/, 'Rückfrage in der Vorschau');
      await film.move('.modal [data-role="move-preview"] .import-preview__row--warn');
      film.hold(2600);
      await film.poster();
      await film.click('.modal [data-act="import"]', { settle: 1800 });
      await muss(page, '#toast-stack', /pre-import-/, 'Übernommen, mit Sicherung davor');
      film.hold(2000);
    },
    aendert: true,
  },

  // 8. v3.14.0 — Monatswerte nach dem Wetter am Hauptzähler Gas (abgelesen um das Monatsende, nicht am Ersten): Die
  //    Monate folgen den Gradtagen, Kosten und Saldo rechnen mit der Menge unter „Abgerechnet“ weiter nach Tagen
  'monate-wetter': {
    async spiel({ film, page, base, lang }) {
      await oeffne(page, base, '#/utility/gas');
      await film.snap(1400);
      await film.click('[data-sicht-btn="months"]', { settle: 1400 });
      await muss(page, '[data-role="weather-legend"]', lang === 'de' ? /ähnlich dem Gradtagzahlverfahren/ : /degree-day method/, 'Legende zur Spalte „Abgerechnet“');
      if (!(await page.locator('th[data-role="col-billed"]').count())) throw new Error('Spalte „Abgerechnet“ fehlt');
      await film.scrollTo('th[data-role="col-billed"]', { block: 0.1 });
      await film.move('th[data-role="col-billed"]');
      film.hold(2800);
      await film.poster();
      await film.scrollTo('[data-role="weather-legend"]', { block: 0.86 });
      film.hold(3200);
    },
  },

  // 9. v3.15.0 (kf, E88, #123, #124) — Dokumente: eine erfundene Vertragsbestätigung hochladen, von Hand dem Stromvertrag
  //    und Zähler zuordnen (die Aufnahme liest nicht aus: kein Dienst, der Hinweis „Auslesen einrichten“ steht im Bild),
  //    „Am Vertrag ablegen“, unter „Dokumente“ mit dem Filter Verbrauchsart wiederfinden, mit lesbarem Namen, und die
  //    Einzelheiten mit Dateiname und Stellen. Das Archiv zeigt dazu die Beispieldokumente des Schaufensters (L-KF1).
  dokumente: {
    async vor({ s, lang }) {
      const c = ((await call(s, lang, 'GET', '/utility/strom/contracts')) || []).find(x => x.id === 'c_strom_004');
      if (!c?.meter_id) throw new Error('Stromvertrag c_strom_004 mit Zähler fehlt');
      const de = (iso) => iso.split('-').reverse().join('.');
      const euro = (v) => `${v.toFixed(2).replace('.', ',')} €`;
      const advance = (c.advance_payments || []).at(-1)?.amount_eur;
      if (!(advance > 0)) throw new Error('Stromvertrag ohne Abschlag');
      // Das Schreiben ist erfunden und deutsch wie die Post im Schaufenster; Anbieter, Nummern, Beginn und Abschlag nimmt es
      // aus dem Vertrag des Schaufensters. Den Tarif nennt es deutsch: Im englischen Schaufenster ist sein Name übersetzt.
      const TARIF = 'Strom Direkt 12';
      if (lang === 'de' && !String(c.tariff_name).startsWith(TARIF)) throw new Error(`Tarif des Stromvertrags: ${c.tariff_name}`);
      const pdf = beispielPdf([
        { text: `${c.provider} · Kundenservice`, size: 8 },
        { text: 'Vertragsbestätigung', size: 15, bold: true, gap: 26 },
        { text: 'Datum: 12.12.2025', gap: 8 },
        { text: `Kundennummer: ${c.customer_number}` },
        { text: `Vertragsnummer: ${c.contract_number}` },
        { text: 'Sehr geehrte Kundin, sehr geehrter Kunde,', gap: 8 },
        { text: 'vielen Dank für Ihren Auftrag. Wir bestätigen Ihren Stromvertrag:' },
        { text: `Tarif: ${TARIF}`, gap: 8 },
        { text: `Lieferbeginn: ${de(c.start)}` },
        { text: 'Laufzeit: 12 Monate' },
        { text: `Monatlicher Abschlag: ${euro(advance)}` },
        { text: 'Mit freundlichen Grüßen', gap: 8 },
        { text: `Ihre ${c.provider}` },
      ], 'Vertragsbestätigung');
      return { pdf, contract: c.id, meter: c.meter_id };
    },
    async spiel({ film, page, base, lang, v }) {
      const de = lang === 'de';
      await oeffne(page, base, '#/inbox');
      // Länge wie die übrigen Szenen (unter 15 s): kurze Pausen, die längsten beim Archiv und bei den Einzelheiten
      await film.snap(1000);
      // Hochladen: Zeiger auf das Feld zum Ablegen, die Datei kommt ohne den Dialog des Systems; nach einem Dokument springt
      // die App in seine Vorschau
      const chooser = page.waitForEvent('filechooser');
      await film.click('#inbox-drop', { settle: 200, nachher: false });
      await (await chooser).setFiles({ name: 'Scan_0042.pdf', mimeType: 'application/pdf', buffer: v.pdf });
      await page.waitForFunction(() => /^#\/inbox\/inb_/.test(location.hash) && !!document.querySelector('#inbox-assign'), null, { timeout: 15000 });
      await page.waitForSelector('#inbox-pages canvas', { timeout: 15000 });
      await ruhig(page, 900);
      await film.snap(1300);
      // Art und Zuordnung von Hand: jede Wahl speichert und zeichnet die Seite rechts neu (Ziele als Text, nicht als Locator)
      await film.select('#inbox-type', 'contract_confirmation', { settle: 700 });
      await film.select('#inbox-utility', 'strom', { settle: 700 });
      await film.select('#inbox-meter', v.meter, { settle: 700 });
      await film.select('#inbox-contract', v.contract, { settle: 900 });
      await muss(page, '#inbox-file-away', de ? /Am Vertrag ablegen/ : /File with the contract/, 'Knopf „Am Vertrag ablegen“');
      film.hold(300);
      await film.click('#inbox-file-away', { settle: 1200 });
      await muss(page, '#inbox-state', de ? /Abgelegt/ : /Filed/, 'abgelegt');
      film.hold(700);
      // Unter „Dokumente“: alle Dokumente mit lesbarem Namen, Filter Verbrauchsart „Strom“
      await film.click('#sidebar a[href="#/documents"], nav a[href="#/documents"]', { settle: 1400 });
      await page.waitForSelector('#documents-list .documents__row');
      film.hold(1400);
      await film.click('[data-fold="documents-filters"] .fold__btn', { settle: 500 });
      await film.select('#doc-utility', 'strom', { settle: 700 });
      const row = '#documents-list .documents__row';
      if ((await page.locator(row).count()) !== 1) throw new Error(`Filter Strom: ${await page.locator(row).count()} Dokumente statt 1`);
      await muss(page, row, de ? /Vertragsbestätigung · 03\.12\.2026/ : /Contract confirmation · 03\/12\/2026/, 'lesbarer Name im Archiv');
      await muss(page, row, /Energie Nordring/, 'Vertrag in der Zeile des Archivs');
      await film.move(row);
      film.hold(1900);
      await film.poster();
      // Einzelheiten: Name, Datei, die Stellen Vertrag und Zähler
      await film.click(`${row} [data-act="doc-details"]`, { settle: 900 });
      await page.waitForSelector('.modal .documents__facts');
      await muss(page, '.modal', /Scan_0042\.pdf/, 'Dateiname in den Einzelheiten');
      await muss(page, '.modal .documents__places', /Energie Nordring/, 'Vertrag unter den Stellen');
      film.hold(2300);
    },
    aendert: true,
  },
};

// ── Lauf ────────────────────────────────────────────────────────────
const OUT_ANIM = join(SITE, 'assets/img/anim');
const OUT_POSTER = join(SITE, 'tools/quellen/anim');
mkdirSync(OUT_ANIM, { recursive: true });
mkdirSync(OUT_POSTER, { recursive: true });
const MANIFEST = join(OUT_ANIM, 'quellen.json');
const manifest = existsSync(MANIFEST) ? JSON.parse(readFileSync(MANIFEST, 'utf8')) : { bilder: [] };
const commit = execFileSync('git', ['-C', REPO, 'rev-parse', '--short', 'HEAD'], { encoding: 'utf8' }).trim();
const version = readFileSync(join(REPO, 'VERSION'), 'utf8').trim();

function encode(frames, name, dir) {
  const files = frames.map((f, i) => { const p = join(dir, `f${String(i).padStart(3, '0')}.png`); writeFileSync(p, f.buf); return { file: p, ms: f.ms }; });
  const webp = join(OUT_ANIM, `${name}.webp`);
  // WebP: verlustbehaftet, Qualität 80; nur geänderte Bereiche je Bild (img2webp sucht sie selbst). Kein GIF.
  const a = ['-loop', '0', '-lossy', '-q', '80', '-m', '6'];
  for (const f of files) a.push('-d', String(f.ms), f.file);
  execFileSync(TOOLS.img2webp, [...a, '-o', webp], { stdio: ['ignore', 'ignore', 'pipe'] });
  // Bildliste mit Dauer, für den Kontaktbogen (--frames)
  writeFileSync(join(dir, 'liste.txt'), `ffconcat version 1.0\n${files.map(f => `file '${f.file}'\nduration ${(f.ms / 1000).toFixed(3)}`).join('\n')}\nfile '${files.at(-1).file}'\n`);
  return { webp, files };
}

const browsers = {};
// Datumsfelder formatiert der Browser selbst (docs/entwicklung/screenshots.md): Deutsch mit dem vollen Chromium
// („tt.mm.jjjj“), sonst die Headless-Shell mit --lang=en-GB („dd/mm/yyyy“), wie tools/build-screenshots.mjs
const launch = async (lang) => {
  const opts = { args: [`--lang=${lang === 'de' ? 'de-DE' : 'en-GB'}`] };
  return (browsers[lang] ??= lang === 'de'
    ? await pw.chromium.launch({ ...opts, channel: 'chromium' }).catch(() => pw.chromium.launch(opts))
    : await pw.chromium.launch(opts));
};
const results = [];
const failures = [];
try {
  for (const [i, lang] of LANGS.entries()) {
    const s = await startServer(PORT + i);
    const browser = await launch(lang);
    for (const [szene, def] of Object.entries(SZENEN)) {
      if (ONLY && !ONLY.has(szene)) continue;
      for (const theme of THEMES) {
        const name = `${szene}${theme === 'dunkel' ? '-dunkel' : ''}.${lang}`;
        const scheme = theme === 'dunkel' ? 'dark' : 'light';
        try {
          await frisch(s, lang);
          const v = def.vor ? await def.vor({ s, lang }) : {};
          const ctx = await browser.newContext({
            viewport: VIEW, deviceScaleFactor: 1, locale: lang === 'de' ? 'de-DE' : 'en-GB', timezoneId: 'Europe/Berlin',
            serviceWorkers: 'block', colorScheme: scheme, reducedMotion: 'no-preference',
          });
          await ctx.clock.install({ time: fakeNow() });
          await ctx.addInitScript(([t, l]) => { try { localStorage.setItem('et-theme', t); localStorage.setItem('et-language', l); } catch { /* ohne Speicher */ } }, [scheme, lang]);
          await ctx.addInitScript(overlay, ZEIGER);
          const page = await ctx.newPage();
          const errors = [];
          page.on('pageerror', e => errors.push(String(e.message || e)));
          const film = new Film(page, verbotenFuer(lang));
          await def.spiel({ film, page, base: s.base, lang, v, s });
          await ctx.close();
          if (errors.length) throw new Error(`Seitenfehler: ${errors.join(' | ')}`);
          if (film.posterAt < 0) throw new Error('kein Rückfallbild markiert');
          const dir = KEEP ? join(KEEP, name) : mkdtempSync(join(tmpdir(), 'et-anim-f-'));
          rmSync(dir, { recursive: true, force: true });
          mkdirSync(dir, { recursive: true });
          const { webp, files } = encode(film.frames, name, dir);
          const poster = join(OUT_POSTER, `${name}.png`);
          writeFileSync(poster, film.posterBuf);
          if (TOOLS.pngquant) execFileSync(TOOLS.pngquant, ['--quality=88-100', '--strip', '--force', '--output', poster, poster]);
          const dauer = film.frames.reduce((n, f) => n + f.ms, 0);
          const entry = {
            datei: `assets/img/anim/${name}.webp`, szene, sprache: lang, thema: theme,
            breite: VIEW.width, hoehe: VIEW.height, bilder: film.frames.length, dauer_ms: dauer,
            bytes: statSync(webp).size,
            rueckfall: `assets/img/screens/${name}.webp`,
            quelle_rueckfall: `tools/quellen/anim/${name}.png`,
            // v3.15.0 (tbild) — Stand je Aufnahme: Mit --nur bleiben die übrigen Einträge und der Kopf der Datei unverändert
            heute: DAY, commit,
          };
          manifest.bilder = manifest.bilder.filter(b => b.datei !== entry.datei);
          manifest.bilder.push(entry);
          results.push(entry);
          console.log(`ok ${name}: ${film.frames.length} Bilder, ${(dauer / 1000).toFixed(1)} s, WebP ${(entry.bytes / 1024).toFixed(0)} KB`);
          if (KEEP) {
            // Kontaktbogen zum Ansehen: alle Bilder klein nebeneinander
            const n = files.length, cols = 6, rows = Math.ceil(n / cols);
            execFileSync(TOOLS.ffmpeg, ['-y', '-v', 'error', '-f', 'concat', '-safe', '0', '-i', join(dir, 'liste.txt'),
              '-vf', `scale=300:-1,tile=${cols}x${rows}:padding=3`, '-frames:v', '1', '-update', '1', join(KEEP, `${name}-bogen.png`)]);
          } else rmSync(dir, { recursive: true, force: true });
        } catch (e) {
          failures.push(`${name}: ${e.message}`);
          console.log(`FEHLER ${name}: ${e.message}`);
        }
      }
    }
  }
} finally {
  for (const b of Object.values(browsers)) await b.close();
  stopAll();
}

// Szenen, die es nicht mehr gibt, fallen aus der Liste (v3.15.0: „prognose-strom“ → „werkstatt-stufen“)
manifest.bilder = manifest.bilder.filter(b => Object.hasOwn(SZENEN, b.szene));
manifest.bilder.sort((a, b) => a.datei.localeCompare(b.datei));
// Kopf der Datei nur bei einem vollen Lauf; mit --nur trägt jeder neue Eintrag Stichtag und Commit selbst
if (!ONLY) {
  manifest.version = version;
  manifest.commit = commit;
  manifest.heute = DAY;
}
manifest.erzeugt_mit = 'tools/build-animations.mjs';
writeFileSync(MANIFEST, JSON.stringify(manifest, null, 2) + '\n');

if (failures.length) {
  console.error(`\n${failures.length} Szenen fehlgeschlagen:\n  ${failures.join('\n  ')}`);
  process.exit(1);
}
if (!flag('ohne-seite')) {
  const env = { ...process.env, ET_REPO: REPO };
  execFileSync(process.execPath, [join(SITE, 'tools/bilder.mjs')], { cwd: SITE, env, stdio: 'inherit' });
  execFileSync(process.execPath, [join(SITE, 'tools/build.mjs')], { cwd: SITE, env, stdio: 'inherit' });
}
console.log(`fertig: ${results.length} Animationen, Stichtag ${DAY}`);
