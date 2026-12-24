<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupService;
use Energietracker\Services\PvSummaryService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.15.0 (F1052, #100) — Balkonkraftwerk als eigener Fall: `GET /api/pv-summary` nennt den Fall (`plug_in`, nur dann,
 * additiv) mit dem Zähler für „Anschaffungspreis eintragen“; die Zahlen bleiben die der PV (`payback`, `yearly`). Ohne
 * Einspeisezähler kein Hinweis auf die Einspeisevergütung bei negativen Preisen. Anschaffungspreis und Inbetriebnahme
 * gehen mit dem Zähler durch die Sicherung.
 */
#[CoversClass(PvSummaryService::class)]
#[CoversClass(BackupService::class)]
final class PlugInCaseTest extends ServiceTestCase
{
    /** Monatsstände ab $from (wie HeatPumpAndPvTest). */
    private function monthly(string $u, string $meterId, string $from, int $months, float $perMonth): void
    {
        $dev = $this->meters->get($u, $meterId)['devices'][0]['id'];
        $all = array_values(array_filter((array)$this->store->read("$u/readings.json", []), fn($r) => ($r['meter_id'] ?? null) !== $meterId));
        for ($i = 0; $i <= $months; $i++) {
            $all[] = ['id' => "r_{$meterId}_$i", 'meter_id' => $meterId, 'device_id' => $dev, 'date' => date('Y-m-d', (int)strtotime("$from +$i months")),
                      'counter' => $i * $perMonth, 'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
        }
        $this->store->write("$u/readings.json", $all);
    }

    private function pv(): array
    {
        return (new PvSummaryService($this->consumption, $this->settings))->compute();
    }

    /** Balkonkraftwerk ohne Einspeisezähler, Inbetriebnahme nach dem 25.02.2025, ein Jahr Erzeugung und Bezug. */
    private function balcony(array $extra = []): array
    {
        $this->store->write('pv_einspeisung/meters.json', []);
        $gen = $this->meters->create('pv_erzeugung', ['name' => 'Balkon', 'installed_on' => '2025-01-01', 'plug_in' => true,
            'commissioned_on' => '2025-04-01'] + $extra);
        $this->monthly('pv_erzeugung', (string)$gen['id'], '2025-04-01', 12, 50);
        $this->monthly('strom', (string)$this->meters->defaultId('strom'), '2025-04-01', 12, 150);
        $this->contracts->create('strom', ['meter_id' => (string)$this->meters->defaultId('strom'), 'provider' => 'Netz', 'start' => '2025-01-01',
            'working_prices' => [['from' => '2025-01-01', 'ct_per_kwh' => 30.0]]]);
        return $gen;
    }

    public function testTheCaseIsNamedWithTheMeterWhereThePriceIsMissing(): void
    {
        $gen = $this->balcony();
        $out = $this->pv();
        self::assertSame(['meter_id' => (string)$gen['id'], 'investment_missing' => true], $out['plug_in']);
        self::assertNull($out['payback']);
        self::assertNull($out['self_consumption_assumed_pct'], 'ohne Anteil keine Annahme');
        // mit Anteil und Anschaffungspreis: die Amortisation wie bei jeder PV, der Fall bleibt genannt
        $this->settings->set(['pv_assumed_self_consumption_pct' => 60]);
        $this->meters->update('pv_erzeugung', (string)$gen['id'], ['investment_eur' => '500']);
        $out = $this->pv();
        self::assertSame(['meter_id' => (string)$gen['id'], 'investment_missing' => false], $out['plug_in']);
        self::assertSame(500.0, $out['payback']['investment_eur']);
        self::assertSame(60.0, $out['self_consumption_assumed_pct']);
        // von Hand: 12 Monate × 50 kWh × 60 % × 30 ct = 108 €; 500 € / 108 € je Jahr = 4,6 Jahre
        self::assertSame(108.0, $out['payback']['benefit_to_date_eur']);
        self::assertSame(4.6, $out['payback']['years_to_break_even']);
    }

    public function testTheLinkGoesToTheActivePlugInMeterWithoutPrice(): void
    {
        $this->balcony(['investment_eur' => '400']);
        $second = $this->meters->create('pv_erzeugung', ['name' => 'Zweites Gerät', 'installed_on' => '2025-06-01', 'plug_in' => true]);
        self::assertSame((string)$second['id'], $this->pv()['plug_in']['meter_id'], 'das Gerät ohne Preis');
        self::assertFalse($this->pv()['plug_in']['investment_missing'], 'die Amortisation rechnet mit dem Preis, der da ist');
    }

    public function testWithAFeedInMeterItIsAnOrdinaryPlantAndTheHintStays(): void
    {
        $this->balcony(['investment_eur' => '600']);
        self::assertSame([], $this->pv()['hints'], 'Balkonkraftwerk ohne Einspeisezähler: keine Vergütung, kein Hinweis');
        $this->meters->create('pv_einspeisung', ['name' => 'Einspeisung', 'installed_on' => '2025-04-01']);
        $out = $this->pv();
        self::assertArrayNotHasKey('plug_in', $out, 'mit Einspeisezähler gemessen, kein eigener Fall');
        self::assertSame(['negative_prices'], $out['hints'], 'Inbetriebnahme nach dem 25.02.2025 mit Einspeisung');
    }

    public function testWithoutPlugInTheAnswerHasNoNewField(): void
    {
        $gen = $this->meters->create('pv_erzeugung', ['name' => 'Dach', 'installed_on' => '2025-01-01']);
        $this->monthly('pv_erzeugung', (string)$gen['id'], '2025-04-01', 3, 300);
        self::assertArrayNotHasKey('plug_in', $this->pv());
    }

    public function testPriceAndCommissioningSurviveTheBackup(): void
    {
        $gen = $this->balcony(['investment_eur' => '480.5', 'battery_capacity_kwh' => 1.6]);
        $backups = new BackupService($this->store, $this->i18n);
        $payload = json_decode((string)json_encode($backups->export(false)), true);
        $this->meters->update('pv_erzeugung', (string)$gen['id'], ['investment_eur' => null, 'commissioned_on' => null, 'plug_in' => false]);
        self::assertNull($this->meters->get('pv_erzeugung', (string)$gen['id'])['investment_eur'] ?? null);
        $backups->import($payload);
        $back = $this->meters->get('pv_erzeugung', (string)$gen['id']);
        self::assertSame([480.5, '2025-04-01', true], [$back['investment_eur'], $back['commissioned_on'], $back['plug_in']]);
        self::assertSame(['meter_id' => (string)$gen['id'], 'investment_missing' => false], $this->pv()['plug_in']);
    }
}
