// =====================================================================
// v2.13.0 (Review UI-32, DOC-31) — Erste Schritte.
//
// v3.14.0 (Onboarding O3) — neu gefasst: eine Liste nach Stufen (Grundlagen,
// Erfahren, Experte, Nach Weg) mit Status je Punkt (geschafft, als Nächstes,
// kann noch nicht beginnen, optional), „Du bist hier“ an der Gruppe der eigenen
// Stufe und „Bereit für mehr?“, wenn sie fertig ist. Die Regeln stehen rein in
// lib/onboarding-steps.js (Tests ohne Server); hier der Stand des Haushalts aus
// den vorhandenen Lesewegen und die Darstellung für Übersicht, Hilfe und den
// Kopf-Hinweis. Ein Häkchen entsteht nur aus den Daten, nie von Hand.
//
// v3.14.0 (Onboarding O7) — oben die Pfadleiste Grundlagen → Erfahren → Experte (dieselbe Bauart wie im Assistenten,
// components/path-bar.js: erledigt, jetzt, offen, kommt; erledigte Stufen öffnen ihre Gruppe), jeder Punkt und Knopf
// mit Grafik (lib/onboarding-map.js), Erklärungen hinter ⓘ am Ort (components/info-toggle.js), Empfohlenes aus einer
// höheren Stufe in der eigenen Gruppe mit „gehört zu …“ (D10), im Fuß „Neu einrichten“ (D16; Mitglieder: „Meine
// Einstellungen“).
// =====================================================================
import { api, appScope } from '../api.js';
import { getSettings, getCountries, getUtilities, invalidateSettings } from '../state.js';
import { t, getLocale } from './i18n.js';
import { escapeHtml, todayIso, fmt } from './format.js';
import { rich } from './rich.js';
import { icon } from './icons.js';
import { currentLevel, sessionRole, saveLevel, sessionMode, sessionUser, LEVEL_ICONS, techShown } from './levels.js';
import { toastErr, toastOk } from '../components/toast.js';
import { openDemoLeave } from '../components/demo-leave.js';
import { wizardPlace } from '../components/household-reset.js';   // v3.14.0 (O2+O3) — der Weg „Neu einrichten“
import { infoToggle } from '../components/info-toggle.js';         // v3.14.0 (O6b, O7) — Erklärung je Punkt hinter ⓘ, am Ort
import { pathBarHtml } from '../components/path-bar.js';            // v3.14.0 (O7, D8) — Pfadleiste wie im Assistenten
import { confirmModal } from '../components/modal.js';
import { DEMO } from './demo-mode.js';
import { ACTION_ICONS, LIST_ICONS, LIST_STAGES, listStages } from './onboarding-map.js';   // v3.14.0 (O7, D7) — Grafik je Knopf und Punkt; Stufen (Merge O7+O7b)
import { deriveSteps, activeKeys, restoreMarker } from './onboarding-steps.js';
import { connectionsSetUp } from './onboarding-steps.js';   // v3.14.0 (Tor) — „Verbindungen prüfen“: Öffnen genügt
import { haConnected } from './onboarding-steps.js';        // v3.14.0 — Home Assistant verbunden: Token oder gelesen (eine Regel)
import { foldHtml, setFold } from './blocks.js';             // v3.15.0 (Feinschliff fs3, fs-F7) — zugeklappte Stufen im einen Aufklapper

let foldSeq = 0;   // eindeutige Kennungen, auch wenn die Liste zweimal auf einer Seite steht

export { deriveSteps, activeKeys } from './onboarding-steps.js';

/** Übersicht: die Liste ausgeblendet (je Gerät; in der Hilfe und über den Kopf-Hinweis bleibt sie erreichbar). */
export const HIDE_KEY = 'et-onboarding-hidden';
/** „Bereit für mehr?“ auf der Übersicht weggeklickt, je Stufe (`beginner`, `advanced`). */
export const MORE_KEY = 'et-onboarding-more-dismissed';

export function listHidden() {
  try { return localStorage.getItem(HIDE_KEY) === '1'; } catch { return false; }
}
export function setListHidden(on) {
  try { if (on) localStorage.setItem(HIDE_KEY, '1'); else localStorage.removeItem(HIDE_KEY); } catch { /* nur für diese Sitzung */ }
}
export function moreDismissed(level) {
  try { return (localStorage.getItem(MORE_KEY) || '').split(' ').includes(level); } catch { return false; }
}
export function dismissMore(level) {
  try { localStorage.setItem(MORE_KEY, [...new Set([...(localStorage.getItem(MORE_KEY) || '').split(' ').filter(Boolean), level])].join(' ')); }
  catch { /* nur für diese Sitzung */ }
}

const count = (x) => (Array.isArray(x) ? x.length : 0);

/**
 * Stand des Haushalts aus den Lesewegen, die es schon gibt (keine eigene Route):
 * Zähler aller Arten (`/api/meters-overview`), Ablesungen je Zähler
 * (`/api/readings-overview`), echte Verträge und Lieferungen je aktiver Art.
 * `full`: dazu, was nur die ganze Liste braucht (Termine, Mietverhältnis,
 * Viertelstunden, Posteingang, Home Assistant). Was ein Mitglied nicht lesen darf
 * (Home Assistant, KI), fragt es nicht.
 * @returns {Promise<import('./onboarding-steps.js').Facts & {demo: object|null}>}
 */
export async function loadFacts({ full = false, base = null } = {}) {
  const admin = sessionRole() !== 'member';
  // ohne Navigationssignal: Kopf-Hinweis und Liste teilen eine Ladung, die einen Seitenwechsel überlebt (api.js appScope)
  const A = (fn) => appScope(fn);
  // v3.15.0 (Feinschliff F6, A5-25) — `base`: die eben geladenen Grundlagen (Übersicht: erst die Grundlagen, dann die ganze
  // Liste). Zähler, Ablesungen und Verträge kommen dann von dort statt ein zweites Mal vom Server.
  const raw = base?._raw || null;
  const [settings, utilities, countries, metersOv, readingsOv] = await Promise.all([
    A(() => getSettings()).catch(() => ({})),
    A(() => getUtilities()).catch(() => []),
    A(() => getCountries()).catch(() => []),
    raw ? raw.metersOv : A(() => api.metersOverview()).catch(() => null),
    raw ? raw.readingsOv : A(() => api.readingsOverview()).catch(() => null),
  ]);
  const active = activeKeys(settings, utilities);
  const meters = {};
  for (const row of metersOv?.utilities || []) meters[row.utility] = (row.meters || []).filter(m => (m.active ?? true) !== false);
  const readings = {};
  // v3.14.0 (Tor) — dazu der Tag des letzten Stands (für „wartet“, waitsForTime)
  for (const r of readingsOv?.rows || []) readings[r.meter_id] = { count: Number(r.reading_count) || 0, period: !!r.last_period, last: r.last_reading?.date || null };
  const byKey = new Map((utilities || []).map(u => [u.key, u]));
  const withMeters = active.filter(k => (meters[k] || []).length);
  const contractKinds = withMeters.filter(k => byKey.get(k)?.reading_kind !== 'delivery' && byKey.get(k)?.has_contracts !== false);
  const deliveryKinds = withMeters.filter(k => byKey.get(k)?.reading_kind === 'delivery');
  const connectP = loadConnectFacts(settings, { full, admin, A, metersKnown: !!metersOv });   // v3.14.0 (O6b) — Zugänge, Schlüssel der KI
  const [contractLists, deliveryLists, reminders, tenancies, intervals, inbox, ha] = await Promise.all([
    Promise.all(contractKinds.map(k => (raw?.contracts?.has(k) ? raw.contracts.get(k) : A(() => api.contracts(k)).catch(() => [])))),
    Promise.all(deliveryKinds.map(k => A(() => api.deliveries(k)).catch(() => []))),
    full ? A(() => api.reminders()).catch(() => null) : null,
    full && settings?.wohnverhaeltnis === 'miete' ? A(() => api.tenancies()).catch(() => null) : null,
    full ? A(() => api.intervals()).catch(() => null) : null,
    full && settings?.inbox_hidden !== true ? A(() => api.inbox()).catch(() => null) : null,   // v3.15.0 (#104) — ausgeblendet: nicht fragen
    full && admin ? A(() => api.authStatus()).catch(() => null) : null,
  ]);
  const contracts = {};
  contractKinds.forEach((k, i) => {
    const real = (contractLists[i] || []).filter(c => !c.is_shadow);
    contracts[k] = { count: real.length, advance: real.some(c => Array.isArray(c.advance_payments) && c.advance_payments.length > 0) };
  });
  const deliveries = {};
  deliveryKinds.forEach((k, i) => { deliveries[k] = count(deliveryLists[i]); });
  // v3.14.0 (Tor) — Tankbuch je Tank mit Lieferung (nur die ganze Liste): Rate ja/nein und Start, für „wartet“ (tankWaitsFrom)
  const tanks = full ? await tankFacts(deliveryKinds.filter(k => deliveries[k] > 0), meters, A) : undefined;
  // Steht der Standort noch auf der Voreinstellung des Landes, rechnen Gradtage und Prognose mit dem Wetter eines anderen Orts
  const profile = (countries || []).find(c => c.code === settings?.country);
  const locationDefault = !!profile
    && Number(settings.latitude) === Number(profile.latitude)
    && Number(settings.longitude) === Number(profile.longitude);
  const out = {
    // v3.14.0 (Tor) — `today`: der Tag des Servers (household_state.today, Zeitzone der Installation), mit dem auch der
    // Hauszustand zählt; ohne ihn (älterer Server) die Ortszeit des Geräts wie das Vorgabedatum der Seite „Zählerstände“
    utilities: utilities || [], active, meters, readings, contracts, deliveries, settings: settings || {}, locationDefault,
    today: (typeof settings?.household_state?.today === 'string' && settings.household_state.today) || todayIso(),
    reminders: full ? count(reminders) : null,
    tenancies: full && settings?.wohnverhaeltnis === 'miete' ? count(tenancies) : null,
    intervals: full ? (intervals?.series || []).filter(s => (s.kind || 'energy') === 'energy').length : null,
    inbox: full ? count(inbox?.entries) : null,
    // v3.14.0 — verbunden nach der Regel des Servers (Token angelegt oder in den letzten 7 Tagen gelesen), wie die Zeile in
    // „Verbindungen“; bis dahin „Token schon benutzt“ (eine eigene Regel der Liste)
    ha: full && admin && ha ? { connected: haConnected(ha), enabled: !!ha.enabled, last_used_at: ha.last_used_at || null,
      last_read_at: ha.last_read_at || null } : null,
    demo: settings?.demo_household || null,
    ...(tanks ? { tanks } : {}),
    ...(await connectP),
  };
  // v3.15.0 (Feinschliff F6) — die Antworten selbst für eine folgende Ladung (`base`), nicht aufzählbar: Die Fakten bleiben,
  // wie Tests und deriveSteps sie kennen
  Object.defineProperty(out, '_raw', { value: { metersOv, readingsOv, contracts: new Map(contractKinds.map((k, i) => [k, contractLists[i]])) } });
  return out;
}

/**
 * v3.14.0 (Tor) — je Tank der Arten mit Lieferung: hat das Tankbuch eine Verbrauchsrate (`calibration` nicht `none`), und
 * wann beginnt der Tank (Stützstelle `start`). Fehlt eine Antwort, fehlt der Tank (dann wartet nichts, lib/onboarding-steps.js
 * tankWaitsFrom).
 * @returns {Promise<Object<string, {rate: boolean, start: string|null}>>}
 */
async function tankFacts(kinds, meters, A) {
  const list = kinds.flatMap(k => (meters[k] || []).map(m => [k, m.id]));
  const books = await Promise.all(list.map(([k, id]) => A(() => api.stockHistory(k, id)).catch(() => null)));
  const out = {};
  list.forEach(([, id], i) => {
    const b = books[i];
    if (!b || typeof b.calibration !== 'string') return;
    out[id] = { rate: b.calibration !== 'none', start: (b.anchors || []).find(a => a?.kind === 'start')?.date || null };
  });
  return out;
}

/**
 * v3.14.0 (O6b) — was die Verbindungen und „Wieder in Betrieb“ zusätzlich brauchen: ob die Anmeldung an ist (aus der
 * Sitzung; nach dem Einspielen frisch gefragt, sie kann seit dem Laden der Seite eingeschaltet sein), für Verwalter in der
 * ganzen Liste die Zugänge (`GET /api/users`: Personen ohne Zugang mit `has_account: false`; eine Person aus der Sicherung
 * mit dem Namen eines Zugangs ist dieselbe, wie beim Anlegen eines Zugangs auf dem Server, PeopleService::adoptableId) und,
 * nur mit Merker und eingeschalteter KI, die API-Schlüssel (`GET /api/auth/keys`, ohne Klartext). Was nicht ankommt, ist
 * null (dann nimmt die Liste den Merker nicht weg).
 * @returns {Promise<{login: boolean, people: {accounts: number, without: string[]}|null, aiKeys: object[]|null, metersKnown: boolean}>}
 */
async function loadConnectFacts(settings, { full, admin, A, metersKnown = true }) {
  if (!full || !admin) return { login: sessionMode() !== 'off', people: null, aiKeys: null, metersKnown };
  const restore = !!restoreMarker(settings?.restore_followup);
  const [users, keys, session] = await Promise.all([
    A(() => api.users()).catch(() => null),
    restore && settings?.mcp_enabled === true ? A(() => api.apiKeys()).catch(() => null) : null,
    restore ? A(() => api.session()).catch(() => null) : null,
  ]);
  const list = Array.isArray(users) ? users : null;
  const named = new Set((list || []).filter(u => u.has_account !== false).map(u => String(u.name || '').trim().toLowerCase()));
  return {
    login: (session?.mode || sessionMode()) !== 'off',
    people: list ? { accounts: list.filter(u => u.has_account !== false).length,
      without: list.filter(u => u.has_account === false && !named.has(String(u.name || '').trim().toLowerCase())).map(u => String(u.name || '')) } : null,
    aiKeys: Array.isArray(keys) ? keys : null,
    metersKnown,
  };
}

/**
 * Die Liste für diese Person (Stufe, Rolle). Gleichzeitige Aufrufe (Übersicht und
 * Kopf-Hinweis beim Start) teilen sich eine Ladung.
 */
let pending = null;
export function loadSteps({ full = false, base = null } = {}) {
  const key = full ? 'full' : 'basics';
  if (pending?.key === key || (pending && !full && pending.key === 'full')) return pending.p;
  // v3.15.0 (Feinschliff F6) — `base`: eben geladene Grundlagen (loadSteps), deren Antworten die ganze Liste übernimmt
  const p = loadFacts({ full, base: base?.facts || null }).then(facts => ({ facts, ...deriveSteps(facts, { level: currentLevel(), role: sessionRole(), tech: techShown() }) }));
  if (full) p.then(settleRestore).catch(() => {});   // v3.14.0 (O6b) — „Wieder in Betrieb“ fertig: Merker weg
  pending = { key, p };
  // nur gleichzeitige Aufrufe teilen sich die Ladung; danach gilt wieder der Stand des Servers (nichts Gemerktes)
  p.finally(() => { if (pending?.p === p) pending = null; }).catch(() => {});
  return p;
}

/** Namen der Arten als Aufzählung der Sprache („Strom, Wasser und Holzpellets“). */
function listOf(keys, utilities) {
  const labels = (keys || []).map(k => (utilities || []).find(u => u.key === k)?.label || k);
  return andList(labels);
}

/** Aufzählung der Sprache („Anna, Ben und Kim“). */
function andList(labels) {
  try { return new Intl.ListFormat(getLocale(), { type: 'conjunction' }).format(labels); } catch { return labels.join(', '); }
}

// ── v3.14.0 (O6b) — „Wieder in Betrieb“ und Verbindungen ─────────────────

let clearing = null;

/** Einstellungen neu holen und die Änderung melden (Kopf-Hinweis, Hauszustand). */
async function settingsChanged() {
  invalidateSettings();
  const settings = await getSettings();
  window.dispatchEvent(new CustomEvent('et:settingschange', { detail: { keys: ['restore_followup'], settings } }));
}

/** Kein Punkt „Wieder in Betrieb“ mehr offen (oder keiner traf zu): den Merker wegnehmen, einmal. */
function settleRestore(res) {
  if (!res?.restore?.complete || clearing) return clearing;
  clearing = api.restoreFollowupClear().then(settingsChanged).catch(() => {}).finally(() => { clearing = null; });
  return clearing;
}

let opening = null;

/**
 * v3.14.0 (Tor) — „Verbindungen prüfen“: Öffnen genügt, wie der Satz am Punkt sagt. Öffnet ein Verwalter nach dem
 * Einspielen die Seite „Verbindungen“ oder eine ihrer Unterseiten (components/household-state.js hört auf et:route mit dem
 * Bereich `connections`), solange der Punkt offen ist, gilt er als erledigt: derselbe Weg wie „Erledigt“ (Merker `done`,
 * POST /api/backup/followup). Danach melden sich die Einstellungen neu; ist dann nichts mehr offen, nimmt die Liste den
 * Merker weg (settleRestore). Nicht im Beispielhaushalt, nicht für Mitglieder, nicht ohne eingerichtete Verbindung (dann
 * gibt es den Punkt nicht).
 * @returns {Promise<void>|null}
 */
export function connectionsOpened() {
  if (DEMO || opening || sessionRole() !== 'admin') return opening;
  opening = getSettings().then(async (s) => {
    const m = restoreMarker(s?.restore_followup);
    if (!m || s?.demo_household || m.done.includes('connections') || !connectionsSetUp({ settings: s }).length) return;
    await api.restoreFollowupDone('connections');
    await settingsChanged();
  }).catch(() => {}).finally(() => { opening = null; });
  return opening;
}

/** Titel, Satz und Erklärung (ⓘ) der Punkte mit eigenem Schlüsselbereich (onboarding.restore.*, onboarding.connect.*). */
function keyedTexts(it) {
  const base = it.keyBase;
  const p = {};
  let text = `${base}.text`;
  // Token und Schlüssel der KI noch da (dieselbe Installation): nichts neu erzeugen, nur warten, bis sie wieder benutzt werden
  const kept = it.params?.stage === 'kept' ? 'Kept' : '';
  if (it.key === 'access') {
    if (it.params?.names?.length) p.list = andList(it.params.names);
    else text = `${base}.textAll`;
  }
  if (kept) text = `${base}.textKept`;
  if (it.params?.list?.length) p.list = andList(it.params.list.map(k => t(`onboarding.restore.conn.${k}`)));
  return { title: t(`${base}.title${kept}`), text: rich(text, p), label: '', info: t(`${base}.info${kept}`) };
}

/**
 * Titel und Satz eines Punkts.
 * @param {{admin?: boolean}} [o]  v3.14.0 — ein Mitglied: kein Weg, den nur Verwalter haben
 */
export function itemTexts(it, utilities = [], { admin = sessionRole() !== 'member' } = {}) {
  if (it.keyBase) return keyedTexts(it);   // v3.14.0 (O6b)
  const label = it.utility ? ((utilities || []).find(u => u.key === it.utility)?.label || it.utility) : '';
  const base = `onboarding.item.${it.id}`;
  let text = `${base}.text`;
  const p = { utility: label };
  if (it.id === 'household' && it.params?.missing?.length) { text = `${base}.textMissing`; p.list = listOf(it.params.missing, utilities); }
  // v3.14.0 (O2+O3) — ganz ohne Zähler (etwa nach „Leer anfangen“): erst die Arten wählen, dort oder mit dem Assistenten
  // v3.14.0 — ein Mitglied hat „Neu einrichten“ nicht (Einstellungen → Für dich zeigt ihm „Meine Einstellungen“, und der
  // fragt nur Sprache und Stufe): der Satz nennt dann, wer mit Fragen einrichtet, statt eines Wegs der Verwalter
  if (it.id === 'household' && it.params?.stage === 'choose') {
    text = `${base}.textChoose${admin ? '' : 'Member'}`;
    p.place = `${t('nav.household')} → ${t('household.utilities.title')}`;
    if (admin) p.wizard = wizardPlace();
    // v3.14.0 (O6, E3) — leer angefangen: keine Art eingeschaltet
    if (!it.params?.missing?.length) p.list = t('household.utilities.noneChosen');
  }
  if (it.id === 'secondReading' && it.status !== 'done' && it.params?.missing?.length) { text = `${base}.textMissing`; p.list = listOf(it.params.missing, utilities); }
  // v3.14.0 (Tor) — wartet: was von selbst kommt und wann „Zu tun“ an die nächste Ablesung erinnert
  if (it.id === 'secondReading' && it.status === 'waiting') {
    text = `${base}.textWaiting`; p.todo = t('nav.todo'); p.date = it.params?.remindOn ? fmt.date(it.params.remindOn) : '–';
  }
  if (it.id === 'delivery') text = `${base}.text${it.params?.stage === 'tank' ? 'Tank' : 'Delivery'}`;
  // v3.14.0 (Tor) — Tank ohne Rate: der Verbrauch kommt mit dem nächsten Peilstand, frühestens ab dem genannten Tag
  if (it.id === 'delivery' && it.status === 'waiting') { text = `${base}.textWaiting`; p.date = it.params?.from ? fmt.date(it.params.from) : '–'; }
  if (it.id === 'homeAssistant') text = `${base}.text${it.params?.stage === 'map' ? 'Map' : 'Connect'}`;
  if (it.id === 'contract' && it.reason === 'rent') text = `${base}.textRent`;
  // v3.14.0 — Balkonkraftwerk: wo der Anteil steht; hinter ⓘ die Zäsur am Stromzähler (im Zählerdialog ab Stufe Experte)
  if (it.id === 'selfConsumption') {
    p.place = `${t('nav.household')} → ${t('household.utilities.title')} → ${t('settings.group.pv.title')}`;
    return { title: t(`${base}.title`, p), text: rich(text, p), label,
      info: t(`${base}.info`, { section: t('meters.baseline.title'), level: t('level.expert') }) };
  }
  return { title: t(`${base}.title`, p), text: rich(text, p), label };
}

function itemHtml(it, n, utilities, context = 'help', admin = sessionRole() !== 'member') {
  const { title, text, label, info } = itemTexts(it, utilities, { admin });
  const mark = it.status === 'done' ? icon('haken', { size: 16 }) : it.status === 'blocked' ? icon('schloss', { size: 16 })
    : it.status === 'waiting' ? icon('warten', { size: 16 }) : String(n);
  const tag = it.status === 'next' ? `<span class="onb-tag onb-tag--next">${escapeHtml(t('onboarding.status.next'))}</span>`
    : it.status === 'blocked' ? `<span class="onb-tag onb-tag--blocked">${escapeHtml(t('onboarding.status.blocked'))}</span>`
    : it.status === 'waiting' ? `<span class="onb-tag onb-tag--waiting">${escapeHtml(t('onboarding.status.waiting'))}</span>`
    : it.status === 'optional' ? `<span class="muted small">(${escapeHtml(t('onboarding.optional'))})</span>`
    : '';
  const extra = [it.recommended && it.status !== 'done' ? `<span class="onb-tag">${escapeHtml(t('onboarding.recommended'))}</span>` : '',
    it.experimental ? `<span class="onb-tag">${escapeHtml(t('onboarding.experimental'))}</span>` : '',
    // v3.14.0 (O7, D10) — aus einer höheren Stufe hierher geholt: wohin der Punkt gehört
    it.shownIn ? `<span class="onb-tag onb-tag--from" data-role="belongs-to">${escapeHtml(t('onboarding.belongsTo', { group: t(`onboarding.group.${it.group}.title`) }))}</span>` : ''].join('');
  // v3.14.0 (O7, D7) — jeder Punkt mit Grafik (vor dem Titel, ohne Leerraum: der Titel bleibt der Text des Links)
  const glyph = icon(LIST_ICONS[it.id] || 'neutral', { size: 16, cls: 'onb-item__icon' });
  // „kann noch nicht beginnen“: kein Link, dafür der Grund
  // v3.14.0 — der Punkt „Als Nächstes“ ist der eine gefüllte Knopf der Liste (ohne Puls: die Liste ist kein Schritt und
  // kein Dialog); im Willkommen führt schon dessen Hauptknopf dorthin (stepsHtml `nextButton: false` → `plainNext`)
  const asButton = it.status === 'next' && !it.plainNext;
  const head = it.status === 'blocked' ? `<span class="onb-title">${glyph}${escapeHtml(title)}</span>` :
    `<a${asButton ? ' class="btn btn--primary btn--sm onb-next" data-act="onb-next"' : ''} href="${escapeHtml(it.href)}">${glyph}${escapeHtml(title)}</a>`;
  const reason = it.status === 'blocked' && (it.reason || it.reasonKey) ? `<span class="small onb-reason" data-role="reason">${escapeHtml(t(it.reasonKey || `onboarding.reason.${it.reason}`, { utility: label }))}</span>` : '';
  // v3.14.0 (O6b, O7) — Erklärung hinter ⓘ, klappt unter dem Punkt auf; „Wieder in Betrieb“ lässt sich von Hand erledigen
  const why = info ? infoToggle(`onb-${context}-${it.id}${it.utility ? `-${it.utility}` : ''}`, title, `<p>${escapeHtml(info)}</p>`, { role: 'item-info' }) : null;
  // v3.14.0 (Tor) — wartet: die Erinnerung, die es schon gibt („Zu tun“), und der Weg zu einer eigenen (Termine)
  const wait = it.status === 'waiting'
    ? `<span class="onb-wait"><a class="btn btn--ghost btn--sm" href="#/todo/dates" data-act="onb-remind">${icon('kalender', { size: 16 })}<span>${escapeHtml(t('onboarding.item.secondReading.remind'))}</span></a></span>` : '';
  const byHand = it.manual && it.status !== 'done'
    ? `<span class="onb-byhand"><button type="button" class="btn btn--ghost btn--sm" data-act="onb-restore-done" data-key="${escapeHtml(it.key)}" aria-label="${escapeHtml(t('onboarding.restore.doneLabel', { title }))}">${icon(ACTION_ICONS.done, { size: 16 })}<span>${escapeHtml(t('onboarding.restore.done'))}</span></button></span>` : '';
  return `
      <li class="setup-list__item setup-list__item--${it.status}${it.status === 'done' ? ' setup-list__item--done' : ''}" data-step="${escapeHtml(it.id)}"${it.utility ? ` data-utility="${escapeHtml(it.utility)}"` : ''} data-status="${it.status}"${it.shownIn ? ` data-from="${escapeHtml(it.group)}"` : ''}>
        <span class="setup-list__mark" aria-hidden="true">${mark}</span>
        <span class="setup-list__body">
          <span>${head}${why ? why.button : ''} ${tag}${extra}</span>
          ${reason || `<span class="muted small">${text}</span>`}${why ? why.body : ''}${wait}${byHand}
        </span>
        <span class="sr-only">${escapeHtml(t(`onboarding.status.${it.status}`))}</span>
      </li>`;
}

/** Stufen der Liste, die die Pfadleiste zeigt (in dieser Reihenfolge; Quelle lib/onboarding-map.js LIST_STAGES). */
export const PATH_GROUPS = LIST_STAGES.map(s => s.id);

/**
 * v3.14.0 (O7, D8) — Pfadleiste der Liste: Grundlagen → Erfahren → Experte. „Jetzt“ ist die eigene Stufe (wie „Du bist
 * hier“); darunter erledigt (alles Gezählte geschafft oder nichts zu zählen) oder offen, darüber „kommt“.
 * v3.14.0 (Merge O7+O7b) — Zustand und Name aus lib/onboarding-map.js (listStages), wie der Hauszustand oben.
 * @returns {Array<{id: string, n: number, label: string, title: string, state: string, go: boolean}>}
 */
export function listPathStations(res) {
  return listStages(res?.groups).map(s => {
    const name = t(s.titleKey);
    return { id: s.id, n: s.n, label: name, title: name, state: s.state, go: s.state === 'done' };
  });
}

/**
 * Die Liste als HTML.
 * @param {object} res   loadSteps()
 * @param {{context?: 'dashboard'|'help'|'dialog', admin?: boolean, nextButton?: boolean}} [o]  nextButton (v3.14.0): der Punkt
 *        „Als Nächstes“ als gefüllter Knopf; aus, wo daneben schon ein Hauptknopf dorthin führt (Willkommen)
 */
/**
 * v3.15.0 (Feinschliff F4, E76 R5) — nur der nächste Schritt, gezeichnet wie in der Liste (Nummer, Grafik, Knopf), für die
 * zugeklappte Karte „Erste Schritte“ der Übersicht. Leer ohne nächsten Schritt.
 */
export function nextStepHtml(res, { context = 'dashboard', admin = sessionRole() !== 'member' } = {}) {
  const it = res?.next;
  if (!it) return '';
  const n = (res.groups || []).flatMap(g => g.items || []).indexOf(it) + 1;
  return `<ol class="setup-list onb-next-only" data-role="onb-next-step">${itemHtml(it, n > 0 ? n : 1, res?.facts?.utilities || [], context, admin)}</ol>`;
}

export function stepsHtml(res, { context = 'help', admin = sessionRole() !== 'member', only = null, nextButton = true } = {}) {
  const utilities = res?.facts?.utilities || [];
  let n = 0;
  const groupHtml = (g) => {
    // v3.14.0 (O6b) — „Wieder in Betrieb“ mit eigenem Schlüsselbereich und „Ausblenden“ (nimmt den Merker weg)
    const gk = g.id === 'restore' ? { title: 'onboarding.restore.group.title', text: 'onboarding.restore.group.text' }
      : { title: `onboarding.group.${g.id}.title`, text: `onboarding.group.${g.id}.text` };
    const head = `<span class="onb-group__name">${escapeHtml(t(gk.title))}</span>
      ${g.here ? `<span class="onb-here" data-role="here">${icon('merker', { size: 14 })} ${escapeHtml(t('onboarding.here'))}</span>` : ''}
      ${g.total ? `<span class="muted small onb-group__count">${escapeHtml(t('onboarding.progress', { done: g.done, total: g.total }))}</span>` : ''}`;
    const body = `<p class="muted small onb-group__text">${rich(gk.text)}</p>
      <ol class="setup-list">${(nextButton ? g.items : g.items.map(i => (i.status === 'next' ? { ...i, plainNext: true } : i)))
        .map(it => itemHtml(it, ++n, utilities, context, admin)).join('')}</ol>
      ${g.id === 'restore' ? `<p class="onb-foot"><button type="button" class="btn btn--ghost btn--sm" data-act="onb-restore-dismiss">${icon(ACTION_ICONS.hide, { size: 16 })}<span>${escapeHtml(t('onboarding.restore.dismiss'))}</span></button></p>` : ''}
      ${g.here && res.more ? moreHtml(res.more, { quiet: !!res.next }) : ''}`;
    // v3.15.0 (Feinschliff fs3, fs-F7) — eine zugeklappte Stufe im einen Aufklapper der App statt eines rohen <details>
    return g.open
      ? `<section class="onb-group${g.here ? ' onb-group--here' : ''}" data-group="${g.id}"><h3 class="onb-group__title">${head}</h3>${body}</section>`
      : foldHtml({ id: `onb-group-${g.id}-${context}-${++foldSeq}`, level: 3, cls: `onb-group${g.here ? ' onb-group--here' : ''}`, headCls: 'onb-group__title',
        data: { group: g.id }, titleHtml: head, body });
  };
  const foot = [];
  // v3.14.0 (O7, D16) — „Neu einrichten“ aus der Liste (Übersicht, Hilfe, Dialog); Mitglieder: „Meine Einstellungen“,
  // in der öffentlichen Demo die Wahl des Beispielhaushalts (dorthin führt der Assistent dort)
  const again = DEMO ? 'start.demoPick.title' : admin ? 'setup.restart' : 'setup.member.title';
  foot.push(`<button type="button" class="btn btn--ghost btn--sm" data-act="onb-restart">${icon(ACTION_ICONS.restart, { size: 16 })}<span>${escapeHtml(t(again))}</span></button>`);
  // v3.14.0 (O3, Nachtrag O1) — markierter Beispielhaushalt: verlassen; sonst (auch ein Beispiel von vor diesem Stand,
  // ohne Markierung) „Neu anfangen“ — beides nur für Verwalter (der Server lässt nur sie)
  if (admin && res?.facts?.demo) foot.push(`<button type="button" class="btn btn--ghost btn--sm" data-act="onb-leave">${icon(ACTION_ICONS.leave, { size: 16 })}<span>${escapeHtml(t('demoBanner.leave'))}</span></button>`);
  else if (admin) foot.push(`<span class="muted small">${escapeHtml(t('onboarding.restart'))}</span> <a class="btn btn--ghost btn--sm" href="#/settings/data?reset=1" data-act="onb-reset">${icon(ACTION_ICONS.reset, { size: 16 })}<span>${escapeHtml(t('onboarding.restartLink'))}</span></a>`);
  if (only) foot.length = 0;   // v3.14.0 (O6b) — nur „Wieder in Betrieb“: ohne Neu anfangen
  // v3.14.0 (O6b) — `only`: nur diese Gruppen (Übersicht mit fertigen Grundlagen: „Wieder in Betrieb“); fertig: nicht mehr
  const shown = (res?.groups || []).filter(g => (!only || only.includes(g.id)) && !(g.id === 'restore' && res?.restore?.complete));
  // v3.14.0 (O7, D8) — Pfadleiste oben (nicht, wenn nur „Wieder in Betrieb“ steht)
  const path = only ? [] : listPathStations(res);
  return `<div class="onboarding onboarding--${context}" data-role="onboarding" data-context="${escapeHtml(context)}"${only ? ` data-only="${escapeHtml(only.join(' '))}"` : ''}>
    ${path.length ? pathBarHtml(path, { label: t('onboarding.path.label') }) : ''}
    ${shown.map(groupHtml).join('')}
    ${foot.length ? `<p class="onb-foot">${foot.join(' ')}</p>` : ''}
  </div>`;
}

/**
 * Knöpfe der Liste: „Bereit für mehr?“ wechselt die Stufe (erst auf Klick), „Beispielhaushalt verlassen“ öffnet den
 * Dialog. Ein Link in einem Dialog schließt ihn über den Router (Navigation).
 * @param {Element} root
 */
export function wireSteps(root) {
  root?.querySelector('[data-act="onb-raise"]')?.addEventListener('click', (ev) => {
    const level = ev.currentTarget.closest('[data-level]')?.dataset.level;
    if (!level) return;
    saveLevel(level).catch(e => toastErr(e.message));
  });
  root?.querySelector('[data-act="onb-leave"]')?.addEventListener('click', () => {
    openDemoLeave().catch(e => toastErr(e.message));
  });
  // v3.14.0 (O7, D16) — Neu einrichten: derselbe Assistent wie unter Einstellungen › Für dich (Ergänzen, Mitglieder: Meine
  // Einstellungen); geladen erst beim Klick
  root?.querySelectorAll('[data-act="onb-restart"]').forEach(b => b.addEventListener('click', () => {
    const session = { user: sessionUser(), mode: sessionMode(), role: sessionRole() };
    import('../components/setup-wizard.js').then(m => m.openSetupWizard({ session })).catch(e => toastErr(e.message));
  }));
  // v3.14.0 (O7, D8) — Pfadleiste: eine erledigte Stufe öffnet ihre Gruppe
  root?.querySelectorAll('[data-act="onb-station"]').forEach(b => b.addEventListener('click', (ev) => {
    const box = ev.currentTarget.closest('[data-role="onboarding"]');
    const group = box?.querySelector(`[data-group="${ev.currentTarget.dataset.goto}"]`);
    if (!group) return;
    if (group.matches('.fold')) setFold(group, true);   // v3.15.0 (Feinschliff fs3, fs-F7)
    group.scrollIntoView?.({ block: 'start', behavior: 'smooth' });
    group.querySelector('.onb-group__title')?.setAttribute('tabindex', '-1');
    group.querySelector('.onb-group__title')?.focus?.();
  }));
  wireRestore(root);
}

/**
 * v3.14.0 (O6b) — „Wieder in Betrieb“: „Erledigt“ je Punkt (im Merker, für alle Verwalter) und „Ausblenden“ (Merker weg,
 * nach Rückfrage). Danach zeichnet sich die Liste an ihrem Platz neu (dieselbe Darstellung, dieselben Gruppen).
 * @param {Element} root
 */
function wireRestore(root) {
  const redraw = (box, res) => {
    if (!box?.isConnected) return;
    const only = box.dataset.only ? box.dataset.only.split(' ') : null;
    const card = box.closest('[data-role="onboarding-card"]');
    // auf der Übersicht nur „Wieder in Betrieb“, und die ist fertig: die Karte geht
    if (card && only && !res.groups.some(g => only.includes(g.id) && !(g.id === 'restore' && res.restore?.complete))) { card.remove(); return; }
    const parent = box.parentElement;
    box.outerHTML = stepsHtml(res, { context: box.dataset.context || 'help', only });
    if (parent) wireSteps(parent);
  };
  root?.querySelectorAll('[data-act="onb-restore-done"]').forEach(btn => btn.addEventListener('click', async (ev) => {
    const b = ev.currentTarget;
    const box = b.closest('[data-role="onboarding"]');
    b.disabled = true;
    try {
      await api.restoreFollowupDone(b.dataset.key);
      await settingsChanged();
      const res = await loadSteps({ full: true });
      toastOk(t(res.restore?.complete ? 'onboarding.restore.allDone' : 'onboarding.restore.doneToast'));
      redraw(box, res);
    } catch (e) { b.disabled = false; toastErr(e.message); }
  }));
  root?.querySelector('[data-act="onb-restore-dismiss"]')?.addEventListener('click', async (ev) => {
    const box = ev.currentTarget.closest('[data-role="onboarding"]');
    // v3.14.0 (Tor) — Rückfrage des Einstiegs: die Bestätigung ist der eine gefüllte Knopf und pulsiert beim Öffnen einmal
    const ok = await confirmModal({ title: t('onboarding.restore.dismissTitle'), message: t('onboarding.restore.dismissMsg'),
      confirmLabel: t('onboarding.restore.dismiss'), pulse: true });
    if (!ok) return;
    try {
      await api.restoreFollowupClear();
      await settingsChanged();
      toastOk(t('onboarding.restore.dismissed'));
      redraw(box, await loadSteps({ full: true }));
    } catch (e) { toastErr(e.message); }
  });
}

/**
 * „Bereit für mehr?“ — nur ein Vorschlag, gewechselt wird erst auf Klick.
 * v3.14.0 — `quiet`: steht in der Liste schon ein Punkt „Als Nächstes“ (nach dem Einspielen „Wieder in Betrieb“), ist er
 * der eine gefüllte Knopf, und „Zu … wechseln“ bleibt still.
 */
export function moreHtml(more, { dismiss = false, quiet = false } = {}) {
  const name = t(`level.${more.level}`);
  return `<div class="infobox infobox--info infobox--zeile onb-more" role="note" data-role="onb-more" data-level="${escapeHtml(more.level)}">
    <span><strong>${escapeHtml(t('onboarding.more.title'))}</strong> ${rich(`onboarding.more.text.${more.level}`)}</span>
    <span class="infobox__aktion">
      <button type="button" class="btn btn--sm${quiet ? '' : ' btn--primary'}" data-act="onb-raise">${icon(LEVEL_ICONS[more.level] || 'stufe2', { size: 16 })}<span>${escapeHtml(t('onboarding.more.switch', { level: name }))}</span></button>
      ${dismiss ? `<button type="button" class="btn btn--sm btn--ghost" data-act="onb-more-dismiss">${icon(ACTION_ICONS.close, { size: 16 })}<span>${escapeHtml(t('level.hint.dismiss'))}</span></button>` : ''}
    </span>
  </div>`;
}
