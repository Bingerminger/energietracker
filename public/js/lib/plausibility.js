// =====================================================================
// v2.6.0 — Plausibilitätsprüfung bei der Erfassung eines Zählerstands
// (Review 2026-09-24).
//
// Nichts davon blockiert: Zählertausch, Überlauf und Nachträge sind
// legitim. Ein Tippfehler („12345" statt „1234,5") soll aber nicht still in
// Kosten, Prognose und Effizienzklasse wandern, sondern eine Rückfrage
// auslösen — bevor gespeichert wird.
//
//   future     Datum liegt in der Zukunft
//   sameDay    für den Tag gibt es schon einen Stand → ersetzen statt doppeln
//   lower      kleiner als der vorige Stand → Zählertausch nicht erfasst?
//   jump       Tagesverbrauch seit dem vorigen Stand > 3 × typisch
//              v3.13.0 (#65): bei Heizarten mit Temperaturen über der Erwartung
//              nach dem Wetter (`expected`, GET …/reading-expectation)
//   magnitude  mehr als 10 × der vorige Stand (solange kein typischer
//              Tagesverbrauch bekannt ist — „Komma vergessen")
//
// Das Backend prüft unabhängig davon nach dem Speichern (eingeklemmte
// Ausreißer, Verdacht aus Home Assistant) und meldet das als `warnings` —
// siehe ConsumptionService::plausibleReadings().
// =====================================================================
import { t, tp } from './i18n.js';
import { fmt, escapeHtml } from './format.js';
import { openModal } from '../components/modal.js';

export const JUMP_FACTOR = 3;

const DAY_MS = 86400000;
const daysBetween = (a, b) => Math.round((Date.parse(b) - Date.parse(a)) / DAY_MS);

/**
 * Typischer Tagesverbrauch: Median der letzten ≤ 10 Intervalle desselben
 * Geräts, mindestens zwei — dieselbe Regel wie ReadingService::typicalPerDay().
 * Geplante und verdächtige Stände zählen nicht mit.
 *
 * @param {Array<{date:string, counter:number, device_id?:string, is_future?:boolean, is_suspect?:boolean}>} readings
 * @returns {number|null}
 */
export function typicalPerDay(readings) {
  const real = (readings || [])
    .filter(r => r && !r.is_future && !r.is_suspect && /^\d{4}-\d{2}-\d{2}$/.test(r.date || ''))
    .sort((a, b) => a.date.localeCompare(b.date));
  const rates = [];
  for (let i = real.length - 1; i > 0 && rates.length < 10; i--) {
    const a = real[i - 1], b = real[i];
    if ((a.device_id ?? null) !== (b.device_id ?? null)) continue;
    const days = daysBetween(a.date, b.date);
    const diff = Number(b.counter) - Number(a.counter);
    if (days >= 1 && diff >= 0) rates.push(diff / days);
  }
  if (rates.length < 2) return null;
  rates.sort((x, y) => x - y);
  const n = rates.length;
  return n % 2 ? rates[(n - 1) / 2] : (rates[n / 2 - 1] + rates[n / 2]) / 2;
}

/** v3.15.0 (#111, L-Z111d) — Rundungsspielraum an End- und Anfangsstand, eine Einheit (MeterService::SWAP_ROUNDING) */
const SWAP_ROUNDING = 1;

/**
 * v3.15.0 (#111, L-Z111) — Gehört ein Stand AM Tauschtag noch dem alten Gerät? Wie MeterService::deviceFor: wenn er
 * näher am Endstand des an diesem Tag ausgebauten Geräts liegt als am Anfangsstand des eingebauten `dev`; sonst, bei
 * Gleichstand und ohne Stand oder Endstand nicht (der Tauschtag gehört dem neuen Gerät).
 */
function oldOnSwapDay(meter, dev, date, counter) {
  const c = counter == null || counter === '' ? NaN : Number(counter);
  if (!Number.isFinite(c)) return false;
  const old = (meter?.devices || []).find(d => d && d.removed_on === date && d.final_counter != null && d.final_counter !== ''
    && Number.isFinite(Number(d.final_counter)));
  if (!old) return false;
  const init = dev.initial_counter == null || dev.initial_counter === '' || !Number.isFinite(Number(dev.initial_counter)) ? 0 : Number(dev.initial_counter);
  const fin = Number(old.final_counter);
  // L-Z111b/L-Z111d — Grenzen mit Rundungsspielraum wie MeterService::deviceFor: über dem Endstand des alten um mehr als
  // min(1, |Endstand − Anfangsstand| / 4) nie das alte, unter dem Anfangsstand des neuen um mehr als 1 nie das neue
  // Gerät; innerhalb und wenn beide greifen die Nähe (B2)
  const aboveOld = c > fin + Math.min(SWAP_ROUNDING, Math.abs(fin - init) / 4);
  const belowNew = c < init - SWAP_ROUNDING;
  if (aboveOld && !belowNew) return false;
  if (belowNew && !aboveOld) return true;
  return Math.abs(c - fin) < Math.abs(c - init);
}

/**
 * Wurde zwischen zwei Daten ein neues Gerät eingebaut? Dann sind „kleiner"
 * und „Sprung" keine Auffälligkeit, sondern der Tausch selbst.
 * v3.15.0 (#111) — mit den Ständen (`fromCounter`, `toCounter`) wie die App beim Speichern (MeterService::changesDevice):
 * Der Endstand des alten Zählers am Tauschtag gehört noch zum alten Gerät. Ohne Stände nur nach dem Datum wie bisher.
 */
export function deviceChangedBetween(meter, fromDate, toDate, fromCounter = null, toCounter = null) {
  return (meter?.devices || []).some(d => {
    if (!d?.installed_on) return false;
    // Einbau im Abstand; am Tag des neuen Stands nicht, wenn dieser der Endstand des alten Zählers ist
    if (d.installed_on > fromDate && d.installed_on <= toDate) return !(d.installed_on === toDate && oldOnSwapDay(meter, d, toDate, toCounter));
    // Einbau am Tag des vorigen Stands, der der Endstand des alten Zählers ist: Der Tausch liegt dazwischen
    return d.installed_on === fromDate && fromDate < toDate && oldOnSwapDay(meter, d, fromDate, fromCounter);
  });
}

/**
 * v3.12.0 — voriger und nächster Stand zum gewählten Datum: eine Regel für den Dialog „+ Ablesung“ und die
 * Seite „Zählerstände“. Bis dahin prüfte die Seite nur gegen den letzten Stand; ein Nachtrag zwischen zwei
 * Ständen hatte dort weder Vorgänger noch Nachfolger und ging ohne Rückfrage durch. Geplante Stände zählen
 * nicht, ein verdächtiger nicht als nächster (er zählt bis zur Bestätigung nicht).
 *
 * @param {Array<{date:string, counter:number, is_future?:boolean, is_suspect?:boolean}>} readings  Stände des Zählers
 * @param {?{devices?: Array}} meter  Zähler mit Geräten (für einen Tausch dazwischen)
 * @param {string} date  gewähltes Datum (YYYY-MM-DD)
 * @param {?number} [value]  v3.15.0 (#111) — der eingegebene Stand (Tauschtag: Endstand des alten oder Anfang des neuen)
 * @returns {{prev: ?object, next: ?object, deviceChanged: boolean, nextDeviceChanged: boolean}}
 */
export function neighbours(readings, meter, date, value = null) {
  const real = (readings || []).filter(r => r && !r.is_future && /^\d{4}-\d{2}-\d{2}$/.test(r.date || ''))
    .sort((a, b) => a.date.localeCompare(b.date));
  const prev = real.filter(r => r.date < date).at(-1) || null;
  const next = real.find(r => !r.is_suspect && r.date > date) || null;
  return {
    prev, next,
    deviceChanged: prev ? deviceChangedBetween(meter, prev.date, date, prev.counter, value) : false,
    nextDeviceChanged: next ? deviceChangedBetween(meter, date, next.date, value, next.counter) : false,
  };
}

/**
 * v3.15.1 (#152) — Die Stände, neben denen ein bearbeiteter Stand auf demselben Tag landet und die er ersetzt: derselbe Tag,
 * dasselbe Gerät (am Tauschtag bleiben Endstand des alten und Anfangsstand des neuen Zählers beide) und dieselbe Art (ein
 * Stand „nur für die Abrechnung“ steht neben dem eigenen). Dieselbe Regel wie die Rechnung (ConsumptionService::readingsOf).
 *
 * @param {Array<{id:string, date:string, counter:number, is_billing_only?:boolean}>} readings  Stände des Zählers
 * @param {?{devices?: Array}} meter
 * @param {{id:string, date:string, counter:number, billingOnly?:boolean}} edited  der Stand, wie er gespeichert würde
 * @returns {Array<object>} leer, wenn nichts zu ersetzen ist
 */
export function sameDayOthers(readings, meter, { id, date, counter, billingOnly = false }) {
  const swappedIn = (meter?.devices || []).find(d => d?.installed_on === date);
  const onOld = (c) => !!swappedIn && oldOnSwapDay(meter, swappedIn, date, c);
  return (readings || []).filter(r => r?.id && r.id !== id && r.date === date && !!r.is_billing_only === !!billingOnly
    && onOld(r.counter) === onOld(counter));
}

/** v3.13.0 (Paket K2e) — der bisherige Text ohne Stand danach, je Ansicht (seit letztem Stand, mit Tagen) */
const SINCE_LAST = {
  utility: (days, p) => (days > 0 ? tp('utility.preview.sinceLastDays', days, p) : t('utility.preview.sinceLast', p)),
  readingsEntry: (days, p) => (days > 0 ? tp('readingsEntry.preview.sinceLastDays', days, p) : t('readingsEntry.preview.sinceLast', p)),
};

/**
 * v3.13.0 (Paket K2e) — Vorschau beim Eintippen: wie viel seit dem Stand davor und, bei einem Nachtrag, wie viel bis
 * zum Stand danach, jeweils zum gewählten Datum (neighbours). Eine Regel für den Dialog „+ Ablesung“ und die Seite
 * „Zählerstände“. Bis v3.12 verglich der Dialog einen Nachtrag mit dem jüngsten Stand: Ein richtiger Stand zwischen zwei
 * vorhandenen hieß dort etwa „−1.700 m³ seit letztem Stand“. Über einen Gerätetausch hinweg keine Differenz (sie wäre kein
 * Verbrauch). Ohne Stand danach bleibt der bisherige Text der Ansicht („seit letztem Stand (vor n Tagen)“).
 *
 * @param {object} p
 * @param {number} p.value  eingegebener Stand
 * @param {string} p.date   gewähltes Datum (YYYY-MM-DD)
 * @param {?{date:string, counter:number}} p.prev  Stand davor (neighbours)
 * @param {?{date:string, counter:number}} [p.next]  Stand danach (neighbours)
 * @param {boolean} [p.deviceChanged]  Gerätetausch zwischen prev und date
 * @param {boolean} [p.nextDeviceChanged]  Gerätetausch zwischen date und next
 * @param {string} [p.unit]
 * @param {(n:number) => string} [p.num]  Zahlenformat der Ansicht
 * @param {'utility'|'readingsEntry'} [p.view]  Ansicht, deren bisheriger Text gilt (SINCE_LAST)
 * @returns {?string}
 */
export function readingPreview({ value, date, prev = null, next = null, deviceChanged = false, nextDeviceChanged = false, unit = '', num = (n) => fmt.num(n, 2), view = 'utility' }) {
  if (value == null || !Number.isFinite(Number(value)) || !date) return null;
  const signed = (d) => `${d < 0 ? '−' : '+'}${num(Math.abs(d))}`;
  const parts = [];
  const before = prev && prev.counter != null && prev.date < date && !deviceChanged ? prev : null;
  const later = next && next.counter != null && date < next.date ? next : null;
  if (before) {
    const delta = signed(Number(value) - Number(before.counter));
    const days = daysBetween(before.date, date);
    parts.push(later
      ? t('readingCheck.preview.sincePrev', { delta, unit, date: fmt.date(before.date) })
      : (SINCE_LAST[view] || SINCE_LAST.utility)(days, { delta, unit, days }));
  }
  if (later && !nextDeviceChanged) {
    parts.push(t('readingCheck.preview.untilNext', { delta: signed(Number(later.counter) - Number(value)), unit, date: fmt.date(later.date) }));
  }
  return parts.length ? parts.join(' · ') : null;
}

/**
 * v3.13.0 (#65) — Erwartung nach dem Wetter je Abstand, für den Dialog „+ Ablesung“ und die Seite
 * „Zählerstände“: einmal je (vorher, Datum) geladen und gemerkt. `load(from, to)` fragt den Server
 * (GET …/reading-expectation); ein Fehler, keine Verbindung oder die Demo geben null, dann prüft
 * checkReading wie bisher mit dem typischen Tagesverbrauch.
 *
 *   has(from, to)   schon geladen oder unterwegs (für „einmal laden, dann neu prüfen“)
 *   get(from, to)   die geladene Erwartung oder null (sofort, beim Tippen)
 *   load(from, to)  Promise der Erwartung (beim Speichern abgewartet)
 *
 * @param {(from:string, to:string) => Promise<?object>} load
 */
export function weatherExpectations(load) {
  const memo = new Map();
  const key = (from, to) => `${from}|${to}`;
  return {
    has: (from, to) => memo.has(key(from, to)),
    get: (from, to) => memo.get(key(from, to))?.value ?? null,
    load(from, to) {
      const k = key(from, to);
      if (!from || !to || from >= to) return Promise.resolve(null);
      if (!memo.has(k)) {
        const entry = { value: null };
        entry.ready = Promise.resolve()
          .then(() => load(from, to))
          .then(v => (entry.value = v && typeof v === 'object' ? v : null), () => null);
        memo.set(k, entry);
      }
      return memo.get(k).ready;
    },
  };
}

/**
 * Rückfragen zu einem neuen Stand.
 *
 * @param {object} p
 * @param {number} p.value     neuer Zählerstand
 * @param {string} p.date      Ablesedatum (YYYY-MM-DD)
 * @param {string} p.today     heutiges Datum (YYYY-MM-DD)
 * @param {{date:string, counter:number}|null} p.prev   voriger Stand (vor `date`)
 * @param {number|null} p.typical   typischer Tagesverbrauch
 * @param {{date:string, counter:number}|null} p.sameDay  vorhandener Stand am selben Tag
 * @param {boolean} [p.deviceChanged]  Gerätetausch zwischen prev und date
 * @param {{date:string, counter:number}|null} [p.next]  v3.12.0 (Skeptiker M7) — nächster Stand (nach `date`)
 * @param {boolean} [p.nextDeviceChanged]  Gerätetausch zwischen date und next
 * @param {?{basis:?string, from:string, to:string, expected:?number, high:?number}} [p.expected]  v3.13.0 (#65) —
 *   Erwartung nach dem Wetter für genau den Abstand prev.date → date (ReadingCheckService::expectationFor). Mit
 *   `basis` ersetzt sie `typical`: Sprung über `high`; `high` null (kälter als alles bisher) nur „Komma vergessen“.
 *   Dieselbe Regel wie ReadingService::plausibilityIssues (gemeinsame Probe tests/fixtures/reading-plausibility.json).
 * @returns {Array<{type:string, [k:string]:any}>}
 */
export function checkReading({ value, date, today, prev = null, typical = null, sameDay = null, deviceChanged = false, next = null, nextDeviceChanged = false, expected = null }) {
  const issues = [];
  if (date > today) issues.push({ type: 'future' });
  if (sameDay) issues.push({ type: 'sameDay', reading: sameDay });
  if (prev && prev.date < date && !deviceChanged) {
    const last = Number(prev.counter);
    const days = daysBetween(prev.date, date);
    const w = expected?.basis && expected.from === prev.date && expected.to === date ? expected : null;
    if (value < last) {
      issues.push({ type: 'lower', last });
    } else if (w) {
      if (w.high != null) {
        const amount = value - last;
        if (days >= 1 && amount > Number(w.high)) {
          const e = Number(w.expected ?? 0);
          issues.push({ type: 'jump', perDay: amount / days, typical: e / days, amount, expected: e, basis: w.basis });
        }
      } else if (last >= 10 && value >= last * 10) {
        issues.push({ type: 'magnitude', last });
      }
    } else if (typical > 0 && days >= 1 && (value - last) / days > JUMP_FACTOR * typical) {
      issues.push({ type: 'jump', perDay: (value - last) / days, typical });
    } else if (!(typical > 0) && last >= 10 && value >= last * 10) {
      issues.push({ type: 'magnitude', last });
    }
  }
  // v3.12.0 (Skeptiker M7) — über dem nächsten Stand: die Rechnung ließe ihn sonst still aus
  if (next && date < next.date && !nextDeviceChanged && value > Number(next.counter)) {
    issues.push({ type: 'higher_than_next', next: Number(next.counter) });
  }
  return issues;
}

/** Klartext einer Rückfrage (für Hinweiszeilen und Dialoge). */
export function issueText(issue, { unit = '', date = '' } = {}) {
  switch (issue.type) {
    case 'future':    return t('readingCheck.future', { date: fmt.date(date) });
    case 'sameDay':   return t('readingCheck.sameDay', { date: fmt.date(date), counter: fmt.dec(issue.reading.counter, 3), unit });
    case 'lower':     return t('readingCheck.lower', { last: fmt.dec(issue.last, 3), unit });
    // v3.13.0 (#65) — mit Erwartung nach dem Wetter: Menge seit dem vorigen Stand gegen die erwartete (am Feld, nicht am Text)
    case 'jump':      return issue.expected != null
      ? t('readingCheck.jumpWeather', { amount: fmt.dec(issue.amount, 1), expected: fmt.dec(issue.expected, 1), unit })
      : t('readingCheck.jump', { perDay: fmt.dec(issue.perDay, 1), typical: fmt.dec(issue.typical, 1), unit });
    case 'magnitude': return t('readingCheck.magnitude', { last: fmt.dec(issue.last, 3), unit });
    case 'higher_than_next': return t('readingCheck.higher_than_next', { next: fmt.dec(issue.next, 3), unit });
    default:          return '';
  }
}

/**
 * v3.15.0 (#111) — Warnungen aus GET …/consumption (`warnings`), deren Stand in der Auswertung ZÄHLT: ein vermutlich
 * gerundeter End- oder Anfangsstand am Tauschtag (`swap_rounded`). Alle übrigen nennen Stände, die nicht zählen oder
 * einen Rückgang erzeugen.
 */
export const COUNTING_WARNINGS = new Set(['swap_rounded']);

/**
 * v3.15.0 (Feinschliff, L-Z111e) — Etikett einer Warnung in der Tabelle der Ablesungen: Ein Stand, der zählt und nur
 * geprüft werden sollte, heißt „Auffällig“ wie die Befunde der Prüfung; alle übrigen „Unplausibel“.
 */
export function warningLabelKey(w) {
  return COUNTING_WARNINGS.has(w?.type) ? 'utility.readingsTable.check' : 'utility.readingsTable.implausible';
}

/**
 * v3.15.0 (#111) — Warnliste der Ansicht in zwei Gruppen, damit der Hinweis für jede Warnung stimmt: „Unplausible
 * Zählerstände“ mit dem gemeinsamen Hinweis „zählen nicht … oder erzeugen einen Rückgang“ (wie bis v3.14, mit dem
 * Link zum Zählertausch), darunter „Zählerstände prüfen“ für die zählenden mit eigenem Hinweis. Jede Gruppe zählt
 * nur ihre Warnungen; eine leere entfällt.
 *
 * @param {Array<object>} warnings  `warnings` der Verbrauchsantwort
 * @param {(w: object) => string} textOf  Klartext einer Warnung (Ansicht: warningText)
 * @param {string} utilityKey  Verbrauchsart für den Link „Zählertausch erfassen“
 * @returns {string} HTML, leer ohne Warnung
 */
export function readingWarningsHtml(warnings, textOf, utilityKey) {
  const list = Array.isArray(warnings) ? warnings : [];
  const box = (items, { id, tone, title, hint, action = '' }) => items.length ? `
      <div class="infobox infobox--${tone} infobox--zeile" id="${id}">
        <div class="infobox__text">
          <strong>${t(title, { count: items.length })}</strong>
          <div class="muted" style="font-size:var(--fs-xs)">${t(hint)}</div>
          <ul class="infobox__liste">
            ${items.slice(0, 5).map(w => `<li>${escapeHtml(textOf(w))}</li>`).join('')}
            ${items.length > 5 ? `<li>… (+${items.length - 5})</li>` : ''}
          </ul>
        </div>
        ${action}
      </div>` : '';
  const skipped = list.filter(w => !COUNTING_WARNINGS.has(w?.type));
  const counting = list.filter(w => COUNTING_WARNINGS.has(w?.type));
  // v3.15.0 (#111) — einen Zählertausch legt die Ansicht nur nahe, wo ein Stand fällt (`decrease`, `suspect`); sonst (etwa ein
  // Ausreißer am Tauschtag, der Tausch ist schon erfasst) weder im Hinweis noch als Link. Das Urteil kommt vom Server
  // (ConsumptionService::readingWarnings, dieselbe Prüfung wie `skipped` in GET …/reading-checks)
  const swapHint = skipped.some(w => w.type === 'decrease' || w.type === 'suspect');
  return box(skipped, { id: 'reading-warnings', tone: 'achtung', title: 'utility.warnings.title', hint: swapHint ? 'utility.warnings.hint' : 'utility.warnings.hintNoSwap',
      action: swapHint
        ? `<a class="btn btn--ghost btn--sm" href="#/household/meters?art=${utilityKey}">${t('utility.warnings.gotoMeters')}</a>` : '' })
    + box(counting, { id: 'reading-warnings-counting', tone: 'info', title: 'utility.warnings.countingTitle', hint: 'utility.warnings.countingHint' });
}

/**
 * Rückfrage-Dialog. Ist „schon ein Stand an diesem Tag" die einzige
 * Auffälligkeit, heißt die Bestätigung „Ersetzen". Bei „kleiner als der
 * vorige Stand" führt ein Link zum Zählertausch.
 *
 * @returns {Promise<boolean>} true = trotzdem speichern
 */
export function confirmIssues(issues, { unit = '', date = '', utility = null, title = null } = {}) {
  const onlySameDay = issues.every(i => i.type === 'sameDay');
  const swapLink = utility && issues.some(i => i.type === 'lower')
    ? `<p><a href="#/household/meters?art=${encodeURIComponent(utility)}">${escapeHtml(t('utility.warnings.gotoMeters'))}</a></p>`
    : '';
  return openModal({
    // v3.12.0 — ohne eigenen Titel mit dem Datum (bis dahin stand „{date}“ wörtlich im Titel)
    title: title || t('readingCheck.title', { date: fmt.date(date) }),
    body: `<ul class="check-list">${issues.map(i => `<li>${escapeHtml(issueText(i, { unit, date }))}</li>`).join('')}</ul>${swapLink}`,
    footer: `
      <button type="button" class="btn btn--ghost" data-act="cancel">${t('common.cancel')}</button>
      <button type="button" class="btn btn--primary" data-act="ok">${t(onlySameDay ? 'readingCheck.replace' : 'readingCheck.confirm')}</button>`,
    onMount({ modalEl, close }) {
      modalEl.querySelector('[data-act="cancel"]')?.addEventListener('click', () => close(false));
      modalEl.querySelector('[data-act="ok"]')?.addEventListener('click', () => close(true));
    },
  }).closedPromise.then(v => v === true);
}
