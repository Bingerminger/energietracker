// =====================================================================
// v3.14.0 (Paket C4a) — Rückzug nach „zu vielen Anfragen“ (HTTP 429) auf der Seite Wetterdaten, ohne Server
// (Antworten erfunden, Form wie die API, siehe WeatherRetryTest und WeatherSyncStatusEndpointTest):
//   - wartet der Abgleich, zeigt der Knopf „Nächster Versuch um …“ und ein Hinweis steht unter dem Kopf;
//   - die Uhrzeit in der Zeitzone der Installation (Einstellung `timezone`), nicht des Browsers; am anderen Tag mit Datum;
//   - ein Klick vor `retry_at` bekommt `skipped`/`rate_limited`: ein Hinweis (gelb), kein Fehler (W2-1);
//   - ein 429 im Abgleich selbst: keine roten Meldungen für Archiv und Klimanormal, entschieden am Code, nie am Text;
//   - die Zeile „Wetter“ unter Verbindungen zeigt nach 429 denselben nächsten Versuch wie der Knopf (W2-18).
//
// Aufruf: node tests/wetterabruf.test.mjs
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

// Installation in Tokio: Die Uhrzeit auf der Seite folgt ihr, nicht der Zeitzone, in der dieser Test läuft
const TZ = 'Asia/Tokyo';
const SETTINGS = { language: 'de', ui_level: 'expert', country: 'DE', timezone: TZ, latitude: 51.3397, longitude: 12.3731, location_name: 'Musterstadt', weather_auto_fill: true };
const RETRY = '2099-01-02T03:04:00+09:00';   // fest, also nicht heute: mit Datum
const calls = [];
const json = (data, status = 200) => new Response(JSON.stringify({ success: status < 400, data }), { status, headers: { 'Content-Type': 'application/json' } });
let status = () => ({ last_sync_at: null, last_sync_date: null, rate_limited: true, retry_at: RETRY });
let syncAnswer = () => ({ skipped: true, reason: 'rate_limited', retry_at: RETRY, rate_limited: true });
global.fetch = async (url, opts = {}) => {
  const u = String(url);
  const m = u.match(/locales\/([a-z]+)\.json/);
  if (m) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
  const method = (opts.method || 'GET').toUpperCase();
  calls.push(`${method} ${u.replace(/^.*\/api\//, '/api/')}`);
  if (/\/api\/temperatures\/sync-status/.test(u)) return json(status());
  if (/\/api\/temperatures\/sync-open-meteo/.test(u)) return json(syncAnswer());
  if (/\/api\/temperatures$/.test(u)) return json({});
  if (/\/api\/settings$/.test(u)) return json(SETTINGS);
  if (/\/api\/countries$/.test(u)) return json([]);
  if (/\/api\/session$/.test(u)) return json({ mode: 'off', authenticated: true, role: 'admin' });
  return json([]);
};

const { initI18n, setLocale, loadLocale } = await import(`${JS}/lib/i18n.js`).then(m => ({ ...m }));
if (initI18n) await initI18n('de'); else if (setLocale) await setLocale('de'); else if (loadLocale) await loadLocale('de');
const Temps = await import(`${JS}/views/temperatures.js`);
const Retry = await import(`${JS}/lib/weather-retry.js`);
const Conn = await import(`${JS}/views/connections.js`);
const levels = await import(`${JS}/lib/levels.js`);
levels.applyLevel('expert');
const view = document.getElementById('view');
const stack = document.getElementById('toast-stack');
const de = JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', 'de.json'), 'utf8'));
const fill = (s, vars) => s.replace(/\{(\w+)\}/g, (_, k) => vars[k]);
const labelTokyo = fill(de.temperatures.retryAtDay, { date: '02.01.2099', time: '03:04' });

console.log('Uhrzeit in der Zeitzone der Installation');
t('Tokio: am 02.01.2099 um 03:04', Retry.retryLabel(RETRY, TZ) === labelTokyo, Retry.retryLabel(RETRY, TZ));
t('Berlin: derselbe Zeitpunkt am 01.01.2099 um 19:04', Retry.retryLabel(RETRY, 'Europe/Berlin') === fill(de.temperatures.retryAtDay, { date: '01.01.2099', time: '19:04' }),
  Retry.retryLabel(RETRY, 'Europe/Berlin'));
const soon = new Date(Date.now() + 120000);
const sameUtcDay = soon.toISOString().slice(0, 10) === new Date().toISOString().slice(0, 10);
const soonLabel = Retry.retryLabel(soon.toISOString(), 'UTC');
t('heute ohne Datum', sameUtcDay ? soonLabel === fill(de.temperatures.retryAt, { time: soon.toISOString().slice(11, 16) }) : soonLabel.includes(soon.toISOString().slice(11, 16)), soonLabel);
t('unbekannte Zeitzone: kein Abbruch', Retry.retryLabel(RETRY, 'Mars/Olympus').startsWith(de.temperatures.retryAtDay.split('{')[0]));
t('ohne Zeit: leer', Retry.retryLabel('', TZ) === '' && Retry.retryLabel('morgen', TZ) === '');
t('nur nach 429 wartet etwas', Retry.waitingLabel({ rate_limited: true, retry_at: RETRY }, TZ) === labelTokyo
  && Retry.waitingLabel({ rate_limited: false, retry_at: RETRY }, TZ) === '' && Retry.waitingLabel(null, TZ) === ''
  && Retry.waitingLabel('kaputt', TZ) === '' && Retry.waitingLabel({ rate_limited: true, retry_at: { x: 1 } }, TZ) === '');

console.log('Seite, während der Abgleich nach 429 wartet');
await Temps.render(view, [], {});
await until(() => view.querySelector('#btn-sync'));
const btn = view.querySelector('#btn-sync');
t('der Stand wurde gefragt', calls.includes('GET /api/temperatures/sync-status'), calls.join(', '));
t('der Knopf zeigt den nächsten Versuch', btn.textContent.trim() === labelTokyo, btn.textContent);
const hint = view.querySelector('[data-role="weather-retry"]');
t('Hinweis unter dem Kopf, aus dem Katalog', hint?.textContent.trim() === fill(de.temperatures.rateLimited, { next: labelTokyo }), hint?.textContent);
t('Hinweis als Achtung, nicht als Fehler', hint?.classList.contains('infobox--achtung') && !hint?.classList.contains('infobox--fehler'));

console.log('Klick vor retry_at (W2-1: keine Anfrage, der Server antwortet skipped)');
btn.click();
await until(() => stack.querySelector('.toast'));
await tick(30);
let toasts = [...stack.querySelectorAll('.toast')];
t('der Abgleich wurde gefragt (der Server entscheidet)', calls.includes('POST /api/temperatures/sync-open-meteo'));
t('ein Hinweis, gelb (warning)', toasts.length === 1 && toasts[0].classList.contains('toast--warning'), toasts.map(e => e.className).join(' | '));
t('mit der Zeit des nächsten Versuchs', toasts[0]?.querySelector('.toast__msg')?.textContent === fill(de.temperatures.rateLimited, { next: labelTokyo }), toasts[0]?.textContent);
t('kein Fehler, keine Erfolgsmeldung', !stack.querySelector('.toast--error') && !stack.querySelector('.toast--success'));
await until(() => view.querySelector('#btn-sync'));
t('danach steht der nächste Versuch weiter am Knopf', view.querySelector('#btn-sync')?.textContent.trim() === labelTokyo);

console.log('429 im Abgleich selbst');
stack.innerHTML = '';
const limitedRun = (code) => ({
  imported: 21, archive_rows: 0, forecast_rows: 21, rate_limited: true, retry_at: RETRY,
  archive_error: de.errors.weather.rate_limited, archive_error_code: code, forecast_error: null, forecast_error_code: null,
  climate_normal: { status: 'failed', error: de.errors.weather.rate_limited, error_code: code },
});
syncAnswer = () => limitedRun('rate_limited');
view.querySelector('#btn-sync').click();
await until(() => stack.querySelector('.toast--warning'));
await tick(30);
toasts = [...stack.querySelectorAll('.toast')];
t('der Hinweis mit der Zeit', !!stack.querySelector('.toast--warning'), toasts.map(e => e.className).join(' | '));
t('keine roten Meldungen für Archiv und Klimanormal', !stack.querySelector('.toast--error'), toasts.map(e => e.textContent).join(' | '));
t('die Vorhersage kam durch: Erfolgsmeldung', !!stack.querySelector('.toast--success'));

console.log('Derselbe Text mit anderem Code bleibt rot (entschieden am Code)');
stack.innerHTML = '';
syncAnswer = () => ({ ...limitedRun('network'), rate_limited: false, retry_at: null });
await until(() => view.querySelector('#btn-sync'));
view.querySelector('#btn-sync').click();
await until(() => stack.querySelector('.toast--error'));
await tick(30);
t('rot', stack.querySelectorAll('.toast--error').length === 2 && !stack.querySelector('.toast--warning'),
  [...stack.querySelectorAll('.toast')].map(e => e.className).join(' | '));

console.log('Ohne Wartezeit');
stack.innerHTML = '';
status = () => ({ last_sync_at: null, last_sync_date: null, rate_limited: false, retry_at: '2099-01-02T03:04:00+09:00' });
await Temps.render(view, [], {});
await until(() => view.querySelector('#btn-sync'));
t('nach einem anderen Fehler: der Knopf wie immer', view.querySelector('#btn-sync').textContent.trim() === de.temperatures.sync);
t('kein Hinweis', !view.querySelector('[data-role="weather-retry"]'));
status = () => { throw new Error('nicht erreichbar'); };
await Temps.render(view, [], {});
await until(() => view.querySelector('#btn-sync'));
t('Stand nicht lesbar (Demo): die Seite kommt trotzdem', view.querySelector('#btn-sync').textContent.trim() === de.temperatures.sync);

console.log('Zeile „Wetter“ unter Verbindungen (W2-18)');
const rowMeta = async () => {
  view.innerHTML = '';
  await Conn.render(view, [], {});
  await until(() => view.querySelector('#v-wetter'));
  return view.querySelector('#v-wetter .zeile__meta')?.textContent.trim();
};
const metaOn = fill(de.connections.row.weather.metaOn, { location: 'Musterstadt' });
status = () => ({ last_sync_at: null, last_sync_date: null, rate_limited: true, retry_at: RETRY });
calls.length = 0;
let meta = await rowMeta();
t('die Liste fragt den Stand des Abgleichs', calls.includes('GET /api/temperatures/sync-status'), calls.join(', '));
t('nach 429: der nächste Versuch, derselbe Text wie am Knopf der Seite', meta === labelTokyo, meta);
status = () => ({ last_sync_at: null, last_sync_date: null, rate_limited: false, retry_at: RETRY });
meta = await rowMeta();
t('nach einem anderen Fehler: der Ort wie bisher', meta === metaOn, meta);
status = () => ({ last_sync_at: null, last_sync_date: null, rate_limited: false, retry_at: null });
meta = await rowMeta();
t('ohne Wartezeit: der Ort wie bisher', meta === metaOn, meta);
status = () => { throw new Error('nicht erreichbar'); };
meta = await rowMeta();
t('Stand nicht lesbar (Demo): die Liste kommt, der Ort wie bisher', meta === metaOn, meta);

console.log(`\n${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
