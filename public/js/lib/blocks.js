// =====================================================================
// v3.14.0 — Bausteine für Seiten mit viel Text (Hilfe, Handbuch, Funktionsliste): eine Stelle für
//
//   • Kachel mit Summe            tileHtml(), tilesHtml()
//   • Legende als Infobox         legendHtml()
//   • aufklappbarer Abschnitt     foldHtml(), foldByHeading(), setFold(), revealIn()
//   • Suchfeld oben mit Treffern  searchBarHtml()
//   • „Alle auf-/zuklappen“       in der Suchleiste
//   • das Verhalten dazu          wireBlocks()
//
// Ein Abschnitt ist eine Überschrift mit einem Knopf (aria-expanded, aria-controls) und darunter sein Inhalt. Die
// Überschrift bleibt eine Überschrift (Vorleser springen von Überschrift zu Überschrift), der Knopf geht mit Enter und
// Leertaste. Zugeklappt bleibt der Text im DOM: mit `hidden="until-found"`, wo der Browser es kann (seine eigene Suche
// findet den Text dann und klappt auf, `beforematch`), sonst mit `hidden`. Alles Pflichtverhalten läuft über revealIn():
// Sprung auf eine Stelle, eigene Suche, „Alle aufklappen“, Druck. Die Suche des Browsers ist eine Zugabe.
// Neben den eigenen Abschnitten bedient wireBlocks() auch `<details>` der Seite (Suche, alle auf/zu, Druck).
// =====================================================================
import { t, tp } from './i18n.js';
import { escapeHtml } from './format.js';
import { icon } from './icons.js';

let serial = 0;
const MIN_QUERY = 2;   // ab so vielen Zeichen sucht die Seite
const FOLDABLE = '.fold, details';
/** Nicht durchsucht: die Suchleiste selbst, Bilder, Felder und was die Seite ausnimmt (`data-nosearch`). */
const NO_SEARCH = '[data-nosearch], .page-search, svg, script, style, textarea, select';

/** Kann der Browser zugeklappten Text finden und aufklappen (`hidden="until-found"`)? */
export const canFindHidden = (doc) => !!doc?.documentElement && 'onbeforematch' in doc.documentElement;
const untilFound = canFindHidden;

// ── Kachel mit Summe ─────────────────────────────────────────────────

/**
 * Eine Kachel: Symbol und Titel, darunter die Summe groß („62 von 146“) und ein Satz. Mit `href` ein Link, mit `act` ein
 * Knopf, sonst ein Feld.
 * @param {{icon?: string, title: string, value?: string|number, of?: string, note?: string, href?: string, act?: string,
 *          role?: string, target?: string}} o  Texte roh (werden escaped)
 */
export function tileHtml({ icon: name = '', title, value = '', of = '', note = '', href = '', act = '', role = '', target = '' }) {
  const inner = `<span class="tile__title">${name ? icon(name) : ''}<span>${escapeHtml(title)}</span></span>
    ${value !== '' ? `<span class="tile__value">${escapeHtml(String(value))}${of ? ` <small>${escapeHtml(of)}</small>` : ''}</span>` : ''}
    ${note ? `<span class="tile__note">${escapeHtml(note)}</span>` : ''}`;
  const data = `${role ? ` data-role="${escapeHtml(role)}"` : ''}${target ? ` data-target="${escapeHtml(target)}"` : ''}`;
  if (href) return `<a class="tile tile--link" href="${escapeHtml(href)}"${data}>${inner}</a>`;
  if (act) return `<button type="button" class="tile tile--link" data-act="${escapeHtml(act)}"${data}>${inner}</button>`;
  return `<div class="tile"${data}>${inner}</div>`;
}

/** Kacheln nebeneinander, gleich groß. */
export function tilesHtml(tiles, { label = '' } = {}) {
  return `<div class="raster tiles" data-zellen="zahl"${label ? ` role="group" aria-label="${escapeHtml(label)}"` : ''}>${tiles.map(tileHtml).join('')}</div>`;
}

// ── Legende als Infobox ──────────────────────────────────────────────

/**
 * Infobox mit einem Satz und einer Legende darunter.
 * @param {{lead?: string, items?: Array<{mark?: string, text: string}>, tone?: string}} o
 *        lead und mark sind fertiges HTML (aus dem Katalog bzw. ein Symbol), text ist roh
 */
export function legendHtml({ lead = '', items = [], tone = 'info' } = {}) {
  return `<div class="infobox infobox--${escapeHtml(tone)} legend-box" role="note">
    ${lead ? `<p>${lead}</p>` : ''}
    ${items.length ? `<ul class="legend">${items.map(i => `<li>${i.mark ? `<span class="legend__mark">${i.mark}</span>` : ''}<span>${escapeHtml(i.text)}</span></li>`).join('')}</ul>` : ''}
  </div>`;
}

// ── Aufklappbarer Abschnitt ──────────────────────────────────────────

/**
 * Ein Abschnitt zum Aufklappen, zugeklappt, solange `open` nicht gesetzt ist.
 * @param {{id: string, level?: number, icon?: string, title: string, count?: string, body: string, open?: boolean,
 *          cls?: string, role?: string}} o  id: die der Überschrift (Sprungziel); title roh, count roh, body fertiges HTML
 */
export function foldHtml({ id, level = 2, icon: name = '', title, count = '', body, open = false, cls = '', role = '' }) {
  const bodyId = `${id}-body`;
  return `<section class="fold${open ? ' fold--open' : ''}${cls ? ` ${escapeHtml(cls)}` : ''}" aria-labelledby="${escapeHtml(id)}"${role ? ` data-fold="${escapeHtml(role)}"` : ''}>
    <h${level} class="fold__head" id="${escapeHtml(id)}"><button type="button" class="fold__btn" aria-expanded="${open}" aria-controls="${escapeHtml(bodyId)}">
      <span class="fold__arrow" aria-hidden="true">${icon('rechts', { size: 16 })}</span>${name ? `<span class="fold__icon" aria-hidden="true">${icon(name, { size: 22 })}</span>` : ''}<span class="fold__title">${escapeHtml(title)}</span>${count !== '' ? `<span class="fold__count" data-role="fold-count">${escapeHtml(String(count))}</span>` : ''}
    </button></h${level}>
    <div class="fold__body" id="${escapeHtml(bodyId)}"${open ? '' : ' hidden'}>${body}</div>
  </section>`;
}

const partsOf = (fold) => ({
  btn: [...fold.children].find(c => c.classList.contains('fold__head'))?.querySelector('.fold__btn') || null,
  body: [...fold.children].find(c => c.classList.contains('fold__body')) || null,
});

/** Ist der Abschnitt (oder das `<details>`) offen? */
export function isOpen(el) {
  return el.matches('details') ? el.open : el.classList.contains('fold--open');
}

/** Einen Abschnitt auf- oder zuklappen (Knopf, Klasse und Inhalt bleiben beieinander). */
export function setFold(fold, open) {
  if (fold.matches('details')) { fold.open = !!open; return; }
  const { btn, body } = partsOf(fold);
  if (!btn || !body) return;
  fold.classList.toggle('fold--open', !!open);
  btn.setAttribute('aria-expanded', open ? 'true' : 'false');
  const findable = !open && untilFound(fold.ownerDocument);
  if (open) body.removeAttribute('hidden');
  else body.setAttribute('hidden', findable ? 'until-found' : '');
  // Die App nimmt alles mit `hidden` aus der Anzeige (components.css, `[hidden]`). Was die Suche des Browsers finden
  // soll, muss aber im Layout bleiben (der Browser blendet es über content-visibility aus): Anzeige am Element selbst.
  if (findable) body.style.setProperty('display', 'block', 'important');
  else body.style.removeProperty('display');
}

/** Alles aufklappen, worin `el` steht (Abschnitte und `<details>`), damit ein Sprung dorthin etwas zeigt. */
export function revealIn(el) {
  let any = false;
  for (let f = el?.closest?.(FOLDABLE); f; f = f.parentElement?.closest(FOLDABLE)) {
    if (!isOpen(f)) { setFold(f, true); any = true; }
  }
  return any;
}

/** Nur eine Sprungmarke (`<a id>` ohne Text): gehört zur Überschrift danach. */
function anchorOnly(el) {
  if (el.textContent.trim() || el.querySelector('img, picture')) return false;
  return (el.tagName === 'A' && el.id) || !!el.querySelector('a[id]');
}

/**
 * Die Kinder eines Behälters an den Überschriften einer Ebene in aufklappbare Abschnitte teilen (Handbuch: jede `##`).
 * Was vor der ersten Überschrift steht, bleibt offen. Sprungmarken direkt vor einer Überschrift wandern mit ihr.
 * Regel für kurze Seiten: Aufgeklappt bleibt, was weniger als `min` Abschnitte oder weniger als `minText` Zeichen Text
 * in den Abschnitten hat. Dort kostet das Aufklappen einen Griff mehr und spart keinen Weg.
 * Regel für langen Vortext: Stehen vor der ersten Überschrift nach dem ersten Absatz noch `introText` Zeichen oder mehr
 * (dieselbe Schwelle: rund ein Bildschirm am Handy), wird dieser Rest ein Abschnitt „Überblick“. Sonst beginnen die
 * zugeklappten Abschnitte erst weit unten, und die Seite sieht aus wie vorher.
 * @returns {number} Zahl der Abschnitte aus Überschriften (0: nichts geteilt), „Überblick“ zählt nicht mit
 */
export function foldByHeading(container, { level = 2, min = 2, minText = 1500, introText = 1500 } = {}) {
  const tag = `H${level}`;
  const intro = [];
  const segs = [];
  let bucket = intro;
  for (const el of [...container.children]) {
    if (el.tagName !== tag) { bucket.push(el); continue; }
    const marks = [];
    while (bucket.length && anchorOnly(bucket[bucket.length - 1])) marks.unshift(bucket.pop());
    const seg = { marks, head: el, rest: [] };
    segs.push(seg);
    bucket = seg.rest;
  }
  if (segs.length < min) return 0;
  if (segs.reduce((n, s) => n + s.rest.reduce((m, el) => m + el.textContent.length, 0), 0) < minText) return 0;
  const doc = container.ownerDocument;
  const count = segs.length;
  // Langer Text vor der ersten Überschrift: Titel, Inhaltsverzeichnis und der erste Absatz bleiben offen, der Rest wird
  // ein eigener Abschnitt „Überblick“, ebenfalls zu. Kurzer Vortext bleibt offen.
  const lead = intro.findIndex(el => el.tagName === 'P' && el.textContent.trim());
  const more = intro.slice(lead + 1).filter(el => el.tagName !== 'H1' && !el.matches('[data-nosearch]'));
  if (more.reduce((n, el) => n + el.textContent.length, 0) >= introText) {
    const head = doc.createElement(`h${level}`);
    head.id = `fold-${++serial}-head`;
    head.textContent = t('blocks.overview');
    container.insertBefore(head, more[0]);
    segs.unshift({ marks: [], head, rest: more, overview: true });
  }
  for (const s of segs) {
    const fold = doc.createElement('section');
    fold.className = 'fold';
    if (s.overview) fold.setAttribute('data-fold', 'overview');
    container.insertBefore(fold, s.marks[0] || s.head);
    const bodyId = `fold-${++serial}`;
    const btn = doc.createElement('button');
    btn.type = 'button';
    btn.className = 'fold__btn';
    btn.setAttribute('aria-expanded', 'false');
    btn.setAttribute('aria-controls', bodyId);
    btn.innerHTML = `<span class="fold__arrow" aria-hidden="true">${icon('rechts', { size: 16 })}</span>`;
    const title = doc.createElement('span');
    title.className = 'fold__title';
    title.append(...s.head.childNodes);
    // ein Knopf enthält keinen Link: der Text bleibt
    for (const a of [...title.querySelectorAll('a[href]')]) a.replaceWith(...a.childNodes);
    btn.append(title);
    s.head.classList.add('fold__head');
    s.head.append(btn);
    if (s.head.id) fold.setAttribute('aria-labelledby', s.head.id);
    const body = doc.createElement('div');
    body.className = 'fold__body';
    body.id = bodyId;
    body.append(...s.rest);
    fold.append(...s.marks, s.head, body);
    setFold(fold, false);
  }
  return count;
}

// ── Suchfeld oben, „Alle auf-/zuklappen“ ─────────────────────────────

/**
 * Die Suchleiste: Feld mit Lupe, daneben „Alle aufklappen“ und „Alle zuklappen“, darunter die Zeile mit den Treffern.
 * @param {{label: string, role?: string, tools?: boolean}} o  label roh (auch Platzhalter)
 */
export function searchBarHtml({ label, role = 'search', tools = true }) {
  return `<div class="page-search" data-role="page-search">
    <label class="page-search__field"><span class="sr-only">${escapeHtml(label)}</span>${icon('suche')}<input class="input input--text" type="search" data-role="${escapeHtml(role)}" placeholder="${escapeHtml(label)}" autocomplete="off" enterkeyhint="search"></label>
    ${tools ? `<span class="page-search__tools" data-role="fold-tools">
      <button type="button" class="btn btn--ghost btn--sm" data-act="fold-open-all">${escapeHtml(t('blocks.openAll'))}</button>
      <button type="button" class="btn btn--ghost btn--sm" data-act="fold-close-all">${escapeHtml(t('blocks.closeAll'))}</button>
    </span>` : ''}
  </div>
  <p class="page-search__hits" data-role="search-hits" aria-live="polite"></p>`;
}

/** Jede Fundstelle in den Textknoten mit `<mark>` umgeben. Der Suchbegriff landet nie als HTML im Dokument. */
function markText(root, q) {
  const doc = root.ownerDocument;
  const needle = q.toLowerCase();
  const walker = doc.createTreeWalker(root, 4);   // NodeFilter.SHOW_TEXT
  const nodes = [];
  for (let n = walker.nextNode(); n; n = walker.nextNode()) {
    const text = n.nodeValue;
    const p = n.parentElement;
    if (!p || !text.trim() || p.closest(NO_SEARCH) || p.closest('[hidden]:not(.fold__body)')) continue;
    // nur wo Kleinschreibung die Länge nicht ändert (sonst träfe die Stelle nicht)
    if (text.toLowerCase().length === text.length && text.toLowerCase().includes(needle)) nodes.push(n);
  }
  const marks = [];
  for (const node of nodes) {
    const text = node.nodeValue;
    const lower = text.toLowerCase();
    const frag = doc.createDocumentFragment();
    let pos = 0;
    for (let i = lower.indexOf(needle, pos); i !== -1; i = lower.indexOf(needle, pos)) {
      if (i > pos) frag.append(text.slice(pos, i));
      const m = doc.createElement('mark');
      m.className = 'search-mark';
      m.textContent = text.slice(i, i + needle.length);
      frag.append(m);
      marks.push(m);
      pos = i + needle.length;
    }
    if (pos < text.length) frag.append(text.slice(pos));
    node.replaceWith(frag);
  }
  return marks;
}

function unmark(root) {
  const marks = [...root.querySelectorAll('mark.search-mark')];
  if (!marks.length) return;
  const parents = new Set(marks.map(m => m.parentNode));
  for (const m of marks) m.replaceWith(m.textContent);
  for (const p of parents) p?.normalize?.();
}

/**
 * Das Verhalten der Bausteine in einer Ansicht: Klick auf den Kopf, „Alle auf-/zuklappen“, Suche mit Treffern, Enter zum
 * nächsten Treffer, Fund des Browsers (`beforematch`), Druck (alles offen, danach wie vorher).
 *
 * Suche: Jede Fundstelle wird markiert, ihr Abschnitt geöffnet und hervorgehoben; Abschnitte ohne Fund klappen zu.
 * Elemente aus `filter` (etwa die Begriffe eines Glossars) ohne Fund verschwinden. Leeren stellt den Stand von vorher
 * wieder her.
 * @param {Element} root
 * @param {{filter?: string, onQuery?: (q: string) => void}} [o]
 * @returns {{search: (q: string) => number, reveal: (el: Element) => boolean, setAll: (open: boolean) => void,
 *            next: (step?: number) => Element|null, destroy: () => void}}
 */
export function wireBlocks(root, { filter = '', onQuery = null } = {}) {
  const win = root.ownerDocument.defaultView;
  const input = root.querySelector('[data-role="page-search"] input[type="search"]');
  const hitsEl = root.querySelector('[data-role="search-hits"]');
  const foldables = () => [...root.querySelectorAll(FOLDABLE)].filter(el => !el.closest('[data-nosearch]'));
  const snapshot = () => new Map(foldables().map(el => [el, isOpen(el)]));
  const restore = (map) => { for (const [el, on] of map) if (el.isConnected) setFold(el, on); };
  let before = null;    // Stand vor der Suche
  let printed = null;   // Stand vor dem Druck
  let marks = [];
  let at = -1;

  const setAll = (open) => {
    // „Alle aufklappen“ öffnet die Abschnitte; Kleinteiliges darin (`data-fold-own`, etwa die Zellen der
    // Funktionsliste) klappt nur auf, wer es antippt. „Alle zuklappen“ schließt auch das.
    for (const el of foldables()) if (!open || !el.hasAttribute('data-fold-own')) setFold(el, open);
    if (before) before = snapshot();   // während einer Suche: gilt auch nach dem Leeren
  };

  const next = (step = 1) => {
    if (!marks.length) return null;
    marks[at]?.classList.remove('search-mark--current');
    at = (at + step + marks.length) % marks.length;
    const m = marks[at];
    m.classList.add('search-mark--current');
    revealIn(m);
    m.scrollIntoView?.({ block: 'center' });
    return m;
  };

  const search = (raw) => {
    // ein einzelnes Zeichen träfe auf einer langen Seite Tausende Stellen: gesucht wird ab zwei
    const typed = String(raw ?? '').trim();
    const q = typed.length < MIN_QUERY ? '' : typed;
    unmark(root);
    marks = [];
    at = -1;
    const items = filter ? [...root.querySelectorAll(filter)] : [];
    for (const el of foldables()) el.classList.remove('fold--hit');
    if (!q) {
      for (const el of items) el.hidden = false;
      if (before) { restore(before); before = null; }
      if (hitsEl) hitsEl.textContent = '';
      root.removeAttribute('data-searching');
      onQuery?.('');
      return 0;
    }
    before ??= snapshot();
    root.setAttribute('data-searching', '');
    const needle = q.toLowerCase();
    for (const el of items) el.hidden = !el.textContent.toLowerCase().includes(needle);
    marks = markText(root, q);
    const hit = new Set();
    for (const m of marks) for (let f = m.closest(FOLDABLE); f; f = f.parentElement?.closest(FOLDABLE)) hit.add(f);
    for (const el of foldables()) {
      setFold(el, hit.has(el));
      el.classList.toggle('fold--hit', hit.has(el));
    }
    const sections = [...hit].filter(f => !f.parentElement?.closest(FOLDABLE)).length;
    if (hitsEl) {
      hitsEl.textContent = marks.length
        ? `${tp('blocks.search.hits', marks.length)}${sections ? ` ${tp('blocks.search.inSections', sections)}` : ''}. ${t('blocks.search.enter')}`
        : t('blocks.search.none');
    }
    onQuery?.(q);
    return marks.length;
  };

  const onClick = (ev) => {
    const btn = ev.target?.closest?.('.fold__btn');
    if (btn && root.contains(btn)) {
      const fold = btn.closest('.fold');
      setFold(fold, !isOpen(fold));
      return;
    }
    const all = ev.target?.closest?.('[data-act="fold-open-all"], [data-act="fold-close-all"]');
    if (all && root.contains(all)) { setAll(all.dataset.act === 'fold-open-all'); return; }
    // Kachel, die zu einem Abschnitt der Seite führt: aufklappen, hinscrollen, Fokus auf seinen Knopf
    const go = ev.target?.closest?.('[data-act="fold-go"]');
    const head = go && root.contains(go) ? root.ownerDocument.getElementById(go.dataset.target || '') : null;
    if (head && root.contains(head)) {
      const fold = head.closest('.fold');
      if (fold) setFold(fold, true);
      revealIn(head);
      (fold || head).scrollIntoView?.({ block: 'start' });
      head.querySelector('.fold__btn')?.focus?.({ preventScroll: true });
    }
  };
  const onInput = () => { search(input.value); };
  const onKey = (ev) => {
    if (ev.key !== 'Enter') return;
    ev.preventDefault();
    next(ev.shiftKey ? -1 : 1);
  };
  // Die Suche des Browsers hat zugeklappten Text gefunden: Knopf und Klasse folgen
  const onMatch = (ev) => { revealIn(ev.target); };
  const beforePrint = () => { if (printed) return; printed = snapshot(); for (const el of printed.keys()) setFold(el, true); };
  const afterPrint = () => { if (!printed) return; restore(printed); printed = null; };

  // zugeklappt aus foldHtml() kommt mit `hidden`: hier auf die Art des Browsers stellen
  for (const f of root.querySelectorAll('.fold')) if (!isOpen(f)) setFold(f, false);
  root.addEventListener('click', onClick);
  root.addEventListener('beforematch', onMatch);
  input?.addEventListener('input', onInput);
  input?.addEventListener('keydown', onKey);
  win?.addEventListener('beforeprint', beforePrint);
  win?.addEventListener('afterprint', afterPrint);

  return {
    search, next, setAll,
    reveal: (el) => revealIn(el),
    destroy() {
      root.removeEventListener('click', onClick);
      root.removeEventListener('beforematch', onMatch);
      input?.removeEventListener('input', onInput);
      input?.removeEventListener('keydown', onKey);
      win?.removeEventListener('beforeprint', beforePrint);
      win?.removeEventListener('afterprint', afterPrint);
    },
  };
}
