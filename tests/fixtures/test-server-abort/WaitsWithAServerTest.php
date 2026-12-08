<?php
declare(strict_types=1);

namespace Energietracker\Tests\Fixtures\TestServerAbort;

use Energietracker\Tests\Support\HttpServerTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * v3.14.0 — Vorlage für tests/unit/Support/HttpServerLifecycleTest.php, nicht Teil der Runde (liegt außerhalb von
 * tests/unit). Läuft dort in einem eigenen PHPUnit-Prozess: startet einen Testserver, nennt dessen Prozessnummer und
 * Datenordner in der Datei aus `ET_TEST_SERVER_NOTE` und wartet, bis der Lauf von außen abgebrochen wird.
 */
#[CoversNothing]
final class WaitsWithAServerTest extends HttpServerTestCase
{
    public function testStartsAServerAndWaitsForTheAbort(): void
    {
        $this->startServer();
        file_put_contents((string)getenv('ET_TEST_SERVER_NOTE'), $this->serverPid() . "\n" . $this->dataDir);
        for ($i = 0; $i < 600; $i++) usleep(100_000);
        self::fail('niemand hat den Lauf abgebrochen');
    }
}
