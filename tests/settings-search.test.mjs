// =====================================================================
// v3.12.0 (M3) — Suche in den Einstellungen und Umzüge: Jede Einstellung wird gefunden, in allen
// 7 Sprachen, auch über der Stufe, und führt zu einer Seite, die das Feld wirklich zeigt.
//
// Ohne Server. Ob das Feld im echten Browser in den Blick kommt, prüft die Abnahme.
// =====================================================================
import { createRequire } from 'node:module';
import { readFileSync, readdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const read = (p) => readFileSync(resolve(ROOT, p), 'utf8');
const JS = pathToFileURL(resolve(ROOT, 'public/js')).href;
let pass = 0, fail = 0;
const t = (name, cond, detail = '') => {
  if (cond) { pass++; return; }
  fail++;
  console.log(`  ✗ ${name}${detail ? ` — ${detail}` : ''}`);
};

const dom = new JSDOM('<!DOCTYPE html><html><body><main id="view"></main><div id="toast-stack"></div><div id="modal-root"></div></body></html>', { url: 'http://127.0.0.1/', pretendToBeVisual: true });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'getComputedStyle', 'sessionStorage', 'localStorage']) {
  try { global[k] = dom.window[k]; } catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch { /* */ }
global.fetch = async () => new Response('{}', { status: 200, headers: { 'content-type': 'application/json' } });

const i18n = await import(`${JS}/lib/i18n.js`);
const { buildIndex, searchIndex, normalize, PLACES } = await import(`${JS}/lib/settings-index.js`);
const { GROUPS } = await import(`${JS}/views/settings-fields.js`);
const { redirectFor, routeExists } = await import(`${JS}/router.js`);
const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];
const setLang = async (l) => {
  global.fetch = async (u) => {
    const file = String(u).match(/locales\/[a-z]+\.json/)?.[0];
    return new Response(file ? read(`public/${file}`) : '{}', { status: 200, headers: { 'content-type': 'application/json' } });
  };
  await i18n.initI18n(l);
};

// ── Jeder Schlüssel aus SettingsService::DEFAULTS ─────────────────────
const php = read('src/Services/SettingsService.php');
const defaults = [...php.match(/const DEFAULTS\s*=\s*\[([\s\S]*?)\n\s*\];/)[1].matchAll(/^\s*'([a-z0-9_]+)'\s*=>/gm)].map(m => m[1]);
// funktionen.md: veraltet, ohne Wirkung, nirgends angezeigt (v3.15.0, K3: `baujahr` wirkt wieder und steht unter Haus)
const OHNE_WIRKUNG = ['min_temp_days_forecast', 'billing_cycle_anchor_heizoel', 'billing_cycle_anchor_pellets'];
t('DEFAULTS gelesen', defaults.length > 100, String(defaults.length));

// v3.13.0 — Karten mit Feldern, statisch aus den Ansichten: Überschrift aus t('…'), Felder aus data-field="…"
const CARDS = [];
for (const f of readdirSync(resolve(ROOT, 'public/js/views')).filter(x => x.endsWith('.js'))) {
  for (const block of read(`public/js/views/${f}`).split(/<div class="card[ "]/).slice(1)) {
    const title = block.match(/card__title">(?:\$\{icon\([^)]*\)\}\s*)?\$\{(?:escapeHtml\()?t\('([^']+)'\)/)?.[1];
    const fields = [...new Set([...block.matchAll(/data-field="([a-z0-9_]+)"/g)].map(m => m[1]))];
    if (title && fields.length) CARDS.push({ file: f, title, fields });
  }
}
// Alte Namen eines Begriffs (tests/fixtures/termbase.json, avoid), die zu einer Einstellung gehören
const TERMS = JSON.parse(read('tests/fixtures/termbase.json')).terms.filter(x => x.setting);
t('Termbase: mindestens ein Begriff mit Einstellung (Heizgrenze)', TERMS.some(x => x.setting === 'hdd_base_temp'));

const who = { admin: true, login: true, isAllowed: () => true };
for (const lang of LANGS) {
  await setLang(lang);
  const index = buildIndex(GROUPS);
  t(`${lang}: Register nicht leer`, index.length > 100);
  t(`${lang}: Kein Eintrag ohne Titel`, index.every(e => e.title.trim()), index.filter(e => !e.title.trim()).map(e => e.key).join(' '));
  for (const key of defaults.filter(k => !OHNE_WIRKUNG.includes(k))) {
    const hits = searchIndex(index, key, who).shown;
    t(`${lang}: Schlüssel ${key} wird gefunden`, hits.length > 0);
  }
  // Über den Namen, den die Person in dieser Sprache sieht
  for (const e of index) {
    const hit = searchIndex(index, e.title, who).shown.some(x => x.key === e.key);
    t(`${lang}: „${e.title}“ findet ${e.key}`, hit);
  }
  const finds = (q, key) => searchIndex(index, q, who).shown.some(x => x.key === key);
  // v3.13.0 — jede Überschrift einer Karte unter Verbindungen findet ihre Felder, ganz und ohne die Klammer
  // („Standort (für Open-Meteo)“ und „Standort“); bis v3.12 fand die Suche den Standort nur als „Ortsname“
  const underConnections = CARDS.map(c => ({ ...c, fields: c.fields.filter(k => index.find(e => e.key === k)?.href.startsWith('#/connections/')) }))
    .filter(c => c.fields.length);
  t(`${lang}: Karten mit Feldern unter Verbindungen gefunden`, underConnections.some(c => c.file === 'temperatures.js'), underConnections.map(c => c.title).join(' '));
  for (const c of underConnections) {
    const head = i18n.t(c.title);
    for (const word of new Set([head, head.split(' (')[0]])) {
      for (const k of c.fields) t(`${lang}: Überschrift „${word}“ (${c.file}) findet ${k}`, finds(word, k));
    }
  }
  // Der Name, den die Einrichtung dem Standort gibt („Wetterort“)
  for (const k of ['location_name', 'latitude', 'longitude']) t(`${lang}: „${i18n.t('setup.region.weather')}“ findet ${k}`, finds(i18n.t('setup.region.weather'), k));
  // Frühere Namen einer Einstellung bleiben Suchwörter
  for (const term of TERMS) {
    for (const old of term.avoid?.[lang] || []) t(`${lang}: früherer Name „${old}“ findet ${term.setting}`, finds(old, term.setting));
  }
}
await setLang('de');
const index = buildIndex(GROUPS);

// ── Stufen und Rollen ─────────────────────────────────────────────────
const entry = (k) => index.find(e => e.key === k);
const beginner = { admin: true, login: false, isAllowed: (l) => l === 'beginner' };
const found = (q, w) => searchIndex(index, q, w);
t('Über der Stufe: nicht in der ersten Liste, aber unter „Weitere zeigen“',
  !found('contract_remind_days_1', beginner).shown.length && found('contract_remind_days_1', beginner).more.some(e => e.key === 'contract_remind_days_1'));
t('Rechnen liegt über Einsteiger', entry('forecast_model').level === 'expert');
t('Zähler, Personen, Gebäude ab Einsteiger', ['meters', 'people', 'wohnflaeche_m2', 'billing_cycle_anchor_gas'].every(k => entry(k).level === 'beginner'));
const member = { admin: false, login: true, isAllowed: () => true };
for (const q of ['mcp_enabled', 'api_keys', 'frame_ancestors', 'allowed_hosts', 'users', 'activity_keep_months']) {
  t(`Mitglied findet ${q} nicht`, !found(q, member).shown.some(e => e.key === q));
  t(`Verwalter findet ${q}`, found(q, who).shown.some(e => e.key === q));
}
t('Passwort ändern nur mit Anmeldung', !found('my_account', { admin: true, login: false, isAllowed: () => true }).shown.length && found('my_account', who).shown.length > 0);

// ── So sucht ein Mensch ───────────────────────────────────────────────
t('Groß, klein, Akzent', normalize('ZÄHLER Straße') === 'zahler strasse');
for (const [q, key] of [['Sprache', 'language'], ['Stichtag', 'billing_cycle_anchor_gas'], ['Passwort', 'my_account'], ['zaehler', 'meters'], ['Wohnfläche', 'wohnflaeche_m2'], ['wohnflache', 'wohnflaeche_m2'], ['Rechnung prüfen', 'bill_check'], ['Vertragsfrist', 'contract_remind_days_1'], ['Vorwarnung', 'contract_remind_days_1'], ['Heizgrenze', 'hdd_base_temp'], ['Messkonzept', 'concept'], ['Hell', 'theme']]) {
  t(`Suche „${q}“ findet ${key}`, found(q, who).shown.some(e => e.key === key), found(q, who).shown.slice(0, 4).map(e => e.key).join(' '));
}
// v3.13.0 — der Standort heißt in der App „Wetterort“ (Einrichtung) und „Standort (für Open-Meteo)“ (Karte unter
// Verbindungen › Wetterdaten), die Heizgrenze hieß bis v3.12 „HGT-Basistemperatur“
for (const [q, key] of [['Wetterort', 'location_name'], ['Standort', 'location_name'], ['Standort', 'latitude'], ['Wetterort', 'weather_auto_fill'],
  ['HGT-Basistemperatur', 'hdd_base_temp'], ['HGT Basistemperatur', 'hdd_base_temp']]) {
  t(`Suche „${q}“ findet ${key}`, found(q, who).shown.some(e => e.key === key), found(q, who).shown.slice(0, 4).map(e => e.key).join(' '));
}
// … und so sagt es die Referenz (DE): jedes Wort in „…“ des Absatzes findet etwas, die Heizgrenze und den Ort
{
  const doc = read('docs/referenz/einstellungen.md');
  const para = doc.slice(doc.indexOf('**Die Suche kennt auch frühere Namen'), doc.indexOf('*(v3.13.0)*', doc.indexOf('**Die Suche kennt auch frühere Namen')));
  const words = [...para.matchAll(/„([^“]+)“/g)].map(m => m[1]);
  t('Referenz: Absatz zur Suche mit drei Beispielen', words.length === 3, words.join(' | '));
  t('Referenz: jedes Beispiel findet sein Feld', words.length === 3 && found(words[0], who).shown.some(e => e.key === 'hdd_base_temp')
    && words.slice(1).every(w => found(w, who).shown.some(e => e.key === 'location_name')), words.join(' | '));
}
t('Alter Name: nur die Heizgrenze', found('HGT-Basistemperatur', who).shown.map(e => e.key).join(' ') === 'hdd_base_temp', found('HGT-Basistemperatur', who).shown.map(e => e.key).join(' '));
t('Bester Treffer zuerst', found('Wohnfläche', who).shown[0]?.key === 'wohnflaeche_m2', found('Wohnfläche', who).shown[0]?.key);
t('Mehrere Wörter: alle müssen passen', found('Gas Stichtag', who).shown.some(e => e.key === 'billing_cycle_anchor_gas') && !found('Gas Stichtag', who).shown.some(e => e.key === 'billing_cycle_anchor_strom'));
t('Leere Suche: nichts', !found('   ', who).shown.length);
t('Unsinn: nichts', !found('xyzzy', who).shown.length && !found('xyzzy', who).more.length);

// ── Jedes Ziel ist eine Seite, und der Sprung nennt das Feld ──────────
const landed = (href) => {
  const [p] = href.slice(1).split('?');
  return !redirectFor(p, new URLSearchParams(href.split('?')[1] || '')) && routeExists(p);
};
for (const e of index.filter(x => x.href.startsWith('#/'))) t(`Ziel von ${e.key} ist eine Seite ohne Umweg: ${e.href}`, landed(e.href));
for (const [k, p] of Object.entries(PLACES)) t(`Ort ${k}: Bereich und Titel im Katalog`, i18n.hasTranslation(p.area) && i18n.hasTranslation(p.title), `${p.area} ${p.title}`);

// ── Jedes alte Lesezeichen mit ?field= kommt dort an, wo das Feld jetzt steht ──
const placeOf = (g) => PLACES[g.page].href.slice(1);
for (const g of GROUPS) for (const f of g.fields) {
  for (const old of ['/settings', '/settings/general', '/settings/household', '/settings/utilities', '/settings/expert', '/settings/integrations']) {
    const got = redirectFor(old, new URLSearchParams(`field=${f.key}`));
    // Felder von `access` und `data` bleiben auf ihrer Seite: Das Lesezeichen kennt nur das alte Blatt
    if (g.page === 'access') continue;
    t(`${old}?field=${f.key} führt nach ${placeOf(g)}`, got === `#${placeOf(g)}?field=${f.key}`, String(got));
  }
}
for (const [old, want] of [
  ['/settings/household', '#/household/building'], ['/settings/utilities', '#/household/utilities'], ['/settings/general', '#/settings'], ['/settings/expert', '#/settings/calculation'],
  ['/utility/gas/meters', '#/household/meters?art=gas'],
]) t(`Lesezeichen ${old} → ${want}`, redirectFor(old, new URLSearchParams('')) === want, String(redirectFor(old, new URLSearchParams(''))));
t('Zählertausch aus dem Posteingang behält alles', redirectFor('/utility/gas/meters', new URLSearchParams('replace=m1&date=2026-01-02&old=5')) === '#/household/meters?art=gas&replace=m1&date=2026-01-02&old=5');
t('Einrichtung Messkonzept', redirectFor('/utility/strom/meters', new URLSearchParams('concept=1')) === '#/household/meters?art=strom&concept=1');
t('Einstellungen ohne Feld bleiben, wo sie sind', redirectFor('/settings', new URLSearchParams('')) === null);
t('Standardsprache, Land, Währung, Zeitzone', ['language', 'country', 'currency', 'timezone'].every(k => redirectFor('/settings/general', new URLSearchParams(`field=${k}`)) === `#/settings/region?field=${k}`));
t('Zugang bleibt', redirectFor('/settings/access', new URLSearchParams('')) === null);

// ── Vorgaben ohne Verwalter-Prüfung, eine Stelle (offene Entscheidung des Maintainers) ─────
const region = read('public/js/views/settings-region.js');
t('Region: keine eigene Rollenprüfung in der Karte', !/isAdmin|sessionRole/.test(region));

// ── Sätze im Katalog nennen keine alten Orte ──────────────────────────
for (const lang of LANGS) {
  const cat = read(`public/locales/${lang}.json`);
  t(`${lang}: keine Seite „Experte“, „Allgemein“ mehr in Pfaden`, !/(Einstellungen|Settings|Paramètres|Impostazioni|Ajustes|Definições|Instellingen) → (Allgemein|General|Général|Generali?e?|Geral|Algemeen|Experte|Expert|Esperto|Experto|Especialista)\b/.test(cat));
}

console.log(`\n  settings-search: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
