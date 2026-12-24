// =====================================================================
// v3.14.0 (Onboarding O7b) — Hauszustand oben, immer sichtbar (Prozesslandkarte I, Ort A).
//
// Ein Knopf zeigt dauernd, in welchem Zustand das Haus ist und wie weit es ist: eigenes Bild (Haus und Ring) und Text,
// nie nur Farbe; Vorleser hören „Hauszustand: …“. Am Mac und am iPad quer ganz oben in der Seitenleiste (unter dem
// Logo, vor der Navigation), darunter (Tab-Leiste, NAV_SIDEBAR_QUERY) in der Kopfleiste neben dem Logo, dem früheren
// Platz des Kennzeichens; es ist immer derselbe Knopf, der beim Wechsel der Breite umzieht (eine Anzeige, nicht zwei).
// Er ersetzt den Kopf-Hinweis „Einrichtung n von m“ (bis O7b components/setup-chip.js) und das Kennzeichen
// „Beispielhaushalt“ am Logo (components/demo-banner.js; die Leiste unten mit „Verlassen“ bleibt).
//
// Was er zeigt, bestimmt lib/household-state.js aus `household_state` (GET /api/settings). Frisch gefragt nach jeder
// Navigation (höchstens alle MIN_GAP_MS), nach jedem Speichern (v3.14.0: api.js `et:data-written` und et:badges-refresh,
// ohne Mindestpause) und mit der Antwort jeder Änderung der Einstellungen. Die Karte „Erste Schritte“ auf der Übersicht
// nimmt ihre Zahl aus derselben Quelle (components/onboarding-card.js). Die Liste lädt er nur, wo der Server die Zahl
// nicht kennt:
//   - „Wieder in Betrieb“ (Verwalter): einmal je Merker im Hintergrund. Das Laden der ganzen Liste nimmt den Merker weg,
//     wenn kein Punkt mehr offen ist oder keiner zutrifft (lib/onboarding.js, dieselbe Regel wie die Liste), danach
//     meldet der Server den eigentlichen Zustand. Bis O7b blieb `restored` stehen, bis ein Verwalter die Liste öffnete.
//   - „eingerichtet“: der äußere Ring zur nächsten Stufe (lib/household-state.js STAGE_GROUP), höchstens jede Minute neu.
//
// Ein Tippen öffnet eine kleine Karte: der Zustand in einem Satz, der nächste Schritt als Knopf (aus der Liste, für
// Mitglieder ihre eigenen Punkte), „Wo bin ich?“ (seit O8 die Prozesskarte der Hilfe, #/help/map?at=<Zustand>, mit „Du
// bist hier“; von dort „Zur Liste …“) und im Beispielhaushalt „Beispielhaushalt verlassen“ und „Anderen Beispielhaushalt“ (nur
// Verwalter; in der öffentlichen Demo die Wahl für alle) sowie „Leiste wieder zeigen“, wenn sie eingeklappt ist.
// =====================================================================
import { t } from '../lib/i18n.js';
import { escapeHtml } from '../lib/format.js';
import { rich } from '../lib/rich.js';
import { icon } from '../lib/icons.js';
import { api, appScope } from '../api.js';
import { DEMO, demoPersona } from '../lib/demo-mode.js';
import { sessionRole, sessionUser, sessionMode, currentLevel } from '../lib/levels.js';
import { NAV_SIDEBAR_QUERY } from '../lib/nav-model.js';
import { loadSteps, itemTexts, listHidden } from '../lib/onboarding.js';
import { connectionsOpened } from '../lib/onboarding.js';   // v3.14.0 (Tor)
import { householdView, needsList, stageOf } from '../lib/household-state.js';
import { demoName, openDemoLeave } from './demo-leave.js';
import { demoBarHidden, showDemoBar } from './demo-banner.js';
import { openModal, pulseOnce } from './modal.js';
import { openSetupWizard } from './setup-wizard.js';
// v3.14.0 (Merge O7+O7b) — dieselbe Grafik je Handlung; Namen und Zustand der Stufen wie die Pfadleiste der Liste, der Name
// des Beispiels wie die Station im Assistenten (eine Quelle: lib/onboarding-map.js)
import { ACTION_ICONS, LIST_STAGES, stationNames } from '../lib/onboarding-map.js';
import { toastErr } from './toast.js';

export const BADGE_ID = 'household-state';
/** Mindestabstand zwischen zwei Abfragen nach einer Navigation (wie der Kopf-Hinweis bis O7b). */
export const MIN_GAP_MS = 4000;
/**
 * v3.14.0 — nach einer Änderung der Daten (api.js `et:data-written`, `et:badges-refresh`) neu zählen, ohne die
 * Mindestpause: „Alle speichern“ schickt mehrere Anfragen, sie zählen zusammen einmal, kurz nach der letzten.
 */
export const DATA_DEBOUNCE_MS = 150;
/** Die Liste für den äußeren Ring („eingerichtet“) höchstens so oft neu. */
const LIST_GAP_MS = 60000;

// ── Bild ─────────────────────────────────────────────────────────────
// 48er-Raster: Ring r 20; „eingerichtet“ innen r 18,5 und außen ein schmaler Ring r 22,5 mit Abstand dazwischen. Das Haus
// aus lib/icons.js `home` (24er-Raster), mittig und etwas größer.
const R = 20;
const C = 2 * Math.PI * R;
const RI = 18.5;
const RO = 22.5;
const CO = 2 * Math.PI * RO;
const HOUSE = 'M3 12l9-8.5 9 8.5M5.5 10.2V20.5h13V10.2';
const DOOR = 'M10 20.5v-6h4v6';
const CHECK = 'M9.2 15.6l1.9 1.9 3.8-4';
const BACK = 'M12 12.8a2.8 2.8 0 1 1-2.8 2.8M7.8 16.9l1.4-1.4 1.4 1.4';

const arc = (cls, r, c, f) => (f > 0
  ? `<circle class="${cls}" cx="24" cy="24" r="${r}" stroke-dasharray="${(f * c).toFixed(2)} ${c.toFixed(2)}" transform="rotate(-90 24 24)"/>`
  : '');

/**
 * Das Bild eines Zustands (Zier: aria-hidden; den Zustand sagt der Text).
 * @param {object} v  householdView()
 * @param {{size?: number}} [o]
 */
export function badgeSvg(v, { size = 32 } = {}) {
  if (!v) return '';
  const parts = [];
  if (v.state === 'new') {
    parts.push('<circle class="hs-track hs-track--dash" cx="24" cy="24" r="20"/>');
  } else if (v.state === 'demo') {
    parts.push('<circle class="hs-track" cx="24" cy="24" r="20"/><circle class="hs-stripe" cx="24" cy="24" r="20"/>');
  } else if (v.state === 'ready') {
    parts.push(`<circle class="hs-full" cx="24" cy="24" r="${RI}"/>`);
    parts.push(`<circle class="hs-outer-track" cx="24" cy="24" r="${RO}"/>${arc('hs-outer', RO, CO, v.outer?.ring || 0)}`);
  } else {
    parts.push(`<circle class="hs-track" cx="24" cy="24" r="20"/>${arc('hs-arc', R, C, v.ring || 0)}`);
  }
  const house = v.state === 'new' ? 'hs-house hs-house--dash' : 'hs-house';
  const inner = v.state === 'ready' ? `<path class="hs-mark" d="${CHECK}"/>`
    : v.state === 'restored' ? `<path class="hs-back" d="${BACK}"/>`
    : `<path class="${house}" d="${DOOR}"/>`;
  parts.push(`<g transform="translate(24 24) scale(1.15) translate(-12 -12)"><path class="${house}" d="${HOUSE}"/>${inner}</g>`);
  if (v.state === 'demo') parts.push('<circle class="hs-dot" cx="33" cy="33" r="4"/>');
  return `<svg class="hs__ring" width="${size}" height="${size}" viewBox="0 0 48 48" aria-hidden="true" focusable="false">${parts.join('')}</svg>`;
}

// ── Texte ────────────────────────────────────────────────────────────
const progress = (c) => t('onboarding.progress', c);
const stageName = (group) => t(LIST_STAGES.find(s => s.id === group)?.titleKey || `onboarding.group.${group}.title`);
/** Satz zur Stufe des äußeren Rings: „Stufe …“, wenn die Pfadleiste der Liste dort „jetzt“ sagt, „Nächste Stufe …“ bei „kommt“. */
const stageKey = (kind, outer) => `householdState.${kind}.${outer?.path === 'next' ? 'nextStage' : 'stage'}`;

/**
 * Texte eines Zustands: `label` (sichtbar), `sub` (zweite Zeile, nur in der Seitenleiste), `short` (Kopfleiste),
 * `aria` (Vorleser, beginnt mit „Hauszustand:“ und enthält den sichtbaren Text), `say` (ein Satz für die Karte).
 * @param {object} v  householdView()
 */
export function badgeTexts(v) {
  if (!v) return null;
  const c = v.count;
  let label, sub = '', short, detail = '', say, labelHtml = null;
  switch (v.state) {
    case 'new':
      label = t('householdState.new');
      short = label;
      detail = t('householdState.detail.new');
      say = rich(v.admin ? 'householdState.say.new' : 'householdState.say.newMember');
      break;
    case 'demo': {
      const name = demoName(v.persona);
      label = t(stationNames('demo', 'look').labelKey);   // „Beispiel“ wie die Station im Assistenten (Merge O7+O7b)
      sub = name;
      short = label;
      detail = t('demoBanner.title', { name });
      say = rich('demoBanner.introNoDate', { name });
      break;
    }
    case 'setup':
      label = t('onboarding.chip', c);
      short = t('onboarding.chipShort', c);
      detail = t('householdState.detail.setup', c);
      say = rich('householdState.say.setup', c);
      break;
    case 'ready':
      label = t('householdState.ready');
      short = '';
      detail = v.outer ? t(stageKey('detail', v.outer), { level: stageName(v.outer.group), ...v.outer }) : t('householdState.detail.ready');
      say = rich('householdState.say.ready');
      break;
    default:   // restored
      label = c ? `${t('onboarding.restore.group.title')} ${progress(c)}` : t('onboarding.restore.group.title');
      // die Zahl bricht nie auseinander (schmale Seitenleiste: „Wieder in Betrieb“ / „1 von 4“)
      if (c) labelHtml = `${escapeHtml(t('onboarding.restore.group.title'))} <span class="hs__n">${escapeHtml(progress(c))}</span>`;
      short = c ? t('onboarding.chipShort', c) : '';
      detail = c ? t('householdState.detail.restored', c) : '';
      say = rich(!v.admin ? 'householdState.say.restoredMember' : c ? 'householdState.say.restored' : 'householdState.say.restoredOpen', c || {});
  }
  const aria = `${t('householdState.aria', { state: label })}${detail ? `. ${detail}` : ''}`;
  return { label, labelHtml: labelHtml ?? escapeHtml(label), sub, short, aria, say };
}

// ── Knopf und Ort ────────────────────────────────────────────────────
let current = null;      // letzte Einstellungen mit household_state
let view = null;         // householdView() des gezeichneten Stands
let list = null;         // { key, at, res } die Liste, wo der Zustand sie braucht
let listing = null;      // laufende Ladung der Liste
let last = 0;
let running = null;
let mounted = false;
let seq = 0;             // jede Abfrage zählt; eine ältere Antwort überschreibt keinen neueren Stand

const sidebarLayout = () => !!(typeof window !== 'undefined' && window.matchMedia?.(NAV_SIDEBAR_QUERY)?.matches);

/** Der Knopf (einmal angelegt). */
function ensureBadge() {
  let el = document.getElementById(BADGE_ID);
  if (el) return el;
  el = document.createElement('button');
  el.type = 'button';
  el.id = BADGE_ID;
  el.className = 'hs';
  el.hidden = true;
  el.dataset.role = 'household-state';
  el.setAttribute('aria-haspopup', 'dialog');
  el.addEventListener('click', () => { openHouseholdCard().catch(e => toastErr(e.message)); });
  return el;
}

/**
 * An den Ort der Breite: Seitenleiste oben (vor der Navigation, die buildSidebar neu füllt) oder Kopfleiste neben dem Logo.
 * @param {boolean} [wide]  Seitenleisten-Layout (NAV_SIDEBAR_QUERY)
 */
export function placeHouseholdState(wide = sidebarLayout()) {
  const el = ensureBadge();
  const sidebar = document.getElementById('sidebar');
  const brand = document.querySelector('.topbar__brand');
  if (wide && sidebar) {
    const nav = document.getElementById('primary-nav');
    if (el.parentElement !== sidebar || el.nextElementSibling !== nav) sidebar.insertBefore(el, nav && nav.parentElement === sidebar ? nav : sidebar.firstChild);
  } else if (brand) {
    const home = brand.querySelector('.topbar__home');
    const after = home && home.parentElement === brand ? home.nextSibling : brand.firstChild;
    if (el.parentElement !== brand || el.previousElementSibling !== home) brand.insertBefore(el, after);
  }
  el.classList.toggle('hs--side', el.parentElement === sidebar);
  el.classList.toggle('hs--top', el.parentElement !== sidebar);
  return el;
}

/** Den Stand zeichnen (aus den letzten Einstellungen, der Liste und dem Gerät). */
function draw() {
  if (typeof document === 'undefined') return null;
  const el = ensureBadge();
  if (!el.isConnected) placeHouseholdState();
  const s = current || {};
  const hs = s.household_state || null;
  view = householdView({
    hs, demo: DEMO, persona: DEMO ? demoPersona() : null, marker: s.demo_household || null, role: sessionRole(),
    restore: list?.res?.restore || null,
    stage: hs?.state === 'ready' ? stageOf(list?.res, currentLevel()) : null,
    hidden: listHidden(),
  });
  return renderHouseholdState(view, el);
}

/**
 * Einen Stand in den Knopf schreiben (exportiert für die Tests).
 * @param {object|null} v  householdView()
 * @param {HTMLElement} [el]
 */
export function renderHouseholdState(v, el = ensureBadge()) {
  view = v;
  if (!v) { el.hidden = true; return el; }
  const x = badgeTexts(v);
  el.hidden = false;
  el.dataset.state = v.state;
  el.dataset.ring = v.ring === null ? '' : v.ring.toFixed(3);
  el.dataset.outer = v.outer ? v.outer.ring.toFixed(3) : '';
  el.classList.toggle('hs--quiet', v.quiet);
  el.classList.toggle('hs--done', v.state === 'ready');
  el.setAttribute('aria-label', x.aria);
  el.title = x.aria;
  el.innerHTML = `${badgeSvg(v, { size: 32 })}
    <span class="hs__text"><span class="hs__label" data-role="hs-text">${x.labelHtml}</span>${x.sub ? `<span class="hs__sub" data-role="hs-sub">${escapeHtml(x.sub)}</span>` : ''}</span>
    ${x.short ? `<span class="hs__short" data-role="hs-short" aria-hidden="true">${escapeHtml(x.short)}</span>` : ''}`;
  return el;
}

/** Schlüssel der Liste für einen Zustand: neu laden, wenn er wechselt (anderer Merker, andere Stufe oder Rolle). */
const listKeyOf = (s) => `${s?.household_state?.state || ''}|${s?.restore_followup?.at || ''}|${currentLevel()}|${sessionRole()}`;

/**
 * Die Liste laden, wo der Zustand sie braucht (needsList). „Wieder in Betrieb“: einmal je Merker; nimmt die Liste den
 * Merker weg, meldet lib/onboarding.js die neuen Einstellungen (et:settingschange), und der Knopf zeigt den neuen Zustand.
 */
async function ensureList({ force = false } = {}) {
  const s = current;
  const state = s?.household_state?.state;
  if (DEMO || !needsList(state, sessionRole())) { list = null; return null; }
  const key = listKeyOf(s);
  const fresh = list?.key === key && (state === 'restored' || Date.now() - list.at < LIST_GAP_MS);
  if (!force && fresh) return list.res;
  if (listing?.key === key) return listing.p;
  const p = loadSteps({ full: true }).catch(() => null).then(res => {
    if (listing?.p === p) listing = null;
    if (listKeyOf(current) !== key) return res;
    list = { key, at: Date.now(), res };
    draw();
    return res;
  });
  listing = { key, p };
  return p;
}

/**
 * Neu zählen: die Einstellungen frisch vom Server (oder mitgegeben), dann zeichnen und, wo nötig, die Liste laden.
 * @param {{force?: boolean, settings?: object|null, list?: boolean}} [o]
 *        force: Mindestpause übergehen; settings: schon bekannte Antwort (mit household_state); list: die Liste neu laden
 */
export function refreshHouseholdState({ force = false, settings = null, list: reload = false } = {}) {
  if (DEMO) { draw(); return Promise.resolve(view); }
  const now = Date.now();
  const known = settings && typeof settings === 'object' && 'household_state' in settings;
  if (!known && !force && (running || now - last < MIN_GAP_MS)) return running || Promise.resolve(view);
  if (!known) last = now;
  const my = ++seq;
  const p = (known ? Promise.resolve(settings) : appScope(() => api.settings()))
    .then(s => { if (my !== seq) return null; current = s; draw(); return ensureList({ force: reload }); })
    .then(() => view)
    .catch(() => view)
    .finally(() => { if (running === p) running = null; });
  if (!known) running = p;
  return p;
}

/**
 * Beim Start einhängen (orientation.js): an den Ort, zeichnen, und auf Navigation, Daten, Einstellungen, Stufe, Sprache
 * und Breite hören.
 * @param {object|null} [settings]  die Einstellungen vom Start (spart eine Abfrage)
 */
export function mountHouseholdState(settings = null) {
  if (typeof window === 'undefined') return;
  placeHouseholdState();
  if (!mounted) {
    mounted = true;
    window.addEventListener('et:route', () => { refreshHouseholdState(); });
    // v3.14.0 (Tor) — die Seite „Verbindungen“ oder eine Unterseite geöffnet: „Verbindungen prüfen“ ist erledigt (Öffnen genügt)
    window.addEventListener('et:route', (ev) => { if (ev.detail?.section === 'connections') connectionsOpened(); });
    // v3.14.0 — Daten geändert: immer neu zählen (bis dahin fiel die Abfrage in die Mindestpause einer Navigation, und
    // der Knopf blieb bei der alten Zahl, während die Karte „Erste Schritte“ schon weiter war)
    let pendingData = null;
    const afterData = () => {
      clearTimeout(pendingData);
      pendingData = setTimeout(() => { refreshHouseholdState({ force: true, list: true }); }, DATA_DEBOUNCE_MS);
    };
    window.addEventListener('et:badges-refresh', afterData);
    window.addEventListener('et:data-written', (ev) => {
      // Einstellungen melden ihren neuen Stand selbst (et:settingschange)
      if (!/^\/api\/settings(\/country)?$/.test(String(ev.detail?.path || ''))) afterData();
    });
    window.addEventListener('et:settingschange', (ev) => { refreshHouseholdState({ force: true, settings: ev.detail?.settings || null, list: true }); });
    window.addEventListener('et:levelchange', () => { refreshHouseholdState({ force: true, list: true }); });
    // v3.15.0 (#104) — die Punkte der Technik in „Erste Schritte“ folgen dem Schalter
    window.addEventListener('et:techchange', () => { refreshHouseholdState({ force: true, list: true }); });
    window.addEventListener('et:languagechange', () => { draw(); });
    window.addEventListener('et:onboarding-hidden', () => { draw(); });   // Liste auf der Übersicht ausgeblendet: leise
    const mq = window.matchMedia?.(NAV_SIDEBAR_QUERY);
    const move = (e) => placeHouseholdState(!!e.matches);
    if (mq?.addEventListener) mq.addEventListener('change', move); else mq?.addListener?.(move);
  }
  refreshHouseholdState({ force: true, settings });
}

// ── Karte ────────────────────────────────────────────────────────────
const btn = (act, ico, text, cls = 'btn--ghost') => `<button type="button" class="btn ${cls} btn--sm" data-act="${act}">${icon(ico, { size: 16 })} ${escapeHtml(text)}</button>`;

/**
 * Wo der Zustand „als Nächstes“ hinführt: im neuen Haus der Assistent, sonst der nächste Punkt der Liste.
 * v3.14.0 — ein Mitglied im neuen Haus: kein Knopf. Die Karte sagt, dass eine Person mit Verwalterrechten das Haus
 * einrichtet (bis dahin stand darunter der erste Punkt der Liste als Hauptknopf).
 */
function nextHtml(v, res) {
  if (v.state === 'demo') return '';
  if (v.state === 'new') return v.admin ? btn('hs-setup', 'home', t('start.setup.title'), 'btn--primary') : '';
  const next = res?.next;
  if (!next) return '';
  const { title } = itemTexts(next, res.facts?.utilities || []);
  return `<a class="btn btn--primary btn--sm" href="${escapeHtml(next.href)}" data-act="hs-next">${icon('rechts', { size: 16 })} ${escapeHtml(t('onboarding.nextButton', { title }))}</a>`;
}

/**
 * Inhalt der Karte (exportiert für die Tests).
 * @param {object} v   householdView()
 * @param {{res?: object|null, loading?: boolean, demo?: boolean, barHidden?: boolean}} [o]
 */
export function cardHtml(v, { res = null, loading = false, demo = DEMO, barHidden = false } = {}) {
  const x = badgeTexts(v);
  const actions = [];
  if (loading) actions.push(`<span class="muted small" data-role="hs-loading">${escapeHtml(t('common.loading'))}</span>`);
  else actions.push(nextHtml(v, res));
  if (v.state === 'demo') {
    if (demo) actions.push(btn('hs-other', 'haushalt', t('householdState.otherDemo')));
    else if (v.admin) actions.push(btn('hs-leave', ACTION_ICONS.leave, t('demoBanner.leave'), 'btn--primary'), btn('hs-other', 'haushalt', t('householdState.otherDemo')));
    if (!demo && barHidden) actions.push(btn('hs-bar', 'info', t('householdState.showBar')));
  }
  actions.push(`<a class="btn btn--ghost btn--sm" href="#/help/map?at=${escapeHtml(v.state)}" data-act="hs-where">${icon('merker', { size: 16 })} ${escapeHtml(t('householdState.where'))}</a>`);
  const stage = v.state === 'ready' && v.outer
    ? `<p class="small" data-role="hs-stage">${rich(stageKey('say', v.outer), { level: stageName(v.outer.group), done: v.outer.done, total: v.outer.total })}</p>` : '';
  const who = v.state === 'demo' && !demo && !v.admin ? `<p class="muted small" data-role="hs-admin-only">${escapeHtml(t('demoBanner.adminLeaves'))}</p>` : '';
  return `<div class="hs-card" data-role="hs-card" data-state="${escapeHtml(v.state)}">
      <div class="hs-card__head">${badgeSvg(v, { size: 48 })}
        <p class="hs-card__name"><strong data-role="hs-card-label">${escapeHtml(x.label)}</strong>${x.sub ? `<span class="muted small" data-role="hs-card-sub">${escapeHtml(x.sub)}</span>` : ''}</p>
      </div>
      <p data-role="hs-say">${x.say}</p>
      ${stage}${who}
      <p class="hs-card__actions" data-role="hs-actions">${actions.filter(Boolean).join(' ')}</p>
    </div>`;
}

/** Die Sitzung für den Assistenten (eigene Sprache einer angemeldeten Person, wie beim Start der App). */
const sessionNow = () => ({ user: sessionUser(), mode: sessionMode(), role: sessionRole() });

/**
 * Knöpfe der Karte. v3.14.0 (Merge O7+O7b) — Jeder Weg in den Assistenten schließt erst die Karte (nie ein Dialog über
 * dem Dialog). Den Fuß der Liste („Neu einrichten“, „Neu anfangen“, O7 D16) zeigt die Karte nicht noch einmal: im neuen
 * Haus führt „Mein Haus einrichten“ in den Assistenten, im Beispiel „Anderen Beispielhaushalt“, sonst die Liste selbst
 * (Übersicht, Hilfe über „Wo bin ich?“). Test tests/household-state.test.mjs.
 */
function wireCard(root, close) {
  const after = (fn) => () => { close(null); fn().catch(e => toastErr(e.message)); };
  root.querySelector('[data-act="hs-setup"]')?.addEventListener('click', after(() => openSetupWizard({ session: sessionNow() })));
  root.querySelector('[data-act="hs-leave"]')?.addEventListener('click', after(() => openDemoLeave()));
  root.querySelector('[data-act="hs-other"]')?.addEventListener('click', after(() => openSetupWizard({ session: sessionNow(), start: 'demo' })));
  root.querySelector('[data-act="hs-bar"]')?.addEventListener('click', (ev) => { showDemoBar(); ev.currentTarget.remove(); });
}

/** Die Karte des Hauszustands; lädt für den nächsten Schritt die Liste (nicht im Beispielhaushalt und in der Demo). */
export async function openHouseholdCard() {
  const v = view;
  if (!v) return null;
  const withList = !DEMO && v.state !== 'demo';
  let modalEl = null;
  let closeCard = null;
  // v3.14.0 — die nächste Aktion der Karte (der eine gefüllte Knopf) pulsiert einmal, sobald sie da ist: ohne Liste
  // (Beispielhaushalt) beim Öffnen, sonst nach dem Laden der Liste (bis dahin steht dort „Lädt …“, kein Knopf)
  const pulseCard = (root) => pulseOnce(root?.querySelector('[data-role="hs-actions"] .btn--primary'));
  const ctrl = openModal({
    title: t('householdState.name'),
    size: 'sm',
    body: cardHtml(v, { loading: withList, barHidden: demoBarHidden() }),
    footer: `<button type="button" class="btn btn--ghost" data-act="close">${icon('kreuz', { size: 16 })} ${escapeHtml(t('common.close'))}</button>`,
    onMount({ modalEl: m, close }) {
      modalEl = m;
      closeCard = close;
      m.querySelector('[data-act="close"]')?.addEventListener('click', () => close(null));
      wireCard(m, close);
      pulseCard(m);
      // ein Link führt weg: der Dialog geht mit (Navigation, kein Schritt zurück); auf dieselbe Adresse wie ein Schließen
      m.addEventListener('click', (ev) => {
        const a = ev.target.closest?.('a[href^="#/"]');
        if (a) close(null, a.getAttribute('href') === location.hash ? undefined : 'navigation');
      });
    },
  });
  if (!withList) return ctrl;
  const res = await loadSteps({ full: true }).catch(() => null);
  // die Karte lädt die ganze Liste: der Knopf zählt danach mit demselben Stand
  if (res && current && needsList(current.household_state?.state, sessionRole())) { list = { key: listKeyOf(current), at: Date.now(), res }; draw(); }
  const box = modalEl?.isConnected ? modalEl.querySelector('[data-role="hs-card"]') : null;
  if (box) {
    const fresh = document.createElement('div');
    fresh.innerHTML = cardHtml(view || v, { res, barHidden: demoBarHidden() });
    box.replaceWith(fresh.firstElementChild);
    wireCard(modalEl, closeCard);
    pulseCard(modalEl);
  }
  return ctrl;
}
