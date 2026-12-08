// =====================================================================
// v3.14.0 — Analyse, Erinnerung an das Vertragsende: Stufe 3 (Kündigung heute oder morgen) trägt den Fehlerton mit
// Absicht und das Kennzeichen `data-role="contract-reminder"`. Der Durchklick der Demo (tests/demo.test.mjs) erkennt
// kaputte Ansichten mit tests/view-broken.mjs und zählt die Erinnerung daran nicht als Fehler; eine echte Fehlerbox
// daneben meldet er weiter. Bis dahin war tests/demo.test.mjs am 29. und 30.11.2026 rot: Die Beispieldaten haben einen
// Gasvertrag bis 31.12.2026 mit einem Monat Frist (Kündigung bis 30.11.2026).
// Ohne Server und ohne Tagesdatum: Die Antwort von contract-status kommt mit festen Tagen (days_to_cancel 1 und 0).
//
// Aufruf: node tests/vertragsende-erinnerung.test.mjs
// =====================================================================
import { createRequire } from 'node:module';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { dirname, resolve } from 'node:path';
import { readFileSync } from 'node:fs';
import { brokenText } from './view-broken.mjs';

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
const txt = (el) => el?.textContent.replace(/\s+/g, ' ').trim() ?? '';
const view = (contracts, extra = '') => {
  const h = document.createElement('div');
  h.innerHTML = A.renderContractReminders({ contracts }) + extra;
  return h;
};
// so wie in den Beispieldaten: Vertrag bis 31.12.2026, ein Monat Frist
const gas = { provider: 'Nordwind Energie', end: '2026-12-31', should_remind: true, remind_basis: 'cancel_by', cancel_by: '2026-11-30' };
// eine echte Fehlerbox, wie die Analyse sie bei einem Ladefehler zeigt (analysis.js, render)
const ERROR_BOX = '<div class="infobox infobox--fehler">HTTP 500</div>';

await initI18n('de');

console.log('Stufe 3: Kündigung morgen (wie am 29.11.2026)');
let h = view([{ ...gas, remind_stage: 3, days_to_cancel: 1 }]);
let box = h.querySelector('[data-role="contract-reminder"]');
t('Erinnerung mit Kennzeichen im Fehlerton', !!box && box.classList.contains('infobox--fehler'), h.innerHTML.slice(0, 200));
t('Wortlaut: Kündigung bis 30.11.2026, noch 1 Tag, sonst über den 31.12.2026 hinaus',
  /bis 30\.11\.2026 \(noch 1 Tag\)/.test(txt(box)) && /31\.12\.2026/.test(txt(box)) && /^Dringende Erinnerung/.test(txt(box)), txt(box));
t('Durchklick der Demo: keine kaputte Ansicht', brokenText(h) === '', brokenText(h));

console.log('Stufe 3: Kündigung heute (wie am 30.11.2026)');
h = view([{ ...gas, remind_stage: 3, days_to_cancel: 0 }]);
box = h.querySelector('[data-role="contract-reminder"]');
t('Erinnerung mit Kennzeichen im Fehlerton', !!box && box.classList.contains('infobox--fehler'), h.innerHTML.slice(0, 200));
t('Durchklick der Demo: keine kaputte Ansicht', brokenText(h) === '', brokenText(h));

console.log('Stufe 3 ohne gepflegte Frist: Vertragsende morgen');
h = view([{ provider: 'Nordwind Energie', end: '2026-12-31', should_remind: true, remind_basis: 'end', remind_stage: 3, days_until_end: 1 }]);
box = h.querySelector('[data-role="contract-reminder"]');
t('Erinnerung mit Kennzeichen im Fehlerton, „morgen“', !!box && box.classList.contains('infobox--fehler') && /endet morgen/.test(txt(box)), txt(box));
t('Durchklick der Demo: keine kaputte Ansicht', brokenText(h) === '', brokenText(h));

console.log('Stufen 1 und 2');
h = view([{ ...gas, remind_stage: 1, days_to_cancel: 60 }, { ...gas, remind_stage: 2, days_to_cancel: 8 }]);
const boxes = [...h.querySelectorAll('[data-role="contract-reminder"]')];
t('Vorwarnung als Info, Erinnerung als Achtung, beide mit Kennzeichen', boxes.length === 2
  && boxes[0].classList.contains('infobox--info') && boxes[1].classList.contains('infobox--achtung'), h.innerHTML.slice(0, 200));
t('Durchklick der Demo: keine kaputte Ansicht', brokenText(h) === '');

console.log('Echte Fehler bleiben Fehler');
h = view([{ ...gas, remind_stage: 3, days_to_cancel: 1 }], ERROR_BOX);
t('Fehlerbox neben der Erinnerung: der Durchklick meldet die Fehlerbox', brokenText(h) === 'HTTP 500', brokenText(h));
h = view([], ERROR_BOX);
t('Fehlerbox allein: der Durchklick meldet sie', brokenText(h) === 'HTTP 500', brokenText(h));
t('ohne fällige Erinnerung kein Banner', A.renderContractReminders({ contracts: [{ ...gas, should_remind: false, remind_stage: 0 }] }) === '');

console.log(`\nvertragsende-erinnerung: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
