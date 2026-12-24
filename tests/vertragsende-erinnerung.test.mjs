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

// v3.15.0 (kf) — die Kernaussage eines Dokuments mit schlechter Nachricht (Preis steigt, Abschlag zu niedrig) trägt den
// Fehlerton mit Absicht (views/inbox.js, gistCardHtml: Ton „bad“ → infobox--fehler, Klasse inbox-gist). Seit 3.15 öffnet
// der Durchklick der Demo solche Dokumente im Schaufenster; eine echte Fehlerbox daneben meldet er weiter.
console.log('Kernaussage eines Dokuments mit schlechter Nachricht');
const inboxSrc = readFileSync(resolve(ROOT, 'public', 'js', 'views', 'inbox.js'), 'utf8');
t('Karte „Was heißt das für dich?“: Fehlerton bei schlechter Nachricht, Klasse inbox-gist', /bad: 'fehler'/.test(inboxSrc)
  && /class="infobox infobox--\$\{GIST_TONE\[g\.figure\?\.tone\] \|\| 'neutral'\} inbox-card inbox-gist"/.test(inboxSrc));
const GIST_BAD = '<div class="infobox infobox--fehler inbox-card inbox-gist" id="inbox-gist"><h2>Was heißt das für dich?</h2><p>Ab 01.04.2024 kostet dich die Stadtwerke rund 65 € mehr im Jahr.</p></div>';
h = document.createElement('div');
h.innerHTML = GIST_BAD;
t('Kernaussage im Fehlerton: keine kaputte Ansicht', brokenText(h) === '', brokenText(h));
h.innerHTML = GIST_BAD + ERROR_BOX;
t('Fehlerbox neben der Kernaussage: der Durchklick meldet die Fehlerbox', brokenText(h) === 'HTTP 500', brokenText(h));

// v3.15.0 (tf) — der Hinweis zur letzten Ablesung trägt den Fehlerton mit Absicht, sobald sie länger her ist als die
// Schwelle (views/utility.js: Klasse infobox--${tone}, Kennzeichen reading-status). Das Gas des Schaufensters wird etwa
// alle zwei Monate abgelesen; am 24.03.2027 war der Durchklick deshalb rot. Eine echte Fehlerbox daneben meldet er weiter.
console.log('Hinweis zur letzten Ablesung im Fehlerton');
const utilSrc = readFileSync(resolve(ROOT, 'public', 'js', 'views', 'utility.js'), 'utf8');
t('Hinweis „Letzte Ablesung vor …“: Fehlerton über der Schwelle, Kennzeichen reading-status',
  /if \(days > alertDays\)\s+tone = 'fehler';/.test(utilSrc) && /<div class="infobox infobox--\$\{tone\} infobox--zeile" data-role="reading-status">/.test(utilSrc));
const READING_OLD = '<div class="infobox infobox--fehler infobox--zeile" data-role="reading-status"><div class="infobox__text"><strong>Letzte Ablesung vor 58 Tagen</strong> · 25.01.2027</div></div>';
h = document.createElement('div');
h.innerHTML = READING_OLD;
t('Hinweis im Fehlerton: keine kaputte Ansicht', brokenText(h) === '', brokenText(h));
h.innerHTML = READING_OLD + ERROR_BOX;
t('Fehlerbox neben dem Hinweis: der Durchklick meldet die Fehlerbox', brokenText(h) === 'HTTP 500', brokenText(h));
h.innerHTML = ERROR_BOX + READING_OLD;
t('… auch, wenn sie davor steht', brokenText(h) === 'HTTP 500', brokenText(h));

console.log(`\nvertragsende-erinnerung: ${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
