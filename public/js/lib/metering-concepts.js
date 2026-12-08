// =====================================================================
// v3.9.0 (F1032, GitHub #40) — Assistent „Messkonzept“ ohne Oberfläche:
// welche Aufbauten zu den Antworten passen, die Schaltbilder (Inline-SVG auf
// lib/illustrations.js), die Kürzel Z1, Z2 … je Stelle, die Vorauswahl
// vorhandener Zähler und der Körper für POST /api/metering-concept.
//
// Aufbauten (wie MeteringConceptService):
//   single        ein Zähler für alles; mit PV ein Zweirichtungszähler
//   side_by_side  Gerät mit eigenem Zähler neben dem Hauszähler
//   behind        Gerät als Subzähler hinter dem Hauszähler
//   cascade       vorn misst alles, dahinter der Haushalt; das Gerät ist der Rest
//
// Stellen: main, house (Kaskade), dev, feed, feed_house (Kaskade mit PV, v3.10.0),
// gen, bat_in, bat_out. Die
// Schaltbilder zeichnen Leitungen von links (Netz) nach rechts (Verbraucher),
// Abzweige als Knoten, unter jedem Zähler seine Zählwerke. Farben nur über die
// Klassen .ill-* (hell und dunkel), Beschriftung aus den Katalogen.
// =====================================================================

import { t } from './i18n.js';
import { svg, shapes } from './illustrations.js';
// v3.14.0 (Nacharbeit Merge O4+O5) — Ausstattung aus „Womit?“ und die Regel „Messkonzept eingerichtet“ (ohne Importe)
import { EQUIPMENT, conceptSetUp } from './onboarding-steps.js';

export const CONCEPTS = ['single', 'side_by_side', 'behind', 'cascade'];
export const DEVICES = ['heat_pump', 'ev_charger'];

/** Antworten vereinheitlichen: Speicher nur mit PV, HT/NT am Gerät nur mit Gerät. */
export function normalizeSetup(s = {}) {
  const device = DEVICES.includes(s.device) ? s.device : null;
  const pv = !!s.pv;
  let tou = ['none', 'all', 'device'].includes(s.tou) ? s.tou : 'none';
  if (tou === 'device' && !device) tou = 'none';
  return { device, pv, battery: pv && !!s.battery, tou };
}

/** Aufbauten, die zu den Antworten passen: ohne Gerät mit eigenem Tarif nur einer. */
export function conceptsFor(setup) {
  return normalizeSetup(setup).device ? ['side_by_side', 'behind', 'cascade'] : ['single'];
}

/** Geht dieser Aufbau mit dieser HT/NT-Antwort? (Kaskade: HT/NT an beiden oder keinem) */
export function conceptAllowed(concept, setup) {
  const s = normalizeSetup(setup);
  if (!conceptsFor(s).includes(concept)) return false;
  return !(concept === 'cascade' && s.tou === 'device');
}

/** Titel und Satz eines Aufbaus (Katalog). */
export function layoutTitle(concept) { return t(`concept.layout.${concept}.title`); }
export function layoutText(concept, setup) {
  const s = normalizeSetup(setup);
  if (concept === 'single') return t(s.pv ? 'concept.layout.single.textPv' : 'concept.layout.single.text');
  return t(`concept.layout.${concept}.text`, { deviceThe: t(`concept.deviceThe.${s.device || 'heat_pump'}`) });
}

const REG = { one: '1.8.0', ht: '1.8.1', nt: '1.8.2' };
/**
 * Zählwerke je Stelle, wie der Server sie vorbelegt (nur fürs Bild, bevor die
 * Vorschau die echten liefert): Schlüssel → OBIS-Kennzahl.
 */
export function defaultRegisters(concept, setup) {
  const s = normalizeSetup(setup);
  const tou = (on) => (on ? { ht: REG.ht, nt: REG.nt } : { one: REG.one });
  const all = s.tou === 'all', dev = s.tou === 'device';
  const out = {};
  if (concept === 'cascade') { out.main = tou(all || dev); out.house = tou(all); }
  else out.main = tou(all);
  if (concept === 'side_by_side' || concept === 'behind') out.dev = tou(all || dev);
  if (s.pv) {
    out.feed = { one: '2.8.0' };
    // v3.10.0 (#40) — Kaskade: Z2 und Z3 zählen rückwärts (2.8.0), die PV hängt hinter Z2
    if (concept === 'cascade') out.feed_house = { one: '2.8.0' };
    out.gen = { one: concept === 'cascade' ? '2.8.0' : '' };
    if (s.battery) { out.bat_in = { one: '' }; out.bat_out = { one: '' }; }
  }
  return out;
}

/**
 * Kürzel je Stelle wie im Issue: Z1 vorn bzw. Hauszähler, Z2 der zweite
 * Bezugszähler (Haushalt in der Kaskade, sonst das Gerät), Z3 die PV-Erzeugung,
 * Z4 der Speicher. Die Einspeisung ist das zweite Zählwerk von Z1
 * (Zweirichtungszähler) und trägt dessen Kürzel.
 */
export function slotTags(concept, setup) {
  const s = normalizeSetup(setup);
  const tags = { main: 'Z1' };
  let n = 2;
  if (concept === 'cascade') tags.house = `Z${n++}`;
  if (concept === 'side_by_side' || concept === 'behind') tags.dev = `Z${n++}`;
  if (s.pv) {
    tags.feed = tags.main;
    if (concept === 'cascade') tags.feed_house = tags.house;   // v3.10.0 — zweites Zählwerk von Z2
    tags.gen = `Z${n++}`;
    if (s.battery) { tags.bat_in = tags.bat_out = `Z${n++}`; }
  }
  return tags;
}

/** Kennzahl kurz fürs Schild: `1-0:1.8.1*255` → `1.8.1`. */
export function shortObis(obis) {
  const m = String(obis || '').match(/(\d{1,3})\.(\d{1,3})\.(\d{1,3})/);
  return m ? `${+m[1]}.${+m[2]}.${+m[3]}` : '';
}

const ROW = 64, TOP = 30, BUS = 104, M2 = 122, LOAD = 196, MW = 34;

/**
 * Schaltbild eines Aufbaus als SVG (role="img" mit Titel aus dem Katalog).
 *
 * @param {string} concept
 * @param {object} setup  {device, pv, battery, tou}
 * @param {object} [o]
 * @param {object} [o.registers]  Stelle → {zählwerk: obis} (sonst die Vorbelegung)
 * @param {string} [o.title]      Name des Bilds (sonst „Schaltbild: <Aufbau>“)
 */
export function schematic(concept, setup, { registers = null, title = '' } = {}) {
  const s = normalizeSetup(setup);
  const regs = registers || defaultRegisters(concept, s);
  const tags = slotTags(concept, s);
  const chips = (key) => Object.values(regs[key] || {}).map(shortObis).filter(Boolean);
  // die Zählwerke von Z1 samt Einspeisung (gleicher Zähler)
  const mainChips = [...chips('main'), ...(s.pv ? chips('feed') : [])];
  const device = s.device === 'ev_charger' ? 'wallbox' : 'heatpump';
  const side = concept === 'side_by_side';

  // Abzweige hinter dem Hauszähler: Haushalt, PV, Speicher; das Gerät (außer bei single) zuletzt
  const taps = [{ kind: 'house', meter: concept === 'cascade' ? 'house' : null }];
  if (s.pv) taps.push({ kind: 'pv', meter: 'gen' });
  if (s.battery) taps.push({ kind: 'battery', meter: 'bat_in' });
  if (concept !== 'single') taps.push({ kind: 'device', meter: concept === 'cascade' ? null : 'dev' });
  const ys = taps.map((_, i) => TOP + i * ROW);
  const last = ys[ys.length - 1];
  const yMain = ys.length > 1 ? (ys[0] + last) / 2 : ys[0];

  let body = '';
  const meter = (x, y, key, list) => shapes.meter(x, y - MW / 2, { w: MW, h: MW, label: tags[key] || '', util: key === 'gen' || key === 'bat_in' ? 'pv' : 'strom' })
    + shapes.registers(x + 2, y + MW / 2 + 3, list);
  // dx: Last weiter rechts (Kaskade mit PV: hinter dem Zähler Z3 bzw. dem Speicherzähler)
  const load = (kind, y, dx = 0) => {
    const L = LOAD + dx;
    if (kind === 'house') return shapes.house(L, y - 30, 48, 44);
    if (kind === 'pv') return shapes.panel(L + 4, y + 8, 30) + shapes.sun(L + 50, y - 16, 4.5);
    if (kind === 'battery') return shapes.battery(L + 2, y - 13, { w: 16, h: 26 });
    return device === 'wallbox' ? shapes.wallbox(L + 4, y - 13, { w: 18, h: 26 }) : shapes.heatpump(L, y - 14, { w: 40, h: 28 });
  };
  const loadX = (kind, dx = 0) => dx + (kind === 'pv' ? LOAD + 8 : kind === 'house' ? LOAD + 4 : kind === 'battery' ? LOAD + 2 : kind === 'device' && device === 'wallbox' ? LOAD + 4 : LOAD);
  /** Abzweig von der Sammelleitung bei x0 zur Last, mit Zähler oder ohne. */
  const tap = (x0, tp, y) => {
    let out = '';
    if (tp.meter) {
      out += shapes.wire([[x0, y], [M2, y]]) + meter(M2, y, tp.meter, tp.meter === 'gen' || tp.meter === 'bat_in' ? [] : chips(tp.meter));
      out += shapes.wire([[M2 + MW, y], [loadX(tp.kind), y]]);
    } else {
      out += shapes.wire([[x0, y], [loadX(tp.kind), y]]);
    }
    out += load(tp.kind, y);
    // Kaskade: das Gerät ist der Rest, vorn minus Haushalt
    if (concept === 'cascade' && tp.kind === 'device') out += shapes.caption(LOAD + 20, y + 24, `${tags.main} − ${tags.house}`);
    return out;
  };
  /**
   * Sammelleitung bei x über die Zeilen der Abzweige. Ein Knoten steht, wo
   * drei Leitungen sich treffen: an jedem inneren Abzweig und dort, wo die
   * Zuleitung ankommt (an den Enden ist es sonst nur eine Ecke).
   */
  const bus = (x, rows, feedY) => {
    if (rows.length < 2) return '';
    const top = rows[0], bottom = rows[rows.length - 1];
    const nodes = new Set(rows.slice(1, -1));
    if (feedY >= top && feedY <= bottom) nodes.add(feedY);
    return shapes.bus(x, top, bottom, { nodes: [...nodes] });
  };

  if (concept === 'cascade' && s.pv) {
    // v3.10.0 (#40) — Kaskade mit PV: Netz → Z1 → Abzweig Gerät (der Rest Z1 − Z2) und Z2 →
    // Haushalt, PV hinter Z3, Speicher. Z1, Z2 und Z3 zählen rückwärts (2.8.0); aus den
    // Differenzen der Sonnenstrom je Strang
    const X2 = M2 + MW + 14, MX = X2 + 10, DX = MX + MW + 8 - (LOAD + 4);
    const inner = [{ kind: 'house', meter: null }, { kind: 'pv', meter: 'gen' }, ...(s.battery ? [{ kind: 'battery', meter: 'bat_in' }] : [])];
    const ys2 = inner.map((_, i) => TOP + i * ROW);
    const yDev = ys2[ys2.length - 1] + ROW;
    const yM = (ys2[0] + yDev) / 2;
    const z2Chips = [...chips('house'), ...chips('feed_house')];
    body += shapes.grid(14, yM + 17) + shapes.wire([[22, yM], [40, yM]], { strong: true });
    body += meter(40, yM, 'main', mainChips);
    body += shapes.wire([[40 + MW, yM], [BUS, yM]], { strong: true });
    body += shapes.arrow(BUS - 6, yM - 8, 40 + MW + 6, yM - 8);   // Einspeisung zurück ins Netz
    body += bus(BUS, [ys2[0], yDev], yM);
    body += shapes.wire([[BUS, ys2[0]], [M2, ys2[0]]]) + meter(M2, ys2[0], 'house', z2Chips) + shapes.wire([[M2 + MW, ys2[0]], [X2, ys2[0]]]);
    body += bus(X2, ys2, ys2[0]);
    inner.forEach((tp, i) => {
      const y = ys2[i];
      if (tp.meter) body += shapes.wire([[X2, y], [MX, y]]) + meter(MX, y, tp.meter, chips(tp.meter)) + shapes.wire([[MX + MW, y], [loadX(tp.kind, DX), y]]) + load(tp.kind, y, DX);
      else body += shapes.wire([[X2, y], [loadX(tp.kind), y]]) + load(tp.kind, y);
    });
    body += shapes.wire([[BUS, yDev], [loadX('device'), yDev]]) + load('device', yDev);
    body += shapes.caption(LOAD + 20, yDev + 24, `${tags.main} − ${tags.house}`);
    const below = (y, list) => y + MW / 2 + 3 + list.length * 12;
    const h = Math.ceil(Math.max(yDev + 30, below(yM, mainChips), below(ys2[0], z2Chips), below(ys2[1], chips('gen'))) + 6);
    return svg(body, { viewBox: `0 0 284 ${h}`, title: title || t('concept.art.title', { name: layoutTitle(concept) }), className: 'ill--concept' });
  }

  if (!side) {
    // Netz → Z1 → Sammelleitung → Abzweige
    body += shapes.grid(14, yMain + 17) + shapes.wire([[22, yMain], [40, yMain]], { strong: true });
    body += meter(40, yMain, 'main', mainChips);
    body += shapes.wire([[40 + MW, yMain], [BUS, yMain]], { strong: true });
    if (s.pv) body += shapes.arrow(BUS - 6, yMain - 8, 40 + MW + 6, yMain - 8);   // Einspeisung zurück ins Netz
    if (taps.length === 1) body += shapes.wire([[BUS, yMain], [loadX(taps[0].kind), yMain]]) + load(taps[0].kind, yMain);
    else {
      body += bus(BUS, ys, yMain);
      taps.forEach((tp, i) => { body += tap(BUS, tp, ys[i]); });
    }
  } else {
    // Netz → Abzweig: oben Hauszähler (Z1) mit Haushalt, PV, Speicher; unten Zähler des Geräts (Z2)
    const J = 32;
    body += shapes.grid(14, yMain + 17) + shapes.wire([[22, yMain], [J, yMain]], { strong: true });
    body += shapes.bus(J, ys[0], last, { nodes: yMain > ys[0] && yMain < last ? [yMain] : [] });
    const house = taps.filter(tp => tp.kind !== 'device');
    const hy = ys.slice(0, house.length);
    body += shapes.wire([[J, ys[0]], [50, ys[0]]], { strong: true }) + meter(50, ys[0], 'main', mainChips);
    body += shapes.wire([[50 + MW, ys[0]], [BUS, ys[0]]]);
    if (s.pv) body += shapes.arrow(BUS - 4, ys[0] - 8, 50 + MW + 4, ys[0] - 8);
    if (house.length === 1) body += shapes.wire([[BUS, ys[0]], [loadX('house'), ys[0]]]) + load('house', ys[0]);
    else {
      body += bus(BUS, hy, ys[0]);
      house.forEach((tp, i) => { body += tap(BUS, tp, hy[i]); });
    }
    body += shapes.wire([[J, last], [50, last]], { strong: true }) + meter(50, last, 'dev', chips('dev'));
    body += shapes.wire([[50 + MW, last], [loadX('device'), last]]) + load('device', last);
  }
  const chipsBelow = (y, list) => y + MW / 2 + 3 + list.length * 12;
  const height = Math.ceil(Math.max(last + 30, chipsBelow(side ? ys[0] : yMain, mainChips), chipsBelow(last, chips('dev'))) + 6);
  return svg(body, {
    viewBox: `0 0 262 ${height}`,
    title: title || t('concept.art.title', { name: layoutTitle(concept) }),
    className: 'ill--concept',
  });
}

/** Bezeichnung eines Zählwerks: Bezug, Bezug HT, Einspeisung, Erzeugung … */
export function registerLabel(slot, r) {
  if (slot?.utility === 'pv_einspeisung') return t('meters.obis.export');
  if (slot?.utility === 'pv_erzeugung') return t(`meters.roles.pv_erzeugung.${slot.role || 'generation'}`);
  return t(r === 'ht' ? 'meters.obis.importHt' : r === 'nt' ? 'meters.obis.importNt' : 'meters.obis.import');
}

/**
 * Vorhandene Zähler den Stellen zuordnen, wo es eindeutig ist, damit auf einem
 * bestehenden Haushalt nichts doppelt entsteht (der Standardzähler einer
 * Neuinstallation wird Z1). Eindeutig heißt: genau ein passender Zähler.
 *   • Hauptstelle (ohne Elternstelle): der einzige Zähler der Art ohne Elternzähler
 *     (bei HT/NT je Zählwerk der mit diesem Zählwerk, Kennzahl oder Name)
 *   • Stelle hinter einer anderen: der einzige Subzähler des dort gewählten Zählers
 *     mit passender Rolle (bzw. ohne Rolle)
 *   • Gerät neben dem Hauszähler: der einzige Zähler mit der Rolle des Geräts
 *   • Einspeisung, Erzeugung, Speicher: der einzige Zähler der Art mit dieser Rolle
 *
 * @param {object} slots   aus der Vorschau: Stelle → {utility, role, parent, registers}
 * @param {object} meters  Verbrauchsart → Zählerliste
 * @returns {object}  Stelle → {meter_id} bzw. {meter_ids: {ht, nt}}
 */
export function suggestAssignments(slots, meters) {
  const out = {};
  const used = new Set();
  const reg = (m) => shortObis(m.obis) || (/\b(HT|Hochtarif|Tag)\b/i.test(m.name || '') ? REG.ht : /\b(NT|Niedertarif|Nacht)\b/i.test(m.name || '') ? REG.nt : '');
  const pick = (list) => { const free = list.filter(m => !used.has(m.id)); return free.length === 1 ? free[0] : null; };
  const assign = (key, slot, candidates) => {
    const keys = Object.keys(slot.registers || {});
    if (keys.length === 1) {
      const m = pick(candidates);
      if (m) { out[key] = { meter_id: m.id }; used.add(m.id); }
      return;
    }
    const ids = {};
    for (const r of keys) {
      const m = pick(candidates.filter(c => reg(c) === shortObis(slot.registers[r])));
      if (m) { ids[r] = m.id; used.add(m.id); }
    }
    // v3.14.0 (Onboarding O3, Bruchstelle 18) — HT/NT an einem Zähler ohne Zählwerk (der Hauptzähler aus der Einrichtung):
    // Ist er der einzige Kandidat, wird er das erste Zählwerk (HT) und bekommt die Kennzahl; bis v3.13 entstanden zwei neue
    // Zähler daneben, und der alte zählte weiter in jeder Summe. Im Schritt „Zähler“ bleibt er abwählbar.
    if (!Object.keys(ids).length) {
      const free = candidates.filter(c => !used.has(c.id));
      if (free.length === 1 && reg(free[0]) === '') { ids[keys[0]] = free[0].id; used.add(free[0].id); }
    }
    if (Object.keys(ids).length) out[key] = { meter_ids: ids };
  };
  const active = (u) => (meters[u] || []).filter(m => m.active !== false);
  const roleOf = (m) => m.role || null;
  const order = Object.keys(slots).sort((a, b) => (slots[a].parent ? 1 : 0) - (slots[b].parent ? 1 : 0));
  for (const key of order) {
    const slot = slots[key];
    const list = active(slot.utility);
    if (slot.utility === 'strom' && !slot.parent) {
      // Gerät neben dem Hauszähler: nach Rolle; sonst der Zähler ohne Elternzähler
      const byRole = slot.role && slot.role !== 'household' ? list.filter(m => roleOf(m) === slot.role && !m.parent_meter_id) : [];
      if (key === 'dev') { assign(key, slot, byRole); continue; }
      assign(key, slot, list.filter(m => !m.parent_meter_id && (!roleOf(m) || roleOf(m) === slot.role || roleOf(m) === 'household')));
      continue;
    }
    if (slot.utility === 'strom') {
      const parent = out[slot.parent];
      const parentIds = parent ? (parent.meter_id ? [parent.meter_id] : Object.values(parent.meter_ids || {})) : [];
      if (!parentIds.length) continue;
      assign(key, slot, list.filter(m => parentIds.includes(m.parent_meter_id)
        && (!roleOf(m) || roleOf(m) === slot.role || (slot.role === 'household' && roleOf(m) === 'household'))));
      continue;
    }
    // Einspeisung, Erzeugung, Speicher: nach Rolle (Erzeugung: Rolle „generation“ oder keine);
    // v3.10.0 — Einspeisung ins Netz ohne, das Zählwerk in der Kaskade mit Verbindung zu einem Stromzähler
    const casc = (m) => slot.utility !== 'pv_einspeisung' || !!m.cascade_meter_id === !!slot.cascade;
    assign(key, slot, list.filter(m => casc(m) && (slot.role ? roleOf(m) === slot.role : !roleOf(m) || roleOf(m) === 'generation')));
  }
  return out;
}

/**
 * Kennung der Stellen einer Vorschau: Art, Rolle, Elternstelle und Zählwerke je
 * Stelle. Ändert sie sich (anderes Gerät, HT/NT, anderer Aufbau), belegt der
 * Assistent Namen, Zuordnung und Zählwerke neu, statt alte Eingaben zu behalten.
 */
export function slotSignature(slots) {
  return JSON.stringify(Object.entries(slots || {}).map(([k, s]) => [k, s.utility, s.role || null, s.parent || null, s.cascade || null, Object.keys(s.registers || {})]));
}

/**
 * v3.14.0 (Nacharbeit Merge O4+O5) — die Antworten aus „Womit?“ im Assistenten „Mein Haus einrichten“
 * (`setup_equipment`: Wärmepumpe, Speicher, E-Auto, PV), solange das Messkonzept noch nicht eingerichtet ist
 * (conceptSetUp, dieselbe Regel wie der Punkt der Liste); danach sprechen die Zähler.
 * @returns {string[]} Teilmenge von EQUIPMENT, in dessen Reihenfolge
 */
export function setupAnswers(settings, meters = {}) {
  if (conceptSetUp((meters.strom || []).filter(m => m.active !== false))) return [];
  const raw = Array.isArray(settings?.setup_equipment) ? settings.setup_equipment : [];
  return EQUIPMENT.filter(e => raw.includes(e));
}

/**
 * v3.14.0 (Nacharbeit Merge O4+O5) — was der erste Schritt von diesen Antworten wirklich übernimmt, für den Satz
 * „Vorbelegt aus …“: ein Gerät (Wärmepumpe vor Wallbox, das E-Auto fällt neben der Wärmepumpe weg), der Speicher nur mit
 * PV (normalizeSetup). So nennt der Satz nichts, was der Schritt nicht angehakt hat.
 * @returns {string[]} Teilmenge von setupAnswers
 */
export function setupTakenOver(settings, meters = {}) {
  const s = setupFromHousehold(settings, meters);
  const took = { heat_pump: s.device === 'heat_pump', ev: s.device === 'ev_charger', pv: s.pv, battery: s.battery };
  return setupAnswers(settings, meters).filter(e => took[e]);
}

/**
 * Vorbelegung des Aufbaus aus dem Haushalt: PV aktiv, Gerät nach den Rollen
 * vorhandener Zähler, Speicher, HT/NT. v3.9.0 (Schaufenster) — HT/NT „nur am
 * Gerät“, wenn allein Zähler des Geräts Zählwerke HT/NT haben, „an jedem“,
 * wenn auch ein anderer Stromzähler welche hat.
 * v3.14.0 (Nacharbeit Merge O4+O5) — dazu die Antworten aus „Womit?“ (setupAnswers): Wärmepumpe, Speicher, E-Auto und PV
 * sind vorbelegt, statt neu gefragt zu werden; die Rollen der Zähler gehen vor, und es gibt ein Gerät (Wärmepumpe vor
 * Wallbox). Ändern geht im Schritt wie immer.
 */
export function setupFromHousehold(settings, meters = {}) {
  const active = Array.isArray(settings?.active_utilities) ? settings.active_utilities : [];
  const strom = (meters.strom || []).filter(m => m.active !== false);
  const said = new Set(setupAnswers(settings, meters));
  const device = strom.some(m => m.role === 'heat_pump') ? 'heat_pump' : strom.some(m => m.role === 'ev_charger') ? 'ev_charger'
    : said.has('heat_pump') ? 'heat_pump' : said.has('ev') ? 'ev_charger' : null;
  const pv = active.includes('pv_einspeisung') || (meters.pv_einspeisung || []).length > 0 || said.has('pv');
  const battery = (meters.pv_erzeugung || []).some(m => m.role === 'battery_charge' || m.role === 'battery_discharge') || said.has('battery');
  const tou = (m) => /^1\.8\.[12]$/.test(shortObis(m.obis)) || /\b(HT|NT)\b/.test(m.name || '');
  const devTou = strom.some(m => device && m.role === device && tou(m));
  const otherTou = strom.some(m => (!device || m.role !== device) && tou(m));
  return normalizeSetup({ device, pv, battery, tou: otherTou ? 'all' : devTou ? 'device' : 'none' });
}

/**
 * v3.14.0 — Das Gerät mit eigenem Zähler und Tarif, das allein aus den Antworten unter „Womit?“ kommt (kein Zähler hat die
 * Rolle): ein Vorschlag, den der erste Schritt nennt und bestätigen lässt, bevor es weitergeht (Regel 1: nichts ungefragt;
 * „Womit?“ fragt, womit geheizt wird, nicht nach Tarif oder Zähler). Null, wenn das Gerät aus den Zählern kommt oder es
 * keins gibt.
 * @returns {'heat_pump'|'ev_charger'|null}
 */
export function deviceSuggested(settings, meters = {}) {
  const s = setupFromHousehold(settings, meters);
  const strom = (meters.strom || []).filter(m => m.active !== false);
  return s.device && !strom.some(m => m.role === s.device) ? s.device : null;
}

/**
 * Aufbau aus dem Haushalt: Hängt der Zähler des Geräts hinter einem anderen,
 * „dahinter“; hat er selbst einen Subzähler, „Kaskade“; sonst „nebeneinander“
 * (ohne Gerät „ein Zähler für alles“).
 */
export function conceptFromHousehold(setup, meters = {}) {
  const s = normalizeSetup(setup);
  if (!s.device) return 'single';
  const strom = (meters.strom || []).filter(m => m.active !== false);
  const dev = strom.filter(m => m.role === s.device);
  if (dev.some(m => m.parent_meter_id)) return 'behind';
  if (dev.some(m => strom.some(c => c.parent_meter_id === m.id)) && conceptAllowed('cascade', s)) return 'cascade';
  return 'side_by_side';
}

/** Eingaben nach der ersten Vorschau: Name vorbelegt, vorhandene Zähler zugeordnet, Zählwerke mit OBIS. */
export function initialInput(slots, suggested = {}) {
  return Object.fromEntries(Object.entries(slots || {}).map(([k, s]) => [k, { name: s.name, serial: '', ...(suggested[k] || {}), obis: { ...s.registers } }]));
}

/**
 * Körper des Assistenten für Vorschau und Anlegen: wie conceptPayload, die
 * Einspeisung ohne eigene Nummer bekommt die des vorhandenen Zählers Z1
 * (Zweirichtungszähler). Assistent und Demo-Bau (vorberechnete Vorschau)
 * benutzen dieselbe Funktion, damit dieselben Körper entstehen.
 */
export function wizardPayload(concept, setup, slotsInput = {}, contractsInput = {}, meters = {}) {
  const input = { ...slotsInput };
  // die Einspeisung von Z1 und (Kaskade, v3.10.0) das Einspeise-Zählwerk von Z2: Nummer des vorhandenen Zählers
  for (const [feed, of] of [['feed', 'main'], ['feed_house', 'house']]) {
    if (!input[feed] || input[feed].serial?.trim() || input[feed].meter_id) continue;
    const ids = [slotsInput[of]?.meter_id, ...Object.values(slotsInput[of]?.meter_ids || {})].filter(Boolean);
    const m = (meters.strom || []).find(x => ids.includes(x.id));
    const dev = m?.devices?.find(d => !d.removed_on) || m?.devices?.[m.devices.length - 1];
    if (dev?.serial) input[feed] = { ...input[feed], serial: dev.serial };
  }
  return conceptPayload(concept, setup, input, contractsInput);
}

/**
 * Körper für Vorschau und Anlegen aus den Eingaben des Assistenten. Leere
 * Felder fallen weg; die Einspeisung bekommt ohne eigene die Nummer von Z1.
 */
export function conceptPayload(concept, setup, slotsInput = {}, contractsInput = {}) {
  const s = normalizeSetup(setup);
  const slots = {};
  for (const [key, v] of Object.entries(slotsInput)) {
    const o = {};
    if (v.name?.trim()) o.name = v.name.trim();
    if (v.serial?.trim()) o.serial = v.serial.trim();
    if (v.meter_id) o.meter_id = v.meter_id;
    // v3.9.0 (Skeptiker M11) — Einbau und Stand beim Einbau eines neuen Zählers
    if (v.installed_on) o.installed_on = v.installed_on;
    // je Zählwerk ({one} bzw. {ht, nt}); leere fallen weg
    const toNum = (x) => Number(String(x).trim().replace(',', '.'));
    if (v.initial_counter !== undefined && v.initial_counter !== null && typeof v.initial_counter === 'object') {
      const init = Object.fromEntries(Object.entries(v.initial_counter).filter(([, x]) => x !== null && x !== undefined && String(x).trim() !== '').map(([r, x]) => [r, toNum(x)]));
      if (Object.keys(init).length) o.initial_counter = init;
    } else if (v.initial_counter !== undefined && v.initial_counter !== null && String(v.initial_counter).trim() !== '') {
      o.initial_counter = toNum(v.initial_counter);
    }
    const ids = Object.fromEntries(Object.entries(v.meter_ids || {}).filter(([, id]) => id));
    if (Object.keys(ids).length) o.meter_ids = ids;
    const obis = Object.fromEntries(Object.entries(v.obis || {}).map(([r, x]) => [r, String(x || '').trim()]).filter(([, x]) => x));
    if (Object.keys(obis).length) o.obis = obis;
    slots[key] = o;
  }
  if (slots.feed && !slots.feed.serial && slots.main?.serial) slots.feed.serial = slots.main.serial;
  if (slots.feed_house && !slots.feed_house.serial && slots.house?.serial) slots.feed_house.serial = slots.house.serial;   // v3.10.0
  const num = (x) => (x === '' || x == null ? null : Number(String(x).replace(',', '.')));
  const contracts = {};
  for (const [key, c] of Object.entries(contractsInput)) {
    const o = { provider: (c.provider || '').trim(), start: c.start || '' };
    for (const f of ['ct', 'ct_nt', 'base', 'advance']) { const v = num(c[f]); if (v !== null && !Number.isNaN(v)) o[f] = v; }
    if (!o.provider && o.ct === undefined) continue;   // nichts eingetragen: später
    contracts[key] = o;
  }
  return { concept, ...s, slots, contracts };
}
