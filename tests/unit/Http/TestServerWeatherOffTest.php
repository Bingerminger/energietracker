<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;
use Energietracker\Tests\Support\TestPorts;

/**
 * v3.14.0 (Paket E, E6) — Testserver fragen ab Werk nicht nach dem Wetter: HttpServerTestCase startet jeden Server mit
 * `ET_WEATHER=off`, auch wenn die Runde ohne die Variable läuft und der Test sie nicht nennt. Den Weg nach außen prüfen
 * Tests im eigenen Prozess mit einem Transport (WeatherSwitchTest, WeatherChunksTest).
 *
 * Erst die Umgebung des Servers, dann die Anfrage: Fehlt die Vorgabe, endet der Test vor dem ersten Abruf. Dazu zeigt der
 * Proxy des Servers auf einen Port, an dem nichts hört. Ein Abruf, der trotzdem losginge, scheitert dort und erreicht
 * Open-Meteo nicht.
 */
final class TestServerWeatherOffTest extends HttpServerTestCase
{
    public function testEveryTestServerStartsWithoutTheWeatherRequest(): void
    {
        $before = getenv('ET_WEATHER');
        putenv('ET_WEATHER');   // die Runde ohne die Variable
        try {
            $dead = 'http://127.0.0.1:' . TestPorts::free();
            $this->startServer(['language' => 'de'], ['https_proxy' => $dead, 'HTTPS_PROXY' => $dead, 'all_proxy' => $dead,
                                                      'ALL_PROXY' => $dead, 'no_proxy' => '', 'NO_PROXY' => '']);
        } finally {
            putenv($before === false ? 'ET_WEATHER' : "ET_WEATHER=$before");
        }
        self::assertSame('off', $this->serverEnv['ET_WEATHER'] ?? null, 'Vorgabe der Testserver: ET_WEATHER=off');

        $r = $this->request('GET', '/api/geocode?q=Musterstadt', ['X-ET-Language: de']);
        self::assertSame([403, 'errors.weather.off'], [$r['status'], json_decode($r['body'], true)['code'] ?? null], $r['body']);
        $r = $this->request('POST', '/api/temperatures/sync-open-meteo');
        self::assertSame(['skipped' => true, 'reason' => 'weather_off'], json_decode($r['body'], true)['data'] ?? null, $r['body']);
        self::assertFileDoesNotExist($this->dataDir . '/weather_sync.json', 'nichts geschrieben');
    }

    /** Ein Test, der die Variable selbst nennt, bekommt seinen Wert (die Vorgabe steht vor $env). */
    public function testATestCanSetTheVariableItself(): void
    {
        $this->startServer(['language' => 'de'], ['ET_WEATHER' => 'no']);
        self::assertSame('no', $this->serverEnv['ET_WEATHER'] ?? null);
        $r = $this->request('GET', '/api/geocode?q=Musterstadt');
        self::assertSame(403, $r['status'], '„no“ sperrt wie „off“: ' . $r['body']);
    }
}
