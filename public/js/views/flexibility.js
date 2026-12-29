// =====================================================================
// v3.3.0 (F1021) — Flexibilität bewerten: Was hat das Verschieben gebracht?
//
// Gesteuert wird außerhalb (evcc, Home Assistant, der Speicher selbst); hier
// wird mit Verbrauch und Börsenpreis je Viertelstunde nachgerechnet:
//   • je Stromzähler: kWh in günstigen und negativen Viertelstunden, eigener
//     Durchschnittspreis gegen das Börsenmittel (Profilfaktor), Vorteil
//   • Speicher: geladen zu welchem Preis, entladen zu welchem
//   • § 14a Modul 3: Ersparnis aus den Zeitfenstern am Vertrag
// Gerechnet wird nur der Börsenanteil — ohne Steuern, Umlagen, Netzentgelt.
//
// v3.6.0 — die Seite lenkt: was du tun kannst (`insights`,
// FlexibilityInsightService). Alle Zahlen kommen vom Server; hier wird nur
// formatiert und ausgewählt, welche Jahreszeit die Ampel zeigt.
//   • Ergebniskarte „Dein Hebel“ mit großer Zahl, als Bild speicherbar
//     (components/result-card.js wie in der Prognose-Werkstatt)
//   • Handlungssätze je Gerät mit Zeitfenster der laufenden Jahreszeit
//   • Ampel: ein typischer Tag (Einsteiger) und die Woche (ab Erfahren),
//     grün/gelb/rot mit Symbol und Text für Screenreader, ☀ für die Sonne
//   • beste Zeitfenster der Woche, Sonnenstrom, „Dein Hebel“ als Tabelle
//   • ohne Daten eine Einladung: was fehlt und was es bringt
//   • Nachgerechnet (bisherige Karten) ab der Stufe Experte
//
// v3.6.0 (Paket flexplus) — die große Zahl aus `insights.summary` (dieselbe
// wie die Kachel „Dein Hebel“ der Übersicht), Beträge zum Börsenpreis mit
// Umsatzsteuer, das Auto mit seinen Steckzeiten aus evcc (Schild und Satz
// zur Grundlage). Die Sätze stehen in lib/flex-text.js.
// =====================================================================
import { api, marketStep } from '../api.js';
import { energyChartsNote } from '../components/dynamic-tariff-card.js';   // v3.15.0 (b4c, #88) — zweite Nennung
import { fmt, escapeHtml, todayIso } from '../lib/format.js';
import { toastErr, toastOk } from '../components/toast.js';
import { confirmModal } from '../components/modal.js';
import { progressHtml, progressOf } from '../components/progress.js';   // v3.15.0 (W2b, E68)
import { t, tp } from '../lib/i18n.js';
import { info, infoNote } from '../components/info.js';
import { docUrl } from '../lib/docs.js';
import { resultCardHtml, downloadResultCard } from '../components/result-card.js';
import { windowText, leverLabel, actionText, evBasisText, availabilityTagText, assumptionsText } from '../lib/flex-text.js';
import { icon } from '../lib/icons.js';
import { getUtilities } from '../state.js';   // v3.15.0 (Feinschliff F4) — Art der Reihen aus der SSOT
import { foldHtml } from '../lib/blocks.js';   // v3.15.0 (Feinschliff F3) — der eine Aufklapper (Verhalten: Router)

const esc = escapeHtml;

export async function render(container, _params = [], ctx = {}) {
  const now = new Date().getFullYear();
  const wanted = Number(ctx.query?.get('year'));
  const year = wanted >= 2018 && wanted <= now ? wanted : now - 1;
  container.innerHTML = `<div class="loading">${esc(t('common.loading'))}</div>`;
  let r, series;
  try {
    [r, series] = await Promise.all([api.flexibility(year), api.intervals().catch(() => ({ series: [] }))]);
  } catch (e) {
    container.innerHTML = `<div class="infobox infobox--fehler">${esc(e.message)}</div>`;
    return;
  }
  const years = [now, now - 1, now - 2, now - 3];
  const meters = [...(r.meters || [])].sort((a, b) => Number(b.controllable) - Number(a.controllable));
  // v3.15.0 (Feinschliff F4, A5-13) — Reihen mit Art und Zählername, nie mit internen Schlüsseln (bis dahin
  // „pv_erzeugung · m_pv_speicher_entladen“ für Zähler, die die Flexibilität nicht rechnet)
  const seriesNames = await seriesLabels(series.series || [], meters);
  const ins = r.insights || null;
  let season = ins?.season_now || 'winter';
  const spec = ins ? cardSpec(ins, year) : null;

  container.innerHTML = `
    <div class="section-head">
      <h1>${esc(t('flex.title'))}</h1>
      <div class="section-actions">
        <select class="select" id="flex-year" aria-label="${esc(t('flex.year'))}">
          ${years.map(y => `<option value="${y}" ${y === year ? 'selected' : ''}>${y}</option>`).join('')}
        </select>
        <button type="button" class="btn btn--ghost" id="flex-smard">${esc(t('flex.loadPrices', { year }))}</button>
      </div>
    </div>
    ${progressHtml('smard-progress')}
    <p class="muted">${esc(t('flex.intro'))} <a href="${esc(docUrl('flexibility'))}">${esc(t('common.guide'))}</a></p>
    ${ins ? missingCard(ins, year) : legacyBanners(r, meters, year)}
    ${spec ? `<div class="flex-result">${resultCardHtml(spec)}
      <div class="ws-actions"><button type="button" class="btn btn--primary" id="flex-image">${esc(t('flex.card.image'))}</button></div></div>` : ''}
    ${ins ? actionsCard(ins) : ''}
    ${ins?.pattern ? `<div class="card flex-ampel">${flexFold('ampel', t('flex.ampel.title'), `<div id="flex-ampel">${ampelHtml(ins, season, year)}</div>`)}</div>` : ''}
    ${ins ? windowsCard(ins, season) : ''}
    ${ins?.solar ? solarCard(ins, year) : ''}
    ${ins ? leversCard(ins) : ''}
    ${r.prices?.available || r.battery || (r.module3 || []).length ? `<section class="flex-check" data-min-level="expert">
      ${flexFold('check', t('flex.check.title'), `<p class="muted small flex-check__lead">${esc(t('flex.check.lead'))}</p>
      ${r.prices?.available ? meters.map(m => meterCard(m, r.year)).join('') : ''}
      ${r.battery ? batteryCard(r.battery) : ''}
      ${(r.module3 || []).map(module3Card).join('')}`)}
    </section>` : ''}
    ${seriesCard(series.series || [], seriesNames)}
    ${r.prices?.available ? `<p class="muted small">${esc(t('flex.attribution'))}</p>` : ''}
    ${energyChartsNote(!!(r.prices?.available && r.prices?.energy_charts_days), 'flex-energy-charts')}`;

  container.querySelector('#flex-year').addEventListener('change', (e) => { location.hash = `#/flexibility?year=${e.target.value}`; });
  // v3.6.0 — Jahreszeit der Ampel: dieselben Zahlen vom Server, nur eine andere Auswahl
  container.querySelector('#flex-ampel')?.addEventListener('click', (e) => {
    const b = e.target.closest('[data-season]');
    if (!b) return;
    season = b.dataset.season;
    container.querySelector('#flex-ampel').innerHTML = ampelHtml(ins, season, year);
    // v3.15.0 (Feinschliff fs3, A5-13) — nur der Inhalt: Der Abschnitt bleibt, wie er ist (offen oder zu)
    const w = container.querySelector('#flex-windows [data-role="flex-windows-body"]');
    if (w) w.innerHTML = windowsBody(ins, season);
    container.querySelector(`#flex-ampel [data-season="${season}"]`)?.focus();
  });
  container.querySelector('#flex-image')?.addEventListener('click', async () => {
    const ok = await downloadResultCard(spec, `${t('flex.card.filename')}-${year}.png`);
    if (!ok) toastErr(t('scenario.share.imageFailed'));
  });
  // v3.5.1 — Monat für Monat mit Fortschritt: ein ganzes Jahr sind rund 53
  // Wochenpakete von smard.de; bei langsamer Verbindung wartete man bisher stumm
  const smard = async (e) => {
    const btn = e.currentTarget;
    const progress = progressOf(container, 'smard-progress');   // v3.15.0 (W2b, E68) — gemeinsame Komponente
    const now = new Date();
    const last = year < now.getFullYear() ? 12 : now.getMonth() + 1;
    btn.disabled = true; btn.setAttribute('aria-busy', 'true');
    progress.start({ total: last });
    let slots = 0;
    try {
      for (let m = 1; m <= last; m++) {
        progress.say(t('flex.loadingPrices', { month: month(year, m), n: m, total: last }));
        // v3.15.0 (b4c) — nach 429 eine kurze Pause abwarten und weitermachen (Energy-Charts: 2 Anfragen je Minute)
        const s = await marketStep(() => api.syncSmardIntervals(year, m),
          (dt) => progress.say(t('tariff.market.waiting', { source: dt?.source || '', time: dt?.time || '' })));
        slots = s.slots;
        progress.step(m);
      }
      toastOk(t('flex.pricesLoaded', { year, slots: fmt.int(slots) }));
      render(container, _params, ctx);
    } catch (err) {
      toastErr(err.message);
      btn.disabled = false; btn.removeAttribute('aria-busy'); progress.stop();
    }
  };
  container.querySelector('#flex-smard').addEventListener('click', smard);
  container.querySelectorAll('[data-series-del]').forEach(b => b.addEventListener('click', async () => {
    if (!await confirmModal({ message: t('flex.series.confirmDelete'), confirmLabel: t('flex.series.delete'), danger: true })) return;
    try { await api.deleteInterval(b.dataset.seriesDel); render(container, _params, ctx); }
    catch (err) { toastErr(err.message); }
  }));
}

const month = (y, m) => fmt.month(`${y}-${String(m).padStart(2, '0')}`);
const ct = (v) => (v == null ? '–' : `${fmt.num(v, 2)} ct`);
const ct1 = (v) => (v == null ? '–' : `${fmt.num(v, 1)} ct`);
const hh = (h) => `${String(h).padStart(2, '0')}:00`;
const list = (key) => t(key).split(',').map(s => s.trim());
/** Ampel: Symbol UND Wort, nie nur Farbe (wie im Jahresbericht). */
const LEVEL_SYMBOL = { cheap: icon('haken', { size: 16 }), mid: icon('achtung', { size: 16 }), expensive: icon('kreuz', { size: 16 }) };

// ── Sätze aus den Daten des Servers (lib/flex-text.js) ───────────────

/** v3.6.0 — Ergebniskarte aus `insights.summary`: dieselbe Zahl und Regel wie die Kachel der Übersicht (exportiert für die Tests). */
export function cardSpec(ins, year) {
  const s = ins.summary;
  if (!s) return null;
  const best = s.action || (ins.actions || [])[0];
  const facts = best ? [{ label: t('flex.card.factBest', { name: leverLabel(best) }), value: fmt.eur0(best.eur) }] : [];
  if (s.dynamic_eur != null) facts.push({ label: t('flex.card.factDynamic'), value: t('flex.card.upTo', { eur: fmt.eur0(s.dynamic_eur) }) });
  if (ins.solar) facts.push({ label: t('flex.card.factSelf'), value: fmt.pct(ins.solar.self_share, 0) });
  // v3.15.1 (#149) — kostete Modul 3 mehr, heißt es nicht „schon gespart“
  const m3 = ins.achieved?.module3_eur;
  if (m3) facts.push({ label: t(m3 < 0 ? 'flex.card.factModule3Loss' : 'flex.card.factModule3'), value: fmt.eur0(Math.abs(m3)) });
  return {
    brand: t('flex.card.brand'), title: t('flex.card.title', { year }), tone: 'less',
    big: fmt.eur0(s.eur),
    sentence: t(s.real ? 'flex.card.real' : 'flex.card.dynamic'),
    facts: facts.slice(0, 3),
    footer: t(ins.signal === 'spot' ? 'flex.card.footer' : 'flex.card.footerOwn', { year, date: fmt.date(todayIso()) }),   // v3.10.0 (Skeptiker N6) — Ortszeit
  };
}

// ── Karten ────────────────────────────────────────────────────────────

/**
 * v3.15.0 (Feinschliff fs3, A5-13) — die Seite in Abschnitten: Jede Karte ist ein Aufklapper der App (Kopf mit Pfeil wie
 * „Rechenweg und Hinweise“), gemerkt je Gerät. Offen beim ersten Aufruf nur „Was du tun kannst“ und „Dein Hebel“; bis dahin
 * war die Seite am iPad rund 5500 px lang. Der Rahmen (Karte, `id`, Stufe) bleibt außen, damit Jahreszeit und Stufe den
 * Abschnitt nicht neu zeichnen.
 */
function flexFold(name, title, body, { open = false, icon: ico = '' } = {}) {
  return foldHtml({ id: `flex-${name}-head`, level: 2, title, body, flat: true, open, icon: ico, key: `et.fold.flex-${name}`, role: `flex-${name}` });
}

/** v3.6.0 — Einladung: was fehlt und was es bringt. */
// v3.15.0 (Feinschliff fs3, A5-19) — ein Knopf je Aufgabe: Börsenpreise lädt der Knopf oben rechts (`#flex-smard`); bis dahin
// stand derselbe Knopf noch einmal in dieser Liste
function missingCard(ins, year) {
  const miss = ins.missing || [];
  if (!miss.length) return '';
  return `<div class="card flex-missing">
    <h2 class="card__title">${esc(t('flex.missing.title'))}</h2>
    <ul class="flex-missing__list">${miss.map(k => `<li class="zeile" data-missing="${esc(k)}">${icon('info', { size: 20 })}<span class="zeile__text">${t(`flex.missing.${k}`, { year })}</span></li>`).join('')}</ul>
    <p class="muted small"><a href="${esc(docUrl('flexibility'))}">${esc(t('flex.missing.guide'))}</a></p>
  </div>`;
}

/** Ohne `insights` (ältere Antwort, Demo vor v3.6): die bisherigen Hinweise. */
function legacyBanners(r, meters, year) {
  return `${!r.prices?.available ? `<div class="infobox infobox--info">${esc(t('flex.noPrices', { year }))}</div>` : ''}
    ${!meters.length ? `<div class="infobox infobox--info">${esc(t('flex.noIntervals', { year }))}</div>` : ''}`;
}

function tagFor(x, ins = null) {
  return `<span class="tag flex-tag flex-tag--${x.real ? 'real' : 'dynamic'}">${esc(t(x.real ? 'flex.real.yes' : 'flex.real.no'))}</span>${basisTag(x.basis)}${availabilityTag(x.kind === 'ev' ? ins?.ev_availability : null)}`;
}

/** v3.7.0 — „Beispielwert“ oder, mit eigenem Wert aus den Einstellungen, „eigener Wert“. */
function basisTag(basis) {
  if (basis === 'assumed') return ` <span class="tag flex-tag flex-tag--assumed">${esc(t('flex.basis.assumed'))}</span>`;
  if (basis === 'own') return ` <span class="tag flex-tag flex-tag--own" data-basis="own">${esc(t('flex.basis.own'))}</span>`;
  return '';
}

/**
 * v3.6.0 (Paket flexplus, Nachtrag) — Schild „netto, ohne USt“ an Karten mit
 * reinem Börsenanteil (Nachrechnung je Zähler, Speicher, Zeitfenster nach
 * Börsenpreis) — daneben rechnen die Hebel inkl. USt.
 */
function netTag() {
  return ` <span class="tag flex-tag flex-tag--net" data-net>${esc(t('flex.net'))}</span>`;
}

/** v3.6.0 — Schild am Auto: Steckzeiten aus evcc oder die Annahme „ganzer Ladetag“ (Beispielwert). */
function availabilityTag(ev) {
  if (!ev) return '';
  // v3.7.0 — dazu die eigene Steckzeit aus den Einstellungen (`window`)
  const basis = ev.basis === 'sessions' || ev.basis === 'window' ? ev.basis : 'day';
  const cls = basis === 'sessions' ? 'sessions' : basis === 'window' ? 'own' : 'assumed';
  return ` <span class="tag flex-tag flex-tag--${cls}" data-availability="${basis}">${esc(availabilityTagText(ev))}</span>`;
}

function actionsCard(ins) {
  const acts = (ins.actions || []).filter(a => a.window);
  if (!acts.length) return '';
  const other = ins.season_now === 'summer' ? 'winter' : 'summer';
  return `<div class="card flex-actions">${flexFold('actions', t('flex.actions.title'), `
    <p class="muted small">${esc(t('flex.actions.lead', { season: t(`flex.season.${ins.season_now}`) }))}</p>
    <ol class="flex-actions__list">${acts.map(a => `<li class="flex-action flex-action--${esc(a.signal)}">
      <span class="flex-action__icon" aria-hidden="true">${icon(a.signal === 'solar' ? 'sonne' : a.signal === 'tou' ? 'mond' : 'stoppuhr', { size: 20 })}</span>
      <span class="flex-action__body"><strong>${esc(actionText(a))}</strong> ${tagFor(a, ins)}
        ${a.other ? `<span class="muted small flex-action__other">${esc(t('flex.actions.other', { season: t(`flex.seasonBtn.${other}`), window: windowText(a.other) }))}</span>` : ''}</span>
    </li>`).join('')}</ol>`, { open: true })}
  </div>`;
}

/** Die Ampel einer Jahreszeit: Tagesband für alle, Wochenraster ab Erfahren. */
function ampelHtml(ins, season, year) {
  const p = ins.pattern[season];
  const hasPrice = ins.signal != null;
  const lvl = (l) => (l ? t(`flex.ampel.level.${l}`) : t('flex.ampel.level.none'));
  const sunWord = (s) => (s ? t(`flex.ampel.sun.${s}`) : '');
  const seg = `<span class="seg" role="group" aria-label="${esc(t('flex.ampel.seasonLabel'))}">${['winter', 'summer', 'all'].map(s =>
    `<button type="button" class="seg__btn ${s === season ? 'active' : ''}" data-season="${s}" aria-pressed="${s === season}">${esc(t(`flex.seasonBtn.${s}`))}</button>`).join('')}</span>`;
  const lead = !hasPrice ? t('flex.ampel.leadSun') : ins.signal === 'tou' ? t('flex.ampel.leadTou') : t('flex.ampel.lead', { year });
  const band = `<ol class="flex-band" aria-label="${esc(t('flex.ampel.day'))}">${p.hours.map((h, i) => `
    <li class="flex-band__h flex-lv--${esc(h.level || 'none')}">
      <span class="flex-band__sun flex-sun--${esc(h.sun_level || 'none')}" aria-hidden="true">${h.sun_level === 'strong' || h.sun_level === 'some' ? icon('sonne', { size: 16 }) : ''}</span>
      <span class="flex-band__cell" aria-hidden="true">${h.level ? LEVEL_SYMBOL[h.level] : ''}</span>
      <span class="flex-band__label" aria-hidden="true">${i % 3 === 0 ? i : ''}</span>
      <span class="sr-only">${esc(t('flex.ampel.hourCell', { hour: hh(i), level: lvl(h.level), ct: h.ct != null ? ct1(h.ct) : '–' }))}${h.sun_level && h.sun_level !== 'none' ? `, ${esc(sunWord(h.sun_level))}` : ''}</span>
    </li>`).join('')}</ol>`;
  const days = list('flex.weekdays.short'), long = list('flex.weekdays.long');
  const week = hasPrice ? `<div class="flex-week-wrap" data-min-level="advanced">
    <h3 class="flex-ampel__sub">${esc(t('flex.ampel.week'))}</h3>
    <table class="flex-week">
      <caption class="sr-only">${esc(t('flex.ampel.weekCaption', { season: t(`flex.seasonBtn.${season}`) }))}</caption>
      <thead><tr><td></td>${Array.from({ length: 24 }, (_, h) => `<th scope="col"><span${h % 3 ? ' class="sr-only"' : ''}>${h}</span></th>`).join('')}</tr></thead>
      <tbody>${p.week.map((row, w) => `<tr><th scope="row"><span aria-hidden="true">${esc(days[w] || '')}</span><span class="sr-only">${esc(long[w] || '')}</span></th>${row.map((c, h) =>
        `<td class="flex-lv--${esc(c.level || 'none')}"><span class="sr-only">${esc(t('flex.ampel.hourCell', { hour: hh(h), level: lvl(c.level), ct: c.ct != null ? ct1(c.ct) : '–' }))}</span></td>`).join('')}</tr>`).join('')}</tbody>
    </table></div>` : '';
  const cheap = p.windows?.[0];
  const peak = hasPrice ? p.day_peak : null;
  const summary = cheap ? t('flex.ampel.summary', { cheap: windowText(cheap), peak: peak ? windowText(peak) : '–' }) : '';
  // v3.15.0 (Feinschliff fs3, A5-13) — der Titel steht im Kopf des Abschnitts, hier die Wahl der Jahreszeit
  return `<div class="flex-ampel__head">${seg}</div>
    <p class="muted small">${esc(lead)}</p>
    <h3 class="flex-ampel__sub">${esc(t('flex.ampel.day'))}</h3>
    ${band}
    <p class="flex-legend small"><span class="flex-key flex-lv--cheap" aria-hidden="true">${LEVEL_SYMBOL.cheap}</span> ${esc(lvl('cheap'))}
      <span class="flex-key flex-lv--mid" aria-hidden="true">${LEVEL_SYMBOL.mid}</span> ${esc(lvl('mid'))}
      <span class="flex-key flex-lv--expensive" aria-hidden="true">${LEVEL_SYMBOL.expensive}</span> ${esc(lvl('expensive'))}
      ${p.hours.some(h => h.sun_level === 'strong') ? `<span class="flex-key flex-sun--strong" aria-hidden="true">${icon('sonne', { size: 16 })}</span> ${esc(sunWord('strong'))}` : ''}</p>
    ${summary ? `<p class="flex-ampel__summary">${esc(summary)}</p>` : ''}
    ${hasPrice && p.min_ct != null ? `<p class="muted small" data-role="ampel-range">${esc(t(ins.signal === 'spot' ? 'flex.ampel.range' : 'flex.ampel.rangeTou', { min: ct1(p.min_ct), max: ct1(p.max_ct), mean: ct1(p.mean_ct) }))}</p>` : ''}
    ${week}`;
}

function windowsCard(ins, season) {
  const ws = ins.signal ? (ins.pattern?.[season]?.windows || []) : [];
  if (!ws.length) return '';
  return `<div class="card" id="flex-windows" data-min-level="advanced">${flexFold('windows', t('flex.windows.title'),
    `<div data-role="flex-windows-body">${windowsBody(ins, season)}</div>`)}
  </div>`;
}

/** Inhalt der Karte „Beste Zeitfenster der Woche“ einer Jahreszeit; das Schild „netto“ steht beim Satz (Titel ist Text). */
function windowsBody(ins, season) {
  const p = ins.pattern?.[season];
  const ws = ins.signal ? (p?.windows || []) : [];
  if (!ws.length) return '';
  return `<p class="muted small">${esc(t('flex.windows.lead', { season: t(`flex.seasonBtn.${season}`), hours: ins.assumptions?.window_hours ?? 3 }))}${ins.signal === 'spot' ? netTag() : ''}</p>
    <div class="table-wrap"><table class="table table--compact">
      <thead><tr><th scope="col">${esc(t('flex.windows.col.window'))}</th><th scope="col" class="num">${esc(t(ins.signal === 'tou' ? 'flex.windows.col.grid' : 'flex.windows.col.price'))}</th>
        <th scope="col" class="num flex-col-opt">${esc(t('flex.windows.col.vsMean'))}</th><th scope="col">${esc(t('flex.windows.col.sun'))}</th></tr></thead>
      <tbody>${ws.map(w => `<tr><th scope="row">${esc(windowText(w))}</th><td class="num">${esc(ct1(w.ct))}</td>
        <td class="num flex-col-opt">${w.below_ct == null ? '–' : esc(t('flex.windows.below', { ct: ct1(w.below_ct) }))}</td>
        <td>${w.sun == null ? '–' : esc(t(`flex.ampel.sun.${w.sun >= 0.5 ? 'strong' : w.sun >= 0.15 ? 'some' : 'none'}`))}</td></tr>`).join('')}</tbody>
    </table></div>`;
}

function solarCard(ins, year) {
  const s = ins.solar;
  return `<div class="card flex-solar" data-min-level="advanced">${flexFold('solar', t('flex.solar.title'), `
    <p>${esc(t('flex.solar.now', { year, self: fmt.unit(s.self_kwh, 'kWh'), gen: fmt.unit(s.generation_kwh, 'kWh'), share: fmt.pct(s.self_share, 0), feed: fmt.unit(s.feed_kwh, 'kWh') }))}</p>
    <div class="flex-solar__bars" aria-hidden="true">
      <span class="flex-solar__bar flex-solar__bar--self" style="width:${(s.self_share * 100).toFixed(1)}%"></span>
      <span class="flex-solar__bar flex-solar__bar--more" style="width:${(s.more_share * 100).toFixed(1)}%"></span>
    </div>
    ${s.more_kwh > 0 ? `<p>${esc(t('flex.solar.more', { more: fmt.unit(s.more_kwh, 'kWh'), after: fmt.pct(s.self_share_after, 0), share: fmt.pct(s.self_share, 0),
      eur: fmt.eur0(s.more_eur), wp: ct1(s.working_ct), feed: ct1(s.feed_ct) }))}</p>` : `<p class="muted">${esc(t('flex.solar.noMore'))}</p>`}`,
    { icon: 'art-pv_einspeisung' })}
  </div>`;
}

function leversCard(ins) {
  const levers = ins.levers || [];
  if (!levers.length) return '';
  const sig = (l) => t(`flex.signal.${l.signal}`);
  // v3.15.0 (Feinschliff fs3, A5-13) — die Annahmen (Geräte, Mengen, Fenster) im ⓘ am ersten Satz statt als eigener Absatz
  const assumed = `<span data-role="assumptions">${infoNote(t('flex.lever.title'), assumptionsText(ins.assumptions || {}))}</span>`;
  return `<div class="card flex-levers" data-min-level="advanced">${flexFold('levers', t('flex.lever.title'), `
    <p class="muted small">${esc(t('flex.lever.lead'))}\u2060${assumed}</p>
    <div class="table-wrap"><table class="table table--compact">
      <thead><tr><th scope="col">${esc(t('flex.lever.col.device'))}</th><th scope="col">${esc(t('flex.lever.col.signal'))}</th>
        <th scope="col" class="num flex-col-opt">${esc(t('flex.lever.col.shift'))}</th><th scope="col" class="num">${esc(t('flex.lever.col.eur'))}</th></tr></thead>
      <tbody>${levers.map(l => `<tr data-lever="${esc(l.kind)}" data-signal="${esc(l.signal)}"><th scope="row">${esc(leverLabel(l))}${basisTag(l.basis)}${availabilityTag(l.kind === 'ev' ? ins.ev_availability : null)}</th>
        <td>${esc(sig(l))} <span class="muted small">· ${esc(t(l.real ? 'flex.real.yes' : 'flex.real.no'))}</span></td>
        <td class="num flex-col-opt">${esc(fmt.unit(l.shift_kwh, 'kWh'))}</td><td class="num"><strong>${esc(fmt.eur0(l.eur))}</strong></td></tr>`).join('')}</tbody>
    </table></div>
    <p class="small">${esc(t('flex.lever.total', { eur: fmt.eur0(ins.total_eur), real: fmt.eur0(ins.total_real_eur) }))}</p>
    ${ins.ev_availability ? `<p class="muted small" data-role="ev-basis">${esc(evBasisText(ins.ev_availability))}</p>` : ''}
    <p class="muted small">${esc(t('flex.lever.upper', { vat: fmt.pct((ins.vat_pct ?? 19) / 100, 0) }))}</p>`, { open: true })}
  </div>`;
}

function kpis(items) {
  return `<div class="kpi-grid">${items.map(([label, value, help]) => `
    <div class="kpi"><div class="kpi__label">${esc(label)}${help ? info(help) : ''}</div><div class="kpi__value">${esc(value)}</div></div>`).join('')}</div>`;
}

function meterCard(m, year) {
  const tot = m.total;
  return `<div class="card">
    <h2 class="card__title">${esc(m.name)}${m.controllable ? ` <span class="tag">${esc(t('flex.controllable'))}</span>` : ''}${tot ? netTag() : ''}</h2>
    ${tot ? kpis([
      [t('flex.kpi.kwh'), `${fmt.num(tot.priced_kwh, 0)} kWh`],
      [t('flex.kpi.cheap'), fmt.pct(tot.cheap_share, 0)],
      [t('flex.kpi.negative'), `${fmt.num(tot.negative_kwh, 0)} kWh`],
      [t('flex.kpi.own'), `${ct(tot.own_ct)} / ${ct(tot.market_ct)}`],
      [t('flex.kpi.factor'), tot.profile_factor == null ? '–' : fmt.num(tot.profile_factor, 2), 'profileFactor'],
      [t('flex.kpi.advantage'), fmt.eur(tot.advantage_eur)],
    ]) : `<p class="muted">${esc(t('flex.noOverlap'))}</p>`}
    ${tot ? `<p class="small">${esc(t(tot.advantage_eur >= 0 ? 'flex.verdict.good' : 'flex.verdict.bad', { eur: fmt.eur(Math.abs(tot.advantage_eur)), factor: fmt.num(tot.profile_factor ?? 1, 2) }))}</p>` : ''}
    ${foldHtml({ id: `flex-months-${String(m.meter_id || '').replace(/[^a-z0-9_-]/gi, '')}-head`, level: 3, title: t('flex.months'), flat: true, cls: 'flex-months', body: `
      <div class="table-wrap"><table class="table table--compact">
        <thead><tr><th>${esc(t('flex.col.month'))}</th><th class="num">kWh</th><th class="num">${esc(t('flex.col.cheap'))}</th>
          <th class="num">${esc(t('flex.col.negative'))}</th><th class="num">${esc(t('flex.col.own'))}</th><th class="num">${esc(t('flex.col.market'))}</th>
          <th class="num">${esc(t('flex.col.advantage'))}</th><th class="num">${esc(t('flex.col.coverage'))}</th></tr></thead>
        <tbody>${(m.months || []).map(x => `<tr><td>${esc(month(year, x.month))}</td>
          <td class="num">${fmt.num(x.kwh, 1)}</td><td class="num">${fmt.num(x.cheap_kwh, 1)}</td><td class="num">${fmt.num(x.negative_kwh, 1)}</td>
          <td class="num">${ct(x.own_ct)}</td><td class="num">${ct(x.market_ct)}</td>
          <td class="num">${x.advantage_eur == null ? '–' : fmt.eur(x.advantage_eur)}</td><td class="num">${fmt.pct(x.coverage, 0)}</td></tr>`).join('')}</tbody>
      </table></div>` })}
  </div>`;
}

function batteryCard(b) {
  const tot = b.total;
  return `<div class="card">
    <h2 class="card__title">${esc(t('flex.battery.title'))}${netTag()}</h2>
    ${kpis([
      [t('flex.battery.charged'), `${fmt.num(tot.charged_kwh, 0)} kWh · ${ct(tot.charge_ct)}`],
      [t('flex.battery.discharged'), `${fmt.num(tot.discharged_kwh, 0)} kWh · ${ct(tot.discharge_ct)}`],
      [t('flex.battery.value'), fmt.eur(tot.value_eur)],
    ])}
    <p class="small muted">${esc(t('flex.battery.hint'))}</p>
  </div>`;
}

/** Karte „§ 14a Modul 3“ je Zähler; v3.15.0 (B3) mit Verweis auf „§ 14a: Modul 1 oder 2?“ (exportiert für die Tests). */
export function module3Card(m) {
  const tot = m.total;
  return `<div class="card">
    <h2 class="card__title">${esc(t('flex.module3.title', { name: m.name }))}${info('module14a')}</h2>
    ${kpis([
      [t('flex.module3.low'), `${fmt.num(tot.low_kwh, 0)} kWh`],
      [t('flex.module3.high'), `${fmt.num(tot.high_kwh, 0)} kWh`],
      [t('flex.module3.standard'), `${fmt.num(tot.standard_kwh, 0)} kWh`],
      [t('flex.module3.saving'), fmt.eur(tot.saving_eur)],
    ])}
    <p class="small muted">${esc(t('flex.module3.hint'))}</p>
    ${m.prices_net ? `<p class="small muted" data-role="module3-net">${esc(t('flex.module3.net', { vat: fmt.pct((m.vat_pct ?? 19) / 100, 0) }))}</p>` : ''}
    <p class="small" data-role="module3-para14a"><a href="#/tariffs?utility=strom">${esc(t('flex.module3.para14a'))}</a></p>
  </div>`;
}

/**
 * v3.15.0 (Feinschliff F4, A5-13) — Name je Reihe: „Art · Zähler“ aus der Verbrauchsart (SSOT) und dem Zählernamen. Zähler,
 * die die Auswertung nicht nennt (PV, Speicher an der PV), holt sie je Art einmal nach; ohne Namen bleibt die Art allein.
 * Exportiert für die Tests.
 * @returns {Promise<Map<string, string>>} meter_id → Name
 */
export async function seriesLabels(list, meters = [], { utilities = null, metersOf = (u) => api.meters(u) } = {}) {
  const us = utilities || await getUtilities().catch(() => []);
  const label = (key) => us.find(u => u.key === key)?.label || key;
  const names = new Map(meters.map(m => [m.meter_id, m.name]));
  const missing = [...new Set(list.filter(s => s.kind !== 'price' && s.meter_id && !names.has(s.meter_id)).map(s => s.utility))];
  const fetched = new Map();
  await Promise.all(missing.map(async u => {
    try { for (const m of await metersOf(u) || []) fetched.set(m.id, m.name); } catch { /* ohne Namen */ }
  }));
  const out = new Map();
  for (const s of list) {
    if (s.kind === 'price' || !s.meter_id) continue;
    const name = names.get(s.meter_id) || fetched.get(s.meter_id) || '';
    out.set(s.meter_id, names.has(s.meter_id) ? name : [label(s.utility), name].filter(Boolean).join(' · '));
  }
  return out;
}

/**
 * v3.15.0 (b4c, #88) — Quelle einer Reihe, dazu die Tage aus der Ausweichquelle Energy-Charts (`source_days`), etwa
 * „SMARD · 3 Tage aus Energy-Charts“. Unbekannte Quellen heißen wie bisher „Datei“.
 * @param {{source?: string, source_days?: Object<string, string[]>}} s
 */
export function seriesSourceText(s) {
  const base = t('flex.series.sources.' + (['import', 'ingest', 'smard', 'energy_charts'].includes(s.source) ? s.source : 'import'));
  const n = (s.source_days?.energy_charts || []).length;
  return n > 0 && s.source !== 'energy_charts' ? `${base} · ${tp('flex.series.energyChartsDays', n, { count: n })}` : base;
}

/** names: Name je Reihe (seriesLabels). */
function seriesCard(list, names = new Map()) {
  if (!list.length) return '';
  return `<div class="card" data-min-level="expert">${flexFold('series', t('flex.series.title'), `
    <div class="table-wrap"><table class="table table--compact">
      <thead><tr><th>${esc(t('flex.series.what'))}</th><th class="num">${esc(t('flex.year'))}</th>
        <th class="num">${esc(t('flex.col.coverage'))}</th><th>${esc(t('flex.series.source'))}</th><th></th></tr></thead>
      <tbody>${list.map(s => `<tr>
        <td>${esc(s.kind === 'price' ? t('flex.series.prices') : (names.get(s.meter_id) || t('flex.series.title')))}</td>
        <td class="num">${s.year}</td><td class="num">${fmt.pct(s.slots ? s.filled / s.slots : 0, 0)}</td>
        <td>${esc(seriesSourceText(s))}</td>
        <td class="row-actions"><button type="button" class="icon-btn" data-series-del="${esc(s.id)}" aria-label="${esc(t('flex.series.delete'))}">${icon('eimer')}</button></td>
      </tr>`).join('')}</tbody>
    </table></div>`)}
  </div>`;
}
