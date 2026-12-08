// =====================================================================
// v3.14.0 — Suche über das ganze Handbuch (Startseite der Hilfe, views/help.js).
//
// Das Handbuch liegt als Markdown auf dem eigenen Server (GET /api/docs?path=…), in der Demo als fertige Dateien. Für
// die Suche lädt die App es einmal je Sprache: vom Index aus jeder Seite nach, auf die eine schon geladene verweist
// (ohne die Dateien des Wurzelverzeichnisses wie das CHANGELOG). Jede Seite läuft durch denselben Renderer wie in der
// Ansicht (lib/markdown.js), damit die Sprungmarken der Fundstellen dieselben sind. Gemerkt wird nur der Text.
// Keine neue Schnittstelle: dieselbe Abfrage wie die Handbuchseite, in der Demo also die fertigen Dateien
// (tests/demo.test.mjs sucht dort einmal).
// =====================================================================
import { api } from '../api.js';
import { renderMarkdown, stripTags, ID_PREFIX } from './markdown.js';
import { docLinks, docRoute } from './docs.js';

const CONCURRENCY = 6;
const MAX_PAGES = 400;
const SNIPPET = 70;   // Zeichen vor und nach der Fundstelle
const ENTITY = { '&amp;': '&', '&lt;': '<', '&gt;': '>', '&quot;': '"', '&#39;': "'" };

/** HTML des Renderers → reiner Text in einer Zeile. */
const plain = (html) => stripTags(html).replace(/&(?:amp|lt|gt|quot|#39);/g, m => ENTITY[m]).replace(/\s+/g, ' ').trim();

/**
 * Eine gerenderte Seite in Abschnitte teilen: je Überschrift (jede Ebene) ihr Text bis zur nächsten.
 * @returns {Array<{level: number, anchor: string, title: string, text: string}>}  der erste Eintrag (level 0) ist der
 *          Text vor der ersten Überschrift; anchor ohne Präfix
 */
export function sectionsOf(html) {
  const out = [];
  const re = /<h([1-6]) id="([^"]*)">([\s\S]*?)<\/h\1>/g;
  let cur = { level: 0, anchor: '', title: '' };
  let last = 0;
  for (let m = re.exec(html); m; m = re.exec(html)) {
    out.push({ ...cur, text: plain(html.slice(last, m.index)) });
    cur = { level: Number(m[1]), anchor: plain(m[2]).slice(ID_PREFIX.length), title: plain(m[3]) };
    last = re.lastIndex;
  }
  out.push({ ...cur, text: plain(html.slice(last)) });
  return out;
}

const cache = new Map();

/** Sprache des Handbuchs: Deutsch, sonst die englische Fassung. */
export const handbookLang = (locale) => (locale === 'de' ? 'de' : 'en');

/**
 * Das Handbuch einer Sprache für die Suche laden (einmal je Sitzung).
 * @param {'de'|'en'} lang
 * @returns {Promise<Array<{path: string, title: string, sections: ReturnType<typeof sectionsOf>}>>}  in der Reihenfolge,
 *          in der der Index die Seiten nennt
 */
export function loadHandbook(lang) {
  if (!cache.has(lang)) {
    const p = crawl(lang).catch((e) => { cache.delete(lang); throw e; });
    cache.set(lang, p);
  }
  return cache.get(lang);
}

async function crawl(lang) {
  const start = lang === 'de' ? 'README.md' : 'en/README.md';
  const inLang = (key) => /\.md$/i.test(key) && !key.startsWith('root/') && key.startsWith('en/') === (lang !== 'de');
  const order = new Map([[start, 0]]);
  const pages = [];
  let batch = [start];
  const one = async (key) => {
    let page;
    try { page = await api.docPage(key); } catch { return; }   // verschobene oder fehlende Seite: auslassen
    const doc = renderMarkdown(page.markdown, docLinks(page.path, { rootFiles: page.root_files || [], assetUrl: api.docAssetUrl }));
    pages.push({ path: page.path, title: plain(doc.title) || page.path, sections: sectionsOf(doc.html) });
    for (const m of doc.html.matchAll(/href="#\/help\/doc\/([^"?#]+)/g)) {
      let next = '';
      try { next = decodeURIComponent(m[1]); } catch { continue; }
      if (inLang(next) && !order.has(next) && order.size < MAX_PAGES) order.set(next, order.size);
    }
  };
  while (batch.length) {
    const known = order.size;
    const queue = [...batch];
    await Promise.all(Array.from({ length: Math.min(CONCURRENCY, queue.length) }, async () => {
      for (let key = queue.shift(); key; key = queue.shift()) await one(key);
    }));
    batch = [...order.keys()].slice(known);
  }
  if (!pages.length) throw new Error('handbook unavailable');
  return pages.sort((a, b) => (order.get(a.path) ?? MAX_PAGES) - (order.get(b.path) ?? MAX_PAGES));
}

/**
 * Fundstellen eines Begriffs: je Abschnitt eine, Überschriften zuerst, sonst in der Reihenfolge des Handbuchs.
 * @returns {{total: number, hits: Array<{path: string, page: string, section: string, anchor: string,
 *            before: string, match: string, after: string}>}}  before/match/after: Ausschnitt um die erste Fundstelle
 *            (roher Text, die Ansicht escaped ihn)
 */
export function searchHandbook(pages, q, { limit = 20 } = {}) {
  const needle = String(q ?? '').trim().toLowerCase();
  if (!needle) return { total: 0, hits: [] };
  const hits = [];
  for (const p of pages) {
    for (const s of p.sections) {
      const lower = s.text.toLowerCase();
      const i = lower.length === s.text.length ? lower.indexOf(needle) : -1;
      const inTitle = s.title.toLowerCase().includes(needle);
      if (i < 0 && !inTitle) continue;
      const from = Math.max(0, i - SNIPPET);
      hits.push({
        path: p.path, page: p.title, section: s.level > 1 ? s.title : '', anchor: s.level > 1 ? s.anchor : '',
        before: i < 0 ? '' : `${from > 0 ? '… ' : ''}${s.text.slice(from, i)}`,
        match: i < 0 ? '' : s.text.slice(i, i + needle.length),
        after: i < 0 ? s.text.slice(0, SNIPPET * 2) : `${s.text.slice(i + needle.length, i + needle.length + SNIPPET)}${i + needle.length + SNIPPET < s.text.length ? ' …' : ''}`,
        rank: inTitle ? (s.level <= 1 ? 0 : 1) : 2,
      });
    }
  }
  hits.sort((a, b) => a.rank - b.rank);
  return { total: hits.length, hits: hits.slice(0, limit).map(({ rank, ...h }) => h) };
}

/** Adresse einer Fundstelle: die Seite an ihrer Sprungmarke, mit dem Begriff für die Suche auf der Seite. */
export function hitRoute(hit, q) {
  const base = docRoute(hit.path, hit.anchor);
  return `${base}${base.includes('?') ? '&' : '?'}q=${encodeURIComponent(q)}`;
}
