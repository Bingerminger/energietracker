// =====================================================================
// v2.15.0 — Chart-Schicht und Monatsreihen (Review FE-08, FE-11, FE-16, FE-20)
//
// Ohne Server: JSDOM und ein aufzeichnendes Chart-Stub. Geprüft wird, was
// bis v2.14 schiefging — zwei Charts auf einem Canvas, Charts, die nach dem
// Seitenwechsel weiterlebten, Farben, die dem Theme nicht folgten, Strom mit
// 1,8:1 auf Weiß, Trends, die Winter gegen Herbst stellten, halbe Monate wie
// volle — und die neuen Bausteine (Datentabelle, Kurzbeschreibung).
//
// Aufruf: node tests/chart.test.mjs
// =====================================================================
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';
import { readFileSync } from 'node:fs';

const __dir = dirname(fileURLToPath(import.meta.url));
const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(__dir, '..', 'public', 'js');

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
};

const dom = new JSDOM('<!DOCTYPE html><html data-theme="dark"><head></head><body><main id="view"></main></body></html>',
  { url: 'http://127.0.0.1/#/dashboard', pretendToBeVisual: true });
for (const k of ['window', 'document', 'location', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'getComputedStyle']) {
  try { global[k] = dom.window[k]; }
  catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}

// Aufzeichnendes Chart-Stub mit der Oberfläche, die components/chart.js nutzt
const instances = [];
function ChartStub(canvas, config) {
  if (ChartStub.throwNext) { ChartStub.throwNext = false; throw new Error('Canvas is already in use.'); }
  const inst = { canvas, config, destroyed: false, updates: [],
    destroy() { this.destroyed = true; this.canvas = null; },
    update(mode) { this.updates.push(mode); } };
  instances.push(inst);
  return inst;
}
ChartStub.defaults = { font: {}, plugins: { legend: { labels: {} }, tooltip: {} } };
ChartStub.getChart = (canvas) => instances.find(i => i.canvas === canvas && !i.destroyed) || undefined;
dom.window.Chart = ChartStub;
global.Chart = ChartStub;

const data = await import(`${ROOT}/lib/chart-data.js`);
const chart = await import(`${ROOT}/components/chart.js`);
const { contrast } = await import(`${ROOT}/lib/contrast.js`);

// ── Monatsreihen ─────────────────────────────────────────────────────
t('daysInMonth: Februar im Schaltjahr', data.daysInMonth('2024-02') === 29 && data.daysInMonth('2025-02') === 28);
t('isPartial: 14 von 31 Tagen', data.isPartial({ ym: '2026-03', days: 14 }) && !data.isPartial({ ym: '2026-03', days: 31 }));
t('isPartial: ohne Tage kein Teilmonat', !data.isPartial({ ym: '2026-03' }));
t('shiftYm: über den Jahreswechsel', data.shiftYm('2026-01', -12) === '2025-01' && data.shiftYm('2026-01', -1) === '2025-12');

// Zwei Jahre Gas; der jüngste Monat (März 2026) ist halb
const row = (ym, kwh, extra = {}) => ({ ym, year: Number(ym.slice(0, 4)), month: Number(ym.slice(5)), days: data.daysInMonth(ym), kwh, ...extra });
const series = [
  row('2024-10', 400), row('2024-11', 800), row('2024-12', 1200),
  row('2025-01', 1300, { heat_adjusted: 1200 }), row('2025-02', 1100, { heat_adjusted: 1000 }), row('2025-03', 900),
  row('2025-10', 380), row('2025-11', 760), row('2025-12', 1140),
  row('2026-01', 1170, { heat_adjusted: 1260 }), row('2026-02', 990, { heat_adjusted: 1050 }), { ...row('2026-03', 300), days: 14 },
];
const tr = data.yoyTrend(series, 'kwh', { months: 3 });
t('Trend: dieselben Monate des Vorjahres, ohne Teilmonat', tr && tr.months.join() === '2025-12,2026-01,2026-02',
  tr ? tr.months.join() : 'null');
// Dez–Feb 3300 gegen 3600 kWh ein Jahr zuvor
t('Trend: gemessen −8,33 %', tr && Math.abs(tr.pct - (-100 / 12)) < 1e-9 && !tr.adjusted && tr.current === 3300 && tr.previous === 3600,
  tr ? tr.pct.toFixed(2) : '');
const trAdj = data.yoyTrend(series, 'kwh', { months: 2, adjustedKey: 'heat_adjusted' });
t('Trend: witterungsbereinigt, wenn alle Monate einen Wert tragen', trAdj && trAdj.adjusted && Math.abs(trAdj.pct - 5) < 1e-9,
  trAdj ? `${trAdj.pct.toFixed(2)} % ${trAdj.months.join()}` : 'null');
t('Trend: gemessen, wenn ein Monat keinen bereinigten Wert hat',
  data.yoyTrend(series, 'kwh', { months: 3, adjustedKey: 'heat_adjusted' })?.adjusted === false);
t('Trend: kein Vorjahr → keiner', data.yoyTrend(series.slice(6), 'kwh', { months: 3 }) === null);
t('Trend: zu wenige Paare → keiner', data.yoyTrend(series, 'kwh', { months: 3, minMonths: 4 }) === null);
const trWin = data.yoyTrend(series, 'kwh', { months: 12, minMonths: 2, within: ['2025-10', '2025-11'] });
t('Trend: nur im Fenster', trWin && trWin.months.join() === '2025-10,2025-11', trWin ? trWin.months.join() : 'null');
// v3.10.0 (Skeptiker M1) — ab dem Doppelten bzw. der Hälfte „Ablesung prüfen“ statt Prozent (falsche Ziffer: +1.382 %)
t('Trend: ab Faktor 2 (+100 % / −50 %) Ablesung prüfen, darunter Pfeil',
  data.TREND_CHECK_FACTOR === 2 && data.trendNeedsCheck(100) && data.trendNeedsCheck(1382) && data.trendNeedsCheck(-50) && data.trendNeedsCheck(-100)
  && !data.trendNeedsCheck(99) && !data.trendNeedsCheck(-49) && !data.trendNeedsCheck(0) && !data.trendNeedsCheck(null) && !data.trendNeedsCheck(NaN));
{
  const cat = JSON.parse(readFileSync(resolve(__dir, '..', 'public', 'locales', 'de.json'), 'utf8'));
  const label = cat.dashboard.trend.checkLabel || '';
  t('Trend: der Text nennt die Grenze des Faktors (doppelt, halb)', data.TREND_CHECK_FACTOR === 2 && /doppelt/.test(label) && /halb/.test(label), label);
  const flat = (rel) => readFileSync(resolve(__dir, '..', rel), 'utf8').replace(/\s+/g, ' ');
  t('Trend: die Doku nennt dieselbe Grenze (DE, EN)', data.TREND_CHECK_FACTOR === 2
    && flat('docs/referenz/ansichten.md').includes('mehr als doppelt oder weniger als halb so viel wie im Vergleichszeitraum')
    && flat('docs/en/referenz/ansichten.md').includes('more than double or less than half of the comparison period'));
}

// v3.7.0 (#37) — ein verteilter Monat ergibt keinen Trend: Paare nur aus gemessenen Monaten
t('isInterpolated: nur mit Kennung vom Server', data.isInterpolated({ interpolated: true }) && !data.isInterpolated({ interpolated: null }) && !data.isInterpolated({}));
const sparse = series.map(r => (r.ym === '2026-01' || r.ym === '2024-12' ? { ...r, interpolated: true } : r));
const trSparse = data.yoyTrend(sparse, 'kwh', { months: 3, minMonths: 1 });
// 2026-01 selbst verteilt, 2025-12 mit verteiltem Vorjahresmonat — beide raus
t('Trend: verteilte Monate (oder ihr Vorjahr) zählen nicht', trSparse && trSparse.months.join() === '2025-11,2026-02', trSparse ? trSparse.months.join() : 'null');

// v3.7.0 (#37, #39) — der Hinweis: ein Satz, mit der Zahl der Ablesungen
{
  global.fetch = async (url) => {
    const m = String(url).match(/public\/locales\/([a-z]+)\.json$/);
    return m ? new Response(readFileSync(resolve(__dir, '..', 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 }) : new Response('{}', { status: 404 });
  };
  const i18n = await import(`${ROOT}/lib/i18n.js`);
  await i18n.initI18n('de');
  const ip = await import(`${ROOT}/lib/interpolation.js`);
  const rows = [{ ym: '2025-01', interpolated: true }, { ym: '2025-02', interpolated: true }, { ym: '2025-03', interpolated: false }];
  const info = { readings: 9, readings_by_year: { 2025: 2 }, from: '2023-06', to: '2026-03', max_gap_days: 45, heat_basis: 'intervals', heat_points: 11 };
  const year = ip.interpolationNote({ rows, info, year: 2025, heat: true });
  t('Hinweis: Jahr mit Zahl der Ablesungen, Grenze, Heizkurve, Heizmodell über die Abstände',
    year.startsWith('2 von 3 Monatswerten in 2025 sind verteilt, nicht gemessen (2 Ablesungen in 2025).')
    && /mehr als 45 Tage/.test(year) && /die Heizkurve lassen diese Monate aus/.test(year) && /über die 11 Abstände/.test(year), year);
  // v3.9.0 (L10) — geschätzte Stände dazu: 2 Ablesungen und 1 Schätzung = die 3 Einträge der Liste
  const withEst = ip.interpolationNote({ rows, info: { ...info, estimated_by_year: { 2025: 1 } }, year: 2025 });
  t('Hinweis: Ablesungen und Schätzungen im Jahr', withEst.startsWith('2 von 3 Monatswerten in 2025 sind verteilt, nicht gemessen (2 Ablesungen und 1 Schätzung in 2025).'), withEst.slice(0, 120));
  const none = ip.interpolationNote({ rows, info: { ...info, readings_by_year: {} }, year: 2025 });
  t('Hinweis: keine Ablesung im Jahr', /\(keine Ablesung in 2025\)/.test(none) && !/Heizkurve/.test(none), none.slice(0, 90));
  const all = ip.interpolationNote({ rows, info, pv: true, series: 'PV-Erzeugung' });
  t('Hinweis: ganzer Zeitraum, PV mit Reihe und Schätzung', /^PV-Erzeugung: 2 von 3 Monatswerten sind verteilt/.test(all) && /9 Ablesungen von /.test(all)
    && /Eigenverbrauch, Autarkiequote, Ersparnis und Amortisation sind für diese Monate Schätzungen/.test(all), all.slice(0, 120));
  t('Hinweis: ohne verteilte Monate keiner', ip.interpolationNote({ rows: [{ ym: '2025-01', interpolated: false }], info }) === '');
  t('Markierung: Tage zwischen zwei Ablesungen, sonst Klartext ohne Zahl', /aus 92 Tagen/.test(ip.markTitle({ reading_gap_days: 92 }))
    && ip.markTitle({ reading_gap_days: null }) === 'Verteilt, nicht gemessen');
  // v3.7.0 (Nachlauf, V7) — eine geschätzte Ablesung als Stütze: nicht „gleichmäßig verteilt“
  t('Markierung: mit geschätzter Ablesung als Stütze', /aus 120 Tagen zwischen zwei Ablesungen, mit einer geschätzten Ablesung als Stütze/.test(ip.markTitle({ reading_gap_days: 120, reading_gap_estimated: true }))
    && !/Stütze/.test(ip.markTitle({ reading_gap_days: 120, reading_gap_estimated: false })));
  const est = ip.interpolationNote({ rows: [{ ym: '2025-01', interpolated: true, reading_gap_estimated: true }, { ym: '2025-02', interpolated: false }], info });
  t('Hinweis: mit geschätzter Ablesung je Seite eine eigene Tagesrate', /auf jeder Seite von ihr eine eigene Tagesrate/.test(est)
    && !/eigene Tagesrate/.test(ip.interpolationNote({ rows, info })), est.slice(0, 260));
  // v3.14.0 (Paket A1) — nach dem Wetter verteilt (`distributed_by`): Hinweis und Legende nennen Gradtage bzw. Einstrahlung,
  // nicht „gleichmäßig“; ohne Kennung bleibt es beim alten Satz
  const heatRows = rows.map(r => ({ ...r, distributed_by: 'heat' }));
  const sunRows = rows.map((r, i) => (i === 2 ? { ...r, distributed_by: 'sun' } : r));
  const heatNote = ip.interpolationNote({ rows: heatRows, info, year: 2025, heat: true });
  t('Hinweis: nach den Gradtagen verteilt', /nach den Gradtagen auf die Tage/.test(heatNote) && !/gleichmäßig/.test(heatNote), heatNote.slice(0, 260));
  t('Hinweis: nach der Einstrahlung verteilt', /nach der Einstrahlung auf die Tage/.test(ip.interpolationNote({ rows: sunRows, info, pv: true })));
  t('Hinweis: ohne Kennung gleichmäßig wie bisher', /gleichmäßig auf die Tage verteilt/.test(ip.interpolationNote({ rows, info })));
  t('Legende: Gradtage, Einstrahlung, sonst gleichmäßig', /nach den Gradtagen/.test(ip.interpolationLegend(heatRows))
    && /nach der Einstrahlung/.test(ip.interpolationLegend(sunRows)) && /gleichmäßig/.test(ip.interpolationLegend(rows))
    && ip.distributedBy([{ distributed_by: 'x' }, null]) === null);
}

const win = data.lastMonths(series, 12);
t('Fenster: Anfang, Ende, Teilmonat am Ende', win.from === '2024-10' && win.to === '2026-03' && win.partialLast
  && win.lastDays === 14 && win.lastTotal === 31);
const sum = data.seriesSummary(['a', 'b', 'c'], [5, null, 2]);
t('Kurzbeschreibung: Summe, Minimum, Maximum ohne Lücken', sum.sum === 7 && sum.n === 2 && sum.max.label === 'a' && sum.min.label === 'c');

// ── Farben: 3:1 für Grafik (WCAG 1.4.11) auf der Kartenfläche, beide Themes ──
const utilPhp = readFileSync(resolve(__dir, '..', 'src', 'Config', 'Utilities.php'), 'utf8');
const utilColors = [...utilPhp.matchAll(/'color'\s*=>\s*'(#[0-9a-fA-F]{6})'/g)].map(m => m[1]);
// Die festen Paletten der Ansichten (Modelle, Jahre, Angebote) laufen über dieselbe Tönung
const palettes = ['analysis.js', 'tariff.js'].flatMap(f =>
  [...readFileSync(resolve(ROOT, 'views', f), 'utf8').matchAll(/'(#[0-9a-fA-F]{6})'/g)].map(m => m[1]));
// v3.1.0 — die Zahl der Verbrauchsarten aus derselben Datei (fest 8 brach mit `waerme`)
const utilCount = [...utilPhp.matchAll(/'reading_kind'\s*=>/g)].length;
t('Farben gefunden', utilCount >= 9 && utilColors.length === utilCount && palettes.length >= 10, `${utilColors.length} Verbrauchsarten, ${palettes.length} Palettenfarben`);
const CARD = { dark: '#111827', light: '#ffffff' };
const low = [];
for (const theme of ['dark', 'light']) {
  document.documentElement.setAttribute('data-theme', theme);
  for (const c of [...utilColors, ...palettes]) {
    const x = chart.chartColor({ color: c });
    const r = contrast(x, CARD[theme]);
    if (r < 3) low.push(`${theme} ${c}→${x} ${r.toFixed(2)}`);
  }
}
t('Jede Chartfarbe ≥ 3:1 auf der Karte', low.length === 0, low.slice(0, 4).join('; '));
document.documentElement.setAttribute('data-theme', 'light');
const strom = chart.chartColor({ color: '#22d3ee' });
t('Strom im Hellmodus abgedunkelt (bis v2.14: 1,8:1)', strom !== '#22d3ee' && contrast(strom, '#ffffff') >= 4.5, `${strom} ${contrast(strom, '#ffffff').toFixed(2)}:1`);
const fn = chart.utilColor({ color: '#22d3ee' }, 0.3);
const lightVal = fn();
document.documentElement.setAttribute('data-theme', 'dark');
t('utilColor folgt dem Theme (Funktion, nicht Wert)', typeof fn === 'function' && fn() !== lightVal && /^rgba\(/.test(lightVal), `${lightVal} → ${fn()}`);
t('withAlpha: #rgb und #rrggbb', chart.withAlpha('#fff', 0.5) === 'rgba(255, 255, 255, 0.5)' && chart.withAlpha('#102030', 1) === 'rgba(16, 32, 48, 1)');
t('chartColor: ungültige Farbe fällt auf Blau zurück', /^#[0-9a-f]{6}$/i.test(chart.chartColor({ color: 'red; }' })));

// ── Registry ─────────────────────────────────────────────────────────
const view = document.getElementById('view');
view.innerHTML = '<canvas id="a"></canvas><canvas id="b"></canvas>';
const [ca, cb] = view.querySelectorAll('canvas');
const c1 = chart.makeChart(ca, { type: 'bar', data: {} }, { label: 'Test A' });
const c2 = chart.makeChart(ca, { type: 'bar', data: {} });
t('Ein Canvas trägt ein Chart: das alte wird zerstört', c1.destroyed && !c2.destroyed && chart.liveChartCount() === 1);
t('Ohne Label bleibt das Canvas aus dem Accessibility-Tree', ca.getAttribute('aria-hidden') === 'true' && !ca.hasAttribute('aria-label'));
// Chart.js kopiert Achsen-Vorgaben beim Anlegen in die Konfiguration — so sieht es danach aus
const c3 = chart.makeChart(cb, { type: 'line', data: {}, options: { scales: { y: { ticks: { color: '#475569' }, title: { display: true, color: '#475569' }, grid: { color: 'x' } } } } }, { label: 'Test B' });
t('Mit Label: role=img und aria-label', cb.getAttribute('role') === 'img' && cb.getAttribute('aria-label') === 'Test B');
document.dispatchEvent(new CustomEvent('et:themechange', { detail: { theme: 'light' } }));
t('Theme-Wechsel zeichnet offene Charts neu', c2.updates.includes('none') && c3.updates.includes('none'));
const ys = c3.config.options.scales.y;
t('… und löst die kopierten Achsenfarben (sonst blieben die Beschriftungen im alten Theme)',
  !('color' in ys.ticks) && !('color' in ys.title) && !('color' in ys.grid) && ys.title.display === true);
cb.remove();
document.dispatchEvent(new CustomEvent('et:themechange', { detail: { theme: 'dark' } }));
t('… und räumt abgehängte ab', c3.destroyed && chart.liveChartCount() === 1);
window.dispatchEvent(new CustomEvent('et:route', { detail: { view: 'x' } }));
t('Seitenwechsel räumt alle ab', c2.destroyed && chart.liveChartCount() === 0);
ChartStub.throwNext = true;
let threw = false, res;
const logErr = console.error; console.error = () => {};   // der erwartete Fehler gehört in die Konsole, nicht ins Testprotokoll
try { res = chart.makeChart(ca, { type: 'bar', data: {} }); } catch { threw = true; }
console.error = logErr;
t('Ein Chart.js-Fehler wirft nicht (nie roh in einen Toast)', !threw && res === null);

// ── Datentabelle ─────────────────────────────────────────────────────
const html = chart.chartTableHtml({ caption: 'K', columns: ['Monat', 'Wert'], rows: [['<b>Jan</b>', '1'], ['Feb', null]] });
const box = document.createElement('div'); box.innerHTML = html;
t('Datentabelle: aufklappbar, Kopf, Zeilen', !!box.querySelector('section.fold[data-fold="chart-data"] .fold__btn') && box.querySelectorAll('tbody tr').length === 2
  && box.querySelectorAll('thead th').length === 2 && !!box.querySelector('caption'));
t('Datentabelle: escaped und „–“ für leere Werte', !box.querySelector('b') && box.querySelectorAll('tbody tr')[1].lastElementChild.textContent === '–');
t('Datentabelle: nichts ohne Zeilen', chart.chartTableHtml({ columns: ['x'], rows: [] }) === '');
// v3.15.0 (Sichtung E84) — derselbe Aufklapper wie „Rechenweg und Hinweise“: flach (Linie darüber), zu, rechts die Zahl der
// Zeilen, kein Aufklapper des Browsers mehr; zwei Tabellen auf einer Seite haben verschiedene Kennungen
{
  const fold = box.querySelector('section.fold');
  const body = fold?.querySelector('.fold__body');
  const btn = fold?.querySelector('.fold__btn');
  t('Datentabelle: Aufklapper der App, flach und zu', fold?.classList.contains('fold--flat') && !fold.classList.contains('fold--open')
    && body?.hasAttribute('hidden') && btn?.getAttribute('aria-expanded') === 'false' && btn.getAttribute('aria-controls') === body.id && !box.querySelector('details'));
  t('Datentabelle: rechts die Zahl der Zeilen', /\b2\b/.test(fold?.querySelector('[data-role="fold-count"]')?.textContent || ''),
    fold?.querySelector('[data-role="fold-count"]')?.textContent);
  const two = document.createElement('div');
  two.innerHTML = chart.chartTableHtml({ columns: ['a', 'b'], rows: [['x', '1']] }) + chart.chartTableHtml({ columns: ['a', 'b'], rows: [['y', '2']] });
  const ids = [...two.querySelectorAll('.fold__head')].map(h => h.id);
  t('Datentabelle: eindeutige Kennungen', ids.length === 2 && ids[0] !== ids[1], ids.join(' '));
}

// v3.15.0 (Sichtung E84) — jedes Diagramm über die Chart-Schicht hat eine Tabelle oder steht mit Grund auf dieser Liste.
// Gesucht wird jedes <canvas> im Quelltext der App; ein neues Diagramm ohne Eintrag macht den Test rot.
//   table: Platzhalter (data-role) im selben Baustein, den der Zeichner mit chartTableHtml() füllt; true: im selben HTML
//   reason: warum ohne Tabelle
{
  const { readdirSync } = await import('node:fs');
  const files = [];
  const walk = (d) => { for (const e of readdirSync(d, { withFileTypes: true })) { const p = resolve(d, e.name); if (e.isDirectory()) walk(p); else if (e.name.endsWith('.js')) files.push(p); } };
  walk(ROOT);
  const REGISTER = {
    'month-chart': { table: 'month-chart-data' },
    'stock-chart': { table: 'stock-chart-data' },
    'pv-flow-chart': { table: true },
    'balance-chart': { table: true },
    't-switch-chart': { table: 't-switch-data' },
    'ch-hdd': { table: 'hdd-data' },
    'ch-seasonal': { table: 'seasonal-data' },
    'ch-years': { table: 'years-data' },
    'temp-chart': { table: 'temp-chart-data' },
    // v3.15.0 (K3b, E91) — ws-chart-cum und ws-chart-month gehörten zur Werkstatt je Zähler, mit ihr entfallen
    'fc-chart': { table: 'fc-chart-data' },
    'dash-chart': { table: 'chart-extra' },
    'data-spark': { reason: 'kleine Verläufe in den Kacheln der Übersicht; die Zahlen stehen auf der Seite der Art' },
  };
  const found = new Map();
  for (const f of files) {
    const src = readFileSync(f, 'utf8');
    for (const m of src.matchAll(/<canvas\b([^>]*)>/g)) {
      const id = m[1].match(/\bid="([^"$]+)"/)?.[1] || (/\bdata-spark=/.test(m[1]) ? 'data-spark' : null);
      if (!id) continue;   // components/chart.js nennt <canvas> nur im Kommentar
      found.set(id, { file: f.slice(ROOT.length + 1), src });
    }
  }
  const missing = [...found.keys()].filter(id => !REGISTER[id]);
  t('Diagramme: jedes Canvas steht auf der Liste (Tabelle oder Grund)', missing.length === 0, missing.join(', ') || `${found.size} Diagramme`);
  const stale = Object.keys(REGISTER).filter(id => !found.has(id));
  t('Diagramme: die Liste nennt nur Diagramme, die es gibt', stale.length === 0, stale.join(', '));
  const noTable = [...found].filter(([id, { src }]) => {
    const r = REGISTER[id];
    if (!r || r.reason) return false;
    // der Platzhalter als Element im HTML, nicht nur im Selektor des Zeichners
    return !src.includes('chartTableHtml(') || (typeof r.table === 'string' && !src.includes(`<div data-role="${r.table}"></div>`));
  }).map(([id, { file }]) => `${id} (${file})`);
  t('Diagramme: wer eine Tabelle haben soll, füllt sie mit chartTableHtml()', noTable.length === 0, noTable.join(', '));
  t('Diagramme: Ausnahmen nennen einen Grund', Object.values(REGISTER).every(r => r.table || (r.reason && r.reason.length > 20)));
}

// v3.10.0 (Skeptiker N4) — Monatsmittel der Kachel „Kosten“ nach gemessenen Monatsanteilen
{
  const year = Array.from({ length: 12 }, (_, i) => ({ ym: `2025-${String(i + 1).padStart(2, '0')}`, days: data.daysInMonth(`2025-${String(i + 1).padStart(2, '0')}`) }));
  t('N4: ganzes Jahr wie bisher ÷ 12', Math.abs(data.perMonthAverage(year, 1200) - 100) < 1e-9);
  // 31 Tage Januar + 14 Tage Februar: 1 + 14/28 = 1,5 Monate → 90 € ÷ 1,5 = 60 € (bis dahin 90 € ÷ 2 Zeilen = 45 €)
  t('N4: angebrochener Monat nach Tagen', Math.abs(data.perMonthAverage([{ ym: '2026-01', days: 31 }, { ym: '2026-02', days: 14 }], 90) - 60) < 1e-9);
  t('N4: aus vier Tagen kein Monatsmittel', data.perMonthAverage([{ ym: '2026-01', days: 4 }], 37.4) === null);
}

// ── v3.13.0 (GitHub #64) — Kachel-Balken im Abrechnungsjahr: die Monate der Periode, nicht die letzten zwölf ──
// Fester Tag: Gas rechnet ab 01.09. ab, heute ist der 15.01.2026, gemessen bis zum 15.01.
{
  const months = [];
  for (let ym = '2024-09'; ym <= '2026-01'; ym = data.shiftYm(ym, 1)) months.push(ym);
  const rows = months.map((ym, i) => ({ ym, kwh: 100 + i, days: ym === '2026-01' ? 15 : data.daysInMonth(ym) }));
  const p = data.periodMonths(rows, { from: '2025-09-01', until: '2026-08-31' }, '2026-01-15');
  t('#64: Abrechnungsjahr ab 01.09. — Balken September bis August', p?.months.length === 12 && p.months[0] === '2025-09' && p.months[11] === '2026-08', p?.months.join(','));
  t('#64: gemessene Monate mit Wert, künftige leer', p.rows.slice(0, 5).every(Boolean) && p.rows.slice(5).every(r => r === null)
    && p.rows[0].kwh === 112 && p.rows[4].kwh === 116, p.rows.map(r => r?.kwh ?? '–').join(','));
  t('#64: der angefangene Januar ist ein Teilmonat, die vollen nicht', p.partial[4] === true && p.partial.slice(0, 4).every(x => !x), p.partial.join(','));
  t('#64: Fenster nennt Beginn und Ende der Periode', p.from === '2025-09' && p.to === '2026-08');
  // Vergleichslinie: dieselben Monate ein Jahr davor (im Diagramm über shiftYm −12)
  const byYm = new Map(rows.map(r => [r.ym, r]));
  t('#64: Linie = dieselben Monate ein Jahr davor', byYm.get(data.shiftYm(p.months[0], -12))?.kwh === 100 && byYm.get(data.shiftYm(p.months[4], -12))?.kwh === 104);
  // Periode beginnt mitten im Monat (erste Ablesung): dieser Monat ist ein Teilmonat
  const q = data.periodMonths(rows, { from: '2025-09-14', until: '2026-08-31' }, '2026-01-15');
  t('#64: Beginn mitten im Monat → erster Monat als Teilmonat', q.partial[0] === true && q.partial[1] === false);
  // ohne Periode (Kalenderjahr, Einspeisung): null, die Kachel bleibt bei den letzten zwölf Monaten
  t('#64: ohne Periode kein Fenster', data.periodMonths(rows, null, '2026-01-15') === null && data.periodMonths(rows, { from: '2026-02-01', until: '2025-01-31' }) === null);
  // am Stichtag selbst: die neue Periode hat noch keinen gemessenen Monat
  const r = data.periodMonths(rows, { from: '2026-09-01', until: '2027-08-31' }, '2026-09-01');
  t('#64: neue Periode ohne Messung → nur leere Monate', r.rows.every(x => x === null));
}

console.log(`\n  chart.test: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
