// =====================================================================
// v3.14.0 (Onboarding O7b) — Hauszustand oben (components/household-state.js, lib/household-state.js).
//
//   node tests/household-state.test.mjs
//
// Teil A ohne DOM: was die Anzeige je Zustand zeigt (Zahl, Ring-Anteil, äußerer Ring, leise), wann sie die Liste braucht.
// Teil B mit JSDOM und erfundenen Antworten (Form wie der Server): je Zustand Bild, Text, Vorlesetext und Ring-Anteil in
// de, fr und nl; der Ort (Seitenleiste oben vor der Navigation, schmal in der Kopfleiste neben dem Logo, immer derselbe
// eine Knopf); er ersetzt Kopf-Hinweis und Kennzeichen am Logo; die Karte mit ihren Knöpfen je Rolle und Zustand (auch
// in der öffentlichen Demo); die Lücke `restored` (die Anzeige lädt für Verwalter einmal die Liste, der Merker geht weg,
// wenn kein Punkt zutrifft; Mitglieder ohne Zahl und ohne Laden). Layout im Browser: tests/onboarding-layout.test.mjs.
// Mit dem echten Server: tests/onboarding-scenario.test.mjs und die Szenarien U1–U10.
// =====================================================================
import { createRequire } from 'node:module';
import { existsSync, readFileSync } from 'node:fs';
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

// ── Teil A: was die Anzeige zeigt ─────────────────────────────────────
console.log('Teil A — Zustand → Anzeige');
const H = await import(JS('lib/household-state.js'));
{
  const v = (o) => H.householdView(o);
  t('fünf Zustände wie der Server (HouseholdService::STATES)', JSON.stringify(H.HS_STATES) === '["new","demo","setup","ready","restored"]');
  t('ohne Zustand und ohne Beispielhaushalt: nichts (älterer Server, Einstellungen nicht geladen)', v({}) === null && v({ hs: { state: 'kaputt' } }) === null);
  t('älterer Server ohne Zustand, aber mit Markierung: Beispiel', v({ marker: { persona: 'mieterin' } })?.state === 'demo');
  const neu = v({ hs: { state: 'new', basics_done: 0, basics_total: 8 } });
  t('neu: leerer Ring, keine Zahl (kein „0 von 8“)', neu.state === 'new' && neu.ring === 0 && neu.count === null);
  const demo = v({ hs: { state: 'demo' }, marker: { persona: 'etw-fernwaerme' } });
  t('Beispiel: der Haushalt der Markierung, kein Ring-Anteil (gestreift)', demo.persona === 'etw-fernwaerme' && demo.ring === null && demo.count === null);
  t('öffentliche Demo: immer Beispiel, der gewählte Haushalt, ohne Wahl das Schaufenster', v({ demo: true, persona: 'mieterin' }).persona === 'mieterin'
    && v({ demo: true, hs: { state: 'setup', basics_done: 1, basics_total: 7 } }).state === 'demo' && v({ demo: true }).persona === 'showcase');
  const setup = v({ hs: { state: 'setup', basics_done: 3, basics_total: 7 } });
  t('Einrichtung: Zahl der Grundlagen und Torte 3/7', setup.count.done === 3 && setup.count.total === 7 && Math.abs(setup.ring - 3 / 7) < 1e-9 && !setup.quiet);
  t('Einrichtung, Liste ausgeblendet: leise (kleine Zahl), nie weg', v({ hs: { state: 'setup', basics_done: 3, basics_total: 7 }, hidden: true }).quiet === true);
  t('Einrichtung ohne Gesamtzahl: Ring 0 (keine Division durch null)', v({ hs: { state: 'setup', basics_done: 0, basics_total: 0 } }).ring === 0);
  const ready = v({ hs: { state: 'ready', basics_done: 7, basics_total: 7 }, stage: { group: 'advanced', done: 2, total: 5 } });
  t('eingerichtet: innen voll, außen 2/5 zur nächsten Stufe', ready.ring === 1 && ready.outer.ring === 0.4 && ready.outer.group === 'advanced' && ready.count === null);
  t('eingerichtet ohne Liste: kein äußerer Anteil', v({ hs: { state: 'ready' } }).outer === null);
  const R = (o) => v({ hs: { state: 'restored' }, ...o });
  t('wieder in Betrieb, Verwalter mit vollem Stand: 1 von 3', R({ restore: { active: true, known: true, done: 1, total: 3 } }).count?.done === 1
    && R({ restore: { active: true, known: true, done: 1, total: 3 } }).count?.total === 3);
  t('wieder in Betrieb, Mitglied: ohne Zahl', R({ role: 'member', restore: { active: true, known: true, done: 1, total: 3 } }).count === null);
  t('wieder in Betrieb, Stand unvollständig oder kein Punkt: ohne Zahl', R({ restore: { active: true, known: false, done: 1, total: 3 } }).count === null
    && R({ restore: { active: true, known: true, done: 0, total: 0 } }).count === null && R({}).count === null);
  t('die Liste braucht: Verwalter bei „wieder in Betrieb“, alle bei „eingerichtet“; sonst nicht', H.needsList('restored', 'admin') && !H.needsList('restored', 'member')
    && H.needsList('ready', 'member') && !H.needsList('setup', 'admin') && !H.needsList('new', 'admin') && !H.needsList('demo', 'admin'));
  const groups = { groups: [{ id: 'basics', done: 7, total: 7 }, { id: 'advanced', done: 1, total: 4 }, { id: 'expert', done: 0, total: 2 }] };
  t('äußerer Ring: Einsteiger → Erfahren, Erfahren → Erfahren, Experte → Experte', H.stageOf(groups, 'beginner').group === 'advanced'
    && H.stageOf(groups, 'advanced').done === 1 && H.stageOf(groups, 'expert').group === 'expert');
  t('äußerer Ring: Gruppe ohne zählende Punkte → keiner', H.stageOf({ groups: [{ id: 'advanced', done: 0, total: 0 }] }, 'beginner') === null && H.stageOf(null, 'beginner') === null);
}

// ── Teil B: DOM ──────────────────────────────────────────────────────
console.log('Teil B — Knopf, Ort, Karte, Lücke „restored“');
const dom = new JSDOM(`<!DOCTYPE html><html><head></head><body>
  <div id="app" class="layout">
    <header class="topbar"><div class="topbar__brand"><a class="topbar__home" href="#/dashboard"><span class="topbar__logo"></span><span class="topbar__title">Energietracker</span></a><span id="env-badge" class="demo-chip demo-chip--env">Test</span></div><div class="topbar__actions"></div></header>
    <aside class="sidebar" id="sidebar"><nav class="sidebar__nav" id="primary-nav"><a href="#/dashboard">Übersicht</a></nav><div class="sidebar__footer"></div></aside>
    <main id="view"></main>
  </div><div id="modal-root"></div><div id="toast-stack"></div></body></html>`, { url: 'http://127.0.0.1/#/dashboard', pretendToBeVisual: true });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'getComputedStyle', 'sessionStorage', 'localStorage', 'MutationObserver', 'KeyboardEvent', 'MouseEvent']) {
  try { global[k] = dom.window[k]; } catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}
// matchMedia mit Zuhörern: der Wechsel der Breite (iPad drehen) lässt sich auslösen
const mqListeners = [];
dom.window.matchMedia = (q) => ({ media: q, matches: false, addEventListener(type, fn) { if (type === 'change') mqListeners.push([q, fn]); }, removeEventListener() {} });
dom.window.HTMLElement.prototype.scrollIntoView = function () {};

const U = [
  { key: 'strom', label: 'Strom', reading_kind: 'cumulative', has_contracts: true, accounting_kind: 'consumption', has_advance_payment_contracts: true },
  { key: 'wasser', label: 'Wasser', reading_kind: 'cumulative', has_contracts: true, accounting_kind: 'consumption', has_advance_payment_contracts: false },
];
const calls = [];
const replies = {
  settings: { language: 'de', active_utilities: ['strom', 'wasser'], wohnverhaeltnis: 'eigentum', country: 'DE', latitude: 51, longitude: 10, demo_household: null,
    household_state: { state: 'setup', basics_done: 1, basics_total: 5 } },
  afterClear: null,
};
const json = (data, status = 200) => new Response(JSON.stringify(status < 400 ? { success: true, data } : { success: false, error: data }), { status, headers: { 'Content-Type': 'application/json' } });
global.fetch = dom.window.fetch = async (url, opts = {}) => {
  const u = String(url);
  const method = (opts.method || 'GET').toUpperCase();
  const lm = u.match(/public\/locales\/([a-z]+)\.json$/);
  if (lm) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${lm[1]}.json`), 'utf8'), { status: 200 });
  if (/languages\.json$/.test(u)) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', 'languages.json'), 'utf8'), { status: 200 });
  calls.push({ method, url: u });
  if (method === 'DELETE' && /\/api\/backup\/followup$/.test(u)) { if (replies.afterClear) replies.settings = replies.afterClear; return json({ cleared: true }); }
  if (u.includes('/api/utilities')) return json(U);
  if (/\/api\/settings$/.test(u)) { const body = replies.settings; if (replies.slow) await new Promise(r => setTimeout(r, replies.slow)); return json(body); }
  if (u.includes('/api/countries')) return json([{ code: 'DE', latitude: 51, longitude: 10, languages: ['de'] }]);
  if (u.includes('/api/meters-overview')) return json({ utilities: [{ utility: 'strom', meters: [{ id: 's1', name: 'Haus' }] }, { utility: 'wasser', meters: [{ id: 'w1', name: 'Haus' }] }] });
  if (u.includes('/api/readings-overview')) return json({ rows: [{ meter_id: 's1', utility: 'strom', reading_count: 1 }] });
  if (u.includes('/api/auth/token')) return json({ enabled: false, last_used_at: null });
  if (u.includes('/api/users')) return json([{ name: 'Admin', has_account: true }]);
  if (u.includes('/api/session')) return json({ mode: 'off', authenticated: true });
  if (u.includes('/api/inbox')) return json({ entries: [] });
  if (u.includes('/api/intervals')) return json({ series: [] });
  return json([]);
};
const tick = async (n = 40) => { for (let i = 0; i < n; i++) await new Promise(r => setTimeout(r, 0)); };
const { initI18n, t: tr } = await import(JS('lib/i18n.js'));
await initI18n('de');
const levels = await import(JS('lib/levels.js'));
levels.applyLevel('beginner');
const HS = await import(JS('components/household-state.js'));
const O = await import(JS('lib/onboarding.js'));
const st = await import(JS('state.js'));
const text = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
const badge = () => document.getElementById('household-state');
const view = (o) => H.householdView(o);

// Ort: derselbe eine Knopf, oben in der Seitenleiste oder neben dem Logo
{
  const el = HS.placeHouseholdState(true);
  t('Ort A breit: ganz oben in der Seitenleiste, vor der Navigation', el.parentElement?.id === 'sidebar' && el.nextElementSibling?.id === 'primary-nav'
    && el.classList.contains('hs--side') && !el.classList.contains('hs--top'));
  HS.placeHouseholdState(false);
  t('Ort A schmal: in der Kopfleiste direkt neben dem Logo (vor einem Abzeichen der Umgebung)', el.parentElement?.classList.contains('topbar__brand')
    && el.previousElementSibling?.classList.contains('topbar__home') && el.nextElementSibling?.id === 'env-badge' && el.classList.contains('hs--top'));
  HS.placeHouseholdState(true);
  t('eine Anzeige: beim Wechsel zieht derselbe Knopf um (nie zwei)', document.querySelectorAll('#household-state, [data-role="household-state"]').length === 1 && badge() === el);
  t('ein Knopf mit „Dialog“ und eigenem Namen für Vorleser', el.tagName === 'BUTTON' && el.type === 'button' && el.getAttribute('aria-haspopup') === 'dialog');
}

// je Zustand: Bild, Text, Vorlesetext, Ring-Anteil — in de, fr, nl
const STATES = {
  new: view({ hs: { state: 'new', basics_done: 0, basics_total: 8 } }),
  demo: view({ hs: { state: 'demo' }, marker: { persona: 'mieterin' } }),
  setup: view({ hs: { state: 'setup', basics_done: 3, basics_total: 7 } }),
  ready: view({ hs: { state: 'ready', basics_done: 7, basics_total: 7 }, stage: { group: 'advanced', done: 2, total: 5 } }),
  restored: view({ hs: { state: 'restored' }, restore: { active: true, known: true, done: 2, total: 4 } }),
};
const EXPECT = {
  de: { new: ['Neu', 'Neu'], demo: ['Beispiel', 'Beispiel'], setup: ['Einrichtung 3 von 7', '3/7'], ready: ['Eingerichtet', null], restored: ['Wieder in Betrieb 2 von 4', '2/4'],
    aria: 'Hauszustand: ', sub: 'Zur Miete' },
  fr: { new: ['Nouveau', 'Nouveau'], demo: ['Exemple', 'Exemple'], setup: ['Configuration 3 sur 7', '3/7'], ready: ['Configuré', null], restored: ['Remise en service 2 sur 4', '2/4'],
    aria: 'État du foyer : ', sub: 'En location' },
  nl: { new: ['Nieuw', 'Nieuw'], demo: ['Voorbeeld', 'Voorbeeld'], setup: ['Inrichting 3 van 7', '3/7'], ready: ['Ingericht', null], restored: ['Weer in gebruik 2 van 4', '2/4'],
    aria: 'Status van het huis: ', sub: 'Huurwoning' },
};
for (const lang of ['de', 'fr', 'nl']) {
  await initI18n(lang);
  const E = EXPECT[lang];
  for (const [state, v] of Object.entries(STATES)) {
    const el = HS.renderHouseholdState(v);
    const label = text(el.querySelector('[data-role="hs-text"]'));
    const short = el.querySelector('[data-role="hs-short"]') ? text(el.querySelector('[data-role="hs-short"]')) : null;
    const aria = (el.getAttribute('aria-label') || '').replace(/[\u00a0\u202f]/g, ' ');   // Französisch: geschützte Leerzeichen (i18n typography)
    t(`${lang} ${state}: Text „${E[state][0]}“, schmal ${E[state][1] === null ? 'nur Bild' : `„${E[state][1]}“`}`, label === E[state][0] && short === E[state][1], `${label} · ${short}`);
    t(`${lang} ${state}: Vorleser „${E.aria}…“ mit dem sichtbaren Text`, aria.startsWith(E.aria) && aria.includes(label.replace(/[\u00a0\u202f]/g, ' ')) && el.title === el.getAttribute('aria-label'), aria);
    t(`${lang} ${state}: Bild aus eigener Grafik (kein Emoji), Zier für Vorleser verborgen`, el.querySelector('svg.hs__ring')?.getAttribute('aria-hidden') === 'true'
      && !/\p{Extended_Pictographic}/u.test(el.textContent));
  }
  const demoEl = HS.renderHouseholdState(STATES.demo);
  t(`${lang} Beispiel: der Name des Haushalts darunter`, text(demoEl.querySelector('[data-role="hs-sub"]')) === E.sub && demoEl.getAttribute('aria-label').includes(E.sub));
}
await initI18n('de');
{
  const R = (v) => HS.renderHouseholdState(v);
  let el = R(STATES.new);
  t('neu: Ring und Haus gestrichelt, kein Anteil, kein „0 von“', !!el.querySelector('.hs-track--dash') && !!el.querySelector('.hs-house--dash') && !el.querySelector('.hs-arc')
    && el.dataset.ring === '0.000' && !/0 von/.test(el.textContent + el.getAttribute('aria-label')));
  el = R(STATES.demo);
  t('Beispiel: gestreifter Ring und Punkt am Haus (Form, nicht nur Farbe)', !!el.querySelector('.hs-stripe') && !!el.querySelector('.hs-dot') && el.dataset.ring === '');
  el = R(STATES.setup);
  const arc = el.querySelector('.hs-arc');
  const [len, circ] = (arc?.getAttribute('stroke-dasharray') || '0 1').split(' ').map(Number);
  t('Einrichtung 3 von 7: Torte deckt 3/7 des Rings', Math.abs(len / circ - 3 / 7) < 0.005 && el.dataset.ring === (3 / 7).toFixed(3), `${len}/${circ}`);
  t('Einrichtung: Vorleser „Hauszustand: Einrichtung 3 von 7. 3 von 7 Grundlagen geschafft“', el.getAttribute('aria-label') === 'Hauszustand: Einrichtung 3 von 7. 3 von 7 Grundlagen geschafft', el.getAttribute('aria-label'));
  el = R(STATES.ready);
  t('eingerichtet: innen voll mit Haken, außen schmaler Ring 2/5', !!el.querySelector('.hs-full') && !!el.querySelector('.hs-mark') && !!el.querySelector('.hs-outer')
    && el.dataset.ring === '1.000' && el.dataset.outer === '0.400' && el.classList.contains('hs--done'));
  t('eingerichtet: leise (kein Zähler), Vorleser nennt die Stufe', !el.querySelector('[data-role="hs-short"]')
    && el.getAttribute('aria-label') === 'Hauszustand: Eingerichtet. Stufe „Erfahren“: 2 von 5 geschafft', el.getAttribute('aria-label'));
  el = R(STATES.restored);
  t('wieder in Betrieb: Pfeil zurück statt Tür, Torte 2/4', !!el.querySelector('.hs-back') && el.dataset.ring === '0.500');
  el = R(view({ hs: { state: 'restored' }, role: 'member', restore: { active: true, known: true, done: 2, total: 4 } }));
  t('wieder in Betrieb als Mitglied: „Wieder in Betrieb“ ohne Zahl und ohne Anteil', text(el.querySelector('[data-role="hs-text"]')) === 'Wieder in Betrieb'
    && !el.querySelector('[data-role="hs-short"]') && el.dataset.ring === '' && !el.querySelector('.hs-arc'));
  el = R(view({ hs: { state: 'setup', basics_done: 3, basics_total: 7 }, hidden: true }));
  t('Liste ausgeblendet: leise, nur „3/7“, nie verschwunden', el.classList.contains('hs--quiet') && !el.hidden && text(el.querySelector('[data-role="hs-short"]')) === '3/7');
  el = R(null);
  t('ohne Stand: verborgen, nicht entfernt', el.hidden === true && !!badge());
}

// Karte je Rolle und Zustand (Inhalt)
{
  const box = document.getElementById('view');
  const card = (v, o = {}) => { box.innerHTML = HS.cardHtml(v, o); return box.querySelector('[data-role="hs-card"]'); };
  const acts = (c) => [...c.querySelectorAll('[data-act]')].map(b => b.dataset.act).join(' ');
  const next = { id: 'firstReading', utility: 'wasser', status: 'next', href: '#/zaehlerstaende', params: {} };
  let c = card(STATES.setup, { res: { next, facts: { utilities: U } } });
  t('Karte Einrichtung: Zustand in einem Satz (fett) und der nächste Schritt als Knopf', text(c.querySelector('[data-role="hs-say"]')).startsWith('3 von 7 Grundlagen stehen.')
    && !!c.querySelector('[data-role="hs-say"] strong')
    && text(c.querySelector('[data-act="hs-next"]')) === 'Als Nächstes: Erster Stand: Wasser' && c.querySelector('[data-act="hs-next"]').getAttribute('href') === '#/zaehlerstaende',
  text(c));
  // v3.14.0 (O8) — zur Prozesskarte der Hilfe (#/help/map), die „Du bist hier“ markiert; von dort führt ein Knopf zur Liste
  t('Karte: „Wo bin ich?“ öffnet die Prozesskarte der Hilfe mit dem Zustand', c.querySelector('[data-act="hs-where"]')?.getAttribute('href') === '#/help/map?at=setup'
    && text(c.querySelector('[data-act="hs-where"]')) === 'Wo bin ich?');
  t('Karte: jeder Knopf mit Grafik', [...c.querySelectorAll('[data-act]')].every(b => !!b.querySelector('svg')));
  c = card(STATES.setup, { loading: true });
  t('Karte lädt die Liste: „Lädt …“ statt eines Knopfs', !!c.querySelector('[data-role="hs-loading"]') && !c.querySelector('[data-act="hs-next"]'));
  c = card(STATES.new);
  t('Karte neu (Verwalter): „Mein Haus einrichten“ öffnet den Assistenten', acts(c) === 'hs-setup hs-where' && text(c.querySelector('[data-act="hs-setup"]')) === 'Mein Haus einrichten'
    && text(c.querySelector('[data-role="hs-say"]')).startsWith('Dein Haus ist noch nicht eingerichtet.'));
  c = card(view({ hs: { state: 'new' }, role: 'member' }));
  t('Karte neu (Mitglied): kein Assistent, wer einrichtet', acts(c) === 'hs-where' && /Person mit Verwalterrechten/.test(text(c.querySelector('[data-role="hs-say"]'))));
  // v3.14.0 — auch nachdem die Liste geladen ist: Die Karte sagt, eine Person mit Verwalterrechten richtet ein, also kein
  // Knopf „Als Nächstes“ darunter (bis dahin kam der erste Punkt der Liste, „Verbrauchsarten und Zähler“)
  const first = { id: 'household', status: 'next', href: '#/household/utilities', params: { missing: [], stage: 'choose' } };
  c = card(view({ hs: { state: 'new' }, role: 'member' }), { res: { next: first, facts: { utilities: U } } });
  t('Karte neu (Mitglied), Liste geladen: kein Knopf „Als Nächstes“, nur „Wo bin ich?“', acts(c) === 'hs-where' && !c.querySelector('.btn--primary'), acts(c));
  c = card(STATES.new, { res: { next: first, facts: { utilities: U } } });
  t('Karte neu (Verwalter), Liste geladen: weiter „Mein Haus einrichten“', acts(c) === 'hs-setup hs-where', acts(c));
  c = card(STATES.demo, { demo: false });
  t('Karte Beispiel (Verwalter): „Beispielhaushalt verlassen“ und „Anderen Beispielhaushalt“, kein nächster Schritt der Liste', acts(c) === 'hs-leave hs-other hs-where'
    && text(c.querySelector('[data-act="hs-leave"]')) === 'Beispielhaushalt verlassen' && text(c.querySelector('[data-act="hs-other"]')) === 'Anderen Beispielhaushalt'
    && /Beispielhaushalt „Zur Miete“/.test(text(c.querySelector('[data-role="hs-say"]'))));
  c = card(view({ hs: { state: 'demo' }, marker: { persona: 'mieterin' }, role: 'member' }), { demo: false });
  t('Karte Beispiel (Mitglied): keine Verwalterknöpfe, der Satz, wer verlassen kann', acts(c) === 'hs-where' && !!c.querySelector('[data-role="hs-admin-only"]'));
  c = card(STATES.demo, { demo: false, barHidden: true });
  t('Karte Beispiel, Leiste eingeklappt: „Leiste wieder zeigen“ (das Kennzeichen am Logo konnte das)', acts(c) === 'hs-leave hs-other hs-bar hs-where');
  c = card(view({ demo: true, persona: 'eigenheim-modern' }), { demo: true });
  t('Karte öffentliche Demo: „Anderen Beispielhaushalt“ für alle, kein Verlassen, Name des Haushalts', acts(c) === 'hs-other hs-where'
    && text(c.querySelector('[data-role="hs-card-sub"]')) === 'Eigenheim mit Wärmepumpe und PV');
  c = card(STATES.ready, { res: { next: null, facts: { utilities: U } } });
  t('Karte eingerichtet: „Die Grundlagen stehen“ und die Stufe in Zahlen (der Ring ist nie allein)', /Dein Haus ist eingerichtet/.test(text(c.querySelector('[data-role="hs-say"]')))
    && text(c.querySelector('[data-role="hs-stage"]')) === 'Stufe „Erfahren“: 2 von 5 geschafft.');
  c = card(STATES.restored, { res: { next: { id: 'restoreConnections', key: 'connections', keyBase: 'onboarding.restore.item.connections', status: 'next', href: '#/connections', params: { list: ['evcc'] } }, facts: { utilities: U } } });
  t('Karte wieder in Betrieb (Verwalter): Zahl im Satz, nächster Punkt aus „Wieder in Betrieb“', /2 von 4/.test(text(c.querySelector('[data-role="hs-say"]')))
    && text(c.querySelector('[data-act="hs-next"]')) === 'Als Nächstes: Verbindungen prüfen');
  box.innerHTML = '';
}

// v3.14.0 (Merge O7+O7b) — die Karte und der Fuß der Liste „Erste Schritte“ (O7, D16: „Neu einrichten“, „Neu anfangen“):
// die Karte zeigt ihn nicht noch einmal und höchstens einen Weg in den Assistenten (neu: „Mein Haus einrichten“, Beispiel:
// „Anderen Beispielhaushalt“); „Beispielhaushalt verlassen“ mit derselben Grafik wie in der Liste und im Dialog (ACTION_ICONS)
{
  const box = document.getElementById('view');
  const M = await import(JS('lib/onboarding-map.js'));
  const bad = [];
  const cases = [...Object.entries(STATES), ['neu, Mitglied', view({ hs: { state: 'new' }, role: 'member' })],
    ['Beispiel, Mitglied', view({ hs: { state: 'demo' }, marker: { persona: 'mieterin' }, role: 'member' })],
    ['eingerichtet, Mitglied', view({ hs: { state: 'ready' }, role: 'member' })], ['öffentliche Demo', view({ demo: true, persona: 'mieterin' })]];
  for (const [name, v] of cases) {
    for (const demo of [false, true]) {
      box.innerHTML = HS.cardHtml(v, { res: { next: null, facts: { utilities: U } }, demo, barHidden: true });
      const c = box.querySelector('[data-role="hs-card"]');
      const foot = [...c.querySelectorAll('[data-act^="onb-"]')].map(b => b.dataset.act);
      const ways = c.querySelectorAll('[data-act="hs-setup"], [data-act="hs-other"]').length;
      if (foot.length || ways > 1) bad.push(`${name}${demo ? ' (Demo)' : ''}: ${foot.join(' ')} ${ways} Wege`);
    }
  }
  t('Karte: kein Fuß der Liste (Neu einrichten, Neu anfangen, Verlassen der Liste), höchstens ein Weg in den Assistenten, je Zustand und Rolle',
    bad.length === 0, bad.join(' | '));
  box.innerHTML = HS.cardHtml(STATES.demo, { demo: false });
  t('Karte: „Beispielhaushalt verlassen“ mit der Grafik der Handlung (wie Liste und Dialog)', M.ACTION_ICONS.leave === 'tuer'
    && !!box.querySelector(`[data-act="hs-leave"] use[href="#i-${M.ACTION_ICONS.leave}"]`), box.querySelector('[data-act="hs-leave"] use')?.getAttribute('href'));
  box.innerHTML = '';

  // der Assistent öffnet nicht über der Karte: sie schließt erst, danach steht höchstens ein Dialog, und der ist der Assistent
  const { closeAllModals } = await import(JS('components/modal.js'));
  HS.renderHouseholdState(STATES.new);
  await HS.openHouseholdCard();
  await tick();
  const m0 = document.querySelector('#modal-root .modal');
  m0?.querySelector('[data-act="hs-setup"]')?.click();
  t('Karte neu: „Mein Haus einrichten“ schließt die Karte sofort (vor dem Assistenten)', !!m0 && !m0.isConnected && !document.querySelector('#modal-root [data-role="hs-card"]'));
  await tick(80);
  const open = [...document.querySelectorAll('#modal-root .modal')];
  t('… danach kein Dialog über einem Dialog: höchstens einer, und der ist der Assistent', open.length <= 1 && open.every(x => !!x.querySelector('[data-role="setup-body"]')),
    `${open.length} Dialog(e)`);
  closeAllModals();
  await tick();
}

// v3.14.0 (Merge O7+O7b) — Hauszustand und Pfadleiste der Liste nennen dieselbe Station mit demselben Zustand: beide aus
// derselben Liste (deriveSteps) gezeichnet, je Fall der Grundlagen (tests/fixtures/onboarding-basics.json), Stufe und Rolle.
// Einrichtung: die Grundlagen sind in der Pfadleiste nicht erledigt (jetzt oder offen); eingerichtet: die Grundlagen sind
// erledigt oder jetzt (fertig), und die Stufe des äußeren Rings heißt in der Karte wie ihre Station in der Pfadleiste
// („Stufe“ bei jetzt, „Nächste Stufe“ bei kommt); wieder in Betrieb (Verwalter): dieselbe Zahl wie die Gruppe der Liste.
{
  const S = await import(JS('lib/onboarding-steps.js'));
  const fx = JSON.parse(readFileSync(resolve(ROOT, 'tests/fixtures/onboarding-basics.json'), 'utf8'));
  const box = document.getElementById('view');
  const bad = [];
  let checked = 0;
  for (const c of fx.cases) {
    if (c.settings?.demo_household) continue;   // Beispiel: keine Stufen im Hauszustand
    for (const level of ['beginner', 'advanced', 'expert']) {
      for (const role of ['admin', 'member']) {
        const res = S.deriveSteps({ utilities: fx.utilities, ...c }, { level, role });
        const state = c.restored === true ? 'restored' : res.basics.complete ? 'ready' : 'setup';
        const hs = { state, basics_done: res.basics.done, basics_total: res.basics.total };
        const v = H.householdView({ hs, role, restore: res.restore, stage: state === 'ready' ? H.stageOf(res, level) : null });
        box.innerHTML = O.stepsHtml({ ...res, facts: { utilities: fx.utilities, demo: null } }, { context: 'help', admin: role !== 'member' });
        const station = (id) => box.querySelector(`[data-role="onb-path"] [data-station="${id}"]`);
        const name = (id) => text(station(id)?.querySelector('.setup-path__name'));
        const id = `${c.name} · ${level} · ${role}`;
        checked++;
        if (state === 'setup' && !['now', 'open'].includes(station('basics')?.dataset.state)) bad.push(`${id}: Einrichtung, Grundlagen ${station('basics')?.dataset.state}`);
        if (state === 'ready' && !['now', 'done'].includes(station('basics')?.dataset.state)) bad.push(`${id}: eingerichtet, Grundlagen ${station('basics')?.dataset.state}`);
        if (state === 'ready' && v.outer) {
          const at = station(v.outer.group)?.dataset.state;
          box.insertAdjacentHTML('beforeend', HS.cardHtml(v, { res: { ...res, facts: { utilities: fx.utilities } } }));
          const line = text(box.querySelector('[data-role="hs-stage"]'));
          const aria = HS.badgeTexts(v).aria;
          const want = at === 'next' ? `Nächste Stufe „${name(v.outer.group)}“` : at === 'now' ? `Stufe „${name(v.outer.group)}“` : null;
          if (!want || !line.startsWith(want) || !aria.includes(`. ${want}`)) bad.push(`${id}: Karte „${line}“, Pfadleiste ${v.outer.group} ${at}`);
        }
        if (state === 'restored' && role === 'admin') {
          const g = res.groups.find(x => x.id === 'restore');
          if (v.count && (!g || v.count.done !== res.restore.done || v.count.total !== res.restore.total)) bad.push(`${id}: wieder in Betrieb ${JSON.stringify(v.count)}`);
        }
      }
    }
  }
  t(`Hauszustand und Pfadleiste der Liste: dieselbe Station, derselbe Zustand (${checked} Fälle × Stufe × Rolle)`, checked >= 60 && bad.length === 0, bad.slice(0, 4).join(' | '));
  // Einsteiger, Grundlagen fertig: die Pfadleiste sagt Erfahren „kommt“ → die Karte „Nächste Stufe“ (auch für Vorleser)
  const v = view({ hs: { state: 'ready' }, stage: H.stageOf({ groups: [{ id: 'basics', here: true, done: 7, total: 7 }, { id: 'advanced', done: 2, total: 5 }] }, 'beginner') });
  box.innerHTML = HS.cardHtml(v, { res: { next: null, facts: { utilities: U } } });
  t('Einsteiger eingerichtet: „Nächste Stufe „Erfahren“: 2 von 5 geschafft“ (Karte und Vorleser), wie „kommt“ in der Pfadleiste', v.outer?.path === 'next'
    && text(box.querySelector('[data-role="hs-stage"]')) === 'Nächste Stufe „Erfahren“: 2 von 5 geschafft.'
    && HS.badgeTexts(v).aria === 'Hauszustand: Eingerichtet. Nächste Stufe „Erfahren“: 2 von 5 geschafft', HS.badgeTexts(v).aria);
  box.innerHTML = '';
  // der Name des Beispiels ist der der Station im Assistenten (Wahl des Beispielhaushalts), in allen Sprachen
  const M = await import(JS('lib/onboarding-map.js'));
  const off = [];
  for (const lang of ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl']) {
    await initI18n(lang);
    if (HS.badgeTexts(STATES.demo).label !== tr(M.stationNames('demo', 'look').labelKey)) off.push(lang);
  }
  await initI18n('de');
  t('Beispiel: derselbe Name wie die Station „Beispiel“ im Assistenten (eine Quelle, sieben Sprachen)', off.length === 0, off.join());
}

// Ersetzt: kein Kopf-Hinweis, kein Kennzeichen am Logo, eine Anzeige
{
  t('Kopf-Hinweis „Einrichtung n von m“ als eigene Komponente entfernt', !existsSync(join(ROOT, 'public/js/components/setup-chip.js')));
  const orient = readFileSync(join(ROOT, 'public/js/components/orientation.js'), 'utf8');
  t('orientation.js hängt den Hauszustand ein, nicht mehr den Kopf-Hinweis', orient.includes("import { mountHouseholdState } from './household-state.js';") && !orient.includes('setup-chip'));
  replies.settings = { ...replies.settings, demo_household: { persona: 'mieterin', loaded_at: '2026-11-20T10:00:00+01:00' }, household_state: { state: 'demo', basics_done: 4, basics_total: 7 } };
  st.invalidateSettings();
  const { mountOrientation } = await import(JS('components/orientation.js'));
  await mountOrientation();
  await tick();
  t('Beispielhaushalt: Leiste unten bleibt, kein Kennzeichen am Logo, kein Kopf-Hinweis', !!document.getElementById('household-demo-bar')
    && !document.querySelector('[data-role="household-demo-chip"], .demo-chip--household, #setup-chip, .topbar__setup'));
  t('… stattdessen eine Anzeige „Beispiel: Zur Miete“', document.querySelectorAll('#household-state').length === 1 && badge().dataset.state === 'demo'
    && text(badge().querySelector('[data-role="hs-sub"]')) === 'Zur Miete', badge()?.outerHTML.slice(0, 160));
  // die eingeklappte Leiste öffnet die Karte wieder (vorher: das Kennzeichen)
  document.querySelector('#household-demo-bar .demo-bar__close').click();
  badge().click();
  await tick();
  let m = document.querySelector('#modal-root .modal');
  t('Tippen öffnet die Karte „Hauszustand“', text(m?.querySelector('.modal__title')) === 'Hauszustand' && !!m.querySelector('[data-role="hs-card"][data-state="demo"]'));
  m.querySelector('[data-act="hs-bar"]')?.click();
  t('„Leiste wieder zeigen“ zeigt die eingeklappte Leiste', document.getElementById('household-demo-bar').hidden === false && !m.querySelector('[data-act="hs-bar"]'));
  m.querySelector('[data-act="close"]')?.click();
  await tick();
}

// Karte mit der Liste: der nächste Schritt kommt aus loadSteps (Verwalter und Mitglied je ihre Punkte)
{
  replies.settings = { ...replies.settings, demo_household: null, household_state: { state: 'setup', basics_done: 2, basics_total: 5 } };
  st.invalidateSettings();
  await HS.refreshHouseholdState({ force: true });
  await tick();
  t('Einrichtung: der Knopf zählt aus household_state (2 von 5)', text(badge().querySelector('[data-role="hs-text"]')) === 'Einrichtung 2 von 5');
  badge().click();
  await tick(80);
  let m = document.querySelector('#modal-root .modal');
  const nx = m?.querySelector('[data-act="hs-next"]');
  t('Karte (Verwalter): als Nächstes aus der Liste', !!nx && nx.getAttribute('href') === '#/zaehlerstaende' && /^Als Nächstes: Erster Stand: Wasser$/.test(text(nx)), text(nx));
  m?.querySelector('[data-act="close"]')?.click();
  await tick();
  levels.setSession({ role: 'member', mode: 'proxy', authenticated: true, user: { name: 'Kim' } });
  calls.length = 0;
  badge().click();
  await tick(80);
  m = document.querySelector('#modal-root .modal');
  const mnx = m?.querySelector('[data-act="hs-next"]');
  t('Karte (Mitglied): eigener nächster Punkt, keine Verwalterknöpfe, nichts nur für Verwalter abgefragt', !!mnx
    && !m.querySelector('[data-act="hs-setup"], [data-act="hs-leave"], [data-act="hs-other"]')
    && !calls.some(c => /\/api\/(auth\/token|users)$/.test(c.url)), `${text(mnx)} · ${calls.map(c => c.url.replace(/^.*\/api/, '')).join(' ')}`);
  m?.querySelector('[data-act="close"]')?.click();
  await tick();
  levels.setSession(null);
}

// Lücke `restored`: die Anzeige lädt für Verwalter einmal die Liste, der Merker geht weg, wenn kein Punkt zutrifft
{
  const restored = { ...replies.settings, weather_auto_fill: false, restore_followup: { at: '2026-11-29T10:00:00+01:00', source: 'file', done: [] },
    household_state: { state: 'restored', basics_done: 2, basics_total: 5 } };
  replies.settings = restored;
  replies.afterClear = { ...restored, restore_followup: null, household_state: { state: 'setup', basics_done: 2, basics_total: 5 } };
  st.invalidateSettings();
  calls.length = 0;
  await HS.refreshHouseholdState({ force: true });
  for (let i = 0; i < 20 && badge().dataset.state === 'restored'; i++) await tick(20);
  const clears = calls.filter(c => c.method === 'DELETE' && /\/api\/backup\/followup$/.test(c.url)).length;
  t('restored (Verwalter, kein Punkt trifft zu): die Liste einmal im Hintergrund, Merker weg (ein DELETE)', clears === 1, `${clears} DELETE`);
  t('… danach der eigentliche Zustand: Einrichtung 2 von 5', badge().dataset.state === 'setup' && text(badge().querySelector('[data-role="hs-text"]')) === 'Einrichtung 2 von 5',
    badge().dataset.state);

  // ein Punkt trifft zu (Verbindungen: evcc; v3.14.0 Tor — bis dahin der eigene Wetter-Ort, der keinen Punkt mehr auslöst):
  // Zahl, Merker bleibt
  const open = { ...restored, evcc_endpoint: 'http://evcc.local:7070', restore_followup: { at: '2026-11-29T11:00:00+01:00', source: 'file', done: [] } };
  replies.settings = open;
  replies.afterClear = null;
  st.invalidateSettings();
  calls.length = 0;
  await HS.refreshHouseholdState({ force: true });
  for (let i = 0; i < 20 && !badge().querySelector('[data-role="hs-short"]'); i++) await tick(20);
  t('restored mit offenem Punkt: „Wieder in Betrieb 0 von 1“, Merker bleibt', text(badge().querySelector('[data-role="hs-text"]')) === 'Wieder in Betrieb 0 von 1'
    && !calls.some(c => c.method === 'DELETE'), text(badge()));
  calls.length = 0;
  await HS.refreshHouseholdState({ force: true });
  await tick(40);
  t('… einmal je Merker: erneutes Zählen lädt die Liste nicht noch einmal', !calls.some(c => c.url.includes('/api/readings-overview')), calls.map(c => c.url.replace(/^.*\/api/, '')).join(' '));

  // Mitglied: ohne Zahl und ohne Laden der Liste (die Punkte gehören den Verwaltern)
  levels.setSession({ role: 'member', mode: 'proxy', authenticated: true, user: { name: 'Kim' } });
  replies.settings = { ...open, restore_followup: { at: '2026-11-29T12:00:00+01:00', source: 'file', done: [] } };
  st.invalidateSettings();
  calls.length = 0;
  await HS.refreshHouseholdState({ force: true });
  await tick(60);
  t('restored als Mitglied: „Wieder in Betrieb“ ohne Zahl, keine Liste geladen, kein DELETE', text(badge().querySelector('[data-role="hs-text"]')) === 'Wieder in Betrieb'
    && !calls.some(c => c.url.includes('/api/readings-overview') || c.method === 'DELETE'), calls.map(c => `${c.method} ${c.url.replace(/^.*\/api/, '')}`).join(' '));
  levels.setSession(null);
}

// Leise und Sprache: Ausblenden der Liste und Sprachwechsel zeichnen neu
{
  replies.settings = { ...replies.settings, restore_followup: null, household_state: { state: 'setup', basics_done: 2, basics_total: 5 } };
  st.invalidateSettings();
  await HS.mountHouseholdState(replies.settings);
  await tick();
  O.setListHidden(true);
  window.dispatchEvent(new CustomEvent('et:onboarding-hidden'));
  t('Liste auf der Übersicht ausgeblendet: sofort leise', badge().classList.contains('hs--quiet'));
  O.setListHidden(false);
  window.dispatchEvent(new CustomEvent('et:onboarding-hidden'));
  t('… wieder eingeblendet: mit Text', !badge().classList.contains('hs--quiet'));
  // Breite wechselt (iPad drehen, Fenster ziehen): derselbe Knopf zieht an den Ort der neuen Breite
  const turn = mqListeners.filter(([q]) => q === '(min-width: 900px)').map(([, fn]) => fn);
  turn.forEach(fn => fn({ matches: true }));
  const wide = badge().parentElement?.id === 'sidebar' && badge().nextElementSibling?.id === 'primary-nav';
  turn.forEach(fn => fn({ matches: false }));
  t('Breite wechselt: der Knopf zieht in die Seitenleiste und zurück neben das Logo (einer, keine Kopie)', turn.length === 1 && wide
    && badge().parentElement?.classList.contains('topbar__brand') && document.querySelectorAll('#household-state').length === 1, `${turn.length} Zuhörer`);
  await initI18n('nl');
  window.dispatchEvent(new CustomEvent('et:languagechange'));
  t('Sprachwechsel: neu beschriftet', text(badge().querySelector('[data-role="hs-text"]')) === 'Inrichting 2 van 5');
  await initI18n('de');
  window.dispatchEvent(new CustomEvent('et:settingschange', { detail: { keys: ['x'], settings: { ...replies.settings, household_state: { state: 'ready', basics_done: 5, basics_total: 5 } } } }));
  await tick(60);
  t('Änderung der Einstellungen: der Zustand aus der Antwort (eingerichtet, Haken)', badge().dataset.state === 'ready' && !!badge().querySelector('.hs-mark'));
  // eine langsame Abfrage (Navigation) darf einen neueren Stand aus et:settingschange nicht überschreiben
  replies.settings = { ...replies.settings, household_state: { state: 'setup', basics_done: 1, basics_total: 5 } };
  replies.slow = 150;
  const late = HS.refreshHouseholdState({ force: true });
  window.dispatchEvent(new CustomEvent('et:settingschange', { detail: { keys: ['x'], settings: { ...replies.settings, household_state: { state: 'setup', basics_done: 4, basics_total: 5 } } } }));
  await late;
  replies.slow = 0;
  await tick(20);
  t('eine späte ältere Antwort überschreibt den neueren Stand nicht', text(badge().querySelector('[data-role="hs-text"]')) === 'Einrichtung 4 von 5', text(badge()));
}

// v3.14.0 — nach jedem Speichern zählt der Knopf mit (ohne Navigation, auch kurz nach einer), und die Karte „Erste
// Schritte“ auf der Übersicht zeigt dieselbe Zahl aus derselben Quelle (household_state vom Server)
{
  const { api } = await import(JS('api.js'));
  const Card = await import(JS('components/onboarding-card.js'));
  replies.settings = { ...replies.settings, restore_followup: null, household_state: { state: 'setup', basics_done: 2, basics_total: 7 } };
  st.invalidateSettings();
  await HS.refreshHouseholdState({ force: true });
  await tick(20);
  t('Vorbedingung: Einrichtung 2 von 7', text(badge().querySelector('[data-role="hs-text"]')) === 'Einrichtung 2 von 7', text(badge()));
  // gleich danach eine Navigation (die Mindestpause läuft) und dann ein Stand gespeichert
  window.dispatchEvent(new CustomEvent('et:route'));
  await tick(20);
  replies.settings = { ...replies.settings, household_state: { state: 'setup', basics_done: 3, basics_total: 7 } };
  await api.createReading('strom', { meter_id: 's1', date: '2026-11-30', counter: 1234 });
  for (let i = 0; i < 40 && text(badge().querySelector('[data-role="hs-text"]')) !== 'Einrichtung 3 von 7'; i++) await new Promise(r => setTimeout(r, 25));
  t('nach dem Speichern: der Knopf zählt mit (3 von 7), ohne Navigation', text(badge().querySelector('[data-role="hs-text"]')) === 'Einrichtung 3 von 7', text(badge()));
  // et:badges-refresh kurz nach einer Navigation geht nicht verloren
  replies.settings = { ...replies.settings, household_state: { state: 'setup', basics_done: 4, basics_total: 7 } };
  window.dispatchEvent(new CustomEvent('et:route'));
  window.dispatchEvent(new CustomEvent('et:badges-refresh'));
  for (let i = 0; i < 40 && text(badge().querySelector('[data-role="hs-text"]')) !== 'Einrichtung 4 von 7'; i++) await new Promise(r => setTimeout(r, 25));
  t('Änderung der Daten kurz nach einer Navigation: der Knopf zählt trotzdem mit', text(badge().querySelector('[data-role="hs-text"]')) === 'Einrichtung 4 von 7', text(badge()));

  // die Karte auf der Übersicht: dieselbe Zahl wie der Knopf (household_state), nicht eine eigene Rechnung
  O.setListHidden(false);
  const slot = document.createElement('div');
  document.getElementById('view').appendChild(slot);
  await Card.fillOnboardingCard(slot);
  t('Karte „Erste Schritte“: dieselbe Zahl wie der Knopf (Einrichtung 4 von 7)', text(slot.querySelector('[data-role="onb-progress"]')) === 'Einrichtung 4 von 7'
    && text(slot.querySelector('[data-role="onb-progress"]')) === text(badge().querySelector('[data-role="hs-text"]')), text(slot.querySelector('[data-role="onb-progress"]')));
  // nach dem nächsten Speichern liest die Karte den neuen Stand (die gemerkten Einstellungen gelten dann als alt)
  replies.settings = { ...replies.settings, household_state: { state: 'setup', basics_done: 5, basics_total: 7 } };
  await api.createReading('strom', { meter_id: 's1', date: '2026-12-01', counter: 1300 });
  await Card.fillOnboardingCard(slot);
  t('Karte nach dem nächsten Speichern: der neue Stand (5 von 7), nicht der gemerkte', text(slot.querySelector('[data-role="onb-progress"]')) === 'Einrichtung 5 von 7',
    text(slot.querySelector('[data-role="onb-progress"]')));
  // jeder Leser der gemerkten Einstellungen (Liste, Assistent) bekommt nach einem Schreiben den neuen Stand
  replies.settings = { ...replies.settings, household_state: { state: 'setup', basics_done: 6, basics_total: 7 } };
  await api.createReading('strom', { meter_id: 's1', date: '2026-12-02', counter: 1400 });
  t('gemerkte Einstellungen nach dem Speichern neu gefragt', (await st.getSettings())?.household_state?.basics_done === 6);
  // eine Änderung an anderer Stelle (anderes Gerät, Home Assistant): die Karte fragt den Zustand beim Zeichnen frisch
  replies.settings = { ...replies.settings, household_state: { state: 'setup', basics_done: 2, basics_total: 7 } };
  await Card.fillOnboardingCard(slot);
  t('Karte: Zustand beim Zeichnen frisch (Änderung von anderswo)', text(slot.querySelector('[data-role="onb-progress"]')) === 'Einrichtung 2 von 7',
    text(slot.querySelector('[data-role="onb-progress"]')));
  // eingerichtet (auch mit neuer Art nach „Neu einrichten“): keine Karte „Einrichtung n von m“, der Knopf sagt „Eingerichtet“
  replies.settings = { ...replies.settings, household_state: { state: 'ready', basics_done: 3, basics_total: 6 } };
  st.invalidateSettings();
  slot.innerHTML = '';
  await Card.fillOnboardingCard(slot);
  await HS.refreshHouseholdState({ force: true });
  await tick(20);
  t('eingerichtet: keine Karte „Einrichtung“, der Knopf „Eingerichtet“', !slot.querySelector('[data-role="onboarding-card"]') && badge().dataset.state === 'ready', slot.innerHTML.slice(0, 120));
  slot.remove();
}

// v3.14.0 — eine Änderung von anderswo (anderes Gerät, Home Assistant), ohne dass in diesem Tab etwas gespeichert wurde: Nach
// der nächsten Navigation (die Mindestpause ist vorbei) zählt der Knopf neu. Seit jedes Speichern selbst neu zählt
// (`et:data-written`), ist die Navigation der einzige Weg für solche Änderungen; das Szenario U1 sieht das nicht mehr.
{
  // was davor noch aussteht (gebündelte Abfragen, späte Antworten), ist durch; eine frische Abfrage mit dem alten Stand
  // macht jede ältere Antwort ungültig
  await new Promise(r => setTimeout(r, 800));
  await HS.refreshHouseholdState({ force: true });
  await new Promise(r => setTimeout(r, 300));
  replies.settings = { ...replies.settings, household_state: { state: 'setup', basics_done: 5, basics_total: 6 } };
  await new Promise(r => setTimeout(r, 400));
  t('Vorbedingung: ohne Navigation bleibt der Knopf beim alten Stand (eingerichtet)', badge().dataset.state === 'ready', text(badge()));
  const realNow = Date.now;
  Date.now = () => realNow() + HS.MIN_GAP_MS + 1000;
  try {
    window.dispatchEvent(new CustomEvent('et:route'));
    for (let i = 0; i < 120 && text(badge().querySelector('[data-role="hs-text"]')) !== 'Einrichtung 5 von 6'; i++) await new Promise(r => setTimeout(r, 25));
  } finally {
    Date.now = realNow;
  }
  t('Änderung von anderswo: nach einer Navigation zählt der Knopf neu (Einrichtung 5 von 6)',
    text(badge().querySelector('[data-role="hs-text"]')) === 'Einrichtung 5 von 6', text(badge()));
}

console.log(`\nhousehold-state: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
