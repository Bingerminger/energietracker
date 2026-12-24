// =====================================================================
// v3.12.0 (M3) — Haushalt und Einstellungen ohne Server (Antworten erfunden, Form wie die API):
// Register und Suche mit Tastatur, „Weitere zeigen“ ohne Stufenwechsel, Sprung ans Feld auch über der
// Stufe, beide Jahrestabellen auf einer Seite, Zähler an einem Ort mit Filter und Baum, Messkonzept als
// zweite Box, Sicherheits-Check einmal, Rollen.
//
// Aufruf: node tests/haushalt-einstellungen.test.mjs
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
  if (ok) { pass++; return; }
  fail++;
  console.log(`  ✗ ${name}${info ? ` — ${info}` : ''}`);
};
const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><div id="app"><main id="view"></main></div><div id="modal-root"></div><div id="toast-root"></div><div id="toast-stack"></div></body></html>',
  { url: 'http://127.0.0.1/', pretendToBeVisual: true });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'KeyboardEvent', 'localStorage', 'sessionStorage', 'getComputedStyle', 'MutationObserver', 'URLSearchParams']) {
  try { global[k] = dom.window[k]; } catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch { /* */ }
dom.window.scrollTo = () => {};
global.scrollTo = () => {};
dom.window.Element.prototype.scrollIntoView = () => {};
dom.window.matchMedia = dom.window.matchMedia || (() => ({ matches: false, addEventListener() {}, removeEventListener() {} }));
const tick = (ms = 0) => new Promise(r => setTimeout(r, ms));

const UTIL = (key, label) => ({ key, label, color: '#336699', unit: 'kWh', consumption_unit: 'kWh', reading_kind: 'cumulative', meter_roles: ['main'] });
const STATE = {
  settings: {
    language: 'de', country: 'DE', currency: 'EUR', timezone: 'Europe/Berlin', ui_level: 'beginner', active_utilities: ['gas', 'strom'],
    contract_remind_days_1: 90, contract_remind_days_2: 30, contract_remind_days_3: 1, reminder_warn_days_before: 14, wohnflaeche_m2: 120,
    co2_strom_years: { 2023: 380 }, co2_price_eur_t_years: { 2026: 55 }, gas_conversion_factors: [{ from: null, zustandszahl: null, brennwert: null, kwh_per_m3: 10.5 }], attachments_max_mb: 20,
  },
  utilities: [UTIL('gas', 'Gas'), UTIL('strom', 'Strom')],
  meters: {
    gas: [{ id: 'm1', name: 'Hauptzähler Gas', active: true, devices: [{ id: 'd1', serial: 'X1', installed_on: '2020-01-01' }] },
      { id: 'm2', name: 'Werkstatt', active: true, parent_meter_id: 'm1', devices: [] }],
    strom: [{ id: 'm3', name: 'Hauptzähler Strom', active: true, devices: [] }],
  },
  session: { mode: 'off', authenticated: true, role: 'admin' },
  defaults: [],
  writes: [],
  inboxCloud: { enabled: false, ready: false, provider: 'openai', preset: 'custom', model: '', timeout_s: 60,
    presets: [{ id: 'custom', provider: 'openai', label: '', has_key: false }],
    providers: [{ id: 'openai', label: 'OpenAI-kompatibel', sends: 'text', destination: 'api.example.com' }] },
  haNotify: { enabled: false, target: 'supervisor', supervisor_available: true, url: '', service: 'persistent_notification.create',
    events: [], hour: 8, has_webhook: false, has_token: false, last: null },
};
const json = (data, status = 200) => new Response(JSON.stringify({ success: status < 400, data }), { status, headers: { 'Content-Type': 'application/json' } });
global.fetch = async (url, opts = {}) => {
  const u = String(url);
  const m = u.match(/locales\/([a-z]+)\.json/);
  if (m) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
  if (/locales\/languages\.json/.test(u)) return new Response(readFileSync(resolve(ROOT, 'public/locales/languages.json'), 'utf8'), { status: 200 });
  const method = (opts.method || 'GET').toUpperCase();
  if (method !== 'GET') STATE.writes.push(`${method} ${u}`);
  // v3.12.0 — Karten mit verborgenen Bereichen (Lokal | Cloud, Ziel der Benachrichtigung)
  if (/\/api\/inbox\/cloud$/.test(u)) return json(STATE.inboxCloud);
  if (/\/api\/homeassistant\/notify$/.test(u)) return json(STATE.haNotify);
  const mm = u.match(/\/api\/utility\/([a-z_]+)\/meters$/);
  if (mm) return json(STATE.meters[mm[1]] || []);
  if (/meter-groups$/.test(u)) return json([]);
  if (/default-updates/.test(u)) return json(STATE.defaults);
  if (/\/api\/settings$/.test(u)) { if (method === 'PATCH') Object.assign(STATE.settings, JSON.parse(opts.body || '{}')); return json(STATE.settings); }
  if (/\/api\/utilities$/.test(u)) return json(STATE.utilities);
  if (/\/api\/countries/.test(u)) return json([{ code: 'DE', currency: 'EUR', timezone: 'Europe/Berlin' }]);
  if (/\/api\/session$/.test(u)) return json(STATE.session);
  if (/\/api\/diagnostics/.test(u)) return json({ php_version: '8.4', app_version: '3.12.0', security: { notices: [] } });
  if (/\/api\/(users|people)$/.test(u)) return json([]);
  if (/\/api\/snapshots/.test(u)) return json([]);
  return json([]);
};

const levels = await import(`${JS}/lib/levels.js`);
const i18n = await import(`${JS}/lib/i18n.js`);
await i18n.initI18n('de');
const Settings = await import(`${JS}/views/settings.js`);
const Household = await import(`${JS}/views/household.js`);
const nm = await import(`${JS}/lib/nav-model.js`);
const view = document.getElementById('view');
console.error = () => {};
const beWho = (role, level) => { STATE.session = { mode: role === 'admin' ? 'off' : 'password', authenticated: true, role, ...(role === 'admin' ? {} : { user: { id: 'u1', name: 'Mia', role, source: 'password', prefs: {} } }) }; levels.setSession(STATE.session); levels.applyLevel(level); };
const page = async (name, query = '') => { view.innerHTML = ''; await Settings.render(view, name ? [name] : [], { query: new URLSearchParams(query) }); await tick(5); };
const house = async (name, query = '') => { view.innerHTML = ''; await Household.render(view, name ? [name] : [], { query: new URLSearchParams(query) }); await tick(5); };
const $ = (s) => view.querySelector(s);
const $$ = (s) => [...view.querySelectorAll(s)];
const type = (q) => { const i = $('#such-feld'); i.value = q; i.dispatchEvent(new dom.window.Event('input', { bubbles: true })); };
const key = (el, k) => el.dispatchEvent(new dom.window.KeyboardEvent('keydown', { key: k, bubbles: true, cancelable: true }));

// ── Register ──
beWho('admin', 'beginner');
await page('');
t('Register: Suche, Für dich, Für alle, Steht woanders', !!$('#such-feld') && !!$('[data-role="for-you"]') && !!$('[data-role="for-all"]') && !!$('[data-role="elsewhere"]'));
t('Überschrift Einstellungen, nicht der Name des Reiters', $('h1').textContent === i18n.t('nav.settings'));
const topics = () => $$('[data-role="topics"] a').map(a => a.getAttribute('href')).join();
t('Einsteiger: Themen seiner Stufe', topics() === '#/settings/region,#/settings/display,#/settings/data', topics());
$('#themen-zeigen').click();
t('„Weitere Themen zeigen“ öffnet alle, Stufe bleibt', topics().includes('#/settings/calculation') && topics().includes('#/settings/access') && !$('#themen-zeigen') && levels.currentLevel() === 'beginner', topics());
t('Für dich: Stufe, Einrichtung, Sprache, Darstellung', !!$('#level-select-settings') && !!$('#btn-setup-wizard') && !!$('#lang-select') && !!$('#theme-select'));
// v3.15.0 (#104, E75 F3) — „Technik und Anbindungen zeigen“ in der Karte der Stufe, vorbelegt nach der Vorgabe (Einsteiger: aus)
t('Für dich: Haken „Technik und Anbindungen zeigen“ in der Karte der Stufe, als Einsteiger ohne Wahl aus',
  !!$('[data-field="ui_level"] #tech-toggle-settings') && $('#tech-toggle-settings').checked === false
  && $('#tech-toggle-settings').closest('label')?.textContent.trim() === i18n.t('tech.switch'));
levels.applyTech(true);
await page('');
t('Einsteiger mit Technik: Themen Zugang und System, Rechnen nicht', topics() === '#/settings/region,#/settings/display,#/settings/data,#/settings/access,#/settings/system', topics());
levels.applyTech(null);
await page('');
t('Mein Konto fehlt ohne Anmeldung', !$('[data-field="my_account"]'));
t('Steht woanders führt zu Haushalt und Verbindungen', !!$('[data-role="elsewhere"] a[href="#/household"]') && !!$('[data-role="elsewhere"] a[href="#/connections"]'));
t('Keine korrigierten Standardwerte: keine Zeile', !$('a[href="#/settings/calculation?field=default_updates"]'));
STATE.defaults = [{ key: 'co2_strom', current: 400, recommended: 380 }];
await page('');
t('Korrigierte Standardwerte: Zeile auch für Einsteiger', !!$('a[href="#/settings/calculation?field=default_updates"]'));
await page('calculation');
t('… und die Karte unter Rechnen', !!$('#default-updates') && !!$('#btn-take-defaults'));
STATE.defaults = [];

// ── Darstellung, ein Weg mit dem Knopf oben ──
await page('');
const theme = $('#theme-select');
theme.value = 'dark';
theme.dispatchEvent(new dom.window.Event('change', { bubbles: true }));
t('Darstellung wirkt sofort', document.documentElement.getAttribute('data-theme') === 'dark' && localStorage.getItem('et-theme') === 'dark');
theme.value = 'system';
theme.dispatchEvent(new dom.window.Event('change', { bubbles: true }));
t('Wie das System: nichts gemerkt', localStorage.getItem('et-theme') === null);

// ── Suche ──
await page('');
type('Wohnfläche');
t('Tippen zeigt Treffer', !!$('[data-search-key="wohnflaeche_m2"] a[href="#/household/building?field=wohnflaeche_m2"]'));
t('Treffer nennt den Ort', /Haushalt/.test($('[data-search-key="wohnflaeche_m2"]').textContent));
t('Zahl für den Vorleser', /\d+ Treffer/.test($('#such-status').textContent), $('#such-status').textContent);
key($('#such-feld'), 'ArrowDown');
t('Pfeil runter: erster Treffer', document.activeElement === $('[data-search-key] a'));
key(document.activeElement, 'ArrowUp');
t('Pfeil hoch: zurück ins Feld', document.activeElement === $('#such-feld'));
type('Sprache');
const links = $$('#such-treffer a.zeile');
links[0].focus();
key(links[0], 'ArrowDown');
t('Pfeil läuft durch die Treffer', links.length > 1 && document.activeElement === links[1]);
key(document.activeElement, 'Escape');
t('Escape leert und führt zurück ins Feld', $('#such-feld').value === '' && $('#such-treffer').hidden && document.activeElement === $('#such-feld'));
let clicked = '';
type('Wohnfläche');
$('#such-treffer a.zeile').addEventListener('click', (e) => { clicked = e.currentTarget.getAttribute('href'); e.preventDefault(); });
key($('#such-feld'), 'Enter');
t('Eingabe öffnet den ersten Treffer', clicked === '#/household/building?field=wohnflaeche_m2', clicked);
type('Vertragsfrist');
t('Über der Stufe: nicht in der ersten Liste', !$('[data-search-key="contract_remind_days_1"]') && !!$('#such-mehr'));
$('#such-mehr').click();
t('„Weitere zeigen“ zeigt ihn, Stufe bleibt', !!$('[data-search-key="contract_remind_days_1"]') && !$('#such-mehr') && levels.currentLevel() === 'beginner');
type('Vertragsfrist');
t('Neues Tippen setzt zurück', !!$('#such-mehr'));
type('xyzzy');
t('Kein Treffer: Satz statt Liste', /Nichts gefunden/.test($('.such__leer')?.textContent || ''));
beWho('member', 'expert');
await page('');
type('Hostnamen');
t('Mitglied: Verwalter-Feld nicht in den Treffern', !$('[data-search-key="allowed_hosts"]'));
t('Mitglied: Mein Konto da', !!$('[data-field="my_account"]'));
type('Passwort');
t('Mitglied: Passwort ändern gefunden', !!$('[data-search-key="my_account"]'));
beWho('admin', 'expert');
await page('');
type('Hostnamen');
t('Verwalter: Hostnamen gefunden', !!$('[data-search-key="allowed_hosts"]'));
t('Experte: kein „Weitere zeigen“', !$('#such-mehr'));

// ── Weitere zeigen auf einer Seite ──
beWho('admin', 'beginner');
await page('display');
const hiddenCards = () => $$('.settings-card[data-min-level]').length;
t('Einsteiger: Erinnerungen tragen die Stufe', hiddenCards() >= 2 && !!$('#weitere-zeigen'));
$('#weitere-zeigen').click();
t('„Weitere zeigen“ öffnet sie, Stufe bleibt', hiddenCards() === 0 && !$('#weitere-zeigen') && levels.currentLevel() === 'beginner');
t('… und der Fokus steht in der ersten', !!document.activeElement?.closest?.('.settings-card'));
beWho('admin', 'expert');
await page('display');
t('Experte: kein Knopf', !$('#weitere-zeigen'));

// ── Sprung ans Feld ──
beWho('admin', 'beginner');
await page('display', 'field=contract_remind_days_1');
const f1 = $('[data-key="contract_remind_days_1"]');
t('Sprung über der Stufe: Karte offen', !f1.closest('[data-min-level]'));
t('… die andere bleibt verborgen', !!$('[data-key="dashboard_months"]').closest('[data-min-level]'));
t('… Fokus und Marke am Feld', document.activeElement === f1 && f1.closest('.settings-field').hasAttribute('data-target'));
t('… Stufe bleibt', levels.currentLevel() === 'beginner');
beWho('admin', 'expert');
await page('calculation', 'field=co2_strom_years');
const box = $('[data-year-key="co2_strom_years"]');
t('Feld ohne Gestalt: Ziel ist die Tabelle', box.hasAttribute('data-target') && document.activeElement === box);
// v3.15.0 (Feinschliff F3) — der Bereich ist der eine Aufklapper (lib/blocks.js), offen nach dem Sprung
t('… im aufgeklappten Bereich', !!box.closest('.fold')?.classList.contains('fold--open') && !box.closest('.fold__body')?.hidden);
await page('calculation', 'field=../x');
t('Unsinn in der Adresse: kein Sprung', !$('[data-target]'));

// Feld in einem verborgenen Bereich (Lokal | Cloud): Ziel ist die Karte
{
  const { jumpToField } = await import(`${JS}/lib/field-jump.js`);
  view.innerHTML = '<div class="card" id="k"><h2>Karte</h2><div hidden><input data-field="inbox_cloud_model"></div></div>';
  jumpToField(view, new URLSearchParams('field=inbox_cloud_model'));
  await tick(5);
  t('Verborgener Bereich: Fokus auf der Karte, nicht im Nichts', document.activeElement === $('#k') && $('#k').hasAttribute('data-target'));
  // Die Adresse trägt einen Feldnamen, keinen Selektor: Sonst sprünge sie auf ein beliebiges Element
  view.innerHTML = '<div class="card" id="k"><h2>Karte</h2></div>';
  const fremd = jumpToField(view, new URLSearchParams({ field: 'x"],[id="k' }));
  await tick(5);
  t('Selektor in der Adresse: kein Sprung', fremd === null && !$('#k').hasAttribute('data-target'));
  // v3.12.0 (M3b) — ein Mitglied findet die Vorgabe für alle, das Feld ist gesperrt und kann keinen Fokus halten
  view.innerHTML = '<div class="field settings-field" id="r"><label for="tz">Zeitzone</label><select id="tz" data-field="timezone" disabled><option>Europe/Berlin</option></select></div>';
  jumpToField(view, new URLSearchParams('field=timezone'));
  await tick(5);
  t('Gesperrtes Feld: Fokus auf dem Rahmen, nicht im Nichts', document.activeElement === $('#r') && $('#r').hasAttribute('data-target') && $('#r').getAttribute('tabindex') === '-1', document.activeElement?.id);
}

// v3.12.0 — Feld in einem verborgenen Bereich, der seine Wahl nennt: „Das Feld steht unter **Cloud**.“ und
// „Zeigen“. Der Knopf klappt nur auf (dieselbe Wahl wie ein Klick), gespeichert wird nichts.
{
  const conn = async (pg, sub, query) => {
    view.innerHTML = '';
    await Settings.render(view, [], { connection: { page: pg, sub }, query: new URLSearchParams(query) });
    await tick(5);
  };
  const note = () => $('[data-role="jump-hidden"]');
  const show = () => note()?.querySelector('[data-act="show"]');
  beWho('admin', 'expert');
  STATE.settings.inbox_provider = 'local';
  STATE.writes = [];
  await conn('reading', '', 'field=inbox_cloud_model');
  const card = $('#inbox-reading-card');
  t('Cloud verborgen: Hinweis an der Karte', !!card && !!note() && card.contains(note()) && $('[data-role="rd-cloud"]').hidden);
  t('… nennt den Bereich fett, Satz aus dem Katalog',
    note()?.querySelector('strong')?.textContent === i18n.t('settings.reading.modeCloud')
    && note()?.querySelector('.infobox__text')?.textContent === i18n.t('settings.jump.hiddenUnder', { place: i18n.t('settings.reading.modeCloud') }).replace(/\*\*/g, ''),
    note()?.innerHTML);
  t('… steht bei der Wahl, Fokus auf „Zeigen“', note()?.previousElementSibling === $('[data-role="rd-mode"]')
    && document.activeElement === show() && show()?.textContent === i18n.t('settings.jump.show') && card.hasAttribute('data-target'));
  show().click();
  await tick(5);
  t('„Zeigen“ klappt Cloud auf', !$('[data-role="rd-cloud"]').hidden && $('[data-role="rd-local"]').hidden
    && $('input[name="rd-mode"][value="cloud"]').checked);
  t('… Hinweis weg, Fokus und Marke am Feld', !note() && document.activeElement === $('#ic-model')
    && $('#ic-model').closest('.settings-field').hasAttribute('data-target') && !card.hasAttribute('data-target'), document.activeElement?.id);
  t('… nichts gespeichert', STATE.writes.length === 0, STATE.writes.join());
  // Gegenrichtung: Cloud ist gewählt, das Feld steht unter Lokal
  STATE.settings.inbox_provider = 'openai';
  await conn('reading', '', 'field=ocr_endpoint');
  t('Lokal verborgen: Hinweis nennt Lokal', note()?.querySelector('strong')?.textContent === i18n.t('settings.reading.modeLocal'), note()?.innerHTML);
  STATE.settings.inbox_provider = 'local';
  // Feld im sichtbaren Bereich: kein Hinweis
  await conn('reading', '', 'field=ocr_endpoint');
  t('Sichtbarer Bereich: kein Hinweis, Fokus am Feld', !note() && document.activeElement === $('#rd-endpoint'), document.activeElement?.id);
  // Mitglied: die Wahl ist gesperrt, „Zeigen“ klappt trotzdem auf, gespeichert wird nichts
  beWho('member', 'expert');
  STATE.writes = [];
  await conn('reading', '', 'field=inbox_cloud_model');
  t('Mitglied: Hinweis bei gesperrter Wahl', !!show() && $('input[name="rd-mode"][value="cloud"]').disabled);
  show()?.click();
  await tick(5);
  t('… „Zeigen“ klappt auf, nichts gespeichert', !$('[data-role="rd-cloud"]').hidden && STATE.writes.length === 0, STATE.writes.join());
  // Home Assistant über den Supervisor: die Adresse steht unter „Webhook“
  beWho('admin', 'expert');
  await conn('homeassistant', 'notifications', 'field=ha_notify_url');
  t('Home Assistant: Adresse verborgen, Hinweis nennt Webhook',
    $('[data-role="han-url-field"]')?.hidden && note()?.querySelector('strong')?.textContent === i18n.t('settings.haNotify.target.webhook'), note()?.innerHTML);
  show()?.click();
  await tick(5);
  t('… „Zeigen“ wählt Webhook, Fokus an der Adresse', !$('[data-role="han-url-field"]').hidden
    && $('input[name="han-target"][value="webhook"]').checked && document.activeElement === $('#han-url') && STATE.writes.length === 0, document.activeElement?.id);
}

// ── Rechnen: beide Jahrestabellen ──
await page('calculation');
const ids = $$('[id]').map(e => e.id);
t('Rechnen: keine doppelte id', new Set(ids).size === ids.length, ids.filter((x, i) => ids.indexOf(x) !== i).join(' '));
t('Warnung über allem', !!$('[data-role="calc-warning"]') && !$('details.settings-expert'));
t('Alles aus Experte und CO₂ ist da', ['min_days_period', 'forecast_model', 'recommendation_anomaly_sigma', 'co2_price_scenario_eur_t', 'co2_gas'].every(k => !!$(`[data-key="${k}"]`)));
const addYear = (key, yid, vid, y, v) => {
  $(`#${yid}`).value = y;
  $(`#${vid}`).value = v;
  $(`[data-year-key="${key}"] [data-cy-add]`).click();
  return JSON.parse($(`[data-key="${key}"]`).value)[y] === Number(v);
};
t('CO₂ je Jahr: Eintrag landet in seiner Tabelle', addYear('co2_strom_years', 'cy-year', 'cy-value', '2031', '111'));
t('CO₂-Preis je Jahr: Eintrag landet in seiner Tabelle', addYear('co2_price_eur_t_years', 'cy-price-year', 'cy-price-value', '2032', '222'));
t('… und nicht in der anderen', !('2032' in JSON.parse($('[data-key="co2_strom_years"]').value)));
t('Änderung zeigt die Speicherleiste', $('[data-role="savebar"]').hidden === false);

// ── Daten und Sicherung, System, Zugang ──
await page('data');
t('Daten: Export, Sicherung, Belege mit Speicherleiste', !!$('[data-field="export"]') && !!$('[data-field="backup"]') && !!$('[data-key="attachments_max_mb"]') && !!$('[data-role="savebar"]'));
t('Daten: Verweis-Karte Jahresbericht entfällt', !$('#pdf-card'));
// v3.15.0 (#104, E75 F1) — die Speichergrenze der Belege ist Betrieb: nach „Technik und Anbindungen“, nicht nach der Stufe (bis v3.14 ab Experte)
t('Belege nach „Technik und Anbindungen“ (seit #104), ohne Stufe', !!$('[data-key="attachments_max_mb"]').closest('[data-tech]')
  && !$('[data-key="attachments_max_mb"]').closest('[data-min-level]'));
// … bei ausgeschalteter Technik öffnet „Weitere zeigen“ die Karte, der Schalter bleibt
{
  const lvBefore = levels.currentLevel();
  levels.applyTech(false);
  await page('data');
  const card = () => $('[data-key="attachments_max_mb"]').closest('.settings-card');
  t('Technik aus: „Weitere zeigen“ öffnet die Karte der Belege, Technik bleibt aus', !!$('#weitere-zeigen') && card()?.hasAttribute('data-tech')
    && ($('#weitere-zeigen').click(), !card()?.hasAttribute('data-tech')) && levels.techShown() === false);
  levels.applyTech(null);
  levels.applyLevel(lvBefore);
}
// v3.15.0 (#104, W2-92) — „Posteingang ausblenden“ unter Anzeige und Erinnerungen, nur Verwalter
await page('display');
t('Anzeige: Schalter „Posteingang ausblenden“', !!$('[data-key="inbox_hidden"][data-type="bool"]'));
await page('data');
await page('system');
t('System: Über, Unterstützen, Diagnose', !!$('[data-field="about"]') && !!$('[data-field="support"]') && !!$('[data-field="diagnostics"]'));
t('System: kein zweiter Sicherheits-Check', !$('#security-check'));
await page('access');
t('Zugang: Sicherheits-Check, Anmeldung, Hostnamen, Personen', !!$('#security-check') && !!$('[data-field="security"]') && !!$('[data-key="allowed_hosts"]') && !!$('[data-field="users"]'));
t('Zugang: Weg zu den Schlüsseln', !!$('#keys-moved a[href="#/connections/keys"]'));
// v3.15.0 (Feinschliff fs3, A5-14) — lange Hinweise: der erste Satz sichtbar (Befund fett), der ganze Text im ⓘ
{
  const acc = await import(`${JS}/views/settings-access.js`);
  const sd = await import(`${JS}/views/settings-data.js`);
  const frag = (html) => { const d = document.createElement('div'); d.innerHTML = html; return d; };
  const sc = frag(acc.renderSecurityCheck({ security: { notices: [{ code: 'open_without_hosts', host: 'nas.local' }] } }, true));
  const item = sc.querySelector('[data-role="open-no-hosts"]');
  t('A5-14: Sicherheits-Check ohne Hostliste: ein Satz fett, Erklärung und Abhilfe im ⓘ, Knopf bleibt',
    item?.querySelector('strong')?.textContent === i18n.t('settings.securityCheck.openNoHostsShort')
    && item.querySelector('.info-btn')?.getAttribute('data-info-text') === i18n.t('settings.securityCheck.openNoHosts')
    && !!item.querySelector('[data-adopt-host="nas.local"]') && !/DNS-Rebinding/.test(item.textContent), item?.textContent);
  // A5-20 — Format der Dateien: breitere Feldspalte, kurze Option; die Doku nennt die Option so (DE, EN)
  const ec = frag(sd.renderExportCard({ language: 'de' }, []));
  const opt = ec.querySelector('#csv-format option[value="local"]')?.textContent || '';
  const docs = (rel) => readFileSync(resolve(ROOT, rel), 'utf8');
  t('A5-20: Format der Dateien mit kurzer Option in breiter Spalte, die Doku nennt sie so', /^Tabelle \(.+, empfohlen\)$/.test(opt) && opt.length <= 30
    && !!ec.querySelector('.settings-field--weit #csv-format')
    && ['docs/betrieb/fehlersuche.md', 'docs/referenz/ansichten.md', 'docs/referenz/api.md'].every(f => docs(f).includes('„Tabelle (…, empfohlen)“'))
    && ['docs/en/betrieb/fehlersuche.md', 'docs/en/referenz/ansichten.md', 'docs/en/referenz/api.md'].every(f => /"Spreadsheet\s+\(…, recommended\)"|“Spreadsheet \(…, recommended\)”/.test(docs(f))), opt);
  const bc = frag(sd.renderBackupCard([], null, true));
  const hint = bc.querySelector('[data-role="snapshots-hint"]');
  // (U+2060 hält das ⓘ am letzten Wort)
  t('A5-14: gespeicherte Sicherungen: erster Satz, Aufräumen und Aufbewahren im ⓘ', hint?.textContent.replace('\u2060', '').trim() === i18n.t('settings.backup.snapshotsLead')
    && /\u2060<button type="button" class="info-btn"/.test(hint.innerHTML)
    && /30 Tagen/.test(hint.querySelector('.info-btn')?.getAttribute('data-info-text') || ''), hint?.textContent);
}
beWho('member', 'expert');
await page('access');
t('Mitglied: Sicherheits-Check bleibt, keine Verwalter-Karten', !!$('#security-check') && !$('[data-field="security"]') && !$('[data-key="allowed_hosts"]'));
await page('region');
t('Region: alle Felder auch für Mitglieder (offene Entscheidung, Stand wie bisher)', !!$('#lang-default-select') && !!$('#country-select') && !!$('#currency-select') && !!$('#tz-select'));
beWho('admin', 'expert');
await page('region');
t('Region: Sprungmarken', ['language', 'country', 'currency', 'timezone'].every(k => !!$(`[data-field="${k}"]`)));
t('Region: Für dich und Für alle getrennt', !!$('[data-role="lang-for-you"]') && !!$('[data-role="lang-for-all"]') && !!$('[data-role="lang-effective"]'));
t('Region: keine Speicherleiste, Änderungen wirken sofort', !$('[data-role="savebar"]'));

// ── v3.13.0 (Paket K1) — Diagnose unter der Mindestversion von PHP; Texte der Fundstellen beim Backup-Import ──
{
  const sys = await import(`${JS}/views/settings-system.js`);
  const diag = (extra) => sys.renderDiagnostics({ app_version: '3.13.0', schema_version: '1.8.0', now: '2026-01-15T10:00:00+01:00', utilities: {}, temperatures: { rows: 0 }, ...extra });
  const old = diag({ php_version: '8.3.27', php_minimum: '8.4', php_supported: false });
  t('Diagnose: Hinweis unter PHP 8.4', old.includes('data-role="php-outdated"')
    && /PHP 8\.3\.27 wird ab v3\.13 nicht mehr getestet\. Bitte aktualisiere auf PHP 8\.4 oder neuer\./.test(old), old.slice(0, 500));
  t('Diagnose: kein Hinweis ab PHP 8.4', !diag({ php_version: '8.4.12', php_minimum: '8.4', php_supported: true }).includes('php-outdated'));
  t('Diagnose: kein Hinweis ohne Angabe des Servers (älterer Server)', !diag({ php_version: '8.3.1' }).includes('php-outdated'));

  const bp = await import(`${JS}/lib/backup-problems.js`);
  // je Art, die der Server meldet (Liste: BackupProblemCatalogTest), ein Fund wie aus detail.problems
  const finds = ['not_an_object', 'not_a_list', 'unknown_utility', 'missing:devices', 'date:start', 'date_range:start', 'date_range:0001-01-01',
    'counter', 'devices', 'entry:2025-13-01', 'unsafe_id:meter_id', 'id', 'too_long:note', 'value:2025-01-01.avg', 'personal:customer_name',
    'setting:forecast_model', 'unknown:att_1', 'sha256:att_1', 'mime', 'mime:att_1', 'invalid:iv_1', 'amount', 'amount:working_prices',
    'action', 'subject', 'status', 'assignee_id', 'assignee_former', 'bool:is_estimated', 'list:working_prices', 'object:invoice', 'number:value', 'recurrence'];
  for (const f of finds) {
    const text = bp.backupProblemText(f.startsWith('too_long') ? { problem: f, field: 'note', max: 200 } : { problem: f });
    t(`Backup-Import: Text für „${f}“`, !!text && text !== f && !text.includes('settings.backup.problem') && !/\{[a-z]+\}/.test(text), text);
  }
  t('Backup-Import: Feld im Text', bp.backupProblemText({ problem: 'date_range:start' }) === '„start“ liegt nicht zwischen den Jahren 1900 und 2100');
  t('Backup-Import: Angabe in Klammern, wo der Text sie nicht nennt', bp.backupProblemText({ problem: 'amount:working_prices' }) === 'Betrag ist keine gültige Zahl (working_prices)');
  t('Backup-Import: ohne Angabe nichts angehängt', bp.backupProblemText({ problem: 'amount' }) === 'Betrag ist keine gültige Zahl');
  t('Backup-Import: Grenze aus dem Fund', bp.backupProblemText({ problem: 'too_long:note', field: 'note', max: 200 }) === '„note“ ist länger als 200 Zeichen');
  t('Backup-Import: unbekannte Art wie gemeldet', bp.backupProblemText({ problem: 'neu:x' }) === 'neu:x');
}

// ── v3.14.0 (Paket B1, Bau-7, W2-6) — Diagnose: höchste Speicherspitze einer Anfrage als eine Zeile, ohne Warnung ──
{
  const sys = await import(`${JS}/views/settings-system.js`);
  const diag = (peak) => sys.renderDiagnostics({ app_version: '3.14.0', schema_version: '1.8.0', now: '2026-01-15T10:00:00+01:00', utilities: {},
    temperatures: { rows: 0 }, memory_peak: peak });
  const box = document.createElement('div');
  const value = () => [...box.querySelectorAll('dt')].find(dt => dt.textContent.trim() === 'Speicher je Anfrage')?.nextElementSibling?.textContent.trim();
  box.innerHTML = diag({ peak_mb: 57.6, used_mb: 46.8, limit_mb: 128, day: '2026-01-14', days: 7 });
  t('Diagnose: Speicherspitze mit Zahl und Grenze', value() === 'höchstens 58 von 128 MB in den letzten 7 Tagen', value());
  t('Diagnose: Speicherspitze ohne Warnung', !box.querySelector('.infobox'));
  box.innerHTML = diag({ peak_mb: 57.6, used_mb: 46.8, limit_mb: null, day: '2026-01-14', days: 7 });
  t('Diagnose: Speicherspitze ohne Grenze', value() === 'höchstens 58 MB in den letzten 7 Tagen, ohne Grenze', value());
  box.innerHTML = diag(null);
  t('Diagnose: ohne Messung keine Zeile', value() === undefined);
}

// ── v3.13.0 (K2d) — Diagnose: Werte einer älteren Version mit Bereich, Kennung, Fund und Wirkung ──
{
  const sys = await import(`${JS}/views/settings-system.js`);
  const diag = (issues) => sys.renderDiagnostics({ app_version: '3.13.0', schema_version: '1.8.0', now: '2026-01-15T10:00:00+01:00', utilities: {},
    temperatures: { rows: 0 }, data_issues: issues });
  const html = diag([
    { pot: 'gas/readings', index: 3, id: 'r_alt', problems: ['date_range:date'], excluded: true },
    { pot: 'gas/meters', index: 1, id: 'm_alt', problems: ['text:name', 'number:capacity'], excluded: false },
    { pot: 'settings', index: null, id: 'forecast_model', problems: ['setting:forecast_model'], excluded: false },
  ]);
  const box = document.createElement('div');
  box.innerHTML = html;
  const rows = [...box.querySelectorAll('[data-role="data-issues-table"] tbody tr')].map(tr => [...tr.cells].map(c => c.textContent.trim()));
  // v3.14.0 — die Zahl zählt die Funde wie `data_issues.count` in /api/health (DataIssuesCountEndpointTest), nicht die
  // Zeilen: drei Zeilen, vier Funde (bis v3.13 „3 gespeicherte Werte“)
  t('Diagnose: Hinweis zählt die Funde wie /api/health (4 Funde in 3 Zeilen)', /4 gespeicherte Werte aus einer älteren Version/.test(box.querySelector('[data-role="data-issues"]')?.textContent || ''),
    box.querySelector('[data-role="data-issues"]')?.textContent);
  t('Diagnose: Zahl der Funde über alle Zeilen, auch nach den ersten 200', sys.dataIssueCount([
    ...Array.from({ length: 201 }, (_, i) => ({ pot: 'gas/readings', index: i, id: `r_${i}`, problems: ['date_range:date'], excluded: true })),
    { pot: 'gas/meters', index: 0, id: 'm_x', problems: ['text:name', 'number:capacity'], excluded: false },
  ]) === 203 && sys.dataIssueCount([]) === 0 && sys.dataIssueCount(undefined) === 0);
  t('Diagnose: je Fund eine Zeile mit Bereich und Kennung', rows.length === 3 && rows[0][0] === 'gas/readings' && rows[0][1] === 'r_alt' && rows[2][1] === 'forecast_model',
    JSON.stringify(rows));
  t('Diagnose: Fund als Text, nicht als Schlüssel', rows[0][2] === '„date“ liegt nicht zwischen den Jahren 1900 und 2100' && !rows.some(r => r[2].includes('settings.backup')),
    JSON.stringify(rows));
  t('Diagnose: Wirkung je Fund', rows[0][3] === i18n.t('settings.diag.effectExcluded') && rows[1][3] === i18n.t('settings.diag.effectField')
    && rows[2][3] === i18n.t('settings.diag.effectDefault'), JSON.stringify(rows));
  t('Diagnose: ohne Funde kein Hinweis', !diag([]).includes('data-issues') && !diag(undefined).includes('data-issues'));

  // v3.13.0 — Wirkung laut Server (`effect`): Verweis ins Leere, langer Text und geklemmter Fälligkeitstag bleiben,
  // wie gespeichert; die Grenze eines langen Texts kommt aus derselben Liste wie am Feld
  const kept = document.createElement('div');
  kept.innerHTML = diag([
    { pot: 'strom/meters', index: 1, id: 'm_sub', problems: ['reference:parent_meter_id'], excluded: false, effect: 'kept' },
    { pot: 'strom/readings', index: 4, id: 'r_lang', problems: ['too_long:note'], excluded: false, effect: 'kept' },
    { pot: 'settings', index: null, id: 'advance_due_day', problems: ['setting:advance_due_day'], excluded: false, effect: 'kept' },
    { pot: 'settings', index: null, id: 'forecast_model', problems: ['setting:forecast_model'], excluded: false, effect: 'default' },
  ]);
  const krows = [...kept.querySelectorAll('[data-role="data-issues-table"] tbody tr')].map(tr => [...tr.cells].map(c => c.textContent.trim()));
  t('Diagnose: Wirkung „bleibt“ aus effect', krows.slice(0, 3).every(r => r[3] === i18n.t('settings.diag.effectKept'))
    && krows[3][3] === i18n.t('settings.diag.effectDefault') && i18n.t('settings.diag.effectKept') !== 'settings.diag.effectKept', JSON.stringify(krows));
  t('Diagnose: Verweis ins Leere als Text', krows[0][2] === '„parent_meter_id“ verweist auf einen Zähler oder eine Gruppe, die es nicht gibt', JSON.stringify(krows));
  t('Diagnose: langer Text mit seiner Grenze', krows[1][2] === '„note“ ist länger als 2000 Zeichen', JSON.stringify(krows));

  // v3.14.0 — Hinweis (Tankgröße 0): Der Import nimmt ihn an, die Wirkung sagt deshalb nicht „erst nach dem Korrigieren“;
  // eine Temperatur als Text fällt aus der Rechnung
  const notice = document.createElement('div');
  notice.innerHTML = diag([
    { pot: 'heizoel/meters', index: 0, id: 'm_tank', problems: ['tank_capacity'], excluded: false, effect: 'notice' },
    { pot: 'temperatures', index: null, id: '2025-01-10', problems: ['value:2025-01-10.avg'], excluded: true, effect: 'excluded' },
  ]);
  const nrows = [...notice.querySelectorAll('[data-role="data-issues-table"] tbody tr')].map(tr => [...tr.cells].map(c => c.textContent.trim()));
  t('Diagnose: Tankgröße 0 als Text, ohne Angabe in Klammern', nrows[0][2] === i18n.t('settings.backup.problem.tank_capacity')
    && nrows[0][2].includes('0') && !nrows[0][2].includes('('), JSON.stringify(nrows));
  t('Diagnose: Wirkung „nur ein Hinweis“', nrows[0][3] === i18n.t('settings.diag.effectNotice') && nrows[0][3] !== i18n.t('settings.diag.effectKept')
    && !/Korrigieren/.test(nrows[0][3]), JSON.stringify(nrows));
  t('Diagnose: Temperatur als Text mit Tag und Feld', nrows[1][1] === '2025-01-10' && nrows[1][2] === 'ungültiger Wert in „2025-01-10.avg“'
    && nrows[1][3] === i18n.t('settings.diag.effectExcluded'), JSON.stringify(nrows));
}

// ── Haushalt ──
beWho('admin', 'beginner');
await house('utilities');
t('Messkonzept ist die zweite Box (S9)', $$('.settings-grid > .card').slice(0, 2).map(c => c.id).join() === 'active-utils-card,concept-card');
t('Verbrauchsarten: Stichtag, Kopf des Haushalts', !!$('[data-key="billing_cycle_anchor_gas"]') && $('h1').textContent === i18n.t('household.utilities.title'));
t('CO₂ steht nicht mehr hier', !$('[data-key="co2_gas"]'));
// v3.13.0 (Paket wechsel) — Abschläge zählen: eine Auswahl ab Erfahren (Maintainer 13.11.); Tag und Warnung nur bei „ganze Rate“
{
  const adv = $('[data-key="advance_counting"]');
  const dayField = () => $('[data-key="advance_due_day"]')?.closest('.settings-field');
  const note = () => $('[data-role="advance-note"]');
  t('Abschläge zählen: Auswahl ab Erfahren, tagesanteilig vorgewählt', !!adv && adv.value === 'pro_rata' && adv.closest('[data-min-level]')?.getAttribute('data-min-level') === 'advanced');
  // v3.15.0 (B1, E75) — der Tag steht immer da (bei „tagesanteilig“ für die Abschläge im Kalender von Home Assistant)
  t('Abschläge zählen: Tag sichtbar, Warnung verborgen', dayField()?.hidden === false && note()?.hidden === true);
  t('Abschläge zählen: ⓘ zum Abschlag am Titel', !!adv?.closest('.card')?.querySelector('.card__title [data-glossary="advance"]'));
  t('Abschläge zählen: Beispiel im Hinweis', (adv?.closest('.settings-field')?.textContent || '').includes('40,65 €'));
  adv.value = 'due_day';
  adv.dispatchEvent(new dom.window.Event('change', { bubbles: true }));
  t('„Ganze Rate“: Tag und Warnung erscheinen', dayField()?.hidden === false && note()?.hidden === false && note().textContent.includes('Sonderzahlung'));
  t('„Ganze Rate“: die Speicherleiste steht', $('[data-role="savebar"]')?.hidden === false);
  $('[data-key="advance_due_day"]').value = '15';
  $('#btn-save').click();
  await tick(20);
  t('„Ganze Rate“: gespeichert werden Wahl und Tag', STATE.settings.advance_counting === 'due_day' && STATE.settings.advance_due_day === 15,
    JSON.stringify([STATE.settings.advance_counting, STATE.settings.advance_due_day]));
  await house('utilities');
  t('„Ganze Rate“: nach dem Laden sichtbar, mit dem Tag', dayField()?.hidden === false && $('[data-key="advance_due_day"]').value === '15');
  const back = $('[data-key="advance_counting"]');
  back.value = 'pro_rata';
  back.dispatchEvent(new dom.window.Event('change', { bubbles: true }));
  t('Zurück auf tagesanteilig: Tag bleibt, Warnung wieder verborgen', dayField()?.hidden === false && note()?.hidden === true);
  delete STATE.settings.advance_counting;
  delete STATE.settings.advance_due_day;
  // Sprung aus Suche oder Lesezeichen: seit v3.15.0 (B1) steht der Tag auch bei „tagesanteilig“ da, Ziel ist das Feld
  await house('utilities', 'field=advance_due_day');
  await tick(10);
  t('Sprung zum Tag bei „tagesanteilig“: Fokus am Feld', document.activeElement === $('[data-key="advance_due_day"]')
    && dayField()?.hasAttribute('data-target') && dayField()?.hidden === false, document.activeElement?.className);
  STATE.settings.advance_counting = 'due_day';
  await house('utilities', 'field=advance_due_day');
  await tick(10);
  t('Sprung bei „ganze Rate“: Fokus am Feld', document.activeElement === $('[data-key="advance_due_day"]') && dayField()?.hasAttribute('data-target'));
  delete STATE.settings.advance_counting;
}
await house('building');
t('Gebäude: Felder und Speicherleiste', !!$('[data-key="wohnflaeche_m2"]') && !!$('[data-role="savebar"]'));
t('Gebäude: Personen stehen woanders', !$('[data-field="people"]'));
await house('people');
t('Personen: eigene Seite ohne Speicherleiste', !!$('[data-field="people"]') && !$('[data-role="savebar"]'));

await house('');
t('Haushalt öffnet die Zähler', !!$('[data-role="household-meters"]'));
// v3.15.0 (Feinschliff fs3) — gezählt werden die Abschnitte der Arten; die Akte je Zähler ist seither selbst ein Aufklapper (section.fold)
t('Zähler an einem Ort: je aktive Art ein Abschnitt', !!$('#art-gas') && !!$('#art-strom') && $$('[data-role="household-meters"] > section.household-art').length === 2);
t('Die Erklärung steht einmal', $$('.infobox--info').length === 1);
// v3.15.0 (Feinschliff fs3, A5-15) — ein Satz, der Rest im Aufklapper „Mehr dazu“ (zu), ohne Fachwörter
{
  const box = $('[data-role="meters-info"]');
  const more = box?.querySelector('section.fold[data-fold="meters-info-more"]');
  t('A5-15: Zähler-Seite beginnt mit einem Satz, der Rest im Aufklapper „Mehr dazu“', !!box && box.querySelectorAll(':scope > p').length === 1
    && box.querySelector(':scope > p')?.textContent === i18n.t('meters.info.lead') && !!more && !more.classList.contains('fold--open')
    && more.querySelector('.fold__title')?.textContent === 'Mehr dazu' && more.querySelectorAll('.fold__body p').length === 2, box?.textContent.replace(/\s+/g, ' ').slice(0, 200));
  t('A5-15: keine Fachwörter Topologie, Elternzähler, Gerätehistorie, verlustfrei', !/Topologie|Elternzähler|Gerätehistorie|verlustfrei/.test(box?.textContent || ''));
}
const mids = $$('[id]').map(e => e.id);
t('Zähler: keine doppelte id', new Set(mids).size === mids.length, mids.filter((x, i) => mids.indexOf(x) !== i).join(' '));
t('Eine Überschrift erster Ordnung', $$('h1').length === 1);
t('Unterzähler eingerückt unter dem Hauptzähler', !!$('#art-gas [data-role="meter-tree"] .zaehlerbaum__kinder .meter-card--sub'));
t('Knöpfe je Art', !!$('#art-gas [data-action="new-meter"]') && !!$('#art-strom [data-action="new-meter"]') && !!$('#art-gas [data-edit-meter]') && !!$('#art-gas [data-replace-device]'));
t('Filter „Alle“ aktiv', $('.section-tabs--filter [aria-current="page"]')?.getAttribute('href') === '#/household/meters');
await house('meters', 'art=gas');
t('Filter: eine Art', $$('[data-role="household-meters"] > section.household-art').length === 1 && !!$('#art-gas') && $('.section-tabs--filter [aria-current="page"]')?.getAttribute('href') === '#/household/meters?art=gas');
await house('meters', 'art=gibtsnicht');
t('Unbekannte Art: Meldung statt leerer Seite', !!$('#art-gibtsnicht .infobox--fehler'));

// ── Menü ──
levels.applyLevel('beginner');
const setup = nm.sidebarModel([{ key: 'gas', label: 'Gas' }]).find(g => g.key === 'setup').children.map(c => c.key).join();
t('Einrichtung: Haushalt, Verbindungen, Einstellungen', setup === 'household,connections,settings', setup);
t('Haushalt: vier Reiter in jeder Stufe', nm.sectionPages('household').map(p => p.view).join() === 'household:meters,household:people,household:building,household:utilities');
t('Einsteiger: Reiter seiner Stufe', nm.sectionPages('settings').map(p => p.view).join() === 'settings:general,settings:region,settings:display,settings:data');
levels.applyLevel('expert');
t('Experte: alle sieben Reiter, Rechnen dabei', nm.sectionPages('settings').length === 7 && nm.sectionPages('settings').some(p => p.view === 'settings:calculation'));

console.log(`\n  haushalt-einstellungen: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
