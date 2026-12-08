<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\BackupInvalidException;
use Energietracker\Services\BackupService;
use Energietracker\Services\ConsumptionService;
use Energietracker\Services\DataIssues;
use Energietracker\Support\TemperatureRules;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * v3.14.0 — Temperaturen im Bestand: Ein Tag mit unbrauchbarer Temperatur (`avg: "warm"`) steht in der Diagnose und
 * fällt aus der Rechnung wie ein Tag ohne Eintrag. Bisher meldete der Bestand nichts, und die Rechnung machte mit
 * `(float)"warm"` 0 °C daraus: ein sehr kalter Tag mit 15 statt 10 Heizgradtagen. Dazu zählt `data_issues.count` in
 * /api/health jeden gemeldeten Wert (die Summe der Arten), nicht die Datensätze.
 */
#[CoversClass(DataIssues::class)]
#[CoversClass(TemperatureRules::class)]
#[CoversClass(ConsumptionService::class)]
final class DataIssuesTemperatureTest extends ServiceTestCase
{
    private string $gas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gas = (string)$this->meters->list('gas')[0]['id'];
        foreach (['2025-01-01' => 1000, '2025-02-01' => 1620, '2025-03-01' => 2180] as $d => $c) {
            $this->readings->create('gas', ['meter_id' => $this->gas, 'date' => $d, 'counter' => $c]);
        }
        // Januar und Februar: jeden Tag 5 °C (Tiefst 2, Höchst 8); bei der Heizgrenze 15 °C je Tag 10 Heizgradtage
        $t = [];
        for ($ts = strtotime('2025-01-01 12:00'); date('Y-m', $ts) <= '2025-02'; $ts += 86400) {
            $t[date('Y-m-d', $ts)] = ['avg' => 5, 'min' => 2, 'max' => 8, 'source' => 'manual'];
        }
        $this->store->write('temperatures.json', $t);
    }

    /** @param array<string,mixed> $patch Tag → Eintrag (null = Tag entfernen) */
    private function temps(array $patch): void
    {
        $t = (array)$this->store->read('temperatures.json', []);
        foreach ($patch as $d => $v) {
            if ($v === null) unset($t[$d]); else $t[$d] = $v;
        }
        $this->store->write('temperatures.json', $t);
    }

    /** Januar des Gaszählers, frisch gerechnet (ohne Merker einer früheren Rechnung), Stichtag fest. */
    private function january(): array
    {
        $c = new ConsumptionService($this->store, $this->meters, $this->readings, $this->contracts, $this->settings,
            $this->i18n, $this->regression, $this->deliveryConsumption);
        foreach ($c->forMeter('gas', (array)$this->meters->get('gas', $this->gas), null, '2025-06-30') as $row) {
            if (($row['ym'] ?? null) === '2025-01') {
                return array_intersect_key($row, array_flip(['avg_temp', 'min_temp', 'max_temp', 'hdd', 'hdd_top', 'temp_days', 'kwh_per_hdd', 'kwh']));
            }
        }
        self::fail('kein Januar');
    }

    public function testATemperatureAsTextIsLeftOutLikeAMissingDay(): void
    {
        $this->temps(['2025-01-10' => null]);
        $missing = $this->january();
        // Handrechnung: 30 Tage zu je 15 − 5 = 10 Heizgradtagen
        self::assertSame([5.0, 300.0, 30], [$missing['avg_temp'], $missing['hdd'], $missing['temp_days']]);
        foreach (['avg' => 'warm', 'min' => ['kalt'], 'max' => 75] as $f => $bad) {
            $this->temps(['2025-01-10' => array_merge(['avg' => 5, 'min' => 2, 'max' => 8], [$f => $bad])]);
            self::assertSame($missing, $this->january(), "$f " . json_encode($bad) . ' rechnet wie ein fehlender Tag');
        }
        // ein Eintrag, der kein Objekt ist, ebenso (bisher Warnung beim Lesen von min/max)
        $this->temps(['2025-01-10' => 'warm']);
        self::assertSame($missing, $this->january());
    }

    public function testATemperatureWithACommaCountsWithItsValue(): void
    {
        // „12,5“ ist 12,5 wie am Schreibweg: 2,5 Heizgradtage an diesem Tag (bisher `(float)"12,5"` = 12, also 3);
        // Handrechnung 30 × 10 + 2,5 = 302,5
        $this->temps(['2025-01-10' => ['avg' => '12,5', 'min' => '10', 'max' => '14.5']]);
        $jan = $this->january();
        self::assertSame([31, 302.5, 2.0, 14.5], [$jan['temp_days'], $jan['hdd'], $jan['min_temp'], $jan['max_temp']]);
        self::assertSame([], (new DataIssues($this->store))->scan(), '„12,5“ ist kein Fund');
    }

    /** Der Tank (Heizöl, Pellets) liest die Temperaturen auch selbst: dieselbe Regel wie die übrige Rechnung. */
    public function testTheTankReadsTheTemperaturesByTheSameRule(): void
    {
        $this->temps(['2025-01-10' => ['avg' => 'warm', 'min' => 2, 'max' => 8], '2025-01-11' => ['avg' => '12,5', 'min' => 2, 'max' => 8]]);
        $fresh = new \Energietracker\Services\DeliveryConsumptionService($this->store, $this->settings);
        $t = $fresh->temperatures();
        self::assertArrayNotHasKey('2025-01-10', $t);
        self::assertSame(12.5, $t['2025-01-11']['avg']);
        self::assertSame(TemperatureRules::usable((array)$this->store->read('temperatures.json', [])), $t);
        self::assertCount(58, $t, 'Januar und Februar ohne den einen Tag');
    }

    public function testTheStockReportsEachBadDayWithItsEffect(): void
    {
        $this->temps([
            '2025-01-10' => ['avg' => 'warm', 'min' => 2, 'max' => 8],
            '2025-01-11' => ['avg' => 5, 'min' => 2, 'max' => 61],
            '2025-01-12' => 'kalt',
            '2025-01-13' => ['avg' => 5, 'min' => 2, 'max' => 8, 'rad' => 99],
            '2025-01-14' => ['avg' => '5', 'min' => 2, 'max' => 8, 'rad' => -1],   // Temperatur als Text, Einstrahlung unbrauchbar
            '2025-02-30' => ['avg' => 5, 'min' => 2, 'max' => 8],
            '1899-12-31' => ['avg' => 5, 'min' => 2, 'max' => 8],
        ]);
        $found = array_values(array_filter((new DataIssues($this->store))->scan(), fn($i) => $i['pot'] === 'temperatures'));
        usort($found, fn($a, $b) => strcmp($a['id'], $b['id']));
        $row = fn(string $d, string $p, string $effect) => ['pot' => 'temperatures', 'index' => null, 'id' => $d, 'problems' => [$p],
            'excluded' => $effect === 'excluded', 'effect' => $effect];
        self::assertSame([
            $row('1899-12-31', 'date_range:1899-12-31', 'excluded'),
            $row('2025-01-10', 'value:2025-01-10.avg', 'excluded'),
            $row('2025-01-11', 'value:2025-01-11.max', 'excluded'),
            $row('2025-01-12', 'entry:2025-01-12', 'excluded'),
            $row('2025-01-13', 'value:2025-01-13.rad', 'field'),
            $row('2025-01-14', 'value:2025-01-14.rad', 'field'),
            $row('2025-02-30', 'entry:2025-02-30', 'excluded'),
        ], $found);
        // die Rechnung lässt die drei Tage im Januar aus, die Einstrahlung allein nimmt keinen Tag heraus (Handrechnung 28 × 10)
        self::assertSame([28, 280.0], [$this->january()['temp_days'], $this->january()['hdd']]);
    }

    /** Bestand und Import des eigenen Exports nennen dieselben Tage (der Import nennt seit v3.14.0 jeden Tag, nicht nur den ersten). */
    public function testTheStockAndTheImportOfItsOwnExportNameTheSameDays(): void
    {
        // der Eintrag, der kein Objekt ist, steht vor den beiden anderen: Danach geht die Prüfung weiter
        $this->temps([
            '2025-01-05' => 'kalt',
            '2025-01-10' => ['avg' => 'warm', 'min' => 2, 'max' => 8],
            '2025-01-20' => ['avg' => 5, 'min' => -95, 'max' => 8],
        ]);
        $stock = [];
        foreach ((new DataIssues($this->store))->scan() as $i) foreach ($i['problems'] as $p) $stock[] = $i['pot'] . ' ' . $p;
        sort($stock);
        self::assertSame(['temperatures entry:2025-01-05', 'temperatures value:2025-01-10.avg', 'temperatures value:2025-01-20.min'], $stock);
        // v3.14.0 — der Import übernimmt die Tage wie gesichert und zählt jeden (bis 3.13 wies er sie ab, mit denselben Funden)
        $backup = new BackupService($this->store, $this->i18n);
        $report = $backup->import($backup->export(false), true);
        self::assertSame([[], ['temperatures' => 3]], [$report['problems'], $report['outdated']]);
    }

    /**
     * Bis v3.13 die eine Ausnahme der Parität bei Temperaturen: Nach einem Tag mit unbrauchbarer Einstrahlung prüfte der
     * Import die übrigen Tage nicht mehr. v3.14.0 — er zählt jeden Tag wie der Bestand (alle wie gesichert, `outdated`).
     */
    public function testAnUnusableIrradiationNoLongerEndsTheImportCount(): void
    {
        $this->temps([
            '2025-01-05' => ['avg' => 5, 'min' => 2, 'max' => 8, 'rad' => 99],
            '2025-01-10' => ['avg' => 'warm', 'min' => 2, 'max' => 8],
        ]);
        $stock = [];
        foreach ((new DataIssues($this->store))->scan() as $i) foreach ($i['problems'] as $p) $stock[] = $p;
        sort($stock);
        self::assertSame(['value:2025-01-05.rad', 'value:2025-01-10.avg'], $stock);
        $backup = new BackupService($this->store, $this->i18n);
        $report = $backup->import($backup->export(false), true);
        self::assertSame([[], ['temperatures' => 2]], [$report['problems'], $report['outdated']]);
    }

    /** `count` ist die Summe der Arten, wie im Beispiel der API-Referenz (bisher die Zahl der Datensätze mit Fund). */
    public function testTheCountIsTheSumOfTheKinds(): void
    {
        $r = (array)$this->store->read('gas/readings.json', []);
        $r[0]['is_estimated'] = 'womöglich';
        $r[0]['price_cents'] = 'billig';
        $this->store->write('gas/readings.json', $r);
        $this->temps(['2025-01-10' => ['avg' => 'warm', 'min' => 2, 'max' => 8]]);
        $issues = new DataIssues($this->store);
        $summary = $issues->summary();
        self::assertSame(['bool' => 1, 'number' => 1, 'value' => 1], (array)$summary['kinds']);
        self::assertSame(3, $summary['count']);
        self::assertSame(array_sum((array)$summary['kinds']), $summary['count']);
        self::assertCount(2, $issues->scan(), 'zwei Datensätze mit Fund, drei gemeldete Werte');
        // ohne Fund: 0 und `{}`
        $this->temps(['2025-01-10' => ['avg' => 5, 'min' => 2, 'max' => 8]]);
        $this->store->write('gas/readings.json', array_map(fn($x) => array_merge($x, ['is_estimated' => false, 'price_cents' => null]), $r));
        self::assertEquals(['count' => 0, 'kinds' => new \stdClass()], (new DataIssues($this->store))->summary());
    }
}
