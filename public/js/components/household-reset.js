// =====================================================================
// v3.14.0 (Onboarding O3) — Dialog „Neu anfangen“ (POST /api/household/reset, O1).
//
// Zwei Wege: **ganz leer** (wie eine neue Installation) und **Zähler und Verträge
// behalten, Werte löschen**. Der Dialog nennt je Weg, was geht und was bleibt
// (die Tabelle aus HouseholdService::STRUCTURE_TOP/STRUCTURE_UTILITY und
// KEEP_SETTINGS), sagt, dass vorher eine Sicherung entsteht und wo sie liegt, und
// verlangt das Wort der Sprache (`household.reset.confirmWord`, dasselbe prüft der
// Server). Knöpfe „Neu anfangen“ und „Behalten“ statt Ja/Nein.
//
// Wiederverwendbar (Einstellungen › Daten und Sicherung, `#/settings/data?reset=1`,
// der Einrichtungsassistent): openHouseholdReset({ mode, reload }).
// Nur Verwalter (der Server lässt nur sie), nicht in der öffentlichen Demo.
// =====================================================================
import { api } from '../api.js';
import { openModal, guardSubmit, pulseWhenReady } from './modal.js';
import { toastErr, toastAfterReload } from './toast.js';
import { t } from '../lib/i18n.js';
import { escapeHtml } from '../lib/format.js';
import { rich } from '../lib/rich.js';
import { showFieldError } from '../lib/form.js';
import { sessionRole } from '../lib/levels.js';
import { DEMO } from '../lib/demo-mode.js';
import { getSettingsSync } from '../state.js';
// v3.14.0 (O7) — Grafik je Knopf (D7); wo die Sicherung liegt und der Weg ohne Löschen hinter ⓘ (D6). Was geht und was
// bleibt, steht weiter sichtbar: Das ist die Folge der Wahl.
import { icon } from '../lib/icons.js';
import { infoToggle } from './info-toggle.js';
import { ACTION_ICONS } from '../lib/onboarding-map.js';

export const RESET_MODES = ['empty', 'keep_structure'];

/**
 * Was je Weg geht und bleibt — Schlüssel unter `household.reset.effect.`. v3.14.0 — „Ganz leer“ leert jeden Topf der
 * Sicherung, auch Temperaturen (von Hand eingetragene ebenso) und Börsenpreise; jeder Topf hat hier eine Zeile
 * (HouseholdResetTest::testTheDialogNamesEveryPotThatCompletelyEmptyClears ordnet sie zu).
 */
export const RESET_EFFECTS = {
  empty: {
    gone: ['meters', 'readings', 'contracts', 'bills', 'reminders', 'tenancy', 'inbox', 'intervals', 'peopleWithoutAccess', 'activity', 'householdSettings',
      'weather', 'marketPrices', 'aiProposals'],
    kept: ['access', 'language', 'level', 'connections', 'snapshots'],
    after: 'afterEmpty',
  },
  // v3.15.0 (#117) — auch hier gehen die offenen Vorschläge der KI (HouseholdService::resetKeepStructure)
  keep_structure: {
    gone: ['readings', 'bills', 'intervals', 'activity', 'aiProposals'],
    kept: ['metersKept', 'contractsKept', 'reminders', 'tenancy', 'people', 'inbox', 'allSettings', 'snapshots'],
    after: 'afterKeep',
  },
};

/** Ob dieser Weg hier angeboten wird: Verwalter, nicht in der öffentlichen Demo. */
export function householdResetOffered(demo = DEMO, role = sessionRole()) {
  return !demo && role !== 'member';
}

/**
 * v3.14.0 (O2+O3) — wo „Neu einrichten“ steht (der Assistent ändert Haushalt, Arten und Stufe und löscht nichts); so
 * nennen Gefahrenbereich, Dialog und Liste „Erste Schritte“ den Weg ohne Löschen mit denselben Wörtern wie die App.
 */
export const wizardPlace = () => `${t('nav.settings')} → ${t('settings.register.forYou')} → ${t('setup.restart')}`;

/** Das Wort zur Bestätigung in der Sprache der Oberfläche (dieselbe schickt api.js dem Server). */
export const confirmWord = () => t('household.reset.confirmWord');

/** Stimmt das eingetippte Wort (ohne Leerraum am Rand, Groß/klein egal) — wie HouseholdService::reset. */
export function wordMatches(typed, word = confirmWord()) {
  return String(typed ?? '').trim().toLocaleUpperCase() === String(word ?? '').trim().toLocaleUpperCase();
}

function effectsHtml(mode) {
  const e = RESET_EFFECTS[mode] || RESET_EFFECTS.empty;
  const list = (ids) => ids.map(id => `<li>${escapeHtml(t(`household.reset.effect.${id}`))}</li>`).join('');
  return `<div class="onb-effects">
      <div class="onb-effects__col" data-role="reset-gone"><h3 class="onb-effects__title">${escapeHtml(t('household.reset.gone'))}</h3><ul>${list(e.gone)}</ul></div>
      <div class="onb-effects__col" data-role="reset-kept"><h3 class="onb-effects__title">${escapeHtml(t('household.reset.kept'))}</h3><ul>${list(e.kept)}</ul></div>
    </div>
    <p class="small" data-role="reset-after">${rich(`household.reset.${e.after}`)}</p>`;
}

/**
 * v3.14.0 — die Wege, die der Dialog anbietet: Im Beispielhaushalt nur „Ganz leer“. „Werte löschen“ ließe das Haus ein
 * Beispiel bleiben, danach erfasste eigene Stände gingen beim „Verlassen → Zum Stand davor“ verloren; der Server weist es
 * ab (409 `errors.household.sampleKeep`). Zum eigenen Haus führt „Beispielhaushalt verlassen“.
 * @param {boolean} sample  ein Beispielhaushalt ist geladen
 */
export const resetModesFor = (sample) => (sample ? ['empty'] : RESET_MODES);

/**
 * Dialog „Neu anfangen“.
 * @param {{mode?: 'empty'|'keep_structure'|null, reload?: boolean, beforeReload?: () => void, sample?: boolean}} [o]
 *        reload (Vorgabe): nach dem Erfolg mit Meldung neu laden; false: nur das Ergebnis liefern.
 *        beforeReload: eigene Listener vorher abmelden (sonst fragt „ungespeicherte Änderungen“ dazwischen)
 *        sample: Beispielhaushalt geladen (Vorgabe: die Markierung in den zuletzt geladenen Einstellungen)
 * @returns {Promise<{mode: string, snapshot: string, setup_pending: boolean}|null>} null = behalten
 */
export function openHouseholdReset({ mode = null, reload = true, beforeReload = null, sample = !!getSettingsSync()?.demo_household } = {}) {
  const word = confirmWord();
  const modes = resetModesFor(sample);
  let chosen = modes.includes(mode) ? mode : 'empty';
  const choice = (m) => `<label class="onb-choice${m === chosen ? ' onb-choice--on' : ''}">
      <input type="radio" name="reset-mode" value="${m}"${m === chosen ? ' checked' : ''}>
      <span class="onb-choice__body"><strong>${escapeHtml(t(`household.reset.mode.${m}.title`))}</strong>
        <span class="small muted">${escapeHtml(t(`household.reset.mode.${m}.text`))}</span></span>
    </label>`;
  const more = infoToggle('reset-info', t('household.reset.title'),
    `<p data-role="reset-backup">${rich('household.reset.backup')}</p>
      <p data-role="reset-wizard">${rich('household.reset.wizardHint', { place: wizardPlace() })}</p>`);
  return new Promise(resolve => {
    let result = null;
    const ctrl = openModal({
      title: t('household.reset.title'),
      role: 'alertdialog',
      describedBy: 'reset-intro',
      size: 'md',
      body: `<div class="onb-intro"><p id="reset-intro">${rich('household.reset.intro')}</p>${more.button}</div>
        ${more.body}
        <fieldset class="onb-choices"><legend class="sr-only">${escapeHtml(t('household.reset.legend'))}</legend>${modes.map(choice).join('')}</fieldset>
        ${sample ? `<p class="infobox infobox--info" data-role="reset-sample">${rich('household.reset.sampleHint')}</p>` : ''}
        <div data-role="reset-effects">${effectsHtml(chosen)}</div>
        <div class="field">
          <label for="reset-word">${rich('household.reset.typeWord', { word })}</label>
          <input class="input" id="reset-word" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" data-role="reset-word">
          <p class="field-error" id="reset-word-err" data-role="reset-word-err" role="alert" hidden></p>
        </div>`,
      footer: `<button type="button" class="btn btn--ghost" data-act="keep">${icon(ACTION_ICONS.keep, { size: 16 })}<span>${escapeHtml(t('household.reset.keep'))}</span></button>
        <button type="button" class="btn btn--danger" data-act="reset" disabled>${icon(ACTION_ICONS.reset, { size: 16 })}<span>${escapeHtml(t('household.reset.confirm'))}</span></button>`,
      onMount({ modalEl, close }) {
        const input = modalEl.querySelector('[data-role="reset-word"]');
        const err = modalEl.querySelector('[data-role="reset-word-err"]');
        const go = modalEl.querySelector('[data-act="reset"]');
        // v3.14.0 — „Neu anfangen“ (rot) ist der eine hervorgehobene Knopf; er pulsiert einmal, sobald das Wort stimmt
        pulseWhenReady(go);
        modalEl.querySelector('[data-act="keep"]')?.addEventListener('click', () => close(null));
        modalEl.querySelectorAll('input[name="reset-mode"]').forEach(el => el.addEventListener('change', () => {
          chosen = el.value;
          modalEl.querySelectorAll('.onb-choice').forEach(l => l.classList.toggle('onb-choice--on', l.querySelector('input')?.checked));
          modalEl.querySelector('[data-role="reset-effects"]').innerHTML = effectsHtml(chosen);
        }));
        input?.addEventListener('input', () => {
          if (go) go.disabled = !wordMatches(input.value, word);
          showFieldError(input, err, '');
        });
        go?.addEventListener('click', guardSubmit(go, async () => {
          if (!wordMatches(input?.value, word)) { showFieldError(input, err, t('errors.household.confirmWrong', { word })); return; }
          try {
            result = await api.resetHousehold(chosen, input.value.trim());
          } catch (e) {
            // 422: falsches Wort (etwa eine andere Sprache auf dem Server) — am Feld; sonst (409 ohne Sicherung) als Meldung
            if (e?.status === 422) { showFieldError(input, err, e.message); return; }
            toastErr(e?.message || String(e));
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
      toastAfterReload(t(v.mode === 'empty' ? 'household.reset.doneEmpty' : 'household.reset.doneKeep', { file: v.snapshot || '–' }));
      location.reload();
    });
  });
}
