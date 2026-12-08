// =====================================================================
// v3.14.0 — Hilfe „Was Energietracker kann“: die Funktionsliste (#/help/functions).
//
// Jede Funktion der App in den Gruppen des Menüs, mit drei Spalten: KI-Assistent (MCP), Home Assistant, weitere
// Anbindungen. Die Daten schreibt tools/build-funktionen.mjs aus docs/referenz/funktionen.json nach
// public/data/funktionen.<sprache>.json (deutsch und englisch; die fünf weiteren Sprachen zeigen den englischen Inhalt
// mit dem Hinweis des Handbuchs, nur der Rahmen ist übersetzt). Dieselbe Quelle ergibt die Seite im Handbuch und den
// Abschnitt der Projektseite.
//
// Gebaut aus den Bausteinen der Hilfe (lib/blocks.js): Suche oben, Legende als Infobox, Kacheln mit Summen, Gruppen
// zum Aufklappen, beim Öffnen zugeklappt. Jedes Zeichen einer Spalte lässt sich antippen und sagt dann, was genau geht.
// Der Filter blendet Zeilen aus; Gruppen ohne Zeile verschwinden, ihr Zähler nennt, was übrig ist.
// `?f=<kennung>` springt zu einer Funktion und öffnet ihre Gruppe.
// =====================================================================
import { t, tp, getLocale } from '../lib/i18n.js';
import { escapeHtml as esc } from '../lib/format.js';
import { rich } from '../lib/rich.js';
import { icon } from '../lib/icons.js';
import { docUrl, docsInOtherLanguage } from '../lib/docs.js';
import { tilesHtml, legendHtml, foldHtml, searchBarHtml, wireBlocks, revealIn } from '../lib/blocks.js';

const FILTERS = ['all', 'ai', 'ha', 'other', 'aiOpen'];
const cache = new Map();

/** Die Daten der Liste in der Sprache des Handbuchs (Deutsch, sonst Englisch). */
export function loadFunctions(lang = getLocale() === 'de' ? 'de' : 'en') {
  if (!cache.has(lang)) {
    const v = encodeURIComponent(document.body?.getAttribute('data-app-version') || '');
    const p = fetch(`public/data/funktionen.${lang}.json${v ? `?v=${v}` : ''}`)
      .then(res => { if (!res.ok) throw new Error(`HTTP ${res.status}`); return res.json(); })
      .catch((e) => { cache.delete(lang); throw e; });
    cache.set(lang, p);
  }
  return cache.get(lang);
}

const MARK = { ja: ['erfolg', 'full'], teilweise: ['teilweise', 'part'], nein: ['neutral', 'none'] };
const mark = (k) => `<span class="fn-mark fn-mark--${MARK[k][1]}">${icon(MARK[k][0], { size: 20, title: t(`functions.mark.${MARK[k][1]}`) })}</span>`;
const codes = (label, list) => (list?.length ? `<p class="fn-cell__label">${esc(label)}</p><p class="fn-codes">${list.map(x => `<code>${esc(x)}</code>`).join(' ')}</p>` : '');

/** Eine Zelle: Zeichen und Wort; gibt es mehr zu sagen, lässt sie sich antippen. */
function cell(col, head, body) {
  const label = `<span class="fn-cell__col">${esc(t(`functions.col.${col}`))}</span>`;
  return body
    ? `<div class="fn-cell" data-col="${col}">${label}<details class="fn-cell__more" data-fold-own><summary>${head}</summary><div class="fn-cell__body">${body}</div></details></div>`
    : `<div class="fn-cell" data-col="${col}">${label}<span class="fn-cell__fixed">${head}</span></div>`;
}

function aiCell(f) {
  const m = f.mcp;
  if (m.stufe === 'nein') {
    const word = { offen: t('functions.word.notYet'), bewusst: t('functions.word.staysInApp'), entfaellt: '' }[m.luecke] || '';
    return cell('ai', `${mark('nein')}${word ? `<span class="fn-word fn-word--quiet">${esc(word)}</span>` : ''}`, m.hinweis ? `<p>${esc(m.hinweis)}</p>` : '');
  }
  const word = t(`functions.word.${m.stufe === 'vorschlag' ? 'proposes' : 'reads'}${m.teilweise ? 'Part' : ''}`);
  const body = `${m.hinweis ? `<p>${esc(m.hinweis)}</p>` : ''}${codes(t('functions.tools'), m.werkzeuge)}${codes(t('functions.prompts'), m.prompts)}${codes(t('functions.resources'), m.ressourcen)}`;
  return cell('ai', `${mark(m.teilweise ? 'teilweise' : 'ja')}<span class="fn-word">${esc(word)}</span>`, body);
}

function haCell(f, ways) {
  const h = f.ha;
  if (h.stufe === 'nein') return cell('ha', mark('nein'), h.hinweis ? `<p>${esc(h.hinweis)}</p>` : '');
  const list = (h.wege || []).map(w => ways.ha[w]).filter(Boolean);
  const body = `${h.hinweis ? `<p>${esc(h.hinweis)}</p>` : ''}<ul class="fn-ways">${list.map(w => `<li><strong>${esc(w.name)}:</strong> ${esc(w.text)}</li>`).join('')}</ul>`;
  return cell('ha', `${mark(h.stufe)}<span class="fn-word">${esc(list.map(w => w.name).join(', '))}</span>`, body);
}

function otherCell(f, ways) {
  const list = (f.an || []).map(a => ({ ...ways.anbindungen[a.weg], hint: a.hinweis })).filter(w => w.name);
  if (!list.length) return cell('other', mark('nein'), '');
  const body = `<ul class="fn-ways">${list.map(w => `<li><strong>${esc(w.name)}:</strong> ${esc(w.hint || w.text)}</li>`).join('')}</ul>`;
  return cell('other', `${mark('ja')}<span class="fn-word">${esc(list.map(w => w.name).join(', '))}</span>`, body);
}

const rowHtml = (f, ways) => `
  <div class="fn-row" id="f-${esc(f.id)}" data-fn="${esc(f.id)}" data-ai="${f.mcp.stufe === 'nein' ? 0 : 1}" data-ha="${f.ha.stufe === 'nein' ? 0 : 1}" data-other="${f.an?.length ? 1 : 0}" data-ai-open="${f.mcp.luecke === 'offen' ? 1 : 0}">
    <div class="fn-row__main">
      <h3 class="fn-row__name">${esc(f.name)}</h3>
      <p class="fn-row__text">${esc(f.text)}</p>
      <p class="fn-row__meta"><span class="badge">${esc(t('functions.since', { version: f.seit }))}</span> <span class="muted">${esc(f.ort)}</span></p>
    </div>
    ${aiCell(f)}${haCell(f, ways)}${otherCell(f, ways)}
  </div>`;

function groupHtml(g, ways) {
  const n = (p) => g.funktionen.filter(p).length;
  const tag = (name, key, value) => `<span class="badge fn-tag" title="${esc(t(key))}">${icon(name, { size: 16 })}<span>${value}</span><span class="sr-only"> ${esc(t(key))}</span></span>`;
  return foldHtml({
    id: `fn-g-${g.id}`, icon: g.symbol, title: g.name, count: tp('functions.count', g.funktionen.length), cls: 'fn-group', role: g.id,
    body: `<p class="fn-group__text">${esc(g.text)} <span class="muted">${esc(g.ort)}</span>
        <span class="fn-group__sums">${tag('ki', 'functions.col.ai', n(f => f.mcp.stufe !== 'nein'))}${tag('home', 'functions.col.ha', n(f => f.ha.stufe !== 'nein'))}${tag('stecker', 'functions.col.other', n(f => f.an?.length))}</span></p>
      <div class="fn-head" aria-hidden="true"><span>${esc(t('functions.col.function'))}</span><span>${icon('ki')}${esc(t('functions.col.ai'))}</span><span>${icon('home')}${esc(t('functions.col.ha'))}</span><span>${icon('stecker')}${esc(t('functions.col.other'))}</span></div>
      ${g.funktionen.map(f => rowHtml(f, ways)).join('')}`,
  });
}

function waysHtml(id, key, voc) {
  const list = Object.values(voc);
  return foldHtml({ id, icon: id === 'fn-ways-ha' ? 'home' : 'stecker', title: t(key), count: String(list.length), cls: 'fn-waysbox',
    body: `<dl class="fn-waylist">${list.map(w => `<div><dt>${esc(w.name)}</dt><dd>${esc(w.text)}</dd></div>`).join('')}</dl>` });
}

export async function render(container, _params = [], ctx = {}) {
  const head = `
    <div class="view-header">
      <div>
        <h1 class="view-header__title">${esc(t('functions.title'))}</h1>
        <p class="view-header__subtitle" data-role="fn-subtitle"></p>
      </div>
      <div class="view-header__actions">
        <a class="btn btn--ghost btn--sm" href="#/help">${icon('links', { size: 16 })}<span>${esc(t('help.title'))}</span></a>
        <a class="btn btn--ghost btn--sm" href="${esc(docUrl('functions'))}" data-role="fn-doc">${icon('buch', { size: 16 })}<span>${esc(t('functions.handbook'))}</span></a>
      </div>
    </div>`;
  let d;
  try {
    d = await loadFunctions();
  } catch {
    container.innerHTML = `${head}<p class="infobox infobox--achtung" role="status">${esc(t('functions.failed'))}</p>`;
    return undefined;
  }
  const s = d.summen;
  const of = t('help.tiles.of', { total: s.n });
  container.innerHTML = `${head}
    ${searchBarHtml({ label: t('functions.search') })}
    ${docsInOtherLanguage() ? `<p class="infobox infobox--info doc-hint" role="note">${esc(t('help.docs.englishOnly'))}</p>` : ''}
    ${legendHtml({ lead: rich('functions.legend.lead'), items: [
      { mark: mark('ja'), text: t('functions.legend.full') }, { mark: mark('teilweise'), text: t('functions.legend.part') },
      { mark: mark('nein'), text: t('functions.legend.none') }, { mark: icon('ki', { size: 20 }), text: t('functions.legend.ai') }] })}
    ${tilesHtml([
      { icon: 'ki', title: t('functions.col.ai'), value: s.ki, of, note: t('functions.tile.ai', { read: s.lesen, propose: s.vorschlag, part: s.kiTeil }), role: 'fn-tile-ai' },
      { icon: 'home', title: t('functions.col.ha'), value: s.ha, of, note: t('functions.tile.ha', { full: s.haGanz, part: s.haTeil }), role: 'fn-tile-ha' },
      { icon: 'stecker', title: t('functions.col.other'), value: s.an, of, note: t('functions.tile.other'), role: 'fn-tile-other' }])}
    <div class="fn-filter" role="group" aria-label="${esc(t('functions.filter.label'))}" data-role="fn-filter">
      ${FILTERS.map(f => `<button type="button" class="btn btn--ghost btn--sm" data-filter="${f}" aria-pressed="${f === 'all'}">${f === 'ai' ? icon('ki', { size: 16 }) : f === 'ha' ? icon('home', { size: 16 }) : f === 'other' ? icon('stecker', { size: 16 }) : ''}<span>${esc(t(`functions.filter.${f}`, { count: s.offen }))}</span></button>`).join('')}
    </div>
    <div class="fn-list" data-role="fn-list" data-filter="all">
      ${d.gruppen.map(g => groupHtml(g, d.wege)).join('')}
    </div>
    ${waysHtml('fn-ways-ha', 'functions.ways.ha', d.wege.ha)}
    ${waysHtml('fn-ways-other', 'functions.ways.other', d.wege.anbindungen)}`;
  container.querySelector('[data-role="fn-subtitle"]').textContent = t('functions.subtitle', { version: d.version });

  const list = container.querySelector('[data-role="fn-list"]');
  const groups = [...list.querySelectorAll('.fn-group')];
  const KEY = { ai: 'ai', ha: 'ha', other: 'other', aiOpen: 'aiOpen' };
  let filter = 'all';
  // Zähler je Gruppe und leere Gruppen: nach Filter und Suche
  const recount = () => {
    for (const g of groups) {
      const rows = [...g.querySelectorAll('.fn-row')];
      const shown = rows.filter(r => !r.hidden && (filter === 'all' || r.dataset[KEY[filter]] === '1'));
      g.hidden = shown.length === 0;
      const count = g.querySelector('[data-role="fold-count"]');
      if (count) count.textContent = tp('functions.count', shown.length);
    }
  };
  const blocks = wireBlocks(container, { filter: '.fn-row', onQuery: recount });
  const onFilter = (ev) => {
    const btn = ev.target?.closest?.('[data-filter]');
    if (!btn || !container.contains(btn) || btn === list) return;
    filter = btn.dataset.filter;
    list.dataset.filter = filter;
    for (const b of container.querySelectorAll('[data-role="fn-filter"] [data-filter]')) b.setAttribute('aria-pressed', String(b === btn));
    recount();
  };
  container.querySelector('[data-role="fn-filter"]').addEventListener('click', onFilter);

  // Sprung zu einer Funktion: ihre Gruppe klappt auf (nach dem Router, der an den Anfang scrollt)
  const wanted = ctx.query?.get('f') || '';
  const target = /^[a-z0-9-]+$/.test(wanted) ? container.querySelector(`#f-${wanted}`) : null;
  let timer = null;
  if (target) {
    revealIn(target);
    target.classList.add('fn-row--focus');
    timer = setTimeout(() => { if (target.isConnected) target.scrollIntoView?.({ block: 'center' }); }, 0);
  }
  return () => {
    clearTimeout(timer);
    blocks.destroy();
  };
}
