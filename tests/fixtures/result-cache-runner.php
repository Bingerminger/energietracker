<?php
// v3.14.0 (N1006, Paket B1) — eine Anfrage in einem eigenen Prozess, wie im Betrieb: App mit dem Cache an der echten Uhr,
// forMeter() eines Zählers an einem festen Stichtag. Für ResultCacheProcessTest (zwei Prozesse, ein fremder Schreiber).
// Aufruf: php result-cache-runner.php <datenordner> <art> <zähler-id>
// Ausgabe (eine Zeile JSON): Summe der Monatswerte, Prüfsumme der Zeilen, Treffer/Rechnungen des Caches.
declare(strict_types=1);
[, $dir, $utility, $meterId] = $argv;
require dirname(__DIR__, 2) . '/src/bootstrap.php';
$app = new \Energietracker\App($dir);
// die Uhr der Dateien: Im Betrieb ist sie die Uhr von PHP. Unter einer verstellten Uhr (tools/zeitreise.sh, libfaketime
// ohne stat) lägen sonst alle Dateien weit zurück, und die Probe „dieselbe Sekunde“ prüfte nichts
$probe = tempnam(sys_get_temp_dir(), 'et-uhr-');
$offset = (float)filemtime($probe) - time();
unlink($probe);
if (abs($offset) > 1 && $app->results !== null) {
    $app->results = new \Energietracker\Storage\ResultCache($app->store, dirname(__DIR__, 2), static fn(): float => microtime(true) + $offset);
    $app->consumption->attachResultCache($app->results);
}
$meter = $app->meters->target($utility, $meterId);
$rows = $meter === null ? [] : $app->consumption->forMeter($utility, $meter, null, '2026-06-15');
echo json_encode([
    'kwh'   => round(array_sum(array_map(fn($r) => (float)($r['kwh'] ?? 0), $rows)), 3),
    'rows'  => md5(json_encode($rows, JSON_PRESERVE_ZERO_FRACTION)),
    'stats' => $app->results?->stats(),
]), "\n";
