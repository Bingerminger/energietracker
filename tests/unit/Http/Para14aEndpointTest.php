<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.15.0 (B3, E54) — GET /api/para14a über HTTP (Verdrahtung in bootstrap.php): ohne Gerät keine Karte, mit einem
 * Wärmepumpenzähler Vorbelegung und Rechnung, Eingaben als Parameter, ungültige mit 400 und stabilem Code. Unabhängig vom
 * heutigen Tag: gerechnet wird im laufenden Jahr der App (appYear) am eigenen Zählpunkt (Umlagen heben sich dort auf), Beispiel 2 der
 * Handrechnung (DePara14aTest): 0,6 × 9,52 ct × 4.500 kWh − 151,40 € = 105,64 €.
 */
final class Para14aEndpointTest extends HttpServerTestCase
{
    public function testTheCardFromPrefillToCalculation(): void
    {
        $this->startServer();
        self::assertSame(['supported' => false, 'reason' => 'no_device', 'devices' => []], $this->json('GET', '/api/para14a'), $this->serverLogTail());
        $wp = $this->json('POST', '/api/utility/strom/meters', ['name' => 'Wärmepumpe', 'role' => 'heat_pump',
            'devices' => [['serial' => 'S-WP', 'installed_on' => '2024-01-01', 'initial_counter' => 0]]]);
        self::assertIsArray($wp, $this->serverLogTail());
        $year = $this->appYear();   // v3.15.0 (zr) — das Jahr des Servers: am 01.01. vor 01:00 im Testprozess (UTC) noch das alte
        $q = http_build_query(['device_id' => $wp['id'], 'year' => $year, 'ap_ct' => '9,52', 'kwh' => 4500, 'own_point' => 1]);
        $r = $this->json('GET', "/api/para14a?$q");
        self::assertSame([true, $year, (string)$wp['id']], [$r['supported'] ?? null, $r['year'] ?? null, $r['device_id'] ?? null], $this->serverLogTail());
        self::assertSame(['ok', 151.4, 105.64, 2651], [$r['result']['status'], $r['result']['module1_eur'], $r['result']['advantage_eur'],
            $r['result']['break_even_kwh']]);
        // v3.15.1 (#149) — Modul 3 darf als einziges unter 0 liegen: 151,40 − 70,08 = 81,32 €, Vorteil 175,72 €, ohne Modul 3 wie oben
        $r = $this->json('GET', "/api/para14a?$q&module3_eur=-70,08");
        self::assertSame([-70.08, 81.32, 175.72, ['module1_total_eur' => 151.4, 'advantage_eur' => 105.64, 'break_even_kwh' => 2651]],
            [$r['result']['module3_eur'] ?? null, $r['result']['module1_total_eur'] ?? null, $r['result']['advantage_eur'] ?? null, $r['result']['without_module3'] ?? null], $this->serverLogTail());
        $bad = $this->request('GET', '/api/para14a?kwh=-1');
        $err = json_decode($bad['body'], true);
        self::assertSame([400, 'errors.para14a.valueInvalid'], [$bad['status'], $err['code'] ?? null]);
    }

    /**
     * v3.15.0 (W4, Punkt 6) — die Naht ist in bootstrap.php verdrahtet: Wärmepumpe in der Einrichtung, Heizung mit Strom, kein
     * eigener Zähler. Der Hausanschluss mit Ablesungen an jedem Monatsersten des letzten vollen Jahres (wie
     * WorkshopPara14aEstimateTest): Grundlast 10 kWh je Tag, Wärmepumpe geschätzt 2.900 kWh (1.770 bis 2.900).
     */
    public function testTheEstimateOfAHeatPumpWithoutItsOwnMeter(): void
    {
        $this->startServer();
        $this->json('PATCH', '/api/settings', ['active_utilities' => ['strom'], 'waerme_energietraeger' => 'strom', 'setup_equipment' => ['heat_pump']]);
        $m = $this->json('POST', '/api/utility/strom/meters', ['name' => 'Hausanschluss', 'role' => 'household',
            'devices' => [['serial' => 'S-HAUS', 'installed_on' => '2020-01-01', 'initial_counter' => 0]]]);
        self::assertIsArray($m, $this->serverLogTail());
        $y = $this->appYear() - 1; $c = 1000.0;
        foreach ([900, 800, 700, 500, 350, 300, 310, 310, 330, 500, 700, 850, 0] as $i => $q) {
            $date = $i < 12 ? sprintf('%04d-%02d-01', $y, $i + 1) : sprintf('%04d-01-01', $y + 1);
            $this->json('POST', '/api/utility/strom/readings', ['meter_id' => $m['id'], 'date' => $date, 'counter' => $c]);
            $c += $q;
        }
        $r = $this->json('GET', '/api/para14a');
        self::assertSame([true, 'estimate:' . $m['id'], true], [$r['supported'] ?? null, $r['devices'][0]['id'] ?? null, $r['devices'][0]['estimated'] ?? null], $this->serverLogTail());
        // JSON: ganze Zahlen ohne Nachkomma
        self::assertSame(['value' => 2900, 'low' => 1770, 'high' => 2900, 'year' => $y, 'basis' => 'estimate'], $r['prefill']['kwh']);
    }
}
