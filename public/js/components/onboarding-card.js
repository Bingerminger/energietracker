// =====================================================================
// v3.14.0 (Onboarding O3) — „Erste Schritte“ auf der Übersicht.
//
//   • Leeres Haus: die ganze Liste im Willkommen, der Hauptknopf führt zum Punkt
//     „als Nächstes“; „Beispielhaushalt ansehen“ nur für Verwalter, mit der Wahl
//     des Haushalts (Bruchstelle 13). Die Wahl ist die des Einrichtungsassistenten
//     (eine Oberfläche: Haushalt mit seinen Arten, dann die Stufe; O2+O3).
//   • Mit Daten: die Liste als Karte oben, bis die Grundlagen stehen (ausblendbar
//     je Gerät; dann bleibt sie in der Hilfe und hinter dem Hauszustand oben,
//     v3.14.0 O7b).
//   • Grundlagen fertig: „Bereit für mehr?“ zur nächsten Stufe, nur wenn der
//     Vorschlag zum Hochstufen der Übersicht gerade nichts sagt (nie beides).
// Nicht in der öffentlichen Demo (fertige Beispiele, die Hilfe zeigt die Liste).
// =====================================================================
import { t } from '../lib/i18n.js';
import { escapeHtml } from '../lib/format.js';
import { icon } from '../lib/icons.js';
import { DEMO } from '../lib/demo-mode.js';
import { currentLevel, sessionRole } from '../lib/levels.js';
import { loadSteps, stepsHtml, nextStepHtml, wireSteps, moreHtml, itemTexts, listHidden, setListHidden, moreDismissed, dismissMore } from '../lib/onboarding.js';
import { foldHtml, wireFolds } from '../lib/blocks.js';   // v3.15.0 (Feinschliff F4) — Liste im einen Aufklapper
import { toastOk, toastErr } from './toast.js';
import { openSetupWizard, setButton } from './setup-wizard.js';
import { ACTION_ICONS } from '../lib/onboarding-map.js';   // v3.14.0 (O7, D7) — Grafik je Knopf
import { markSettingsStale } from '../state.js';

/**
 * Willkommen (leeres Haus): Liste, Hauptknopf „als Nächstes“, Demo nur für Verwalter.
 * @param {Element} section  die Karte .dash-welcome
 */
export async function fillWelcome(section) {
  const demoBtn = section?.querySelector('[data-action="demo"]');
  const sample = !DEMO && sessionRole() !== 'member';
  if (demoBtn) {
    if (!sample) demoBtn.remove();
    else demoBtn.addEventListener('click', () => openSetupWizard({ start: 'demo' }).catch(e => toastErr(e.message)));
  }
  // v3.14.0 — ohne den Knopf nennt das Willkommen den Beispielhaushalt nicht (bis dahin „Oder sieh dir zuerst einen
  // Beispielhaushalt an“ auch für ein Mitglied, das ihn nicht laden kann)
  const say = section?.querySelector('.dash-welcome__text');
  if (say && !sample) say.textContent = t('dashboard.welcome.textNoSample');
  // v3.14.0 — das neue Haus richtet die Verwaltung ein (wie die Karte des Hauszustands): Ein Mitglied bekommt dort keinen
  // Hauptknopf „Als Nächstes“. Bis der Zustand geladen ist, bleibt er für Mitglieder verborgen.
  const member = sessionRole() === 'member';
  const waiting = member ? section?.querySelector('[data-role="welcome-next"]') : null;
  if (waiting) waiting.hidden = true;
  const res = await loadSteps({ full: true });
  if (!section?.isConnected) return res;
  const box = section.querySelector('[data-role="setup"]');
  // v3.14.0 — der Hauptknopf „Als Nächstes“ ist hier der eine gefüllte Knopf; der Punkt in der Liste bleibt ein Link
  if (box) { box.innerHTML = stepsHtml(res, { context: 'dashboard', nextButton: false }); wireSteps(box); }
  const nextBtn = section.querySelector('[data-role="welcome-next"]');
  if (nextBtn && member && res?.facts?.settings?.household_state?.state === 'new') { nextBtn.remove(); return res; }
  // v3.14.0 (Tor) — Grundlagen fertig, nur der zweite Stand wartet (erster Tag, noch kein Verbrauch): nichts zu tun, also
  // kein Hauptknopf („Ersten Zählerstand erfassen“ stimmte dann nicht mehr); die Liste sagt, was von selbst kommt
  if (nextBtn && !res.next && res.basics?.complete) { nextBtn.remove(); return res; }
  if (nextBtn) nextBtn.hidden = false;
  if (nextBtn && res.next) {
    nextBtn.href = res.next.href;
    setButton(nextBtn, ACTION_ICONS.next, t('onboarding.nextButton', { title: itemTexts(res.next, res.facts.utilities).title }), { after: true });
  }
  return res;
}

/**
 * v3.14.0 — die Grundlagen, wie sie der Hauszustand oben zeigt: `household_state` vom Server (HouseholdService::state)
 * entscheidet, ob sie stehen („Eingerichtet“ bleibt es auch mit einer neuen Art nach „Neu einrichten“), und liefert die
 * Zahl „Einrichtung n von m“. So zeigen Knopf und Karte dieselbe Zahl aus einer Quelle; bis dahin rechnete die Karte
 * selbst und der Knopf blieb nach dem Speichern stehen. Ohne Zustand (älterer Server, Beispiel, wieder in Betrieb) die
 * Liste selbst.
 * @param {object} res  loadSteps()
 * @returns {{complete: boolean, done: number, total: number}}
 */
export function basicsShown(res) {
  const hs = res?.facts?.settings?.household_state;
  const num = (x) => (Number.isFinite(Number(x)) ? Math.max(0, Math.trunc(Number(x))) : 0);
  if (hs?.state === 'setup') return { complete: false, done: num(hs.basics_done), total: num(hs.basics_total) };
  if (hs?.state === 'ready') return { complete: true, done: num(hs.basics_done), total: num(hs.basics_total) };
  return { complete: !!res?.basics?.complete, done: res?.basics?.done || 0, total: res?.basics?.total || 0 };
}

/**
 * v3.15.0 (Feinschliff F4, E76 R5, A5-12) — Die Karte belegte bei fast fertiger Einrichtung den ersten Bildschirm (alle
 * Schritte in drei Stufen, Erledigtes durchgestrichen). Jetzt sichtbar: Fortschritt (Kopf) und der nächste Schritt; die
 * Liste steht im einen Aufklapper „Alle Schritte“, beim ersten Aufruf zu, gemerkt je Gerät. Exportiert für die Tests.
 * @param {object} res  loadSteps({ full: true })
 */
export function foldedStepsHtml(res) {
  // Genau ein Punkt „Als Nächstes“ auf der Karte: oben; in der Liste darunter steht er als offener Punkt
  const listRes = res?.next ? { ...res, groups: (res.groups || []).map(g => ({ ...g,
    items: (g.items || []).map(i => (i === res.next ? { ...i, status: 'open' } : i)) })) } : res;
  return `${nextStepHtml(res, { context: 'dashboard-next' })}
      ${foldHtml({ id: 'onb-card-all-head', level: 3, title: t('onboarding.allSteps'), flat: true, key: 'et.fold.onboarding-card', cls: 'onb-card__all',
        body: stepsHtml(listRes, { context: 'dashboard' }) })}`;
}

/**
 * Mit Daten: Karte „Erste Schritte“, solange die Grundlagen nicht stehen.
 * @param {Element} slot  Platz oben auf der Übersicht
 * @returns {Promise<object|null>} das Ergebnis der Liste (oder null)
 */
export async function fillOnboardingCard(slot) {
  if (DEMO || !slot) return null;
  // erst die Grundlagen (dieselbe Ladung wie der Kopf-Hinweis); stehen sie, braucht die Übersicht nichts weiter
  // v3.14.0 (O6b) — außer nach dem Einspielen: „Wieder in Betrieb“ kommt auch mit fertigen Grundlagen und ausgeblendeter
  // Liste (sie ist neu und hat ihr eigenes „Ausblenden“)
  // v3.14.0 — der Zustand des Hauses frisch vom Server (er hängt an den Daten, auch an denen anderer Geräte)
  markSettingsStale();
  const basics = await loadSteps({ full: false });
  if (!slot.isConnected || ((basicsShown(basics).complete || listHidden()) && !basics.restore?.active)) return basics;
  // v3.15.0 (Feinschliff F6, A5-25) — Zähler, Ablesungen und Verträge aus der Ladung eben, nicht ein zweites Mal
  const res = await loadSteps({ full: true, base: basics });
  const shown = basicsShown(res);
  const restoreOnly = !!res.restore?.active && !res.restore.complete && (shown.complete || listHidden());
  if (!slot.isConnected || (!restoreOnly && (shown.complete || listHidden()))) return res;
  const progress = restoreOnly ? t('onboarding.progress', { done: res.restore.done, total: res.restore.total })
    : t('onboarding.chip', { done: shown.done, total: shown.total });
  slot.innerHTML = `<section class="card onb-card" aria-labelledby="onb-card-title" data-role="onboarding-card">
      <div class="card__head onb-card__head">
        <h2 class="card__title" id="onb-card-title">${icon('aufgaben')} ${escapeHtml(t('help.setup.title'))}</h2>
        <span class="muted small" data-role="onb-progress">${escapeHtml(progress)}</span>
        ${restoreOnly ? '' : `<button type="button" class="btn btn--ghost btn--sm" data-act="onb-hide">${icon(ACTION_ICONS.hide, { size: 16 })}<span>${escapeHtml(t('onboarding.hide'))}</span></button>`}
      </div>
      ${restoreOnly ? stepsHtml(res, { context: 'dashboard', only: ['restore'] }) : foldedStepsHtml(res)}
    </section>`;
  wireSteps(slot);
  wireFolds(slot);   // die Karte kommt nach dem Zeichnen der Übersicht
  slot.querySelector('[data-act="onb-hide"]')?.addEventListener('click', () => {
    setListHidden(true);
    slot.innerHTML = '';
    window.dispatchEvent(new CustomEvent('et:onboarding-hidden'));   // v3.14.0 (O7b) — Hauszustand: nur noch die kleine Zahl
    toastOk(t('onboarding.hiddenToast'));
  });
  return res;
}

/**
 * „Bereit für mehr?“ in den Platz des Vorschlags zum Hochstufen, wenn der leer bleibt.
 * @param {Element} box  [data-role="level-hint"]
 */
export async function fillMoreHint(box) {
  // nie neben dem Vorschlag zum Hochstufen (der kommt mit Gründen aus dem Haushalt), nicht weggeklickt, nicht als Experte
  const blocked = () => !box.isConnected || !!box.querySelector('.level-hint') || moreDismissed(currentLevel());
  if (DEMO || !box || currentLevel() === 'expert' || blocked()) return;
  const res = await loadSteps({ full: currentLevel() !== 'beginner' });
  if (blocked() || !res.more) return;
  box.innerHTML = moreHtml(res.more, { dismiss: true });
  wireSteps(box);
  box.querySelector('[data-act="onb-more-dismiss"]')?.addEventListener('click', () => { dismissMore(currentLevel()); box.innerHTML = ''; });
}
