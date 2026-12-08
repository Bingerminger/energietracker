// =====================================================================
// v3.14.0 (Paket C4a) — „Nächster Versuch um …“, nachdem Open-Meteo zu viele Anfragen gemeldet hat (HTTP 429).
// Eine Stelle für die Seite Wetterdaten (Knopf und Hinweis) und die Zeile „Wetter“ unter Verbindungen (W2-18): beide
// zeigen denselben Text. Entschieden an `rate_limited` aus GET /api/temperatures/sync-status, nie am Meldungstext.
// =====================================================================

import { intlLocale } from './format.js';
import { t } from './i18n.js';

/**
 * „Nächster Versuch um 14:00“ (am anderen Tag mit Datum): die Zeit von `retry_at` in der Zeitzone der Installation
 * (Einstellung `timezone`), nicht des Browsers. Leer ohne lesbare Zeit.
 */
export function retryLabel(iso, timeZone) {
  const at = new Date(String(iso || ''));
  if (Number.isNaN(at.getTime())) return '';
  const fmtIn = (opts) => {
    try { return new Intl.DateTimeFormat(intlLocale(), timeZone ? { ...opts, timeZone } : opts); }
    catch { return new Intl.DateTimeFormat(intlLocale(), opts); }   // unbekannte Zeitzone: die des Browsers
  };
  const day = fmtIn({ day: '2-digit', month: '2-digit', year: 'numeric' });
  const time = fmtIn({ hour: '2-digit', minute: '2-digit' }).format(at);
  return day.format(at) === day.format(new Date())
    ? t('temperatures.retryAt', { time })
    : t('temperatures.retryAtDay', { date: day.format(at), time });
}

/**
 * Der nächste Versuch aus dem Stand des Abgleichs (`{rate_limited, retry_at}`), leer, solange nichts nach einem 429
 * wartet. Nach einem anderen Fehler wartet nur der automatische Abgleich; dann bleibt es leer.
 */
export function waitingLabel(state, timeZone) {
  return state?.rate_limited && state.retry_at ? retryLabel(state.retry_at, timeZone) : '';
}
