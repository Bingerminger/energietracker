// =====================================================================
// v3.2.0 (F1019, F1020) — Nutzungsstufen und Schaubilder ohne Server.
//
// Stufen: welche Seite welche Stufe braucht, woher die Stufe kommt (Person
// vor Installation, unbekannt = Experte, damit nach dem Update nichts
// verschwindet), dass Navigation und CSS ihr folgen.
// Schaubilder: das Geld-Bild rechnet mit dem Abrechnungszeitraum
// (balance_path), nicht mit den Abschlägen der ganzen Laufzeit; das
// Wetter-Bild braucht sechs Monate mit bereinigtem Wert und Vorjahr.
//
// Aufruf: node tests/levels.test.mjs
// =====================================================================
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';
import { readFileSync } from 'node:fs';

const __dir = dirname(fileURLToPath(import.meta.url));
const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(__dir, '..');
const JS = resolve(ROOT, 'public', 'js');

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
};

const dom = new JSDOM('<!DOCTYPE html><html><head></head><body></body></html>', { url: 'http://127.0.0.1/' });
for (const k of ['window', 'document', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'localStorage']) {
  try { global[k] = dom.window[k]; }
  catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}
// Kataloge aus public/locales statt über HTTP
global.fetch = async (url) => {
  const m = String(url).match(/public\/locales\/([a-z]+)\.json$/);
  if (!m) return new Response('{}', { status: 404 });
  return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
};

const { initI18n } = await import(`${JS}/lib/i18n.js`);
await initI18n('de');
const L = await import(`${JS}/lib/levels.js`);
const { sectionPages } = await import(`${JS}/lib/nav-model.js`);
const { moneyHtml, energyHtml, weatherHtml, timelineHtml } = await import(`${JS}/components/explainer.js`);

// ── Stufen ──────────────────────────────────────────────────────────────
console.log('Nutzungsstufen');
t('ohne Angabe Experte — Bestand verliert nichts', L.resolveLevel({}, null) === 'expert');
t('unbekannter Wert wird Experte', L.resolveLevel({ ui_level: 'guru' }, null) === 'expert');
t('Stufe der Installation', L.resolveLevel({ ui_level: 'beginner' }, null) === 'beginner');
t('Stufe der Person vor der Installation',
  L.resolveLevel({ ui_level: 'expert' }, { user: { prefs: { ui_level: 'advanced' } } }) === 'advanced');

let events = 0;
window.addEventListener('et:levelchange', () => events++);
L.applyLevel('beginner');
t('applyLevel setzt html[data-level]', document.documentElement.getAttribute('data-level') === 'beginner');
L.applyLevel('beginner');
t('Ereignis nur bei echtem Wechsel', events === 1, `${events}`);

const allowed = (level, view) => { L.applyLevel(level); return L.viewAllowed(view); };
t('Einsteiger: Übersicht und Verträge ja, Wechsel und Analyse nein',
  allowed('beginner', 'dashboard') && allowed('beginner', 'contracts-overview')
  && !allowed('beginner', 'tariffs') && !allowed('beginner', 'analysis') && allowed('beginner', 'household:meters'));
// v3.15.0 (#104) — „Zugang“ ist Technik (Schalter, Vorgabe ab Erfahren an); Rechnen bleibt Experte
t('Erfahren: Wechsel, Rechnung prüfen, Zähler — Rechnen nicht',
  allowed('advanced', 'tariffs') && allowed('advanced', 'bill-check') && allowed('advanced', 'household:meters')
  && !allowed('advanced', 'settings:calculation'));
t('Experte: alles', Object.keys(L.VIEW_LEVEL).every(v => allowed('expert', v)));
// v3.6.0 — die Seite lenkt Verhalten: für alle; was sie je Stufe zeigt, prüft der Render-Test
t('Flexibilität für alle Stufen (seit v3.6.0)', allowed('beginner', 'flexibility') && allowed('advanced', 'flexibility') && allowed('expert', 'flexibility'));
t('nächste Stufe', L.nextLevel('beginner') === 'advanced' && L.nextLevel('advanced') === 'expert' && L.nextLevel('expert') === null);

L.applyLevel('beginner');
const costs = sectionPages('costs', { utilities: [{ key: 'strom', label: 'Strom', supports_bill_check: true }], tenant: true }).map(p => p.view);
t('Navigation folgt der Stufe (Einsteiger: Verträge und Frühere Verträge)', costs.join() === 'contracts-overview,contracts-past', costs.join());
L.applyLevel('expert');
const costsX = sectionPages('costs', { utilities: [{ key: 'strom', label: 'Strom', supports_bill_check: true }], tenant: true }).map(p => p.view);
t('… Experte: alle fünf', costsX.join() === 'contracts-overview,contracts-past,tariffs,bill-check,tenancy', costsX.join());

L.applyLevel('beginner');
L.dismiss('battery');
t('Ablehnung gilt je Stufe', L.isDismissed('battery') && (L.applyLevel('advanced'), !L.isDismissed('battery')));

const css = readFileSync(resolve(ROOT, 'public', 'css', 'app.css'), 'utf8');
t('CSS blendet je Stufe aus',
  css.includes('html[data-level="beginner"] [data-min-level="advanced"]')
  && css.includes('html[data-level="beginner"] [data-min-level="expert"]')
  && css.includes('html[data-level="advanced"] [data-min-level="expert"]'));

// ── v3.15.0 (#104, E75) — Technik und Anbindungen: eigener Schalter, nicht die Stufe ──
console.log('Technik und Anbindungen');
t('CSS blendet Technik nach dem Schalter aus', /html\[data-tech="off"\] \[data-tech\]\s*\{\s*display:\s*none !important;/.test(css));
t('Technik-Seiten stehen nur in VIEW_TECH, nicht in VIEW_LEVEL', L.VIEW_TECH.length === 7 && L.VIEW_TECH.every(k => !(k in L.VIEW_LEVEL)),
  L.VIEW_TECH.filter(k => k in L.VIEW_LEVEL).join());
t('Vorgabe ohne eigene Wahl: Einsteiger aus, Erfahren und Experte an (Bestand ändert nichts)',
  L.techDefault('beginner') === false && L.techDefault('advanced') === true && L.techDefault('expert') === true);
t('Wahl der Person vor der Installation, sonst keine Wahl (null)',
  L.resolveTech({ ui_tech: false }, { user: { prefs: { ui_tech: true } } }) === true
  && L.resolveTech({ ui_tech: false }, null) === false && L.resolveTech({}, null) === null
  && L.resolveTech({ ui_tech: 'ja' }, null) === null && L.resolveTech({ ui_tech: true }, { user: { prefs: {} } }) === true);
let techEvents = 0;
window.addEventListener('et:techchange', () => techEvents++);
L.applyTech(null);
L.applyLevel('beginner');
t('ohne Wahl folgt der Schalter der Stufe: Einsteiger → html[data-tech="off"]', document.documentElement.getAttribute('data-tech') === 'off' && L.techShown() === false);
L.applyLevel('advanced');
t('… Erfahren → an', document.documentElement.getAttribute('data-tech') === 'on' && L.techShown() === true);
techEvents = 0;
L.applyTech(true);
t('Wahl „an“ wie vorher: kein Ereignis (nur bei echtem Wechsel)', techEvents === 0 && L.techChosen() === true);
L.applyTech(false);
t('Wahl „aus“: Ereignis et:techchange, Attribut off', techEvents === 1 && document.documentElement.getAttribute('data-tech') === 'off');
const both = (level, tech, view) => { L.applyLevel(level); L.applyTech(tech); return L.viewAllowed(view); };
t('Einsteiger mit Technik: Home Assistant, KI, Schlüssel, Zugang, System ja; Tarife, Analyse, Rechnen nein (Discussion #103)',
  ['connections:homeassistant', 'connections:ai', 'connections:keys', 'connections:evcc', 'connections:homenet', 'settings:access', 'settings:system'].every(v => both('beginner', true, v))
  && !both('beginner', true, 'tariffs') && !both('beginner', true, 'analysis') && !both('beginner', true, 'settings:calculation'));
t('Experte ohne Technik: Rechnen ja, System, Zugang und Home Assistant nein',
  both('expert', false, 'settings:calculation') && !both('expert', false, 'settings:system') && !both('expert', false, 'settings:access')
  && !both('expert', false, 'connections:homeassistant') && both('expert', false, 'temperatures'));
L.applyLevel('beginner'); L.applyTech(true);
t('Reiter der Einstellungen folgen dem Schalter (Einsteiger mit Technik)', sectionPages('settings').map(p => p.view).join()
  === 'settings:general,settings:region,settings:display,settings:data,settings:access,settings:system', sectionPages('settings').map(p => p.view).join());
L.applyLevel('expert'); L.applyTech(false);
t('… Experte ohne Technik: Rechnen, kein Zugang, kein System', sectionPages('settings').map(p => p.view).join()
  === 'settings:general,settings:region,settings:display,settings:data,settings:calculation', sectionPages('settings').map(p => p.view).join());
L.applyTech(null);
const haMeters = [{ utility: 'strom', external_id: 'sensor.strom' }];
t('Werte von Home Assistant schlagen keine Stufe mehr vor', !L.suggestReasons('beginner', haMeters, { utilities: [{ key: 'strom' }] }).includes('homeAssistant')
  && !L.SUGGEST_REASONS.beginner.includes('homeAssistant'));
t('… sondern bei ausgeschalteter Technik den Schalter, nur für aktive Arten',
  L.suggestTech(haMeters, { utilities: [{ key: 'strom' }], tech: false }) === true
  && L.suggestTech(haMeters, { utilities: [{ key: 'strom' }], tech: true }) === false
  && L.suggestTech(haMeters, { utilities: [{ key: 'gas' }], tech: false }) === false
  && L.suggestTech([{ utility: 'strom' }], { utilities: [{ key: 'strom' }], tech: false }) === false);

// ── v3.15.0 (#104, W2-92) — Posteingang ausblendbar (für die Installation) ──
console.log('Posteingang ausblendbar');
t('inboxShown: nur `inbox_hidden: true` blendet aus', L.inboxShown({ inbox_hidden: true }) === false && L.inboxShown({}) === true && L.inboxShown({ inbox_hidden: false }) === true && L.inboxShown(null) === true);

// ── v3.7.0 (Paket reifegrad) — jede Seite hat eine Stufe, die Doku sagt dieselbe ──
console.log('Stufen: Seiten, Doku, Vorschläge');
const src = (rel) => readFileSync(resolve(ROOT, rel), 'utf8');
const routerSrc = src('public/js/router.js');
const viewBlock = routerSrc.slice(routerSrc.indexOf('const VIEWS = {'), routerSrc.indexOf('};', routerSrc.indexOf('const VIEWS = {')));
const routerViews = [...viewBlock.matchAll(/^\s*'([a-z-]+)':\s*\{\s*section:/gm)].map(m => m[1]);
const settingsPages = JSON.parse((src('public/js/views/settings.js').match(/export const PAGES = (\[[^\]]+\])/)?.[1] || '[]').replace(/'/g, '"'));
// v3.12.0 (M2) — Verbindungen: die Unterseiten tragen die Stufe, das Menü bleibt
const connectionPages = JSON.parse((src('public/js/views/connections.js').match(/export const CONNECTION_PAGES = (\[[^\]]+\])/)?.[1] || '[]').replace(/'/g, '"'));
const householdPages = JSON.parse((src('public/js/views/household.js').match(/export const HOUSEHOLD_PAGES = (\[[^\]]+\])/)?.[1] || '[]').replace(/'/g, '"'));
const pageKeys = [...routerViews.filter(v => v !== 'settings'), ...settingsPages.map(p => 'settings:' + p), ...householdPages.map(p => 'household:' + p), ...connectionPages.map(p => 'connections:' + p)];
t('Router-Ansichten und Einstellungsseiten gelesen', routerViews.length >= 20 && settingsPages.length >= 7 && connectionPages.length >= 7, `${routerViews.length} + ${settingsPages.length}`);
// v3.15.0 (#104) — eine Seite steht in VIEW_LEVEL (nach der Stufe) oder in VIEW_TECH (nach dem Schalter), nie in beiden
const missingLevel = pageKeys.filter(k => !(k in L.VIEW_LEVEL) && !L.VIEW_TECH.includes(k));
const staleLevel = [...Object.keys(L.VIEW_LEVEL), ...L.VIEW_TECH].filter(k => !pageKeys.includes(k));
t('jede Seite des Routers hat eine Stufe in VIEW_LEVEL oder gehört zu VIEW_TECH (keine gewachsene Zuordnung)', !missingLevel.length,
  missingLevel.length ? `fehlt: ${missingLevel.join(', ')} — Eintrag in levels.js und Zeile in docs/referenz/stufen.md` : `${pageKeys.length} Seiten`);
t('… und keine Stufe für eine Seite, die es nicht gibt', !staleLevel.length, staleLevel.join(', '));
t('… nur gültige Stufen', Object.values(L.VIEW_LEVEL).every(l => L.LEVELS.includes(l)));
t('viewLevel: Verbrauchsart wie „utility“, unbekannte Seite für alle',
  L.viewLevel('utility:gas') === L.VIEW_LEVEL.utility && L.viewLevel('gibt-es-nicht') === 'beginner' && L.viewLevel('settings:calculation') === 'expert');
const levelPageKeys = pageKeys.filter(k => !L.VIEW_TECH.includes(k));

// Funktionstabelle: Zeilen mit Sprungmarke <a id="level-…"> — die erste Spalte
// ohne „–“ ist die Mindeststufe. Seiten gegen VIEW_LEVEL, Teile von Seiten
// gegen den Quelltext (Marke im selben Tag bzw. in derselben Zeile).
const RANKS = { beginner: 0, advanced: 1, expert: 2 };
const maxLevel = (...ls) => ls.reduce((a, b) => (RANKS[b] > RANKS[a] ? b : a), 'beginner');
function docLevels(rel) {
  const rows = {}, problems = [];
  let inTable = false;
  for (const line of src(rel).split('\n')) {
    // v3.13.0 — Abschnitt 2 (Funktionen nach Aufgaben): jede Zeile trägt eine Sprungmarke, sonst prüft sie niemand
    if (line.startsWith('## ')) inTable = /^## 2\./.test(line);
    if (inTable && line.startsWith('| ') && !/^\|\s*(Funktion|Feature)\s*\|/.test(line) && !line.includes('<a id="level-')) {
      problems.push(`${rel}: Zeile ohne Sprungmarke: ${line.slice(2, 70)}`);
    }
    if (!line.startsWith('|') || !line.includes('<a id="level-')) continue;
    const cells = line.split('|').slice(1, -1).map(c => c.trim());
    const shown = cells.slice(1, 4).map(c => c !== '–');
    const first = shown.indexOf(true);
    if (first < 0 || shown.slice(first).includes(false)) problems.push(`${rel}: Spalten nicht von links nach rechts: ${cells[0].slice(0, 60)}`);
    for (const m of cells[0].matchAll(/<a id="(level-[a-z0-9-]+)"><\/a>/g)) {
      if (m[1] in rows) problems.push(`${rel}: ${m[1]} doppelt`);
      rows[m[1]] = L.LEVELS[Math.max(0, first)];
    }
  }
  return { rows, problems };
}
const V = 'public/js/views/';
const lv = '(?: data-min-level="(\\w+)")?';
const re = (s) => new RegExp(s.replace('§LV§', lv));
/** Teile von Seiten: Sprungmarke → Seite und Marken im Quelltext (Gruppe 1 = Stufe, fehlt = für alle). */
const ELEMENTS = {
  'level-el-notice': { page: 'contracts', at: [[V + 'contracts.js', re('data-role="notice"§LV§')]] },
  'level-el-fw-prices': { page: 'contracts', at: [
    [V + 'contracts.js', /\{ key: 'capacity_prices',[^}\n]*?(?:level: '(\w+)'[^}\n]*)?\}/],
    [V + 'contracts.js', /\{ key: 'metering_prices',[^}\n]*?(?:level: '(\w+)'[^}\n]*)?\}/],
    [V + 'contracts.js', re('data-role="fw-plant"§LV§')]] },
  'level-el-contract-terms': { page: 'contracts', at: [
    [V + 'contracts.js', re('<div class="field field--s"§LV§>\\s*<label>\\$\\{t\\(\'contracts\\.modal\\.priceGuarantee\'\\)')],
    [V + 'contracts.js', re('<div class="field field--m"§LV§>\\s*<label>\\$\\{t\\(\'contracts\\.modal\\.noticeMode\'\\)')],
    [V + 'contracts.js', re('<div class="field field--s"§LV§>\\s*<label>\\$\\{t\\(\'contracts\\.modal\\.minTermEnd\'\\)')],
    [V + 'contracts.js', re('<div class="field field--full"§LV§>\\s*<label class="check">\\s*<input type="checkbox" name="auto_renews"')]] },
  'level-el-price-changes': { page: 'contracts', at: [
    [V + 'contracts.js', re('data-action="add-row"§LV§')],
    [V + 'contracts.js', re('data-section="bonus"§LV§')],
    [V + 'contracts.js', re('data-section="special"§LV§')]] },
  'level-el-contract-expert': { page: 'contracts', at: [
    [V + 'contracts.js', re('data-role="fw-factors"§LV§')],
    [V + 'contracts.js', re('<div class="field field--m"§LV§><label>\\$\\{t\\(\'contracts\\.fw\\.primaryEnergy\'\\)')],
    [V + 'contracts.js', re('data-role="member-prices"§LV§')],
    [V + 'contracts.js', /const GRID_GROUP = \{[^}\n]*?(?:level: '(\w+)'[^}\n]*)?\}/],
    [V + 'contracts.js', re('data-role="grid-tou"§LV§')],
    [V + 'contracts.js', re('data-role="grid-module2"§LV§')],   // v3.15.0 (B3, E55)
    [V + 'contracts.js', re('<fieldset class="fgroup"§LV§><legend>\\$\\{t\\(\'contracts\\.revenue\\.title\'\\)')],
    [V + 'contracts.js', re('<label class="btn btn--sm btn--ghost"§LV§>\\$\\{t\\(\'contracts\\.priceImport\\.button\'\\)')],
    [V + 'contracts.js', re('<span class="contract-card__counts"§LV§>')]] },
  'level-el-meter-plant': { page: 'household:meters', at: [[V + 'meters.js', re('data-role="pv-plant"§LV§')], [V + 'meters.js', re('data-role="hp-link"§LV§')]] },
  // v3.15.0 (B-13, E26) — Schalter „Hinweis bei stehendem Stand“: seit #104 Technik (TECH_ELEMENTS)
  'level-el-meter-expert': { page: 'household:meters', at: [
    [V + 'meters.js', re('<div class="field"§LV§>\\s*<label>\\$\\{t\\(\'meters\\.modal\\.group\'\\)')],
    [V + 'meters.js', re('data-section="baseline"§LV§')],
    [V + 'meters.js', re('<button class="btn btn--sm btn--ghost"§LV§ data-import-series=')]] },
  'level-el-utility-advanced': { page: 'utility', at: [
    [V + 'utility.js', re('<div class="card"§LV§>\\s*<div class="card__title">\\$\\{icon\\(\'klemmbrett\'\\)\\} \\$\\{t\\(\'utility\\.cards\\.monthlyTable\'')],
    [V + 'utility.js', re('<span class="card__title-action seg"§LV§ role="group"')],
    [V + 'utility.js', re('<div class="kpi"§LV§>\\s*<div class="kpi__label">\\$\\{t\\(\'utility\\.kpi\\.co2Avoided\'')],
    [V + 'utility.js', re('<div class="kpi"§LV§>\\s*<div class="kpi__label">\\$\\{t\\(\'utility\\.kpi\\.co2\', ')],
    [V + 'utility.js', re('\\$\\{pvFlowRows\\.length \\? `<div§LV§>\\$\\{pvFlowHtml')]] },
  'level-el-pv-extras': { page: 'utility', at: [[V + 'utility.js', re('data-role="pv-extras"§LV§')]] },
  'level-el-heat-pump': { page: 'utility', at: [[V + 'utility.js', re('data-role="heat-pump"§LV§')]] },
  'level-el-utility-expert': { page: 'utility', at: [[V + 'utility.js', re('<div§LV§>\\$\\{dhwNote\\(')], [V + 'utility.js', re('data-role="co2-cost"§LV§')]] },
  'level-el-baseline': { page: 'analysis', at: [[V + 'analysis.js', re('<div§LV§>\\$\\{renderBaselineBlock\\(')]] },
  'level-el-market': { page: 'tariffs', at: [[V + 'tariff.js', re('<section id="t-market"§LV§')]] },
  // v3.15.0 (B4, E56) — Karte „Lohnt sich ein dynamischer Tarif?“ und das Häkchen „Dynamischer Tarif“ ab Erfahren
  'level-el-dyn-tariff': { page: 'tariffs', at: [
    [V + 'tariff.js', re('<section id="t-dyn"§LV§')],
    [V + 'tariff.js', re('<div class="field field--full"§LV§><label class="check"><input type="checkbox" id="s-dyn"')]] },
  'level-el-bill-check-link': { page: 'utility', at: [[V + 'utility.js', re('<div class="card card--link"§LV§ data-role="bill-check-link"')]] },
  'level-el-co2-split': { page: 'tenancy', at: [[V + 'tenancy.js', re('data-role="co2-split"§LV§')]] },
  'level-el-ev-report': { page: 'utility', at: [[V + 'utility.js', re('data-role="ev-report"§LV§')]] },
  // v3.15.0 (K3b, E91) — level-el-ws-advanced/-results/-expert (Werkstatt je Zähler) sind mit ihr entfallen
  'level-el-fc-classic': { page: 'forecast', at: [
    [V + 'forecast.js', re('<div class="field"§LV§>\\s*<label for="model">')],
    [V + 'forecast.js', re('<div class="field"§LV§>\\s*<label for="co2-scenario">')]] },
  'level-el-flex-advanced': { page: 'flexibility', at: [
    [V + 'flexibility.js', re('<div class="flex-week-wrap"§LV§>')],
    [V + 'flexibility.js', re('<div class="card" id="flex-windows"§LV§>')],
    [V + 'flexibility.js', re('<div class="card flex-solar"§LV§>')],
    [V + 'flexibility.js', re('<div class="card flex-levers"§LV§>')]] },
  'level-el-flex-expert': { page: 'flexibility', at: [
    [V + 'flexibility.js', re('<section class="flex-check"§LV§>')],
    // v3.15.0 (Feinschliff fs3, A5-13) — die Karte ist ein Aufklapper (flexFold), der Titel steht in seinem Kopf
    [V + 'flexibility.js', re('<div class="card"§LV§>\\$\\{flexFold\\(\'series\', t\\(\'flex\\.series\\.title\'\\)')]] },
  'level-el-settings-display': { page: 'settings:display', at: ['dashboard', 'contractReminders'].map(g => [V + 'settings-fields.js', group(g)]) },
  'level-el-settings-household': { page: 'household:building', at: ['reference', 'water'].map(g => [V + 'settings-fields.js', group(g)]) },
  'level-el-settings-utilities': { page: 'household:utilities', at: ['physical', 'delivery', 'flex', 'pv', 'advance'].map(g => [V + 'settings-fields.js', group(g)]) },
  'level-el-settings-co2': { page: 'settings:calculation', at: [[V + 'settings-fields.js', group('co2')]] },
  // v3.13.0 — die Zeilen ohne Sprungmarke liefen am Test vorbei; zwei davon widersprachen dem Code (Auslesen, Kurzbefehl)
  'level-el-billing-only': { page: 'utility', at: [[V + 'utility.js', re('name="is_billing_only"§LV§')]] },
  'level-el-advance-rhythm': { page: 'contracts', at: [[V + 'contracts.js', /const every = Number\(e\.every_months\) \|\| 1;/]] },
  'level-el-concept': { page: 'household:utilities', at: [[V + 'settings.js', re('id="concept-card"§LV§')], [V + 'meters.js', re('data-action="concept"§LV§')]] },
  'level-el-heat-limit': { page: 'todo', at: [['public/js/lib/heat-limit.js', re('data-role="heat-limit-hint"§LV§')]] },
  'level-el-reading-check': { page: 'todo', at: [[V + 'dashboard.js', re('data-role="reading-check-todo"§LV§')]] },
  'level-el-dossier': { page: 'contracts', at: [['public/js/components/dossier.js', re('<div class="dossier"§LV§')]] },
  'level-el-reading-setup': { page: 'connections:reading', at: [['public/js/components/inbox-cloud.js', re('id="inbox-reading-card"§LV§')]] },
  'level-el-channels': { page: 'inbox', at: [[V + 'inbox.js', re('id="inbox-channels"§LV§')]] },
  'level-el-people': { page: 'household:people', at: [[V + 'settings-household.js', re('id="people-card"§LV§')]] },
};
function group(gkey) { return new RegExp(`\\{ gkey: '${gkey}',[^\\n]*?(?:level: '(\\w+)'[^\\n]*?)?fields: \\[`); }
/**
 * v3.15.0 (#104) — Teile von Seiten der Technik (Tabelle § 4 in stufen.md, Sprungmarke `tech-…`): Seite und Marke im
 * Quelltext. Die Marke trägt `data-tech` (bzw. die Gruppe `tech: true`) und keine Stufe; `page` ist eine Seite, die jede
 * Stufe zeigt, oder eine Seite der Technik.
 */
const TECH_ELEMENTS = {
  'tech-el-meter-stale-alert': { page: 'household:meters', at: [[V + 'meters.js', /data-role="stale-alert" data-tech>/]] },
  'tech-el-evcc': { page: 'utility', at: [[V + 'utility.js', /<div data-role="evcc" data-tech><\/div>/]] },
  'tech-el-users': { page: 'settings:access', at: [[V + 'settings-access.js', /id="users-card"(?! data-min-level)/]] },
  'tech-el-attachments': { page: 'settings:data', at: [[V + 'settings-fields.js', /\{ gkey: 'attachments',(?![^\n]*level:)[^\n]*tech: true[^\n]*fields: \[/]] },
};

const pageAnchor = (k) => 'level-' + k.replace(':', '-');
const anchorPage = Object.fromEntries(levelPageKeys.map(k => [pageAnchor(k), k]));
// v3.15.0 (#104) — § 4 „Technik und Anbindungen“: Zeilen mit Sprungmarke <a id="tech-…">, je Seite aus VIEW_TECH und je Teil
const techAnchor = (k) => 'tech-' + k.replace(':', '-');
function docTech(rel) {
  const anchors = [];
  let inTable = false;
  for (const line of src(rel).split('\n')) {
    if (line.startsWith('## ')) inTable = /^## 4\./.test(line);
    if (!inTable || !line.startsWith('|')) continue;
    for (const m of line.matchAll(/<a id="(tech-[a-z0-9-]+)"><\/a>/g)) anchors.push(m[1]);
  }
  return anchors;
}
for (const rel of ['docs/referenz/stufen.md', 'docs/en/referenz/stufen.md']) {
  const { rows, problems } = docLevels(rel);
  t(`${rel}: Tabelle lesbar, Spalten von links nach rechts`, !problems.length && Object.keys(rows).length > 30, problems.join(' · ') || `${Object.keys(rows).length} Sprungmarken`);
  const unknown = Object.keys(rows).filter(a => !(a in anchorPage) && !(a in ELEMENTS));
  t(`${rel}: jede Sprungmarke ist eine Seite oder ein bekannter Teil`, !unknown.length, unknown.join(', '));
  const noRow = levelPageKeys.filter(k => !(pageAnchor(k) in rows));
  t(`${rel}: jede Seite hat ihre Zeile`, !noRow.length, noRow.length ? `fehlt: ${noRow.map(pageAnchor).join(', ')}` : '');
  const techInLevels = L.VIEW_TECH.filter(k => pageAnchor(k) in rows);
  t(`${rel}: keine Seite der Technik in den Tabellen der Stufen (§ 2)`, !techInLevels.length, techInLevels.join(', '));
  const tech = docTech(rel);
  const techMissing = [...L.VIEW_TECH.map(techAnchor), ...Object.keys(TECH_ELEMENTS)].filter(a => !tech.includes(a));
  const techUnknown = tech.filter(a => !L.VIEW_TECH.map(techAnchor).includes(a) && !(a in TECH_ELEMENTS));
  t(`${rel}: § 4 Technik nennt jede Seite aus VIEW_TECH und jeden Teil, nichts sonst`, !techMissing.length && !techUnknown.length && tech.length === new Set(tech).size,
    [...techMissing.map(a => `fehlt ${a}`), ...techUnknown.map(a => `unbekannt ${a}`)].join(' · ') || `${tech.length} Sprungmarken`);
  const wrongPage = levelPageKeys.filter(k => rows[pageAnchor(k)] && rows[pageAnchor(k)] !== L.viewLevel(k));
  t(`${rel}: jede Seite mit der Stufe aus VIEW_LEVEL`, !wrongPage.length, wrongPage.map(k => `${k}: Doku ${rows[pageAnchor(k)]}, Code ${L.viewLevel(k)}`).join(' · '));
  const wrongEl = [];
  for (const [a, { page, at }] of Object.entries(ELEMENTS)) {
    if (!(a in rows)) { wrongEl.push(`${a} fehlt in der Doku`); continue; }
    for (const [file, rx] of at) {
      const m = rx.exec(src(file));
      if (!m) { wrongEl.push(`${a}: Marke ${rx} nicht in ${file}`); continue; }
      const code = maxLevel(m[1] || 'beginner', L.viewLevel(page));
      if (code !== rows[a]) wrongEl.push(`${a}: Doku ${rows[a]}, Code ${code} (${file})`);
    }
  }
  t(`${rel}: Teile von Seiten mit der Stufe aus dem Code`, !wrongEl.length, wrongEl.join(' · '));
  // Teile der Technik: Marke im Quelltext (`data-tech` bzw. `tech: true`, keine Stufe), Seite für alle oder Technik
  const wrongTech = [];
  for (const [a, { page, at }] of Object.entries(TECH_ELEMENTS)) {
    for (const [file, rx] of at) if (!rx.test(src(file))) wrongTech.push(`${a}: Marke ${rx} nicht in ${file}`);
    if (!L.VIEW_TECH.includes(page) && L.viewLevel(page) !== 'beginner') wrongTech.push(`${a}: Seite ${page} hängt an einer Stufe`);
  }
  t(`${rel}: Teile der Technik tragen den Schalter im Code`, !wrongTech.length, wrongTech.join(' · '));
}
t('§ 4 Technik: Deutsch und Englisch mit denselben Sprungmarken',
  JSON.stringify(docTech('docs/referenz/stufen.md')) === JSON.stringify(docTech('docs/en/referenz/stufen.md')));
// v3.13.0 — ansichten.md wiederholt die Stufen der Seiten in einer Tabelle („ab Stufe | Seiten | …“). Sie widersprach
// seit dem Umbau v3.12 dem Code, ohne dass ein Test es sah. Jetzt: jeder Name in der Spalte „Seiten“ ist der Name der
// Seite im Katalog (Lektion 102: Wege gegen den Katalog prüfen) und steht in der Zeile ihrer Stufe, jede genannte
// Seite genau einmal.
{
  const catOf = (lang) => JSON.parse(src(`public/locales/${lang}.json`));
  const get = (c, k) => k.split('.').reduce((o, p) => o?.[p], c);
  // Seite → [Bereich vor „→“ ('' = keiner nötig), Katalogschlüssel des Namens]; Namen, die kein Katalogeintrag sind, als Anfang
  const NAMES = {
    dashboard: ['', 'nav.dashboard'], todo: ['', 'nav.todo'], 'readings-entry': ['', 'nav.readings'], inbox: ['', 'nav.inbox'],
    documents: ['', 'nav.documents'],   // v3.15.0 (#124) — die Seite „Dokumente“ steht in der Tabelle wie jede andere
    'contracts-overview': ['', 'nav.contracts'], 'contracts-past': ['', 'nav.contractsPast'], flexibility: ['', 'nav.flexibility'],
    report: ['', 'nav.report'], help: ['', 'nav.help'], tariffs: ['', 'nav.tariffs'], 'bill-check': ['', 'nav.billCheck'],
    tenancy: ['', 'nav.tenancy'], analysis: ['', 'nav.analysis'], figures: ['', 'nav.figures'],
    temperatures: ['connections', 'nav.weather'],
    ...Object.fromEntries(settingsPages.map(p => [`settings:${p}`, ['settings', `settings.page.${p}.title`]])),
    ...Object.fromEntries(['reading', 'calendar', 'homeassistant', 'ai', 'keys', 'evcc', 'homenet'].map(p => [`connections:${p}`, ['connections', `connections.${p}.title`]])),
  };
  const ALIASES = { de: { utility: 'Verbrauch je Art', forecast: 'Prognose-Werkstatt', household: 'Haushalt mit allen vier Seiten' },
    en: { utility: 'Consumption per utility', forecast: 'Forecast workshop', household: 'Household with all four pages' } };
  // v3.15.0 (#104) — Zeile „Technik und Anbindungen“: die Seiten aus VIEW_TECH (Name der Zeile wie im Text der Doku)
  const TECH_ROW = { de: 'Technik und Anbindungen', en: 'Technology and connections' };
  const levelMatches = (key, level) => (level === 'tech' ? L.VIEW_TECH.includes(key) : !L.VIEW_TECH.includes(key) && L.viewLevel(key) === level);
  for (const [lang, rel, head] of [['de', 'docs/referenz/ansichten.md', '| ab Stufe | Seiten |'], ['en', 'docs/en/referenz/ansichten.md', '| From level | Pages |']]) {
    const c = catOf(lang);
    const area = { settings: get(c, 'nav.settings'), connections: get(c, 'nav.connections') };
    const levelOf = { ...Object.fromEntries(L.LEVELS.map(l => [get(c, `level.${l}`), l])), [TECH_ROW[lang]]: 'tech' };
    const lines = src(rel).split('\n');
    const at = lines.findIndex(l => l.startsWith(head));
    const found = {}, bad = [];
    for (const line of lines.slice(at + 2)) {
      if (!line.startsWith('| ')) break;
      const [lvlName, pages] = line.split('|').slice(1, 3).map(s => s.trim());
      const level = levelOf[lvlName];
      if (!level) { bad.push(`unbekannte Stufe „${lvlName}“`); continue; }
      for (const seg of pages.replace(/\([^)]*\)/g, '').split(';')) {
        const [pre, list] = seg.includes('→') ? seg.split('→').map(s => s.trim()) : ['', seg];
        for (const item of list.split(',').map(s => s.trim()).filter(Boolean)) {
          const key = Object.entries(ALIASES[lang]).find(([, a]) => item === a)?.[0]
            ?? Object.entries(NAMES).find(([, [want, k]]) => {
              const name = get(c, k);
              const inArea = want ? pre === area[want] : pre !== area.settings && pre !== area.connections;
              return inArea && (item === name || item.startsWith(name + ' '));
            })?.[0];
          if (!key) { bad.push(`„${pre ? pre + ' → ' : ''}${item}“ ist kein Seitenname aus dem Katalog`); continue; }
          (found[key] ||= []).push(level);
          if (!levelMatches(key, level)) bad.push(`${key}: Doku ${level}, Code ${L.VIEW_TECH.includes(key) ? 'tech' : L.viewLevel(key)}`);
        }
      }
    }
    const twice = Object.entries(found).filter(([, ls]) => ls.length > 1).map(([k]) => k);
    const missing = Object.keys(NAMES).filter(k => !found[k]);
    t(`${rel}: Tabelle „ab Stufe“ nennt jede Seite in der Zeile ihrer Stufe (Namen aus dem Katalog)`, at > 0 && !bad.length && !twice.length && !missing.length,
      [...bad, ...twice.map(k => `${k} doppelt`), ...missing.map(k => `${k} fehlt`)].join(' · ') || `${Object.keys(found).length} Seiten`);

    // §11: je Seite der Einstellungen, des Haushalts und der Verbindungen eine Zeile „Bereich → Seite | … | Stufe“
    const head11 = lang === 'de' ? '| Seite | Inhalt | ab Stufe |' : '| Page | Contents | From level |';
    const at11 = lines.findIndex(l => l.startsWith(head11));
    const pages11 = {
      ...Object.fromEntries(Object.entries(NAMES).filter(([, [want]]) => want).map(([k, [want, ck]]) => [`${area[want]} → ${get(c, ck)}`, k])),
      ...Object.fromEntries(householdPages.map(p => [`${get(c, 'nav.household')} → ${get(c, `household.${p}.tab`)}`, `household:${p}`])),
    };
    const seen = new Set(), bad11 = [];
    for (const line of lines.slice(at11 + 2)) {
      if (!line.startsWith('| ')) break;
      const cells = line.split('|').slice(1, -1).map(s => s.trim());
      const key = pages11[cells[0]];
      const level = levelOf[cells[cells.length - 1].split(/[;,]/)[0].trim()];
      if (!key) { bad11.push(`„${cells[0]}“ ist keine Seite (Namen aus dem Katalog)`); continue; }
      seen.add(key);
      if (!levelMatches(key, level)) bad11.push(`${key}: Doku ${level}, Code ${L.VIEW_TECH.includes(key) ? 'tech' : L.viewLevel(key)}`);
    }
    const missing11 = Object.values(pages11).filter(k => !seen.has(k));
    t(`${rel} §11: jede Seite von Einstellungen, Haushalt und Verbindungen mit der Stufe aus dem Code`, at11 > 0 && !bad11.length && !missing11.length,
      [...bad11, ...missing11.map(k => `${k} fehlt`)].join(' · ') || `${seen.size} Seiten`);
  }
}

const de = docLevels('docs/referenz/stufen.md').rows, en = docLevels('docs/en/referenz/stufen.md').rows;
t('Funktionstabelle: Deutsch und Englisch mit denselben Sprungmarken und Stufen',
  JSON.stringify(Object.entries(de).sort()) === JSON.stringify(Object.entries(en).sort()));
const docsJs = src('public/js/lib/docs.js');
t('Handbuch-Verweis „levels“ auf die Funktionstabelle (Einstellungen, Assistent)', /levels:\s*\['docs\/referenz\/stufen\.md',\s*'docs\/en\/referenz\/stufen\.md'\]/.test(docsJs)
  && /docUrl\('levels'\)/.test(src('public/js/views/settings-access.js')) && /docUrl\('levels'\)/.test(src('public/js/components/setup-wizard.js')));
t('Einstieg verlinkt die Funktionstabelle', /\.\.\/referenz\/stufen\.md/.test(src('docs/einstieg/einrichtung.md')) && /\.\.\/referenz\/stufen\.md/.test(src('docs/en/einstieg/einrichtung.md')));

// Vorschlag aus dem Haushalt
const utils = [{ key: 'strom', accounting_kind: 'consumption' }, { key: 'pv_erzeugung', accounting_kind: 'generation' },
  { key: 'pv_einspeisung', accounting_kind: 'feed_in' }, { key: 'waerme', accounting_kind: 'consumption' }, { key: 'gas', accounting_kind: 'consumption' }];
const mieterin = [{ utility: 'strom', role: null }];
const eigenheim = [{ utility: 'strom', role: null }, { utility: 'strom', role: 'ev_charger', is_sub_meter: true }, { utility: 'pv_erzeugung' },
  { utility: 'strom', role: 'battery_charge' }, { utility: 'waerme', role: 'heat_pump_output' }];
t('Vorschlag: Mieterin nur mit Strom — kein Anlass', L.suggestReasons('beginner', mieterin, { utilities: utils }).length === 0);
const rs = L.suggestReasons('beginner', eigenheim, { utilities: utils });
t('Vorschlag: Einsteiger mit PV, Speicher, Wärmepumpe und Wallbox → Anlässe für „Erfahren“',
  ['pv', 'battery', 'heatPump', 'wallbox'].every(r => rs.includes(r)) && rs.indexOf('pv') === 0, rs.join(','));
t('Vorschlag: PV über die Abrechnungsart, nicht über den Namen',
  L.suggestReasons('beginner', [{ utility: 'pv_erzeugung' }], { utilities: [{ key: 'pv_erzeugung', accounting_kind: 'consumption' }] }).length === 0
  && L.suggestReasons('beginner', [{ utility: 'solar' }], { utilities: [{ key: 'solar', accounting_kind: 'feed_in' }] }).join() === 'pv');
t('Vorschlag: nur aktive Verbrauchsarten zählen',
  L.suggestReasons('beginner', [{ utility: 'gas', role: 'ev_charger', is_sub_meter: true }, { utility: 'gas', external_id: 'x' }, { utility: 'gas' }],
    { utilities: [{ key: 'strom' }] }).length === 0);
t('Vorschlag: Erfahren → Experte nur mit Viertelstundenwerten',
  L.suggestReasons('advanced', eigenheim, { utilities: utils }).length === 0
  && L.suggestReasons('advanced', eigenheim, { utilities: utils, intervals: 2 }).join() === 'quarterHours');
t('Vorschlag: Experte bekommt keinen', L.suggestReasons('expert', eigenheim, { utilities: utils, intervals: 2 }).length === 0);
t('Vorschlag: jeder Anlass hat einen Text in jeder Sprache',
  Object.values(L.SUGGEST_REASONS).flat().every(r => ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'].every(l => {
    const c = JSON.parse(src(`public/locales/${l}.json`)); return !!c.level?.reason?.[r];
  })));
L.applyLevel('beginner');
localStorage.removeItem('et-level-hints');
t('gezeigt = nicht noch einmal (je Stufe)', !L.isDismissed('pv') && (L.markShown(['pv', 'wallbox']), L.isDismissed('pv') && L.isDismissed('wallbox'))
  && (L.applyLevel('advanced'), !L.isDismissed('pv')));

// ── v3.4.0 (F1024) — Hinweise › Erledigt ────────────────────────────────
console.log('Erledigt mit Verlauf');
t('Tab „Verlauf“ ab Einsteiger (Freigabe v3.12.0)', allowed('beginner', 'activity'));
L.applyLevel('beginner');
const hintsB = sectionPages('todo').map(p => p.view);
L.applyLevel('advanced');
t('… Zu tun: dieselben Reiter in jeder Stufe', hintsB.join() === 'todo,reminders,activity', hintsB.join());
const A = await import(`${JS}/lib/activity.js`);
const entry = { title_key: 'calendar.event.cancelBy', params: { label: 'Strom', provider: 'Testwerk' }, title: 'alt' };
t('Titel in der Sprache der Oberfläche (title_key), nicht die Momentaufnahme', A.entryTitle(entry).includes('Kündigung') && !A.entryTitle(entry).includes('alt'));
t('… ohne Schlüssel die Momentaufnahme', A.entryTitle({ title: 'Empfehlung X' }) === 'Empfehlung X');
t('Grund mit Datum in Landesschreibweise',
  A.reasonText({ key: 'activity.reason.successor', params: { provider: 'Neuwerk', date: '2027-01-01' } }).includes('01.01.2027'));
t('wer: Person, ehemalige Person, Schlüssel, Integration, ohne Anmeldung niemand',
  A.byText({ type: 'person', id: 'u1', name: 'Anna' }) === 'Anna' && A.byText({ type: 'person', former: true }) !== ''
  && A.byText({ type: 'key', name: 'Skript' }).includes('Skript') && A.byText({ type: 'integration', name: 'home_assistant' }) === 'Home Assistant'
  && A.byText(null) === '');
t('Bereiche: jede Agenda-Art hat einen', ['reminder', 'cancel_by', 'term_end', 'price_increase', 'tank_reorder', 'reading_due',
  'tenancy_statement_due', 'objection_deadline', 'co2_claim_deadline', 'contract', 'recommendation'].every(k => A.AREA_KEYS.includes(A.AREAS[k])));
t('Personen im Verlauf (für den Filter)', A.personsIn([{ by: { type: 'person', id: 'u2', name: 'Ben' } }, { by: { type: 'person', id: 'u1', name: 'Anna' } },
  { by: null }, { by: { type: 'person', former: true } }]).map(p => p.name).join() === 'Anna,Ben');

// ── Schaubilder ─────────────────────────────────────────────────────────
console.log('Schaubilder');
const money = moneyHtml({
  balance_path: [{ ym: '2026-01', paid: 100, cost: 90 }, { ym: '2026-12', paid: 1200, cost: 1000 }],
  advance_paid: 5000, energy_cost_to_date: 600, base_to_date: 150, bonus_to_date: 0, projected_end_balance: -200,
});
t('Geld: letzter Punkt des Abrechnungszeitraums, nicht die Abschläge der Laufzeit',
  money.includes('1.200,00') && money.includes('1.000,00') && !money.includes('5.000'));
t('Geld: Prognose in Worten (E79: „zu viel gezahlt“)', /zu viel gezahlt/.test(money));
t('Geld: ohne Saldo-Verlauf kein Bild', moneyHtml({ projected_end_balance: 0 }) === '');

const month = (y, m, kwh, hdd) => ({ ym: `${y}-${String(m).padStart(2, '0')}`, kwh, hdd, heat_adjusted: kwh * 1.02 });
const twoYears = [];
for (let m = 1; m <= 12; m++) twoYears.push(month(2025, m, 1000, 300));
for (let m = 1; m <= 12; m++) twoYears.push(month(2026, m, 900, 330));
const weather = weatherHtml(twoYears);
t('Wetter: Bild mit Vorjahr', weather.includes('ex-weather'));
t('Wetter: kälter und weniger verbraucht → bereinigt weniger', /ex-badge--less/.test(weather));
// Vorjahr vollständig, dieses Jahr nur vier Monate mit bereinigtem Wert → vier Paare
const fewAdjusted = twoYears.map((r, i) => (i < 12 || i >= 20 ? r : { ...r, heat_adjusted: null }));
t('Wetter: unter sechs Monaten mit bereinigtem Wert kein Bild', weatherHtml(fewAdjusted) === '');
const sixAdjusted = twoYears.map((r, i) => (i < 12 || i >= 18 ? r : { ...r, heat_adjusted: null }));
t('Wetter: ab sechs Monaten ein Bild', weatherHtml(sixAdjusted).includes('ex-weather'));
// v3.7.0 (Nachlauf, V3) — Gütesperre nicht bestanden: keine bereinigte Aussage, wie im Jahresbericht
{
  const poor = weatherHtml(twoYears, { quality: { model_quality: 'poor', ratio: 0.36 } });
  t('Wetter: Gütesperre fällt — „lässt sich nicht belegen“ statt „wirklich weniger verbraucht“',
    /lässt sich nicht belegen: Das Heizmodell passt schlecht/.test(poor) && !/Du hast wirklich (weniger|mehr) verbraucht|Witterungsbereinigt|witterungsbereinigt [−+-]/.test(poor)
    && /bereinigt: nicht belegbar/.test(poor) && !/ex-badge--less/.test(poor), poor.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').slice(0, 300));
  t('Wetter: bestandene Gütesperre wie bisher', /wirklich weniger verbraucht/.test(weatherHtml(twoYears, { quality: { model_quality: 'good', ratio: 0.05 } })));
}

// v3.4.0 (F1026) — Energiefluss: eine Jahreszeile reicht (Druckansicht), die
// ganze Antwort schaltet Jahr und Monat; Einzelprüfungen in explainer.test.mjs
const pvYear = { year: 2025, erzeugung_kwh: 6500, einspeisung_kwh: 4200, eigenverbrauch_kwh: 2300, bezug_kwh: 3800 };
const energy = energyHtml(pvYear);
t('Energie: Bild aus einer Jahreszeile', energy.includes('ex-energy') && energy.includes('Sonne') && !energy.includes('ef-period'));
t('Energie: Autarkie aus dem Fluss (ohne Speicher wie bisher)', energy.includes('38') && /Autarkie: 38/.test(energy));
t('Energie: mit Monaten umschaltbar', energyHtml({ yearly: [pvYear], monthly: [{ ym: '2025-06', year: 2025, flow: null }, { ym: '2025-07', year: 2025, erzeugung_kwh: 900, einspeisung_kwh: 600, bezug_kwh: 200 }] }).includes('data-ef-scope="month"'));
t('Energie: ohne Erzeugung kein Bild', energyHtml({ year: 2025, erzeugung_kwh: 0, bezug_kwh: 3000 }) === '');

const running = timelineHtml({ start: '2024-01-01', is_open_ended: true }, '2026-10-09');
t('Zeitstrahl: weiterlaufender Vertrag ohne Frist', running.includes('läuft weiter'));
const fixed = timelineHtml({ start: '2025-01-01', end: '2026-12-31', cancel_by: '2026-11-30' }, '2026-10-09');
t('Zeitstrahl: Kündigen bis', fixed.includes('ex-mark--cancel') && fixed.includes('30.11.2026'));

console.log(`\nlevels.test: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
