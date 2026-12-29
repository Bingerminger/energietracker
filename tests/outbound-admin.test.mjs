// =====================================================================
// v3.12.0 — Härtung: Hinweis auf neue Versionen, Standort und Wetterabgleich
// ändern nur Verwalter (App::ADMIN_SETTINGS). Die Oberfläche zeigt Mitgliedern
// den Stand gesperrt, statt sie in ein 403 laufen zu lassen:
//   - Einstellungen → Anzeige: `update_check` gesperrt, mit Hinweis
//   - Verbindungen → Wetterdaten: Ortssuche, Koordinaten, Ort und
//     „automatisch füllen“ gesperrt; der Abgleich speichert keinen Standort
// Ohne Anmeldung und für Verwalter bleibt alles bedienbar. Die Liste der
// gesperrten Felder ist dieselbe wie in src/bootstrap.php.
//
// Aufruf: node tests/outbound-admin.test.mjs
// =====================================================================
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';
import { readFileSync } from 'node:fs';

const __dir = dirname(fileURLToPath(import.meta.url));
const require = createRequire(import.meta.url);
const { JSDOM } = require('jsdom');
const ROOT = resolve(__dir, '..');
const JS = resolve(ROOT, 'public', 'js');

let pass = 0, fail = 0;
const t = (name, ok, info = '') => {
  if (ok) { pass++; console.log(`  ✓ ${name}${info ? ' — ' + info : ''}`); }
  else    { fail++; console.log(`  ✗ ${name}${info ? ' — ' + info : ''}`); }
};

const dom = new JSDOM('<!DOCTYPE html><html><head></head><body></body></html>', { url: 'http://127.0.0.1/' });
for (const k of ['window', 'document', 'HTMLElement', 'Node', 'CustomEvent', 'Event', 'localStorage']) {
  try { global[k] = dom.window[k]; }
  catch { Object.defineProperty(global, k, { value: dom.window[k], configurable: true, writable: true }); }
}
try { Object.defineProperty(global, 'navigator', { value: dom.window.navigator, configurable: true, writable: true }); } catch {}
global.fetch = async (url) => {
  const m = String(url).match(/public\/locales\/([a-z]+)\.json$/);
  if (!m) return new Response('{}', { status: 404 });
  return new Response(readFileSync(resolve(ROOT, 'public', 'locales', `${m[1]}.json`), 'utf8'), { status: 200 });
};

const I = await import(`${JS}/lib/i18n.js`);
await I.initI18n('de');
const L = await import(`${JS}/lib/levels.js`);
const { GROUPS, renderGroup } = await import(`${JS}/views/settings-fields.js`);

const frag = (html) => { const d = document.createElement('div'); d.innerHTML = html; return d; };
const updates = GROUPS.find(g => g.gkey === 'updates');
const member = { mode: 'password', role: 'member', user: { id: 'u1', name: 'Ben', prefs: {} } };

console.log('Einstellungen → Anzeige: Hinweis auf neue Versionen');
for (const [who, session] of [['Mitglied', member], ['Verwalter', { ...member, role: 'admin' }], ['ohne Anmeldung', { mode: 'off' }]]) {
  L.setSession(session);
  const d = frag(renderGroup(updates, { update_check: true }));
  const box = d.querySelector('#set-update_check');
  const locked = who === 'Mitglied';
  t(`${who}: Schalter ${locked ? 'gesperrt' : 'bedienbar'}`, box?.disabled === locked);
  t(`${who}: Stand lesbar`, box?.checked === true);
  const hint = d.querySelector('[data-role="admin-only"]');
  t(`${who}: Hinweis ${locked ? 'da' : 'fehlt'}`, locked ? hint?.textContent.trim() === I.t('settings.region.adminOnly') : !hint);
}
L.setSession(null);

// v3.14.0 — läuft die App in Home Assistant (Ingress, Meta-Tag mit dem Hostnamen des Containers), ersetzt der Hinweis auf
// „Automatische Updates“ in Home Assistant den eigenen Schalter: Home Assistant aktualisiert die App. Der Link führt auf die
// Info-Seite der App im obersten Fenster; ohne erkennbaren Slug steht der Weg dort. Kein Zugriff auf die Supervisor-API.
console.log('Einstellungen → Anzeige: in der App für Home Assistant');
{
  const meta = (host) => {
    document.head.querySelector('meta[name="et-ingress-host"]')?.remove();
    if (host) { const m = document.createElement('meta'); m.setAttribute('name', 'et-ingress-host'); m.setAttribute('content', host); document.head.appendChild(m); }
  };
  const name = I.t('settings.haApp.autoUpdateName');
  for (const [host, slug] of [['18370069-energietracker', '18370069_energietracker'], ['local-energietracker', 'local_energietracker']]) {
    meta(host);
    const d = frag(renderGroup(updates, { update_check: true }));
    const a = d.querySelector('[data-role="ha-app-info"]');
    t(`HA-App (${host}): kein Schalter, Hinweis „${name}“, Link auf die Info-Seite im obersten Fenster`, !d.querySelector('#set-update_check')
      && !!d.querySelector('[data-role="ha-auto-update"]') && d.textContent.includes(`„${name}“`)
      && a?.getAttribute('href') === `/_my_redirect/supervisor_addon?addon=${slug}` && a?.getAttribute('target') === '_top', a?.outerHTML);
  }
  meta('energietracker');
  const noSlug = frag(renderGroup(updates, { update_check: true }));
  t('HA-App ohne erkennbaren Slug: kein Link, der Weg in Home Assistant', !noSlug.querySelector('#set-update_check') && !noSlug.querySelector('[data-role="ha-app-info"]')
    && noSlug.querySelector('[data-role="ha-app-path"]')?.textContent.includes(I.t('settings.haApp.pathValue')), noSlug.textContent.replace(/\s+/g, ' '));
  // Mitglieder sehen denselben Hinweis (es gibt nichts zu sperren), keinen Schalter
  L.setSession(member);
  meta('local-energietracker');
  const asMember = frag(renderGroup(updates, { update_check: true }));
  t('HA-App, Mitglied: Hinweis, kein Schalter', !!asMember.querySelector('[data-role="ha-auto-update"]') && !asMember.querySelector('#set-update_check'));
  L.setSession(null);
  meta(null);
  t('ohne Home Assistant: der Schalter wie bisher, kein Hinweis', !!frag(renderGroup(updates, { update_check: true })).querySelector('#set-update_check')
    && !frag(renderGroup(updates, { update_check: true })).querySelector('[data-role="ha-auto-update"]'));
  // Englisch: der Name des Schalters, wie Home Assistant 2026.12 ihn nennt
  t('Namen in Home Assistant 2026.12: „Automatische Updates“ / “Auto update”', name === 'Automatische Updates'
    && JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', 'en.json'), 'utf8')).settings.haApp.autoUpdateName === 'Auto update');
}

console.log('Verbindungen → Wetterdaten: Standort');
const temps = readFileSync(resolve(JS, 'views', 'temperatures.js'), 'utf8');
const boot = readFileSync(resolve(ROOT, 'src', 'bootstrap.php'), 'utf8');
const adminBlock = boot.slice(boot.indexOf('private const ADMIN_SETTINGS'), boot.indexOf('];', boot.indexOf('private const ADMIN_SETTINGS')));
const admin = new Set([...adminBlock.matchAll(/'([a-z_]+)'/g)].map(m => m[1]));
const fields = [...temps.matchAll(/<input[^>]*data-field="([a-z_]+)"[^>]*>/g)].map(m => [m[1], m[0]]);
t('Seite nennt Felder', fields.length >= 4, fields.map(f => f[0]).join(', '));
for (const [key, tag] of fields) {
  if (!admin.has(key)) continue;
  t(`${key}: für Mitglieder gesperrt`, tag.includes('${dis}'));
}
for (const key of ['update_check', 'location_name', 'latitude', 'longitude', 'weather_auto_fill']) {
  t(`${key} steht in ADMIN_SETTINGS`, admin.has(key));
}
t('Ortssuche gesperrt', /id="geo-q"[^>]*\$\{dis\}/.test(temps) && /id="geo-go"\$\{dis\}/.test(temps));
t('Rolle aus der Sitzung', /const canEdit = sessionRole\(\) === 'admin';/.test(temps) && /const dis = canEdit \? '' : ' disabled';/.test(temps));
t('Abgleich speichert für Mitglieder keinen Standort', /const saveLocation = async[^\n]*\n\s*if \(!canEdit\) return true;/.test(temps));
t('Hinweis, wer ändert', temps.includes("data-role=\"location-admin-only\">${escapeHtml(t('settings.region.adminOnly'))}"));

// ── v3.13.0 — Verbindungen: Mitglieder sehen nur, was sie ändern dürfen ─────────────────────────────
// Token-Knöpfe für Home Assistant, evcc und Sicherheit im Heimnetz richtet ein Verwalter ein. Mitglieder
// bekommen dort den Satz, wer es einrichtet, statt Feldern und Knöpfen, die mit 403 enden; ohne Anmeldung und
// für Verwalter bleibt alles bedienbar. Die Rechte am Server bleiben, wie sie sind (OutboundSettingsAccessTest).
console.log('Verbindungen: Token, evcc, Heimnetz');
const { renderHaTokenCard } = await import(`${JS}/views/settings-integrations.js`);
const connSrc = readFileSync(resolve(JS, 'views', 'connections.js'), 'utf8');
const settingsSrc = readFileSync(resolve(JS, 'views', 'settings.js'), 'utf8');
for (const [who, session] of [['Mitglied', member], ['Verwalter', { ...member, role: 'admin' }], ['ohne Anmeldung', { mode: 'off' }]]) {
  L.setSession(session);
  const isAdmin = who !== 'Mitglied';
  const card = frag(renderHaTokenCard({ enabled: true, last_used_at: null }, session, (session.role || 'admin') === 'admin'));
  t(`${who}: Token-Knöpfe ${isAdmin ? 'da' : 'ausgeblendet'}`, isAdmin ? !!card.querySelector('#btn-ha-generate') && !!card.querySelector('#btn-ha-revoke')
    : !card.querySelector('#btn-ha-generate, #btn-ha-revoke, #ha-token-state'));
  t(`${who}: Satz, wer den Token einrichtet, ${isAdmin ? 'fehlt' : 'steht da'}`, isAdmin ? !card.querySelector('[data-role="ha-token-admin-only"]')
    : card.querySelector('[data-role="ha-token-admin-only"]')?.textContent.trim() === I.t('settings.ha.memberToken'));
  for (const gkey of ['evcc', 'homeTls']) {
    const g = GROUPS.find(x => x.gkey === gkey);
    const d = frag(renderGroup(g, { evcc_endpoint: 'http://192.168.178.30:7070', home_ca_pem: '', home_tls_insecure: false }));
    const inputs = d.querySelectorAll('[data-key]').length;
    t(`${who}: ${gkey} ${isAdmin ? 'mit Feldern' : 'ohne Felder, mit dem Satz'}`, isAdmin ? inputs === g.fields.length && !d.querySelector('[data-role="admin-only-group"]')
      : inputs === 0 && d.querySelector('[data-role="admin-only"]')?.textContent.trim() === I.t('settings.adminOnlyCard'), `${inputs} Felder`);
  }
}
L.setSession(null);
t('evcc und Heimnetz: jede Taste der Gruppe steht in ADMIN_SETTINGS', ['evcc', 'homeTls'].every(k => GROUPS.find(g => g.gkey === k).fields.every(f => admin.has(f.key))));
t('Verbindungen: Mitglieder fragen den Token-Stand nicht ab (adminOnly)', /admin \? api\.authStatus\(\)/.test(connSrc) && /needs\(HA, KEYS\) && adminRole \? api\.authStatus\(\)/.test(settingsSrc));
t('Verbindungen: die Zeile Home Assistant zeigt Mitgliedern keinen Stand', /tag: !admin \? '' :/.test(connSrc));

// ── v3.13.0 — Angaben für Briefe nur Verwalter (`letters_admin_only`) ─────────────────────────────────
console.log('Haushalt → Gebäude: Angaben für Briefe');
const letters = GROUPS.find(g => g.gkey === 'letters');
for (const on of [false, true]) {
  for (const [who, session] of [['Mitglied', member], ['Verwalter', { ...member, role: 'admin' }], ['ohne Anmeldung', { mode: 'off' }]]) {
    L.setSession(session);
    const d = frag(renderGroup(letters, { letter_sender_name: 'Ida Quellfeld', letter_sender_address: 'Weg 1', letter_supply_address: 'Weg 1', letters_admin_only: on }));
    const locked = on && who === 'Mitglied';
    const texts = ['letter_sender_name', 'letter_sender_address', 'letter_supply_address'].map(k => d.querySelector(`[data-key="${k}"]`));
    t(`${on ? 'an' : 'aus'}, ${who}: Absender und Lieferanschrift ${locked ? 'gesperrt' : 'bedienbar'}`, texts.every(x => x && x.disabled === locked) && texts[0].value === 'Ida Quellfeld');
    const sw = d.querySelector('[data-key="letters_admin_only"]');
    t(`${on ? 'an' : 'aus'}, ${who}: Schalter ${who === 'Mitglied' ? 'gesperrt' : 'bedienbar'}, Stand lesbar`, !!sw && sw.disabled === (who === 'Mitglied') && sw.checked === on);
  }
}
L.setSession(null);
t('letters_admin_only steht in ADMIN_SETTINGS', admin.has('letters_admin_only'));
const dialogSrc = readFileSync(resolve(JS, 'components', 'letter-dialog.js'), 'utf8');
t('Brief-Dialog: Mitglieder mit Sperre bekommen kein „Im Haushalt übernehmen“', /const locked = getSettingsSync\(\)\?\.letters_admin_only === true && sessionRole\(\) !== 'admin';/.test(dialogSrc)
  && /innerHTML = locked\s*\n?\s*\? \(changed/.test(dialogSrc) && /supplySrc\.innerHTML = locked/.test(dialogSrc));

// ── v3.13.0 (K2d) — Härtung: Texterkennung, Auslesen und Benachrichtigung nur Verwalter ─────────────────
// Jedes Feld mit einem Schlüssel aus ADMIN_SETTINGS ist für Mitglieder gesperrt: in der Karte „Auslesen“, in der
// Gruppe „Texterkennung“ der Einstellungen und in der Karte der Benachrichtigung.
console.log('Verbindungen: Auslesen, Texterkennung, Benachrichtigung');
for (const k of ['ocr_api', 'ocr_model', 'ocr_timeout_s', 'inbox_model', 'inbox_timeout_s', 'inbox_cloud_timeout_s', 'ha_notify_events', 'ha_notify_hour']) {
  t(`${k} steht in ADMIN_SETTINGS`, admin.has(k));
}
const { renderReadingCard } = await import(`${JS}/components/inbox-cloud.js`);
const { renderHaNotifyCard } = await import(`${JS}/components/ha-notify.js`);
const readStatus = { presets: [{ id: 'custom', label: 'Eigener Dienst' }], preset: 'custom', model: '', timeout_s: 120, enabled: false, has_key: false };
const readSettings = { inbox_provider: 'local', ocr_api: 'ollama', inbox_model: 'qwen3.8', inbox_timeout_s: 300, ocr_endpoint: '' };
for (const [who, isAdmin] of [['Mitglied', false], ['Verwalter', true]]) {
  const card = frag(renderReadingCard(readStatus, readSettings, isAdmin));
  const fields = [...card.querySelectorAll('[data-field]')].filter(el => admin.has(el.getAttribute('data-field')) && el.matches('input, select'));
  t(`${who}: Auslesen, ${fields.length} Felder ${isAdmin ? 'bedienbar' : 'gesperrt'}`, fields.length >= 6 && fields.every(el => el.disabled === !isAdmin),
    fields.filter(el => el.disabled === isAdmin).map(el => el.getAttribute('data-field')).join(', '));
  const ha = frag(renderHaNotifyCard({ enabled: true, target: 'webhook', url: '', service: '', events: ['reminder'], hour: 8, has_token: false }, isAdmin));
  const haFields = [...ha.querySelectorAll('[data-field="ha_notify_hour"], [data-field="ha_notify_events"] input')];
  t(`${who}: Benachrichtigung, Ereignisse und Uhrzeit ${isAdmin ? 'bedienbar' : 'gesperrt'}`, haFields.length >= 2 && haFields.every(el => el.disabled === !isAdmin));
}
const ocrGroup = GROUPS.find(g => g.gkey === 'ocr');
for (const [who, session] of [['Mitglied', member], ['Verwalter', { ...member, role: 'admin' }]]) {
  L.setSession(session);
  const d = frag(renderGroup(ocrGroup, { ocr_model: 'bildmodell', ocr_timeout_s: 30 }));
  const ins = [...d.querySelectorAll('[data-key]')];
  const locked = who === 'Mitglied';
  t(`${who}: Texterkennung (Bildmodell, Zeitlimit) ${locked ? 'gesperrt, mit Hinweis' : 'bedienbar'}`, ins.length === 2 && ins.every(el => el.disabled === locked)
    && (locked ? d.querySelectorAll('[data-role="admin-only"]').length === 2 : !d.querySelector('[data-role="admin-only"]')));
}
L.setSession(null);
t('Texterkennung: jede Taste der Gruppe steht in ADMIN_SETTINGS', ocrGroup.fields.every(f => admin.has(f.key)));

// ── v3.15.0 (B-59, P5-F2: Server gleich Oberfläche, nur Verwaltung) ─────────────────────────────────
// Zähler anlegen, Verbrauchsarten wählen und der Wetterabgleich von Hand: Mitglieder sehen es gesperrt bzw. den Satz,
// wer es einrichtet (der Server antwortet 403, MemberRightsLikeTheInterfaceTest)
console.log('Rechte der Mitglieder wie am Server (v3.15.0)');
const metersSrc = readFileSync(resolve(JS, 'views', 'meters.js'), 'utf8');
t('Wetterabgleich von Hand für Mitglieder gesperrt (Knopf und „neu laden“)', /id="btn-sync"\$\{dis\}/.test(temps) && /id="sync-reload"\$\{dis\}/.test(temps));
t('Verbrauchsarten: active_utilities in ADMIN_SETTINGS', admin.has('active_utilities'));
t('Verbrauchsarten: Kästchen für Mitglieder gesperrt, mit Hinweis', /data-active-util="\$\{u\.key\}"[^>]*\$\{isAdmin \? '' : ' disabled'\}/.test(settingsSrc)
  && /isAdmin \? '' : `<span class="settings-field__hint" data-role="admin-only">\$\{escapeHtml\(t\('settings\.region\.adminOnly'\)\)\}<\/span>`/.test(settingsSrc));
const newMeterButtons = [...metersSrc.matchAll(/data-action="new-meter"/g)].length;
const gated = [...metersSrc.matchAll(/canAddMeter \? `<button type="button" class="btn btn--primary" data-action="new-meter">/g)].length;
t('Zähler anlegen: jeder Knopf nur für die Verwaltung', newMeterButtons === 3 && gated === 2 && /const canAddMeter = sessionRole\(\) === 'admin';/.test(metersSrc),
  `${newMeterButtons} Stellen, ${gated} gesperrt`);
t('Zähler anlegen: Mitglieder sehen, wer es einrichtet', metersSrc.includes(`\${canAddMeter ? '' : \`<p class="settings-field__hint" data-role="meter-admin-only">\${escapeHtml(t('settings.adminOnlyCard'))}</p>\`}`));
const adminOnlySrc = boot.slice(boot.indexOf('private function adminOnly'), boot.indexOf('public static function adminSettingChanged'));
t('Server: POST …/meters und Abgleich von Hand in adminOnly', adminOnlySrc.includes("'#^/api/utility/[^/]+/meters$#'") && adminOnlySrc.includes("'/api/temperatures/sync-open-meteo'"));

// ── v3.15.0 (E29) — die Wege, die mehrere Zähler auf einmal anlegen, nur für die Verwaltung ───────────────────────
// „Messkonzept einrichten“ und „Haushalt aus Dokumenten“: Mitglieder sehen die Vorschau bzw. den Entwurf, übernehmen nicht
// (der Server antwortet 403, MemberRightsLikeTheInterfaceTest)
console.log('Messkonzept und Haushalt aus Dokumenten übernehmen nur die Verwaltung (v3.15.0)');
{
  const D = await import(`${JS}/views/inbox-draft.js`);
  const sel = { items: new Set(['a', 'b']) };
  const bar = (can) => frag(D.applyBarHtml(sel, can));
  t('Haushalt aus Dokumenten: Mitglied sieht „Übernehmen“ gesperrt und wer es einrichtet',
    bar(false).querySelector('#draft-apply')?.disabled === true && bar(false).textContent.includes(I.t('settings.adminOnlyCard')));
  t('Haushalt aus Dokumenten: die Verwaltung übernimmt wie bisher',
    bar(true).querySelector('#draft-apply')?.disabled === false && bar(true).textContent.includes(I.t('inboxDraft.applyHint')));
  const draftSrc = readFileSync(resolve(JS, 'views', 'inbox-draft.js'), 'utf8');
  t('Haushalt aus Dokumenten: die Rolle entscheidet, auch nach jeder Auswahl', /const canApply = sessionRole\(\) === 'admin';/.test(draftSrc)
    && draftSrc.includes('btn.disabled = DEMO || busy || sel.items.size === 0 || !canApply;') && draftSrc.includes('applyBarHtml(sel, canApply)'));
  t('Messkonzept: Knopf an der Zählerseite und Link aus „Erste Schritte“ nur für die Verwaltung',
    metersSrc.includes('${conceptOffered(u.key) && canAddMeter ? `<button type="button" class="btn btn--ghost" data-action="concept">')
    && metersSrc.includes("    if (sessionRole() === 'admin') openConceptWizard().then(done => { if (done && container.isConnected) refresh(container, u); })"));
  t('Messkonzept: Karte in den Einstellungen für Mitglieder gesperrt, mit Hinweis', settingsSrc.includes(`id="btn-concept-wizard"\${isAdmin ? '' : ' disabled'}>`)
    && settingsSrc.includes(`data-role="concept-admin-only">\${escapeHtml(t('settings.adminOnlyCard'))}</p>`));
  t('Server: Messkonzept und Haushalt aus Dokumenten übernehmen in adminOnly, die Vorschau nicht',
    adminOnlySrc.includes("$p === '/api/metering-concept' || $p === '/api/inbox/draft/apply'") && !adminOnlySrc.includes("'/api/metering-concept/preview'")
    && !adminOnlySrc.includes("'/api/inbox/draft'"));
}

// ── v3.15.0 (E30) — die Meldung nach dem CSV-Import je Zähler nennt „unverändert“ ────────────────────────────────
console.log('CSV-Import je Zähler: Meldung mit „unverändert“ (v3.15.0)');
{
  const M = await import(`${JS}/views/meters.js`);
  const txt = (res) => frag(M.importResultText(res)).textContent;
  const full = txt({ imported: 2, overwritten: 1, unchanged: 3, skipped: 0 });
  t('Meldung: neu, überschrieben, unverändert, übersprungen', full === '2 neu importiert · 1 überschrieben · 3 unverändert · 0 übersprungen', full);
  const old = txt({ imported: 1, overwritten: 0, skipped: 0 });
  t('Antwort ohne `unchanged`: 0 statt „undefined“', !/undefined/.test(old) && old.includes('0 unverändert'), old);
  const missing = ['de', 'en', 'es', 'fr', 'it', 'nl', 'pt']
    .filter(l => !String(JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', `${l}.json`), 'utf8')).meters?.import?.result).includes('{unchanged}'));
  t('jede Sprache nennt {unchanged}', missing.length === 0, missing.join(', '));
  t('der Import zeigt die Meldung über importResultText', metersSrc.includes('<div>${importResultText(res)}</div>'));
}

// ── v3.15.1 (#141) — die Vorschau des CSV-Imports nennt je Zeile die Wirkung, die der Import hat ─────────────────
// Erfundener Stromzähler mit Tausch am 10.04.2025 (Endstand 2.300). Die Datei bringt am 01.04. „früh“ 2.240 und „spät“ 2.255
// (gespeichert), am Tauschtag den Endstand 2.300,4 (gespeichert 2.300) und den Anfangsstand 4 des neuen Geräts.
console.log('CSV-Import je Zähler: Vorschau mit zwei Zeilen am selben Tag (v3.15.1)');
{
  const M = await import(`${JS}/views/meters.js`);
  const meter = { id: 'm1', name: 'Zähler', devices: [{ id: 'a', installed_on: '2025-01-01', initial_counter: 1000, removed_on: '2025-04-10', final_counter: 2300 },
    { id: 'b', installed_on: '2025-04-10', initial_counter: 4, removed_on: null }] };
  const existing = [{ id: 'r1', date: '2025-04-01', counter: 2255, meter_id: 'm1', device_id: 'a' }, { id: 'r2', date: '2025-04-10', counter: 2300, meter_id: 'm1', device_id: 'a' }];
  const row = (date, counter, effect, replaces) => ({ date, counter, effect, replaces });
  const preview = { rows: [row('2025-04-01', 2240, 'superseded', null), row('2025-04-01', 2255, 'same', 'r1'),
    row('2025-04-10', 2300.4, 'overwrite', 'r2'), row('2025-04-10', 4, 'new', null)] };
  const items = M.previewRows(preview, existing);
  t('nur der getroffene Stand mit anderem Wert zählt als ersetzt', JSON.stringify(items.map(x => x.replaces?.id ?? null)) === '[null,null,"r2",null]',
    JSON.stringify(items.map(x => x.replaces?.id ?? null)));
  const el = frag(M.previewHtml({ key: 'strom', unit: 'kWh' }, meter, preview, existing));
  const sum = el.querySelector('.import-preview__summary').textContent;
  t('Summe: 4 gelesen = 1 neu + 1 ersetzt + 2 unverändert', sum.includes('Gelesen: 4 · neu: 1 · ersetzt vorhandene: 1 · unverändert: 2'), sum);
  const cells = [...el.querySelectorAll('tbody tr')].map(tr => [tr.cells[2].textContent, /Die letzte Zeile gilt/.test(tr.cells[3].textContent)]);
  t('Wirkung je Zeile; „Die letzte Zeile gilt“ nur am 01.04., nicht am Tauschtag',
    JSON.stringify(cells) === JSON.stringify([['unverändert', true], ['unverändert', true], ['ersetzt 2.300 kWh', false], ['neu', false]]), JSON.stringify(cells));
}

// ── v3.15.0 (F1052, #100, L4, L5) — Zählerdialog beim Balkonkraftwerk ───────────────────────────────────────────
console.log('Zählerdialog: Balkonkraftwerk (v3.15.0)');
{
  const M = await import(`${JS}/views/meters.js`);
  const plug = M.pvPlantTexts(true), plant = M.pvPlantTexts(false);
  t('mit Haken: „Balkonkraftwerk“ und „Anschaffungspreis (brutto)“, ohne wie bisher „PV-Anlage“ und „Investition (brutto)“',
    plug.title === 'Balkonkraftwerk' && plug.investment === 'Anschaffungspreis (brutto)' && plant.title === 'PV-Anlage'
    && plant.investment === 'Investition (brutto)' && plug.hint !== plant.hint, JSON.stringify([plug, plant]));
  // derselbe Abschnitt wie im Dialog: ab Erfahren; ein Zähler mit Haken zeigt ihn in jeder Stufe, die Speicherkapazität bleibt ab Erfahren
  const box = (checked) => frag(`<fieldset data-role="pv-plant" data-min-level="advanced"><legend data-role="pv-plant-title">${M.pvPlantTexts(checked).title}</legend>
    <input type="checkbox" name="plug_in" ${checked ? 'checked' : ''}><label data-role="pv-plant-investment">${M.pvPlantTexts(checked).investment}</label>
    <div data-min-level="advanced"><input name="battery_capacity_kwh"></div><p data-role="pv-plant-hint">${M.pvPlantTexts(checked).hint}</p></fieldset>`);
  const on = box(true);
  M.wirePvPlant(on, { plug_in: true });
  t('Balkonkraftwerk: Abschnitt für jede Stufe, Speicherkapazität weiter ab Erfahren', !on.querySelector('[data-role="pv-plant"]').hasAttribute('data-min-level')
    && on.querySelector('[name="battery_capacity_kwh"]').closest('[data-min-level]')?.getAttribute('data-min-level') === 'advanced');
  const off = box(false);
  M.wirePvPlant(off, { plug_in: false });
  t('ohne Haken: ab Erfahren wie bisher', off.querySelector('[data-role="pv-plant"]').getAttribute('data-min-level') === 'advanced');
  const cb = off.querySelector('[name="plug_in"]');
  cb.checked = true; cb.dispatchEvent(new window.Event('change'));
  t('Haken setzen wechselt die Bezeichnungen sofort', off.querySelector('[data-role="pv-plant-title"]').textContent === 'Balkonkraftwerk'
    && off.querySelector('[data-role="pv-plant-investment"]').textContent === 'Anschaffungspreis (brutto)');
  t('der Dialog nutzt die Bezeichnungen und den Abschnitt (Feld und Prüfung unverändert: investment_eur)',
    metersSrc.includes('wirePvPlant(modalEl, existing);') && metersSrc.includes("${pvPlantTexts(!!existing?.plug_in).investment}")
    && metersSrc.includes('name="investment_eur"') && metersSrc.includes("for (const k of ['investment_eur', 'battery_capacity_kwh'])"));
  t('im Dialog bleibt die Speicherkapazität ab Erfahren', metersSrc.includes('<div class="field field--s" data-min-level="advanced"><label for="mf-batcap">'));
  // L7, L8 — der Hinweis am Feld „Eigenverbrauch angenommen“ nennt Speicher und den rückwärts laufenden Zähler (100 %), in jeder Sprache
  const hints = ['de', 'en', 'es', 'fr', 'it', 'nl', 'pt'].map(l => [l, String(JSON.parse(readFileSync(resolve(ROOT, 'public', 'locales', `${l}.json`), 'utf8'))
    .settings?.field?.pv_assumed_self_consumption_pct?.hint || '')]);
  const bad = hints.filter(([, h]) => !/100\s?%/.test(h));
  t('Hinweis am Anteil: 100 % beim rückwärts laufenden Zähler, in jeder Sprache', bad.length === 0, bad.map(([l]) => l).join(', '));
  t('… und der Speicher (de)', /Speicher/.test(hints[0][1]) && /rückwärts/.test(hints[0][1]), hints[0][1]);
  t('?edit=<id> öffnet den Dialog des Zählers und nimmt `edit` aus der Adresse', metersSrc.includes("const editId = q?.get('edit');")
    && metersSrc.includes("[...container.querySelectorAll('[data-edit-meter]')].find(b => b.getAttribute('data-edit-meter') === editId)?.click();"));
}

console.log(`\n${pass} bestanden, ${fail} fehlgeschlagen`);
process.exit(fail ? 1 : 0);
