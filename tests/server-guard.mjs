// =====================================================================
// v3.15.0 (N1033) — Testserver einer Node-Suite enden mit der Suite.
//
// Bis v3.14.0 beendeten die Suiten ihren `php -S` nur am regulären Ende (`proc.kill()`). Brach eine Suite vorher ab
// (Ausnahme, `process.exit`, Strg+C, SIGTERM eines Läufers), lief der Server weiter: Am Mac standen einmal sieben
// davon zwei Tage lang. Wer einen Server startet, meldet ihn mit `guardServer(proc)` an; endet der Node-Prozess
// (normal, mit Ausnahme, `process.exit` oder per SIGINT/SIGTERM/SIGHUP), bekommt jeder noch laufende Server SIGTERM.
// Gegen SIGKILL hilft nichts. `ServerWatchTest` (PHPUnit) hält fest, dass jede Suite mit eigenem Server es tut.
// =====================================================================

const laufend = new Set();
let scharf = false;

function aufraeumen() {
  for (const p of laufend) {
    try { p.kill('SIGTERM'); } catch { /* schon weg */ }
  }
  laufend.clear();
}

/** @template T @param {T} proc Ergebnis von spawn() @returns {T} */
export function guardServer(proc) {
  laufend.add(proc);
  proc.once('exit', () => laufend.delete(proc));
  if (!scharf) {
    scharf = true;
    process.once('exit', aufraeumen);
    for (const sig of ['SIGINT', 'SIGTERM', 'SIGHUP']) {
      // danach endet der Prozess am selben Signal wie ohne die Wache
      process.once(sig, () => { aufraeumen(); process.kill(process.pid, sig); });
    }
  }
  return proc;
}
