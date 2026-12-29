// =====================================================================
// v3.15.0 (B3, E54) — Karte „§ 14a: Modul 1 oder 2?“ unter Wechsel prüfen (views/tariff.js), für alle mit einem
// Wärmepumpen- oder Wallbox-Zähler in Deutschland.
//
// Eine Rechnung, nur auf dem Server: GET /api/para14a (Para14aService → De\DeRules::gridModules) liefert Vorbelegung und
// Ergebnis; jede Eingabe fragt neu. Eingaben bleiben in der Karte und werden nicht gespeichert (E54). Nur geänderte
// Felder gehen als Parameter mit (vorbelegt ist nicht eingegeben, Lektion 68): Ein vorbelegtes Feld trägt `data-auto`,
// bis jemand es ändert.
//
// Quelle und Gültigkeit stehen im ⓘ an den Quellen und als Links darunter. v3.15.0 (Feinschliff, Vermerk B3 § 2): das ⓘ
// aus dem Länderkern wie an jedem Länderwert (components/info.js countryInfo, Schlüssel `para14a` in
// De\DeRules::UI_VALUES), dazu je ein ⓘ an den beiden Umlagen (`enfg_kwkg`, `enfg_offshore`) mit dem Wert des Jahres.
//
// v3.15.0 (b3b, #89) — § 14a vollständig: Mit PV der Netzbezug aus den Viertelstunden (die Sonne deckt zuerst den
// Haushalt, ⓘ im Rechenweg mit BK8-22/010-A Rn. 117); ohne eigenen Zählpunkt der Aufbau des neuen (Kaskade oder daneben,
// daneben mit verlorenem Eigenverbrauch); Modul 3 per Schattenvertrag als eigene Zeile „angenommen“ (`result_assumed`);
// dynamischer Tarif nur für das Gerät (Rn. 118) als Satz mit Betrag.
// =====================================================================
import { api } from '../api.js';
import { t, tp, getCurrencyMinor } from '../lib/i18n.js';
import { fmt as f, escapeHtml as esc, parseDecimal, formatForInput, todayIso } from '../lib/format.js';
import { info, infoNote, countryInfo } from './info.js';
import { tilesHtml, foldHtml } from '../lib/blocks.js';
import { energyChartsNote } from './dynamic-tariff-card.js';

/**
 * Zahlenfelder: Schlüssel der API, Katalogschlüssel des Namens, nur ohne eigenen Zählpunkt (`newPoint`), nur neuer
 * Zählpunkt daneben mit PV (`parallel`, v3.15.0 b3b), nur Stufe Experte; `signed` darf unter 0 liegen (v3.15.1, #149:
 * Modul 3 kann mehr kosten, als es spart).
 */
const FIELDS = [
  { key: 'kwh', label: 'tariff.para14a.field.kwh' },
  { key: 'ap_ct', label: 'tariff.para14a.field.ap', net: 'ap_net' },
  { key: 'module1_eur', label: 'tariff.para14a.field.module1', net: 'module1_net' },
  { key: 'supplier_base_eur_month', label: 'tariff.para14a.field.supplierBase', newPoint: true },
  { key: 'metering_eur', label: 'tariff.para14a.field.metering', newPoint: true },
  { key: 'install_eur', label: 'tariff.para14a.field.install', newPoint: true },
  { key: 'solar_kwh', label: 'tariff.para14a.field.solar', newPoint: true, parallel: true },
  { key: 'household_ct', label: 'tariff.para14a.field.householdCt', newPoint: true, parallel: true },
  { key: 'feed_in_ct', label: 'tariff.para14a.field.feedInCt', newPoint: true, parallel: true },
  { key: 'module3_eur', label: 'tariff.para14a.field.module3', expert: true, signed: true },
];

const NOTE_FLAGS = ['module1_mismatch', 'module1_too_low', 'levy_assumed', 'without_grid_base_price', 'module1_floor_possible',
  'self_use_unknown', 'self_use_price_missing'];

/** v3.15.0 (b3b-F2) — Aufbau eines neuen Zählpunkts mit PV (Reihenfolge wie Para14aService::NEW_POINTS). */
const NEW_POINTS = ['cascade', 'parallel'];

/**
 * Die Karte in `box` (leer, wenn es keine gibt: anderes Land, kein Gerät). Gibt eine Funktion zum Aufräumen zurück.
 * @param {HTMLElement} box
 */
export async function mountPara14a(box) {
  const state = { base: {}, input: {}, timer: null, seq: 0 };
  const first = await api.para14a({}).catch(e => ({ error: e }));
  if (first?.error) { box.innerHTML = `<div class="infobox infobox--fehler">${esc(first.error.message || first.error)}</div>`; return () => {}; }
  if (!first?.supported) { box.innerHTML = ''; return () => {}; }
  render(box, state, first);
  return () => clearTimeout(state.timer);
}

function render(box, state, d) {
  const dev = d.devices.find(x => x.id === d.device_id) || d.devices[0];
  box.innerHTML = `<div class="card para14a" data-role="para14a">
    <h2 class="card__title">${esc(t('tariff.para14a.title'))}${info('module14a')}</h2>
    <p class="muted small">${esc(t('tariff.para14a.intro'))}</p>
    <div class="toolbar">
      <label>${esc(t('tariff.para14a.device'))}
        <select class="select" data-role="p14-device">${d.devices.map(x =>
          `<option value="${esc(x.id)}" ${x.id === dev.id ? 'selected' : ''}>${esc(x.name || x.id)}</option>`).join('')}</select></label>
      <label>${esc(t('tariff.para14a.year'))}
        <select class="select" data-role="p14-year">${d.years.map(y => `<option value="${y}" ${y === d.year ? 'selected' : ''}>${y}</option>`).join('')}</select></label>
    </div>
    <label class="check"><input type="checkbox" data-role="p14-own" ${d.inputs.own_point ? 'checked' : ''}> ${esc(t('tariff.para14a.ownPoint'))}</label>
    <p class="settings-field__hint" data-role="p14-own-hint">${esc(t(dev.estimated ? 'tariff.para14a.ownPointEstimate' : dev.own_point ? 'tariff.para14a.ownPointFound' : 'tariff.para14a.ownPointNone'))}</p>
    <div class="fgrid" data-role="p14-form">${d.pv ? newPointHtml(d) : ''}${FIELDS.map(fl => fieldHtml(fl, d)).join('')}</div>
    <div data-role="p14-result" aria-live="polite">${resultHtml(d)}</div>
    ${/* v3.15.0 (Feinschliff fs3, fs-F7) — der eine Aufklapper der App statt eines rohen <details> */ ''}
    ${foldHtml({ id: 'p14-details-head', level: 3, flat: true, title: t('tariff.para14a.detailsTitle'), role: 'p14-details', cls: 'para14a__details', body: `
      <div data-role="p14-way">${wayHtml(d)}</div>
      <ul class="small">${['notRetro', 'module3', 'notFinal', ...(d.pv ? ['pv'] : []), 'basicSupply', ...(dev.estimated ? ['estimate'] : [])].map(k => `<li>${esc(t(`tariff.para14a.hint.${k}`))}</li>`).join('')}</ul>
      <div data-role="p14-sources">${sourcesHtml(d)}</div>` })}
  </div>`;
  toggleNewPoint(box, d.inputs.own_point, d.inputs.new_point);

  box.querySelector('[data-role="p14-device"]').addEventListener('change', e => reload(box, state, { device_id: e.target.value, year: d.year }));
  box.querySelector('[data-role="p14-year"]').addEventListener('change', e => reload(box, state, { device_id: dev.id, year: e.target.value }));
  state.base = { device_id: dev.id, year: d.year };
  state.own = d.inputs.own_point;
  state.newPoint = d.inputs.new_point;
  box.querySelector('[data-role="p14-own"]').addEventListener('change', e => {
    state.input.own_point = e.target.checked;
    state.own = e.target.checked;
    toggleNewPoint(box, state.own, state.newPoint);
    schedule(box, state);
  });
  box.querySelector('[data-role="p14-new-point"]')?.addEventListener('change', e => {
    // die Vorgabe geht nicht als Parameter mit: dieselbe Anfrage wie ohne Wahl (die Pages-Demo hat sie vorberechnet)
    if (e.target.value === NEW_POINTS[0]) delete state.input.new_point; else state.input.new_point = e.target.value;
    state.newPoint = e.target.value;
    toggleNewPoint(box, state.own, state.newPoint);
    schedule(box, state);
  });
  box.querySelectorAll('[data-p14]').forEach(el => el.addEventListener(el.type === 'checkbox' ? 'change' : 'input', () => {
    if (el.type === 'checkbox') { state.input[el.dataset.p14] = el.checked; schedule(box, state); return; }
    const raw = el.value.trim();
    const n = raw === '' ? null : parseDecimal(raw);
    const bad = raw !== '' && (n === null || (n < 0 && !('signed' in el.dataset)));
    if (bad) el.setAttribute('aria-invalid', 'true'); else el.removeAttribute('aria-invalid');
    if (bad) return;
    // Geleert: wieder die Vorbelegung (der Server rechnet mit ihr, das Feld zeigt sie nach dem Neurechnen wieder an)
    if (n === null) { delete state.input[el.dataset.p14]; el.dataset.auto = ''; }
    else { state.input[el.dataset.p14] = n; delete el.dataset.auto; }
    schedule(box, state);
  }));
}

/** v3.15.0 (b3b-F2) — Aufbau des neuen Zählpunkts (nur mit PV, nur ohne eigenen Zählpunkt): ein Feld im Raster wie die Zahlen. */
function newPointHtml(d) {
  return `<div class="field field--m" data-new-point data-role="p14-new-point-wrap">
    <label for="p14-new-point">${esc(t('tariff.para14a.newPoint.label'))}</label>
    <select class="select" id="p14-new-point" data-role="p14-new-point">${NEW_POINTS.map(k =>
      `<option value="${k}" ${k === d.inputs.new_point ? 'selected' : ''}>${esc(t(`tariff.para14a.newPoint.${k}`))}</option>`).join('')}</select>
  </div>`;
}

/** Ein Zahlenfeld mit Vorbelegung und Satz darunter; Arbeitspreis und Betrag mit Schalter „netto“. */
function fieldHtml(fl, d) {
  const src = d.input_source?.[fl.key] ?? null;
  let value = d.inputs[fl.key];
  let auto = src === 'prefill';
  // Arbeitspreis ohne Eingabe: der aus dem Betrag zurückgerechnete, vorbelegt
  if (fl.key === 'ap_ct' && value == null && d.result?.ap_source === 'module1') { value = d.result.ap_ct; auto = true; }
  const attrs = `${fl.newPoint ? ' data-new-point' : ''}${fl.parallel ? ' data-parallel' : ''}${fl.expert ? ' data-min-level="expert"' : ''}`;
  return `<div class="field field--m"${attrs}>
    <label for="p14-${fl.key}">${esc(t(fl.label))}</label>
    <input class="input" id="p14-${fl.key}" data-p14="${fl.key}" type="text" ${/* die Zifferntastatur am Telefon hat kein Minus */ fl.signed ? 'data-signed inputmode="text"' : 'inputmode="decimal"'} autocomplete="off"
      value="${esc(formatForInput(value))}"${auto ? ' data-auto' : ''}>
    ${fl.net ? `<label class="check small"><input type="checkbox" data-p14="${fl.net}" ${d.inputs[fl.net] ? 'checked' : ''}> ${esc(t('tariff.para14a.net'))}</label>` : ''}
    <span class="settings-field__hint" data-role="p14-hint-${fl.key}">${esc(fieldHint(fl.key, d))}</span>
  </div>`;
}

/** Woher ein Wert kommt bzw. warum er fehlt (ein Satz, leer = nichts zu sagen). */
// v3.15.0 (W4) — exportiert für den Render-Test (Satz zur geschätzten Wärmepumpe mit PV)
export function fieldHint(key, d) {
  const p = d.prefill?.[key] || null;
  const src = d.input_source?.[key] ?? null;
  if (key === 'kwh') {
    // v3.15.0 (b3b) — mit PV aus den Viertelstunden (Netzbezug bzw. daneben der ganze Verbrauch), Kaskade, Schätzung
    if (src === 'prefill' && p?.basis === 'intervals') {
      const parallel = !d.inputs.own_point && d.inputs.new_point === 'parallel';
      return t(parallel ? 'tariff.para14a.from.kwhParallel' : 'tariff.para14a.from.kwhIntervals',
        { year: p.year, total: f.int(p.consumption_kwh), solar: f.int(p.solar_kwh) });
    }
    if (src === 'prefill' && p?.basis === 'cascade') return t('tariff.para14a.from.kwhCascade', { year: p.year });
    if (src === 'prefill' && p?.basis === 'estimate') return t('tariff.para14a.from.kwhEstimate', { year: p.year, low: f.int(p.low), high: f.int(p.high) });
    // v3.15.0 (W4) — geschätzte Wärmepumpe mit PV: Netzbezug als Spanne, die Sonne deckt zuerst den Haushalt
    if (src === 'prefill' && p?.basis === 'estimate_grid') return t('tariff.para14a.from.kwhEstimateGrid', { year: p.year, total: f.int(p.consumption_kwh), low: f.int(p.low), high: f.int(p.high) });
    if (src === 'prefill' && p?.year) return t('tariff.para14a.from.kwh', { year: p.year });
    if (src !== 'input' && p?.reason) return t(`tariff.para14a.missing.${p.reason}`);
    return '';
  }
  if (key === 'ap_ct' && src !== 'input' && d.result?.ap_source === 'module1') return t('tariff.para14a.from.ap');
  if (key === 'module1_eur' && src === 'prefill' && p?.from) return t('tariff.para14a.from.module1', { date: f.date(p.from) });
  if (key === 'supplier_base_eur_month' && src === 'prefill') return t('tariff.para14a.from.supplierBase');
  if (key === 'metering_eur' && src === 'prefill') return t('tariff.para14a.from.metering');
  if (key === 'module3_eur' && src === 'prefill' && p?.year) return t('tariff.para14a.from.module3', { year: p.year });
  // v3.15.0 (W4) — bei der geschätzten Wärmepumpe kommt die Sonne aus den Monaten, nicht aus Viertelstunden
  if (key === 'solar_kwh' && src === 'prefill' && p?.basis === 'estimate') return t('tariff.para14a.from.solarEstimate', { year: p.year });
  if (key === 'solar_kwh' && src === 'prefill' && p?.year) return t('tariff.para14a.from.solar', { year: p.year });
  if (key === 'household_ct' && src === 'prefill') return t('tariff.para14a.from.householdCt');
  if (key === 'feed_in_ct' && src === 'prefill') return t('tariff.para14a.from.feedInCt');
  return '';
}

/** Felder eines neuen Zählpunkts nur ohne eigenen; die drei für den Eigenverbrauch nur daneben (v3.15.0 b3b). */
function toggleNewPoint(box, own, newPoint) {
  box.querySelectorAll('[data-new-point]').forEach(el => {
    el.hidden = !!own || (el.hasAttribute('data-parallel') && newPoint !== 'parallel');
  });
}

function schedule(box, state) {
  clearTimeout(state.timer);
  state.timer = setTimeout(() => recalc(box, state), 400);
}

async function recalc(box, state) {
  const seq = ++state.seq;
  let d;
  try { d = await api.para14a({ ...state.base, ...state.input }); }
  catch (e) {
    if (seq !== state.seq) return;
    box.querySelector('[data-role="p14-result"]').innerHTML = `<div class="infobox infobox--fehler">${esc(e.message || e)}</div>`;
    return;
  }
  if (seq !== state.seq || !d?.supported) return;
  box.querySelector('[data-role="p14-result"]').innerHTML = resultHtml(d);
  box.querySelector('[data-role="p14-way"]').innerHTML = wayHtml(d);
  box.querySelector('[data-role="p14-sources"]').innerHTML = sourcesHtml(d);
  // vorbelegte Felder und Sätze nachziehen (zurückgerechneter Arbeitspreis), Eingaben bleiben, wie sie sind
  for (const fl of FIELDS) {
    const el = box.querySelector(`[data-p14="${fl.key}"]`);
    if (el && 'auto' in el.dataset) {
      const v = fl.key === 'ap_ct' && d.result?.ap_source === 'module1' ? d.result.ap_ct : (d.input_source?.[fl.key] === 'prefill' ? d.inputs[fl.key] : null);
      el.value = formatForInput(v);
    }
    const hint = box.querySelector(`[data-role="p14-hint-${fl.key}"]`);
    if (hint) hint.textContent = fieldHint(fl.key, d);
  }
}

async function reload(box, state, base) {
  state.input = {};
  clearTimeout(state.timer);
  try { render(box, state, await api.para14a(base)); }
  catch (e) { box.querySelector('[data-role="p14-result"]').innerHTML = `<div class="infobox infobox--fehler">${esc(e.message || e)}</div>`; }
}

/** Kacheln Modul 1 | Modul 2 | Unterschied, „lohnt ab“, Umbau, Hinweise. */
export function resultHtml(d) {
  const r = d.result;
  if (!r) return '';
  if (r.status !== 'ok') {
    return `<div class="infobox infobox--info" data-role="p14-need-price">${esc(t('tariff.para14a.needPrice'))}${notesHtml(r)}</div>${dynamicHtml(d)}`;
  }
  const kwh = f.int(r.break_even_kwh);
  const lines = [];
  if (r.advantage_eur != null) {
    const m3 = r.module3_eur ? ` ${t('tariff.para14a.tile.withModule3', { amount: f.money(r.module3_eur) })}` : '';
    const m2Note = r.own_point ? 'tariff.para14a.tile.module2NoteOwn' : r.self_use_loss_eur != null ? 'tariff.para14a.tile.module2NoteLoss' : 'tariff.para14a.tile.module2Note';
    lines.push(tilesHtml([
      { title: t('tariff.para14a.tile.module1'), value: f.money(r.module1_total_eur), note: t('tariff.para14a.tile.module1Note') + m3, role: 'p14-m1' },
      { title: t('tariff.para14a.tile.module2'), value: f.money(r.module2_total_eur), note: t(m2Note), role: 'p14-m2' },
      { title: t('tariff.para14a.tile.diff'), value: f.money(Math.abs(r.advantage_eur)),
        note: t(r.advantage_eur > 0 ? 'tariff.para14a.tile.module2Better' : r.advantage_eur < 0 ? 'tariff.para14a.tile.module1Better' : 'tariff.para14a.tile.same'), role: 'p14-diff' },
    ], { label: t('tariff.para14a.title') }));
  }
  lines.push(`<p data-role="p14-break-even"><strong>${esc(t('tariff.para14a.breakEven', { kwh }))}</strong>${r.kwh == null ? ` ${esc(t('tariff.para14a.breakEvenOnly'))}` : ''}</p>`);
  if (r.payback_years != null) lines.push(`<p data-role="p14-payback">${esc(tp('tariff.para14a.payback', r.payback_years, { count: f.dec(r.payback_years, 1) }))}</p>`);
  return lines.join('') + module3LossHtml(r) + assumedHtml(d) + notesHtml(r) + dynamicHtml(d);
}

/**
 * v3.15.1 (#149) — Modul 3 kostet mehr, als es spart: Der Verlust zählt oben mit, hier steht daneben, was ohne Modul 3
 * herauskäme (`without_module3`). Nur die Rechnung, kein Rat.
 */
function module3LossHtml(r) {
  const w = r.without_module3;
  if (!w) return '';
  const tail = w.advantage_eur == null ? t('tariff.para14a.breakEven', { kwh: f.int(w.break_even_kwh) })
    : w.advantage_eur > 0 ? t('tariff.para14a.module3Loss.module2Better', { amount: f.money(w.advantage_eur) })
    : w.advantage_eur < 0 ? t('tariff.para14a.module3Loss.module1Better', { amount: f.money(-w.advantage_eur) })
    : t('tariff.para14a.tile.same');
  return `<p class="small" data-role="p14-module3-loss">${esc(t('tariff.para14a.module3Loss.head', { amount: f.money(-r.module3_eur) }))} ${esc(tail)}</p>`;
}

/**
 * v3.15.0 (b3b-F5) — Modul 3 per Schattenvertrag, getrennt vom echten Wert: eine eigene Zeile mit Modul 1 und dem
 * angenommenen Modul 3 gegen Modul 2 (`result_assumed`), oder was fehlt.
 */
function assumedHtml(d) {
  const a = d.module3_assumed;
  if (!a) return '';
  const ra = d.result_assumed;
  if (a.value == null || !ra || ra.status !== 'ok') {
    return `<p class="small" data-role="p14-assumed">${esc(t('tariff.para14a.assumed.noIntervals', { label: a.label, year: a.year }))}</p>`;
  }
  const head = t(a.value < 0 ? 'tariff.para14a.assumed.headLoss' : 'tariff.para14a.assumed.head',
    { label: a.label, year: a.year, module3: f.money(Math.abs(a.value)), total: f.money(ra.module1_total_eur) });
  const tail = ra.advantage_eur == null ? t('tariff.para14a.assumed.breakEven', { kwh: f.int(ra.break_even_kwh) })
    : ra.advantage_eur > 0 ? t('tariff.para14a.assumed.module2Better', { amount: f.money(ra.advantage_eur) })
    : ra.advantage_eur < 0 ? t('tariff.para14a.assumed.module1Better', { amount: f.money(-ra.advantage_eur) })
    : t('tariff.para14a.tile.same');
  return `<p class="small" data-role="p14-assumed">${esc(head)} ${esc(tail)}</p>`;
}

/**
 * v3.15.0 (b3b-F6) — dynamischer Tarif nur für das Gerät (BK8-22/010-A Rn. 118): der Satz, mit Betrag aus einem Angebot
 * am eigenen Zählpunkt oder aus dem Börsenanteil des Netzbezugs.
 */
function dynamicHtml(d) {
  const x = d.dynamic;
  if (!x) return '';
  const parts = [t('tariff.para14a.dynamic.intro')];
  if (x.basis === 'offer') {
    const p = { count: x.months, label: x.label, amount: f.money(Math.abs(x.delta_eur)), low: f.money(x.delta_eur_low), high: f.money(x.delta_eur_high) };
    // zwei wörtliche Aufrufe: die Prüfung der Kataloge sieht Schlüssel nur als erstes Argument von tp()
    parts.push(x.delta_eur > 0 ? tp('tariff.para14a.dynamic.offerMore', x.months, p) : tp('tariff.para14a.dynamic.offerLess', x.months, p));
  } else if (x.basis === 'profile') {
    parts.push(t(x.advantage_eur >= 0 ? 'tariff.para14a.dynamic.profileCheaper' : 'tariff.para14a.dynamic.profileDearer', {
      year: x.year, own: f.num(x.own_ct, 2), market: f.num(x.market_ct, 2), amount: f.money(Math.abs(x.advantage_eur)) }));
  } else {
    parts.push(t('tariff.para14a.dynamic.none'));
  }
  // v3.15.0 (b4c) — Herkunft des Börsenpreises wie Flexibilität und Karte „Lohnt sich ein dynamischer Tarif?“
  const source = x.basis ? `<p class="muted small" data-role="p14-dynamic-source">${esc(t('flex.attribution'))}</p>${energyChartsNote(!!x.energy_charts, 'p14-energy-charts')}` : '';
  return `<p class="muted small" data-role="p14-dynamic">${esc(parts.join(' '))}</p>${source}`;
}

function notesHtml(r) {
  const notes = NOTE_FLAGS.filter(k => (r.flags || []).includes(k)).map(k => t(`tariff.para14a.flag.${k}`, {
    ap: f.dec(r.ap_ct, 2), formula: f.money(r.module1_formula_eur), amount: f.money(r.module1_eur), year: r.year, used: r.levy_year,
  }));
  return notes.length ? `<ul class="muted small" data-role="p14-notes">${notes.map(n => `<li>${esc(n)}</li>`).join('')}</ul>` : '';
}

/** Der Rechenweg mit den Zahlen der Antwort (exportiert für den Render-Test, v3.15.0 b3b). */
export function wayHtml(d) {
  const r = d.result;
  if (!r || r.status !== 'ok') return '';
  const ct = (v) => `${f.dec(v, 3)} ${getCurrencyMinor()}`;
  const lines = [
    r.module1_source === 'input'
      ? t('tariff.para14a.way.module1Input', { amount: f.money(r.module1_eur) })
      : t('tariff.para14a.way.module1', { ap: ct(r.ap_ct), amount: f.money(r.module1_eur) }),
    t('tariff.para14a.way.module2', { ap: ct(r.ap_ct), saving: ct(r.module2_saving_ct) }),
  ];
  const html = lines.map(esc);
  // v3.15.0 (Feinschliff, Vermerk B3 § 2) — an den Umlagen je ein ⓘ aus dem Länderkern: Wert des Jahres, Quelle, Prüfung
  if (r.levy_applies) {
    html.push(`${esc(t('tariff.para14a.way.levy', { ct: ct(r.levy_ct), year: r.levy_year }))}`
      + `${countryInfo('enfg_kwkg', { term: t('countryValue.term.enfgKwkg'), year: r.levy_year })}`
      + `${countryInfo('enfg_offshore', { term: t('countryValue.term.enfgOffshore'), year: r.levy_year })}`);
  }
  if (!r.own_point) html.push(esc(t('tariff.para14a.way.extra', { amount: f.money(r.extra_cost_eur) })));
  // v3.15.0 (b3b-F1) — Netzbezug mit PV aus den Viertelstunden: die Regel „die Sonne deckt zuerst den Haushalt“ im Satz und
  // im ⓘ, mit Fundstelle und dem Satz zur Kaskade
  const k = d.prefill?.kwh;
  // v3.15.0 (W4) — dazu die geschätzte Wärmepumpe mit PV: Netzbezug als Spanne aus den Monaten, dieselbe Regel im ⓘ
  if (k?.basis === 'intervals' || k?.basis === 'estimate_grid') {
    const line = k.basis === 'estimate_grid'
      ? t('tariff.para14a.way.gridDrawEstimate', { year: k.year, low: f.int(k.low), high: f.int(k.high), total: f.int(k.consumption_kwh) })
      : t('tariff.para14a.way.gridDraw', { year: k.year, grid: f.int(k.grid_kwh), total: f.int(k.consumption_kwh) });
    html.push(`${esc(line)}`
      + infoNote(t('tariff.para14a.way.gridDrawTerm'), t('tariff.para14a.way.gridDrawInfo')));
  }
  if (r.self_use_loss_eur != null) {
    html.push(esc(t('tariff.para14a.way.selfUse', { solar: f.int(r.solar_kwh), household: ct(r.household_ct), feedIn: ct(r.feed_in_ct),
      amount: f.money(r.self_use_loss_eur) })));
  }
  return `<ul class="small" data-role="p14-way-lines">${html.map(l => `<li>${l}</li>`).join('')}</ul>`;
}

/** Quellen mit Gültigkeit und Abruf, dazu der Hinweis „keine Rechtsberatung“; das ⓘ trägt denselben Text. */
function sourcesHtml(d) {
  const parts = (d.sources || []).map(s => {
    const when = s.valid_from ? t('tariff.para14a.source.since', { date: f.date(s.valid_from) })
      : s.year ? t('tariff.para14a.source.year', { year: s.year }) : '';
    const checked = s.checked_on ? t('tariff.para14a.source.checked', { date: f.date(s.checked_on) }) : '';
    return { text: [s.norm, when, checked].filter(Boolean).join(', '), url: s.url };
  });
  if (!parts.length) return '';
  return `<p class="small" data-role="p14-source">${esc(t('tariff.para14a.source.title'))}${countryInfo('para14a', { term: t('tariff.para14a.source.title'), on: todayIso() })}
    ${parts.map(p => p.url ? `<a href="${esc(p.url)}" target="_blank" rel="noopener noreferrer">${esc(p.text)}</a>` : esc(p.text)).join('; ')}</p>
    <p class="muted small">${esc(t('rights.notAdvice'))}</p>`;
}
