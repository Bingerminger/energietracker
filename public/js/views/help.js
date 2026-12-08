// =====================================================================
// v2.13.0 (Review DOC-10, UI-17, UI-32, I18N-25, MKT-23) — Hilfe.
//
// Erste Schritte (dieselbe Liste wie auf der leeren Übersicht), die Begriffe
// aus dem Glossar-Katalog mit Suche und Sprungmarken, Dokumentation in der
// passenden Sprache, der Weg zu Fragen und Fehlermeldungen und was mit den
// Daten geschieht. Für Französisch, Italienisch, Spanisch, Portugiesisch und
// Niederländisch gibt es keine Doku — dort ist diese Seite die Hilfe.
//
// v3.4.0 (N1019) — Das Handbuch liegt auf dem eigenen Server und öffnet in
// der App (views/help-doc.js), passend zur Version und ohne Internet. Die
// Anwendungsfälle zeigen alle Fälle A–G und die Stufen als Kurztext in jeder
// Sprache, jeder mit dem Sprung in seinen Abschnitt (lib/docs.js CASES).
//
// v3.14.0 — Im Stil der Funktionsliste (lib/blocks.js): oben die Suche über diese Seite und das ganze Handbuch
// (lib/docs-search.js), darunter Kacheln mit Summen, dann die Inhalte als Abschnitte zum Aufklappen, beim Öffnen der
// Seite zugeklappt. Ein Sprung (`?term=`, `?section=setup`) und ein Treffer der Suche öffnen ihren Abschnitt.
// =====================================================================
import { t, tp, getLocale } from '../lib/i18n.js';
import { escapeHtml } from '../lib/format.js';
import { GLOSSARY, glossaryTerm, glossaryText, billLine } from '../components/info.js';
import { loadSteps, stepsHtml, wireSteps, listHidden, setListHidden } from '../lib/onboarding.js';   // v3.14.0 (Onboarding O3)
import { HS_STATES } from '../lib/household-state.js';   // v3.14.0 (Merge O7+O7b) — „Wo bin ich?“: nur bekannte Zustände
import { rich } from '../lib/rich.js';
import { docUrl, docsInOtherLanguage, ISSUES_URL, CASES, DEMO_URL, DISCUSSIONS_URL, roadmapUrl } from '../lib/docs.js';
import { icon } from '../lib/icons.js';
// v3.14.0 (O5) — „Beispielhaushalt ansehen“ öffnet dieselbe Wahl wie Startbildschirm und Übersicht (nur Verwalter, in der Demo alle)
import { openSetupWizard } from '../components/setup-wizard.js';
import { sessionRole } from '../lib/levels.js';
import { DEMO } from '../lib/demo-mode.js';
import { toastErr } from '../components/toast.js';
// v3.14.0 — Bausteine der Hilfe und Suche über das Handbuch
import { tileHtml, foldHtml, searchBarHtml, wireBlocks, revealIn } from '../lib/blocks.js';
import { loadHandbook, searchHandbook, handbookLang, hitRoute } from '../lib/docs-search.js';
import { SETUP_IDS } from '../lib/setup-scenes.js';
import { STATIONS } from '../lib/onboarding-map.js';
import { loadFunctions } from './help-functions.js';

const HANDBOOK_MIN = 2;      // ab so vielen Zeichen sucht die Startseite auch im Handbuch
const HANDBOOK_WAIT = 250;   // ms nach dem letzten Tastendruck
const HANDBOOK_HITS = 12;    // so viele Fundstellen zeigt die Startseite, der Rest als Zahl

/** Kachel „Erste Schritte“: mit der Summe, sobald die Liste da ist. */
function stepsTile(basics) {
  return tileHtml({ icon: 'aufgaben', title: t('help.setup.title'), act: 'fold-go', target: 'help-setup', role: 'tile-steps',
    value: basics ? basics.done : '', of: basics ? t('help.tiles.of', { total: basics.total }) : '', note: t('help.tiles.steps') });
}

/** Kachel „Was Energietracker kann“ (#/help/functions): mit der Zahl der Funktionen, sobald die Liste geladen ist. */
function functionsTile(n) {
  return tileHtml({ icon: 'klemmbrett', title: t('functions.title'), href: '#/help/functions', role: 'help-functions', value: n || '', note: t('functions.tileNote') });
}

/** Fundstellen im Handbuch: Seite und Abschnitt, darunter der Ausschnitt mit dem markierten Begriff. */
function hitsHtml(res, q) {
  if (!res.total) return `<p class="help-hits__title" data-role="doc-hits-title">${escapeHtml(t('help.search.handbookNone'))}</p>`;
  return `<h2 class="help-hits__title" data-role="doc-hits-title">${escapeHtml(tp('help.search.handbook', res.total))}</h2>
    <ul class="help-hits__list">
      ${res.hits.map(h => `<li class="help-hits__item"><a href="${escapeHtml(hitRoute(h, q))}">
        <span class="help-hits__where">${escapeHtml(h.page)}${h.section ? ` ${icon('rechts', { size: 16 })} ${escapeHtml(h.section)}` : ''}</span>
        <span class="help-hits__text">${escapeHtml(h.before)}${h.match ? `<mark class="search-mark">${escapeHtml(h.match)}</mark>` : ''}${escapeHtml(h.after)}</span>
      </a></li>`).join('')}
    </ul>
    ${res.total > res.hits.length ? `<p class="muted small" data-role="doc-hits-more">${escapeHtml(tp('help.search.more', res.total - res.hits.length))}</p>` : ''}`;
}

export async function render(container, _params = [], ctx = {}) {
  const terms = GLOSSARY
    .map(id => ({ id, term: glossaryTerm(id), text: glossaryText(id) }))
    .sort((a, b) => a.term.localeCompare(b.term));
  const doc = (page, key) => `<li><a href="${escapeHtml(docUrl(page))}">${escapeHtml(t(key))}</a></li>`;
  const version = document.body?.getAttribute('data-app-version') || '';

  container.innerHTML = `
    <div class="view-header">
      <div>
        <h1 class="view-header__title">${escapeHtml(t('help.title'))}</h1>
        <p class="view-header__subtitle">${escapeHtml(t('help.subtitle'))}</p>
      </div>
    </div>

    <!-- v3.14.0 — Suche oben: diese Seite (Begriffe, Anwendungsfälle, Erste Schritte) und das ganze Handbuch -->
    ${searchBarHtml({ label: t('help.search.label') })}
    <div class="help-hits" data-role="doc-hits" aria-live="polite" hidden></div>

    <!-- v3.12.0 (M6) — dieselbe Linkreihe wie oben im README -->
    <nav class="help-links-row" aria-label="${escapeHtml(t('help.links.label'))}" data-role="help-links">
      <a class="btn btn--ghost btn--sm" href="${DEMO_URL}" target="_blank" rel="noopener">${escapeHtml(t('help.links.demo'))}</a>
      <a class="btn btn--ghost btn--sm" href="${escapeHtml(docUrl('compendium'))}">${escapeHtml(t('help.links.handbook'))}</a>
      <a class="btn btn--ghost btn--sm" href="${roadmapUrl()}" target="_blank" rel="noopener">${escapeHtml(t('help.links.roadmap'))}</a>
      <a class="btn btn--ghost btn--sm" href="${DISCUSSIONS_URL}" target="_blank" rel="noopener">${escapeHtml(t('help.links.discussions'))}</a>
    </nav>

    <!-- v3.14.0 — Kacheln mit Summen statt Textblöcken: zwei Wege zu eigenen Seiten (Wegweiser, Prozesskarte aus O8,
         dieselbe wie in Doku und Projektseite), das Handbuch und die Abschnitte dieser Seite -->
    <div class="raster tiles" data-zellen="zahl" role="group" aria-label="${escapeHtml(t('help.tiles.label'))}" data-role="help-tiles">
      ${stepsTile(null)}
      ${functionsTile(null)}
      ${tileHtml({ icon: 'bausteine', title: t('setups.title'), href: '#/help/setups', role: 'help-setups', value: SETUP_IDS.length, note: t('help.tiles.setups') })}
      ${tileHtml({ icon: 'merker', title: t('onboarding.map.title'), href: '#/help/map', role: 'help-map', value: STATIONS.length, note: t('help.tiles.map') })}
      ${tileHtml({ icon: 'buch', title: t('help.doc.handbook'), href: docUrl('compendium'), role: 'tile-handbook', note: t('help.tiles.handbook', { version }) })}
      ${tileHtml({ icon: 'haushalt', title: t('help.cases.title'), act: 'fold-go', target: 'help-cases', role: 'tile-cases', value: CASES.length, note: t('help.tiles.cases') })}
      ${tileHtml({ icon: 'etikett', title: t('help.glossary.title'), act: 'fold-go', target: 'help-glossary', role: 'tile-terms', value: terms.length, note: t('help.tiles.terms') })}
    </div>

    ${foldHtml({ id: 'help-setup', icon: 'aufgaben', title: t('help.setup.title'), role: 'setup',
      body: `<div data-role="setup"><p class="muted">${escapeHtml(t('common.loading'))}</p></div>` })}

    ${foldHtml({ id: 'help-docs', icon: 'buch', title: t('help.docs.title'), role: 'docs', body: `
        <p class="help-actions help-docs__open">
          <a class="btn btn--primary btn--sm" href="${escapeHtml(docUrl('compendium'))}" data-role="handbook">${icon('buch')} ${escapeHtml(t('help.docs.open'))}</a>
        </p>
        <ul class="help-links">
          ${doc('start', 'help.docs.start')}
          ${doc('faq', 'help.docs.faq')}
          ${doc('glossary', 'help.docs.glossary')}
          ${doc('setup', 'help.docs.setup')}
          ${doc('useCases', 'help.docs.useCases')}
          ${doc('rights', 'rights.title')}
          ${doc('homeAssistant', 'help.docs.homeAssistant')}
          ${doc('aiAssistant', 'help.docs.aiAssistant')}
          ${doc('troubleshoot', 'help.docs.troubleshoot')}
        </ul>
        <p class="muted small">${escapeHtml(t('help.docs.local', { version }))}</p>
        ${docsInOtherLanguage() ? `<p class="muted small">${escapeHtml(t('help.docs.englishOnly'))}</p>` : ''}` })}

    ${foldHtml({ id: 'help-cases', icon: 'haushalt', title: t('help.cases.title'), count: CASES.length, cls: 'help-cases', role: 'cases', body: `
      <dl class="help-cases__list">
        ${CASES.map(c => `<div class="help-cases__item" id="${escapeHtml(c.anchor)}">
          <dt>${escapeHtml(t(`help.cases.${c.id}.title`))}</dt>
          <dd>${escapeHtml(t(`help.cases.${c.id}.text`))}</dd>
          <dd class="help-cases__more"><a href="${escapeHtml(docUrl(c.page, c.anchor))}">${escapeHtml(t('help.cases.more'))}</a></dd>
        </div>`).join('')}
      </dl>
      <p class="help-actions help-fold-actions">
        ${DEMO || sessionRole() !== 'member' ? `<button type="button" class="btn btn--ghost btn--sm" data-act="try-example">${icon('suche', { size: 16 })}<span>${escapeHtml(t('help.cases.tryExample'))}</span></button>` : ''}
        <a class="btn btn--ghost btn--sm" href="${escapeHtml(docUrl('useCases'))}">${escapeHtml(t('help.docs.useCases'))}</a>
      </p>` })}

    ${foldHtml({ id: 'help-glossary', icon: 'etikett', title: t('help.glossary.title'), count: terms.length, cls: 'help-glossary', role: 'glossary', body: `
      <dl class="glossary-list" data-role="glossary">
        ${terms.map(x => `
        <div class="glossary-list__item" id="g-${escapeHtml(x.id)}" data-term="${escapeHtml(x.id)}">
          <dt>${escapeHtml(x.term)}</dt>
          <dd>${escapeHtml(x.text)}</dd>
          ${billLine(x.id) ? `<dd class="glossary-list__bill muted small">${escapeHtml(billLine(x.id))}</dd>` : ''}
        </div>`).join('')}
      </dl>
      <p class="muted" data-role="none" hidden>${escapeHtml(t('help.glossary.none'))}</p>` })}

    ${foldHtml({ id: 'help-support', icon: 'hilfe', title: t('help.support.title'), role: 'support', body: `
        <p class="small">${escapeHtml(t('help.support.text'))}</p>
        <p class="help-actions">
          <a class="btn btn--ghost btn--sm" href="${ISSUES_URL}" target="_blank" rel="noopener">${escapeHtml(t('help.support.issues'))}</a>
          <a class="btn btn--ghost btn--sm" href="#/settings/system">${escapeHtml(t('help.support.diagnostics'))}</a>
        </p>` })}

    ${foldHtml({ id: 'help-privacy', icon: 'schloss', title: t('help.privacy.title'), role: 'privacy', body: `
        <p class="small">${escapeHtml(t('help.privacy.text'))}</p>` })}`;

  container.querySelector('[data-act="try-example"]')?.addEventListener('click', () => openSetupWizard({ start: 'demo' }).catch(e => toastErr(e.message)));
  const items = [...container.querySelectorAll('.glossary-list__item')];
  const none = container.querySelector('[data-role="none"]');
  const hitsBox = container.querySelector('[data-role="doc-hits"]');

  // Suche oben. Auf dieser Seite sofort (lib/blocks.js): Begriffe und Anwendungsfälle ohne Fund verschwinden, Abschnitte
  // mit Fund klappen auf. Im Handbuch kurz nach dem letzten Tastendruck; es lädt beim ersten Mal nach.
  let run = 0;
  let timer = null;
  const onQuery = (q) => {
    none.hidden = !q || items.some(el => !el.hidden);
    clearTimeout(timer);
    const my = ++run;
    if (q.length < HANDBOOK_MIN) { hitsBox.hidden = true; hitsBox.innerHTML = ''; return; }
    timer = setTimeout(async () => {
      if (!hitsBox.innerHTML) { hitsBox.innerHTML = `<p class="help-hits__title" role="status">${escapeHtml(t('help.search.loading'))}</p>`; hitsBox.hidden = false; }
      try {
        const pages = await loadHandbook(handbookLang(getLocale()));
        if (my !== run || !hitsBox.isConnected) return;
        hitsBox.innerHTML = hitsHtml(searchHandbook(pages, q, { limit: HANDBOOK_HITS }), q);
      } catch {
        if (my !== run || !hitsBox.isConnected) return;
        hitsBox.innerHTML = `<p class="infobox infobox--achtung" role="status">${escapeHtml(t('help.search.failed'))}</p>`;
      }
      hitsBox.hidden = false;
    }, HANDBOOK_WAIT);
  };
  const blocks = wireBlocks(container, { filter: '.glossary-list__item, .help-cases__item', onQuery });
  // v3.14.0 — die Zahl der Funktionen an ihrer Kachel (dieselben Daten wie die Ansicht, einmal geladen)
  loadFunctions().then((d) => {
    const tile = container.querySelector('[data-role="help-functions"]');
    if (tile?.isConnected && d?.summen?.n) tile.outerHTML = functionsTile(d.summen.n);
  }).catch(() => {});

  // Sprung aus einem ⓘ-Popover: #/help?term=hdd — der Abschnitt „Begriffe“ klappt auf
  const wanted = ctx.query?.get('term');
  const target = wanted ? items.find(el => el.dataset.term === wanted) : null;
  if (target) {
    revealIn(target);
    target.classList.add('glossary-list__item--focus');
    target.scrollIntoView?.({ block: 'center' });
  }

  // v3.14.0 (Onboarding O3) — dieselbe Liste wie auf der Übersicht und hinter dem Kopf-Hinweis, nach Stufen; hier immer
  // da, auch wenn sie auf der Übersicht ausgeblendet ist (dann mit dem Weg zurück)
  const res = await loadSteps({ full: true }).catch(() => null);
  const box = container.querySelector('[data-role="setup"]');
  if (box && box.isConnected && res) {
    box.innerHTML = `${res.basics.complete ? `<p class="infobox infobox--erfolg" data-role="basics-done">${rich('onboarding.basicsDone')}</p>` : ''}
      ${stepsHtml(res, { context: 'help' })}
      ${listHidden() && !res.basics.complete ? `<p class="small"><button type="button" class="btn btn--ghost btn--sm" data-act="onb-show">${icon('home', { size: 16 })}<span>${escapeHtml(t('onboarding.show'))}</span></button></p>` : ''}`;
    wireSteps(box);
    box.querySelector('[data-act="onb-show"]')?.addEventListener('click', (ev) => { setListHidden(false); ev.currentTarget.closest('p')?.remove(); });
    // v3.14.0 — die Summe der Grundlagen an der Kachel und am Kopf des Abschnitts (dieselbe Zahl wie in der Liste)
    const tile = container.querySelector('[data-role="tile-steps"]');
    if (tile) tile.outerHTML = stepsTile(res.basics);
    const head = container.querySelector('#help-setup .fold__btn');
    if (head && !head.querySelector('.fold__count')) {
      head.insertAdjacentHTML('beforeend', `<span class="fold__count" data-role="fold-count">${escapeHtml(`${res.basics.done} ${t('help.tiles.of', { total: res.basics.total })}`)}</span>`);
    }
  }

  // v3.14.0 (O7b, seit O8 über „Zur Liste …“ der Prozesskarte #/help/map) — zur Liste „Erste Schritte“ (`at` nennt den Zustand des Hauses, für die
  // Prozesskarte aus O8). Erst nach dem Router, der nach render() den Fokus auf die Ansicht setzt und nach oben scrollt.
  // v3.14.0 (Merge O7+O7b) — dorthin, wo die Liste nennt, was der Hauszustand sagt: „Wieder in Betrieb“ an die Gruppe (die
  // Pfadleiste kennt nur die Stufen und steht auf der eigenen), sonst an „Erste Schritte“ mit der Pfadleiste darunter.
  // `at` kommt aus der Adresse: nur ein bekannter Zustand zählt.
  // v3.14.0 — der Sprung zu einem Begriff noch einmal nach dem Router (er setzt die Ansicht bei jeder Navigation an den
  // Anfang; bis dahin ging der Sprung aus einem ⓘ dabei verloren)
  if (target) setTimeout(() => { if (target.isConnected) target.scrollIntoView?.({ block: 'center' }); }, 0);

  if (ctx.query?.get('section') === 'setup') {
    const at = HS_STATES.includes(ctx.query.get('at')) ? ctx.query.get('at') : null;
    setTimeout(() => {
      const heading = container.querySelector('#help-setup');
      if (!heading?.isConnected) return;
      const group = at === 'restored' ? container.querySelector('[data-group="restore"] .onb-group__title') : null;
      const target = group || heading;
      // v3.14.0 — der Abschnitt „Erste Schritte“ ist das Ziel des Sprungs: Er klappt auf
      revealIn(target);
      target.setAttribute('tabindex', '-1');
      (group || heading.closest('section'))?.scrollIntoView?.({ block: 'start' });
      target.focus?.({ preventScroll: true });
    }, 0);
  }
  return () => {
    clearTimeout(timer);
    blocks.destroy();
  };
}
