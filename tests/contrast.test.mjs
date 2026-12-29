// =====================================================================
// v2.11.0 — Kontraste nach WCAG AA (Review UI-09)
//
// Liest die Farb-Token aus public/css/tokens.css (Dunkel = :root, Hell =
// [data-theme="light"]) und die Farben der Verbrauchsarten aus
// src/Config/Utilities.php und prüft die Paare, die in der Oberfläche als
// Schrift auf Fläche vorkommen, gegen 4,5:1. Die Tönung der
// Verbrauchsart-Farben rechnet dieselbe Funktion wie die App
// (lib/utility-theme.js).
//
// Bis v2.10 lagen Primärknöpfe im Hellmodus bei 3,8:1, weiße Schrift auf
// Gas-Orange bei 2,2:1 und die Gruppenlabels der Seitenleiste unter 3:1 —
// obwohl v2.2.0 die Kontraste schon einmal korrigiert hatte. Ohne Test
// kommen solche Werte mit der nächsten Farbe zurück.
//
// Aufruf: node tests/contrast.test.mjs
// =====================================================================
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const { contrast, mix } = await import(`${root}/public/js/lib/contrast.js`);
const { themedColor, textOn } = await import(`${root}/public/js/lib/utility-theme.js`);

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
};

// ── Token lesen ──
const css = readFileSync(`${root}/public/css/tokens.css`, 'utf8');
function block(selector) {
  const i = css.indexOf(selector + ' {');
  if (i < 0) throw new Error('Block fehlt: ' + selector);
  return css.slice(i, css.indexOf('\n}', i));
}
function tokens(text) {
  const out = {};
  for (const m of text.matchAll(/--([a-z0-9-]+):\s*([^;]+);/gi)) out[m[1]] = m[2].trim();
  return out;
}
const dark = tokens(block(':root'));
const light = { ...dark, ...tokens(block('[data-theme="light"]')) };

/** Farbe als Hex; rgba(...) wird über `under` gelegt. var(--x) wird aufgelöst. */
function color(set, value, under) {
  let v = String(value).trim();
  for (let i = 0; i < 5 && v.startsWith('var('); i++) v = set[v.slice(6, v.indexOf(')')).trim()] ?? v;
  const rgba = v.match(/^rgba\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*,\s*([\d.]+)\s*\)$/);
  if (rgba) {
    const hex = '#' + [rgba[1], rgba[2], rgba[3]].map(n => Number(n).toString(16).padStart(2, '0')).join('');
    return mix(hex, color(set, under), Number(rgba[4]));
  }
  if (!/^#[0-9a-f]{3,6}$/i.test(v)) throw new Error('keine Farbe: ' + value);
  return v;
}

const AA = 4.5;
const themes = { dunkel: dark, hell: light };
for (const [name, set] of Object.entries(themes)) {
  const c = (k, under) => color(set, set[k] ?? k, under);
  const check = (label, fg, bg) => {
    const r = contrast(fg, bg);
    t(`${name}: ${label}`, r >= AA, r.toFixed(2) + ':1');
  };
  for (const txt of ['text-1', 'text-2', 'text-3']) {
    for (const bg of ['bg-0', 'bg-1', 'bg-2']) check(`--${txt} auf --${bg}`, c(txt), c(bg));
  }
  for (const s of ['success', 'warning', 'danger']) {
    check(`--${s} auf --bg-1`, c(s), c('bg-1'));
    check(`--${s} auf der eigenen Tönung`, c(s), c(`${s}-soft`, set['bg-1']));
  }
  check('Primärknopf (--accent-fg auf --accent)', c('accent-fg'), c('accent'));
  check('Primärknopf beim Überfahren', c('accent-fg'), c('accent-hover'));
  check('Löschen-Knopf (weiß auf --danger-strong)', '#ffffff', c('danger-strong'));
  check('Links (--accent auf --bg-1)', c('accent'), c('bg-1'));
}

// ── v3.12.0 (Designsprache) — Infobox und Abzeichen in beiden Themen ──
for (const [name, set] of Object.entries(themes)) {
  const bg1 = color(set, set['bg-1']), bg2 = color(set, set['bg-2']);
  for (const tone of ['info', 'erfolg', 'achtung', 'fehler', 'neutral']) {
    const c = color(set, set[`ton-${tone}`]);
    const box = mix(c, bg1, 0.07);
    const text = contrast(color(set, set['text-1']), box);
    const hint = contrast(color(set, set['text-2']), box);
    const graphic = contrast(c, box);
    t(`${name}: Infobox ${tone}: Text`, text >= AA, `${text.toFixed(2)}:1`);
    t(`${name}: Infobox ${tone}: Nebentext`, hint >= AA, `${hint.toFixed(2)}:1`);
    t(`${name}: Infobox ${tone}: Grafik mindestens 3:1`, graphic >= 3, `${graphic.toFixed(2)}:1`);
  }
  // Abzeichen: v3.13.0 unten, aus den Regeln in components.css gelesen (alle Marken, nicht nur die drei Zustände)
  const active = contrast(color(set, set['accent-fg']), color(set, set.accent));
  t(`${name}: aktiver Untermenü-Knopf und Hauptknopf`, active >= AA, `${active.toFixed(2)}:1`);
  const danger = contrast(color(set, set['on-danger']), color(set, set['danger-strong']));
  t(`${name}: Schrift auf rotem Knopf`, danger >= AA, `${danger.toFixed(2)}:1`);
  const line = contrast(color(set, set['text-2']), bg1);
  t(`${name}: Kontur der Grafiken auf der Karte`, line >= 3, `${line.toFixed(2)}:1`);
}

// ── v3.12.0 — farbige Tabellenspalten (Monatstabelle: Abschlag, CO₂, gleitende Mittel) als Schrift auf Zeile
// (--bg-1) und Kopf, Fuß, Hover (--bg-2). Bis v3.11 lag Gelb im Hellen bei 2,8:1, Violett im Dunkeln bei 3,6:1.
const compCss = readFileSync(`${root}/public/css/components.css`, 'utf8');
const colRules = [...compCss.matchAll(/\.table \.col-([a-z]+)\s*\{\s*color:\s*var\(--([a-z0-9-]+)\)/g)];
t('Tabellenspalten mit Farbe gefunden', colRules.length >= 3, colRules.map(m => m[1]).join(','));
for (const [name, set] of Object.entries(themes)) {
  for (const [, col, tok] of colRules) {
    const fg = color(set, set[tok]);
    const a = contrast(fg, color(set, set['bg-1'])), b = contrast(fg, color(set, set['bg-2']));
    t(`${name}: Tabellenspalte ${col} (--${tok}) auf --bg-1 und --bg-2`, a >= AA && b >= AA, `${a.toFixed(2)} / ${b.toFixed(2)}`);
  }
}

// ── Verbrauchsart-Farben (SSOT) ──
const php = readFileSync(`${root}/src/Config/Utilities.php`, 'utf8');
const utilColors = [...php.matchAll(/'key'\s*=>\s*'([a-z_]+)'[\s\S]*?'color'\s*=>\s*'(#[0-9a-f]{6})'/gi)].map(m => [m[1], m[2]]);

// ── v3.13.0 — alle Abzeichen (Marken) aus components.css, nicht nur die drei Zustände: Schrift auf der eigenen
// Fläche über jedem Grund, auf dem sie stehen (Seite --bg-0, Karte --bg-1, verschachtelte Fläche und Zeilen-Hover
// --bg-2). Bis v3.12 lagen „Schatten“ und „Angebot“ (Violett) im Dunkeln bei 3,1 bis 4,1:1, „künftig“ (Blau) auf
// --bg-2 bei 3,9:1; geprüft waren nur Grün, Orange und Rot auf --bg-1 und --bg-2.
{
  // v3.14.0 — auch die Zahlabzeichen (.sidebar__badge in Seitenleiste, Reitern, Pillen und Leiste unten). Ihre Fläche
  // ist eine Mischung mit Durchsicht (color-mix … transparent) und wird über jedem Grund gemischt. Bis 3.13 fiel die
  // Klasse durch den Ausdruck, und die Zahl lag bei 3,4 bis 4,5:1 (Blau) bzw. 3,9 bis 5,2:1 (Rot).
  const BADGE = /\.(tag|badge|status-pill|chip|flex-tag|kpi__trend|sidebar__badge)\b/;
  const decl = (body, prop) => body.match(new RegExp(`(?:^|[;{\\s])${prop}:\\s*var\\(--([a-z0-9-]+)(?:,\\s*var\\(--([a-z0-9-]+)\\))?\\)`));
  const tint = (body) => body.match(/(?:^|[;{\s])background(?:-color)?:\s*color-mix\(in srgb,\s*var\(--([a-z0-9-]+)\)\s+([\d.]+)%,\s*transparent\)/);
  const rules = [];
  for (const m of compCss.replace(/\/\*[\s\S]*?\*\//g, '').matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
    const sel = m[1].trim().replace(/\s+/g, ' ');
    if (!BADGE.test(sel)) continue;
    const bg = decl(m[2], 'background(?:-color)?'), mixed = tint(m[2]), fg = decl(m[2], 'color');
    if (bg && fg) rules.push({ sel, bg: bg[1], fg: fg[1] });
    else if (mixed && fg) rules.push({ sel, bg: mixed[1], share: Number(mixed[2]) / 100, fg: fg[1] });
  }
  t('Abzeichen mit Fläche und Schrift gefunden (Grundform, Zustände, Schatten, künftig, Verbrauchsart)',
    rules.length >= 8 && rules.some(r => /badge--shadow/.test(r.sel)) && rules.some(r => /badge--info/.test(r.sel)) && rules.some(r => r.bg === 'util-soft'),
    rules.map(r => r.sel.split(',')[0]).join(' | '));
  const counts = ['.sidebar__badge', '.sidebar__badge--alert', '.sidebar__badge--neutral'];
  t('Zahlabzeichen mit Fläche und Schrift gefunden (normal, --alert, --neutral)',
    counts.every(s => rules.some(r => r.sel === s && r.share > 0)), rules.filter(r => r.share).map(r => `${r.sel} ${r.share}`).join(' | '));
  const GROUND = ['bg-0', 'bg-1', 'bg-2'];
  for (const [name, set] of Object.entries(themes)) {
    const theme = name === 'hell' ? 'light' : 'dark';
    for (const r of rules) {
      // Verbrauchsart: Farbe und Tönung kommen zur Laufzeit aus der SSOT (lib/utility-theme.js), je Art geprüft
      const fgOf = (raw) => (r.fg === 'util' ? themedColor(raw, theme) : color(set, set[r.fg], set['bg-1']));
      const pairs = r.bg === 'util-soft'
        ? utilColors.map(([key, raw]) => [key, fgOf(raw), (g) => mix(raw, color(set, set[g]), theme === 'light' ? 0.10 : 0.14)])
        : r.share
          ? [['', fgOf(null), (g) => mix(color(set, set[r.bg]), color(set, set[g]), r.share)]]
          : [['', fgOf(null), (g) => color(set, set[r.bg], set[g])]];
      for (const [key, fg, bgOn] of pairs) {
        const ratios = GROUND.map(g => contrast(fg, bgOn(g)));
        t(`${name}: Abzeichen ${r.sel.split(',')[0]}${key ? ` (${key})` : ''} auf --bg-0, --bg-1, --bg-2`, ratios.every(x => x >= AA), ratios.map(x => x.toFixed(2)).join(' / '));
      }
    }
  }

  // v3.14.0 — Zahlabzeichen im aktiven Reiter und in der aktiven Pille (app.css): Die Fläche wird durchsichtig, die
  // Schrift erbt die des Knopfs (inherit). Gemessen wird also die Schrift des aktiven Knopfs auf seiner Fläche.
  const appCss = readFileSync(`${root}/public/css/app.css`, 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
  const appRules = [...appCss.matchAll(/([^{}]+)\{([^{}]*)\}/g)].map(m => ({ sels: m[1].trim().replace(/\s+/g, ' ').split(/\s*,\s*/), body: m[2] }));
  const inherits = [];
  for (const r of appRules) {
    if (!/background:\s*transparent/.test(r.body) || !/(?:^|[;{\s])color:\s*inherit/.test(r.body)) continue;
    for (const s of r.sels) {
      const parent = s.match(/^(.+?) \.sidebar__badge$/)?.[1];
      const host = parent && appRules.find(h => h.sels.includes(parent) && decl(h.body, 'background(?:-color)?') && decl(h.body, 'color'));
      if (parent) inherits.push({ sel: s, parent, bg: host ? decl(host.body, 'background(?:-color)?')[1] : null, fg: host ? decl(host.body, 'color')[1] : null });
    }
  }
  t('Zahlabzeichen im aktiven Reiter und in der aktiven Pille gefunden (app.css, Fläche und Schrift des Knopfs)',
    ['.section-tabs__tab.active', '.pill.active'].every(p => inherits.some(i => i.parent === p && i.bg && i.fg)),
    inherits.map(i => `${i.sel} → --${i.fg} auf --${i.bg}`).join(' | '));
  for (const [name, set] of Object.entries(themes)) {
    for (const i of inherits.filter(x => x.bg && x.fg)) {
      const r = contrast(color(set, set[i.fg]), color(set, set[i.bg]));
      t(`${name}: Zahlabzeichen in ${i.parent} (--${i.fg} auf --${i.bg})`, r >= AA, `${r.toFixed(2)}:1`);
    }
  }

  // v3.14.0 — Verlauf: Ein zurückgenommener Eintrag wird durchgestrichen und abgeblendet, das Abzeichen darin
  // („geändert“, „automatisch“, „ausgeblendet“) nicht. Deckkraft vererbt sich und lässt sich im Kind nicht aufheben:
  // Keine Regel des zurückgenommenen Eintrags blendet ein Element ab, in dem das Abzeichen steht (Eintrag, Inhalt,
  // Titelzeile). Bis 3.13 lag die Titelzeile samt Abzeichen bei Deckkraft 0,75: hell 3,6:1, dunkel 4,2:1.
  const HOLDERS = ['.activity-item--undone', '.activity-item__body', '.activity-item__title'];
  let held = 1;
  const faded = [];
  for (const m of compCss.replace(/\/\*[\s\S]*?\*\//g, '').matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
    const op = m[2].match(/(?:^|[;{\s])opacity:\s*([\d.]+)/), filter = /(?:^|[;{\s])filter:/.test(m[2]);
    if (!op && !filter) continue;
    for (const s of m[1].trim().replace(/\s+/g, ' ').split(/\s*,\s*/)) {
      if (!s.includes('.activity-item--undone')) continue;
      const last = s.split(/\s*[>+~]\s*|\s+/).pop();
      if (!HOLDERS.some(h => last.endsWith(h))) continue;
      if (filter || Number(op[1]) < 1) { faded.push(s); held *= op ? Number(op[1]) : 1; }
    }
  }
  t('Verlauf: der zurückgenommene Eintrag blendet sein Abzeichen nicht mit ab', faded.length === 0, faded.join(', ') || 'abgeblendet nur das Symbol');
  const info = rules.find(r => r.sel.split(',')[0].trim() === '.badge--info');
  for (const [name, set] of Object.entries(themes)) {
    if (!info) break;
    const bg1 = color(set, set['bg-1']);
    const fg = color(set, set[info.fg], bg1), bg = color(set, set[info.bg], bg1);
    const r = contrast(mix(fg, bg1, held), mix(bg, bg1, held));
    t(`${name}: Verlauf: „geändert“ im zurückgenommenen Eintrag auf der Karte`, r >= AA, `${r.toFixed(2)}:1`);
  }

  // v3.14.0 — und der Titel selbst: durchgestrichen und nur über die Farbe abgeblendet, ohne Deckkraft an der
  // Titelzeile, ihren Vorfahren im Eintrag oder an der Durchstreichung darin. Bis 3.13 lag er bei Deckkraft 0,75:
  // hell 4,0:1, dunkel 4,3:1.
  let titleOp = 1, titleTok = null;
  for (const m of compCss.replace(/\/\*[\s\S]*?\*\//g, '').matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
    const op = m[2].match(/(?:^|[;{\s])opacity:\s*([\d.]+)/), filter = /(?:^|[;{\s])filter:/.test(m[2]), fg = decl(m[2], 'color');
    for (const s of m[1].trim().replace(/\s+/g, ' ').split(/\s*,\s*/)) {
      if (!s.includes('.activity-item--undone')) continue;
      const parts = s.split(/\s*[>+~]\s*|\s+/), last = parts.pop();
      const onTitle = HOLDERS.some(h => last.endsWith(h)) || parts.some(p => p.endsWith('.activity-item__title'));
      if (!onTitle) continue;
      if (fg && last.endsWith('.activity-item__title')) titleTok = fg[1];
      if (filter) titleOp = 0;
      else if (op) titleOp *= Number(op[1]);
    }
  }
  t('Verlauf: Schrift des zurückgenommenen Titels gefunden', !!titleTok, titleTok ? `--${titleTok}` : 'keine Regel mit color');
  for (const [name, set] of Object.entries(themes)) {
    if (!titleTok) break;
    const bg1 = color(set, set['bg-1']);
    const r = contrast(mix(color(set, set[titleTok]), bg1, titleOp), bg1);
    t(`${name}: Verlauf: zurückgenommener Titel auf der Karte (--${titleTok}, Deckkraft ${titleOp})`, r >= AA, `${r.toFixed(2)}:1`);
  }
}

// ── v3.15.1 (#156) — Druckansicht: Zahl der Priorität auf ihrer Fläche; Posteingang: vorhandene Einträge und die Belegstelle
// auf der gelben Fläche „prüfen“. Aus den Regeln gelesen: Fläche und Schrift je Priorität, und eine Deckkraft am Eintrag zählt
// mit (sie macht alles darin blasser, auch Abzeichen und Links).
{
  const rulesOf = (file) => [...readFileSync(`${root}/public/css/${file}`, 'utf8').replace(/\/\*[\s\S]*?\*\//g, '').matchAll(/([^{}]+)\{([^{}]*)\}/g)]
    .flatMap(m => m[1].trim().replace(/\s+/g, ' ').split(/\s*,\s*/).map(sel => ({ sel, body: m[2] })));
  const get = (rules, sel, prop) => rules.filter(r => r.sel === sel).map(r => r.body.match(new RegExp(`(?:^|[;{\\s])${prop}:\\s*([^;]+)`))?.[1].trim()).filter(Boolean).at(-1);
  const print = rulesOf('print.css'), boxes = { ...Object.fromEntries(['inbox-draft.css', 'inbox.css'].map(f => [f, rulesOf(f)])) };
  for (const [name, set] of Object.entries(themes)) {
    const bg1 = color(set, set['bg-1']);
    for (const p of [1, 2, 3]) {
      const own = `.report-print__task--p${p} .report-print__prio`;
      const fg = color(set, get(print, own, 'color') ?? get(print, '.report-print__prio', 'color'));
      const bg = color(set, get(print, own, 'background') ?? get(print, '.report-print__prio', 'background'));
      const r = contrast(fg, bg);
      t(`${name}: Jahresbericht, Priorität „${p}“`, r >= AA, `${r.toFixed(2)}:1`);
    }
    for (const [file, sel] of [['inbox-draft.css', '.draft-item--exists'], ['inbox.css', '.inbox-proposal--exists']]) {
      const op = Number(get(boxes[file], sel, 'opacity') ?? 1);
      const on = (fg, bg) => contrast(mix(fg, bg1, op), mix(bg, bg1, op));
      const ratios = [['Abzeichen', on(color(set, set.success), color(set, set['success-soft'], set['bg-1']))], ['Link', on(color(set, set.accent), bg1)],
        ['Zitat', on(color(set, set['text-2']), color(set, set['bg-2']))]];
      t(`${name}: ${sel}: Abzeichen, Link und Zitat eines vorhandenen Eintrags`, ratios.every(x => x[1] >= AA), ratios.map(x => `${x[0]} ${x[1].toFixed(2)}`).join(' / '));
    }
    const link = get(boxes['inbox-draft.css'], '.draft-field--check .draft-src a', 'color') ?? 'var(--accent)';
    const r = contrast(color(set, link), color(set, set['warning-soft'], set['bg-1']));
    t(`${name}: Entwurf: Link der Belegstelle auf „prüfen“`, r >= AA, `${r.toFixed(2)}:1`);
  }
}
t('Verbrauchsarten mit Farbe gefunden', utilColors.length >= 8, utilColors.map(u => u[0]).join(','));
for (const [key, raw] of utilColors) {
  for (const [name, set] of Object.entries(themes)) {
    const theme = name === 'hell' ? 'light' : 'dark';
    const col = themedColor(raw, theme);
    const onBg1 = contrast(col, color(set, set['bg-1']));
    const onBg2 = contrast(col, color(set, set['bg-2']));
    const fill = contrast(textOn(col), col);
    t(`${name}: ${key} als Schrift auf --bg-1/--bg-2`, onBg1 >= AA && onBg2 >= AA, `${onBg1.toFixed(2)} / ${onBg2.toFixed(2)}`);
    t(`${name}: Schrift auf ${key}-Fläche (Knopf, aktive Pille)`, fill >= AA, `${textOn(col)} ${fill.toFixed(2)}:1`);
  }
}

// ── CSS: keine festen Schriftfarben auf Akzentflächen ──
const comp = readFileSync(`${root}/public/css/components.css`, 'utf8');
t('Primärknopf ohne feste Schriftfarbe', /\.btn--primary \{[^}]*color: var\(--accent-fg\)/.test(comp));
t('Knöpfe ohne Farbverlauf (drückte den Kontrast)', !/\.btn--(primary|util)[^{]*\{[^}]*linear-gradient/.test(comp));

console.log(`\n  contrast.test: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
