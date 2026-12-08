<?php
declare(strict_types=1);

namespace Energietracker\Tests\Http;

use Energietracker\Tests\Support\HttpServerTestCase;

/**
 * v3.14.0 — Der Wärmemengenzähler einer Wärmepumpe (Rolle `heat_pump_output`) rechnet kein CO₂: Die Wärme kommt aus dem
 * Strom der Wärmepumpe, dessen CO₂ schon am Stromzähler steht (wie bei den Summen, Lektion 88). Bis v3.14.0 rechnete er mit
 * „Heizwärme kommt aus: Strom“ (der Einrichtungsassistent trägt das bei „Wärmepumpe“ ein) Wärme × Strom-Faktor, rund das
 * Dreifache des Stroms, den die Wärmepumpe dafür brauchte.
 *
 * Handrechnung am Beispielhaushalt „Eigenheim mit Wärmepumpe und PV“: Jeder Monat des Wärmemengenzählers 0 kg bei
 * Wärme > 0; jeder Monat jedes Stromzählers kWh × Strom-Faktor des Jahres ÷ 1000 (gerundet auf 0,1 kg), wie ohne die
 * Einstellung. Ein Heizwärme-Zähler mit Rolle „Verbrauch“ rechnet weiter mit dem Energieträger (Beispiel „Zur Miete“).
 */
final class HeatPumpOutputCo2Test extends HttpServerTestCase
{
    private function post(string $path, mixed $payload): array
    {
        return $this->request('POST', $path, ['Content-Type: application/json', "Origin: {$this->base}"], json_encode($payload));
    }

    private function patch(array $payload): void
    {
        $r = $this->request('PATCH', '/api/settings', ['Content-Type: application/json', "Origin: {$this->base}"], json_encode($payload));
        self::assertSame(200, $r['status'], $r['body']);
    }

    /**
     * Strom-Faktor eines Jahres wie in der Einstellungsreferenz (`co2_strom_years`): der Wert des Jahres, sonst des letzten
     * Jahres davor; vor dem ersten Jahr „CO₂ Strom“ (`co2_strom`).
     */
    private static function strom(array $s, int $year): float
    {
        $years = array_filter((array)$s['co2_strom_years'], fn($v, $y) => (int)$y <= $year, ARRAY_FILTER_USE_BOTH);
        if ($years === []) return (float)$s['co2_strom'];
        ksort($years);
        return (float)end($years);
    }

    public function testTheHeatMeterOfTheHeatPumpHasNoCo2AndElectricityKeepsItsOwn(): void
    {
        $this->startServer(['language' => 'de'], ['ET_WEATHER' => 'off', 'ET_CACHE' => 'off']);
        $imp = $this->post('/api/demo/import', ['force' => true, 'persona' => 'eigenheim-modern']);
        self::assertSame(200, $imp['status'], $imp['body']);
        // wie nach dem Assistenten mit „Wärmepumpe“
        $this->patch(['waerme_energietraeger' => 'strom']);
        $s = (array)$this->json('GET', '/api/settings');

        $heat = (array)$this->json('GET', '/api/utility/waerme/consumption');
        $hp = array_values(array_filter($heat['meters'], fn($e) => ($e['meter']['role'] ?? null) === 'heat_pump_output'));
        self::assertCount(1, $hp, 'der Wärmemengenzähler der Wärmepumpe');
        $withHeat = 0;
        foreach ($hp[0]['monthly'] as $m) {
            if ((float)$m['kwh'] > 0) $withHeat++;
            self::assertEquals(0.0, (float)$m['co2_kg'], "{$m['ym']}: Wärme {$m['kwh']} kWh ohne eigenes CO₂");
        }
        self::assertGreaterThan(24, $withHeat, 'Monate mit Wärme');
        // die Summe der Heizwärme kennt den Zähler weiter nicht (Rolle außerhalb der Summen)
        self::assertSame([], array_values(array_filter($heat['monthly_total'], fn($m) => (float)($m['co2_kg'] ?? 0) != 0.0)));

        // Strom: jeder Zähler, jeder Monat kWh × Faktor des Jahres
        $power = (array)$this->json('GET', '/api/utility/strom/consumption');
        $checked = 0;
        foreach ($power['meters'] as $e) {
            foreach ($e['monthly'] as $m) {
                $want = round((float)$m['kwh'] * self::strom($s, (int)substr($m['ym'], 0, 4)) / 1000.0, 1);
                self::assertEqualsWithDelta($want, (float)$m['co2_kg'], 0.051, "{$e['meter']['name']} {$m['ym']}");
                $checked++;
            }
        }
        self::assertGreaterThan(100, $checked);
        // ein Monat ausgeschrieben: Januar 2025 des Stroms der Wärmepumpe, Faktor 2025 laut Umweltbundesamt 344 g/kWh
        $wp = array_values(array_filter($power['meters'], fn($e) => ($e['meter']['role'] ?? null) === 'heat_pump'))[0];
        $jan = array_values(array_filter($wp['monthly'], fn($m) => $m['ym'] === '2025-01'))[0];
        self::assertSame(344.0, self::strom($s, 2025));
        self::assertEqualsWithDelta(round((float)$jan['kwh'] * 0.344, 1), (float)$jan['co2_kg'], 0.051);
    }

    public function testAHeatMeterThatMeasuresConsumptionKeepsTheCo2OfTheSource(): void
    {
        $this->startServer(['language' => 'de'], ['ET_WEATHER' => 'off', 'ET_CACHE' => 'off']);
        $imp = $this->post('/api/demo/import', ['force' => true, 'persona' => 'mieterin']);
        self::assertSame(200, $imp['status'], $imp['body']);
        $this->patch(['waerme_energietraeger' => 'strom']);
        $s = (array)$this->json('GET', '/api/settings');
        $heat = (array)$this->json('GET', '/api/utility/waerme/consumption');
        $n = 0;
        foreach ($heat['meters'] as $e) {
            self::assertNotSame('heat_pump_output', $e['meter']['role'] ?? null);
            foreach ($e['monthly'] as $m) {
                $want = round((float)$m['kwh'] * self::strom($s, (int)substr($m['ym'], 0, 4)) / 1000.0, 1);
                self::assertEqualsWithDelta($want, (float)$m['co2_kg'], 0.051, "{$e['meter']['name']} {$m['ym']}");
                if ((float)$m['co2_kg'] > 0) $n++;
            }
        }
        self::assertGreaterThan(12, $n, 'Monate mit CO₂ aus der Heizwärme');
    }
}
