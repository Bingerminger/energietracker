// =====================================================================
// v3.14.0 (Onboarding O8) — Hilfe „So richtest du ein“: die Prozesskarte des Einstiegs (#/help/map).
//
// Eine Quelle: Stationen, Fragen, Auswirkungen, ⓘ, Abzweige, Lebenszyklus und drei Stufen kommen aus
// lib/onboarding-map.js, die Bilder aus lib/onboarding-map-svg.js (dieselben, die tools/build-onboarding-map.mjs für Doku
// und Projektseite schreibt). Die Seite sagt nichts, was nicht in der Karte steht.
//
// „Du bist hier“: aus dem Zustand des Hauses (household_state in GET /api/settings, dieselbe Regel wie Startbildschirm,
// Hauszustand oben und Assistent). `at` aus der Adresse („Wo bin ich?“ im Hauszustand) gilt nur, wenn der Server keinen
// Zustand nennt (älterer Stand), und nur als bekannter Zustand. Die öffentliche Demo ist immer „Beispiel“. Ein neues Haus
// mit gemerktem Entwurf („Später weitermachen“) steht an der Station dieses Entwurfs.
//
// #/help/map/<unterkarte> (etwa u-d) springt zu dieser Unterkarte; jede Station verlinkt die ihre.
// =====================================================================
import { t } from '../lib/i18n.js';
import { richText } from '../lib/rich.js';
import { escapeHtml as esc } from '../lib/format.js';
import { docUrl } from '../lib/docs.js';
import { icon } from '../lib/icons.js';
import { infoToggle } from '../components/info-toggle.js';
import { api } from '../api.js';
import { getSettings } from '../state.js';
import { DEMO } from '../lib/demo-mode.js';
import { HS_STATES } from '../lib/household-state.js';
import { sessionRole } from '../lib/levels.js';
import { readDraft } from '../components/setup-wizard.js';
import { STATIONS, STEPS, BRANCHES, SUBPROCESSES, LIFECYCLE, HERE, mapText, targetName, stationById } from '../lib/onboarding-map.js';
import { mainMapSvg, subMapSvg, lifecycleSvg, stagesSvg } from '../lib/onboarding-map-svg.js';
// v3.14.0 — Suche oben und „Alle auf-/zuklappen“ für die Stationen, auf Papier alle offen
import { searchBarHtml, wireBlocks } from '../lib/blocks.js';

const subSlug = (id) => id.toLowerCase();
const subOf = (slug) => SUBPROCESSES.find(p => subSlug(p.id) === slug) || null;
const txt = (ref) => richText(mapText(ref, t));

/**
 * Wo das Haus steht.
 * @param {{hs?: string|null, at?: string|null, demo?: boolean, draft?: {step?: string}|null}} o
 * @returns {{state: string|null, place: {station?: string, sub?: string}|null}}
 */
export function hereOf({ hs = null, at = null, demo = false, draft = null } = {}) {
  const state = demo ? 'demo' : HS_STATES.includes(hs) ? hs : (!hs && HS_STATES.includes(at)) ? at : null;
  if (!state) return { state: null, place: null };
  const station = state === 'new' && draft?.step ? STEPS[draft.step]?.station : null;
  return { state, place: station ? { station } : HERE[state] };
}

/** Beide Fassungen eines Bilds; die Seite zeigt per Container-Abfrage die passende (wie der Wegweiser). */
const figure = (draw, role) => `<div class="guide-scene" data-role="${role}">
    <div class="guide-scene__wide">${draw('wide')}</div>
    <div class="guide-scene__narrow">${draw('narrow')}</div>
  </div>`;

/** Ziel als Link: eine Route der App oder die Unterkarte hier auf der Seite. */
const hrefOf = (to) => (to.route ? to.route : to.sub ? `#/help/map/${subSlug(to.sub)}` : '#/help/map');

/** Klein, immer erreichbar (Abzweig ohne eigene Schritte, etwa „Leer anfangen“): Name und wohin er führt. */
function smallHtml(step) {
  const list = BRANCHES.filter(b => !b.steps && b.from === step);
  if (!list.length) return '';
  return `<p class="small map-step__small" data-role="map-small"><span class="muted">${esc(t('onboarding.map.always'))}:</span> ${list.map(b =>
    `<a class="guide-link" href="${esc(hrefOf(b.to))}">${esc(t(b.labelKey))}</a> → ${esc(mapText(targetName(b.to), t))}`).join('; ')}</p>`;
}

/** Eine Station zum Aufklappen: je Schritt die Frage (ⓘ daneben) und die Antworten mit ihrer Auswirkung. */
function stationHtml(s, here) {
  const on = here?.station === s.id;
  const steps = s.steps.map(step => STEPS[step]).filter(a => a.questionKey);
  const subs = SUBPROCESSES.filter(p => p.station === s.id || (s.id === 'look' && p.id === 'U-A') || (s.id === 'done' && p.id === 'U-L'));
  return `<details class="map-station" data-station="${esc(s.id)}"${on ? ' open' : ''}>
    <summary><span class="map-station__num" aria-hidden="true">${s.n}</span><span class="map-station__title">${esc(t(s.titleKey))}</span>
      ${on ? `<span class="badge badge--info" data-role="map-here-tag">${esc(t('onboarding.here'))}</span>` : ''}</summary>
    <div class="map-station__body">
      ${steps.map(a => {
        const step = Object.keys(STEPS).find(k => STEPS[k] === a);
        const info = (a.info || []).map(i => `<p>${txt(i)}</p>`).join('');
        const it = info ? infoToggle(`map-info-${step}`, t(a.questionKey), info) : { button: '', body: '' };
        return `<div class="map-step" data-step="${esc(step)}">
          <p class="map-step__q"><span class="map-step__text"><span class="muted small">${esc(t('onboarding.map.question'))}</span> <strong>${esc(t(a.questionKey))}</strong></span>${it.button}</p>
          ${it.body}
          <ul class="map-step__answers" aria-label="${esc(t('onboarding.map.answers'))}">
            ${a.answers.map(x => `<li data-answer="${esc(x.id)}"><strong>${esc(t(x.labelKey))}:</strong> ${txt(x.effect)}</li>`).join('')}
          </ul>
          ${(a.more || []).map(m => {
            // v3.14.0 — Unterfrage im selben Schritt (etwa die Quelle der Heizwärme), mit ihren Antworten und ⓘ
            const mi = (m.info || []).map(i => `<p>${txt(i)}</p>`).join('');
            const mt = mi ? infoToggle(`map-info-${step}-${m.id}`, t(m.questionKey), mi) : { button: '', body: '' };
            return `<div class="map-step__more" data-more="${esc(m.id)}">
              <p class="map-step__q"><span class="map-step__text"><span class="muted small">${esc(t('onboarding.map.question'))}</span> <strong>${esc(t(m.questionKey))}</strong>${m.whenText ? ` <span class="muted small" data-role="map-more-when">(${txt(m.whenText)})</span>` : ''}</span>${mt.button}</p>
              ${mt.body}
              <ul class="map-step__answers" aria-label="${esc(t('onboarding.map.answers'))}">
                ${m.answers.map(x => `<li data-answer="${esc(x.id)}"><strong>${esc(t(x.labelKey))}:</strong> ${txt(x.effect)}</li>`).join('')}
              </ul>
            </div>`;
          }).join('')}
          ${smallHtml(step)}
        </div>`;
      }).join('')}
      ${subs.length ? `<p class="map-station__subs">${subs.map(p => `<a class="guide-link" href="#/help/map/${subSlug(p.id)}">${icon('rechts', { size: 16 })}${esc(t(p.titleKey))}</a>`).join('')}</p>` : ''}
    </div>
  </details>`;
}

export async function render(container, params = [], ctx = {}) {
  // frisch vom Server wie der Hauszustand oben (der Zwischenspeicher der Einstellungen kann älter sein als die Grundlagen)
  const settings = DEMO ? null : await api.settings().catch(() => getSettings().catch(() => null));
  const at = ctx.query?.get('at') || null;
  const { state, place } = hereOf({ hs: settings?.household_state?.state || null, at, demo: DEMO, draft: readDraft() });
  const placeName = place ? t(place.station ? stationById(place.station).titleKey : SUBPROCESSES.find(p => p.id === place.sub).titleKey) : '';
  // „Wieder in Betrieb“ steht nur in der Liste der Verwalter (Mitglieder sehen dort „Erste Schritte“)
  const listKey = state === 'restored' && sessionRole() !== 'member' ? 'onboarding.restore.group.title' : 'help.setup.title';
  const current = subOf(params[0] || '');

  container.innerHTML = `
    <div class="view-header">
      <div>
        <h1 class="view-header__title">${esc(t('onboarding.map.title'))}</h1>
        <p class="view-header__subtitle">${esc(t('onboarding.map.subtitle'))}</p>
      </div>
      <div class="view-header__actions">
        <a class="btn btn--ghost btn--sm" href="#/help">${icon('links', { size: 16 })}<span>${esc(t('help.title'))}</span></a>
        <a class="btn btn--ghost btn--sm" href="${esc(docUrl('setupMap'))}" data-role="map-doc">${icon('buch', { size: 16 })}<span>${esc(t('help.docs.open'))}</span></a>
      </div>
    </div>
    ${place ? `<div class="infobox infobox--info infobox--zeile" data-role="map-here" data-state="${esc(state)}">
      <span>${richText(t('onboarding.map.where', { place: placeName }))}</span>
      ${['setup', 'ready', 'restored'].includes(state) && !DEMO ? `<span class="infobox__aktion"><a class="btn btn--sm btn--ghost" href="#/help?section=setup&amp;at=${esc(state)}" data-role="map-to-list">${icon('rechts', { size: 16 })}<span>${esc(t('onboarding.map.toList', { list: t(listKey) }))}</span></a></span>` : ''}
    </div>` : ''}
    ${searchBarHtml({ label: t('help.doc.search') })}

    <section class="card map-section" aria-labelledby="map-main">
      <h2 class="card__title" id="map-main">${esc(t('onboarding.map.main'))}</h2>
      ${figure((variant) => mainMapSvg({ variant, here: place }), 'map-main-figure')}
      <div class="map-stations">${STATIONS.map(s => stationHtml(s, place)).join('')}</div>
    </section>

    <section class="card map-section" aria-labelledby="map-subs">
      <h2 class="card__title" id="map-subs">${esc(t('onboarding.map.subs'))}</h2>
      <nav class="map-sub-links" aria-label="${esc(t('onboarding.map.subs'))}">
        ${SUBPROCESSES.map(p => `<a class="guide-link${current === p ? ' guide-link--on' : ''}" href="#/help/map/${subSlug(p.id)}"${current === p ? ' aria-current="true"' : ''}>${esc(t(p.titleKey))}</a>`).join('')}
      </nav>
      ${SUBPROCESSES.map(p => `<section class="map-sub" id="map-sub-${subSlug(p.id)}" data-sub="${esc(p.id)}" aria-labelledby="map-sub-${subSlug(p.id)}-title">
        <h3 class="map-sub__title" id="map-sub-${subSlug(p.id)}-title">${esc(t(p.titleKey))}${place?.sub === p.id ? ` <span class="badge badge--info" data-role="map-here-tag">${esc(t('onboarding.here'))}</span>` : ''}</h3>
        <p class="small">${txt(p.text)}</p>
        ${figure((variant) => subMapSvg(p.id, { variant }), `map-sub-figure-${subSlug(p.id)}`)}
      </section>`).join('')}
    </section>

    <section class="card map-section" aria-labelledby="map-life">
      <h2 class="card__title" id="map-life">${esc(t('householdState.name'))}</h2>
      <p class="small">${esc(t('onboarding.map.life.lead'))}</p>
      ${figure((variant) => lifecycleSvg({ variant, here: state }), 'map-life-figure')}
      <p class="small" data-role="map-rule">${txt(LIFECYCLE.rule)}</p>
    </section>

    <section class="card map-section" aria-labelledby="map-stages">
      <h2 class="card__title" id="map-stages">${esc(t('onboarding.map.stages.title'))}</h2>
      ${figure((variant) => stagesSvg({ variant }), 'map-stages-figure')}
      <ul class="small map-stages__where">
        <li>${txt('onboarding.map.stages.demo')}</li>
        <li>${txt({ key: 'onboarding.map.stages.app', params: { other: 'householdState.otherDemo' } })}</li>
      </ul>
    </section>`;

  // Unterkarte aus der Adresse: dorthin springen (nach dem Router, der nach render() nach oben scrollt)
  if (current) {
    setTimeout(() => {
      const head = container.querySelector(`#map-sub-${subSlug(current.id)}-title`);
      if (!head?.isConnected) return;
      head.setAttribute('tabindex', '-1');
      head.closest('section')?.scrollIntoView?.({ block: 'start' });
      head.focus?.({ preventScroll: true });
    }, 0);
  }
  // v3.14.0 — die Stationen sind zugeklappt bis auf die, an der das Haus steht; ein Treffer der Suche öffnet seine Station
  const blocks = wireBlocks(container);
  return () => blocks.destroy();
}
