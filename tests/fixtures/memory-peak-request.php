<?php
declare(strict_types=1);

/**
 * v3.14.0 (Paket B1, Bau-7) — eine Anfrage, die am Speicher scheitert, für MemoryPeakEndpointTest (über `php -S` mit
 * kleiner Grenze). Die App legt sich an wie in jeder Anfrage (dabei meldet sie die Messung der Spitze an), dann:
 *
 *   ?mode=oom    Speicher belegen, bis PHP abbricht (Allowed memory size … exhausted, Fehler 500)
 *   ?mode=small  eine kleine Antwort
 */
require dirname(__DIR__, 2) . '/src/bootstrap.php';

$app = new \Energietracker\App((string)getenv('ET_DATA_DIR'));
if (($_GET['mode'] ?? '') === 'oom') {
    $keep = [];
    while (true) $keep[] = str_repeat('x', 1 << 20);
}
header('Content-Type: text/plain');
echo 'ok';
