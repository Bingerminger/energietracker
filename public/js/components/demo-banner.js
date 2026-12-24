// =====================================================================
// v3.14.0 (Onboarding O3) — Beispielhaushalt-Banner auf jeder Seite.
//
// Solange der Haushalt als Beispiel markiert ist (`demo_household` aus O1, in
// GET /api/settings): eine Leiste „Beispielhaushalt (Name) · nicht deine Daten ·
// Verlassen“. Die Leiste lässt sich einklappen (je Gerät und Beispiel) — wie die
// Hinweisleiste der öffentlichen Demo, deren Form sie teilt. „Verlassen“ öffnet
// den Dialog (components/demo-leave.js), nur für Verwalter; Mitglieder lesen, wer
// ihn verlassen kann. Ohne Markierung (auch ein Beispiel von vor diesem Stand)
// kein Banner. Nicht in der öffentlichen Demo (dort ist alles ein Beispiel und
// nichts zu verlassen). Gleich im Container und in der Home-Assistant-App
// (dieselbe Oberfläche hinter Ingress).
//
// v3.14.0 (O7b) — das Kennzeichen „Beispielhaushalt“ neben dem Logo ist weg: Den
// Zustand zeigt der Hauszustand oben (components/household-state.js, eine Anzeige
// statt zwei). Die eingeklappte Leiste öffnet seine Karte wieder (showDemoBar).
// =====================================================================
import { t, tp } from '../lib/i18n.js';
import { DEMO } from '../lib/demo-mode.js';
import { sessionRole } from '../lib/levels.js';
import { icon } from '../lib/icons.js';
import { ACTION_ICONS } from '../lib/onboarding-map.js';   // v3.14.0 (Merge O7+O7b) — dieselbe Grafik je Handlung
import { demoName, demoLeaveOffered, openDemoLeave } from './demo-leave.js';
import { toastErr } from './toast.js';

export const BAR_ID = 'household-demo-bar';
const COLLAPSED_KEY = 'et-demo-bar-collapsed';

const collapsedFor = (marker) => {
  try { return localStorage.getItem(COLLAPSED_KEY) === String(marker?.loaded_at || '1'); } catch { return false; }
};
const setCollapsed = (marker, on) => {
  try { if (on) localStorage.setItem(COLLAPSED_KEY, String(marker?.loaded_at || '1')); else localStorage.removeItem(COLLAPSED_KEY); } catch { /* nur jetzt */ }
};

/** Höhe der Leiste samt Abstand als --household-bar-h (0 ohne Leiste): Speicherleisten und Platz unten rücken hoch. */
function setBarHeight(bar) {
  const h = bar && bar.isConnected && !bar.hidden ? Math.ceil(bar.offsetHeight) + 16 : 0;
  document.documentElement.style.setProperty('--household-bar-h', `${h}px`);
}

/** Die Leiste zeigen oder einklappen (gemerkt je Gerät und Beispiel). */
let showBar = null;

/** v3.14.0 (O7b) — Ist die Leiste eingeklappt? (false ohne Leiste) */
export function demoBarHidden() {
  const bar = document.getElementById(BAR_ID);
  return !!bar && bar.hidden;
}

/** v3.14.0 (O7b) — die eingeklappte Leiste wieder zeigen (Karte des Hauszustands). */
export function showDemoBar() {
  if (document.getElementById(BAR_ID)) showBar?.(true);
}

/**
 * Banner zeigen (oder entfernen, wenn `marker` leer ist).
 * @param {{persona: string, loaded_at?: string}|null} marker
 * @param {{demo?: boolean, role?: string, held?: number}} [o]
 *        held: v3.14.0 — Stände aus Home Assistant, die auf das eigene Haus warten (`household_state.held`); die Leiste
 *        sagt es, damit niemand sie für verloren hält
 */
export function mountDemoBanner(marker, { demo = DEMO, role = sessionRole(), held = 0 } = {}) {
  const old = document.getElementById(BAR_ID);
  if (!marker || demo) { old?.remove(); showBar = null; setBarHeight(null); return null; }
  old?.remove();
  const name = demoName(marker.persona);

  const bar = document.createElement('div');
  bar.id = BAR_ID;
  bar.className = 'demo-bar demo-bar--household';
  bar.setAttribute('role', 'note');
  bar.setAttribute('aria-label', t('demoBanner.chip'));
  bar.dataset.role = 'household-demo-bar';
  const text = document.createElement('p');
  text.className = 'demo-bar__text';
  const strong = document.createElement('strong');
  strong.textContent = t('demoBanner.title', { name });
  text.append(strong, document.createTextNode(` · ${t('demoBanner.notYours')}`));
  const waiting = Math.max(0, Number(held) || 0);
  if (waiting > 0) {
    const kept = document.createElement('span');
    kept.dataset.role = 'demo-held';
    kept.textContent = ` · ${tp('demoBanner.held', waiting, { count: waiting })}`;
    text.append(kept);
  }
  bar.append(text);
  if (demoLeaveOffered(marker, demo, role)) {
    const leave = document.createElement('button');
    leave.type = 'button';
    leave.className = 'btn btn--primary btn--sm';
    leave.dataset.act = 'demo-leave';
    leave.innerHTML = `${icon(ACTION_ICONS.leave, { size: 16 })} `;   // v3.14.0 (O7b, Merge O7+O7b) — Grafik „Verlassen“ wie überall
    // v3.15.0 (Feinschliff fs3) — das Wort in einer eigenen Spanne: am Handy steht nur die Grafik (components.css), für
    // Vorleser bleibt das Wort; die Leiste wird dort einzeilig
    const label = document.createElement('span');
    label.className = 'demo-bar__label';
    label.textContent = t('demoBanner.leaveShort');
    leave.append(label);
    leave.addEventListener('click', () => openDemoLeave().catch(e => toastErr(e.message)));
    bar.append(leave);
  } else {
    // v3.14.0 — ohne „Verlassen“ (Mitglied): schmal zwei Zeilen mit dem × daneben; den Satz, wer verlassen kann, sagt dort
    // die Karte des Hauszustands (components.css `.demo-bar--member`)
    bar.classList.add('demo-bar--member');
    const who = document.createElement('span');
    who.className = 'demo-bar__text small';
    who.dataset.role = 'demo-leave-admin';
    who.textContent = t('demoBanner.adminLeaves');
    bar.append(who);
  }
  const close = document.createElement('button');
  close.type = 'button';
  close.className = 'demo-bar__close';
  close.setAttribute('aria-label', t('demoBanner.collapse'));
  close.innerHTML = icon('kreuz', { size: 16 });
  bar.append(close);
  document.body.append(bar);

  const show = (on) => { bar.hidden = !on; setCollapsed(marker, !on); setBarHeight(on ? bar : null); };
  showBar = show;
  show(!collapsedFor(marker));
  // die Leiste kann umbrechen (Sprache, Breite): ihre Höhe hält, was unten klebt, frei (components.css)
  if (typeof ResizeObserver !== 'undefined') new ResizeObserver(() => setBarHeight(bar.hidden ? null : bar)).observe(bar);
  close.addEventListener('click', () => show(false));
  return bar;
}
