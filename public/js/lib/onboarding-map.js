// =====================================================================
// v3.14.0 (Onboarding O7, Prozesslandkarte Entwurf 4) — die Karte des Einstiegs, eine Quelle.
//
// Reine Daten: keine Importe, kein DOM, kein Katalog (nur Schlüssel). Der Einrichtungsassistent
// (components/setup-wizard.js) liest Stationen, Schritte je Modus, Abzweige, Namen und Ziele von hier; die Pfadleiste
// zeigt den Kurznamen (`labelKey`), den Langnamen (`titleKey`) als `title` und in der Zeile darüber. Die Liste
// „Erste Schritte“ (lib/onboarding.js) und die Dialoge nehmen die Grafiken der Knöpfe von hier (ACTION_ICONS,
// LIST_ICONS). Test „Karte gleich Code“ (tests/setup-wizard.test.mjs): Der Assistent zeigt je Modus genau diese
// Stationen in dieser Reihenfolge und durchläuft genau diese Schritte; jeder Ausgang hat ein Ziel (eine Route, die der
// Router kennt, eine Station, ein Schritt oder ein Unterprozess); keine Station und kein Unterprozess ohne Eingang.
//
// Aufbau. O8 ergänzt Fragen, Auswirkungen und Grafik additiv: neue Felder an bestehenden Einträgen, nichts umbenennen.
//   STATIONS[]       { id, n, titleKey, labelKey, steps[] }    n = Nummer der Station in der Hauptkarte (H1–H6)
//   STEPS{}          Schritt → { station }                     (O8: question, answers[] mit effectKey)
//   MODES{}          Modus → { steps[], names? }               setup (neues Haus) · extend (Ergänzen) · member
//                    (Meine Einstellungen) · demo (Stufe 1: Beispielhaushalt wählen) · demo-home (Stufe 2: passend zu
//                    „Mein Zuhause“); `names`: eigener Name einer Station in diesem Modus (Station 3 heißt dort
//                    „Beispielhaushalt“)
//   BRANCHES[]       Abzweig { id, from: Schritt, when?: Antworten, act?: Knopf, labelKey, steps?, to }
//                    `steps` ersetzt die Schritte des Modus `setup`, sobald `when` zutrifft (erst ansehen, Sicherung
//                    dieser App); ohne `steps` verlässt der Abzweig den Assistenten (leer anfangen, Sicherung aus
//                    Station 1). Reihenfolge zählt: der erste passende gilt.
//   SUBPROCESSES[]   { id, titleKey, station?, from[], exits[] }   U-D, U-A, U-L, U-N, U-M, U-X, U-V
//                    `from`: wo er beginnt (Ziel-Form wie `to`); `exits`: { id, step?, answer?, labelKey?, at?, to }
//                    `at: 'end'` heißt: das Ziel gilt nach dem Schluss des Assistenten, sonst sofort.
//   Ziel (`to`)      { route: '#/…' } | { station: id } | { step: id } | { sub: id }
//   ACTION_ICONS{}   Knopf → Grafik aus lib/icons.js, dieselbe in Assistent, Liste und Dialogen (D7)
//   LIST_ICONS{}     Punkt der Liste „Erste Schritte“ → Grafik
//   LIST_STAGES[]    { id, level, titleKey }  v3.14.0 (Merge O7+O7b) — Stufen der Liste „Erste Schritte“ (id = Gruppe der
//                    Liste); listStages() gibt ihren Zustand (jetzt = eigene Stufe, davor erledigt oder offen, danach
//                    kommt). Die Pfadleiste der Liste (lib/onboarding.js) und der Hauszustand oben (Stufe des äußeren
//                    Rings, components/household-state.js) nennen eine Stufe so mit demselben Namen und demselben Zustand.
//
// v3.14.0 (O8, Prozesskarte) — dieselbe Karte für Hilfe (views/help-map.js, #/help/map), Doku und Projektseite
// (tools/build-onboarding-map.mjs), gezeichnet von lib/onboarding-map-svg.js. Additiv, nur Schlüssel der Kataloge:
//   STEPS[step]      dazu { questionKey, info[], answers[] }   answers: { id, labelKey, effect } (ein Satz Auswirkung)
//                    v3.14.0 — `more[]`: Unterfragen im selben Schritt ({ id, when, whenText, questionKey, info[], answers[] })
//   SUBPROCESSES[]   dazu { text } (ein Satz, was dort geschieht) und U-R Rollen
//   ROUTE_NAMES{}    Pfad einer Route → Name (Ziel eines Ausgangs im Bild)
//   HERE{}           Zustand des Hauses (household_state) → „Du bist hier“ in der Hauptkarte
//   LIFECYCLE        { states[], transitions[], rule }  Lebenszyklus des Hauses (Zustände wie HS_STATES)
//   TRY_STAGES[]     drei Stufen zum eigenen Haus (Spielen, im eigenen Kontext spielen, einrichten)
//   NETWORK          wer liest was: die Karte und der Zustand des Hauses, je Leser die Datei (Test prüft den Import)
//   Text             Schlüssel oder { key, params }: ein Parameter ist ein Schlüssel, eine Liste von Schlüsseln (als
//                    Weg mit „ → “ verbunden) oder { raw } (ein Zeichen wie „n“); mapText() setzt ihn zusammen.
// =====================================================================

/** Hauptprozess H1–H6 in dieser Reihenfolge. */
export const STATIONS = [
  { id: 'language', n: 1, titleKey: 'setup.station.language', labelKey: 'setup.stationShort.language', steps: ['region'] },
  { id: 'home', n: 2, titleKey: 'setup.station.home', labelKey: 'setup.stationShort.home', steps: ['home', 'utilities'] },
  { id: 'look', n: 3, titleKey: 'setup.station.look', labelKey: 'setup.stationShort.look', steps: ['look', 'household'] },
  { id: 'data', n: 4, titleKey: 'setup.station.data', labelKey: 'setup.stationShort.data', steps: ['source', 'values'] },
  { id: 'level', n: 5, titleKey: 'setup.station.level', labelKey: 'setup.stationShort.level', steps: ['level'] },
  { id: 'done', n: 6, titleKey: 'setup.station.done', labelKey: 'setup.stationShort.done', steps: ['done'] },
];

/** Schritt → Station (aus STATIONS). */
export const STEPS = Object.fromEntries(STATIONS.flatMap(s => s.steps.map(step => [step, { station: s.id }])));

/**
 * v3.14.0 (O8) — je Schritt die Frage, die Antworten mit einem Satz Auswirkung (wie im Assistenten unter der Wahl) und die
 * Erklärung hinter ⓘ. Der Assistent zeigt dieselben Sätze (Test „Karte gleich Code“); Schlüssel unter `onboarding.map.`
 * stehen nur in der Karte (der Assistent sagt es dort mit der Wahl selbst, etwa beim Land).
 */
const ASK = {
  region: { questionKey: 'setup.language.title', info: ['onboarding.map.info.region'],
    answers: [{ id: 'language', labelKey: 'setup.region.language', effect: 'setup.effect.language' }] },
  home: { questionKey: 'setup.home.title', info: ['setup.home.hint'], answers: [
    { id: 'rent', labelKey: 'setup.home.rent.title', effect: 'setup.effect.home.rent' },
    { id: 'flat', labelKey: 'setup.home.flat.title', effect: 'setup.effect.home.flat' },
    { id: 'house', labelKey: 'setup.home.house.title', effect: 'setup.effect.home.house' }] },
  utilities: { questionKey: 'setup.utilities.title',
    info: [{ key: 'setup.utilities.later', params: { place: ['nav.household', 'household.utilities.title'] } }, 'setup.utilities.extrasHint'],
    answers: [{ id: 'chosen', labelKey: 'onboarding.map.answer.utilities',
      effect: { key: 'setup.effect.utilities', params: { list: 'onboarding.map.param.chosen' } } }],
    // v3.14.0 — freiwillige Unterfrage im selben Schritt (kein eigener Schritt), nur bei der Heizung „Heizwärme“ und solange
    // „Heizwärme kommt aus“ leer ist: woher die Wärme kommt (für das CO₂ der Heizwärme). `more`: Unterfragen eines
    // Schritts, Form wie der Schritt ({ id, when, questionKey, info[], answers[] }); Hilfe und Doku zeigen sie darunter,
    // `whenText` sagt dort, wann sie kommt.
    more: [{ id: 'heatSource', when: { heating: 'waerme' }, whenText: { key: 'onboarding.map.moreWhen', params: { answer: 'utilityNames.waerme' } },
      questionKey: 'setup.heatSource.title', info: ['setup.heatSource.hint'], answers: [
      { id: 'known', labelKey: 'onboarding.map.answer.heatSource', effect: { key: 'setup.effect.heatSource.known',
        params: { source: 'onboarding.map.param.heatSource', place: ['nav.household', 'household.building.title'], field: 'settings.field.waerme_energietraeger.label' } } },
      { id: 'unknown', labelKey: 'setup.heatSource.unknown', effect: { key: 'setup.effect.heatSource.unknown',
        params: { place: ['nav.household', 'household.building.title'], field: 'settings.field.waerme_energietraeger.label' } } }] }] },
  look: { questionKey: 'start.title', info: ['start.empty.text'], answers: [
    { id: 'setup', labelKey: 'start.setup.title', effect: 'setup.effect.setup' },
    { id: 'see', labelKey: 'start.demo.title', effect: 'setup.effect.see' }] },
  household: { questionKey: 'setup.household.title', info: ['setup.household.sets'],
    answers: [{ id: 'persona', labelKey: 'onboarding.map.answer.household', effect: 'setup.household.safe' }] },
  source: { questionKey: 'setup.source.title', info: [{ key: 'onboarding.map.info.source', params: { list: 'help.setup.title' } }], answers: [
    { id: 'none', labelKey: 'setup.source.none', effect: 'setup.effect.source.none' },
    { id: 'backup', labelKey: 'setup.source.backup', effect: 'setup.effect.source.backup' },
    { id: 'move', labelKey: 'setup.values.move', effect: 'setup.effect.source.move' },
    { id: 'docs', labelKey: 'setup.values.docs', effect: 'setup.effect.source.docs' }] },
  values: { questionKey: 'setup.values.title', info: ['setup.values.ai'], answers: [
    { id: 'hand', labelKey: 'setup.values.hand', effect: 'setup.effect.values.hand' },
    { id: 'ha', labelKey: 'setup.values.ha', effect: 'setup.effect.values.ha' },
    // v3.14.0 — der Satz nennt den Ort, an dem die Liste den Posteingang zeigt (Namen wie der Assistent: valuesEffectParams)
    { id: 'docs', labelKey: 'setup.values.bills',
      effect: { key: 'setup.effect.values.docs', params: { list: 'help.setup.title', group: 'onboarding.group.ways.title', tag: 'onboarding.recommended' } } },
    { id: 'later', labelKey: 'setup.values.later', effect: 'setup.effect.values.later' }] },
  level: { questionKey: 'setup.level.title', info: ['setup.level.later'], answers: [
    { id: 'beginner', labelKey: 'level.beginner', effect: 'settings.level.describe.beginner' },
    { id: 'advanced', labelKey: 'level.advanced', effect: 'settings.level.describe.advanced' },
    { id: 'expert', labelKey: 'level.expert', effect: 'settings.level.describe.expert' }] },
  done: { questionKey: 'setup.done.title', info: ['setup.summary.saldo'],
    answers: [{ id: 'apply', labelKey: 'setup.apply', effect: { key: 'onboarding.map.effect.done', params: { list: 'help.setup.title' } } }] },
};
for (const [step, ask] of Object.entries(ASK)) Object.assign(STEPS[step], ask);

/** Station 3 in der Wahl des Beispielhaushalts allein (Demo, Übersicht): „Beispielhaushalt“. */
const HOUSEHOLD_NAME = { look: { titleKey: 'setup.step.household', labelKey: 'setup.stationShort.household' } };

/** Die Schritte je Modus (eine Frage je Bildschirm). */
export const MODES = {
  setup: { steps: ['region', 'home', 'utilities', 'look', 'source', 'values', 'level', 'done'] },
  extend: { steps: ['region', 'home', 'utilities', 'values', 'level', 'done'] },
  member: { steps: ['region', 'level'] },
  demo: { steps: ['household', 'level'], names: HOUSEHOLD_NAME },
  'demo-home': { steps: ['home', 'utilities', 'household', 'level'], names: HOUSEHOLD_NAME },
};

/** Abzweige (B: klein, immer erreichbar; U-D: Sicherung dieser App endet bei „Daten“). */
export const BRANCHES = [
  { id: 'see', from: 'look', when: { look: 'see' }, labelKey: 'start.demo.title',
    steps: ['region', 'home', 'utilities', 'look', 'household', 'level'], to: { sub: 'U-A' } },
  { id: 'backup', from: 'source', when: { source: 'backup' }, labelKey: 'setup.source.backup',
    steps: ['region', 'home', 'utilities', 'look', 'source'], to: { route: '#/settings/data?field=backup' } },
  { id: 'restore', from: 'region', act: 'restore', labelKey: 'start.restore', to: { route: '#/settings/data?field=backup' } },
  { id: 'empty', from: 'look', act: 'path-empty', labelKey: 'start.empty.title', to: { sub: 'U-L' } },
];

/** Unterprozesse mit Eingängen und Ausgängen. */
export const SUBPROCESSES = [
  { id: 'U-D', titleKey: 'setup.station.data', station: 'data', from: [{ station: 'data' }], exits: [
    { id: 'source.none', step: 'source', answer: 'none', labelKey: 'setup.source.none', to: { step: 'values' } },
    { id: 'source.backup', step: 'source', answer: 'backup', labelKey: 'setup.source.backup', to: { route: '#/settings/data?field=backup' } },
    { id: 'source.move', step: 'source', answer: 'move', labelKey: 'setup.values.move', at: 'end', to: { route: '#/settings/data?move=1' } },
    { id: 'source.docs', step: 'source', answer: 'docs', labelKey: 'setup.values.docs', at: 'end', to: { route: '#/inbox' } },
    { id: 'values.hand', step: 'values', answer: 'hand', labelKey: 'setup.values.hand', at: 'end', to: { route: '#/' } },
    { id: 'values.ha', step: 'values', answer: 'ha', labelKey: 'setup.values.ha', at: 'end', to: { route: '#/connections/homeassistant' } },
    { id: 'values.docs', step: 'values', answer: 'docs', labelKey: 'setup.values.bills', at: 'end', to: { route: '#/inbox' } },
    { id: 'values.later', step: 'values', answer: 'later', labelKey: 'setup.values.later', at: 'end', to: { route: '#/' } },
  ] },
  { id: 'U-A', titleKey: 'start.demo.title', from: [{ step: 'household' }, { route: '#/help' }, { route: '#/settings/data' }], exits: [
    { id: 'before', labelKey: 'demoBanner.to.before.title', to: { route: '#/' } },
    { id: 'empty', labelKey: 'demoBanner.to.empty.title', to: { station: 'language' } },
    { id: 'mine', labelKey: 'start.leaveMine', to: { station: 'data' } },
  ] },
  { id: 'U-L', titleKey: 'help.setup.title', from: [{ station: 'done' }, { route: '#/dashboard' }, { route: '#/help' }], exits: [
    { id: 'item', labelKey: 'onboarding.status.next', to: { route: '#/zaehlerstaende' } },
    { id: 'restart', labelKey: 'setup.restart', to: { sub: 'U-N' } },
    { id: 'concept', labelKey: 'onboarding.item.concept.title', to: { sub: 'U-M' } },
    { id: 'connections', labelKey: 'onboarding.map.sub.connections', to: { sub: 'U-V' } },
    { id: 'roles', labelKey: 'onboarding.map.sub.roles', to: { sub: 'U-R' } },   // v3.14.0 (O8)
  ] },
  { id: 'U-N', titleKey: 'onboarding.map.sub.restart', from: [{ sub: 'U-L' }, { route: '#/settings' }, { route: '#/settings/data' }], exits: [   // O8: „Neu einrichten“ unter Einstellungen → Für dich
    { id: 'restart', labelKey: 'setup.restart', to: { station: 'language' } },
    { id: 'reset', labelKey: 'household.reset.title', to: { route: '#/settings/data?reset=1' } },
    { id: 'leave', labelKey: 'demoBanner.leave', to: { route: '#/settings/data?leave=1' } },
    { id: 'deleteMeter', labelKey: 'household.delete.withData', to: { route: '#/household/meters' } },
  ] },
  { id: 'U-M', titleKey: 'onboarding.item.concept.title', from: [{ sub: 'U-L' }], exits: [
    { id: 'concept', labelKey: 'onboarding.item.concept.title', to: { route: '#/household/meters?art=strom&concept=1' } },
  ] },
  { id: 'U-X', titleKey: 'onboarding.map.sub.pause', from: [{ station: 'language' }, { station: 'home' }, { station: 'look' }, { station: 'data' }, { station: 'level' }, { station: 'done' }], exits: [
    { id: 'later', labelKey: 'setup.laterKeep', to: { route: '#/' } },
    { id: 'cancel', labelKey: 'setup.cancel', to: { route: '#/' } },
    // „Weitermachen bei Schritt n?“ steht über dem ersten Schritt und springt zum gemerkten
    { id: 'resume', labelKey: 'setup.draft.resume', to: { station: 'language' } },
  ] },
  { id: 'U-V', titleKey: 'onboarding.map.sub.connections', from: [{ sub: 'U-L' }], exits: [
    { id: 'people', labelKey: 'onboarding.connect.item.people.title', to: { route: '#/settings/access?field=users' } },
    { id: 'weather', labelKey: 'onboarding.item.location.title', to: { route: '#/connections/weather' } },
    { id: 'homeassistant', labelKey: 'onboarding.item.homeAssistant.title', to: { route: '#/connections/homeassistant' } },
    { id: 'evcc', labelKey: 'onboarding.connect.item.evcc.title', to: { route: '#/connections/evcc' } },
    { id: 'reading', labelKey: 'onboarding.item.inboxSetup.title', to: { route: '#/connections/reading' } },
    { id: 'ai', labelKey: 'onboarding.item.ai.title', to: { route: '#/connections/ai' } },
    { id: 'notifications', labelKey: 'onboarding.connect.item.notifications.title', to: { route: '#/connections/homeassistant/notifications' } },
  ] },
  // v3.14.0 (O8) — Rollen: ein Mitglied geht nur durch Sprache und Stufe („Meine Einstellungen“) und sieht in der Liste seine
  // eigenen Punkte; was nur Verwalter können, sagt die App dort, wo es steht
  { id: 'U-R', titleKey: 'onboarding.map.sub.roles', from: [{ sub: 'U-L' }, { route: '#/settings' }], exits: [
    { id: 'member', labelKey: 'setup.member.title', to: { station: 'language' } },
    { id: 'list', labelKey: 'help.setup.title', to: { sub: 'U-L' } },
    { id: 'access', labelKey: 'settings.page.access.title', to: { route: '#/settings/access' } },
  ] },
];

/** v3.14.0 (O8) — je Unterprozess ein Satz, was dort geschieht. */
const SUB_TEXT = {
  'U-D': 'onboarding.map.about.data',
  'U-A': { key: 'onboarding.map.about.demo', params: { notYours: 'demoBanner.notYours', leave: 'demoBanner.leaveShort' } },
  'U-L': { key: 'onboarding.map.about.list', params: { apply: 'setup.apply' } },
  'U-N': { key: 'onboarding.map.about.restart', params: { restart: 'setup.restart', reset: 'household.reset.title' } },
  'U-M': 'onboarding.map.about.concept',
  'U-X': { key: 'onboarding.map.about.pause', params: { later: 'setup.laterKeep', cancel: 'setup.cancel' } },
  'U-V': 'onboarding.map.about.connections',
  'U-R': { key: 'onboarding.map.about.roles', params: { member: 'setup.member.title' } },
};
for (const p of SUBPROCESSES) p.text = SUB_TEXT[p.id];

/** Knopf → Grafik (lib/icons.js). Dieselbe Handlung trägt überall dieselbe Grafik. */
export const ACTION_ICONS = {
  next: 'rechts', back: 'links', cancel: 'kreuz', later: 'pause', apply: 'haken', save: 'haken',
  empty: 'leer', restore: 'diskette', demo: 'suche', mine: 'home', leave: 'tuer', stay: 'schild',
  restart: 'neustart', reset: 'eimer', keep: 'schild', deleteWithData: 'eimer', close: 'kreuz',
  resume: 'rechts', drop: 'kreuz', station: 'haken', reading: 'eingang', hide: 'ausgeblendet', show: 'home', done: 'haken',
};

/** Punkt der Liste „Erste Schritte“ → Grafik (ohne Eintrag: `neutral`). */
export const LIST_ICONS = {
  household: 'bausteine', firstReading: 'klemmbrett', delivery: 'lieferung', secondReading: 'verlaufskurve', contract: 'beleg',
  location: 'globus', selfConsumption: 'sonne', investment: 'geld', billing: 'abschlag', reminders: 'kalender', tenancy: 'schluessel', people: 'personen', notifications: 'glocke',
  concept: 'schaubild', homeAssistant: 'home', intervals: 'stoppuhr', ai: 'ki', evcc: 'auto',
  inboxSetup: 'suche', inboxFirst: 'eingang', move: 'herunter',
  restoreAccess: 'schloss', restoreHaToken: 'home', restoreAiKey: 'ki', restoreConnections: 'stecker',
};

/** v3.14.0 (Merge O7+O7b) — Stufen der Liste „Erste Schritte“ in dieser Reihenfolge (Grundlagen → Erfahren → Experte). */
export const LIST_STAGES = [
  { id: 'basics', level: 'beginner', titleKey: 'onboarding.group.basics.title' },
  { id: 'advanced', level: 'advanced', titleKey: 'onboarding.group.advanced.title' },
  { id: 'expert', level: 'expert', titleKey: 'onboarding.group.expert.title' },
];

/**
 * Zustand je Stufe aus den Gruppen der Liste (deriveSteps().groups, nur die gezeigten): „jetzt“ ist die eigene Stufe
 * (`here`, wie „Du bist hier“); davor erledigt (alles Gezählte geschafft oder nichts zu zählen) oder offen; danach „kommt“.
 * @param {Array<{id: string, here?: boolean, done: number, total: number}>} groups
 * @returns {Array<{id: string, n: number, titleKey: string, state: 'done'|'now'|'open'|'next'}>}
 */
export function listStages(groups) {
  const shown = LIST_STAGES.map(s => ({ s, g: (groups || []).find(x => x.id === s.id) })).filter(x => x.g);
  const here = shown.findIndex(x => x.g.here);
  return shown.map(({ s, g }, i) => ({
    id: s.id, n: i + 1, titleKey: s.titleKey,
    state: i === here ? 'now' : here >= 0 && i < here ? (g.done === g.total ? 'done' : 'open') : 'next',
  }));
}

/** Station nach ID. */
export const stationById = (id) => STATIONS.find(s => s.id === id) || null;

/** Die Schritte eines Modus mit den Antworten, die ihn verzweigen (nur `setup` verzweigt). */
export function stepsOf(mode, answers = {}) {
  const m = MODES[mode] ? mode : 'setup';
  const branch = m === 'setup'
    ? BRANCHES.find(b => b.steps && Object.entries(b.when || {}).every(([k, v]) => answers?.[k] === v)) : null;
  return [...(branch ? branch.steps : MODES[m].steps)];
}

/** Die Stationen einer Schrittfolge in der Reihenfolge der Hauptkarte (IDs). */
export function stationsOf(steps) {
  const used = new Set((steps || []).map(s => STEPS[s]?.station));
  return STATIONS.filter(s => used.has(s.id)).map(s => s.id);
}

/** Name einer Station im Modus: { titleKey, labelKey }. */
export function stationNames(mode, id) {
  const s = stationById(id);
  return { titleKey: s?.titleKey, labelKey: s?.labelKey, ...(MODES[mode]?.names?.[id] || {}) };
}

/** Ausgänge eines Schritts von U-D als { Antwort: Route oder null }. */
export function routesOf(step) {
  const out = {};
  for (const x of SUBPROCESSES.flatMap(p => p.exits)) if (x.step === step) out[x.answer] = x.to.route ?? null;
  return out;
}

// ── v3.14.0 (O8) — Prozesskarte: Namen der Ziele, „Du bist hier“, Lebenszyklus, drei Stufen, Vernetzung ──────────

/** Pfad einer Route (ohne „#“ und Abfrage) → Name als Weg (Bereich → Seite), wie in der Seitenleiste. */
export const ROUTE_NAMES = {
  '/': ['nav.dashboard'],
  '/dashboard': ['nav.dashboard'],
  '/help': ['help.title'],
  '/zaehlerstaende': ['nav.readings'],
  '/inbox': ['nav.inbox'],
  '/settings': ['nav.settings', 'settings.register.forYou'],
  '/settings/data': ['nav.settings', 'settings.page.data.title'],
  '/settings/access': ['nav.settings', 'settings.page.access.title'],
  '/household/meters': ['nav.household', 'household.meters.tab'],
  '/connections/homeassistant': ['nav.connections', 'connections.homeassistant.title'],
  '/connections/homeassistant/notifications': ['nav.connections', 'connections.homeassistant.title', 'connections.ha.tab.notifications'],
  '/connections/weather': ['nav.connections', 'nav.weather'],
  '/connections/evcc': ['nav.connections', 'connections.evcc.title'],
  '/connections/reading': ['nav.connections', 'connections.reading.title'],
  '/connections/ai': ['nav.connections', 'connections.ai.title'],
};

/** Pfad einer Route: „#/settings/data?field=backup“ → „/settings/data“. */
export const routePath = (route) => String(route || '').replace(/^#/, '').replace(/[?].*$/, '') || '/';

/** Name eines Ziels (Text der Karte, siehe mapText). */
export function targetName(to) {
  if (!to) return null;
  if (to.route) return ROUTE_NAMES[routePath(to.route)] || null;
  if (to.station) return stationById(to.station)?.titleKey || null;
  if (to.step) return STEPS[to.step]?.questionKey || stationById(STEPS[to.step]?.station)?.titleKey || null;
  if (to.sub) return SUBPROCESSES.find(p => p.id === to.sub)?.titleKey || null;
  return null;
}

/**
 * Ein Text der Karte mit der Übersetzung `tr` (t der App oder die Datei je Sprache im Werkzeug).
 * @param {string|string[]|{key: string, params?: object}} ref
 * @param {(key: string, params?: object) => string} tr
 */
export function mapText(ref, tr) {
  if (!ref) return '';
  if (Array.isArray(ref)) return ref.map(k => mapText(k, tr)).join(' → ');
  if (typeof ref === 'string') return tr(ref);
  const params = {};
  for (const [k, v] of Object.entries(ref.params || {})) {
    params[k] = v && typeof v === 'object' && !Array.isArray(v) ? String(v.raw ?? '') : mapText(v, tr);
  }
  return tr(ref.key, params);
}

/** Alle Katalogschlüssel eines Texts (für Tests). */
export function mapKeys(ref) {
  if (!ref) return [];
  if (Array.isArray(ref)) return ref.flatMap(mapKeys);
  if (typeof ref === 'string') return [ref];
  return [ref.key, ...Object.values(ref.params || {}).flatMap(v => (v && typeof v === 'object' && !Array.isArray(v) ? [] : mapKeys(v)))];
}

/**
 * „Du bist hier“ in der Hauptkarte je Zustand des Hauses (household_state.state, lib/household-state.js HS_STATES): ein
 * neues Haus steht vor Station 1 (mit einem gemerkten Entwurf an dessen Station), ein Beispielhaushalt im Zweig „Beispiel“,
 * jedes eingerichtete Haus bei der Liste „Erste Schritte“ (bzw. „Wieder in Betrieb“).
 */
export const HERE = {
  new: { station: 'language' },
  demo: { sub: 'U-A' },
  setup: { sub: 'U-L' },
  ready: { sub: 'U-L' },
  restored: { sub: 'U-L' },
};

/**
 * Lebenszyklus des Hauses (HouseholdService::state auf dem Server, Vorrang Beispiel > wieder in Betrieb > eingerichtet).
 * Zustände mit demselben Namen wie der Hauszustand oben; je Zustand, was von selbst erscheint. Übergänge mit den Namen
 * der Knöpfe, die sie auslösen.
 */
export const LIFECYCLE = {
  states: [
    { id: 'new', title: 'householdState.new', shows: 'onboarding.map.state.new' },
    { id: 'demo', title: 'setup.stationShort.household', shows: 'onboarding.map.state.demo' },
    { id: 'setup', title: { key: 'onboarding.chip', params: { done: { raw: 'n' }, total: { raw: 'm' } } }, shows: { key: 'onboarding.map.state.setup', params: { list: 'help.setup.title' } } },
    { id: 'ready', title: 'householdState.ready', shows: 'onboarding.map.state.ready' },
    { id: 'restored', title: 'onboarding.restore.group.title', shows: { key: 'onboarding.map.state.restored', params: { list: 'onboarding.restore.group.title' } } },
  ],
  transitions: [
    { id: 'see', from: 'new', to: 'demo', label: 'start.demo.title' },
    { id: 'leave', from: 'demo', to: 'new', label: 'demoBanner.leaveShort' },
    { id: 'mine', from: 'demo', to: 'setup', label: 'start.leaveMine' },
    { id: 'apply', from: 'new', to: 'setup', label: 'setup.apply' },
    { id: 'basics', from: 'setup', to: 'ready', label: 'householdState.detail.ready' },
    { id: 'extend', from: 'ready', to: 'ready', label: 'setup.restart' },
    { id: 'reset', from: 'ready', to: 'new', label: 'household.reset.title' },
    { id: 'restore', from: 'new', to: 'restored', label: 'start.restore' },
    { id: 'restoreAgain', from: 'ready', to: 'restored', label: 'start.restore' },
    { id: 'followup', from: 'restored', to: 'ready', label: 'onboarding.restore.done' },
  ],
  rule: { key: 'onboarding.map.life.rule', params: { restart: 'setup.restart' } },
};

/**
 * Drei Stufen zum eigenen Haus: spielen (fertige Beispielhaushalte), im eigenen Kontext spielen (der Beispielhaushalt, der
 * zu „Mein Zuhause“ passt), einrichten (immer der Verwalter). Namen wie die Knöpfe; `where`: Demo im Browser und/oder App.
 */
export const TRY_STAGES = [
  { id: 'play', n: 1, titleKey: 'start.demoPick.title', textKey: 'start.demoPick.text', where: ['demo', 'app'], to: { step: 'household' } },
  { id: 'context', n: 2, titleKey: 'start.demoHome.title', textKey: 'start.demoHome.text', where: ['demo', 'app'], to: { station: 'home' } },
  { id: 'mine', n: 3, titleKey: 'start.setup.title', textKey: 'start.setup.text', where: ['app'], to: { station: 'data' } },
];

/**
 * Wer liest was: die Karte (diese Datei) und den Zustand des Hauses (household_state). `file` ist die Stelle, die es
 * liest (Test: sie importiert die Karte bzw. liest household_state).
 */
export const NETWORK = {
  sources: [
    { id: 'map', titleKey: 'onboarding.map.net.map' },
    { id: 'state', titleKey: 'householdState.name' },
  ],
  readers: [
    { id: 'wizard', titleKey: 'onboarding.map.net.wizard', reads: ['map', 'state'], file: 'public/js/components/setup-wizard.js' },
    { id: 'badge', titleKey: 'onboarding.map.net.badge', reads: ['map', 'state'], file: 'public/js/components/household-state.js' },
    { id: 'list', titleKey: 'help.setup.title', reads: ['map'], file: 'public/js/lib/onboarding.js' },
    { id: 'demoBar', titleKey: 'onboarding.map.net.banner', reads: ['map'], file: 'public/js/components/demo-banner.js' },
    { id: 'help', titleKey: 'onboarding.map.title', reads: ['map', 'state'], file: 'public/js/views/help-map.js' },
    { id: 'docs', titleKey: 'onboarding.map.net.docs', reads: ['map'], file: 'tools/build-onboarding-map.mjs' },
  ],
};
