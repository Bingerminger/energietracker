// =====================================================================
// v3.7.0 (Paket betrieb) — überwachter Ordner `posteingang/` im
// Datenverzeichnis: Die App liest ihn beim Start und beim Öffnen des
// Posteingangs ein (`POST /api/inbox/folder`, nur Verwalter; ohne Anmeldung
// ist jeder einer). Einen eigenen Zeitplan hat sie nicht.
// =====================================================================

import { api } from '../api.js';
import { tp } from './i18n.js';
import { toastOk, toastWarn } from '../components/toast.js';
import { sessionRole, inboxShown } from './levels.js';
import { getSettings } from '../state.js';   // v3.15.0 (#104) — `inbox_hidden`, auch wenn der Zwischenspeicher gerade leer ist
import { DEMO } from './demo-mode.js';

/**
 * Ordner einlesen; meldet, was kam und was abgelehnt wurde. Nie ein Fehler,
 * der die Seite aufhält.
 * @returns {Promise<object|null>} Ergebnis des Servers oder null
 */
export async function scanFolder({ quiet = false } = {}) {
  if (DEMO || sessionRole() !== 'admin') return null;
  let r;
  try { r = await api.inboxFolderScan(); } catch { return null; }
  const n = r?.imported?.length || 0;
  // v3.15.0 (#104, W2-92) — Posteingang ausgeblendet: der Ordner arbeitet weiter (die Daten bleiben), aber ohne Meldung
  const shown = inboxShown(await getSettings().catch(() => null) || undefined);
  if (n && shown) toastOk(tp('inbox.folder.imported', n, { dir: r.dir }));
  if (r?.failed?.length && !quiet && shown) toastWarn(tp('inbox.folder.failed', r.failed.length, { dir: `${r.dir}/fehler` }));
  if (n) window.dispatchEvent(new CustomEvent('et:badges-refresh'));
  return r;
}
