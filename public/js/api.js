// =====================================================================
// Energietracker — API client
// Thin wrapper around fetch. Mirrors the backend route layout from
// src/bootstrap.php. Every method returns parsed JSON `data` or throws.
// =====================================================================

import { getLocale, requestLanguages, t } from './lib/i18n.js';
import { DEMO, demoRequest, demoFileUrl, demoDocAssetUrl } from './lib/demo-mode.js';

const BASE = 'api.php';

/** Datei-Downloads (CSV, PDF): im Echtbetrieb über api.php, in der Demo als fertige Datei (v3.0.0). */
// v3.5.0 — `lang`: Sprache der Datei (Jahresbericht), sonst die der Oberfläche
const fileUrl = (path, lang = '') => (DEMO ? demoFileUrl(path, lang || getLocale()) : `${BASE}${path}`);
const csvQuery = (format) => (format === 'local' ? '?format=local' : '');

// v2.11.0 (Review FE-05) — Lese-Anfragen gehören zur Ansicht, die sie stellt.
//
// Der Router setzt je Navigation ein Abbruchsignal. Eine GET-Anfrage der
// Ansicht, die der Nutzer schon verlassen hat, wird abgebrochen, und ihr
// Promise bleibt offen: Die verwaiste Ansicht läuft nicht weiter, zeichnet
// nichts in die neue und meldet keinen Fehler. Bis v2.10 überschrieb eine
// langsame Antwort die schon geöffnete nächste Seite. Schreibzugriffe laufen
// immer zu Ende.
//
// App-weite Abrufe (Einstellungen, Verbrauchsarten, Zähler an der
// Seitenleiste) gehören keiner Ansicht und laufen über `appScope()`: Ein
// abgebrochenes Promise im Cache von state.js hielte sonst die ganze App an.
let navSignal = null;

/** Router: Signal der laufenden Navigation (null = keins). */
export function setNavigationSignal(signal) { navSignal = signal || null; }

/** Führt `fn` ohne Navigationssignal aus — für Abrufe, die jede Ansicht überleben. */
export function appScope(fn) {
  const prev = navSignal;
  navSignal = null;
  try { return fn(); } finally { navSignal = prev; }
}

// v2.11.0 (Review FE-25) — Zeitlimit. Ein hängender Server ließ die Ansicht
// bisher endlos bei „Lädt…". Schreibzugriffe bekommen mehr Zeit; Import,
// Demo und Wetterabgleich setzen ihr eigenes Limit.
const TIMEOUT_READ_MS = 30000;
const TIMEOUT_WRITE_MS = 120000;
const TIMEOUT_LONG_MS = 300000;

const pending = () => new Promise(() => {});

/** Ein Signal aus mehreren (AbortSignal.any erst ab Safari 17.4). */
function anySignal(signals) {
  const list = signals.filter(Boolean);
  if (list.length <= 1) return list[0];
  if (typeof AbortSignal.any === 'function') return AbortSignal.any(list);
  const ctl = new AbortController();
  for (const s of list) {
    if (s.aborted) { ctl.abort(); break; }
    s.addEventListener('abort', () => ctl.abort(), { once: true });
  }
  return ctl.signal;
}

function timeoutError(method) {
  const err = new Error(t(method === 'GET' ? 'app.timeoutRead' : 'app.timeoutWrite'));
  err.status = 0;
  err.code = 'timeout';
  return err;
}

// v3.15.0 (Feinschliff F6, A5-25) — Gleiche Leseanfragen, die zur selben Zeit laufen, teilen sich eine Antwort: Die
// Übersicht fragte beim Aufbau Einstellungen, Zählerübersicht und Verträge mehrfach gleichzeitig ab (29 Anfragen auf 21
// Adressen). Geteilt wird nur innerhalb derselben Navigation (gleiches Signal, sonst bräche ein Abbruch fremde Abrufe ab)
// und nur, solange die Anfrage läuft (kein Zwischenspeicher, kein gemerkter Fehler). Jeder weitere Aufrufer bekommt eine
// eigene Kopie (Ansichten dürfen ihre Daten ändern). Jedes Schreiben beendet das Teilen: Was danach fragt, fragt neu.
const inflight = new Map();   // Navigationssignal (oder null) → Map(Pfad → Promise)

function sharedGet(nav, path, run) {
  let byPath = inflight.get(nav);
  const running = byPath?.get(path);
  if (running) return running.then(v => (v && typeof v === 'object' && typeof structuredClone === 'function' ? structuredClone(v) : v));
  if (!byPath) {
    inflight.set(nav, byPath = new Map());
    // eine verlassene Ansicht: ihre Abrufe bleiben offen (pending), also nichts davon aufheben
    nav?.addEventListener?.('abort', () => { if (inflight.get(nav) === byPath) inflight.delete(nav); }, { once: true });
  }
  const p = run();
  byPath.set(path, p);
  const done = () => { if (byPath.get(path) === p) byPath.delete(path); if (!byPath.size && inflight.get(nav) === byPath) inflight.delete(nav); };
  p.then(done, done);
  return p;
}

async function request(method, path, body = null, opts = {}) {
  if (method === 'GET' && !opts.raw && !opts.blob && !opts.timeoutMs) {
    const nav = navSignal;
    return sharedGet(nav, path, () => requestOnce(method, path, body, opts));
  }
  if (method !== 'GET') inflight.clear();
  return requestOnce(method, path, body, opts);
}

async function requestOnce(method, path, body = null, { raw = false, timeoutMs, blob = false, signal = null } = {}) {
  const nav = method === 'GET' ? navSignal : null;
  if (nav?.aborted) return pending();
  const limit = timeoutMs ?? (method === 'GET' ? TIMEOUT_READ_MS : TIMEOUT_WRITE_MS);
  const timeout = new AbortController();
  const timer = limit > 0 ? setTimeout(() => timeout.abort(), limit) : null;
  try {
    // v3.15.0 (Feinschliff F6) — auch am Ende eines Schreibens (gelungen oder nicht) und vor der Meldung darunter: Eine
    // Leseanfrage, die während des Schreibens begann, kann noch den alten Stand tragen; wer danach fragt, fragt neu
    const out = await send(method, path, body, raw, anySignal([nav, timeout.signal, signal]), blob)
      .finally(() => { if (method !== 'GET') inflight.clear(); });
    // v3.14.0 — nach jedem erfolgreichen Schreiben: Wer einen Stand des Servers zeigt (Hauszustand oben, die gemerkten
    // Einstellungen mit `household_state`), holt ihn neu (components/household-state.js, state.js). Bis dahin zählte der
    // Hauszustand nach „Alle speichern“ erst beim nächsten Seitenwechsel mit.
    if (method !== 'GET' && typeof window !== 'undefined') window.dispatchEvent(new CustomEvent('et:data-written', { detail: { method, path } }));
    return out;
  } catch (e) {
    // Die Ansicht ist verlassen: nicht weiterlaufen, nichts melden
    if (nav?.aborted) return pending();
    if (timeout.signal.aborted) throw timeoutError(method);
    throw e;
  } finally {
    if (timer) clearTimeout(timer);
  }
}

async function send(method, path, body, raw, signal, blob = false) {
  // v3.0.0 — öffentliche Demo ohne PHP: Antworten aus dem Abzug (lib/demo-mode.js)
  if (DEMO) return demoRequest(method, path, getLocale(), body);
  // N1007 — aktive Sprache mitschicken, damit das Backend (Full-Stack-i18n)
  // Fehlermeldungen/Labels in derselben Sprache liefern kann. v3.1.0 — das
  // Backend richtet sich nach `X-ET-Language` (Sprache dieses Geräts, I18N-29);
  // Accept-Language bleibt für ältere Server.
  // v3.13.0 (Paket K2e) — vor der ersten Sprache (Erststart) die des Browsers und kein X-ET-Language
  // (lib/i18n.js requestLanguages); bis v3.12 hier immer getLocale(), also anfangs „de“.
  const lang = requestLanguages();
  const opts = { method, headers: {}, signal };
  if (lang.accept) opts.headers['Accept-Language'] = lang.accept;
  if (lang.device) opts.headers['X-ET-Language'] = lang.device;
  if (body !== null && body !== undefined) {
    if (raw) {
      // v3.1.0 — Belege: Blob mit eigenem Typ (Bild, PDF); sonst Text (CSV)
      const blob = typeof Blob !== 'undefined' && body instanceof Blob;
      opts.headers['Content-Type'] = blob ? (body.type || 'application/octet-stream') : 'text/plain; charset=utf-8';
      opts.body = body;
    } else {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }
  }
  // path always starts with '/', BASE never ends with '/' — concatenate directly.
  // Belt-and-braces: collapse any accidental doubled slashes inside the path part.
  const url = `${BASE}${path.replace(/\/{2,}/g, '/')}`;
  let res;
  try {
    res = await fetch(url, opts);
  } catch (e) {
    if (signal?.aborted) throw e;   // Abbruch oder Zeitlimit: request() entscheidet
    // v2.6.0 — statt „Failed to fetch" / „Load failed" (je nach Browser). Bei
    // Schreibzugriffen ausdrücklich: Es wurde nichts gespeichert.
    const err = new Error(t(method === 'GET' ? 'app.networkErrorRead' : 'app.networkError'));
    err.status = 0;
    err.code = 'network';
    throw err;
  }
  // v2.6.0 — Antwort aus dem Offline-Cache des Service Workers? Dann trägt sie
  // den Stand im Header; die Shell zeigt „Offline – Stand vom …".
  if (res.headers.has('X-ET-Offline')) {
    window.dispatchEvent(new CustomEvent('et:offline', { detail: res.headers.get('X-ET-Offline') }));
  } else if (res.ok) {
    window.dispatchEvent(new CustomEvent('et:online'));
  }
  // v3.11.0 (F1036) — Datei als Antwort auf POST (Brief als PDF); Fehler kommen weiter als JSON
  if (blob && res.ok && !/json/i.test(res.headers.get('Content-Type') || '')) return res.blob();
  let payload;
  try { payload = await res.json(); }
  catch (e) {
    if (signal?.aborted) throw e;
    // Keine JSON-Antwort — etwa die Anmeldeseite eines vorgeschalteten Proxys.
    throw Object.assign(new Error(t('app.invalidResponse', { status: res.status })), { status: res.status });
  }
  if (!res.ok || payload.success === false) {
    const err = new Error(payload?.error || `HTTP ${res.status}`);
    err.status = res.status;
    err.detail = payload?.detail;
    // v2.6.0 — stabiler Fehlercode (Katalogschlüssel), s. Response::error()
    err.code = payload?.code;
    // Anmeldung eingeschaltet und keine Sitzung: die Shell zeigt die Anmeldung.
    if (res.status === 401 && payload?.code === 'errors.auth.required') {
      window.dispatchEvent(new CustomEvent('et:auth-required'));
    }
    throw err;
  }
  return payload.data;
}

/** v2.6.0 — Query-Zeichenkette aus gesetzten Flags (`?dry_run=1&…`). */
function flags(obj) {
  const on = Object.entries(obj).filter(([, v]) => v).map(([k]) => `${k}=1`);
  return on.length ? `?${on.join('&')}` : '';
}

// v3.1.0 (H6) — Parameter des Ladestrom-Nachweises
const evQuery = (meterId, year, method, flat) =>
  `meter_id=${encodeURIComponent(meterId)}&year=${encodeURIComponent(year)}&method=${encodeURIComponent(method)}${flat !== '' && flat != null ? `&flat_ct=${encodeURIComponent(flat)}` : ''}`;

export const api = {
  // Utilities
  listUtilities: ()                    => request('GET',  '/api/utilities'),

  // Meters
  meters:        (u)                   => request('GET',  `/api/utility/${u}/meters`),
  // v3.13.0 — Zähler und Gruppen aller Arten in einer Antwort (Haushalt › Zähler „Alle“, Zahl am Reiter „Frühere Verträge“)
  metersOverview: ()                   => request('GET',  '/api/meters-overview'),
  meter:         (u, id)               => request('GET',  `/api/utility/${u}/meters/${id}`),
  createMeter:   (u, data)             => request('POST', `/api/utility/${u}/meters`, data),
  updateMeter:   (u, id, data)         => request('PATCH',`/api/utility/${u}/meters/${id}`, data),
  deleteMeter:   (u, id)               => request('DELETE',`/api/utility/${u}/meters/${id}`),
  // v3.14.0 (Onboarding O3) — was am Zähler hängt (Anzahl je Art), dann samt Daten löschen (Snapshot davor)
  meterDependents: (u, id)            => request('GET',  `/api/utility/${u}/meters/${id}/dependents`),
  deleteMeterWithData: (u, id)        => request('DELETE',`/api/utility/${u}/meters/${id}?with_data=1`, null, { timeoutMs: TIMEOUT_LONG_MS }),
  replaceDevice: (u, id, data)         => request('POST', `/api/utility/${u}/meters/${id}/replace-device`, data),

  // ── v1.2.0 (F1006) — Zählergruppen / Meter-Topologie ──
  meterGroups:      (u)                => request('GET',   `/api/utility/${u}/meter-groups`),
  createMeterGroup: (u, data)          => request('POST',  `/api/utility/${u}/meter-groups`, data),
  updateMeterGroup: (u, gid, data)     => request('PATCH', `/api/utility/${u}/meter-groups/${gid}`, data),
  deleteMeterGroup: (u, gid)           => request('DELETE',`/api/utility/${u}/meter-groups/${gid}`),
  mergeMeterGroup:  (u, data)          => request('POST',  `/api/utility/${u}/meter-groups/merge`, data),

  // Readings
  readings:      (u, meterId)          => {
    const q = meterId ? `?meter_id=${encodeURIComponent(meterId)}` : '';
    return request('GET', `/api/utility/${u}/readings${q}`);
  },
  createReading: (u, data)             => request('POST', `/api/utility/${u}/readings`, data),
  updateReading: (u, id, data)         => request('PATCH',`/api/utility/${u}/readings/${id}`, data),
  deleteReading: (u, id)               => request('DELETE',`/api/utility/${u}/readings/${id}`),
  // F-06: zähler-gebundener CSV-Bulk-Import (Body: text/plain CSV).
  // v2.12.0 — dryRun: nur lesen (Vorschau), nichts schreiben
  importReadingCsv: (u, meterId, csvText, { dryRun = false } = {}) =>
    request('POST', `/api/utility/${u}/meters/${meterId}/readings/import-csv${dryRun ? '?dry_run=1' : ''}`, csvText, { raw: true }),
  // F1004 (v1.6.0): Aggregat für die zentrale Zählerstand-Erfassung
  readingsOverview: ()                  => request('GET', '/api/readings-overview'),
  // v3.14.0 (Onboarding O2) — Haushalt einrichten: je gewählter Art ohne Zähler einer, Heizöl/Pellets mit Tank
  // ({utilities, tanks: {<art>: {capacity, initial}}}; Fehler `errors.household.tankDetails` mit `detail.missing`)
  householdSetup: (body)                => request('POST', '/api/household/setup', body),
  // v3.9.0 (ablesung-pruefen) — Zwischenablesung prüfen: Befund eines Zählers
  readingChecks: (u, meterId)          => request('GET', `/api/utility/${u}/meters/${meterId}/reading-checks`),
  // v3.14.0 (#69, E11) — stehende Stände aus Home Assistant: Lücken eines Zählers, dann eine Lücke entfernen.
  // Die Demo hat keine Stände aus Home Assistant, also keine Lücken
  standingReadings: (u, meterId)       => (DEMO ? Promise.resolve({ gaps: [] })
    : request('GET', `/api/utility/${u}/meters/${meterId}/standing-readings`)),
  removeStandingReadings: (u, meterId, data) => request('POST', `/api/utility/${u}/meters/${meterId}/standing-readings/remove`, data),
  // v3.13.0 (#65) — Rückfrage beim Eintragen: erwartete Menge zwischen zwei Ständen nach dem Wetter.
  // Kurzes Zeitlimit (beim Speichern abgewartet); die Demo hat keine Antworten dafür (alte Regel)
  readingExpectation: (u, meterId, from, to, exclude = null) => (DEMO ? Promise.resolve(null)
    : request('GET', `/api/utility/${u}/meters/${meterId}/reading-expectation?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}${exclude ? `&exclude=${encodeURIComponent(exclude)}` : ''}`,
      null, { timeoutMs: 5000 })),
  // v3.13.0 (Paket K1) — dieselbe Erwartung für viele Abstände in einer Anfrage (Vorschau eines CSV-Imports),
  // pairs = [{from, to}, …] → {expectations: […]}; die Demo hat keine Antworten dafür (alte Regel).
  // v3.13.0 (Paket K2e) — exclude: Stände, die die Datei mit einem anderen Wert überschreibt (zählen nicht mit)
  readingExpectations: (u, meterId, pairs, exclude = []) => (DEMO ? Promise.resolve(null)
    : request('POST', `/api/utility/${u}/meters/${meterId}/reading-expectations`, exclude.length ? { pairs, exclude } : { pairs }, { timeoutMs: 15000 })),

  // Contracts
  contracts:     (u, meterId)          => {
    const q = meterId ? `?meter_id=${encodeURIComponent(meterId)}` : '';
    return request('GET', `/api/utility/${u}/contracts${q}`);
  },
  contract:      (u, id)               => request('GET',  `/api/utility/${u}/contracts/${id}`),
  // v3.13.0 (Paket vertrag) — Auszahlungen der Einspeisung
  feedInPayouts:      (meterId)        => request('GET', `/api/feed-in-payouts${meterId ? `?meter_id=${encodeURIComponent(meterId)}` : ''}`),
  createFeedInPayout: (data)           => request('POST', '/api/feed-in-payouts', data),
  deleteFeedInPayout: (id)             => request('DELETE', `/api/feed-in-payouts/${encodeURIComponent(id)}`),
  createContract:(u, data)             => request('POST', `/api/utility/${u}/contracts`, data),
  updateContract:(u, id, data)         => request('PATCH',`/api/utility/${u}/contracts/${id}`, data),
  deleteContract:(u, id)               => request('DELETE',`/api/utility/${u}/contracts/${id}`),

  // Consumption
  consumption:        (u, hddBase)     => {
    const q = hddBase != null ? `?hdd_base=${hddBase}` : '';
    return request('GET', `/api/utility/${u}/consumption${q}`);
  },
  meterConsumption:   (u, id, hddBase, opts = {}) => {
    // v3.7.0 (wirklichkeit-2) — `heatLimit`: mit Heizgrenze-Vorschlag (nur die Analyse)
    const p = new URLSearchParams();
    if (hddBase != null) p.set('hdd_base', hddBase);
    if (opts.heatLimit) p.set('heat_limit', '1');
    const q = p.toString() ? `?${p}` : '';
    return request('GET', `/api/utility/${u}/meters/${id}/consumption${q}`);
  },
  contractStatus:     (u, id)           => request('GET', `/api/utility/${u}/meters/${id}/contract-status`),
  // v3.9.0 (#38) — Heizgrenze-Vorschlag mit Vorher/Nachher und Wirkung auf Saldo und Abschlag (auch Gruppe)
  heatLimit:          (u, id, isGroup = false) => request('GET', `/api/utility/${u}/${isGroup ? 'meter-groups' : 'meters'}/${id}/heat-limit`),
  // v3.2.0 — Kennzahlen je Zähler (wie für Home Assistant): Übersicht der Einsteiger, Schaubilder
  summary:            ()                => request('GET', '/api/summary'),
  // v3.15.0 (B-64) — die Startseite in einer Anfrage; je Teil {status, data} oder {status, error, code} wie die Einzelroute
  // v3.15.0 (C2) — `parts`: nur diese Teile (Seitenleiste)
  dashboard: (utilities, { billing = false, parts = null } = {}) => request('GET', `/api/dashboard?${new URLSearchParams({ utilities: utilities.join(','),
    ...(billing ? { billing: '1' } : {}), ...(parts ? { parts: parts.join(',') } : {}) })}`, null, { timeoutMs: TIMEOUT_LONG_MS }),
  // v2.5.0 — F1012: Rechnungsprüfung (nur Gas)
  billCheck:          (u, id, from, to) => request('GET', `/api/utility/${u}/meters/${id}/bill-check?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`),
  // v3.6.0 (F1030, #33) — Abrechnungsperioden: Zähler mit Monatsreihe, ganze Art ohne
  billingPeriods:        (u, id) => request('GET', `/api/utility/${u}/meters/${id}/billing-periods?months=1`),
  utilityBillingPeriods: (u)     => request('GET', `/api/utility/${u}/billing-periods`),
  // v3.6.0 (Paket abrechnung) — nur die Perioden (Rechnung prüfen), Zählergruppen der Übersicht
  meterBillingPeriods:   (u, id) => request('GET', `/api/utility/${u}/meters/${id}/billing-periods`),
  groupBillingPeriods:   (u, id) => request('GET', `/api/utility/${u}/meter-groups/${id}/billing-periods`),

  // Forecast
  forecast:      (u, meterId, opts={})=> {
    const params = new URLSearchParams(opts).toString();
    const q = params ? '?' + params : '';
    return request('GET', `/api/utility/${u}/meters/${meterId}/forecast${q}`);
  },
  // v3.6.0 (F1031) — Prognose-Werkstatt: Szenario rechnen (liest nur, s. lib/scenario.js)
  scenario:      (body)                => request('POST', '/api/forecast/scenario', body, { timeoutMs: TIMEOUT_READ_MS }),
  // v3.15.0 (W2b) — das ganze Haus in einer Rechnung (schreibt nichts)
  // `signal` bricht die Anfrage ab (Budget: viele Kombinationen, „Abbrechen“); das Zeitlimit ist dann das lange
  scenarioHousehold: (body, { signal = null } = {}) =>
    request('POST', '/api/forecast/scenario/household', body, { timeoutMs: signal ? TIMEOUT_LONG_MS : TIMEOUT_READ_MS, signal }),
  // v3.15.0 (K3, E83) — Werkstatt in drei Stufen (liest nur, s. lib/werkstatt.js); mit Suche lang und abbrechbar
  scenarioStages: (body, { signal = null } = {}) =>
    request('POST', '/api/forecast/scenario/stages', body, { timeoutMs: body?.search ? TIMEOUT_LONG_MS : TIMEOUT_READ_MS, signal }),
  // v3.15.0 (K4) — Wie sicher ist das? (liest nur, s. lib/werkstatt-sure.js); einige Sekunden, abbrechbar
  scenarioUncertainty: (body, { signal = null } = {}) =>
    request('POST', '/api/forecast/scenario/stages/uncertainty', body, { timeoutMs: TIMEOUT_LONG_MS, signal }),
  // v3.15.0 (K5, E87) — Bericht der Werkstatt als PDF (Datei, schreibt nichts; Körper lib/werkstatt.js reportBody). Die
  // Pages-Demo hat den Bericht nur für den Start der Seite, als fertige Datei je Sprache (wie den Jahresbericht).
  workshopReportPdf: (body) => request('POST', '/api/forecast/scenario/stages/report.pdf', body, { blob: true, timeoutMs: TIMEOUT_LONG_MS }),
  workshopReportFileUrl: (detail) => fileUrl(`/api/forecast/scenario/stages/report.pdf?detail=${detail === 'short' ? 'short' : 'full'}`),
  // v3.9.0 (F1032, #40) — Assistent „Messkonzept“: Vorschau (schreibt nichts) und Anlegen
  conceptPreview: (body)               => request('POST', '/api/metering-concept/preview', body),
  conceptApply:   (body)               => request('POST', '/api/metering-concept', body),

  // Temperatures
  temperatures:  ()                    => request('GET',  '/api/temperatures'),
  // v2.12.0 — Ortssuche für den Wetterstandort (Open-Meteo Geocoding)
  geocode:       (q)                   => request('GET',  `/api/geocode?q=${encodeURIComponent(q)}`),
  upsertTemp:    (data)                => request('POST', '/api/temperatures', data),
  deleteTemp:    (date)                => request('DELETE',`/api/temperatures/${date}`),
  importTempCsv: (csvText)             => request('POST', '/api/temperatures/import-csv', csvText, { raw: true }),
  // v2.8.0 — Optionen als Query (der Server las sie immer dort): reload, auto, start, end
  syncOpenMeteo: (opts = {})           => {
    const params = new URLSearchParams(opts).toString();
    return request('POST', '/api/temperatures/sync-open-meteo' + (params ? '?' + params : ''), null, { timeoutMs: TIMEOUT_LONG_MS });
  },
  // v3.14.0 (Paket C4a) — wartet der Abgleich nach „zu vielen Anfragen“ (429), und bis wann?
  temperatureSyncStatus: ()            => request('GET',  '/api/temperatures/sync-status'),

  // F1005 (v1.7.0) — Strom-Saldo (Bezug − PV-Einspeisung) + PV-Summary (Eigenverbrauch + Autarkie)
  stromSaldo:    ()                    => request('GET',  '/api/strom-saldo'),
  pvSummary:     ()                    => request('GET',  '/api/pv-summary'),

  // N1003 (v1.7.0) — Health-Check
  health:        ()                    => request('GET',  '/api/health'),

  // Settings, Backup, Diagnostics
  settings:      ()                    => request('GET',  '/api/settings'),
  updateSettings:(data)                => request('PATCH','/api/settings', data),
  // v2.7.0 — Länderprofile (Voreinstellungen je Land)
  countries:     ()                    => request('GET',  '/api/countries'),
  // v3.5.0 (N1022) — Land wechseln (mit Profil oder nur das Land); nur Abweichungen vom Default
  applyCountry:  (country, profile = true) => request('POST', '/api/settings/country', { country, profile }),
  settingsDefaultUpdates: ()           => request('GET',  '/api/settings/default-updates'),   // v2.10.0
  // v3.7.0 (Paket cloud) — Auslesen in der Cloud: Stand (ohne Schlüssel) und speichern (nur Verwalter)
  inboxCloud:       ()                 => request('GET',   '/api/inbox/cloud'),
  updateInboxCloud: (data)             => request('PATCH', '/api/inbox/cloud', data),
  // v3.7.0 (Karte „Auslesen“) — Modelle des eingerichteten Cloud-Diensts, Verbindung zum eigenen Dienst (nur Verwalter)
  inboxCloudModels: ()                 => request('GET',   '/api/inbox/cloud/models'),
  inboxLocalCheck:  (endpoint, api)    => request('GET',   `/api/inbox/local/check?${new URLSearchParams({ endpoint, api })}`),
  exportBackup:  ()                    => request('GET',  '/api/backup/export', null, { timeoutMs: TIMEOUT_LONG_MS }),
  // v2.6.0 — { dryRun, allowWithoutSnapshot } als Query-Flags
  importBackup:  (data, { dryRun = false, allowWithoutSnapshot = false } = {}) =>
    request('POST', `/api/backup/import${flags({ dry_run: dryRun, allow_without_snapshot: allowWithoutSnapshot })}`, data, { timeoutMs: TIMEOUT_LONG_MS }),
  // v3.15.0 (Paket res) — die gewählte Datei, wie sie ist (roh, vom Browser gestreamt), statt JSON.parse und JSON.stringify:
  // Eine Sicherung mit vielen PDFs sprengte sonst den Speicher des Browsers. Zeitlimit wächst mit der Größe (2 s je MB)
  importBackupFile: (file, { dryRun = false, allowWithoutSnapshot = false } = {}) =>
    request('POST', `/api/backup/import${flags({ dry_run: dryRun, allow_without_snapshot: allowWithoutSnapshot })}`, file,
      { raw: true, timeoutMs: TIMEOUT_LONG_MS + Math.ceil((Number(file?.size) || 0) / 1048576) * 2000 }),
  // v3.15.0 (Paket res) — „Sicherung herunterladen“ als Datei vom Server (gestreamt, ohne Hülle), nie ganz im Browser
  backupDownloadUrl: () => `${BASE}/api/backup/export?download=1`,
  snapshotBackup:()                    => request('POST', '/api/backup/snapshot', null, { timeoutMs: TIMEOUT_LONG_MS }),
  // v2.6.0 — Snapshots verwalten
  snapshots:       ()                  => request('GET',    '/api/backup/snapshots'),
  snapshotUrl:     (name)              => `${BASE}/api/backup/snapshots/${encodeURIComponent(name)}`,
  restoreSnapshot: (name, { allowWithoutSnapshot = false } = {}) =>
    request('POST', `/api/backup/snapshots/${encodeURIComponent(name)}/restore${flags({ allow_without_snapshot: allowWithoutSnapshot })}`, null, { timeoutMs: TIMEOUT_LONG_MS }),
  deleteSnapshot:  (name)              => request('DELETE', `/api/backup/snapshots/${encodeURIComponent(name)}`),
  // v3.14.0 (O6b) — Liste „Wieder in Betrieb“ nach dem Einspielen: Punkt von Hand erledigt, Merker weg (nur Verwalter)
  restoreFollowupDone:  (item)         => request('POST',   '/api/backup/followup', { done: item }),
  restoreFollowupClear: ()             => request('DELETE', '/api/backup/followup'),

  // v2.6.0 — Anmeldung (opt-in) und API-Schlüssel
  session:         ()                  => request('GET',    '/api/session'),
  // v3.2.0 (F1023) — mit Namen, sobald es Personen gibt
  login:           (password, name = '') => request('POST', '/api/session', { name, password }),
  updateMe:        (prefs)             => request('PATCH',  '/api/session/me', prefs),
  changeMyPassword: (current, password) => request('POST',  '/api/session/me/password', { current, password }),
  users:           ()                  => request('GET',    '/api/users'),
  // v3.5.0 (F1028) — Personen für „Zuständig“: nur ID und Name, für jede Rolle
  people:          ()                  => request('GET',    '/api/people'),
  createUser:      (data)              => request('POST',   '/api/users', data),
  updateUser:      (id, data)          => request('PATCH',  `/api/users/${encodeURIComponent(id)}`, data),
  // v3.4.0 (F1024) — auf Wunsch den Namen im Verlauf durch „ehemalige Person" ersetzen
  deleteUser:      (id, { anonymizeActivity = false } = {}) =>
    request('DELETE', `/api/users/${encodeURIComponent(id)}${anonymizeActivity ? '?anonymize_activity=1' : ''}`),
  // v3.6.0 — Vorschau „Person löschen“: offene Termine an wen, erledigte Einträge
  userHandover:    (id)                => request('GET',    `/api/users/${encodeURIComponent(id)}/handover`),
  logout:          ()                  => request('DELETE', '/api/session'),
  // v3.4.0 (N1020) — alle Sitzungen der Person beenden, auf jedem Gerät
  logoutEverywhere: ()                 => request('POST',   '/api/session/logout-everywhere'),
  setPassword:     (password, current) => request('POST',   '/api/session/password', { password, current }),
  disableLogin:    (current)           => request('DELETE', '/api/session/password', { current }),
  apiKeys:         ()                  => request('GET',    '/api/auth/keys'),
  createApiKey:    (name, scope)       => request('POST',   '/api/auth/keys', { name, scope }),
  revokeApiKey:    (id)                => request('DELETE', `/api/auth/keys/${encodeURIComponent(id)}`),

  // Demo-Daten-Import (F1007)
  demoStatus:    ()                    => request('GET',  '/api/demo/status'),
  importDemo:    (force = false, persona = null) => request('POST', '/api/demo/import', { force, ...(persona ? { persona } : {}) }, { timeoutMs: TIMEOUT_LONG_MS }),
  // v3.14.0 (Onboarding O3) — Beispielhaushalt verlassen (to: before | empty), neu anfangen (mode: empty | keep_structure)
  leaveDemo:     (to)                  => request('POST', '/api/demo/leave', { to }, { timeoutMs: TIMEOUT_LONG_MS }),
  resetHousehold: (mode, confirm)      => request('POST', '/api/household/reset', { mode, confirm }, { timeoutMs: TIMEOUT_LONG_MS }),

  // ── v1.3.0 (F1009) — Home-Assistant-Anbindung: API-Token ──
  authStatus:    ()                    => request('GET',    '/api/auth/token'),
  generateToken: ()                    => request('POST',   '/api/auth/token'),
  revokeToken:   ()                    => request('DELETE', '/api/auth/token'),
  // v3.9.0 (F1033) — Benachrichtigungen an Home Assistant (ohne Webhook-ID und Token; ändern nur Verwalter)
  haNotify:       ()                   => request('GET',   '/api/homeassistant/notify'),
  updateHaNotify: (data)               => request('PATCH', '/api/homeassistant/notify', data),
  testHaNotify:   ()                   => request('POST',  '/api/homeassistant/notify/test', {}),
  // v3.12.0 (F1037) — KI-Assistenten (MCP): Stand, Zugriffsprotokoll, offene Vorschläge (nur Verwalter)
  mcpStatus:      ()                   => request('GET',    '/api/mcp/status'),
  mcpJournal:     ()                   => request('GET',    '/api/mcp/journal'),
  mcpProposals:   ()                   => request('GET',    '/api/mcp/proposals'),
  rejectMcpProposal: (id)              => request('DELETE', `/api/mcp/proposals/${encodeURIComponent(id)}`),
  applyMcpProposal:  (id)              => request('POST',   `/api/mcp/proposals/${encodeURIComponent(id)}/apply`, {}),

  // ── CSV-Export (F-07) ──
  // These return a file download, not JSON — so they are plain URLs the
  // browser navigates to / anchors to, not request() calls.
  // v3.1.0 (Review I18N-10) — format 'local' = Tabelle in der Standardsprache, '1' = eingefroren
  exportMonthlyCsvUrl:      (u, f = '1') => fileUrl(`/api/export/${u}/monthly.csv${csvQuery(f)}`),
  exportReadingsCsvUrl:     (u, f = '1') => fileUrl(`/api/export/${u}/readings.csv${csvQuery(f)}`),
  exportDeliveriesCsvUrl:   (u, f = '1') => fileUrl(`/api/export/${u}/deliveries.csv${csvQuery(f)}`),
  exportTemperaturesCsvUrl: (f = '1')    => fileUrl(`/api/export/temperatures.csv${csvQuery(f)}`),
  // v3.6.0 (F1030) — eine Zeile je Abrechnungsperiode
  exportBillingCsvUrl:      (u, f = '1') => fileUrl(`/api/export/${u}/monthly.csv?period=billing${f === 'local' ? '&format=local' : ''}`),

  diagnostics:   ()                    => request('GET',  '/api/diagnostics'),

  // ── v1.3.0 — Lieferungen (Heizöl/Pellets) ──
  deliveries:    (u, meterId) => {
    const q = meterId ? `?meter_id=${encodeURIComponent(meterId)}` : '';
    return request('GET', `/api/utility/${u}/deliveries${q}`);
  },
  createDelivery:(u, data)     => request('POST',  `/api/utility/${u}/deliveries`, data),
  updateDelivery:(u, id, data) => request('PATCH', `/api/utility/${u}/deliveries/${id}`, data),
  deleteDelivery:(u, id)       => request('DELETE',`/api/utility/${u}/deliveries/${id}`),
  stockHistory:  (u, meterId)  => request('GET',   `/api/utility/${u}/meters/${meterId}/stock-history`),

  // ── v1.3.0 — Benchmark / Effizienz ──
  efficiency:    (year) => request('GET', `/api/benchmarks/efficiency${year ? `?year=${year}` : ''}`),

  // ── v1.3.0 — Tarifvergleich (Rückblick auf echte Monate) ──
  tariffComparison: (u, meterId, year) =>
    request('GET', `/api/utility/${u}/meters/${meterId}/tariff-comparison${year ? `?year=${year}` : ''}`),
  // v3.15.0 (B4, E56) — Lohnt sich ein dynamischer Tarif? (nur Strom)
  dynamicTariffCheck: (meterId) => request('GET', `/api/utility/strom/meters/${encodeURIComponent(meterId)}/dynamic-tariff-check`),

  // ── v2.3.0 — Wechselentscheidung (Prognose ab Wechseltermin) ──
  tariffSwitch: (u, meterId, switchDate) =>
    request('GET', `/api/utility/${u}/meters/${meterId}/tariff-switch${
      switchDate ? `?switch_date=${encodeURIComponent(switchDate)}` : ''}`),

  // ── v3.15.0 (B3, E54) — § 14a: Modul 1 oder 2? (liest nur; Eingaben als Parameter, nichts wird gespeichert) ──
  para14a: (params = {}) => {
    const q = new URLSearchParams(Object.entries(params).filter(([, v]) => v !== null && v !== undefined && v !== '')
      .map(([k, v]) => [k, typeof v === 'boolean' ? (v ? '1' : '0') : String(v)])).toString();
    return request('GET', `/api/para14a${q ? `?${q}` : ''}`);
  },

  // ── v1.3.0 — Empfehlungen ──
  recommendations:      (inclDismissed=false) =>
    request('GET', `/api/recommendations${inclDismissed ? '?include_dismissed=1' : ''}`),
  dismissRecommendation:(id, until=null) =>
    request('POST', `/api/recommendations/${id}/dismiss`, until ? { until } : {}),
  // v2.12.0 — Ausblenden zurücknehmen („Rückgängig")
  restoreRecommendation:(id) => request('DELETE', `/api/recommendations/${id}/dismiss`),
  // v3.11.0 (F1035) — Rechte als Kunde: alle Befunde (die Demo kennt nur die Liste ohne Filter → im Browser filtern)
  rights:               () => request('GET', '/api/rights'),
  // v3.11.0 (F1036) — Brief zu einem Befund: Vorschau als Text (JSON) und als PDF (Datei); schreibt nichts
  letterRender:         (data) => request('POST', '/api/letters/render', { ...data, format: 'text' }),
  letterPdf:            (data) => request('POST', '/api/letters/render', { ...data, format: 'pdf' }, { blob: true }),

  // ── v1.3.0 — Termine/Erinnerungen ──
  reminders:     ()           => request('GET',   '/api/reminders'),
  // v3.1.0 (H1) — Fristen und Termine aus einer Quelle (Dashboard, Kalender, HA)
  agenda:        (days = 90)  => request('GET',   `/api/agenda?days=${days}`),
  calendarUrl:   ()           => fileUrl('/api/calendar.ics'),
  createReminder:(data)       => request('POST',  '/api/reminders', data),
  updateReminder:(id, data)   => request('PATCH', `/api/reminders/${id}`, data),
  deleteReminder:(id)         => request('DELETE',`/api/reminders/${id}`),
  // v3.4.0 (F1024) — dazu Notiz und Beleg; die Antwort trägt `activity_id`
  reminderDone:  (id, dt=null, { note = '', attachmentId = null } = {}) => request('POST', `/api/reminders/${id}/done`,
    { ...(dt ? { done_date: dt } : {}), ...(note ? { note } : {}), ...(attachmentId ? { attachment_id: attachmentId } : {}) }),

  // ── v3.4.0 (F1024) — Erledigt mit Verlauf ──
  agendaDone:      (data)        => request('POST',   '/api/agenda/done', data),
  // Ohne Filter: der ganze Verlauf (die Ansicht filtert selbst; die Demo hält genau diese Antwort vor)
  activity:        (filter = {}) => {
    const q = new URLSearchParams(Object.entries(filter).filter(([, v]) => v != null && v !== '')).toString();
    return request('GET', `/api/activity${q ? `?${q}` : ''}`);
  },
  undoActivity:    (id)          => request('POST',   `/api/activity/${encodeURIComponent(id)}/undo`),
  updateActivity:  (id, data)    => request('PATCH',  `/api/activity/${encodeURIComponent(id)}`, data),
  clearActivity:   (before = '') => request('DELETE', `/api/activity${before ? `?before=${encodeURIComponent(before)}` : ''}`),
  // v3.5.0 — der Verlauf als CSV zum Nachweis (Datei-Download; Filter wie die Liste)
  activityCsvUrl:  (filter = {}) => {
    const q = new URLSearchParams(Object.entries(filter).filter(([, v]) => v != null && v !== '')).toString();
    return fileUrl(`/api/activity.csv${q ? `?${q}` : ''}`);
  },

  // ── v1.3.0 — PDF-Jahresbericht (Datei-Download, kein JSON) ──
  // v2.11.0 — `inline`: im Browser anzeigen statt herunterladen
  // v3.1.0 (I18N-12) — derselbe Bericht als Daten für die Druckansicht
  // v3.4.0 (F1025) — `detail`: Anhang „Zahlen im Detail“; `lang`: Sprache des
  // PDFs (ein Download schickt keinen Sprach-Header, sonst Standardsprache)
  // v3.5.0 — `utilities`: Teilbericht (Liste der Schlüssel; leer = alle), aus dem Dialog
  yearlyReport: (year, { detail = false, utilities = null } = {}) => request('GET', `/api/reports/yearly?year=${year}${detail ? '&detail=1' : ''}${utilities?.length ? `&utilities=${utilities.map(encodeURIComponent).join(',')}` : ''}`),
  // v3.6.0 — `flex`: Seite „Flexibilität“ (Ampel, Hebel, Zeitfenster)
  yearlyReportUrl: (year, { inline = false, lang = '', detail = false, utilities = null, billing = false, flex = false } = {}) => {
    const q = [year ? `year=${year}` : '', inline ? 'inline=1' : '', detail ? 'detail=1' : '', billing ? 'billing=1' : '', flex ? 'flex=1' : '',
      utilities?.length ? `utilities=${utilities.map(encodeURIComponent).join(',')}` : '',
      lang ? `lang=${encodeURIComponent(lang)}` : ''].filter(Boolean).join('&');
    // in der Demo liegt das PDF je Sprache in einem eigenen Ordner
    return fileUrl(`/api/reports/yearly.pdf${q ? '?' + q : ''}`, lang);
  },

  // ── v3.1.0 (H3, B2) — Verbrauch je Zeitraum ──
  periods:       (u, meterId)          => request('GET', `/api/utility/${u}/periods${meterId ? `?meter_id=${encodeURIComponent(meterId)}` : ''}`),
  createPeriod:  (u, data)             => request('POST', `/api/utility/${u}/periods`, data),
  updatePeriod:  (u, id, data)         => request('PATCH', `/api/utility/${u}/periods/${encodeURIComponent(id)}`, data),
  deletePeriod:  (u, id)               => request('DELETE', `/api/utility/${u}/periods/${encodeURIComponent(id)}`),
  importPeriodCsv: (u, meterId, csvText, { dryRun = false } = {}) =>
    request('POST', `/api/utility/${u}/meters/${meterId}/periods/import-csv${dryRun ? '?dry_run=1' : ''}`, csvText, { raw: true }),
  // ── v3.1.0 (H6) — Großhandelspreise (SMARD) und Monatspreise ──
  marketPrices:       ()                => request('GET',  '/api/market-prices'),
  importMarketPrices: (csvText, { dryRun = false } = {}) =>
    request('POST', `/api/market-prices/import-csv${dryRun ? '?dry_run=1' : ''}`, csvText, { raw: true }),
  syncSmard:          ()                => request('POST', '/api/market-prices/sync-smard', {}),
  updateCheck:        ()                => request('GET',  '/api/update-check'),   // v3.6.0
  importContractPrices: (u, id, csvText, { dryRun = false } = {}) =>
    request('POST', `/api/utility/${u}/contracts/${encodeURIComponent(id)}/prices/import-csv${dryRun ? '?dry_run=1' : ''}`, csvText, { raw: true }),
  // ── v3.1.0 (H5) — Versorgerrechnungen ──
  bills:         (u, meterId)          => request('GET', `/api/utility/${u}/bills${meterId ? `?meter_id=${encodeURIComponent(meterId)}` : ''}`),
  createBill:    (u, data)             => request('POST', `/api/utility/${u}/bills`, data),
  updateBill:    (u, id, data)         => request('PATCH', `/api/utility/${u}/bills/${encodeURIComponent(id)}`, data),
  deleteBill:    (u, id)               => request('DELETE', `/api/utility/${u}/bills/${encodeURIComponent(id)}`),
  billCompare:   (u, id)               => request('GET', `/api/utility/${u}/bills/${encodeURIComponent(id)}/check`),
  bookBill:      (u, id)               => request('POST', `/api/utility/${u}/bills/${encodeURIComponent(id)}/book`, {}),
  // ── v3.1.0 (H4) — CO₂-Preis und Aufteilung ──
  co2Costs:      (year)               => request('GET', `/api/co2-costs?year=${year}`),
  co2Split:      (year)               => request('GET', `/api/co2-split?year=${year}`),
  co2SplitPdfUrl: (year, { inline = false } = {}) => fileUrl(`/api/reports/co2-split.pdf?year=${year}${inline ? '&inline=1' : ''}`),
  heatPump:    (year)                   => request('GET', `/api/heat-pump?year=${encodeURIComponent(year)}`),   // v3.1.0 (H7)
  // v3.1.0 (H8) — Einordnung mit eigenen Vergleichswerten, Zeitreihen aus Portalen
  comparison:  (year)                   => request('GET', `/api/benchmarks/comparison${year ? `?year=${encodeURIComponent(year)}` : ''}`),
  importSeries: (u, meterId, csv, mapping, { dryRun = false } = {}) =>
    request('POST', `/api/utility/${u}/meters/${encodeURIComponent(meterId)}/import-series${dryRun ? '?dry_run=1' : ''}`, { csv, mapping }),
  // v3.14.0 (Paket B3) — Umzug aus einer anderen App: {csv, preset?, mapping?, series?}; lange Dateien, langes Zeitlimit
  householdImport: (body, { dryRun = false } = {}) =>
    request('POST', `/api/household/import-csv${dryRun ? '?dry_run=1' : ''}`, body, { timeoutMs: TIMEOUT_LONG_MS }),
  // v3.15.0 (Paket P6) — Erkennung am Kopf: {csv} (der Anfang der Datei) → {format: null | {id, name, mapping, evidence}}
  householdImportFormat: (csv) => request('POST', '/api/household/import-format', { csv }),
  // ── v3.1.0 (H6, MKT-14) — Ladestrom-Nachweis ──
  evReport:    (meterId, year, method = 'contract', flat = '') =>
    request('GET', `/api/reports/ev-charging?${evQuery(meterId, year, method, flat)}`),
  evReportUrl: (meterId, year, method, flat, ext) => fileUrl(`/api/reports/ev-charging.${ext}?${evQuery(meterId, year, method, flat)}`),
  // ── v3.3.0 (F1021) — Flexibilität: Viertelstunden, Börsenpreise je Viertelstunde ──
  flexibility:       (year) => request('GET', `/api/flexibility?year=${encodeURIComponent(year)}`),
  // v3.6.0 — nur die Zahl der Ergebniskarte (Kachel „Dein Hebel“ der Übersicht)
  flexibilitySummary: (year) => request('GET', `/api/flexibility?year=${encodeURIComponent(year)}&summary=1`),
  intervals:         ()     => request('GET', '/api/intervals'),
  deleteInterval:    (id)   => request('DELETE', `/api/intervals/${encodeURIComponent(id)}`),
  syncSmardIntervals: (year, month = null) => request('POST', `/api/market-prices/sync-smard-intervals?year=${encodeURIComponent(year)}${month ? `&month=${encodeURIComponent(month)}` : ''}`, {}, { timeoutMs: TIMEOUT_LONG_MS }),
  // ── v3.5.0 (F1027) — Tagesfilm: Energiefluss je Viertelstunde ──
  energyFlowDays:       ()      => request('GET', '/api/energy-flow/days'),
  energyFlowDay:        (date)  => request('GET', `/api/energy-flow/day?date=${encodeURIComponent(date)}`),
  energyFlowTypicalDay: (month) => request('GET', `/api/energy-flow/typical-day?month=${encodeURIComponent(month)}`),
  // ── v3.2.0 (F1022) — Ladevorgänge aus evcc: CSV-Export oder Abruf im Heimnetz ──
  evSessions:  (meterId, year)         => request('GET', `/api/ev-sessions?meter_id=${encodeURIComponent(meterId)}&year=${encodeURIComponent(year)}`),
  importEvcc:  (meterId, csv, { dryRun = false, counters = 'auto', loadpoint = null } = {}) =>
    request('POST', `/api/utility/strom/meters/${encodeURIComponent(meterId)}/import-evcc${dryRun ? '?dry_run=1' : ''}`, { csv, counters, loadpoint }),
  syncEvcc:    (meterId, { dryRun = false, counters = 'auto', loadpoint = null } = {}) =>
    request('POST', `/api/utility/strom/meters/${encodeURIComponent(meterId)}/sync-evcc${dryRun ? '?dry_run=1' : ''}`, { counters, loadpoint }, { timeoutMs: TIMEOUT_LONG_MS }),
  // ── v3.1.0 (H3, F1008) — Mietverhältnis ──
  tenancies:       ()                  => request('GET', '/api/tenancies'),
  createTenancy:   (data)              => request('POST', '/api/tenancies', data),
  updateTenancy:   (id, data)          => request('PATCH', `/api/tenancies/${encodeURIComponent(id)}`, data),
  deleteTenancy:   (id)                => request('DELETE', `/api/tenancies/${encodeURIComponent(id)}`),
  tenancyBudget:   (id)                => request('GET', `/api/tenancies/${encodeURIComponent(id)}/budget`),
  tenancyStatements: (id)              => request('GET', `/api/tenancies/${encodeURIComponent(id)}/statements`),
  createStatement: (id, data)          => request('POST', `/api/tenancies/${encodeURIComponent(id)}/statements`, data),
  updateStatement: (id, sid, data)     => request('PATCH', `/api/tenancies/${encodeURIComponent(id)}/statements/${encodeURIComponent(sid)}`, data),
  deleteStatement: (id, sid)           => request('DELETE', `/api/tenancies/${encodeURIComponent(id)}/statements/${encodeURIComponent(sid)}`),

  // ── v3.1.0 (H2) — Belege (Fotos, PDFs) und Texterkennung im Heimnetz ──
  attachments:      ()                  => request('GET', '/api/attachments'),
  uploadAttachment: (blob, kind, name)  => request('POST',
    `/api/attachments?kind=${encodeURIComponent(kind)}${name ? `&name=${encodeURIComponent(name)}` : ''}`,
    blob, { raw: true, timeoutMs: TIMEOUT_LONG_MS }),
  attachmentUrl:    (id)                => `${BASE}/api/attachments/${encodeURIComponent(id)}`,
  deleteAttachment: (id, { confirm = false } = {}) => request('DELETE', `/api/attachments/${encodeURIComponent(id)}${confirm ? '?confirm=1' : ''}`),
  ocrReading:       (attachmentId)      => request('POST', '/api/ocr/reading', { attachment_id: attachmentId }, { timeoutMs: TIMEOUT_LONG_MS }),
  // v3.7.0 — PDF eines Belegs zum Lesen im Browser (pdf.js); in der Demo eine fertige Datei
  inboxFileUrl:     (attachmentId)      => (DEMO ? demoFileUrl(`/api/attachments/${attachmentId}`, getLocale())
    : `${BASE}/api/attachments/${encodeURIComponent(attachmentId)}`),

  // ── v3.7.0 — Posteingang für Versorgerpost ──
  inbox:            ()                  => request('GET', '/api/inbox'),
  inboxUpload:      (blob, name)        => request('POST', `/api/inbox${name ? `?name=${encodeURIComponent(name)}` : ''}`,
    blob, { raw: true, timeoutMs: TIMEOUT_LONG_MS }),
  inboxEntry:       (id)                => request('GET', `/api/inbox/${encodeURIComponent(id)}`),
  updateInbox:      (id, data)          => request('PATCH', `/api/inbox/${encodeURIComponent(id)}`, data),
  // v3.15.0 (#124) — alle Dokumente: Liste, Name, Stellen
  documents:        ()                  => request('GET', '/api/documents'),
  documentsCount:   ()                  => request('GET', '/api/documents?count=1'),
  renameDocument:   (id, label)         => request('PATCH', `/api/documents/${encodeURIComponent(id)}`, { label }),
  linkDocument:     (id, l)             => request('POST', `/api/documents/${[id, 'links', l.type, l.utility, l.id].map(encodeURIComponent).join('/')}`, {}),
  unlinkDocument:   (id, l)             => request('DELETE', `/api/documents/${[id, 'links', l.type, l.utility, l.id].map(encodeURIComponent).join('/')}`),
  deleteInbox:      (id, { confirm = false } = {}) => request('DELETE', `/api/inbox/${encodeURIComponent(id)}${confirm ? '?confirm=1' : ''}`),   // v3.15.0 (#123) — zugeordnet: 409 mit `detail.links`
  // Auslesen: erst die Art, dann die Felder — je Schritt bis zu 300 s am Server
  inboxClassify:    (id, pages, { consent = false, fresh = false, timeoutMs = TIMEOUT_LONG_MS } = {}) =>
    request('POST', `/api/inbox/${encodeURIComponent(id)}/classify`, { pages, consent, fresh }, { timeoutMs }),
  inboxExtract:     (id, pages, { consent = false, fresh = false, timeoutMs = TIMEOUT_LONG_MS } = {}) =>
    request('POST', `/api/inbox/${encodeURIComponent(id)}/extract`, { pages, consent, fresh }, { timeoutMs }),
  inboxApply:       (id, proposals)     => request('POST', `/api/inbox/${encodeURIComponent(id)}/apply`, { proposals }),
  inboxQueue:       (ids = null)        => request('POST', '/api/inbox/queue', ids ? { ids } : {}),
  inboxCancelQueue: ()                  => request('DELETE', '/api/inbox/queue'),
  inboxReview:      ()                  => request('GET', '/api/inbox/review'),
  // v3.7.0 (Haushalt aus Dokumenten) — Entwurf über alle ausgelesenen Dokumente, Übernehmen der Auswahl
  inboxDraft:       ()                  => request('GET', '/api/inbox/draft'),
  inboxDraftApply:  (payload)           => request('POST', '/api/inbox/draft/apply', payload, { timeoutMs: TIMEOUT_LONG_MS }),
  // v3.7.0 (Paket betrieb) — überwachter Ordner (nur Verwalter), Termin zu einer Mahnung, Akte
  inboxFolderScan:  ()                  => request('POST', '/api/inbox/folder', {}),
  inboxRemind:      (id, date)          => request('POST', `/api/inbox/${encodeURIComponent(id)}/remind`, { date }),
  dossier:          (utility, { meterId = null, contractId = null } = {}) => request('GET',
    `/api/utility/${encodeURIComponent(utility)}/dossier?${new URLSearchParams(contractId ? { contract_id: contractId } : { meter_id: meterId || '' })}`),

  // ── v3.4.0 (N1019) — Hilfe auf dem Server: eine Seite der Doku dieses Release und ihre Bilder ──
  docPage:     (path) => request('GET', `/api/docs?path=${encodeURIComponent(path)}`),
  // Die Version in der Adresse macht das Bild unveränderlich (Cache) — in der Demo eine fertige Datei
  docAssetUrl: (path) => (DEMO ? demoDocAssetUrl(path)
    : `${BASE}/api/docs/asset?path=${encodeURIComponent(path)}&v=${encodeURIComponent(appVersion())}`),
};

/** v3.15.0 (b4c, #88) — längste Pause nach 429, auf die ein Schritt beim Laden der Börsenpreise von selbst wartet. */
export const MARKET_WAIT_MAX_MS = 150000;

/**
 * v3.15.0 (b4c, #88) — ein Schritt beim Laden von Börsenpreisen (Karte „Lohnt sich ein dynamischer Tarif?“, Seite Flexibilität).
 * Bittet die Quelle nach 429 um eine kurze Pause (Code `errors.marketPrices.rateLimited`, `detail.retry_at` höchstens
 * MARKET_WAIT_MAX_MS entfernt; Energy-Charts erlaubt 2 Anfragen je Minute), sagt `onWait(detail)` das an, der Schritt wartet bis
 * dahin und fragt genau einmal neu. Längere Pausen und alle anderen Fehler gehen weiter. Die Pause hält der Server ohnehin ein.
 * Wird die Ansicht während der Pause verlassen (Signal der Navigation, wie bei Leseanfragen), fragt der Schritt nicht neu und
 * endet nie: Nichts malt über die neue Ansicht.
 * @param {() => Promise<any>} call
 * @param {(detail: {retry_at: string, source?: string, time?: string}) => void} [onWait]
 * @param {{sleep?: (ms: number) => Promise<void>, signal?: AbortSignal|null}} [opts]  `sleep` für Tests; `signal` Standard: die laufende Navigation
 */
export async function marketStep(call, onWait = () => {}, { sleep = (ms) => new Promise(r => setTimeout(r, ms)), signal = navSignal } = {}) {
  try {
    return await call();
  } catch (e) {
    const at = e?.code === 'errors.marketPrices.rateLimited' ? Date.parse(e?.detail?.retry_at || '') : NaN;
    const wait = at - Date.now();
    if (!(wait > 0 && wait <= MARKET_WAIT_MAX_MS)) throw e;
    onWait(e.detail);
    await sleep(wait + 1000);
    if (signal?.aborted) return pending();   // Ansicht verlassen: nicht weiter, nichts melden
    return call();
  }
}

/** Version der ausgelieferten App (index.php setzt sie an <body>). */
function appVersion() {
  return (typeof document !== 'undefined' && document.body?.getAttribute('data-app-version')) || '';
}
