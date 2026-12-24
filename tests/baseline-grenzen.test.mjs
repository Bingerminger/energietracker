// =====================================================================
// v3.14.0 (W2-51) — Analyse, Abschnitt Zäsur: Liegen vor der Maßnahme zu wenige gemessene Heizmonate, nennt die Infobox
// „Was gerade nicht gerechnet werden kann“ den Grund, statt dass der Vorher-nachher-Vergleich wortlos fehlt. Ohne
// Server: die Antwort `baseline` aus tests/fixtures/baseline-strength/limits.json (BaselineStrengthTest prüft, dass der
// Server sie so liefert), Gashaus im Fall „mild“, regelmäßig und unordentlich abgelesen.
//   - unordentlich: genau ein Punkt in der Infobox, mit 8 und 7, in allen sieben Sprachen ohne Rohschlüssel;
//   - regelmäßig: alle Grenzen erfüllt, keine Infobox;
//   - eine Antwort ohne die neue Grenze (älterer Server) bleibt wie bisher.
//
// Aufruf: node tests/baseline-grenzen.test.mjs
// =====================================================================
import { createRequire } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { dirname, resolve } from 'node:path';
import { readFileSync } from 'node:fs';

const __dir = dirname(fileURLToPath(import.meta.url));
const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(__dir, '..');
const JS = pathToFileURL(resolve(ROOT, 'public', 'js')).href;

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}`); }
  else { fail++; console.log(`  ✗ ${name}${info ? ` — ${info}` : ''}`); }
};
const dom = new JSDOM('<!DOCTYPE html><html><head></head><body><main id="view"></main></body></html>', { url: 'http://127.0.0.1/' });
for (const k of ['window', 'document', 'location', 'history', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'localStorage']) {
  try { global[k] = dom.window[k]; } catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}
global.fetch = async (url) => {
  const m = String(url).match(/public\/locales\/([a-z]+)\.json$/);
  if (m) return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
  return new Response(JSON.stringify({ success: true, data: [] }), { status: 200, headers: { 'Content-Type': 'application/json' } });
};

const { initI18n } = await import(`${JS}/lib/i18n.js`);
const A = await import(`${JS}/views/analysis.js`);
const FX = JSON.parse(readFileSync(resolve(ROOT, 'tests', 'fixtures', 'baseline-strength', 'limits.json'), 'utf8'));
const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];
const CAT = Object.fromEntries(LANGS.map(l => [l, JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', `${l}.json`), 'utf8'))]));
const U = { key: 'gas', consumption_unit: 'kWh', unit: 'm³' };
const block = (baseline) => { const h = document.createElement('div'); h.innerHTML = A.renderBaselineBlock(baseline, null, U); return h; };
const txt = (el) => el?.textContent.replace(/\s+/g, ' ').trim() ?? '';
const fill = (s, p) => s.replace(/\{(\w+)\}/g, (_, k) => String(p[k]));

await initI18n('de');
console.log('Unordentlich abgelesen (7 von 8 vor der Zäsur)');
let h = block(FX.cases.messy);
const box = h.querySelector('.infobox--achtung');
const items = [...(box?.querySelectorAll('li') ?? [])].map(txt);
t('Infobox „Was gerade nicht gerechnet werden kann“', txt(box?.querySelector('strong')) === CAT.de.analysis.baseline.limitsTitle, txt(box));
t('genau ein Punkt: die Monate vor der Zäsur', items.length === 1, JSON.stringify(items));
t('Wortlaut mit 8 und 7', items[0] === 'Der Vergleich vorher und nachher braucht mindestens 8 gemessene Heizmonate vor der Zäsur, vorhanden sind 7. Monate aus einem langen Ableseabstand zählen dafür nicht.', items[0]);
t('Band „Gerechnet ab …“ bleibt', !!h.querySelector('.infobox--info') && /15\.09\.2024/.test(txt(h.querySelector('.infobox--info'))), txt(h.querySelector('.infobox--info')));
t('kein Vergleich (keine Karte „Wirkung der Maßnahme“)', !h.querySelector('.kpi-grid'));

console.log('Regelmäßig abgelesen (10 von 8)');
h = block(FX.cases.regular);
t('alle Grenzen erfüllt: keine Infobox', !h.querySelector('.infobox--achtung'), txt(h));

console.log('Antwort ohne die neue Grenze (Server bis v3.13)');
const old = { ...FX.cases.messy, limits: FX.cases.messy.limits.filter(l => l.key !== 'regression_before') };
t('keine Infobox, wie bisher', !block(old).querySelector('.infobox--achtung'));

console.log('Sieben Sprachen');
for (const lang of LANGS) {
  await initI18n(lang);
  const li = txt(block(FX.cases.messy).querySelector('.infobox--achtung li'));
  const want = fill(CAT[lang].analysis.baseline.limit.regression_before, { need: 8, have: 7 });
  t(`${lang}: Satz aus dem Katalog mit 8 und 7`, li === want && /8/.test(li) && /7/.test(li), li);
  t(`${lang}: kein Rohschlüssel`, !/analysis\.baseline/.test(li), li);
}

// v3.15.0 (#102) — Gaszähler nur für Warmwasser: Jahresprofil statt Heizkurve, und die Analyse sagt es
console.log('Gas nur Warmwasser (#102)');
{
  const gas = { key: 'gas', hgt_relevant: true };
  t('Rolle hot_water: keine Heizung, Hinweis', JSON.stringify(A.meterHeating(gas, { role: 'hot_water' })) === '{"heating":false,"hotWater":true}');
  t('ohne Rolle: Heizung wie bisher', JSON.stringify(A.meterHeating(gas, {})) === '{"heating":true,"hotWater":false}'
    && JSON.stringify(A.meterHeating(gas, null)) === '{"heating":true,"hotWater":false}');
  t('Art ohne Heizbezug: weder noch', JSON.stringify(A.meterHeating({ key: 'strom', hgt_relevant: false }, { role: 'hot_water' })) === '{"heating":false,"hotWater":false}');
  const src = readFileSync(resolve(ROOT, 'public', 'js', 'views', 'analysis.js'), 'utf8');
  t('Hinweis steht über der Seite, die Heizkurve hängt an „heating“', src.includes("${hotWater ? `<p class=\"infobox infobox--info\" data-role=\"hot-water-note\">${rich('analysis.hotWaterOnly')}</p>` : ''}")
    && /const \{ hotWater, heating \} = meterHeating\(u, meterData\.meter\);/.test(src) && /if \(heating && meterData\.regressions_note !== 'delivery_modelled'\) renderHgtScatter/.test(src));
  for (const lang of LANGS) {
    const v = CAT[lang].analysis.hotWaterOnly;
    t(`${lang}: Hinweis vorhanden und fett eingeleitet`, typeof v === 'string' && v.startsWith('**') && v.length > 40, v);
  }
}

// ── v3.15.0 (Feinschliff fs3, A5-22) — Monatsvergleich: das jüngste Jahrespaar mit einem gemeinsamen, ganz gemessenen Monat;
// ohne ein solches Paar ein Satz statt zwölf Zeilen mit „–“. Am Handy trägt die Summenzeile die Spaltennamen. ──
{
  await initI18n('de');
  const lab = ['Jan', 'Feb', 'Mär'];
  const S = (values, partial = {}) => ({ keys: Object.keys(values), names: Object.fromEntries(Object.keys(values).map(k => [k, k])), labels: lab,
    values, rows: Object.fromEntries(Object.keys(values).map(k => [k, []])), partial });
  // wie im unordentlichen Haushalt: das jüngste Jahr nur mit einem angefangenen Januar
  const messy = S({ 2024: [100, 90, 80], 2025: [110, 95, 70], 2026: [40, null, null] }, { 2026: [true, false, false] });
  t('A5-22: jüngstes Paar ohne gemeinsamen ganzen Monat → das Paar davor', JSON.stringify(A.yoyPair(messy)) === '["2024","2025"]', JSON.stringify(A.yoyPair(messy)));
  t('A5-22: mit gemeinsamem Monat das jüngste Paar', JSON.stringify(A.yoyPair(S({ 2025: [1, 2, 3], 2026: [1, null, null] }))) === '["2025","2026"]');
  t('A5-22: ohne gemeinsamen Monat kein Paar', A.yoyPair(S({ 2025: [1, null, null], 2026: [null, 2, null] })) === null && A.yoyPair(S({ 2026: [1, 2, 3] })) === null);
  const w = document.createElement('div');
  w.innerHTML = A.renderYoyWidget(messy, { key: 'gas', consumption_unit: 'kWh' });
  t('A5-22: Tabelle zeigt 2024 gegen 2025 mit Summe', /2024/.test(txt(w.querySelector('.card__title'))) && /2025/.test(txt(w.querySelector('.card__title')))
    && [...w.querySelectorAll('tfoot td')].map(td => td.textContent.trim()).slice(1, 3).join('|') === '270|275', txt(w.querySelector('tfoot')));
  const none = document.createElement('div');
  none.innerHTML = A.renderYoyWidget(S({ 2025: [1, null, null], 2026: [null, 2, null] }), { key: 'gas', consumption_unit: 'kWh' });
  t('A5-22: ohne Paar ein Satz statt der Tabelle', !!none.querySelector('[data-role="yoy-none"]') && !none.querySelector('table')
    && txt(none.querySelector('p')) === fill(CAT.de.analysis.yoy.noCommon, {}), txt(none));
  // Spaltennamen auch in der Summenzeile (lib/table-stack.js), leere Summenzellen ohne Namen
  const { stackTable } = await import(`${JS}/lib/table-stack.js`);
  const tb = w.querySelector('table');
  stackTable(tb);
  const foot = [...tb.tFoot.rows[0].cells];
  t('A5-22: Summenzeile am Handy mit Spaltennamen', foot.slice(1).every((c, i) => c.dataset.label === [...tb.tHead.rows[0].cells][i + 1].textContent.trim())
    && foot.length === 5, foot.map(c => c.dataset.label).join(' | '));
  const t2 = document.createElement('table');
  t2.className = 'table';
  t2.innerHTML = '<thead><tr><th>A</th><th>B</th><th>C</th></tr></thead><tbody><tr><td>1</td><td>2</td><td>3</td></tr></tbody><tfoot><tr><td>Summe</td><td></td><td>3</td></tr></tfoot>';
  stackTable(t2);
  t('A5-22: leere Zelle der Summenzeile ohne Namen', t2.tFoot.rows[0].cells[1].dataset.label === '' && t2.tFoot.rows[0].cells[2].dataset.label === 'C');
}

console.log(`\nbaseline-grenzen: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
