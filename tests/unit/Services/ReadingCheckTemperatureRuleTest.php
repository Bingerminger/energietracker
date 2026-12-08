<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ReadingCheckService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket N) — Die Rückfrage „Tippfehler?“ (ReadingCheckService::addDegreeDays) liest die Temperaturen nach
 * derselben Regel wie die Rechnung (Support\TemperatureRules::usable): Ein Tag mit unbrauchbarer Temperatur („warm“) fehlt
 * wie ein Tag ohne Eintrag und bekommt die Gradtage des Normals seines Monats, „12,5“ ist 12,5. Bis dahin las sie am Filter
 * vorbei: `(float)"warm"` war 0 °C, also 15 Gradtage, „12,5“ war 12.
 *
 * Handrechnung (Heizgrenze 15 °C, November 2025, an jedem Tag 5 °C, ohne Klimanormal):
 *   Normal des Novembers aus den eigenen Tagen: 29 brauchbare Tage × 10 = 290 Gradtage (der Monat zählt mit 29 von 30 Tagen)
 *   „warm“ am 10.11.: 29 × 10 + 290 ÷ 30 = 299,67 Gradtage, 9,99 je Tag; bis v3.13: 29 × 10 + 15 = 305, 10,17 je Tag
 */
#[CoversClass(ReadingCheckService::class)]
final class ReadingCheckTemperatureRuleTest extends ServiceTestCase
{
    private function hddPerDay(array $override): ?float
    {
        $temps = [];
        for ($t = strtotime('2025-10-01 12:00'); $t <= strtotime('2025-11-30 12:00'); $t += 86400) {
            $temps[date('Y-m-d', $t)] = ['avg' => 5.0, 'min' => 1.0, 'max' => 9.0];
        }
        foreach ($override as $d => $v) {
            if ($v === null) unset($temps[$d]); else $temps[$d] = $v;
        }
        $this->store->write('temperatures.json', $temps);
        $this->settings->set(['hdd_base_temp' => 15.0, 'weather_auto_fill' => false]);
        $m = $this->meters->list('gas')[0];
        $check = new ReadingCheckService($this->store, $this->meters, $this->readings, $this->consumption, $this->settings);
        $e = $check->expectationFor('gas', $m, '2025-11-01', '2025-12-01', null, '2025-12-02');
        return $e['hdd_per_day'];
    }

    public function testATemperatureAsTextCountsLikeAMissingDay(): void
    {
        $missing = $this->hddPerDay(['2025-11-10' => null]);
        self::assertEqualsWithDelta(9.99, $missing, 1e-9, 'Handrechnung: 299,67 ÷ 30');
        self::assertSame($missing, $this->hddPerDay(['2025-11-10' => ['avg' => 'warm', 'min' => 1.0, 'max' => 9.0]]), '„warm“ wie ein fehlender Tag');
        self::assertNotEqualsWithDelta(10.17, $missing, 0.005, 'bis v3.13: „warm“ als 0 °C');
    }

    public function testATemperatureWithACommaCountsWithItsValue(): void
    {
        // 11.11. mit 12,5 °C: 2,5 Gradtage (bis v3.13 als 12 °C: 3)
        $number = $this->hddPerDay(['2025-11-11' => ['avg' => 12.5, 'min' => 10.0, 'max' => 15.0]]);
        self::assertEqualsWithDelta(round((29 * 10 + 2.5) / 30, 2), $number, 1e-9);
        self::assertSame($number, $this->hddPerDay(['2025-11-11' => ['avg' => '12,5', 'min' => '10,0', 'max' => '15']]));
    }
}
