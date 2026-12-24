// =====================================================================
// v3.15.0 (K4, E76 R1) — „Wie sicher ist das?“: reine Funktionen der Seite (public/js/lib/werkstatt-sure.js) gegen die
// Fixtures der echten Antwort (tests/fixtures/scenario-uncertainty/, ScenarioUncertaintyTest hält ihre Form).
//
// Geprüft: Die Seite zeigt nur Zahlen der Antwort (Anteil in ganzen Prozent, Spanne P10 bis P90 auf 10 €); der Tornado
// lässt Größen ohne Wirkung weg und behält die Reihenfolge des Servers; jede Größe, jeder Ausschluss und jeder Text der
// Ansicht steht in allen sieben Sprachen; der Körper der Anfrage ist der der schnellen Anfrage der drei Stufen.
// Aufruf: node tests/werkstatt-sure.test.mjs
// =====================================================================
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const S = await import(new URL('../public/js/lib/werkstatt-sure.js', import.meta.url).href);
const read = (p) => readFileSync(resolve(ROOT, p), 'utf8');
const fx = (n) => JSON.parse(read(`tests/fixtures/scenario-uncertainty/${n}.json`));
let pass = 0, fail = 0;
const t = (name, cond, detail = '') => { if (cond) { pass++; return; } fail++; console.log(`  ✗ ${name}${detail ? ` — ${detail}` : ''}`); };

const LANGS = ['de', 'en', 'fr', 'it', 'es', 'pt', 'nl'];
const cat = Object.fromEntries(LANGS.map(l => [l, JSON.parse(read(`public/locales/${l}.json`))]));
const get = (l, k) => k.split('.').reduce((o, p) => o?.[p], cat[l]);

// ── Satz und Rechenweg: nur Zahlen der Antwort ─────────────────────────
for (const name of ['answer', 'answer-heat-pump']) {
  const { response: u, request } = fx(name);
  const v = S.sureView(u);
  const c = u.variants.find(x => x.key === 'chosen');
  t(`${name}: Satz für die Wahl`, v.state === 'ok' && v.key === 'chosen');
  t(`${name}: Anteil in ganzen Prozent`, v.pct === Math.round(100 * c.pays_off.share) && Number.isInteger(v.pct) && v.pct >= 0 && v.pct <= 100);
  t(`${name}: Spanne P10 bis P90 auf 10 € gerundet`, v.from === Math.round(c.saving_eur.p10 / 10) * 10 && v.to === Math.round(c.saving_eur.p90 / 10) * 10 && v.from <= v.to);
  t(`${name}: Zeitraum aus der Antwort`, v.years === u.horizon_years);
  t(`${name}: Rechenweg nennt Punkte und Läufe`, v.n === 1024 && v.r === 8);
  // Tornado: Wirkung ab 1 €, in der Reihenfolge des Servers, Balken von klein nach groß
  const tor = S.tornadoRows(u);
  t(`${name}: Tornado ohne Größen ohne Wirkung`, tor.every(x => x.span >= S.TORNADO_MIN_EUR) && tor.length === u.tornado.filter(x => x.span_eur >= 1).length);
  t(`${name}: Tornado sortiert wie der Server`, tor.every((x, i) => i === 0 || tor[i - 1].span >= x.span));
  // K3b (Lead F5 A): was nicht im Tornado steht, nennt der Satz darunter; zusammen alle Größen des Servers
  const idle = S.tornadoIdle(u);
  // K3b (Befund Lead): Preisentwicklung der Brennstoffe mit dem Energieträger der Preisreihe
  const fuel = S.dimText(u, 'fuel_growth');
  t(`${name}: Brennstoff nennt seine Preisreihe`, fuel.key === 'werkstatt.sure.dim.fuelOf' && fuel.carrier === u.dims.find(d => d.key === 'fuel_growth').carrier, JSON.stringify(fuel));
  t('Größe ohne Preisreihe: eigener Name', S.dimText({ dims: [{ key: 'fuel_growth' }] }, 'fuel_growth').key === 'werkstatt.sure.dim.fuel_growth' && S.dimText(u, 'jaz').key === 'werkstatt.sure.dim.jaz');
  t(`${name}: Größen ohne Wirkung im Satz, zusammen alle`, idle.every(k => !tor.some(x => x.key === k)) && idle.length + tor.length === u.tornado.length);
  t('Größe ohne Wirkung (gleicher Betrag niedrig und hoch) kommt in den Satz', JSON.stringify(S.tornadoIdle({ tornado: [{ key: 'interest', span_eur: 0 }, { key: 'jaz', span_eur: 0.4 }, { key: 'heat', span_eur: 12 }] })) === '["interest","jaz"]');
  t(`${name}: Balken von klein nach groß`, tor.every(x => x.from <= x.to && x.from === Math.min(x.low, x.high)));
  // Fächer und bezahlt nach
  const fan = S.fanRows(u);
  t(`${name}: Fächer je Jahr ab 0`, fan.length === u.horizon_years + 1 && fan[0].year === 0 && fan.every(f => f.p10 <= f.p25 && f.p25 <= f.p50 && f.p50 <= f.p75 && f.p75 <= f.p90));
  const paid = S.paidRows(u);
  t(`${name}: bezahlt nach, Anteile ergeben 1`, Math.abs(paid.reduce((a, x) => a + x.share, 0) - 1) < 0.001);
  t(`${name}: „später oder nie“ zuletzt`, paid.findIndex(x => x.years == null) === -1 || paid[paid.length - 1].years == null);
  // die Größen mit Wirkung haben Namen, Herkunft und Einheit
  for (const d of S.dimRows(u)) {
    t(`${name}: Größe ${d.key} hat einen Namen`, LANGS.every(l => typeof get(l, `werkstatt.sure.dim.${d.key}`) === 'string'));
    t(`${name}: Einheit ${d.unit} hat einen Text`, LANGS.every(l => typeof get(l, `werkstatt.sure.unit.${d.unit}`) === 'string'));
    t(`${name}: Herkunft ${d.origin} hat eine Marke`, typeof get('de', `werkstatt.origin.${d.origin}`) === 'string');
  }
  t(`${name}: jeder Ausschluss hat einen Satz`, u.not_included.every(k => S.NOT_INCLUDED.includes(k) && LANGS.every(l => typeof get(l, `werkstatt.sure.not.${k}`) === 'string')));
  t(`${name}: die Anfrage ist eine der drei Stufen`, typeof request === 'object' && 'invest' in request && !('uncertainty' in request));
}

// ── Grenzfälle ─────────────────────────────────────────────────────────
t('ungültige Antwort: kein Satz', S.sureView({ valid: false, reason_code: 'no_priced_meter' }).state === 'none');
t('nicht rechenbar: kein Satz', S.sureView({ valid: true, variants: [{ key: 'chosen', reason_code: 'costs_open', saving_eur: null, pays_off: null }] }).state === 'none');
t('ohne Antwort: kein Satz', S.sureView(null).state === 'none');
t('Rundung auf 10 €', S.round10(1737.26) === 1740 && S.round10(-10589.7) === -10590 && S.round10(null) === null);
t('Größen der Seite = Größen des Servers', JSON.stringify(S.DIM_KEYS) === JSON.stringify(fx('answer').response.dims.map(d => d.key)));

// ── jeder Text der Ansicht steht in allen Sprachen ─────────────────────
{
  const src = read('public/js/views/werkstatt-sure.js');
  const keys = new Set([...src.matchAll(/\bt[p]?\('(werkstatt\.sure\.[a-zA-Z_.]+)'/g)].map(m => m[1]));
  for (const k of [...S.DIM_KEYS].map(x => `werkstatt.sure.dim.${x}`)) keys.add(k);
  for (const k of ['werkstatt.sure.dim.other', 'werkstatt.sure.not.other', 'werkstatt.sure.unit.other', 'werkstatt.sure.unit.jaz', 'werkstatt.sure.unit.factor', 'werkstatt.sure.unit.pct']) keys.add(k);
  const plural = new Set(['werkstatt.sure.x.afterYears']);
  const miss = [];
  for (const k of keys) for (const l of LANGS) {
    const v = get(l, k);
    if (plural.has(k) ? !(typeof v?.one === 'string' && typeof v?.other === 'string') : typeof v !== 'string') miss.push(`${l}:${k}`);
  }
  t('Texte der Ansicht in sieben Sprachen', miss.length === 0 && keys.size > 30, miss.slice(0, 8).join(', '));
  // Platzhalter gleich in allen Sprachen
  const holes = (s) => [...String(s).matchAll(/\{([a-z]+)\}/g)].map(m => m[1]).sort().join(',');
  const bad = [];
  for (const k of keys) {
    if (plural.has(k)) continue;
    const de = holes(get('de', k));
    for (const l of LANGS) if (holes(get(l, k)) !== de) bad.push(`${l}:${k}`);
  }
  t('Platzhalter in allen Sprachen gleich', bad.length === 0, bad.join(', '));
}

// ── v3.15.0 (co2w, Auftrag 3) — mit CO₂-Szenario nennt „nicht enthalten“ den eingetragenen Wert, ohne Streuung ──
{
  const { response: u } = fx('answer-heat-pump');
  const plain = S.notIncludedRows(u);
  t('CO₂: ohne Szenario der bisherige Satz', plain.some(x => x.key === 'werkstatt.sure.not.co2_path_after_2027') && !plain.some(x => x.key.endsWith('_set')));
  const set = S.notIncludedRows({ ...u, co2_scenario: { eur_t: 150, from: 2028 } });
  const row = set.find(x => x.key === 'werkstatt.sure.not.co2_path_after_2027_set');
  t('CO₂: mit Szenario Preis und Jahr', row && row.params.eur === 150 && row.params.year === 2028 && set.length === plain.length, JSON.stringify(row));
  t('CO₂: der Satz in allen Sprachen mit Preis und Jahr', LANGS.every(l => /\{price\}/.test(get(l, row.key)) && /\{year\}/.test(get(l, row.key))
    && /\{price\}/.test(get(l, 'werkstatt.report.unc.notIncluded.co2_path_after_2027_set'))));
  t('CO₂: unvollständige Angabe bleibt beim bisherigen Satz', !S.notIncludedRows({ ...u, co2_scenario: { eur_t: null, from: 2028 } }).some(x => x.key.endsWith('_set')));
}

console.log(`\n  werkstatt-sure: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
