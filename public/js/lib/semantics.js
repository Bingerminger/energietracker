// =====================================================================
// v2.13.0 (Review FE-06, UI-18, UI-19) — was eine Zahl je Verbrauchsart
// bedeutet, an einer Stelle.
//
// Bis v2.12 behandelten Übersicht, Analyse und Tabellen jede Verbrauchsart
// als Verbrauch: Weniger Einspeisung erschien grün, ein Erlös als „Kosten",
// und ein Guthaben als negative Zahl. Die Arten kommen aus der SSOT
// (`accounting_kind` in `/api/utilities`).
// =====================================================================
import { t, tp, getLocale } from './i18n.js';
import { fmt, escapeHtml } from './format.js';

export const isFeedIn     = (u) => u?.accounting_kind === 'feed_in';
export const isGeneration = (u) => u?.accounting_kind === 'generation';
export const isPv         = (u) => isFeedIn(u) || isGeneration(u);
/** Mehr ist besser: Einspeisung und Erzeugung. */
export const moreIsBetter = (u) => isPv(u);
/** Gas: m³ werden über Zustandszahl × Brennwert zu kWh (Rechnungsprüfung, m³-Spalte). */
export const usesGasFactors = (u) => u?.unit === 'm³' && u?.consumption_unit === 'kWh';

/** Farbklasse einer Veränderung: mehr Verbrauch rot, mehr Einspeisung grün. */
export function changeTone(delta, u) {
  if (!delta) return '';
  const good = moreIsBetter(u) ? delta > 0 : delta < 0;
  return good ? 'ton-ok' : 'ton-fehler';
}

/**
 * Saldo in Kundensicht (Review UI-18, Entscheidung „saldo"): „Guthaben
 * 449,72 €" grün, „Nachzahlung 62,74 €" rot — ohne Vorzeichen. Intern gilt
 * Kosten − Abschläge, positiv heißt Nachzahlung; bei der Einspeisung ist ein
 * positiver Saldo ein Anspruch an den Netzbetreiber.
 *
 * `signed` ist die Form für dichte Tabellen: Vorzeichen aus Kundensicht,
 * „+" heißt Guthaben.
 *
 * @param {number|null|undefined} v
 * @param {object} u  Verbrauchsart
 * @param {(n: number) => string} [money]  Formatierer, Standard fmt.eur
 */
/**
 * v3.7.0 (Nachlauf vor dem Release) — Spanne einer unsicheren Saldo-Schätzung
 * (`projection_uncertain.projected_range`) als kurzer Text, etwa „ca. 120 € Guthaben
 * bis ca. 80 € Nachzahlung“ — dieselben Wörter wie der Satz der Saldo-Karte. Positiver
 * Saldo = Nachzahlung. Kein Punktwert: Wo die Schätzung unsicher ist, steht nur die Spanne.
 *
 * @param {object|null|undefined} unc
 * @returns {string} leer ohne Spanne
 */
export function uncertainRangeText(unc) {
  const r = Array.isArray(unc?.projected_range) ? unc.projected_range.map(Number) : null;
  if (!r || r.length !== 2 || !r.every(Number.isFinite)) return '';
  const word = (v) => Math.abs(v) < 1 ? t('balanceUncertain.even')
    : t(v > 0 ? 'balanceUncertain.due' : 'balanceUncertain.credit', { amount: t('report.fmt.approx', { amount: fmt.eur0(Math.abs(v)) }) });
  const [a, b] = balanceRangeEnds(r);
  return t('balanceUncertain.short', { low: word(a), high: word(b) });
}

/**
 * v3.9.0 (Paket doku, Befund am Heizgrenze-Hinweis) — die Enden einer Saldo-Spanne
 * (positiv = Nachzahlung) in Lesereihenfolge: Liegen beide im Guthaben, vom kleineren zum
 * größeren Betrag („zwischen ca. 325 € und ca. 431 € Guthaben“; bis dahin „zwischen ca. 431 €
 * Guthaben und ca. 325 € Guthaben“, der Zahl nach). Sonst der Zahl nach: Guthaben vor
 * Nachzahlung, zwei Nachzahlungen vom kleineren zum größeren Betrag. Für Saldo-Karte,
 * Vertragsübersicht, „Wohin geht mein Geld?“ und den Heizgrenze-Hinweis.
 *
 * @param {number[]} r  [ein Ende, anderes Ende]
 * @returns {number[]}  [zuerst, danach]
 */
export function balanceRangeEnds(r) {
  const lo = Math.min(Number(r[0]), Number(r[1])), hi = Math.max(Number(r[0]), Number(r[1]));
  return hi < 0 ? [hi, lo] : [lo, hi];
}

/**
 * v3.10.0 (Skeptiker v3.9.0, R2-3; Wirklichkeitsabgleich) — der erwartete Saldo zur Abrechnung,
 * eine Quelle für Saldo-Karte, Einsteiger-Übersicht und Vertragsübersicht: die Summe einer
 * Abrechnung über mehrere Verträge (`settle_balance`), sonst der Vertrag selbst; dazu die Spanne
 * einer unsicheren Schätzung (`unc`) oder die Breite einer sicheren (`band`, ab 1 €), beide um
 * die übrigen Verträge verschoben (`settle_range`). Positiv = Nachzahlung.
 *
 * @param {object|null|undefined} c  Zeile des Vertragsstatus (oder `contract` der Übersicht)
 * @returns {{value: number, unc: object|null, band: object|null, settled: boolean}|null}
 */
export function expectedBalance(c) {
  if (!c || c.projected_end_balance == null || !Number.isFinite(Number(c.projected_end_balance))) return null;
  const settled = c.settle_balance != null && Number.isFinite(Number(c.settle_balance));
  // v3.10.0 (Skeptiker H3) — die Spanne der Summe aus allen Teilen (`settle_range`); unsicher, wenn ein Teil
  // unsicher ist (`settle_uncertain`). Ältere Server ohne `settle_uncertain`: die Unsicherheit des Vertrags selbst
  const sr = settled && Array.isArray(c.settle_range) && c.settle_range.length === 2 ? c.settle_range.map(Number) : null;
  const own = Array.isArray(c.projection_uncertain?.projected_range) ? c.projection_uncertain : null;
  const unc0 = settled && 'settle_uncertain' in c ? (Array.isArray(c.settle_uncertain?.projected_range) ? c.settle_uncertain : null) : own;
  const unc = unc0 && sr ? { ...unc0, projected_range: sr } : unc0;
  const ownBand = Number(c.projection_band?.half) >= 1 ? c.projection_band : null;
  const band = unc ? null
    : sr && Math.abs(sr[1] - sr[0]) >= 2 ? { level_pct: 80, estimated_days: 0, weather: 0, ...(ownBand || {}), low: sr[0], high: sr[1], half: (sr[1] - sr[0]) / 2 }
    : settled ? null : ownBand;
  return { value: settled ? Number(c.settle_balance) : Number(c.projected_end_balance), unc, band, settled };
}

/**
 * v3.10.0 (R2-3) — die Breite einer sicheren Schätzung als kurzer Zusatz, dieselben Wörter
 * wie die Spanne: „je nach Wetter und Schätzung ca. 480 € bis ca. 550 € Guthaben“; ohne
 * Wetterteil (Strom, Wasser) „je nach Schätzung …“; ohne gemessene Streuung (H2) „zu wenige
 * gemessene Monate, je nach Schätzung …“. Leer ohne Band.
 * @param {object|null|undefined} band  `projection_band` bzw. `expectedBalance().band`
 * @returns {string}
 */
export function bandText(band) {
  const range = band ? uncertainRangeText({ projected_range: [band.low, band.high] }) : '';
  if (!range) return '';
  if (band.few_measured) return t('balanceBand.shortFew', { range });
  return t(Number(band.weather) > 0 ? 'balanceBand.short' : 'balanceBand.shortNoWeather', { range });
}

export function balanceView(v, u, money = fmt.eur, kind = 'result') {
  const n = Number(v);
  if (v == null || !Number.isFinite(n)) return null;
  // v3.15.0 (E79) — Ergebnis oder Prognose: unbekannte Art gilt als Ergebnis (wie bis v3.14)
  const k = BALANCE_KINDS.includes(kind) ? kind : 'result';
  // v3.12.0 (Sichtung S1) — neutral nur bei genau 0, und dann ohne Betrag
  if (Math.abs(n) < 0.005) {
    return { credit: null, amount: 0, word: t('saldo.even'), kind: k, phrase: t('saldo.even'), cls: 'muted', signed: t('saldo.even') };
  }
  const feed = isFeedIn(u);
  const credit = isFeedIn(u) ? n > 0 : n < 0;
  const amount = Math.abs(n);
  // Schlüssel: Ergebnis saldo.<credit|due|payout|reclaim>, Prognose und Stand saldo.<outlook|stand>.<…>
  const side = feed ? (credit ? 'payout' : 'reclaim') : (credit ? 'credit' : 'due');
  const word = k === 'result' ? t(`saldo.${side}`) : t(`saldo.${k}.${side}`);
  return {
    credit,
    amount,
    word,
    // v3.15.0 (E79) — Rot nur für echte Forderungen (Ergebnis); Prognose und Stand ruhig
    cls: credit ? 'ton-ok' : k === 'result' ? 'ton-fehler' : 'ton-info',
    signed: `${credit ? '+' : '−'}${money(amount)}`,
    kind: k,
    // Betrag mit Wort in der Reihenfolge der Sprache: „Guthaben 40,00 €“, „40,00 € zu viel“
    phrase: k === 'result' ? `${word} ${money(amount)}` : t(`saldo.${k}.amount.${side}`, { amount: money(amount) }),
  };
}

/**
 * v3.15.0 (E79) — die drei Arten eines Saldos. Die Wörter „Nachzahlung“ und „Guthaben“ (Einspeisung „Auszahlung“ und
 * „Rückforderung“) gehören nur zu Ergebnissen (Rechnung, abgelaufenes Abrechnungsjahr, beendeter Vertrag,
 * Schlussrechnung). Prognosen (laufendes Abrechnungsjahr, Werkstatt, Saldo-Verlauf in der Zukunft) sprechen über den
 * Abschlag („etwa 85 € fehlen“, „etwa 40 € zu viel“), der Stand dazwischen über das bisher Gezahlte.
 *   result   Ergebnis       outlook   Prognose bis zur Abrechnung       stand   Stand im laufenden Zeitraum
 */
export const BALANCE_KINDS = ['result', 'outlook', 'stand'];

/**
 * v3.15.0 (E79) — Art eines Vertragssaldos aus den Daten, nie aus dem Text: beendet (`is_past`) oder abgerechnet
 * (`settled_until`) ist ein Ergebnis, sonst eine Prognose (`outlook`) bzw. mit `stand` der Stand bis heute.
 * @param {object|null|undefined} c  Zeile des Vertragsstatus
 * @param {'outlook'|'stand'} [open]  Art, solange der Vertrag läuft
 */
export function balanceKindOf(c, open = 'outlook') {
  if (!c) return open;
  return c.is_past || c.phase === 'past' || (typeof c.settled_until === 'string' && c.settled_until !== '') ? 'result' : open;
}

/**
 * v3.12.0 (Sichtung S1) — ein Saldo als fertiges HTML: Wort und Betrag in der Farbe seines Vorzeichens, bei genau 0
 * nur das Wort. Die eine Stelle für Karten, Zeilen und Sätze, leer ohne Saldo.
 * @param {number|null|undefined} v  positiv = Nachzahlung (Einspeisung: Anspruch)
 * @param {object} u  Verbrauchsart
 * @param {(n: number) => string} [money]
 * @returns {string}
 */
export function balanceHtml(v, u, money = fmt.eur, kind = 'result') {
  const b = balanceView(v, u, money, kind);
  if (!b) return '';
  return b.credit === null
    ? `<span class="${b.cls}" data-saldo="even">${escapeHtml(b.word)}</span>`
    : `<span class="${b.cls}" data-saldo="${b.credit ? 'credit' : 'due'}" data-saldo-kind="${b.kind}">${escapeHtml(b.phrase)}</span>`;
}

/**
 * v3.12.0 (Sichtung S1) — der Schlüssel unter `utility.verdict` nach dem Vorzeichen. Der Server meldet `verdict` mit einer
 * Toleranz von 5 € (API, bleibt); die Oberfläche nennt bis auf den Cent, wohin der Saldo zeigt.
 * v3.15.0 (E79) — derselbe Schlüssel für Prognosen unter `utility.outlook` („Abschlag reicht“, „Abschlag reicht nicht“).
 */
export function verdictKey(v, u) {
  const b = balanceView(v, u);
  if (!b || b.credit === null) return 'balanced';
  if (isFeedIn(u)) return b.credit ? 'payout' : 'reclaim';
  return b.credit ? 'refund' : 'surcharge';
}

/**
 * v3.12.0 (Sichtung S1) — Katalogtext mit Teilen, die schon HTML sind: Der Rest wird maskiert, die Teile bleiben.
 * @param {string} key
 * @param {object} params  Parameter als Text
 * @param {Object<string, string>} html  Parameter als fertiges HTML
 * @returns {string}
 */
export function tHtml(key, params, html) {
  const names = Object.keys(html);
  const marks = Object.fromEntries(names.map((k, i) => [k, `\u0001${i}\u0002`]));
  return escapeHtml(t(key, { ...params, ...marks })).replace(/\u0001(\d+)\u0002/g, (_, i) => html[names[Number(i)]]);
}

/**
 * v3.12.0 (Sichtung S1) — die Spanne einer unsicheren Schätzung wie `uncertainRangeText`, jedes Ende in der Farbe seines
 * Vorzeichens: Eine Spanne über die Null hinweg zeigt Grün und Rot, statt neutral zu bleiben.
 * @param {object|null|undefined} unc
 * @returns {string} leer ohne Spanne
 */
export function uncertainRangeHtml(unc) {
  const r = Array.isArray(unc?.projected_range) ? unc.projected_range.map(Number) : null;
  if (!r || r.length !== 2 || !r.every(Number.isFinite)) return '';
  const end = (v) => {
    if (Math.abs(v) < 1) return `<span class="muted" data-saldo="even">${escapeHtml(t('balanceUncertain.even'))}</span>`;
    const text = t(v > 0 ? 'balanceUncertain.due' : 'balanceUncertain.credit', { amount: t('report.fmt.approx', { amount: fmt.eur0(Math.abs(v)) }) });
    // v3.15.0 (E79) — eine Spanne ist immer eine Prognose: ruhig statt Rot
    return `<span class="${v > 0 ? 'ton-info' : 'ton-ok'}" data-saldo="${v > 0 ? 'due' : 'credit'}" data-saldo-kind="outlook">${escapeHtml(text)}</span>`;
  };
  const [a, b] = balanceRangeEnds(r);
  return tHtml('balanceUncertain.short', {}, { low: end(a), high: end(b) });
}

/**
 * v3.9.0 (Skeptiker N8) — Kachel „Kosten“: Bei einer Art mit Verträgen ohne Vertrag
 * im Jahr und ohne Kosten heißt es „kein Vertrag“ statt „0,00 €“ (nicht im
 * Abrechnungsjahr, nicht bei Einspeisung und Lieferungen).
 */
export function costWithoutContract({ u, hasContract, cost, billing = false, delivery = false }) {
  return !billing && !hasContract && !isFeedIn(u) && !delivery && u?.has_contracts !== false && Math.abs(Number(cost) || 0) < 0.005;
}

/**
 * v3.13.0 — Kosten ohne Arbeitspreis: Gilt in einem der Monate (bzw. im Abrechnungsjahr) ein Vertrag ohne
 * Arbeitspreis (`price_missing` vom Server), gibt es keinen Kostenbetrag (nicht 0 €, nicht nur den Grundpreis),
 * sondern „Preis fehlt“. Eine Stelle für Startansicht der Verbrauchsart und Übersicht. Einspeisung und Erzeugung
 * brauchen keinen Arbeitspreis.
 * @param {{u: object, rows?: Array<object>, billing?: object|null}} o
 * @returns {boolean}
 */
export function costPriceMissing({ u, rows = [], billing = null }) {
  if (isFeedIn(u) || isGeneration(u)) return false;
  return billing ? !!billing.price_missing : (rows || []).some(r => r && r.price_missing);
}

/**
 * v3.14.0 (E22) — Teilmonate ohne Preis: Tage ohne Arbeitspreis in Monaten, die ihre Kosten der Tage mit Preis nennen
 * (`price_missing_days` vom Server), über die Zeilen summiert. Die Summe zählt diese Monate mit; der Hinweis „Preis fehlt
 * für n Tage“ steht neben dem Betrag. Einspeisung und Erzeugung brauchen keinen Arbeitspreis.
 * @param {{u: object, rows?: Array<object>}} o
 * @returns {number}
 */
/**
 * v3.14.0 (Paket D4b, W2-31, W2-50) — Tage ohne Arbeitspreis im erwarteten Saldo eines Vertrags: `price_missing_days`; zeigt die
 * Zeile die Summe einer Abrechnung über mehrere Verträge (expectedBalance), die aller Teile (`settle_price_missing_days`). Der
 * Saldo zählt sie ohne Verbrauchskosten und ist vorläufig: Saldo-Karte, Vertragsübersicht und Übersicht nennen dann kein Urteil.
 * 0 bei der Einspeisung und ganz ohne Preis (`price_missing`). Eine Stelle für alle Ansichten (vorher `cardMissingDays`).
 * @param {object} c  Zeile des Vertragsstatus (oder `contract` von /api/summary, dort sind es schon die Tage der Summe)
 * @param {object} u  Verbrauchsart
 * @returns {number}
 */
export function balanceMissingDays(c, u) {
  if (!c || isFeedIn(u) || c.price_missing) return 0;
  const settled = !!expectedBalance(c)?.settled && 'settle_measured' in c;
  return Number(settled ? c.settle_price_missing_days : c.price_missing_days) || 0;
}

/**
 * v3.15.0 (GitHub #88, E86) — Vertrag mit Preisen je Monat: woher der Preis eines Monats ohne eigenen Preis kommt, ein kurzer
 * Satz an der Zeile. `price_carried` (bis zum laufenden Monat; der laufende hat fast nie schon einen Preis und heißt darum
 * „vorläufig“, kein Fehler), `price_assumed` (künftige Monate). Leer mit eigenem Preis und bei festen Preisen.
 * @param {object} r  Monatszeile (Verbrauch, Abrechnungsjahr oder Prognose)
 * @returns {string}
 */
export function monthlyPriceText(r) {
  const c = r?.price_carried;
  if (c) return t(c.running ? 'monthlyPrice.running' : 'monthlyPrice.carried', { month: fmt.month(c.from) });
  return r?.price_assumed ? t('monthlyPrice.assumed', { month: fmt.month(r.price_assumed.from) }) : '';
}

/** v3.15.0 (#88) — dieselbe Angabe als Zeile unter dem Betrag, ruhig (kein Warnton); leer ohne Kennzeichen. */
export function monthlyPriceHtml(r) {
  const text = monthlyPriceText(r);
  return text ? `<br><span class="muted small" data-role="monthly-price">${escapeHtml(text)}</span>` : '';
}

/**
 * v3.15.0 (#88, E86) — die Sätze zum Saldo (`price_months` des Vertragsstatus): vergangene Monate ohne Preis mit der Bitte um
 * den Import, der laufende Monat als Normalfall, künftige Monate gezählt als Annahme.
 * @param {{carried?: Array<object>, assumed?: Array<object>}|undefined} pm
 * @returns {Array<{role: string, text: string}>}
 */
export function monthlyPriceNotes(pm) {
  const out = [];
  const past = (pm?.carried || []).filter(m => !m.running);
  if (past.length) {
    const items = past.map(m => fmt.month(m.ym));
    let list = items.join(', ');
    try { list = new Intl.ListFormat(getLocale(), { type: 'conjunction' }).format(items); } catch { /* ältere Umgebung */ }
    out.push({ role: 'balance-price-carried', text: tp('monthlyPrice.carriedNote', past.length, { list }) });
  }
  const now = (pm?.carried || []).find(m => m.running);
  if (now) out.push({ role: 'balance-price-running', text: t('monthlyPrice.runningNote', { month: fmt.month(now.ym), from: fmt.month(now.from) }) });
  const n = (pm?.assumed || []).length;
  if (n) out.push({ role: 'balance-price-assumed', text: tp('monthlyPrice.assumedNote', n, { count: n }) });
  return out;
}

export function priceMissingDays({ u, rows = [] }) {
  if (isFeedIn(u) || isGeneration(u)) return 0;
  return (rows || []).reduce((s, r) => s + (r && !r.price_missing && Number(r.price_missing_days) > 0 ? Number(r.price_missing_days) : 0), 0);
}

// ── v3.15.0 (W2a, B8) — Prognose-Werkstatt: eine Regel für Veränderungen ─────────────────────────────────────────
// Worte statt Vorzeichen, der Betrag ohne Vorzeichen. Geld: „spart 54 €“ / „kostet 54 € mehr“. Mengen, Prozente,
// CO₂: „12 % weniger“ / „12 % mehr“. `delta` ist Szenario − Ausgangsfall wie `totals.delta` der API; eine Ersparnis
// der Rangliste (positiv = weniger) wird vorher umgedreht. „keine Änderung“, wenn der Betrag gerundet 0 zeigt.
// Karte, Kennzahlen, Rangliste, Vergleich, Druck und Jahresbericht sprechen damit gleich.

const roundsToZero = (n, f) => f(Math.abs(n)) === f(0);

/**
 * Eine Veränderung der Kosten in Worten.
 * @param {number|null|undefined} delta  Szenario − Ausgangsfall, positiv = teurer
 * @param {(n: number) => string} [money]  Formatierer, Standard fmt.eur
 * @returns {{tone: 'less'|'more'|'same', text: string}}
 */
export function costChange(delta, money = fmt.eur) {
  const n = Number(delta);
  if (delta == null || !Number.isFinite(n) || roundsToZero(n, money)) return { tone: 'same', text: t('scenario.none') };
  return n < 0 ? { tone: 'less', text: t('scenario.change.saves', { amount: money(-n) }) }
    : { tone: 'more', text: t('scenario.change.costsMore', { amount: money(n) }) };
}

/**
 * Eine Veränderung einer Menge (kWh, %, kg) in Worten.
 * @param {number|null|undefined} delta  positiv = mehr
 * @param {(n: number) => string} f  Formatierer des Betrags (ohne Vorzeichen), etwa `v => fmt.pct(v / 100, 1)`
 * @returns {{tone: 'less'|'more'|'same', text: string}}
 */
export function amountChange(delta, f) {
  const n = Number(delta);
  if (delta == null || !Number.isFinite(n) || roundsToZero(n, f)) return { tone: 'same', text: t('scenario.none') };
  return { tone: n < 0 ? 'less' : 'more', text: t(n < 0 ? 'scenario.change.less' : 'scenario.change.more', { value: f(Math.abs(n)) }) };
}

/**
 * Die große Zahl der Ergebniskarte: die Veränderung in ganzen Euro mit dem Wort, bei kaum einer Änderung
 * („same“ der Karte, unter 1 €) „unter 1 €“. Nie „±0“ oder ein Vorzeichen.
 * @param {number} delta  Szenario − Ausgangsfall
 * @param {'less'|'more'|'same'} tone  Ton der Karte
 */
export function cardBig(delta, tone) {
  return tone === 'same' ? t('scenario.card.bigSame', { amount: fmt.eur0(1) }) : costChange(delta, fmt.eur0).text;
}

/**
 * Stromkosten netto der PV (Netzbezug minus Erlös der Einspeisung): unter null als „… Überschuss“, nie mit Minus.
 * @param {number|null|undefined} v
 * @param {(n: number) => string} [money]
 */
export function netCostText(v, money = fmt.eur) {
  const n = Number(v);
  if (v == null || !Number.isFinite(n)) return '–';
  return n < 0 && !roundsToZero(n, money) ? t('scenario.pv.netGain', { amount: money(-n) }) : money(Math.max(n, 0));
}

/**
 * v3.15.1 (#155) — worauf Ersparnis und Amortisation der PV rechnen (`payback` bzw. eine Jahreszeile aus GET /api/pv-summary).
 * Übersicht, Kachel und Karte sagen dasselbe:
 *   projected  „aus n Monaten hochgerechnet“, wenn der Nutzen je Jahr auf weniger als zwölf Monaten steht, sonst ''
 *   unknown    kein Monat ist bekannt, weil Preis oder Ablesung fehlt: kein Betrag statt 0 €
 *   gaps       fertiges HTML je Lücke, als Satz: „Ohne n Monate: Strompreis fehlt.“ mit dem Weg zum Vertrag, „… Stromzähler
 *              nicht abgelesen.“ Mit `short` (Kachel) eine kurze Zeile, die selbst der Link ist.
 * @param {object|null|undefined} p
 * @param {{short?: boolean}} [o]
 * @returns {{projected: string, unknown: boolean, gaps: string[]}}
 */
export function paybackNotes(p, { short = false } = {}) {
  const price = Number(p?.months_without_price) || 0;
  const readings = Number(p?.months_without_readings) || 0;
  const months = Number(p?.months) || 0;
  const line = (s) => escapeHtml(short ? s : `${s.charAt(0).toLocaleUpperCase(getLocale())}${s.slice(1)}.`);
  const link = (inner) => `<a href="#/utility/strom/contracts" data-role="payback-add-price">${inner}</a>`;
  const gaps = [];
  if (price > 0) {
    const text = line(tp('pv.payback.withoutPrice', price));
    gaps.push(`<span data-role="payback-without-price">${short ? link(text) : `${text} ${link(escapeHtml(t('priceMissing.add')))}`}</span>`);
  }
  if (readings > 0) gaps.push(`<span data-role="payback-without-readings">${line(tp('pv.payback.withoutReadings', readings))}</span>`);
  return {
    projected: p?.avg_benefit_12m_eur != null && months > 0 && months < 12 ? tp('pv.payback.fromMonths', months) : '',
    unknown: p?.months === 0 && gaps.length > 0,
    gaps,
  };
}

/**
 * v3.15.0 (E76 R6) — Vermerk an einem beendeten Vertrag, den eine Rück- oder Nachzahlung von Hand nach dem Ende ausgleicht
 * (Vertragsstatus `settled_by_hand`, ConsumptionService::settledByHand): „ausgeglichen am … (Rückzahlung von Hand)“, bei
 * anderem Betrag „teilweise ausgeglichen: … von …“. Die Zahl daneben bleibt das Ergebnis. Ohne Feld ''.
 */
export function byHandNote(c) {
  const h = c?.settled_by_hand;
  if (!h || typeof h.date !== 'string' || !Number.isFinite(Number(h.amount)) || !Number.isFinite(Number(h.of))) return '';
  return h.full
    ? t(h.kind === 'surcharge' ? 'contractsPast.byHand.surcharge' : 'contractsPast.byHand.refund', { date: fmt.date(h.date) })
    : t('contractsPast.byHand.partial', { amount: fmt.eur(Number(h.amount)), of: fmt.eur(Number(h.of)) });
}
