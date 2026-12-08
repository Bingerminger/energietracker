// =====================================================================
// v3.14.0 (Onboarding O8) — Prozesskarte: eine Quelle für Assistent, Hilfe, Doku und Projektseite.
//
//   node tests/onboarding-map.test.mjs
//
// Teil A ohne DOM (lib/onboarding-map.js): Jede Station hat ihre Frage, jede Antwort einen Satz Auswirkung, jede Station
//   eine Erklärung hinter ⓘ; jeder Unterprozess (U-D … U-R) seinen Satz und Ausgänge mit benanntem Ziel; Lebenszyklus mit
//   den Zuständen des Servers, drei Stufen, Vernetzung (jede Datei liest, was die Karte behauptet); alle Texte in allen
//   sieben Sprachen, ohne offenen Platzhalter.
// Teil B Bilder (lib/onboarding-map-svg.js): jedes Stück der Karte steht im Bild (data-node, data-edge), breit 760 und
//   schmal 320, keine Zeile über den Rand (sieben Sprachen, geschätzt wie wrapText), „Du bist hier“ genau einmal; die
//   Dateien für Doku und Projektseite kommen aus derselben Quelle (tools/build-onboarding-map.mjs --check).
// Teil C mit JSDOM und erfundenen Antworten: Hilfe „So richtest du ein“ (#/help/map) mit „Du bist hier“ je Zustand des
//   Hauses, Stationen zum Aufklappen (Frage, Auswirkung, ⓘ), Unterkarten verlinkt, „Wo bin ich?“ aus dem Hauszustand.
// Dass der Assistent dieselben Fragen und Sätze zeigt: tests/setup-wizard.test.mjs („Karte gleich Code“). Layout im
// Browser (320, 375, 1280 px; fr, de, nl): tests/onboarding-path-layout.test.mjs (P4).
// =====================================================================
import { createRequire } from 'node:module';
import { existsSync, readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const JS = (p) => pathToFileURL(join(ROOT, 'public/js', p)).href;

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
};
process.on('unhandledRejection', (e) => { console.log('  (unbehandelt)', e?.message || e); });

const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];
const cat = Object.fromEntries(LANGS.map(l => [l, JSON.parse(readFileSync(join(ROOT, 'public/locales', `${l}.json`), 'utf8'))]));
const val = (l, k) => k.split('.').reduce((o, p) => o?.[p], cat[l]);
const trOf = (l) => (k, params) => {
  let s = val(l, k);
  if (typeof s !== 'string') throw new Error(`${l}: ${k} fehlt`);
  for (const [n, v] of Object.entries(params || {})) s = s.replaceAll(`{${n}}`, String(v));
  return s;
};

// ── Teil A: Karte ────────────────────────────────────────────────────
console.log('Teil A — Karte');
const M = await import(JS('lib/onboarding-map.js'));
const H = await import(JS('lib/household-state.js'));
{
  const asked = Object.entries(M.STEPS).filter(([, a]) => a.questionKey);
  t('jeder Schritt jeder Station hat Frage, Antworten und Erklärung', Object.keys(M.STEPS).length === 9 && asked.length === 9
    && asked.every(([, a]) => a.answers.length > 0 && a.info.length > 0), Object.keys(M.STEPS).filter(k => !M.STEPS[k].questionKey).join());
  t('jede Antwort hat einen Namen und einen Satz Auswirkung', asked.every(([, a]) => a.answers.every(x => x.id && x.labelKey && x.effect)));
  t('jede Station hat mindestens eine Frage und eine Erklärung hinter ⓘ', M.STATIONS.every(s => s.steps.some(st => M.STEPS[st].questionKey && M.STEPS[st].info.length)));
  t('Antworten der Daten wie die Ausgänge von U-D (einmalig und laufend, dieselben IDs)', ['source', 'values'].every(st =>
    M.STEPS[st].answers.map(a => a.id).join() === M.SUBPROCESSES.find(p => p.id === 'U-D').exits.filter(x => x.step === st).map(x => x.answer).join()));
  t('acht Unterprozesse, U-R dazu (Rollen), jeder mit einem Satz', M.SUBPROCESSES.map(p => p.id).join() === 'U-D,U-A,U-L,U-N,U-M,U-X,U-V,U-R'
    && M.SUBPROCESSES.every(p => p.text));
  const exits = [...M.BRANCHES.map(b => b.to), ...M.SUBPROCESSES.flatMap(p => [...p.exits.map(x => x.to), ...p.from])];
  t('jedes Ziel und jeder Eingang hat einen Namen (Route, Station, Frage, Unterprozess)', exits.every(to => M.targetName(to)),
    exits.filter(to => !M.targetName(to)).map(to => JSON.stringify(to)).join(' '));
  const routes = [...new Set(exits.filter(to => to.route).map(to => M.routePath(to.route)))];
  t('jede Route der Karte steht in ROUTE_NAMES und ROUTE_NAMES nur mit benutzten', routes.every(r => M.ROUTE_NAMES[r])
    && Object.keys(M.ROUTE_NAMES).every(r => routes.includes(r)), routes.filter(r => !M.ROUTE_NAMES[r]).join() || Object.keys(M.ROUTE_NAMES).filter(r => !routes.includes(r)).join());
  t('„Du bist hier“ kennt jeden Zustand des Hauses (HS_STATES) und zeigt auf ein Stück der Hauptkarte',
    Object.keys(M.HERE).join() === H.HS_STATES.join() && Object.values(M.HERE).every(p => (p.station && M.stationById(p.station)) || M.SUBPROCESSES.some(x => x.id === p.sub)));
  t('Lebenszyklus: dieselben fünf Zustände wie der Server, Übergänge zwischen ihnen, eine Regel', M.LIFECYCLE.states.map(s => s.id).join() === H.HS_STATES.join()
    && M.LIFECYCLE.transitions.every(e => H.HS_STATES.includes(e.from) && H.HS_STATES.includes(e.to)) && !!M.LIFECYCLE.rule);
  t('… jeder Zustand ist erreichbar und jeder (außer „Eingerichtet“) hat einen Ausgang', H.HS_STATES.every(s => s === 'new' || M.LIFECYCLE.transitions.some(e => e.to === s && e.from !== s))
    && H.HS_STATES.every(s => M.LIFECYCLE.transitions.some(e => e.from === s)));
  t('drei Stufen: 1 und 2 in der Demo und der App, 3 nur in der App (kein Server in der Demo)', M.TRY_STAGES.map(s => `${s.n}:${s.where.join('+')}`).join() === '1:demo+app,2:demo+app,3:app'
    && M.TRY_STAGES.every(s => M.targetName(s.to)));
  // Vernetzung: jede Datei liest, was die Karte von ihr behauptet
  const bad = M.NETWORK.readers.filter(r => {
    const p = join(ROOT, r.file);
    if (!existsSync(p)) return true;
    const src = readFileSync(p, 'utf8');
    return (r.reads.includes('map') && !/onboarding-map(\.js|-svg\.js)/.test(src)) || (r.reads.includes('state') && !/household_state/.test(src));
  });
  t('Vernetzung: jeder Leser liest, was die Karte sagt (Import der Karte, household_state)', bad.length === 0 && M.NETWORK.readers.length >= 6, bad.map(r => r.id).join());

  // alle Texte in allen Sprachen, kein offener Platzhalter
  const refs = [
    ...asked.flatMap(([, a]) => [a.questionKey, ...a.info, ...a.answers.flatMap(x => [x.labelKey, x.effect])]),
    // v3.14.0 — Unterfragen im selben Schritt (Quelle der Heizwärme)
    ...asked.flatMap(([, a]) => (a.more || []).flatMap(m => [m.questionKey, m.whenText, ...m.info, ...m.answers.flatMap(x => [x.labelKey, x.effect])])),
    ...M.SUBPROCESSES.flatMap(p => [p.titleKey, p.text, ...p.exits.map(x => x.labelKey)]),
    ...[...M.BRANCHES.map(b => b.to), ...M.SUBPROCESSES.flatMap(p => [...p.exits.map(x => x.to), ...p.from])].map(M.targetName),
    ...M.LIFECYCLE.states.flatMap(s => [s.title, s.shows]), ...M.LIFECYCLE.transitions.map(e => e.label), M.LIFECYCLE.rule,
    ...M.TRY_STAGES.flatMap(s => [s.titleKey, s.textKey]), ...M.NETWORK.sources.map(s => s.titleKey), ...M.NETWORK.readers.map(r => r.titleKey),
    'onboarding.map.stages.demo', { key: 'onboarding.map.stages.app', params: { other: 'householdState.otherDemo' } },
    { key: 'onboarding.map.atEnd', params: { apply: 'setup.apply' } }, { key: 'onboarding.map.where', params: { place: 'setup.station.data' } },
    { key: 'onboarding.map.toList', params: { list: 'help.setup.title' } }, { key: 'onboarding.map.figure', params: { name: 'onboarding.map.main' } },
    'onboarding.map.title', 'onboarding.map.subtitle', 'onboarding.map.helpText', 'onboarding.map.open', 'onboarding.map.start', 'onboarding.map.main',
    'onboarding.map.question', 'onboarding.map.answers', 'onboarding.map.subs', 'onboarding.map.always', 'onboarding.map.from',
    'onboarding.map.life.lead', 'onboarding.map.stages.title', 'onboarding.map.net.title', 'onboarding.map.net.lead',
  ];
  const missing = [], open = [];
  for (const l of LANGS) {
    const tr = (k, p) => { const s = val(l, k); if (typeof s !== 'string') { missing.push(`${l}:${k}`); return ''; } return trOf(l)(k, p); };
    for (const r of refs) { const s = M.mapText(r, tr); if (/\{[a-z]+\}/i.test(s)) open.push(`${l}: ${s.slice(0, 50)}`); }
  }
  t('alle Texte der Karte in allen sieben Sprachen', refs.length > 120 && missing.length === 0, [...new Set(missing)].slice(0, 6).join(', '));
  t('… ohne offenen Platzhalter (jeder Parameter der Kataloge wird gesetzt)', open.length === 0, open.slice(0, 4).join(' | '));
  t('mapText: Weg mit „ → “, Parameter als Schlüssel oder Zeichen', M.mapText(['nav.settings', 'settings.page.data.title'], trOf('de')) === 'Einstellungen → Daten und Sicherung'
    && M.mapText({ key: 'onboarding.chip', params: { done: { raw: 'n' }, total: { raw: 'm' } } }, trOf('de')) === 'Einrichtung n von m');
  t('Karte bleibt reine Daten (keine Importe)', !/^\s*import\s/m.test(readFileSync(join(ROOT, 'public/js/lib/onboarding-map.js'), 'utf8')));
}

// ── Teil B: Bilder ───────────────────────────────────────────────────
console.log('Teil B — Bilder');
const S = await import(JS('lib/onboarding-map-svg.js'));
{
  const nodes = (svg) => [...svg.matchAll(/data-node="([^"]+)"/g)].map(m => m[1]);
  const edges = (svg) => [...svg.matchAll(/data-edge="([^"]+)"/g)].map(m => m[1]);
  const flat = (svg) => svg.replace(/<\/tspan><tspan[^>]*>/g, ' ');
  const box = (svg) => svg.match(/viewBox="0 0 (\d+) (\d+)"/)?.slice(1).map(Number) || [0, 0];
  // Zeilen über den Rand: jede Zeile (tspan) mit ihrer geschätzten Breite (wie wrapText, fett 0,58 em, sonst 0,54 em)
  const overflow = (svg) => {
    const [w] = box(svg);
    const out = [];
    for (const m of svg.matchAll(/<text class="([^"]+)" font-size="([\d.]+)" text-anchor="(\w+)">(.*?)<\/text>/g)) {
      const bold = /ill-name|ill-zone-label|ill-here-label/.test(m[1]);
      for (const s of m[4].matchAll(/<tspan x="([\d.]+)" y="[\d.]+">(.*?)<\/tspan>/g)) {
        const text = s[2].replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"');
        const width = text.length * Number(m[2]) * (bold ? 0.58 : 0.54);
        const x = Number(s[1]), left = m[3] === 'middle' ? x - width / 2 : x, right = m[3] === 'middle' ? x + width / 2 : x + width;
        // ein einzelnes langes Wort darf wrapText nicht teilen: dann zählt nur das Bild, nicht der Kasten
        if (left < -1 || right > w + 1) out.push(`${text} (${Math.round(left)}–${Math.round(right)} von ${w})`);
      }
    }
    return out;
  };
  const wide = [], narrow = [], over = [];
  for (const l of LANGS) {
    const tr = trOf(l);
    for (const [fig, draw] of Object.entries(S.MAP_FIGURES)) {
      for (const variant of ['wide', 'narrow']) {
        const svg = draw({ variant, tr });
        const [w] = box(svg);
        (variant === 'wide' ? wide : narrow).push(w);
        for (const o of overflow(svg)) over.push(`${l}/${fig}/${variant}: ${o}`);
      }
    }
  }
  t('jedes Bild breit 760 und schmal 320 (Hauptkarte, je Unterprozess eine, Lebenszyklus, Stufen, Vernetzung; sieben Sprachen)', Object.keys(S.MAP_FIGURES).length === 4 + M.SUBPROCESSES.length
    && wide.every(w => w === 760) && narrow.every(w => w === 320), `${wide.length}/${narrow.length}`);
  t('keine Zeile ragt über den Rand (sieben Sprachen, beide Fassungen)', over.length === 0, over.slice(0, 4).join(' | '));

  const tr = trOf('de');
  for (const variant of ['wide', 'narrow']) {
    const main = S.mainMapSvg({ variant, tr });
    const n = nodes(main);
    t(`Hauptkarte (${variant}): Erster Aufruf, sechs Stationen, jeder Unterprozess`, n.includes('start') && M.STATIONS.every(s => n.includes(`station:${s.id}`))
      && M.SUBPROCESSES.filter(p => !p.station).every(p => n.includes(`sub:${p.id}`)), n.join());
    const e = edges(main);
    t(`… Pfeile: von Station zu Station, „erst ansehen“ in den Beispielhaushalt, zurück zu „Daten“, nach „Fertig“ die Liste`,
      M.STATIONS.slice(1).every(s => e.includes(`station:${s.id}`)) && e.includes('branch:see') && e.includes('back:U-A:mine') && e.includes('after:U-L'), e.join());
    t(`… die kleinen Abzweige stehen an ihrer Station („Sicherung einspielen“, „Leer anfangen“)`,
      flat(main).includes(tr('start.restore')) && flat(main).includes(tr('start.empty.title')));
    t(`… ohne „Du bist hier“ keine Markierung`, !main.includes('ill-here') && !main.includes(tr('onboarding.here')));
    const at = S.mainMapSvg({ variant, tr, here: { station: 'data' } });
    t(`… „Du bist hier“ an „Daten“: genau eine Fläche, die Zeile im selben Knoten`, (at.match(/class="ill-here"/g) || []).length === 1
      && /data-node="station:data"><rect class="ill-here"/.test(at) && (at.match(/>Du bist hier</g) || []).length === 1);
    const sub = S.mainMapSvg({ variant, tr, here: { sub: 'U-L' } });
    t(`… „Du bist hier“ an der Liste „Erste Schritte“`, /data-node="sub:U-L"><rect class="ill-here"/.test(sub));
    for (const sp of M.SUBPROCESSES) {
      const svg = S.subMapSvg(sp.id, { variant, tr });
      const ex = edges(svg);
      if (!sp.exits.every(x => ex.includes(`exit:${sp.id}:${x.id}`)) || !svg.includes(tr(sp.titleKey).replace(/&/g, '&amp;'))) t(`Unterkarte ${sp.id} (${variant}): jeder Ausgang im Bild`, false, ex.join());
    }
    t(`Unterkarten (${variant}): jeder Ausgang jedes Unterprozesses als Pfeil, mit Ziel`, true);
    const life = S.lifecycleSvg({ variant, tr, here: 'ready' });
    t(`Lebenszyklus (${variant}): alle Zustände und Übergänge, „Du bist hier“ bei „Eingerichtet“`, H.HS_STATES.every(s => nodes(life).includes(`state:${s}`))
      && M.LIFECYCLE.transitions.every(x => edges(life).includes(x.id)) && /data-node="state:ready"><rect class="ill-here"/.test(life));
    const stages = S.stagesSvg({ variant, tr });
    t(`Drei Stufen (${variant}): in dieser Reihenfolge, mit Pfeilen`, nodes(stages).join() === 'stage:play,stage:context,stage:mine' && edges(stages).join() === 'stage:context,stage:mine');
    const net = S.networkSvg({ variant, tr });
    t(`Vernetzung (${variant}): jede Verbindung Quelle → Leser`, M.NETWORK.readers.every(r => r.reads.every(id => edges(net).includes(`${id}:${r.id}`))));
  }
  const svgEn = S.mainMapSvg({ tr: trOf('en') });
  t('Bild mit Titel aus dem Katalog (role="img")', /role="img" aria-label="Map: The way in six stations"/.test(svgEn));

  // Doku und Projektseite: dieselben Bilder aus derselben Quelle
  const run = spawnSync('node', [join(ROOT, 'tools/build-onboarding-map.mjs'), '--check'], { cwd: ROOT, encoding: 'utf8' });
  t('Doku, Bilder und Projektseite passen zur Karte (tools/build-onboarding-map.mjs --check)', run.status === 0, (run.stdout || '').split('\n').filter(x => /veraltet|überzählig/.test(x)).slice(0, 3).join(' | ') || run.stderr?.slice(0, 200));
  const ci = readFileSync(join(ROOT, '.github/workflows/ci.yml'), 'utf8');
  t('… und die CI prüft beides (diese Suite, das Werkzeug mit --check)', /^\s+node tests\/onboarding-map\.test\.mjs$/m.test(ci) && /^\s+node tools\/build-onboarding-map\.mjs --check$/m.test(ci));
  const page = readFileSync(join(ROOT, 'docs/einstieg/so-richtest-du-ein.md'), 'utf8');
  t('… die Seite nennt jede Station, jede Frage und jede Auswirkung mit den Worten der App', M.STATIONS.every(s => page.includes(`### ${s.n}. ${tr(s.titleKey)}`))
    && Object.values(M.STEPS).every(a => page.includes(tr(a.questionKey)) && a.answers.every(x => page.includes(M.mapText(x.effect, tr)))));
  // v3.14.0 — auch die Unterfragen (Quelle der Heizwärme), mit wann sie kommen
  const more = Object.values(M.STEPS).flatMap(a => a.more || []);
  t('… und jede Unterfrage mit „nur bei …“ und ihren Auswirkungen', more.length > 0 && more.every(m => page.includes(`${tr(m.questionKey)} (${M.mapText(m.whenText, tr)})`)
    && m.answers.every(x => page.includes(M.mapText(x.effect, tr)))), more.map(m => m.id).join());
}

// ── Teil C: Hilfe „So richtest du ein“ ───────────────────────────────
console.log('Teil C — Hilfe (JSDOM)');
const dom = new JSDOM(`<!DOCTYPE html><html><head></head><body><div id="app"><main id="view"></main></div><div id="modal-root"></div><div id="toast-stack"></div></body></html>`,
  { url: 'http://127.0.0.1/', pretendToBeVisual: true });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'getComputedStyle', 'sessionStorage', 'localStorage', 'MutationObserver', 'KeyboardEvent', 'MouseEvent']) {
  try { global[k] = dom.window[k]; } catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}
dom.window.matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
dom.window.HTMLElement.prototype.scrollIntoView = function () {};
let hs = { state: 'new', basics_done: 0, basics_total: 4 };
const json = (data) => new Response(JSON.stringify({ success: true, data }), { status: 200, headers: { 'Content-Type': 'application/json' } });
global.fetch = dom.window.fetch = async (url) => {
  const u = String(url);
  const lm = u.match(/public\/locales\/([a-z]+)\.json$/);
  if (lm) return new Response(readFileSync(join(ROOT, 'public/locales', `${lm[1]}.json`), 'utf8'), { status: 200 });
  if (/languages\.json$/.test(u)) return new Response(readFileSync(join(ROOT, 'public/locales/languages.json'), 'utf8'), { status: 200 });
  if (/\/api\/settings$/.test(u)) return json({ language: 'de', active_utilities: [], household_state: hs });
  return json([]);
};
const tick = async (n = 20) => { for (let i = 0; i < n; i++) await new Promise(r => setTimeout(r, 0)); };
const text = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
const { initI18n, t: tt } = await import(JS('lib/i18n.js'));
await initI18n('de');
const state = await import(JS('state.js'));
const levels = await import(JS('lib/levels.js'));
const View = await import(JS('views/help-map.js'));
const view = document.getElementById('view');
const show = async (st, { params = [], query = '', draft = null } = {}) => {
  hs = st ? { state: st, basics_done: 1, basics_total: 4 } : null;
  try { if (draft) localStorage.setItem('et-setup-draft', JSON.stringify({ v: 1, ...draft })); else localStorage.removeItem('et-setup-draft'); } catch {}
  state.invalidateSettings();
  view.innerHTML = '';
  await View.render(view, params, { query: new URLSearchParams(query) });
  await tick();
};
levels.setSession({ mode: 'off', role: 'admin', authenticated: true });
{
  t('hereOf: Server vor Adresse, Adresse nur ohne Zustand, Demo immer Beispiel, Entwurf an seiner Station',
    View.hereOf({ hs: 'ready', at: 'new' }).state === 'ready' && View.hereOf({ hs: null, at: 'restored' }).state === 'restored'
    && View.hereOf({ hs: null, at: '<x>' }).state === null && View.hereOf({ demo: true, hs: 'new' }).place.sub === 'U-A'
    && View.hereOf({ hs: 'new', draft: { step: 'values' } }).place.station === 'data' && View.hereOf({ hs: 'ready', draft: { step: 'values' } }).place.sub === 'U-L');
  const here = () => view.querySelector('[data-role="map-here"] > span');
  const marked = () => [...view.querySelectorAll('[data-role="map-main-figure"] .guide-scene__wide [data-node] > rect.ill-here')].map(r => r.parentElement.dataset.node);
  const lifeMarked = () => [...view.querySelectorAll('[data-role="map-life-figure"] .guide-scene__wide [data-node] > rect.ill-here')].map(r => r.parentElement.dataset.node);
  const expect = { new: ['station:language', 'state:new', 'Sprache'], demo: ['sub:U-A', 'state:demo', 'Beispielhaushalt ansehen'],
    setup: ['sub:U-L', 'state:setup', 'Erste Schritte'], ready: ['sub:U-L', 'state:ready', 'Erste Schritte'], restored: ['sub:U-L', 'state:restored', 'Erste Schritte'] };
  for (const [st, [node, life, name]] of Object.entries(expect)) {
    await show(st);
    t(`Du bist hier (${st}): Satz, Hauptkarte und Lebenszyklus markieren genau eine Stelle`, text(here()) === `Du bist hier: ${name}.` && marked().join() === node && lifeMarked().join() === life,
      `${text(here())} · ${marked().join()} · ${lifeMarked().join()}`);
  }
  await show('restored');
  t('… wieder in Betrieb: der Knopf führt zur Liste „Wieder in Betrieb“ (wie „Wo bin ich?“ bis O8)',
    view.querySelector('[data-role="map-to-list"]')?.getAttribute('href') === '#/help?section=setup&at=restored' && text(view.querySelector('[data-role="map-to-list"]')) === 'Zur Liste „Wieder in Betrieb“');
  await show('new');
  t('… neues Haus: kein Knopf zur Liste, Station 1 offen, die übrigen zu', !view.querySelector('[data-role="map-to-list"]')
    && [...view.querySelectorAll('.map-station')].map(d => `${d.dataset.station}${d.open ? '*' : ''}`).join() === 'language*,home,look,data,level,done');
  await show('new', { draft: { step: 'values', answers: {}, path: 'setup', state: 'new' } });
  t('… neues Haus mit gemerktem Entwurf: „Du bist hier“ an dessen Station (Daten)', text(here()) === 'Du bist hier: Daten.' && marked().join() === 'station:data'
    && view.querySelector('.map-station[data-station="data"]')?.open);
  await show(null, { query: 'at=demo' });
  t('… ohne Zustand vom Server gilt der Zustand aus der Adresse', marked().join() === 'sub:U-A');
  await show(null, { query: 'at=%3Cimg%20src%3Dx%3E' });
  t('… ein unbekannter Zustand aus der Adresse zählt nicht und landet nicht im Dokument', !here() && !view.querySelector('img'));

  await show('ready');
  const st = view.querySelector('.map-station[data-station="data"]');
  t('Stationen: je Schritt die Frage und jede Antwort mit ihrer Auswirkung (aus der Karte)', [...st.querySelectorAll('.map-step')].map(s => s.dataset.step).join() === 'source,values'
    && text(st.querySelector('[data-step="values"] .map-step__q strong')) === tt('setup.values.title')
    && text(st.querySelector('[data-step="values"] [data-answer="ha"]')) === `${tt('setup.values.ha')}: ${tt('setup.effect.values.ha').replace(/\*\*/g, '')}`);
  const tg = st.querySelector('[data-step="source"] [data-info-toggle]');
  const body = document.getElementById(tg?.getAttribute('aria-controls') || '');
  t('… Erklärung hinter ⓘ, zu, bis man tippt', !!tg && tg.getAttribute('aria-expanded') === 'false' && body?.hidden && text(body).startsWith('Einmalig und laufend sind zwei Fragen'));
  tg.click();
  t('… ⓘ klappt auf', tg.getAttribute('aria-expanded') === 'true' && !body.hidden);
  t('… „Daten“ verlinkt ihre Unterkarte', st.querySelector('.map-station__subs a')?.getAttribute('href') === '#/help/map/u-d');
  // v3.14.0 — Station 2: die Unterfrage nach der Quelle der Heizwärme unter „Womit?“, mit „nur bei …“, Antworten und ⓘ
  const home = view.querySelector('.map-station[data-station="home"] [data-step="utilities"] [data-more="heatSource"]');
  t('… Station 2: unter „Womit?“ die Unterfrage „Womit wird die Wärme erzeugt?“ (nur bei Heizwärme) mit Antworten und ⓘ',
    !!home && text(home.querySelector('.map-step__q strong')) === tt('setup.heatSource.title') && /Heizwärme/.test(text(home.querySelector('[data-role="map-more-when"]')))
    && [...home.querySelectorAll('[data-answer]')].map(li => li.dataset.answer).join() === 'known,unknown' && !!home.querySelector('[data-info-toggle]'),
    home ? text(home) : 'fehlt');
  t('Unterkarten: alle acht verlinkt, je mit Bild und Satz', [...view.querySelectorAll('.map-sub-links a')].map(a => a.getAttribute('href')).join()
    === M.SUBPROCESSES.map(p => `#/help/map/${p.id.toLowerCase()}`).join() && view.querySelectorAll('.map-sub [data-role^="map-sub-figure"] svg').length === 16);
  await show('ready', { params: ['u-v'] });
  await tick(5);
  t('#/help/map/u-v: Fokus auf der Unterkarte „Verbindungen“, Link markiert', document.activeElement?.id === 'map-sub-u-v-title'
    && view.querySelector('.map-sub-links [aria-current="true"]')?.getAttribute('href') === '#/help/map/u-v', document.activeElement?.id);
  t('je Bild beide Fassungen: breit 760, schmal 320 (die Seite wählt per Container-Abfrage)', [...view.querySelectorAll('.guide-scene__narrow svg')].every(s => / viewBox="0 0 320 /.test(s.outerHTML))
    && [...view.querySelectorAll('.guide-scene__wide svg')].every(s => / viewBox="0 0 760 /.test(s.outerHTML)) && view.querySelectorAll('.guide-scene__narrow svg').length === 11);
  t('Handbuch: die erzeugte Seite der Doku', /so-richtest-du-ein\.md$/.test(view.querySelector('[data-role="map-doc"]')?.getAttribute('href') || ''));
  levels.setSession({ mode: 'password', role: 'member', authenticated: true, user: { id: 'u_b', name: 'Anna' } });
  await show('restored');
  t('Mitglied, wieder in Betrieb: der Knopf nennt „Erste Schritte“ (die Gruppe gibt es nur für Verwalter)', text(view.querySelector('[data-role="map-to-list"]')) === 'Zur Liste „Erste Schritte“');
  levels.setSession({ mode: 'off', role: 'admin', authenticated: true });

  // sieben Sprachen: keine rohen Schlüssel, keine offenen Platzhalter
  const raw = [];
  for (const l of LANGS) {
    await initI18n(l);
    await show('setup');
    const s = text(view);
    if (/onboarding\.map\.|setup\.effect\.|\{[a-z]+\}/.test(s)) raw.push(`${l}: ${s.match(/onboarding\.map\.\S+|setup\.effect\.\S+|\{[a-z]+\}/)?.[0]}`);
  }
  await initI18n('de');
  t('sieben Sprachen: keine rohen Schlüssel und keine offenen Platzhalter auf der Seite', raw.length === 0, raw.join(' | '));
}

// Hilfe und Hauszustand führen hierher
{
  const src = readFileSync(join(ROOT, 'public/js/components/household-state.js'), 'utf8');
  t('„Wo bin ich?“ im Hauszustand öffnet die Karte mit dem Zustand', src.includes('href="#/help/map?at=${escapeHtml(v.state)}" data-act="hs-where"'));
  const R = await import(JS('router.js'));
  t('Router kennt #/help/map und #/help/map/<unterkarte>', R.routeExists('/help/map') && R.routeExists('/help/map/u-d'));
}

console.log(`\nonboarding-map: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
