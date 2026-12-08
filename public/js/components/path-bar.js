// =====================================================================
// v3.14.0 (Onboarding O7, D8) — Pfadleiste: Wo bin ich?
//
// Eine Bauart für den Einrichtungsassistenten (Stationen 1–6) und die Liste „Erste Schritte“ (Grundlagen → Erfahren →
// Experte). Je Station ein Strich oben, darunter die Marke und der Kurzname; der Langname steht als `title` und für
// Bildschirmleser. Der Zustand nie nur als Farbe: Marke als Grafik oder Zahl, dazu Text für Bildschirmleser.
//   done  erledigt   Haken; mit `go` ein Knopf zurück (data-act, data-goto)
//   now   jetzt      Merker (wie „Du bist hier“), aria-current="step"
//   open  offen      Zahl mit gestricheltem Rand (liegt vor „jetzt“, ist aber nicht fertig; nur in der Liste)
//   next  kommt      Zahl
// Schmal (bis 560 px) in Reihen zu drei (vier Stationen: zwei), damit jeder Kurzname ganz dasteht (Test
// tests/onboarding-path-layout.test.mjs, 320 bis 1280 px in fr, de, nl).
// =====================================================================
import { t } from '../lib/i18n.js';
import { escapeHtml as esc } from '../lib/format.js';
import { icon } from '../lib/icons.js';

export const PATH_STATES = ['done', 'now', 'open', 'next'];
/** Beschriftung der Leiste für Bildschirmleser (Assistent). */
export const PATH_LABEL_KEY = 'setup.path.label';

/**
 * Die Stationen als <li> (für ein vorhandenes <ol class="setup-path">).
 * @param {Array<{id: string, n: number, label: string, title: string, state: string, go?: boolean}>} stations
 * @param {{act?: string}} [o]  act: data-act der Knöpfe zurück
 */
export function pathStationsHtml(stations, { act = 'station' } = {}) {
  return (stations || []).map((s) => {
    const state = PATH_STATES.includes(s.state) ? s.state : 'next';
    const mark = state === 'done' ? icon('haken', { size: 16 }) : state === 'now' ? icon('merker', { size: 16 }) : esc(String(s.n));
    const said = t('setup.path.state.' + state);
    const inner = `<span class="setup-path__mark" aria-hidden="true">${mark}</span>`
      + `<span class="setup-path__name" aria-hidden="true">${esc(s.label)}</span>`
      + `<span class="sr-only">${esc(t('setup.path.station', { station: s.title, state: said }))}</span>`;
    const body = state === 'done' && s.go
      ? `<button type="button" class="setup-path__go" data-act="${esc(act)}" data-goto="${esc(s.id)}" title="${esc(s.title)}"
          aria-label="${esc(t('setup.path.back', { station: s.title }))}">${inner}</button>`
      : `<span class="setup-path__at" title="${esc(s.title)}">${inner}</span>`;
    return `<li class="setup-steps__seg setup-path__station is-${state}" data-station="${esc(s.id)}" data-state="${state}"${state === 'now' ? ' aria-current="step"' : ''}>${body}</li>`;
  }).join('');
}

/**
 * Die ganze Leiste (Liste „Erste Schritte“).
 * @param {Array<object>} stations  wie pathStationsHtml
 * @param {{label: string, role?: string, act?: string}} o
 */
export function pathBarHtml(stations, { label, role = 'onb-path', act = 'onb-station' } = {}) {
  return `<ol class="setup-steps__bar setup-path" data-role="${esc(role)}" data-count="${(stations || []).length}" aria-label="${esc(label)}">${pathStationsHtml(stations, { act })}</ol>`;
}
