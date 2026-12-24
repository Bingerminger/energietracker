// =====================================================================
// v3.15.0 (W2b, E59) — bis v3.15.0 die reinen Funktionen des Einstiegs „Was überlegst du?“ der Werkstatt. Der Einstieg ist
// mit v3.15.0 entfallen (K3b, E91); die Haushaltsrechnung bleibt am Server (POST /api/forecast/scenario/household) und als
// KI-Werkzeug (run_house_scenario). Hier bleibt:
//
//   latestOnly()   nur die zuletzt gestartete Rechnung zählt (Werkstatt in drei Stufen, „Wie sicher ist das?“)
// =====================================================================

/**
 * Nur der zuletzt gestartete Lauf zählt: Ältere Antworten (und Fehler) kommen als `stale` zurück.
 * @returns {{run: (job: () => Promise<any>) => Promise<{stale: boolean, value?: any, error?: Error}>, cancel: () => void}}
 */
export function latestOnly() {
  let seq = 0;
  return {
    async run(job) {
      const my = ++seq;
      try {
        const value = await job();
        return my === seq ? { stale: false, value } : { stale: true };
      } catch (error) {
        return my === seq ? { stale: false, error } : { stale: true };
      }
    },
    cancel() { seq++; },
  };
}
