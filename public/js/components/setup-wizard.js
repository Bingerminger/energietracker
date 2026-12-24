// =====================================================================
// v3.2.0 (F1018) — Einrichtungsassistent.
// v3.14.0 (Onboarding O2) — Startbildschirm und Assistent neu: von einfach zu kompliziert begleiten, Nutzer wissen
// immer, wo sie sind, nichts ungefragt.
// v3.14.0 (Onboarding O6, Prozesslandkarte Entwurf 4) — Ablauf und Lebenszyklus: Stationen in der Reihenfolge
// Sprache → Mein Zuhause → Ansehen oder einrichten → Daten → Stufe → Fertig (D1–D5), der Zustand des Hauses entscheidet,
// was von selbst erscheint (householdState auf dem Server, `household_state` in GET /api/settings).
// v3.14.0 (Onboarding O7) — Weniger Text, mehr Führung: Stationen, Schritte, Abzweige und Ziele aus der Karte
// (lib/onboarding-map.js, keine zweite Liste), Pfadleiste mit Kurznamen und Zustand, erledigte Stationen antippbar
// (components/path-bar.js, D8), Erklärungen hinter ⓘ an der Frage (components/info-toggle.js, D6), jeder Knopf mit
// Grafik (ACTION_ICONS, D7), KI als ⓘ in „Wie kommen neue Werte dazu?“ (D17).
//
// Wann und wie der Assistent erscheint (Triage, D19):
//   | Zustand (household_state) | von selbst | „Neu einrichten“                                              |
//   |---------------------------|------------|---------------------------------------------------------------|
//   | new                       | ja         | Assistent ab „Sprache“ (Weg `setup`)                           |
//   | demo, setup, ready, restored | nie     | „Du hast schon Daten“, dann **Ergänzen** (Weg `extend`)        |
//   | Mitglied (jeder Zustand)  | nie        | nur „Meine Einstellungen“: Sprache und Stufe (Weg `member`)    |
//   Öffentliche Demo: Startbildschirm „Beispielhaushalt wählen“ (Stufe 1) oder „Passend zu meinem Zuhause“ (Stufe 2:
//   erst „Mein Zuhause“, dann der passende Haushalt), bis dort ein Beispielhaushalt gewählt ist (D21).
//
// Stationen und Schritte (eine Frage je Bildschirm; die Pfadleiste nennt die Stationen, STATIONS):
//   1 Sprache          region     Sprache (gilt sofort) und Land; klein „Sicherung einspielen“
//   2 Mein Zuhause     home       Miete, Wohnung, Haus
//                      utilities  Womit heizt du, was hast du außerdem (Tank für Heizöl/Pellets freiwillig, E1)
//   3 Ansehen?         look       erst ansehen (Beispielhaushalt passend zu 2, D2) oder gleich einrichten; klein
//                                 „Ohne Fragen leer anfangen“ (E3: keine Art eingeschaltet)
//                      household  (nach „ansehen“) die Wahl, vorbelegt mit dem passenden Haushalt
//   4 Daten            source     Hast du schon Daten? nein · Sicherung dieser App (→ einspielen, Ende) · andere App
//                                 oder Tabelle (Umzug) · Rechnungen   → `setup_source` (einmalig)
//                      values     Wie kommen neue Werte dazu? von Hand · Home Assistant · Rechnungen laufend · später
//                                 → `setup_way` (laufend; in der App für Home Assistant vorbelegt, D13)
//   5 Stufe            level      Vorschlag aus 2 und 4
//   6 Fertig           done       Zusammenfassung: was angelegt wird; beim Ergänzen, was bleibt (Personen, Termine,
//                                 Verbindungen); „Einrichten“ bzw. „Übernehmen“
//   Ergänzen (`extend`) ohne Station 3 und ohne „Hast du schon Daten?“; Mitglieder nur 1 und 5.
//
// Abbruch (U-X, E2): „Später weitermachen“ merkt die Antworten auf diesem Gerät (localStorage, DRAFT_KEY); beim
// nächsten Öffnen fragt der Assistent „Weitermachen bei Schritt n?“. „Abbrechen“ speichert nichts und verwirft den
// Entwurf. Der Server schreibt weiter nur am Schluss: zuerst POST /api/household/setup (die einzige Prüfung,
// idempotent, ergänzt nur; nur Verwalter), dann Land, Einstellungen, Stufe. Ein Entwurf gilt nur im Zustand, in dem
// er entstand (nach „Ganz leer“ oder einer Sicherung nicht mehr). „Erst ansehen“ merkt die Antworten mit dem Ziel
// „Daten“; „Jetzt mein Haus einrichten“ im Dialog „Beispielhaushalt verlassen“ macht dort weiter (U-A).
//
// Zuordnung der Antworten (eine Quelle: die Funktionen unten, Tabelle in tests/setup-wizard.test.mjs):
//
//   | Antwort                  | Verbrauchsarten                  | Bemerkung                                       |
//   |--------------------------|----------------------------------|-------------------------------------------------|
//   | Strom (vorgewählt)       | strom                            | Pflicht mit Wärmepumpe, PV oder E-Auto           |
//   | Wasser                   | wasser                           |                                                 |
//   | Heizung Gas              | gas                              |                                                 |
//   | Heizung Heizöl / Pellets | heizoel / pellets                | Tank: Größe > 0 und Bestand ≥ 0, oder beides leer (später) |
//   | Heizung Fernwärme        | fernwaerme                       | eigener Liefervertrag                            |
//   | Heizung Wärmepumpe       | strom                            | keine eigene Art; Zähler über das Messkonzept    |
//   | Heizung Wärmezähler      | waerme                           | gemessene Wärme ohne Liefervertrag               |
//   | Heizung keine eigene     | –                                |                                                 |
//   | PV                       | pv_einspeisung, pv_erzeugung     |                                                 |
//   | Balkonkraftwerk          | pv_erzeugung (Haken `plug_in`)   | v3.14.0: kein Einspeisezähler; schließt PV aus  |
//   | Speicher, E-Auto         | – (E-Auto: strom)                | Rollen am Zähler, über das Messkonzept           |
//
//   Wärmepumpe wird bewusst nicht zur Heizwärme: Ein Zähler „Heizwärme“ hätte die Standardrolle (Verbrauch) und
//   zählte neben dem Strom der Wärmepumpe in die Summen (Lektion 88); die Wärmemenge (Rolle heat_pump_output)
//   richtet das Messkonzept ein.
//
//   Haushalt → `wohnverhaeltnis`: Miete → miete, Eigentumswohnung und Haus → eigentum.
//   Persona (`setup_persona`, Beispielhaushalt passend zu 2 und docsHelp): Miete → mieterin, Eigentumswohnung →
//   etw-fernwaerme, Haus → eigenheim-modern mit Wärmepumpe, PV, Speicher oder E-Auto, sonst eigenheim-klassisch.
//   Stufe (Vorschlag, änderbar): Wärmepumpe + PV + Speicher → Erfahren mit Hinweis auf Experte, Haus oder Home
//   Assistant als Weg → Erfahren, sonst Einsteiger. Beim Ergänzen bleibt die eingestellte Stufe vorgewählt; auf einem
//   Haus ohne Zähler (nach „Leer anfangen“) wie beim Erststart der Vorschlag.
//   Ausstattung (`setup_equipment`, v3.14.0 O5): Wärmepumpe, Speicher, E-Auto, PV, gespeichert mit dem Schluss; die
//   Liste „Erste Schritte“ empfiehlt damit das Messkonzept nach derselben Regel (lib/onboarding-steps.js).
//   Ergänzen: eingeschaltete Arten bleiben eingeschaltet, auch wenn die Antworten sie nicht nennen (eine zweite
//   Heizung, die alte Gasheizung nach dem Umbau); der Schluss nennt sie, der Server sichert es zu (HouseholdService).
//   „Womit?“ ist mit den Arten vorbelegt, die gewählt sind (gespeichertes `active_utilities`) oder, ohne gespeicherte
//   Wahl, Zähler haben (chosenUtilities); die Vorgabe Gas, Strom, Wasser allein belegt nichts vor (v3.14.0, Nacharbeit).
//
// v3.5.0 (N1022) — Sprache gilt im Assistenten sofort (lib/language.js), gespeichert mit dem Schluss; das Land über
// denselben Weg wie die Einstellungen (lib/region.js → POST /api/settings/country, nur bei einem Wechsel).
// =====================================================================

import { api } from '../api.js';
import { t, tp, getLocale, getLanguages, deviceLanguage, setDeviceLanguage } from '../lib/i18n.js';
import { escapeHtml as esc, parseDecimal, todayIso } from '../lib/format.js';
import { TANK_TOLERANCE, MIN_DAY, earlierInput, dayBefore } from '../lib/tank.js';   // v3.14.0 (Tor) — Bestand an einem früheren Tag
import { showFieldError } from '../lib/form.js';
import { openModal, pulseOnce } from './modal.js';
import { toastErr } from './toast.js';
import { getUtilities, getSettings, saveSettings, getCountries } from '../state.js';
import { LEVELS, LEVEL_ICONS, currentLevel, saveLevel, sessionRole, techChosen, techDefault, saveTech, inboxShown } from '../lib/levels.js';
import { DEMO, demoPersona, setDemoPersona, setDemoLanguage } from '../lib/demo-mode.js';
import { loadDemo } from '../lib/demo.js';
import { regionFacts, saveRegion } from '../lib/region.js';
import { switchLanguage } from '../lib/language.js';
import { openReadingSetup } from './reading-setup.js';   // v3.7.0 — „Auslesen einrichten“ als Dialog
import { docUrl } from '../lib/docs.js';   // v3.7.0 (Paket reifegrad) — Funktionstabelle nach Stufe
// v3.9.0 (Paket oberflaeche) — kleine Strichzeichnungen je Schritt und Haushalt (Zier, aria-hidden)
import { setupArt, personaArt, startArt, homeArt } from '../lib/illustrations.js';
import { icon, artIcon } from '../lib/icons.js';
import { rich } from '../lib/rich.js';   // v3.12.0 (M6) — Sätze mit fetter Kernaussage
import { householdImportOffered } from './household-import.js';   // v3.14.0 (Paket B3) — Umzug aus einer anderen App
import { demoName, RESUME_KEY } from './demo-leave.js';   // v3.14.0 (O2+O3) — Name des Beispielhaushalts wie im Banner
// v3.14.0 (O5) — eine Regel „Messkonzept empfohlen“ für Assistent und Liste „Erste Schritte“
import { conceptRecommended, EQUIPMENT } from '../lib/onboarding-steps.js';
import { ingressHost } from '../lib/ha-snippet.js';   // v3.14.0 (O6, D13) — läuft die Seite in der App für Home Assistant?
// v3.14.0 (O7) — Stationen, Schritte, Abzweige und Ziele aus der Karte (eine Quelle), Pfadleiste und ⓘ als Bausteine
import { STATIONS as MAP_STATIONS, STEPS as MAP_STEPS, MODES, stepsOf, stationsOf as mapStationsOf, stationNames, routesOf, ACTION_ICONS, mapText }
  from '../lib/onboarding-map.js';
import { pathStationsHtml, PATH_LABEL_KEY } from './path-bar.js';
import { infoToggle } from './info-toggle.js';
import { foldHtml } from '../lib/blocks.js';   // v3.15.0 (Feinschliff fs3, fs-F7) — der eine Aufklapper

/**
 * v3.9.0 — Bild neben die Frage eines Schritts: das erste `.setup__question`
 * (samt Einleitung im ersten Schritt) steht mit der Zeichnung in einer Zeile.
 * Ein Schritt ohne Zeichnung bleibt, wie er ist.
 */
export function withArt(step, html, lead = '') {
  const art = setupArt(step);
  const m = art ? html.match(/<h3 class="setup__question">[\s\S]*?<\/h3>/) : null;
  if (!m) return lead + html;
  return `<div class="setup__head"><div class="setup__art">${art}</div><div class="setup__lead">${lead}${m[0]}</div></div>`
    + html.slice(0, m.index) + html.slice(m.index + m[0].length);
}

/**
 * Beispielhaushalte: Katalogname, Symbol, die Verbrauchsarten, die der Haushalt mitbringt (so steht es in
 * demo-data/…, geprüft von tests/setup-wizard.test.mjs), und die Stufe, die zu ihm passt.
 * v3.14.0 (O2, Bruchstelle 6) — `utilities` sind die Arten des Haushalts selbst, nicht mehr ein Vorschlag für die
 * Häkchen: Der Haushalt setzt sie beim Laden, und die Wahl sagt das vorher.
 */
export const PERSONAS = [
  { id: 'mieterin',            key: 'tenant',       icon: 'block', utilities: ['strom', 'wasser', 'waerme'], level: 'beginner' },
  { id: 'etw-fernwaerme',      key: 'flat',         icon: 'stadt', utilities: ['strom', 'fernwaerme'], level: 'beginner' },
  // v3.15.0 (F1052, #100) — Wohnung zur Miete mit Balkonkraftwerk (Heizung über die Nebenkosten, kein eigener Zähler)
  { id: 'wohnung-balkonkraftwerk', key: 'balcony',  icon: 'stecker', utilities: ['strom', 'pv_erzeugung'], level: 'beginner' },
  { id: 'eigenheim-klassisch', key: 'houseClassic', icon: 'haushalt', utilities: ['gas', 'strom', 'wasser'], level: 'advanced' },
  { id: 'eigenheim-modern',    key: 'houseModern',  icon: 'sonne', utilities: ['strom', 'pv_einspeisung', 'pv_erzeugung', 'waerme'], level: 'advanced' },
  { id: 'showcase',            key: 'showcase',     icon: 'suche',
    utilities: ['gas', 'strom', 'wasser', 'fernwaerme', 'heizoel', 'pellets', 'pv_einspeisung', 'pv_erzeugung'], level: 'expert' },
];

/**
 * v3.14.0 — Beispielhaushalt → die Antworten auf „Womit heizt du?“ (HEATINGS), deren Heizung er zeigt; daraus der
 * Vorschlag (samplePersonaFor). Der Test prüft sie gegen die Daten des Haushalts (Art bzw. Zähler der Wärmepumpe).
 */
export const PERSONA_HEATING = {
  mieterin: ['waerme'],
  'etw-fernwaerme': ['fernwaerme'],
  'eigenheim-klassisch': ['gas'],
  'eigenheim-modern': ['heat_pump'],
  'wohnung-balkonkraftwerk': ['none'],   // v3.15.0 — Heizung über die Nebenkosten, keine eigene (kein Zähler)
  showcase: ['gas', 'heizoel', 'pellets', 'fernwaerme'],
};

const persona = (id) => PERSONAS.find(p => p.id === id) || null;

/** v3.14.0 (O2) — Antworten auf „Wie wohnst du?“ und das Wohnverhältnis dazu. */
export const HOMES = [
  { id: 'rent', tenancy: 'miete' },
  { id: 'flat', tenancy: 'eigentum' },
  { id: 'house', tenancy: 'eigentum' },
];

/** v3.14.0 (O2) — Heizung als eine Frage: Antwort → Verbrauchsart (null: keine eigene). */
export const HEATINGS = [
  { id: 'gas', utility: 'gas' },
  { id: 'heizoel', utility: 'heizoel' },
  { id: 'pellets', utility: 'pellets' },
  { id: 'fernwaerme', utility: 'fernwaerme' },
  { id: 'heat_pump', utility: 'strom' },
  { id: 'waerme', utility: 'waerme' },
  { id: 'none', utility: null },
];

/**
 * v3.14.0 — Antwort auf die Heizung → „Heizwärme kommt aus“ (Einstellung `waerme_energietraeger`, Haushalt → Gebäude;
 * CO₂ der Heizwärme, Heizstrom am Hauptzähler). Heizwärme vom Wärmezähler und „keine eigene“ sagen es nicht.
 */
export const HEAT_SOURCES = { gas: 'gas', heizoel: 'heizoel', pellets: 'pellets', fernwaerme: 'fernwaerme', heat_pump: 'strom' };

/**
 * v3.14.0 — Heizwärme vom Wärmezähler: Antworten der freiwilligen Unterfrage „Womit wird die Wärme erzeugt?“ (Antwort
 * `heatSource`, null = „Weiß ich nicht“, vorgewählt). Die Werte von „Heizwärme kommt aus“ ohne „keine Angabe“
 * (views/settings-fields.js, SettingsService); der Test hält beide Listen gleich.
 */
export const WAERME_SOURCES = ['gas', 'heizoel', 'pellets', 'fernwaerme', 'strom'];

/**
 * v3.14.0 (O2) — Was es außerdem gibt (PV legt zwei Arten an; Speicher und E-Auto sind Rollen am Zähler).
 * v3.14.0 — dazu das Balkonkraftwerk (#100): nur der Zähler der Erzeugung, mit dem Haken „Balkonkraftwerk“ am Zähler
 * (`plug_in`, wie im Dialog „Neuer Zähler“), kein Einspeisezähler. PV-Anlage und Balkonkraftwerk schließen sich aus.
 */
export const EXTRAS = ['pv', 'balcony', 'battery', 'ev'];

/** v3.14.0 — Bekommt der neue Zähler der PV-Erzeugung den Haken „Balkonkraftwerk“? Die PV-Anlage geht vor. */
export function plugInFor(a) {
  return !!a.balcony && !a.pv;
}

/**
 * v3.14.0 (O6, D8; O7) — die Stationen der Pfadleiste in dieser Reihenfolge und zu welcher Station ein Schritt gehört.
 * Seit O7 aus der Karte (lib/onboarding-map.js: STATIONS, STEPS), keine zweite Liste; Namen dort (`titleKey`,
 * Kurzname `labelKey`).
 */
export const STATIONS = MAP_STATIONS.map(s => s.id);
export const STEP_STATION = Object.fromEntries(Object.entries(MAP_STEPS).map(([step, v]) => [step, v.station]));

/**
 * v3.14.0 (O6, O7) — die Schritte je Weg aus der Karte (MODES, BRANCHES). `setup`: ein neues Haus; nach „Erst ansehen“
 * (`look: 'see'`) folgen die Wahl des Beispielhaushalts und die Stufe, nach „Sicherung dieser App“ endet der Weg bei
 * „Hast du schon Daten?“. `extend`: Ergänzen in einem eingerichteten Haus. `member`: Meine Einstellungen. `demo`:
 * Beispielhaushalt wählen; `demo-home`: in der öffentlichen Demo erst „Mein Zuhause“, dann der passende Haushalt.
 */
export const SETUP_STEPS = [...MODES.setup.steps];
export const EXTEND_STEPS = [...MODES.extend.steps];
export const MEMBER_STEPS = [...MODES.member.steps];
export const DEMO_STEPS = [...MODES.demo.steps];
export const DEMO_HOME_STEPS = [...MODES['demo-home'].steps];

/**
 * Die Schritte eines Wegs mit den Antworten, die ihn verzweigen. `true`/`false` wie bis v3.13 (Demo oder Installation).
 * @param {'setup'|'extend'|'member'|'demo'|'demo-home'|boolean} [path]
 * @param {object} [a] Antworten (look, source)
 */
export function setupSteps(path = DEMO ? 'demo' : 'setup', a = {}) {
  return stepsOf(path === true ? 'demo' : path, a);
}

/** Die Stationen eines Wegs (für die Pfadleiste), in der Reihenfolge der Karte. */
export function stationsOf(steps) {
  return mapStationsOf(steps);
}

/** v3.14.0 (O6, O7) — Wie kommen neue Werte dazu (laufend)? Antwort → Ziel nach dem Schluss (Karte, U-D). */
export const VALUE_WAYS = routesOf('values');
/** v3.14.0 (O6, O7) — Hast du schon Daten (einmalig)? Antwort → Ziel; die Sicherung endet dort, ohne zu speichern. */
export const SOURCE_TARGETS = routesOf('source');

/**
 * v3.14.0 (O2+O3, O6) — Antworten als Einstellungen (SettingsService::SETUP_WAYS, ::SETUP_SOURCES); die Liste „Erste
 * Schritte“ hebt damit die Punkte des Wegs hervor (lib/onboarding-steps.js). „Leer anfangen“ wählt keinen Weg.
 */
export const WAY_SETTINGS = { hand: 'hand', ha: 'homeassistant', docs: 'docs', later: 'later' };
export const SOURCE_SETTINGS = { none: 'none', move: 'move', docs: 'docs' };

/**
 * v3.14.0 — Namen im Satz unter „Wie kommen neue Werte dazu?“, wie die Liste sie zeigt: die Liste, ihre Gruppe „Wege für
 * deine Werte“ (dort stehen Posteingang und Home Assistant des gewählten Wegs) und die Markierung „empfohlen“. Dieselben
 * Schlüssel nennt die Karte (lib/onboarding-map.js, STEPS.values).
 */
export const valuesEffectParams = () => ({ list: t('help.setup.title'), group: t('onboarding.group.ways.title'), tag: t('onboarding.recommended') });

/** Laufender Weg → Einstellung (`setup_way`); ohne Antwort „von Hand“. */
export function wayFor(flow) {
  return WAY_SETTINGS[flow] || WAY_SETTINGS.hand;
}

/** Einmaliger Weg → Einstellung (`setup_source`); der Umzug zählt nur, wo er angeboten wird. */
export function sourceFor(source, moveOffered = true) {
  if (source === 'move' && !moveOffered) return SOURCE_SETTINGS.none;
  return SOURCE_SETTINGS[source] || null;
}

/** Einstellung → Antwort „Wie kommen neue Werte dazu?“ (erneuter Lauf); ohne gespeicherten Weg „von Hand“. */
export function flowFromSetting(setting) {
  return Object.keys(WAY_SETTINGS).find(k => WAY_SETTINGS[k] === setting) || 'hand';
}

/** Einstellung → Antwort „Hast du schon Daten?“; der Umzug nur, wo er angeboten wird. */
export function sourceFromSetting(setting, moveOffered = true) {
  const v = Object.keys(SOURCE_SETTINGS).find(k => SOURCE_SETTINGS[k] === setting) || null;
  return v === 'move' && !moveOffered ? 'none' : v;
}

/** v3.14.0 (O6, D13) — läuft die Seite in der App für Home Assistant (Ingress)? */
export const inHomeAssistant = () => !!ingressHost();

/**
 * Leere Antworten beim Erststart: Strom vorgewählt, alles andere offen; in der App für Home Assistant laufend „Home
 * Assistant“ vorbelegt (D13), sonst „von Hand“.
 */
export function freshAnswers({ ha = false } = {}) {
  return { home: null, power: true, water: false, heating: null, heatSource: null, pv: false, balcony: false, battery: false, ev: false, tanks: {},
    look: null, source: null, flow: ha ? 'ha' : 'hand' };
}

/**
 * Braucht die Antwort Strom (Wärmepumpe, PV, E-Auto)? Dann ist Strom an und lässt sich nicht abwählen.
 * v3.14.0 — auch das Balkonkraftwerk: Sein Eigenverbrauch spart Strom zum Preis des Stromvertrags, seine Wirkung misst
 * die Zäsur am Stromzähler.
 */
export function powerRequired(a) {
  return a.heating === 'heat_pump' || !!a.pv || !!a.balcony || !!a.ev;
}

/**
 * Antworten → Verbrauchsarten (ohne Reihenfolge; die setzt saveUtilities nach der SSOT).
 * @returns {string[]}
 */
export function utilitiesFor(a) {
  const out = new Set();
  if (a.power || powerRequired(a)) out.add('strom');
  if (a.water) out.add('wasser');
  const h = HEATINGS.find(x => x.id === a.heating);
  if (h?.utility) out.add(h.utility);
  if (a.pv) { out.add('pv_einspeisung'); out.add('pv_erzeugung'); }
  else if (a.balcony) out.add('pv_erzeugung');   // v3.14.0 — Balkonkraftwerk: kein Einspeisezähler
  return [...out];
}

/** Antworten → Persona (`setup_persona`, der passende Beispielhaushalt), null ohne Antwort auf „Wie wohnst du?“. */
export function personaFor(a) {
  if (a.home === 'rent') return 'mieterin';
  if (a.home === 'flat') return 'etw-fernwaerme';
  if (a.home === 'house') return (a.heating === 'heat_pump' || a.pv || a.battery || a.ev) ? 'eigenheim-modern' : 'eigenheim-klassisch';
  return null;
}

/**
 * v3.14.0 — Welcher Beispielhaushalt zu den Antworten passt (Satz in „Ansehen oder einrichten“, Vorwahl und Markierung bei
 * der Wahl, „Passend zu meinem Zuhause“ der Demo): der zur Wohnform (personaFor), wenn er die gewählte Heizung zeigt;
 * sonst das Schaufenster, wenn es sie hat (Heizöl, Pellets mit Tank, Fernwärme, Gas neben PV), sonst der erste
 * mit dieser Heizung (Heizwärme, Wärmepumpe). Ohne eigene Heizung bleibt es bei der Wohnform. `setup_persona` bleibt
 * personaFor (Wohnform; daraus liest „Neu einrichten“ die Antwort auf „Wie wohnst du?“).
 */
export function samplePersonaFor(a) {
  const p = personaFor(a);
  // v3.15.0 (F1052, #100) — Wohnung (Miete oder Eigentum) mit Balkonkraftwerk: der Haushalt mit Balkonkraftwerk, gleich
  // welche Heizung (er zeigt keine; das Balkonkraftwerk unterscheidet die Wohnung). Eine PV-Anlage geht vor (plugInFor).
  if ((a.home === 'rent' || a.home === 'flat') && plugInFor(a)) return 'wohnung-balkonkraftwerk';
  if (!p || !a.heating || a.heating === 'none') return p;
  const shows = (id) => (PERSONA_HEATING[id] || []).includes(a.heating);
  if (shows(p)) return p;
  return shows('showcase') ? 'showcase' : (PERSONAS.find(x => shows(x.id))?.id || p);
}

/**
 * v3.14.0 — Trifft der Vorschlag die Antworten nur zum Teil? Wahr, wenn kein Beispielhaushalt Wohnform und Heizung zugleich
 * zeigt und der Vorschlag deshalb eine andere Wohnform hat (Miete oder Wohnung mit Wärmepumpe → Haus mit Wärmepumpe, Wohnung
 * oder Haus mit Heizwärme → Zur Miete). Das Schaufenster nennt keine Wohnform und passt. Dann sagt der Satz
 * „kommt deinen Antworten am nächsten“ statt „passt zu deinen Antworten“ (Station 3 und Markierung bei der Wahl).
 */
export function sampleIsClosest(a) {
  const s = samplePersonaFor(a);
  return !!s && s !== personaFor(a) && s !== 'showcase';
}

/**
 * v3.14.0 — Antwort auf die Heizung → „Heizwärme kommt aus“ (`waerme_energietraeger`), null: sagt es nicht. Bei Heizwärme
 * vom Wärmezähler die Antwort der Unterfrage (WAERME_SOURCES), „Weiß ich nicht“ sagt nichts.
 */
export function heatSourceFor(a) {
  if (a.heating === 'waerme') return WAERME_SOURCES.includes(a.heatSource) ? a.heatSource : null;
  return HEAT_SOURCES[a.heating] || null;
}

/**
 * v3.14.0 — was „Einrichten“ bzw. „Übernehmen“ unter „Heizwärme kommt aus“ einträgt (null: nichts). Eine Regel für den
 * Schluss (finishSetup) und die Zeile in „Fertig“ (summaryHtml): die Heizung nur beim Einrichten (beim Ergänzen ist sie aus
 * den Arten vorbelegt, nicht beantwortet), die Quelle der Heizwärme (Unterfrage) auch beim Ergänzen; nie über eine Angabe,
 * die dort schon steht.
 * @param {{path: string, answers: object}} state
 * @param {object} [settings]
 * @returns {string|null}
 */
export function heatSourceWritten(state, settings = {}) {
  const a = state.answers;
  const heatSource = state.path === 'setup' || a.heating === 'waerme' ? heatSourceFor(a) : null;
  return heatSource && !settings.waerme_energietraeger ? heatSource : null;
}

/**
 * v3.14.0 — Antwort auf „Wie wohnst du?“ → Gebäudetyp (`gebaeudetyp`, Haushalt → Gebäude; Vergleich mit dem Stromspiegel
 * Wohnung oder Haus, Kennwerte): Eigentumswohnung → Wohnung, eigenes Haus → Ein-/Zweifamilienhaus. „Zur Miete“ sagt nicht,
 * ob Wohnung oder Haus: kein Gebäudetyp (null).
 * @returns {'whg'|'efh'|null}
 */
export function buildingTypeFor(a) {
  return a.home === 'flat' ? 'whg' : a.home === 'house' ? 'efh' : null;
}

/**
 * v3.14.0 (O5) — Antworten → Ausstattung (`setup_equipment`, Reihenfolge wie EQUIPMENT): Wärmepumpe als Heizung,
 * Speicher, E-Auto, PV. Der Assistent speichert sie, damit die Liste „Erste Schritte“ dasselbe weiß wie er, auch zur
 * Miete und in der Wohnung (dort sagt die Persona nichts über die Ausstattung).
 * @returns {string[]}
 */
export function equipmentFor(a) {
  const on = { heat_pump: a.heating === 'heat_pump', battery: !!a.battery, ev: !!a.ev, pv: !!a.pv };
  return EQUIPMENT.filter(e => on[e]);
}

/** Antworten → Wohnverhältnis (`miete` | `eigentum`), null ohne Antwort. */
export function tenancyFor(a) {
  return HOMES.find(h => h.id === a.home)?.tenancy || null;
}

/**
 * Antworten → vorgeschlagene Stufe (aus 2 und 4). Wärmepumpe mit PV und Speicher: Erfahren mit Hinweis auf Experte;
 * Haus: Erfahren; sonst Einsteiger. v3.15.0 (#104, L-A3 F9) — der Weg Home Assistant schlägt keine Stufe mehr vor (bis
 * v3.14 „Erfahren“), er schaltet „Technik und Anbindungen zeigen“ ein (`techNow`, `saveTechChoice`).
 * @returns {{level: string, expertHint: boolean}}
 */
export function suggestLevel(a) {
  if (a.heating === 'heat_pump' && a.pv && a.battery) return { level: 'advanced', expertHint: true };
  return { level: a.home === 'house' ? 'advanced' : 'beginner', expertHint: false };
}

/**
 * Welche Lieferarten einen Tank bekommen können: gewählt, ohne Zähler. Nur Verwalter legen an.
 * @param {object} a  Antworten
 * @param {Set<string>} withMeters  Arten, die schon Zähler haben
 */
export function tanksNeeded(a, withMeters = new Set(), isAdmin = true) {
  if (!isAdmin) return [];
  const h = HEATINGS.find(x => x.id === a.heating);
  return h && (h.utility === 'heizoel' || h.utility === 'pellets') && !withMeters.has(h.utility) ? [h.utility] : [];
}

/** v3.14.0 — so weit darf ein Bestand über der Größe liegen (Ablesegenauigkeit), wie MeterService::TANK_TOLERANCE */
export { TANK_TOLERANCE };

/**
 * Prüft die Angaben eines Tanks wie der Server (HouseholdService::setup): Größe > 0, Anfangsbestand ≥ 0.
 * v3.14.0 (O6, E1) — beide leer heißt „später“ (`later`): Kein Tank, die Liste „Erste Schritte“ führt hin.
 * v3.14.0 — Bestand über der Größe (vertauschte Felder) ist `initial_above`, am Feld „Bestand“; wie bei Peilständen gelten
 * 2 % darüber als Ablesegenauigkeit (TANK_TOLERANCE, MeterService::stockAboveCapacity).
 * v3.14.0 (Tor) — dazu freiwillig der Bestand an einem früheren Tag (`earlierStock`, `earlierDate`; lib/tank.js
 * earlierInput, wie HouseholdService::earlierOf). Mit ihm ist der Tank nicht „für später“.
 * @param {object} raw
 * @param {string} [today]  Tag des Servers (household_state.today), sonst des Geräts
 * @returns {{capacity: number|null, initial: number|null, earlier: {date: string, stock: number}|null, missing: string[], later: boolean}}
 */
export function tankInput(raw = {}, today = todayIso()) {
  const blank = (v) => v === undefined || v === null || String(v).trim() === '';
  const early = !blank(raw.earlierStock) || !blank(raw.earlierDate);
  if (early && blank(raw.capacity) && blank(raw.initial)) return { capacity: null, initial: null, earlier: null, missing: ['capacity', 'initial'], later: false };
  if (blank(raw.capacity) && blank(raw.initial)) return { capacity: null, initial: null, missing: [], later: true };
  const capacity = parseDecimal(raw.capacity);
  const initial = parseDecimal(raw.initial);
  const missing = [];
  if (capacity === null || capacity <= 0) missing.push('capacity');
  if (initial === null || initial < 0) missing.push('initial');
  if (!missing.length && initial > capacity * TANK_TOLERANCE) missing.push('initial_above');
  const { earlier, code } = earlierInput({ stock: raw.earlierStock, date: raw.earlierDate }, { capacity, today });
  if (code) missing.push(code);
  return { capacity, initial, earlier, missing, later: false };
}

/**
 * v3.14.0 — Feld eines Fehlercodes am Tank (`initial_above` steht am Bestand) und sein Satz. v3.14.0 (Tor) — die Fehler
 * des früheren Bestands stehen an seinen Feldern (`earlier_not_before` am Tag, `earlier_above` am Bestand).
 */
const TANK_FIELDS = { initial_above: 'initial', earlier_not_before: 'earlierDate', earlier_above: 'earlierStock' };
const EARLIER_MESSAGES = { earlier_not_before: 'setup.tank.earlierNotBefore', earlier_above: 'setup.tank.earlierAbove' };
const tankField = (code) => TANK_FIELDS[code] || code;
const tankMessageKey = (code) => EARLIER_MESSAGES[code] || (code === 'initial_above' ? 'setup.tank.initialAbove' : `setup.tank.${code}Missing`);

/**
 * v3.14.0 — Arten, für die der Schluss einen Zähler anlegt: gewählt und noch ohne Zähler. Dieselbe Liste für „Am Schluss
 * legen wir an“ (Station „Mein Zuhause“) und „n neue Zähler“ (Fertig, dort ohne die Tanks für später).
 * @param {string[]} chosen  utilitiesFor(Antworten)
 * @param {Set<string>} withMeters  Arten, die schon Zähler haben
 */
export function newMeterUtilities(chosen, withMeters = new Set()) {
  return chosen.filter(u => !withMeters.has(u));
}

/**
 * v3.14.0 — Was der Knopf „Weiter: …“ nennt: beginnt mit dem nächsten Schritt eine neue Station, ihren Namen wie die
 * Pfadleiste und die Zeile darüber („Weiter: Mein Zuhause“, Langname aus der Karte); innerhalb einer Station den nächsten
 * Schritt („Weiter: Womit?“).
 * @returns {string} Katalogschlüssel
 */
export function nextNameKey(path, steps, i) {
  const now = STEP_STATION[steps[i]];
  const then = STEP_STATION[steps[i + 1]];
  return then && then !== now ? stationNames(path, then).titleKey : `setup.step.${steps[i + 1]}`;
}

/**
 * v3.14.0 (Onboarding, Nacharbeit) — Arten, die als gewählt gelten: die gespeicherte Wahl (`active_utilities`, seit
 * O6 vom Server aufgelöst, leer = keine); ohne gespeicherte Wahl (nur die Vorgabe Gas, Strom, Wasser, `default_keys`
 * von GET /api/settings) die Arten, die Zähler haben. So belegt „Weiter mit deinen Daten“ „Womit?“ nicht mit einer
 * Vorgabe vor, die nie jemand gewählt hat (etwa wenn Home Assistant den ersten Zähler angelegt hat).
 * @param {object} settings
 * @param {Set<string>} withMeters  Arten, die schon Zähler haben
 * @param {string[]} [all]          alle Arten (für die Reihenfolge und ohne Liste)
 * @returns {string[]}
 */
export function chosenUtilities(settings = {}, withMeters = new Set(), all = []) {
  if (Array.isArray(settings.default_keys) && settings.default_keys.includes('active_utilities')) {
    return all.length ? all.filter(u => withMeters.has(u)) : [...withMeters];
  }
  return Array.isArray(settings.active_utilities) ? settings.active_utilities : all;
}

/**
 * Ergänzen: eingeschaltete Arten, die die Antworten nicht nennen, bleiben eingeschaltet (v3.14.0 O6: alle, nicht nur
 * die mit Zählern; der Server hält die mit Zählern ohnehin, HouseholdService::setup).
 * @param {string[]} active     eingeschaltete Arten (chosenUtilities)
 * @param {Set<string>} withMeters  (bleibt für bestehende Aufrufer; zählt nicht mehr)
 * @param {string[]} chosen     utilitiesFor(Antworten)
 */
export function keptUtilities(active, withMeters, chosen) {
  return (Array.isArray(active) ? active : []).filter(u => !chosen.includes(u));
}

/**
 * Antworten, die zum Haushalt passen (Ergänzen): aus den Einstellungen, den Arten und den Rollen der Zähler.
 * v3.14.0 (Nacharbeit) — die Arten aus chosenUtilities: ohne gespeicherte Wahl nur die mit Zählern, und dann bleibt die
 * Heizung offen, bis jemand antwortet (sonst stünde „keine eigene“ da, ohne dass es jemand gesagt hat).
 * v3.14.0 — `plugIn`: ein Zähler der PV-Erzeugung trägt den Haken „Balkonkraftwerk“. Ohne Einspeisung ist dann das
 * Balkonkraftwerk vorgewählt, nicht die PV-Anlage (sonst legte „Übernehmen“ still einen Einspeisezähler an); ein
 * Erzeugungszähler ohne Haken bleibt eine PV-Anlage wie bisher.
 * @param {object} settings
 * @param {{roles?: Set<string>, all?: string[], moveOffered?: boolean, withMeters?: Set<string>, ha?: boolean, plugIn?: boolean}} [house]
 */
export function answersFromHousehold(settings = {}, { roles = new Set(), all = [], moveOffered = true, withMeters = new Set(), ha = false, plugIn = false } = {}) {
  const list = chosenUtilities(settings, withMeters, all);
  const explicit = !(Array.isArray(settings.default_keys) && settings.default_keys.includes('active_utilities'));
  const on = new Set(list);
  const p = settings.setup_persona;
  const home = settings.wohnverhaeltnis === 'miete' || p === 'mieterin' ? 'rent'
    : p === 'etw-fernwaerme' ? 'flat'
    : (p === 'eigenheim-klassisch' || p === 'eigenheim-modern') ? 'house' : null;
  // v3.14.0 (O5) — die gespeicherte Ausstattung bleibt vorgewählt (sonst nähme „Übernehmen“ sie still zurück)
  const eq = new Set(Array.isArray(settings.setup_equipment) ? settings.setup_equipment : []);
  const heatPump = roles.has('heat_pump') || roles.has('heat_pump_output') || eq.has('heat_pump');
  // Heizwärme einer Wärmepumpe (Rolle heat_pump_output) ist keine eigene Heizung
  let heating = ['gas', 'heizoel', 'pellets', 'fernwaerme'].find(u => on.has(u))
    || (heatPump ? 'heat_pump' : (on.has('waerme') ? 'waerme' : null));
  if (!heating && list.length && explicit) heating = 'none';
  const balcony = !!plugIn && on.has('pv_erzeugung') && !on.has('pv_einspeisung');
  return {
    // v3.14.0 — Quelle der Heizwärme: die Unterfrage erscheint nur, solange „Heizwärme kommt aus“ leer ist
    home, power: on.has('strom'), water: on.has('wasser'), heating, heatSource: null,
    pv: on.has('pv_einspeisung') || (on.has('pv_erzeugung') && !balcony), balcony,
    battery: roles.has('battery_charge') || roles.has('battery_discharge') || eq.has('battery'),
    ev: roles.has('ev_charger') || eq.has('ev'),
    // v3.14.0 (O2+O3, O6) — die zuletzt gewählten Wege bleiben vorgewählt (sonst stünde nach „Übernehmen“ still „von
    // Hand“); ohne gespeicherten Weg in der App für Home Assistant Home Assistant
    tanks: {}, look: null, source: sourceFromSetting(settings.setup_source, moveOffered),
    flow: settings.setup_way ? flowFromSetting(settings.setup_way) : (ha ? 'ha' : 'hand'),
  };
}

/**
 * v3.7.0 (Haushalt aus Dokumenten) — welche Dokumente beim Weg „Aus
 * Dokumenten“ helfen, je Haushalt: zur Miete die letzte Jahresrechnung und die
 * Vertragsbestätigung; sonst je Energieträger Jahresrechnung, Bestätigung und
 * Preisänderungen; mit Einspeisung der Vertrag bzw. die Abrechnung des
 * Netzbetreibers; mit Wärmepumpe oder Wallbox die Bestätigung des Sondertarifs.
 * v3.14.0 (O2) — mit den Antworten (`answers`) zählen Wärmepumpe und E-Auto selbst, nicht der Haushalt.
 * @returns {string[]} Katalogschlüssel
 */
export function docsHelp(personaId, utilities = [], answers = null) {
  const keys = [personaId === 'mieterin' ? 'tenant' : 'house'];
  if (utilities.includes('pv_einspeisung')) keys.push('pv');
  if (answers ? (answers.heating === 'heat_pump' || answers.ev) : personaId === 'eigenheim-modern') keys.push('heatPump');
  return keys.map(k => `setup.values.docsHelp.${k}`);
}

/**
 * v3.9.0 (F1032) — Empfiehlt der Haushalt das Messkonzept: Strom mit PV (Einspeisung oder Erzeugung), Wärmepumpe,
 * Speicher oder E-Auto. v3.14.0 (O2) — kein Schritt des Assistenten mehr, sondern ein Punkt der Liste „Erste
 * Schritte“ (O3). v3.14.0 (O5) — die Regel selbst steht in lib/onboarding-steps.js (conceptRecommended); der
 * Assistent und die Liste rufen dieselbe Funktion, der Assistent mit der Ausstattung aus seinen Antworten.
 * v3.14.0 — mit dem Balkonkraftwerk (plugInFor) wie die Liste mit dem Haken am Zähler: allein nicht empfohlen.
 * @param {string[]} utilities
 * @param {string|object|null} [answersOrPersona]  Antworten des Assistenten oder (wie bis v3.13) die Persona
 */
export function conceptStepFor(utilities = [], answersOrPersona = null) {
  const a = answersOrPersona;
  return a && typeof a === 'object'
    ? conceptRecommended({ utilities, equipment: equipmentFor(a), plugIn: plugInFor(a) })
    : conceptRecommended({ utilities, persona: a });
}

// ── v3.14.0 (O6, E2) — Entwurf nur auf diesem Gerät ────────────────────────
/** Schlüssel des Entwurfs im Browser („Später weitermachen“). */
export const DRAFT_KEY = 'et-setup-draft';

/** Der gemerkte Entwurf oder null (unlesbar, anderer Aufbau, kein Speicher). */
export function readDraft() {
  try {
    const d = JSON.parse(localStorage.getItem(DRAFT_KEY) || 'null');
    return d && d.v === 1 && typeof d.step === 'string' && d.answers && typeof d.answers === 'object' ? d : null;
  } catch { return null; }
}

/** Entwurf merken; ohne Speicher (privates Fenster) bleibt nichts, der Assistent geht trotzdem zu. */
export function saveDraft(draft) {
  try { localStorage.setItem(DRAFT_KEY, JSON.stringify({ v: 1, saved_at: new Date().toISOString(), ...draft })); return true; }
  catch { return false; }
}

export function clearDraft() {
  try { localStorage.removeItem(DRAFT_KEY); } catch { /* nichts gemerkt */ }
}

/**
 * Passt ein Entwurf zu diesem Haus? Nur im Zustand, in dem er entstand (`state`), und auf demselben Weg; ein Entwurf
 * aus „Erst ansehen“ (`after: 'demo'`) gilt wieder, sobald das Haus nach dem Verlassen neu ist.
 */
export function draftFits(draft, { state, path }) {
  if (!draft) return false;
  if (draft.path !== path) return false;
  return draft.state === state || (draft.after === 'demo' && state === 'new');
}

/** v3.6.0 — Einstellungen der Installation ändert nur, wer verwaltet (wie „Beispielhaushalt ansehen“). */
const canAdmin = () => sessionRole() === 'admin';

/**
 * v3.14.0 (O7, D7) — Knopf mit Grafik und Text. Kein Leerraum dazwischen (der Knopf hält Abstand, .btn ist
 * inline-flex): Der Text des Knopfs bleibt genau sein Name.
 */
export function setButton(btn, glyph, text, { after = false } = {}) {
  if (!btn) return;
  const g = icon(glyph, { size: 16 });
  btn.innerHTML = after ? `<span>${esc(text)}</span>${g}` : `${g}<span>${esc(text)}</span>`;
}

/** v3.14.0 (O2) — Zum Ziel; steht die Adresse schon da, zeichnet der Router die Seite neu (kein hashchange). */
function go(href) {
  const norm = (h) => (!h || h === '#' || h === '#/') ? '#/' : h;
  if (norm(location.hash) === norm(href)) window.dispatchEvent(new Event('hashchange'));
  else location.hash = href;
}

/**
 * v3.14.0 (O2) — Wie es im Haus aussieht: leer oder mit Daten (wie viele Zähler, Ablesungen, Lieferungen, Verträge),
 * welche Arten Zähler haben, welche Rollen die Zähler tragen, ob ein Beispielhaushalt markiert ist.
 * v3.14.0 (O6) — dazu der Zustand des Hauses (household_state, frisch vom Server).
 */
async function readHouse() {
  // Rollen der Zähler aus der Sammelabfrage der Zähler (wenige Millisekunden). Bis zur Messung am 28.11. kamen sie aus
  // GET /api/summary, das mit zehn Jahren Tageswerten 1,7 bis 2,7 s brauchte, bevor „Neu einrichten“ erschien.
  const [status, diag, overview, fresh] = await Promise.all([api.demoStatus().catch(() => null), api.diagnostics().catch(() => null),
    api.metersOverview().catch(() => null), api.settings().catch(() => null)]);
  const counts = { meters: 0, readings: 0, deliveries: 0, contracts: 0 };
  const withMeters = new Set();
  for (const [key, u] of Object.entries(diag?.utilities || {})) {
    for (const k of Object.keys(counts)) counts[k] += Number(u?.[k]) || 0;
    if (Number(u?.meters) > 0) withMeters.add(key);
  }
  const empty = status ? !!status.is_empty : Object.values(counts).every(n => n === 0);
  const roles = new Set();
  for (const u of overview?.utilities || []) for (const m of u?.meters || []) if (m?.role) roles.add(m.role);
  // v3.14.0 — ein Zähler der PV-Erzeugung mit dem Haken „Balkonkraftwerk“ (für „Neu einrichten“: Balkonkraftwerk vorgewählt)
  const plugIn = (overview?.utilities || []).some(u => u?.utility === 'pv_erzeugung'
    && (u.meters || []).some(m => m?.plug_in === true && m.active !== false));
  // v3.14.0 (O2+O3) — welche Beispielhaushalte der Server mitbringt (GET /api/demo/status `personas`); ohne Antwort alle
  const personas = Array.isArray(status?.personas) && status.personas.length ? status.personas : null;
  // v3.14.0 (O6) — ohne Zustand vom Server (älterer Stand): neu, solange das Haus leer ist
  const hs = fresh?.household_state || null;
  return { empty, marker: status?.household || null, counts, withMeters, roles, plugIn, personas, settings: fresh,
    state: hs?.state || (empty ? 'new' : 'setup'), connections: Array.isArray(hs?.connections) ? hs.connections : [] };
}

/** v3.14.0 (O2+O3) — die Beispielhaushalte zur Wahl: alle oder die, die der Server hat (Reihenfolge wie PERSONAS). */
export function offeredPersonas(serverPersonas = null) {
  return Array.isArray(serverPersonas) && serverPersonas.length ? PERSONAS.filter(p => serverPersonas.includes(p.id)) : [...PERSONAS];
}

/** v3.14.0 (O2) — „3 Zähler, 120 Ablesungen“: nur, was es gibt. */
export function countsText(counts = {}) {
  const parts = ['meters', 'readings', 'deliveries', 'contracts']
    .filter(k => Number(counts[k]) > 0).map(k => tp(`start.existing.count.${k}`, Number(counts[k])));
  return parts.join(', ');
}

/**
 * v3.14.0 (O6) — Welcher Weg öffnet: Mitglieder „Meine Einstellungen“, in der Demo die Wahl des Beispielhaushalts,
 * ein neues Haus der ganze Assistent, sonst Ergänzen (nach dem Bildschirm „Du hast schon Daten“). Ein eingerichtetes Haus
 * ganz ohne Daten (nach „Leer anfangen“) bekommt ebenfalls den ganzen Assistenten: Es gibt nichts zu ergänzen, und
 * „Hast du schon Daten?“ ist dort noch eine Frage.
 * @param {string} state  household_state.state
 * @param {{admin?: boolean, demo?: boolean, empty?: boolean}} [o]  empty: keine Daten im Haus (DemoService::isEmpty)
 */
export function pathFor(state, { admin = true, demo = DEMO, empty = false } = {}) {
  if (demo) return 'demo';
  if (!admin) return 'member';
  return state === 'new' || (empty && state !== 'demo') ? 'setup' : 'extend';
}

/**
 * @param {{session?: object|null, firstRun?: boolean, start?: 'demo'|null, resume?: boolean}} [opts]
 *        start: 'demo' öffnet gleich die Wahl des Beispielhaushalts (Zurück führt zum Startbildschirm);
 *        resume: einen passenden Entwurf ohne Rückfrage fortsetzen („Jetzt mein Haus einrichten“)
 * @returns {Promise<void>}
 */
export async function openSetupWizard({ session = null, firstRun = false, start: startAt = null, resume = false } = {}) {
  let [utilities, settings, countries] = await Promise.all([
    getUtilities().catch(() => []), getSettings().catch(() => ({})), getCountries().catch(() => []),
  ]);
  // v3.5.1 — Blieb die Länderliste beim ersten Öffnen leer (Abruf gescheitert),
  // bot der Assistent nur das aktuelle Land an, die Einstellungen später alle.
  // Einmal direkt nachladen statt ein Feld mit einer einzigen Wahl zu zeigen.
  if (!countries.length && !DEMO) countries = await api.countries().catch(() => []);
  // v3.7.0 (Haushalt aus Dokumenten) — ist das Auslesen eingerichtet? Sonst bietet „Aus Dokumenten“ den Dialog „Auslesen einrichten“
  let reader = DEMO ? null : await api.inbox().then(d => d?.provider || null).catch(() => null);
  // v3.14.0 (O2, O6) — leer oder mit Daten, und der Zustand des Hauses; die Demo hat kein Haus auf einem Server
  const house = DEMO
    ? { empty: true, marker: null, counts: {}, withMeters: new Set(), roles: new Set(), personas: null, state: 'new', connections: [] }
    : await readHouse();
  if (house.settings) settings = { ...settings, ...house.settings };
  const isAdmin = canAdmin();
  const ha = !DEMO && inHomeAssistant();
  const allKeys = utilities.map(u => u.key);
  const basePath = pathFor(house.state, { admin: isAdmin, empty: house.empty && !house.marker });
  // Was gilt, wenn der Assistent öffnet — Vergleich für „nur Abweichungen“ und fürs Zurücknehmen
  const start = { language: getLocale(), country: settings.country || 'DE' };
  const state = {
    // `start`: Startbildschirm der Demo; `existing`: „Du hast schon Daten“ (Ergänzen); sonst gleich die Schritte
    screen: DEMO ? 'start' : basePath === 'extend' ? 'existing' : 'steps',
    path: basePath,
    step: 0,
    language: start.language,
    country: start.country,
    answers: basePath === 'setup' || DEMO || firstRun ? freshAnswers({ ha })
      : answersFromHousehold(settings, { roles: house.roles, all: allKeys, moveOffered: householdImportOffered(), withMeters: house.withMeters, ha,
        plugIn: !!house.plugIn }),
    // Stufe: beim Erststart der Vorschlag aus den Antworten (null = noch nicht gewählt), sonst die eingestellte.
    // v3.14.0 (Nacharbeit) — auf einem Haus ohne Zähler (nach „Leer anfangen“, nach „Ganz leer“) ebenfalls der Vorschlag:
    // die Stufe von dort hat niemand für dieses Haus gewählt (die öffentliche Demo hat kein Haus und bleibt, wie sie war)
    level: firstRun || basePath === 'setup' || (!DEMO && basePath === 'extend' && house.withMeters.size === 0) ? null : currentLevel(),
    // v3.15.0 (#104) — „Technik und Anbindungen zeigen“: null, bis jemand den Haken ändert (dann wird gespeichert)
    tech: null,
    // v3.14.0 — „Anderer Beispielhaushalt“ (start: 'demo'): der geladene ist nicht das Ziel, nichts vorgewählt
    persona: DEMO && startAt !== 'demo' ? (demoPersona(true) || null) : null,
    // v3.6.0 — Hinweis auf neue Versionen: bei der Einrichtung vorgeschlagen (sichtbar,
    // abwählbar); beim erneuten Öffnen die aktuelle Einstellung
    // v3.14.0 — beim Einrichten vorgeschlagen nur, solange ihn niemand gespeichert hat (`suggested_keys` vom Server): Nach
    // „Ganz leer“ beginnt der Assistent wie beim ersten Start, der behaltene Wert gilt aber weiter (ein älterer Server ohne
    // die Liste: wie bisher)
    updateCheck: (firstRun || basePath === 'setup')
      && !(Array.isArray(settings.suggested_keys) && !settings.suggested_keys.includes('update_check')) ? true : !!settings.update_check,
    tankErrors: null,
    // v3.14.0 (Tor) — der Tag des Servers (household_state.today) für den Bestand an einem früheren Tag, sonst des Geräts
    today: (typeof settings?.household_state?.today === 'string' && settings.household_state.today) || todayIso(),
    way: null,
    // v3.14.0 (O6, E2) — ein passender Entwurf dieses Geräts (Rückfrage „Weitermachen bei Schritt n?“)
    draft: null,
    // v3.14.0 (O6) — Ergänzen: was bleibt (Personen, Termine), nachgeladen beim Öffnen des Wegs
    keep: null,
  };
  if (startAt === 'demo' && (DEMO || isAdmin)) { state.screen = 'steps'; state.path = 'demo'; }
  const draft = readDraft();
  if (!DEMO && state.path !== 'demo' && draftFits(draft, { state: house.state, path: state.path })) state.draft = draft;
  // ein Entwurf eines anderen Stands des Hauses gilt nicht mehr; der aus „Erst ansehen“ wartet, solange der Beispielhaushalt geladen ist
  else if (draft && !DEMO && state.path !== 'demo' && state.path !== 'member' && !(draft.after === 'demo' && house.state === 'demo')) clearDraft();
  const steps = () => setupSteps(state.path, state.answers);
  const a = state.answers;
  const utilLabel = (key) => utilities.find(u => u.key === key)?.label || t(`utilityNames.${key}`);
  const utilOf = (key) => utilities.find(u => u.key === key) || { key };
  const suggestion = () => (state.path === 'demo' || state.path === 'demo-home' || a.look === 'see')
    ? { level: persona(state.persona)?.level || 'beginner', expertHint: false } : suggestLevel(a);
  const levelNow = () => state.level || suggestion().level;
  // v3.15.0 (#104) — Technik: die Wahl im Assistenten, sonst die gespeicherte, sonst die Vorgabe aus der gewählten Stufe
  // (L-A3 F9) — der Weg Home Assistant (nur, wo der Assistent ihn fragt) schaltet den Schalter ein, statt „Erfahren“
  // vorzuschlagen; ausschalten lässt er sich im Schritt „Stufe“
  const haWay = () => a.flow === 'ha' && steps().includes('values');
  const techNow = () => (typeof state.tech === 'boolean' ? state.tech : haWay() ? true : techChosen() ?? techDefault(levelNow()));
  const chosen = () => utilitiesFor(a);
  // v3.14.0 (Nacharbeit, O6) — Ergänzen: alle eingeschalteten Arten bleiben (dieselbe Quelle wie die Vorbelegung)
  const kept = () => state.path !== 'extend' ? [] : keptUtilities(chosenUtilities(settings, house.withMeters, allKeys), house.withMeters, chosen());
  // v3.14.0 — in der öffentlichen Demo entsteht kein Tank (die Antworten wählen nur den Beispielhaushalt): keine Tankfelder,
  // wie keine Unterfrage Heizquelle (eine Frage ohne Wirkung stellt der Assistent nicht)
  const tanks = () => DEMO ? [] : tanksNeeded(a, house.withMeters, isAdmin);
  const passend = () => personaFor(a);
  // v3.14.0 — der Beispielhaushalt, der zur Heizung passt (Satz in Station 3, Vorwahl bei der Wahl); `passend` bleibt die Wohnform
  const sample = () => samplePersonaFor(a);

  /** Den Entwurf übernehmen (Antworten, Sprache, Stufe, Schritt). */
  const applyDraft = async (d) => {
    Object.assign(a, d.answers || {});
    if (d.level) state.level = d.level;
    if (d.persona) state.persona = d.persona;
    if (d.country) state.country = d.country;
    const list = setupSteps(state.path, a);
    state.step = Math.max(0, list.indexOf(d.step));
    state.screen = 'steps';
    state.draft = null;
    if (d.language && d.language !== getLocale()) {
      state.language = d.language;
      try { await switchLanguage(d.language); utilities = await getUtilities().catch(() => utilities); } catch { /* Sprache wie vorher */ }
    }
  };

  // ── Startbildschirm der Demo und „Du hast schon Daten“ ───────────────────
  const langSelect = (id) => `<div class="setup-start__lang">
      <label for="${id}">${esc(t('setup.region.language'))}</label>
      <select class="select" id="${id}" name="${id}">
        ${Object.entries(getLanguages()).map(([code, name]) => `<option value="${esc(code)}"${code === state.language ? ' selected' : ''}>${esc(name)}</option>`).join('')}
      </select>
    </div>`;
  /** Eine Karte des Startbildschirms: Bild, Titel, Satz; ein Knopf mit dem Weg. */
  const card = (act, art, title, text, { badge = '', richText = false } = {}) => `
      <button type="button" class="setup-start__card" data-act="${act}">
        <span class="setup-start__art" aria-hidden="true">${art}</span>
        <span class="setup-start__body"><strong class="setup-start__title">${esc(title)}</strong>${badge ? ` <span class="badge badge--info">${esc(badge)}</span>` : ''}
          <span class="muted small">${richText ? text : esc(text)}</span></span>
      </button>`;
  const moreLink = (act, label, glyph = '') => `<button type="button" class="btn btn--ghost btn--sm" data-act="${act}">${glyph ? icon(glyph, { size: 16 }) : ''}${esc(label)}</button>`;
  /**
   * v3.14.0 (O7, D6) — die Frage eines Schritts; was sie erklärt, steht hinter ⓘ und klappt darunter auf (kein Inhalt
   * geht verloren). Ohne Erklärung nur die Frage.
   */
  const ask = (step, question, info = '') => {
    if (!info) return `<h3 class="setup__question">${esc(question)}</h3>`;
    const it = infoToggle(`setup-info-${step}`, question, info);
    return `<h3 class="setup__question">${esc(question)}${it.button}</h3>${it.body}`;
  };

  /** Öffentliche Demo (D21): Stufe 1 „Beispielhaushalt wählen“, Stufe 2 „Passend zu meinem Zuhause“. */
  const startScreen = () => `${ask('start', t('start.title'), `<p id="setup-country-demo">${esc(t('setup.region.demoCountry'))}</p>`)}
      ${langSelect('start-lang')}
      <div class="setup-start" data-role="start-paths">
        ${card('path-demo', startArt('demo'), t('start.demoPick.title'), t('start.demoPick.text'))}
        ${card('path-demo-home', startArt('setup'), t('start.demoHome.title'), t('start.demoHome.text'))}
      </div>`;

  const existingScreen = () => {
    const marked = house.marker ? persona(house.marker.persona) : null;
    const counts = countsText(house.counts);
    // v3.14.0 (O2+O3) — derselbe Name wie im Banner und im Dialog „Verlassen“ (demoName), nicht die Antwort der Wahl
    return `<h3 class="setup__question">${esc(marked
      ? t('start.existing.demoTitle', { name: demoName(marked.id) }) : t('start.existing.title'))}</h3>
      <p data-role="existing-counts">${esc(counts ? t('start.existing.counts', { list: counts }) : t('start.existing.other'))}</p>
      <div class="setup-start" data-role="start-paths">
        ${card('path-setup', startArt('setup'), t(marked ? 'start.continue.demoTitle' : 'start.continue.title'), rich('start.continue.text'), { richText: true })}
        ${marked ? card('leave', startArt('demo'), t('start.leave.title'), t('start.leave.text')) : ''}
        ${card('reset', startArt('empty'), t('start.reset.title'), t('start.reset.text'))}
      </div>
      <p class="setup-start__more small" data-role="start-more">${moreLink('path-demo', t('start.demo.title'), 'suche')}</p>`;
  };

  // ── Schritte ─────────────────────────────────────────────────────────────
  /** Was das gewählte Land setzt (gewechselt) bzw. was gilt (unverändert). */
  const factsHtml = () => {
    const profile = countries.find(c => c.code === state.country) || null;
    const changed = state.country !== start.country && !!profile;
    const facts = regionFacts(changed ? profile : settings,
      { lang: state.language, country: state.country, languages: profile?.languages || [] });
    // v3.15.0 (Feinschliff fs3, fs-F7) — der eine Aufklapper der App statt <details>; aufgeklappt, sobald ein anderes Land
    // gewählt ist (wie bisher), neu gezeichnet bei jedem Wechsel des Landes
    return foldHtml({ id: 'setup-region-facts-head', level: 3, cls: 'setup-profile', headCls: 'setup-profile__title', open: state.country !== start.country,
      title: t(changed ? 'setup.region.profile' : 'setup.region.current', { country: t('countries.' + state.country) }), body: `
      <dl class="setup-profile__list">${facts.map(f => `<div class="setup-profile__row" data-fact="${f.key}"><dt>${esc(f.label)}</dt><dd>${esc(f.value)}</dd></div>`).join('')}</dl>
      <p class="muted small">${esc(t('settings.region.applyKeep'))}</p>` });
  };

  /** Auswirkung einer Antwort: ein Satz unter der Frage (Leitregel 6). */
  const effect = (key, params = {}) => `<p class="setup-effect small" data-role="setup-effect">${icon('rechts', { size: 14 })} ${rich(key, params)}</p>`;

  /** v3.14.0 (O6, E2) — „Weitermachen bei Schritt n?“ über dem ersten Schritt, solange ein Entwurf passt. */
  const draftBox = () => {
    if (!state.draft || state.step !== 0) return '';
    // dieselbe Zählung wie die Pfadleiste: die Station des gemerkten Schritts, dazu (v3.14.0) ihr Name wie in der Leiste
    // und der Zeile „Schritt n von m · …“ (bis dahin der Name des Unterschritts, etwa „Werte“, den die Leiste nicht kennt)
    const list = setupSteps(state.path, { ...a, ...(state.draft.answers || {}) });
    const n = Math.max(0, stationsOf(list).indexOf(STEP_STATION[state.draft.step]));
    return `<div class="infobox infobox--info infobox--zeile" data-role="setup-draft" role="note">
        <span>${rich('setup.draft.text', { n: n + 1, step: t(stationNames(state.path, STEP_STATION[state.draft.step]).titleKey) })}</span>
        <span class="infobox__aktion">
          <button type="button" class="btn btn--sm btn--primary" data-act="draft-resume">${icon('rechts', { size: 16 })} ${esc(t('setup.draft.resume'))}</button>
          <button type="button" class="btn btn--sm btn--ghost" data-act="draft-drop">${icon('kreuz', { size: 16 })} ${esc(t('setup.draft.drop'))}</button>
        </span>
      </div>`;
  };

  const regionStep = () => {
    const codes = countries.length ? countries.map(c => c.code) : [state.country];
    const member = state.path === 'member';
    return `${draftBox()}
    <h3 class="setup__question">${esc(t(member ? 'setup.member.language' : 'setup.language.title'))}</h3>
    <div class="fgrid">
      <div class="field">
        <label for="setup-lang">${esc(t('setup.region.language'))}</label>
        <select class="select" id="setup-lang" name="setup-lang">
          ${Object.entries(getLanguages()).map(([code, name]) => `<option value="${esc(code)}"${code === state.language ? ' selected' : ''}>${esc(name)}</option>`).join('')}
        </select>
      </div>
      ${member ? '' : `<div class="field">
        <label for="setup-country">${esc(t('settings.region.country'))}</label>
        <select class="select" id="setup-country" name="setup-country">
          ${codes.map(c => `<option value="${esc(c)}"${c === state.country ? ' selected' : ''}>${esc(t('countries.' + c))}</option>`).join('')}
        </select>
      </div>`}
    </div>
    ${effect(member ? 'setup.effect.languageMember' : 'setup.effect.language')}
    ${member ? '' : `<div data-role="region-facts" aria-live="polite">${factsHtml()}</div>`}
    ${state.path === 'setup' && isAdmin ? `<p class="setup-start__more small" data-role="start-more">${moreLink('restore', t('start.restore'), 'diskette')}</p>` : ''}`;
  };

  /** Karte einer Einfachwahl (Haushalt, Beispielhaushalt, Stufe, Weg). */
  const choice = (name, value, on, art, title, text, extra = '') => `
        <label class="setup-choice${on ? ' setup-choice--on' : ''}">
          <input type="radio" name="${name}" value="${esc(value)}" ${on ? 'checked' : ''}>
          ${art}
          <span class="setup-choice__body"><strong>${esc(title)}</strong>${extra}
            <span class="muted small">${text}</span></span>
        </label>`;
  const artBox = (svgHtml) => `<span class="setup-choice__art">${svgHtml}</span>`;
  const iconBox = (glyph) => `<span class="setup-choice__icon" aria-hidden="true">${icon(glyph, { size: 24 })}</span>`;

  const homeStep = () => `${draftBox()}
    ${ask('home', t('setup.home.title'), `<p data-role="home-hint">${esc(t('setup.home.hint'))}</p>`)}
    <div class="setup-choices" role="radiogroup" aria-label="${esc(t('setup.home.title'))}">
      ${HOMES.map(h => choice('setup-home', h.id, a.home === h.id, artBox(homeArt(h.id)),
        t(`setup.home.${h.id}.title`), esc(t(`setup.home.${h.id}.text`)))).join('')}
    </div>
    ${a.home ? effect(`setup.effect.home.${a.home}`) : ''}`;

  const tankHtml = (u) => {
    const unit = utilOf(u).unit || '';
    const raw = a.tanks[u] || {};
    // v3.14.0 — je Feld der Fehler, der dort steht (Bestand über der Größe am Bestand, mit eigenem Satz)
    const miss = state.tankErrors?.[u] || [];
    const code = (k) => miss.find(c => tankField(c) === k) || null;
    const field = (k, label, val, kind = 'decimal', after = '') => `<div class="field">
        <label for="setup-tank-${k}-${u}">${esc(label)}</label>${after}
        <input class="input" ${kind === 'date' ? `type="date" min="${MIN_DAY}" max="${esc(dayBefore(state.today))}"` : 'type="text" inputmode="decimal"'} autocomplete="off" id="setup-tank-${k}-${u}" name="setup-tank-${k}" data-utility="${esc(u)}"
          value="${esc(val ?? '')}" aria-describedby="setup-tank-${k}-${u}-msg${k.startsWith('earlier') ? ` setup-tank-earlier-${u}-hint` : ''}"${code(k) ? ' aria-invalid="true"' : ''}>
        <div class="field-error" id="setup-tank-${k}-${u}-msg" role="alert"${code(k) ? '' : ' hidden'}>${code(k) ? esc(t(tankMessageKey(code(k)))) : ''}</div>
      </div>`;
    // v3.14.0 (O7) — „Weißt du es gerade nicht?“ hinter ⓘ am Tank; „freiwillig“ steht sichtbar
    const later = infoToggle(`setup-info-tank-${u}`, t('setup.tank.title', { name: utilLabel(u) }),
      `<p data-role="tank-later">${rich('setup.tank.later', { name: utilLabel(u) })}</p>`);
    // v3.14.0 (Tor) — Bestand an einem früheren Tag: sichtbar die Auswirkung, was gilt, hinter ⓘ am Feld
    const earlier = infoToggle(`setup-info-tank-earlier-${u}`, t('setup.tank.earlierStock', { unit }),
      `<p data-role="tank-earlier-hint">${rich('setup.tank.earlierHint')}</p>`);
    return `<fieldset class="setup-group setup-tank" data-tank="${esc(u)}">
      <legend>${artIcon(utilOf(u), { size: 16 })} ${esc(t('setup.tank.title', { name: utilLabel(u) }))} <span class="muted small">(${esc(t('setup.tank.optional'))})</span>${later.button}</legend>
      ${later.body}
      <div class="fgrid">
        ${field('capacity', t('meters.modal.capacity', { unit }), raw.capacity)}
        ${field('initial', t('meters.modal.initialStock', { unit }), raw.initial)}
      </div>
      <div class="fgrid setup-tank__earlier" data-role="tank-earlier">
        ${field('earlierStock', t('setup.tank.earlierStock', { unit }), raw.earlierStock, 'decimal', earlier.button)}
        ${field('earlierDate', t('setup.tank.earlierDate'), raw.earlierDate, 'date')}
      </div>
      <p class="setup-effect small" id="setup-tank-earlier-${u}-hint" data-role="tank-earlier-effect">${icon('rechts', { size: 14 })} ${rich('setup.tank.earlierEffect')}</p>
      ${earlier.body}
    </fieldset>`;
  };

  /**
   * v3.14.0 — Heizwärme vom Wärmezähler: freiwillig „Womit wird die Wärme erzeugt?“ direkt unter der Heizung (wie die
   * Tankfelder bei Heizöl), vorgewählt „Weiß ich nicht“. Nur, solange „Heizwärme kommt aus“ (Haushalt → Gebäude) leer ist:
   * Eine Angabe dort bleibt (finishSetup schreibt nur in ein leeres Feld), eine Frage ohne Wirkung stellt der Assistent nicht.
   * Frage, ⓘ und Sätze aus der Karte (STEPS.utilities.more).
   */
  const heatSourceHtml = () => {
    // v3.14.0 — in der öffentlichen Demo wird nichts angelegt (die Antworten wählen nur den Beispielhaushalt): keine Unterfrage
    if (DEMO) return '';
    if (a.heating !== 'waerme' || settings.waerme_energietraeger) return '';
    const sub = MAP_STEPS.utilities.more.find(m => m.id === 'heatSource');
    const it = infoToggle('setup-info-heat-source', t(sub.questionKey), sub.info.map(i => `<p>${esc(mapText(i, t))}</p>`).join(''));
    const on = WAERME_SOURCES.includes(a.heatSource) ? a.heatSource : 'unknown';
    const opts = [['unknown', t('setup.heatSource.unknown')], ...WAERME_SOURCES.map(v => [v, t(`settings.heatSource.${v}`)])];
    const place = `${t('nav.household')} → ${t('household.building.title')}`;
    const field = t('settings.field.waerme_energietraeger.label');
    const eff = on === 'unknown' ? rich('setup.effect.heatSource.unknown', { place, field })
      : rich('setup.effect.heatSource.known', { source: t(`settings.heatSource.${on}`), place, field });
    // v3.14.0 — „(freiwillig)“ und ⓘ in einer Zeile (`setup-legend__end`): Das ⓘ bricht nie allein in eine eigene Zeile
    return `<fieldset class="setup-group setup-heat-source" data-role="heat-source">
      <legend>${esc(t(sub.questionKey))} <span class="setup-legend__end"><span class="muted small">(${esc(t('setup.tank.optional'))})</span>${it.button}</span></legend>
      ${it.body}
      <div class="setup-options" role="radiogroup" aria-label="${esc(t(sub.questionKey))}">
        ${opts.map(([v, label]) => `<label class="settings-field__check">
          <input type="radio" name="setup-heat-source" value="${esc(v)}" ${on === v ? 'checked' : ''}>
          <span>${esc(label)}</span></label>`).join('')}
      </div>
      <p class="setup-effect small" data-role="heat-source-effect">${icon('rechts', { size: 14 })} ${eff}</p>
    </fieldset>`;
  };

  const utilitiesStep = () => {
    const forced = powerRequired(a);
    const check = (name, value, on, label, { disabled = false, glyph = '' } = {}) => `<label class="settings-field__check">
        <input type="checkbox" name="${name}" value="${esc(value)}" ${on ? 'checked' : ''}${disabled ? ' disabled aria-describedby="setup-power-forced"' : ''}>
        ${glyph} ${esc(label)}</label>`;
    const heatLabel = (h) => h.id === 'heat_pump' ? t('setup.heating.heatPump') : h.id === 'none' ? t('setup.heating.none') : utilLabel(h.utility);
    const heatHint = (h) => ['heat_pump', 'none', 'fernwaerme', 'waerme', 'heizoel', 'pellets'].includes(h.id)
      ? ` <span class="muted small">${esc(t(`setup.heating.hint.${h.id}`))}</span>` : '';
    const keep = kept();
    // v3.14.0 — „Am Schluss legen wir an“ nennt nur Arten ohne Zähler, wie „Fertig“ (Ergänzen legt für die übrigen nichts an);
    // in der öffentlichen Demo steht der Satz nicht (dort entsteht nichts, die Antworten wählen den Beispielhaushalt)
    const list = newMeterUtilities(chosen(), house.withMeters);
    // v3.14.0 (O7) — Speicher und E-Auto ohne eigenen Zähler: Erklärung hinter ⓘ an „Was hast du außerdem?“
    const extrasInfo = infoToggle('setup-info-extras', t('setup.utilities.extras'), `<p>${esc(t('setup.utilities.extrasHint'))}</p>`);
    return `${draftBox()}
    ${ask('utilities', t('setup.utilities.title'),
      `<p>${rich('setup.utilities.later', { place: `${t('nav.household')} → ${t('household.utilities.title')}` })}</p>`)}
    <fieldset class="setup-group">
      <legend>${esc(t('setup.utilities.heating'))}</legend>
      <div class="setup-options" role="radiogroup" aria-label="${esc(t('setup.utilities.heating'))}">
        ${HEATINGS.map(h => `<label class="settings-field__check">
          <input type="radio" name="setup-heating" value="${h.id}" ${a.heating === h.id ? 'checked' : ''}>
          ${h.utility && h.id !== 'heat_pump' ? artIcon(utilOf(h.utility), { size: 16 }) : icon(h.id === 'heat_pump' ? 'stecker' : 'neutral', { size: 16 })}
          <span>${esc(heatLabel(h))}${heatHint(h)}</span></label>`).join('')}
      </div>
    </fieldset>
    ${heatSourceHtml()}
    ${tanks().map(tankHtml).join('')}
    <fieldset class="setup-group">
      <legend>${esc(t('setup.utilities.extras'))}${extrasInfo.button}</legend>
      ${extrasInfo.body}
      <div class="setup-utilities">
        ${check('setup-power', 'strom', a.power || forced, utilLabel('strom'), { disabled: forced, glyph: artIcon(utilOf('strom'), { size: 16 }) })}
        ${check('setup-water', 'wasser', a.water, utilLabel('wasser'), { glyph: artIcon(utilOf('wasser'), { size: 16 }) })}
        ${EXTRAS.map(x => check('setup-extra', x, !!a[x], t(`setup.extra.${x}`))).join('')}
      </div>
      ${forced ? `<p class="settings-field__hint" id="setup-power-forced">${esc(t('setup.utilities.powerNeeded'))}</p>` : ''}
    </fieldset>
    ${list.length && !DEMO ? effect('setup.effect.utilities', { list: list.map(utilLabel).join(', ') }) : ''}
    ${keep.length ? `<p class="infobox infobox--info small" data-role="setup-keep">${esc(t('setup.utilities.keepAll', { list: keep.map(utilLabel).join(', ') }))}</p>` : ''}`;
  };

  /** Station 3: erst ansehen oder einrichten; klein „Ohne Fragen leer anfangen“ (E3). */
  const lookStep = () => {
    const p = sample() || 'eigenheim-klassisch';
    // v3.14.0 (O7) — was „Leer anfangen“ heißt, hinter ⓘ neben dem Knopf
    const empty = infoToggle('setup-info-empty', t('start.empty.title'), `<p data-role="empty-text">${esc(t('start.empty.text'))}</p>`);
    return `${draftBox()}
    <h3 class="setup__question">${esc(t('start.title'))}</h3>
    <div class="setup-choices" role="radiogroup" aria-label="${esc(t('start.title'))}">
      ${choice('setup-look', 'setup', a.look === 'setup', artBox(startArt('setup')), t('start.setup.title'),
        esc(t('start.setup.text')), ` <span class="badge badge--info">${esc(t('setup.recommended'))}</span>`)}
      ${choice('setup-look', 'see', a.look === 'see', artBox(personaArt(p) || startArt('demo')), t('start.demo.title'),
        esc(t(sampleIsClosest(a) ? 'setup.look.seeTextClosest' : 'setup.look.seeText', { name: demoName(p) })))}
    </div>
    ${a.look ? effect(a.look === 'see' ? 'setup.effect.see' : 'setup.effect.setup') : ''}
    <p class="setup-start__more small" data-role="start-more">${moreLink('path-empty', t('start.empty.title'), ACTION_ICONS.empty)}${empty.button}</p>
    ${empty.body}`;
  };

  /** Rechnungen (einmalig oder laufend): welche Dokumente helfen, ohne Dienst „Auslesen einrichten“. */
  const docsBox = () => {
    const p = passend() || 'eigenheim-klassisch';
    // v3.14.0 (O7) — welche Dokumente helfen: hinter ⓘ mit sichtbarer Frage; „Auslesen einrichten“ bleibt sichtbar (Handlung)
    const help = infoToggle('setup-info-docs', t('setup.values.docsHelpTitle'),
      `<p class="setup-docs__title">${esc(t('setup.values.docsHelpTitle'))}</p>
        <ul>${docsHelp(p, chosen(), a).map(k => `<li>${esc(t(k))}</li>`).join('')}</ul>`, { label: t('setup.values.docsHelpLabel') });
    return `
      <div class="setup-docs" data-role="setup-docs">
        <p class="setup-docs__more">${help.button}</p>
        ${help.body}
        ${reader?.available ? '' : `<div class="infobox infobox--info small" data-role="setup-reader"><p>${esc(isAdmin
          ? t('setup.values.docsReader') : t('setup.values.docsReaderMember'))}</p>
          ${isAdmin ? `<p><button type="button" class="btn btn--sm" data-act="reading-setup">${icon('eingang', { size: 16 })} ${esc(t('inboxDraft.setup.button'))}</button></p>` : ''}</div>`}
        ${/* v3.15.0 (#104, E75 F5b) — der Weg über Dokumente braucht den Posteingang: die Einrichtung blendet ihn wieder ein */
          !inboxShown(settings) ? `<p class="infobox infobox--info small" data-role="setup-inbox-hidden">${esc(t('setup.values.inboxHidden'))}</p>` : ''}
      </div>`;
  };

  /** Station 4 a: Hast du schon Daten? (einmalig) */
  const sourceStep = () => {
    const ways = [
      ['none', 'neutral'],
      ...(isAdmin ? [['backup', 'diskette']] : []),
      ...(householdImportOffered() ? [['move', 'herunter']] : []),
      ['docs', 'eingang'],
    ];
    return `${draftBox()}
      ${ask('source', t('setup.source.title'))}
      <div class="setup-choices" role="radiogroup" aria-label="${esc(t('setup.source.title'))}">
        ${ways.map(([id, glyph]) => { const k = id === 'move' || id === 'docs' ? `setup.values.${id}` : `setup.source.${id}`;
          return choice('setup-source', id, a.source === id, iconBox(glyph), t(k), esc(t(`${k}Hint`))); }).join('')}
      </div>
      ${a.source ? effect(`setup.effect.source.${a.source}`) : ''}
      ${a.source === 'docs' ? docsBox() : ''}`;
  };

  /** Station 4 b: Wie kommen neue Werte dazu? (laufend) */
  const valuesStep = () => {
    const ways = [
      ['hand', 'klemmbrett', ` <span class="badge badge--info">${esc(t('setup.values.standard'))}</span>`],
      ['ha', 'home', ''],
      ['bills', 'eingang', ''],
      ['later', 'warten', ''],
    ];
    // v3.15.0 (#104) — die Seite Home Assistant hängt am Schalter „Technik und Anbindungen zeigen“, nicht an der Stufe
    const haNote = a.flow === 'ha' && !techNow()
      ? `<p class="infobox infobox--info small" data-role="setup-ha-level">${esc(t('setup.values.haLevel'))}</p>` : '';
    // v3.14.0 (O7, D17) — KI als ⓘ mit sichtbarem Satz „Später: KI fragen (experimentell)“, nicht als Textblock
    const ai = infoToggle('setup-info-ai', t('setup.values.aiLabel'), `<p data-role="setup-ai">${rich('setup.values.ai')}</p>`,
      { label: t('setup.values.aiLabel') });
    return `${draftBox()}
      ${ask('values', t('setup.values.title'), ha ? `<p data-role="setup-ha-app">${rich('setup.values.haApp')}</p>` : '')}
      <div class="setup-choices" role="radiogroup" aria-label="${esc(t('setup.values.title'))}">
        ${ways.map(([key, glyph, extra]) => { const id = key === 'bills' ? 'docs' : key; return choice('setup-values', id, a.flow === id, iconBox(glyph),
          t(`setup.values.${key}`), esc(t(`setup.values.${key}Hint`)), extra); }).join('')}
      </div>
      ${a.flow ? effect(`setup.effect.values.${a.flow}`, valuesEffectParams()) : ''}
      ${a.flow === 'docs' && a.source !== 'docs' ? docsBox() : ''}
      ${haNote}
      <p class="setup-start__more small" data-role="setup-ai-hint">${ai.button}</p>
      ${ai.body}
      <p class="small" data-role="setup-way">${esc(t('setup.values.guide'))}
        <a class="guide-link" href="#/help/setups" data-act="way">${esc(t('setups.open'))}</a></p>`;
  };

  const levelStep = () => {
    const s = suggestion();
    const now = levelNow();
    const demoEnd = DEMO && (state.path === 'demo' || state.path === 'demo-home');
    // v3.14.0 (O7) — „jederzeit umstellbar“, die Tabelle der Stufen und der Hinweis auf Experte hinter ⓘ an der Frage
    const info = `${s.expertHint ? `<p data-role="level-expert">${esc(t('setup.level.expertHint'))}</p>` : ''}
      <p>${esc(t('setup.level.later'))}
      <a href="${esc(docUrl('levels'))}" target="_blank" rel="noopener" data-role="level-table">${esc(t('level.table'))}</a></p>`;
    return `${draftBox()}
    ${ask('level', t('setup.level.title'), info)}
    <div class="setup-choices" role="radiogroup" aria-label="${esc(t('setup.level.title'))}">
      ${LEVELS.map(l => choice('setup-level', l, now === l, iconBox(LEVEL_ICONS[l]), t('level.' + l), esc(t('settings.level.describe.' + l)),
        l === s.level ? ` <span class="badge badge--info" data-role="level-suggested">${esc(t('setup.level.suggested'))}</span>` : '')).join('')}
    </div>
    <!-- v3.15.0 (#104, E75 F3) — Technik und Anbindungen, unabhängig von der Stufe; vorbelegt nach der Vorgabe (F2),
         gespeichert nur, wenn jemand den Haken ändert -->
    <div class="field" data-role="setup-tech">
      <label class="check"><input type="checkbox" name="setup-tech" id="setup-tech" value="1" aria-describedby="setup-tech-hint" ${techNow() ? 'checked' : ''}> ${esc(t('tech.switch'))}</label>
      <span class="settings-field__hint" id="setup-tech-hint">${esc(t('tech.hint'))}</span>
    </div>
    ${demoEnd ? `<p class="infobox infobox--info small" data-role="demo-install">${rich('setup.demo.install')}
      <a href="${esc(docUrl('install'))}" target="_blank" rel="noopener">${esc(t('setup.demo.installLink'))}</a></p>` : ''}`;
  };

  /** Station 6: was angelegt wird; beim Ergänzen, was bleibt. */
  const summaryHtml = () => {
    const make = newMeterUtilities(chosen(), house.withMeters);
    // v3.14.0 (O6, E1) — ein Tank ohne Größe und Bestand entsteht später (über die Liste „Erste Schritte“)
    const later = tanks().filter(u => tankInput(a.tanks[u]).later);
    const meters = make.filter(u => !later.includes(u));
    // v3.14.0 — die PV-Erzeugung eines Balkonkraftwerks heißt so („PV-Erzeugung als Balkonkraftwerk“)
    const names = meters.map(u => (u === 'heizoel' || u === 'pellets') ? t('setup.summary.withTank', { name: utilLabel(u) })
      : u === 'pv_erzeugung' && plugInFor(a) ? t('setup.summary.asBalcony', { name: utilLabel(u) }) : utilLabel(u));
    const home = a.home ? t(`setup.home.${a.home}.title`) : '';
    const keep = kept();
    const connNames = house.connections.map(c => t(`setup.summary.connection.${c}`));
    return `<div class="setup-summary" data-role="setup-summary">
      <p class="setup-summary__title">${esc(t('setup.summary.title'))}</p>
      <ul>
        <li>${esc(t('setup.summary.line', { home, level: t('level.' + levelNow()) }))}</li>
        <li data-role="setup-summary-meters">${esc(!isAdmin ? t('setup.summary.member')
          : meters.length ? tp('setup.summary.meters', meters.length, { list: names.join(', ') })
          : later.length ? t('setup.summary.noMetersYet') : t('setup.summary.noMeters'))}</li>
        ${isAdmin && later.length ? `<li data-role="setup-summary-tank">${esc(t('setup.summary.tankLater', { name: later.map(utilLabel).join(', ') }))}</li>` : ''}
        ${isAdmin && heatSourceWritten(state, settings) ? `<li data-role="setup-summary-heat-source">${esc(t('setup.summary.heatSource', {
          field: t('settings.field.waerme_energietraeger.label'), source: t(`settings.heatSource.${heatSourceWritten(state, settings)}`) }))}</li>` : ''}
        ${keep.length ? `<li data-role="setup-summary-keep">${esc(t('setup.utilities.keepAll', { list: keep.map(utilLabel).join(', ') }))}</li>` : ''}
      </ul>
      ${state.path === 'extend' ? `<p class="small" data-role="setup-consequences">${rich('setup.summary.consequences', {
        people: tp('setup.summary.people', state.keep?.people ?? 0), dates: tp('setup.summary.dates', state.keep?.reminders ?? 0),
        connections: connNames.length ? connNames.join(', ') : t('setup.summary.noConnections') })}</p>` : ''}
    </div>`;
  };

  // v3.14.0 (O7) — Saldo und „später ergänzen“ hinter ⓘ an der Frage; sichtbar bleibt, was angelegt wird
  const doneStep = () => `${draftBox()}
      ${ask('done', t('setup.done.title'), `<p data-role="setup-saldo">${esc(t('setup.summary.saldo'))}</p>
        <p data-role="setup-later">${rich('setup.summary.later', { household: t('nav.household'), connections: t('nav.connections') })}</p>`)}
      ${summaryHtml()}
      ${isAdmin && ha ? `<p class="small" data-role="setup-auto-update">${rich('settings.haApp.autoUpdate', { name: t('settings.haApp.autoUpdateName') })}</p>`
        : isAdmin ? `<label class="settings-field__check setup-update-check">
        <input type="checkbox" name="setup-update-check" ${state.updateCheck ? 'checked' : ''}>
        ${esc(t('setup.values.updateCheck'))}</label>` : ''}`;

  // v3.14.0 — der gerade geladene Beispielhaushalt (Markierung; in der Demo der gemerkte): bei der Wahl „geladen“
  const loaded = DEMO ? (demoPersona(true) || null) : (house.marker?.persona || null);
  const householdStep = () => {
    const match = (a.look === 'see' || state.path === 'demo-home') ? sample() : null;
    if (match && !state.persona && offeredPersonas(house.personas).some(p => p.id === match)) state.persona = match;
    // v3.14.0 (O7) — was der Haushalt mitbringt, die Demo und der Saldo hinter ⓘ; sichtbar bleibt „Deine Daten bleiben unberührt“
    const info = `<p data-role="household-sets">${esc(t('setup.household.sets'))}</p>
      ${DEMO ? `<p data-role="household-demo">${esc(t('setup.household.demoNote'))}</p>` : ''}
      <p data-role="setup-saldo">${esc(t('setup.summary.saldoDemo'))}</p>`;
    return `
    ${ask('household', t('setup.household.title'), info)}
    <div class="setup-choices" role="radiogroup" aria-label="${esc(t('setup.household.title'))}">
      ${offeredPersonas(house.personas).map(p => choice('setup-household', p.id, state.persona === p.id,
        personaArt(p.id) ? artBox(personaArt(p.id)) : iconBox(p.icon),
        // v3.14.0 — ein Name je Beispielhaushalt überall (Leiste, Hauszustand, Verlassen: demoName); darunter der Satz
        demoName(p.id),
        `${esc(t(`setup.persona.${p.key}.text`))}<span class="setup-choice__arts" data-role="household-arts">${esc(p.utilities.map(utilLabel).join(' · '))}</span>`,
        // v3.14.0 — trifft er Wohnform und Heizung nicht zugleich: „kommt deinen Antworten am nächsten“ (wie in Station 3)
        (p.id === match ? ` <span class="badge badge--info" data-role="household-match">${esc(t(sampleIsClosest(a) ? 'setup.household.matchClosest' : 'setup.household.match'))}</span>` : '')
        + (p.id === loaded ? ` <span class="badge" data-role="household-loaded">${esc(t('setup.household.loaded'))}</span>` : ''))).join('')}
    </div>
    ${DEMO ? '' : `<p class="infobox infobox--info small" data-role="household-safe">${rich('setup.household.safe')}</p>`}`;
  };

  const html = { region: regionStep, home: homeStep, utilities: utilitiesStep, look: lookStep, source: sourceStep, values: valuesStep,
    level: levelStep, done: doneStep, household: householdStep };

  /** Pflichtantworten je Schritt. */
  const missing = (name) => (name === 'home' && !a.home)
    || (name === 'utilities' && (!chosen().length || !a.heating))
    || (name === 'look' && !a.look)
    || (name === 'source' && !a.source)
    || (name === 'values' && !a.flow)
    || (name === 'household' && !state.persona)
    || (name === 'level' && !levelNow());

  /** v3.14.0 (O6) — Ergänzen: was bleibt (Personen, Termine), einmal geladen. */
  const loadKeep = async () => {
    if (state.keep || state.path !== 'extend') return;
    const [people, reminders] = await Promise.all([api.people().catch(() => []), api.reminders().catch(() => [])]);
    const list = Array.isArray(people) ? people : (people?.people || []);
    state.keep = { people: list.length, reminders: Array.isArray(reminders) ? reminders.length : 0 };
  };

  const ctrl = openModal({
    title: t(state.path === 'member' ? 'setup.member.title' : 'setup.title'),
    size: 'lg',
    // Pfadleiste oben: „Schritt 2 von 6 · Mein Zuhause“ und die Stationen mit Namen (erledigt, jetzt, kommt)
    body: `<div class="setup-steps" data-role="steps" hidden>
        <p class="setup-steps__text" data-role="progress" aria-live="polite"></p>
        <ol class="setup-steps__bar setup-path" data-role="step-bar"></ol>
      </div>
      <div class="setup" data-role="setup-body"></div>`,
    footer: `
      <button type="button" class="btn btn--ghost setup__skip" data-act="skip"></button>
      <button type="button" class="btn btn--ghost" data-act="later"></button>
      <button type="button" class="btn btn--ghost" data-act="back"></button>
      <button type="button" class="btn btn--primary" data-act="next"></button>`,
    onMount({ modalEl, close }) {
      const body = modalEl.querySelector('[data-role="setup-body"]');
      const next = modalEl.querySelector('[data-act="next"]');
      const back = modalEl.querySelector('[data-act="back"]');
      const skip = modalEl.querySelector('[data-act="skip"]');
      const later = modalEl.querySelector('[data-act="later"]');
      const stepsBox = modalEl.querySelector('[data-role="steps"]');
      const progress = modalEl.querySelector('[data-role="progress"]');
      const bar = modalEl.querySelector('[data-role="step-bar"]');
      /** Titel nach einem Sprachwechsel neu beschriften (die Knöpfe beschriftet draw). */
      const relabel = () => {
        const title = modalEl.querySelector('.modal__title');
        if (title) title.textContent = t(state.path === 'member' ? 'setup.member.title' : 'setup.title');
        modalEl.querySelector('.modal__close')?.setAttribute('aria-label', t('common.close'));
      };
      const lastLabel = () => {
        const name = steps()[state.step];
        if (name === 'source' && a.source === 'backup') return t('start.restore');
        if (state.path === 'member') return t('setup.member.apply');
        if (state.path === 'demo' || state.path === 'demo-home' || a.look === 'see') return t('start.demo.title');
        return t(state.path === 'extend' ? 'setup.applyExisting' : 'setup.apply');
      };
      /** v3.14.0 (O7) — Grafik des letzten Knopfs (Einrichten, Übernehmen, Speichern, Beispielhaushalt, Sicherung). */
      const lastGlyph = () => {
        if (steps()[state.step] === 'source' && a.source === 'backup') return ACTION_ICONS.restore;
        if (state.path === 'member') return ACTION_ICONS.save;
        if (state.path === 'demo' || state.path === 'demo-home' || a.look === 'see') return ACTION_ICONS.demo;
        return ACTION_ICONS.apply;
      };
      /**
       * Name einer Station aus der Karte (lang: Zeile über der Leiste, `title`; kurz: in der Leiste); in der Wahl des
       * Beispielhaushalts allein (Demo, Übersicht) heißt Station 3 „Beispielhaushalt“ (MODES.demo.names).
       */
      const stationName = (s) => t(stationNames(state.path, s).titleKey);
      const stationShort = (s) => t(stationNames(state.path, s).labelKey);
      /** Pfadleiste (D8): die Stationen des Wegs, erledigt (Knopf zurück), jetzt (aria-current), kommt. */
      const pathBar = (list, name) => {
        const stations = stationsOf(list);
        const now = stations.indexOf(STEP_STATION[name]);
        return pathStationsHtml(stations.map((s, i) => ({ id: s, n: i + 1, label: stationShort(s), title: stationName(s),
          state: i < now ? 'done' : i === now ? 'now' : 'next', go: i < now })));
      };
      // v3.14.0 — die nächste Aktion: genau ein gefüllter Knopf je Schritt („Weiter“ bzw. der letzte Knopf; steht oben
      // „Weitermachen bei Schritt …“, ist es dieser, und „Weiter“ ist nicht gefüllt). Er pulsiert einmal, wenn ein Schritt
      // öffnet; ist er noch aus (Frage offen), dann, wenn er angeht. Ein Neuzeichnen im selben Schritt (jede Antwort)
      // pulsiert nicht noch einmal. Die Karten-Bildschirme („Du hast schon Daten“, Startbildschirm der Demo) haben keinen.
      let pulseKey = null;
      let pulsePending = false;
      const highlight = (inSteps, name) => {
        const resume = inSteps ? body.querySelector('[data-act="draft-resume"]') : null;
        next.classList.toggle('btn--primary', !resume);
        const target = !inSteps ? null : resume || next;
        const key = `${state.screen}|${state.path}|${name}|${resume ? 'draft' : ''}`;
        if (key !== pulseKey) { pulseKey = key; pulsePending = !!target; }
        if (pulsePending && target && !target.disabled && !target.hidden) { pulseOnce(target); pulsePending = false; }
      };
      /** @param {string} [focusSel] Element, das den Fokus behält (sonst das erste Feld) */
      const draw = (focusSel) => {
        const inSteps = state.screen === 'steps';
        const list = steps();
        if (state.step > list.length - 1) state.step = list.length - 1;
        const name = list[state.step];
        if (inSteps) {
          // v3.14.0 — im neuen Haus (Einrichten) steht über der Frage nach der Sprache ein Willkommen: was die App tut und
          // dass vor dem Schluss nichts entsteht; kein eigener Schritt, nicht beim Ergänzen, nicht im Assistenten des Mitglieds
          const welcome = name === 'region' && state.path === 'setup'
            ? `<p class="setup-welcome" data-role="setup-welcome">${rich('setup.welcome.text')}</p>` : '';
          body.innerHTML = withArt(name, html[name](), welcome);
          body.dataset.step = name;
          const stations = stationsOf(list);
          progress.textContent = `${t('setup.progress', { n: stations.indexOf(STEP_STATION[name]) + 1, total: stations.length })} · ${stationName(STEP_STATION[name])}`;
          bar.innerHTML = pathBar(list, name);
          bar.dataset.count = String(stations.length);
          bar.setAttribute('aria-label', t(PATH_LABEL_KEY));
          // v3.14.0 (O7, D7) — jeder Knopf mit Grafik; „Weiter“ mit dem Pfeil hinter dem Text
          // v3.14.0 — der Knopf nennt die nächste Station wie die Leiste (in einer Station den nächsten Schritt)
          if (state.step < list.length - 1) setButton(next, ACTION_ICONS.next, t('setup.nextTo', { step: t(nextNameKey(state.path, list, state.step)) }), { after: true });
          else setButton(next, lastGlyph(), lastLabel());
          next.disabled = missing(name);
        } else {
          body.innerHTML = withArt('home', state.screen === 'existing' ? existingScreen() : startScreen());
          body.dataset.step = state.screen;
          progress.textContent = '';
          bar.innerHTML = '';
        }
        stepsBox.hidden = !inSteps;
        // Auch verborgen trägt jeder Knopf einen Namen (Startbildschirm: Weiter und Zurück sind aus)
        if (!inSteps) setButton(next, ACTION_ICONS.next, t('setup.next'), { after: true });
        next.hidden = !inSteps;
        // Zurück: ab dem zweiten Schritt, beim Ergänzen und in der Demo auch vom ersten zum Bildschirm davor
        back.hidden = !inSteps || (state.step === 0 && (state.path === 'setup' || state.path === 'member'));
        setButton(back, ACTION_ICONS.back, t('setup.back'));
        setButton(skip, inSteps ? ACTION_ICONS.cancel : ACTION_ICONS.later, t(inSteps ? 'setup.cancel' : 'setup.later'));
        // „Später weitermachen“ nur in den Schritten einer Installation (die Demo merkt sich nichts Halbes)
        later.hidden = !inSteps || DEMO || state.path === 'demo';
        setButton(later, ACTION_ICONS.later, t('setup.laterKeep'));
        highlight(inSteps, name);   // v3.14.0 — ein gefüllter Knopf, ein Puls je Schritt
        // Fokus aufs erste Feld, nicht auf ⓘ an der Frage
        (focusSel && body.querySelector(focusSel) || body.querySelector('input:not([disabled]), select:not([disabled]), button:not([data-info-toggle])'))?.focus();
      };
      /** Gehe zu einem Ziel außerhalb des Assistenten (nichts gespeichert, die Sprache dieses Besuchs bleibt). */
      const leaveTo = (href) => { close(true, 'navigation'); go(href); };

      const changeLanguage = async (el) => {
        state.language = el.value;
        el.disabled = true;
        try {
          await switchLanguage(state.language);
          utilities = await getUtilities().catch(() => utilities);   // Bezeichnungen vom Server, übersetzt
        } catch (err) { toastErr(err.message); }
        relabel();
        draw(`#${el.id}`);
      };

      body.addEventListener('change', async (e) => {
        const el = e.target;
        // v3.5.0 (N1022) — Sprache: Kataloge nachladen wie die Einstellungen,
        // der Assistent steht sofort in der neuen Sprache (Fokus bleibt am Feld)
        if (el.name === 'setup-lang' || el.name === 'start-lang') { await changeLanguage(el); return; }
        // Land: nur die Angaben darunter neu, das Feld behält den Fokus
        if (el.name === 'setup-country') {
          state.country = el.value;
          const facts = body.querySelector('[data-role="region-facts"]');
          if (facts) facts.innerHTML = factsHtml();   // v3.15.0 (Feinschliff fs3) — offen bei anderem Land: in factsHtml
          return;
        }
        if (el.name?.startsWith('setup-tank-')) return;   // Tankfelder: über „input“, ohne neu zu zeichnen
        if (el.name === 'setup-home') a.home = el.value;
        if (el.name === 'setup-power') a.power = el.checked;
        if (el.name === 'setup-water') a.water = el.checked;
        if (el.name === 'setup-heating') { a.heating = el.value; state.tankErrors = null; }
        if (el.name === 'setup-heat-source') a.heatSource = WAERME_SOURCES.includes(el.value) ? el.value : null;   // v3.14.0
        if (el.name === 'setup-extra') {
          a[el.value] = el.checked;
          // v3.14.0 — PV-Anlage und Balkonkraftwerk schließen sich aus: die eine Wahl nimmt die andere heraus
          if (el.checked && el.value === 'pv') a.balcony = false;
          if (el.checked && el.value === 'balcony') a.pv = false;
        }
        if (el.name === 'setup-level') state.level = el.value;
        if (el.name === 'setup-tech') state.tech = el.checked;   // v3.15.0 (#104)
        if (el.name === 'setup-household') state.persona = el.value;
        if (el.name === 'setup-look') { a.look = el.value; if (a.look === 'see') state.persona = null; }
        if (el.name === 'setup-source') a.source = el.value;
        if (el.name === 'setup-values') a.flow = el.value;
        if (el.name === 'setup-update-check') { state.updateCheck = el.checked; return; }
        // v3.5.1 — der Fokus bleibt am gewählten Feld. Bisher setzte draw() ihn
        // aufs erste Feld; dessen Karte trug den Fokusrahmen und sah am iPad wie
        // eine zweite Auswahl aus. Werte stammen aus festen Listen (a–z, _ , -).
        draw(el.type === 'radio' || el.type === 'checkbox' ? `input[name="${el.name}"][value="${el.value}"]` : undefined);
      });
      // Tankfelder: Werte merken (Zurück behält sie), Fehler am Feld weg, sobald jemand tippt
      body.addEventListener('input', (e) => {
        const el = e.target;
        const m = el.name?.match(/^setup-tank-(capacity|initial|earlierStock|earlierDate)$/);   // v3.14.0 (Tor) — dazu der frühere Bestand
        if (!m) return;
        const u = el.dataset.utility;
        a.tanks[u] = { ...(a.tanks[u] || {}), [m[1]]: el.value };
        // v3.14.0 — „Bestand über der Größe“ hängt an beiden Feldern: Tippen in einem nimmt den Satz am Bestand weg
        const codes = state.tankErrors?.[u] || [];
        const gone = codes.filter(c => tankField(c) === m[1] || c === 'initial_above' || (m[1] === 'capacity' && c === 'earlier_above'));
        if (gone.length) {
          state.tankErrors[u] = codes.filter(c => !gone.includes(c));
          for (const c of gone) {
            const f = body.querySelector(`#setup-tank-${tankField(c)}-${u}`);
            if (f) showFieldError(f, body.querySelector(`#${f.id}-msg`), null);
          }
        }
      });

      body.addEventListener('click', async (e) => {
        const btn = e.target.closest?.('[data-act]');
        if (!btn) return;
        const act = btn.dataset.act;
        if (act === 'path-setup' || act === 'path-demo' || act === 'path-demo-home') {
          state.screen = 'steps';
          state.path = act === 'path-demo' ? 'demo' : act === 'path-demo-home' ? 'demo-home' : 'extend';
          state.step = 0;
          // Stufe 2: der Haushalt passend zu „Mein Zuhause“ geht vor einem früher gewählten
          if (state.path === 'demo-home') state.persona = null;
          if (state.path === 'extend') await loadKeep();
          draw();
          return;
        }
        if (act === 'draft-resume' && state.draft) { await applyDraft(state.draft); relabel(); draw(); return; }
        if (act === 'draft-drop') { clearDraft(); state.draft = null; draw(); return; }
        if (act === 'path-empty') {
          btn.disabled = true;
          try {
            const target = await finishEmpty(state, { start, settings, session, firstRun: firstRun || house.state === 'new' });
            clearDraft();
            leaveTo(target);
          } catch (err) { toastErr(err.message); btn.disabled = false; }
          return;
        }
        // Wege außerhalb: dieselben Seiten wie in den Einstellungen; dort öffnet sich der Dialog
        if (act === 'restore') { clearDraft(); return leaveTo(SOURCE_TARGETS.backup); }
        if (act === 'reset') return leaveTo('#/settings/data?reset=1');
        if (act === 'leave') return leaveTo('#/settings/data?leave=1');
        // v3.12.0 (Paket wegweiser) — der Weg zur Kurzauswahl: speichern wie der Knopf am Schluss, dann dorthin
        if (act === 'way') {
          e.preventDefault();
          state.way = btn.getAttribute('href');
          state.step = steps().indexOf('done');
          next.click();
          return;
        }
        // v3.7.0 — „Auslesen einrichten“ über dem Assistenten; danach zeigt der Schritt den neuen Stand
        if (act === 'reading-setup') {
          reader = await openReadingSetup().catch(() => reader) ?? reader;
          if (body.isConnected) draw(steps()[state.step] === 'values' ? 'input[name="setup-values"][value="docs"]' : 'input[name="setup-source"][value="docs"]');
        }
      });

      // v3.14.0 (O7, D8) — Pfadleiste: eine erledigte Station antippen führt zu ihrem ersten Schritt (Antworten bleiben)
      bar.addEventListener('click', (e) => {
        const stop = e.target.closest?.('[data-act="station"]');
        if (!stop) return;
        const to = steps().findIndex(s => STEP_STATION[s] === stop.dataset.goto);
        if (to < 0 || to >= state.step) return;
        state.step = to;
        draw();
      });

      back.addEventListener('click', () => {
        if (state.step > 0) state.step--;
        else if (DEMO) state.screen = 'start';
        // Beispielhaushalt direkt geöffnet (Übersicht, Hilfe): im neuen Haus zurück zum Anfang des Assistenten
        else if (state.path === 'demo' && house.state === 'new') { state.path = 'setup'; state.step = 0; }
        else state.screen = 'existing';
        draw();
      });
      skip.addEventListener('click', () => {
        // Demo: ohne Wahl gilt das Schaufenster, sonst käme die Frage bei jedem Besuch wieder
        if (DEMO && !demoPersona(true)) setDemoPersona('showcase');
        // v3.14.0 (O6, E2) — Abbrechen speichert nichts, auch keinen Entwurf
        if (state.screen === 'steps' && !DEMO) clearDraft();
        close(null);
      });
      // v3.14.0 (O6, E2) — Später weitermachen: die Antworten bleiben auf diesem Gerät, der Server bekommt nichts
      later.addEventListener('click', () => {
        saveDraft({ path: state.path, state: house.state, step: steps()[state.step], answers: a, language: state.language,
          country: state.country, level: state.level, persona: state.persona });
        close('later');
      });

      /** Tankangaben prüfen, bevor es weitergeht (Fehler am Feld, wie der Server sie meldet); beide leer = später. */
      const tanksValid = () => {
        const errors = {};
        for (const u of tanks()) {
          const { missing: lack } = tankInput(a.tanks[u], state.today);
          if (lack.length) errors[u] = lack;
        }
        state.tankErrors = Object.keys(errors).length ? errors : null;
        if (!state.tankErrors) return true;
        const [u, lack] = Object.entries(errors)[0];
        draw(`#setup-tank-${tankField(lack[0])}-${u}`);
        return false;
      };

      next.addEventListener('click', async () => {
        const list = steps();
        const name = list[state.step];
        if (missing(name)) return;
        if (name === 'utilities' && !tanksValid()) return;
        // Hast du schon Daten? — die Sicherung dieser App: einspielen, nichts weiter gefragt und nichts gespeichert
        if (name === 'source' && a.source === 'backup') { clearDraft(); leaveTo(SOURCE_TARGETS.backup); return; }
        if (state.step < list.length - 1) {
          state.step++;
          if (list[state.step] === 'done') await loadKeep();
          draw();
          return;
        }
        next.disabled = true;
        try {
          if (state.path === 'member') {
            await finishMember(state, { start, session, level: levelNow() });
            close(true, 'navigation');
            return;
          }
          if (state.path === 'demo' || state.path === 'demo-home' || a.look === 'see') {
            // U-A: die Antworten aus 1 und 2 bleiben als Entwurf; „Jetzt mein Haus einrichten“ macht bei „Daten“ weiter
            if (a.look === 'see') saveDraft({ path: 'setup', state: house.state, after: 'demo', step: 'source',
              answers: { ...a, look: 'setup' }, language: state.language, country: state.country, level: null, persona: null });
            const done = await finishDemo(state, { start, settings, session, level: levelNow() });
            if (done) close(true, 'navigation');
            else { if (a.look === 'see') clearDraft(); next.disabled = false; return; }
            if (DEMO) location.reload();   // v3.12.0 — die Demo lädt mit dem gewählten Haushalt neu
            return;
          }
          const target = await finishSetup(state, {
            start, settings, countries, session, utilities, house, chosen: chosen(), kept: kept(), level: levelNow(),
            tanks: tanks(),
          });
          clearDraft();
          // Lektion 64: Wer schließt und sofort navigiert, schließt mit 'navigation'
          close(true, 'navigation');
          go(target);
        } catch (err) {
          // v3.14.0 — ein Bestand über der Größe (`above_capacity`: die Arten) geht denselben Weg wie ein fehlendes Feld,
          // mit dem Code `initial_above` am Feld „Bestand“ (eigener Satz); die Meldung des Servers bleibt
          if (err?.code === 'errors.household.tankAboveCapacity' && Array.isArray(err.detail?.above_capacity)) {
            err = { message: err.message, code: 'errors.household.tankDetails',
              detail: { missing: Object.fromEntries(err.detail.above_capacity.map(u => [u, ['initial_above']])) } };
          }
          // v3.14.0 (Tor) — der frühere Bestand (422, `detail.earlier`: je Art das Feld) ebenso, am Feld des früheren Bestands
          if (err?.detail?.earlier && typeof err.detail.earlier === 'object') {
            err = { message: err.message, code: 'errors.household.tankDetails',
              detail: { missing: Object.fromEntries(Object.entries(err.detail.earlier).map(([u, c]) => [u, [String(c)]])) } };
          }
          // Tank halb ausgefüllt (Server): zurück zum Schritt „Womit?“, Fehler am Feld
          if (err?.code === 'errors.household.tankDetails' && err.detail?.missing) {
            state.tankErrors = err.detail.missing;
            state.step = list.indexOf('utilities');
            const [u, lack] = Object.entries(state.tankErrors)[0] || [];
            draw(u ? `#setup-tank-${tankField(lack?.[0])}-${u}` : undefined);
          } else {
            next.disabled = false;
          }
          toastErr(err.message);
        }
      });
      // „Jetzt mein Haus einrichten“: den Entwurf ohne Rückfrage fortsetzen
      if (resume && state.draft) applyDraft(state.draft).then(() => { relabel(); draw(); }).catch(() => draw());
      else if (state.path === 'extend' && state.screen === 'steps') loadKeep().finally(() => draw());
      else draw();
    },
  });
  // Abgebrochen (Abbrechen, ×, Escape, Zurück-Taste): die Sprache wie vorher; „Später weitermachen“ behält sie
  ctrl.closedPromise.then((done) => {
    if (done !== true && done !== 'later' && getLocale() !== start.language) switchLanguage(start.language).catch(() => {});
  });
}

/**
 * v3.5.0 (N1022) — Hat dieses Gerät (bzw. die angemeldete Person) eine eigene
 * Sprache, zieht sie mit; sonst folgt es ohnehin der Installation.
 */
function syncOwnLanguage(lang, session) {
  if (session?.user && session.mode !== 'off') {
    if (session.user.prefs?.language || !canAdmin()) api.updateMe({ language: lang }).catch(() => {});
  } else if (deviceLanguage()) {
    setDeviceLanguage(lang);
  }
}

/**
 * Standardsprache der Installation (Jahresbericht, CSV, neue Geräte): nur bei einem Wechsel. Nur Verwalter kommen hierher
 * (Mitglieder schließen seit v3.14.0 über finishMember ab, s. pathFor); der Server prüft die Rolle ohnehin.
 */
const languagePatch = (state, { start, settings }) =>
  (state.language !== start.language && state.language !== settings.language ? { language: state.language } : {});

/**
 * v3.14.0 (O2, O6) — Haus einrichten oder ergänzen: erst die Zähler (die einzige Prüfung, idempotent, ergänzt nur),
 * dann Land, Einstellungen, Stufe. Gespeichert wird nur, was sich geändert hat. Nur Verwalter kommen hierher (Mitglieder
 * schließen über finishMember ab, s. pathFor); der Server prüft die Rolle ohnehin.
 * @returns {Promise<string>} Adresse, zu der es danach geht
 */
async function finishSetup(state, { start, settings, countries, session, utilities, chosen, kept, level, tanks }) {
  const a = state.answers;
  const order = utilities.map(u => u.key);
  const active = [...new Set([...chosen, ...kept])].sort((x, y) => order.indexOf(x) - order.indexOf(y));
  let saved = active;
  const body = { utilities: active };
  if (tanks.length) {
    body.tanks = Object.fromEntries(tanks.map(u => {
      const { capacity, initial, earlier, later } = tankInput(a.tanks[u], state.today);
      // v3.14.0 (Tor) — der Bestand an einem früheren Tag, wenn angegeben (der Server legt den Tank damit an)
      return [u, later ? {} : { capacity, initial, ...(earlier ? { earlier } : {}) }];
    }));
  }
  // v3.14.0 — Balkonkraftwerk: der neue Zähler der PV-Erzeugung bekommt den Haken (ein vorhandener bleibt, wie er ist)
  if (plugInFor(a) && active.includes('pv_erzeugung')) body.plug_in = true;
  const res = await api.householdSetup(body);
  if (Array.isArray(res?.active_utilities)) saved = res.active_utilities;
  // Land über denselben Weg wie die Einstellungen (nur bei einem Wechsel)
  if (state.country !== start.country) await saveRegion({ country: state.country, profile: true }, countries);
  const p = personaFor(a);
  const source = state.path === 'setup' ? sourceFor(a.source, householdImportOffered()) : undefined;
  // v3.14.0 — die Heizung auch als „Heizwärme kommt aus“ (Haushalt → Gebäude: CO₂ der Heizwärme, Heizstrom am
  // Hauptzähler), nur wenn dort nichts eingetragen ist; eine Angabe von Hand bleibt. Nur beim Einrichten (wie
  // `setup_source`): Beim Ergänzen ist die Heizung aus den Arten vorbelegt (Gas vor Wärmepumpe), nicht beantwortet.
  // v3.14.0 — die Quelle der Heizwärme ist eine eigene Antwort (Unterfrage, vorgewählt „Weiß ich nicht“) und gilt auch beim
  // Ergänzen; dieselbe Regel nennt die Zeile in „Fertig“ (heatSourceWritten)
  const heatSource = heatSourceWritten(state, settings);
  // v3.14.0 — die Wohnform als Gebäudetyp, nur beim Einrichten und nur, solange keiner gespeichert ist (`suggested_keys`;
  // ein älterer Server ohne die Liste: nichts)
  const building = state.path === 'setup' && Array.isArray(settings.suggested_keys) && settings.suggested_keys.includes('gebaeudetyp')
    ? buildingTypeFor(a) : null;
  await saveSettings({
    // Auch nach POST /api/household/setup: so kennt der Zwischenspeicher die Arten (Seitenleiste, Ansichten)
    active_utilities: saved,
    ...(tenancyFor(a) ? { wohnverhaeltnis: tenancyFor(a) } : {}),
    ...(heatSource ? { waerme_energietraeger: heatSource } : {}),
    ...(building ? { gebaeudetyp: building } : {}),
    ...(p ? { setup_persona: p } : {}),
    setup_way: wayFor(a.flow),   // v3.14.0 (O6) — laufend, für die Liste „Erste Schritte“
    ...(source !== undefined ? { setup_source: source } : {}),   // einmalig (nur beim Einrichten gefragt)
    setup_equipment: equipmentFor(a),   // v3.14.0 (O5) — Messkonzept empfohlen: dieselbe Regel in der Liste
    setup_pending: false,
    // v3.14.0 — in der App für Home Assistant aktualisiert Home Assistant („Automatische Updates“): kein eigener Hinweis
    ...(!inHomeAssistant() ? { update_check: !!state.updateCheck } : {}),
    // v3.15.0 (#104, E75 F5b) — Weg über Dokumente bei ausgeblendetem Posteingang: Die Wahl blendet ihn wieder ein
    ...(!inboxShown(settings) && (wayFor(a.flow) === 'docs' || source === 'docs') ? { inbox_hidden: false } : {}),
    ...languagePatch(state, { start, settings }),
  });
  if (state.language !== start.language) syncOwnLanguage(state.language, session);
  await saveLevel(level);
  await saveTechChoice(state, { haWay: a.flow === 'ha' });   // v3.15.0 (#104; L-A3 F9: der Weg Home Assistant schaltet ein)
  // v3.12.0 (Paket wegweiser) — der Link zur Kurzauswahl geht vor, dann der einmalige Weg (Umzug, Posteingang)
  if (state.way) return state.way;
  if (source && SOURCE_TARGETS[source] && source !== 'none') return SOURCE_TARGETS[source];
  return VALUE_WAYS[a.flow] || VALUE_WAYS.hand;
}

/**
 * v3.14.0 (O2, O6 E3) — Ohne Fragen leer anfangen: keine Fragen, keine Zähler, **keine Art eingeschaltet** (gespeicherte
 * leere Wahl; die Liste „Erste Schritte“ führt zuerst zur Wahl). Sprache und Land wie erkannt (eine andere Sprache vom
 * ersten Schritt gilt), Stufe beim Erststart Einsteiger, sonst wie eingestellt.
 * @returns {Promise<string>}
 */
async function finishEmpty(state, { start, settings, session, firstRun }) {
  await saveSettings({ setup_pending: false, active_utilities: [], ...languagePatch(state, { start, settings }) });
  if (state.language !== start.language) syncOwnLanguage(state.language, session);
  if (firstRun) await saveLevel('beginner');
  return '#/';
}

/** v3.14.0 (O6) — Meine Einstellungen (Mitglied): die eigene Sprache und Stufe, nichts am Haushalt. */
async function finishMember(state, { start, session, level }) {
  if (state.language !== start.language) syncOwnLanguage(state.language, session);
  await saveLevel(level);
  await saveTechChoice(state);   // v3.15.0 (#104) — die eigene Wahl wie die Stufe
}

/**
 * v3.15.0 (#104) — „Technik und Anbindungen zeigen“ speichern, wenn jemand den Schalter geändert hat (sonst gilt die
 * Vorgabe). (L-A3 F9) Mit dem Weg Home Assistant (`haWay`, nur Einrichten und Ergänzen) als eigene Wahl „an“, solange
 * der Schalter im Schritt „Stufe“ unberührt blieb.
 */
async function saveTechChoice(state, { haWay = false } = {}) {
  const tech = typeof state.tech === 'boolean' ? state.tech : haWay ? true : null;
  if (tech !== null) await saveTech(tech);
}

/**
 * v3.14.0 (O2) — Beispielhaushalt ansehen. In der Demo merkt sich der Browser Haushalt, Sprache und Stufe. In einer
 * Installation fragt lib/demo.js zuerst (bei vorhandenen Daten), dann erst speichert der Assistent Sprache und Stufe
 * (der Server behält sie beim Einspielen) und spielt den Haushalt ein; die App lädt danach neu.
 * Abgebrochen: nichts gespeichert, der Assistent bleibt offen (Bruchstelle 7).
 * @returns {Promise<boolean>}
 */
async function finishDemo(state, { start, settings, session, level }) {
  if (DEMO) {
    if (state.language !== start.language) setDemoLanguage(state.language);
    setDemoPersona(state.persona);
    await saveLevel(level);
    await saveTechChoice(state);   // v3.15.0 (#104)
    return true;
  }
  if (!canAdmin()) return false;
  return loadDemo({
    persona: state.persona,
    beforeImport: async () => {
      const patch = languagePatch(state, { start, settings });
      if (Object.keys(patch).length) await saveSettings(patch);
      if (state.language !== start.language) syncOwnLanguage(state.language, session);
      await saveLevel(level);
      await saveTechChoice(state);   // v3.15.0 (#104) — der Server behält die Wahl beim Einspielen (DemoService)
    },
  });
}

/** v3.14.0 (O6, U-A) — „Jetzt mein Haus einrichten“ (Dialog „Verlassen“, RESUME_KEY): ohne Rückfrage weitermachen. */
function takeResume() {
  try { const on = sessionStorage.getItem(RESUME_KEY) === '1'; sessionStorage.removeItem(RESUME_KEY); return on; } catch { return false; }
}

/**
 * Beim Start: nur ein neues Haus (`household_state.state` = `new`) oder die öffentliche Demo ohne gewählten
 * Beispielhaushalt. v3.14.0 (O6, Triage) — ein eingerichtetes, wiederhergestelltes oder Beispiel-Haus stört kein
 * Assistent mehr; „Neu einrichten“ in den Einstellungen öffnet ihn jederzeit (dort als Ergänzen).
 */
export async function maybeStartSetup(session) {
  if (DEMO) {
    if (!demoPersona(true)) openSetupWizard({ session, firstRun: true });
    return;
  }
  const s = await getSettings().catch(() => null);
  const hs = s?.household_state?.state;
  // v3.14.0 — „Jetzt mein Haus einrichten“ mit „Zum Stand davor“ (demo-leave.js): Ist das eigene Haus zurück und die
  // Grundlagen sind offen, ergänzt der Assistent (wie „Neu einrichten“); ein eingerichtetes Haus zeigt die Übersicht
  const resume = takeResume();
  if (hs ? hs !== 'new' : !s?.setup_pending) {
    if (resume && hs === 'setup' && sessionRole() === 'admin') openSetupWizard({ session });
    return;
  }
  if (!hs) {
    // älterer Server ohne Zustand: wie bis O5 nur mit leerem Haus
    const status = await api.demoStatus().catch(() => null);
    if (status && !status.is_empty) return;
  }
  if (sessionRole() !== 'admin') return;   // ein neues Haus richtet der Verwalter ein
  openSetupWizard({ session, firstRun: true, resume });
}
