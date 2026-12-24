// =====================================================================
// v3.14.0 (Onboarding O3) — Dialog „Beispielhaushalt verlassen“ (POST /api/demo/leave, O1).
//
// Zwei Wege mit benannten Folgen: **zum Stand davor** (der gemerkte Snapshot vor
// dem ersten Beispiel; fehlt er, etwa nach 30 Tagen, geht nur der zweite Weg) oder
// **leer anfangen** (wie „Neu anfangen › ganz leer“). Vorher legt der Server eine
// Sicherung an. Kein Wort zum Eintippen: Es sind die Daten des Beispiels, nicht
// die eigenen, und die Markierung (O1) schützt den Weg.
//
// Wiederverwendbar: Banner (jede Seite), Liste „Erste Schritte“, `#/settings/data?leave=1`,
// der Einrichtungsassistent. Nur Verwalter, nicht in der öffentlichen Demo.
// =====================================================================
import { api } from '../api.js';
import { openModal, guardSubmit, pulseOnce } from './modal.js';
import { toastErr, toastAfterReload } from './toast.js';
import { t, tp } from '../lib/i18n.js';
import { escapeHtml, fmt, stampText } from '../lib/format.js';
import { rich } from '../lib/rich.js';
import { sessionRole } from '../lib/levels.js';
import { icon } from '../lib/icons.js';
import { DEMO } from '../lib/demo-mode.js';
// v3.14.0 (O7) — Grafik je Knopf (D7); wo die Sicherung liegt, hinter ⓘ (D6); was geht und bleibt, bleibt sichtbar
import { infoToggle } from './info-toggle.js';
import { ACTION_ICONS } from '../lib/onboarding-map.js';

export const LEAVE_TO = ['before', 'empty'];

/**
 * v3.14.0 (O6, U-A) — „Jetzt mein Haus einrichten“: verlassen wie oben gewählt, und nach dem Neuladen macht der Assistent
 * weiter. v3.14.0 — der Knopf folgt der Wahl im Dialog: „Zum Stand davor“ bringt das eigene Haus zurück, nur „Leer
 * anfangen“ leert es (bis dahin leerte der Knopf immer, auch ein eigenes Haus unter dem Beispiel). Danach, je nach Zustand
 * (setup-wizard.js maybeStartSetup): ein neues Haus → der Assistent ohne Rückfrage dort, wo „Erst ansehen“ abgezweigt ist
 * (bei „Daten“, mit den Antworten aus 1 und 2); Grundlagen offen → der Assistent im Modus „Ergänzen“; eingerichtet → die
 * Übersicht. Gemerkt für diesen Tab (sessionStorage); ohne Speicher kommt die Rückfrage „Weitermachen bei Schritt n?“.
 */
export const RESUME_KEY = 'et-setup-resume';
export function requestResume() {
  try { sessionStorage.setItem(RESUME_KEY, '1'); } catch { /* dann mit Rückfrage */ }
}

/** Ob „Verlassen“ hier angeboten wird: markierter Beispielhaushalt, Verwalter, nicht in der öffentlichen Demo. */
export function demoLeaveOffered(marker, demo = DEMO, role = sessionRole()) {
  return !!marker && !demo && role !== 'member';
}

/** Beispielhaushalt (SettingsService::PERSONAS) → Katalogschlüssel (eigene, unabhängig vom Assistenten). */
export const PERSONA_KEYS = { mieterin: 'tenant', 'etw-fernwaerme': 'flat', 'eigenheim-klassisch': 'houseClassic', 'eigenheim-modern': 'houseModern',
  'wohnung-balkonkraftwerk': 'balcony', showcase: 'showcase' };   // v3.15.0 (F1052) Balkonkraftwerk
const personaKey = (persona) => PERSONA_KEYS[persona] || 'showcase';

/** Name des Beispielhaushalts. */
export function demoName(persona) {
  return t(`demoBanner.persona.${personaKey(persona)}`);
}

/** Datum, an dem der Beispielhaushalt geladen wurde (leer, wenn unbekannt). */
export function loadedDate(iso) {
  return /^\d{4}-\d{2}-\d{2}/.test(String(iso || '')) ? fmt.date(String(iso).slice(0, 10)) : '';
}

/** v3.14.0 — wo die Sicherungen stehen (Einstellungen → Daten und Sicherung): Name für Text und Verweis. */
export const BACKUPS_HREF = '#/settings/data';

/**
 * v3.14.0 — eine Sicherung, wie die Liste unter „Daten und Sicherung“ sie nennt: Anlass und Zeitpunkt
 * (`{name, created_at, reason}` vom Server, BackupService::snapshotInfo), nie der Dateiname. Ohne Angabe „–“.
 * @param {{created_at?: string, reason?: string}|null|undefined} b
 */
export function backupRef(b) {
  if (!b?.reason) return '–';
  return t('demoBanner.backupRef', { reason: t(`settings.backup.reason.${b.reason}`), date: stampText(b.created_at) });
}

/**
 * v3.14.0 — Was nach dem Verlassen kommt, als Satz unter der Wahl. Er sagt nur, was die App nach dem Neuladen tut
 * (setup-wizard.js maybeStartSetup; tests/onboarding.test.mjs prüft Satz und Verhalten je Zustand nebeneinander):
 *  - „Leer anfangen“: das Haus ist neu, der Assistent öffnet sich wie beim ersten Start;
 *  - „Zum Stand davor“ je Zustand des Hauses davor (`before.state` der Markierung): neu → der Assistent; Grundlagen offen →
 *    „Jetzt mein Haus einrichten“ öffnet den Assistenten zum Ergänzen, „Beispielhaushalt verlassen“ die Übersicht;
 *    eingerichtet oder wieder in Betrieb → die Übersicht. Unbekannt (oder der Stand davor ist selbst ein Beispiel): der
 *    allgemeine Satz.
 * @param {'before'|'empty'} to
 * @param {{state?: string|null}|null} [before]
 * @returns {string} Katalogschlüssel
 */
export function afterKey(to, before = null) {
  if (to !== 'before') return 'demoBanner.afterEmpty';
  const s = before?.state;
  if (s === 'new') return 'demoBanner.after.beforeNew';
  if (s === 'setup') return 'demoBanner.after.beforeSetup';
  if (s === 'ready' || s === 'restored') return 'demoBanner.after.beforeReady';
  return 'demoBanner.afterBefore';
}

/**
 * Was geht und was bleibt. v3.14.0 — `held`: Stände aus Home Assistant, die während des Beispiels kamen (IngestHold):
 * „Zum Stand davor“ übernimmt sie ins eigene Haus, „Leer anfangen“ lässt sie mit den übrigen eigenen Daten gehen.
 * v3.14.0 — `hh.own_house`: Lag unter dem Beispiel ein eigenes Haus mit Daten, nennt „Leer anfangen“ es unter „Das geht“,
 * mit der Sicherung, in der es liegt (`hh.backup`, der Rückweg). Der Satz darunter sagt, was danach kommt (afterKey).
 * @param {'before'|'empty'} to
 * @param {number} [held]
 * @param {{own_house?: boolean, backup?: object|null, before?: object|null}} [hh]  `household` aus GET /api/demo/status
 */
function effectsHtml(to, held = 0, hh = {}) {
  const ids = to === 'before'
    ? { gone: ['demo', 'demoChanges'], kept: ['before', 'language', 'access'] }
    : { gone: ['demo', 'demoChanges'], kept: ['language', 'access', 'connections'] };
  const heldLine = held > 0 ? `<li data-role="leave-held">${escapeHtml(tp(to === 'before' ? 'demoBanner.effect.heldBack' : 'demoBanner.effect.heldGone', held, { count: held }))}</li>` : '';
  const ownLine = to === 'empty' && hh?.own_house
    ? `<li data-role="leave-own">${escapeHtml(t('demoBanner.effect.own', { ref: backupRef(hh.backup), place: t('settings.page.data.title') }))}</li>` : '';
  const list = (xs) => xs.map(id => `<li>${escapeHtml(t(`demoBanner.effect.${id}`))}</li>`).join('');
  return `<div class="onb-effects">
      <div class="onb-effects__col" data-role="leave-gone"><h3 class="onb-effects__title">${escapeHtml(t('household.reset.gone'))}</h3><ul>${ownLine}${list(ids.gone)}${to === 'before' ? '' : heldLine}</ul></div>
      <div class="onb-effects__col" data-role="leave-kept"><h3 class="onb-effects__title">${escapeHtml(t('household.reset.kept'))}</h3><ul>${list(ids.kept)}${to === 'before' ? heldLine : ''}</ul></div>
    </div>
    <p class="small" data-role="leave-after">${rich(afterKey(to, hh?.before), { mine: t('start.leaveMine'), leave: t('demoBanner.leave') })}</p>`;
}

/**
 * v3.14.0 — die Meldung nach dem Verlassen (nach dem Neuladen): was jetzt gilt und welche Sicherung wichtig ist, mit Anlass
 * und Zeitpunkt statt Dateinamen (`backup` aus POST /api/demo/leave). „Leer anfangen“ mit eigenem Haus unter dem Beispiel
 * (`own_house`) zeigt auf die Sicherung, in der es liegt, sonst auf die Sicherung davor. Der Verweis führt dorthin
 * (BACKUPS_HREF, Knopf in der Meldung).
 * @param {{to: string, own_house?: boolean, backup?: object|null, held?: object}} v  Antwort von POST /api/demo/leave
 */
export function leftMessage(v) {
  const p = { ref: backupRef(v?.backup), place: t('settings.page.data.title') };
  if (v?.to === 'before') return [t('demoBanner.leftBefore', p), ...heldNotes(v)].join(' ');
  return t(v?.own_house ? 'demoBanner.leftEmptyOwn' : 'demoBanner.leftEmpty', p);
}

/**
 * v3.14.0 — Sätze zu den Ständen aus Home Assistant nach „Zum Stand davor“ (Antwort `held` von POST /api/demo/leave).
 * Die Sicherung, in der die nicht übernommenen stehen, mit Anlass und Zeitpunkt (`backup`), nicht mit Dateinamen.
 * @param {{held?: {applied?: number, failed?: number}, backup?: object|null}} v
 * @returns {string[]}
 */
export function heldNotes(v) {
  const applied = Number(v?.held?.applied) || 0;
  const failed = Number(v?.held?.failed) || 0;
  return [
    ...(applied > 0 ? [tp('demoBanner.heldApplied', applied, { count: applied })] : []),
    ...(failed > 0 ? [tp('demoBanner.heldFailed', failed, { count: failed, file: backupRef(v?.backup) })] : []),
  ];
}

/**
 * Dialog „Beispielhaushalt verlassen“.
 * @param {{reload?: boolean, beforeReload?: () => void}} [o]
 * @returns {Promise<{left: boolean, to: string, snapshot: string|null, restored: string|null}|null>} null = bleiben
 */
export async function openDemoLeave({ reload = true, beforeReload = null } = {}) {
  const status = await api.demoStatus();
  const hh = status?.household;
  if (!hh) { toastErr(t('errors.demo.notLoaded')); return null; }
  let canBefore = hh.snapshot_available === true;
  let to = canBefore ? 'before' : 'empty';
  const held = Math.max(0, Number(hh.held) || 0);   // v3.14.0 — Stände aus Home Assistant, die warten
  const date = loadedDate(hh.loaded_at);
  const name = demoName(hh.persona);
  const choice = (x) => `<label class="onb-choice${x === to ? ' onb-choice--on' : ''}${x === 'before' && !canBefore ? ' onb-choice--off' : ''}">
      <input type="radio" name="leave-to" value="${x}"${x === to ? ' checked' : ''}${x === 'before' && !canBefore ? ' disabled' : ''}>
      <span class="onb-choice__body"><strong>${escapeHtml(t(`demoBanner.to.${x}.title`))}</strong>
        <span class="small muted" data-role="leave-${x}-text">${escapeHtml(t(x === 'before' && !canBefore ? 'demoBanner.to.before.missing' : `demoBanner.to.${x}.text`))}</span></span>
    </label>`;
  const more = infoToggle('leave-info', t('demoBanner.leaveTitle'), `<p data-role="leave-backup">${rich('demoBanner.backup')}</p>`);
  return new Promise(resolve => {
    let result = null;
    const ctrl = openModal({
      title: t('demoBanner.leaveTitle'),
      role: 'alertdialog',
      describedBy: 'leave-intro',
      body: `<div class="onb-intro"><p id="leave-intro">${rich(date ? 'demoBanner.intro' : 'demoBanner.introNoDate', { name, date })}</p>${more.button}</div>
        ${more.body}
        <fieldset class="onb-choices"><legend class="sr-only">${escapeHtml(t('demoBanner.legend'))}</legend>${LEAVE_TO.map(choice).join('')}</fieldset>
        <div data-role="leave-effects">${effectsHtml(to, held, hh)}</div>
        <p class="infobox infobox--achtung" data-role="leave-error" hidden></p>`,
      footer: `<button type="button" class="btn btn--ghost" data-act="stay">${icon(ACTION_ICONS.stay, { size: 16 })}<span>${escapeHtml(t('demoBanner.stay'))}</span></button>
        <button type="button" class="btn btn--ghost" data-act="leave-mine">${icon(ACTION_ICONS.mine, { size: 16 })}<span>${escapeHtml(t('start.leaveMine'))}</span></button>
        <button type="button" class="btn btn--danger" data-act="leave">${icon(ACTION_ICONS.leave, { size: 16 })}<span>${escapeHtml(t('demoBanner.leave'))}</span></button>`,
      onMount({ modalEl, close }) {
        const pick = (value) => {
          to = value;
          modalEl.querySelectorAll('input[name="leave-to"]').forEach(el => { el.checked = el.value === value; });
          modalEl.querySelectorAll('.onb-choice').forEach(l => l.classList.toggle('onb-choice--on', !!l.querySelector('input')?.checked));
          // fehlt der Rückweg (409), liegt das eigene Haus in keiner Sicherung mehr (`own_house` nur mit Rückweg)
          modalEl.querySelector('[data-role="leave-effects"]').innerHTML = effectsHtml(value, held, canBefore ? hh : { ...hh, own_house: false });
        };
        modalEl.querySelector('[data-act="stay"]')?.addEventListener('click', () => close(null));
        modalEl.querySelectorAll('input[name="leave-to"]').forEach(el => el.addEventListener('change', () => pick(el.value)));
        // v3.14.0 (O6, U-A) — Jetzt mein Haus einrichten: verlassen wie gewählt (Stand davor oder leer), dann weiter im
        // Assistenten. Fehlt der Stand davor (409), bleibt der Dialog offen wie bei „Verlassen“, mit „Leer anfangen“ gewählt
        const mine = modalEl.querySelector('[data-act="leave-mine"]');
        mine?.addEventListener('click', guardSubmit(mine, async () => {
          try { result = await api.leaveDemo(to); } catch (e) { if (!missingBefore(e)) toastErr(e?.message || String(e)); return; }
          requestResume();
          close(result);
        }));
        // Der Stand davor ist nicht mehr da (409, `alternative: empty`): zweiter Weg, im Dialog gesagt
        function missingBefore(e) {
          if (!(e?.status === 409 && e?.detail?.alternative === 'empty')) return false;
          canBefore = false;
          const before = modalEl.querySelector('input[name="leave-to"][value="before"]');
          if (before) before.disabled = true;
          before?.closest('.onb-choice')?.classList.add('onb-choice--off');
          const txt = modalEl.querySelector('[data-role="leave-before-text"]');
          if (txt) txt.textContent = t('demoBanner.to.before.missing');
          pick('empty');
          const box = modalEl.querySelector('[data-role="leave-error"]');
          if (box) { box.textContent = e.message; box.hidden = false; }
          return true;
        }
        const go = modalEl.querySelector('[data-act="leave"]');
        // v3.14.0 — „Beispielhaushalt verlassen“ ist der eine hervorgehobene Knopf (rot: die Daten des Beispiels gehen) und
        // pulsiert beim Öffnen einmal; „Jetzt mein Haus einrichten“ und „Bleiben“ bleiben still
        pulseOnce(go);
        go?.addEventListener('click', guardSubmit(go, async () => {
          try {
            result = await api.leaveDemo(to);
          } catch (e) {
            if (!missingBefore(e)) toastErr(e?.message || String(e));
            return;
          }
          close(result);
        }));
      },
    });
    ctrl.closedPromise.then(v => {
      resolve(v || null);
      if (!v || !reload) return;
      beforeReload?.();
      // v3.14.0 — mit Verweis auf „Daten und Sicherung“ (Knopf in der Meldung)
      toastAfterReload(leftMessage(v), 'success', { label: t('settings.page.data.title'), href: BACKUPS_HREF });
      location.reload();
    });
  });
}
