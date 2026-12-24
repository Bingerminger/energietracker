// =====================================================================
// v2.13.0 (Review UI-32) — Demo-Daten laden, von den Einstellungen und
// von der leeren Übersicht aus. Vor dem Import legt der Server immer eine
// Sicherung an; über Einstellungen → Daten führt sie zurück.
// =====================================================================
import { api } from '../api.js';
import { t } from './i18n.js';
import { confirmModal } from '../components/modal.js';
import { toastErr, toastAfterReload } from '../components/toast.js';
import { ACTION_ICONS } from './onboarding-map.js';   // v3.14.0 — dieselbe Grafik je Handlung wie im übrigen Einstieg
import { backupRef } from '../components/demo-leave.js';   // v3.15.0 (#119) — eine Sicherung mit Anlass und Zeitpunkt

/**
 * Lädt die Demo-Daten und startet die App neu (Seitenleiste, Sprache und
 * Zwischenspeicher passen dann zum neuen Stand).
 *
 * v3.14.0 (Onboarding O2) — `beforeImport`: läuft nach der Rückfrage und vor dem Einspielen. Der Einrichtungsassistent
 * speichert dort Sprache, Land und Stufe (der Server behält sie beim Einspielen); bricht jemand die Rückfrage ab, ist
 * nichts gespeichert (Bruchstelle 7: bis v3.13 standen die Einstellungen dann schon fest).
 *
 * @param {{beforeReload?: () => void, beforeImport?: () => Promise<void>|void, persona?: string|null}} [opts]
 *        v3.2.0 — Beispielhaushalt je Persona
 * @returns {Promise<boolean>} false, wenn abgebrochen oder nicht verfügbar
 */
export async function loadDemo({ beforeReload, beforeImport, persona = null } = {}) {
  const status = await api.demoStatus();
  if (!status.available) {
    toastErr(t('settings.backup.demoUnavailable'));
    return false;
  }
  if (!status.is_empty) {
    const ok = await confirmModal({
      title: t('settings.backup.demoConfirmTitle'),
      message: t('settings.backup.demoConfirmMsg'),
      confirmLabel: t('settings.backup.demoConfirmBtn'), danger: true,
      icons: { cancel: ACTION_ICONS.cancel, ok: ACTION_ICONS.demo },
      pulse: true,   // v3.14.0 — die nächste Aktion pulsiert beim Öffnen einmal
    });
    if (!ok) return false;
  }
  await beforeImport?.();
  const report = await api.importDemo(!status.is_empty, persona);
  // v3.15.0 (#119) — die Sicherung davor mit Anlass und Zeitpunkt (`backup`, wie „Daten und Sicherung“ sie listet), nicht
  // mit dem Dateinamen; ohne sie (älterer Server) die kurze Meldung
  beforeReload?.();
  toastAfterReload(report?.backup?.reason
    ? t('settings.backup.demoLoadedSnap', { snap: backupRef(report.backup) })
    : t('settings.backup.demoLoaded'));
  location.reload();
  return true;
}
