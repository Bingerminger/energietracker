// =====================================================================
// v3.15.0 (K4, E76 R1) — Werkstatt: „Wie sicher ist das?“ im Ergebnis der dritten Stufe.
//
// Einfach: ein Satz unter der Antwort („Trägt sich in 83 von 100 Fällen …“), Tippen zeigt den Rechenweg. Experte: eine
// Karte mit drei Gruppen (Tornado, Fächer, bezahlt nach), höchstens eine offen, jede Grafik mit Datentabelle (E84).
// Die Rechnung läuft nach den Stufen, mit sichtbarem Zustand „wird gerechnet“; eine neue Eingabe verwirft sie (nur die
// zuletzt gestartete zählt, die laufende wird abgebrochen). Schlägt sie fehl, steht das Ergebnis ohne Satz da.
// Alles kommt vom Server (lib/werkstatt-sure.js), hier wird nichts nachgerechnet.
// =====================================================================
import { api } from '../api.js';
import { fmt, escapeHtml as esc } from '../lib/format.js';
import { t, tp, hasTranslation, getCurrencySymbol } from '../lib/i18n.js';
import { rich } from '../lib/rich.js';
import { foldHtml, wireFolds, setFold, isOpen } from '../lib/blocks.js';
import { makeChart, tokenColor, chartTableHtml } from '../components/chart.js';
import { latestOnly } from '../lib/scenario-household.js';
import * as S from '../lib/werkstatt-sure.js';

const WAIT_MS = 150;   // mehrere Neuzeichnungen kurz hintereinander: eine Rechnung

/** Platz für den Satz (unter der Antwort) und die Karte der Experten (im Ergebnis). */
export const sureLineHtml = () => '<div class="wk-sure" data-role="wk-sure" aria-live="polite"></div>';
export const sureCardHtml = () => '<div class="wk-x" data-role="wk-sure-box"></div>';

/**
 * @param {Element} root  die Werkstatt
 * @param {{eur: (n:number) => string}} o  Euro wie auf der Seite
 */
export function sureController(root, o) {
  const { eur } = o;   // v3.15.0 (K3b) — dazu wahlfrei `sdHtml(data)`: Streuungen zum Einstellen unter der Karte
  const keep = o.keep || ((draw) => draw());   // v3.15.1 (#148) — Tastaturfokus über das Neuzeichnen (lib/focus-keep.js)
  let late = false, entered = null;
  let shown = null;      // die Gruppe, die jemand aufgeklappt hat, bleibt über das Neuzeichnen offen ('': keine; null: die Vorgabe)
  const opens = (id, preset) => (shown === null ? preset : shown === id);
  /**
   * Steht jemand in einem Feld (bis er es verlässt oder die Eingabetaste drückt) oder hält er gerade einen Knopf gedrückt? Dann wartet
   * dieser Teil wie die übrige Seite, `follow` holt es nach.
   */
  const busyIn = (box) => { const a = document.activeElement; return !!o.pressed?.(box) || (!!a && box.contains(a) && a.matches('input') && a !== entered && a !== o.parked?.()); };
  const run = latestOnly();
  let key = null, data = null, busy = false, timer = null, ctl = null, off = false;
  const $ = (role) => root.querySelector(`[data-role="${role}"]`);
  const eur10 = (v) => (v == null ? '–' : eur(S.round10(v)));

  /** Rechnen für diesen Körper (dieselbe Anfrage wie die schnelle der drei Stufen); gleicher Körper: nichts Neues. */
  function schedule(body) {
    const k = JSON.stringify(body);
    if (k === key) { paint(); return; }
    stop();
    key = k; busy = true; data = null;
    paint();
    timer = setTimeout(async () => {
      ctl = typeof AbortController === 'function' ? new AbortController() : null;
      const res = await run.run(() => api.scenarioUncertainty(body, { signal: ctl?.signal }));
      if (off || res.stale || k !== key) return;
      busy = false;
      data = res.error ? null : res.value;   // fehlgeschlagen: kein Satz, das Ergebnis bleibt
      paint();
      if (S.sureView(data).state !== 'ok') o.gone?.();   // kein Satz: Der Fokus wartet nicht länger auf ihn
    }, WAIT_MS);
  }
  function stop() { clearTimeout(timer); ctl?.abort(); run.cancel(); }
  /** Neue Eingabe oder nichts zu rechnen: die laufende Rechnung verwerfen, den Satz nehmen. */
  function clear() { if (key === null && !busy && !data) return; stop(); key = null; busy = false; data = null; paint(); }
  function destroy() { off = true; stop(); }

  // ── Malen ──────────────────────────────────────────────────────────
  function paint() { late = false; keep(() => { paintLine(); paintCard(); }); }

  function paintLine() {
    const box = $('wk-sure');
    if (!box) return;
    if (busyIn(box)) { late = true; return; }
    if (busy) { box.innerHTML = `<p class="wk-sure__line" role="status"><b>${esc(t('werkstatt.sure.title'))}</b> ${esc(t('werkstatt.sure.running'))}</p>`; return; }
    const v = S.sureView(data);
    if (v.state !== 'ok') { box.innerHTML = ''; return; }
    const text = rich(v.share > 0 ? 'werkstatt.sure.sentence' : 'werkstatt.sure.sentenceNever', { pct: fmt.int(v.pct), years: v.years, from: eur10(v.from), to: eur10(v.to) });
    box.innerHTML = `<p class="wk-sure__line"><button type="button" class="wk-sure__btn" data-sure-way aria-expanded="false" aria-controls="wk-sure-way">
      <b class="wk-sure__q">${esc(t('werkstatt.sure.title'))}</b> <span>${text}</span><span class="sr-only"> ${esc(t('werkstatt.sure.wayHint'))}</span></button></p>
      <div class="wk-way wk-sure__way" id="wk-sure-way" hidden></div>`;
  }

  function unitText(unit, v) {
    return t(`werkstatt.sure.unit.${hasTranslation(`werkstatt.sure.unit.${unit}`) ? unit : 'other'}`, { v });
  }
  // v3.15.0 (K3b) — der Brennstoff nennt den Energieträger seiner Preisreihe (S.dimText, wie der Bericht)
  const dimName = (k) => { const d = S.dimText(data, k); return d.carrier ? t(d.key, { carrier: o.utilName ? o.utilName(d.carrier) : d.carrier }) : (hasTranslation(`werkstatt.sure.dim.${k}`) ? t(`werkstatt.sure.dim.${k}`) : t('werkstatt.sure.dim.other', { key: k })); };
  /** Wert einer Größe für Tabelle und Tornado: Faktoren als Arbeitszahl oder „× …“. */
  function atText(key, unit, at, jaz) {
    if (key === 'jaz' && jaz) return unitText('jaz', fmt.num(jaz * at, 1));
    if (unit === 'factor') return unitText('factor', fmt.num(at, 2));
    return unitText(unit, fmt.num(at, unit === 'kwh_per_kwp' ? 0 : 1));
  }

  function wayHtml() {
    const v = S.sureView(data);
    if (v.state !== 'ok') return '';
    const rows = S.dimRows(data).map(d => {
      const mid = d.dist === 'lognormal' ? t('werkstatt.sure.way.asPage') : unitText(d.unit, fmt.num(d.mean, d.unit === 'kwh_per_kwp' ? 0 : 1));
      const sd = d.dist === 'lognormal' ? unitText('pct', `± ${fmt.num(100 * d.sd, 0)}`) : unitText(d.unit, `± ${fmt.num(d.sd, d.unit === 'kwh_per_kwp' ? 0 : 1)}`);
      const origin = t(`werkstatt.origin.${hasTranslation(`werkstatt.origin.${d.origin}`) ? d.origin : 'assumption'}`) + (d.source ? `, ${d.source}` : '');
      return `<tr><th scope="row">${esc(dimName(d.key))}</th><td class="num">${esc(mid)}</td><td class="num">${esc(sd)}</td><td>${esc(origin)}</td></tr>`;
    }).join('');
    // v3.15.0 (co2w) — mit CO₂-Szenario nennt der Weg des CO₂-Preises den eingetragenen Wert (Preis in der Währung des Lands)
    const notIn = S.notIncludedRows(data).map(x => `<li>${esc(t(x.key, x.params.eur != null
      ? { ...x.params, price: `${fmt.num(x.params.eur, Number.isInteger(x.params.eur) ? 0 : 2)} ${getCurrencySymbol()}` } : x.params))}</li>`).join('');
    return `<p>${rich('werkstatt.sure.way.lead', { runs: fmt.int(v.n * v.r), n: fmt.int(v.n), r: v.r })}</p>
      <p>${rich(v.lo === v.hi ? 'werkstatt.sure.way.shareOne' : 'werkstatt.sure.way.share', { pct: fmt.int(v.pct), lo: fmt.int(v.lo), hi: fmt.int(v.hi), mean: eur(Math.round(v.mean)), err: eur(Math.max(1, Math.round(v.err))) })}</p>
      ${rows ? `<div class="table-wrap"><table class="table table--compact"><caption class="sr-only">${esc(t('werkstatt.sure.way.dims'))}</caption>
        <thead><tr><th scope="col">${esc(t('werkstatt.sure.way.colDim'))}</th><th scope="col" class="num">${esc(t('werkstatt.sure.way.colMid'))}</th><th scope="col" class="num">${esc(t('werkstatt.sure.way.colSd'))}</th><th scope="col">${esc(t('werkstatt.sure.way.colFrom'))}</th></tr></thead>
        <tbody>${rows}</tbody></table></div>` : ''}
      ${notIn ? `<h4 class="wk-h4">${esc(t('werkstatt.sure.way.notIn'))}</h4><ul class="wk-list">${notIn}</ul>` : ''}
      ${v.ms != null ? `<p class="wk-sub">${esc(t('werkstatt.sure.way.ms', { ms: fmt.int(v.ms) }))}</p>` : ''}`;
  }

  /** Experte: Tornado, Fächer, bezahlt nach; höchstens eine Gruppe offen, die Grafik entsteht beim Aufklappen. */
  function paintCard() {
    const box = $('wk-sure-box');
    if (!box) return;
    if (busyIn(box)) { late = true; return; }
    const v = S.sureView(data);
    if (v.state !== 'ok') { box.innerHTML = ''; delete box.dataset.key; return; }
    if (box.dataset.key === key) return;
    box.dataset.key = key;
    const torn = S.tornadoRows(data), fan = S.fanRows(data), paid = S.paidRows(data);
    const fold = (id, title, lead, alt, extra, open) => foldHtml({ id: `wk-sure-${id}`, level: 4, title, open, flat: true, data: { sure: id },
      body: `<p class="wk-sub">${esc(lead)}</p><div class="wk-canvas${id === 'tornado' ? ' wk-canvas--tall' : ''}"><canvas data-role="wk-sure-${id}" data-alt="${esc(alt)}"></canvas></div>${extra}` });
    // v3.15.0 (K3b) — Größen ohne Wirkung auf diese Wahl: kein leerer Balken, ein Satz unter dem Tornado (wie der Bericht)
    const idle = S.tornadoIdle(data);
    const torTable = chartTableHtml({ caption: t('werkstatt.sure.x.tornado'), columns: [t('werkstatt.sure.way.colDim'), t('werkstatt.sure.x.colLow'), t('werkstatt.sure.x.colPlus'), t('werkstatt.sure.x.colHigh'), t('werkstatt.sure.x.colPlus')],
      rows: torn.map(r => { const d = data.dims.find(x => x.key === r.key) || {}; return [dimName(r.key), atText(r.key, d.unit, r.atLow, v.jaz), eur(Math.round(r.low)), atText(r.key, d.unit, r.atHigh, v.jaz), eur(Math.round(r.high))]; }) })
      + (idle.length ? `<p class="wk-sub" data-role="wk-sure-idle">${esc(t('werkstatt.sure.x.idle', { list: idle.map(dimName).join('; ') }))}</p>` : '');
    const fanTable = chartTableHtml({ caption: t('werkstatt.sure.x.fan'), columns: [t('werkstatt.result.year'), '10 %', '25 %', t('werkstatt.sure.x.mid'), '75 %', '90 %'],
      rows: fan.map(f => [t('werkstatt.result.yearN', { n: f.year }), eur(Math.round(f.p10)), eur(Math.round(f.p25)), eur(Math.round(f.p50)), eur(Math.round(f.p75)), eur(Math.round(f.p90))]) });
    const paidTable = chartTableHtml({ caption: t('werkstatt.sure.x.paid'), columns: [t('werkstatt.sure.x.paid'), t('werkstatt.sure.x.share')],
      rows: paid.map(p => [p.years == null ? t('werkstatt.sure.x.later') : p.years === 0 ? t('werkstatt.sure.x.firstYear') : tp('werkstatt.sure.x.afterYears', p.years, { count: p.years }),
        fmt.int(Math.round(100 * p.share))]) });
    box.innerHTML = `<section class="card wk-card"><h3 class="wk-h">${esc(t('werkstatt.sure.title'))}</h3><p class="wk-sub">${esc(t('werkstatt.sure.x.lead', { years: v.years }))}</p>
      ${torn.length ? fold('tornado', t('werkstatt.sure.x.tornado'), t('werkstatt.sure.x.tornadoLead', { years: v.years }), t('werkstatt.sure.x.tornadoAlt'), torTable, opens('tornado', !o.sdOpen?.())) : ''}
      ${fan.length ? fold('fan', t('werkstatt.sure.x.fan'), t('werkstatt.sure.x.fanLead'), t('werkstatt.sure.x.fanAlt'), fanTable, opens('fan', !torn.length)) : ''}
      ${paid.length ? fold('paid', t('werkstatt.sure.x.paid'), t('werkstatt.sure.x.paidLead'), t('werkstatt.sure.x.paidAlt'), paidTable, opens('paid', false)) : ''}
      ${typeof o.sdHtml === 'function' ? o.sdHtml(data, opens('sd', null)) : ''}</section>`;
    wireFolds(box);
    for (const f of box.querySelectorAll('[data-sure]')) if (isOpen(f)) draw(f.dataset.sure);
  }

  function draw(id) {
    const canvas = $(`wk-sure-${id}`);
    if (!canvas || !data) return;
    const v = S.sureView(data);
    const label = canvas.dataset.alt;
    const yEur = { ticks: { maxTicksLimit: 6, callback: (y) => eur(y) } };
    if (id === 'tornado') {
      const rows = S.tornadoRows(data);
      makeChart(canvas, { type: 'bar', data: { labels: rows.map(r => dimName(r.key)), datasets: [{ data: rows.map(r => [r.from, r.to]), backgroundColor: tokenColor('accent', 0.55),
        borderColor: tokenColor('accent'), borderWidth: 1, borderSkipped: false }] },
        options: { indexAxis: 'y', animation: false, maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: {
          label: (i) => `${eur(Math.round(rows[i.dataIndex].low))} … ${eur(Math.round(rows[i.dataIndex].high))}` } } },
          scales: { x: { ...yEur, title: { display: true, text: t('werkstatt.sure.x.plusAfter', { years: v.years }) } }, y: { grid: { display: false } } } } }, { label });
    }
    if (id === 'fan') {
      const f = S.fanRows(data);
      const line = (k) => f.map(x => ({ x: x.year, y: x[k] }));
      const band = (k, fill, alpha) => ({ data: line(k), borderWidth: 0, pointRadius: 0, fill, backgroundColor: tokenColor('accent', alpha) });
      makeChart(canvas, { type: 'line', data: { datasets: [band('p10', false, 0), band('p90', '-1', 0.14), band('p25', false, 0), band('p75', '-1', 0.24),
        { data: line('p50'), borderColor: tokenColor('accent'), borderWidth: 2, pointRadius: 0, pointHitRadius: 10, tension: 0, fill: false }] },
        options: { animation: false, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
          plugins: { legend: { display: false }, tooltip: { displayColors: false, filter: (i) => i.datasetIndex === 4,
            callbacks: { title: (i) => t('werkstatt.result.yearN', { n: i[0].parsed.x }), label: (i) => { const x = f[i.dataIndex]; return `${eur(Math.round(x.p10))} … ${eur(Math.round(x.p90))}`; } } } },
          scales: { x: { type: 'linear', min: 0, grid: { display: false }, ticks: { stepSize: 5, maxRotation: 0, callback: (x) => t('werkstatt.result.yearN', { n: x }) } }, y: yEur } } }, { label });
    }
    if (id === 'paid') {
      const p = S.paidRows(data);
      makeChart(canvas, { type: 'bar', data: { labels: p.map(x => (x.years == null ? t('werkstatt.sure.x.later') : String(x.years))),
        // eine Funktion für alle Balken (Chart.js ruft Funktionen in einer Liste nicht auf): „später oder nie“ grau
        datasets: [{ data: p.map(x => Math.round(1000 * x.share) / 10), backgroundColor: (c) => tokenColor(p[c.dataIndex]?.years == null ? 'text2' : 'accent', 0.6)() }] },
        options: { animation: false, maintainAspectRatio: false, plugins: { legend: { display: false } },
          scales: { x: { grid: { display: false }, title: { display: true, text: t('werkstatt.sure.x.years') } }, y: { title: { display: true, text: t('werkstatt.sure.x.share') }, beginAtZero: true } } } }, { label });
    }
  }

  // ── Ereignisse: Rechenweg auf Tippen, eine offene Gruppe je Karte ──
  const onClick = (e) => {
    const b = e.target.closest?.('[data-sure-way]');
    if (!b || !root.contains(b)) return;
    const box = root.querySelector('#wk-sure-way');
    if (!box) return;
    const open = box.hidden;
    box.innerHTML = open ? wayHtml() : '';
    box.hidden = !open; b.setAttribute('aria-expanded', String(open));
  };
  const onFold = (e) => {
    const f = e.target.closest?.('[data-sure]');
    if (f && e.detail?.open) shown = f.dataset.sure; else if (f && shown === f.dataset.sure) shown = '';
    if (!f || !e.detail?.open) return;
    for (const g of f.parentElement.querySelectorAll(':scope > [data-sure]')) if (g !== f && isOpen(g)) setFold(g, false);
    draw(f.dataset.sure);
  };
  // v3.15.1 (#148) — die wartende Karte folgt beim Verlassen des Felds; die Eingabetaste übernimmt den Wert, ohne es zu verlassen
  const follow = () => { if (!off && late) paint(); };   // auch die Seite, nach dem Loslassen eines Knopfs
  const onLeave = () => { setTimeout(follow, 0); };
  const onKey = (e) => { if (e.key === 'Enter' && e.target.dataset?.sd) entered = e.target; };
  const onInput = (e) => { if (e.target === entered) entered = null; };
  root.addEventListener('focusout', onLeave);
  root.addEventListener('keydown', onKey);
  root.addEventListener('input', onInput);
  root.addEventListener('click', onClick);
  root.addEventListener('fold-toggle', onFold);

  return { schedule, clear, paint, follow, destroy: () => { destroy(); root.removeEventListener('click', onClick); root.removeEventListener('fold-toggle', onFold);
    root.removeEventListener('focusout', onLeave); root.removeEventListener('keydown', onKey); root.removeEventListener('input', onInput); } };
}
