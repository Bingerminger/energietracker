// =====================================================================
// v3.14.0 (Onboarding O3) — Liste „Erste Schritte“: die Regeln.
//
// Rein (ohne Server, ohne Katalog, ohne DOM): aus dem Stand des Haushalts
// (`facts`, lib/onboarding.js lädt ihn) wird die Liste mit Status je Punkt.
// Leitsatz: von einfach zu kompliziert begleiten, Nutzer wissen immer, wo sie
// sind. Die Liste hakt sich selbst ab; nichts wird von Hand angekreuzt.
//
// Gruppen (nach Stufe, die eigene ist „Du bist hier“):
//   basics   Grundlagen — zählen für den Kopf-Hinweis „Einrichtung n von m“
//   advanced Erfahren   — Ort, Eigenverbrauch eines Balkonkraftwerks (v3.14.0), Abrechnungsjahr und Abschlag,
//                         Erinnerungen, Mietverhältnis
//   expert   Experte    — Messkonzept, Viertelstunden, KI (experimentell)
//   ways     Nach Weg   — Posteingang, Home Assistant, Umzug (wie die Werte in die App kommen)
//
// Status je Punkt:
//   done      geschafft
//   next      als Nächstes (genau einer: der erste offene Punkt dort, wo man gerade steht)
//   open      offen, kann beginnen
//   blocked   kann noch nicht beginnen (`reason`: was fehlt, z. B. needsMeter)
//   waiting   wartet: es fehlt nur noch Zeit (v3.14.0, Tor; waitsForTime); zählt wie geschafft
//   optional  freiwillig; zählt nicht
// v3.15.0 (#117) — `settled` am Punkt „zweiter Stand“: offen, zählt aber wie geschafft, sobald die übrigen Grundlagen
// stehen (eingerichtet bleibt eingerichtet)
//
// Home Assistant steht in der Gruppe Experte; wer Home Assistant schon nutzt (verbunden,
// ein Zähler mit Alias) oder ihn als laufenden Weg gewählt hat (`setup_way`), findet ihn unter
// „Nach Weg“ — ein Punkt erscheint nie zweimal.
//
// v3.14.0 (O6b) — vor den Grundlagen die Gruppe `restore` „Wieder in Betrieb“ (nur Verwalter,
// solange der Merker `restore_followup` nach dem Einspielen steht; restoreSteps unten) und die
// Verbindungen als Punkte (Personen und Zugänge, Benachrichtigungen, evcc; connectionSteps).
// Ein Punkt mit `free` zählt nicht, auch wenn er „kann noch nicht beginnen“ zeigt.
// =====================================================================

export const GROUPS = ['restore', 'basics', 'advanced', 'expert', 'ways'];
/**
 * v3.15.0 (#104, E75 F1/F7) — Punkte der Technik und Anbindungen: Home Assistant, KI, evcc, Benachrichtigungen (an
 * Home Assistant) und Personen mit Zugang (Anmeldung). Sie folgen dem Schalter statt der Stufe.
 */
export const TECH_STEPS = ['homeAssistant', 'ai', 'evcc', 'notifications', 'people'];
export const LEVEL_GROUP = { beginner: 'basics', advanced: 'advanced', expert: 'expert' };
const NEXT_LEVEL = { beginner: 'advanced', advanced: 'expert', expert: null };
const RANK = { beginner: 0, advanced: 1, expert: 2 };
const GROUP_RANK = { restore: -1, basics: 0, advanced: 1, expert: 2 };   // v3.14.0 (O6b) — „Wieder in Betrieb“ immer offen
/** Zur Miete zahlt man diese Arten meist über die Nebenkosten: ein eigener Vertrag ist dann freiwillig. */
export const RENT_VIA_LANDLORD = ['wasser', 'fernwaerme'];
/** Rollen eines Stromzählers, die ein Gerät neben dem Haushalt messen (Messkonzept). */
const DEVICE_ROLES = ['heat_pump', 'ev_charger'];

/**
 * Ist das Messkonzept eingerichtet? Zählwerk (OBIS), Unterzähler, Gruppe, Gerät oder mehr als ein Stromzähler.
 * v3.14.0 (Nacharbeit Merge O4+O5) — eine Regel für die Liste (Punkt geschafft) und den Assistenten „Messkonzept“
 * (danach sprechen die Zähler, nicht mehr die Antworten aus „Womit?“).
 * @param {object[]} strom  Stromzähler
 */
export function conceptSetUp(strom = []) {
  return strom.length > 1 || strom.some(m => m.obis || m.parent_meter_id || m.meter_group_id || DEVICE_ROLES.includes(m.role));
}

/**
 * v3.14.0 (Onboarding O5) — Ausstattung, nach der der Einrichtungsassistent fragt und die er als Einstellung
 * `setup_equipment` speichert (SettingsService::SETUP_EQUIPMENT): Wärmepumpe, Speicher, E-Auto, PV.
 */
export const EQUIPMENT = ['heat_pump', 'battery', 'ev', 'pv'];

/**
 * v3.15.0 (B-49) — Heizt der Haushalt mit eigenem Strom? „Heizwärme kommt aus: Strom“ und kein aktiver Heizwärme-Zähler
 * mit der Rolle „Verbrauch“ (fehlt die Rolle, ist es „Verbrauch“). Misst einer die Wärme, kommt sie von außen (zur Miete
 * mit zentraler Wärmepumpe im Haus). Nur eine genutzte Heizwärme zählt (`active_utilities`; leer oder fehlend: alle).
 * Dieselbe Regel wie UtilityWeather::heatsWithOwnPower am Server.
 * @param {object} settings
 * @param {object[]} heatMeters Zähler der Heizwärme
 */
export function heatsWithOwnPower(settings, heatMeters = []) {
  if (settings?.waerme_energietraeger !== 'strom') return false;
  const active = settings?.active_utilities;
  if (Array.isArray(active) && active.length && !active.includes('waerme')) return true;
  // Rolle wie Utilities::roleOf: alles außer der Wärmemenge der Wärmepumpe ist „Verbrauch“ (auch fehlend oder unbekannt)
  return !(heatMeters || []).some(x => x && x.active !== false && x.role !== 'heat_pump_output');
}

/**
 * v3.14.0 (Onboarding O5) — Ausstattung des Haushalts aus dem Stand: was der Assistent gespeichert hat
 * (`setup_equipment`) und was die Zähler schon zeigen (Rollen des Messkonzepts, Heizung mit Strom).
 * @param {{settings?: object, meters?: Object<string, object[]>}} f
 * @returns {string[]} Teilmenge von EQUIPMENT
 */
export function equipmentOf(f) {
  const out = new Set((Array.isArray(f?.settings?.setup_equipment) ? f.settings.setup_equipment : []).filter(e => EQUIPMENT.includes(e)));
  const m = (k) => f?.meters?.[k] || [];
  if (m('strom').some(x => x.role === 'heat_pump') || m('waerme').some(x => x.role === 'heat_pump_output')
    || heatsWithOwnPower(f?.settings, m('waerme'))) out.add('heat_pump');
  if (m('strom').some(x => x.role === 'ev_charger')) out.add('ev');
  if (m('pv_erzeugung').some(x => String(x.role || '').startsWith('battery_'))) out.add('battery');
  return EQUIPMENT.filter(e => out.has(e));
}

/**
 * v3.14.0 (Onboarding O5) — Ist das Messkonzept empfohlen? Die eine Regel für den Assistenten (conceptStepFor) und
 * die Liste „Erste Schritte“: Strom mit PV (Einspeisung oder Erzeugung), Wärmepumpe, Speicher oder E-Auto, auch zur
 * Miete und in der Wohnung. Ohne gespeicherte Ausstattung (Bestand, Beispielhaushalt) zählt wie bis v3.13 der
 * Haushalt „Eigenheim modern“.
 * v3.14.0 — `plugIn`: die PV-Erzeugung ist ein Balkonkraftwerk (Haken am Zähler bzw. die Antwort im Assistenten). Allein
 * empfiehlt es das Messkonzept nicht: Es hat keinen Einspeisezähler, und das Messkonzept legte mit PV ein
 * Einspeise-Zählwerk an. Mit Einspeisung, Wärmepumpe, Speicher oder E-Auto bleibt es empfohlen.
 * @param {{utilities?: string[], equipment?: string[], persona?: string|null, plugIn?: boolean}} o
 */
export function conceptRecommended({ utilities = [], equipment = [], persona = null, plugIn = false } = {}) {
  const u = utilities || [];
  if (!u.includes('strom')) return false;
  if (u.includes('pv_einspeisung') || (u.includes('pv_erzeugung') && !plugIn)) return true;
  if ((equipment || []).some(e => EQUIPMENT.includes(e))) return true;
  return persona === 'eigenheim-modern';
}

/**
 * v3.14.0 — Rechnet die App mit dem angenommenen Eigenverbrauch eines Balkonkraftwerks? Ja, wenn ein Zähler der
 * PV-Erzeugung den Haken „Balkonkraftwerk“ trägt (`plug_in`) und es keinen Einspeisezähler gibt: dieselbe Bedingung wie
 * PvSummaryService (Einstellung `pv_assumed_self_consumption_pct`). Dann zeigt die Liste „Eigenverbrauch annehmen“.
 * @param {Object<string, object[]>} meters  Zähler je Art (in Betrieb)
 */
export function plugInAssumed(meters = {}) {
  return (meters?.pv_erzeugung || []).some(m => m?.plug_in === true) && !(meters?.pv_einspeisung || []).length;
}

/**
 * v3.14.0 — Ist Home Assistant verbunden? Die eine Regel des Servers (Services\HomeAssistant\ReadMarker): ein Token ist
 * angelegt oder Home Assistant hat in den letzten 7 Tagen gelesen; GET /api/auth/token liefert sie als `connected`. Die
 * Zeile in „Verbindungen“ und der Punkt „Home Assistant verbinden“ lesen sie hier, der Hauszustand auf dem Server
 * (HouseholdService::connections) dieselbe; tests/fixtures/ha-connected.json hält die Fälle gleich. Ein älterer Server ohne
 * `connected`: der Token wie bis dahin.
 * @param {{enabled?: boolean, connected?: boolean}|null} status  GET /api/auth/token
 */
export function haConnected(status) {
  if (!status || typeof status !== 'object') return false;
  return typeof status.connected === 'boolean' ? status.connected : !!status.enabled;
}

/**
 * Aktive Verbrauchsarten in der Reihenfolge der SSOT.
 * v3.14.0 (O6, E3) — GET /api/settings liefert die Liste aufgelöst (SettingsService::activeUtilities, eine Regel);
 * eine leere Liste heißt „keine Art gewählt“ (leer angefangen). Ohne Liste (Stand ohne Einstellungen) alle.
 * @param {object} settings
 * @param {Array<{key: string}>} utilities
 */
export function activeKeys(settings, utilities) {
  const keys = (utilities || []).map(u => u.key);
  if (!Array.isArray(settings?.active_utilities)) return keys;
  return keys.filter(k => settings.active_utilities.includes(k));
}

/**
 * @typedef {object} Facts
 * @property {Array<object>} utilities  wie /api/utilities (key, label, reading_kind, has_contracts, accounting_kind, has_advance_payment_contracts)
 * @property {string[]} active          aktive Arten (activeKeys)
 * @property {Object<string, object[]>} meters  Zähler je Art, nur in Betrieb
 * @property {Object<string, {count: number, period?: boolean, last?: string|null}>} readings  Ablesungen je Zähler-ID (Zeiträume zählen wie ein Stand); `last`: Tag des letzten Stands
 * @property {string|null} [today]      v3.14.0 (Tor) — der heutige Tag (JJJJ-MM-TT), für „wartet“; ohne ihn wartet nichts
 * @property {Object<string, number>} deliveries  Lieferungen je Lieferart
 * @property {Object<string, {count: number, advance?: boolean}>} contracts  echte Verträge (keine Angebote) je Art, `advance`: mit Abschlag
 * @property {object} settings           wohnverhaeltnis, setup_persona, setup_way, setup_source, setup_equipment, default_keys, waerme_energietraeger, ocr_endpoint, inbox_cloud_enabled, mcp_enabled
 * @property {boolean|null} [locationDefault]  Standort steht noch auf der Vorgabe des Landes
 * @property {number|null} [reminders]   Termine
 * @property {number|null} [tenancies]   Mietverhältnisse
 * @property {number|null} [intervals]   Viertelstundenreihen der Zähler
 * @property {number|null} [inbox]       Dokumente im Posteingang
 * @property {{connected: boolean, enabled?: boolean, last_used_at?: string|null, last_read_at?: string|null}|null} [ha]  Home Assistant (nur Verwalter lesen es); `connected` nach haConnected (v3.14.0: Token oder in den letzten 7 Tagen gelesen)
 * @property {boolean} [login]           v3.14.0 (O6b) — Anmeldung eingeschaltet (Passwort oder Proxy)
 * @property {{accounts: number, without: string[]}|null} [people]  v3.14.0 (O6b) — Zugänge, Namen der Personen ohne Zugang (nur Verwalter)
 * @property {Array<{scope: string, created_at?: string, last_used_at?: string|null}>|null} [aiKeys]  v3.14.0 (O6b) — API-Schlüssel (nur nach dem Einspielen geladen)
 * @property {Object<string, {rate: boolean, start: string|null}>} [tanks]  v3.14.0 (Tor) — je Tank mit Lieferung: Rate im Tankbuch, Start (nur die ganze Liste)
 */

/**
 * v3.14.0 (Tor) — Braucht der zweite Stand einer Art nur noch Zeit? Ja, wenn sie genau einen Stand hat (kein Zeitraum;
 * ein Zähler ohne Stand zählt nicht mit) und dessen Ablesung noch nicht fällig ist (readingDueOn, dieselbe Regel wie
 * „Ablesung fällig“ in „Zu tun“). Bis dahin gibt es nichts zu tun: Der nächste Stand kommt mit der nächsten Ablesung,
 * und „Zu tun“ erinnert daran. Dieselbe Regel zählt der Server (HouseholdService::basicsFrom mit
 * AgendaService::readingDue), tests/fixtures/onboarding-basics.json hält beide gleich.
 * @param {object[]} meterList  Zähler der Art
 * @param {Object<string, {count: number, period?: boolean, last?: string|null}>} readings
 * @param {string|null} today
 * @param {object} [settings]  `alert_days_since_reading`
 */
export function waitsForTime(meterList, readings, today, settings = {}) {
  if (!today) return false;
  let one = false;
  for (const m of meterList || []) {
    const s = readings?.[m.id] || { count: 0 };
    const n = s.count || 0;
    if (!n && !s.period) continue;
    if (n !== 1 || s.period) return false;
    const due = readingDueOn(s.last, settings);
    if (!due || today >= due) return false;   // „Zu tun“ meldet „Ablesung fällig“
    one = true;
  }
  return one;
}

/**
 * v3.14.0 (Tor) — so viele Tage braucht eine Verbrauchsrate eines Tanks mindestens zwischen zwei bekannten Beständen
 * (DeliveryConsumptionService::MIN_CALIBRATION_DAYS; tests/onboarding.test.mjs hält beide gleich).
 */
export const TANK_RATE_DAYS = 14;

/**
 * v3.14.0 (Tor) — Wartet „Tank und erste Lieferung“ auf den nächsten Peilstand? Ja, wenn das Tankbuch (GET …/stock-history,
 * `calibration`) für keinen Tank der Art eine Rate hat: Ein Tank, der heute beginnt, und eine Lieferung davor ergeben noch
 * keinen Verbrauch („Lieferungen vor dem Start stecken im Anfangsbestand“). Den Verbrauch bringt ein Peilstand frühestens
 * TANK_RATE_DAYS nach dem Start; der Tag kommt vom frühesten Start. Ohne Angaben aus dem Tankbuch (`tanks` fehlt, etwa beim
 * Kopf-Hinweis oder einem älteren Server) wartet nichts, wie bisher. Die Zahl der Grundlagen ändert sich nicht: „wartet“
 * zählt wie „geschafft“, der Server (HouseholdService::basicsFrom) zählt den Punkt mit Tank und Lieferung als geschafft.
 * @param {object[]} meterList  Tanks der Art
 * @param {Object<string, {rate: boolean, start: string|null}>|undefined} tanks
 * @returns {string|null} JJJJ-MM-TT, ab dem ein Peilstand eine Rate ergibt, oder null (wartet nicht)
 */
export function tankWaitsFrom(meterList, tanks) {
  if (!tanks || typeof tanks !== 'object') return null;
  const known = (meterList || []).map(m => tanks[m.id]).filter(x => x && typeof x === 'object');
  if (!known.length || known.length < (meterList || []).length || known.some(x => x.rate !== false)) return null;
  const starts = known.map(x => x.start).filter(d => /^\d{4}-\d{2}-\d{2}$/.test(String(d || ''))).sort();
  if (!starts.length) return null;
  const [y, m, d] = starts[0].split('-').map(Number);
  return new Date(Date.UTC(y, m - 1, d + TANK_RATE_DAYS)).toISOString().slice(0, 10);
}

/**
 * Zählt für „fertig“: geschafft oder wartet (es fehlt nur noch Zeit). v3.15.0 (#117) — dazu ein Punkt mit `settled`:
 * der zweite Stand, wenn die übrigen Grundlagen stehen (er bleibt offen und erinnert, zählt aber).
 */
const counts = (item) => item.status === 'done' || item.status === 'waiting' || item.settled === true;

/**
 * v3.14.0 (Tor) — Ab wann „Zu tun“ an die nächste Ablesung erinnert: „Ablesung fällig“ gilt, sobald seit dem letzten
 * Stand mehr Tage vergangen sind als `alert_days_since_reading` (mindestens 1, Vorgabe 45), also ab Stand + Tage + 1
 * (dieselbe Regel wie AgendaService::events; AgendaServiceTest prüft Tag + 45 und + 46).
 * @param {string} last  JJJJ-MM-TT
 * @param {object} settings
 * @returns {string|null} JJJJ-MM-TT
 */
export function readingDueOn(last, settings = {}) {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(last || ''));
  if (!m) return null;
  const v = Number.parseInt(settings?.alert_days_since_reading, 10);
  const days = Math.max(1, Number.isFinite(v) ? v : 45);
  return new Date(Date.UTC(+m[1], +m[2] - 1, +m[3] + days + 1)).toISOString().slice(0, 10);
}

/**
 * Die Liste aus dem Stand.
 * @param {Facts} f
 * @param {{level?: string, role?: string, tech?: boolean}} [o]  tech (v3.15.0, #104): Technik und Anbindungen zeigen
 * @returns {{items: object[], groups: object[], basics: {done: number, total: number, complete: boolean},
 *            here: string, next: object|null, more: {level: string}|null}}
 */
export function deriveSteps(f, { level = 'beginner', role = 'admin', tech } = {}) {
  const lvl = RANK[level] === undefined ? 'beginner' : level;
  // v3.15.0 (#104) — „Technik und Anbindungen zeigen“; ohne Angabe die Vorgabe aus der Stufe (lib/levels.js techDefault)
  if (typeof tech !== 'boolean') tech = lvl !== 'beginner';
  const admin = role !== 'member';
  const U = new Map((f?.utilities || []).map(u => [u.key, u]));
  const act = (f?.active || []).filter(k => U.has(k));
  const settings = f?.settings || {};
  const meters = (k) => (f?.meters?.[k] || []);
  const isDelivery = (k) => U.get(k)?.reading_kind === 'delivery';
  const stand = (m) => f?.readings?.[m.id] || { count: 0, period: false };
  const hasFirst = (k) => meters(k).some(m => stand(m).count >= 1 || !!stand(m).period);
  const hasSecond = (k) => meters(k).some(m => stand(m).count >= 2 || !!stand(m).period);
  const contracts = (k) => f?.contracts?.[k] || { count: 0, advance: false };
  const cum = act.filter(k => !isDelivery(k));
  const del = act.filter(isDelivery);
  const rent = settings.wohnverhaeltnis === 'miete';
  const allMeters = Object.values(f?.meters || {}).flat();

  const items = [];
  const add = (group, it) => items.push({ group, utility: null, reason: null, params: {}, ...it });

  // ── Grundlagen ──────────────────────────────────────────────────────
  // Arten und Zähler: jede aktive Art hat einen Zähler (Lieferarten: einen Tank)
  // Dieselben Regeln zählt der Server für den Zustand des Hauses (HouseholdService::basicsFrom); beide prüft
  // tests/fixtures/onboarding-basics.json.
  const noMeter = act.filter(k => meters(k).length === 0);
  // v3.14.0 (O2+O3) — ganz ohne Zähler: erst die Arten wählen, und der Punkt sagt das (`stage: 'choose'`); sonst gleich
  // zum Zähler der ersten Art ohne. v3.14.0 (O6, E3) — „erst wählen“ heißt: keine Art gewählt (leer angefangen) oder nur
  // die Vorgabe, die niemand gewählt hat (`default_keys`), ohne Zähler; eine gewählte Art ohne Zähler führt zum Zähler.
  const defaults = Array.isArray(settings.default_keys) && settings.default_keys.includes('active_utilities');
  const choose = act.length === 0 || (defaults && noMeter.length === act.length);
  // v3.14.0 (O6, E1) — eine Lieferart ohne Tank führt ihr eigener Punkt zum Tank (unten, `stage: 'tank'`), nicht dieser
  const missing = noMeter.filter(k => !isDelivery(k));
  add('basics', {
    id: 'household', status: choose || missing.length ? 'open' : 'done',
    href: choose ? '#/household/utilities' : `#/household/meters?art=${missing[0] || act[0] || ''}`,
    params: { missing, stage: choose ? 'choose' : missing.length ? 'meters' : null },
  });
  // erster Stand je kumulativer Art
  for (const k of cum) {
    const has = meters(k).length > 0;
    add('basics', { id: 'firstReading', utility: k, status: hasFirst(k) ? 'done' : has ? 'open' : 'blocked',
      reason: has ? null : 'needsMeter', href: '#/zaehlerstaende' });
  }
  // Tank und erste Lieferung je Lieferart (Heizöl, Pellets): ohne Tank führt der Punkt zum Tank
  for (const k of del) {
    const tank = meters(k).length > 0;
    const delivered = (f?.deliveries?.[k] || 0) > 0;
    // v3.14.0 (Tor) — wartet: Tank und Lieferung sind da, aber kein Tank hat eine Rate (tankWaitsFrom); zählt wie geschafft
    const from = tank && delivered ? tankWaitsFrom(meters(k), f?.tanks) : null;
    add('basics', { id: 'delivery', utility: k, status: tank && delivered ? (from ? 'waiting' : 'done') : 'open',
      href: tank ? `#/utility/${k}` : `#/household/meters?art=${k}`,
      params: { stage: tank ? 'delivery' : 'tank', ...(from ? { from, days: TANK_RATE_DAYS } : {}) } });
  }
  // zweiter Stand: erst dann gibt es Verbrauch — für jede kumulative Art mit Zähler
  // v3.14.0 (Tor) — „wartet“, wenn jede fehlende Art nur noch auf die nächste Ablesung wartet (waitsForTime): Die
  // Grundlagen stehen dann ab dem ersten Tag, bis „Zu tun“ an die Ablesung erinnert; `params.last` ist der früheste
  // erste Stand, `params.remindOn` der Tag, an dem „Zu tun“ zum ersten Mal „Ablesung fällig“ meldet (für den Satz)
  if (cum.length) {
    const withMeter = cum.filter(k => meters(k).length > 0);
    const missing = withMeter.filter(k => !hasSecond(k));
    const anyFirst = withMeter.some(hasFirst);
    const today = typeof f?.today === 'string' ? f.today : null;
    const waiting = anyFirst && missing.length > 0 && missing.every(k => waitsForTime(meters(k), f?.readings, today, settings));
    const firsts = waiting ? missing.flatMap(k => meters(k).map(m => stand(m).last)).filter(d => typeof d === 'string').sort() : [];
    add('basics', { id: 'secondReading', status: withMeter.length && !missing.length ? 'done' : waiting ? 'waiting' : anyFirst ? 'open' : 'blocked',
      reason: anyFirst || (withMeter.length && !missing.length) ? null : withMeter.length ? 'needsFirstReading' : 'needsMeters', href: '#/zaehlerstaende',
      params: { missing, ...(waiting ? { last: firsts[0], remindOn: readingDueOn(firsts[0], settings) } : {}) } });
  }
  // Preis oder Vertrag je Art mit Verträgen (ohne Heizwärme und PV-Erzeugung; Lieferarten tragen den Preis an der Lieferung)
  for (const k of cum) {
    const u = U.get(k);
    if (u.has_contracts === false || u.accounting_kind === 'generation') continue;
    const viaLandlord = rent && RENT_VIA_LANDLORD.includes(k);
    const has = meters(k).length > 0;
    const status = contracts(k).count > 0 ? 'done' : viaLandlord ? 'optional' : has ? 'open' : 'blocked';
    add('basics', { id: 'contract', utility: k, status, href: `#/utility/${k}/contracts`,
      reason: status === 'blocked' ? 'needsMeter' : status === 'optional' ? 'rent' : null });
  }

  // ── Erfahren ────────────────────────────────────────────────────────
  if (admin) {
    add('advanced', { id: 'location', admin: true, status: f?.locationDefault === true ? 'open' : 'done', href: '#/connections/weather' });
  }
  // v3.14.0 — Balkonkraftwerk ohne Einspeisezähler: „Eigenverbrauch annehmen“ (Haushalt → Verbrauchsarten → Photovoltaik).
  // Empfohlen, also in der eigenen Stufe sichtbar (D10); zählt nicht zu den Grundlagen (Server und Kopf-Hinweis bleiben).
  if (admin && plugInAssumed(f?.meters)) {
    const pct = settings.pv_assumed_self_consumption_pct;
    add('advanced', { id: 'selfConsumption', admin: true, recommended: true,
      status: pct !== null && pct !== undefined && pct !== '' && Number.isFinite(Number(pct)) ? 'done' : 'open',
      href: '#/household/utilities?field=pv_assumed_self_consumption_pct' });
    // v3.15.0 (F1052, #100) — danach „Anschaffungspreis eintragen“: ohne ihn keine Amortisation. Erledigt, sobald ein
    // Balkonkraftwerk einen Preis trägt (wie PvSummaryService: Investition > 0); der Link öffnet den Zählerdialog des
    // Geräts ohne Preis (`edit`)
    const plugs = meters('pv_erzeugung').filter(m => m?.plug_in === true);
    const priced = plugs.some(m => Number(m.investment_eur) > 0);
    const target = plugs.find(m => !(Number(m.investment_eur) > 0)) || plugs[0];
    add('advanced', { id: 'investment', admin: true, recommended: true, status: priced ? 'done' : 'open',
      href: `#/household/meters?art=pv_erzeugung&edit=${encodeURIComponent(target?.id || '')}` });
  }
  const adv = cum.filter(k => U.get(k)?.has_advance_payment_contracts);
  if (adv.length) {
    const withContract = adv.filter(k => contracts(k).count > 0);
    add('advanced', { id: 'billing', href: '#/contracts',
      status: adv.some(k => contracts(k).advance) ? 'done' : withContract.length ? 'open' : 'blocked',
      reason: withContract.length ? null : 'needsContract' });
  }
  add('advanced', { id: 'reminders', status: (f?.reminders || 0) > 0 ? 'done' : 'open', href: '#/todo/dates' });
  if (rent) add('advanced', { id: 'tenancy', status: (f?.tenancies || 0) > 0 ? 'done' : 'open', href: '#/tenancy' });

  // ── Experte ─────────────────────────────────────────────────────────
  const strom = meters('strom');
  if (act.includes('strom') || strom.length) {
    // v3.14.0 (O5) — dieselbe Regel wie der Assistent (conceptRecommended), mit der gespeicherten Ausstattung
    const recommended = conceptRecommended({ utilities: strom.length ? [...act, 'strom'] : act, equipment: equipmentOf(f),
      persona: settings.setup_persona, plugIn: meters('pv_erzeugung').some(m => m.plug_in === true) });   // v3.14.0 — Balkonkraftwerk
    const structured = conceptSetUp(strom);
    add('expert', { id: 'concept', recommended, href: '#/household/meters?art=strom&concept=1',
      status: !strom.length ? 'blocked' : structured ? 'done' : recommended ? 'open' : 'optional',
      reason: strom.length ? null : 'needsElectricityMeter' });
  }
  // v3.14.0 (O6, D4) — Wege getrennt: laufend `setup_way` (Home Assistant, Rechnungen), einmalig `setup_source` (Umzug, Rechnungen)
  const haInUse = !!f?.ha?.connected || allMeters.some(m => m.external_id) || settings.setup_way === 'homeassistant';
  const docsWay = settings.setup_way === 'docs' || settings.setup_source === 'docs';
  if (admin) {
    const connected = !!f?.ha?.connected;
    const mapped = allMeters.some(m => m.external_id);
    add(haInUse ? 'ways' : 'expert', { id: 'homeAssistant', admin: true, status: connected && mapped ? 'done' : 'optional',
      href: connected ? '#/connections/homeassistant/meters' : '#/connections/homeassistant',
      params: { stage: connected ? 'map' : 'connect' }, recommended: haInUse });
  }
  add('expert', { id: 'intervals', href: '#/flexibility',
    status: (f?.intervals || 0) > 0 ? 'done' : strom.length ? 'optional' : 'blocked',
    reason: (f?.intervals || 0) > 0 || strom.length ? null : 'needsElectricityMeter' });
  if (admin) add('expert', { id: 'ai', admin: true, experimental: true, status: settings.mcp_enabled === true ? 'done' : 'optional', href: '#/connections/ai' });

  // ── Nach Weg ────────────────────────────────────────────────────────
  const readingOn = !!String(settings.ocr_endpoint || '').trim() || settings.inbox_cloud_enabled === true;
  if (admin) add('ways', { id: 'inboxSetup', admin: true, status: readingOn ? 'done' : 'optional', href: '#/connections/reading',
    recommended: docsWay });
  // v3.15.0 (#104, W2-92) — ausgeblendeter Posteingang: kein Punkt „Erste Rechnung ablegen“
  if (settings.inbox_hidden !== true) add('ways', { id: 'inboxFirst', status: (f?.inbox || 0) > 0 ? 'done' : 'optional', href: '#/inbox', recommended: docsWay });
  if (admin) add('ways', { id: 'move', admin: true, status: 'optional', href: '#/settings/data?move=1', recommended: settings.setup_source === 'move' });

  // ── v3.14.0 (O6b) — Wieder in Betrieb, Verbindungen ─────────────────
  restoreSteps(f, add, admin);
  connectionSteps(f, add, admin, items, act);

  // ── Stand und „als Nächstes“ ────────────────────────────────────────
  const counted = items.filter(i => i.group === 'basics' && i.status !== 'optional');
  // v3.15.0 (#117, E74 F5) — einmal eingerichtet bleibt eingerichtet: Stehen alle übrigen Grundlagen, zählt der zweite
  // Stand als geschafft (`settled`), auch wenn seine Ablesung fällig ist. Der Punkt bleibt offen (als Nächstes, wenn die
  // Grundlagen die eigene Stufe sind) und erinnert wie „Zu tun“; der Kopf-Hinweis fällt nicht mehr auf „Einrichtung n
  // von m“ zurück. Dieselbe Regel zählt der Server (HouseholdService::basicsFrom), tests/fixtures/onboarding-basics.json
  // hält beide gleich.
  const second = counted.find(i => i.id === 'secondReading');
  if (second?.status === 'open' && counted.every(i => i === second || counts(i))) second.settled = true;
  const done = counted.filter(counts).length;
  const complete = done === counted.length;
  const here = LEVEL_GROUP[lvl];
  // v3.14.0 (O6b) — nach dem Einspielen zuerst „Wieder in Betrieb“
  const focus = items.some(i => i.group === 'restore' && i.status === 'open') ? 'restore' : complete ? here : 'basics';
  const next = items.find(i => i.group === focus && i.status === 'open') || null;
  if (next) next.status = 'next';
  const levelOpen = items.some(i => i.group === here && (i.status === 'open' || i.status === 'next'));
  const more = complete && !levelOpen && NEXT_LEVEL[lvl] ? { level: NEXT_LEVEL[lvl] } : null;

  // v3.14.0 (O7, D10) — empfohlen, aber aus einer höheren Stufe (Messkonzept bei PV, Wärmepumpe, Speicher): in der Gruppe
  // der eigenen Stufe zeigen statt zugeklappt darüber, mit dem Hinweis, wohin der Punkt gehört (`shownIn`; `group` bleibt,
  // und damit zählen Grundlagen, Server und „als Nächstes“ wie bisher). Verschoben, nicht doppelt; er zählt in keiner Gruppe.
  // v3.15.0 (#104, E75 F7) — Punkte der Technik folgen dem Schalter: an = offen in der Gruppe der eigenen Stufe (wie
  // empfohlene, `tech: true` am Punkt), aus = in ihrer Gruppe wie bisher. Gezählt wird unverändert (sie zählen nie zu
  // den Grundlagen; `group` bleibt).
  for (const i of items) {
    if (TECH_STEPS.includes(i.id)) i.tech = true;
    if (i.recommended && i.status !== 'done' && GROUP_RANK[i.group] > RANK[lvl] && GROUP_RANK[here] >= 0) i.shownIn = here;
    if (tech && i.tech && i.status !== 'done' && GROUP_RANK[i.group] > RANK[lvl] && GROUP_RANK[here] >= 0) i.shownIn = here;
  }

  const groups = GROUPS.map(id => {
    const list = items.filter(i => (i.shownIn || i.group) === id);
    const n = list.filter(i => i.group === id && i.status !== 'optional' && !i.free);
    return {
      id, items: list, here: id === here,
      // Gruppen bis zur eigenen Stufe offen, darüber zugeklappt (nichts verschwindet); „Nach Weg“ immer offen
      open: id === 'ways' || GROUP_RANK[id] <= RANK[lvl],
      done: n.filter(counts).length, total: n.length,
    };
  }).filter(g => g.items.length);

  return { items, groups, basics: { done, total: counted.length, complete }, here, next, more, restore: restoreProgress(f, items, admin) };
}

/** Kurzform für den Kopf-Hinweis: nur die Grundlagen. */
export function basicsProgress(f, o) {
  return deriveSteps(f, o).basics;
}

// =====================================================================
// v3.14.0 (Onboarding O6b) — „Wieder in Betrieb“ und Verbindungen (Prozesslandkarte Z4, U-V, D18, D20).
//
// Eine Sicherung bringt bewusst nicht mit, was auf dem Gerät bleibt: Zugänge und Passwörter, Token und API-Schlüssel
// (auth.json), den Schlüssel fürs Auslesen in der Cloud und das Geheimnis der Benachrichtigungen. Nach dem Einspielen
// setzt der Server den Merker `restore_followup` {at, source, done} (Services\RestoreFollowup); solange er steht, zeigt
// die Liste für Verwalter vor den Grundlagen die Gruppe „Wieder in Betrieb“. Jeder Punkt erledigt sich selbst, wo es
// prüfbar ist (Zugang da, Token seit dem Einspielen benutzt, KI-Schlüssel seit dem Einspielen angelegt oder benutzt),
// sonst von Hand (`done` im Merker). Kein Punkt dort ist „kann noch nicht beginnen“: Sind alle erledigt (oder trifft
// keiner zu), nimmt lib/onboarding.js den Merker weg, und das Haus ist nicht mehr „wieder in Betrieb“.
// =====================================================================

/** Punkte „Wieder in Betrieb“, die sich von Hand erledigen lassen (dieselben Kennungen wie RestoreFollowup::ITEMS). */
export const RESTORE_ITEMS = ['access', 'haToken', 'aiKey', 'connections'];
/**
 * Verbindungen, die „Verbindungen prüfen“ nennt, in dieser Reihenfolge. v3.14.0 (Tor) — nur Verbindungen mit eigener Seite
 * unter „Verbindungen“ (Auslesen der Post, evcc, Benachrichtigungen); der Wetter-Ort kommt mit der Sicherung unverändert
 * mit und löst keinen Punkt aus. Dieselben nennt der Server in `household_state.connections` (HouseholdService::connections,
 * tests/fixtures/onboarding-basics.json `restoreConnections`).
 */
export const RESTORE_CONNECTIONS = ['evcc', 'reading', 'notifications'];
/** Bereiche eines API-Schlüssels, mit denen eine KI zugreift (AuthService::API_KEY_SCOPES). */
const AI_SCOPES = ['mcp', 'mcp_write'];
const restoreKey = (key) => `onboarding.restore.item.${key}`;
const connectKey = (id) => `onboarding.connect.item.${id}`;

/**
 * Der Merker geprüft wie auf dem Server (RestoreFollowup::of): sonst null.
 * @returns {{at: string, source: string, done: string[]}|null}
 */
export function restoreMarker(m) {
  if (!m || typeof m !== 'object' || typeof m.at !== 'string' || Number.isNaN(Date.parse(m.at)) || !['file', 'snapshot'].includes(m.source)) return null;
  return { at: m.at, source: m.source, done: RESTORE_ITEMS.filter(i => Array.isArray(m.done) && m.done.includes(i)) };
}

/**
 * Eingerichtete Verbindungen nach den Einstellungen (die Adressen kommen mit der Sicherung): evcc, Auslesen (eigener Dienst
 * oder Cloud), Benachrichtigungen. Ist keine mehr eingerichtet (abgeschaltet), gibt es den Punkt nicht mehr.
 * @param {Facts} f
 * @returns {string[]} Teilmenge von RESTORE_CONNECTIONS
 */
export function connectionsSetUp(f) {
  const s = f?.settings || {};
  const on = {
    evcc: !!String(s.evcc_endpoint || '').trim(),
    reading: !!String(s.ocr_endpoint || '').trim() || s.inbox_cloud_enabled === true,
    notifications: s.ha_notify_enabled === true,
  };
  return RESTORE_CONNECTIONS.filter(k => on[k]);
}

/** Home Assistant war oder ist angebunden: ein Zähler mit Alias (external_id) oder ein Token. */
function haLinked(f) {
  return Object.values(f?.meters || {}).flat().some(m => m?.external_id) || !!f?.ha?.enabled;
}

/**
 * v3.14.0 (Merge O6+O6b) — der Merker, wenn er für die Liste zählt: nur für Verwalter und nicht, solange ein
 * Beispielhaushalt geladen ist (der geht vor wie im Zustand des Hauses, HouseholdService::state; beide prüft
 * tests/fixtures/onboarding-basics.json mit `restored`).
 */
function restoreFor(f, admin) {
  return admin && !f?.settings?.demo_household ? restoreMarker(f?.settings?.restore_followup) : null;
}

/**
 * Gruppe „Wieder in Betrieb“ (nur Verwalter, nur mit Merker). Je Punkt eine Bedingung, wann er erscheint:
 *  - Zugänge neu vergeben: Anmeldung an und mehr als eine Person (die Personen kommen mit der Sicherung, ihre Zugänge
 *    nicht); ohne Anmeldung kein Punkt (Personen ohne Zugang sind dann gewollt, Haushalt → Personen; den Weg zur
 *    Anmeldung zeigt der Punkt „Personen und Zugänge“ unter Erfahren). Erledigt, sobald jede Person einen Zugang hat
 *    (eine Person aus der Sicherung mit dem Namen eines Zugangs gilt als dieser, lib/onboarding.js).
 *  - Token für Home Assistant: ein Zähler mit Alias oder ein Token; erledigt, sobald Home Assistant seit dem Einspielen
 *    mit dem Token gesendet hat. Ist der Token noch da (dieselbe Installation), sagt der Punkt das (`stage: kept`):
 *    nichts neu erzeugen, das ersetzte den laufenden.
 *  - KI-Schlüssel: KI eingeschaltet; erledigt, sobald ein Schlüssel für die KI seit dem Einspielen angelegt oder benutzt
 *    ist; mit vorhandenem Schlüssel ebenso `stage: kept`.
 *  - Verbindungen prüfen: eine Verbindung eingerichtet (connectionsSetUp); ob ein Abruf auf dem neuen Gerät klappt, zeigt
 *    erst die Seite der Verbindung. v3.14.0 (Tor) — erledigt, sobald ein Verwalter die Seite „Verbindungen“ oder eine ihrer
 *    Unterseiten öffnet (lib/onboarding.js connectionsOpened, derselbe Merker `done` wie „Erledigt“); ist keine Verbindung
 *    mehr eingerichtet, verschwindet der Punkt.
 * Jeder Punkt lässt sich von Hand erledigen (`manual`), etwa wenn eine Person bewusst keinen Zugang braucht.
 */
function restoreSteps(f, add, admin) {
  const m = restoreFor(f, admin);
  if (!m) return;
  const since = Date.parse(m.at);
  const after = (iso) => typeof iso === 'string' && Date.parse(iso) >= since;
  const status = (key, auto) => (m.done.includes(key) || auto ? 'done' : 'open');
  const put = (key, id, { auto, ...it }) => add('restore', { id, key, admin: true, manual: true, keyBase: restoreKey(key), ...it, status: status(key, auto) });
  const without = f?.people?.without || [];
  if (f?.login === true && f?.people && ((f.people.accounts || 0) + without.length >= 2 || m.done.includes('access'))) {
    put('access', 'restoreAccess', { auto: !without.length, href: '#/settings/access?field=users', params: { names: without } });
  }
  if (haLinked(f)) {
    put('haToken', 'restoreHaToken', { auto: !!f?.ha?.enabled && after(f.ha.last_used_at), href: '#/connections/homeassistant',
      params: { stage: f?.ha?.enabled ? 'kept' : 'new' } });
  }
  if (f?.settings?.mcp_enabled === true) {
    const keys = (f?.aiKeys || []).filter(k => AI_SCOPES.includes(k?.scope));
    put('aiKey', 'restoreAiKey', { auto: keys.some(k => after(k.created_at) || after(k.last_used_at)), experimental: true, href: '#/connections/ai',
      params: { stage: keys.length ? 'kept' : 'new' } });
  }
  const conns = connectionsSetUp(f);
  if (conns.length) put('connections', 'restoreConnections', { auto: false, href: '#/connections', params: { list: conns } });
}

/**
 * Verbindungen als Punkte der Liste (nur Verwalter; Wetter-Ort, Home Assistant und KI stehen schon oben):
 *  - Personen und Zugänge (Erfahren): ohne Anmeldung „kann noch nicht beginnen“ (zählt nicht: ein Haus ohne Anmeldung
 *    hat keinen offenen Punkt), mit Anmeldung freiwillig, geschafft ab einem zweiten Zugang.
 *  - Benachrichtigungen (Erfahren, sie gehen an Home Assistant): nur wenn Home Assistant angebunden ist oder sie an sind.
 *  - evcc (Experte, als Weg mit E-Auto oder eingerichtet): mit Strom.
 *  - Auslesen einrichten steht unter „Nach Weg“, wenn es der Weg ist, schon läuft oder Dokumente da sind, sonst unter
 *    Experte (wie Home Assistant).
 */
function connectionSteps(f, add, admin, items, act) {
  if (!admin) return;
  const s = f?.settings || {};
  const login = f?.login === true;
  add('advanced', { id: 'people', admin: true, keyBase: connectKey('people'), href: '#/settings/access?field=users',
    status: !login ? 'blocked' : (f?.people?.accounts || 0) >= 2 ? 'done' : 'optional', free: !login,
    reasonKey: login ? null : 'onboarding.connect.reason.needsLogin' });
  if (haLinked(f) || s.ha_notify_enabled === true) {
    add('advanced', { id: 'notifications', admin: true, keyBase: connectKey('notifications'), href: '#/connections/homeassistant/notifications',
      status: s.ha_notify_enabled === true ? 'done' : 'optional' });
  }
  if (act.includes('strom') || (f?.meters?.strom || []).length) {
    const on = !!String(s.evcc_endpoint || '').trim();
    const ev = equipmentOf(f).includes('ev');
    add(on || ev ? 'ways' : 'expert', { id: 'evcc', admin: true, keyBase: connectKey('evcc'), href: '#/connections/evcc',
      status: on ? 'done' : 'optional', recommended: ev });
  }
  const reading = items.find(i => i.id === 'inboxSetup');
  if (reading && reading.group === 'ways' && !reading.recommended && reading.status !== 'done' && !((f?.inbox || 0) > 0)) reading.group = 'expert';
}

/**
 * Stand der Gruppe „Wieder in Betrieb“ (für den Hauszustand, O7b): `active` mit Merker (Verwalter, kein Beispielhaushalt; restoreFor), `complete`, wenn
 * kein Punkt mehr offen ist — auch, wenn keiner zutrifft. Dann nimmt lib/onboarding.js den Merker weg. Fertig nur mit
 * vollem Stand (`known`): Fehlt eine Antwort, von der ein Punkt abhängt (Zugänge, Token, Schlüssel der KI, Zähler; etwa
 * nach einer Zeitüberschreitung oder in der Ladung nur für den Kopf-Hinweis), bleibt der Merker.
 * @returns {{active: boolean, known: boolean, done: number, total: number, complete: boolean}}
 */
function restoreProgress(f, items, admin) {
  const active = !!restoreFor(f, admin);
  const list = items.filter(i => i.group === 'restore');
  const done = list.filter(i => i.status === 'done').length;
  const known = (f?.login !== true || f?.people != null) && f?.ha != null
    && (f?.settings?.mcp_enabled !== true || f?.aiKeys != null) && f?.metersKnown !== false;
  return { active, known, done, total: list.length, complete: active && known && done === list.length };
}
