// =====================================================================
// v3.14.0 (Onboarding O3) — „Nutzer wissen immer, wo sie sind“: was app.js nach
// dem Start einhängt. Das Banner, solange der Haushalt ein Beispiel ist, und
// (v3.14.0, O7b) der Hauszustand oben in der Seitenleiste bzw. Kopfleiste
// (components/household-state.js; er ersetzt den Kopf-Hinweis „Einrichtung n von m“
// und das Kennzeichen am Logo). Ein Einstieg, damit app.js nur eine Zeile dafür braucht.
// =====================================================================
import { getSettings } from '../state.js';
import { mountDemoBanner } from './demo-banner.js';
import { mountHouseholdState } from './household-state.js';

let listening = false;

export async function mountOrientation() {
  const settings = await getSettings().catch(() => ({}));
  // v3.14.0 — die Leiste nennt Stände aus Home Assistant, die auf das eigene Haus warten (household_state.held)
  mountDemoBanner(settings?.demo_household || null, { held: settings?.household_state?.held || 0 });
  mountHouseholdState(settings && 'household_state' in settings ? settings : null);
  if (listening) return;
  listening = true;
  // Einstellungen neu geladen (etwa nach dem Einspielen): Banner folgt der Markierung
  window.addEventListener('et:settingschange', (ev) => {
    const s = ev.detail?.settings;
    if (s && 'demo_household' in s) mountDemoBanner(s.demo_household || null, { held: s.household_state?.held || 0 });
  });
  // v3.14.0 — Sprache gewechselt (Einstellungen, Einrichtungsassistent): die Leiste in der neuen Sprache
  window.addEventListener('et:languagechange', () => {
    getSettings().then(s => mountDemoBanner(s?.demo_household || null, { held: s?.household_state?.held || 0 })).catch(() => {});
  });
}
