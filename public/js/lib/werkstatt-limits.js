// =====================================================================
// v3.15.0 (W5, Lead F5) — Grenzen der Regler der Werkstatt in drei Stufen: eine Quelle für die Seite und den Server.
//
// Die Seite baut ihre Regler daraus (lib/werkstatt.js LEVERS, views/werkstatt.js). Der Server liest denselben Block
// (WorkshopLimits): Ein Vorschlag der KI (`propose_workshop_scenario`) bleibt in den Grenzen der Regler, damit jede
// Zahl nach „Übernehmen“ auf der Seite stehen kann. Zwischen den beiden Markern steht nur JSON (doppelte
// Anführungszeichen, keine Kommentare, kein Komma am Ende); WorkshopLimitsTest prüft das.
//
//   levers.<key>  Stufe 2: Regler je Hebel (min, max, step) und der Vorschlag beim Start der Seite (start)
//   pv_kwp, battery_kwh, budget_eur  Stufe 3: Regler „Selbst daran drehen“ und Budget
//   own_eur       Stufe 3: eigener Anteil bei „beides“ (bis zum Budget, Schritt)
//   loan_years    Laufzeit des Kredits (Feld unter „Preise und Werte“)
// =====================================================================

export const LIMITS = /* json:start */{
  "levers": {
    "room": { "min": 0, "max": 3, "step": 0.5, "start": 1 },
    "hot_water": { "min": 0, "max": 30, "step": 5, "start": 10 },
    "standby": { "min": 0, "max": 100, "step": 10, "start": 30 },
    "dryer": { "min": 0, "max": 7, "step": 1, "start": 2 },
    "water": { "min": 0, "max": 30, "step": 5, "start": 10 }
  },
  "pv_kwp": { "min": 0, "max": 15, "step": 1 },
  "battery_kwh": { "min": 0, "max": 15, "step": 1 },
  "budget_eur": { "min": 1000, "max": 80000, "step": 1000 },
  "own_eur": { "min": 0, "step": 500 },
  "loan_years": { "min": 1, "max": 30, "step": 1 }
}/* json:end */;
