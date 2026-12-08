/* =========================================================================
   svg-standalone.mjs — Schaubilder der App als eigenständige SVG-Dateien (v3.14.0, O8).

   Gemeinsam für tools/build-setup-guide.mjs (Wegweiser) und tools/build-onboarding-map.mjs (Prozesskarte), bis v3.13 in
   build-setup-guide.mjs: Die Bilder bringen ihre Farben mit, gelesen aus tokens.css und components.css, und folgen über
   prefers-color-scheme dem System (als <img> erreicht sie das Thema der App nicht). Darum ein eigener, deckender
   Hintergrund. Für die Projektseite gibt es dazu je eine helle und eine dunkle Fassung (themeVariants, wie
   site/tools/bilder.mjs), damit die Bilder dem Umschalter der Seite folgen.
   ========================================================================= */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';

const TOKENS = ['--bg-1', '--bg-2', '--border-2', '--text-1', '--text-2', '--accent', '--info', '--warning', '--danger', '--success'];
const SHARED = ['--font-sans', '--ill-line', '--ill-ink', '--ill-accent', '--ill-fill', '--ill-surface', '--ill-ground', '--ill-stroke', '--ill-stroke-strong'];

/**
 * Farben (hell, dunkel über prefers-color-scheme) und die einzeiligen Regeln `.ill …` aus components.css; `extra` nimmt
 * dazu die einzeiligen Regeln einer Bildklasse (etwa `ill--map` für die Prozesskarte).
 */
export function styles(root, { extra = '' } = {}) {
  const tokens = readFileSync(join(root, 'public/css/tokens.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
  const block = (head) => {
    const at = tokens.indexOf(head);
    if (at < 0) throw new Error(`tokens.css: ${head} fehlt`);
    return tokens.slice(at, tokens.indexOf('\n}', at));
  };
  const dark = block(':root {'), light = block('[data-theme="light"] {');
  const value = (src, name) => (src.match(new RegExp(`(?:^|\\s)${name}:\\s*([^;]+);`)) || [])[1]?.trim();
  const decls = (src, names, fallback = null) => names.map(n => {
    const v = value(src, n) ?? (fallback && value(fallback, n));
    if (!v) throw new Error(`tokens.css: ${n} fehlt`);
    return `${n}:${v.replace(/\s+/g, ' ')}`;
  }).join(';');
  const css = readFileSync(join(root, 'public/css/components.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
  const own = extra ? new RegExp('^\\.' + extra + ' \\.ill-[^{]*\\{[^}]*\\}\\s*$') : null;
  const rules = css.split('\n').filter(l => /^\.ill (\*|\.ill-)[^{]*\{[^}]*\}\s*$|^\.ill-c-[a-z]+\s*\{[^}]*\}\s*$/.test(l) || own?.test(l)).map(l => l.replace(/\s+/g, ' ').trim());
  return `:root{${decls(light, TOKENS, dark)};${decls(dark, SHARED)}}`
    + `@media (prefers-color-scheme:dark){:root{${decls(dark, TOKENS)}}}`
    + rules.join('') + '.ill .ill-bg{fill:var(--bg-1);stroke:none}';
}

/** Eigenständige Datei: Maße, Farben und Hintergrund kommen zum Bild aus der App dazu. */
export function standalone(svg, css) {
  const box = svg.match(/viewBox="0 0 (\d+) (\d+)"/);
  if (!box) throw new Error('Bild ohne viewBox');
  return `${svg
    .replace('<svg ', `<svg width="${box[1]}" height="${box[2]}" `)
    .replace('</title>', `</title><style>${css}</style><rect class="ill-bg" width="100%" height="100%"/>`)
    .replace(/\s*\n\s*/g, '')}\n`;
}

/** Block für das dunkle System in einer eigenständigen Datei (wie site/tools/bilder.mjs). */
export const DARK = /@media \(prefers-color-scheme:dark\)\{(:root\{[^}]*\})\}/;

/** Helle Fassung ohne den Block für das dunkle System, dunkle mit ihm als Grundwert. */
export function themeVariants(file) {
  const m = file.match(DARK);
  if (!m) throw new Error('Block für das dunkle Thema nicht gefunden');
  return { hell: file.replace(DARK, ''), dunkel: file.replace(DARK, m[1]) };
}
