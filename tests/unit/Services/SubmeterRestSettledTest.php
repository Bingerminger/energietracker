<?php
declare(strict_types=1);

namespace Energietracker\Tests\Services;

use Energietracker\Services\ConsumptionService;
use Energietracker\Services\SubmeterRest;
use Energietracker\Tests\Support\ServiceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * v3.15.1 (#153) — Gaszähler und dahinter ein Zähler „nur Warmwasser“ mit eigenem Vertrag, beide einmal im Jahr abgelesen. Der
 * Gaszähler teilt sein Jahr nach Gradtagzahlen, das Warmwasser nach Tagen. Im Sommer misst das Warmwasser so rechnerisch mehr
 * als der Zähler davor. Bis v3.15.0 fiel dieses Minus weg, der Hauptvertrag rechnete im Winter trotzdem alles.
 *
 * Erfundenes Haus, von Hand gerechnet (Gas 10 kWh je m³, 10 ct/kWh):
 *   Winter 01.10. bis 31.03.: 182 Tage zu 10 °C, Gewicht 20 − 10 + 2 = 12. Sommer 183 Tage zu 20 °C, Gewicht 2.
 *   Summe der Gewichte 182 × 12 + 183 × 2 = 2.550. Gemessen 25.500 kWh, also 10 kWh je Gewicht:
 *   im Winter 120 kWh am Tag, im Sommer 20. Warmwasser 10.950 kWh ÷ 365 = 30 kWh am Tag.
 *   Rest im Winter 90 kWh am Tag × 182 = 16.380, im Sommer −10 × 183 = −1.830. Zusammen 14.550 kWh = 1.455,00 €.
 *   Das Minus geht von den Tagen davor ab: März 31 × 90 − 1.830 = 960 statt 2.790 kWh.
 */
#[CoversClass(ConsumptionService::class)]
#[CoversClass(SubmeterRest::class)]
final class SubmeterRestSettledTest extends ServiceTestCase
{
    private string $gas = '';
    private string $ww = '';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['gas', 'strom', 'fernwaerme'] as $u) foreach (['meters', 'readings', 'contracts'] as $pot) $this->store->write("$u/$pot.json", []);
        $this->settings->set(['gas_conversion_factors' => [['from' => null, 'kwh_per_m3' => 10.0]]]);
        $temps = [];
        for ($t = (int)strtotime('2023-01-01 12:00:00'); ($d = date('Y-m-d', $t)) < '2026-01-01'; $t = (int)strtotime('+1 day', $t)) {
            $avg = in_array((int)substr($d, 5, 2), [4, 5, 6, 7, 8, 9], true) ? 20.0 : 10.0;
            $temps[$d] = ['min' => $avg - 3, 'avg' => $avg, 'max' => $avg + 3];
        }
        $this->store->write('temperatures.json', $temps);
        $this->gas = $this->meter('gas', 'Gaszähler');
        $this->ww = $this->meter('gas', 'Warmwasser', $this->gas, ['role' => 'hot_water']);
    }

    private function meter(string $utility, string $name, ?string $parent = null, array $extra = []): string
    {
        return (string)$this->meters->create($utility, $extra + ['name' => $name, 'installed_on' => '2023-01-01'] + ($parent !== null ? ['parent_meter_id' => $parent] : []))['id'];
    }

    /** @param array<string,array<string,float>> $byMeter Zähler → Tag → Stand (m³, Strom und Wärme kWh) */
    private function counters(string $utility, array $byMeter): void
    {
        $all = [];
        foreach ($byMeter as $id => $list) {
            $dev = $this->meters->get($utility, $id)['devices'][0]['id'];
            foreach ($list as $date => $counter) {
                $all[] = ['id' => "r_{$id}_$date", 'meter_id' => $id, 'device_id' => $dev, 'date' => $date, 'counter' => $counter,
                          'price_cents' => null, 'note' => '', 'is_estimated' => false, 'is_future' => false];
            }
        }
        usort($all, fn($a, $b) => strcmp($a['date'], $b['date']));
        $this->store->write("$utility/readings.json", $all);
    }

    /** @param list<array{0:string,1:float}> $prices */
    private function contract(string $utility, string $meterId, array $prices, string $start = '2023-01-01', array $extra = []): array
    {
        return $this->contracts->create($utility, $extra + ['meter_id' => $meterId, 'provider' => 'Werke Musterstadt', 'start' => $start,
            'working_prices' => array_map(fn($p) => ['from' => $p[0], 'ct_per_kwh' => $p[1]], $prices)]);
    }

    /** Das Haus aus dem Klassenkommentar, abgelesen am 01.10.2024 und am 01.10.2025. */
    private function house(array $prices = [['2023-01-01', 10.0]], float $hotWaterM3 = 1095.0): void
    {
        $this->counters('gas', [$this->gas => ['2024-10-01' => 1000.0, '2025-10-01' => 3550.0], $this->ww => ['2024-10-01' => 0.0, '2025-10-01' => $hotWaterM3]]);
        $this->contract('gas', $this->gas, $prices);
        $this->contract('gas', $this->ww, [['2023-01-01', 10.0]]);
    }

    /** @return array<string,array<string,mixed>> ym → Zeile */
    private function months(string $id, string $utility = 'gas'): array
    {
        return array_column($this->consumption->forMeter($utility, $this->meters->get($utility, $id)), null, 'ym');
    }

    private function check(string $from, string $to, string $utility = 'gas', ?string $id = null): array
    {
        return $this->consumption->billBreakdown($utility, $this->meters->get($utility, $id ?? $this->gas), $from, $to);
    }

    public function testTheSummerDeficitIsSettledWithinTheReadingInterval(): void
    {
        $this->house();
        $m = $this->months($this->gas);
        $want = ['2024-10' => 2790.0, '2024-11' => 2700.0, '2024-12' => 2790.0, '2025-01' => 2790.0, '2025-02' => 2520.0, '2025-03' => 960.0,
                 '2025-04' => 0.0, '2025-05' => 0.0, '2025-06' => 0.0, '2025-07' => 0.0, '2025-08' => 0.0, '2025-09' => 0.0];
        self::assertSame($want, array_map(fn($r) => (float)$r['billed_kwh'], $m), 'von Hand, je Monat');
        self::assertEqualsWithDelta(14550.0, array_sum(array_column($m, 'billed_kwh')), 0.05, '25.500 gemessen − 10.950 Warmwasser');
        self::assertEqualsWithDelta(1455.0, array_sum(array_column($m, 'kwh_cost')), 0.02);
        foreach ($m as $ym => $r) self::assertArrayNotHasKey('short_kwh', $r['rest_of'], "$ym: über den Abstand bleibt nichts unter null");
        // die Messung und der Vertrag des Warmwassers bleiben, wie sie sind
        self::assertEqualsWithDelta(25500.0, array_sum(array_column($m, 'kwh')), 0.5);
        self::assertEqualsWithDelta(10950.0, array_sum(array_column($this->months($this->ww), 'kwh')), 0.5);
        self::assertEqualsWithDelta(1095.0, array_sum(array_column($this->months($this->ww), 'kwh_cost')), 0.05);
    }

    /** Der Hinweis geht je Monat auf: abgerechnet = gemessen − Subzähler + verrechnet. */
    public function testTheNoteNamesTheSettledAmount(): void
    {
        $this->house();
        $m = $this->months($this->gas);
        // März: gemessen 31 × 120 = 3.720, Warmwasser 930, Rest 2.790, davon 1.830 für den Sommer
        self::assertSame(['measured' => 3720.0, 'submeters' => [['meter_id' => $this->ww, 'name' => 'Warmwasser', 'kwh' => 930.0]], 'rest' => 2790.0,
            'billed' => 960.0, 'settled_kwh' => -1830.0], $m['2025-03']['rest_of']);
        // Juli: 620 − 930 = −310, verrechnet
        self::assertSame(['measured' => 620.0, 'submeters' => [['meter_id' => $this->ww, 'name' => 'Warmwasser', 'kwh' => 930.0]], 'rest' => -310.0,
            'billed' => 0.0, 'settled_kwh' => 310.0], $m['2025-07']['rest_of']);
        self::assertArrayNotHasKey('settled_kwh', $m['2025-01']['rest_of'], 'der Januar ist nicht berührt');
        self::assertEqualsWithDelta(0.0, array_sum(array_map(fn($r) => (float)($r['rest_of']['settled_kwh'] ?? 0), $m)), 0.05, 'über den Abstand null');
    }

    /** Monatszeilen, „Rechnung prüfen“ und Hinweis nennen dieselbe Menge, auch ab der Mitte des Abstands. */
    public function testMonthsBillCheckAndNoteAgree(): void
    {
        $this->house([['2023-01-01', 10.0], ['2025-04-01', 12.0]]);
        $m = $this->months($this->gas);
        $of = fn(string $a, string $b): float => array_sum(array_map(fn($r) => $r['ym'] >= $a && $r['ym'] < $b ? (float)$r['billed_kwh'] : 0.0, $m));
        $meter = $this->meters->get('gas', $this->gas);
        // 2025 ab Januar: gemessen 90 × 120 + 3.660 = 14.460, Warmwasser 273 × 30 = 8.190, Rest 6.270
        foreach ([['2024-10-01', '2025-10-01', 14550.0], ['2025-01-01', '2025-10-01', 6270.0], ['2024-10-01', '2025-01-01', 8280.0],
                  ['2025-04-01', '2025-10-01', 0.0], ['2025-03-01', '2025-07-01', 960.0]] as [$a, $b, $kwh]) {
            $t = $this->check($a, $b)['totals'];
            self::assertEqualsWithDelta($kwh, $t['kwh'], 0.1, "Rechnung prüfen $a bis $b");
            self::assertEqualsWithDelta($kwh, $t['rest_of']['billed'], 0.1, "Hinweis der Rechnung $a bis $b");
            self::assertEqualsWithDelta($kwh, $of(substr($a, 0, 7), substr($b, 0, 7)), 0.1, "Monatszeilen $a bis $b");
            self::assertEqualsWithDelta($kwh, $this->consumption->restBreakdown('gas', $meter, $a, $b)['billed'], 0.1, "Hinweis am Vertrag $a bis $b");
            self::assertArrayNotHasKey('short_kwh', $t['rest_of']);
        }
        // zwei Preise: der ganze Winter zu 10 ct, der Sommer rechnet nichts
        $rows = $this->check('2024-10-01', '2025-10-01')['rows'];
        self::assertSame([14550.0, 0.0], array_column($rows, 'kwh'));
        self::assertSame([1455.0, 0.0], array_column($rows, 'energy_cost'));
        self::assertSame([21840.0, 3660.0], array_column($rows, 'measured_kwh'));
        self::assertSame([5460.0, 5490.0], array_column($rows, 'submeter_kwh'));
        self::assertSame([-1830.0, 1830.0], array_column($rows, 'settled_kwh'), 'die Zeile geht auf: gemessen − Subzähler + verrechnet');
    }

    /**
     * Preiswechsel mitten im Monat: Der März ist zusammen nicht unter null, seine warme zweite Hälfte zum neuen Preis schon.
     *   Winter bis 15.03. 166 Tage zu 12, danach 16 Tage zu 2: 2.024 Gewichte, gemessen 20.240 kWh. Warmwasser 182 × 30 = 5.460.
     *   Rest 166 × 90 = 14.940 und 16 × −10 = −160, zusammen 14.780 kWh, alle zum alten Preis: 1.478,00 €.
     */
    public function testAPriceSectionBelowZeroIsSettled(): void
    {
        $temps = $this->store->read('temperatures.json', []);
        for ($d = 16; $d <= 31; $d++) $temps["2025-03-$d"] = ['min' => 17.0, 'avg' => 20.0, 'max' => 23.0];
        $this->store->write('temperatures.json', $temps);
        $this->counters('gas', [$this->gas => ['2024-10-01' => 1000.0, '2025-04-01' => 3024.0], $this->ww => ['2024-10-01' => 0.0, '2025-04-01' => 546.0]]);
        $this->contract('gas', $this->gas, [['2023-01-01', 10.0], ['2025-03-16', 12.0]]);
        $this->contract('gas', $this->ww, [['2023-01-01', 10.0]]);
        $rows = $this->check('2024-10-01', '2025-04-01')['rows'];
        self::assertSame([[14780.0, 0.0], [1478.0, 0.0]], [array_column($rows, 'kwh'), array_column($rows, 'energy_cost')]);
        $m = $this->months($this->gas);
        self::assertSame([1190.0, 119.0], [$m['2025-03']['billed_kwh'], $m['2025-03']['kwh_cost']]);
        self::assertEqualsWithDelta(1478.0, array_sum(array_column($m, 'kwh_cost')), 0.02);
    }

    /** Beginnt der Abstand mit dem Sommer, geht das Minus von den Tagen danach ab: Oktober 2.790 − 1.830 = 960. */
    public function testADeficitAtTheStartIsSettledAfterwards(): void
    {
        $this->counters('gas', [$this->gas => ['2024-04-01' => 1000.0, '2025-04-01' => 3550.0], $this->ww => ['2024-04-01' => 0.0, '2025-04-01' => 1095.0]]);
        $this->contract('gas', $this->gas, [['2023-01-01', 10.0]]);
        $this->contract('gas', $this->ww, [['2023-01-01', 10.0]]);
        $m = $this->months($this->gas);
        self::assertSame([0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 960.0, 2700.0, 2790.0, 2790.0, 2520.0, 2790.0], array_values(array_map(fn($r) => (float)$r['billed_kwh'], $m)));
        self::assertSame(14550.0, $this->check('2024-04-01', '2025-04-01')['totals']['kwh']);
    }

    /**
     * Misst der Subzähler über den ganzen Abstand mehr, stimmt eine Ablesung nicht: Der Hauptvertrag rechnet nichts, und nur die
     * Differenz ist `short_kwh`. Von Hand: 25.500 − 29.200 = −3.700 (bis v3.15.0 rechnete er 7.280 kWh und nannte 10.980).
     */
    public function testOnlyWhatIsMissingOverTheWholeIntervalIsShort(): void
    {
        $this->house([['2023-01-01', 10.0]], 2920.0);
        $m = $this->months($this->gas);
        self::assertSame(0.0, (float)array_sum(array_column($m, 'billed_kwh')));
        self::assertSame(0.0, (float)array_sum(array_column($m, 'kwh_cost')));
        self::assertEqualsWithDelta(3700.0, array_sum(array_map(fn($r) => (float)($r['rest_of']['short_kwh'] ?? 0), $m)), 0.5);
        $t = $this->check('2024-10-01', '2025-10-01')['totals'];
        self::assertSame([0.0, 3700.0], [$t['kwh'], $t['rest_of']['short_kwh']]);
        self::assertSame(3700.0, $this->consumption->restBreakdown('gas', $this->meters->get('gas', $this->gas), '2024-10-01', '2025-10-01')['short_kwh']);
    }

    /** Saldo und Abrechnungsjahr folgen: Januar bis September 2025 6.270 kWh = 627,00 €. */
    public function testBalanceFollows(): void
    {
        $this->house();
        $c = $this->consumption->contractStatus('gas', $this->meters->get('gas', $this->gas), '2025-10-01')['contracts'][0];
        self::assertSame(['2025-01-01', '2025-10-01', 627.0], [$c['balance_measured']['from'], $c['balance_measured']['until'], $c['balance_measured']['energy_cost']]);
        self::assertEqualsWithDelta(6270.0, $c['actual_kwh'], 0.5);
        self::assertEqualsWithDelta(6270.0, $c['rest_of']['billed'], 0.5);
        self::assertArrayNotHasKey('short_kwh', $c['rest_of']);
    }

    /** Beginnt der Vertrag des Warmwassers erst im Sommer, geht das Minus trotzdem vom Winter davor ab. */
    public function testSubmeterContractStartingInSummer(): void
    {
        $this->counters('gas', [$this->gas => ['2024-10-01' => 1000.0, '2025-10-01' => 3550.0], $this->ww => ['2024-10-01' => 0.0, '2025-10-01' => 1095.0]]);
        $this->contract('gas', $this->gas, [['2023-01-01', 10.0], ['2025-04-01', 12.0]]);
        $this->contract('gas', $this->ww, [['2025-04-01', 10.0]], '2025-04-01');
        // gemessen 25.500 − Warmwasser ab April 5.490 = 20.010; der Winter trägt 21.840 − 1.830
        $rows = $this->check('2024-10-01', '2025-10-01')['rows'];
        self::assertSame([20010.0, 0.0], array_column($rows, 'kwh'));
        self::assertEqualsWithDelta(20010.0, array_sum(array_map([ConsumptionService::class, 'billedQuantity'], $this->months($this->gas))), 0.1);
    }

    /** Fernwärme: Teilt nur der Vertrag davor nach Gradtagzahlen, gilt dieselbe Regel; teilen beide nach Tagen, ist nichts zu verrechnen. */
    public function testDistrictHeatWithDegreeDaysOnTheParentContract(): void
    {
        $p = $this->meter('fernwaerme', 'Wärme');
        $s = $this->meter('fernwaerme', 'Einlieger', $p);
        $this->counters('fernwaerme', [$p => ['2024-10-01' => 0.0, '2025-10-01' => 25500.0], $s => ['2024-10-01' => 0.0, '2025-10-01' => 10950.0]]);
        $c = $this->contract('fernwaerme', $p, [['2023-01-01', 10.0]], '2023-01-01', ['quantity_split' => 'degree_days']);
        $this->contract('fernwaerme', $s, [['2023-01-01', 10.0]]);
        self::assertSame([960.0, 0.0], [$this->months($p, 'fernwaerme')['2025-03']['billed_kwh'], $this->months($p, 'fernwaerme')['2025-07']['billed_kwh']]);
        $this->contracts->update('fernwaerme', (string)$c['id'], ['quantity_split' => 'days']);
        $rows = $this->months($p, 'fernwaerme');
        self::assertEqualsWithDelta(14550.0, array_sum(array_column($rows, 'billed_kwh')), 0.5);
        foreach ($rows as $r) self::assertArrayNotHasKey('settled_kwh', $r['rest_of']);
    }

    /** Umgekehrt: der Vertrag davor nach Tagen, der Zähler dahinter nach Gradtagzahlen. Dann fehlt es im Winter. */
    public function testParentByDaysAndSubmeterByDegreeDays(): void
    {
        $p = $this->meter('fernwaerme', 'Wärme');
        $s = $this->meter('fernwaerme', 'Einlieger', $p);
        // davor 36.500 ÷ 365 = 100 am Tag; dahinter 25.500 nach Gradtagzahlen: Winter 120, Sommer 20. Rest −20 und +80
        $this->counters('fernwaerme', [$p => ['2024-10-01' => 0.0, '2025-10-01' => 36500.0], $s => ['2024-10-01' => 0.0, '2025-10-01' => 25500.0]]);
        $this->contract('fernwaerme', $p, [['2023-01-01', 10.0]]);
        $this->contract('fernwaerme', $s, [['2023-01-01', 10.0]], '2023-01-01', ['quantity_split' => 'degree_days']);
        $rows = $this->months($p, 'fernwaerme');
        // Winter −20 × 182 = −3.640, ab April +80 am Tag: 45,5 Tage bis zum Ausgleich, April 0, Mai 31 × 80 − (3.640 − 2.400) = 1.240
        self::assertSame([0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 1240.0, 2400.0, 2480.0, 2480.0, 2400.0], array_values(array_map(fn($r) => (float)$r['billed_kwh'], $rows)));
        self::assertSame(11000.0, $this->check('2024-10-01', '2025-10-01', 'fernwaerme', $p)['totals']['kwh']);
    }

    /**
     * Abrechnungsjahr ab dem 16.03., abgelesen am selben Tag: Der März 2024 gehört zu zwei Abständen. Bis zum 15. rechnet der Vertrag
     * 15 × 90 = 1.350 kWh, ab dem 16. nichts, denn das Minus des Sommers (−1.830) nimmt die 16 Tage davor (1.440) ganz und aus
     * dem Oktober 390. Ab dem 16.03.2024 bis zum 01.12.: Oktober 2.790 − 390 = 2.400, November 2.700, zusammen 5.100 kWh = 510,00 €,
     * genau gemessen 12.900 − Warmwasser 260 × 30 = 7.800. Die Karte darf den März nicht nach der Messung teilen.
     */
    public function testBalanceStartingInAMonthOfTwoIntervals(): void
    {
        $this->settings->set(['billing_cycle_anchor_gas' => '03-16']);
        $this->counters('gas', [$this->gas => ['2023-03-16' => 1000.0, '2024-03-16' => 3562.0, '2024-12-01' => 4852.0],
            $this->ww => ['2023-03-16' => 0.0, '2024-03-16' => 1098.0, '2024-12-01' => 1878.0]]);
        $this->contract('gas', $this->gas, [['2023-01-01', 10.0]]);
        $this->contract('gas', $this->ww, [['2023-01-01', 10.0]]);
        self::assertSame(1350.0, (float)$this->months($this->gas)['2024-03']['billed_kwh']);
        self::assertSame(5100.0, $this->check('2024-03-16', '2024-12-01')['totals']['kwh']);
        $c = $this->consumption->contractStatus('gas', $this->meters->get('gas', $this->gas), '2024-12-01')['contracts'][0];
        self::assertSame(['2024-03-16', '2024-12-01', 510.0], [$c['balance_measured']['from'], $c['balance_measured']['until'], $c['balance_measured']['energy_cost']]);
        self::assertEqualsWithDelta(5100.0, $c['actual_kwh'], 0.5);
        self::assertEqualsWithDelta(5100.0, $c['rest_of']['billed'], 0.5);
    }
    /**
     * Zwei Abstände teilen sich den November. Beide Zähler messen in jedem Abstand dasselbe, der Vertrag davor rechnet also nie etwas.
     *   Langer Abstand (138 Tage, 13.800): davor 100 am Tag, dahinter nach Gradtagzahlen. Nur ein Monat ist kalt: dort Rest unter null,
     *   sonst 100 − 2 × 13.800 ÷ 586 = 52,9 am Tag, in seiner Novemberhälfte also +793,5.
     *   Kurzer Abstand (30 Tage, 2.100): davor 70 am Tag, dahinter kalt 120 und warm 20. Rest im November −50 × 15 = −750, sonst +750.
     * Der November ist zusammen erst nicht unter null; ohne den Anteil des langen Abstands ist er es. Dann muss auch der kurze
     * verrechnen, gleich welcher zuerst kommt.
     *
     * @param array<string,float> $same
     * @param list<array{0:string,1:string}> $warm
     */
    #[DataProvider('neighbours')]
    public function testANeighbouringIntervalIsSettledToo(array $same, array $warm): void
    {
        $temps = $this->store->read('temperatures.json', []);
        foreach ($temps as $d => $t) foreach ($warm as [$a, $b]) if ($d >= $a && $d < $b) $temps[$d] = ['min' => 17.0, 'avg' => 20.0, 'max' => 23.0];
        $this->store->write('temperatures.json', $temps);
        $p = $this->meter('fernwaerme', 'Wärme');
        $s = $this->meter('fernwaerme', 'Einlieger', $p);
        $this->counters('fernwaerme', [$p => $same, $s => $same]);
        $this->contract('fernwaerme', $p, [['2023-01-01', 10.0]]);
        $this->contract('fernwaerme', $s, [['2023-01-01', 10.0]], '2023-01-01', ['quantity_split' => 'degree_days']);
        foreach ($this->months($p, 'fernwaerme') as $ym => $r) {
            self::assertEqualsWithDelta(0.0, $r['billed_kwh'], 0.05, $ym);
            self::assertEqualsWithDelta(0.0, $r['kwh_cost'], 0.005, $ym);
            self::assertArrayNotHasKey('short_kwh', $r['rest_of'], $ym);
        }
    }

    /** @return array<string,array{0:array<string,float>,1:list<array{0:string,1:string}>}> */
    public static function neighbours(): array
    {
        return [
            'der lange zuerst' => [['2024-07-01' => 0.0, '2024-11-16' => 13800.0, '2024-12-16' => 15900.0], [['2024-11-01', '2024-11-16'], ['2024-12-01', '2024-12-16']]],
            'der kurze zuerst' => [['2024-10-17' => 0.0, '2024-11-16' => 2100.0, '2025-04-03' => 15900.0], [['2024-10-17', '2024-11-01'], ['2024-11-16', '2024-12-01'], ['2025-01-01', '2025-04-03']]],
        ];
    }

    /**
     * Was über einen Abstand fehlt, und ein ganzer Abstand unter null im selben Monat zählen zusammen.
     *   Bis 16.09.: 350 Tage, Gewichte 182 × 12 + 168 × 2 = 2.520, Gas 25.200 also 120 und 20 am Tag, Warmwasser 80. Rest
     *   +40 × 182 − 60 × 168 = −2.800. Auf die 168 Tage unter null verteilt, trägt der September 15 × 60 × 2.800 ÷ 10.080 = 250.
     *   Bis 30.09.: 14 Tage zu 20 − 80 = −840. Zusammen 1.090.
     */
    public function testShortAmountsOfTwoIntervalsAddUp(): void
    {
        $this->counters('gas', [$this->gas => ['2024-10-01' => 1000.0, '2025-09-16' => 3520.0, '2025-09-30' => 3548.0],
            $this->ww => ['2024-10-01' => 0.0, '2025-09-16' => 2800.0, '2025-09-30' => 2912.0]]);
        $this->contract('gas', $this->gas, [['2023-01-01', 10.0]]);
        $this->contract('gas', $this->ww, [['2023-01-01', 10.0]]);
        $sep = $this->months($this->gas)['2025-09'];
        self::assertSame([0.0, 1090.0], [(float)$sep['billed_kwh'], $sep['rest_of']['short_kwh']]);
        self::assertSame(1090.0, $this->check('2025-09-01', '2025-09-30')['totals']['rest_of']['short_kwh']);
        self::assertSame(1090.0, $this->consumption->restBreakdown('gas', $this->meters->get('gas', $this->gas), '2025-09-01', '2025-09-30')['short_kwh']);
    }

    /**
     * Tage ohne Arbeitspreis zählen nur, wo der Vertrag etwas rechnet: Beginnt der Abstand im April, rechnet der Oktober erst ab dem 21.
     * (1.830 ÷ 90 = 20,3 Tage). Der Preis beginnt am 25.10., es fehlen also der 21. bis 24., nicht der ganze Monat davor.
     */
    public function testDaysWithoutAPriceCountOnlyWhereTheContractBills(): void
    {
        $this->counters('gas', [$this->gas => ['2024-04-01' => 1000.0, '2025-04-01' => 3550.0], $this->ww => ['2024-04-01' => 0.0, '2025-04-01' => 1095.0]]);
        $this->contract('gas', $this->gas, [['2024-10-25', 10.0]], '2023-01-01');
        $this->contract('gas', $this->ww, [['2023-01-01', 10.0]]);
        self::assertSame(4, $this->months($this->gas)['2024-10']['price_missing_days'] ?? null);
        self::assertSame(['2024-10' => 4], $this->consumption->priceMissingDaysWithin('gas', $this->meters->get('gas', $this->gas), '2024-10-01', '2024-11-01'));
    }

    /** Ein Monat vor dem ersten Vertrag nennt dieselbe Menge wie sein Hinweis; der Vertrag ab Mai rechnet nichts. */
    public function testMonthsBeforeTheFirstContract(): void
    {
        $this->counters('gas', [$this->gas => ['2024-10-01' => 1000.0, '2025-10-01' => 3550.0], $this->ww => ['2024-10-01' => 0.0, '2025-10-01' => 1095.0]]);
        $this->contract('gas', $this->gas, [['2025-05-01', 10.0]], '2025-05-01');
        $this->contract('gas', $this->ww, [['2023-01-01', 10.0]]);
        $m = $this->months($this->gas);
        self::assertSame([null, 960.0, 960.0], [$m['2025-03']['contract_id'], $m['2025-03']['billed_kwh'], $m['2025-03']['rest_of']['billed']]);
        self::assertSame(0.0, (float)$m['2025-05']['billed_kwh']);
    }

    /** Teilen beide Verträge nach Tagen, bleibt es beim Rest je Monat, auch wenn nur der Zähler dahinter jeden Monat abgelesen ist. */
    public function testDistrictHeatByDaysIsUnchanged(): void
    {
        $p = $this->meter('fernwaerme', 'Wärme');
        $s = $this->meter('fernwaerme', 'Einlieger', $p);
        $list = []; $c = 0.0;
        for ($i = 0; $i <= 12; $i++) {
            $list[date('Y-m-d', (int)strtotime("2024-10-01 +$i months"))] = $c;
            $c += $i < 6 ? 600.0 : 100.0;
        }
        $this->counters('fernwaerme', [$p => ['2024-10-01' => 0.0, '2025-10-01' => 5475.0], $s => $list]);   // davor 15 kWh am Tag
        $this->contract('fernwaerme', $p, [['2023-01-01', 10.0]]);
        $this->contract('fernwaerme', $s, [['2023-01-01', 10.0]]);
        $m = $this->months($p, 'fernwaerme');
        self::assertSame([0.0, 135.0, 365.0], [(float)$m['2025-01']['billed_kwh'], $m['2025-01']['rest_of']['short_kwh'], (float)$m['2025-07']['billed_kwh']]);
        foreach ($m as $r) self::assertArrayNotHasKey('settled_kwh', $r['rest_of']);
    }

    /**
     * Monatlich abgelesen teilt jeder Abstand gleichmäßig: nichts zu verrechnen. Ein ganzer Monat unter null (Ablesung prüfen) wird
     * nicht mit dem Nachbarmonat verrechnet, denn das ist ein anderer Ableseabstand.
     */
    public function testMonthlyReadingsAreNotSettledAcrossIntervals(): void
    {
        $gas = []; $ww = []; $a = 0.0; $b = 0.0;
        for ($i = 0; $i <= 12; $i++) {
            $d = date('Y-m-d', (int)strtotime("2024-10-01 +$i months"));
            $gas[$d] = $a; $ww[$d] = $b;
            $a += 100.0; $b += $i === 5 ? 130.0 : 40.0;   // März: 1.300 kWh Warmwasser bei 1.000 kWh Gas
        }
        $this->counters('gas', [$this->gas => $gas, $this->ww => $ww]);
        $this->contract('gas', $this->gas, [['2023-01-01', 10.0]]);
        $this->contract('gas', $this->ww, [['2023-01-01', 10.0]]);
        $m = $this->months($this->gas);
        self::assertSame([0.0, 300.0], [(float)$m['2025-03']['billed_kwh'], $m['2025-03']['rest_of']['short_kwh']]);
        self::assertSame(6600.0, (float)array_sum(array_column($m, 'billed_kwh')), '11 × 600');
        foreach ($m as $r) self::assertArrayNotHasKey('settled_kwh', $r['rest_of']);
    }

    /** Strom bleibt, wie er ist: Hauptzähler einmal im Jahr, Wärmepumpe jeden Monat. */
    public function testElectricityIsUnchanged(): void
    {
        $p = $this->meter('strom', 'Hauptzähler');
        $s = $this->meter('strom', 'Wärmepumpe', $p, ['role' => 'heat_pump']);
        $list = []; $c = 0.0;
        for ($i = 0; $i <= 12; $i++) {
            $list[date('Y-m-d', (int)strtotime("2024-10-01 +$i months"))] = $c;
            $c += $i < 6 ? 600.0 : 100.0;
        }
        $this->counters('strom', [$p => ['2024-10-01' => 0.0, '2025-10-01' => 5475.0], $s => $list]);   // davor 15 kWh am Tag
        $this->contract('strom', $p, [['2023-01-01', 30.0]]);
        $this->contract('strom', $s, [['2023-01-01', 20.0]]);
        $m = $this->months($p, 'strom');
        // Januar: 465 − 600 = −135, bleibt ausgewiesen und unverrechnet
        self::assertSame([0.0, 135.0], [(float)$m['2025-01']['billed_kwh'], $m['2025-01']['rest_of']['short_kwh']]);
        self::assertSame(365.0, (float)$m['2025-07']['billed_kwh']);
        foreach ($m as $r) self::assertArrayNotHasKey('settled_kwh', $r['rest_of']);
    }

    /**
     * Der Rat der Doku für Strom: beide Zähler an denselben Tagen ablesen. Im Haushalt 1.275 kWh gleichmäßig über das Jahr, die
     * Wärmepumpe 600 kWh in den Monaten Oktober bis März und 100 in den übrigen (4.200). Hauptzähler zusammen 5.475 kWh.
     *   Hauptzähler jährlich, Wärmepumpe monatlich: April bis September 183 × 15 − 600 = 2.145, der Winter 0.
     *   Beide monatlich oder beide jährlich: 5.475 − 4.200 = 1.275.
     */
    public function testElectricityReadOnTheSameDays(): void
    {
        $p = $this->meter('strom', 'Hauptzähler');
        $s = $this->meter('strom', 'Wärmepumpe', $p, ['role' => 'heat_pump']);
        $main = []; $hp = []; $a = 0.0; $b = 0.0;
        for ($i = 0; $i <= 12; $i++) {
            $d = date('Y-m-d', (int)strtotime("2024-10-01 +$i months"));
            $main[$d] = $a; $hp[$d] = $b;
            $a += 106.25 + ($i < 6 ? 600.0 : 100.0); $b += $i < 6 ? 600.0 : 100.0;
        }
        $year = fn(array $l): array => array_intersect_key($l, ['2024-10-01' => 1, '2025-10-01' => 1]);
        $this->contract('strom', $p, [['2023-01-01', 30.0]]);
        $this->contract('strom', $s, [['2023-01-01', 20.0]]);
        $sum = function (array $m, array $h) use ($p, $s): float {
            $this->counters('strom', [$p => $m, $s => $h]);
            return (float)round(array_sum(array_column($this->months($p, 'strom'), 'billed_kwh')));
        };
        self::assertSame([5475.0, 4200.0], [end($main), end($hp)]);
        self::assertSame(2145.0, $sum($year($main), $hp));
        self::assertEqualsWithDelta(1275.0, $sum($main, $hp), 1.0, 'beide jeden Monat');
        self::assertEqualsWithDelta(1275.0, $sum($year($main), $year($hp)), 1.0, 'beide einmal im Jahr');
        foreach (['docs' => '.', 'docs/en' => ','] as $dir => $sep) {
            $doc = (string)file_get_contents(dirname(__DIR__, 3) . "/$dir/verstehen/13-meter-topologie.md");
            self::assertSame(1, preg_match('/<!-- doc-claim: rest-electricity .*?-->(.*?)<!-- \/doc-claim -->/s', $doc, $claim), $dir);
            foreach ([5475, 4200, 2145, 1275] as $v) self::assertStringContainsString(number_format($v, 0, '', $sep) . ' kWh', $claim[1], $dir);
        }
    }

    /** Die Zahlen des Beispiels in der Doku (Zählertopologie), DE und EN, aus der App. */
    public function testDocsExample(): void
    {
        $this->house();
        $m = $this->months($this->gas);
        $sum = fn(callable $f): float => (float)round(array_sum(array_map($f, $m)));
        $summer = fn(array $r): bool => in_array((int)$r['month'], [4, 5, 6, 7, 8, 9], true);
        $figures = [$sum(fn($r) => $r['rest_of']['measured']), $sum(fn($r) => $r['rest_of']['submeters'][0]['kwh']),
            $sum(fn($r) => $summer($r) ? 0.0 : $r['rest_of']['rest']), $sum(fn($r) => $summer($r) ? $r['rest_of']['rest'] : 0.0), $sum(fn($r) => $r['billed_kwh'])];
        self::assertSame([25500.0, 10950.0, 16380.0, -1830.0, 14550.0], $figures);
        foreach (['docs' => '.', 'docs/en' => ','] as $dir => $sep) {
            $doc = (string)file_get_contents(dirname(__DIR__, 3) . "/$dir/verstehen/13-meter-topologie.md");
            self::assertSame(1, preg_match('/<!-- doc-claim: rest-settled .*?-->(.*?)<!-- \/doc-claim -->/s', $doc, $claim), $dir);
            foreach ($figures as $v) self::assertStringContainsString(str_replace('-', '−', number_format($v, 0, '', $sep)) . ' kWh', $claim[1], $dir);
        }
    }

    public function testSettleIsAPureCalculation(): void
    {
        self::assertSame([[5.0, 3.0, 0.0, 0.0, 4.0], [0.0, 0.0, 0.0, 0.0, 0.0]], SubmeterRest::settle([5.0, 6.0, -1.0, -2.0, 4.0]), 'zuerst von den Tagen davor');
        self::assertSame([[0.0, 0.0, 2.0], [0.0, 0.0, 0.0]], SubmeterRest::settle([-3.0, 1.0, 4.0]), 'am Anfang von den Tagen danach');
        self::assertSame([[0.0, 0.0, 0.0], [0.0, 1.0, 1.0]], SubmeterRest::settle([4.0, -3.0, -3.0]), 'nur was insgesamt fehlt, bleibt offen');
        self::assertSame([[1.0, 2.0], [0.0, 0.0]], SubmeterRest::settle([1.0, 2.0]));
        self::assertSame([[], []], SubmeterRest::settle([]));
    }

    public function testMergingKeepsTheSettledAmount(): void
    {
        $a = SubmeterRest::restOf(3720.0, ['w' => 930.0], ['w' => 'Warmwasser'], 0.0, 0, 0.0, -1830.0);
        $b = SubmeterRest::restOf(620.0, ['w' => 930.0], ['w' => 'Warmwasser'], 0.0, 0, 0.0, 310.0);
        self::assertSame([960.0, -1830.0], [$a['billed'], $a['settled_kwh']]);
        self::assertSame([0.0, 310.0], [$b['billed'], $b['settled_kwh']]);
        $m = SubmeterRest::mergeRestOf(SubmeterRest::asRegister($a, ['id' => 'g']), SubmeterRest::asRegister($b, ['id' => 'g']));
        self::assertSame([960.0, -1520.0, 2480.0], [$m['billed'], $m['settled_kwh'], $m['rest']], 'abgerechnet = Rest + verrechnet');
        self::assertSame([960.0, -1520.0], [$m['registers'][0]['billed'], $m['registers'][0]['settled_kwh']]);
        $n = SubmeterRest::mergeRestOf($a, SubmeterRest::restOf(1.0, ['w' => 0.0], ['w' => 'Warmwasser'], 0.0, 0, 0.0, 1830.0));
        self::assertArrayNotHasKey('settled_kwh', $n, 'gleicht es sich im Zeitraum aus, steht nichts da');
        self::assertArrayNotHasKey('settled_kwh', SubmeterRest::restOf(500.0, ['w' => 200.0], ['w' => 'Warmwasser']));
    }
}
