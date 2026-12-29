// Browser-naher Test: lädt die echten View-ES-Module in JSDOM, ruft
// render() gegen den laufenden PHP-Backend-Server auf und prüft, dass
// echter DOM entsteht (kein Loading-Spinner, keine Exception). Fängt
// ReferenceErrors, kaputte DOM-Queries, Template- und Event-Bugs, die
// reine Backend-Shape-Tests NICHT sehen.
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';
import { guardServer } from './server-guard.mjs';   // v3.15.0 — Server endet mit der Suite
const __dir = dirname(fileURLToPath(import.meta.url));
const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');

const ROOT = resolve(__dir, '..', 'public', 'js');
// v3.4.0 — Testserver aus ET_TEST_HOST (parallele Läufe auf eigenem Port), sonst wie bisher :8899
const HOST = (process.env.ET_TEST_HOST || 'http://127.0.0.1:8899').replace(/\/$/, '');
// v3.14.0 (Tor, 03.12.) — ab so vielen Tagen einer Periode vergleicht die App mit derselben Spanne davor; aus der Quelle
const SAME_SPAN_MIN_DAYS = Number(/SAME_SPAN_MIN_DAYS = (\d+);/.exec(readFileSync(resolve(__dir, '..', 'src', 'Services', 'BillingPeriodService.php'), 'utf8'))?.[1]);
if (!(SAME_SPAN_MIN_DAYS > 0)) throw new Error('BillingPeriodService::SAME_SPAN_MIN_DAYS nicht gefunden');
let pass = 0, fail = 0;
const t = (n, ok, info = '') => {
  if (ok) { pass++; console.log(`  \u2713 ${n}${info ? ' \u2014 ' + info : ''}`); }
  else    { fail++; console.log(`  \u2717 ${n}${info ? ' \u2014 ' + info : ''}`); }
};

function freshDom() {
  const dom = new JSDOM(
    `<!DOCTYPE html><body data-app-version="1.3.0">
       <nav id="primary-nav"></nav>
       <main id="view"></main>
       <div id="toast-stack"></div>
       <div id="modal-root"></div>
     </body>`,
    { url: HOST + '/', pretendToBeVisual: true }
  );
  // JSDOM-Globals für die Module bereitstellen
  // v2.15.0 — history: Ansichten schreiben ihre Auswahl per replaceState in die Adresse
  for (const k of ['window', 'document', 'location', 'history',
                    'HTMLElement', 'Node', 'CustomEvent', 'Event',
                    'getComputedStyle']) {
    try { global[k] = dom.window[k]; }
    catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
  }
  // navigator ist in Node 22 ein read-only Getter → via defineProperty
  try {
    Object.defineProperty(global, 'navigator', {
      value: dom.window.navigator, configurable: true, writable: true,
    });
  } catch {}
  // fetch in die JSDOM-Window spiegeln. Node-natives fetch löst KEINE
  // relativen URLs auf; ein Browser tut das gegen die Seiten-URL.
  // api.js nutzt BASE='api.php' (relativ) — daher hier wie im Browser
  // gegen die JSDOM-Basis (dom.window.location) auflösen.
  const BASE_URL = (dom.window.location && dom.window.location.href)
    || HOST + '/';
  const nativeFetch = global.fetch;
  // v3.1.0 — Antwort sofort zu Ende lesen: Ein ungelesener Körper lässt undici in
  // der CI mit `assert(!this.paused)` abbrechen, wenn der PHP-Server die
  // Verbindung schließt (frontend-api-shape.test.js, gleiche Ursache).
  const buffered = async (r, init) => {
    const buf = await r.arrayBuffer();
    const empty = [101, 204, 205, 304].includes(r.status) || (init?.method || 'GET').toUpperCase() === 'HEAD';
    return new Response(empty ? null : buf, { status: r.status, statusText: r.statusText, headers: r.headers });
  };
  const browserLikeFetch = (input, init) => {
    try {
      if (typeof input === 'string' && !/^https?:\/\//i.test(input)) {
        input = new URL(input, BASE_URL).href;
      }
    } catch {}
    return nativeFetch(input, init).then(r => buffered(r, init));
  };
  try { dom.window.fetch = browserLikeFetch; }
  catch { Object.defineProperty(dom.window, 'fetch', { value: browserLikeFetch, configurable: true }); }
  // Importierte ES-Module (api.js) lösen fetch aus dem GLOBAL-Scope auf,
  // nicht aus window. Absolute URLs passieren den Wrapper unverändert,
  // der Modulgraph-Crawl (absolute URLs) bleibt damit intakt.
  global.fetch = browserLikeFetch;
  try { dom.window.matchMedia = () => ({ matches: false, addEventListener(){}, removeEventListener(){} }); } catch {}
  // Chart.js kommt im Browser per CDN-<script> als globales `Chart`.
  // JSDOM hat kein Canvas-2D — daher ein No-Op-Stub mit der von
  // components/chart.js genutzten Oberfläche (defaults, Konstruktor).
  // v2.15.0 — das Stub zeichnet Canvas und Konfiguration auf: Farben,
  // Teilmonate und Kurzbeschreibungen lassen sich so am echten Aufbau prüfen
  const ChartStub = function (canvas, config) {
    const inst = { canvas, config, destroyed: false, destroy() { this.destroyed = true; },
      update(){}, resize(){}, data: config?.data || {}, options: config?.options || {} };
    ChartStub.instances.push(inst);
    return inst;
  };
  ChartStub.instances = [];
  ChartStub.defaults = {
    color: '', borderColor: '',
    font: { family: '', size: 12 },
    plugins: { legend: { labels: { color: '' } },
               tooltip: { backgroundColor: '', borderColor: '' } },
    scale: { grid: {}, ticks: {} },
  };
  ChartStub.register = () => {};
  try { dom.window.Chart = ChartStub; } catch {}
  try { global.Chart = ChartStub; }
  catch { Object.defineProperty(global, 'Chart', { value: ChartStub, configurable: true, writable: true }); }
  // JSDOM bringt eigenes localStorage mit — nicht überschreiben.
  global.confirm = () => true;
  try { dom.window.confirm = global.confirm; } catch {}
  return dom;
}

async function renderView(modPath, params = [], ctx = {}) {
  const dom = freshDom();
  const view = global.document.getElementById('view');
  const mod = await import(modPath + '?t=' + Date.now());
  const cleanup = await mod.render(view, params, ctx);
  return { dom, view, cleanup };
}

(async () => {
  // ── 0. Modulgraph-Vorprüfung (Bug-1-Regression): app.js + ALLE
  //    transitiven Importe müssen über HTTP laden — ein falscher
  //    relativer Pfad (z. B. ./state.js in lib/) bricht sonst die
  //    ganze App, „Lade…" bleibt stehen. JSDOM-Direktimport sieht das
  //    NICHT, daher hier explizit gegen den Server prüfen.
  try {
    const seen = new Set(), bad = [];
    async function crawl(u) {
      if (seen.has(u)) return; seen.add(u);
      const r = await global.fetch(u);
      if (!r.ok) { bad.push(u + ' → HTTP ' + r.status); return; }
      const ct = r.headers.get('content-type') || '';
      if (!ct.includes('javascript')) { bad.push(u + ' → MIME ' + ct); return; }
      const src = await r.text();
      // v2.11.0 — auch dynamische Importe (der Router lädt die Ansichten bei Bedarf)
      const re = /(?:from\s+|import\(\s*)["']([^"']+)["']/g; let m;
      while ((m = re.exec(src))) {
        if (m[1].startsWith('.')) await crawl(new URL(m[1], u).href);
      }
    }
    await crawl(HOST + '/public/js/app.js');
    t('Modulgraph: app.js + alle Importe laden via HTTP', bad.length === 0,
      bad.length ? bad.join('; ') : seen.size + ' Module');
  } catch (e) { t('Modulgraph-Vorprüfung', false, e.message); }

  // ── 0b. i18n initialisieren (wie app.js). Ohne das liefert t() nur
  //    Übersetzungs-Keys statt echter Strings, und alle Text-Assertions
  //    unten würden fehlschlagen. Sprache: de (Default). freshDom() setzt
  //    vorher die document/fetch-Globals, die initI18n braucht.
  try {
    freshDom();
    const i18n = await import(`${ROOT}/lib/i18n.js`);
    await i18n.initI18n('de');
    t('i18n: de-Katalog geladen', i18n.t('nav.dashboard') === 'Übersicht',
      't(nav.dashboard)=' + i18n.t('nav.dashboard'));
  } catch (e) { t('i18n-Init', false, e.message); }

  // ── 1. Empfehlungen ──
  try {
    const { view } = await renderView(`${ROOT}/views/recommendations.js`);
    const html = view.innerHTML;
    t('recommendations: render ohne Exception', html.length > 50 && !html.includes('Lade Empfehlungen'));
    t('recommendations: Filter-Buttons vorhanden', view.querySelectorAll('.seg__btn').length >= 4);
    // Interaktion: Filter „Achtung" klicken — darf nicht werfen
    const warnBtn = [...view.querySelectorAll('.seg__btn')].find(b => b.dataset.sev === 'warning');
    if (warnBtn) { warnBtn.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true })); }
    t('recommendations: Filter-Klick ohne Exception', true);
    t('recommendations: Teil von Zu tun, ohne zweiten Seitenkopf', !view.querySelector('.view-header'));
  } catch (e) { t('recommendations: render', false, e.message); }

  // ── F1004 (v1.6.0): zentrale Zählerstand-Erfassung ──
  try {
    const { view } = await renderView(`${ROOT}/views/readings-entry.js`);
    const html = view.innerHTML;
    t('readings-entry: render ohne Exception',
      html.includes('Zählerstände') && !html.includes('Lade Zähler'));
    const cards = view.querySelectorAll('.reading-card');
    t('readings-entry: Zähler-Karten pro kumulativer Utility',
      cards.length >= 1, `${cards.length} Karten`);
    // numerische Tastatur fürs iPhone
    const counter = view.querySelector('[data-role="counter"]');
    t('readings-entry: Counter-Input mit inputmode=decimal',
      counter?.getAttribute('inputmode') === 'decimal');
    // Datum-Input default heute
    const date = view.querySelector('[data-role="date"]');
    t('readings-entry: Datum-Input vorhanden + ISO-Default',
      date?.type === 'date' && /^\d{4}-\d{2}-\d{2}$/.test(date?.value || ''));
    // sticky Save sichtbar (rows > 0)
    const sticky = view.querySelector('[data-role="sticky"]');
    t('readings-entry: Sticky-Save-Action sichtbar', sticky && !sticky.hidden);
    // Scope: keine Heizöl/Pellets-Karten
    const utils = [...cards].map(c => c.dataset.utility);
    t('readings-entry: keine Delivery-Utilities in Karten',
      !utils.includes('heizoel') && !utils.includes('pellets'),
      `utilities=${[...new Set(utils)].join(',')}`);
    // v2.4.2 — GitHub #21: Das Zählerstand-Feld für Gas trägt m³, nicht kWh.
    // Der Zähler zählt Kubikmeter; kWh ist die Einheit des VERBRAUCHS und
    // entsteht erst über den Umrechnungsfaktor. Bis v2.4.1 stand hier kWh —
    // wer dem Etikett folgte und selbst umrechnete, trug falsche Stände ein.
    const gasCard = [...cards].find(c => c.dataset.utility === 'gas');
    if (gasCard) {
      const label = gasCard.querySelector('.field--counter .field__label')?.textContent || '';
      t('readings-entry: Gas-Zählerstand ist in m³ beschriftet',
        label.includes('m³') && !label.includes('kWh'),
        `label="${label.trim()}"`);
    }
    // v2.12.0 (Review UI-15, UI-33)
    const first = cards[0];
    t('readings-entry: Datum je Karte eingeklappt hinter „Anderes Datum"',
      first?.querySelector('[data-role="date-wrap"]')?.hidden === true && !!first?.querySelector('[data-action="toggle-date"]'));
    t('readings-entry: kein Beispielwert als Platzhalter', !counter?.hasAttribute('placeholder'));
    const counters = [...view.querySelectorAll('[data-role="counter"]')];
    t('readings-entry: Weiter-Taste bis zum letzten Feld',
      counters.length < 2 || (counters[0].getAttribute('enterkeyhint') === 'next' && counters.at(-1).getAttribute('enterkeyhint') === 'done'));
    counter.value = 'abc';
    view.querySelector('[data-action="save-all"]').dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
    await new Promise(r => setTimeout(r, 150));
    const err = first.querySelector('[data-role="error"]');
    t('readings-entry: Fehler sichtbar am Feld', err && !err.hidden && err.textContent.length > 5 && counter.getAttribute('aria-invalid') === 'true');

    // Direktsprung je Zähler (#/zaehlerstaende?meter=…)
    const wanted = cards[cards.length - 1]?.dataset.meterId;
    const { view: v2 } = await renderView(`${ROOT}/views/readings-entry.js`, [], { query: new URLSearchParams('meter=' + wanted) });
    t('readings-entry: Direktsprung markiert den Zähler',
      v2.querySelector('.reading-card--focus')?.dataset.meterId === wanted, `meter=${wanted}`);
  } catch (e) { t('readings-entry: render', false, e.message); }

  // ── v3.1.0 (H2, FE-32/MKT-08) — Foto-Knopf; ohne Verbindung einreihen,
  //    Badge zählt, beim Nachsenden kommt jeder Stand genau einmal an ──
  try {
    const outbox = await import(`${ROOT}/lib/outbox.js`);
    const { api } = await import(`${ROOT}/api.js`);
    const { formatForInput } = await import(`${ROOT}/lib/format.js`);
    outbox.useStore(outbox.memoryStore());
    const { view } = await renderView(`${ROOT}/views/readings-entry.js`);
    const photo = view.querySelector('[data-role="photo"]');
    t('readings-entry: Foto-Knopf öffnet die Kamera (accept=image/*, capture)',
      photo?.getAttribute('accept') === 'image/*' && photo?.getAttribute('capture') === 'environment');
    const rows = (await api.readingsOverview()).rows;
    const today = new Date().toISOString().slice(0, 10);
    const rowOf = (c) => rows.find(x => x.utility === c.dataset.utility && x.meter_id === c.dataset.meterId);
    // Karten ohne Stand von heute (der löste die Rückfrage „ersetzen?“ aus)
    const cards = [...view.querySelectorAll('.reading-card')]
      .filter(c => { const l = rowOf(c)?.last_reading; return !l || l.date < today; }).slice(0, 2);
    const before = {};
    for (const c of cards) {
      const r = rowOf(c);
      before[c.dataset.meterId] = (await api.readings(r.utility, r.meter_id)).length;
      // derselbe Wert wie zuletzt: keine Rückfrage (weder kleiner noch Sprung)
      c.querySelector('[data-role="counter"]').value = formatForInput(r.last_reading?.counter ?? 0);
    }
    let badge = null;
    global.window.addEventListener('et:outbox', (e) => { badge = e.detail; });
    const realFetch = global.fetch;
    global.fetch = (input, init) => (init?.method && init.method !== 'GET')
      ? Promise.reject(new TypeError('Failed to fetch')) : realFetch(input, init);
    global.document.querySelectorAll('.toast').forEach(el => el.remove());
    view.querySelector('[data-action="save-all"]').dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
    for (let i = 0; i < 40 && (await outbox.count()) < 2; i++) await new Promise(r => setTimeout(r, 50));
    await new Promise(r => setTimeout(r, 50));
    // v3.15.0 (#118) — offline mit leerer Karte: nur die Meldung der Warteschlange, nicht dazu „nichts zu speichern“
    for (let i = 0; i < 40 && !global.document.querySelector('#toast-stack .toast'); i++) await new Promise(r => setTimeout(r, 50));
    await new Promise(r => setTimeout(r, 150));
    global.fetch = realFetch;
    const toasts = [...global.document.querySelectorAll('#toast-stack .toast')].map(el => el.textContent.replace(/\s+/g, ' ').trim());
    t('readings-entry offline mit leerer Karte: nur eine Meldung, die der Warteschlange',
      view.querySelectorAll('.reading-card').length > cards.length && toasts.length === 1
        && /2 Stände warten auf Verbindung/.test(toasts[0]) && !toasts.some(x => /nichts zu speichern/.test(x)), JSON.stringify(toasts));
    t('readings-entry offline: zwei Stände eingereiht, Badge 2',
      (await outbox.count()) === 2 && badge === 2, `count=${await outbox.count()}, badge=${badge}`);
    t('readings-entry offline: Karten zeigen „wartet“, Liste „Noch nicht gespeichert“',
      cards.every(c => c.querySelector('.reading-card__status--warn')) && view.querySelectorAll('.outbox-item').length === 2
        && !view.querySelector('[data-role="outbox"]').hidden);
    const refs = (await outbox.list()).map(e => e.client_ref);
    const res = await outbox.flush(api);
    const again = await outbox.flush(api);
    const after = {};
    for (const c of cards) {
      const list = await api.readings(c.dataset.utility, c.dataset.meterId);
      after[c.dataset.meterId] = list.length;
      // aufräumen: spätere Ansichten rechnen mit den Demo-Daten
      for (const r of list.filter(x => refs.includes(x.client_ref))) await api.deleteReading(c.dataset.utility, r.id);
    }
    t('readings-entry online: beide genau einmal gespeichert, Badge 0',
      res.sent === 2 && again.sent === 0 && badge === 0
        && cards.every(c => after[c.dataset.meterId] === before[c.dataset.meterId] + 1),
      JSON.stringify({ sent: res.sent, before, after }));
  } catch (e) { t('readings-entry: Offline-Warteschlange', false, e.message); }

  // ── v3.1.0 (H3) — Zeitraum-Karte in der Erfassung, Ansicht „Mietverhältnis" ──
  try {
    const { api } = await import(`${ROOT}/api.js`);
    const state = await import(`${ROOT}/state.js`);
    const before = await api.settings();
    await api.updateSettings({ active_utilities: [...(before.active_utilities || []), 'waerme'], wohnverhaeltnis: 'miete' });
    const pm = await api.createMeter('waerme', { name: 'UVI', capture: 'period', installed_on: '2020-01-01' });
    try {
      const { view } = await renderView(`${ROOT}/views/readings-entry.js`);
      const card = view.querySelector(`.reading-card[data-meter-id="${pm.id}"]`);
      t('readings-entry: Zeitraum-Zähler bekommt Monat + Verbrauch statt Stand',
        card?.dataset.capture === 'period' && card.querySelector('input[type="month"][data-role="month"]') && card.querySelector('[data-ref="average_user"]'));

      state.invalidateSettings?.();
      const ten = await api.createTenancy({ start: '2024-01-01', meter_ids: { heat: [pm.id] },
        prepayments: [{ from: '2024-01-01', heating_eur_month: 100, operating_eur_month: 50 }] });
      const { view: tv } = await renderView(`${ROOT}/views/tenancy.js`);
      t('tenancy: Budget, Stammdaten und Abrechnungen',
        tv.querySelector('.view-header__title')?.textContent.includes('Mietverhältnis') && tv.querySelectorAll('.card').length >= 3
          && tv.querySelector('#st-new') && tv.querySelector('#ten-edit'), `${tv.querySelectorAll('.card').length} Karten`);
      // v3.12.0 (Sichtung M1) — Monatstabelle in Kundensicht wie überall (+ Guthaben, − Nachzahlung), mit Legende
      // darunter. Die Rechengröße der API ist umgekehrt (positiv = Nachzahlung).
      const bud = (await (await fetch(`${HOST}/api/tenancies/${encodeURIComponent(ten.id)}/budget`)).json()).data;
      const legend = tv.querySelector('[data-role="tenancy-legend"]');
      // v3.15.0 (Feinschliff fs3, fs-F7) — die Monate im einen Aufklapper der App (zu)
      const monthRows = [...(legend?.closest('section.fold[data-fold="tenancy-months"]:not(.fold--open)')?.querySelectorAll('tbody tr') || [])];
      const mi = (bud?.months || []).findIndex(m => Math.abs(Number(m.balance_eur)) >= 0.01);
      const raw = Number(bud?.months?.[mi]?.balance_eur);
      const cell = (monthRows[mi]?.querySelector('td:last-child')?.textContent || '').trim();
      t('tenancy: Monatstabelle mit Legende „+ zu viel gezahlt, − zu wenig gezahlt“ (E79)', /\+\s*zu viel gezahlt/.test(legend?.textContent || '')
        && /−\s*zu wenig gezahlt/.test(legend?.textContent || '') && monthRows.length === (bud?.months || []).length, legend?.textContent || 'keine Legende');
      t('tenancy: Monatstabelle zeigt das Vorzeichen in Kundensicht', mi >= 0 && (raw > 0 ? /^−/.test(cell) : /^\+/.test(cell)), `${cell} (Rechengröße ${raw})`);
      tv.querySelector('#st-new').dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
      await new Promise(r => setTimeout(r, 50));
      t('tenancy: Formular „Abrechnung erfassen" öffnet', !!global.document.querySelector('#st-form'));
      global.document.querySelector('.modal__close')?.click();
      const nav = await import(`${ROOT}/lib/nav-model.js`);
      t('nav: Seite Mietverhältnis nur zur Miete',
        nav.sectionPages('costs', { tenant: true }).some(p => p.view === 'tenancy') && !nav.sectionPages('costs', {}).some(p => p.view === 'tenancy'));
      await api.deleteTenancy(ten.id);
    } finally {
      await api.deleteMeter('waerme', pm.id).catch(() => {});
      await api.updateSettings({ active_utilities: before.active_utilities, wohnverhaeltnis: before.wohnverhaeltnis || 'eigentum' });
    }
  } catch (e) { t('H3: Zeitraum-Karte / Mietverhältnis', false, e.message); }

  // ── 2. Termine ──
  try {
    const { view } = await renderView(`${ROOT}/views/reminders.js`);
    const html = view.innerHTML;
    t('reminders: render ohne Exception', html.includes('Termine') && !html.includes('Lade Termine'));
    t('reminders: + Termin-Button vorhanden', !!view.querySelector('#rem-add'));
    t('reminders: Kalender-Abo anbietbar (H1)', !!view.querySelector('#rem-subscribe'));
    // Modal öffnen — fängt Modal-Wiring-Bugs (Lesson v1.0.4)
    view.querySelector('#rem-add')?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
    const modal = global.document.querySelector('#modal-root .modal');
    t('reminders: Termin-Modal öffnet', !!modal);
    t('reminders: Modal hat Speichern-Button', !!global.document.querySelector('#modal-root [data-act="save"]'));
    // v2.12.0 (Review UI-22) — Fehler am Feld, nicht im Toast
    global.document.querySelector('#modal-root #f-title').value = '';
    global.document.querySelector('#modal-root [data-act="save"]').dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
    await new Promise(r => setTimeout(r, 50));
    const msg = global.document.querySelector('#modal-root #f-title-msg');
    t('reminders: Pflichtfeld-Fehler steht am Feld', msg && !msg.hidden && msg.textContent.length > 3);
    // v2.12.0 (Review UI-20, UI-22) — Seitenkopf wie überall, Namen in den Vorlesetexten
    t('reminders: einheitlicher Seitenkopf', !!view.querySelector('.view-header .view-header__title'));
    const doneBtn = view.querySelector('[data-done]');
    t('reminders: „Erledigt" nennt den Termin', !doneBtn || /: .+/.test(doneBtn.getAttribute('aria-label') || ''));
  } catch (e) { t('reminders: render', false, e.message); }

  // ── 2a. v3.5.0 (N1025) — Kalender-Abo unter Home-Assistant-Ingress: Die
  //    Ingress-Adresse braucht eine HA-Sitzung, kein Kalender kann sie abrufen.
  //    Dann die Adresse im Netz von Home Assistant (wie die HA-Vorlagen) samt
  //    Hinweis; ohne Ingress bleibt alles wie bisher.
  try {
    const calendarDialog = async (ingressHost) => {
      const { view } = await renderView(`${ROOT}/views/reminders.js`);
      if (ingressHost) {
        global.document.head.insertAdjacentHTML('beforeend', `<meta name="et-ingress-host" content="${ingressHost}">`);
      }
      view.querySelector('#rem-subscribe')?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
      for (let i = 0; i < 40 && !global.document.querySelector('#modal-root #cal-https'); i++) {
        await new Promise(r => setTimeout(r, 50));
      }
      return {
        https: global.document.querySelector('#modal-root #cal-https')?.value || '',
        webcal: global.document.querySelector('#modal-root #cal-webcal')?.value || '',
        hint: global.document.querySelector('#modal-root #cal-ingress-hint')?.textContent || '',
      };
    };
    const plain = await calendarDialog(null);
    t('Kalender-Abo ohne Ingress: Adresse der Seite, kein Hinweis',
      plain.https.startsWith(`${HOST}/api.php/api/calendar.ics`) && plain.hint === '', plain.https);
    const ingress = await calendarDialog('1a2b3c4d-energietracker');
    t('Kalender-Abo unter Ingress: Adresse im Netz von Home Assistant',
      ingress.https.startsWith('http://1a2b3c4d-energietracker/api.php/api/calendar.ics')
        && ingress.webcal.startsWith('webcal://1a2b3c4d-energietracker/api.php/api/calendar.ics'), ingress.https);
    t('Kalender-Abo unter Ingress: Hinweis auf den direkten Port', ingress.hint.includes('/api.php'), ingress.hint);
  } catch (e) { t('Kalender-Abo unter Ingress', false, e.message); }

  // ── 3. Tarifvergleich (v2.3.0: Wechselentscheidung + Rückblick) ──
  try {
    const { view } = await renderView(`${ROOT}/views/tariff.js`);
    const html = view.innerHTML;
    t('tariff: render ohne Exception', html.includes('Wechsel prüfen'));
    t('tariff: Verbrauchsart-Selektor', !!view.querySelector('#t-util'));
    // v2.12.0 (Review UI-20) — gestaltete Auswahlfelder, Seitenkopf wie überall
    t('tariff: Auswahlfelder gestaltet', view.querySelector('#t-util')?.classList.contains('select'));
    t('tariff: einheitlicher Seitenkopf', !!view.querySelector('.view-header .view-header__title'));
    // kurz warten, bis loadAll() beide Blöcke nachzieht
    await new Promise(r => setTimeout(r, 500));

    const sw = view.querySelector('#t-switch');
    t('tariff: Wechselblock gefüllt',
      sw && sw.innerHTML.length > 30 && !sw.innerHTML.includes('Lade Vergleich'));

    // Der erwartete Jahresverbrauch ist die Zahl, mit der der Nutzer zum
    // Vergleichsportal geht — fehlt sie, ist der ganze Ablauf tot.
    t('tariff: erwarteter Jahresverbrauch sichtbar',
      !!view.querySelector('.switch-bignum strong'));
    t('tariff: Verbrauch kopierbar', !!view.querySelector('#t-copy-consumption'));
    t('tariff: Wechseltermin wählbar', !!view.querySelector('#t-switch-date'));
    // v3.1.0 (H5, MKT-24) — Angaben für den Wechsel mit Kopierknopf
    const cl = view.querySelector('#t-checklist');
    t('tariff: Checkliste für den Wechsel mit letztem Stand', !!cl?.querySelector('#t-copy-checklist') && /Letzter Zählerstand/.test(cl.textContent),
      (cl?.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 90));

    // Der Rückblick ist eingeklappt, muss aber existieren und Zeilen tragen.
    const retro = view.querySelector('.retro-block');
    t('tariff: Rückblick vorhanden', !!retro);
    t('tariff: Rückblick trägt Zeilen',
      !retro || retro.querySelectorAll('tbody tr').length > 0);
    // v2.12.0 (Review UI-31) — nur Jahre mit Daten, kein rohes „2024-01"
    const years = [...view.querySelectorAll('#t-year option')].map(o => o.value).filter(Boolean);
    t('tariff: Rückblick bietet nur Jahre mit Daten', years.length >= 1 && years.length < 7, years.join(','));
    t('tariff: Zeitraum ohne ISO-Monat', !/\d{4}-\d{2}\b/.test(retro?.querySelector('.toolbar--sub .muted')?.textContent || ''));
    // v3.15.0 (Feinschliff fs3, Lücke aus fs) — die Wahl eines Jahres zeichnet den Rückblick neu; er bleibt offen
    const ySel = view.querySelector('#t-year');
    if (ySel && years.length) {
      ySel.value = years[years.length - 1];
      ySel.dispatchEvent(new global.window.Event('change'));
      for (let i = 0; i < 40 && !view.querySelector('.retro-block.fold--open'); i++) await new Promise(r => setTimeout(r, 50));
    }
    t('tariff: Rückblick bleibt nach der Jahreswahl offen', !ySel || !!view.querySelector('.retro-block.fold--open #t-year'),
      view.querySelector('.retro-block')?.className);
    // v3.12.0 — „Lohnt sich“ mit Richtung: ab (darüber günstiger) oder bis (nur darunter günstiger)
    const tm = await import(`${ROOT}/views/tariff.js?be=${Date.now()}`);
    t('tariff: Lohnt sich nennt die Richtung', tm.breakEvenLabel('above', '900') === 'ab 900' && tm.breakEvenLabel('below', '600') === 'bis 600',
      `${tm.breakEvenLabel('above', '900')} / ${tm.breakEvenLabel('below', '600')}`);
    const heads = [...view.querySelectorAll('#t-switch thead th')].map(th => th.textContent.trim());
    t('tariff: Spalte heißt „Lohnt sich“', heads.length === 0 || heads.some(h => h.startsWith('Lohnt sich')), heads.join(' | '));
  } catch (e) { t('tariff: render', false, e.message); }

  // v3.15.0 (B3, E54) — „§ 14a: Modul 1 oder 2?“ unter Wechsel prüfen, nur Strom; die Rechnung kommt vom Server
  // (GET /api/para14a), jede Eingabe fragt neu, gespeichert wird nichts
  try {
    const api14 = await (await global.fetch(HOST + '/api.php/api/para14a')).json().then(d => d.data ?? d);
    // Sprung mit Verbrauchsart wie aus der Karte Modul 3 der Flexibilität (#/tariffs?utility=strom)
    const fx = await import(`${ROOT}/views/flexibility.js?m3=${Date.now()}`);
    const m3 = fx.module3Card({ name: 'Wärmepumpe', total: { low_kwh: 1, high_kwh: 1, standard_kwh: 1, saving_eur: 1 } });
    t('§ 14a: Karte Modul 3 verweist auf „Modul 1 oder 2?“', /href="#\/tariffs\?utility=strom"/.test(m3) && m3.includes('Modul 1 oder 2'));
    const { view } = await renderView(`${ROOT}/views/tariff.js`, [], { query: new URLSearchParams('utility=strom') });
    await new Promise(r => setTimeout(r, 900));
    t('§ 14a: Sprung öffnet Wechsel prüfen für Strom', view.querySelector('#t-util')?.value === 'strom', view.querySelector('#t-util')?.value);
    const card = view.querySelector('#t-14a [data-role="para14a"]');
    t('§ 14a: Karte erscheint genau dann, wenn der Server ein Gerät kennt', !!card === !!api14.supported, `supported=${api14.supported}`);
    if (card) {
      t('§ 14a: Titel und ⓘ des Glossars', card.querySelector('.card__title')?.textContent.includes('Modul 1 oder 2')
        && !!card.querySelector('.card__title .info-btn[data-glossary="module14a"]'));
      t('§ 14a: Gerät und Jahr wählbar', card.querySelectorAll('[data-role="p14-device"] option').length === api14.devices.length
        && card.querySelectorAll('[data-role="p14-year"] option').length === api14.years.length);
      const set = (key, v) => { const el = card.querySelector(`[data-p14="${key}"]`); el.value = v; el.dispatchEvent(new global.window.Event('input')); };
      card.querySelector('[data-role="p14-own"]').checked = true;
      card.querySelector('[data-role="p14-own"]').dispatchEvent(new global.window.Event('change'));
      set('ap_ct', '9,52');
      set('kwh', '4500');
      set('module1_eur', '151,40');   // unabhängig vom Beispielhaushalt
      // v3.15.1 (#149) — nur dieses Feld nimmt ein Minus (Tastatur mit Minus), die übrigen bleiben ab 0
      const bad = (key, v) => { set(key, v); return card.querySelector(`[data-p14="${key}"]`).getAttribute('aria-invalid') === 'true'; };
      t('§ 14a (#149): Modul 3 darf unter 0 liegen, Netzbezug nicht', !bad('module3_eur', '-20,5') && bad('kwh', '-1')
        && card.querySelector('[data-p14="module3_eur"]').getAttribute('inputmode') === 'text' && card.querySelector('[data-p14="kwh"]').getAttribute('inputmode') === 'decimal');
      set('kwh', '4500');
      set('module3_eur', '0');
      await new Promise(r => setTimeout(r, 1200));
      const res = card.querySelector('[data-role="p14-result"]');
      const tiles = res?.querySelectorAll('.tile') || [];
      // Beispiel 2 der Handrechnung: 0,6 × 9,52 ct × 4.500 kWh − 151,40 € = 105,64 € für Modul 2, lohnt ab 2.651 kWh
      t('§ 14a: drei Kacheln nach der Eingabe', tiles.length === 3, res?.textContent.replace(/\s+/g, ' ').slice(0, 120));
      t('§ 14a: Unterschied und „lohnt ab“ wie die Handrechnung', /105,64/.test(res?.querySelector('[data-role="p14-diff"]')?.textContent || '')
        && /2\.651 kWh/.test(res?.querySelector('[data-role="p14-break-even"]')?.textContent || ''), res?.textContent.replace(/\s+/g, ' ').slice(0, 160));
      const way = card.querySelector('[data-role="p14-way"]')?.textContent || '';
      t('§ 14a: Rechenweg mit den Zahlen der Rechnung', /laut Preisblatt/.test(way) && /40\s?% von 9,52\sct/u.test(way), way.replace(/\s+/g, ' ').slice(0, 120));
      // v3.15.0 (Feinschliff fs3, fs-F7) — im einen Aufklapper der App (zu), nicht mehr als <details>
      const details = card.querySelector('section.fold[data-fold="p14-details"]:not(.fold--open)')?.textContent || '';
      t('§ 14a: Quelle mit „keine Rechtsberatung“', /BK8-22\/010-A/.test(card.querySelector('[data-role="p14-source"]')?.textContent || '')
        && /keine Rechtsberatung/.test(details), details.replace(/\s+/g, ' ').slice(-120));
      // Geleert gilt wieder die Vorbelegung und steht wieder im Feld: der Arbeitspreis aus dem Betrag (151,40 € → 9,52 ct),
      // der Netzbezug aus der Messung (ohne sie nur „lohnt ab“)
      set('ap_ct', '');
      set('kwh', '');
      await new Promise(r => setTimeout(r, 1200));
      const apEl = card.querySelector('[data-p14="ap_ct"]');
      const kwhEl = card.querySelector('[data-p14="kwh"]');
      const kwhPre = api14.prefill?.kwh?.value ?? null;
      const be = card.querySelector('[data-role="p14-break-even"]')?.textContent || '';
      t('§ 14a: geleertes Feld zeigt wieder die Vorbelegung', apEl?.value === '9,52' && 'auto' in apEl.dataset
        && (kwhPre === null ? kwhEl?.value === '' && /Betrag in Euro/.test(be) : kwhEl?.value !== '' && 'auto' in kwhEl.dataset),
        `ap=${apEl?.value} kwh=${kwhEl?.value} (vorbelegt ${kwhPre})`);
      // v3.15.0 (b3b-F2) — mit PV und ohne eigenen Zählpunkt: Aufbau des neuen Zählpunkts; daneben die drei Felder des
      // verlorenen Eigenverbrauchs
      const np = card.querySelector('[data-role="p14-new-point"]');
      t('§ 14a (b3b): Auswahl des Aufbaus genau mit PV', !!np === !!api14.pv, `pv=${api14.pv}`);
      if (np) {
        card.querySelector('[data-role="p14-own"]').checked = false;
        card.querySelector('[data-role="p14-own"]').dispatchEvent(new global.window.Event('change'));
        const vis = (k) => !card.querySelector(`[data-p14="${k}"]`)?.closest('.field')?.hidden;
        const before = vis('solar_kwh');
        np.value = 'parallel';
        np.dispatchEvent(new global.window.Event('change'));
        t('§ 14a (b3b): daneben zeigt Sonnenstrom, Arbeitspreis und Vergütung', !before && vis('solar_kwh') && vis('household_ct') && vis('feed_in_ct')
          && !card.querySelector('[data-role="p14-new-point-wrap"]').hidden, `vorher ${before}`);
        // zurück auf die Vorgabe: keine Angabe `new_point` in der Anfrage (dieselbe wie ohne Wahl, die Pages-Demo hat sie)
        const urls = [];
        const origFetch = global.fetch;
        global.fetch = (u, o) => { if (String(u).includes('/api/para14a')) urls.push(String(u)); return origFetch(u, o); };
        try {
          np.value = 'cascade';
          np.dispatchEvent(new global.window.Event('change'));
          await new Promise(r => setTimeout(r, 900));
        } finally { global.fetch = origFetch; }
        t('§ 14a (b3b): Vorgabe des Aufbaus geht nicht als Parameter mit', urls.length > 0 && urls.every(u => !u.includes('new_point')), urls.join(' | '));
      }
    }
    // v3.15.0 (b3b, #89) — § 14a vollständig: Ergebnisteile aus einer Antwort (ohne Server), Handrechnungen aus
    // Para14aCompleteTest und DePara14aParallelTest
    const p14m = await import(`${ROOT}/components/para14a-card.js?b3b=${Date.now()}`);
    const okR = { status: 'ok', own_point: false, module1_source: 'formula', ap_ct: 9.52, module1_eur: 151.4, module1_total_eur: 151.4, module3_eur: 0,
      module2_saving_ct: 5.712, levy_applies: false, extra_cost_eur: 194, module2_total_eur: 1.35, advantage_eur: -150.05, break_even_kwh: 5972,
      kwh: 4000, flags: [], new_point: 'parallel', solar_kwh: 500, household_ct: 30, feed_in_ct: 8.2, self_use_loss_eur: 109 };
    const resB3b = p14m.resultHtml({ result: okR, module3_assumed: { value: 35.04, year: 2025, label: 'Preisblatt 2027' },
      result_assumed: { status: 'ok', module1_total_eur: 186.44, advantage_eur: 70.6, break_even_kwh: 3265 },
      dynamic: { basis: 'profile', year: 2025, own_ct: 14.286, market_ct: 17.5, advantage_eur: 197.1, energy_charts: true } });
    const host = global.document.createElement('div');
    host.innerHTML = resB3b;
    const txt = (role) => (host.querySelector(`[data-role="${role}"]`)?.textContent || '').replace(/\s+/g, ' ');
    t('§ 14a (b3b): Modul 2 abzüglich verlorenem Eigenverbrauch', /verlorenem Eigenverbrauch/.test(txt('p14-m2')), txt('p14-m2'));
    t('§ 14a (b3b): angenommenes Modul 3 als eigene Zeile', /„Preisblatt 2027“/.test(txt('p14-assumed')) && /35,04/.test(txt('p14-assumed'))
      && /186,44/.test(txt('p14-assumed')) && /Modul 2 spart dann 70,60/.test(txt('p14-assumed')), txt('p14-assumed'));
    t('§ 14a (b3b): dynamischer Tarif nur fürs Gerät, Rn. 118 und Betrag', /Rn\. 118/.test(txt('p14-dynamic')) && /197,10/.test(txt('p14-dynamic'))
      && /14,29 statt 17,50 ct/.test(txt('p14-dynamic')) && /SMARD/.test(txt('p14-dynamic-source')) && /Energy-Charts/.test(txt('p14-energy-charts'))
      && /günstiger als das Monatsmittel/.test(txt('p14-dynamic')), txt('p14-dynamic'));
    host.innerHTML = p14m.resultHtml({ result: okR, dynamic: { basis: 'offer', label: 'Dynamisch', months: 12, delta_eur: -12.5, delta_eur_low: -30, delta_eur_high: 4 } });
    t('§ 14a (b3b): Angebot am eigenen Zählpunkt mit Spanne', /„Dynamisch“/.test(txt('p14-dynamic')) && /12 Monaten 12,50 € weniger/.test(txt('p14-dynamic')),
      txt('p14-dynamic'));
    host.innerHTML = p14m.resultHtml({ result: okR, module3_assumed: { value: null, year: 2025, label: 'Preisblatt 2027', reason: 'no_intervals' }, dynamic: { basis: null } });
    t('§ 14a (b3b): ohne Viertelstunden sagt die Karte, was fehlt', /fehlen Viertelstunden/.test(txt('p14-assumed')) && /Viertelstunden des Geräts/.test(txt('p14-dynamic'))
      && !host.querySelector('[data-role="p14-dynamic-source"]'));
    // v3.15.1 (#149) — Modul 3 kostet mehr, als es spart: Verlust in der Kachel, daneben das Ergebnis ohne Modul 3
    const lossR = { ...okR, own_point: true, module3_eur: -70.08, module1_total_eur: 81.32, module2_total_eur: 257.04, advantage_eur: 175.72, break_even_kwh: 1424,
      self_use_loss_eur: null, without_module3: { module1_total_eur: 151.4, advantage_eur: 105.64, break_even_kwh: 2651 } };
    host.innerHTML = p14m.resultHtml({ result: lossR });
    t('§ 14a (#149): Verlust aus Modul 3 steht in der Kachel Modul 1', /81,32/.test(txt('p14-m1')) && /Darin Modul 3: [-−]70,08/.test(txt('p14-m1')), txt('p14-m1'));
    t('§ 14a (#149): daneben das Ergebnis ohne Modul 3', /Modul 3 kostet dich unterm Strich 70,08/.test(txt('p14-module3-loss'))
      && /Ohne Modul 3 gerechnet: Modul 2 spart 105,64\s€ im Jahr mehr\./.test(txt('p14-module3-loss')), txt('p14-module3-loss'));
    host.innerHTML = p14m.resultHtml({ result: { ...lossR, without_module3: { module1_total_eur: 300, advantage_eur: -42.96, break_even_kwh: 5253 } } });
    t('§ 14a (#149): ohne Modul 3 kann Modul 1 vorn liegen', /Modul 1 spart 42,96\s€ im Jahr mehr\./.test(txt('p14-module3-loss')), txt('p14-module3-loss'));
    host.innerHTML = p14m.resultHtml({ result: { ...okR, module3_eur: 40, without_module3: null } });
    t('§ 14a (#149): bei einem Gewinn kein Satz daneben', /Darin Modul 3: 40,00/.test(txt('p14-m1')) && !host.querySelector('[data-role="p14-module3-loss"]'), txt('p14-m1'));
    host.innerHTML = p14m.resultHtml({ result: okR, module3_assumed: { value: -17.52, year: 2025, label: 'Preisblatt' }, result_assumed: { status: 'ok', module1_total_eur: 133.88, advantage_eur: 123.16, break_even_kwh: 2344 } });
    t('§ 14a (#149): angenommenes Modul 3 mit Verlust heißt „kostet“', /Modul 3 kostet unterm Strich 17,52/.test(txt('p14-assumed')), txt('p14-assumed'));
    host.innerHTML = p14m.wayHtml({ result: okR, prefill: { kwh: { basis: 'intervals', year: 2025, grid_kwh: 3500, consumption_kwh: 4000 } } });
    const ib = host.querySelector('.info-btn[data-info-text]');
    t('§ 14a (b3b): Rechenweg nennt die Regel, ⓘ mit Rn. 117 und Z1 − Z2', /Sonne deckt zuerst den Haushalt/.test(host.textContent)
      && /Rn\. 117/.test(ib?.dataset.infoText || '') && /Z1 − Z2/.test(ib?.dataset.infoText || '') && /109,00/.test(host.textContent),
      host.textContent.replace(/\s+/g, ' ').slice(0, 200));
    // E55 — Kennung „§ 14a Modul 2“ im Vertragsformular (Stufe Experte): gespeichert als grid_module2, danach zurück
    const apiC = await import(`${ROOT}/api.js`);
    const cv = await renderView(`${ROOT}/views/contracts.js`, ['strom']);
    await new Promise(r => setTimeout(r, 400));
    const target = (await apiC.api.contracts('strom')).find(c => !c.is_shadow && !(c.grid_reduction || []).length
      && cv.view.querySelector(`[data-edit-contract="${c.id}"]`));
    cv.view.querySelector(`[data-edit-contract="${target?.id}"]`)?.click();
    await new Promise(r => setTimeout(r, 400));
    const cform = global.document.querySelector('#modal-root #contract-form');
    const m2 = cform?.querySelector('[data-role="grid-module2"] [name="grid_module2"]');
    if (m2) m2.checked = true;
    for (const el of cform?.elements || []) {
      if (el.name && !(el.name in cform)) Object.defineProperty(cform, el.name, { get: () => cform.elements.namedItem(el.name), configurable: true });
    }
    global.document.querySelector('#modal-root [data-act="save"]')?.click();
    for (let i = 0; i < 30 && global.document.querySelector('#modal-root #contract-form'); i++) await new Promise(r => setTimeout(r, 50));
    const saved = (await apiC.api.contracts('strom')).find(c => c.id === target?.id);
    t('§ 14a: Kennung Modul 2 im Vertrag (Stufe Experte, Kästchen in Satzschreibung) wird gespeichert',
      !!m2 && m2.closest('[data-role="grid-module2"]')?.dataset.minLevel === 'expert' && !!m2.closest('label.check') && saved?.grid_module2 === true,
      String(saved?.grid_module2));
    if (global.document.querySelector('#modal-root #contract-form')) global.document.querySelector('.modal [data-act="cancel"]')?.click();
    if (target) await apiC.api.updateContract('strom', target.id, { grid_module2: false });
  } catch (e) { t('§ 14a: Karte', false, e.message); }

  // ── 4. Dashboard (Chart-Stub, Insight-Karten) ──
  try {
    const { view } = await renderView(`${ROOT}/views/dashboard.js`);
    const html = view.innerHTML;
    t('dashboard: render ohne Exception', html.includes('\u00dcbersicht'));
    t('dashboard: Verbrauchskarten vorhanden', view.querySelectorAll('.card').length >= 1);
    const canvas = view.querySelector('#dash-chart');
    t('dashboard: Chart-Canvas eingebunden', !!canvas);
    // v2.10.0 — Effizienzkarte mit der zweiten Zahl (energieausweis-nah); v3.12.0 (M4) — unter Auswertungen › Kennzahlen
    const { view: fig } = await renderView(`${ROOT}/views/figures.js`);
    t('Kennzahlen: Effizienz mit energieausweis-naher Kennzahl', !!fig.querySelector('.dash-eff__cert'));
    // v3.5.0 — Verfahren des Rechentags: ⓘ nennt Basis und verlangte Monate; vor
    // einem neuen Verfahren (GModG ab 2027) steht darunter die Vorschau
    const effApi = await (await global.fetch(HOST + '/api.php/api/benchmarks/efficiency')).json().then(d => d.data ?? d);
    const cert = effApi.certificate;
    const certInfo = fig.querySelector('.dash-eff__cert .info-btn')?.getAttribute('data-info-text') || '';
    t('Kennzahlen: ⓘ der Kennzahl nennt Basis und Datenzeitraum des Verfahrens',
      !!cert && certInfo.includes(cert.fuel_basis === 'hs' ? 'nach Brennwert' : 'nach Heizwert')
        && certInfo.includes(`verlangt ${cert.months_required} Monate`), certInfo);
    const upLine = fig.querySelector('[data-role="cert-upcoming"]');
    t('Kennzahlen: Vorschau auf das neue Verfahren genau dann, wenn die API eine liefert',
      cert?.upcoming ? !!upLine && upLine.textContent.includes(`statt ${cert.months_required} Monate`)
          && upLine.textContent.includes(cert.upcoming.from.split('-').reverse().join('.'))
        : !upLine, upLine?.textContent || '(keine)');
    // v2.12.0 (Review UI-21) — „Zu tun" oben: fällige Ablesungen und Termine mit Sprung
    const todo = view.querySelector('.dash-todo');
    t('dashboard: Auszug von „Zu tun" vorhanden, mit Weg zur ganzen Liste', !!todo && !!todo.querySelector('a[href="#/todo"][data-role="todo-all"]'));
    // Demo-Daten: sieben fällige Zähler → eine Sammelzeile zur Erfassung
    // v3.13.0 — aus dem Stand abgeleitet: Der Auszug hat vier Plätze, Überfälliges geht vor (excerptItems). Zum
    // Jahreswechsel werden Termine der festen Beispieldaten überfällig und schieben die Sammelzeile aus dem Auszug;
    // in „Zu tun“ steht sie weiter genau einmal
    {
      const { loadOffen } = await import(`${ROOT}/views/todo.js`);
      const { excerptItems } = await import(`${ROOT}/views/dashboard.js`);
      const offen = await loadOffen({ proposals: false });
      // v3.15.0 (st27, E104) — „Stand am Preiswechsel ablesen“ führt je Vertrag ebenfalls zur Erfassung (um Neujahr auch bei der
      // Steueränderung und offener Frage nach dem neuen Preis); gezählt werden hier nur die fälligen Ablesungen
      const isPriceChange = (i) => i.readingCheck?.kind === 'price_change';
      const toCapture = (i) => String(i.href || '').startsWith('#/zaehlerstaende');
      const capture = (offen.todo || []).filter(i => toCapture(i) && !isPriceChange(i));
      const excerpt = excerptItems(offen.todo || []);
      const inExcerpt = excerpt.some(i => toCapture(i) && !isPriceChange(i));
      const links = (todo?.querySelectorAll('a[href^="#/zaehlerstaende"]').length ?? -1) - excerpt.filter(i => toCapture(i) && isPriceChange(i)).length;
      t('dashboard: fällige Ablesungen führen zur Erfassung (in „Zu tun“, im Auszug, solange Platz ist)', capture.length === 1 && links === (inExcerpt ? 1 : 0),
        `${capture.length} in „Zu tun“, ${links} im Auszug, Platz: ${inExcerpt}`);
      t('dashboard: viele fällige Zähler als eine Zeile', capture.length === 1 && /^\d+ /.test(capture[0]?.text || '') && links <= 1, `${todo?.querySelectorAll('li').length} Einträge im Auszug`);
    }
    t('dashboard: überfälliger Termin führt zu den Terminen', !!todo?.querySelector('a[href="#/todo/dates"]'));
    t('dashboard: keine Kachel „Aktive Zähler" mehr', !/Aktive Zähler/.test(html));
    // v3.6.0 (Paket flexplus) — ohne Viertelstunden keine Kachel „Dein Hebel“, auch kein Platzhalter
    await new Promise(r => setTimeout(r, 400));
    t('dashboard: ohne Viertelstunden keine Kachel „Dein Hebel“', !view.querySelector('[data-role="flex-lever"]')
      && !view.querySelector('[data-role="flex-lever-slot"]'));
  } catch (e) { t('dashboard: render', false, e.message); }

  // ── v3.6.0 (Paket flexplus) — Kachel „Dein Hebel“ als Baustein: mit und ohne Daten ──
  try {
    const { leverTileHtml } = await import(`${ROOT}/views/dashboard.js?lever=${Date.now()}`);
    const action = { kind: 'heat_pump', name: 'Wärmepumpe', signal: 'tou', real: true, basis: 'measured', eur: 39.68,
      window: { weekday: null, from: 0, to: 6, ct: 2.4, what: 'low' } };
    const s = { year: 2025, eur: 90.63, real: true, dynamic_eur: 250.75, vat_pct: 19, measured: true, action };
    const box = global.document.createElement('div');
    box.innerHTML = leverTileHtml(s);
    const tile = box.querySelector('[data-role="flex-lever"]');
    // v3.15.0 (Feinschliff F2, A5-06) — im Zahlen-Raster eine Kennzahl-Kachel (Titel, Betrag in der Farbe für Geld,
    // Unterzeilen), die ganze Kachel ist der Link; der Handlungssatz steht auf der Seite und in der Einsteiger-Antwort
    t('Kachel „Dein Hebel“: Kennzahl-Kachel mit Zahl in der Farbe für Geld, inkl. USt', !!tile && tile.matches('a.zahl-link') && !!tile.querySelector('.kpi > .kpi__label')
      && /^91\s€$/.test(tile.querySelector('.kpi__value.ton-ok .dash-lever__big')?.textContent || '') && /inkl\. USt/.test(tile.textContent), tile?.textContent.replace(/\s+/g, ' ').trim());
    t('Kachel „Dein Hebel“: klein „bis zu“ mit dynamischem Tarif', /bis zu 251\s€/.test(tile?.querySelector('.dash-lever__upto')?.textContent || ''));
    t('Kachel „Dein Hebel“: die Kachel führt zur Flexibilität, ohne Kopf, Knopf und Satz', tile?.getAttribute('href') === '#/flexibility?year=2025'
      && !tile.querySelector('.dash-lever__action, .card__head, .btn'));
    // v3.12.0 — Vorjahr ohne Zahl (Viertelstunden fehlen ein Jahr lang): die Kachel des Jahres davor, mit dessen Jahr
    const { leverTileFor } = await import(`${ROOT}/views/dashboard.js?lever=${Date.now()}`);
    const asked = [];
    const only2025 = async (y) => { asked.push(y); return { year: y, summary: y === 2025 ? s : null }; };
    box.innerHTML = await leverTileFor(2027, only2025);
    t('Kachel „Dein Hebel“: ohne Zahl im Vorjahr die des Jahres davor, mit Jahr und Link dorthin',
      /2025/.test(box.querySelector('.kpi__label')?.textContent || '') && !!box.querySelector('a[href="#/flexibility?year=2025"]')
      && asked.join() === '2026,2025', `gefragt ${asked.join()}`);
    asked.length = 0;
    box.innerHTML = await leverTileFor(2026, only2025);
    t('Kachel „Dein Hebel“: mit Zahl im Vorjahr bleibt es beim Vorjahr', /2025/.test(box.textContent) && asked.join() === '2025', `gefragt ${asked.join()}`);
    t('Kachel „Dein Hebel“: in keinem der beiden Jahre eine Zahl, keine Kachel', await leverTileFor(2028, only2025) === '');
    t('Kachel „Dein Hebel“: ohne gemessene Viertelstunden, ohne Hebel, ohne Antwort leer',
      leverTileHtml({ ...s, measured: false }) === '' && leverTileHtml({ ...s, eur: 0.4 }) === '' && leverTileHtml(null) === '');
    box.innerHTML = leverTileHtml({ ...s, real: false, eur: 250.75, dynamic_eur: null, action: null });
    t('Kachel „Dein Hebel“: nur dynamisch — sagt es, ohne „bis zu“ und ohne Satz', /mit dynamischem Tarif/.test(box.textContent)
      && !box.querySelector('.dash-lever__upto') && !box.querySelector('.dash-lever__action'));
    box.innerHTML = leverTileHtml(s, { beginner: true });
    t('Kachel „Dein Hebel“: Einsteiger-Übersicht als Antwortkarte, mit Handlungssatz und Link', !!box.querySelector('.dash-answer.dash-lever')
      && box.querySelectorAll('.dash-lever__action').length === 1 && /00:00–06:00 Uhr/.test(box.querySelector('.dash-lever__action').textContent)
      && !!box.querySelector('a[href="#/flexibility?year=2025"]'));
    t('Kachel „Dein Hebel“: keine rohen Schlüssel', !/dashboard\.lever|flex\.[a-z]/.test(box.textContent));
    // v3.15.0 (Feinschliff F4, A5-13) — Viertelstundenreihen mit Art und Zählername, nie mit internen Schlüsseln
    {
      const { seriesLabels } = await import(`${ROOT}/views/flexibility.js?series=${Date.now()}`);
      const utilities = [{ key: 'strom', label: 'Strom' }, { key: 'pv_erzeugung', label: 'PV-Erzeugung' }, { key: 'pv_einspeisung', label: 'PV-Einspeisung' }];
      const asked = [];
      const metersOf = async (u) => { asked.push(u); return u === 'pv_erzeugung' ? [{ id: 'm_pv_speicher_entladen', name: 'Speicher entladen' }, { id: 'm_pv_dach', name: 'Dach' }] : []; };
      const list = [{ kind: 'consumption', utility: 'strom', meter_id: 'm_strom_hh' }, { kind: 'consumption', utility: 'pv_erzeugung', meter_id: 'm_pv_speicher_entladen' },
        { kind: 'consumption', utility: 'pv_einspeisung', meter_id: 'm_pv_einspeisung' }, { kind: 'price', utility: 'strom', meter_id: null }];
      const names = await seriesLabels(list, [{ meter_id: 'm_strom_hh', name: 'Haushalt' }], { utilities, metersOf });
      t('Flexibilität: Reihen mit Art und Zählername, ohne Schlüssel', names.get('m_strom_hh') === 'Haushalt' && names.get('m_pv_speicher_entladen') === 'PV-Erzeugung · Speicher entladen'
        && names.get('m_pv_einspeisung') === 'PV-Einspeisung' && ![...names.values()].some(v => /m_|_/.test(v)) && asked.sort().join() === 'pv_einspeisung,pv_erzeugung',
        JSON.stringify([...names]));
    }
  } catch (e) { t('Kachel „Dein Hebel“', false, e.message); }

  // ── v3.4.0 (F1024) — Haken in „Zu tun", Dialog, Tab „Erledigt" mit Filtern und Rückgängig ──
  try {
    const { api } = await import(`${ROOT}/api.js`);
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const click = (el) => el?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
    await api.clearActivity();
    const { view } = await renderView(`${ROOT}/views/dashboard.js`);
    await sleep(100);
    const btn = view.querySelector('.dash-todo [data-todo-done]');
    t('dashboard: Haken neben dem Hinweis (eigener Knopf, nicht im Link, mit Namen)',
      !!btn && !btn.closest('a') && /: .+/.test(btn.getAttribute('aria-label') || ''));
    t('dashboard: kein Haken an „Ablesung fällig"', !view.querySelector('.dash-todo a[href^="#/zaehlerstaende"]')?.closest('li')?.querySelector('[data-todo-done]'));
    click(btn);
    await sleep(50);
    const modal = global.document.querySelector('#modal-root');
    t('dashboard: Dialog mit Datum, Notiz und Beleg',
      !!modal.querySelector('#dd-date') && !!modal.querySelector('#dd-note') && modal.querySelector('#dd-file')?.type === 'file');
    modal.querySelector('#dd-note').value = 'Render-Test';
    click(modal.querySelector('[data-act="save"]'));
    let log = [];
    for (let i = 0; i < 40 && !log.length; i++) { await sleep(50); log = await api.activity(); }
    t('dashboard: abgehakt → Eintrag im Verlauf (ohne Anmeldung: niemand)',
      log.length === 1 && log[0].action === 'done' && log[0].note === 'Render-Test' && log[0].by === null, JSON.stringify(log[0]?.subject));
    t('dashboard: Hinweis mit Rückgängig', !!global.document.querySelector('#toast-stack .toast button'));

    const { view: av } = await renderView(`${ROOT}/views/activity.js`);
    t('activity: Seitenkopf und Filter Zeitraum/Bereich',
      !!av.querySelector('.view-header .view-header__title') && !!av.querySelector('#act-period') && !!av.querySelector('#act-area'));
    t('activity: nach Monaten gruppiert, Eintrag mit Notiz', av.querySelectorAll('.activity-month').length === 1 && av.innerHTML.includes('Render-Test'));
    // v3.15.0 (a4) — Monate als Abschnitte zum Aufklappen: der neueste offen (ältere beim ersten Aufruf zu)
    t('activity: der neueste Monat ein offener Abschnitt', av.querySelector('.activity-month')?.classList.contains('fold')
      && av.querySelector('.activity-month').classList.contains('fold--open') && !!av.querySelector('.activity-month .fold__btn'));
    t('activity: ohne Personen kein Personenfilter', !av.querySelector('#act-person'));
    t('activity: Verwalter sieht „Verlauf verwalten"', !!av.querySelector('#act-manage'));
    const area = av.querySelector('#act-area');
    area.value = log[0].subject.kind === 'reminder' ? 'contracts' : 'reminders';
    area.dispatchEvent(new global.window.Event('change', { bubbles: true }));
    t('activity: Filter Bereich blendet aus', !av.querySelector('.activity-item') && !!av.querySelector('.infobox'));
    const area2 = av.querySelector('#act-area');
    area2.value = '';
    area2.dispatchEvent(new global.window.Event('change', { bubbles: true }));
    click(av.querySelector('[data-undo]'));
    for (let i = 0; i < 40 && !av.querySelector('.activity-item--undone'); i++) await sleep(50);
    t('activity: Rückgängig streicht durch statt zu löschen', !!av.querySelector('.activity-item--undone s') && av.querySelectorAll('.activity-item').length === 1);
    await api.clearActivity();
  } catch (e) { t('F1024: Haken und Verlauf', false, e.message); }

  // v3.10.0 — Danke sagen: ein Termin vor seinem Fälligkeitstag erledigt → die Zeile unter „Zu tun“
  try {
    const { api } = await import(`${ROOT}/api.js`);
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const click = (el) => el?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
    await api.clearActivity();
    const { view } = await renderView(`${ROOT}/views/dashboard.js`);
    try { global.localStorage?.removeItem('et-thanks-shown'); global.window.localStorage?.removeItem('et-thanks-shown'); } catch { /* ohne Speicher: nie gezeigt */ }
    await sleep(100);
    click(view.querySelector('.dash-todo [data-todo-done]'));
    await sleep(50);
    const modal = global.document.querySelector('#modal-root');
    modal.querySelector('#dd-date').value = '2001-01-01';   // vor jedem Fälligkeitstag
    click(modal.querySelector('[data-act="save"]'));
    for (let i = 0; i < 40 && !view.querySelector('.thanks-note[data-thanks="deadline"]'); i++) await sleep(50);
    const note = view.querySelector('.thanks-note[data-thanks="deadline"]');
    t('dashboard (v3.10.0): vor dem Fälligkeitstag erledigt → Danke-Hinweis unter „Zu tun“',
      !!note && !!note.previousElementSibling?.matches('[data-role="todo"]'));
    await api.clearActivity();
  } catch (e) { t('dashboard (v3.10.0): Danke-Hinweis nach Frist', false, e.message); }

  // ── v3.5.0 (F1028) — Zuständig: Feld im Dialog, Chip und Filter in Terminen und „Zu tun“;
  //    (F1029) Abrechnung erwartet → Rechnung prüfen mit offenem Abschnitt; Verlauf als CSV ──
  try {
    const { api } = await import(`${ROOT}/api.js`);
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const click = (el) => el?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
    // der gemerkte Filter lebt im localStorage des Fensters
    const useStorage = () => {
      try { Object.defineProperty(global, 'localStorage', { value: global.window.localStorage, configurable: true, writable: true }); } catch { /* egal */ }
    };
    const yesterday = new Date(Date.now() - 86400000).toISOString().slice(0, 10);
    const lena = await api.createReminder({ title: 'Render-Zuständig', category: 'custom', next_due: yesterday, recurrence: 'yearly', assignee: 'Lena' });
    const other = await api.createReminder({ title: 'Render-Ohne', category: 'custom', next_due: yesterday, recurrence: 'yearly' });
    try {
      let { view } = await renderView(`${ROOT}/views/reminders.js`);
      useStorage();
      localStorage.removeItem('et-assignee-filter');
      ({ view } = await renderView(`${ROOT}/views/reminders.js`));
      useStorage();
      t('Termine: Chip mit dem Namen der Zuständigen',
        [...view.querySelectorAll('.chip--assignee')].some(c => c.textContent.includes('Lena')));
      t('Termine: Filter „Zuständig“ mit Alle · Meine Aufgaben · Ohne Zuständigkeit · Namen',
        [...(view.querySelector('#rem-assignee')?.options || [])].map(o => o.value).slice(0, 3).join() === 'all,mine,none'
          && !!view.querySelector('#rem-assignee option[value="name:lena"]'));
      const sel = view.querySelector('#rem-assignee');
      sel.value = 'name:lena';
      sel.dispatchEvent(new global.window.Event('change', { bubbles: true }));
      for (let i = 0; i < 40 && view.querySelector('.loading'); i++) await sleep(25);
      const rows = [...view.querySelectorAll('tbody tr')];
      t('Termine: Filter nach Name zeigt nur ihre Termine und nennt die übrigen',
        rows.length >= 1 && rows.every(r => r.textContent.includes('Lena')) && !!view.querySelector('[data-role="assignee-hidden"]'),
        `${rows.length} Zeilen`);
      click(view.querySelector('#rem-add'));
      const modal = global.document.querySelector('#modal-root');
      const field = modal.querySelector('#f-assignee');
      t('Termin-Dialog: Feld „Zuständig“ mit Vorschlägen (Namen, Personen)',
        field?.getAttribute('list') === 'f-assignee-list' && [...modal.querySelectorAll('#f-assignee-list option')].some(o => o.value === 'Lena'));

      // v3.12.0 (M4) — der Filter steht unter Zu tun, die Übersicht zeigt den Auszug
      const { view: dv } = await renderView(`${ROOT}/views/todo.js`);
      useStorage();
      await sleep(300);
      t('Zu tun: Chip am Termin und Filter „Zuständig“',
        !!dv.querySelector('.dash-todo .chip--assignee') && !!dv.querySelector('.dash-todo #todo-assignee'));
      const tsel = dv.querySelector('#todo-assignee');
      t('Zu tun: gemerkte Wahl gilt auch hier (Gerät)', tsel?.value === 'name:lena');
      t('Zu tun: gefiltert — nur Lenas Termine, der Rest gezählt',
        [...dv.querySelectorAll('.dash-todo__item')].filter(li => li.querySelector('.chip--assignee')).every(li => li.textContent.includes('Lena')) && !!dv.querySelector('.dash-todo [data-role="assignee-hidden"]'));
      tsel.value = 'all';
      tsel.dispatchEvent(new global.window.Event('change', { bubbles: true }));
      const bill = dv.querySelector('.dash-todo a[href^="#/bill-check?"]');
      const events = (await api.agenda(90))?.events || [];
      const expected = events.filter(e => e.kind === 'bill_expected' && e.due_now);
      t('Zu tun: „Abrechnung erwartet“ führt zum Erfassen der Rechnung', !expected.length || (!!bill && bill.getAttribute('href').includes('capture=1')),
        `${expected.length} erwartet`);
      // Sprungziel des Hinweises (aus der Agenda oder, wenn die Daten gerade keinen haben, in derselben Form)
      const href = expected[0]?.href || '#/bill-check?utility=strom&from=2025-01-01&until=2025-12-31&capture=1';
      const q = new URLSearchParams(href.split('?')[1]);
      const { view: bv } = await renderView(`${ROOT}/views/bill-check.js`, [], { query: q });
      // v3.15.0 (Feinschliff fs3, fs-F7) — der Aufklapper der App, offen; bleibt offen, wenn die Liste nachgeladen ist
      t('Rechnung prüfen: Abschnitt „Rechnung des Versorgers“ geöffnet', !!bv.querySelector('[data-role="bills"] > section.fold.fold--open'));
      for (let i = 0; i < 40 && !bv.querySelector('[data-role="bills"] #bi-form'); i++) await new Promise(r => setTimeout(r, 100));
      t('Rechnung prüfen: … auch nach dem Zeichnen der Liste', !!bv.querySelector('[data-role="bills"] > section.fold.fold--open #bi-form'));
      t('Rechnung prüfen: Zeitraum aus dem Hinweis', bv.querySelector('#bc-until')?.value === q.get('until'));
    } finally {
      try { localStorage.removeItem('et-assignee-filter'); } catch { /* egal */ }
      await api.deleteReminder(lena.id).catch(() => {});
      await api.deleteReminder(other.id).catch(() => {});
    }

    const { view: av } = await renderView(`${ROOT}/views/activity.js`);
    const csv = av.querySelector('#act-csv');
    t('Erledigt: Knopf „Als CSV“ mit Filter und Sprache', !!csv && /\/api\/activity\.csv\?.*format=local/.test(csv.getAttribute('href') || '')
      && /lang=de/.test(csv.getAttribute('href') || ''));
    const area = av.querySelector('#act-area');
    area.value = 'contracts';
    area.dispatchEvent(new global.window.Event('change', { bubbles: true }));
    t('Erledigt: CSV folgt dem Filter Bereich', /kind=[^&]*bill_expected/.test(decodeURIComponent(av.querySelector('#act-csv')?.getAttribute('href') || '')));
  } catch (e) { t('F1028/F1029: Zuständig, Abrechnung erwartet, CSV', false, e.message); }

  // ── 5. Einstellungen — seit v2.12.0 Unterseiten (Review UI-13) ──
  // v3.12.0 (M3) — `household:<seite>` zeichnet dasselbe Gerüst, wie views/household.js
  const settingsPage = async (page) => (await (String(page).startsWith('household:')
    ? renderView(`${ROOT}/views/settings.js`, [], { household: { page: page.slice(10) } })
    : renderView(`${ROOT}/views/settings.js`, page ? [page] : []))).view;
  // v3.12.0 (M2) — Verbindungen und Zu tun
  const connPage = async (page, sub) => (await renderView(`${ROOT}/views/connections.js`, [page, sub].filter(Boolean))).view;
  const todoPage = async (query = '') => (await renderView(`${ROOT}/views/todo.js`, [], { query: new URLSearchParams(query) })).view;

  // v3.1.0 (I18N-29) — Sprache dieses Geräts: im Browser, nicht für alle
  try {
    const view = await settingsPage();
    const storage = global.window.localStorage;
    Object.defineProperty(global, 'localStorage', { value: storage, configurable: true, writable: true });
    storage.removeItem('et-language');
    const calls = [];
    const realFetch = global.fetch;
    global.fetch = (u, o = {}) => { calls.push(`${(o.method || 'GET').toUpperCase()} ${u}`); return realFetch(u, o); };
    const sel = view.querySelector('#lang-select');
    sel.value = 'en';
    sel.dispatchEvent(new global.window.Event('change', { bubbles: true }));
    await new Promise(r => setTimeout(r, 500));
    global.fetch = realFetch;
    const writes = calls.filter(c => !c.startsWith('GET'));
    t('settings: Gerätesprache wechseln — merkt sich der Browser, kein PATCH',
      storage.getItem('et-language') === 'en' && writes.length === 0, writes.join(', ') || 'nur GET');
    storage.removeItem('et-language');
    const i18n = await import(`${ROOT}/lib/i18n.js`);
    await i18n.initI18n('de');
  } catch (e) { t('settings: Gerätesprache', false, e.message); }
  try {
    let view = await settingsPage('region');
    t('settings/region: Seite „Region und Sprache"', !!view.querySelector('h1')?.textContent.includes('Region und Sprache'));
    // v2.7.0 — Länderprofil: Land, Währung, Zeitzone
    const countryOpts = view.querySelectorAll('#country-select option').length;
    t('settings/allgemein: Länderauswahl mit allen Profilen', countryOpts === 9, `${countryOpts} Länder`);
    t('settings/allgemein: Währung und Zeitzone wählbar',
      !!view.querySelector('#currency-select') && view.querySelectorAll('#tz-select option').length > 10);
    view = await settingsPage('display');
    const bar = view.querySelector('[data-role="savebar"]');
    t('settings/allgemein: Speicherleiste erst bei einer Änderung', bar?.hidden === true);
    const dm = view.querySelector('[data-key="dashboard_months"]');
    dm.value = '7';
    dm.dispatchEvent(new global.window.Event('input', { bubbles: true }));
    t('settings/allgemein: Speicherleiste nach einer Änderung', bar?.hidden === false);
    t('settings/allgemein: keine Expertenwerte', !view.querySelector('[data-key="blend_max"]'));
  } catch (e) { t('settings/allgemein: render', false, e.message); }

  try {
    const view = await settingsPage('household:utilities');
    t('settings/verbrauchsarten: active_utilities-Checkboxen', view.querySelectorAll('[data-active-util]').length >= 3);
    // v2.12.0 — alle Abrechnungsstichtage an einer Stelle; v2.13.0 (FE-10)
    // ohne Heizöl/Pellets (keine Abschläge, kein Stichtag), mit PV-Einspeisung
    const anchors = [...view.querySelectorAll('[data-key^="billing_cycle_anchor_"]')].map(el => el.dataset.key);
    t('settings/verbrauchsarten: fünf Abrechnungsstichtage in einer Karte',
      anchors.length === 5
        && new Set([...view.querySelectorAll('[data-key^="billing_cycle_anchor_"]')].map(el => el.closest('.settings-card'))).size === 1);
    t('settings/verbrauchsarten: Stichtag PV-Einspeisung statt Heizöl/Pellets',
      anchors.includes('billing_cycle_anchor_pv_einspeisung')
        && !anchors.includes('billing_cycle_anchor_heizoel') && !anchors.includes('billing_cycle_anchor_pellets'));
    // v2.5.0 — F1012: datierte Gas-Faktoren als Tabelle mit Erfassungszeile
    t('settings/verbrauchsarten: Gas-Faktoren-Tabelle über die ganze Breite',
      !!view.querySelector('.settings-card--wide [data-gasfactors] [data-gf-table]'));
    t('settings/verbrauchsarten: Gas-Faktoren als JSON-Feld eingesammelt',
      view.querySelector('[data-key="gas_conversion_factors"]')?.getAttribute('data-type') === 'json');
    t('settings/verbrauchsarten: Erfassungszeile mit Zustandszahl + Brennwert', !!view.querySelector('#gf-z') && !!view.querySelector('#gf-hs'));
    t('settings/verbrauchsarten: kein Feld für den alten Skalar', !view.querySelector('[data-key="gas_conversion_factor"]'));
    t('settings/verbrauchsarten: Brennwert-Einheit kWh, MJ, GJ',
      [...view.querySelectorAll('[data-key="gas_cv_unit"] option')].map(o => o.value).join() === 'kwh,mj,gj');
    // v2.10.0 — CO₂ Strom je Jahr, Einheiten je kWh
    const calc = await settingsPage('calculation');
    t('settings/rechnen: CO₂-Jahreswerte als Tabelle',
      calc.querySelectorAll('[data-year-key="co2_strom_years"] [data-cy-table] tbody tr').length >= 3
        && calc.querySelector('[data-key="co2_strom_years"]')?.getAttribute('data-type') === 'json');
    t('settings/rechnen: CO₂ Heizöl/Pellets je kWh', /CO₂ Heizöl[^<]*<span class="settings-field__unit">g\/kWh/.test(calc.innerHTML));
    t('settings/verbrauchsarten: kein Standort mehr (steht bei den Wetterdaten)', !view.querySelector('[data-key="latitude"]'));
  } catch (e) { t('settings/verbrauchsarten: render', false, e.message); }

  try {
    const view = await settingsPage('household:building');
    t('settings/haushalt: Wohnfläche', !!view.querySelector('[data-key="wohnflaeche_m2"]'));
    t('settings/haushalt: beheizter Keller und dezentrales Warmwasser',
      !!view.querySelector('[data-key="beheizter_keller"]') && !!view.querySelector('[data-key="warmwasser_dezentral"]'));
    t('settings/haushalt: Personen im Haushalt', !!view.querySelector('[data-key="wasser_personen_anzahl"]'));
    // v3.9.0 (Paket oberflaeche) — Karte „Personen im Haushalt“ in jeder Stufe, ohne Anmeldung bedienbar
    const people = (await settingsPage('household:people')).querySelector('#people-card');
    t('settings/haushalt: Karte „Personen im Haushalt“ mit den Personen des Beispielhaushalts',
      !!people && [...people.querySelectorAll('.people-list__name')].map(e => e.textContent).sort().join() === 'Anna,Paul',
      people?.textContent.replace(/\s+/g, ' ').slice(0, 160));
    t('settings/haushalt: ohne Anmeldung umbenennen und löschen, Feld mit Beschriftung',
      people?.querySelectorAll('[data-person-rename]').length === 2 && people?.querySelectorAll('[data-person-delete]').length === 2
        && !!people?.querySelector('label[for="people-new-name"]') && people?.querySelector('#people-new-name')?.getAttribute('maxlength') === '40');
    const nameIn = people?.querySelector('#people-new-name');
    if (nameIn) { nameIn.value = 'Tim'; nameIn.dispatchEvent(new global.window.Event('input', { bubbles: true })); }
    t('settings/haushalt: ein Name im Feld ist keine ungespeicherte Einstellung', view.querySelector('[data-role="savebar"]')?.hidden === true);
    t('settings/haushalt: Wasser-Feld heißt „Anzahl der Personen“ (nicht wie die Karte)',
      view.querySelector('[data-key="wasser_personen_anzahl"]')?.closest('.settings-field')?.querySelector('label')?.textContent.trim().startsWith('Anzahl der Personen'));
  } catch (e) { t('settings/haushalt: render', false, e.message); }

  try {
    const view = await settingsPage('data');
    // v3.12.0 (M3) — der Verweis auf den Jahresbericht entfällt, er bleibt unter Auswertungen
    t('settings/daten: kein Verweis mehr auf den Jahresbericht', !view.querySelector('a[href="#/report"]'));
    t('settings/daten: Sicherung, Import und Demo-Daten',
      !!view.querySelector('#btn-export') && !!view.querySelector('#btn-import') && !!view.querySelector('#btn-demo'));
    t('settings/daten: Speicherleiste wegen der Belege, verborgen bis zur Änderung', view.querySelector('[data-role="savebar"]')?.hidden === true && !!view.querySelector('[data-key="attachments_max_mb"]'));
    // v3.14.0 (Onboarding O3) — Neu anfangen als abgesetzter Gefahrenbereich, die letzte Karte der Seite
    t('settings/daten: Neu anfangen als Gefahrenbereich am Ende', view.querySelector('.settings-grid > :last-child')?.id === 'reset-card'
      && view.querySelector('#reset-card.settings-card--danger #btn-reset.btn--danger') !== null);
  } catch (e) { t('settings/daten: render', false, e.message); }

  try {
    let view = await settingsPage('calculation');
    t('settings/rechnen: Warnung über allem, nichts eingeklappt', !!view.querySelector('[data-role="calc-warning"].infobox--achtung') && !view.querySelector('details.settings-expert'));
    t('settings/experte: sigmoid im Modell-Picker',
      !![...view.querySelectorAll('select option')].find(o => o.value === 'sigmoid'));
    // v2.13.0 (UI-17) — lesbare Namen statt der Schlüssel, Bandbreite pflegbar
    const modelOpt = view.querySelector('[data-key="forecast_model"] option[value="segmented"]');
    t('settings/experte: Modellnamen übersetzt', !!modelOpt && modelOpt.textContent.trim() !== 'segmented',
      modelOpt?.textContent);
    const splitOpt = view.querySelector('[data-key="segmented_split_mode"] option[value="auto"]');
    t('settings/experte: Split-Modus übersetzt', !!splitOpt && splitOpt.textContent.trim() !== 'auto', splitOpt?.textContent);
    t('settings/experte: Breite des Prognosebands', !!view.querySelector('[data-key="confidence_band_sigma"]'));
    // v3.10.0 (#36) — Verbindungen im Heimnetz: Stammzertifikat als Textfeld, „nicht prüfen“ aus und mit Warnung
    view = await connPage('homenet');
    const pem = view.querySelector('textarea[data-key="home_ca_pem"]');
    t('settings/experte: eigenes Stammzertifikat als mehrzeiliges Feld, ohne Rechtschreibprüfung',
      !!pem && pem.value === '' && pem.getAttribute('spellcheck') === 'false' && !pem.closest('details.settings-expert'));
    const insecure = view.querySelector('input[data-key="home_tls_insecure"]');
    t('settings/experte: „Zertifikat im Heimnetz nicht prüfen“ standardmäßig aus, mit Warnung',
      !!insecure && insecure.checked === false && !!view.querySelector('#set-home_tls_insecure-hint.settings-card__hint--warn'));
    // v3.7.0 — Karte „Auslesen“: Umschalter Lokal | Cloud (die Wahl ist `inbox_provider`),
    // Lokal mit den gemeinsamen Feldern der Texterkennung, Cloud mit Voreinstellungen und
    // „experimentell“; eigene Speichern-Taste (nicht die Speicherleiste)
    view = await connPage('reading');
    const card = view.querySelector('#inbox-reading-card');
    t('settings/experte: Karte „Auslesen“', !!card);
    const pane = (role) => card?.querySelector(`[data-role="${role}"]`);
    const modeOf = () => card?.querySelector('input[name="rd-mode"]:checked')?.value;
    t('settings/experte: ohne Cloud steht der Umschalter auf „Lokal“',
      modeOf() === 'local' && pane('rd-local')?.hidden === false && pane('rd-cloud')?.hidden === true, modeOf());
    t('settings/experte: Lokal mit Adresse, Schnittstelle, Textmodell, „Verbindung prüfen“ und dem Satz zur Texterkennung',
      !!card?.querySelector('#rd-endpoint[data-field="ocr_endpoint"]') && !!card?.querySelector('#rd-api[data-field="ocr_api"]')
      && !!card?.querySelector('#rd-model[data-field="inbox_model"]') && !!pane('rd-check')
      && /Zählerfotos/.test(pane('rd-shared')?.textContent || ''));
    t('settings/experte: Adresse und Schnittstelle stehen nur einmal, die Texterkennung behält Bildmodell und Zeitlimit',
      view.querySelectorAll('[data-key="ocr_endpoint"], [data-field="ocr_endpoint"]').length === 1
      && view.querySelectorAll('[data-key="ocr_api"], [data-field="ocr_api"]').length === 1
      && !!view.querySelector('[data-key="ocr_model"]') && !!view.querySelector('[data-key="ocr_timeout_s"]'));
    t('settings/experte: keine zweite Stelle für die Wahl, wer ausliest', !view.querySelector('[data-key="inbox_provider"]'));
    t('settings/experte: Cloud aus — kein Dokument verlässt das Heimnetz',
      !!card && !card.querySelector('#ic-enabled')?.checked && /Heimnetz|home network/.test(pane('ic-state')?.textContent || ''));
    const cloudRadio = card?.querySelector('input[name="rd-mode"][value="cloud"]');
    if (cloudRadio) { cloudRadio.checked = true; cloudRadio.dispatchEvent(new global.window.Event('change', { bubbles: true })); }
    t('settings/experte: „Cloud“ zeigt die Cloud-Felder mit dem Vermerk „experimentell“',
      pane('rd-cloud')?.hidden === false && pane('rd-local')?.hidden === true
      && /Experimentell: noch nicht mit echten Rückmeldungen geprüft/.test(pane('ic-experimental')?.textContent || ''));
    const keyInput = card?.querySelector('#ic-key');
    t('settings/experte: Schlüsselfeld verdeckt und leer', keyInput?.type === 'password' && keyInput.value === '' && keyInput.getAttribute('autocomplete') === 'new-password');
    const providerSel = card?.querySelector('#ic-provider');
    const presetIds = [...(providerSel?.options || [])].map(o => o.value).join();
    t('settings/experte: Voreinstellungen Claude, OpenAI, Mistral, OpenRouter, Gemini, eigene Adresse',
      presetIds === 'anthropic,openai,mistral,openrouter,gemini,custom', presetIds);
    t('settings/experte: Claude schickt das PDF, Adresse nur bei eigener Adresse',
      pane('ic-endpoint-field')?.hidden === true && /PDF/.test(pane('ic-sends')?.textContent || ''));
    const pick = (v) => { if (providerSel) { providerSel.value = v; providerSel.dispatchEvent(new global.window.Event('change', { bubbles: true })); } };
    pick('mistral');
    t('settings/experte: Mistral füllt die Adresse vor (kein Adressfeld), schickt nur den Text',
      pane('ic-endpoint-field')?.hidden === true && /Text/.test(pane('ic-sends')?.textContent || ''));
    t('settings/experte: Modellliste kommt nach dem Speichern des Schlüssels, bis dahin frei einzutragen',
      pane('ic-model-list')?.hidden === true && card?.querySelector('#ic-model')?.hidden === false
      && /Nach dem Speichern des Schlüssels/.test(pane('ic-model-hint')?.textContent || ''), pane('ic-model-hint')?.textContent);
    pick('custom');
    t('settings/experte: eigene Adresse zeigt das Adressfeld', pane('ic-endpoint-field')?.hidden === false);
    t('settings/experte: Felder der Karte ohne data-key (nicht in der Speicherleiste)', !card?.querySelector('[data-key]'));
    // Einschalten ist das Opt-in: erst eine Rückfrage, die nennt, wohin was geht — und „experimentell“
    pick('anthropic');
    const enabledBox = card?.querySelector('#ic-enabled');
    if (enabledBox) enabledBox.checked = true;
    card?.querySelector('form[data-role="ic-form"]')?.dispatchEvent(new global.window.Event('submit', { bubbles: true, cancelable: true }));
    await new Promise(r => setTimeout(r, 30));
    const ask = global.document.querySelector('.modal');
    t('settings/experte: Einschalten fragt nach, nennt das Ziel und „experimentell“',
      !!ask && /api\.anthropic\.com/.test(ask.textContent) && /Experimentell/.test(ask.querySelector('[data-role="confirm-detail"]')?.textContent || ''),
      ask?.textContent?.slice(0, 120));
    global.document.querySelector('.modal [data-act="cancel"]')?.click();
  } catch (e) { t('settings/experte: render', false, e.message); }

  try {
    const view = await settingsPage('system');
    t('settings/system: Version und Diagnose', /Energietracker \d+\.\d+/.test(view.textContent) && !!view.querySelector('.diag-grid'));
    // v3.10.0 (#36) — eigene Stammzertifikate in der Diagnose (ohne eigenes: 0, kein Pfad)
    const caRow = [...view.querySelectorAll('.diag-grid dt')].find(dt => dt.textContent === 'Eigene Stammzertifikate');
    t('settings/system: Diagnose nennt die eigenen Stammzertifikate',
      !!caRow && caRow.nextElementSibling?.textContent.trim() === '0 Zertifikate', caRow?.nextElementSibling?.textContent);
  } catch (e) { t('settings/system: render', false, e.message); }

  try {
    let view = await connPage('homeassistant');
    t('settings/integrationen: Home Assistant', !!view.querySelector('#btn-ha-generate, #btn-ha-revoke'));
    // v2.13.0 (I18N-25) — Anleitung als Link, nicht als Pfad im Fließtext
    // v3.4.0 (N1019) — im Handbuch der App, ohne neuen Tab
    const guide = [...view.querySelectorAll('a[href^="#/help/doc/"]')].find(a => /anleitungen\/home-assistant\.md$/.test(a.getAttribute('href') || ''));
    t('settings/integrationen: HA-Anleitung verlinkt', !!guide && !guide.hasAttribute('target') && !view.textContent.includes('HOME-ASSISTANT.md'),
      guide?.getAttribute('href'));
    // v3.1.0 (H1, API-33) — Sensor-Vorlage auf /api/summary, je Zähler mit Schlüssel aus der Summary
    view = await connPage('homeassistant', 'templates');
    const sensors = view.querySelector('#ha-sensors')?.textContent || '';
    t('settings/integrationen: REST-Sensoren auf /api/summary', /^rest:\n  - resource: ".*\/api\.php\/api\/summary"/.test(sensors)
      && /selectattr\('key', 'eq', 'gas\.[^']+'\)/.test(sensors) && sensors.includes('device_class: monetary'), sensors.slice(0, 80));
    // v3.9.0 (F1033) — Sensor „Zu tun“ und Karte „Benachrichtigungen an Home Assistant“
    const todoYaml = view.querySelector('#ha-todo-sensor')?.textContent || '';
    t('settings/integrationen: Sensor „Zu tun“ auf /api/todo', /^rest:\n  - resource: ".*\/api\.php\/api\/todo"/.test(todoYaml)
      && todoYaml.includes('value_json.data.count'), todoYaml.slice(0, 80));
    view = await connPage('homeassistant', 'notifications');
    const han = view.querySelector('#ha-notify-card');
    t('settings/integrationen: Karte Benachrichtigungen, aus, mit dem Satz zum Heimnetz', !!han
      && !han.querySelector('#han-enabled')?.checked && /Ausgeschaltet/.test(han.querySelector('[data-role="han-state"]')?.textContent || '')
      && /Heimnetz/.test(han.querySelector('[data-role="han-privacy"]')?.textContent || ''));
    const sup = han?.querySelector('input[name="han-target"][value="supervisor"]');
    t('settings/integrationen: ohne App für Home Assistant kein Supervisor, Webhook vorgewählt',
      sup?.disabled === true && han?.querySelector('input[name="han-target"]:checked')?.value === 'webhook'
      && !!han?.querySelector('[data-role="han-no-supervisor"]'));
    const hook = han?.querySelector('#han-webhook');
    const tok = han?.querySelector('#han-token');
    t('settings/integrationen: Webhook-ID und Token leer, Token verdeckt, keine Felder in der Speicherleiste',
      hook?.value === '' && tok?.value === '' && tok?.type === 'password' && !han?.querySelector('[data-key]'));
    han?.querySelector('[data-role="han-new-id"]')?.click();
    t('settings/integrationen: „Neue ID erzeugen“ füllt eine zufällige ID ein und die Vorlage folgt',
      /^energietracker_[a-z0-9]{18}$/.test(hook?.value || '') && (han?.querySelector('#han-yaml')?.textContent || '').includes(`webhook_id: "${hook?.value}"`),
      hook?.value);
    // Speichern schickt kein leeres Geheimnis (leer = das gespeicherte behalten)
    const sent = [];
    const realFetch = global.fetch;
    global.fetch = (u, o = {}) => { if ((o.method || 'GET') === 'PATCH') sent.push(JSON.parse(o.body || '{}')); return realFetch(u, o); };
    try {
      if (hook) hook.value = '';
      han?.querySelector('form[data-role="han-form"]')?.dispatchEvent(new global.window.Event('submit', { bubbles: true, cancelable: true }));
      await new Promise(r => setTimeout(r, 60));
    } finally { global.fetch = realFetch; }
    const body = sent[0] || {};
    t('settings/integrationen: Speichern ohne leere Geheimnisse, mit Ziel und Auswahl',
      !('webhook_id' in body) && !('token' in body) && body.target === 'webhook' && Array.isArray(body.events) && body.events.length === 4,
      JSON.stringify(body));
  } catch (e) { t('settings/integrationen: render', false, e.message); }

  // v3.12.0 (F1037, Paket oberflaeche) — Karte „KI-Assistenten (MCP)“: Stand und
  // Schalter schmal, Verbinden (Schlüssel, Adresse, Vorlagen) und Vorschläge/Protokoll
  // breit; Schalter speichern sofort, ein angelegter Schlüssel steht in den Vorlagen.
  try {
    const tick = (ms = 120) => new Promise(r => setTimeout(r, ms));
    const realFetch = global.fetch;
    const sent = [];
    global.fetch = (u, o = {}) => { sent.push({ method: (o.method || 'GET').toUpperCase(), url: String(u), body: o.body ? JSON.parse(o.body) : null }); return realFetch(u, o); };
    let view;
    try {
      const statusView = await connPage('ai');
      const card = statusView.querySelector('#mcp-card');
      view = await connPage('ai', 'connect');
      let connect = view.querySelector('#mcp-connect-card');
      t('KI-Assistenten: Stand schmal, Verbinden breit, Reiter führen zu Vorschlägen und Zugriffen',
        !!card && !card.classList.contains('settings-card--wide') && connect?.classList.contains('settings-card--wide')
        && !!statusView.querySelector('.section-tabs a[href="#/todo?art=ki"]') && !!statusView.querySelector('.section-tabs a[href="#/todo/history/ai"]')
        && !!statusView.querySelector('[data-role="connection-crumb"] a[href="#/connections"]'));
      const state = card?.querySelector('[data-role="mcp-state"]');
      t('KI-Assistenten: ab Werk aus, Schalter frei, Freigaben aus, Hinweis zum Sprachmodell',
        state?.dataset.state === 'off' && /Ausgeschaltet/.test(state.textContent) && card.querySelector('#mcp-enabled')?.checked === false
        && card.querySelector('#mcp-enabled')?.disabled === false && !card.querySelector('#mcp-share-identifiers')?.checked
        && !card.querySelector('#mcp-share-documents')?.checked && /Sprachmodell/.test(card.querySelector('[data-role="mcp-privacy"]')?.textContent || ''),
        state?.textContent);
      // v3.15.0 (Feinschliff fs3, A5-14) — der Kernsatz fett, der ganze Hinweis (Cloud, Kosten) im ⓘ
      t('A5-14: KI-Assistenten: Hinweis zum Sprachmodell kurz und fett, ganz im ⓘ', /Sprachmodell\.$/.test(card?.querySelector('[data-role="mcp-privacy"] strong')?.textContent || '')
        && /Cloud/.test(card.querySelector('[data-role="mcp-privacy"] .info-btn')?.getAttribute('data-info-text') || '')
        && !/Cloud/.test(card.querySelector('[data-role="mcp-privacy"]')?.textContent || ''));
      t('KI-Assistenten: jedes Kästchen mit Hinweis verbunden (aria-describedby)',
        [...card.querySelectorAll('input[type="checkbox"]')].every(i => !!statusView.querySelector(`#${i.getAttribute('aria-describedby')}`)?.textContent.trim()));
      t('KI-Assistenten: keine Ursprungsliste (mcp_allowed_origins entfällt)', !statusView.querySelector('[data-key="mcp_allowed_origins"], #mcp-allowed-origins'));
      const scopes = [...(connect?.querySelectorAll('#mcp-key-scope option') || [])].map(o => `${o.value}:${o.textContent.trim()}`);
      t('KI-Assistenten: Bereiche „KI lesen“ und „KI lesen und vorschlagen“', scopes.join('|') === 'mcp:KI lesen|mcp_write:KI lesen und vorschlagen', scopes.join('|'));
      const url = connect?.querySelector('#mcp-url')?.value || '';
      t('KI-Assistenten: Adresse aus der Seite, über api.php, nur lesbar',
        /^http:\/\/127\.0\.0\.1:\d+.*\/api\.php\/api\/mcp$/.test(url) && connect.querySelector('#mcp-url')?.readOnly === true, url);
      // v3.15.0 (Feinschliff fs3, fs-F7) — je Programm der Aufklapper der App: Name im Kopf, Kennzeichnung als Schild daneben
      const clients = [...(connect?.querySelectorAll('[data-mcp-client] .fold__btn') || [])]
        .map(b => `${b.querySelector('.fold__title')?.textContent.trim()} ${b.querySelector('.fold__count')?.textContent.trim() || ''}`.trim());
      // … einmal und mit Farbe: das Schild im Kopf (auch zugeklappt sichtbar), nicht noch einmal im Inhalt
      const marks = [...(connect?.querySelectorAll('[data-mcp-client]') || [])].map(el => ({
        head: el.querySelectorAll('.fold__btn .badge').length, body: el.querySelectorAll('.fold__body .badge').length }));
      t('KI-Assistenten: Kennzeichnung je Vorlage einmal, als Schild im Kopf (grün empfohlen, gelb experimentell)',
        marks.length === 5 && marks.every(m => m.head === 1 && m.body === 0)
        && !!connect.querySelector('[data-mcp-client="openwebui"] .fold__btn .badge--success')
        && !!connect.querySelector('[data-mcp-client="cursor"] .fold__btn .badge--warning'), JSON.stringify(marks));
      const openOf = (id) => connect.querySelector(`[data-mcp-client="${id}"] > section.fold`)?.classList.contains('fold--open');
      // v3.12.0 (Entscheidung 2026-11-04) — Open WebUI zuerst und aufgeklappt, jede andere Vorlage trägt die Kennzeichnung
      t('KI-Assistenten: Vorlagen für fünf Programme, Open WebUI empfohlen, die anderen experimentell',
        clients.map(c => c.replace(/\s+/g, ' ')).join('|') === 'Open WebUI empfohlen|Claude Code experimentell|VS Code experimentell|Cursor experimentell|LM Studio experimentell'
        && openOf('openwebui') === true && openOf('vscode') === false && !connect.querySelector('details')
        && /Geprüft mit Open WebUI/.test(connect.querySelector('[data-role="mcp-clients-hint"]')?.textContent || '')
        && /github\.com\/Bingerminger\/energietracker\/issues/.test(connect.querySelector('[data-role="mcp-feedback"]')?.getAttribute('href') || ''), clients.join('|'));
      // v3.12.0 (Skeptiker M1) — Bestätigung in der App: ab Werk an, der Hinweis sagt, was gilt
      const inApp = card.querySelector('#mcp-apply-in-app');
      t('KI-Assistenten: „Übernahme nur in der App bestätigen“ ab Werk an, mit ehrlichem Hinweis',
        inApp?.checked === true && /Übernehmen/.test(statusView.querySelector('#mcp-apply-in-app-hint')?.textContent || ''));
      // v3.12.0 (Mehrwert) — „Was bringt dir das?“ zugeklappt, Beispiele als erfunden gekennzeichnet, Link in die Anleitung
      const value = card.querySelector('#mcp-value');
      t('KI-Assistenten: „Was bringt dir das?“ zugeklappt, sechs Beispiele, erfunden, Link auf den Abschnitt',
        value?.matches('section.fold') && !value.classList.contains('fold--open') && /Was bringt dir das/.test(value.querySelector('.fold__title')?.textContent || '')
        && value.querySelectorAll('[data-mcp-example]').length === 6 && /erfundene Beispiele/.test(value.textContent)
        && /€/.test(value.querySelector('[data-mcp-example="bill"] dd')?.textContent || '')
        && /\?h=mehrwert$/.test(value.querySelector('[data-role="mcp-value-more"]')?.getAttribute('href') || ''));
      const vs = JSON.parse(connect?.querySelector('[data-mcp-block="vscode"]')?.textContent || '{}');
      t('KI-Assistenten: VS Code fragt nach dem Schlüssel (nicht in der Datei)',
        vs.servers?.energietracker?.url === url && vs.inputs?.[0]?.password === true && vs.inputs?.[0]?.description === 'API-Schlüssel für den Energietracker');
      t('KI-Assistenten: Hinweis „noch ausgeschaltet“, noch kein Schlüssel, keine Vorschläge, kein Protokoll',
        !!connect?.querySelector('[data-role="mcp-connect-off"]') && !!connect?.querySelector('[data-role="mcp-keys-none"]'));
      t('KI-Assistenten: Kopierknöpfe mit eigenem Namen',
        [...connect.querySelectorAll('[data-mcp-copy]')].every(b => /^Kopieren: .+/.test(b.getAttribute('aria-label') || '')));

      // Einschalten speichert sofort; ohne Schlüssel warnt der Stand
      const box = card.querySelector('#mcp-enabled');
      box.checked = true;
      box.dispatchEvent(new global.window.Event('change', { bubbles: true }));
      await tick(300);
      t('KI-Assistenten: Einschalten speichert sofort (PATCH mcp_enabled), Stand „ohne Schlüssel“',
        sent.some(s => s.method === 'PATCH' && s.body?.mcp_enabled === true) && state.dataset.state === 'no-key', state.dataset.state);
      (await import(`${ROOT}/state.js`)).invalidateSettings();
      view = await connPage('ai', 'connect');
      connect = view.querySelector('#mcp-connect-card');
      t('KI-Assistenten: eingeschaltet, „noch ausgeschaltet“ steht nicht mehr da', !connect?.querySelector('[data-role="mcp-connect-off"]'));

      // Schlüssel anlegen: Bereich mcp, Schlüssel einmal sichtbar und in den Vorlagen
      connect.querySelector('#mcp-key-name').value = 'Laptop';
      connect.querySelector('form[data-role="mcp-key-form"]').dispatchEvent(new global.window.Event('submit', { bubbles: true, cancelable: true }));
      await tick(400);
      const created = sent.find(s => s.method === 'POST' && /\/api\/auth\/keys$/.test(s.url));
      const shown = connect.querySelector('[data-role="mcp-key-value"]')?.textContent || '';
      const cursor = JSON.parse(connect.querySelector('[data-mcp-block="cursor"]')?.textContent || '{}');
      t('KI-Assistenten: Schlüssel mit Bereich mcp angelegt, in Cursor- und Befehlsvorlage eingesetzt, Stand „an“',
        created?.body?.scope === 'mcp' && /^etk_[0-9a-f]{48}$/.test(shown)
        && cursor.mcpServers?.energietracker?.headers?.Authorization === `Bearer ${shown}`
        && connect.querySelector('[data-mcp-block="claude-code-cli"]')?.textContent.includes(`Bearer ${shown}'`)
        && !connect.querySelector('[data-mcp-block="vscode"]')?.textContent.includes(shown), `${created?.body?.scope} ${shown.slice(0, 8)}`);
      const row = connect.querySelector('[data-mcp-key]');
      t('KI-Assistenten: Schlüssel in der Liste mit „KI lesen“ und Widerrufen', /Laptop/.test(row?.textContent || '') && /KI lesen/.test(row?.textContent || '')
        && !!row?.querySelector('[data-mcp-revoke]'));
      t('KI-Assistenten: Fokus auf „Schlüssel kopieren“', global.document.activeElement?.dataset?.role === 'mcp-key-copy');

      const stateOn = (await connPage('ai')).querySelector('#mcp-card [data-role="mcp-state"]')?.dataset.state;
      t('KI-Assistenten: mit Schlüssel steht der Stand auf „an“', stateOn === 'on', stateOn);
      // Verbindungen › Schlüssel: dieselben Schlüssel mit Beschriftung des Bereichs
      const access = await connPage('keys');
      const labels = [...access.querySelectorAll('#sec-keys tbody tr')].map(r => r.children[1]?.textContent.trim());
      t('Schlüssel: KI-Schlüssel mit Beschriftung „KI lesen“, Hinweis auf Verbindungen',
        labels.includes('KI lesen') && /Verbindungen/.test(access.querySelector('[data-role="keys-mcp-hint"]')?.textContent || ''), labels.join(', '));
      t('Schlüssel: Zeilen zu Home Assistant und zu den KI-Schlüsseln', !!access.querySelector('[data-role="keys-all"] a[href="#/connections/homeassistant"]') && !!access.querySelector('[data-role="keys-all"] a[href="#/connections/ai/connect"]'));
      t('Zugriff: Weg zu den Schlüsseln bleibt', !!(await settingsPage('access')).querySelector('#keys-moved a[href="#/connections/keys"]'));

      // Widerrufen: Rückfrage, Liste leer, Vorlagen wieder mit Platzhalter
      view = await connPage('ai', 'connect');
      const c2 = view.querySelector('#mcp-connect-card');
      t('KI-Assistenten: nach dem Neuladen steht der Schlüssel nicht mehr in den Vorlagen',
        (c2?.querySelector('[data-mcp-block="cursor"]')?.textContent || '').includes('Bearer etk_…'));
      c2?.querySelector('[data-mcp-revoke]')?.click();
      await tick(150);
      global.document.querySelector('.modal [data-act="ok"]')?.click();
      await tick(400);
      t('KI-Assistenten: Widerrufen mit Rückfrage, danach kein Schlüssel und Stand „ohne Schlüssel“',
        sent.some(s => s.method === 'DELETE' && /\/api\/auth\/keys\/k_/.test(s.url)) && !!c2?.querySelector('[data-role="mcp-keys-none"]')
        && global.document.activeElement?.id === 'mcp-key-name');
      t('KI-Assistenten: danach Stand „ohne Schlüssel“', (await connPage('ai')).querySelector('#mcp-card [data-role="mcp-state"]')?.dataset.state === 'no-key');
    } finally {
      global.fetch = realFetch;
      await realFetch(`${HOST}/api/settings`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ mcp_enabled: false }) }).then(r => r.text()).catch(() => {});
    }

    // Vorschläge ablehnen und Protokoll mit Blättern (Antworten des Servers nachgestellt)
    const now = Date.parse('2026-11-03T10:00:00Z');
    const journal = Array.from({ length: 60 }, (_, i) => ({ at: new Date(now - i * 60000).toISOString(), key_id: 'k_1', key_name: 'Laptop',
      client: { name: 'vscode', version: '1.106' }, method: 'tools/call', name: i % 2 ? 'get_overview' : 'list_meters',
      result: i === 0 ? 'denied' : 'ok', status: 200, code: null, error_id: null, version: '2026-07-28', ms: 12 + i }));
    let proposals = [{ id: 'mp_aaaaaaaaaaaaaaaaaaaaaaaa', kind: 'reading', summary: 'Gas, Zähler Keller: Stand 12 345,6 m³ am 02.11.2026 eintragen (geschätzt: nein).',
      key_name: 'Laptop', status: 'open', created_at: '2026-11-03T10:00:00+01:00', expires_at: '2026-11-03T10:15:00+01:00' }];
    const deleted = [];
    const json = (data) => new Response(JSON.stringify({ success: true, data }), { status: 200, headers: { 'Content-Type': 'application/json' } });
    global.fetch = (u, o = {}) => {
      const url = String(u), method = (o.method || 'GET').toUpperCase();
      if (method === 'GET' && url.endsWith('/api/mcp/status')) return Promise.resolve(json({ enabled: true, setting: true, locked_by_env: false, share_identifiers: false, share_documents: false, apply_in_app: true, login_active: false }));   // v3.12.0 (Nachprüfung A1)
      if (method === 'GET' && url.endsWith('/api/mcp/journal')) return Promise.resolve(json(journal.slice().reverse()));   // Reihenfolge macht die Karte
      if (method === 'GET' && url.endsWith('/api/mcp/proposals')) return Promise.resolve(json(proposals));
      if (method === 'DELETE' && url.includes('/api/mcp/proposals/')) { deleted.push(url.split('/').pop()); proposals = []; return Promise.resolve(json({ rejected: true })); }
      return realFetch(u, o);
    };
    try {
      const v = await connPage('ai');
      const act = (await renderView(`${ROOT}/views/activity-ai.js`)).view.querySelector('#mcp-activity-card');
      // v3.12.0 (Nachprüfung A1) — keine Anmeldung aktiv: Die Karte sagt, was der Schalter dann nicht schützt
      t('KI-Assistenten: ohne Anmeldung ein Hinweis am Schalter', /Anmeldung ist aus/.test(v.querySelector('[data-role="mcp-no-login"]')?.textContent || ''));
      const rows = act?.querySelectorAll('[data-mcp-journal]') || [];
      const first = rows[0]?.textContent.replace(/\s+/g, ' ') || '';
      t('KI-Assistenten: Protokoll neueste zuerst, Programm, Aufruf, Ergebnis, Dauer; ab 51 Einträgen mit Blättern',
        rows.length === 25 && /Laptop/.test(first) && /vscode 1\.106/.test(first) && /list_meters/.test(first) && /abgewiesen/.test(first)
        && /12 ms/.test(first) && !!act.querySelector('[data-pager="mcp-journal"]'), `${rows.length} · ${first}`);
      act.querySelector('[data-pager="mcp-journal"] [data-pager-go="next"]')?.click();
      await tick(50);
      t('KI-Assistenten: Protokoll blättert', act.querySelectorAll('[data-mcp-journal]').length === 25
        && /26–50|26-50/.test(act.querySelector('.pager__range')?.textContent || ''), act.querySelector('.pager__range')?.textContent);
      const todoKi = await todoPage('art=ki');
      t('Zu tun: ohne Anmeldung derselbe Hinweis bei den Vorschlägen', /Anmeldung ist aus/.test(todoKi.querySelector('[data-role="mcp-no-login"]')?.textContent || ''));
      const prow = todoKi.querySelector('[data-mcp-proposal]');
      t('KI-Assistenten: offener Vorschlag mit Art, Zusammenfassung und „Ablehnen“',
        /Zählerstand/.test(prow?.textContent || '') && /12 345,6 m³/.test(prow?.textContent || '') && !!prow?.querySelector('[data-mcp-reject]'));
      prow.querySelector('[data-mcp-reject]').click();
      await tick(150);
      const modal = global.document.querySelector('.modal');
      t('KI-Assistenten: Ablehnen fragt nach und nennt den Vorschlag', /ablehnen\?/.test(modal?.textContent || '') && /12 345,6 m³/.test(modal?.querySelector('[data-role="confirm-detail"]')?.textContent || ''));
      global.document.querySelector('.modal [data-act="ok"]')?.click();
      await tick(300);
      t('KI-Assistenten: abgelehnt (DELETE), Liste neu vom Server, Fokus auf dem Filter',
        deleted[0] === 'mp_aaaaaaaaaaaaaaaaaaaaaaaa' && !!todoKi.querySelector('[data-role="todo-empty"]')
        && global.document.activeElement?.dataset?.art === 'ki', `${deleted.join()} ${global.document.activeElement?.dataset?.art}`);
    } finally { global.fetch = realFetch; }

    // v3.12.0 (Skeptiker M1) — Übernehmen in der App: Rückfrage mit dem ganzen Satz, POST, Liste vom Server, Hinweis über „Zu tun“
    {
      let open = [{ id: 'mp_bbbbbbbbbbbbbbbbbbbbbbbb', kind: 'reading', summary: 'Gas: Stand 13.200 m³ am 04.11.2026 eintragen (geschätzt: nein).',
        key_name: 'Laptop', status: 'open', created_at: '2026-11-04T10:00:00+01:00', expires_at: '2026-11-05T10:00:00+01:00', untrusted: { name: 'Keller', note: 'Vom Flur abgelesen' } }];
      const posted = [];
      global.fetch = (u, o = {}) => {
        const url = String(u), method = (o.method || 'GET').toUpperCase();
        if (method === 'GET' && url.endsWith('/api/mcp/status')) return Promise.resolve(json({ enabled: true, setting: true, locked_by_env: false, share_identifiers: false, share_documents: false, apply_in_app: true }));
        if (method === 'GET' && url.endsWith('/api/mcp/proposals')) return Promise.resolve(json(open));
        if (method === 'POST' && url.endsWith('/apply')) { posted.push(url); open = []; return Promise.resolve(json({ proposal_id: 'mp_b', kind: 'reading', status: 'applied', applied: [], skipped: [], failed: [], activity_ids: [] })); }
        return realFetch(u, o);
      };
      try {
        const act = await todoPage('art=ki');
        const row = act?.querySelector('[data-mcp-proposal]');
        t('Zu tun: Vorschlag als Zeile mit Art, Schlüssel, Frist und Knöpfen',
          /Zählerstand/.test(row?.textContent || '') && /Laptop/.test(row?.textContent || '') && /Gültig bis/.test(row?.textContent || '')
          && !!row.querySelector('[data-role="mcp-proposal-summary"]') && !!row.querySelector('[data-role="mcp-proposal-actions"] [data-mcp-apply]'));
        t('Zu tun: Filter „KI-Vorschläge“ und Zusage, wer bestätigt', !!act.querySelector('[data-art="ki"].active') && /Übernehmen/.test(act.querySelector('[data-role="mcp-proposals-hint"]')?.textContent || ''));
        t('KI-Assistenten: Vorschlag mit „Übernehmen“, Zahl an der Karte, Zähler neben dem Satz, Frist',
          !!row?.querySelector('[data-mcp-apply]') && !!row?.querySelector('[data-mcp-reject]') && act.querySelector('[data-art="ki"] [data-role="todo-count"]')?.textContent.trim() === '1'
          && /Keller/.test(row.querySelector('[data-role="mcp-proposal-context"]')?.textContent || '') && /Vom Flur abgelesen/.test(row.querySelector('[data-role="mcp-proposal-context"]')?.textContent || '') && /Übernehmen/.test(act.querySelector('[data-role="mcp-proposals-hint"]')?.textContent || ''));
        row.querySelector('[data-mcp-apply]').click();
        await tick(150);
        global.document.querySelector('.modal [data-act="cancel"]')?.click();
        await tick(200);
        t('KI-Assistenten: Abbrechen in der Rückfrage übernimmt nichts', posted.length === 0 && !!act.querySelector('[data-mcp-proposal]'), posted.join());
        act.querySelector('[data-mcp-apply]').click();
        await tick(150);
        const modal = global.document.querySelector('.modal');
        t('KI-Assistenten: Übernehmen fragt nach, nennt Schlüssel, Satz und Zähler',
          /übernehmen\?/.test(modal?.textContent || '') && /Laptop/.test(modal?.textContent || '')
          && /13\.200 m³/.test(modal?.querySelector('[data-role="confirm-detail"]')?.textContent || '') && /Keller/.test(modal?.querySelector('[data-role="confirm-detail"]')?.textContent || ''));
        global.document.querySelector('.modal [data-act="ok"]')?.click();
        await tick(300);
        t('KI-Assistenten: übernommen (POST …/apply), Liste leer, Fokus auf dem Filter',
          posted.length === 1 && /\/api\/mcp\/proposals\/mp_b+\/apply$/.test(posted[0]) && !!act.querySelector('[data-role="todo-empty"]')
          && act.querySelector('[data-art="ki"] [data-role="todo-count"]')?.textContent.trim() === '0' && global.document.activeElement?.dataset?.art === 'ki', posted.join());
      } finally { global.fetch = realFetch; }
    }

    // v3.12.0 (Skeptiker M1) — offene Vorschläge warten: Hinweis über „Zu tun“ mit Sprung zur Karte; Schalter aus: kein Abruf
    {
      const asked = [];
      const dash = async (settings, open) => {
        asked.length = 0;
        (await import(`${ROOT}/state.js`)).invalidateSettings();
        global.fetch = async (u, o = {}) => {
          const url = String(u);
          if (url.endsWith('/api/mcp/proposals')) { asked.push(url); return json(open); }
          const res = await realFetch(u, o);
          if (!url.endsWith('/api/settings') || (o.method || 'GET').toUpperCase() !== 'GET') return res;
          const body = await res.json();
          return json({ ...body.data, ...settings });
        };
        const { view: dv } = await renderView(`${ROOT}/views/dashboard.js`);
        await tick(300);
        return dv;
      };
      try {
        const two = [{ id: 'mp_a' }, { id: 'mp_b' }];
        const on = (await dash({ mcp_enabled: true, mcp_apply_in_app: true }, two)).querySelector('[data-role="mcp-proposals-waiting"] a');
        t('Dashboard: zwei Vorschläge warten, Hinweis mit Zahl und Sprung zur Karte', /2 offene Vorschläge/.test(on?.textContent || '') && on?.getAttribute('href') === '#/todo?art=ki', on?.textContent);
        const none = await dash({ mcp_enabled: true, mcp_apply_in_app: true }, []);
        t('Dashboard: kein offener Vorschlag, kein Hinweis', asked.length === 1 && !none.querySelector('[data-role="mcp-proposals-waiting"]'));
        const off = await dash({ mcp_enabled: true, mcp_apply_in_app: false }, two);
        t('Dashboard: Schalter aus, kein Abruf und kein Hinweis', asked.length === 0 && !off.querySelector('[data-role="mcp-proposals-waiting"]'));
        const lev = await import(`${ROOT}/lib/levels.js`);
        const before = lev.currentLevel();
        lev.applyLevel('beginner');
        const beginner = await dash({ mcp_enabled: true, mcp_apply_in_app: true }, two);
        lev.applyLevel(before);
        t('Dashboard: auch die Einsteiger-Ansicht nennt die wartenden Vorschläge', !!beginner.querySelector('[data-role="todo"][data-variant="beginner"]') && !!beginner.querySelector('[data-role="mcp-proposals-waiting"] a'));
      } finally { global.fetch = realFetch; (await import(`${ROOT}/state.js`)).invalidateSettings(); }
    }

    // ET_MCP=off: Stand „Gesperrt“, Schalter gesperrt, keine Karte zum Verbinden
    global.fetch = (u, o = {}) => (String(u).endsWith('/api/mcp/status') && (o.method || 'GET') === 'GET'
      ? Promise.resolve(json({ enabled: false, setting: true, locked_by_env: true, share_identifiers: false, share_documents: false }))
      : realFetch(u, o));
    try {
      const v = await connPage('ai');
      const st = v.querySelector('#mcp-card [data-role="mcp-state"]');
      const sw = v.querySelector('#mcp-enabled');
      t('KI-Assistenten: ET_MCP=off als feste Sperre sichtbar, Schalter gesperrt, ohne „verbinden“',
        st?.dataset.state === 'locked' && /ET_MCP=off/.test(st.textContent) && sw?.disabled === true && sw.checked === true
        && /ET_MCP/.test(v.querySelector(`#${sw.getAttribute('aria-describedby')}`)?.textContent || '')
        && !v.querySelector('a[href="#/connections/ai/connect"]') && !(await connPage('ai', 'connect')).querySelector('#mcp-connect-card'), st?.textContent);
    } finally { global.fetch = realFetch; }

    // Mitglied: keine Karte, keine Anfrage an /api/mcp/… (die Routen sind nur für Verwalter)
    const asked = [];
    global.fetch = (u, o = {}) => {
      const url = String(u);
      if (url.includes('/api/mcp')) asked.push(url);
      if (url.endsWith('/api/session') && (o.method || 'GET') === 'GET') {
        return Promise.resolve(json({ mode: 'password', authenticated: true, role: 'member', user: { id: 'u_anna', name: 'Anna', role: 'member', prefs: {} } }));
      }
      return realFetch(u, o);
    };
    const levels = await import(`${ROOT}/lib/levels.js`);
    try {
      levels.setSession({ mode: 'password', authenticated: true, role: 'member', user: { id: 'u_anna', name: 'Anna', role: 'member', prefs: {} } });
      const ha = await connPage('homeassistant');
      const ki = await connPage('ai');
      const list = await connPage();
      t('KI-Assistenten: Mitglieder sehen die Karten nicht und fragen nichts ab',
        !!ha.querySelector('#ha-card') && !ki.querySelector('#mcp-card, #mcp-connect-card') && !!ki.querySelector('[data-role="mcp-admin-only"]') && asked.length === 0, asked.join(', '));
      t('Verbindungen: Mitglieder sehen weder KI noch Schlüssel', !list.querySelector('#v-ki, #v-schluessel') && !!list.querySelector('#v-ha') && asked.length === 0);
      const td = await todoPage('art=ki');
      t('Zu tun: Mitglieder sehen keine KI-Zeilen, keinen Filter, keine Anfrage', !td.querySelector('[data-art="ki"], [data-mcp-proposal]') && !!td.querySelector('[data-art="alle"].active') && asked.length === 0, asked.join(', '));
      const hist = await (async () => (await renderView(`${ROOT}/views/activity.js`)).view)();
      t('Verlauf: Mitglieder sehen keine Zugriffe der KI', !hist.querySelector('[data-role="history-pills"]'));
      const ai = (await renderView(`${ROOT}/views/activity-ai.js`)).view;
      t('Zugriffe der KI: Mitglied bekommt einen Satz, keine Anfrage', !!ai.querySelector('[data-role="mcp-admin-only"]') && asked.length === 0);
    } finally { levels.setSession(null); global.fetch = realFetch; }
  } catch (e) { t('KI-Assistenten: render', false, e.message); }

  // ── 5b. v3.4.0 (N1021) — ein Formularraster, Einstellungen im Raster ──
  // Kästchen-Beschriftung in Satzschreibung: jedes Kästchen sitzt in einem
  // Label mit .check (oder .settings-field__check), nie in einem nackten
  // Feld-Label, das die Versalien erbt.
  const caseOk = (root) => [...root.querySelectorAll('input[type="checkbox"], input[type="radio"]')]
    .filter(i => i.closest('label')).every(i => i.closest('label').matches('.check, .settings-field__check'));
  const noOldGrid = (root) => !root.querySelector('.form-row, .form-grid, [style*="flex-end"]');
  try {
    const { view } = await renderView(`${ROOT}/views/contracts.js`, ['strom']);
    await new Promise(r => setTimeout(r, 400));
    view.querySelector('[data-action="new-contract"]')?.click();
    await new Promise(r => setTimeout(r, 400));
    const form = global.document.querySelector('#modal-root #contract-form');
    const order = [...(form?.querySelectorAll(':scope > fieldset.fgroup') || [])]
      .map(f => f.dataset.section || f.dataset.group || f.dataset.role || '');
    const want = ['contract', 'term', 'working_prices', 'base_prices', 'advance_payments', 'grid_reduction', 'grid-tou', 'bonus', 'special'];
    t('N1021 Vertrag: Gruppen in der Reihenfolge der Rechnung', want.every((k, i) => order.indexOf(k) >= 0 && (i === 0 || order.indexOf(k) > order.indexOf(want[i - 1]))), order.join(' → '));
    const notes = form?.querySelector('[name="notes"]');
    const lastGroup = [...(form?.querySelectorAll('fieldset.fgroup') || [])].at(-1);
    t('N1021 Vertrag: Notizen am Ende', !!notes && !!lastGroup && !!(lastGroup.compareDocumentPosition(notes) & global.window.Node.DOCUMENT_POSITION_FOLLOWING) && !notes.closest('fieldset'));
    t('N1021 Vertrag: Legende im Kasten, Felder im Raster', !!form?.querySelector('fieldset.fgroup > legend') && !!form?.querySelector('.fgrid > .field.field--s [name="start"]'));
    t('N1021 Vertrag: kein zweites Spaltensystem, kein flex-end', !!form && noOldGrid(form));
    t('N1021 Vertrag: Kästchen in Satzschreibung', !!form && caseOk(form));
    // Preiszeilen im Listenraster; die zweite Zeile ist „nicht die erste" (Beschriftung nur oben)
    const wp = form?.querySelector('[data-group="working_prices"]');
    wp?.querySelector('[data-action="add-row"]')?.click();
    const rows = [...(wp?.querySelectorAll('.entries.rowlist > .rowlist__row.entry-row') || [])];
    t('N1021 Vertrag: Preiszeilen im Zeilenraster mit ✕ als eigener Spalte', rows.length === 2 && rows.every(r => r.querySelector(':scope > .rowlist__del'))
      && rows[1].matches('.rowlist__row + .rowlist__row') && !!rows[1].querySelector(':scope > .field > label'), `${rows.length} Zeilen`);
    // Zeitfenster: von und bis gleich (Text), „+ Zeitfenster" im Kopf
    form?.querySelector('[data-action="add-tou"]')?.click();
    const tou = form?.querySelector('.tou-row');
    t('N1021 Vertrag: Zeitfenster von/bis einheitlich, Knopf im Gruppenkopf',
      tou?.querySelector('[data-role="tou-from"]')?.type === 'text' && tou?.querySelector('[data-role="tou-to"]')?.type === 'text'
      && form.querySelector('[data-action="add-tou"]')?.classList.contains('fgroup__add'));
  } catch (e) { t('N1021 Vertrag', false, e.message); }

  // v3.5.0 (GitHub #34) — Wasservertrag: Abschnitt „Sonderzahlungen“ im Raster
  // des Standardvertrags; die Zeile wird gespeichert (gegen den Testserver,
  // danach zurückgesetzt)
  try {
    const { api } = await import(`${ROOT}/api.js`);
    const { view } = await renderView(`${ROOT}/views/contracts.js`, ['wasser']);
    await new Promise(r => setTimeout(r, 400));
    const card = view.querySelector('.contract-card[data-utility="wasser"]');
    const counts = card?.querySelector('.contract-card__counts')?.textContent || '';
    t('#34 Wasservertrag: Karte zählt die Sonderzahlungen', /Sonderzahlung|special payment/i.test(counts), counts.replace(/\s+/g, ' ').trim());
    // v3.12.0 — „Brief schreiben“ an der Karte (was sie anbietet, sagt der Server)
    t('Vertragskarte: Knopf „Brief schreiben“', !!card?.querySelector('[data-role="contract-letter"]'));
    const cid = card?.dataset.contractId;
    card?.querySelector('[data-edit-contract]')?.click();
    await new Promise(r => setTimeout(r, 300));
    const form = global.document.querySelector('#modal-root #water-contract-form');
    const sec = form?.querySelector('fieldset.fgroup.entry-group[data-section="special"]');
    t('#34 Wasservertrag: Abschnitt Sonderzahlungen wie bei Gas (Kasten, Knopf im Kopf)', !!sec && !!sec.querySelector(':scope > legend')
      && !!sec.querySelector(':scope > [data-action="add-special"].fgroup__add'));
    sec?.querySelector('[data-action="add-special"]')?.click();
    const row = sec?.querySelector('.entries.rowlist > .special-row.rowlist__row');
    t('#34 Wasservertrag: Zeile im Zeilenraster mit Art und ✕', !!row?.querySelector('[data-role="kind"]') && !!row?.querySelector(':scope > .rowlist__del'));
    // halbe Zeile (Datum ohne Betrag): markiert, nicht abgeschickt — wie bei Gas
    row.querySelector('[data-role="date"]').value = '2025-03-15';
    global.document.querySelector('#modal-root [data-act="save"]')?.click();
    await new Promise(r => setTimeout(r, 200));
    t('#34 Wasservertrag: halbe Sonderzahlung wird vor dem Absenden markiert',
      row.querySelector('[data-role="amount"]')?.classList.contains('invalid') && !!global.document.querySelector('#modal-root #water-contract-form'));
    row.querySelector('[data-role="amount"]').value = '42,50';
    const kind = row.querySelector('[data-role="kind"]');
    kind.value = 'nachzahlung_mit';
    kind.dispatchEvent(new global.window.Event('change', { bubbles: true }));
    t('#34 Wasservertrag: „mit Auswirkung“ zeigt die Abschlagsanpassung', row.querySelector('[data-role="advance-block"]')?.hidden === false);
    row.querySelector('[data-role="new-advance"]').value = '45';
    row.querySelector('[data-role="advance-from"]').value = '2025-04-01';
    // collectWaterForm liest das Formular mit `new FormData(form)`; Nodes
    // eigenes FormData kennt kein JSDOM-Formular — für den Klick das der Seite
    const nodeFormData = global.FormData;
    global.FormData = global.window.FormData;
    let saved = null, sp = null;
    try {
      global.document.querySelector('#modal-root [data-act="save"]')?.click();
      for (let i = 0; i < 40 && !sp; i++) {
        await new Promise(r => setTimeout(r, 100));
        saved = await api.contract('wasser', cid);
        sp = (saved?.special_payments || []).find(p => p.date === '2025-03-15') || null;
      }
    } finally { global.FormData = nodeFormData; }
    t('#34 Wasservertrag: Sonderzahlung gespeichert, mit neuem Abschlag',
      sp?.kind === 'nachzahlung_mit' && sp.amount_eur === 42.5 && sp.new_advance_eur === 45 && sp.advance_from === '2025-04-01',
      sp ? JSON.stringify(sp) : `nicht gespeichert: ${(global.document.querySelector('#toast-stack')?.textContent || '').trim()}`
        + ` [${[...(form?.querySelectorAll('.invalid') || [])].map(el => el.getAttribute('data-field') || el.getAttribute('data-role') || el.name).join(',')}]`);
    // v3.12.0 — Rundreise Dialog: erneut öffnen und unverändert speichern behält die Kennungen der
    // Sonderzahlungen (bisher vergab jedes Speichern neue; eine gebuchte Rechnung fand ihre Zahlung nicht mehr)
    if (sp) {
      const ids = (saved.special_payments || []).map(p => p.id);
      const { view: v2 } = await renderView(`${ROOT}/views/contracts.js`, ['wasser']);
      await new Promise(r => setTimeout(r, 400));
      v2.querySelector(`.contract-card[data-contract-id="${cid}"] [data-edit-contract]`)?.click();
      await new Promise(r => setTimeout(r, 300));
      const rows = [...global.document.querySelectorAll('#modal-root #water-contract-form [data-section="special"] .special-row')];
      t('Vertragsdialog: jede Sonderzahlung trägt ihre Kennung', rows.length === ids.length && rows.every((r, i) => r.dataset.spId === ids[i]),
        `${rows.map(r => r.dataset.spId).join(',')} / ${ids.join(',')}`);
      // den Betrag der neuen Zeile korrigieren: Nur die mitgeschickte Kennung hält sie fest
      // (eine unveränderte Zeile ordnet auch der Server wieder zu)
      const mine = rows.find(r => r.dataset.spId === sp.id);
      if (mine) mine.querySelector('[data-role="amount"]').value = '43,00';
      global.FormData = global.window.FormData;
      let again = null;
      try {
        global.document.querySelector('#modal-root [data-act="save"]')?.click();
        for (let i = 0; i < 40; i++) {
          await new Promise(r => setTimeout(r, 100));
          if (!global.document.querySelector('#modal-root #water-contract-form')) break;
        }
        again = await api.contract('wasser', cid);
      } finally { global.FormData = nodeFormData; }
      t('Vertragsdialog: speichern behält die Kennungen der Sonderzahlungen, auch mit korrigiertem Betrag',
        JSON.stringify((again?.special_payments || []).map(p => p.id)) === JSON.stringify(ids)
          && (again?.special_payments || []).find(p => p.id === sp.id)?.amount_eur === 43,
        JSON.stringify((again?.special_payments || []).map(p => [p.id, p.amount_eur])));
      saved = again || saved;
    }
    if (sp) await api.updateContract('wasser', cid, { special_payments: (saved.special_payments || []).filter(p => p.id !== sp.id) });
  } catch (e) { t('#34 Wasservertrag', false, e.message); }

  {
    // v3.13.0 — Startansicht der Verbrauchsart: Verträge ohne Arbeitspreis → „Preis fehlt“ an Kosten, Saldo und
    // „Saldo kurz“ mit Weg zum Vertrag, kein Betrag aus dem Grundpreis (danach die Preise zurück)
    const saved = [];
    const { api } = await import(`${ROOT}/api.js`);
    try {
      for (const c of (await api.contracts('gas')) || []) {
        if (c.is_shadow) continue;
        saved.push([c.id, c.working_prices || []]);
        await api.updateContract('gas', c.id, { working_prices: [] });
      }
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas']);
      await new Promise(r => setTimeout(r, 800));
      const cost = view.querySelector('[data-role="kpi-cost"]');
      t('Preis fehlt: Kachel Kosten ohne Betrag, mit Weg zum Vertrag', !!cost?.hasAttribute('data-price-missing') && !/€/.test(cost?.textContent || '')
        && view.querySelector('[data-role="price-missing-link"]')?.getAttribute('href') === '#/utility/gas/contracts', cost?.textContent);
      const bal = view.querySelector('[data-role="kpi-balance"]');
      t('Preis fehlt: kein Saldo in der Kachel Abschläge', !bal || (bal.hasAttribute('data-price-missing') && !/Guthaben|Nachzahlung/.test(bal.textContent)), bal?.textContent);
      const short = view.querySelector('[data-role="saldo-kurz-price-missing"]');
      t('Preis fehlt: „Saldo kurz“ ohne „zurück“ und ohne Betrag', !!short && !/€/.test(short.textContent)
        && !!short.querySelector('a[href="#/utility/gas/contracts"]'), view.querySelector('[data-role="saldo-kurz"]')?.textContent?.replace(/\s+/g, ' '));
    } catch (e) { t('Preis fehlt (Startansicht)', false, e.stack || e.message); }
    finally { for (const [id, wp] of saved) await api.updateContract('gas', id, { working_prices: wp }).catch(() => {}); }
  }

  {
    // v3.14.0 (Paket D4b, W2-31) — Tage ohne Preis (Arbeitspreis erst ab dem 15.01. des Vorjahres, das Vorjahr im Kalenderjahr
    // per Adresse, unabhängig vom heutigen Tag): Kachel „Abschläge“ mit vorläufigem Saldo ohne „Nachzahlung“ oder „Guthaben“,
    // Kachel „Kosten“ mit „Preis fehlt für n Tage“ (danach Preise und Ansicht zurück)
    const saved = [];
    const { api } = await import(`${ROOT}/api.js`);
    const bpm = await import(`${ROOT}/lib/billing-period.js`);
    const mode = bpm.periodMode();
    // das Jahr vor dem jüngsten Jahr mit Monatswerten der Daten (nicht der Uhr): ein ganzes Jahr mit Daten
    const years = ((await api.consumption('gas'))?.monthly_total || []).map(m => Number(String(m.ym).slice(0, 4))).filter(Number.isInteger);
    const y = Math.max(...years) - 1;
    try {
      bpm.setPeriodMode('calendar');
      for (const c of (await api.contracts('gas')) || []) {
        if (c.is_shadow) continue;
        saved.push([c.id, c.working_prices || []]);
        const ct = Number((c.working_prices || []).find(e => Number(e?.ct_per_kwh) > 0)?.ct_per_kwh) || 10;
        await api.updateContract('gas', c.id, { working_prices: [{ from: String(c.start) > `${y}-01-15` ? c.start : `${y}-01-15`, ct_per_kwh: ct }] });
      }
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams(`year=${y}`) });
      await new Promise(r => setTimeout(r, 800));
      const bal = view.querySelector('[data-role="kpi-balance"]');
      const days = view.querySelector('[data-role="kpi-price-missing-days"]');
      t('Tage ohne Preis: Kachel Abschläge mit vorläufigem Saldo, ohne „Nachzahlung“ und „Guthaben“', !!bal?.hasAttribute('data-provisional')
        && !/Guthaben|Nachzahlung/.test(bal.textContent) && /vorläufig/.test(bal.textContent), bal?.textContent?.replace(/\s+/g, ' '));
      t('Tage ohne Preis: Kachel Kosten nennt die Tage', /^Preis fehlt für \d+ Tage?$/.test(days?.textContent || ''), days?.textContent);
    } catch (e) { t('Tage ohne Preis (Startansicht)', false, e.stack || e.message); }
    finally {
      for (const [id, wp] of saved) await api.updateContract('gas', id, { working_prices: wp }).catch(() => {});
      bpm.setPeriodMode(mode);
    }
  }

  try {
    const { view } = await renderView(`${ROOT}/views/meters.js`, ['strom']);
    await new Promise(r => setTimeout(r, 400));
    view.querySelector('[data-action="new-meter"]')?.click();
    await new Promise(r => setTimeout(r, 300));
    const form = global.document.querySelector('#modal-root #meter-form');
    const first = form?.querySelector('fieldset.fgroup');
    t('N1021 Zähler: Rolle und Erfassung in der ersten Gruppe', first?.dataset.section === 'meter'
      && !!first.querySelector('[name="role"]') && !!first.querySelector('[name="capture"]') && !!first.querySelector('[name="name"]'));
    const groups = [...(form?.querySelectorAll('fieldset.fgroup') || [])].map(f => f.dataset.section || f.dataset.role || '');
    t('N1021 Zähler: Gerät → Aufbau → Marktlokation → Zäsuren', ['device', 'topology', 'market', 'baseline'].every((k, i, a) => groups.indexOf(k) > (i ? groups.indexOf(a[i - 1]) : 0)), groups.join(' → '));
    const notes = form?.querySelector('[name="notes"]');
    t('N1021 Zähler: Notizen am Ende, ohne Kasten', !!notes && !notes.closest('fieldset') && !!(form.querySelector('[data-section="baseline"]').compareDocumentPosition(notes) & global.window.Node.DOCUMENT_POSITION_FOLLOWING));
    t('N1021 Zähler: Zäsur-Knopf im Raster statt flex-end', !!form?.querySelector('.fgrid > .field > #bl-add:first-child') && noOldGrid(form));
    // v3.9.0 (F1032) — Zählwerk (OBIS-Kennzahl) im Block „Aufbau“ mit Vorschlägen HT/NT
    const obis = form?.querySelector('[data-section="topology"] #mf-obis');
    const opts = [...(form?.querySelectorAll('#mf-obis-list option') || [])].map(o => o.value);
    t('F1032 Zähler: Zählwerk im Aufbau, Vorschläge 1.8.0/1.8.1/1.8.2', !!obis && opts.join(',') === '1.8.0,1.8.1,1.8.2'
      && obis.getAttribute('aria-describedby') === 'mf-obis-hint', opts.join(','));
  } catch (e) { t('N1021 Zähler', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/tariff.js`);
    await new Promise(r => setTimeout(r, 300));
    const util = view.querySelector('#t-util');
    if (util) { util.value = 'strom'; util.dispatchEvent(new global.window.Event('change', { bubbles: true })); }
    await new Promise(r => setTimeout(r, 600));
    view.querySelector('#t-addshadow')?.click();
    await new Promise(r => setTimeout(r, 200));
    const body = global.document.querySelector('#modal-root .modal__body');
    const dyn = [...(body?.querySelectorAll('[data-dyn]') || [])];
    // Bis v3.3 übersteuerte `.form-grid label{display:flex}` das hidden-Attribut
    // v3.15.0 (B4) — drei Felder: Aufschlag, Umsatzsteuer, Messsystem
    t('N1021 Angebot: Felder des dynamischen Tarifs mit hidden, im Raster statt .form-grid',
      dyn.length === 3 && ['s-markup', 's-vat', 's-metering'].every(id => dyn.some(el => el.querySelector(`#${id}`))) && dyn.every(el => el.hidden && el.matches('.fgrid > .field')) && !body.querySelector('.form-grid'), `${dyn.length} Felder`);
    t('N1021 Angebot: Kästchen in Satzschreibung', !!body && caseOk(body));
  } catch (e) { t('N1021 Angebot', false, e.message); }
  // v3.15.1 — ein Angebot gehört zu einem Zähler: ohne einen ist „Angebot erfassen“ gesperrt wie „Neuer Vertrag“ unter Verträge
  {
    const realFetch = global.fetch;
    try {
      const button = async () => {
        const { view } = await renderView(`${ROOT}/views/tariff.js`, [], { query: new URLSearchParams('utility=strom') });
        return view.querySelector('#t-addshadow');
      };
      const withMeter = await button();
      global.fetch = async (input, init) => (/\/api\/utility\/strom\/(meters|groups|meter-groups)$/.test(String(input))
        ? new Response(JSON.stringify({ success: true, data: [] }), { status: 200, headers: { 'Content-Type': 'application/json' } }) : realFetch(input, init));
      const without = await button();
      t('Wechsel prüfen: „Angebot erfassen“ nur mit einem Zähler', !!withMeter && !withMeter.disabled && !!without && without.disabled, `${withMeter?.disabled} / ${without?.disabled}`);
    } catch (e) { t('Wechsel prüfen: „Angebot erfassen“ nur mit einem Zähler', false, e.message); }
    finally { global.fetch = realFetch; }
  }

  try {
    const { view } = await renderView(`${ROOT}/views/reminders.js`);
    view.querySelector('#rem-add')?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
    const body = global.document.querySelector('#modal-root .modal__body');
    t('N1021 Termin: Formularraster, Intervall per hidden', !!body?.querySelector('.fgrid > .field > #f-title') && body.querySelector('#f-rm-wrap')?.hidden === true
      && !body.querySelector('.form-grid'));
  } catch (e) { t('N1021 Termin', false, e.message); }

  // Einstellungen: jede Karte im Raster, breite Karten am Ende
  // v3.14.0 (Tor) — auch die Seiten unter Haushalt: Nur „Verbrauchsarten“ mischt Gruppen beider Breiten
  // (Gasfaktoren breit zwischen schmalen), die Gegenprobe n1021a „breite Karte vor schmalen“ blieb sonst grün.
  try {
    const outside = [], order = [];
    for (const page of ['general', 'region', 'display', 'data', 'access', 'calculation', 'system', 'household:building', 'household:utilities']) {
      const view = await settingsPage(page);
      view.querySelectorAll('.card').forEach(c => { if (!c.parentElement?.classList.contains('settings-grid') && !c.matches('.settings-topics, .such__treffer')) outside.push(`${page}:${c.id || c.className}`); });
      view.querySelectorAll('.settings-grid').forEach(g => {
        const cards = [...g.children];
        const firstWide = cards.findIndex(c => c.classList.contains('settings-card--wide'));
        if (firstWide >= 0 && cards.slice(firstWide).some(c => !c.classList.contains('settings-card--wide'))) order.push(page);
      });
    }
    t('N1021 Einstellungen: jede Karte im Raster', outside.length === 0, outside.join(', '));
    t('N1021 Einstellungen: breite Karten am Seitenende', order.length === 0, order.join(', '));
    const util = await settingsPage('household:utilities');
    const au = util.querySelector('#active-utils-card');
    t('N1021 Einstellungen: „Aktive Verbrauchsarten" schmal, Kästchen in Spalten',
      !!au && !au.classList.contains('settings-card--wide') && util.querySelector('#active-utils')?.classList.contains('check-grid'));
    const integ = await connPage('homeassistant');
    const integM = await connPage('homeassistant', 'meters');
    const integT = await connPage('homeassistant', 'templates');
    t('Verbindungen › Home Assistant: Token schmal, Zuordnung und Vorlagen breit, je ein Reiter',
      !integ.querySelector('#ha-card').classList.contains('settings-card--wide') && !!integ.querySelector('#ha-card #btn-ha-generate, #ha-card #btn-ha-revoke')
      && integM.querySelector('#ha-setup-card')?.classList.contains('settings-card--wide')
      && integT.querySelector('#ha-templates-card')?.classList.contains('settings-card--wide') && !!integT.querySelector('#ha-templates-card #ha-yaml'));
    const accessPage = await settingsPage('access');
    const access = await connPage('keys');
    t('N1021 Einstellungen: Anmeldung schmal, API-Schlüssel breit unter Verbindungen',
      !!accessPage.querySelector('#security-card') && !accessPage.querySelector('#security-card').classList.contains('settings-card--wide')
      && access.querySelector('#keys-card')?.classList.contains('settings-card--wide') && !!access.querySelector('#keys-card #btn-key-create')
      && noOldGrid(accessPage));
    // v3.7.0 (Paket betrieb) — Schlüssel „nur Posteingang“ für Kurzbefehl und E-Mail
    const scopes = [...access.querySelectorAll('#key-scope option')].map(o => `${o.value}:${o.textContent.trim()}`);
    t('Zugriff: Bereich „nur Posteingang (PDF ablegen)“ wählbar', scopes.includes('inbox:nur Posteingang (PDF ablegen)'), scopes.join(' | '));
    const system = await settingsPage('system');
    const link = system.querySelector('#support-card a[data-support-link]');
    t('N1021 System: „Energietracker unterstützen" mit Link in neuem Tab',
      link?.getAttribute('href') === 'https://buymeacoffee.com/bingerminger' && link.getAttribute('target') === '_blank'
      && link.getAttribute('rel') === 'noopener noreferrer' && !system.querySelector('#support-card').classList.contains('settings-card--wide'),
      link?.outerHTML.slice(0, 120));
  } catch (e) { t('N1021 Einstellungen', false, e.message); }

  // ── 6. Utility-View: Delivery-Modus (Heizöl) ──
  try {
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['heizoel']);
    await new Promise(r => setTimeout(r, 500)); // async rerender
    const html = view.innerHTML;
    const ok = html.includes('Heiz\u00f6l') || html.includes('Lieferung') || html.includes('Zähler');
    t('utility(heizoel): render ohne Exception', html.length > 50 && ok);
    // Bei vorhandenem Tank: Lieferungs-Button + Tank-Balken
    const hasDeliveryUI = html.includes('Lieferung') || html.includes('Noch keine Zähler');
    t('utility(heizoel): Delivery-UI oder leerer Zustand', hasDeliveryUI);
    // v2.10.0 — Tankbuch: Bestandskurve, Herkunftshinweis, Peilstände
    t('utility(heizoel): Tankbuch mit Kurve, Hinweis und Peilständen',
      !!view.querySelector('#stock-chart') && !!view.querySelector('#btn-new-level')
        && /gerechnet|geschätzt/.test(html) && html.includes('Peilst'),
      'Kurve/Knopf/Hinweis fehlt');
    // v3.15.0 (Sichtung E84) — Monatsverbrauch und Bestand haben eine Tabelle; der Bestand je Monat und an jedem bekannten
    // Stand, nicht 365 Tageszeilen
    const foldOf = (id) => view.querySelector(`#${id}`)?.closest('.card')?.querySelector('[data-fold="chart-data"]');
    const stockRows = foldOf('stock-chart')?.querySelectorAll('tbody tr').length || 0;
    t('utility(heizoel): Monatsverbrauch und Bestand mit Datentabelle', (foldOf('month-chart')?.querySelectorAll('tbody tr').length || 0) > 0
      && stockRows > 0 && stockRows <= 12 + 40, `${stockRows} Zeilen Bestand`);
  } catch (e) { t('utility(heizoel): render', false, e.message); }

  // ── 7. Utility-View: kumulativ (Gas) — Regressionspfad nicht gebrochen ──
  try {
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas']);
    await new Promise(r => setTimeout(r, 500));
    const html = view.innerHTML;
    t('utility(gas): render ohne Exception', html.length > 50 && (html.includes('Gas') || html.includes('Zähler')));
    // v2.5.0 — F1012: Rechnungsprüfung nur bei Gas; seit v2.11.0 eine eigene
    // Seite, die Gas-Ansicht verweist mit Zähler und Jahr darauf (seit v3.1.0 mit Art)
    const bcHrefs = [...view.querySelectorAll('a[href^="#/bill-check"]')].map(a => a.getAttribute('href'));
    t('utility(gas): Verweis auf die Rechnungsprüfung', bcHrefs.some(h => h.startsWith('#/bill-check?utility=gas&meter=')),
      bcHrefs.join(' ') || 'kein Verweis');
    // v2.5.1 — Spalte „Sonderzahlungen" in „Verträge & Abschläge": Kopf mit
    // Erklärung, Zelle mit Netto und Tooltip der Einzelposten (Demo-Daten
    // führen am Gas-Vertrag eine Rückzahlung und eine Abschlagszahlung).
    // v2.13.0 (UI-17) — Erklärung über ⓘ, Einzelposten zum Aufklappen statt
    // Tooltip (auf dem iPhone unerreichbar)
    const spHead = view.querySelector('.contracts-table th.special-col');
    t('utility(gas): Spalte Sonderzahlungen mit Erklärung',
      !!spHead?.querySelector('.info-btn[data-glossary="specialPayment"]'));
    const spCells = [...view.querySelectorAll('.contracts-table td.special-cell')];
    // v3.15.0 (Feinschliff fs3, fs-F7) — der eine Aufklapper der App in der Zelle (zu), nicht mehr <details>
    const filled = spCells.find(td => td.querySelector('section.fold.special-details:not(.fold--open)'));
    const spItems = filled ? [...filled.querySelectorAll('.special-details__list li')].map(li => li.textContent) : [];
    t('utility(gas): Zelle Sonderzahlungen mit Netto + aufklappbaren Posten',
      !!filled && /[+−-]?\d/.test(filled.querySelector('.fold__title')?.textContent || '') && spItems.length > 0 && spItems.every(s => s.includes('·'))
      && !spCells.some(td => td.querySelector('details')),
      filled ? `${filled.querySelector('.fold__title')?.textContent.trim()} | ${spItems[0] || ''}` : `${spCells.length} Zellen, keine aufklappbar`);
    t('utility(gas): Hinweistext unter der Tabelle', view.innerHTML.includes('Sonderzahlungen =') || view.innerHTML.includes('Special payments ='));
    // v2.8.0 — Kachel und Saldo-Karte widersprechen sich nicht: Liegt die
    // letzte Ablesung im laufenden Jahr zurück, nennt die Abschlagskachel
    // ihren Stand (die Karte rechnet nach Kalender bis heute)
    // v3.10.0 (#49) — die Karte nennt Beginn und letzte Ablesung („Gemessen vom … bis zur letzten Ablesung am …“),
    // die Kachel ihren Beginn und denselben letzten Tag („Abschläge 01.01.2026 bis …“)
    const advLabel = [...view.querySelectorAll('.kpi__label')].map(e => e.textContent).find(s => /Abschläge/.test(s)) || '';
    const measured = (view.querySelector('[data-role="balance-span"]')?.textContent || '').match(/am (\d{2}\.\d{2}\.(\d{4}))/);
    const expectPartial = !!measured && measured[2] === String(new Date().getFullYear());
    t('utility(gas): Abschlagskachel nennt ihren Stand',
      expectPartial ? new RegExp(`Abschläge \\d{2}\\.\\d{2}\\.\\d{4} bis ${measured[1].replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}`).test(advLabel) : /Abschläge \d{4}/.test(advLabel), advLabel.trim());
    // Die Aufschlüsselung der Saldo-Karte ergibt die Summe
    // v3.13.0 — aus dem Stand abgeleitet: Am ersten Tag einer Periode (Neujahr, Stichtag 01.01.) ist noch kein
    // Grundpreis angefallen, dann gibt es nur einen Teil und keine Aufschlüsselung
    const consumedCol = view.querySelector('.balance-grid > div');
    const gasMain = ((await (await fetch(`${HOST}/api/utility/gas/meters`)).json()).data || []).find(m => !m.parent_meter_id && (m.active ?? true));
    const curGas = ((await (await fetch(`${HOST}/api/utility/gas/meters/${encodeURIComponent(gasMain?.id || '')}/contract-status`)).json()).data?.contracts || []).find(c => c.is_current);
    const baseSoFar = Number(curGas?.balance_measured?.until ? curGas.balance_measured.base : (curGas?.base_to_date ?? curGas?.actual_base_total)) || 0;
    t(`utility(gas): Saldo-Karte schlüsselt die Summe auf${baseSoFar > 0 ? '' : ' (noch kein Grundpreis: nur der Verbrauch)'}`,
      !!consumedCol && /Verbrauch/.test(consumedCol.textContent) && /Grundpreis/.test(consumedCol.textContent) === baseSoFar > 0, `Grundpreis bisher ${baseSoFar}`);

  } catch (e) { t('utility(gas): render', false, e.message); }

  // ── 7c. Rechnung prüfen (eigene Seite seit v2.11.0) ──
  // v2.5.2 — Stand alt/neu je Abschnitt mit Ableseart; Ersatzwerte (E)
  // tragen einen Tooltip, die Fußnote erklärt. Zeitraum aus der Adresse →
  // die Seite rechnet sofort.
  try {
    const { view } = await renderView(`${ROOT}/views/bill-check.js`, [],
      { query: new URLSearchParams('from=2025-01-01&to=2026-01-01') });
    t('billCheck: Seite mit Überschrift', view.querySelector('h1')?.textContent.includes('Rechnung prüfen'));
    for (let i = 0; i < 40 && !view.querySelector('#bc-result table'); i++) await new Promise(r => setTimeout(r, 100));
    const bcHead = [...view.querySelectorAll('#bc-result thead th')].map(th => th.textContent.trim());
    t('billCheck: Spalten Stand alt / Stand neu', bcHead.includes('Stand alt') && bcHead.includes('Stand neu'), bcHead.join('|'));
    const counters = [...view.querySelectorAll('#bc-result td.counter-cell')];
    const interpolated = counters.filter(td => td.dataset.kind === 'interpolated');
    t('billCheck: Ersatzwert-Zellen mit Kürzel E und Tooltip',
      interpolated.length > 0 && interpolated.every(td => /\bE\b/.test(td.textContent) && (td.getAttribute('title') || '').length > 10),
      `${interpolated.length} Ersatzwerte von ${counters.length} Ständen`);
    t('billCheck: abgelesene Stände ohne Kürzel',
      counters.some(td => td.dataset.kind === 'reading') && counters.filter(td => td.dataset.kind === 'reading').every(td => !td.querySelector('sup')));
    t('billCheck: Fußnote zur Ableseart', !!view.querySelector('#bc-result .bill-check-legend') && view.querySelector('#bc-result .bill-check-legend').textContent.includes('E ='));
  } catch (e) { t('billCheck: render', false, e.message); }

  // v3.1.0 (H5) — Rechnungsprüfung für Strom: Kostenspalten ohne Gasspalten, Formular „Laut Rechnung"
  try {
    const { view } = await renderView(`${ROOT}/views/bill-check.js`, [],
      { query: new URLSearchParams('utility=strom&from=2025-01-01&to=2026-01-01') });
    for (let i = 0; i < 40 && !view.querySelector('#bc-result table'); i++) await new Promise(r => setTimeout(r, 100));
    const head = [...view.querySelectorAll('#bc-result thead th')].map(th => th.textContent.trim());
    t('billCheck(strom): Kostenspalten ohne Gasspalten',
      head.includes('Verbrauchskosten') && head.includes('Feste Kosten') && !head.includes('Zustandszahl'), head.join('|'));
    t('billCheck(strom): eigene Summe genannt', /Nachgerechnet: .*\d/.test(view.querySelector('#bc-result .bill-check-total')?.textContent || ''));
    for (let i = 0; i < 20 && !view.querySelector('#bi-form'); i++) await new Promise(r => setTimeout(r, 100));
    t('billCheck(strom): Formular „Laut Rechnung" ohne CO₂-Felder', !!view.querySelector('#bi-form') && !view.querySelector('#bi-co2kg'));
  } catch (e) { t('billCheck(strom): render', false, e.message); }

  // v3.11.0 (Nachprüfung NP6) — ohne erfasste Rechnung (Gas im Schaufenster): der Satz „Prüfungen ab der ersten
  // Rechnung“ steht sichtbar über dem zugeklappten Abschnitt, nicht darin
  try {
    const { view } = await renderView(`${ROOT}/views/bill-check.js`, [], { query: new URLSearchParams('utility=gas') });
    for (let i = 0; i < 40 && view.querySelector('[data-role="rights-no-bill"]')?.hidden !== false; i++) await new Promise(r => setTimeout(r, 100));
    const nb = view.querySelector('[data-role="rights-no-bill"]');
    const cap = view.querySelector('[data-role="bills"]');
    t('billCheck (Nachprüfung NP6): ohne Rechnung der Satz zu den Rechten sichtbar, außerhalb des zugeklappten Abschnitts',
      !!nb && nb.hidden === false && !nb.closest('details, .fold') && /ab der ersten erfassten Rechnung/.test(nb.textContent) && !!nb.querySelector('a[href="#/inbox"]')
      && !!cap && !cap.querySelector('.fold--open') && !cap.querySelector('[data-role="rights-no-bill"]'), nb?.textContent);
  } catch (e) { t('billCheck (Nachprüfung NP6): Satz ohne Rechnung', false, e.message); }

  // v3.15.0 (#104, W2-92) — Posteingang ausgeblendet: derselbe Satz ohne „lade sie hoch“ und ohne Link in den Posteingang
  {
    const state = await import(`${ROOT}/state.js`);
    const patch = (body) => fetch(`${HOST}/api/settings`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
    try {
      await patch({ inbox_hidden: true });
      state.invalidateSettings();
      await state.getSettings();
      const { view } = await renderView(`${ROOT}/views/bill-check.js`, [], { query: new URLSearchParams('utility=gas') });
      for (let i = 0; i < 40 && view.querySelector('[data-role="rights-no-bill"]')?.hidden !== false; i++) await new Promise(r => setTimeout(r, 100));
      const nb = view.querySelector('[data-role="rights-no-bill"]');
      const { t: tr } = await import(`${ROOT}/lib/i18n.js`);
      t('billCheck: Posteingang ausgeblendet — der Satz ohne Hochladen und ohne Link', !!nb && nb.hidden === false && !nb.querySelector('a[href="#/inbox"]')
        && nb.textContent.trim() === tr('billCheck.rightsNoBillNoInbox'), nb?.textContent);
    } catch (e) { t('billCheck: Posteingang ausgeblendet', false, e.message); }
    finally { await patch({ inbox_hidden: false }); state.invalidateSettings(); await state.getSettings(); }
  }

  // v3.10.0 — Danke sagen: Der Vergleich mit der Rechnung findet eine Abweichung → die Zeile mit dem Link darunter
  try {
    const post = (path, body) => fetch(`${HOST}${path}`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }).then(r => r.json());
    const sm = (await (await fetch(`${HOST}/api/utility/strom/meters`)).json()).data[0];
    const bill = (await post('/api/utility/strom/bills', { meter_id: sm.id, period_from: '2025-01-01', period_to: '2025-12-31',
      invoice: { energy_kwh: 1, amount_eur: 1 } })).data;
    localStorage.removeItem('et-thanks-shown');
    const { view } = await renderView(`${ROOT}/views/bill-check.js`, [],
      { query: new URLSearchParams(`utility=strom&meter=${encodeURIComponent(sm.id)}&from=2025-01-01&to=2026-01-01`) });
    for (let i = 0; i < 40 && !view.querySelector(`[data-bill-check="${bill.id}"]`); i++) await new Promise(r => setTimeout(r, 100));
    view.querySelector(`[data-bill-check="${bill.id}"]`)?.click();
    for (let i = 0; i < 40 && !view.querySelector('[data-role="bills"] .thanks-note'); i++) await new Promise(r => setTimeout(r, 100));
    const cmp = view.querySelector('[data-role="bill-compare"]');
    const check = (await (await fetch(`${HOST}/api/utility/strom/bills/${encodeURIComponent(bill.id)}/check`)).json()).data;
    // Skeptiker N11 — mit Abstand am Ende des Ergebnisses, nicht direkt unter der Abweichung
    const note = cmp?.nextElementSibling;
    t('billCheck (v3.10.0): Abweichung gefunden → Danke-Hinweis mit Abstand nach dem Ergebnis', !!cmp?.querySelector('.badge--warning')
      && check.verdict === 'check' && !!note?.matches('.thanks-note.thanks-note--apart[data-thanks="bill_check"]')
      && !!note.querySelector('a[data-support-link]') && !cmp.querySelector('.thanks-note'), `${check.reasons.join(',')} · ${cmp?.textContent.trim().slice(0, 80)}`);
    await fetch(`${HOST}/api/utility/strom/bills/${encodeURIComponent(bill.id)}`, { method: 'DELETE' });
  } catch (e) { t('billCheck (v3.10.0): Danke-Hinweis', false, e.message); }

  // v3.4.0 (N1021) — über „Kosten → Rechnung prüfen“ (ohne Parameter): Die
  // Seite rechnet sofort mit der letzten abgeschlossenen Abrechnungsperiode.
  // Bis v3.3 blieb das Ergebnis leer, bis jemand „Nachrechnen“ drückte.
  try {
    const { view } = await renderView(`${ROOT}/views/bill-check.js`, [], { query: new URLSearchParams('') });
    for (let i = 0; i < 40 && !view.querySelector('#bc-result table'); i++) await new Promise(r => setTimeout(r, 100));
    // v3.13.0 — die Erwartung aus dem Stand der Daten, nicht „Vorjahr“: Die festen Beispieldaten enden im Mai 2026;
    // ab 2028 hat das Vorjahr keine Ablesung mehr, und die jüngste abgeschlossene Periode ist eine frühere
    // (Gas, erster Zähler, Stichtag 01.01. wie in den Beispieldaten: ein Kalenderjahr bis einschließlich 31.12.)
    const now = new Date();
    const todayIso = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    const gasMeter = (await (await fetch(`${HOST}/api/utility/gas/meters`)).json()).data[0];
    const done = (await (await fetch(`${HOST}/api/utility/gas/meters/${encodeURIComponent(gasMeter.id)}/billing-periods`)).json()).data.periods
      .filter(p => p.complete && !p.running && p.days > 0 && p.until < todayIso);
    const want = done[done.length - 1];
    const y = Number(String(want?.from || '').slice(0, 4));
    t('billCheck ohne Parameter: Tabelle ohne Klick', !!view.querySelector('#bc-result table'));
    t('billCheck ohne Parameter: letzte abgeschlossene Periode, bis einschließlich',
      !!want && y <= now.getFullYear() - 1 && want.from === `${y}-01-01` && want.until === `${y}-12-31`
      && view.querySelector('#bc-from')?.value === want.from && view.querySelector('#bc-until')?.value === want.until,
      `${view.querySelector('#bc-from')?.value} – ${view.querySelector('#bc-until')?.value} · erwartet ${want?.from} – ${want?.until}`);
    // v3.12.0 — „Erfassen“ entsteht nach dem Ergebnis; unter der festen Uhr der CI dauert das länger
    for (let i = 0; i < 60 && !view.querySelector('[data-role="bills"] #bi-form'); i++) await new Promise(r => setTimeout(r, 100));
    const cap = view.querySelector('[data-role="bills"]');
    t('billCheck ohne Parameter: Erfassen eingeklappt unter dem Ergebnis', !!cap && !cap.querySelector('.fold--open') && !cap.querySelector('details') && !!cap.querySelector('#bi-form'));
  } catch (e) { t('billCheck ohne Parameter: render', false, e.message); }

  // ── 7a. Utility-View Wasser: Spalte Sonderzahlungen wie bei Gas ──
  // v3.5.0 (GitHub #34) — bis v3.4 hieß die Prüfung „keine Spalte
  // Sonderzahlungen“ und hielt den Fehler fest: Wasser kannte keine.
  try {
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['wasser']);
    await new Promise(r => setTimeout(r, 500));
    t('utility(wasser): render ohne Exception', view.innerHTML.length > 50);
    t('utility(wasser): Spalte Sonderzahlungen wie bei Gas (#34)', !!view.querySelector('.contracts-table th.special-col')
      && view.querySelectorAll('.contracts-table td.special-cell').length >= 1);
  } catch (e) { t('utility(wasser): render', false, e.message); }

  // v3.9.0 (auswertung, Nachtrag) — Saldo-Karte Wasser: „gemessen bis … (128,4 m³)“, nicht „(0 kWh)“.
  // Der Demo-Wasservertrag hat keinen geschätzten Teil; der Vertragsstatus wird hier um einen ergänzt.
  {
    const realFetch = global.fetch;
    try {
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        if (!/\/api\/utility\/wasser\/meters\/[^/?]+\/contract-status/.test(String(input))) return res;
        const body = await res.json();
        // v3.10.0 (#49) — ohne `balance_measured` (ältere Server, kein gemessener Tag im Zeitraum): die Zeile wie bisher
        for (const c of body?.data?.contracts || []) if (c.is_current) Object.assign(c, { estimated_cost_to_date: 12.34, measured_until: '2026-03-15', actual_m3: 128.4, actual_kwh: 0, balance_measured: null });
        return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
      };
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['wasser']);
      await new Promise(r => setTimeout(r, 500));
      const sub = [...view.querySelectorAll('*')].map(e => e.childElementCount === 0 ? e.textContent : '').find(s => /gemessen bis/.test(s)) || view.textContent.match(/gemessen bis[^:]*:/)?.[0] || '';
      t('utility(wasser): Saldo-Karte „gemessen bis … (m³)“ mit der Einheit aus der SSOT', /gemessen bis 15\.03\.2026 \(128,4\sm³\)/.test(sub) && !/kWh/.test(sub), sub.trim().slice(0, 140));
    } catch (e) { t('utility(wasser): gemessen bis … m³', false, e.message); }
    finally { global.fetch = realFetch; }
  }

  // v3.9.0 (Skeptiker M6, M4) — Gas mit sicherer Schätzung und Band (erfundene Werte): die Karte auf den Euro mit
  // „≈“ und der Breite; die Prognose nennt denselben Saldo und Tag wie die Karte (bis dahin ab null bis zum Horizont)
  {
    const realFetch = global.fetch;
    try {
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        if (!/\/api\/utility\/gas\/meters\/[^/?]+\/contract-status/.test(String(input))) return res;
        const body = await res.json();
        for (const c of body?.data?.contracts || []) if (c.is_current) Object.assign(c, { projection_uncertain: null, projected_end_balance: -517.43, settle_on: '2026-12-31', settle_balance: null,
          projection_factor: 1.12,   // v3.10.0 (Skeptiker M4) — Kalibrierfaktor der Karte
          projection_band: { low: -562.43, high: -472.43, half: 45.0, level_pct: 80, estimated_days: 270, weather: 40.0, model: 20.6 } });
        return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
      };
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas']);
      await new Promise(r => setTimeout(r, 500));
      const val = view.querySelector('.balance-verdict__value')?.textContent.replace(/\s+/g, ' ').trim() || '';
      const band = view.querySelector('[data-role="balance-band"]')?.textContent.replace(/\s+/g, ' ') || '';
      t('M6: Saldo-Karte — „≈ 517 €“ statt Cent und die Breite je nach Wetter', /^≈ 517\s€$/.test(val) && /Je nach Wetter und Schätzung/.test(band)
        // zwei Guthaben: vom kleineren zum größeren Betrag (balanceRangeEnds, Paket heizgrenze)
        && /472\s€ zu viel bis \S+ 562\s€ zu viel/.test(band) && /270 Tage geschätzt/.test(band), `${val} | ${band.slice(0, 160)}`);
      const fcv = await renderView(`${ROOT}/views/forecast.js`);
      for (let i = 0; i < 80 && !fcv.view.querySelector('[data-role="fc-card-balance"]'); i++) await new Promise(r => setTimeout(r, 50));
      const fb = fcv.view.querySelector('[data-role="fc-card-balance"]')?.textContent.replace(/\s+/g, ' ') || '';
      t('M4: Prognose — Saldo zur Abrechnung wie die Karte (Datum, Betrag), Spalte nur Prognosemonate', /Saldo zur Abrechnung am 31\.12\.2026/.test(fb)
        // v3.10.0 — mit Breite wie die Karte: „≈ 517 €“ und der Satz der Breite
        && /≈ 517\s€/.test(fb) && /je nach Wetter und Schätzung/.test(fb) && /ohne den bisherigen Stand/.test(fb) && !/Ende des Horizonts/.test(fcv.view.querySelector('#fc-table')?.textContent || ''), fb.slice(0, 200));
      // v3.10.0 (Skeptiker M4) — der Unterschied zur Werkstatt in einem Satz, die Werkstatt heißt „wie die Saldo-Karte“
      const cal = fcv.view.querySelector('[data-role="fc-calibration-note"]')?.textContent || '';
      t('M4: Prognose im Detail erklärt den Kalibrierfaktor (rund 12 % mehr), die Werkstatt heißt „Wie die Saldo-Karte (kalibriert)“',
        /rund 12\s%\smehr/.test(cal) && /Werkstatt/.test(cal)
        // v3.15.0 (K3b) — das Modell wählt die Werkstatt in drei Stufen (Experte, Stufe 1), mit demselben Namen
        && JSON.parse(readFileSync(resolve(__dir, '..', 'public', 'locales', 'de.json'), 'utf8')).werkstatt.valueText.standard === 'Wie die Saldo-Karte (kalibriert)', cal);
    } catch (e) { t('M6/M4: Band und Saldo der Karte', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
  }

  // v3.10.0 (#49, Discussion #42) — Saldo-Karte: „Aktueller Saldo“ bis zur letzten Ablesung (gemessen), die
  // Schätzung bis heute als Zusatzzeile, Beginn beschriftet; die Kachel „Abschläge … bis …“ endet am selben Tag.
  // Dazu eine Abrechnung über zwei Verträge (Wirklichkeitsabgleich). Erfundene Werte; der Tag der Ablesung ist gestern,
  // damit die Kachel im laufenden Jahr steht (am 1. Januar gilt das Vorjahr, dann ohne Kachel-Prüfung).
  {
    const realFetch = global.fetch;
    const iso = (d) => d.toISOString().slice(0, 10);
    const today = new Date(); today.setUTCHours(12, 0, 0, 0);
    const until = iso(new Date(today.getTime() - 86400000));
    const year = until.slice(0, 4);
    try {
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        if (!/\/api\/utility\/gas\/meters\/[^/?]+\/contract-status/.test(String(input))) return res;
        const body = await res.json();
        for (const c of body?.data?.contracts || []) if (c.is_current) Object.assign(c, {
          projection_uncertain: null, projection_band: null, measured_until: until, reading_until: until, current_balance: -612.65, estimated_cost_to_date: 13.0,
          // v3.10.0 (Skeptiker M3) — Stand heute: Grundpreis, Abschläge und eine Nachzahlung seit der Ablesung
          base_to_date: 115.35, bonus_to_date: 0, advance_paid: 1000.0, special_payment_net: -20.0,
          balance_as_of: iso(today), balance_from: `${year}-01-01`, start: `${year}-01-01`, billing_period: null, special_payments_count: 0,
          balance_measured: { from: `${year}-01-01`, until, energy_cost: 279.0, base: 110.32, bonus: 0, cost: 389.32, advance: 919.35, special_net: 0, balance: -530.03 },
          projected_end_balance: -67.2, settle_balance: -174.2, settle_verdict: 'refund', settle_range: null, verdict: 'refund',
          settle_parts: [{ contract_id: 'c_other', provider: 'Gas Musterstadt', from: `${Number(year) - 1}-07-01`, until: `${year}-06-30`, balance: -107.0, is_current: false },
                         { contract_id: c.contract_id, provider: 'Gas Musterstadt', from: `${year}-07-01`, until: `${year}-12-31`, balance: -67.2, is_current: true }],
        });
        return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
      };
      const fmtMod = await import(`${ROOT}/lib/format.js`);
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas']);
      await new Promise(r => setTimeout(r, 500));
      const txt = (sel) => view.querySelector(sel)?.textContent.replace(/\s+/g, ' ').trim() || '';
      const d = fmtMod.fmt.date(until);
      // v3.10.0 (Skeptiker M3) — liegt die Ablesung zurück, heißt die Spalte „Saldo am ‹Ablesung›“
      t('#49/M3: „Saldo am ‹Ablesung›“ = gemessen bis zur letzten Ablesung (Guthaben 530,03 €), Spalten bis zum selben Tag',
        /530,03\s€/.test(txt('[data-role="balance-current"]')) && /389,32\s€/.test(txt('[data-role="balance-measured-cost"]'))
        && txt('[data-role="balance-current-label"]').startsWith(`Saldo am ${d}`)
        && view.textContent.includes(`Verbraucht bis ${d}`) && view.textContent.includes(`Abschläge bis ${d}`) && /919,35\s€/.test(view.querySelector('.balance-grid')?.textContent || ''),
        txt('.balance-grid').slice(0, 220));
      t('#49: Beginn beschriftet, Schätzung bis heute nur als Zusatzzeile', txt('[data-role="balance-span"]') === `Gemessen vom ${fmtMod.fmt.date(`${year}-01-01`)} bis zur letzten Ablesung am ${d}.`
        // M3 — die Zeile rechnet vor: 13,00 € Verbrauch + (115,35 − 110,32) € Grundpreis − (1.000 − 919,35) € Abschläge − 20 € Sonderzahlung
        && new RegExp(`^Bis heute geschätzt: 612,65\\s€ zu viel gezahlt\\. Seit der Ablesung am ${d.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')} kamen dazu: Verbrauch 13,00\\s€ \\(geschätzt\\) und Grundpreis 5,03\\s€, dagegen Abschläge 80,65\\s€\\. Dazu Sonderzahlungen von 20,00\\s€\\.$`)
          .test(txt('[data-role="balance-estimate-today"]'))
        && !/danach geschätzt/.test(view.textContent), `${txt('[data-role="balance-span"]')} | ${txt('[data-role="balance-estimate-today"]')}`);
      t('Wirklichkeitsabgleich: „Erwartet bei Abrechnung“ zählt den Vorvertrag derselben Abrechnung mit',
        /174,20\s€/.test(txt('.balance-verdict__value')) && /zählt auch den Vertrag vom .* mit: 107,00\s€ zu viel/.test(view.textContent),
        txt('.balance-verdict__value'));
      const label = txt('[data-role="kpi-advances-label"]');
      // v3.13.0 — die Kachel zeigt das laufende Jahr nur, wenn die festen Beispieldaten in ihm Monate haben (bis Ende
      // Dezember 2026); danach steht dort das Jahr der Daten, wie am 1. Januar ohne Kachel-Prüfung
      const dataYear = ((await (await realFetch(`${HOST}/api/utility/gas/consumption`)).json()).data?.monthly_total || []).map(m => m.ym).sort().pop()?.slice(0, 4);
      // Jahr der Kachel = Ortszeit des Geräts (in der Nacht zum 1. Januar ist es in UTC noch das alte Jahr)
      t('#49: Kachel nennt Beginn und denselben letzten Tag wie die Karte', until.slice(0, 4) !== String(new Date().getFullYear()) || dataYear !== year
        || label.includes(`Abschläge ${fmtMod.fmt.date(`${year}-01-01`)} bis ${d}`), `${label} (Daten bis ${dataYear})`);
    } catch (e) { t('#49: Saldo-Karte gemessen/geschätzt', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
  }

  // v3.12.0 (Skeptiker M6) — eine geschätzte Ablesung nach der letzten echten: Die Monate zählen sie mit, also reicht die
  // Kachel bis zu ihr (`reading_until`), gemessen ist nur bis `measured_until`. Erfundene Werte
  {
    const realFetch = global.fetch;
    const iso = (d) => d.toISOString().slice(0, 10);
    const today = new Date(); today.setUTCHours(12, 0, 0, 0);
    const until = iso(new Date(today.getTime() - 86400000));
    const real = `${until.slice(0, 4)}-01-02`;
    try {
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        if (!/\/api\/utility\/gas\/meters\/[^/?]+\/contract-status/.test(String(input))) return res;
        const body = await res.json();
        for (const c of body?.data?.contracts || []) if (c.is_current) Object.assign(c, { measured_until: real, reading_until: until, balance_from: real, start: real, billing_period: null });
        return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
      };
      const fmtMod = await import(`${ROOT}/lib/format.js`);
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas']);
      await new Promise(r => setTimeout(r, 500));
      const label = view.querySelector('[data-role="kpi-advances-label"]')?.textContent.replace(/\s+/g, ' ').trim() || '';
      // v3.13.0 — wie bei #49: nur, solange die festen Beispieldaten Monate im laufenden Jahr haben
      const dataYear = ((await (await realFetch(`${HOST}/api/utility/gas/consumption`)).json()).data?.monthly_total || []).map(m => m.ym).sort().pop()?.slice(0, 4);
      t('M6: Kachel bis zur letzten Ablesung, auch einer geschätzten', until.slice(0, 4) !== String(new Date().getFullYear()) || dataYear !== until.slice(0, 4)
        || label.includes(`bis ${fmtMod.fmt.date(until)}`), `${label} (Daten bis ${dataYear})`);
    } catch (e) { t('M6: Kachel bis zur letzten Ablesung', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
  }

  // v3.10.0 (Skeptiker M2, H3) — beginnt der Saldo der Karte (Tarifwechsel, Stichtag) innerhalb der Kachel, steht dort
  // kein zweiter „Saldo“, sondern ab wann die Karte zählt; ohne gemessenen Tag heißt die Spalte „Saldo heute (geschätzt)“.
  // Erfundene Werte: Karte ab gestern, letzte Ablesung vor ihrem Beginn (am 1. Januar ohne Kachel-Prüfung)
  {
    const realFetch = global.fetch;
    const iso = (d) => d.toISOString().slice(0, 10);
    const today = new Date(); today.setUTCHours(12, 0, 0, 0);
    const from = iso(new Date(today.getTime() - 86400000));
    const year = from.slice(0, 4);
    try {
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        if (!/\/api\/utility\/gas\/meters\/[^/?]+\/contract-status/.test(String(input))) return res;
        const body = await res.json();
        for (const c of body?.data?.contracts || []) if (c.is_current) Object.assign(c, { balance_measured: null, settle_balance: null,
          measured_until: from, reading_until: from, balance_from: from, start: from, balance_as_of: iso(today), cost_to_date: 12.0, current_balance: -88.0 });
        return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
      };
      const fmtMod = await import(`${ROOT}/lib/format.js`);
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas']);
      await new Promise(r => setTimeout(r, 500));
      const txt = (sel) => view.querySelector(sel)?.textContent.replace(/\s+/g, ' ').trim() || '';
      t('H3: ohne gemessenen Tag „Saldo heute (geschätzt)“ statt „Aktueller Saldo“', txt('[data-role="balance-current-label"]').startsWith('Saldo heute (geschätzt)')
        && !view.querySelector('[data-role="balance-span"]'), txt('[data-role="balance-current-label"]'));
      const label = txt('[data-role="kpi-advances-label"]');
      t('M2: Kachel über den Beginn der Karte hinweg — kein zweiter Saldo, sondern ab wann die Karte zählt',
        from <= `${year}-01-01` || !/ bis /.test(label)
          || (txt('[data-role="kpi-balance-card"]') === `Saldo: siehe Saldo-Karte, sie rechnet ab ${fmtMod.fmt.date(from)}.` && !view.querySelector('[data-role="kpi-balance"]')),
        `${label} | ${txt('[data-role="kpi-balance-card"]')}`);
    } catch (e) { t('M2/H3: Kachel und Karte', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
  }

  // v3.14.0 (Korrektur vor dem Release) — Zähler mit Verbrauch je Zeitraum: Monatszeilen gibt es nur für Monate mit Zeitraum.
  // Die Kachel „Abschläge … bis …“ nennt im laufenden Jahr Beginn und Abschläge der Saldo-Karte (auch für den Monat davor
  // und die Lücke), der Saldo steht dann nur auf der Karte. Erfundene Werte, relativ zu heute: Vertrag ab dem Ersten vor fünf
  // Monaten, 80 € Abschlag, Zeiträume vor vier, drei und einem Monat (der vorletzte fehlt). Ab Juni, nicht am Monatsersten.
  {
    const { api } = await import(`${ROOT}/api.js`);
    const now = new Date();
    const mo = now.getMonth() + 1;
    const ym = (k) => `${now.getFullYear()}-${String(mo - k).padStart(2, '0')}`;
    let pm = null; const made = { periods: [], contract: null };
    try {
      if (mo < 6 || now.getDate() < 2) {
        t('Zeitraum-Zähler: Kachel „Abschläge“ wie die Karte (erst ab Juni ab dem 2. des Monats geprüft)', true);
      } else {
        const before = await api.settings();
        if (!(before.active_utilities || []).includes('fernwaerme')) await api.updateSettings({ active_utilities: [...(before.active_utilities || []), 'fernwaerme'] });
        pm = await api.createMeter('fernwaerme', { name: 'Übergabe Zeitraum', capture: 'period', installed_on: '2020-01-01' });
        made.contract = await api.createContract('fernwaerme', { meter_id: pm.id, provider: 'Wärme Musterstadt', start: `${ym(5)}-01`,
          working_prices: [{ from: `${ym(5)}-01`, ct_per_kwh: 12 }], base_prices: [{ from: `${ym(5)}-01`, eur_per_month: 20 }],
          advance_payments: [{ from: `${ym(5)}-01`, amount_eur: 80 }] });
        for (const k of [4, 3, 1]) made.periods.push(await api.createPeriod('fernwaerme', { meter_id: pm.id, month: ym(k), value: 300 }));
        const st = (await (await fetch(`${HOST}/api/utility/fernwaerme/meters/${encodeURIComponent(pm.id)}/contract-status`)).json()).data;
        const card = (st?.contracts || []).find(c => c.is_current)?.balance_measured;
        const { view } = await renderView(`${ROOT}/views/utility.js`, ['fernwaerme'], { query: new URLSearchParams(`meter=${pm.id}`) });
        await new Promise(r => setTimeout(r, 500));
        const fmtMod = await import(`${ROOT}/lib/format.js`);
        const txt = (sel) => view.querySelector(sel)?.textContent.replace(/\s+/g, ' ').trim() || '';
        // Handrechnung: vier Monate Abschlag ab dem ersten Zeitraum (auch der fehlende) = 320 €, die Monatszeilen allein 240 €
        t('Zeitraum-Zähler: Kachel „Abschläge“ mit Beginn und Betrag der Karte (320 €, nicht 240 €)',
          !!card && Math.abs(Number(card.advance) - 320) < 0.005 && txt('[data-role="kpi-advances"]') === fmtMod.fmt.eur(320).replace(/\s+/g, ' ')
            && txt('[data-role="kpi-advances-label"]').startsWith(`Abschläge ${fmtMod.fmt.date(card.from)} bis ${fmtMod.fmt.date(card.until)}`),
          `${txt('[data-role="kpi-advances-label"]')} · ${txt('[data-role="kpi-advances"]')} · Karte ${JSON.stringify(card)}`);
        t('Zeitraum-Zähler: kein zweiter Saldo in der Kachel', !!view.querySelector('[data-role="kpi-balance-card"]') && !view.querySelector('[data-role="kpi-balance"]'),
          txt('[data-role="kpi-balance-card"]'));
      }
    } catch (e) { t('Zeitraum-Zähler: Kachel „Abschläge“', false, e.stack || e.message); }
    finally {
      for (const p of made.periods) await api.deletePeriod('fernwaerme', p.id).catch(() => {});
      if (made.contract) await api.deleteContract('fernwaerme', made.contract.id).catch(() => {});
      if (pm) await api.deleteMeter('fernwaerme', pm.id).catch(() => {});
    }
  }

  // v3.15.0 (E33, B-07) — dasselbe in einem früheren Jahr: Die Abschläge der Monate ohne Zeitraum kommen vom Server (`plan_advances`)
  // und zählen mit; statt des Saldos „Für n Monate fehlt der Verbrauch“. Feste Tage (2023 bis 2025), erfunden. Handrechnung: Vertrag
  // ab 01.01.2023, 80 € im Monat; Zeiträume Nov., Dez. 2023 und März, April, Juni 2025.
  // Kachel 2025: drei Monatszeilen 240 € und aus dem Plan Januar, Februar, Mai, Juli bis Dezember (9 × 80 €) = 960 € (bis v3.14: 240 €).
  // Nachtrag (E60): 2024 hat keinen einzigen Zeitraum, bekommt seinen Jahresknopf: 12 × 80 € = 960 €, „Für 12 Monate …“.
  {
    const api = (await import(`${ROOT}/api.js`)).api;
    let pm = null; const made = { periods: [], contract: null };
    try {
      const before = await api.settings();
      if (!(before.active_utilities || []).includes('fernwaerme')) await api.updateSettings({ active_utilities: [...(before.active_utilities || []), 'fernwaerme'] });
      pm = await api.createMeter('fernwaerme', { name: 'Übergabe Lücke', capture: 'period', installed_on: '2023-01-01' });
      made.contract = await api.createContract('fernwaerme', { meter_id: pm.id, provider: 'Wärme Musterstadt', start: '2023-01-01',
        working_prices: [{ from: '2023-01-01', ct_per_kwh: 12 }], advance_payments: [{ from: '2023-01-01', amount_eur: 80 }] });
      for (const m of ['2023-11', '2023-12', '2025-03', '2025-04', '2025-06']) made.periods.push(await api.createPeriod('fernwaerme', { meter_id: pm.id, month: m, value: 300 }));
      const cons = (await (await fetch(`${HOST}/api/utility/fernwaerme/meters/${encodeURIComponent(pm.id)}/consumption`)).json()).data;
      const planOf = (y) => (cons?.plan_advances || []).filter(p => p.ym.startsWith(y)).map(p => [p.ym.slice(5), p.advance_eur]);
      t('Zeitraum-Zähler: plan_advances an den Monatswerten (2024 ganz; 2025 Januar, Februar, Mai, Juli bis Dezember)',
        JSON.stringify(planOf('2024')) === JSON.stringify(['01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12'].map(m => [m, 80]))
        && JSON.stringify(planOf('2025')) === JSON.stringify(['01', '02', '05', '07', '08', '09', '10', '11', '12'].map(m => [m, 80])),
        JSON.stringify(cons?.plan_advances?.slice(0, 22)));
      const fmtMod = await import(`${ROOT}/lib/format.js`);
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['fernwaerme'], { query: new URLSearchParams(`meter=${pm.id}&year=2025`) });
      await new Promise(r => setTimeout(r, 500));
      const txt = (sel, v = view) => v.querySelector(sel)?.textContent.replace(/\s+/g, ' ').trim() || '';
      t('Zeitraum-Zähler 2025: Kachel „Abschläge 2025“ mit den Monaten ohne Zeitraum (960 €, nicht 240 €)',
        txt('[data-role="kpi-advances"]') === fmtMod.fmt.eur(960).replace(/\s+/g, ' ') && txt('[data-role="kpi-advances-label"]').startsWith('Abschläge 2025'),
        `${txt('[data-role="kpi-advances-label"]')} · ${txt('[data-role="kpi-advances"]')}`);
      t('Zeitraum-Zähler 2025: statt des Saldos „Für 9 Monate fehlt der Verbrauch“', txt('[data-role="kpi-balance-months-missing"]') === 'Saldo: Für 9 Monate fehlt der Verbrauch.'
        && !view.querySelector('[data-role="kpi-balance"]') && !view.querySelector('[data-role="kpi-balance-card"]'), txt('[data-role="kpi-balance-months-missing"]'));
      // Nachtrag (E60): 2024 ohne Zeitraum hat seinen Jahresknopf und erscheint in der Kachel; Verbrauch, Kosten, CO₂ „—“ statt 0
      t('Zeitraum-Zähler: Jahresknopf 2024 (ganz ohne Zeitraum)', [...view.querySelectorAll('.year-pills .pill')].some(b => b.textContent.trim() === '2024'),
        [...view.querySelectorAll('.year-pills .pill')].map(b => b.textContent.trim()).join(','));
      const { view: v24 } = await renderView(`${ROOT}/views/utility.js`, ['fernwaerme'], { query: new URLSearchParams(`meter=${pm.id}&year=2024`) });
      await new Promise(r => setTimeout(r, 500));
      t('Zeitraum-Zähler 2024: „Abschläge 2024“ 960 €, „Für 12 Monate fehlt der Verbrauch“, Verbrauch und Kosten „—“',
        v24.querySelector('.year-pills .pill.active')?.textContent.trim() === '2024'
        && txt('[data-role="kpi-advances"]', v24) === fmtMod.fmt.eur(960).replace(/\s+/g, ' ') && txt('[data-role="kpi-advances-label"]', v24).startsWith('Abschläge 2024')
        && txt('[data-role="kpi-balance-months-missing"]', v24) === 'Saldo: Für 12 Monate fehlt der Verbrauch.'
        && txt('[data-role="kpi-cost"]', v24) === '—' && v24.querySelectorAll('.kpi__value[data-plan-only]').length >= 2 && !/0 kWh/.test(txt('.kpi-grid', v24)),
        txt('.kpi-grid', v24));
    } catch (e) { t('Zeitraum-Zähler 2025: Kachel „Abschläge“', false, e.stack || e.message); }
    finally {
      for (const p of made.periods) await api.deletePeriod('fernwaerme', p.id).catch(() => {});
      if (made.contract) await api.deleteContract('fernwaerme', made.contract.id).catch(() => {});
      if (pm) await api.deleteMeter('fernwaerme', pm.id).catch(() => {});
    }
  }

  // v3.10.0 (Skeptiker H3) — Tarifwechsel ohne neue Ablesung: gemessen über beide Verträge (SettleSumTest: Saldo am 05.01.
  // −7,35 €), bis heute die Summe (−552,25 €), der Vorvertrag überwiegend geschätzt mit „≈“. Erfundene Werte
  {
    const realFetch = global.fetch;
    try {
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        if (!/\/api\/utility\/gas\/meters\/[^/?]+\/contract-status/.test(String(input))) return res;
        const body = await res.json();
        for (const c of body?.data?.contracts || []) if (c.is_current) Object.assign(c, { balance_measured: null, balance_as_of: '2026-10-20',
          projection_uncertain: null, projection_band: null, projected_end_balance: -400.0, settle_balance: -560.0, settle_verdict: 'refund', settle_range: null,
          settle_uncertain: null,
          settle_measured: { from: '2026-01-01', until: '2026-01-05', energy_cost: 4.0, base: 1.55, bonus: 0, cost: 5.55, advance: 12.9, special_net: 0, balance: -7.35 },
          settle_today: { balance: -552.25, cost: 447.75, energy_estimated: 328.4, base: 115.35, bonus: 0, advance: 1000.0, special_net: 0 },
          settle_parts: [{ contract_id: 'c_a', provider: 'Gas Musterstadt', from: '2026-01-01', until: '2026-03-31', balance: -174.0, is_current: false, uncertain: false, range: null, estimated_share: 0.956 },
                         { contract_id: c.contract_id, provider: 'Gas Musterstadt', from: '2026-04-01', until: '2026-12-31', balance: -386.0, is_current: true, uncertain: false, range: null, estimated_share: 1 }] });
        return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
      };
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas']);
      await new Promise(r => setTimeout(r, 500));
      const txt = (sel) => view.querySelector(sel)?.textContent.replace(/\s+/g, ' ').trim() || '';
      t('H3: Saldo am Tag der Ablesung über beide Verträge, bis heute die Summe, Vorvertrag mit „≈“',
        txt('[data-role="balance-current-label"]').startsWith('Saldo am 05.01.2026') && /7,35\s€/.test(txt('[data-role="balance-current"]'))
        && /^Bis heute geschätzt: 552,25\s€ zu viel gezahlt\. Seit der Ablesung am 05\.01\.2026 kamen dazu: Verbrauch 328,40\s€ \(geschätzt\) und Grundpreis 113,80\s€, dagegen Abschläge 987,10\s€\.$/.test(txt('[data-role="balance-estimate-today"]'))
        && /zählt auch den Vertrag vom 01\.01\.2026 bis 31\.03\.2026 mit: ≈ 174\s€ zu viel/.test(view.textContent)
        && txt('.balance-col__sub') === 'alle Verträge dieser Abrechnung', `${txt('[data-role="balance-current-label"]')} | ${txt('[data-role="balance-estimate-today"]')}`);
    } catch (e) { t('H3: Summe gemessen', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
  }

  // v3.9.0 (Skeptiker H1) — Abschlag alle 2 Monate: Saldo-Karte und Werkstatt nennen die Beträge je Rate.
  // Vertragsstatus und Werkstatt-Antwort werden hier um einen Plan mit Rhythmus ergänzt (erfundene Werte).
  {
    const realFetch = global.fetch;
    const reply = (body) => new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
    try {
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        const url = String(input);
        if (/\/api\/utility\/strom\/meters\/[^/?]+\/contract-status/.test(url)) {
          const body = await res.json();
          for (const c of body?.data?.contracts || []) if (c.is_current) Object.assign(c, { suggested_advance: null, suggestion_withheld: 'short', months_left: 2,
            advance_ongoing: 75, current_advance_amount: 165, current_advance_every_months: 2, projected_end_balance: 120, projection_uncertain: null, settle_on: '2026-12-31', settle_balance: null,
            // M7 — der Stichtag passt nicht zur letzten Rechnung (erfunden)
            billing_period: { from: '2026-01-01', until: '2026-12-31', open_from: '2026-01-01', source: 'anchor', bill_id: null, anchor: '01-01',
              suggested_anchor: '04-01', suggested_anchor_source: 'bill', last_bill_until: '2026-03-31' } });
          return reply(body);
        }
        return res;
      };
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['strom']);
      await new Promise(r => setTimeout(r, 500));
      const short = view.querySelector('[data-role="balance-short"]')?.textContent.replace(/\s+/g, ' ') || '';
      const hintM7 = view.querySelector('[data-role="card-anchor-hint"]')?.textContent || '';
      t('M7: Saldo-Karte — Stichtag-Hinweis wie unter „Abrechnungsjahr“', /letzte Rechnung endet am 31\.03\.2026/.test(hintM7) && /1\. April/.test(hintM7), hintM7.slice(0, 160));
      const ov = await renderView(`${ROOT}/views/contracts-overview.js`);
      for (let i = 0; i < 60 && !ov.view.querySelector('.contract-overview'); i++) await new Promise(r => setTimeout(r, 50));
      const ovHint = ov.view.querySelector('.contract-overview[data-utility="strom"] [data-role="overview-anchor-hint"]')?.textContent || '';
      t('M7: Kosten & Verträge — derselbe Hinweis am Stromvertrag', /1\. April/.test(ovHint), ovHint.slice(0, 160));
      t('H1: Saldo-Karte — „rund 75 € statt 165,00 € alle 2 Monate“ (bis v3.8 „im Monat“)', /rund 75\s€ statt 165,00\s€ alle 2 Monate angemessen/.test(short) && !/im Monat/.test(short), short.slice(0, 220));
      // v3.15.0 (K3b, E91) — „H1: Werkstatt — Abschlag je Rate“ und „H3: Werkstatt — Saldo als Spanne“ entfallen mit der Werkstatt je Zähler
    } catch (e) { t('H1: Abschlag im Rhythmus', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
  }

  // v3.10.0 (#38) — kurz vor der Abrechnung mit Guthaben: „nicht senken“ statt „nicht erhöhen“ (erfundene Werte)
  {
    const realFetch = global.fetch;
    const reply = (body) => new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
    try {
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        if (/\/api\/utility\/strom\/meters\/[^/?]+\/contract-status/.test(String(input))) {
          const body = await res.json();
          for (const c of body?.data?.contracts || []) if (c.is_current) Object.assign(c, { suggested_advance: null, suggestion_withheld: 'short', months_left: 2,
            advance_ongoing: 40, current_advance_amount: 50, current_advance_every_months: null, projected_end_balance: -120, projection_uncertain: null, settle_on: '2026-12-31' });
          return reply(body);
        }
        return res;
      };
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['strom']);
      await new Promise(r => setTimeout(r, 500));
      const short = view.querySelector('[data-role="balance-short"]')?.textContent.replace(/\s+/g, ' ') || '';
      t('#38: Saldo-Karte mit Guthaben kurz vor der Abrechnung — „nicht senken“, laufend 40 € statt 50 €',
        /Den Abschlag musst du jetzt nicht senken: Bis zur Abrechnung am .+ bleiben nur noch 2 Abschläge, das Guthaben zahlt die Abrechnung aus\./.test(short)
        && !/nicht erhöhen/.test(short) && /rund 40\s€ statt 50,00\s€ im Monat/.test(short), short.slice(0, 260));
    } catch (e) { t('#38: Guthaben kurz vor der Abrechnung', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
  }

  // ── 7b. Utility-View Strom: Rechnungsprüfung seit v3.1.0 (H5) auch hier ──
  try {
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['strom']);
    await new Promise(r => setTimeout(r, 500));
    t('utility(strom): Rechnungsprüfung verlinkt', !!view.querySelector('a[href^="#/bill-check?utility=strom"]'));
  } catch (e) { t('utility(strom): render', false, e.message); }

  // ── 7b. F1005 (v1.7.0) — PV-Einspeisung & PV-Erzeugung rendern leer-Smoke ──
  for (const pvKey of ['pv_einspeisung', 'pv_erzeugung']) {
    try {
      const { view } = await renderView(`${ROOT}/views/utility.js`, [pvKey]);
      await new Promise(r => setTimeout(r, 400));
      const html = view.innerHTML;
      t(`utility(${pvKey}): render ohne Exception`,
        html.length > 50 && !html.includes('Lade '));
    } catch (e) { t(`utility(${pvKey}): render`, false, e.message); }
  }

  // ── v3.3.0 (F1021) — Flexibilität ohne Viertelstunden: Hinweise statt Fehler ──
  try {
    const { view } = await renderView(`${ROOT}/views/flexibility.js`, [], { query: new URLSearchParams('year=2025') });
    await new Promise(r => setTimeout(r, 400));
    const html = view.innerHTML;
    t('flexibility: render ohne Exception', html.includes('section-head') && !html.includes('infobox--fehler'));
    // v3.6.0 — statt zweier Hinweise eine Einladung: was fehlt und was es bringt
    const missing = [...view.querySelectorAll('.flex-missing [data-missing]')].map(li => li.dataset.missing);
    t('flexibility: Einladung ohne Preise und ohne Viertelstunden', missing.includes('prices') && missing.includes('intervals') && missing.includes('devices'), missing.join());
    // v3.15.0 (Feinschliff fs3, A5-19) — ein Knopf je Aufgabe: Börsenpreise lädt der Knopf oben, die Einladung nennt nur, was fehlt
    t('flexibility: ein Knopf für die Börsenpreise (oben), nicht noch einmal in der Einladung', !view.querySelector('.flex-missing button, [data-act="flex-smard"]')
      && view.querySelectorAll('#flex-smard').length === 1);
    t('flexibility: ohne Daten keine Ampel, kein Hebel, keine Karte', !view.querySelector('#flex-ampel') && !view.querySelector('.flex-levers') && !view.querySelector('.ws-card'));
    t('flexibility: SMARD-Knopf mit Jahr', /2025/.test(view.querySelector('#flex-smard')?.textContent || ''));
    t('flexibility: keine rohen Schlüssel', !/flex\.[a-z]/.test(view.textContent));
  } catch (e) { t('flexibility: render', false, e.message); }

  // ── 8. Forecast-View: alle 5 Modelle wählbar (Bug-Fix v1.4.1) ──
  try {
    const { view } = await renderView(`${ROOT}/views/forecast.js`);
    await new Promise(r => setTimeout(r, 600));
    const html = view.innerHTML;
    t('forecast: render ohne Exception', html.length > 50 && !html.includes('Lade '));
    const opts = [...view.querySelectorAll('#model option')].map(o => o.value);
    t('forecast: alle 5 Regressionsmodelle wählbar',
      ['linear', 'polynomial', 'robust', 'segmented', 'sigmoid'].every(m => opts.includes(m)),
      opts.join(','));
    // v2.8.0 — Jahresband; v3.14.0 (Paket C5) — die Beispieldaten bringen ein Klimanormal mit: genannt mit seiner
    // Periode, kein Hinweis „ohne“ (der Fall ohne Normal folgt unten mit der Antwort, wie sie der Server dann gibt)
    const info = view.querySelector('#fc-info')?.textContent || '';
    t('forecast: Jahresband genannt', /der Jahre zwischen/.test(info), info.slice(0, 120));
    t('forecast: Klimanormal der Beispieldaten genannt', /Heizgradtage: Klimanormal 1996–2025 am Standort\./.test(info) && !/Ohne Klimanormal/.test(info), info.slice(0, 300));
    // Methode übersetzt statt des API-Rohwerts blend(reg=…, seasonal=…)
    const tableText = view.textContent || '';
    t('forecast: Methode lesbar', /Mischung: \d+\s%\sHeizkurve/.test(tableText) && !/blend\(reg=/.test(tableText));
    // v3.9.0 (L4) — „Anteil Heizkurve“ ist der wirksame Anteil (blend_effective), nicht das Gewicht nach Modellgüte
    const fu8 = view.querySelector('#util-select')?.value || 'gas', fm8 = view.querySelector('#meter-select')?.value;
    const fc8 = fm8 ? (await (await fetch(`${HOST}/api/utility/${fu8}/meters/${fm8}/forecast`)).json()).data : null;
    const { fmt: fmt8 } = await import(`${ROOT}/lib/format.js`);
    t('forecast: Anteil Heizkurve = wirksamer Anteil (L4)', !!fc8 && typeof fc8.blend_effective === 'number'
      && info.includes(`Anteil Heizkurve: ${fmt8.num(fc8.blend_effective * 100, 1)}`)
      && (fc8.blend_effective === fc8.blend_weight || !info.includes(`Anteil Heizkurve: ${fmt8.num(fc8.blend_weight * 100, 1)}`)),
      `${fc8?.blend_effective} / ${fc8?.blend_weight} | ${info.slice(0, 160)}`);
  } catch (e) { t('forecast: render', false, e.message); }

  // v3.14.0 (Paket C5) — ohne Klimanormal (bis v3.13 der Stand der Beispieldaten, sonst bis zum ersten Abgleich): die
  // Antwort so, wie sie der Server dann gibt (hdd_source temperature_history, climate_normal null, Warnung
  // no_climate_normal; Form aus dem Stand vor C5)
  {
    const realFetch = global.fetch;
    try {
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        if (!/\/api\/utility\/[^/]+\/meters\/[^/?]+\/forecast(\?|$)/.test(String(input))) return res;
        const body = await res.json();
        if (body?.data && body.data.hdd_source === 'climate_normal') {
          Object.assign(body.data, { hdd_source: 'temperature_history', climate_normal: null,
            warnings: [{ code: 'no_climate_normal', hdd_source: 'temperature_history' }, ...(body.data.warnings || [])] });
        }
        return new Response(JSON.stringify(body), { status: res.status, headers: { 'Content-Type': 'application/json' } });
      };
      const { view } = await renderView(`${ROOT}/views/forecast.js`);
      for (let i = 0; i < 80 && !/Ohne Klimanormal/.test(view.querySelector('#fc-info')?.textContent || ''); i++) await new Promise(r => setTimeout(r, 50));
      const info = view.querySelector('#fc-info')?.textContent || '';
      t('forecast: Hinweis ohne Klimanormal', /Ohne Klimanormal/.test(info) && /Heizgradtage: Mittel der eigenen Temperaturhistorie\./.test(info), info.slice(0, 300));
    } catch (e) { t('forecast: ohne Klimanormal', false, e.message); }
    finally { global.fetch = realFetch; }
  }

  // ── 8a. v3.13.0 (Paket sonne) — PV nach dem Wetter: Modellzeile, Methode, Hinweise (Felder der Antwort erfunden) ──
  {
    const realFetch = global.fetch;
    const reply = (body) => new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
    try {
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        if (!/\/api\/utility\/[^/]+\/meters\/[^/?]+\/forecast(\?|$)/.test(String(input))) return res;
        const body = await res.json();
        if (body?.data?.forecast?.length) {
          Object.assign(body.data, {
            pv_model: { basis: 'intervals', k: { 0: 6.5, 1: 5.8, 2: 5.2, 3: 4.9, 4: 4.6 }, k_all: 5.1, e_per_day: 0, groups_measured: [0, 1, 2, 3, 4],
              n: 7, days: 214, dropped: 0, band: false, blend: 0.5, normal_period: { from: '1996-01-01', to: '2025-12-31' } },
            annual: { value: 9000, low: null, high: null, sigma: 1.28, level_pct: null, withheld: 'pv_few_points' },
            warnings: [...(body.data.warnings || []), { code: 'pv_no_weather', reason: 'no_normal' }, { code: 'pv_no_weather', reason: 'not_validated' }],
          });
          body.data.forecast[0].method = 'pv_weather';
          if (body.data.forecast[1]) body.data.forecast[1].method = 'pv_weather_blend';
        }
        return reply(body);
      };
      const { view } = await renderView(`${ROOT}/views/forecast.js`);
      for (let i = 0; i < 80 && !/Sonne nach dem Wetter/.test(view.querySelector('#fc-info')?.textContent || ''); i++) await new Promise(r => setTimeout(r, 50));
      const info = view.querySelector('#fc-info')?.textContent || '';
      t('PV nach dem Wetter: Modellzeile mit Abständen, Tagen und Normal', /aus 7 Abständen zwischen Ablesungen \(214 Tage\)/.test(info) && /Klimanormals 1996–2025/.test(info), info.slice(0, 300));
      t('PV nach dem Wetter: Jahr ohne Band mit Grund', /ab acht Abständen zwischen Ablesungen/.test(info), info.slice(0, 300));
      t('PV nach dem Wetter: Hinweis, wenn das Normal die Einstrahlung nicht kennt', /kennt die Einstrahlung noch nicht/.test(info));
      t('PV nach dem Wetter: Hinweis, solange die Rechnung nicht freigegeben ist', /ihre Prüfung an einem Prüfhaushalt besteht/.test(info));
      t('PV nach dem Wetter: Mischung mit dem Saisonprofil genannt', /zählt das Saisonprofil der gemessenen Jahre zu 50\s%\smit/.test(info), info.slice(0, 400));
      t('PV nach dem Wetter: Methoden lesbar', /nach der Einstrahlung \(Klimanormal\)/.test(view.textContent || '')
        && /Einstrahlung \(Klimanormal\) gemischt mit dem Saisonprofil/.test(view.textContent || ''));
    } catch (e) { t('PV nach dem Wetter: render', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
    // Einspeise-Saldo nach der Einstrahlung: die Karte mit den Feldern der Projektion (Werte erfunden)
    try {
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        if (!/\/api\/utility\/pv_einspeisung\/meters\/[^/?]+\/contract-status/.test(String(input))) return res;
        const body = await res.json();
        for (const c of body?.data?.contracts || []) if (c.is_current) Object.assign(c, { projection_method: 'forecast', current_balance: 414.32,
          projected_end_balance: 415.33, cost_to_date: 414.32, energy_cost_to_date: 414.32, estimated_cost_to_date: 241.34, estimated_cost_remaining: 1.01,
          measured_until: '2026-05-29', reading_until: '2026-05-29', measured_balance: 172.98, advance_remaining: 0, suggested_advance: null,
          projection_band: { low: 400.48, high: 430.18, half: 14.85, level_pct: 80, estimated_days: 217, weather: 0, model: 14.85, few_measured: true },
          // v3.13.0 — ohne Auszahlungen: Der Server rechnet „Noch offen“ aus den echten Werten (Schaufenster mit
          // erfassten Auszahlungen); dieser Fall prüft die Projektion, die Auszahlungen prüfen eigene Fälle
          payouts: null,
          verdict: 'payout' });
        return reply(body);
      };
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['pv_einspeisung']);
      for (let i = 0; i < 60 && !view.querySelector('.balance-verdict__value'); i++) await new Promise(r => setTimeout(r, 50));
      const card = view.querySelector('.balance-verdict')?.closest('.card')?.textContent.replace(/\s+/g, ' ') || view.textContent.replace(/\s+/g, ' ');
      t('Einspeise-Saldo nach der Einstrahlung: Karte zeigt den erwarteten Betrag, ohne NaN und undefined',
        /415/.test(card) && !/NaN|undefined|null €/.test(card), card.slice(0, 300));
    } catch (e) { t('Einspeise-Saldo nach der Einstrahlung: render', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
  }

  // ── 8a1. v3.13.0 (Paket speicher-auto) — Speicher und Wallbox neu im Verlauf: Hinweise und Methoden (Felder der Antwort erfunden) ──
  {
    const realFetch = global.fetch;
    const reply = (body) => new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
    try {
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        if (!/\/api\/utility\/[^/]+\/meters\/[^/?]+\/forecast(\?|$)/.test(String(input))) return res;
        const body = await res.json();
        if (body?.data?.forecast?.length) {
          body.data.warnings = [...(body.data.warnings || []),
            { code: 'battery_history', reason: 'adjusted', since: '2023-07-01', months: 6, kind: 'feed_in' },
            { code: 'battery_history', reason: 'not_validated', since: '2023-07-01', months: 6, kind: 'import' },
            { code: 'ev_history', reason: 'no_solar_share', since: '2024-06-15', months: 4, meter_id: 'm_wb', name: 'Garage' },
            { code: 'ev_months', sessions: [5], assumed: [1, 2], per_kelvin_pct: 1, temp_ref: 20 }];
          body.data.forecast[0].method = 'ev_sessions';
          if (body.data.forecast[1]) body.data.forecast[1].method = 'ev_assumed';
        }
        return reply(body);
      };
      const { view } = await renderView(`${ROOT}/views/forecast.js`);
      for (let i = 0; i < 80 && !/Speicher/.test(view.querySelector('#fc-info')?.textContent || ''); i++) await new Promise(r => setTimeout(r, 50));
      const info = (view.querySelector('#fc-info')?.textContent || '').replace(/\s+/g, ' ');
      t('Speicher neu: bereinigt mit Datum', /Seit dem 01\.07\.2023 gibt es einen Speicher\. Die Monate davor sind um seine Ladung und Entladung bereinigt/.test(info), info.slice(0, 400));
      t('Speicher neu: nicht freigegeben mit Zäsur-Vorschlag', /eine Zäsur am 01\.07\.2023 an diesem Zähler/.test(info));
      t('Wallbox neu: ohne evcc unbekannter Sonnenanteil, mit Name', /Wallbox „Garage“\. Wie viel davon aus der Sonne kommt/.test(info));
      t('Wallbox-Monate: Ladevorgänge und Annahme mit Zahlen', /aus ihren Ladevorgängen \(evcc\): Mai\./.test(info) && /rechnet die Prognose Jan\.?, Feb\.? nach einer Annahme: Ein E-Auto braucht je Grad unter 20 °C rund 1 % mehr Strom/.test(info),
        info.slice(info.indexOf('Ohne gemessenen'), info.indexOf('Ohne gemessenen') + 400));
      t('Speicher und Wallbox: kein Katalogschlüssel sichtbar', !/batteryHistory|evHistory|evMonths/.test(info));
      const txt = view.textContent || '';
      t('Wallbox-Monate: Methoden lesbar', /Ladevorgänge \(evcc\)/.test(txt) && /Annahme E-Auto \(Temperatur\)/.test(txt));
    } catch (e) { t('Speicher und Wallbox neu: render', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
  }

  // ── 8a2. v3.13.0 (Paket waermepumpe) — Wärmepumpe nach dem Wetter: Hinweise und Heizkurve (Felder der Antwort erfunden) ──
  {
    const realFetch = global.fetch;
    const reply = (body) => new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
    const fake = (fields) => async (input, init) => {
      const res = await realFetch(input, init);
      if (!/\/api\/utility\/[^/]+\/meters\/[^/?]+\/forecast(\?|$)/.test(String(input))) return res;
      const body = await res.json();
      if (body?.data?.forecast?.length) Object.assign(body.data, fields(body.data));
      return reply(body);
    };
    try {
      // ausgeschaltet: der alte Weg sagt, warum (zwei Gründe), das Jahr ohne Band mit Grund
      global.fetch = fake((d) => ({ heat_pump_weather: { kind: 'heat_pump', on: false, reason: 'not_validated', band: false },
        annual: { value: 3100, low: null, high: null, sigma: 1.28, level_pct: null, withheld: 'heat_pump_band' },
        warnings: [...(d.warnings || []), { code: 'heat_pump_no_weather', reason: 'not_validated' }, { code: 'heat_pump_no_weather', reason: 'no_summer' }] }));
      const { view } = await renderView(`${ROOT}/views/forecast.js`);
      for (let i = 0; i < 80 && !/Wärmepumpe/.test(view.querySelector('#fc-info')?.textContent || ''); i++) await new Promise(r => setTimeout(r, 50));
      const info = view.querySelector('#fc-info')?.textContent || '';
      t('Wärmepumpe nach dem Wetter: Hinweis, solange die Rechnung nicht freigegeben ist', /Strom der Wärmepumpe folgt dem Saisonprofil/.test(info) && /Prüfhaushalt besteht/.test(info), info.slice(0, 300));
      t('Wärmepumpe nach dem Wetter: Hinweis bei fehlendem Sommermonat', /fehlt ein gemessener Sommermonat/.test(info));
      t('Wärmepumpe nach dem Wetter: Jahr ohne Band mit Grund', /Ein Band für die Wärmepumpe nach dem Wetter/.test(info));
      t('Wärmepumpe nach dem Wetter: kein Katalogschlüssel sichtbar', !/heatPumpNoWeather|annualNoBandHp/.test(info));
    } catch (e) { t('Wärmepumpe nach dem Wetter: render (aus)', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
    try {
      // eingeschaltet: wie eine Heizart (Heizkurve, Gradtage), auch für Strom
      // nur Antworten für Strom bekommen die Felder, dazu ein Jahreswert als Kennung, dass die Tabelle für Strom steht
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        if (!/\/api\/utility\/strom\/meters\/[^/?]+\/forecast(\?|$)/.test(String(input))) return res;
        const body = await res.json();
        if (body?.data?.forecast?.length) Object.assign(body.data, { heat_pump_weather: { kind: 'cascade_rest', on: true, reason: null, band: true },
          annual: { value: 4242, low: 3900, high: 4600, sigma: 1.28, level_pct: 80 } });
        return reply(body);
      };
      const { view } = await renderView(`${ROOT}/views/forecast.js`);
      for (let i = 0; i < 80 && !view.querySelector('#fc-info')?.textContent; i++) await new Promise(r => setTimeout(r, 50));
      const sel = view.querySelector('#util-select');
      const hasStrom = !!sel && [...sel.options].some(o => o.value === 'strom');
      if (hasStrom) {
        sel.value = 'strom';
        sel.dispatchEvent(new window.Event('change', { bubbles: true }));
        for (let i = 0; i < 80 && !/4\.242/.test(view.querySelector('#fc-info')?.textContent || ''); i++) await new Promise(r => setTimeout(r, 50));
      }
      const info = view.querySelector('#fc-info')?.textContent || '';
      const head = [...view.querySelectorAll('#fc-table thead th')].map(th => th.textContent).join('|');
      t('Wärmepumpe nach dem Wetter: Strom mit Spalte Gradtage in der Prognosetabelle', hasStrom && /4\.242/.test(info) && /HGT geschätzt/.test(head), head.slice(0, 200));
      t('Wärmepumpe nach dem Wetter: Jahresband je nach Winter (wie eine Heizart)', /4\.242.{0,120}?je nach Winter/.test(info), info.slice(0, 300));
    } catch (e) { t('Wärmepumpe nach dem Wetter: render (an)', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
    try {
      // Saldo-Karte: Hinweis aus dem Vertragsstatus (an Feldern, nie am Text)
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        if (!/\/api\/utility\/strom\/meters\/[^/?]+\/contract-status/.test(String(input))) return res;
        const body = await res.json();
        if (body?.data) body.data.heat_pump_weather = { kind: 'heating_power', on: false, reason: 'no_normal' };
        return reply(body);
      };
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['strom']);
      for (let i = 0; i < 60 && !view.querySelector('.balance-verdict__value'); i++) await new Promise(r => setTimeout(r, 50));
      const note = view.querySelector('[data-role="hp-weather-note"]');
      const hasCard = !!view.querySelector('.balance-verdict');
      t('Wärmepumpe nach dem Wetter: Hinweis an der Saldo-Karte', !hasCard || (!!note && /weil das Klimanormal fehlt/.test(note.textContent) && note.classList.contains('infobox')),
        note?.textContent?.slice(0, 200) || (hasCard ? 'kein Hinweis' : 'keine Karte'));
    } catch (e) { t('Wärmepumpe nach dem Wetter: Saldo-Karte', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
    try {
      // Werkstatt nach dem Wetterabgleich neu rechnen: ein Abgleich mit neuen Tageswerten löst eine neue Rechnung aus. v3.15.0 (K3b,
      // E91) — seit dem Abbau der Werkstatt je Zähler die drei Stufen (views/werkstatt.js); den Grund „ohne Wetter“ nennt die
      // Prognose im Detail (eigene Prüfung), die Werkstatt je Zähler gibt es nicht mehr
      let calls = 0;
      global.fetch = async (input, init) => {
        if (/\/api\/forecast\/scenario\/stages(\?|$)/.test(String(input))) calls++;
        return realFetch(input, init);
      };
      const { view, cleanup } = await renderView(`${ROOT}/views/forecast.js`);
      const idle = () => view.querySelector('#ws-stages [data-role="wk-stage"]')?.getAttribute('aria-busy') === 'false';
      for (let i = 0; i < 80 && !idle(); i++) await new Promise(r => setTimeout(r, 50));
      const before = calls;
      window.dispatchEvent(new CustomEvent('et:weather-synced', { detail: { imported: 3 } }));
      for (let i = 0; i < 60 && calls === before; i++) await new Promise(r => setTimeout(r, 50));
      t('Werkstatt nach dem Wetterabgleich neu gerechnet', before > 0 && calls > before, `${before} → ${calls}`);
      for (let i = 0; i < 80 && !idle(); i++) await new Promise(r => setTimeout(r, 50));
      cleanup?.();
      const after = calls;
      window.dispatchEvent(new CustomEvent('et:weather-synced', { detail: { imported: 3 } }));
      await new Promise(r => setTimeout(r, 300));
      t('Werkstatt: nach dem Verlassen keine Rechnung mehr auf den Abgleich', calls === after, `${after} → ${calls}`);
    } catch (e) { t('Werkstatt nach dem Wetterabgleich: render', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
  }

  // ── 8b. v3.6.0 (F1031) — Prognose-Werkstatt ──
  try {
    const { view } = await renderView(`${ROOT}/views/forecast.js`);
    await new Promise(r => setTimeout(r, 900));
    // v3.15.0 (K3, E83/E87) — Werkstatt in drei Stufen oben auf der Seite (views/werkstatt.js, echter Server)
    {
      const K = view.querySelector('#ws-stages');
      const busy = () => K.querySelector('[data-role="wk-stage"]')?.getAttribute('aria-busy') !== 'false' || K.querySelector('[data-role="wk-progress"]')?.hidden === false;
      const settle3 = async () => { await new Promise(r => setTimeout(r, 350)); for (let i = 0; i < 80 && busy(); i++) await new Promise(r => setTimeout(r, 100)); };
      await settle3();
      const euro = (s) => Number(String(s).replace(/[^\d−-]/g, '').replace('−', '-'));
      const stairs = () => [...K.querySelectorAll('.wk-stair b')].map(b => b.textContent);
      t('drei Stufen: Treppe mit Heute, Sofort sparen, Investieren', K.querySelectorAll('.wk-stair[data-stage]').length === 3 && stairs().every(x => /\d|–/.test(x)), stairs().join(' | '));
      const rows = [...K.querySelectorAll('.wk-rows .wk-amt')].map(x => euro(x.textContent));
      t('drei Stufen: Heute = Summe der Energien', rows.length >= 2 && rows.reduce((a, x) => a + x, 0) === euro(K.querySelector('.wk-lead b')?.textContent), `${rows.join('+')} / ${K.querySelector('.wk-lead b')?.textContent}`);
      t('drei Stufen: ohne „Für Experten: Stellschrauben je Zähler“, ohne Werkstatt je Zähler und Einstieg W2b (E91)', !K.querySelector('[data-act="permeter"]')
        && !view.querySelector('[data-role="ws-old"], #ws-form, #ws-decision, #ws-presets, #ws-card'));
      // v3.15.0 (wkf) — „Gerechnet wird mit diesen Zählern“: jede Zeile nennt einen Zähler; die Einspeisung (ohne eigenen Zähler in der
      // Antwort) sagt, dass alle Einspeisezähler zusammen zählen (vorher „PV-Einspeisung:“ ohne Namen)
      {
        const lis = [...(K.querySelector('.wk-deeper .wk-list')?.querySelectorAll('li') || [])].map(li => li.textContent.replace(/\s+/g, ' ').trim());
        t('Stufe 1 (Experte): jede Zeile der Zähler mit Namen, die Einspeisung als „alle Einspeisezähler zusammen“', lis.length >= 3 && lis.every(x => /:\s*\S/.test(x))
          && lis.filter(x => /^\S.*: alle Einspeisezähler zusammen$/.test(x)).length === 1, lis.join(' | '));
      }
      K.querySelector('[data-go="2"]').click();
      await settle3();
      const before = stairs()[1];
      const room = K.querySelector('[data-lever="room"]');
      t('drei Stufen: Hebel mit Betrag im Monat', K.querySelectorAll('[data-lever-card]').length >= 4 && !!room);
      const sum = () => euro(K.querySelector('.wk-sum b')?.textContent);
      // v3.15.0 (skw, L-SK8) — die Hebel ergeben den Schritt der Treppe („… € weniger“, W.monthDelta der Jahresbeträge); die
      // Stufen sind je für sich gerundet und liegen höchstens 1 € neben ihrem Unterschied. Bis zur Zeitreise prüfte der Test
      // den Unterschied der gerundeten Stufen und war an manchen Tagen 1 € daneben (29.02.2028: 56 gegen 475 − 418).
      const step = () => euro(K.querySelectorAll('.wk-stair')[1]?.querySelector('.wk-stair__sub .wk-good')?.textContent);
      t('drei Stufen: Summe = Schritt der Treppe, höchstens 1 € neben dem Unterschied Heute zu Sofort sparen',
        sum() === step() && Math.abs(sum() - (euro(stairs()[0]) - euro(stairs()[1]))) <= 1, `${sum()} / ${step()} / ${stairs().join(' | ')}`);
      room.value = '3'; room.dispatchEvent(new global.window.Event('input', { bubbles: true }));
      await settle3();
      t('drei Stufen: Regler bewegt die Treppe', stairs()[1] !== before, `${before} → ${stairs()[1]}`);
      K.querySelector('[data-seg="expert"][data-v="true"]').click();
      t('drei Stufen: Experte blendet nur ein, der Regler behält seinen Wert', K.dataset.expert === 'true' && K.querySelector('[data-lever="room"]')?.value === '3' && K.querySelector('[data-exact="room"]')?.value === '3');
      K.querySelector('[data-seg="expert"][data-v="false"]').click();
      K.querySelector('[data-go="3"]').click();
      await settle3();
      t('drei Stufen: Stufe 3 mit Rahmen, Vorschlägen oder Grund, Ergebnis', !!K.querySelector('[data-seg="mode"]') && !!K.querySelector('#wk-values') && /\S/.test(K.querySelector('[data-role="wk-answer"]')?.textContent || ''),
        (K.querySelector('[data-role="wk-props-box"]')?.textContent || '').replace(/\s+/g, ' ').slice(0, 160));
      // v3.15.0 (co2w, E90) — CO₂-Preis ab einem Jahr im Experten: Feld unter „Geld über die Jahre“, Weg zu den Einstellungen; ein
      // eigener Wert bringt die Zeilen „davon CO₂-Preis“ (nur mit Anschaffung), leer geht es zurück auf die Einstellungen (hier: aus)
      {
        K.querySelector('[data-seg="expert"][data-v="true"]').click();
        await settle3();
        const co2In = K.querySelector('[data-entered="co2_scenario_eur_t"]');
        t('CO₂: Feld im Experten, leer mit Satz und Weg zu den Einstellungen', !!co2In && co2In.value === ''
          && /Ohne Eintrag rechnet die App ab \d{4} mit dem zuletzt veröffentlichten Preis weiter/.test(co2In.closest('.wk-value')?.textContent || '')
          && !!K.querySelector('a[href="#/settings/calculation?field=co2_price_scenario_eur_t"]') && K.querySelector('[data-role="wk-co2"]')?.textContent === '');
        co2In.value = '150'; co2In.dispatchEvent(new global.window.Event('input', { bubbles: true }));
        // ein Wert unter „Geld über die Jahre“ startet die Suche nach SEARCH_DEBOUNCE_MS (450 ms), erst dann ist die Seite beschäftigt
        await new Promise(r => setTimeout(r, 700));
        await settle3();
        const invested = K.querySelector('[data-role="wk-dry-fig"]')?.hidden === false;
        const co2Text = (K.querySelector('[data-role="wk-co2"]')?.textContent || '').replace(/\s+/g, ' ');
        t('CO₂: eigener Wert markiert, Zeilen ohne und mit Investition (mit Anschaffung)', /eigener Wert/.test(K.querySelector('[data-value="co2_scenario_eur_t"]')?.textContent || '')
          && (!invested || (/Ohne Investition: davon CO₂-Preis ab 2028 \(150\s€\/t\): [+−-]?[\d.]+\s€ im Jahr/.test(co2Text) && /Mit Investition: davon CO₂-Preis/.test(co2Text))), co2Text);
        // Lead F7 A: der Satz oben sagt „zu Preisen von heute“ und nennt den Monat ab dem Szenariojahr
        const answer = (K.querySelector('[data-role="wk-answer"]')?.textContent || '').replace(/\s+/g, ' ');
        // (F8 A: mit Kredit „jeden Monat … als zu Preisen von heute“; bei gleichem Aufschlag auf beiden Seiten kein Zusatz)
        const sameBoth = /Ohne Investition: davon CO₂-Preis ab 2028 \(150\s€\/t\): ([+−-]?[\d.]+)\s€ im Jahr\s?Mit Investition: davon CO₂-Preis ab 2028 \(150\s€\/t\): \1\s€/.test(co2Text);
        t('CO₂: Satz oben zu Preisen von heute, dann ab 2028 mit dem CO₂-Preis (gleicher Aufschlag: wie ohne)', !invested
          || (sameBoth ? !/zu Preisen von heute|mit dem CO₂-Preis/.test(answer)
            : /zu Preisen von heute\. Ab 2028 mit dem CO₂-Preis \(150\s€\/t\): (jeden Monat \d[\d.]*\s€ (weniger|mehr) als zu Preisen von heute|\d[\d.]*\s€ (weniger|mehr)|gleich viel)\./.test(answer)), answer);
        // „je Variante“: eine gemerkte Variante trägt die Zeile „davon CO₂-Preis im Jahr (Szenario)“; danach wieder entfernt
        if (invested) {
          K.querySelector('[data-act="keep"]')?.click();
          await new Promise(r => setTimeout(r, 300));
          const kept = (K.querySelector('[data-role="wk-kept"]')?.textContent || '').replace(/\s+/g, ' ');
          t('CO₂: gemerkte Variante mit „davon CO₂-Preis im Jahr (Szenario)“', /davon CO₂-Preis im Jahr \(Szenario\)\s?[+−-]?[\d.]+\s€/.test(kept), kept.slice(0, 240));
          K.querySelector('[data-role="wk-kept"] [data-drop="0"]')?.click();
          await new Promise(r => setTimeout(r, 200));
        }
        // Satz oben mit Zusatz (F7/F8): „Selbst daran drehen“ → Wärmepumpe statt der Heizung mit Brennstoff (der Aufschlag fällt nur ohne
        // die Investition an); danach zurück auf „bleibt“
        const hp = K.querySelector('[data-seg="heat"][data-v="heat_pump"]');
        t('CO₂: Wahl Wärmepumpe angeboten (Haus mit Brennstoff)', !!hp);
        if (hp) {
          hp.click();
          await new Promise(r => setTimeout(r, 700));
          await settle3();
          const hpAnswer = (K.querySelector('[data-role="wk-answer"]')?.textContent || '').replace(/\s+/g, ' ');
          t('CO₂: Wärmepumpe statt Brennstoff, Satz oben mit Preis je Tonne und Monat ab 2028',
            /zu Preisen von heute\. Ab 2028 mit dem CO₂-Preis \(150\s€\/t\): (jeden Monat )?\d[\d.]*\s€ (weniger|mehr)/.test(hpAnswer), hpAnswer);
          // v3.15.0 (Lead, L-K3g) — ein Wert unter „Preise und Werte“ behält die eigene Wahl (vorher zurück auf den Vorschlag: wer für die
          // gewählte Wärmepumpe den Netz-Arbeitspreis eintrug, verlor die Wärmepumpe); danach wieder 150
          const co2Own = K.querySelector('[data-entered="co2_scenario_eur_t"]');
          co2Own.value = '160'; co2Own.dispatchEvent(new global.window.Event('input', { bubbles: true }));
          await new Promise(r => setTimeout(r, 700));
          await settle3();
          const hpKept = K.querySelector('[data-seg="heat"][data-v="heat_pump"]')?.getAttribute('aria-pressed');
          t('Eigene Wahl bleibt, wenn ein Wert eingetragen wird (L-K3g)', hpKept === 'true', `aria-pressed ${hpKept}`);
          const co2Back = K.querySelector('[data-entered="co2_scenario_eur_t"]');
          co2Back.value = '150'; co2Back.dispatchEvent(new global.window.Event('input', { bubbles: true }));
          await new Promise(r => setTimeout(r, 700));
          await settle3();
          K.querySelector('[data-seg="heat"][data-v="stay"]')?.click();
          await new Promise(r => setTimeout(r, 700));
          await settle3();
        }
        const back = K.querySelector('[data-entered="co2_scenario_eur_t"]');
        back.value = ''; back.dispatchEvent(new global.window.Event('input', { bubbles: true }));
        await new Promise(r => setTimeout(r, 700));
        await settle3();
        t('CO₂: leer zurück, keine Zeilen, der Satz oben wie bisher', K.querySelector('[data-role="wk-co2"]')?.textContent === ''
          && !/zu Preisen von heute|mit dem CO₂-Preis/.test(K.querySelector('[data-role="wk-answer"]')?.textContent || ''));
        // v3.15.1 (#144) — Speicher, Kredit über 25 Jahre und Preisentwicklung: Der Rechenweg nennt Ersatz, Ersparnis je Energie und
        // Restschuld in Worten, der Satz oben die Restschuld auf den Euro gerundet
        {
          const enter = async (key, value) => {
            const i = K.querySelector(`[data-entered="${key}"]`);
            i.value = value; i.dispatchEvent(new global.window.Event('input', { bubbles: true }));
            await new Promise(r => setTimeout(r, 700)); await settle3();
          };
          const slide = async (key, value) => {
            const i = K.querySelector(`[data-num="${key}"]`);
            i.value = value; i.dispatchEvent(new global.window.Event('input', { bubbles: true }));
            await new Promise(r => setTimeout(r, 700)); await settle3();
          };
          K.querySelector('[data-seg="mode"][data-v="loan"]')?.click();
          await new Promise(r => setTimeout(r, 700)); await settle3();
          for (const [key, value] of [['loan_interest_pct', '4'], ['loan_years', '25'], ['power_pct_year', '2,5'], ['feed_in_ct', '7']]) await enter(key, value);
          await slide('c-pv', '8'); await slide('c-bat', '5');
          const text = (r) => (K.querySelector(`[data-role="${r}"]`)?.textContent || '').replace(/\s+/g, ' ');
          const way = text('wk-way3'), says = text('wk-answer');
          t('Rechenweg Stufe 3: Ersatz des Speichers mit Jahr und Betrag', /Dazu geht ab: Ersatz Speicher nach \d+ Jahren [\d.]+,\d\d €\./.test(way), way.slice(-700));
          t('Rechenweg Stufe 3: Ersparnis je Energie mit Preisentwicklung', /Im ersten Jahr besteht sie aus: (\S.*?)?Strompreis, Änderung im Jahr 2,50 %: −?[\d.]+,\d\d €/.test(way) && !/undefined|NaN|werkstatt\.|&[a-z]+;|_pct_year/.test(way), way.slice(-700));
          const cents = /Nach 20 Jahren sind noch ([\d.]+),(\d\d) € vom Kredit offen/.exec(way), euros = /Nach 20 Jahren sind noch ([\d.]+) € vom Kredit offen/.exec(says);
          t('Restschuld: im Rechenweg auf den Cent, im Satz oben gerundet', !!cents && !!euros
            && Math.round(Number(cents[1].replace(/\./g, '')) + Number(cents[2]) / 100) === Number(euros[1].replace(/\./g, '')), `${cents?.[0]} / ${euros?.[0]} / ${says}`);
          await slide('c-bat', '0'); await slide('c-pv', '0');
          for (const key of ['feed_in_ct', 'power_pct_year', 'loan_years', 'loan_interest_pct']) await enter(key, '');
          K.querySelector('[data-seg="mode"][data-v="own"]')?.click();
          await new Promise(r => setTimeout(r, 700)); await settle3();
          t('Restschuld: ohne Kredit kein Satz', !/vom Kredit offen/.test(text('wk-way3') + text('wk-answer')));
        }
        K.querySelector('[data-seg="expert"][data-v="false"]').click();
      }
      // v3.15.0 (wkf, E108) — „Alle Kombinationen“ als Aufklapper wie „Daten als Tabelle“: zu beim ersten Aufruf, rechts die Zahl; das
      // Sortieren und ein Neuzeichnen (Stufe 2 und zurück) lassen ihn offen. Dazu „Womit gerechnet ist“ mit Mehrzahl und die Annahmen
      // „1 Grad weniger“ je Energie mit ihrem Namen.
      {
        const fold = () => K.querySelector('section.fold[aria-labelledby="wk-combos-fold"]');
        const open = () => fold()?.querySelector('.fold__btn')?.getAttribute('aria-expanded') === 'true' && !fold()?.querySelector('.fold__body')?.hasAttribute('hidden');
        const count = (fold()?.querySelector('.fold__count')?.textContent || '').trim();
        const lead = fold()?.querySelector('[data-role="wk-combos"] .wk-sub')?.textContent || '';
        t('Alle Kombinationen: Aufklapper, zu beim ersten Aufruf, rechts die Zahl wie im Satz', !!fold() && !open() && /^\d+ Kombinationen?$/.test(count)
          && lead.startsWith(`${count} gerechnet`) && !K.querySelector('[data-role="wk-frontier-box"] h4'), `${count} · ${lead}`);
        fold()?.querySelector('.fold__btn')?.click();
        const isOpen = open();
        K.querySelector('[data-sort="saving"]')?.click();
        const sorted = () => K.querySelector('[data-sort="saving"]')?.closest('th')?.getAttribute('aria-sort');
        t('Alle Kombinationen: auf, nach dem Sortieren weiter auf, Spalte sortiert', isOpen && open() && sorted() === 'descending', `${isOpen} · ${open()} · ${sorted()}`);
        K.querySelector('[data-stage="2"]').click();
        await settle3();
        K.querySelector('[data-stage="3"]').click();
        await settle3();
        t('Alle Kombinationen: nach dem Neuzeichnen weiter auf und so sortiert', open() && sorted() === 'descending', `${open()} · ${sorted()}`);
        const how = (K.querySelector('[data-role="wk-how"]')?.textContent || '').replace(/\s+/g, ' ');
        t('Womit gerechnet ist: Monate in der Mehrzahl der Zahl („1 Monat ist“, „2 Monate sind“)', /\d+ Monate? (ist|sind) zwischen zwei Ablesungen geschätzt/.test(how)
          && !/(^|[^\d.])1 Monate\b/.test(how) && !/(^|[^\d.])([2-9]|\d\d+) Monat ist/.test(how), how.slice(0, 300));
        const names = [...K.querySelectorAll('#wk-values-body table th[scope="row"]')].map(th => th.textContent.trim()).filter(x => /1 Grad weniger spart/.test(x));
        t('Annahmen: „1 Grad weniger spart“ je Energie mit ihrem Namen', names.length >= 2 && new Set(names).size === names.length && names.every(x => /^\S.*: 1 Grad weniger spart/.test(x)), names.join(' | '));
        // E109 F2 A — „Annahmen der Rechnung“ als eigener Aufklapper, zu beim ersten Aufruf, rechts die Zahl der Zeilen
        const af = K.querySelector('section.fold[aria-labelledby="wk-assumptions"]');
        const aRows = af?.querySelectorAll('tbody tr').length ?? 0;
        t('Annahmen der Rechnung: Aufklapper, zu, rechts „n Annahmen“', !!af && af.querySelector('.fold__btn')?.getAttribute('aria-expanded') === 'false'
          && af.querySelector('.fold__body')?.hasAttribute('hidden') && (af.querySelector('.fold__count')?.textContent || '').trim() === `${aRows} Annahme${aRows === 1 ? '' : 'n'}` && aRows >= 5,
          `${af?.querySelector('.fold__count')?.textContent} · ${aRows}`);
        // E109 F1 A — ein fehlender Wert sagt es mit Plakette und Satz, nicht zusätzlich als Platzhalter im Feld
        const missingVals = [...K.querySelectorAll('#wk-values-body .wk-value.is-open')];
        const ph = [...K.querySelectorAll('[data-entered][placeholder]')].map(i => i.getAttribute('placeholder'));
        t('Fehlender Wert: Plakette und Satz, kein Platzhalter „fehlt“/„leer“', missingVals.length >= 1 && missingVals.every(v => v.querySelector('.wk-mark--open') && /Fehlt:/.test(v.textContent))
          && ph.every(p => /^[\d.,]+$/.test(p)), `${missingVals.length} offen · Platzhalter ${ph.join(', ')}`);
        // E109 F3 A — „Selbst daran drehen“: der Grund einer abgeschalteten Kachel steht direkt unter den Kacheln, die Kachel verweist darauf
        const tiles = [...K.querySelectorAll('[data-toggle]')];
        const off = tiles.filter(b => b.disabled);
        const whyOf = (b) => K.querySelector(`#${b.getAttribute('aria-describedby')}`);
        t('Selbst daran drehen: jede abgeschaltete Kachel mit Grund direkt unter den Kacheln', off.length >= 1 && off.every(b => whyOf(b)?.closest('[data-role="wk-tune-why"]')
          && whyOf(b).closest('[data-role="wk-tune-why"]').previousElementSibling === b.closest('.wk-tiles'))
          && (!off.some(b => b.dataset.toggle === 'surface') || whyOf(off.find(b => b.dataset.toggle === 'surface')).textContent === 'Größere Heizkörper gehen mit einer neuen Wärmepumpe.'),
          off.map(b => `${b.dataset.toggle}: ${whyOf(b)?.textContent}`).join(' | '));
      }
      // Eine langsame Suche (neues Budget, Raumtemperatur noch 3 Grad) darf nicht überschreiben, was der Regler danach (0 Grad)
      // schneller geholt hat: Stufe 2 der Treppe hängt an der Raumtemperatur
      const realFetch = global.fetch;
      let slowStages = 0;
      global.fetch = async (u, o) => {
        if (String(u).includes('/scenario/stages') && /"budget_eur":20000\b/.test(o?.body || '')) { slowStages++; await new Promise(x => setTimeout(x, 1800)); }
        return realFetch(u, o);
      };
      try {
        const budget = K.querySelector('[data-num="budget"]');
        budget.value = '20000'; budget.dispatchEvent(new global.window.Event('input', { bubbles: true }));
        await new Promise(r => setTimeout(r, 700));
        const before3 = stairs()[1];
        K.querySelector('[data-stage="2"]').click();
        const lever = K.querySelector('[data-lever="room"]');
        lever.value = '0'; lever.dispatchEvent(new global.window.Event('input', { bubbles: true }));
        await new Promise(r => setTimeout(r, 900));
        const afterFast = stairs().join(' | ');
        await new Promise(r => setTimeout(r, 1800));
        await settle3();
        t('drei Stufen: eine langsame ältere Suche überschreibt die neuere Antwort nicht', slowStages === 1 && stairs().length >= 3 && stairs()[1] !== before3
          && stairs().join(' | ') === afterFast && K.querySelector('[data-lever="room"]')?.value === '0',
          `langsam ${slowStages} · vorher ${before3} · schnell ${afterFast} → ${stairs().join(' | ')}`);
      } finally { global.fetch = realFetch; }
    }
    // v3.15.0 (W4) — § 14a in der Werkstatt (components/werkstatt-p14a.js) aus den Fixtures der echten Antwort; dazu der Satz
    // der Karte zur geschätzten Wärmepumpe mit PV (components/para14a-card.js)
    {
      const P = await import(`${ROOT}/components/werkstatt-p14a.js`);
      const fxp = (n) => JSON.parse(readFileSync(resolve(__dir, 'fixtures', 'scenario-stages', `${n}.json`), 'utf8')).response;
      const g = fxp('answer-p14a'), lv = fxp('answer-p14a-lever');
      const box = global.document.createElement('div');
      const tx = () => box.textContent.replace(/\s+/g, ' ');
      box.innerHTML = P.p14aExpertHtml(g, { p14a: {} }, { pv: true });
      t('§ 14a (W4): Experte mit Wahl des Moduls, Aufbau, Arbeitspreis und Geräten', !!box.querySelector('select[data-p14a="module"]') && !!box.querySelector('select[data-p14a="new_point"]')
        && /Neue Wallbox/.test(tx()) && /151,40/.test(tx()) && /9,520 ct\/kWh, von euch eingetragen/.test(tx())
        && /Neue Wallbox: Modul 1 = 80,00\s€ \+ 750 kWh × 9,520 ct\/kWh = 151,40\s€ im Jahr/.test(tx()) && !/= –|× –/.test(tx()), tx().slice(0, 400));
      box.innerHTML = P.p14aExpertHtml(lv, { p14a: {} }, { pv: true });
      t('§ 14a (W4): Hebel der Wallbox mit Herkunft des Arbeitspreises; ohne Heizung mit Brennstoff keine Wahl für eine neue Wärmepumpe', /Wallbox/.test(tx()) && /152,40/.test(tx())
        && /Modul-1-Betrag des Vertrags „Nordring Wärme 24“ am Zähler „Wärmepumpe“/.test(tx()) && !box.querySelector('select[data-p14a]'), tx().slice(0, 240));
      // Sichtprüfung 1180 px: die Herkunft der kWh stand ohne Umbruch am Wert („2.148 kWhaus den Viertelstunden“)
      const kwhCell = [...box.querySelectorAll('td.num')].find(td => /kWh/.test(td.textContent));
      t('§ 14a (W4): Herkunft der kWh in eigener Zeile unter dem Wert', !!kwhCell?.querySelector('br + small.wk-sub'), kwhCell?.innerHTML || '');
      box.innerHTML = P.p14aExpertHtml(g, { p14a: {} }, { pv: false });
      t('§ 14a (W4): ohne PV keine Wahl des Aufbaus', !!box.querySelector('select[data-p14a="module"]') && !box.querySelector('select[data-p14a="new_point"]'));
      box.innerHTML = P.p14aWayHtml(lv.steps.find(s => s.key === 'p14a').values);
      t('§ 14a (W4): Rechenweg mit denselben Sätzen wie der Bericht, mit der Herkunft des Arbeitspreises', /Modul 1 = 80,00\s€ \+ 750 kWh × 9,653 ct\/kWh = 152,40\s€ im Jahr/.test(tx())
        && /Modul-1-Betrag des Vertrags „Nordring Wärme 24“ am Zähler „Wärmepumpe“ zurückgerechnet/.test(tx()), tx());
      t('§ 14a (W4): ohne § 14a nichts', P.p14aExpertHtml({ p14a: null }, {}) === '' && P.p14aWayHtml({}) === '');
      const floor = P.p14aWayLines({ kind: 'lever', role: 'heat_pump', name: 'Wärmepumpe', module: 'module1', amount_eur: 151.4, flat_eur: 80, ap_kwh: 750, ap_ct: 9.52,
        flags: ['without_grid_base_price', 'module1_floor_possible'] }).join(' ');
      t('§ 14a (W4): Modul 1 an einem kleinen eigenen Zählpunkt mit dem Satz der Karte', /nicht unter 0/.test(floor), floor);
      const card = await import(`${ROOT}/components/para14a-card.js?w4=${Date.now()}`);
      const hint = card.fieldHint('kwh', { prefill: { kwh: { basis: 'estimate_grid', year: 2025, consumption_kwh: 2900, low: 1245, high: 2710 } }, input_source: { kwh: 'prefill' }, inputs: {} });
      t('§ 14a (W4): Karte nennt den geschätzten Netzbezug mit Spanne', /etwa 2\.900 kWh/.test(hint) && /1\.245 und 2\.710 kWh aus dem Netz/.test(hint), hint);
      const hint0 = card.fieldHint('kwh', { prefill: { kwh: { basis: 'estimate', year: 2025, low: 1770, high: 2900 } }, input_source: { kwh: 'prefill' }, inputs: {} });
      t('§ 14a (W4): Karte sagt, woher die Schätzung kommt (Mehrverbrauch im Winter, nicht Heizmodell)', /Mehrverbrauch im Winter/.test(hint0) && /1\.770 und 2\.900 kWh/.test(hint0), hint0);
      const hintS = card.fieldHint('solar_kwh', { prefill: { solar_kwh: { value: 190, year: 2025, basis: 'estimate' } }, input_source: { solar_kwh: 'prefill' }, inputs: {} });
      t('§ 14a (W4): Sonnenstrom der Schätzung nicht „aus den Viertelstunden“', /je Monat ohne Viertelstunden/.test(hintS), hintS);
      const wayE = global.document.createElement('div');
      wayE.innerHTML = card.wayHtml({ result: { status: 'ok', own_point: false, module1_source: 'formula', ap_ct: 9.52, module1_eur: 151.4, module1_total_eur: 151.4, module3_eur: 0,
        module2_saving_ct: 5.712, levy_applies: true, levy_ct: 1.897, levy_year: 2027, extra_cost_eur: 194, kwh: 2710, flags: [] },
        prefill: { kwh: { basis: 'estimate_grid', year: 2025, low: 1245, high: 2710, consumption_kwh: 2900 } } });
      t('§ 14a (W4): Rechenweg der Karte nennt den geschätzten Netzbezug mit Spanne und Regel', /geschätzt je Monat: zwischen 1\.245 und 2\.710 von etwa 2\.900 kWh/.test(wayE.textContent)
        && /Rn\. 117/.test(wayE.querySelector('.info-btn[data-info-text]')?.dataset.infoText || ''), wayE.textContent.replace(/\s+/g, ' ').slice(0, 240));
    }
    // v3.15.0 (K4) — „Wie sicher ist das?“ (views/werkstatt-sure.js) mit der Fixture der echten Antwort: Satz, Rechenweg,
    // Karte der Experten (Bilder auch, wenn sie im Einfach-Modus versteckt entstand), eine neue Eingabe verwirft, ein Fehler
    // lässt den Satz weg und meldet nichts
    {
      const { sureController, sureLineHtml, sureCardHtml } = await import(`${ROOT}/views/werkstatt-sure.js`);
      const fx = JSON.parse(readFileSync(resolve(__dir, 'fixtures', 'scenario-uncertainty', 'answer.json'), 'utf8')).response;
      const box = global.document.createElement('div');
      box.className = 'wk'; box.dataset.expert = 'false';
      box.innerHTML = `<p data-role="wk-answer">x</p>${sureLineHtml()}${sureCardHtml()}`;
      global.document.body.appendChild(box);
      const realFetch = global.fetch;
      let mode = 'ok', asked = 0;
      global.fetch = async (u, o) => {
        if (!String(u).includes('/scenario/stages/uncertainty')) return realFetch(u, o);
        asked++;
        await new Promise(r => setTimeout(r, 200));
        return mode === 'ok' ? new global.Response(JSON.stringify({ success: true, data: fx }), { status: 200, headers: { 'Content-Type': 'application/json' } })
          : new global.Response(JSON.stringify({ success: false, error: 'kaputt' }), { status: 500, headers: { 'Content-Type': 'application/json' } });
      };
      const line = () => (box.querySelector('[data-role="wk-sure"]')?.textContent || '').replace(/\s+/g, ' ').trim();
      const wait = async (ok) => { for (let i = 0; i < 60 && !ok(); i++) await new Promise(r => setTimeout(r, 50)); };
      try {
        global.document.querySelectorAll('#toast-stack .toast').forEach(el => el.remove());
        const S = sureController(box, { eur: (n) => `${n} €` });
        S.schedule({ invest: { pv_kwp: 5 } });
        await new Promise(r => setTimeout(r, 30));
        t('sicher: „wird gerechnet“ sichtbar', /Wie sicher ist das\? wird gerechnet/.test(line()), line());
        await wait(() => !!box.querySelector('.wk-sure__btn'));
        const pct = Math.round(100 * fx.variants[0].pays_off.share);
        t('sicher: Satz mit Anteil und Spanne aus der Antwort', new RegExp(`Trägt sich in ${pct} von 100 Fällen`).test(line()) && line().includes(`${Math.round(fx.variants[0].saving_eur.p10 / 10) * 10} €`), line());
        box.querySelector('[data-sure-way]').click();
        t('sicher: Antippen zeigt den Rechenweg mit Größen und „Nicht enthalten“', !box.querySelector('#wk-sure-way').hidden && box.querySelectorAll('#wk-sure-way tbody tr').length >= 3
          && /Nicht enthalten/.test(box.querySelector('#wk-sure-way').textContent));
        // v3.15.0 (co2w) — nur die Bilder dieser Karte: die Werkstatt oben zeichnet als Experte in Stufe 3 ihre eigene Karte
        const charts = () => (global.Chart.instances || []).filter(i => !i.destroyed && box.contains(i.canvas) && String(i.canvas?.dataset?.role || '').startsWith('wk-sure-')).length;
        t('sicher: Karte der Experten mit Tornado, Fächer, bezahlt nach, eine Gruppe offen, Bild schon gezeichnet', box.querySelectorAll('[data-role="wk-sure-box"] [data-sure]').length === 3
          && box.querySelectorAll('[data-role="wk-sure-box"] [data-sure].fold--open').length === 1 && charts() === 1);
        box.dataset.expert = 'true';
        box.querySelector('#wk-sure-fan button').click();
        t('sicher: Wechsel zum Experten, Fächer auf, Tornado zu, beide gezeichnet', box.querySelectorAll('[data-sure].fold--open').length === 1
          && box.querySelector('[data-sure="fan"]').classList.contains('fold--open') && charts() === 2 && box.querySelectorAll('[data-role="wk-sure-box"] .chart-table').length === 3);
        S.clear();
        t('sicher: eine neue Eingabe verwirft den Satz', line() === '' && box.querySelector('[data-role="wk-sure-box"]').textContent === '');
        mode = 'error';
        S.schedule({ invest: { pv_kwp: 6 } });
        await new Promise(r => setTimeout(r, 450));
        await wait(() => !/wird gerechnet/.test(line()));
        t('sicher: fehlgeschlagen: kein Satz, das Ergebnis bleibt, keine Meldung', line() === '' && box.querySelector('[data-role="wk-answer"]').textContent === 'x'
          && !global.document.querySelector('#toast-stack .toast') && asked === 2, `${line()} · ${asked}`);
        S.destroy();
      } finally { global.fetch = realFetch; box.remove(); }
    }
    // v3.15.0 (W5, E61) — Karte „Vorschlag der KI“ (views/werkstatt-ki.js): Satz der KI nur als Text, Auswahl in Worten, Beträge
    // laut Vorschlag; „Ansehen“ ändert nichts, „Übernehmen“ erst nach dem Server, „Verwerfen“ lehnt ab; das Beispiel des
    // Schaufensters ist gekennzeichnet und wirkt nur auf der Seite
    {
      const { kiController, kiSlotHtml } = await import(`${ROOT}/views/werkstatt-ki.js`);
      const W = await import(`${ROOT}/lib/werkstatt.js`);
      const sel = JSON.parse(readFileSync(resolve(__dir, 'fixtures', 'workshop-proposal', 'cases.json'), 'utf8')).cases[0].selection;
      const prop = { id: 'mp_aaaaaaaaaaaaaaaaaaaaaaaa', kind: 'workshop', summary: 'Werkstatt: …', key_name: 'KI Laptop', status: 'open',
        created_at: '2027-01-15T08:00:00+00:00', expires_at: '2027-01-16T08:00:00+00:00', untrusted: { reason: '<b>Fett</b> und <img src=x onerror=alert(1)>' },
        workshop: { selection: sel, as_of: '2027-01-15', figures: { today: 365, after: 346, net: 34898, rate: 358, paid: { state: 'never' }, paid_month: null, reason: null } } };
      const box = global.document.createElement('div');
      box.innerHTML = kiSlotHtml();
      global.document.body.appendChild(box);
      const realFetch = global.fetch;
      const calls = [];
      let list = [prop];
      const json = (data, status = 200) => new global.Response(JSON.stringify({ success: status < 400, data }), { status, headers: { 'Content-Type': 'application/json' } });
      global.fetch = async (u, o) => {
        const url = String(u), m = (o?.method || 'GET').toUpperCase();
        if (url.includes('/api/mcp/proposals') || url.includes('/api/mcp/status') || url.includes('/api/demo/status')) calls.push(`${m} ${url.replace(/^.*\/api/, '/api')}`);
        if (url.endsWith('/api/mcp/proposals') && m === 'GET') return json(list);
        if (url.endsWith('/api/mcp/status')) return json({ enabled: true, apply_in_app: true });
        if (url.endsWith('/api/demo/status')) return json({ household: { persona: 'showcase' } });
        if (url.endsWith(`/api/mcp/proposals/${prop.id}/apply`)) { list = []; return json({ proposal_id: prop.id, kind: 'workshop', status: 'applied', applied: [], skipped: [], failed: [], activity_ids: ['act_1'] }); }
        if (url.endsWith(`/api/mcp/proposals/${prop.id}`) && m === 'DELETE') { list = []; return json({ rejected: true }); }
        return realFetch(u, o);
      };
      const viewed = [], adopted = [];
      const wait = async (ok) => { for (let i = 0; i < 60 && !ok(); i++) await new Promise(r => setTimeout(r, 50)); };
      const card = (id) => box.querySelector(`[data-ki="${id}"]`);
      try {
        const K = kiController(box, { eur: (n) => `${n} €`, techText: (x) => x.key, paidValue: (p) => p.state,
          onView: async (s, label) => { viewed.push([s, label]); return true; }, onAdopt: (s) => adopted.push(s) });
        await K.load();
        const c = card(prop.id);
        t('KI-Karte: Vorschlag der KI mit Schlüssel und Frist', !!c && /Vorschlag der KI/.test(c.textContent) && /KI Laptop/.test(c.textContent), (c?.textContent || '').slice(0, 120));
        t('KI-Karte: Satz der KI nur als Text', !!c && !c.querySelector('.wk-ki__reason b, .wk-ki__reason img') && /<b>Fett<\/b>/.test(c.querySelector('.wk-ki__reason')?.textContent || ''));
        t('KI-Karte: Auswahl in Worten', /Räume kühler: 1 Grad kühler/.test(c?.textContent || '') && /heat_pump/.test(c?.textContent || '') && /Kredit, 10 Jahre/.test(c?.textContent || ''));
        t('KI-Karte: Beträge laut Vorschlag', /346 € statt heute 365 €/.test(c?.textContent || '') && /34898 €/.test(c?.textContent || ''));
        t('KI-Karte: Beispiel im Schaufenster, gekennzeichnet', !!card('example') && /Beispiel, ohne KI/.test(card('example').textContent));
        t('KI-Karte: ohne Klick nichts übernommen', adopted.length === 0 && !calls.some(x => /apply|DELETE/.test(x)));
        c.querySelector('[data-ki-view]').click();
        await wait(() => viewed.length === 1);
        t('KI-Karte: Ansehen rechnet als Variante, nichts an den Server', viewed.length === 1 && viewed[0][1] === 'Vorschlag der KI' && !calls.some(x => /apply|DELETE/.test(x)) && adopted.length === 0);
        await wait(() => !!card(prop.id)?.querySelector('[data-role="wk-ki-viewed"]'));
        t('KI-Karte: sagt, wo die Variante steht', !!card(prop.id)?.querySelector('[data-role="wk-ki-viewed"]'));
        card(prop.id).querySelector('[data-ki-adopt]').click();
        await wait(() => adopted.length === 1);
        t('KI-Karte: Übernehmen fragt den Server, dann die Eingaben', calls.includes(`POST /api/mcp/proposals/${prop.id}/apply`) && adopted.length === 1 && JSON.stringify(adopted[0]) === JSON.stringify(sel));
        await wait(() => !card(prop.id));
        t('KI-Karte: danach weg', !card(prop.id));
        // das Beispiel: Übernehmen nur auf der Seite, ohne Server
        const n = calls.length;
        card('example').querySelector('[data-ki-adopt]').click();
        await wait(() => adopted.length === 2);
        t('KI-Karte: Beispiel übernimmt ohne Server', adopted.length === 2 && JSON.stringify(adopted[1]) === JSON.stringify(W.EXAMPLE_PROPOSAL.selection)
          && !calls.slice(n).some(x => /POST|DELETE/.test(x)) && !card('example'));
        K.destroy();
      } catch (e) { t('KI-Karte', false, e.message); } finally {
        global.fetch = realFetch; box.remove();
        (await import(`${ROOT}/views/werkstatt-ki.js`)).forgetKiExample();
      }
    }
  } catch (e) { t('werkstatt: render', false, e.stack || e.message); }

  // v3.15.0 (K3b, E91) — die Werkstatt je Zähler und der Einstieg W2b sind entfallen. Es bleibt „Prognose im Detail“ mit der Karte
  // „Was wäre wenn“ samt CO₂-Preis-Szenario (E90 baut darauf), im Kopf der Seite der Weg zur Anleitung. Eigener Block: Scheitert
  // der Aufbau der Seite, nennt sich die Prüfung trotzdem
  {
    const E90 = 'Prognose im Detail: Was wäre wenn mit Versatz, Preisfaktor, Modell, Horizont und CO₂-Preis (E90)';
    try {
      const { view, cleanup } = await renderView(`${ROOT}/views/forecast.js`);
      for (let i = 0; i < 60 && !view.querySelector('.fold#fc-classic #fc-table table'); i++) await new Promise(r => setTimeout(r, 50));
      t('werkstatt: bisherige Prognose aufklappbar erreichbar', !!view.querySelector('.fold#fc-classic #fc-table table'));
      t(E90, ['#temp-offset', '#price-factor', '#model', '#months', '#co2-scenario', '#btn-go'].every(s => !!view.querySelector(`.fold#fc-classic ${s}`)));
      t('Prognose: Anleitung „Was wäre wenn?“ im Kopf der Seite', /was-waere-wenn/.test(decodeURIComponent(view.querySelector('.section-head [data-role="fc-guide"]')?.getAttribute('href') || '')),
        view.querySelector('[data-role="fc-guide"]')?.getAttribute('href'));
      cleanup?.();
    } catch (e) { t(E90, false, e.stack || e.message); }
  }

  // v3.15.0 (K3b, E91) — alte Lesezeichen `#/forecast?preset=…`: kalter und milder Winter stellen den Schalter Winter der drei
  // Stufen, auch über einen gemerkten Zustand; jedes andere Beispiel öffnet die Seite, wie sie ist. Die Adresse verliert den Zusatz.
  try {
    const WK = await import(`${ROOT}/views/werkstatt.js`);
    WK.forgetWerkstatt();
    const winterOf = (v) => v.querySelector('#ws-stages [data-seg="winter"][aria-pressed="true"]')?.dataset.v;
    const one = await renderView(`${ROOT}/views/forecast.js`, [], { query: new URLSearchParams('preset=cold_winter') });
    t('?preset=cold_winter: Winter „kalt“ in den drei Stufen, Adresse ohne Zusatz', winterOf(one.view) === 'cold' && global.location.hash === '#/forecast',
      `${winterOf(one.view)} · ${global.location.hash}`);
    one.cleanup?.();
    const two = await renderView(`${ROOT}/views/forecast.js`, [], { query: new URLSearchParams('preset=mild_winter') });
    t('?preset=mild_winter: Winter „mild“, auch über den gemerkten Zustand „kalt“', winterOf(two.view) === 'mild', winterOf(two.view));
    two.cleanup?.();
    WK.forgetWerkstatt();
    const three = await renderView(`${ROOT}/views/forecast.js`, [], { query: new URLSearchParams('preset=room_minus_1') });
    t('?preset=room_minus_1: die Seite, wie sie ist (Winter normal), Adresse ohne Zusatz', winterOf(three.view) === 'normal' && global.location.hash === '#/forecast',
      `${winterOf(three.view)} · ${global.location.hash}`);
    three.cleanup?.();
    WK.forgetWerkstatt();
  } catch (e) { t('?preset=: render', false, e.stack || e.message); }

  // v3.15.1 (#146) — „Wohnen“ beginnt mit der Einstellung „Ich wohne“, auch wenn sie sich ändert, solange die Seite ihren Zustand
  // gemerkt hat; ein Klick auf dem Gerät geht vor
  {
    const WK = await import(`${ROOT}/views/werkstatt.js`);
    const state = await import(`${ROOT}/state.js`);
    const setHome = async (v) => { await fetch(`${HOST}/api/settings`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ wohnverhaeltnis: v }) }); state.invalidateSettings(); };
    const before = (await (await fetch(`${HOST}/api/settings`)).json()).data.wohnverhaeltnis;
    // JSDOM gibt je Seite einen neuen Speicher, und die Module sehen nur den von Node: hier einer für alle Aufrufe dieses Blocks
    const had = Object.getOwnPropertyDescriptor(global, 'localStorage');
    const mem = new Map();
    const store = { getItem: (k) => mem.get(k) ?? null, setItem: (k, v) => mem.set(k, String(v)), removeItem: (k) => mem.delete(k), key: (i) => [...mem.keys()][i] ?? null, get length() { return mem.size; } };
    const useStore = (value) => Object.defineProperty(global, 'localStorage', { value, configurable: true, writable: true });
    const live = (v) => v.querySelector('#ws-stages [data-seg="tenant"][aria-pressed="true"]')?.dataset.v;
    const open = async () => { const r = await renderView(`${ROOT}/views/forecast.js`); return { ...r, live: live(r.view) }; };
    try {
      useStore(store);
      WK.forgetWerkstatt();
      const own = await open(); own.cleanup?.();
      await setHome('miete');
      const kept = await open();
      kept.view.querySelector('#ws-stages [data-stage="3"]')?.click();
      await new Promise(r => setTimeout(r, 300));
      const tiles = kept.view.querySelectorAll('#ws-stages [data-tech]').length, plug = !!kept.view.querySelector('#ws-stages [data-seg="plug"]');
      kept.cleanup?.();
      WK.forgetWerkstatt();
      const fresh = await open();
      fresh.view.querySelector('#ws-stages [data-seg="tenant"][data-v="false"]')?.click();
      fresh.cleanup?.();
      WK.forgetWerkstatt();
      const chosen = await open(); chosen.cleanup?.();
      // ein Browser, der nichts speichert: die Wahl hält für die Sitzung
      useStore({ getItem() { throw new Error('gesperrt'); }, setItem() { throw new Error('gesperrt'); } });
      WK.forgetWerkstatt();
      const locked = await open();
      locked.view.querySelector('#ws-stages [data-seg="tenant"][data-v="false"]')?.click();
      locked.cleanup?.();
      const again = await open(); again.cleanup?.();
      t('Wohnen: Eigentum beginnt mit „Eigenheim“', own.live === 'false', own.live);
      t('Wohnen: Einstellung inzwischen „zur Miete“, die Seite mit gemerktem Zustand folgt', kept.live === 'true', kept.live);
      t('Wohnen: zur Miete Stufe 3 mit Balkonkraftwerk, ohne PV, Speicher und Dach', plug && tiles === 0, `${plug} · ${tiles} Kacheln`);
      t('Wohnen: frische Seite zur Miete beginnt mit „Miete“', fresh.live === 'true', fresh.live);
      t('Wohnen: die eigene Wahl „Eigenheim“ auf dem Gerät geht vor', chosen.live === 'false' && store.getItem('et-wk-tenant') === '0', chosen.live);
      t('Wohnen: ohne Speicher im Browser hält die Wahl für die Sitzung', locked.live === 'true' && again.live === 'false', `${locked.live} → ${again.live}`);
    } catch (e) { t('Wohnen: render', false, e.stack || e.message); } finally {
      if (had) Object.defineProperty(global, 'localStorage', had); else delete global.localStorage;
      await setHome(before);
      WK.forgetWerkstatt();
    }
  }

  // v3.15.0 (K3b, E91) — gespeicherte Szenarien (Werkstatt je Zähler bis v3.15.0) bleiben lesbar: Der Jahresbericht hängt eines an
  // („Szenario anhängen“) mit Annahmen, Vergleich und Kurven. Bis dahin prüfte das die eigene Druckansicht #/forecast/print (?s=).
  try {
    const S = await import(`${ROOT}/lib/scenario.js`);
    const gasMeter = ((await (await fetch(`${HOST}/api/utility/gas/meters`)).json()).data || []).find(m => !m.is_group)?.id;
    global.window.localStorage.setItem('et-scenarios', JSON.stringify([{ name: 'Mein Winter', saved_at: '2026-01-01', state: { ...S.defaultState('gas', gasMeter), winter_pct: 10 } }]));
    const rp = global.document.createElement('div');
    global.document.body.append(rp);
    const RP = await import(`${ROOT}/views/report-print.js?t=${Date.now()}`);
    await RP.render(rp, [], { query: new URLSearchParams(`year=${new Date().getFullYear() - 1}&scenario=Mein%20Winter`) });
    for (let i = 0; i < 80 && !rp.querySelector('.scenario-print'); i++) await new Promise(r => setTimeout(r, 50));
    const stxt = rp.querySelector('.scenario-print')?.textContent || '';
    t('Jahresbericht: gespeichertes Szenario mit Annahmen, Vergleich, Kurven', !!gasMeter && /Annahmen/.test(stxt) && /kälter/.test(stxt)
      && rp.querySelectorAll('.scenario-print svg.scenario-print__svg').length === 2, stxt.replace(/\s+/g, ' ').slice(0, 300));
    global.window.localStorage.removeItem('et-scenarios');
    rp.remove();
  } catch (e) { t('Jahresbericht: gespeichertes Szenario', false, e.stack || e.message); }

  // v3.12.0 (F1040) — Druck eines Szenarios (seit v3.15.0 nur im Jahresbericht, „Szenario anhängen“): nur was wirkt, mit dem
  // Wort der Art. Die übrigen Prüfungen je Art galten der Werkstatt je Zähler und sind mit ihr entfallen (K3b, E91).
  try {
    const { assumptions } = await import(`${ROOT}/views/scenario-print.js`);
    const printed = (word, m) => assumptions({ utility: 'x', meter_id: 'm', measures: [{ id: 'a', label: '', cost_eur: null, active: true, ...m }] }, { model: 'standard', profile: { base_word: word } }).join(' | ');
    const leak = printed('usage', { kind: 'leak', heat_pct: 0, base_pct: 10 });
    t('werkstatt je Art: Druck beim Wasser ohne Heizung und Grundlast', /Verbrauch −10/.test(leak) && !/Heizung|Grundlast/.test(leak), leak);
    const roofPrint = printed('hot_cook', { kind: 'roof', heat_pct: 15, base_pct: 0 });
    t('werkstatt je Art: Druck nennt den Heizanteil', /Heizung −15/.test(roofPrint) && !/Warmwasser/.test(roofPrint), roofPrint);
  } catch (e) { t('werkstatt je Art: render', false, e.stack || e.message); }

  // ── 9. Analyse-View: Sigmoid im Korrelations-Chart (Fix v1.4.3 #1) ──
  try {
    const { view } = await renderView(`${ROOT}/views/analysis.js`, ['gas']);
    await new Promise(r => setTimeout(r, 600));
    const html = view.innerHTML;
    t('analyse(gas): render ohne Exception', html.length > 50 && !html.includes('Lade '));
    t('analyse(gas): Sigmoid in R²-Tabelle',
      /Sigmoid/i.test(html), 'kein Sigmoid-Eintrag in der Regressionsübersicht');
    t('analyse(gas): R² als Anpassung erklärt', /Wie gut sie das nächste Jahr vorhersagt, sagt R² nicht/.test(html));
  } catch (e) { t('analyse(gas): render', false, e.message); }

  // v2.8.0 — Heizöl: keine Heizkurve über nach Gradtagen verteilte Monate
  try {
    const { view } = await renderView(`${ROOT}/views/analysis.js`);
    await new Promise(r => setTimeout(r, 600));
    const sel = view.querySelector('#util-select');
    if (sel && [...sel.options].some(o => o.value === 'heizoel')) {
      sel.value = 'heizoel';
      sel.dispatchEvent(new global.window.Event('change'));
      await new Promise(r => setTimeout(r, 800));
      const html = view.innerHTML;
      t('analyse(heizoel): Hinweis statt Heizkurve', /Zirkelschluss/.test(html) && !view.querySelector('#ch-hdd'));
    } else {
      t('analyse(heizoel): Hinweis statt Heizkurve', false, 'Heizöl nicht aktiv in den Demo-Daten');
    }
  } catch (e) { t('analyse(heizoel): render', false, e.message); }

  // v2.8.0 — Temperaturen: Stand der Messwerte und Neu-laden-Option
  try {
    const { view } = await renderView(`${ROOT}/views/temperatures.js`);
    await new Promise(r => setTimeout(r, 400));
    const html = view.innerHTML;
    t('temperaturen: Stand der Messwerte', /Messwerte bis/.test(html));
    t('temperaturen: Archiv neu laden wählbar', !!view.querySelector('#sync-reload'));
  } catch (e) { t('temperaturen: render', false, e.message); }

  // ── 10. Contracts-View: Liefer-Arten ohne Verträge (Fix v1.4.3 #2) ──
  try {
    const { view } = await renderView(`${ROOT}/views/contracts.js`, ['heizoel']);
    await new Promise(r => setTimeout(r, 400));
    const html = view.innerHTML;
    t('contracts(heizoel): Hinweis statt Vertragsformular',
      /keine Verträge/i.test(html) && !view.querySelector('[data-action="new-contract"]'),
      'Heizöl sollte erklärenden Hinweis zeigen, kein "+ Neuer Vertrag"');
  } catch (e) { t('contracts(heizoel): render', false, e.message); }

  // ── 11. Contracts-View: kumulative Art behält Vertragsverwaltung ──
  try {
    const { view } = await renderView(`${ROOT}/views/contracts.js`, ['gas']);
    await new Promise(r => setTimeout(r, 400));
    t('contracts(gas): Vertragsverwaltung vorhanden',
      !!view.querySelector('[data-action="new-contract"]'),
      'Gas sollte "+ Neuer Vertrag" anbieten');
    // v2.12.0 (Review UI-20) — Pluralformen statt „1 Arbeitspreise"
    t('contracts(gas): Zusammenfassung in der richtigen Pluralform',
      !/(^|[^\d.,])1 (Arbeitspreise|Grundpreise|Abschläge|Boni|Sonderzahlungen)\b/.test(view.textContent));
    // v2.7.0 — Umrechnungshilfe „Preis je m³" im Gasvertrag
    view.querySelector('[data-action="new-contract"]')?.click();
    await new Promise(r => setTimeout(r, 400));
    const box = global.document.querySelector('#modal-root [data-perm3]');
    t('contracts(gas): Umrechnungshilfe je m³ im Formular', !!box);
    // v2.12.0 (Review UI-16) — die erste Preiszeile gilt ab Vertragsbeginn
    const startIn = global.document.querySelector('#modal-root input[name="start"]');
    const firstDate = global.document.querySelector('#modal-root [data-group="working_prices"] .entry-row [data-role="date"]');
    t('contracts(gas): erste Preiszeile ab Vertragsbeginn', !!startIn?.value && firstDate?.value === startIn.value,
      `${startIn?.value} / ${firstDate?.value}`);
    if (box) {
      box.querySelector('#perm3-date').value = '2024-06-01';
      box.querySelector('#perm3-price').value = '1,10';
      box.querySelector('#perm3-price').dispatchEvent(new global.window.Event('input'));
      const out = box.querySelector('[data-perm3-result]').textContent;
      t('contracts(gas): je m³ ergibt ct/kWh', /ct\/kWh/.test(out) && !box.querySelector('[data-action="perm3-apply"]').disabled, out);
      box.querySelector('[data-action="perm3-apply"]').click();
      const row = [...global.document.querySelectorAll('#modal-root [data-group="working_prices"] .entry-row')]
        .find(r => r.querySelector('[data-role="date"]').value === '2024-06-01');
      t('contracts(gas): Übernehmen füllt die Arbeitspreis-Zeile', !!row && row.querySelector('[data-role="amount"]').value !== '',
        row ? row.querySelector('[data-role="amount"]').value : 'keine Zeile');
    }
    // v2.9.0 (CALC-10, CALC-11) — Frist mit Einheit, Kündigungsweise,
    // Verlängerung standardmäßig an
    const modalEl = global.document.querySelector('#modal-root');
    const units = [...(modalEl?.querySelectorAll('[name="notice_unit"] option') || [])].map(o => o.value);
    const modes = [...(modalEl?.querySelectorAll('[name="notice_mode"] option') || [])].map(o => o.value);
    t('contracts(gas): Frist in Monaten, Wochen oder Tagen', units.join(',') === 'months,weeks,days', units.join(','));
    t('contracts(gas): Kündigungsweise wählbar', ['', 'term_end', 'month_end', 'any_day'].every(v => modes.includes(v)), modes.join(','));
    t('contracts(gas): Verlängerung ohne Kündigung vorbelegt', modalEl?.querySelector('[name="auto_renews"]')?.checked === true);
  } catch (e) { t('contracts(gas): render', false, e.message); }

  // ── 12. v2.11.0 — Verträge & Abschläge über alle Verbrauchsarten ──
  // v3.12.0 — die Fernwärme der Beispieldaten hat jetzt eine Kündigungsfrist (der Kündigungsbrief zeigt keine Lücke);
  // für „ohne eingetragene Frist“ nimmt der Test sie für diese Prüfung heraus und setzt sie danach zurück
  const fwPatch = (n) => fetch(`${HOST}/api/utility/fernwaerme/contracts/c_fw_001`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ notice_period_months: n }) }).then(r => r.text()).catch(() => {});
  try {
    await fwPatch(null);
    const { view } = await renderView(`${ROOT}/views/contracts-overview.js`);
    await new Promise(r => setTimeout(r, 300));
    t('contractsOverview: Überschrift', !!view.querySelector('h1')?.textContent.includes('Verträge'));
    const cards = view.querySelectorAll('.contract-overview');
    t('contractsOverview: eine Karte je Verbrauchsart mit Verträgen', cards.length >= 3, `${cards.length} Karten`);
    t('contractsOverview: laufender Gasvertrag mit Erwartung zur Abrechnung',
      !!view.querySelector('.contract-overview[data-utility="gas"] .contract-overview__expected'));
    t('contractsOverview: Verweis auf die Vertragsverwaltung', !!view.querySelector('a[href="#/utility/gas/contracts"]'));
    // v3.4.0 — unbefristet/weiterlaufend: kein Stichtag „heute“; v3.9.0 (L13) — ohne eingetragene
    // Frist (Beispieldaten Fernwärme) nicht „Jederzeit kündbar“, sondern „Kündigungsfrist nicht eingetragen“
    t('contractsOverview: unbefristeter Vertrag ohne Frist „Kündigungsfrist nicht eingetragen“',
      !!view.querySelector('.contract-overview[data-utility="fernwaerme"]')?.textContent.includes('Kündigungsfrist nicht eingetragen')
      && !view.querySelector('.contract-overview[data-utility="fernwaerme"]')?.textContent.includes('Jederzeit kündbar'));
    // v3.12.0 — welchen Satz der laufende Gasvertrag am Tag des Laufs trägt, sagt der Vertragsstatus des
    // Servers: vor dem Kündigungstag „Kündigen bis“, danach „verstrichen“, verlängert „laut Vertrag“. Die
    // Beispieldaten sind fest; bis v3.11 erwartete der Test immer „Kündigen bis“ und war ab Dezember rot.
    const gasText = view.querySelector('.contract-overview[data-utility="gas"]')?.textContent || '';
    const gasCurrent = [];
    for (const m of (await (await fetch(`${HOST}/api/utility/gas/meters`)).json())?.data || []) {
      const st = (await (await fetch(`${HOST}/api/utility/gas/meters/${encodeURIComponent(m.id)}/contract-status`)).json())?.data;
      for (const c of st?.contracts || []) if (c.is_current) gasCurrent.push(c);
    }
    const gasDated = gasCurrent.find(c => !c.renewed && !c.cancel_missed && c.cancel_by && c.remind_basis === 'cancel_by');
    const gasMissed = gasCurrent.find(c => c.cancel_missed);
    const gasRenewed = gasCurrent.find(c => c.renewed);
    t('contractsOverview: befristeter Vertrag mit datiertem Stichtag (sonst verstrichen oder verlängert)',
      gasCurrent.length > 0 && (gasDated ? gasText.includes('Kündigen bis')
        : gasMissed ? gasText.includes('verstrichen') : gasRenewed ? gasText.includes('laut Vertrag') : false),
      `${gasDated ? 'datiert' : gasMissed ? 'verstrichen' : gasRenewed ? 'verlängert' : 'ohne Fall'}: ${gasText.slice(0, 160)}`);
    // v3.13.0 (Paket gegenproben) — v3.4.0: unbefristet und jederzeit kündbar (Frist 0 Tage, zu jedem Tag) heißt
    // „Jederzeit kündbar“, kein datierter Stichtag (bis v3.3 „Kündigen bis heute“, jeden Tag ein anderes Datum). Die
    // Prüfung oben sieht nur den Fall ohne Frist (v3.9.0 L13); den Satz „Jederzeit kündbar“ prüfte nichts mehr.
    {
      const fwNotice = (body) => fetch(`${HOST}/api/utility/fernwaerme/contracts/c_fw_001`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body) }).then(r => r.ok).catch(() => false);
      const patched = await fwNotice({ notice_period_days: 0, notice_mode: 'any_day' });
      try {
        const ov2 = (await renderView(`${ROOT}/views/contracts-overview.js`)).view;
        await new Promise(r => setTimeout(r, 300));
        const fwText = ov2.querySelector('.contract-overview[data-utility="fernwaerme"]')?.textContent.replace(/\s+/g, ' ') || '';
        t('contractsOverview: unbefristeter Vertrag, jederzeit kündbar (Frist 0 Tage) — „Jederzeit kündbar“, kein „Kündigen bis“',
          patched && fwText.includes('Jederzeit kündbar') && !fwText.includes('Kündigen bis'), fwText.slice(0, 200));
      } finally { await fwNotice({ notice_period_days: null, notice_mode: null }); }
    }
  } catch (e) { t('contractsOverview: render', false, e.message); }
  finally { await fwPatch(3); }

  // ── 13. v2.11.0 — Jahresbericht als eigene Seite ──
  try {
    const { view } = await renderView(`${ROOT}/views/report.js`);
    const open = view.querySelector('#report-open');
    t('report: im Browser öffnen (inline, neuer Tab)',
      (open?.getAttribute('href') || '').includes('inline=1') && open?.getAttribute('target') === '_blank');
    t('report: Herunterladen ohne inline', !(view.querySelector('#report-download')?.getAttribute('href') || '').includes('inline'));
  } catch (e) { t('report: render', false, e.message); }

  // ── 13b. v3.1.0 (I18N-12) — Druckansicht des Jahresberichts, de und fr ──
  try {
    // v3.13.0 — das Vorjahr, höchstens aber das jüngste Jahr mit Ablesungen in den festen Beispieldaten (`demo-data/`,
    // Ende Mai 2026); ab 2028 hätte das Vorjahr keine Daten mehr (zwei Verbrauchsarten ohne Schaubilder statt aller).
    // Gelesen aus den Dateien, nicht vom Server: Andere Prüfungen legen dort Stände von heute an
    const { readdirSync, existsSync } = await import('node:fs');
    const demoDir = new URL('../demo-data/', import.meta.url);
    const lastDataYear = Math.max(...readdirSync(demoDir).filter(d => existsSync(new URL(`${d}/readings.json`, demoDir)))
      .flatMap(d => JSON.parse(readFileSync(new URL(`${d}/readings.json`, demoDir), 'utf8')).map(r => Number(String(r?.date || '').slice(0, 4))))
      .filter(y => y > 1900));
    const year = Math.min(new Date().getFullYear() - 1, lastDataYear);
    const i18n = await import(`${ROOT}/lib/i18n.js`);
    const rawKey = /\b[a-z]+(\.[a-zA-Z0-9]+){2,}\b/;
    for (const lang of ['de', 'fr']) {
      await i18n.initI18n(lang);
      const { view } = await renderView(`${ROOT}/views/report-print.js`, [], { query: new URLSearchParams(`year=${year}`) });
      // v3.4.0 (F1025) — dasselbe Modell wie das PDF: das Wichtigste, Erfolge,
      // Aufgaben, je Verbrauchsart ein Abschnitt, Themen, Wörterbuch
      const utilities = view.querySelectorAll('.report-print__utility').length;
      const text = view.querySelector('.report-print')?.textContent || '';
      t(`report-print (${lang}): das Wichtigste, Erfolge, Aufgaben, Wörterbuch, je Verbrauchsart ein Abschnitt`,
        !!view.querySelector('.report-print__cover') && !!view.querySelector('.report-print__successes-section')
        && !!view.querySelector('.report-print__tasks-section') && !!view.querySelector('.report-print__glossary') && utilities >= 3,
        `${utilities} Verbrauchsarten`);
      const lights = [...view.querySelectorAll('.report-print__light')];
      t(`report-print (${lang}): vier Ampeln, jede mit Symbol und Wort`,
        lights.length === 4 && lights.every(l => !!l.querySelector('.report-print__light-word .ico use') && /\S/.test(l.querySelector('.report-print__light-word')?.textContent || '')));
      t(`report-print (${lang}): „Stand heute“ als Kasten`, view.querySelectorAll('.report-print__today').length >= 2);
      t(`report-print (${lang}): Schaubilder aus explainer.js (Energiefluss der PV, Zeitstrahl)`,
        !!view.querySelector('.explainer.ex-energy') && !!view.querySelector('.explainer.ex-timeline'));
      t(`report-print (${lang}): ohne Häkchen kein Anhang`, !view.querySelector('.report-print__appendix'));
      // v3.9.0 (Skeptiker N18) — je Vertrag ein Satz: der des Zeitstrahls, nicht dazu derselbe noch einmal
      const tls = [...view.querySelectorAll('.report-print__timeline')];
      t(`report-print (${lang}): „Vertrag auf einen Blick“ ohne doppelten Satz`, tls.length > 0
        && tls.every(d => !!d.querySelector('.ex-timeline') && d.querySelectorAll('.ex-timeline .explainer__text').length === 1 && !d.querySelector(':scope > p')),
        tls.map(d => d.querySelectorAll('p').length).join(','));
      if (lang === 'de') {
        // v3.6.0 (abrplus) — Kosten wie die Übersicht: Heizöl und Pellets aus ihren Lieferungen
        const money = view.querySelector('.report-print__money')?.textContent || '';
        t('report-print (de): Heizöl und Pellets im Abschnitt „Geld“, ihre Seiten mit Kosten aus den Lieferungen',
          /Heizöl/.test(money) && /pellets/i.test(money) && (text.match(/aus den Lieferungen/g) || []).length >= 2, money.slice(0, 160));
      }
      t(`report-print (${lang}): kein Rohschlüssel, kein „undefined"`, !rawKey.test(text) && !/undefined|NaN/.test(text),
        (text.match(rawKey) || text.match(/undefined|NaN/) || [''])[0]);
      if (lang === 'fr') {
        t('report-print (fr): Zahlen mit geschütztem Tausendertrenner', /\d[  ]\d{3}/.test(text));
        t('report-print (fr): französische Überschriften', /Rapport annuel/.test(text) && !/Jahresbericht/.test(text));
      }
    }
    {
      await i18n.initI18n('de');
      const { view } = await renderView(`${ROOT}/views/report-print.js`, [], { query: new URLSearchParams(`year=${year}&detail=1`) });
      const tables = view.querySelectorAll('.report-print__appendix table');
      t('report-print: mit Häkchen der Anhang „Zahlen im Detail“, je Verbrauchsart eine Tabelle mit Kopfzeile',
        tables.length >= 3 && [...tables].every(tb => tb.querySelector('thead th[scope="col"]')), `${tables.length} Tabellen`);
      t('report-print: Häkchen gesetzt', view.querySelector('#print-detail')?.checked === true);
    }
    {
      // v3.6.0 — „Drucken“ führt am iPad in den Druckdialog; daneben die PDF-Datei mit derselben Auswahl
      await i18n.initI18n('de');
      const { view } = await renderView(`${ROOT}/views/report-print.js`, [],
        { query: new URLSearchParams(`year=${year}&detail=1&billing=1&flex=1&utilities=gas,strom&scenario=Kalter%20Winter`) });
      const a = view.querySelector('#print-pdf');
      const href = a?.getAttribute('href') || '';
      t('report-print: Knopf „Jahresbericht herunterladen“ neben „Drucken“', !!a && a.hasAttribute('download') && /yearly\.pdf\?/.test(href), href);
      t('report-print: PDF mit derselben Auswahl (Jahr, Anhang, Abrechnungsjahre, Flexibilität, Teilbericht)',
        [`year=${year}`, 'detail=1', 'billing=1', 'flex=1', 'utilities=gas,strom', 'lang='].every(p => href.includes(p)), href);
      t('report-print: Szenario nicht im PDF (gibt es nur in der Druckansicht)', !/scenario/.test(href), href);
    }
    {
      // v3.10.0 — Danke sagen: Der Jahresbericht steht → einmal die Zeile mit dem Link, im selben Quartal nicht wieder
      await i18n.initI18n('de');
      localStorage.removeItem('et-thanks-shown');
      const one = await renderView(`${ROOT}/views/report-print.js`, [], { query: new URLSearchParams(`year=${year}`) });
      await new Promise(r => setTimeout(r, 250));
      // Skeptiker N11 — nicht schon beim Öffnen, erst wenn der Bericht fertig ist (gedruckt bzw. als PDF geholt)
      t('report-print (Skeptiker N11): beim Öffnen noch kein Danke-Hinweis', !one.view.querySelector('.thanks-note'));
      global.window.dispatchEvent(new global.window.Event('afterprint'));
      await new Promise(r => setTimeout(r, 250));
      const note = one.view.querySelector('.thanks-note[data-thanks="report"]');
      t('report-print (v3.10.0): nach dem Drucken Danke-Hinweis unter der Werkzeugleiste, nicht im Druck', !!note && note.classList.contains('no-print')
        && !!note.previousElementSibling?.matches('.view-header') && !note.closest('.report-print')
        && !!note.querySelector('a[href="https://buymeacoffee.com/bingerminger"][target="_blank"]'));
      const two = await renderView(`${ROOT}/views/report-print.js`, [], { query: new URLSearchParams(`year=${year}`) });
      await new Promise(r => setTimeout(r, 250));
      two.view.querySelector('#print-pdf')?.dispatchEvent(new global.window.Event('click'));
      global.window.dispatchEvent(new global.window.Event('afterprint'));
      await new Promise(r => setTimeout(r, 250));
      t('report-print (v3.10.0): im selben Quartal kein zweites Mal', !two.view.querySelector('.thanks-note'));
      // die PDF-Datei holen zählt ebenfalls als fertig
      localStorage.removeItem('et-thanks-shown');
      const three = await renderView(`${ROOT}/views/report-print.js`, [], { query: new URLSearchParams(`year=${year}`) });
      await new Promise(r => setTimeout(r, 250));
      const pdf = three.view.querySelector('#print-pdf');
      pdf?.addEventListener('click', (e) => e.preventDefault());   // kein Download im Test
      pdf?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true, cancelable: true }));
      await new Promise(r => setTimeout(r, 250));
      t('report-print (Skeptiker N11): nach „Jahresbericht herunterladen“ der Danke-Hinweis', !pdf || !!three.view.querySelector('.thanks-note[data-thanks="report"]'));
    }
    // v3.1.0 (I18N-18) — Hauptansichten in fr und en: kein Rohschlüssel, kein „undefined"
    for (const lang of ['fr', 'en']) {
      await i18n.initI18n(lang);
      const bad = [];
      for (const [mod, params] of [['dashboard', []], ['utility', ['gas']], ['contracts-overview', []], ['settings', []],
        ['help', []], ['bill-check', []], ['tariff', []]]) {
        const { view } = await renderView(`${ROOT}/views/${mod}.js`, params, { query: new URLSearchParams() });
        await new Promise(r => setTimeout(r, 300));
        const text = view.textContent || '';
        const hit = text.match(rawKey) || text.match(/\bundefined\b|\bNaN\b/);
        if (hit) bad.push(`${mod}: ${hit[0]}`);
      }
      t(`Hauptansichten (${lang}): kein Rohschlüssel, kein „undefined"`, bad.length === 0, bad.join(' · '));
    }
    await i18n.initI18n('de');
    const css = readFileSync(new URL('../public/css/print.css', import.meta.url), 'utf8');
    t('print.css: @media print blendet Seitenleiste und Knöpfe aus, A4',
      /@media print[\s\S]*\.sidebar[\s\S]*display:\s*none/.test(css) && /size:\s*A4/.test(css));
    const shell = readFileSync(new URL('../index.php', import.meta.url), 'utf8');
    t('print.css: in index.php eingebunden', shell.includes('public/css/print.css'));
    const { view } = await renderView(`${ROOT}/views/report.js`);
    t('report: Druckansicht ist der Hauptknopf', /#\/report\/print\?year=\d{4}/.test(view.querySelector('#report-print.btn--primary')?.getAttribute('href') || ''));
  } catch (e) { t('report-print: render', false, e.message); }

  // ── 14. v2.11.0 — Navigationsmodell: sieben Bereiche ──
  try {
    freshDom();
    const nm = await import(`${ROOT}/lib/nav-model.js`);
    const top = nm.sidebarModel([{ key: 'gas', label: 'Gas' }, { key: 'strom', label: 'Strom' }]).map(m => m.key);
    // v3.7.0 — dazu der Posteingang hinter den Zählerständen (Erfassen)
    // v3.12.0 (M2) — zwei Gruppen: Alltag und Einrichtung
    t('nav: Alltag und Einrichtung', top.join(',') === 'daily,setup', top.join(','));
    const model = nm.sidebarModel([{ key: 'gas', label: 'Gas' }, { key: 'strom', label: 'Strom' }]);
    t('nav: Alltag mit Zu tun, Zählerständen, Posteingang, Verbrauch, Kosten, Auswertungen', model[0].children.map(m => m.key).join(',') === 'dashboard,todo,readings-entry,inbox,documents,consumption,costs,analysis', model[0].children.map(m => m.key).join(','));
    t('nav: Einrichtung mit Haushalt, Verbindungen und Einstellungen', model[1].children.map(m => m.key).join(',') === 'household,connections,settings');
    t('nav: „Rechnung prüfen" nur mit Gas',
      nm.sectionPages('costs', { utilities: [{ key: 'gas' }] }).some(p => p.view === 'bill-check')
      && !nm.sectionPages('costs', { utilities: [{ key: 'strom' }] }).some(p => p.view === 'bill-check'));
    t('nav: Tab-Leiste: Übersicht, Zu tun, Erfassen, Verbrauch, Mehr', nm.tabbarModel('gas').map(x => x.key).join(',') === 'overview,todo,capture,consumption,more');
  } catch (e) { t('nav-model', false, e.message); }

  // v3.12.0 (M2) — Zu tun und Verbindungen
  try {
    const tv = await todoPage();
    t('Zu tun: Filter Alle, Fristen, Empfehlungen, Post; Kalender und Neuer Termin oben',
      ['alle', 'frist', 'rec', 'post'].every(k => !!tv.querySelector(`[data-art="${k}"]`)) && !!tv.querySelector('#rem-subscribe') && tv.querySelector('#rem-add')?.getAttribute('href') === '#/todo/dates?add=1');
    const total = Number(tv.querySelector('[data-art="alle"] [data-role="todo-count"]')?.textContent);
    t('Zu tun: Zahl unter „Alle“ ist die Zahl der Zeilen (ohne Sammelzeile doppelt)', total === tv.querySelectorAll('.dash-todo__list > li').length, `${total} / ${tv.querySelectorAll('.dash-todo__list > li').length}`);
    const off = await import(`${ROOT}/views/todo.js`);
    const data = await off.loadOffen();
    t('Zu tun: Keine Empfehlung steht doppelt unter „Alle“', !data.restRecs.some(r => data.todo.some(x => x.recId === r.id)));
    const recView = await todoPage('art=rec');
    for (let i = 0; i < 60 && !recView.querySelector('.rec-card, [data-role="todo-body"] .infobox'); i++) await new Promise(r => setTimeout(r, 50));
    t('Zu tun › Empfehlungen: volle Karten mit Stufen-Filter und Ausblenden', recView.querySelectorAll('.rec-sev .seg__btn').length === 4
      && (!recView.querySelector('.rec-card') || !!recView.querySelector('.rec-card [data-dismiss]')));
    const list = await connPage();
    const lev = await import(`${ROOT}/lib/levels.js`);
    t('Verbindungen: jede Zeile vom Experten aus', ['post', 'ha', 'wetter', 'evcc', 'kalender', 'ki', 'benachr', 'schluessel', 'tls'].every(id => !!list.querySelector(`#v-${id}`)), [...list.querySelectorAll('.zeile-wrap')].map(z => z.id).join());
    t('Verbindungen: Weg zum Wegweiser', !!list.querySelector('[data-role="connections-way"] a[href="#/help/setups"]'));
    const before = lev.currentLevel();
    lev.applyLevel('beginner');
    try {
      const small = await connPage();
      t('Verbindungen, Einsteiger: Auslesen und Kalender, Rest hinter „Weitere“', !!small.querySelector('#v-post') && !!small.querySelector('#v-kalender') && !small.querySelector('#v-ha, #v-ki, #v-schluessel') && !!small.querySelector('#weitere-zeigen'));
      small.querySelector('#weitere-zeigen')?.click();
      t('Verbindungen, Einsteiger: „Weitere“ zeigt alles, ohne die Stufe zu wechseln', !!small.querySelector('#v-ha') && !!small.querySelector('#v-ki') && !!small.querySelector('#v-schluessel') && !small.querySelector('#weitere-zeigen') && lev.currentLevel() === 'beginner');
    } finally { lev.applyLevel(before); }
  } catch (e) { t('Zu tun und Verbindungen: render', false, e.message); }

  // ── 15. v2.11.0 — Dashboard: Kopf und Überschriften (UI-21, UI-26) ──
  try {
    const { view } = await renderView(`${ROOT}/views/dashboard.js`);
    t('dashboard: Temperaturen nicht mehr als Kopf-Aktion', !view.querySelector('a[href="#/connections/weather"]'));
    t('dashboard: kein Link in einer Überschrift (UI-26)', !view.querySelector('h2 a, h2 .card__title-action'));
  } catch (e) { t('dashboard: Kopf', false, e.message); }

  // ── 16. v2.13.0 — Hilfe, Glossar und Erklärungen zum Antippen (E1) ──
  try {
    const { view } = await renderView(`${ROOT}/views/help.js`, [], { query: new URLSearchParams('term=hdd') });
    await new Promise(r => setTimeout(r, 300));
    const gl = await import(`${ROOT}/components/info.js`);
    const items = [...view.querySelectorAll('.glossary-list__item')];
    t('help: Glossar vollständig', items.length === gl.GLOSSARY.length, `${items.length}/${gl.GLOSSARY.length}`);
    t('help: jeder Begriff übersetzt', items.every(el => !/glossary\./.test(el.textContent)));
    t('help: Sprung aus dem ⓘ markiert den Begriff', !!view.querySelector('#g-hdd.glossary-list__item--focus'));
    const search = view.querySelector('[data-role="search"]');
    search.value = gl.glossaryTerm('hdd');
    search.dispatchEvent(new global.window.Event('input'));
    const shown = items.filter(el => !el.hidden).length;
    t('help: Suche filtert', shown >= 1 && shown < items.length, `${shown} Treffer`);
    // v3.14.0 — die Suche oben fragt kurz nach dem Tippen auch das Handbuch (rund 76 Seiten vom Server). Hier gleich
    // leeren: Sonst lädt es im Hintergrund nach, während die nächsten Fälle denselben Testserver brauchen
    search.value = '';
    search.dispatchEvent(new global.window.Event('input'));
    t('help: Leeren zeigt wieder alle Begriffe', items.every(el => !el.hidden));
    // v2.14.0 — jeder Link zeigt auf eine Seite aus lib/docs.js (DocsIntegrityTest prüft, dass es sie gibt)
    // v3.4.0 (N1019) — in der App (#/help/doc/…), nicht mehr auf GitHub
    const docs = await import(`${ROOT}/lib/docs.js`);
    const hrefs = [...view.querySelectorAll('.help-links a, [data-role="handbook"]')].map(a => a.getAttribute('href') || '');
    const inApp = (h) => h.startsWith('#/help/doc/') && docs.DOC_PATHS.includes('docs/' + decodeURIComponent(h.slice('#/help/doc/'.length).split('?')[0]));
    // v3.12.0 (doku-vorlagen) — zehn: dazu „KI-Assistent anbinden (MCP)“
    t('help: Handbuch und Doku-Links in der App', hrefs.length === 10 && hrefs.every(inApp)
      && hrefs.includes('#/help/doc/anleitungen/ki-assistent.md')
      && view.querySelector('[data-role="handbook"]')?.getAttribute('href') === '#/help/doc/README.md', hrefs.join(' '));
    t('help: Doku-Links ohne neuen Tab', !view.querySelector('a[href^="#/help/doc/"][target]'));
    // v3.4.0 — alle Anwendungsfälle A–G und die Stufen, je mit Sprung in den Abschnitt
    const cases = [...view.querySelectorAll('.help-cases__item')];
    const more = cases.map(el => el.querySelector('.help-cases__more a')?.getAttribute('href') || '');
    t('help: Anwendungsfälle in jeder Sprache', cases.length === docs.CASES.length && docs.CASES.length >= 8
      && !cases.some(el => /help\.cases\./.test(el.textContent)), `${cases.length} Fälle`);
    t('help: jeder Fall springt in seinen Abschnitt', more.every((h, i) => inApp(h) && h.endsWith(`?h=${docs.CASES[i].anchor}`)), more.slice(0, 3).join(' '));
    t('help: FAQ und Fehlersuche verlinkt', hrefs.some(h => /einstieg\/faq\.md$/.test(h)) && hrefs.some(h => /betrieb\/fehlersuche\.md$/.test(h)));
    // v3.11.0 (Paket doku) — „Deine Rechte als Kunde“ in der Liste der Doku-Links
    t('help: Rechte als Kunde verlinkt', hrefs.some(h => /verstehen\/17-rechte\.md$/.test(h)));
    t('help: Handbuch liegt auf dem Server (Hinweis mit Version)', view.textContent.includes('1.3.0'));
    t('help: Checkliste Erste Schritte', !!view.querySelector('[data-role="setup"] .setup-list, [data-role="setup"] .infobox--erfolg'));
    // v3.14.0 (Onboarding O3) — nach Stufen: Grundlagen, Erfahren, Experte, Wege; die eigene Stufe ist „Du bist hier“
    const onbGroups = [...view.querySelectorAll('[data-role="setup"] [data-group]')].map(g => g.dataset.group);
    t('help: Erste Schritte nach Stufen, eine Gruppe „Du bist hier“', onbGroups.join() === 'basics,advanced,expert,ways'
      && view.querySelectorAll('[data-role="setup"] [data-role="here"]').length === 1, onbGroups.join());
    // v3.12.0 (Paket wegweiser) — oben in der Hilfe groß verlinkt; v3.14.0 — als Kachel über den Abschnitten
    t('help: Wegweiser oben verlinkt', view.querySelector('[data-role="help-tiles"] [data-role="help-setups"]')?.getAttribute('href') === '#/help/setups'
      && view.querySelector('[data-role="help-tiles"]').compareDocumentPosition(view.querySelector('.fold')) === 4);
    // v3.14.0 — Abschnitte zum Aufklappen, beim Öffnen zugeklappt; der Sprung aus dem ⓘ (?term=hdd) öffnet „Begriffe“
    const folds = [...view.querySelectorAll('.fold')];
    t('help: Abschnitte zugeklappt bis auf das Ziel des Sprungs', folds.length === 6 && folds.filter(f => f.classList.contains('fold--open')).map(f => f.dataset.fold).join() === 'glossary'
      && folds.every(f => f.querySelector('.fold__btn').getAttribute('aria-expanded') === String(f.classList.contains('fold--open'))), folds.map(f => `${f.dataset.fold}:${f.classList.contains('fold--open')}`).join(' '));
  } catch (e) { t('help: render', false, e.message); }

  // ── v3.12.0 (Paket wegweiser) — Wegweiser: Auswahl, Weg mit Schaubild, Im Detail ──
  try {
    const scenes = await import(`${ROOT}/lib/setup-scenes.js`);
    const docs = await import(`${ROOT}/lib/docs.js`);
    const { view: start } = await renderView(`${ROOT}/views/help-setups.js`, []);
    t('wegweiser: Auswahl ohne Vorbelegung', start.querySelectorAll('.guide-tile').length === scenes.SETUP_IDS.length
      && !start.querySelector('#guide-scenario') && !start.querySelector('[aria-current]'));
    t('wegweiser: keine Rangfolge in der Wortwahl', !/Grundstufe|Ausbaustufe|Ausbau\b/i.test(start.textContent));
    // Kurzauswahl: drei Fragen, nichts vorbelegt; die Antwort führt zum Weg, „Nichts davon“ zu „Von Hand“
    const fire = (el) => el.dispatchEvent(new global.window.Event('change', { bubbles: true }));
    t('wegweiser: Kurzauswahl mit drei Fragen, nichts vorbelegt', start.querySelectorAll('fieldset.guide-q').length === 3 && !start.querySelector('.guide-q input:checked'));
    const answer = (name, value) => { const el = start.querySelector(`input[name="guide-${name}"][value="${value}"]`); el.checked = true; fire(el); };
    const links = () => [...start.querySelectorAll('[data-role="quick-result"] a')].map(a => a.getAttribute('href')).join();
    t('wegweiser: ohne Antwort kein Ergebnis', links() === '');
    answer('smart', 'no');
    t('wegweiser: „Nichts davon“ führt zu „Von Hand“', links() === '#/help/setups/by-hand');
    answer('smart', 'yes'); answer('ai', 'home');
    t('wegweiser: Antworten führen zu den Wegen', links() === '#/help/setups/home-assistant,#/help/setups/local-ai,#/help/setups/together', links());
    for (const id of scenes.SETUP_IDS) {
      const { view } = await renderView(`${ROOT}/views/help-setups.js`, [id]);
      const box = view.querySelector('#guide-scenario');
      t(`wegweiser ${id}: Weg gewählt`, box?.dataset.guide === id && view.querySelector('.guide-tile--on')?.getAttribute('aria-current') === 'true');
      t(`wegweiser ${id}: kein fehlender Schlüssel`, !/setups\.[a-zA-Z]/.test(view.innerHTML), (view.innerHTML.match(/setups\.[a-zA-Z.0-9]+/g) || []).slice(0, 3).join(' '));
      t(`wegweiser ${id}: kein Platzhalter offen`, !/\{[a-zA-Z]+\}/.test(box.textContent.replace(box.querySelector('.guide-code')?.textContent || '', '')));
      // Vier Bilder: breit und schmal, je ohne und mit Ports; jedes benannt und mit Hausgrenze
      const imgs = [...box.querySelectorAll('svg.ill--scene')];
      t(`wegweiser ${id}: vier Bilder mit Namen`, imgs.length === 4 && imgs.every(s => s.getAttribute('role') === 'img' && s.getAttribute('aria-label') && s.querySelector('title')));
      t(`wegweiser ${id}: Hausgrenze in jedem Bild`, imgs.every(s => s.querySelector('.ill-boundary')));
      t(`wegweiser ${id}: Farben nur über Klassen`, imgs.every(s => !s.querySelector('[fill],[stroke],[style]')));
      // Ports und Adressen erst im Detail
      const plain = imgs.filter(s => !s.closest('details')), detail = imgs.filter(s => s.closest('details'));
      t(`wegweiser ${id}: Ports nur im Detail`, plain.length === 2 && detail.length === 2
        && plain.every(s => !s.querySelector('.ill-port')) && detail.every(s => s.querySelector('.ill-port')));
      // Derselbe Inhalt als Text: jeder Pfeil, getrennt nach drinnen und über die Grenze
      const flows = scenes.sceneFlows(id);
      t(`wegweiser ${id}: Bild auch als Text`, box.querySelectorAll('[data-role="flows"] li').length === flows.inside.length + flows.across.length
        && flows.across.length > 0 && flows.inside.length > 0);
      // Alle Blöcke
      t(`wegweiser ${id}: alle Blöcke`, box.querySelectorAll('.guide-block').length === 7 && box.querySelectorAll('.guide-steps li').length === scenes.SETUPS[id].steps.length);
      t(`wegweiser ${id}: „Im Detail“ aufklappbar`, !!box.querySelector('details[data-role="detail"] summary'));
      // Links: Doku in der App auf vorhandene Seiten, Weg und App als Route, nach außen im neuen Tab
      const hrefs = [...box.querySelectorAll('a.guide-link')].map(a => a.getAttribute('href') || '');
      const known = (h) => h.startsWith('#/help/doc/') ? docs.DOC_PATHS.includes('docs/' + decodeURIComponent(h.slice('#/help/doc/'.length).split('?')[0]))
        : (h.startsWith('#/') || h.startsWith('https://'));
      t(`wegweiser ${id}: Links gültig`, hrefs.length > 0 && hrefs.every(known), hrefs.filter(h => !known(h)).join(' '));
      t(`wegweiser ${id}: außen mit noopener`, [...box.querySelectorAll('a.guide-link[href^="http"]')].every(a => a.target === '_blank' && a.rel === 'noopener noreferrer'));
      // Beschriftungen aus der App stehen wörtlich im Text
      if (id === 'local-ai') {
        const i18n = await import(`${ROOT}/lib/i18n.js`);
        t(`wegweiser ${id}: Bezeichnungen wie in der App`, ['settings.mcp.title', 'settings.mcp.enabled', 'settings.security.scopeMcp', 'settings.security.scopeMcpWrite', 'settings.mcp.shareIdentifiers', 'settings.mcp.shareDocuments']
          .every(k => box.textContent.includes(i18n.t(k))));
      }
    }
    // „Im Detail“: beim Öffnen der Seite zugeklappt, in jeder Stufe (bis v3.13 für Experten offen); versteckt wird nichts
    const levels = await import(`${ROOT}/lib/levels.js`);
    const before = levels.currentLevel();
    levels.applyLevel('beginner');
    const { view: closed } = await renderView(`${ROOT}/views/help-setups.js`, ['local-ai']);
    t('wegweiser: Einsteiger sehen „Im Detail“ zugeklappt, aber vorhanden', closed.querySelector('details[data-role="detail"]')?.open === false && !!closed.querySelector('details[data-role="detail"] .guide-code'));
    levels.applyLevel('expert');
    const { view: opened } = await renderView(`${ROOT}/views/help-setups.js`, ['local-ai']);
    t('wegweiser: Experten sehen es beim Öffnen ebenso zugeklappt', opened.querySelector('details[data-role="detail"]')?.open === false && !!opened.querySelector('details[data-role="detail"] .guide-code'));
    t('wegweiser: Auszeichnung aus dem Katalog wird zu <code>', !/&lt;code/.test(opened.innerHTML) && !!opened.querySelector('.guide-rows dd code'));
    levels.applyLevel(before);
    const { view: unknown } = await renderView(`${ROOT}/views/help-setups.js`, ['gibt-es-nicht']);
    t('wegweiser: unbekannter Weg zeigt die Auswahl', !!unknown.querySelector('.guide-tiles') && !unknown.querySelector('#guide-scenario'));
  } catch (e) { t('wegweiser: render', false, e.message); }

  // ── v3.14.0 (Onboarding O2, O6) — Assistent gegen den echten Server ──
  // a) Haus mit Daten (der Testserver hat Beispieldaten): „Du hast schon Daten“ mit der Zählung des Servers, dann Ergänzen
  //    mit fünf Stationen (Pfadleiste, Knopf zum nächsten Schritt), Abbrechen speichert nichts.
  // b) Szenario U1 auf eigenem Server mit leerem Datenverzeichnis: der Assistent von selbst bei „Sprache“ (ein Mitglied
  //    bekommt nur „Meine Einstellungen“), Haus, Strom + Wasser + Pellets mit Tank, „Mein Haus einrichten“, keine Daten,
  //    von Hand → genau drei Zähler, Seitenleiste mit genau diesen Arten, Übersicht mit der Liste „Erste Schritte“,
  //    danach „Du hast schon Daten“.
  {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const txt = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
    const until = async (fn, n = 160) => { let v; for (let i = 0; i < n; i++) { v = await fn(); if (v) return v; await sleep(25); } return v; };
    freshDom();
    const W = await import(`${ROOT}/components/setup-wizard.js`);
    const state = await import(`${ROOT}/state.js`);
    const lv = await import(`${ROOT}/lib/levels.js`);
    const modal = () => global.document.querySelector('#modal-root .modal');
    const q = (sel) => modal()?.querySelector(sel);
    const paths = () => [...(modal()?.querySelectorAll('[data-role="start-paths"] [data-act]') || [])].map(b => b.dataset.act).join();
    const next = async () => { q('[data-act="next"]')?.click(); await sleep(60); };
    const pick = async (sel) => { q(sel)?.click(); await sleep(40); };
    const closeAll = async () => { for (let i = 0; i < 5 && modal(); i++) { modal().querySelector('.modal__close')?.click(); await sleep(40); } };
    const get = async (base, path) => (await (await fetch(`${base}/api${path}`)).json())?.data;
    const meterCount = (diag) => Object.values(diag?.utilities || {}).reduce((n, u) => n + (Number(u?.meters) || 0), 0);
    lv.setSession(null);

    try {
      state.invalidateSettings(); state.invalidateUtilities();
      const before = JSON.stringify(await get(HOST, '/settings'));
      const diag = await get(HOST, '/diagnostics');
      W.openSetupWizard({});
      const counts = await until(() => q('[data-role="existing-counts"]'));
      t('O2: mit Daten zuerst „Du hast schon Daten“ mit der Zählung des Servers', txt(counts).includes(`${meterCount(diag)} Zähler`), txt(counts));
      t('O2: Weiter mit deinen Daten und Neu anfangen', /^path-setup,(leave,)?reset$/.test(paths()), paths());
      await pick('[data-act="path-setup"]');
      const seen = [];
      for (let i = 0; i < 6; i++) {
        seen.push(`${txt(q('[data-role="progress"]'))} | ${txt(q('[data-act="next"]'))}`);
        if (i === 1 && !q('input[name="setup-home"]:checked')) await pick('input[name="setup-home"][value="house"]');
        if (i === 2 && !q('input[name="setup-heating"]:checked')) await pick('input[name="setup-heating"][value="gas"]');
        if (i < 5) await next();
      }
      // v3.14.0 (O6) — umbenannt (bis dahin „fünf Schritte …“): Ergänzen geht fünf Stationen, „Mein Zuhause“ und „Daten“ mit
      // je einer Frage mehr; die Leiste zählt Stationen, der Knopf nennt den nächsten Schritt
      // v3.14.0 — der Knopf nennt die nächste Station wie die Leiste („Mein Zuhause“, „Daten“), in einer Station den Schritt („Womit?“)
      t('O6: Ergänzen mit fünf Stationen, oben „Schritt n von 5 · Station“, der Knopf nennt die nächste Station', JSON.stringify(seen) === JSON.stringify([
        'Schritt 1 von 5 · Sprache | Weiter: Mein Zuhause', 'Schritt 2 von 5 · Mein Zuhause | Weiter: Womit?', 'Schritt 2 von 5 · Mein Zuhause | Weiter: Daten',
        'Schritt 3 von 5 · Daten | Weiter: Stufe', 'Schritt 4 von 5 · Stufe | Weiter: Fertig', 'Schritt 5 von 5 · Fertig | Übernehmen']), JSON.stringify(seen));
      q('[data-act="skip"]')?.click(); await sleep(120);
      t('O2: Abbrechen speichert nichts (Einstellungen und Zähler wie vorher)', !modal() && JSON.stringify(await get(HOST, '/settings')) === before
        && meterCount(await get(HOST, '/diagnostics')) === meterCount(diag));
    } catch (e) { t('O2: Assistent mit Daten', false, e.stack || e.message); }
    finally { await closeAll(); }

    const { spawn } = await import('node:child_process');
    const { mkdtempSync, rmSync } = await import('node:fs');
    const { tmpdir } = await import('node:os');
    const { join } = await import('node:path');
    const { createServer } = await import('node:net');
    const port = await new Promise((res, rej) => { const s = createServer(); s.once('error', rej); s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => res(p)); }); });
    const dataDir = mkdtempSync(join(tmpdir(), 'et-o2-u1-'));
    const proc = spawn('php', ['-S', `127.0.0.1:${port}`, 'router.php'], { cwd: resolve(__dir, '..'),
      env: { ...process.env, ET_DATA_DIR: dataDir, ET_LOG_DEST: 'null', ET_WEATHER: 'off' }, stdio: 'ignore' });
    guardServer(proc);
    const U1 = `http://127.0.0.1:${port}`;
    const hostFetch = global.fetch;
    try {
      let up = false;
      for (let i = 0; i < 100 && !up; i++) { try { up = (await hostFetch(`${U1}/api/health`)).ok; } catch { await sleep(100); } }
      // der erste Aufruf mit Sprache legt die Installation an (Erststart Deutsch/Deutschland, `setup_pending`)
      await hostFetch(`${U1}/api/settings`, { headers: { 'Accept-Language': 'de-DE,de' } });
      // die App spricht mit dem leeren Server (api.js zeigt im Test fest auf HOST)
      global.fetch = (input, init) => hostFetch(typeof input === 'string' ? input.replace(HOST, U1) : input, init);
      state.invalidateSettings(); state.invalidateUtilities();
      const utilities = await get(U1, '/utilities');
      const countMeters = async () => Object.fromEntries((await Promise.all(utilities.map(async u => [u.key, (await get(U1, `/utility/${u.key}/meters`)) || []])))
        .filter(([, list]) => list.length));

      // als Mitglied (O6, D19): nie von selbst, „Meine Einstellungen“ nur mit Sprache und Stufe; × speichert nichts
      lv.setSession({ mode: 'password', role: 'member', user: { id: 'u-o2', name: 'Mitglied', prefs: {} } });
      await W.maybeStartSetup({ mode: 'password', role: 'member' });
      await sleep(120);
      t('U1: ein Mitglied bekommt im neuen Haus keinen Assistenten von selbst', !modal());
      W.openSetupWizard({ firstRun: true });
      await until(() => q('#setup-lang'));
      t('U1: Mitglied: „Meine Einstellungen“ mit Sprache ohne Land, keine Wege der Verwalter', txt(modal()?.querySelector('.modal__title')) === 'Meine Einstellungen'
        && !q('#setup-country') && !q('[data-role="start-more"]') && !paths(), txt(q('[data-role="progress"]')));
      await closeAll();
      lv.setSession(null);
      t('U1: × speichert nichts', (await get(U1, '/settings'))?.setup_pending === true && !Object.keys(await countMeters()).length);

      global.location.hash = '#/settings'; await sleep(40);
      await W.maybeStartSetup(null);
      await until(() => q('#setup-lang'));
      t('U1: Erststart mit leerem Haus: der Assistent kommt von selbst und beginnt bei „Sprache“', txt(q('[data-role="progress"]')) === 'Schritt 1 von 6 · Sprache'
        && !!q('[data-role="start-more"] [data-act="restore"]'), txt(q('[data-role="progress"]')));
      await next();                                                     // Sprache
      await pick('input[name="setup-home"][value="house"]'); await next();
      await pick('input[name="setup-water"]');
      await pick('input[name="setup-heating"][value="pellets"]');
      const cap = q('#setup-tank-capacity-pellets'), init = q('#setup-tank-initial-pellets');
      for (const [el, v] of [[cap, '6000'], [init, '2000']]) { el.value = v; el.dispatchEvent(new global.window.Event('input', { bubbles: true })); }
      await next();                                                     // Womit?
      t('U1: Station 3 „Wie möchtest du anfangen?“: Mein Haus einrichten oder Beispielhaushalt ansehen, klein Leer anfangen',
        [...(modal()?.querySelectorAll('input[name="setup-look"]') || [])].map(i => i.value).join() === 'setup,see' && !!q('[data-act="path-empty"]'));
      await pick('input[name="setup-look"][value="setup"]'); await next();
      await pick('input[name="setup-source"][value="none"]'); await next();
      t('U1: von Hand vorgewählt', q('input[name="setup-values"]:checked')?.value === 'hand');
      await next();                                                     // Wie kommen neue Werte dazu?
      t('U1: Stufe „Erfahren“ vorgeschlagen', q('input[name="setup-level"]:checked')?.value === 'advanced');
      await next();                                                     // Stufe
      t('U1: drei neue Zähler angekündigt', txt(q('[data-role="setup-summary-meters"]')) === '3 neue Zähler: Strom, Wasser, Holzpellets mit Tank', txt(q('[data-role="setup-summary-meters"]')));
      q('[data-act="next"]')?.click();
      await until(() => !modal() && global.location.hash === '#/');
      const meters = await countMeters();
      const pel = meters.pellets?.[0] || {};
      t('U1: genau drei Zähler — Strom, Wasser, Holzpellets mit Tank', Object.keys(meters).sort().join() === 'pellets,strom,wasser'
        && Object.values(meters).every(l => l.length === 1) && Number(pel.capacity) === 6000 && Number(pel.initial_stock) === 2000,
        JSON.stringify(Object.fromEntries(Object.entries(meters).map(([k, l]) => [k, l.length]))));
      const s = await get(U1, '/settings');
      t('U1: Einstellungen: Arten, Eigentum, Persona, Einrichtung fertig, Stufe', JSON.stringify(s.active_utilities) === '["strom","wasser","pellets"]'
        && s.wohnverhaeltnis === 'eigentum' && s.setup_persona === 'eigenheim-klassisch' && s.setup_pending === false && s.ui_level === 'advanced', JSON.stringify(s.active_utilities));
      t('U1: zur Übersicht', global.location.hash === '#/', global.location.hash);
      const { buildSidebar } = await import(`${ROOT}/lib/sidebar.js`);
      await buildSidebar();
      const nav = [...new Set([...global.document.querySelectorAll('#primary-nav [data-utility]')].map(a => a.dataset.utility))].sort().join();
      t('U1: Seitenleiste mit genau Strom, Wasser, Holzpellets', nav === 'pellets,strom,wasser', nav);
      const D = await import(`${ROOT}/views/dashboard.js?t=${Date.now()}`);
      const view = global.document.getElementById('view');
      await D.render(view, [], {});
      t('U1: die Übersicht steht ohne Fehler', !!view.querySelector('.section-head h1') && !view.querySelector('.infobox--fehler'), txt(view).slice(0, 120));
      // v3.14.0 (O2+O3) — die Liste „Erste Schritte“ (O3, Bruchstelle 5): Der Tank mit Anfangsbestand zählt als Daten, also
      // steht sie als Karte oben (nicht im Willkommen) und bleibt, bis die Grundlagen stehen; sie lädt nach dem Zeichnen
      const card = await until(() => view.querySelector('[data-role="onboarding-card"] [data-role="onboarding"]') && view.querySelector('[data-role="onboarding-card"]'));
      t('U1: Übersicht mit der Liste „Erste Schritte“ als Karte', !!card?.querySelector('[data-role="onboarding"] [data-group="basics"] .setup-list'), txt(view).slice(0, 160));
      t('U1: … Einrichtung 1 von 7 (Arten und Zähler geschafft), als Nächstes der erste Stand Strom',
        txt(card?.querySelector('[data-role="onb-progress"]')) === 'Einrichtung 1 von 7'
        && card?.querySelector('[data-step="household"]')?.dataset.status === 'done'
        && card?.querySelector('[data-status="next"]')?.dataset.step === 'firstReading' && card.querySelector('[data-status="next"]').dataset.utility === 'strom',
        `${txt(card?.querySelector('[data-role="onb-progress"]'))} | ${card?.querySelector('[data-status="next"]')?.dataset.step}:${card?.querySelector('[data-status="next"]')?.dataset.utility}`);
      const pelItem = card?.querySelector('[data-step="delivery"][data-utility="pellets"]');
      t('U1: … Holzpellets: Tank da, offen ist die erste Lieferung (zu den Lieferungen)', pelItem?.dataset.status === 'open' && pelItem.querySelector('a')?.getAttribute('href') === '#/utility/pellets', pelItem?.outerHTML?.slice(0, 160));
      W.openSetupWizard({});
      const again = await until(() => q('[data-role="existing-counts"]'));
      t('U1: erneut „Neu einrichten“: „Du hast schon Daten“ mit drei Zählern', txt(again) === 'Im Haushalt: 3 Zähler.', txt(again));
    } catch (e) { t('U1: leeres Haus einrichten', false, e.stack || e.message); }
    finally {
      await closeAll();
      global.fetch = hostFetch;
      state.invalidateSettings(); state.invalidateUtilities();
      lv.setSession(null);
      proc.kill();
      rmSync(dataDir, { recursive: true, force: true });
    }
  }

  // ── 16b. v3.4.0 (N1019) — Handbuch in der App, vom eigenen Server ──
  try {
    const { view } = await renderView(`${ROOT}/views/help-doc.js`, ['anleitungen/anwendungsfaelle.md'],
      { query: new URLSearchParams('h=case-heat') });
    t('help-doc: Seite vom Server gerendert', !!view.querySelector('.doc-body h1') && view.querySelector('.doc-body')?.getAttribute('lang') === 'de',
      view.querySelector('.doc-body h1')?.textContent);
    t('help-doc: Inhaltsverzeichnis mit Sprüngen', view.querySelectorAll('.doc-toc a[href^="#/help/doc/anleitungen/anwendungsfaelle.md?h="]').length >= 7);
    t('help-doc: Sprungmarke des Anwendungsfalls (Präfix d-)', !!view.querySelector('#d-case-heat') && !view.querySelector('#case-heat'));
    t('help-doc: Umschalter Deutsch/Englisch behält die Sprungmarke',
      !!view.querySelector('.doc-langs a[href="#/help/doc/en/anleitungen/anwendungsfaelle.md?h=case-heat"]')
      && view.querySelector('.doc-langs [aria-current]')?.getAttribute('lang') === 'de');
    const links = [...view.querySelectorAll('.doc-body a[href]')].map(a => a.getAttribute('href'));
    t('help-doc: Doku-Links bleiben in der App, kein blob/…/docs', links.filter(h => h.startsWith('#/help/doc/')).length > 20
      && !links.some(h => /github\.com\/[^ ]*\/blob\//.test(h)), `${links.length} Links`);
    t('help-doc: externe Links mit rel="noopener noreferrer"', [...view.querySelectorAll('.doc-body a[href^="http"]')]
      .every(a => a.target === '_blank' && a.rel === 'noopener noreferrer'));
    t('help-doc (de): kein Englisch-Hinweis', !view.querySelector('.doc-hint'));
    // Sprung innerhalb der Seite: scrollen statt neu aufbauen
    const toc = view.querySelector('.doc-toc a');
    const ev = new global.window.MouseEvent('click', { bubbles: true, cancelable: true });
    toc.dispatchEvent(ev);
    t('help-doc: Inhaltsverzeichnis springt ohne Neuaufbau', ev.defaultPrevented && global.location.hash === toc.getAttribute('href'), global.location.hash);
  } catch (e) { t('help-doc: render', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/help-doc.js`, ['referenz/ansichten.md']);
    const imgs = [...view.querySelectorAll('.doc-body img')];
    const src = imgs[0]?.getAttribute('src') || '';
    const r = src ? await fetch(src) : null;
    t('help-doc: Bilder über /api/docs/asset mit Version', imgs.length > 10 && imgs.every(i => /\/api\/docs\/asset\?path=ui%2Fscreenshots%2F.+&v=1\.3\.0$/.test(i.getAttribute('src')))
      && r?.ok && r.headers.get('content-type') === 'image/png', `${imgs.length} Bilder, ${src.slice(-60)}`);
    t('help-doc: Tabellen und Code scrollen in sich', !!view.querySelector('.doc-body .doc-table > table'));
    const lic = (await renderView(`${ROOT}/views/help-doc.js`, ['root/LICENSE'])).view;
    t('help-doc: LICENSE als Text', !!lic.querySelector('pre.doc-plain') && /GNU AFFERO/.test(lic.textContent));
    const nope = (await renderView(`${ROOT}/views/help-doc.js`, ['nope.md'])).view;
    t('help-doc: unbekannte Seite → Hinweis und Weg zurück', !!nope.querySelector('.infobox--achtung') && !nope.querySelector('.doc-body')
      && !!nope.querySelector('a[href="#/help/doc/README.md"]'), nope.querySelector('.infobox--achtung')?.textContent);
    await renderView(`${ROOT}/views/help-doc.js`, ['ERSTE-SCHRITTE.md'], { query: new URLSearchParams() });
    t('help-doc: alter Pfad führt zur neuen Seite', global.location.hash === '#/help/doc/einstieg/erste-schritte.md', global.location.hash);
    const i18n = await import(`${ROOT}/lib/i18n.js`);
    for (const lang of ['fr', 'en']) {
      await i18n.initI18n(lang);
      const v = (await renderView(`${ROOT}/views/help-doc.js`, ['en/README.md'])).view;
      const hint = v.querySelector('.doc-hint')?.textContent || '';
      if (lang === 'fr') t('help-doc (fr): Hinweis „englische Fassung“ auf Französisch', /version anglaise/.test(hint), hint);
      else t('help-doc (en): kein Hinweis', !hint);
    }
    await i18n.initI18n('de');
  } catch (e) { t('help-doc: Bilder, Text, Fehler', false, e.message); }

  try {
    const dom = freshDom();
    const gl = await import(`${ROOT}/components/info.js?t=${Date.now()}`);
    gl.installInfoPopovers();
    const main = global.document.getElementById('view');
    main.innerHTML = `<p>HGT ${gl.info('hdd')}</p><p>${gl.infoNote('Prüfen', 'Kleiner als der vorherige Stand.')}</p>`;
    const [b1, b2] = main.querySelectorAll('.info-btn');
    b1.dispatchEvent(new dom.window.MouseEvent('click', { bubbles: true }));
    let pop = global.document.querySelector('.info-pop');
    t('ⓘ: Klick öffnet die Erklärung aus dem Glossar',
      !!pop && pop.textContent.includes(gl.glossaryText('hdd')) && b1.getAttribute('aria-expanded') === 'true');
    t('ⓘ: Verweis ins Glossar', !!pop?.querySelector('a[href="#/help?term=hdd"]'));
    global.document.dispatchEvent(new dom.window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    t('ⓘ: Escape schließt', !global.document.querySelector('.info-pop') && b1.getAttribute('aria-expanded') === 'false');
    b2.dispatchEvent(new dom.window.MouseEvent('click', { bubbles: true }));
    pop = global.document.querySelector('.info-pop');
    t('ⓘ: Erklärung je Zeile, ohne Glossar-Link',
      !!pop && pop.textContent.includes('Kleiner als der vorherige Stand.') && !pop.querySelector('.info-pop__more'));

    // v3.1.0 (I18N-27) — Rechnungsbegriff des eingestellten Landes
    const countries = await (await global.fetch(HOST + '/api.php/api/countries')).json().then(d => d.data ?? d);
    gl.setBillContext(countries.find(c => c.code === 'FR'));
    global.document.dispatchEvent(new dom.window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    main.innerHTML = `<p>${gl.info('workingPrice')}</p>`;
    main.querySelector('.info-btn').dispatchEvent(new dom.window.MouseEvent('click', { bubbles: true }));
    pop = global.document.querySelector('.info-pop');
    t('ⓘ Arbeitspreis mit Land FR nennt „Prix du kWh"', /Prix du kWh/.test(pop?.querySelector('.info-pop__bill')?.textContent || ''),
      pop?.querySelector('.info-pop__bill')?.textContent || 'keine Zeile');
    t('Tarifvergleich FR: amtliches Portal', gl.billPortal()?.url === 'https://comparateur-offres.energie-info.fr/');
    gl.setBillContext(countries.find(c => c.code === 'DE'));
    t('Deutschland: kein amtliches Portal', gl.billPortal() === null);

    // v3.15.0 (C1) — ⓘ an Länderwerten: Wert, Gültigkeit, Quelle (nur mit abgerufenem Wortlaut), nächste Prüfung; Daten aus
    // dem Profil des Servers (De\DeRules::valueSources), in einem Land ohne eigenes Modul kein ⓘ
    const de = countries.find(c => c.code === 'DE');
    const openCv = (html) => {
      global.document.dispatchEvent(new dom.window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
      main.innerHTML = `<p>${html}</p>`;
      main.querySelector('.info-btn')?.dispatchEvent(new dom.window.MouseEvent('click', { bubbles: true }));
      return global.document.querySelector('.info-pop');
    };
    const cvText = (pop) => (pop?.textContent || '').replace(/\s+/g, ' ').trim();
    t('Länderwerte im Profil DE: CO₂-Preis, Pauschale, Umsatzsteuer, CO₂-Aufteilung, Grundversorgung',
      // v3.15.0 (co2) — dazu der CO₂-Preis für Wärme aus Anlagen im EU-ETS 1
      JSON.stringify(Object.keys(de?.value_sources || {})) === JSON.stringify(['co2_price', 'co2_price_heat', 'ev_flat_rate', 'vat', 'co2_split', 'basic_notice', 'para14a', 'enfg_kwkg', 'enfg_offshore'])
      && countries.filter(c => c.value_sources).length === 1, JSON.stringify(Object.keys(de?.value_sources || {})));
    const rev = de.value_sources.co2_price.next_review;
    let cv = openCv(gl.countryInfo('co2_price', { term: 'CO₂-Preis', year: 2026 }));
    const norm = cv?.querySelector('[data-role="country-value-norm"]');
    t('ⓘ CO₂-Preis 2026: Wert, „gilt für 2026“, Norm mit Verweis, Abrufdatum, nächste Prüfung, kein Rat',
      /60 €\/t · gilt für 2026/.test(cvText(cv)) && norm?.textContent === '§ 10 BEHG, § 4 CO2KostAufG' && /^https:\/\//.test(norm?.getAttribute('href') || '')
      && /Wortlaut abgerufen am \d\d\.\d\d\.\d{4}/.test(cvText(cv)) && cvText(cv).includes(`Nächste Prüfung: ${rev.slice(8, 10)}.${rev.slice(5, 7)}.${rev.slice(0, 4)}`)
      && cvText(cv).includes('Hinweis, keine Rechtsberatung.') && cv?.querySelector('.info-pop__term')?.textContent === 'CO₂-Preis', cvText(cv));
    const pending = de.value_sources.co2_price.rows.find(r => r.pending);
    if (pending) {
      cv = openCv(gl.countryInfo('co2_price', { term: 'CO₂-Preis', year: Number(pending.valid_from.slice(0, 4)) }));
      t('ⓘ CO₂-Preis eines noch nicht veröffentlichten Jahres: „noch nicht veröffentlicht, erwartet bis …“, Quelle der Regel',
        /noch nicht veröffentlicht, erwartet bis \d\d\.\d\d\.\d{4}/.test(cvText(cv)) && !!cv?.querySelector('[data-role="country-value-norm"]'), cvText(cv));
    }
    cv = openCv(gl.countryInfo('co2_price', { term: 'CO₂-Preis', year: 2099 }));
    t('ⓘ CO₂-Preis ohne Wert: „steht noch kein Wert fest“', /Für 2099 steht noch kein Wert fest/.test(cvText(cv)), cvText(cv));
    cv = openCv(gl.countryInfo('ev_flat_rate', { term: 'Strompreispauschale', year: 2026 }));
    t('ⓘ Pauschale 2026: Wert und Gültigkeit; ohne abgerufenen Wortlaut keine Quelle',
      /34 ct\/kWh · gilt für 2026/.test(cvText(cv)) && !cv?.querySelector('[data-role="country-value-source"]'), cvText(cv));
    cv = openCv(gl.countryInfo('vat', { term: 'Umsatzsteuer', year: 2023, utility: 'gas' }));
    t('ⓘ Umsatzsteuer Gas 2023: Regelsatz und der befristet ermäßigte Satz',
      /19 %.*gilt ohne Befristung/.test(cvText(cv)) && /7 % · gilt vom 01\.10\.2022 bis 31\.03\.2024/.test(cvText(cv)) && cvText(cv).includes('§ 12 Abs. 1 UStG'), cvText(cv));
    cv = openCv(gl.countryInfo('vat', { term: 'Umsatzsteuer', year: 2023, utility: 'heizoel' }));
    t('… Heizöl 2023: nur der Regelsatz', !/7 %/.test(cvText(cv)) && /19 %/.test(cvText(cv)), cvText(cv));
    cv = openCv(gl.countryInfo('basic_notice', { term: 'Frist', on: '2026-12-15', utility: 'gas' }));
    t('ⓘ Grundversorgung Gas: 14 Tage, ohne Befristung, § 20 GasGVV', /14 Tage · gilt ohne Befristung/.test(cvText(cv)) && cvText(cv).includes('§ 20 GasGVV'), cvText(cv));
    cv = openCv(gl.countryInfo('co2_split', { term: 'Anteil Vermieter', year: 2026 }));
    t('ⓘ CO₂-Aufteilung: Stufenmodell mit Quelle, ohne Zahl', /gilt ohne Befristung/.test(cvText(cv)) && cvText(cv).includes('Anlage zu §§ 5 bis 7 CO2KostAufG'), cvText(cv));
    // v3.15.0 (Feinschliff, Vermerk B3 § 2) — Karte § 14a: Festlegung und Umlagen aus dem Länderkern, ct/kWh mit drei Stellen
    cv = openCv(gl.countryInfo('enfg_kwkg', { term: 'KWKG-Umlage', year: 2027 }));
    t('ⓘ KWKG-Umlage 2027: 0,451 ct/kWh (nicht „0“), gilt für 2027, Quelle mit Abrufdatum', /0,451 ct\/kWh · gilt für 2027/.test(cvText(cv))
      && !!cv?.querySelector('[data-role="country-value-source"]') && /nächste Prüfung/i.test(cvText(cv)), cvText(cv));
    cv = openCv(gl.countryInfo('enfg_offshore', { term: 'Offshore-Netzumlage', year: 2027 }));
    t('ⓘ Offshore-Netzumlage 2027: 1,143 ct/kWh', /1,143 ct\/kWh · gilt für 2027/.test(cvText(cv)), cvText(cv));
    cv = openCv(gl.countryInfo('para14a', { term: 'Quelle und Gültigkeit:', on: '2026-12-15' }));
    t('ⓘ § 14a: Festlegung ohne Zahl, gilt seit 01.01.2024, Quelle BK8-22/010-A, kein Rat', /gilt seit 01\.01\.2024/.test(cvText(cv))
      && /BK8-22\/010-A/.test(cvText(cv)) && /keine Rechtsberatung/.test(cvText(cv)) && !/\d ct/.test(cvText(cv)), cvText(cv));
    gl.setBillContext(countries.find(c => c.code === 'AT'));
    t('Land ohne eigenes Modul (AT): kein ⓘ an Länderwerten', gl.countryInfo('co2_price', { term: 'x', year: 2026 }) === '' && gl.countryValueHtml('vat', { year: 2026 }) === '');
    gl.setBillContext(de);
    global.document.dispatchEvent(new dom.window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  } catch (e) { t('ⓘ: Popover', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/dashboard.js`);
    const { view: fig2 } = await renderView(`${ROOT}/views/figures.js`);
    t('Kennzahlen: ⓘ an den Karten', fig2.querySelectorAll('.info-btn').length >= 2, `${fig2.querySelectorAll('.info-btn').length}`);
    t('dashboard: kein Willkommen, wenn Daten da sind', !view.querySelector('.dash-welcome'));
    t('dashboard: PV als Einspeisung und Vergütung, nicht als Verbrauch und Kosten',
      !!view.querySelector('.kpi__label[title="Einspeisung (letzte 12 Monate)"]') && !!view.querySelector('.kpi__label[title="Vergütung (letzte 12 Monate)"]'));
  } catch (e) { t('dashboard: E1', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['pv_einspeisung']);
    await new Promise(r => setTimeout(r, 400));
    const headsOf = (tbl) => tbl ? [...tbl.querySelectorAll('thead th')].map(th => th.textContent) : [];
    // v2.16.0 — Datentabellen der Diagramme beginnen ebenfalls mit „Monat“; gemeint ist die Monatstabelle
    const monthTbl = [...view.querySelectorAll('.table')].find(tb => headsOf(tb)[0] === 'Monat' && !tb.closest('[data-fold="chart-data"]'));
    const heads = headsOf(monthTbl);
    const cHeads = headsOf(view.querySelector('.contracts-table'));
    t('utility(pv_einspeisung): Untertitel Einspeisung', view.textContent.includes('Einspeisung · Vergütung'));
    t('utility(pv_einspeisung): Monate mit Erlös statt Kosten, ohne Abschlagsspalten',
      heads.some(h => h.startsWith('Erlös')) && !heads.some(h => h.startsWith('Kosten') || h.startsWith('Abschlag')), heads.join('|'));
    t('utility(pv_einspeisung): CO₂ als vermieden', heads.some(h => h.includes('vermieden')));
    // v2.13.0 — „vermieden“ trägt die Richtung, ein Minus davor verneint doppelt
    const co2Val = [...view.querySelectorAll('.kpi')].find(k => /vermieden/.test(k.textContent))?.querySelector('.kpi__value')?.textContent.trim() || '';
    t('utility(pv_einspeisung): vermiedenes CO₂ ohne Minus', /^\d/.test(co2Val), co2Val);
    t('utility(pv_einspeisung): Legende mit Rückforderung statt Nachzahlung',
      view.textContent.includes('Saldo: + noch offen, − zu viel erhalten.') && !view.textContent.includes('− Nachzahlung'));
    // Der Netzbetreiber zahlt: verdient und erhalten, nicht verbraucht und bezahlt
    t('utility(pv_einspeisung): Vertrag mit Vergütung und Erhalten',
      cHeads.includes('Vergütung') && cHeads.includes('Erhalten') && !cHeads.includes('Verbraucht') && !cHeads.includes('Bezahlt'), cHeads.join('|'));
  } catch (e) { t('utility(pv_einspeisung): E1', false, e.message); }

  // v3.13.0 (Paket vertrag) — Auszahlungen der Einspeisung an der Saldo-Karte: erfassen, erhalten und offen,
  // löschen mit Rückgängig
  try {
    const nap = (ms) => new Promise(r => setTimeout(r, ms));
    const pv = await renderView(`${ROOT}/views/utility.js`, ['pv_einspeisung']);
    const slot = () => pv.view.querySelector('[data-role="feed-in-payouts"]');
    const rows = () => slot()?.querySelectorAll('[data-fip-delete]').length ?? 0;
    for (let i = 0; i < 100 && !slot()?.querySelector('[data-role="fip-add"]'); i++) await nap(50);
    // das Schaufenster bringt die Jahresabrechnung 2025 als Auszahlung mit; v3.15.0 (#128) — seit 2026 zahlt der Netzbetreiber
    // Abschläge nach Plan (bis 3.14 stand dort der Abschlag des ersten Quartals 2026 als zweite Auszahlung)
    const before = (await (await fetch(`${HOST}/api/feed-in-payouts`)).json())?.data?.map(p => p.id) || [];
    t('Paket vertrag: Saldo-Karte der Einspeisung mit „Auszahlung erfassen“ und den Auszahlungen des Schaufensters',
      /Auszahlung erfassen/.test(slot()?.textContent || '') && before.length >= 1 && rows() === before.length, `${rows()} / ${before.length}`);
    slot().querySelector('[data-role="fip-add"]').click();
    slot().querySelector('#fip-amount').value = '100';
    slot().querySelector('[data-role="fip-form"]').dispatchEvent(new global.window.Event('submit', { cancelable: true }));
    // mit Plan: „Bereits ausgezahlt“ sind die Abschläge bis heute; die neue Auszahlung (heute, ohne Zeitraum) liegt im Plan und
    // zählt nicht noch einmal, der Hinweis sagt es
    const got = () => pv.view.querySelector('[data-role="balance-advances-received"]')?.textContent || '';
    for (let i = 0; i < 100 && rows() !== before.length + 1; i++) await nap(50);
    for (let i = 0; i < 100 && !pv.view.querySelector('[data-role="payouts-in-plan"]'); i++) await nap(50);
    const label = pv.view.querySelector('[data-role="balance-current-label"]')?.textContent || '';
    t('Paket vertrag: nach dem Erfassen „Bereits ausgezahlt“ und „Noch offen“, die Auszahlung in der Liste',
      /\d,\d\d/.test(got()) && /Noch offen/.test(label) && rows() === before.length + 1
      && /^1 Auszahlung liegt in den Monaten des Abschlagsplans/.test(pv.view.querySelector('[data-role="payouts-in-plan"]')?.textContent || ''),
      `${got()} | ${label} | ${rows()}`);
    // die neue steht oben (Tag heute, die Liste beginnt mit der jüngsten)
    slot()?.querySelector('[data-fip-delete]')?.click();
    for (let i = 0; i < 100 && rows() !== before.length; i++) await nap(50);
    const action = () => [...global.document.querySelectorAll('.toast__action')].pop();
    t('Paket vertrag: gelöscht, Rückmeldung mit Rückgängig', rows() === before.length && /Rückgängig/.test(action()?.textContent || ''));
    action()?.click();
    for (let i = 0; i < 100 && rows() !== before.length + 1; i++) await nap(50);
    t('Paket vertrag: Rückgängig legt die Auszahlung wieder an', rows() === before.length + 1);
    for (const p of (await (await fetch(`${HOST}/api/feed-in-payouts`)).json())?.data || []) {
      if (!before.includes(p.id)) await fetch(`${HOST}/api/feed-in-payouts/${p.id}`, { method: 'DELETE' });
    }
  } catch (e) { t('Paket vertrag: Auszahlungen E1', false, e.message); }

  // v3.14.0 — Auszahlungen der Einspeisung mit der Tastatur: Escape schließt das Formular; nach Escape, Abbrechen und
  // Speichern steht der Fokus auf „Auszahlung erfassen“ (auch nach dem Neuaufbau der Karte), nach dem Löschen auf
  // „Rückgängig“ der Meldung, nach Rückgängig und nach Escape in der Meldung wieder auf „Auszahlung erfassen“. Steht der
  // Fokus inzwischen woanders, nimmt der Neuaufbau ihn nicht weg.
  try {
    const nap = (ms) => new Promise(r => setTimeout(r, ms));
    const until = async (cond, n = 100) => { for (let i = 0; i < n && !cond(); i++) await nap(50); return cond(); };
    const pv = await renderView(`${ROOT}/views/utility.js`, ['pv_einspeisung']);
    // wie ein Nutzer: erst die Sicht „Saldo“ öffnen. In der Übersicht ist die Saldo-Karte ausgeblendet ([hidden]), und
    // ein ausgeblendetes Feld bekommt keinen Fokus (Browser, und JSDOM ab 31: display:none an einem Vorfahren)
    pv.view.querySelector('[data-sicht-btn="balance"]')?.click();
    const slot = () => pv.view.querySelector('[data-role="feed-in-payouts"]');
    const add = () => slot()?.querySelector('[data-role="fip-add"]');
    const form = () => slot()?.querySelector('[data-role="fip-form"]');
    const act = () => global.document.activeElement;
    const who = () => act()?.id || act()?.dataset?.role || act()?.className || act()?.tagName || '–';
    const escape = (el) => el.dispatchEvent(new global.window.KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
    const submit = () => form().dispatchEvent(new global.window.Event('submit', { cancelable: true }));
    const fill = () => { slot().querySelector('#fip-date').value = '2026-11-12'; slot().querySelector('#fip-amount').value = '7,50'; };
    // die Zeile 7,50 € am 12.11.2026, über Betrag und Tag gefunden
    const mine = () => [...(slot()?.querySelectorAll('[data-role="fip-list"] tbody tr') || [])].filter(tr => /12\.11\.2026/.test(tr.textContent) && /7,50/.test(tr.textContent));
    const undoBtn = () => [...global.document.querySelectorAll('#toast-stack .toast__action')].pop();
    await until(() => !!add());
    const before = (await (await fetch(`${HOST}/api/feed-in-payouts`)).json())?.data?.map(p => p.id) || [];
    add().focus();
    add().click();
    t('Tastatur: „Auszahlung erfassen“ setzt den Fokus in Betrag', act()?.id === 'fip-amount', who());
    escape(slot().querySelector('#fip-amount'));
    t('Tastatur: Escape schließt das Formular, Fokus auf „Auszahlung erfassen“', form().hidden && act() === add(), `${form().hidden} ${who()}`);
    add().click();
    const cancel = slot().querySelector('[data-role="fip-cancel"]');
    cancel.focus();
    cancel.click();
    t('Tastatur: Abbrechen schließt das Formular, Fokus auf „Auszahlung erfassen“', form().hidden && act() === add(), `${form().hidden} ${who()}`);
    add().click();
    fill();
    slot().querySelector('[data-role="fip-save"]').focus();
    submit();
    await until(() => mine().length === 1 && act() === add());
    t('Tastatur: nach dem Speichern Fokus auf „Auszahlung erfassen“ der neu gezeichneten Karte', mine().length === 1 && act() === add(), `${mine().length} ${who()}`);
    mine()[0]?.querySelector('[data-fip-delete]')?.focus();
    mine()[0]?.querySelector('[data-fip-delete]')?.click();
    // gewartet, bis die Karte neu steht (ohne die Zeile, mit „Auszahlung erfassen“)
    await until(() => mine().length === 0 && !!add() && !!act()?.classList?.contains('toast__action'));
    t('Tastatur: nach dem Löschen Fokus auf „Rückgängig“ der Meldung', mine().length === 0 && act() === undoBtn(), who());
    act()?.click();
    // sofort, noch vor dem Wiederanlegen: der Fokus verlässt die Meldung, die gleich verschwindet
    t('Tastatur: Rückgängig setzt den Fokus sofort auf „Auszahlung erfassen“', !!add() && act() === add(), who());
    await until(() => mine().length === 1 && act() === add());
    t('Tastatur: Rückgängig legt wieder an, Fokus auf „Auszahlung erfassen“', mine().length === 1 && act() === add(), `${mine().length} ${who()}`);
    // schnelles Rückgängig: gedrückt, während die Karte nach dem Löschen noch neu aufbaut. Die Liste kommt hier
    // langsam (400 ms), das Wiederanlegen schnell: Der Aufbau, der schon lief, darf die Absicht nicht verbrauchen.
    {
      const realFetch = global.fetch;
      global.fetch = async (input, init) => {
        if (/\/api\/feed-in-payouts\?/.test(String(input)) && (!init?.method || init.method === 'GET')) await nap(400);
        return realFetch(input, init);
      };
      try {
        const addBefore = add();
        mine()[0]?.querySelector('[data-fip-delete]')?.focus();
        mine()[0]?.querySelector('[data-fip-delete]')?.click();
        // gedrückt, sobald die alte Karte ersetzt ist und die neue noch auf ihre Liste wartet (der Platz ist leer)
        await until(() => !!act()?.classList?.contains('toast__action') && add() !== addBefore);
        const emptyAtClick = !add();
        act()?.click();
        // die alte Karte (Zeile noch da, ihr Knopf mit Fokus) zählt nicht: ein neuer Knopf, danach Ruhe
        await until(() => mine().length === 1 && !!add() && add() !== addBefore && act() === add(), 200);
        await nap(700);
        t('Tastatur: schnelles Rückgängig (Karte baut noch neu), Fokus auf „Auszahlung erfassen“',
          mine().length === 1 && add() !== addBefore && act() === add(),
          `${mine().length} ${who()}${act()?.isConnected ? '' : ' (nicht mehr im Dokument)'}${emptyAtClick ? ', Platz beim Klick leer' : ''}`);
      } finally { global.fetch = realFetch; }
    }
    mine()[0]?.querySelector('[data-fip-delete]')?.focus();
    mine()[0]?.querySelector('[data-fip-delete]')?.click();
    await until(() => !!act()?.classList?.contains('toast__action'));
    const toastEl = act()?.closest('.toast');
    escape(act());
    await until(() => act() === add() && !toastEl?.isConnected);
    t('Tastatur: Escape in der Meldung schließt sie, Fokus auf „Auszahlung erfassen“', act() === add() && !!toastEl && !toastEl.isConnected, who());
    // wer weiter ist, behält den Fokus: ein Knopf außerhalb der Karte, fokussiert, während gespeichert wird
    const other = global.document.createElement('button');
    other.type = 'button';
    other.textContent = 'anderswo';
    global.document.getElementById('primary-nav').appendChild(other);
    add().click();
    fill();
    submit();
    other.focus();
    await until(() => mine().length === 1);
    await nap(300);
    t('Tastatur: steht der Fokus inzwischen woanders, bleibt er dort', mine().length === 1 && act() === other, who());
    for (const p of (await (await fetch(`${HOST}/api/feed-in-payouts`)).json())?.data || []) {
      if (!before.includes(p.id)) await fetch(`${HOST}/api/feed-in-payouts/${p.id}`, { method: 'DELETE' });
    }
  } catch (e) { t('Tastatur: Auszahlungen E1', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['pv_erzeugung']);
    await new Promise(r => setTimeout(r, 400));
    const heads = [...view.querySelectorAll('.table thead th')].map(th => th.textContent);
    t('utility(pv_erzeugung): ohne Kosten- und Vertragsteil',
      !heads.some(h => h.startsWith('Kosten') || h.startsWith('Erlös')) && !view.querySelector('.contracts-table'), heads.join('|'));
    t('utility(pv_erzeugung): ohne Temperatur und Gradtage', !heads.some(h => /Temp|HGT/.test(h)));
  } catch (e) { t('utility(pv_erzeugung): E1', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas']);
    await new Promise(r => setTimeout(r, 500));
    // v2.13.0 (Review UI-18) — Saldo aus Kundensicht: Wort statt Vorzeichen
    const bal = view.querySelector('.balance-col__value--credit, .balance-col__value--due');
    t('utility(gas): Saldo als Guthaben/Nachzahlung ohne Minus',
      !!bal && !/^[\s]*[−-]/.test(bal.textContent), bal?.textContent.trim());
    t('utility(gas): Legende zum Vorzeichen', view.textContent.includes('Saldo: + zu viel gezahlt, − zu wenig gezahlt.'));
    t('utility(gas): Grundpreis ausgeschrieben', !/\bGP\b/.test(view.textContent) && /Grundpreis/.test(view.textContent));
  } catch (e) { t('utility(gas): E1', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/temperatures.js`);
    await new Promise(r => setTimeout(r, 300));
    // v2.13.0 (Review DOC-22) — Open-Meteo verlangt die Quellenangabe (CC BY 4.0)
    t('temperatures: Quelle und Lizenz der Wetterdaten',
      !!view.querySelector('.attribution a[href="https://open-meteo.com/"]')
        && !!view.querySelector('.attribution a[href="https://creativecommons.org/licenses/by/4.0/"]'));
  } catch (e) { t('temperatures: E1', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/forecast.js`);
    await new Promise(r => setTimeout(r, 600));
    t('forecast: ⓘ am Saldo, Vorzeichen-Legende',
      !!view.querySelector('#fc-table th .info-btn[data-glossary="balance"]') && view.textContent.includes('Saldo: + zu viel gezahlt'));
  } catch (e) { t('forecast: E1', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/tariff.js`);
    await new Promise(r => setTimeout(r, 600));
    // v2.13.0 (Review UI-27) — Spaltenerklärungen sichtbar statt nur im Tooltip
    t('tariff: keine Erklärung nur im Tooltip', !view.querySelector('th[title]'));
    // v3.15.0 (Sichtung E84) — „Kostenverlauf im Vergleichszeitraum“ mit Tabelle: je Monat eine Zeile, je Tarif eine Spalte
    const sc = (global.Chart.instances || []).filter(i => i.canvas?.id === 't-switch-chart' && !i.destroyed).pop();
    const sw = view.querySelector('#t-switch-chart')?.closest('.card')?.querySelector('[data-fold="chart-data"]');
    t('tariff: Kostenverlauf mit Datentabelle', !!sc && !!sw && sw.querySelectorAll('tbody tr').length === sc.config.data.labels.length
      && sw.querySelectorAll('thead th').length === sc.config.data.datasets.length + 1,
      sw ? `${sw.querySelectorAll('tbody tr').length} Zeilen, ${sw.querySelectorAll('thead th').length} Spalten` : 'kein Diagramm/keine Tabelle');
  } catch (e) { t('tariff: E1', false, e.message); }

  // ── 17. v2.15.0 — Diagramme, die stimmen (F1) ──
  const chartOn = (id) => (global.Chart.instances || []).filter(i => i.canvas?.id === id && !i.destroyed);
  try {
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas']);
    await new Promise(r => setTimeout(r, 700));
    const [mc] = chartOn('month-chart');
    // v2.16.0 — vorn steht das Vorjahr; das laufende Jahr trägt Farben als Funktion
    // (v3.9.0, L9: das Vorjahr auch, für seine verteilten Monate; daher nach dem Namen)
    const ds = (mc?.config?.data?.datasets || []).find(d => typeof d.backgroundColor === 'function' && !/zum Vergleich|Vorperiode/.test(d.label || ''));
    const months = mc?.config?.data?.labels || [];
    const rows = [...view.querySelectorAll('.table tbody tr')];
    const partialRow = rows.find(r => /^\d+ \/ \d+$/.test(r.children[1]?.textContent.trim() || ''));
    t('utility(gas): Monatschart eingetragen, Farbe als Funktion (folgt dem Theme)', !!mc && typeof ds?.borderColor === 'function' && typeof ds?.backgroundColor === 'function');
    const pIdx = months.length - 1;
    const fullBg = ds?.backgroundColor?.({ dataIndex: 0 }) || '', partBg = ds?.backgroundColor?.({ dataIndex: pIdx }) || '';
    // v3.7.0 (#37) — ist der Teilmonat zugleich verteilt (Schaufenster: Lücke Ende Januar bis Mitte März), ist er schraffiert
    t('utility(gas): Teilmonat blass (verteilt: schraffiert), volle Monate kräftig', /0\.(12|2)\)$/.test(partBg) && /0\.35\)$/.test(fullBg), `${fullBg} | ${partBg}`);
    const footer = mc?.config?.options?.plugins?.tooltip?.callbacks?.footer?.([{ dataIndex: pIdx }]) || '';
    t('utility(gas): Tooltip nennt die erfassten Tage', /Teilmonat: 14 von 31 Tagen/.test(footer), footer);
    t('utility(gas): Teilmonat in der Tabelle „14 / 31“ und erklärt', !!partialRow && partialRow.classList.contains('is-partial')
      && /nur teilweise erfasst/.test(view.textContent) && !!view.querySelector('.fussnote'));
    t('utility(gas): Kurzbeschreibung mit Summe und Monaten', /^Balkendiagramm: Gas 2026 je Monat, zusammen .+ am meisten im .+ am wenigsten im /.test(view.querySelector('#month-chart')?.getAttribute('aria-label') || ''),
      view.querySelector('#month-chart')?.getAttribute('aria-label'));
    const banner = view.querySelector('.infobox')?.textContent || '';
    t('utility(gas): Trend gegen das Vorjahr statt „3-Monats-Trend“', /gegenüber Vorjahr/.test(banner) && !/3-Monats-Trend/.test(banner), banner.replace(/\s+/g, ' ').trim().slice(0, 120));
    // Witterungsbereinigt heißt Heizmodell (`heat_adjusted`, v2.8.0) — das Altfeld
    // `weather_adjusted` skaliert auch das Warmwasser und bleibt nur für die API
    const { api: apiMod } = await import(`${ROOT}/api.js`);
    const cd = await import(`${ROOT}/lib/chart-data.js`);
    const gasMeters = await apiMod.meters('gas');
    const cons = await apiMod.meterConsumption('gas', gasMeters[0].id);
    const want = cd.yoyTrend(cons.monthly || [], 'kwh', { months: 3, adjustedKey: 'heat_adjusted' });
    const wantTxt = want ? new Intl.NumberFormat('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(Math.abs(want.pct)) + ' %' : '';
    t('utility(gas): Trend aus dem Heizmodell (heat_adjusted)', !!want && want.adjusted && banner.includes(wantTxt), `${wantTxt} in „${banner.replace(/\s+/g, ' ').trim().slice(0, 140)}“`);
    t('utility(gas): Jahres-Pille mit aria-pressed', view.querySelector('.year-pills .pill.active')?.getAttribute('aria-pressed') === 'true'
      && view.querySelectorAll('.year-pills .pill[aria-pressed="false"]').length >= 1);
  } catch (e) { t('utility(gas): F1', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams('year=2025') });
    await new Promise(r => setTimeout(r, 700));
    t('utility(gas): Direktlink ?year=2025 wählt das Jahr', view.querySelector('.year-pills .pill.active')?.textContent.trim() === '2025');
    t('utility(gas): Auswahl steht in der Adresse', /[?&]year=2025/.test(global.window.location.hash), global.window.location.hash);
  } catch (e) { t('utility(gas): Direktlink', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/dashboard.js`);
    await new Promise(r => setTimeout(r, 700));
    // v3.15.0 (Feinschliff fs3, A5-09) — der Zeitraum, den die Mehrheit der Kacheln teilt, steht einmal über der Reihe; in
    // einer Kachel steht nur ein eigener, abweichender. Jede Kachel hat damit genau einen Zeitraum. (Die Daten hier: die
    // Arten enden an verschiedenen Tagen, also ohne Satz über der Reihe; mit Satz prüft es der Block „Feinschliff fs3“.)
    const tilesWin = view.querySelector('[data-role="tiles-window"]');
    const tiles = [...view.querySelectorAll('.art-kachel')];
    const ownWin = tiles.map(k => k.querySelector('.dash-window')).filter(Boolean);
    const shared = tiles.length - ownWin.length;
    t('dashboard: jede Karte nennt ihren Zeitraum, ein gemeinsamer nur einmal über der Reihe', tiles.length >= 2
      && view.querySelectorAll('[data-role="tiles-window"]').length <= 1
      && [tilesWin, ...ownWin].filter(Boolean).every(p => /^Zeitraum: /.test(p.textContent))
      && (tilesWin ? shared * 2 > tiles.length && ownWin.every(p => p.textContent !== tilesWin.textContent) : shared === 0),
    `${tiles.length} Kacheln, eigene ${ownWin.length}, Kopf „${tilesWin?.textContent || ''}“`);
    const [dc] = chartOn('dash-chart');
    t('dashboard: Verlauf mit Theme-Farben und Datentabelle', !!dc && typeof dc.config.data.datasets[0]?.borderColor === 'function'
      && view.querySelectorAll('[data-role="chart-extra"] [data-fold="chart-data"] tbody tr').length > 0);
    t('dashboard: Trend nennt denselben Zeitraum ein Jahr zuvor', [...view.querySelectorAll('.kpi__trend')].every(s => /ein Jahr zuvor/.test(s.getAttribute('aria-label') || '')));
  } catch (e) { t('dashboard: F1', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/analysis.js`, ['strom']);
    await new Promise(r => setTimeout(r, 700));
    const sel = view.querySelector('#util-select');
    if (sel && sel.value !== 'strom' && [...sel.options].some(o => o.value === 'strom')) {
      sel.value = 'strom'; sel.dispatchEvent(new global.window.Event('change'));
      await new Promise(r => setTimeout(r, 800));
    }
    t('analyse(strom): Saisonprofil heißt Balken-, Jahresvergleich Liniendiagramm (bis v2.14 vertauscht)',
      /^Balkendiagramm/.test(view.querySelector('#ch-seasonal')?.getAttribute('aria-label') || '')
        && /^Liniendiagramm/.test(view.querySelector('#ch-years')?.getAttribute('aria-label') || ''));
    const [yc] = chartOn('ch-years');
    const dashes = (yc?.config?.data?.datasets || []).map(d => JSON.stringify(d.borderDash));
    t('analyse(strom): Jahre unterscheiden sich nicht nur in der Farbe', dashes.length < 2 || new Set(dashes).size === dashes.length, dashes.join(' '));
    t('analyse(strom): Saison und Jahre als Tabelle', !!view.querySelector('[data-role="seasonal-data"] [data-fold="chart-data"]')
      && !!view.querySelector('[data-role="years-data"] [data-fold="chart-data"]'));
  } catch (e) { t('analyse(strom): F1', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/temperatures.js`);
    await new Promise(r => setTimeout(r, 400));
    const [tc] = chartOn('temp-chart');
    const labels = (tc?.config?.data?.datasets || []).map(d => d.label);
    t('temperatures: Reihen übersetzt (bis v2.14 fest „Max/ø/Min“)', [...labels].sort().join() === 'Maximum,Minimum,Mittel', labels.join());
    t('temperatures: Monatswerte als Tabelle', view.querySelectorAll('[data-role="temp-chart-data"] tbody tr').length > 0);
  } catch (e) { t('temperatures: F1', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/forecast.js`);
    await new Promise(r => setTimeout(r, 700));
    view.querySelector('#btn-go')?.click();
    view.querySelector('#btn-go')?.click();
    await new Promise(r => setTimeout(r, 900));
    t('forecast: zwei schnelle Läufe, ein Chart', chartOn('fc-chart').length === 1, `${chartOn('fc-chart').length} offen`);
    t('forecast: Verlauf und Prognose als Tabelle', view.querySelectorAll('[data-role="fc-chart-data"] tbody tr').length > 0);
    t('forecast: Kurzbeschreibung mit Zeitraum', /^Liniendiagramm: Verbrauch .+ und Prognose bis /.test(view.querySelector('#fc-chart')?.getAttribute('aria-label') || ''));
  } catch (e) { t('forecast: F1', false, e.message); }

  // ── 18. v2.16.0 — Was die Rechnung weiß (F2) ──
  try {
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas']);
    await new Promise(r => setTimeout(r, 900));
    // v3.12.0 (M4) — der Saldo steht in seiner Sicht und wird gezeichnet, wenn sie zu sehen ist
    t('utility(gas): vor dem Umschalten kein Saldo-Diagramm', chartOn('balance-chart').length === 0);
    view.querySelector('[data-sicht-btn="balance"]')?.click();
    const [bc] = chartOn('balance-chart');
    const bds = bc?.config?.data?.datasets || [];
    t('utility(gas): Saldo-Verlauf mit Kosten und Bezahltem', bds.length === 2 && bds.every(d => d.data.length >= 2)
      && !!view.querySelector('.balance-path [data-fold="chart-data"] tbody tr') && /am Ende .*(zu viel|fehlen)/.test(view.querySelector('#balance-chart')?.getAttribute('aria-label') || ''),
      view.querySelector('#balance-chart')?.getAttribute('aria-label'));
    const [mc] = chartOn('month-chart');
    // v3.15.0 (Sichtung E84) — unter dem Monatsdiagramm dieselben Reihen als Tabelle (Vorjahr, Jahr, Temperatur),
    // im Aufklapper der App und zu; die Zahl rechts nennt die Zeilen
    {
      const fold = view.querySelector('#month-chart')?.closest('.card')?.querySelector('[data-fold="chart-data"]');
      const rows = fold ? [...fold.querySelectorAll('tbody tr')] : [];
      const heads = fold ? [...fold.querySelectorAll('thead th')].map(th => th.textContent) : [];
      const mds2 = mc?.config?.data?.datasets || [];
      const mainDs = mds2.find(d => d.type === 'bar' && d.order === 3);
      const shownIdx = mainDs ? mainDs.data.findIndex(v => v != null) : -1;
      const cellOf = (i, col) => rows[i]?.children[col]?.textContent || '';
      t('utility(gas): Monatsdiagramm mit Datentabelle aus denselben Reihen', !!fold && !fold.classList.contains('fold--open')
        && rows.length === (mc?.config?.data?.labels || []).length && heads.length === mds2.length + 1
        && heads.slice(1).every((h, i) => h.startsWith(mds2[i].label))
        && shownIdx >= 0 && cellOf(shownIdx, heads.indexOf(mainDs.label)).replace(/\s.*$/, '') === new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 }).format(mainDs.data[shownIdx])
        && new RegExp(`^${rows.length} Zeilen$`).test(fold.querySelector('[data-role="fold-count"]')?.textContent || ''),
        `${heads.join('|')} · ${rows.length} Zeilen · ${shownIdx >= 0 ? cellOf(shownIdx, heads.indexOf(mainDs?.label)) : '–'}`);
    }
    const mds = mc?.config?.data?.datasets || [];
    t('utility(gas): Vorjahr im Monatschart, links (order)', /zum Vergleich/.test(mds[0]?.label || '') && mds[0].order < (mds.find(d => typeof d.backgroundColor === 'function' && !/zum Vergleich|Vorperiode/.test(d.label || ''))?.order ?? 0),
      mds.map(d => `${d.label}:${d.order}`).join(' | '));
    t('utility(gas): Monatstabelle mit Spalte „bereinigt“', [...view.querySelectorAll('.table thead th')].some(th => /bereinigt/.test(th.textContent)));
    // v3.9.0 (L6) — ein Saldo für „jetzt“: Die Gesamtzeile der Spalte „Saldo (kum.)“ ist ihr letzter Wert
    // (bis v3.8 der Jahressaldo neben einer Summe ab Vertragsbeginn), und die Kachel nennt denselben Betrag
    const mt = [...view.querySelectorAll('.table')].find(tb => tb.querySelector('tfoot') && [...tb.querySelectorAll('thead th')].some(th => /kum/.test(th.textContent)));
    const cumIdx = mt ? [...mt.querySelectorAll('thead th')].findIndex(th => /kum/.test(th.textContent)) : -1;
    const cumCells = mt ? [...mt.querySelectorAll('tbody tr')].map(r => r.children[cumIdx]?.textContent.trim()).filter(v => v && v !== '–') : [];
    const cumTotal = mt?.querySelector('tfoot tr')?.children[cumIdx]?.textContent.trim();
    const num = (s) => Number(String(s || '').replace(/[^\d,.-]/g, '').replace(/\./g, '').replace(',', '.'));
    const kpiBal = [...view.querySelectorAll('.kpi__sub')].map(k => k.textContent).find(s => /Saldo/.test(s)) || '';
    t('utility(gas): Saldo (kum.) — Gesamtzeile = letzte Zeile = Kachel', !!mt && cumCells.length > 0 && cumTotal === cumCells[cumCells.length - 1]
      && Math.abs(Math.abs(num(cumTotal)) - Math.abs(num(kpiBal.replace(/Saldo:?/, '')))) < 0.011,
      `${cumCells.slice(-1)[0]} | ${cumTotal} | ${kpiBal.replace(/\s+/g, ' ').trim()}`);
    const btn = view.querySelector('[data-chart-mode="adjusted"]');
    btn?.click();
    await new Promise(r => setTimeout(r, 200));
    const [mc2] = chartOn('month-chart');
    const labels2 = (mc2?.config?.data?.datasets || []).map(d => d.label);
    t('utility(gas): Umschalter „Witterungsbereinigt“ zeichnet bereinigt, ohne Temperatur', !!btn && btn.getAttribute('aria-pressed') === 'true'
      && labels2.some(l => /witterungsbereinigt/.test(l)) && !labels2.some(l => /Temperatur/.test(l))
      && /Normaljahr/.test(view.querySelector('[data-role="month-fussnote"]')?.textContent || ''), labels2.join(' | '));
    const adjVals = (mc2?.config?.data?.datasets || []).find(d => /witterungsbereinigt/.test(d.label))?.data || [];
    const { api: apiMod } = await import(`${ROOT}/api.js`);
    const gm = await apiMod.meters('gas');
    const cons = await apiMod.meterConsumption('gas', gm[0].id);
    const yr = Math.max(...(cons.monthly || []).map(m => m.year));
    const want = (cons.monthly || []).filter(m => m.year === yr).map(m => m.heat_adjusted ?? null);
    t('utility(gas): bereinigt heißt heat_adjusted (Heizmodell), nicht das Altfeld', JSON.stringify(adjVals) === JSON.stringify(want), `${JSON.stringify(adjVals)} vs ${JSON.stringify(want)}`);
  } catch (e) { t('utility(gas): F2', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['strom']);
    await new Promise(r => setTimeout(r, 700));
    t('utility(strom): keine Bereinigung ohne Heizbezug', !view.querySelector('[data-chart-mode]')
      && ![...view.querySelectorAll('.table thead th')].some(th => /bereinigt/.test(th.textContent)));
  } catch (e) { t('utility(strom): F2', false, e.message); }

  // ── v3.15.0 (#92) — Vergleichsjahr im Monatschart: Auswahl „Vergleich mit“ (ab Erfahren), festes Jahr, je Tab
  //    gemerkt, gemessen und witterungsbereinigt (mit Hinweis, wenn das Vergleichsjahr dort keine Werte hat), im
  //    Abrechnungsjahr die Perioden. Der Umschalter „Gemessen | Witterungsbereinigt“ zeichnet denselben Vergleich ──
  try {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const cy = await import(`${ROOT}/lib/compare-year.js`);
    const { STORAGE_PREFIXES } = await import(`${ROOT}/lib/demo-mode.js`);
    const Y = [2023, 2024, 2025, 2026];
    t('vergleichsjahr: Vorgabe Vorjahr; gewählt gilt nur ein anderes Jahr mit Werten (nicht das gezeigte, nicht das Vorjahr)',
      JSON.stringify([cy.compareYearChoice(Y, 2026, null), cy.compareYearChoice(Y, 2026, 2023), cy.compareYearChoice(Y, 2023, 2023),
        cy.compareYearChoice(Y, 2026, 2025), cy.compareYearChoice(Y, 2026, 2019), cy.compareYearChoice(Y, 2025, 2026)])
      === JSON.stringify([{ year: 2025, isDefault: true }, { year: 2023, isDefault: false }, { year: 2022, isDefault: true },
        { year: 2025, isDefault: true }, { year: 2025, isDefault: true }, { year: 2026, isDefault: false }]));
    t('vergleichsjahr: Auswahl ohne gezeigtes Jahr, Vorjahr zuerst, dann das jüngste; ohne weiteres Jahr nichts zu wählen',
      JSON.stringify(cy.compareYearOptions([2023, 2024, 2025, 2026, 2026], 2026)) === JSON.stringify([{ value: '', year: 2025 }, { value: '2024', year: 2024 }, { value: '2023', year: 2023 }])
      && cy.compareYearOptions([2025, 2026], 2026).length === 0 && JSON.stringify(cy.compareYearOptions([2024, 2026], 2026)) === JSON.stringify([{ value: '', year: 2025 }, { value: '2024', year: 2024 }]));
    const P = ['2022-09-01', '2023-09-01', '2024-09-01', '2025-09-01'].map(from => ({ from }));
    const pc = (i, chosen) => { const r = cy.comparePeriodChoice(P, P[i], chosen); return [r.period?.from ?? null, r.isDefault]; };
    t('vergleichsjahr: Abrechnungsjahr — Vorgabe die Periode davor, gewählt eine andere, Unbekanntes gilt nicht',
      JSON.stringify([pc(3, null), pc(3, '2022-09-01'), pc(3, '2025-09-01'), pc(3, '2024-09-01'), pc(0, null), pc(3, '1999-01-01')])
      === JSON.stringify([['2024-09-01', true], ['2022-09-01', false], ['2024-09-01', true], ['2024-09-01', true], [null, true], ['2024-09-01', true]]));
    t('vergleichsjahr: Abrechnungsjahr — Auswahl Vorperiode zuerst, dann die jüngste; ohne weitere nichts zu wählen',
      JSON.stringify(cy.comparePeriodOptions(P, P[3]).map(o => [o.value, o.period?.from ?? null])) === JSON.stringify([['', '2024-09-01'], ['2023-09-01', '2023-09-01'], ['2022-09-01', '2022-09-01']])
      && cy.comparePeriodOptions(P.slice(2), P[3]).length === 0);
    const shown = [{ month: 1 }, { month: 2 }];
    t('vergleichsjahr: Hinweis „keine bereinigten Werte“ nur, wenn das Vergleichsjahr in den gezeigten Monaten keinen hat',
      JSON.stringify([cy.adjustedMissing([{ month: 1, heat_adjusted: null }, { month: 8, heat_adjusted: 512.3 }], shown),
        cy.adjustedMissing([{ month: 1, heat_adjusted: null }, { month: 2, heat_adjusted: 0 }], shown),
        cy.adjustedMissing([{ month: 8, heat_adjusted: 512.3 }], [{ month: 8 }]), cy.adjustedMissing([], shown),
        cy.adjustedMissing([{ month: 3, heat_adjusted: null }], shown),
        cy.adjustedMissing([{ slot: 1, month: 9, heat_adjusted: null }], [{ slot: 1, month: 9 }])]) === '[true,false,false,false,false,true]');
    const mem = new Map();
    const store = { getItem: k => mem.get(k) ?? null, setItem: (k, v) => mem.set(k, String(v)), removeItem: k => mem.delete(k) };
    cy.storeCompare('gas', 'calendar', 2019, store);
    cy.storeCompare('gas', 'billing', '2022-09-01', store);
    cy.storeCompare('strom', 'calendar', 2020, store);
    const kept = [cy.storedCompare('gas', 'calendar', store), cy.storedCompare('gas', 'billing', store), cy.storedCompare('strom', 'calendar', store)];
    cy.storeCompare('gas', 'calendar', null, store);
    const afterReset = [cy.storedCompare('gas', 'calendar', store), cy.storedCompare('gas', 'billing', store)];
    mem.set(cy.COMPARE_KEY, JSON.stringify({ wasser: { calendar: '2019', billing: 7 } }));
    t('vergleichsjahr: je Verbrauchsart und Jahresart gemerkt, Vorgabe entfernt die Wahl, Unbrauchbares gilt nicht, die Demo räumt den Schlüssel ab',
      JSON.stringify(kept) === '[2019,"2022-09-01",2020]' && JSON.stringify(afterReset) === '[null,"2022-09-01"]'
      && cy.storedCompare('wasser', 'calendar', store) === null && cy.storedCompare('wasser', 'billing', store) === null
      && STORAGE_PREFIXES.some(p => cy.COMPARE_KEY.startsWith(p)), JSON.stringify([kept, afterReset]));

    // Ansicht Gas, Kalenderjahr, gegen die Monatswerte vom Server
    const bpm = await import(`${ROOT}/lib/billing-period.js`);
    const lev = await import(`${ROOT}/lib/levels.js`);
    // die Wahl „Kalender- oder Abrechnungsjahr“ steht im localStorage des Fensters (wie oben bei „Zuständig“)
    try { globalThis.localStorage.setItem('et-probe', '1'); globalThis.localStorage.removeItem('et-probe'); }
    catch { Object.defineProperty(global, 'localStorage', { value: global.window.localStorage, configurable: true, writable: true }); }
    const modeBefore = bpm.periodMode();
    const levelBefore = lev.currentLevel();
    bpm.setPeriodMode('calendar');
    lev.applyLevel('expert');
    const { api: apiC } = await import(`${ROOT}/api.js`);
    const gm = (await apiC.meters('gas'))[0];
    const cons = await apiC.meterConsumption('gas', gm.id);
    const monthly = cons.monthly || [];
    const years = [...new Set(monthly.map(m => m.year))].sort((a, b) => a - b);
    const latest = years[years.length - 1];
    const full = latest - 1;
    const row = (y, month) => monthly.find(m => m.year === y && m.month === month);
    const monthsOf = (y) => monthly.filter(m => m.year === y).map(m => m.month);
    // Werte des Vergleichsjahrs an den Monaten des gezeigten Jahres
    const want = (shown, cmp, key) => monthsOf(shown).map(mo => row(cmp, mo)?.[key] ?? null);
    const adjIn = (y, months) => months.some(mo => row(y, mo)?.heat_adjusted != null);
    const cmpDs = () => (chartOn('month-chart').at(-1)?.config?.data?.datasets || []).find(d => /zum Vergleich|Vorperiode/.test(d.label || '')) || null;
    const alt = (v) => v.querySelector('#month-chart')?.getAttribute('aria-label') || '';
    const note = (v) => v.querySelector('[data-role="month-fussnote"]')?.textContent || '';
    const pickYear = (v, y) => { const s = v.querySelector('[data-role="compare-year"]'); s.value = String(y); s.dispatchEvent(new global.window.Event('change', { bubbles: true })); };
    const fresh = async (v, query = '') => {
      const mod = await import(`${ROOT}/views/utility.js?r=${Date.now()}${Math.random()}`);
      await mod.render(v, ['gas'], { query: new URLSearchParams(query) });
      await sleep(900);
    };
    // vor der Zäsur der Beispieldaten: ein Jahr ganz ohne bereinigte Werte; daneben eines, das sie erst später im Jahr hat
    const old = years.find(y => y < full && !monthly.some(m => m.year === y && m.heat_adjusted != null));
    const partial = years.find(y => y < full && monthly.some(m => m.year === y && m.heat_adjusted != null) && !adjIn(y, monthsOf(latest)));
    if (years.length < 3 || !old || !monthsOf(full).length || !adjIn(latest, monthsOf(full))) {
      throw new Error(`Beispieldaten Gas passen nicht zum Test: Jahre ${years.join(',')}, ohne Bereinigung ${old}`);
    }

    let { view } = await renderView(`${ROOT}/views/utility.js`, ['gas']);
    await sleep(900);
    let sel = view.querySelector('[data-role="compare-year"]');
    const opts = [...(sel?.options || [])].map(o => [o.value, o.textContent.trim()]);
    t('vergleichsjahr(gas): „Vergleich mit“ ab Erfahren, Vorjahr vorgewählt, dann die übrigen Jahre, das jüngste zuerst',
      !!sel && sel.closest('[data-min-level]')?.getAttribute('data-min-level') === 'advanced' && sel.value === ''
      && /Vergleich mit/.test(sel.closest('label')?.textContent || '') && opts[0]?.[1] === `Vorjahr (${full})`
      && JSON.stringify(opts.slice(1).map(o => o[0])) === JSON.stringify(years.filter(y => y < full).reverse().map(String)), JSON.stringify(opts));
    t('vergleichsjahr(gas): Vorgabe wie bisher das Vorjahr', cmpDs()?.label === `${full} zum Vergleich`
      && JSON.stringify(cmpDs()?.data) === JSON.stringify(want(latest, full, 'kwh')), cmpDs()?.label);

    // ein älteres Jahr: gemessen mit seinen Werten; bereinigt hat es keine (vor der Zäsur) → Hinweis, kein Vergleich
    pickYear(view, old);
    await sleep(50);
    t('vergleichsjahr(gas): gewähltes Jahr links im Diagramm, mit seinen Monatswerten, in der Kurzbeschreibung',
      cmpDs()?.label === `${old} zum Vergleich` && JSON.stringify(cmpDs()?.data) === JSON.stringify(want(latest, old, 'kwh'))
      && cmpDs()?.order < 3 && alt(view).includes(`Zum Vergleich ${old}:`), `${cmpDs()?.label} · ${alt(view).slice(-90)}`);
    view.querySelector('[data-chart-mode="adjusted"]')?.click();
    await sleep(50);
    t('vergleichsjahr(gas): bereinigt, Vergleichsjahr ohne bereinigte Werte → Hinweis mit dem Jahr, keine Vergleichssäulen',
      note(view).includes(`Für ${old} gibt es in diesen Monaten keine witterungsbereinigten Werte`) && !cmpDs(), note(view));
    view.querySelector('[data-chart-mode="measured"]')?.click();
    await sleep(50);
    t('vergleichsjahr(gas): zurück auf gemessen — ohne Hinweis, wieder mit dem gewählten Jahr',
      !/keine witterungsbereinigten/.test(note(view)) && cmpDs()?.label === `${old} zum Vergleich`);

    // derselbe Tab, Seite neu (neues Modul, dieselbe Sitzung): die Wahl bleibt
    await fresh(view);
    t('vergleichsjahr(gas): nach dem Neuladen im selben Tab noch gewählt', view.querySelector('[data-role="compare-year"]')?.value === String(old)
      && cmpDs()?.label === `${old} zum Vergleich`, cmpDs()?.label);
    // festes Jahr: ein anderes gezeigtes Jahr vergleicht weiter mit dem gewählten
    await fresh(view, `year=${full}`);
    t('vergleichsjahr(gas): festes Jahr — ein anderes gezeigtes Jahr vergleicht weiter mit dem gewählten', cmpDs()?.label === `${old} zum Vergleich`, cmpDs()?.label);
    // ein späteres Jahr als Vergleich, gemessen und bereinigt (mit dessen Werten, heat_adjusted)
    pickYear(view, latest);
    await sleep(50);
    t('vergleichsjahr(gas): auch ein späteres Jahr, gemessen mit seinen Werten', cmpDs()?.label === `${latest} zum Vergleich`
      && JSON.stringify(cmpDs()?.data) === JSON.stringify(want(full, latest, 'kwh')), JSON.stringify(cmpDs()?.data));
    view.querySelector('[data-chart-mode="adjusted"]')?.click();
    await sleep(50);
    t('vergleichsjahr(gas): „Witterungsbereinigt“ behält das gewählte Jahr, mit dessen bereinigten Werten, ohne Hinweis',
      cmpDs()?.label === `${latest} zum Vergleich` && JSON.stringify(cmpDs()?.data) === JSON.stringify(want(full, latest, 'heat_adjusted'))
      && !/keine witterungsbereinigten/.test(note(view)), JSON.stringify(cmpDs()?.data));
    // ist das gezeigte Jahr das gewählte, gilt dort das Vorjahr
    await fresh(view);
    t('vergleichsjahr(gas): ist das gezeigte Jahr das gewählte, gilt das Vorjahr', view.querySelector('[data-role="compare-year"]')?.value === ''
      && cmpDs()?.label === `${full} zum Vergleich`, cmpDs()?.label);
    // ein Jahr mit bereinigten Werten erst nach der Zäsur: in den gezeigten Monaten keine → derselbe Hinweis
    if (partial) {
      pickYear(view, partial);
      view.querySelector('[data-chart-mode="adjusted"]')?.click();
      await sleep(50);
      t('vergleichsjahr(gas): bereinigte Werte nur in anderen Monaten → Hinweis „in diesen Monaten“', !cmpDs()
        && note(view).includes(`Für ${partial} gibt es in diesen Monaten keine witterungsbereinigten Werte`), note(view));
    }
    // Einsteiger: die Auswahl ist ausgeblendet, es gilt das Vorjahr
    pickYear(view, old);
    lev.applyLevel('beginner');
    await fresh(view);
    t('vergleichsjahr(gas): Einsteiger vergleichen mit dem Vorjahr, auch mit gemerkter Wahl', cmpDs()?.label === `${full} zum Vergleich`, cmpDs()?.label);
    lev.applyLevel('expert');

    // Abrechnungsjahr: Perioden statt Jahre. Die gewählte Periode bekommt ihren Namen, die Werte an derselben Stelle (slot)
    bpm.setPeriodMode('billing');
    ({ view } = await renderView(`${ROOT}/views/utility.js`, ['gas']));
    await sleep(900);
    sel = view.querySelector('[data-role="compare-year"]');
    const bOpts = [...(sel?.options || [])].map(o => [o.value, o.textContent.trim()]);
    t('vergleichsjahr(gas, Abrechnungsjahr): Vorperiode vorgewählt, im Diagramm „Vorperiode …“', !!sel && sel.value === '' && /^Vorperiode \(/.test(bOpts[0]?.[1] || '')
      && /^Vorperiode /.test(cmpDs()?.label || ''), `${JSON.stringify(bOpts)} · ${cmpDs()?.label}`);
    const pick = bOpts[bOpts.length - 1];
    const bp = await apiC.billingPeriods('gas', gm.id);
    const bList = (bp?.periods || []).filter(p => (p.months || []).length);
    const shownP = bList[bList.length - 1];
    const pickP = bList.find(p => p.from === pick?.[0]);
    sel.value = pick?.[0] ?? '';
    sel.dispatchEvent(new global.window.Event('change', { bubbles: true }));
    await sleep(50);
    t('vergleichsjahr(gas, Abrechnungsjahr): gewählte Periode „… zum Vergleich“ mit ihren Monaten an derselben Stelle',
      !!pick?.[0] && !!pickP && cmpDs()?.label === `${pick[1]} zum Vergleich`
      && JSON.stringify(cmpDs()?.data) === JSON.stringify((shownP?.months || []).map((m, i) => pickP.months[i]?.kwh ?? null)), `${cmpDs()?.label} · ${JSON.stringify(cmpDs()?.data)}`);
    // v3.15.0 (#92, Paket a12b) — Abrechnungsjahr witterungsbereinigt: Die Monate der Perioden tragen `heat_adjusted` vom
    // Server (BillingPeriodService), damit gilt der Umschalter auch hier, ohne eigene Rechnung im Browser. Doku:
    // ansichten.md, doc-claim billing-adjusted. Die gewählte (älteste) Periode liegt vor der Zäsur: bereinigt der Hinweis
    const mainDs = () => (chartOn('month-chart').at(-1)?.config?.data?.datasets || []).find(d => d.order === 3) || null;
    const periodAdj = (shownP?.months || []).some(m => m.heat_adjusted != null);
    const pickAdj = (pickP?.months || []).some(m => m.heat_adjusted != null);
    const adjCol = (v) => [...v.querySelectorAll('[data-sicht="months"] th')].some(th => th.textContent.trim().startsWith('bereinigt'));
    view.querySelector('[data-chart-mode="adjusted"]')?.click();
    await sleep(50);
    t('vergleichsjahr(gas, Abrechnungsjahr): Umschalter „Gemessen | Witterungsbereinigt“, bereinigt die Werte der Periode vom Server, Spalte „bereinigt“',
      periodAdj && !!view.querySelector('[data-chart-mode="adjusted"]') && adjCol(view)
      && JSON.stringify(mainDs()?.data) === JSON.stringify((shownP?.months || []).map(m => m.heat_adjusted ?? null)),
      `bereinigt in den Perioden: ${periodAdj} · ${JSON.stringify(mainDs()?.data)}`);
    t('vergleichsjahr(gas, Abrechnungsjahr): bereinigt gegen eine Periode ohne bereinigte Werte → Hinweis mit ihrem Namen',
      !pickAdj && !cmpDs() && note(view).includes(`Für ${pick?.[1]} gibt es in diesen Monaten keine witterungsbereinigten Werte`), note(view));
    sel = view.querySelector('[data-role="compare-year"]');
    sel.value = '';
    sel.dispatchEvent(new global.window.Event('change', { bubbles: true }));
    await sleep(50);
    const prevP = bList[bList.length - 2];
    t('vergleichsjahr(gas, Abrechnungsjahr): bereinigt gegen die Vorperiode mit deren Werten an derselben Stelle',
      /^Vorperiode /.test(cmpDs()?.label || '') && (prevP?.months || []).some(m => m.heat_adjusted != null)
      && JSON.stringify(cmpDs()?.data) === JSON.stringify((shownP?.months || []).map((m, i) => prevP.months[i]?.heat_adjusted ?? null)),
      `${cmpDs()?.label} · ${JSON.stringify(cmpDs()?.data)}`);
    view.querySelector('[data-chart-mode="measured"]')?.click();
    await sleep(50);
    t('vergleichsjahr(gas, Abrechnungsjahr): Vorgabe wieder gewählt → „Vorperiode …“', /^Vorperiode /.test(cmpDs()?.label || ''), cmpDs()?.label);
    // eine Periode ganz vor der Zäsur: keine bereinigten Werte, kein Umschalter, keine Spalte (wie bis v3.14 überall im Abrechnungsjahr)
    const oldP = bList.find(p => p.months.every(m => m.heat_adjusted == null));
    if (!oldP) throw new Error('Beispieldaten Gas: keine Periode ganz vor der Zäsur');
    await fresh(view, `period=${oldP.from}`);
    t('vergleichsjahr(gas, Abrechnungsjahr): Periode ohne bereinigte Werte → kein Umschalter, keine Spalte „bereinigt“',
      !!mainDs() && (mainDs().data || []).length === oldP.months.length && !view.querySelector('[data-chart-mode]') && !adjCol(view),
      `${oldP.from} · ${(mainDs()?.data || []).length} Monate`);
    bpm.setPeriodMode(modeBefore);
    lev.applyLevel(levelBefore);
  } catch (e) { t('vergleichsjahr: #92', false, e.stack || e.message); }

  // ── v3.15.0 (#92, Paket a12b) — Analyse: Jahresvergleich „Gemessen | Witterungsbereinigt“ aus denselben Zeilen
  //    (Kalenderjahr: Monatszeilen, Abrechnungsjahr: Periodenmonate vom Server). Doku: ansichten.md, doc-claim years-adjusted ──
  {
    const bpm = await import(`${ROOT}/lib/billing-period.js`);
    const lev = await import(`${ROOT}/lib/levels.js`);
    const modeBefore = bpm.periodMode();
    const levelBefore = lev.currentLevel();
    try {
      const sleep = (ms) => new Promise(r => setTimeout(r, ms));
      lev.applyLevel('expert');
      bpm.setPeriodMode('calendar');
      const { api: apiA } = await import(`${ROOT}/api.js`);
      const gm = (await apiA.meters('gas'))[0];
      const monthly = (await apiA.meterConsumption('gas', gm.id)).monthly || [];
      const yrs = [...new Set(monthly.map(m => m.year))].sort((a, b) => a - b);
      const withAdj = yrs.filter(y => monthly.some(m => m.year === y && m.heat_adjusted != null));
      const without = yrs.filter(y => !withAdj.includes(y));
      const yearsDs = () => chartOn('ch-years').at(-1)?.config?.data?.datasets || [];
      const open = async (utility) => {
        const { view } = await renderView(`${ROOT}/views/analysis.js`, [utility]);
        await sleep(700);
        const sel = view.querySelector('#util-select');
        if (sel && sel.value !== utility) { sel.value = utility; sel.dispatchEvent(new global.window.Event('change')); await sleep(900); }
        return view;
      };
      let view = await open('gas');
      const btn = (m) => view.querySelector(`[data-years-mode="${m}"]`);
      const yNote = () => view.querySelector('[data-role="years-adjusted-note"]');
      t('analyse(gas, #92): Jahresvergleich mit „Gemessen | Witterungsbereinigt“ ab Erfahren, gemessen vorgewählt, alle Jahre',
        !!btn('adjusted') && btn('measured')?.getAttribute('aria-pressed') === 'true'
        && btn('adjusted').closest('[data-min-level]')?.getAttribute('data-min-level') === 'advanced'
        && JSON.stringify(yearsDs().map(d => d.label)) === JSON.stringify(yrs.map(String)) && yNote()?.hidden === true,
        JSON.stringify(yearsDs().map(d => d.label)));
      btn('adjusted').click();
      await sleep(50);
      const want = (y) => Array.from({ length: 12 }, (_, i) => monthly.find(m => m.year === y && m.month === i + 1)?.heat_adjusted ?? null);
      const ds = yearsDs();
      // genau ein Diagramm auf der Fläche: das alte ist weg (Chart.js verweigert sonst eine zweite Zeichnung auf derselben Fläche)
      const onCanvas = () => (global.Chart.instances || []).filter(i => i.canvas === view.querySelector('#ch-years') && !i.destroyed).length;
      t('analyse(gas, #92): bereinigt die Werte `heat_adjusted` der Monatszeilen; Jahre ohne fehlen und stehen im Satz darunter',
        onCanvas() === 1 && withAdj.length >= 2 && without.length > 0 && JSON.stringify(ds.map(d => d.label)) === JSON.stringify(withAdj.map(String))
        && withAdj.every((y, i) => JSON.stringify(ds[i].data) === JSON.stringify(want(y)))
        && yNote()?.hidden === false && yNote().textContent.includes(`Ohne witterungsbereinigte Werte: ${without.join(', ')}`)
        && btn('adjusted').getAttribute('aria-pressed') === 'true', `${JSON.stringify(ds.map(d => d.label))} · ${yNote()?.textContent}`);
      const [pa, pb] = withAdj.slice(-2);
      const yoyTitle = view.querySelector('[data-role="yoy"] .card__title')?.textContent || '';
      t('analyse(gas, #92): die Tabelle darunter folgt dem Umschalter (die letzten zwei Jahre mit bereinigten Werten, mit dem Satz)',
        yoyTitle.includes(String(pa)) && yoyTitle.includes(String(pb)) && !!view.querySelector('[data-role="yoy"] [data-role="yoy-adjusted"]'), yoyTitle);
      btn('measured').click();
      await sleep(50);
      t('analyse(gas, #92): zurück auf gemessen — alle Jahre, ohne Satz', JSON.stringify(yearsDs().map(d => d.label)) === JSON.stringify(yrs.map(String))
        && yNote()?.hidden === true && !view.querySelector('[data-role="yoy-adjusted"]'));

      // Abrechnungsjahr: die Periodenmonate vom Server, an ihrer Stelle (slot)
      bpm.setPeriodMode('billing');
      view = await open('gas');
      const bList = ((await apiA.billingPeriods('gas', gm.id))?.periods || []).filter(p => (p.months || []).length);
      btn('adjusted')?.click();
      await sleep(50);
      const bds = yearsDs();
      const adjP = bList.filter(p => p.months.some(m => m.heat_adjusted != null));
      t('analyse(gas, Abrechnungsjahr, #92): bereinigt die Periodenmonate vom Server, Perioden ohne bereinigte Werte fehlen',
        adjP.length >= 2 && adjP.length < bList.length && bds.length === adjP.length
        && adjP.every((p, i) => JSON.stringify(bds[i].data.filter(v => v != null)) === JSON.stringify(p.months.map(m => m.heat_adjusted).filter(v => v != null))),
        `${bds.length} von ${bList.length} · ${JSON.stringify(bds.map(d => d.label))}`);
      btn('measured')?.click();

      // Strom: kein Wetterbezug, kein Umschalter
      bpm.setPeriodMode('calendar');
      view = await open('strom');
      t('analyse(strom, #92): ohne Wetterbezug kein Umschalter am Jahresvergleich', !!view.querySelector('#ch-years') && !view.querySelector('[data-years-mode]'));
    } catch (e) { t('analyse: Jahresvergleich bereinigt (#92)', false, e.stack || e.message); }
    finally { bpm.setPeriodMode(modeBefore); lev.applyLevel(levelBefore); }
  }

  // ── v3.15.0 (#93) — Foto nachträglich: „Foto hinzufügen“ an Ständen ohne Foto; gespeichert wird nur das Foto,
  //    die Texterkennung prüft den Stand gegen und ändert ihn nie ──
  try {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const until = async (fn, ms = 3000) => { for (let i = 0; i < ms / 25 && !fn(); i++) await sleep(25); return fn(); };
    const rp = await import(`${ROOT}/components/reading-photo.js`);
    t('foto: Gegenprobe passt unter 1 Einheit Abstand (1 genau passt nicht), ohne Wert keine Aussage',
      JSON.stringify([rp.ocrMatches(12345.6, 12345.6), rp.ocrMatches(12346.59, 12345.6), rp.ocrMatches(12346.6, 12345.6),
        rp.ocrMatches(12344.61, 12345.6), rp.ocrMatches(12344.6, 12345.6), rp.ocrMatches(null, 1), rp.ocrMatches('x', 1)]) === '[true,true,false,true,false,null,null]');
    t('foto: Speichern schickt nur das Foto', JSON.stringify(rp.photoPatch('att_0123456789abcdef')) === '{"attachment_id":"att_0123456789abcdef"}');

    const { api: apiF } = await import(`${ROOT}/api.js`);
    const gm = (await apiF.meters('gas'))[0];
    const jpeg = Buffer.from('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAAMCAgICAgMCAgIDAwMDBAYEBAQEBAgGBgUGCQgKCgkICQkKDA8MCgsOCwkJDRENDg8QEBEQCgwSExIQEw8QEBD/yQALCAABAAEBAREA/8wABgAQEAX/2gAIAQEAAD8A0s8g/9k=', 'base64');
    // ein Stand mit Foto und ein vorgemerkter Stand in der Zukunft: beide ohne Knopf (danach wieder wie vorher)
    const past = (await apiF.readings('gas', gm.id)).filter(r => !r.is_future && !r.attachment_id);
    const withPhoto = past[past.length - 1];
    const att = await apiF.uploadAttachment(new Blob([jpeg], { type: 'image/jpeg' }), 'reading_photo');
    await apiF.updateReading('gas', withPhoto.id, { attachment_id: att.id });
    const later = new Date(Date.now() + 40 * 86400000).toISOString().slice(0, 10);
    const future = await apiF.createReading('gas', { meter_id: gm.id, date: later, counter: Number(withPhoto.counter) + 500, note: '' });
    let stored = [];
    try {
      stored = await apiF.readings('gas', gm.id);
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams('view=readings') });
      await sleep(900);
      const yearSel = view.querySelector('[data-role="list-year"]');
      if (yearSel) { yearSel.value = 'all'; yearSel.dispatchEvent(new global.window.Event('change', { bubbles: true })); await sleep(900); }
      const rows = [...view.querySelectorAll('[data-reading-id]')];
      const byId = new Map(stored.map(r => [r.id, r]));
      const wrong = rows.filter(tr => {
        const r = byId.get(tr.dataset.readingId);
        const has = !!tr.querySelector('[data-action="add-photo"]');
        return !r || has !== (!r.attachment_id && !r.is_future);
      });
      const rowOf = (id) => rows.find(tr => tr.dataset.readingId === id);
      t('foto: „Foto hinzufügen“ genau an Ständen ohne Foto, nicht am Stand mit Foto, nicht am vorgemerkten',
        rows.length > 2 && wrong.length === 0 && !!rowOf(withPhoto.id)?.querySelector('[data-action="view-photo"]')
        && !rowOf(withPhoto.id)?.querySelector('[data-action="add-photo"]') && !!rowOf(future.id) && !rowOf(future.id).querySelector('[data-action="add-photo"]'),
        `${rows.length} Zeilen, falsch: ${wrong.length}`);
    } finally {
      await apiF.updateReading('gas', withPhoto.id, { attachment_id: null }).catch(() => {});
      await apiF.deleteReading('gas', future.id).catch(() => {});
    }
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams('view=readings') });
    await sleep(900);
    const rows = [...view.querySelectorAll('[data-reading-id]')];
    const btn = rows.map(tr => tr.querySelector('[data-action="add-photo"]')).find(Boolean);
    t('foto: Knopf mit Kamera und Namen für Vorleser', btn?.getAttribute('aria-label') === 'Foto hinzufügen' && !!btn.querySelector('svg'));
    btn?.click();
    const modal = () => global.document.querySelector('#modal-root .modal');
    await until(() => modal()?.querySelector('[data-role="photo-file"]'));
    const fileIn = modal()?.querySelector('[data-role="photo-file"]');
    t('foto: Dialog mit Datum im Titel, Auswahl aus Kamera oder Galerie (kein capture), Speichern erst mit Foto',
      /^Foto hinzufügen · \d{2}\.\d{2}\.\d{4}$/.test(modal()?.querySelector('.modal__title')?.textContent || '') && fileIn?.getAttribute('accept') === 'image/*'
      && !fileIn.hasAttribute('capture') && modal()?.querySelector('[data-act="save"]')?.disabled === true
      && /Gespeichert wird nur das Foto/.test(modal()?.textContent || ''), modal()?.querySelector('.modal__title')?.textContent);
    modal()?.querySelector('[data-act="cancel"]')?.click();

    // Ablauf mit erfundener Texterkennung (im Test kein Dienst) und ohne Canvas (Verkleinern ersetzt)
    stored = await apiF.readings('gas', gm.id);
    const real = { upload: apiF.uploadAttachment, ocr: apiF.ocrReading, update: apiF.updateReading };
    let uploads = 0, patches = [];
    apiF.uploadAttachment = (...a) => { uploads++; return real.upload(...a); };
    apiF.updateReading = (u, id, data) => { patches.push([u, id, data]); return real.update(u, id, data); };
    const free = stored.filter(r => !r.attachment_id && !r.is_future).slice(-5);
    const choose = (m) => {
      const input = m.modalEl.querySelector('[data-role="photo-file"]');
      Object.defineProperty(input, 'files', { value: [new File([jpeg], 'zaehler.jpg', { type: 'image/jpeg' })], configurable: true });
      input.dispatchEvent(new global.window.Event('change', { bubbles: true }));
    };
    const readingNow = async (id) => (await apiF.readings('gas', gm.id)).find(r => r.id === id);
    const strip = (r) => { const c = { ...r }; delete c.attachment_id; return c; };
    const linked = [];
    try {
      // passt: erkannt mit 0,4 Abstand → „passt“, Speichern lädt nicht ein zweites Mal hoch, nur das Foto ändert sich
      const r0 = free[0];
      apiF.ocrReading = async () => ({ value: Number(r0.counter) + 0.4 });
      let saved = 0;
      const m0 = rp.openReadingPhotoDialog({ u: { key: 'gas', unit: 'm³' }, reading: r0, ocrOn: true, onSaved: () => saved++, onEdit: () => {}, shrink: async (f) => f });
      choose(m0);
      const check0 = () => m0.modalEl.querySelector('[data-role="photo-check"]')?.textContent || '';
      await until(() => /passt/.test(check0()));
      t('foto: Gegenprobe passt → „Das passt zum gespeicherten Stand.“, kein Knopf zum Bearbeiten',
        /^Erkannt: .+\. Das passt zum gespeicherten Stand\.$/.test(check0()) && m0.modalEl.querySelector('[data-role="photo-mismatch"]')?.hidden === true
        && m0.modalEl.querySelector('[data-act="save"]')?.disabled === false && !!m0.modalEl.querySelector('[data-role="photo-preview"] img')?.getAttribute('src'), check0());
      const before0 = await readingNow(r0.id);
      m0.modalEl.querySelector('[data-act="save"]').click();
      await until(() => !m0.modalEl.isConnected);
      const after0 = await readingNow(r0.id);
      if (after0?.attachment_id) linked.push(r0.id);
      t('foto: Speichern hängt das Foto an, ein Hochladen, sonst bleibt der Stand (Notiz, „geschätzt“, Herkunft)',
        !!after0?.attachment_id && uploads === 1 && saved === 1 && JSON.stringify(strip(after0)) === JSON.stringify(strip(before0))
        && JSON.stringify(patches.at(-1)?.[2]) === JSON.stringify({ attachment_id: after0.attachment_id }), `${uploads} Uploads, ${JSON.stringify(patches.at(-1))}`);

      // weicht ab: Hinweis mit beiden Zahlen, „Foto speichern und Stand bearbeiten“ speichert und öffnet den Dialog
      const r1 = free[1];
      apiF.ocrReading = async () => ({ value: Number(r1.counter) + 5 });
      let edited = null;
      const m1 = rp.openReadingPhotoDialog({ u: { key: 'gas', unit: 'm³' }, reading: r1, ocrOn: true, onSaved: () => {}, onEdit: (fresh) => { edited = fresh; }, shrink: async (f) => f });
      choose(m1);
      const check1 = () => m1.modalEl.querySelector('[data-role="photo-check"]')?.textContent || '';
      await until(() => /Gespeichert ist/.test(check1()));
      t('foto: Gegenprobe weicht ab → beide Zahlen, Knopf „Foto speichern und Stand bearbeiten“',
        /^Erkannt: .+ m³\. Gespeichert ist .+ m³\. Prüf bitte den Stand\./.test(check1()) && m1.modalEl.querySelector('[data-role="photo-mismatch"]')?.hidden === false, check1());
      m1.modalEl.querySelector('[data-act="save-edit"]').click();
      await until(() => !!edited);
      if (edited?.attachment_id) linked.push(r1.id);
      t('foto: „… und Stand bearbeiten“ speichert erst das Foto, dann der Bearbeiten-Dialog mit dem Stand', !!edited?.attachment_id && edited.id === r1.id
        && Number(edited.counter) === Number(r1.counter) && !m1.modalEl.isConnected);

      // ohne Dienst der Texterkennung: keine Gegenprobe, hochgeladen wird erst beim Speichern
      const r2 = free[2];
      apiF.ocrReading = async () => { throw new Error('darf nicht laufen'); };
      const up2 = uploads;
      const m2 = rp.openReadingPhotoDialog({ u: { key: 'gas', unit: 'm³' }, reading: r2, ocrOn: false, shrink: async (f) => f });
      choose(m2);
      await sleep(100);
      t('foto: ohne Texterkennung keine Gegenprobe und noch kein Hochladen', uploads === up2 && (m2.modalEl.querySelector('[data-role="photo-check"]')?.textContent || '') === ''
        && m2.modalEl.querySelector('[data-act="save"]')?.disabled === false);
      m2.modalEl.querySelector('[data-act="save"]').click();
      await until(() => !m2.modalEl.isConnected);
      const after2 = await readingNow(r2.id);
      if (after2?.attachment_id) linked.push(r2.id);
      t('foto: ohne Texterkennung speichert „Foto speichern“ das Foto', !!after2?.attachment_id && uploads === up2 + 1);

      // nichts erkannt: Satz statt Zahl; Abbrechen speichert nichts
      const r3 = free[3];
      apiF.ocrReading = async () => ({ value: null });
      const n3 = patches.length;
      const m3 = rp.openReadingPhotoDialog({ u: { key: 'gas', unit: 'm³' }, reading: r3, ocrOn: true, shrink: async (f) => f });
      choose(m3);
      const check3 = () => m3.modalEl.querySelector('[data-role="photo-check"]')?.textContent || '';
      await until(() => /keinen Stand erkannt/.test(check3()));
      t('foto: nichts erkannt → Hinweis, das Foto lässt sich trotzdem speichern', /Das Foto lässt sich trotzdem speichern/.test(check3()), check3());
      m3.modalEl.querySelector('[data-act="cancel"]').click();
      await sleep(100);
      t('foto: Abbrechen speichert nichts am Stand', patches.length === n3 && !(await readingNow(r3.id))?.attachment_id);

      // ein Bild, das sich nicht lesen lässt: Meldung, Speichern bleibt gesperrt
      const m4 = rp.openReadingPhotoDialog({ u: { key: 'gas', unit: 'm³' }, reading: r3, ocrOn: false, shrink: async () => { throw new Error('decode'); } });
      choose(m4);
      await sleep(100);
      t('foto: unlesbares Bild → Meldung, Speichern gesperrt', m4.modalEl.querySelector('[data-act="save"]')?.disabled === true
        && /lässt sich nicht lesen/.test(global.document.getElementById('toast-stack')?.textContent || ''));
      m4.modalEl.querySelector('[data-act="cancel"]').click();

      // Hochladen misslingt: die Zeile sagt es (nicht weiter „wird hochgeladen …“, keine Meldung der Texterkennung), der
      // Dialog bleibt offen, nichts gespeichert; mit Netz speichert derselbe Knopf
      const r4 = free[4];
      apiF.uploadAttachment = async () => { uploads++; throw new Error('Netz weg'); };
      apiF.ocrReading = async () => { throw new Error('darf nicht laufen'); };
      const m5 = rp.openReadingPhotoDialog({ u: { key: 'gas', unit: 'm³' }, reading: r4, ocrOn: true, shrink: async (f) => f });
      choose(m5);
      const check5 = () => m5.modalEl.querySelector('[data-role="photo-check"]')?.textContent || '';
      await until(() => /hochladen\.$/.test(check5()));
      t('foto: Hochladen für die Gegenprobe misslingt → „Das Foto ließ sich nicht hochladen.“, keine Meldung der Texterkennung',
        check5() === 'Das Foto ließ sich nicht hochladen.', check5());
      const n5 = patches.length;
      m5.modalEl.querySelector('[data-act="save"]').click();
      await sleep(150);
      t('foto: Speichern ohne Netz → dieselbe Zeile statt „Foto wird hochgeladen …“, Dialog offen, nichts gespeichert',
        check5() === 'Das Foto ließ sich nicht hochladen.' && m5.modalEl.isConnected && patches.length === n5, check5());
      apiF.uploadAttachment = (...a) => { uploads++; return real.upload(...a); };
      m5.modalEl.querySelector('[data-act="save"]').click();
      await until(() => !m5.modalEl.isConnected);
      const after4 = await readingNow(r4.id);
      if (after4?.attachment_id) linked.push(r4.id);
      t('foto: … mit Netz speichert derselbe Knopf', !!after4?.attachment_id);

      // Durch die Ansicht mit eingetragener Texterkennung: Knopf in der Zeile → Dialog mit Gegenprobe → „Foto speichern und
      // Stand bearbeiten“ öffnet „Ablesung bearbeiten“ mit dem gespeicherten Stand, die Zeile trägt danach das Foto.
      // Ersetzt sind nur Canvas und Bilddekodierung (JSDOM kann kein Bild verkleinern) und die Antwort der Texterkennung.
      const st = await import(`${ROOT}/state.js`);
      const { formatForInput } = await import(`${ROOT}/lib/format.js`);
      const ocrBefore = (await (await fetch(`${HOST}/api/settings`)).json()).data?.ocr_endpoint ?? '';
      const patchOcr = (v) => fetch(`${HOST}/api/settings`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ocr_endpoint: v }) });
      const bitmapBefore = globalThis.createImageBitmap;
      try {
        await patchOcr('http://192.168.178.20:11434');
        st.invalidateSettings();
        const { view: pv } = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams('view=readings') });
        await sleep(900);
        const allYears = pv.querySelector('[data-role="list-year"]');   // alle Jahre: die Stände oben tragen schon Fotos
        if (allYears) { allYears.value = 'all'; allYears.dispatchEvent(new global.window.Event('change', { bubbles: true })); await sleep(900); }
        const proto = global.window.HTMLCanvasElement.prototype;
        proto.getContext = () => ({ drawImage() {} });
        proto.toBlob = function (cb) { cb(new Blob([jpeg], { type: 'image/jpeg' })); };
        globalThis.createImageBitmap = async () => ({ width: 40, height: 30, close() {} });
        const tr = [...pv.querySelectorAll('[data-reading-id]')].find(x => x.querySelector('[data-action="add-photo"]'));
        const rv = (await apiF.readings('gas', gm.id)).find(r => r.id === tr?.dataset.readingId);
        apiF.ocrReading = async () => ({ value: Number(rv.counter) + 5 });
        tr.querySelector('[data-action="add-photo"]').click();
        await until(() => modal()?.querySelector('[data-role="photo-file"]'));
        choose({ modalEl: modal() });
        const checkV = () => modal()?.querySelector('[data-role="photo-check"]')?.textContent || '';
        await until(() => /Gespeichert ist/.test(checkV()));
        t('foto (Ansicht): mit eingetragener Texterkennung steht die Gegenprobe im Dialog der Zeile, mit Knopf zum Bearbeiten',
          /Gespeichert ist/.test(checkV()) && modal()?.querySelector('[data-role="photo-mismatch"]')?.hidden === false, checkV());
        modal()?.querySelector('[data-act="save-edit"]')?.click();
        await until(() => global.document.querySelector('#modal-root #reading-form'));
        await until(() => pv.querySelector(`[data-reading-id="${rv.id}"] [data-action="view-photo"]`));
        linked.push(rv.id);
        const form = global.document.querySelector('#modal-root #reading-form');
        t('foto (Ansicht): „Foto speichern und Stand bearbeiten“ öffnet „Ablesung bearbeiten“ mit dem gespeicherten Stand, die Zeile trägt das Foto',
          !!form && form.querySelector('input[name="counter"]')?.value === formatForInput(rv.counter)
          && /^Ablesung bearbeiten/.test(form.closest('.modal')?.querySelector('.modal__title')?.textContent || '')
          && !!pv.querySelector(`[data-reading-id="${rv.id}"] [data-action="view-photo"]`), form?.querySelector('input[name="counter"]')?.value);
        global.document.querySelectorAll('#modal-root [data-act="cancel"]').forEach(b => b.click());
      } finally {
        globalThis.createImageBitmap = bitmapBefore;
        await patchOcr(ocrBefore).catch(() => {});
        st.invalidateSettings();
      }
    } finally {
      Object.assign(apiF, { uploadAttachment: real.upload, ocrReading: real.ocr, updateReading: real.update });
      for (const id of linked) await real.update('gas', id, { attachment_id: null }).catch(() => {});
    }
  } catch (e) { t('foto: #93', false, e.stack || e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['pv_erzeugung']);
    await new Promise(r => setTimeout(r, 900));
    const [pc] = chartOn('pv-flow-chart');
    const pds = pc?.config?.data?.datasets || [];
    t('utility(pv_erzeugung): Energiefluss gestapelt mit Netzbezug', pds.length === 3 && pds.filter(d => d.stack === 'pv').length === 2
      && pds.some(d => d.type === 'line') && pc.config.options.scales.y.stacked === true
      && /Monaten mit Daten aller drei Zähler/.test(view.querySelector('#pv-flow-chart')?.getAttribute('aria-label') || ''),
      view.querySelector('#pv-flow-chart')?.getAttribute('aria-label'));
    // Die Teile ergeben das Ganze: erzeugt = selbst genutzt + eingespeist (nur gedeckte Monate)
    const nums = ((view.querySelector('#pv-flow-chart')?.getAttribute('aria-label') || '').match(/[\d.]+(?=\skWh)/g) || []).map(s => Number(s.replace(/\./g, '')));
    t('utility(pv_erzeugung): Kurzbeschreibung — erzeugt = selbst genutzt + eingespeist', nums.length >= 3 && Math.abs(nums[0] - nums[1] - nums[2]) <= 2, nums.join(' | '));
    // v3.4.0 (F1026) — Schaubild Energiefluss aus der echten Antwort: Jahr/Monat,
    // Knöpfe, Grafik aria-hidden; ein Wechsel auf den Monat bleibt im Bild
    const ef = view.querySelector('.ex-energy');
    const efSvg = ef?.querySelector('svg.ef');
    t('utility(pv_erzeugung): Energiefluss mit Zeitraum und Knöpfen', !!efSvg && efSvg.getAttribute('aria-hidden') === 'true'
      && ef.querySelectorAll('.ef-chip[aria-pressed]').length >= 3 && !!ef.querySelector('[data-ef-scope="month"]'),
      ef?.querySelector('.explainer__text')?.textContent);
    ef?.querySelector('[data-ef-scope="month"]')?.click();
    t('utility(pv_erzeugung): Energiefluss auf Monat umgeschaltet', ef?.querySelector('[data-ef-scope="month"]')?.getAttribute('aria-pressed') === 'true'
      && !/^\d{4}/.test(ef.querySelector('.ef-period__label')?.textContent || ''), ef?.querySelector('.ef-period__label')?.textContent);
    // v3.5.0 (F1027) — „Tag“ fragt den Server (energy-flow/days); ohne
    // Viertelstunden des Netzbezugs bleibt er verborgen
    const efDays = await (await fetch(`${HOST}/api/energy-flow/days`)).json();
    const dayBtn = ef?.querySelector('[data-ef-scope="day"]');
    t('utility(pv_erzeugung): „Tag“ nur mit Viertelstunden', !!dayBtn && dayBtn.hidden === !efDays.data?.available,
      `available=${efDays.data?.available}, hidden=${dayBtn?.hidden}`);
  } catch (e) { t('utility(pv_erzeugung): F2', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/dashboard.js`);
    await new Promise(r => setTimeout(r, 900));
    const sparks = [...view.querySelectorAll('canvas[data-spark]')];
    t('dashboard: kleine Vielfache — ein Verlauf je Karte', sparks.length >= 3 && sparks.every(c => chartOn(c.id).length || (global.Chart.instances || []).some(i => i.canvas === c && !i.destroyed)),
      `${sparks.length} Karten`);
    const [tc] = chartOn('dash-chart');
    const tl = (tc?.config?.data?.datasets || []).map(d => d.label);
    t('dashboard: „Energie gesamt“ gestapelt, ohne Wasser und PV', !!tc && tc.config.options.scales.y.stacked === true && tl.length >= 2
      && !tl.some(l => /Wasser|PV/.test(l)) && /Energie gesamt/.test(view.querySelector('#dash-chart')?.closest('.card')?.textContent || ''), tl.join(', '));
    // v3.13.0 (Paket gegenproben) — dieselbe Regel unabhängig von der Sprache: Die Bezeichnungen im Stapel kommen aus
    // den Verbrauchsarten der App, an dieser Stelle englisch („Water“ traf /Wasser/ nicht, die Prüfung oben sah Wasser
    // im Stapel nie). Im Stapel nur Arten mit Verbrauch in kWh, ohne PV; Wasser ist aktiv, sonst sagt die Prüfung nichts.
    {
      const semF2 = await import(`${ROOT}/lib/semantics.js`);
      const usF2 = await (await import(`${ROOT}/state.js`)).activeUtilities();
      const outF2 = usF2.filter(u => semF2.isPv(u) || u.consumption_unit !== 'kWh').map(u => u.label);
      t('dashboard: „Energie gesamt“ ohne Wasser und PV, in jeder Sprache (nur Arten in kWh)', !!tc && tl.length >= 2
        && usF2.some(u => u.key === 'wasser') && !tl.some(l => outF2.includes(l)), `${tl.join(', ')} | außen vor: ${outF2.join(', ')}`);
    }
  } catch (e) { t('dashboard: F2', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/temperatures.js`);
    await new Promise(r => setTimeout(r, 400));
    const [tc] = chartOn('temp-chart');
    const max = (tc?.config?.data?.datasets || []).find(d => d.label === 'Maximum');
    t('temperatures: Spanne Min–Max als Band', !!max && max.fill === '-1');
  } catch (e) { t('temperatures: F2', false, e.message); }

  // ── v3.6.0 (F1030, #33) — Abrechnungsjahr statt Kalenderjahr: Umschalter in
  //    Verbrauchsart, Übersicht und Analyse, gemerkte Wahl, Arten ohne Rechnung
  const patchSettings = (body) => fetch(`${HOST}/api/settings`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  try {
    await patchSettings({ billing_cycle_anchor_gas: '09-01' });
    localStorage.setItem('et-period-mode', 'billing');
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas']);
    await new Promise(r => setTimeout(r, 900));
    t('abrechnungsjahr(gas): Umschalter steht auf Abrechnungsjahr', view.querySelector('.period-mode-bar [data-period-mode="billing"]')?.getAttribute('aria-pressed') === 'true');
    const pills = [...view.querySelectorAll('.period-pills .pill')].map(p => p.textContent.trim());
    t('abrechnungsjahr(gas): Perioden nach dem Stichtag statt Jahren', pills.length >= 2 && pills.some(p => /^\d{4}\/\d{2}/.test(p)) && !view.querySelector('.year-pills:not(.period-pills)'), pills.join(' | '));
    const active = view.querySelector('.period-pills .pill.active')?.textContent.replace('·', '').trim() || '';
    t('abrechnungsjahr(gas): Kennzahlen nennen die Periode', !!active && view.querySelector('.kpi__label')?.textContent.includes(active), active);
    t('abrechnungsjahr(gas): Zeitraum und Grundlage benannt', /nach dem Stichtag/.test(view.querySelector('[data-role="period-meta"]')?.textContent || ''));
    // v3.9.0 (Skeptiker N12) — „gerechnet bis“ nennt den Tag der letzten Ablesung (bis dahin den Tag davor)
    {
      const metaText = view.querySelector('[data-role="period-meta"]')?.textContent || '';
      const m12 = metaText.match(/gerechnet bis zur letzten Ablesung am (\d{2}\.\d{2}\.\d{4})/);
      const lastRd = ((await (await fetch(`${HOST}/api/utility/gas/readings?meter_id=m_gas_main`)).json()).data || []).map(r => r.date).sort().pop();
      const fmtMod12 = await import(`${ROOT}/lib/format.js`);
      t('N12: Abrechnungsjahr — „gerechnet bis zur letzten Ablesung am …“ mit dem Ablesetag', !/gerechnet bis \d/.test(metaText)
        && (!m12 || m12[1] === fmtMod12.fmt.date(lastRd)), `${metaText.slice(0, 160)} | ${lastRd}`);
    }
    // v3.6.0 (abrplus) — gerechnet bis zur letzten Ablesung: ⓘ „Laufendes Jahr“ an der Abschlagskachel
    const advLabel = view.querySelector('[data-role="kpi-advances-label"]');
    // v3.10.0 (#49) — mit Beginn: „Abschläge ‹Periodenbeginn› bis ‹letzte Ablesung›“
    t('abrechnungsjahr(gas): ⓘ „Laufendes Jahr“ an „Abschläge … bis …“', /Abschläge \d{2}\.\d{2}\.\d{4} bis \d{2}\.\d{2}\.\d{4}/.test(advLabel?.textContent || '')
      && !!advLabel?.querySelector('[data-glossary="runningYear"]'), advLabel?.textContent);
    // v3.10.0 (Skeptiker N2) — die Kachel nennt denselben Tag wie „gerechnet bis zur letzten Ablesung am …“ und die Karte
    {
      const meta = (view.querySelector('[data-role="period-meta"]')?.textContent || '').match(/letzten Ablesung am (\d{2}\.\d{2}\.\d{4})/);
      const tileDate = (advLabel?.textContent || '').match(/ bis (\d{2}\.\d{2}\.\d{4})/);
      t('N2: Abrechnungsjahr — Kachel und „gerechnet bis“ nennen denselben Tag', !meta || (!!tileDate && tileDate[1] === meta[1]), `${tileDate?.[1]} | ${meta?.[1]}`);
    }
    const [mc] = chartOn('month-chart');
    const labels = (mc?.config?.data?.datasets || []).map(d => d.label);
    t('abrechnungsjahr(gas): Diagramm vergleicht mit der Vorperiode', labels.some(l => /^Vorperiode /.test(l)), labels.join(', '));
    // v3.6.0 (Paket abrechnung) — „Rechnung prüfen“ folgt der gewählten (abgeschlossenen) Periode
    const gm = (await (await fetch(`${HOST}/api/utility/gas/meters`)).json()).data[0];
    const gp = (await (await fetch(`${HOST}/api/utility/gas/meters/${gm.id}/billing-periods`)).json()).data.periods.filter(p => p.days > 0);
    const gSel = gp[gp.length - 1];
    const gDone = gp.filter(p => p.complete && !p.running);
    const gWant = gSel.complete && !gSel.running ? gSel : gDone[gDone.length - 1];
    const gHref = view.querySelector('a[href^="#/bill-check"]')?.getAttribute('href') || '';
    t('abrechnungsjahr(gas): „Rechnung prüfen“ mit der gewählten bzw. jüngsten abgeschlossenen Periode', !!gWant && gHref.includes(`from=${gWant.from}&until=${gWant.until}`), gHref);
    const older = [...view.querySelectorAll('.period-pills .pill')].find(p => gDone.some(x => x.from === p.dataset.period && x.from !== gWant?.from));
    if (older) {
      older.click();
      await new Promise(r => setTimeout(r, 700));
      const oHref = view.querySelector('a[href^="#/bill-check"]')?.getAttribute('href') || '';
      const o = gDone.find(x => x.from === older.dataset.period);
      t('abrechnungsjahr(gas): eine ältere Periode gewählt → „Rechnung prüfen“ mit ihr', oHref.includes(`from=${o.from}&until=${o.until}`), oHref);
      t('abrechnungsjahr(gas): abgeschlossene Periode ohne ⓘ „Laufendes Jahr“', !view.querySelector('[data-glossary="runningYear"]'));
    }
    let fired = null;
    const onMode = (e) => { fired = e.detail?.mode; };
    global.window.addEventListener('et:periodmode', onMode);
    view.querySelector('.period-mode-bar [data-period-mode="calendar"]')?.click();
    global.window.removeEventListener('et:periodmode', onMode);
    t('abrechnungsjahr: Klick merkt die Wahl je Gerät und zeichnet neu', localStorage.getItem('et-period-mode') === 'calendar' && fired === 'calendar', `${localStorage.getItem('et-period-mode')}/${fired}`);
    localStorage.setItem('et-period-mode', 'billing');
  } catch (e) { t('abrechnungsjahr(gas): F1', false, e.message); }

  // v3.6.0 (abrplus) — Lieferantenwechsel ohne Schlussrechnung: Die Periode endet
  // am Wechsel und sagt es (Schaufenster Gas: anderer Versorger ab 01.01.2025);
  // im Kalenderjahr das ⓘ „Laufendes Jahr“, solange die Kachel „bis …“ rechnet
  try {
    const gm = (await (await fetch(`${HOST}/api/utility/gas/meters`)).json()).data[0];
    const sw = (await (await fetch(`${HOST}/api/utility/gas/meters/${gm.id}/billing-periods`)).json()).data.periods.find(p => p.ends_at_switch && p.source === 'anchor');
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas']);
    await new Promise(r => setTimeout(r, 900));
    view.querySelector(`.period-pills .pill[data-period="${sw?.from}"]`)?.click();
    await new Promise(r => setTimeout(r, 700));
    const meta = view.querySelector('[data-role="period-meta"]')?.textContent || '';
    t('abrechnungsjahr(gas): Periode endet am Lieferantenwechsel und nennt ihn', !!sw && /endet mit dem Lieferantenwechsel/.test(meta), `${sw?.from}…${sw?.until} · ${meta}`);
    localStorage.setItem('et-period-mode', 'calendar');
    const cal = await renderView(`${ROOT}/views/utility.js`, ['gas']);
    await new Promise(r => setTimeout(r, 900));
    const label = cal.view.querySelector('[data-role="kpi-advances-label"]');
    const until = /Abschläge \d{2}\.\d{2}\.\d{4} bis/.test(label?.textContent || '');   // v3.10.0 (#49) — mit Beginn
    t('kalenderjahr(gas): ⓘ „Laufendes Jahr“ genau an „Abschläge … bis …“', !!label && until === !!label.querySelector('[data-glossary="runningYear"]'), label?.textContent);
    localStorage.setItem('et-period-mode', 'billing');
    const oil = await renderView(`${ROOT}/views/utility.js`, ['heizoel']);
    await new Promise(r => setTimeout(r, 700));
    t('heizoel: ohne Abrechnungsjahr kein ⓘ „Laufendes Jahr“', !oil.view.querySelector('[data-glossary="runningYear"]'));
  } catch (e) { t('abrechnungsjahr(gas): Lieferantenwechsel', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['heizoel']);
    await new Promise(r => setTimeout(r, 700));
    t('abrechnungsjahr(heizoel): Kalenderjahr mit kurzem Hinweis', !!view.querySelector('[data-role="calendar-only"]') && !view.querySelector('.period-mode-bar') && !view.querySelector('.period-pills'));
  } catch (e) { t('abrechnungsjahr(heizoel): F1', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/dashboard.js`);
    await new Promise(r => setTimeout(r, 900));
    // v3.15.0 (Feinschliff fs3, A5-09) — teilt Gas den Zeitraum mit einer Nachbarin, steht er über der Reihe
    const gasWin = view.querySelector('.card[data-utility="gas"] .dash-window')?.textContent
      || view.querySelector('[data-role="tiles-window"]')?.textContent || '';
    t('abrechnungsjahr(Übersicht): Umschalter und laufende Periode je Art', !!view.querySelector('.dash-period-mode [data-period-mode="billing"][aria-pressed="true"]')
      && /^Abrechnungsjahr \d{4}\/\d{2}: /.test(gasWin), gasWin);
    // v3.10.0 (GitHub #36) — Beschriftung seit Beginn des Abrechnungsjahrs; Pfeil gegen dieselbe Spanne davor
    // (Gas: Lieferantenwechsel, die Periode davor beginnt in einer anderen Jahreszeit → seit dem Nachtrag zu #36
    // dieselben Kalendertage ein Jahr früher; Strom: Stichtag 01-01 → die Periode davor)
    const de = (iso) => iso.split('-').reverse().join('.');
    const chartData = await import(`${ROOT}/lib/chart-data.js`);
    // v3.13.0 (GitHub #64) — die Balken der Kachel folgen dem Schalter: die Monate der gewählten Periode (Gas ab
    // 01.09.), künftige ohne Balken; die Einspeisung hat kein Abrechnungsjahr und bleibt bei den letzten zwölf Monaten
    {
      const gpG = (await (await fetch(`${HOST}/api/utility/gas/billing-periods`)).json()).data.periods.filter(p => p.days > 0).pop();
      const fmtM = (await import(`${ROOT}/lib/format.js`)).fmt;
      const canvas = view.querySelector('.card[data-utility="gas"] canvas[data-spark="gas"]');
      const inst = (global.Chart.instances || []).find(i => i.canvas === canvas && !i.destroyed);
      const labels = inst?.config?.data?.labels || [];
      const bars = inst?.config?.data?.datasets?.[0]?.data || [];
      const months = [];
      for (let ym = gpG.from.slice(0, 7); ym <= gpG.until.slice(0, 7); ym = chartData.shiftYm(ym, 1)) months.push(ym);
      const now = new Date(), nowYm = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
      t('#64: Übersicht im Abrechnungsjahr — Gas-Balken vom ersten bis zum letzten Monat der Periode', canvas?.dataset.sparkWindow === 'billing'
        && labels.length === months.length && labels[0] === fmtM.month(months[0]) && labels[labels.length - 1] === fmtM.month(months[months.length - 1]), `${gpG.from}–${gpG.until}: ${labels.join(', ')}`);
      t('#64: künftige Monate der Periode ohne Balken', bars.length === months.length && months.every((ym, i) => ym <= nowYm || bars[i] == null), bars.join(','));
      const pv = view.querySelector('canvas[data-spark="pv_einspeisung"]');
      const pvInst = pv && (global.Chart.instances || []).find(i => i.canvas === pv && !i.destroyed);
      t('#64: Einspeisung bleibt bei den letzten zwölf Monaten', !pv || (!pv.dataset.sparkWindow && (pvInst?.config?.data?.labels || []).length <= 12), pv ? String(pvInst?.config?.data?.labels?.length) : 'keine Kachel');
    }
    let compared = 0;
    const basisOf = {};
    // v3.14.0 (Tor, 03.12.) — In den ersten Tagen einer Periode vergleicht die App nicht (BillingPeriodService::
    // SAME_SPAN_MIN_DAYS): Am 02.01.2027 (Zeitreise „heute +30“) hatte Strom einen Tag und keinen Vergleich, der Test
    // erwartete trotzdem „period“ (rot vom 2. bis 13. Januar, auch in der gewöhnlichen CI). Kurz heißt: ohne Vergleich.
    const shortOf = {};
    for (const [u, q] of [['gas', 'kwh'], ['strom', 'kwh']]) {
      const gp = (await (await fetch(`${HOST}/api/utility/${u}/billing-periods`)).json()).data.periods.filter(p => p.days > 0).pop();
      shortOf[u] = gp.as_of !== null && gp.days < SAME_SPAN_MIN_DAYS;
      const card = view.querySelector(`.card[data-utility="${u}"]`);
      // v3.12.0 (M4) — sichtbar kurz, der Zeitraum steht darüber; der lange Name als Tooltip
      const labels = [...card.querySelectorAll('.kpi__label')].map(l => l.getAttribute('title') || '');
      const sofar = gp.as_of < gp.until;
      t(`abrechnungsjahr(Übersicht, #36, ${u}): Kacheln „bisher im Abrechnungsjahr“ statt „letzte 12 Monate“`,
        labels.length === 2 && labels.every(l => sofar ? /\(bisher im Abrechnungsjahr\)$/.test(l) : /\(Abrechnungsjahr\)$/.test(l)), labels.join(' | '));
      const s = gp.prev_same_span;
      const signed = s ? (gp[q] / s[q] - 1) * 100 : null;
      const pct = s ? Math.abs(signed) : null;
      // v3.13.0 — nur der Wert Verbrauch (erster Wert der Kachel): Die Kosten haben ihren eigenen Pfeil. Am 29.02.2028
      // war der Verbrauch gleich (kein Pfeil), die Kosten 1 % niedriger, und die Suche in der ganzen Kachel fand deren Pfeil
      const cons = card.querySelector('.art-kachel__wert');
      // v3.10.0 (Skeptiker M1) — mehr als doppelt bzw. weniger als halb so viel: „Ablesung prüfen“ statt Prozent
      if (s && chartData.trendNeedsCheck(signed)) {
        const chk = cons?.querySelector('[data-role="trend-check"]');
        t(`abrechnungsjahr(Übersicht, #36, ${u}): stark verändert → „Ablesung prüfen“ statt Prozent`, !!chk
          && chk.getAttribute('href') === `#/utility/${u}?view=readings` && !/%/.test(chk.textContent) && !cons.querySelector('.kpi__trend--danger, .kpi__trend--success'),
          `${signed.toFixed(0)} % · ${chk?.outerHTML.slice(0, 120)}`);
        basisOf[u] = s.basis;
        compared++;
        continue;
      }
      const arrow = cons?.querySelector('.kpi__trend[data-trend]');
      if (s && pct >= 0.5) compared++;
      const label = arrow?.getAttribute('aria-label') || '';
      const shown = Number((label.match(/^([\d.]+)\s*%/)?.[1] || 'NaN').replace(/\./g, ''));   // „2.611 %“ (geschütztes Leerzeichen) → 2611
      basisOf[u] = s?.basis ?? null;
      const named = s?.basis === 'calendar'
        ? label.includes(`gegenüber denselben Kalendertagen ein Jahr früher (${de(s.from)} – ${de(s.until)})`)
          && Math.abs(s.days - gp.days) <= 1 && s.from.slice(5) === gp.from.slice(5)   // ±1: der 29. Februar
        : label.includes(`${de(s?.from || '')} – ${de(s?.until || '')} im Abrechnungsjahr davor`) && (s?.days === gp.days || s?.whole);
      t(`abrechnungsjahr(Übersicht, #36, ${u}): Pfeil gegen dieselben Tage (${s?.basis ?? 'ohne'})`,
        s && pct >= 0.5 ? Math.abs(shown - pct) <= 0.5 && named
        : !arrow, `${label || 'kein Pfeil'} · berechnet ${pct?.toFixed(1)} % aus ${gp[q]} gegen ${s?.[q]} · Tage ${gp.days}/${s?.days}`);
    }
    t('abrechnungsjahr(Übersicht, #36): mindestens eine Art mit Vergleich (sonst prüft der Pfeil nichts)',
      compared > 0 || (shortOf.gas && shortOf.strom), `${compared} · kurz ${JSON.stringify(shortOf)}`);
    // Nachtrag #36 — Gas wechselt in den Beispieldaten mitten im Jahr den Lieferanten: Pfeil gegen dieselben Kalendertage
    const basisAs = (u, want) => shortOf[u] ? basisOf[u] === null : basisOf[u] === want;
    t('abrechnungsjahr(Übersicht, #36): Gas nach dem Lieferantenwechsel gegen dieselben Kalendertage ein Jahr früher, Strom gegen die Periode davor',
      basisAs('gas', 'calendar') && basisAs('strom', 'period'), `${JSON.stringify(basisOf)} · kurz ${JSON.stringify(shortOf)}`);
    // v3.10.0 (#36) — am Ort neu gezeichnet: fertig erst, wenn auch das Nachgeladene steht (kein „Lädt …“ nach dem Tausch)
    const ip = await renderView(`${ROOT}/views/dashboard.js`, [], { inPlace: true });
    t('abrechnungsjahr(Übersicht, #36): am Ort neu gezeichnet ohne „Lädt …“ im fertigen Inhalt',
      !!ip.view.querySelector('[data-role="numbers"]') && !ip.view.querySelector('.loading'), ip.view.querySelector('.loading')?.parentElement?.className || '');
    // v3.13.0 (Paket gegenproben) — seit v3.12.0 (M4) stehen die Schaubilder (der Platzhalter „Lädt …“) nicht mehr auf
    // der Übersicht, die Prüfung oben sah das Nachgeladene nicht mehr. Nachgeladen werden noch „Dein Hebel“ (ein
    // Platzhalter <template>, ersetzt oder entfernt, sobald die Antwort da ist) und der Vorschlag zum Hochstufen.
    // Am Ort neu gezeichnet ist der Platzhalter fertig, wenn render() zurückkehrt; bei einer Navigation steht er noch
    // da (die Übersicht wartet nicht darauf, sonst sagte die Prüfung nichts).
    {
      const nav = await renderView(`${ROOT}/views/dashboard.js`);
      const slotNav = !!nav.view.querySelector('template[data-role="flex-lever-slot"]');
      const ip2 = await renderView(`${ROOT}/views/dashboard.js`, [], { inPlace: true });
      const slotIp = !!ip2.view.querySelector('template[data-role="flex-lever-slot"]');
      t('abrechnungsjahr(Übersicht, #36): am Ort neu gezeichnet erst fertig, wenn „Dein Hebel“ nachgeladen ist (bei Navigation noch offen)',
        slotNav && !slotIp && !!ip2.view.querySelector('[data-role="numbers"]'), `Navigation: Platzhalter ${slotNav} · am Ort: Platzhalter ${slotIp}`);
      await new Promise(r => setTimeout(r, 300));   // die Navigation lädt noch nach; nicht in die nächste Prüfung hinein
    }
  } catch (e) { t('abrechnungsjahr(Übersicht): F1', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/analysis.js`, ['gas']);
    await new Promise(r => setTimeout(r, 900));
    const [yc] = chartOn('ch-years');
    const series = (yc?.config?.data?.datasets || []).map(d => d.label);
    t('abrechnungsjahr(Analyse): Vergleich nach Perioden', /Abrechnungsjahre im Vergleich/.test(view.textContent) && series.some(l => /^\d{4}\/\d{2}$/.test(l))
      && /^Sep/.test(yc?.config?.data?.labels?.[0] || ''),`${series.join(', ')} · ${yc?.config?.data?.labels?.[0]}`);
  } catch (e) { t('abrechnungsjahr(Analyse): F1', false, e.message); }

  // v3.10.0 (GitHub #36) — Analyse: am Ort neu gezeichnet (Kalender-/Abrechnungsjahr) bleiben Art und Zähler;
  // bis v3.9 begann sie wieder mit der ersten Art
  try {
    const mod = await import(`${ROOT}/views/analysis.js?t=keep${Date.now()}`);
    const fresh = async (ctx) => { freshDom(); const v = global.document.getElementById('view'); await mod.render(v, [], ctx); return v; };
    let v = await fresh({});
    const sel = v.querySelector('#util-select');
    const other = [...sel.options].map(o => o.value).find(k => k !== sel.value);
    sel.value = other;
    sel.dispatchEvent(new global.window.Event('change'));
    await new Promise(r => setTimeout(r, 700));
    v = await fresh({ inPlace: true });
    const kept = v.querySelector('#util-select')?.value;
    v = await fresh({});
    const nav = v.querySelector('#util-select')?.value;
    t('abrechnungsjahr(Analyse, #36): am Ort neu gezeichnet bleibt die gewählte Art, eine Navigation beginnt vorn',
      !!other && kept === other && nav === v.querySelector('#util-select option')?.value && nav !== other, `${other}: ${kept} / ${nav}`);
  } catch (e) { t('abrechnungsjahr(Analyse, #36): Auswahl', false, e.message); }

  // v3.6.0 (Paket abrechnung) — Zählergruppen der Übersicht in derselben Periode
  // (Summe vom Server, ohne den Subzähler); Saldo nach einer gebuchten Rechnung
  const send = (method, path, body) => fetch(`${HOST}${path}`, { method, headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined });
  try {
    const wm = (await (await fetch(`${HOST}/api/utility/wasser/meters`)).json()).data;
    const g = (await (await send('POST', '/api/utility/wasser/meter-groups', { name: 'Haus und Garten' })).json()).data;
    for (const m of wm) await send('PATCH', `/api/utility/wasser/meters/${m.id}`, { meter_group_id: g.id });
    const ub = (await (await fetch(`${HOST}/api/utility/wasser/billing-periods`)).json()).data.periods.filter(p => p.days > 0);
    const gw = (await (await fetch(`${HOST}/api/utility/wasser/meter-groups/${g.id}/billing-periods`)).json()).data.periods.filter(p => p.days > 0);
    const want = gw.find(p => p.from === ub[ub.length - 1]?.from) || gw[gw.length - 1];
    const { view } = await renderView(`${ROOT}/views/dashboard.js`);
    await new Promise(r => setTimeout(r, 900));
    const val = view.querySelector('.card[data-utility="wasser"] .dash-groups__val')?.textContent.trim() || '';
    t('abrechnungsjahr(Übersicht): Zählergruppe in derselben Periode wie die Karte, ohne Subzähler', !!want
      && val.startsWith(`${Math.round(want.m3)} m³`) && val.includes(String(want.cost.toFixed(2)).replace('.', ',')), `${val} · ${want?.m3} m³ ${want?.cost} €`);
  } catch (e) { t('abrechnungsjahr(Übersicht): Gruppen', false, e.message); }

  // v3.10.0 — erfundener Fehlablesefall: heute ein Wasserstand mit einer Ziffer zu viel
  // (9.000 m³ mehr). Statt „▲ 1.382 %“ steht „Ablesung prüfen“ mit dem Weg zu den Ablesungen.
  // v3.13.0 — an jedem Tag: Die festen Beispieldaten enden im Mai 2026. Folgt der Tippfehler direkt auf deren letzten
  // Stand, verteilt die App den Sprung über die ganze Lücke; ab Herbst 2027 blieb er unter dem Doppelten, am 29.02.2028
  // lagen beide Zeiträume im selben Abstand (gleich viel). Wer regelmäßig abliest, hat einen Stand kurz davor: Vier
  // Wochen vor heute steht deshalb ein gewöhnlicher Stand (Tagesverbrauch aus dem Jahr vor dem letzten Stand).
  try {
    const wm = (await (await fetch(`${HOST}/api/utility/wasser/meters`)).json()).data.find(m => !m.parent_meter_id && (m.active ?? true));
    const rs = (await (await fetch(`${HOST}/api/utility/wasser/readings?meter_id=${encodeURIComponent(wm.id)}`)).json()).data || [];
    const sorted = [...rs].sort((a, b) => a.date.localeCompare(b.date));
    const lastR = sorted[sorted.length - 1];
    const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const dayMs = 86400000;
    const now = new Date();
    const today = iso(now);
    const before = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 28, 12);
    const added = [];
    try {
      let base = Number(lastR.counter);
      if (lastR.date < iso(before)) {
        // Tagesverbrauch des Zählers im Jahr vor seinem letzten Stand (dasselbe Gerät)
        const yearAgo = iso(new Date(new Date(`${lastR.date}T12:00:00`).getTime() - 365 * dayMs));
        const from = sorted.find(r => r.date >= yearAgo && r.device_id === lastR.device_id);
        const perDay = from && from.date < lastR.date
          ? (Number(lastR.counter) - Number(from.counter)) / ((new Date(`${lastR.date}T12:00:00`) - new Date(`${from.date}T12:00:00`)) / dayMs) : NaN;
        t('Übersicht: Fehlablesefall, Tagesverbrauch aus den Beispieldaten', perDay > 0, `${from?.date} → ${lastR.date}: ${perDay}`);
        base = Math.round((base + perDay * Math.round((before - new Date(`${lastR.date}T12:00:00`)) / dayMs)) * 10) / 10;
        added.push((await (await send('POST', '/api/utility/wasser/readings', { meter_id: wm.id, date: iso(before), counter: base })).json()).data);
      }
      added.push((await (await send('POST', '/api/utility/wasser/readings', { meter_id: wm.id, date: today, counter: base + 9000 })).json()).data);
      const gp = (await (await fetch(`${HOST}/api/utility/wasser/billing-periods`)).json()).data.periods.filter(p => p.days > 0).pop();
      const { view } = await renderView(`${ROOT}/views/dashboard.js`);
      await new Promise(r => setTimeout(r, 900));
      const card = view.querySelector('.card[data-utility="wasser"]');
      const chk = card?.querySelector('[data-role="trend-check"]');
      // v3.14.0 (Tor, 03.12.) — in den ersten Tagen der Periode gibt es keinen Vergleich (SAME_SPAN_MIN_DAYS): dann weder
      // Prozent noch „Ablesung prüfen“; sonst der Fehlablesefall wie bisher
      if (gp && gp.as_of !== null && gp.days < SAME_SPAN_MIN_DAYS) {
        t('Übersicht: falsche Ziffer → „Ablesung prüfen“ statt Prozentpfeil, mit Weg zu den Ablesungen',
          !gp.prev_same_span && !chk && !card?.querySelector('.kpi__trend[data-trend]'), `Periode erst ${gp.days} Tage: kein Vergleich`);
      } else t('Übersicht: falsche Ziffer → „Ablesung prüfen“ statt Prozentpfeil, mit Weg zu den Ablesungen',
        !!gp?.prev_same_span && gp.m3 > 2 * gp.prev_same_span.m3 && !!chk && chk.getAttribute('href') === '#/utility/wasser?view=readings'
        && chk.textContent.trim() === 'Ablesung prüfen' && /mehr als doppelt/.test(chk.getAttribute('aria-label') || '')
        && !/\d\s*%/.test(card.querySelector('.kpi__value')?.textContent || '') && !card.querySelector('.kpi__trend[data-trend]'), `${gp?.m3} gegen ${gp?.prev_same_span?.m3} · ${chk?.outerHTML.slice(0, 160)}`);
    } finally {
      for (const r of added) if (r?.id) await fetch(`${HOST}/api/utility/wasser/readings/${encodeURIComponent(r.id)}`, { method: 'DELETE' });
    }
  } catch (e) { t('Übersicht: Fehlablesefall', false, e.message); }

  try {
    const fb = (await (await fetch(`${HOST}/api/utility/fernwaerme/bills`)).json()).data[0];
    const booked = await send('POST', `/api/utility/fernwaerme/bills/${fb.id}/book`);
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['fernwaerme']);
    await new Promise(r => setTimeout(r, 900));
    const next = new Date(`${fb.period_to}T12:00:00Z`); next.setUTCDate(next.getUTCDate() + 1);
    // v3.13.0 — aus dem Stand abgeleitet: Beginnt die laufende Abrechnungsperiode erst nach dem Tag nach der Rechnung
    // (die festen Beispieldaten altern, ab 2027), rechnet die Karte ab ihrem Beginn
    const running = ((await (await fetch(`${HOST}/api/utility/fernwaerme/billing-periods`)).json()).data?.periods || []).find(p => p.running);
    const nextIso = next.toISOString().slice(0, 10);
    const fromIso = running?.from && running.from > nextIso ? running.from : nextIso;
    const day = fromIso.split('-').reverse().join('.');
    const notes = [...view.querySelectorAll('.balance-note')].map(n => n.textContent).join(' | ');
    t('Saldo-Karte: nach der gebuchten Rechnung „Gerechnet ab“ dem Tag danach (oder dem Beginn der laufenden Periode)', booked.ok && notes.includes(`Gerechnet ab ${day}`), notes);
  } catch (e) { t('Saldo-Karte: gebuchte Rechnung', false, e.message); }
  localStorage.removeItem('et-period-mode');
  await patchSettings({ billing_cycle_anchor_gas: '01-01' }).catch(() => {});

  // ── v3.6.0 (Paket B „Oberfläche“) — Einordnung als Ampel, CO₂-Liste zu,
  //    ruhige Formulare unter „Zugriff“ (Safari am iPad)
  try {
    freshDom();
    const i18n = await import(`${ROOT}/lib/i18n.js`);
    await i18n.initI18n('de');
    const { comparisonCardHtml } = await import(`${ROOT}/views/dashboard.js?b=${Date.now()}`);
    const card = (c) => { const d = global.document.createElement('div'); d.innerHTML = comparisonCardHtml(c, [{ key: 'gas', label: 'Gas' }]); return d; };
    const base = { year: 2025, supported: true, source: null, strom: null, heating: [], water: null, missing: [], links: { stromspiegel: 'https://www.stromspiegel.de/' } };
    // ohne eigene Vergleichswerte: Wasser als Ampel, Einladung mit genau einem Link zum Feld
    const without = card({ ...base, strom: { kwh: 4116, complete: true, own_value: null, delta_pct: null, rating: null, special_household: false },
      water: { m3: 179, complete: true, persons: 4, reference_l: 122, liters_per_person_day: 100, index: 82, delta_pct: -18, rating: 'good' },
      missing: ['reference_strom_kwh', 'reference_heat_kwh_m2'] });
    const links = [...without.querySelectorAll('a')].map(a => a.getAttribute('href'));
    t('einordnung ohne Vergleichswerte: Einladung mit genau einem Link zum Feld', links.length === 1 && links[0] === '#/household/building?field=reference_strom_kwh', links.join(', '));
    t('einordnung: keine Links aus der App heraus (Strom-/Heizspiegel)', !without.querySelector('a[target="_blank"], a[href^="http"]'));
    const wrow = without.querySelector('.cmp-row');
    // v3.9.0 (L16) — der Satz zuerst, das Wort danach (bis v3.8 „Darüber Wasser: …“, ein Satzanfang ohne Bezug)
    t('einordnung: Wasser gegen den Richtwert als Ampel mit Satz und Wort', wrow?.dataset.rating === 'good' && /^Wasser: 100 Liter je Person und Tag, 18\s%\sunter dem Richtwert \(122 Liter\)\. Gut/.test(wrow.textContent.replace(/\s+/g, ' ').trim()),
      wrow?.textContent.replace(/\s+/g, ' ').trim());
    // mit Vergleichswerten: Ampel je Zeile, keine Einladung
    const withOwn = card({ ...base,
      strom: { kwh: 3650, complete: true, own_value: 3400, delta_pct: 7.4, rating: 'near', special_household: true },
      heating: [{ utility: 'gas', kwh_per_m2: 150, weather_adjusted: true, complete: true, own_value: 120, delta_pct: 25, rating: 'high' }],
      water: { m3: 120, complete: true, persons: 4, reference_l: 122, liters_per_person_day: 82, index: 67, delta_pct: -33, rating: 'good' }, source: 'Beispielquelle' });
    const ratings = [...withOwn.querySelectorAll('.cmp-row')].map(r => r.dataset.rating);
    t('einordnung mit Vergleichswerten: Ampel je Zeile (gelb, rot, grün), Wort neben der Farbe', ratings.join(',') === 'near,high,good'
      && [...withOwn.querySelectorAll('.cmp-row__label')].map(l => l.textContent).join('|') === 'Etwas hoch|Hoch|Gut', ratings.join(','));
    t('einordnung: klarer Satz mit Abweichung und Vergleichswert', /Haushaltsstrom: 3\.650 kWh, 7\s%\süber deinem Vergleichswert \(3\.400 kWh\)\./.test(withOwn.textContent)
      && /Gas: 150 kWh\/m², 25\s%\süber deinem Vergleichswert \(120 kWh\/m²\)\./.test(withOwn.textContent), withOwn.querySelector('.cmp-row')?.textContent.replace(/\s+/g, ' '));
    t('einordnung: ohne fehlende Angabe keine Einladung, Quelle steht da', !withOwn.querySelector('[data-role="cmp-invite"]') && /Beispielquelle/.test(withOwn.textContent));
    // unvollständiges Jahr: Zeile ohne Ampel mit Hinweis
    const partial = card({ ...base, strom: { kwh: 1800, complete: false, own_value: 3400, delta_pct: null, rating: null, special_household: false } });
    t('einordnung: halbes Jahr ohne Ampel, mit Hinweis', partial.querySelector('.cmp-row')?.dataset.rating === 'none' && /alle Monate/.test(partial.textContent));
    // Fläche fehlt: genau dieser Link
    t('einordnung: fehlt die Wohnfläche, führt der Link dorthin', card({ ...base, missing: ['wohnflaeche_m2'] }).querySelector('a')?.getAttribute('href') === '#/household/building?field=wohnflaeche_m2');
    // nichts Sinnvolles: keine Kachel
    t('einordnung: ohne Zeile und ohne Einladung keine Kachel', comparisonCardHtml(base) === '' && comparisonCardHtml({ supported: false }) === '');
  } catch (e) { t('einordnung: Kachel', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/dashboard.js`);
    await new Promise(r => setTimeout(r, 600));
    const c = view.querySelector('[data-role="comparison"]');
    t('einordnung (Übersicht, Beispieldaten): Kachel ohne Links nach außen, höchstens ein Link',
      !c || (!c.querySelector('a[target="_blank"]') && c.querySelectorAll('a').length <= 1), c ? c.textContent.replace(/\s+/g, ' ').slice(0, 160) : 'ausgeblendet');
  } catch (e) { t('einordnung (Übersicht)', false, e.message); }

  try {
    // v3.9.0 (A3, L1, L2) — Einsteiger „Muss ich nachzahlen?“: zwei Stromzähler mit Vertrag tragen ihren
    // Namen (bis v3.8 zweimal „Strom“), „rund“ ohne Cent, der letzte Tag des Zeitraums
    freshDom();
    const fmtMod = await import(`${ROOT}/lib/format.js`);
    const { beginnerMoneyLines } = await import(`${ROOT}/views/dashboard.js?b=${Date.now()}`);
    const byKey = new Map([['strom', { key: 'strom', label: 'Strom', icon: '⚡' }], ['gas', { key: 'gas', label: 'Gas', icon: '🔥' }]]);
    const c = (bal, last, end) => ({ projected_end_balance: bal, period_last_day: last, period_end: end });
    const box = global.document.createElement('ul');
    box.innerHTML = beginnerMoneyLines([
      { utility: 'strom', name: 'Haushalt', contract: c(-81.4, '2026-12-31', '2027-01-01') },
      { utility: 'strom', name: 'Wärmepumpe', contract: c(120.6, '2026-12-31', '2027-01-01') },
      { utility: 'gas', name: 'Gaszähler', contract: c(-369.91, '2026-12-31', '2027-01-01') },
    ], byKey).join('');
    const rows = [...box.querySelectorAll('li')].map(li => li.textContent.replace(/\s+/g, ' ').trim());
    // v3.9.0 (Skeptiker N2) — Vorjahre erfasst, aber zu wenig gemessene Paare: nicht „Noch kein Vorjahr“
    {
      const { beginnerTrendNoneKey } = await import(`${ROOT}/views/dashboard.js?b=${Date.now()}`);
      const months = (from, n) => Array.from({ length: n }, (_, i) => { const d = new Date(Date.UTC(from, i, 1)); return { ym: d.toISOString().slice(0, 7) }; });
      t('N2: Einsteiger — mit Vorjahr „zu wenige gemessene Monate“, ohne „noch kein Vorjahr“',
        beginnerTrendNoneKey(months(2024, 30)) === 'dashboard.beginner.trend.fewMeasured' && beginnerTrendNoneKey(months(2026, 8)) === 'dashboard.beginner.trend.none');
    }
    t('A3: zwei Stromzähler mit Namen, Gas ohne', rows.length === 3 && rows[0].includes('Strom · Haushalt:') && rows[1].includes('Strom · Wärmepumpe:')   /* v3.15.0 (Feinschliff F2, A5-07) — Mittelpunkt statt Klammer */
      && rows[2].includes('Gas:') && !rows[2].includes('Gas ('), rows.join(' | '));
    // v3.9.0 (Skeptiker H3) — unsichere Schätzung der Karte: die Spanne, kein sicherer Betrag
    const ub = global.document.createElement('ul');
    ub.innerHTML = beginnerMoneyLines([{ utility: 'gas', name: 'Gaszähler', contract: { ...c(-532.18, '2026-12-31', '2027-01-01'),
      projection_uncertain: { reasons: ['poor_fit'], projected_range: [-768.0, 3.0] } } }], byKey).join('');
    const urow = ub.textContent.replace(/\s+/g, ' ');
    t('H3: Einsteiger — Spanne der Karte statt „rund 532 € zurück“', /768\s€ zu viel bis \S+ 3\s€ fehlen \(unsicher\)/.test(urow)
      && !/532/.test(urow) && !!ub.querySelector('[data-role="money-uncertain"] .ton-ok') && !!ub.querySelector('[data-role="money-uncertain"] .ton-info'), urow);
    // v3.10.0 (Skeptiker v3.9.0, R2-3) — sichere Schätzung mit Breite: dieselbe Breite wie an der Karte (Strom ohne Wetterteil);
    // rechnet eine Abrechnung zwei Verträge ab, die Summe (Wirklichkeitsabgleich)
    const bb = global.document.createElement('ul');
    bb.innerHTML = beginnerMoneyLines([
      { utility: 'strom', name: 'Haushalt', contract: { ...c(-78.5, '2026-12-31', '2027-01-01'),
        projection_band: { low: -91.99, high: -65.01, half: 13.49, level_pct: 80, estimated_days: 365, weather: 0, model: 13.49 } } },
      { utility: 'gas', name: 'Gaszähler', contract: { ...c(-67.2, '2026-12-31', '2027-01-01'), settle_balance: -174.2, settle_range: [-190.2, -158.2],
        projection_band: { low: -83.2, high: -51.2, half: 16.0, level_pct: 80, estimated_days: 200, weather: 12.0, model: 10.6 } } },
    ], byKey).join('');
    const brows = [...bb.querySelectorAll('li')].map(li => li.textContent.replace(/\s+/g, ' ').trim());
    t('R2-3: Einsteiger — Strom mit Breite ohne Wetter, Gas mit Wetter; die Summe einer Abrechnung', brows.length === 2
      // v3.15.0 (Feinschliff F2, A5-07) — die Breite steht als zweite Zeile darunter (`.dash-answer__sub`), ohne Mittelpunkt davor
      // v3.15.0 (Feinschliff fs3) — Breite und Abrechnungstag als zwei Teile; der Mittelpunkt kommt aus dem CSS (`.punkt-reihe`)
      && /rund 79\s€ zu viel gezahlt je nach Schätzung \S+ 65\s€ zu viel bis \S+ 92\s€ zu viel/.test(brows[0])
      && /rund 174\s€ zu viel gezahlt je nach Wetter und Schätzung \S+ 158\s€ zu viel bis \S+ 190\s€ zu viel/.test(brows[1])
      && bb.querySelectorAll('.dash-answer__sub [data-role="money-band"]').length === 2
      && [...bb.querySelectorAll('.dash-answer__sub.punkt-reihe')].every(s => s.querySelectorAll('.punkt-reihe__teile > span').length === 2), brows.join(' | '));
    t('L2/L1: „rund“ ohne Cent, bis zum letzten Tag', rows[2].includes(fmtMod.fmt.eur0(369.91).replace(/\s+/g, ' ')) && !rows[2].includes('369,91')
      && rows.every(r => r.includes(fmtMod.fmt.date('2026-12-31')) && !r.includes(fmtMod.fmt.date('2027-01-01'))), rows[2]);
  } catch (e) { t('Einsteiger: Muss ich nachzahlen?', false, e.stack || e.message); }

  try {
    // v3.13.0 — Vertrag ohne Arbeitspreis: Übersicht ohne „zurück“ und ohne Kostenbetrag, sondern „Preis fehlt“ mit Weg zum Vertrag
    freshDom();
    const dash = await import(`${ROOT}/views/dashboard.js?pm=${Date.now()}`);
    const sem = await import(`${ROOT}/lib/semantics.js`);
    const byKey = new Map([['gas', { key: 'gas', label: 'Gas', icon: '🔥', accounting_kind: 'consumption' }]]);
    const ul = global.document.createElement('ul');
    ul.innerHTML = dash.beginnerMoneyLines([{ utility: 'gas', name: 'Keller', contract: { projected_end_balance: -615, period_last_day: '2026-12-31', price_missing: true } }], byKey).join('');
    const line = ul.textContent.replace(/\s+/g, ' ');
    t('Preis fehlt: Übersicht ohne „zurück“, mit Weg zum Vertrag', !!ul.querySelector('[data-role="money-price-missing"]') && !/zurück|615/.test(line)
      && ul.querySelector('a')?.getAttribute('href') === '#/utility/gas/contracts', line);
    const u = { key: 'gas', label: 'Gas', icon: '🔥', accounting_kind: 'consumption', consumption_unit: 'kWh', reading_kind: 'counter' };
    const months = ['2026-01', '2026-02', '2026-03'].map(ym => ({ ym, kwh: 1000, cost: 10, days: 31, price_missing: true }));
    const tile = global.document.createElement('div');
    tile.innerHTML = dash.artTileHtml({ utility: u, consumption: { monthly_total: months, meters: [] } });
    t('Preis fehlt: Kachel ohne Betrag aus dem Grundpreis', !!tile.querySelector('[data-role="tile-price-missing"]') && !/30,00/.test(tile.textContent)
      && !!tile.querySelector('a[href="#/utility/gas/contracts"]'), tile.textContent.replace(/\s+/g, ' ').slice(0, 200));
    // eine Regel: ein Monat genügt, im Abrechnungsjahr die Periode, Einspeisung nie
    t('Preis fehlt: costPriceMissing', sem.costPriceMissing({ u, rows: [{ ym: '2026-01' }, { ym: '2026-02', price_missing: true }] })
      && !sem.costPriceMissing({ u, rows: [{ ym: '2026-01' }] }) && sem.costPriceMissing({ u, billing: { price_missing: true } })
      && !sem.costPriceMissing({ u, rows: [{ price_missing: true }], billing: { price_missing: false } })
      && !sem.costPriceMissing({ u: { accounting_kind: 'feed_in' }, rows: [{ price_missing: true }] }));
    // v3.14.0 (E22) — Teilmonat ohne Preis: Betrag der Tage mit Preis, „Preis fehlt für n Tage“ darunter, kein Trendpfeil
    const partial = ['2026-01', '2026-02', '2026-03'].map((ym, i) => ({ ym, kwh: 1000, cost: 110, days: 31, ...(i === 0 ? { cost: 66.29, price_missing_days: 14 } : {}) }));
    const tile2 = global.document.createElement('div');
    tile2.innerHTML = dash.artTileHtml({ utility: u, consumption: { monthly_total: partial, meters: [] } });
    const days = tile2.querySelector('[data-role="tile-price-missing-days"]');
    t('Teilmonat ohne Preis: Kachel mit Betrag und „Preis fehlt für 14 Tage“', !tile2.querySelector('[data-role="tile-price-missing"]')
      && /286,29/.test(tile2.textContent) && days?.textContent === 'Preis fehlt für 14 Tage' && days?.getAttribute('href') === '#/utility/gas/contracts',
      tile2.textContent.replace(/\s+/g, ' ').slice(0, 240));
    t('Teilmonat ohne Preis: priceMissingDays', sem.priceMissingDays({ u, rows: partial }) === 14
      && sem.priceMissingDays({ u, rows: [{ price_missing: true, price_missing_days: 3 }, { price_missing_days: 1 }] }) === 1
      && sem.priceMissingDays({ u: { accounting_kind: 'feed_in' }, rows: partial }) === 0);
    // kein Vergleich mit dem Vorjahr, solange in den zwölf Monaten Tage ohne Preis liegen (zwei volle Jahre, sonst gleich)
    const yms = Array.from({ length: 24 }, (_, i) => { const d = new Date(Date.UTC(2024, 3 + i, 1)); return d.toISOString().slice(0, 7); });
    const costSlot = (rows) => {
      const el = global.document.createElement('div');
      el.innerHTML = dash.artTileHtml({ utility: u, consumption: { monthly_total: rows, meters: [] } });
      return [...el.querySelectorAll('.kpi')].find(k => /Kosten/.test(k.textContent))?.textContent.replace(/\s+/g, ' ') || '';
    };
    const plain = yms.map(ym => ({ ym, kwh: 1000, cost: ym >= '2025-04' ? 121 : 110, days: 31 }));
    const withDays = plain.map(m => (m.ym === '2026-01' ? { ...m, cost: 66.29, price_missing_days: 14 } : m));
    t('Teilmonat ohne Preis: kein Trendpfeil der Kosten, ohne Tage schon', /kein Vergleich/.test(costSlot(withDays)) && !/kein Vergleich/.test(costSlot(plain)),
      costSlot(withDays) + ' | ' + costSlot(plain));
    const { monthlyTable } = await import(`${ROOT}/views/utility.js`);
    const tbl = global.document.createElement('div');
    tbl.innerHTML = monthlyTable(partial.map(m => ({ ...m, year: 2026, month: Number(m.ym.slice(5)), kwh_per_day: 32 })), u, true);
    const cells = [...tbl.querySelectorAll('[data-role="price-missing-days"]')];
    t('Teilmonat ohne Preis: Monatstabelle nennt die Tage am Monat', cells.length === 1 && cells[0].textContent === 'Preis fehlt für 14 Tage'
      && cells[0].closest('tr')?.textContent.includes('66,29'), tbl.textContent.replace(/\s+/g, ' ').slice(0, 240));
    // v3.14.0 (Paket D4b, W2-31) — im Abrechnungsjahr: die Tage der Periode (Server) an der Kachel, kein Trendpfeil der Kosten
    const period = { from: '2026-01-01', until: '2026-12-31', as_of: '2026-08-31', days: 243, kwh: 7200, cost: 843.29, bonus: 0, advances: 600,
      prev_same_span: { from: '2025-01-01', until: '2025-08-31', days: 243, kwh: 7000, cost: 800, bonus: 0, whole: false, basis: 'period' } };
    const inBilling = (billing) => {
      const el = global.document.createElement('div');
      el.innerHTML = dash.artTileHtml({ utility: u, consumption: { monthly_total: plain, meters: [] }, billing });
      return el;
    };
    const costOf = (el) => [...el.querySelectorAll('.kpi')].find(k => /Kosten/.test(k.textContent))?.textContent.replace(/\s+/g, ' ') || '';
    const b0 = inBilling(period);
    const b1 = inBilling({ ...period, price_missing_days: 14 });
    t('Abrechnungsjahr mit Tagen ohne Preis: kein Trendpfeil der Kosten, ohne Tage schon', /kein Vergleich/.test(costOf(b1)) && !/kein Vergleich/.test(costOf(b0)),
      costOf(b1) + ' | ' + costOf(b0));
    t('Abrechnungsjahr mit Tagen ohne Preis: „Preis fehlt für 14 Tage“ an der Kachel', b1.querySelector('[data-role="tile-price-missing-days"]')?.textContent === 'Preis fehlt für 14 Tage'
      && !b0.querySelector('[data-role="tile-price-missing-days"]'), costOf(b1));
  } catch (e) { t('Preis fehlt (Übersicht)', false, e.stack || e.message); }

  try {
    // v3.14.0 — Heizwärme nur aus der Wärmemenge der Wärmepumpe (Rolle heat_pump_output, nicht in der Summe der Art): die
    // Kachel zeigt die gemessene Wärme mit dem Grund, nicht „0 kWh, kein Vertrag hinterlegt“. Werte erfunden, Handrechnung:
    // zwölf Monate je 900 kWh = 10.800 kWh, Vorjahr je 800 kWh = 9.600 kWh, also +12,5 % (gerundet +13 %).
    freshDom();
    const dash = await import(`${ROOT}/views/dashboard.js?hp=${Date.now()}`);
    const { fmt } = await import(`${ROOT}/lib/format.js`);
    const w = { key: 'waerme', label: 'Heizwärme', icon: '♨️', accounting_kind: 'consumption', consumption_unit: 'kWh', reading_kind: 'cumulative' };
    const dim = (ym) => new Date(Date.UTC(Number(ym.slice(0, 4)), Number(ym.slice(5, 7)), 0)).getUTCDate();
    const yms = Array.from({ length: 24 }, (_, i) => new Date(Date.UTC(2024, 11 + i, 1)).toISOString().slice(0, 7));
    const heat = yms.map((ym, i) => ({ ym, kwh: i < 12 ? 800 : 900, days: dim(ym) }));
    const el = global.document.createElement('div');
    el.innerHTML = dash.artTileHtml({ utility: w, consumption: { monthly_total: [], meters: [{ meter: { id: 'm_wp', role: 'heat_pump_output' }, monthly: heat }] } });
    const txt = el.textContent.replace(/\s+/g, ' ');
    t('Heizwärme der Wärmepumpe: Kachel mit der gemessenen Wärme (10.800 kWh) und dem Grund, ohne „kein Vertrag“',
      txt.includes(fmt.unit(10800, 'kWh', 0).replace(/\s+/g, ' ')) && !/(^|\s)0\s?kWh/.test(txt) && !!el.querySelector('[data-role="tile-heat-pump"]')
      && txt.includes('Wärme gemessen') && !txt.includes('kein Vertrag hinterlegt') && /\+13\s?%/.test(txt), txt.slice(0, 260));
    // eine Heizwärme mit eigener Summe (Wärmezähler der Wohnung) bleibt, wie sie war; die Wärmepumpe zählt dort nicht mit
    const own = heat.map(m => ({ ...m, kwh: 500, cost: 50 }));
    const el2 = global.document.createElement('div');
    el2.innerHTML = dash.artTileHtml({ utility: w, consumption: { monthly_total: own, meters: [{ meter: { id: 'm_wp', role: 'heat_pump_output' }, monthly: heat }] } });
    t('… mit eigener Summe: Verbrauch wie bisher (6.000 kWh), keine Wärme der Wärmepumpe', el2.textContent.includes(fmt.unit(6000, 'kWh', 0))
      && !el2.querySelector('[data-role="tile-heat-pump"]'), el2.textContent.replace(/\s+/g, ' ').slice(0, 200));
  } catch (e) { t('Heizwärme der Wärmepumpe (Übersicht)', false, e.stack || e.message); }

  try {
    // v3.14.0 (Paket D3, E20) — Monat einer Gruppe ohne eines ihrer Mitglieder: „unvollständig, ohne NT“ am Monat, Legende
    // darunter; die Zahlen bleiben die der Zeile. Ohne Namen in der Ansicht steht die Kennung
    freshDom();
    const { monthlyTable } = await import(`${ROOT}/views/utility.js?mm=${Date.now()}`);
    const u = { key: 'strom', label: 'Strom', icon: '⚡', accounting_kind: 'consumption', consumption_unit: 'kWh', reading_kind: 'counter' };
    const rows = ['2025-02', '2025-03', '2025-04'].map(ym => ({ ym, year: 2025, month: Number(ym.slice(5)), kwh: ym === '2025-03' ? 124 : 186, days: 30, kwh_per_day: 5,
      ...(ym === '2025-03' ? { members_missing: ['m_strom_nt'] } : {}) }));
    const tbl = global.document.createElement('div');
    tbl.innerHTML = monthlyTable(rows, u, false, new Map([['m_strom_nt', 'Zählwerk NT']]));
    const marks = [...tbl.querySelectorAll('[data-role="members-missing"]')];
    t('Gruppe: Monat ohne Mitglied heißt „unvollständig, ohne …“ mit dem Namen', marks.length === 1 && marks[0].textContent === 'unvollständig, ohne Zählwerk NT'
      && /124/.test(marks[0].closest('tr')?.textContent || '') && !!tbl.querySelector('[data-role="members-missing-legend"]'), tbl.textContent.replace(/\s+/g, ' ').slice(0, 200));
    tbl.innerHTML = monthlyTable(rows, u, false);
    t('Gruppe: ohne Namen die Kennung', tbl.querySelector('[data-role="members-missing"]')?.textContent === 'unvollständig, ohne m_strom_nt');
    tbl.innerHTML = monthlyTable(rows.map(({ members_missing, ...r }) => r), u, false);
    t('Gruppe: vollständig ohne Kennzeichen und Legende', !tbl.querySelector('[data-role="members-missing"]') && !tbl.querySelector('[data-role="members-missing-legend"]'));
  } catch (e) { t('Gruppe: unvollständiger Monat', false, e.stack || e.message); }

  {
    // v3.14.0 (Paket D3) — Prognose einer Gruppe: Hinweis, wenn einem Mitglied die eigene Prognose fehlt, und „unvollständig“
    // im Verlauf (Antwort des Servers nachgestellt: Hinweis und Kennzeichen am ersten Monat des gezeigten Zählers)
    const realFetch = global.fetch;
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    try {
      let meterId = null;
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        const m = /\/api\/utility\/[a-z_]+\/meters\/([^/?]+)\/forecast/.exec(String(input));
        if (!m) return res;
        const body = await res.json();
        if (body?.data?.valid) {
          meterId = decodeURIComponent(m[1]);
          body.data.warnings = [...(body.data.warnings || []), { code: 'member_no_forecast', members: [{ meter_id: 'm_x', name: 'Zählwerk NT', months: 4 }], min_months: 6 }];
          if (body.data.historical?.[0]) body.data.historical[0].members_missing = [meterId];
        }
        return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
      };
      const { view } = await renderView(`${ROOT}/views/forecast.js`);
      for (let i = 0; i < 80 && !/Zählwerk NT/.test(view.querySelector('#fc-info')?.textContent || ''); i++) await sleep(50);
      const info = view.querySelector('#fc-info')?.textContent.replace(/\s+/g, ' ') || '';
      t('Prognose der Gruppe: Hinweis nennt das Mitglied ohne eigene Prognose', /Für Zählwerk NT gibt es noch keine eigene Prognose \(weniger als 6 Monate mit Werten\)/.test(info), info.slice(0, 300));
      const first = view.querySelector('[data-role="fc-chart-data"] tbody th')?.textContent || '';
      t('Prognose der Gruppe: Verlauf nennt den unvollständigen Monat', meterId !== null && /\(unvollständig, ohne .+\)$/.test(first), first);
    } catch (e) { t('Prognose der Gruppe: Hinweis', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
  }

  {
    // v3.14.0 (Paket D3, W2-40) — Gruppe auf der Seite der Verbrauchsart: in der Zählerauswahl vor ihrem ersten Zähler,
    // aus der Adresse (?meter=<Gruppe>) gewählt, nur die Monatstabelle der Gruppe (dieselben Zeilen wie die API), ohne
    // „+ Ablesung“; ein unvollständiger Monat nennt das fehlende Mitglied mit Namen (Antwort nachgestellt)
    const realFetch = global.fetch;
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const txt = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
    const open = async (query, stub = null) => {
      global.fetch = async (input, init) => {
        const res = await realFetch(input, init);
        if (!stub || !/\/api\/utility\/strom\/meters\/g_strom_wp\/consumption/.test(String(input))) return res;
        const body = await res.json();
        stub(body.data);
        return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
      };
      try {
        const { view } = await renderView(`${ROOT}/views/utility.js`, ['strom'], { query: new URLSearchParams(query) });
        for (let i = 0; i < 80 && !view.querySelector('[data-role="group-months"], [data-role="group-empty"], .kpi'); i++) await sleep(50);
        return view;
      } finally { global.fetch = realFetch; }
    };
    try {
      const fmtMod = await import(`${ROOT}/lib/format.js`);
      const api = await (await realFetch(`${HOST}/api/utility/strom/meters/g_strom_wp/consumption`)).json();
      const v = await open('meter=g_strom_wp');
      const opts = [...v.querySelectorAll('#meter-select option')].map(o => [o.value, o.textContent.trim()]);
      const gi = opts.findIndex(o => o[0] === 'g_strom_wp');
      const members = (await (await realFetch(`${HOST}/api/utility/strom/meters`)).json()).data.filter(m => m.meter_group_id === 'g_strom_wp').map(m => m.id);
      t('Gruppenansicht: „Gruppe: …“ in der Auswahl, vor ihrem ersten Zähler, gewählt', gi >= 0 && /^Gruppe: /.test(opts[gi][1])
        && opts[gi + 1]?.[0] === members[0] && v.querySelector('#meter-select')?.value === 'g_strom_wp', JSON.stringify(opts));
      const rows = [...v.querySelectorAll('[data-role="group-months"] tbody tr')];
      const yr = Math.max(...api.data.monthly.map(m => m.year));
      const want = api.data.monthly.filter(m => m.year === yr);
      t('Gruppenansicht: Monatstabelle mit den Zeilen der Gruppe aus der API (jüngstes Jahr)', rows.length === want.length && rows.length > 0
        && want.every((m, i) => txt(rows[i]).includes(fmtMod.fmt.int(m.kwh))), `${rows.length} Zeilen, erwartet ${want.length}`);
      t('Gruppenansicht: Hinweis, kein „+ Ablesung“, keine Kacheln und Sichten, Adresse mit der Gruppe',
        !!v.querySelector('[data-role="group-note"]') && !v.querySelector('#header-new-reading') && !v.querySelector('.kpi') && !v.querySelector('[data-sicht]')
        && /meter=g_strom_wp/.test(global.window.location.hash), global.window.location.hash);
      t('Gruppenansicht: vollständig ohne „unvollständig“', !v.querySelector('[data-role="members-missing"]'));
      const nameOf = (await (await realFetch(`${HOST}/api/utility/strom/meters`)).json()).data.find(m => m.id === members[1])?.name;
      const v2 = await open('meter=g_strom_wp', (d) => { const last = d.monthly[d.monthly.length - 1]; last.members_missing = [members[1]]; });
      const mark = v2.querySelector('[data-role="members-missing"]');
      t('Gruppenansicht: unvollständiger Monat mit dem Namen des Mitglieds und Legende', txt(mark) === `unvollständig, ohne ${nameOf}`
        && !!v2.querySelector('[data-role="members-missing-legend"]'), txt(mark));
      const v3 = await open('meter=g_strom_wp', (d) => { d.monthly = []; });
      t('Gruppenansicht: ohne Monatswerte ein leerer Zustand statt einer leeren Tabelle', !!v3.querySelector('[data-role="group-empty"]')
        && !v3.querySelector('[data-role="group-months"]'));
      const v4 = await open('');
      t('Gruppenansicht: ohne Adresse bleibt der erste Zähler gewählt', v4.querySelector('#meter-select')?.value !== 'g_strom_wp' && !!v4.querySelector('.kpi'),
        v4.querySelector('#meter-select')?.value);
    } catch (e) { t('Gruppenansicht', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
  }

  try {
    // Sprung aus der Einladung: Seite Haushalt, Feld im Fokus
    const { view } = await renderView(`${ROOT}/views/settings.js`, [], { household: { page: 'building' }, query: new URLSearchParams('field=reference_strom_kwh') });
    await new Promise(r => setTimeout(r, 50));
    const el = view.querySelector('[data-key="reference_strom_kwh"]');
    t('einordnung → Einstellungen: das Feld hat den Fokus und ist markiert', !!el && global.document.activeElement === el && el.closest('.settings-field')?.hasAttribute('data-target'));
  } catch (e) { t('einordnung → Einstellungen', false, e.message); }

  try {
    localStorage.removeItem('et-settings-co2-open');
    const { view } = await renderView(`${ROOT}/views/settings.js`, ['calculation']);
    // v3.15.0 (Feinschliff F3) — der eine Aufklapper (lib/blocks.js über components/disclosure.js) statt <details>
    const isOpenFold = (f) => !!f && f.classList.contains('fold--open') && !f.querySelector(':scope > .fold__body').hidden;
    const d = view.querySelector('[data-collapse="co2"] .fold.disclosure');
    t('CO₂-Emissionsfaktoren: lange Liste zugeklappt, Felder darin', !!d && !isOpenFold(d) && !!d.querySelector('[data-key="co2_gas"]') && !!d.querySelector('[data-co2years]')
      && d.dataset.foldKey === 'et-settings-co2-open', d ? `open=${isOpenFold(d)}` : 'kein Aufklappbereich');
    // Fehler im Feld: klappt auf
    const co2 = d.querySelector('[data-key="co2_gas"]');
    co2.value = 'abc';
    co2.dispatchEvent(new global.window.Event('input', { bubbles: true }));
    view.querySelector('#btn-save')?.click();
    await new Promise(r => setTimeout(r, 50));
    t('CO₂-Emissionsfaktoren: bei einem Fehler im Feld klappt die Liste auf', isOpenFold(d) && co2.classList.contains('invalid'));
    // nach dem Speichern: geänderte Liste offen (auf diesem Gerät gemerkt)
    const { view: v2 } = await renderView(`${ROOT}/views/settings.js`, ['calculation']);
    const d2 = v2.querySelector('[data-collapse="co2"] .fold.disclosure');
    const was = (await (await fetch(`${HOST}/api/settings`)).json()).data.co2_wasser;
    (await import(`${ROOT}/lib/blocks.js`)).setFold(d2, false);
    const f2 = d2.querySelector('[data-key="co2_wasser"]');
    f2.value = String((Number(was) || 350) + 1);
    f2.dispatchEvent(new global.window.Event('input', { bubbles: true }));
    v2.querySelector('#btn-save')?.click();
    await new Promise(r => setTimeout(r, 400));
    t('CO₂-Emissionsfaktoren: nach dem Speichern ist die Liste offen', isOpenFold(d2));
    await fetch(`${HOST}/api/settings`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ co2_wasser: was }) });
    localStorage.removeItem('et-settings-co2-open');
  } catch (e) { t('CO₂-Emissionsfaktoren: zugeklappt', false, e.message); }

  try {
    const { view } = await renderView(`${ROOT}/views/forecast.js`);
    const fc = view.querySelector('#fc-classic');
    t('Prognose im Detail: derselbe Aufklappbereich (components/disclosure.js über den einen Aufklapper)', !!fc && fc.matches('section.fold.disclosure.fc-classic') && fc.dataset.foldKey === 'et-fc-classic-open'
      && !!fc.querySelector(':scope > .fold__head .fold__btn[aria-expanded]'));
  } catch (e) { t('Prognose im Detail: Aufklappbereich', false, e.message); }

  try {
    // Zugriff mit Anmeldung (Antworten für Sitzung und Personen nachgestellt):
    // Passwortfelder im Formular, Eingaben über die Klassen mit 16 px bei Touch
    const sessionPw = { mode: 'password', authenticated: true, role: 'admin', named_login: true,
      user: { id: 'u_1', name: 'Alex', role: 'admin', source: 'password', prefs: {} } };
    const fake = (u) => /\/api\/session(\?|$)/.test(u) ? sessionPw : /\/api\/users(\?|$)/.test(u)
      ? [{ id: 'u_1', name: 'Alex', role: 'admin', source: 'password' }, { id: 'u_2', name: 'Kim', role: 'member', source: 'password' }] : null;
    const withSession = async (page) => {
      const dom = freshDom();
      const real = global.fetch;
      global.fetch = (input, init) => {
        const data = (!init?.method || init.method === 'GET') ? fake(String(input)) : null;
        return data ? Promise.resolve(new Response(JSON.stringify({ success: true, data }), { status: 200, headers: { 'Content-Type': 'application/json' } })) : real(input, init);
      };
      try {
        const view = global.document.getElementById('view');
        const mod = await import(`${ROOT}/views/settings.js?s=${Date.now()}`);
        await mod.render(view, [page], {});
        return { view, dom };
      } finally { global.fetch = real; }
    };
    const { view: acc, dom } = await withSession('access');
    const { view: gen } = await withSession('general');
    const pws = [...acc.querySelectorAll('input[type="password"]'), ...gen.querySelectorAll('input[type="password"]')];
    t('Zugriff/Allgemein: jedes Passwortfeld steht in einem Formular', pws.length >= 3 && pws.every(i => i.closest('form')), `${pws.length} Felder, außerhalb: ${pws.filter(i => !i.closest('form')).map(i => i.id).join(', ')}`);
    const controls = [...acc.querySelectorAll('input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), select, textarea')];
    t('Zugriff: alle Eingaben tragen .input/.select (16 px bei Touch), keine eigene Schriftgröße',
      controls.length >= 5 && controls.every(el => el.matches('.input, .select, textarea.input') && !/font-size/.test(el.getAttribute('style') || '')),
      controls.filter(el => !el.matches('.input, .select, textarea.input')).map(el => el.id || el.outerHTML.slice(0, 60)).join(', '));
    // Stile wie im Browser: Touch-Abfragen setzen 16 px, keine andere Regel macht eine dieser Eingaben kleiner
    const { readFileSync } = await import('node:fs');
    const cssText = ['app.css', 'components.css'].map(f => readFileSync(resolve(ROOT, '..', 'css', f), 'utf8')).join('\n');
    const style = dom.window.document.createElement('style');
    style.textContent = cssText;
    dom.window.document.head.appendChild(style);
    const touch16 = [];
    const smaller = [];
    const walk = (rules, media) => {
      for (const r of rules) {
        if (r.cssRules && r.media) { walk(r.cssRules, r.media.mediaText); continue; }
        const fs = r.style?.getPropertyValue?.('font-size');
        if (!fs || !r.selectorText) continue;
        const px = /^(\d+(?:\.\d+)?)px$/.test(fs) ? parseFloat(fs) : null;
        const hits = controls.filter(el => { try { return el.matches(r.selectorText); } catch { return false; } });
        if (!hits.length) continue;
        if (media && /coarse/.test(media) && px !== null && px >= 16) touch16.push(media);
        else if (r.selectorText.replace(/\s+/g, ' ') !== '.input, .select, textarea.input') smaller.push(`${media || '—'} ${r.selectorText} ${fs}`);
      }
    };
    walk(style.sheet.cssRules, '');
    t('Zugriff: 16 px bei Touch (auch iPad mit Trackpad: any-pointer)', touch16.some(m => /\(pointer: coarse\)/.test(m)) && touch16.some(m => /any-pointer: coarse/.test(m)), touch16.join(' | '));
    t('Zugriff: keine Regel setzt eine Eingabe unter 16 px', smaller.length === 0, smaller.join(' | '));
  } catch (e) { t('Zugriff: ruhige Formulare', false, e.message); }

  // ── 19. v3.6.0 — Flexibilität lenkt (Beispielhaushalt mit Viertelstunden) ──
  // Zuletzt, weil der Beispielhaushalt alle Daten des Testservers ersetzt.
  try {
    const imp = await fetch(`${HOST}/api/demo/import`, { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ force: true, persona: 'eigenheim-modern' }) });
    t('flex: Beispielhaushalt „Eigenheim modern“ geladen', imp.ok, `HTTP ${imp.status}`);
    // v3.14.0 — der empfohlene Beispielhaushalt für Wärmepumpe und PV: Kachel Heizwärme mit der Wärme des Wärmemengenzählers
    // (dieselben zwölf Monate wie dessen Monatszeilen vom Server), nicht „0 kWh“
    {
      const cons = (await (await fetch(`${HOST}/api/utility/waerme/consumption`)).json()).data;
      const utils = (await (await fetch(`${HOST}/api/utilities`)).json()).data;
      const hp = (cons.meters || []).filter(e => e.meter?.role === 'heat_pump_output');
      const rows = hp[0]?.monthly || [];
      const want = rows.slice(-12).reduce((s, m) => s + (Number(m.kwh) || 0), 0);
      freshDom();
      const dash = await import(`${ROOT}/views/dashboard.js?wp=${Date.now()}`);
      const { fmt } = await import(`${ROOT}/lib/format.js`);
      const el = global.document.createElement('div');
      el.innerHTML = dash.artTileHtml({ utility: utils.find(u => u.key === 'waerme'), consumption: cons });
      t('Eigenheim modern: Heizwärme-Kachel zeigt die Wärme der Wärmepumpe (zwölf Monate des Zählers)', hp.length === 1
        && (cons.monthly_total || []).length === 0 && want > 1000 && el.textContent.includes(fmt.unit(want, 'kWh', 0))
        && !!el.querySelector('[data-role="tile-heat-pump"]'), `${fmt.unit(want, 'kWh', 0)} · ${el.textContent.replace(/\s+/g, ' ').slice(0, 160)}`);
    }
    const api = (await (await fetch(`${HOST}/api/flexibility?year=2025`)).json()).data;
    const x = api.insights;
    const { view } = await renderView(`${ROOT}/views/flexibility.js`, [], { query: new URLSearchParams('year=2025') });
    await new Promise(r => setTimeout(r, 500));
    const { fmt } = await import(`${ROOT}/lib/format.js`);
    const big = view.querySelector('.ws-card__big')?.textContent || '';
    t('flex: große Zahl vom Server (mit dem Vertrag, wie er ist)', x.total_real_eur >= 1 && big === fmt.eur0(x.total_real_eur), `${big} / ${x.total_real_eur}`);
    t('flex: Karte als Bild speicherbar', !!view.querySelector('#flex-image'));
    const acts = [...view.querySelectorAll('.flex-actions__list li')];
    t('flex: ein Handlungssatz je Gerät mit Zeitfenster', acts.length === x.actions.filter(a => a.window).length && acts.length >= 3, `${acts.length}`);
    t('flex: Handlungssatz mit Uhrzeit und Betrag', /\d{2}:00/.test(acts[0]?.textContent || '') && /€/.test(acts[0]?.textContent || ''), acts[0]?.textContent.trim().slice(0, 90));
    t('flex: Beispielwerte gekennzeichnet', view.querySelectorAll('.flex-tag--assumed').length >= 1);
    const band = [...view.querySelectorAll('#flex-ampel .flex-band > li')];
    t('flex: Tagesband mit 24 Stunden, jede mit Stufe und Text für Screenreader', band.length === 24
      && band.every(li => /flex-lv--(cheap|mid|expensive)/.test(li.className) && (li.querySelector('.sr-only')?.textContent || '').length > 5));
    t('flex: Stufe auch als Symbol, nie nur Farbe', band.every(li => /#i-(haken|achtung|kreuz)$/.test(li.querySelector('.flex-band__cell .ico use')?.getAttribute('href') || '')));
    t('flex: Sonne im Band', band.some(li => li.querySelector('.flex-sun--strong .ico use')?.getAttribute('href') === '#i-sonne'));
    const rows = view.querySelectorAll('#flex-ampel .flex-week tbody tr');
    t('flex: Wochenraster 7 × 24 ab Erfahren', rows.length === 7 && [...rows].every(r => r.querySelectorAll('td').length === 24)
      && view.querySelector('.flex-week-wrap')?.getAttribute('data-min-level') === 'advanced');
    const before = view.querySelector('#flex-ampel .flex-ampel__summary')?.textContent;
    view.querySelector(`#flex-ampel [data-season="${x.season_now === 'summer' ? 'winter' : 'summer'}"]`)?.click();
    const after = view.querySelector('#flex-ampel .flex-ampel__summary')?.textContent;
    t('flex: Jahreszeit umschalten zeigt die Zahlen der anderen Jahreszeit', view.querySelector('#flex-ampel [aria-pressed="true"]')?.dataset.season !== x.season_now && before !== after, `${before} → ${after}`);
    const lev = [...view.querySelectorAll('.flex-levers tbody tr')];
    t('flex: „Dein Hebel“ — jede Zeile vom Server, größter zuerst', lev.length === x.levers.length && lev[0]?.dataset.lever === x.levers[0].kind
      && view.querySelector('.flex-levers')?.getAttribute('data-min-level') === 'advanced', `${lev.length}`);
    t('flex: Sonnenstrom selbst nutzen', /kWh/.test(view.querySelector('.flex-solar')?.textContent || ''));
    t('flex: Nachrechnung je Zähler ab Experte', view.querySelector('.flex-check')?.getAttribute('data-min-level') === 'expert' && view.querySelectorAll('.flex-check .kpi-grid').length >= 3);
    // v3.15.0 (Feinschliff fs3, A5-13) — Abschnitte im Aufklapper der App, gemerkt je Gerät; beim ersten Aufruf offen nur
    // „Was du tun kannst“ und „Dein Hebel“; der Wechsel der Jahreszeit zeichnet nur den Inhalt, der Abschnitt bleibt, wie er ist
    const folds = Object.fromEntries([...view.querySelectorAll('section.fold[data-fold^="flex-"]')].map(f => [f.dataset.fold.slice(5), f]));
    const want13 = ['actions', 'ampel', 'windows', 'solar', 'levers', 'check', 'series'];
    t('A5-13: Abschnitte mit gemerktem Zustand, offen nur „Was du tun kannst“ und „Dein Hebel“', want13.every(k => folds[k]?.getAttribute('data-fold-key') === `et.fold.flex-${k}`)
      && want13.every(k => folds[k].classList.contains('fold--open') === (k === 'actions' || k === 'levers'))
      && !!view.querySelector('.card.flex-levers[data-min-level="advanced"] > section.fold[data-fold="flex-levers"]')
      // Lücke aus fs: die Monate je Zähler im Aufklapper, zu
      && view.querySelectorAll('.flex-check section.fold.flex-months:not(.fold--open) tbody tr').length >= 1,
    want13.map(k => `${k}:${folds[k] ? (folds[k].classList.contains('fold--open') ? 'offen' : 'zu') : '–'}`).join(' '));
    // der Router verdrahtet die Aufklapper (wireFolds); hier ohne Router selbst
    (await import(`${ROOT}/lib/blocks.js`)).wireFolds(view);
    folds.windows?.querySelector('.fold__btn')?.click();
    view.querySelector(`#flex-ampel [data-season="${x.season_now === 'winter' ? 'summer' : 'winter'}"]`)?.click();
    t('A5-13: Jahreszeit wechseln lässt die Zeitfenster offen und zeichnet nur den Inhalt', folds.windows?.isConnected && folds.windows.classList.contains('fold--open')
      && !!view.querySelector('#flex-windows [data-role="flex-windows-body"] tbody tr'));
    t('A5-13: Annahmen im ⓘ am ersten Satz von „Dein Hebel“, kein eigener Absatz', !view.querySelector('p[data-role="assumptions"]')
      && /\(Beispielwert\)|\(eigener Wert\)/.test(view.querySelector('.flex-levers [data-role="assumptions"] .info-btn')?.getAttribute('data-info-text') || ''));
    t('flex: keine rohen Schlüssel, kein undefined', !/flex\.[a-z]/.test(view.textContent) && !/undefined|NaN/.test(view.textContent));
    // zusammengesetzte Schlüssel: jede Art × jedes Fenster, das der Server liefert, steht im Katalog
    const de = JSON.parse(readFileSync(resolve(__dir, '..', 'public', 'locales', 'de.json'), 'utf8'));
    const combos = new Set(x.levers.flatMap(l => ['summer', 'winter'].map(s => l.window?.[s]?.what).filter(Boolean).map(w => `${l.kind}.${w}`)));
    t('flex: Satz für jede Art und jedes Fenster im Katalog', [...combos].every(k => typeof de.flex.actions[k.split('.')[0]]?.[k.split('.')[1]] === 'string'), [...combos].join());

    // v3.6.0 (Paket flexplus) — inkl. USt, das Auto mit seinen Steckzeiten aus evcc
    t('flex: Karte „Beträge inkl. USt“', /inkl\. USt/.test(view.querySelector('.ws-card__footer')?.textContent || ''));
    t('flex: Summe und Obergrenze mit Umsatzsteuer', /inkl\. USt/.test(view.querySelector('.flex-levers')?.textContent || '')
      && /19\s?%\s?Umsatzsteuer/.test(view.querySelector('.flex-levers')?.textContent || ''));
    t('flex: Auto mit Steckzeiten aus evcc (Schild und Satz)', x.ev_availability?.basis === 'sessions'
      && !!view.querySelector('.flex-levers [data-availability="sessions"]')
      && new RegExp(`Steckzeiten aus ${x.ev_availability.sessions} Ladevorgängen`).test(view.querySelector('[data-role="ev-basis"]')?.textContent || ''));
    t('flex: große Zahl = summary vom Server', big === fmt.eur0(x.summary.eur) && x.summary.real === true);
    // Nachtrag — reiner Börsenanteil sagt „netto, ohne USt“: Ampel, Zeitfenster, Nachrechnung je Zähler, Speicher
    t('flex: Ampel-Spanne „netto, ohne USt“', /netto, ohne USt/.test(view.querySelector('#flex-ampel [data-role="ampel-range"]')?.textContent || '')
      && /netto, ohne USt/.test(view.querySelector('#flex-ampel')?.textContent || ''));
    t('flex: Zeitfenster nach Börsenpreis mit Schild „netto, ohne USt“', !!view.querySelector('#flex-windows [data-role="flex-windows-body"] > p [data-net]')
      && /\(netto\)/.test(view.querySelector('#flex-windows thead')?.textContent || ''));
    const netCards = [...view.querySelectorAll('.flex-check .card')].filter(c => c.querySelector('.card__title [data-net]'));
    const netWanted = api.meters.filter(m => m.total).length + (api.battery ? 1 : 0);
    t('flex: Nachrechnung je Zähler und Speicher mit Schild „netto, ohne USt“', netWanted >= 4 && netCards.length === netWanted
      && /ohne USt/.test(view.querySelector('.flex-check .flex-check__lead')?.textContent || ''), `${netCards.length}/${netWanted} Karten`);
    t('flex: Modul 3 ohne Netto-Schild (Beträge am Vertrag)', [...view.querySelectorAll('.flex-check .card')]
      .filter(c => /Modul 3/.test(c.querySelector('.card__title')?.textContent || '')).every(c => !c.querySelector('[data-net]')));

    // v3.6.0 (Paket flexplus) — Kachel „Dein Hebel“ auf der Übersicht: dieselbe Zahl, nachgeladen
    const dash = await renderView(`${ROOT}/views/dashboard.js`);
    let tile = null;
    for (let i = 0; i < 40 && !tile; i++) { await new Promise(r => setTimeout(r, 100)); tile = dash.view.querySelector('[data-role="flex-lever"]'); }
    // v3.13.0 — aus dem Stand abgeleitet: Die Kachel nimmt das Vorjahr, sonst das Jahr davor (leverTileFor); die
    // Viertelstunden des Beispielhaushalts reichen nicht in jedes Vorjahr (ab 2027 fehlt 2026)
    let sum = null;
    for (const y of [new Date().getFullYear() - 1, new Date().getFullYear() - 2]) {
      sum = (await (await fetch(`${HOST}/api/flexibility?year=${y}&summary=1`)).json()).data;
      if (sum?.summary?.measured && sum.summary.eur >= 1) break;
    }
    const measured = !!sum?.summary?.measured && sum.summary.eur >= 1;
    t(`dashboard: Kachel „Dein Hebel“ ${measured ? 'mit Viertelstunden' : 'fehlt ohne Viertelstunden in den zwei Vorjahren'}`, measured ? !!tile : !tile, `${sum?.year}: ${sum?.summary?.eur}`);
    if (measured) {
      t('dashboard: Kachel zeigt die Zahl des Servers, inkl. USt', (tile?.querySelector('.dash-lever__big')?.textContent || '') === fmt.eur0(sum.summary.eur)
        && /inkl\. USt/.test(tile?.textContent || ''));
      // v3.15.0 (Feinschliff F2, A5-06) — Kennzahl-Kachel wie die Nachbarn, die ganze Kachel ist der Link; der
      // Handlungssatz steht auf der Seite Flexibilität
      t('dashboard: Kachel im Raster der übrigen, als Kennzahl-Kachel mit Link', !!tile?.closest('.raster') && tile.matches(`a.zahl-link[href="#/flexibility?year=${sum.year}"]`)
        && !!tile.querySelector('.kpi .kpi__value.ton-ok') && !tile.querySelector('.dash-lever__action, .card__head, .btn'));
    }
    if (measured && sum.year === 2025) t('dashboard: dieselbe Zahl wie die Ergebniskarte der Seite', (tile?.querySelector('.dash-lever__big')?.textContent || '') === big);

    const rp = await renderView(`${ROOT}/views/report-print.js`, [], { query: new URLSearchParams('year=2025&flex=1') });
    await new Promise(r => setTimeout(r, 300));
    const page = rp.view.querySelector('.report-print__flex-page');
    t('flex: Jahresbericht mit Seite „Flexibilität“ (flex=1)', !!page && page.querySelectorAll('.flex-band').length === 2 && !!page.querySelector('.ws-card'));
    t('flex: Jahresbericht-Seite ohne Rohschlüssel', !/(flex|report)\.[a-z]/.test(page?.textContent || ''));
    t('flex: Jahresbericht-Seite sagt inkl. USt und nennt die Steckzeiten', /inkl\. USt/.test(page?.textContent || '')
      && /Steckzeiten aus/.test(page?.textContent || ''));
    t('flex: Jahresbericht-Seite kennzeichnet die ct-Werte „netto, ohne USt“', /Börsenanteil netto, ohne USt/.test(page?.textContent || '')
      && /\(netto\)/.test(page?.querySelector('table thead')?.textContent || ''));
    t('flex: Jahresbericht-Thema Flexibilität: Beträge netto ohne USt', /netto ohne USt/.test(rp.view.querySelector('.report-print__flex')?.textContent || ''));
    const rp0 = await renderView(`${ROOT}/views/report-print.js`, [], { query: new URLSearchParams('year=2025') });
    await new Promise(r => setTimeout(r, 300));
    t('flex: ohne flex=1 keine Seite', !rp0.view.querySelector('.report-print__flex-page'));
  } catch (e) { t('flex: Beispielhaushalt', false, e.message); }

  // ── 20. v3.6.0 (Paket einpers) — Standardwerte gelten als „fehlt“, Beispielhaushalt mit Vergleichswerten ──
  // Nach 19 (der Beispielhaushalt dort hat Fläche und Personen eingetragen)
  try {
    const patch = (body) => fetch(`${HOST}/api/settings`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
    await patch({ wohnflaeche_m2: null });
    // Nachtrag: Effizienzklasse rechnet weiter mit 100 m², sagt es aber mit Link zum Feld
    {
      const dash0 = await renderView(`${ROOT}/views/figures.js`);
      await new Promise(r => setTimeout(r, 600));
      const note = dash0.view.querySelector('.dash-insight [data-role="area-assumed"]');
      t('einpers: Effizienz mit angenommener Fläche — Hinweis mit Link zum Feld', /angenommenen 100 m²/.test(note?.textContent || '')
        && note.querySelector('a')?.getAttribute('href') === '#/household/building?field=wohnflaeche_m2', note?.textContent.replace(/\s+/g, ' ').trim() || 'kein Hinweis');
    }
    const { view } = await renderView(`${ROOT}/views/settings.js`, [], { household: { page: 'building' } });
    const area = view.querySelector('[data-key="wohnflaeche_m2"]');
    t('einpers: Wohnfläche ohne Eintrag leer, Default als Platzhalter, Satz dazu', area?.value === '' && area.getAttribute('placeholder') === '100'
      && /Noch nicht eingetragen.*100 m²/.test(view.querySelector('#set-wohnflaeche_m2-assumed')?.textContent || '')
      && (area.getAttribute('aria-describedby') || '').includes('set-wohnflaeche_m2-assumed'), `${area?.value}|${area?.getAttribute('placeholder')}`);
    t('einpers: eingetragene Personen stehen im Feld, ohne Satz', view.querySelector('[data-key="wasser_personen_anzahl"]')?.value === '4' && !view.querySelector('#set-wasser_personen_anzahl-assumed'));
    area.value = '100';
    area.dispatchEvent(new global.window.Event('input', { bubbles: true }));
    view.querySelector('#btn-save')?.click();
    await new Promise(r => setTimeout(r, 300));
    const after = (await (await fetch(`${HOST}/api/settings`)).json()).data;
    t('einpers: 100 m² bewusst eingetragen zählt, der Satz verschwindet', !after.assumed_keys.includes('wohnflaeche_m2') && after.wohnflaeche_m2 === 100
      && !view.querySelector('#set-wohnflaeche_m2-assumed'), JSON.stringify(after.assumed_keys));

    const imp = await fetch(`${HOST}/api/demo/import`, { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ force: true, persona: 'eigenheim-klassisch' }) });
    t('einpers: Beispielhaushalt „Eigenheim klassisch“ geladen', imp.ok, `HTTP ${imp.status}`);
    const dash = await renderView(`${ROOT}/views/figures.js`);
    await new Promise(r => setTimeout(r, 600));
    const card = dash.view.querySelector('[data-role="comparison"]');
    const ratings = [...(card?.querySelectorAll('.cmp-row') || [])].map(r => r.dataset.rating);
    // v3.13.0 — aus dem Stand abgeleitet: Die Einordnung bleibt beim Kalenderjahr; am 1. Januar hat es noch keine
    // Daten, dann tragen die Zeilen keine Ampel (wie die Schnittstelle sagt)
    const cmpApi = (await (await fetch(`${HOST}/api/benchmarks/comparison`)).json()).data || {};
    const apiRated = [cmpApi.strom?.rating, ...(cmpApi.heating || []).filter(h => h.own_value != null).map(h => h.rating), cmpApi.water?.rating].filter(Boolean).length;
    t(`einpers: Eigenheim klassisch zeigt ${apiRated === 3 ? 'die volle Ampel (Strom, Heizung, Wasser)' : `die Ampel der Schnittstelle (${apiRated} von 3 im Jahr ${cmpApi.year})`}, ohne Einladung`,
      (apiRated === 3 ? ratings.length === 3 && ratings.every(r => r !== 'none') : ratings.filter(r => r !== 'none').length === apiRated)
      && !card?.querySelector('[data-role="cmp-invite"]'), ratings.join(','));

    // Nachtrag: Druckansicht des Jahresberichts nennt die angenommene Fläche auf der Effizienzseite
    await patch({ wohnflaeche_m2: null });
    const rpA = await renderView(`${ROOT}/views/report-print.js`, [], { query: new URLSearchParams('year=2025') });
    await new Promise(r => setTimeout(r, 400));
    const rpNote = rpA.view.querySelector('.report-print__utility[data-utility="gas"] [data-role="area-assumed"]');
    t('einpers: Druckansicht — Effizienzseite nennt die angenommene Fläche', /angenommenen Wohnfläche von 100 m²/.test(rpNote?.textContent || ''), rpNote?.textContent || 'kein Satz');

    // Nachtrag: CO₂-Aufteilung der Mieterin ohne Fläche (Mietverhältnis leer, nichts eingetragen)
    const impM = await fetch(`${HOST}/api/demo/import`, { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ force: true, persona: 'mieterin' }) });
    const tens = (await (await fetch(`${HOST}/api/tenancies`)).json()).data || [];
    for (const x of tens) await fetch(`${HOST}/api/tenancies/${encodeURIComponent(x.id)}`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ wohnflaeche_m2: null }) });
    await patch({ wohnflaeche_m2: null });
    const tv = await renderView(`${ROOT}/views/tenancy.js`, [], { query: new URLSearchParams() });
    await new Promise(r => setTimeout(r, 600));
    const tnote = tv.view.querySelector('[data-role="area-assumed"]');
    // v3.13.0 — aus dem Stand abgeleitet: Die Seite zeigt das Vorjahr; im Januar fehlt dafür oft noch die Abrechnung
    // (die Beispieldaten laufen mit dem Tag mit), dann sagt die Karte das statt einer Aufteilung
    const i18nMod = await import(`${ROOT}/lib/i18n.js`);
    const splitPrev = (await (await fetch(`${HOST}/api/co2-split?year=${new Date().getFullYear() - 1}`)).json()).data;
    const splitShown = !!splitPrev?.case && splitPrev?.stage != null;
    t(`einpers: CO₂-Aufteilung mit angenommener Fläche — ${splitShown ? 'Hinweis mit Link ins Mietverhältnis' : 'ohne Abrechnung des Vorjahres: „keine Daten“ statt Aufteilung'}`, impM.ok && tens.length > 0
      && (splitShown ? tnote?.querySelector('a')?.getAttribute('href') === '#/tenancy?field=wohnflaeche_m2'
        : !tnote && (tv.view.querySelector('[data-role="co2-split"]')?.textContent || '').includes(i18nMod.t('co2split.noData'))),
      tnote?.textContent.replace(/\s+/g, ' ').trim() || `kein Hinweis (Aufteilung ${splitShown ? 'da' : 'ohne Daten'})`);
    const tj = await renderView(`${ROOT}/views/tenancy.js`, [], { query: new URLSearchParams('field=wohnflaeche_m2') });
    for (let i = 0; i < 30 && global.document.activeElement?.id !== 'tf-area'; i++) await new Promise(r => setTimeout(r, 50));
    t('einpers: Link öffnet das Mietverhältnis mit dem Flächenfeld im Fokus', global.document.activeElement?.id === 'tf-area', global.document.activeElement?.id || '–');
    global.document.querySelector('.modal [data-act="cancel"]')?.click();
    void tj;
  } catch (e) { t('einpers: Einordnung', false, e.message); }

  // ── 21. v3.7.0 (Paket zustaendig) — Zuständig an Zählern und Verträgen, Fristen erben ──
  // Lädt selbst Eigenheim klassisch (Gaszähler: Jonas, Gasvertrag: Sabine, Eichfristen am Zähler)
  try {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const click = (el) => el?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
    const imp = await fetch(`${HOST}/api/demo/import`, { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ force: true, persona: 'eigenheim-klassisch' }) });
    const people = (await (await fetch(`${HOST}/api/people`)).json()).data || [];
    const idOf = (name) => people.find(p => p.name === name)?.id;
    t('zustaendig: Beispielhaushalt geladen, Personen da', imp.ok && !!idOf('Jonas') && !!idOf('Sabine'));
    // aktive Verbrauchsarten des neuen Haushalts (der Zwischenspeicher hält noch die vorigen)
    const st = await import(`${ROOT}/state.js`);
    st.invalidateSettings();
    st.invalidateUtilities();
    try { localStorage.removeItem('et-assignee-filter'); } catch { /* egal */ }

    const mv = await renderView(`${ROOT}/views/meters.js`, ['gas']);
    const card = [...mv.view.querySelectorAll('.meter-card')].find(c => c.textContent.includes('Gaszähler'));
    t('zustaendig: Zählerkarte mit Chip der Zuständigen', /Jonas/.test(card?.querySelector('.chip--assignee')?.textContent || ''));
    click(card?.querySelector('[data-edit-meter]'));
    for (let i = 0; i < 40 && !global.document.querySelector('#mf-assignee'); i++) await sleep(25);
    const ms = global.document.querySelector('#mf-assignee');
    t('zustaendig: Zählerformular — Auswahl „Zuständig“ mit den Personen, Jonas gewählt', ms?.value === idOf('Jonas')
      && [...(ms?.options || [])].map(o => o.textContent).includes('Sabine') && ms.options[0].value === '');
    global.document.querySelector('.modal [data-act="cancel"]')?.click();

    const cv = await renderView(`${ROOT}/views/contracts.js`, ['gas']);
    const ccard = cv.view.querySelector('[data-contract-id="c_gas_fix"]');
    t('zustaendig: Vertragskarte mit Chip der Zuständigen', /Sabine/.test(ccard?.querySelector('.chip--assignee')?.textContent || ''));
    click(ccard?.querySelector('[data-edit-contract]'));
    for (let i = 0; i < 40 && !global.document.querySelector('#cf-assignee'); i++) await sleep(25);
    t('zustaendig: Vertragsformular — Sabine gewählt, Satz zu den Fristen', global.document.querySelector('#cf-assignee')?.value === idOf('Sabine')
      && /Kündigungsfrist/.test(global.document.querySelector('#cf-assignee-hint')?.textContent || ''));
    global.document.querySelector('.modal [data-act="cancel"]')?.click();

    const rv = await renderView(`${ROOT}/views/reminders.js`);
    const row = [...rv.view.querySelectorAll('tbody tr')].find(r => r.textContent.includes('Eichung Gaszähler'));
    t('zustaendig: Eichfrist erbt die Person des Zählers (Chip „über den Zähler“)', /Jonas/.test(row?.textContent || '')
      && !!row?.querySelector('.chip--via') && /über den Zähler/.test(row?.textContent || ''));
    click(row?.querySelector('[data-edit]'));
    for (let i = 0; i < 40 && !global.document.querySelector('#f-meter'); i++) await sleep(25);
    const fm = global.document.querySelector('#f-meter');
    const inh = global.document.querySelector('[data-role="assignee-inherit"]');
    t('zustaendig: Termin-Dialog — Zähler gewählt, Satz „Ohne Eintrag zuständig: Jonas“', fm?.value === 'gas|m_gas_haus'
      && /Ohne Eintrag zuständig: Jonas/.test(inh?.textContent || ''), `${fm?.value}|${inh?.textContent}`);
    const fa = global.document.querySelector('#f-assignee');
    fa.value = 'Thomas';
    fa.dispatchEvent(new global.window.Event('input', { bubbles: true }));
    t('zustaendig: mit eigenem Eintrag entfällt der Satz', inh?.hidden === true && inh.textContent === '');
    fa.value = '';
    fa.dispatchEvent(new global.window.Event('input', { bubbles: true }));
    fm.value = '';
    fm.dispatchEvent(new global.window.Event('change', { bubbles: true }));
    click(global.document.querySelector('.modal [data-act="save"]'));
    let saved = null;
    for (let i = 0; i < 40; i++) {
      await sleep(50);
      saved = ((await (await fetch(`${HOST}/api/reminders`)).json()).data || []).find(r => r.title === 'Eichung Gaszähler');
      if (saved && !saved.meter_id) break;
    }
    t('zustaendig: Termin ohne Zähler gespeichert — erbt nichts mehr', !!saved && !saved.meter_id && saved.assignee_inherited === null);
    // neue Eichfrist: der einzige Gaszähler ist vorgewählt, solange niemand wählt
    const rv2 = await renderView(`${ROOT}/views/reminders.js`);
    click(rv2.view.querySelector('#rem-add'));
    const cat = global.document.querySelector('#f-cat');
    cat.value = 'gaszaehler_eichung';
    cat.dispatchEvent(new global.window.Event('change', { bubbles: true }));
    t('zustaendig: neue Eichfrist — einziger passender Zähler vorgewählt, Satz zur Person',
      global.document.querySelector('#f-meter')?.value === 'gas|m_gas_haus'
        && /Jonas/.test(global.document.querySelector('[data-role="assignee-inherit"]')?.textContent || ''));
    global.document.querySelector('.modal [data-act="cancel"]')?.click();

    const ov = await renderView(`${ROOT}/views/contracts-overview.js`);
    for (let i = 0; i < 40 && ov.view.querySelector('.loading'); i++) await sleep(25);
    const gasRow = ov.view.querySelector('.contract-overview[data-utility="gas"] .contract-overview__row');
    t('zustaendig: Verträge & Abschläge — Chip „über den Vertrag“ und Filter', /Sabine/.test(gasRow?.textContent || '')
      && /über den Vertrag/.test(gasRow?.textContent || '') && !!ov.view.querySelector('#co-assignee option[value="name:sabine"]'));
    const fsel = ov.view.querySelector('#co-assignee');
    fsel.value = 'none';
    fsel.dispatchEvent(new global.window.Event('change', { bubbles: true }));
    t('zustaendig: Filter „Ohne Zuständigkeit“ blendet Gas (Sabine) aus und nennt es', !ov.view.querySelector('.contract-overview[data-utility="gas"]')
      && !!ov.view.querySelector('.contract-overview[data-utility="strom"]') && !!ov.view.querySelector('[data-role="assignee-hidden"]'));
    try { localStorage.removeItem('et-assignee-filter'); } catch { /* egal */ }

    const ev = (await (await fetch(`${HOST}/api/agenda?days=365`)).json()).data?.events || [];
    const sources = new Set(ev.map(e => e.assignee_source));
    t('zustaendig: Agenda — Fristen tragen die Herkunft (Vertrag, Zähler)', sources.has('contract') && sources.has('meter'), [...sources].join(','));
  } catch (e) { t('zustaendig: Zuständig an Zählern und Verträgen', false, e.message); }

  // ── 22. v3.7.0 (Paket nachzuege) — Kosten ohne Bonus, Sonstige Gutschrift, Gas-Umrechnung,
  //        Flexibilität mit eigenen Werten, Modul 3 netto ──
  try {
    const patch = (body) => fetch(`${HOST}/api/settings`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
    const impS = await fetch(`${HOST}/api/demo/import`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ force: true }) });
    t('nachzuege: Beispieldaten (Schaufenster) geladen', impS.ok, `HTTP ${impS.status}`);
    const { fmt } = await import(`${ROOT}/lib/format.js`);
    const apiMod = await import(`${ROOT}/api.js`);
    // (1) Kachel „Kosten“ ohne Bonus, der Bonus als eigene Zeile — im Jahr mit Bonus
    const gasMeters = await apiMod.api.meters('gas');
    const cons = await apiMod.api.meterConsumption('gas', gasMeters[0].id);
    const byYear = {};
    for (const m of cons.monthly || []) { byYear[m.year] ??= { cost: 0, bonus: 0, n: 0 }; byYear[m.year].cost += m.cost || 0; byYear[m.year].bonus += m.bonus_eur || 0; byYear[m.year].n++; }
    const bonusYear = Object.keys(byYear).find(y => byYear[y].bonus > 0);
    t('nachzuege: Beispieldaten mit Bonus bei Gas (Vorbedingung)', !!bonusYear);
    const uv = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams(`year=${bonusYear}`) });
    await new Promise(r => setTimeout(r, 700));
    const y = byYear[bonusYear];
    const costTxt = uv.view.querySelector('[data-role="kpi-cost"]')?.textContent || '';
    t('nachzuege: Kachel „Kosten“ ohne Bonus', costTxt === fmt.eur(y.cost + y.bonus), `${costTxt} / ${fmt.eur(y.cost + y.bonus)}`);
    const bonusTxt = uv.view.querySelector('[data-role="kpi-bonus"]')?.textContent || '';
    t('nachzuege: Bonus als eigene Zeile mit Datum', /^Bonus −/.test(bonusTxt) && /\d{2}\.\d{2}\.\d{4}/.test(bonusTxt), bonusTxt);
    t('nachzuege: Ø je Monat ohne Bonus', (uv.view.querySelector('[data-role="kpi-cost"]')?.nextElementSibling?.textContent || '').includes(fmt.eur((y.cost + y.bonus) / y.n)));
    t('nachzuege: ⓘ erklärt Kachel, Saldo und Ø', /Saldo rechnet ihn ein/.test(uv.view.querySelector('[data-role="kpi-cost"]')?.parentElement?.querySelector('[data-info-text]')?.dataset.infoText || ''));
    // (2) Vertragsformular: Sonstige Gutschrift mit Notiz; die Notiz eines Bonus bleibt erhalten
    const cv = await renderView(`${ROOT}/views/contracts.js`, ['gas']);
    await new Promise(r => setTimeout(r, 400));
    const withBonus = (await apiMod.api.contracts('gas')).find(c => (c.bonuses || []).some(b => b.label));
    cv.view.querySelector(`[data-edit-contract="${withBonus?.id}"]`)?.click();
    await new Promise(r => setTimeout(r, 400));
    const form = global.document.querySelector('#modal-root #contract-form');
    const brow = form?.querySelector('.bonus-row');
    t('nachzuege: Bonus mit Art „Sonstige Gutschrift“', !!brow?.querySelector('[data-role="type"] option[value="sonstige"]')
      && brow.querySelector('[data-role="type"] option[value="sonstige"]').textContent === 'Sonstige Gutschrift');
    t('nachzuege: Notizfeld zeigt die gespeicherte Notiz', brow?.querySelector('[data-role="note"]')?.value === withBonus.bonuses.find(b => b.label).label,
      brow?.querySelector('[data-role="note"]')?.value);
    // (3) Gas: die heute geltende Umrechnung mit ⓘ und Verweis auf die Einstellung
    const gf = form?.querySelector('[data-role="gas-factor-note"]');
    t('nachzuege: Gas-Umrechnung im Vertragsformular', /Umrechnung heute: .*kWh\/m³/.test(gf?.textContent || '')
      && gf.querySelector('a')?.getAttribute('href') === '#/household/utilities' && /Netz/.test(gf.querySelector('[data-info-text]')?.dataset.infoText || ''),
      gf?.textContent.replace(/\s+/g, ' ').trim().slice(0, 120));
    t('nachzuege: Vertragskarte nennt die Boni mit Art', !!cv.view.querySelector('[data-role="contract-bonuses"]')
      && /Bonus \(/.test(cv.view.querySelector('[data-role="contract-bonuses"]')?.textContent || ''));
    // Speichern behält die Notiz (vorher ging sie beim Speichern verloren) und nimmt die neue Art an
    const keptLabel = withBonus.bonuses.find(b => b.label).label;
    const btype = brow?.querySelector('[data-role="type"]');
    if (btype) { btype.value = 'sonstige'; btype.dispatchEvent(new global.window.Event('change', { bubbles: true })); }
    // JSDOM kennt den Namenszugriff `form.provider` nicht (der Browser schon): nachrüsten
    for (const el of form?.elements || []) {
      if (el.name && !(el.name in form)) Object.defineProperty(form, el.name, { get: () => form.elements.namedItem(el.name), configurable: true });
    }
    global.document.querySelector('#modal-root [data-act="save"]')?.click();
    for (let i = 0; i < 30 && global.document.querySelector('#modal-root #contract-form'); i++) await new Promise(r => setTimeout(r, 50));
    const saved = (await apiMod.api.contracts('gas')).find(c => c.id === withBonus.id);
    const savedB = (saved?.bonuses || []).find(b => b.label === keptLabel);
    t('nachzuege: Speichern behält die Notiz und speichert „Sonstige Gutschrift“', !global.document.querySelector('#modal-root #contract-form')
      && savedB?.type === 'sonstige', JSON.stringify(saved?.bonuses));
    // Tarifvergleich (Rückblick): welche Boni im Betrag stecken, mit Art und Notiz
    const tv = await renderView(`${ROOT}/views/tariff.js`);
    await new Promise(r => setTimeout(r, 300));
    const tUtil = tv.view.querySelector('#t-util');
    if (tUtil) { tUtil.value = 'gas'; tUtil.dispatchEvent(new global.window.Event('change', { bubbles: true })); }
    await new Promise(r => setTimeout(r, 700));
    const tBonus = [...tv.view.querySelectorAll('#t-retro [data-role="tariff-bonus"]')].map(e => e.textContent).join(' | ');
    t('nachzuege: Tarifvergleich nennt den Bonus mit Art, Datum und Notiz',
      /(Bonus \([^)]+\)|Sonstige Gutschrift) −[\d.,]+\s€ am \d{2}\.\d{2}\.\d{4} \([^)]+\)/.test(tBonus), tBonus || 'keine Zeile');
    // (4) Strom: Modul 3 mit Schalter „ohne USt“, keine Gasumrechnung
    const sv = await renderView(`${ROOT}/views/contracts.js`, ['strom']);
    await new Promise(r => setTimeout(r, 400));
    sv.view.querySelector('[data-action="new-contract"]')?.click();
    await new Promise(r => setTimeout(r, 400));
    const sform = global.document.querySelector('#modal-root #contract-form');
    const net = sform?.querySelector('[data-role="grid-tou"] [data-role="tou-net"]');
    t('nachzuege: Modul 3 mit Schalter „ohne USt“ (aus = brutto)', !!net && net.checked === false && net.closest('label')?.matches('.check'));
    t('nachzuege: Strom ohne Gasumrechnung', !sform?.querySelector('[data-role="gas-factor-note"]'));
    global.document.querySelector('.modal [data-act="cancel"]')?.click();
    // gespeichert: der Schalter kommt als `net: true` am Vertrag an
    const stromC = (await apiMod.api.contracts('strom')).find(c => !c.is_shadow && sv.view.querySelector(`[data-edit-contract="${c.id}"]`));
    sv.view.querySelector(`[data-edit-contract="${stromC?.id}"]`)?.click();
    await new Promise(r => setTimeout(r, 400));
    const eform = global.document.querySelector('#modal-root #contract-form');
    const touBox = eform?.querySelector('[data-role="grid-tou"]');
    if (touBox) {
      touBox.querySelector('[data-role="tou-standard"]').value = '8';
      touBox.querySelector('[data-role="tou-net"]').checked = true;
    }
    for (const el of eform?.elements || []) {
      if (el.name && !(el.name in eform)) Object.defineProperty(eform, el.name, { get: () => eform.elements.namedItem(el.name), configurable: true });
    }
    global.document.querySelector('#modal-root [data-act="save"]')?.click();
    for (let i = 0; i < 30 && global.document.querySelector('#modal-root #contract-form'); i++) await new Promise(r => setTimeout(r, 50));
    const touSaved = (await apiMod.api.contracts('strom')).find(c => c.id === stromC?.id)?.grid_tou;
    t('nachzuege: Modul 3 „ohne USt“ wird gespeichert', touSaved?.net === true && Number(touSaved?.standard_ct) === 8, JSON.stringify(touSaved));
    if (global.document.querySelector('#modal-root #contract-form')) global.document.querySelector('.modal [data-act="cancel"]')?.click();
    // (5) Einstellungen: Flexibilität mit Beispielwerten als Platzhalter
    await patch({ flex_washer_kwh_per_cycle: null, flex_dishwasher_cycles_per_week: null });
    const st = await renderView(`${ROOT}/views/settings.js`, [], { household: { page: 'utilities' } });
    await new Promise(r => setTimeout(r, 300));
    const dish = st.view.querySelector('[data-key="flex_dishwasher_cycles_per_week"]');
    t('nachzuege: Flexibilität — leeres Feld, Beispielwert als Platzhalter und Satz', dish?.value === '' && dish.getAttribute('placeholder') === '5'
      && /Beispielwert 5/.test(st.view.querySelector('#set-flex_dishwasher_cycles_per_week-assumed')?.textContent || ''), `${dish?.value}|${dish?.getAttribute('placeholder')}`);
    t('nachzuege: Steckzeit des Autos ohne Platzhalter-Satz (leer = ganzer Ladetag)', st.view.querySelector('[data-key="flex_ev_plugged_from"]')?.value === ''
      && !st.view.querySelector('#set-flex_ev_plugged_from-assumed'));
    t('nachzuege: Stichtag eindeutig „erster Tag der Abrechnungsperiode“', /erster Tag der Abrechnungsperiode/.test(st.view.querySelector('label[for="set-billing_cycle_anchor_gas"]')?.textContent || '')
      && /01-09 heißt 1\.9\. bis 31\.8\./.test(st.view.textContent));
    // (6) Flexibilität: eigener Wert statt Beispielwert
    const impM = await fetch(`${HOST}/api/demo/import`, { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ force: true, persona: 'eigenheim-modern' }) });
    await patch({ flex_dishwasher_cycles_per_week: 7 });
    const fv = await renderView(`${ROOT}/views/flexibility.js`, [], { query: new URLSearchParams('year=2025') });
    await new Promise(r => setTimeout(r, 500));
    const dishRow = fv.view.querySelector('.flex-levers tr[data-lever="dishwasher"]');
    t('nachzuege: Flexibilität nennt den eigenen Wert', impM.ok && !!dishRow?.querySelector('.flex-tag--own') && !dishRow.querySelector('.flex-tag--assumed'));
    // v3.15.0 (Feinschliff fs3, A5-13) — die Annahmen stehen im ⓘ am ersten Satz von „Dein Hebel“
    const assumedTxt = fv.view.querySelector('[data-role="assumptions"] .info-btn')?.getAttribute('data-info-text') || '';
    t('nachzuege: Annahmen je Teil Beispielwert oder eigener Wert', /Spülmaschine 1 kWh je Gang, 7 Gänge je Woche \(eigener Wert\)/.test(assumedTxt)
      && /\(Beispielwert\)/.test(assumedTxt), assumedTxt);
    await patch({ flex_dishwasher_cycles_per_week: null });
  } catch (e) { t('nachzuege: v3.7.0', false, e.message); }

  // ── 23. v3.7.0 (Integration nachzuege) — Belege am Vertrag: Dateiname, Link zum Öffnen,
  //        ohne Namen „Beleg 2“; ein Vertrag ohne Belege zeigt keine Zeile ──
  try {
    const jpost = (path, method, body, type = 'application/json') => fetch(`${HOST}${path}`, { method, headers: { 'Content-Type': type }, body });
    const impB = await jpost('/api/demo/import', 'POST', JSON.stringify({ force: true }));
    t('belege: Schaufenster geladen', impB.ok, `HTTP ${impB.status}`);
    const pdf = (tag) => `%PDF-1.4\n% render attachments ${tag}\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n`;
    const a1 = (await (await jpost('/api/attachments?kind=other&name=Stromvertrag-Beispiel.pdf', 'POST', pdf('a'), 'application/pdf')).json()).data?.id;
    const a2 = (await (await jpost('/api/attachments?kind=other', 'POST', pdf('b'), 'application/pdf')).json()).data?.id;
    // der Dateiname kommt vom Hochladen — er darf nicht als HTML in die Seite
    const a3 = (await (await jpost(`/api/attachments?kind=other&name=${encodeURIComponent('<i>kursiv<i>.pdf')}`, 'POST', pdf('c'), 'application/pdf')).json()).data?.id;
    const scs = ((await (await fetch(`${HOST}/api/utility/strom/contracts`)).json()).data || []).filter(c => !c.is_shadow);
    const target = scs[0];
    const upd = await jpost(`/api/utility/strom/contracts/${encodeURIComponent(target?.id)}`, 'PATCH', JSON.stringify({ attachment_ids: [a1, a2, a3] }));
    t('belege: drei Belege am Stromvertrag gespeichert (Vorbedingung)', !!a1 && !!a2 && !!a3 && upd.ok && scs.length >= 2, `HTTP ${upd.status}, ${scs.length} Verträge`);
    const st = await import(`${ROOT}/state.js`);
    st.invalidateSettings(); st.invalidateUtilities();
    const cv = await renderView(`${ROOT}/views/contracts.js`, ['strom']);
    for (let i = 0; i < 40 && cv.view.querySelector('.loading'); i++) await new Promise(r => setTimeout(r, 25));
    const docs = cv.view.querySelector(`[data-contract-id="${target?.id}"] [data-role="contract-documents"]`);
    const links = [...(docs?.querySelectorAll('a[data-attachment]') || [])];
    t('belege: Vertragskarte nennt die Belege mit Dateinamen', /^Belege:/.test(docs?.textContent.trim() || '') && links.length === 3
      && /Stromvertrag-Beispiel\.pdf/.test(links[0]?.textContent || '') && /Beleg 2/.test(links[1]?.textContent || ''), docs?.textContent.replace(/\s+/g, ' ').trim() || 'keine Zeile');
    t('belege: Dateiname als Text, nicht als HTML', !!links[2] && !links[2].querySelector('i') && links[2].textContent.includes('<i>kursiv<i>.pdf'), links[2]?.innerHTML);
    t('belege: Link öffnet den Beleg in einem neuen Tab', links.every(a => /api\.php\/api\/attachments\/att_[0-9a-f]{16}$/.test(a.getAttribute('href') || '')
      && a.getAttribute('target') === '_blank' && a.getAttribute('rel') === 'noopener') && links[0]?.getAttribute('title') === 'Stromvertrag-Beispiel.pdf öffnen',
      links.map(a => a.getAttribute('href')).join(' '));
    const other = cv.view.querySelector(`[data-contract-id="${scs.find(c => !(c.attachment_ids || []).length && c.id !== target?.id)?.id}"]`);
    t('belege: Vertrag ohne Belege ohne Zeile', !!other && !other.querySelector('[data-role="contract-documents"]'));
    // Zusammenführen (contracts.js): Bonuszeile des Wasservertrags mit Art (#35) und beschrifteten Feldern (Qualität)
    const wv = await renderView(`${ROOT}/views/contracts.js`, ['wasser']);
    for (let i = 0; i < 40 && wv.view.querySelector('.loading'); i++) await new Promise(r => setTimeout(r, 25));
    wv.view.querySelector('[data-action="new-contract"]')?.click();
    for (let i = 0; i < 40 && !global.document.querySelector('.modal [data-group="bonuses"]'); i++) await new Promise(r => setTimeout(r, 25));
    const wrow = global.document.querySelector('.modal [data-group="bonuses"] tbody tr');
    t('belege/zusammengeführt: Wasserbonus mit Art und beschrifteten Feldern', !!wrow?.querySelector('select[data-field="type"] option[value="sonstige"]')
      && ['credit_date', 'amount_eur', 'label'].every(f => (wrow.querySelector(`[data-field="${f}"]`)?.getAttribute('aria-label') || '') !== ''),
      wrow ? [...wrow.querySelectorAll('[data-field]')].map(e => `${e.dataset.field}:${e.getAttribute('aria-label') || '–'}`).join(' ') : 'kein Dialog');
    global.document.querySelector('.modal [data-act="cancel"]')?.click();
  } catch (e) { t('belege: Belege am Vertrag', false, e.stack || e.message); }

  // ── 24. v3.7.0 — Posteingang mit dem Beispieldokument des Schaufensters ──
  // Am Ende: Das Übernehmen ändert Bestand, auf den frühere Abschnitte bauen.
  try {
    const imp = await fetch(`${HOST}/api/demo/import`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ force: true }) });
    t('inbox: Schaufenster mit Beispieldokument geladen', imp.ok, `HTTP ${imp.status}`);
    // die Verbrauchsarten des vorigen Haushalts nicht weiterverwenden (state.js merkt sie sich)
    const st = await import(`${ROOT}/state.js`);
    st.invalidateSettings(); st.invalidateUtilities();
    const list = await renderView(`${ROOT}/views/inbox.js`, [], { query: new URLSearchParams() });
    const lv = list.view;
    const input = lv.querySelector('#inbox-file');
    t('inbox: Ablegen per Dateiauswahl (nur PDF, mehrere) und Ziehen', input?.type === 'file' && /application\/pdf/.test(input.getAttribute('accept') || '')
      && input.hasAttribute('multiple') && !!lv.querySelector('label#inbox-drop[for="inbox-file"]'));
    t('inbox: Hinweis aufs iPad (Dateien-App)', /Dateien-App/.test(lv.querySelector('#inbox-drop')?.textContent || ''));
    const row = lv.querySelector('#inbox-list tr[data-entry]');
    // v3.7.0 (treffsicher) — gespeichert sind 3 Marken (ohne Bestand); Arbeits- und Grundpreis
    // stehen so im Vertrag des Schaufensters, also bleibt nur der eingebaute Zahlendreher
    t('inbox: Beispieldokument in der Liste, ausgelesen mit 1 Marke (Preise wie im Vertrag)', !!row && /Rechnung · Nordwind Energie GmbH · 31\.12\.2025/.test(row.textContent) && !/\.pdf/.test(row.textContent)
      && /Ausgelesen · 1 Feld prüfen/.test(row.textContent) && /Rechnung/.test(row.textContent), row?.textContent.replace(/\s+/g, ' ').trim());
    // v3.15.0 (#124) — „Dokumente“: derselbe Name, Filter, Einzelheiten mit Dateiname und Stellen
    const docs = (await renderView(`${ROOT}/views/documents.js`, [], { query: new URLSearchParams('q=Nordwind') })).view;
    const docRow = docs.querySelector('#documents-list .documents__row');
    t('dokumente: das Beispieldokument mit lesbarem Namen, Suche aus der Adresse', /Rechnung · Nordwind Energie GmbH · 31\.12\.2025/.test(docRow?.textContent || '')
      && docs.querySelector('[data-filter="q"]')?.value === 'Nordwind' && /offen/.test(docRow.textContent), docRow?.textContent.replace(/\s+/g, ' ').trim());
    docRow?.querySelector('[data-act="doc-details"]')?.click();
    await new Promise(r => setTimeout(r, 30));
    const facts = global.document.querySelector('.documents__facts');
    t('dokumente: Einzelheiten nennen den Dateinamen', /Jahresabrechnung-Erdgas-2025\.pdf/.test(facts?.textContent || ''), facts?.textContent.replace(/\s+/g, ' ').trim());
    facts?.closest('.modal')?.querySelector('.modal__close')?.click();
    const q = docs.querySelector('[data-filter="q"]');
    if (q) { q.value = 'gibtsnicht'; q.dispatchEvent(new global.window.Event('input')); }
    t('dokumente: nichts gefunden sagt es', /Kein Dokument passt/.test(docs.querySelector('#documents-list')?.textContent || ''));
    // v3.15.0 (L-DMS) — Filter im Aufklapper der App (zu), gesetzte Filter als Marke sichtbar, ✕ hebt ihn auf
    {
      const dv2 = (await renderView(`${ROOT}/views/documents.js`, [], { query: new URLSearchParams('type=invoice') })).view;
      const ff = dv2.querySelector('section.fold[data-fold="documents-filters"]');
      const mark = dv2.querySelector('#documents-marks .documents__mark');
      t('dokumente: Filter im Aufklapper der App, zu, mit Marke', !!ff && !ff.classList.contains('fold--open') && !dv2.querySelector('details')
        && /^Art: Rechnung$/.test(mark?.textContent.trim() || '') && !dv2.querySelector('#documents-marks').hidden, mark?.textContent.trim());
      mark?.querySelector('[data-clear="type"]')?.click();
      t('dokumente: ✕ an der Marke hebt den Filter auf', !dv2.querySelector('#documents-marks .documents__mark') && dv2.querySelector('#doc-type')?.value === ''
        && !/type=/.test(global.window.location.hash), global.window.location.hash);
    }
    t('inbox: ohne Dienst der Hinweis auf qwen3.8 und 18 GB', /qwen3\.8/.test(lv.querySelector('[data-role="provider"]')?.textContent || '')
      && /18 GB/.test(lv.querySelector('[data-role="provider"]')?.textContent || ''));
    // v3.15.0 (Feinschliff fs3, A5-19) — ein Knopf je Aufgabe: „Auslesen einrichten“ steht darunter, der Hinweis ohne Link
    t('A5-19: Posteingang ohne Dienst: ein Weg zum Einrichten (Knopf), kein Link im Hinweis', !lv.querySelector('[data-role="provider"] a')
      && lv.querySelectorAll('[data-act="reading-setup"]').length === 1);
    // v3.15.0 (Feinschliff fs3, A5-21) — „PDF auswählen“ für das Handy (CSS zeigt je nach Gerät eine der beiden Zeilen)
    t('A5-21: Ablage mit „hierher ziehen“ und „PDF auswählen“', lv.querySelector('.inbox-drop__title--ziehen')?.textContent === 'PDF hierher ziehen oder auswählen'
      && lv.querySelector('.inbox-drop__title--waehlen')?.textContent === 'PDF auswählen'
      && /@media \(pointer: coarse\) and \(max-width: 600px\) \{\s*\.inbox-drop__title--ziehen \{ display: none; \}\s*\.inbox-drop__title--waehlen \{ display: block; \}/
        .test(readFileSync(resolve(__dir, '..', 'public', 'css', 'inbox.css'), 'utf8')));
    t('inbox: keine rohen Schlüssel', !/inbox\.[a-z]/.test(lv.textContent));
    const id = row?.dataset.entry;
    // v3.7.0 (Paket betrieb) — Kernaussage in der Liste, Hinweis auf Kurzbefehl, Ordner, E-Mail
    const gl = row?.querySelector('[data-role="gist"]');
    t('inbox/betrieb: Kernaussage unter dem Namen (Satz und Zahl)', !!gl && /Abrechnung 01\.01\.2025 bis 31\.12\.2025/.test(gl.textContent)
      && /Guthaben|Nachzahlung/.test(gl.textContent), gl?.textContent.trim());
    const ga = row?.querySelector('[data-gist-action]');
    t('inbox/betrieb: Knopf „Übernehmen und prüfen“ führt in die Vorschau', ga?.getAttribute('href') === `#/inbox/${encodeURIComponent(id)}`
      && /Übernehmen und prüfen/.test(ga.textContent), ga?.outerHTML);
    const ch = lv.querySelector('#inbox-channels');
    t('inbox/betrieb: „Auch ohne Browser“ mit Kurzbefehl, Ordner und E-Mail', !!ch && /Kurzbefehl/.test(ch.textContent) && /posteingang/.test(ch.textContent)
      && ['inbox-shortcut', 'inbox-folder', 'inbox-email'].every(a => [...ch.querySelectorAll('a')].some(x => (x.getAttribute('href') || '').endsWith(`?h=${a}`))),
      [...(ch?.querySelectorAll('a') || [])].map(a => a.getAttribute('href')).join(' '));

    // v3.7.0 (cloud) — Zustimmung: einzeln je Dokument, die Warteschlange einmal für
    // alle Dokumente des Laufs mit ihrer Zahl; Ziel und Hinweis im Dialog; nichts gemerkt
    try {
      const jpost = (path, method, body) => fetch(`${HOST}${path}`, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
      const on = await jpost('/api/inbox/cloud', 'PATCH', { enabled: true, provider: 'anthropic', api_key: 'sk-ant-test-render-0000' });
      const added = [];
      for (const tag of ['a', 'b']) {
        const pdf = `%PDF-1.4\n% render consent ${tag}\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n`;
        const r = await fetch(`${HOST}/api/inbox?name=cloud-${tag}.pdf`, { method: 'POST', headers: { 'Content-Type': 'application/pdf' }, body: pdf });
        added.push((await r.json()).data?.id);
      }
      t('inbox/cloud: eingeschaltet mit Schlüssel, zwei neue Dokumente', on.ok && added.every(Boolean));
      const cl = (await renderView(`${ROOT}/views/inbox.js`, [], { query: new URLSearchParams() })).view;
      t('inbox/cloud: Hinweis nennt den Cloud-Dienst', /Claude \(Anthropic\)/.test(cl.querySelector('[data-role="provider"]')?.textContent || ''));
      cl.querySelector('#inbox-read-all')?.click();
      await new Promise(r => setTimeout(r, 50));
      const askAll = global.document.querySelector('.modal');
      t('inbox/cloud: „Alle auslesen“ fragt einmal für alle mit ihrer Zahl, Ziel und Hinweis',
        !!askAll && /Diese 2 Dokumente gehen zum Auslesen an Claude \(Anthropic\) – api\.anthropic\.com/.test(askAll.textContent)
        && /als PDF an Claude \(Anthropic\) unter api\.anthropic\.com/.test(askAll.querySelector('[data-role="confirm-detail"]')?.textContent || '')
        && /Experimentell: noch nicht mit echten Rückmeldungen geprüft/.test(askAll.querySelector('[data-role="confirm-detail"]')?.textContent || ''),
        askAll?.textContent.replace(/\s+/g, ' ').trim().slice(0, 160));
      global.document.querySelector('.modal [data-act="cancel"]')?.click();
      await new Promise(r => setTimeout(r, 50));
      const after = (await (await fetch(`${HOST}/api/inbox`)).json()).data;
      t('inbox/cloud: abgelehnt — nichts vorgemerkt, nichts gesendet', after.queue?.queued === 0
        && added.every(i => after.entries.find(e => e.id === i)?.status === 'new'));
      const one = (await renderView(`${ROOT}/views/inbox.js`, [added[0]], { query: new URLSearchParams() })).view;
      await new Promise(r => setTimeout(r, 100));
      one.querySelector('#inbox-read')?.click();
      await new Promise(r => setTimeout(r, 50));
      const askOne = global.document.querySelector('.modal');
      t('inbox/cloud: einzeln fragt je Dokument', !!askOne && /Dieses Dokument geht zum Auslesen an Claude \(Anthropic\) – api\.anthropic\.com/.test(askOne.textContent),
        askOne?.textContent.replace(/\s+/g, ' ').trim().slice(0, 160));
      global.document.querySelector('.modal [data-act="cancel"]')?.click();
      await new Promise(r => setTimeout(r, 50));
      // eine Wahrheit: der Umschalter der Karte „Auslesen“ zeigt, wer ausliest, und stellt es um
      st.invalidateSettings();
      const ex1 = await connPage('reading');
      const mode1 = ex1.querySelector('#inbox-reading-card input[name="rd-mode"]:checked')?.value;
      t('inbox/cloud: die Karte „Auslesen“ steht auf „Cloud“ und sagt, wohin Dokumente gehen',
        mode1 === 'cloud' && /geht an api\.anthropic\.com/.test(ex1.querySelector('[data-role="ic-state"]')?.textContent || ''), mode1);
      // v3.7.0 — in der Cloud-Ansicht steht deutlich, was hinausgeht und was nicht
      t('inbox/cloud: die Cloud-Ansicht sagt, dass jedes Dokument hinausgeht und sonst nichts',
        /verlässt jedes Dokument.*Sonst geht nichts hinaus/s.test(ex1.querySelector('[data-role="ic-privacy"]')?.textContent || ''));
      const localRadio = ex1.querySelector('#inbox-reading-card input[name="rd-mode"][value="local"]');
      if (localRadio) { localRadio.checked = true; localRadio.dispatchEvent(new global.window.Event('change', { bubbles: true })); }
      ex1.querySelector('#inbox-reading-card form[data-role="ic-form"]')?.dispatchEvent(new global.window.Event('submit', { bubbles: true, cancelable: true }));
      await new Promise(r => setTimeout(r, 150));
      const afterLocal = (await (await fetch(`${HOST}/api/settings`)).json()).data;
      t('inbox/cloud: „Lokal“ wählen und speichern stellt inbox_provider um, die Cloud bleibt eingeschaltet',
        afterLocal.inbox_provider === 'local' && afterLocal.inbox_cloud_enabled === true, `${afterLocal.inbox_provider} ${afterLocal.inbox_cloud_enabled}`);
      st.invalidateSettings();
      const ex2 = await connPage('reading');
      t('inbox/cloud: „Lokal“ gewählt — die Karte sagt, dass nichts hinausgeht',
        ex2.querySelector('#inbox-reading-card input[name="rd-mode"]:checked')?.value === 'local'
        && /es liest aber „Lokal“/.test(ex2.querySelector('[data-role="ic-state"]')?.textContent || ''),
        ex2.querySelector('[data-role="ic-state"]')?.textContent);
      for (const i of added) await fetch(`${HOST}/api/inbox/${i}`, { method: 'DELETE' });
      await jpost('/api/inbox/cloud', 'PATCH', { enabled: false, clear_key: true });
      st.invalidateSettings();
    } catch (e) { t('inbox/cloud: Zustimmung', false, e.message); }

    const rev = await renderView(`${ROOT}/views/inbox.js`, [], { query: new URLSearchParams('view=review') });
    const items = [...rev.view.querySelectorAll('#inbox-review .inbox-review__item')];
    t('inbox: Prüfliste nur mit den markierten Feldern (Preise wie im Vertrag nicht)', items.length === 1 && /Verbrauch/.test(items.map(i => i.textContent).join(' '))
      && /Wert steht nicht in der Belegstelle/.test(rev.view.textContent), `${items.length} Einträge`);

    const det = await renderView(`${ROOT}/views/inbox.js`, [id], { query: new URLSearchParams() });
    const dv = det.view;
    await new Promise(r => setTimeout(r, 200));
    const cons = [...dv.querySelectorAll('#inbox-fields [data-field]')].find(li => li.dataset.field === 'consumption');
    t('inbox: markiertes Feld hervorgehoben, mit Grund und Belegstelle', cons?.classList.contains('inbox-field--check')
      && /Wert steht nicht in der Belegstelle/.test(cons.textContent) && /Verbrauch: 945,6 m³ = 10\.540 kWh/.test(cons.querySelector('.inbox-quote')?.textContent || ''));
    t('inbox: markierte Felder zuerst', dv.querySelector('#inbox-fields [data-field]')?.classList.contains('inbox-field--check'));
    const wpF = [...dv.querySelectorAll('#inbox-fields [data-field]')].find(li => li.dataset.field === 'working_prices');
    t('inbox: Preis wie im Vertrag ohne Marke, mit Hinweis (v3.7.0 treffsicher)', !!wpF && !wpF.classList.contains('inbox-field--check')
      && /Wie im Vertrag/.test(wpF.querySelector('[data-role="hint"]')?.textContent || ''), wpF?.textContent.replace(/\s+/g, ' ').trim());
    // v3.7.0 (treffsicher, Nachbesserung 2) — Hilfsfelder (netto/brutto, Steuersatz) nicht unter „nicht im Dokument“
    const auxNames = Object.entries((await (await fetch(`${HOST}/api/inbox/${encodeURIComponent(id)}`)).json()).data?.schema || {})
      .filter(([, d]) => d.aux).map(([n]) => n);
    const auxShown = [...dv.querySelectorAll('#inbox-fields-card [data-field]')].map(li => li.dataset.field).filter(n => auxNames.includes(n));
    t('inbox: Hilfsfelder Netto/Steuersatz nur, wenn sie dastehen', auxNames.length >= 2 && auxShown.length === 0, `${auxNames.join(',')} | gezeigt: ${auxShown.join(',')}`);
    // v3.7.0 (Paket betrieb) — Karte „Was heißt das für dich?“ oben: Zahl, Satz, Knopf, Rest aufklappbar
    const gc = dv.querySelector('#inbox-gist');
    t('inbox/betrieb: Kernaussage oben in der Vorschau', !!gc && dv.querySelector('#inbox-side')?.firstElementChild === gc
      && gc.dataset.gist === 'inbox.gist.invoice.pending' && /Übernimm sie, dann prüft die App/.test(gc.textContent)
      && !!gc.querySelector('[data-role="gist-figure"]') && /Übernehmen und prüfen/.test(gc.querySelector('[data-gist-action="apply"]')?.textContent || ''),
      gc?.textContent.replace(/\s+/g, ' ').trim());
    // v3.15.0 (L-DMS) — im Aufklapper der App, zu (bis dahin ein Aufklapper des Browsers)
    const gm = gc?.querySelector('section.fold[data-fold="gist-more"]');
    t('inbox/betrieb: der Rest aufklappbar (neuer Abschlag)', /Neuer Abschlag 80,00\s€ ab 01\.02\.2026/.test(gm?.textContent || '')
      && gm.querySelector('.fold__btn')?.getAttribute('aria-expanded') === 'false' && !gc.querySelector('details'),
      gm?.textContent.replace(/\s+/g, ' ').trim());
    t('inbox: Zuordnung vorbelegt (Gas, Hauptzähler, Vertrag am Stichtag)', dv.querySelector('#inbox-utility')?.value === 'gas'
      && dv.querySelector('#inbox-meter')?.value === 'm_gas_main' && dv.querySelector('#inbox-contract')?.value === 'c_gas_003'
      && /Zählernummer/.test(dv.querySelector('#inbox-assign')?.textContent || ''), `${dv.querySelector('#inbox-meter')?.value} ${dv.querySelector('#inbox-contract')?.value}`);
    const props = [...dv.querySelectorAll('#inbox-proposals .inbox-proposal')];
    const prop = (re) => props.find(p => re.test(p.textContent));
    const readingP = prop(/Ablesung am 31\.12\.2025: 1\.235,6 m³/);
    t('inbox: Vorschlag Ablesung neu und angehakt', !!readingP && readingP.querySelector('input').checked && /neu/.test(readingP.textContent));
    const billP = prop(/Rechnung 01\.01\.2025 bis 31\.12\.2025 erfassen, Guthaben 548,54/);
    t('inbox: Rechnung mit markierter Quelle nicht vorbelegt', !!billP && !billP.querySelector('input').checked && /prüfen/.test(billP.textContent), billP?.textContent.replace(/\s+/g, ' ').trim());
    const factorP = props.filter(p => /Gas-Umrechnung ab/.test(p.textContent));
    t('inbox: Gas-Umrechnung schon vorhanden (Stichtag-Liste)', factorP.length === 2 && factorP.every(p => /schon vorhanden/.test(p.textContent) && p.querySelector('input').disabled));
    t('inbox: Arbeitspreis aus der Rechnung: vorhanden und markiert', /schon vorhanden/.test(prop(/Arbeitspreis ab 01\.01\.2025/)?.textContent || ''));
    t('inbox: neuer Abschlag am Folgevertrag', /Abschlag ab 01\.02\.2026: 80,00\s€/.test(prop(/Abschlag ab/)?.textContent || ''));
    const bookP = prop(/Sonderzahlung buchen/);
    t('inbox: Buchung folgt der Rechnung (markiert, nicht vorbelegt)', !!bookP && !bookP.querySelector('input').checked && /prüfen/.test(bookP.textContent));
    t('inbox: Vorschau des Dokuments — ohne pdf.js der Link auf die Datei', /PDF öffnen/.test(dv.querySelector('#inbox-doc')?.textContent || '')
      && /api\.php\/api\/attachments\/att_/.test(dv.querySelector('#inbox-doc a')?.getAttribute('href') || ''));
    const manual = dv.querySelector('#inbox-manual a[data-manual]');
    t('inbox: „Von Hand erfassen“ zuerst die Rechnung, mit Zähler und Zeitraum', manual?.dataset.manual === 'bill'
      && /#\/bill-check\?.*utility=gas.*capture=1.*meter=m_gas_main.*from=2025-01-01.*until=2025-12-31/.test(manual.getAttribute('href') || ''), manual?.getAttribute('href'));
    manual.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true, cancelable: true }));
    const dock = global.document.getElementById('doc-dock');
    t('inbox: Dokument bleibt daneben (Andockfenster außerhalb der Ansicht)', !!dock && global.document.body.classList.contains('doc-dock-open')
      && /Rechnung · Nordwind Energie GmbH · 31\.12\.2025/.test(dock.textContent));
    dock?.querySelector('[data-act="close"]')?.click();
    t('inbox: Andockfenster schließt', !global.document.getElementById('doc-dock') && !global.document.body.classList.contains('doc-dock-open'));

    // Verbrauch korrigieren → die Rechnung ist danach vorbelegt; übernehmen
    cons.querySelector('[data-correct="consumption"]')?.click();
    const ed = cons.querySelector('[data-role="edit"]');
    ed.value = '10540';
    cons.querySelector('[data-role="ok"]')?.click();
    for (let i = 0; i < 40 && !dv.querySelector('#inbox-fields .inbox-field--edited'); i++) await new Promise(r => setTimeout(r, 50));
    const bill2 = [...dv.querySelectorAll('#inbox-proposals .inbox-proposal')].find(p => /Rechnung 01\.01\.2025/.test(p.textContent));
    t('inbox: nach der Korrektur ist die Rechnung vorbelegt', !!bill2?.querySelector('input').checked, bill2?.textContent.replace(/\s+/g, ' ').trim());
    // v3.12.0 — Übernehmen kann einen Vertrag anlegen: Die Zuordnung liest die Listen danach neu (vorher „kein Vertrag“
    // bis zum Neuladen). Nachgestellt mit einem Vertrag, der nach dem ersten Zeichnen dazukommt.
    const lateC = (await (await fetch(`${HOST}/api/utility/gas/contracts`, { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ meter_id: 'm_gas_main', provider: 'Spät Musterstadt', start: '2031-01-01',
        working_prices: [{ from: '2031-01-01', ct_per_kwh: 10 }], base_prices: [{ from: '2031-01-01', eur_per_month: 10 }] }) })).json()).data;
    dv.querySelector('#inbox-apply')?.click();
    for (let i = 0; i < 60 && !/Übernommen/.test(dv.querySelector('#inbox-state')?.textContent || ''); i++) await new Promise(r => setTimeout(r, 50));
    t('inbox: nach dem Übernehmen kennt die Zuordnung neue Verträge (ohne Neuladen)',
      [...(dv.querySelector('#inbox-contract')?.options || [])].some(o => /Spät Musterstadt/.test(o.textContent)),
      [...(dv.querySelector('#inbox-contract')?.options || [])].map(o => o.textContent).join(' | '));
    if (lateC?.id) await fetch(`${HOST}/api/utility/gas/contracts/${encodeURIComponent(lateC.id)}`, { method: 'DELETE' });
    const bills = (await (await fetch(`${HOST}/api/utility/gas/bills`)).json()).data || [];
    const b = bills.find(x => x.period_from === '2025-01-01' && x.period_to === '2025-12-31');
    t('inbox: übernommen — Rechnung mit Dokument als Beleg und gebucht', !!b && b.attachment_ids?.length === 1 && !!b.special_payment_id
      && Math.round(b.invoice.energy_kwh) === 10540, JSON.stringify(b?.invoice || {}));
    t('inbox: Stand „Übernommen“', /Übernommen/.test(dv.querySelector('#inbox-state')?.textContent || ''));
    const cts = (await (await fetch(`${HOST}/api/utility/gas/contracts`)).json()).data || [];
    const next = cts.find(c => (c.advance_payments || []).some(a => a.from === '2026-02-01' && a.amount_eur === 80));
    t('inbox: der neue Abschlag steht am Vertrag, der ab Februar 2026 läuft', !!next && next.start <= '2026-02-01' && next.start > '2025-12-31', next?.id);
    const again = [...dv.querySelectorAll('#inbox-proposals .inbox-proposal')];
    // (die alte Ablesung 31.12.2024 war freiwillig und nicht angehakt — sie bleibt „neu“)
    const done = again.filter(p => /Ablesung am 31\.12\.2025|Rechnung 01\.01\.2025|Sonderzahlung buchen|Abschlag ab 01\.02\.2026/.test(p.textContent));
    t('inbox: danach ist alles Übernommene „schon vorhanden“', done.length === 4 && done.every(p => /schon vorhanden/.test(p.textContent)),
      done.map(p => p.textContent.replace(/\s+/g, ' ').trim()).join(' | '));
    const acts = (await (await fetch(`${HOST}/api/activity`)).json()).data || [];
    t('inbox: Verlauf „Aus Dokument übernommen“', acts.some(a => a.subject?.kind === 'inbox' && /Aus Dokument übernommen/.test(a.title)));
    // v3.7.0 (Integration nachzuege) — die übernommene Rechnung nennt ihr Dokument beim Namen
    // (eine Rechnung hängt an der Rechnung; an den Vertrag gehen Briefe wie Preis- und Abschlagsänderung)
    const bcx = await renderView(`${ROOT}/views/bill-check.js`, [], { query: new URLSearchParams('utility=gas&meter=m_gas_main&from=2025-01-01&to=2026-01-01') });
    for (let i = 0; i < 40 && !bcx.view.querySelector('[data-role="bill-list"] a[data-attachment]'); i++) await new Promise(r => setTimeout(r, 50));
    const bdoc = bcx.view.querySelector('[data-role="bill-list"] a[data-attachment]');
    t('inbox: Rechnungsliste — Beleg öffnen mit Dateinamen (nicht „Rechnung anhängen“)', bdoc?.getAttribute('aria-label') === 'Jahresabrechnung-Erdgas-2025.pdf öffnen'
      && /api\.php\/api\/attachments\/att_/.test(bdoc.getAttribute('href') || ''), bdoc?.getAttribute('aria-label') || 'kein Link');

    // v3.7.0 (Paket betrieb) — nach dem Übernehmen ist die Rechnung geprüft
    const gk = dv.querySelector('#inbox-gist')?.dataset.gist || '';
    t('inbox/betrieb: nach dem Übernehmen das Urteil von „Rechnung prüfen“', /^inbox\.gist\.invoice\.(ok|offMore|offLess|offQuantity)$/.test(gk), gk);
    const listAfter = (await (await fetch(`${HOST}/api/inbox`)).json()).data.entries.find(e => e.id === id);
    t('inbox/betrieb: die Liste trägt die gespeicherte Kernaussage samt Prüfung', listAfter?.gist?.key === gk && !!listAfter.gist.check?.bill_id, JSON.stringify(listAfter?.gist?.check || {}));

    // v3.10.0 (Skeptiker N7) — Rechnungskorrektur in der Vorschau, als erfundener Fall auf der echten Antwort
    // (die Demo hat keine Korrektur im Posteingang): Die Kernaussage nennt Ersetzen, Zeitraum, Ergebnis und
    // Buchung; die Vorschläge tragen „ersetzt“ statt „Widerspruch“ und sind angehakt.
    {
      const realFetch = global.fetch;
      try {
        const own = new RegExp(`/api/inbox/${id}(\\?|$)`);
        global.fetch = async (input, init) => {
          const res = await realFetch(input, init);
          if (!own.test(String(input)) || (init?.method && init.method !== 'GET')) return res;
          const body = await res.json();
          const d = body?.data;
          for (const p of d?.proposals || []) {
            if (p.kind === 'bill') Object.assign(p, { status: 'conflict', replaces: true, checked: true, check: false, reasons: [], label_key: 'inbox.proposal.billCorrection',
              params: { from: '2025-01-01', to: '2025-12-31', result: -20, before: -548.54 }, detail: { bill_id: 'b_korr', special_payment_id: 'sp_korr', invoice: { amount_eur: 1000 } } });
            if (p.kind === 'bill_book') Object.assign(p, { status: 'conflict', replaces: true, checked: true, check: false, reasons: [], label_key: 'inbox.proposal.billRebook',
              params: { result: -20, before: -548.54 }, detail: { bill_id: 'b_korr', special_payment_id: 'sp_korr', before: -548.54 } });
          }
          if (d) d.gist = { key: 'inbox.gist.invoice.correctionBooked', params: { from: '2025-01-01', to: '2025-12-31', balance: -548.54, result: -20 },
            figure: { kind: 'result', value: -20, tone: 'good' }, action: null, details: [] };
          return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
        };
        const kv = (await renderView(`${ROOT}/views/inbox.js`, [id], { query: new URLSearchParams() })).view;
        for (let i = 0; i < 60 && !kv.querySelector('#inbox-gist [data-role="gist-text"]'); i++) await new Promise(r => setTimeout(r, 50));
        const kg = kv.querySelector('#inbox-gist [data-role="gist-text"]')?.textContent.replace(/\s+/g, ' ').trim() || '';
        t('N7: Kernaussage der Rechnungskorrektur nennt Ersetzen, Zeitraum, Ergebnis und Buchung (nicht erst unter „Mehr dazu“)',
          /^Rechnungskorrektur 01\.01\.2025 bis 31\.12\.2025: Das Ergebnis wird Guthaben 20,00 € statt Guthaben 548,54 €\. Sie ersetzt die erfasste und gebuchte Rechnung, die Buchung ändert sich mit\./.test(kg), kg);
        const kp = [...kv.querySelectorAll('#inbox-proposals .inbox-proposal')];
        const corrP = kp.find(p => /Rechnungskorrektur 01\.01\.2025 bis 31\.12\.2025 übernehmen/.test(p.textContent));
        const rebP = kp.find(p => /Buchung ersetzen/.test(p.textContent));
        const badge = (p) => p?.querySelector('.badge')?.textContent.trim();
        t('Rechnungskorrektur: Abzeichen „ersetzt“ statt „Widerspruch“, angehakt, frühere Fassung als Beleg genannt',
          badge(corrP) === 'ersetzt' && badge(rebP) === 'ersetzt' && !kp.some(p => /Widerspruch/.test(p.textContent))
          && !!corrP?.querySelector('input')?.checked && !!rebP?.querySelector('input')?.checked
          && /frühere Fassung über 1\.000,00\s€/.test(corrP?.textContent || '') && /Gebucht ist bisher: Guthaben 548,54\s€/.test(rebP?.textContent || ''),
          [corrP, rebP].map(p => p?.textContent.replace(/\s+/g, ' ').trim()).join(' | '));
      } catch (e) { t('N7: Rechnungskorrektur in der Vorschau', false, e.stack || e.message); }
      finally { global.fetch = realFetch; }
    }

    // v3.7.0 (Paket betrieb) — Akte am Zähler: das übernommene Dokument mit seiner Kernaussage, die Rechnung nicht doppelt
    st.invalidateUtilities();
    const mv = await renderView(`${ROOT}/views/meters.js`, ['gas'], { query: new URLSearchParams() });
    // v3.15.0 (Feinschliff fs3, fs-F7) — der eine Aufklapper der App; geladen wird beim ersten Aufklappen (`fold-toggle`)
    const dz = [...mv.view.querySelectorAll('div.dossier')].find(d => d.dataset.dossierMeter === 'm_gas_main');
    t('akte: aufklappbar am Zähler (Aufklapper der App, zu)', !!dz && /Akte/.test(dz.querySelector('.fold__title')?.textContent || '')
      && !dz.querySelector('details') && !dz.querySelector('section.fold')?.classList.contains('fold--open'));
    if (dz) (await import(`${ROOT}/lib/blocks.js`)).setFold(dz.querySelector('section.fold'), true);
    for (let i = 0; i < 60 && !dz?.querySelector('[data-role="dossier-list"]'); i++) await new Promise(r => setTimeout(r, 50));
    const dItems = [...(dz?.querySelectorAll('.dossier__item') || [])];
    const dInbox = dItems.find(li => /Rechnung · Nordwind Energie GmbH · 31\.12\.2025/.test(li.textContent));
    t('akte: Dokument aus dem Posteingang mit Kernaussage, Art und Öffnen', !!dInbox && dInbox.dataset.kind === 'inbox:invoice'
      && /passt zu deinen Daten|über deiner eigenen Rechnung|unter deiner eigenen Rechnung|weicht um/.test(dInbox.textContent)
      && /api\.php\/api\/attachments\/att_/.test(dInbox.querySelector('.dossier__open')?.getAttribute('href') || ''), dInbox?.textContent.replace(/\s+/g, ' ').trim());
    t('akte: das PDF steht nur einmal', dItems.filter(li => /Rechnung · Nordwind Energie GmbH · 31\.12\.2025/.test(li.textContent)).length === 1);
    const kindSel = dz?.querySelector('[data-role="dossier-kind"]');
    if (kindSel) { kindSel.value = 'inbox:invoice'; kindSel.dispatchEvent(new global.window.Event('change')); }
    const shown = [...(dz?.querySelectorAll('.dossier__item') || [])];
    t('akte: Filter nach Art', shown.length >= 1 && shown.every(li => li.dataset.kind === 'inbox:invoice'), shown.map(li => li.dataset.kind).join(','));

    // v3.7.0 (Paket betrieb) — Zählerwechsel aus dem Posteingang: Dialog vorbelegt
    await renderView(`${ROOT}/views/meters.js`, ['gas'], { query: new URLSearchParams('replace=m_gas_main&date=2026-05-15&old=13902.5&new=0.8&serial=TEST-NEU&inbox=inb_x') });
    for (let i = 0; i < 40 && !global.document.querySelector('.modal #replace-form'); i++) await new Promise(r => setTimeout(r, 50));
    const rf = global.document.querySelector('.modal #replace-form');
    const fv = (n) => rf?.querySelector(`[name="${n}"]`)?.value;
    t('zähler: Zählertausch vorbelegt aus dem Posteingang', fv('date') === '2026-05-15' && fv('old_final_counter') === '13902,5'
      && fv('new_initial_counter') === '0,8' && fv('serial') === 'TEST-NEU' && !!global.document.querySelector('.modal [data-role="swap-prefilled"]'),
      rf ? ['date', 'old_final_counter', 'new_initial_counter', 'serial'].map(fv).join(' ') : 'kein Dialog');
    global.document.querySelector('.modal [data-act="cancel"]')?.click();
  } catch (e) { t('inbox: Posteingang', false, e.stack || e.message); }

  // ── v3.7.0 (Paket reifegrad) — Navigation je Stufe über den echten Router,
  //    Vorschlag „höhere Stufe“ höchstens einmal je Anlass (Haushalt mit PV),
  //    Schaubilder der Übersicht ab Erfahren, E-Auto/JAZ der Werkstatt ab
  //    Erfahren, Link auf die Funktionstabelle. Am Ende wieder Experte. ──
  const prevStorage = Object.getOwnPropertyDescriptor(global, 'localStorage');
  try {
    const L = await import(`${ROOT}/lib/levels.js`);
    const { startRouter } = await import(`${ROOT}/router.js`);
    const waitFor = async (fn, ms = 8000) => {
      for (let i = 0; i < ms / 50 && !fn(); i++) await new Promise(r => setTimeout(r, 50));
      return fn();
    };
    const routed = async (level, hash) => {
      const dom = freshDom();
      dom.window.scrollTo = () => {};
      L.applyLevel(level);
      dom.window.location.hash = hash;
      const view = global.document.getElementById('view');
      startRouter(view);
      await waitFor(() => view.querySelector('.view-host h1') && !view.querySelector('.view-host > .loading, .view-body > .loading'));
      return view;
    };
    const tabs = (v) => [...v.querySelectorAll('.section-tabs a')].map(a => a.getAttribute('href'));
    let v = await routed('beginner', '#/contracts');
    t('stufen: Einsteiger — Kosten ohne „Wechsel prüfen“ und „Rechnung prüfen“', !!v.querySelector('h1')
      && !tabs(v).includes('#/tariffs') && !tabs(v).includes('#/bill-check'), tabs(v).join(' ') || 'keine Tabs');
    v = await routed('advanced', '#/contracts');
    t('stufen: Erfahren — Kosten mit „Wechsel prüfen“ und „Rechnung prüfen“', tabs(v).includes('#/tariffs') && tabs(v).includes('#/bill-check'), tabs(v).join(' '));
    v = await routed('beginner', '#/settings');
    t('stufen: Einsteiger — Einstellungen Übersicht, Region, Anzeige, Daten',
      tabs(v).join() === '#/settings,#/settings/region,#/settings/display,#/settings/data', tabs(v).join(' '));
    t('stufen: Einstellungen › Stufe verlinkt die Funktionstabelle',
      /referenz\/stufen\.md$/.test(decodeURIComponent(v.querySelector('[data-role="level-table"]')?.getAttribute('href') || '')),
      v.querySelector('[data-role="level-table"]')?.getAttribute('href') || 'kein Link');
    v = await routed('expert', '#/settings');
    t('stufen: Experte — alle sieben Einstellungsseiten (Wetter und Integrationen unter Verbindungen)', tabs(v).length === 7, tabs(v).join(' '));
    // v3.15.0 (#104, E75) — Technik und Anbindungen nach dem Schalter, nicht nach der Stufe (ohne Wahl: Vorgabe aus der Stufe)
    t('technik: Experte ohne Wahl — Haken gesetzt (Vorgabe ab Erfahren)', v.querySelector('#tech-toggle-settings')?.checked === true
      && global.document.documentElement.getAttribute('data-tech') === 'on');
    L.applyTech(true);
    v = await routed('beginner', '#/settings');
    t('technik: Einsteiger mit Technik — Einstellungen mit Zugang und System, ohne Rechnen',
      tabs(v).join() === '#/settings,#/settings/region,#/settings/display,#/settings/data,#/settings/access,#/settings/system', tabs(v).join(' '));
    t('technik: … der Haken in der Karte „Nutzungsstufe und Einrichtung“ ist gesetzt', v.querySelector('#tech-toggle-settings')?.checked === true);
    L.applyTech(false);
    v = await routed('expert', '#/settings');
    t('technik: Experte ohne Technik — Rechnen ja, Zugang und System nein',
      tabs(v).join() === '#/settings,#/settings/region,#/settings/display,#/settings/data,#/settings/calculation', tabs(v).join(' '));
    v = await routed('expert', '#/connections/homeassistant');
    t('technik: Seite der Technik öffnet trotzdem, mit Hinweis „Technik und Anbindungen zeigen“',
      !!v.querySelector('.view-host > [data-role="tech-page-hint"] [data-act="tech"]') && !v.querySelector('.view-host > .level-hint:not([data-role])'),
      [...(v.querySelector('.view-host')?.children || [])].map(el => el.className).join(' | '));
    L.applyTech(null);
    // bis v3.6 löschte die Ansicht den Hinweis, wenn der Bereich keine Tabs hatte
    // (Kosten hat für Einsteiger nur „Verträge & Abschläge“)
    for (const hash of ['#/tariffs', '#/bill-check']) {
      v = await routed('beginner', hash);
      t(`stufen: ausgeblendete Seite ${hash} öffnet trotzdem, mit Hinweis über der Ansicht`, !!v.querySelector('.view-host > .level-hint')
        && /Erfahren/.test(v.querySelector('.level-hint')?.textContent || '') && !!v.querySelector('.view-host > .view-body h1'));
    }
    // v3.13.0 (Paket gegenproben) — der Fall ohne Tabs: Kosten hat für Einsteiger inzwischen zwei Tabs („Verträge“,
    // „Frühere Verträge“), die Schleife oben erreicht ihn nicht mehr. „Wetter“ (Verbindungen, ab Erfahren) hat keine
    // Tabs: der Hinweis über der Ansicht, die Ansicht in ihrem eigenen Bereich darunter
    v = await routed('beginner', '#/connections/weather');
    t('stufen: ausgeblendete Seite ohne Tabs (#/connections/weather) öffnet trotzdem, mit Hinweis über der Ansicht',
      !v.querySelector('.section-tabs') && !!v.querySelector('.view-host > .level-hint') && /Erfahren/.test(v.querySelector('.level-hint')?.textContent || '')
      && !!v.querySelector('.view-host > .view-body h1'), [...(v.querySelector('.view-host')?.children || [])].map(el => el.className).join(' | '));

    // Einsteiger mit PV (Schaufenster): Vorschlag „Erfahren“, ein zweites Mal nicht mehr
    const dom = freshDom();
    Object.defineProperty(global, 'localStorage', { value: dom.window.localStorage, configurable: true, writable: true });
    L.applyLevel('beginner');
    const dash = await import(`${ROOT}/views/dashboard.js?t=${Date.now()}`);
    const box = global.document.getElementById('view');
    await dash.render(box);
    await waitFor(() => box.querySelector('[data-role="level-hint"] .level-hint'), 3000);
    const hint = box.querySelector('[data-role="level-hint"] .level-hint');
    t('stufen: Einsteiger mit PV — Vorschlag „Erfahren“ mit Anlass', hint?.dataset.next === 'advanced'
      && (hint.dataset.reasons || '').split(' ').includes('pv') && /PV-Anlage/.test(hint.textContent), hint?.dataset.reasons || 'kein Hinweis');
    await dash.render(box);
    await new Promise(r => setTimeout(r, 400));
    t('stufen: … und höchstens einmal je Anlass', !!box.querySelector('[data-role="level-hint"]') && !box.querySelector('[data-role="level-hint"] .level-hint'));

    L.applyLevel('advanced');
    freshDom();
    const box2 = global.document.getElementById('view');
    await (await import(`${ROOT}/views/figures.js`)).render(box2);
    t('stufen: Erfahren — Kennzahlen mit „Schaubilder“ (bis v3.11 auf der Übersicht)', !!box2.querySelector('section.dash-explainers'));
    // v3.15.0 (a4) — die Schaubilder erklären: Abschnitt zum Aufklappen, beim ersten Aufruf zu
    t('Kennzahlen: Schaubilder beim ersten Aufruf zugeklappt', !!box2.querySelector('section.dash-explainers .fold[data-fold-key="et.fold.figures-explainers"]:not(.fold--open)'));
    L.applyLevel('beginner');
    freshDom();
    const box3 = global.document.getElementById('view');
    await dash.render(box3);
    t('stufen: Einsteiger — Übersicht ohne den Abschnitt „Schaubilder“', !!box3.querySelector('.dash-answers') && !box3.querySelector('section.dash-explainers'));

    L.applyLevel('expert');
    // v3.15.0 (K3b, E91) — „E-Auto und JAZ unter „Mehr Stellschrauben““ entfällt mit der Werkstatt je Zähler; die drei Stufen haben
    // einen eigenen Schalter „Experte“, unabhängig von der Stufe der App
  } catch (e) { t('stufen: Navigation und Vorschlag', false, e.stack || e.message); }
  finally {
    try { (await import(`${ROOT}/lib/levels.js`)).applyLevel('expert'); } catch { /* bleibt */ }
    if (prevStorage) Object.defineProperty(global, 'localStorage', prevStorage);
    else delete global.localStorage;
  }

  // ── 23. v3.7.0 (Paket interpolation, GitHub #37, #38, #39) — gemessen oder verteilt ──
  // Lädt selbst das Schaufenster (Zwischenzähler Werkstatt, vierteljährlich abgelesen),
  // legt einen Zähler an, den das Heizmodell schlecht trifft, und zum Schluss ein
  // Balkonkraftwerk mit zwei Ablesungen im Haushalt der Mieterin.
  try {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const post = (path, body) => fetch(`${HOST}/api${path}`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
    const json = async (path) => (await (await fetch(`${HOST}/api${path}`)).json()).data;
    const st = await import(`${ROOT}/state.js`);
    const fresh = () => { st.invalidateSettings(); st.invalidateUtilities(); };
    const imp = await post('/demo/import', { force: true });
    fresh();
    const cons = await json('/utility/gas/meters/m_gas_werkstatt/consumption');
    const year = Math.max(...cons.monthly.filter(m => m.interpolated).map(m => m.year).filter(y => cons.monthly.filter(m => m.year === y).length === 12));
    // v3.13.0 — an jedem Tag: Das fortgeschriebene Schaufenster hat je Jahr einen kurzen Abstand (Ende Februar zu
    // Anfang März, eine Woche). Ist der März der letzte, angebrochene Monat (etwa Mitte März bis Mitte Juni), stammen
    // seine Tage nur aus diesem kurzen Abstand: gemessen, nicht verteilt. Jeder andere Monat ist verteilt.
    const measuredOnly = (m) => m.reading_gap_days != null && m.reading_gap_days <= cons.interpolation?.max_gap_days;
    const notSpread = cons.monthly.filter(m => m.interpolated !== true);
    t('interpolation: Schaufenster mit Zwischenzähler, Monatswerte verteilt, Heizmodell über die Abstände', imp.ok && cons.interpolation?.interpolated_months > 12
      && cons.interpolation.heat_basis === 'intervals' && notSpread.length <= 1 && notSpread.every(measuredOnly),
      `${cons.interpolation?.interpolated_months} von ${cons.interpolation?.months}, ${cons.interpolation?.readings} Ablesungen, ${cons.interpolation?.heat_basis}`
      + `, nicht verteilt: ${notSpread.map(m => `${m.ym} (Abstand ${m.reading_gap_days})`).join(', ') || '–'}`);
    t('interpolation: verteilte Monate nicht in der Abweichungstabelle', (cons.anomalies || []).length === 0 && cons.anomaly_quality === null);

    // Verbrauchsart: ein Hinweis mit der Zahl der Ablesungen im Jahr, ≈ in der Tabelle, schraffiert im Diagramm
    const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams(`meter=m_gas_werkstatt&year=${year}`) });
    await sleep(600);
    const note = view.querySelectorAll('[data-role="interpolation-note"]');
    const inYear = Number(cons.interpolation.readings_by_year?.[year] ?? 0);
    t('interpolation: Verbrauchsart — genau ein Hinweis, mit Ablesungen im Jahr und Heizmodell', note.length === 1
      && new RegExp(`12 von 12 Monatswerten in ${year} sind verteilt, nicht gemessen \\(${inYear} Ablesungen in ${year}\\)`).test(note[0].textContent)
      && /Heizmodell rechnet deshalb über die \d+ Abstände/.test(note[0].textContent), note[0]?.textContent.trim().slice(0, 160));
    t('interpolation: Monatstabelle markiert jeden verteilten Monat (≈ mit Klartext)', view.querySelectorAll('[data-role="interpolated"]').length === 12
      && /aus \d+ Tagen zwischen zwei Ablesungen/.test(view.querySelector('[data-role="interpolated"]')?.getAttribute('title') || '')
      && !!view.querySelector('[data-role="interpolated-legend"]'));
    // v3.14.0 (Paket A1) — nach dem Wetter verteilt: Hinweis und Legende nennen die Gradtage, nicht „gleichmäßig“; die
    // Spalte „Abgerechnet“ trägt die Menge nach Tagen, eine Legende sagt warum; die Kachel sagt kein „Rest“
    const legendText = view.querySelector('[data-role="interpolated-legend"]')?.textContent || '';
    t('verteilung: Monate nach den Gradtagen, Hinweis und Legende sagen es', cons.monthly.some(m => m.distributed_by === 'heat')
      && /nach den Gradtagen/.test(note[0]?.textContent || '') && /nach den Gradtagen/.test(legendText) && !/gleichmäßig/.test(legendText), legendText);
    t('verteilung: Spalte „Abgerechnet“ mit Legende, Kachel ohne „Rest“', cons.monthly.some(m => m.year === year && m.billed_kwh != null && m.distributed_by)
      && !!view.querySelector('th[data-role="col-billed"]')
      && /ähnlich dem Gradtagzahlverfahren der Versorger/.test(view.querySelector('[data-role="weather-legend"]')?.textContent || '')
      && !view.querySelector('[data-role="kpi-billed"]'), view.querySelector('[data-role="weather-legend"]')?.textContent || 'keine Legende');
    const [mc] = chartOn('month-chart');
    const cur = (mc?.config?.data?.datasets || []).find(d => typeof d.backgroundColor === 'function' && !/zum Vergleich|Vorperiode/.test(d.label || ''));
    t('interpolation: Monatschart schraffiert (Farbe aus u.color) mit Satz darunter', /0\.2\)$/.test(cur?.backgroundColor?.({ dataIndex: 3 }) || '')
      && /Schraffierte Säulen/.test(view.querySelector('[data-role="month-fussnote"]')?.textContent || ''), cur?.backgroundColor?.({ dataIndex: 3 }));
    // v3.9.0 (L9) — Legende mit der Fläche eines gemessenen Monats, Vorjahr mit seinen verteilten Monaten schraffiert
    const dsets = mc?.config?.data?.datasets || [];
    const legend = mc?.config?.options?.plugins?.legend?.labels?.generateLabels?.({ data: mc.config.data }) || [];
    const mainItem = legend.find(it => it.datasetIndex === dsets.indexOf(cur));
    t('interpolation: Legende ohne Schraffur (Fläche wie ein gemessener Monat)', /0\.35\)$/.test(mainItem?.fillStyle || ''), mainItem?.fillStyle);
    const prevDs = dsets.find(d => d !== cur && d.type === 'bar');
    t('interpolation: Vorjahr zeigt verteilte Monate schraffiert', !prevDs || /0\.2\)$/.test(prevDs.backgroundColor?.({ dataIndex: 3 }) || ''),
      prevDs ? String(prevDs.backgroundColor?.({ dataIndex: 3 })) : 'ohne Vorjahr');
    const main = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams('meter=m_gas_main&year=2025') });
    await sleep(500);
    t('interpolation: Hauptzähler monatlich abgelesen — kein Hinweis', !main.view.querySelector('[data-role="interpolation-note"]'));

    // Analyse: Hinweis über den ganzen Zeitraum, „verteilt, nicht im Modell“, statt „alle im Erwartungsbereich“ die Grenze
    const an = await renderView(`${ROOT}/views/analysis.js`);
    const us = an.view.querySelector('#util-select');
    // Erst warten, bis die Ansicht ihren eigenen Aufbau beendet hat — sonst überschreibt er die Auswahl
    const settled = async (opt) => {
      for (let i = 0; i < 100 && !(an.view.querySelector(`#meter-select option[value="${opt}"]`)
        && !an.view.querySelector('#analysis-body > .loading') && an.view.querySelector('#ch-years')); i++) await sleep(50);
    };
    if (us.value !== 'gas') { us.value = 'gas'; us.dispatchEvent(new global.window.Event('change')); }
    await settled('m_gas_werkstatt');
    const ms = an.view.querySelector('#meter-select');
    ms.value = 'm_gas_werkstatt'; ms.dispatchEvent(new global.window.Event('change'));
    const wantReadings = `${cons.interpolation.readings} Ablesungen von `;
    for (let i = 0; i < 80 && !(an.view.querySelector('[data-role="interpolation-note"]')?.textContent || '').includes(wantReadings); i++) await sleep(50);
    const aNote = an.view.querySelector('[data-role="interpolation-note"]')?.textContent || '';
    t('interpolation: Analyse — Hinweis mit den Ablesungen des Zeitraums', new RegExp(`${cons.interpolation.readings} Ablesungen von `).test(aNote)
      && /Anomalien, Empfehlungen und die Heizkurve lassen diese Monate aus/.test(aNote), aNote.trim().slice(0, 140));
    t('interpolation: Analyse — Punkte der Heizkurve „verteilt, nicht im Modell“', /verteilt, nicht im Modell/.test(an.view.querySelector('[data-role="hdd-data"]')?.textContent || ''));
    t('interpolation: Analyse — keine Prüfung möglich, statt „alle Monate im Erwartungsbereich“', !!an.view.querySelector('[data-role="anomaly-limit"]')
      && !/alle Monate liegen innerhalb/.test(an.view.textContent));
    // wirklichkeit-2 (Punkt 6) — der Grund, mit der Zahl der Punkte
    t('wirklichkeit-2: ungültige Heizkurve sagt den Grund („zu wenige Datenpunkte (0)“)', /zu wenige Datenpunkte \(0\)/.test(an.view.querySelector('#reg-summary')?.textContent || ''),
      (an.view.querySelector('#reg-summary')?.textContent || '').replace(/\s+/g, ' ').slice(0, 160));
    // v3.15.0 (Feinschliff fs3, A5-23) — die Koeffizienten als zweite Zeile unter dem Modell, keine eigene Spalte mehr
    const regRows = [...an.view.querySelectorAll('#reg-summary tbody tr')];
    t('A5-23: Modelltabelle mit drei Spalten, Koeffizienten unter dem Modell', an.view.querySelectorAll('#reg-summary thead th').length === 3
      && regRows.length >= 1 && regRows.every(r => r.cells.length === 3 && !!r.cells[0].querySelector('[data-role="reg-coeffs"]')),
      `${an.view.querySelectorAll('#reg-summary thead th').length} Spalten, ${regRows.length} Zeilen`);

    // Gütesperre (#38): Monat für Monat ±40 % — das Heizmodell trifft nichts, die Tabelle bliebe leer.
    // Dazu eine stark konvexe Heizkurve (kubisch in den Gradtagen): Die Gerade drückt die Grundlast auf null.
    const mk = await (await post('/utility/gas/meters', { name: 'Werkstatt Test', installed_on: '2023-07-01', parent_meter_id: 'm_gas_main' })).json();
    const mid = mk?.data?.id;
    const temp = [0, 0.5, 1.5, 5, 9, 14, 17, 19, 18, 14, 9, 4, 1.5];
    let counter = 0;
    for (let i = 0; i <= 34; i++) {
      const d = new Date(Date.UTC(2023, 6 + i, 1));
      const date = d.toISOString().slice(0, 10);
      await post('/utility/gas/readings', { meter_id: mid, date, counter: Math.round(counter * 10) / 10 });
      const mo = d.getUTCMonth() + 1;
      const h = Math.max(0, 15 - temp[mo]);
      counter += (0.6 + 0.003 * h * h * h) * 30 * [0.6, 1.4][i % 2];
    }
    const q = (await json(`/utility/gas/meters/${mid}/consumption`)).anomaly_quality;
    us.dispatchEvent(new global.window.Event('change'));   // Zählerliste neu laden
    await sleep(100);
    await settled(mid);
    ms.value = mid; ms.dispatchEvent(new global.window.Event('change'));
    for (let i = 0; i < 80 && !an.view.querySelector('[data-role="anomaly-quality"]'); i++) await sleep(50);
    const qa = an.view.querySelector('[data-role="anomaly-quality"]');
    t('gütesperre: schlechtes Modell — Satz über der Tabelle mit Grenze', q?.model_quality === 'poor' && /passt schlecht/.test(qa?.textContent || '')
      && new RegExp(`eines mittleren gemessenen Monats \\(${Math.round(q.mean_month).toLocaleString('de-DE')} kWh\\)`).test(qa?.textContent || '')
      && new RegExp(`ab ${Math.round(q.detect_floor).toLocaleString('de-DE')} kWh`).test(qa?.textContent || ''), `${q?.ratio} · ${qa?.textContent.trim().slice(0, 120)}`);
    t('gütesperre: Sprung zur Heizgrenze (Haushalt › Verbrauchsarten › Physikalische Konstanten)',
      qa?.querySelector('a')?.getAttribute('href') === '#/household/utilities?field=hdd_base_temp'
      && /Haushalt › Verbrauchsarten › Physikalische Konstanten › Heizgrenze/.test(qa?.querySelector('a')?.textContent || ''));   // v3.13.0 — bis v3.12 „HGT-Basistemperatur“
    t('gütesperre: kein „alle Monate liegen innerhalb“', !/alle Monate liegen innerhalb/.test(an.view.textContent));
    // v3.7.0 (wirklichkeit-2, Schritt 3, N2) — der Satz über der Tabelle passt zu ihr: mit Zeilen nicht „dass sie leer ist“
    const rowsShown = ((await json(`/utility/gas/meters/${mid}/consumption`))?.anomalies || []).length;
    t(`gütesperre: Satz über der Tabelle passt zu ihr (${rowsShown} Zeilen)`, rowsShown > 0
      ? /kann ebenso der Fehler des Modells sein/.test(qa?.textContent || '') && !/dass sie leer ist/.test(qa?.textContent || '')
      : /dass sie leer ist/.test(qa?.textContent || ''), (qa?.textContent || '').trim().slice(-160));
    t('gütesperre: Grundlast weit unter den gemessenen Sommermonaten — Satz mit Modell und Messung je Tag',
      (q?.reasons || []).includes('base_load')
      && (() => {
        const one = (v) => v.toLocaleString('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
        return (qa?.textContent || '').includes(`Für den Sommer sagt es ${one(q.base_load.model_per_day)} kWh am Tag voraus, gemessen sind ${one(q.base_load.measured_per_day)} kWh am Tag.`);
      })(),
      `${JSON.stringify(q?.reasons)} · ${JSON.stringify(q?.base_load)}`);

    // ── wirklichkeit-2 (Punkt 3) — Gütesperre: Spanne statt Abschlagsvorschlag ──
    await post('/utility/gas/contracts', { meter_id: mid, provider: 'Testgas', start: '2023-07-01',
      working_prices: [{ from: '2023-07-01', ct_per_kwh: 11 }], advance_payments: [{ from: '2023-07-01', amount_eur: 120 }] });
    const cs = ((await json(`/utility/gas/meters/${mid}/contract-status`))?.contracts || []).find(c => c.is_current);
    t('wirklichkeit-2: Gütesperre → kein Abschlagsvorschlag, Spanne mit Grund', cs?.suggested_advance === null
      && (cs?.projection_uncertain?.reasons || []).includes('poor_fit') && cs.projection_uncertain.projected_range?.length === 2, JSON.stringify(cs?.projection_uncertain));
    const uv = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams(`meter=${mid}`) });
    for (let i = 0; i < 60 && !uv.view.querySelector('[data-role="balance-uncertain"]'); i++) await sleep(50);
    const bu = uv.view.querySelector('[data-role="balance-uncertain"]')?.textContent || '';
    t('wirklichkeit-2: Saldo-Karte — „unsicher: zwischen … und …, weil das Heizmodell schlecht passt“', /unsicher: zwischen .+ und .+, weil das Heizmodell schlecht zu diesem Zähler passt/.test(bu)
      && !/Abschlag von .+ statt/.test(uv.view.querySelector('.balance-suggest:not([data-role])')?.textContent || ''), bu.slice(0, 220));
    // ── Nachlauf vor dem Release (Skeptiker V1–V3) ──
    const vr = uv.view.querySelector('[data-role="verdict-range"]')?.textContent || '';
    const pointEur = new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' }).format(Math.abs(cs?.projected_end_balance ?? 0));
    t('Nachlauf V1: Saldo-Karte ohne Punktwert, nur die Spanne', /(zu viel|fehlen|ausgeglichen) bis .*(zu viel|fehlen|ausgeglichen)/.test(vr)
      && !(uv.view.querySelector('.balance-verdict__value')?.textContent || '').includes(pointEur) && !/≈/.test(vr)
      && /unsicher/.test(uv.view.querySelector('.balance-verdict__verdict')?.textContent || ''), `${vr} · ${pointEur}`);
    const er = uv.view.querySelector('.contracts-table [data-role="expected-range"]')?.textContent || '';
    t('Nachlauf V2: Verträge-Tabelle — „Erwartet“ als Spanne', /bis/.test(er), er);
    const co = await renderView(`${ROOT}/views/contracts-overview.js`);
    for (let i = 0; i < 80 && !co.view.querySelector('[data-role="expected-range"]'); i++) await sleep(50);
    const coText = co.view.querySelector('[data-role="expected-range"]')?.textContent.replace(/\s+/g, ' ').trim() || '';
    t('Nachlauf V2: Kosten & Verträge — „Erwartet zum …“ mit der Spanne der Saldo-Karte', /^Erwartet zum .+: .+ bis .+ \(unsicher\)$/.test(coText), coText);
    const wx = uv.view.querySelector('.ex-weather .explainer__text')?.textContent || '';
    t('Nachlauf V3: „Kälter oder mehr verbraucht?“ ohne bereinigte Aussage bei Gütesperre', !uv.view.querySelector('.ex-weather')
      || (/lässt sich nicht belegen/.test(wx) && !/Du hast wirklich/.test(wx)), wx.slice(0, 200));
    // V6 — Teilmonat im Jahresvergleich: mit *, ohne Δ, nicht in der Summe
    const { renderYoyWidget } = await import(`${ROOT}/views/analysis.js`);
    const yoy = global.document.createElement('div');
    yoy.innerHTML = renderYoyWidget({ keys: [2025, 2026], names: { 2025: '2025', 2026: '2026' }, labels: ['Jan', 'Feb', 'Mär'],
      values: { 2025: [100, 100, 100], 2026: [110, 90, 40] }, rows: { 2025: [], 2026: [] },
      partial: { 2025: [false, false, false], 2026: [false, false, true] } }, { key: 'strom', consumption_unit: 'kWh' });
    const foot = [...yoy.querySelectorAll('tfoot td')].map(td => td.textContent.trim());
    const mar = [...yoy.querySelectorAll('tbody tr')][2]?.textContent || '';
    t('Nachlauf V6: Teilmonat mit *, ohne Δ, Summe nur über volle Monate', foot[1] === '200' && foot[2] === '200'
      && !!yoy.querySelector('[data-role="yoy-partial"]') && !/[+−-]\d/.test(mar) && !!yoy.querySelector('[data-role="yoy-partial-note"]'), `${foot.join(' | ')} · ${mar.replace(/\s+/g, ' ')}`);

    // ── wirklichkeit-2 (Schritt 3, N3) — vierteljährlich abgelesen (Heizmodell über die Abstände): Spanne ──
    const fewC = (await (await post('/utility/gas/contracts', { meter_id: 'm_gas_werkstatt', provider: 'Testgas', start: '2024-01-01',
      working_prices: [{ from: '2024-01-01', ct_per_kwh: 11 }], advance_payments: [{ from: '2024-01-01', amount_eur: 60 }] })).json())?.data;
    const fs = ((await json('/utility/gas/meters/m_gas_werkstatt/contract-status'))?.contracts || []).find(c => c.is_current);
    t('wirklichkeit-2 (Schritt 3): zu wenig gemessen → Spanne statt Vorschlag', fs?.suggested_advance === null
      && (fs?.projection_uncertain?.reasons || []).includes('few_measured'), JSON.stringify(fs?.projection_uncertain));
    const fv = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams('meter=m_gas_werkstatt') });
    for (let i = 0; i < 60 && !fv.view.querySelector('[data-role="balance-uncertain"]'); i++) await sleep(50);
    const fb = fv.view.querySelector('[data-role="balance-uncertain"]')?.textContent || '';
    t('wirklichkeit-2 (Schritt 3): Saldo-Karte — „weil zu wenige Monate gemessen sind, um das Heizmodell zu prüfen“',
      /unsicher: zwischen .+ und .+, weil zu wenige Monate gemessen sind, um das Heizmodell zu prüfen/.test(fb), fb.slice(0, 220));
    const fm = fv.view.querySelector('.ex-money .explainer__text')?.textContent || '';
    t('wirklichkeit-2 (Schritt 3): „Wohin geht mein Geld?“ mit Spanne', !fv.view.querySelector('.ex-money') || /je nach Schätzung zwischen/.test(fm), fm.slice(0, 220));
    // v3.15.0 (a4) — Überblick einer Art: die Schaubilder in einem Abschnitt, der beim ersten Aufruf zu ist
    t('Überblick: Schaubilder zugeklappt', !fv.view.querySelector('.ex-money') || !!fv.view.querySelector('.ex-money').closest('.fold[data-fold-key="et.fold.utility-explainers"]:not(.fold--open)'));
    if (fewC?.id) await fetch(`${HOST}/api/utility/gas/contracts/${fewC.id}`, { method: 'DELETE' });
    // dieselbe Prognose: das Jahr ohne Band, mit Grund und Hinweis
    const fcv = await renderView(`${ROOT}/views/forecast.js`);
    await sleep(600);
    const fu = fcv.view.querySelector('#util-select');
    if (fu && fu.value !== 'gas') { fu.value = 'gas'; fu.dispatchEvent(new global.window.Event('change')); await sleep(600); }
    const fms = fcv.view.querySelector('#meter-select');
    if (fms) { fms.value = 'm_gas_werkstatt'; fms.dispatchEvent(new global.window.Event('change')); }
    for (let i = 0; i < 100 && !/Heizmodell zu prüfen/.test(fcv.view.querySelector('#fc-info')?.textContent || ''); i++) await sleep(50);
    const finfo = fcv.view.querySelector('#fc-info')?.textContent || '';
    t('wirklichkeit-2 (Schritt 3): Prognose — Jahr ohne Band, weil zu wenig gemessen, mit Hinweis',
      /ohne Band, weil zu wenige Monate gemessen sind, um das Heizmodell zu prüfen/.test(finfo)
      && /Zu wenige gemessene Monate, um das Heizmodell zu prüfen: Die Prognose zeigt kein Band/.test(finfo), finfo.replace(/\s+/g, ' ').slice(0, 300));
    // N1 — Strom: das Jahresband aus der Streuung über die Jahre, nicht „je nach Winter“
    if (fu) { fu.value = 'strom'; fu.dispatchEvent(new global.window.Event('change')); }
    const fcInfo = () => fcv.view.querySelector('#fc-info')?.textContent || '';
    for (let i = 0; i < 100 && !(/Jahr: /.test(fcInfo()) && !/Heizmodell zu prüfen/.test(fcInfo())); i++) await sleep(50);
    const sinfo = fcv.view.querySelector('#fc-info')?.textContent || '';
    t('wirklichkeit-2 (Schritt 3): Prognose Strom — Jahresband nach der Streuung über die Jahre', /nach der Streuung der Monate über die Jahre/.test(sinfo) && !/je nach Winter/.test(sinfo),
      sinfo.replace(/\s+/g, ' ').slice(0, 300));
    // v3.9.0 (auswertung, Zusatzbefund) — Strom einmal im Jahr abgelesen: die Jahresmenge der letzten 365 Tage, mit Hinweis
    const yearly = (await (await post('/utility/strom/meters', { name: 'Jahresablesung Test', installed_on: '2023-03-01', parent_meter_id: 'm_strom_main' })).json())?.data?.id;
    for (const [date, counter] of [['2023-03-01', 0], ['2024-03-01', 900], ['2025-03-01', 1800], ['2026-03-01', 2900]]) {
      await post('/utility/strom/readings', { meter_id: yearly, date, counter });
    }
    const fy = fcv.view.querySelector('#meter-select');
    if (fy && yearly) {
      for (let i = 0; i < 40 && !fy.querySelector(`option[value="${yearly}"]`); i++) {
        fu.value = 'gas'; fu.dispatchEvent(new global.window.Event('change')); await sleep(300);
        fu.value = 'strom'; fu.dispatchEvent(new global.window.Event('change')); await sleep(300);
      }
      const sel = fcv.view.querySelector('#meter-select');
      sel.value = yearly; sel.dispatchEvent(new global.window.Event('change'));
    }
    for (let i = 0; i < 100 && !/letzten 365 Tage/.test(fcInfo()); i++) await sleep(50);
    t('Zusatzbefund: Prognose Strom mit Jahresablesungen — Jahresmenge der letzten 365 Tage (1.100 kWh) mit Hinweis',
      /Die Jahresmenge folgt dem Verbrauch der letzten 365 Tage \(1\.100\skWh, März 2025 bis [^)]*2026\)/.test(fcInfo()), fcInfo().replace(/\s+/g, ' ').slice(0, 400));
    if (yearly) await fetch(`${HOST}/api/utility/strom/meters/${yearly}`, { method: 'DELETE' });
    // v3.13.0 (Paket vertrag, #40) — HT/NT: die Gruppe mit Gruppenvertrag als Ziel vor ihren Zählwerken; am Zählwerk
    // ein Hinweis mit „Gruppe anzeigen“
    {
      fu.value = 'gas'; fu.dispatchEvent(new global.window.Event('change')); await sleep(300);
      fu.value = 'strom'; fu.dispatchEvent(new global.window.Event('change'));
      const gsel = () => fcv.view.querySelector('#meter-select');
      for (let i = 0; i < 100 && !gsel()?.querySelector('option[value="g_strom_wp"]'); i++) await sleep(50);
      const ids = [...(gsel()?.options || [])].map(o => o.value);
      t('Paket vertrag: Prognose bietet die Gruppe mit Gruppenvertrag vor ihren Zählwerken an',
        ids.includes('g_strom_wp') && ids.indexOf('g_strom_wp') === ids.indexOf('m_strom_wp_ht') - 1, ids.join(','));
      gsel().value = 'm_strom_wp_ht'; gsel().dispatchEvent(new global.window.Event('change'));
      const hint = fcv.view.querySelector('[data-role="fc-member-hint"]');
      for (let i = 0; i < 40 && hint?.hidden; i++) await sleep(50);
      t('Paket vertrag: am Zählwerk der Hinweis auf die Gruppe', !!hint && !hint.hidden && /Gruppe „Wärmepumpe \(HT\/NT\)“/.test(hint.textContent),
        (hint?.textContent || '').slice(0, 200));
      hint?.querySelector('[data-role="fc-pick-group"]')?.click();
      await sleep(100);
      t('Paket vertrag: „Gruppe anzeigen“ wählt die Gruppe', gsel().value === 'g_strom_wp' && !!hint?.hidden, gsel().value);
    }
    // v3.9.0 (L15) — künftiger Vertrag: Preis und Abschlag seines Beginns statt „–“.
    // v3.10.0 — beginnt er erst im nächsten Abrechnungsjahr (Stichtag 01.01.), gehört er zu keiner anstehenden
    // Abrechnung: erwarteter Saldo „–“ ohne ≈ und ohne Legende (bis v3.9 „≈“ mit rund einem Tag Kosten).
    // Der Beginn hängt am heutigen Jahr, damit der Fall in jedem Jahr derselbe bleibt (Lektion 86).
    const nextYear = new Date().getFullYear() + 1;
    const fut = (await (await post('/utility/gas/contracts', { meter_id: 'm_gas_main', provider: 'Künftig Testgas', start: `${nextYear}-06-01`,
      working_prices: [{ from: `${nextYear}-06-01`, ct_per_kwh: 9.87 }], base_prices: [{ from: `${nextYear}-06-01`, eur_per_month: 14 }],
      advance_payments: [{ from: `${nextYear}-06-01`, amount_eur: 111 }] })).json())?.data;
    const fg = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams('meter=m_gas_main') });
    for (let i = 0; i < 60 && !fg.view.querySelector('.contracts-table'); i++) await sleep(50);
    const futRow = [...fg.view.querySelectorAll('.contracts-table tr')].find(r => r.textContent.includes('Künftig Testgas'));
    const futText = futRow?.textContent.replace(/\s+/g, ' ') || '';
    t('L15 + v3.10.0: künftiger Vertrag im nächsten Abrechnungsjahr mit Arbeitspreis und Abschlag seines Beginns, Saldo „–“ ohne ≈ und ohne Legende',
      !!futRow && /9,87/.test(futText) && /111/.test(futText) && !/≈/.test(futText) && /–\s*$/.test(futText.trim())
      && !fg.view.querySelector('[data-role="expected-future"]') && !fg.view.querySelector('[data-role="future-legend"]'), futText.slice(0, 300));
    if (fut?.id) await fetch(`${HOST}/api/utility/gas/contracts/${fut.id}`, { method: 'DELETE' });
    // v3.13.0 (Paket gegenproben) — L15, der andere Fall: Beginnt der künftige Vertrag noch in der laufenden
    // Abrechnungsperiode, ist sein erwarteter Saldo eine Schätzung, „≈“ in der Zelle (data-role="expected-future").
    // Seit v3.10.0 prüfte die Suite nur den Fall im nächsten Abrechnungsjahr. Stichtag und Beginn hängen am heutigen
    // Tag (Stichtag heute + 120 Tage, Beginn in 30 Tagen), damit der Fall an jedem Tag derselbe bleibt (Lektion 86).
    {
      const dayL15 = (n) => { const d = new Date(); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
      const anchorBefore = (await json('/settings'))?.billing_cycle_anchor_gas || '01-01';
      const stL15 = await import(`${ROOT}/state.js`);
      const setAnchor = async (a) => { await fetch(`${HOST}/api/settings`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ billing_cycle_anchor_gas: a }) }); stL15.invalidateSettings(); };
      const startL15 = dayL15(30);
      await setAnchor(dayL15(120).slice(5).replace('02-29', '02-28'));   // kein Stichtag am 29.02.
      const fut2 = (await (await post('/utility/gas/contracts', { meter_id: 'm_gas_main', provider: 'Künftig laufend Testgas', start: startL15,
        working_prices: [{ from: startL15, ct_per_kwh: 9.87 }], base_prices: [{ from: startL15, eur_per_month: 14 }],
        advance_payments: [{ from: startL15, amount_eur: 111 }] })).json())?.data;
      try {
        const st2 = ((await json('/utility/gas/meters/m_gas_main/contract-status'))?.contracts || []).find(c => c.contract_id === fut2?.id);
        const fg2 = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams('meter=m_gas_main') });
        for (let i = 0; i < 60 && !fg2.view.querySelector('.contracts-table'); i++) await sleep(50);
        const row2 = [...fg2.view.querySelectorAll('.contracts-table tr')].find(r => r.textContent.includes('Künftig laufend Testgas'));
        const cell2 = row2?.querySelector('[data-role="expected-future"]');
        t('L15: künftiger Vertrag in der laufenden Abrechnungsperiode — erwarteter Saldo mit „≈“ (Schätzung)',
          !!st2?.is_future && st2.projected_end_balance != null && !st2.projection_uncertain && !!cell2 && /^≈\s/.test(cell2.textContent.trim()),
          `${st2?.projected_end_balance} bis ${st2?.settle_on} | ${(row2?.textContent || '').replace(/\s+/g, ' ').slice(0, 200)}`);
      } finally {
        if (fut2?.id) await fetch(`${HOST}/api/utility/gas/contracts/${fut2.id}`, { method: 'DELETE' });
        await setAnchor(anchorBefore);
      }
    }

    // ── wirklichkeit-2 (Punkt 1) — Heizgrenze-Vorschlag: ein Zähler, der genau unter 10,5 °C heizt ──
    const temps = await json('/temperatures');
    const hk = (await (await post('/utility/gas/meters', { name: 'Heizgrenze Test', installed_on: '2023-07-01', parent_meter_id: 'm_gas_main' })).json())?.data?.id;
    let ctr = 0;
    for (const d = new Date(Date.UTC(2023, 6, 1)); d <= new Date(Date.UTC(2026, 4, 1)); d.setUTCDate(d.getUTCDate() + 1)) {
      const iso = d.toISOString().slice(0, 10);
      if (iso.endsWith('-01')) await post('/utility/gas/readings', { meter_id: hk, date: iso, counter: Math.round(ctr * 100) / 100 });
      const avg = temps?.[iso]?.avg;
      ctr += 0.4 + 0.25 * Math.max(0, 10.5 - (avg ?? 10.5));
    }
    const hl = (await json(`/utility/gas/meters/${hk}/consumption?heat_limit=1`))?.heat_limit;
    t('wirklichkeit-2: Heizgrenze-Vorschlag über die API (nur mit ?heat_limit=1)', hl?.suggest === true && hl.best >= 9.5 && hl.best <= 11.5
      && (await json(`/utility/gas/meters/${hk}/consumption`))?.heat_limit === null, JSON.stringify({ ...hl, grid: undefined }));
    us.dispatchEvent(new global.window.Event('change'));
    await sleep(100);
    await settled(hk);
    ms.value = hk; ms.dispatchEvent(new global.window.Event('change'));
    for (let i = 0; i < 100 && !an.view.querySelector('[data-role="heat-limit"]'); i++) await sleep(50);
    const hb = an.view.querySelector('[data-role="heat-limit"]');
    const btn = hb?.querySelector('[data-role="heat-limit-apply"]');
    t('wirklichkeit-2: Analyse — Satz mit beiden Streuungen und Knopf je Zähler (Stufe Experte)', /als Heizgrenze passt das Heizmodell deutlich besser/.test(hb?.textContent || '')
      && /gilt dann für diesen Zähler/.test(hb?.textContent || '') && /Heizgrenze dieses Zählers auf/.test(btn?.textContent || '')
      && Number(btn?.dataset.value) === hl?.best, (hb?.textContent || '').trim().slice(0, 200));
    btn?.click();
    let m1 = null;
    for (let i = 0; i < 60; i++) { m1 = await json(`/utility/gas/meters/${hk}`); if (Number(m1?.hdd_base_temp) === hl?.best) break; await sleep(50); }
    const s1 = await json('/settings');
    t('wirklichkeit-2: übernommen erst per Klick — am Zähler, die Einstellung bleibt', Number(m1?.hdd_base_temp) === hl?.best && Number(s1?.hdd_base_temp) === 15,
      `${m1?.hdd_base_temp} / ${s1?.hdd_base_temp}`);
    for (let i = 0; i < 100 && !an.view.querySelector('[data-role="heat-limit-reset"]'); i++) await sleep(50);
    const own = an.view.querySelector('[data-role="heat-limit-own"]');
    t('wirklichkeit-2: danach eigene Grenze genannt, kein neuer Vorschlag, zurücknehmbar', /eigener Heizgrenze/.test(own?.textContent || '')
      && !an.view.querySelector('[data-role="heat-limit"]') && !!own?.querySelector('[data-role="heat-limit-reset"]'), (own?.textContent || '').trim().slice(0, 140));
    own?.querySelector('[data-role="heat-limit-reset"]')?.click();
    let m2 = null;
    for (let i = 0; i < 60; i++) { m2 = await json(`/utility/gas/meters/${hk}`); if (m2 && !('hdd_base_temp' in m2)) break; await sleep(50); }
    t('wirklichkeit-2: zurückgenommen — der Zähler rechnet wieder mit der Einstellung', m2 && !('hdd_base_temp' in m2), JSON.stringify(m2?.hdd_base_temp));

    // ── v3.9.0 (#38, heizgrenze) — der Vorschlag dort, wo seine Folgen sichtbar sind ──
    // Derselbe Zähler mit eigener Grenze 6 °C (sein Haus heizt unter 10,5 °C): Das Heizmodell passt
    // schlecht, die Saldo-Schätzung seines Vertrags ist unsicher, und es gibt einen Vorschlag.
    try {
      const patchJson = async (p, body) => (await fetch(`${HOST}/api${p}`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })).json();
      const toastAction = () => [...global.document.querySelectorAll('.toast__action')].pop();
      await patchJson(`/utility/gas/meters/${hk}`, { hdd_base_temp: 6 });
      const hkc = (await (await post('/utility/gas/contracts', { meter_id: hk, provider: 'Testgas', start: '2023-07-01',
        working_prices: [{ from: '2023-07-01', ct_per_kwh: 11 }], advance_payments: [{ from: '2023-07-01', amount_eur: 60 }] })).json())?.data;
      const hl6 = (await json(`/utility/gas/meters/${hk}/heat-limit`))?.heat_limit;
      t('heizgrenze: GET …/heat-limit mit Vorher/Nachher, Spanne und Wirkung auf Saldo und Abschlag', hl6?.suggest === true && hl6.current === 6
        && hl6.before?.model_quality === 'poor' && Array.isArray(hl6.range) && hl6.best >= hl6.range[0] && hl6.best <= hl6.range[1]
        && hl6.effect?.contract_id === hkc?.id && (hl6.effect.before.uncertain || []).includes('poor_fit'), JSON.stringify({ ...hl6, grid: undefined }).slice(0, 400));
      // Saldo-Karte: der Hinweis mit Knopf, übernommen mit Rückgängig
      const sv = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams(`meter=${hk}`) });
      for (let i = 0; i < 100 && !sv.view.querySelector('[data-role="heat-limit-hint"]'); i++) await sleep(50);
      const hint = sv.view.querySelector('.balance-grid ~ [data-role="heat-limit-slot"] [data-role="heat-limit-hint"]') || sv.view.querySelector('[data-role="heat-limit-hint"]');
      const best = (v) => v.toLocaleString('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
      t('heizgrenze: Saldo-Karte — Hinweis mit Vorschlag, Vorher/Nachher und Wirkung', /Die Spanne ist so breit, weil das Heizmodell schlecht/.test(hint?.textContent || '')
        && hint.textContent.includes(`Heizgrenze anpassen: Mit ${best(hl6.best)} °C passt das Heizmodell deutlich besser`)
        && /Grundlast im Sommer/.test(hint.textContent) && /Erwarteter Saldo zum .+: heute .+, mit .+ °C/.test(hint.textContent)
        && /Übernehmen \(nur dieser Zähler\)/.test(hint.querySelector('[data-role="heat-limit-hint-apply"]')?.textContent || ''), (hint?.textContent || '').replace(/\s+/g, ' ').slice(0, 400));
      // v3.15.0 (Feinschliff F4, A5-11) — sichtbar Kernsatz und Knopf, die Herleitung im Aufklapper (zu)
      {
        const more = hint?.querySelector('.fold[data-fold="heat-limit-more"]');
        const outside = [...(hint?.children || [])].filter(el => el !== more).map(el => el.textContent).join(' ');
        t('heizgrenze (F4): Herleitung zugeklappt, Kernsatz und Knopf sichtbar', !!more && !more.classList.contains('fold--open')
          && /Grundlast im Sommer/.test(more.textContent) && !/Grundlast im Sommer/.test(outside) && /Heizgrenze anpassen/.test(outside)
          && !!hint.querySelector(':scope > [data-role="heat-limit-hint-apply"]'), outside.replace(/\s+/g, ' ').slice(0, 200));
      }
      hint?.querySelector('[data-role="heat-limit-hint-apply"]')?.click();
      let ma = null;
      for (let i = 0; i < 60; i++) { ma = await json(`/utility/gas/meters/${hk}`); if (Number(ma?.hdd_base_temp) === hl6.best) break; await sleep(50); }
      for (let i = 0; i < 60 && !/Rückgängig/.test(toastAction()?.textContent || ''); i++) await sleep(50);
      t('heizgrenze: übernommen — nur dieser Zähler, Rückmeldung mit Rückgängig', Number(ma?.hdd_base_temp) === hl6.best && /Rückgängig/.test(toastAction()?.textContent || '')
        && /Heizgrenze dieses Zählers auf .+ °C gesetzt/.test([...global.document.querySelectorAll('.toast')].pop()?.textContent || ''), `${ma?.hdd_base_temp}`);
      toastAction()?.click();
      let mu = null;
      for (let i = 0; i < 60; i++) { mu = await json(`/utility/gas/meters/${hk}`); if (Number(mu?.hdd_base_temp) === 6) break; await sleep(50); }
      t('heizgrenze: Rückgängig — zurück auf die eigene Grenze von vorher (6 °C)', Number(mu?.hdd_base_temp) === 6, `${mu?.hdd_base_temp}`);
      // Zu tun auf der Übersicht: Eintrag mit beiden Knöpfen; „Nicht jetzt“ blendet ihn aus, Rückgängig holt ihn zurück
      const ag = (await json('/agenda?days=90'))?.events || [];
      const ev = ag.find(e => e.kind === 'heat_limit' && e.ref?.meter_id === hk);
      t('heizgrenze: Agenda — Art heat_limit, fällig, mit Empfehlung und Wirkung', !!ev && ev.due_now && !ev.can_mark_done && !!ev.ref?.recommendation_id
        && ev.ref?.best === hl6.best && !!ev.ref?.effect, JSON.stringify(ev)?.slice(0, 300));
      const dv = await renderView(`${ROOT}/views/todo.js`);   // v3.12.0 (M4) — die ganze Liste; die Übersicht zeigt vier Zeilen
      const hkRow = () => dv.view.querySelector(`[data-role="heat-limit-todo"][data-meter="${hk}"]`);
      for (let i = 0; i < 120 && !hkRow(); i++) await sleep(50);
      const row = hkRow()?.closest('li');
      t('heizgrenze: Zu tun — Titel, Vorher/Nachher, Wirkung, „Übernehmen (nur dieser Zähler)“ und „Nicht jetzt“',
        (row?.textContent || '').includes(`Heizgrenze anpassen: Mit ${best(hl6.best)} °C passt das Heizmodell deutlich besser`)
        && /Ein Monat weicht heute typisch um/.test(row.textContent) && /Erwarteter Saldo zum/.test(row.textContent)
        && !!row.querySelector('[data-heat-apply]') && /Nicht jetzt/.test(row.querySelector('[data-heat-later]')?.textContent || ''), (row?.textContent || '').replace(/\s+/g, ' ').slice(0, 300));
      // v3.13.0 (Paket gegenproben) — Skeptiker R2-5 seit v3.12.0 (M4): Die Übersicht hat keine „Top-Empfehlungen“ mehr
      // (die Prüfung unten fand dort nie etwas); die übrigen Empfehlungen stehen in „Zu tun“ unter den Zeilen der Agenda
      // (todo.js, restRecs ohne die Empfehlungen, die buildTodo über recId schon zeigt). Der Vorschlag steht als Zeile mit
      // „Übernehmen“ da und nicht zugleich als Empfehlung darunter; die Empfehlung gibt es (sonst sagt die Prüfung nichts).
      {
        const hkRecId = ev?.ref?.recommendation_id;
        const recsR25 = (await json('/recommendations')) || [];
        const recRows = [...dv.view.querySelectorAll('[data-role="todo-rec"]')];
        t('heizgrenze (R2-5): Zu tun — der Vorschlag nicht zugleich unter den übrigen Empfehlungen',
          !!row && !!hkRecId && recsR25.some(r => r.id === hkRecId) && !recRows.some(el => el.dataset.rec === hkRecId)
          && !recRows.some(el => /Heizgrenze anpassen/.test(el.textContent)), `${hkRecId} | ${recRows.map(el => el.dataset.rec).join(', ')}`);
      }
      row?.querySelector('[data-heat-later]')?.click();
      let gone = false;
      for (let i = 0; i < 60 && !gone; i++) { gone = !((await json('/agenda?days=90'))?.events || []).some(e => e.kind === 'heat_limit' && e.ref?.meter_id === hk); if (!gone) await sleep(50); }
      t('heizgrenze: „Nicht jetzt“ — für diesen Datenstand ausgeblendet', gone && !hkRow());
      for (let i = 0; i < 60 && !/Rückgängig/.test(toastAction()?.textContent || ''); i++) await sleep(50);
      toastAction()?.click();
      let back = false;
      for (let i = 0; i < 60 && !back; i++) { back = ((await json('/agenda?days=90'))?.events || []).some(e => e.kind === 'heat_limit' && e.ref?.meter_id === hk); if (!back) await sleep(50); }
      t('heizgrenze: Rückgängig — der Eintrag ist wieder da', back);
      // v3.9.0 (Skeptiker M10, Regel L1) — „Saldo zum …“ nennt den letzten Tag des Zeitraums wie die Saldo-Karte
      const st6 = (await json(`/utility/gas/meters/${hk}/contract-status`))?.contracts?.find(c => c.is_current);
      const fmtD = (iso) => iso.split('-').reverse().join('.');
      t('heizgrenze (M10): Wirkung „Saldo zum“ am letzten Tag des Zeitraums, nicht am Folgetag', !!st6?.settle_on && hl6.effect?.until === st6.settle_on
        && (row?.textContent || '').includes(`Erwarteter Saldo zum ${fmtD(st6.settle_on)}`), `${hl6.effect?.until} / ${st6?.settle_on} / ${st6?.effective_end}`);
      // v3.9.0 (Skeptiker N4) — Einsteiger: ein Satz, Wirkung, Knöpfe; die Fachzeilen aufklappbar darunter
      const evNow = ((await json('/agenda?days=90'))?.events || []).find(e => e.kind === 'heat_limit' && e.ref?.meter_id === hk);
      const dashM = await import(`${ROOT}/views/dashboard.js`);
      const bbox = global.document.createElement('div');
      bbox.dataset.variant = 'beginner';
      global.document.body.appendChild(bbox);
      dashM.renderTodoBox(bbox, dashM.buildTodo(evNow ? [evNow] : [], []));
      const bli = bbox.querySelector('[data-role="heat-limit-todo"]')?.closest('li');
      const shortTxt = (bli?.querySelector('.dash-todo__link')?.textContent || '').replace(/\s+/g, ' ');
      const more = bli?.querySelector('.fold[data-fold="todo-more"]');   // v3.15.0 (Feinschliff F3) — der eine Aufklapper
      const kids = bli ? [...bli.children] : [];
      t('heizgrenze (N4): Einsteiger — kurz ohne Fachwörter, Wirkung, Knöpfe vor „Mehr dazu“',
        /Genauer schätzen: Gas/.test(shortTxt) && /Dein Haus heizt erst unter etwa .+ °C draußen/.test(shortTxt) && /Saldo zum .+ statt /.test(shortTxt)
        && !/Heizmodell|Grundlast|Heizgrenze|Streuung/.test(shortTxt) && !!bli.querySelector('[data-heat-apply]') && !!bli.querySelector('[data-heat-later]')
        && !!more && !more.classList.contains('fold--open') && /Mehr dazu/.test(more.querySelector('.fold__title')?.textContent || '')
        && more.textContent.includes(`Heizgrenze anpassen: Mit ${best(hl6.best)} °C passt das Heizmodell deutlich besser`) && /Ein Monat weicht heute typisch um/.test(more.textContent)
        && kids.indexOf(bli.querySelector('[data-role="heat-limit-todo"]')) < kids.indexOf(more), shortTxt.slice(0, 300));
      bbox.remove();
      // v3.9.0 (Skeptiker N5) — eine Art Aufschub: in den Empfehlungen „Nicht jetzt“ wie in „Zu tun“, nicht „30 Tage ausblenden“
      const rv = await renderView(`${ROOT}/views/recommendations.js`);
      const recBtn = () => rv.view.querySelector(`[data-dismiss="${evNow?.ref?.recommendation_id}"]`);
      for (let i = 0; i < 100 && !recBtn(); i++) await sleep(50);
      const origFetch = global.fetch; let sent = null;
      global.fetch = (u, o) => { if (/\/dismiss$/.test(String(u)) && o?.method === 'POST') sent = JSON.parse(o.body || '{}'); return origFetch(u, o); };
      const btnTxt = recBtn()?.textContent || '';
      recBtn()?.click();
      for (let i = 0; i < 60 && !sent; i++) await sleep(50);
      global.fetch = origFetch;
      const in300 = new Date(Date.now() + 300 * 86400000).toISOString().slice(0, 10);
      t('heizgrenze (N5): Empfehlungen — „Nicht jetzt“ bis neue Monate (ein Jahr als Obergrenze), nicht „30 Tage ausblenden“',
        /^\s*Nicht jetzt\s*$/.test(btnTxt) && !!sent?.until && sent.until > in300, `${btnTxt} / ${JSON.stringify(sent)}`);
      for (let i = 0; i < 60 && !/Rückgängig/.test(toastAction()?.textContent || ''); i++) await sleep(50);
      toastAction()?.click();
      let backRec = false;
      for (let i = 0; i < 60 && !backRec; i++) { backRec = ((await json('/agenda?days=90'))?.events || []).some(e => e.kind === 'heat_limit' && e.ref?.meter_id === hk); if (!backRec) await sleep(50); }
      t('heizgrenze (N5): Rückgängig in den Empfehlungen — der Vorschlag ist wieder da', backRec);
      // v3.9.0 (Paket doku) — eine Spanne aus zwei Guthaben vom kleineren zum größeren Betrag, wie an der Saldo-Karte
      const sem = await import(`${ROOT}/lib/semantics.js`);
      const hlm = await import(`${ROOT}/lib/heat-limit.js`);
      const ends = [sem.balanceRangeEnds([-431, -325]), sem.balanceRangeEnds([-155, 8]), sem.balanceRangeEnds([100, 300]), sem.balanceRangeEnds([-325, -431])];
      const effTxt = hlm.heatLimitEffect({ best: 10, effect: { until: '2026-12-31', before: { balance_range: [-431, -325] }, after: { balance: -74 } } })[0] || '';
      const cardTxt = sem.uncertainRangeText({ projected_range: [-431, -325] });
      t('heizgrenze: Spanne aus zwei Guthaben — kleineres zuerst (Hinweis, Saldo-Karte); gemischt und Nachzahlungen wie bisher',
        JSON.stringify(ends) === JSON.stringify([[-325, -431], [-155, 8], [100, 300], [-325, -431]])
        && /zwischen ca\.\s325\s€ zu viel und ca\.\s431\s€ zu viel/.test(effTxt) && cardTxt.indexOf('325') < cardTxt.indexOf('431'), `${JSON.stringify(ends)} | ${effTxt} | ${cardTxt}`);
      // v3.9.0 (Skeptiker N4, Runde 2) — auch der Hinweis an der Saldo-Karte ist für Einsteiger kurz, mit „Mehr dazu“
      const Lv = await import(`${ROOT}/lib/levels.js`);
      Lv.applyLevel('beginner');
      const sb = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams(`meter=${hk}`) });
      for (let i = 0; i < 100 && !sb.view.querySelector('[data-role="heat-limit-hint"]'); i++) await sleep(50);
      const bh = sb.view.querySelector('[data-role="heat-limit-hint"]');
      // v3.15.0 (Feinschliff F3/F4) — der eine Aufklapper statt <details>
      const bhMore = bh?.querySelector('.fold[data-fold="heat-limit-more"]');
      const bhShort = [...(bh?.children || [])].filter(el => el !== bhMore).map(el => el.textContent).join(' ').replace(/\s+/g, ' ');
      t('heizgrenze (N4, Runde 2): Saldo-Karte für Einsteiger — kurz ohne Fachwörter, Knopf, Fachtext unter „Mehr dazu“',
        bh?.dataset.variant === 'beginner' && /Genauer schätzen: Gas/.test(bhShort) && /Dein Haus heizt erst unter etwa/.test(bhShort)
        && /Saldo zum .+ statt /.test(bhShort) && !/Heizmodell|Grundlast|Streuung/.test(bhShort) && !!bh.querySelector('[data-role="heat-limit-hint-apply"]')
        && !!bhMore && !bhMore.classList.contains('fold--open') && /Die Spanne ist so breit, weil das Heizmodell schlecht/.test(bhMore.textContent), bhShort.slice(0, 300));
      Lv.applyLevel('expert');
      // v3.9.0 (Skeptiker R2-6) — der Satz zur Effizienz nennt die Quelle ohne ganzes Jahr, nicht alle
      const effTxt2 = dashM.efficiencyIncompleteText({ year: 2025, per_source: [{ label: 'Gas', class: 'C', complete: true }, { label: 'Wärmepumpe', class: null, complete: false }] });
      t('heizgrenze (R2-6): Effizienz — „keine Klasse“ mit Namen der Quelle ohne ganzes Jahr', /^Wärmepumpe: Für 2025 liegen nicht für das ganze Jahr Daten vor, deshalb keine Klasse\./.test(effTxt2)
        && !/Gas/.test(effTxt2) && dashM.efficiencyIncompleteText({ year: 2025, per_source: [{ label: 'Gas', class: 'C', complete: true }] }) === '', effTxt2);
      // v3.9.0 (Skeptiker R2-5) — nach „Übernehmen“ und „Rückgängig“ die ganze Übersicht neu; der Vorschlag steht
      // nicht zugleich unter „Top-Empfehlungen“
      // v3.12.0 (M4) — die Übersicht zeigt vier Zeilen: Für den Fall steht der Vorschlag allein darin
      // v3.15.0 (B-64) — die Übersicht holt die Agenda aus der Sammelanfrage (Teil `agenda`): dort derselbe Filter
      const fetchEcht = global.fetch;
      global.fetch = (u, o) => (/\/agenda/.test(String(u))
        ? fetchEcht(u, o).then(async r => { const j = await r.json(); j.data.events = j.data.events.filter(e => e.kind === 'heat_limit'); return new global.Response(JSON.stringify(j), { status: 200, headers: { 'content-type': 'application/json' } }); })
        : /\/api\/dashboard(\?|$)/.test(String(u))
          ? fetchEcht(u, o).then(async r => { const j = await r.json(); const a = j.data?.parts?.agenda; if (Array.isArray(a?.data?.events)) a.data.events = a.data.events.filter(e => e.kind === 'heat_limit'); return new global.Response(JSON.stringify(j), { status: r.status, headers: { 'content-type': 'application/json' } }); })
          : fetchEcht(u, o));
      const dv5 = await renderView(`${ROOT}/views/dashboard.js`);
      const row5 = () => dv5.view.querySelector(`[data-role="heat-limit-todo"][data-meter="${hk}"]`);
      for (let i = 0; i < 120 && !row5(); i++) await sleep(50);
      const topRec = [...dv5.view.querySelectorAll('.dash-rec')].some(el => /Heizgrenze anpassen/.test(el.textContent));
      const mark = () => { const el = dv5.view.firstElementChild; if (el) el.dataset.stale = '1'; };
      const fresh = async () => { for (let i = 0; i < 160; i++) { const el = dv5.view.firstElementChild; if (el && !el.dataset.stale && !el.classList.contains('loading')) return true; await sleep(50); } return false; };
      mark();
      row5()?.querySelector('[data-heat-apply]')?.click();
      let ma5 = null;
      for (let i = 0; i < 60; i++) { ma5 = await json(`/utility/gas/meters/${hk}`); if (Number(ma5?.hdd_base_temp) === hl6.best) break; await sleep(50); }
      const redrawn = await fresh();
      for (let i = 0; i < 60 && !/Rückgängig/.test(toastAction()?.textContent || ''); i++) await sleep(50);
      mark();
      toastAction()?.click();
      let mu5 = null;
      for (let i = 0; i < 60; i++) { mu5 = await json(`/utility/gas/meters/${hk}`); if (Number(mu5?.hdd_base_temp) === 6) break; await sleep(50); }
      const redrawn2 = await fresh();
      t('heizgrenze (R2-5): Übersicht nach „Übernehmen“ und „Rückgängig“ ganz neu gezeichnet, Vorschlag nicht doppelt unter „Top-Empfehlungen“',
        !topRec && Number(ma5?.hdd_base_temp) === hl6.best && redrawn && Number(mu5?.hdd_base_temp) === 6 && redrawn2,
        `${topRec} ${ma5?.hdd_base_temp} ${redrawn} ${mu5?.hdd_base_temp} ${redrawn2}`);
      global.fetch = fetchEcht;
      // Prognose: der Hinweis, wenn das Heizmodell schlecht passt (v3.15.0, K3b: die Werkstatt je Zähler ist entfallen)
      const fw = await renderView(`${ROOT}/views/forecast.js`);
      await sleep(400);
      const fwu = fw.view.querySelector('#util-select');
      if (fwu && fwu.value !== 'gas') { fwu.value = 'gas'; fwu.dispatchEvent(new global.window.Event('change')); await sleep(400); }
      const fwm = fw.view.querySelector('#meter-select');
      if (fwm) { fwm.value = hk; fwm.dispatchEvent(new global.window.Event('change')); }
      const fcHint = () => fw.view.querySelector('[data-role="heat-limit-slot-fc"] [data-role="heat-limit-hint"]');
      for (let i = 0; i < 120 && !fcHint(); i++) await sleep(50);
      t('heizgrenze: Prognose — Hinweis mit Knopf', /Diese Prognose ist unsicher/.test(fcHint()?.textContent || '') && !!fcHint()?.querySelector('[data-role="heat-limit-hint-apply"]')
        && !fw.view.querySelector('[data-role="heat-limit-slot-ws"]'), (fcHint()?.textContent || '–').trim().slice(0, 120));
      // Analyse: Monate, die jedes Jahr gleich danebenliegen, als Muster (der Zähler mit ±40 % im Wechsel)
      const wt = (await json('/utility/gas/meters') || []).find(m => m.name === 'Werkstatt Test');
      if (wt) {
        const pats = ((await json(`/utility/gas/meters/${wt.id}/consumption`))?.anomalies || []).filter(a => a.pattern);
        us.dispatchEvent(new global.window.Event('change'));
        await sleep(100);
        await settled(wt.id);
        ms.value = wt.id; ms.dispatchEvent(new global.window.Event('change'));
        for (let i = 0; i < 100 && !an.view.querySelector('[data-role="anomaly-patterns"]'); i++) await sleep(50);
        const pb = an.view.querySelector('[data-role="anomaly-patterns"]');
        t('heizgrenze: Analyse — wiederkehrende Monate als Muster, eine Zeile je Monat', pats.length > 0 && !!pb
          && pb.querySelectorAll('li').length === new Set(pats.map(a => `${a.ym.slice(5)}|${a.kind}`)).size && /jedes Jahr/.test(pb.textContent),
          `${pats.length} · ${(pb?.textContent || '').trim().slice(0, 160)}`);
        // v3.15.0 (a4) — lange Ansicht: Muster und Liste im Abschnitt „Monate und Erklärung“, beim ersten Aufruf zu
        t('Analyse: auffällige Monate im Aufklapper, zu', pb?.closest('.fold')?.dataset.fold === 'analysis-anomalies' && !pb.closest('.fold').classList.contains('fold--open'));
      }
      // Analyse (L5): mit konkretem Vorschlag kein allgemeiner Satz mit Einstellungspfad darüber
      us.dispatchEvent(new global.window.Event('change'));
      await sleep(100);
      await settled(hk);
      ms.value = hk; ms.dispatchEvent(new global.window.Event('change'));
      for (let i = 0; i < 100 && !an.view.querySelector('[data-role="heat-limit"]'); i++) await sleep(50);
      const aq = an.view.querySelector('[data-role="anomaly-quality"]');
      t('heizgrenze (L5): Gütesperre ohne den allgemeinen Satz, wenn der Vorschlag mit Knopf darunter steht', !!an.view.querySelector('[data-role="heat-limit"] [data-role="heat-limit-apply"]')
        && !!aq && !aq.querySelector('[data-role="quality-link"]') && !/Oft passt die Heizkurve/.test(aq.textContent), (aq?.textContent || '').trim().slice(0, 200));
      // Zählerformular: eigener Block mit Feld, Erklärung und dem Vorschlag zum Eintragen
      const mclick = (el) => el?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
      global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
      const mv = await renderView(`${ROOT}/views/meters.js`, ['gas']);
      for (let i = 0; i < 80 && !mv.view.querySelector(`[data-edit-meter="${hk}"]`); i++) await sleep(50);
      mclick(mv.view.querySelector(`[data-edit-meter="${hk}"]`));
      for (let i = 0; i < 80 && !global.document.querySelector('[data-role="heat-limit-use"]'); i++) await sleep(50);
      const fld = global.document.querySelector('#mf-hdd-base');
      const use = global.document.querySelector('[data-role="heat-limit-use"]');
      t('heizgrenze: Zählerformular — Feld mit eigener Grenze, Standard als Platzhalter, Erklärung und Vorschlag', fld?.value === '6'
        && /15,0 \(Standard\)/.test(fld.getAttribute('placeholder') || '') && /Heiztag/.test(global.document.querySelector('#mf-hdd-base-hint')?.textContent || '')
        && use?.textContent.includes(`${best(hl6.best)} °C eintragen`), `${fld?.value} · ${fld?.getAttribute('placeholder')} · ${use?.textContent}`);
      mclick(use);
      t('heizgrenze: Zählerformular — „eintragen“ füllt das Feld', fld?.value === best(hl6.best).replace(/,0$/, '') || fld?.value === best(hl6.best), fld?.value);
      // Speichern: der Teil des Formulars (JSDOM kennt den Zugriff form.<name> nicht, den das ganze Formular nutzt)
      const form = fld?.closest('form');
      const { heatLimitPayload } = await import(`${ROOT}/views/meters.js`);
      const pay = (v, editing) => { fld.value = v; try { return heatLimitPayload({ hdd_base_temp: fld, querySelector: (s) => form.querySelector(s) }, editing); } catch (e) { return e.message; } };
      t('heizgrenze: Zählerformular — gespeichert wird die Zahl, leer entfernt, außerhalb 6–22 °C ein Fehler am Feld',
        JSON.stringify(pay('10,5', true)) === '{"hdd_base_temp":10.5}' && JSON.stringify(pay('', true)) === '{"hdd_base_temp":null}'
        && JSON.stringify(pay('', false)) === '{}' && /zwischen 6 und 22 °C/.test(String(pay('30', true)))
        && fld.getAttribute('aria-invalid') === 'true' && /zwischen 6 und 22/.test(form.querySelector('#mf-hdd-base-msg')?.textContent || ''),
        `${JSON.stringify(pay('10,5', true))} · ${pay('30', true)}`);
      global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
      if (hkc?.id) await fetch(`${HOST}/api/utility/gas/contracts/${hkc.id}`, { method: 'DELETE' });
      await patchJson(`/utility/gas/meters/${hk}`, { hdd_base_temp: null });
    } catch (e) { t('heizgrenze: Hinweise und Zu tun', false, e.stack || e.message); }
    fresh();

    // PV (#39): Balkonkraftwerk mit zwei Ablesungen
    await post('/demo/import', { force: true, persona: 'mieterin' });
    const s0 = await json('/settings');
    await fetch(`${HOST}/api/settings`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ active_utilities: [...new Set([...(s0.active_utilities || []), 'pv_erzeugung'])] }) });
    const pvm = (await (await post('/utility/pv_erzeugung/meters', { name: 'Balkonkraftwerk', installed_on: '2024-04-01' })).json())?.data;
    await post('/utility/pv_erzeugung/readings', { meter_id: pvm?.id, date: '2024-04-01', counter: 0 });
    await post('/utility/pv_erzeugung/readings', { meter_id: pvm?.id, date: '2025-10-01', counter: 1104.3 });
    fresh();
    const pv = await json('/pv-summary');
    t('pv: Übersicht mit Hinweis „verteilt“ und der Zahl der Ablesungen', (pv.hints || []).includes('interpolated')
      && pv.interpolation?.readings === 2 && pv.interpolation.utility === 'pv_erzeugung', JSON.stringify(pv.interpolation));
    const pvv = await renderView(`${ROOT}/views/utility.js`, ['pv_erzeugung'], { query: new URLSearchParams('year=2025') });
    await sleep(600);
    const pvNote = pvv.view.querySelectorAll('[data-role="interpolation-note"]');
    t('pv: ein Hinweis — Monatswerte verteilt, Eigenverbrauch, Ersparnis und Amortisation Schätzungen', pvNote.length === 1
      && /von 9 Monatswerten in 2025 sind verteilt|9 von 9 Monatswerten in 2025 sind verteilt/.test(pvNote[0].textContent)
      && /Eigenverbrauch, Autarkiequote, Ersparnis und Amortisation sind für diese Monate Schätzungen/.test(pvNote[0].textContent), pvNote[0]?.textContent.trim().slice(0, 200));
    t('pv: Energiefluss — verteilte Monate markiert', !!pvv.view.querySelector('[data-role="pv-interpolated-legend"]')
      && /≈/.test(pvv.view.querySelector('#pv-flow-chart')?.closest('.card')?.querySelector('[data-fold="chart-data"]')?.textContent || ''));
    // v3.15.0 (Sichtung E84) — auch die Tabelle unter dem Monatsdiagramm markiert verteilte Monate
    t('pv: Monatsdiagramm — Tabelle markiert verteilte Monate', /≈/.test(pvv.view.querySelector('#month-chart')?.closest('.card')?.querySelector('[data-fold="chart-data"]')?.textContent || ''));
  } catch (e) { t('interpolation: gemessen oder verteilt', false, e.stack || e.message); }

  // ── 24. v3.7.1 — Umgebungsname als Abzeichen neben dem Logo (Design wie „DEMO“) ──
  try {
    const patch = async (body) => (await fetch(`${HOST}/api/settings`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })).json();
    const saved = await patch({ env_name: '  <i>Test</i>   Haus  ' });
    t('umgebung: Server bereinigt und begrenzt (12 Zeichen, ohne Tags)', saved?.data?.env_name === 'Test Haus', JSON.stringify(saved?.data?.env_name));
    const dm = await import(`${ROOT}/lib/demo-mode.js`);
    let brand = global.document.querySelector('.topbar__brand');
    if (!brand) { brand = global.document.createElement('div'); brand.className = 'topbar__brand'; global.document.body.prepend(brand); }
    dm.mountEnvBadge(saved?.data?.env_name);
    const badge = brand.querySelector('[data-role="env-badge"]');
    t('umgebung: Abzeichen mit Wert, Klasse des Demo-Abzeichens, kein Knopf', badge?.textContent === 'Test Haus'
      && badge.classList.contains('demo-chip') && badge.tagName === 'SPAN' && /Umgebung: Test Haus/.test(badge.title || ''), badge?.outerHTML);
    dm.mountEnvBadge('');
    t('umgebung: ohne Wert kein Abzeichen', !brand.querySelector('[data-role="env-badge"]'));
    dm.mountEnvBadge('TEST', true);
    t('umgebung: in der öffentlichen Demo bleibt „DEMO“ (Name übergangen)', !brand.querySelector('[data-role="env-badge"]'));
    const css = readFileSync(resolve(__dir, '..', 'public', 'css', 'components.css'), 'utf8');
    t('umgebung: einzeilig auch am Handy (nowrap, schrumpft nicht)', /\.demo-chip--env\s*\{[^}]*white-space:\s*nowrap[^}]*flex-shrink:\s*0/.test(css));
    // Einstellungen → Allgemein: das Feld mit Grenze
    (await import(`${ROOT}/state.js`)).invalidateSettings();
    const sv = await renderView(`${ROOT}/views/settings.js`, ['display']);
    await new Promise(r => setTimeout(r, 500));
    const field = sv.view.querySelector('input[data-key="env_name"]');
    t('umgebung: Feld unter Einstellungen › Anzeige und Erinnerungen mit 12 Zeichen', field?.getAttribute('maxlength') === '12' && field.value === 'Test Haus', field?.outerHTML?.slice(0, 200));
    await patch({ env_name: '' });
  } catch (e) { t('umgebung: Abzeichen', false, e.stack || e.message); }

  // ── 25. v3.7.1 (GitHub #38) — /forecast beachtet hdd_base wie /consumption ──
  try {
    const get = async (p) => { const r = await fetch(`${HOST}/api${p}`); return { status: r.status, data: (await r.json())?.data }; };
    // das Schaufenster (davor lag der Haushalt der Mieterin, ohne Gas)
    await fetch(`${HOST}/api/demo/import`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ force: true }) });
    const m = 'm_gas_main';
    const [plain, at12, cons12, bad] = await Promise.all([get(`/utility/gas/meters/${m}/forecast`), get(`/utility/gas/meters/${m}/forecast?hdd_base=12`),
      get(`/utility/gas/meters/${m}/consumption?hdd_base=12`), get(`/utility/gas/meters/${m}/forecast?hdd_base=40`)]);
    const last = (r) => (r.data?.historical || []).slice(-1)[0]?.hdd;
    t('#38: /forecast?hdd_base=12 rechnet mit 12 °C (Gradtage wie /consumption?hdd_base=12)', at12.data?.hdd_base === 12 && plain.data?.hdd_base !== 12
      && last(at12) === (cons12.data?.monthly || []).slice(-1)[0]?.hdd && last(at12) !== last(plain), `${plain.data?.hdd_base} → ${at12.data?.hdd_base} · ${last(plain)} → ${last(at12)}`);
    t('#38: /forecast mit Heizgrenze außerhalb 6–22 °C: 400', bad.status === 400, String(bad.status));
  } catch (e) { t('#38: /forecast hdd_base', false, e.stack || e.message); }

  // ── 26. v3.9.0 (F1032, #40) — Rest-Abrechnung: Hinweis am Elternzähler, an seinem Vertrag, im Vertragsdialog ──
  try {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const send = async (method, path, body) => (await fetch(`${HOST}/api${path}`, { method, headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined })).json();
    // im Schaufenster hängt die Werkstatt (Gas) hinter dem Hauptzähler, bisher ohne eigenen Vertrag
    const created = await send('POST', '/utility/gas/contracts', { meter_id: 'm_gas_werkstatt', provider: 'Testversorger', start: '2023-01-01',
      working_prices: [{ from: '2023-01-01', ct_per_kwh: 9.5 }] });
    const cid = created?.data?.id;
    t('rest: Vertrag am Subzähler angelegt', !!cid, JSON.stringify(created).slice(0, 200));
    const st = (await send('GET', '/utility/gas/meters/m_gas_main/contract-status')).data;
    const withRest = (st?.contracts || []).find(c => c.rest_of);
    t('rest: contract-status des Elternzählers trägt rest_of', !!withRest && withRest.rest_of.submeters[0]?.meter_id === 'm_gas_werkstatt'
      && Math.abs(withRest.rest_of.measured - withRest.rest_of.submeters[0].kwh - withRest.rest_of.rest) < 0.2, JSON.stringify(withRest?.rest_of));
    (await import(`${ROOT}/state.js`)).invalidateSettings?.();
    const uv = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams('meter=m_gas_main') });
    await sleep(600);
    const note = uv.view.querySelector('[data-role="rest-note"]');
    t('rest: Hinweis am Elternzähler „… = … gemessen − … Werkstatt“', !!note && /gemessen − /.test(note.textContent) && /Werkstatt/.test(note.textContent)
      && /Abgerechnet wird hier nur der Rest/.test(note.textContent), note?.textContent.trim().slice(0, 200));
    const card = [...uv.view.querySelectorAll('.balance-note')].map(n => n.textContent).join(' | ');
    // v3.13.0 — aus dem Stand abgeleitet: Hat der laufende Vertrag in seiner Periode noch nichts gemessen (Mitte Januar,
    // Abrechnungsjahr ab 01.01.), trägt er kein `rest_of`, und Karte wie „Kosten & Verträge“ schweigen
    const curRest = !!(st?.contracts || []).find(c => c.is_current)?.rest_of;
    t(`rest: Hinweis an der Saldo-Karte des Vertrags ${curRest ? 'steht da' : 'fehlt wie im Vertragsstatus'}`, /Abgerechnet wird hier nur der Rest/.test(card) === curRest, card.slice(0, 200));
    // Skeptiker M9 — Menge, Preis und Kosten passen zusammen: die abgerechnete Menge steht an Kachel und Monatszeile
    const kb = uv.view.querySelector('[data-role="kpi-billed"]');
    const billedCells = [...uv.view.querySelectorAll('td[data-role="billed"]')];
    t('rest: Kachel nennt die abgerechnete Menge (Rest)', !!kb && /abgerechnet .+ \(Rest\)/.test(kb.textContent), kb?.textContent);
    t('rest: Monatstabelle mit Spalte „Abgerechnet“, kleiner als die Messung', !!uv.view.querySelector('th[data-role="col-billed"]') && billedCells.length > 0
      && billedCells.some(td => { const row = td.closest('tr'); const cells = [...row.children]; const i = cells.indexOf(td);
        return Number(td.textContent.replace(/\D/g, '')) < Number(cells[i - 1].textContent.replace(/\D/g, '')); }), String(billedCells.length));
    const sub = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams('meter=m_gas_werkstatt') });
    await sleep(600);
    const subNote = sub.view.querySelector('[data-role="sub-rest-note"]');
    t('rest: am Subzähler der Satz, was sich am Elternzähler ändert', !!subNote && /nur noch den Rest/.test(subNote.textContent), subNote?.textContent.trim());
    const rb = await import(`${ROOT}/lib/rest-billing.js`);
    const hint = rb.subContractHint({ id: 's', name: 'Wärmepumpe', parent_meter_id: 'p' }, [{ id: 'p', name: 'Hausanschluss' }]);
    t('rest: Satz im Vertragsdialog nennt beide Zähler', /„Hausanschluss“ misst „Wärmepumpe“ mit/.test(hint) && /nur noch den Rest/.test(hint), hint);
    const formula = rb.restFormula({ measured: 500, rest: 300, submeters: [{ meter_id: 's', name: 'Wärmepumpe', kwh: 200 }] }).replace(/[  ]/g, ' ');
    t('rest: Formel aus rest_of', formula === '300 kWh = 500 kWh gemessen − 200 kWh Wärmepumpe', JSON.stringify(formula));
    // Vertragsdialog: Subzähler gewählt → der Satz steht da
    const cv = await renderView(`${ROOT}/views/contracts.js`, ['gas']);
    await sleep(400);
    cv.view.querySelector('[data-action="new-contract"], #btn-new-contract, [data-new-contract]')?.click();
    await sleep(300);
    const sel = global.document.querySelector('#contract-form [name="meter_id"]');
    if (sel) { sel.value = 'm_gas_werkstatt'; sel.dispatchEvent(new global.window.Event('change', { bubbles: true })); }
    const dh = global.document.querySelector('[data-role="sub-contract-hint"]');
    t('rest: Vertragsdialog mit Subzähler zeigt den Satz', !!dh && !dh.hidden && /Hauptzähler|misst/.test(dh.textContent), dh ? `${dh.hidden} ${dh.textContent}` : 'kein Dialog');
    // Skeptiker N7 — der Rest-Hinweis auch unter „Verträge verwalten“ und „Kosten & Verträge“, der Zählertext stimmt
    const cv2 = await renderView(`${ROOT}/views/contracts.js`, ['gas']);
    await sleep(400);
    const ch = [...cv2.view.querySelectorAll('[data-role="contract-rest-hint"]')].map(x => x.textContent);
    t('rest: „Verträge verwalten“ zeigt am Elternvertrag „Rechnet nur den Rest … minus „Werkstatt““', ch.length >= 1 && ch.every(x => /Rechnet nur den Rest/.test(x) && /Werkstatt/.test(x)), ch.join(' | '));
    const ov = await renderView(`${ROOT}/views/contracts-overview.js`, []);
    await sleep(800);
    // v3.13.0 — die Zeile von Gas (im Schaufenster rechnet auch der Hauptzähler Strom einen Rest)
    const on = ov.view.querySelector('.contract-overview[data-utility="gas"] [data-role="overview-rest-note"]');
    t(`rest: „Kosten & Verträge“ ${curRest ? 'zeigt den Rest-Hinweis am Elternvertrag' : 'ohne Rest-Hinweis wie der Vertragsstatus'}`, curRest
      ? !!on && /nur der Rest/.test(on.textContent) && /Werkstatt/.test(on.textContent) : !on, on?.textContent.slice(0, 160));
    const mv2 = await renderView(`${ROOT}/views/household.js`, ['meters'], { query: new URLSearchParams('art=gas') });
    await sleep(300);
    // v3.15.0 (Feinschliff fs3, A5-15) — ohne „Elternzähler“, im Aufklapper „Mehr dazu“ (der Text bleibt im Dokument)
    t('rest: Zählerseite sagt, dass nur ein Subzähler mit eigenem Vertrag abgezogen wird',
      /Hat er einen eigenen Vertrag, rechnet der Vertrag des Hauptzählers nur den Rest/.test(mv2.view.querySelector('[data-fold="meters-info-more"]')?.textContent || ''));
    if (cid) await send('DELETE', `/utility/gas/contracts/${cid}`);
  } catch (e) { t('rest: Hinweise', false, e.stack || e.message); }

  // ── 26a. v3.13.0 — Haushalt › Zähler „Alle“: eine Sammelabfrage statt Zähler und Gruppen je Art ──
  {
    const realFetch = global.fetch;
    const calls = [];
    try {
      global.fetch = async (input, init) => { calls.push(String(input)); return realFetch(input, init); };
      const all = await renderView(`${ROOT}/views/household.js`, ['meters'], { query: new URLSearchParams() });
      await new Promise(r => setTimeout(r, 500));
      const single = calls.filter(u => /\/api\/utility\/[a-z_]+\/(meters|meter-groups)(\?|$)/.test(u));
      const sections = all.view.querySelectorAll('section.household-art[data-utility]');
      t('Haushalt › Zähler „Alle“: eine Anfrage (meters-overview), keine je Art', calls.filter(u => /\/api\/meters-overview/.test(u)).length === 1 && single.length === 0,
        `${calls.filter(u => /meters-overview/.test(u)).length} Sammel, ${single.length} einzeln`);
      t('Haushalt › Zähler „Alle“: je aktive Art ein Abschnitt mit ihren Zählern', sections.length >= 3
        && [...sections].every(s => s.querySelector('[data-action="new-meter"]')) && !!all.view.querySelector('section[data-utility="gas"] .meter-card'), `${sections.length} Abschnitte`);
    } catch (e) { t('Haushalt › Zähler „Alle“', false, e.stack || e.message); }
    finally { global.fetch = realFetch; }
  }

  // ── 26b. v3.9.0 (Gruppenverträge) — Mitglieder einer Gruppe zeigen den Gruppenvertrag ──
  // Schaufenster (Wärmepumpe HT/NT hinter dem Hauptzähler) und Eigenheim klassisch (Einliegerwohnung HT/NT).
  // Bis dahin stand unter „Kosten & Verträge“ an jedem Mitglied „Kein laufender Vertrag erfasst. Vertrag anlegen“,
  // und „Bekomme ich Geld zurück?“ ließ den Saldo des Gruppenvertrags aus.
  try {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const send = async (method, path, body) => (await fetch(`${HOST}/api${path}`, { method, headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined })).json();
    const st = await import(`${ROOT}/state.js`);
    const dash = await import(`${ROOT}/views/dashboard.js`);
    const households = [
      { persona: null, tag: 'Schaufenster', group: 'g_strom_wp', groupName: 'Wärmepumpe (HT/NT)', contract: 'Wärmestrom Musterstadt · Wärmepumpe Duo', members: ['m_strom_wp_ht', 'm_strom_wp_nt'] },
      { persona: 'eigenheim-klassisch', tag: 'Eigenheim klassisch', group: 'g_strom_einlieger', groupName: 'Einliegerwohnung (HT/NT)', contract: 'Stadtwerke Musterstadt · Heizstrom HT/NT',
        members: ['m_strom_einlieger_ht', 'm_strom_einlieger_nt'], without: 'm_strom_gartenhaus' },
    ];
    for (const h of households) {
      await send('POST', '/demo/import', h.persona ? { force: true, persona: h.persona } : { force: true });
      st.invalidateSettings?.(); st.invalidateUtilities?.();
      const meters = (await send('GET', '/utility/strom/meters')).data || [];
      const nameOf = (id) => meters.find(m => m.id === id)?.name || id;
      const gs = (await send('GET', `/utility/strom/meters/${h.group}/contract-status`)).data;
      const gc = (gs?.contracts || []).find(c => c.is_current);
      const ov = await renderView(`${ROOT}/views/contracts-overview.js`, []);
      for (let i = 0; i < 80 && !ov.view.querySelector('.contract-overview[data-utility="strom"]'); i++) await sleep(50);
      const card = ov.view.querySelector('.contract-overview[data-utility="strom"]');
      const rows = [...(card?.querySelectorAll('.contract-overview__row') || [])];
      const row = card?.querySelector(`.contract-overview__row[data-group="${h.group}"]`);
      const rowText = row?.textContent.replace(/\s+/g, ' ') || '';
      const memberRows = rows.filter(r => h.members.some(id => r.querySelector('.contract-overview__meter')?.textContent.includes(nameOf(id))));
      t(`gruppe (${h.tag}): „Kosten & Verträge“ — Mitglieder in einer Zeile mit dem Gruppenvertrag und „Über die Gruppe …“`, !!row && memberRows.length === 1 && memberRows[0] === row
        && h.members.every(id => row.querySelector('.contract-overview__meter')?.textContent.includes(nameOf(id)))
        && row.querySelector('.contract-overview__name')?.textContent.includes(h.contract)
        && (row.querySelector('[data-role="overview-group-note"]')?.textContent || '').includes(`Über die Gruppe „${h.groupName}“`), rowText.slice(0, 220));
      t(`gruppe (${h.tag}): kein „Vertrag anlegen“ an den Mitgliedern, Saldo genau einmal`, !memberRows.some(r => /Kein laufender Vertrag/.test(r.textContent))
        && row?.querySelectorAll('.contract-overview__expected').length === 1 && rows.filter(r => r.textContent.includes(h.contract)).length === 1
        // v3.10.0 (R2-3) — mit Breite der Schätzung auf den Euro („≈ 291 €“) wie die Saldo-Karte
        && !!gc && (gc.projected_end_balance == null || !!gc.projection_uncertain
          || (gc.projection_band?.half >= 1 ? new RegExp(`≈ ${Math.round(Math.abs(gc.settle_balance ?? gc.projected_end_balance))}\\s€`).test(rowText)
            : rowText.includes(Math.abs(gc.projected_end_balance).toFixed(2).replace('.', ',')))),
        `${gc?.projected_end_balance} | ${rowText.slice(0, 160)}`);
      if (h.without) {
        const lone = rows.find(r => r.querySelector('.contract-overview__meter')?.textContent.includes(nameOf(h.without)));
        t(`gruppe (${h.tag}): ein Zähler ohne Vertrag behält „Vertrag anlegen“`, !!lone && /Kein laufender Vertrag/.test(lone.textContent) && !lone.dataset.group, lone?.textContent.replace(/\s+/g, ' ').slice(0, 120));
      }
      // Verbrauchsseite eines Mitglieds: Saldo-Karte des Gruppenvertrags mit Satz, Kosten-Kachel mit Betrag
      const uv = await renderView(`${ROOT}/views/utility.js`, ['strom'], { query: new URLSearchParams(`meter=${h.members[0]}`) });
      await sleep(700);
      const note = uv.view.textContent.replace(/\s+/g, ' ');
      const kpi = uv.view.querySelector('[data-role="kpi-cost"]')?.textContent || '';
      t(`gruppe (${h.tag}): Verbrauchsseite des Mitglieds — Saldo-Karte über den Gruppenvertrag, Kosten-Kachel ohne „kein Vertrag“`,
        note.includes(`Gruppenvertrag „${h.groupName}“`) &&!!uv.view.querySelector('.balance-verdict__value') && /€/.test(kpi) && !/kein Vertrag/i.test(kpi),
        `${kpi.trim().slice(0, 60)} | ${uv.view.querySelector('.balance-verdict__value')?.textContent.trim()}`);
      // „Bekomme ich Geld zurück?“ (Einsteiger): der Gruppenvertrag einmal, mit dem Saldo aus contract-status
      const sum = (await send('GET', '/summary')).data;
      const byKey = new Map((await st.activeUtilities()).map(u => [u.key, u]));
      const lines = dash.beginnerMoneyLines(sum?.meters || [], byKey).map(l => l.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' '));
      const gl = lines.filter(l => l.includes(h.groupName));
      t(`gruppe (${h.tag}): „Bekomme ich Geld zurück?“ nennt den Gruppenvertrag einmal`, gl.length === 1 && h.members.every(id => !lines.some(l => l.includes(`(${nameOf(id)})`)))
        && sum.meters.filter(m => h.members.includes(m.meter_id)).every(m => m.contract === null && m.group_contract?.contract?.contract_id === gc?.contract_id), lines.join(' | ').slice(0, 260));
    }
  } catch (e) { t('gruppe: Gruppenvertrag an den Mitgliedern', false, e.stack || e.message); }

  // ── 26c. v3.10.0 (#40) — Einspeisung in der Kaskade: Zählerdialog, Zählerkarte, Sonnenstrom je Strang ──
  // Im Schaufenster ein zweites Einspeisezählwerk am Zähler „Wärmepumpe HT“ (hinter dem Hauptzähler);
  // zwei Stände über 2025, damit die Monate von Erzeugung, Einspeisung und Zählwerk zusammen abgedeckt sind
  try {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const send = async (method, path, body) => (await fetch(`${HOST}/api${path}`, { method, headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined })).json();
    await send('POST', '/demo/import', { force: true });   // das Schaufenster
    (await import(`${ROOT}/state.js`)).invalidateSettings?.();
    const mv = await renderView(`${ROOT}/views/meters.js`, ['pv_einspeisung']);
    await sleep(300);
    mv.view.querySelector('[data-action="new-meter"]')?.click();
    await sleep(400);
    const sel = global.document.querySelector('#modal-root #mf-cascade');
    const opts = sel ? [...sel.options].map(o => o.value) : [];
    t('kaskade: Zählerdialog der Einspeisung mit „Einspeisezählwerk von“, nur Stromzähler hinter einem anderen',
      !!sel && !sel.disabled && opts[0] === '' && opts.includes('m_strom_wp_ht') && !opts.includes('m_strom_main')
      && /Einspeisung in der Kaskade/.test(sel.closest('fieldset')?.textContent || ''), `${!!sel} ${opts.join(',')}`);
    // speichern: die Verbindung kommt an
    const form = global.document.querySelector('#modal-root #meter-form');
    if (form && sel) {
      // JSDOM kennt `form.<name>` nicht (Browser: benannte Felder des Formulars, auch `name`); hier nachgebildet
      for (const el of form.querySelectorAll('[name]')) Object.defineProperty(form, el.getAttribute('name'), { value: el, configurable: true });
      form.querySelector('[name="name"]').value = 'Testzählwerk Dialog';
      sel.value = 'm_strom_wp_nt';
      global.document.querySelector('#modal-root [data-act="save"]')?.click();
    }
    let saved = null;
    for (let i = 0; i < 20 && !saved; i++) {
      await sleep(250);
      saved = ((await send('GET', '/utility/pv_einspeisung/meters')).data || []).find(m => m.name === 'Testzählwerk Dialog') || null;
    }
    t('kaskade: Zählerdialog speichert „Einspeisezählwerk von“', saved?.cascade_meter_id === 'm_strom_wp_nt',
      `${JSON.stringify(saved?.cascade_meter_id ?? null)} ${(global.document.querySelector('#toast-stack')?.textContent || '').trim().slice(0, 160)}`);
    global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
    if (saved?.id) await send('DELETE', `/utility/pv_einspeisung/meters/${saved.id}`);
    const created = await send('POST', '/utility/pv_einspeisung/meters', { name: 'Testzählwerk Z2', installed_on: '2024-12-01', obis: '2.8.0', cascade_meter_id: 'm_strom_wp_ht' });
    const fid = created?.data?.id;
    const pv0 = (await send('GET', '/pv-summary')).data;
    const y25 = (pv0?.yearly || []).find(y => y.year === 2025);
    const mid = Math.round(((y25?.einspeisung_kwh || 0) + (y25?.erzeugung_kwh || 0)) / 2);
    for (const [date, counter] of [['2025-01-01', 0], ['2026-01-01', mid]]) await send('POST', '/utility/pv_einspeisung/readings', { meter_id: fid, date, counter });
    const pv1 = (await send('GET', '/pv-summary')).data;
    const y1 = (pv1?.yearly || []).find(y => y.year === 2025);
    t('kaskade: Einspeisung ins Netz bleibt, das Zählwerk zählt nicht zusätzlich', !!fid && Math.abs((y1?.einspeisung_kwh ?? -1) - (y25?.einspeisung_kwh ?? -2)) < 0.2,
      `${y25?.einspeisung_kwh} → ${y1?.einspeisung_kwh}`);
    t('kaskade: /pv-summary nennt den Sonnenstrom je Strang (dahinter und vorn)', y1?.cascade?.months > 0
      && (y1.cascade.strands || []).map(s => s.position).join() === 'behind,front', JSON.stringify(y1?.cascade)?.slice(0, 200));
    const mv2 = await renderView(`${ROOT}/views/meters.js`, ['pv_einspeisung']);
    await sleep(300);
    t('kaskade: Zählerkarte mit „Zählwerk in der Kaskade“', [...mv2.view.querySelectorAll('[data-role="cascade-tag"]')].some(x => /Zählwerk in der Kaskade/.test(x.textContent)));
    const uv = await renderView(`${ROOT}/views/utility.js`, ['pv_erzeugung'], { query: new URLSearchParams('year=2025') });
    await sleep(700);
    const card = uv.view.querySelector('[data-role="pv-cascade"]');
    const kpis = card ? [...card.querySelectorAll('[data-strand]')].map(k => k.querySelector('.kpi__label')?.textContent) : [];
    t('kaskade: PV-Erzeugung zeigt „Sonnenstrom je Strang 2025“ mit beiden Strängen nach Rolle', !!card && /Sonnenstrom je Strang 2025/.test(card.textContent)
      && kpis.join('|') === 'Wärmepumpe (Heizstrom)|Haushalt' && /Gerechnet aus \d+ Monat/.test(card.textContent), `${kpis.join('|')} ${card?.textContent.replace(/\s+/g, ' ').slice(0, 200)}`);
    // v3.10.0 (Skeptiker M5) — das Zählwerk ist nur zweimal abgelesen, jeder Monat verteilt: ≈ an den
    // Strängen, der Satz „geschätzt“, keine Warnung „bitte die Ablesungen prüfen“
    const vals = card ? [...card.querySelectorAll('[data-strand] .kpi__value')].map(v => v.textContent.trim()) : [];
    t('kaskade: verteilte Monate mit ≈ und „geschätzt“, ohne Warnung', vals.length === 2 && vals.every(v => v.startsWith('≈'))
      && /geschätzt/.test(card?.querySelector('[data-role="pv-cascade-estimated"]')?.textContent || '') && !card.querySelector('.infobox--achtung'),
      `${vals.join(' | ')} ${card?.querySelector('.infobox--achtung')?.textContent || ''}`);
    // Wärmepumpe: ein geschätzter Monat ohne Arbeitszahl, mit ≈ am Strom und einem Satz
    const U = await import(`${ROOT}/views/utility.js?t=${Date.now()}`);
    const hpHtml = U.heatPumpCardHtml({ jaz: 3.0, jaz_heating_season: null, months_covered: 2, heat_kwh: 3000, elec_kwh: 950, linked: true,
      months: [{ ym: '2025-07', heat_kwh: 1500, elec_kwh: 450, cop: null, estimated: true }, { ym: '2025-05', heat_kwh: 1500, elec_kwh: 500, cop: 3.0 }] }, null, 2025);
    const hpBox = global.document.createElement('div');
    hpBox.innerHTML = hpHtml;
    const estRow = hpBox.querySelector('tr[data-estimated]');
    t('kaskade: Arbeitszahl je Monat nur gemessen, geschätzter Monat mit ≈ und „–“', !!estRow && /≈/.test(estRow.children[2].textContent)
      && estRow.children[3].textContent.trim() === '–' && hpBox.querySelectorAll('tr[data-estimated]').length === 1
      && /nicht gemessen/.test(hpBox.querySelector('[data-role="hp-estimated"]')?.textContent || ''), estRow?.textContent.replace(/\s+/g, ' '));
    // N10 — Effizienz: der Satz „aus dem Netz“, nur mit grid_only
    const D = await import(`${ROOT}/views/dashboard.js?t=${Date.now()}`);
    t('kaskade: Effizienz sagt „nur Strom aus dem Netz“ (Wärmepumpe vorn in der Kaskade)',
      /aus dem Netz/.test(D.efficiencyGridOnlyText({ per_source: [{ utility: 'strom', grid_only: true }] }))
      && D.efficiencyGridOnlyText({ per_source: [{ utility: 'strom' }] }) === '');
    await send('POST', '/demo/import', { force: true });
  } catch (e) { t('kaskade: Einspeisung in der Kaskade', false, e.stack || e.message); }

  // ── 27. v3.9.0 (F1032, #40) — Assistent „Messkonzept“: Einstieg, Schaltbilder, Vorschau, Anlegen ──
  try {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const send = async (method, path, body) => (await fetch(`${HOST}/api${path}`, { method, headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined })).json();
    // die Mieterin: ein Stromzähler mit laufendem Vertrag
    await send('POST', '/demo/import', { force: true, persona: 'mieterin' });
    (await import(`${ROOT}/state.js`)).invalidateSettings?.();
    const before = (await send('GET', '/utility/strom/meters')).data || [];
    const mv = await renderView(`${ROOT}/views/meters.js`, ['strom']);
    await sleep(300);
    const btn = mv.view.querySelector('[data-action="concept"]');
    t('concept: Zähler „Strom“ bieten „Messkonzept einrichten“', !!btn && /Messkonzept einrichten/.test(btn.textContent));
    btn?.click();
    await sleep(400);
    const q = (s) => global.document.querySelector(`#modal-root ${s}`);
    const next = async (ms = 400) => { q('[data-act="next"]').click(); await sleep(ms); };
    t('concept: Dialog mit Schritt 1 (Aufbau)', q('[data-role="concept-body"]')?.dataset.step === 'setup' && !!q('input[name="cw-pv"]'));
    q('input[name="cw-device"][value="heat_pump"]').click(); await sleep(50);
    q('input[name="cw-tou"][value="device"]').click(); await sleep(50);
    await next();
    const cards = [...global.document.querySelectorAll('#modal-root .concept-layout')];
    const arts = cards.map(c => c.querySelector('svg.ill[role="img"]'));
    t('concept: drei Aufbauten mit Schaltbild (role="img", Titel)', cards.length === 3 && arts.every(s => s && /^Schaltbild: /.test(s.querySelector('title')?.textContent || '')),
      cards.map(c => c.dataset.concept).join());
    const cascade = q('input[name="cw-concept"][value="cascade"]');
    t('concept: Kaskade gesperrt bei HT/NT nur am Gerät, mit Grund', cascade?.disabled && /HT\/NT/.test(cascade.closest('label').textContent));
    q('input[name="cw-concept"][value="behind"]').click(); await sleep(50);
    await next(600);
    const exMain = q('select[data-slot="main"][data-field="existing"]');
    t('concept: vorhandener Stromzähler vorgewählt (keine Doppelten)', exMain?.value === before[0]?.id, `${exMain?.value} / ${before.map(m => m.id).join()}`);
    const devObis = [...global.document.querySelectorAll('#modal-root input[data-slot="dev"][data-field="obis"]')].map(i => i.value);
    t('concept: Wärmepumpe mit zwei Zählwerken, OBIS vorbelegt', devObis.join() === '1.8.1,1.8.2', devObis.join());
    const serial = q('input[data-slot="dev"][data-field="serial"]');
    serial.value = 'TEST-WP-1'; serial.dispatchEvent(new global.window.Event('input', { bubbles: true }));
    // Skeptiker R2-1 — Stand beim Einbau je Zählwerk (wird eine Ablesung am Einbautag)
    for (const [r, v] of [['ht', '500'], ['nt', '300']]) {
      const el = q(`input[data-slot="dev"][data-reg="${r}"][data-field="initial_counter"]`);
      el.value = v; el.dispatchEvent(new global.window.Event('input', { bubbles: true }));
    }
    await next();
    // Skeptiker M11 — am Hauszähler der laufende Vertrag statt leerer Felder; N16 — sein Name statt „Hauszähler“
    t('concept: Verträge, am Hauszähler der laufende Vertrag und der Satz zur Rest-Abrechnung', q('[data-role="concept-body"]')?.dataset.step === 'contracts'
      && /Laufender Vertrag/.test(q('[data-role="cw-running-contract"]')?.textContent || '') && !q('input[data-contract="main"]')
      && /Rechnet nur den Rest/.test(q('[data-role="cw-rest-note"]')?.textContent || ''), q('[data-contract-slot="main"]')?.textContent.replace(/\s+/g, ' ').slice(0, 200));
    const legendMain = q('[data-contract-slot="main"] legend')?.textContent || '';
    t('concept: der vorhandene Zähler heißt wie er, nicht „Hauszähler“', legendMain.includes(before[0].name) && !legendMain.includes('Hauszähler'), legendMain);
    const fill = (sel, v) => { const el = q(sel); el.value = v; el.dispatchEvent(new global.window.Event('input', { bubbles: true })); };
    fill('input[data-contract="dev"][data-field="provider"]', 'Testtarif');
    fill('input[data-contract="dev"][data-field="ct"]', '24,5');
    fill('input[data-contract="dev"][data-field="ct_nt"]', '19');
    fill('input[data-contract="dev"][data-field="start"]', '2025-01-01');
    await next(600);
    const ops = [...global.document.querySelectorAll('#modal-root [data-role="cw-actions"] li')].map(li => li.dataset.op);
    t('concept: Zusammenfassung mit eigenem Schaltbild und den Schritten', q('.concept-summary__art svg[role="img"] title')?.textContent === 'Schaltbild deiner Anlage'
      && ops.includes('update_meter') && ops.filter(o => o === 'create_meter').length === 2 && ops.includes('create_group') && ops.includes('create_contract') && !ops.includes('skip_contract'), ops.join());
    const restFrom = q('[data-role="cw-notices"] [data-notice="rest_from"]')?.textContent || '';
    t('concept: Zusammenfassung sagt, dass der Hausvertrag rückwirkend ab Vertragsbeginn nur den Rest rechnet', /Rückwirkend ab 01\.01\.2025/.test(restFrom)
      && restFrom.includes(before[0].name) && /nur noch den Rest/.test(restFrom), restFrom);
    const readOps = [...global.document.querySelectorAll('#modal-root [data-role="cw-actions"] [data-op="create_reading"]')].map(li => li.textContent);
    t('concept: Stand beim Einbau je Zählwerk als Ablesung am Einbautag (R2-1)', readOps.length === 2 && readOps.every(x => /am 01\.01\.2025/.test(x))
      && readOps.some(x => /500/.test(x)) && readOps.some(x => /300/.test(x)), readOps.join(' | '));
    t('concept: das neue Gerät ist ab Vertragsbeginn eingebaut, nicht heute', /eingebaut am 01\.01\.2025/.test(q('[data-role="cw-actions"] [data-op="create_meter"]')?.textContent || ''),
      q('[data-role="cw-actions"] [data-op="create_meter"]')?.textContent);
    await next(900);
    t('concept: nach „Anlegen“ ist der Dialog zu', !q('[data-role="concept-body"]'));
    const after = (await send('GET', '/utility/strom/meters')).data || [];
    const wp = after.filter(m => m.role === 'heat_pump');
    t('concept: zwei Zählwerke der Wärmepumpe hinter dem vorhandenen Zähler, in einer Gruppe', after.length === before.length + 2 && wp.length === 2
      && wp.every(m => m.parent_meter_id === before[0].id && m.meter_group_id && m.meter_group_id === wp[0].meter_group_id)
      && wp.map(m => m.obis).sort().join() === '1.8.1,1.8.2' && wp.every(m => m.devices?.[0]?.serial === 'TEST-WP-1')
      && wp.every(m => m.devices?.[0]?.installed_on === '2025-01-01'), after.map(m => `${m.name}:${m.obis || ''}:${m.devices?.[0]?.installed_on}`).join(' | '));
    const startReads = [];
    for (const m of wp) {
      const rs = (await send('GET', `/utility/strom/readings?meter_id=${encodeURIComponent(m.id)}`)).data || [];
      startReads.push(...rs.filter(x => x.date === '2025-01-01').map(x => `${m.obis}:${x.counter}`));
    }
    t('concept: nach „Anlegen“ steht der Stand beim Einbau als Ablesung am 01.01.2025', startReads.sort().join() === '1.8.1:500,1.8.2:300', startReads.join());
    const contracts = ((await send('GET', '/utility/strom/contracts')).data || []).filter(c => !c.is_shadow);
    const gc = contracts.find(c => c.provider === 'Testtarif');
    t('concept: Gruppenvertrag mit Preis je Zählwerk, kein zweiter Vertrag am Hauszähler', !!gc && gc.meter_group_id === wp[0].meter_group_id
      && Object.keys(gc.working_prices_by_meter || {}).length === 1 && !contracts.some(c => c.provider === 'Doppelt'), JSON.stringify(gc || {}).slice(0, 200));
    const snaps = (await send('GET', '/backup/snapshots')).data || [];
    t('concept: vorher ein Snapshot', JSON.stringify(snaps).includes('concept_'), JSON.stringify(snaps).slice(0, 160));
  } catch (e) { t('concept: Assistent', false, e.stack || e.message); }

  // ── 28. v3.9.0 (ablesung-pruefen) — Zwischenablesung prüfen: Zu tun, Liste, Dialog, Knöpfe ──
  // Ein Gaszähler im Schaufenster, monatlich abgelesen, Verbrauch nach Formel (0,7 m³ am Tag
  // + 0,35 m³ je Gradtag); am 01.02.2025 steht der Stand um 60 % des Januars zu hoch.
  try {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const send = async (method, path, body) => (await fetch(`${HOST}/api${path}`, { method, headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined })).json();
    const toastAction = () => [...global.document.querySelectorAll('.toast__action')].pop();
    const until = async (fn, n = 80) => { let v; for (let i = 0; i < n; i++) { v = await fn(); if (v) return v; await sleep(50); } return v; };
    const agenda = async () => (await send('GET', '/agenda?days=90')).data?.events || [];
    await send('POST', '/demo/import', { force: true });
    const st = await import(`${ROOT}/state.js`);
    st.invalidateSettings?.(); st.invalidateUtilities?.();
    const temps = (await send('GET', '/temperatures')).data || {};
    const formula = async (name, scale, offsets = {}) => {
      const id = (await send('POST', '/utility/gas/meters', { name, installed_on: '2023-07-01', parent_meter_id: 'm_gas_main' }))?.data?.id;
      let c = 10000; const rows = []; const month = {};
      for (const d = new Date(Date.UTC(2023, 6, 1)); d <= new Date(Date.UTC(2026, 4, 1)); d.setUTCDate(d.getUTCDate() + 1)) {
        const iso = d.toISOString().slice(0, 10);
        if (iso.endsWith('-01')) rows.push([iso, c]);
        const v = (0.7 + 0.35 * Math.max(0, 15 - (temps[iso]?.avg ?? 10))) * scale(iso);
        month[iso.slice(0, 7)] = (month[iso.slice(0, 7)] || 0) + v;
        c += v;
      }
      for (const [date, ctr] of rows) {
        await send('POST', '/utility/gas/readings', { meter_id: id, date, counter: Math.round((ctr + (offsets[date] ? offsets[date](month) : 0)) * 100) / 100 });
      }
      return id;
    };
    const mid = await formula('Ablesung Test', () => 1, { '2025-02-01': (m) => 0.6 * m['2025-01'] });
    // Skeptiker H4: eine Notiz am Stand vor dem Abstand davor steht im Befund
    const jan1 = ((await send('GET', `/utility/gas/readings?meter_id=${encodeURIComponent(mid)}`)).data || []).find(r => r.date === '2025-01-01');
    await send('PATCH', `/utility/gas/readings/${encodeURIComponent(jan1?.id)}`, { note: 'Besuch über Neujahr' });
    const rc = (await send('GET', `/utility/gas/meters/${mid}/reading-checks`)).data;
    const rid = rc?.checks?.[0]?.reading_ids?.[0];
    t('ablesung: GET …/reading-checks — ein Befund für den Stand vom 01.02.2025, zu hoch, mit Vorschlag', rc?.checks?.length === 1
      && rc.checks[0].date === '2025-02-01' && rc.checks[0].direction === 'high' && rc.checks[0].before.ratio > 1.4 && rc.checks[0].after.ratio < 0.5
      && rc.checks[0].suggested?.[0]?.suggested < rc.checks[0].suggested?.[0]?.counter && rc.basis === 'heat_model', JSON.stringify(rc).slice(0, 400));
    const ev = (await agenda()).find(e => e.kind === 'reading_check' && e.ref?.meter_id === mid);
    t('ablesung: Agenda — Art reading_check, fällig, nicht abhakbar, Titel mit Datum', !!ev && ev.due_now && !ev.can_mark_done
      && /Ablesung vom 01\.02\.2025 prüfen \(Ablesung Test\)/.test(ev.title) && ev.uid === `reading_check-gas-${mid}-2025-02-01`, JSON.stringify(ev)?.slice(0, 300));
    const todo = (await send('GET', '/todo')).data;
    t('ablesung: /api/todo zählt den Eintrag', (todo?.items || []).some(i => i.uid === ev?.uid), `${todo?.count}`);

    // Zu tun auf der Übersicht: Titel, davor/danach, Vermutung, drei Knöpfe
    const dv = await renderView(`${ROOT}/views/todo.js`);
    const rowOf = (kind, id) => dv.view.querySelector(`[data-role="reading-check-todo"][data-kind="${kind}"][data-meter="${id}"]`)?.closest('li');
    const row = await until(() => rowOf('check', mid), 120);
    const rt = (row?.textContent || '').replace(/\s+/g, ' ');
    t('ablesung: Zu tun — „Ablesung vom … prüfen“, gemessen gegen erwartet davor und danach, Vermutung, drei Knöpfe',
      /Ablesung vom 01\.02\.2025 prüfen/.test(rt) && /Davor \(01\.01\.2025 bis 01\.02\.2025\): .+ gemessen, erwartet rund/.test(rt)
      && /Danach \(01\.02\.2025 bis 01\.03\.2025\)/.test(rt) && /Der Stand liegt vermutlich um rund .+ zu hoch/.test(rt)
      && /Notizen: 01\.01\.2025 „Besuch über Neujahr“/.test(rt)
      && /Stand ist richtig/.test(row.querySelector('[data-rc-verify]')?.textContent || '') && /Nur für die Abrechnung/.test(row.querySelector('[data-rc-billing]')?.textContent || '')
      && row.querySelector('[data-rc-correct]')?.getAttribute('href') === `#/utility/gas?meter=${encodeURIComponent(mid)}&edit_reading=${encodeURIComponent(rid)}`
      && !row.querySelector('[data-todo-done]'), rt.slice(0, 400));
    // „Stand ist richtig“: weg, mit Rückgängig wieder da
    global.document.querySelectorAll('.toast').forEach(el => el.remove());
    row.querySelector('[data-rc-verify]').click();
    const gone = await until(async () => !(await agenda()).some(e => e.kind === 'reading_check' && e.ref?.meter_id === mid));
    const r1 = (await send('GET', `/utility/gas/readings?meter_id=${encodeURIComponent(mid)}`)).data?.find(r => r.id === rid);
    t('ablesung: „Stand ist richtig“ — Merker an der Ablesung, Eintrag weg', gone && r1?.is_verified === true, JSON.stringify(r1));
    await until(() => /Rückgängig/.test(toastAction()?.textContent || ''));
    toastAction()?.click();
    const back = await until(async () => (await agenda()).some(e => e.kind === 'reading_check' && e.ref?.meter_id === mid));
    t('ablesung: Rückgängig — der Eintrag ist wieder da', !!back);
    // „Nur für die Abrechnung“: Merker, Monatswerte überbrückt, Rechnung prüfen mit dem Stand
    const dv2 = await renderView(`${ROOT}/views/todo.js`);
    const row2 = await until(() => dv2.view.querySelector(`[data-role="reading-check-todo"][data-kind="check"][data-meter="${mid}"]`), 120);
    row2?.querySelector('[data-rc-billing]')?.click();
    const r2 = await until(async () => (await send('GET', `/utility/gas/readings?meter_id=${encodeURIComponent(mid)}`)).data?.find(r => r.id === rid && r.is_billing_only));
    const mon = (await send('GET', `/utility/gas/meters/${mid}/consumption`)).data?.monthly || [];
    const jan = mon.find(m => m.ym === '2025-01');
    const bc = (await send('GET', `/utility/gas/meters/${mid}/bill-check?from=2025-01-01&to=2025-02-01`)).data;
    t('ablesung: „Nur für die Abrechnung“ — Januar überbrückt, Rechnung prüfen rechnet mit dem Stand', !!r2 && jan?.bridged === true
      && Math.abs((bc?.totals?.kwh ?? 0) - (jan?.billed_kwh ?? -1)) < 1 && (bc?.totals?.kwh ?? 0) > jan.kwh * 1.3, `${jan?.kwh} / ${jan?.billed_kwh} / ${bc?.totals?.kwh}`);
    // Liste der Ablesungen: Marke „NUR ABRECHNUNG“ und der Satz über der Liste
    const lv = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams(`meter=${mid}&year=2025`) });
    const pill = await until(() => lv.view.querySelector(`tr[data-reading-id="${rid}"] [data-role="billing-only-pill"]`), 120);
    t('ablesung: Liste — Marke „Nur Abrechnung“ mit Erklärung und Satz über der Liste', /Nur Abrechnung/.test(pill?.textContent || '')
      && /1 Stand gilt nur für die Abrechnung/.test(lv.view.querySelector('[data-role="billing-only-note"]')?.textContent || ''));
    // Skeptiker M9: Monatszeile mit der abgerechneten Menge, eigene Legende „nach dem Wetter“
    const billedCell = lv.view.querySelector('[data-role="billed-qty"]');
    const bridgedLegend = lv.view.querySelector('[data-role="bridged-legend"]')?.textContent || '';
    // gibt es die Spalte „Abgerechnet“ (Rest-Abrechnung, messkonzepte), steht die Menge dort statt daneben
    const digits = (s) => String(s ?? '').replace(/\D/g, '');
    const billedInCol = !!lv.view.querySelector('[data-role="col-billed"]')
      && [...lv.view.querySelectorAll('[data-role="billed"]')].some(td => digits(td.textContent) === digits(Math.round(jan?.billed_kwh ?? -1)));
    t('ablesung: Monatstabelle — überbrückter Monat mit abgerechneter Menge, Legende nach dem Wetter, nicht „gleichmäßig“',
      (/\(abgerechnet [\d.]+\)/.test(billedCell?.textContent || '') || billedInCol) && !!lv.view.querySelector('[data-role="bridged"]')
      && /nach dem Wetter verteilt/.test(bridgedLegend) && !/gleichmäßig/.test(bridgedLegend)
      && !/gleichmäßig/.test(lv.view.querySelector('[data-role="interpolated-legend"]')?.textContent || ''),
      `${billedCell?.textContent} · ${bridgedLegend.slice(0, 120)}`);
    // Skeptiker R2-9: Überbrückung im selben Jahr (Januar bis März): Summen gleich, kein Satz.
    // Über den Jahreswechsel (Stand am 01.01.2025 nur für die Abrechnung): Satz zum Unterschied
    const noNote = !lv.view.querySelector('[data-role="bridged-total-note"]');
    const yid = await formula('Jahreswechsel Test', () => 1, { '2025-01-01': (m) => -0.5 * m['2024-12'] });
    const yJan = ((await send('GET', `/utility/gas/readings?meter_id=${encodeURIComponent(yid)}`)).data || []).find(r => r.date === '2025-01-01');
    await send('PATCH', `/utility/gas/readings/${encodeURIComponent(yJan?.id)}`, { is_billing_only: true });
    const yv = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams(`meter=${yid}&year=2025`) });
    const yNote = (await until(() => yv.view.querySelector('[data-role="bridged-total-note"]'), 120))?.textContent || '';
    t('ablesung: Monatstabelle — Satz zum Unterschied der Summen nur, wenn die Überbrückung über den Jahreswechsel reicht',
      noNote && /weichen Monatswert und abgerechnete Menge zusammen um [\d.]+ kWh ab/.test(yNote) && /Jahreswechsel/.test(yNote),
      `${noNote} · ${yNote.slice(0, 200)}`);
    await send('DELETE', `/utility/gas/meters/${yid}`);
    // zurück (Rückgängig ist oben schon geprüft): den Merker direkt entfernen
    await send('PATCH', `/utility/gas/readings/${encodeURIComponent(rid)}`, { is_billing_only: false });
    global.document.querySelectorAll('.toast').forEach(el => el.remove());
    // Liste: Marke „AUFFÄLLIG“ am Stand, Knopf „Stand ist richtig“, „nur auffällige“ zählt ihn
    const lv2 = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams(`meter=${mid}&year=2025`) });
    const cp = await until(() => lv2.view.querySelector(`tr[data-reading-id="${rid}"] [data-role="reading-check-pill"]`), 120);
    const why = cp?.nextElementSibling?.getAttribute('data-info-text') || '';
    t('ablesung: Liste — Marke „Auffällig“ mit Erklärung (davor, danach, Vermutung) und Knopf „Stand ist richtig“', /Auffällig/.test(cp?.textContent || '')
      && /Davor \(.+\): .+ gemessen, erwartet rund .+ Danach/.test(why) && /zu hoch/.test(why)
      && !!lv2.view.querySelector(`tr[data-reading-id="${rid}"] [data-action="verify-reading"]`),
      why.slice(0, 300) || `${JSON.stringify((await send('GET', `/utility/gas/meters/${mid}/reading-checks`)).data?.checks?.map(c => c.reading_ids))} · ${lv2.view.querySelector(`tr[data-reading-id="${rid}"]`)?.innerHTML?.slice(0, 300) || 'keine Zeile'}`);
    // Korrigieren: der Dialog mit Befund und „Einsetzen“; Häkchen „Nur für die Abrechnung“
    global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
    await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams(`meter=${mid}&edit_reading=${rid}`) });
    const hint = await until(() => global.document.querySelector('.modal [data-role="reading-check-hint"]'), 120);
    const cf = global.document.querySelector('.modal #rf-counter');
    const before = cf?.value;
    global.document.querySelector('.modal [data-act="use-suggested"]')?.click();
    t('ablesung: Korrigieren — Bearbeiten-Dialog mit Befund, „Einsetzen“ setzt den passenden Stand, Häkchen da', !!hint
      && /Passen würde ein Stand von rund/.test(hint.textContent) && cf?.value !== before
      && Math.abs(parseFloat((cf?.value || '').replace(/\./g, '').replace(',', '.')) - rc.checks[0].suggested[0].suggested) < 0.1
      && !!global.document.querySelector('.modal input[name="is_billing_only"]') && !!global.document.querySelector('.modal input[name="is_verified"]'),
      `${before} → ${cf?.value} · ${(hint?.textContent || '').trim().slice(0, 160)}`);
    global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());

    // Doppelt eingetragen: „Eine löschen“, Rückgängig legt sie neu an
    const orig = (await send('GET', `/utility/gas/readings?meter_id=${encodeURIComponent(mid)}`)).data.find(r => r.date === '2024-03-01');
    await send('POST', '/utility/gas/readings', { meter_id: mid, date: orig.date, counter: orig.counter });
    const dv3 = await renderView(`${ROOT}/views/todo.js`);
    const drow = await until(() => dv3.view.querySelector(`[data-role="reading-check-todo"][data-kind="duplicate"][data-meter="${mid}"]`)?.closest('li'), 120);
    t('ablesung: Zu tun — „doppelt eingetragen“ mit „Eine löschen“', /Ablesung vom 01\.03\.2024 doppelt eingetragen/.test(drow?.textContent || '')
      && /Eine löschen/.test(drow?.querySelector('[data-rc-delete]')?.textContent || ''), (drow?.textContent || '').replace(/\s+/g, ' ').slice(0, 200));
    drow?.querySelector('[data-rc-delete]')?.click();
    const one = await until(async () => ((await send('GET', `/utility/gas/readings?meter_id=${encodeURIComponent(mid)}`)).data || []).filter(r => r.date === '2024-03-01').length === 1);
    t('ablesung: „Eine löschen“ — eine bleibt', !!one);

    // Stufe Einsteiger: dieselben Knöpfe (wie beim Heizgrenze-Vorschlag)
    const dash = await import(`${ROOT}/views/dashboard.js`);
    const box = global.document.createElement('div');
    box.dataset.variant = 'beginner';
    global.document.body.appendChild(box);
    dash.renderTodoBox(box, dash.buildTodo([ev], []));
    t('ablesung: Einsteiger — Eintrag mit „Stand ist richtig“, „Nur für die Abrechnung“, „Korrigieren“',
      !!box.querySelector('[data-rc-verify]') && !!box.querySelector('[data-rc-billing]') && !!box.querySelector('[data-rc-correct]'));
    box.remove();

    // Hinweis auf die Zäsur: zwei Jahre doppelt, dann heute
    const lid = await formula('Niveau Test', (iso) => iso < '2025-07-01' ? 2 : 1);
    const lev = (await agenda()).find(e => e.kind === 'level_shift' && e.ref?.meter_id === lid);
    t('ablesung: Agenda — Hinweis auf die Analyse-Zäsur am 01.07.2025, abhakbar, kein „Ablesung prüfen“', !!lev && lev.due_now && lev.can_mark_done
      && lev.ref?.date === '2025-07-01' && lev.ref?.direction === 'higher' && /seit 01\.07\.2025 dauerhaft weniger Verbrauch/.test(lev.title)
      && !(await agenda()).some(e => e.kind === 'reading_check' && e.ref?.meter_id === lid), JSON.stringify(lev)?.slice(0, 300));
    const dv4 = await renderView(`${ROOT}/views/todo.js`);
    const lrow = await until(() => dv4.view.querySelector(`[data-role="reading-check-todo"][data-kind="level"][data-meter="${lid}"]`)?.closest('li'), 120);
    const lt = (lrow?.textContent || '').replace(/\s+/g, ' ');
    t('ablesung: Zu tun — Zäsur-Hinweis mit Faktor, Erklärung, „Zäsur hier setzen“ und „Nicht jetzt“ (ohne Haken)',
      /Seit 01\.07\.2025 dauerhaft weniger Verbrauch/.test(lt) && /Monate lang gleichbleibend rund 2,0-mal so hoch wie heute/.test(lt)
      && /nicht nach einem Ablesefehler/.test(lt) && /Zäsur hier setzen/.test(lrow.querySelector('[data-rc-baseline]')?.textContent || '')
      && /Nicht jetzt/.test(lrow.querySelector('[data-rc-later]')?.textContent || '') && !lrow.querySelector('[data-todo-done]'), lt.slice(0, 400));
    // Skeptiker N1: Begründung je Grundlage, beim Strom ohne Heizung
    const rcLib = await import(`${ROOT}/lib/reading-check.js`);
    const lsGas = rcLib.levelShiftLines({ date: '2025-07-01', months: 24, factor: 2, direction: 'higher', basis: 'heat_model' }).join(' ');
    const lsPower = rcLib.levelShiftLines({ date: '2025-07-01', months: 14, factor: 0.08, direction: 'lower', basis: 'mean_rate' }).join(' ');
    t('ablesung: Zäsur-Hinweis — Gas nennt eine neue Heizung, Strom Einzug oder Gerät, keine Heizung',
      /neue Heizung/.test(lsGas) && /Einzug/.test(lsPower) && !/Heiz/.test(lsPower), lsPower.slice(0, 200));
    // erst ein Dialog: Tag vorbelegt mit dem Ende der auffälligen Zeit, Bezeichnung, Bestätigung
    lrow?.querySelector('[data-rc-baseline]')?.click();
    const lsDate = await until(() => global.document.querySelector('.modal #ls-date'));
    t('ablesung: „Zäsur hier setzen“ — Dialog mit vorbelegtem Tag 01.07.2025 und Bezeichnung, noch nichts gespeichert', lsDate?.value === '2025-07-01'
      && global.document.querySelector('.modal #ls-label')?.value === 'Verbrauch geändert'
      && !((await send('GET', '/utility/gas/meters')).data || []).find(m => m.id === lid)?.baseline_events?.length, `${lsDate?.value}`);
    global.document.querySelectorAll('.toast').forEach(el => el.remove());
    global.document.querySelector('.modal [data-act="ok"]')?.click();
    const mb = await until(async () => ((await send('GET', '/utility/gas/meters')).data || []).find(m => m.id === lid && (m.baseline_events || []).some(e => e.date === '2025-07-01')));
    t('ablesung: „Zäsur setzen“ — Zäsur am Zähler, Hinweis weg', !!mb && !(await agenda()).some(e => e.kind === 'level_shift' && e.ref?.meter_id === lid),
      JSON.stringify(mb?.baseline_events));
    await until(() => /Rückgängig/.test(toastAction()?.textContent || ''));
    toastAction()?.click();
    const mu = await until(async () => ((await send('GET', '/utility/gas/meters')).data || []).find(m => m.id === lid && !(m.baseline_events || []).length));
    t('ablesung: Rückgängig — Zäsur wieder entfernt', !!mu);
    const dv5 = await renderView(`${ROOT}/views/todo.js`);
    const lrow2 = await until(() => dv5.view.querySelector(`[data-role="reading-check-todo"][data-kind="level"][data-meter="${lid}"]`)?.closest('li'), 120);
    lrow2?.querySelector('[data-rc-later]')?.click();
    const dismissed = await until(async () => (await agenda()).find(e => e.kind === 'level_shift' && e.ref?.meter_id === lid && !e.due_now && e.done));
    t('ablesung: „Nicht jetzt“ — abgehakt, nicht mehr fällig', !!dismissed);

    // Zweite Stufe: drei Stände nach und nach falscher (Dezember bei 0,3×, Januar und Februar
    // bei 0,7×, März weit darüber), kein gemeinsamer Versatz: eigener Text, kein Vorschlag
    const low = (m) => -0.7 * m['2024-12'];
    const xid = await formula('Versatz Test', () => 1, { '2025-01-01': low, '2025-02-01': (m) => low(m) - 0.3 * m['2025-01'],
      '2025-03-01': (m) => low(m) - 0.3 * m['2025-01'] - 0.3 * m['2025-02'] });
    const xrc = (await send('GET', `/utility/gas/meters/${xid}/reading-checks`)).data;
    const xc = xrc?.checks?.[0];
    t('ablesung: zweite Stufe — ein Befund „mismatch“ über drei Stände, ohne Versatz und Vorschlag', xrc?.checks?.length === 1
      && xc.kind === 'mismatch' && xc.count === 3 && xc.date === '2025-01-01' && xc.offset === null && (xc.suggested || []).length === 0
      && xc.before.ratio <= 0.5 && xc.after.ratio >= 2, JSON.stringify(xrc?.checks)?.slice(0, 400));
    const xev = (await agenda()).find(e => e.kind === 'reading_check' && e.ref?.meter_id === xid);
    t('ablesung: zweite Stufe — Titel „Verbrauch vor dem … und nach dem … passt nicht zusammen“',
      /Verbrauch vor dem 01\.01\.2025 und nach dem 01\.03\.2025 passt nicht zusammen \(Versatz Test\)/.test(xev?.title || ''), xev?.title);
    const dv6 = await renderView(`${ROOT}/views/todo.js`);
    const xrow = await until(() => dv6.view.querySelector(`[data-role="reading-check-todo"][data-kind="check"][data-meter="${xid}"]`)?.closest('li'), 120);
    const xt = (xrow?.textContent || '').replace(/\s+/g, ' ');
    t('ablesung: zweite Stufe — Zu tun mit davor/danach, „kein gemeinsamer Versatz“, Knöpfen, ohne Vermutung',
      /Verbrauch vor dem 01\.01\.2025 und nach dem 01\.03\.2025 passt nicht zusammen/.test(xt) && /Davor \(01\.12\.2024 bis 01\.01\.2025\)/.test(xt)
      && /Ein gemeinsamer Versatz der 3 Stände erklärt beides nicht/.test(xt) && !/vermutlich/.test(xt)
      && !!xrow?.querySelector('[data-rc-verify]') && !!xrow?.querySelector('[data-rc-billing]') && !!xrow?.querySelector('[data-rc-correct]'), xt.slice(0, 400));
    await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams(`meter=${xid}&edit_reading=${xc?.reading_ids?.[0]}`) });
    const xhint = await until(() => global.document.querySelector('.modal [data-role="reading-check-hint"]'), 120);
    t('ablesung: zweite Stufe — Bearbeiten-Dialog mit Befund, ohne „Einsetzen“', !!xhint && /passt nicht zusammen/.test(xhint.textContent)
      && !global.document.querySelector('.modal [data-act="use-suggested"]'), (xhint?.textContent || '').trim().slice(0, 200));
    global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
    await send('DELETE', `/utility/gas/meters/${xid}`);
    await send('DELETE', `/utility/gas/meters/${mid}`);
    await send('DELETE', `/utility/gas/meters/${lid}`);
  } catch (e) { t('ablesung: Zwischenablesung prüfen', false, e.stack || e.message); }

  // ── 29. v3.11.0 (F1035, Paket basis) — neue Felder überstehen das Bearbeiten in den Formularen ──
  // Herkunft eines Preises (announced_on, vat_pct) im Vertragsdialog; Art, netto/brutto und Satz eines
  // Rechnungspostens (Messentgelt) im Formular „Laut Rechnung“. Beide Formulare bauen die Listen aus
  // ihren Zeilen neu — ohne Weitergabe gingen die Felder beim Speichern still verloren (Lektion 18).
  try {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const send = async (method, path, body) => (await fetch(`${HOST}/api${path}`, { method, headers: { 'Content-Type': 'application/json' },
      body: body ? JSON.stringify(body) : undefined })).json();
    // JSDOM kennt den Namenszugriff `form.provider` nicht (der Browser schon): nachrüsten
    const named = (form) => { for (const el of form?.elements || []) {
      if (el.name && !(el.name in form)) Object.defineProperty(form, el.name, { get: () => form.elements.namedItem(el.name), configurable: true });
    } };
    global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());   // offene Dialoge früherer Proben
    const gm = (await send('GET', '/utility/gas/meters')).data[0];
    const c = (await send('POST', '/utility/gas/contracts', { meter_id: gm.id, provider: 'Probe Musterstadt', start: '2031-01-01', supply_kind: 'special',
      working_prices: [{ from: '2031-01-01', ct_per_kwh: 12 }, { from: '2031-07-01', ct_per_kwh: 13.5, announced_on: '2031-05-20', vat_pct: 7 }] })).data;
    const cv = await renderView(`${ROOT}/views/contracts.js`, ['gas']);
    for (let i = 0; i < 40 && !cv.view.querySelector(`[data-edit-contract="${c.id}"]`); i++) await sleep(25);
    cv.view.querySelector(`[data-edit-contract="${c.id}"]`)?.click();
    for (let i = 0; i < 40 && !global.document.querySelector('#modal-root #contract-form'); i++) await sleep(25);
    const cform = global.document.querySelector('#modal-root #contract-form');
    named(cform);
    // etwas anderes ändern: Das Speichern baut die Preislisten aus den Zeilen neu
    if (cform?.provider) cform.provider.value = 'Probe Musterstadt geändert';
    cform?.closest('.modal')?.querySelector('[data-act="save"]')?.click();
    for (let i = 0; i < 60 && cform?.isConnected; i++) await sleep(50);
    const back = (await send('GET', `/utility/gas/contracts/${c.id}`)).data;
    const wp = (back?.working_prices || []).find(e => e.from === '2031-07-01');
    t('basis: Vertragsdialog speichert die Herkunft eines Preises mit (Schreiben vom …, Steuersatz) und die Versorgungsart',
      back?.provider === 'Probe Musterstadt geändert' && wp?.announced_on === '2031-05-20' && Number(wp?.vat_pct) === 7 && back?.supply_kind === 'special'
        && !('announced_on' in ((back?.working_prices || [])[0] || {})), JSON.stringify(back?.working_prices));
    await send('DELETE', `/utility/gas/contracts/${c.id}`);

    const sm = (await send('GET', '/utility/strom/meters')).data[0];
    const bill = (await send('POST', '/utility/strom/bills', { meter_id: sm.id, period_from: '2030-01-01', period_to: '2030-12-31', invoice: { energy_kwh: 1000, amount_eur: 400 },
      items: [{ label: 'Messstellenbetrieb', amount_eur: 21.18, kind: 'metering', basis: 'net', vat_pct: 19 }, { label: 'Notiz', amount_eur: 1 }] })).data;
    const { view } = await renderView(`${ROOT}/views/bill-check.js`, [],
      { query: new URLSearchParams(`utility=strom&meter=${encodeURIComponent(sm.id)}&from=2030-01-01&until=2030-12-31`) });
    for (let i = 0; i < 60 && !view.querySelector(`[data-bill-edit="${bill.id}"]`); i++) await sleep(50);
    named(view.querySelector('#bi-form'));   // vor dem Bearbeiten: startEdit füllt `f.issued_on` …
    view.querySelector(`[data-bill-edit="${bill.id}"]`)?.click();
    await sleep(100);
    // die zweite Zeile umbenennen: belegt, dass gespeichert und die Liste aus den Zeilen neu gebaut wurde
    const second = view.querySelectorAll('.bill-item [data-i="label"]')[1];
    if (second) second.value = 'Notiz geändert';
    view.querySelector('#bi-save')?.click();
    let item = null;
    for (let i = 0; i < 60; i++) {
      await sleep(50);
      item = ((await send('GET', `/utility/strom/bills?meter_id=${encodeURIComponent(sm.id)}`)).data || []).find(x => x.id === bill.id)?.items;
      if (item?.[1]?.label === 'Notiz geändert') break;
    }
    t('basis: Formular „Laut Rechnung“ behält Art, netto/brutto und Satz des Messentgelts', item?.[1]?.label === 'Notiz geändert'
      && item?.[0]?.kind === 'metering' && item?.[0]?.basis === 'net' && Number(item?.[0]?.vat_pct) === 19
      && item?.[1]?.kind === 'other' && !('basis' in (item?.[1] || {})), JSON.stringify(item));
    await send('DELETE', `/utility/strom/bills/${bill.id}`);
  } catch (e) { t('basis: neue Felder in den Formularen', false, e.stack || e.message); }

  // ── 30. v3.11.0 (F1035, Paket vertrag) — Versorgungsart und „Schreiben vom“ im Vertragsdialog; Rechtshinweis
  // an der Saldo-Karte nach Art (B1: Fernwärme ohne Sonderkündigungsrecht nach § 41 Abs. 5 EnWG) ──
  try {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const send = async (method, path, body) => (await fetch(`${HOST}/api${path}`, { method, headers: { 'Content-Type': 'application/json' },
      body: body ? JSON.stringify(body) : undefined })).json();
    const named = (form) => { for (const el of form?.elements || []) {
      if (el.name && !(el.name in form)) Object.defineProperty(form, el.name, { get: () => form.elements.namedItem(el.name), configurable: true });
    } };
    const openEdit = async (u, id) => {
      global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
      const cv = await renderView(`${ROOT}/views/contracts.js`, [u]);
      for (let i = 0; i < 40 && !cv.view.querySelector(`[data-edit-contract="${id}"]`); i++) await sleep(25);
      cv.view.querySelector(`[data-edit-contract="${id}"]`)?.click();
      for (let i = 0; i < 40 && !global.document.querySelector('#modal-root #contract-form'); i++) await sleep(25);
      const form = global.document.querySelector('#modal-root #contract-form');
      named(form);
      return form;
    };
    const gm = (await send('GET', '/utility/gas/meters')).data[0];
    const c = (await send('POST', '/utility/gas/contracts', { meter_id: gm.id, provider: 'Probe Musterstadt', start: '2032-01-01', supply_kind: 'basic',
      working_prices: [{ from: '2032-01-01', ct_per_kwh: 12 }, { from: '2032-07-01', ct_per_kwh: 13.5, announced_on: '2032-05-10' }] })).data;
    const form = await openEdit('gas', c.id);
    const sel = form?.querySelector('select[name="supply_kind"]');
    const rows = [...(form?.querySelectorAll('[data-group="working_prices"] .entry-row') || [])];
    const later = rows.find(r => r.querySelector('[data-role="date"]')?.value === '2032-07-01');
    t('vertrag: Dialog zeigt Versorgungsart und „Schreiben vom“ mit den gespeicherten Werten',
      sel?.value === 'basic' && later?.querySelector('[data-role="announced-on"]')?.value === '2032-05-10'
        && !!form?.querySelector('[data-role="price-origin-hint"]'), `${sel?.value} · ${later?.querySelector('[data-role="announced-on"]')?.value}`);
    // v3.14.0 — Grundversorgung: Hinweis unter der Kündigungsfrist, nur Text; mit „Sondervertrag“ verschwindet er
    const basicHint = form?.querySelector('[data-role="notice"] [data-role="notice-basic"]');
    const hintShown = !!basicHint && !basicHint.hidden && basicHint.textContent.includes('zwei Wochen');
    if (sel) { sel.value = 'special'; sel.dispatchEvent(new global.window.Event('change')); }
    t('vertrag: Dialog nennt bei Grundversorgung die zwei Wochen unter der Frist, bei Sondervertrag nicht', hintShown && basicHint.hidden === true,
      basicHint?.outerHTML || 'kein Hinweis');
    if (sel) sel.value = 'special';
    later?.querySelector('[data-role="announced-on"]') && (later.querySelector('[data-role="announced-on"]').value = '2032-05-20');
    later?.querySelector('[data-role="vat-pct"]') && (later.querySelector('[data-role="vat-pct"]').value = '19');
    form?.closest('.modal')?.querySelector('[data-act="save"]')?.click();
    for (let i = 0; i < 60 && form?.isConnected; i++) await sleep(50);
    const back = (await send('GET', `/utility/gas/contracts/${c.id}`)).data;
    const wp = (back?.working_prices || []).find(e => e.from === '2032-07-01');
    t('vertrag: Versorgungsart, Schreiben vom und Steuersatz werden gespeichert',
      back?.supply_kind === 'special' && wp?.announced_on === '2032-05-20' && Number(wp?.vat_pct) === 19, JSON.stringify(back?.working_prices));
    t('vertrag: der Hinweis zur Grundversorgung speichert nichts (keine Frist, keine Art)', back?.notice_period_months == null
      && back?.notice_period_days == null && back?.notice_mode == null, JSON.stringify([back?.notice_period_months, back?.notice_period_days, back?.notice_mode]));
    await send('DELETE', `/utility/gas/contracts/${c.id}`);

    // Fernwärme: keine Versorgungsart im Dialog; Preiserhöhung an der Saldo-Karte ohne § 41 Abs. 5 EnWG
    const fm = (await send('GET', '/utility/fernwaerme/meters')).data[0];
    const st = (await send('GET', `/utility/fernwaerme/meters/${encodeURIComponent(fm.id)}/contract-status`)).data;
    const cur = (st?.contracts || []).find(x => x.is_current);
    const fc = (await send('GET', `/utility/fernwaerme/contracts/${cur?.contract_id}`)).data;
    const fform = await openEdit('fernwaerme', fc?.id);
    t('vertrag: Fernwärme-Dialog fragt keine Versorgungsart', !!fform && !fform.querySelector('select[name="supply_kind"]'));
    global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
    const day = new Date(Date.now() + 40 * 86400000).toISOString().slice(0, 10);
    const top = Math.max(...(fc?.working_prices || []).map(e => Number(e.ct_per_kwh) || 0));
    try {
      await send('PATCH', `/utility/fernwaerme/contracts/${fc.id}`, { working_prices: [...fc.working_prices, { from: day, ct_per_kwh: top + 3 }] });
      (await import(`${ROOT}/state.js`)).invalidateSettings?.();
      const uv = await renderView(`${ROOT}/views/utility.js`, ['fernwaerme'], { query: new URLSearchParams(`meter=${fm.id}`) });
      await sleep(700);
      const notes = [...uv.view.querySelectorAll('.balance-note')].map(n => n.textContent).join(' | ');
      t('vertrag (B1): Fernwärme-Preiserhöhung nennt die Preisänderungsklausel, kein Sonderkündigungsrecht nach § 41 EnWG',
        /AVBFernwärmeV/.test(notes) && !/§ 41 Abs\. 5/.test(notes), notes.slice(0, 300));
    } finally {
      await send('PATCH', `/utility/fernwaerme/contracts/${fc.id}`, { working_prices: fc.working_prices });
    }
  } catch (e) { t('vertrag: Dialog und Saldo-Karte', false, e.stack || e.message); }

  // ── 31. v3.11.0 (D, GitHub #54, Paket ordnung) — Verträge widersprechen sich: Hinweis an der Karte, „Ende setzen“ ──
  // Ein späterer Vertrag liegt ganz in einem früheren (Jahre in der Zukunft, damit die Beispieldaten von heute
  // unberührt bleiben). Die Karte nennt den Widerspruch und, was jeder Vertrag abrechnet; „Ende von … setzen“
  // übernimmt den Vortag des späteren Beginns, danach ist der Hinweis weg.
  try {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const send = async (method, path, body) => (await fetch(`${HOST}/api${path}`, { method, headers: { 'Content-Type': 'application/json' },
      body: body ? JSON.stringify(body) : undefined })).json();
    global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
    const gm = (await send('GET', '/utility/gas/meters')).data[0];
    const a = (await send('POST', '/utility/gas/contracts', { meter_id: gm.id, provider: 'Probe Alt', start: '2031-01-01', end: '2036-12-31',
      working_prices: [{ from: '2031-01-01', ct_per_kwh: 10 }] })).data;
    const saved = await send('POST', '/utility/gas/contracts', { meter_id: gm.id, provider: 'Probe Neu', start: '2032-01-01', end: '2032-12-31',
      working_prices: [{ from: '2032-01-01', ct_per_kwh: 11 }] });
    const b = saved.data;
    t('ordnung: Speichern meldet den Widerspruch (nicht blockierend)', (b?.warnings || []).includes('contract_conflict') && b?.conflicts?.[0]?.kind === 'nested',
      JSON.stringify(b?.warnings));
    const cv = await renderView(`${ROOT}/views/contracts.js`, ['gas']);
    const card = () => cv.view.querySelector(`[data-contract-id="${a.id}"]`);
    for (let i = 0; i < 40 && !card()?.querySelector('[data-role="contract-conflict"]'); i++) await sleep(25);
    const hint = card()?.querySelector('[data-role="contract-conflict"]');
    t('ordnung: Karte zeigt den Widerspruch mit „Ende setzen“ und „Beides stimmt“', !!hint && hint.textContent.includes('Probe Neu')
      && !!hint.querySelector('[data-conflict-fix]') && !!hint.querySelector('[data-conflict-dismiss]'), hint?.textContent);
    t('ordnung: Karte nennt, was der Vertrag abrechnet', (card()?.querySelector('[data-role="contract-coverage"]')?.textContent || '').includes('Abgelöst'),
      card()?.querySelector('[data-role="contract-coverage"]')?.textContent);
    hint?.querySelector('[data-conflict-fix]')?.click();
    let end = null;
    for (let i = 0; i < 60 && end !== '2031-12-31'; i++) { await sleep(50); end = (await send('GET', `/utility/gas/contracts/${a.id}`)).data?.end; }
    // v3.12.0 — bis zu 6 s: Unter der festen Uhr der CI (libfaketime) zeichnet die Karte langsamer neu
    // v3.14.0 — bis zu 15 s: Zeitreise der CI am 15.01.2027 (08.12.2026) brauchte länger, das Ende stand schon richtig
    for (let i = 0; i < 300 && card()?.querySelector('[data-role="contract-conflict"]'); i++) await sleep(50);
    t('ordnung: „Ende setzen“ übernimmt den Vortag des späteren Beginns, der Hinweis ist weg', end === '2031-12-31' && !!card()
      && !card().querySelector('[data-role="contract-conflict"]'), String(end));
    await send('DELETE', `/utility/gas/contracts/${b.id}`);
    await send('DELETE', `/utility/gas/contracts/${a.id}`);
  } catch (e) { t('ordnung: Verträge widersprechen sich', false, e.stack || e.message); }

  // ── 32. v3.11.0 (F1035, Paket rechnung) — Rechte an der Rechnung: Hinweis in „Rechnung prüfen“ mit Norm und Brief,
  // Felder in „Laut Rechnung“ (Zugang, geschätzter Endstand, Art/netto/Satz eines Postens), Messstellenbetrieb am
  // Zähler, „gemeldet“ in der Erfassung ──
  try {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const click = (el) => el?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
    const send = async (method, path, body) => (await fetch(`${HOST}/api${path}`, { method, headers: { 'Content-Type': 'application/json' },
      body: body ? JSON.stringify(body) : undefined })).json();
    const named = (form) => { for (const el of form?.elements || []) {
      if (el.name && !(el.name in form)) Object.defineProperty(form, el.name, { get: () => form.elements.namedItem(el.name), configurable: true });
    } };
    global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
    const sm = (await send('GET', '/utility/strom/meters')).data[0];
    // Zeitraum 2030, Frist 31.12.2030 + 42 Tage = 11.02.2031; Rechnung vom 01.03.2031: 18 Tage danach
    const bill = (await send('POST', '/utility/strom/bills', { meter_id: sm.id, period_from: '2030-01-01', period_to: '2030-12-31', issued_on: '2031-03-01',
      invoice_number: 'R-2031-0001', invoice: { energy_kwh: 1000, amount_eur: 400 }, items: [{ label: 'Messung', amount_eur: 21.18 }] })).data;
    const { view } = await renderView(`${ROOT}/views/bill-check.js`, [],
      { query: new URLSearchParams(`utility=strom&meter=${encodeURIComponent(sm.id)}&from=2030-01-01&until=2030-12-31`) });
    for (let i = 0; i < 60 && !view.querySelector(`[data-bill-edit="${bill.id}"]`); i++) await sleep(50);
    t('rechnung: die Liste nennt den Hinweis zur Rechnung', /1/.test(view.querySelector('[data-role="bill-rights-count"]')?.textContent || ''),
      view.querySelector('[data-role="bill-list"]')?.textContent);
    click(view.querySelector(`[data-bill-check="${bill.id}"]`));
    for (let i = 0; i < 60 && !view.querySelector('[data-role="bill-rights"]'); i++) await sleep(50);
    const box = view.querySelector('[data-role="bill-right"][data-check="bill_late"]');
    t('rechnung: „Vergleichen“ zeigt „Rechnung kam spät“ mit Norm als Link, Hinweis und „Brief entwerfen“',
      /18 Tage nach der Frist/.test(box?.textContent || '') && /keine Rechtsberatung/.test(box?.textContent || '')
        && box?.querySelector('[data-role="rights-norm"]')?.getAttribute('href')?.startsWith('https://')
        && box?.querySelector('[data-role="letter-button"]')?.dataset.letter === 'complaint', box?.textContent);

    named(view.querySelector('#bi-form'));
    click(view.querySelector(`[data-bill-edit="${bill.id}"]`));
    await sleep(100);
    const f = view.querySelector('#bi-form');
    // v3.11.0 (integration) — Rechnungsnummer: beim Bearbeiten vorbelegt, gespeichert ohne Leerzeichen am Rand
    const numberShown = f?.invoice_number?.value;
    if (f?.invoice_number) f.invoice_number.value = ' R-2031-0815 ';
    if (f?.received_on) f.received_on.value = '2031-03-05';
    if (f?.est_end) f.est_end.checked = true;
    const row = view.querySelector('.bill-item');
    if (row) {
      row.querySelector('[data-i="kind"]').value = 'metering';
      row.querySelector('[data-i="basis"]').value = 'net';
      row.querySelector('[data-i="vat_pct"]').value = '19';
    }
    click(view.querySelector('#bi-save'));
    let b = null;
    for (let i = 0; i < 60; i++) {
      await sleep(50);
      b = ((await send('GET', `/utility/strom/bills?meter_id=${encodeURIComponent(sm.id)}`)).data || []).find(x => x.id === bill.id);
      if (b?.received_on) break;
    }
    t('rechnung: „Laut Rechnung“ speichert Zugang, geschätzten Endstand und Art, netto und Satz des Postens',
      b?.received_on === '2031-03-05' && b?.reading_estimated?.end === true && b?.reading_estimated?.start === false
        && b?.items?.[0]?.kind === 'metering' && b?.items?.[0]?.basis === 'net' && Number(b?.items?.[0]?.vat_pct) === 19, JSON.stringify(b));
    t('integration: „Laut Rechnung“ zeigt und speichert die Rechnungsnummer',
      numberShown === 'R-2031-0001' && b?.invoice_number === 'R-2031-0815', `${numberShown} → ${b?.invoice_number}`);
    await send('DELETE', `/utility/strom/bills/${bill.id}`);

    const mv = await renderView(`${ROOT}/views/meters.js`, ['strom']);
    click([...mv.view.querySelectorAll('[data-edit-meter]')].find(x => x.dataset.editMeter === sm.id) || mv.view.querySelector('[data-edit-meter]'));
    for (let i = 0; i < 40 && !global.document.querySelector('#mf-metering-device'); i++) await sleep(25);
    const dev = global.document.querySelector('#mf-metering-device');
    const msb = global.document.querySelector('#mf-msb');
    t('rechnung: Zählerdialog Strom hat Messeinrichtung und Messstellenbetreiber, „weiß nicht“ vorgewählt',
      dev?.value === '' && msb?.value === '' && [...(dev?.options || [])].map(o => o.value).join(',') === ',conventional,mme,imsys');
    if (dev) dev.value = 'mme';
    if (msb) msb.value = '1';
    // JSDOM kennt `form.<name>` nicht (Browser: benannte Felder, auch `name`); nachgebildet wie im Block „kaskade“
    const mform = global.document.querySelector('#modal-root #meter-form');
    for (const el of mform?.querySelectorAll('[name]') || []) Object.defineProperty(mform, el.getAttribute('name'), { value: el, configurable: true });
    click(global.document.querySelector('#modal-root [data-act="save"]'));
    let m = null;
    for (let i = 0; i < 60; i++) {
      await sleep(50);
      m = ((await send('GET', '/utility/strom/meters')).data || []).find(x => x.id === sm.id);
      if (m?.metering_device) break;
    }
    t('rechnung: Zählerdialog speichert Messeinrichtung und Messstellenbetreiber', m?.metering_device === 'mme' && m?.msb_basic === true, JSON.stringify(m));
    await send('PATCH', `/utility/strom/meters/${sm.id}`, { metering_device: null, msb_basic: null });

    const { view: rv } = await renderView(`${ROOT}/views/readings-entry.js`);
    t('rechnung: Erfassung hat „an den Versorger gemeldet“ je Zählerstand-Karte',
      rv.querySelectorAll('.reading-card:not([data-capture="period"]) [data-role="reported"]').length > 0
        && rv.querySelectorAll('.reading-card:not([data-capture="period"]) [data-role="reported"]').length
          === rv.querySelectorAll('.reading-card:not([data-capture="period"]) [data-role="estimated"]').length);
    // gespeichert: „gemeldet am“ ist der Tag der Erfassung (hier derselbe wie der Stand)
    const outbox = await import(`${ROOT}/lib/outbox.js`);
    outbox.useStore(outbox.memoryStore());
    const { api } = await import(`${ROOT}/api.js`);
    const { formatForInput } = await import(`${ROOT}/lib/format.js`);
    const rows = (await api.readingsOverview()).rows;
    const rowOf = (c) => rows.find(x => x.utility === c.dataset.utility && x.meter_id === c.dataset.meterId);
    const day = new Date().toISOString().slice(0, 10);
    const card = [...rv.querySelectorAll('.reading-card:not([data-capture="period"])')]
      .find(c => { const l = rowOf(c)?.last_reading; return rowOf(c) && (!l || l.date < day); });
    const rr = card && rowOf(card);
    const beforeIds = new Set(((rr && await api.readings(rr.utility, rr.meter_id)) || []).map(x => x.id));
    if (card) {
      card.querySelector('[data-role="counter"]').value = formatForInput(rr.last_reading?.counter ?? 0);
      card.querySelector('[data-role="reported"]').checked = true;
      click(rv.querySelector('[data-action="save-all"]'));
    }
    let made = null;
    for (let i = 0; i < 60 && rr && !made; i++) {
      await sleep(50);
      made = ((await api.readings(rr.utility, rr.meter_id)) || []).find(x => !beforeIds.has(x.id)) || null;
    }
    t('rechnung: Erfassung speichert „an den Versorger gemeldet“ mit dem Tag', !!made?.reported_on && made.reported_on === made.date, JSON.stringify(made));
    if (made) await api.deleteReading(rr.utility, made.id);
  } catch (e) { t('rechnung: Felder und Hinweise an der Rechnung', false, e.stack || e.message); }

  // ── v3.12.0 — Rückfragen beim Nachtrag, Antworten der Übersicht, ein Ausfall als Ausfall ──
  {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const click = (el) => el?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
    const txt = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
    const dayAfter = (d) => new Date(Date.parse(d) + 86400000).toISOString().slice(0, 10);
    // Seite „Zählerstände“: ein Nachtrag zwischen zwei Ständen wird gegen beide geprüft, wie im Dialog „+ Ablesung“
    try {
      const { api } = await import(`${ROOT}/api.js`);
      const { formatForInput } = await import(`${ROOT}/lib/format.js`);
      const { view } = await renderView(`${ROOT}/views/readings-entry.js`);
      const rows = (await api.readingsOverview()).rows;
      let pick = null;
      for (const c of view.querySelectorAll('.reading-card:not([data-capture="period"])')) {
        const r = rows.find(x => x.utility === c.dataset.utility && x.meter_id === c.dataset.meterId);
        if (!r?.last_reading) continue;
        const list = ((await api.readings(r.utility, r.meter_id)) || []).filter(x => !x.is_future && !x.is_suspect).sort((a, b) => a.date.localeCompare(b.date));
        for (let i = list.length - 1; i > 0 && !pick; i--) {
          const a = list[i - 1], b = list[i];
          if ((a.device_id ?? null) === (b.device_id ?? null) && (Date.parse(b.date) - Date.parse(a.date)) / 86400000 >= 3 && Number(b.counter) > Number(a.counter) + 2) pick = { c, a, b };
        }
        if (pick) break;
      }
      if (!pick) throw new Error('kein Zähler mit zwei Ständen');
      const { c, a, b } = pick;
      const mid = dayAfter(a.date);
      c.querySelector('[data-action="toggle-date"]')?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
      const dateEl = c.querySelector('[data-role="date"]'), counterEl = c.querySelector('[data-role="counter"]'), hint = c.querySelector('[data-role="hint"]');
      dateEl.value = mid;
      dateEl.dispatchEvent(new global.window.Event('change', { bubbles: true }));
      // über dem nächsten Stand
      counterEl.value = formatForInput(Number(b.counter) + 50);
      counterEl.dispatchEvent(new global.window.Event('input', { bubbles: true }));
      for (let i = 0; i < 40 && hint.hidden; i++) await sleep(25);
      t('Zählerstände: Nachtrag über dem nächsten Stand fragt nach (wie „+ Ablesung“)', !hint.hidden && /größer als der nächste/.test(hint.textContent), `${mid}: ${txt(hint)}`);
      // unter dem vorigen Stand
      counterEl.value = formatForInput(Number(a.counter) - 1);
      counterEl.dispatchEvent(new global.window.Event('input', { bubbles: true }));
      for (let i = 0; i < 40 && !/kleiner als der letzte/.test(hint.textContent); i++) await sleep(25);
      t('Zählerstände: Nachtrag unter dem vorigen Stand fragt nach', !hint.hidden && /kleiner als der letzte/.test(hint.textContent), txt(hint));
      // beim Speichern dieselbe Rückfrage; Abbrechen speichert nichts
      const before = ((await api.readings(c.dataset.utility, c.dataset.meterId)) || []).length;
      counterEl.value = formatForInput(Number(b.counter) + 50);
      counterEl.dispatchEvent(new global.window.Event('input', { bubbles: true }));
      click(view.querySelector('[data-action="save-all"]'));
      const modal = global.document.querySelector('#modal-root');
      for (let i = 0; i < 60 && !modal.querySelector('[data-act="cancel"]'); i++) await sleep(25);
      t('Zählerstände: Speichern des Nachtrags fragt erst nach', /größer als der nächste/.test(txt(modal)), txt(modal).slice(0, 160));
      click(modal.querySelector('[data-act="cancel"]'));
      await sleep(150);
      t('Zählerstände: abgebrochen, nichts gespeichert', ((await api.readings(c.dataset.utility, c.dataset.meterId)) || []).length === before);
    } catch (e) { t('Zählerstände: Nachtrag mit Rückfrage', false, e.stack || e.message); }

    // Rückfrage im Dialog „+ Ablesung“: der Titel nennt das Datum, kein Platzhalter im sichtbaren Text
    try {
      const pl = await import(`${ROOT}/lib/plausibility.js`);
      const { fmt } = await import(`${ROOT}/lib/format.js`);
      const p = pl.confirmIssues([{ type: 'future' }, { type: 'higher_than_next', next: 120 }], { unit: 'm³', date: '2026-03-05', utility: 'gas' });
      const modal = global.document.querySelector('#modal-root');
      for (let i = 0; i < 40 && !modal.querySelector('.modal__title'); i++) await sleep(25);
      const title = txt(modal.querySelector('.modal__title'));
      t('Rückfrage: Titel mit Datum statt {date}', title.includes(fmt.date('2026-03-05')) && !/[{}]/.test(title), title);
      t('Rückfrage: kein {…} im sichtbaren Text des Dialogs', !/\{[A-Za-z_]+\}/.test(txt(modal)), txt(modal).slice(0, 200));
      click(modal.querySelector('[data-act="cancel"]'));
      await p;
    } catch (e) { t('Rückfrage: Titel', false, e.stack || e.message); }

    // Übersicht: „Noch n weitere“ zählt wie „Zu tun“ (Filter „Alle“, Seitenleiste)
    try {
      const tv = (await renderView(`${ROOT}/views/todo.js`, [], { query: new URLSearchParams('') })).view;
      const total = Number(txt(tv.querySelector('[data-art="alle"] [data-role="todo-count"]')).replace(/\D/g, ''));
      const { view: dv } = await renderView(`${ROOT}/views/dashboard.js`);
      for (let i = 0; i < 60 && !dv.querySelector('[data-role="todo"]'); i++) await sleep(25);
      const box = dv.querySelector('[data-role="todo"]');
      const shown = box.querySelectorAll('.dash-todo__list > li').length;
      const moreText = txt(box.querySelector('[data-role="todo-more"]'));
      const more = /\d/.test(moreText) ? Number(moreText.replace(/\D/g, '')) : moreText ? 1 : 0;
      t('Übersicht: Auszug und „Noch n weitere“ ergeben die Zahl unter „Zu tun“', total > 0 && shown + more === total, `Zu tun ${total}, Übersicht ${shown} + ${more} („${moreText}“)`);
      // nur Post und Empfehlungen offen, keine Frist: kein „Gerade nichts“, sondern der Hinweis auf Zu tun
      const dash = await import(`${ROOT}/views/dashboard.js?m7=${Date.now()}`);
      const ex = global.document.createElement('div');
      ex.dataset.variant = 'excerpt';
      global.document.body.appendChild(ex);
      const none = dash.buildTodo([], []);
      none.total = 3;
      dash.renderTodoBox(ex, none);
      t('Übersicht: ohne Frist, aber mit Post und Empfehlungen „3 Einträge warten“ statt „Gerade nichts“', /3 Einträge warten unter „Zu tun“/.test(txt(ex)) && !/Gerade nichts/.test(txt(ex)), txt(ex));
      ex.remove();
    } catch (e) { t('Übersicht: Noch n weitere', false, e.stack || e.message); }

    // Trend: eine Schwelle für Kachel und Antwort
    try {
      const { trendHtml } = await import(`${ROOT}/components/trend.js`);
      const dash = await import(`${ROOT}/views/dashboard.js?m7t=${Date.now()}`);
      const u = { key: 'strom', label: 'Strom', accounting_kind: 'consumption' };
      const cases = [0.3, -0.4, 0.6, 1, 1.9, -1.2, -2.5].map(pct => {
        const tile = trendHtml({ months: ['2026-01', '2026-02'], pct }).includes('data-role="trend-same"');
        const answer = dash.trendAnswer({ pct }, u);
        return { pct, tile, same: answer.same, word: answer.word };
      });
      t('Trend: Kachel und Antwort nennen dieselbe Richtung („etwa gleich“ nur unter derselben Schwelle)', cases.every(x => x.tile === x.same), JSON.stringify(cases.filter(x => x.tile !== x.same)));
      t('Trend: 1 % mehr heißt in der Antwort „1 % mehr als im Vorjahr“', /1\s%\smehr als im Vorjahr/.test(dash.trendAnswer({ pct: 1 }, u).word), dash.trendAnswer({ pct: 1 }, u).word);
    } catch (e) { t('Trend: eine Schwelle', false, e.stack || e.message); }

    // Einsteiger „Bekomme ich Geld zurück?“: unter 1 € auf den Cent ohne „rund“, bei genau 0 „ausgeglichen“ wie die Karte
    try {
      const { beginnerMoneyLines } = await import(`${ROOT}/views/dashboard.js?m7m=${Date.now()}`);
      const byKey = new Map([['strom', { key: 'strom', label: 'Strom', icon: '⚡' }]]);
      const line = (bal) => {
        const ul = global.document.createElement('ul');
        ul.innerHTML = beginnerMoneyLines([{ utility: 'strom', name: 'Haushalt', contract: { projected_end_balance: bal, period_last_day: '2026-12-31' } }], byKey).join('');
        return txt(ul);
      };
      const due = line(0.38), credit = line(-0.38), even = line(0);
      t('Einsteiger: 0,38 € fehlen ohne „rund“ (E79)', /0,38\s€/.test(due) && /fehlen/.test(due) && !/rund/.test(due), due);
      t('Einsteiger: 0,38 € zu viel ohne „rund“ (E79)', /0,38\s€/.test(credit) && /zu viel/.test(credit) && !/rund/.test(credit), credit);
      t('Einsteiger: genau 0 heißt „ausgeglichen“ wie Karte und Zeilen, ohne „etwa“', /Strom: ausgeglichen/.test(even) && !/etwa/.test(even), even);
    } catch (e) { t('Einsteiger: Saldo unter 1 €', false, e.stack || e.message); }

    // Prognose › Monate im Detail: der Saldo wie die Karte (Wort und Betrag auf den Cent, Farbe und Box nach dem Vorzeichen)
    {
      const realFetch = global.fetch;
      const stubBalance = (bal, band = null) => {
        global.fetch = async (input, init) => {
          const res = await realFetch(input, init);
          if (!/\/api\/utility\/gas\/meters\/[^/?]+\/contract-status/.test(String(input))) return res;
          const body = await res.json();
          for (const c of body?.data?.contracts || []) if (c.is_current) Object.assign(c, { projection_uncertain: null, projected_end_balance: bal, settle_on: '2026-12-31', settle_balance: null, projection_band: band });
          return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
        };
      };
      const box = async () => {
        const { view } = await renderView(`${ROOT}/views/forecast.js`);
        for (let i = 0; i < 80 && !view.querySelector('[data-role="fc-card-balance"]'); i++) await sleep(50);
        return view.querySelector('[data-role="fc-card-balance"]');
      };
      try {
        stubBalance(0.38);
        let b = await box();
        t('Prognose: 0,38 € heißt „0,38 € fehlen“, ruhig statt rot (E79), nicht „(ausgeglichen) ≈ 0 €“', /0,38\s€ fehlen/.test(txt(b)) && !/ausgeglichen/.test(txt(b)) && !!b?.querySelector('.ton-info') && b.classList.contains('infobox--info'), `${b?.className} | ${txt(b).slice(0, 120)}`);
        stubBalance(-3.5, { low: -5.5, high: -1.5, half: 2, level_pct: 80, estimated_days: 50, weather: 1, model: 1 });
        b = await box();
        t('Prognose: 3,50 € mit Breite „≈ 4 € zu viel“ in Grün, Box im Ton (E79)', /≈ 4\s€ zu viel/.test(txt(b)) && !!b?.querySelector('.ton-ok') && b.classList.contains('infobox--erfolg'), `${b?.className} | ${txt(b).slice(0, 120)}`);
        // v3.15.0 (Feinschliff, E79 F12) — Haushalt ohne Abschlag im laufenden Zeitraum (`advance_missing`): kein Saldo, kein
        // „fehlen“, sondern der Hinweis, die Kosten bis zur Abrechnung und „Abschlag eintragen“
        stubBalance(412.5);
        const realFetch2 = global.fetch;
        global.fetch = async (input, init) => {
          const res = await realFetch2(input, init);
          if (!/\/api\/utility\/gas\/meters\/[^/?]+\/contract-status/.test(String(input))) return res;
          const body = await res.json();
          for (const c of body?.data?.contracts || []) if (c.is_current) c.advance_missing = true;
          return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
        };
        b = await box();
        t('Prognose ohne Abschlag: „Kein Abschlag eingetragen“, Kosten bis zur Abrechnung, Weg zum Vertrag, kein „fehlen“ (E79)',
          !!b?.hasAttribute('data-no-advance') && /^Kein Abschlag eingetragen · Voraussichtliche Kosten bis zur Abrechnung \(31\.12\.2026\): 412,50\s€ · Abschlag eintragen$/.test(txt(b))
          && b.querySelector('[data-role="fc-add-advance"]')?.getAttribute('href') === '#/utility/gas/contracts'
          && !/fehlen|zu viel|Nachzahlung|Guthaben/.test(txt(b)) && !b.querySelector('.ton-ok, .ton-info, .ton-fehler') && b.classList.contains('infobox--info'), `${b?.className} | ${txt(b).slice(0, 160)}`);
        // v3.15.1 (#136) — Einspeisung mit Abschlagsplan ohne Erwartung (`feed_in_outlook_missing`): „Noch keine Erwartung“ wie die
        // Karte, nicht ersatzweise der Saldo der Prognosemonate
        global.fetch = realFetch;
        stubBalance(null);
        const realFetch3 = global.fetch;
        global.fetch = async (input, init) => {
          const res = await realFetch3(input, init);
          if (!/\/api\/utility\/gas\/meters\/[^/?]+\/contract-status/.test(String(input))) return res;
          const body = await res.json();
          for (const c of body?.data?.contracts || []) if (c.is_current) Object.assign(c, noOutlook);
          return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
        };
        let noOutlook = { projection_missing: 'too_few_readings' };   // Wasser ohne Abschlag vor der ersten Ablesung des Jahrs
        b = await box();
        t('Prognose ohne Erwartung der Karte: „Noch zu wenig Ablesungen“, kein Betrag und kein Urteil (#136)',
          !!b?.hasAttribute('data-no-outlook') && /wie die Saldo-Karte: Noch zu wenig Ablesungen ·/.test(txt(b)) && !/€|fehlen|zu viel|ausgeglichen/.test(txt(b)), `${b?.className} | ${txt(b).slice(0, 160)}`);
        noOutlook = { feed_in_outlook_missing: true };
        b = await box();
        t('Prognose ohne Erwartung der Karte: „Noch keine Erwartung“, kein Betrag und kein Urteil (#136)',
          !!b?.hasAttribute('data-no-outlook') && /^Saldo zur Abrechnung am 31\.12\.2026, wie die Saldo-Karte: Noch keine Erwartung ·/.test(txt(b))
          && !/€|fehlen|zu viel|ausgeglichen/.test(txt(b)) && !b.closest('#fc-table')?.querySelector('[data-role="fc-end-balance"]') && b.classList.contains('infobox--info'), `${b?.className} | ${txt(b).slice(0, 160)}`);
      } catch (e) { t('Prognose: Saldo wie die Karte', false, e.stack || e.message); }
      finally { global.fetch = realFetch; }
    }

    // v3.14.0 (Paket D4b, W2-54) — Prognose › Monate im Detail mit Tagen ohne Arbeitspreis: der Kasten wie die Saldo-Karte
    // vorläufig, ohne Wort, Farbe, Spanne und Breite, mit den Tagen. Die Zeilen des Vertragsstatus aus der Datei der Karte
    // (PriceMissingDaysBalanceTest prüft, dass der Server sie so rechnet): F1 389,36 € unsicher mit 14 Tagen, eine Abrechnung
    // zweier Verträge mit der Summe 360,62 € und 9 + 14 Tagen, Gegenstück mit Preis ab 01.01. (434,07 €, unsicher)
    {
      const FXC = JSON.parse(readFileSync(new URL('./fixtures/price-missing-days-card.json', import.meta.url), 'utf8')).cases;
      const realFetch = global.fetch;
      const stubRow = (row) => {
        global.fetch = async (input, init) => {
          const res = await realFetch(input, init);
          if (!/\/api\/utility\/gas\/meters\/[^/?]+\/contract-status/.test(String(input))) return res;
          const body = await res.json();
          for (const c of body?.data?.contracts || []) if (c.is_current) Object.assign(c, row);
          return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
        };
      };
      const box = async () => {
        const { view } = await renderView(`${ROOT}/views/forecast.js`);
        for (let i = 0; i < 80 && !view.querySelector('[data-role="fc-card-balance"]'); i++) await sleep(50);
        return view.querySelector('[data-role="fc-card-balance"]');
      };
      const neutral = (b) => !!b && b.classList.contains('infobox--info') && !b.querySelector('.ton-ok, .ton-fehler, [data-role="fc-card-band"]')
        && !/Nachzahlung|Guthaben|zwischen/.test(txt(b));
      try {
        stubRow(FXC.f1);
        let b = await box();
        t('Prognose mit Tagen ohne Preis: „≈ 389 € (vorläufig)“ und „Preis fehlt für 14 Tage“, ohne Wort, Farbe und Spanne',
          !!b?.hasAttribute('data-provisional') && /^Saldo zur Abrechnung am 31\.12\.2026, wie die Saldo-Karte: ≈ 389\s€ \(vorläufig\) \(Preis fehlt für 14 Tage\) ·/.test(txt(b))
          && b.querySelector('[data-role="fc-card-price-missing-days"]')?.textContent.trim() === '(Preis fehlt für 14 Tage)' && neutral(b), `${b?.className} | ${txt(b).slice(0, 160)}`);
        stubRow(FXC.settle);
        b = await box();
        t('Prognose, eine Abrechnung zweier Verträge: die Summe ≈ 361 € und die 23 Tage beider Teile', /≈ 361\s€ \(vorläufig\)/.test(txt(b))
          && b.querySelector('[data-role="fc-card-price-missing-days"]')?.textContent.trim() === '(Preis fehlt für 23 Tage)' && neutral(b), `${b?.className} | ${txt(b).slice(0, 160)}`);
        stubRow(FXC.plain);
        b = await box();
        t('Prognose ohne Tage wie bisher: Spanne der unsicheren Schätzung, nicht vorläufig', !!b && !b.hasAttribute('data-provisional')
          && !b.querySelector('[data-role="fc-card-price-missing-days"]') && /fehlen/.test(txt(b)), `${b?.className} | ${txt(b).slice(0, 160)}`);
      } catch (e) { t('Prognose: Tage ohne Preis', false, e.stack || e.message); }
      finally { global.fetch = realFetch; }
    }

    // Ein Ausfall erscheint als Ausfall: Fehlerzeile mit Fehler-ID statt „Gerade nichts“ bzw. „Noch kein Vertrag“
    {
      const realFetch = global.fetch;
      const ERR = { error: 'Interner Fehler (e7f3a9c2). Die Einzelheiten stehen im Server-Log.', code: 'errors.http.internal', error_id: 'e7f3a9c2' };
      // v3.15.0 (B-64) — die Übersicht holt ihre Teile aus der Sammelanfrage (GET /api/dashboard): Dort fällt derselbe Teil
      // aus, mit Status und Meldung seiner Einzelroute
      const partPath = (key) => {
        const [k, u, id] = key.split('.');
        return ({ consumption: `/api/utility/${u}/consumption`, billing_periods: `/api/utility/${u}/billing-periods`, meters: `/api/utility/${u}/meters`,
          stock_history: `/api/utility/${u}/meters/${id}/stock-history`, summary: '/api/summary', agenda: '/api/agenda', recommendations: '/api/recommendations',
          inbox: '/api/inbox', rights: '/api/rights', efficiency: '/api/benchmarks/efficiency', strom_saldo: '/api/strom-saldo', pv_summary: '/api/pv-summary',
          comparison: '/api/benchmarks/comparison' })[k] || '';
      };
      const fail = (re) => {
        global.fetch = async (input, init) => {
          const path = new URL(String(input), 'http://x/').pathname.replace(/^.*\/api\.php/, '');
          if (path === '/api/dashboard') {
            const r = await realFetch(input, init);
            const j = await r.json();
            for (const key of Object.keys(j?.data?.parts || {})) if (re.test(partPath(key))) j.data.parts[key] = { status: 500, ...ERR };
            return new Response(JSON.stringify(j), { status: r.status, headers: { 'Content-Type': 'application/json' } });
          }
          if (re.test(path)) {
            return new Response(JSON.stringify({ success: false, ...ERR }),
              { status: 500, headers: { 'Content-Type': 'application/json' } });
          }
          return realFetch(input, init);
        };
      };
      try {
        fail(/^\/api\/agenda$/);
        let { view } = await renderView(`${ROOT}/views/dashboard.js`);
        await sleep(300);
        let todo = view.querySelector('[data-role="todo"]');
        t('Übersicht: Agenda mit 500 → Fehlerzeile mit Fehler-ID, nicht „Gerade nichts“', /e7f3a9c2/.test(txt(todo)) && !/Gerade nichts/.test(txt(todo)) && !!todo?.querySelector('.infobox--fehler'), txt(todo).slice(0, 200));
        fail(/^\/api\/summary$/);
        ({ view } = await renderView(`${ROOT}/views/dashboard.js`));
        await sleep(300);
        const money = view.querySelector('[aria-labelledby="dash-a-money"]');
        t('Übersicht: Summary mit 500 → Fehlerzeile, nicht „Noch kein Vertrag mit Abschlag“', /e7f3a9c2/.test(txt(money)) && !/Noch kein Vertrag/.test(txt(money)) && !!money?.querySelector('.infobox--fehler'), txt(money).slice(0, 200));
        fail(/^\/api\/utility\/gas\/consumption$/);
        ({ view } = await renderView(`${ROOT}/views/dashboard.js`));
        await sleep(300);
        const trend = view.querySelector('[aria-labelledby="dash-a-trend"]');
        t('Übersicht: Verbrauch einer Art mit 500 → die Art steht mit Fehler in „Mehr oder weniger“', /Gas:/.test(txt(trend)) && /e7f3a9c2/.test(txt(trend)), txt(trend).slice(0, 200));
        // alle Quellen der Liste fehlen: ohne Zeilen stünde sonst der Leerzustand da
        fail(/^\/api\/(agenda|recommendations|inbox)$/);
        const tv = (await renderView(`${ROOT}/views/todo.js`, [], { query: new URLSearchParams('') })).view;
        await sleep(200);
        t('Zu tun: Liste nicht geladen → Fehler, aber nicht zugleich „Gerade wartet nichts“', !!tv.querySelector('.infobox--fehler') && !tv.querySelector('[data-role="todo-empty"]')
          && /e7f3a9c2/.test(txt(tv.querySelector('.infobox--fehler'))) && /Die Liste konnte nicht geladen werden/.test(txt(tv.querySelector('.infobox--fehler'))), txt(tv).slice(0, 240));
        fail(/^\/api\/inbox$/);
        const tv2 = (await renderView(`${ROOT}/views/todo.js`, [], { query: new URLSearchParams('') })).view;
        await sleep(200);
        t('Zu tun: Posteingang nicht geladen → Hinweis, ein Teil fehlt', !!tv2.querySelector('.infobox--fehler'), txt(tv2.querySelector('.infobox--fehler')));
      } catch (e) { t('Ausfall als Ausfall', false, e.stack || e.message); }
      finally { global.fetch = realFetch; }
    }

    // Zusammengefasste Ablesungen nennen Art und Zähler wie die Einzelzeile
    try {
      const dash = await import(`${ROOT}/views/dashboard.js?m7r=${Date.now()}`);
      const ev = (label) => ({ due_now: true, kind: 'reading_due', href: '#/zaehlerstaende', params: { label, meter: 'Hauptzähler' }, ref: { days_since_reading: 40 } });
      const items = dash.buildTodo([ev('Gas'), ev('Strom'), ev('Wasser')], []);
      t('Übersicht: „3 Zähler warten“ nennt Gas · Hauptzähler, Strom · Hauptzähler, Wasser · Hauptzähler', items.length === 1 && items[0].sub === 'Gas · Hauptzähler, Strom · Hauptzähler, Wasser · Hauptzähler', items[0]?.sub);
    } catch (e) { t('Übersicht: Sammelzeile Ablesungen', false, e.stack || e.message); }
  }

  // ── v3.13.0 (#65) — Rückfrage beim Eintragen nach dem Wetter: Dialog „+ Ablesung“ und Seite „Zählerstände“ ──
  // Ein neuer Gaszähler, von Hand wöchentlich abgelesen: Sommer und ungeheizter Herbst mit 0,4 m³ am Tag, dann die
  // erste Woche, die kälter ist als alle davor (aus den Temperaturen des Schaufensters gesucht), mit Heizung.
  {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const txt = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
    const send = async (method, path, body) => (await fetch(`${HOST}/api${path}`, { method, headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined })).json();
    const until = async (fn, n = 80) => { let v; for (let i = 0; i < n; i++) { v = await fn(); if (v) return v; await sleep(25); } return v; };
    let mid = null;
    try {
      const { formatForInput } = await import(`${ROOT}/lib/format.js`);
      const pl = await import(`${ROOT}/lib/plausibility.js`);
      const temps = (await send('GET', '/temperatures')).data || {};
      const base = Number((await send('GET', '/settings')).data?.hdd_base_temp ?? 15);
      const iso = (d) => d.toISOString().slice(0, 10);
      const hdd = (from, days) => {   // Gradtage je Tag; null, wenn ein Tag ohne Temperatur ist
        let s = 0;
        for (let i = 0; i < days; i++) {
          const a = temps[iso(new Date(Date.parse(from) + i * 86400000))]?.avg;
          if (a == null) return null;
          s += Math.max(0, base - a);
        }
        return s / days;
      };
      const weeks = [];
      for (let d = Date.parse('2025-05-03'); d <= Date.parse('2026-02-28'); d += 7 * 86400000) weeks.push(iso(new Date(d)));
      // die erste Woche ab Oktober, die einen halben Gradtag je Tag kälter ist als jede Woche davor
      let heatAt = -1, coldest = 0;
      for (let k = 1; k < weeks.length; k++) {
        const h = hdd(weeks[k - 1], 7);
        if (h == null) break;
        if (weeks[k - 1] >= '2025-10-01' && h > coldest + 0.5) { heatAt = k; break; }
        coldest = Math.max(coldest, h);
      }
      if (heatAt < 0) throw new Error('keine Woche kälter als alle davor in den Temperaturen des Schaufensters');
      mid = (await send('POST', '/utility/gas/meters', { name: 'Rückfrage Wetter', installed_on: '2025-05-01', parent_meter_id: 'm_gas_main' }))?.data?.id
        ?? (await send('POST', '/utility/gas/meters', { name: 'Rückfrage Wetter', installed_on: '2025-05-01' }))?.data?.id;
      if (!mid) throw new Error('Zähler nicht angelegt');
      const SUMMER = 10;   // Nachtrag am Tag nach der Ablesung vom 12.07.2025 (warm, kaum Gradtage)
      let c = 5000;
      for (let k = 0; k < heatAt; k++) {
        await send('POST', '/utility/gas/readings', { meter_id: mid, date: weeks[k], counter: Math.round(c * 1000) / 1000 });
        c += 7 * 0.4;
      }
      const prevDate = weeks[heatAt - 1], heatDate = weeks[heatAt];
      const last = Math.round((c - 7 * 0.4) * 1000) / 1000;
      const heating = last + 7 * 4;   // erste Heizwoche: das Zehnfache des Sommers
      const exp = (await send('GET', `/utility/gas/meters/${mid}/reading-expectation?from=${prevDate}&to=${heatDate}`)).data;
      t('#65: Erwartung der ersten Heizwoche — kälter als alles bisher, die Höhe offen', exp?.basis === 'degree_days' && exp.high === null && exp.reason === 'colder_than_history', JSON.stringify(exp));
      const old = pl.checkReading({ value: heating, date: heatDate, today: '2099-12-31', prev: { date: prevDate, counter: last }, typical: 0.4 });
      t('#65: die alte Regel hätte beim Heizbeginn gefragt', old.some(i => i.type === 'jump'), JSON.stringify(old));

      // Dialog „+ Ablesung“
      await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams(`meter=${mid}&add=reading`) });
      const form = await until(() => global.document.querySelector('.modal #reading-form'));
      const modal = form.closest('.modal');
      // JSDOM kennt `form.counter` (benannte Felder) nicht; wie bei den anderen Dialog-Proben nachgebildet
      for (const el of form.querySelectorAll('[name]')) {
        if (el.name && !(el.name in form)) Object.defineProperty(form, el.name, { get: () => form.elements.namedItem(el.name), configurable: true });
      }
      const dateEl = modal.querySelector('input[name="date"]'), counterEl = modal.querySelector('input[name="counter"]'), preview = modal.querySelector('[data-role="preview"]');
      dateEl.value = heatDate;
      dateEl.dispatchEvent(new global.window.Event('change', { bubbles: true }));
      const typeIn = async (v, re) => {
        counterEl.value = formatForInput(v);
        counterEl.dispatchEvent(new global.window.Event('input', { bubbles: true }));
        await until(() => re.test(txt(preview)), 60);
        await sleep(60);
        return txt(preview);
      };
      let p = await typeIn(heating, /seit/i);
      for (let i = 0; i < 20 && /Tippfehler/.test(p); i++) { await sleep(25); p = txt(preview); }
      t('#65 Dialog: erste Heizwoche nach dem Sommer ohne Rückfrage', !/Tippfehler|Komma/.test(p), p);
      p = await typeIn(last * 10, /Komma vergessen/);
      t('#65 Dialog: Komma vergessen in derselben Woche fragt nach', /Komma vergessen/.test(p), p);
      // Nachtrag in einer Sommerwoche, 20 m³ an einem Tag: über der Erwartung nach dem Wetter
      dateEl.value = iso(new Date(Date.parse(weeks[SUMMER]) + 86400000));
      dateEl.dispatchEvent(new global.window.Event('change', { bubbles: true }));
      p = await typeIn(5000 + SUMMER * 7 * 0.4 + 20, /nach dem Wetter erwartet/);
      t('#65 Dialog: Tippfehler im Sommer nennt die Erwartung nach dem Wetter', /Tippfehler\? Seit der letzten Ablesung wären das [\d,.]+ m³, nach dem Wetter erwartet etwa [\d,.]+ m³\./.test(p), p);
      // Speichern der Heizwoche: keine Rückfrage, der Stand ist da
      dateEl.value = heatDate;
      dateEl.dispatchEvent(new global.window.Event('change', { bubbles: true }));
      await typeIn(heating, /seit/i);
      modal.querySelector('[data-act="save"]').dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
      const saved = await until(async () => ((await send('GET', `/utility/gas/readings?meter_id=${encodeURIComponent(mid)}`)).data || []).find(r => r.date === heatDate), 80);
      t('#65 Dialog: Speichern der ersten Heizwoche ohne Rückfrage', !!saved && !global.document.querySelector('.modal .check-list'), txt(global.document.querySelector('.modal'))?.slice(0, 200));
      global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
      if (saved) await send('DELETE', `/utility/gas/readings/${encodeURIComponent(saved.id)}`);

      // Seite „Zählerstände“: dieselbe Regel
      const { view } = await renderView(`${ROOT}/views/readings-entry.js`);
      const card = await until(() => view.querySelector(`.reading-card[data-utility="gas"][data-meter-id="${mid}"]`));
      card.querySelector('[data-action="toggle-date"]')?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
      const cDate = card.querySelector('[data-role="date"]'), cCounter = card.querySelector('[data-role="counter"]'), hint = card.querySelector('[data-role="hint"]');
      cDate.value = heatDate;
      cDate.dispatchEvent(new global.window.Event('change', { bubbles: true }));
      cCounter.value = formatForInput(heating);
      cCounter.dispatchEvent(new global.window.Event('input', { bubbles: true }));
      await until(() => hint.hidden, 80);   // bis die Erwartung da ist, gilt die alte Regel
      t('#65 Zählerstände: erste Heizwoche ohne Hinweis', hint.hidden, txt(hint));
      cCounter.value = formatForInput(last * 10);
      cCounter.dispatchEvent(new global.window.Event('input', { bubbles: true }));
      await until(() => !hint.hidden && /Komma vergessen/.test(txt(hint)), 60);
      t('#65 Zählerstände: Komma vergessen fragt', /Komma vergessen/.test(txt(hint)), txt(hint));
      cDate.value = iso(new Date(Date.parse(weeks[SUMMER]) + 86400000));
      cDate.dispatchEvent(new global.window.Event('change', { bubbles: true }));
      cCounter.value = formatForInput(5000 + SUMMER * 7 * 0.4 + 20);
      cCounter.dispatchEvent(new global.window.Event('input', { bubbles: true }));
      await until(() => /nach dem Wetter erwartet/.test(txt(hint)), 80);
      t('#65 Zählerstände: Nachtrag im Sommer nennt die Erwartung nach dem Wetter', /nach dem Wetter erwartet etwa/.test(txt(hint)), txt(hint));
      // Speichern der Heizwoche: keine Rückfrage
      cDate.value = heatDate;
      cDate.dispatchEvent(new global.window.Event('change', { bubbles: true }));
      cCounter.value = formatForInput(heating);
      cCounter.dispatchEvent(new global.window.Event('input', { bubbles: true }));
      view.querySelector('[data-action="save-all"]')?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
      const saved2 = await until(async () => ((await send('GET', `/utility/gas/readings?meter_id=${encodeURIComponent(mid)}`)).data || []).find(r => r.date === heatDate), 80);
      t('#65 Zählerstände: Speichern der ersten Heizwoche ohne Rückfrage', !!saved2 && !global.document.querySelector('#modal-root .check-list'), txt(global.document.querySelector('#modal-root')).slice(0, 200));
      global.document.querySelectorAll('#modal-root [data-act="cancel"]').forEach(b => b.click());
      if (saved2) await send('DELETE', `/utility/gas/readings/${encodeURIComponent(saved2.id)}`);

      // v3.13.0 (Paket K1) — Vorschau eines CSV-Imports: dieselbe Regel, die Erwartung für alle Zeilen in einer Anfrage
      const { fmt: f } = await import(`${ROOT}/lib/format.js`);
      const summerDay = iso(new Date(Date.parse(weeks[SUMMER]) + 86400000));
      const csv = `datum;zählerstand\n${heatDate};${String(heating).replace('.', ',')}\n${summerDay};${String(5000 + SUMMER * 7 * 0.4 + 20).replace('.', ',')}\n`;
      const origFetch = global.fetch;
      let batch = 0, single = 0;
      global.fetch = (url, o) => {
        const s = String(url);
        if (s.includes('/reading-expectations')) batch++;
        else if (s.includes('/reading-expectation?')) single++;
        return origFetch(url, o);
      };
      try {
        const mv = await renderView(`${ROOT}/views/meters.js`, ['gas']);
        const btn = await until(() => mv.view.querySelector(`[data-import-readings="${mid}"]`));
        btn.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
        const input = await until(() => global.document.querySelector('.modal #import-csv-input'));
        Object.defineProperty(input, 'files', { value: [{ name: 'k1.csv', text: async () => csv }], configurable: true });
        input.dispatchEvent(new global.window.Event('change', { bubbles: true }));
        const table = await until(() => global.document.querySelector('.modal .import-preview__table'), 120);
        const rowOf = (d) => [...(table?.querySelectorAll('tbody tr') || [])].find(tr => txt(tr.cells[0]) === f.date(d));
        const heatRow = rowOf(heatDate), summerRow = rowOf(summerDay);
        t('#65 CSV-Vorschau: erste Heizwoche nach dem Sommer ohne Rückfrage', !!heatRow && !/Tippfehler|Komma/.test(txt(heatRow)), txt(heatRow));
        t('#65 CSV-Vorschau: Tippfehler im Sommer nennt die Erwartung nach dem Wetter', !!summerRow && /nach dem Wetter erwartet etwa/.test(txt(summerRow)), txt(summerRow));
        t('#65 CSV-Vorschau: eine Anfrage für alle Zeilen, keine je Zeile', batch === 1 && single === 0, `Sammelabfragen ${batch}, Einzelabfragen ${single}`);
      } finally {
        global.fetch = origFetch;
        global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
      }
    } catch (e) { t('#65: Rückfrage nach dem Wetter', false, e.stack || e.message); }
    finally {
      if (mid) await send('DELETE', `/utility/gas/meters/${mid}`).catch(() => null);
      global.document.querySelectorAll('.toast').forEach(el => el.remove());
    }
  }

  // ── v3.13.0 (Paket K2e) — Nachtrag: Vorschau gegen den Stand davor und danach; „Ersetzen“ am selben Tag ohne den alten
  // Stand in der Erwartung nach dem Wetter (Dialog „+ Ablesung“, Seite „Zählerstände“, CSV-Vorschau). Erfundener Zähler:
  // 4.200 m³ am 31.03.2024 und 7.300 m³ am 31.01.2026; Nachtrag 5.600 m³ am 28.02.2025 (von Hand +1.400 / +1.700).
  {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const txt = (el) => (el?.textContent || '').replace(/[\s  ]+/g, ' ').trim();
    const send = async (method, path, body) => (await fetch(`${HOST}/api${path}`, { method, headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined })).json();
    const until = async (fn, n = 80) => { let v; for (let i = 0; i < n; i++) { v = await fn(); if (v) return v; await sleep(25); } return v; };
    let mid = null;
    const origFetch = global.fetch;
    const asked = [];
    global.fetch = (url, o) => {
      const s = String(url);
      if (s.includes('/reading-expectation')) asked.push({ url: s, body: o?.body ? JSON.parse(o.body) : null });
      return origFetch(url, o);
    };
    try {
      const { formatForInput } = await import(`${ROOT}/lib/format.js`);
      mid = (await send('POST', '/utility/gas/meters', { name: 'Nachtrag Vorschau', installed_on: '2023-01-01' }))?.data?.id;
      if (!mid) throw new Error('Zähler nicht angelegt');
      const A = (await send('POST', '/utility/gas/readings', { meter_id: mid, date: '2024-03-31', counter: 4200 }))?.data;
      const B = (await send('POST', '/utility/gas/readings', { meter_id: mid, date: '2026-01-31', counter: 7300 }))?.data;
      if (!A?.id || !B?.id) throw new Error('Stände nicht angelegt');

      // Dialog „+ Ablesung“
      await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams(`meter=${mid}&add=reading`) });
      const form = await until(() => global.document.querySelector('.modal #reading-form'));
      const modal = form.closest('.modal');
      const dateEl = modal.querySelector('input[name="date"]'), counterEl = modal.querySelector('input[name="counter"]'), preview = modal.querySelector('[data-role="preview"]');
      const enter = async (date, value, re) => {
        dateEl.value = date;
        dateEl.dispatchEvent(new global.window.Event('change', { bubbles: true }));
        counterEl.value = formatForInput(value);
        counterEl.dispatchEvent(new global.window.Event('input', { bubbles: true }));
        await until(() => re.test(txt(preview)), 60);
        return txt(preview);
      };
      let p = await enter('2025-02-28', 5600, /bis zum Stand/);
      t('K2e Dialog: Nachtrag zwischen zwei Ständen gegen den Stand davor und danach',
        p.startsWith('+1.400,00 m³ seit dem Stand vom 31.03.2024 · +1.700,00 m³ bis zum Stand vom 31.01.2026') && !/seit letztem Stand|−/.test(p), p);
      p = await enter('2024-01-15', 4000, /bis zum Stand/);
      t('K2e Dialog: Nachtrag vor dem ersten Stand nur bis zum nächsten', p.startsWith('+200,00 m³ bis zum Stand vom 31.03.2024') && !/seit/.test(p), p);
      p = await enter('2026-02-10', 7400, /seit letztem Stand/);
      t('K2e Dialog: neuer jüngster Stand wie bisher', p.startsWith('+100,00 m³ seit letztem Stand (vor 10 Tagen)'), p);
      asked.length = 0;
      p = await enter('2026-01-31', 7350, /seit dem Stand vom|Stand am|ersetzen/i);
      await until(() => asked.some(a => a.url.includes('to=2026-01-31')), 60);
      const dlg = asked.find(a => a.url.includes('from=2024-03-31') && a.url.includes('to=2026-01-31'));
      t('K2e Dialog: Ersetzen am selben Tag fragt die Erwartung ohne den alten Stand (exclude)', !!dlg && dlg.url.includes(`exclude=${encodeURIComponent(B.id)}`), dlg?.url || asked.map(a => a.url).join(' | '));
      global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());

      // Seite „Zählerstände“: dieselbe Vorschau, sobald die Stände des Zählers geladen sind
      const { view } = await renderView(`${ROOT}/views/readings-entry.js`);
      const card = await until(() => view.querySelector(`.reading-card[data-utility="gas"][data-meter-id="${mid}"]`));
      card.querySelector('[data-action="toggle-date"]')?.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
      const cDate = card.querySelector('[data-role="date"]'), cCounter = card.querySelector('[data-role="counter"]'), cPrev = card.querySelector('[data-role="preview"]');
      cDate.value = '2025-02-28';
      cDate.dispatchEvent(new global.window.Event('change', { bubbles: true }));
      cCounter.value = formatForInput(5600);
      cCounter.dispatchEvent(new global.window.Event('input', { bubbles: true }));
      await until(() => /bis zum Stand/.test(txt(cPrev)), 80);
      t('K2e Zählerstände: Nachtrag gegen den Stand davor und danach', txt(cPrev) === '+1.400 m³ seit dem Stand vom 31.03.2024 · +1.700 m³ bis zum Stand vom 31.01.2026' && !cPrev.hidden, txt(cPrev));
      asked.length = 0;
      cDate.value = '2026-01-31';
      cDate.dispatchEvent(new global.window.Event('change', { bubbles: true }));
      cCounter.value = formatForInput(7350);
      cCounter.dispatchEvent(new global.window.Event('input', { bubbles: true }));
      await until(() => asked.some(a => a.url.includes('to=2026-01-31')), 80);
      const pg = asked.find(a => a.url.includes('to=2026-01-31'));
      t('K2e Zählerstände: Ersetzen am selben Tag fragt die Erwartung ohne den alten Stand (exclude)', !!pg && pg.url.includes(`exclude=${encodeURIComponent(B.id)}`), pg?.url || asked.map(a => a.url).join(' | '));

      // CSV-Vorschau: eine Zeile ersetzt den Stand vom 31.01.2026 mit einem anderen Wert, eine nennt den Stand vom 31.03.2024 gleich
      asked.length = 0;
      const csv = 'datum;zählerstand\n2024-03-31;4200\n2025-02-28;5600\n2026-01-31;7350\n';
      const mv = await renderView(`${ROOT}/views/meters.js`, ['gas']);
      const btn = await until(() => mv.view.querySelector(`[data-import-readings="${mid}"]`));
      btn.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
      const input = await until(() => global.document.querySelector('.modal #import-csv-input'));
      Object.defineProperty(input, 'files', { value: [{ name: 'k2e.csv', text: async () => csv }], configurable: true });
      input.dispatchEvent(new global.window.Event('change', { bubbles: true }));
      await until(() => global.document.querySelector('.modal .import-preview__table'), 120);
      const batch = asked.find(a => a.url.includes('/reading-expectations'));
      t('K2e CSV-Vorschau: nur der Stand, den die Datei mit anderem Wert überschreibt, zählt nicht mit (exclude)',
        JSON.stringify(batch?.body?.exclude) === JSON.stringify([B.id]), JSON.stringify(batch?.body));
      global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
    } catch (e) { t('K2e: Vorschau und Ersetzen am selben Tag', false, e.stack || e.message); }
    finally {
      global.fetch = origFetch;
      if (mid) await send('DELETE', `/utility/gas/meters/${mid}`).catch(() => null);
      global.document.querySelectorAll('.toast').forEach(el => el.remove());
    }
  }

  // ── v3.15.1 (#141, #152) — zwei Stände am selben Tag. Erfundener Gaszähler: 01.03.2025 4.000, 01.04. 4.100, 02.04. 4.106 und
  // 01.05. 4.180 m³. Der Stand vom 02.04. wird auf den 01.04. gestellt: Die App fragt „Ersetzen“ wie beim Anlegen, danach steht
  // für den Tag nur er da (4.106). Dann eine Tabelle mit zwei Zeilen am 01.04. („früh“ 4.102, „spät“ 4.106).
  {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const txt = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
    const send = async (method, path, body) => (await fetch(`${HOST}/api${path}`, { method, headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined })).json();
    const until = async (fn, n = 80) => { let v; for (let i = 0; i < n; i++) { v = await fn(); if (v) return v; await sleep(25); } return v; };
    const click = (el) => el.dispatchEvent(new global.window.MouseEvent('click', { bubbles: true }));
    let mid = null;
    try {
      mid = (await send('POST', '/utility/gas/meters', { name: 'Doppeltag', installed_on: '2025-01-01' }))?.data?.id;
      if (!mid) throw new Error('Zähler nicht angelegt');
      const ids = {};
      for (const [date, counter] of [['2025-03-01', 4000], ['2025-04-01', 4100], ['2025-04-02', 4106], ['2025-05-01', 4180]]) {
        ids[date] = (await send('POST', '/utility/gas/readings', { meter_id: mid, date, counter }))?.data?.id;
      }
      const stands = async () => ((await send('GET', `/utility/gas/readings?meter_id=${encodeURIComponent(mid)}`)).data || []).map(r => [r.date, r.counter, r.id]);
      const { view } = await renderView(`${ROOT}/views/utility.js`, ['gas'], { query: new URLSearchParams(`meter=${mid}&year=2025`) });
      const open = async (id) => {
        click(await until(() => view.querySelector(`[data-action="edit-reading"][data-id="${id}"]`)));
        const form = await until(() => global.document.querySelector('.modal #reading-form'));
        // jsdom kennt form.<name> nicht
        for (const el of form.elements) {
          if (el.name && !(el.name in form)) Object.defineProperty(form, el.name, { get: () => form.elements.namedItem(el.name), configurable: true });
        }
        return form.closest('.modal');
      };
      const question = () => [...global.document.querySelectorAll('.modal')].find(m => m.querySelector('.check-list'));

      // nur die Notiz geändert: keine Rückfrage
      let modal = await open(ids['2025-04-02']);
      modal.querySelector('input[name="note"]').value = 'abends';
      click(modal.querySelector('[data-act="save"]'));
      const noted = await until(async () => ((await send('GET', `/utility/gas/readings?meter_id=${encodeURIComponent(mid)}`)).data || []).some(r => r.note === 'abends'));
      t('#152 Bearbeiten ohne anderen Stand am Tag: keine Rückfrage', noted === true && !question(), txt(question()));

      // Datum auf den 01.04.: Rückfrage; abgebrochen bleibt alles
      modal = await open(ids['2025-04-02']);
      modal.querySelector('input[name="date"]').value = '2025-04-01';
      click(modal.querySelector('[data-act="save"]'));
      let q = await until(question);
      t('#152 Bearbeiten: Datum auf einen Tag mit Stand fragt „Ersetzen“ und nennt ihn', /Für den 01\.04\.2025 gibt es schon einen Stand \(4\.100 m³\)/.test(txt(q)) && txt(q?.querySelector('[data-act="ok"]')) === 'Ersetzen', txt(q));
      if (!q) throw new Error('keine Rückfrage');
      click(q.querySelector('[data-act="cancel"]'));
      await until(() => !question());
      t('#152 Bearbeiten: abgebrochen ändert nichts', (await stands()).length === 4);
      click(modal.querySelector('[data-act="save"]'));
      q = await until(question);
      click(q.querySelector('[data-act="ok"]'));
      const after = await until(async () => { const s = await stands(); return s.length === 3 ? s : null; });
      t('#152 Bearbeiten: „Ersetzen“ lässt am Tag nur den bearbeiteten Stand', JSON.stringify(after?.[1]) === JSON.stringify(['2025-04-01', 4106, ids['2025-04-02']]), JSON.stringify(after));

      // CSV mit zwei Zeilen am 01.04.: die letzte gilt, Vorschau und Bestand sagen dasselbe
      const mv = await renderView(`${ROOT}/views/meters.js`, ['gas']);
      click(await until(() => mv.view.querySelector(`[data-import-readings="${mid}"]`)));
      const input = await until(() => global.document.querySelector('.modal #import-csv-input'));
      Object.defineProperty(input, 'files', { value: [{ name: 'doppelt.csv', text: async () => 'datum;zählerstand\n01.03.2025;4000\n01.04.2025;4102\n01.04.2025;4106\n01.05.2025;4180\n01.06.2025;4230\n' }], configurable: true });
      input.dispatchEvent(new global.window.Event('change', { bubbles: true }));
      const sum = await until(() => global.document.querySelector('.modal .import-preview__summary'), 120);
      t('#141 CSV-Vorschau: 1 neu, 4 unverändert, nichts ersetzt', /Gelesen: 5 · neu: 1 · ersetzt vorhandene: 0 · unverändert: 4/.test(txt(sum)), txt(sum));
      click(global.document.querySelector('.modal .import-preview [data-act="import"]'));
      const done = await until(async () => { const s = await stands(); return s.length === 4 ? s : null; }, 120);
      t('#141 CSV-Import: der Stand vom 01.04. bleibt die letzte Zeile', JSON.stringify(done?.map(x => x[1])) === '[4000,4106,4180,4230]', JSON.stringify(done));
      global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
    } catch (e) { t('#141/#152: zwei Stände am selben Tag', false, e.stack || e.message); }
    finally {
      if (mid) await send('DELETE', `/utility/gas/meters/${mid}`).catch(() => null);
      global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
      global.document.querySelectorAll('.toast').forEach(el => el.remove());
    }
  }

  // ── v3.14.0 (Paket C2, #69) — Nachholverbrauch: Stände aus Home Assistant über den Ingest (ein Stapel), Hinweis und
  // Knopf über der Liste der Ablesungen, erst die Liste, dann löschen, Rückgängig. Erfundener Zähler: zählt bis vor
  // 13 Tagen, steht 7 Tage lang, zählt ab vor 5 Tagen wieder.
  {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const txt = (el) => (el?.textContent || '').replace(/[\s  ]+/g, ' ').trim();
    const send = async (method, path, body) => (await fetch(`${HOST}/api${path}`, { method, headers: { 'Content-Type': 'application/json' }, body: body ? JSON.stringify(body) : undefined })).json();
    const until = async (fn, n = 120) => { let v; for (let i = 0; i < n; i++) { v = await fn(); if (v) return v; await sleep(25); } return v; };
    const day = (n) => new Date(Date.now() + n * 86400000).toISOString().slice(0, 10);
    let mid = null;
    try {
      // v3.14.0 — in einem Beispielhaushalt stellt der Ingest Stände für das eigene Haus zurück (`held`); der Nachholverbrauch
      // gilt dem eigenen Haus. Der letzte Block: erst das Beispiel verlassen (Stand davor, sonst leer), Wasser eingeschaltet
      if ((await send('GET', '/demo/status'))?.data?.household) {
        const left = await send('POST', '/demo/leave', { to: 'before' });
        if (!left?.success) await send('POST', '/demo/leave', { to: 'empty' });
        const active = (await send('GET', '/settings'))?.data?.active_utilities || [];
        if (!active.includes('wasser')) await send('PATCH', '/settings', { active_utilities: [...active, 'wasser'] });
      }
      mid = (await send('POST', '/utility/wasser/meters', { name: 'Waschküche C2', installed_on: day(-60) }))?.data?.id;
      if (!mid) throw new Error('Zähler nicht angelegt');
      const rows = [];
      for (let n = -20; n <= -3; n++) {
        const c = n <= -13 ? 30 + 0.05 * (n + 20) : (n <= -6 ? 30.35 : 30.8 + 0.05 * (n + 5));
        rows.push({ utility: 'wasser', meter: mid, value: Math.round(c * 1000) / 1000, date: day(n) });
      }
      const ing = (await send('POST', '/ingest', { readings: rows }))?.data;
      t('C2: Stände über den Ingest angelegt', ing?.created === rows.length && !ing?.failed, JSON.stringify(ing)?.slice(0, 200));
      const list = (await send('GET', `/utility/wasser/meters/${encodeURIComponent(mid)}/standing-readings`))?.data;
      const gap = list?.gaps?.[0];
      t('C2: eine Lücke aus den Ständen des Ingest', list?.gaps?.length === 1 && gap.changed_on === day(-13) && gap.resumed_on === day(-5)
        && gap.readings.length === 7 && gap.readings.every(r => r.counter === 30.35), JSON.stringify(list)?.slice(0, 300));
      const evs = ((await send('GET', '/agenda?days=30'))?.data?.events || []).filter(e => e.kind === 'reading_catchup' && e.ref?.meter_id === mid);
      t('C2: Hinweis unter „Zu tun“', evs.length === 1 && evs[0].due_now && evs[0].ref.standing === 7, JSON.stringify(evs[0])?.slice(0, 200));

      // über der Liste der Ablesungen: Satz und Knopf
      const uv = await renderView(`${ROOT}/views/utility.js`, ['wasser'], { query: new URLSearchParams(`meter=${mid}`) });
      const note = await until(() => uv.view.querySelector('[data-role="list-card"] [data-role="standing-note"]'));
      t('C2: Hinweis über der Liste der Ablesungen mit Knopf', /7 stehende Stände/.test(txt(note))
        && txt(note.querySelector('[data-standing-remove]')) === 'Stehende Stände entfernen', txt(note));
      global.document.querySelectorAll('.toast').forEach(el => el.remove());
      note.querySelector('[data-standing-remove]').click();
      const listEl = await until(() => global.document.querySelector('.modal [data-role="standing-list"]'));
      t('C2: erst die Liste (Tag und Stand)', listEl?.querySelectorAll('tbody tr').length === 7, txt(listEl).slice(0, 200));
      global.document.querySelector('.modal [data-act="ok"]').click();
      const after = await until(async () => {
        const l = (await send('GET', `/utility/wasser/meters/${encodeURIComponent(mid)}/standing-readings`))?.data;
        return l && l.gaps.length === 0 ? l : null;
      });
      const kept = (await send('GET', `/utility/wasser/readings?meter_id=${encodeURIComponent(mid)}`))?.data || [];
      t('C2: auf Klick gelöscht, genau die stehenden', !!after && kept.length === rows.length - 7
        && !kept.some(r => gap.readings.some(g => g.id === r.id)), `${kept.length}`);
      const undo = await until(() => [...global.document.querySelectorAll('.toast__action')].find(b => /Rückgängig/.test(b.textContent)));
      undo?.click();
      const back = await until(async () => ((await send('GET', `/utility/wasser/readings?meter_id=${encodeURIComponent(mid)}`))?.data || []).length === rows.length);
      t('C2: Rückgängig holt die Stände zurück', !!back);
    } catch (e) { t('C2: Nachholverbrauch', false, e.stack || e.message); }
    finally {
      if (mid) {
        for (const r of (await send('GET', `/utility/wasser/readings?meter_id=${encodeURIComponent(mid)}`).catch(() => null))?.data || []) {
          await send('DELETE', `/utility/wasser/readings/${encodeURIComponent(r.id)}`).catch(() => null);
        }
        await send('DELETE', `/utility/wasser/meters/${mid}`).catch(() => null);
      }
      global.document.querySelectorAll('.toast').forEach(el => el.remove());
      global.document.querySelectorAll('.modal [data-act="cancel"]').forEach(b => b.click());
    }
  }

  // ── v3.15.0 (F1052, #100) — Beispielhaushalt „Wohnung mit Balkonkraftwerk“: Antwort auf der Übersicht, Amortisation
  // zuerst in der Ansicht PV-Erzeugung, kein Hinweis (verteilt, negative Preise), Abschnitt „Balkonkraftwerk“ im Zählerdialog
  try {
    const sleep = (ms) => new Promise(r => setTimeout(r, ms));
    const st = await import(`${ROOT}/state.js`);
    const imp = await fetch(`${HOST}/api/demo/import`, { method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ force: true, persona: 'wohnung-balkonkraftwerk' }) });
    st.invalidateSettings(); st.invalidateUtilities();
    const pv = (await (await fetch(`${HOST}/api/pv-summary`)).json()).data;
    t('balkon: Beispielhaushalt geladen, Fall „Balkonkraftwerk“ mit Preis, Anteil, ohne Hinweise', imp.ok && pv?.plug_in?.meter_id === 'm_pv_balkon'
      && pv.plug_in.investment_missing === false && pv.self_consumption_assumed_pct === 70 && (pv.hints || []).length === 0 && pv.interpolation === null,
      JSON.stringify({ plug_in: pv?.plug_in, hints: pv?.hints, pct: pv?.self_consumption_assumed_pct }));
    const { view: dv } = await renderView(`${ROOT}/views/dashboard.js`);
    for (let i = 0; i < 120 && !dv.querySelector('[data-role="plug-in-answer"]'); i++) await sleep(25);
    const ans = dv.querySelector('[data-role="plug-in-answer"]');
    t('balkon: Übersicht mit „Hat sich das Balkonkraftwerk bezahlt gemacht?“, Ersparnis, zurück voraussichtlich, angenommen mit 70 %',
      !!ans && /gespart seit Inbetriebnahme/.test(ans.textContent) && /zurück (voraussichtlich|seit)/.test(ans.textContent)
      // v3.15.0 (Feinschliff F2, S1) — die Annahme im ⓘ der Zeile
      && /Eigenverbrauch angenommen mit 70\s%/.test(ans.querySelector('[data-role="plug-in-assumed"] .info-btn')?.dataset.infoText || ''), ans?.textContent.replace(/\s+/g, ' ').trim().slice(0, 240) || 'keine Antwort');   // vor % ein geschütztes Leerzeichen
    // v3.15.0 (E47) — zweiter Wert der Kachel „PV-Erzeugung“ (Stufe wie die Kachel), dieselbe Zahl wie die Antwort
    const tw = dv.querySelector('.art-kachel[data-utility="pv_erzeugung"] [data-role="tile-plug-in"]');
    const twTxt = tw?.textContent.replace(/\s+/g, ' ').trim() || '';
    t('balkon: Kachel „PV-Erzeugung“ mit „Gespart“, seit Inbetriebnahme, zurück … (Betrag wie die Antwort, Annahme nur im ⓘ)',
      !!tw && /^Gespart\b/.test(twTxt) && /seit Inbetriebnahme/.test(twTxt) && /zurück (voraussichtlich|seit) /.test(twTxt) && !/angenommen/.test(twTxt)
      && tw.querySelector('.kpi__value')?.textContent.trim() === ans?.querySelector('[data-role="plug-in-saved"] strong')?.textContent.trim(), twTxt || 'kein Wert');
    const { view: uv } = await renderView(`${ROOT}/views/utility.js`, ['pv_erzeugung'], { query: new URLSearchParams('') });
    for (let i = 0; i < 120 && !uv.querySelector('[data-role="plug-in-payback"]'); i++) await sleep(25);
    const card = uv.querySelector('[data-role="plug-in-payback"]');
    const chart = uv.querySelector('#month-chart');
    t('balkon: Ansicht PV-Erzeugung — Amortisation vor dem Monatsbild, ohne Stufe, keine zweite Karte, kein Hinweis § 51',
      !!card && !!chart && !!(card.compareDocumentPosition(chart) & global.window.Node.DOCUMENT_POSITION_FOLLOWING)
      && !card.closest('[data-min-level]') && [...uv.querySelectorAll('.card h2')].filter(h => h.textContent.trim() === 'Amortisation').length === 1
      && !/§ 51 EEG/.test(uv.textContent) && !uv.querySelector('[data-role="interpolation-note"]'), card?.textContent.replace(/\s+/g, ' ').trim().slice(0, 200) || 'keine Karte');
    // Zählerdialog über den Link aus „Erste Schritte“ (`edit`): Abschnitt „Balkonkraftwerk“ ohne Stufe, Anschaffungspreis
    const hm = await import(`${ROOT}/views/meters.js?b=${Date.now()}`);
    freshDom();
    const sec = global.document.getElementById('view');
    await hm.renderHouseholdMeters(sec, { query: new URLSearchParams('art=pv_erzeugung&edit=m_pv_balkon') });
    let fs = null;
    for (let i = 0; i < 120 && !(fs = global.document.querySelector('.modal [data-role="pv-plant"]')); i++) await sleep(25);
    t('balkon: ?edit öffnet den Zählerdialog mit „Balkonkraftwerk“ und „Anschaffungspreis (brutto)“ für jede Stufe',
      !!fs && !fs.hasAttribute('data-min-level') && fs.querySelector('[data-role="pv-plant-title"]')?.textContent === 'Balkonkraftwerk'
      && fs.querySelector('[data-role="pv-plant-investment"]')?.textContent === 'Anschaffungspreis (brutto)'
      && fs.querySelector('#mf-invest')?.value !== '', fs?.outerHTML.slice(0, 200) || 'kein Dialog');
    global.document.querySelectorAll('.modal [data-act="cancel"], .modal .modal__close').forEach(b => b.click());
  } catch (e) { t('balkon: Wohnung mit Balkonkraftwerk', false, e.stack || e.message); }

  console.log(`\n  ERGEBNIS: ${pass} bestanden, ${fail} fehlgeschlagen`);
  process.exit(fail ? 1 : 0);
})().catch(e => { console.error('  HARNESS-FEHLER:', e.stack || e.message); process.exit(2); });
