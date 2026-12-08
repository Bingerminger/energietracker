#!/usr/bin/env node
/* =========================================================================
   measure-large-household.mjs — Antwortzeiten mit großen Datenmengen (v3.7.0).

   Baut mit tools/large-household.mjs Haushalte verschiedener Größe, startet
   je einen eigenen PHP-Server und misst die Endpunkte der Hauptansichten
   (Median und langsamster von n Läufen, nach einem Aufwärmlauf). Mit
   --render zusätzlich die Zeit bis eine Ansicht in JSDOM fertig dasteht
   (echte App, alle Anfragen gegen den Server; ohne Zeichnen der Diagramme).

     node tools/measure-large-household.mjs                       # 10 Jahre, 2 Jahre Viertelstunden
     node tools/measure-large-household.mjs --years 5,10,20,30 --runs 5
     NODE_PATH=… node tools/measure-large-household.mjs --render --json /tmp/messung.json

   Optionen: --years (Liste), --qh-years (2), --runs (5), --port (Startport,
   sonst frei), --demo (zusätzlich die Beispieldaten als Vergleich),
   --tank [--tank-years n] (v3.13.0: Heizöltank dazu, auf Wunsch über mehr
   Jahre; misst auch die Heizöl-Ansichten), --render, --json <Datei>.
   v3.14.0: --memory (Spitzenspeicher je Anfrage: je Endpunkt ein frischer
   Server ohne Grenze, gemessen wie PHP die Grenze prüft), --memory-limit <Wert>
   (Grenze des Servers für die Zeitmessung, sonst die der php.ini), --root
   <Verzeichnis> (misst einen anderen Stand, etwa die Basis eines Pakets),
   --cache warm|kalt|aus (v3.14.0, N1006: Ergebnisse über Anfragen; warm füllt
   der Aufwärmlauf, kalt leert vor jedem Abruf, aus = ET_CACHE=off).
   Ergebnis als Markdown-Tabelle auf stdout; die Zahlen stehen in
   docs/entwicklung/messung-grosse-daten.md.
   ========================================================================= */
import { spawn, spawnSync } from 'node:child_process';
import { cpSync, existsSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir, cpus } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { buildLargeHousehold } from './large-household.mjs';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const sleep = (ms) => new Promise(r => setTimeout(r, ms));
const freePort = () => new Promise((res, rej) => {
  const s = createServer();
  s.once('error', rej);
  s.listen(0, '127.0.0.1', () => { const { port } = s.address(); s.close(() => res(port)); });
});

/** Die Endpunkte der Hauptansichten — je Ansicht der Aufruf, auf den sie wartet. */
export function endpoints({ year, qhYear, meters }) {
  const m = (u) => meters[u];
  const scenario = { utility: 'gas', meter_id: m('gas'), model: 'standard', winter_pct: 10, room_temp_delta: 0, saving_pct: 0, baseload_pct: 0, ev_km: 0, measures: [], tariff: { kind: 'current' } };
  return [
    { view: 'Übersicht', label: 'Zusammenfassung', path: '/api/summary' },
    { view: 'Übersicht', label: 'Termine (90 Tage)', path: '/api/agenda?days=90' },
    { view: 'Übersicht', label: 'Einordnung', path: `/api/benchmarks/comparison?year=${year}` },
    { view: 'Verbrauchsart', label: 'Gas: Verbrauch je Monat', path: `/api/utility/gas/meters/${m('gas')}/consumption` },
    { view: 'Verbrauchsart', label: 'Gas: Vertragsstatus/Saldo', path: `/api/utility/gas/meters/${m('gas')}/contract-status` },
    { view: 'Verbrauchsart', label: 'Strom: Verbrauch je Monat', path: `/api/utility/strom/meters/${m('strom')}/consumption` },
    { view: 'Verbrauchsart', label: 'Strom: Ablesungen (Liste)', path: `/api/utility/strom/readings?meter_id=${m('strom')}` },
    { view: 'Verbrauchsart', label: 'PV: Eigenverbrauch', path: '/api/pv-summary' },
    { view: 'Analyse', label: 'Effizienz', path: `/api/benchmarks/efficiency?year=${year}` },
    { view: 'Abrechnungsperioden', label: 'Gas: Perioden je Zähler', path: `/api/utility/gas/meters/${m('gas')}/billing-periods` },
    { view: 'Abrechnungsperioden', label: 'Gas: Perioden der Art', path: '/api/utility/gas/billing-periods' },
    { view: 'Jahresbericht', label: 'Modell (Druckansicht)', path: `/api/reports/yearly?year=${year}` },
    { view: 'Jahresbericht', label: 'Modell mit Anhang', path: `/api/reports/yearly?year=${year}&detail=1` },
    { view: 'Flexibilität', label: 'Auswertung', path: `/api/flexibility?year=${qhYear}` },
    { view: 'Flexibilität', label: 'Kachel der Übersicht', path: `/api/flexibility?year=${qhYear}&summary=1` },
    { view: 'Prognose-Werkstatt', label: 'Gas: Prognose', path: `/api/utility/gas/meters/${m('gas')}/forecast` },
    { view: 'Prognose-Werkstatt', label: 'Gas: Szenario „Kalter Winter“', path: '/api/forecast/scenario', method: 'POST', body: scenario },
    // v3.13.0 — mit Tank (large-household --tank): die Ansichten, die das Tankbuch lesen
    ...(m('heizoel') ? [
      { view: 'Verbrauchsart', label: 'Heizöl: Verbrauch je Monat', path: `/api/utility/heizoel/meters/${m('heizoel')}/consumption` },
      { view: 'Verbrauchsart', label: 'Heizöl: Bestand (Tankbuch)', path: `/api/utility/heizoel/meters/${m('heizoel')}/stock-history` },
      { view: 'Prognose-Werkstatt', label: 'Heizöl: Prognose', path: `/api/utility/heizoel/meters/${m('heizoel')}/forecast` },
    ] : []),
  ];
}

/**
 * v3.14.0 — `root`: der Stand, der antwortet (sonst dieses Repository); `php`: Schalter für PHP vor `-S`
 * (etwa `-d memory_limit=128M`); `env`: zusätzliche Umgebung.
 */
async function startServer(dataDir, port, { root = ROOT, php = [], env = {} } = {}) {
  const proc = spawn('php', [...php, '-S', `127.0.0.1:${port}`, 'router.php'], {
    cwd: root, env: { ...process.env, ET_DATA_DIR: dataDir, ET_LOG_DEST: 'null', ...env }, stdio: 'ignore',
  });
  const base = `http://127.0.0.1:${port}`;
  for (let i = 0; i < 100; i++) {
    try { if ((await fetch(base + '/api/health')).ok) return { proc, base }; } catch { /* startet noch */ }
    await sleep(100);
  }
  proc.kill();
  throw new Error('Server kam nicht hoch');
}

async function timed(base, e) {
  const t0 = performance.now();
  const r = await fetch(base + e.path, e.method ? { method: e.method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(e.body) } : undefined);
  const buf = await r.arrayBuffer();
  return { ms: performance.now() - t0, status: r.status, bytes: buf.byteLength };
}

/**
 * Misst alle Endpunkte gegen einen laufenden Server.
 * v3.14.0 — `status` ist der schlechteste aller Abrufe samt Aufwärmlauf: Ein Fehler 500 in einem der Läufe davor
 * (der eingebaute Server rechnet nacheinander in einem Prozess, die Speichergrenze hängt auch an der Anfrage davor)
 * verschwand vorher hinter dem letzten Lauf.
 * @returns {Promise<Array<{view, label, path, median, max, status, bytes}>>}
 */
export async function measureEndpoints(base, ctx, runs = 5, { beforeEach = null } = {}) {
  const out = [];
  for (const e of endpoints(ctx)) {
    // v3.14.0 (Paket B1) — `beforeEach` vor jedem Abruf (etwa den Cache leeren: kalt)
    if (beforeEach) await beforeEach();
    let worst = (await timed(base, e)).status;   // Aufwärmen (Opcache, Dateicache)
    const ms = [];
    let last = null;
    for (let i = 0; i < runs; i++) { if (beforeEach) await beforeEach(); last = await timed(base, e); ms.push(last.ms); worst = Math.max(worst, last.status); }
    ms.sort((a, b) => a - b);
    out.push({ view: e.view, label: e.label, path: e.path, median: ms[Math.floor(ms.length / 2)], max: ms[ms.length - 1], status: worst, bytes: last.bytes });
  }
  return out;
}

// ── v3.14.0: Spitzenspeicher je Anfrage ──
// Eine PHP-Datei vor jeder Anfrage (auto_prepend_file) schreibt beim Ende der Anfrage die Spitze in ein Protokoll:
// `real` wie PHP die Grenze `memory_limit` prüft (belegte Blöcke zu 2 MB samt großer Stücke), `used` die Summe der
// belegten Speicherstücke. Gemessen wird ohne Grenze, je Endpunkt mit einem frischen Server: Im selben Prozess trägt
// eine Anfrage einen Teil des Speichers der vorigen mit, die Zahl hinge sonst an der Reihenfolge.
const PEAK_PREPEND = `<?php
register_shutdown_function(static function (): void {
    $f = getenv('ET_MEASURE_PEAK_LOG');
    if (!is_string($f) || $f === '') return;
    $e = error_get_last();
    $fatal = $e !== null && in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR], true);
    file_put_contents($f, json_encode(['uri' => $_SERVER['REQUEST_URI'] ?? '', 'real' => memory_get_peak_usage(true),
        'used' => memory_get_peak_usage(), 'fatal' => $fatal ? substr((string)$e['message'], 0, 200) : null]) . "\\n", FILE_APPEND | LOCK_EX);
});
`;

/**
 * Spitzenspeicher je Endpunkt (MB, 1 MB = 1.048.576 Byte), je Endpunkt ein frischer Server ohne Grenze.
 * @returns {Promise<Array<{view, label, path, status, peak_mb, used_mb}>>}
 */
export async function measurePeaks(dataDir, ctx, { root = ROOT, port = 0, beforeEach = null } = {}) {
  const dir = mkdtempSync(join(tmpdir(), 'et-peak-'));
  const prepend = join(dir, 'peak.php');
  const log = join(dir, 'peak.jsonl');
  writeFileSync(prepend, PEAK_PREPEND);
  const mb = (b) => Math.round(b / 1048576 * 10) / 10;
  const out = [];
  try {
    for (const e of endpoints(ctx)) {
      const { proc, base } = await startServer(dataDir, port || await freePort(), {
        root, php: ['-d', 'memory_limit=-1', '-d', `auto_prepend_file=${prepend}`], env: { ET_MEASURE_PEAK_LOG: log } });
      try {
        if (beforeEach) await beforeEach();   // v3.14.0 (Paket B1) — etwa den Cache leeren (kalt)
        writeFileSync(log, '');
        const r = await timed(base, e);
        let line = null;
        for (let i = 0; i < 100 && !line; i++) {
          line = (existsSync(log) ? readFileSync(log, 'utf8') : '').split('\n').filter(Boolean).map(l => JSON.parse(l)).find(l => !l.uri.startsWith('/api/health')) ?? null;
          if (!line) await sleep(20);
        }
        out.push({ view: e.view, label: e.label, path: e.path, status: r.status, peak_mb: line ? mb(line.real) : null, used_mb: line ? mb(line.used) : null });
      } finally {
        const gone = proc.exitCode !== null || proc.signalCode !== null ? Promise.resolve() : new Promise(res => proc.once('exit', res));
        proc.kill();
        await gone;
      }
    }
  } finally {
    rmSync(dir, { recursive: true, force: true });
  }
  return out;
}

/** v3.14.0 — die Speichergrenze, mit der PHP mit diesen Schaltern startet (Text wie in der php.ini, -1 = ohne). */
function phpMemoryLimit(php = []) {
  const r = spawnSync('php', [...php, '-r', 'echo ini_get("memory_limit");'], { encoding: 'utf8' });
  return r.status === 0 ? r.stdout.trim() : null;
}

/** Kontext (Jahr, Viertelstundenjahr, Zähler) aus einem laufenden Server. */
export async function contextOf(base) {
  const get = async (p) => (await (await fetch(base + p)).json()).data;
  const meters = {};
  for (const u of ['gas', 'strom', 'wasser', 'pv_einspeisung', 'pv_erzeugung', 'heizoel']) meters[u] = (await get(`/api/utility/${u}/meters`))?.[0]?.id ?? null;
  const intervals = await get('/api/intervals').catch(() => []);
  const qhYears = (Array.isArray(intervals) ? intervals : intervals?.series || []).filter(s => s.kind === 'energy').map(s => s.year);
  const year = new Date().getFullYear() - 1;
  return { year, qhYear: qhYears.length ? Math.max(...qhYears) : year, meters };
}

// ── Render-Zeit in JSDOM (eigener Prozess: die App-Module laden einmal je Prozess) ──
async function renderChild(base, routes) {
  const { createRequire } = await import('node:module');
  const require = createRequire(import.meta.url);
  const { JSDOM, VirtualConsole } = require('jsdom');
  const html = await (await fetch(base + '/')).text();
  const dom = new JSDOM(html, { url: base + '/#/help', pretendToBeVisual: true, virtualConsole: new VirtualConsole() });
  const w = dom.window;
  for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Element', 'Node', 'CustomEvent', 'Event',
    'getComputedStyle', 'localStorage', 'sessionStorage', 'MouseEvent', 'KeyboardEvent', 'requestAnimationFrame', 'MutationObserver']) {
    try { global[k] = w[k]; } catch { Object.defineProperty(global, k, { value: w[k], configurable: true, writable: true }); }
  }
  Object.defineProperty(global, 'navigator', { value: w.navigator, configurable: true, writable: true });
  let inflight = 0;
  const nativeFetch = global.fetch;
  const f = async (input, init) => {
    let url = typeof input === 'string' ? input : input?.url;
    if (!/^https?:/.test(url)) url = new URL(url, w.location.href).href;
    if (!url.startsWith(base) || /update-check|geocode|sync/.test(url)) return new Response('{"success":false}', { status: 503 });
    inflight++;
    try { const r = await nativeFetch(url, init); const b = await r.arrayBuffer(); return new Response([204, 304].includes(r.status) ? null : b, { status: r.status, headers: r.headers }); }
    finally { inflight--; }
  };
  w.fetch = f; global.fetch = f;
  w.matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
  w.scrollTo = () => {};
  const Chart = function (canvas, config) { return { canvas, config, destroy() {}, update() {}, resize() {} }; };
  Chart.defaults = { color: '', borderColor: '', font: { family: '', size: 12 }, plugins: { legend: { labels: {} }, tooltip: {} }, scale: { grid: {}, ticks: {} } };
  Chart.register = () => {};
  w.Chart = Chart; global.Chart = Chart;
  process.on('unhandledRejection', () => {});
  const settle = async () => {
    let quiet = 0;
    for (let i = 0; i < 3000; i++) {
      if (inflight === 0 && !w.document.querySelector('#view .loading, #view [aria-busy="true"]')) { if (++quiet >= 3) return; } else quiet = 0;
      await sleep(5);
    }
  };
  await import(pathToFileURL(join(ROOT, 'public/js/app.js')).href);
  await settle();
  const out = [];
  for (const r of routes) {
    const ms = [];
    for (let i = 0; i < 3; i++) {
      w.location.hash = '#/help';
      await settle();
      const t0 = performance.now();
      w.location.hash = r.hash;
      await sleep(5);
      await settle();
      ms.push(performance.now() - t0 - 15);   // drei ruhige Prüfungen à 5 ms abgezogen
    }
    ms.sort((a, b) => a - b);
    out.push({ ...r, median: ms[1], max: ms[2] });
  }
  return out;
}

export const RENDER_ROUTES = (ctx) => [
  { view: 'Übersicht', hash: '#/dashboard' },
  { view: 'Verbrauchsart (Gas)', hash: '#/utility/gas' },
  { view: 'Verbrauchsart (Strom)', hash: '#/utility/strom' },
  { view: 'Analyse', hash: '#/analysis' },
  { view: 'Prognose-Werkstatt', hash: '#/forecast' },
  { view: 'Flexibilität', hash: '#/flexibility' },
  { view: 'Jahresbericht (Druckansicht)', hash: `#/report/print?year=${ctx.year}` },
  { view: 'Zählerstände erfassen', hash: '#/zaehlerstaende' },
];

function renderInChild(base, ctx) {
  return new Promise((res, rej) => {
    const p = spawn(process.execPath, [fileURLToPath(import.meta.url), '--render-child', base, JSON.stringify(RENDER_ROUTES(ctx))], { stdio: ['ignore', 'pipe', 'inherit'], env: process.env });
    let out = '';
    p.stdout.on('data', d => { out += d; });
    p.on('close', code => { try { res(JSON.parse(out.trim().split('\n').pop())); } catch { rej(new Error(`Render-Messung fehlgeschlagen (${code})`)); } });
  });
}

// ── Aufruf ──
if (import.meta.url === pathToFileURL(process.argv[1] || '').href) {
  const args = process.argv.slice(2);
  if (args[0] === '--render-child') {
    const res = await renderChild(args[1], JSON.parse(args[2]));
    console.log(JSON.stringify(res));
    process.exit(0);
  }
  const opt = (k, d) => { const i = args.indexOf(`--${k}`); return i >= 0 ? args[i + 1] : d; };
  const sizes = String(opt('years', '10')).split(',').map(Number).filter(n => n > 0);
  const runs = Number(opt('runs', 5));
  const qhYears = Number(opt('qh-years', 2));
  let port = Number(opt('port', 0));
  // v3.14.0 — der gemessene Stand (Basis eines Pakets gegen die Arbeitskopie) und die Grenze des Servers
  const root = resolve(opt('root', ROOT));
  const php = opt('memory-limit') ? ['-d', `memory_limit=${opt('memory-limit')}`] : [];
  // v3.14.0 (Paket B1, N1006) — Ergebnisse über Anfragen: warm (Vorgabe: der Aufwärmlauf füllt den Cache), kalt (vor jedem
  // Abruf geleert) oder aus (ET_CACHE=off, wie bis v3.13). Ein Stand ohne Cache misst in jedem Fall wie bisher.
  const cache = opt('cache', 'warm');
  if (!['warm', 'kalt', 'aus'].includes(cache)) { console.error(`--cache: warm, kalt oder aus (nicht ${cache})`); process.exit(2); }
  // aus: für jeden Server dieses Laufs (startServer reicht die Umgebung des Werkzeugs durch)
  if (cache === 'aus') process.env.ET_CACHE = 'off';
  const result = { measured_at: new Date().toISOString(), node: process.version, cpus: cpus()[0]?.model, runs,
    root, memory_limit: phpMemoryLimit(php), cache, sets: [] };
  const sets = [...(args.includes('--demo') ? [{ name: 'Beispieldaten (demo-data)', demo: true }] : []), ...sizes.map(y => ({ name: `${y} Jahre`, years: y }))];
  for (const s of sets) {
    const dir = mkdtempSync(join(tmpdir(), 'et-measure-'));
    let info = null;
    const t0 = Date.now();
    if (s.demo) {
      for (const entry of readdirSync(join(root, 'demo-data'))) {
        if (['personas', 'demohaus', 'sources', 'translations.json', 'energietracker-demo-backup.json', 'README.md'].includes(entry)) continue;
        cpSync(join(root, 'demo-data', entry), join(dir, entry), { recursive: true });
      }
    } else {
      info = buildLargeHousehold(dir, { years: s.years, qhYears, tank: args.includes('--tank'),
        ...(opt('tank-years') ? { tankYears: Number(opt('tank-years')) } : {}) });
    }
    const p = port ? port++ : await freePort();
    // v3.14.0 — kalt: vor jedem Abruf die gemerkten Ergebnisse löschen (r…json; die Speicherspitze schreibt der Server
    // daneben am Ende jeder Anfrage); gemerkt wird nur, was älter als zwei Sekunden ist (ResultCache)
    const beforeEach = cache === 'kalt' ? () => {
      const c = join(dir, 'cache');
      for (const f of existsSync(c) ? readdirSync(c) : []) if (/^r\d+-.*\.json$/.test(f)) rmSync(join(c, f), { force: true });
    } : null;
    if (cache !== 'aus') await sleep(2500);
    try {
      const { proc, base } = await startServer(dir, p, { root, php });
      let ctx, eps, first, render;
      try {
        const firstStart = performance.now();
        await fetch(base + '/api/settings');
        first = performance.now() - firstStart;
        ctx = await contextOf(base);
        // v3.14.0 — die erste Zusammenfassung legt die Kennung der Installation an (instance.json, einmal je Installation):
        // vorher abrufen, dann mit Cache die Wartezeit, sonst misst „warm“ die ersten Abrufe ohne Treffer
        await (await fetch(base + '/api/summary')).arrayBuffer();
        if (cache !== 'aus') await sleep(2500);
        eps = await measureEndpoints(base, ctx, runs, { beforeEach });
        render = args.includes('--render') ? await renderInChild(base, ctx) : null;
      } finally {
        const gone = proc.exitCode !== null || proc.signalCode !== null ? Promise.resolve() : new Promise(res => proc.once('exit', res));
        proc.kill();
        await gone;
      }
      // v3.14.0 — mit --memory je Endpunkt die Spitze (eigener Server, ohne Grenze, derselbe Port)
      if (args.includes('--memory')) {
        const peaks = await measurePeaks(dir, ctx, { root, port: p, beforeEach });
        eps.forEach((e, i) => { e.peak_mb = peaks[i].peak_mb; e.used_mb = peaks[i].used_mb; });
      }
      result.sets.push({ name: s.name, years: s.years ?? null, readings: info?.readings ?? null, intervals: info?.intervals ?? null, build_ms: Date.now() - t0, first_request_ms: first, endpoints: eps, render });
      console.error(`· ${s.name}: ${eps.length} Endpunkte gemessen${render ? ', Ansichten gerendert' : ''}${args.includes('--memory') ? ', Speicher je Anfrage' : ''}`);
    } finally {
      rmSync(dir, { recursive: true, force: true });
    }
  }
  if (opt('json')) writeFileSync(opt('json'), JSON.stringify(result, null, 2));
  console.log(endpointTables(result));
  if (result.sets.some(s => s.render)) {
    const names = result.sets.map(s => s.name);
    console.log(`\n| Ansicht (JSDOM) | ${names.join(' | ')} |\n|---|${names.map(() => '---:').join('|')}|`);
    result.sets.find(s => s.render).render.forEach((r, i) => console.log(`| ${r.view} | ${result.sets.map(s => s.render ? fmtMs(s.render[i].median) : '–').join(' | ')} |`));
  }
  console.log(`\nAblesungen: ${result.sets.map(s => `${s.name} ${s.readings ?? '–'}`).join(', ')} · Median aus ${runs} Läufen nach einem Aufwärmlauf · ${result.cpus}, Node ${result.node} · memory_limit ${result.memory_limit ?? '?'} · Cache ${cache}`);
}

function fmtMs(x) { return x >= 1000 ? `${(x / 1000).toFixed(2)} s` : `${Math.round(x)} ms`; }

/**
 * v3.14.0 — Die Tabellen der Endpunkte als Markdown: Zeit (Median, „HTTP …“ bei einem Fehler in einem der Abrufe) und,
 * wenn gemessen, die Speicherspitze je Anfrage (genutzt, in Klammern belegt). Zeilen über Ansicht und Anfrage, nicht
 * über die Stelle: Die Beispieldaten haben einen Heizöltank, der große Haushalt ohne --tank nicht, die Listen sind
 * verschieden lang (bis v3.13 brach die Ausgabe hier ab). Fehlt ein Endpunkt in einem Satz, steht dort „–“.
 * @param {{sets: Array<{name: string, endpoints: Array<object>}>}} result
 */
export function endpointTables(result) {
  const names = result.sets.map(s => s.name);
  const rowKey = (e) => `${e.view}\u0000${e.label}`;
  const rows = [];
  for (const s of result.sets) for (const e of s.endpoints) if (!rows.some(r => rowKey(r) === rowKey(e))) rows.push(e);
  const cell = (s, r, show) => { const x = s.endpoints.find(e => rowKey(e) === rowKey(r)); return !x ? '–' : show(x); };
  const head = (what) => `| Ansicht | ${what} | ${names.join(' | ')} |\n|---|---|${names.map(() => '---:').join('|')}|`;
  let out = `\n${head('Anfrage')}\n`;
  out += rows.map(r => `| ${r.view} | ${r.label} | ${result.sets.map(s => cell(s, r, x => x.status >= 400 ? `HTTP ${x.status}` : fmtMs(x.median))).join(' | ')} |`).join('\n');
  if (result.sets.some(s => s.endpoints.some(e => e.peak_mb !== undefined))) {
    out += `\n\n${head('Anfrage (Spitze in MB ohne Grenze: genutzt, belegt)')}\n`;
    out += rows.map(r => `| ${r.view} | ${r.label} | ${result.sets.map(s => cell(s, r, x => x.used_mb === null || x.used_mb === undefined ? '?'
      : `${x.used_mb.toFixed(1)} (${x.peak_mb})`)).join(' | ')} |`).join('\n');
  }
  return out;
}
