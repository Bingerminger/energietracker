// =====================================================================
// v3.14.0 (Paket C5, E14) — Wetterabruf per ET_WEATHER=off gesperrt, ohne Server (Antworten erfunden, Form wie
// die API, siehe WeatherSwitchEndpointTest):
//   - „Open-Meteo synchronisieren“ zeigt einen neutralen Hinweis, keinen Fehler und kein „0 Tage übernommen“;
//   - die Ortssuche (403, Code errors.weather.off) zeigt den Hinweis grau, nichts Rotes; entschieden am Code: ein
//     anderer Fehler mit demselben Text bleibt rot;
//   - der Auto-Abgleich in app.js meldet nichts: Er übergeht `skipped` und schluckt jeden Fehler.
//
// Aufruf: node tests/wetter-schalter.test.mjs
// =====================================================================
import { createRequire } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { dirname, resolve } from 'node:path';
import { readFileSync } from 'node:fs';

const __dir = dirname(fileURLToPath(import.meta.url));
const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(__dir, '..');
const JS = pathToFileURL(resolve(ROOT, 'public', 'js')).href;

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}`); }
  else { fail++; console.log(`  ✗ ${name}${info ? ` — ${info}` : ''}`); }
};
const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><div id="app"><main id="view"></main></div><div id="modal-root"></div><div id="toast-stack"></div></body></html>',
  { url: 'http://127.0.0.1/', pretendToBeVisual: true });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'localStorage', 'sessionStorage', 'getComputedStyle', 'MutationObserver', 'URLSearchParams']) {
  try { global[k] = dom.window[k]; } catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch { /* */ }
dom.window.scrollTo = () => {};
global.scrollTo = () => {};
dom.window.Element.prototype.scrollIntoView = () => {};
const tick = (ms = 0) => new Promise(r => setTimeout(r, ms));
const until = async (fn, n = 200) => { for (let i = 0; i < n && !fn(); i++) await tick(10); return fn(); };

const SETTINGS = { language: 'de', ui_level: 'expert', country: 'DE', latitude: 51.3397, longitude: 12.3731, location_name: 'Musterstadt', weather_auto_fill: true };
const calls = [];
const json = (data, status = 200) => new Response(JSON.stringify({ success: status < 400, data }), { status, headers: { 'Content-Type': 'application/json' } });
// Fehler in der Form von Response::error()
const apiError = (status, error, code) => new Response(JSON.stringify({ success: false, error, code }), { status, headers: { 'Content-Type': 'application/json' } });
let geocodeAnswer = () => json([]);
global.fetch = async (url, opts = {}) => {
  const u = String(url);
  const m = u.match(/locales\/([a-z]+)\.json/);
  if (m) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
  const method = (opts.method || 'GET').toUpperCase();
  calls.push(`${method} ${u.replace(/^.*\/api\//, '/api/')}`);
  // die Antworten des Servers mit ET_WEATHER=off
  if (/\/api\/temperatures\/sync-open-meteo/.test(u)) return json({ skipped: true, reason: 'weather_off' });
  if (/\/api\/geocode/.test(u)) return geocodeAnswer();
  if (/\/api\/temperatures$/.test(u)) return json({});
  if (/\/api\/settings$/.test(u)) return json(SETTINGS);
  if (/\/api\/countries$/.test(u)) return json([]);
  if (/\/api\/session$/.test(u)) return json({ mode: 'off', authenticated: true, role: 'admin' });
  return json([]);
};

const { initI18n, setLocale, loadLocale, t: tr } = await import(`${JS}/lib/i18n.js`).then(m => ({ ...m }));
if (initI18n) await initI18n('de'); else if (setLocale) await setLocale('de'); else if (loadLocale) await loadLocale('de');
const Temps = await import(`${JS}/views/temperatures.js`);
const view = document.getElementById('view');
const stack = document.getElementById('toast-stack');
const de = JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', 'de.json'), 'utf8'));

console.log('Open-Meteo synchronisieren, gesperrt');
await Temps.render(view, [], {});
await until(() => view.querySelector('#btn-sync'));
view.querySelector('#btn-sync').click();
await until(() => stack.querySelector('.toast'));
await tick(30);
const toasts = [...stack.querySelectorAll('.toast')];
t('der Abgleich wurde gefragt', calls.includes('POST /api/temperatures/sync-open-meteo'), calls.join(', '));
t('ein Hinweis, neutral (info)', toasts.length === 1 && toasts[0].classList.contains('toast--info'), toasts.map(e => e.className).join(' | '));
t('kein Fehler, keine Erfolgsmeldung „0 Tage“', !stack.querySelector('.toast--error') && !stack.querySelector('.toast--success'));
t('der Text aus dem Katalog nennt ET_WEATHER=off', toasts[0]?.querySelector('.toast__msg')?.textContent === de.temperatures.weatherOff
  && /ET_WEATHER=off/.test(de.temperatures.weatherOff), toasts[0]?.textContent);
t('die Meldung ist als Status angesagt, nicht als Alarm', toasts[0]?.getAttribute('role') === 'status');

// eine Suche, bis die Antwort in der Liste steht
const search = async () => {
  const before = calls.filter(c => c.startsWith('GET /api/geocode')).length;
  view.querySelector('#geo-q').value = 'Musterstadt';
  view.querySelector('#geo-go').click();
  await until(() => calls.filter(c => c.startsWith('GET /api/geocode')).length > before
    && !/Lädt|Laden/.test(view.querySelector('#geo-results')?.textContent || ''));
  await tick(20);
  return view.querySelector('#geo-results');
};
const offText = de.errors.weather.off;

console.log('Ortssuche, gesperrt (403 errors.weather.off)');
stack.innerHTML = '';
geocodeAnswer = () => apiError(403, offText, 'errors.weather.off');
let geo = await search();
t('der Hinweis aus dem Katalog, grau', geo?.textContent.trim() === offText && !!geo?.querySelector('li.muted'), geo?.innerHTML);
t('der Hinweis nennt ET_WEATHER=off', /ET_WEATHER=off/.test(offText), offText);
t('nichts Rotes in der Liste', !geo?.querySelector('.ton-fehler'));
t('kein Toast', !stack.querySelector('.toast'));

console.log('Ortssuche, anderer Fehler mit demselben Text (entschieden am Code)');
geocodeAnswer = () => apiError(502, offText, 'errors.temperature.geocodeFailed');
geo = await search();
t('rot, weil der Code ein Fehler ist', !!geo?.querySelector('li.ton-fehler') && !geo?.querySelector('li.muted'), geo?.innerHTML);

console.log('Ortssuche, nicht erreichbar');
geocodeAnswer = () => apiError(502, de.errors.temperature.geocodeFailed, 'errors.temperature.geocodeFailed');
geo = await search();
t('rot wie bisher', geo?.textContent.trim() === de.errors.temperature.geocodeFailed && !!geo?.querySelector('li.ton-fehler'), geo?.innerHTML);

console.log('Ortssuche, nichts gefunden');
geocodeAnswer = () => json([]);
geo = await search();
t('„Kein Ort gefunden.“, grau wie bisher', geo?.textContent.trim() === de.temperatures.geoNone && !!geo?.querySelector('li.muted'), geo?.innerHTML);

console.log('Auto-Abgleich in app.js');
const app = readFileSync(resolve(ROOT, 'public', 'js', 'app.js'), 'utf8');
const start = app.indexOf('api.syncOpenMeteo({ auto: 1 })');
const block = start < 0 ? '' : app.slice(start, app.indexOf('.catch(() => {});', start) + '.catch(() => {});'.length);
t('der Aufruf ist da', start > 0);
t('übersprungen meldet nichts (nur ohne skipped das Ereignis)', /r && !r\.skipped && Number\(r\.imported\) > 0/.test(block), block);
t('kein Toast im Auto-Abgleich, Fehler geschluckt', block.endsWith('.catch(() => {});') && !/toast/i.test(block));

console.log(`\n${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
