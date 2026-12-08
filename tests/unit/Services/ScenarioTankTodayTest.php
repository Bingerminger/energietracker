<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BillingPeriodService;
use Energietracker\Services\BillService;
use Energietracker\Services\DeliveryService;
use Energietracker\Services\ForecastService;
use Energietracker\Services\ScenarioDelivery;
use Energietracker\Services\ScenarioService;
use Energietracker\Services\TariffSwitchService;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 (Paket B2) — Die Werkstatt liest den Tank aus den Spalten des Tankbuchs (tankSeries), nicht mehr aus einer
 * Zeile je Tag (tankModel). Die Werte bleiben dieselben: der letzte Tag, sein Bestand, ob er geschätzt ist, und der
 * mittlere Tagesverbrauch des laufenden Monats, wie aus den Tageszeilen gerechnet (`draw` auf sechs Stellen,
 * aufsteigend summiert). Bis v3.13 baute die Werkstatt dafür die Zeilen aller Tage seit dem Start des Tanks.
 *
 * Erfundener Tank wie in TankSeriesTest: Heizöl, 3.000 L, ab 01.01.2020 mit 1.500 L; am 1. Juli jedes Jahres „bis
 * voll“, je Quartal ein Peilstand.
 */
#[CoversClass(ScenarioDelivery::class)]
#[CoversClass(ScenarioService::class)]
final class ScenarioTankTodayTest extends ServiceTestCase
{
    private const TODAY = '2025-06-30';

    private DeliveryService $deliveries;
    private string $tankId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->deliveries = new DeliveryService($this->store, $this->meters, $this->i18n);
        $temps = [];
        for ($t = strtotime('2020-01-01 12:00'); $t <= strtotime('2026-06-30 12:00'); $t += 86400) {
            $avg = round(9.0 - 10.0 * cos(2 * M_PI * ((int)date('z', $t) - 15) / 365.25), 1);
            $temps[date('Y-m-d', $t)] = ['avg' => $avg, 'min' => $avg - 3, 'max' => $avg + 3, 'source' => 'csv'];
        }
        $this->store->write('temperatures.json', $temps);
        $levels = [];
        foreach (range(2020, 2025) as $y) foreach (['01-15', '04-15', '10-15'] as $md) {
            if ("$y-$md" < self::TODAY && "$y-$md" > '2020-01-01') $levels[] = ['date' => "$y-$md", 'level' => $md === '01-15' ? 1800.0 : ($md === '04-15' ? 1100.0 : 2600.0)];
        }
        $tank = $this->meters->create('heizoel', ['name' => 'Tank', 'capacity' => 3000.0, 'initial_stock' => 1500.0, 'installed_on' => '2020-01-01']);
        $this->tankId = (string)$tank['id'];
        $all = $this->store->read('heizoel/meters.json', []);
        foreach ($all as &$row) if (($row['id'] ?? '') === $this->tankId) $row['tank_levels'] = $levels;
        unset($row);
        $this->store->write('heizoel/meters.json', $all);
        foreach (range(2020, 2024) as $y) {
            $this->deliveries->create('heizoel', ['meter_id' => $this->tankId, 'date' => "$y-07-01", 'quantity' => 1700.0,
                'unit_price_cents' => 80.0 + 5 * ($y - 2020), 'fill_to_full' => true]);
        }
        $this->settings->set(['active_utilities' => ['heizoel']]);
    }

    private function meter(): array
    {
        return $this->meters->get('heizoel', $this->tankId);
    }

    /**
     * Das Orakel ist die Rechnung der Werkstatt bis v3.13 über die Tageszeilen: letzter Schlüssel, sein Bestand und
     * Merker, der Mittelwert der Tagesverbräuche des Monats dieses Tages.
     *
     * @return array{as_of:string, stock:float, estimated:bool, rest:float}
     */
    private function fromRows(string $day): array
    {
        $days = $this->consumption->tankModel('heizoel', $this->meter(), $day)['days'];
        $asOf = (string)array_key_last($days);
        $cur = array_filter($days, fn($d) => str_starts_with((string)$d, substr($asOf, 0, 7)), ARRAY_FILTER_USE_KEY);
        return ['as_of' => $asOf, 'stock' => (float)$days[$asOf]['stock'], 'estimated' => !empty($days[$asOf]['estimated']),
                'rest' => array_sum(array_column($cur, 'draw')) / count($cur)];
    }

    /**
     * An Monatsersten, Monatsletzten, einem Schalttag, einem Liefertag und mitten im Monat: dieselben Werte, bis aufs Bit.
     * Der 01.07. hat nur sich selbst im Monat (mit Lieferung), der 29.02. einen Monat mit 29 Tagen.
     */
    public function testTheTankStateIsTheLastRowOfTheTankBook(): void
    {
        foreach (['2025-06-30', '2025-07-01', '2024-02-29', '2024-12-31', '2025-01-01', '2023-07-01', '2025-05-17', '2020-01-01'] as $day) {
            $series = $this->consumption->tankSeries('heizoel', $this->meter(), $day);
            self::assertSame($this->fromRows($day), ScenarioDelivery::tankToday($series), $day);
        }
        // geschätzt ab dem letzten Peilstand (15.04.2025), wie in den Zeilen
        $now = ScenarioDelivery::tankToday($this->consumption->tankSeries('heizoel', $this->meter(), self::TODAY));
        self::assertTrue($now['estimated']);
        self::assertSame(self::TODAY, $now['as_of']);
        // am 20.01. das Mittel der Tage vom 1. bis 20. Januar: nicht der Verbrauch des letzten Tags allein (im Winter
        // ist jeder Tag anders), nicht der des Vormonats
        $jan = ScenarioDelivery::tankToday($this->consumption->tankSeries('heizoel', $this->meter(), '2025-01-20'));
        $rows = $this->consumption->tankModel('heizoel', $this->meter(), '2025-01-20')['days'];
        self::assertNotSame($rows['2025-01-20']['draw'], $jan['rest']);
        self::assertEqualsWithDelta(array_sum(array_map(fn($d) => $rows[sprintf('2025-01-%02d', $d)]['draw'], range(1, 20))) / 20, $jan['rest'], 1e-12);
    }

    /** Ohne einen Tag im Tankbuch (Start nach dem Stichtag) gibt es keinen Stand, und die Werkstatt zeigt keinen Tank. */
    public function testWithoutADayThereIsNoState(): void
    {
        self::assertNull(ScenarioDelivery::tankToday($this->consumption->tankSeries('heizoel', $this->meter(), '2019-12-31')));
        self::assertNull(ScenarioDelivery::tankToday(['dates' => []]));
    }

    /** Die Werkstatt zeigt genau diesen Stand (Bestand auf eine Stelle) und rechnet nicht über die Tageszeilen. */
    public function testTheWorkshopShowsThatState(): void
    {
        $forecast = new ForecastService($this->consumption, $this->regression, $this->settings, $this->contracts, $this->i18n);
        $switch = new TariffSwitchService($forecast, $this->contracts, $this->meters, $this->i18n);
        $bills = new BillService($this->store, $this->meters, $this->contracts, $this->consumption, $this->i18n);
        $billing = new BillingPeriodService($this->settings, $this->meters, $this->readings, $this->consumption, $bills);
        $svc = new ScenarioService($forecast, $this->consumption, $this->contracts, $this->meters, $this->settings, $switch, $billing);
        $r = $svc->compute(['utility' => 'heizoel', 'meter_id' => $this->tankId], self::TODAY);
        self::assertTrue($r['valid']);
        $want = $this->fromRows(self::TODAY);
        self::assertSame([$want['as_of'], round($want['stock'], 1), $want['estimated']], [$r['tank']['as_of'], $r['tank']['stock'], $r['tank']['estimated']]);
        // „leer am“ aus Bestand, Rest des Monats und Prognose: dieselbe Rechnung mit dem Stand aus den Zeilen
        self::assertSame(self::TODAY, $r['tank']['as_of']);
        $src = (string)file_get_contents(dirname(__DIR__, 3) . '/src/Services/ScenarioService.php');
        self::assertStringNotContainsString('->tankModel(', $src, 'die Werkstatt baut keine Zeile je Tag');
    }
}
