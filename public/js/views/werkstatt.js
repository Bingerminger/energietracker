// =====================================================================
// v3.15.0 (K3, E83/E87) — Werkstatt in drei Stufen: „Was können wir sparen?“ Heute → Sofort sparen → Investieren.
//
// Vorlage ist der angenommene Entwurf K0: Treppe oben (Bild und Weg zugleich, eine Stufe offen), Winter und Wohnen über
// allen Stufen, unten das Ergebnis mit „Unser Monat“, Durststrecke und gemerkten Varianten. Für Experten dieselbe Seite eine
// Ebene tiefer (Konzept Abschnitt 9): Der Wechsel blendet nur ein und aus (`data-expert`), Eingaben und Beträge bleiben.
//
// Alles kommt vom Server (POST /api/forecast/scenario/stages); hier wird nichts nachgerechnet (lib/werkstatt.js). Zwei Wege:
//   • schnell (ohne Suche, rund 0,1 s): jede Änderung an Haus, Hebeln und Wahl;
//   • Suche (alle Kombinationen im Rahmen, auf einer NAS einige Sekunden): beim Start, beim Öffnen von Stufe 3 mit
//     geändertem Stand und bei Änderungen am Rahmen, mit Fortschritt und „Abbrechen“.
// Je Weg zählt nur die neueste Antwort (latestOnly), eine laufende Suche bricht ab.
// =====================================================================
import { api } from '../api.js';
import { getUtilities, getCountries, saveSettings } from '../state.js';
import { fmt, escapeHtml as esc, parseDecimal, formatForInput, todayIso } from '../lib/format.js';
import { DEMO } from '../lib/demo-mode.js';
import { t, tp, hasTranslation, getCurrencySymbol, getCurrencyMinor } from '../lib/i18n.js';
import { PIC } from '../lib/werkstatt-pics.js';   // eigene Bilder der Heizflächen
import { rich } from '../lib/rich.js';
import { icon } from '../lib/icons.js';
import { foldHtml, wireFolds } from '../lib/blocks.js';
import { progressHtml, progressOf } from '../components/progress.js';
import { makeChart, tokenColor, chartTableHtml, withAlpha, themeColors } from '../components/chart.js';
import { latestOnly } from '../lib/scenario-household.js';
import { focusKeeper } from '../lib/focus-keep.js';   // v3.15.1 (#148) — Tastaturfokus über das Neuzeichnen
import * as W from '../lib/werkstatt.js';
import { sureController, sureLineHtml, sureCardHtml } from './werkstatt-sure.js';   // v3.15.0 (K4) — Wie sicher ist das?
import { dimText } from '../lib/werkstatt-sure.js';   // v3.15.0 (K3b) — Namen der Größen wie die Karte
import { P14A_KEY, p14aExpertHtml, p14aWayHtml } from '../components/werkstatt-p14a.js';   // v3.15.0 (W4) — § 14a in der Werkstatt
import { kiSlotHtml, kiController } from './werkstatt-ki.js';   // v3.15.0 (W5, E61) — Vorschlag der KI

const TECH_ICON = { pv: 'solardach', battery: 'speicher', heat_pump: 'waermepumpe', roof: 'daemmen', district: 'art-fernwaerme', ev: 'auto', plug: 'solardach', stay: 'art-waerme', pellets: 'art-pellets' };
const techIcon = (k) => (k === 'hybrid' ? PIC.hybrid : k === 'surface' ? PIC.large : icon(TECH_ICON[k] || 'neutral', { size: 22 }));

const TENANT_KEY = 'et-wk-tenant';
const EXPERT_KEY = 'et-wk-expert';
const REPORT_KEY = 'et-wk-report';   // v3.15.0 (K5) — Umfang des Berichts je Gerät
const DEBOUNCE_MS = 250;
const SEARCH_DEBOUNCE_MS = 450;

/** Ganze Euro mit Vorzeichen „−“ (Betrag immer positiv formatiert). */
const eur = (n) => (n == null ? '–' : `${n < 0 ? '−' : ''}${fmt.eur0(Math.abs(n))}`);
/** Jahresbetrag „rund …“: auf 10 € gerundet, nur als Orientierung neben dem Monat. */
const eurRound = (n) => (n == null ? '–' : fmt.eur0(Math.round(Math.abs(n) / 10) * 10));
/** Name eines Werts; ein Schlüssel, den die Rechnung neu meldet (K2, k12), steht bis zu seinem Text als allgemeiner Name da. */
const valueLabel = (k) => (hasTranslation(`werkstatt.value.${k}`) ? t(`werkstatt.value.${k}`) : t('werkstatt.value.other', { key: k }));
const stored = (k) => { try { return localStorage.getItem(k); } catch { return null; } };
const store = (k, v) => { try { localStorage.setItem(k, v); } catch { /* gesperrt: nichts merken */ } };

/** Farbe eines Tokens fürs Canvas: nur ein Hexwert taugt (Lektion 27), sonst die Akzentfarbe. */
const cssColor = (name, alpha) => { const v = getComputedStyle(document.documentElement).getPropertyValue(name).trim(); return withAlpha(/^#[0-9a-f]{3,6}$/i.test(v) ? v : (themeColors.accent || '#4a90e2'), alpha); };

/** Zustand über das Neuzeichnen der Ansicht hinaus (Rückkehr auf die Seite): je Sitzung. */
let kept = null;
/** v3.15.1 (#146) — die Wahl „Wohnen“ dieser Sitzung, auch wenn der Browser nichts speichert; null: noch keine. */
let tenantChoice = null;
// Neue Daten (Vertrag, Ablesung, Import, anderer Beispielhaushalt): gemerkte Varianten rechneten mit dem alten Stand
// v3.15.1 (#148) — die Rechnungen der Werkstatt gehen per POST und schreiben nichts (alle Routen unter diesem Pfad): kein Grund
const CALC_PATH = '/api/forecast/scenario';
if (typeof window !== 'undefined') window.addEventListener('et:data-written', (e) => { if (kept && !String(e.detail?.path || '').startsWith(CALC_PATH)) kept.variants = []; });

/** Maße aus den Daten (Balken, Anteile, Farben der Energie) setzen; im Markup stehen sie als data-*, nie als style. */
function applyData(scope) {
  if (!scope) return;
  for (const el of scope.querySelectorAll('[data-h]')) el.style.height = `${el.dataset.h}%`;
  for (const el of scope.querySelectorAll('[data-w]')) el.style.width = `${el.dataset.w}%`;
  for (const el of scope.querySelectorAll('[data-left]')) el.style.left = `${el.dataset.left}%`;
  for (const el of scope.querySelectorAll('[data-grow]')) el.style.flexGrow = el.dataset.grow;
  for (const el of scope.querySelectorAll('[data-c]')) el.style.setProperty('--c', `var(--util-${el.dataset.c})`);
  for (const el of scope.querySelectorAll('[data-n]')) el.style.setProperty('--n', el.dataset.n);
}

/**
 * @param {Element} root  leerer Behälter oben auf der Seite Prognose
 * @param {{utilities: Array<object>, settings: object, winter?: string|null}} ctx  `winter`: v3.15.0 (K3b, E91) — Winter aus einem
 *   alten Lesezeichen `#/forecast?preset=cold_winter|mild_winter` (views/forecast.js), geht an den Schalter Winter
 * @returns {Promise<() => void>} aufräumen
 */
export async function mountWerkstatt(root, { utilities, settings, winter = null }) {
  const all = await getUtilities().catch(() => utilities);
  const nameOf = (k) => (k === P14A_KEY ? t('werkstatt.p14a.carrier') : all.find(u => u.key === k)?.label || k);   // v3.15.0 (W4) — § 14a
  // v3.15.0 (K3b) — eine Energie der Antwort: „Strom (Wärmepumpe)“, wenn es Strom zweimal gibt (wie der Bericht);
  // der Posten § 14a (W4) heißt wie im Bericht, nicht „Strom“
  const carrierName = (k) => (k === P14A_KEY ? nameOf(k) : W.carrierLabel(R, k, nameOf, t('report.page.role.heat_pump')));
  const carriers = W.TARIFF_CARRIERS.filter(k => utilities.some(u => u.key === k));
  // v3.15.1 (#148) — kennt der Länderkern eine Grenze der Einspeisung (Länderprofil)? Nur dort ändert ein Smart Meter etwas
  const feedInCap = (await getCountries()).find(c => c.code === (settings.country || 'DE'))?.feed_in_cap === true;

  // v3.15.1 (#146) — ohne eigene Wahl gilt die Einstellung „Ich wohne“, auch über einen gemerkten Zustand (Einstellung oder Haushalt
  // inzwischen geändert)
  const tenant = W.startTenant(tenantChoice ?? stored(TENANT_KEY), settings);
  const st = kept?.st || W.initialState({ tenant });
  if (st.tenant !== tenant) { st.tenant = tenant; st.custom = null; }
  // v3.15.0 (K3b) — ein gemerkter Zustand von vorher bekommt die neuen Teile (Experte, Hebel aus K1-2) mit ihren Vorgaben
  for (const [k, v] of Object.entries(W.initialState())) if (!(k in st)) st[k] = v;
  // v3.15.0 (K3b, E91) — ein Winter aus der Adresse gilt auch über einen gemerkten Zustand
  if (W.WINTERS.includes(winter)) { st.winter = winter; st.year = null; }
  let expert = stored(EXPERT_KEY) != null ? stored(EXPERT_KEY) === '1' : document.documentElement.dataset.level === 'expert';
  let reportDetail = stored(REPORT_KEY) === 'short' ? 'short' : 'full';
  let R = null;                 // letzte Antwort (schnell oder Suche)
  // die Vorschläge rechnet jeder Aufruf der Seite neu: Sie hängen auch an Daten, die der Körper der Anfrage nicht kennt
  // v3.15.1 (#148) — `stopped`: der Stand, zu dem jemand die Suche abgebrochen hat (sucht erst auf „Erneut versuchen“ oder neu gefragt)
  let search = { key: null, data: null, stopped: null };
  let variants = kept?.variants || [];
  let off = false, timer = null, sTimer = null, ctl = null, chart = null, frontierChart = null;
  const fast = latestOnly(), slow = latestOnly();
  const remember = () => { kept = { st, variants }; };

  // v3.15.1 (#148) — jedes Neuzeichnen behält den Tastaturfokus. Verschwindet das Element mit der Eingabe selbst, geht er hierhin,
  // sonst auf die offene Stufe der Treppe; „Wie sicher ist das?“ kommt mit der nächsten Rechnung wieder
  const focus = focusKeeper(root, {
    standIn: (el) => { const d = el.dataset; return [d.go && `[data-stage="${d.go}"]`, d.reset && `[data-entered="${d.reset}"]`, d.sdReset && `[data-sd="${d.sdReset}"]`,
      d.act === 'reset-all' && '[data-seg="expert"][aria-pressed="true"]', d.act === 'measure-drop' && '[data-act="measure-add"]', d.act === 'measure-add' && '[data-measure="4"] [data-m="label"]',
      d.drop && '[data-act="keep"]', d.wayFor && `[data-lever="${d.wayFor.split(':')[1]}"]`, d.pick && '.wk-pick', d.act === 'search-again' && '[data-role="wk-progress-cancel"]',
      (d.house || el.type === 'submit') && 'a[href="#/household/building"]', d.kiDrop && '[data-ki-view]']; },
    last: () => `[data-stage="${st.stage}"]`,
    later: (el) => !!el.closest('[data-role="wk-sure"], [data-role="wk-sure-box"]'),
  });

  root.classList.add('wk');
  root.innerHTML = `
    <header class="wk-head">
      <h2 class="wk-title" id="wk-title">${esc(t('werkstatt.title'))}</h2>
      <div class="wk-switches">
        <div><span class="wk-cap" id="wk-cap-winter">${esc(t('werkstatt.winter.label'))}</span><span data-role="wk-winter"></span></div>
        <div><span class="wk-cap" id="wk-cap-live">${esc(t('werkstatt.live.label'))}</span><span data-role="wk-live"></span></div>
        <div><span class="wk-cap" id="wk-cap-view">${esc(t('werkstatt.view.label'))}</span><span data-role="wk-view"></span></div>
      </div>
    </header>
    <p class="wk-own" data-role="wk-own" hidden></p>
    <nav class="wk-stairs" data-role="wk-stairs" aria-label="${esc(t('werkstatt.stairs.label'))}"></nav>
    ${progressHtml('wk-progress', { cancel: true })}
    <div class="wk-alerts" data-role="wk-alerts" aria-live="polite"></div>
    ${kiSlotHtml()}
    <div class="wk-stage" data-role="wk-stage" aria-live="polite" aria-busy="true"><p class="loading">${esc(t('common.loading'))}</p></div>`;
  const $ = (role) => root.querySelector(`[data-role="${role}"]`);
  const progress = progressOf(root, 'wk-progress');
  // v3.15.0 (K3b, Auftrag 1a) — die Streuungen der Antwort im Experten einstellbar (eigene Werte markiert wie die übrigen)
  const sure = sureController(root, { eur, sdHtml: (data, shown) => sdHtml(data, shown), sdOpen: () => W.ownSdCount(st) > 0, utilName: (u) => nameOf(u),
    keep: focus.keep, gone: focus.settle, parked: () => focus.parked, pressed: (el) => !!pressed && el.contains(pressed) });
  // v3.15.0 (W5, E61) — Vorschlag der KI: Ansehen als Variante, Übernehmen setzt die Eingaben, nichts ohne Klick
  const ki = kiController(root, { eur, techText: (x) => techText(x), paidValue: (p) => paidValue(p), onView: viewProposal, onAdopt: adoptProposal, keep: focus.keep });

  const seg = (name, opts, value, labelledby) => `<div class="seg wk-seg" role="group" aria-labelledby="${labelledby}">${opts.map(([k, text]) =>
    `<button type="button" class="btn btn--sm seg__btn${String(value) === String(k) ? ' active' : ''}" aria-pressed="${String(value) === String(k)}" data-seg="${name}" data-v="${esc(k)}">${esc(text)}</button>`).join('')}</div>`;
  /** Marke der Herkunft; ein Richtwert nennt Stand und Quelle (K2: source_name, source_url). */
  const mark = (origin, v = null) => {
    const text = origin === 'source' && v?.as_of ? t('werkstatt.origin.sourceAsOf', { date: v.as_of }) : t(`werkstatt.origin.${origin}`);
    const src = origin === 'source' && v?.source_name ? (v.source_url ? ` <a class="wk-src" href="${esc(v.source_url)}" target="_blank" rel="noopener">${esc(v.source_name)}</a>` : ` <span class="wk-src">${esc(v.source_name)}</span>`) : '';
    return `<span class="wk-mark wk-mark--${origin}">${esc(text)}</span>${src}`;
  };

  /**
   * v3.15.0 (K5, E87) — „Bericht als PDF“ auf jeder Stufe: Umfang (ausführlich oder kurz) und der Knopf. Der Server rechnet den
   * Bericht mit demselben Körper wie die Suche und der gewählten Kombination (lib/werkstatt.js reportBody).
   */
  // in der Demo nur die Umfänge mit fertiger Datei; bleibt einer, entfällt die Wahl
  const reportInner = () => {
    const ks = W.reportDetails(DEMO);
    const pick = ks.length > 1 ? `<span class="wk-cap" id="wk-cap-report-${st.stage}">${esc(t('werkstatt.report.detail.label'))}</span>
    ${seg('report', ks.map(k => [k, t(`werkstatt.report.detail.${k}`)]), W.reportDetailFor(reportDetail, DEMO), `wk-cap-report-${st.stage}`)}` : '';
    return `${pick}
    <button type="button" class="btn" data-act="pdf">${icon('dokument', { size: 18 })} ${esc(t('werkstatt.result.pdf'))}</button>
    ${ks.length > 1 ? `<small class="wk-sub">${esc(t('werkstatt.report.detail.note'))}</small>` : ''}`;
  };
  const reportHtml = () => `<div class="wk-report" data-role="wk-report">${reportInner()}</div>`;
  const paintReport = () => focus.keep(() => { for (const el of root.querySelectorAll('[data-role="wk-report"]')) if (!el.querySelector('[aria-busy="true"]')) el.innerHTML = reportInner(); });

  async function downloadReport(btn) {
    if (btn.getAttribute('aria-busy') === 'true') return;
    $('wk-alerts').innerHTML = '';
    const detail = W.reportDetailFor(reportDetail, DEMO);
    const name = W.reportFileName(todayIso(), detail);
    const save = (href) => { const a = document.createElement('a'); a.href = href; a.download = name; document.body.appendChild(a); a.click(); a.remove(); };
    if (DEMO) {
      // Die Demo hat kein PHP: der Bericht liegt nur für den Start der Seite bereit, als fertige Datei (wie der Jahresbericht)
      if (!W.isStartState(st, carriers, { tenant: W.startTenant(null, settings) }) || !W.DEMO_REPORT_DETAILS.includes(detail)) { $('wk-alerts').innerHTML = `<p class="infobox infobox--info">${esc(t('werkstatt.report.demoOnly'))}</p>`; return; }
      return save(api.workshopReportFileUrl(detail));
    }
    const label = btn.innerHTML;
    const focused = document.activeElement === btn;   // ein gesperrter Knopf gibt den Fokus ab
    btn.setAttribute('aria-busy', 'true'); btn.disabled = true;
    btn.textContent = t('werkstatt.report.running');
    try {
      const blob = await api.workshopReportPdf(W.reportBody(st, carriers, choiceNow(), detail));
      if (off) return;
      const url = URL.createObjectURL(blob);
      save(url);
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (e) {
      if (!off) $('wk-alerts').innerHTML = `<p class="infobox infobox--achtung">${esc(e?.message || t('werkstatt.error'))}</p>`;
    } finally {
      btn.removeAttribute('aria-busy'); btn.disabled = false; btn.innerHTML = label;
      if (focused && !off) focus.hand(['[data-act="pdf"]']);
    }
  }

  const paintHead = () => focus.keep(drawHead);
  function drawHead() {
    $('wk-winter').innerHTML = seg('winter', W.WINTERS.map(k => [k, t(`werkstatt.winter.${k}`)]), st.winter === 'year' ? '' : st.winter, 'wk-cap-winter');
    $('wk-live').innerHTML = seg('tenant', [['false', t('werkstatt.live.own')], ['true', t('werkstatt.live.tenant')]], st.tenant, 'wk-cap-live');
    $('wk-view').innerHTML = seg('expert', [['false', t('werkstatt.view.simple')], ['true', t('werkstatt.view.expert')]], expert, 'wk-cap-view');
    root.dataset.expert = String(expert);
    const n = W.ownCount(st) + W.ownSdCount(st) + W.ownExtraCount(st);   // K3b: eigene Streuungen und Annahmen des Experten zählen mit
    $('wk-own').hidden = n === 0;
    $('wk-own').innerHTML = n ? `${esc(tp('werkstatt.own.count', n, { count: n }))} <button type="button" class="btn btn--ghost btn--sm" data-act="reset-all">${esc(t('werkstatt.own.resetAll'))}</button>` : '';
  }

  // ── Anfragen ───────────────────────────────────────────────────────
  /** Kommen noch Vorschläge? Nach „Abbrechen“ nicht: Dann steht die Seite mit der eigenen Wahl oder ohne Investition da. */
  const waitingForSearch = () => !search.data && search.stopped == null;
  const choiceNow = () => { const c = W.currentChoice(st, search.data); return st.tenant && !c?.plug ? null : c; };

  /** Schnell: das Haus mit der gewählten Kombination, ohne Suche. */
  // Über beide Wege: Eine Antwort setzt die Seite nur, wenn keine jüngere Anfrage schon gezeichnet hat (eine langsame Suche
  // überschreibt nie, was ein Regler danach schneller geholt hat).
  let asked = 0, drawn = 0;
  const newest = (my) => { if (my < drawn) return false; drawn = my; return true; };
  async function runFast() {
    const my = ++asked;
    $('wk-stage').setAttribute('aria-busy', 'true');
    const res = await fast.run(() => api.scenarioStages(W.stagesBody(st, { carriers, choice: choiceNow() })));
    if (off || res.stale) return;
    $('wk-stage').setAttribute('aria-busy', 'false');
    if (res.error) return failed(res.error);
    if (!newest(my)) return;
    R = res.value;
    paint();
  }

  /** Suche: alle Kombinationen im Rahmen; danach, wenn sich die Wahl ändert, schnell mit ihr. */
  async function runSearch() {
    ctl?.abort();
    ctl = typeof AbortController === 'function' ? new AbortController() : null;
    fast.cancel();
    const key = W.searchKey(st, carriers);
    const choice = choiceNow();
    const my = ++asked;
    // die Demo hat fertige Antworten: Es rechnet nichts, das man abbrechen könnte
    progress.start({ text: t('werkstatt.search.running'), onCancel: DEMO ? null : () => { ctl?.abort(); slow.cancel(); searchStopped(key); endProgress('[data-act="search-again"]'); } });
    if (search.stopped != null) { search = { key: null, data: null, stopped: null }; paint(); }   // ein neuer Versuch: „Die Vorschläge kommen gleich“
    $('wk-stage').setAttribute('aria-busy', 'true');
    const res = await slow.run(() => api.scenarioStages(W.stagesBody(st, { carriers, search: true, choice }), { signal: ctl?.signal }));
    if (off || res.stale) return;
    endProgress();
    $('wk-stage').setAttribute('aria-busy', 'false');
    if (res.error) return failed(res.error);
    // Die Vorschläge gelten nur für den Stand, mit dem sie gerechnet sind; hat er sich inzwischen geändert, rechnet Stufe 3 neu
    const current = W.searchKey(st, carriers) === key;
    if (current) { search = { key, data: res.value.search }; remember(); }
    else if (st.stage === 3) return runSearch();
    // eine jüngere Antwort steht schon da: sie bleibt; mit neuen Vorschlägen holt die Wahl ihre Zahlen schnell nach
    if (!newest(my)) return current ? runFast() : paint();
    R = res.value;
    if (!W.sameChoice(choiceNow(), choice)) return runFast();
    paint();
  }

  /**
   * v3.15.1 (#148) — „Abbrechen“: Vorschläge zu einem anderen Stand (altes Budget) gelten nicht mehr und mit ihnen die Wahl daraus. Die
   * Seite rechnet schnell mit der eigenen Wahl, sonst ohne Investition, und sagt unter „Vorschläge“, dass die Suche abgebrochen ist.
   */
  function searchStopped(key) {
    search = { key: null, data: null, stopped: key };
    paint();
    runFast();
  }

  /** Den Fortschritt beenden; stand der Fokus auf „Abbrechen“, geht er auf `to`, sonst auf die offene Stufe der Treppe. */
  function endProgress(to = '') {
    const a = document.activeElement;
    const had = $('wk-progress').contains(a);
    progress.stop();
    if (had) { a.blur(); focus.hand([to]); }
  }

  function failed(e) {
    if (e?.name === 'AbortError') return;
    const demo = e?.code === 'demo.scenarioPresetsOnly';
    $('wk-alerts').innerHTML = `<p class="infobox ${demo ? 'infobox--info' : 'infobox--achtung'}">${esc(demo ? t('werkstatt.demoOnly') : (e?.message || t('werkstatt.error')))}</p>`;
    if (!R) $('wk-stage').innerHTML = '';
  }

  /** Nach jeder Eingabe: schnell kurz danach; die Suche nur in Stufe 3 (oder neu beim Öffnen von Stufe 3). */
  function changed({ frame = false } = {}) {
    sure.clear();   // v3.15.0 (K4) — eine neue Eingabe verwirft die laufende Rechnung „Wie sicher ist das?“
    remember(); paintHead();
    $('wk-alerts').innerHTML = '';
    clearTimeout(timer); clearTimeout(sTimer);
    const key = W.searchKey(st, carriers);
    if (st.stage === 3 && key !== search.key && key !== search.stopped) {
      sTimer = setTimeout(() => { if (!off) runSearch(); }, frame ? SEARCH_DEBOUNCE_MS : DEBOUNCE_MS);
      return;
    }
    timer = setTimeout(() => { if (!off) runFast(); }, DEBOUNCE_MS);
  }

  /**
   * v3.15.0 (K3b, Auftrag 1a, L-K4 F6) — die Streuungen von „Wie sicher ist das?“ zum Einstellen (Experte): je Größe der Antwort ein
   * Feld; lognormale Größen (Arbeitszahl, Wartung) in Prozent. Eigene Werte gehen als `uncertainty.sd` mit, markiert und mit „zurück“.
   */
  function sdHtml(data, open = null) {
    const dims = (data?.dims || []).filter(d => d.key in W.SD_MAX && d.active !== false);
    if (!dims.length) return '';
    const name = (k) => { const n = dimText(data, k); return n.carrier ? t(n.key, { carrier: nameOf(n.carrier) }) : (hasTranslation(`werkstatt.sure.dim.${k}`) ? t(`werkstatt.sure.dim.${k}`) : t('werkstatt.sure.dim.other', { key: k })); };
    const rows = dims.map(d => {
      const scale = d.dist === 'lognormal' ? 100 : 1;
      const own = st.sd?.[d.key];
      const unit = d.dist === 'lognormal' ? '%' : t(`werkstatt.sure.unit.${hasTranslation(`werkstatt.sure.unit.${d.unit}`) ? d.unit : 'other'}`, { v: '' }).trim();
      return `<tr><th scope="row"><label for="wk-sd-${d.key}">${esc(name(d.key))}</label></th>
        <td class="num"><span class="wk-input"><input class="input num" inputmode="decimal" id="wk-sd-${d.key}" data-sd="${d.key}" data-sd-scale="${scale}"${DEMO ? ' disabled' : ''} value="${own != null ? esc(formatForInput(own * scale)) : ''}"
          placeholder="${own != null ? '' : esc(formatForInput(Math.round(d.sd * scale * 100) / 100))}"><em>${esc(unit)}</em></span></td>
        <td>${own != null ? `${mark('entered')} <button type="button" class="btn btn--ghost btn--sm" data-sd-reset="${d.key}">${esc(t('werkstatt.values.back'))}</button>` : mark(W.ORIGINS.includes(d.origin?.origin) ? d.origin.origin : 'assumption')}</td></tr>`;
    }).join('');
    // mit eigenen Werten offen (nach der neuen Rechnung bleibt sie so stehen); in der Demo ohne Eingabe (nichts vorgerechnet)
    return foldHtml({ id: 'wk-sure-sd', level: 4, flat: true, title: t('werkstatt.sure.x.sdTitle'), data: { sure: 'sd' }, open: open ?? W.ownSdCount(st) > 0,
      body: `<p class="wk-sub">${esc(t('werkstatt.sure.x.sdLead'))}${DEMO ? ` ${esc(t('werkstatt.demoOnly'))}` : ''}</p><div class="table-wrap"><table class="table table--compact"><caption class="sr-only">${esc(t('werkstatt.sure.x.sdTitle'))}</caption>
        <thead><tr><th scope="col">${esc(t('werkstatt.sure.way.colDim'))}</th><th scope="col" class="num">${esc(t('werkstatt.sure.way.colSd'))}</th><th scope="col">${esc(t('werkstatt.sure.way.colFrom'))}</th></tr></thead><tbody>${rows}</tbody></table></div>` });
  }

  // ── Treppe ─────────────────────────────────────────────────────────
  function paintStairs() {
    const list = W.stairsView(R, st);
    const box = $('wk-stairs');
    const waiting = !search.data && !(search.stopped != null && st.custom);   // Stufe 3 wartet auf die erste Suche (oder sie ist abgebrochen, ohne eigene Wahl)
    const top = Math.max(1, ...list.map(s => Math.max(s.eur_month + (s.rate || 0), s.prev || 0)));
    box.style.setProperty('--n', String(list.length));
    box.innerHTML = list.map((s) => {
      const tag = s.stage ? 'button' : 'div';
      const h = (v) => (Math.max(0, v) / top * 100).toFixed(2);
      const label = s.stage ? t(`werkstatt.stage.${s.stage}`) : t('werkstatt.stage.reference');
      const wait = s.key === 'invested' && waiting;
      const sub = s.skip ? esc(t('werkstatt.stairs.skip'))
        : wait ? esc(t(waitingForSearch() ? 'werkstatt.stairs.waiting' : 'werkstatt.search.stopped'))
        : s.rate ? `<span class="wk-warn">${esc(t('werkstatt.stairs.rate', { amount: eur(s.rate) }))}</span>`
        : s.prev == null ? esc(t('werkstatt.stairs.today'))
        : s.less > 0 ? `<span class="wk-good">${esc(t('werkstatt.less', { amount: eur(s.less) }))}</span>${s.net > 0 ? ` <span class="wk-nb">${esc(t('werkstatt.stairs.for', { amount: eur(s.net) }))}</span>` : ''}`
        : s.less < 0 ? `<span class="wk-warn">${esc(t('werkstatt.more', { amount: eur(-s.less) }))}</span>` : esc(t('werkstatt.stairs.same'));
      const on = s.stage === st.stage;
      return `<${tag}${s.stage ? ` type="button" data-stage="${s.stage}"${on ? ' aria-current="step"' : ''}` : ''} class="wk-stair${s.stage ? '' : ' wk-stair--plain'}${on ? ' is-on' : ''}${s.skip ? ' wk-stair--skip' : ''}">
        <span class="wk-stair__amount"><b>${wait ? '–' : esc(eur(s.eur_month))}</b><small>${esc(t('werkstatt.perMonth'))}</small></span>
        <span class="wk-stair__well" aria-hidden="true"><span class="wk-stair__ghost" data-h="${h(s.prev || 0)}"></span><span class="wk-stair__rate wk-hatch--rate" data-h="${h(s.rate || 0)}"></span><span class="wk-stair__bar" data-h="${h(wait ? 0 : s.eur_month)}"></span></span>
        <span class="wk-stair__label">${s.stage ? `<span class="wk-badge">${s.stage}</span>` : ''}<span>${esc(label)}</span></span>
        <span class="wk-stair__sub">${sub}</span></${tag}>`;
    }).join('');
  }

  // ── Stufe 1: Heute ─────────────────────────────────────────────────
  function houseHtml() {
    const facts = W.houseFacts(settings);
    const missing = facts.filter(f => f.missing);
    const known = facts.filter(f => !f.missing).map(f => t(`werkstatt.house.${f.key}Is`, { value: f.key === 'baujahr' ? String(f.value) : fmt.int(f.value) }));
    const knownHtml = known.length ? `<p class="wk-origin">${esc(known.join(' · '))} ${mark('house')} <a href="#/household/building">${esc(t('werkstatt.house.change'))}</a></p>` : '';
    if (!missing.length) return knownHtml;
    // v3.15.0 (wkf) — dasselbe Raster wie die übrigen Formulare der Seite (Beschriftung | Feld | Herkunft), der Knopf unter den Feldern
    return `${knownHtml}<form class="wk-house" data-role="wk-house-form" novalidate>
      <p class="wk-sub">${esc(t('werkstatt.house.ask'))}</p>
      <div class="wk-form">${missing.map(f => rowHtml({ id: `wk-house-${f.key}`, label: esc(t(`werkstatt.house.${f.key}`)),
        field: `<span class="wk-input"><input class="input num" inputmode="numeric" id="wk-house-${f.key}" data-house="${f.key}"${f.key === 'wohnflaeche_m2' ? '' : ' maxlength="4"'}><em>${f.key === 'wohnflaeche_m2' ? 'm²' : ''}</em></span>`,
        aside: mark('open') })).join('')}
        ${rowHtml({ field: `<button type="submit" class="btn btn--sm">${esc(t('werkstatt.house.save'))}</button>`, cls: 'wk-row--act' })}</div></form>`;
  }
  /**
   * v3.15.0 (wkf) — eine Zeile im Raster `.wk-form` (Stufe 1) oder in einer Hebelkarte: Beschriftung, Feld, daneben bzw. darunter
   * Herkunft und Hinweise. Ein Raster je Block (werkstatt.css), damit alle Felder an derselben Kante beginnen.
   */
  function rowHtml({ id = '', label = '', field, aside = '', cls = '', attrs = '' }) {
    return `<div class="wk-row${cls ? ` ${cls}` : ''}"${attrs}>${label ? `<label class="wk-row__label"${id ? ` for="${id}"` : ''}>${label}</label>` : '<span class="wk-row__label"></span>'}
      <span class="wk-row__field">${field}</span>${aside ? `<span class="wk-row__aside">${aside}</span>` : ''}</div>`;
  }

  function stage1Html() {
    const v = W.todayView(R);
    if (!v) return `<section class="card wk-card"><p class="infobox infobox--info">${esc(t(`werkstatt.code.${W.codeKey(R?.reason_code || 'no_priced_meter')}`))}</p>${houseHtml()}</section>`;
    // v3.15.0 (skw, L-SK5) — ein Subzähler mit eigenem Vertrag: seine Menge steckt schon im Zähler davor („davon …“)
    const qtyOf = (c) => fmt.unit(c.qty, c.unit === 'm3' ? 'm³' : c.unit);
    const rows = v.rows.map(c => `<div><dt><i data-c="${esc(W.carrierUtility(R, c.key))}"></i>${esc(carrierName(c.key))}</dt>
      <dd class="wk-qty">${esc(c.behind ? t('werkstatt.today.qtyBehind', { qty: qtyOf(c), carrier: carrierName(c.behind) }) : t('werkstatt.today.qty', { qty: qtyOf(c) }))}</dd><dd class="wk-amt">${esc(eur(c.eur_month))}</dd></div>`).join('');
    const h = R.heating;
    const surf = R.values?.find(x => x.key === 'surface');
    const pressed = st.surface || null;
    const suggested = surf?.value || null;
    const surfNote = st.surface ? t(`werkstatt.surface.note.${st.surface}`)
      : surf?.suggested_from === 'house' ? t('werkstatt.surface.note.fromYear', { surface: t(`werkstatt.surface.${suggested}`) })
      : t('werkstatt.surface.note.cautious');
    const uncounted = (R.uncounted || []).length ? `<p class="wk-sub">${esc(tp('werkstatt.today.uncounted', R.uncounted.length, { count: R.uncounted.length }))}</p>` : '';
    return `<section class="card wk-card"><h3 class="wk-h">${esc(t('werkstatt.today.title'))}</h3>
        <p class="wk-lead"><b>${esc(eur(v.eur_month))}</b> ${esc(t('werkstatt.perMonth'))} <span class="wk-year">${esc(t('werkstatt.aboutYear', { amount: eurRound(v.eur_year) }))}</span></p>
        <div class="wk-split" aria-hidden="true">${v.rows.map(c => `<span data-c="${esc(W.carrierUtility(R, c.key))}" data-grow="${Math.max(0, c.eur_year || 0)}"></span>`).join('')}</div>
        <dl class="wk-rows">${rows}</dl>${uncounted}
        ${expertTodayHtml()}</section>
      <section class="card wk-card">${h ? `<h3 class="wk-h" id="wk-surface-h">${esc(t('werkstatt.surface.title'))}</h3>
        <p class="wk-sub">${esc(t('werkstatt.surface.lead'))}</p>
        <div class="wk-tiles wk-tiles--4" role="group" aria-labelledby="wk-surface-h">${W.SURFACES.map(k => `
          <button type="button" class="wk-tile wk-tile--pic" data-surface="${k}" aria-pressed="${pressed === k || (!pressed && suggested === k)}">${PIC[k]}<span>${esc(t(`werkstatt.surface.${k}`))}</span></button>`).join('')}</div>
        <p class="wk-origin">${esc(surfNote)} ${mark(st.surface ? 'entered' : (surf?.suggested_from === 'house' ? 'house' : 'assumption'))}</p>` : `<h3 class="wk-h">${esc(t('werkstatt.house.title'))}</h3>`}
        ${houseHtml()}</section>
      <div class="wk-next"><button type="button" class="btn btn--primary" data-go="2">${esc(t('werkstatt.next.2'))}</button></div>${reportHtml()}`;
  }

  /** Experte, Stufe 1: Heizlast, Umschaltpunkt, Heizkurve aus den Messungen, Grundlage der Tage, Zähler einzeln, Wetterjahr. */
  function expertTodayHtml() {
    const h = R.heating;
    // v3.15.0 (wkf) — nur Energien mit eigenem Zähler; die Einspeisung (alle Einspeisezähler zusammen) mit eigenem Satz (W.meterList)
    const ml = W.meterList(R);
    const meters = ml.meters.map(c => `<li>${esc(nameOf(c.utility))}${c.name ? `: ${esc(c.name)}` : ''}</li>`).join('')
      + (ml.feedIn ? `<li>${esc(nameOf('pv_einspeisung'))}: ${esc(t('werkstatt.x.metersFeedIn'))}</li>` : '');
    // v3.15.0 (wkf, L-WKF2) — der Name des Zählers wie in der Liste darüber, nie die Kennung; ohne Namen nur Energie und Grund
    const unc = W.uncountedList(R).map(c => `<li>${esc(nameOf(c.utility))}: ${c.name ? `${esc(c.name)} · ` : ''}${esc(t(`werkstatt.code.${c.reason}`))}</li>`).join('');
    const years = h?.days?.years || [];
    // v3.15.0 (skw, L-SK4) — das Haus, wie es ist: Heizlast, Wärme und Heizkurve ohne Hebel, die Arbeitszahl-Grenze mit den
    // heutigen Preisen (`break_even_cop_today`; `break_even_cop` rechnet nach dem Sparen, für den Umschaltpunkt in Stufe 3)
    const facts = h ? `<div class="wk-facts">
        <span><b>${esc(fmt.num(h.load_kw, 1))} kW</b>${esc(t('werkstatt.x.load', { t: fmt.num(h.design_c, 0) }))}</span>
        ${h.break_even_cop_today != null ? `<span><b>${esc(fmt.num(h.break_even_cop_today, 1))}</b>${esc(t('werkstatt.x.breakEven'))}</span>` : ''}
        <span><b>${esc(fmt.int(h.room_heat_kwh))} kWh</b>${esc(t('werkstatt.x.roomHeat'))}</span>
        <span><b>${esc(fmt.int(h.hot_water_kwh))} kWh</b>${esc(t('werkstatt.x.hotWater'))}</span></div>
      <p class="wk-sub">${esc(years.length ? t('werkstatt.x.days', { years: years.join(', ') }) : t('werkstatt.x.daysNone'))} ${esc(t('werkstatt.x.limit', { t: fmt.num(h.limit_c, 0) }))}</p>
      ${(h.curve || []).length ? foldHtml({ id: 'wk-curve', level: 4, flat: true, title: t('werkstatt.x.curve'), body: `<div class="table-wrap"><table class="table table--compact">
        <thead><tr><th scope="col">${esc(t('werkstatt.x.outside'))}</th><th scope="col" class="num">${esc(t('werkstatt.x.flow'))}</th><th scope="col" class="num">${esc(t('werkstatt.x.return'))}</th><th scope="col" class="num">${esc(t('werkstatt.x.cop'))}</th></tr></thead>
        <tbody>${h.curve.map(c => `<tr><th scope="row">${esc(fmt.num(c.t, 0))} °C</th><td class="num">${esc(fmt.num(c.flow, 1))} °C</td><td class="num">${esc(fmt.num(c.return, 1))} °C</td><td class="num">${esc(fmt.num(c.cop, 2))}</td></tr>`).join('')}</tbody></table></div>` }) : ''}` : '';
    // v3.15.0 (K3b, L-K3) — Wetter, Modell der Prognose und Kurve des Heizmodells (wie die Werkstatt je Zähler), Leistung der vorhandenen
    // Wärmepumpe; v3.15.0 (wkf) — alle in einem Raster (`.wk-form`): Beschriftung | Feld | Herkunft, jedes Feld an derselben Kante
    const pick = (id, label, select) => rowHtml({ id, label: esc(label), field: select });
    const form = [
      years.length ? pick('wk-x-year', t('werkstatt.x.weatherYear'), `<select class="select" id="wk-x-year" data-role="wk-year">
        <option value="">${esc(t('werkstatt.x.weatherNormal'))}</option>${years.map(y => `<option value="${y}"${st.winter === 'year' && st.year === y ? ' selected' : ''}>${y}</option>`).join('')}</select>`) : '',
      pick('wk-x-model', valueLabel('model'), `<select class="select" id="wk-x-model" data-pick="model">${W.MODELS.map(m =>
        `<option value="${m}"${(st.model || 'standard') === m ? ' selected' : ''}>${esc(t(`werkstatt.valueText.${m}`))}</option>`).join('')}</select>`),
      h ? pick('wk-x-regression', valueLabel('regression'), `<select class="select" id="wk-x-regression" data-pick="regression"><option value="">${esc(t('werkstatt.valueText.auto'))}</option>${W.REGRESSION_MODELS.map(m =>
        `<option value="${m}"${st.regression === m ? ' selected' : ''}>${esc(t(`forecast.models.${m}`))}</option>`).join('')}</select>`) : '',
      ...W.valueRows(R, st, { place: 'today' }).map(valueRowHtml)].join('');
    return `<div class="wk-x wk-deeper"><h4 class="wk-h4">${esc(t('werkstatt.x.todayTitle'))}</h4>${facts}
      <p class="wk-sub">${esc(t('werkstatt.x.meters'))}</p><ul class="wk-list">${meters}</ul>${unc ? `<p class="wk-sub">${esc(t('werkstatt.x.uncountedTitle'))}</p><ul class="wk-list">${unc}</ul>` : ''}
      <div class="wk-form">${form}</div></div>`;
  }

  // ── Stufe 2: Sofort sparen ─────────────────────────────────────────
  function leverText(l) {
    const v = st.saving[l.key];
    if (l.toggle) return t(v ? `werkstatt.lever.${l.key}.on` : `werkstatt.lever.${l.key}.off`);   // v3.15.0 (W4) — auch § 14a
    if (!v) return t('werkstatt.lever.same');
    return tp(`werkstatt.lever.${l.key}.value`, v, { count: fmt.num(v, v % 1 ? 1 : 0) });
  }
  /** Für keinen Vertrag liegt ein Angebot vor (jede Verbrauchsart des Hebels meldet `no_offers`). */
  const noOffers = () => { const cs = W.tariffCarriers(R); return st.saving.contract && cs.length > 0 && cs.every(c => (R.warnings || []).some(w => w.code === 'no_offers' && w.carrier === c)); };
  function stage2Html() {
    const levers = W.leversFor(R);
    const steps = W.stepsOf(R, 'saved');
    const missing = new Set((R.missing || []).map(m => m.key));
    const dryerV = W.valueRows(R, st, { all: true }).find(v => v.key === 'dryer_kwh_per_load');
    const html = levers.map(l => {
      const amt = steps[l.key]?.month ?? 0;
      const id = `wk-l-${l.key}`;
      // Ohne Angebot unter „Wechsel prüfen“ gibt es nichts zu nehmen: kein Häkchen, nur der Weg dorthin (Lead, Sichtung a)
      const noOffer = l.key === 'contract' && noOffers();
      const control = l.toggle
        ? (noOffer ? '' : `<label class="wk-switch"><input type="checkbox" id="${id}" data-lever="${l.key}"${st.saving[l.key] ? ' checked' : ''}> <span>${esc(t(`werkstatt.lever.${l.key}.take`))}</span></label>`)
        : `<input type="range" id="${id}" data-lever="${l.key}" min="${l.min}" max="${l.max}" step="${l.step}" value="${st.saving[l.key]}" aria-valuetext="${esc(leverText(l))}">`;
      const exact = l.toggle ? '' : `<label class="wk-x wk-exact"><span class="sr-only">${esc(t(`werkstatt.lever.${l.key}.title`))}</span><span class="wk-input"><input class="input num" inputmode="decimal" data-exact="${l.key}" value="${esc(formatForInput(st.saving[l.key]))}"></span></label>`;
      // v3.15.0 (wkf) — Strom des Trockners als Zeile wie der Wert darüber: Beschriftung links, Feld rechts (vorher ein Block darunter)
      const dryer = l.key === 'dryer' && dryerV && (missing.has('dryer_kwh_per_load') || dryerV.own) ? valueRowHtml(dryerV) : '';
      return `<div class="wk-lever" data-lever-card="${l.key}">
        <span class="wk-lever__ico">${icon(l.icon, { size: 22 })}</span>
        <${noOffer ? 'span' : 'label'} class="wk-lever__name"${noOffer ? '' : ` for="${id}"`}>${esc(t(`werkstatt.lever.${l.key}.title`))}<small>${esc(t(`werkstatt.lever.${l.key}.note`))}</small></${noOffer ? 'span' : 'label'}>
        <span class="wk-lever__amt">${numButton(amt, 'saved', l.key)}<small>${esc(t('werkstatt.perMonth'))}</small></span>
        ${control}
        ${noOffer ? '' : `<span class="wk-lever__val"><span data-val="${l.key}">${esc(leverText(l))}</span>${!l.toggle && st.saving[l.key] && st.saving[l.key] === l.start ? `<span class="wk-mark" data-suggest="${l.key}">${esc(t('werkstatt.lever.suggested'))}</span>` : ''}${exact}</span>`}
        ${noOffer ? `<p class="wk-lever__note">${rich('werkstatt.lever.contract.noOffer')}</p>` : ''}${dryer}
        <div class="wk-way wk-x" data-way="saved:${l.key}" hidden></div></div>`;
    }).join('');
    const lv = W.stairsView(R, st), today = lv.find(s => s.key === 'today'), saved = lv.find(s => s.key === 'saved');
    // v3.15.0 (skw, L-SK5) — aus den Jahresbeträgen (W.monthDelta), wie die Schritte darüber und die Treppe
    const less = today && saved ? -W.monthDelta(today.eur_year, saved.eur_year) : null;
    const lessYear = today && saved ? today.eur_year - saved.eur_year : null;
    return `<section class="card wk-card"><h3 class="wk-h">${esc(t('werkstatt.saving.title'))}</h3>
        <div class="wk-levers">${html}${moreLeversHtml(steps)}</div>
        ${expertSavingHtml()}
        <div class="wk-sum"><span>${esc(t('werkstatt.saving.sum'))}</span><span>${less == null ? '' : `<b class="${less > 0 ? 'wk-good' : ''}">${esc(less >= 0 ? t('werkstatt.lessMonth', { amount: eur(less) }) : t('werkstatt.moreMonth', { amount: eur(-less) }))}</b> <span class="wk-year">${esc(t('werkstatt.aboutYear', { amount: eurRound(lessYear) }))}</span>`}</span></div></section>
      <div class="wk-next"><button type="button" class="btn" data-act="zero">${esc(t('werkstatt.saving.zero'))}</button><button type="button" class="btn btn--primary" data-go="3">${esc(t('werkstatt.next.3'))}</button></div>${reportHtml()}`;
  }

  /**
   * v3.15.0 (K3b, Hebel aus K1-2) — Stufe 2, nur wo es passt: vorhandene Hybridheizung einstellen (`heating.existing`), Wärmepumpe
   * besser einstellen (Zähler der Wärmepumpe), Preis von Heizöl und Pellets (Heizung mit Lieferungen). Beträge aus den Schritten.
   */
  function moreLeversHtml(steps) {
    const out = [];
    const ex = R.heating?.existing;
    const amt = (k) => `<span class="wk-lever__amt">${numButton(steps[k]?.month ?? 0, 'saved', k)}<small>${esc(t('werkstatt.perMonth'))}</small></span>`;
    if (ex) out.push(`<div class="wk-lever" data-lever-card="hybrid"><span class="wk-lever__ico">${PIC.hybrid}</span>
      <label class="wk-lever__name" for="wk-l-hybrid">${esc(t('werkstatt.x.hybridSet.title'))}<small>${esc(t('werkstatt.x.hybridSet.note', { cop: fmt.num(ex.break_even_cop ?? 0, 1) }))}</small></label>
      ${amt('hybrid')}<label class="wk-switch"><input type="checkbox" id="wk-l-hybrid" data-more="hybrid"${st.hybridSet ? ' checked' : ''}> <span>${esc(t('werkstatt.x.hybridSet.take'))}</span></label>
      <div class="wk-way wk-x" data-way="saved:hybrid" hidden></div></div>`);
    if ((R.carriers || []).some(c => c.role === 'heat_pump')) {
      // v3.15.0 (wkf) — zwei Zeilen wie jeder Wert einer Hebelkarte: Beschriftung links, Zahlenfeld rechts (vorher zwei breite Felder)
      const f = (k) => rowHtml({ id: `wk-jaz-${k}`, label: esc(t(`werkstatt.x.hpJaz.${k}`)),
        field: `<span class="wk-input"><input class="input num" inputmode="decimal" id="wk-jaz-${k}" data-jaz="${k}" value="${st.hpJaz?.[k] != null ? esc(formatForInput(st.hpJaz[k])) : ''}"></span>` });
      out.push(`<div class="wk-lever" data-lever-card="hp_jaz"><span class="wk-lever__ico">${icon('waermepumpe', { size: 22 })}</span>
        <span class="wk-lever__name">${esc(t('werkstatt.x.hpJaz.title'))}<small>${esc(t('werkstatt.x.hpJaz.note'))}</small></span>
        ${amt('hp_jaz')}${f('from')}${f('to')}<div class="wk-way wk-x" data-way="saved:hp_jaz" hidden></div></div>`);
    }
    const fuel = W.valueRows(R, st, { place: 'saving' });
    if (fuel.length) out.push(`<div class="wk-lever wk-lever--fields" data-fuel><span class="wk-lever__ico">${icon('art-waerme', { size: 22 })}</span>
      <span class="wk-lever__name">${esc(t('werkstatt.x.fuel.title'))}<small>${esc(t('werkstatt.x.fuel.note'))}</small></span>
      ${fuel.map(valueRowHtml).join('')}</div>`);
    return out.join('');
  }

  /** Experte, Stufe 2: eigene Maßnahmen, Preis von Hand je Vertrag. */
  function expertSavingHtml() {
    const ms = st.measures.map((m, i) => `<div class="wk-measure" data-measure="${i}">
        <label class="wk-field"><span>${esc(t('werkstatt.x.measureName'))}</span><input class="input" maxlength="80" data-m="label" value="${esc(m.label || '')}"></label>
        ${['heat_pct', 'base_pct', 'power_pct'].map(f => `<label class="wk-field"><span>${esc(t(`werkstatt.x.measure.${f}`))}</span><span class="wk-input"><input class="input num" inputmode="decimal" data-m="${f}" value="${m[f] ? esc(formatForInput(m[f])) : ''}"><em>%</em></span></label>`).join('')}
        <button type="button" class="btn btn--ghost btn--sm" data-act="measure-drop" data-i="${i}" aria-label="${esc(t('werkstatt.x.measureDrop'))}">${icon('kreuz', { size: 16 })}</button></div>`).join('');
    // v3.15.0 (wkf) — „Preis von Hand“ als Raster mit festen Spalten (Art | Angebot | Arbeitspreis | Grundpreis): Ohne Angebot bleibt
    // die Zelle leer, die Spalten fluchten. Breit steht die Beschriftung einmal im Kopf, am Handy je Feld (ein Block je Art).
    const anyOffer = W.tariffCarriers(R).some(u => (offersBy[u] || []).length);
    // v3.15.1 (#146) — leer bleibt der Grundpreis wie heute: der heutige steht blass im Feld
    const baseNow = (u) => (R.carriers || []).find(c => c.key === u)?.base_eur_month ?? null;
    const cell = (label, control) => `<label class="wk-field wk-price__cell"><span class="wk-price__label">${esc(label)}</span>${control}</label>`;
    const prices = W.tariffCarriers(R).map(u => {
      const p = st.prices[u] || {};
      // v3.15.0 (K3b) — ein bestimmtes Angebot aus „Wechsel prüfen“ statt des günstigsten (gilt mit dem Hebel „Vertrag“)
      const list = offersBy[u] || [];
      const offer = list.length ? cell(t('werkstatt.x.offer.label'), `<select class="select" data-pick="offer" data-u="${u}">
        <option value="">${esc(t('werkstatt.x.offer.cheapest'))}</option>${list.map(o => `<option value="${esc(o.id)}"${String(st.offers?.[u] ?? '') === String(o.id) ? ' selected' : ''}>${esc(o.label)}</option>`).join('')}</select>`)
        : '<span class="wk-price__cell wk-price__cell--none"></span>';
      return `<div class="wk-price" data-price="${u}"><span class="wk-price__name">${esc(nameOf(u))}</span>${offer}
        ${cell(t('werkstatt.x.priceWork'), `<span class="wk-input"><input class="input num" inputmode="decimal" data-p="working_price_ct" value="${p.working_price_ct != null ? esc(formatForInput(p.working_price_ct)) : ''}"><em>${esc(`${getCurrencyMinor()}/kWh`)}</em></span>`)}
        ${cell(t('werkstatt.x.priceBase'), `<span class="wk-input"><input class="input num" inputmode="decimal" data-p="base_eur_month" value="${p.base_eur_month != null ? esc(formatForInput(p.base_eur_month)) : ''}"${baseNow(u) != null ? ` placeholder="${esc(formatForInput(baseNow(u)))}"` : ''}><em>${esc(t('werkstatt.unit.eurMonth'))}</em></span>`)}</div>`;
    }).join('');
    const head = `<div class="wk-price wk-price--head" aria-hidden="true"><span></span><span>${anyOffer ? esc(t('werkstatt.x.offer.label')) : ''}</span><span>${esc(t('werkstatt.x.priceWork'))}</span><span>${esc(t('werkstatt.x.priceBase'))}</span></div>`;
    return `<div class="wk-x wk-deeper">
      <h4 class="wk-h4">${esc(t('werkstatt.x.measures'))}</h4><p class="wk-sub">${esc(t('werkstatt.x.measuresLead'))}</p>${ms}
      ${st.measures.length < 5 ? `<button type="button" class="btn btn--ghost btn--sm" data-act="measure-add">${icon('plus', { size: 16 })} ${esc(t('werkstatt.x.measureAdd'))}</button>` : ''}
      ${prices ? `<h4 class="wk-h4">${esc(t('werkstatt.x.prices'))}</h4><p class="wk-sub">${esc(t('werkstatt.x.pricesLead'))}</p><div class="wk-prices-own">${head}${prices}</div>` : ''}</div>`;
  }

  /** Ein Betrag, der in der Expertenansicht seinen Rechenweg zeigt (Konzept 9: Zahl antippen). */
  function numButton(amount, forStage, key) {
    const cls = amount > 0 ? 'wk-good' : amount < 0 ? 'wk-warn' : '';
    const text = esc(eur(amount));
    return W.stepOf(R, forStage, key)
      ? `<b class="${cls} wk-num-plain">${text}</b><button type="button" class="wk-num wk-x ${cls}" data-way-for="${forStage}:${key}" aria-expanded="false"><b>${text}</b><span class="sr-only"> ${esc(t('werkstatt.x.way'))}</span></button>`
      : `<b class="${cls}">${text}</b>`;
  }
  function wayHtml(forStage, key) {
    const s = W.stepOf(R, forStage, key);
    if (!s) return '';
    const lines = s.lines.map(l => `<tr><th scope="row">${esc(carrierName(l.carrier))}</th>
      <td class="num">${esc(fmt.num(l.qty_before, 0))} → ${esc(fmt.num(l.qty_after, 0))}</td>
      <td class="num">${l.ct_after == null ? '–' : `${esc(fmt.num(Math.abs(l.ct_before ?? l.ct_after), 2))} → ${esc(fmt.num(Math.abs(l.ct_after), 2))}`}</td>
      <td class="num">${esc(fmt.eur(l.fixed_after))}</td><td class="num">${esc(fmt.eur(l.eur_before))} → ${esc(fmt.eur(l.eur_after))}</td></tr>`).join('');
    return `<div class="table-wrap"><table class="table table--compact"><caption class="sr-only">${esc(t('werkstatt.x.way'))}</caption>
      <thead><tr><th scope="col">${esc(t('werkstatt.x.wayCarrier'))}</th><th scope="col" class="num">${esc(t('werkstatt.x.wayQty'))}</th><th scope="col" class="num">${esc(t('werkstatt.x.wayPrice'))}</th><th scope="col" class="num">${esc(t('werkstatt.x.wayBase'))}</th><th scope="col" class="num">${esc(t('werkstatt.x.wayEur'))}</th></tr></thead>
      <tbody>${lines}</tbody></table></div>${p14aWayHtml(s.values)}${s.result != null ? `<p class="wk-sub">${esc(t('werkstatt.x.wayResult', { amount: fmt.eur(s.result) }))}</p>` : ''}`;
  }

  // ── Stufe 3: Investieren ───────────────────────────────────────────
  const hasPv = () => (R?.carriers || []).some(c => c.key === 'pv_einspeisung');
  const slider = (key, label, min, max, step, value, shown) => `<label class="wk-slide"><span class="wk-slide__top"><span>${esc(label)}</span><b data-out="${key}">${esc(shown)}</b></span>
    <input type="range" data-num="${key}" min="${min}" max="${max}" step="${step}" value="${value}" aria-valuetext="${esc(shown)}"></label>`;
  // Einheiten der Antwort für die Anzeige; die Währung aus dem Länderprofil (nie ein festes Zeichen)
  const unitText = (u) => { const c = getCurrencySymbol(), m = getCurrencyMinor(); return ({ EUR: c, 'EUR/kWp': `${c}/kWp`, 'EUR/kWh': `${c}/kWh`, 'ct/kWh': `${m}/kWh`, 'EUR/Monat': t('werkstatt.unit.eurMonth'), years: t('werkstatt.unit.years'), factor: '',
    // v3.15.0 (K3b) — Einheiten der Hebel aus K1-2 und des Experten (dieselben Texte wie der Bericht)
    'EUR/l': `${c}/l`, 'EUR/kg': `${c}/kg`, 'EUR/year': t('werkstatt.report.unitEurYear'), '%/year': t('werkstatt.report.unitPctYear'), 'km/year': t('werkstatt.report.unitKmYear'),
    // v3.15.0 (co2w) — CO₂-Preis je Tonne und ein Jahr (ohne Einheit)
    'EUR/t': `${c}/t`, year: '' }[u] ?? (u || '')); };

  function frameHtml() {
    const m = st.money;
    const heatOk = !!R.heating;
    const tiles = W.TECH.filter(k => heatOk || !W.HEAT_TECH.includes(k)).map(k => {
      const no = (k === 'battery' && !st.allow.pv && !hasPv()) || (k === 'surface' && (R.heating?.surface || 'old') !== 'old');
      return `<button type="button" class="wk-tile" data-tech="${k}" aria-pressed="${!no && !!st.allow[k]}"${no ? ' disabled' : ''}>${techIcon(k)}<span>${esc(t(`werkstatt.tech.${k}`))}</span></button>`;
    }).join('');
    const rows = W.valueRows(R, st, { tech: new Set([...Object.keys(st.allow).filter(k => st.allow[k]), ...(st.boilerDue ? ['heating'] : [])]) });
    const open = W.missingCount(rows);
    return `<section class="card wk-card"><h3 class="wk-h">${esc(t(st.tenant ? 'werkstatt.frame.tenantTitle' : 'werkstatt.frame.title'))}</h3>
      <div class="wk-frame">
        <div><h4 class="wk-h4" id="wk-cap-basis">${esc(t('werkstatt.frame.basis'))}</h4>${seg('basis', [['saved', t('werkstatt.frame.withSaving')], ['today', t('werkstatt.frame.withoutSaving')]], st.basis, 'wk-cap-basis')}</div>
        ${st.tenant ? '' : `<div><h4 class="wk-h4" id="wk-cap-mode">${esc(t('werkstatt.frame.mode'))}</h4>${seg('mode', W.MONEY_MODES.map(k => [k, t(`werkstatt.frame.${k}`)]), m.mode, 'wk-cap-mode')}</div>
        ${slider('budget', t('werkstatt.frame.budget'), W.LIMITS.budget_eur.min, W.LIMITS.budget_eur.max, W.LIMITS.budget_eur.step, st.budget, eur(st.budget))}
        ${m.mode === 'mix' ? slider('own', t('werkstatt.frame.ownPart'), W.LIMITS.own_eur.min, Math.max(1000, st.budget), W.LIMITS.own_eur.step, m.own_eur ?? 0, eur(m.own_eur ?? 0)) : '<div></div>'}
        ${heatOk ? `<div class="wk-wide"><h4 class="wk-h4" id="wk-cap-due">${esc(t('werkstatt.frame.boilerDue'))}</h4>${seg('due', [['false', t('werkstatt.no')], ['true', t('werkstatt.yes')]], st.boilerDue, 'wk-cap-due')}</div>` : ''}`}
      </div>
      ${st.tenant ? `<p class="wk-sub wk-sub--gap">${esc(t('werkstatt.frame.tenantLead'))}</p>` : `
      <h4 class="wk-h4 wk-h4--gap" id="wk-cap-tech">${esc(t('werkstatt.frame.what'))}</h4>
      <div class="wk-tiles wk-tiles--tech" role="group" aria-labelledby="wk-cap-tech">${tiles}</div>
      ${st.allow.ev ? `<div class="wk-ev">${slider('ev-km', t('werkstatt.frame.evKm'), 1000, 40000, 1000, st.ev.km, `${fmt.int(st.ev.km)} km`)}</div>` : ''}
      ${frameExpertHtml()}`}
      ${foldHtml({ id: 'wk-values', level: 4, flat: true, title: open ? tp('werkstatt.values.titleOpen', open, { count: open }) : t('werkstatt.values.title'), body: `<div class="wk-values">${rows.map(valueFieldHtml).join('') || `<p class="wk-sub">${esc(t('werkstatt.values.none'))}</p>`}</div>
        <div class="wk-x">${moneyHtml()}${allValuesHtml()}${st.tenant ? '' : p14aExpertHtml(R, st, { pv: hasPv() || !!st.allow.pv })}</div>` })}</section>`;
  }

  /**
   * v3.15.0 (K3b, L-K3b) — Experte, Rahmen der Stufe 3: Betrieb des Hybrids („so oft wie möglich“), Smart Meter einer neuen PV
   * (E72), E-Auto mit Verbrauch, Ladezeit, gespartem Kraftstoff und Anschaffung.
   */
  function frameExpertHtml() {
    const parts = [];
    if (R.heating && st.allow.hybrid) parts.push(`<div><h4 class="wk-h4" id="wk-cap-hmode">${esc(t('werkstatt.x.hybridMode'))}</h4>${seg('hmode', W.HYBRID_MODES.map(k => [k, t(`werkstatt.techValue.hybrid.${k}`)]), st.hybridMode, 'wk-cap-hmode')}</div>`);
    if (st.allow.pv && feedInCap) parts.push(`<div><h4 class="wk-h4" id="wk-cap-smart">${esc(t('werkstatt.x.smartMeter.label'))}</h4>${seg('smart', W.SMART_METER.map(k => [k, t(`werkstatt.x.smartMeter.${k}`)]), st.smartMeter || 'open', 'wk-cap-smart')}
      <small class="wk-note">${esc(t('werkstatt.x.smartMeter.note'))}</small></div>`);
    if (st.allow.ev) {
      const ev = R.ev;
      const num = (k, v, unit) => `<label class="wk-field"><span>${esc(t(`werkstatt.x.ev.${k}`))}</span><span class="wk-input"><input class="input num" inputmode="decimal" data-ev="${k}" value="${v != null ? esc(formatForInput(v)) : ''}"><em>${esc(unit)}</em></span></label>`;
      const res = ev ? [ev.kwh != null ? t('werkstatt.x.ev.kwh', { kwh: fmt.int(ev.kwh), eur: eur(Math.round(ev.eur_year ?? 0)) }) : '',
        ev.net_eur_year != null ? t('werkstatt.x.ev.net', { amount: eur(Math.round(ev.net_eur_year)) }) : '',
        ev.paid_years != null ? t('werkstatt.x.ev.paid', { time: paidText({ state: 'years', years: ev.paid_years, months: ev.paid_rest_months || 0 }) }) : '',
        ev.reason_code ? t(`werkstatt.code.${W.codeKey(ev.reason_code)}`, { carrier: '', n: '', lever: '', code: ev.reason_code }) : ''].filter(Boolean).join(' ') : '';
      parts.push(`<div class="wk-wide"><h4 class="wk-h4" id="wk-cap-ev">${esc(t('werkstatt.x.ev.title'))}</h4><div class="wk-inline">
        ${num('per100', st.ev.kwh_per_100km, 'kWh')}${num('fuel', st.evMore?.fuel, unitText('EUR/year'))}${num('invest', st.evMore?.invest, unitText('EUR'))}</div>
        <span class="wk-cap" id="wk-cap-charging">${esc(t('werkstatt.x.ev.charging'))}</span>${seg('charging', W.EV_CHARGING.map(k => [k, t(`werkstatt.x.ev.at.${k}`)]), st.evMore?.charging || 'night', 'wk-cap-charging')}
        ${res ? `<p class="wk-sub">${esc(res)}</p>` : ''}</div>`);
    }
    return parts.length ? `<div class="wk-x wk-frame wk-frame--x">${parts.join('')}</div>` : '';
  }

  /** v3.15.0 (K3b) — Experte: Geld über die Jahre (Preisentwicklung, Wartung, Abzinsung, Ersatz des Speichers). */
  function moneyHtml() {
    if (st.tenant) return '';
    const rows = W.valueRows(R, st, { place: 'money' });
    const own = st.replaceOwn || {};
    const f = (k, v, unit) => `<label class="wk-field"><span>${esc(t(`werkstatt.x.money.${k}`))}</span><span class="wk-input"><input class="input num" inputmode="decimal" data-money="${k}" value="${v != null ? esc(formatForInput(v)) : ''}"><em>${esc(unit)}</em></span></label>`;
    // v3.15.0 (wkf) — die Abzinsung mit denselben vier Zellen wie jeder Wert im Raster (Beschriftung, Feld, Herkunft, Hinweis)
    const discount = `<div class="wk-value" data-value="discount"><label class="wk-field__label" for="wk-money-discount">${esc(t('werkstatt.x.money.discount'))}</label>
      <span class="wk-input"><input class="input num" inputmode="decimal" id="wk-money-discount" data-money="discount" value="${st.discount != null ? esc(formatForInput(st.discount)) : ''}"><em>%</em></span>
      <span class="wk-origin"></span><div class="wk-value__notes"><small class="wk-note">${esc(t('werkstatt.x.money.discountNote'))}</small></div></div>`;
    return `<h4 class="wk-h4">${esc(t('werkstatt.x.money.title'))}</h4><p class="wk-sub">${esc(t('werkstatt.x.money.lead'))}</p>
      <div class="wk-values">${rows.map(valueFieldHtml).join('')}${discount}</div>
      <span class="wk-cap" id="wk-cap-replace">${esc(t('werkstatt.x.money.replace'))}</span>${seg('replace', W.REPLACEMENTS.map(k => [k, t(`werkstatt.x.money.replaceAs.${k}`)]), st.replace || 'default', 'wk-cap-replace')}
      ${st.replace === 'own' ? `<div class="wk-inline">${f('replaceYears', own.years, t('werkstatt.unit.years'))}${f('replaceEur', own.eur, unitText('EUR'))}</div>` : ''}`;
  }

  /**
   * Ein Wert mit Herkunft: Feld, Einheit, Marke; ein eigener Wert hat „zurück“, ein Richtwert seine Spanne. v3.15.0 (wkf) — in Teilen,
   * damit derselbe Wert im Raster `.wk-values` (vier Zellen, Subgrid) und als Zeile (Hebelkarte, Experte Stufe 1) gleich aussieht.
   */
  function valueParts(v) {
    const id = `wk-v-${v.key}`;
    const shown = v.shown == null ? '' : formatForInput(v.shown);
    const span = v.low != null && v.high != null ? `<small class="wk-span">${esc(t('werkstatt.values.span', { low: fmt.dec(v.low, 2), high: fmt.dec(v.high, 2), unit: unitText(v.unit) }))}</small>` : '';
    return {
      id, cls: `wk-value${v.origin === 'open' && !v.optional ? ' is-open' : ''}`, label: esc(valueLabel(v.key)),
      // v3.15.0 (wkf, E109 F1 A) — ein offener Wert ohne Platzhalter „fehlt“/„leer“: Das sagen Plakette und Satz darunter schon;
      // ein Richtwert als Vorschlag eines Hebels (Pellets) bleibt als Platzhalter
      input: `<span class="wk-input"><input class="input num" inputmode="decimal" id="${id}" data-entered="${esc(v.key)}" value="${esc(shown)}"${v.origin !== 'open' && v.lever && !v.own && v.suggested != null ? ` placeholder="${esc(formatForInput(v.suggested))}"` : ''}><em>${esc(unitText(v.unit))}</em></span>`,
      origin: `<span class="wk-origin">${mark(v.origin === 'open' && v.optional ? 'optional' : v.origin, v)}${v.own ? ` <button type="button" class="btn btn--ghost btn--sm" data-reset="${esc(v.key)}">${esc(t(v.suggested != null ? 'werkstatt.values.back' : 'werkstatt.values.clear'))}</button>` : ''}</span>`,
      notes: `${span}${v.origin === 'open' && !v.lever ? `<small class="wk-missing">${esc(t(v.optional ? `werkstatt.values.optional.${v.key}` : (v.offer ? 'werkstatt.values.missing' : 'werkstatt.values.missingValue'), v.assumed ? { year: v.assumed.year, eur: fmt.num(v.assumed.eur, Number.isInteger(v.assumed.eur) ? 0 : 2), cur: getCurrencySymbol() } : {}))}</small>` : ''}${noteHtml(v)}${settingHtml(v)}`,
    };
  }
  /** Im Raster `.wk-values`: immer vier Zellen (Beschriftung, Feld, Herkunft, Hinweise), die Felder einer Reihe auf einer Linie. */
  function valueFieldHtml(v) {
    const p = valueParts(v);
    return `<div class="${p.cls}" data-value="${esc(v.key)}"><label class="wk-field__label" for="${p.id}">${p.label}</label>
      ${p.input}${p.origin}<div class="wk-value__notes">${p.notes}</div></div>`;
  }
  /** Als Zeile (Hebelkarte, Experte Stufe 1): Beschriftung, Feld, dann Herkunft und Hinweise (`rowHtml`). */
  function valueRowHtml(v) {
    const p = valueParts(v);
    return rowHtml({ id: p.id, label: p.label, field: p.input, aside: `${p.origin}${p.notes ? `<span class="wk-value__notes">${p.notes}</span>` : ''}`,
      cls: p.cls, attrs: ` data-value="${esc(v.key)}"` });
  }
  /** v3.15.0 (co2w, E90) — ein Wert, den die Einstellungen dauerhaft setzen (CO₂-Preis ab einem Jahr): der Weg dorthin, einmal. */
  const settingHtml = (v) => (v.key === 'co2_scenario_eur_t' && W.VALUE_SETTING[v.key]
    ? `<small class="wk-note"><a href="#/settings/calculation?field=${esc(W.VALUE_SETTING[v.key])}">${esc(t('werkstatt.x.money.co2Settings'))}</a></small>` : '');
  /** v3.15.0 (K3b, F9 aus K2) — warum ein Wert fehlt (`detail.reason_code`) und wo man ihn findet (`hint`). */
  // v3.15.0 (eeg2) — Vergütung neuer PV: der Monat der Inbetriebnahme, ab dem der vorgeschlagene Satz gilt
  // v3.15.1 (#144) — Förderung: wofür sie zählt (dieselbe Regel in Suche und Stufe 3, ScenarioStages::fundable)
  const noteText = (v) => [v.reason ? t(`werkstatt.code.${v.reason}`, { carrier: '', n: '', lever: '', code: v.reason }) : '', v.hint ? t(`werkstatt.hint.${v.hint}`) : '',
    v.key === 'subsidy_eur' ? t('werkstatt.values.subsidyFor') : '',
    v.commissioned && !v.own ? t('werkstatt.values.fromCommissioning', { month: fmt.month(v.commissioned) }) : ''].filter(Boolean).join(' ');
  const noteHtml = (v) => { const s = noteText(v); return s ? `<small class="wk-note" data-note="${esc(v.key)}">${esc(s)}</small>` : ''; };

  /** Experte: die Annahmen der Rechnung mit Herkunft, auch die ohne Feld. */
  function allValuesHtml() {
    const rows = W.valueRows(R, st, { all: true }).filter(v => !v.editable);
    if (!rows.length) return '';
    // v3.15.0 (wkf) — ein Wert je Energie („1 Grad weniger“) nennt seine Energie, sonst stand derselbe Name fünfmal da
    const name = (v) => (v.carrier && hasTranslation(`werkstatt.value.${v.key}Of`) ? t(`werkstatt.value.${v.key}Of`, { carrier: carrierName(v.carrier) }) : valueLabel(v.key));
    // v3.15.0 (wkf, E109 F2 A) — eigener Aufklapper wie „Daten als Tabelle“: zu beim ersten Aufruf, rechts die Zahl; auf oder zu
    // bleibt beim Neuzeichnen (swap)
    return foldHtml({ id: 'wk-assumptions', level: 5, flat: true, cls: 'wk-assumptions', title: t('werkstatt.x.assumptions'),
      count: tp('werkstatt.x.assumptionsCount', rows.length, { count: fmt.int(rows.length) }),
      body: `<div class="table-wrap"><table class="table table--compact"><caption class="sr-only">${esc(t('werkstatt.x.assumptions'))}</caption><tbody>${rows.map(v => `<tr><th scope="row">${esc(name(v))}</th>
      <td class="num">${v.shown != null ? esc(`${fmt.dec(v.shown, 2)} ${unitText(v.unit)}`.trim()) : v.text ? esc(t(`werkstatt.valueText.${v.text}`)) : '–'}</td><td>${mark(v.origin, v)}${noteHtml(v)}</td></tr>`).join('')}</tbody></table></div>` });
  }

  function proposalsHtml() {
    if (!search.data && !waitingForSearch()) return `<section class="card wk-card"><h3 class="wk-h">${esc(t('werkstatt.proposals.title'))}</h3>
      <p class="wk-sub">${esc(t('werkstatt.search.stopped'))}</p><div class="wk-next wk-next--in"><button type="button" class="btn" data-act="search-again">${esc(t('app.retry'))}</button></div></section>`;
    if (!search.data) return `<section class="card wk-card"><h3 class="wk-h">${esc(t('werkstatt.proposals.title'))}</h3><p class="wk-sub">${esc(t('werkstatt.proposals.waiting'))}</p></section>`;
    const pv = W.proposalsView(search.data);
    const chosen = W.currentChoice(st, search.data);
    const horizon = R.money?.horizon_years ?? 20;
    const cards = pv.cards.map(c => {
      const on = !st.custom && W.sameChoice(c.choice, chosen);
      const tag = c.tags.map(g => esc(t(`werkstatt.proposals.tag.${g}`))).join('<br>');
      return `<button type="button" class="wk-pick" data-pick="${c.tags[0]}" aria-pressed="${on}">
        <span class="wk-pick__tag">${tag}</span>
        <span class="wk-pick__tech">${c.tech.map(x => `<span>${techIcon(x.key)}${esc(techText(x))}</span>`).join('')}</span>
        <span class="wk-pick__amt"><b>${esc(eur(c.during))}</b> ${esc(t('werkstatt.perMonth'))}${c.rate ? `<small>${esc(t('werkstatt.proposals.withRate', { amount: eur(c.rate) }))}</small>` : ''}</span>
        <span class="wk-pick__rows"><span>${esc(t('werkstatt.proposals.net'))}</span><b>${esc(eur(c.net))}</b><span>${esc(t('werkstatt.proposals.paid'))}</span><b>${esc(paidValue(c.paid))}</b>
          <span>${esc(t('werkstatt.proposals.plus', { years: horizon }))}</span><b class="${c.plus > 0 ? 'wk-good' : 'wk-warn'}">${esc(eur(c.plus))}</b></span></button>`;
    }).join('');
    // nicht gewählt, Miete oder ein Haus ohne Brennstoff (dann gibt es die Kachel gar nicht): kein Grund zu nennen
    const excl = pv.excluded.filter(x => !['not_allowed', 'tenant', 'no_fuel_heating'].includes(x.reason_code));
    const exclHtml = excl.length ? `<ul class="wk-list wk-excl">${excl.map(x => `<li>${esc(t(`werkstatt.tech.${x.key}`))}: ${esc(t(`werkstatt.code.${W.codeKey(x.reason_code)}`))}</li>`).join('')}</ul>` : '';
    const noHeat = pv.cards.length && !pv.cards.some(c => c.choice.heating !== 'stay') && (st.allow.heat_pump || st.allow.hybrid) && R.heating;
    const n = pv.cards.length;
    return `<section class="card wk-card"><h3 class="wk-h">${esc(n ? tp('werkstatt.proposals.count', n, { count: n }) : t('werkstatt.proposals.title'))}</h3>
      ${n ? `<p class="wk-sub">${esc(t('werkstatt.proposals.lead', { evaluated: fmt.int(pv.evaluated), within: fmt.int(pv.within) }))}</p><div class="wk-picks" data-n="${n}">${cards}</div>${noHeat ? whyNoHeatHtml(pv.cards[0]) : ''}`
        : `<p class="wk-sub">${esc(t(`werkstatt.code.${W.codeKey(pv.state)}`))}</p>`}
      ${exclHtml}${expertWhyHtml(pv, horizon)}</section>`;
  }
  function techText(x) {
    if (x.key === 'pv') return t('werkstatt.techValue.pv', { kwp: fmt.num(x.value, x.value % 1 ? 1 : 0) });
    if (x.key === 'battery') return t('werkstatt.techValue.battery', { kwh: fmt.num(x.value, x.value % 1 ? 1 : 0) });
    if (x.key === 'surface') return t(`werkstatt.techValue.surface.${x.value === 'floor' ? 'floor' : 'large'}`);
    if (x.key === 'hybrid') return t(`werkstatt.techValue.hybrid.${x.mode === 'max' ? 'max' : 'cheapest'}`);
    return t(`werkstatt.techValue.${x.key}`);
  }
  /** Eine Dauer allein („13 Jahre und 4 Monate“), etwa neben „Auffüllen“; paidText ist die Form nach „nach“. */
  function durationText(p) {
    const y = tp('werkstatt.paid.yearsN', p.years, { count: p.years });
    return p.months ? t('werkstatt.paid.yearsMonths', { a: y, b: tp('werkstatt.paid.monthsN', p.months, { count: p.months }) }) : y;
  }
  function paidText(p) {
    if (p.state === 'years') return p.months ? t('werkstatt.paid.yearsMonths', { a: tp('werkstatt.paid.years', p.years, { count: p.years }), b: tp('werkstatt.paid.months', p.months, { count: p.months }) }) : tp('werkstatt.paid.years', p.years, { count: p.years });
    return t(`werkstatt.paid.${p.state}`, { years: p.horizon ?? 20 });
  }
  /**
   * v3.15.0 (K3b) — der Wert neben „Bezahlt“ (Karten, Vergleich): „nach 13 Jahren“; ab dem ersten Monat bezahlt (Kredit ohne Erspartes)
   * nie „sofort“, sondern „ab dem ersten Monat günstiger“. Dieselbe Regel im Bericht (WorkshopReportModel::paidValue).
   */
  const paidValue = (p) => t(W.paidValueKey(p), { time: p.state === 'years' ? paidText(p) : '', years: p.horizon ?? 20 });
  /** „Warum ist keine Wärmepumpe dabei?“ aus `why[]` des ersten Vorschlags (Gruppe Heizung). */
  function whyNoHeatHtml(card) {
    const w = (card.why || []).filter(x => x.group === 'heating' && x.criterion === card.tags[0] && ['heat_pump', 'hybrid'].includes(x.other?.heating));
    if (!w.length) return '';
    const items = w.map(x => t(`werkstatt.why.${W.WHY_CODES.has(x.reason_code) ? x.reason_code : 'other'}`, { heating: t(`werkstatt.tech.${x.other.heating}`), amount: eur(x.net_eur) }));
    return `<p class="wk-why">${icon('waermepumpe', { size: 22 })}<span><b>${esc(t('werkstatt.why.title'))}</b> ${esc(items.join(' '))}</span></p>`;
  }
  /** Experte: warum andere ausschieden, je Vorschlag und Gruppe. */
  function expertWhyHtml(pv, horizon) {
    const rows = pv.cards.flatMap(c => (c.why || []).filter(x => x.criterion === c.tags[0]).map(x => `<tr><th scope="row">${esc(t(`werkstatt.proposals.tag.${x.criterion}`))}</th>
      <td>${esc(W.techList(x.other).map(techText).join(', ') || t('werkstatt.techValue.stay'))}</td><td>${esc(t(`werkstatt.why.short.${W.WHY_CODES.has(x.reason_code) ? x.reason_code : 'other'}`))}</td><td class="num">${esc(eur(x.plus_eur))}</td></tr>`)).join('');
    return rows ? `<div class="wk-x">${foldHtml({ id: 'wk-why', level: 4, flat: true, title: t('werkstatt.x.whyTitle'), body: `<div class="table-wrap"><table class="table table--compact">
      <thead><tr><th scope="col">${esc(t('werkstatt.x.whyFor'))}</th><th scope="col">${esc(t('werkstatt.x.whyOther'))}</th><th scope="col">${esc(t('werkstatt.x.whyReason'))}</th><th scope="col" class="num">${esc(t('werkstatt.proposals.plus', { years: horizon }))}</th></tr></thead>
      <tbody>${rows}</tbody></table></div>` })}</div>` : '';
  }

  /** „Selbst daran drehen“: zugeklappt (Konzept 11.1), die eigene Kombination. */
  function tuneHtml() {
    const c = W.currentChoice(st, search.data) || { heating: 'stay' };
    if (st.tenant) return foldHtml({ id: 'wk-tune', level: 3, title: t('werkstatt.tune.plugTitle'), open: true,
      body: `<div id="wk-cap-plug" class="sr-only">${esc(t('werkstatt.tech.plug'))}</div>${seg('plug', [['true', t('werkstatt.tune.with')], ['false', t('werkstatt.tune.without')]], !!c.plug, 'wk-cap-plug')}` });
    const heats = W.HEATINGS.filter(k => k === 'stay' || (R.heating && st.allow[k]));
    // v3.15.0 (K3b) — „Dach dämmen“ geht mit eigenem Anteil oder mit dem Vorschlag der Dämmung (K2), sonst steht der Satz da
    const roofKnown = st.entered.roof_heat_pct != null || typeof R.values?.find(v => v.key === 'roof_heat_pct')?.value === 'number';
    // v3.15.0 (wkf, E109 F3 A) — warum eine Kachel aus ist, steht direkt darunter (vorher stand der Satz zum Dach unter den Reglern,
    // zu den Heizkörpern gar keiner); die Kachel verweist darauf (aria-describedby)
    const surfTile = !!R.heating && (R.heating.surface || 'old') === 'old';
    const surfOff = surfTile && (c.heating === 'stay' || c.heating === 'district');
    const why = [surfOff ? `<p class="wk-sub" id="wk-tune-why-surface">${esc(t('werkstatt.tune.surfaceOpen'))}</p>` : '',
      roofKnown ? '' : `<p class="wk-sub" id="wk-tune-why-roof">${esc(t('werkstatt.tune.roofOpen'))}</p>`].join('');
    const body = `<div class="wk-frame">
      ${R.heating ? `<div class="wk-wide"><h4 class="wk-h4" id="wk-cap-heat">${esc(t('werkstatt.tune.heating'))}</h4>${seg('heat', heats.map(k => [k, t(`werkstatt.techValue.${k === 'hybrid' ? `hybrid.${W.HYBRID_MODES.includes(st.hybridMode) ? st.hybridMode : 'cheapest'}` : k}`)]), c.heating, 'wk-cap-heat')}</div>` : ''}
      ${c.surface_new ? `<div class="wk-wide wk-x"><h4 class="wk-h4" id="wk-cap-starget">${esc(t('werkstatt.x.surfaceTarget'))}</h4>${seg('starget', [['large', t('werkstatt.techValue.surface.large')], ['floor', t('werkstatt.techValue.surface.floor')]], c.surface_new, 'wk-cap-starget')}</div>` : ''}
      <div class="wk-wide"><div class="wk-tiles wk-tiles--2">
        ${surfTile ? `<button type="button" class="wk-tile" data-toggle="surface" aria-pressed="${!!c.surface_new}"${surfOff ? ' disabled aria-describedby="wk-tune-why-surface"' : ''}>${techIcon('surface')}<span>${esc(t('werkstatt.tech.surface'))}</span></button>` : ''}
        <button type="button" class="wk-tile" data-toggle="roof" aria-pressed="${!!c.roof}"${roofKnown ? '' : ' disabled aria-describedby="wk-tune-why-roof"'}>${techIcon('roof')}<span>${esc(t('werkstatt.tech.roof'))}</span></button></div>
        ${why ? `<div class="wk-tune-why" data-role="wk-tune-why">${why}</div>` : ''}</div>
      ${slider('c-pv', t('werkstatt.tech.pv'), W.LIMITS.pv_kwp.min, W.LIMITS.pv_kwp.max, W.LIMITS.pv_kwp.step, c.pv_kwp || 0, c.pv_kwp ? t('werkstatt.techValue.pv', { kwp: fmt.int(c.pv_kwp) }) : t('werkstatt.tune.none'))}
      ${slider('c-bat', t('werkstatt.tech.battery'), W.LIMITS.battery_kwh.min, W.LIMITS.battery_kwh.max, W.LIMITS.battery_kwh.step, c.battery_kwh || 0, c.battery_kwh ? t('werkstatt.techValue.battery', { kwh: fmt.int(c.battery_kwh) }) : t('werkstatt.tune.none'))}</div>
      ${tuneInfoHtml(c)}`;
    return foldHtml({ id: 'wk-tune', level: 3, title: t('werkstatt.tune.title'), body, open: !!st.custom });
  }
  /** Zahlen zur Wahl: Anschaffung, eigener Sonnenstrom, Arbeitszahl, weniger Brennstoff, Umschaltpunkt (alles aus der Antwort). */
  function tuneInfoHtml(c) {
    const m = R.money, s = R.solar, h = R.heating;
    const optKey = c.heating === 'hybrid' ? `hybrid_${c.hybrid_mode || 'cheapest'}` : c.heating;
    const opt = h?.options?.find(o => o.key === optKey && o.surface === (c.surface_new || h.surface));
    const facts = [];
    if (m?.net_eur != null) facts.push(`<span><b>${esc(eur(m.net_eur))}</b>${esc(t('werkstatt.tune.net'))}</span>`);
    if (s?.self_pct != null && (s.kwp > 0 || s.battery_kwh > 0)) facts.push(`<span><b>${esc(fmt.pct(s.self_pct / 100, 0))}</b>${esc(t('werkstatt.tune.self'))}</span>`);
    if (opt?.jaz != null) facts.push(`<span><b>${esc(fmt.num(opt.jaz, 1))}</b>${esc(t('werkstatt.tune.jaz'))}</span>`);
    if (c.heating === 'hybrid' && opt?.fuel_saved_pct != null) facts.push(`<span><b>${esc(fmt.pct(opt.fuel_saved_pct / 100, 0))}</b>${esc(t('werkstatt.tune.lessFuel'))}</span>`);
    const sw = h?.switch_c;
    const x = (v) => Math.min(100, Math.max(0, (v + 15) / 35 * 100));
    const switchPic = c.heating === 'hybrid' && h ? (sw == null ? `<p class="wk-sub">${esc(t('werkstatt.tune.alwaysFuel'))}</p>`
      : `<div class="wk-switchpic" role="img" aria-label="${esc(t('werkstatt.tune.switchAlt', { t: fmt.num(sw, 1) }))}">
        <div class="wk-switchpic__bar"><span class="wk-switchpic__fuel wk-hatch--fuel" data-w="${x(sw).toFixed(2)}">${esc(t('werkstatt.tune.fuel'))}</span><span class="wk-switchpic__hp">${esc(t('werkstatt.tech.heat_pump'))}</span></div>
        <div class="wk-switchpic__axis"><i data-left="0">−15 °C</i><i data-left="${x(sw).toFixed(2)}"><b>${esc(fmt.num(sw, 1))} °C</b></i><i data-left="100">20 °C</i></div></div>
        <p class="wk-sub">${esc(t('werkstatt.tune.switchText', { t: fmt.num(sw, 1), cop: fmt.num(h.break_even_cop, 1) }))}</p>`) : '';
    return `<div class="wk-facts">${facts.join('')}</div>${switchPic}`;
  }

  function resultHtml() {
    return `<section class="card wk-card"><h3 class="wk-h">${esc(t('werkstatt.result.title'))}</h3><p class="wk-answer" data-role="wk-answer"></p>${sureLineHtml()}
      <div class="wk-pics"><figure class="wk-fig"><figcaption>${esc(t('werkstatt.result.month'))}</figcaption><div data-role="wk-month"></div></figure>
      <figure class="wk-fig" data-role="wk-dry-fig"><figcaption>${esc(t('werkstatt.result.dry'))}<small>${esc(t('werkstatt.result.dryNote'))}</small></figcaption><div class="wk-canvas"><canvas data-role="wk-dry"></canvas></div><div data-role="wk-dry-data"></div></figure></div>
      <div data-role="wk-co2"></div>
      <div class="wk-x" data-role="wk-way3"></div>
      <div class="wk-next wk-next--in"><button type="button" class="btn" data-act="keep">${esc(t('werkstatt.result.keep'))}</button></div>${reportHtml()}</section>
      <div data-role="wk-kept"></div>
      ${sureCardHtml()}
      <div class="wk-x" data-role="wk-frontier-box"></div>
      ${foldHtml({ id: 'wk-how', level: 3, title: t('werkstatt.how.title'), body: '<div data-role="wk-how"></div>' })}
      ${st.tenant ? '' : foldHtml({ id: 'wk-pro', level: 3, title: t('werkstatt.pro.title'), body: '<div data-role="wk-pro"></div>' })}`;
  }

  function paintResult() {
    const v = W.resultView(R);
    const box = $('wk-answer');
    if (!box) return;
    const waiting = waitingForSearch();
    // Sätze der Zustände dearer, own, loan aus lib (W.answerParts, Bericht gleich); v3.15.0 (co2w, Lead F7 A) mit CO₂-Preis ab einem
    // Jahr „zu Preisen von heute“ und der Monat ab dem Szenariojahr
    const money = (k, x) => (k === 'year' || k === 'years' ? x : k === 'eurT' ? x : eur(x));
    const sentence = (p) => (p.paid ? paidSentence(v) : rich(p.key, Object.fromEntries([...Object.entries(p.params).map(([k, x]) => [k, money(k, x)]),
      ...(p.params.eurT != null ? [['price', co2Price(p.params.eurT)]] : [])])));
    const parts = W.answerParts(R);
    box.innerHTML = waiting ? esc(t('werkstatt.result.waiting'))
      : v.reason ? esc(t(`werkstatt.code.${W.codeKey(v.reason)}`))
      : v.state === 'nothing' ? esc(t('werkstatt.result.nothing'))
      : parts ? parts.map(sentence).join(' ') : '';
    // Unser Monat: heute, die Zeit des Abzahlens oder Auffüllens, danach (Summen gezeigter Beträge)
    const rows = [];
    if (v.today != null) rows.push({ label: t('werkstatt.result.today'), time: '', a: v.today, b: 0 });
    if (v.net > 0 && v.after != null && !waiting && !v.reason) {
      const until = v.loan ? t('werkstatt.result.forYears', { years: v.loanYears }) : v.paid?.state === 'years' ? t('werkstatt.result.forPaid', { time: durationText(v.paid) }) : '';
      rows.push({ label: t(v.loan ? 'werkstatt.result.paying' : 'werkstatt.result.refilling'), time: until, a: v.after, b: v.loan ? v.rate : v.back, kind: v.loan ? 'wk-hatch--rate' : 'wk-hatch--back',
        note: v.loan ? t('werkstatt.result.rateNote', { a: eur(v.after), b: eur(v.rate) }) : v.back ? t('werkstatt.result.backNote', { a: eur(v.after), b: eur(v.back) }) : '' });
      rows.push({ label: t('werkstatt.result.afterwards'), time: '', a: v.after, b: 0 });
    }
    // v3.15.0 (K3b, Lead F4 A) — nichts investiert: „Nach dem Sparen“ unter „Heute“, wenn Stufe 2 etwas ändert (wie der Bericht)
    const saved = waiting ? null : W.savedRow(v);
    if (saved != null) rows.push({ label: t('werkstatt.result.afterSaving'), time: '', a: saved, b: 0 });
    const top = Math.max(1, ...rows.map(x => x.a + x.b));
    $('wk-month').innerHTML = rows.map(x => `<div class="wk-mon"><span class="wk-mon__l">${esc(x.label)}${x.time ? `<small>${esc(x.time)}</small>` : ''}</span>
      <span class="wk-mon__bar" aria-hidden="true"><span data-w="${(Math.max(0, x.a) / top * 100).toFixed(2)}"></span>${x.b > 0 ? `<span class="${x.kind}" data-w="${(x.b / top * 100).toFixed(2)}"></span>` : ''}</span><b>${esc(eur(x.a + x.b))}</b>${x.note ? `<small class="wk-mon__n">${esc(x.note)}</small>` : ''}</div>`).join('');
    paintDry(v);
    // v3.15.0 (co2w, Lead F1) — der CO₂-Preis ab einem Jahr: sichtbar je Seite, mit dem Hinweis, dass „Unser Monat“ heutige Preise zeigt
    const co2 = $('wk-co2');
    if (co2) co2.innerHTML = waiting || v.reason || !(v.net > 0) ? '' : co2Html();
    const w3 = $('wk-way3'); if (w3) w3.innerHTML = waiting || v.reason ? '' : way3Html();
    paintKept();
    paintFrontier();
    // v3.15.0 (K4) — Wie sicher ist das? Nach den Stufen, für die gezeigte Wahl (derselbe Körper wie die schnelle Anfrage)
    if (!waiting && !v.reason && v.net > 0 && R.money && !R.money.reason_code) sure.schedule(W.withUncertainty(W.stagesBody(st, { carriers, choice: choiceNow() }), st));
    else { sure.clear(); focus.settle(); }
    $('wk-how').innerHTML = howHtml();
    const pro = $('wk-pro'); if (pro) pro.innerHTML = proHtml();
  }
  /**
   * v3.15.0 (co2w, E90, Lead F1) — „davon CO₂-Preis ab {year} ({eur} €/t): +x € im Jahr“ ohne und mit der Investition (ein volles
   * Jahr ab dem Szenario, `money.co2`), wie im Bericht Kapitel 5. Ohne Szenario leer.
   */
  /** Preis je Tonne wie im Bericht: ganze Euro ohne Nachkommastellen, sonst zwei, mit dem Währungszeichen des Lands. */
  function co2Price(x) { return `${fmt.num(x, Number.isInteger(x) ? 0 : 2)} ${getCurrencySymbol()}`; }
  function co2Lines() {
    const c = W.co2View(R);
    if (!c) return [];
    const price = co2Price(c.eurT);
    const signed = (x) => `${W.shownInt(x) > 0 ? '+' : ''}${eur(W.shownInt(x))}`;
    return [['werkstatt.report.money.colRef', c.ref], ['werkstatt.report.money.colWith', c.with]]
      .map(([side, x]) => t('werkstatt.result.co2Line', { of: t('werkstatt.result.co2Of', { side: t(side), year: c.year, price }), amount: t('werkstatt.result.co2Amount', { amount: signed(x) }) }));
  }
  function co2Html() {
    const lines = co2Lines();
    const c = W.co2View(R);
    return lines.length ? `<ul class="wk-list wk-co2">${lines.map(x => `<li>${esc(x)}</li>`).join('')}</ul><p class="wk-sub">${esc(t('werkstatt.result.co2Note', { year: c.year }))}</p>` : '';
  }
  /**
   * v3.15.0 (K3b, L-K3b) — Experte: der Rechenweg der Stufe 3 wie im Bericht (Kapitel 7): je Schritt der Treppe der Betrag mit
   * Rechenweg zum Antippen, dazu Anschaffung, Rate und „wann es sich trägt“ aus `steps` (for: money).
   */
  function way3Html() {
    const steps = W.stepsOf(R, 'invested');
    const keys = Object.keys(steps);
    if (!keys.length || waitingForSearch()) return '';
    // v3.15.1 (#148) — jeder Schritt und Posten mit Namen wie im Bericht; ein unbekannter heißt „Weitere Änderung“
    const name = (k) => (hasTranslation(W.techNameKey(k)) ? t(W.techNameKey(k)) : t('werkstatt.report.stepOther'));
    const m = (x) => fmt.eur(Number(x) || 0);
    // v3.15.1 (#144) — was „wann es sich trägt“ sonst noch bewegt, wie im Bericht: Ersatz, Preisentwicklung je Energie, Restschuld
    const paidMore = (v) => [
      v.replacements?.length ? esc(t('werkstatt.report.way.money.paidReplace', { list: v.replacements.map(x => `${t('werkstatt.report.money.replacement', { what: name(x.key), years: x.after_years })} ${m(x.eur)}`).join('; ') })) : '',
      v.growth?.length ? esc(t('werkstatt.report.way.money.paidGrowth', { list: v.growth.map(g => `${valueLabel(`${g.key}_pct_year`)} ${fmt.num(g.pct_year, Number.isInteger(g.pct_year) ? 0 : 2)} %: ${m(g.saving_eur_year)}`).join('; ') })) : '',
      v.rest_debt_eur > 0 ? rich('werkstatt.result.restDebt', { years: v.horizon_years, rest: m(v.rest_debt_eur) }) : '',
    ].filter(Boolean).map(x => ` ${x}`).join('');
    const money = (R.steps || []).filter(s => s.for === 'money').map(s => {
      const v = s.values || {}, res = s.result || {};
      const items = (v.items || []).map(i => `${name(i.key)} ${m(i.eur)}`).join(' + ') || m(0);
      if (s.key === 'net') return rich('werkstatt.report.way.money.net', { items, subsidy: m(v.subsidy_eur), avoided: m(v.avoided_eur), net: m(res.net_eur) });
      if (s.key === 'rate') return rich('werkstatt.report.way.money.rate', { loan: m(v.loan_eur), pct: fmt.num(v.interest_pct ?? 0, 2), duration: tp('werkstatt.paid.monthsN', v.months || 0, { count: v.months || 0 }), rate: m(res.rate_eur_month) });
      if (s.key === 'paid') return rich(res.paid_month == null ? 'werkstatt.report.way.money.paidNever' : 'werkstatt.report.way.money.paid', { own: m(v.own_eur), saving: m(v.saving_eur_year), rate: m(v.rate_eur_month), maint: m(v.maintenance_eur_year), month: res.paid_month ?? 0 })
        // v3.15.0 (co2w) — wie der Bericht: ab dem Szenariojahr wächst die Ersparnis um den Unterschied der Aufschläge
        + (W.co2View(R) ? ` ${esc(t('werkstatt.report.way.money.paidCo2', { year: W.co2View(R).year }))}` : '') + paidMore(v);
      // v3.15.0 (co2w) — der CO₂-Preis ab einem Jahr: dieselben Zeilen wie unter „Unser Monat“ (je Jahr im Bericht, Kapitel 7)
      if (s.key === 'co2') return co2Lines().map(esc).join('<br>');
      return '';
    }).filter(Boolean);
    return `<h4 class="wk-h4">${esc(t('werkstatt.x.way3.title'))}</h4><p class="wk-sub">${esc(t('werkstatt.x.way3.lead'))}</p>
      <div class="wk-way3">${keys.map(k => `<div class="wk-way3__row"><span>${esc(name(k))}</span><span class="wk-lever__amt">${numButton(steps[k].month, 'invested', k)}<small>${esc(t('werkstatt.perMonth'))}</small></span>
        <div class="wk-way" data-way="invested:${k}" hidden></div></div>`).join('')}</div>
      ${money.length ? `<ul class="wk-list">${money.map(x => `<li>${x}</li>`).join('')}</ul>` : ''}`;
  }

  function paidSentence(v) {
    const p = v.paid || {};
    if (p.state === 'years') return rich('werkstatt.result.paidYears', { time: paidText(p) });
    if (p.state === 'now') return rich('werkstatt.result.paidNow');
    if (p.state === 'never') return rich('werkstatt.result.paidNever');
    return rich('werkstatt.result.paidNot', { years: v.horizon });
  }

  function paintDry(v) {
    const canvas = $('wk-dry');
    if (!canvas) return;
    // ohne Anschaffung gibt es keine Durststrecke: das Bild weicht, „Unser Monat“ bleibt
    const fig = $('wk-dry-fig');
    const none = !(v.net > 0) || !!v.reason || waitingForSearch();
    if (fig) fig.hidden = none;
    if (none) { $('wk-dry-data').innerHTML = ''; return; }
    const pts = W.dryPoints(R);
    const label = v.paid?.state === 'years' ? t('werkstatt.result.dryAltPaid', { time: paidText(v.paid) }) : t('werkstatt.result.dryAlt');
    $('wk-dry-data').innerHTML = chartTableHtml({ caption: t('werkstatt.result.dry'), columns: [t('werkstatt.result.year'), t('werkstatt.result.sum')],
      rows: pts.map(p => [t('werkstatt.result.yearN', { n: p.x }), eur(Math.round(p.y))]) });
    chart = makeChart(canvas, { type: 'line', data: { datasets: [{ data: pts, borderColor: tokenColor('accent'), borderWidth: 2, pointRadius: 0, pointHitRadius: 12, tension: 0,
      fill: { target: { value: 0 }, above: cssColor('--success', 0.22), below: cssColor('--warning', 0.22) } }] },
      options: { animation: { duration: 250 }, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
        plugins: { legend: { display: false }, tooltip: { displayColors: false, callbacks: {
          title: (i) => t('werkstatt.result.yearN', { n: i[0].parsed.x }),
          label: (i) => t(i.parsed.y < 0 ? 'werkstatt.result.tipMore' : 'werkstatt.result.tipSaved', { amount: eur(Math.abs(Math.round(i.parsed.y / 10) * 10)) }) } } },
        scales: { x: { type: 'linear', min: 0, grid: { display: false }, ticks: { stepSize: 5, maxRotation: 0, callback: (x) => t('werkstatt.result.yearN', { n: x }) } },
          y: { ticks: { maxTicksLimit: 6, callback: (y) => eur(y) } } } } }, { label });
  }

  /** Experte: „Was bringt jeder weitere Euro?“ – alle Kombinationen als Punkte, die besten als Linie (search.points, frontier). */
  function paintFrontier() {
    const box = $('wk-frontier-box');
    const s = search.data;
    if (!box) return;
    if (!s?.points?.length || st.tenant) { box.innerHTML = ''; return; }
    box.innerHTML = `<section class="card wk-card"><h3 class="wk-h">${esc(t('werkstatt.x.frontier'))}</h3><p class="wk-sub">${esc(t('werkstatt.x.frontierLead'))}</p>
      <div class="wk-canvas wk-canvas--tall"><canvas data-role="wk-frontier"></canvas></div><div data-role="wk-frontier-data"></div>
      ${combosHtml()}</section>`;
    wireFolds(box);
    const pts = s.points.map(p => ({ x: p[0], y: p[1] }));
    const line = (s.frontier || []).map(f => ({ x: f.net_eur, y: f.saving_eur_year }));
    $('wk-frontier-data').innerHTML = chartTableHtml({ caption: t('werkstatt.x.frontier'), columns: [t('werkstatt.x.frontierChoice'), t('werkstatt.proposals.net'), t('werkstatt.x.frontierSaving'), t('werkstatt.x.frontierExtra')],
      rows: (s.frontier || []).map(f => [W.techList(f.choice).map(techText).join(', ') || t('werkstatt.techValue.stay'), eur(f.net_eur), eur(Math.round(f.saving_eur_year)), f.extra_eur_year_per_1000 == null ? '' : eur(Math.round(f.extra_eur_year_per_1000))]) });
    frontierChart = makeChart($('wk-frontier'), { type: 'scatter', data: { datasets: [
      { type: 'line', data: line, borderColor: tokenColor('accent'), borderWidth: 2, pointRadius: 3, pointBackgroundColor: tokenColor('accent'), tension: 0, order: 0 },
      { data: pts, backgroundColor: tokenColor('text2', 0.35), pointRadius: 2.5, order: 1 }] },
      options: { animation: false, maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: (i) => `${eur(i.parsed.x)} → ${eur(Math.round(i.parsed.y))}` } } },
        scales: { x: { type: 'linear', title: { display: true, text: t('werkstatt.proposals.net') }, ticks: { callback: (x) => eur(x) } },
          y: { title: { display: true, text: t('werkstatt.x.frontierSaving') }, ticks: { callback: (y) => eur(y) } } } } }, { label: t('werkstatt.x.frontierAlt') });
  }

  /**
   * v3.15.0 (K3b, Lead F6 A) — Experte: alle Kombinationen als Liste, sortierbar (Spalte antippen), die ersten 100 gezeigt.
   * v3.15.0 (wkf, E108) — als Aufklapper wie „Daten als Tabelle“ darüber: zu beim ersten Aufruf, rechts die Zahl. Auf oder zu bleibt
   * über das Sortieren (es zeichnet nur den Inhalt neu) und über jede neue Antwort (`combosOpen`, gemerkt aus `fold-toggle`).
   */
  let comboSort = { key: 'net', dir: 1 }, combosOpen = false;
  const COMBO_SHOWN = 100;
  const COMBOS_FOLD = 'wk-combos-fold';
  function combosHtml() {
    const all = W.comboRows(search.data);
    if (!all.length) return '';
    return foldHtml({ id: COMBOS_FOLD, level: 3, flat: true, cls: 'wk-combos', title: t('werkstatt.x.list.title'), open: combosOpen,
      count: tp('werkstatt.x.list.count', all.length, { count: fmt.int(all.length) }), body: `<div data-role="wk-combos">${combosBodyHtml(all)}</div>` });
  }
  function combosBodyHtml(all = W.comboRows(search.data)) {
    const rows = W.sortCombos(all, comboSort.key, comboSort.dir).slice(0, COMBO_SHOWN);
    const horizon = R.money?.horizon_years ?? 20;
    const col = (k, label) => { const on = comboSort.key === k; return `<th scope="col" class="num" aria-sort="${on ? (comboSort.dir > 0 ? 'ascending' : 'descending') : 'none'}"><button type="button" class="wk-sort" data-sort="${k}">${esc(label)}${on ? (comboSort.dir > 0 ? ' ↑' : ' ↓') : ''}</button></th>`; };
    const paid = (m) => { const p = W.paidOfMonth(m); return p ? paidValue(p) : '–'; };
    return `<p class="wk-sub">${esc(tp('werkstatt.x.list.lead', all.length, { count: fmt.int(all.length) }))}</p>
      <div class="table-wrap"><table class="table table--compact"><caption class="sr-only">${esc(t('werkstatt.x.list.title'))}</caption><thead><tr><th scope="col">${esc(t('werkstatt.x.frontierChoice'))}</th>
      ${col('net', t('werkstatt.proposals.net'))}${col('saving', t('werkstatt.x.frontierSaving'))}${col('plus', t('werkstatt.proposals.plus', { years: horizon }))}${col('paid', t('werkstatt.proposals.paid'))}</tr></thead>
      <tbody>${rows.map(r => `<tr><th scope="row">${esc(W.techList(r.choice).map(techText).join(', ') || t('werkstatt.techValue.stay'))}</th><td class="num">${esc(eur(r.net))}</td>
        <td class="num">${esc(eur(Math.round(r.saving)))}</td><td class="num">${esc(eur(Math.round(r.plus)))}</td><td class="num">${esc(paid(r.paid))}</td></tr>`).join('')}</tbody></table></div>
      ${all.length > COMBO_SHOWN ? `<p class="wk-sub">${esc(t('werkstatt.x.list.more', { n: COMBO_SHOWN, total: fmt.int(all.length) }))}</p>` : ''}`;
  }

  function howHtml() {
    const ni = (R.not_included || []).map(k => `<li>${esc(t(`werkstatt.notIncluded.${W.KNOWN_NOT_INCLUDED.has(k) ? k : 'other'}`))}</li>`).join('');
    // v3.15.0 (k7b, L-K7b2) — grob, dann fein gesucht: wie viele Kombinationen gerechnet sind, von wie vielen, in welchem Schritt
    const cn = W.coarseNote(search.data);
    const warn = (R.warnings || []).map(w => `<li>${esc(warningText(w))}</li>`).join('')
      + (cn ? `<li>${esc(t('werkstatt.how.coarse', { n: fmt.int(cn.count), total: fmt.int(cn.total), step: fmt.int(cn.step) }))}</li>` : '');
    return `<div class="wk-two"><div><h4 class="wk-h4">${esc(t('werkstatt.how.from'))}</h4><ul class="wk-list"><li>${esc(t('werkstatt.how.fromUse'))}</li><li>${esc(t('werkstatt.how.fromWeather'))}</li><li>${esc(t('werkstatt.how.fromValues'))}</li></ul></div>
      ${warn ? `<div><h4 class="wk-h4">${esc(t('werkstatt.how.notes'))}</h4><ul class="wk-list">${warn}</ul></div>` : ''}
      ${ni ? `<div><h4 class="wk-h4">${esc(t('werkstatt.how.notIn'))}</h4><ul class="wk-list">${ni}</ul></div>` : ''}</div>`;
  }
  /** Ein Hinweis der Rechnung in Worten; v3.15.0 (wkf) — mit einer Anzahl in der Mehrzahl der Sprache („1 Monat ist“, „2 Monate sind“). */
  function warningText(w) {
    const p = { carrier: carrierName(w.carrier || ''), n: w.count ?? w.months ?? '', lever: w.lever ? t(`werkstatt.lever.${w.lever}.title`) : '', code: w.code };
    const n = W.warningCount(w);
    return n != null ? tp(`werkstatt.codeCount.${w.code}`, n, { ...p, count: fmt.int(n) }) : t(`werkstatt.code.${W.codeKey(w.code)}`, p);
  }
  function proHtml() {
    const kw = R.heating?.load_kw;
    return `<ul class="wk-list">${kw != null ? `<li>${rich('werkstatt.pro.load', { kw: fmt.num(kw, 1) })}</li>` : ''}<li>${rich('werkstatt.pro.balance')}</li><li>${rich('werkstatt.pro.subsidy')}</li><li>${rich('werkstatt.pro.roof')}</li></ul>`;
  }

  const paintKept = () => focus.keep(drawKept);
  function drawKept() {
    const box = $('wk-kept');
    if (!box) return;
    if (!variants.length) { box.innerHTML = ''; return; }
    const K = variants;
    const line = (label, f, text, high = false) => { const b = W.bestOf(K.map(f), high); return `<tr><th scope="row">${esc(label)}</th>${K.map(k => `<td class="num${b != null && f(k) === b ? ' wk-best' : ''}">${esc(text(k))}</td>`).join('')}</tr>`; };
    box.innerHTML = `<section class="card wk-card"><h3 class="wk-h">${esc(t('werkstatt.kept.title'))}</h3><div class="wk-scroll"><table class="wk-table wk-cmp">
      <thead><tr><th scope="col"><span class="sr-only">${esc(t('werkstatt.kept.what'))}</span></th>${K.map((k, i) => `<th scope="col"><span class="wk-cmp__t">${k.labels.map(x => `<span>${esc(x)}</span>`).join('')}</span>
        <button type="button" class="btn btn--ghost btn--sm" data-drop="${i}" aria-label="${esc(t('werkstatt.kept.drop', { n: i + 1 }))}">${icon('kreuz', { size: 16 })}</button></th>`).join('')}</tr></thead><tbody>
      ${line(t('werkstatt.proposals.net'), k => k.net, k => eur(k.net))}${line(t('werkstatt.kept.start'), k => k.during, k => eur(k.during))}${line(t('werkstatt.kept.later'), k => k.month, k => eur(k.month))}
      ${line(t('werkstatt.proposals.paid'), k => k.paidMonth ?? 9999, k => paidValue(k.paid))}${line(t('werkstatt.proposals.plus', { years: 20 }), k => k.plus, k => eur(k.plus), true)}
      ${line(t('werkstatt.kept.co2'), k => k.co2, k => (k.co2 == null ? '–' : `${fmt.num(k.co2 / 1000, 1)} t`))}
      ${K.some(k => k.co2Price != null) ? line(t('werkstatt.kept.co2Price'), k => k.co2Price ?? 9e9, k => (k.co2Price == null ? '–' : `${W.shownInt(k.co2Price) > 0 ? '+' : ''}${eur(W.shownInt(k.co2Price))}`)) : ''}</tbody></table></div>
      <p class="wk-sub">${esc(t('werkstatt.kept.best'))}${K.length < 3 ? ` ${esc(t('werkstatt.kept.upTo'))}` : ''}</p></section>`;
  }
  /** Beschriftung einer gemerkten Variante: Technik, Geld, Winter; v3.15.0 (W5) `first` davor („Vorschlag der KI“). */
  function variantLabels(r, c, first = null) {
    const v = W.resultView(r);
    const labels = W.techList(c).map(techText);
    if (!labels.length) labels.push(t('werkstatt.techValue.stay'));
    if (v.loan) labels.push(t('werkstatt.kept.loan', { years: v.loanYears })); else if (v.net > 0) labels.push(t('werkstatt.frame.own'));
    if (st.winter === 'cold' || st.winter === 'mild') labels.push(t(`werkstatt.kept.winter.${st.winter}`));
    return first ? [first, ...labels] : labels;
  }
  /** Eine Antwort als gemerkte Variante in den Vergleich (W.variantOf); false ohne Monat nach allem. */
  function keep(r, c, first = null) {
    const v = W.variantOf(r, c, variantLabels(r, c, first));
    if (!v) return false;
    variants = W.keepVariant(variants, v);
    remember();
    paintKept();
    $('wk-kept')?.scrollIntoView?.({ block: 'center', behavior: 'smooth' });
    return true;
  }
  function keepNow() { keep(R, choiceNow() || { heating: 'stay' }); }

  /**
   * v3.15.0 (W5, Lead F2 A) — „Ansehen“: den Vorschlag mit den übrigen Eingaben der Seite rechnen und als Variante in den
   * Vergleich stellen (Stufe 3). Die Eingaben bleiben, bis jemand „Übernehmen“ tippt.
   */
  async function viewProposal(sel, label) {
    $('wk-alerts').innerHTML = '';
    let r;
    try { r = await api.scenarioStages(W.proposalBody(st, carriers, sel)); } catch (e) { if (!off) failed(e); return false; }
    if (off || !R) return false;
    if (st.stage !== 3) show(3);
    if (keep(r, W.withProposal(st, sel).custom, label)) return true;
    // kein Betrag nach allem (etwa eine neue PV ohne Vergütung): sagen warum, statt still nichts zu zeigen
    const why = W.proposalReason(r);
    $('wk-alerts').innerHTML = `<p class="infobox infobox--info">${esc(t('werkstatt.ki.noVariant', { reason: t(`werkstatt.code.${W.codeKey(why)}`, { code: why, carrier: '', n: '', lever: '' }) }))}</p>`;
    return false;
  }
  /** v3.15.0 (W5, Lead F3 A) — „Übernehmen“: die Eingaben der Seite aus dem Vorschlag, dann rechnen wie nach jeder Eingabe. */
  function adoptProposal(sel) {
    const rented = st.tenant;
    Object.assign(st, W.withProposal(st, sel));
    if (st.tenant !== rented) tenantChoice = '0';   // v3.15.1 (#146) — Technik fürs eigene Haus: „Eigenheim“ gilt für diese Sitzung
    show(W.proposalStage(sel));
    changed({ frame: true });
  }

  // ── Malen ──────────────────────────────────────────────────────────
  // Eine Antwort zeichnet nie unter dem Finger neu: Ein Teil mit einem gezogenen Regler oder einem Feld, in dem jemand
  // tippt, wartet (`stale`) und folgt beim Loslassen bzw. Verlassen des Felds. Die Beträge der Hebel ändern sich an Ort und Stelle.
  // v3.15.1 (#148) — ebenso wenig unter einem gedrückten Knopf: Wer aus einem Feld heraus klickt, verlässt es zwischen Drücken und
  // Loslassen; ein Neuzeichnen dazwischen nähme dem Klick sein Ziel
  let dragging = null, pressed = null;
  const typing = () => { const a = document.activeElement; return a && root.contains(a) && a !== focus.parked && a.matches?.('input:not([type="range"]):not([type="checkbox"]), select, textarea') ? a : null; };
  const busy = (el) => !!el && ((dragging && el.contains(dragging)) || (pressed && el.contains(pressed)) || (typing() && el.contains(typing())));
  function swap(el, html) {
    if (!el) return false;
    if (busy(el)) { el.dataset.stale = '1'; return false; }
    const open = [...el.querySelectorAll('[aria-expanded="true"][aria-controls]')].map(b => b.getAttribute('aria-controls'));
    el.innerHTML = html;
    wireFolds(el);
    for (const id of open) el.querySelector(`[aria-controls="${id}"][aria-expanded="false"]`)?.click?.();
    delete el.dataset.stale;
    return true;
  }
  /** Signatur der Hebelkarten: ändert sie sich, wird Stufe 2 neu gebaut, sonst nur Beträge und Summe. */
  const sig2 = () => JSON.stringify([W.leversFor(R).map(l => l.key), (R.missing || []).map(m => m.key), noOffers(),
    st.measures.length, W.tariffCarriers(R), Object.keys(st.entered).includes('dryer_kwh_per_load'),
    // v3.15.0 (K3b) — Hebel aus K1-2 und die Angebote je Vertrag
    !!R.heating?.existing, (R.carriers || []).some(c => c.role === 'heat_pump'), W.valueRows(R, st, { place: 'saving' }).map(v => v.key), Object.values(offersBy).map(l => l.length)]);
  /** v3.15.0 (K3b) — Angebote aus „Wechsel prüfen“ je Vertrag (Schattenverträge ohne dynamischen Preis), einmal je Aufruf der Seite. */
  let offersBy = {}, offersAsked = false;
  async function loadOffers() {
    if (offersAsked || !R) return;
    offersAsked = true;
    const out = {};
    for (const u of W.tariffCarriers(R)) {
      const mid = (R.carriers || []).find(c => c.key === u)?.meter_id;
      if (!mid) continue;
      try {
        const list = await api.contracts(u, mid);
        out[u] = (Array.isArray(list) ? list : []).filter(c => c.is_shadow && c.price_model !== 'dynamic')
          .map(c => ({ id: String(c.id), label: c.shadow_label || [c.provider, c.tariff_name].filter(Boolean).join(' · ') || String(c.id) }));
      } catch { /* ohne Angebote bleibt „das günstigste“ */ }
    }
    if (off) return;
    offersBy = out;
    if (st.stage === 2 && Object.keys(out).length) paint();
  }

  const paint = () => focus.keep(drawAll);
  function drawAll() {
    if (!R) return;
    loadOffers();
    paintHead();
    paintStairs();
    const box = $('wk-stage');
    const y = window.scrollY;
    if (box.dataset.shown !== String(st.stage)) {
      if (busy(box)) { box.dataset.stale = '1'; return; }
      chart = null; frontierChart = null;
      box.dataset.shown = String(st.stage);
      box.innerHTML = st.stage === 3 ? '<div data-role="wk-frame-box"></div><div data-role="wk-props-box"></div><div data-role="wk-tune-box"></div><div data-role="wk-result-box"></div>' : '';
      box.dataset.sig = '';
    }
    if (st.stage === 1) swap(box, stage1Html());
    if (st.stage === 2) {
      const sig = sig2();
      if (box.dataset.sig !== sig) { if (swap(box, stage2Html())) box.dataset.sig = sig; } else updateStage2();
    }
    if (st.stage === 3) {
      swap($('wk-frame-box'), frameHtml());
      swap($('wk-props-box'), st.tenant && search.stopped == null ? '' : proposalsHtml());
      swap($('wk-tune-box'), tuneHtml());
      const rb = $('wk-result-box');
      if (!rb.firstChild || rb.dataset.tenant !== String(st.tenant)) { chart = null; frontierChart = null; rb.innerHTML = resultHtml(); rb.dataset.tenant = String(st.tenant); wireFolds(rb); }
      paintResult();
    }
    applyData(root);
    if (window.scrollY !== y) window.scrollTo(0, y);
  }
  /** Stufe 2 an Ort und Stelle: Betrag je Hebel, Text unter dem Regler, Summe. */
  function updateStage2() {
    const steps = W.stepsOf(R, 'saved');
    for (const card of root.querySelectorAll('[data-lever-card]')) {
      const k = card.dataset.leverCard;
      const amt = card.querySelector('.wk-lever__amt');
      if (amt) amt.innerHTML = `${numButton(steps[k]?.month ?? 0, 'saved', k)}<small>${esc(t('werkstatt.perMonth'))}</small>`;
      const way = card.querySelector('[data-way]'); if (way) { way.hidden = true; way.innerHTML = ''; }
    }
    const sum = root.querySelector('.wk-sum');
    const fresh = document.createElement('div');
    fresh.innerHTML = stage2Html();
    const next = fresh.querySelector('.wk-sum');
    if (sum && next) sum.innerHTML = next.innerHTML;
  }
  const settle = () => { for (const el of root.querySelectorAll('[data-stale="1"]')) { delete el.dataset.stale; } paint(); };
  function show(stage) {
    st.stage = stage; remember();
    paint();
    $('wk-stairs')?.scrollIntoView?.({ block: 'nearest' });
    if (stage === 3 && W.searchKey(st, carriers) !== search.key) runSearch();
  }

  // ── Ereignisse ─────────────────────────────────────────────────────
  const onClick = (e) => {
    if (!focus.drawing) pressed = null;   // beim Zeichnen klappt `swap` offene Abschnitte mit einem eigenen Klick wieder auf
    const b = e.target.closest('button');
    if (!b || !root.contains(b)) return;
    const d = b.dataset;
    if (d.stage) return show(Number(d.stage));
    if (d.go) return show(Number(d.go));
    if (d.wayFor) {
      const box = root.querySelector(`[data-way="${d.wayFor}"]`);
      if (!box) return;
      const open = box.hidden;
      box.innerHTML = open ? wayHtml(...d.wayFor.split(':')) : '';
      box.hidden = !open; b.setAttribute('aria-expanded', String(open));
      return;
    }
    if (d.surface) { st.surface = d.surface; paint(); return changed(); }
    if (d.tech) {
      if (d.tech === 'ev') st.allow.ev = !st.allow.ev; else st.allow[d.tech] = !st.allow[d.tech];
      if (d.tech === 'pv' && !st.allow.pv && !hasPv()) st.allow.battery = false;
      st.custom = null; paint(); return changed({ frame: true });
    }
    if (d.pick) { st.pick = d.pick; st.custom = null; paint(); return changed(); }
    if (d.toggle) {
      const c = W.currentChoice(st, search.data) || { heating: 'stay' };
      st.custom = d.toggle === 'surface' ? { ...c, surface_new: c.surface_new ? null : 'large' } : { ...c, roof: !c.roof };
      paint(); return changed();
    }
    if (d.drop) { variants = variants.filter((_, i) => i !== Number(d.drop)); remember(); return paintKept(); }
    // v3.15.0 (K3b) — die Liste aller Kombinationen sortieren (gleiche Spalte: Richtung umkehren)
    if (d.sort) {
      comboSort = comboSort.key === d.sort ? { key: d.sort, dir: -comboSort.dir } : { key: d.sort, dir: d.sort === 'saving' || d.sort === 'plus' ? -1 : 1 };
      // v3.15.0 (wkf) — nur der Inhalt des Aufklappers: er bleibt offen
      const box = $('wk-combos'); if (box) box.innerHTML = combosBodyHtml();
      return root.querySelector(`[data-sort="${d.sort}"]`)?.focus?.();
    }
    // v3.15.0 (Lead, L-K3g) — ein Wert ändert Preise, nicht die Wahl: die eigene Kombination bleibt (wie beim Eintragen unten)
    if (d.reset) { delete st.entered[d.reset]; paint(); return changed({ frame: true }); }
    if (d.act === 'reset-all') { Object.assign(st, W.resetOwn(st)); st.custom = null; paint(); return changed({ frame: true }); }
    if (d.sdReset) { delete st.sd[d.sdReset]; paint(); return changed(); }
    if (d.act === 'zero') { Object.assign(st, W.zeroSaving(st)); paint(); return changed(); }
    if (d.act === 'search-again') return runSearch();
    if (d.act === 'keep') return keepNow();
    if (d.act === 'measure-add') { st.measures.push({ label: '', heat_pct: 0, base_pct: 0, power_pct: 0 }); remember(); return paint(); }
    if (d.act === 'measure-drop') { st.measures.splice(Number(d.i), 1); paint(); return changed(); }
    if (d.act === 'pdf') return downloadReport(b);
    // der Umfang des Berichts ändert keine Rechnung
    if (d.seg === 'report') { reportDetail = d.v === 'short' ? 'short' : 'full'; store(REPORT_KEY, reportDetail); return paintReport(); }
    if (d.seg) {
      const v = d.v;
      if (d.seg === 'expert') { expert = v === 'true'; store(EXPERT_KEY, expert ? '1' : '0'); return paintHead(); }
      if (d.seg === 'winter') { st.winter = v; st.year = null; }
      if (d.seg === 'tenant') { st.tenant = v === 'true'; tenantChoice = st.tenant ? '1' : '0'; store(TENANT_KEY, tenantChoice); st.custom = null; }
      if (d.seg === 'basis') st.basis = v;
      if (d.seg === 'mode') st.money = { ...st.money, mode: v };
      if (d.seg === 'due') st.boilerDue = v === 'true';
      if (d.seg === 'heat') { const c = W.currentChoice(st, search.data) || { heating: 'stay' }; st.custom = { ...c, heating: v, hybrid_mode: v === 'hybrid' ? (c.hybrid_mode || st.hybridMode) : null, surface_new: v === 'stay' || v === 'district' ? null : c.surface_new }; }
      if (d.seg === 'plug') st.custom = { heating: 'stay', plug: v === 'true' };
      // v3.15.0 (K3b) — Experte: Betrieb des Hybrids, Smart Meter, Ladezeit des E-Autos, Ersatz des Speichers, Ziel der Heizflächen
      if (d.seg === 'hmode') { st.hybridMode = W.HYBRID_MODES.includes(v) ? v : 'cheapest'; st.custom = null; }
      if (d.seg === 'smart') st.smartMeter = W.SMART_METER.includes(v) ? v : 'open';
      if (d.seg === 'charging') st.evMore = { ...(st.evMore || {}), charging: W.EV_CHARGING.includes(v) ? v : 'night' };
      if (d.seg === 'replace') st.replace = W.REPLACEMENTS.includes(v) ? v : 'default';
      if (d.seg === 'starget') { const c = W.currentChoice(st, search.data) || { heating: 'stay' }; st.custom = { ...c, surface_new: v === 'floor' ? 'floor' : 'large' }; }
      paint();
      return changed({ frame: ['basis', 'mode', 'due', 'tenant', 'hmode', 'smart', 'charging', 'replace'].includes(d.seg) });
    }
  };
  const parse = (el, [lo, hi]) => {
    const raw = el.value.trim();
    if (raw === '') { el.removeAttribute('aria-invalid'); return { empty: true }; }
    const n = parseDecimal(raw);
    const ok = n != null && Number.isFinite(n) && n >= lo && n <= hi;
    el.setAttribute('aria-invalid', String(!ok));
    return ok ? { n } : { bad: true };
  };
  const onInput = (e) => {
    const el = e.target, d = el.dataset;
    if (d.lever) {
      const l = W.LEVERS.find(x => x.key === d.lever);
      st.saving[d.lever] = l.toggle ? el.checked : Number(el.value);
      const out = root.querySelector(`[data-val="${d.lever}"]`); if (out) out.textContent = leverText(l);
      root.querySelector(`[data-suggest="${d.lever}"]`)?.remove();   // eigener Wert: die Marke „Vorschlag“ geht
      if (!l.toggle) { el.setAttribute('aria-valuetext', leverText(l)); const ex = root.querySelector(`[data-exact="${d.lever}"]`); if (ex) ex.value = formatForInput(st.saving[d.lever]); }
      return changed();
    }
    if (d.exact) {
      const l = W.LEVERS.find(x => x.key === d.exact);
      const r = parse(el, [l.min, l.exactMax ?? l.max]);
      if (r.bad) return;
      st.saving[d.exact] = r.empty ? 0 : r.n;
      return changed();
    }
    if (d.num) {
      const n = Number(el.value);
      const out = root.querySelector(`[data-out="${d.num}"]`);
      // v3.15.0 (skw, L-SK5) — das Budget ändert nur die Vorschläge, die eigene Wahl bleibt (W.withBudget)
      if (d.num === 'budget') { Object.assign(st, W.withBudget(st, n)); if (out) out.textContent = eur(n); return changed({ frame: true }); }
      if (d.num === 'own') { st.money = { ...st.money, own_eur: n }; if (out) out.textContent = eur(n); return changed({ frame: true }); }
      if (d.num === 'ev-km') { st.ev = { ...st.ev, km: n }; if (out) out.textContent = `${fmt.int(n)} km`; return changed({ frame: true }); }
      const c = W.currentChoice(st, search.data) || { heating: 'stay' };
      if (d.num === 'c-pv') st.custom = { ...c, pv_kwp: n, battery_kwh: n || hasPv() ? c.battery_kwh : 0, plug: false };
      if (d.num === 'c-bat') st.custom = { ...c, battery_kwh: n };
      if (out) out.textContent = n ? t(d.num === 'c-pv' ? 'werkstatt.techValue.pv' : 'werkstatt.techValue.battery', { kwp: fmt.int(n), kwh: fmt.int(n) }) : t('werkstatt.tune.none');
      return changed();
    }
    if (d.entered) {
      const r = parse(el, W.rangeOf(d.entered));
      if (r.bad) return;
      // v3.15.0 (co2w) — ein Jahr ist eine ganze Zahl (der Server weist 2028,5 ab)
      if (!r.empty && W.INTEGER_VALUES.has(d.entered) && !Number.isInteger(r.n)) { el.setAttribute('aria-invalid', 'true'); return; }
      if (r.empty) delete st.entered[d.entered]; else st.entered[d.entered] = r.n;
      // v3.15.0 (Lead, L-K3g) — die eigene Wahl unter „Selbst daran drehen“ bleibt: Sie geht als `choice` an den Server und rechnet
      // mit dem neuen Wert. Vorher fiel sie auf den Vorschlag zurück; wer für die gewählte Wärmepumpe den Netz-Arbeitspreis (§ 14a)
      // eintrug, verlor die Wärmepumpe und mit ihr den Block § 14a (Sichtung 22.12., Gas-Haus).
      return changed({ frame: true });
    }
    if (d.m) {
      const row = el.closest('[data-measure]'), i = Number(row.dataset.measure);
      if (d.m === 'label') { st.measures[i].label = el.value; return remember(); }
      const r = parse(el, [0, 90]);
      if (r.bad) return;
      st.measures[i][d.m] = r.empty ? 0 : r.n;
      return changed();
    }
    // v3.15.0 (W4) — Experte: Modul der neuen Wärmepumpe, Aufbau eines neuen Zählpunkts mit PV
    if (d.p14a) { st.p14a = { ...(st.p14a || {}), [d.p14a]: el.value }; return changed({ frame: true }); }
    // v3.15.0 (K3b) — Hebel aus K1-2 und Experte
    if (d.more === 'hybrid') { st.hybridSet = el.checked; return changed(); }
    if (d.jaz) {
      const r = parse(el, [1, 8]);
      if (r.bad) return;
      st.hpJaz = { ...(st.hpJaz || {}), [d.jaz]: r.empty ? null : r.n };
      return changed();
    }
    if (d.ev) {
      const r = parse(el, d.ev === 'per100' ? [5, 60] : d.ev === 'fuel' ? [0, 20000] : [0, 1000000]);
      if (r.bad || (d.ev === 'per100' && r.empty)) return;
      if (d.ev === 'per100') st.ev = { ...st.ev, kwh_per_100km: r.n };
      else st.evMore = { ...(st.evMore || {}), [d.ev]: r.empty ? null : r.n };
      return changed({ frame: true });
    }
    if (d.money) {
      const r = parse(el, d.money === 'discount' ? [0, 10] : d.money === 'replaceYears' ? [1, 40] : [0, 1000000]);
      if (r.bad || (d.money === 'replaceYears' && r.n != null && !Number.isInteger(r.n))) return;
      if (d.money === 'discount') st.discount = r.empty ? null : r.n;
      else st.replaceOwn = { ...(st.replaceOwn || {}), [d.money === 'replaceYears' ? 'years' : 'eur']: r.empty ? null : r.n };
      return changed({ frame: true });
    }
    // Streuung: erst beim Verlassen des Felds (onChange), sonst räumte die neue Rechnung das Feld unter dem Finger ab
    if (d.sd) { parse(el, [0, (W.SD_MAX[d.sd] ?? 0) * (Number(d.sdScale) || 1)]); return; }
    if (d.p) {
      const u = el.closest('[data-price]').dataset.price;
      const r = parse(el, d.p === 'working_price_ct' ? [0, 500] : [0, 1000]);
      if (r.bad) return;
      st.prices[u] = { ...(st.prices[u] || {}), [d.p]: r.empty ? null : r.n };
      return changed();
    }
  };
  const onChange = (e) => {
    // v3.15.0 (K3b) — Modell der Prognose, Kurve des Heizmodells, bestimmtes Angebot je Vertrag
    const pick = e.target.dataset.pick;
    if (pick === 'model') { st.model = W.MODELS.includes(e.target.value) ? e.target.value : 'standard'; return changed(); }
    if (pick === 'regression') { st.regression = W.REGRESSION_MODELS.includes(e.target.value) ? e.target.value : null; return changed(); }
    if (pick === 'offer') { st.offers = { ...(st.offers || {}), [e.target.dataset.u]: e.target.value || null }; return changed(); }
    // v3.15.0 (K3b, Auftrag 1a) — eigene Streuung übernehmen (Feld verlassen oder Eingabe), dann rechnet „Wie sicher“ neu
    const sdKey = e.target.dataset.sd;
    if (sdKey) {
      const scale = Number(e.target.dataset.sdScale) || 1;
      const r = parse(e.target, [0, (W.SD_MAX[sdKey] ?? 0) * scale]);
      if (r.bad) return;
      st.sd = { ...(st.sd || {}) };
      if (r.empty) delete st.sd[sdKey]; else st.sd[sdKey] = r.n / scale;
      return changed();
    }
    if (e.target.dataset.role !== 'wk-year') return;
    const y = Number(e.target.value);
    st.winter = y ? 'year' : 'normal'; st.year = y || null;
    changed();
  };
  /** Wohnfläche und Baujahr in die Einstellungen (Lead L-K3, F3): nur auf „Speichern“, nie still. */
  const onSubmit = async (e) => {
    if (e.target.dataset.role !== 'wk-house-form') return;
    e.preventDefault();
    const patch = {};
    let ok = true;
    for (const el of e.target.querySelectorAll('[data-house]')) {
      const key = el.dataset.house;
      const r = parse(el, W.HOUSE_RANGE[key]);
      if (r.bad || (key === 'baujahr' && r.n != null && !Number.isInteger(r.n))) { el.setAttribute('aria-invalid', 'true'); ok = false; continue; }
      if (!r.empty) patch[key] = r.n;
    }
    if (!ok || !Object.keys(patch).length) return;
    try {
      const s = await saveSettings(patch);
      Object.assign(settings, s || patch);
      variants = [];   // v3.15.1 (#148) — neue Angaben zum Haus: gemerkte Varianten rechneten ohne sie
      paint(); changed();
    } catch (err) { $('wk-alerts').innerHTML = `<p class="infobox infobox--achtung">${esc(err?.message || t('werkstatt.error'))}</p>`; }
  };
  // v3.15.0 (wkf) — „Alle Kombinationen“ auf oder zu merken (lib/blocks.js setFold meldet `fold-toggle`), für das nächste Neuzeichnen
  const onFold = (e) => { if (e.target?.getAttribute?.('aria-labelledby') === COMBOS_FOLD) combosOpen = !!e.detail?.open; };
  // gedrückt zählt nur, was ein Klick trifft: Bei einem Auswahlfeld kann die Liste des Systems das Loslassen verschlucken
  const onDown = (e) => { if (e.target.matches?.('input[type="range"]')) dragging = e.target; else if (!(e.button > 0)) pressed = e.target.closest?.('button, .wk-switch') || null; };
  const onUp = () => {
    // der Klick folgt dem Loslassen, am Touchgerät einen Augenblick später; erst danach zeichnet, was wartet
    const was = pressed;
    if (was) setTimeout(() => { if (pressed === was) pressed = null; sure.follow(); if (!off && !pressed && !typing() && root.querySelector('[data-stale="1"]')) settle(); }, 50);
    if (!dragging) return;
    dragging = null;
    if (root.querySelector('[data-stale="1"]')) settle();
  };
  // v3.15.1 (#148) — nur wenn ein Mensch das Feld verlässt: Auch das Neuzeichnen löst in manchen Browsern `focusout` aus
  const onLeave = () => { if (!focus.drawing) setTimeout(() => { if (!off && !pressed && !typing() && root.querySelector('[data-stale="1"]')) settle(); }, 0); };
  root.addEventListener('click', onClick);
  root.addEventListener('input', onInput);
  root.addEventListener('change', onChange);
  root.addEventListener('submit', onSubmit);
  root.addEventListener('fold-toggle', onFold);
  root.addEventListener('pointerdown', onDown);
  root.addEventListener('focusout', onLeave);
  window.addEventListener('pointerup', onUp);
  window.addEventListener('pointercancel', onUp);
  // v3.15.0 (K3b, E91) — nach dem täglichen Wetterabgleich (app.js, `et:weather-synced`) neu rechnen, wie bis dahin die Werkstatt je
  // Zähler (v3.13.0, Paket waermepumpe): am selben Tag dieselbe Zahl wie in der Prognose und auf der Saldo-Karte. Die Vorschläge
  // hängen an denselben Tageswerten und rechnen mit.
  const onWeather = () => { if (off) return; sure.clear(); variants = []; search = { key: null, data: null }; runSearch(); };
  window.addEventListener('et:weather-synced', onWeather);

  paintHead();
  ki.load();   // v3.15.0 (W5) — Vorschläge der KI laden für sich, die Stufen warten nicht darauf
  // Start: die Suche einmal (Vorschläge und Stufe 3 in der Treppe), danach schnell mit der Wahl
  await runSearch();

  return () => {
    off = true; clearTimeout(timer); clearTimeout(sTimer); ctl?.abort(); fast.cancel(); slow.cancel(); sure.destroy(); ki.destroy(); focus.destroy();
    root.removeEventListener('click', onClick); root.removeEventListener('input', onInput);
    root.removeEventListener('change', onChange); root.removeEventListener('submit', onSubmit); root.removeEventListener('fold-toggle', onFold);
    root.removeEventListener('pointerdown', onDown); root.removeEventListener('focusout', onLeave);
    window.removeEventListener('pointerup', onUp); window.removeEventListener('pointercancel', onUp);
    window.removeEventListener('et:weather-synced', onWeather);
  };
}

/** Für Tests: den Zustand der Sitzung vergessen. */
export function forgetWerkstatt() { kept = null; tenantChoice = null; }
