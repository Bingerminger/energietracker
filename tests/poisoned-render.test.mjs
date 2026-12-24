// =====================================================================
// Ansichten mit präparierten Daten (v3.4.0, N1020).
//
//   node tests/poisoned-render.test.mjs
//
// Die Sicherheitsprüfung 2026-10-12 fand rund 200 Stellen, an denen Text als
// HTML in die Seite geht — alle korrekt escaped, aber nur von Hand geprüft.
// Dieser Test hält das fest: Er startet den echten Server mit den Demo-Daten,
// in denen jeder Freitext (Namen, Notizen, Anbieter, Tarife, Lieferanten …)
// und sogar der Pfad des Datenverzeichnisses HTML und Anführungszeichen
// tragen, lädt die echte App (app.js) in JSDOM und ruft jede Seite auf. Landet
// ein Wert irgendwo ungeschützt im DOM — als Element oder als Attribut —,
// entsteht ein Element mit `data-xss`, und der Test wird rot.
// =====================================================================
import { spawn } from 'node:child_process';
import { createRequire } from 'node:module';
import { cpSync, mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { guardServer } from './server-guard.mjs';   // v3.15.0 — Server endet mit der Suite

const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
};
const sleep = (ms) => new Promise(r => setTimeout(r, ms));

/** Wird ein Wert irgendwo roh eingesetzt, entsteht ein Element mit data-xss. */
const PAYLOAD = `Q"'><i data-xss></i><b data-xss "data-xss="1`;
/**
 * v3.14.0 (Tor) — Stammzertifikat für das mehrzeilige Feld (Heimnetz). Seit v3.13.0 (K2d) gilt ein gespeicherter
 * Wert, den die Prüfung heute abweist, beim Lesen als Vorgabe (SettingsService::all, storedProblems): `</textarea>…`
 * allein ist kein PEM und kam nie im Feld an, das Escaping des Felds blieb ungeprüft. Ein gültiges Zertifikat mit Text
 * danach besteht die Prüfung (erst das Speichern schneidet den Text ab). Selbstsigniert, nur das Zertifikat (der
 * Schlüssel wurde verworfen), CN poisoned-render.test, gültig bis 2126.
 */
const CA_PEM = `-----BEGIN CERTIFICATE-----
MIIDdzCCAl+gAwIBAgIBATANBgkqhkiG9w0BAQsFADBkMR0wGwYDVQQDDBRwb2lz
b25lZC1yZW5kZXIudGVzdDELMAkGA1UEBhMCQVUxEzARBgNVBAgMClNvbWUtU3Rh
dGUxITAfBgNVBAoMGEludGVybmV0IFdpZGdpdHMgUHR5IEx0ZDAgFw0yNjExMjcw
ODA2MjZaGA8yMTI2MTEwMzA4MDYyNlowZDEdMBsGA1UEAwwUcG9pc29uZWQtcmVu
ZGVyLnRlc3QxCzAJBgNVBAYTAkFVMRMwEQYDVQQIDApTb21lLVN0YXRlMSEwHwYD
VQQKDBhJbnRlcm5ldCBXaWRnaXRzIFB0eSBMdGQwggEiMA0GCSqGSIb3DQEBAQUA
A4IBDwAwggEKAoIBAQC4M9QdNAIuOA4QUMywEMjH155qVO281i3vTaFSMBc9iujS
LgTK1g0j51tr2wISyasVD5GPb50Up5LYe/znRjIemAu6cBs7Ffn1WPaN6flCkwxp
I4gJqS08H050v7nhrgdb2C9pWZk3E17swUqUYg5Xp7139iTu8IO9ucXeb6A1DJME
Fh1twBYLVQlFwAVHGGZgckg3CeipXOHY3uC/9d1DXPC7I7ku+yrQD3x+dxS+gI3t
DmK2qoVhlY0yZwPypdT4i5BnPZU9EmhFM8nB5KP/AJYbMvtWpKgX6ogwP2k+x1Qy
i9jiILUxCHSc7C3bdba2dayEKBl9LNIkYCozRqbTAgMBAAGjMjAwMB0GA1UdDgQW
BBQIkk6JW1r0pajZVJu8AVUfxjmepzAPBgNVHRMBAf8EBTADAQH/MA0GCSqGSIb3
DQEBCwUAA4IBAQB0nAgBjFsRxeAvnSYOBySbeOwcc9Til5lCM6uTu6u07Gcm629M
LGKIJWtb5asQTAkLIEXWkJgV6QCKQvh3bHs5OHRxoamcbpoxM713QCLba1e7gvjr
aLmZWQ0ByOb6H/QOMLntk8PW2x2vfPImRIVZjY1BwiZpqRNIyxfrSAdoE9jxXwMK
1ctqqqkvpUZ7mvx6n5j4Z27dT250/EjOOwXSiUk0H3pabU6VzXyFORXUG9hW40Sx
InJNfPmrBRP9+mtBXO6HS0uLCFy7IjLgS+SBQbG2R4k9VnRZreCvPA4CzflTBtCj
JcmNbh4CrA7QfUtlTzvjHr89ghHRVams8VV3
-----END CERTIFICATE-----
`;
/** Freitext-Felder in den Datendateien (Schlüssel, nicht Pfade). */
const TEXT_KEYS = new Set(['name', 'notes', 'note', 'provider', 'tariff_name', 'label', 'supplier', 'title', 'description',
  'serial', 'reason', 'comment', 'location_name', 'reference_source', 'vehicle', 'loadpoint', 'tenant', 'landlord']);

function poison(node) {
  if (Array.isArray(node)) return node.map(poison);
  if (node && typeof node === 'object') {
    const out = {};
    for (const [k, v] of Object.entries(node)) {
      out[k] = typeof v === 'string' && TEXT_KEYS.has(k) ? `${v} ${PAYLOAD}` : poison(v);
    }
    return out;
  }
  return node;
}

function poisonDir(dir) {
  for (const entry of readdirSync(dir)) {
    const path = join(dir, entry);
    if (statSync(path).isDirectory()) { poisonDir(path); continue; }
    if (!entry.endsWith('.json') || ['meta.json', 'temperatures.json'].includes(entry)) continue;
    const data = JSON.parse(readFileSync(path, 'utf8'));
    writeFileSync(path, JSON.stringify(poison(data)));
  }
}

const freePort = () => new Promise((res, rej) => {
  const s = createServer();
  s.once('error', rej);
  s.listen(0, '127.0.0.1', () => { const { port } = s.address(); s.close(() => res(port)); });
});

(async () => {
  // Auch der Pfad des Datenverzeichnisses (System → Diagnose) trägt HTML
  const base = mkdtempSync(join(tmpdir(), 'et-poison-'));
  const dataDir = join(base, `daten-"'><i data-xss>`);   // ohne / (Pfadtrenner)
  mkdirSync(dataDir);
  for (const entry of readdirSync(join(ROOT, 'demo-data'))) {
    if (['personas', 'demohaus', 'sources', 'translations.json', 'energietracker-demo-backup.json', 'README.md'].includes(entry)) continue;
    cpSync(join(ROOT, 'demo-data', entry), join(dataDir, entry), { recursive: true });
  }
  poisonDir(dataDir);
  // Kein Wetterabgleich beim Start (ginge ins Netz)
  const settingsFile = join(dataDir, 'settings.json');
  const settings = JSON.parse(readFileSync(settingsFile, 'utf8'));
  // v3.10.0 — mehrzeiliges Feld (Stammzertifikat): ein Wert, der das Textfeld schließen will
  writeFileSync(settingsFile, JSON.stringify({ ...settings, weather_auto_fill: false, setup_pending: false, ui_level: 'expert',
    home_ca_pem: `${CA_PEM}</textarea>${PAYLOAD}` }));

  const port = await freePort();
  const proc = spawn('php', ['-S', `127.0.0.1:${port}`, 'router.php'], {
    cwd: ROOT, env: { ...process.env, ET_DATA_DIR: dataDir, ET_LOG_DEST: 'null', ET_WEATHER: 'off' }, stdio: 'ignore',   // v3.14.0 (E6): ohne Open-Meteo
  });
  guardServer(proc);
  const BASE = `http://127.0.0.1:${port}/`;
  try {
    let up = false;
    for (let i = 0; i < 100 && !up; i++) {
      try { up = (await fetch(BASE + 'api/health')).ok; } catch { await sleep(100); }
    }
    t('Server mit präparierten Daten läuft', up);
    const meters = await (await fetch(BASE + 'api/utility/strom/meters')).json();
    t('Daten tragen die Präparation', JSON.stringify(meters).includes('data-xss'));

    const html = await (await fetch(BASE)).text();
    const dom = new JSDOM(html, { url: BASE + '#/dashboard', pretendToBeVisual: true });
    const w = dom.window;
    for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event',
      'getComputedStyle', 'localStorage', 'sessionStorage', 'MouseEvent', 'KeyboardEvent', 'requestAnimationFrame']) {
      try { global[k] = w[k]; } catch { Object.defineProperty(global, k, { value: w[k], configurable: true, writable: true }); }
    }
    Object.defineProperty(global, 'navigator', { value: w.navigator, configurable: true, writable: true });
    let inflight = 0;
    const nativeFetch = global.fetch;
    const browserFetch = async (input, init) => {
      if (typeof input === 'string' && !/^https?:\/\//i.test(input)) input = new URL(input, w.location.href).href;
      inflight++;
      try {
        const r = await nativeFetch(input, init);
        const buf = await r.arrayBuffer();
        const empty = [101, 204, 205, 304].includes(r.status) || (init?.method || 'GET').toUpperCase() === 'HEAD';
        return new Response(empty ? null : buf, { status: r.status, statusText: r.statusText, headers: r.headers });
      } finally { inflight--; }
    };
    w.fetch = browserFetch;
    global.fetch = browserFetch;
    w.matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
    w.scrollTo = () => {};
    const Chart = function (canvas, config) { return { canvas, config, destroy() {}, update() {}, resize() {} }; };
    Chart.defaults = { color: '', borderColor: '', font: { family: '', size: 12 },
      plugins: { legend: { labels: {} }, tooltip: {} }, scale: { grid: {}, ticks: {} } };
    Chart.register = () => {};
    w.Chart = Chart; global.Chart = Chart;
    w.confirm = () => true; global.confirm = w.confirm;
    process.on('unhandledRejection', () => {});

    const settle = async () => {
      for (let i = 0; i < 150; i++) {
        await sleep(30);
        if (inflight === 0 && !w.document.querySelector('#view .loading')) { await sleep(80); if (inflight === 0) return; }
      }
    };
    const injected = () => [...w.document.querySelectorAll('[data-xss]')]
      .map(el => el.outerHTML.slice(0, 80) + ' in ' + (el.parentElement?.outerHTML.slice(0, 120) ?? ''));

    await import(pathToFileURL(join(ROOT, 'public/js/app.js')).href);
    await settle();
    t('App startet', !!w.document.querySelector('#view .view-header, #view h1'));

    const { api } = await import(pathToFileURL(join(ROOT, 'public/js/api.js')).href);
    const utilities = await api.listUtilities();
    const active = utilities.filter(u => (settings.active_utilities || utilities.map(x => x.key)).includes(u.key));
    const year = new Date().getFullYear();
    const routes = ['#/dashboard', '#/zaehlerstaende',
      ...active.flatMap(u => [`#/utility/${u.key}`, `#/household/meters?art=${u.key}`, `#/utility/${u.key}/contracts`]),
      `#/utility/gas?year=${year - 1}`,
      '#/contracts', '#/tariffs', '#/bill-check', '#/analysis', '#/forecast', '#/flexibility', '#/report', '#/report/print',
      '#/todo', '#/todo?art=rec', '#/todo?art=rights', '#/todo/dates', '#/todo/history', '#/todo/history/ai', '#/help',
      '#/settings', '#/settings/region', '#/settings/display', '#/household', '#/household/people', '#/household/building', '#/household/utilities', '#/settings/data', '#/settings/calculation',
      '#/connections', '#/connections/reading', '#/connections/homeassistant', '#/connections/homeassistant/meters', '#/connections/homeassistant/notifications', '#/connections/homeassistant/templates', '#/connections/weather', '#/connections/evcc', '#/connections/calendar', '#/connections/ai', '#/connections/ai/connect', '#/connections/keys', '#/connections/homenet', '#/settings/access', '#/settings/expert', '#/settings/system'];
    const hits = [];
    let probe = null;
    let caField = null;
    for (const r of routes) {
      w.location.hash = r;
      await settle();
      for (const h of injected()) hits.push(`${r}: ${h}`);
      w.document.querySelectorAll('[data-xss]').forEach(el => el.removeAttribute('data-xss'));
      if (r === '#/connections/homenet') caField = w.document.querySelector('textarea[data-key="home_ca_pem"]')?.value ?? null;
      if (r === '#/settings/access') {
        for (let i = 0; i < 50 && w.document.querySelector('#security-data-probe')?.dataset.state === 'pending'; i++) await sleep(30);
        probe = w.document.querySelector('#security-data-probe')?.dataset.state ?? null;
      }
    }
    // v3.4.0 (N1020) — Selbsttest im Browser: router.php sperrt data/ (404) → grün
    t('Zugriff: Selbsttest „data/ gesperrt“ läuft und ist grün', probe === 'ok', String(probe));
    const diag = w.document.querySelector('.diag-grid')?.textContent || '';
    t('System → Diagnose zeigt den Pfad als Text', diag.includes('data-xss'), diag.includes('data-xss') ? 'escaped' : 'Pfad fehlt');
    t(`${routes.length} Seiten: kein Wert aus den Daten als HTML`, hits.length === 0, hits.slice(0, 6).join(' | '));
    // v3.14.0 (Tor) — der präparierte Wert kommt im Feld an, sonst prüft die Seite das Escaping nicht (siehe CA_PEM)
    t('Heimnetz: Stammzertifikat mit „</textarea>“ steht als Text im Feld',
      !!caField && caField.includes('BEGIN CERTIFICATE') && caField.includes(`</textarea>${PAYLOAD}`),
      caField === null ? 'Feld fehlt' : caField.slice(-50));
    // v3.12.0 (Designsprache) — rich() und das Zeichen eines Zählers mit denselben Werten
    const Rich = await import(pathToFileURL(join(ROOT, 'public/js/lib/rich.js')).href);
    const Icons = await import(pathToFileURL(join(ROOT, 'public/js/lib/icons.js')).href);
    const box = w.document.createElement('div');
    box.innerHTML = Rich.rich('setups.scene.byHand.data', { settings: PAYLOAD, weather: `**${PAYLOAD}**` });
    t('rich(): Parameter bleiben Text, die Marke des Katalogs wirkt', !box.querySelector('[data-xss]') && box.textContent.includes('data-xss') && box.querySelectorAll('strong').length === 1, box.innerHTML.slice(0, 120));
    box.innerHTML = Rich.richText(`**${PAYLOAD}**`);
    t('richText(): HTML im Text bleibt Text', !box.querySelector('[data-xss]') && box.querySelectorAll('strong').length === 1);
    box.innerHTML = Icons.meterGlyph({ icon: PAYLOAD }, { key: 'gas', icon: 'x' }) + Icons.artIcon({ key: PAYLOAD, glyph: PAYLOAD }) + Icons.icon(PAYLOAD, { title: PAYLOAD, cls: 'x' });
    t('Grafiken: Eingetragenes am Zähler und fremde Namen bleiben Text', !box.querySelector('[data-xss]'), box.innerHTML.slice(0, 160));
  } catch (e) {
    t('Test mit präparierten Daten', false, e.stack || e.message);
  } finally {
    proc.kill();
    rmSync(base, { recursive: true, force: true });
    console.log(`\npoisoned-render: ${pass} bestanden, ${fail} fehlgeschlagen`);
    process.exit(fail ? 1 : 0);
  }
})();
