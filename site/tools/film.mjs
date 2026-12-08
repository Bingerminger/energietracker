// Film und Bilder „Demohaus“ für die Projektseite, aus dem laufenden Demohaus (Repo Bingerminger/energietracker-demo).
//
//   ./demohaus up [--film] [--sprache en]                        im Demohaus-Repo; die Sprache des Hauses gilt
//   NODE_PATH=<playwright> node tools/film.mjs bilder    --sprache=de [--bilder=a,b]   Bilder hell und dunkel
//   NODE_PATH=<playwright> node tools/film.mjs aufnehmen --sprache=de [--szenen=a,b]   je Szene ein Rohclip
//   NODE_PATH=<playwright> node tools/film.mjs schneiden --sprache=de                  Schnitt, Einblendungen, MP4, Poster
//   node tools/film.mjs pruefen                                                        ffprobe: Dauer, Größe, Codec
//
// Optionen: --demohaus=<Ordner des Demohaus-Repos> (sonst DEMOHAUS_DIR, sonst ../energietracker-demo neben dem
// App-Repo), --arbeit=<Ordner für Rohclips> (Standard tools/film-arbeit/, nicht in Git), --ffmpeg=, --ffprobe=.
//
// Wann (Entscheidung des Leads, 08.12.2026):
//   - BILDER bei jedem Release: Demohaus des Release mit --film aufbauen, je Sprache `bilder`, danach
//     `node tools/bilder.mjs` und `node tools/build.mjs`.
//   - FILM nur, wenn sich Szenen ändern (Drehbuch, Oberfläche in einer Szene, Texte der Einblendungen): je Sprache
//     `aufnehmen`, dann `schneiden`. Nur neue Einblendungen: `schneiden` reicht, die Rohclips im Arbeitsordner bleiben.
//   - Nur MP4 (H.264), kein WebM: alle heutigen Browser spielen H.264, und das hält das Repo klein.
// Rohclips liegen nur im Arbeitsordner; ins Repo kommen assets/film/ (Film, Poster, quellen.json) und die Quellen der
// Bilder unter tools/quellen/demohaus/ (bilder.mjs macht daraus WebP unter assets/img/screens/).
//
// Aufnahme mit Playwright (recordVideo, 1280 × 720) Szene für Szene, je Szene ein eigener Browser-Kontext; jede
// Szene markiert die Teile, die in den Film kommen (los/halt), Laden und Warten fallen beim Schnitt weg. Den
// Mauszeiger zeichnet die Seite selbst (recordVideo zeigt keinen), gesteuert von hier aus, auch über dem Rahmen des
// Energietrackers in Home Assistant. Einblendungen und Titelkarten entstehen als PNG in der Schrift der Projektseite
// und werden mit ffmpeg darübergelegt (dieses ffmpeg hat kein drawtext, und Textänderungen brauchen so keine neue
// Aufnahme). Ohne Ton. Keine Daten von außen: alles stammt aus dem Demohaushalt (erfunden).
import { createRequire } from 'node:module';
import { readFileSync, writeFileSync, mkdirSync, existsSync, readdirSync, renameSync, rmSync, statSync } from 'node:fs';
import { dirname, join, resolve, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const BEFEHL = process.argv[2];
const ARG = Object.fromEntries(process.argv.slice(3).filter(a => a.startsWith('--')).map((a) => {
  const [k, ...v] = a.slice(2).split('=');
  return [k, v.length ? v.join('=') : true];
}));
const SPRACHE = ARG.sprache || 'de';
if (!['de', 'en'].includes(SPRACHE)) throw new Error('--sprache=de oder --sprache=en');
const EN = SPRACHE === 'en';
const DEMOHAUS = resolve(ARG.demohaus || process.env.DEMOHAUS_DIR || join(ROOT, '../../energietracker-demo'));
const ARBEIT = resolve(ARG.arbeit || join(ROOT, 'tools/film-arbeit'));
const ZIEL = join(ROOT, 'assets/film');
const BILDQUELLEN = join(ROOT, 'tools/quellen/demohaus');
const KATALOG = JSON.parse(readFileSync(join(ROOT, `../public/locales/${SPRACHE}.json`), 'utf8'));

const W = 1280, H = 720, FPS = 25;
/** Überblendung zwischen zwei Szenen (s) */
const BLENDE = 0.35;
/** Ziel je Fassung (Auftrag: unter 8 MB) und Länge des Films */
const MAX_BYTES = 8 * 1024 * 1024;
const DAUER = [60, 90];
/** Bilder für die Seite: größer als der Film, wie die übrigen Aufnahmen der Seite */
const BILD = { width: 1440, height: 900 };

function which(cmd) {
  for (const d of [...(process.env.PATH || '').split(':'), '/opt/homebrew/bin', '/usr/local/bin']) {
    if (d && existsSync(join(d, cmd))) return join(d, cmd);
  }
  return '';
}
const FFMPEG = ARG.ffmpeg || process.env.FFMPEG || which('ffmpeg');
const FFPROBE = ARG.ffprobe || process.env.FFPROBE || which('ffprobe');
const CWEBP = which('cwebp');

/** Wert aus einer Datei KEY=WERT (.env, versions.env); gelesen, nie ausgeführt */
function wert(datei, key) {
  if (!existsSync(datei)) return '';
  const z = readFileSync(datei, 'utf8').split('\n').find(l => l.startsWith(`${key}=`));
  return z ? z.slice(key.length + 1).trim() : '';
}
/** Text aus dem Katalog der App als Muster ({…} = beliebig), damit Szenen in beiden Sprachen dieselben Schritte gehen */
function kat(pfad) {
  const v = pfad.split('.').reduce((o, k) => (o && typeof o === 'object' ? o[k] : undefined), KATALOG);
  if (typeof v !== 'string') throw new Error(`Katalogschlüssel fehlt: ${pfad}`);
  return new RegExp(v.replace(/[.*+?^$()|[\]\\]/g, '\\$&').replace(/\{[^}]*\}/g, '.*'));
}

// ── Texte: Einblendungen und Titelkarten (Deutsch und Englisch) ────────────
// Belegt in aussagen.md (Kennung film-demohaus). Regeln wie die Seite: keine Gedankenstriche, kein Mittelpunkt.
const T = (de, en) => (EN ? en : de);
const TEXTE = {
  start: { titel: T('Energietracker im Zusammenspiel', 'Energietracker, all together'),
    unter: T('Home Assistant, evcc und Energietracker in einem Haus', 'Home Assistant, evcc and Energietracker in one house') },
  ha: { titel: T('Morgens in Home Assistant', 'Mornings in Home Assistant'), unter: T('Saldo, Zu tun und der nächste Termin', 'Balance, to-dos and the next appointment') },
  evcc: { titel: T('Das E-Auto lädt mit Sonne', 'The car charges with sunshine'), unter: T('evcc steuert die Wallbox', 'evcc runs the wallbox') },
  wallbox: { titel: T('Jede Ladung im Energietracker', 'Every charge in Energietracker'), unter: T('mit Sonnenanteil und Kosten', 'with solar share and cost') },
  saldo: { titel: T('Bekomme ich Geld zurück?', 'Will I get money back?'), unter: T('Saldo und Prognose bis zur Abrechnung', 'Balance and forecast up to the bill') },
  waermepumpe: { titel: T('Wärmepumpe im Winter', 'Heat pump in winter'), unter: T('Verbrauch nach dem Wetter, Jahresarbeitszahl', 'Consumption by the weather, seasonal performance factor') },
  sonne: { titel: T('Sonne, Speicher, Netz', 'Sun, battery, grid'), unter: T('Eigenverbrauch und Einspeisung', 'Self-consumption and feed-in') },
  frist: { titel: T('Keine Frist verpassen', 'Never miss a deadline'), unter: T('Erinnerung und Kündigungsbrief', 'Reminder and cancellation letter') },
  schluss: { titel: T('Ein Befehl, dein Demohaus', 'One command, your demo house'), befehl: './demohaus up', repo: 'github.com/Bingerminger/energietracker-demo' },
};

// ── Demohaus: Adressen und Zugänge aus .env ─────────────────────────────────
function demohaus() {
  const env = join(DEMOHAUS, '.env');
  if (!existsSync(env)) throw new Error(`Kein laufendes Demohaus: ${env} fehlt (im Demohaus-Repo ./demohaus up)`);
  const sprache = wert(env, 'DEMOHAUS_SPRACHE') || 'de';
  if (sprache !== SPRACHE) throw new Error(`Das Demohaus läuft auf „${sprache}“. Für „${SPRACHE}“: ./demohaus down --alles, dann ./demohaus up --sprache ${SPRACHE}${BEFEHL === 'aufnehmen' ? ' --film' : ''}`);
  const host = '127.0.0.1';
  const v = (k) => wert(join(DEMOHAUS, 'versions.env'), k);
  return {
    ha: `http://${host}:${wert(env, 'DEMOHAUS_PORT_HA') || 18123}`,
    et: `http://${host}:${wert(env, 'DEMOHAUS_PORT_ET') || 18080}`,
    evcc: `http://${host}:${wert(env, 'DEMOHAUS_PORT_EVCC') || 17070}`,
    benutzer: wert(env, 'HA_BENUTZER') || 'demo',
    passwort: wert(env, 'HA_PASSWORT'),
    film: wert(env, 'DEMOHAUS_FILM') === '1',
    versionen: { demohaus: v('DEMOHAUS_VERSION'), energietracker: v('ET_VERSION'), home_assistant: v('HA_VERSION'), integration: v('INTEGRATION_VERSION'), evcc: v('EVCC_VERSION') },
  };
}

/** Anmeldung bei Home Assistant wie die Oberfläche (Login-Flow), Tokens für localStorage */
async function haTokens(d) {
  const cid = `${d.ha}/`;
  const post = async (pfad, body, form = false) => {
    const r = await fetch(`${d.ha}${pfad}`, { method: 'POST', headers: { 'Content-Type': form ? 'application/x-www-form-urlencoded' : 'application/json' }, body: form ? new URLSearchParams(body) : JSON.stringify(body) });
    if (!r.ok) throw new Error(`Home Assistant ${pfad}: HTTP ${r.status}`);
    return r.json();
  };
  const flow = await post('/auth/login_flow', { client_id: cid, handler: ['homeassistant', null], redirect_uri: cid });
  const login = await post(`/auth/login_flow/${flow.flow_id}`, { username: d.benutzer, password: d.passwort, client_id: cid });
  if (!login.result) throw new Error('Anmeldung bei Home Assistant fehlgeschlagen (Passwort aus .env?)');
  const t = await post('/auth/token', { grant_type: 'authorization_code', code: login.result, client_id: cid }, true);
  return { ...t, hassUrl: d.ha, clientId: cid, expires: Date.now() + t.expires_in * 1000 };
}

// ── Mauszeiger und Klickring: eine Ebene über der Seite (pointer-events: none), nur im obersten Fenster ──
const ZEIGER_SVG = '<svg width="30" height="30" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 2.5 18.5 12l-6.6 1.4L8.3 20z" fill="#111827" stroke="#ffffff" stroke-width="1.6" stroke-linejoin="round"/></svg>';
function zeigerEbene(svg) {
  if (window !== window.top) return;
  const add = () => {
    if (document.getElementById('film-zeiger')) return;
    const st = document.createElement('style');
    st.textContent = '#film-zeiger{position:fixed;left:0;top:0;z-index:2147483647;pointer-events:none;transform:translate(-80px,-80px);transition:transform .75s cubic-bezier(.45,0,.25,1)}'
      + '#film-zeiger.sofort{transition:none}'
      + '#film-klick{position:fixed;left:0;top:0;width:40px;height:40px;margin:-20px 0 0 -20px;border-radius:50%;border:3px solid #2563eb;z-index:2147483646;pointer-events:none;opacity:0}'
      + '#film-klick.an{animation:film-klick .5s ease-out}'
      + '@keyframes film-klick{0%{opacity:.9;transform:scale(.35)}100%{opacity:0;transform:scale(1.35)}}';
    const z = document.createElement('div');
    z.id = 'film-zeiger';
    z.innerHTML = svg;
    const k = document.createElement('div');
    k.id = 'film-klick';
    document.documentElement.append(st, k, z);
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', add); else add();
}

/** Eine Szene: Seite, Zeitmarken der Teile, Zeiger, weiches Rollen */
class Szene {
  constructor(page, t0) { this.page = page; this.t0 = t0; this.teile = []; this.offen = null; this.pos = { x: W * 0.62, y: H * 0.58 }; }
  jetzt() { return (Date.now() - this.t0) / 1000; }
  /** Ab hier kommt das Bild in den Film */
  async los() { await this.zeiger(this.pos.x, this.pos.y, true); await this.page.waitForTimeout(60); this.offen = this.jetzt(); }
  /** Bis hier; was danach kommt (Laden, Warten), fällt weg, bis zum nächsten los() */
  halt() { if (this.offen !== null) { this.teile.push([+this.offen.toFixed(3), +this.jetzt().toFixed(3)]); this.offen = null; } }
  warte(ms) { return this.page.waitForTimeout(ms); }
  async zeiger(x, y, sofort = false) {
    await this.page.evaluate(([x, y, s]) => {
      const z = document.getElementById('film-zeiger');
      if (!z) return;
      z.classList.toggle('sofort', s);
      z.style.transform = `translate(${x - 4}px, ${y - 3}px)`;
    }, [x, y, sofort]);
    this.pos = { x, y };
  }
  /** Zeiger gleitet ruhig zum Element (Mitte, höchstens 90 px vom linken Rand des Elements) */
  async zeige(loc, { ms = 800, links = 90 } = {}) {
    const b = await loc.boundingBox();
    if (!b) throw new Error(`nicht sichtbar: ${loc}`);
    const x = Math.round(b.x + Math.min(b.width / 2, links)), y = Math.round(b.y + b.height / 2);
    await this.zeiger(x, y);
    await this.page.waitForTimeout(ms);
    await this.page.mouse.move(x, y);
    return loc;
  }
  /** Wie zeige(), aber für fremde Oberflächen (evcc, Vorlage in Home Assistant): fehlt das Element, nur warten */
  async zeigeWenn(loc, opt = {}) {
    try {
      if (await loc.count() && await loc.first().isVisible()) return await this.zeige(loc.first(), opt);
    } catch { /* weiter ohne Zeiger */ }
    console.warn(`  (Zeiger übersprungen: ${loc})`);
    await this.warte(opt.ms || 800);
    return null;
  }
  async klick(loc, { danach = 900 } = {}) {
    await this.zeige(loc);
    await this.page.evaluate(([x, y]) => {
      const k = document.getElementById('film-klick');
      if (!k) return;
      k.style.left = `${x}px`; k.style.top = `${y}px`;
      k.classList.remove('an'); void k.offsetWidth; k.classList.add('an');
    }, [this.pos.x, this.pos.y]);
    await this.page.waitForTimeout(140);
    await loc.click();
    await this.page.waitForTimeout(danach);
  }
  /** Weich rollen (Fenster des Rahmens oder der Seite), bis das Ziel bei `block` × Höhe oben steht */
  async rolle(frame, ziel, { block = 0.12, ms = 1100 } = {}) {
    const loc = typeof ziel === 'string' ? frame.locator(ziel).first() : ziel;
    const top = await loc.evaluate((el) => el.getBoundingClientRect().top);
    await frame.evaluate(([dy, ms]) => new Promise((fertig) => {
      const y0 = window.scrollY, y1 = Math.max(0, Math.min(y0 + dy, document.documentElement.scrollHeight - innerHeight));
      const t0 = performance.now();
      const f = (t) => {
        const p = Math.min(1, (t - t0) / ms), e = p < 0.5 ? 2 * p * p : 1 - (-2 * p + 2) ** 2 / 2;
        window.scrollTo(0, y0 + (y1 - y0) * e);
        if (p < 1) requestAnimationFrame(f); else fertig();
      };
      requestAnimationFrame(f);
    }), [top - (await frame.evaluate(() => innerHeight)) * block, ms]);
    await this.page.waitForTimeout(150);
  }
  /** Mit dem Mausrad in kleinen Schritten (Home Assistant rollt in einem eigenen Bereich) */
  async rad(dy, { schritte = 16, ms = 28 } = {}) {
    for (let i = 0; i < schritte; i++) { await this.page.mouse.wheel(0, dy / schritte); await this.page.waitForTimeout(ms); }
    await this.page.waitForTimeout(250);
  }
}

// ── Wege in Home Assistant und im Energietracker ────────────────────────────
const DASH_HAUS = 'demo-haus', DASH_APP = 'energietracker-app';
const bereit = (frame) => frame.waitForFunction(() => {
  const v = document.querySelector('#view');
  return v && !v.querySelector(':scope > .loading') && v.children.length > 0;
}, null, { timeout: 20000 });
async function haDashboard(page, d) {
  await page.goto(`${d.ha}/${DASH_HAUS}`, { waitUntil: 'domcontentloaded' });
  await page.locator('hui-tile-card').first().waitFor({ timeout: 30000 });
  await page.waitForTimeout(3500);
}
/** Energietracker im Rahmen von Home Assistant (Seitenleiste), optional gleich an einer Stelle */
async function etImHa(page, d, route = '') {
  await page.goto(`${d.ha}/${DASH_APP}`, { waitUntil: 'domcontentloaded' });
  let frame = null;
  for (let i = 0; i < 100 && !frame; i++) { frame = page.frames().find(f => f.url().startsWith(d.et)); if (!frame) await page.waitForTimeout(200); }
  if (!frame) throw new Error('Energietracker im Rahmen von Home Assistant nicht gefunden');
  await bereit(frame);
  if (route) await gehe(page, frame, route);
  else await page.waitForTimeout(1800);
  return frame;
}
async function gehe(page, frame, route) {
  await frame.evaluate((r) => { location.hash = r; }, route);
  await page.waitForTimeout(400);
  await bereit(frame);
  await page.waitForTimeout(1800);
  await frame.evaluate(() => window.scrollTo(0, 0));
}
/** Energie-Dashboard: die letzten 30 Tage (der laufende Tag ist im Demohaushalt noch leer) */
async function energie30(page, d) {
  await page.goto(`${d.ha}/energy`, { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(5000);
  await page.getByRole('button', { name: /Zeitspanne|time period|date range|period/i }).first().click();
  await page.waitForTimeout(1200);
  await page.locator('ha-list-item-button, ha-md-list-item, mwc-list-item', { hasText: /Letzte 30 Tage|Last 30 days/i }).first().click();
  await page.waitForTimeout(800);
  const ausw = page.getByRole('button', { name: /^(Auswählen|Select)$/ });
  if (await ausw.count() && await ausw.first().isVisible()) await ausw.first().click();
  await page.waitForTimeout(5000);
}
async function evccSeite(page, d) {
  await page.goto(`${d.evcc}/`, { waitUntil: 'domcontentloaded' });
  await page.getByText(/Garage/).first().waitFor({ timeout: 20000 });
  await page.waitForTimeout(3000);
  const kopf = await evcc365(page);
  console.log(`  evcc oben rechts (letzte 365 Tage): ${kopf}`);
  await page.waitForTimeout(1500);
}
/**
 * evcc, „Auswertung Ladeenergie“ (Knopf oben rechts): Zeitraum „letzte 365 Tage“ statt der voreingestellten 30 Tage
 * (Entscheidung F5 des Maintainers, 08.12.2026). Die 30 Tage des Demohaushalts liegen im Winter, evcc zeigte dort 0 %
 * Sonne, neben „Das E-Auto lädt mit Sonne“. Die Wahl gilt nur im Browser (keine Einstellung der evcc.yaml), also je
 * Kontext neu. Geprüft wird die Wahl im Dialog und der Wert oben rechts; sonst Abbruch statt eines Films mit 0 %.
 * Der Dialog (er nennt auch eine Ersparnis in €) ist nur vor dem Teil der Szene offen, der in den Film kommt.
 */
async function evcc365(page) {
  const knopf = page.locator('[data-testid="savings-button"]').first();
  await knopf.waitFor({ timeout: 15000 }).catch(() => { throw new Error('evcc: Knopf „Auswertung Ladeenergie“ (data-testid="savings-button") fehlt'); });
  await knopf.click();
  const zeitraum = page.locator('[data-testid="savings-period-select"] select').first();
  await zeitraum.waitFor({ timeout: 10000 }).catch(() => { throw new Error('evcc: Auswahl des Zeitraums (data-testid="savings-period-select") fehlt im Dialog'); });
  await zeitraum.selectOption('365d');
  // oben rechts den Sonnenanteil zeigen (nicht Preis, Ersparnis oder CO₂)
  const anzeige = page.locator('[data-testid="savings-indicator-select"] select').first();
  if (await anzeige.count() && (await anzeige.inputValue()) !== 'solar') await anzeige.selectOption('solar');
  await page.waitForTimeout(800);
  if ((await zeitraum.inputValue()) !== '365d') throw new Error(`evcc: Zeitraum ist „${await zeitraum.inputValue()}“, erwartet 365d (letzte 365 Tage)`);
  await page.locator('.modal.show .btn-close').first().click();
  await page.locator('.modal.show').first().waitFor({ state: 'hidden', timeout: 5000 }).catch(() => {});
  await page.waitForTimeout(800);
  const text = (await knopf.innerText()).replace(/\s+/g, ' ').trim();
  const pct = Number(((text.match(/(\d+(?:[.,]\d+)?)\s?%/) || [])[1] || '').replace(',', '.'));
  if (!(pct > 0)) throw new Error(`evcc: oben rechts steht „${text}“, erwartet ein Sonnenanteil über 0 % (letzte 365 Tage)`);
  return text;
}

// ── Szenen nach dem Drehbuch (Konzept „Demohaus“, Abschnitt Film) ────────────
// seitenleiste: 'docked' = Seitenleiste von Home Assistant offen, 'auto' = schmal (mehr Platz für den Energietracker).
// lage der Einblendung: 'links' (unten links) oder 'rechts' (unten rechts).
const SZENEN = [
  { id: 'start', karte: 'start', dauer: 3.5 },
  { id: 'ha', seitenleiste: 'docked', lage: 'rechts', async spiel(s, d) {
    const { page } = s;
    await haDashboard(page, d);
    await s.los();
    await s.warte(700);
    const kachel = (re) => page.locator('hui-tile-card', { hasText: re });
    await s.zeigeWenn(kachel(/Offen|Open items/i), { ms: 1300 });
    await s.zeigeWenn(kachel(/Termin|appointment/i), { ms: 1300 });
    await s.zeigeWenn(kachel(/Saldo|Balance/i), { ms: 1600 });
    await s.rad(160);
    await s.warte(1300);
    s.halt();
  } },
  { id: 'evcc', film: true, lage: 'links', async spiel(s, d) {
    const { page } = s;
    await evccSeite(page, d);
    await s.los();
    await s.warte(900);
    // oben der Energiefluss (Sonne), dann Ladepunkt und Fahrzeug
    await s.zeigeWenn(page.getByText(/\d\s?kW/).first(), { ms: 1500 });
    await s.zeigeWenn(page.getByText(/^\s*Garage\s*$/), { ms: 1300 });
    await s.zeigeWenn(page.getByText(/Dienstwagen|Company car/), { ms: 1700 });
    await s.warte(1200);
    s.halt();
  } },
  { id: 'wallbox', seitenleiste: 'auto', lage: 'rechts', async spiel(s, d) {
    const { page } = s;
    const f = await etImHa(page, d, '#/utility/strom?meter=m_strom_wallbox');
    await s.los();
    await s.warte(900);
    const evcc = f.locator('.card__title', { hasText: kat('evcc.title') }).first();
    await s.rolle(f, evcc, { block: 0.08 });
    await s.zeige(f.locator('strong', { hasText: kat('evcc.summary.other') }).first(), { ms: 1900, links: 260 });
    const nachweis = f.locator('.card__title', { hasText: kat('evReport.title') }).first();
    await s.rolle(f, nachweis, { block: 0.1 });
    await s.zeige(f.locator('strong', { hasText: kat('evReport.summary') }).first(), { ms: 1800, links: 200 });
    s.halt();
  } },
  { id: 'saldo', seitenleiste: 'auto', lage: 'rechts', async spiel(s, d) {
    const { page } = s;
    const f = await etImHa(page, d, '#/dashboard');
    await s.los();
    await s.warte(700);
    await s.zeige(f.locator('li.dash-answer__row:has([data-role="money-band"])').first(), { ms: 1500 });
    await s.klick(f.locator('#sidebar a[href="#/utility/strom"], nav a[href="#/utility/strom"]').first(), { danach: 1300 });
    await s.klick(f.locator('[data-sicht-btn="balance"]').first(), { danach: 1800 });
    await s.rolle(f, '[data-sicht="balance"] canvas', { block: 0.3 });
    await s.warte(1500);
    s.halt();
  } },
  { id: 'waermepumpe', seitenleiste: 'auto', lage: 'rechts', async spiel(s, d) {
    const { page } = s;
    const f = await etImHa(page, d, '#/utility/waerme');
    await s.los();
    await s.warte(800);
    await s.klick(f.getByRole('button', { name: kat('utility.chart.modeAdjusted') }).first(), { danach: 1700 });
    const wp = f.locator('.card__title', { hasText: kat('heatPump.title') }).first();
    await s.rolle(f, wp, { block: 0.1 });
    await s.zeige(f.getByText(kat('heatPump.jaz')).first(), { ms: 1900 });
    s.halt();
  } },
  { id: 'sonne', seitenleiste: 'auto', lage: 'rechts', async spiel(s, d) {
    const { page } = s;
    await energie30(page, d);
    await s.los();
    await s.warte(600);
    await s.zeige(page.locator('hui-energy-distribution-card').first(), { ms: 2200, links: 180 });
    s.halt();
    const f = await etImHa(page, d, '#/utility/pv_erzeugung');
    await s.los();
    await s.warte(500);
    await s.rolle(f, f.locator('.card__title', { hasText: kat('utility.pvFlow.title') }).first(), { block: 0.1 });
    // Schluss beim Energiefluss: weiter unten steht die Amortisation mit „Nutzen bisher“, und die Seite zeigt keine
    // Sparbeträge erfundener Beispiele (wie tools/bilder.mjs und tools/build-animations.mjs)
    await s.warte(1700);
    s.halt();
  } },
  { id: 'frist', seitenleiste: 'auto', lage: 'rechts', async spiel(s, d) {
    const { page } = s;
    const f = await etImHa(page, d, '#/todo');
    await s.los();
    await s.warte(700);
    await s.zeige(f.locator('#view a[href="#/utility/strom/contracts"]').first(), { ms: 1400, links: 200 });
    await s.klick(f.locator('#sidebar a[href="#/contracts"], nav a[href="#/contracts"]').first(), { danach: 1400 });
    // „Mehr“ am ersten Vertrag mit Brief (das erste Menü der Seite ist „Neuer Vertrag“)
    await s.klick(f.locator('[data-role="row-menu"]:has([data-role="contract-letter"]) .zeilenmenue__knopf').first(), { danach: 700 });
    await s.klick(f.locator('[data-role="contract-letter"]:visible').first(), { danach: 700 });
    await s.klick(f.locator('[data-role="contract-letter-menu"] [data-kind="termination"]').first(), { danach: 500 });
    const brief = f.locator('[data-role="letter-preview"]').first();
    await brief.waitFor({ timeout: 10000 });
    await s.warte(900);
    // im Dialog weich zum Brief (unter den Angaben zu Absender und Kunde)
    await brief.evaluate((el) => el.scrollIntoView({ behavior: 'smooth', block: 'center' }));
    await s.warte(2600);
    s.halt();
  } },
  { id: 'schluss', karte: 'schluss', dauer: 5.5 },
];
/** Poster: Bild aus dieser Szene (Sekunde im fertigen Clip der Szene) */
const POSTER = { szene: 'wallbox', bei: 2.6 };
/** Bilder für die Seite (hell und dunkel): Name der Quelle unter tools/quellen/demohaus/ */
const BILDER = [
  { id: 'ha-start', seitenleiste: 'docked', async zeige(page, d) { await haDashboard(page, d); } },
  { id: 'ha-energie', seitenleiste: 'docked', async zeige(page, d) { await energie30(page, d); } },
  { id: 'ha-energietracker', seitenleiste: 'docked', async zeige(page, d) { await etImHa(page, d); await page.waitForTimeout(1500); } },
  { id: 'evcc', film: true, async zeige(page, d) { await evccSeite(page, d); } },
];

async function browserStart() {
  const require = createRequire(`${process.env.NODE_PATH || process.cwd()}/x`);
  const { chromium } = require('playwright');
  return chromium.launch({ args: [`--lang=${EN ? 'en-GB' : 'de-DE'}`] });
}
async function kontext(browser, tok, d, { seitenleiste = 'docked', dunkel = false, groesse = { width: W, height: H }, video = '' } = {}) {
  const ctx = await browser.newContext({
    viewport: groesse, deviceScaleFactor: 1, locale: EN ? 'en-GB' : 'de-DE', timezoneId: 'Europe/Berlin',
    colorScheme: dunkel ? 'dark' : 'light', serviceWorkers: 'block',
    ...(video ? { recordVideo: { dir: video, size: groesse } } : {}),
  });
  const haPort = new URL(d.ha).port;
  await ctx.addInitScript(([t, port, leiste]) => {
    if (location.port !== port) return;
    try { localStorage.setItem('hassTokens', JSON.stringify(t)); localStorage.setItem('dockedSidebar', JSON.stringify(leiste)); } catch { /* ohne Speicher */ }
  }, [tok, haPort, seitenleiste]);
  if (video) await ctx.addInitScript(zeigerEbene, ZEIGER_SVG);
  return ctx;
}
const auswahl = (liste, arg) => (arg ? liste.filter(x => String(arg).split(',').includes(x.id)) : liste);

// ── bilder: Quellen der Bilder der Seite ───────────────────────────────────
async function bilder() {
  const d = demohaus();
  const liste = auswahl(BILDER, ARG.bilder);
  if (liste.some(b => b.film) && !d.film) console.warn('Hinweis: Demohaus ohne --film; evcc zeigt die Sonne nach der Uhrzeit des Rechners.');
  mkdirSync(BILDQUELLEN, { recursive: true });
  const tok = await haTokens(d);
  const browser = await browserStart();
  const themen = ARG.thema === 'hell' ? [false] : ARG.thema === 'dunkel' ? [true] : [false, true];
  for (const b of liste) {
    for (const dunkel of themen) {
      const ctx = await kontext(browser, tok, d, { seitenleiste: b.seitenleiste, dunkel, groesse: BILD });
      const page = await ctx.newPage();
      await b.zeige(page, d);
      const datei = join(BILDQUELLEN, `${b.id}${dunkel ? '-dunkel' : ''}.${SPRACHE}.png`);
      await page.screenshot({ path: datei, caret: 'hide' });
      await ctx.close();
      console.log(`Bild: ${relative(ROOT, datei)}`);
    }
  }
  await browser.close();
}

// ── aufnehmen: je Szene ein Rohclip mit Zeitmarken ─────────────────────────
async function aufnehmen() {
  const d = demohaus();
  const liste = auswahl(SZENEN.filter(s => s.spiel), ARG.szenen);
  if (liste.some(s => s.film) && !d.film) console.warn('Hinweis: Demohaus ohne --film (DEMOHAUS_FILM fehlt in .env); evcc lädt dann nur bei Tag mit Sonne.');
  const dir = join(ARBEIT, SPRACHE);
  mkdirSync(dir, { recursive: true });
  const tok = await haTokens(d);
  const browser = await browserStart();
  const meta = existsSync(join(dir, 'meta.json')) ? JSON.parse(readFileSync(join(dir, 'meta.json'), 'utf8')) : { szenen: {} };
  for (const sz of liste) {
    const tmp = join(dir, `.roh-${sz.id}`);
    rmSync(tmp, { recursive: true, force: true });
    const ctx = await kontext(browser, tok, d, { seitenleiste: sz.seitenleiste || 'docked', video: tmp });
    const page = await ctx.newPage();
    const s = new Szene(page, Date.now());
    try {
      await sz.spiel(s, d);
    } catch (e) {
      await page.screenshot({ path: join(dir, `${sz.id}-fehler.png`) }).catch(() => {});
      await ctx.close();
      throw new Error(`Szene ${sz.id}: ${e.message.split('\n')[0]} (Bild ${relative(ROOT, join(dir, `${sz.id}-fehler.png`))})`);
    }
    s.halt();
    await ctx.close();
    const roh = readdirSync(tmp).find(f => f.endsWith('.webm'));
    renameSync(join(tmp, roh), join(dir, `${sz.id}.webm`));
    rmSync(tmp, { recursive: true, force: true });
    const laenge = s.teile.reduce((n, [a, b]) => n + b - a, 0);
    // Nach jeder Szene sichern: Bricht eine spätere ab, bleiben die fertigen Clips nutzbar
    meta.szenen[sz.id] = { teile: s.teile, laenge: +laenge.toFixed(2), aufgenommen: new Date().toISOString().slice(0, 10), film: d.film };
    meta.aufgenommen = meta.szenen[sz.id].aufgenommen;
    meta.versionen = d.versionen;
    writeFileSync(join(dir, 'meta.json'), JSON.stringify(meta, null, 2) + '\n');
    console.log(`Szene ${sz.id}: ${s.teile.length} Teil(e), ${laenge.toFixed(1)} s`);
  }
  await browser.close();
}

// ── Einblendungen und Titelkarten als PNG (Schrift der Projektseite) ──────────
const FONT = (f) => `data:font/woff2;base64,${readFileSync(join(ROOT, 'assets/fonts', f)).toString('base64')}`;
const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
function kartenHtml(inhalt, { durchsichtig = false } = {}) {
  return `<!doctype html><html><head><meta charset="utf-8"><style>
@font-face{font-family:'DM Sans';font-weight:100 1000;src:url(${FONT('dm-sans.woff2')}) format('woff2')}
@font-face{font-family:'DM Mono';font-weight:400;src:url(${FONT('dm-mono-400.woff2')}) format('woff2')}
html,body{margin:0;width:${W}px;height:${H}px;overflow:hidden;font-family:'DM Sans',sans-serif;background:${durchsichtig ? 'transparent' : '#f6f8fa'};color:#0f172a}
.blase{position:absolute;bottom:36px;max-width:640px;padding:16px 26px 18px 24px;background:rgba(255,255,255,.97);border-radius:12px;box-shadow:0 10px 30px rgba(15,23,42,.28);border-left:7px solid #2563eb}
.blase.links{left:36px}.blase.rechts{right:36px}
.blase b{display:block;font-size:34px;line-height:1.15;font-weight:700}
.blase span{display:block;margin-top:6px;font-size:21px;line-height:1.3;color:#475569;font-weight:500}
.karte{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;gap:22px}
.marke{display:flex;align-items:center;gap:14px;font-size:28px;font-weight:600;color:#334155}
.marke svg{width:60px;height:60px}
.karte h1{margin:0;font-size:58px;line-height:1.1;font-weight:700;max-width:1060px}
.karte p{margin:0;font-size:26px;color:#475569;max-width:980px}
.karte code{font-family:'DM Mono',monospace;font-size:38px;background:#0f172a;color:#f8fafc;border-radius:12px;padding:16px 34px}
.karte .repo{font-size:24px;color:#1d4ed8;font-weight:600}
</style></head><body>${inhalt}</body></html>`;
}
function logoSvg() {
  return readFileSync(join(ROOT, 'assets/img/logo.svg'), 'utf8').replace(/<\?xml[^>]*>/, '').replace(/<svg\b/, '<svg aria-hidden="true"');
}
async function karten(browser, dir) {
  const page = await browser.newPage({ viewport: { width: W, height: H } });
  const shot = async (html, datei, durchsichtig) => {
    await page.setContent(kartenHtml(html, { durchsichtig }), { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    await page.screenshot({ path: datei, omitBackground: durchsichtig });
  };
  const S = TEXTE.start, E = TEXTE.schluss;
  await shot(`<div class="karte"><div class="marke">${logoSvg()}<span>Energietracker</span></div><h1>${esc(S.titel)}</h1><p>${esc(S.unter)}</p></div>`, join(dir, 'karte-start.png'), false);
  await shot(`<div class="karte"><div class="marke">${logoSvg()}<span>Energietracker</span></div><h1>${esc(E.titel)}</h1><code>${esc(E.befehl)}</code><div class="repo">${esc(E.repo)}</div></div>`, join(dir, 'karte-schluss.png'), false);
  for (const sz of SZENEN.filter(x => x.spiel)) {
    const t = TEXTE[sz.id];
    await shot(`<div class="blase ${sz.lage || 'links'}"><b>${esc(t.titel)}</b><span>${esc(t.unter)}</span></div>`, join(dir, `text-${sz.id}.png`), true);
  }
  await page.close();
}

// ── schneiden: Teile, Einblendungen, Überblendungen, MP4 (H.264), Poster ──
function ff(args) {
  if (!FFMPEG) throw new Error('ffmpeg fehlt (--ffmpeg=<Pfad>)');
  execFileSync(FFMPEG, ['-hide_banner', '-loglevel', 'error', '-y', ...args], { stdio: ['ignore', 'inherit', 'inherit'] });
}
function probe(datei) {
  if (!FFPROBE) throw new Error('ffprobe fehlt (--ffprobe=<Pfad>)');
  return JSON.parse(execFileSync(FFPROBE, ['-v', 'error', '-show_format', '-show_streams', '-of', 'json', datei], { encoding: 'utf8' }));
}
const ZWISCHEN = ['-c:v', 'libx264', '-preset', 'veryfast', '-crf', '14', '-pix_fmt', 'yuv420p', '-r', String(FPS), '-an'];

async function schneiden() {
  const dir = join(ARBEIT, SPRACHE);
  const meta = JSON.parse(readFileSync(join(dir, 'meta.json'), 'utf8'));
  const fehlt = SZENEN.filter(s => s.spiel && !meta.szenen[s.id]).map(s => s.id);
  // --luecken: Vorschau ohne die fehlenden Szenen (etwa solange der Film-Schalter fehlt); R13 meldet dann die Länge
  if (fehlt.length && !ARG.luecken) throw new Error(`Rohclips fehlen (${SPRACHE}): ${fehlt.join(', ')}; erst node tools/film.mjs aufnehmen --sprache=${SPRACHE}`);
  if (fehlt.length) console.warn(`Vorschau ohne ${fehlt.join(', ')}`);
  const browser = await browserStart();
  await karten(browser, dir);
  await browser.close();
  const clips = [];
  for (const sz of SZENEN.filter(s => !fehlt.includes(s.id))) {
    const aus = join(dir, `clip-${sz.id}.mp4`);
    if (sz.karte) {
      ff(['-loop', '1', '-framerate', String(FPS), '-t', String(sz.dauer), '-i', join(dir, `karte-${sz.karte}.png`), '-vf', `scale=${W}:${H},format=yuv420p`, ...ZWISCHEN, aus]);
      clips.push({ id: sz.id, datei: aus, dauer: sz.dauer });
      continue;
    }
    const { teile } = meta.szenen[sz.id];
    const dauer = teile.reduce((n, [a, b]) => n + b - a, 0);
    const n = teile.length;
    const split = n > 1 ? `[0:v]split=${n}${teile.map((_, i) => `[r${i}]`).join('')};` : '';
    const stuecke = teile.map(([a, b], i) => `[${n > 1 ? `r${i}` : '0:v'}]trim=start=${a}:end=${b},setpts=PTS-STARTPTS[t${i}]`).join(';');
    const kette = n > 1 ? `;${teile.map((_, i) => `[t${i}]`).join('')}concat=n=${n}:v=1:a=0[v0]` : ';[t0]null[v0]';
    const ein = 0.25, aus2 = Math.max(ein + 1, dauer - 0.55);
    const filter = `${split}${stuecke}${kette};[v0]fps=${FPS},scale=${W}:${H},format=yuv420p[v];`
      + `[1:v]format=rgba,fade=t=in:st=${ein}:d=0.3:alpha=1,fade=t=out:st=${aus2.toFixed(2)}:d=0.3:alpha=1[c];[v][c]overlay=0:0:format=auto,format=yuv420p[o]`;
    ff(['-i', join(dir, `${sz.id}.webm`), '-loop', '1', '-framerate', String(FPS), '-i', join(dir, `text-${sz.id}.png`),
      '-filter_complex', filter, '-map', '[o]', '-t', dauer.toFixed(3), ...ZWISCHEN, aus]);
    clips.push({ id: sz.id, datei: aus, dauer: +probe(aus).format.duration });
  }
  // Überblendungen: Anfang jeder Szene = Summe der Längen davor minus die Blenden
  const eing = clips.flatMap(c => ['-i', c.datei]);
  let filter = clips.map((c, i) => `[${i}:v]settb=AVTB,fps=${FPS},format=yuv420p[e${i}]`).join(';');
  let vorher = 'e0', summe = clips[0].dauer;
  for (let i = 1; i < clips.length; i++) {
    const off = summe - BLENDE * i;
    filter += `;[${vorher}][e${i}]xfade=transition=fade:duration=${BLENDE}:offset=${off.toFixed(3)}[x${i}]`;
    vorher = `x${i}`;
    summe += clips[i].dauer;
  }
  const master = join(dir, 'master.mp4');
  ff([...eing, '-filter_complex', filter, '-map', `[${vorher}]`, ...ZWISCHEN, master]);
  const laenge = +probe(master).format.duration;
  console.log(`Schnitt ${SPRACHE}: ${clips.length} Szenen, ${laenge.toFixed(1)} s`);
  if (laenge < DAUER[0] || laenge > DAUER[1]) console.warn(`Achtung: ${laenge.toFixed(1)} s, gewünscht ${DAUER[0]} bis ${DAUER[1]} s`);

  mkdirSync(ZIEL, { recursive: true });
  const ohneMeta = ['-an', '-map_metadata', '-1', '-map_chapters', '-1', '-fflags', '+bitexact', '-flags:v', '+bitexact'];
  const kodiere = (datei, args, crfs) => {
    for (const crf of crfs) {
      ff(['-i', master, ...args(crf), ...ohneMeta, datei]);
      const g = statSync(datei).size;
      console.log(`  ${relative(ROOT, datei)}: CRF ${crf}, ${(g / 1048576).toFixed(2)} MB`);
      if (g <= MAX_BYTES) return;
    }
    throw new Error(`${relative(ROOT, datei)} bleibt über 8 MB`);
  };
  // Nur MP4 (H.264): spielt in allen heutigen Browsern; kein WebM (Entscheidung des Leads, 08.12.2026)
  kodiere(join(ZIEL, `demohaus.${SPRACHE}.mp4`), (crf) => ['-c:v', 'libx264', '-preset', 'slow', '-crf', String(crf), '-profile:v', 'high', '-pix_fmt', 'yuv420p', '-movflags', '+faststart'], [21, 24, 27, 30]);
  // Poster: ein Bild aus der gewählten Szene, mit Einblendung
  const vor = clips.slice(0, clips.findIndex(c => c.id === POSTER.szene));
  const t = vor.reduce((n, c) => n + c.dauer, 0) - BLENDE * vor.length + POSTER.bei;
  const png = join(dir, 'poster.png');
  ff(['-ss', t.toFixed(2), '-i', master, '-frames:v', '1', png]);
  const webp = join(ZIEL, `demohaus.${SPRACHE}.webp`);
  if (!CWEBP) throw new Error('cwebp fehlt (libwebp)');
  execFileSync(CWEBP, ['-quiet', '-q', '82', '-metadata', 'none', png, '-o', webp]);
  console.log(`  ${relative(ROOT, webp)}: Poster bei ${t.toFixed(1)} s`);
  meta.schnitt = { laenge: +laenge.toFixed(2), szenen: clips.map(c => ({ id: c.id, dauer: +c.dauer.toFixed(2) })) };
  writeFileSync(join(dir, 'meta.json'), JSON.stringify(meta, null, 2) + '\n');
  pruefen();
}

// ── pruefen: Dauer, Größe, Codec je Fassung; schreibt assets/film/quellen.json ──
function pruefen() {
  const liste = [];
  const fehler = [];
  for (const lang of ['de', 'en']) {
    const meta = existsSync(join(ARBEIT, lang, 'meta.json')) ? JSON.parse(readFileSync(join(ARBEIT, lang, 'meta.json'), 'utf8')) : null;
    for (const [ext, typ, codec] of [['mp4', 'video/mp4', 'h264']]) {
      const datei = join(ZIEL, `demohaus.${lang}.${ext}`);
      if (!existsSync(datei)) { fehler.push(`fehlt: ${relative(ROOT, datei)}`); continue; }
      const p = probe(datei);
      const v = p.streams.find(s => s.codec_type === 'video');
      const ton = p.streams.some(s => s.codec_type === 'audio');
      const e = { datei: relative(ROOT, datei), sprache: lang, typ, codec: v.codec_name, breite: v.width, hoehe: v.height, dauer: +(+p.format.duration).toFixed(2), groesse: +p.format.size };
      if (v.codec_name !== codec) fehler.push(`${e.datei}: Codec ${v.codec_name}, erwartet ${codec}`);
      if (ton) fehler.push(`${e.datei}: hat eine Tonspur`);
      if (e.groesse > MAX_BYTES) fehler.push(`${e.datei}: ${(e.groesse / 1048576).toFixed(2)} MB, mehr als 8 MB`);
      if (e.dauer < DAUER[0] || e.dauer > DAUER[1]) fehler.push(`${e.datei}: ${e.dauer} s, nicht ${DAUER[0]} bis ${DAUER[1]} s`);
      if (meta) Object.assign(e, { aufgenommen: meta.aufgenommen, demohaus: meta.versionen });
      liste.push(e);
      console.log(`${e.datei}: ${e.codec} ${e.breite} × ${e.hoehe}, ${e.dauer} s, ${(e.groesse / 1048576).toFixed(2)} MB${ton ? ', MIT TON' : ', ohne Ton'}`);
    }
    const poster = join(ZIEL, `demohaus.${lang}.webp`);
    if (existsSync(poster)) liste.push({ datei: relative(ROOT, poster), sprache: lang, typ: 'image/webp', breite: W, hoehe: H, groesse: statSync(poster).size });
    else fehler.push(`fehlt: ${relative(ROOT, poster)}`);
  }
  if (existsSync(ZIEL)) writeFileSync(join(ZIEL, 'quellen.json'), JSON.stringify({ werkzeug: 'site/tools/film.mjs', dateien: liste }, null, 2) + '\n');
  if (fehler.length) { console.error(`Film: ${fehler.length} Befund(e)\n  ${fehler.join('\n  ')}`); process.exitCode = 1; } else console.log('Film geprüft: Dauer, Größe, Codec, ohne Ton');
}

const BEFEHLE = { bilder, aufnehmen, schneiden, pruefen };
if (!BEFEHLE[BEFEHL]) {
  console.error('node tools/film.mjs bilder|aufnehmen|schneiden|pruefen [--sprache=de|en] [--szenen=a,b] [--bilder=a,b] [--thema=hell|dunkel] [--demohaus=…] [--arbeit=…]');
  process.exit(2);
}
await BEFEHLE[BEFEHL]();
