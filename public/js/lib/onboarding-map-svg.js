// =====================================================================
// v3.14.0 (Onboarding O8) — die Prozesskarte als Bild: Hauptkarte, Unterkarten, Lebenszyklus, drei Stufen, Vernetzung.
//
// Eine Quelle: Alles Gezeichnete kommt aus lib/onboarding-map.js (Stationen, Abzweige, Unterprozesse, Zustände) und den
// Katalogen. Die Hilfe (views/help-map.js) zeichnet damit in der App, tools/build-onboarding-map.mjs dieselben Bilder als
// SVG-Dateien für Doku, README und Projektseite. Rein wie lib/setup-scenes.js: kein DOM, die Übersetzung kommt als `tr`.
//
// Stil der Wegweiser-Szenen und des Messkonzept-Schaltbilds (lib/illustrations.js): Kästen `.ill-face`, Beschriftung
// `.ill-name`/`.ill-sub`, Pfeile `shapes.flow`, alles im Blau der App über die Tokens (hell und dunkel). Zwei Fassungen,
// weil Skalieren am iPhone winzige Schrift ergäbe: `wide` (760 breit, von links nach rechts) und `narrow` (320 breit,
// von oben nach unten); die Seite zeigt per Container-Abfrage die passende (.guide-scene wie im Wegweiser).
//
// „Du bist hier“ (`here`): ein Knoten der Hauptkarte ({station} oder {sub}) bzw. ein Zustand des Lebenszyklus bekommt die
// Fläche `.ill-here` und darunter die Zeile „Du bist hier“ (nie nur Farbe). Jeder Knoten trägt `data-node`, jeder Pfeil
// `data-edge`; so prüfen die Tests, dass jedes Stück der Karte im Bild steht.
// =====================================================================
import { t } from './i18n.js';
import { svg, shapes, wrapText } from './illustrations.js';
import { STATIONS, STEPS, BRANCHES, SUBPROCESSES, LIFECYCLE, TRY_STAGES, NETWORK, mapText, targetName } from './onboarding-map.js';

const TYPE = {
  wide:   { name: 12.5, sub: 11, lh: 13.5, num: 11 },
  narrow: { name: 13.5, sub: 12, lh: 14.5, num: 12 },
};
const WIDTH = { wide: 760, narrow: 320 };
const PAD = 8;
const R = 9;   // Kreis der Nummer

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
/** Text ohne Auszeichnung der Kataloge (**fett**, `code`): ein Bild kennt nur Klartext. */
export const plain = (s) => String(s ?? '').replace(/\*\*/g, '').replace(/`/g, '');

/** Zeichenfläche: misst und zeichnet Kästen in einer Fassung. */
function pen(variant, tr) {
  const T = TYPE[variant];
  const txt = (ref) => plain(mapText(ref, tr));
  const lines = (text, width, size, bold = false) => (text ? wrapText(text, width, size, { bold }) : []);
  /**
   * Kasten: Titel (fett), Unterzeile, optional Nummer, Pille (gestrichelt, „klein, immer erreichbar“), Doppelrahmen
   * (hat eine Unterkarte), „Du bist hier“, Bild links (24 × 24, `icon`).
   */
  const measure = (w, o) => {
    const left = o.icon ? 30 : o.num ? 2 * R + 6 : 0;
    const inner = w - 2 * PAD - left;
    const title = lines(o.title, inner, T.name, true);
    const sub = lines(o.sub, inner, T.sub);
    const pill = o.pill ? lines(o.pill, w - 2 * PAD - 12, T.sub) : [];
    const here = o.here ? 1 : 0;
    const textH = title.length * (T.name + 2) + sub.length * T.lh + (pill.length ? pill.length * T.lh + 10 : 0) + here * (T.lh + 2);
    return { left, inner, title, sub, pill, h: 2 * PAD + Math.max(o.icon ? 24 : o.num ? 2 * R : 0, textH) + (o.double ? 4 : 0) };
  };
  const box = (x, y, w, o, hMin = 0) => {
    const m = measure(w, o);
    const h = Math.max(m.h, hMin);
    let body = `<g${o.node ? ` data-node="${esc(o.node)}"` : ''}>`;
    body += `<rect class="${o.here ? 'ill-here' : 'ill-face'}" x="${x}" y="${y}" width="${w}" height="${h}" rx="${o.round ? h / 2 : 6}"/>`;
    if (o.double) body += `<rect class="ill-frame" x="${x + 3}" y="${y + 3}" width="${w - 6}" height="${h - 6}" rx="4"/>`;
    const tx = x + PAD + m.left;
    let ty = y + PAD + (o.double ? 2 : 0) + T.name;
    if (o.num) {
      body += `<circle class="ill-num" cx="${x + PAD + R}" cy="${y + PAD + R + (o.double ? 2 : 0)}" r="${R}"/>`
        + `<text class="ill-num-text" x="${x + PAD + R}" y="${y + PAD + R + (o.double ? 2 : 0) + T.num * 0.36}" font-size="${T.num}" text-anchor="middle">${esc(o.num)}</text>`;
    } else if (o.icon) {
      body += o.icon(x + PAD - 2, y + PAD - 1 + (o.double ? 2 : 0));
    }
    body += shapes.lines(tx, ty, m.title, { cls: 'ill-name', anchor: 'start', size: T.name, lh: T.name + 2 });
    ty += (m.title.length - 1) * (T.name + 2) + T.lh;
    if (m.sub.length) { body += shapes.lines(tx, ty, m.sub, { cls: 'ill-sub', anchor: 'start', size: T.sub, lh: T.lh }); ty += m.sub.length * T.lh; }
    if (m.pill.length) {
      const ph = m.pill.length * T.lh + 6;
      const py = ty - T.sub + 2;
      body += `<rect class="ill-pill" x="${x + PAD}" y="${py}" width="${w - 2 * PAD}" height="${ph}" rx="${Math.min(ph / 2, 10)}"/>`
        + shapes.lines(x + PAD + 6, py + 3 + T.sub, m.pill, { cls: 'ill-sub', anchor: 'start', size: T.sub, lh: T.lh });
      ty += ph + 6;
    }
    if (o.here) body += shapes.lines(tx, ty, [plain(tr('onboarding.here'))], { cls: 'ill-here-label', anchor: 'start', size: T.sub, lh: T.lh });
    body += '</g>';
    return { svg: body, x, y, w, h, r: x + w, b: y + h, cx: x + w / 2, cy: y + h / 2 };
  };
  /** Beschriftung über (dy < 0) oder unter einem Punkt, zentriert, umbrochen. */
  const label = (cx, y, text, width, { above = true, anchor = 'middle' } = {}) => {
    const l = lines(text, width, T.sub);
    const top = above ? y - 5 - (l.length - 1) * T.lh : y + 5 + T.sub;
    return { svg: shapes.lines(cx, top, l, { cls: 'ill-flow-label', anchor, size: T.sub, lh: T.lh }), h: l.length * T.lh };
  };
  const edge = (id, points, o = {}) => `<g data-edge="${esc(id)}">${shapes.flow(points, o)}</g>`;
  return { T, tr, txt, lines, measure, box, label, edge };
}

/** Rahmen des Bilds mit Titel (role="img"). */
const frame = (variant, w, h, body, title, kind) => svg(body, {
  viewBox: `0 0 ${w} ${Math.ceil(h)}`, title, className: `ill--map ill--map-${kind} ill--map-${variant}`,
});

/** Name eines Ziels als Klartext. */
const nameOf = (to, tr) => plain(mapText(targetName(to), tr));

// ── Hauptkarte ───────────────────────────────────────────────────────

/** Was die Hauptkarte zeigt: Stationen, kleine Abzweige (Pille), Zweige darunter, übrige Unterkarten. */
function mainModel(tr) {
  const subOf = (id) => SUBPROCESSES.find(p => p.id === id);
  const stationSub = Object.fromEntries(SUBPROCESSES.filter(p => p.station).map(p => [p.station, p.id]));
  // kleine Abzweige (ohne eigene Schritte): an der Station ihres Schritts
  const pills = {};
  for (const b of BRANCHES.filter(b => !b.steps)) (pills[STEPS[b.from].station] ||= []).push(b);
  // Zweige mit eigenen Schritten, die in einen Unterprozess führen (erst ansehen → Beispielhaushalt)
  const branches = BRANCHES.filter(b => b.steps && b.to.sub).map(b => ({ b, station: STEPS[b.from].station, sub: subOf(b.to.sub) }));
  // Rückweg aus dem Zweig in eine Station (Jetzt mein Haus einrichten)
  const back = branches.flatMap(({ sub }) => sub.exits.filter(x => x.to.station && x.to.station !== 'language').map(x => ({ sub: sub.id, x })));
  // Unterprozess nach der letzten Station (Erste Schritte)
  const last = STATIONS[STATIONS.length - 1].id;
  const after = SUBPROCESSES.find(p => p.from.some(f => f.station === last) && !p.station && p.id !== 'U-X');
  const drawn = new Set([...Object.values(stationSub), ...branches.map(x => x.sub.id), after?.id]);
  const rest = SUBPROCESSES.filter(p => !drawn.has(p.id));
  return { stationSub, pills, branches, back, after, rest, subOf, pillText: (list) => list.map(b => plain(tr(b.labelKey))).join(' · ') };
}

/**
 * Hauptkarte: Erster Aufruf → Stationen 1–6, darunter die Zweige, unten die übrigen Unterkarten.
 * @param {{variant?: 'wide'|'narrow', tr?: Function, here?: {station?: string, sub?: string}|null}} [o]
 */
export function mainMapSvg({ variant = 'wide', tr = t, here = null } = {}) {
  const p = pen(variant, tr);
  const M = mainModel(tr);
  const isHere = (node) => !!here && ((here.station && node === `station:${here.station}`) || (here.sub && node === `sub:${here.sub}`));
  const stationBox = (s) => ({
    node: `station:${s.id}`, num: String(s.n), title: plain(tr(s.titleKey)),
    pill: M.pills[s.id] ? M.pillText(M.pills[s.id]) : '', double: !!M.stationSub[s.id], here: isHere(`station:${s.id}`),
  });
  const subBox = (sp) => ({ node: `sub:${sp.id}`, title: plain(tr(sp.titleKey)), double: true, here: isHere(`sub:${sp.id}`) });
  const W = WIDTH[variant];
  let body = '';
  let H;
  if (variant === 'wide') {
    const G = 18, n = STATIONS.length, cw = (W - 2 * PAD - (n - 1) * G) / n;
    const colX = (i) => PAD + i * (cw + G);
    // Erster Aufruf über Station 1
    const start = p.box(colX(0), 4, Math.min(cw + 40, 150), { node: 'start', title: plain(tr('onboarding.map.start')), round: true });
    const Y = start.b + 22;
    const hRow = Math.max(...STATIONS.map(s => p.measure(cw, stationBox(s)).h));
    const cards = STATIONS.map((s, i) => p.box(colX(i), Y, cw, stationBox(s), hRow));
    body += start.svg + p.edge('start', [[cards[0].cx, start.b], [cards[0].cx, Y]]);
    cards.forEach((c, i) => { body += c.svg; if (i) body += p.edge(`station:${STATIONS[i].id}`, [[cards[i - 1].r, c.cy], [c.x, c.cy]]); });
    // Zweige unter ihrer Station, Rückweg in die Station, Unterprozess nach der letzten
    const yB = Y + hRow + 46;
    const idx = (id) => STATIONS.findIndex(s => s.id === id);
    const below = [...M.branches.map(x => ({ id: x.sub.id, at: idx(x.station), box: subBox(x.sub), edge: `branch:${x.b.id}`, label: x.b.labelKey })),
      ...(M.after ? [{ id: M.after.id, at: n - 1, box: subBox(M.after), edge: `after:${M.after.id}` }] : [])];
    // ein Zweig ist breiter als seine Station (nach links), damit lange Namen in einer Zeile stehen
    const bw = cw + 40;
    const hB = Math.max(0, ...below.map(x => p.measure(bw, x.box).h));
    const placed = {};
    for (const x of below) {
      const c = cards[x.at];
      const bx = p.box(c.r - bw, yB, bw, x.box, hB);
      placed[x.id] = bx;
      body += bx.svg + p.edge(x.edge, [[c.cx - 14, c.b], [c.cx - 14, yB]]);
    }
    for (const { sub, x } of M.back) {
      const from = placed[sub], to = cards[idx(x.to.station)];
      if (!from || !to) continue;
      const yy = from.cy;
      body += p.edge(`back:${sub}:${x.id}`, [[from.r, yy], [to.cx, yy], [to.cx, to.b]]);
      body += p.label((from.r + to.cx) / 2 + 4, yy, plain(tr(x.labelKey)), to.cx - from.r - 6).svg;
    }
    H = yB + hB;
    // übrige Unterkarten: eine Reihe Kästen, umbrechend
    if (M.rest.length) {
      const yR = H + 34;
      body += shapes.lines(PAD, yR - 10, [plain(tr('onboarding.map.always'))], { cls: 'ill-zone-label', anchor: 'start', size: p.T.name, lh: p.T.lh });
      const perRow = Math.min(M.rest.length, 5), rw = (W - 2 * PAD - (perRow - 1) * 12) / perRow;
      const hR = Math.max(...M.rest.map(sp => p.measure(rw, subBox(sp)).h));
      M.rest.forEach((sp, i) => {
        const bx = p.box(PAD + (i % perRow) * (rw + 12), yR + Math.floor(i / perRow) * (hR + 10), rw, subBox(sp), hR);
        body += bx.svg;
        H = Math.max(H, bx.b);
      });
    }
  } else {
    const cw = W - 2 * PAD, xl = PAD + 44, ind = 96, bw = W - PAD - ind;
    const start = p.box(PAD, 4, 150, { node: 'start', title: plain(tr('onboarding.map.start')), round: true });
    body += start.svg;
    let y = start.b + 20;
    body += p.edge('start', [[xl, start.b], [xl, y]]);
    let prev = null, bottom = y;
    for (const s of STATIONS) {
      const c = p.box(PAD, y, cw, stationBox(s));
      // der Hauptweg läuft links; ein Zweig dazwischen steht eingerückt rechts daneben
      if (prev) body += p.edge(`station:${s.id}`, [[xl, prev.b], [xl, c.y]]);
      body += c.svg;
      prev = c;
      let next = c.b + 20;
      bottom = c.b;
      const branch = M.branches.find(x => x.station === s.id);
      const after = M.after && s.id === STATIONS[STATIONS.length - 1].id ? M.after : null;
      for (const sp of [branch?.sub, after].filter(Boolean)) {
        const by = c.b + 22;
        const bx = p.box(ind, by, bw, subBox(sp));
        body += bx.svg + p.edge(branch && sp === branch.sub ? `branch:${branch.b.id}` : `after:${sp.id}`, [[bx.cx, c.b], [bx.cx, by]]);
        next = bx.b + 20;
        bottom = bx.b;
        const back = M.back.find(x => x.sub === sp.id);
        if (back) {
          // Rückweg: vom Zweig hinunter in die nächste Station, Beschriftung rechts daneben
          const lab = p.label(bx.cx + 8, bx.b, plain(tr(back.x.labelKey)), bw / 2 - 12, { above: false, anchor: 'start' });
          next = bx.b + Math.max(26, lab.h + 16);
          body += p.edge(`back:${sp.id}:${back.x.id}`, [[bx.cx, bx.b], [bx.cx, next]]) + lab.svg;
        }
      }
      y = next;
    }
    y = bottom;
    if (M.rest.length) {
      y += 34;
      body += shapes.lines(PAD, y - 10, [plain(tr('onboarding.map.always'))], { cls: 'ill-zone-label', anchor: 'start', size: p.T.name, lh: p.T.lh });
      const rw = (cw - 10) / 2;
      const hR = Math.max(...M.rest.map(sp => p.measure(rw, subBox(sp)).h));
      const y0 = y;
      M.rest.forEach((sp, i) => {
        const bx = p.box(PAD + (i % 2) * (rw + 10), y0 + Math.floor(i / 2) * (hR + 8), rw, subBox(sp), hR);
        body += bx.svg;
        y = Math.max(y, bx.b);
      });
    }
    H = y;
  }
  return frame(variant, W, H + 6, body, tr('onboarding.map.figure', { name: plain(tr('onboarding.map.main')) }), 'main');
}

// ── Unterkarten ──────────────────────────────────────────────────────

/** Gruppen eines Unterprozesses: je Frage (Schritt) ihre Antworten, sonst der Unterprozess mit seinen Ausgängen. */
function groupsOf(sp) {
  const steps = [...new Set(sp.exits.filter(x => x.step).map(x => x.step))];
  if (steps.length) return steps.map(step => ({ id: step, title: STEPS[step].questionKey, exits: sp.exits.filter(x => x.step === step) }));
  return [{ id: sp.id, title: sp.titleKey, exits: sp.exits }];
}

/**
 * Eine Unterkarte: woher sie kommt, ihre Frage(n) bzw. ihr Name, jeder Ausgang mit Beschriftung und Ziel.
 * @param {string} id  U-D, U-A, …
 * @param {{variant?: 'wide'|'narrow', tr?: Function}} [o]
 */
export function subMapSvg(id, { variant = 'wide', tr = t } = {}) {
  const sp = SUBPROCESSES.find(p => p.id === id);
  if (!sp) return '';
  const p = pen(variant, tr);
  const W = WIDTH[variant];
  const groups = groupsOf(sp);
  const atEnd = plain(tr('onboarding.map.atEnd', { apply: tr('setup.apply') }));
  const exitBox = (x) => ({ node: `exit:${sp.id}:${x.id}`, title: nameOf(x.to, tr) });
  const exitLabel = (x) => plain(tr(x.labelKey)) + (x.at === 'end' ? ` (${atEnd})` : '');
  let body = '';
  let H = 0;
  if (variant === 'wide') {
    const fromW = 150, nodeX = 186, nodeW = 190, labX = nodeX + nodeW + 14, tgtX = 548, tgtW = W - PAD - tgtX;
    let y = 4;
    let firstNode = null;
    const nodes = {};
    for (const g of groups) {
      const rows = g.exits.map(x => {
        const lab = p.lines(exitLabel(x), tgtX - labX - 22, p.T.sub);
        const hb = p.measure(tgtW, exitBox(x)).h;
        return { x, lab, h: Math.max(hb, lab.length * p.T.lh + 12) };
      });
      const total = rows.reduce((a, r) => a + r.h, 0) + (rows.length - 1) * 10;
      const nh = p.measure(nodeW, { title: plain(tr(g.title)), double: g.id === sp.id }).h;
      const ny = y + Math.max(0, (total - nh) / 2);
      const nb = p.box(nodeX, ny, nodeW, { node: `group:${g.id}`, title: plain(tr(g.title)), double: g.id === sp.id });
      nodes[g.id] = nb;
      body += nb.svg;
      firstNode ||= nb;
      let ry = y;
      const rail = nb.r + 12;
      for (const r of rows) {
        const tb = p.box(tgtX, ry + (r.h - p.measure(tgtW, exitBox(r.x)).h) / 2, tgtW, exitBox(r.x));
        body += tb.svg;
        body += p.edge(`exit:${sp.id}:${r.x.id}`, [[nb.r, nb.cy], [rail, nb.cy], [rail, tb.cy], [tb.x, tb.cy]], { dashed: r.x.at === 'end' });
        body += shapes.lines(rail + 8, tb.cy - 5 - (r.lab.length - 1) * p.T.lh, r.lab, { cls: 'ill-flow-label', anchor: 'start', size: p.T.sub, lh: p.T.lh });
        ry += r.h + 10;
      }
      y = Math.max(ry, nb.b + 10) + 14;
    }
    // Eingänge links, je ein Pfeil in die erste Frage
    const froms = sp.from.map((f, i) => ({ f, i }));
    const fh = froms.map(({ f }) => p.measure(fromW, { title: nameOf(f, tr) }).h);
    const totalF = fh.reduce((a, b) => a + b, 0) + (froms.length - 1) * 8;
    let fy = Math.max(4, firstNode.cy - totalF / 2);
    body += shapes.lines(PAD, Math.max(12, fy - 6), [plain(tr('onboarding.map.from'))], { cls: 'ill-frame-label', anchor: 'start', size: p.T.sub, lh: p.T.lh });
    if (fy < 18) fy = 18;
    froms.forEach(({ f, i }) => {
      const fb = p.box(PAD, fy, fromW, { node: `from:${sp.id}:${i}`, title: nameOf(f, tr) });
      body += fb.svg + p.edge(`from:${sp.id}:${i}`, [[fb.r, fb.cy], [nodeX - 12, fb.cy], [nodeX - 12, firstNode.cy], [firstNode.x, firstNode.cy]]);
      fy = fb.b + 8;
    });
    H = Math.max(y - 14, fy);
  } else {
    const cw = W - 2 * PAD;
    let y = 4;
    // woher: eine Zeile Text
    const fromText = `${plain(tr('onboarding.map.from'))}: ${sp.from.map(f => nameOf(f, tr)).join(', ')}`;
    const fl = p.lines(fromText, cw, p.T.sub);
    body += `<g data-node="from:${esc(sp.id)}">${shapes.lines(PAD, y + p.T.sub, fl, { cls: 'ill-sub', anchor: 'start', size: p.T.sub, lh: p.T.lh })}</g>`;
    y += fl.length * p.T.lh + 10;
    for (const g of groups) {
      const nb = p.box(PAD, y, cw, { node: `group:${g.id}`, title: plain(tr(g.title)), double: g.id === sp.id });
      body += nb.svg;
      const rail = PAD + 16, tx = PAD + 34, tw = W - PAD - tx;
      let ry = nb.b + 6;
      let lastCy = nb.b;
      for (const x of g.exits) {
        const lab = p.lines(exitLabel(x), tw, p.T.sub);
        body += shapes.lines(tx, ry + p.T.sub, lab, { cls: 'ill-flow-label', anchor: 'start', size: p.T.sub, lh: p.T.lh });
        ry += lab.length * p.T.lh + 4;
        const tb = p.box(tx, ry, tw, exitBox(x));
        body += tb.svg + p.edge(`exit:${sp.id}:${x.id}`, [[rail, lastCy], [rail, tb.cy], [tb.x, tb.cy]], { dashed: x.at === 'end' });
        lastCy = tb.cy;
        ry = tb.b + 10;
      }
      y = ry + 8;
    }
    H = y - 8;
  }
  return frame(variant, W, H + 6, body, tr('onboarding.map.figure', { name: plain(tr(sp.titleKey)) }), `sub-${sp.id.toLowerCase()}`);
}

// ── Lebenszyklus ─────────────────────────────────────────────────────

/** Kleines Bild je Zustand (24 × 24, wie der Hauszustand oben: Ring und Haus). */
function stateIcon(id) {
  const house = (x, y) => `<path class="ill-line" d="M${x + 6},${y + 13} l6,-5.5 l6,5.5 M${x + 7.5},${y + 12} v6 h9 v-6"/>`;
  return (x, y) => {
    const cx = x + 12, cy = y + 12;
    if (id === 'new') return `<circle class="ill-line" cx="${cx}" cy="${cy}" r="10.5" stroke-dasharray="3 3"/>${house(x, y)}`;
    if (id === 'demo') return `<circle class="ill-line" cx="${cx}" cy="${cy}" r="10.5"/><circle class="ill-accent" cx="${cx}" cy="${cy}" r="10.5" stroke-dasharray="5 3"/>${house(x, y)}<circle class="ill-dot" cx="${x + 18}" cy="${y + 18}" r="2.6"/>`;
    if (id === 'setup') return `<circle class="ill-line" cx="${cx}" cy="${cy}" r="10.5"/><path class="ill-accent" d="M${cx},${cy - 10.5} A10.5,10.5 0 0 1 ${cx + 10.5},${cy}"/>${house(x, y)}`;
    if (id === 'ready') return `<circle class="ill-accent" cx="${cx}" cy="${cy}" r="10.5"/><path class="ill-ink" d="M${cx - 4.5},${cy + 0.5} l3,3 l6,-6.5"/>`;
    return `<circle class="ill-line" cx="${cx}" cy="${cy}" r="10.5"/><path class="ill-accent" d="M${cx},${cy - 10.5} A10.5,10.5 0 1 1 ${cx - 10.5},${cy}"/><path class="ill-ink" d="M${cx + 2.5},${cy + 1} a3,3 0 1 1 -3,-3 m-1.5,-1.5 l1.5,1.5 l-1.5,1.5"/>`;
  };
}

/**
 * Lebenszyklus des Hauses: fünf Zustände wie der Hauszustand oben, Übergänge mit den Namen der Knöpfe.
 * @param {{variant?: 'wide'|'narrow', tr?: Function, here?: string|null}} [o]  here: household_state.state
 */
export function lifecycleSvg({ variant = 'wide', tr = t, here = null } = {}) {
  const p = pen(variant, tr);
  const W = WIDTH[variant];
  const S = Object.fromEntries(LIFECYCLE.states.map(s => [s.id, s]));
  const stateBox = (id) => ({ node: `state:${id}`, title: p.txt(S[id].title), sub: p.txt(S[id].shows), icon: stateIcon(id), here: here === id });
  const E = Object.fromEntries(LIFECYCLE.transitions.map(e => [e.id, e]));
  const lab = (id) => plain(tr(E[id].label));
  let body = '';
  let H;
  if (variant === 'wide') {
    const cw = 204, X = [PAD, (W - cw) / 2, W - PAD - cw];
    const h1 = p.measure(cw, stateBox('restored')).h;
    const h2 = Math.max(...['new', 'setup', 'ready'].map(id => p.measure(cw, stateBox(id)).h));
    const h3 = p.measure(cw, stateBox('demo')).h;
    const y1 = 22, y2 = y1 + h1 + 56, y3 = y2 + h2 + 62;
    const B = {
      restored: p.box(X[2], y1, cw, stateBox('restored'), h1),
      new: p.box(X[0], y2, cw, stateBox('new'), h2),
      setup: p.box(X[1], y2, cw, stateBox('setup'), h2),
      ready: p.box(X[2], y2, cw, stateBox('ready'), h2),
      demo: p.box(X[0], y3, cw, stateBox('demo'), h3),
    };
    body += Object.values(B).map(b => b.svg).join('');
    const { new: N, setup: U, ready: D, restored: Rb, demo: Bp } = B;
    const gap12 = y1 + h1 + 16;
    const midGap = (N.r + U.x) / 2;
    body += p.edge('apply', [[N.r, N.cy], [U.x, N.cy]]) + p.label(midGap, N.cy, lab('apply'), U.x - N.r - 4).svg;
    body += p.edge('basics', [[U.r, U.cy], [D.x, U.cy]]) + p.label((U.r + D.x) / 2, U.cy, lab('basics'), D.x - U.r - 4).svg;
    // Sicherung einspielen: aus „Neu“ oben hinauf und hinüber
    body += p.edge('restore', [[N.x + 40, N.y], [N.x + 40, Rb.cy], [Rb.x, Rb.cy]]) + p.label((N.x + 40 + Rb.x) / 2, Rb.cy, lab('restore'), 260).svg;
    body += p.edge('restoreAgain', [[D.x + 44, D.y], [D.x + 44, Rb.b]]) + p.label(D.x + 50, Rb.b, lab('restoreAgain'), 84, { above: false, anchor: 'start' }).svg;
    body += p.edge('followup', [[D.x + 140, Rb.b], [D.x + 140, D.y]]) + p.label(D.x + 146, (Rb.b + D.y) / 2 + 4, lab('followup'), 56, { anchor: 'start' }).svg;
    // Neu anfangen: aus „Eingerichtet“ oben zurück nach „Neu“
    body += p.edge('reset', [[D.x + 18, D.y], [D.x + 18, gap12], [N.x + 130, gap12], [N.x + 130, N.y]])
      + p.label((N.x + 130 + D.x + 18) / 2, gap12, lab('reset'), 220, { above: false }).svg;
    // Beispiel: hinab und zurück, „Jetzt mein Haus einrichten“ hinüber zur Einrichtung
    body += p.edge('see', [[N.x + 40, N.b], [N.x + 40, Bp.y]]) + p.label(N.x + 46, (N.b + Bp.y) / 2 + 4, lab('see'), 104, { anchor: 'start' }).svg;
    body += p.edge('leave', [[N.x + 170, Bp.y], [N.x + 170, N.b]]) + p.label(N.x + 176, (N.b + Bp.y) / 2 + 4, lab('leave'), 40, { anchor: 'start' }).svg;
    body += p.edge('mine', [[Bp.r, Bp.cy], [U.x + 60, Bp.cy], [U.x + 60, U.b]]) + p.label((Bp.r + U.x + 60) / 2, Bp.cy, lab('mine'), U.x + 60 - Bp.r - 6).svg;
    // Neu einrichten: Schleife unter „Eingerichtet“
    body += p.edge('extend', [[D.x + 100, D.b], [D.x + 100, D.b + 18], [D.x + 132, D.b + 18], [D.x + 132, D.b]])
      + p.label(D.x + 116, D.b + 18, lab('extend'), 120, { above: false }).svg;
    H = Math.max(Bp.b, D.b + 18 + 5 + p.T.lh * 2);
  } else {
    const cw = W - 2 * PAD;
    let y = 4;
    const order = ['new', 'demo', 'setup', 'ready', 'restored'];
    for (const id of order) {
      const b = p.box(PAD, y, cw, stateBox(id));
      body += b.svg;
      y = b.b + 6;
      for (const e of LIFECYCLE.transitions.filter(x => x.from === id)) {
        const text = `${plain(tr(e.label))} → ${p.txt(S[e.to].title)}`;
        const l = p.lines(text, cw - 26, p.T.sub);
        body += `<g data-edge="${esc(e.id)}">${shapes.flow([[PAD + 6, y + p.T.sub - 4], [PAD + 18, y + p.T.sub - 4]])}`
          + `${shapes.lines(PAD + 24, y + p.T.sub, l, { cls: 'ill-flow-label', anchor: 'start', size: p.T.sub, lh: p.T.lh })}</g>`;
        y += l.length * p.T.lh + 4;
      }
      y += 12;
    }
    H = y - 12;
  }
  return frame(variant, W, H + 6, body, tr('onboarding.map.figure', { name: plain(tr('householdState.name')) }), 'life');
}

// ── Drei Stufen ──────────────────────────────────────────────────────

/** Drei Stufen zum eigenen Haus, je Stufe wo sie geht (Demo im Browser, App). */
export function stagesSvg({ variant = 'wide', tr = t } = {}) {
  const p = pen(variant, tr);
  const W = WIDTH[variant];
  const box = (s) => ({ node: `stage:${s.id}`, num: String(s.n), title: plain(tr(s.titleKey)), sub: plain(tr(s.textKey)) });
  let body = '';
  let H;
  if (variant === 'wide') {
    const G = 26, cw = (W - 2 * PAD - 2 * G) / 3;
    const h = Math.max(...TRY_STAGES.map(s => p.measure(cw, box(s)).h));
    const bs = TRY_STAGES.map((s, i) => p.box(PAD + i * (cw + G), 4, cw, box(s), h));
    bs.forEach((b, i) => { body += b.svg; if (i) body += p.edge(`stage:${TRY_STAGES[i].id}`, [[bs[i - 1].r, b.cy], [b.x, b.cy]]); });
    H = bs[0].b;
  } else {
    let y = 4, prev = null;
    for (const s of TRY_STAGES) {
      const b = p.box(PAD, y, W - 2 * PAD, box(s));
      if (prev) body += p.edge(`stage:${s.id}`, [[PAD + 40, prev.b], [PAD + 40, b.y]]);
      body += b.svg;
      prev = b;
      y = b.b + 20;
    }
    H = prev.b;
  }
  return frame(variant, W, H + 6, body, tr('onboarding.map.figure', { name: plain(tr('onboarding.map.stages.title')) }), 'stages');
}

// ── Vernetzung ───────────────────────────────────────────────────────

/** Wer liest was: die Karte und der Hauszustand links (oben), die Leser rechts (unten). */
export function networkSvg({ variant = 'wide', tr = t } = {}) {
  const p = pen(variant, tr);
  const W = WIDTH[variant];
  const src = (s) => ({ node: `source:${s.id}`, title: plain(tr(s.titleKey)), double: true });
  const rdr = (r) => ({ node: `reader:${r.id}`, title: plain(tr(r.titleKey)) });
  let body = '';
  let H;
  if (variant === 'wide') {
    const sw = 190, rx = 430, rw = W - PAD - rx;
    const hr = Math.max(...NETWORK.readers.map(r => p.measure(rw, rdr(r)).h));
    const readers = NETWORK.readers.map((r, i) => p.box(rx, 4 + i * (hr + 8), rw, rdr(r), hr));
    const total = readers[readers.length - 1].b;
    const hs = Math.max(...NETWORK.sources.map(s => p.measure(sw, src(s)).h));
    const sources = NETWORK.sources.map((s, i) => p.box(PAD, total / 2 - hs - 10 + i * (hs + 20), sw, src(s), hs));
    NETWORK.readers.forEach((r, i) => {
      for (const id of r.reads) {
        const si = NETWORK.sources.findIndex(s => s.id === id);
        const s = sources[si], to = readers[i];
        const off = si === 0 ? -5 : 5;
        const mid = s.r + 40 + si * 30;
        body += p.edge(`${id}:${r.id}`, [[s.r, s.cy + off], [mid, s.cy + off], [mid, to.cy + off], [to.x, to.cy + off]], { kind: id === 'map' ? 'out' : 'line' });
      }
    });
    body += sources.map(b => b.svg).join('') + readers.map(b => b.svg).join('');
    H = total;
  } else {
    const cw = W - 2 * PAD;
    let y = 4;
    const sources = NETWORK.sources.map((s, i) => {
      const w = (cw - 10) / 2;
      return p.box(PAD + i * (w + 10), y, w, src(s), Math.max(...NETWORK.sources.map(x => p.measure(w, src(x)).h)));
    });
    body += sources.map(b => b.svg).join('');
    y = sources[0].b + 22;
    for (const r of NETWORK.readers) {
      const reads = r.reads.map(id => plain(tr(NETWORK.sources.find(s => s.id === id).titleKey))).join(' + ');
      const b = p.box(PAD + 40, y, cw - 40, { ...rdr(r), sub: reads });
      body += b.svg;
      for (const id of r.reads) body += `<g data-edge="${esc(`${id}:${r.id}`)}"></g>`;
      body += shapes.flow([[PAD + 20, b.cy], [b.x, b.cy]], { kind: 'line' });
      y = b.b + 8;
    }
    body += `<polyline class="ill-flow ill-flow--line" points="${PAD + 20},${sources[0].b} ${PAD + 20},${y - 8 - 10}"/>`;
    H = y - 8;
  }
  return frame(variant, W, H + 6, body, tr('onboarding.map.figure', { name: plain(tr('onboarding.map.net.title')) }), 'net');
}

/** Alle Bilder der Karte: Name → Zeichner (für Werkzeug und Tests). */
export const MAP_FIGURES = {
  main: (o) => mainMapSvg(o),
  ...Object.fromEntries(SUBPROCESSES.map(sp => [`sub-${sp.id.toLowerCase()}`, (o) => subMapSvg(sp.id, o)])),
  life: (o) => lifecycleSvg(o),
  stages: (o) => stagesSvg(o),
  net: (o) => networkSvg(o),
};
