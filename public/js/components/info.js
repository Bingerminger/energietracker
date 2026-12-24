// =====================================================================
// v2.13.0 (Review DOC-10, UI-17) — Erklärungen zum Antippen.
//
// Bis v2.12 standen Erklärungen zu Kennzahlen fast nur in `title`-Attributen:
// am Mac beim Überfahren sichtbar, auf dem iPhone gar nicht. `info('hdd')`
// setzt einen ⓘ-Knopf neben ein Label; Tippen oder Klicken öffnet die
// Erklärung aus dem Glossar-Katalog (`glossary.<id>` in den Sprachdateien).
// Der Katalog ist die einzige Quelle — die Hilfe-Ansicht listet dieselben
// Einträge.
// =====================================================================
import { t, tp, getLocale, getCurrencySymbol, getCurrencyMinor } from '../lib/i18n.js';
import { escapeHtml, fmt } from '../lib/format.js';
import { icon } from '../lib/icons.js';

/** Alle Begriffe des Glossars (Schlüssel unter `glossary.`). */
export const GLOSSARY = [
  'hdd', 'heatingLimit', 'heatingSignature', 'baseload', 'weatherAdjusted', 'climateNormal',
  'r2', 'models', 'movingAverage', 'forecastBlend', 'anomaly',
  'balance', 'advance', 'workingPrice', 'basePrice', 'specialPayment',
  'offer', 'switchDate', 'noticeDeadline', 'breakEven',
  'baseline', 'calorificValue', 'zNumber', 'cutoffDate', 'efficiency',
  'feedIn', 'selfConsumption', 'autarky', 'selfConsumptionRate',
  'estimated', 'tankBook', 'subMeter', 'co2Avoided',
  // v3.1.0 (H3) — Verbrauch je Zeitraum, Mieter-Paket, Warmwasser
  'periodCapture', 'uvi', 'prepayment', 'utilityStatement', 'dhw',
  // v3.1.0 (H4) — CO₂-Preis und Aufteilung
  'co2Price', 'co2Split',
  // v3.1.0 (H6) — dynamischer Tarif, § 14a EnWG
  'dynamicTariff', 'module14a',
  // v3.1.0 (H7) — Wärmepumpe
  'jaz',
  // v3.3.0 (F1021) — Flexibilität
  'profileFactor',
  // v3.5.0 (F1027) — Tagesfilm
  'typicalDay',
  // v3.6.0 (F1030) — Abrechnungsjahr statt Kalenderjahr; das laufende Jahr in beiden Ansichten
  'billingYear', 'runningYear',
  // v3.6.0 (F1031) — Prognose-Werkstatt
  'scenario',
  // v3.15.0 (F1045) — Mengenaufteilung bei Preisänderung
  'degreeDayNumber',
];

export const glossaryTerm = (id) => t(`glossary.${id}.term`);
export const glossaryText = (id) => t(`glossary.${id}.text`);

// v3.1.0 (Review I18N-27) — So heißt das auf der Rechnung des eingestellten
// Landes. Die Begriffe kommen aus dem Länderprofil (GET /api/countries,
// Config\Countries); app.js und die Einstellungen setzen das Land.
let bill = { code: null, terms: {}, portal: null };
// v3.15.0 (C1) — Quelle und Gültigkeit der Länderwerte (`value_sources` am Profil, aus dem Länderkern; nur wo er welche nennt)
let valueSources = {};

/** @param {object|null} profile Länderprofil aus /api/countries */
export function setBillContext(profile) {
  bill = { code: profile?.code || null, terms: profile?.bill_terms || {}, portal: profile?.comparison_portal || null };
  valueSources = profile?.value_sources && typeof profile.value_sources === 'object' ? profile.value_sources : {};
}

// ── v3.15.0 (C1) — ⓘ an Länderwerten: Wert, Gültigkeit (ab, bis), Quelle (Norm) und nächste Prüfung ──────────
// Das ⓘ steht nur, wo das Länderprofil den Wert nennt (De\DeRules::valueSources); in einem Land ohne eigenes Modul gibt
// es keins. Eine Norm erscheint nur, wenn ihr Wortlaut abgerufen ist (der Server schickt nur zitierbare Quellen).

/**
 * Die Zeilen eines Länderwerts, die im Jahr `year` bzw. am Tag `on` gelten, für die Verbrauchsart `utility` (eine Zeile
 * mit `utilities` gilt nur für diese Arten); null, wenn das Profil den Wert nicht nennt.
 * @returns {{unit: string, next_review: ?string, rows: Array<object>}|null}
 */
export function countryValueRows(key, { year = null, on = null, utility = null } = {}) {
  const src = valueSources[key];
  if (!src || !Array.isArray(src.rows)) return null;
  const from = year != null ? `${year}-01-01` : on;
  const to = year != null ? `${year}-12-31` : on;
  const rows = src.rows.filter(r => (!Array.isArray(r.utilities) || !utility || r.utilities.includes(utility))
    && (from == null || ((r.valid_from == null || r.valid_from <= to) && (r.valid_to == null || r.valid_to >= from))));
  return { unit: src.unit, next_review: src.next_review ?? null, rows };
}

/** Ein Wert in seiner Einheit (META `unit` des Länderkerns). */
function countryValueText(v, unit) {
  if (v == null || typeof v === 'object') return '';
  // v3.15.0 (co2) — Cent, wo der Wert sie hat: der Preis für EU-ETS-1-Wärme (80,63 €/t) wurde mit null Stellen zu „81“
  if (unit === 'EUR/t') return `${fmt.num(v, Number.isInteger(v) ? 0 : 2)} ${getCurrencySymbol()}/t`;
  // v3.15.0 (Feinschliff, Vermerk B3 § 2) — so viele Nachkommastellen wie der Wert hat, höchstens drei: Die Umlagen nach
  // dem EnFG (0,451 ct/kWh) wurden mit null Stellen zu „0“; die Ladestrom-Pauschale (34) bleibt ohne
  if (unit === 'ct/kWh') return `${fmt.num(v, Math.min(3, (String(v).split('.')[1] || '').length))} ${getCurrencyMinor()}/kWh`;
  if (unit === '%') return fmt.pct(v / 100, 0);
  if (unit === 'days') return tp('countryValue.days', v);
  return fmt.num(v);
}

/** „gilt für 2026“, „gilt vom … bis …“, „gilt seit …“, „gilt bis …“, „gilt ohne Befristung“. */
function countryValidity(r) {
  const a = r.valid_from, b = r.valid_to;
  if (a && b && a.endsWith('-01-01') && b.endsWith('-12-31') && a.slice(0, 4) === b.slice(0, 4)) return t('countryValue.validYear', { year: a.slice(0, 4) });
  if (a && b) return t('countryValue.validRange', { from: fmt.date(a), to: fmt.date(b) });
  if (a) return t('countryValue.validFrom', { from: fmt.date(a) });
  if (b) return t('countryValue.validUntil', { to: fmt.date(b) });
  return t('countryValue.validOpen');
}

/**
 * Inhalt des ⓘ zu einem Länderwert (HTML, alles escaped): je geltende Zeile Wert und Gültigkeit; ein noch nicht
 * veröffentlichter oder fehlender Jahreswert als Satz; die zitierbaren Quellen mit Verweis und Abrufdatum; die nächste
 * Prüfung; „Hinweis, keine Rechtsberatung.“ Leer, wenn das Profil den Wert nicht nennt. Exportiert für die Tests.
 */
export function countryValueHtml(key, { year = null, on = null, utility = null } = {}) {
  const r = countryValueRows(key, { year, on, utility });
  if (!r) return '';
  const lines = [];
  const sources = new Map();
  for (const row of r.rows) {
    for (const s of row.sources || []) if (s?.norm) sources.set(s.key || s.norm, s);
    if (row.pending) {
      lines.push(escapeHtml(t('countryValue.pending', { year: String(row.valid_from).slice(0, 4), date: fmt.date(row.expected_by) })));
      continue;
    }
    const value = countryValueText(row.value, r.unit);
    lines.push(`${value ? `<strong>${escapeHtml(value)}</strong> · ` : ''}${escapeHtml(countryValidity(row))}`);
  }
  if (!r.rows.length && year != null) lines.push(escapeHtml(t('countryValue.missing', { year })));
  const src = [...sources.values()].map(s => {
    const norm = s.url ? `<a href="${escapeHtml(s.url)}" target="_blank" rel="noopener noreferrer" data-role="country-value-norm">${escapeHtml(s.norm)}</a>` : escapeHtml(s.norm);
    return s.checked_on ? `${norm} (${escapeHtml(t('countryValue.checkedOn', { date: fmt.date(s.checked_on) }))})` : norm;
  });
  return `<div data-role="country-value" data-key="${escapeHtml(key)}">${lines.map(l => `<p class="info-pop__text">${l}</p>`).join('')}</div>`
    + (src.length ? `<p class="info-pop__bill" data-role="country-value-source">${escapeHtml(t('countryValue.source'))} ${src.join(', ')}</p>` : '')
    + (r.next_review ? `<p class="info-pop__bill" data-role="country-value-review">${escapeHtml(t('countryValue.nextReview', { date: fmt.date(r.next_review) }))}</p>` : '')
    + `<p class="info-pop__bill">${escapeHtml(t('rights.notAdvice'))}</p>`;
}

/**
 * ⓘ-Knopf zu einem Länderwert (CO₂-Preis, Steuern, Pauschalen, Fristen) neben der Stelle, die ihn nennt. `term` ist die
 * Überschrift der Erklärung. Leer, wenn das Länderprofil den Wert nicht nennt (jedes Land außer Deutschland). Nicht in
 * Links oder Knöpfe setzen.
 */
export function countryInfo(key, { term = '', year = null, on = null, utility = null } = {}) {
  if (!countryValueRows(key, { year, on, utility })) return '';
  const label = t('countryValue.explain', { term });
  const data = [['year', year], ['on', on], ['utility', utility]].filter(([, v]) => v != null && v !== '')
    .map(([k, v]) => ` data-cv-${k}="${escapeHtml(String(v))}"`).join('');
  return `<button type="button" class="info-btn" data-country-value="${escapeHtml(key)}" data-info-term="${escapeHtml(term)}"${data} aria-expanded="false" aria-label="${escapeHtml(label)}">${icon('info', { size: 16 })}</button>`;
}

/** Wortlaut auf der Rechnung zu einer Glossar-ID oder null. Schweiz: je Sprache. */
export function billTerm(id) {
  let terms = bill.terms || {};
  if (Object.values(terms).some(v => v && typeof v === 'object')) {
    terms = terms[getLocale()] || Object.values(terms)[0] || {};
  }
  return typeof terms[id] === 'string' ? terms[id] : null;
}

/** „Auf deiner Rechnung (Land): „…"" oder ''. */
export function billLine(id) {
  const term = billTerm(id);
  return term ? t('help.onYourBill', { country: t(`countries.${bill.code}`), term }) : '';
}

/** Amtlicher Tarifvergleich des Landes: { url, country } oder null. */
export function billPortal() {
  return bill.portal ? { url: bill.portal, country: t(`countries.${bill.code}`) } : null;
}

/** HTML eines ⓘ-Knopfs zum Glossar-Begriff `id`. Nicht in Links oder Knöpfe setzen. */
export function info(id) {
  const label = t('help.explain', { term: glossaryTerm(id) });
  return `<button type="button" class="info-btn" data-glossary="${escapeHtml(id)}" aria-expanded="false" aria-label="${escapeHtml(label)}">${icon('info', { size: 16 })}</button>`;
}

/**
 * ⓘ-Knopf mit einer Erklärung, die nicht im Glossar steht — etwa der Grund,
 * warum genau diese Ablesung als unplausibel markiert ist. Ohne Glossar-Link.
 */
export function infoNote(term, text) {
  const label = t('help.explain', { term });
  return `<button type="button" class="info-btn" data-info-term="${escapeHtml(term)}" data-info-text="${escapeHtml(text)}" aria-expanded="false" aria-label="${escapeHtml(label)}">${icon('info', { size: 16 })}</button>`;
}

let open = null;   // { btn, pop }

function close(returnFocus = false) {
  if (!open) return;
  const { btn, pop } = open;
  open = null;
  pop.remove();
  btn.setAttribute('aria-expanded', 'false');
  if (returnFocus) btn.focus();
}

// Unter dem Knopf, im Fenster gehalten. Auf schmalen Bildschirmen steht die
// Erklärung als Blatt über der Tab-Leiste (CSS), dann entfällt die Rechnung.
function place(btn, pop) {
  if (window.matchMedia?.('(max-width: 600px)')?.matches) return;
  const r = btn.getBoundingClientRect();
  const w = pop.offsetWidth;
  const h = pop.offsetHeight;
  const left = Math.min(Math.max(8, r.left + r.width / 2 - w / 2), window.innerWidth - w - 8);
  let top = r.bottom + 8;
  if (top + h > window.innerHeight - 8) top = Math.max(8, r.top - h - 8);
  pop.style.left = `${Math.round(left + window.scrollX)}px`;
  pop.style.top = `${Math.round(top + window.scrollY)}px`;
}

function show(btn) {
  const id = btn.dataset.glossary;
  const term = id ? glossaryTerm(id) : (btn.dataset.infoTerm || '');
  const text = id ? glossaryText(id) : (btn.dataset.infoText || '');
  // v3.15.0 (C1) — Länderwert: Wert, Gültigkeit, Quelle, nächste Prüfung statt eines Satzes
  const cv = btn.dataset.countryValue;
  const year = btn.dataset.cvYear != null ? Number(btn.dataset.cvYear) : null;
  close();
  const pop = document.createElement('div');
  pop.className = 'info-pop';
  pop.id = 'info-pop';
  pop.setAttribute('role', 'dialog');
  pop.setAttribute('aria-label', term);
  pop.innerHTML = `
    <strong class="info-pop__term">${escapeHtml(term)}</strong>
    ${cv ? countryValueHtml(cv, { year, on: btn.dataset.cvOn || null, utility: btn.dataset.cvUtility || null })
      : `<p class="info-pop__text">${escapeHtml(text)}</p>`}
    ${id && billLine(id) ? `<p class="info-pop__bill">${escapeHtml(billLine(id))}</p>` : ''}
    ${id ? `<a class="info-pop__more" href="#/help?term=${encodeURIComponent(id)}">${escapeHtml(t('help.moreInGlossary'))}</a>` : ''}
    <button type="button" class="info-pop__close" aria-label="${escapeHtml(t('common.close'))}"><span aria-hidden="true">×</span></button>`;
  document.body.appendChild(pop);
  btn.setAttribute('aria-expanded', 'true');
  btn.setAttribute('aria-controls', pop.id);
  open = { btn, pop };
  place(btn, pop);
  pop.querySelector('.info-pop__close')?.addEventListener('click', () => close(true));
}

let installed = false;

/**
 * Einmal beim Start: ein Handler für alle ⓘ-Knöpfe, auch für später
 * gerenderte. In der Capture-Phase, damit ein ⓘ in einer sortierbaren
 * Tabellenüberschrift oder einer Karte mit eigenem Klick nur sich selbst
 * auslöst.
 */
export function installInfoPopovers() {
  if (installed) return;
  installed = true;
  document.addEventListener('click', (e) => {
    const btn = e.target.closest?.('.info-btn');
    if (btn) {
      e.preventDefault();
      e.stopPropagation();
      if (open?.btn === btn) close(); else show(btn);
      return;
    }
    if (open && !open.pop.contains(e.target)) close();
  }, true);
  // Escape schließt nur die Erklärung, nicht einen Dialog darunter
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && open) { e.stopPropagation(); close(true); }
  }, true);
  window.addEventListener('et:route', () => close());
  window.addEventListener('resize', () => close());
}
