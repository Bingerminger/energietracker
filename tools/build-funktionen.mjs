#!/usr/bin/env node
/* =========================================================================
   build-funktionen.mjs — die Funktionsliste aus einer Quelle (v3.14.0).

   Quelle: docs/referenz/funktionen.json, von Hand gepflegt. Je Funktion Name und ein Satz (deutsch und englisch),
   seit welcher Version, wo sie steht, und drei Spalten: KI-Assistent (MCP), Home Assistant, weitere Anbindungen.
   Dieses Werkzeug prüft die Quelle auf ihren Aufbau und schreibt daraus

     • docs/referenz/funktionsliste.md und docs/en/referenz/funktionsliste.md   die Seite im Handbuch
     • public/data/funktionen.de.json und funktionen.en.json                    die Daten der Ansicht #/help/functions
                                                                                (ohne Belege)
     • site/src/funktionen.mjs                                                  der Abschnitt „Alle Funktionen“ der
                                                                                Projektseite

     node tools/build-funktionen.mjs           # schreibt die Dateien
     node tools/build-funktionen.mjs --check   # vergleicht nur, Exit 1 bei Abweichung oder Fehler in der Quelle

   Die Wörter der Tabelle („liest“, „noch nicht“ …) kommen aus den Katalogen der App (functions.*), damit Seite und
   Ansicht dasselbe sagen. Ob die Haken zum Code passen (Werkzeuge der KI, Belege, CHANGELOG), prüft
   tests/unit/Docs/FunktionslisteTest.php.
   ========================================================================= */
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const CHECK = process.argv.includes('--check');
const LANGS = ['de', 'en'];
const SOURCE = 'docs/referenz/funktionen.json';
const PAGE = { de: 'docs/referenz/funktionsliste.md', en: 'docs/en/referenz/funktionsliste.md' };
const DATA = { de: 'public/data/funktionen.de.json', en: 'public/data/funktionen.en.json' };
const SITE = 'site/src/funktionen.mjs';

const read = (rel) => readFileSync(join(ROOT, rel), 'utf8');
const src = JSON.parse(read(SOURCE));
const catalog = Object.fromEntries(LANGS.map(l => [l, JSON.parse(read(`public/locales/${l}.json`))]));
/** Text aus dem Katalog der App. */
const c = (lang, key, params = {}) => {
  let v = key.split('.').reduce((n, k) => (n && typeof n === 'object' ? n[k] : undefined), catalog[lang]);
  if (typeof v !== 'string') throw new Error(`Katalog ${lang}: ${key} fehlt`);
  for (const [k, x] of Object.entries(params)) v = v.replaceAll(`{${k}}`, String(x));
  return v;
};

// ── Quelle prüfen (Aufbau; den Code prüft der PHPUnit-Test) ─────────────
const fail = [];
const bad = (m) => fail.push(m);
const TEXT_BAD = /[–—·€]|\*\*/;
const isText = (v) => v && typeof v === 'object' && !Array.isArray(v) && ('de' in v || 'en' in v);
function text(v, wo, { satz = false } = {}) {
  if (!isText(v)) return bad(`${wo}: Text fehlt`);
  for (const l of LANGS) {
    const s = v[l];
    if (typeof s !== 'string' || !s.trim()) { bad(`${wo}: ${l} fehlt`); continue; }
    if (TEXT_BAD.test(s)) bad(`${wo} (${l}): Gedankenstrich, Mittelpunkt, Betrag oder Fettung in „${s.slice(0, 60)}“`);
    if (satz && !/[.?]$/.test(s)) bad(`${wo} (${l}): Satz ohne Ende`);
  }
  for (const k of Object.keys(v)) if (!LANGS.includes(k)) bad(`${wo}: unbekannte Sprache ${k}`);
}
const icons = read('public/js/lib/icons.js');
const hasIcon = (name) => new RegExp(`^\\s+'?${name}'?: '`, 'm').test(icons);
if (!/^\d+\.\d+\.\d+$/.test(src.version || '')) bad('version fehlt');
text(src.titel, 'titel');
for (const [k, sp] of Object.entries(src.lesehilfe?.spalten || {})) { text(sp.name, `lesehilfe.spalten.${k}.name`); text(sp.text, `lesehilfe.spalten.${k}.text`); }
for (const art of ['stufen', 'luecke']) for (const [k, v] of Object.entries(src.lesehilfe?.[art] || {})) text(v, `lesehilfe.${art}.${k}`);
const WEGE = src.wege || {};
for (const art of ['ha', 'anbindungen']) {
  for (const [id, w] of Object.entries(WEGE[art] || {})) {
    text(w.name, `wege.${art}.${id}.name`); text(w.text, `wege.${art}.${id}.text`, { satz: true });
    if (!Array.isArray(w.belege) || !w.belege.length) bad(`wege.${art}.${id}: ohne Beleg`);
  }
}
const ids = new Set();
const used = { ha: new Set(), anbindungen: new Set() };
for (const g of src.gruppen || []) {
  const gw = `Gruppe ${g.id}`;
  text(g.name, `${gw}.name`); text(g.ort, `${gw}.ort`); text(g.text, `${gw}.text`, { satz: true });
  if (!hasIcon(g.symbol)) bad(`${gw}: Grafik „${g.symbol}“ gibt es in lib/icons.js nicht`);
  if (!Array.isArray(g.funktionen) || !g.funktionen.length) bad(`${gw}: ohne Funktionen`);
  for (const f of g.funktionen || []) {
    const wo = `${g.id}/${f.id}`;
    if (!/^[a-z0-9-]+$/.test(f.id || '')) bad(`${wo}: Kennung`);
    if (ids.has(f.id)) bad(`${wo}: Kennung doppelt`);
    ids.add(f.id);
    text(f.name, `${wo}.name`); text(f.text, `${wo}.text`, { satz: true }); text(f.ort, `${wo}.ort`);
    if (!/^\d+\.\d+\.\d+$/.test(f.seit || '')) bad(`${wo}: seit`);
    if (typeof f.stichwort !== 'string' || !f.stichwort) bad(`${wo}: Stichwort fürs CHANGELOG fehlt`);
    if (!Array.isArray(f.belege) || !f.belege.length || f.belege.some(b => !b.datei || !b.symbol)) bad(`${wo}: Beleg fehlt (Datei und Symbol)`);
    const m = f.mcp || {};
    if (!['lesen', 'vorschlag', 'nein'].includes(m.stufe)) bad(`${wo}: mcp.stufe`);
    if (m.hinweis) text(m.hinweis, `${wo}.mcp.hinweis`);
    const refs = (m.werkzeuge || []).length + (m.prompts || []).length + (m.ressourcen || []).length;
    if (m.stufe === 'nein') {
      if (refs) bad(`${wo}: „nein“ nennt Werkzeug, Auftrag oder Lesestoff`);
      if (!['offen', 'bewusst', 'entfaellt'].includes(m.luecke)) bad(`${wo}: mcp.luecke`);
    } else {
      if (!refs) bad(`${wo}: Haken bei KI ohne Werkzeug, Auftrag oder Lesestoff`);
      if (m.luecke) bad(`${wo}: Lücke trotz Haken`);
      if (m.teilweise && !m.hinweis) bad(`${wo}: KI zum Teil ohne Erklärung`);
    }
    const h = f.ha || {};
    if (!['ja', 'teilweise', 'nein'].includes(h.stufe)) bad(`${wo}: ha.stufe`);
    if (h.hinweis) text(h.hinweis, `${wo}.ha.hinweis`);
    for (const w of h.wege || []) { if (!WEGE.ha?.[w]) bad(`${wo}: Weg ha.${w} gibt es nicht`); used.ha.add(w); }
    if (h.stufe !== 'nein' && !(h.wege || []).length) bad(`${wo}: Haken bei Home Assistant ohne Weg`);
    if (h.stufe === 'nein' && (h.wege || []).length) bad(`${wo}: Home Assistant „nein“ nennt Wege`);
    if (h.stufe === 'teilweise' && !h.hinweis) bad(`${wo}: Home Assistant zum Teil ohne Erklärung`);
    for (const a of f.anbindungen || []) {
      if (!WEGE.anbindungen?.[a.weg]) bad(`${wo}: Anbindung ${a.weg} gibt es nicht`);
      used.anbindungen.add(a.weg);
      if (a.hinweis) text(a.hinweis, `${wo}.anbindungen.${a.weg}.hinweis`);
    }
  }
}
for (const art of ['ha', 'anbindungen']) for (const w of Object.keys(WEGE[art] || {})) if (!used[art].has(w)) bad(`Weg ${art}.${w} wird nicht benutzt`);
if (fail.length) {
  console.error(`Fehler in ${SOURCE}:\n${fail.map(f => `  ✗ ${f}`).join('\n')}`);
  process.exit(1);
}

// ── Summen ──────────────────────────────────────────────────────────────
const all = src.gruppen.flatMap(g => g.funktionen);
const count = (list, p) => list.filter(p).length;
const sums = (list) => ({
  n: list.length,
  ki: count(list, f => f.mcp.stufe !== 'nein'), lesen: count(list, f => f.mcp.stufe === 'lesen'), vorschlag: count(list, f => f.mcp.stufe === 'vorschlag'),
  kiTeil: count(list, f => f.mcp.stufe !== 'nein' && f.mcp.teilweise), offen: count(list, f => f.mcp.luecke === 'offen'),
  ha: count(list, f => f.ha.stufe !== 'nein'), haGanz: count(list, f => f.ha.stufe === 'ja'), haTeil: count(list, f => f.ha.stufe === 'teilweise'),
  an: count(list, f => f.anbindungen.length > 0),
});
const SUM = sums(all);
/** „3.2“ für 3.2.0, „1.0“ für alles aus dem ersten Release im CHANGELOG. */
const since = (v) => { const [a, b, p] = v.split('.'); return a === '1' && b === '0' ? '1.0' : p === '0' ? `${a}.${b}` : v; };

// ── Zellen in Worten (Handbuch und Projektseite) ────────────────────────
const kiWord = (lang, m) => (m.stufe === 'nein'
  ? ({ offen: c(lang, 'functions.word.notYet'), bewusst: c(lang, 'functions.word.staysInApp'), entfaellt: '' })[m.luecke]
  : c(lang, `functions.word.${m.stufe === 'vorschlag' ? 'proposes' : 'reads'}${m.teilweise ? 'Part' : ''}`));
const kiMark = (m) => (m.stufe === 'nein' ? 'nein' : m.teilweise ? 'teilweise' : 'ja');
const SIGN = { ja: '✓', teilweise: '◐', nein: '–' };
const cell = (s) => s.replace(/\\/g, '\\\\').replace(/\|/g, '\\|');
function mdKi(lang, m) {
  const word = kiWord(lang, m);
  const refs = [...(m.werkzeuge || []), ...(m.prompts || []), ...(m.ressourcen || [])].map(x => `\`${x}\``).join(', ');
  const head = `${SIGN[kiMark(m)]}${word ? ` ${word}` : ''}${refs ? `: ${refs}` : ''}`;
  const hint = m.hinweis?.[lang] || '';
  // „– noch nicht. Hinweis“, „✓ liest: `werkzeug`. Hinweis“, ohne Wort nur „– Hinweis“
  return cell(!hint ? head : head === SIGN.nein ? `${head} ${hint}` : `${head}. ${hint}`);
}
function mdHa(lang, h) {
  if (h.stufe === 'nein') return cell(h.hinweis ? `${SIGN.nein} ${h.hinweis[lang]}` : SIGN.nein);
  return cell(`${SIGN[h.stufe]} ${h.wege.map(w => WEGE.ha[w].name[lang]).join(', ')}${h.hinweis ? `. ${h.hinweis[lang]}` : ''}`);
}
function mdAn(lang, list) {
  if (!list.length) return SIGN.nein;
  return cell(`${SIGN.ja} ${list.map(a => `${WEGE.anbindungen[a.weg].name[lang]}${a.hinweis ? ` (${a.hinweis[lang].replace(/\.$/, '')})` : ''}`).join(', ')}`);
}

// ── Seite im Handbuch ───────────────────────────────────────────────────
const MD = {
  de: {
    other: '**Deutsch** · [English](../en/referenz/funktionsliste.md)', index: '[← Kompendium-Index](../README.md)',
    made: 'Diese Seite entsteht aus `docs/referenz/funktionen.json` (`node tools/build-funktionen.mjs`). Nicht von Hand ändern.',
    intro: (s, v) => `**${s.n} Funktionen in ${src.gruppen.length} Gruppen, Stand ${v}.** Die Gruppen sind die Punkte des Menüs. Je Funktion steht da, was sie dir bringt, seit welcher Version es sie gibt und was davon ein **KI-Assistent** über die KI-Schnittstelle (MCP), **Home Assistant** und **weitere Anbindungen** nutzen können. In der App steht dieselbe Liste mit Filter und Suche unter Hilfe.`,
    legend: ['**✓** geht ganz', '**◐** geht zum Teil, der Satz dahinter sagt, was', '**–** geht nicht oder noch nicht'],
    ai: 'Bei der KI heißt „liest“: Sie holt Zahlen. „schlägt vor“: Sie legt einen Vorschlag an, **geschrieben wird erst, wenn du ihn in der App bestätigst.** „noch nicht“ kann kommen, „bleibt in der App“ ist Absicht (Einstellungen, Personen, Schlüssel, Sicherung, Löschen).',
    sums: 'Summen', group: 'Gruppe', total: 'Summe', n: 'Funktionen', ofWhichPart: 'davon zum Teil', proposals: 'davon Vorschlag',
    sumAi: (s) => `**KI-Assistent: ${s.ki} von ${s.n}.** ${s.lesen} lesen, ${s.vorschlag} schlagen vor, ${s.kiTeil} davon gehen zum Teil. „Noch nicht“: ${s.offen}.`,
    sumHa: (s) => `**Home Assistant: ${s.ha} von ${s.n}** (${s.haGanz} ganz, ${s.haTeil} zum Teil).`,
    sumAn: (s) => `**Weitere Anbindungen: ${s.an} von ${s.n}.**`,
    where: 'Wo', see: (a, b) => `Siehe auch: [Was kann ich auf welcher Stufe?](stufen.md), [KI-Assistent anbinden](../anleitungen/ki-assistent.md), [Home Assistant anbinden](../anleitungen/home-assistant.md).`,
  },
  en: {
    other: '**English** · [Deutsch](../../referenz/funktionsliste.md)', index: '[← Compendium index](../README.md)',
    made: 'This page is generated from `docs/referenz/funktionen.json` (`node tools/build-funktionen.mjs`). Do not edit by hand.',
    intro: (s, v) => `**${s.n} functions in ${src.gruppen.length} groups, as of ${v}.** The groups match the items of the menu. For each function you see what it does for you, which version added it, and what an **AI assistant** (through the AI interface, MCP), **Home Assistant** and **other connections** can do with it. The app shows the same list with filter and search under Help.`,
    legend: ['**✓** works fully', '**◐** works in part; the sentence next to it explains how', '**–** does not work, or not yet'],
    ai: 'For the AI, “reads” means it fetches figures, and “proposes” means it creates a proposal: **nothing is written until you confirm it in the app.** “Not yet” may still come; “stays in the app” is on purpose (settings, people, keys, backup, deleting).',
    sums: 'Totals', group: 'Group', total: 'Total', n: 'Functions', ofWhichPart: 'of which in part', proposals: 'of which proposals',
    sumAi: (s) => `**AI assistant: ${s.ki} of ${s.n}.** ${s.lesen} read, ${s.vorschlag} propose, ${s.kiTeil} of them work in part. “Not yet”: ${s.offen}.`,
    sumHa: (s) => `**Home Assistant: ${s.ha} of ${s.n}** (${s.haGanz} fully, ${s.haTeil} in part).`,
    sumAn: (s) => `**Other connections: ${s.an} of ${s.n}.**`,
    where: 'Where', see: () => 'See also: [What can I do at each level?](stufen.md), [Connecting an AI assistant](../anleitungen/ki-assistent.md), [Connecting Home Assistant](../anleitungen/home-assistant.md).',
  },
};
function page(lang) {
  const L = MD[lang];
  const col = (k) => c(lang, `functions.col.${k}`);
  const out = [`# ${src.titel[lang]}`, '', L.other, '', L.index, '', `<!-- ${L.made} -->`, '', L.intro(SUM, src.version), '',
    ...L.legend.map(x => `- ${x}`), '', L.ai, '', `- ${L.sumAi(SUM)}`, `- ${L.sumHa(SUM)}`, `- ${L.sumAn(SUM)}`, '',
    `| ${L.group} | ${L.n} | ${col('ai')} | ${L.proposals} | ${col('ha')} | ${col('other')} |`, '|---|---|---|---|---|---|',
    ...src.gruppen.map(g => { const s = sums(g.funktionen); return `| [${g.name[lang]}](#${anchor(g.name[lang])}) | ${s.n} | ${s.ki} | ${s.vorschlag} | ${s.ha} | ${s.an} |`; }),
    `| **${L.total}** | **${SUM.n}** | **${SUM.ki}** | **${SUM.vorschlag}** | **${SUM.ha}** | **${SUM.an}** |`, '', L.see(), ''];
  for (const g of src.gruppen) {
    out.push(`## ${g.name[lang]}`, '', `${g.text[lang]} ${L.where}: ${g.ort[lang]}.`, '',
      `| ${col('function')} | ${col('ai')} | ${col('ha')} | ${col('other')} |`, '|---|---|---|---|',
      ...g.funktionen.map(f => `| <a id="f-${f.id}"></a>**${cell(f.name[lang])}** ${cell(f.text[lang])} *(${c(lang, 'functions.since', { version: since(f.seit) })}, ${cell(f.ort[lang])})* | ${mdKi(lang, f.mcp)} | ${mdHa(lang, f.ha)} | ${mdAn(lang, f.anbindungen)} |`), '');
  }
  for (const [art, key] of [['ha', 'functions.ways.ha'], ['anbindungen', 'functions.ways.other']]) {
    out.push(`## ${c(lang, key)}`, '', ...Object.values(WEGE[art]).map(w => `- **${w.name[lang]}:** ${w.text[lang]}`), '');
  }
  return out.join('\n');
}
/** Sprungmarke einer Überschrift wie lib/markdown.js slug(). */
function anchor(s) {
  return s.toLowerCase().replace(/[^\p{L}\p{N}\p{M} _-]/gu, '').replace(/ /g, '-');
}

// ── Daten der Ansicht (ohne Belege) ─────────────────────────────────────
function data(lang) {
  const t = (v) => v[lang];
  return {
    version: src.version, sprache: lang, summen: SUM,
    wege: Object.fromEntries(['ha', 'anbindungen'].map(art => [art, Object.fromEntries(Object.entries(WEGE[art]).map(([id, w]) => [id, { name: t(w.name), text: t(w.text) }]))])),
    gruppen: src.gruppen.map(g => ({
      id: g.id, symbol: g.symbol, name: t(g.name), ort: t(g.ort), text: t(g.text),
      funktionen: g.funktionen.map(f => ({
        id: f.id, name: t(f.name), text: t(f.text), seit: since(f.seit), ort: t(f.ort),
        mcp: { stufe: f.mcp.stufe, ...(f.mcp.teilweise ? { teilweise: true } : {}), ...(f.mcp.luecke ? { luecke: f.mcp.luecke } : {}),
          ...(f.mcp.werkzeuge?.length ? { werkzeuge: f.mcp.werkzeuge } : {}), ...(f.mcp.prompts?.length ? { prompts: f.mcp.prompts } : {}),
          ...(f.mcp.ressourcen?.length ? { ressourcen: f.mcp.ressourcen } : {}), ...(f.mcp.hinweis ? { hinweis: t(f.mcp.hinweis) } : {}) },
        ha: { stufe: f.ha.stufe, ...(f.ha.wege.length ? { wege: f.ha.wege } : {}), ...(f.ha.hinweis ? { hinweis: t(f.ha.hinweis) } : {}) },
        an: f.anbindungen.map(a => ({ weg: a.weg, ...(a.hinweis ? { hinweis: t(a.hinweis) } : {}) })),
      })),
    })),
  };
}

// ── Abschnitt der Projektseite ──────────────────────────────────────────
function site() {
  const per = (lang) => ({
    n: SUM.n, ki: SUM.ki, ha: SUM.ha, an: SUM.an,
    spalten: { ki: c(lang, 'functions.col.ai'), ha: c(lang, 'functions.col.ha'), an: c(lang, 'functions.col.other') },
    zeichen: { ja: c(lang, 'functions.mark.full'), teilweise: c(lang, 'functions.mark.part'), nein: c(lang, 'functions.mark.none') },
    gruppen: src.gruppen.map(g => ({
      id: g.id, symbol: g.symbol, name: g.name[lang], text: g.text[lang],
      // je Funktion: Name, Satz, dann je Spalte Zeichen und Wort
      funktionen: g.funktionen.map(f => [f.name[lang], f.text[lang], kiMark(f.mcp), kiWord(lang, f.mcp), f.ha.stufe, f.ha.wege.map(w => WEGE.ha[w].name[lang]).join(', '),
        f.anbindungen.length ? 'ja' : 'nein', f.anbindungen.map(a => WEGE.anbindungen[a.weg].name[lang]).join(', ')]),
    })),
  });
  return `// Erzeugt von tools/build-funktionen.mjs aus docs/referenz/funktionen.json. Nicht von Hand ändern.\n// Abschnitt „Alle Funktionen“ der Projektseite (site/src/seiten.mjs).\nexport const FUNKTIONEN = ${JSON.stringify({ de: per('de'), en: per('en') }, null, 1)};\n`;
}

// ── Schreiben oder vergleichen ──────────────────────────────────────────
const outputs = [
  ...LANGS.map(l => [PAGE[l], page(l)]),
  ...LANGS.map(l => [DATA[l], JSON.stringify(data(l)) + '\n']),
  [SITE, site()],
];
let changed = 0;
for (const [rel, textOut] of outputs) {
  const abs = join(ROOT, rel);
  const old = existsSync(abs) ? readFileSync(abs, 'utf8') : null;
  if (old === textOut) continue;
  changed++;
  if (CHECK) { console.error(`  ✗ nicht aktuell: ${rel}`); continue; }
  mkdirSync(dirname(abs), { recursive: true });
  writeFileSync(abs, textOut);
  console.log(`  geschrieben: ${rel}`);
}
console.log(`Funktionsliste ${src.version}: ${SUM.n} Funktionen in ${src.gruppen.length} Gruppen; KI ${SUM.ki} (${SUM.lesen} lesen, ${SUM.vorschlag} Vorschlag, ${SUM.kiTeil} zum Teil, ${SUM.offen} noch nicht), Home Assistant ${SUM.ha}, Anbindungen ${SUM.an}.${changed ? '' : ' Alles aktuell.'}`);
if (CHECK && changed) {
  console.error('Abweichung: node tools/build-funktionen.mjs');
  process.exit(1);
}
